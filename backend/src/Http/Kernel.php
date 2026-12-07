<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Config;
use App\Core\Container;
use App\Http\Middleware\Middleware;
use App\Support\Logger;
use Closure;
use JsonSerializable;
use LogicException;
use Throwable;

/**
 * Nimmt einen Request entgegen und liefert immer eine Response:
 * Route finden -> Middleware-Kette -> Handler -> Ergebnis in Response umwandeln.
 * Fehler werden als JSON ausgegeben, unerwartete Ausnahmen protokolliert.
 *
 * Alle Antworten haben dieselbe Hülle (siehe Response::success / Response::failure).
 * Handler dürfen zurückgeben: Response, Array/JsonSerializable (wird "response" mit Status 200) oder null
 * ("response": null, Status 200; ein Body mit Hülle ist wichtiger als 204).
 */
final class Kernel
{
    public function __construct(
        private readonly Container $container,
        private readonly Router $router,
        private readonly Logger $logger,
        private readonly Config $config,
    ) {
    }

    /**
     * Jede Antwort (auch Fehler und Preflight) bekommt CORS- und Sicherheits-Header.
     */
    public function handle(Request $request): Response
    {
        return $this->withBrowserHeaders($request, $this->dispatch($request));
    }

    /** Route finden, Middleware und Handler ausführen; jede Ausnahme wird zu einer JSON-Fehlerantwort. */
    private function dispatch(Request $request): Response
    {
        if ($request->method === 'OPTIONS') {
            return new Response('', 204);
        }

        try {
            $match = $this->router->match($request->method, $request->path);
            $request->setRouteParams($match->params);

            $core = fn (Request $request): Response => $this->callHandler($match->handler, $request);

            return $this->runMiddleware($match->middleware, $request, $core);
        } catch (HttpException $e) {
            $this->logSecurityEvent($request, $e);

            return $this->errorResponse($e->getStatus(), $e->getMessage(), $e->getHeaders(), [], $e->getErrors());
        } catch (Throwable $e) {
            $this->logger->error('Unbehandelte Ausnahme: ' . $e->getMessage(), ['exception' => $e]);

            // Details nur im Debug-Modus nach außen geben
            $debug = $this->config->get('app.debug', false)
                ? [
                    'exception' => $e::class,
                    'message'   => $e->getMessage(),
                    'trace'     => explode("\n", $e->getTraceAsString()),
                ]
                : [];

            return $this->errorResponse(500, 'Interner Serverfehler', [], $debug);
        }
    }

    /**
     * CORS nur für die eigene Frontend-Herkunft (FRONTEND_URL) und feste Sicherheits-Header.
     * Header, die der Handler selbst gesetzt hat (z. B. Cache-Control beim PDF), bleiben unverändert.
     */
    private function withBrowserHeaders(Request $request, Response $response): Response
    {
        $isPdf = str_starts_with((string) $response->header('Content-Type'), 'application/pdf');

        $headers = [
            // Antworten enthalten persönliche Daten: nicht in Browser- oder Proxy-Caches ablegen
            'Cache-Control'          => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy'        => 'no-referrer',
            // PDFs dürfen von der eigenen Seite eingebettet werden, JSON nie
            'X-Frame-Options'        => $isPdf ? 'SAMEORIGIN' : 'DENY',
            'Vary'                   => 'Origin',
        ];

        // Eine reine Datenschnittstelle lädt keine Ressourcen. (Nicht beim PDF: der PDF-Viewer des Browsers verträgt es nicht.)
        if (!$isPdf) {
            $headers['Content-Security-Policy'] = "default-src 'none'; frame-ancestors 'none'";
        }

        $allowed = rtrim((string) $this->config->get('app.frontend_url', ''), '/');
        $origin = $request->header('origin');

        if ($allowed !== '' && $origin !== null && rtrim($origin, '/') === $allowed) {
            $headers['Access-Control-Allow-Origin'] = $allowed;
            $headers['Access-Control-Allow-Credentials'] = 'true';

            if ($request->method === 'OPTIONS') {
                $headers['Access-Control-Allow-Headers'] = 'Content-Type, X-CSRF-Token';
                $headers['Access-Control-Allow-Methods'] = 'GET, POST, PUT, PATCH, DELETE, OPTIONS';
                $headers['Access-Control-Max-Age'] = '600';
            }
        }

        return new Response($response->body(), $response->status(), $response->headers() + $headers);
    }

