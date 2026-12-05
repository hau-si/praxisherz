<?php
declare(strict_types=1);
namespace KienzlePersonal;

use InvalidArgumentException;

/**
 * Tarif (Vorgabe: Gehalts- und Manteltarifvertrag für Medizinische Fachangestellte) und alles, was daraus gerechnet wird:
 * Berufsjahr und Stufe, Monatsgehalt, Stundenlohn, Sonderzahlung, Kosten für die Praxis.
 * Die Tabellen liegen als Fassungen mit „gültig ab“ in der Datenbank und sind unter Einstellungen änderbar.
 */
final class Tarif {
    public const GRUPPEN = 6;
    public const ROEMISCH = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
    /**
     * Mitgelieferte Fassung (Beträge in Cent, Vollzeit). Gehaltstabelle und Ausbildungsvergütung: Gehaltstarifvertrag MFA, gültig ab 01.01.2026.
     * teiler: je Stunde 1/167 des Vollzeitgehalts; sonder: Sonderzahlung in Prozent eines Monatsgehalts im ersten Jahr der
     * Betriebszugehörigkeit und danach, fällig am 1. Dezember, nur nach mindestens sechs vollen Monaten (Manteltarifvertrag ab 01.01.2025).
     * Nicht am Vertragstext geprüft; vor der Nutzung mit dem Tarifvertrag der eigenen Ärztekammer vergleichen.
     */
    public const FASSUNGEN = ['2026-01-01' => [
        'name' => 'Tarifvertrag MFA', 'wochenstunden' => 38.5, 'teiler' => 167, 'stufen' => [1, 5, 9, 13, 17, 21, 25, 29, 33],
        'tabelle' => [
            '1' => [293959, 299256, 304553, 309849, 323588, 328884, 334181, 339476, 344773],
            '2' => [311597, 317211, 322826, 328440, 343003, 348617, 354232, 359845, 365459],
            '3' => [329234, 335167, 341099, 347031, 362419, 368350, 374283, 380213, 386146],
            '4' => [346872, 353122, 359373, 365622, 381834, 388083, 394334, 400582, 406832],
            '5' => [376268, 383048, 389828, 396607, 414193, 420972, 427752, 434529, 441309],
            '6' => [417422, 424944, 432465, 439986, 459495, 467015, 474537, 482056, 489578],
        ],
        'azubi' => [105000, 115000, 125000], 'sonder' => ['erstes' => 50, 'danach' => 70, 'monate' => 6], 'urlaub' => 29, 'urlaub55' => 31,
    ]];
    /** Einstellungen des Rechners mit Vorgabe: Feiertage auf Werktagen im Jahr, Arbeitgeberanteile pauschal in Prozent (sonst / Minijob). */
    public const VORGABEN = ['feiertage' => '10', 'ag_prozent' => '22', 'ag_minijob' => '31'];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    public static function einstellung(string $name): string { return Speicher::einstellung($name, self::VORGABEN[$name]); }

    public static function einstellungenSpeichern(array $d): void {
        $w = ['feiertage' => (string)(int)Personal::zahl($d['feiertage'] ?? '', 'Feiertage im Jahr', 0, 20), 'ag_prozent' => Personal::komma(Personal::zahl($d['ag_prozent'] ?? '', 'Arbeitgeberanteile', 0, 60)),
            'ag_minijob' => Personal::komma(Personal::zahl($d['ag_minijob'] ?? '', 'Arbeitgeberanteile Minijob', 0, 60))];
        foreach ($w as $k => $v) Speicher::einstellen($k, $v);
    }

    // ---- Fassungen -------------------------------------------------------------------------------------------------------

    /** @return list<array> alle Fassungen, jüngste zuerst: id, ab und die geprüften Daten */
    public static function fassungen(): array {
        $out = [];
        foreach (self::pdo()->query('SELECT id, ab, daten FROM tarife ORDER BY ab DESC')->fetchAll() as $z) {
            $d = json_decode((string)$z['daten'], true);
            if (is_array($d)) $out[] = ['id' => (int)$z['id'], 'ab' => (string)$z['ab']] + $d;
        }
        return $out;
    }

