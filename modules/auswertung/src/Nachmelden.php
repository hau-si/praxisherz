<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Aufgaben aus der Richtigstellungsmitteilung der KV (Leistungen eingeschriebener Patienten in der HZV nachmelden, gestrichene Chronikerpauschalen prüfen) und aus den HZV-Nachweisen (abgelehnte Leistungen, fehlende Einschreibung).
 * Name und Geburtsdatum aus dem Bescheid dienen nur im Arbeitsspeicher dem Vergleich mit dem Patientenverzeichnis. Gespeichert wird verschlüsselt, was zur Aufgabe gehört: Patientennummer, Regelkennungen, gestrichene Ziffern mit Anzahl und Betrag, Name der Kasse; aus einem HZV-Nachweis nur Leistung und Grund als Kennung.
 */
final class Nachmelden {
    /** Weshalb etwas nicht nötig war: feste Auswahl, damit kein Name in ein Freitextfeld gerät */
    public const GRUENDE = ['hzv' => ['schon' => 'In der HZV schon abgerechnet', 'nicht' => 'War nicht in der HZV', 'lohnt' => 'Lohnt sich nicht', 'anders' => 'Anders geklärt'], 'chroniker' => ['stimmt' => 'Die Streichung stimmt', 'anders' => 'Anders geklärt'],
        'abgelehnt' => ['stimmt' => 'Die Ablehnung stimmt', 'anders' => 'Anders geklärt'], 'einschreibung' => ['nicht' => 'War nicht eingeschrieben', 'anders' => 'Anders geklärt']];
    private const ZWECK = 'nachmelden';
    /** @var ?list<array<string,mixed>> */
    private static ?array $liste = null;

    public static function zuruecksetzen(): void { self::$liste = null; }
    /** Eigener Schlüssel nur für die Kennungen, damit der Prüfwert ohne ihn nichts verrät */
    private static function kennung(\PraxisherzModul $k, string $nummer): string {
        $s = Einst::lesen('nachmelden.schluessel'); if (!is_string($s)) $s = Speicher::schreiben(static function () use ($k): string { $s = Einst::lesen('nachmelden.schluessel'); if (!is_string($s)) Einst::setzen('nachmelden.schluessel', $s = $k->verschluesseln(bin2hex(random_bytes(32)), self::ZWECK)); return $s; });
        return substr(hash_hmac('sha256', 'nr:' . $nummer, $k->entschluesseln($s, self::ZWECK)), 0, 20);
    }

