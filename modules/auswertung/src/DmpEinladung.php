<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Einladen zum Kontrolltermin (docs/MODUL-SCHNITTSTELLE.md, „Einladung zum Kontrolltermin“): je Patient eine versiegelte Datei an den Kalender mit Terminart, Fragebogen und Blutabnahme, danach die Auswahl an Praxis → Recall. Die Basis erfährt weder Programm noch Bogen, der Kalender nie das Programm.
 * Terminarten und Bögen kennt das Modul nur aus arten.json (Kalender) und boegen.json (Fragebogen) in den gemeinsamen Austauschordnern; andere Ordner darf es nicht lesen. Ohne Kalender (keine schluessel.json) oder ohne bekannte Terminart geht nur die Auswahl an den Recall. Zurück kommt einladungen.json: Bogen, Termin und Blutabnahme je Patient.
 */
final class DmpEinladung {
    public const BOEGEN = 6;
    /** Vorgabe je Programm: Blutabnahme so viele Tage vorher */
    private const BLUT = ['khk' => [5, 9], 'dm1' => [5, 9], 'dm2' => [5, 9]];
    /** Mit Lungenfunktion am selben Termin */
    private const LUNGE = ['asthma', 'copd'];
    /** Titel der mitgelieferten Muster im Modul Fragebogen */
    private const MUSTER = ['asthma' => 'DMP Asthma', 'copd' => 'DMP COPD', 'khk' => 'DMP KHK', 'dm2' => 'DMP Diabetes mellitus Typ 2', 'osteo' => 'DMP Osteoporose'];

