<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Alles für die Seite „DMP“, die Zahlen und das Merkmal am Patienten: je Patient eine Zeile. Gespeichert sind nur Tatsachen (Patienten::dmp, Patienten::dmpKandidaten) und Vermerke; was daraus folgt, hängt vom heutigen Tag ab und wird hier gerechnet. Namen stehen nicht dabei.
 */
final class DmpDaten {
    /** Praxistage bis „ohne Quittung“: Vorgabe, kleinster, größter Wert */
    public const WARTET = [7, 2, 20];
    /** Ab so vielen Dokumentationen, seit denen überhaupt keine Quittung mehr kam, sagt eine fehlende nichts mehr */
    public const STILL = 3;
    /** So viele Tage vor dem Zieltag zählt „ohne Termin“ im Menü */
    public const VORLAUF = 28;
    /** Stand eines Patienten, nach dem gefiltert wird */
    public const GRUPPEN = ['letzte' => 'Letzte Gelegenheit', 'ohne' => 'Ohne Termin', 'unbekannt' => 'Termin nicht bekannt', 'mit' => 'Mit Termin', 'naechstes' => 'Nächstes Quartal', 'beendet' => 'Einschreibung wohl beendet', 'ab' => 'Dokumentiert, aber noch nicht angekommen', 'gut' => 'In Ordnung', 'frei' => 'Programm nicht bekannt', 'fertig' => 'Für dieses Quartal erledigt', 'nein' => 'Will kein DMP', 'raus' => 'Nicht mehr im Programm', 'frueher' => 'Früher im Programm'];
    /** Überschriften der Liste in ihrer Reihenfolge, danach die übrigen GRUPPEN. „Letzte Gelegenheit“ steht in ihrem Abschnitt ganz oben. */
    public const ABSCHNITTE = ['da' => 'War schon da: jetzt dokumentieren', 'einladen' => 'Noch nicht da: einladen', 'termin' => 'Hat einen Termin', 'unbekannt' => 'Termin nicht bekannt', 'ab' => 'Dokumentiert, aber noch nicht angekommen'] + self::GRUPPEN;
    /** Was in diesem Quartal noch zu tun ist: das zeigt die Liste ohne Filter */
    public const DRAN = ['letzte', 'ohne', 'unbekannt', 'mit', 'beendet'];
    /** Kacheln: letzte | ohne (noch einladen) | ab (abschicken) | neu (neu einschreiben) | kandidaten */
    public const KACHELN = ['letzte', 'ohne', 'ab', 'neu', 'kandidaten'];

    /** @return array{q:string, heute:string, stand:string, kann:list<string>, dmp2:bool, quittungen:bool, quittung_bis:string, wartet:int, ziel:DmpZiel, termine:string, arten:bool} womit gerechnet wird; dmp2 = die Lieferung nennt den Stand der Dokumentationen; termine = '' | aus | neu | alt (Dmp::ohneTermine); arten = die Lieferung sagt, ob ein Kontakt persönlich war */
    public static function rahmen(\PraxisherzModul $k): array {
        $s = Patienten::stand() ?? []; $q = Quartal::laufend(); $heute = Quartal::heute(); $kann = array_values(array_filter((array)($s['dmp2'] ?? []), 'is_string')); $ab = Quartal::minus($q, 4); $da = false; $bis = ''; $raus = []; $arten = false;
        foreach (Patienten::dmp($k) as $x) if (($x['da'] ?? '') !== '') { $arten = true; break; }
        if (in_array('quittung', $kann, true)) foreach (Patienten::dmp($k) as $x) foreach ($x['doku'] ?? [] as $l) foreach ($l as $d) if (($d['stand'] ?? '') === 'quittiert' && $d['q'] >= $ab) { $da = true; $bis = max($bis, $d['stand_tag'] ?? ''); } elseif (($d['stand'] ?? '') === 'verschickt' && !isset($d['fehler'])) $raus[] = $d['stand_tag'] ?? '';
        if (count(array_filter($raus, static fn(string $t): bool => $t > $bis)) < self::STILL) $bis = '';      // Einzelne ohne Quittung: Da ging eher etwas verloren, das wird wie sonst angemahnt
        return ['q' => $q, 'heute' => $heute, 'stand' => $s === [] ? '' : Sicherung::tag((string)$s['stand']), 'kann' => $kann, 'dmp2' => isset($s['dmp2']), 'quittungen' => $da, 'quittung_bis' => $bis, 'wartet' => max(self::WARTET[1], min(self::WARTET[2], (int)Einst::lesen('dmp.wartet', self::WARTET[0]))), 'ziel' => DmpZiel::fuer($k), 'termine' => $s === [] ? 'aus' : Dmp::ohneTermine(), 'arten' => $arten];
    }

