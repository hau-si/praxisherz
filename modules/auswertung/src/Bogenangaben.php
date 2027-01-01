<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was Patienten zu Vorarzt und Vorsorge sagen: im Aufnahmebogen (Modul Fragebogen, Vorsorge::melden) oder am Telefon, dann von Hand beim Patienten eingetragen. Nur feste Werte zur Patientennummer, nie Name, Krankheit
 * oder freier Text. Die Datei des Fragebogens wird gleich gelöscht. Gespeichert ein verschlüsselter Eintrag in auswertung.db wie beim DmpMerker, damit eine Untersuchung in einer anderen Praxis auch nach Jahren und nach
 * dem Zurückspielen zählt; weg, wenn „Hinweise je Patient“ ausgeschaltet wird. Der Fragebogen schreibt nur, solange „gewuenscht“ im Austauschordner liegt.
 * Gespeichert je Nummer {geb, boegen: {Bogen: {tag, Feld: Wert}}, hand: {Feld: {w, tag, wer}}}. Es gilt je Feld die Eingabe von Hand, sonst der neueste Bogen, der es nennt.
 * Beim Patienten steht es als „bogen“ {geb, tag, Feld: Wert, aus: {Feld: {tag, wer}}} (Patienten::eins, jeder und beim Rechnen); wer = '' aus dem Bogen.
 */
final class Bogenangaben {
    /** Nur Tests: Austauschordner mit dem Fragebogen */
    public static string $austausch = '/var/spool/praxisherz/austausch/auswertung_fragebogen';
    /** Fragen nach dem Hausarztwechsel: entfallen bei „nein“, sonst steht die Antwort dabei */
    public const WECHSEL = ['ebm-chroniker-wechsel', 'ebm-chroniker-h-fehlt'];
    private const NAME = 'bogen.angaben';
    private const ZWECK = 'auswertung-bogen';
    /** JJJJ-MM, JJJJ, -JJJJ (in diesem Jahr oder früher) oder nie */
    private const WANN = '/^((19|20)\d\d(-(0[1-9]|1[0-2]))?|-(19|20)\d\d|nie)$/D';
    /** Feld → [Name, erlaubte Werte; '' = Zeitpunkt, ab welchem Alter danach gefragt wird] */
    public const FELDER = [
        'checkup' => ['letzte Gesundheitsuntersuchung', '', 18], 'haut' => ['letzte Hautkrebs-Vorsorge', '', 18],
        'darm' => ['Beratung zur Darmkrebs-Früherkennung', ['ja' => 'ja', 'nein' => 'nein'], 50],
        'spiegelung' => ['Darmspiegelung', ['10jahre' => 'in den letzten 10 Jahren', 'aelter' => 'länger her', 'nein' => 'nein'], 50],
        'aorta' => ['Ultraschall der Bauchschlagader', ['ja' => 'ja', 'nein' => 'nein'], 64],
        'vorarzt' => ['in den letzten 12 Monaten in einer anderen Hausarztpraxis', ['quartale' => 'ja, etwa alle drei Monate oder öfter', 'seltener' => 'ja, aber seltener', 'nein' => 'nein'], 0]];
    /** Ziffer → Feld, dessen Zeitpunkt wie diese Ziffer zählt */
    private const ZIFFERN = ['01732' => 'checkup', '01745' => 'haut', '01746' => 'haut'];
    /** Ziffer → Feld, dessen „ja“ heißt: schon gewesen */
    private const EINMAL = ['01740' => 'darm', '01748' => 'aorta'];
    /** @var ?array<array-key, array<string,mixed>> */
    private static ?array $alle = null;
    /** @var ?array{vor:string, nach:string, nummern:list<string>} was diese Anfrage geändert hat, für Patienten::aufholen */
    public static ?array $schritt = null;

