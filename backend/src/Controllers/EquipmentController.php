<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Support\Validator;
use DateTimeImmutable;

/**
 * Geräteverleih. Pächter und Vorstand buchen Geräte tageweise (kostenlos);
 * nur der Vorstand legt Geräte an und entfernt sie (VorstandMiddleware in den Routen).
 */
final class EquipmentController
{
    /** Längste Buchung in Tagen, damit niemand ein Gerät dauerhaft blockiert */
    private const MAX_DAYS = 14;

    public function __construct(
        private readonly Connection $db,
        private readonly Validator $validator,
    ) {
    }

    /** GET /api/geraete – Geräte mit laufenden und künftigen Buchungen */
    public function index(Request $request): Response
    {
        return Response::success($this->list($request));
    }

    /**
     * Alle Geräte mit laufenden und künftigen Buchungen. "mine" markiert eigene Buchungen;
     * den Namen des Buchenden sieht nur der Vorstand (Datensparsamkeit).
     *
     * @return list<array<string, mixed>>
     */
    private function list(Request $request): array
    {
        $user = $request->attribute('user');
        $userId = $user['id'];
        $isVorstand = $user['role'] === 'vorstand';
        $rows = $this->db->select(
            'SELECT e.`id`, e.`name`, e.`description`, b.`id` AS booking_id, b.`user_id`, b.`starts_on`, b.`ends_on`,
                ud.`first_name`, ud.`last_name`
            FROM equipment e
            LEFT JOIN equipment_bookings b ON b.`equipment_id` = e.`id` AND b.`ends_on` >= :today
            LEFT JOIN users_data ud ON ud.`user_id` = b.`user_id`
            WHERE e.`removed_at` IS NULL
            ORDER BY e.`name`, b.`starts_on`',
            ['today' => date('Y-m-d')],
        );

        $equipment = [];
        foreach ($rows as $row) {
            $equipment[$row['id']] ??= [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'description' => $row['description'],
                'bookings' => [],
            ];
            if ($row['booking_id']) {
                $booking = [
                    'id' => (int) $row['booking_id'],
                    'starts_on' => $row['starts_on'],
                    'ends_on' => $row['ends_on'],
                    'mine' => (int) $row['user_id'] === $userId,
                ];
                // Wer gebucht hat, sieht nur der Vorstand
                if ($isVorstand) {
                    $booking['user_name'] = trim("{$row['first_name']} {$row['last_name']}");
                }
                $equipment[$row['id']]['bookings'][] = $booking;
            }
        }

        return array_values($equipment);
    }

    /** POST /api/geraete/{id}/buchungen  { "starts_on": "2026-12-05", "ends_on": "2026-12-06" } */
    public function book(Request $request): Response
    {
        $id = (int) $request->param('id');
        $data = $this->validator->validated($request->body(), [
            'starts_on' => ['required', 'string'],
            'ends_on' => ['required', 'string'],
        ]);
        $start = $this->date($data['starts_on'], 'starts_on');
        $end = $this->date($data['ends_on'], 'ends_on');

        if ($start < new DateTimeImmutable('today')) {
            throw HttpException::validation(['starts_on' => 'Das Datum liegt in der Vergangenheit']);
        }
        if ($end < $start) {
            throw HttpException::validation(['ends_on' => 'Das Ende liegt vor dem Beginn']);
        }
        if ($start->diff($end)->days + 1 > self::MAX_DAYS) {
            throw HttpException::validation(['ends_on' => 'Höchstens ' . self::MAX_DAYS . ' Tage am Stück']);
        }

        $params = ['id' => $id, 'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];

        $this->db->transaction(function () use ($request, $params): void {
            // Sperrt das Gerät bis zum Ende der Transaktion: gleichzeitige Buchungen warten,
            // damit beide nicht dieselbe Lücke sehen. SQLite (Tests) sperrt beim Schreiben ohnehin alles.
            $lock = $this->db->driver() === 'mysql' ? ' FOR UPDATE' : '';
            $exists = $this->db->scalar(
                'SELECT COUNT(*) FROM equipment WHERE `id` = :id AND `removed_at` IS NULL' . $lock,
                ['id' => $params['id']],
            );
            if (!$exists) {
                throw HttpException::notFound();
            }

            $overlaps = $this->db->scalar(
                'SELECT COUNT(*) FROM equipment_bookings
                WHERE `equipment_id` = :id AND `starts_on` <= :end AND `ends_on` >= :start',
                $params,
            );
            if ($overlaps) {
                throw HttpException::conflict('booked', 'Das Gerät ist in diesem Zeitraum schon gebucht');
            }

            $this->db->insert('equipment_bookings', [
                'equipment_id' => $params['id'],
                'user_id' => $request->attribute('user')['id'],
                'starts_on' => $params['start'],
                'ends_on' => $params['end'],
            ]);
        });

        return Response::success($this->list($request), 201);
    }

    /** DELETE /api/geraete/buchungen/{id} – eigene Buchung stornieren (Vorstand: jede), solange sie nicht vorbei ist */
    public function cancel(Request $request): Response
    {
        $user = $request->attribute('user');
        $where = '`id` = :id AND `ends_on` >= :today';
        $params = ['id' => (int) $request->param('id'), 'today' => date('Y-m-d')];

        if ($user['role'] !== 'vorstand') {
            $where .= ' AND `user_id` = :uid';
            $params['uid'] = $user['id'];
        }

        if ($this->db->execute("DELETE FROM equipment_bookings WHERE $where", $params) === 0) {
            throw HttpException::notFound();
        }

        return $this->index($request);
    }

    /** POST /api/geraete  { "name": "Rasenmäher", "description": "..." } – nur Vorstand */
    public function create(Request $request): Response
    {
        $data = $this->validator->validated($request->body(), [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['string', 'max:1000'],
        ]);

        $this->db->insert('equipment', [
            'name' => $data['name'],
            'description' => $data['description'] ?: null,
        ]);

        return Response::success($this->list($request), 201);
    }

    /** DELETE /api/geraete/{id} – nur Vorstand. Künftige Buchungen fallen weg. */
    public function remove(Request $request): Response
    {
        $id = (int) $request->param('id');
        $removed = $this->db->execute(
            'UPDATE equipment SET `removed_at` = CURRENT_TIMESTAMP WHERE `id` = :id AND `removed_at` IS NULL',
            ['id' => $id],
        );
        if ($removed === 0) {
            throw HttpException::notFound();
        }

        $this->db->execute(
            'DELETE FROM equipment_bookings WHERE `equipment_id` = :id AND `starts_on` > :today',
            ['id' => $id, 'today' => date('Y-m-d')],
        );

        return $this->index($request);
    }

    /** Prüft ein Datum im Format JJJJ-MM-TT (auch ungültige Tage wie 2026-02-30 ergeben 400). */
    private function date(string $value, string $field): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw HttpException::validation([$field => 'Bitte ein Datum im Format JJJJ-MM-TT angeben']);
        }

        return $date;
    }
}
