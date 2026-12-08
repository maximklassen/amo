# Sicherheitsanforderungen und Prüfbericht (ParzellenPlaner)

Stand: 07.12.2026 (Endpunkt-Audit ergänzt, Abschnitt 6) · Grundlage für den Abschnitt „Web-Sicherheit“ der Abschlusspräsentation.

## 1. Vorgehen

1. **Recherche:** OWASP Top 10 (2021) als Risikoliste, OWASP ASVS 4.0 (Kapitel Sitzung, Authentifizierung, Zugriffskontrolle, Eingaben) und die OWASP Cheat Sheets (Password Storage, CSRF Prevention, Session Management) als Anforderungsquelle.
2. **Anforderungskatalog** (Abschnitt 2): jede Anforderung hat eine Nummer, das Risiko, das sie abdeckt, und eine Prüfmethode.
3. **Prüfung** (Abschnitt 3): Code-Durchsicht, automatische Tests (`composer test`), Abhängigkeits-Scan. Jede Zeile nennt den Beleg.
4. **Offene Punkte** (Abschnitt 4) mit Priorität; daraus entsteht die Aufgabenliste.

Status: ✅ erfüllt und belegt · ⚠️ teilweise / nur für die Entwicklung · ❌ offen · ➖ nicht relevant.

## 2. Anforderungen, Maßnahmen und Status

### A. Zugriffskontrolle (OWASP A01)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-01 | Jede Rechteprüfung geschieht auf dem Server, nie nur im Frontend | `AuthMiddleware`, `PaechterMiddleware`, `VorstandMiddleware` an den Routen (`routes/api.php`); das Frontend (`ProtectedRoute`) ist nur Komfort | `MiddlewareTest` (Gast 401, falsche Rolle 403) | ✅ |
| S-02 | Zugriff auf fremde Datensätze ist ausgeschlossen (IDOR) | Abfragen filtern immer nach `user_id` des Angemeldeten (Rechnungen, Zähler, Benachrichtigungen); Wartelisten-Aktionen prüfen den Besitzer (403) | `WaitlistTest` (fremdes Angebot → 403), Code-Durchsicht der Controller | ✅ |
| S-03 | Die Rolle kommt aus der Datenbank, nicht aus Sitzung oder Client | `Auth::user()` liest die Rolle bei jeder Anfrage neu | `AuthTest::testRoleChangeInDatabaseAppliesOnNextRequest` | ✅ |
| S-04 | Registrierung kann keine Rolle setzen (Mass Assignment) | Der Validator verwirft unbekannte Felder; neue Konten sind immer `bewerber` | `AuthTest::testRegisterAlwaysGivesRoleBewerber` | ✅ |
| S-05 | Daten mit erweiterten Rechten (Pächter einer Parzelle) nur für den Vorstand | `GET /parcels?full=true` prüft die Rolle im Controller (401/403) | `ParcelsTest` | ✅ |
| S-07 | Personenbezogene Daten nur für Berechtigte (Datensparsamkeit) | Schwarzes Brett (Namen der Autoren) nur für Pächter und Vorstand statt öffentlich | `PostsTest::testGuestCanNeitherReadNorWrite`, `testBewerberHasNoAccess` | ✅ |
| S-08 | Jede Route hat die richtige Mindestberechtigung, keine Route ist vergessen | Zugriffsmatrix aller 50 Routen als Test; eine neue Route ohne Eintrag lässt den Test scheitern | `EndpointAccessTest` (151 Prüfungen) | ✅ |
| S-06 | Fehlende Anmeldung (401) und fehlende Berechtigung (403) werden unterschieden | `RoleMiddleware` | `MiddlewareTest::testRoleMiddlewareGivesGuest401NotForbidden` | ✅ |

