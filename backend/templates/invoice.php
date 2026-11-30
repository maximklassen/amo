<?php
/**
 * Layout der Rechnung (HTML + CSS für dompdf). Variablen von InvoicePdf::html():
 *   $invoice  App\Pdf\Invoice      $club  array<string,string> (config/invoice.php)      $logo  data:-URI des Logos
 * Alle Texte aus Daten gehen durch e() (HTML-Escaping), damit Eingaben nie das Layout oder PDF verändern.
 */

use App\Pdf\Money;

$e = static fn (?string $text): string => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$multiline = static fn (?string $text): string => nl2br(htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$date = static fn (\DateTimeInterface $d): string => $d->format('d.m.Y');
$has = static fn (string $key): bool => ($club[$key] ?? '') !== '';

// Lange Vereinsnamen bekommen eine kleinere Überschrift
$nameLength = mb_strlen($club['name'] ?? '');
$titleSize = $nameLength <= 20 ? 30 : ($nameLength <= 32 ? 24 : 19);

$senderLine = implode(' · ', array_filter([$club['name'] ?? '', $club['street'] ?? '', $club['city'] ?? '']));
$showVat = $invoice->vatRate > 0;
$vatLabel = rtrim(rtrim(number_format($invoice->vatRate, 2, ',', ''), '0'), ',');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Rechnung <?= $e($invoice->number) ?></title>
<style>
    @page { margin: 42pt 52pt 118pt 52pt; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #111; line-height: 1.35; }
    table { border-collapse: collapse; }
    td, th { vertical-align: top; }
    .green { color: #1b7a3a; }

    .title { font-size: <?= $titleSize ?>pt; line-height: 1.1; color: #1b7a3a; border-bottom: 2.5pt solid #1b7a3a; padding-bottom: 3pt; display: inline-block; }
    .logo { width: 78pt; height: 78pt; }

    .sender-line { font-size: 6.5pt; color: #555; border-bottom: 0.5pt solid #777; padding-bottom: 1pt; margin-bottom: 4pt; }
    .recipient { font-size: 9.5pt; line-height: 1.3; }
    .contact { text-align: right; color: #555; font-size: 8pt; line-height: 1.7; }

    .meta { text-align: right; font-size: 7.5pt; line-height: 1.4; }
    .meta .number { font-size: 8.5pt; font-weight: bold; }

    h2 { font-size: 10pt; margin: 0 0 10pt 0; }
    p { margin: 0 0 8pt 0; }

    table.items { width: 100%; margin-top: 4pt; }
    table.items th { text-align: left; font-size: 7.5pt; font-weight: normal; padding: 3pt 4pt; border-bottom: 0.75pt solid #000; }
    table.items td { padding: 6pt 4pt 5pt 4pt; }
    table.items tr { page-break-inside: avoid; }
    table.items th.r, .r { text-align: right; }
    .item-title { font-weight: bold; }
    .detail { font-size: 8pt; margin-top: 1pt; }
    .items-end { border-top: 0.5pt solid #000; }

    table.totals { width: 46%; margin-left: 54%; margin-top: 6pt; }
    table.totals td { padding: 2pt 4pt; }
    .vat td { font-style: italic; }
    .gross td { font-weight: bold; border-top: 0.75pt solid #000; border-bottom: 0.75pt solid #000; padding: 4pt; }

    .payment { margin-top: 14pt; }

    #footer { position: fixed; left: 0; right: 0; bottom: -92pt; height: 80pt; border-top: 5pt solid #1b7a3a; padding-top: 6pt; font-size: 6.8pt; color: #555; line-height: 1.5; }
    #footer table { width: 100%; }
    #footer td { width: 25%; padding-right: 6pt; }
    #footer strong { color: #444; }
</style>
</head>
<body>

<div id="footer">
    <table>
        <tr>
            <td>
                <strong><?= $e($club['name'] ?? '') ?></strong><br>
                <?php if ($has('street')): ?><?= $e($club['street']) ?><br><?php endif; ?>
                <?php if ($has('city')): ?><?= $e($club['city']) ?><br><?php endif; ?>
                <?php if ($has('email')): ?><?= $e($club['email']) ?><?php endif; ?>
            </td>
            <td>
                <?php if ($has('contact')): ?><strong>Ansprechperson</strong><br><?= $e($club['contact']) ?><br><?php endif; ?>
                <?php if ($has('phone')): ?>tel.: <?= $e($club['phone']) ?><br><?php endif; ?>
                <?php if ($has('web')): ?><?= $e($club['web']) ?><?php endif; ?>
            </td>
            <td>
                <?php if ($has('iban') || $has('bank_name')): ?>
                    <strong>Bankverbindung</strong><br>
                    <?php if ($has('bank_name')): ?><?= $e($club['bank_name']) ?><br><?php endif; ?>
                    <?php if ($has('iban')): ?>IBAN: <?= $e($club['iban']) ?><br><?php endif; ?>
                    <?php if ($has('bic')): ?>BIC: <?= $e($club['bic']) ?><?php endif; ?>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($has('tax_number') || $has('register')): ?>
                    <strong>Steuernummer</strong><br>
                    <?php if ($has('tax_number')): ?><?= $e($club['tax_number']) ?><br><?php endif; ?>
                    <?php if ($has('register')): ?><?= $e($club['register']) ?><?php endif; ?>
                <?php endif; ?>
            </td>
        </tr>
    </table>
</div>

<table style="width:100%">
    <tr>
        <td style="width:70%; vertical-align:middle"><div class="title"><?= $e($club['name'] ?? '') ?></div></td>
        <td style="width:30%; text-align:right"><img class="logo" src="<?= $logo ?>" alt=""></td>
    </tr>
</table>

<table style="width:100%; margin-top:26pt">
    <tr>
        <td style="width:58%">
            <?php if ($senderLine !== ''): ?><div class="sender-line"><?= $e($senderLine) ?></div><?php endif; ?>
            <div class="recipient">
                <?php foreach ($invoice->recipient as $line): ?><?= $e($line) ?><br><?php endforeach; ?>
            </div>
        </td>
        <td style="width:42%" class="contact">
            <?php if ($has('street')): ?><?= $e($club['street']) ?><br><?php endif; ?>
            <?php if ($has('city')): ?><?= $e($club['city']) ?><br><?php endif; ?>
            <?php if ($has('phone')): ?><br>tel.: <?= $e($club['phone']) ?><br><?php endif; ?>
            <?php if ($has('email')): ?><?= $e($club['email']) ?><br><?php endif; ?>
            <?php if ($has('web')): ?><?= $e($club['web']) ?><?php endif; ?>
        </td>
    </tr>
</table>

<table style="width:100%; margin-top:30pt">
    <tr>
        <td style="width:50%"><h2>Rechnung</h2></td>
        <td style="width:50%" class="meta">
            <span class="number">Rechnung Nr.: <?= $e($invoice->number) ?></span><br>
            <span style="font-size:8.5pt"><?= $e($date($invoice->date)) ?></span><br>
            <?php if ($invoice->customerNumber !== null && $invoice->customerNumber !== ''): ?>Kunden-Nr.: <?= $e($invoice->customerNumber) ?><br><?php endif; ?>
            <?php if ($invoice->handler !== null && $invoice->handler !== ''): ?>Bearbeiter: <?= $e($invoice->handler) ?><?php endif; ?>
        </td>
    </tr>
</table>

<?php if ($invoice->salutation): ?><p style="margin-top:4pt"><?= $e($invoice->salutation) ?></p><?php endif; ?>
<?php if ($invoice->intro): ?><p><?= $multiline($invoice->intro) ?></p><?php endif; ?>

<table class="items">
    <thead>
        <tr>
            <th style="width:6%">Pos</th>
            <th style="width:46%">Beschreibung</th>
            <th class="r" style="width:16%">Einzelpreis</th>
            <th class="r" style="width:14%">Menge</th>
            <th class="r" style="width:18%">Gesamtpreis</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($invoice->items as $index => $item): ?>
        <tr>
            <td><?= $index + 1 ?></td>
            <td>
                <div class="item-title"><?= $e($item->title) ?></div>
                <?php foreach ($item->details as $detail): ?><div class="detail">- <?= $e($detail) ?></div><?php endforeach; ?>
            </td>
            <td class="r"><?= $e(Money::format($item->unitPriceCents)) ?></td>
            <td class="r"><?= $e(Money::quantity($item->quantity) . ($item->unit !== '' ? ' ' . $item->unit : '')) ?></td>
            <td class="r"><?= $e(Money::format($item->totalCents())) ?></td>
        </tr>
        <?php endforeach; ?>
        <tr class="items-end"><td colspan="5" style="padding:0"></td></tr>
    </tbody>
</table>

<?php if ($invoice->servicePeriod): ?>
<p style="margin-top:4pt">Leistungszeitpunkt: <?= $e($invoice->servicePeriod) ?></p>
<?php endif; ?>

<table class="totals">
    <?php if ($showVat): ?>
    <tr><td>Gesamtsumme</td><td class="r"><?= $e(Money::format($invoice->netCents())) ?></td></tr>
    <tr class="vat"><td>zzgl. <?= $e($vatLabel) ?> % MwSt</td><td class="r"><?= $e(Money::format($invoice->vatCents())) ?></td></tr>
    <?php endif; ?>
    <tr class="gross"><td>Endbetrag</td><td class="r"><?= $e(Money::format($invoice->grossCents())) ?></td></tr>
</table>

<?php if ($invoice->note): ?><p class="payment"><?= $multiline($invoice->note) ?></p><?php endif; ?>

<?php if ($invoice->dueDate !== null || $has('iban')): ?>
<p class="payment">
    Bitte überweisen Sie den Betrag
    <?php if ($invoice->dueDate !== null): ?>bis zum <?= $e($date($invoice->dueDate)) ?> <?php endif; ?>unter Angabe der Rechnungsnummer
    <?php if ($has('iban')): ?>auf folgendes Konto:<br>
        <strong><?= $e($club['bank_name'] ?? '') ?><?= $has('bank_name') ? ' // ' : '' ?>IBAN: <?= $e($club['iban']) ?><?= $has('bic') ? ' // BIC: ' . $e($club['bic']) : '' ?></strong>
    <?php else: ?>.<?php endif; ?>
</p>
<?php endif; ?>

</body>
</html>
