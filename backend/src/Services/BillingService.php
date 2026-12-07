<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Connection;
use App\Http\HttpException;
use App\Repositories\SettingsRepository;

/**
 * Jahresabrechnung: berechnet pro Parzelle mit laufendem Pachtvertrag eine Rechnung und legt sie auf Wunsch an.
 *
 * Positionen: Pacht (Größe × Tarif), Mitgliedsbeitrag, Wasser und Strom (Differenz der Zählerstände × Tarif).
 * Verbrauch im Jahr Y = letzter Stand bis 31.12.Y minus letzter Stand bis 31.12.Y-1; der neue Stand muss im Jahr Y liegen.
 * Die Tarife werden beim Anlegen in die Positionen kopiert (spätere Tarifänderungen ändern alte Rechnungen nicht).
 * Pro Parzelle und Jahr gibt es höchstens eine (nicht stornierte) Rechnung: erneutes Abrechnen ist unschädlich.
 */
final class BillingService
{
    public const PAYMENT_DAYS = 30;

    public const STATE_READY = 'bereit';
    public const STATE_BILLED = 'abgerechnet';
    public const STATE_INCOMPLETE = 'unvollstaendig';

    private const TARIFFS = [
        'pacht_pro_m2'  => 'tarif.pacht_pro_m2',
        'mitgliedsbeitrag' => 'tarif.mitgliedsbeitrag',
        'wasser_pro_m3' => 'tarif.wasser_pro_m3',
        'strom_pro_kwh' => 'tarif.strom_pro_kwh',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Berechnung ohne Schreibzugriff.
     *
     * @return array<string, mixed> year, issued_at, due_at, tariffs, parcels[], summary
     */
    public function preview(int $year, string $today, ?int $parcelId = null): array
    {
        $tariffs = $this->tariffs();
        $rows = [];

        foreach ($this->billableParcels($today, $parcelId) as $parcel) {
            $rows[] = $this->calculate($parcel, $year, $tariffs);
        }

        $this->attachExisting($rows, $year);
        $this->assignNumbers($rows, $year);

        $ready = array_filter($rows, static fn (array $r): bool => $r['state'] === self::STATE_READY);

        return [
            'year'      => $year,
            'issued_at' => $today,
            'due_at'    => date('Y-m-d', strtotime($today . ' +' . self::PAYMENT_DAYS . ' days')),
            'tariffs'   => $tariffs,
            'parcels'   => $rows,
            'summary'   => [
                'ready'      => count($ready),
                'billed'     => count(array_filter($rows, static fn (array $r): bool => $r['state'] === self::STATE_BILLED)),
                'incomplete' => count(array_filter($rows, static fn (array $r): bool => $r['state'] === self::STATE_INCOMPLETE)),
                'total'      => round(array_sum(array_column($ready, 'total')), 2),
            ],
        ];
    }

    /**
     * Legt alle Rechnungen im Zustand "bereit" in einer Transaktion an (alles oder nichts) und benachrichtigt die Pächter.
     *
     * @return array<string, mixed> year, created[] (parcel_number, tenant_name, number, total), total, skipped
     */
    public function create(int $year, string $today, ?int $parcelId = null): array
    {
        return $this->db->transaction(function () use ($year, $today, $parcelId): array {
            // Gleichzeitige Abrechnungen hintereinander ausführen, damit keine Rechnung doppelt entsteht
            if ($this->db->driver() === 'mysql') {
                $this->db->select('SELECT id FROM parcels ORDER BY id FOR UPDATE');
            }

            // Erst nach der Sperre rechnen, damit der Stand aktuell ist
            $preview = $this->preview($year, $today, $parcelId);
            $created = [];

            foreach ($preview['parcels'] as $row) {
                if ($row['state'] !== self::STATE_READY) {
                    continue;
                }

                $invoiceId = (int) $this->db->insert('invoices', [
                    'number'    => $row['invoice_number'],
                    'user_id'   => $row['tenant_id'],
                    'parcel_id' => $row['parcel_id'],
                    'year'      => $year,
                    'issued_at' => $preview['issued_at'],
                    'due_at'    => $preview['due_at'],
                    'status'    => 'offen',
                ]);

                foreach ($row['items'] as $item) {
                    $this->db->insert('invoice_items', [
                        'invoice_id'  => $invoiceId,
                        'description' => $item['description'],
                        'quantity'    => $item['quantity'],
                        'unit'        => $item['unit'],
                        'unit_price'  => $item['unit_price'],
                        'amount'      => $item['amount'],
                    ]);
                }

                $this->db->insert('notifications', [
                    'user_id' => $row['tenant_id'],
                    'type'    => 'zahlung',
                    'title'   => 'Neue Rechnung ' . $row['invoice_number'],
                    'body'    => sprintf(
                        'Betrag: %s €, fällig am %s.',
                        number_format($row['total'], 2, ',', '.'),
                        date('d.m.Y', strtotime($preview['due_at'])),
                    ),
                    'link'    => '/mein-garten/rechnungen',
                ]);

                $created[] = [
                    'parcel_number' => $row['parcel_number'],
                    'tenant_name'   => $row['tenant_name'],
                    'number'        => $row['invoice_number'],
                    'total'         => $row['total'],
                ];
            }

            if ($created === []) {
                $reason = $preview['parcels'][0]['issues'][0] ?? null;
                throw HttpException::conflict(
                    'nothing_to_bill',
                    $parcelId !== null && $reason !== null
                        ? $reason
                        : 'Es gibt nichts abzurechnen: Alle Parzellen sind bereits abgerechnet oder unvollständig.',
                );
            }

            return [
                'year'    => $year,
                'created' => $created,
                'total'   => round(array_sum(array_column($created, 'total')), 2),
                'skipped' => [
                    'abgerechnet'    => $preview['summary']['billed'],
                    'unvollstaendig' => $preview['summary']['incomplete'],
                ],
            ];
        });
    }

    /** @return array<string, float> */
    private function tariffs(): array
    {
        $tariffs = [];
        foreach (self::TARIFFS as $key => $setting) {
            $value = $this->settings->get($setting);
            if ($value === null || !is_numeric($value)) {
                throw HttpException::conflict('tariff_missing', "Der Tarif „{$setting}“ ist nicht hinterlegt.");
            }
            $tariffs[$key] = (float) $value;
        }

        return $tariffs;
    }

    /** @return list<array<string, mixed>> Parzellen mit heute laufendem Pachtvertrag samt Pächter */
    private function billableParcels(string $today, ?int $parcelId): array
    {
        $params = ['today1' => $today, 'today2' => $today];
        $where = '';
        if ($parcelId !== null) {
            $where = ' WHERE p.id = :pid';
            $params['pid'] = $parcelId;
        }

        return $this->db->select(
            'SELECT p.id, p.number, p.size_m2, p.has_water, p.has_power, l.user_id AS tenant_id, u.email,
                    d.first_name, d.last_name
             FROM parcels p
             JOIN leases l ON l.parcel_id = p.id AND l.start_date <= :today1 AND (l.end_date IS NULL OR l.end_date >= :today2)
             JOIN users u ON u.id = l.user_id
             LEFT JOIN users_data d ON d.user_id = u.id'
            . $where . ' ORDER BY p.number, p.id',
            $params,
        );
    }

    /**
     * @param array<string, mixed> $parcel
     * @param array<string, float> $tariffs
     * @return array<string, mixed>
     */
    private function calculate(array $parcel, int $year, array $tariffs): array
    {
        $items = [
            $this->item('Pacht', (float) $parcel['size_m2'], 'm²', $tariffs['pacht_pro_m2']),
            $this->item('Mitgliedsbeitrag', 1.0, null, $tariffs['mitgliedsbeitrag']),
        ];
        $issues = [];

        foreach ([['wasser', 'Wasser', 'has_water', 'm³', 'wasser_pro_m3'], ['strom', 'Strom', 'has_power', 'kWh', 'strom_pro_kwh']] as [$type, $label, $flag, $unit, $tariff]) {
            if (!(bool) $parcel[$flag]) {
                continue;
            }

            $usage = $this->consumption((int) $parcel['id'], $type, $year);
            if (is_string($usage)) {
                $issues[] = "{$label}: {$usage}";
                continue;
            }
            // Kein Verbrauch: keine Position (eine Position mit Menge 0 wäre sinnlos)
            if ($usage > 0) {
                $items[] = $this->item($label, $usage, $unit, $tariffs[$tariff]);
            }
        }

        $name = trim(($parcel['first_name'] ?? '') . ' ' . ($parcel['last_name'] ?? ''));

        return [
            'parcel_id'      => (int) $parcel['id'],
            'parcel_number'  => (string) $parcel['number'],
            'tenant_id'      => (int) $parcel['tenant_id'],
            'tenant_name'    => $name !== '' ? $name : null,
            'tenant_email'   => (string) $parcel['email'],
            'state'          => $issues === [] ? self::STATE_READY : self::STATE_INCOMPLETE,
            'issues'         => $issues,
            'invoice_number' => null,
            'items'          => $items,
            'total'          => round(array_sum(array_column($items, 'amount')), 2),
        ];
    }

    /** @return array{description: string, quantity: float, unit: ?string, unit_price: float, amount: float} */
    private function item(string $description, float $quantity, ?string $unit, float $unitPrice): array
    {
        return [
            'description' => $description,
            'quantity'    => round($quantity, 2),
            'unit'        => $unit,
            'unit_price'  => $unitPrice,
            'amount'      => round(round($quantity, 2) * $unitPrice, 2),
        ];
    }

    /**
     * Verbrauch einer Parzelle für Wasser oder Strom im Jahr.
     *
     * @return float|string Verbrauch oder ein Hinweistext, warum er nicht berechnet werden kann
     */
    private function consumption(int $parcelId, string $type, int $year): float|string
    {
        $yearStart = sprintf('%d-01-01', $year);
        $previousEnd = sprintf('%d-12-31', $year - 1);
        $yearEnd = sprintf('%d-12-31', $year);

        $meters = $this->db->select(
            'SELECT id, number FROM meters WHERE parcel_id = :pid AND type = :type AND (removed_at IS NULL OR removed_at >= :start)',
            ['pid' => $parcelId, 'type' => $type, 'start' => $yearStart],
        );
        if ($meters === []) {
            return 'Kein Zähler vorhanden';
        }

        $sum = 0.0;
        foreach ($meters as $meter) {
            $readings = $this->db->select(
                'SELECT read_at, value FROM meter_readings WHERE meter_id = :id AND read_at <= :end ORDER BY read_at, id',
                ['id' => $meter['id'], 'end' => $yearEnd],
            );

            $start = null;
            $end = null;
            foreach ($readings as $reading) {
                if ($reading['read_at'] <= $previousEnd) {
                    $start = (float) $reading['value'];
                } else {
                    $end = (float) $reading['value'];
                }
            }

            if ($end === null) {
                return "Kein Stand für {$year} (Zähler {$meter['number']})";
            }
            if ($start === null) {
                return "Kein Stand vom Vorjahr (Zähler {$meter['number']})";
            }
            if ($end < $start) {
                return "Neuer Stand ist kleiner als der alte (Zähler {$meter['number']})";
            }

            $sum += $end - $start;
        }

        return round($sum, 2);
    }

    /** Markiert Parzellen, für die es im Jahr schon eine (nicht stornierte) Rechnung gibt. */
    private function attachExisting(array &$rows, int $year): void
    {
        $existing = [];
        foreach ($this->db->select(
            "SELECT parcel_id, number FROM invoices WHERE year = :year AND status <> 'storniert'",
            ['year' => $year],
        ) as $invoice) {
            $existing[(int) $invoice['parcel_id']] = (string) $invoice['number'];
        }

        foreach ($rows as &$row) {
            if (isset($existing[$row['parcel_id']])) {
                $row['state'] = self::STATE_BILLED;
                $row['invoice_number'] = $existing[$row['parcel_id']];
                $row['issues'] = ["Bereits abgerechnet (Rechnung {$existing[$row['parcel_id']]})"];
            }
        }
    }

    /** Rechnungsnummer JJJJ-NNN (Jahr und dreistellige Parzellennummer); bei Kollision (z. B. nach Storno) mit Zähler. */
    private function assignNumbers(array &$rows, int $year): void
    {
        foreach ($rows as &$row) {
            if ($row['invoice_number'] !== null || $row['state'] !== self::STATE_READY) {
                continue;
            }

            $base = sprintf('%d-%s', $year, str_pad($row['parcel_number'], 3, '0', STR_PAD_LEFT));
            $number = $base;
            for ($i = 2; $this->numberExists($number); $i++) {
                $number = "{$base}-{$i}";
            }
            $row['invoice_number'] = $number;
        }
    }

    /** Ist die Rechnungsnummer schon vergeben? (Nummern sind in invoices.number eindeutig) */
    private function numberExists(string $number): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM invoices WHERE number = :n', ['n' => $number]) > 0;
    }
}
