<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Connection;

/**
 * Erinnerungen werden nicht gespeichert, sondern bei jedem Abruf aus den Daten berechnet.
 * Neue Quelle: private Methode im gleichen Format + Eintrag in forUser().
 * Format: ['title' => string, 'body' => string, 'link' => ?string, 'urgent' => bool]
 */
final class Reminders
{
    private const DAYS_AHEAD = 7;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId): array
    {
        return [
            ...$this->invoices($userId),
            ...$this->tasks($userId),
            ...$this->equipmentReturns($userId),
        ];
    }

    /** Geräte, die heute oder morgen zurückgegeben werden müssen */
    private function equipmentReturns(int $userId): array
    {
        $today = date('Y-m-d');
        $rows = $this->db->select(
            'SELECT e.`name`, b.`ends_on` FROM equipment_bookings b
             JOIN equipment e ON e.`id` = b.`equipment_id`
             WHERE b.`user_id` = :uid AND e.`removed_at` IS NULL AND b.`ends_on` BETWEEN :today AND :tomorrow
             ORDER BY b.`ends_on`',
            ['uid' => $userId, 'today' => $today, 'tomorrow' => date('Y-m-d', strtotime('+1 day'))],
        );

        return array_map(function (array $booking) use ($today): array {
            $isToday = $booking['ends_on'] === $today;

            return [
                'title'  => "{$booking['name']} " . ($isToday ? 'heute' : 'bis morgen') . ' zurückgeben',
                'body'   => 'Ausgeliehen bis ' . date('d.m.Y', strtotime($booking['ends_on'])),
                'link'   => '/geraete',
                'urgent' => $isToday,
            ];
        }, $rows);
    }

    /**
     * Offene Rechnungen, die überfällig sind oder in den nächsten DAYS_AHEAD Tagen fällig werden.
     *
     * @return list<array{title: string, body: string, link: string, urgent: bool}>
     */
    private function invoices(int $userId): array
    {
        $rows = $this->db->select(
            "SELECT `number`, `due_at` FROM invoices
             WHERE `user_id` = :uid AND `status` = 'offen'
               AND `due_at` <= CURDATE() + INTERVAL " . self::DAYS_AHEAD . " DAY
             ORDER BY `due_at`",
            ['uid' => $userId],
        );

        return array_map(function (array $invoice): array {
            $overdue = $invoice['due_at'] < date('Y-m-d');

            return [
                'title'  => "Rechnung {$invoice['number']} " . ($overdue ? 'überfällig' : 'bald fällig'),
                'body'   => 'Fällig am ' . date('d.m.Y', strtotime($invoice['due_at'])),
                'link'   => '/mein-garten/rechnungen',
                'urgent' => $overdue,
            ];
        }, $rows);
    }

    /**
     * Arbeitseinsätze, zu denen der Benutzer angemeldet ist und die in den nächsten DAYS_AHEAD Tagen beginnen.
     *
     * @return list<array{title: string, body: string, link: string, urgent: bool}>
     */
    private function tasks(int $userId): array
    {
        $rows = $this->db->select(
            "SELECT t.`title`, t.`starts_at` FROM work_signups s
             JOIN work_tasks t ON t.`id` = s.`task_id`
             WHERE s.`user_id` = :uid AND s.`status` = 'angemeldet'
               AND t.`starts_at` BETWEEN NOW() AND NOW() + INTERVAL " . self::DAYS_AHEAD . " DAY
             ORDER BY t.`starts_at`",
            ['uid' => $userId],
        );

        return array_map(fn (array $task): array => [
            'title'  => "Arbeitseinsatz: {$task['title']}",
            'body'   => 'Am ' . date('d.m.Y, H:i', strtotime($task['starts_at'])) . ' Uhr',
            'link'   => '/gemeinschaft',
            'urgent' => false,
        ], $rows);
    }
}
