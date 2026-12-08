# ParzellenPlaner – API-Referenz

Alle Endpunkte der JSON-API (`backend/routes/api.php`). Aufbau des Backends: [backend/README.md](backend/README.md).
Sicherheitsprüfung der Endpunkte: [SECURITY.md](SECURITY.md).

## Allgemein

| Regel | Wert |
|---|---|
| Basis-URL | `/api/` (Entwicklung: Vite-Proxy `localhost:5173/api` → `localhost:8000/api`) |
| URLs | ohne `.php`, IDs im Pfad: `/api/posts/5` |
| Format | Request und Response JSON, UTF-8 (`Content-Type: application/json`) |
| Login | PHP-Session-Cookie `PARZELLEN_SID` (HttpOnly, SameSite=Lax); im Frontend `credentials: 'include'` |
| CSRF | Bei POST / PUT / PATCH / DELETE Header `X-CSRF-Token: <csrf_token aus auth/me, login oder register>` – sonst `403` |
| Datum | `YYYY-MM-DD`, Zeitpunkte `YYYY-MM-DD HH:MM:SS` |
| Boolean | `true` / `false` |
| Antwort | immer `{ statuscode, error, message, response }` |

## Antwortformat

**Jede** Antwort hat dieselbe Hülle. Der HTTP-Status ist derselbe wie `statuscode`.

```json
{ "statuscode": 200, "error": false, "message": "OK", "response": { "id": 5, "...": "..." } }
{ "statuscode": 404, "error": true,  "message": "Beitrag nicht gefunden", "response": null }
{ "statuscode": 400, "error": true,  "message": "Ungültige Eingaben", "response": { "errors": { "zip": "Bitte 5 Ziffern angeben" } } }
```

| Feld | Typ | Bedeutung |
|---|---|---|
| `statuscode` | int | wie HTTP-Status |
| `error` | bool | `true` bei 4xx / 5xx |
| `message` | string | Text für den Benutzer (kann im Frontend direkt angezeigt werden) |
| `response` | object / array / null | die Daten; bei Fehlern `null`, bei Validierungsfehlern `{ errors: { feld: meldung } }` |

> **Bei „→ 200“ steht unten nur der Inhalt von `response`.** Bei „Fehler“ stehen Statuscode und sinngemäß die `message`.

`frontend/src/api/api.js` packt die Hülle aus: Seiten bekommen direkt `response` oder einen `ApiError` (`message`, `status`, `errors`).

**Statuscodes:** `200` OK · `201` angelegt · `400` ungültige Eingabe · `401` nicht angemeldet · `403` keine Berechtigung / CSRF-Token fehlt ·
`404` nicht gefunden (auch fremde Datensätze) · `405` Methode nicht erlaubt · `409` Konflikt mit dem Zustand · `429` zu viele Versuche · `500` Serverfehler (Details nur im Log)

**Rollen:** `bewerber` (Interessent, Warteliste) · `paechter` (hat eine Parzelle) · `vorstand` (Verwaltung). Die Rolle wird bei jeder Anfrage aus der Datenbank gelesen.

---

## 0. Health

### GET `/api/health`
Zugriff: öffentlich. → `200` `{ "status": "ok", "database": "ok", "time": "2026-12-07T10:00:00+01:00" }` · Fehler: `503` Datenbank nicht erreichbar

---

## 1. Auth

### GET `/api/auth/me`
Zugriff: öffentlich. Wird beim Laden der App aufgerufen (`AuthContext`) und liefert immer einen gültigen CSRF-Token.
→ `200` `{ "user": { ... } | null, "csrf_token": "a1b2c3..." }` (`user` ist `null` für Gäste)

Benutzer in allen Auth-Antworten:
```json
{ "id": 3, "email": "anna.schulz@example.com", "role": "paechter", "first_name": "Anna", "last_name": "Schulz",
  "phone": "0511 5550103", "street": "Engelbosteler Damm 8", "city": "Hannover", "zip": "30167",
  "rules_accepted_at": null, "created_at": "2020-01-15 18:20:00" }
```