    /** Die am Stichtag gültige Fassung (gibt es keine so alte, die älteste). */
    public static function gueltig(?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $alle = self::fassungen();
        if (!$alle) throw new \RuntimeException('Es ist kein Tarif hinterlegt.');
        foreach ($alle as $f) if ($f['ab'] <= $tag) return $f;
        return $alle[count($alle) - 1];
    }

    /** Prüft eine Fassung aus dem Formular (Beträge als Text „2.939,59“) und liefert die Daten zum Speichern. */
    public static function pruefen(array $d): array {
        $stufen = array_map('intval', array_values(array_filter(array_map('trim', explode(',', is_string($d['stufen'] ?? null) ? $d['stufen'] : '')), fn($s) => $s !== '')));
        if (!$stufen || $stufen[0] !== 1 || count($stufen) > 15) throw new InvalidArgumentException('Stufen: bitte die ersten Berufsjahre der Stufen mit Komma getrennt eintragen, beginnend mit 1 (z. B. 1, 5, 9).');
        for ($i = 1; $i < count($stufen); $i++) if ($stufen[$i] <= $stufen[$i - 1] || $stufen[$i] > 60) throw new InvalidArgumentException('Stufen: die Berufsjahre müssen aufsteigen.');
        $tab = [];
        for ($g = 1; $g <= self::GRUPPEN; $g++) {
            $zeile = [];
            foreach ($stufen as $i => $_) {
                $c = Personal::cent($d['t'][$g][$i] ?? '', 'Gehalt Gruppe ' . self::ROEMISCH[$g], 2000000);
                if ($c <= 0) throw new InvalidArgumentException('In der Tabelle fehlt ein Betrag (Gruppe ' . self::ROEMISCH[$g] . ', Stufe ' . ($i + 1) . ').');
                $zeile[] = $c;
            }
            $tab[(string)$g] = $zeile;
        }
        $azubi = [];
        for ($j = 0; $j < 3; $j++) $azubi[] = Personal::cent($d['azubi'][$j] ?? '', 'Ausbildungsvergütung', 500000);
        return ['name' => Personal::zeile($d['name'] ?? '', 'Name des Tarifs', 60), 'wochenstunden' => Personal::zahl($d['wochenstunden'] ?? '', 'Wochenstunden Vollzeit', 20, 48),
            'teiler' => (int)Personal::zahl($d['teiler'] ?? '', 'Stunden je Monat (Teiler)', 80, 220), 'stufen' => $stufen, 'tabelle' => $tab, 'azubi' => $azubi,
            'sonder' => ['erstes' => (int)Personal::zahl($d['sonder_erstes'] ?? '', 'Sonderzahlung im ersten Jahr', 0, 200), 'danach' => (int)Personal::zahl($d['sonder_danach'] ?? '', 'Sonderzahlung danach', 0, 200),
                'monate' => (int)Personal::zahl($d['sonder_monate'] ?? '', 'Wartezeit in Monaten', 0, 12)],
            'urlaub' => (int)Personal::zahl($d['urlaub'] ?? '', 'Urlaubstage', 20, 45), 'urlaub55' => (int)Personal::zahl($d['urlaub55'] ?? '', 'Urlaubstage ab 55', 20, 45)];
    }

    /** Speichert eine Fassung zum Datum (eine schon vorhandene mit gleichem Datum wird ersetzt). */
    public static function speichern(mixed $ab, array $d): void {
        $ab = Personal::datum($ab, 'Gültig ab', false);
        self::pdo()->prepare('INSERT INTO tarife (ab, daten, zeit) VALUES (?, ?, ?) ON CONFLICT(ab) DO UPDATE SET daten = excluded.daten, zeit = excluded.zeit')
            ->execute([$ab, json_encode(self::pruefen($d), JSON_UNESCAPED_UNICODE), time()]);
    }

    public static function loeschen(int $id): void {
        if ((int)self::pdo()->query('SELECT COUNT(*) FROM tarife')->fetchColumn() <= 1) throw new InvalidArgumentException('Die letzte Fassung lässt sich nicht löschen.');
        self::pdo()->prepare('DELETE FROM tarife WHERE id = ?')->execute([$id]);
    }