### B. Authentifizierung und Sitzung (OWASP A02, A07)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-10 | Passwörter nur als starker, gesalzener Hash | `password_hash` mit bcrypt, Aufwand 12; Hash wird bei höherem Aufwand automatisch erneuert; Hash wird nie ausgegeben | `AuthTest::testRegisterStoresOnlyAHashNeverThePassword`, `testUserDoesNotExposePasswordHash`, `testHashIsUpgradedWhenCostChanges` | ✅ |
| S-11 | Passwortrichtlinie: mind. 8 Zeichen, Groß- und Kleinbuchstabe, Ziffer, Sonderzeichen; max. 72 Byte (bcrypt-Grenze) | Validatorregel `strong_password` bei Registrierung und Passwortwechsel | `ValidatorTest::testStrongPasswordRule`, `AuthFlowTest::testRegisterRejectsWeakPasswords` | ✅ |
| S-12 | Anmeldung ist gegen Brute Force begrenzt | 5 Fehlversuche je E-Mail und 20 je IP in 15 Minuten, danach 429 mit `Retry-After`; Zähler in `login_attempts` | `AuthTest::testLockout*` (3 Tests) | ✅ |
| S-13 | Der Passwortwechsel ist gegen Raten des alten Passworts begrenzt | 5 Fehlversuche je Benutzer in 15 Minuten, nur der Passwortwechsel wird gesperrt (kein Aussperren des Kontos) | `AuthTest::testPasswordChange*` (5 Tests), `ProfileTest` | ✅ |
| S-14 | Keine Rückschlüsse, ob eine E-Mail existiert (Login) | gleiche Fehlermeldung und Dummy-Hash bei unbekannter E-Mail | `AuthTest::testWrongPasswordAndUnknownEmailGiveIdenticalError` | ✅ |
| S-15 | Registrierung verrät nicht, ob eine E-Mail existiert | Registrierung antwortet 409 „E-Mail bereits registriert“ | bewusst akzeptiert (Komfort), siehe Abschnitt 4, Punkt 4 | ⚠️ |
| S-16 | Session-Fixation verhindern | `session_regenerate_id(true)` bei Registrierung, Login, Passwortwechsel und Logout; `use_strict_mode` | `AuthTest::testLoginRegeneratesSessionIdAndRotatesCsrfToken` | ✅ |
| S-17 | Sichere Cookie-Eigenschaften | `HttpOnly`, `SameSite=Lax`, `Secure` (automatisch bei HTTPS), kein Session-ID in der URL, Cookie endet mit dem Browser | Code `NativeSession`; Secure nur auf HTTPS prüfbar | ✅ (Secure ⚠️ bis HTTPS) |
| S-18 | Sitzung endet bei Inaktivität und beim Abmelden | 120 Minuten Inaktivität; Logout leert die Sitzung, rotiert Session-ID und CSRF-Token; gelöschtes Konto = sofort abgemeldet | `AuthTest::testIdleTimeoutEndsSession`, `testLogoutEndsSession…`, `testDeletedAccountLogsOutImmediately` | ✅ |
| S-19 | Gesperrte Konten haben sofort keinen Zugang mehr | `users.blocked_at`: Login → 403 (erst nach korrektem Passwort), offene Sitzung endet bei der nächsten Anfrage; Vorstand kann sich nicht selbst sperren oder herabstufen; Rollen- und Sperr-Änderungen werden geloggt | `UserAdminTest` (11 Tests) | ✅ |

