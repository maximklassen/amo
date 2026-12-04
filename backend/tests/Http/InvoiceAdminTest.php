<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Pdf\InvoicePdf;
use Dompdf\Dompdf;

/** Rechnungsverwaltung des Vorstands (/api/admin/invoices) und PDF-Abruf der Pächter. */
final class InvoiceAdminTest extends ApiTestCase
{
    private int $annaId;
    private int $bobId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE parcels (id INTEGER PRIMARY KEY, number VARCHAR(10) NOT NULL)');
        $this->db->execute('CREATE TABLE invoices (
            id INTEGER PRIMARY KEY AUTOINCREMENT, number VARCHAR(20) NOT NULL UNIQUE, user_id INTEGER NOT NULL, parcel_id INTEGER NOT NULL,
            year INTEGER NOT NULL, issued_at DATE NOT NULL, due_at DATE NOT NULL, status VARCHAR(10) NOT NULL DEFAULT \'offen\', paid_at DATE NULL)');
        $this->db->execute('CREATE TABLE invoice_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER NOT NULL, description VARCHAR(255) NOT NULL,
            quantity DECIMAL(10,2) NOT NULL DEFAULT 1, unit VARCHAR(10) NULL, unit_price DECIMAL(10,2) NOT NULL, amount DECIMAL(10,2) NOT NULL)');
        $this->db->execute("INSERT INTO parcels (id, number) VALUES (3, '3'), (4, '4')");

        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->bobId = $this->insertUser('bob@example.de', 'geheim123', 'paechter');
        $this->db->execute("UPDATE users_data SET first_name = 'Anna', last_name = 'Schulz', street = 'Gartenweg 3', zip = '29664', city = 'Walsrode' WHERE user_id = {$this->annaId}");
        $this->db->execute("UPDATE users_data SET first_name = 'Bob', last_name = 'Meier' WHERE user_id = {$this->bobId}");

