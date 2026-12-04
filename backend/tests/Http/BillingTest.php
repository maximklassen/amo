<?php

declare(strict_types=1);

namespace Tests\Http;

/** Abrechnung: Vorschau und Rechnungen erstellen (/api/admin/billing). */
final class BillingTest extends ApiTestCase
{
    private int $year;
    private int $annaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->year = (int) date('Y');

        foreach ([
            'CREATE TABLE parcels (id INTEGER PRIMARY KEY, number VARCHAR(10) NOT NULL, size_m2 INTEGER NOT NULL, has_water INTEGER NOT NULL DEFAULT 0, has_power INTEGER NOT NULL DEFAULT 0)',
            'CREATE TABLE leases (id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, user_id INTEGER NOT NULL, start_date DATE NOT NULL, end_date DATE NULL)',
            'CREATE TABLE meters (id INTEGER PRIMARY KEY, parcel_id INTEGER NOT NULL, type VARCHAR(10) NOT NULL, number VARCHAR(30) NOT NULL, removed_at DATE NULL)',
            'CREATE TABLE meter_readings (id INTEGER PRIMARY KEY AUTOINCREMENT, meter_id INTEGER NOT NULL, read_at DATE NOT NULL, value DECIMAL(10,2) NOT NULL)',
            'CREATE TABLE settings (name VARCHAR(100) PRIMARY KEY, value VARCHAR(255) NOT NULL, updated_at DATETIME NULL)',
            'CREATE TABLE invoices (id INTEGER PRIMARY KEY AUTOINCREMENT, number VARCHAR(20) NOT NULL UNIQUE, user_id INTEGER NOT NULL, parcel_id INTEGER NOT NULL,
                year INTEGER NOT NULL, issued_at DATE NOT NULL, due_at DATE NOT NULL, status VARCHAR(10) NOT NULL DEFAULT \'offen\', paid_at DATE NULL)',
            'CREATE TABLE invoice_items (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER NOT NULL, description VARCHAR(255) NOT NULL,
                quantity DECIMAL(10,2) NOT NULL DEFAULT 1, unit VARCHAR(10) NULL, unit_price DECIMAL(10,2) NOT NULL, amount DECIMAL(10,2) NOT NULL)',
            'CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL DEFAULT \'info\',
                title VARCHAR(150) NOT NULL, body TEXT NULL, link VARCHAR(255) NULL, read_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)',
        ] as $sql) {
            $this->db->execute($sql);
        }

        foreach (['tarif.pacht_pro_m2' => '0.30', 'tarif.mitgliedsbeitrag' => '30.00', 'tarif.wasser_pro_m3' => '2.50', 'tarif.strom_pro_kwh' => '0.35'] as $name => $value) {
            $this->db->execute("INSERT INTO settings (name, value) VALUES ('{$name}', '{$value}')");
        }

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $bob = $this->insertUser('bob@example.de', 'geheim123', 'paechter');
        $cleo = $this->insertUser('cleo@example.de', 'geheim123', 'paechter');
        $dora = $this->insertUser('dora@example.de', 'geheim123', 'paechter');
        $this->db->execute("UPDATE users_data SET first_name = 'Anna', last_name = 'Schulz' WHERE user_id = {$this->annaId}");

        // 3: Wasser + Strom · 4: nur Wasser · 5: ohne Zähler · 6: frei · 7: Stand für das Jahr fehlt
        $this->db->execute("INSERT INTO parcels (id, number, size_m2, has_water, has_power) VALUES
            (3, '3', 250, 1, 1), (4, '4', 100, 1, 0), (5, '5', 80, 0, 0), (6, '6', 60, 1, 0), (7, '7', 50, 1, 0)");
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date, end_date) VALUES
            (3, {$this->annaId}, '2020-01-01', NULL), (4, {$bob}, '2020-01-01', NULL), (5, {$cleo}, '2020-01-01', NULL),
            (7, {$dora}, '2020-01-01', NULL), (6, {$bob}, '2010-01-01', '2012-01-01')");
        $this->db->execute("INSERT INTO meters (id, parcel_id, type, number) VALUES
            (1, 3, 'wasser', 'W-3'), (2, 3, 'strom', 'S-3'), (3, 4, 'wasser', 'W-4'), (4, 7, 'wasser', 'W-7')");

        $prev = ($this->year - 1) . '-10-15';
        $cur = $this->year . '-10-15';
        $this->db->execute("INSERT INTO meter_readings (meter_id, read_at, value) VALUES
            (1, '{$prev}', 190.00), (1, '{$cur}', 217.60),
            (2, '{$prev}', 1000.00), (2, '{$cur}', 1500.00),
            (3, '{$prev}', 10.00), (3, '{$cur}', 15.00),
            (4, '{$prev}', 5.00)");
    }

    private function vorstand(): string
    {
        return $this->loginAs('vorstand', 'v@example.de');
    }

    /** @return array<string, mixed> Zeile der Vorschau zur Parzelle */
    private function row(array $preview, string $number): array
    {
        foreach ($preview['parcels'] as $row) {
            if ($row['parcel_number'] === $number) {
                return $row;
            }
        }
        self::fail("Parzelle {$number} fehlt in der Vorschau");
    }

    public function testPreviewCalculatesAllParcels(): void
    {
        [$status, $body] = $this->call('GET', '/api/admin/billing', null, $this->vorstand());
        $preview = $body['response'];

        self::assertSame(200, $status);
        self::assertSame($this->year, $preview['year']);
        self::assertSame(date('Y-m-d'), $preview['issued_at']);
        self::assertSame(date('Y-m-d', strtotime('+30 days')), $preview['due_at']);
        // freie Parzelle 6 (Vertrag beendet) erscheint nicht
        self::assertSame(['3', '4', '5', '7'], array_column($preview['parcels'], 'parcel_number'));

        $p3 = $this->row($preview, '3');
        self::assertSame('bereit', $p3['state']);
        self::assertSame("{$this->year}-003", $p3['invoice_number']);
        self::assertSame('Anna Schulz', $p3['tenant_name']);
        self::assertSame(['Pacht', 'Mitgliedsbeitrag', 'Wasser', 'Strom'], array_column($p3['items'], 'description'));
        self::assertSame([75.0, 30.0, 69.0, 175.0], array_column($p3['items'], 'amount'));
        self::assertSame(27.6, $p3['items'][2]['quantity']);
        self::assertSame(349.0, $p3['total']);

        self::assertSame(72.5, $this->row($preview, '4')['total']);
        self::assertSame(54.0, $this->row($preview, '5')['total']);

        $p7 = $this->row($preview, '7');
        self::assertSame('unvollstaendig', $p7['state']);
        self::assertTrue(str_contains($p7['issues'][0], 'Kein Stand für'));

        self::assertSame(['ready' => 3, 'billed' => 0, 'incomplete' => 1, 'total' => 475.5], $preview['summary']);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoices')['c']);
    }

    public function testOnlyVorstand(): void
    {
        self::assertSame(401, $this->call('GET', '/api/admin/billing')[0]);

        $token = $this->loginAs('paechter', 'anna@example.de', 'geheim123');
        self::assertSame(403, $this->call('GET', '/api/admin/billing', null, $token)[0]);
        self::assertSame(403, $this->call('POST', '/api/admin/billing', [], $token)[0]);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoices')['c']);
    }

    public function testCreateWritesInvoicesItemsAndNotifications(): void
    {
        [$status, $body] = $this->call('POST', '/api/admin/billing', ['year' => $this->year], $this->vorstand());

        self::assertSame(201, $status);
        self::assertSame(3, count($body['response']['created']));
        self::assertSame(475.5, $body['response']['total']);
        self::assertSame(['abgerechnet' => 0, 'unvollstaendig' => 1], $body['response']['skipped']);

        $invoice = $this->db->first("SELECT * FROM invoices WHERE number = '{$this->year}-003'");
        self::assertSame($this->annaId, (int) $invoice['user_id']);
        self::assertSame('offen', $invoice['status']);
        self::assertSame(date('Y-m-d', strtotime('+30 days')), $invoice['due_at']);
        self::assertSame(349.0, (float) $this->db->scalar('SELECT SUM(amount) FROM invoice_items WHERE invoice_id = :i', ['i' => $invoice['id']]));
        // Tarif wird in die Position kopiert
        self::assertSame(2.5, (float) $this->db->scalar("SELECT unit_price FROM invoice_items WHERE invoice_id = :i AND description = 'Wasser'", ['i' => $invoice['id']]));

        $note = $this->db->first("SELECT * FROM notifications WHERE user_id = {$this->annaId}");
        self::assertSame('zahlung', $note['type']);
        self::assertSame("Neue Rechnung {$this->year}-003", $note['title']);
        self::assertSame('/mein-garten/rechnungen', $note['link']);
        self::assertSame(3, (int) $this->db->first('SELECT COUNT(*) AS c FROM notifications')['c']);
    }

    public function testCreateIsIdempotent(): void
    {
        $token = $this->vorstand();
        $this->call('POST', '/api/admin/billing', ['year' => $this->year], $token);

        [$status, $body] = $this->call('POST', '/api/admin/billing', ['year' => $this->year], $token);
        self::assertSame(409, $status);
        self::assertTrue($body['error']);
        self::assertSame(3, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoices')['c']);

        $preview = $this->call('GET', '/api/admin/billing', null, $token)[1]['response'];
        self::assertSame('abgerechnet', $this->row($preview, '3')['state']);
        self::assertSame(3, $preview['summary']['billed']);
    }

    public function testCreateIsAllOrNothing(): void
    {
        // Benachrichtigung der zweiten Rechnung scheitert → auch die erste Rechnung wird zurückgenommen
        $this->db->execute('DROP TABLE notifications');

        [$status] = $this->call('POST', '/api/admin/billing', ['year' => $this->year], $this->vorstand());

        self::assertSame(500, $status);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoices')['c']);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoice_items')['c']);
    }

    public function testSingleParcel(): void
    {
        $token = $this->vorstand();

        $preview = $this->call('GET', "/api/admin/billing?year={$this->year}&parcel_id=4", null, $token)[1]['response'];
        self::assertSame(['4'], array_column($preview['parcels'], 'parcel_number'));

        [$status, $body] = $this->call('POST', '/api/admin/billing', ['year' => $this->year, 'parcel_id' => 4], $token);
        self::assertSame(201, $status);
        self::assertSame(1, count($body['response']['created']));
        self::assertSame(1, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoices')['c']);

        // unvollständige Parzelle: 409 mit dem Grund
        [$status, $body] = $this->call('POST', '/api/admin/billing', ['year' => $this->year, 'parcel_id' => 7], $token);
        self::assertSame(409, $status);
        self::assertTrue(str_contains($body['message'], 'Kein Stand'));
    }

    public function testCancelledInvoiceAllowsNewOneWithOtherNumber(): void
    {
        $token = $this->vorstand();
        $this->call('POST', '/api/admin/billing', ['year' => $this->year, 'parcel_id' => 3], $token);
        $this->db->execute("UPDATE invoices SET status = 'storniert'");

        [$status, $body] = $this->call('POST', '/api/admin/billing', ['year' => $this->year, 'parcel_id' => 3], $token);

        self::assertSame(201, $status);
        self::assertSame("{$this->year}-003-2", $body['response']['created'][0]['number']);
    }

    public function testZeroConsumptionHasNoPosition(): void
    {
        $this->db->execute("UPDATE meter_readings SET value = 190.00 WHERE meter_id = 1 AND read_at LIKE '{$this->year}-%'");

        $p3 = $this->row($this->call('GET', '/api/admin/billing', null, $this->vorstand())[1]['response'], '3');

        self::assertSame('bereit', $p3['state']);
        self::assertSame(['Pacht', 'Mitgliedsbeitrag', 'Strom'], array_column($p3['items'], 'description'));
    }

    public function testMeterProblemsMakeParcelIncomplete(): void
    {
        $token = $this->vorstand();

        $this->db->execute("UPDATE meter_readings SET value = 5.00 WHERE meter_id = 3 AND read_at LIKE '{$this->year}-%'");
        $p4 = $this->row($this->call('GET', '/api/admin/billing', null, $token)[1]['response'], '4');
        self::assertSame('unvollstaendig', $p4['state']);
        self::assertTrue(str_contains($p4['issues'][0], 'kleiner'));

        $this->db->execute('DELETE FROM meters WHERE id = 1');
        $p3 = $this->row($this->call('GET', '/api/admin/billing', null, $token)[1]['response'], '3');
        self::assertSame(['Wasser: Kein Zähler vorhanden'], $p3['issues']);
    }

    public function testValidationAndMissingTariff(): void
    {
        $token = $this->vorstand();

        self::assertSame(400, $this->call('GET', '/api/admin/billing?year=abc', null, $token)[0]);
        self::assertSame(400, $this->call('GET', '/api/admin/billing?year=' . ($this->year + 1), null, $token)[0]);
        self::assertSame(400, $this->call('POST', '/api/admin/billing', ['year' => 1999], $token)[0]);

        $this->db->execute("DELETE FROM settings WHERE name = 'tarif.strom_pro_kwh'");
        self::assertSame(409, $this->call('GET', '/api/admin/billing', null, $token)[0]);
        self::assertSame(409, $this->call('POST', '/api/admin/billing', [], $token)[0]);
        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM invoices')['c']);
    }
}
