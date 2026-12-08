<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\PostRepository;
use App\Support\Logger;
use App\Support\Validator;

/**
 * Schwarzes Brett (Pinnwand) — Beiträge lesen, erstellen, bearbeiten und löschen.
 *
 * Alle Routen: Pächter und Vorstand (PaechterMiddleware).
 * GET    /api/posts?category=verschenken  → Liste aller sichtbaren Beiträge
 * GET    /api/posts/{id}                  → Einzelnen Beitrag lesen
 * POST   /api/posts                       → Neuen Beitrag erstellen
 * PUT    /api/posts/{id}                  → Beitrag bearbeiten (Autor oder Vorstand)
 * DELETE /api/posts/{id}                  → Beitrag löschen (Autor oder Vorstand)
 *
 * Moderation: Der Vorstand darf jeden Beitrag löschen. Löscht er einen fremden Beitrag, bekommt der
 * Autor eine Benachrichtigung (optional mit Begründung), und der Vorgang wird im Log festgehalten.
 */
final class PostController
{
    /** Höchstlänge des Beitragstexts (Zeichen) */
    public const BODY_MAX_LENGTH = 5000;

    /** Höchstlänge der optionalen Begründung beim Löschen durch den Vorstand */
    private const REASON_MAX_LENGTH = 500;

    public function __construct(
        private readonly PostRepository $posts,
        private readonly Auth $auth,
        private readonly Validator $validator,
        private readonly Logger $logger,
    ) {
    }

    /**
     * GET /api/posts?category=verschenken
     *
     * @return list<array<string, mixed>>
     */
    public function index(Request $request): array
    {
        $category = $request->query['category'] ?? null;

        if ($category !== null && (!is_string($category) || !in_array($category, PostRepository::CATEGORIES, true))) {
            throw HttpException::validation([
                'category' => 'Erlaubt: ' . implode(', ', PostRepository::CATEGORIES),
            ]);
        }

        return $this->posts->all($category ?: null);
    }

    /**
     * GET /api/posts/{id}
     *
     * @return array<string, mixed>
     */
    public function show(Request $request): array
    {
        return $this->findOrFail((int) $request->param('id'));
    }

    /**
     * POST /api/posts
     * Body: { "title": "…", "body": "…", "category": "verschenken" }
     */
    public function store(Request $request): Response
    {
        $user = $this->currentUser();

        // Bewerber dürfen keine Beiträge erstellen (zusätzlich zur PaechterMiddleware der Route)
        if ($user['role'] === 'bewerber') {
            throw HttpException::forbidden();
        }

        $data = $this->validator->validated($request->body(), self::postRules());

        $post = $this->posts->create(
            userId:   $user['id'],
            title:    (string) $data['title'],
            body:     (string) $data['body'],
            category: (string) $data['category'],
        );

        return Response::success($post, 201, 'Beitrag erstellt');
    }

    /**
     * PUT /api/posts/{id}
     * Body wie bei POST. Erlaubt für den Autor und den Vorstand.
     *
     * @return array<string, mixed> der aktualisierte Beitrag
     */
    public function update(Request $request): array
    {
        $user = $this->currentUser();
        $post = $this->findOrFail((int) $request->param('id'));

        $this->assertCanModify($post, $user);

        $data = $this->validator->validated($request->body(), self::postRules());

        return $this->posts->update(
            id:       (int) $post['id'],
            title:    (string) $data['title'],
            body:     (string) $data['body'],
            category: (string) $data['category'],
        );
    }

    /**
     * DELETE /api/posts/{id}
     * Optionaler Body (nur relevant, wenn der Vorstand einen fremden Beitrag löscht): { "reason": "…" }
     *
     * @return array{ok: true, moderated: bool} moderated = vom Vorstand entfernter fremder Beitrag
     */
    public function destroy(Request $request): array
    {
        $user = $this->currentUser();
        $post = $this->findOrFail((int) $request->param('id'));

        $this->assertCanModify($post, $user);

        $authorId  = (int) $post['author']['id'];
        $moderated = $authorId !== $user['id'];

        if (!$moderated) {
            $this->posts->delete((int) $post['id']);

            return ['ok' => true, 'moderated' => false];
        }

        // Ab hier: der Vorstand entfernt den Beitrag eines anderen Mitglieds
        $data = $this->validator->validated($request->body(), [
            'reason' => ['string', 'max:' . self::REASON_MAX_LENGTH],
        ]);
        $reason = $data['reason'] === null ? null : (string) $data['reason'];

        $this->posts->deleteAndNotifyAuthor($post, $reason);

        $this->logger->info('Pinnwand-Beitrag durch Vorstand entfernt', [
            'post_id'      => (int) $post['id'],
            'author_id'    => $authorId,
            'moderator_id' => $user['id'],
        ]);

        return ['ok' => true, 'moderated' => true];
    }

    /**
     * Angemeldeter Benutzer (die Route ist durch AuthMiddleware geschützt; die Prüfung hier ist eine Absicherung).
     *
     * @return array<string, mixed>
     */
    private function currentUser(): array
    {
        return $this->auth->user() ?? throw HttpException::unauthorized();
    }

    /** @return array<string, mixed> */
    private function findOrFail(int $id): array
    {
        return $this->posts->find($id) ?? throw HttpException::notFound('Beitrag nicht gefunden');
    }

    /**
     * Nur der Autor oder der Vorstand darf einen Beitrag ändern oder löschen (sonst 403).
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $user
     */
    private function assertCanModify(array $post, array $user): void
    {
        $isAuthor = (int) $post['author']['id'] === (int) $user['id'];

        if (!$isAuthor && $user['role'] !== 'vorstand') {
            throw HttpException::forbidden();
        }
    }

    /** @return array<string, list<string>> Regeln für Erstellen und Bearbeiten */
    private static function postRules(): array
    {
        return [
            'title'    => ['required', 'string', 'max:150'],
            // Obergrenze gegen sehr große Anfragen (Speicher, Darstellung); TEXT fasst 65 535 Bytes
            'body'     => ['required', 'string', 'max:' . self::BODY_MAX_LENGTH],
            'category' => ['required', 'string', 'in:' . implode(',', PostRepository::CATEGORIES)],
        ];
    }
}
