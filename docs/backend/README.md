# Backend – Dokumentation

JSON-API des ParzellenPlaners in **PHP 8.2+** ohne Framework. Wenige, bewusst gewählte Bibliotheken:

| Paket | Zweck |
|---|---|
| `nikic/fast-route` | Routing (URL → Controller-Methode) |
| `vlucas/phpdotenv` | `.env` laden |
| `dompdf/dompdf` | Rechnungen als PDF |
| `phpunit/phpunit` (dev) | Tests |

Alle Endpunkte mit Beispielen: [../API.md](../API.md) · Sicherheitsanforderungen und Prüfung: [../SECURITY.md](../SECURITY.md).

---

## 1. Schnellstart

```bash
cd backend
php composer.phar install        # oder: composer install
cp .env.example .env             # Datenbank-Zugang eintragen, APP_KEY erzeugen
```

Datenbank (MySQL/MariaDB, z. B. XAMPP): `database/schema.sql` und danach `database/seed.sql` importieren
(phpMyAdmin → Importieren oder `mysql -u root < database/schema.sql`).
**Achtung:** `schema.sql` löscht alle Tabellen und legt sie neu an.

```bash
composer start                   # = php -S localhost:8000 -t public
curl http://localhost:8000/api/health
```

Testkonten aus `seed.sql` (Passwort jeweils `Test1234!`, **nur für die Entwicklung**):

| Rolle | E-Mail |
|---|---|
| vorstand | `klaus.meier@example.com`, `sabine.krueger@example.com` |
| paechter | `anna.schulz@example.com` (muss die Gartenordnung noch bestätigen), `ali.yilmaz@example.com`, … |
| bewerber | `max.neumann@example.com`, `sofia.rossi@example.com`, `daniel.schmidt@example.com` |

### Tests

```bash
composer test                    # = vendor/bin/phpunit (SQLite im Speicher, keine MySQL nötig)
vendor/bin/phpunit tests/Http/PostsTest.php
```

---

## 2. Ordnerstruktur

```
backend/
├── bin/                 Hilfsskripte (invoice-demo.php: Beispiel-PDF erzeugen)
├── config/              Konfiguration als PHP-Arrays, Werte aus .env (app, auth, database, invoice)
├── database/
│   ├── schema.sql       komplettes Schema (MySQL, InnoDB, utf8mb4)
│   ├── seed.sql         Beispieldaten für die Entwicklung
│   └── migrations/      Änderungen für bestehende Datenbanken (bei frischem schema.sql nicht nötig)
├── public/              einziger Ordner, der vom Webserver ausgeliefert wird
│   ├── index.php        Front Controller: startet die Anwendung, übergibt den Request an den Kernel
│   └── .htaccess        alles außer echten Dateien → index.php; Punkt-Dateien gesperrt
├── routes/api.php       alle Routen mit ihrer Middleware
├── src/
│   ├── Auth/            Auth: Registrierung, Login, Logout, angemeldeter Benutzer
│   ├── Controllers/     ein Controller je Fachbereich (dünn: prüfen, delegieren, antworten)
│   ├── Core/            Application (Start), Container (DI), Config, Env
│   ├── Database/        Connection: PDO-Hülle (Prepared Statements, Transaktionen, Helfer)
│   ├── Http/            Kernel, Router, Request, Response, Session, CSRF, Middleware
│   ├── Pdf/             Rechnungsmodell (Invoice, InvoiceItem, Money) und PDF-Erzeugung
│   ├── Repositories/    SQL-Zugriffe je Tabelle bzw. Fachbereich
│   ├── Services/        Geschäftslogik über mehrere Tabellen (Abrechnung, Warteliste, Erinnerungen)
│   └── Support/         Validator, Logger, Path
├── storage/             Logs und erzeugte PDFs (nicht öffentlich, nicht in Git)
├── templates/           invoice.php: HTML-Vorlage für das Rechnungs-PDF
└── tests/               PHPUnit-Tests (SQLite im Speicher)
```

---

## 3. Ablauf einer Anfrage