    /** Zustände je Programm zu allen, die irgendwann dokumentiert wurden, ohne Verstorbene. Asthma und COPD oder Diabetes 1 und 2 zugleich gibt es nicht: Das ältere fällt weg. @return array<string, array{nr:string, programme:list<array<string,mixed>>, tag:string, da:string, naechster:string, k:array<string,int>, w:string, ziffer:string}> */
    public static function je(\PraxisherzModul $k, ?array $r = null, ?string $nur = null): array {
        $r ??= self::rahmen($k); $alle = Patienten::dmp($k); $ds = DatenstelleStand::je($k);
        // Wer nur auf der Liste der Datenstelle steht, gehört auch dazu
        $schon = array_fill_keys(array_column($alle, 'nr'), true); foreach (Patienten::kennungen($k, array_map(strval(...), array_keys(array_diff_key($ds, $schon)))) as $nr => $n) $alle[$n] ??= ['nr' => (string)$nr, 'prog' => [], 'doku' => [], 'tag' => '', 'da' => '', 'fremd' => !Patienten::da() || Patienten::zurNummer($k, (string)$nr) === null];
        if ($nur !== null) $alle = array_intersect_key($alle, [$nur => 1]); $immer = $alle ? DmpMerker::alle($k) : []; $tot = Personen::verstorben(); $aus = []; $sperrt = array_map(static fn(array $x): array => $x['aus'] ?? [], Regelwerk::dmpProgramme($r['q']));
        foreach ($alle as $n => $x) {
            if (isset($tot[$x['nr']])) continue;
            $d = $immer[$x['nr']] ?? DmpMerker::LEER; $prog = [];
            foreach ($x['prog'] + array_fill_keys(array_keys($ds[$x['nr']] ?? []), '') as $p => $wann) {
                $p = (string)$p; $e = $ds[$x['nr']][$p] ?? null; $dok = $x['doku'][$p] ?? []; $y = DatenstelleRechnen::programm($p, $dok, $wann, DmpMerker::abstand($d, $p), $e, DatenstelleStand::liste($k, (string)($dok[0]['arzt'] ?? $e['arzt'] ?? ''), $r['q']), $r); $raus = $d['raus'][$p] ?? null; if ($raus !== null && (max($y['letzte'], $y['doku']['q'] ?? '') > $raus['q'] || DmpMerker::spaeter($raus, [[$y['letzte'], $y['am']]]) || ($e !== null && ($e['erwartet'] !== '' || $e['gruende']) && $e['stand'] > Quartal::tagVon((int)$raus['zeit'])))) $raus = null;
                $prog[$p] = $y + ['raus' => $raus !== null, 'vermerk' => $raus, 'spaet' => self::spaet($dok, $r['q'], $y['art'])];
            }
            foreach ($sperrt as $p => $l) foreach ($l as $z) if (isset($prog[$p], $prog[$z]) && $prog[$p]['letzte'] < $prog[$z]['letzte'] && !($prog[$p]['ds']['erwartet'] ?? false) && ($prog[$p]['ds']['nachreichen'] ?? null) === null) unset($prog[$p]);
            $aus[(string)$n] = ['nr' => (string)$x['nr'], 'programme' => array_values($prog), 'tag' => $x['tag'], 'da' => $x['da'], 'naechster' => $x['naechster_termin'] ?? '', 'k' => $x['k'] ?? [], 'w' => $x['w'] ?? '', 'ziffer' => $x['ziffer'] ?? '', 'fremd' => $x['fremd'] ?? false];
        }
        return $aus;
    }

    /** Erst in diesem Quartal verschickt, aber für ein früheres dokumentiert: Das verwechselt man leicht. @param list<array<string,mixed>> $dok aus „dmp2“ @return ?array{q:string, tag:string} null = nein, oder für dieses Quartal fehlt nichts */
    public static function spaet(array $dok, string $q, string $art): ?array {
        if (!in_array($art, DmpStand::OFFEN, true) || array_filter($dok, static fn(array $d): bool => $d['q'] >= $q)) return null;
        foreach ($dok as $d) if (in_array($d['stand'] ?? '', ['verschickt', 'quittiert'], true) && !isset($d['fehler']) && ($d['quittung'] ?? '') !== 'nein' && ($d['stand_tag'] ?? '') >= Quartal::beginn($q)) return ['q' => $d['q'], 'tag' => $d['stand_tag']];
        return null;
    }

