<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Hinweis an die Basis: Zwei Wochen nach dem Quartalsende fehlt die Statistik des Quartals. Leise, nur für die, die einlesen dürfen. Admins sehen auch, wenn für das laufende Quartal geprüfte Abrechnungsregeln fehlen. */
final class Hinweise {
    private const TAGE = 14;
    /** @return list<array<string,mixed>> */
    private static function warnung(): array {
        if (!Pruefstatistik::bestand() || ($q = Warnung::neuestes()) === null || ($w = Warnung::stand($q)) === null || $w['stufe'] === '') return [];
        return [['titel' => 'Vergleich mit der Fachgruppe', 'text' => Quartal::name($q) . ($w['art'] === 'geschaetzt' ? ' (geschätzt)' : '') . '. ' . Warnung::satz($w), 'marke' => '', 'stufe' => $w['stufe'] === 'rot' ? 'err' : 'warn', 'zahl' => $w['rot'] ?: $w['gelb']]];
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
            if (($n = PatientenAnsicht::offen(aw_modul())) > 0) $aus[] = ['titel' => 'Patienten prüfen', 'text' => $n === 1 ? 'Bei einem Patienten vom letzten Tag gibt es eine Frage zur Abrechnung.' : 'Bei ' . $n . ' Patienten vom letzten Tag gibt es Fragen zur Abrechnung.', 'marke' => '', 'stufe' => '', 'zahl' => $n, 'link' => $base . '/'];
            if (!in_array('dmp-ohne-termin', $zustaendig, true) && ($n = DmpListe::zahl()) > 0) $aus[] = ['titel' => 'DMP: einladen oder anrufen', 'text' => ($n === 1 ? 'Ein Patient ist' : Zahl::tausend($n) . ' Patienten sind') . ' in diesem Quartal noch dran.', 'marke' => '', 'stufe' => '', 'zahl' => $n, 'link' => $base . '/patienten/listen?l=ohne-termin'];
            if ($r['admin'] && Patienten::tage($p) >= Patienten::ALT) $aus[] = ['titel' => 'Hinweise je Patient', 'text' => 'Seit ' . Patienten::tage($p) . ' Tagen kam nichts Neues aus der Sicherung. Nach ' . Patienten::TAGE . ' Tagen werden sie gelöscht.', 'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/'];
            if ($r['admin'] && (Einst::lesen('hinweise.fehler')['grund'] ?? '') === 'wenig') $aus[] = ['titel' => 'Hinweise je Patient', 'text' => 'In der neuen Sicherung stehen deutlich weniger Patienten. Bitte ansehen.', 'marke' => '', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/'];
        }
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
