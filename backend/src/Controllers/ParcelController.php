<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Http\HttpException;
use App\Http\Request;
use App\Repositories\ParcelRepository;

/**
 * Parzellen lesen (GET /api/parcels, GET /api/parcels/{id}). Beide Routen sind öffentlich (Karte).
 * Was zurückkommt, hängt von der Rolle in der Session ab, nicht von Parametern der Anfrage:
 *
 *   Gast                   Basisfelder
 *   angemeldet             Basisfelder + is_mine (eigene Parzelle)
 *   ?full=true + vorstand  zusätzlich tenant (Liste) bzw. current_lease und history (Detail)
 *   ?full=true + Gast      401, + bewerber/paechter 403
 */
final class ParcelController
{
    public function __construct(
        private readonly ParcelRepository $parcels,
        private readonly Auth $auth,
    ) {
    }

    /**
     * GET /api/parcels?status=frei&full=true
     *
     * @return list<array<string, mixed>>
     */
    public function index(Request $request): array
    {
        $status = $request->query['status'] ?? null;

        if ($status !== null && (!is_string($status) || !in_array($status, ParcelRepository::STATUSES, true))) {
            throw HttpException::validation(['status' => 'Erlaubt: ' . implode(', ', ParcelRepository::STATUSES)]);
        }

        $user = $this->auth->user();
        $full = $this->wantsFull($request, $user);

        $parcels = $this->parcels->all($status);
        $tenants = $user !== null ? $this->parcels->currentTenants(date('Y-m-d')) : [];

        return array_map(function (array $parcel) use ($user, $full, $tenants): array {
            $tenant = $tenants[$parcel['id']] ?? null;

            if ($user !== null) {
                $parcel['is_mine'] = $tenant !== null && $tenant['user_id'] === $user['id'];
            }

            if ($full) {
                $parcel['tenant'] = $tenant;
            }

            return $parcel;
        }, $parcels);
    }

    /**
     * GET /api/parcels/{id}?full=true
     *
     * @return array<string, mixed>
     */
    public function show(Request $request): array
    {
        $user = $this->auth->user();
        $full = $this->wantsFull($request, $user);

        $parcel = $this->parcels->find((int) $request->param('id'))
            ?? throw HttpException::notFound('Parzelle nicht gefunden');

        if ($user !== null) {
            $tenant = $this->parcels->currentTenants(date('Y-m-d'))[$parcel['id']] ?? null;
            $parcel['is_mine'] = $tenant !== null && $tenant['user_id'] === $user['id'];
        }

        if ($full) {
            $leases = $this->parcels->leasesOf($parcel['id']);
            $today = date('Y-m-d');

            $isCurrent = static fn (array $lease): bool => $lease['start_date'] <= $today
                && ($lease['end_date'] === null || $lease['end_date'] >= $today);

            $parcel['current_lease'] = null;
            $parcel['history'] = [];

            foreach ($leases as $lease) {
                if ($parcel['current_lease'] === null && $isCurrent($lease)) {
                    $parcel['current_lease'] = $lease;
                } else {
                    $parcel['history'][] = $lease;
                }
            }
        }

        return $parcel;
    }

    /**
     * Prüft ?full=true serverseitig gegen die Rolle: der Parameter allein gibt keine Rechte.
     *
     * @param array<string, mixed>|null $user
     * @throws HttpException 401 für Gäste, 403 für alle außer dem Vorstand
     */
    private function wantsFull(Request $request, ?array $user): bool
    {
        if (($request->query['full'] ?? '') !== 'true') {
            return false;
        }

        if ($user === null) {
            throw HttpException::unauthorized();
        }

        if ($user['role'] !== 'vorstand') {
            throw HttpException::forbidden();
        }

        return true;
    }
}