    /**
     * Die ganze Seite. @return array{rahmen:array<string,mixed>, zeilen:list<array<string,mixed>>, kandidaten:list<array<string,mixed>>, kacheln:array<string,int>, fristen:array{frueh:?array<string,mixed>, normal:array<string,mixed>, programme:list<string>}, gruppe:int, noetig:int, woche:int, offen:int, nachsehen:int, unbekannt:int, knapp:bool, genehmigung:array{offen:list<string>, nein:list<string>, endet:list<array<string,mixed>>}}
     *   zeilen: siehe zeile(); gruppe = so viele jetzt noch in dieser Woche einladen; noetig = so viele je Woche wären nötig, ohne Obergrenze; woche = in dieser Woche schon eingeladen; offen = noch einzuladen; nachsehen = dazu so viele, die erst jemand prüfen muss (einzeln einladen geht); unbekannt = eingeladen wird nicht, weil die Sicherung neue Termine nicht kennt; knapp = zu wenig Praxistage übrig
     */
    public static function alle(\PraxisherzModul $k): array {
        $r = self::rahmen($k); $je = self::je($k, $r); $zeilen = self::zeilen($k, $r, $je); $kand = DmpKandidaten::liste($k, $je); $q = $r['q'];
        $kacheln = array_fill_keys(self::KACHELN, 0); foreach ($zeilen as $z) foreach ($z['kacheln'] as $x) $kacheln[$x]++; foreach ($kand as $x) if ($x['versteckt'] === '') $kacheln['kandidaten']++;
        $teil = Qualifikationen::programme(); $benutzt = []; foreach ($zeilen as $z) foreach ($z['programme'] as $p) if (!$p['raus'] && $p['letzte'] >= Quartal::minus($q, 4)) $benutzt[$p['p']] = true;
        $offen = $nein = []; foreach ($benutzt as $p => $_) if (($s = $teil[$p]['stand'] ?? '') === 'offen') $offen[$teil[$p]['id']] = $teil[$p]['name']; elseif ($s === 'nein') $nein[$teil[$p]['id']] = $teil[$p]['name'];
        [$frueh, $frist] = DmpZiel::frueh($q); $ein = self::gruppe($zeilen, $q); $jeZiel = []; foreach ($ein as $z) $jeZiel[$z['ziel']['ziel']] = ($jeZiel[$z['ziel']['ziel']] ?? 0) + 1;
        $knapp = $r['ziel']->knapp($q, $r['heute']); $noetig = $knapp ? 0 : max(DmpEinladung::plan(), DmpZiel::gruppe($jeZiel, $r['heute'], PHP_INT_MAX)); $schon = DmpEinladung::dieseWoche(); $gruppe = min(count($ein), max(0, min($noetig, DmpEinladung::jeWoche()) - $schon));
        return ['rahmen' => $r, 'zeilen' => $zeilen, 'kandidaten' => $kand, 'kacheln' => $kacheln, 'fristen' => ['frueh' => $frist === '' ? null : $r['ziel']->tage($q, true), 'normal' => $r['ziel']->tage($q, false), 'programme' => $frueh],
            'gruppe' => $gruppe, 'noetig' => $noetig, 'woche' => $schon, 'offen' => count($ein), 'nachsehen' => $kacheln['ohne'] - count($ein), 'unbekannt' => count(array_filter($zeilen, static fn(array $z): bool => $z['wartet'])), 'knapp' => $knapp, 'genehmigung' => ['offen' => array_values($offen), 'nein' => array_values($nein), 'endet' => Qualifikationen::programmeEnden()]];
    }

    /** Eine einzelne Zeile, zum Beispiel für die Patientenansicht; null = nicht im DMP. @return ?array<string,mixed> */
    public static function eine(\PraxisherzModul $k, string $kennung): ?array { $r = self::rahmen($k); return self::zeilen($k, $r, self::je($k, $r, $kennung))[0] ?? null; }