    /**
     * Schreibt sicherheitsrelevante Fehler ins Log (Warnung): fehlgeschlagene Anmeldung und Passwortwechsel,
     * Sperren (429), verweigerte Zugriffe (403, auch ungültiges CSRF-Token). Keine Passwörter, E-Mail nur maskiert.
     */
    private function logSecurityEvent(Request $request, HttpException $e): void
    {
        $watched = in_array($e->getErrorCode(), ['invalid_credentials', 'invalid_old_password'], true)
            || in_array($e->getStatus(), [403, 429], true);

        if (!$watched) {
            return;
        }

        $user = $request->attribute('user');
        $context = [
            'status' => $e->getStatus(),
            'method' => $request->method,
            'path'   => $request->path,
            'ip'     => $request->ip,
            'user'   => is_array($user) ? ($user['id'] ?? null) : null,
        ];

        if ($request->path === '/api/auth/login') {
            try {
                $email = $request->body()['email'] ?? null;
            } catch (HttpException) {
                $email = null; // kaputter JSON-Body: das Protokollieren darf die Fehlerantwort nicht verhindern
            }

            $context['email'] = is_string($email) ? $this->maskEmail($email) : null;
        }

        $this->logger->warning('Sicherheitsereignis: ' . $e->getErrorCode(), $context);
    }

    /** "anna.schulz@example.de" -> "a***@example.de" (genug zum Zuordnen, ohne die Adresse zu speichern) */
    private function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');

        if ($at === false || $at === 0) {
            return '***';
        }

        return mb_substr($email, 0, 1) . '***' . substr($email, $at);
    }

    /**
     * @param array{0: class-string, 1: string}|Closure $handler
     */
    private function callHandler(array|Closure $handler, Request $request): Response
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $handler = [$this->container->get($class), $method];
        }

        return $this->toResponse($handler($request));
    }

    /** Rückgabewert eines Handlers in eine Response umwandeln (siehe Klassenkommentar). */
    private function toResponse(mixed $result): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            $result === null, is_array($result), $result instanceof JsonSerializable => Response::success($result),
            default => throw new LogicException('Ein Handler muss Response, Array, JsonSerializable oder null zurückgeben'),
        };
    }

    /**
     * Baut die Kette so, dass die erste Middleware in der Liste zuerst läuft.
     *
     * @param list<string> $middleware
     */
    private function runMiddleware(array $middleware, Request $request, Closure $core): Response
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            fn (Closure $next, string $class): Closure => fn (Request $request): Response => $this->resolveMiddleware($class)->handle($request, $next),
            $core,
        );

        return $pipeline($request);
    }

    private function resolveMiddleware(string $class): Middleware
    {
        $middleware = $this->container->get($class);

        if (!$middleware instanceof Middleware) {
            throw new LogicException(sprintf('%s implementiert %s nicht', $class, Middleware::class));
        }

        return $middleware;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $debug  Details der Ausnahme (nur im Debug-Modus)
     * @param array<string, string> $errors Fehlermeldungen je Eingabefeld (nur bei Validierungsfehlern)
     */
    private function errorResponse(int $status, string $message, array $headers = [], array $debug = [], array $errors = []): Response
    {
        // "response" bleibt null, außer bei Validierungsfehlern (Meldung je Feld) und im Debug-Modus
        $data = match (true) {
            $errors !== [] => ['errors' => $errors],
            $debug !== []  => ['debug' => $debug],
            default        => null,
        };

        return Response::failure($status, $message, $data, $headers);
    }
}
