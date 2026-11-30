<?php

declare(strict_types=1);

namespace Tests\Http;

final class ParcelsTest extends ApiTestCase
{
    private int $annaId;
    private int $klausId;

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

        $this->klausId = $this->insertUser('klaus@example.de', 'geheim123', 'vorstand');
        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->db->execute("UPDATE users_data SET first_name = 'Klaus', last_name = 'Meier' WHERE user_id = {$this->klausId}");
        $this->db->execute("UPDATE users_data SET first_name = 'Anna', last_name = 'Schulz' WHERE user_id = {$this->annaId}");

        // Nummern absichtlich so eingefügt, dass Text- und Zahlensortierung sich unterscheiden ("10" < "2" als Text)
        $this->parcel(10, '10', 220, 'frei');
        $this->parcel(2, '2', 280, 'verpachtet', hut: true);
        $this->parcel(1, '1', 300, 'verpachtet', water: true, power: true, hut: true);
        $this->parcel(12, '12', 300, 'gekündigt');

        $this->lease(1, $this->klausId, '2015-03-01', null);
        $this->lease(2, $this->annaId, '2020-03-01', null);
        $this->lease(12, $this->annaId, '2014-06-01', '2999-12-31'); // gekündigt, läuft noch
        $this->lease(10, $this->annaId, '2016-07-01', '2020-03-31'); // beendet
    }

    private function parcel(int $id, string $number, int $size, string $status, bool $water = false, bool $power = false, bool $hut = false): void
    {
        $this->db->execute(
            'INSERT INTO parcels (id, number, size_m2, has_water, has_power, has_hut, svg_path, status) VALUES (:id, :n, :s, :w, :p, :h, :path, :st)',
            ['id' => $id, 'n' => $number, 's' => $size, 'w' => (int) $water, 'p' => (int) $power, 'h' => (int) $hut, 'path' => "M$id 10 h50 v90 h-50 z", 'st' => $status],
        );
    }

    private function lease(int $parcelId, int $userId, string $start, ?string $end): void
    {
        $this->db->execute(
            'INSERT INTO leases (parcel_id, user_id, start_date, end_date) VALUES (:p, :u, :s, :e)',
            ['p' => $parcelId, 'u' => $userId, 's' => $start, 'e' => $end],
        );
    }

    // ---------- Liste ----------

    public function testGuestSeesAllParcelsWithBaseFieldsOnly(): void
    {
        [$status, $body] = $this->call('GET', '/api/parcels');

        self::assertSame(200, $status);
        $parcels = $body['response'];
        self::assertCount(4, $parcels);
        self::assertSame(
            ['id', 'number', 'size_m2', 'has_water', 'has_power', 'has_hut', 'svg_path', 'status'],
            array_keys($parcels[0]),
        );
    }

    public function testParcelsAreSortedByNumericNumber(): void
    {
        $numbers = array_column($this->call('GET', '/api/parcels')[1]['response'], 'number');

        self::assertSame(['1', '2', '10', '12'], $numbers);
    }

    public function testValuesHaveProperTypes(): void
    {
        $first = $this->call('GET', '/api/parcels')[1]['response'][0];

        self::assertSame(1, $first['id']);
        self::assertSame('1', $first['number']);
        self::assertSame(300, $first['size_m2']);
        self::assertTrue($first['has_water']);
        self::assertTrue($first['has_hut']);
        self::assertSame('M1 10 h50 v90 h-50 z', $first['svg_path']);
    }

    public function testStatusFilter(): void
    {
        $parcels = $this->call('GET', '/api/parcels?status=frei')[1]['response'];

        self::assertSame(['10'], array_column($parcels, 'number'));
    }

    public function testInvalidStatusFilterReturns400(): void
    {
        [$status, $body] = $this->call('GET', '/api/parcels?status=kaputt');

        self::assertSame(400, $status);
        self::assertArrayHasKey('status', $body['response']['errors']);
    }

    public function testLoggedInUserGetsIsMineButNoTenantNames(): void
    {
        $this->loginAs('paechter', 'anna@example.de');

        $parcels = $this->indexByNumber($this->call('GET', '/api/parcels')[1]['response']);

        self::assertTrue($parcels['2']['is_mine']);
        self::assertTrue($parcels['12']['is_mine']);   // gekündigt, aber noch nicht beendet
        self::assertFalse($parcels['1']['is_mine']);
        self::assertFalse($parcels['10']['is_mine']);  // Vertrag ist beendet
        self::assertArrayNotHasKey('tenant', $parcels['1']); // DSGVO: andere Namen bleiben verborgen
    }

    // ---------- full=true ----------

    public function testFullForGuestReturns401(): void
    {
        self::assertSame(401, $this->call('GET', '/api/parcels?full=true')[0]);
    }

    public function testFullForBewerberAndPaechterReturns403(): void
    {
        $this->loginAs('paechter', 'anna@example.de');
        self::assertSame(403, $this->call('GET', '/api/parcels?full=true')[0]);

        $this->session->invalidate();
        $this->loginAs('bewerber', 'bewerber@example.de');
        self::assertSame(403, $this->call('GET', '/api/parcels?full=true')[0]);
    }

    public function testFullForVorstandAddsTenant(): void
    {
        $this->loginAs('vorstand', 'klaus@example.de');

        $parcels = $this->indexByNumber($this->call('GET', '/api/parcels?full=true')[1]['response']);

        self::assertSame(['user_id' => $this->klausId, 'name' => 'Klaus Meier'], $parcels['1']['tenant']);
        self::assertSame($this->annaId, $parcels['12']['tenant']['user_id']);
        self::assertNull($parcels['10']['tenant']);      // freie Parzelle
        self::assertTrue($parcels['1']['is_mine']);
    }

    // ---------- Detail ----------

    public function testShowReturnsParcelForGuest(): void
    {
        [$status, $body] = $this->call('GET', '/api/parcels/2');

        self::assertSame(200, $status);
        self::assertSame('2', $body['response']['number']);
        self::assertSame(280, $body['response']['size_m2']);
        self::assertArrayNotHasKey('current_lease', $body['response']);
        self::assertArrayNotHasKey('history', $body['response']);
    }

    public function testShowUnknownParcelReturns404(): void
    {
        self::assertSame(404, $this->call('GET', '/api/parcels/999')[0]);
    }

    public function testShowFullRules(): void
    {
        self::assertSame(401, $this->call('GET', '/api/parcels/12?full=true')[0]);

        $this->loginAs('paechter', 'anna@example.de');
        self::assertSame(403, $this->call('GET', '/api/parcels/12?full=true')[0]);
    }

    public function testShowFullForVorstandHasCurrentLeaseAndHistory(): void
    {
        $this->loginAs('vorstand', 'klaus@example.de');

        $gekuendigt = $this->call('GET', '/api/parcels/12?full=true')[1]['response'];
        self::assertSame($this->annaId, $gekuendigt['current_lease']['user_id']);
        self::assertSame('Anna Schulz', $gekuendigt['current_lease']['name']);
        self::assertSame('2999-12-31', $gekuendigt['current_lease']['end_date']);
        self::assertSame([], $gekuendigt['history']);

        $frei = $this->call('GET', '/api/parcels/10?full=true')[1]['response'];
        self::assertNull($frei['current_lease']);
        self::assertCount(1, $frei['history']);
        self::assertSame('2020-03-31', $frei['history'][0]['end_date']);
    }

    public function testShowIgnoresNonNumericId(): void
    {
        self::assertSame(404, $this->call('GET', '/api/parcels/abc')[0]);
    }

    /**
     * @param list<array<string, mixed>> $parcels
     * @return array<string, array<string, mixed>>
     */
    private function indexByNumber(array $parcels): array
    {
        return array_column($parcels, null, 'number');
    }
}