    /**
     * Zeilen in der Reihenfolge der Liste: kennung, nr, gruppe (GRUPPEN), abschnitt (ABSCHNITTE), kacheln, programme (DmpStand::programm, dazu raus, vermerk, nein, erledigt = in diesem Quartal von Hand erledigt {wer, zeit} oder null), art (der dringendste Zustand), dringend, ziel (DmpZiel::patient), termin {art, tag, text, spaeter, war}, bogen '' | offen | da,
     * marken [[Text, Stufe]], versand (das Dringendste zum Abschicken) oder null, nachreichen (Programme, zu denen laut Datenstelle Erklärung oder Erstdokumentation fehlt), fremd (steht nicht in der Lieferung, nur auf der Liste der Datenstelle), ankommen (alles, was fehlt, ist geschrieben und muss nur noch ankommen: kein Termin nötig), arzt (Kürzel), nein (gilt für alle Programme, die noch laufen) {wer, zeit, wieder, fuer}, blut, blutfehlt, wartet (Einladen erst nach der nächsten Sicherung), weiter, nicht (die Basis hat ihn nicht übernommen), fertig (alles, was offen ist, von Hand erledigt), dokumentieren (war persönlich da, ohne neuen Termin: nicht mehr einladen, sondern dokumentieren), weg (nicht mehr bei uns oder nur zur Vertretung hier), vertretung (steht nur noch unter „Abschicken“), tag und da (letzter Kontakt in diesem Quartal, davon persönlich), zuletzt und zuletztda (dasselbe, egal wann; sagt die Lieferung nicht, ob ein Kontakt persönlich war, zählt jeder), naechstes (dran im nächsten Quartal: {q, termin, weiter} oder null), knopf
     * termin.art = mit | kein | unbekannt | war (Tag vorbei, Dokumentation fehlt noch)
     * @return list<array<string,mixed>>
     */
    private static function zeilen(\PraxisherzModul $k, array $r, array $je): array {
        $q = $r['q']; $heute = $r['heute']; $vor = Quartal::minus($q, -1); $beginn = Quartal::beginn($q); $ende = Quartal::ende($q); $ab = Quartal::minus($q, 4); $immer = DmpMerker::alle($k); $einl = DmpEinladung::stand(); $knapp = $r['ziel']->knapp($q, $heute); $aus = []; $zielTage = [];
        $merk = [$q => Patienten::gemerkt($k, array_values(Dmp::MERKER), $q), $vor => Patienten::gemerkt($k, [Dmp::MERKER['weiter']], $vor)]; $gilt = static fn(?array $m, string $w): ?array => $m === null || (($m['w'] ?? '') !== '' && $w !== '' && $m['w'] !== $w) ? null : $m;
        foreach ($je as $n => $x) {
            $nr = $x['nr']; $fremd = Auslassen::vertretung($nr); $d = $immer[$nr] ?? DmpMerker::LEER; $dok = DmpMerker::dok($x['programme']); $laeuft = []; $nein = null; $prog = []; $fertig = $gilt($merk[$q][$n][Dmp::MERKER['fertig']] ?? null, $x['w']); if (!$r['arten']) $x['da'] = $x['tag'];
            foreach ($x['programme'] as $p) { $p['nein'] = DmpMerker::nein($d, $p['p'], $dok, $heute); $p['frueher'] = $p['letzte'] < $ab && $p['versand'] === null && !($p['ds']['erwartet'] ?? false) && ($p['ds']['nachreichen'] ?? null) === null; $p['erledigt'] = $fertig !== null && !$p['raus'] && !$p['frueher'] && $p['nein'] === null && in_array($p['art'], [...DmpStand::OFFEN, 'beendet'], true) && (!isset($fertig['p']) || in_array($p['p'], $fertig['p'], true)) ? ['wer' => $fertig['wer'], 'zeit' => $fertig['zeit']] : null; $prog[] = $p; if ($p['raus'] || $p['frueher']) continue; if ($p['nein'] !== null) $nein = $p['nein']; else $laeuft[] = $p; }
            // Einzeln Erledigtes zählt für dieses Quartal nicht mehr mit; ist alles erledigt, geht der Patient aus der Liste
            $vorher = $laeuft; $rest = array_filter($laeuft, static fn(array $p): bool => $p['erledigt'] === null && in_array($p['art'], [...DmpStand::OFFEN, 'beendet'], true)); if ($rest || !array_filter(array_column($laeuft, 'erledigt'))) { $fertig = null; $laeuft = array_values(array_filter($laeuft, static fn(array $p): bool => $p['erledigt'] === null)); }
            $offen = array_values(array_filter($laeuft, static fn(array $p): bool => in_array($p['art'], DmpStand::OFFEN, true))); $ist = static fn(string $a): bool => in_array($a, array_column($laeuft, 'art'), true);
            $ankommen = $offen !== [] && !array_filter($offen, static fn(array $p): bool => !($p['ds']['ankommen'] ?? false));
            $art = match (true) { $ist('letzte') => 'letzte', $offen !== [] => 'dran', $ist('beendet') => 'beendet', $ist('frei') => 'frei', $ist('doku') => 'doku', $laeuft !== [] => 'ordnung', default => '' };
            $zielZu = static function (array $l) use (&$zielTage, $r, $q, $heute): array { $fuer = array_column($l, 'p'); return $zielTage[implode(',', $fuer)] ??= $r['ziel']->patient($q, $fuer, $heute); }; $ziel = $zielZu($offen ?: $laeuft);
            // „platz“ = Platz in der Liste: einzeln Erledigtes zählt weiter mit, sonst springt der Patient beim Klick auf ein Feld an eine andere Stelle
            $platz = array_values(array_filter($vorher, static fn(array $p): bool => in_array($p['art'], DmpStand::OFFEN, true))); $platz = count($vorher) === count($laeuft) ? null : [in_array('letzte', array_column($platz, 'art'), true) ? 0 : 1, array_filter($vorher, static fn(array $p): bool => $p['dringend'] && in_array($p['art'], [...DmpStand::OFFEN, 'beendet'], true)) ? 0 : 1, $zielZu($platz ?: $vorher)['ziel']];
            $w = $gilt($merk[$q][$n][Dmp::MERKER['weiter']] ?? null, $x['w']); $naechst = $gilt($merk[$vor][$n][Dmp::MERKER['weiter']] ?? null, $x['w']);
            $nicht = $w !== null && self::nicht($k, $w);
            if ($nicht && !isset($w['nicht'])) Patienten::merken($k, $n, Dmp::MERKER['weiter'], $q, 'gesendet', ['nicht' => true] + array_diff_key($w, ['wer' => 1, 'zeit' => 1]), $w['wer']);      // die Basis hält nur die letzten Ergebnisse bereit
            $e = $einl[$nr] ?? ['bogen' => '', 'termin' => '', 'vor' => '']; $blut = ($d['blut']['q'] ?? '') === $q; $termin = self::termin($r, $x, $e, $beginn, $ende);
            $versand = null; foreach ($prog as $p) if ($p['versand'] !== null && ($versand === null || self::rangVersand($p['versand']) < self::rangVersand($versand))) $versand = $p['versand'] + ['p' => $p['p']];
            $nachreichen = array_values(array_column(array_filter($prog, static fn(array $p): bool => !$p['raus'] && ($p['ds']['nachreichen'] ?? null) !== null), 'p'));
            // Wer ist im nächsten Quartal dran? Auch, wer jetzt nur noch schwer unterkommt, solange es nicht die letzte Gelegenheit ist und die Datenstelle nichts erwartet
            $dringend = array_filter($offen, static fn(array $p): bool => $p['dringend']) !== []; $spaet = $art === 'dran' && $knapp && !$dringend && $termin['art'] !== 'mit' && $x['da'] < $beginn && !array_filter($offen, static fn(array $p): bool => $p['ds']['erwartet'] ?? false); $morgen = $spaet || array_filter($laeuft, static fn(array $p): bool => in_array($p['art'], ['doku', 'ordnung'], true) && $p['dran'] === $vor) !== [];
            $dann = $x['naechster'] > $ende && $x['naechster'] <= Quartal::ende($vor) ? $x['naechster'] : ($e['termin'] > $ende ? $e['termin'] : '');
            $gruppe = match (true) {
                $fertig !== null => 'fertig', $art === '' => $nein !== null ? 'nein' : (array_filter($prog, static fn(array $p): bool => $p['raus']) ? 'raus' : 'frueher'), $art === 'letzte' => 'letzte', $spaet => 'naechstes',
                $art === 'dran' && $ankommen && $termin['art'] !== 'mit' => 'ab', $art === 'dran' => ['mit' => 'mit', 'unbekannt' => 'unbekannt'][$termin['art']] ?? 'ohne', $art === 'beendet' => 'beendet', $art === 'frei' => 'frei', array_filter(array_column($laeuft, 'fehlt')) !== [] => 'ab', default => 'gut' };
            $jetzt = in_array($gruppe, ['letzte', 'ohne', 'unbekannt', 'mit'], true); $hier = $jetzt && !$ankommen && $x['da'] >= $beginn;
            $abschnitt = match (true) { !$jetzt => $gruppe, $hier => 'da', $termin['art'] === 'mit' => 'termin', $ankommen => 'ab', $termin['art'] === 'unbekannt' => 'unbekannt', default => 'einladen' };
            if ($fremd && $versand === null && !$nachreichen) continue;      // Vertretungspatient: Nur was hier schon dokumentiert ist, muss noch hinaus
            $weg = $fremd || Auslassen::ist($nr); $zu = !$weg && $fertig === null && ($w === null || $nicht); $kacheln = []; $dokumentieren = false;
            if ($art === 'letzte' && !$weg && $fertig === null) $kacheln[] = 'letzte';
            $wartet = $zu && !$ankommen && !$hier && in_array($gruppe, ['letzte', 'ohne', 'unbekannt'], true) && $termin['art'] === 'unbekannt' && $r['termine'] === 'alt';
            if ($zu && !$wartet && !$ankommen && in_array($gruppe, ['letzte', 'ohne', 'unbekannt'], true) && $termin['art'] !== 'mit') { if ($hier) $dokumentieren = true; else $kacheln[] = 'ohne'; }
            if ($versand !== null || $nachreichen) $kacheln[] = 'ab'; if ($gruppe === 'beendet' && !$weg) $kacheln[] = 'neu';
            $marken = []; if ($e['bogen'] === 'da' && $termin['art'] !== 'mit' && $offen && !$hier) $marken[] = ['Fragebogen da, Termin fehlt', 'warn']; elseif ($e['bogen'] === 'offen') $marken[] = ['Fragebogen verschickt', '']; elseif ($e['bogen'] === 'da') $marken[] = ['Fragebogen ist da', 'ok'];
            $blutfehlt = $termin['art'] === 'mit' && !$blut && $e['vor'] === 'fehlt'; if ($blut && $offen) $marken[] = ['Keine Blutabnahme nötig', ''];
            if ($termin['art'] === 'mit' && !$blut) { if ($blutfehlt) $marken[] = ['Blutabnahme fehlt', 'warn']; elseif (preg_match('/^\d{4}-/', $e['vor']) === 1) $marken[] = ['Blutabnahme am ' . Quartal::tag($e['vor'], false), 'ok']; }
            $aus[] = ['kennung' => (string)$n, 'nr' => $nr, 'gruppe' => $gruppe, 'abschnitt' => $abschnitt, 'dokumentieren' => $dokumentieren, 'kacheln' => $kacheln, 'programme' => $prog, 'art' => $art, 'dringend' => $dringend || $art === 'letzte' || array_filter($laeuft, static fn(array $p): bool => $p['art'] === 'beendet' && ($p['ds']['lage'] ?? '') !== 'nicht') !== [], 'ziel' => $ziel, 'termin' => $termin, 'bogen' => $e['bogen'], 'marken' => $marken, 'versand' => $versand, 'nachreichen' => $nachreichen, 'fremd' => $x['fremd'], 'ankommen' => $ankommen,
                'arzt' => (string)(array_values(array_filter(array_column($prog, 'arzt')))[0] ?? ''), 'nein' => $laeuft ? null : $nein, 'blut' => $blut, 'blutfehlt' => $blutfehlt, 'wartet' => $wartet, 'weiter' => $w, 'nicht' => $nicht, 'fertig' => $fertig, 'weg' => $weg, 'vertretung' => $fremd, 'tag' => $x['tag'] >= $beginn ? $x['tag'] : '', 'da' => $x['da'] >= $beginn ? $x['da'] : '', 'zuletzt' => $x['tag'], 'zuletztda' => $x['da'],
                'naechstes' => $morgen && !$weg && $nein === null ? ['q' => $vor, 'termin' => $dann, 'weiter' => $naechst] : null, 'w' => $x['w'], 'platz' => $platz];
        }
        $g = array_flip(array_keys(self::ABSCHNITTE)); $rang = static fn(array $z): array => [$g[$z['abschnitt']], min($z['art'] === 'letzte' ? 0 : 1, $z['platz'][0] ?? 1), min($z['dringend'] ? 0 : 1, $z['platz'][1] ?? 1), $z['abschnitt'] === 'termin' ? $z['termin']['tag'] : '', $z['platz'][2] ?? $z['ziel']['ziel'], min([...array_column($z['programme'], 'letzte'), '9']), $z['nr']];
        $sort = array_map($rang, $aus); asort($sort); return array_values(array_replace($sort, $aus));
    }
    /** Hat die Basis diesen Weitergegebenen nicht übernommen? @param array<string,mixed> $w Vermerk „weiter“ */
    public static function nicht(\PraxisherzModul $k, array $w): bool { return ($w['nicht'] ?? in_array($w['i'] ?? -1, Merken::je('dmpergebnisse', static fn(): array => Uebergabe::ergebnisse($k))[$w['u'] ?? '']['nicht'] ?? [], true)) === true; }
    /** Darf auf die Anrufliste: ohne Termin und noch nicht weitergegeben, oder vor dem Termin fehlt die Blutabnahme. @param array<string,mixed> $z Zeile */
    public static function anrufbar(array $z): bool { return ($z['blutfehlt'] && ($z['weiter']['ziel'] ?? '') !== 'anruf') || ($z['termin']['art'] !== 'mit' && !$z['ankommen'] && in_array($z['gruppe'], ['letzte', 'ohne', 'unbekannt', 'naechstes', 'beendet'], true) && ($z['weiter'] === null || $z['nicht'])); }
    private static function rangVersand(array $v): array { return [['fehler' => 0, 'nein' => 0, 'verloren' => 0, 'fertig' => 1, 'offen' => 1, 'angefangen' => 2, 'wartet' => 3][$v['art']], $v['frist']]; }

