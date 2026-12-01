<?php

declare(strict_types=1);

namespace App\Pdf;

use DateTimeImmutable;

/**
 * Alle Daten einer Rechnung. Die Summen werden hier berechnet (in Cent), nie im Template.
 *
 * Mehrwertsteuer: $vatRate = 19.0 zeigt "zzgl. 19 % MwSt."; 0 blendet die Zeile aus
 * (z. B. für umsatzsteuerfreie Leistungen; den Grund kann man in $note schreiben).
 */
final class Invoice
{
    /**
     * @param list<string>      $recipient Adresszeilen, z. B. ['Herrn', 'Willi Müller', 'Hauptstraße 12', '50101 Bergheim']
     * @param list<InvoiceItem> $items
     */
    public function __construct(
        public readonly string $number,
        public readonly DateTimeImmutable $date,
        public readonly array $recipient,
        public readonly array $items,
        public readonly ?string $customerNumber = null,
        public readonly ?string $handler = null,
        public readonly ?string $servicePeriod = null,
        public readonly float $vatRate = 0.0,
        public readonly ?DateTimeImmutable $dueDate = null,
        public readonly ?string $salutation = 'Sehr geehrte Damen und Herren,',
        public readonly ?string $intro = 'hiermit stellen wir Ihnen folgende Leistungen in Rechnung:',
        public readonly ?string $note = null,
    ) {
        if (trim($number) === '') {
            throw new \InvalidArgumentException('Die Rechnungsnummer fehlt');
        }

        if ($items === []) {
            throw new \InvalidArgumentException('Eine Rechnung braucht mindestens eine Position');
        }

        foreach ($items as $item) {
            if (!$item instanceof InvoiceItem) {
                throw new \InvalidArgumentException('items darf nur InvoiceItem enthalten');
            }
        }

        if ($vatRate < 0 || $vatRate > 100) {
            throw new \InvalidArgumentException('Ungültiger Steuersatz');
        }
    }

    /** Summe aller Positionen (netto, wenn Mehrwertsteuer berechnet wird) */
    public function netCents(): int
    {
        return array_sum(array_map(static fn (InvoiceItem $item): int => $item->totalCents(), $this->items));
    }

    public function vatCents(): int
    {
        return (int) round($this->netCents() * $this->vatRate / 100);
    }

    public function grossCents(): int
    {
        return $this->netCents() + $this->vatCents();
    }
}
