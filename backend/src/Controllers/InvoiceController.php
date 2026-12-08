<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Pdf\Invoice;
use App\Pdf\InvoiceItem;
use App\Pdf\InvoicePdf;
use DateTimeImmutable;

/**
 * Rechnungen des angemeldeten Pächters (Routen unter /api/mein-garten, PaechterMiddleware).
 * Jeder Zugriff ist auf invoices.user_id = angemeldeter Benutzer beschränkt; fremde Rechnungen ergeben 404.
 */
final class InvoiceController
{
    public function __construct(
        private readonly Connection $db,
        private readonly InvoicePdf $pdf,
        private readonly Config $config,
    ) {
    }

    /** GET /api/mein-garten/rechnungen → eigene Rechnungen mit Positionen, neueste zuerst */
    public function getInvoices(Request $request): Response
    {
        return Response::success($this->fetchInvoices($request->attribute('user')['id']));
    }

    /** GET /api/mein-garten/rechnungen/{id} */
    public function getInvoice(Request $request): Response
    {
        return Response::success($this->findInvoice($request));
    }

    /** GET /api/mein-garten/rechnungen/{id}/pdf – ?download=1 löst den Speichern-Dialog aus, sonst Anzeige im Browser */
    public function getInvoicePdf(Request $request): Response
    {
        $invoice = $this->findInvoice($request);
        $user = $request->attribute('user');

        // InvoiceItem erlaubt keine Menge 0 (z. B. kein Wasserverbrauch)
        $items = array_filter($invoice['items'], fn (array $item): bool => $item['quantity'] > 0);
        if (!$items) {
            throw HttpException::notFound();
        }

        $pdf = new Invoice(
            number: $invoice['number'],
            date: new DateTimeImmutable($invoice['issued_at']),
            recipient: array_values(array_filter([
                "{$user['first_name']} {$user['last_name']}",
                $user['street'],
                trim("{$user['zip']} {$user['city']}"),
            ])),
            items: array_values(array_map(
                fn (array $item): InvoiceItem => InvoiceItem::of(
                    $item['description'],
                    $item['unit_price'],
                    $item['quantity'],
                    $item['unit'] ?? '',
                ),
                $items,
            )),
            servicePeriod: "Gartenjahr {$invoice['year']}, Parzelle {$invoice['parcel_number']}",
            dueDate: new DateTimeImmutable($invoice['due_at']),
        );

        return $this->pdf->response($pdf, $request->input('download') === '1');
    }

    /**
     * Eigene Rechnung aus der URL oder 404.
     *
     * @return array<string, mixed>
     */
    private function findInvoice(Request $request): array
    {
        $id = (int) $request->param('id');
        $userId = $request->attribute('user')['id'];

        $invoice = $this->fetchInvoices($userId, ' AND i.`id` = :id', ['id' => $id])[0] ?? null;
        if (!$invoice) {
            throw HttpException::notFound();
        }

        return $invoice;
    }

    /**
     * Rechnungen des Benutzers mit Positionen, Summe und Bankverbindung des Vereins.
     *
     * @param string               $where  zusätzliche Bedingung (fester SQL-Text aus diesem Controller, nie Benutzereingabe)
     * @param array<string, mixed> $params Werte für Platzhalter in $where
     * @return list<array<string, mixed>>
     */
    private function fetchInvoices(int $userId, string $where = '', array $params = []): array
    {
        $query = 'SELECT i.`id`, i.`number`, i.`year`, i.`issued_at`, i.`due_at`, i.`status`, i.`paid_at`, p.`number` AS parcel_number,';
        $query .= ' it.`id` AS item_id, it.`description`, it.`quantity`, it.`unit`, it.`unit_price`, it.`amount`';
        $query .= ' FROM invoices i JOIN parcels p ON p.`id` = i.`parcel_id`';
        $query .= ' LEFT JOIN invoice_items it ON it.`invoice_id` = i.`id`';
        $query .= ' WHERE i.`user_id` = :user_id' . $where . ' ORDER BY i.`issued_at` DESC, it.`id`';
        $rows = $this->db->select($query, ['user_id' => $userId] + $params);

        // Bankverbindung des Vereins, leer wenn INVOICE_* in .env fehlt
        $club = (array) $this->config->get('invoice.club', []);
        $payment = [
            'recipient' => $club['name'] ?? '',
            'bank_name' => $club['bank_name'] ?? '',
            'iban' => $club['iban'] ?? '',
            'bic' => $club['bic'] ?? '',
        ];

        $invoices = [];
        foreach ($rows as $row) {
            $invoices[$row['id']] ??= [
                'id' => $row['id'],
                'number' => $row['number'],
                'year' => $row['year'],
                'parcel_number' => $row['parcel_number'],
                'issued_at' => $row['issued_at'],
                'due_at' => $row['due_at'],
                'status' => $row['status'],
                'paid_at' => $row['paid_at'],
                'payment' => $payment,
                'total' => 0.0,
                'items' => [],
            ];
            if ($row['item_id']) {
                $invoices[$row['id']]['items'][] = [
                    'id' => $row['item_id'],
                    'description' => $row['description'],
                    'quantity' => (float) $row['quantity'],
                    'unit' => $row['unit'],
                    'unit_price' => (float) $row['unit_price'],
                    'amount' => (float) $row['amount'],
                ];
                $invoices[$row['id']]['total'] += (float) $row['amount'];
            }
        }

        return array_values($invoices);
    }
}
