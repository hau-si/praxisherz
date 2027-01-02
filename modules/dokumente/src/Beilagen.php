<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Anhänge von KIM-Nachrichten, die weder PDF noch JPEG noch PNG sind: Word, TIFF, Arztbrief als XML, ZIP … Das Dokument im Posteingang ist eine lesbare
 * Abschrift oder, wo das nicht geht, ein Deckblatt (lib/umwandeln.py). Das Original liegt immer unverändert als Beilage daneben (Tabelle beilagen, Ordner
 * „beilagen“), ebenso Beiwerk wie die Signatur. Beilagen werden nie im Browser angezeigt, nur heruntergeladen, und gehen mit ihrem Dokument.
 */
final class Beilagen {
    /** Nur für Tests: anderes Umwandelprogramm (Liste wie für proc_open). */
    public static ?array $programm = null;
    public const ZEIT = 40;                // Sekunden je Datei
    public const ZEIT_NACHRICHT = 90;      // zusammen je Nachricht; was danach kommt, erhält ein Deckblatt, denn so lange ist das KIM-Konto gesperrt
    private const ZEILEN = 1500;           // Zeilen einer Abschrift (Mailpdf fasst 30 Seiten)
    private const GEFAEHRLICH = ['exe', 'scr', 'bat', 'cmd', 'com', 'pif', 'js', 'jse', 'vbs', 'vbe', 'wsf', 'hta', 'jar', 'msi', 'ps1', 'lnk', 'iso', 'img', 'vhd', 'cpl', 'dll', 'reg', 'chm', 'url',
        'htm', 'html', 'xhtml', 'svg', 'docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'pptm', 'doc', 'xls', 'ppt', 'one', 'zip', 'rar', '7z', 'gz', 'tar', 'cab', 'sh', 'py', 'app', 'dmg', 'apk'];
    private const HINWEISE = ['bilder' => 'Bilder oder eingebettete Objekte fehlen hier.', 'zeichen' => 'Einzelne Zeichen sind hier nur als „?“ dargestellt.', 'gekuerzt' => 'Der Text ist hier gekürzt.'];

    /** Datei sicher schreiben: erst daneben, auf die Platte bringen, dann umbenennen. Danach darf die Nachricht im Postfach gelöscht werden. */
    public static function schreiben(string $ziel, string $inhalt): void {
        $neu = $ziel . '.neu';
        $f = @fopen($neu, 'wb');
        $ok = $f && @fwrite($f, $inhalt) === strlen($inhalt) && fflush($f) && fsync($f);
        if ($f) fclose($f);
        if (!$ok || !chmod($neu, 0600) || !rename($neu, $ziel)) { @unlink($neu); throw new \RuntimeException('Dokument ließ sich nicht speichern (Speicherplatz?).'); }
        if ($o = @fopen(dirname($ziel), 'r')) { @fsync($o); fclose($o); }         // auch den Namen im Ordner
    }

    public static function pfad(array $b): string { return Speicher::ordner('beilagen') . '/' . $b['datei']; }

    /** Art: original | beiwerk, mit „ ungeprueft“, wenn der Virenschutz nicht antwortete. Dieselbe Datei kommt an einem Dokument nur einmal vor. */
    public static function hinzufuegen(int $dok, string $name, string $inhalt, string $art): int {
        foreach (self::liste($dok) as $b) if ((int)$b['groesse'] === strlen($inhalt) && is_file(self::pfad($b)) && hash_file('sha256', self::pfad($b)) === hash('sha256', $inhalt)) return (int)$b['id'];
        $datei = bin2hex(random_bytes(12)) . '.bin';
        $ziel = Speicher::ordner('beilagen') . '/' . $datei;
        self::schreiben($ziel, $inhalt);
        try {
            Speicher::pdo()->prepare('INSERT INTO beilagen (dokument, name, datei, groesse, art) VALUES (?, ?, ?, ?, ?)')->execute([$dok, self::name($name), $datei, strlen($inhalt), $art]);
        } catch (\Throwable $e) { @unlink($ziel); throw $e; }
        return (int)Speicher::pdo()->lastInsertId();
    }

    private static function name(string $name): string {
        $name = trim((string)preg_replace('/[\x00-\x1f\x7f\/\\\\\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', ' ', mb_scrub($name, 'UTF-8')));
        return mb_substr($name !== '' ? $name : 'Anhang', 0, 120);
    }

    /** @return list<array> */
    public static function liste(int $dok): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM beilagen WHERE dokument = ? ORDER BY art LIKE 'beiwerk%', id");
        $s->execute([$dok]);
        return $s->fetchAll();
    }

