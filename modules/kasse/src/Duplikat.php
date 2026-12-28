<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Hängt an eine Rechnung ein zweites Exemplar an (für den Postversand), jede Seite der Kopie oben rechts mit „Duplikat“ beschriftet.
 * Bei beidseitigem Druck und ungerader Seitenzahl kommt eine Leerseite dazwischen, damit das Duplikat auf einem neuen Blatt beginnt.
 */
final class Duplikat {
    private const SEITE = '<svg xmlns="http://www.w3.org/2000/svg" width="210mm" height="297mm" viewBox="0 0 595 842">%s</svg>';
    private const MARKE = '<text x="573" y="26" text-anchor="end" font-family="DejaVu Sans, sans-serif" font-size="11" font-weight="bold" fill="#444444">Duplikat</text>';

    private static function qpdf(): string {
        foreach (['/usr/bin/qpdf', '/usr/local/bin/qpdf', '/opt/homebrew/bin/qpdf'] as $pfad) if (is_executable($pfad)) return $pfad;
        throw new Problem('qpdf für das Duplikat fehlt. Bitte das Modul unter Einrichtung → Module neu installieren.', 503);
    }

    private static function lauf(array $argumente): array {
        $e = Command::run($argumente, '', 30);
        if (!in_array($e['code'], [0, 3], true)) throw new Problem('Das Duplikat der Rechnung ließ sich nicht erzeugen. Es wurde nichts verschickt.', 502);
        return $e;
    }

    public static function anhaengen(string $pdf, bool $beidseitig): string {
        $qpdf = self::qpdf();
        $ordner = sys_get_temp_dir() . '/ks-dup-' . bin2hex(random_bytes(8));
        if (!mkdir($ordner, 0700)) throw new Problem('Das Duplikat ließ sich nicht vorbereiten.', 500);
        $d = static fn(string $n): string => $ordner . '/' . $n . '.pdf';
        try {
            file_put_contents($d('roh'), $pdf);
            self::lauf([$qpdf, '--decrypt', '--warning-exit-0', $d('roh'), $d('original')]);
            // Seitenzahl aus einer Klartext-Fassung zählen, nicht aus der Ausgabe von qpdf: Unter Ubuntu 26.04 (AppArmor) darf
            // qpdf nur in Dateien mit der Endung .pdf schreiben, seine Standardausgabe käme hier leer an.
            self::lauf([$qpdf, '--warning-exit-0', '--qdf', '--object-streams=disable', $d('original'), $d('klar')]);
            $seiten = (int)preg_match_all('~/Type\s*/Page(?![A-Za-z])~', (string)@file_get_contents($d('klar')));
            if ($seiten < 1 || $seiten > 40) throw new Problem('Das Duplikat ließ sich nicht erzeugen (Seitenzahl der Rechnung).', 502);
            file_put_contents($d('marke'), ReceiptPdf::convert(sprintf(self::SEITE, self::MARKE)));
            self::lauf([$qpdf, '--warning-exit-0', $d('original'), '--overlay', $d('marke'), '--repeat=1', '--', $d('kopie')]);
            $teile = [$d('original'), '1-z'];
            if ($beidseitig && $seiten % 2 === 1) {
                file_put_contents($d('leer'), ReceiptPdf::convert(sprintf(self::SEITE, '')));
                array_push($teile, $d('leer'), '1');
            }
            array_push($teile, $d('kopie'), '1-z');
            self::lauf(array_merge([$qpdf, '--warning-exit-0', '--empty', '--pages'], $teile, ['--', $d('fertig')]));
            $fertig = (string)@file_get_contents($d('fertig'));
            if (!str_starts_with($fertig, '%PDF-')) throw new Problem('Das Duplikat der Rechnung ließ sich nicht erzeugen. Es wurde nichts verschickt.', 502);
            return $fertig;
        } finally {
            foreach (glob($ordner . '/*') ?: [] as $datei) @unlink($datei);
            @rmdir($ordner);
        }
    }
}