### C. Eingaben, Injection und Ausgaben (OWASP A03)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-20 | SQL-Injection ausschließen | ausschließlich Prepared Statements mit echter Vorbereitung (`ATTR_EMULATE_PREPARES = false`); Spaltennamen in `insert/update` werden maskiert; keine Benutzereingabe wird in SQL-Text eingesetzt | Durchsicht aller SQL-Strings (`grep`), `PlaceholderTest` | ✅ |
| S-21 | Alle Eingaben serverseitig prüfen (Whitelist, Typ, Länge) | `Validator` je Endpunkt (Typen, Längen, `in:`, Zahlenbereiche, Booleans); Fehler als 400 mit Feldmeldungen | `ValidatorTest`, Endpunkt-Tests | ✅ |
| S-22 | Cross-Site-Scripting (XSS) verhindern | React maskiert Ausgaben; im Frontend kein `dangerouslySetInnerHTML`, `innerHTML` oder `eval` (Suche ohne Treffer); API liefert nur JSON mit `nosniff` | `grep` über `frontend/src` | ✅ |
| S-23 | Fremdtext in PDFs wird maskiert | Rechnungs-Template maskiert jede Ausgabe mit `htmlspecialchars`; dompdf: `isPhpEnabled=false`, `isRemoteEnabled=false` (keine Zugriffe auf fremde Server, SSRF), `chroot` | `tests/Pdf/*`, Code `InvoicePdf::options()` | ✅ |
| S-24 | Header-Injection über Dateinamen verhindern | Dateinamen für Downloads nur aus `[A-Za-z0-9._-]` | `Response::pdf`, `InvoicePdf::filename` (Tests) | ✅ |
| S-25 | Texte aus dem „Schwarzen Brett“ nicht als HTML rendern, Länge begrenzen | React gibt Titel/Text als Text aus; Titel max. 150, Text max. 5000, Begründung max. 500 Zeichen | `PostsTest::testBodyLengthIsLimited`, `grep dangerouslySetInnerHTML` | ✅ |

### D. CSRF, CORS und Browser-Schutz (OWASP A05, A08)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-30 | Jede ändernde Anfrage braucht ein CSRF-Token | `CsrfMiddleware` (Header `X-CSRF-Token`, Vergleich mit `hash_equals`); Token rotiert bei Login/Logout/Registrierung | `MiddlewareTest::testCsrf*` (6 Tests), `AuthFlowTest`, `EndpointAccessTest::testWritesWithoutCsrfTokenAreRejected` (alle 28 ändernden Routen) | ✅ |
| S-31 | Zusätzlich `SameSite` für das Session-Cookie | `Lax` (siehe S-17) | Code | ✅ |
| S-32 | CORS erlaubt nur die eigene Frontend-Herkunft | Herkunft kommt aus `FRONTEND_URL`; nur diese Herkunft bekommt `Access-Control-Allow-Origin` (mit Credentials), fremde Herkünfte bekommen keine CORS-Header; gilt auch für Fehlerantworten und Preflight | `KernelTest::testCors*`, `testPreflight…` | ✅ |
| S-33 | Sicherheits-Header an allen Antworten | `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`, `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` (PDF: eigenes `Cache-Control`, `SAMEORIGIN`, ohne CSP). HSTS setzt der Webserver bei HTTPS (S-70) | `KernelTest::testEveryResponseHasSecurityHeaders`, `testPdfKeeps…`; `curl -I` | ✅ |

### E. Konfiguration und Geheimnisse (OWASP A05)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-40 | Keine Geheimnisse im Repository | `backend/.env` in `.gitignore`, nur `.env.example` eingecheckt; `frontend/.env` enthält nur `VITE_API_URL` | `git ls-files` | ✅ |
| S-41 | Fehlerdetails nicht nach außen | `APP_DEBUG` ist ohne Angabe aus; 500er liefern nur „Interner Serverfehler“, Details nur im Log | `KernelTest::testUnexpectedExceptionBecomes500WithoutDetailsAndIsLogged` | ✅ |
| S-42 | Nur `backend/public` ist vom Web erreichbar; `storage`, `.env`, `src` nicht | `.htaccess` (`Options -Indexes`, Punkt-Dateien gesperrt); PDF-Ablage `storage/invoices` wird nur über einen Controller mit Rechteprüfung ausgeliefert | Deployment-Prüfung: `curl /.env` → 403/404 | ⚠️ (Document Root beim Deployment) |
| S-43 | Keine Test-Zugangsdaten im Betrieb | `seed.sql`: alle Konten haben das Passwort `Test1234!` (Vorstand eingeschlossen) | nur Entwicklung, im Betrieb andere Daten | ⚠️ |
| S-44 | Keine Entwicklungswerkzeuge im Betrieb | `composer-setup.php` entfernt; `backend/composer.phar` liegt außerhalb von `public/` und ist per URL nicht erreichbar | beim Deployment nicht mitkopieren | ⚠️ |

