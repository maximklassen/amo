# ParzellenPlaner – API

Passt zu `database/schema.sql` (Tabellen: `users`, `users_data`, `parcels`, `leases`).
Neue Module (Arbeitsstunden, Buchungen, Zähler …) werden hier ergänzt, sobald ihre Tabellen existieren.

## Allgemein

| Regel | Wert |
|---|---|
| Basis-URL | `/api/` (Vite-Proxy → `http://localhost/kleingarten/api/`) |
| URLs | ohne `.php`, IDs im Pfad: `/api/users/5` |
| Format | Request und Response immer JSON, UTF-8 |
| Login | PHP-Session-Cookie (`credentials: 'include'` in `api.js`) |
| CSRF | Bei POST / PUT / DELETE Header `X-CSRF-Token: <token aus login/me>` |
| Datum | `YYYY-MM-DD` |
| Boolean | `true` / `false` (nicht `0` / `1`) |
| Antwort | immer `{ statuscode, error, message, response }` (siehe unten) |

## Antwortformat

**Jede** Antwort hat dieselbe Hülle. Der HTTP-Statuscode wird zusätzlich gesetzt (gleicher Wert wie `statuscode`).

Erfolg:
```json
{ "statuscode": 200, "error": false, "message": "OK", "response": { "id": 5, "...": "..." } }
```
Fehler:
```json
{ "statuscode": 404, "error": true, "message": "Benutzer nicht gefunden", "response": null }
```

| Feld | Typ | Bedeutung |
|---|---|---|
| `statuscode` | int | wie HTTP-Status (200, 201, 400 …) |
| `error` | bool | `true` bei 4xx / 5xx |
| `message` | string | Text für den Benutzer (kann im Frontend direkt angezeigt werden) |
| `response` | object / array / null | die eigentlichen Daten; bei Fehler `null` |

> **In den Endpunkten unten steht bei „→ 200“ nur der Inhalt von `response`.**
> Bei „Fehler“ steht der Statuscode und sinngemäß die `message`.

`api/includes/response.php`
```php
<?php
function send(int $code, bool $error, string $message, $response = null): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'statuscode' => $code,
        'error'      => $error,
        'message'    => $message,
        'response'   => $response,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function json($data, int $code = 200, string $message = 'OK'): void {
    send($code, false, $message, $data);
}

function error(string $message, int $code = 400): void {
    send($code, true, $message);
}
```
Benutzung: `json($user);` · `json($parcel, 201, 'Parzelle angelegt');` · `error('Nicht eingeloggt', 401);`

`frontend/src/api.js` packt die Hülle aus – Seiten bekommen direkt `response` oder einen Fehler mit `message`:
```js
export async function api(path, { method = 'GET', body } = {}) {
  const res = await fetch('/api/' + path, {
    method,
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': sessionStorage.getItem('csrf') ?? '',
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json();
  if (data.error) {
    const err = new Error(data.message);
    err.status = data.statuscode;
    throw err;
  }
  return data.response;
}
```

**Statuscodes:** `200` OK · `201` angelegt · `400` ungültige Eingabe · `401` nicht eingeloggt · `403` keine Berechtigung · `404` nicht gefunden / unbekannte Route · `405` Methode nicht erlaubt · `409` Konflikt · `429` zu viele Versuche

**Rollen:** `bewerber` · `paechter` · `vorstand`

---

## Routing (wie `/api/users/5` ohne `.php` funktioniert)

Alle Anfragen an `/api/...` landen per `.htaccess` in **einer** Datei `api/index.php` (Front Controller).
Die Handler-Dateien sind von außen nicht direkt aufrufbar.

```
kleingarten/
└── api/
    ├── .htaccess
    ├── index.php          ← Router
    ├── includes/          ← db.php, auth.php, csrf.php, response.php
    └── handlers/
        ├── auth/          login.php, logout.php, me.php, register.php
        ├── profile/       get.php, update.php, password.php
        ├── parcels/       list.php, get.php, create.php, update.php, delete.php, release.php
        ├── leases/        list.php, my.php, create.php, terminate.php
        └── users/         list.php, get.php, role.php, delete.php
```

