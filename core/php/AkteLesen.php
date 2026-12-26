<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Karte „Medikamente und Impfungen“ am Hausbesuch und in der Patientenübersicht: Medikationsplan und Impfungen aus der eAkte von T2med.
 *
 * Gelesen wird im root-Dienst (core/lib/praxisherz/akte_lesen.py, gemeinsamer Kern mit „Akte probelesen“) nur für den gerade geöffneten Patienten und
 * nur, wenn T2med das Lesen freigegeben hat (Einrichtung → T2med) oder der Patient dort als Testpatient steht. Das prüft auch der Dienst selbst.
 *
 * Auftrag und Ergebnis laufen über denselben Ordner im Arbeitsspeicher wie das Probelesen (AkteProbe::$ordner). Der Zwischenspeicher „heute-…“ liegt
 * ebenfalls dort, verschlüsselt mit dem Schlüssel der Basis, und gilt nur am selben Tag: nie in Datenbank, Sicherung, Protokoll oder Adresse.
 *
 * T2med ändert den Medikationsplan eines Tages unter demselben Datum (Angabe des Nutzers 25.12.2026). Jedes Öffnen liest deshalb frisch; das schon Gelesene
 * steht nur mit Uhrzeit da, bis das Neue kommt (FRISCH = nicht bei jedem Klick). Ältere Pläne zeigt die Karte nicht: Der jüngste Eintrag gilt.
 * Die Akte enthält nur Impfungen aus der eigenen Praxis, nachgetragene fehlen immer: nie als Impfstatus zeigen, nie für den Recall verwenden.
 *
 * Texte erscheinen wörtlich. Passt eine Zeile zum bekannten Muster, steht sie in Spalten; umgerechnet, bewertet oder gedeutet wird nichts.
 */
final class AkteLesen {
    public const RECHT = 'akte';
    /** So viele Impfungen stehen ohne „Alle zeigen“ da. */
    public const VORN = 8;
    /** Sekunden, in denen erneutes Öffnen T2med nicht noch einmal fragt */
    public const FRISCH = 120;
    public const NUR_PRAXIS = 'Nachgetragene Impfungen stehen nur in ImpfDocNE.';
    private const ZWECK = 'akte-heute';
    private const INSTALLER = 'Der Dienst zum Lesen der Akte antwortet nicht. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).';
    private const PLAN_WEG = 'Der vorhin gelesene Medikationsplan steht nicht mehr in der Akte. „Neu laden“ liest auch die älteren Einträge.';
    private const UNGELESEN = 'Bitte in T2med nachsehen.';

    /** @param array $stand Einstellung aus dem root-Dienst (Connections::status()['t2med_akte']) */
    public function __construct(private Secrets $secrets, private array $stand) {}

    // ---- Wer und was --------------------------------------------------------------------------------------------------------

    public static function nummer(string $n): string {
        $n = ltrim(trim($n), '0');
        return preg_match('/^[1-9][0-9]{0,11}$/D', $n) ? $n : '';
    }

    /** Freigegeben (alle Patienten)? Nur mit Schalter und Datum. */
    public static function frei(array $stand): bool { return ($stand['an'] ?? false) === true && is_string($stand['freigabe'] ?? null) && T2medZugang::datumGueltig($stand['freigabe']); }

    /** @return list<string> Patientennummern der Testpatienten */
    public static function testpatienten(array $stand): array { return array_values(array_filter((array)($stand['test'] ?? []), static fn($n): bool => is_string($n) && self::nummer($n) === $n)); }

    /** '' = keine Karte | 'frei' | 'test' */
    public function fuer(array $e): string {
        if (($e['art'] ?? '') !== 'patient') return '';
        if (self::frei($this->stand)) return 'frei';
        $n = self::nummer((string)($e['nummer'] ?? ''));
        return $n !== '' && in_array($n, self::testpatienten($this->stand), true) ? 'test' : '';
    }

