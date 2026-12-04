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
        $this->club = array_map(static fn(mixed $value): string => trim((string) $value), $club);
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

        $leaf = '<svg width="22"
     height="22"
     viewBox="0 0 24 24"
     fill="none"
     stroke="currentColor"
     stroke-width="2"
     stroke-linecap="round"
     stroke-linejoin="round"
     class="lucide lucide-leaf"
     aria-hidden="true"
     version="1.1"
     id="svg6"
     xmlns="http://www.w3.org/2000/svg">
    <path id="rect899" style="fill:#52b788;stroke:none;stroke-width:1.23709;stroke-linecap:square;paint-order:fill markers stroke" d="M 6.6120749,0 H 17.387925 C 21.051015,0 24,2.9489854 24,6.6120749 V 17.387925 C 24,21.051015 21.051015,24 17.387925,24 H 6.6120749 C 2.9489854,24 0,21.051015 0,17.387925 V 6.6120749 C 0,2.9489854 2.9489854,0 6.6120749,0 Z" />
    <path d="M 11.159049,17.30222 A 6.8190321,6.8190321 0 0 0 17.978081,10.483188 17.661293,17.661293 0 0 0 17.268902,5.5182506 0.68190321,0.68190321 0 0 0 16.072162,5.296632 c -1.617475,2.1179914 -3.549307,2.1179914 -5.731397,2.5271333 a 4.7733224,4.7733224 0 0 0 0.818284,9.4784547" id="path2" style="stroke-width:1.36381;stroke:#ffffff;stroke-opacity:1" />
    <path d="m 5.0219202,17.984123 a 3.409516,3.409516 0 0 1 1.9850203,-3.098568 c 1.8425024,-0.848288 2.345747,-0.829194 4.1521085,-2.356658" id="path4" style="stroke-width:1.36381;stroke:#ffffff;stroke-opacity:1" />
</svg>';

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
