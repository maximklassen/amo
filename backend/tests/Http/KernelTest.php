<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\Config;
use App\Core\Container;
use App\Http\HttpException;
use App\Http\Kernel;
use App\Http\Middleware\Middleware;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Support\Logger;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = sys_get_temp_dir() . '/kernel_' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    public function testArrayResultBecomesJson200(): void
    {
        $router = new Router();
        $router->get('/api/ping', static fn (): array => ['pong' => true, 'text' => 'Grüße']);

        $response = $this->kernel($router)->handle(new Request('GET', '/api/ping'));

        self::assertSame(200, $response->status());
        self::assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        self::assertSame(['pong' => true, 'text' => 'Grüße'], $this->decode($response)['response']);
        // Umlaute dürfen nicht als ü-Escapes ausgegeben werden
        self::assertStringContainsString('Grüße', $response->body());
    }

    public function testControllerIsResolvedFromContainerWithAutowiringAndRouteParams(): void
    {
        $router = new Router();
        $router->get('/api/hello/{name}', [KernelTestController::class, 'hello']);

        $response = $this->kernel($router)->handle(new Request('GET', '/api/hello/Anna'));

        self::assertSame(['message' => 'Hallo Anna'], $this->decode($response)['response']);
    }

    public function testEveryResponseUsesTheEnvelopeAndStatusMatchesStatuscode(): void
    {
        $router = new Router();
        $router->get('/api/ok', static fn (): array => ['id' => 5]);

        $ok = $this->kernel($router)->handle(new Request('GET', '/api/ok'));
        self::assertSame(['statuscode' => 200, 'error' => false, 'message' => 'OK', 'response' => ['id' => 5]], $this->decode($ok));

        $missing = $this->kernel($router)->handle(new Request('GET', '/api/nope'));
        self::assertSame(404, $missing->status());
        self::assertSame(['statuscode' => 404, 'error' => true, 'message' => 'Nicht gefunden', 'response' => null], $this->decode($missing));
    }

    public function testNullResultBecomesEnvelopeWithNullResponse(): void
    {
        $router = new Router();
        $router->delete('/api/x', static fn (): null => null);

        $response = $this->kernel($router)->handle(new Request('DELETE', '/api/x'));

        self::assertSame(200, $response->status());
        self::assertSame(['statuscode' => 200, 'error' => false, 'message' => 'OK', 'response' => null], $this->decode($response));
    }

    public function testResponseObjectIsPassedThrough(): void
    {
        $router = new Router();
        $router->post('/api/x', static fn (): Response => Response::json(['id' => 1], 201));

        self::assertSame(201, $this->kernel($router)->handle(new Request('POST', '/api/x'))->status());
    }

    public function testUnknownRouteReturnsJson404(): void
    {
        $response = $this->kernel(new Router())->handle(new Request('GET', '/api/nope'));

        self::assertSame(404, $response->status());
        self::assertSame('Nicht gefunden', $this->decode($response)['message']);
    }

    public function testWrongMethodReturns405WithAllowHeader(): void
    {
        $router = new Router();
        $router->get('/api/x', static fn (): array => []);

        $response = $this->kernel($router)->handle(new Request('POST', '/api/x'));

        self::assertSame(405, $response->status());
        self::assertSame('GET', $response->header('Allow'));
        self::assertSame(405, $this->decode($response)['statuscode']);
    }

    public function testMiddlewareRunsInOrderAroundHandler(): void
    {
        $recorder = new KernelTestRecorder();
        $container = new Container();
        $container->instance(KernelTestRecorder::class, $recorder);

        $router = new Router();
        $router->group('/api', [KernelTestMiddlewareA::class, KernelTestMiddlewareB::class], function (Router $r) use ($recorder): void {
            $r->get('/x', static function () use ($recorder): array {
                $recorder->events[] = 'handler';

                return [];
            });
        });

        $this->kernel($router, container: $container)->handle(new Request('GET', '/api/x'));

        self::assertSame(['A:before', 'B:before', 'handler', 'B:after', 'A:after'], $recorder->events);
    }

    public function testMiddlewareCanShortCircuit(): void
    {
        $recorder = new KernelTestRecorder();
        $container = new Container();
        $container->instance(KernelTestRecorder::class, $recorder);

        $router = new Router();
        $router->get('/api/secret', static function () use ($recorder): array {
            $recorder->events[] = 'handler';

            return [];
        }, [KernelTestDenyMiddleware::class]);

        $response = $this->kernel($router, container: $container)->handle(new Request('GET', '/api/secret'));

        self::assertSame(401, $response->status());
        self::assertSame('Anmeldung erforderlich', $this->decode($response)['message']);
        self::assertSame([], $recorder->events);
    }

    public function testMiddlewareCanModifyRequestAttributes(): void
    {
        $router = new Router();
        $router->get('/api/me', static fn (Request $r): array => ['user' => $r->attribute('user')], [KernelTestUserMiddleware::class]);

        $response = $this->kernel($router)->handle(new Request('GET', '/api/me'));

        self::assertSame(['user' => 'anna'], $this->decode($response)['response']);
    }

    public function testUnexpectedExceptionBecomes500WithoutDetailsAndIsLogged(): void
    {
        $router = new Router();
        $router->get('/api/boom', static fn () => throw new \RuntimeException('geheimes DB-Passwort'));

        $response = $this->kernel($router, debug: false)->handle(new Request('GET', '/api/boom'));
        $body = $this->decode($response);

        self::assertSame(500, $response->status());
        self::assertSame('Interner Serverfehler', $body['message']);
        self::assertTrue($body['error']);
        self::assertNull($body['response']); // keine Details nach außen
        self::assertStringNotContainsString('geheimes', $response->body());

        self::assertFileExists($this->logFile);
        self::assertStringContainsString('geheimes DB-Passwort', (string) file_get_contents($this->logFile));
    }

    public function testDebugModeAddsExceptionDetails(): void
    {
        $router = new Router();
        $router->get('/api/boom', static fn () => throw new \RuntimeException('Detail'));

        $body = $this->decode($this->kernel($router, debug: true)->handle(new Request('GET', '/api/boom')));

        self::assertSame('Detail', $body['response']['debug']['message']);
        self::assertSame(\RuntimeException::class, $body['response']['debug']['exception']);
    }

    public function testInvalidJsonBodyReturns400(): void
    {
        $router = new Router();
        $router->post('/api/echo', static fn (Request $r): array => $r->body());

        $request = new Request('POST', '/api/echo', headers: ['Content-Type' => 'application/json'], rawBody: '{kaputt');
        $response = $this->kernel($router)->handle($request);

        self::assertSame(400, $response->status());
        self::assertTrue($this->decode($response)['error']);
    }

    public function testJsonBodyReachesHandler(): void
    {
        $router = new Router();
        $router->post('/api/echo', static fn (Request $r): array => $r->body());

        $request = new Request('POST', '/api/echo', headers: ['Content-Type' => 'application/json'], rawBody: '{"a":1}');

        self::assertSame(['a' => 1], $this->decode($this->kernel($router)->handle($request))['response']);
    }

    public function testUnsupportedHandlerResultBecomes500(): void
    {
        $router = new Router();
        $router->get('/api/x', static fn (): string => 'Text');

        self::assertSame(500, $this->kernel($router)->handle(new Request('GET', '/api/x'))->status());
    }

    public function testHttpExceptionFromHandlerKeepsStatusAndHeaders(): void
    {
        $router = new Router();
        $router->get('/api/x', static fn () => throw new HttpException(429, 'rate_limited', 'Zu viele Anfragen', ['Retry-After' => '30']));

        $response = $this->kernel($router)->handle(new Request('GET', '/api/x'));

        self::assertSame(429, $response->status());
        self::assertSame('30', $response->header('Retry-After'));
        self::assertSame('Zu viele Anfragen', $this->decode($response)['message']);
    }

    public function testValidationErrorsAreListedPerField(): void
    {
        $router = new Router();
        $router->post('/api/x', static fn () => throw HttpException::validation(['email' => 'E-Mail ungültig']));

        $response = $this->kernel($router)->handle(new Request('POST', '/api/x'));
        $body = $this->decode($response);

        self::assertSame(400, $response->status()); // laut API-Vertrag 400 (nicht 422)
        self::assertSame('Die Eingaben sind ungültig', $body['message']);
        self::assertSame(['errors' => ['email' => 'E-Mail ungültig']], $body['response']);
    }

    // ---------- Sicherheits-Header und CORS ----------

    public function testEveryResponseHasSecurityHeaders(): void
    {
        $router = new Router();
        $router->get('/api/ok', static fn (): array => []);

        foreach (['/api/ok', '/api/nope'] as $path) { // Erfolg und Fehler
            $response = $this->kernel($router)->handle(new Request('GET', $path));

            self::assertSame('no-store', $response->header('Cache-Control'), $path);
            self::assertSame('nosniff', $response->header('X-Content-Type-Options'), $path);
            self::assertSame('no-referrer', $response->header('Referrer-Policy'), $path);
            self::assertSame('DENY', $response->header('X-Frame-Options'), $path);
            self::assertSame("default-src 'none'; frame-ancestors 'none'", $response->header('Content-Security-Policy'), $path);
        }
    }

    public function testPdfKeepsItsOwnCacheControlAndAllowsSameOriginFraming(): void
    {
        $router = new Router();
        $router->get('/api/pdf', static fn (): Response => Response::pdf('%PDF-1.4', 'Rechnung.pdf'));

        $response = $this->kernel($router)->handle(new Request('GET', '/api/pdf'));

        self::assertSame('private, no-store', $response->header('Cache-Control'));
        self::assertSame('SAMEORIGIN', $response->header('X-Frame-Options'));
        self::assertNull($response->header('Content-Security-Policy'));
    }

    public function testCorsAllowsOnlyTheConfiguredFrontendOrigin(): void
    {
        $router = new Router();
        $router->get('/api/ok', static fn (): array => []);

        $ok = $this->kernel($router)->handle(new Request('GET', '/api/ok', headers: ['Origin' => 'http://localhost:5173']));
        self::assertSame('http://localhost:5173', $ok->header('Access-Control-Allow-Origin'));
        self::assertSame('true', $ok->header('Access-Control-Allow-Credentials'));
        self::assertSame('Origin', $ok->header('Vary'));

        $foreign = $this->kernel($router)->handle(new Request('GET', '/api/ok', headers: ['Origin' => 'https://evil.example']));
        self::assertNull($foreign->header('Access-Control-Allow-Origin'));
        self::assertNull($foreign->header('Access-Control-Allow-Credentials'));

        self::assertNull($this->kernel($router)->handle(new Request('GET', '/api/ok'))->header('Access-Control-Allow-Origin')); // ohne Origin
    }

    public function testCorsOriginComesFromConfigurationNotFromCode(): void
    {
        $router = new Router();
        $router->get('/api/ok', static fn (): array => []);

        $kernel = $this->kernel($router, frontendUrl: 'https://garten.example.de/');

        self::assertSame('https://garten.example.de', $kernel->handle(new Request('GET', '/api/ok', headers: ['Origin' => 'https://garten.example.de']))->header('Access-Control-Allow-Origin'));
        self::assertNull($kernel->handle(new Request('GET', '/api/ok', headers: ['Origin' => 'http://localhost:5173']))->header('Access-Control-Allow-Origin'));
    }

    public function testErrorResponsesAlsoCarryCorsHeaders(): void
    {
        $response = $this->kernel(new Router())->handle(new Request('GET', '/api/nope', headers: ['Origin' => 'http://localhost:5173']));

        self::assertSame(404, $response->status());
        self::assertSame('http://localhost:5173', $response->header('Access-Control-Allow-Origin'));
    }

    public function testPreflightForAllowedOriginAndForForeignOrigin(): void
    {
        $router = new Router();
        $allowed = $this->kernel($router)->handle(new Request('OPTIONS', '/api/profile', headers: ['Origin' => 'http://localhost:5173']));

        self::assertSame(204, $allowed->status());
        self::assertSame('http://localhost:5173', $allowed->header('Access-Control-Allow-Origin'));
        self::assertSame('Content-Type, X-CSRF-Token', $allowed->header('Access-Control-Allow-Headers'));
        self::assertStringContainsString('PUT', (string) $allowed->header('Access-Control-Allow-Methods'));

        $foreign = $this->kernel($router)->handle(new Request('OPTIONS', '/api/profile', headers: ['Origin' => 'https://evil.example']));
        self::assertSame(204, $foreign->status());
        self::assertNull($foreign->header('Access-Control-Allow-Origin'));
        self::assertNull($foreign->header('Access-Control-Allow-Methods'));
    }

    // ---------- Protokollierung von Sicherheitsereignissen ----------

    public function testSecurityEventsAreLoggedWithoutSecrets(): void
    {
        $router = new Router();
        $router->post('/api/auth/login', static fn () => throw new HttpException(401, 'invalid_credentials', 'E-Mail oder Passwort falsch'));
        $router->post('/api/admin', static fn () => throw HttpException::forbidden());
        $router->post('/api/limited', static fn () => throw HttpException::tooManyRequests(60));

        $login = new Request('POST', '/api/auth/login', headers: ['Content-Type' => 'application/json'], rawBody: '{"email":"anna.schulz@example.de","password":"GeheimesPasswort1!"}', ip: '10.1.2.3');
        $this->kernel($router)->handle($login);
        $this->kernel($router)->handle(new Request('POST', '/api/admin', ip: '10.1.2.3'));
        $this->kernel($router)->handle(new Request('POST', '/api/limited', ip: '10.1.2.3'));

        $log = (string) file_get_contents($this->logFile);

        self::assertStringContainsString('Sicherheitsereignis: invalid_credentials', $log);
        self::assertStringContainsString('Sicherheitsereignis: forbidden', $log);
        self::assertStringContainsString('Sicherheitsereignis: too_many_requests', $log);
        self::assertStringContainsString('10.1.2.3', $log);
        self::assertStringContainsString('a***@example.de', $log);
        self::assertStringNotContainsString('anna.schulz', $log);
        self::assertStringNotContainsString('GeheimesPasswort1!', $log);
    }

    public function testOrdinaryErrorsAreNotLoggedAsSecurityEvents(): void
    {
        $router = new Router();
        $router->get('/api/x', static fn () => throw HttpException::notFound());
        $router->get('/api/y', static fn () => throw HttpException::unauthorized());

        $this->kernel($router)->handle(new Request('GET', '/api/x'));
        $this->kernel($router)->handle(new Request('GET', '/api/y'));
        $this->kernel($router)->handle(new Request('GET', '/api/nope'));

        self::assertFalse(is_file($this->logFile));
    }

    public function testBrokenJsonOnLoginDoesNotBreakTheErrorResponse(): void
    {
        $router = new Router();
        $router->post('/api/auth/login', static fn () => throw HttpException::forbidden());

        $request = new Request('POST', '/api/auth/login', headers: ['Content-Type' => 'application/json'], rawBody: '{kaputt');

        self::assertSame(403, $this->kernel($router)->handle($request)->status());
    }

    private function kernel(Router $router, bool $debug = false, ?Container $container = null, string $frontendUrl = 'http://localhost:5173'): Kernel
    {
        return new Kernel(
            $container ?? new Container(),
            $router,
            new Logger($this->logFile),
            new Config(['app' => ['debug' => $debug, 'frontend_url' => $frontendUrl]]),
        );
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        return json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    }
}

final class KernelTestRecorder
{
    /** @var list<string> */
    public array $events = [];
}

final class KernelTestGreeter
{
    public function hello(string $name): string
    {
        return 'Hallo ' . $name;
    }
}

final class KernelTestController
{
    public function __construct(private readonly KernelTestGreeter $greeter)
    {
    }

    public function hello(Request $request): array
    {
        return ['message' => $this->greeter->hello((string) $request->param('name'))];
    }
}

final class KernelTestMiddlewareA implements Middleware
{
    public function __construct(private readonly KernelTestRecorder $recorder)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $this->recorder->events[] = 'A:before';
        $response = $next($request);
        $this->recorder->events[] = 'A:after';

        return $response;
    }
}

final class KernelTestMiddlewareB implements Middleware
{
    public function __construct(private readonly KernelTestRecorder $recorder)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        $this->recorder->events[] = 'B:before';
        $response = $next($request);
        $this->recorder->events[] = 'B:after';

        return $response;
    }
}

final class KernelTestDenyMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        throw HttpException::unauthorized();
    }
}

final class KernelTestUserMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $request->setAttribute('user', 'anna');

        return $next($request);
    }
}