    public static function zuruecksetzen(): void { self::$alle = null; }
    public static function da(): bool { return Einst::lesen(self::NAME) !== null; }
    /** @return array<array-key, array<string,mixed>> Patientennummer → geltende Angaben. Steht hinter der Nummer jetzt jemand anderes (Geburtsdatum), fehlt er hier. */
    public static function alle(\PraxisherzModul $k): array {
        if (self::$alle !== null) return self::$alle;
        $l = self::roh($k); $p = $l ? Personen::namen(array_map(strval(...), array_keys($l))) : [];
        return self::$alle = array_filter(array_map(self::gilt(...), array_filter($l, static fn(array $x, int|string $nr): bool => self::derselbe($x, $p[$nr]['geburt'] ?? ''), ARRAY_FILTER_USE_BOTH)));
    }
    /** Ändert sich mit jeder neuen Angabe; '' = keine da */
    public static function marke(): string { $w = Einst::lesen(self::NAME); return is_string($w) ? substr(hash('sha256', $w), 0, 16) : ''; }
    private static function derselbe(array $x, string $geb): bool { return $x['geb'] === '' || $geb === '' || $geb === $x['geb']; }
    /** Neuester Bogen, der dieses Feld nennt. @return ?array{0:string,1:string} Wert, Tag */
    private static function bogen(array $x, string $feld): ?array {
        $aus = null; foreach ($x['boegen'] as $b) if (isset($b[$feld]) && ($aus === null || $b['tag'] >= $aus[1])) $aus = [(string)$b[$feld], (string)$b['tag']];
        return $aus;
    }
    /** @return array<string,mixed> leer, wenn nichts (mehr) gilt */
    private static function gilt(array $x): array {
        $o = $aus = [];
        foreach (self::FELDER as $f => $_) {
            $h = $x['hand'][$f] ?? null; $b = self::bogen($x, $f);
            if ($h !== null ? $h['w'] !== '' : $b !== null) { $o[$f] = $h['w'] ?? $b[0]; $aus[$f] = ['tag' => $h['tag'] ?? $b[1], 'wer' => $h['wer'] ?? '']; }
        }
        return $o ? ['geb' => $x['geb'], 'tag' => max(array_column($aus, 'tag'))] + $o + ['aus' => $aus] : [];
    }
    private static function roh(\PraxisherzModul $k): array {
        $w = Einst::lesen(self::NAME); if (!is_string($w)) return [];
        try { return (array)json_decode($k->entschluesseln($w, self::ZWECK), true); } catch (\RuntimeException) { return []; }      // Schlüssel passt nicht mehr: wie nie gemeldet
    }
    private static function ablegen(\PraxisherzModul $k, array $l): void {
        $alt = self::roh($k); $vor = self::marke(); $anders = array_filter(array_keys($alt + $l), static fn(int|string $nr): bool => ($alt[$nr] ?? null) != ($l[$nr] ?? null));
        self::$alle = null; $l = array_filter($l, static fn(array $x): bool => $x['boegen'] || $x['hand']);
        if ($l) { Einst::setzen(self::NAME, $k->verschluesseln((string)json_encode($l, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR), self::ZWECK)); if (!is_file(Patienten::marke())) @touch(Patienten::marke()); }
        elseif (self::da()) Einst::weg(self::NAME);
        self::$schritt = ['vor' => $vor, 'nach' => self::marke(), 'nummern' => array_map(strval(...), array_values($anders))];
    }
    /** „Hinweise je Patient“ ausgeschaltet: alles weg, auch was noch im Austauschordner liegt */
    public static function weg(): void { self::$alle = null; if (self::da()) Einst::weg(self::NAME); foreach ([self::$austausch . '/gewuenscht', ...self::dateien()] as $f) if (@is_file($f)) @unlink($f); }

