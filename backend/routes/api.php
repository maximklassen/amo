<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\HealthController;
use App\Controllers\InvoiceController;
use App\Controllers\MetersController;
use App\Controllers\ParcelController;
use App\Controllers\ProfileController;
use App\Controllers\NotificationController;
use App\Controllers\WaitlistController;
use App\Controllers\WorkHoursController;
use App\Http\Middleware\AuthMiddleware;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\PaechterMiddleware;
use App\Http\Middleware\VorstandMiddleware;
use App\Http\Router;

// Alle API-Routen. Die Datei gibt eine Funktion zurück, die den Router befüllt.
// Alles unter /api ist durch CsrfMiddleware geschützt (gilt nur für POST, PUT, PATCH, DELETE).
//
// Beispiele für geschützte Gruppen (kommen mit den nächsten Funktionen):
//   $r->group('/mein-garten', [PaechterMiddleware::class], function (Router $r): void { ... });
//   $r->group('/admin',       [VorstandMiddleware::class], function (Router $r): void { ... });
return static function (Router $router): void {
    $router->group('/api', [CsrfMiddleware::class], function (Router $r): void {
        $r->get('/health', [HealthController::class, 'show']);

        $r->group('/auth', [], function (Router $r): void {
            $r->get('/me', [AuthController::class, 'me']);
            $r->post('/register', [AuthController::class, 'register']);
            $r->post('/login', [AuthController::class, 'login']);
            $r->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
        });

        $r->group('/mein-garten', [PaechterMiddleware::class], function (Router $r): void {
            $r->get('/zaehler', [MetersController::class, 'getMeters']);
            $r->post('/zaehler/{id:\d+}/readings', [MetersController::class, 'addMeterReading']);
            $r->get('/rechnungen', [InvoiceController::class, 'getInvoices']);
            $r->get('/rechnungen/{id:\d+}', [InvoiceController::class, 'getInvoice']);
            $r->get('/rechnungen/{id:\d+}/pdf', [InvoiceController::class, 'getInvoicePdf']);
            $r->get('/benachrichtigungen', [NotificationController::class, 'getNotifications']);
            $r->put('/benachrichtigungen/{id:\d+}/read', [NotificationController::class, 'readNotification']);
            $r->put('/benachrichtigungen/read', [NotificationController::class, 'readAllNotifications']);
            $r->get('/arbeitsstunden', [WorkHoursController::class, 'mine']);
        });

        // Parzellen lesen: öffentlich (Karte); full=true wird im Controller gegen die Rolle geprüft
        $r->get('/parcels', [ParcelController::class, 'index']);
        $r->get('/parcels/{id:\d+}', [ParcelController::class, 'show']);
        $r->put('/parcels/{id:\d+}', [ParcelController::class, 'update'], [AuthMiddleware::class, VorstandMiddleware::class]);
        // Hinweis des Vorstands an den Pächter einer Parzelle (Eintrag in notifications)
        $r->post('/parcels/{id:\d+}/notifications', [NotificationController::class, 'createForParcel'], [AuthMiddleware::class, VorstandMiddleware::class]);
        // Pflichtstunden des Pächters im laufenden Jahr
        $r->get('/parcels/{id:\d+}/arbeitsstunden', [WorkHoursController::class, 'forParcel'], [AuthMiddleware::class, VorstandMiddleware::class]);
        $r->put('/parcels/{id:\d+}/arbeitsstunden', [WorkHoursController::class, 'setForParcel'], [AuthMiddleware::class, VorstandMiddleware::class]);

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
    });
};