### F. Abhängigkeiten (OWASP A06, A08)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-50 | Bekannte Schwachstellen in Paketen vermeiden | Frontend: `npm audit` → 0 Schwachstellen (07.12.2026) | `npm audit` | ✅ |
| S-51 | PHP-Pakete geprüft und gesperrt | `composer.lock` enthält alle Pakete (auch `dompdf/dompdf`); `composer audit` → keine Schwachstellen (07.12.2026) | `composer audit` | ✅ |

### G. Protokollierung (OWASP A09)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-60 | Unerwartete Fehler werden protokolliert, ohne Geheimnisse | `Logger` schreibt nach `storage/logs` (nicht öffentlich); Passwörter und Request-Bodies werden nicht geloggt | `KernelTest`, Code | ✅ |
| S-62 | Keine sensiblen Daten in der Browser-Konsole | `console.log` der Registrierungsdaten (inkl. Passwort) entfernt | `grep console.log frontend/src` | ✅ |
| S-63 | Moderation ist nachvollziehbar | Löschen fremder Pinnwand-Beiträge durch den Vorstand wird geloggt (Beitrag, Autor, Moderator), der Autor wird benachrichtigt | `PostsTest::testVorstandDeletesForeignPostAndAuthorIsNotified` | ✅ |
| S-61 | Sicherheitsereignisse sind nachvollziehbar | `Kernel` schreibt Warnungen ins Log: fehlgeschlagener Login und Passwortwechsel, Sperren (429), verweigerter Zugriff (403, auch ungültiges CSRF-Token) mit Zeit, IP, Pfad und Benutzer-ID; E-Mail nur maskiert (`a***@example.de`), nie Passwörter | `KernelTest::testSecurityEventsAreLoggedWithoutSecrets`, `testOrdinaryErrorsAreNotLoggedAsSecurityEvents` | ✅ |

### H. Transport und Betrieb (OWASP A02)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-70 | Alles läuft über HTTPS, HSTS gesetzt | Cookie wird bei HTTPS automatisch `Secure`; HTTPS und HSTS sind Sache des Webservers im Betrieb | im Deployment prüfen | ⚠️ |

### I. Geschäftslogik und Integrität (OWASP A04)

| Nr. | Anforderung | Maßnahme im Projekt | Beleg / Prüfung | Status |
|---|---|---|---|---|
| S-80 | Mehrstufige Vorgänge sind atomar | Angebot annehmen = eine Transaktion (Vertrag, Parzelle „verpachtet“, Rolle, Eintrag); Zeilensperren (`FOR UPDATE`) gegen gleichzeitige Anfragen | `WaitlistTest` (Rollback), Code `WaitlistService` | ✅ |
| S-81 | Zustandsregeln werden serverseitig erzwungen | Statuswechsel nur gültig (z. B. keine zwei Angebote für eine Parzelle, „frei“ nur ohne Pächter), sonst 409 | `WaitlistTest`, `ParcelUpdateTest` | ✅ |
| S-82 | Missbrauch durch Massenanfragen begrenzen | Login, Passwortwechsel und Registrierung (10 je IP und Stunde) sind begrenzt; übrige Endpunkte nur hinter Anmeldung, ohne eigenes Rate-Limit | `AuthFlowTest::testRegistrationsPerIpAreLimited`; Rest siehe Abschnitt 4, Punkt 2 | ⚠️ |
| S-83 | Fehler haben den passenden HTTP-Status (Clients, Proxys und Monitoring erkennen sie) | `MetersController` nutzt `HttpException` (400/404) und `201` statt Fehlerhülle mit HTTP 200 | `MetersTest` | ✅ |
| S-84 | Rechnungen sind nur für Besitzer und Vorstand abrufbar | Pächter-Abfragen filtern nach `user_id` (fremde Rechnung → 404, Nummern nicht erratbar); Admin-Routen nur Vorstand; Statuswechsel werden geloggt, stornierte Rechnungen sind gesperrt | `InvoiceAdminTest` | ✅ |
| S-86 | Eingaben passen immer in die Datenbank (sonst 500 statt 400) | Zählerstand: endlich, 0 bis 99 999 999,99 (`DECIMAL(10,2)`) | `MetersTest::testInvalidValueReturns400` (`1e400`, `1e9`) | ✅ |
| S-85 | Abrechnung ist nur für den Vorstand möglich, nicht doppelt auslösbar und konsistent | `VorstandMiddleware`; eine Transaktion (alles oder nichts) mit Sperre der Parzellen (`FOR UPDATE`); höchstens eine nicht stornierte Rechnung je Parzelle und Jahr; Tarife werden kopiert; Ereignis wird geloggt | `BillingTest` (9 Tests) | ✅ |

