<?php

declare(strict_types=1);

namespace Tests\Http;

/** POST /api/parcels/{id}/notifications: Hinweis des Vorstands an den aktuellen Pächter einer Parzelle. */
final class ParcelNotificationTest extends ApiTestCase
{
    private int $annaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE parcels (
            id INTEGER PRIMARY KEY AUTOINCREMENT, number VARCHAR(10) NOT NULL UNIQUE, size_m2 INTEGER NOT NULL,
            has_water BOOLEAN NOT NULL DEFAULT 0, has_power BOOLEAN NOT NULL DEFAULT 0, has_hut BOOLEAN NOT NULL DEFAULT 0,
            svg_path TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT \'frei\')');
        $this->db->execute('CREATE TABLE leases (
            id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
            start_date DATE NOT NULL, end_date DATE NULL)');
        $this->db->execute('CREATE TABLE notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL DEFAULT \'info\',
            title VARCHAR(150) NOT NULL, body TEXT NULL, link VARCHAR(255) NULL, read_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->db->execute("UPDATE users_data SET first_name = 'Anna', last_name = 'Schulz' WHERE user_id = {$this->annaId}");

        $this->db->execute("INSERT INTO parcels (id, number, size_m2, svg_path, status) VALUES (1, '1', 300, 'M1 1 h5 v5 z', 'verpachtet'), (2, '2', 250, 'M2 2 h5 v5 z', 'frei')");
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date, end_date) VALUES (1, {$this->annaId}, '2020-03-01', NULL)");
    }

    /** @return array<string, string> */
    private function valid(): array
    {
        return ['type' => 'hinweis', 'title' => 'Hecke schneiden', 'body' => 'Bitte bis Ende November.'];
    }

    public function testVorstandCreatesNotificationForCurrentTenant(): void
    {
        $token = $this->loginAs('vorstand', 'v@example.de');

        [$status, $body] = $this->call('POST', '/api/parcels/1/notifications', $this->valid(), $token);

        self::assertSame(201, $status);
        self::assertSame('hinweis', $body['response']['type']);
        self::assertSame('Anna Schulz', $body['response']['recipient']);

        $row = $this->db->first('SELECT * FROM notifications');
        self::assertSame($this->annaId, (int) $row['user_id']);
        self::assertSame('hinweis', $row['type']);
        self::assertSame('Hecke schneiden', $row['title']);
        self::assertSame('Bitte bis Ende November.', $row['body']);
        self::assertNull($row['read_at']);
    }

    public function testBodyIsOptional(): void
    {
        $token = $this->loginAs('vorstand', 'v@example.de');

        [$status] = $this->call('POST', '/api/parcels/1/notifications', ['type' => 'info', 'title' => 'Hallo'], $token);

        self::assertSame(201, $status);
        self::assertNull($this->db->first('SELECT body FROM notifications')['body']);
    }

    public function testRequiresLoginAndVorstandRole(): void
    {
        self::assertSame(401, $this->call('POST', '/api/parcels/1/notifications', $this->valid(), $this->call('GET', '/api/auth/me')[1]['response']['csrf_token'])[0]);

        $token = $this->loginAs('paechter', 'anna@example.de', 'geheim123');
        self::assertSame(403, $this->call('POST', '/api/parcels/1/notifications', $this->valid(), $token)[0]);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM notifications')['c']);
    }

    public function testParcelWithoutTenantReturns409(): void
    {
        $token = $this->loginAs('vorstand', 'v@example.de');

        [$status, $body] = $this->call('POST', '/api/parcels/2/notifications', $this->valid(), $token);

        self::assertSame(409, $status);
        self::assertSame('Diese Parzelle hat keinen aktuellen Pächter', $body['message']);
    }

    public function testEndedLeaseIsNoTenant(): void
    {
        $this->db->execute("UPDATE leases SET end_date = '2021-01-01'");
        $token = $this->loginAs('vorstand', 'v@example.de');

        self::assertSame(409, $this->call('POST', '/api/parcels/1/notifications', $this->valid(), $token)[0]);
    }

    public function testUnknownParcelReturns404(): void
    {
        $token = $this->loginAs('vorstand', 'v@example.de');

        self::assertSame(404, $this->call('POST', '/api/parcels/99/notifications', $this->valid(), $token)[0]);
    }

    public function testInvalidInputReturns400WithFieldErrors(): void
    {
        $token = $this->loginAs('vorstand', 'v@example.de');

        [$status, $body] = $this->call('POST', '/api/parcels/1/notifications', ['type' => 'spam', 'title' => ''], $token);

        self::assertSame(400, $status);
        self::assertArrayHasKey('type', $body['response']['errors']);
        self::assertArrayHasKey('title', $body['response']['errors']);

        [$status, $body] = $this->call('POST', '/api/parcels/1/notifications', ['type' => 'info', 'title' => str_repeat('x', 151)], $token);
        self::assertSame(400, $status);
        self::assertArrayHasKey('title', $body['response']['errors']);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM notifications')['c']);
    }

    public function testCsrfTokenIsRequired(): void
    {
        $this->loginAs('vorstand', 'v@example.de');

        self::assertSame(403, $this->call('POST', '/api/parcels/1/notifications', $this->valid())[0]);
    }
}
