# Frontend – Dokumentation

Single-Page-App des ParzellenPlaners mit **React 19**, **React Router 7** und **Vite 7**.
Weitere Bibliotheken: `lucide-react` (Icons), `chart.js` + `react-chartjs-2` (Verbrauchsdiagramme). Kein State-Management-Framework,
keine UI-Bibliothek: globaler Zustand über React Context, Styles über CSS-Module.

API-Referenz: [../API.md](../API.md) · Backend: [../backend/README.md](../backend/README.md)

---

## 1. Schnellstart

```bash
cd frontend
npm install          # Node >= 20.19
npm run dev          # http://localhost:5173
npm run build        # Produktions-Build nach frontend/dist
npm run preview      # Build lokal ansehen
```

Das Backend muss parallel laufen (`cd backend && composer start` → `localhost:8000`).
Vite leitet alle Anfragen an `/api` an das Backend weiter (`vite.config.js`, `server.proxy`). Für den Browser bleibt alles
auf derselben Herkunft: kein CORS, das Session-Cookie funktioniert ohne Sonderkonfiguration.

| Variable (`frontend/.env.local`) | Bedeutung |
|---|---|
| `VITE_API_URL` | Basis-URL der API, Standard `/api/`. Nur setzen, wenn das Backend auf einer anderen Adresse liegt (dann `FRONTEND_URL` im Backend passend setzen). |

---

## 2. Ordnerstruktur

```
frontend/src/
├── main.jsx                 Einstieg: BrowserRouter → AuthProvider → NotificationsProvider → ModalProvider → App
├── App.jsx                  alle Routen, Kopf- und Fußzeile, Registrierungs-Modal
├── api/api.js               einzige Stelle, die mit dem Backend spricht (fetch, CSRF, Fehler)
├── context/                 AuthContext, NotificationsContext, ModalContext
├── hooks/                   useAuth, useNotifications, useApi
├── utils/roles.js           Rollenlisten und Startseite je Rolle
├── styles/main.css          globale Variablen (Farben, Radien, Schatten), Basis-Styles, .btn, .container
├── assets/                  SVG-Illustrationen als React-Komponenten
├── components/
│   ├── layout/              Header, Footer
│   ├── shared/              ProtectedRoute, HomeRedirect, FormField, Notice, AccountLayout
│   ├── ui/                  Modal, ModalLayout
│   ├── admin/               Tabs der Verwaltung (Mitglieder, Rechnungen, Abrechnung)
│   ├── parzellen/           Karte, Legende, Detail-Panel, Nachricht und Arbeitsstunden (Vorstand)
│   └── warteliste/          Bewerbung, eigener Eintrag, Angebot, Vorstandsansicht
└── pages/                   eine Datei (bzw. ein Ordner) je Seite
    ├── public/              Startseite, Über uns, Kontakt, Impressum, Datenschutz
    ├── auth/                LoginPage, RegisterForm (Modal), gemeinsame Formular-Styles
    ├── dashboard/           „Mein Garten“: Übersicht, Zähler, Rechnungen, Benachrichtigungen
    ├── parzellen/           Parzellenkarte
    ├── warteliste/          Warteliste (Bewerber und Vorstand)
    ├── geraete/             Geräteverleih
    ├── schwarzesbrett/      Schwarzes Brett (Pinnwand)
    ├── regeln/              Gartenordnung (Bestätigung durch Pächter)
    ├── profil/, einstellungen/  Konto
    ├── admin/               Verwaltung (Tabs)
    └── NotFoundPage.jsx
```

Imports immer über den Alias `@` (= `src/`, siehe `vite.config.js`): `import { getPosts } from '@/api/api.js';`

---

## 3. Routen und Zugriff

| Pfad | Seite | Zugriff |
|---|---|---|
| `/`, `/ueber-uns`, `/kontakt`, `/impressum`, `/datenschutz`, `/regeln`, `/login` | öffentliche Seiten | alle |
| `/dashboard` | Weiterleitung zur Startseite der Rolle | angemeldet |
| `/warteliste`, `/profil`, `/einstellungen`, `/benachrichtigungen` | Konto, Warteliste | angemeldet (alle Rollen) |
| `/mein-garten` (+ `/zaehler`, `/rechnungen`, `/benachrichtigungen`) | Dashboard | pächter, vorstand |
| `/parzellen`, `/geraete`, `/schwarzes-brett` | Karte, Geräteverleih, Pinnwand | pächter, vorstand |
| `/gemeinschaft` | alte Adresse → `/geraete` | pächter, vorstand |
| `/admin?tab=mitglieder\|rechnungen\|abrechnung` | Verwaltung | vorstand |
| `*` | 404-Seite | alle |

