<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Services\BillingService;
use App\Support\Logger;
use App\Support\Validator;

/**
 * Abrechnung (nur Vorstand): Vorschau für alle Parzellen oder eine einzelne und Rechnungen erstellen.
 * Optional parcel_id beschränkt beides auf eine Parzelle (Rechnung aus der Parzellenansicht).
 */
final class BillingController
{
    private const RULES = [
        'year'      => ['int', 'min_value:2000', 'max_value:2100'],
        'parcel_id' => ['int', 'min_value:1'],
    ];

    public function __construct(
        private readonly BillingService $billing,
        private readonly Validator $validator,
        private readonly Logger $logger,
    ) {
    }

    /**
     * GET /api/admin/billing?year=2026&parcel_id=3
     *
     * @return array<string, mixed>
     */
    public function preview(Request $request): array
    {
        [$year, $parcelId] = $this->input($request->all());

        return $this->billing->preview($year, date('Y-m-d'), $parcelId);
    }

    /** POST /api/admin/billing  { "year": 2026, "parcel_id": 3 (optional) } → 201 */
    public function create(Request $request): Response
    {
        [$year, $parcelId] = $this->input($request->body());
        $result = $this->billing->create($year, date('Y-m-d'), $parcelId);

        $this->logger->warning('Abrechnung erstellt', [
            'event' => 'billing_created', 'year' => $year, 'parcel_id' => $parcelId,
            'count' => count($result['created']), 'total' => $result['total'], 'by' => (int) $request->attribute('user')['id'],
        ]);

        return Response::success($result, 201);
    }

    /**
     * Prüft year und parcel_id aus Query (Vorschau) oder Body (Erstellen).
     *
     * @param array<string, mixed> $data
     * @return array{0: int, 1: int|null} Jahr (Standard: aktuelles Jahr) und optionale Parzelle
     * @throws HttpException 400 bei ungültigen Werten oder einem zukünftigen Jahr
     */
    private function input(array $data): array
    {
        $clean = $this->validator->validated($data, self::RULES);
        $year = ($clean['year'] ?? '') !== '' ? (int) $clean['year'] : (int) date('Y');

        if ($year > (int) date('Y')) {
            throw HttpException::validation(['year' => 'Für ein zukünftiges Jahr kann nicht abgerechnet werden.']);
        }

        return [$year, ($clean['parcel_id'] ?? '') !== '' ? (int) $clean['parcel_id'] : null];
    }
}