```
public/index.php
  └─ Application::boot()        .env + config/ laden, PHP einrichten, Dienste im Container registrieren
      └─ Kernel::handle(Request::capture())
          ├─ OPTIONS → 204 (CORS-Preflight)
          ├─ Router::match()     404 / 405 (mit Allow-Header)
          ├─ Middleware-Kette    CsrfMiddleware → Auth/Paechter/VorstandMiddleware
          ├─ Controller-Methode  bekommt den Request (Autowiring der Konstruktor-Abhängigkeiten)
          ├─ Rückgabe → Response (Array/JsonSerializable/null werden zu 200 mit Hülle)
          ├─ HttpException → JSON-Fehler mit passendem Status (403/429 werden als Sicherheitsereignis geloggt)
          ├─ jede andere Ausnahme → 500 „Interner Serverfehler“ (Details nur im Log bzw. bei APP_DEBUG)
          └─ withBrowserHeaders(): CORS (nur FRONTEND_URL) und Sicherheits-Header an jeder Antwort
```

### Antwortformat

Jede Antwort hat die Hülle `{ statuscode, error, message, response }` (`Response::success()` / `Response::failure()`).
Controller geben meist einfach ein Array zurück; `Response::success($data, 201, 'Angelegt')` für andere Statuscodes.
Fehler werden **geworfen**, nicht zurückgegeben:

```php
throw HttpException::notFound('Beitrag nicht gefunden');            // 404
throw HttpException::forbidden();                                   // 403
throw HttpException::conflict('has_tenant', 'Parzelle ist verpachtet'); // 409 mit Fehlercode
throw HttpException::validation(['zip' => 'Bitte 5 Ziffern angeben']);  // 400 mit Feldfehlern
```

---

## 4. Wichtige Bausteine

### Container (`Core/Container.php`)
Minimaler DI-Container mit Autowiring: Konstruktor-Parameter mit Klassentyp werden automatisch erzeugt.
In `Application::registerServices()` stehen nur Dienste, die Konfiguration brauchen (Connection, Logger, Session, InvoicePdf, Router).
`share(Csrf::class, Auth::class)` sorgt dafür, dass Middleware und Controller innerhalb einer Anfrage **denselben** Auth-Zustand sehen.

### Router und Routen (`routes/api.php`)
```php
$r->group('/admin/users', [VorstandMiddleware::class], function (Router $r): void {
    $r->get('', [UserAdminController::class, 'index']);
    $r->put('/{id:\d+}/role', [UserAdminController::class, 'changeRole']);
});
```
Gruppen sind verschachtelbar, Präfixe und Middleware werden addiert. IDs immer mit `{id:\d+}` einschränken.

### Middleware (`Http/Middleware/`)

| Klasse | Wirkung |
|---|---|
| `CsrfMiddleware` | an der Gruppe `/api`: POST/PUT/PATCH/DELETE brauchen `X-CSRF-Token` (sonst 403) |
| `AuthMiddleware` | angemeldet, sonst 401; legt den Benutzer in `$request->attribute('user')` |
| `PaechterMiddleware` | angemeldet + Rolle `paechter` oder `vorstand` (401 / 403) |
| `VorstandMiddleware` | angemeldet + Rolle `vorstand` (401 / 403) |

Die Rollen-Middleware erbt von `AuthMiddleware` (über `RoleMiddleware`) – eine zusätzliche `AuthMiddleware` davor ist unnötig.
**Besitzprüfungen** (eigene Rechnung, eigener Beitrag, eigenes Angebot) gehören in Controller/Service: Abfragen filtern nach `user_id`.