    /** @return array{art:string, tag:string, text:string, spaeter:string, bekannt:bool} bekannt = es ist sicher der Termin zur Einladung */
    private static function termin(array $r, array $x, array $e, string $beginn, string $ende): array {
        $t = Termine::tag(['nr' => $x['nr'], 'naechster_termin' => $x['naechster']]); $sicher = $e['termin'] !== '' && $e['termin'] >= $r['heute'] && $e['termin'] <= $ende; $tag = $sicher ? $e['termin'] : ($t !== '' && $t <= $ende ? $t : '');
        if ($tag !== '') return ['art' => 'mit', 'tag' => $tag, 'text' => 'Termin am ' . Quartal::tag($tag, false) . ($sicher ? '' : ', Anlass nicht bekannt'), 'spaeter' => '', 'bekannt' => $sicher];
        $spaeter = max($t, $e['termin'] > $ende ? $e['termin'] : ''); $war = ''; foreach ([$e['termin'], $x['naechster'], $x['da']] as $w) if ($w !== '' && $w >= $beginn && $w < $r['heute']) $war = max($war, $w);
        if ($war !== '') return ['art' => 'war', 'tag' => $war, 'text' => 'War am ' . Quartal::tag($war, false) . ' da? Dokumentation fehlt noch.', 'spaeter' => $spaeter, 'bekannt' => $war === $e['termin']];
        return ['art' => $r['termine'] === '' ? 'kein' : 'unbekannt', 'tag' => '', 'text' => ($r['termine'] === '' ? 'kein Termin' : 'Termin nicht bekannt') . ($spaeter !== '' ? ', nächster am ' . Quartal::tag($spaeter) : ''), 'spaeter' => $spaeter, 'bekannt' => false];
    }

