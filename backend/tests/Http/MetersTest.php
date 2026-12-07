<?php

declare(strict_types=1);

namespace Tests\Http;

/** Zählerstände: echte HTTP-Statuscodes (400/404/201) passend zur Antworthülle. */
final class MetersTest extends ApiTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE parcels (id INTEGER PRIMARY KEY, number VARCHAR(10) NOT NULL)');
        $this->db->execute('CREATE TABLE leases (id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, user_id INTEGER NOT NULL, start_date DATE NOT NULL, end_date DATE NULL)');
        $this->db->execute('CREATE TABLE meters (id INTEGER PRIMARY KEY, parcel_id INTEGER NOT NULL, type VARCHAR(10) NOT NULL, number VARCHAR(30) NOT NULL, removed_at DATE NULL)');
        $this->db->execute('CREATE TABLE meter_readings (id INTEGER PRIMARY KEY AUTOINCREMENT, meter_id INTEGER NOT NULL, read_at DATE NOT NULL, value DECIMAL(10,2) NOT NULL, UNIQUE (meter_id, read_at))');

        $this->token = $this->loginAs('paechter', 'anna@example.de');
        $userId = (int) $this->db->scalar('SELECT id FROM users WHERE email = :e', ['e' => 'anna@example.de']);

        $this->db->execute("INSERT INTO parcels (id, number) VALUES (1, '1'), (2, '2')");
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date) VALUES (1, {$userId}, '2020-01-01')");
        $this->db->execute("INSERT INTO meters (id, parcel_id, type, number) VALUES (10, 1, 'wasser', 'W-1'), (20, 2, 'wasser', 'W-2')");
        $this->db->execute("INSERT INTO meter_readings (meter_id, read_at, value) VALUES (10, '2024-01-01', 100.5)");
    }

    public function testReadingIsSavedAndReturnsStatus201(): void
    {
        [$status, $body] = $this->call('POST', '/api/mein-garten/zaehler/10/readings', ['value' => 120], $this->token);

        self::assertSame(201, $status);
        self::assertFalse($body['error']);
        self::assertSame(201, $body['statuscode']);
        self::assertSame(120.0, $body['response']['readings'][1]['value']);
    }

    public function testSecondReadingOnSameDayOverwrites(): void
    {
        $this->call('POST', '/api/mein-garten/zaehler/10/readings', ['value' => 120], $this->token);
        $this->call('POST', '/api/mein-garten/zaehler/10/readings', ['value' => 125], $this->token);

        self::assertSame(2, (int) $this->db->scalar('SELECT COUNT(*) FROM meter_readings WHERE meter_id = 10'));
    }

    public function testInvalidValueReturns400(): void
    {
        // '1e400' ist numerisch, aber unendlich; 1e9 passt nicht in DECIMAL(10, 2)
        foreach (['abc', -5, null, '1e400', 1e9] as $value) {
            [$status, $body] = $this->call('POST', '/api/mein-garten/zaehler/10/readings', ['value' => $value], $this->token);

            self::assertSame(400, $status, var_export($value, true));
            self::assertTrue($body['error']);
            self::assertSame('Ungültiger Wert', $body['message']);
            self::assertArrayHasKey('value', $body['response']['errors']);
        }
    }

    public function testValueBelowPreviousReadingReturns400(): void
    {
        [$status, $body] = $this->call('POST', '/api/mein-garten/zaehler/10/readings', ['value' => 50], $this->token);

        self::assertSame(400, $status);
        self::assertSame('Wert kleiner als der vorherige Stand', $body['message']);
        self::assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM meter_readings WHERE meter_id = 10'));
    }

    public function testForeignOrUnknownMeterReturns404(): void
    {
        self::assertSame(404, $this->call('POST', '/api/mein-garten/zaehler/20/readings', ['value' => 10], $this->token)[0]); // Parzelle 2 gehört Anna nicht
        self::assertSame(404, $this->call('POST', '/api/mein-garten/zaehler/99/readings', ['value' => 10], $this->token)[0]);
        self::assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM meter_readings WHERE meter_id = 20'));
    }

    public function testListShowsOnlyOwnMetersAndEndedLeasesAreExcluded(): void
    {
        [$status, $body] = $this->call('GET', '/api/mein-garten/zaehler');
        self::assertSame(200, $status);
        self::assertSame([10], array_column($body['response'], 'id'));

        $this->db->execute("UPDATE leases SET end_date = '2021-01-01'");
        self::assertSame([], $this->call('GET', '/api/mein-garten/zaehler')[1]['response']);
    }
}
