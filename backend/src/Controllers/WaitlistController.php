<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Http\HttpException;
use App\Http\Request;
use App\Repositories\WaitlistRepository;
use App\Services\WaitlistService;
use App\Support\Validator;

/**
 * Warteliste und Parzellenangebote.
 *   Vorstand:  GET /api/waitlist, POST /api/waitlist/{id}/offer
 *   Bewerber:  GET /api/waitlist/my, POST /api/waitlist/{id}/accept, POST /api/waitlist/{id}/decline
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