    // ---- Berufsjahr und Stufe --------------------------------------------------------------------------------------------

    /** Volle Jahre zwischen zwei Daten. */
    public static function jahre(string $von, string $bis): int {
        if ($von === '' || $bis < $von) return -1;
        return (int)(new \DateTimeImmutable($von))->diff(new \DateTimeImmutable($bis))->y;
    }

    /** Laufendes Berufsjahr am Stichtag (1 = erstes); 0, wenn der Beginn fehlt oder noch nicht erreicht ist. */
    public static function berufsjahr(string $ab, string $tag): int { return self::jahre($ab, $tag) + 1; }

    /** Index der Stufe zum Berufsjahr. */
    public static function stufe(array $t, int $berufsjahr): int {
        $i = 0;
        foreach ($t['stufen'] as $n => $ab) if ($berufsjahr >= $ab) $i = $n;
        return $i;
    }

    public static function stufeText(array $t, int $i): string {
        $ab = $t['stufen'][$i];
        return isset($t['stufen'][$i + 1]) ? $ab . '.–' . ($t['stufen'][$i + 1] - 1) . '. Berufsjahr' : 'ab ' . $ab . '. Berufsjahr';
    }

    /** Beginn der Berufsjahre, wenn jemand seit einem Datum in der Stufe ist (Index wie in „stufen“): das Datum minus die Berufsjahre vor dieser Stufe. */
    public static function beginnAusStufe(array $t, int $stufe, string $seit): string {
        if (!isset($t['stufen'][$stufe])) throw new \InvalidArgumentException('Diese Stufe gibt es nicht.');
        return self::plusJahre($seit, 1 - (int)$t['stufen'][$stufe]);
    }

    private static function plusJahre(string $datum, int $jahre): string { return Nachweise::plusMonate($datum, $jahre * 12); }

    /**
     * Gehalt nach dem Vertragsstand am Stichtag.
     * @return array{modus:string,gruppe:int,berufsjahr:int,stufe:int,stufe_text:string,voll_cent:int,tarif_cent:int,zulage_cent:int,monat_cent:int,stunden:float,anteil:float,stunde_cent:int,tarif:array}
     */
    public static function gehalt(array $m, array $v, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $t = self::gueltig($tag);
        $stunden = (float)$v['stunden'];
        $anteil = min(1.0, $stunden / (float)$t['wochenstunden']);
        $o = ['modus' => (string)$v['modus'], 'gruppe' => (int)$v['gruppe'], 'berufsjahr' => 0, 'stufe' => 0, 'stufe_text' => '', 'voll_cent' => 0, 'tarif_cent' => 0, 'zulage_cent' => (int)$v['zulage_cent'],
            'stunden' => $stunden, 'anteil' => $stunden / (float)$t['wochenstunden'], 'tarif' => $t];
        if ($o['modus'] === 'tarif') {
            $o['berufsjahr'] = max(1, self::berufsjahr((string)$m['berufsjahre_ab'], $tag));
            $o['stufe'] = self::stufe($t, $o['berufsjahr']);
            $o['stufe_text'] = self::stufeText($t, $o['stufe']);
            $o['voll_cent'] = (int)($t['tabelle'][(string)$o['gruppe']][$o['stufe']] ?? 0);
            $o['tarif_cent'] = (int)round($o['voll_cent'] * $stunden / (float)$t['wochenstunden']);
        } elseif ($o['modus'] === 'azubi') {
            $o['berufsjahr'] = min(3, max(1, self::jahre((string)$m['eintritt'], $tag) + 1));
            $o['stufe_text'] = $o['berufsjahr'] . '. Ausbildungsjahr';
            $o['voll_cent'] = (int)$t['azubi'][$o['berufsjahr'] - 1];
            $o['tarif_cent'] = (int)round($o['voll_cent'] * $anteil);
        } else {
            $o['tarif_cent'] = (int)$v['gehalt_cent'];
        }
        $o['monat_cent'] = $o['tarif_cent'] + $o['zulage_cent'];
        // Bezahlte Stunden im Monat: Teiler des Tarifs (167 bei 38,5 Wochenstunden), anteilig nach den vereinbarten Wochenstunden.
        $o['stunde_cent'] = (int)round($o['monat_cent'] / ($t['teiler'] * $stunden / (float)$t['wochenstunden']));
        return $o;
    }

