<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Tagesliste der Anrufer und Rückrufliste „Hat aufgelegt“ (Entscheidungen des Nutzers 21.12.2026).
 *
 * lib/telefon-ereignisse legt je Anruf von außen eine verschlüsselte Datei nach <daten>/anrufliste/ (Zeit, Nummer, Ergebnis, Telefon). Hier – und
 * nur hier, unter der Sperre der Anliegen – werden sie eingesammelt: von den Seiten, vom Hinweis-Abruf und jede Minute vom Dienst
 * praxisherz-telefon-anrufliste. Zwei gleichzeitige Aufrufe kommen nacheinander dran; jeder Anruf trägt eine Kennung und zählt nur einmal.
 *
 * Liste: <daten>/anrufliste.enc (verschlüsselt mit dem Modulschlüssel). Einträge verschwinden am Abend des nächsten Praxistags.
 * Rückrufliste: Wer niemanden erreicht hat, wird ein Anliegen (Kennung „_auf-“, Typ „aufgelegt“) – ein Eintrag je Nummer bzw. Patient, mit Zähler.
 * Gibt es schon ein offenes Anliegen desselben Patienten oder derselben Nummer, steht der Anruf dort als Vermerk. Kommt ein Gespräch zustande,
 * erledigt sich der Eintrag selbst. Diese Schritte stehen nur im Stand des Anliegens, nie unter „Bearbeitung“ (dort nur, was Personen getan haben).
 */
final class Anrufer {
    /** Ab dieser Uhrzeit am nächsten Praxistag ist ein Eintrag weg. */
    public const LOESCHEN_AB = 20;
    /**
     * Kürzer als das: noch in der Begrüßung aufgelegt – meist verwählt. Ein einzelner solcher Anruf steht nur in der Tagesliste; ruft dieselbe
     * Nummer noch einmal an, zählen beide (dann war es kein Versehen).
     */
    public const KURZ = 5;
    /** So lange nach dem Auflegen kann Kienzlefon die Aufnahme noch wegräumen; vorher steht nicht fest, ob jemand auf Band gesprochen hat. */
    public const ABWARTEN = 20;
    public const MAX = 1500;
    /** Ergebnis → [Text, Ton (gut|rot|grau)] */
    public const ERGEBNIS = ['angenommen' => ['angenommen', 'gut'], 'aufgelegt' => ['hat aufgelegt', 'rot'], 'besetzt' => ['kam nicht durch (besetzt)', 'rot'],
        'band' => ['auf Band gesprochen', 'grau'], 'leer' => ['Aufnahme leer', 'rot']];
    private const OHNE_GESPRAECH = ['aufgelegt', 'besetzt', 'leer'];
    private const ZWECK = 'anrufliste';

    private static function ordner(): string { return Anlage::$data . '/anrufliste'; }
    private static function datei(): string { return Anlage::$data . '/anrufliste.enc'; }

