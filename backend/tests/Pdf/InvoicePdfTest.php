<?php

declare(strict_types=1);

namespace Tests\Pdf;

use App\Pdf\Invoice;
use App\Pdf\InvoiceItem;
use App\Pdf\InvoicePdf;
use DateTimeImmutable;
use Dompdf\Dompdf;
use PHPUnit\Framework\TestCase;

final class InvoicePdfTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        if (!class_exists(Dompdf::class)) {
            self::markTestSkipped('dompdf ist nicht installiert (composer update dompdf/dompdf)');
        }

        $this->storage = sys_get_temp_dir() . '/invoice_test_' . bin2hex(random_bytes(4));
        mkdir($this->storage);
    }

    protected function tearDown(): void
    {
        if (isset($this->storage) && is_dir($this->storage)) {
            $this->removeDirectory($this->storage);
        }
    }

    public function testRenderReturnsAPdfDocument(): void
    {
        $bytes = $this->pdf()->render($this->invoice());

        self::assertTrue(str_starts_with($bytes, '%PDF-'));
        self::assertTrue(strlen($bytes) > 1000);
        self::assertTrue(str_contains(substr($bytes, -32), '%%EOF'));
    }

    public function testSaveWritesFileInsideInvoicesDirectory(): void
    {
        $path = $this->pdf()->save($this->invoice());

        self::assertSame($this->storage . '/invoices/Rechnung-220001.pdf', $path);
        self::assertTrue(is_file($path));
        self::assertTrue(str_starts_with((string) file_get_contents($path), '%PDF-'));
        self::assertSame([], glob($this->storage . '/invoices/*.tmp'));  // keine Reste der atomaren Schreibweise
    }

    public function testSaveOverwritesExistingFile(): void
    {
        $pdf = $this->pdf();
        $first = $pdf->save($this->invoice());
        $second = $pdf->save($this->invoice());

        self::assertSame($first, $second);
        self::assertCount(1, glob($this->storage . '/invoices/*.pdf'));
    }

    public function testFilenameIsSanitized(): void
    {
        $pdf = $this->pdf();
        $invoice = $this->invoice('2026/Ü-17 "x"');

        self::assertSame('Rechnung-2026-17-x.pdf', $pdf->filename($invoice));
        self::assertSame('passwd.pdf', $pdf->filename($invoice, '../../etc/passwd'));
        self::assertSame('Mai.pdf', $pdf->filename($invoice, 'Mai.pdf'));
        self::assertSame('Rechnung.pdf', $pdf->filename($invoice, '///'));
    }

    public function testSaveWithPathTraversalStaysInDirectory(): void
    {
        $path = $this->pdf()->save($this->invoice(), '../../outside.pdf');

        self::assertSame($this->storage . '/invoices/outside.pdf', $path);
        self::assertFalse(is_file(dirname($this->storage) . '/outside.pdf'));
    }

    public function testResponseHasPdfHeaders(): void
    {
        $pdf = $this->pdf();

        $inline = $pdf->response($this->invoice());
        self::assertSame(200, $inline->status());
        self::assertSame('application/pdf', $inline->header('Content-Type'));
        self::assertSame('inline; filename="Rechnung-220001.pdf"', $inline->header('Content-Disposition'));
        self::assertSame((string) strlen($inline->body()), $inline->header('Content-Length'));
        self::assertSame('private, no-store', $inline->header('Cache-Control'));
        self::assertTrue(str_starts_with($inline->body(), '%PDF-'));

        $download = $pdf->response($this->invoice(), true);
        self::assertSame('attachment; filename="Rechnung-220001.pdf"', $download->header('Content-Disposition'));
    }

    public function testHtmlEscapesUserData(): void
    {
        $invoice = new Invoice(
            number: '1',
            date: new DateTimeImmutable('2026-11-29'),
            recipient: ['<script>alert(1)</script>', 'Tom & "Jerry"'],
            items: [InvoiceItem::of('<img src=x onerror=alert(1)>', 1, 1, '', ['<b>fett</b>'])],
            note: '<iframe src="http://evil"></iframe>',
        );

        $html = $this->pdf()->html($invoice);

        self::assertFalse(str_contains($html, '<script>'));
        self::assertFalse(str_contains($html, '<img src=x'));
        self::assertFalse(str_contains($html, '<iframe'));
        self::assertFalse(str_contains($html, '<b>fett</b>'));
        self::assertTrue(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'));
        self::assertTrue(str_contains($html, 'Tom &amp; &quot;Jerry&quot;'));
    }

    public function testHtmlContainsAmountsAndSenderData(): void
    {
        $html = $this->pdf()->html($this->invoice(vatRate: 19.0));

        self::assertTrue(str_contains($html, "3.119,00\u{00A0}€"));
        self::assertTrue(str_contains($html, "592,61\u{00A0}€"));
        self::assertTrue(str_contains($html, "3.711,61\u{00A0}€"));
        self::assertTrue(str_contains($html, 'zzgl. 19 % MwSt'));
        self::assertTrue(str_contains($html, 'DE12 3456 7890'));
        self::assertTrue(str_contains($html, 'Kleingartenverein Test'));
    }

    public function testVatRowsAreHiddenWithoutVat(): void
    {
        $html = $this->pdf()->html($this->invoice());

        self::assertFalse(str_contains($html, 'MwSt'));
        self::assertTrue(str_contains($html, 'Endbetrag'));
    }

    public function testManyItemsProduceMultiplePages(): void
    {
        $items = [];
        for ($i = 1; $i <= 60; $i++) {
            $items[] = InvoiceItem::of("Position $i", 10, 1, 'Stck.');
        }

        $bytes = $this->pdf()->render(new Invoice('2', new DateTimeImmutable('2026-11-29'), ['A'], $items));

        self::assertTrue(preg_match_all('/\/Type\s*\/Page[^s]/', $bytes) >= 2);
    }

    public function testMissingTemplateThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        (new InvoicePdf([], $this->storage, '', '/nicht/vorhanden.php'))->html($this->invoice());
    }

    private function pdf(): InvoicePdf
    {
        return new InvoicePdf([
            'name' => 'Kleingartenverein Test', 'street' => 'Gartenweg 1', 'city' => '30159 Hannover',
            'iban' => 'DE12 3456 7890 1234 5678 90', 'bic' => 'BELADEHHXXX', 'bank_name' => 'Musterbank',
        ], $this->storage, $this->storage);
    }

    private function invoice(string $number = '220001', float $vatRate = 0.0): Invoice
    {
        return new Invoice(
            number: $number,
            date: new DateTimeImmutable('2022-11-02'),
            recipient: ['Herrn', 'Willi Müller', 'Hauptstraße 12', '50101 Bergheim'],
            items: [
                InvoiceItem::of('Neugestaltung Gartenterrasse', 78, 30, 'Std.', ['Terrasse pflastern']),
                InvoiceItem::of('Feinkies', 40, 4, 'm³'),
                InvoiceItem::of('Terrassenplatte', 18, 20, 'Stck.'),
                InvoiceItem::of('Mooszypresse', 18.50, 14, 'Stck.'),
            ],
            vatRate: $vatRate,
            dueDate: new DateTimeImmutable('2022-11-16'),
        );
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
