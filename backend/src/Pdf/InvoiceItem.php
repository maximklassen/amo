<?php

declare(strict_types=1);

namespace App\Pdf;

/** Eine Rechnungsposition: Titel, optionale Detailzeilen, Einzelpreis, Menge und Einheit. */
final class InvoiceItem
{
    /**
     * @param list<string> $details zusätzliche Zeilen unter dem Titel (z. B. "Terrasse pflastern")
     */
    public function __construct(
        public readonly string $title,
        public readonly int $unitPriceCents,
        public readonly float|int $quantity,
        public readonly string $unit = '',
        public readonly array $details = [],
    ) {
        if (trim($title) === '') {
            throw new \InvalidArgumentException('Eine Position braucht einen Titel');
        }

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Die Menge muss größer als 0 sein');
        }
    }

    /**
     * Bequemer Aufbau mit Euro-Beträgen: InvoiceItem::of('Pacht 2026', 82.50, 1, 'Jahr')
     *
     * @param list<string> $details
     */
    public static function of(string $title, float|int|string $unitPrice, float|int $quantity, string $unit = '', array $details = []): self
    {
        return new self($title, Money::toCents($unitPrice), $quantity, $unit, $details);
    }

    public function totalCents(): int
    {
        return (int) round($this->unitPriceCents * $this->quantity);
    }
}
