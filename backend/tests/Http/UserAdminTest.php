<?php

declare(strict_types=1);

namespace Tests\Http;

/** Mitgliederverwaltung: /api/admin/users (Liste, Rolle, Sperren) und die Wirkung der Sperre auf Login und Sitzung. */
final class UserAdminTest extends ApiTestCase
{
    private int $annaId;
    private int $bobId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE leases (
            id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
            start_date DATE NOT NULL, end_date DATE NULL)');

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->bobId = $this->insertUser('bob@example.de', 'geheim123', 'bewerber');
        $this->db->execute("UPDATE users_data SET first_name = 'Anna', last_name = 'Schulz' WHERE user_id = {$this->annaId}");
        $this->db->execute("UPDATE users_data SET first_name = 'Bob', last_name = 'Meier' WHERE user_id = {$this->bobId}");
    }

    private function vorstand(): string
    {
        return $this->loginAs('vorstand', 'v@example.de');
    }

    public function testListContainsAllMembersWithoutPasswordHash(): void
    {
        $token = $this->vorstand();

        [$status, $body] = $this->call('GET', '/api/admin/users', null, $token);

        self::assertSame(200, $status);
        self::assertSame(3, count($body['response']));
        self::assertFalse(str_contains(json_encode($body), 'password'));
        self::assertSame(['id', 'email', 'role', 'first_name', 'last_name', 'phone', 'blocked', 'blocked_at', 'created_at'], array_keys($body['response'][0]));
    }

    public function testListFilters(): void
    {
        $token = $this->vorstand();

        $byRole = $this->call('GET', '/api/admin/users?role=bewerber', null, $token)[1]['response'];
        self::assertSame(['bob@example.de'], array_column($byRole, 'email'));

        $bySearch = $this->call('GET', '/api/admin/users?search=schul', null, $token)[1]['response'];
        self::assertSame(['anna@example.de'], array_column($bySearch, 'email'));

        // LIKE-Zeichen werden wörtlich gesucht
        self::assertSame(0, count($this->call('GET', '/api/admin/users?search=%25', null, $token)[1]['response']));

        $this->db->execute("UPDATE users SET blocked_at = '2026-12-01 10:00:00' WHERE id = {$this->bobId}");
        $blocked = $this->call('GET', '/api/admin/users?blocked=true', null, $token)[1]['response'];
        self::assertSame(['bob@example.de'], array_column($blocked, 'email'));
        self::assertTrue($blocked[0]['blocked']);

        self::assertSame(400, $this->call('GET', '/api/admin/users?role=chef', null, $token)[0]);
    }

    public function testOnlyVorstandHasAccess(): void
    {
        self::assertSame(401, $this->call('GET', '/api/admin/users')[0]);

        $token = $this->loginAs('paechter', 'anna@example.de', 'geheim123');
        self::assertSame(403, $this->call('GET', '/api/admin/users', null, $token)[0]);
        self::assertSame(403, $this->call('PUT', "/api/admin/users/{$this->bobId}/role", ['role' => 'vorstand'], $token)[0]);
        self::assertSame(403, $this->call('POST', "/api/admin/users/{$this->bobId}/block", [], $token)[0]);
        self::assertSame('bewerber', $this->db->first("SELECT role FROM users WHERE id = {$this->bobId}")['role']);
    }

    public function testChangeRole(): void
    {
        $token = $this->vorstand();

        [$status, $body] = $this->call('PUT', "/api/admin/users/{$this->bobId}/role", ['role' => 'paechter'], $token);

        self::assertSame(200, $status);
        self::assertSame('paechter', $body['response']['role']);
        self::assertSame('paechter', $this->db->first("SELECT role FROM users WHERE id = {$this->bobId}")['role']);
    }

    public function testInvalidRoleAndUnknownUser(): void
    {
        $token = $this->vorstand();

        self::assertSame(400, $this->call('PUT', "/api/admin/users/{$this->bobId}/role", ['role' => 'chef'], $token)[0]);
        self::assertSame(400, $this->call('PUT', "/api/admin/users/{$this->bobId}/role", [], $token)[0]);
        self::assertSame(404, $this->call('PUT', '/api/admin/users/999/role', ['role' => 'paechter'], $token)[0]);
        self::assertSame(404, $this->call('POST', '/api/admin/users/999/block', [], $token)[0]);
    }

    public function testVorstandCannotChangeOrBlockSelf(): void
    {
        $token = $this->vorstand();
        $selfId = (int) $this->db->first("SELECT id FROM users WHERE email = 'v@example.de'")['id'];

        self::assertSame(409, $this->call('PUT', "/api/admin/users/{$selfId}/role", ['role' => 'paechter'], $token)[0]);
        self::assertSame(409, $this->call('POST', "/api/admin/users/{$selfId}/block", [], $token)[0]);
        self::assertSame('vorstand', $this->db->first("SELECT role FROM users WHERE id = {$selfId}")['role']);
        self::assertTrue($this->db->first("SELECT blocked_at FROM users WHERE id = {$selfId}")['blocked_at'] === null);
    }

    public function testPaechterWithLeaseCannotBecomeBewerber(): void
    {
        $token = $this->vorstand();
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date, end_date) VALUES (1, {$this->annaId}, '2020-03-01', NULL)");

        self::assertSame(409, $this->call('PUT', "/api/admin/users/{$this->annaId}/role", ['role' => 'bewerber'], $token)[0]);

        $this->db->execute("UPDATE leases SET end_date = '2024-01-01'");
        self::assertSame(200, $this->call('PUT', "/api/admin/users/{$this->annaId}/role", ['role' => 'bewerber'], $token)[0]);
    }

    public function testBlockedAccountCannotLogIn(): void
    {
        $token = $this->vorstand();
        self::assertSame(200, $this->call('POST', "/api/admin/users/{$this->bobId}/block", [], $token)[0]);
        self::assertSame(true, $this->db->first("SELECT blocked_at FROM users WHERE id = {$this->bobId}")['blocked_at'] !== null);

        // neue Sitzung (anderer Browser)
        $this->session->invalidate();
        $csrf = $this->csrfToken();

        [$status, $body] = $this->call('POST', '/api/auth/login', ['email' => 'bob@example.de', 'password' => 'geheim123'], $csrf);
        self::assertSame(403, $status);
        self::assertTrue($body['error']);

        // falsches Passwort verrät den Sperrstatus nicht
        self::assertSame(401, $this->call('POST', '/api/auth/login', ['email' => 'bob@example.de', 'password' => 'falsch'], $csrf)[0]);
    }

    public function testBlockEndsOpenSessionImmediately(): void
    {
        $bobToken = $this->loginAs('bewerber', 'bob@example.de', 'geheim123');
        self::assertSame(200, $this->call('GET', '/api/profile', null, $bobToken)[0]);

        // Sperre direkt in der Datenbank (die Session gehört weiter Bob)
        $this->db->execute("UPDATE users SET blocked_at = '2026-12-03 09:00:00' WHERE id = {$this->bobId}");

        self::assertSame(401, $this->call('GET', '/api/profile', null, $bobToken)[0]);
        self::assertTrue($this->call('GET', '/api/auth/me')[1]['response']['user'] === null);
    }

    public function testUnblock(): void
    {
        $token = $this->vorstand();
        $this->call('POST', "/api/admin/users/{$this->bobId}/block", [], $token);

        [$status, $body] = $this->call('POST', "/api/admin/users/{$this->bobId}/unblock", [], $token);

        self::assertSame(200, $status);
        self::assertFalse($body['response']['blocked']);

        $this->session->invalidate();
        $csrf = $this->csrfToken();
        self::assertSame(200, $this->call('POST', '/api/auth/login', ['email' => 'bob@example.de', 'password' => 'geheim123'], $csrf)[0]);
    }
}
