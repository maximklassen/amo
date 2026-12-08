<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\ParcelRepository;
use App\Repositories\SettingsRepository;
use App\Support\Validator;

/**
 * Pflichtstunden im laufenden Jahr: Soll aus settings (arbeit.pflichtstunden), Ist aus work_hours.
 * Pächter sehen ihre eigenen, der Vorstand trägt sie für den Pächter einer Parzelle ein.
 */
final class WorkHoursController
{
    public function __construct(
        private readonly Connection $db,
        private readonly SettingsRepository $settings,
        private readonly ParcelRepository $parcels,
        private readonly Validator $validator,
    ) {
    }

    /** GET /api/mein-garten/arbeitsstunden */
    public function mine(Request $request): Response
    {
        return Response::success($this->summary($request->attribute('user')['id']));
    }

    /** GET /api/parcels/{id}/arbeitsstunden (Vorstand) */
    public function forParcel(Request $request): Response
    {
        return Response::success($this->summary($this->tenantId($request)));
    }

    /** PUT /api/parcels/{id}/arbeitsstunden  { "hours": 4.5 } (Vorstand) – setzt die Summe, addiert nicht */
    public function setForParcel(Request $request): Response
    {
        $userId = $this->tenantId($request);
        $data = $this->validator->validated($request->body(), [
            'hours' => ['required', 'min_value:0', 'max_value:999'],
        ]);

        $this->db->upsert(
            'work_hours',
            ['user_id' => $userId, 'year' => (int) date('Y'), 'hours' => round((float) $data['hours'], 2)],
            ['user_id', 'year'],
        );

        return Response::success($this->summary($userId));
    }

    /** @return array{year: int, hours: float, required: float} Ist- und Soll-Stunden im laufenden Jahr */
    private function summary(int $userId): array
    {
        $hours = $this->db->scalar(
            'SELECT `hours` FROM work_hours WHERE `user_id` = :uid AND `year` = :year',
            ['uid' => $userId, 'year' => (int) date('Y')],
        );

        return [
            'year' => (int) date('Y'),
            'hours' => (float) ($hours ?? 0),
            'required' => $this->settings->getFloat('arbeit.pflichtstunden', 0),
        ];
    }

    /** Aktueller Pächter der Parzelle; ohne Pächter gibt es niemanden, dem Stunden gehören */
    private function tenantId(Request $request): int
    {
        $tenant = $this->parcels->currentTenants(date('Y-m-d'))[(int) $request->param('id')] ?? null;
        if ($tenant === null) {
            throw HttpException::notFound('Die Parzelle hat keinen Pächter');
        }

        return $tenant['user_id'];
    }
}