        $past = date('Y-m-d', strtotime('-40 days'));
        $future = date('Y-m-d', strtotime('+20 days'));
        $this->invoice(1, '2025-003', $this->annaId, 3, 2025, $past, $past, 'bezahlt', 75.00);
        $this->invoice(2, '2026-003', $this->annaId, 3, 2026, date('Y-m-d'), $future, 'offen', 100.00);
        $this->invoice(3, '2026-004', $this->bobId, 4, 2026, $past, $past, 'offen', 50.00);
        $this->invoice(4, '2026-005', $this->bobId, 4, 2026, $past, $past, 'storniert', 10.00);
    }

    private function invoice(int $id, string $number, int $userId, int $parcelId, int $year, string $issued, string $due, string $status, float $amount): void
    {
        $paid = $status === 'bezahlt' ? "'{$issued}'" : 'NULL';
        $this->db->execute("INSERT INTO invoices (id, number, user_id, parcel_id, year, issued_at, due_at, status, paid_at)
            VALUES ({$id}, '{$number}', {$userId}, {$parcelId}, {$year}, '{$issued}', '{$due}', '{$status}', {$paid})");
        $this->db->execute("INSERT INTO invoice_items (invoice_id, description, quantity, unit, unit_price, amount)
            VALUES ({$id}, 'Pacht', 1, 'Jahr', {$amount}, {$amount})");
    }

    private function vorstand(): string
    {
        return $this->loginAs('vorstand', 'v@example.de');
    }

    private function ids(array $body): array
    {
        return array_column($body['response']['invoices'], 'id');
    }

    public function testListWithSummary(): void
    {
        [$status, $body] = $this->call('GET', '/api/admin/invoices', null, $this->vorstand());

        self::assertSame(200, $status);
        self::assertSame(4, count($body['response']['invoices']));
        self::assertSame(['count' => 4, 'open_total' => 150.0, 'overdue_total' => 50.0, 'paid_total' => 75.0], $body['response']['summary']);

        $first = $body['response']['invoices'][0];
        self::assertSame(['id', 'number', 'year', 'parcel_number', 'issued_at', 'due_at', 'status', 'paid_at', 'total', 'items', 'tenant_name', 'tenant_email', 'overdue'], array_keys($first));
    }

    public function testFilters(): void
    {
        $token = $this->vorstand();

        self::assertSame([2, 3], $this->sorted($this->ids($this->call('GET', '/api/admin/invoices?status=offen', null, $token)[1])));
        self::assertSame([3], $this->ids($this->call('GET', '/api/admin/invoices?status=ueberfaellig', null, $token)[1]));
        self::assertSame([1], $this->ids($this->call('GET', '/api/admin/invoices?year=2025', null, $token)[1]));
        self::assertSame([3, 4], $this->sorted($this->ids($this->call('GET', '/api/admin/invoices?search=meier', null, $token)[1])));
        self::assertSame([2], $this->ids($this->call('GET', '/api/admin/invoices?search=2026-003', null, $token)[1]));
        self::assertSame(400, $this->call('GET', '/api/admin/invoices?status=kaputt', null, $token)[0]);
        self::assertSame(400, $this->call('GET', '/api/admin/invoices?year=abc', null, $token)[0]);
    }

    /** @param list<int> $ids */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    public function testMarkPaidAndUndo(): void
    {
        $token = $this->vorstand();

        [$status, $body] = $this->call('PUT', '/api/admin/invoices/2/status', ['status' => 'bezahlt'], $token);
        self::assertSame(200, $status);
        self::assertSame('bezahlt', $body['response']['status']);
        self::assertSame(date('Y-m-d'), $body['response']['paid_at']);

        [, $body] = $this->call('PUT', '/api/admin/invoices/3/status', ['status' => 'bezahlt', 'paid_at' => date('Y-m-d', strtotime('-3 days'))], $token);
        self::assertSame(date('Y-m-d', strtotime('-3 days')), $body['response']['paid_at']);
        self::assertFalse($body['response']['overdue']);

        [, $body] = $this->call('PUT', '/api/admin/invoices/2/status', ['status' => 'offen'], $token);
        self::assertSame('offen', $body['response']['status']);
        self::assertTrue($body['response']['paid_at'] === null);
    }

    public function testStatusValidation(): void
    {
        $token = $this->vorstand();

        self::assertSame(400, $this->call('PUT', '/api/admin/invoices/2/status', ['status' => 'storniert'], $token)[0]);
        self::assertSame(400, $this->call('PUT', '/api/admin/invoices/2/status', [], $token)[0]);
        self::assertSame(400, $this->call('PUT', '/api/admin/invoices/2/status', ['status' => 'bezahlt', 'paid_at' => '2026-02-30'], $token)[0]);
        self::assertSame(400, $this->call('PUT', '/api/admin/invoices/2/status', ['status' => 'bezahlt', 'paid_at' => date('Y-m-d', strtotime('+2 days'))], $token)[0]);
        self::assertSame(404, $this->call('PUT', '/api/admin/invoices/99/status', ['status' => 'bezahlt'], $token)[0]);
        self::assertSame('offen', $this->db->first('SELECT status FROM invoices WHERE id = 2')['status']);
    }

    public function testCancelledInvoiceCannotBeChanged(): void
    {
        self::assertSame(409, $this->call('PUT', '/api/admin/invoices/4/status', ['status' => 'bezahlt'], $this->vorstand())[0]);
        self::assertSame('storniert', $this->db->first('SELECT status FROM invoices WHERE id = 4')['status']);
    }

    public function testOnlyVorstand(): void
    {
        self::assertSame(401, $this->call('GET', '/api/admin/invoices')[0]);

        $token = $this->loginAs('paechter', 'anna@example.de', 'geheim123');
        self::assertSame(403, $this->call('GET', '/api/admin/invoices', null, $token)[0]);
        self::assertSame(403, $this->call('PUT', '/api/admin/invoices/3/status', ['status' => 'bezahlt'], $token)[0]);
        self::assertSame(403, $this->callRaw('GET', '/api/admin/invoices/3/pdf', null, $token)->status());
        self::assertSame('offen', $this->db->first('SELECT status FROM invoices WHERE id = 3')['status']);
    }

    public function testAdminPdf(): void
    {
        if (!class_exists(Dompdf::class)) {
            self::markTestSkipped('dompdf ist nicht installiert');
        }

        $response = $this->callRaw('GET', '/api/admin/invoices/2/pdf?download=1', null, $this->vorstand());

        self::assertSame(200, $response->status());
        self::assertSame('application/pdf', $response->header('Content-Type'));
        self::assertTrue(str_starts_with($response->body(), '%PDF'));
        self::assertTrue(str_contains((string) $response->header('Content-Disposition'), 'attachment; filename="Rechnung-2026-003.pdf"'));
        self::assertSame(404, $this->callRaw('GET', '/api/admin/invoices/99/pdf', null, $this->vorstand())->status());
    }

    public function testTenantSeesOnlyOwnInvoicesAndPdf(): void
    {
        if (!class_exists(Dompdf::class)) {
            self::markTestSkipped('dompdf ist nicht installiert');
        }

        $token = $this->loginAs('paechter', 'anna@example.de', 'geheim123');

        [, $body] = $this->call('GET', '/api/mein-garten/rechnungen', null, $token);
        self::assertSame([2, 1], array_column($body['response'], 'id'));
        self::assertSame(100.0, $body['response'][0]['total']);

        self::assertSame(200, $this->callRaw('GET', '/api/mein-garten/rechnungen/2/pdf', null, $token)->status());
        // fremde Rechnung: 404 statt 403, damit keine Rechnungsnummern erraten werden können
        self::assertSame(404, $this->callRaw('GET', '/api/mein-garten/rechnungen/3/pdf', null, $token)->status());
        self::assertSame(404, $this->call('GET', '/api/mein-garten/rechnungen/3', null, $token)[0]);
    }
}