    /**
     * Aufgaben eines Bescheids anlegen oder auffrischen. Was erledigt ist, bleibt erledigt, außer es kommen Leistungen dazu. @param list<array<string,mixed>> $leute BescheidRichtig::lesen()['leute'] oder BescheidHzv::lesen()['leute'], dort mit eigenem Quartal je Leistung
     * @param string $quelle aus welchem Bescheid, „Vertrag.2026-3“; Vorgabe ist die Mitteilung der KV für dieses Quartal @param bool $nurDazu derselbe Bescheid noch einmal: nichts entfernen
     * @return array{da:bool, n:int, nicht:int, seiten:list<int>, fehler?:true} Verzeichnis da? Aufgaben, Patienten ohne eindeutigen Treffer und die Seiten im PDF, auf denen sie stehen; fehler: Das Verzeichnis ließ sich nicht lesen, alles bleibt, wie es war
     */
    public static function uebernehmen(\PraxisherzModul $k, string $q, array $leute, string $quelle = '', bool $nurDazu = false): array {
        $quelle = $quelle !== '' ? $quelle : "kv.$q"; $neu = $nicht = $seiten = $tage = [];
        try { $nummern = Personen::zuordnen($leute); } catch (\PDOException) { return ['da' => true, 'n' => 0, 'nicht' => 0, 'seiten' => [], 'fehler' => true]; }
        foreach ($leute as $i => $x) {
            if ($nummern[$i] === null) { $nicht[$x['n'] === '' ? "?$i" : $x['n'] . '|' . $x['d']] = true; $seiten[$x['seite']] = true; $tage[$x['d']] = true; continue; }
            $a = &$neu[$x['art'] . '|' . $nummern[$i] . '|' . ($x['q'] ?? $q)]; $a ??= ['nr' => $nummern[$i], 'regeln' => [], 'gop' => [], 'betrag' => 0, 'ganz' => false, 'vq' => false, 'kasse' => ''];
            if ($x['regel'] !== '' && !in_array($x['regel'], $a['regeln'], true)) $a['regeln'][] = $x['regel'];
            foreach ($x['gop'] as $z => [$n, $c]) { $z = (string)$z; $a['gop'][$z] ??= [0, 0]; $a['gop'][$z] = [$a['gop'][$z][0] + $n, $c === null || $a['gop'][$z][1] === null ? null : $a['gop'][$z][1] + abs($c)]; }
            $a['betrag'] += abs($x['betrag']); $a['ganz'] = $a['ganz'] || $x['ganz']; $a['vq'] = $a['vq'] || $x['vq']; if ($a['kasse'] === '') $a['kasse'] = $x['kasse'];
            unset($a);
        }
        $da = Personen::da(); ksort($seiten);
        if ($da) Speicher::schreiben(static function () use ($k, $quelle, $neu, $tage, $nurDazu): void {
            // Erledigtes aus einem gelöschten Bescheid ohne Nummer: Kommt derselbe jetzt mit Nummer, bleibt es erledigt. Ob es derselbe ist, entscheidet jede Aufgabe für sich
            $ohne = []; if (preg_match('/^(.+\.\d{4}-[1-4])\.[a-p]{16}$/D', $quelle, $m)) foreach (Speicher::zeilen("SELECT * FROM nachmelden WHERE quelle = ? AND stand <> 'offen'", [$m[1]]) as $z) $ohne[$z['art'] . '|' . $z['kennung'] . '|' . $z['quartal']] = $z;
            $alt = []; foreach (Speicher::zeilen('SELECT * FROM nachmelden WHERE quelle = ?', [$quelle]) as $z) $alt[$z['art'] . '|' . $z['kennung'] . '|' . $z['quartal']] = $z;
            foreach ($neu as $s => $a) {
                [$art, $nr, $q] = explode('|', (string)$s); $n = self::kennung($k, $nr); $z = $alt["$art|$n|$q"] ?? null; unset($alt["$art|$n|$q"]); ksort($a['gop'], SORT_STRING);
                if ($z === null && ($y = $ohne["$art|$n|$q"] ?? null) !== null && ($vor = self::auf($k, $y['inhalt'])) !== null && !self::mehr($a, $vor)) { Speicher::tun('UPDATE nachmelden SET quelle = ? WHERE quartal = ? AND kennung = ? AND art = ? AND quelle = ?', [$quelle, $q, $n, $art, $y['quelle']]); $z = $y; }
                $vor = $z === null ? null : self::auf($k, $z['inhalt']);
                if ($vor == $a) continue;
                $mehr = $z !== null && $z['stand'] !== 'offen' && ($vor === null || self::mehr($a, $vor));
                $inhalt = $k->verschluesseln((string)json_encode($a, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::ZWECK);
                if ($z === null || $mehr) Speicher::tun('INSERT OR REPLACE INTO nachmelden(quartal, kennung, art, quelle, stand, grund, wer, zeit, inhalt) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)', [$q, $n, $art, $quelle, 'offen', $mehr ? 'mehr' : '', '', Quartal::jetzt(), $inhalt]);
                else Speicher::tun('UPDATE nachmelden SET inhalt = ? WHERE quartal = ? AND kennung = ? AND art = ? AND quelle = ?', [$inhalt, $q, $n, $art, $quelle]);
            }
            // Was im neueren Bescheid nicht mehr steht, geht. Nur nicht, wenn der Patient dort stehen könnte und bloß nicht mehr zu finden war: gleiches Geburtsdatum, unlesbare Zeile oder selbst nicht mehr im Verzeichnis
            $alt = $nurDazu ? [] : array_filter($alt, static fn(array $z): bool => $z['stand'] === 'offen'); $wer = array_map(static fn(array $z): string => (string)(self::auf($k, $z['inhalt'])['nr'] ?? ''), $alt); $namen = $tage ? Personen::namen(array_values($wer)) : [];
            foreach ($alt as $s => $z) if (!$tage || (!isset($tage['']) && isset($namen[$wer[$s]]) && !isset($tage[$namen[$wer[$s]]['geburt']]))) Speicher::tun('DELETE FROM nachmelden WHERE quartal = ? AND kennung = ? AND art = ? AND quelle = ?', [$z['quartal'], $z['kennung'], $z['art'], $quelle]);
        });
        self::$liste = null; return ['da' => $da, 'n' => count($neu), 'nicht' => count($nicht), 'seiten' => array_keys($seiten)];
    }
    /** Kamen Leistungen dazu, die in der früheren Fassung nicht standen? */
    private static function mehr(array $a, array $vor): bool { return ($a['ganz'] && !$vor['ganz']) || array_filter(array_keys($a['gop']), static fn(int|string $g): bool => $a['gop'][$g][0] > ($vor['gop'][$g][0] ?? 0)) !== []; }
    private static function auf(\PraxisherzModul $k, string $inhalt): ?array { try { return (array)json_decode($k->entschluesseln($inhalt, self::ZWECK), true, 8, JSON_THROW_ON_ERROR); } catch (\Throwable) { return null; } }

    /** Der Bescheid ist gelöscht: Offenes daraus geht mit, Erledigtes bleibt bis zum Ende der Aufbewahrung. */
    public static function entfernen(string $quelle): void { Speicher::tun("DELETE FROM nachmelden WHERE quelle = ? AND stand = 'offen'", [$quelle]); self::$liste = null; }

    /** Der Arzt oder die Betriebsstätte zu einem Bescheid ist jetzt bekannt: Seine Aufgaben gehen mit. */
    public static function umziehen(string $von, string $nach): void { if ($von === $nach) return; Speicher::tun('UPDATE OR IGNORE nachmelden SET quelle = ? WHERE quelle = ?', [$nach, $von]); Speicher::tun('DELETE FROM nachmelden WHERE quelle = ?', [$von]); self::$liste = null; }

    /** @return list<array<string,mixed>> Zeilen der Tabelle, inhalt ausgepackt daneben; Unlesbares fehlt */
    public static function liste(\PraxisherzModul $k): array {
        if (self::$liste !== null) return self::$liste;
        $l = []; foreach (Speicher::zeilen('SELECT * FROM nachmelden ORDER BY quartal DESC, art DESC, quelle') as $z) if (($a = self::auf($k, $z['inhalt'])) !== null) { unset($z['inhalt']); $l[] = $a + $z; }
        return self::$liste = $l;
    }
    /** @return list<array<string,mixed>> Aufgaben zu einer Patientennummer ohne führende Nullen */
    public static function zu(\PraxisherzModul $k, string $nr): array { return self::da() ? array_values(array_filter(self::liste($k), static fn(array $a): bool => $a['nr'] === $nr)) : []; }
    public static function da(): bool { return Speicher::zahl('SELECT EXISTS(SELECT 1 FROM nachmelden)') > 0; }
    /** Zahl der Patienten je Quartal, bei denen noch etwas offen ist */
    public static function offen(): int { return Speicher::zahl("SELECT COUNT(*) FROM (SELECT DISTINCT quartal, kennung FROM nachmelden WHERE stand = 'offen')"); }

    public static function setzen(string $q, string $kennung, string $art, string $stand, string $grund, string $wer, string $quelle = ''): void {
        if (!isset(self::GRUENDE[$art]) || !in_array($stand, ['offen', 'erledigt', 'unnoetig'], true) || ($stand === 'unnoetig') !== ($grund !== '') || ($grund !== '' && !isset(self::GRUENDE[$art][$grund]))) throw new \InvalidArgumentException('Bitte einen Grund aus der Liste wählen.');
        $n = Speicher::tun('UPDATE nachmelden SET stand = ?, grund = ?, wer = ?, zeit = ? WHERE quartal = ? AND kennung = ? AND art = ? AND quelle = ? AND stand ' . ($stand === 'offen' ? "<> 'offen'" : "= 'offen'"), [$stand, $grund, $wer, Quartal::jetzt(), $q, $kennung, $art, $quelle !== '' ? $quelle : "kv.$q"]); self::$liste = null;
        if ($n === 0) throw new \InvalidArgumentException('Diese Aufgabe ist nicht mehr da oder schon erledigt.');
    }

    // ---- Was die HZV dazu sagt
    /**
     * Vertrag des Patienten in diesem Quartal, das Sicherste zuerst: HZV-Fall des Quartals, bestätigte Teilnahme, zuletzt bestätigte Teilnahme.
     * @return array{0:string, 1:string, 2:string} Vertrag ('' = nicht bekannt), woher (fall | aktiv | vermutlich | spaeter | vertretung | nein; '' = nichts bekannt), bei „spaeter“ „Vertrag.Quartal“
     */
    public static function vertrag(?array $d, string $q): array {
        foreach ($d['faelle'] ?? [] as $f) if ($f['b'] === 'hzv' && $f['q'] === $q && ($f['v'] ?? '') !== '') return [Gruppen::stamm((string)$f['v']), 'fall', ''];
        if (!isset($d['hzv'])) return ['', '', ''];
        $je = ['aktiv' => [], 'vermutlich' => [], 'spaeter' => []];
        foreach ($d['hzv'] as $x) { $s = (string)($x[2] ?? ''); if ($x[1] !== 'vertretung') $je[$x[1] === 'aktiv' ? ($s <= $q ? 'aktiv' : 'spaeter') : 'vermutlich'][] = [Gruppen::stamm((string)$x[0]), $s]; }
        foreach ($je as $wie => $l) if ($l) return $wie === 'spaeter' ? ['', $wie, implode('.', $l[0])] : [$l[0][0], $wie, ''];
        return ['', $d['hzv'] ? 'vertretung' : 'nein', ''];
    }
    /** @return array{0:?array<string,mixed>, 1:string} Kranz des Quartals, sonst der heutige mit seinem Quartal */
    private static function kranzZu(string $vertrag, string $q): array {
        foreach ($vertrag === '' ? [] : [$q => '', Quartal::laufend() => Quartal::laufend()] as $y => $stand) if (($x = Pakete::kranz((string)Einst::land(), $vertrag, (string)$y)) !== null && $x['ziffern']) return [$x, (string)$y === $q ? '' : $stand];
        return [null, ''];
    }
    /**
     * Was hat in der HZV eine eigene Ziffer, was steckt in der Pauschale? Für Quartale vor dem ersten Ziffernkranz gilt der heutige als Anhalt. @param list<string> $ziffern
     * @return array{text:string, kv:list<string>, fremd:list<string>, stand:string} stand: Quartal des Kranzes, '' = das der Aufgabe
     */
    public static function kranz(string $vertrag, string $q, array $ziffern): array {
        [$x, $stand] = self::kranzZu($vertrag, $q); if ($x === null) return ['text' => '', 'kv' => [], 'fremd' => [], 'stand' => ''];
        $kv = $fremd = $mit = [];
        foreach ($ziffern as $z) { $n = Patientenhinweise::norm($z, 'ebm'); if (isset($x['ziffern'][$z]) || isset($x['ziffern'][$n])) $mit[] = $z; elseif (in_array($z, $x['kv'], true) || in_array($n, $x['kv'], true)) $kv[] = $z; else $fremd[] = $z; }
        return ['text' => Patientenhinweise::kranzText($x['ziffern'], $mit), 'kv' => $kv, 'fremd' => $fremd, 'stand' => $stand];
    }
    /** Steht in T2med für das Quartal schon ein HZV-Fall? @param list<string> $ziffern @return ?array{da:list<string>, pauschal:list<string>, offen:list<string>} die gestrichenen Ziffern: dort vorhanden, dort in der Pauschale, dort nicht zu sehen; null = kein HZV-Fall */
    public static function inHzv(?array $d, string $q, string $vertrag, array $ziffern): ?array {
        $dort = []; $fall = false;
        foreach ($d['faelle'] ?? [] as $f) if ($f['b'] === 'hzv' && $f['q'] === $q) { $fall = true; foreach ($f['l'] as [, , $l]) foreach ($l as $z) $dort[Patientenhinweise::norm((string)$z, 'hzv')] = true; }
        if (!$fall) return null;
        $x = self::kranzZu($vertrag, $q)[0]['ziffern'] ?? []; $aus = ['da' => [], 'pauschal' => [], 'offen' => []];
        foreach ($ziffern as $z) {
            $y = $x[$z] ?? $x[Patientenhinweise::norm($z, 'ebm')] ?? null; $da = array_filter([$z, ...(array)($y['hzv'] ?? [])], static fn(int|string $n): bool => isset($dort[Patientenhinweise::norm((string)$n, 'hzv')]));
            $aus[$da ? 'da' : (in_array($y['art'] ?? '', ['pauschale', 'zuschlag'], true) && !isset($y['strittig']) ? 'pauschal' : 'offen')][] = $z;
        }
        return $aus;
    }
    /** Hat eine abgelehnte Leistung einen eigenen Wert? Der reine Arzt-Patienten-Kontakt nicht. Im Nachweis steht auch bei Pauschalen 0,00 €, deshalb zählt der Eintrag im Paket. @param array<string,mixed> $zeile Eintrag aus nachweis.zeilen */
    public static function mitWert(array $zeile, int $cent): bool { return $cent !== 0 || isset($zeile['posten']) || (bool)array_filter($zeile['ziffern'] ?? [], static fn(string $z): bool => ltrim($z, '0') !== ''); }
    /** Ist das die Chronikerpauschale? Im Paket steht sie als Posten p3 oder mit ihrer Ziffer. @param array<string,mixed> $zeile Eintrag aus nachweis.zeilen */
    public static function istChroniker(string $vertrag, array $zeile): bool { $r = Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $vertrag); return ($zeile['posten'] ?? '') === 'p3' || array_intersect($zeile['ziffern'] ?? [], (end($r) ?: [])['chroniker'] ?? []) !== []; }
    /**
     * Was der Vertrag für eine Leistung verlangt, aus den Regeln des Pakets, und was davon jetzt in T2med steht. @param ?array<string,mixed> $d
     * @return array{chroniker:bool, regel:string, tage:?int, genug:?bool, diagnose:bool} tage: Tage mit Kontakt in der HZV, null = keine Angaben aus T2med; genug: null = Paket nennt keine Zahl
     */
    public static function verlangt(string $vertrag, string $leistung, string $q, ?array $d): array {
        $r = Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $vertrag); $p = end($r) ?: []; $z = []; foreach (Regelwerk::nachweise()[$vertrag]['zeilen'] ?? [] as $x) if ($x['id'] === $leistung) $z = $x;
        $chr = self::istChroniker($vertrag, $z); $l = $chr ? ($p['chroniker'] ?? []) : ($z['ziffern'] ?? []); $aus = ['chroniker' => $chr, 'regel' => '', 'tage' => null, 'genug' => null, 'ersatz' => false, 'diagnose' => false]; $n = null; $gruppe = ''; $ersatz = null; $besuch = [];
        foreach ($p['regeln'] ?? [] as $y) {
            if (isset($y['wenn']['kontakte_max']) && $l && array_intersect($l, $y['wenn']['hat'] ?? [])) { $n = $y['wenn']['kontakte_max'] + 1; $aus['regel'] = $y['warum']; }
            elseif ($chr && isset($y['wenn']['kontakte_min'], $y['wenn']['diagnose']) && array_intersect($l, $y['um'] ?? [])) { $gruppe = $y['wenn']['diagnose']; $n ??= $y['wenn']['kontakte_min']; $ersatz ??= $y['wenn']['kontakt_ersatz'] ?? null; }
        }
        if ($d === null) return $aus;
        $kontakt = array_map(static fn(string $x): string => Patientenhinweise::norm($x, 'hzv'), $p['kontakte'] ?? []); $tage = []; $icd = $d['dauer'] ?? [];
        foreach ($d['faelle'] ?? [] as $f) if ($f['q'] === $q && $f['b'] !== 'goae') {
            array_push($icd, ...$f['d']);
            if ($f['b'] === 'hzv') foreach ($f['l'] as [$tag, , $zz]) foreach ($zz as $y) if (in_array(Patientenhinweise::norm((string)$y, 'hzv'), $kontakt, true)) $tage[$tag] = true; elseif (in_array((string)$y, $ersatz['ziffern'] ?? [], true)) $besuch[$tag] = true;
        }
        $aus['tage'] = count($tage); if ($n !== null) $aus['genug'] = count($tage) + ($ersatz !== null && count($besuch) >= $ersatz['anzahl'] ? 1 : 0) >= $n;
        $aus['ersatz'] = $ersatz !== null && count($besuch) >= $ersatz['anzahl'];
        $g = $gruppe === '' ? [] : ($p['diagnosegruppen'][$gruppe] ?? Patienten::paket()['diagnosegruppen'][$gruppe] ?? []); foreach ($icd as [$c, $s]) if ($s === 'G' && Patientenhinweise::icd((string)$c, $g)) $aus['diagnose'] = true;
        return $aus;
    }
    /** Gibt es einen späteren Nachweis dieses Vertrags mit Zeilen für das Quartal? Er nennt keine Patienten, gespeichert sind nur Summen. */
    public static function nachweis(string $vertrag, string $q): string {
        foreach (Speicher::zeilen("SELECT quartal, daten FROM bescheide WHERE art = 'hzv' AND vertrag = ? AND quartal > ? ORDER BY quartal", [$vertrag, $q]) as $z) foreach (json_decode($z['daten'], true)['zeilen'] ?? [] as $y) if ($y['q'] === $q) return (string)$z['quartal'];
        return '';
    }
    /** Frist fürs Nachreichen laut Paket. @return ?array{quartale:int, bis:string, vorbei:bool, quelle:string, url:string} bis: letztes Quartal, mit dessen Abrechnung es noch geht */
    public static function frist(string $vertrag, string $q): ?array {
        $x = Regelwerk::bescheid()['richtig']['nachreichen'] ?? null; $n = $x['quartale'][$vertrag] ?? null; if ($n === null) return null;
        $bis = Quartal::minus($q, -$n); return ['quartale' => $n, 'bis' => $bis, 'vorbei' => Quartal::abgeschlossen() > $bis, 'quelle' => $x['quelle'], 'url' => $x['url']];
    }
}
