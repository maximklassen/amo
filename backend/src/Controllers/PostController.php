<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\PostRepository;
use App\Support\Validator;

/**
 * Schwarzes Brett — Beiträge lesen und erstellen.
 *
 * GET  /api/posts?category=verschenken  → Liste aller sichtbaren Beiträge
 * POST /api/posts                       → Neuen Beitrag erstellen (nur angemeldet)
 * GET  /api/posts/{id}                  → Einzelnen Beitrag lesen
 * DELETE /api/posts/{id}                → Beitrag löschen (eigener oder Vorstand)
 */
final class PostController
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly Auth $auth,
        private readonly Validator $validator,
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
        $id = (int) $request->param('id');

        return $this->posts->find($id)
            ?? throw HttpException::notFound('Beitrag nicht gefunden');
    }

    /**
     * POST /api/posts
     *
     * @return Response 201 Created
     */
    public function store(Request $request): Response
    {
        $user = $this->auth->user()
            ?? throw HttpException::unauthorized();

        // Bewerber dürfen keine Beiträge erstellen
        if ($user['role'] === 'bewerber') {
            throw HttpException::forbidden();
        }

        $data = $this->validator->validated($request->body(), [
            'title'    => ['required', 'string', 'max:150'],
            'body'     => ['required', 'string'],
            'category' => ['required', 'string', 'in:' . implode(',', PostRepository::CATEGORIES)],
        ]);

        $post = $this->posts->create(
            userId:   $user['id'],
            title:    (string) $data['title'],
            body:     (string) $data['body'],
            category: (string) $data['category'],
        );

        return Response::success($post, 201, 'Beitrag erstellt');
    }

    /**
     * DELETE /api/posts/{id}
     * Eigene Beiträge darf jeder löschen; Vorstand darf alle löschen.
     */
    public function destroy(Request $request): array
    {
        $user = $this->auth->user()
            ?? throw HttpException::unauthorized();

        $id   = (int) $request->param('id');
        $post = $this->posts->find($id)
            ?? throw HttpException::notFound('Beitrag nicht gefunden');

        // Nur eigene Beiträge oder Vorstand
        if ($post['author']['id'] !== $user['id'] && $user['role'] !== 'vorstand') {
            throw HttpException::forbidden();
        }

        $this->posts->delete($id);

        return ['ok' => true];
    }

    /**
 * PUT /api/posts/{id}
 */
public function update(Request $request): array
{
    $user = $this->auth->user()
        ?? throw HttpException::unauthorized();

    $id   = (int) $request->param('id');
    $post = $this->posts->find($id)
        ?? throw HttpException::notFound('Beitrag nicht gefunden');

    if ($post['author']['id'] !== $user['id'] && $user['role'] !== 'vorstand') {
        throw HttpException::forbidden();
    }

    $data = $this->validator->validated($request->body(), [
        'title'    => ['required', 'string', 'max:150'],
        'body'     => ['required', 'string'],
        'category' => ['required', 'string', 'in:' . implode(',', PostRepository::CATEGORIES)],
    ]);

    return $this->posts->update(
        id:       $id,
        title:    (string) $data['title'],
        body:     (string) $data['body'],
        category: (string) $data['category'],
    );
}
}