`api/.htaccess`
```apache
RewriteEngine On
RewriteRule ^(?!index\.php$) index.php [QSA,L]
```
(XAMPP: `mod_rewrite` und `AllowOverride All` sind standardmäßig aktiv.)

`api/index.php`
```php
<?php
require __DIR__ . '/includes/response.php';

$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = trim(preg_replace('#^.*?/api/#', '', $path), '/');   // z. B. "users/5"
$method = $_SERVER['REQUEST_METHOD'];

$routes = [
    // Methode, Muster,                          Handler
    ['POST',   'auth/register',                 'auth/register.php'],
    ['POST',   'auth/login',                    'auth/login.php'],
    ['POST',   'auth/logout',                   'auth/logout.php'],
    ['GET',    'auth/me',                       'auth/me.php'],

    ['GET',    'profile',                       'profile/get.php'],
    ['PUT',    'profile',                       'profile/update.php'],
    ['PUT',    'profile/password',              'profile/password.php'],

    ['GET',    'parcels',                       'parcels/list.php'],
    ['POST',   'parcels',                       'parcels/create.php'],
    ['GET',    'parcels/(\d+)',                 'parcels/get.php'],
    ['PUT',    'parcels/(\d+)',                 'parcels/update.php'],
    ['DELETE', 'parcels/(\d+)',                 'parcels/delete.php'],
    ['POST',   'parcels/(\d+)/release',         'parcels/release.php'],

    ['GET',    'leases',                        'leases/list.php'],
    ['POST',   'leases',                        'leases/create.php'],
    ['GET',    'leases/my',                     'leases/my.php'],
    ['PUT',    'leases/(\d+)/terminate',        'leases/terminate.php'],

    ['GET',    'users',                         'users/list.php'],
    ['GET',    'users/(\d+)',                   'users/get.php'],
    ['PUT',    'users/(\d+)/role',              'users/role.php'],
    ['DELETE', 'users/(\d+)',                   'users/delete.php'],
];

$pathFound = false;
foreach ($routes as [$m, $pattern, $handler]) {
    if (!preg_match('#^' . $pattern . '$#', $path, $match)) continue;
    $pathFound = true;
    if ($m !== $method) continue;

    $id   = isset($match[1]) ? (int)$match[1] : null;          // ID aus der URL
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    require __DIR__ . '/handlers/' . $handler;                  // Handler nutzt $id, $body
    exit;
}
$pathFound ? error('Methode nicht erlaubt', 405) : error('Route nicht gefunden', 404);
```

Im Handler sind `$id` und `$body` schon da, z. B. `handlers/users/get.php`:
```php
<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('vorstand');
$stmt = $pdo->prepare('SELECT ... FROM users JOIN users_data ON ... WHERE id = ?');
$stmt->execute([$id]);
$user = $stmt->fetch() ?: error('Benutzer nicht gefunden', 404);
json($user);
```

---

## 1. Auth

### POST `/api/auth/register`
Zugriff: öffentlich. Neuer Benutzer bekommt immer die Rolle `bewerber`.
```json
{ "email": "max@example.com", "password": "test1234",
  "first_name": "Max", "last_name": "Neumann",
  "phone": "0511 123", "street": "Celler Straße 70", "city": "Hannover", "zip": "30161" }
```
`phone`, `street`, `city`, `zip` optional.
→ `201`
```json
{ "id": 17, "email": "max@example.com", "role": "bewerber" }
```
Fehler: `400` Pflichtfeld fehlt / E-Mail ungültig / Passwort < 8 Zeichen / PLZ nicht 5 Ziffern · `409` E-Mail existiert

### POST `/api/auth/login`
Zugriff: öffentlich
```json
{ "email": "anna.schulz@example.com", "password": "test1234" }
```
→ `200`
```json
{ "user": { "id": 3, "email": "anna.schulz@example.com", "role": "paechter",
            "first_name": "Anna", "last_name": "Schulz" },
  "csrf_token": "a1b2c3..." }
```
Fehler: `400` Feld fehlt · `401` E-Mail oder Passwort falsch (immer dieselbe Meldung) · `429` 5 Fehlversuche in 15 Min.

