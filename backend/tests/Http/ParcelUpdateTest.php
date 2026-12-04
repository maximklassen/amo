<?php

declare(strict_types=1);

namespace Tests\Http;

/** PUT /api/parcels/{id}: Vorstand bearbeitet Größe, Ausstattung und Status einer Parzelle. */
final class ParcelUpdateTest extends ApiTestCase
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

        $this->db->execute('CREATE TABLE meters (
            id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, type VARCHAR(10) NOT NULL,
            number VARCHAR(30) NOT NULL UNIQUE, removed_at DATE NULL)');

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');

        $this->db->execute("INSERT INTO parcels (id, number, size_m2, has_water, svg_path, status) VALUES
            (1, '1', 300, 1, 'M1 1 h5 v5 z', 'verpachtet'), (2, '2', 250, 0, 'M2 2 h5 v5 z', 'frei')");
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date, end_date) VALUES (1, {$this->annaId}, '2020-03-01', NULL)");
    }

    /** @return array<string, mixed> */
    private function data(array $override = []): array
    {
        return $override + ['size_m2' => 320, 'has_water' => true, 'has_power' => true, 'has_hut' => false, 'status' => 'verpachtet'];
    }

    private function vorstand(): string
    {
        return $this->loginAs('vorstand', 'v@example.de');
    }

    public function testVorstandUpdatesDetailsAndGetsParcelBack(): void
    {
        [$status, $body] = $this->call('PUT', '/api/parcels/1', $this->data(), $this->vorstand());

        self::assertSame(200, $status);
        self::assertSame(['id' => 1, 'number' => '1', 'size_m2' => 320, 'has_water' => true, 'has_power' => true, 'has_hut' => false, 'svg_path' => 'M1 1 h5 v5 z', 'status' => 'verpachtet',
            'new_meters' => [['type' => 'wasser', 'number' => 'W-1001'], ['type' => 'strom', 'number' => 'S-2001']]], $body['response']);

        $row = $this->db->first('SELECT * FROM parcels WHERE id = 1');
        self::assertSame(320, (int) $row['size_m2']);
        self::assertSame(1, (int) $row['has_power']);
        self::assertSame('M1 1 h5 v5 z', $row['svg_path']); // Lageplan unverändert
    }

    public function testFlagsCanBeSwitchedOff(): void
    {
        $this->call('PUT', '/api/parcels/1', $this->data(['has_water' => false]), $this->vorstand());

        self::assertSame(0, (int) $this->db->first('SELECT has_water FROM parcels WHERE id = 1')['has_water']);
    }

    public function testStatusChangeToGekuendigtWithTenantIsAllowed(): void
    {
        [$status, $body] = $this->call('PUT', '/api/parcels/1', $this->data(['status' => 'gekündigt']), $this->vorstand());

        self::assertSame(200, $status);
        self::assertSame('gekündigt', $body['response']['status']);
    }

    public function testFreeWithTenantReturns409AndChangesNothing(): void
    {
        [$status, $body] = $this->call('PUT', '/api/parcels/1', $this->data(['status' => 'frei', 'size_m2' => 999]), $this->vorstand());

        self::assertSame(409, $status);
        self::assertStringContainsString('Pächter', $body['message']);
        self::assertSame(300, (int) $this->db->first('SELECT size_m2 FROM parcels WHERE id = 1')['size_m2']);
    }

    public function testLeasedWithoutTenantReturns409(): void
    {
        self::assertSame(409, $this->call('PUT', '/api/parcels/2', $this->data(['status' => 'verpachtet']), $this->vorstand())[0]);
    }

    public function testOtherFieldsEditableOnInconsistentLegacyStatus(): void
    {
        $this->db->execute("UPDATE parcels SET status = 'verpachtet' WHERE id = 2"); // Altdaten: verpachtet ohne Vertrag

        self::assertSame(200, $this->call('PUT', '/api/parcels/2', $this->data(['status' => 'verpachtet', 'size_m2' => 260]), $this->vorstand())[0]);
    }

    public function testUnknownParcelReturns404(): void
    {
        self::assertSame(404, $this->call('PUT', '/api/parcels/99', $this->data(), $this->vorstand())[0]);
    }

    public function testInvalidInputReturns400WithFieldErrors(): void
    {
        $token = $this->vorstand();

        [$status, $body] = $this->call('PUT', '/api/parcels/1', ['size_m2' => 0, 'has_water' => 'ja', 'status' => 'kaputt'], $token);

        self::assertSame(400, $status);
        foreach (['size_m2', 'has_water', 'has_power', 'has_hut', 'status'] as $field) {
            self::assertArrayHasKey($field, $body['response']['errors'], $field);
        }

        self::assertArrayHasKey('size_m2', $this->call('PUT', '/api/parcels/1', $this->data(['size_m2' => 'abc']), $token)[1]['response']['errors']);
        self::assertArrayHasKey('size_m2', $this->call('PUT', '/api/parcels/1', $this->data(['size_m2' => 10001]), $token)[1]['response']['errors']);
        self::assertSame(300, (int) $this->db->first('SELECT size_m2 FROM parcels WHERE id = 1')['size_m2']);
    }

    public function testOnlyVorstandMayEdit(): void
    {
        $guest = $this->call('GET', '/api/auth/me')[1]['response']['csrf_token'];
        self::assertSame(401, $this->call('PUT', '/api/parcels/1', $this->data(), $guest)[0]);

        $token = $this->loginAs('paechter', 'anna@example.de', 'geheim123');
        self::assertSame(403, $this->call('PUT', '/api/parcels/1', $this->data(), $token)[0]);
        self::assertSame(300, (int) $this->db->first('SELECT size_m2 FROM parcels WHERE id = 1')['size_m2']);
    }

    public function testCsrfTokenIsRequired(): void
    {
        $this->vorstand();

        self::assertSame(403, $this->call('PUT', '/api/parcels/1', $this->data())[0]);
    }

    public function testMissingMetersAreCreatedWithNextNumber(): void
    {
        $this->db->execute("INSERT INTO meters (parcel_id, type, number) VALUES (9, 'wasser', 'W-1016'), (9, 'strom', 'S-2016'), (9, 'wasser', 'W-1004')");

        [, $body] = $this->call('PUT', '/api/parcels/1', $this->data(), $this->vorstand());

        self::assertSame([['type' => 'wasser', 'number' => 'W-1017'], ['type' => 'strom', 'number' => 'S-2017']], $body['response']['new_meters']);
        self::assertSame(2, (int) $this->db->first('SELECT COUNT(*) AS c FROM meters WHERE parcel_id = 1')['c']);
    }

    public function testExistingMeterIsKeptAndNothingIsCreatedTwice(): void
    {
        $this->db->execute("INSERT INTO meters (parcel_id, type, number) VALUES (1, 'wasser', 'W-1001')");
        $token = $this->vorstand();

        [, $first] = $this->call('PUT', '/api/parcels/1', $this->data(), $token);
        [, $second] = $this->call('PUT', '/api/parcels/1', $this->data(['size_m2' => 330]), $token);

        self::assertSame([['type' => 'strom', 'number' => 'S-2001']], $first['response']['new_meters']);
        self::assertSame([], $second['response']['new_meters']);
        self::assertSame(2, (int) $this->db->first('SELECT COUNT(*) AS c FROM meters WHERE parcel_id = 1')['c']);
    }

    public function testRemovedMeterDoesNotCount(): void
    {
        $this->db->execute("INSERT INTO meters (parcel_id, type, number, removed_at) VALUES (1, 'wasser', 'W-1001', '2025-05-01')");

        [, $body] = $this->call('PUT', '/api/parcels/1', $this->data(['has_power' => false]), $this->vorstand());

        self::assertSame([['type' => 'wasser', 'number' => 'W-1002']], $body['response']['new_meters']);
    }

    public function testNoMetersWithoutWaterOrPower(): void
    {
        [, $body] = $this->call('PUT', '/api/parcels/2', $this->data(['has_water' => false, 'has_power' => false, 'status' => 'frei']), $this->vorstand());

        self::assertSame([], $body['response']['new_meters']);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM meters')['c']);
    }
}
