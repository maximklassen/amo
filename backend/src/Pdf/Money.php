<?php

declare(strict_types=1);

namespace App\Pdf;

/** Beträge werden intern als ganze Cent gerechnet (kein Float-Fehler) und deutsch formatiert. */
final class Money
{
    /** Cent -> "3.119,00 €" (mit geschütztem Leerzeichen, damit "€" nicht allein umbricht) */
    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign . number_format(intdiv($abs, 100), 0, '', '.') . ',' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT) . "\u{00A0}€";
    }

    /** Euro (Zahl oder Text wie "78,50" / "78.50") -> ganze Cent, kaufmännisch gerundet */
    public static function toCents(float|int|string $euro): int
    {
        if (is_string($euro)) {
            $euro = str_replace(',', '.', trim($euro));

            if (!is_numeric($euro)) {
                throw new \InvalidArgumentException('Kein gültiger Betrag: ' . $euro);
            }
        }

        return (int) round(((float) $euro) * 100);
    }

    /** Menge ohne unnötige Nullen: 30 -> "30", 0.5 -> "0,5", 1.25 -> "1,25" */
    public static function quantity(float|int $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, ',', '.'), '0'), ',');
    }
}
