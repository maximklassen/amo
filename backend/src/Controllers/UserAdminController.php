<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Repositories\UserRepository;
use App\Support\Logger;
use App\Support\Validator;

/**
 * Mitgliederverwaltung (nur Vorstand): Liste, Rolle ändern, Konto sperren und entsperren.
 * Der Vorstand kann sich nicht selbst herabstufen oder sperren, so bleibt immer mindestens ein Vorstand handlungsfähig.
 */
final class UserAdminController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Validator $validator,
        private readonly Connection $db,
        private readonly Logger $logger,
    ) {
    }

    /**
     * GET /api/admin/users?search=&role=&blocked=true|false
     *
     * @return list<array<string, mixed>>
     */
    public function index(Request $request): array
    {
        $filter = $this->validator->validated($request->all(), [
            'search'  => ['string', 'max:100'],
            'role'    => ['string', 'in:' . implode(',', UserRepository::ROLES)],
            'blocked' => ['string', 'in:true,false'],
        ]);

        $blocked = isset($filter['blocked']) && $filter['blocked'] !== '' ? $filter['blocked'] === 'true' : null;

        return array_map(
            fn (array $row): array => $this->present($row),
            $this->users->listForAdmin([
                'search'  => $filter['search'] ?? '',
                'role'    => $filter['role'] ?? '',
                'blocked' => $blocked,
            ]),
        );
    }

    /**
     * PUT /api/admin/users/{id}/role  { "role": "bewerber|paechter|vorstand" }
     *
     * @return array<string, mixed>
     */
    public function changeRole(Request $request): array
    {
        $data = $this->validator->validated($request->body(), [
            'role' => ['required', 'string', 'in:' . implode(',', UserRepository::ROLES)],
        ]);

        return $this->db->transaction(function () use ($request, $data): array {
            $target = $this->target($request);

            if ((int) $target['id'] === $this->actorId($request)) {
                throw HttpException::conflict('self', 'Du kannst deine eigene Rolle nicht ändern.');
            }

            // Ein Pächter mit laufendem Pachtvertrag wird erst nach Beendigung des Vertrags zum Bewerber
            if ($data['role'] === 'bewerber' && $target['role'] === 'paechter'
                && $this->users->hasActiveLease((int) $target['id'], date('Y-m-d'))) {
                throw HttpException::conflict('has_lease', 'Dieses Mitglied hat einen laufenden Pachtvertrag.');
            }

            $this->users->setRole((int) $target['id'], $data['role']);
            $this->logger->warning('Rolle geändert', [
                'event' => 'role_changed', 'user_id' => (int) $target['id'],
                'from' => $target['role'], 'to' => $data['role'], 'by' => $this->actorId($request),
            ]);

            return $this->present($this->users->findForAdmin((int) $target['id']) ?? $target);
        });
    }

    /**
     * POST /api/admin/users/{id}/block
     *
     * @return array<string, mixed>
     */
    public function block(Request $request): array
    {
        return $this->setBlocked($request, true);
    }

    /**
     * POST /api/admin/users/{id}/unblock
     *
     * @return array<string, mixed>
     */
    public function unblock(Request $request): array
    {
        return $this->setBlocked($request, false);
    }

    /** @return array<string, mixed> */
    private function setBlocked(Request $request, bool $blocked): array
    {
        $target = $this->target($request);

        if ($blocked && (int) $target['id'] === $this->actorId($request)) {
            throw HttpException::conflict('self', 'Du kannst dein eigenes Konto nicht sperren.');
        }

        $this->users->setBlockedAt((int) $target['id'], $blocked ? date('Y-m-d H:i:s') : null);
        $this->logger->warning($blocked ? 'Konto gesperrt' : 'Konto entsperrt', [
            'event' => $blocked ? 'user_blocked' : 'user_unblocked',
            'user_id' => (int) $target['id'], 'by' => $this->actorId($request),
        ]);

        return $this->present($this->users->findForAdmin((int) $target['id']) ?? $target);
    }

    /** @return array<string, mixed> */
    private function target(Request $request): array
    {
        return $this->users->findForAdmin((int) $request->param('id'))
            ?? throw HttpException::notFound('Mitglied nicht gefunden');
    }

    private function actorId(Request $request): int
    {
        return (int) $request->attribute('user')['id'];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'email'      => (string) $row['email'],
            'role'       => (string) $row['role'],
            'first_name' => $row['first_name'] ?? null,
            'last_name'  => $row['last_name'] ?? null,
            'phone'      => $row['phone'] ?? null,
            'blocked'    => $row['blocked_at'] !== null,
            'blocked_at' => $row['blocked_at'],
            'created_at' => (string) $row['created_at'],
        ];
    }
}
