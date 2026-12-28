<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Liste der DMP-Datenstelle („Reminder“, PDF): welche Dokumentationen erwartet werden, wem eine Ausschreibung droht, was eingegangen ist und was mangels Teilnahmeerklärung oder Erstdokumentation nicht zählt.
 * Auf der Liste stehen Name, Geburtsdatum, Versichertennummer und Kasse. Kasse und Versichertennummer verlassen diese Klasse nie; Name und Geburtsdatum nur, damit DatenstelleStand den Patienten im Verzeichnis findet. Gespeichert wird hier nichts.
 * Strenge Selbstprüfung: Je Abschnitt müssen die gelesenen Zeilen je Art den „Anzahl …“-Zeilen gleichen. Was die Liste sonst enthält (unbekannter Abschnitt, Programm, Grund), wird gemeldet und nie geraten. Meldungen nennen nur die Seite, nie einen gelesenen Text.
 */
final class Datenstelle {
    /** Kürzel auf der Liste → Programm; Osteoporose steht in den Tabellen als OST, auf der Abkürzungsseite als OS */
    public const PROGRAMME = ['AB' => 'asthma', 'BK' => 'brust', 'CO' => 'copd', 'D1' => 'dm1', 'D2' => 'dm2', 'KHK' => 'khk', 'OS' => 'osteo', 'OST' => 'osteo'];
    /** TE = Teilnahmeerklärung, ED = Erst-, FD = Folgedokumentation */
    public const ARTEN = ['TE', 'ED', 'FD'];
    /** Abschnitt → woran er zu erkennen ist */
    private const ABSCHNITTE = [
        'te' => '/Bitte erstellen Sie eine Teilnahmeerklärung für\b/u', 'ed' => '/Bitte erstellen Sie eine Erstdokumentation für\b/u',
        'erwartet' => '/Bitte erstellen Sie für das Quartal\s+([1-4])\/(20\d\d)\b.{0,60}?\beine Folgedokumentation für\b/u', 'eingegangen' => '/Übersicht der seit dem letzten Reminder eingegangenen Dokumentationen/u',
    ];
    private const TAG = '\d\d\.\d\d\.\d{4}';
    /** Mehr Zeilen hat keine echte Liste */
    private const MAX = 5000;

    /** Ist das eine Liste der Datenstelle? Nur zum Einsortieren, geprüft wird beim Lesen. */
    public static function ist(string $text): bool { return preg_match('/Disease\s+Management\s+Programme/iu', $text) === 1 && preg_match('/\bReminder\b|DMP-Datenstelle/u', $text) === 1; }

    /**
     * Eine PDF kann die Listen mehrerer Ärzte enthalten. @return list<array{lanr:string, arztname:string, bsnr:list<string>, tag:string, bis:string, quartal:string, zeilen:list<array{ab:string, art:string, p:string, tag:string, grund:string, quartal:string, n:string, d:string, x?:int}>}>
     *   nur im Arbeitsspeicher. tag = Liste erstellt am; bis = Teilnahmeerklärungen bis Posteingang, '' = steht nicht da; ab = te | ed | erwartet | eingegangen; grund = '' | te | ed | 3f | 3g | droht; n = „Nachname,Vorname“; d = Geburtsdatum, Tag und Monat 00 = nicht bekannt;
     *   x nur, wenn zwei Leute mit verschiedener Versichertennummer genauso heißen und am selben Tag geboren sind: der wievielte davon, gilt nur für diese Liste
     */
    public static function lesen(string $text): array {
        if (!self::ist($text)) self::nein('Das ist keine Liste der DMP-Datenstelle.');
        $seiten = explode("\f", str_replace(["\r", "\t", "\u{A0}", "\u{AD}", '−'], ['', '    ', ' ', '', '-'], $text)); while ($seiten && trim(end($seiten)) === '') array_pop($seiten); self::folge($seiten);
        $je = []; $lanr = '';
        foreach ($seiten as $i => $s) {
            $da = preg_match_all('/\bLANR:?\s*(\d{9})\b/u', $s, $m) ? array_values(array_unique($m[1])) : []; if (count($da) > 1) self::nein('Auf Seite ' . ($i + 1) . ' stehen mehrere Ärzte.');
            if ($da) $lanr = $da[0]; if ($lanr === '') { if (preg_match('/^\s*\d{9}\s/mu', $s) === 1) self::nein('Auf der Liste fehlt die Arztnummer (LANR).'); continue; }
            $je[$lanr][$i + 1] = $s;
        }
        if (!$je) self::nein('Auf der Liste fehlt die Arztnummer (LANR).');
        return array_map(static fn(string|int $l, array $s): array => self::liste((string)$l, $s), array_keys($je), array_values($je));
    }
    /** Unten auf jeder Seite steht „Seite n von m“: Fehlt eine mitten in einem Abschnitt, verraten es die Summen nicht immer. Nur das erste Blatt (Anschreiben) trägt oft keine Zahl. Listen mehrerer Ärzte in einer PDF beginnen jeweils wieder bei 1. @param list<string> $seiten */
    private static function folge(array $seiten): void {
        $n = $m = 0;
        foreach ($seiten as $i => $s) {
            if (preg_match_all('/\bSeite\s+(\d{1,3})\s+von\s+(\d{1,3})\b/u', $s, $x, PREG_SET_ORDER) < 1) { if ($n === $m) { $n = 1; $m = 0; continue; } self::nein('Die Datei ist nicht vollständig: Auf Seite ' . ($i + 1) . ' fehlt unten „Seite … von …“.'); }
            [, $jetzt, $von] = array_map(intval(...), end($x)); if ($n === $m) { $n = 0; $m = $von; } elseif ($m === 0) { $m = $von; if ($jetzt === 1) $n = 0; }      // die vorige war zu Ende | nach dem Anschreiben
            if ($jetzt === $n && $von === $m) self::nein("Seite $jetzt ist doppelt in der Datei."); if ($jetzt !== $n + 1 || $von !== $m) self::nein('Die Datei ist nicht vollständig: Seite ' . ($n + 1) . " von $m fehlt oder steht an der falschen Stelle."); $n = $jetzt;
        }
        if ($m === 0) self::nein('Die Datei ist nicht vollständig: Nach der ersten Seite fehlt der Rest.');
        if ($n !== $m) self::nein('Die Datei ist nicht vollständig: ' . ($m - $n === 1 ? "Die letzte Seite von $m fehlt." : "Nach Seite $n von $m fehlt der Rest."));
    }
    private static function nein(string $was): never { throw new \InvalidArgumentException($was . ' Es wurde nichts übernommen.'); }

