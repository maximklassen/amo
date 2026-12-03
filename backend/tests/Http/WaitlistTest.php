<?php

declare(strict_types=1);

namespace Tests\Http;

/**
 * Ablauf "Parzelle anbieten -> annehmen / ablehnen" über die ganze Kette (Routen, Middleware, Service, SQLite).
 */
final class WaitlistTest extends ApiTestCase
{
    private int $ninaId;     // Bewerberin mit offenem Eintrag
    private int $oskarId;    // zweiter Bewerber
    private int $annaId;     // Pächterin (hat Parzelle 2)
    private int $entryNina;
    private int $entryOskar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db->execute('CREATE TABLE parcels (
            id INTEGER PRIMARY KEY AUTOINCREMENT, number VARCHAR(10) NOT NULL UNIQUE, size_m2 INTEGER NOT NULL,
            has_water BOOLEAN NOT NULL DEFAULT 0, has_power BOOLEAN NOT NULL DEFAULT 0, has_hut BOOLEAN NOT NULL DEFAULT 0,
            svg_path TEXT NOT NULL DEFAULT \'M0 0\', status VARCHAR(20) NOT NULL DEFAULT \'frei\')');
        $this->db->execute('CREATE TABLE leases (
            id INTEGER PRIMARY KEY AUTOINCREMENT, parcel_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
            start_date DATE NOT NULL, end_date DATE NULL)');
        $this->db->execute('CREATE TABLE waitlist (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            pref_min_size INTEGER NULL, pref_max_size INTEGER NULL,
            wants_water BOOLEAN NOT NULL DEFAULT 0, wants_power BOOLEAN NOT NULL DEFAULT 0, wants_hut BOOLEAN NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT \'wartend\', offered_parcel_id INTEGER NULL)');

        $this->db->execute('CREATE TABLE notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, type VARCHAR(20) NOT NULL DEFAULT \'info\',
            title VARCHAR(150) NOT NULL, body TEXT NULL, link VARCHAR(255) NULL, read_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');

        $this->insertUser('klaus@example.de', 'geheim123', 'vorstand');
        $this->annaId = $this->insertUser('anna@example.de', 'geheim123', 'paechter');
        $this->ninaId = $this->insertUser('nina@example.de', 'geheim123', 'bewerber');
        $this->oskarId = $this->insertUser('oskar@example.de', 'geheim123', 'bewerber');

        $this->db->execute("INSERT INTO parcels (id, number, size_m2, has_water, has_power, has_hut, status) VALUES (1, '1', 300, 1, 1, 0, 'frei')");
        $this->db->execute("INSERT INTO parcels (id, number, size_m2, status) VALUES (2, '2', 280, 'verpachtet')");
        $this->db->execute("INSERT INTO parcels (id, number, size_m2, status) VALUES (3, '3', 250, 'frei')");
        $this->db->execute("INSERT INTO leases (parcel_id, user_id, start_date) VALUES (2, {$this->annaId}, '2020-03-01')");

        $this->db->execute("INSERT INTO waitlist (user_id, applied_at, pref_min_size, wants_water) VALUES ({$this->ninaId}, '2025-01-10 10:00:00', 250, 1)");
        $this->entryNina = (int) $this->db->pdo()->lastInsertId();
        $this->db->execute("INSERT INTO waitlist (user_id, applied_at) VALUES ({$this->oskarId}, '2025-02-01 10:00:00')");
        $this->entryOskar = (int) $this->db->pdo()->lastInsertId();
    }

    /** Meldet den Benutzer an (vorherige Sitzung wird beendet) und liefert den CSRF-Token. */
    private function actAs(string $role, string $email): string
    {
        $this->session->invalidate();

        return $this->loginAs($role, $email);
    }

    private function offerAsVorstand(int $entryId, int $parcelId): array
    {
        $token = $this->actAs('vorstand', 'klaus@example.de');

        return $this->call('POST', "/api/waitlist/$entryId/offer", ['parcel_id' => $parcelId], $token);
    }

    // ---------- Liste ----------

    public function testVorstandSeesQueueOldestFirst(): void
    {
        $this->actAs('vorstand', 'klaus@example.de');

        [$status, $body] = $this->call('GET', '/api/waitlist');

        self::assertSame(200, $status);
        self::assertSame([$this->entryNina, $this->entryOskar], array_column($body['response'], 'id'));
        self::assertSame('wartend', $body['response'][0]['status']);
        self::assertNull($body['response'][0]['offered_parcel']);
        self::assertSame(250, $body['response'][0]['pref_min_size']);
        self::assertTrue($body['response'][0]['wants_water']);
    }