### POST `/api/auth/register`
Zugriff: öffentlich. Neuer Benutzer bekommt **immer** die Rolle `bewerber` und ist danach angemeldet.
```json
{ "email": "max@example.com", "password": "Geheim123!",
  "first_name": "Max", "last_name": "Neumann",
  "phone": "0511 123", "street": "Celler Straße 70", "city": "Hannover", "zip": "30161" }
```
`phone`, `street`, `city`, `zip` optional. Passwort: mind. 8 Zeichen, Groß- und Kleinbuchstabe, Ziffer, Sonderzeichen, max. 72 Byte.
→ `201` `{ "user": { ... }, "csrf_token": "..." }`
Fehler: `400` Pflichtfeld fehlt / E-Mail ungültig / Passwort zu schwach / PLZ nicht 5 Ziffern · `409` E-Mail existiert · `429` mehr als 10 Registrierungen je IP und Stunde

### POST `/api/auth/login`
Zugriff: öffentlich
```json
{ "email": "anna.schulz@example.com", "password": "Test1234!" }
```
→ `200` `{ "user": { ... }, "csrf_token": "..." }` (neue Session-ID, neuer CSRF-Token)
Fehler: `400` Feld fehlt · `401` E-Mail oder Passwort falsch (immer dieselbe Meldung) · `403` Konto gesperrt (erst nach korrektem Passwort) · `429` 5 Fehlversuche je E-Mail bzw. 20 je IP in 15 Min.

### POST `/api/auth/logout`
Zugriff: angemeldet → `200` `{ "ok": true }`. Danach holt das Frontend über `GET /api/auth/me` einen neuen CSRF-Token.

### POST `/api/auth/regeln`
Zugriff: angemeldet. Gartenordnung bestätigen (`users.rules_accepted_at`, nur beim ersten Mal gesetzt). Kein Body.
→ `200` `{ "user": { ... } }`. Pächter ohne Bestätigung leitet das Frontend auf `/regeln` um.

---

## 2. Profil (eigene Daten)

### GET `/api/profile`
Zugriff: eingeloggt
→ `200`
```json
{ "id": 3, "email": "anna.schulz@example.com", "role": "paechter", "created_at": "2020-01-15 18:20:00",
  "first_name": "Anna", "last_name": "Schulz", "phone": "0511 5550103",
  "street": "Engelbosteler Damm 8", "city": "Hannover", "zip": "30167" }
```

### PUT `/api/profile`
Zugriff: eingeloggt. Ändert nur `users_data` des eingeloggten Benutzers.
```json
{ "first_name": "Anna", "last_name": "Schulz", "phone": "0511 999",
  "street": "Neue Str. 1", "city": "Hannover", "zip": "30167" }
```
→ `200` Profil wie bei GET · Fehler: `400`

### PUT `/api/profile/password`
Zugriff: eingeloggt
```json
{ "old_password": "Test1234!", "new_password": "NeuesPasswort1!" }
```
Neues Passwort: mind. 8 Zeichen, Groß- und Kleinbuchstabe, Ziffer, Sonderzeichen, max. 72 Byte, ungleich dem alten.
Die Session-ID wird erneuert, der Benutzer bleibt angemeldet.
→ `200` `{ "ok": true }` · Fehler: `400` Regeln verletzt **oder altes Passwort falsch** (bewusst nicht `401`, sonst würde das Frontend abmelden) · `429` zu viele falsche alte Passwörter

---

## 3. Parzellen

Parzellen werden über `schema.sql` / `seed.sql` angelegt; die API liest sie und erlaubt dem Vorstand Änderungen an Ausstattung und Status.

### GET `/api/parcels`
Zugriff: öffentlich (Karte). Optional `?status=frei`, `?full=true`.
`full=true` wird **serverseitig** gegen die Rolle in der Session geprüft – der Parameter allein gibt keine Rechte.

