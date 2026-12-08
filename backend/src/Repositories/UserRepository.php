<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/**
 * Datenbankzugriff auf die Tabellen "users" (Login, Rolle) und "users_data" (persönliche Daten).
 * Alle Werte werden als Parameter gebunden (Prepared Statements), nie in den SQL-Text eingesetzt.
 */
final class UserRepository
{
    /** Alle Rollen (gleiche Werte wie die ENUM-Spalte users.role) */
    public const ROLES = ['bewerber', 'paechter', 'vorstand'];

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Für den Login: enthält als einzige Abfrage den Passwort-Hash.
     *
     * @return array<string, mixed>|null
     */
    public function findForLogin(string $email): ?array
    {
        return $this->db->first(
            'SELECT id, email, password_hash, role, blocked_at FROM users WHERE email = :email',
            ['email' => $email],
        );
    }

    /**
     * Benutzer mit persönlichen Daten, ohne Passwort-Hash.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->db->first(
            'SELECT u.id, u.email, u.role, u.blocked_at, u.rules_accepted_at, u.created_at,
                    d.first_name, d.last_name, d.phone, d.street, d.city, d.zip
             FROM users u
             LEFT JOIN users_data d ON d.user_id = u.id
             WHERE u.id = :id',
            ['id' => $id],
        );
    }

    /** Gibt es schon ein Konto mit dieser E-Mail-Adresse? */
    public function emailExists(string $email): bool
    {
        return $this->db->scalar('SELECT COUNT(*) FROM users WHERE email = :email', ['email' => $email]) > 0;
    }

    /** @return int ID des neuen Benutzers */
    public function create(string $email, string $passwordHash, string $role = 'bewerber'): int
    {
        $this->db->execute(
            'INSERT INTO users (email, password_hash, role) VALUES (:email, :password_hash, :role)',
            ['email' => $email, 'password_hash' => $passwordHash, 'role' => $role],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $profile first_name, last_name, phone, street, city, zip */
    public function createProfile(int $userId, array $profile): void
    {
        $this->db->execute(
            'INSERT INTO users_data (user_id, first_name, last_name, phone, street, city, zip)
             VALUES (:user_id, :first_name, :last_name, :phone, :street, :city, :zip)',
            [
                'user_id'    => $userId,
                'first_name' => $profile['first_name'],
                'last_name'  => $profile['last_name'],
                'phone'      => $profile['phone'] ?? null,
                'street'     => $profile['street'] ?? null,
                'city'       => $profile['city'] ?? null,
                'zip'        => $profile['zip'] ?? null,
            ],
        );
    }

    /**
     * Ändert die persönlichen Daten (users_data). Legt die Zeile an, falls sie fehlt (z. B. bei Konten aus dem Seed).
     *
     * @param array<string, mixed> $profile first_name, last_name, phone, street, city, zip
     */
    public function saveProfile(int $userId, array $profile): void
    {
        $this->db->upsert('users_data', [
            'user_id'    => $userId,
            'first_name' => $profile['first_name'],
            'last_name'  => $profile['last_name'],
            'phone'      => $profile['phone'] ?? null,
            'street'     => $profile['street'] ?? null,
            'city'       => $profile['city'] ?? null,
            'zip'        => $profile['zip'] ?? null,
        ], ['user_id']);
    }

    /** Nur für die Passwortänderung: der aktuelle Hash eines Benutzers. */
    public function findPasswordHash(int $id): ?string
    {
        $hash = $this->db->scalar('SELECT password_hash FROM users WHERE id = :id', ['id' => $id]);

        return is_string($hash) ? $hash : null;
    }

    /** Macht aus einem Bewerber einen Pächter. Vorstand und bestehende Pächter bleiben unverändert. */
    public function promoteToPaechter(int $id): void
    {
        $this->db->execute("UPDATE users SET role = 'paechter' WHERE id = :id AND role = 'bewerber'", ['id' => $id]);
    }

    /** Neuen bcrypt-Hash speichern (Passwortwechsel oder Rehash beim Login). */
    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->db->execute(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id',
            ['password_hash' => $passwordHash, 'id' => $id],
        );
    }


    /**
     * Alle Mitglieder für die Verwaltung (ohne Passwort-Hash).
     *
     * @param array{search?: string, role?: string, blocked?: bool|null} $filter
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(array $filter = []): array
    {
        $where = [];
        $params = [];

        $search = trim((string) ($filter['search'] ?? ''));
        if ($search !== '') {
            // LIKE-Zeichen im Suchtext selbst neutralisieren ("!" als Escape-Zeichen: gleich in MySQL und SQLite);
            // jeder Platzhalter nur einmal (echte Prepared Statements)
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $where[] = "(u.email LIKE :s1 ESCAPE '!' OR d.first_name LIKE :s2 ESCAPE '!' OR d.last_name LIKE :s3 ESCAPE '!')";
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
        }

        if (($filter['role'] ?? '') !== '') {
            $where[] = 'u.role = :role';
            $params['role'] = $filter['role'];
        }

        if (($filter['blocked'] ?? null) !== null) {
            $where[] = $filter['blocked'] ? 'u.blocked_at IS NOT NULL' : 'u.blocked_at IS NULL';
        }

        return $this->db->select(
            'SELECT u.id, u.email, u.role, u.blocked_at, u.created_at, d.first_name, d.last_name, d.phone
             FROM users u LEFT JOIN users_data d ON d.user_id = u.id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY d.last_name, d.first_name, u.id',
            $params,
        );
    }

    /** @return array<string, mixed>|null id, email, role, blocked_at, first_name, last_name */
    public function findForAdmin(int $id): ?array
    {
        return $this->db->first(
            'SELECT u.id, u.email, u.role, u.blocked_at, u.created_at, d.first_name, d.last_name, d.phone
             FROM users u LEFT JOIN users_data d ON d.user_id = u.id WHERE u.id = :id',
            ['id' => $id],
        );
    }

    /** Rolle setzen (Prüfung, ob der Wechsel erlaubt ist, macht der Controller). */
    public function setRole(int $id, string $role): void
    {
        $this->db->execute('UPDATE users SET role = :role WHERE id = :id', ['role' => $role, 'id' => $id]);
    }

    /** Gartenordnung als bestätigt markieren; ein vorhandener Zeitpunkt bleibt erhalten. */
    public function acceptRules(int $id): void
    {
        $this->db->execute(
            'UPDATE users SET rules_accepted_at = CURRENT_TIMESTAMP WHERE id = :id AND rules_accepted_at IS NULL',
            ['id' => $id],
        );
    }

    /** Sperrt (Zeitstempel) oder entsperrt (null). */
    public function setBlockedAt(int $id, ?string $blockedAt): void
    {
        $this->db->execute('UPDATE users SET blocked_at = :b WHERE id = :id', ['b' => $blockedAt, 'id' => $id]);
    }

    /** Hat der Benutzer heute einen laufenden Pachtvertrag (ohne Ende oder Ende heute/später)? */
    public function hasActiveLease(int $userId, string $today): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM leases WHERE user_id = :uid AND (end_date IS NULL OR end_date >= :today)',
            ['uid' => $userId, 'today' => $today],
        ) > 0;
    }
}
