<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Sicherheits-Audit aller Routen aus routes/api.php: Zugriffsmatrix und CSRF.
 *
 * Für jede Route ist die Mindestberechtigung festgehalten. Geprüft wird nur, was abgewiesen werden MUSS
 * (die Middleware antwortet, bevor der Controller Tabellen braucht):
 * - Gast an geschützter Route → 401
 * - Bewerber an Pächter-/Vorstandsroute → 403, Pächter an Vorstandsroute → 403
 * - jede ändernde Anfrage ohne gültigen CSRF-Token → 403, auch für den Vorstand
 *
 * Neue Route? Hier eintragen – testEveryRouteIsListed() schlägt sonst fehl.
 */
final class EndpointAccessTest extends ApiTestCase
{
    private const PUBLIC = 'public';
    private const AUTH = 'auth';
    private const PAECHTER = 'paechter';
    private const VORSTAND = 'vorstand';

    /** @var list<array{0: string, 1: string, 2: string}> [Methode, Pfad, Mindestberechtigung] */
    private const ROUTES = [
        ['GET', '/api/health', self::PUBLIC],
        ['GET', '/api/auth/me', self::PUBLIC],
        ['POST', '/api/auth/register', self::PUBLIC],
        ['POST', '/api/auth/login', self::PUBLIC],
        ['POST', '/api/auth/logout', self::AUTH],
        ['POST', '/api/auth/regeln', self::AUTH],

        ['GET', '/api/mein-garten/zaehler', self::PAECHTER],
        ['POST', '/api/mein-garten/zaehler/1/readings', self::PAECHTER],
        ['GET', '/api/mein-garten/rechnungen', self::PAECHTER],
        ['GET', '/api/mein-garten/rechnungen/1', self::PAECHTER],
        ['GET', '/api/mein-garten/rechnungen/1/pdf', self::PAECHTER],
        ['GET', '/api/mein-garten/arbeitsstunden', self::PAECHTER],

        ['GET', '/api/mein-garten/benachrichtigungen', self::AUTH],
        ['PUT', '/api/mein-garten/benachrichtigungen/1/read', self::AUTH],
        ['PUT', '/api/mein-garten/benachrichtigungen/read', self::AUTH],

        ['GET', '/api/geraete', self::PAECHTER],
        ['POST', '/api/geraete', self::VORSTAND],
        ['DELETE', '/api/geraete/1', self::VORSTAND],
        ['POST', '/api/geraete/1/buchungen', self::PAECHTER],
        ['DELETE', '/api/geraete/buchungen/1', self::PAECHTER],

        ['GET', '/api/admin/users', self::VORSTAND],
        ['PUT', '/api/admin/users/1/role', self::VORSTAND],
        ['POST', '/api/admin/users/1/block', self::VORSTAND],
        ['POST', '/api/admin/users/1/unblock', self::VORSTAND],
        ['GET', '/api/admin/invoices', self::VORSTAND],
        ['PUT', '/api/admin/invoices/1/status', self::VORSTAND],
        ['GET', '/api/admin/invoices/1/pdf', self::VORSTAND],
        ['GET', '/api/admin/billing', self::VORSTAND],
        ['POST', '/api/admin/billing', self::VORSTAND],

        ['GET', '/api/parcels', self::PUBLIC],
        ['GET', '/api/parcels/1', self::PUBLIC],
        ['PUT', '/api/parcels/1', self::VORSTAND],
        ['POST', '/api/parcels/1/notifications', self::VORSTAND],
        ['GET', '/api/parcels/1/arbeitsstunden', self::VORSTAND],
        ['PUT', '/api/parcels/1/arbeitsstunden', self::VORSTAND],

        ['GET', '/api/waitlist', self::VORSTAND],
        ['POST', '/api/waitlist/1/offer', self::VORSTAND],
        ['POST', '/api/waitlist', self::AUTH],
        ['GET', '/api/waitlist/my', self::AUTH],
        ['POST', '/api/waitlist/1/withdraw', self::AUTH],
        ['POST', '/api/waitlist/1/accept', self::AUTH],
        ['POST', '/api/waitlist/1/decline', self::AUTH],

        ['GET', '/api/profile', self::AUTH],
        ['PUT', '/api/profile', self::AUTH],
        ['PUT', '/api/profile/password', self::AUTH],

        ['GET', '/api/posts', self::PAECHTER],
        ['GET', '/api/posts/1', self::PAECHTER],
        ['POST', '/api/posts', self::PAECHTER],
        ['PUT', '/api/posts/1', self::PAECHTER],
        ['DELETE', '/api/posts/1', self::PAECHTER],
    ];

    /** Rang der Rollen: wer mindestens diese Stufe hat, kommt durch */
    private const LEVEL = [self::PUBLIC => 0, self::AUTH => 1, 'bewerber' => 1, self::PAECHTER => 2, self::VORSTAND => 3];

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function routes(): iterable
    {
        foreach (self::ROUTES as [$method, $path, $access]) {
            yield "$method $path" => [$method, $path, $access];
        }
    }

    private static function isWrite(string $method): bool
    {
        return !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    #[DataProvider('routes')]
    public function testGuestIsRejectedFromProtectedRoutes(string $method, string $path, string $access): void
    {
        if ($access === self::PUBLIC) {
            $this->expectNotToPerformAssertions();
            return;
        }

        $token = self::isWrite($method) ? $this->csrfToken() : null;

        self::assertSame(401, $this->call($method, $path, self::isWrite($method) ? [] : null, $token)[0]);
    }

    #[DataProvider('routes')]
    public function testRolesBelowMinimumGet403(string $method, string $path, string $access): void
    {
        $checked = false;

        foreach (['bewerber', 'paechter'] as $role) {
            if (self::LEVEL[$role] >= self::LEVEL[$access]) {
                continue;
            }

            $token = $this->loginAs($role, "$role@example.de");
            [$status] = $this->call($method, $path, self::isWrite($method) ? [] : null, self::isWrite($method) ? $token : null);

            self::assertSame(403, $status, "$role darf $method $path nicht");
            $checked = true;
        }

        if (!$checked) {
            $this->expectNotToPerformAssertions();
        }
    }

    #[DataProvider('routes')]
    public function testWritesWithoutCsrfTokenAreRejected(string $method, string $path, string $access): void
    {
        if (!self::isWrite($method)) {
            $this->expectNotToPerformAssertions();
            return;
        }

        $this->loginAs('vorstand', 'vorstand@example.de');

        foreach ([null, '', 'falsch'] as $token) {
            [$status, $body] = $this->call($method, $path, [], $token);

            self::assertSame(403, $status, "$method $path ohne CSRF-Token");
            self::assertSame('Ungültiges oder fehlendes CSRF-Token', $body['message']);
        }
    }

    /** Jede Route aus routes/api.php steht in der Matrix (sonst würde eine neue Route ungeprüft bleiben). */
    public function testEveryRouteIsListed(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/routes/api.php');
        preg_match_all('/\$r->(get|post|put|patch|delete)\(/', $source, $matches);

        self::assertCount(count($matches[0]), self::ROUTES, 'Anzahl der Routen in routes/api.php und in der Matrix weicht ab');
    }
}