| Aufruf | Wer | Ergebnis |
|---|---|---|
| ohne `full` | Gast | Basisfelder |
| ohne `full` | eingeloggt | Basisfelder + `is_mine` |
| `?full=true` | `vorstand` | Basisfelder + `is_mine` + `tenant` |
| `?full=true` | Gast | `401` |
| `?full=true` | `bewerber` / `paechter` | `403` (**Demo in Präsentation**) |

→ `200` (Beispiel Gast)
```json
[
  { "id": 1, "number": "1", "size_m2": 300, "has_water": true, "has_power": true, "has_hut": true,
    "svg_path": "M5 10 h50 v90 h-50 z", "status": "verpachtet" },
  ...
]
```
Eingeloggt zusätzlich: `"is_mine": true` (eigene Parzelle auf der Karte hervorheben).
Mit `full=true` zusätzlich: `"tenant": { "user_id": 1, "name": "Klaus Meier" }` (oder `null`).
Namen anderer Pächter sieht ein Pächter nicht (DSGVO, Datensparsamkeit).



### GET `/api/parcels/12`
Zugriff: öffentlich; mit `?full=true` nur `vorstand` (gleiche Regel wie oben)
→ `200`
```json
{ "id": 12, "number": "12", "size_m2": 300, "has_water": true, "has_power": true, "has_hut": true,
  "svg_path": "M164 135 h50 v90 h-50 z", "status": "gekündigt",
  "current_lease": { "id": 13, "user_id": 10, "name": "Peter Wagner",
                     "start_date": "2014-06-01", "end_date": "2026-12-31" },
  "history": [ ... ] }
```
`current_lease` und `history` nur mit `full=true`. Fehler: `401` · `403` · `404`

### PUT `/api/parcels/6`
Zugriff: `vorstand`. Ändert Größe, Ausstattung und Status (Nummer und Lageplan bleiben).
```json
{ "size_m2": 250, "has_water": true, "has_power": true, "has_hut": false, "status": "verpachtet" }
```
Status: `frei` nur ohne Pächter, `verpachtet`/`gekündigt` nur mit Pächter (geprüft nur bei Statuswechsel).
**Zähler:** Ist Wasser/Strom gesetzt und kein Zähler dieses Typs eingebaut (`removed_at IS NULL`), wird in derselben Transaktion
einer angelegt; die Nummer ist die höchste vorhandene + 1 (`W-1017`, `S-2017`; erster Zähler `W-1001` bzw. `S-2001`).
→ `200` Parzelle plus `"new_meters": [ { "type": "wasser", "number": "W-1017" } ]` (leer, wenn nichts angelegt wurde)
Fehler: `400` · `403` · `404` · `409` `has_tenant` / `no_tenant`

### POST `/api/parcels/{id}/notifications`
Zugriff: `vorstand`. Benachrichtigung an den aktuellen Pächter der Parzelle.
```json
{ "type": "hinweis", "title": "Hecke schneiden", "body": "Bitte bis Ende November." }
```
`type`: `info` · `hinweis` · `zahlung` · `termin` · `dringend`; Titel max. 150, Text max. 2000 Zeichen (optional).
→ `201` `{ "id": 12, "type": "hinweis", "recipient": "Anna Schulz" }` · Fehler: `400` · `403` · `404` Parzelle · `409` `no_tenant`

### GET `/api/parcels/{id}/arbeitsstunden` · PUT `/api/parcels/{id}/arbeitsstunden`
Zugriff: `vorstand`. Pflichtstunden des aktuellen Pächters im laufenden Jahr. PUT-Body `{ "hours": 4.5 }` (0–999) **setzt** die Summe.
→ `200` `{ "year": 2026, "hours": 4.5, "required": 10 }` · Fehler: `400` · `403` · `404` Parzelle ohne Pächter

---

## 4. Mitglieder (Verwaltung)

Alle Routen: nur `vorstand` (sonst `401` / `403`). Migration: `database/migrations/2026-12-03-users-blocked.sql` (`users.blocked_at`).