    public static function eine(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM beilagen WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** Name beim Herunterladen: nur Nummer und Endung, denn der Name des Absenders nennt oft den Patienten. */
    public static function ladename(array $b): string {
        $e = self::endung((string)$b['name']);
        return 'Original-' . (int)$b['id'] . ($e !== '' ? '.' . $e : '');
    }

    private static function endung(string $name): string { return preg_match('/\.([A-Za-z0-9]{1,8})$/D', $name, $m) ? strtolower($m[1]) : ''; }

    /** Kann beim Öffnen Schaden anrichten (Programm, Makros, Archiv, Skripte)? */
    public static function gefaehrlich(string $name): bool { return in_array(self::endung($name), self::GEFAEHRLICH, true); }

    // ---- Löschen -----------------------------------------------------------------------------------------------------
    /** Mit dem Dokument (vor dessen Zeile aufrufen: Die Einträge verschwinden mit ihr). */
    public static function loeschen(int $dok): void {
        foreach (self::liste($dok) as $b) @unlink(self::pfad($b));
        Speicher::pdo()->prepare('DELETE FROM beilagen WHERE dokument = ?')->execute([$dok]);
    }

    /** Dateien ohne Eintrag (Abbruch zwischen Schreiben und Merken) nach einem Tag entfernen. Liefert die Anzahl. */
    public static function aufraeumen(?int $jetzt = null): int {
        $o = Speicher::$data . '/beilagen';
        $n = 0;
        $s = null;
        foreach (is_dir($o) ? (scandir($o) ?: []) : [] as $name) {
            if (!preg_match('/^[0-9a-f]{24}\.bin(\.neu)?$/D', $name) || ($jetzt ?? time()) - (int)@filemtime("$o/$name") < 86400) continue;
            $s ??= Speicher::pdo()->prepare('SELECT 1 FROM beilagen WHERE datei = ?');
            $s->execute([$name]);
            if ($s->fetchColumn() === false && @unlink("$o/$name")) $n++;
        }
        return $n;
    }

    /** Dokument $von wurde an $an angehängt: Die Originale gehören jetzt auch dorthin ($von verschwindet später aus dem Papierkorb). */
    public static function kopieren(int $von, int $an): void {
        foreach (self::liste($von) as $b) if (is_file(self::pfad($b))) self::hinzufuegen($an, (string)$b['name'], (string)file_get_contents(self::pfad($b)), (string)$b['art']);
    }

    // ---- Lesbar machen -----------------------------------------------------------------------------------------------
    /**
     * Anhang als PDF: [PDF, art] mit art = bild (TIFF und andere Bilder, vollständig), pdf, text (Abschrift) oder deckblatt. Scheitert nie an der Datei.
     * @return array{0:string,1:string}
     */
    public static function umwandeln(string $datei, string $name, string $typ = '', int $zeit = self::ZEIT): array {
        $roh = (string)file_get_contents($datei, false, null, 0, Dokumente::MAX_PDF + 1);
        $pruef = hash('sha256', $roh);
        $name = self::name($name);
        // PDF mit etwas davor (Leerzeile, Kopf eines Druckers): Programme zum Lesen nehmen sie an, die Erkennung am ersten Zeichen nicht
        if (strlen($roh) <= Dokumente::MAX_PDF && preg_match('/^(?:\xef\xbb\xbf)?\s{0,200}(?:\x1b%-12345X@PJL[^%]{0,800})?%PDF-/', substr($roh, 0, 1024), $m)) return [substr($roh, strlen($m[0]) - 5), 'pdf'];
        // „BM“ steht auch am Anfang von „BMI 31“: nur was wirklich ein Bild ist
        if (preg_match('/^(?:\xff\xd8\xff|\x89PNG)/', $roh) || (preg_match('/^(?:GIF8|BM|RIFF....WEBP)/s', $roh) && @getimagesizefromstring($roh) !== false)) {
            try { return [Verarbeitung::alsPdf($roh), 'bild']; } catch (\InvalidArgumentException) { return [self::deckblatt($name, strlen($roh), $pruef), 'deckblatt']; }
        }
        $ziel = $datei . '.pdf';
        @unlink($ziel);
        $a = null;
        if ($zeit > 0) {
            $befehl = self::$programm ?? ['/usr/bin/python3', '-I', '-B', dirname(__DIR__) . '/lib/umwandeln.py'];
            [$code, $aus] = Verarbeitung::programm($befehl, min($zeit, self::ZEIT), (string)json_encode(['datei' => $datei, 'name' => $name, 'typ' => $typ, 'ziel' => $ziel], JSON_UNESCAPED_SLASHES));
            $a = $code === 0 ? json_decode($aus, true) : null;
        }
        try {
            if (is_array($a) && ($a['ok'] ?? false) === true) {
                if (($a['art'] ?? '') === 'pdf' && is_file($ziel) && filesize($ziel) <= Dokumente::MAX_PDF) {
                    $pdf = (string)file_get_contents($ziel);
                    if (str_starts_with($pdf, '%PDF-') && Verarbeitung::seitenZahl($ziel) > 0) return [$pdf, 'bild'];
                }
                if (($a['art'] ?? '') === 'text' && is_string($a['text'] ?? null) && trim($a['text']) !== '') return [self::abschrift($name, $pruef, $a['text'], (array)($a['hinweis'] ?? [])), 'text'];
            }
        } finally { @unlink($ziel); }
        return [self::deckblatt($name, strlen($roh), $pruef), 'deckblatt'];
    }

    /** Der Prüfwert unterscheidet gleich aussehende Blätter verschiedener Dateien; sonst gälte das zweite als doppelt und käme nicht in den Eingang. */
    private static function abschrift(string $name, string $pruef, string $text, array $hinweise): string {
        $zeilen = 0;
        $kurz = [];
        foreach (explode("\n", $text) as $z) {
            $zeilen += max(1, substr_count(wordwrap($z, 92, "\n", true), "\n") + 1);
            if ($zeilen > self::ZEILEN) { $hinweise[] = 'gekuerzt'; break; }
            $kurz[] = $z;
        }
        $satz = 'Vereinfachte Darstellung von „' . $name . '“. Maßgeblich ist das Original.';
        foreach (self::HINWEISE as $h => $wort) if (in_array($h, $hinweise, true)) $satz .= ' ' . $wort;
        return Mailpdf::bauen(['Hinweis' => $satz, 'Prüfwert des Originals' => substr($pruef, 0, 16)], implode("\n", $kurz) . (in_array('gekuerzt', $hinweise, true) ? "\n\n[Hier gekürzt. Alles Weitere steht im Original.]" : ''));
    }

    private static function deckblatt(string $name, int $groesse, string $pruef): string {
        return Mailpdf::bauen(['Anhang' => $name, 'Größe' => Ansicht::groesse($groesse), 'Prüfwert des Originals' => substr($pruef, 0, 16)],
            "Dieser Anhang lässt sich hier nicht anzeigen. Original herunterladen.\n\nDas Original liegt unverändert am Dokument in Praxisherz." . (self::gefaehrlich($name) ? "\n\nVorsicht: Dateien dieser Art können Schadsoftware enthalten. Nur öffnen, wenn Sie den Absender kennen und die Datei erwarten." : ''));
    }

    // ---- Anzeige -----------------------------------------------------------------------------------------------------
    /** Aufklappzeile „Originale“ am Dokument; '' = keine. */
    public static function ansicht(array $d): string {
        $l = self::liste((int)$d['id']);
        if (!$l) return '';
        $zeilen = '';
        $vorsicht = $offen = false;
        foreach ($l as $b) {
            $warnen = self::gefaehrlich((string)$b['name']);
            $vorsicht = $vorsicht || $warnen;
            $offen = $offen || str_starts_with((string)$b['art'], 'original');
            $zeilen .= '<li><a href="' . dk_h(Ansicht::u('/original/' . (int)$b['id'])) . '">' . dk_h((string)$b['name']) . '</a> <small>' . Ansicht::groesse((int)$b['groesse'])
                . ($warnen ? ', mit Vorsicht öffnen' : '') . (str_ends_with((string)$b['art'], 'ungeprueft') ? ', nicht auf Viren geprüft' : '') . '</small></li>';
        }
        return '<details class="dk-unter dk-originale"' . ($offen ? ' open' : '') . '><summary>' . Ansicht::ico('herunter') . (count($l) === 1 ? 'Original herunterladen' : count($l) . ' Originale herunterladen') . '</summary><div><ul>' . $zeilen . '</ul>'
            . ($vorsicht ? '<p class="dk-klein">Dateien dieser Art können Schadsoftware enthalten. Nur öffnen, wenn Sie den Absender kennen und die Datei erwarten.</p>' : '') . '</div></details>';
    }
}