    /** @param array<int,string> $seiten Seite im PDF → Text */
    private static function liste(string $lanr, array $seiten): array {
        $alles = implode("\n", $seiten); $tage = []; foreach (['tag' => '/Liste erstellt am\s+(' . self::TAG . ')/u', 'bis' => '/bis Posteingang\s+(' . self::TAG . ')/u'] as $n => $muster) $tage[$n] = preg_match_all($muster, $alles, $m) ? array_values(array_unique(array_map(Bescheid::tag(...), $m[1]))) : [];
        if (count($tage['tag']) !== 1 || $tage['tag'][0] === '') self::nein($tage['tag'] === [] ? 'Auf der Liste fehlt „Liste erstellt am“.' : 'In der Datei stehen mehrere Listen desselben Arztes.');
        if (count($tage['bis']) > 1 || in_array('', $tage['bis'], true)) self::nein('Das Datum des Posteingangs auf der Liste ist nicht eindeutig.');
        $tag = $tage['tag'][0]; $bis = $tage['bis'][0] ?? ''; if ($tag > Quartal::heute()) self::nein('Das Datum der Liste liegt in der Zukunft. Bitte Datum und Uhrzeit des Servers prüfen.'); if ($bis > $tag) self::nein('Das Datum des Posteingangs liegt nach dem Datum der Liste.');
        $zeilen = []; $block = null; $vor = ''; $letzte = 0; $quartal = []; $bsnr = []; $kv = []; $name = null;      // name = [Zeile, Spalte], solange ihr Name in der nächsten weitergehen kann
        $schliessen = static function () use (&$block): void { if ($block !== null) self::pruefen($block); $block = null; };
        /** Text seit der letzten Zeile: Beginnt darin ein Abschnitt? Wiederholt sich nach einem Seitenwechsel nur die Überschrift, geht derselbe weiter. */
        $abschnitt = static function (int $nr) use (&$block, &$vor, &$quartal, $schliessen): void {
            $x = self::abschnitt($vor, $nr); $vor = ''; if ($x === null) return;
            if ($x['q'] !== '') $quartal[$x['q']] = true;
            if ($block !== null && !$block['summen'] && $block['ab'] === $x['ab']) return;
            $schliessen(); $block = ['ab' => $x['ab'], 'seite' => $nr, 'summen' => [], 'n' => []];
        };
        foreach ($seiten as $nr => $s) foreach (["\f", ...explode("\n", $s)] as $z) {
            $t = trim($z, " \n\f"); if ($t === '') { $name = null; continue; }
            if (preg_match_all('/\bAnzahl\s+([A-Z]{2,3}):\s*(\d{1,5})(?!\S)/u', $t, $m, PREG_SET_ORDER)) {
                $abschnitt($nr); if ($block === null) self::nein("Auf Seite $nr steht ein Abschnitt, den Praxisherz nicht kennt.");
                foreach ($m as [, $art, $n]) { if (isset($block['summen'][$art])) self::nein("Auf Seite $nr steht eine Summe doppelt."); $block['summen'][$art] = (int)$n; }
                continue;
            }
            $x = self::zeile($t, $nr);
            if ($x === null) {
                // Ein langer Name geht in der Zeile darunter weiter
                if ($name !== null && ($mehr = self::weiter($z, $name[1])) !== '') { $n = &$zeilen[$name[0]]['n']; $n .= (preg_match('/[-,]$/D', $n) ? '' : ' ') . $mehr; unset($n); } else { $name = null; $vor .= ' ' . $t; }
                continue;
            }
            $abschnitt($nr); if ($block === null || $block['summen']) self::nein("Auf Seite $nr steht ein Abschnitt, den Praxisherz nicht kennt.");
            [$x['grund'], $x['quartal']] = self::dazu($block['ab'], $x['rest'], $nr); $bsnr[$x['bsnr']] = true; unset($x['rest'], $x['bsnr']); $block['n'][$x['art']] = ($block['n'][$x['art']] ?? 0) + 1; $zeilen[] = ['ab' => $block['ab']] + array_diff_key($x, ['kv' => 1]); $kv[] = $x['kv']; $letzte = $nr;
            if (count($zeilen) > self::MAX) self::nein('Auf der Liste stehen zu viele Zeilen.'); $name = [array_key_last($zeilen), mb_strlen((string)strstr($z, $x['n'], true))];
        }
        $abschnitt((int)array_key_last($seiten)); $schliessen();
        // Zum Schluss erklärt die Liste ihre Kürzel. Fehlt das, fehlt vielleicht auch ein ganzer Abschnitt davor, und keine Summe würde es verraten
        $ende = false; foreach ($seiten as $nr => $s) if ($nr >= $letzte && preg_match('/\bAB\b/u', $s) && preg_match('/\bKHK\b/u', $s) && stripos($s, 'Asthma') !== false && stripos($s, 'Brustkrebs') !== false && stripos($s, 'Osteoporose') !== false) $ende = true;
        if (!$ende) self::nein('Die Datei ist nicht vollständig: Am Ende fehlt die Seite mit den Abkürzungen.');
        // Gleicher Name, gleiches Geburtsdatum, andere Versichertennummer: zwei Leute. Die Nummer selbst bleibt hier
        $gleich = []; foreach ($zeilen as $i => $z) if ($kv[$i] !== '') $gleich[Bescheid::norm($z['n']) . '|' . $z['d']][$kv[$i]] = true;
        foreach ($zeilen as $i => $z) if (count($l = $gleich[Bescheid::norm($z['n']) . '|' . $z['d']] ?? []) > 1) { ksort($l, SORT_STRING); $zeilen[$i]['x'] = 1 + (int)array_search($kv[$i], array_map(strval(...), array_keys($l)), true) + ($kv[$i] === '' ? count($l) : 0); }
        if (count($quartal) > 1) self::nein('Auf der Liste stehen mehrere Quartale.');
        if (preg_match('/\bBSNR:?\s*(\d{9})\b/u', $alles, $m)) $bsnr[$m[1]] = true;
        return ['lanr' => $lanr, 'arztname' => preg_match('/^\s*(\S.{2,80}?)\s*\(LANR:/mu', $alles, $m) ? $m[1] : '', 'bsnr' => array_map(strval(...), array_keys($bsnr)), 'tag' => $tag, 'bis' => $bis, 'quartal' => (string)(array_key_first($quartal) ?? self::ohneQuartal($tag, $zeilen)), 'zeilen' => $zeilen];
    }
    /** Wird niemand erwartet, steht das Quartal nirgends. In den ersten Tagen gehört die Liste noch zum Quartal davor, solange aus dem neuen nichts eingegangen ist: Sonst hieße es bei allen „Steht nicht auf der Liste“. */
    private static function ohneQuartal(string $tag, array $zeilen): string { $q = Quartal::vom($tag); return $tag <= substr(Quartal::beginn($q), 0, 8) . '10' && !in_array($q, array_column($zeilen, 'quartal'), true) ? Quartal::minus($q, 1) : $q; }
    /** Fortsetzung eines Namens: steht genau in seiner Spalte und besteht nur aus Namen; rechts daneben höchstens der Rest der Kasse */
    private static function weiter(string $z, int $spalte): string {
        if (abs(mb_strlen($z) - mb_strlen(ltrim($z)) - $spalte) > 1) return ''; $t = trim(preg_split('/\s{2,}/u', trim($z), 2)[0]);
        return preg_match("/^[\p{L}\p{M}'’., -]{2,80}$/Du", $t) === 1 && preg_match('/Datenstelle|DMP|Reminder|Seite|Versicherte|Dokumentation/iu', $t) !== 1 ? $t : '';
    }
    /** @return ?array{ab:string, q:string} null = nur Kopf, Legende oder „HNR“ */
    private static function abschnitt(string $t, int $nr): ?array {
        $wo = -1; $aus = null; $t = (string)preg_replace('/\s+/u', ' ', $t);
        foreach (self::ABSCHNITTE as $ab => $muster) if (preg_match_all($muster, $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { $x = end($m); if ($x[0][1] > $wo) { $wo = $x[0][1]; $aus = ['ab' => $ab, 'q' => $ab === 'erwartet' ? $x[2][0] . '-' . $x[1][0] : '']; } }
        // Beginnt danach noch ein anderer, ist es keiner von diesen
        if (preg_match_all('/Bitte erstellen Sie [^.:]{0,80}\bfür\b|Übersicht der seit/u', $t, $m, PREG_OFFSET_CAPTURE) && end($m[0])[1] > $wo) self::nein("Auf Seite $nr steht ein Abschnitt, den Praxisherz nicht kennt.");
        return $aus;
    }
    /** @return ?array{bsnr:string, n:string, d:string, art:string, p:string, tag:string, rest:string, kv:string} null = keine Zeile mit einem Patienten */
    private static function zeile(string $t, int $nr): ?array {
        $m = null; $tag = self::TAG;
        if (!preg_match("/^(\d{9})\s+(\S.*?)\s+($tag)\s+(.*\s)?([A-Z]{2})\s+([A-Z][A-Z0-9]{1,3})\s+($tag)(?:\s+(\S.*))?$/u", $t, $m)) {
            // Beginnt wie eine Zeile oder trägt eine Versichertennummer: nie still übergehen
            if (preg_match('/^\d{9}\s+\S/u', $t) || preg_match('/(?<!\S)[A-Z]\d{9}(?!\S)/u', $t)) self::nein("Auf Seite $nr ist eine Zeile nicht lesbar."); return null;
        }
        $d = self::geburt($m[3]); $am = Bescheid::tag($m[7]); if ($d === '' || $am === '') self::nein("Auf Seite $nr steht ein Datum, das es nicht gibt.");
        if (!in_array($m[5], self::ARTEN, true) || !isset(self::PROGRAMME[$m[6]])) self::nein("Auf Seite $nr steht ein Typ, den Praxisherz nicht kennt.");
        return ['bsnr' => $m[1], 'n' => $m[2], 'd' => $d, 'art' => $m[5], 'p' => self::PROGRAMME[$m[6]], 'tag' => $am, 'rest' => trim($m[8] ?? ''), 'kv' => preg_match('/^[A-Z]\d{9}(?!\S)/', $m[4], $v) ? $v[0] : ''];
    }
    /** Bescheid::tag kennt nur Tage ab 2000. Bei manchen steht auf der Karte nur das Jahr („00.00.1950“): Das passt zu niemandem im Verzeichnis und kommt unter „Bitte zuordnen“. */
    private static function geburt(string $t): string { [$d, $m, $j] = explode('.', $t); return (checkdate((int)$m, (int)$d, (int)$j) || ($d === '00' && (int)$m <= 12)) && (int)$j >= 1880 ? "$j-$m-$d" : ''; }
    /** Letzte Spalte: Grund oder Quartal. @return array{0:string, 1:string} */
    private static function dazu(string $ab, string $rest, int $nr): array {
        $t = (string)preg_replace('/\s+/u', '', $rest);
        $x = match ($ab) {
            'te' => $t === '' ? ['te', ''] : null, 'ed' => ($g = ['EDfehlt' => 'ed', '3f' => '3f', '3g' => '3g'][$t] ?? null) === null ? null : [$g, ''],
            'erwartet' => $t === '' ? ['', ''] : (preg_match('/^Ausschr\.?droht!?$/Du', $t) ? ['droht', ''] : null), default => preg_match('/^([1-4])\/(20\d\d)$/D', $t, $m) ? ['', "$m[2]-$m[1]"] : null,
        };
        return $x ?? self::nein("Auf Seite $nr steht " . ($ab === 'eingegangen' ? 'ein Quartal, das Praxisherz nicht lesen kann.' : 'ein Grund, den Praxisherz nicht kennt.'));
    }
    /** Gelesenes gegen „Anzahl …“ */
    private static function pruefen(array $b): void {
        $n = $b['n']; $s = array_filter($b['summen']); ksort($n); ksort($s); if ($n === $s) return;
        self::nein($b['summen'] === [] ? 'Die Datei ist nicht vollständig: Zum Abschnitt ab Seite ' . $b['seite'] . ' fehlen die Summen.' : 'Die Summen im Abschnitt ab Seite ' . $b['seite'] . ' stimmen nicht mit den gelesenen Zeilen überein.');
    }
}
