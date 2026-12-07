<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Connection;

/**
 * Datenbankzugriffe für die Pinnwand-Beiträge (Tabelle posts).
 *
 * Beiträge werden immer mit Autor geliefert:
 *   { id, title, body, category, created_at, author: { id, first_name, last_name } }
 */
final class PostRepository
{
    /** Erlaubte Kategorien (gleiche Werte wie die ENUM-Spalte posts.category) */
    public const CATEGORIES = ['tausch', 'verschenken', 'suche', 'sonstiges'];

    /** Gemeinsamer SELECT-Teil für Liste und Einzelansicht (nur sichtbare Beiträge) */
    private const SELECT = '
        SELECT
            p.id,
            p.title,
            p.body,
            p.category,
            p.created_at,
            u.id AS author_id,
            ud.first_name,
            ud.last_name
        FROM posts p
        JOIN users      u  ON u.id       = p.user_id
        JOIN users_data ud ON ud.user_id = u.id
        WHERE p.is_visible = TRUE
    ';

    public function __construct(
        private readonly Connection $db,
    ) {
    }

    /**
     * Alle sichtbaren Beiträge, neueste zuerst, optional nach Kategorie gefiltert.
     *
     * @return list<array<string, mixed>>
     */
    public function all(?string $category): array
    {
        $sql = self::SELECT;
        $params = [];

        if ($category !== null) {
            $sql .= ' AND p.category = :category';
            $params['category'] = $category;
        }

        $sql .= ' ORDER BY p.created_at DESC, p.id DESC';

        return array_map(self::withAuthor(...), $this->db->select($sql, $params));
    }

    /**
     * Einen einzelnen sichtbaren Beitrag laden.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db->first(self::SELECT . ' AND p.id = :id', ['id' => $id]);

        return $row === null ? null : self::withAuthor($row);
    }

    /**
     * Neuen Beitrag erstellen.
     *
     * @return array<string, mixed> der neue Beitrag
     */
    public function create(int $userId, string $title, string $body, string $category): array
    {
        $id = $this->db->insert('posts', [
            'user_id'  => $userId,
            'title'    => $title,
            'body'     => $body,
            'category' => $category,
        ]);

        return $this->find((int) $id) ?? throw new \LogicException('Neu angelegter Beitrag nicht gefunden');
    }

    /**
     * Beitrag aktualisieren (Titel, Text, Kategorie).
     *
     * @return array<string, mixed> der aktualisierte Beitrag
     */
    public function update(int $id, string $title, string $body, string $category): array
    {
        $this->db->update('posts', [
            'title'    => $title,
            'body'     => $body,
            'category' => $category,
        ], ['id' => $id]);

        return $this->find($id) ?? throw new \LogicException('Aktualisierter Beitrag nicht gefunden');
    }

    /** Beitrag endgültig löschen. */
    public function delete(int $id): void
    {
        $this->db->delete('posts', ['id' => $id]);
    }

    /**
     * Moderation durch den Vorstand: Beitrag löschen und den Autor benachrichtigen (beides oder nichts).
     *
     * @param array<string, mixed> $post   Beitrag wie von find() geliefert
     * @param string|null          $reason optionale Begründung, erscheint im Text der Benachrichtigung
     */
    public function deleteAndNotifyAuthor(array $post, ?string $reason): void
    {
        $this->db->transaction(function () use ($post, $reason): void {
            $this->delete((int) $post['id']);

            $body = 'Dein Beitrag wurde vom Vorstand von der Pinnwand entfernt.';
            if ($reason !== null) {
                $body .= ' Begründung: ' . $reason;
            }

            $this->db->insert('notifications', [
                'user_id' => (int) $post['author']['id'],
                'type'    => 'hinweis',
                // Titel ist in der Tabelle auf 150 Zeichen begrenzt
                'title'   => mb_substr('Beitrag entfernt: ' . $post['title'], 0, 150),
                'body'    => $body,
                'link'    => '/schwarzes-brett',
            ]);
        });
    }

    /**
     * Fasst die Autorspalten zu einem Objekt "author" zusammen.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function withAuthor(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['author'] = [
            'id'         => (int) $row['author_id'],
            'first_name' => $row['first_name'],
            'last_name'  => $row['last_name'],
        ];
        unset($row['author_id'], $row['first_name'], $row['last_name']);

        return $row;
    }
}