### Auth und Session (`Auth/Auth.php`, `Http/NativeSession.php`, `Http/Csrf.php`)
- Passwörter: bcrypt (`AUTH_BCRYPT_COST`, Standard 12), automatischer Rehash beim Login.
- Login-Sperre: 5 Fehlversuche je E-Mail bzw. 20 je IP in 15 Minuten (`login_attempts`), danach 429.
- Session: Cookie HttpOnly, SameSite=Lax, Secure bei HTTPS, Strict Mode; neue Session-ID bei Login/Registrierung/Passwortwechsel/Logout.
- Inaktivität: nach `SESSION_IDLE_MINUTES` (120) abgemeldet. Gesperrte oder gelöschte Konten verlieren die Sitzung sofort.
- Die Rolle wird bei jeder Anfrage frisch aus der Datenbank gelesen (`Auth::user()`).
- CSRF-Token: 32 Zufallsbytes in der Session, Vergleich mit `hash_equals`, rotiert bei Login/Logout.

### Datenbank (`Database/Connection.php`)
- Verbindet erst beim ersten Zugriff; nur Prepared Statements (`ATTR_EMULATE_PREPARES = false`).
- Helfer: `select`, `first`, `scalar`, `execute`, `insert`, `update`, `delete`, `upsert`, `transaction` (verschachtelbar).
- Tabellen-/Spaltennamen in den Helfern werden geprüft und gequotet, Werte immer gebunden.
- **Regel:** Benutzereingaben nie in SQL-Text einsetzen, immer als Parameter (`:name`).

### Validierung (`Support/Validator.php`)
```php
$data = $this->validator->validated($request->body(), [
    'title'    => ['required', 'string', 'max:150'],
    'category' => ['required', 'string', 'in:tausch,verschenken,suche,sonstiges'],
    'hours'    => ['required', 'min_value:0', 'max_value:999'],
]);
```
Texte werden getrimmt, leere Werte werden `null`, **nicht aufgeführte Felder werden verworfen** (Schutz vor Mass Assignment).
Regeln: `required, string, email, int, bool, min:n, max:n, max_bytes:n, min_value:n, max_value:n, zip, phone, in:a,b, strong_password, lowercase, no_trim`.

### Logging (`Support/Logger.php`)
Datei `storage/logs/app.log` (`LOG_PATH`, `LOG_LEVEL`). Der Kernel loggt unerwartete Fehler und Sicherheitsereignisse
(falscher Login, 403, 429) mit IP, Pfad und Benutzer-ID; E-Mails nur maskiert, nie Passwörter.
Fachliche Ereignisse (Abrechnung, Rollenwechsel, Moderation auf der Pinnwand) loggen die Controller selbst.

### PDF-Rechnungen (`Pdf/`, `templates/invoice.php`)
`Invoice` + `InvoiceItem` (Beträge in Cent, `Money`) → `InvoicePdf::response()` rendert die Vorlage mit dompdf
(PHP und Remote-Zugriffe in dompdf aus, `chroot` auf das Backend). Absenderdaten aus `INVOICE_*` in `.env`.
Beispiel: `php bin/invoice-demo.php` → `storage/invoices/Rechnung-DEMO-1.pdf`.

---

## 5. Fachbereiche

| Bereich | Controller | Repository / Service | Tabellen |
|---|---|---|---|
| Anmeldung, Profil | `AuthController`, `ProfileController` | `Auth`, `UserRepository`, `LoginAttemptRepository` | `users`, `users_data`, `login_attempts` |
| Parzellen | `ParcelController` | `ParcelRepository`, `MeterRepository` | `parcels`, `leases`, `meters` |
| Warteliste | `WaitlistController` | `WaitlistService`, `WaitlistRepository` | `waitlist`, `leases`, `notifications` |
| Zähler | `MetersController` | – (SQL im Controller) | `meters`, `meter_readings` |
| Rechnungen (Pächter) | `InvoiceController` | – | `invoices`, `invoice_items` |
| Rechnungen (Vorstand) | `InvoiceAdminController` | `InvoiceRepository` | `invoices`, `invoice_items` |
| Abrechnung | `BillingController` | `BillingService`, `SettingsRepository` | `invoices`, `settings`, `meter_readings` |
| Mitglieder | `UserAdminController` | `UserRepository` | `users` |
| Arbeitsstunden | `WorkHoursController` | `SettingsRepository` | `work_hours`, `settings` |
| Benachrichtigungen | `NotificationController` | `Reminders` | `notifications`, `work_tasks`, `work_signups` |
| Geräteverleih | `EquipmentController` | – | `equipment`, `equipment_bookings` |
| Schwarzes Brett | `PostController` | `PostRepository` | `posts`, `notifications` |

