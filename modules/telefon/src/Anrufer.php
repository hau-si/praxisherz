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
 * erledigt sich der Eintrag selbst. „Rückruf zugesagt“ (Taste in der Warteschlange, lib/kzf_rueckruf.py) ist derselbe Eintrag mit einer Zusage: Er
 * erscheint immer, bleibt über das Tagesende hinaus und geht nie von selbst in ein anderes Anliegen. Alles andere löscht ihn das Tagesende (tagesende(), Wunsch des Nutzers 22.12.2026). Diese Schritte stehen nur im Stand des Anliegens, nie unter „Bearbeitung“ (dort nur, was Personen getan haben).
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
        'band' => ['auf Band gesprochen', 'grau'], 'leer' => ['Aufnahme leer', 'rot'], 'rueckruf' => ['Rückruf zugesagt', 'rot']];
    private const OHNE_GESPRAECH = ['aufgelegt', 'besetzt', 'leer', 'rueckruf'];
    private const ZWECK = 'anrufliste';

    private static function ordner(): string { return Anlage::$data . '/anrufliste'; }
    private static function datei(): string { return Anlage::$data . '/anrufliste.enc'; }

    // ---- Einstellung (Haken) ----------------------------------------------------------------------------------------
    /**
     * an = „Hat aufgelegt“ als Anliegen (Vorgabe an); zu = auch außerhalb der Telefonzeiten (Vorgabe aus); mehrfach = erst, wenn dieselbe Nummer
     * mehrmals vergeblich anruft (Vorgabe an, Wunsch des Nutzers 22.12.2026: Bei den Anliegen steht nur Wichtiges).
     * @return array{an:bool, zu:bool, mehrfach:bool}
     */
    public static function einstellungen(): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/rueckrufliste.json'), true);
        return ['an' => !is_array($d) || ($d['an'] ?? true) !== false, 'zu' => is_array($d) && ($d['zu'] ?? false) === true, 'mehrfach' => !is_array($d) || ($d['mehrfach'] ?? true) !== false];
    }
    public static function einstellungenSpeichern(bool $an, bool $zu, bool $mehrfach = true): void {
        Anlage::atomar(Anlage::$data . '/rueckrufliste.json', (string)json_encode(['an' => $an, 'zu' => $zu, 'mehrfach' => $mehrfach]), 0600);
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

    /** Vergleichsschlüssel einer Nummer ('' = unterdrückt oder unbekannt). */
    public static function schluessel(string $nummer): string { return self::key($nummer); }

    /** Gehört die Nummer genau diesem Patienten (niemandem sonst im Verzeichnis)? */
    public static function nurVon(string $nummer, int $rid): bool {
        $l = Verzeichnis::alleNachNummer($nummer, 2);
        return count($l) === 1 && $l[0]['art'] === 'patient' && (int)$l[0]['rid'] === $rid;
    }

    /** Anrufe, die gleich aus der Tagesliste fallen, als Kurzzeile behalten – nur, wenn die Nummer genau einem Patienten gehört. Stört die Liste nie. */
    private static function behalten(\PraxisherzModul $k, array $weg): void {
        if (Kurzverlauf::monate() === 0) return;
        try {
            foreach ($weg as $e) {
                if ($e['nummer'] === '' || $e['art'] === 'erreicht' || isset($e['vorgang'])) continue;      // auf Band gesprochen: Dazu gibt es ein Anliegen
                $l = Verzeichnis::alleNachNummer((string)$e['nummer'], 2);
                if (count($l) !== 1 || $l[0]['art'] !== 'patient') continue;
                Kurzverlauf::merken($k, 'a:' . $e['id'], ['nummer' => (string)$l[0]['nummer'], 'vorname' => (string)$l[0]['vorname'], 'nachname' => (string)$l[0]['nachname'], 'geburtsdatum' => (string)$l[0]['geburt']],
                    (int)$e['zeit'], ['art' => 'anruf', 'stand' => (string)$e['art'], 'wer' => Uebersicht::telefonName((string)$e['telefon'])]);
            }
        } catch (\Throwable $x) { error_log('telefon: Kurzverlauf: ' . get_class($x)); }
    }

    /** Fällt ein Anruf vom Zeitpunkt $t jetzt weg (Abend des nächsten Praxistags vorbei)? */
    public static function abgelaufen(int $t, int $jetzt, ?array $paket): bool {
        $weg = Wiedervorlage::naechster($paket, date('Y-m-d', $t));
        return $jetzt >= (int)strtotime($weg . ' ' . self::LOESCHEN_AB . ':00:00');
    }

    /**
     * Wann ein Eintrag „Hat aufgelegt“ vom Zeitpunkt $t wegfällt: um Mitternacht. Kam der Anruf erst nach der letzten Telefonzeit des Tages, hätte ihn
     * niemand mehr gesehen – dann um Mitternacht nach dem nächsten Praxistag.
     */
    public static function tagesende(int $t, ?array $paket): int {
        $tag = date('Y-m-d', $t);
        $besetzt = $paket === null || array_filter((array)($paket['woche']['telefon'] ?? [])) === [];
        for ($x = $t; !$besetzt && date('Y-m-d', $x) === $tag; $x += 300) $besetzt = self::telefonzeit($x, $paket);
        if (!$besetzt) $tag = Wiedervorlage::naechster($paket, $tag);
        return (int)strtotime($tag . ' +1 day 00:00:00');
    }

    /** Rückrufliste am Tagesende leeren: in den Papierkorb (7 Tage), außer an einem Eintrag hängt noch eine Rückfrage oder Wiedervorlage. */
    private static function aufraeumen(int $jetzt, ?array $paket): void {
        foreach (Vorgaenge::aufgelegtIds() as $id) {
            $s = Vorgaenge::stand($id);
            if (Vorgaenge::inHand($s) || Vorgaenge::rueckruf($s) > 0) continue;       // zugesagt ist zugesagt
            $k = $s['anrufe']['k'] ?? [];
            $t = $k ? max($k) : (int)strtotime(substr($id, 0, 8) . 'T' . substr($id, 9, 6));
            if ($s['selbst'] !== null) $t = max($t, Vorgaenge::bewegt($id));   // von Hand zurückgeholt: gilt bis zum Ende dieses Tages
            if ($jetzt >= self::tagesende($t, $paket)) Vorgaenge::tagesende($id, $jetzt);
        }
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
        Vorgaenge::einsammeln();                       // Text oder „leer“ vom Worker zuerst übernehmen, dann erst über „auf Band“ entscheiden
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
        $weg = array_filter($liste, fn($e) => self::abgelaufen((int)$e['zeit'], $jetzt, $paket));
        if ($weg) self::behalten($k, $weg);
        $liste = array_diff_key($liste, $weg);
        uasort($liste, fn($a, $b) => [$a['zeit'], $a['id']] <=> [$b['zeit'], $b['id']]);
        if (count($liste) > self::MAX) $liste = array_slice($liste, -self::MAX, null, true);
        foreach ($liste as $id => $e) if ($e['pruefen'] ?? false) $liste[$id] = self::band($e, $jetzt);
        self::aufraeumen($jetzt, $paket);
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
        if (($n['format'] ?? 0) !== 1 || !preg_match('/^[0-9a-f]{16}$/D', (string)($n['id'] ?? '')) || !in_array($art, ['angenommen', 'aufgelegt', 'besetzt', 'erreicht', 'rueckruf'], true)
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
        if ($stand === 'recording' && Vorgaenge::ort($id) === null) return $e;          // gleich entscheidet sich, ob etwas darauf ist
        if (($stand === 'queue' || $stand === 'processing') && Vorgaenge::ort($id) === null && Vorgaenge::ohneTon("$spool/$stand/$id")) {
            unset($e['pruefen'], $e['vorgang']);        // gleich wieder aufgelegt: wird kein Anliegen, also zurückrufen – auch wenn die Umwandlung steht
            return ['art' => 'leer'] + $e;
        }
        $e = ['art' => 'band', 'vorgang' => $id] + $e;
        if ($stand === 'queue' || $stand === 'processing' || (Vorgaenge::ort($id) !== null && Vorgaenge::stand($id)['umwandlung'] === 'folgt')) return $e;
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
     * lässt (dann kann die Nummer jemand anderem gehören, z. B. Mutter ruft für ihr Kind an), folgt = der Name kommt erst noch mit dem Text der Aufnahme.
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
        return ['keys' => array_values(array_filter(array_unique([self::key($w('telefon')), self::key($w('id'))]))), 'rid' => (int)($p['rid'] ?? 0), 'fremd' => $p === null && $name !== '',
            'folgt' => $p === null && $name === '' && ($v['stand']['umwandlung'] ?? null) === 'folgt'];
    }

    /**
     * Gehört ein Anruf dieser Nummer zu diesem Anliegen? „ja“ nur bei eindeutigem Patienten oder gleicher (niemandem oder nur ihm gehörender) Nummer;
     * „vielleicht“ bei Familien, Einrichtungen, fremden Namen und solange der Name noch in Text umgewandelt wird; sonst ''.
     */
    private static function passt(string $key, array $leute, array $wem): string {
        $gleich = $key !== '' && in_array($key, $wem['keys'], true);
        if ($gleich && $wem['folgt']) return 'vielleicht';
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

    /** Nummer mehrerer Menschen: mehr als ein Eintrag im Verzeichnis oder ein fester Eintrag (Pflegeheim, Praxis, Firma). */
    private static function geteilt(array $leute): bool { return count($leute) > 1 || ($leute && $leute[0]['art'] !== 'patient'); }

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
            $leute = self::leute($x['nummer']);
            $zusage = $x['art'] === 'rueckruf';
            $ab = (int)$x[$zusage ? 'ende' : 'zeit'];      // Zusage: ab dem Tastendruck, nicht ab dem Beginn des Wartens – solange er wartet, kann nur jemand anderes durchkommen
            if ($key === '' || !in_array($x['art'], self::OHNE_GESPRAECH, true) || ($gesprochen($key, $ab) !== null && !($zusage && self::geteilt($leute)))) { $liste[$id]['fertig'] = true; continue; }
            // 1. Schon ein Eintrag „Hat aufgelegt“ dieser Nummer oder dieses Patienten
            $ziel = '';
            foreach ($auf as $aid => $a) if (in_array($key, $a['wem']['keys'], true) || (count($leute) === 1 && $leute[0]['art'] === 'patient' && $a['wem']['rid'] === (int)$leute[0]['rid'])) $ziel = $aid;
            // Zugesagter Rückruf: nicht in einen Eintrag, den schon jemand in der Hand hat oder der auf später liegt – sonst sähe ihn niemand unter „Neu“
            if ($zusage && $ziel !== '' && Vorgaenge::rueckruf($s = Vorgaenge::stand($ziel)) === 0 && ($s['status'] !== 'neu' || $s['wv'] !== null)) $ziel = '';
            // 2. Ein anderes offenes Anliegen (Homepage, E-Mail, Band …) desselben Patienten
            if ($ziel === '' && !$zusage) foreach ($andere as $aid => $a) if (self::passt($key, $leute, $a['wem']) === 'ja') $ziel = $aid;
            if ($ziel !== '') {
                Vorgaenge::anrufDazu($ziel, [$id => $ab], $zusage ? $ab : 0);
                $liste[$id]['fertig'] = true;
                continue;
            }
            $kurz = $x['art'] === 'aufgelegt' && $x['ende'] - $x['zeit'] < self::KURZ;
            $einzeln = !$zusage && ($kurz || $e['mehrfach']);
            // schon dazwischen miteinander gesprochen? Dann zählt der frühere Anruf nicht mehr mit
            $geredet = static fn(array $y): bool => array_filter($reden, fn($r) => self::key($r['nummer']) === $key && $r['zeit'] >= min($x['zeit'], $y['zeit']) && $r['zeit'] <= max($x['zeit'], $y['zeit'])) !== [];
            $weitere = $einzeln ? count(array_filter($liste, fn($y) => $y['id'] !== $id && !($y['gesprochen'] ?? false) && in_array($y['art'], self::OHNE_GESPRAECH, true) && self::key($y['nummer']) === $key && !$geredet($y))) : 0;
            if ($einzeln && $weitere === 0) { $liste[$id]['wartet'] = true; continue; }   // einmal angerufen (oder verwählt): bleibt offen, bis dieselbe Nummer noch einmal anruft
            if (!$zusage && (!$e['an'] || (!$e['zu'] && $x['art'] !== 'leer' && !self::telefonzeit((int)$x['zeit'], $paket)))) { $liste[$id]['fertig'] = true; continue; }
            $neu = Vorgaenge::aufgelegtAnlegen($k, $x['nummer'], (int)$x['zeit'], $x['art'] === 'leer');
            Vorgaenge::anrufDazu($neu, [$id => $ab], $zusage ? $ab : 0);
            $v = Vorgaenge::eins($k, $neu);
            if ($v !== null) $auf[$neu] = $v + ['wem' => self::wem($k, $v)];
            $liste[$id]['fertig'] = true;
        }
        // 3. Kam später ein richtiges Anliegen desselben Patienten dazu, wandert der Zähler dorthin
        foreach ($auf as $aid => $a) {
            $s = Vorgaenge::stand($aid);
            if ($s['selbst'] !== null || Vorgaenge::inHand($s) || Vorgaenge::rueckruf($s) > 0) continue;     // von Hand zurückgeholt, Rückruf zugesagt oder noch in der Hand (Rückfrage, Wiedervorlage): nur der Hinweis „vielleicht gleiches Anliegen“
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
                // Zusage an einer Nummer mehrerer Menschen (Heim, Familie, Firma): Wer da gesprochen hat, weiß niemand – nur ein Hinweis, die Zusage bleibt offen
                if (self::geteilt($leute) && Vorgaenge::rueckruf(Vorgaenge::stand($aid)) > 0) { Vorgaenge::vielleichtGesprochen($aid, (int)$x['zeit']); continue; }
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
    /**
     * @return array{name:string, fuer:string, leute:list<array>, patienten:list<array>} Name nur bei genau einem Eintrag; leute = Patienten mit Patientennummer (für „Akte“,
     * höchstens 3); patienten = dieselben an gleicher Stelle, danach die ohne Patientennummer (nur „In Praxisherz öffnen“). Gehört die Nummer nur einer
     * Auskunftsperson, ist name ihr Name, fuer = „für Mustermann, Max“ und die Patienten sind die, für die sie anrufen darf.
     */
    public static function wer(string $nummer): array {
        $alle = $nummer === '' ? [] : Verzeichnis::alleNachNummer($nummer, 5);
        $ausk = $alle ? [] : Verzeichnis::auskunft($nummer, 50);
        if ($ausk) $alle = array_column($ausk, 'patient');
        $mit = $ohne = [];
        foreach (count($alle) <= 3 ? $alle : [] as $p) {
            if ($p['art'] !== 'patient') continue;
            if (preg_match('/^[1-9][0-9]{0,11}$/D', ltrim((string)$p['nummer'], '0'))) $mit[] = $p; else $ohne[] = $p;
        }
        $fuer = $ausk ? 'für ' . (count($alle) === 1 ? Verzeichnis::name($alle[0]) . ($ausk[0]['umfang'] === 'termine' ? ', Auskunft nur zu Terminen und Rezepten' : '') : count($alle) . ' Patienten') : '';
        return ['name' => $ausk ? Verzeichnis::auskunftName($ausk) : (count($alle) === 1 ? Verzeichnis::name($alle[0]) : ''), 'fuer' => $fuer, 'leute' => $mit, 'patienten' => [...$mit, ...$ohne]];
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
        if ($telefon === '' && !self::pcAus($pc)) return ['ok' => true, 'an' => true, 'telefon' => null, 'anrufer' => []];
        $name = '';
        foreach ((array)($cfg['nebenstellen'] ?? []) as $n) if ((string)$n['nummer'] === $telefon) $name = (string)($n['name'] ?? '');
        $apparat = $telefon === '' ? null : ['nummer' => $telefon, 'name' => $name, 'schlange' => Anrufe::schlangeGemerkt($k, $telefon)];
        // Der Rechner selbst ist das Telefon: „nicht verbunden“ heißt dann nur, dass das Telefonfenster zu ist (Meldung des Nutzers 23.12.2026)
        if ($apparat && $apparat['schlange'] === 'getrennt' && PcTelefon::istPc($cfg, $telefon) && !PcTelefon::offen($telefon)) $apparat = ['name' => 'Telefonfenster ist nicht geöffnet', 'schlange' => ''] + $apparat;
        if (self::pcAus($pc)) return ['ok' => true, 'an' => false, 'telefon' => $apparat, 'anrufer' => []];     // ohne Liste bleibt der Schalter der Warteschlange
        self::lauf($k, $jetzt);
        $aus = $wer = [];
        $gdt = Anrufe::basisOrdner() !== '';      // Weg zur Akte: Auftrag an die Basis (akte())
        foreach (self::liste($k) as $e) {
            if (count($aus) >= self::PC_ZEILEN) break;
            $w = $wer[$e['nummer']] ??= self::wer($e['nummer']);
            $heute = date('Y-m-d', $e['zeit']) === date('Y-m-d', $jetzt ?? time());
            $aus[] = ['id' => $e['id'], 'zeit' => ($heute ? '' : ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)date('N', $e['zeit']) - 1] . ' ') . date('H:i', $e['zeit']),
                'name' => $w['name'] !== '' ? $w['name'] . ($w['fuer'] !== '' ? ' ' . $w['fuer'] : '') : ($e['nummer'] === '' ? 'Nummer unterdrückt' : $e['nummer']), 'text' => self::ERGEBNIS[$e['art']][0], 'ton' => self::ERGEBNIS[$e['art']][1],
                // akten: ältere Agents (nur Akte); patienten: „In T2med öffnen“ (t2med) und „In Praxisherz öffnen“, gleiche Stelle wie in akten
                'waehlen' => $e['nummer'] !== '', 'akten' => array_map(fn($p) => self::akteName($p, count($w['leute']) > 1), $w['leute']),
                'patienten' => array_map(fn($p, $i) => ['name' => self::akteName($p, count($w['patienten']) > 1), 't2med' => $gdt && $i < count($w['leute']), 'pruef' => self::pruef($e['id'], $p)], $w['patienten'], array_keys($w['patienten']))];
        }
        return ['ok' => true, 'an' => true, 'telefon' => $apparat, 'anrufer' => $aus];
    }

    /** Name zur Auswahl; das Geburtsdatum geht nur mit, wenn man zwischen mehreren Patienten wählen muss. */
    private static function akteName(array $p, bool $mehrere): string {
        $g = $mehrere ? (string)($p['geburt'] ?? '') : '';
        return mb_substr(Verzeichnis::name($p), 0, 60) . (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $g) ? ', ' . date('d.m.Y', (int)strtotime($g)) : '');
    }

    /**
     * Prüfwert zu einem Namen am PC: Kommt er beim Klick zurück, ist genau der angezeigte Patient gemeint – auch wenn sich das Verzeichnis inzwischen geändert
     * hat. Mit eigenem Schlüssel, damit sich am PC keine Nummer daraus zurückrechnen lässt.
     */
    private static function pruef(string $id, array $p): string { return substr(hash_hmac('sha256', $id . '|' . (int)$p['rid'], self::pcSchluessel()), 0, 16); }

    private static function pcSchluessel(): string {
        $datei = Anlage::$data . '/anrufer.key';
        $key = trim((string)@file_get_contents($datei));
        if (!preg_match('/^[0-9a-f]{64}$/D', $key)) {
            $key = Anlage::gesperrt('anruferschluessel', static function () use ($datei): string {
                $da = trim((string)@file_get_contents($datei));     // ein gleichzeitiger Aufruf war schneller
                if (preg_match('/^[0-9a-f]{64}$/D', $da)) return $da;
                $neu = bin2hex(random_bytes(32));
                Anlage::atomar($datei, $neu, 0600);
                return $neu;
            });
        }
        return $key;
    }

    // ---- Eine Nummer, mehrere Patienten: wer steht oben? ------------------------------------------------------------------
    private const WAHL_MAX = 3000;
    private static function wahlDatei(): string { return Anlage::$data . '/nummer-wahl.json'; }
    /** Prüfwert einer Nummer (gleich zuletzt_gewaehlt in lib/telefon-ereignisse): In der Datei stehen weder Nummern noch Namen. */
    private static function wahlKey(string $nummer): string { return ($key = self::key($nummer)) === '' ? '' : substr(hash_hmac('sha256', 'wahl|' . $key, self::pcSchluessel()), 0, 32); }
    private static function wahlen(): array {
        $d = json_decode((string)@file_get_contents(self::wahlDatei()), true);
        return is_array($d) ? array_filter($d, static fn($x): bool => is_array($x) && is_int($x[0] ?? null) && is_int($x[1] ?? null)) : [];
    }

    /** Jemand hat bei dieser Nummer einen von mehreren Patienten gewählt: Er steht beim nächsten Anruf oben. Nur Patienten, die diese Nummer haben. */
    public static function wahlMerken(string $nummer, int $rid): void {
        try {
            if ($rid <= 0 || ($key = self::wahlKey($nummer)) === '') return;
            $leute = array_filter(Verzeichnis::alleNachNummer($nummer, 50), static fn(array $p): bool => $p['art'] === 'patient');
            if (count($leute) < 2 || !in_array($rid, array_map(static fn(array $p): int => (int)$p['rid'], $leute), true)) return;
            Anlage::gesperrt('nummerwahl', static function () use ($key, $rid): void {
                $d = [$key => [$rid, time()]] + self::wahlen();
                uasort($d, static fn(array $a, array $b): int => $b[1] <=> $a[1]);
                Anlage::atomar(self::wahlDatei(), (string)json_encode((object)array_slice($d, 0, self::WAHL_MAX, true)), 0600);
            });
        } catch (\Throwable $e) { error_log('telefon: Wahl zur Nummer: ' . get_class($e)); }     // nur Bequemlichkeit: stört nie
    }

    /** Patienten einer Nummer für die Auswahl: erst mit offenem Anliegen, dann der zuletzt gewählte, sonst nach Namen. @param list<array> $leute @return list<array> */
    public static function sortiert(\PraxisherzModul $k, string $nummer, array $leute): array {
        if (count($leute) < 2) return $leute;
        $offen = [];
        if ($k->recht('vorgaenge')) {
            Vorgaenge::einsammeln();
            self::$leute = [];
            foreach (Vorgaenge::offene($k) as $v) $offen[self::wem($k, $v)['rid']] = true;
        }
        $zuletzt = self::wahlen()[self::wahlKey($nummer)][0] ?? 0;
        usort($leute, static fn(array $a, array $b): int => [!isset($offen[(int)$a['rid']]), (int)$a['rid'] !== $zuletzt] <=> [!isset($offen[(int)$b['rid']]), (int)$b['rid'] !== $zuletzt]);
        return $leute;
    }

    /** Der am PC gewählte Patient: nach Prüfwert; ohne (ältere Agents) nach der Stelle in der Liste. @param list<array> $liste */
    private static function gewaehlt(array $e, array $liste, int $nr, string $pruef): array {
        if ($pruef === '') $p = $liste[$nr] ?? null;
        else { $p = null; foreach ($liste as $x) if (hash_equals(self::pruef($e['id'], $x), $pruef)) $p = $x; }
        return $p ?? throw new \InvalidArgumentException('Zu diesem Anrufer hat sich etwas geändert. Bitte das Fenster noch einmal öffnen und neu wählen.');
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
    public static function akte(\PraxisherzModul $k, string $pc, string $id, int $nr, string $pruef = ''): void {
        if (Anrufe::telefonVonPc($pc) === '') throw new \InvalidArgumentException('Zu diesem PC gehört noch kein Telefon.');
        $rid = self::klingelt($pc, $id, $nr, time());
        if ($rid !== null) {                // Fenster „Anruf“ mit Liste: der gerade laufende Anruf an diesem PC
            $p = $rid > 0 ? Verzeichnis::eintrag($rid) : null;
            if ($p === null || $p['art'] !== 'patient' || !preg_match('/^[1-9][0-9]{0,11}$/D', ltrim((string)$p['nummer'], '0'))) throw new \InvalidArgumentException('Diesen Patienten kann T2med nicht öffnen.');
        } else {
            if (self::pcAus($pc)) throw new \InvalidArgumentException('An diesem PC sind die letzten Anrufer ausgeschaltet.');
            $e = self::eintrag($k, $id);
            if ($e === null) throw new \InvalidArgumentException('Dieser Anrufer steht nicht mehr in der Liste.');
            $p = self::gewaehlt($e, self::wer($e['nummer'])['leute'], $nr, $pruef);
        }
        $o = Anrufe::basisOrdner();
        if ($o === '') throw new \RuntimeException('Praxisherz kann dem PC gerade nichts schicken.');
        $kennung = bin2hex(random_bytes(8));
        $inhalt = (string)json_encode(['format' => 1, 'art' => 'akte', 'platz' => $pc, 'nummer' => ltrim((string)$p['nummer'], '0'), 'zeit' => time()]);
        if (@file_put_contents("$o/.akte-$kennung.tmp", $inhalt) === false) throw new \RuntimeException('Praxisherz kann dem PC gerade nichts schicken.');
        @chmod("$o/.akte-$kennung.tmp", 0640);
        rename("$o/.akte-$kennung.tmp", "$o/akte-$kennung.json");
    }

    // ---- „In Praxisherz öffnen“ aus den Fenstern des Agenten --------------------------------------------------------------
    /** So lange gilt der Link (Sekunden): Der Browser verlangt vielleicht erst die Anmeldung. */
    private const OEFFNEN_FRIST = 600;
    private const OEFFNEN_MAX = 200;
    private static function oeffnenOrdner(): string { return Anlage::$data . '/oeffnen'; }

    /**
     * Klick auf „In Praxisherz öffnen“: $id = Eintrag der Tagesliste oder Kennung des gerade klingelnden Anrufs, $nr = Stelle des Namens, $pruef = sein Prüfwert (nur Liste). Der PC bekommt nur
     * einen Link mit Zufallscode; wer gemeint ist, liegt verschlüsselt hier und wird erst nach der Anmeldung im Browser aufgelöst (oeffnenZiel).
     * @return array{ok:bool, url:string}
     */
    public static function oeffnen(\PraxisherzModul $k, string $pc, string $id, int $nr, string $pruef, string $host, ?int $jetzt = null): array {
        $jetzt ??= time();
        if (Anrufe::telefonVonPc($pc) === '') throw new \InvalidArgumentException('Zu diesem PC gehört noch kein Telefon.');
        if (!preg_match('/^[A-Za-z0-9.-]{1,253}(?::\d{1,5})?$/D', $host)) throw new \RuntimeException('Praxisherz lässt sich gerade nicht öffnen.');
        $rid = self::klingelt($pc, $id, $nr, $jetzt);
        if ($rid === null) {
            if (self::pcAus($pc)) throw new \InvalidArgumentException('An diesem PC sind die letzten Anrufer ausgeschaltet.');
            $e = self::eintrag($k, $id);
            if ($e === null) throw new \InvalidArgumentException('Dieser Anrufer steht nicht mehr in der Liste.');
            $rid = (int)self::gewaehlt($e, self::wer($e['nummer'])['patienten'], $nr, $pruef === '' ? 'fehlt' : $pruef)['rid'];
        }
        if ($rid <= 0) throw new \InvalidArgumentException('Dieser Anrufer steht nicht mehr in der Liste.');
        $o = self::oeffnenOrdner();
        if (!is_dir($o) && !@mkdir($o, 0700) && !is_dir($o)) throw new \RuntimeException('Praxisherz lässt sich gerade nicht öffnen.');
        $dateien = glob($o . '/*.json') ?: [];
        foreach ($dateien as $i => $f) if ((int)@filemtime($f) < $jetzt - self::OEFFNEN_FRIST) { @unlink($f); unset($dateien[$i]); }
        if (count($dateien) >= self::OEFFNEN_MAX) throw new \RuntimeException('Zu viele Aufrufe. Bitte in ein paar Minuten noch einmal versuchen.');
        $code = bin2hex(random_bytes(16));
        Anlage::atomar($o . '/' . hash('sha256', $code) . '.json', $k->verschluesseln((string)json_encode(['rid' => $rid, 'bis' => $jetzt + self::OEFFNEN_FRIST]), 'oeffnen'), 0600);
        return ['ok' => true, 'url' => 'https://' . $host . tf_basis() . '/anrufer/oeffnen/' . $code];     // im Pfad: Beim Umweg über die Anmeldung geht eine Abfrage (?…) verloren
    }

    /** Patient des Anrufs, der gerade am Telefon dieses PCs klingelt oder läuft (Datei von lib/telefon-ereignisse); null = die Kennung gehört nicht dazu. */
    private static function klingelt(string $pc, string $id, int $nr, int $jetzt): ?int {
        $d = self::anrufAmPc($pc, $id, $jetzt);
        if ($d === null) return null;
        $rid = (int)($d['patienten'][$nr]['rid'] ?? 0);
        if ($rid > 0 && count($d['patienten']) > 1) self::wahlMerken((string)$d['nummer'], $rid);
        return $rid;
    }

    /** Der Anruf mit dieser Kennung, der gerade am Telefon dieses PCs klingelt oder läuft (Datei von lib/telefon-ereignisse), oder null. */
    private static function anrufAmPc(string $pc, string $id, int $jetzt): ?array {
        $datei = Anrufe::basisOrdner() . "/$pc.json";
        if (Anrufe::basisOrdner() === '' || $pc === '' || !@is_file($datei) || is_link($datei) || (int)@filesize($datei) > self::ANRUF_BYTES) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['art'] ?? '') === 'anruf' && $id !== '' && in_array($id, [$d['kennung'] ?? '', $d['vorher'] ?? ''], true) && (int)($d['bis'] ?? 0) > $jetzt && is_array($d['patienten'] ?? null) ? $d : null;
    }
    /** Größte Datei eines Anrufs (50 Patienten; gleich Arbeitsplaetze::ANRUF_BYTES der Basis). */
    private const ANRUF_BYTES = 32768;

    /** Annehmen, Ablehnen, Auflegen im Fenster „Anruf“ des Agenten: nur der Anruf, der an diesem PC angezeigt wird, nur am Telefon dieses PCs (Tischtelefon oder der Rechner selbst). */
    public static function telefonTun(\PraxisherzModul $k, array $cfg, string $pc, string $id, string $was): void {
        $n = PcTelefon::fuerAnruf($cfg, $pc) ?? Tischtelefon::nebenstelle($cfg, Anrufe::telefonVonPc($pc)) ?? throw new \InvalidArgumentException('Zu diesem PC gehört kein Telefon.');
        $d = self::anrufAmPc($pc, $id, time()) ?? throw new \InvalidArgumentException('Dieser Anruf ist schon vorbei.');
        Tischtelefon::tun($k, $cfg, $n, $was, (string)($d['anruf'] ?? ''));
    }

    /**
     * Link im Browser (angemeldet): die Übersicht des Patienten – ein offenes Anliegen steht dort ganz oben. Ohne das Recht auf das Verzeichnis führt er zum
     * offenen Anliegen. Die Zielseiten prüfen die Rechte selbst; hier geht es nur darum, niemanden auf eine Fehlerseite zu schicken.
     * @return array{ziel:string, meldung:string} genau eines von beiden ist gefüllt
     */
    public static function oeffnenZiel(\PraxisherzModul $k, string $code, ?int $jetzt = null): array {
        $rid = 0;
        $datei = self::oeffnenOrdner() . '/' . hash('sha256', $code) . '.json';
        if (preg_match('/^[0-9a-f]{32}$/D', $code) && is_file($datei) && !is_link($datei)) {
            try { $d = json_decode($k->entschluesseln(trim((string)@file_get_contents($datei)), 'oeffnen'), true); } catch (\Throwable) { $d = null; }
            if (is_array($d) && (int)($d['bis'] ?? 0) > ($jetzt ?? time())) $rid = (int)($d['rid'] ?? 0);
        }
        if ($rid <= 0) return ['ziel' => '', 'meldung' => 'Dieser Link gilt nicht mehr. Bitte am Symbol neben der Uhr noch einmal „In Praxisherz öffnen“ wählen.'];
        return self::patientZiel($k, $rid);
    }

    /**
     * Seite zu einem Patienten des Verzeichnisses für diese Person (auch für den Aufruf „Patientenübersicht“ aus T2med, Patientenaufruf).
     * @return array{ziel:string, meldung:string} genau eines von beiden ist gefüllt
     */
    public static function patientZiel(\PraxisherzModul $k, int $rid): array {
        if ($k->darfPatienten()) return Verzeichnis::eintrag($rid) === null ? ['ziel' => '', 'meldung' => 'Diesen Patienten gibt es im Verzeichnis nicht mehr.']
            : ['ziel' => '/verwaltung/patienten?id=' . $rid . '&ansicht=uebersicht', 'meldung' => ''];
        $anliegen = $k->recht('vorgaenge') ? self::offenesAnliegen($k, $rid) : '';
        if ($anliegen !== '') return ['ziel' => tf_basis() . '/?id=' . rawurlencode($anliegen), 'meldung' => ''];
        return ['ziel' => '', 'meldung' => ($k->recht('vorgaenge') ? 'Zu diesem Patienten gibt es gerade kein offenes Anliegen. ' : '')
            . 'Für die Seite des Patienten fehlt Ihnen das Recht „Verzeichnis“. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.'];
    }

    /** Offene Anliegen dieses Patienten bzw. ohne Patienten die dieser Nummer, neueste zuerst (Telefonfenster am PC). @return list<array> */
    public static function anliegenZu(\PraxisherzModul $k, int $rid, string $nummer): array {
        Vorgaenge::einsammeln();
        self::$leute = [];
        $key = self::key($nummer);
        $out = [];
        foreach (Vorgaenge::offene($k) as $v) {
            $w = self::wem($k, $v);
            if ($rid > 0 ? $w['rid'] === $rid || ($w['rid'] === 0 && !$w['fremd'] && $key !== '' && in_array($key, $w['keys'], true)) : $key !== '' && $w['rid'] === 0 && in_array($key, $w['keys'], true)) $out[] = $v;
        }
        usort($out, static fn(array $a, array $b): int => strcmp((string)$b['id'], (string)$a['id']));
        return $out;
    }

    /** Offenes Anliegen dieses Patienten: das neueste richtige, sonst „Hat aufgelegt“ ('' = keines). */
    private static function offenesAnliegen(\PraxisherzModul $k, int $rid): string {
        Vorgaenge::einsammeln();
        self::$leute = [];
        $aus = ['', ''];
        foreach (Vorgaenge::offene($k) as $v) if (self::wem($k, $v)['rid'] === $rid) $aus[$v['typ'] === 'aufgelegt' ? 1 : 0] = (string)$v['id'];
        return $aus[0] !== '' ? $aus[0] : $aus[1];
    }
}
