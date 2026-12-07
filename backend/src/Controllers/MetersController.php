<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;

/**
 * Zähler (Wasser/Strom) des angemeldeten Pächters und ihre Stände. Routen unter /api/mein-garten (PaechterMiddleware).
 * Sichtbar sind nur eingebaute Zähler (removed_at IS NULL) von Parzellen mit laufendem Pachtvertrag des Benutzers.
 */
final class MetersController
{
    /** Größter speicherbarer Stand (Spalte meter_readings.value ist DECIMAL(10, 2)) */
    private const MAX_VALUE = 99999999.99;

    public function __construct(private readonly Connection $db)
    {
    }

    /** GET /api/mein-garten/zaehler → Liste der Zähler mit allen Ständen (älteste zuerst) */
    public function getMeters(Request $request): Response
    {
        return Response::success($this->fetchMeters($request->attribute('user')['id']));
    }

    /**
     * POST /api/mein-garten/zaehler/{id}/readings  { "value": 123.4 } → 201 der Zähler mit allen Ständen
     * Der Wert darf nicht kleiner als der letzte Stand vor heute sein (400). Fremde Zähler: 404.
     */
    public function addMeterReading(Request $request): Response
    {
        $id = (int) $request->param('id');
        $userId = $request->attribute('user')['id'];
        $value = $request->body()['value'] ?? null;

        // is_numeric lässt auch "1e400" (= INF) zu; ohne Obergrenze endete das als Datenbankfehler (500)
        if (!is_numeric($value) || !is_finite((float) $value) || $value < 0 || $value > self::MAX_VALUE) {
            throw HttpException::validation(['value' => 'Ungültiger Wert'], 'Ungültiger Wert');
        }

        $meter = $this->fetchMeters($userId, ' AND m.`id` = :id', ['id' => $id])[0] ?? null;
        if (!$meter) {
            throw HttpException::notFound('Zähler nicht gefunden');
        }

        $today = date('Y-m-d');
        // Vergleich nur mit früheren Tagen: der heutige Stand darf korrigiert werden
        $prev = array_filter($meter['readings'], fn ($r) => $r['read_at'] < $today);
        if ($prev && $value < end($prev)['value']) {
            throw HttpException::validation(['value' => 'Wert kleiner als der vorherige Stand'], 'Wert kleiner als der vorherige Stand');
        }

        // Pro Zähler ein Stand pro Tag: erneute Eingabe am selben Tag überschreibt
        $this->db->upsert('meter_readings', ['meter_id' => $id, 'read_at' => date('Y-m-d'), 'value' => $value], ['meter_id', 'read_at']);

        return Response::success($this->fetchMeters($userId, ' AND m.`id` = :id', ['id' => $id])[0], 201);
    }

    /**
     * Zähler des Benutzers, je Zähler mit den Ständen gruppiert.
     *
     * @param string               $where  zusätzliche Bedingung (fester SQL-Text aus diesem Controller, nie Benutzereingabe)
     * @param array<string, mixed> $params Werte für Platzhalter in $where
     * @return list<array<string, mixed>>
     */
    private function fetchMeters(int $userId, string $where = '', array $params = []): array
    {
        $query = 'SELECT m.`id`, m.`type`, m.`number`, p.`number` AS parcel_number,';
        $query .= ' r.`id` AS reading_id, r.`read_at`, r.`value`';
        $query .= ' FROM meters m JOIN parcels p ON p.`id` = m.`parcel_id`';
        // Nur Zähler von Parzellen, die der Nutzer aktuell pachtet
        $query .= ' JOIN leases l ON l.`parcel_id` = p.`id` AND l.`user_id` = :user_id';
        $query .= ' AND (l.`end_date` IS NULL OR l.`end_date` > :today)';
        $query .= ' LEFT JOIN meter_readings r ON r.`meter_id` = m.`id`';
        $query .= ' WHERE m.`removed_at` IS NULL' . $where . ' ORDER BY m.`id`, r.`read_at`';
        $rows = $this->db->select($query, ['user_id' => $userId, 'today' => date('Y-m-d')] + $params);

        $meters = [];
        foreach ($rows as $row) {
            $meters[$row['id']] ??= [
                'id' => $row['id'],
                'type' => $row['type'],
                'number' => $row['number'],
                'parcel_number' => $row['parcel_number'],
                'readings' => [],
            ];
            if ($row['reading_id']) {
                $meters[$row['id']]['readings'][] = ['id' => $row['reading_id'], 'read_at' => $row['read_at'], 'value' => (float) $row['value']];
            }
        }

        return array_values($meters);
    }
}
