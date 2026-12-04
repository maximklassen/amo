<?php

declare(strict_types=1);

namespace App\Pdf;

use DateTimeImmutable;

/** Baut aus einer Rechnungszeile der Datenbank (mit Positionen) das PDF-Modell {@see Invoice}. */
final class InvoiceDocument
{
    /** @param array<string, mixed> $row Ergebnis von InvoiceRepository::find() */
    public static function fromRow(array $row): Invoice
    {
        $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        $recipient = array_values(array_filter([
            $name !== '' ? $name : (string) $row['email'],
            $row['street'] ?? null,
            trim(($row['zip'] ?? '') . ' ' . ($row['city'] ?? '')),
        ], static fn (mixed $line): bool => is_string($line) && trim($line) !== ''));

        // InvoiceItem erlaubt keine Menge 0 (z. B. kein Wasserverbrauch): solche Positionen fehlen im PDF
        $items = array_map(
            static fn (array $item): InvoiceItem => InvoiceItem::of(
                (string) $item['description'],
                $item['unit_price'],
                (float) $item['quantity'],
                (string) ($item['unit'] ?? ''),
            ),
            array_values(array_filter($row['items'], static fn (array $item): bool => (float) $item['quantity'] > 0)),
        );

        $note = null;
        if ($row['status'] === 'bezahlt' && !empty($row['paid_at'])) {
            $note = 'Bezahlt am ' . date('d.m.Y', strtotime((string) $row['paid_at'])) . '. Vielen Dank!';
        } elseif ($row['status'] === 'storniert') {
            $note = 'Diese Rechnung wurde storniert.';
        }

        return new Invoice(
            number: (string) $row['number'],
            date: new DateTimeImmutable((string) $row['issued_at']),
            recipient: $recipient,
            items: $items,
            customerNumber: 'Parzelle ' . $row['parcel_number'],
            servicePeriod: 'Jahr ' . $row['year'],
            dueDate: new DateTimeImmutable((string) $row['due_at']),
            intro: 'hiermit stellen wir Ihnen die Pacht und die Nebenkosten für Ihre Parzelle in Rechnung:',
            note: $note,
        );
    }
}
