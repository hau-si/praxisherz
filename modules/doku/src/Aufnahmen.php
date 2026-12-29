<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Ton eines Gesprächs: Der Browser schickt die laufende Aufnahme in Teilen, sie wächst zu einer Datei im Arbeitsspeicher (/run). Eine Datei je
 * Aufnahme, weil Sprechernummern nur innerhalb einer Anfrage an die KI gelten. Nach der Erkennung wird sie sofort gelöscht, spätestens nach
 * TON_STUNDEN. Fällt der Server vorher aus, ist sie weg – das sagt die Seite dann auch.
 */
final class Aufnahmen {
    public const MAX = 25 * 1024 * 1024;          // mehr nimmt die KI-Verbindung der Basis nicht an
    public const TEIL_MAX = 4 * 1024 * 1024;
    public const TON_STUNDEN = 12;
    /** So lange ohne neuen Teil gilt eine laufende Aufnahme als abgerissen (Browser zu, PC aus). */
    public const STILL = 90;
    public const EINVERSTANDEN = 'Alle im Raum wissen von der Aufnahme und sind damit einverstanden.';
    public const VERLOREN = 'Die Aufnahme ist nicht mehr da (Neustart des Servers oder Frist abgelaufen).';

    /** Diktat unter das Gespräch oder in ein Feld: Nur wer dokumentiert, spricht. Dafür braucht es kein Einverständnis und keine Sprechertrennung. */
    public const DIKTAT = 'diktat';

    /** Geht das Diktat direkt in ein Feld des Entwurfs? */
    public static function insFeld(array $a): bool { return isset(Entwurf::FELDER[(string)$a['ziel']]); }

    /** „Aufnahme 2“, „Diktat“ oder „Diktat Befund“; gezählt werden nur die Aufnahmen des Gesprächs. @param list<array> $alle Aufnahmen des Gesprächs */
    public static function name(array $a, array $alle): string {
        if (self::insFeld($a)) return 'Diktat ' . Entwurf::FELDER[(string)$a['ziel']];
        if ($a['ziel'] !== '') return 'Diktat';
        return 'Aufnahme ' . count(array_filter($alle, static fn(array $x): bool => $x['ziel'] === '' && (int)$x['nr'] <= (int)$a['nr']));
    }

    public static function ordner(): string {
        return \PraxisherzModul::fluechtig(Speicher::$data) . '/ton';
    }

    public static function datei(array $a): string {
        if (!preg_match('/^[0-9a-f]{32}$/D', (string)$a['datei'])) throw new \InvalidArgumentException('Ungültige Aufnahme.');
        return self::ordner() . '/' . $a['datei'] . '.ton';
    }

    public static function tonWeg(array $a): void { @unlink(self::datei($a)); }

