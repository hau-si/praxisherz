<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Drucker „Hausbesuch“: Medikationsplan und Impfliste, die jemand in T2med dorthin druckt, gehen an die Basis (Praxis → Hausbesuche).
 *
 * Das Modul druckt und liest nur: Text je Seite, Bild je Seite. Zuordnen, aufbewahren und zeigen macht die Basis (core/php/Besuchsdruck.php). Ein Ausdruck
 * steht deshalb nie in der Tabelle der Dokumente, erscheint nicht im Posteingang und geht nie an eine KI. Übergeben wird versiegelt mit dem öffentlichen
 * Schlüssel der Basis (docs/MODUL-SCHNITTSTELLE.md, „Ausdrucke für den Hausbesuch“); danach ist die PDF hier weg.
 * Der Name des Druckauftrags (oft der des Patienten) wird weder gespeichert noch protokolliert.
 */
final class Besuchsdruck {
    public const DRUCKER = 'Hausbesuch';
    public const SEITEN_MAX = 10;
    public const SEITE_MAX = 600 * 1024;           // je Seitenbild
    public const GANZ_MAX = 4 * 1024 * 1024;       // alle Seitenbilder zusammen
    public const TEXT_MAX = 40_000;                // Zeichen je Seite
    public const WARTEN_MAX = 30;                  // mehr nimmt der Drucker nicht an; dann meldet der PC einen Druckfehler
    public const VERSUCHE = 3;
    public const BEHALTEN = 7 * 86400;             // so lange wartet ein Ausdruck, wenn die Basis ihn noch nicht annehmen kann
    /** Nur für Tests: Ordner der Verbindung „arbeitsplatz“. */
    public static ?string $ordner = null;

    private static function ziel(\PraxisherzModul $k): string { return self::$ordner ?? (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); }

    /** @return list<string> wartende Ausdrucke, älteste zuerst */
    private static function wartend(): array {
        $l = [];
        foreach (glob(Speicher::$data . '/besuchsdruck/*.pdf') ?: [] as $f) if (preg_match('/^[0-9a-f]{32}\.pdf$/D', basename($f))) $l[$f] = (int)@filemtime($f);
        asort($l);
        return array_keys($l);
    }

    /** Öffentlicher Schlüssel der Basis; '' = die Basis kann noch keine Ausdrucke annehmen. */
    private static function schluessel(\PraxisherzModul $k): string {
        $datei = self::ziel($k) . '/besuchsdruck-schluessel.json';
        if (!@is_file($datei) || is_link($datei)) return '';
        $j = json_decode((string)@file_get_contents($datei, false, null, 0, 1000), true);
        $s = is_array($j) && ($j['format'] ?? 0) === 1 && is_string($j['schluessel'] ?? null) ? (string)base64_decode($j['schluessel'], true) : '';
        return strlen($s) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES ? $s : '';
    }