Tarife und Pflichtstunden stehen in `settings` (`tarif.pacht_pro_m2`, `tarif.mitgliedsbeitrag`, `tarif.wasser_pro_m3`,
`tarif.strom_pro_kwh`, `arbeit.pflichtstunden`).

---

## 6. Konfiguration (`.env`)

| Variable | Bedeutung |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production` / `false` im Betrieb (Debug gibt Ausnahme-Details in der Antwort aus) |
| `APP_URL`, `FRONTEND_URL` | `FRONTEND_URL` ist die **einzige** Herkunft, die CORS-Header bekommt |
| `APP_TIMEZONE` | Standard `Europe/Berlin` |
| `DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mysql` oder `sqlite` |
| `AUTH_BCRYPT_COST` | 12 im Betrieb, 4 nur für Tests |
| `SESSION_NAME`, `SESSION_IDLE_MINUTES`, `SESSION_SECURE` | Cookie-Name, Inaktivitäts-Timeout, Secure-Flag (leer = automatisch bei HTTPS) |
| `LOG_PATH`, `LOG_LEVEL` | Logdatei und Mindest-Level |
| `INVOICE_*` | Absender, Bankverbindung, Logo für Rechnungen |

---

## 7. Neuen Endpunkt hinzufügen (Checkliste)

1. **Route** in `routes/api.php` mit passender Middleware (`AuthMiddleware` / `PaechterMiddleware` / `VorstandMiddleware`).
2. **Controller-Methode**: Eingaben mit `Validator::validated()` prüfen, Besitz prüfen (`user_id` des Angemeldeten), Fehler als `HttpException` werfen.
3. **SQL** in ein Repository, Werte immer als Parameter; mehrere Schreibvorgänge in `$db->transaction()`.
4. **Test** in `tests/Http/` (Basisklasse `ApiTestCase`: `loginAs()`, `call()`), mindestens: Gast 401, falsche Rolle 403, fremder Datensatz 403/404, ungültige Eingabe 400, CSRF fehlt 403.
5. **Doku** in `docs/API.md` (Abschnitt + Übersichtstabelle) und ggf. `frontend/src/api/api.js`.

---

## 8. Tests

`tests/Auth/AuthTestCase.php` legt eine SQLite-Datenbank im Speicher mit den nötigen Tabellen an;
`tests/Http/ApiTestCase.php` schickt Anfragen durch die **echte** Kette (Routen, Middleware, Controller) – nur Session und Datenbank
bleiben zwischen den Anfragen erhalten (wie Browser-Cookie und Server). Die Tests brauchen keine MySQL-Instanz.

| Ordner | Inhalt |
|---|---|
| `tests/Core` | Container, Config, Env |
| `tests/Database` | Connection-Helfer, Platzhalter, Settings |
| `tests/Auth` | Login, Sperren, Session, Passwörter |
| `tests/Http` | alle Endpunkte (Rechte, Validierung, Fachlogik), Kernel (Header, CORS, Logging), Router, Middleware |
| `tests/Pdf` | Rechnungsmodell und PDF-Erzeugung |
| `tests/Support` | Validator |

---

## 9. Betrieb (Deployment)

- Document Root **nur** auf `backend/public` setzen (sonst wären `.env`, `storage/`, `src/` erreichbar).
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, eigenes `APP_KEY`, richtige `FRONTEND_URL`.
- HTTPS erzwingen und HSTS im Webserver setzen; das Session-Cookie wird dann automatisch `Secure`.
- `seed.sql` **nicht** im Betrieb einspielen (alle Testkonten haben dasselbe Passwort).
- `storage/` muss für PHP beschreibbar sein (Logs, PDFs).
- `composer install --no-dev --optimize-autoloader`.