## 3. Zusammenfassung

| Status | Anzahl |
|---|---|
| ✅ erfüllt | 41 |
| ⚠️ teilweise / nur Entwicklung | 6 |
| ❌ offen | 0 |

Die Kernanforderungen (Zugriffskontrolle, Passwörter, Sitzung, SQL-Injection, XSS, CSRF) sind umgesetzt und durch Tests belegt. Offen sind nur noch Punkte, die den Betrieb betreffen (HTTPS, Document Root, Produktions-Konfiguration, Testdaten).

## 4. Offene Punkte (nach Priorität)

1. **[Mittel] Betrieb vorbereiten** (S-42, S-43, S-44, S-70): Document Root auf `backend/public`, HTTPS + HSTS (`Strict-Transport-Security: max-age=31536000`), `seed.sql` nicht im Betrieb einspielen (Testpasswort `Test1234!`), `composer.phar` nicht mit ausliefern, `FRONTEND_URL` und `APP_DEBUG=false` in der Produktions-`.env` setzen.
2. **[Niedrig] Allgemeines Rate-Limit** (S-82) für angemeldete Endpunkte, am einfachsten im Webserver/Reverse Proxy (z. B. `limit_req` in nginx).
3. **[Niedrig] CSRF-Token im `sessionStorage`**: bei einer XSS-Lücke auslesbar. Solange es keine XSS-Senke gibt (S-22) akzeptabel; Alternative wäre ein Double-Submit-Cookie.
4. **[Akzeptiert] Registrierung verrät bekannte E-Mail-Adressen** (S-15). Ein Schutz wäre nur mit E-Mail-Bestätigung möglich; für dieses Projekt als Restrisiko dokumentiert.

Erledigt seit dem ersten Bericht: CORS aus der Konfiguration (S-32), Sicherheits-Header (S-33), Sicherheits-Logging (S-61), echte HTTP-Statuscodes im Zähler-Endpunkt (S-83); mit dem Endpunkt-Audit (07.12.2026): `composer.lock`/`composer audit` (S-51), Pinnwand nicht mehr öffentlich (S-07), Zugriffsmatrix als Test (S-08), Längenbegrenzung Pinnwand (S-25), Rate-Limit Registrierung (S-82), Zählerstand-Obergrenze (S-86), Passwort nicht mehr in der Konsole (S-62).

## 5. Prüfbefehle (für die Präsentation)

```bash
# Automatische Tests (Auth, CSRF, Rollen, Sperren, Validierung)
cd backend && composer test

# Brute-Force-Sperre live: 7 falsche Logins -> 401 ×5, dann 429 (Skript siehe docs/API.md / smoke-auth.sh)

# Abhängigkeiten
cd frontend && npm audit
cd backend  && composer audit

# Header und Dateizugriff
curl -I http://localhost:8000/api/health
curl -i http://localhost:8000/.env           # muss 403/404 liefern
```

## 6. Endpunkt-Audit (07.12.2026)

