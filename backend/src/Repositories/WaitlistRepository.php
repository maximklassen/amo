<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/** Warteliste und Parzellenangebote (Tabelle "waitlist"). */
final class WaitlistRepository
{
    public const STATUSES = ['wartend', 'angeboten', 'angenommen', 'abgelehnt', 'zurueckgezogen'];

    private const SELECT = 'SELECT w.id, w.user_id, w.applied_at, w.pref_min_size, w.pref_max_size,
            w.wants_water, w.wants_power, w.wants_hut, w.status, w.offered_parcel_id,
            u.email, d.first_name, d.last_name,
            p.number AS offered_parcel_number, p.size_m2 AS offered_parcel_size,
            p.has_water AS offered_has_water, p.has_power AS offered_has_power, p.has_hut AS offered_has_hut
        FROM waitlist w
        JOIN users u ON u.id = w.user_id
        LEFT JOIN users_data d ON d.user_id = w.user_id
        LEFT JOIN parcels p ON p.id = w.offered_parcel_id';

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Die Warteschlange, älteste Bewerbung zuerst.
     *
     * @return list<array<string, mixed>>
     */
    public function all(?string $status = null): array
    {
        $sql = self::SELECT;
        $params = [];

        if ($status !== null) {
            $sql .= ' WHERE w.status = :status';
            $params['status'] = $status;
        }

        return array_map($this->format(...), $this->db->select($sql . ' ORDER BY w.applied_at, w.id', $params));
    }

    /**
     * @param bool $forUpdate Zeile sperren (nur innerhalb einer Transaktion)
     * @return array<string, mixed>|null
     */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate && $this->db->driver() === 'mysql' ? ' FOR UPDATE' : '';
        $row = $this->db->first(self::SELECT . ' WHERE w.id = :id' . $lock, ['id' => $id]);

        return $row === null ? null : $this->format($row);
    }

    /** Der jüngste Eintrag eines Benutzers (er kann sich nach einer Absage erneut bewerben). */
    public function latestOfUser(int $userId): ?array
    {
        $row = $this->db->first(self::SELECT . ' WHERE w.user_id = :id ORDER BY w.applied_at DESC, w.id DESC LIMIT 1', ['id' => $userId]);

        if ($row === null) {
            return null;
        }

        $entry = $this->format($row);

        // Platz in der Warteschlange (1 = als Nächstes dran), nur für wartende Bewerber
        $entry['queue_position'] = $entry['status'] === 'wartend' ? 1 + (int) $this->db->scalar(
            "SELECT COUNT(*) FROM waitlist WHERE status = 'wartend' AND (applied_at < :at1 OR (applied_at = :at2 AND id < :id))",
            ['at1' => $entry['applied_at'], 'at2' => $entry['applied_at'], 'id' => $entry['id']],
        ) : null;

        return $entry;
    }

    /** Hat der Benutzer einen offenen Eintrag (wartend oder angeboten)? */
    public function hasOpenEntry(int $userId): bool
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM waitlist WHERE user_id = :id AND status IN ('wartend', 'angeboten')",
            ['id' => $userId],
        ) > 0;
    }

    /**
     * Neue Bewerbung (Status "wartend").
     *
     * @param array{pref_min_size: ?int, pref_max_size: ?int, wants_water: bool, wants_power: bool, wants_hut: bool} $prefs
     * @return int ID des Eintrags
     */
    public function create(int $userId, array $prefs): int
    {
        return (int) $this->db->insert('waitlist', [
            'user_id'       => $userId,
            'applied_at'    => date('Y-m-d H:i:s'),
            'pref_min_size' => $prefs['pref_min_size'],
            'pref_max_size' => $prefs['pref_max_size'],
            'wants_water'   => (int) $prefs['wants_water'],
            'wants_power'   => (int) $prefs['wants_power'],
            'wants_hut'     => (int) $prefs['wants_hut'],
            'status'        => 'wartend',
        ]);
    }

    /** Ist diese Parzelle gerade schon einem anderen Bewerber angeboten? */
    public function isParcelOffered(int $parcelId): bool
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM waitlist WHERE status = 'angeboten' AND offered_parcel_id = :id",
            ['id' => $parcelId],
        ) > 0;
    }

    /** Eintrag auf "angeboten" setzen und die angebotene Parzelle merken. */
    public function markOffered(int $id, int $parcelId): void
    {
        $this->db->update('waitlist', ['status' => 'angeboten', 'offered_parcel_id' => $parcelId], ['id' => $id]);
    }

    /** Status setzen (wartend, angeboten, angenommen, abgelehnt, zurueckgezogen). */
    public function setStatus(int $id, string $status): void
    {
        $this->db->update('waitlist', ['status' => $status], ['id' => $id]);
    }

    /** Offene Einträge (wartend / angeboten) eines Benutzers beenden, z. B. wenn er Pächter geworden ist. */
    public function withdrawOpenEntries(int $userId, int $exceptId): void
    {
        $this->db->execute(
            "UPDATE waitlist SET status = 'zurueckgezogen'
             WHERE user_id = :user AND id <> :id AND status IN ('wartend', 'angeboten')",
            ['user' => $userId, 'id' => $exceptId],
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function format(array $row): array
    {
        $entry = [
            'id'            => (int) $row['id'],
            'user_id'       => (int) $row['user_id'],
            'name'          => trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? ''))),
            'email'         => (string) $row['email'],
            'applied_at'    => (string) $row['applied_at'],
            'pref_min_size' => $row['pref_min_size'] === null ? null : (int) $row['pref_min_size'],
            'pref_max_size' => $row['pref_max_size'] === null ? null : (int) $row['pref_max_size'],
            'wants_water'   => (bool) $row['wants_water'],
            'wants_power'   => (bool) $row['wants_power'],
            'wants_hut'     => (bool) $row['wants_hut'],
            'status'        => (string) $row['status'],
            'offered_parcel' => null,
        ];

        if ($row['offered_parcel_id'] !== null) {
            $entry['offered_parcel'] = [
                'id'        => (int) $row['offered_parcel_id'],
                'number'    => (string) $row['offered_parcel_number'],
                'size_m2'   => (int) $row['offered_parcel_size'],
                'has_water' => (bool) $row['offered_has_water'],
                'has_power' => (bool) $row['offered_has_power'],
                'has_hut'   => (bool) $row['offered_has_hut'],
            ];
        }

        return $entry;
    }
}