    // ---- Einstellung (Haken) ----------------------------------------------------------------------------------------
    /** @return array{an:bool, zu:bool} an = „Hat aufgelegt“ als Anliegen (Vorgabe an); zu = auch außerhalb der Telefonzeiten (Vorgabe aus). */
    public static function einstellungen(): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/rueckrufliste.json'), true);
        return ['an' => !is_array($d) || ($d['an'] ?? true) !== false, 'zu' => is_array($d) && ($d['zu'] ?? false) === true];
    }
    public static function einstellungenSpeichern(bool $an, bool $zu): void {
        Anlage::atomar(Anlage::$data . '/rueckrufliste.json', (string)json_encode(['an' => $an, 'zu' => $zu]), 0600);
    }

    // ---- Liste lesen und schreiben ----------------------------------------------------------------------------------
    /** @return array{e: list<array>, marke: string} */
    private static function laden(\PraxisherzModul $k): array {
        $roh = @file_get_contents(self::datei());
        if (is_string($roh) && $roh !== '') {
            try {
                $d = json_decode($k->entschluesseln(trim($roh), self::ZWECK), true);
                if (is_array($d) && is_array($d['e'] ?? null)) return ['e' => array_values(array_filter($d['e'], 'is_array')), 'marke' => (string)($d['marke'] ?? '')];
            } catch (\Throwable) { /* anderer Schlüssel (Wiederherstellung): neu beginnen */ }
        }
        return ['e' => [], 'marke' => ''];
    }

    private static function speichern(\PraxisherzModul $k, array $liste, string $marke): void {
        Anlage::atomar(self::datei(), $k->verschluesseln((string)json_encode(['e' => $liste, 'marke' => $marke]), self::ZWECK), 0600);
    }

    /** Einträge der Liste, neueste zuerst: id, zeit, ende, nummer ('' = unterdrückt), art, telefon, vorgang (Anliegen auf Band). */
    public static function liste(\PraxisherzModul $k): array {
        $e = array_values(array_filter(self::laden($k)['e'], fn($x) => $x['art'] !== 'erreicht'));
        usort($e, fn($a, $b) => [$b['zeit'], $b['id']] <=> [$a['zeit'], $a['id']]);
        return $e;
    }

    /** Gleich für alle Nummern: Schlüssel zum Vergleichen (49…), sonst die Ziffern selbst. */
    private static function key(string $nummer): string {
        if (trim($nummer) === '' || trim($nummer) === 'unbekannt') return '';
        return Verzeichnis::schluessel($nummer, Verzeichnis::einstellungen()['ortsvorwahl']) ?? (preg_replace('/\D/', '', $nummer) ?: '');
    }

    /** Fällt ein Anruf vom Zeitpunkt $t jetzt weg (Abend des nächsten Praxistags vorbei)? */
    public static function abgelaufen(int $t, int $jetzt, ?array $paket): bool {
        $weg = Wiedervorlage::naechster($paket, date('Y-m-d', $t));
        return $jetzt >= (int)strtotime($weg . ' ' . self::LOESCHEN_AB . ':00:00');
    }

    /** Ist das Telefon zu dieser Zeit regulär besetzt (Telefonzeiten der Basis, Schließungen und Feiertage)? Ohne gepflegte Zeiten: ja. */
    public static function telefonzeit(int $t, ?array $p): bool {
        $woche = (array)($p['woche']['telefon'] ?? []);
        if ($p === null || array_filter($woche) === []) return true;
        $tag = date('Y-m-d', $t);
        $uhr = date('H:i', $t);
        $in = static function (mixed $fenster) use ($uhr): bool {
            foreach ((array)$fenster as $f) if (is_string($f) && preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/D', $f, $m) && $uhr >= $m[1] && $uhr < $m[2]) return true;
            return false;
        };
        $zu = false;
        foreach ((array)($p['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || (string)($e['von'] ?? '') > $tag || (string)($e['bis'] ?? '') < $tag) continue;
            if (($e['art'] ?? '') === 'sonder') return $in($e['zeiten'] ?? []);
            if ((array)($e['stunden'] ?? []) === [] || $in($e['stunden'])) $zu = true;
        }
        return !$zu && $in($woche[['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'][(int)date('N', $t) - 1]] ?? []);
    }

    // ---- Einsammeln und verbuchen -----------------------------------------------------------------------------------
    /**
     * Neue Anrufe übernehmen, „auf Band“ erkennen, Rückrufliste führen, Erledigtes und Abgelaufenes entfernen. Tut nichts, solange nichts neu ist.
     * Fehler stören nie die Seite: Der Dienst versucht es eine Minute später wieder.
     */
    public static function lauf(\PraxisherzModul $k, ?int $jetzt = null): void {
        try {
            $jetzt ??= time();
            Anlage::gesperrt('vorgaenge', static function () use ($k, $jetzt): void { self::arbeiten($k, $jetzt); });
        } catch (\Throwable $e) {
            error_log('telefon: Anruferliste: ' . get_class($e));
        }
    }

    private static function arbeiten(\PraxisherzModul $k, int $jetzt): void {
        Vorgaenge::schluesselSicherstellen($k);        // ohne den öffentlichen Schlüssel legt der Dienst nichts ab
        $d = self::laden($k);
        $liste = [];
        foreach ($d['e'] as $e) $liste[(string)$e['id']] = $e;
        $vorher = $liste;
        $dateien = array_filter(glob(self::ordner() . '/*.json.enc') ?: [], fn($f) => !is_link($f) && filesize($f) < 20000);
        foreach ($dateien as $f) {
            try { $n = self::pruefen(Vorgaenge::oeffnen($k, (string)file_get_contents($f)), $jetzt); } catch (\Throwable) { $n = null; }
            // Ein Anruf, der schon als angenommen gilt, bleibt es (die Datei kann zweimal ankommen)
            if ($n !== null && !isset($liste[$n['id']])) $liste[$n['id']] = $n;
        }
        $paket = Wiedervorlage::paket($k);
        $liste = array_filter($liste, fn($e) => !self::abgelaufen((int)$e['zeit'], $jetzt, $paket));
        uasort($liste, fn($a, $b) => [$a['zeit'], $a['id']] <=> [$b['zeit'], $b['id']]);
        if (count($liste) > self::MAX) $liste = array_slice($liste, -self::MAX, null, true);
        foreach ($liste as $id => $e) if ($e['pruefen'] ?? false) $liste[$id] = self::band($e, $jetzt);
        // Anliegen nur anfassen (entschlüsseln), wenn sich Anrufe oder offene Anliegen geändert haben
        $offen = array_filter($liste, fn($e) => !($e['fertig'] ?? false) && !($e['pruefen'] ?? false) && !($e['wartet'] ?? false));
        $marke = Vorgaenge::offenMarke();
        if ($offen || $marke !== $d['marke']) {
            $liste = self::verbuchen($k, $liste, $paket);
            $marke = Vorgaenge::offenMarke();
        }
        // Gespräche nach draußen gehören nicht in die Liste (Wunsch: nur Anrufer). Verbucht fallen sie weg – außer ein früherer Anruf dieser Nummer
        // wartet noch (Umwandlung der Aufnahme): Er muss wissen, dass inzwischen gesprochen wurde. liste() zeigt sie nie.
        $wartet = [];
        foreach ($liste as $e) if (($e['pruefen'] ?? false) && $e['nummer'] !== '') $wartet[self::key($e['nummer'])] = true;
        $liste = array_filter($liste, fn($e) => $e['art'] !== 'erreicht' || !($e['fertig'] ?? false) || isset($wartet[self::key($e['nummer'])]));
        if ($liste !== $vorher || $marke !== $d['marke']) self::speichern($k, array_values($liste), $marke);
        foreach ($dateien as $f) @unlink($f);           // erst nach dem Speichern: nichts geht verloren
    }

    private static function pruefen(array $n, int $jetzt): ?array {
        $art = (string)($n['art'] ?? '');
        if (($n['format'] ?? 0) !== 1 || !preg_match('/^[0-9a-f]{16}$/D', (string)($n['id'] ?? '')) || !in_array($art, ['angenommen', 'aufgelegt', 'besetzt', 'erreicht'], true)
            || !is_int($n['zeit'] ?? null) || !is_int($n['ende'] ?? null) || $n['zeit'] > $jetzt + 300) return null;
        $nummer = preg_match('/^\+?[0-9]{3,20}$/D', (string)($n['nummer'] ?? '')) ? (string)$n['nummer'] : '';
        return ['id' => $n['id'], 'zeit' => $n['zeit'], 'ende' => max($n['zeit'], $n['ende']), 'nummer' => $nummer, 'art' => $art,
            'telefon' => preg_match('/^\d{2,8}$/D', (string)($n['telefon'] ?? '')) ? (string)$n['telefon'] : ''] + ($art === 'aufgelegt' ? ['pruefen' => true] : []);
    }

    /** Hat der Anrufer auf Band gesprochen? Kienzlefon legt je Aufnahme einen Vorgang an; stehen am Ende nur leere Aufnahmen darin, war sie leer. */
    private static function band(array $e, int $jetzt): array {
        $spool = Anlage::$data . '/kienzlefon/spool';
        $id = (string)($e['vorgang'] ?? '');
        if ($id === '') {
            $tage = array_unique([date('Ymd', (int)$e['zeit']), date('Ymd', (int)$e['ende'])]);
            foreach ($tage as $tag) foreach (glob("$spool/{recording,queue,processing,ready,error}/{$tag}_*", GLOB_BRACE | GLOB_ONLYDIR) ?: [] as $o) {
                if (!preg_match('/^(\d{8})_(\d{6})_\d{6}$/D', basename($o), $m)) continue;
                $t = (int)strtotime($m[1] . 'T' . $m[2]);
                if ($t < $e['zeit'] - 3 || $t > $e['ende'] + self::ABWARTEN) continue;
                $c = json_decode((string)@file_get_contents($o . '/call.json'), true);
                if (!is_array($c) || self::key((string)($c['telefon'] ?? '')) !== self::key((string)$e['nummer'])) continue;
                $id = basename($o);
                break 2;
            }
        }
        $stand = '';
        if ($id !== '') foreach (['recording', 'queue', 'processing', 'ready', 'error'] as $s) if (is_dir("$spool/$s/$id")) { $stand = $s; break; }
        if ($stand === '' && $id !== '' && Vorgaenge::ort($id) !== null) $stand = 'ready';
        if ($stand === '') {                            // keine Aufnahme (oder leer verworfen): aufgelegt
            unset($e['vorgang']);
            $e['art'] = 'aufgelegt';
            if ($jetzt >= $e['ende'] + self::ABWARTEN) unset($e['pruefen']);
            return $e;
        }
        if ($stand === 'recording') return $e;          // gleich entscheidet sich, ob etwas darauf ist
        $e = ['art' => 'band', 'vorgang' => $id] + $e;
        if ($stand === 'queue' || $stand === 'processing') return $e;
        unset($e['pruefen']);
        if ($stand === 'ready' && Vorgaenge::ort($id) === null) {
            $c = json_decode((string)@file_get_contents("$spool/ready/$id/call.json"), true);
            $ton = (array)($c['_kienzlefon']['audio'] ?? []);
            if ($ton === [] || array_filter($ton, fn($a) => ($a['status'] ?? '') !== 'empty') === []) { $e['art'] = 'leer'; unset($e['vorgang']); }
        }
        return $e;
    }

    /**
     * Wem gehört ein Anliegen? keys = Nummern, rid = sicher zugeordneter Patient (0 = keiner), fremd = es nennt einen Namen, der sich nicht zuordnen
     * lässt (dann kann die Nummer jemand anderem gehören, z. B. Mutter ruft für ihr Kind an).
     */
    private static function wem(\PraxisherzModul $k, array $v): array {
        $d = (array)$v['daten'];
        $w = static fn(string $f): string => is_scalar($d[$f] ?? null) ? trim((string)$d[$f]) : '';
        $p = Vorgaenge::gewaehlt($k, $v);
        $name = trim($w('vorname') . $w('nachname'));
        $name = in_array($name, ['', 'unbekannt', Vorgaenge::OHNE_TEXT], true) ? '' : $name;
        if ($p === null && $v['typ'] === 'aufgelegt') {
            $l = self::leute($w('telefon'));             // nur eine Nummer: der Patient ist es, wenn sie niemandem sonst gehört
            if (count($l) === 1 && $l[0]['art'] === 'patient') $p = $l[0];
        } elseif ($p === null) {
            $t = Verzeichnis::zumAnliegen($d);
            $z = Verzeichnis::zuordnen($t)['p'];
            if ($z !== null && $z['sicher']) $p = $z;
        }
        return ['keys' => array_values(array_filter(array_unique([self::key($w('telefon')), self::key($w('id'))]))), 'rid' => (int)($p['rid'] ?? 0), 'fremd' => $p === null && $name !== ''];
    }

    /**
     * Gehört ein Anruf dieser Nummer zu diesem Anliegen? „ja“ nur bei eindeutigem Patienten oder gleicher (niemandem oder nur ihm gehörender) Nummer;
     * „vielleicht“ bei Familien, Einrichtungen und fremden Namen; sonst ''.
     */
    private static function passt(string $key, array $leute, array $wem): string {
        $gleich = $key !== '' && in_array($key, $wem['keys'], true);
        if (count($leute) === 0) return $gleich ? 'ja' : '';
        if (count($leute) === 1 && $leute[0]['art'] === 'patient') {
            if ($wem['rid'] === (int)$leute[0]['rid']) return 'ja';
            if (!$gleich) return '';
            return $wem['rid'] !== 0 || $wem['fremd'] ? 'vielleicht' : 'ja';
        }
        return $gleich || in_array($wem['rid'], array_map(fn($p) => (int)$p['rid'], array_filter($leute, fn($p) => $p['art'] === 'patient')), true) ? 'vielleicht' : '';
    }

    /** @var array<string, list<array>> Einträge des Verzeichnisses je Nummer (nur dieser Aufruf) */
    private static array $leute = [];
    private static function leute(string $nummer): array { return self::$leute[$nummer] ??= $nummer === '' ? [] : Verzeichnis::alleNachNummer($nummer, 10); }

    private static function verbuchen(\PraxisherzModul $k, array $liste, ?array $paket): array {
        self::$leute = [];
        $e = self::einstellungen();
        $auf = $andere = [];
        foreach (Vorgaenge::offene($k) as $v) {
            $x = $v + ['wem' => self::wem($k, $v)];
            if ($v['typ'] === 'aufgelegt') $auf[$v['id']] = $x; else $andere[$v['id']] = $x;
        }
        $reden = array_filter($liste, fn($x) => in_array($x['art'], ['angenommen', 'erreicht'], true) && $x['nummer'] !== '');
        /** Zeit des letzten Gesprächs mit dieser Nummer nach $ab (0 = keins) */
        $gesprochen = static function (string $key, int $ab) use ($reden): ?array {
            $t = null;
            foreach ($reden as $x) if ($x['zeit'] >= $ab && self::key($x['nummer']) === $key) $t = $x;
            return $t;
        };
        foreach ($liste as $id => $x) {
            if (($x['fertig'] ?? false) || ($x['pruefen'] ?? false) || in_array($x['art'], ['angenommen', 'erreicht'], true)) continue;
            $key = self::key($x['nummer']);
            if ($key === '' || !in_array($x['art'], self::OHNE_GESPRAECH, true) || $gesprochen($key, (int)$x['zeit']) !== null) { $liste[$id]['fertig'] = true; continue; }
            $leute = self::leute($x['nummer']);
            // 1. Schon ein Eintrag „Hat aufgelegt“ dieser Nummer oder dieses Patienten
            $ziel = '';
            foreach ($auf as $aid => $a) if (in_array($key, $a['wem']['keys'], true) || (count($leute) === 1 && $leute[0]['art'] === 'patient' && $a['wem']['rid'] === (int)$leute[0]['rid'])) $ziel = $aid;
            // 2. Ein anderes offenes Anliegen (Homepage, E-Mail, Band …) desselben Patienten
            if ($ziel === '') foreach ($andere as $aid => $a) if (self::passt($key, $leute, $a['wem']) === 'ja') $ziel = $aid;
            if ($ziel !== '') {
                Vorgaenge::anrufDazu($ziel, [$id => (int)$x['zeit']]);
                $liste[$id]['fertig'] = true;
                continue;
            }
            $kurz = $x['art'] === 'aufgelegt' && $x['ende'] - $x['zeit'] < self::KURZ;
            $weitere = $kurz ? count(array_filter($liste, fn($y) => $y['id'] !== $id && !($y['gesprochen'] ?? false) && in_array($y['art'], self::OHNE_GESPRAECH, true) && self::key($y['nummer']) === $key)) : 0;
            if ($kurz && $weitere === 0) { $liste[$id]['wartet'] = true; continue; }   // vielleicht verwählt: bleibt offen, bis dieselbe Nummer noch einmal anruft
            if (!$e['an'] || (!$e['zu'] && $x['art'] !== 'leer' && !self::telefonzeit((int)$x['zeit'], $paket))) { $liste[$id]['fertig'] = true; continue; }
            $neu = Vorgaenge::aufgelegtAnlegen($k, $x['nummer'], (int)$x['zeit'], $x['art'] === 'leer');
            Vorgaenge::anrufDazu($neu, [$id => (int)$x['zeit']]);
            $v = Vorgaenge::eins($k, $neu);
            if ($v !== null) $auf[$neu] = $v + ['wem' => self::wem($k, $v)];
            $liste[$id]['fertig'] = true;
        }
        // 3. Kam später ein richtiges Anliegen desselben Patienten dazu, wandert der Zähler dorthin
        foreach ($auf as $aid => $a) {
            $s = Vorgaenge::stand($aid);
            if ($s['selbst'] !== null || Vorgaenge::inHand($s)) continue;     // von Hand zurückgeholt oder noch in der Hand (Rückfrage, Wiedervorlage): nur der Hinweis „vielleicht gleiches Anliegen“
            foreach ($andere as $zid => $z) {
                $nr = (string)($a['daten']['telefon'] ?? '');
                if (self::passt(self::key($nr), self::leute($nr), $z['wem']) !== 'ja') continue;
                Vorgaenge::zusammenlegen($aid, $zid);
                unset($auf[$aid]);
                break;
            }
        }
        // 4. Gespräch zustande gekommen: „Hat aufgelegt“ erledigt sich, an anderen Anliegen steht es dabei
        foreach ($reden as $id => $x) {
            if ($x['fertig'] ?? false) continue;
            $key = self::key($x['nummer']);
            // frühere Anrufe dieser Nummer sind damit besprochen: Ein späteres kurzes Auflegen zählt nicht mit ihnen zusammen
            foreach ($liste as $y) if ($y['zeit'] <= $x['zeit'] && in_array($y['art'], self::OHNE_GESPRAECH, true) && self::key($y['nummer']) === $key) $liste[$y['id']]['gesprochen'] = true;
            $leute = self::leute($x['nummer']);
            $rid = count($leute) === 1 && $leute[0]['art'] === 'patient' ? (int)$leute[0]['rid'] : 0;
            foreach ($auf + $andere as $aid => $a) {
                if (!in_array($key, $a['wem']['keys'], true) && ($rid === 0 || $a['wem']['rid'] !== $rid)) continue;
                Vorgaenge::gesprochen($aid, (int)$x['zeit'], $x['art'], $x['telefon']);
            }
            $liste[$id]['fertig'] = true;
        }
        self::$leute = [];
        return $liste;
    }

    /** Offene Anliegen, die vielleicht zum selben Anruf gehören (nur Hinweis, nie von selbst zusammengelegt). @return list<array> höchstens 3 */
    public static function vielleicht(\PraxisherzModul $k, array $v): array {
        if (($v['ort'] ?? '') !== 'offen' || isset($v['fehler'])) return [];
        self::$leute = [];
        $auf = $v['typ'] === 'aufgelegt';
        if (!$auf && !Vorgaenge::aufgelegtDa()) return [];
        $aus = [];
        $ich = $auf ? null : self::wem($k, $v);
        $nr = (string)($v['daten']['telefon'] ?? '');
        foreach (Vorgaenge::offene($k) as $a) {
            if ($a['id'] === $v['id'] || ($a['typ'] === 'aufgelegt') === $auf) continue;
            $anr = (string)($a['daten']['telefon'] ?? '');
            if (($auf ? self::passt(self::key($nr), self::leute($nr), self::wem($k, $a)) : self::passt(self::key($anr), self::leute($anr), $ich)) !== '') $aus[] = $a;
        }
        return array_slice($aus, 0, 3);
    }

    /** Uhrzeit eines Anrufs wie überall: „09:32“, „gestern 09:32“, „03.12. 09:32“. */
    public static function wann(int $t): string { return (string)preg_replace('/^heute /', '', Ansicht::wann($t)); }

    /** „3-mal angerufen, zuletzt 09:32“ bzw. „hat zusätzlich 2-mal angerufen, zuletzt 9:32“ ('' ohne Anrufe). */
    public static function zaehlText(array $stand, bool $eigen): string {
        $a = $stand['anrufe'] ?? null;
        if (!is_array($a) || !$a['k']) return '';
        $n = count($a['k']);
        $t = max($a['k']);
        $wann = self::wann($t);
        if ($eigen) return $n === 1 ? 'einmal angerufen, ' . $wann : $n . '-mal angerufen, zuletzt ' . $wann;
        return 'hat zusätzlich ' . ($n === 1 ? 'einmal angerufen, ' : $n . '-mal angerufen, zuletzt ') . $wann;
    }

    // ---- Anzeige: wer ist das? --------------------------------------------------------------------------------------
    /** @return array{name:string, leute:list<array>} Name nur bei genau einem Eintrag; leute = Patienten mit Patientennummer (für „Akte“, höchstens 3) */
    public static function wer(string $nummer): array {
        $alle = $nummer === '' ? [] : Verzeichnis::alleNachNummer($nummer, 5);
        $pat = array_values(array_filter($alle, fn($p) => $p['art'] === 'patient' && preg_match('/^[1-9][0-9]{0,11}$/D', ltrim((string)$p['nummer'], '0'))));
        return ['name' => count($alle) === 1 ? Verzeichnis::name($alle[0]) : '', 'leute' => count($alle) <= 3 ? $pat : []];
    }

    // ---- Fenster des Praxisherz-Agenten -------------------------------------------------------------------------------
    public const PC_ZEILEN = 40;

    /** Hat die Basis die Anrufer für diesen PC abgeschaltet (Einrichtung → Arbeitsplätze → PCs)? */
    public static function pcAus(string $pc): bool {
        $d = Anrufe::basisPc();
        return in_array($pc, array_map('strval', (array)($d['ohne_anrufer'] ?? [])), true);
    }

    /**
     * Letzte Anrufer für das Fenster am Symbol des Agenten (Starter-Schlüssel, die Basis prüft ihn). Der PC bekommt Name, Uhrzeit und Ergebnis, aber
     * nie eine Patientennummer: Wählen und Akte laufen über die Kennung des Eintrags. Nur für einen PC mit Telefon; '' = kein Eintrag.
     */
    public static function fuerPc(\PraxisherzModul $k, array $cfg, string $pc, ?int $jetzt = null): array {
        $telefon = Anrufe::telefonVonPc($pc);
        if (self::pcAus($pc)) return ['ok' => true, 'an' => false, 'anrufer' => []];
        if ($telefon === '') return ['ok' => true, 'an' => true, 'telefon' => null, 'anrufer' => []];
        self::lauf($k, $jetzt);
        $name = '';
        foreach ((array)($cfg['nebenstellen'] ?? []) as $n) if ((string)$n['nummer'] === $telefon) $name = (string)($n['name'] ?? '');
        $aus = $wer = [];
        foreach (self::liste($k) as $e) {
            if (count($aus) >= self::PC_ZEILEN) break;
            $w = $wer[$e['nummer']] ??= self::wer($e['nummer']);
            $heute = date('Y-m-d', $e['zeit']) === date('Y-m-d', $jetzt ?? time());
            $aus[] = ['id' => $e['id'], 'zeit' => ($heute ? '' : ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)date('N', $e['zeit']) - 1] . ' ') . date('H:i', $e['zeit']),
                'name' => $w['name'] !== '' ? $w['name'] : ($e['nummer'] === '' ? 'Nummer unterdrückt' : $e['nummer']), 'text' => self::ERGEBNIS[$e['art']][0], 'ton' => self::ERGEBNIS[$e['art']][1],
                'waehlen' => $e['nummer'] !== '', 'akten' => array_map(fn($p) => self::akteName($p, count($w['leute']) > 1), $w['leute'])];
        }
        return ['ok' => true, 'an' => true, 'telefon' => ['nummer' => $telefon, 'name' => $name, 'schlange' => Anrufe::schlangeGemerkt($k, $telefon)], 'anrufer' => $aus];
    }

    /** Name zur Auswahl; das Geburtsdatum geht nur mit, wenn man zwischen mehreren Patienten wählen muss. */
    private static function akteName(array $p, bool $mehrere): string {
        $g = $mehrere ? (string)($p['geburt'] ?? '') : '';
        return mb_substr(Verzeichnis::name($p), 0, 60) . (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $g) ? ', ' . date('d.m.Y', (int)strtotime($g)) : '');
    }

    /** Ein Eintrag der Liste zu einer Kennung oder null. */
    public static function eintrag(\PraxisherzModul $k, string $id): ?array {
        foreach (self::liste($k) as $e) if ($e['id'] === $id) return $e;
        return null;
    }

    /**
     * „Akte öffnen“ aus dem Fenster des Agenten: Auftrag an die Basis (Ordner der Verbindung „arbeitsplatz“, akte-<16 Hex>.json), die dem PC den
     * vorhandenen GDT-Auftrag gibt (docs/MODUL-SCHNITTSTELLE.md). Nur Patienten zu einem Anrufer der Tagesliste.
     */
    public static function akte(\PraxisherzModul $k, string $pc, string $id, int $nr): void {
        if (Anrufe::telefonVonPc($pc) === '' || self::pcAus($pc)) throw new \InvalidArgumentException('Zu diesem PC gehört noch kein Telefon.');
        $e = self::eintrag($k, $id);
        $p = $e !== null ? (self::wer($e['nummer'])['leute'][$nr] ?? null) : null;
        if ($p === null) throw new \InvalidArgumentException('Dieser Anrufer steht nicht mehr in der Liste.');
        $o = Anrufe::basisOrdner();
        if ($o === '') throw new \RuntimeException('Praxisherz kann dem PC gerade nichts schicken.');
        $kennung = bin2hex(random_bytes(8));
        $inhalt = (string)json_encode(['format' => 1, 'art' => 'akte', 'platz' => $pc, 'nummer' => ltrim((string)$p['nummer'], '0'), 'zeit' => time()]);
        if (@file_put_contents("$o/.akte-$kennung.tmp", $inhalt) === false) throw new \RuntimeException('Praxisherz kann dem PC gerade nichts schicken.');
        @chmod("$o/.akte-$kennung.tmp", 0640);
        rename("$o/.akte-$kennung.tmp", "$o/akte-$kennung.json");
    }
}
