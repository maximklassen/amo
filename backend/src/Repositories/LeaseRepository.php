<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/** Pachtverträge (Tabelle "leases"). */
final class LeaseRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** Hat der Benutzer heute einen laufenden Vertrag? (Beginn erreicht, Ende leer oder noch nicht vorbei) */
    public function hasActiveLease(int $userId, string $today): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM leases
             WHERE user_id = :user AND start_date <= :today AND (end_date IS NULL OR end_date >= :today2)',
            ['user' => $userId, 'today' => $today, 'today2' => $today],
        ) > 0;
    }

    /** @return int ID des neuen Vertrags */
    public function create(int $parcelId, int $userId, string $startDate): int
    {
        return (int) $this->db->insert('leases', [
            'parcel_id'  => $parcelId,
            'user_id'    => $userId,
            'start_date' => $startDate,
            'end_date'   => null,
        ]);
    }
}