    /** Fehlt für dieses Programm in diesem Quartal noch etwas, das sich als erledigt vermerken lässt? @param array<string,mixed> $p aus zeilen() */
    public static function vermerkbar(array $p): bool { return !$p['raus'] && !$p['frueher'] && $p['nein'] === null && $p['erledigt'] === null && in_array($p['art'], [...DmpStand::OFFEN, 'beendet'], true); }

    /** Darf Praxisherz ihn mit der Gruppe oder von selbst einladen? Nur, wenn mindestens ein Programm, das dran ist, nicht bloß laut T2med dran ist. @param array<string,mixed> $z Zeile */
    public static function vonSelbst(array $z): bool { return array_filter($z['programme'], static fn(array $p): bool => !$p['raus'] && $p['nein'] === null && !$p['frueher'] && $p['erledigt'] === null && in_array($p['art'], DmpStand::OFFEN, true) && ($p['ds']['einladen'] ?? true)) !== []; }
    /** Wen „Nächste Gruppe einladen“ und das Einladen von selbst nehmen: ohne die, bei denen erst jemand nachsehen soll. @param list<array<string,mixed>> $zeilen @return list<array<string,mixed>> */
    public static function gruppe(array $zeilen, string $q): array { return array_values(array_filter(self::einzuladen($zeilen, $q), self::vonSelbst(...))); }
    /** Zu welchen Programmen gehört der Termin? Nicht zu dem, was schon geschrieben ist und nur noch ankommen muss. @param array<string,mixed> $z Zeile @param string $q laufendes oder nächstes Quartal @return list<string> */
    public static function zumTermin(array $z, string $q): array {
        $l = Quartal::laufend(); return array_values(array_column(array_filter($z['programme'], static fn(array $p): bool => !$p['raus'] && $p['nein'] === null && !$p['frueher'] && ($q !== $l ? $p['dran'] <= $q : $p['erledigt'] === null && in_array($p['art'], DmpStand::OFFEN, true) && !($p['ds']['ankommen'] ?? false))), 'p'));
    }
    /** Wen man von Hand trotzdem einladen kann: dazu, wer schon da war und dokumentiert werden soll. @param list<array<string,mixed>> $zeilen @return list<array<string,mixed>> */
    public static function einladbar(array $zeilen, string $q): array { return [...self::einzuladen($zeilen, $q), ...($q === Quartal::laufend() ? array_filter($zeilen, static fn(array $z): bool => $z['dokumentieren'] && $z['termin']['art'] !== 'unbekannt') : [])]; }
    /** Wer jetzt eingeladen werden kann, die Dringenden zuerst, dann Asthma und COPD, dann die übrigen; $q = laufendes oder nächstes Quartal. @param list<array<string,mixed>> $zeilen @return list<array<string,mixed>> */
    public static function einzuladen(array $zeilen, string $q): array {
        if ($q !== Quartal::laufend()) return array_values(array_filter($zeilen, static fn(array $z): bool => ($z['naechstes']['q'] ?? '') === $q && $z['naechstes']['termin'] === '' && $z['naechstes']['weiter'] === null));
        $l = array_values(array_filter($zeilen, static fn(array $z): bool => in_array('ohne', $z['kacheln'], true)));
        usort($l, static fn(array $a, array $b): int => [$a['dringend'] ? 0 : 1, $a['ziel']['ziel'], $a['nr']] <=> [$b['dringend'] ? 0 : 1, $b['ziel']['ziel'], $b['nr']]); return $l;
    }

