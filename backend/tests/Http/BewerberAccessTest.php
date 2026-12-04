<?php

declare(strict_types=1);

namespace Tests\Http;

/** Bewerber dürfen Benachrichtigungen nutzen, aber nicht auf Pächter-Bereiche (Zähler, Rechnungen) zugreifen. */
final class BewerberAccessTest extends ApiTestCase
{
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL DEFAULT \'info\',
            title VARCHAR(150) NOT NULL, body TEXT NULL, link VARCHAR(255) NULL, read_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');

        $this->userId = $this->insertUser('bea@example.de', 'geheim123', 'bewerber');
        $this->db->execute("INSERT INTO notifications (user_id, title) VALUES ({$this->userId}, 'Parzellenangebot')");
    }

    public function testBewerberCanReadOwnNotifications(): void
    {
        $token = $this->loginAs('bewerber', 'bea@example.de', 'geheim123');

        self::assertSame(200, $this->call('PUT', '/api/mein-garten/benachrichtigungen/1/read', [], $token)[0]);
        self::assertTrue($this->db->first('SELECT read_at FROM notifications WHERE id = 1')['read_at'] !== null);

        $this->db->execute("INSERT INTO notifications (user_id, title) VALUES ({$this->userId}, 'Zweite')");
        self::assertSame(200, $this->call('PUT', '/api/mein-garten/benachrichtigungen/read', [], $token)[0]);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM notifications WHERE read_at IS NULL')['c']);
    }

    public function testBewerberCannotAccessTenantAreas(): void
    {
        $token = $this->loginAs('bewerber', 'bea@example.de', 'geheim123');

        foreach (['/api/mein-garten/zaehler', '/api/mein-garten/rechnungen', '/api/mein-garten/rechnungen/1'] as $path) {
            self::assertSame(403, $this->call('GET', $path, null, $token)[0], $path);
        }
    }

    public function testNotificationsRequireLogin(): void
    {
        self::assertSame(401, $this->call('GET', '/api/mein-garten/benachrichtigungen')[0]);
    }
}
