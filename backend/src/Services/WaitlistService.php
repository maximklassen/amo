<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Connection;
use App\Http\HttpException;
use App\Repositories\LeaseRepository;
use App\Repositories\ParcelRepository;
use App\Repositories\UserRepository;
use App\Repositories\WaitlistRepository;

/**
 * Ablauf "Parzelle anbieten -> annehmen / ablehnen". Jeder Schritt läuft in einer Transaktion
 * und prüft den Zustand unter Sperre, damit zwei gleichzeitige Anfragen sich nicht überholen.
 *
 *   wartend --offer--> angeboten --accept--> angenommen  (Vertrag, Parzelle "verpachtet", Rolle "paechter")
 *                                \--decline-> abgelehnt
 */
final class WaitlistService
{
    public function __construct(
        private readonly Connection $db,
        private readonly WaitlistRepository $waitlist,
        private readonly ParcelRepository $parcels,
        private readonly LeaseRepository $leases,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * Ein Bewerber stellt sich auf die Warteliste.
     *
     * @param array{pref_min_size: ?int, pref_max_size: ?int, wants_water: bool, wants_power: bool, wants_hut: bool} $prefs
     * @return array<string, mixed> der neue Eintrag
     * @throws HttpException 403 nur Bewerber dürfen sich bewerben, 409 es gibt schon einen offenen Eintrag
     */
    public function apply(int $userId, string $role, array $prefs): array
    {
        if ($role === 'paechter') {
            throw HttpException::conflict('already_tenant', 'Du bist bereits Pächter und brauchst keinen Platz auf der Warteliste');
        }

        if ($role !== 'bewerber') {
            throw HttpException::forbidden('Nur Bewerber können sich auf die Warteliste setzen');
        }

        return $this->db->transaction(function () use ($userId, $prefs): array {
            if ($this->waitlist->hasOpenEntry($userId)) {
                throw HttpException::conflict('already_on_waitlist', 'Du stehst bereits auf der Warteliste');
            }

            $id = $this->waitlist->create($userId, $prefs);

            return $this->waitlist->latestOfUser($userId) ?? throw new \LogicException('Eintrag nach der Bewerbung nicht gefunden: ' . $id);
        });
    }

    /**
     * Der Bewerber zieht seine Bewerbung zurück (wartend oder mit offenem Angebot).
     *
     * @return array<string, mixed> der aktualisierte Eintrag
     */
    public function withdraw(int $waitlistId, int $userId): array
    {
        return $this->db->transaction(function () use ($waitlistId, $userId): array {
            $entry = $this->waitlist->find($waitlistId, forUpdate: true)
                ?? throw HttpException::notFound('Wartelisten-Eintrag nicht gefunden');

            if ($entry['user_id'] !== $userId) {
                throw HttpException::forbidden('Dieser Eintrag gehört dir nicht');
            }

            if (!in_array($entry['status'], ['wartend', 'angeboten'], true)) {
                throw HttpException::conflict('not_open', 'Diese Bewerbung ist bereits abgeschlossen');
            }

            $this->waitlist->setStatus($waitlistId, 'zurueckgezogen');

            return $this->waitlist->find($waitlistId) ?? throw new \LogicException('Eintrag nach dem Zurückziehen nicht gefunden');
        });
    }

    /**
     * Vorstand bietet einem wartenden Bewerber eine freie Parzelle an.
     *
     * @return array<string, mixed> der aktualisierte Eintrag
     * @throws HttpException 404 Eintrag/Parzelle fehlt, 409 Eintrag wartet nicht mehr / Parzelle nicht frei / schon angeboten
     */
    public function offer(int $waitlistId, int $parcelId): array
    {
        return $this->db->transaction(function () use ($waitlistId, $parcelId): array {
            $entry = $this->waitlist->find($waitlistId, forUpdate: true)
                ?? throw HttpException::notFound('Wartelisten-Eintrag nicht gefunden');

            $parcel = $this->parcels->find($parcelId, forUpdate: true)
                ?? throw HttpException::notFound('Parzelle nicht gefunden');

            if ($entry['status'] !== 'wartend') {
                throw HttpException::conflict('not_waiting', 'Dieser Bewerber wartet nicht mehr auf ein Angebot');
            }

            if ($parcel['status'] !== 'frei') {
                throw HttpException::conflict('parcel_not_free', 'Die Parzelle ist nicht frei');
            }

            if ($this->waitlist->isParcelOffered($parcelId)) {
                throw HttpException::conflict('parcel_already_offered', 'Die Parzelle ist bereits einem anderen Bewerber angeboten');
            }

            $this->waitlist->markOffered($waitlistId, $parcelId);

            // Der Bewerber sieht das Angebot in seinen Benachrichtigungen und kommt per Link zur Warteliste
            $this->db->insert('notifications', [
                'user_id' => $entry['user_id'],
                'type'    => 'hinweis',
                'title'   => 'Parzelle angeboten',
                'body'    => sprintf('Dir wurde Parzelle %s (%d m²) angeboten. Bitte nimm das Angebot an oder lehne es ab.', $parcel['number'], $parcel['size_m2']),
                'link'    => '/warteliste',
            ]);

            return $this->waitlist->find($waitlistId) ?? throw new \LogicException('Eintrag nach dem Angebot nicht gefunden');
        });
    }

    /**
     * Der Bewerber nimmt das Angebot an. In EINER Transaktion:
     * Pachtvertrag anlegen -> Parzelle "verpachtet" -> Rolle "paechter" -> Eintrag "angenommen".
     * Schlägt ein Schritt fehl, wird nichts davon gespeichert.
     *
     * @return array{lease: array<string, mixed>, parcel: array<string, mixed>}
     * @throws HttpException 403 fremder Eintrag, 404, 409 kein Angebot / Parzelle nicht mehr frei / schon Pächter
     */
    public function accept(int $waitlistId, int $userId): array
    {
        return $this->db->transaction(function () use ($waitlistId, $userId): array {
            $entry = $this->ownOfferedEntry($waitlistId, $userId);
            $parcelId = (int) $entry['offered_parcel']['id'];

            $parcel = $this->parcels->find($parcelId, forUpdate: true);

            if ($parcel === null || $parcel['status'] !== 'frei') {
                throw HttpException::conflict('parcel_not_free', 'Die Parzelle ist nicht mehr frei');
            }

            $today = date('Y-m-d');

            if ($this->leases->hasActiveLease($userId, $today)) {
                throw HttpException::conflict('already_tenant', 'Du hast bereits einen laufenden Pachtvertrag');
            }

            $leaseId = $this->leases->create($parcelId, $userId, $today);
            $this->parcels->setStatus($parcelId, 'verpachtet');
            $this->users->promoteToPaechter($userId);
            $this->waitlist->setStatus($waitlistId, 'angenommen');
            $this->waitlist->withdrawOpenEntries($userId, $waitlistId);

            return [
                'lease' => [
                    'id'            => $leaseId,
                    'parcel_id'     => $parcelId,
                    'parcel_number' => $parcel['number'],
                    'start_date'    => $today,
                    'end_date'      => null,
                ],
                'parcel' => ['status' => 'verpachtet'] + $parcel,
            ];
        });
    }

    /**
     * Der Bewerber lehnt das Angebot ab (der Eintrag wird "abgelehnt", die Parzelle bleibt frei).
     *
     * @return array<string, mixed> der aktualisierte Eintrag
     */
    public function decline(int $waitlistId, int $userId): array
    {
        return $this->db->transaction(function () use ($waitlistId, $userId): array {
            $this->ownOfferedEntry($waitlistId, $userId);
            $this->waitlist->setStatus($waitlistId, 'abgelehnt');

            return $this->waitlist->find($waitlistId) ?? throw new \LogicException('Eintrag nach der Absage nicht gefunden');
        });
    }

    /**
     * Eintrag des angemeldeten Benutzers mit offenem Angebot (unter Sperre gelesen).
     *
     * @return array<string, mixed>
     */
    private function ownOfferedEntry(int $waitlistId, int $userId): array
    {
        $entry = $this->waitlist->find($waitlistId, forUpdate: true)
            ?? throw HttpException::notFound('Wartelisten-Eintrag nicht gefunden');

        if ($entry['user_id'] !== $userId) {
            throw HttpException::forbidden('Dieses Angebot gehört dir nicht');
        }

        if ($entry['status'] !== 'angeboten' || $entry['offered_parcel'] === null) {
            throw HttpException::conflict('no_offer', 'Es liegt kein offenes Angebot vor');
        }

        return $entry;
    }
}
