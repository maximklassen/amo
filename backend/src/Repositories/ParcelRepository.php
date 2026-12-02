<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/**
 * Lesender Zugriff auf Parzellen und ihre Pachtverträge (Tabellen "parcels", "leases", "users_data").
 * Alle Werte werden als Parameter gebunden (Prepared Statements).
 */
final class ParcelRepository
{
    public const STATUSES = ['frei', 'verpachtet', 'gekündigt'];

    private const COLUMNS = 'id, number, size_m2, has_water, has_power, has_hut, svg_path, status';

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param string|null $status nur Parzellen mit diesem Status (Wert aus STATUSES)
     * @return list<array<string, mixed>>
     */
    public function all(?string $status = null): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM parcels';
        $params = [];

        if ($status !== null) {
            $sql .= ' WHERE status = :status';
            $params['status'] = $status;
        }

        // Nummern sind Text ("1", "10", "2"): numerisch sortieren, damit 2 vor 10 kommt
        $sql .= ' ORDER BY CAST(number AS UNSIGNED), number';

        return array_map($this->format(...), $this->db->select($this->portableOrder($sql), $params));
    }

    /**
     * @param bool $forUpdate Zeile sperren (nur innerhalb einer Transaktion): zwei gleichzeitige Zusagen
     *                        für dieselbe Parzelle werden so nacheinander abgearbeitet statt parallel
     * @return array<string, mixed>|null
     */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM parcels WHERE id = :id' . $this->lockClause($forUpdate);
        $row = $this->db->first($sql, ['id' => $id]);

        return $row === null ? null : $this->format($row);
    }

    /**
     * Ändert die bearbeitbaren Felder (Größe, Wasser, Strom, Laube, Status); Nummer und Lageplan bleiben unberührt.
     *
     * @param array{size_m2: int, has_water: bool, has_power: bool, has_hut: bool, status: string} $data
     */
    public function updateDetails(int $id, array $data): void
    {
        $this->db->update('parcels', [
            'size_m2'   => $data['size_m2'],
            'has_water' => (int) $data['has_water'],
            'has_power' => (int) $data['has_power'],
            'has_hut'   => (int) $data['has_hut'],
            'status'    => $data['status'],
        ], ['id' => $id]);
    }

    /** Setzt nur den Status (frei / verpachtet / gekündigt); alle anderen Felder bleiben unberührt. */
    public function setStatus(int $id, string $status): void
    {
        $this->db->update('parcels', ['status' => $status], ['id' => $id]);
    }

    /** SELECT ... FOR UPDATE gibt es in MySQL, SQLite (Tests) sperrt ohnehin die ganze Datei. */
    private function lockClause(bool $forUpdate): string
    {
        return $forUpdate && $this->db->driver() === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * Aktuelle Pächter: Verträge, die heute laufen (Beginn erreicht, Ende leer oder noch nicht vorbei).
     * Eine gekündigte Parzelle hat ihren Pächter also noch bis zum Vertragsende.
     *
     * @return array<int, array{user_id: int, name: string}> Parzellen-ID => Pächter
     */
    public function currentTenants(string $today): array
    {
        $rows = $this->db->select(
            'SELECT l.parcel_id, l.user_id, d.first_name, d.last_name
             FROM leases l
             LEFT JOIN users_data d ON d.user_id = l.user_id
             WHERE l.start_date <= :today AND (l.end_date IS NULL OR l.end_date >= :today2)
             ORDER BY l.start_date DESC, l.id DESC',
            ['today' => $today, 'today2' => $today],
        );

        $tenants = [];

        foreach ($rows as $row) {
            // Bei (fehlerhaft) mehreren laufenden Verträgen zählt der jüngste
            $tenants[(int) $row['parcel_id']] ??= [
                'user_id' => (int) $row['user_id'],
                'name'    => $this->fullName($row),
            ];
        }

        return $tenants;
    }

    /**
     * Alle Verträge einer Parzelle, neueste zuerst (für die Detailansicht des Vorstands).
     *
     * @return list<array{id: int, user_id: int, name: string, start_date: string, end_date: string|null}>
     */
    public function leasesOf(int $parcelId): array
    {
        $rows = $this->db->select(
            'SELECT l.id, l.user_id, l.start_date, l.end_date, d.first_name, d.last_name
             FROM leases l
             LEFT JOIN users_data d ON d.user_id = l.user_id
             WHERE l.parcel_id = :id
             ORDER BY l.start_date DESC, l.id DESC',
            ['id' => $parcelId],
        );

        return array_map(fn (array $row): array => [
            'id'         => (int) $row['id'],
            'user_id'    => (int) $row['user_id'],
            'name'       => $this->fullName($row),
            'start_date' => (string) $row['start_date'],
            'end_date'   => $row['end_date'] === null ? null : (string) $row['end_date'],
        ], $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        return [
            'id'        => (int) $row['id'],
            'number'    => (string) $row['number'],
            'size_m2'   => (int) $row['size_m2'],
            'has_water' => (bool) $row['has_water'],
            'has_power' => (bool) $row['has_power'],
            'has_hut'   => (bool) $row['has_hut'],
            'svg_path'  => (string) $row['svg_path'],
            'status'    => (string) $row['status'],
        ];
    }

    /** @param array<string, mixed> $row */
    private function fullName(array $row): string
    {
        return trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
    }

    /** CAST(... AS UNSIGNED) gibt es nur in MySQL; für SQLite (Tests) heißt der Typ INTEGER. */
    private function portableOrder(string $sql): string
    {
        return $this->db->driver() === 'sqlite' ? str_replace('AS UNSIGNED', 'AS INTEGER', $sql) : $sql;
    }
}