Alle 50 Routen aus `backend/routes/api.php` wurden einzeln durchgesehen (Middleware, Besitzprüfung im Controller/Service,
Validierung, SQL) und die Zugriffsrechte automatisiert geprüft (`tests/Http/EndpointAccessTest.php`: Gast → 401,
zu niedrige Rolle → 403, jede ändernde Anfrage ohne CSRF-Token → 403, Vollständigkeit der Liste).

| Bereich | Routen | Zugriff | Besitz / Datenschutz | Eingaben | Ergebnis |
|---|---|---|---|---|---|
| Health | `GET /health` | öffentlich | keine Daten | – | ✅ |
| Auth | `me`, `register`, `login`, `logout`, `regeln` | öffentlich / angemeldet | `me` liefert nur den eigenen Benutzer (ohne Hash) | Validator; Login- und Registrierungs-Sperre | ✅ (Registrierung neu begrenzt) |
| Profil | `GET/PUT /profile`, `PUT /profile/password` | angemeldet | nur eigenes Konto; E-Mail/Rolle nicht änderbar | Validator; altes Passwort nötig, Sperre | ✅ |
| Parzellen | `GET /parcels[/{id}]` | öffentlich; `full=true` nur Vorstand | Namen der Pächter nur mit `full=true` | Status per Whitelist | ✅ |
| Parzellen (Vorstand) | `PUT /parcels/{id}`, `notifications`, `arbeitsstunden` | Vorstand | – | Validator, Transaktion | ✅ |
| Warteliste | `/waitlist…` (7 Routen) | angemeldet / Vorstand | Service prüft Besitzer (403), Zeilensperren | Validator | ✅ |
| Mein Garten | Zähler, Rechnungen, PDF, Arbeitsstunden | Pächter | SQL filtert nach `user_id` → fremde IDs 404 | Zählerstand begrenzt | ✅ (Obergrenze neu) |
| Benachrichtigungen | Liste, gelesen markieren | angemeldet | nur `user_id` des Angemeldeten | – | ✅ |
| Geräteverleih | 5 Routen | Pächter / Vorstand | Stornieren nur eigene (Vorstand alle); Namen nur für Vorstand | Datum, max. 14 Tage, Sperre gegen Doppelbuchung | ✅ |
| Verwaltung | `/admin/users`, `/admin/invoices`, `/admin/billing` | Vorstand | eigenes Konto nicht sperr-/herabstufbar | Whitelists, LIKE-Escaping | ✅ |
| Schwarzes Brett | `/posts…` (5 Routen) | **vorher öffentlich lesbar**, jetzt Pächter/Vorstand | Ändern/Löschen nur Autor oder Vorstand; Moderation geloggt + Benachrichtigung | Kategorie-Whitelist, Längen | ✅ (Zugriff und Längen neu) |

**Gefundene und behobene Probleme**

| # | Problem | Risiko | Behebung |
|---|---|---|---|
| 1 | `GET /api/posts` war ohne Anmeldung abrufbar und lieferte Vor- und Nachnamen aller Autoren | Datenschutz (DSGVO, Datensparsamkeit) | Gruppe `/posts` hinter `PaechterMiddleware` (wie im Frontend) |
| 2 | Beitragstext ohne Längenbegrenzung | Speicher/Darstellung, große Anfragen | max. 5000 Zeichen (Backend + `maxLength` im Formular) |
| 3 | Zählerstand `1e400` (unendlich) oder > 99 999 999,99 führte zu einem Datenbankfehler (500) | Fehler im Log, unklare Antwort | Prüfung auf endliche Zahl und Obergrenze → 400 |
| 4 | Registrierung ohne Begrenzung | massenhaft angelegte Konten | 10 je IP und Stunde → 429 |
| 5 | Frontend schrieb die Registrierungsdaten inkl. Passwort mit `console.log` in die Konsole | Passwort in Konsole/Screenshots/Erweiterungen | entfernt |
| 6 | Frontend leitete bei falschem Login (401) auf `/login` um, die Fehlermeldung ging verloren | Bedienbarkeit (kein Sicherheitsrisiko) | 401 vom Login-Endpunkt wird als Fehler angezeigt |