Mitglied in allen Antworten:
```json
{ "id": 14, "email": "max.neumann@example.com", "role": "bewerber", "first_name": "Max", "last_name": "Neumann",
  "phone": null, "blocked": false, "blocked_at": null, "created_at": "2025-02-03 19:00:00" }
```

### GET `/api/admin/users`
Optional `?search=schulz` (Name oder E-Mail, Teilwort), `?role=bewerber`, `?blocked=true|false`.
→ `200` Liste von Mitgliedern, sortiert nach Nachname · Fehler: `400` ungültiger Filter

### PUT `/api/admin/users/{id}/role`
```json
{ "role": "paechter" }
```
→ `200` Mitglied · Fehler: `400` ungültige Rolle · `404` · `409` `self` (eigene Rolle) oder `has_lease` (Pächter mit laufendem Pachtvertrag → Bewerber)

### POST `/api/admin/users/{id}/block` · POST `/api/admin/users/{id}/unblock`
Sperrt bzw. entsperrt das Konto. Ein gesperrtes Konto kann sich nicht anmelden (`403`, nur nach korrektem Passwort),
eine offene Sitzung endet mit der nächsten Anfrage (`401`).
→ `200` Mitglied · Fehler: `404` · `409` `self` (eigenes Konto sperren)

---

## 5. Warteliste und Parzellenangebote

Ablauf: Vorstand **bietet** einem wartenden Bewerber eine freie Parzelle an → der Bewerber **nimmt an** oder **lehnt ab**.
Status eines Eintrags (`waitlist.status`): `wartend` → `angeboten` → `angenommen` | `abgelehnt` (außerdem `zurueckgezogen`).

Ein Eintrag sieht so aus (`offered_parcel` ist `null`, solange nichts angeboten ist):
```json
{ "id": 2, "user_id": 14, "name": "Max Neumann", "email": "max.neumann@example.com",
  "applied_at": "2025-02-03 19:00:00", "pref_min_size": 250, "pref_max_size": null,
  "wants_water": true, "wants_power": false, "wants_hut": false, "status": "angeboten",
  "offered_parcel": { "id": 6, "number": "6", "size_m2": 300, "has_water": true, "has_power": true, "has_hut": false } }
```

### GET `/api/waitlist`
Zugriff: `vorstand`. Optional `?status=wartend`. Älteste Bewerbung zuerst.
→ `200` Liste von Einträgen · Fehler: `400` ungültiger Status · `401` · `403`

### POST `/api/waitlist/3/offer`
Zugriff: `vorstand`. Bietet dem Eintrag eine **freie** Parzelle an. Ändert noch nichts an Parzelle, Rolle oder Verträgen.
```json
{ "parcel_id": 6 }
```
→ `200` Eintrag (`status: "angeboten"`). Der Bewerber bekommt eine Benachrichtigung (`notifications`, Art `hinweis`, Link `/warteliste`).
Fehler: `400` · `403` · `404` Eintrag/Parzelle fehlt · `409` Eintrag wartet nicht mehr · `409` Parzelle nicht `frei` · `409` Parzelle schon einem anderen Bewerber angeboten

### POST `/api/waitlist`
Zugriff: `bewerber`. Setzt den Benutzer mit seinen Wünschen auf die Warteliste (Status `wartend`). Alle Felder sind optional:
```json
{ "pref_min_size": 250, "pref_max_size": 400, "wants_water": true, "wants_power": false, "wants_hut": false }
```
→ `201` Eintrag (mit `queue_position`)
Fehler: `400` (Größe 1–10000, `pref_max_size` ≥ `pref_min_size`, Boolean-Felder) · `401` · `403` Vorstand · `409` Pächter · `409` es gibt schon einen offenen Eintrag (`wartend`/`angeboten`). Nach `abgelehnt`/`zurueckgezogen` ist eine neue Bewerbung möglich (Platz am Ende der Schlange).

