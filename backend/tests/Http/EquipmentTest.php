<?php

declare(strict_types=1);

namespace Tests\Http;

/** Geräteverleih: Buchen, Überschneidungen, Stornieren, Rechte des Vorstands. */
final class EquipmentTest extends ApiTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE equipment (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, description TEXT NULL, removed_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->execute('CREATE TABLE equipment_bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, equipment_id INTEGER NOT NULL, user_id INTEGER NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->execute("INSERT INTO equipment (id, name) VALUES (1, 'Rasenmäher'), (2, 'Leiter')");

        $this->token = $this->loginAs('paechter', 'anna@example.de');
    }

    private static function day(int $offset): string
    {
        return date('Y-m-d', strtotime("$offset day"));
    }

    private function book(int $id, int $from, int $to): array
    {
        return $this->call('POST', "/api/geraete/$id/buchungen", ['starts_on' => self::day($from), 'ends_on' => self::day($to)], $this->token);
    }

    public function testBookingAppearsAsMine(): void
    {
        [$status, $body] = $this->book(1, 1, 2);

        self::assertSame(201, $status);
        $mower = array_values(array_filter($body['response'], fn ($e) => $e['id'] === 1))[0];
        self::assertSame([['starts_on' => self::day(1), 'ends_on' => self::day(2), 'mine' => true]], array_map(
            fn ($b) => array_diff_key($b, ['id' => 0]),
            $mower['bookings'],
        ));
    }

    public function testOverlapReturns409AndTouchingDaysAreAllowed(): void
    {
        $this->book(1, 2, 4);

        self::assertSame(409, $this->book(1, 4, 5)[0]);
        self::assertSame(409, $this->book(1, 1, 6)[0]);
        self::assertSame(201, $this->book(1, 5, 5)[0]);
        self::assertSame(201, $this->book(2, 2, 4)[0]); // anderes Gerät
    }

    public function testInvalidDatesReturn400(): void
    {
        self::assertSame(400, $this->book(1, -1, 1)[0]);   // Vergangenheit
        self::assertSame(400, $this->book(1, 3, 2)[0]);    // Ende vor Beginn
        self::assertSame(400, $this->book(1, 0, 14)[0]);   // 15 Tage
        self::assertSame(201, $this->book(1, 0, 13)[0]);   // 14 Tage
        self::assertSame(400, $this->call('POST', '/api/geraete/2/buchungen', ['starts_on' => '2026-02-30', 'ends_on' => '2026-03-01'], $this->token)[0]);
        self::assertSame(404, $this->book(99, 1, 1)[0]);
    }

    public function testOnlyOwnBookingCanBeCancelled(): void
    {
        $this->book(1, 1, 1);
        $id = (int) $this->db->scalar('SELECT id FROM equipment_bookings');
        $this->db->execute("UPDATE equipment_bookings SET user_id = 999 WHERE id = $id");

        self::assertSame(404, $this->call('DELETE', "/api/geraete/buchungen/$id", null, $this->token)[0]);

        $this->db->execute("UPDATE equipment_bookings SET user_id = (SELECT id FROM users WHERE email = 'anna@example.de')");
        self::assertSame(200, $this->call('DELETE', "/api/geraete/buchungen/$id", null, $this->token)[0]);
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM equipment_bookings'));
    }

    public function testOnlyVorstandManagesEquipment(): void
    {
        self::assertSame(403, $this->call('POST', '/api/geraete', ['name' => 'Spaten'], $this->token)[0]);
        self::assertSame(403, $this->call('DELETE', '/api/geraete/1', null, $this->token)[0]);

        $token = $this->loginAs('vorstand', 'klaus@example.de');
        [$status, $body] = $this->call('POST', '/api/geraete', ['name' => 'Spaten'], $token);
        self::assertSame(201, $status);
        self::assertContains('Spaten', array_column($body['response'], 'name'));

        [$status, $body] = $this->call('DELETE', '/api/geraete/1', null, $token);
        self::assertSame(200, $status);
        self::assertNotContains(1, array_column($body['response'], 'id'));
        self::assertSame(404, $this->call('DELETE', '/api/geraete/1', null, $token)[0]);
    }

    public function testOnlyVorstandSeesNamesAndCancelsForeignBookings(): void
    {
        $this->book(1, 1, 1);
        $id = (int) $this->db->scalar('SELECT id FROM equipment_bookings');
        $own = fn (array $body) => array_values(array_filter($body['response'], fn ($e) => $e['id'] === 1))[0]['bookings'][0];

        self::assertArrayNotHasKey('user_name', $own($this->call('GET', '/api/geraete')[1]));

        $token = $this->loginAs('vorstand', 'klaus@example.de');
        $booking = $own($this->call('GET', '/api/geraete')[1]);
        self::assertNotSame('', $booking['user_name']);
        self::assertFalse($booking['mine']);

        self::assertSame(200, $this->call('DELETE', "/api/geraete/buchungen/$id", null, $token)[0]);
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM equipment_bookings'));
    }

    public function testBewerberHasNoAccess(): void
    {
        $token = $this->loginAs('bewerber', 'nina@example.de');

        self::assertSame(403, $this->call('GET', '/api/geraete', null, $token)[0]);
    }
}
