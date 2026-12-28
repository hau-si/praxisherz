<?php
declare(strict_types=1);
// Drucker des Moduls dokumente: php druckauftrag.php <Drucker> <Datei>. Die Datei (PDF, sonst PostScript → PDF mit Ghostscript) wird
// zum Entwurf im Ausgang (Faxdrucker vFax… = Fax, vPatient = E-Mail an Patienten) oder geht für den Hausbesuch an die Basis (Hausbesuch). Meldungen sind feste Texte, nie Inhalte des Dokuments.
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Besuchsdruck, Dokumente, Faxen, Speicher, Verarbeitung};

$drucker = (string)($argv[1] ?? '');
$datei = (string)($argv[2] ?? '');
try {
    if ((!Faxen::druckerName($drucker) && !in_array($drucker, [PraxisherzDokumente\Patientenpost::DRUCKER, Besuchsdruck::DRUCKER], true)) || !is_file($datei)) throw new InvalidArgumentException('Aufruf ungültig.');
    if (filesize($datei) > Dokumente::MAX_PDF) throw new InvalidArgumentException('Dokument zu groß (höchstens 30 MB).');
    $inhalt = (string)file_get_contents($datei);
    if (str_starts_with($inhalt, '%!')) {
        // PostScript: Zwischendateien im eigenen Datenordner mit der Endung .pdf (AppArmor von Ghostscript).
        $ziel = Speicher::ordner('arbeit') . '/druck-' . bin2hex(random_bytes(6)) . '.pdf';
        [$code] = Verarbeitung::programm(['/usr/bin/gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-sPAPERSIZE=a4', '-o', $ziel, $datei]);
        $inhalt = $code === 0 && is_file($ziel) ? (string)file_get_contents($ziel) : '';
        @unlink($ziel);
    } else {
        $inhalt = Verarbeitung::alsPdf($inhalt);
    }
    if ($drucker === Besuchsdruck::DRUCKER) {          // ohne den Namen des Auftrags: Er enthält oft den des Patienten
        Besuchsdruck::annehmen($inhalt);
        fwrite(STDERR, "INFO: Ausdruck angenommen.\n");
        exit(0);
    }
    Faxen::druckAblegen($drucker, $inhalt, (string)(getenv('IPP_JOB_NAME') ?: 'Druckauftrag'));
    fwrite(STDERR, "INFO: Dokument liegt im Ausgang.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . ($e instanceof InvalidArgumentException ? $e->getMessage() : 'Dokument ließ sich nicht ablegen.') . "\n");
    exit(1);
}