### GET `/api/waitlist/my`
Zugriff: eingeloggt. Der eigene (jüngste) Eintrag, mit `offered_parcel` bei offenem Angebot und `queue_position` (1 = als Nächstes dran, nur bei `wartend`, sonst `null`).
→ `200` Eintrag oder `null`

### POST `/api/waitlist/3/withdraw`
Zugriff: nur der Besitzer des Eintrags. Kein Body. Eintrag `wartend` oder `angeboten` → `zurueckgezogen` (ein offenes Angebot wird damit frei für andere).
→ `200` Eintrag · Fehler: `401` · `403` fremder Eintrag · `404` · `409` Bewerbung schon abgeschlossen

### POST `/api/waitlist/3/accept`
Zugriff: nur der Bewerber, dem das Angebot gehört. Kein Body.
In **einer Transaktion**: Pachtvertrag anlegen (`start_date` = heute) → `parcels.status = 'verpachtet'` → Rolle `bewerber` → `paechter` → Eintrag `angenommen` (weitere offene Einträge desselben Benutzers → `zurueckgezogen`).
→ `200`
```json
{ "lease": { "id": 17, "parcel_id": 6, "parcel_number": "6", "start_date": "2026-11-30", "end_date": null },
  "parcel": { "id": 6, "number": "6", "...": "...", "status": "verpachtet" },
  "user": { "id": 14, "role": "paechter", "...": "..." } }
```
`user` ersetzt den Benutzer im Frontend (neue Rolle). Fehler: `401` · `403` fremdes Angebot · `404` · `409` kein offenes Angebot · `409` Parzelle nicht mehr frei · `409` Benutzer hat schon einen aktiven Vertrag

### POST `/api/waitlist/3/decline`
Zugriff: nur der Bewerber, dem das Angebot gehört. Kein Body. Eintrag → `abgelehnt`, Parzelle bleibt `frei`.
→ `200` Eintrag · Fehler: `401` · `403` · `404` · `409` kein offenes Angebot

---

## 6. Rechnungen

Migration: `database/migrations/2026-12-03-invoices-paid-at.sql` (`invoices.paid_at`).

### Pächter (eigene Rechnungen)
- `GET /api/mein-garten/rechnungen` · `GET /api/mein-garten/rechnungen/{id}` (`404` auch für fremde Rechnungen)
- `GET /api/mein-garten/rechnungen/{id}/pdf` → PDF; `?download=1` als Anhang

### GET `/api/admin/invoices`
Zugriff: `vorstand`. Optional `?status=offen|bezahlt|storniert|ueberfaellig`, `?year=2026`, `?search=` (Nummer, Name, E-Mail, Parzelle).
→ `200` `{ "invoices": [ { id, number, year, parcel_number, issued_at, due_at, status, paid_at, total, items, tenant_name, tenant_email, overdue } ], "summary": { count, open_total, overdue_total, paid_total } }`
`overdue` = offen und `due_at` vorbei. Fehler: `400` ungültiger Filter · `403`

### PUT `/api/admin/invoices/{id}/status`
Body `{ "status": "bezahlt" | "offen", "paid_at": "2026-12-03" }` (`paid_at` optional, Standard heute, nicht in der Zukunft).
→ `200` Rechnung · Fehler: `400` · `403` · `404` · `409` `cancelled` (stornierte Rechnung)

### GET `/api/admin/invoices/{id}/pdf`
Zugriff: `vorstand`, beliebige Rechnung; `?download=1` als Anhang. · `403` · `404`

---

## 7. Abrechnung

Zugriff: nur `vorstand`. Positionen je Parzelle mit laufendem Pachtvertrag:
Pacht (Größe × `tarif.pacht_pro_m2`), Mitgliedsbeitrag, Wasser und Strom (Verbrauch × Tarif).
Verbrauch im Jahr Y = letzter Zählerstand bis 31.12.Y minus letzter Stand bis 31.12.Y-1 (der neue Stand muss im Jahr Y liegen).
Kein Verbrauch → keine Position. Keine Arbeitsstunden-Strafe. Tarife werden in die Positionen kopiert.
Rechnungsnummer `JJJJ-NNN` (Jahr + dreistellige Parzellennummer, bei Kollision `-2`), Rechnungsdatum heute, fällig nach 30 Tagen.
Pro Parzelle und Jahr höchstens eine nicht stornierte Rechnung (erneutes Abrechnen legt nichts doppelt an).