    /** @return list<string> Dateien im Austauschordner; ohne das Modul Fragebogen gibt es ihn nicht */
    private static function dateien(): array { $o = self::$austausch; return @is_dir($o) && !is_link($o) ? array_values(array_filter(@glob("$o/*.json") ?: [], static fn(string $f): bool => preg_match('/^[0-9a-f]{16}\.json$/D', basename($f)) === 1)) : []; }
    private static function gewuenscht(): bool { return @is_file(self::$austausch . '/gewuenscht'); }
    /**
     * Neues aus dem Fragebogen übernehmen und die Dateien löschen: solange „Hinweise je Patient“ eingeschaltet sind, auch wenn gerade keine Lieferung da ist. $wunsch = eingeschaltet (beim Öffnen des Moduls); die
     * Hintergrunddienste kennen die Einstellung nicht und halten sich an die Marke. @return int übernommene Bögen
     */
    public static function holen(\PraxisherzModul $k, bool $wunsch = false): int {
        $o = self::$austausch; if (!@is_dir($o) || is_link($o)) return 0;
        if (!self::gewuenscht()) { if (!$wunsch) return 0; if (@file_put_contents("$o/gewuenscht", '') !== false) @chmod("$o/gewuenscht", 0660); }
        $neu = $weg = [];
        foreach (array_slice(self::dateien(), 0, 500) as $f) {
            $weg[$f] = @fileinode($f); $d = is_link($f) ? null : json_decode((string)@file_get_contents($f, false, null, 0, 4096), true); $id = basename($f, '.json');
            if (!is_array($d) || ($d['format'] ?? 0) !== 1) continue;
            if (($d['weg'] ?? null) === true) { $neu[] = [$id, '', []]; continue; }
            if (!is_string($d['nummer'] ?? null) || !preg_match('/^[1-9]\d{0,11}$/D', $d['nummer']) || !is_string($d['tag'] ?? null) || !preg_match('/^\d{4}-\d\d-\d\d$/D', $d['tag']) || $d['tag'] > Quartal::heute()) continue;
            $x = ['tag' => $d['tag']]; foreach (self::FELDER as $n => $_) if (is_string($d[$n] ?? null) && self::erlaubt($n, $d[$n], $d['tag'])) $x[$n] = $d[$n];
            if (count($x) > 1) $neu[] = [$id, $d['nummer'], $x];
        }
        if ($neu) {
            $p = Personen::namen(array_values(array_filter(array_unique(array_column($neu, 1)))));
            Speicher::schreiben(static function () use ($k, $neu, $p): void {
                $l = self::roh($k);
                foreach ($neu as [$id, $nr, $x]) {
                    foreach ($l as $n => $_) unset($l[$n]['boegen'][$id]);      // verworfen, neu ausgewertet oder jetzt einem anderen Patienten zugeordnet
                    if ($nr !== '') { $l[$nr] = self::eintrag($l[$nr] ?? null, $p[$nr]['geburt'] ?? ''); $l[$nr]['boegen'][$id] = $x; }
                }
                self::ablegen($k, $l);
            });
        }
        foreach ($weg as $f => $inode) { clearstatcache(true, $f); if (@fileinode($f) === $inode) @unlink($f); }      // inzwischen ersetzt: bleibt fürs nächste Mal
        return count(array_filter($neu, static fn(array $x): bool => $x[1] !== ''));
    }
    /** Bisheriger Eintrag; ist die Nummer neu vergeben, ein leerer */
    private static function eintrag(?array $x, string $geb): array { return $x !== null && self::derselbe($x, $geb) ? ['geb' => $geb !== '' ? $geb : $x['geb']] + $x : ['geb' => $geb, 'boegen' => [], 'hand' => []]; }
    private static function erlaubt(string $feld, string $w, string $tag): bool {
        $l = self::FELDER[$feld][1]; if ($l !== '') return isset($l[$w]);
        return preg_match(self::WANN, $w) === 1 && ($w === 'nie' || ltrim($w, '-') <= substr($tag, 0, strlen(ltrim($w, '-'))));
    }

