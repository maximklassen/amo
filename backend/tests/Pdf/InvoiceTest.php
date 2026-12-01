<?php

declare(strict_types=1);

namespace Tests\Pdf;

use App\Pdf\Invoice;
use App\Pdf\InvoiceItem;
use App\Pdf\Money;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    /** Musterrechnung: 4 Positionen, 19 % MwSt -> 3.119,00 / 592,61 / 3.711,61 */
    public function testTotalsMatchTheSampleInvoice(): void
    {
        $invoice = $this->invoice([
            InvoiceItem::of('Neugestaltung Gartenterrasse', 78, 30, 'Std.'),
            InvoiceItem::of('Feinkies', 40, 4, 'm³'),
            InvoiceItem::of('Terrassenplatte', 18, 20, 'Stck.'),
            InvoiceItem::of('Mooszypresse', 18.50, 14, 'Stck.'),
        ], vatRate: 19.0);

        self::assertSame(311900, $invoice->netCents());
        self::assertSame(59261, $invoice->vatCents());
        self::assertSame(371161, $invoice->grossCents());
    }

    public function testWithoutVatGrossEqualsNet(): void
    {
        $invoice = $this->invoice([InvoiceItem::of('Pacht', 0.30, 310, 'm²')]);

        self::assertSame(9300, $invoice->netCents());
        self::assertSame(0, $invoice->vatCents());
        self::assertSame(9300, $invoice->grossCents());
    }

    public function testNoFloatRoundingErrors(): void
    {
        // 0,1 + 0,2 ergibt als Float 0.30000000000000004: in Cent muss es genau 30 sein
        $invoice = $this->invoice([InvoiceItem::of('a', 0.10, 1), InvoiceItem::of('b', 0.20, 1)]);

        self::assertSame(30, $invoice->netCents());
    }

    public function testFractionalQuantitiesAreRounded(): void
    {
        self::assertSame(1050, InvoiceItem::of('Strom', 0.35, 30)->totalCents());
        self::assertSame(88, InvoiceItem::of('Wasser', 2.50, 0.35)->totalCents()); // 87,5 Cent -> 88
    }

    public function testEuroInputAcceptsGermanDecimalComma(): void
    {
        self::assertSame(7850, InvoiceItem::of('x', '78,50', 1)->unitPriceCents);
        self::assertSame(7850, InvoiceItem::of('x', '78.50', 1)->unitPriceCents);
    }

    public function testInvalidAmountIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        InvoiceItem::of('x', 'abc', 1);
    }

    public function testInvoiceNeedsNumberAndItems(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->invoice([]);
    }

    public function testBlankNumberIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Invoice('  ', new DateTimeImmutable('2026-01-01'), ['A'], [InvoiceItem::of('x', 1, 1)]);
    }

    public function testItemNeedsTitleAndPositiveQuantity(): void
    {
        try {
            InvoiceItem::of(' ', 1, 1);
            self::fail('Ausnahme erwartet');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(\InvalidArgumentException::class);
        InvoiceItem::of('x', 1, 0);
    }

    public function testInvalidVatRateIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->invoice([InvoiceItem::of('x', 1, 1)], vatRate: 120.0);
    }

    // ---------- Money ----------

    public function testMoneyFormatsGermanStyle(): void
    {
        self::assertSame("3.711,61\u{00A0}€", Money::format(371161));
        self::assertSame("0,05\u{00A0}€", Money::format(5));
        self::assertSame("1.000.000,00\u{00A0}€", Money::format(100000000));
        self::assertSame("-12,30\u{00A0}€", Money::format(-1230));
        self::assertSame("0,00\u{00A0}€", Money::format(0));
    }

    public function testQuantityFormatting(): void
    {
        self::assertSame('30', Money::quantity(30));
        self::assertSame('0,5', Money::quantity(0.5));
        self::assertSame('1,25', Money::quantity(1.25));
        self::assertSame('1.500', Money::quantity(1500));
    }

    /** @param list<InvoiceItem> $items */
    private function invoice(array $items, float $vatRate = 0.0): Invoice
    {
        return new Invoice('220001', new DateTimeImmutable('2022-11-02'), ['Herrn', 'Willi Müller'], $items, vatRate: $vatRate);
    }
}
