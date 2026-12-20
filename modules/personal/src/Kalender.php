<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

/**
 * Ebenen „Team“ und „Lehrpraxis“ für den Praxiskalender der Basis (Praxis → Öffnungszeiten).
 * Das Modul legt eine Datei in seinen Ordner der Verbindung „arbeitsplatz“; die Basis liest sie nur. In die Datei kommt nur, was im Urlaubsplan
 * ohnehin jede Person sieht: Name, Zeitraum und „urlaub“ oder „abwesend“ – nie krank, Mutterschutz oder ein Grund. Praxisurlaub fehlt (steht im
 * Kalender schon als Schließung). Format in docs/MODUL-SCHNITTSTELLE.md.
 */
final class Kalender {
    public static string $ordner = '/var/spool/praxisherz/arbeitsplatz/personal';
    /** Zeitraum der Datei: so viele Tage zurück und voraus. */
    public const VOR = 62;
    public const NACH = 730;
    /** Dienste: so viele Tage zurück und voraus (der Dienstplan wird wochenweise veröffentlicht). */
    public const DIENST_VOR = 14;
    public const DIENST_NACH = 70;

    /** @return array{format:int,von:string,bis:string,personen:list<array>,team:list<array>,lehr:list<array>} */
    public static function daten(): array {
        $heute = Urlaub::heute();
        $von = Zeiten::plus($heute, -self::VOR);
        $bis = Zeiten::plus($heute, self::NACH);
        $st = Speicher::pdo()->prepare("SELECT a.art, a.von, a.bis, a.halb, m.id, m.vorname, m.nachname, m.login FROM abwesenheiten a JOIN mitarbeiter m ON m.id = a.mitarbeiter
            WHERE a.status = 'genehmigt' AND a.praxis = '' AND (m.austritt = '' OR m.austritt >= ?) AND a.von <= ? AND a.bis >= ? ORDER BY m.nachname, m.vorname, m.id, a.von");
        $st->execute([$heute, $bis, $von]);
        // Je Person und Tag eine Angabe; Urlaub geht vor (krank im Urlaub bleibt für andere „Urlaub“), ganztags vor halbtags.
        $personen = [];
        foreach ($st->fetchAll() as $a) {
            $id = (int)$a['id'];
            $personen[$id] ??= ['name' => trim($a['vorname'] . ' ' . $a['nachname']), 'login' => (string)$a['login'], 'tage' => []];
            $art = $a['art'] === 'urlaub' ? 'urlaub' : 'abwesend';
            $halb = in_array($a['halb'], ['vm', 'nm'], true) ? (string)$a['halb'] : '';
            for ($d = max((string)$a['von'], $von), $i = 0; $d <= min((string)$a['bis'], $bis) && $i <= self::VOR + self::NACH; $d = Zeiten::plus($d, 1), $i++) {
                $alt = $personen[$id]['tage'][$d] ?? null;
                if ($alt === null || ($alt[0] !== 'urlaub' && $art === 'urlaub') || ($alt[0] === $art && $alt[1] !== '' && $halb === '')) $personen[$id]['tage'][$d] = [$art, $halb];
            }
        }
        $team = [];
        foreach ($personen as $p) {
            ksort($p['tage']);
            $lauf = null;
            foreach ($p['tage'] as $d => [$art, $halb]) {
                if ($lauf !== null && $lauf['art'] === $art && $lauf['halb'] === $halb && Zeiten::plus($lauf['bis'], 1) === $d) { $lauf['bis'] = $d; continue; }
                if ($lauf !== null) $team[] = $lauf;
                $lauf = ['name' => $p['name'], 'login' => $p['login'], 'art' => $art, 'halb' => $halb, 'von' => $d, 'bis' => $d];
            }
            if ($lauf !== null) $team[] = $lauf;
        }
        $lehr = [];
        foreach (Lehrpraxis::imPlan($von, $bis) as $p) {
            foreach ($p['zeiten'] as [$a, $b]) $lehr[] = ['name' => $p['name'], 'art' => Lehrpraxis::ARTEN[$p['art']] ?? 'Lehrpraxis', 'von' => max($a, $von), 'bis' => min($b, $bis)];
        }
        // Veröffentlichte Dienste (nie Entwürfe): je Block zwischen den Pausen eine Zeile mit Arbeitsplatz, dazu die Mindestbesetzung.
        $dvon = Zeiten::plus($heute, -self::DIENST_VOR); $dbis = Zeiten::plus($heute, self::DIENST_NACH);
        $st = Speicher::pdo()->prepare('SELECT d.*, m.vorname, m.nachname, m.login, m.art AS mart FROM dienste d JOIN mitarbeiter m ON m.id = d.mitarbeiter
            WHERE d.datum >= ? AND d.datum <= ? ORDER BY d.datum, m.nachname, m.vorname, m.id, d.von');
        $st->execute([$dvon, $dbis]);
        $plaetze = Dienst::plaetze();
        $offen = []; $dienste = [];
        foreach ($st->fetchAll() as $z) {
            $mo = Zeiten::montag((string)$z['datum']);
            $offen[$mo] ??= Dienst::veroeffentlicht($mo) !== null;
            if (!$offen[$mo]) continue;
            foreach (Dienst::bloecke($z) as $b) {
                $dienste[] = ['name' => trim($z['vorname'] . ' ' . $z['nachname']), 'login' => (string)$z['login'], 'art' => (string)$z['mart'], 'tag' => (string)$z['datum'],
                    'von' => (int)$b['von'], 'bis' => (int)$b['bis'], 'platz' => (string)($plaetze[(int)$b['platz']] ?? '')];
            }
        }
        $mindest = [];
        foreach (Urlaub::mindest() as $art => $n) $mindest[] = ['art' => (string)$art, 'name' => (string)$art === '' ? 'Personen' : Personal::ARTEN[$art], 'zahl' => $n];
        // Alle aktiven Personen (auch ohne Abwesenheit): der Monat des Kalenders zeigt je Person eine Zeile.
        $alle = [];
        foreach (Personal::liste(true, $heute) as $m) $alle[] = ['name' => trim($m['vorname'] . ' ' . $m['nachname']), 'login' => (string)$m['login']];
        return ['format' => 1, 'von' => $von, 'bis' => $bis, 'personen' => $alle, 'team' => $team, 'lehr' => $lehr, 'dienste' => $dienste, 'mindest' => $mindest];
    }

    /** Datei schreiben, wenn sich etwas geändert hat. Ohne den Ordner (ältere Basis, Verbindung noch nicht verteilt) geschieht nichts. Wirft nie. */
    public static function melden(): void {
        try {
            if (!@is_dir(self::$ordner)) return;
            $neu = json_encode(self::daten(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $datei = self::$ordner . '/kalender.json';
            if ((string)@file_get_contents($datei) === $neu) return;
            $tmp = $datei . '.neu';
            if (@file_put_contents($tmp, $neu) === false) return;
            @chmod($tmp, 0660);
            @rename($tmp, $datei);
        } catch (\Throwable) { /* der Kalender zeigt dann den letzten Stand */ }
    }
}