    /**
     * Von Hand eintragen, ändern oder löschen (''); nur Felder aus dem Formular, und nur was sich dort geändert hat. Steht wieder dasselbe da wie im Bogen, gilt wieder der Bogen.
     * @param array<string,string> $felder @return bool etwas geändert
     */
    public static function eintragen(\PraxisherzModul $k, string $nr, array $felder, string $wer): bool {
        $neu = []; foreach (array_intersect_key($felder, self::FELDER) as $f => $w) $neu[$f] = self::lesen($f, trim($w));
        return (bool)Speicher::schreiben(static function () use ($k, $nr, $neu, $wer): bool {
            $l = self::roh($k); $alt = $l[$nr] = self::eintrag($l[$nr] ?? null, Personen::namen([$nr])[$nr]['geburt'] ?? ''); $da = self::gilt($alt);
            foreach ($neu as $f => $w) {
                if ($w === ($da[$f] ?? '')) continue;
                if ($w === (self::bogen($alt, $f)[0] ?? '')) unset($l[$nr]['hand'][$f]); else $l[$nr]['hand'][$f] = ['w' => $w, 'tag' => Quartal::heute(), 'wer' => mb_substr($wer, 0, 80)];
            }
            if ($l[$nr] === $alt) return false;
            self::ablegen($k, $l); return true;
        });
    }
    /** Eingabe → gespeicherter Wert */
    private static function lesen(string $feld, string $w): string {
        if ($w === '') return '';
        $x = $w;
        if (self::FELDER[$feld][1] === '') $x = match (true) {
            preg_match('/^(noch )?nie$/iu', $w) === 1 => 'nie', preg_match('/^(\d{4}) oder früher$/iu', $w, $m) === 1 => '-' . $m[1],
            preg_match('#^(0?[1-9]|1[0-2])\s*[/.]\s*(\d{4})$#D', $w, $m) === 1 => $m[2] . '-' . sprintf('%02d', (int)$m[1]), default => $w };
        if (!self::erlaubt($feld, $x, Quartal::heute())) throw new \InvalidArgumentException(ucfirst(self::FELDER[$feld][0]) . ': bitte Monat und Jahr (MM/JJJJ), nur das Jahr oder „nie“ eintragen, nicht in der Zukunft.');
        return $x;
    }
    /** In Worten; bei einem Zeitpunkt so, wie das Formular ihn wieder liest */
    public static function text(string $feld, string $w): string {
        if (is_array($l = self::FELDER[$feld][1])) return $l[$w] ?? $w;
        return match (true) { $w === '' => '', $w === 'nie' => 'noch nie', $w[0] === '-' => substr($w, 1) . ' oder früher', strlen($w) === 7 => substr($w, 5) . '/' . substr($w, 0, 4), default => $w };
    }
    /** Wo Hand und Bogen auseinandergehen: was der Bogen sagt. @return array<string, array{0:string,1:string}> Feld → Wert, Tag */
    public static function imBogen(\PraxisherzModul $k, string $nr): array {
        $x = self::roh($k)[$nr] ?? null; $aus = []; if ($x === null) return [];
        foreach ($x['hand'] as $f => $h) if (($b = self::bogen($x, (string)$f)) !== null && $b[0] !== $h['w']) $aus[$f] = $b;
        return $aus;
    }

    /** Tag der letzten Angabe, danach richtet sich die Löschfrist */
    private static function zuletzt(array $x): string { return max(['', ...array_column($x['boegen'], 'tag'), ...array_column($x['hand'], 'tag')]); }
    /** Für den Platzbedarf der Löschfrist. @return \Generator<array{0:int, 1:int}> */
    public static function posten(\PraxisherzModul $k): \Generator { foreach (self::roh($k) as $x) if (($t = self::zuletzt($x)) !== '') yield [(int)strtotime($t), (int)(strlen((string)json_encode($x)) * 4 / 3)]; }