    public function testListIsOnlyForVorstand(): void
    {
        self::assertSame(401, $this->call('GET', '/api/waitlist')[0]);

        $this->actAs('bewerber', 'nina@example.de');
        self::assertSame(403, $this->call('GET', '/api/waitlist')[0]);
    }

    public function testListStatusFilter(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);

        self::assertSame([$this->entryNina], array_column($this->call('GET', '/api/waitlist?status=angeboten')[1]['response'], 'id'));
        self::assertSame(400, $this->call('GET', '/api/waitlist?status=kaputt')[0]);
    }

    // ---------- Anbieten ----------

    public function testVorstandOffersFreeParcel(): void
    {
        [$status, $body] = $this->offerAsVorstand($this->entryNina, 1);

        self::assertSame(200, $status);
        self::assertSame('angeboten', $body['response']['status']);
        self::assertSame('1', $body['response']['offered_parcel']['number']);
        self::assertSame(300, $body['response']['offered_parcel']['size_m2']);
        // Eine Anbietung ändert noch nichts an Parzelle, Rolle oder Verträgen
        self::assertSame('frei', $this->db->scalar('SELECT status FROM parcels WHERE id = 1'));
        self::assertSame('bewerber', $this->db->scalar("SELECT role FROM users WHERE id = {$this->ninaId}"));
    }

    public function testOnlyVorstandMayOffer(): void
    {
        $token = $this->actAs('paechter', 'anna@example.de');
        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/offer", ['parcel_id' => 1], $token)[0]);

        $token = $this->actAs('bewerber', 'nina@example.de');
        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/offer", ['parcel_id' => 1], $token)[0]);
    }

    public function testOfferErrors(): void
    {
        self::assertSame(404, $this->offerAsVorstand(999, 1)[0]);
        self::assertSame(404, $this->offerAsVorstand($this->entryNina, 999)[0]);
        self::assertSame(409, $this->offerAsVorstand($this->entryNina, 2)[0]);   // Parzelle verpachtet

        $token = $this->actAs('vorstand', 'klaus@example.de');
        [$status, $body] = $this->call('POST', "/api/waitlist/{$this->entryNina}/offer", ['parcel_id' => 'abc'], $token);
        self::assertSame(400, $status);
        self::assertArrayHasKey('parcel_id', $body['response']['errors']);
        self::assertSame(400, $this->call('POST', "/api/waitlist/{$this->entryNina}/offer", [], $token)[0]);
    }

    public function testParcelCannotBeOfferedTwiceAndEntryOnlyOnce(): void
    {
        self::assertSame(200, $this->offerAsVorstand($this->entryNina, 1)[0]);

        self::assertSame(409, $this->offerAsVorstand($this->entryOskar, 1)[0]);  // dieselbe Parzelle, anderer Bewerber
        self::assertSame(409, $this->offerAsVorstand($this->entryNina, 3)[0]);   // Nina hat schon ein Angebot
        self::assertSame(200, $this->offerAsVorstand($this->entryOskar, 3)[0]);  // andere Parzelle geht
    }

    // ---------- eigener Eintrag ----------

    public function testMyEntryShowsOffer(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $this->actAs('bewerber', 'nina@example.de');

        $entry = $this->call('GET', '/api/waitlist/my')[1]['response'];

        self::assertSame('angeboten', $entry['status']);
        self::assertSame('1', $entry['offered_parcel']['number']);
    }

    public function testMyEntryIsNullWithoutApplication(): void
    {
        $this->actAs('paechter', 'anna@example.de');

        self::assertNull($this->call('GET', '/api/waitlist/my')[1]['response']);
    }

    // ---------- Annehmen ----------

    public function testAcceptCreatesLeaseSetsParcelAndRoleInOneStep(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');

        [$status, $body] = $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token);

        self::assertSame(200, $status);
        $result = $body['response'];
        self::assertSame(1, $result['lease']['parcel_id']);
        self::assertSame('1', $result['lease']['parcel_number']);
        self::assertSame(date('Y-m-d'), $result['lease']['start_date']);
        self::assertNull($result['lease']['end_date']);
        self::assertSame('paechter', $result['user']['role']);

        // 1) Pachtvertrag angelegt
        $lease = $this->db->first("SELECT * FROM leases WHERE user_id = {$this->ninaId}");
        self::assertSame(1, (int) $lease['parcel_id']);
        self::assertSame(date('Y-m-d'), $lease['start_date']);
        self::assertNull($lease['end_date']);
        // 2) Parzelle verpachtet
        self::assertSame('verpachtet', $this->db->scalar('SELECT status FROM parcels WHERE id = 1'));
        // 3) Rolle Pächter
        self::assertSame('paechter', $this->db->scalar("SELECT role FROM users WHERE id = {$this->ninaId}"));
        // 4) Eintrag abgeschlossen
        self::assertSame('angenommen', $this->db->scalar("SELECT status FROM waitlist WHERE id = {$this->entryNina}"));
    }

    public function testNewRoleAndOwnParcelAreVisibleImmediately(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');
        $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token);

        self::assertSame('paechter', $this->call('GET', '/api/auth/me')[1]['response']['user']['role']);

        $parcels = array_column($this->call('GET', '/api/parcels')[1]['response'], null, 'number');
        self::assertTrue($parcels['1']['is_mine']);
        self::assertSame('verpachtet', $parcels['1']['status']);
    }

    public function testAcceptWithdrawsOtherOpenEntriesOfTheUser(): void
    {
        $this->db->execute("INSERT INTO waitlist (user_id, applied_at) VALUES ({$this->ninaId}, '2025-03-01 10:00:00')");
        $second = (int) $this->db->pdo()->lastInsertId();
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');

        $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token);

        self::assertSame('zurueckgezogen', $this->db->scalar("SELECT status FROM waitlist WHERE id = $second"));
        self::assertSame('wartend', $this->db->scalar("SELECT status FROM waitlist WHERE id = {$this->entryOskar}")); // andere Bewerber unberührt
    }

    public function testAcceptDoesNotChangeRoleOfVorstand(): void
    {
        $this->db->execute("INSERT INTO waitlist (user_id) SELECT id FROM users WHERE email = 'klaus@example.de'");
        $klausEntry = (int) $this->db->pdo()->lastInsertId();
        $this->offerAsVorstand($klausEntry, 1);
        $token = $this->actAs('vorstand', 'klaus@example.de');

        self::assertSame(200, $this->call('POST', "/api/waitlist/$klausEntry/accept", null, $token)[0]);

        self::assertSame('vorstand', $this->db->scalar("SELECT role FROM users WHERE email = 'klaus@example.de'"));
    }

    public function testAcceptOfForeignOfferReturns403(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'oskar@example.de');

        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token)[0]);
        self::assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM leases WHERE user_id = {$this->ninaId}"));
    }

    public function testAcceptWithoutOfferOrTwiceReturns409(): void
    {
        $token = $this->actAs('bewerber', 'nina@example.de');
        self::assertSame(409, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token)[0]); // nichts angeboten

        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');
        self::assertSame(200, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token)[0]);
        self::assertSame(409, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token)[0]); // zweites Mal
        self::assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM leases WHERE user_id = {$this->ninaId}"));
    }

    public function testAcceptUnknownEntryReturns404AndGuestReturns401(): void
    {
        $token = $this->actAs('bewerber', 'nina@example.de');
        self::assertSame(404, $this->call('POST', '/api/waitlist/999/accept', null, $token)[0]);

        $this->session->invalidate();
        self::assertSame(401, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $this->csrfToken())[0]);
    }

    public function testAcceptFailsWhenParcelWasTakenInTheMeantime(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $this->db->execute("UPDATE parcels SET status = 'verpachtet' WHERE id = 1"); // z. B. direkt vom Vorstand vergeben
        $token = $this->actAs('bewerber', 'nina@example.de');

        [$status, $body] = $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token);

        self::assertSame(409, $status);
        self::assertSame('Die Parzelle ist nicht mehr frei', $body['message']);
        self::assertSame('bewerber', $this->db->scalar("SELECT role FROM users WHERE id = {$this->ninaId}"));
        self::assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM leases WHERE user_id = {$this->ninaId}"));
    }

    public function testAcceptFailsWhenUserAlreadyHasActiveLease(): void
    {
        $this->db->execute("INSERT INTO waitlist (user_id) VALUES ({$this->annaId})");
        $annaEntry = (int) $this->db->pdo()->lastInsertId();
        $this->offerAsVorstand($annaEntry, 1);
        $token = $this->actAs('paechter', 'anna@example.de');

        self::assertSame(409, $this->call('POST', "/api/waitlist/$annaEntry/accept", null, $token)[0]);
        self::assertSame('frei', $this->db->scalar('SELECT status FROM parcels WHERE id = 1'));
    }

    /** Beweis für die Transaktion: schlägt ein Schritt mittendrin fehl, bleibt NICHTS davon erhalten. */
    public function testFailureInTheMiddleRollsEverythingBack(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        // Der Vertrag wird zuerst angelegt, danach scheitert das Update der Parzelle
        $this->db->execute("CREATE TRIGGER fail_parcel_update BEFORE UPDATE ON parcels BEGIN SELECT RAISE(ABORT, 'Test: Parzelle gesperrt'); END");
        $token = $this->actAs('bewerber', 'nina@example.de');

        [$status] = $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token);

        self::assertSame(500, $status);
        self::assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM leases WHERE user_id = {$this->ninaId}"), 'Vertrag muss zurückgerollt sein');
        self::assertSame('frei', $this->db->scalar('SELECT status FROM parcels WHERE id = 1'));
        self::assertSame('bewerber', $this->db->scalar("SELECT role FROM users WHERE id = {$this->ninaId}"));
        self::assertSame('angeboten', $this->db->scalar("SELECT status FROM waitlist WHERE id = {$this->entryNina}"));
    }

    // ---------- Ablehnen ----------

    public function testDeclineKeepsParcelFreeAndRoleUnchanged(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');

        [$status, $body] = $this->call('POST', "/api/waitlist/{$this->entryNina}/decline", null, $token);

        self::assertSame(200, $status);
        self::assertSame('abgelehnt', $body['response']['status']);
        self::assertSame('frei', $this->db->scalar('SELECT status FROM parcels WHERE id = 1'));
        self::assertSame('bewerber', $this->db->scalar("SELECT role FROM users WHERE id = {$this->ninaId}"));
        self::assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM leases WHERE user_id = {$this->ninaId}"));

        // Danach ist die Parzelle wieder für andere anbietbar, und das alte Angebot lässt sich nicht mehr annehmen
        self::assertSame(409, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept", null, $token)[0]);
        self::assertSame(200, $this->offerAsVorstand($this->entryOskar, 1)[0]);
    }

    public function testDeclineRules(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);

        $token = $this->actAs('bewerber', 'oskar@example.de');
        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/decline", null, $token)[0]);      // fremdes Angebot
        self::assertSame(409, $this->call('POST', "/api/waitlist/{$this->entryOskar}/decline", null, $token)[0]);     // kein Angebot
        self::assertSame(404, $this->call('POST', '/api/waitlist/999/decline', null, $token)[0]);
    }

    public function testChangingRequestsNeedCsrfToken(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $this->actAs('bewerber', 'nina@example.de');

        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/accept")[0]);
        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/decline")[0]);
    }

    // ---------- Bewerbung und Zurückziehen ----------

    public function testApplicantJoinsWaitlistWithWishes(): void
    {
        $token = $this->actAs('bewerber', 'neu@example.de');

        [$status, $body] = $this->call('POST', '/api/waitlist', [
            'pref_min_size' => 200, 'pref_max_size' => 400, 'wants_water' => true, 'wants_hut' => true,
        ], $token);

        self::assertSame(201, $status);
        self::assertSame('wartend', $body['response']['status']);
        self::assertSame(200, $body['response']['pref_min_size']);
        self::assertSame(400, $body['response']['pref_max_size']);
        self::assertTrue($body['response']['wants_water']);
        self::assertFalse($body['response']['wants_power']);
        self::assertTrue($body['response']['wants_hut']);
        self::assertSame(3, $body['response']['queue_position']); // hinter Nina und Oskar
    }

    public function testWishesAreOptional(): void
    {
        $token = $this->actAs('bewerber', 'neu@example.de');

        [$status, $body] = $this->call('POST', '/api/waitlist', [], $token);

        self::assertSame(201, $status);
        self::assertNull($body['response']['pref_min_size']);
        self::assertFalse($body['response']['wants_water']);
    }

    public function testApplyValidatesWishes(): void
    {
        $token = $this->actAs('bewerber', 'neu@example.de');

        [$status, $body] = $this->call('POST', '/api/waitlist', ['pref_min_size' => 400, 'pref_max_size' => 200], $token);
        self::assertSame(400, $status);
        self::assertArrayHasKey('pref_max_size', $body['response']['errors']);

        [, $body] = $this->call('POST', '/api/waitlist', ['pref_min_size' => 0, 'wants_water' => 'ja'], $token);
        self::assertArrayHasKey('pref_min_size', $body['response']['errors']);
        self::assertArrayHasKey('wants_water', $body['response']['errors']);

        self::assertSame(0, (int) $this->db->first("SELECT COUNT(*) AS c FROM waitlist WHERE user_id NOT IN ({$this->ninaId}, {$this->oskarId})")['c']);
    }

    public function testSecondApplicationWhileOpenReturns409(): void
    {
        $token = $this->actAs('bewerber', 'nina@example.de');

        [$status, $body] = $this->call('POST', '/api/waitlist', [], $token);

        self::assertSame(409, $status);
        self::assertSame('Du stehst bereits auf der Warteliste', $body['message']);
    }

    public function testCanApplyAgainAfterDecline(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');
        $this->call('POST', "/api/waitlist/{$this->entryNina}/decline", null, $token);

        self::assertSame(201, $this->call('POST', '/api/waitlist', ['wants_power' => true], $token)[0]);
        self::assertSame('wartend', $this->call('GET', '/api/waitlist/my')[1]['response']['status']);
    }

    public function testTenantAndVorstandCannotApply(): void
    {
        $tenant = $this->actAs('paechter', 'anna@example.de');
        self::assertSame(409, $this->call('POST', '/api/waitlist', [], $tenant)[0]);

        $vorstand = $this->actAs('vorstand', 'klaus@example.de');
        self::assertSame(403, $this->call('POST', '/api/waitlist', [], $vorstand)[0]);
    }

    public function testGuestCannotApply(): void
    {
        $token = $this->call('GET', '/api/auth/me')[1]['response']['csrf_token'];

        self::assertSame(401, $this->call('POST', '/api/waitlist', [], $token)[0]);
    }

    public function testMyEntryShowsQueuePositionOnlyWhileWaiting(): void
    {
        $this->actAs('bewerber', 'oskar@example.de');
        self::assertSame(2, $this->call('GET', '/api/waitlist/my')[1]['response']['queue_position']);

        $this->offerAsVorstand($this->entryOskar, 1);
        $this->actAs('bewerber', 'oskar@example.de');
        self::assertNull($this->call('GET', '/api/waitlist/my')[1]['response']['queue_position']);
    }

    public function testApplicantWithdrawsWaitingEntry(): void
    {
        $token = $this->actAs('bewerber', 'nina@example.de');

        [$status, $body] = $this->call('POST', "/api/waitlist/{$this->entryNina}/withdraw", null, $token);

        self::assertSame(200, $status);
        self::assertSame('zurueckgezogen', $body['response']['status']);
    }

    public function testWithdrawingAnOfferFreesTheParcelForOthers(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);
        $token = $this->actAs('bewerber', 'nina@example.de');
        self::assertSame(200, $this->call('POST', "/api/waitlist/{$this->entryNina}/withdraw", null, $token)[0]);

        self::assertSame(200, $this->offerAsVorstand($this->entryOskar, 1)[0]);
    }

    public function testWithdrawRejectsForeignAndClosedEntries(): void
    {
        $token = $this->actAs('bewerber', 'oskar@example.de');
        self::assertSame(403, $this->call('POST', "/api/waitlist/{$this->entryNina}/withdraw", null, $token)[0]);

        $this->call('POST', "/api/waitlist/{$this->entryOskar}/withdraw", null, $token);
        self::assertSame(409, $this->call('POST', "/api/waitlist/{$this->entryOskar}/withdraw", null, $token)[0]);
        self::assertSame(404, $this->call('POST', '/api/waitlist/99/withdraw', null, $token)[0]);
    }

    public function testOfferCreatesNotificationForApplicant(): void
    {
        $this->offerAsVorstand($this->entryNina, 1);

        $row = $this->db->first('SELECT * FROM notifications');
        self::assertSame($this->ninaId, (int) $row['user_id']);
        self::assertSame('Parzelle angeboten', $row['title']);
        self::assertStringContainsString('Parzelle 1 (300 m²)', $row['body']);
        self::assertSame('/warteliste', $row['link']);
    }

    public function testFailedOfferCreatesNoNotification(): void
    {
        $this->offerAsVorstand($this->entryNina, 2); // Parzelle 2 ist verpachtet

        self::assertSame(0, (int) $this->db->first('SELECT COUNT(*) AS c FROM notifications')['c']);
    }
}
