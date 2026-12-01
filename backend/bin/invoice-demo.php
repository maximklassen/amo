<?php

declare(strict_types=1);

// Beispielrechnung erzeugen:  php bin/invoice-demo.php   ->  storage/invoices/Rechnung-DEMO-1.pdf
// Zum Ausprobieren des Layouts; die Absenderdaten kommen aus .env (INVOICE_*).

use App\Core\Application;
use App\Pdf\Invoice;
use App\Pdf\InvoiceItem;
use App\Pdf\InvoicePdf;

require __DIR__ . '/../vendor/autoload.php';

$app = Application::boot(dirname(__DIR__));
$pdf = $app->get(InvoicePdf::class);

$invoice = new Invoice(
    number: 'DEMO-1',
    date: new DateTimeImmutable('today'),
    recipient: ['Herrn', 'Willi Müller', 'Hauptstraße 12', '50101 Bergheim'],
    items: [
        InvoiceItem::of('Pacht Parzelle 7 (310 m²)', 0.30, 310, 'm²', ['Jahrespacht 2026']),
        InvoiceItem::of('Mitgliedsbeitrag 2026', 30, 1, 'Jahr'),
        InvoiceItem::of('Wasser', 2.50, 18, 'm³', ['Zählerstand 1.250 → 1.268']),
        InvoiceItem::of('Strom', 0.35, 420, 'kWh'),
    ],
    customerNumber: '10002',
    handler: 'Vorstand',
    servicePeriod: 'Gartenjahr 2026',
    dueDate: new DateTimeImmutable('+14 days'),
);

echo $pdf->save($invoice), PHP_EOL;