### POST `/api/auth/logout`
Zugriff: eingeloggt → `200` `{ "ok": true }`

### GET `/api/auth/me`
Zugriff: eingeloggt. Wird beim Laden der App aufgerufen (`AuthContext`).
→ `200` gleiches Format wie Login · Fehler: `401`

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
{ "old_password": "test1234", "new_password": "neuesPasswort1" }
```
→ `200` `{ "ok": true }` · Fehler: `400` neues Passwort < 8 Zeichen · `401` altes Passwort falsch

---

## 3. Parzellen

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

PHP-Skizze (`handlers/parcels/list.php`):
```php
$user = currentUser();               // null für Gäste
$full = ($_GET['full'] ?? '') === 'true';
if ($full) requireRole('vorstand');  // 401 / 403, Skript endet hier

foreach ($rows as &$p) {
    if ($user) $p['is_mine'] = $p['tenant_id'] == $user['id'];
    if ($full) $p['tenant'] = $p['tenant_id']
        ? ['user_id' => $p['tenant_id'], 'name' => $p['tenant_name']] : null;
    unset($p['tenant_id'], $p['tenant_name']);
}
```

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

### POST `/api/parcels`
Zugriff: `vorstand`
```json
{ "number": "17", "size_m2": 280, "has_water": true, "has_power": false, "has_hut": false,
  "svg_path": "M429 10 h50 v90 h-50 z" }
```
Status ist immer `frei`. → `201` neue Parzelle · Fehler: `400` · `403` · `409` Nummer existiert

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

### DELETE `/api/parcels/17`
Zugriff: `vorstand` → `200` `{ "ok": true }`
Fehler: `403` · `404` · `409` Parzelle hat Pachtverträge (FK `RESTRICT`)

### POST `/api/parcels/12/release`
Zugriff: `vorstand`. Gekündigte Parzelle nach Vertragsende wieder freigeben. Kein Body.
`parcels.status = 'frei'`; hat der Ex-Pächter keinen anderen aktiven Vertrag → Rolle `bewerber`.
→ `200` Parzelle · Fehler: `403` · `404` · `409` Vertrag läuft noch (`end_date` > heute)

---

## 4. Pachtverträge

### GET `/api/leases/my`
Zugriff: eingeloggt. Eigene Verträge, aktuelle zuerst.
→ `200`
```json
[ { "id": 5, "parcel_id": 5, "parcel_number": "5", "start_date": "2021-03-01", "end_date": null },
  { "id": 15, "parcel_id": 15, "parcel_number": "15", "start_date": "2019-01-01", "end_date": "2021-02-28" } ]
```
Bewerber bekommt `[]`.

### GET `/api/leases`
Zugriff: `vorstand`. Filter optional: `?parcel_id=12`, `?user_id=5`, `?active=true`.
→ `200` Liste wie oben + `user_id`, `name`

### POST `/api/leases`
Zugriff: `vorstand`. Parzelle an Bewerber/Pächter vergeben.
```json
{ "parcel_id": 6, "user_id": 14, "start_date": "2027-01-01" }
```
In **einer Transaktion**: Vertrag anlegen → `parcels.status = 'verpachtet'` → falls `bewerber`, Rolle auf `paechter`.
→ `201` Vertrag
Fehler: `400` · `403` · `404` Parzelle/Benutzer fehlt · `409` Parzelle nicht `frei` · `409` Benutzer hat schon einen aktiven Vertrag

### PUT `/api/leases/13/terminate`
Zugriff: `vorstand` für jeden Vertrag, `paechter` **nur für den eigenen**.
```json
{ "end_date": "2026-12-31" }
```
Setzt `end_date` und `parcels.status = 'gekündigt'`.
→ `200` Vertrag
Fehler: `400` `end_date` ≤ `start_date` · `403` fremder Vertrag (**Demo in Präsentation**) · `404` · `409` schon gekündigt

---

## 5. Mitglieder (Verwaltung)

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

## 6. Warteliste und Parzellenangebote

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

## 7. Rechnungen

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

## 8. Abrechnung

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

## 9. Schwarzes Brett (Pinnwand)

Beitrag in allen Antworten:
```json
{ "id": 1, "title": "Tomaten abzugeben", "body": "Zehn Pflanzen", "category": "verschenken",
  "created_at": "2026-12-01 10:00:00", "author": { "id": 3, "first_name": "Anna", "last_name": "Schulz" } }