    /** Nächste Stufe (Tarif) bzw. nächstes Ausbildungsjahr nach dem Stichtag: ['datum','titel','mehr_cent'] oder null. */
    public static function naechsteStufe(array $m, array $v, ?string $tag = null): ?array {
        $tag ??= date('Y-m-d');
        $jetzt = self::gehalt($m, $v, $tag);
        if ($v['modus'] === 'tarif' && $m['berufsjahre_ab'] !== '') {
            $t = $jetzt['tarif'];
            $n = $t['stufen'][$jetzt['stufe'] + 1] ?? null;
            if ($n === null) return null;
            $datum = self::plusJahre((string)$m['berufsjahre_ab'], $n - 1);
            $titel = 'Nächste Stufe: ' . self::stufeText($t, $jetzt['stufe'] + 1);
        } elseif ($v['modus'] === 'azubi' && $m['eintritt'] !== '' && $jetzt['berufsjahr'] < 3) {
            $datum = self::plusJahre((string)$m['eintritt'], $jetzt['berufsjahr']);
            $titel = ($jetzt['berufsjahr'] + 1) . '. Ausbildungsjahr beginnt';
        } else return null;
        if ($datum <= $tag) return null;
        return ['datum' => $datum, 'titel' => $titel, 'mehr_cent' => max(0, self::gehalt($m, $v, $datum)['monat_cent'] - $jetzt['monat_cent'])];
    }

    /**
     * Sonderzahlung („Weihnachtsgeld“) für ein Kalenderjahr nach dem Vertragsstand am 1. Dezember.
     * Tarif: Prozentsatz nach Betriebszugehörigkeit vom Durchschnitt der Monatsgehälter des Jahres, je Monat der Beschäftigung ein Zwölftel,
     * nur wenn das Arbeitsverhältnis am 1. Dezember besteht und die Wartezeit erfüllt ist. Elternzeit und andere Ruhenszeiten kennt der Rechner nicht.
     * @return array{cent:int,prozent:int,monate:int,basis_cent:int,grund:string}
     */
    public static function sonderzahlung(array $m, int $jahr): array {
        $stichtag = sprintf('%04d-12-01', $jahr);
        $leer = ['cent' => 0, 'prozent' => 0, 'monate' => 0, 'basis_cent' => 0, 'grund' => ''];
        $v = Personal::vertrag((int)$m['id'], $stichtag);
        if (!$v) return ['grund' => 'Am 1. Dezember gibt es keinen Vertragsstand.'] + $leer;
        if ($v['sonder'] === 'keine') return ['grund' => 'Laut Vertrag keine Sonderzahlung.'] + $leer;
        if (($m['eintritt'] !== '' && $m['eintritt'] > $stichtag) || ($m['austritt'] !== '' && $m['austritt'] < $stichtag)) return ['grund' => 'Am 1. Dezember nicht beschäftigt.'] + $leer;
        if ($v['sonder'] === 'betrag') return ['cent' => (int)$v['sonder_cent'], 'grund' => 'Fester Betrag laut Vertrag.'] + $leer;
        $t = self::gueltig($stichtag);
        $s = $t['sonder'];
        // Volle Kalendermonate der Beschäftigung bis zum Stichtag (Wartezeit) und Monate im Jahr (Zwölftel)
        $summe = 0;
        $monate = 0;
        for ($mo = 1; $mo <= 12; $mo++) {
            $erster = sprintf('%04d-%02d-01', $jahr, $mo);
            $letzter = date('Y-m-t', strtotime($erster . ' 12:00:00 UTC'));
            if (($m['eintritt'] !== '' && $m['eintritt'] > $erster) || ($m['austritt'] !== '' && $m['austritt'] < $letzter)) continue;
            $vm = Personal::vertrag((int)$m['id'], $erster);
            if (!$vm) continue;
            $summe += self::gehalt($m, $vm, $erster)['monat_cent'];
            $monate++;
        }
        if ($monate === 0) return ['grund' => 'In diesem Jahr kein voller Monat mit Vertragsstand.'] + $leer;
        if ($m['eintritt'] !== '' && Nachweise::plusMonate((string)$m['eintritt'], (int)$s['monate']) > $stichtag) return ['grund' => 'Wartezeit von ' . (int)$s['monate'] . ' Monaten am 1. Dezember noch nicht erfüllt.'] + $leer;
        $erstesJahr = $m['eintritt'] !== '' && self::plusJahre((string)$m['eintritt'], 1) > $stichtag;
        $prozent = (int)($erstesJahr ? $s['erstes'] : $s['danach']);
        $basis = (int)round($summe / $monate);
        return ['cent' => (int)round($basis * $prozent / 100 * $monate / 12), 'prozent' => $prozent, 'monate' => $monate, 'basis_cent' => $basis,
            'grund' => $prozent . ' % von ' . Personal::euro($basis) . ($monate < 12 ? ', ' . $monate . ' von 12 Monaten' : '') . ($erstesJahr ? ' (erstes Jahr in der Praxis)' : '')];
    }