    /** Neue Aufnahme beginnen. Ohne das Einverständnis von heute nie, außer ein Admin hat den Haken ausgeschaltet (dann wird auch keines vermerkt). $fenster = Kennung der Seite: nur sie darf nahtlos eine zweite anfangen. $ziel: '' = Gespräch, DIKTAT oder ein Feld. */
    public static function beginnen(\PraxisherzModul $k, string $id, string $fenster, bool $einverstanden, string $wer, ?int $jetzt = null, string $ziel = ''): int {
        $jetzt ??= time();
        if (!preg_match('/^[0-9a-f]{16}$/D', $fenster)) throw new \InvalidArgumentException('Ungültige Anfrage.');
        if ($ziel !== '' && $ziel !== self::DIKTAT && !isset(Entwurf::FELDER[$ziel])) throw new \InvalidArgumentException('Ungültige Anfrage.');
        $z = Ki::zustand($k, 'ton');
        if (!$z['an']) throw new \InvalidArgumentException($z['grund']);
        $o = self::ordner();
        if (!is_dir($o) && !@mkdir($o, 0700, true) && !is_dir($o)) throw new \RuntimeException('Für die Aufnahme ist auf dem Server gerade kein Platz.');
        $frei = @disk_free_space($o);
        if ($frei !== false && $frei < 2 * self::MAX) throw new \RuntimeException('Für die Aufnahme ist auf dem Server gerade kein Platz.');
        return Speicher::ganz(static function (\PDO $pdo) use ($k, $id, $fenster, $einverstanden, $wer, $jetzt, $ziel): int {
            $s = Sitzungen::eins($k, $id);
            if (!$s) throw new \InvalidArgumentException('Dieses Gespräch gibt es nicht mehr.');
            if ($s['stand'] !== 'offen') throw new \InvalidArgumentException('Der Eintrag ist schon übertragen. Bitte den Patienten neu aus T2med öffnen.');
            if ($ziel === '' && Bestaetigung::noetig('einverstanden') && !self::einverstanden($s, $jetzt)) {
                if (!$einverstanden) throw new \InvalidArgumentException('Ohne Einverständnis keine Aufnahme: Bitte zuerst bestätigen, dass alle im Raum einverstanden sind. Fehlt der Haken, bitte die Seite neu laden.');
                $pdo->prepare('UPDATE sitzungen SET einverstanden = ?, einverstanden_von = ? WHERE id = ?')->execute([$jetzt, mb_substr($wer, 0, 80), $id]);
            }
            foreach ($s['aufnahmen'] as $a) if ($a['stand'] === 'laeuft' && $a['fenster'] !== $fenster && !self::still($a, $jetzt)) throw new Konflikt('In einem anderen Fenster läuft gerade eine Aufnahme zu diesem Gespräch.');
            $nr = 1 + max([0, ...array_map(static fn(array $a): int => (int)$a['nr'], $s['aufnahmen'])]);
            $pdo->prepare('INSERT INTO aufnahmen (sitzung, nr, fenster, datei, beginn, zeit, ziel) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$id, $nr, $fenster, bin2hex(random_bytes(16)), $jetzt, $jetzt, $ziel]);
            $pdo->prepare('UPDATE sitzungen SET geaendert = ? WHERE id = ?')->execute([$jetzt, $id]);
            return $nr;
        });
    }

    /** Soll die Seite nach diesem Aufruf aus T2med gleich aufnehmen? Nur bei einem leeren Gespräch: Wer zum Nachlesen noch einmal aufruft, nimmt nichts auf. */
    public static function vonSelbst(\PraxisherzModul $k, string $id): bool {
        if (!Bestaetigung::vonSelbst() || !Ki::zustand($k, 'ton')['an']) return false;
        $s = Sitzungen::eins($k, $id);
        return $s !== null && $s['stand'] === 'offen' && $s['aufnahmen'] === [] && $s['gespraech'] === '' && Entwurf::istLeer($s['entwurf']);
    }

    /** Gilt das Einverständnis noch (am selben Tag bestätigt)? */
    public static function einverstanden(array $s, ?int $jetzt = null): bool {
        return (int)$s['einverstanden'] > 0 && doku_uhr((int)$s['einverstanden'], 'Y-m-d') === doku_uhr($jetzt ?? time(), 'Y-m-d');
    }

    /** Kam seit STILL Sekunden kein Teil mehr? */
    public static function still(array $a, ?int $jetzt = null): bool {
        clearstatcache();
        return max((int)$a['beginn'], (int)@filemtime(self::datei($a))) < ($jetzt ?? time()) - self::STILL;
    }

    public static function eine(string $id, int $nr): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM aufnahmen WHERE sitzung = ? AND nr = ?');
        $s->execute([$id, $nr]);
        return $s->fetch() ?: throw new \InvalidArgumentException('Diese Aufnahme gibt es nicht mehr.');
    }

    /**
     * Ein Teil ab Stelle $von. Wiederholen schadet nicht: Schon Geschriebenes wird nur bestätigt. Liefert die Länge danach; passt $von nicht,
     * schickt der Browser ab dort weiter.
     */
    public static function teil(string $id, int $nr, int $von, string $daten): int {
        $a = self::eine($id, $nr);
        if ($a['stand'] !== 'laeuft') throw new \InvalidArgumentException('Diese Aufnahme ist schon beendet.');
        $l = strlen($daten);
        if ($l < 1 || $l > self::TEIL_MAX || $von < 0) throw new \InvalidArgumentException('Ungültiger Teil der Aufnahme.');
        $f = @fopen(self::datei($a), 'c+b') ?: throw new \RuntimeException('Die Aufnahme lässt sich auf dem Server nicht speichern.');
        @chmod(self::datei($a), 0600);
        try {
            flock($f, LOCK_EX);
            $da = (int)(fstat($f)['size'] ?? 0);
            if ($von > $da || $von + $l <= $da) return $da;
            if ($von + $l > self::MAX) throw new \InvalidArgumentException('Die Aufnahme ist zu lang. Bitte beenden und eine neue beginnen.');
            if ($von === 0 && self::art($daten) === '') throw new \InvalidArgumentException('Dieses Tonformat des Browsers wird nicht unterstützt.');
            fseek($f, $von);
            if (fwrite($f, $daten) !== $l || !fflush($f)) { ftruncate($f, $da); throw new \RuntimeException('Für die Aufnahme ist auf dem Server gerade kein Platz.'); }
            return $von + $l;
        } finally {
            fclose($f);
        }
    }