`ProtectedRoute` (in `App.jsx` als Eltern-Route) leitet um:
1. nicht angemeldet → `/login` (Ziel in `location.state.from`),
2. Pächter ohne bestätigte Gartenordnung → `/regeln`,
3. falsche Rolle → Startseite der Rolle (`homePathFor`: Bewerber `/warteliste`, sonst `/mein-garten`).

> Das ist **nur Komfort**. Jede Berechtigung prüft das Backend erneut; versteckte Buttons sind kein Schutz.

---

## 4. Kommunikation mit dem Backend (`api/api.js`)

- `request()` schickt JSON mit `credentials: 'include'` (Session-Cookie) und dem Header `X-CSRF-Token`.
- Der CSRF-Token wird nach `me()`, `login()` und `register()` im `sessionStorage` gespeichert.
- Die Antwort-Hülle `{ statuscode, error, message, response }` wird ausgepackt: Rückgabe ist `response`,
  bei Fehlern wird ein `ApiError` geworfen (`message` vom Server, `status`, `errors` je Feld bei 400).
- `401` (Sitzung abgelaufen) → Token löschen, Weiterleitung auf `/login`. Ausnahme: der Login selbst
  (dort heißt 401 „Zugangsdaten falsch“, die Meldung erscheint im Formular).
- Für jede Route gibt es eine kleine Funktion, z. B. `getPosts(params)`, `deletePost(id, reason)`.
  Query-Parameter baut `query()`, leere Werte werden weggelassen.
- PDF-Links (`invoicePdfUrl`, `adminInvoicePdfUrl`) liefern nur die URL; der Browser lädt das PDF selbst.

Fehler in Formularen anzeigen:
```jsx
try {
  await updateProfile(form);
} catch (err) {
  setErrors(err.errors ?? {});          // Feldfehler aus dem Backend
  setMessage({ type: 'error', text: err.message });
}
```

---

## 5. Globaler Zustand

| Context | Inhalt | Hook |
|---|---|---|
| `AuthContext` | `user` (oder `null`), `login`, `logout`, `register`, `setCurrentUser`. Lädt beim Start `GET /auth/me` und rendert die App erst danach. | `useAuth()` |
| `NotificationsContext` | Benachrichtigungen und Erinnerungen, Anzahl ungelesener, `markRead`, `markAllRead`, `openItem`. Gelesene Erinnerungen merkt sich der Browser (`localStorage`). | `useNotifications()` |
| `ModalContext` | welches globale Modal offen ist (z. B. Registrierung) | `useModal()` |

`useApi(fn)` lädt Daten einmal beim ersten Rendern: `const { data = [], setData, loading, error } = useApi(getEquipment);`

---

## 6. Styles

- **Globale Variablen** in `styles/main.css` (`--color-primary`, `--color-error`, `--radius-md`, `--shadow-lg`, Schriften …) –
  neue Farben dort ergänzen statt fest im Code.
- **CSS-Module** je Komponente (`Name.module.css`, Zugriff `styles.klasse`). Globale Klassen: `.btn`, `.btn--primary`,
  `.btn--outline`, `.btn--sm`, `.btn--lg`, `.container`.
- Das Dashboard nutzt eine klassische Datei mit BEM-Namen (`pages/dashboard/components/Dashboard.css`).

---

## 7. Konventionen

- Texte der Oberfläche auf Deutsch, Kommentare auf Deutsch.
- Eine Komponente je Datei (kleine Hilfskomponenten dürfen in derselben Datei stehen), Default-Export.
- Keine Daten direkt mit `fetch` laden – immer über `api/api.js`.
- Kein `dangerouslySetInnerHTML`; Benutzertexte werden von React automatisch maskiert.
- Keine Geheimnisse und keine Formular-/Passwortdaten in `console.log`.
- Rollenprüfungen im Frontend nur für die Anzeige, nie als Sicherheitsmaßnahme.

### Neue Seite hinzufügen
1. Komponente unter `pages/<bereich>/` anlegen (+ `*.module.css`).
2. Route in `App.jsx` in der passenden `ProtectedRoute`-Gruppe eintragen.
3. Link in `components/layout/Header/Header.jsx` (Desktop **und** mobiles Menü).
4. Benötigte Endpunkte als Funktion in `api/api.js` ergänzen.

---

## 8. Build und Auslieferung

`npm run build` erzeugt statische Dateien in `frontend/dist`. Zwei Varianten:
- **Getrennt:** `dist` über einen Webserver ausliefern und `/api` an das Backend weiterleiten (Reverse Proxy); alle
  anderen Pfade auf `index.html` umschreiben (SPA-Fallback, sonst 404 beim Neuladen von z. B. `/mein-garten`).
- **Gemeinsam:** in `vite.config.js` `outDir: '../backend/public/app'` aktivieren (siehe Kommentar dort).
