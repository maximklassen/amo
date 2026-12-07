<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/** Zähler (Tabelle "meters"): Anlegen mit automatisch vergebener Nummer. */
final class MeterRepository
{
    /** Zählertyp => [Präfix, Startwert]: erste Nummer W-1001 bzw. S-2001, danach jeweils die höchste Nummer + 1 */
    private const NUMBERING = ['wasser' => ['W', 1000], 'strom' => ['S', 2000]];

    public function __construct(private readonly Connection $db)
    {
    }

    /** Ist aktuell ein Zähler dieses Typs eingebaut? (ausgebaute Zähler mit removed_at zählen nicht) */
    public function hasActive(int $parcelId, string $type): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM meters WHERE parcel_id = :pid AND type = :type AND removed_at IS NULL',
            ['pid' => $parcelId, 'type' => $type],
        ) > 0;
    }

    /** Legt einen Zähler mit der nächsten freien Nummer an. @return string die vergebene Nummer */
    public function create(int $parcelId, string $type): string
    {
        $number = $this->nextNumber($type);
        $this->db->insert('meters', ['parcel_id' => $parcelId, 'type' => $type, 'number' => $number, 'removed_at' => null]);

        return $number;
    }

    /** Höchste vorhandene Nummer des Typs + 1, z. B. "W-1017" (ohne Zähler: Startwert + 1). */
    private function nextNumber(string $type): string
    {
        [$prefix, $start] = self::NUMBERING[$type];

        $highest = $start;
        foreach ($this->db->select('SELECT number FROM meters WHERE number LIKE :like', ['like' => $prefix . '-%']) as $row) {
            if (preg_match('/^' . $prefix . '-(\d+)$/', (string) $row['number'], $match) === 1) {
                $highest = max($highest, (int) $match[1]);
            }
        }

        return sprintf('%s-%d', $prefix, $highest + 1);
    }
}
