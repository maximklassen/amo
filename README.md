# ParzellenPlaner 🌱

Webanwendung zur Verwaltung eines Kleingartenvereins: Parzellen und Warteliste, Zählerstände und Jahresabrechnung,
Rechnungen als PDF, Geräteverleih, Schwarzes Brett und Mitgliederverwaltung für den Vorstand.

| Teil | Technik | Ordner |
|---|---|---|
| Backend | PHP 8.2+, eigene schlanke Architektur (FastRoute, dompdf), MySQL/MariaDB | [`backend/`](backend) |
| Frontend | React 19, React Router 7, Vite 7 | [`frontend/`](frontend) |

## Funktionen nach Rolle

| Rolle | Kann |
|---|---|
| **Gast** | öffentliche Seiten (Start, Über uns, Kontakt, Gartenordnung, Impressum, Datenschutz), registrieren und anmelden |
| **Bewerber** | sich mit Wünschen auf die Warteliste setzen, Parzellenangebote annehmen oder ablehnen, Profil |
| **Pächter** | Dashboard „Mein Garten“: Zählerstände erfassen, Verbrauch, Rechnungen (PDF), Arbeitsstunden, Benachrichtigungen; Geräte buchen; Schwarzes Brett |
| **Vorstand** | alles wie Pächter, zusätzlich: Mitglieder (Rollen, Sperren), Warteliste und Angebote, Parzellen bearbeiten, Hinweise an Pächter, Arbeitsstunden, Jahresabrechnung, Rechnungsstatus, Geräte verwalten, Beiträge auf dem Schwarzen Brett moderieren |

## Schnellstart (lokal)

Voraussetzungen: PHP ≥ 8.2 (pdo_mysql, mbstring, dom), MySQL/MariaDB (z. B. XAMPP), Node.js ≥ 20.19.

```bash
# 1. Backend
cd backend
php composer.phar install
cp .env.example .env            # Windows: copy .env.example .env
                                # DB-Zugang prüfen: DB_PORT=3306 (XAMPP-Standard), DB_USERNAME, DB_PASSWORD
# Datenbank anlegen: database/schema.sql, danach database/seed.sql importieren (phpMyAdmin oder mysql-CLI)
php composer.phar start         # API auf http://localhost:8000
```

```bash
# 2. Frontend (zweites Terminal)
cd frontend
npm install
npm run dev                     # App auf http://localhost:5173 (leitet /api an Port 8000 weiter)
```

Anmelden z. B. als Vorstand `klaus.meier@example.com`, Pächterin `anna.schulz@example.com` oder Bewerber
`max.neumann@example.com` – Passwort jeweils `Test1234!` (Testdaten aus `seed.sql`, nur für die Entwicklung).

## Tests

```bash
cd backend && php composer.phar test   # PHPUnit, SQLite im Speicher – keine Datenbank nötig
cd frontend && npm run build    # Build-Prüfung
```

## Dokumentation

| Dokument | Inhalt |
|---|---|
| [docs/backend/README.md](docs/backend/README.md) | Architektur, Ablauf einer Anfrage, Bausteine, Konfiguration, Tests, Deployment |
| [docs/frontend/README.md](docs/frontend/README.md) | Struktur, Routen und Zugriff, API-Schicht, Context, Styles, Konventionen |
| [docs/API.md](docs/API.md) | alle Endpunkte mit Beispielen, Fehlercodes und Rechten |
| [docs/SECURITY.md](docs/SECURITY.md) | Sicherheitsanforderungen (OWASP), Prüfbericht, Endpunkt-Audit |

## Projektstruktur

```
amo/
├── backend/        PHP-API (public/index.php ist der einzige Einstiegspunkt)
├── frontend/       React-App
└── docs/           Dokumentation
```

## Sicherheit in Kürze

Sitzungen über HttpOnly-Cookie mit CSRF-Token, bcrypt-Passwörter mit Login-Sperre, Rechteprüfung ausschließlich im
Backend (Middleware + Besitzprüfung), nur Prepared Statements, Sicherheits-Header und CORS nur für das eigene Frontend.
Details und Prüfergebnisse: [docs/SECURITY.md](docs/SECURITY.md).