    /**
     * Filter, alle zugleich. @param array{r?:string, p?:string, s?:string, a?:string, t?:string, z?:string, d?:bool, nein?:bool, weg?:bool} $f r = Kachel; p = Programm; s = Gruppe (GRUPPEN) oder 'alle'; a = Arzt; t = mit | ohne | unbekannt | ein (schon eingeladen oder auf der Anrufliste) | neu (noch nicht) | blut (Blutabnahme fehlt); z = Zuschlag offen | vorbei; d = nur dringende; nein, weg = auch die
     *   ohne r und s: was in diesem Quartal dran ist (DRAN) @param list<array<string,mixed>> $zeilen @return list<array<string,mixed>>
     */
    public static function filtern(array $zeilen, array $f): array {
        $r = $f['r'] ?? ''; $s = $f['s'] ?? ''; $gruppen = $s === 'alle' ? array_keys(self::GRUPPEN) : ($s !== '' ? [$s] : ($r !== '' ? array_keys(self::GRUPPEN) : self::DRAN)); if ($f['nein'] ?? false) $gruppen[] = 'nein';
        return array_values(array_filter($zeilen, static fn(array $z): bool => in_array($z['gruppe'], $gruppen, true) && ($z['gruppe'] !== 'nein' || $r === 'ab' || $s === 'nein' || ($f['nein'] ?? false)) && (!$z['weg'] || $r === 'ab' || (($f['weg'] ?? false) && !$z['vertretung'])) && ($r === '' || in_array($r, $z['kacheln'], true))
            && (($f['p'] ?? '') === '' || in_array($f['p'], array_column($z['programme'], 'p'), true)) && (($f['a'] ?? '') === '' || $z['arzt'] === $f['a']) && (($f['z'] ?? '') === '' || $z['ziel']['zuschlag'] === $f['z']) && (!($f['d'] ?? false) || $z['dringend'])
            && match ($f['t'] ?? '') { 'mit' => $z['termin']['art'] === 'mit', 'ohne' => in_array($z['termin']['art'], ['kein', 'war'], true), 'unbekannt' => $z['termin']['art'] === 'unbekannt', 'ein' => $z['weiter'] !== null && !$z['nicht'], 'neu' => $z['termin']['art'] !== 'mit' && ($z['weiter'] === null || $z['nicht']), 'blut' => $z['blutfehlt'], default => true }));
    }