    /**
     * Rechner zum Vertragsstand: Stundenlöhne und Kosten für die Praxis.
     * stunde = Gehalt je bezahlter Stunde; ohne_urlaub = je Arbeitsstunde ohne Urlaub; anwesend = je anwesender Stunde ohne Urlaub und Feiertage,
     * mit Sonderzahlung; kosten = wie anwesend, zusätzlich mit den pauschalen Arbeitgeberanteilen.
     */
    public static function rechner(array $m, array $v, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $l = self::gehalt($m, $v, $tag);
        $t = $l['tarif'];
        $jahr = (int)substr($tag, 0, 4);
        $sonder = self::sonderzahlung($m, $jahr);
        $stunden = (float)$v['stunden'];
        $tage = max(1, (int)$v['tage']);
        $bezahlt = $t['teiler'] * 12 * $stunden / (float)$t['wochenstunden'];          // bezahlte Stunden im Jahr
        $urlaubStd = Urlaub::jahresurlaub($m, $v, $jahr)['tage'] * $stunden / $tage;
        $feiertage = (int)self::einstellung('feiertage');
        $feiertagStd = $feiertage * $stunden / 5;                                        // Feiertage treffen Teilzeit anteilig
        $jahrCent = $l['monat_cent'] * 12;
        $ag = (float)str_replace(',', '.', self::einstellung((int)$v['minijob'] === 1 ? 'ag_minijob' : 'ag_prozent'));
        $anwesend = max(1.0, $bezahlt - $urlaubStd - $feiertagStd);
        $kostenJahr = (int)round(($jahrCent + $sonder['cent']) * (1 + $ag / 100));
        // Fiktiver Stundenlohn mit den eingetragenen Krankheitstagen der letzten zwölf Monate (nur Arbeitstage)
        $krankTage = isset($m['id']) ? Urlaub::krankTage($m, Zeiten::plus($tag, -364), $tag) : 0.0;
        $mitKrank = max(1.0, $anwesend - $krankTage * $stunden / $tage);
        return ['krank_tage' => $krankTage, 'krank_cent' => (int)round(($jahrCent + $sonder['cent']) / $mitKrank), 'krank_kosten_cent' => (int)round($kostenJahr / $mitKrank),
            'gehalt' => $l, 'sonder' => $sonder, 'jahr' => $jahr, 'feiertage' => $feiertage, 'ag_prozent' => $ag,
            'stunde_cent' => (int)round($jahrCent / $bezahlt), 'ohne_urlaub_cent' => (int)round($jahrCent / max(1.0, $bezahlt - $urlaubStd)),
            'anwesend_cent' => (int)round(($jahrCent + $sonder['cent']) / $anwesend), 'kosten_stunde_cent' => (int)round($kostenJahr / $anwesend),
            'jahr_cent' => $jahrCent + $sonder['cent'], 'kosten_monat_cent' => (int)round($l['monat_cent'] * (1 + $ag / 100)), 'kosten_jahr_cent' => $kostenJahr,
            'bezahlt_std' => $bezahlt, 'anwesend_std' => $anwesend];
    }
}
