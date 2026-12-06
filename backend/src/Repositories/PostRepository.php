<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/**
 * Datenbankzugriffe für die Pinnwand-Beiträge (posts).
 */
final class PostRepository
{
    public const CATEGORIES = ['tausch', 'verschenken', 'suche', 'sonstiges'];

    public function __construct(
        private readonly Connection $db,
    ) {
    }

    /**
     * Alle sichtbaren Beiträge, optional nach Kategorie gefiltert.
     *
     * @return list<array<string, mixed>>
     */
    public function all(?string $category): array
    {
        $sql = '
            SELECT
                p.id,
                p.title,
                p.body,
                p.category,
                p.created_at,
                u.id        AS author_id,
                ud.first_name,
                ud.last_name
            FROM posts p
            JOIN users      u  ON u.id       = p.user_id
            JOIN users_data ud ON ud.user_id = u.id
            WHERE p.is_visible = TRUE
        ';

        $params = [];

        if ($category !== null) {
            $sql     .= ' AND p.category = :category';
            $params['category'] = $category;
        }

        $sql .= ' ORDER BY p.created_at DESC';

        $rows = $this->db->select($sql, $params);

        return array_map(static function (array $row): array {
            $row['author'] = [
                'id'         => $row['author_id'],
                'first_name' => $row['first_name'],
                'last_name'  => $row['last_name'],
            ];
            unset($row['author_id'], $row['first_name'], $row['last_name']);
            return $row;
        }, $rows);
    }

    /**
     * Einen einzelnen sichtbaren Beitrag laden.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db->first('
            SELECT
                p.id,
                p.title,
                p.body,
                p.category,
                p.created_at,
                u.id        AS author_id,
                ud.first_name,
                ud.last_name
            FROM posts p
            JOIN users      u  ON u.id       = p.user_id
            JOIN users_data ud ON ud.user_id = u.id
            WHERE p.id = :id AND p.is_visible = TRUE
        ', ['id' => $id]);

        if ($row === null) {
            return null;
        }

        $row['author'] = [
            'id'         => $row['author_id'],
            'first_name' => $row['first_name'],
            'last_name'  => $row['last_name'],
        ];
        unset($row['author_id'], $row['first_name'], $row['last_name']);

        return $row;
    }

    /**
     * Neuen Beitrag erstellen.
     *
     * @return array<string, mixed>
     */
    public function create(int $userId, string $title, string $body, string $category): array
    {
        $id = $this->db->insert('posts', [
            'user_id'  => $userId,
            'title'    => $title,
            'body'     => $body,
            'category' => $category,
        ]);

        return $this->find((int) $id);
    }

    /**
     * Beitrag löschen.
     */
    public function delete(int $id): void
    {
        $this->db->delete('posts', ['id' => $id]);
    }

    /**
 * Beitrag aktualisieren.
 *
 * @return array<string, mixed>
 */
public function update(int $id, string $title, string $body, string $category): array
{
    $this->db->update('posts', [
        'title'    => $title,
        'body'     => $body,
        'category' => $category,
    ], ['id' => $id]);

    return $this->find($id);
}
}