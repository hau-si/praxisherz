<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Mehrseitige TIFF-Datei aus JPEG-Bildern (eine Seite je Bild, JPEG in TIFF: Kompression 7, je Seite ein Streifen mit dem ganzen JPEG).
 * Eigener kleiner Schreiber ohne Zusatzpaket; die Bilder werden vorher mit GD einheitlich gespeichert (Pdf::jpeg).
 */
final class Tiff {
    public const MAX_BYTES = 9 * 1024 * 1024;
    public const MAX_SEITEN = 200;

    /** @param list<array{daten:string,w:int,h:int,farbe:string}> $bilder wie von Pdf::jpeg */
    public static function bauen(array $bilder): string {
        $aus = "II*\0" . pack('V', 0);          // Zeiger auf das erste Verzeichnis wird nachgetragen
        $zeiger = 4;
        foreach ($bilder as $b) {
            $grau = $b['farbe'] === '/DeviceGray';
            if (strlen($aus) % 2) $aus .= "\0";
            $datenAb = strlen($aus);
            $aus .= $b['daten'];
            if (strlen($aus) % 2) $aus .= "\0";
            $bitsAb = strlen($aus);
            if (!$grau) $aus .= pack('v3', 8, 8, 8);
            $dpiAb = strlen($aus);
            $aus .= pack('V2', 96, 1);
            $ifd = strlen($aus);
            $aus = substr_replace($aus, pack('V', $ifd), $zeiger, 4);
            // [Marke, Typ (3 = 16 Bit, 4 = 32 Bit, 5 = Bruch), Anzahl, Wert]
            $felder = [[256, 4, 1, $b['w']], [257, 4, 1, $b['h']], $grau ? [258, 3, 1, 8] : [258, 3, 3, $bitsAb], [259, 3, 1, 7], [262, 3, 1, $grau ? 1 : 6], [273, 4, 1, $datenAb],
                [277, 3, 1, $grau ? 1 : 3], [278, 4, 1, $b['h']], [279, 4, 1, strlen($b['daten'])], [282, 5, 1, $dpiAb], [283, 5, 1, $dpiAb], [296, 3, 1, 2]];
            $aus .= pack('v', count($felder));
            foreach ($felder as [$marke, $typ, $zahl, $wert]) $aus .= pack('vvV', $marke, $typ, $zahl) . ($typ === 3 && $zahl === 1 ? pack('vv', $wert, 0) : pack('V', $wert));
            $zeiger = strlen($aus);
            $aus .= pack('V', 0);
        }
        return $aus;
    }

    /** Bilddateien (JPEG) zu einer TIFF-Datei; passt sie nicht in die Größe, werden die Bilder kleiner gerechnet. Null ohne lesbares Bild. */
    public static function ausDateien(array $pfade): ?string {
        $pfade = array_slice(array_values($pfade), 0, self::MAX_SEITEN);
        foreach ([1100, 800, 560] as $kante) {
            $bilder = [];
            foreach ($pfade as $p) {
                $j = Pdf::jpeg((string)$p, $kante);
                if ($j !== null) $bilder[] = $j;
            }
            if (!$bilder) return null;
            $t = self::bauen($bilder);
            if (strlen($t) <= self::MAX_BYTES) return $t;
        }
        throw new \RuntimeException('Die Bilder sind zusammen zu groß für eine Datei. Bitte weniger Bilder für das PDF auswählen.');
    }
}
