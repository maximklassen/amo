<?php

declare(strict_types=1);

namespace Tests\Http;

/** Pflichtstunden: Pächter sieht eigene, Vorstand setzt sie für den Pächter einer Parzelle. */
final class WorkHoursTest extends ApiTestCase
{
    private int $annaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE settings (name VARCHAR(100) PRIMARY KEY, value TEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->execute('CREATE TABLE leases (id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, user_id INTEGER NOT NULL, start_date DATE NOT NULL, end_date DATE NULL)');
        $this->db->execute('CREATE TABLE work_hours (user_id INTEGER NOT NULL, year INTEGER NOT NULL, hours DECIMAL(5,2) NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (user_id, year))');
        $this->db->execute("INSERT INTO settings (name, value) VALUES ('arbeit.pflichtstunden', '10')");

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date) VALUES (1, {$this->annaId}, '2020-01-01')");
    }

    public function testPaechterSeesZeroOfRequiredWithoutEntry(): void
    {
        $this->loginAs('paechter', 'anna@example.de');
        [$status, $body] = $this->call('GET', '/api/mein-garten/arbeitsstunden');

        self::assertSame(200, $status);
        self::assertSame(['year' => (int) date('Y'), 'hours' => 0.0, 'required' => 10.0], $body['response']);
    }

    public function testVorstandSetsHoursForTenant(): void
    {
        $token = $this->loginAs('vorstand', 'klaus@example.de');

        [$status, $body] = $this->call('PUT', '/api/parcels/1/arbeitsstunden', ['hours' => 4.5], $token);
        self::assertSame(200, $status);
        self::assertSame(4.5, $body['response']['hours']);

        // Setzen statt Addieren
        $this->call('PUT', '/api/parcels/1/arbeitsstunden', ['hours' => 6], $token);
        self::assertSame(6.0, $this->call('GET', '/api/parcels/1/arbeitsstunden')[1]['response']['hours']);

        $this->loginAs('paechter', 'anna@example.de');
        self::assertSame(6.0, $this->call('GET', '/api/mein-garten/arbeitsstunden')[1]['response']['hours']);
    }

    public function testInvalidHoursAndParcelWithoutTenant(): void
    {
        $token = $this->loginAs('vorstand', 'klaus@example.de');

        foreach ([-1, 'abc', null, 1000] as $hours) {
            self::assertSame(400, $this->call('PUT', '/api/parcels/1/arbeitsstunden', ['hours' => $hours], $token)[0], var_export($hours, true));
        }
        self::assertSame(404, $this->call('PUT', '/api/parcels/2/arbeitsstunden', ['hours' => 1], $token)[0]);
    }

    public function testOnlyVorstandSetsHours(): void
    {
        $token = $this->loginAs('paechter', 'anna@example.de');

        self::assertSame(403, $this->call('PUT', '/api/parcels/1/arbeitsstunden', ['hours' => 10], $token)[0]);
        self::assertSame(403, $this->call('GET', '/api/parcels/1/arbeitsstunden')[0]);
    }
}
