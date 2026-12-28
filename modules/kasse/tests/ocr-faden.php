<?php
declare(strict_types=1);
// Texterkennung der Rechnungen: jede Seite mit einem Faden, die Seiten gleichzeitig, unabhängig von der Zahl der Kerne. Die Programme sind
// nachgestellt (Ersatz im Namensraum der Kasse); das nachgestellte tesseract gibt sein OMP_THREAD_LIMIT als Text zurück.
namespace PraxisherzKasse;

final class Nachbau { public static array $aufrufe = []; public static int $seiten = 1; }

function is_executable(string $pfad): bool { return in_array(basename($pfad), ['nproc', 'pdftoppm', 'tesseract'], true); }

function proc_open(array $befehl, array $dateien, mixed &$rohre, ?string $ordner = null, ?array $umgebung = null): mixed {
    $name = basename((string)$befehl[0]);
    Nachbau::$aufrufe[] = $name;
    $seite = (int)substr((string)end($befehl), -1);
    $ersatz = match ($name) {
        'nproc' => ['/bin/sh', '-c', 'echo 8'],                     // Rechner mit vielen Kernen
        'pdftoppm' => $seite <= Nachbau::$seiten ? ['/bin/sh', '-c', ': > "$1"', 'sh', end($befehl) . '.png'] : ['/bin/sh', '-c', 'exit 99'],
        'tesseract' => ['/bin/sh', '-c', 'echo "Faden $OMP_THREAD_LIMIT"'],
    };
    return \proc_open($ersatz, $dateien, $rohre, $ordner, $umgebung);
}

require dirname(__DIR__) . '/src/bootstrap.php';
foreach ([1, 2, 4] as $seiten) {
    Nachbau::$seiten = $seiten;
    Nachbau::$aufrufe = [];
    $text = (new \ReflectionMethod(T2medInvoice::class, 'ocrLesen'))->invoke(null, '%PDF-erfunden');
    $soll = implode("\f", array_fill(0, $seiten, "Faden 1\n"));
    if ($text !== $soll) { fwrite(STDERR, "FEHLER: $seiten Seite(n), nicht jede mit einem Faden: " . json_encode($text) . "\n"); exit(1); }
    if (count(array_keys(Nachbau::$aufrufe, 'tesseract', true)) !== $seiten) { fwrite(STDERR, "FEHLER: nicht jede Seite einmal gelesen\n"); exit(1); }
}
echo "ocr-faden.php: alles in Ordnung\n";
