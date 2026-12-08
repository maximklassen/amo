<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\BillingController;
use App\Controllers\EquipmentController;
use App\Controllers\HealthController;
use App\Controllers\InvoiceAdminController;
use App\Controllers\InvoiceController;
use App\Controllers\MetersController;
use App\Controllers\ParcelController;
use App\Controllers\ProfileController;
use App\Controllers\PostController;
use App\Controllers\NotificationController;
use App\Controllers\UserAdminController;
use App\Controllers\WaitlistController;
use App\Controllers\WorkHoursController;
use App\Http\Middleware\AuthMiddleware;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\PaechterMiddleware;
use App\Http\Middleware\VorstandMiddleware;
use App\Http\Router;

// Alle API-Routen. Die Datei gibt eine Funktion zurück, die den Router befüllt.
//
// Schutz:
// - CsrfMiddleware für alles unter /api (greift nur bei POST, PUT, PATCH, DELETE)
// - AuthMiddleware:      angemeldet (sonst 401)
// - PaechterMiddleware:  angemeldet + Rolle paechter oder vorstand (sonst 401 / 403)
// - VorstandMiddleware:  angemeldet + Rolle vorstand (sonst 401 / 403)
// Rollen-Middleware prüft die Anmeldung selbst mit (erbt von AuthMiddleware), AuthMiddleware davor ist nicht nötig.
// Ob ein Datensatz dem Benutzer gehört (eigene Rechnung, eigener Beitrag …), prüft der Controller bzw. Service.
return static function (Router $router): void {
    $router->group('/api', [CsrfMiddleware::class], function (Router $r): void {
        $r->get('/health', [HealthController::class, 'show']);

        $r->group('/auth', [], function (Router $r): void {
            $r->get('/me', [AuthController::class, 'me']);
            $r->post('/register', [AuthController::class, 'register']);
            $r->post('/login', [AuthController::class, 'login']);
            $r->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
            $r->post('/regeln', [AuthController::class, 'acceptRules'], [AuthMiddleware::class]);
        });

        $r->group('/mein-garten', [PaechterMiddleware::class], function (Router $r): void {
            $r->get('/zaehler', [MetersController::class, 'getMeters']);
            $r->post('/zaehler/{id:\d+}/readings', [MetersController::class, 'addMeterReading']);
            $r->get('/rechnungen', [InvoiceController::class, 'getInvoices']);
            $r->get('/rechnungen/{id:\d+}', [InvoiceController::class, 'getInvoice']);
            $r->get('/rechnungen/{id:\d+}/pdf', [InvoiceController::class, 'getInvoicePdf']);
            $r->get('/arbeitsstunden', [WorkHoursController::class, 'mine']);
        });

        // Benachrichtigungen sehen alle angemeldeten Rollen, auch Bewerber (z. B. Parzellenangebot)
        $r->group('/mein-garten/benachrichtigungen', [AuthMiddleware::class], function (Router $r): void {
            $r->get('', [NotificationController::class, 'getNotifications']);
            $r->put('/{id:\d+}/read', [NotificationController::class, 'readNotification']);
            $r->put('/read', [NotificationController::class, 'readAllNotifications']);
        });

        // Geräteverleih: buchen für Pächter und Vorstand, Geräte verwalten nur der Vorstand
        $r->group('/geraete', [PaechterMiddleware::class], function (Router $r): void {
            $r->get('', [EquipmentController::class, 'index']);
            $r->post('', [EquipmentController::class, 'create'], [VorstandMiddleware::class]);
            $r->delete('/{id:\d+}', [EquipmentController::class, 'remove'], [VorstandMiddleware::class]);
            $r->post('/{id:\d+}/buchungen', [EquipmentController::class, 'book']);
            $r->delete('/buchungen/{id:\d+}', [EquipmentController::class, 'cancel']);
        });

        // Mitgliederverwaltung (nur Vorstand)
        $r->group('/admin/users', [VorstandMiddleware::class], function (Router $r): void {
            $r->get('', [UserAdminController::class, 'index']);
            $r->put('/{id:\d+}/role', [UserAdminController::class, 'changeRole']);
            $r->post('/{id:\d+}/block', [UserAdminController::class, 'block']);
            $r->post('/{id:\d+}/unblock', [UserAdminController::class, 'unblock']);
        });

        // Rechnungsverwaltung (nur Vorstand)
        $r->group('/admin/invoices', [VorstandMiddleware::class], function (Router $r): void {
            $r->get('', [InvoiceAdminController::class, 'index']);
            $r->put('/{id:\d+}/status', [InvoiceAdminController::class, 'updateStatus']);
            $r->get('/{id:\d+}/pdf', [InvoiceAdminController::class, 'pdf']);
        });

        // Abrechnung: Vorschau und Rechnungen erstellen (nur Vorstand)
        $r->group('/admin/billing', [VorstandMiddleware::class], function (Router $r): void {
            $r->get('', [BillingController::class, 'preview']);
            $r->post('', [BillingController::class, 'create']);
        });

        // Parzellen lesen: öffentlich (Karte); full=true wird im Controller gegen die Rolle geprüft
        $r->get('/parcels', [ParcelController::class, 'index']);
        $r->get('/parcels/{id:\d+}', [ParcelController::class, 'show']);
        $r->put('/parcels/{id:\d+}', [ParcelController::class, 'update'], [VorstandMiddleware::class]);
        // Hinweis des Vorstands an den Pächter einer Parzelle (Eintrag in notifications)
        $r->post('/parcels/{id:\d+}/notifications', [NotificationController::class, 'createForParcel'], [VorstandMiddleware::class]);
        // Pflichtstunden des Pächters im laufenden Jahr
        $r->get('/parcels/{id:\d+}/arbeitsstunden', [WorkHoursController::class, 'forParcel'], [VorstandMiddleware::class]);
        $r->put('/parcels/{id:\d+}/arbeitsstunden', [WorkHoursController::class, 'setForParcel'], [VorstandMiddleware::class]);

        // Warteliste und Parzellenangebote: Vorstand bietet an, der Bewerber nimmt an oder lehnt ab
        $r->group('/waitlist', [AuthMiddleware::class], function (Router $r): void {
            $r->get('', [WaitlistController::class, 'index'], [VorstandMiddleware::class]);
            $r->post('/{id:\d+}/offer', [WaitlistController::class, 'offer'], [VorstandMiddleware::class]);
            $r->post('', [WaitlistController::class, 'apply']);
            $r->get('/my', [WaitlistController::class, 'my']);
            $r->post('/{id:\d+}/withdraw', [WaitlistController::class, 'withdraw']);
            $r->post('/{id:\d+}/accept', [WaitlistController::class, 'accept']);
            $r->post('/{id:\d+}/decline', [WaitlistController::class, 'decline']);
        });

        // Eigene Daten: nur angemeldet
        $r->group('/profile', [AuthMiddleware::class], function (Router $r): void {
            $r->get('', [ProfileController::class, 'show']);
            $r->put('', [ProfileController::class, 'update']);
            $r->put('/password', [ProfileController::class, 'changePassword']);
        });

        // Schwarzes Brett (Pinnwand): nur Pächter und Vorstand (Beiträge enthalten Namen von Mitgliedern,
        // daher nicht öffentlich – Datensparsamkeit). Ob Autor oder Vorstand ändern/löschen darf, prüft der PostController.
        $r->group('/posts', [PaechterMiddleware::class], function (Router $r): void {
            $r->get('', [PostController::class, 'index']);
            $r->get('/{id:\d+}', [PostController::class, 'show']);
            $r->post('', [PostController::class, 'store']);
            $r->put('/{id:\d+}', [PostController::class, 'update']);
            $r->delete('/{id:\d+}', [PostController::class, 'destroy']);
        });
    });
};
