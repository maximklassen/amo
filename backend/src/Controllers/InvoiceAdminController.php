<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Pdf\InvoiceDocument;
use App\Pdf\InvoicePdf;
use App\Repositories\InvoiceRepository;
use App\Support\Logger;
use App\Support\Validator;

/** Rechnungsverwaltung (nur Vorstand): Übersicht, bezahlt/offen setzen, PDF. */
final class InvoiceAdminController
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly Validator $validator,
        private readonly InvoicePdf $pdf,
        private readonly Logger $logger,
    ) {
    }

    /**
     * GET /api/admin/invoices?status=offen|bezahlt|storniert|ueberfaellig&year=2026&search=schulz
     *
     * @return array{invoices: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function index(Request $request): array
    {
        $filter = $this->validator->validated($request->all(), [
            'status' => ['string', 'in:' . implode(',', [...InvoiceRepository::STATUSES, 'ueberfaellig'])],
            'year'   => ['int', 'min_value:2000', 'max_value:2100'],
            'search' => ['string', 'max:100'],
        ]);

        $today = date('Y-m-d');
        $rows = $this->invoices->listAll([
            'status' => $filter['status'] ?? '',
            'year'   => isset($filter['year']) && $filter['year'] !== '' ? (int) $filter['year'] : null,
            'search' => $filter['search'] ?? '',
        ], $today);

        $list = array_map(fn (array $row): array => $this->present($row, $today), $rows);

        // Summen über die gefilterte Liste (stornierte Rechnungen zählen nicht)
        $sum = static fn (callable $test): float => round(array_sum(array_map(
            static fn (array $i): float => $test($i) ? $i['total'] : 0.0,
            $list,
        )), 2);

        return [
            'invoices' => $list,
            'summary'  => [
                'count'      => count($list),
                'open_total' => $sum(static fn (array $i): bool => $i['status'] === 'offen'),
                'overdue_total' => $sum(static fn (array $i): bool => $i['overdue']),
                'paid_total' => $sum(static fn (array $i): bool => $i['status'] === 'bezahlt'),
            ],
        ];
    }

    /**
     * PUT /api/admin/invoices/{id}/status  { "status": "bezahlt" | "offen", "paid_at": "2026-12-03" (optional) }
     *
     * @return array<string, mixed>
     */
    public function updateStatus(Request $request): array
    {
        $data = $this->validator->validated($request->body(), [
            'status'  => ['required', 'string', 'in:offen,bezahlt'],
            'paid_at' => ['string', 'date'],
        ]);

        $invoice = $this->invoices->find((int) $request->param('id'))
            ?? throw HttpException::notFound('Rechnung nicht gefunden');

        if ($invoice['status'] === 'storniert') {
            throw HttpException::conflict('cancelled', 'Eine stornierte Rechnung kann nicht mehr geändert werden.');
        }

        $today = date('Y-m-d');
        $paidAt = null;
        if ($data['status'] === 'bezahlt') {
            $paidAt = ($data['paid_at'] ?? '') !== '' ? (string) $data['paid_at'] : $today;
            if ($paidAt > $today) {
                throw HttpException::validation(['paid_at' => 'Das Zahlungsdatum darf nicht in der Zukunft liegen.']);
            }
        }

        $this->invoices->setStatus((int) $invoice['id'], $data['status'], $paidAt);
        $this->logger->warning('Rechnungsstatus geändert', [
            'event' => 'invoice_status', 'invoice' => $invoice['number'], 'from' => $invoice['status'],
            'to' => $data['status'], 'by' => (int) $request->attribute('user')['id'],
        ]);

        return $this->present($this->invoices->find((int) $invoice['id']) ?? $invoice, $today);
    }

    /** GET /api/admin/invoices/{id}/pdf */
    public function pdf(Request $request): Response
    {
        $row = $this->invoices->find((int) $request->param('id'))
            ?? throw HttpException::notFound('Rechnung nicht gefunden');

        if (!array_filter($row['items'], static fn (array $item): bool => (float) $item['quantity'] > 0)) {
            throw HttpException::notFound('Die Rechnung hat keine Positionen');
        }

        return $this->pdf->response(InvoiceDocument::fromRow($row), (string) $request->input('download', '') === '1');
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row, string $today): array
    {
        $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));

        return [
            ...$this->base($row),
            'tenant_name'  => $name !== '' ? $name : null,
            'tenant_email' => $row['email'],
            'overdue'      => $row['status'] === 'offen' && $row['due_at'] < $today,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function base(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'number'        => $row['number'],
            'year'          => (int) $row['year'],
            'parcel_number' => $row['parcel_number'],
            'issued_at'     => $row['issued_at'],
            'due_at'        => $row['due_at'],
            'status'        => $row['status'],
            'paid_at'       => $row['paid_at'] ?? null,
            'total'         => round((float) $row['total'], 2),
            'items'         => array_map(static fn (array $item): array => [
                'id'          => (int) $item['id'],
                'description' => $item['description'],
                'quantity'    => (float) $item['quantity'],
                'unit'        => $item['unit'],
                'unit_price'  => (float) $item['unit_price'],
                'amount'      => (float) $item['amount'],
            ], $row['items'] ?? []),
        ];
    }
}
