<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Hinweis an die Basis: Zwei Wochen nach dem Quartalsende fehlt die Statistik des Quartals. Leise, nur für die, die einlesen dürfen. Admins sehen auch, wenn für das laufende Quartal geprüfte Abrechnungsregeln fehlen. */
final class Hinweise {
    private const TAGE = 14;
    /** Woraus sich die Zahl am Knopf „DMP“ zusammensetzt, ohne Programm. @param array{letzte:int, nachreichen:int, fehler:int, bald:int} $n */
    private static function dmp(array $n): string {
        $t = []; if ($n['letzte'] > 0) $t[] = Zahl::tausend($n['letzte']) . ' mit letzter Gelegenheit'; if ($n['nachreichen'] > 0) $t[] = Zahl::tausend($n['nachreichen']) . ' nachreichen, sonst nicht bezahlt'; if ($n['bald'] > 0) $t[] = Zahl::tausend($n['bald']) . ' bald einladen'; if ($n['fehler'] > 0) $t[] = Zahl::tausend($n['fehler']) . ' Fehler beim Versand';
        return ucfirst(implode(', ', $t)) . '.';
    }
    /** @return list<array<string,mixed>> */
    private static function warnung(): array {
        if (!Pruefstatistik::bestand() || ($q = Warnung::neuestes()) === null || ($w = Warnung::stand($q)) === null || $w['stufe'] === '') return [];
        return [['titel' => 'Vergleich mit der Fachgruppe', 'text' => Quartal::name($q) . ($w['art'] === 'geschaetzt' ? ' (geschätzt)' : '') . '. ' . Warnung::satz($w), 'marke' => '', 'stufe' => $w['stufe'] === 'rot' ? 'err' : 'warn', 'zahl' => $w['rot'] ?: $w['gelb']]];
    }
    /** So lange (Sekunden) gilt eine gerechnete Antwort höchstens; jede Änderung an den Daten des Moduls verwirft sie sofort. */
    private const GILT = 300;
    /** liste() für die Abfrage jeder offenen Seite: nur neu gerechnet, wenn sich etwas geändert hat. Im Arbeitsspeicher liegen nur fertige Sätze und Zahlen, nie ein Patient. @return list<array<string,mixed>> */
    public static function gemerkt(array $r, string $base, array $s, array $zustaendig): array {
        $o = \PraxisherzModul::fluechtig(Speicher::$data); if ($o === Speicher::$data) return self::liste($r, $base, $s, $zustaendig);
        clearstatcache(); $l = [];
        foreach ([...(glob(Speicher::$data . '/*.db*') ?: []), ...(glob(Speicher::$data . '/*/*.db*') ?: [])] as $f) if (!str_ends_with($f, '-shm')) $l[] = [$f, @filemtime($f), @filesize($f), @fileinode($f)];
        $p = hash('sha256', (string)json_encode([$r, $base, array_intersect_key($s, ['an' => 1, 'da' => 1, 'alt' => 1, 'hinweise' => 1]), $zustaendig, Quartal::heute(), Auslassen::pruefwert(), @filemtime(__FILE__), $l])); $f = $o . '/hinweise-' . substr(hash('sha256', (string)json_encode([$r, $zustaendig])), 0, 16);
        $d = @is_file($f) && !is_link($f) ? json_decode((string)@file_get_contents($f), true) : null;
        if (is_array($d) && ($d['p'] ?? '') === $p && is_array($d['l'] ?? null) && abs(time() - (int)($d['z'] ?? 0)) < self::GILT) return $d['l'];
        $aus = self::liste($r, $base, $s, $zustaendig); $neu = $f . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($neu, (string)json_encode(['p' => $p, 'z' => time(), 'l' => $aus])) === false || !@chmod($neu, 0600) || !@rename($neu, $f)) @unlink($neu);
        return $aus;
    }
    /** @return list<array<string,mixed>> */
    public static function liste(array $r, string $base, array $s = ['an' => false], array $zustaendig = []): array {
        $aus = [];
        // Zahlen aus der T2med-Sicherung: sagen, wenn nichts mehr kommt
        if ($s['an'] && ($r['einlesen'] || $r['admin'])) {
            $f = Einst::lesen('sicherung.fehler'); $l = Sicherung::letzte();
            $text = match (true) { $f !== null => SicherungAnsicht::GRUND[$f['grund']][0] . '.', !$s['da'] => 'Der gewählte T2med-Server fehlt.', SicherungAnsicht::zuAlt() => 'Seit dem ' . Quartal::tag(Sicherung::tag($l['stand'])) . ' kam nichts Neues aus der Sicherung.', $s['alt'] && $r['admin'] => 'Der Agent auf dem T2med-Server ist älter. Bitte aktualisieren.', default => '' };
            if ($text !== '') $aus[] = ['titel' => 'Zahlen aus T2med', 'text' => $text, 'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/sicherung'];
        }
        // Hinweise je Patient: nur eine Zahl, nie wer oder was
        if (($r['patienten'] ?? false) && ($s['hinweise'] ?? '') !== '' && ($p = Patienten::stand()) !== null) {
            // Zuerst, was falsch über die KV liefe: das ganze Quartal, nicht nur der letzte Tag, und nach dem Quartalswechsel auch das vorige, bis seine Abrechnung als abgeschickt vermerkt ist
            foreach ($w = Patienten::wahl() as $q) if (($n = PatientenAnsicht::warnungen(aw_modul(), $q)) > 0) $aus[] = ['titel' => 'HZV-Vertretung vergessen?', 'text' => ($n === 1 ? 'Ein Patient ist' : $n . ' Patienten sind') . ' bei einer anderen Praxis in der HZV, abgerechnet ist über die KV' . (count($w) > 1 ? ' (' . Quartal::name($q) . ')' : '') . '.', 'marke' => '', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/patienten?q=' . $q . '&b=quartal'];
            if (($n = PatientenAnsicht::offen(aw_modul())) > 0) $aus[] = ['titel' => 'Patienten prüfen', 'text' => $n === 1 ? 'Bei einem Patienten vom letzten Tag gibt es eine Frage zur Abrechnung.' : 'Bei ' . $n . ' Patienten vom letzten Tag gibt es Fragen zur Abrechnung.', 'marke' => '', 'stufe' => '', 'zahl' => $n, 'link' => $base . '/'];
            if ($r['admin'] && Patienten::tage($p) >= Patienten::ALT) $aus[] = ['titel' => 'Hinweise je Patient', 'text' => 'Seit ' . Patienten::tage($p) . ' Tagen kam nichts Neues aus der Sicherung. Nach ' . Patienten::TAGE . ' Tagen werden sie gelöscht.', 'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/'];
            if ($r['admin'] && (Einst::lesen('hinweise.fehler')['grund'] ?? '') === 'wenig') $aus[] = ['titel' => 'Hinweise je Patient', 'text' => 'In der neuen Sicherung stehen deutlich weniger Patienten. Bitte ansehen.', 'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/'];
        }
        if ((($r['dmp'] ?? false) || ($r['patienten'] ?? false)) && (($s['hinweise'] ?? '') !== '' && Patienten::stand() !== null || DatenstelleStand::da()) && !in_array('dmp-ohne-termin', $zustaendig, true) && ($n = Ansicht::dmpZahl()) > 0) $aus[] = ['titel' => 'DMP', 'text' => self::dmp(Ansicht::dmpTeile()), 'marke' => '', 'stufe' => '', 'zahl' => $n, 'link' => $base . '/dmp'];
        // Aus der Richtigstellungsmitteilung: nur wie viele Patienten, nie wer oder welche Ziffer
        if (($r['patienten'] ?? false) && !in_array('nachmelden', $zustaendig, true) && ($n = Nachmelden::offen()) > 0) $aus[] = ['titel' => 'Nachmelden und prüfen', 'text' => 'Bei ' . ($n === 1 ? 'einem Patienten' : Zahl::tausend($n) . ' Patienten') . ' hat die KV oder die HZV Leistungen nicht bezahlt, die Sie prüfen oder nachmelden können.', 'marke' => '', 'stufe' => '', 'zahl' => $n, 'link' => $base . '/patienten/nachmelden'];
        // Ohne geprüfte Regeln für das laufende Quartal wären Zuschläge veraltet: rechtzeitig sagen
        if (($r['admin'] ?? false) && Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1') > 0 && Regelstand::kv(Quartal::laufend())?->alt)
            $aus[] = ['titel' => 'Abrechnungsregeln', 'text' => 'Die Regeln für das ' . Quartal::name(Quartal::laufend()) . ' sind noch nicht geprüft. Bitte das Modul Auswertung aktualisieren, sobald es eine neue Version gibt.', 'marke' => '', 'stufe' => '', 'zahl' => 0, 'link' => $base . '/einstellungen#betraege'];
        // Vergleich mit der Fachgruppe: nur mit eigener Statistik der Prüfungsstelle, ohne Beträge
        if ($r['ansehen'] ?? false) foreach (self::warnung() as $h) $aus[] = $h + ['link' => $base . '/ziffern?' . http_build_query(['q' => Warnung::neuestes(), 'ansicht' => 'vergleich'])];
        if (!$r['einlesen'] || Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1') === 0) return $aus;      // wer das Modul noch nicht benutzt, wird nicht erinnert
        $q = Quartal::abgeschlossen();
        if (Quartal::heute() < (new \DateTimeImmutable(Quartal::beginn(Quartal::laufend())))->modify('+' . self::TAGE . ' days')->format('Y-m-d')) return $aus;
        if (Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE aktiv = 1 AND quartal = ? AND voll = 1', [$q]) > 0) return $aus;
        return [...$aus, ['titel' => 'Quartalsstatistik', 'text' => 'Die Zahlen für ' . Quartal::name($q) . ' fehlen noch.', 'marke' => '', 'stufe' => '', 'zahl' => 0, 'link' => $base . '/einlesen?q=' . $q]];
    }
}