    /** Einmal am Tag: Verstorbene, nach der Löschfrist „bogenangaben“ ohne neue Angabe, und wer seit 30 Tagen nicht mehr im Verzeichnis steht (gelöscht); wer nie darin stand, bleibt */
    public static function pflege(\PraxisherzModul $k): void {
        if (!self::da()) return;
        Speicher::schreiben(static function () use ($k): void {
            $alt = $l = self::roh($k); $tot = Personen::verstorben(); $heute = Quartal::heute(); $ab = $k->fristen()->tag('bogenangaben', null, Quartal::jetzt());
            $p = Personen::da() ? Personen::namen(array_map(strval(...), array_keys($l))) : null; $monat = (new \DateTimeImmutable($heute))->modify('-30 days')->format('Y-m-d');
            foreach ($l as $nr => $x) {
                if ($p) { if (isset($p[$nr])) { unset($l[$nr]['fehlt']); if ($x['geb'] === '') $l[$nr]['geb'] = $p[$nr]['geburt']; } elseif ($x['geb'] !== '') $l[$nr]['fehlt'] ??= $heute; }
                if (isset($tot[$nr]) || ($ab !== null && self::zuletzt($x) < $ab) || ($l[$nr]['fehlt'] ?? $heute) < $monat) unset($l[$nr]);
            }
            if ($l !== $alt) self::ablegen($k, $l);
        });
    }

    // ---- Zum Rechnen, ohne Datenbank. $p = Patient mit „bogen“
    /**
     * Wann laut Patient die letzte Untersuchung war ($feld = checkup | haut), als JJJJ-MM; ist nur das Jahr bekannt, sein letzter Monat (höchstens der, in dem er es gesagt hat), denn es zählen Kalenderjahre.
     * '' = nicht bekannt oder noch nie
     */
    public static function wann(array $p, string $feld): string {
        $w = (string)($p['bogen'][$feld] ?? ''); if ($w === '' || $w === 'nie') return '';
        $w = ltrim($w, '-'); return strlen($w) === 4 ? min($w . '-12', substr((string)($p['bogen']['aus'][$feld]['tag'] ?? $p['bogen']['tag']), 0, 7)) : $w;
    }
    /** Ist nach einer Ziffer gefragt, deren Zeitpunkt der Patient genannt hat? $je = Abrechnung → Ziffern. @return array{0:string,1:string} Monat, Ziffer; ['', ''] = nein */
    public static function anderswo(array $p, array $je): array {
        foreach (isset($p['bogen']) ? $je : [] as $s => $l) foreach (self::ZIFFERN as $z => $feld) if (in_array(Patientenhinweise::norm($z, (string)$s), $l, true) && ($m = self::wann($p, $feld)) !== '') return [$m, $z];
        return ['', ''];
    }
    /** Ist nach einer einmaligen Leistung gefragt, die es laut Patient schon gab? */
    public static function schon(array $p, array $je): bool {
        foreach (isset($p['bogen']) ? $je : [] as $s => $l) foreach (self::EINMAL as $z => $feld) if (($p['bogen'][$feld] ?? '') === 'ja' && in_array(Patientenhinweise::norm((string)$z, (string)$s), $l, true)) return true;
        return false;
    }
    /** Antwort zum anderen Hausarzt; nur seit $ab, denn gefragt wird nach den letzten 12 Monaten. '' = nicht bekannt */
    public static function vorarzt(array $p, string $ab): string { return ($p['bogen']['aus']['vorarzt']['tag'] ?? '') >= $ab ? (string)($p['bogen']['vorarzt'] ?? '') : ''; }
    /** Zusatz zu einer Frage, '' = nichts */
    public static function satz(array $p, string $feld): string {
        $w = (string)($p['bogen'][$feld] ?? ''); if ($w === '') return '';
        $wann = 'laut Patient (' . Quartal::tag((string)$p['bogen']['aus'][$feld]['tag']) . ') ';
        return $feld === 'vorarzt' ? $wann . 'in einer anderen Hausarztpraxis' . (['quartale' => ', etwa alle drei Monate', 'seltener' => ', aber seltener als alle drei Monate'][$w] ?? '') : ($w === 'nein' ? '' : $wann . 'Darmspiegelung ' . self::text($feld, $w));
    }
}
