<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/** Zugriff auf Rechnungen und Positionen. Die Summe wird immer aus den Positionen berechnet. */
final class InvoiceRepository
{
    public const STATUSES = ['offen', 'bezahlt', 'storniert'];

    private const HEAD = 'SELECT i.id, i.number, i.user_id, i.parcel_id, i.year, i.issued_at, i.due_at, i.status, i.paid_at,
                p.number AS parcel_number, u.email, d.first_name, d.last_name, d.street, d.zip, d.city,
                (SELECT COALESCE(SUM(it.amount), 0) FROM invoice_items it WHERE it.invoice_id = i.id) AS total
         FROM invoices i
         JOIN parcels p ON p.id = i.parcel_id
         JOIN users u ON u.id = i.user_id
         LEFT JOIN users_data d ON d.user_id = i.user_id';

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Übersicht für den Vorstand.
     *
     * @param array{status?: string, year?: int|null, search?: string} $filter status: offen|bezahlt|storniert|ueberfaellig
     * @return list<array<string, mixed>>
     */
    public function listAll(array $filter, string $today): array
    {
        $where = [];
        $params = [];

        $status = (string) ($filter['status'] ?? '');
        if ($status === 'ueberfaellig') {
            $where[] = "i.status = 'offen' AND i.due_at < :today";
            $params['today'] = $today;
        } elseif ($status !== '') {
            $where[] = 'i.status = :status';
            $params['status'] = $status;
        }

        if (($filter['year'] ?? null) !== null) {
            $where[] = 'i.year = :year';
            $params['year'] = (int) $filter['year'];
        }

        $search = trim((string) ($filter['search'] ?? ''));
        if ($search !== '') {
            // "!" als Escape-Zeichen (gleich in MySQL und SQLite); jeder Platzhalter nur einmal
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $where[] = "(i.number LIKE :s1 ESCAPE '!' OR u.email LIKE :s2 ESCAPE '!' OR d.last_name LIKE :s3 ESCAPE '!'"
                . " OR d.first_name LIKE :s4 ESCAPE '!' OR p.number LIKE :s5 ESCAPE '!')";
            $params += ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like, 's5' => $like];
        }

        return $this->db->select(
            self::HEAD . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY i.issued_at DESC, i.id DESC',
            $params,
        );
    }

    /** @return array<string, mixed>|null Rechnung mit Positionen, unabhängig vom Besitzer (nur für Vorstand) */
    public function find(int $id): ?array
    {
        $rows = $this->db->select(self::HEAD . ' WHERE i.id = :id', ['id' => $id]);

        return $this->withItems($rows)[0] ?? null;
    }

    /** Status setzen (offen / bezahlt / storniert); paid_at nur bei "bezahlt", sonst null. */
    public function setStatus(int $id, string $status, ?string $paidAt): void
    {
        $this->db->execute(
            'UPDATE invoices SET status = :status, paid_at = :paid WHERE id = :id',
            ['status' => $status, 'paid' => $paidAt, 'id' => $id],
        );
    }

    /**
     * @param list<array<string, mixed>> $invoices
     * @return list<array<string, mixed>>
     */
    private function withItems(array $invoices): array
    {
        foreach ($invoices as &$invoice) {
            $invoice['items'] = $this->db->select(
                'SELECT id, description, quantity, unit, unit_price, amount FROM invoice_items WHERE invoice_id = :id ORDER BY id',
                ['id' => $invoice['id']],
            );
        }

        return $invoices;
    }
}