    private static function ordner(): string { $o = Termine::$austausch; return @is_dir($o) && !is_link($o) ? $o : ''; }
    private static function datei(string $f, int $hoechstens = 400_000): array { $d = @is_file($f) && !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, $hoechstens), true) : null; return is_array($d) && ($d['format'] ?? 0) === 1 ? $d : []; }

    // ---- Was es gibt
    /** Öffentlicher Schlüssel des Kalenders; '' = kein passender Kalender */
    public static function schluessel(): string { $o = self::ordner(); $s = $o === '' ? '' : base64_decode((string)(self::datei("$o/schluessel.json")['schluessel'] ?? ''), true); return is_string($s) && strlen($s) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES ? $s : ''; }
    /** Terminarten des Kalenders. @return array<string,string> Kennung → Name; leer = nicht bekannt */
    public static function arten(): array {
        $o = self::ordner(); $d = $o === '' ? [] : self::datei("$o/arten.json"); $aus = [];
        foreach (is_array($d['arten'] ?? null) ? $d['arten'] : [] as $a) if (is_array($a) && is_string($a['kennung'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $a['kennung']) === 1 && is_string($a['name'] ?? null) && $a['name'] !== '') $aus[$a['kennung']] = mb_substr($a['name'], 0, 80);
        return $aus;
    }
    /** Bögen aus dem Modul Fragebogen; $an = false: nur ausgeschaltete. @return array<int,string> Nummer → Titel; leer = nicht bekannt */
    public static function boegen(bool $an = true): array {
        $d = self::datei(Bogenangaben::$austausch . '/boegen.json'); $aus = [];
        foreach (is_array($d['boegen'] ?? null) ? $d['boegen'] : [] as $b) if (is_array($b) && is_int($b['id'] ?? null) && $b['id'] > 0 && is_string($b['titel'] ?? null) && $b['titel'] !== '' && ($b['an'] ?? true) === $an) $aus[$b['id']] = mb_substr($b['titel'], 0, 120);
        return $aus;
    }

    /** Das Muster zum Programm, solange es ausgeschaltet ist: zum Durchsehen. @return int Nummer des Bogens, 0 = keins */
    public static function muster(string $p): int { $t = self::MUSTER[$p] ?? ''; if ($t === '') return 0; foreach (self::boegen(false) as $id => $n) if ($n === $t || str_starts_with($n, $t . ' ')) return $id; return 0; }

    // ---- Zuordnung
    /**
     * Je Programm: Terminart, Bogen, Blutabnahme. Was nicht eingestellt ist, wird vorbelegt, aber nur, wenn genau ein Name passt. Was es nicht mehr gibt, fällt weg.
     * @return array<string, array{art:string, bogen:int, vor:string, von:int, bis:int, selbst:bool}> selbst = von der Praxis eingestellt; vor = Terminart der Blutabnahme, '' = keine
     */
    public static function zuordnung(): array {
        $arten = self::arten(); $boegen = self::boegen(); $da = (array)Einst::lesen('dmp.einladung', []); $aus = [];
        $eine = static function (array $l, string $muster, string $nicht = ''): string|int { $x = array_keys(array_filter($l, static fn(string $n): bool => preg_match($muster, $n) === 1 && ($nicht === '' || preg_match($nicht, $n) !== 1))); return count($x) === 1 ? $x[0] : ''; };
        $blut = (string)$eine($arten, '/blutabnahme|blutentnahme/iu'); $lunge = (string)$eine($arten, '/(dmp|kontroll).*(lungenfunktion|lufu|spiro)|(lungenfunktion|lufu|spiro).*(dmp|kontroll)/iu'); $kontrolle = (string)$eine($arten, '/\bdmp\b/iu', '/lungenfunktion|lufu|spiro|blut/iu');
        foreach (Pakete::PROGRAMME as $p) {
            $x = is_array($da[$p] ?? null) ? $da[$p] : null; $b = self::BLUT[$p] ?? null; $titel = self::MUSTER[$p] ?? '';
            $y = $x ?? ['art' => in_array($p, self::LUNGE, true) ? $lunge : $kontrolle, 'bogen' => $titel === '' ? 0 : (int)$eine($boegen, '/^' . preg_quote($titel, '/') . '\b/u'), 'vor' => $b !== null ? $blut : '', 'von' => $b[0] ?? 5, 'bis' => $b[1] ?? 9];
            if (!isset($arten[$y['art']])) $y['art'] = ''; if (!isset($arten[$y['vor']]) || $y['vor'] === $y['art']) $y['vor'] = ''; if (!isset($boegen[$y['bogen']])) $y['bogen'] = 0; $aus[$p] = $y + ['selbst' => $x !== null];
        }
        return $aus;
    }
    /** @param array<string, array<string,mixed>> $in Programm → {art, bogen, vor, von, bis} aus dem Formular */
    public static function zuordnen(array $in): void {
        $arten = self::arten(); $boegen = self::boegen(); $aus = (array)Einst::lesen('dmp.einladung', []); $t = static fn(mixed $x): string => is_string($x) || is_int($x) ? trim((string)$x) : '';
        foreach ($in as $p => $x) {
            if (!in_array($p, Pakete::PROGRAMME, true) || !is_array($x)) continue;
            $y = ['art' => $t($x['art'] ?? ''), 'bogen' => (int)$t($x['bogen'] ?? 0), 'vor' => $t($x['vor'] ?? ''), 'von' => (int)$t($x['von'] ?? 5), 'bis' => (int)$t($x['bis'] ?? 9)];
            if ($y['art'] !== '' && !isset($arten[$y['art']]) || $y['vor'] !== '' && !isset($arten[$y['vor']])) throw new \InvalidArgumentException('Diese Terminart gibt es im Kalender nicht mehr.');
            if ($y['bogen'] !== 0 && !isset($boegen[$y['bogen']])) throw new \InvalidArgumentException('Diesen Fragebogen gibt es nicht mehr, oder er ist ausgeschaltet.');
            if ($y['vor'] !== '' && $y['vor'] === $y['art']) throw new \InvalidArgumentException('Die Blutabnahme braucht eine eigene Terminart.');
            if ($y['von'] < 1 || $y['bis'] > 28 || $y['von'] > $y['bis']) throw new \InvalidArgumentException('Bitte bei der Blutabnahme 1 bis 28 Tage angeben, zuerst die kleinere Zahl.');
            $aus[$p] = $y;
        }
        Einst::setzen('dmp.einladung', $aus);
    }
    /** Ein Termin für alle Programme: Die Terminart mit Lungenfunktion geht vor, dazu eine Blutabnahme und alle Bögen. @param list<string> $programme @return array{art:string, boegen:list<int>, vor:?array{art:string, von:int, bis:int}} */
    public static function fuer(array $programme, bool $ohneBlut = false): array {
        $z = array_intersect_key(self::zuordnung(), array_flip($programme)); uksort($z, static fn(string $a, string $b): int => [in_array($a, self::LUNGE, true) ? 0 : 1, $a] <=> [in_array($b, self::LUNGE, true) ? 0 : 1, $b]);
        $art = array_values(array_filter(array_column($z, 'art')))[0] ?? ''; $vor = null;
        // Mehrere Programme mit Blutabnahme: nur Tage, die für alle passen
        if (!$ohneBlut) foreach ($z as $x) if ($x['vor'] !== '' && $x['vor'] !== $art) { $n = $vor === null ? $x : ['von' => max($vor['von'], $x['von']), 'bis' => min($vor['bis'], $x['bis'])] + $vor; if ($n['von'] <= $n['bis']) $vor = ['art' => $n['art'] === $art || $vor === null ? $x['vor'] : $vor['art'], 'von' => $n['von'], 'bis' => $n['bis']]; }
        return ['art' => $art, 'boegen' => array_slice(array_values(array_unique(array_filter(array_column($z, 'bogen')))), 0, self::BOEGEN), 'vor' => $vor];
    }
    /** Gehört zu einem dieser Programme eine Blutabnahme? Ohne bekannte Terminarten gilt die Vorgabe. @param list<string> $programme */
    public static function blut(array $programme): bool { $z = self::arten() ? self::zuordnung() : []; foreach ($programme as $p) if ($z ? ($z[$p]['vor'] ?? '') !== '' || !($z[$p]['selbst'] ?? true) && isset(self::BLUT[$p]) : isset(self::BLUT[$p])) return true; return false; }
    /** So viele Einladungen höchstens je Woche */
    public static function jeWoche(): int { return max(1, min(Uebergabe::MAX, (int)Einst::lesen('dmp.woche', DmpZiel::WOCHE))); }
    private static function woche(int $zeit = 0): string { return (new \DateTimeImmutable($zeit > 0 ? Quartal::tagVon($zeit) : Quartal::heute()))->format('o-\WW'); }
    /** So viele wurden in dieser Woche schon eingeladen, auch einzeln */
    public static function dieseWoche(): int { return max(0, (int)(self::wochenstand()['n'] ?? 0)); }
    /** So viele waren in dieser Woche vor der ersten Einladung nötig: Das Ziel schrumpft sonst mit jedem Eingeladenen */
    public static function plan(): int { return max(0, (int)(self::wochenstand()['plan'] ?? 0)); }
    private static function wochenstand(): array { $w = (array)Einst::lesen('dmp.eingeladen', []); return ($w['woche'] ?? '') === self::woche() ? $w : []; }
    private static function zaehlen(int $n, int $plan = 0): void { if ($n !== 0) Speicher::schreiben(static function () use ($n, $plan): void { Einst::setzen('dmp.eingeladen', ['woche' => self::woche(), 'n' => max(0, self::dieseWoche() + $n), 'plan' => max(self::plan(), $plan)]); }); }

    // ---- Einladen
    private static bool $drin = false;
    /** Nur einer lädt gerade ein: Zwei Klicks zugleich sähen sonst beide denselben Patienten noch offen. */
    public static function allein(callable $tun): mixed {
        if (self::$drin) return $tun();
        $h = @fopen(\PraxisherzModul::fluechtig(Speicher::$data) . '/dmp-einladen.sperre', 'c'); if ($h === false || !flock($h, LOCK_EX)) throw new \RuntimeException('Einladung nicht möglich.');
        self::$drin = true; Merken::verwerfen(); Patienten::zuruecksetzen();
        try { return $tun(); } finally { self::$drin = false; flock($h, LOCK_UN); fclose($h); }
    }
    /** Zeitraum des Termins. @param array<string,mixed> $ziel DmpZiel::patient @return array{0:string, 1:string} */
    private static function zeitraum(DmpZiel $z, array $ziel, string $heute): array { $von = max($heute, $ziel['erster']); return [$von, $ziel['ziel'] >= $von ? $ziel['ziel'] : max($von, $ziel['ende'])]; }
    /** Mit Blutabnahme beginnt die Wahl erst, wenn sie davor noch möglich ist (im selben Quartal): Sonst bucht der Patient gleich morgen, und fünf Tage vorher ist vorbei. Bleibt dafür keine Woche zur Auswahl, geht der Arzttermin vor. @param array{art:string, von:int, bis:int} $vor */
    private static function nachVorlauf(array $vor, string $erster, string $letzter, string $ab): string {
        foreach ([$vor['bis'], $vor['von'] + 1] as $n) if (DmpStand::plus($tag = DmpStand::plus($ab, $n), 6) <= $letzter) return max($erster, $tag);
        return $erster;
    }
    /** Eine Einladung ablegen, versiegelt für den Kalender. @return string Datei, '' = kein passender Kalender oder keine Terminart */
    private static function ablegen(array $inhalt): string {
        $s = self::schluessel(); $o = self::ordner(); if ($s === '') return '';
        $t = (string)json_encode(['format' => 1, 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $s))], JSON_THROW_ON_ERROR); $id = Uebergabe::kennung(32); $neu = "$o/.einladung-$id.neu"; $f = "$o/einladung-$id.json";
        if (@file_put_contents($neu, $t) !== strlen($t) || !@chmod($neu, 0660) || !@rename($neu, $f)) { @unlink($neu); throw new \RuntimeException('Einladung nicht möglich.'); }
        return $f;
    }
    /**
     * Einladen oder auf die Anrufliste, nur wer jetzt noch offen ist (die Seite kann älter sein als die letzte Sicherung). @param list<string> $kennungen @param string $ziel beide (die Basis teilt auf) | anruf @param string $quartal '' = das laufende, sonst das nächste
     * @param bool $dienst aus dem Pflege-Dienst, ohne angemeldete Person @param bool $ohneBogen @param bool $ohneBlut an der Zeile abgewählt @param string $uebergabe wird gesetzt: Kennung für allesZurueck() @return string Meldung
     */
    public static function schicken(\PraxisherzModul $k, array $kennungen, string $ziel, string $wer, string $quartal = '', bool $dienst = false, bool $ohneBogen = false, bool $ohneBlut = false, string &$uebergabe = ''): string {
        return self::allein(static function () use ($k, $kennungen, $ziel, $wer, $quartal, $dienst, $ohneBogen, $ohneBlut, &$uebergabe): string { return self::senden($k, $kennungen, $ziel, $wer, $quartal, $dienst, $ohneBogen, $ohneBlut, $uebergabe); });
    }
    private static function senden(\PraxisherzModul $k, array $kennungen, string $ziel, string $wer, string $quartal, bool $dienst, bool $ohneBogen, bool $ohneBlut, string &$uebergabe): string {
        if (!isset(Dmp::ZIELE[$ziel])) throw new \InvalidArgumentException('Das geht hier nicht.');
        $q = Quartal::laufend(); $quartal = $quartal === '' ? $q : $quartal; $z = DmpZiel::fuer($k); $heute = Quartal::heute();
        if ($quartal !== $q && ($quartal !== Quartal::minus($q, -1) || $heute < $z->tage($quartal, false)['ab'])) throw new \InvalidArgumentException('Für dieses Quartal ist es noch zu früh.');
        $anlass = Uebergabe::zweck($k, 'dmp'); if ($anlass === null) throw new \InvalidArgumentException('Dafür bitte zuerst Praxisherz aktualisieren.');
        $r = DmpDaten::alle($k); $alle = array_unique($kennungen); $da = array_column($r['zeilen'], null, 'kennung'); $offen = array_column(DmpDaten::einladbar($r['zeilen'], $quartal), null, 'kennung');
        // Angerufen werden kann auch, wer bald ohne Einschreibung ist, einen vergangenen Termin hat, noch angesprochen werden soll oder wem vor dem Termin die Blutabnahme fehlt; wer schon weitergegeben ist, nicht noch einmal
        if ($ziel === 'anruf' && $quartal === $q) foreach ([...array_filter($r['zeilen'], static fn(array $y): bool => !$y['weg'] && $y['nein'] === null && DmpDaten::anrufbar($y)), ...array_filter($r['kandidaten'], static fn(array $y): bool => $y['versteckt'] === '' && $y['weiter'] === null)] as $y) $offen[$y['kennung']] ??= $y;
        $kennungen = array_values(array_filter($alle, static fn(string $n): bool => isset($offen[$n]))); $weg = count($alle) - count($kennungen);
        if (!$kennungen) throw new \InvalidArgumentException($alle === [] ? 'Bitte zuerst Patienten anhaken.' : ($weg === 1 ? 'Dieser Patient ist nicht mehr offen.' : 'Von diesen Patienten ist keiner mehr offen.'));
        if (count($kennungen) > Uebergabe::MAX) throw new \InvalidArgumentException('Bitte höchstens ' . Uebergabe::MAX . ' Patienten auf einmal.');
        // Erst je Patient die Einladung, dann die Auswahl: So findet der Kalender sie, sobald der Recall einen Terminlink braucht
        // Wer in diesem Quartal schon einen Termin hat, den lässt auch die Auswahl aus: für ihn keine Einladung beim Kalender liegen lassen
        $dateien = []; $ab = $quartal === $q ? '' : Quartal::beginn($quartal); $bis = Quartal::ende($quartal); $trotz = $ziel === 'anruf' ? array_values(array_filter($kennungen, static fn(string $n): bool => $offen[$n]['blutfehlt'] ?? false)) : [];
        try {
            if ($ziel === 'beide' && self::schluessel() !== '') {
                $leute = Personen::namen(array_map(static fn(string $n): string => (string)$offen[$n]['nr'], $kennungen));
                foreach ($kennungen as $n) {
                    $y = $offen[$n]; $p = Patienten::einsDmp($k, $n); if ($p === null || Auslassen::grund((string)$y['nr']) !== '' || Uebergabe::termin($p, $bis, $ab)) continue;
                    $geburt = $leute[$y['nr']]['geburt'] ?? ''; if (preg_match('/^\d{4}-\d\d-\d\d$/D', $geburt) !== 1) continue;
                    $prog = DmpDaten::zumTermin($y, $quartal);
                    $e = self::fuer($prog, $ohneBlut || $quartal === $q && $y['blut']); if ($ohneBogen) $e['boegen'] = []; if ($e['art'] === '') continue;
                    [$erster, $letzter] = self::zeitraum($z, $quartal === $q ? $y['ziel'] : $z->patient($quartal, $prog, $heute), $heute); if ($e['vor'] !== null) $erster = self::nachVorlauf($e['vor'], $erster, $letzter, max($heute, Quartal::beginn($quartal)));
                    if (($f = self::ablegen(['nummer' => (string)$y['nr'], 'geburt' => $geburt] + $e + ['von' => $erster, 'bis' => $letzter, 'zeit' => Quartal::jetzt()])) !== '') $dateien[] = $f;
                }
            }
            $text = Uebergabe::schicken($k, $kennungen, $ziel, $anlass, $wer, $bis, $dabei, $quartal, $dienst, $ab, $trotz);
        } catch (\Throwable $e) { foreach ($dateien as $f) @unlink($f); throw $e; }
        $uebergabe = $dabei['kennung']; $vor = Patienten::gemerkt($k, [Dmp::MERKER['weiter']], $quartal);
        $inhalte = []; foreach ($dabei['kennungen'] as $i => $n) $inhalte[$n] = ['w' => $da[$n]['w'] ?? '', 'ziel' => $ziel, 'u' => $dabei['kennung'], 'i' => $i] + (in_array($n, $trotz, true) && isset($vor[$n][Dmp::MERKER['weiter']]) ? ['vor' => $vor[$n][Dmp::MERKER['weiter']]] : []);
        Patienten::alleMerken($k, $inhalte, Dmp::MERKER['weiter'], $quartal, 'gesendet', $wer); Dmp::gesendet($dabei['kennung'], count($dabei['kennungen'])); if ($ziel === 'beide') self::zaehlen(count($dabei['kennungen']), $r['noetig']);
        return $text . ($weg > 0 ? ($weg === 1 ? ' Einer war' : ' ' . $weg . ' waren') . ' nicht mehr offen.' : '');
    }
    /** Doch nicht: offene Einladungen im Kalender und im Recall zurücknehmen. Verschicktes, Ausgefülltes und Termine bleiben. Geht nur hinaus, wenn hier etwas weitergegeben wurde, und braucht deshalb kein Recht für den Recall. */
    public static function zuruecknehmen(\PraxisherzModul $k, string $kennung, string $nr, string $wer): bool {
        $da = isset(self::stand()[$nr]); $n = 0; foreach (self::weiter($k) as [$wer2, $x]) if ($wer2 === $kennung) { $da = true; $n += self::zaehlte($x); }
        if (!$da) return false;
        $geburt = Personen::namen([$nr])[$nr]['geburt'] ?? ''; if (preg_match('/^\d{4}-\d\d-\d\d$/D', $geburt) === 1) self::ablegen(['nummer' => $nr, 'geburt' => $geburt, 'weg' => true, 'zeit' => Quartal::jetzt()]);
        if (($id = Uebergabe::zurueck($k, [$nr], $wer)) !== '') Dmp::gesendet($id, 0);
        Patienten::vergessen($kennung, Dmp::MERKER['weiter']); self::zaehlen(-$n); return true;
    }
    /** Weitergegebenes im laufenden und im nächsten Quartal. @return list<array{0:string, 1:array<string,mixed>, 2:string}> Kennung, Vermerk, Quartal */
    private static function weiter(\PraxisherzModul $k): array { $q = Quartal::laufend(); $aus = []; foreach ([$q, Quartal::minus($q, -1)] as $w) foreach (Patienten::gemerkt($k, [Dmp::MERKER['weiter']], $w) as $n => $x) $aus[] = [(string)$n, $x[Dmp::MERKER['weiter']], $w]; return $aus; }
    /** Zählte dieser Vermerk zu den Einladungen dieser Woche? */
    private static function zaehlte(array $x): int { return ($x['ziel'] ?? '') === 'beide' && self::woche((int)$x['zeit']) === self::woche() ? 1 : 0; }
    /** „Rückgängig“ nach dem Einladen oder Anrufen: alle aus einer Übergabe. Was schon verschickt ist, bleibt. @return int Zurückgenommene */
    public static function allesZurueck(\PraxisherzModul $k, string $uebergabe, string $wer): int {
        return self::allein(static function () use ($k, $uebergabe, $wer): int {
            $l = array_filter(self::weiter($k), static fn(array $x): bool => $uebergabe !== '' && ($x[1]['u'] ?? '') === $uebergabe); $nummern = []; $n = 0; if (!$l) return 0;
            foreach ($l as [$kennung, $x]) if (($p = Patienten::einsDmp($k, $kennung)) !== null) $nummern[$kennung] = (string)$p['nr'];
            $leute = Personen::namen(array_values($nummern));
            foreach ($l as [$kennung, $x, $q]) {
                $nr = $nummern[$kennung] ?? ''; $geburt = $leute[$nr]['geburt'] ?? ''; $n += self::zaehlte($x); $alt = $x['vor'] ?? null;
                if (($x['ziel'] ?? '') === 'beide' && preg_match('/^\d{4}-\d\d-\d\d$/D', $geburt) === 1) self::ablegen(['nummer' => $nr, 'geburt' => $geburt, 'weg' => true, 'zeit' => Quartal::jetzt()]);
                Patienten::vergessen($kennung, Dmp::MERKER['weiter']); if (is_array($alt)) Patienten::merken($k, $kennung, Dmp::MERKER['weiter'], $q, 'gesendet', array_diff_key($alt, ['wer' => 1, 'zeit' => 1]), (string)$alt['wer']);
            }
            if (($id = Uebergabe::zurueck($k, array_values(array_unique($nummern)), $wer)) !== '') Dmp::gesendet($id, 0);
            self::zaehlen(-$n); return count($l);
        });
    }

    // ---- Was daraus wurde
    /** @return array<string, array{bogen:string, termin:string, vor:string}> Patientennummer → bogen '' | offen | da; termin = Tag oder ''; vor '' | fehlt | ohne (nicht nötig) | Tag */
    public static function stand(): array {
        $o = self::ordner(); if ($o === '') return [];
        return Merken::je('dmpeinladungen', static function () use ($o): array {
            $tag = static fn(mixed $t): bool => is_string($t) && preg_match('/^20\d\d-(\d\d)-(\d\d)$/D', $t, $m) === 1 && checkdate((int)$m[1], (int)$m[2], (int)substr($t, 0, 4)); $aus = []; $l = self::datei("$o/einladungen.json", 4_000_000)['einladungen'] ?? [];
            foreach (is_array($l) ? $l : [] as $nr => $x) if (preg_match('/^[1-9]\d{0,11}$/D', (string)$nr) === 1 && is_array($x)) $aus[(string)$nr] = ['bogen' => in_array($x['bogen'] ?? '', ['offen', 'da'], true) ? $x['bogen'] : '', 'termin' => $tag($x['termin'] ?? '') ? $x['termin'] : '', 'vor' => in_array($x['vor'] ?? '', ['fehlt', 'ohne'], true) || $tag($x['vor'] ?? '') ? $x['vor'] : ''];
            return $aus;
        });
    }

    // ---- Von selbst (ab Werk aus)
    public static function vonSelbst(): bool { return (Einst::lesen('dmp.selbst')['an'] ?? false) === true; }
    public static function vonSelbstSetzen(bool $an): void { Einst::setzen('dmp.selbst', ['an' => $an, 'woche' => (string)(Einst::lesen('dmp.selbst')['woche'] ?? '')]); }
    /** Einmal je Woche die nächste Gruppe, aus dem Pflege-Dienst. Verschickt wird erst, wenn auch der Schalter am Anlass im Recall an ist. @return int Eingeladene */
    public static function lauf(\PraxisherzModul $k): int { return self::vonSelbst() ? self::allein(static fn(): int => self::laufen($k)) : 0; }
    private static function laufen(\PraxisherzModul $k): int {
        $woche = (new \DateTimeImmutable(Quartal::heute()))->format('o-\WW'); if (!self::vonSelbst() || (Einst::lesen('dmp.selbst')['woche'] ?? '') === $woche || Patienten::stand() === null || Uebergabe::zweck($k, 'dmp') === null) return 0;
        // Eine alte Sicherung kennt neue Termine nicht: dann lieber warten als jemanden doppelt einladen
        $r = DmpDaten::alle($k); if ($r['rahmen']['termine'] !== '' || $r['gruppe'] === 0) return 0;
        $l = array_slice(array_column(DmpDaten::gruppe($r['zeilen'], $r['rahmen']['q']), 'kennung'), 0, $r['gruppe']); if (!$l) return 0;
        self::schicken($k, $l, 'beide', 'Praxisherz', '', true); Einst::setzen('dmp.selbst', ['an' => true, 'woche' => $woche]); return count($l);
    }
}
