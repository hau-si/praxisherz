<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

/**
 * Für das Modul Kalender: an welchen Tagen die Praxis unterbesetzt ist und welche Anmeldenamen wann fehlen. Der Kalender lässt dann je nach
 * Einstellung Zeiten weg, vergibt nichts bei fehlenden Personen und kann anbieten, deren Termine abzusagen.
 * In die Datei kommen nur Anmeldename, Tag und „ganz|vm|nm“ – nie Art oder Grund der Abwesenheit, kein Name, keine Zahl. Praxisurlaub fehlt
 * (der Kalender kennt ihn aus Praxis → Öffnungszeiten). Anders als im Urlaubsplan zählt nur Genehmigtes: Ein offener Antrag nimmt noch keine Termine weg.
 * Format in docs/MODUL-SCHNITTSTELLE.md, Beispiel in tests/besetzung-beispiel.json.
 */
final class Besetzungsplan {
    /** Austauschordner mit dem Modul Kalender (Tests und Vorschau setzen einen eigenen). Es gibt ihn erst, wenn beide Module ihn anmelden. */
    public static string $ordner = '/var/spool/praxisherz/austausch/kalender_personal';
    /** Letzter gemeldeter Tag: heute + 92, so weit rechnet auch der Kalender voraus. */
    public const TAGE = 92;
    /** Spätestens nach so vielen Sekunden rechnet eine geöffnete Seite nach, auch ohne Änderung (falls ein Melden abgebrochen ist). */
    public const NACHRECHNEN = 600;
    /** Fehlt der heutige Stand und scheitert das Schreiben (Datenträger voll, Rechte): so lange nicht bei jeder Seite neu versuchen. */
    public const ERNEUT = 60;

    /** Gibt es den Kalender als Gegenüber? */
    public static function da(): bool { return @is_dir(self::$ordner); }

    /** Tage, an denen durch genehmigte Abwesenheiten weniger Personen da sind als die Mindestbesetzung verlangt; auch für den Praxiskalender. @return list<array{tag:string,text:string}> */
    public static function knappeTage(string $von, string $bis): array {
        if (!($mindest = Urlaub::mindest())) return [];
        $team = Personal::liste(true, $von);
        $belegung = Urlaub::belegung($von, $bis, ['genehmigt']);
        $pt = Urlaub::praxistage();
        $out = [];
        for ($d = $von; $d <= $bis; $d = Zeiten::plus($d, 1)) {
            if (isset($pt['feiertag'][$d]) || isset($pt['zu'][$d])) continue;
            $b = Urlaub::besetzung($team, $d, $belegung);
            // Nur wenn auch jemand fehlt: Wer freitags nach Vertrag immer zu dritt ist, hat seine Terminzeiten schon darauf eingestellt; soll 0 = Tag, an dem ohnehin niemand arbeitet (Wochenende)
            if ($b['soll'] > 0 && $b['weg'] !== [] && ($k = Urlaub::knapp($b, $mindest))) $out[] = ['tag' => $d, 'text' => Urlaub::knappText($k)];
        }
        return $out;
    }

    /** @return array{format:int, von:string, bis:string, mindest:bool, knapp:list<string>, weg:object} */
    public static function daten(): array {
        $von = Urlaub::heute();
        $bis = Zeiten::plus($von, self::TAGE);
        $mindest = Urlaub::mindest();
        $knapp = array_column(self::knappeTage($von, $bis), 'tag');
        $st = Speicher::pdo()->prepare("SELECT a.von, a.bis, a.halb, m.login FROM abwesenheiten a JOIN mitarbeiter m ON m.id = a.mitarbeiter
            WHERE a.status = 'genehmigt' AND a.praxis = '' AND a.von <= ? AND a.bis >= ? AND m.login <> '' AND (m.austritt = '' OR m.austritt >= ?) ORDER BY m.login, a.von, a.id");
        $st->execute([$bis, $von, $von]);
        $weg = [];
        foreach ($st->fetchAll() as $a) {
            $halb = in_array($a['halb'], ['vm', 'nm'], true) ? (string)$a['halb'] : 'ganz';
            for ($d = max((string)$a['von'], $von); $d <= min((string)$a['bis'], $bis); $d = Zeiten::plus($d, 1)) {
                $alt = $weg[$a['login']][$d] ?? $halb;
                $weg[$a['login']][$d] = $alt === $halb ? $halb : 'ganz';   // ganzer Tag geht vor; vormittags und nachmittags zusammen sind der ganze Tag
            }
        }
        foreach ($weg as &$tage) ksort($tage);
        unset($tage);
        return ['format' => 1, 'von' => $von, 'bis' => $bis, 'mindest' => $mindest !== [], 'knapp' => $knapp, 'weg' => (object)$weg];
    }

    /** daten() aus einem einzigen, neuen Stand der Datenbank: nichts, was dieser Aufruf vorher gemerkt hat (Verträge, Schließtage, Mindestbesetzung). */
    private static function frisch(): array {
        Urlaub::vergessen();
        $p = Speicher::pdo();
        if ($p->inTransaction()) return self::daten();
        $p->beginTransaction();
        try { return self::daten(); } finally { $p->rollBack(); }
    }

    private static function sperrdatei(): string { return Speicher::$data . '/besetzung.lock'; }

    /** Datei schreiben, wenn sich etwas geändert hat. Ohne Kalender (kein Ordner) geschieht nichts. Wirft nie. */
    public static function melden(): void {
        // Mitten in einer gesperrten Änderung: erst nach dem Speichern, sonst stünde Ungültiges im Austausch
        if (Speicher::nachher('besetzung', self::melden(...)) || !self::da()) return;
        $sperre = null;
        try {
            // Zwei Anfragen zugleich: der Reihe nach, damit die letzte auch den neuesten Stand schreibt
            $sperre = @fopen(self::sperrdatei(), 'c');
            if ($sperre) flock($sperre, LOCK_EX);
            @touch(self::sperrdatei(), Zeiten::jetzt());   // zuletzt gerechnet, für nachziehen()
            $neu = json_encode(self::frisch(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $datei = self::$ordner . '/besetzung.json';
            if ((string)@file_get_contents($datei) === $neu) return;
            $tmp = $datei . '.neu';
            if (@file_put_contents($tmp, $neu) === false) return;
            @chmod($tmp, 0660);
            @rename($tmp, $datei);
        } catch (\Throwable) { /* der Kalender rechnet dann mit dem letzten Stand */
        } finally { if ($sperre) fclose($sperre); }
    }

    /**
     * Beim Öffnen einer Seite: melden, wenn für heute noch nichts gemeldet ist (Kalender gerade erst eingerichtet oder neuer Tag vor dem Nachtlauf),
     * und alle zehn Minuten nachrechnen. Bricht eine Anfrage zwischen Speichern und Melden ab, weiß der Kalender sonst bis zum nächsten Tag nicht, dass jemand fehlt.
     */
    public static function nachziehen(): void {
        if (!self::da()) return;
        $heute = str_contains((string)@file_get_contents(self::$ordner . '/besetzung.json', false, null, 0, 80), '"von":"' . Urlaub::heute() . '"');
        clearstatcache(true, self::sperrdatei());
        if (abs(Zeiten::jetzt() - (int)@filemtime(self::sperrdatei())) >= ($heute ? self::NACHRECHNEN : self::ERNEUT)) self::melden();
    }

    /** Das Modul wird entfernt: Der letzte Stand gälte sonst noch tagelang weiter. */
    public static function entfernen(): void { @unlink(self::$ordner . '/besetzung.json'); }
}