    /** Warum sich der Patient nicht sicher zuordnen lässt; '' = geht. */
    private static function hindernis(array $e): string {
        if (self::nummer((string)($e['nummer'] ?? '')) === '') return 'Ohne Patientennummer lässt sich die Akte in T2med nicht sicher zuordnen. Bitte die Nummer im Verzeichnis eintragen.';
        if ((string)($e['geburt'] ?? '') === '' || trim((string)($e['nachname'] ?? '')) === '' || trim((string)($e['vorname'] ?? '')) === '') return 'Name oder Geburtsdatum fehlt im Verzeichnis. Ohne beides lässt sich die Akte in T2med nicht sicher zuordnen.';
        return '';
    }

    /** Dateiname ohne Hinweis auf die Person; andere Nummer, anderer Name, anderes Geburtsdatum oder anderer Tag = andere Datei. */
    private function kennung(array $e): string {
        return substr($this->secrets->mac(implode('|', [date('Y-m-d'), self::nummer((string)$e['nummer']), $e['geburt'], $e['nachname'], $e['vorname']]), self::ZWECK), 0, 32);
    }

    // ---- Lesen --------------------------------------------------------------------------------------------------------------

    private static function datei(string $art, string $k): string { return AkteProbe::$ordner . '/' . $art . '-' . $k . '.json'; }

    private static function schreiben(string $ziel, string $inhalt): bool {
        $tmp = AkteProbe::$ordner . '/.neu-' . bin2hex(random_bytes(8));
        $fh = @fopen($tmp, 'x');
        if (!$fh) return false;
        chmod($tmp, 0600);
        $ok = fwrite($fh, $inhalt) === strlen($inhalt);
        if (fclose($fh) && $ok && rename($tmp, $ziel)) return true;
        @unlink($tmp);
        return false;
    }