### GET `/api/admin/billing?year=2026&parcel_id=3`
`year` Standard: aktuelles Jahr (nicht in der Zukunft), `parcel_id` optional (nur diese Parzelle). Schreibt nichts.
→ `200`
```json
{ "year": 2026, "issued_at": "2026-12-04", "due_at": "2027-01-03",
  "tariffs": { "pacht_pro_m2": 0.3, "mitgliedsbeitrag": 30.0, "wasser_pro_m3": 2.5, "strom_pro_kwh": 0.35 },
  "parcels": [ { "parcel_id": 3, "parcel_number": "3", "tenant_id": 3, "tenant_name": "Anna Schulz", "tenant_email": "…",
                 "state": "bereit", "issues": [], "notes": [], "invoice_number": "2026-003", "total": 349.0,
                 "items": [ { "description": "Pacht", "quantity": 250.0, "unit": "m²", "unit_price": 0.3, "amount": 75.0 } ] } ],
  "summary": { "ready": 3, "billed": 0, "incomplete": 1, "total": 475.5 } }
```
`state`: `bereit` · `abgerechnet` (es gibt schon eine Rechnung) · `unvollstaendig` (`issues` nennt den Grund: fehlender Zählerstand für das Jahr oder das Vorjahr, Stand kleiner als der alte).
`notes`: Hinweise, die nicht blockieren, z. B. „Strom: Kein Zähler vorhanden, nicht berechnet“ (Parzelle hat den Anschluss vermerkt, aber keinen Zähler: die Position entfällt, der Rest wird abgerechnet).
Fehler: `400` Jahr ungültig/Zukunft · `403` · `409` `tariff_missing`

### POST `/api/admin/billing`
Body `{ "year": 2026, "parcel_id": 3 }` (beides optional). Legt alle Rechnungen im Zustand `bereit` in **einer Transaktion** an
(Fehler → nichts wird gespeichert) und benachrichtigt jeden Pächter (`notifications.type = 'zahlung'`).
→ `201` `{ "year": 2026, "created": [ { parcel_number, tenant_name, number, total } ], "total": 475.5, "skipped": { "abgerechnet": 0, "unvollstaendig": 1 } }`
Fehler: `400` · `403` · `409` `nothing_to_bill` (nichts bereit; bei `parcel_id` mit dem Grund) · `409` `tariff_missing`

---

## 8. Schwarzes Brett (Pinnwand)

Beitrag in allen Antworten:
```json
{ "id": 1, "title": "Tomaten abzugeben", "body": "Zehn Pflanzen", "category": "verschenken",
  "created_at": "2026-12-01 10:00:00", "author": { "id": 3, "first_name": "Anna", "last_name": "Schulz" } }
```
Kategorien: `tausch` · `verschenken` · `suche` · `sonstiges`

Alle Routen: nur `paechter` und `vorstand` (Gast `401`, Bewerber `403`) – Beiträge enthalten Namen von Mitgliedern.

### GET `/api/posts` · GET `/api/posts/{id}`
Zugriff: `paechter`, `vorstand`. Optional `?category=suche`. → `200` Liste (neueste zuerst) bzw. ein Beitrag · Fehler: `400` unbekannte Kategorie · `404`

### POST `/api/posts`
Zugriff: `paechter`, `vorstand` (Bewerber → `403`). Body `{ "title": "…", "body": "…", "category": "tausch" }` (Titel max. 150, Text max. 5000 Zeichen).
→ `201` Beitrag · Fehler: `400` · `401` · `403`