    /** Druckauftrag annehmen (lib/druckauftrag.php). Druckzeit = Änderungszeit der Datei. */
    public static function annehmen(string $pdf): void {
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf) > Dokumente::MAX_PDF) throw new \InvalidArgumentException('Der Ausdruck ließ sich nicht lesen.');
        if (count(self::wartend()) >= self::WARTEN_MAX) throw new \InvalidArgumentException('Es warten schon zu viele Ausdrucke. Bitte in ein paar Minuten noch einmal drucken.');
        $datei = Speicher::ordner('besuchsdruck') . '/' . bin2hex(random_bytes(16));
        if (@file_put_contents($datei . '.neu', $pdf) !== strlen($pdf) || !@chmod($datei . '.neu', 0600) || !@rename($datei . '.neu', $datei . '.pdf')) { @unlink($datei . '.neu'); throw new \RuntimeException('Der Ausdruck ließ sich nicht speichern.'); }
        @touch(Speicher::$data . '/aufbereiten.an');
    }

    /** Wartet etwas, das die Basis annehmen kann? Dann die Marke für den Dienst „aufbereiten“. Räumt nebenbei Liegengebliebenes weg; liefert, wie viel. */
    public static function pflege(\PraxisherzModul $k, ?int $jetzt = null): int {
        $jetzt ??= time();
        if (!is_dir(Speicher::$data . '/besuchsdruck')) return 0;
        $weg = 0;
        foreach (self::wartend() as $f) if ((int)@filemtime($f) < $jetzt - self::BEHALTEN) { self::weg($f); $weg++; }
        foreach (glob(Speicher::$data . '/besuchsdruck/*.{neu,versuch}', GLOB_BRACE) ?: [] as $f)
            if ((int)@filemtime($f) < $jetzt - 3600 && !is_file(substr($f, 0, (int)strrpos($f, '.')) . '.pdf')) @unlink($f);
        if (self::wartend() && self::schluessel($k) !== '') @touch(Speicher::$data . '/aufbereiten.an');
        return $weg;
    }

    private static function weg(string $pdf): void { @unlink($pdf); @unlink(substr($pdf, 0, -4) . '.versuch'); }

    /** Alle wartenden Ausdrucke lesen und übergeben (Dienst aufbereiten). Liefert die Zahl; Fehler nur mit ihrer Art, nie mit Inhalt. */
    public static function lauf(\PraxisherzModul $k): int {
        $liste = self::wartend();
        if (!$liste) return 0;
        $schluessel = self::schluessel($k);
        $ordner = self::ziel($k);
        if ($schluessel === '' || !@is_dir($ordner) || !@is_writable($ordner)) return 0;
        $n = 0;
        foreach ($liste as $pdf) {
            // Vor dem Start mitzählen: Stirbt der Dienst an diesem Ausdruck, kommt er beim dritten Anlauf als „nicht lesbar“ an, statt still zu verschwinden
            $zaehler = substr($pdf, 0, -4) . '.versuch';
            $versuch = (int)@file_get_contents($zaehler) + 1;
            $gedruckt = (int)filemtime($pdf);
            if (@file_put_contents($zaehler, (string)$versuch) === false) return $n;
            try { $d = $versuch >= self::VERSUCHE ? self::fehler('unlesbar', 0) : self::lesen($pdf); }
            catch (\Throwable $e) { error_log('dokumente: Ausdruck für den Hausbesuch nicht lesbar (' . get_class($e) . ')'); $d = self::fehler('unlesbar', 0); }
            @touch($pdf, $gedruckt);          // das Erkennen schreibt die PDF neu; die Druckzeit bleibt
            $kennung = basename($pdf, '.pdf');
            $d = ['format' => 1, 'kennung' => $kennung, 'gedruckt' => $gedruckt] + $d;
            if (!self::uebergeben($ordner, $kennung, $d, $schluessel)) { @unlink($zaehler); return $n; }          // Platte voll: der nächste Lauf versucht es wieder
            self::weg($pdf);
            $n++;
        }
        return $n;
    }

    private static function fehler(string $grund, int $seiten, array $bilder = []): array {
        return ['seiten' => $seiten, 'ganz' => false, 'fehler' => $grund, 'texte' => [], 'bilder' => $bilder];
    }

    /** Text und Bild je Seite. ganz = jede Seite ist vollständig gelesen; nur dann darf die Basis von selbst zuordnen. */
    private static function lesen(string $pdf): array {
        $seiten = Verarbeitung::seitenZahl($pdf);
        if ($seiten < 1) return self::fehler('unlesbar', 0);
        $lang = $seiten > self::SEITEN_MAX;
        $texte = [];
        $ganz = true;
        if (!$lang) {
            $texte = self::teilen(Verarbeitung::text($pdf), $seiten);
            // Eine Seite ohne Textebene (Bild): das ganze Dokument erkennen. Das dreht auch falsch liegende Seiten, deshalb kommen die Bilder erst danach
            if (array_filter($texte, static fn(string $t): bool => mb_strlen((string)preg_replace('/\s+/u', '', $t)) < 20)) {
                if (!is_executable('/usr/bin/tesseract')) $ganz = false;
                else try { [$t, , $ganz] = Verarbeitung::erkennen($pdf, true); $texte = self::teilen($t, $seiten); } catch (\RuntimeException) { $ganz = false; }
            }
            foreach ($texte as $i => $t) if (mb_strlen($t) > self::TEXT_MAX) { $texte[$i] = mb_substr($t, 0, self::TEXT_MAX); $ganz = false; }
        }
        $grenze = min(self::SEITE_MAX, intdiv(self::GANZ_MAX, $lang ? 1 : $seiten));
        $bilder = [];
        for ($i = 1; $i <= ($lang ? 1 : $seiten); $i++) {
            $b = self::bild($pdf, $i, $grenze);
            if ($b === null || $b === '') return self::fehler($b === null ? 'zu_gross' : 'unlesbar', $seiten, array_slice($bilder, 0, 1));
            $bilder[] = base64_encode($b);
        }
        return $lang ? self::fehler('zu_lang', $seiten, $bilder) : ['seiten' => $seiten, 'ganz' => $ganz, 'fehler' => '', 'texte' => $texte, 'bilder' => $bilder];
    }

    /** @return list<string> genau ein Text je Seite */
    private static function teilen(string $text, int $seiten): array { return array_map('trim', array_slice(array_pad(explode("\f", $text), $seiten, ''), 0, $seiten)); }

    /** Seite als Graustufenbild, gut lesbar und höchstens $grenze Byte: PNG mit 150 dpi, sonst JPEG, sonst kleiner. '' = nicht lesbar, null = bleibt zu groß. */
    private static function bild(string $pdf, int $seite, int $grenze): ?string {
        $ziel = Speicher::ordner('arbeit') . '/hb-' . bin2hex(random_bytes(6)) . '.png';
        try {
            foreach ([150, 110] as $dpi) {
                @unlink($ziel);
                [$c] = Verarbeitung::programm(['/usr/bin/gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pnggray', '-r' . $dpi, '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-dFirstPage=' . $seite, '-dLastPage=' . $seite, '-o', $ziel, $pdf]);
                $m = $c === 0 && Verarbeitung::bildGanz($ziel) ? @getimagesize($ziel) : false;
                if (!$m) return '';
                if (max($m[0], $m[1]) > 4000) return null;          // größer als A3: kein Medikationsplan
                if (filesize($ziel) <= $grenze) return (string)file_get_contents($ziel);
                if (!($b = @imagecreatefrompng($ziel))) return '';
                ob_start(); imagejpeg($b, null, 80); $jpg = (string)ob_get_clean();
                if ($jpg !== '' && strlen($jpg) <= $grenze) return $jpg;
            }
            return null;
        } finally { @unlink($ziel); }
    }

    private static function uebergeben(string $ordner, string $kennung, array $d, string $schluessel): bool {
        $klar = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $zu = sodium_crypto_box_seal($klar, $schluessel);
        $tmp = $ordner . '/.besuchsdruck-' . $kennung . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $zu) !== strlen($zu) || !@chmod($tmp, 0660) || !@rename($tmp, "$ordner/besuchsdruck-$kennung.box")) { @unlink($tmp); return false; }
        return true;
    }

    /** Hinweis im Modul, nur mit Zahl: Es wurde gedruckt, aber die Basis kann noch nichts annehmen. */
    public static function hinweise(\PraxisherzModul $k): array {
        $n = is_dir(Speicher::$data . '/besuchsdruck') ? count(self::wartend()) : 0;
        if ($n === 0 || self::schluessel($k) !== '') return [];
        return [['titel' => $n === 1 ? '1 Ausdruck für Hausbesuche wartet' : $n . ' Ausdrucke für Hausbesuche warten', 'text' => 'Bitte zuerst die Basis aktualisieren (Einrichtung → Updates). Nach 7 Tagen werden sie gelöscht.',
            'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => dk_basis() . '/']];
    }
}
