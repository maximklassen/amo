<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\WaitlistRepository;
use App\Services\WaitlistService;
use App\Support\Validator;

/**
 * Warteliste und Parzellenangebote.
 *   Vorstand:  GET /api/waitlist, POST /api/waitlist/{id}/offer
 *   Bewerber:  POST /api/waitlist (bewerben), POST /api/waitlist/{id}/withdraw, GET /api/waitlist/my, POST /api/waitlist/{id}/accept, POST /api/waitlist/{id}/decline
 * Die Rollenprüfung für den Vorstand liegt in den Routen (VorstandMiddleware); ob ein Eintrag dem
 * angemeldeten Benutzer gehört, prüft der Service.
 */
final class WaitlistController
{
    public function __construct(
        private readonly WaitlistService $service,
        private readonly WaitlistRepository $waitlist,
        private readonly Validator $validator,
        private readonly Auth $auth,
    ) {
    }

    /**
     * POST /api/waitlist – Bewerbung mit Wünschen. Alle Felder sind optional.
     * { "pref_min_size": 250, "pref_max_size": 400, "wants_water": true, "wants_power": false, "wants_hut": false }
     *
     */
    public function apply(Request $request): Response
    {
        $data = $this->validator->validated($request->body(), [
            'pref_min_size' => ['int', 'min_value:1', 'max_value:10000'],
            'pref_max_size' => ['int', 'min_value:1', 'max_value:10000'],
            'wants_water'   => ['bool'],
            'wants_power'   => ['bool'],
            'wants_hut'     => ['bool'],
        ]);

        $min = $data['pref_min_size'] === null ? null : (int) $data['pref_min_size'];
        $max = $data['pref_max_size'] === null ? null : (int) $data['pref_max_size'];

        if ($min !== null && $max !== null && $max < $min) {
            throw HttpException::validation(['pref_max_size' => 'Die maximale Größe darf nicht kleiner als die minimale sein']);
        }

        $user = $request->attribute('user');

        if (!is_array($user)) {
            throw HttpException::unauthorized();
        }

        $entry = $this->service->apply((int) $user['id'], (string) $user['role'], [
            'pref_min_size' => $min,
            'pref_max_size' => $max,
            'wants_water'   => (bool) $data['wants_water'],
            'wants_power'   => (bool) $data['wants_power'],
            'wants_hut'     => (bool) $data['wants_hut'],
        ]);

        return Response::success($entry, 201, 'Auf die Warteliste gesetzt');
    }

    /**
     * POST /api/waitlist/{id}/withdraw – Bewerbung zurückziehen
     *
     * @return array<string, mixed>
     */
    public function withdraw(Request $request): array
    {
        return $this->service->withdraw((int) $request->param('id'), $this->userId($request));
    }

    /**
     * GET /api/waitlist?status=wartend
     *
     * @return list<array<string, mixed>>
     */
    public function index(Request $request): array
    {
        $status = $request->query['status'] ?? null;

        if ($status !== null && (!is_string($status) || !in_array($status, WaitlistRepository::STATUSES, true))) {
            throw HttpException::validation(['status' => 'Erlaubt: ' . implode(', ', WaitlistRepository::STATUSES)]);
        }

        return $this->waitlist->all($status);
    }

    /**
     * GET /api/waitlist/my – der eigene (jüngste) Eintrag mit dem Angebot, oder null
     *
     * @return array<string, mixed>|null
     */
    public function my(Request $request): ?array
    {
        return $this->waitlist->latestOfUser($this->userId($request));
    }

    /**
     * POST /api/waitlist/{id}/offer  { "parcel_id": 6 }
     *
     * @return array<string, mixed>
     */
    public function offer(Request $request): array
    {
        $data = $this->validator->validated($request->body(), [
            'parcel_id' => ['required', 'int'],
        ]);

        if ((int) $data['parcel_id'] < 1) {
            throw HttpException::validation(['parcel_id' => 'Ungültige Parzelle']);
        }

        return $this->service->offer((int) $request->param('id'), (int) $data['parcel_id']);
    }

    /**
     * POST /api/waitlist/{id}/accept
     *
     * @return array<string, mixed> Vertrag, Parzelle und der Benutzer mit der neuen Rolle
     */
    public function accept(Request $request): array
    {
        $result = $this->service->accept((int) $request->param('id'), $this->userId($request));

        // Die Rolle hat sich gerade geändert: aktuellen Benutzer neu laden, das Frontend übernimmt ihn
        return $result + ['user' => $this->auth->refresh()];
    }

    /**
     * POST /api/waitlist/{id}/decline
     *
     * @return array<string, mixed>
     */
    public function decline(Request $request): array
    {
        return $this->service->decline((int) $request->param('id'), $this->userId($request));
    }

    private function userId(Request $request): int
    {
        $user = $request->attribute('user');

        return is_array($user) ? (int) $user['id'] : throw HttpException::unauthorized();
    }
}