    /** Format nach dem Inhalt, nie nach einer Angabe des Browsers. */
    public static function art(string $anfang): string {
        return match (true) {
            str_starts_with($anfang, "\x1A\x45\xDF\xA3") => 'webm',
            str_starts_with($anfang, 'OggS') => 'ogg',
            substr($anfang, 4, 4) === 'ftyp' => 'mp4',
            str_starts_with($anfang, 'RIFF') && substr($anfang, 8, 4) === 'WAVE' => 'wav',
            default => '',
        };
    }

    /** Aufnahme beenden und an die Spracherkennung geben. $laenge = was der Browser geschickt hat; null = nehmen, was da ist (abgerissene Aufnahme). */
    public static function beenden(string $id, int $nr, ?int $laenge): void {
        $a = self::eine($id, $nr);
        if (in_array($a['stand'], ['wartet', 'fertig', 'leer'], true)) return;                 // zweites Mal: nichts
        if (!in_array($a['stand'], ['laeuft', 'fehler'], true)) throw new \InvalidArgumentException('Diese Aufnahme gibt es nicht mehr.');
        clearstatcache();
        $da = (int)@filesize(self::datei($a));
        if ($laenge === 0 && $da === 0 && $a['stand'] === 'laeuft') { self::verwerfen($id, $nr); return; }
        if ($laenge !== null && $da !== $laenge) throw new Unvollstaendig($da);
        if ($da < 1) {
            Speicher::pdo()->prepare("UPDATE aufnahmen SET stand = 'fehler', fehler = ? WHERE id = ?")->execute([self::VERLOREN, $a['id']]);
            throw new \InvalidArgumentException(self::VERLOREN);
        }
        Speicher::pdo()->prepare("UPDATE aufnahmen SET stand = 'wartet', fehler = '', versuche = 0, zeit = 0 WHERE id = ? AND stand IN ('laeuft', 'fehler')")->execute([$a['id']]);
    }

    public static function verwerfen(string $id, int $nr): void {
        $a = self::eine($id, $nr);
        Speicher::pdo()->prepare("UPDATE aufnahmen SET stand = 'verworfen', fehler = '' WHERE id = ? AND stand IN ('laeuft', 'wartet', 'fehler')")->execute([$a['id']]);
        if (!in_array(self::eine($id, $nr)['stand'], ['fertig', 'leer'], true)) self::tonWeg($a);
    }

    /** Ton, der länger liegt als erlaubt, löschen; die Aufnahme bleibt als Fehler sichtbar. */
    public static function altesWeg(int $jetzt): void {
        $q = Speicher::pdo()->prepare("SELECT * FROM aufnahmen WHERE stand IN ('laeuft', 'wartet', 'fehler') AND beginn < CAST(? AS INTEGER) AND fehler != ?");
        $q->execute([$jetzt - self::TON_STUNDEN * 3600, self::VERLOREN]);
        foreach ($q->fetchAll() as $a) {
            Speicher::pdo()->prepare("UPDATE aufnahmen SET stand = 'fehler', fehler = ? WHERE id = ? AND stand != 'fertig'")->execute([self::VERLOREN, $a['id']]);
            self::tonWeg($a);
        }
        // Ohne Eintrag in der Datenbank gehört ein Ton zu nichts mehr
        $bekannt = array_flip(Speicher::pdo()->query("SELECT datei FROM aufnahmen WHERE stand IN ('laeuft', 'wartet', 'fehler')")->fetchAll(\PDO::FETCH_COLUMN));
        foreach (glob(self::ordner() . '/*.ton') ?: [] as $f) if (!isset($bekannt[basename($f, '.ton')]) && (int)@filemtime($f) < $jetzt - 600) @unlink($f);
    }

    /** Wird gerade aufgenommen oder erkannt? (Haken „busy“: kein Update mitten im Gespräch) */
    public static function beschaeftigt(?int $jetzt = null): bool {
        foreach (Speicher::pdo()->query("SELECT * FROM aufnahmen WHERE stand IN ('laeuft', 'wartet')")->fetchAll() as $a) if ($a['stand'] === 'wartet' ? is_file(self::datei($a)) : !self::still($a, $jetzt)) return true;
        return false;
    }
}