    // ---- Zahlen
    /** Gibt es etwas zu zeigen: eine Lieferung aus T2med oder eine Liste der Datenstelle? */
    public static function da(): bool { return Patienten::stand() !== null || DatenstelleStand::da(); }
    /** Für die Zuständigkeiten. @return array{'dmp-ohne-termin':int, 'dmp-versand':int, 'dmp-kandidaten':int} */
    public static function zahlen(\PraxisherzModul $k): array {
        if (!self::da()) return ['dmp-ohne-termin' => 0, 'dmp-versand' => 0, 'dmp-kandidaten' => 0];
        $r = self::rahmen($k); $je = self::je($k, $r); $z = self::zeilen($k, $r, $je); $n = static fn(string $x): int => count(array_filter($z, static fn(array $y): bool => in_array($x, $y['kacheln'], true)));
        return ['dmp-ohne-termin' => $n('ohne') + count(array_filter(array_column($z, 'dokumentieren'))), 'dmp-versand' => $n('ab'), 'dmp-kandidaten' => count(array_filter(DmpKandidaten::liste($k, $je), static fn(array $x): bool => $x['versteckt'] === '' && $x['gruppe'] !== 'frueher'))];
    }
    public static function zaehler(\PraxisherzModul $k): int { return array_sum(self::zaehlerTeile($k)); }
    /** Für das Menü und „Mein Überblick“: letzte Gelegenheit ohne Termin (auch wer schon da war) oder noch nicht angekommen, Fehler beim Versand und was nachzureichen ist immer, alle übrigen ohne Termin erst vier Wochen vor ihrem Zieltag. Jeder zählt einmal. @return array{letzte:int, nachreichen:int, fehler:int, bald:int} */
    public static function zaehlerTeile(\PraxisherzModul $k): array {
        $n = ['letzte' => 0, 'nachreichen' => 0, 'fehler' => 0, 'bald' => 0]; if (!Dmp::mitZaehler() || !self::da()) return $n;
        $r = self::rahmen($k);
        foreach (self::zeilen($k, $r, self::je($k, $r)) as $z) { $ohne = $z['dokumentieren'] || in_array('ohne', $z['kacheln'], true); if (($ohne || $z['ankommen']) && $z['art'] === 'letzte') $n['letzte']++; elseif ($z['nachreichen']) $n['nachreichen']++; elseif (in_array($z['versand']['art'] ?? '', ['fehler', 'nein', 'verloren'], true)) $n['fehler']++; elseif ($ohne && $r['heute'] >= DmpStand::plus($z['ziel']['ziel'], -self::VORLAUF)) $n['bald']++; }
        return $n;
    }
}