### PUT `/api/posts/{id}`
Zugriff: Autor oder `vorstand`. Body wie bei POST. → `200` Beitrag · Fehler: `400` · `401` · `403` fremder Beitrag · `404`

### DELETE `/api/posts/{id}`
Zugriff: Autor oder `vorstand` (Moderation). Optionaler Body `{ "reason": "…" }` (max. 500 Zeichen, nur bei Moderation verwendet).
Löscht der Vorstand einen **fremden** Beitrag, bekommt der Autor in derselben Transaktion eine Benachrichtigung
(`type = 'hinweis'`, Titel „Beitrag entfernt: …“, Begründung im Text, Link `/schwarzes-brett`); der Vorgang wird im Log protokolliert.
→ `200` `{ "ok": true, "moderated": true|false }` · Fehler: `400` Begründung zu lang · `401` · `403` fremder Beitrag (kein Vorstand) · `404`

---

## 9. Mein Garten (Pächter)

Alle Routen: `paechter` oder `vorstand` (Gast `401`, Bewerber `403`). Es werden immer nur **eigene** Daten geliefert.

### GET `/api/mein-garten/zaehler`
Eingebaute Zähler der Parzellen mit laufendem Pachtvertrag, mit allen Ständen (älteste zuerst).
→ `200` `[ { "id": 4, "type": "wasser", "number": "W-1004", "parcel_number": "4", "readings": [ { "id": 9, "read_at": "2026-03-01", "value": 812.5 } ] } ]`

### POST `/api/mein-garten/zaehler/{id}/readings`
Body `{ "value": 830.2 }`. Ein Stand pro Zähler und Tag (erneute Eingabe am selben Tag überschreibt).
→ `201` der Zähler wie oben · Fehler: `400` kein Zahlenwert, negativ, größer als 99 999 999,99 oder kleiner als der letzte Stand vor heute · `404` fremder oder unbekannter Zähler

### GET `/api/mein-garten/rechnungen` · GET `/api/mein-garten/rechnungen/{id}`
Eigene Rechnungen mit Positionen, Summe und Bankverbindung des Vereins (`payment`). Fremde Rechnungen → `404`.

### GET `/api/mein-garten/rechnungen/{id}/pdf`
PDF der eigenen Rechnung; `?download=1` als Anhang. Fehler: `404`

### GET `/api/mein-garten/arbeitsstunden`
→ `200` `{ "year": 2026, "hours": 6, "required": 10 }`

---

## 10. Benachrichtigungen

Zugriff: angemeldet (alle Rollen, auch Bewerber). Nur eigene Einträge.

### GET `/api/mein-garten/benachrichtigungen`
→ `200` `{ "reminders": [ { title, body, link, urgent } ], "notifications": [ { id, type, title, body, link, read_at, created_at } ] }`
`reminders` werden berechnet (bald fällige Rechnungen, eigene Gerätebuchungen, Arbeitseinsätze), `notifications` kommen aus der Tabelle (max. 50, neueste zuerst).

### PUT `/api/mein-garten/benachrichtigungen/{id}/read` · PUT `/api/mein-garten/benachrichtigungen/read`
Eine bzw. alle eigenen als gelesen markieren. → `200` `null` · Fehler: `404` fremde oder unbekannte Benachrichtigung

---

## 11. Geräteverleih

Zugriff: `paechter` oder `vorstand`. Jede Änderung liefert die aktuelle Geräteliste zurück.

Gerät: `{ "id": 1, "name": "Rasenmäher", "description": "…", "bookings": [ { "id": 3, "starts_on": "2026-12-08", "ends_on": "2026-12-09", "mine": true } ] }`
(`user_name` an der Buchung nur für den Vorstand)