```
Kategorien: `tausch` · `verschenken` · `suche` · `sonstiges`

### GET `/api/posts` · GET `/api/posts/{id}`
Zugriff: öffentlich. Optional `?category=suche`. → `200` Liste (neueste zuerst) bzw. ein Beitrag · Fehler: `400` unbekannte Kategorie · `404`

### POST `/api/posts`
Zugriff: `paechter`, `vorstand` (Bewerber → `403`). Body `{ "title": "…", "body": "…", "category": "tausch" }` (Titel max. 150 Zeichen).
→ `201` Beitrag · Fehler: `400` · `401` · `403`

### PUT `/api/posts/{id}`
Zugriff: Autor oder `vorstand`. Body wie bei POST. → `200` Beitrag · Fehler: `400` · `401` · `403` fremder Beitrag · `404`

### DELETE `/api/posts/{id}`
Zugriff: Autor oder `vorstand` (Moderation). Optionaler Body `{ "reason": "…" }` (max. 500 Zeichen, nur bei Moderation verwendet).
Löscht der Vorstand einen **fremden** Beitrag, bekommt der Autor in derselben Transaktion eine Benachrichtigung
(`type = 'hinweis'`, Titel „Beitrag entfernt: …“, Begründung im Text, Link `/schwarzes-brett`); der Vorgang wird im Log protokolliert.
→ `200` `{ "ok": true, "moderated": true|false }` · Fehler: `400` Begründung zu lang · `401` · `403` fremder Beitrag (kein Vorstand) · `404`

---

## Übersicht

| Methode | URL | Zugriff |
|---|---|---|
| POST | /api/auth/register | öffentlich |
| POST | /api/auth/login | öffentlich |
| POST | /api/auth/logout | eingeloggt |
| GET | /api/auth/me | eingeloggt |
| GET | /api/profile | eingeloggt |
| PUT | /api/profile | eingeloggt |
| PUT | /api/profile/password | eingeloggt |
| GET | /api/parcels | öffentlich; `?full=true` nur vorstand |
| GET | /api/parcels/{id} | öffentlich; `?full=true` nur vorstand |
| POST | /api/parcels | vorstand |
| PUT | /api/parcels/{id} | vorstand |
| DELETE | /api/parcels/{id} | vorstand |
| POST | /api/parcels/{id}/release | vorstand |
| GET | /api/leases/my | eingeloggt |
| GET | /api/leases | vorstand |
| POST | /api/leases | vorstand |
| PUT | /api/leases/{id}/terminate | vorstand / eigener Pächter |
| GET | /api/waitlist | vorstand |
| POST | /api/waitlist/{id}/offer | vorstand |
| POST | /api/waitlist | bewerber |
| GET | /api/waitlist/my | eingeloggt |
| POST | /api/waitlist/{id}/withdraw | eingeloggt (eigener Eintrag) |
| POST | /api/waitlist/{id}/accept | eingeloggt (eigenes Angebot) |
| POST | /api/waitlist/{id}/decline | eingeloggt (eigenes Angebot) |
| GET | /api/mein-garten/rechnungen/{id}/pdf | pächter (eigene) |
| GET | /api/admin/invoices | vorstand |
| PUT | /api/admin/invoices/{id}/status | vorstand |
| GET | /api/admin/invoices/{id}/pdf | vorstand |
| GET | /api/admin/billing | vorstand |
| POST | /api/admin/billing | vorstand |
| GET | /api/admin/users | vorstand |
| PUT | /api/admin/users/{id}/role | vorstand |
| POST | /api/admin/users/{id}/block | vorstand |
| POST | /api/admin/users/{id}/unblock | vorstand |
| GET | /api/posts | öffentlich |
| GET | /api/posts/{id} | öffentlich |
| POST | /api/posts | pächter, vorstand |
| PUT | /api/posts/{id} | autor, vorstand |
| DELETE | /api/posts/{id} | autor, vorstand (Moderation mit Benachrichtigung) |
