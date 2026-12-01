<?php

declare(strict_types=1);

namespace App\Pdf;

use App\Http\Response;
use App\Support\Path;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/**
 * Erzeugt Rechnungs-PDFs (dompdf). Eine Klasse, drei Wege zum selben Ergebnis:
 *
 *   $pdf->render($invoice)             PDF als String (Bytes), z. B. für E-Mail-Anhang
 *   $pdf->save($invoice)               PDF als Datei speichern, liefert den Pfad
 *   $pdf->response($invoice, true)     fertige HTTP-Antwort (Anzeige oder Download) für einen Controller
 *
 * Absender (Verein, Bank, Steuernummer) kommen aus config/invoice.php; das Layout steht in templates/invoice.php.
 * Gespeichert wird nur in backend/storage/invoices (nicht öffentlich erreichbar): Dateien werden über einen
 * Controller mit Rechteprüfung ausgeliefert, nie direkt per URL.
 */
final class InvoicePdf
{
    /** @var array<string, string> */
    private readonly array $club;

    /**
     * @param array<string, mixed> $club        Absenderdaten (config/invoice.php, Schlüssel "club")
     * @param string               $storageDir  backend/storage
     * @param string               $basePath    backend/ (zum Auflösen eines relativen Logo-Pfads)
     */
    public function __construct(
        array $club,
        private readonly string $storageDir,
        private readonly string $basePath = '',
        private readonly ?string $templateFile = null,
    ) {
        $this->club = array_map(static fn (mixed $value): string => trim((string) $value), $club);
    }

    /** @return string PDF-Datei als Bytes */
    public function render(Invoice $invoice): string
    {
        $dompdf = new Dompdf($this->options());
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($this->html($invoice), 'UTF-8');
        $dompdf->render();

        // "Seite x von y" nur bei mehrseitigen Rechnungen
        $fonts = $dompdf->getFontMetrics();
        $font = $fonts->getFont('Helvetica');
        $dompdf->getCanvas()->page_script(
            static function (int $page, int $count, $canvas) use ($font): void {
                if ($count > 1) {
                    $canvas->text(470, 28, "Seite $page von $count", $font, 8, [0.4, 0.4, 0.4]);
                }
            },
        );

        $output = $dompdf->output();

        if ($output === null || $output === '') {
            throw new RuntimeException('Das PDF konnte nicht erzeugt werden');
        }

        return $output;
    }

    /**
     * Speichert die Rechnung in storage/invoices/ (Verzeichnis wird bei Bedarf angelegt).
     * Eine vorhandene Datei mit demselben Namen wird atomar ersetzt.
     *
     * @param string|null $filename eigener Dateiname; Standard "Rechnung-<Nummer>.pdf". Wird bereinigt.
     * @return string absoluter Pfad der gespeicherten Datei
     */
    public function save(Invoice $invoice, ?string $filename = null): string
    {
        $directory = $this->ensureDirectory($this->storageDir . '/invoices');
        $path = $directory . '/' . $this->filename($invoice, $filename);

        $bytes = $this->render($invoice);
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, $bytes) === false || !rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Die Rechnung konnte nicht gespeichert werden');
        }

        return $path;
    }

    /** Fertige Antwort für einen Controller: $download = true -> Speichern-Dialog, sonst Anzeige im Browser. */
    public function response(Invoice $invoice, bool $download = false): Response
    {
        return Response::pdf($this->render($invoice), $this->filename($invoice), $download);
    }

    /** "Rechnung-220001.pdf": nur Buchstaben, Ziffern, Punkt, Bindestrich und Unterstrich (kein Pfad, keine Sonderzeichen). */
    public function filename(Invoice $invoice, ?string $custom = null): string
    {
        $name = $custom !== null && trim($custom) !== '' ? basename($custom) : 'Rechnung-' . $invoice->number;
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
        $name = preg_replace('/-{2,}/', '-', $name) ?? '';
        $name = trim(preg_replace('/\.pdf$/i', '', $name) ?? '', '.-_');

        return ($name === '' ? 'Rechnung' : $name) . '.pdf';
    }

    /** HTML aus dem Template (ohne PDF-Erzeugung; nützlich zum Testen und für Vorschauen) */
    public function html(Invoice $invoice): string
    {
        $template = $this->templateFile ?? dirname(__DIR__, 2) . '/templates/invoice.php';

        if (!is_file($template)) {
            throw new RuntimeException('Rechnungs-Template fehlt: ' . $template);
        }

        $club = $this->club;
        $logo = $this->logoDataUri();

        // Das Template bekommt nur diese drei Variablen und gibt das HTML per Ausgabepuffer zurück
        return (static function () use ($template, $invoice, $club, $logo): string {
            ob_start();

            try {
                include $template;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }

            return (string) ob_get_clean();
        })();
    }

    private function options(): Options
    {
        $cache = $this->ensureDirectory($this->storageDir . '/pdf-cache');

        $options = new Options();
        $options->set('isRemoteEnabled', false);   // keine Zugriffe auf fremde Server (SSRF)
        $options->set('isPhpEnabled', false);      // kein PHP im HTML
        $options->set('defaultFont', 'Helvetica');
        $options->set('fontDir', $cache);
        $options->set('fontCache', $cache);
        $options->set('tempDir', $cache);
        $options->set('chroot', [dirname(__DIR__, 2) . '/templates', $this->storageDir]);

        return $options;
    }

    /** Eigenes Logo (PNG/JPG/SVG) oder das mitgelieferte Blatt-Symbol, als data:-URI eingebettet. */
    private function logoDataUri(): string
    {
        $configured = $this->club['logo_path'] ?? '';

        if ($configured !== '') {
            $file = Path::isAbsolute($configured) ? $configured : Path::resolve($this->basePath, $configured);
            $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml'];
            $type = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;

            if ($type !== null && is_file($file) && filesize($file) <= 2_000_000) {
                return 'data:' . $type . ';base64,' . base64_encode((string) file_get_contents($file));
            }
        }

        $leaf = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><path fill="#1b7a3a" d="M50 6C24 22 14 46 20 70c4 12 14 20 26 22V58c-7-8-9-18-6-28 4 6 8 10 10 16V6z"/>'
            . '<path fill="#52b788" d="M50 6c26 16 36 40 30 64-4 12-14 20-26 22V58c7-8 9-18 6-28-4 6-8 10-10 16V6z"/></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($leaf);
    }

    private function ensureDirectory(string $directory): string
    {
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Verzeichnis kann nicht angelegt werden: ' . $directory);
        }

        return $directory;
    }
}