| Methode | URL | Zugriff | Hinweise |
|---|---|---|---|
| GET | `/api/geraete` | pächter, vorstand | laufende und künftige Buchungen |
| POST | `/api/geraete/{id}/buchungen` | pächter, vorstand | `{ "starts_on", "ends_on" }`, nicht in der Vergangenheit, max. 14 Tage; `409` überschneidet sich; `404` Gerät |
| DELETE | `/api/geraete/buchungen/{id}` | eigene Buchung (Vorstand: jede) | nur nicht vergangene; sonst `404` |
| POST | `/api/geraete` | vorstand | `{ "name" (max. 100), "description" (max. 1000, optional) }` → `201` |
| DELETE | `/api/geraete/{id}` | vorstand | Gerät ausmustern, künftige Buchungen entfallen |

---

## Übersicht

| Methode | URL | Zugriff |
|---|---|---|
| GET | /api/health | öffentlich |
| GET | /api/auth/me | öffentlich |
| POST | /api/auth/register | öffentlich |
| POST | /api/auth/login | öffentlich |
| POST | /api/auth/logout | angemeldet |
| POST | /api/auth/regeln | angemeldet |
| GET | /api/profile | angemeldet |
| PUT | /api/profile | angemeldet |
| PUT | /api/profile/password | angemeldet |
| GET | /api/parcels | öffentlich; `?full=true` nur vorstand |
| GET | /api/parcels/{id} | öffentlich; `?full=true` nur vorstand |
| PUT | /api/parcels/{id} | vorstand |
| POST | /api/parcels/{id}/notifications | vorstand |
| GET | /api/parcels/{id}/arbeitsstunden | vorstand |
| PUT | /api/parcels/{id}/arbeitsstunden | vorstand |
| GET | /api/waitlist | vorstand |
| POST | /api/waitlist/{id}/offer | vorstand |
| POST | /api/waitlist | angemeldet (nur bewerber sinnvoll, sonst 403/409) |
| GET | /api/waitlist/my | angemeldet |
| POST | /api/waitlist/{id}/withdraw | angemeldet (eigener Eintrag) |
| POST | /api/waitlist/{id}/accept | angemeldet (eigenes Angebot) |
| POST | /api/waitlist/{id}/decline | angemeldet (eigenes Angebot) |
| GET | /api/mein-garten/zaehler | pächter, vorstand (eigene) |
| POST | /api/mein-garten/zaehler/{id}/readings | pächter, vorstand (eigene) |
| GET | /api/mein-garten/rechnungen | pächter, vorstand (eigene) |
| GET | /api/mein-garten/rechnungen/{id} | pächter, vorstand (eigene) |
| GET | /api/mein-garten/rechnungen/{id}/pdf | pächter, vorstand (eigene) |
| GET | /api/mein-garten/arbeitsstunden | pächter, vorstand (eigene) |
| GET | /api/mein-garten/benachrichtigungen | angemeldet (eigene) |
| PUT | /api/mein-garten/benachrichtigungen/{id}/read | angemeldet (eigene) |
| PUT | /api/mein-garten/benachrichtigungen/read | angemeldet (eigene) |
| GET | /api/geraete | pächter, vorstand |
| POST | /api/geraete | vorstand |
| DELETE | /api/geraete/{id} | vorstand |
| POST | /api/geraete/{id}/buchungen | pächter, vorstand |
| DELETE | /api/geraete/buchungen/{id} | eigene Buchung / vorstand |
| GET | /api/admin/users | vorstand |
| PUT | /api/admin/users/{id}/role | vorstand |
| POST | /api/admin/users/{id}/block | vorstand |
| POST | /api/admin/users/{id}/unblock | vorstand |
| GET | /api/admin/invoices | vorstand |
| PUT | /api/admin/invoices/{id}/status | vorstand |
| GET | /api/admin/invoices/{id}/pdf | vorstand |
| GET | /api/admin/billing | vorstand |
| POST | /api/admin/billing | vorstand |
| GET | /api/posts | pächter, vorstand |
| GET | /api/posts/{id} | pächter, vorstand |
| POST | /api/posts | pächter, vorstand |
| PUT | /api/posts/{id} | autor, vorstand |
| DELETE | /api/posts/{id} | autor, vorstand (Moderation mit Benachrichtigung) |