    private static function json(string $datei): ?array {
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) ? $d : null;
    }

    private function heute(string $k): ?array {
        $f = self::datei('heute', $k);
        if (!is_file($f)) return null;
        try { $d = json_decode($this->secrets->decrypt((string)@file_get_contents($f), self::ZWECK . ':' . $k), true); } catch (\RuntimeException) { $d = null; }
        return is_array($d) && date('Y-m-d', (int)($d['gelesen'] ?? 0)) === date('Y-m-d') ? $d : null;
    }

    /**
     * Stand für die Karte. $was: oeffnen (liest, außer es ist gerade erst geschehen) | neu (liest immer) | stand (nur nachsehen).
     * @return array{stand:string, daten:?array, meldung:string, gestartet:bool} stand: laeuft | fertig | fehler
     */
    public function holen(array $e, string $was): array {
        $aus = static fn(string $stand, ?array $d = null, string $m = '', bool $los = false): array => ['stand' => $stand, 'daten' => $d, 'meldung' => $m, 'gestartet' => $los];
        if (($m = self::hindernis($e)) !== '') return $aus('fehler', null, $m);
        if (!is_dir(AkteProbe::$ordner)) return $aus('fehler', null, self::INSTALLER);
        $k = $this->kennung($e);
        clearstatcache();
        $alt = $this->heute($k);
        $gilt = static fn(?array $d): bool => $d !== null && ($was === 'stand' || ($was !== 'neu' && $d['gelesen'] >= time() - self::FRISCH));
        $auftrag = self::datei('auftrag', $k);
        $ergebnis = self::datei('ergebnis', $k);
        if (is_file($auftrag)) {
            if ((int)@filemtime($auftrag) >= time() - AkteProbe::WARTEN || AkteProbe::beschaeftigt()) return $aus('laeuft', $alt);
            sleep(1);                                    // vielleicht beginnt der Dienst ihn gerade (zwischen zwei Aufträgen liest er kurz nichts)
            clearstatcache();
            if (!is_file($auftrag)) return $aus('laeuft', $alt);
            @unlink($auftrag);
            return $aus('fehler', $alt, self::INSTALLER);
        }
        if (is_file($ergebnis) && ($d = self::json($ergebnis)) !== null) {
            if (($d['stand'] ?? '') === 'laeuft') {
                if ((int)@filemtime($ergebnis) >= time() - AkteProbe::LAEUFT) {
                    $teil = self::json(self::datei('teil', $k));
                    return $aus('laeuft', self::mischen($teil, $alt), $teil && !$alt ? 'Ältere Einträge werden noch gelesen …' : '');
                }
                $d = ['stand' => 'fehler', 'meldung' => 'Das Lesen wurde unterbrochen. Bitte erneut versuchen.'];
            }
            $neu = ($d['stand'] ?? '') === 'fertig' ? self::mischen($d, $alt) : null;
            // Erst merken, dann löschen: Ein zweites Gerät am selben Patienten findet immer eins von beiden
            if ($neu) self::schreiben(self::datei('heute', $k), $this->secrets->encrypt((string)json_encode($neu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), self::ZWECK . ':' . $k));
            @unlink($ergebnis);
            @unlink(self::datei('teil', $k));
            if ($neu) {
                if ($gilt($neu)) return $aus('fertig', $neu);
                $alt = $neu;
            } elseif ($was === 'stand') return $aus('fehler', $alt, is_string($d['meldung'] ?? null) ? $d['meldung'] : 'Das Ergebnis ist nicht lesbar. Bitte erneut versuchen.');
        }
        // Ein anderes Gerät hat das Ergebnis schon abgeholt (dann ist es frisch) oder das Lesen ist gescheitert (dann steht das dabei)
        if ($was === 'stand') return $alt && $alt['gelesen'] >= time() - AkteProbe::LAEUFT ? $aus('fertig', $alt) : $aus('fehler', $alt, 'Das Lesen wurde unterbrochen. Bitte erneut versuchen.');
        if ($gilt($alt)) return $aus('fertig', $alt);
        $los = self::schreiben($auftrag, (string)json_encode(['art' => 'patient', 'nummer' => self::nummer((string)$e['nummer']), 'nachname' => trim((string)$e['nachname']), 'vorname' => trim((string)$e['vorname']),
            'geburtsdatum' => (string)$e['geburt'], 'nur_neues' => $alt !== null && ($alt['rest'] ?? '') === ''], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        return $los ? $aus('laeuft', $alt, '', true) : $aus('fehler', $alt, self::INSTALLER);
    }

    /** Heute Gelesenes aller Patienten löschen (nach jeder Änderung unter Einrichtung → T2med). */
    public static function vergessen(): void { foreach (glob(AkteProbe::$ordner . '/heute-*.json') ?: [] as $f) @unlink($f); }

    /** Neu Gelesenes mit dem, was heute schon gelesen wurde: Einträge vor dem neu gelesenen Zeitraum bleiben, alles darin wird ersetzt. */
    private static function mischen(?array $neu, ?array $alt): ?array {
        if ($neu === null) return $alt;
        $neu = ['gelesen' => (int)($neu['gelesen'] ?? 0), 'ab' => (string)($neu['ab'] ?? ''), 'bis' => (string)($neu['bis'] ?? ''), 'plan' => self::eintraege($neu['plan'] ?? null), 'impfungen' => self::eintraege($neu['impfungen'] ?? null),
            'rest' => is_string($neu['rest'] ?? null) ? $neu['rest'] : '', 'weitere' => ($neu['weitere'] ?? false) === true];
        if ($alt === null || $alt['ab'] >= $neu['ab']) return $neu;
        $frueher = static fn(array $l, array $da): array => array_values(array_filter($l, static fn(array $x): bool => substr($x['zeit'], 0, 10) < $neu['ab'] && !in_array($x, $da, true)));
        // Der heute schon gelesene Plan ist aus der Akte verschwunden: Ob davor ein älterer steht, weiß nur ein ganzes Lesen (rest ≠ '' löst es beim nächsten Mal aus)
        if (!$neu['plan'] && count($frueher($alt['plan'], [])) < count($alt['plan'])) return ['rest' => self::PLAN_WEG] + $neu;
        if (!$neu['plan']) $neu['plan'] = $frueher($alt['plan'], []);
        $neu['impfungen'] = [...$neu['impfungen'], ...$frueher($alt['impfungen'], $neu['impfungen'])];
        return ['ab' => $alt['ab'], 'rest' => $alt['rest'], 'weitere' => $neu['weitere'] || $alt['weitere']] + $neu;
    }

    /** @return list<array{zeit:string,text:string,gekuerzt:bool}> */
    private static function eintraege(mixed $l): array {
        $o = [];
        foreach (is_array($l) ? $l : [] as $x) if (is_array($x) && is_string($x['zeit'] ?? null) && is_string($x['text'] ?? null)) $o[] = ['zeit' => $x['zeit'], 'text' => $x['text'], 'gekuerzt' => ($x['gekuerzt'] ?? false) === true];
        return $o;
    }

    // ---- Text in Spalten ----------------------------------------------------------------------------------------------------

    /**
     * Zeile des Medikationsplans: letzte Klammer = Einnahme; „1-0-0-0“ = morgens, mittags, abends, nachts. Sonst bleibt alles wörtlich in „mittel“.
     * @return array{mittel:string, einnahme:string, zeiten:list<string>}
     */
    public static function mittel(string $zeile): array {
        $zeile = trim($zeile);
        if (!preg_match('/^(.*\S)\s*\(((?:[^()]|\([^()]*\))+)\)$/uD', $zeile, $m)) return ['mittel' => $zeile, 'einnahme' => '', 'zeiten' => []];
        $z = '(?:\d{1,3}(?:[.,\/]\d{1,3})?[¼½¾]?|[¼½¾])';
        return ['mittel' => $m[1], 'einnahme' => trim($m[2]), 'zeiten' => preg_match("/^($z)-($z)-($z)-($z)\$/uD", trim($m[2]), $t) ? array_slice($t, 1) : []];
    }

    /**
     * Eintrag „Impfung“ in Spalten; passt eine Zeile nicht zum Muster, null (dann wörtlich zeigen).
     * @return ?list<array{stoff:string, gegen:string, charge:string, ort:string}>
     */
    public static function impfung(string $text): ?array {
        $o = [];
        foreach (preg_split('/\n+/', trim($text)) ?: [] as $z) {
            if (!preg_match('/^Impfung mit (\S.*?) gegen (\S.*?) \(Ch\.B\.\s*([^()]*)\)\s*Injektionsort:\s*(\S.*)$/uD', trim($z), $m)) return null;
            $o[] = ['stoff' => $m[1], 'gegen' => $m[2], 'charge' => trim($m[3]), 'ort' => $m[4]];
        }
        return $o ?: null;
    }

    // ---- Karte --------------------------------------------------------------------------------------------------------------

    private static function tag(string $zeit): string {
        if (strlen($zeit) === 4) return $zeit;           // nur so genau, wie T2med es angibt
        if (strlen($zeit) === 7) return substr($zeit, 5) . '.' . substr($zeit, 0, 4);
        $t = $zeit === '' ? false : strtotime($zeit);
        return $t === false ? 'ohne Datum' : date('d.m.Y', $t);
    }

    /** Leere Karte für die Seite; den Inhalt holt akte.js danach, die Seite wartet nicht. '' = für diesen Patienten nichts zeigen. */
    public function karte(array $e, string $marke): string {
        $art = $this->fuer($e);
        if ($art === '') return '';
        return '<link rel="stylesheet" href="' . V::datei('akte.css') . '"><section class="card al-karte" data-akte="' . (int)$e['rid'] . '" data-marke="' . V::h($marke) . '" aria-labelledby="al-titel"><div class="kartenkopf"><h2 id="al-titel">Medikamente und Impfungen</h2>'
            . V::hilfe('Wörtlich aus den Einträgen „Medikationsplan“ und „Impfung“ der Akte in T2med. Das Datum ist das Datum des Eintrags. Beim Öffnen wird jedes Mal neu gelesen. '
                . 'Von außen nachgetragene Impfungen stehen nicht in der Akte, die Liste ist also kein Impfstatus. '
                . 'Praxisherz speichert nichts davon dauerhaft: Bis Mitternacht liegt es verschlüsselt im Arbeitsspeicher des Servers.')
            . ($art === 'test' ? '<span class="tag warn">Testpatient</span>' : '') . '<button type="button" class="ib al-neu" title="Neu laden" aria-label="Medikamente und Impfungen neu laden">' . V::icon('st:aktualisieren') . '</button></div>'
            . '<div class="al-inhalt" aria-live="polite"><p class="muted">Wird aus T2med gelesen …</p></div></section><script src="' . V::datei('akte.js') . '" defer></script>';
    }

    /** Inhalt der Karte. $r = holen(). Alles aus T2med geht nur als reiner Text hinaus. */
    public static function inhalt(array $r): string {
        $d = $r['daten'];
        $laeuft = $r['stand'] === 'laeuft';
        $o = $r['stand'] === 'fehler' ? '<p class="error" role="alert">' . V::h($r['meldung']) . ($d ? ' Unten steht der Stand von ' . date('H:i', $d['gelesen']) . ' Uhr.' : '') . '</p>' : '';
        if (!$d) return $o . ($laeuft ? '<p class="muted">Wird aus T2med gelesen …</p>' : '');
        $um = date('H:i', $d['gelesen']) . ($laeuft && $r['meldung'] === '' ? '<span class="al-laeuft"> – wird neu gelesen …</span>' : '');
        $zeitraum = 'Einträge vom ' . self::tag($d['ab']) . ' bis ' . self::tag($d['bis']);
        $nichts = static fn(string $satz): string => '<p class="al-nichts">' . $satz . ' <span class="muted">(' . $zeitraum . ', gelesen ' . $um . ')</span></p>';
        if ($d['weitere']) $o .= '<p class="error" role="alert">T2med hat nicht alle Einträge geliefert. Es kann etwas fehlen. ' . self::UNGELESEN . '</p>';
        $o .= '<div class="al-teile"><div class="al-teil"><h3>Medikationsplan</h3>';
        if (count($d['plan']) > 1) $o .= '<p class="error">T2med liefert mehrere Pläne, der jüngste ist nicht eindeutig. Bitte in T2med nachsehen, welcher gilt.</p>';
        foreach ($d['plan'] as $p) $o .= '<p class="al-stand al-vom">laut T2med' . ($p['zeit'] === '' ? ' ohne Datum' : ' vom ' . self::tag($p['zeit'])) . ', gelesen ' . $um . '</p>'
            . (self::alt($p['zeit']) ? '<p class="al-alt"><span class="tag warn">Dieser Plan ist über ein Jahr alt</span></p>' : '') . self::plan($p);
        if (!$d['plan']) $o .= $nichts('Keinen Medikationsplan in der Akte gefunden.');
        $o .= '</div><div class="al-teil"><h3>Impfungen in unserer Praxis</h3>'
            . ($d['impfungen'] ? '<p class="al-stand">laut T2med, ' . $zeitraum . ', gelesen ' . $um . '</p><p class="al-praxis">' . self::NUR_PRAXIS . '</p>' . self::impfungen($d['impfungen'])
                : $nichts('Keine Impfung in der Akte gefunden – auch in ImpfDocNE nachsehen.')) . '</div></div>';
        if ($laeuft) return $o . ($r['meldung'] !== '' ? '<p class="muted al-lauf">' . V::h($r['meldung']) . '</p>' : '');
        return $o . ($d['rest'] !== '' ? '<p class="al-rest">Einträge vor dem ' . self::tag($d['ab']) . ' sind nicht gelesen. ' . V::h($d['rest']) . '</p>' : '');
    }

    private static function alt(string $zeit): bool { return $zeit !== '' && substr($zeit, 0, 10) < date('Y-m-d', (int)strtotime('-1 year')); }

    private static function plan(array $p): string {
        $roh = array_values(array_filter(array_map('trim', explode("\n", $p['text'])), 'strlen'));
        if (!$roh) return '<p class="al-nichts">Der Eintrag enthält keinen Text. ' . self::UNGELESEN . '</p>';
        // Eine Klammer geht über zwei Zeilen: Dann ist eine Zeile nicht ein Mittel, Spalten wären geraten
        foreach ($roh as $z) if (substr_count($z, '(') !== substr_count($z, ')')) return '<p class="al-wort">' . nl2br(V::h(implode("\n", $roh))) . '</p>' . self::gekuerzt($p);
        $zeilen = array_map(self::mittel(...), $roh);
        $mit = (bool)array_filter(array_column($zeilen, 'zeiten'));
        $o = '<table class="al-plan"><thead><tr><th>Mittel</th>' . ($mit ? '<th class="z">morgens</th><th class="z">mittags</th><th class="z">abends</th><th class="z">nachts</th>' : '<th>Einnahme</th>') . '</tr></thead><tbody>';
        $quer = $mit ? ' colspan="4"' : '';
        foreach ($zeilen as $z) {
            $o .= '<tr><td>' . V::h($z['mittel']) . '</td>';
            if ($z['zeiten']) foreach (['morgens', 'mittags', 'abends', 'nachts'] as $i => $wann) $o .= '<td class="z' . ($z['zeiten'][$i] === '0' ? ' null' : '') . '" data-t="' . $wann . '">' . V::h($z['zeiten'][$i]) . '</td>';
            else $o .= '<td class="frei"' . $quer . '>' . V::h($z['einnahme']) . '</td>';
            $o .= '</tr>';
        }
        return $o . '</tbody></table>' . self::gekuerzt($p);
    }

    private static function gekuerzt(array $x): string { return $x['gekuerzt'] ? '<p class="error">Der Text ist gekürzt. ' . self::UNGELESEN . '</p>' : ''; }

    /** Je Krankheit (Schreibweise von T2med) die jüngste, alles andere unter „Alle zeigen“. Was nicht zum Muster passt, steht wörtlich da. */
    private static function impfungen(array $liste): string {
        $vorn = $alle = [];
        $da = [];
        usort($liste, static fn(array $a, array $b): int => (int)strtotime($b['zeit']) <=> (int)strtotime($a['zeit']));
        foreach ($liste as $x) {
            foreach (self::impfung($x['text']) ?? [null] as $i) {
                $z = self::impfzeile($x, $i);
                $alle[] = $z;
                $k = $i === null ? '' : mb_strtolower($i['gegen']);
                if ($i !== null && isset($da[$k])) continue;
                $da[$k] = true;
                if (count($vorn) < self::VORN) $vorn[] = $z;
            }
        }
        $tab = static fn(array $z): string => '<table class="al-impf"><thead><tr><th>Gegen</th><th>Datum</th><th>Impfstoff</th><th>Charge</th></tr></thead><tbody>' . implode('', $z) . '</tbody></table>';
        return $tab($vorn) . (count($alle) > count($vorn) ? '<details class="al-alle"><summary>Alle zeigen (' . count($alle) . ')</summary>' . $tab($alle) . '</details>' : '');
    }

    private static function impfzeile(array $x, ?array $i): string {
        $tag = '<td class="d" data-t="Datum">' . self::tag($x['zeit']) . '</td>';
        if ($i === null) return '<tr class="wort"><td class="g">Impfung</td>' . $tag . '<td colspan="2">' . ($x['text'] !== '' ? nl2br(V::h($x['text'])) : 'Eintrag ohne Text') . self::gekuerzt($x) . '</td></tr>';
        return '<tr><td class="g">' . V::h($i['gegen']) . '</td>' . $tag . '<td data-t="Impfstoff">' . V::h($i['stoff']) . '</td><td class="c" data-t="Charge">' . ($i['charge'] !== '' ? V::h($i['charge']) : '–')
            . (mb_strtolower($i['ort']) !== 'unbekannt' ? '<small>' . V::h($i['ort']) . '</small>' : '') . '</td></tr>';
    }

    // ---- Einrichtung → T2med ------------------------------------------------------------------------------------------------

    /** Formular auswerten; geprüft wird im root-Dienst noch einmal. */
    public static function ausFormular(array $post): array {
        $frei = trim((string)($post['freigabe'] ?? ''));
        $an = ($post['an'] ?? '') === '1';
        if ($frei !== '' && !T2medZugang::datumGueltig($frei)) throw new Problem('Bitte das Datum der Freigabe prüfen.', 422);
        if ($an && $frei === '') throw new Problem('Bitte eintragen, wann T2med das Lesen der Akte freigegeben hat.', 422);
        if ($an && $frei > date('Y-m-d')) throw new Problem('Das Datum der Freigabe liegt in der Zukunft.', 422);
        $test = [];
        foreach (preg_split('/[\s,;]+/', trim((string)($post['test'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $n) {
            if (($g = self::nummer($n)) === '') throw new Problem('Testpatienten: bitte nur Patientennummern aus T2med eintragen.', 422);
            $test[$g] = $g;
        }
        if (count($test) > 5) throw new Problem('Höchstens fünf Testpatienten.', 422);
        if ($test && ($post['erfunden'] ?? '') !== '1') throw new Problem('Bitte bestätigen, dass es erfundene Testpatienten sind.', 422);
        return ['an' => $an, 'freigabe' => $frei, 'test' => array_values($test)];
    }

    /** @param \Closure(string):string $name Name zur Patientennummer aus dem Verzeichnis ('' = nicht da) */
    public static function einstellung(array $stand, string $versteckt, bool $bereit, \Closure $name): string {
        $test = self::testpatienten($stand);
        $frei = self::frei($stand);
        $liste = '';
        foreach ($test as $n) $liste .= '<li>Nr. ' . V::h($n) . ': ' . (($w = $name($n)) !== '' ? V::h($w) : 'steht nicht im Verzeichnis') . '</li>';
        return '<h2>Medikamente und Impfungen aus der Akte</h2>' . V::quellen('fhir') . '<div id="akte-lesen"><p class="muted hilfe-zeile">Zeigt den Medikationsplan und die Impfungen aus der eigenen Praxis am Hausbesuch und in der Patientenübersicht.'
            . V::hilfe('Praxisherz liest die Akte nur, wenn jemand mit dem Recht „Akte“ den Patienten öffnet, höchstens zehn Jahre zurück. Es ändert nichts in T2med und speichert nichts dauerhaft. Wer das Recht hat, steht unter Einrichtung → Benutzer und Gruppen.') . '</p>'
            . '<p>' . ($frei ? '<span class="tag ok">Für alle Patienten, frei seit ' . self::tag($stand['freigabe']) . '</span>' : ($test ? '<span class="tag warn">Nur für Testpatienten</span>' : '<span class="tag opt">Aus</span>')) . '</p>'
            . ($bereit || (!$frei && !$test) ? '' : '<p class="error">Es fehlt die Anmeldung bei T2med. ' . V::ziel('t2med-geraet') . '</p>')
            . '<form method="post" action="/verwaltung/verbindungen" class="box wide">' . $versteckt . '<div class="form-zwei"><div>'
            . V::input('test', 'Testpatienten (Patientennummern)', 'text', implode(', ', $test), 'maxlength="80" autocomplete="off" inputmode="numeric" placeholder="z. B. 4711"') . ($liste !== '' ? '<ul class="small">' . $liste . '</ul>' : '')
            . '<label class="check"><input type="checkbox" name="erfunden" value="1"' . ($test ? ' checked' : '') . '> Das sind erfundene Testpatienten</label></div><div>'
            . V::input('freigabe', 'Freigabe durch T2med am (Anlage 2)', 'date', (string)($stand['freigabe'] ?? ''), 'max="' . date('Y-m-d') . '"')
            . '<label class="check"><input type="checkbox" name="an" value="1"' . ($frei ? ' checked' : '') . '> Für alle Patienten einschalten</label><p class="muted small">Erst, wenn T2med das Lesen der Akte für Praxisherz freigegeben hat.</p></div></div><button>Speichern</button></form></div>';
    }
}
