<?php

declare(strict_types=1);

namespace Tests\Http;

/** Schwarzes Brett (Pinnwand): Lesen, Erstellen, Bearbeiten, Löschen und Moderation durch den Vorstand. */
final class PostsTest extends ApiTestCase
{
    private int $annaId;
    private int $bertId;
    private int $vorstandId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE posts (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title VARCHAR(150) NOT NULL,
            body TEXT NOT NULL, category VARCHAR(20) NOT NULL DEFAULT \'sonstiges\', image_path VARCHAR(255) NULL,
            is_visible BOOLEAN NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->execute('CREATE TABLE notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL DEFAULT \'info\',
            title VARCHAR(150) NOT NULL, body TEXT NULL, link VARCHAR(255) NULL, read_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->bertId = $this->insertUser('bert@example.de', 'geheim123', 'paechter');
        $this->vorstandId = $this->insertUser('vorstand@example.de', 'geheim123', 'vorstand');

        $this->db->execute("INSERT INTO posts (id, user_id, title, body, category) VALUES
            (1, {$this->annaId}, 'Tomaten abzugeben', 'Zehn Pflanzen', 'verschenken'),
            (2, {$this->bertId}, 'Suche Spaten', 'Für das Wochenende', 'suche')");
    }

    private function postCount(): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM posts');
    }

    public function testGuestCanNeitherReadNorWrite(): void
    {
        // Beiträge enthalten Namen von Mitgliedern: nicht öffentlich
        self::assertSame(401, $this->call('GET', '/api/posts')[0]);
        self::assertSame(401, $this->call('GET', '/api/posts/1')[0]);

        $token = $this->csrfToken();
        self::assertSame(401, $this->call('DELETE', '/api/posts/1', null, $token)[0]);
        self::assertSame(401, $this->call('POST', '/api/posts', ['title' => 'x', 'body' => 'y', 'category' => 'suche'], $token)[0]);
    }

    public function testMemberReadsPostsWithFilter(): void
    {
        $this->loginAs('paechter', 'anna@example.de');

        [$status, $body] = $this->call('GET', '/api/posts');
        self::assertSame(200, $status);
        self::assertCount(2, $body['response']);
        self::assertSame($this->annaId, $body['response'][1]['author']['id']);

        self::assertCount(1, $this->call('GET', '/api/posts?category=suche')[1]['response']);
        self::assertSame(400, $this->call('GET', '/api/posts?category=quatsch')[0]);
        self::assertSame(404, $this->call('GET', '/api/posts/99')[0]);
    }

    public function testBodyLengthIsLimited(): void
    {
        $token = $this->loginAs('paechter', 'anna@example.de');

        self::assertSame(400, $this->call('POST', '/api/posts', ['title' => 'x', 'body' => str_repeat('a', 5001), 'category' => 'suche'], $token)[0]);
        self::assertSame(201, $this->call('POST', '/api/posts', ['title' => 'x', 'body' => str_repeat('a', 5000), 'category' => 'suche'], $token)[0]);
    }

    public function testBewerberHasNoAccess(): void
    {
        $token = $this->loginAs('bewerber', 'bewerber@example.de');

        self::assertSame(403, $this->call('GET', '/api/posts')[0]);
        self::assertSame(403, $this->call('POST', '/api/posts', ['title' => 'x', 'body' => 'y', 'category' => 'suche'], $token)[0]);
    }

    public function testAuthorCreatesEditsAndDeletesOwnPost(): void
    {
        $token = $this->loginAs('paechter', 'anna@example.de');

        [$status, $body] = $this->call('POST', '/api/posts', ['title' => 'Leiter', 'body' => 'Zu verleihen', 'category' => 'tausch'], $token);
        self::assertSame(201, $status);
        $id = $body['response']['id'];

        [$status, $body] = $this->call('PUT', "/api/posts/$id", ['title' => 'Leiter (3 m)', 'body' => 'Zu verleihen', 'category' => 'tausch'], $token);
        self::assertSame(200, $status);
        self::assertSame('Leiter (3 m)', $body['response']['title']);

        [$status, $body] = $this->call('DELETE', "/api/posts/$id", null, $token);
        self::assertSame(200, $status);
        self::assertSame(['ok' => true, 'moderated' => false], $body['response']);
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM notifications'));
    }

    public function testPaechterCannotModifyForeignPost(): void
    {
        $token = $this->loginAs('paechter', 'anna@example.de');

        self::assertSame(403, $this->call('DELETE', '/api/posts/2', null, $token)[0]);
        self::assertSame(403, $this->call('PUT', '/api/posts/2', ['title' => 'x', 'body' => 'y', 'category' => 'suche'], $token)[0]);
        self::assertSame(2, $this->postCount());
    }

    public function testVorstandDeletesForeignPostAndAuthorIsNotified(): void
    {
        $token = $this->loginAs('vorstand', 'vorstand@example.de');

        [$status, $body] = $this->call('DELETE', '/api/posts/1', ['reason' => 'Verstößt gegen die Gartenordnung'], $token);

        self::assertSame(200, $status);
        self::assertSame(['ok' => true, 'moderated' => true], $body['response']);
        self::assertSame(1, $this->postCount());

        $notification = $this->db->first('SELECT user_id, type, title, body, link FROM notifications');
        self::assertSame($this->annaId, (int) $notification['user_id']);
        self::assertSame('hinweis', $notification['type']);
        self::assertSame('Beitrag entfernt: Tomaten abzugeben', $notification['title']);
        self::assertStringContainsString('Begründung: Verstößt gegen die Gartenordnung', $notification['body']);
        self::assertSame('/schwarzes-brett', $notification['link']);
    }

    public function testVorstandDeleteWithoutReasonAndUnknownPost(): void
    {
        $token = $this->loginAs('vorstand', 'vorstand@example.de');

        self::assertSame(200, $this->call('DELETE', '/api/posts/2', null, $token)[0]);
        self::assertStringNotContainsString('Begründung', (string) $this->db->scalar('SELECT body FROM notifications'));

        self::assertSame(404, $this->call('DELETE', '/api/posts/2', null, $token)[0]);
    }

    public function testVorstandReasonIsValidated(): void
    {
        $token = $this->loginAs('vorstand', 'vorstand@example.de');

        self::assertSame(400, $this->call('DELETE', '/api/posts/1', ['reason' => str_repeat('a', 501)], $token)[0]);
        self::assertSame(2, $this->postCount());
    }

    public function testVorstandDeletesOwnPostWithoutNotification(): void
    {
        $this->db->execute("INSERT INTO posts (id, user_id, title, body) VALUES (3, {$this->vorstandId}, 'Mitgliederversammlung', 'Am Freitag')");
        $token = $this->loginAs('vorstand', 'vorstand@example.de');

        [$status, $body] = $this->call('DELETE', '/api/posts/3', null, $token);

        self::assertSame(200, $status);
        self::assertFalse($body['response']['moderated']);
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM notifications'));
    }

    public function testDeleteRequiresCsrfToken(): void
    {
        $this->loginAs('vorstand', 'vorstand@example.de');

        self::assertSame(403, $this->call('DELETE', '/api/posts/1', null, 'falsch')[0]);
        self::assertSame(2, $this->postCount());
    }
}
