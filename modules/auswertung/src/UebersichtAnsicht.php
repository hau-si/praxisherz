<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Karten für die Reiter der Übersicht: „Abrechnung prüfen“ (kurz und ganz), EBM | HZV | GOÄ, Prüfzeit je Tag, Alter der Patienten, Liste je Regel. Nur Summen, nie ein Name; ein Klick führt zu den Patienten.
 * Prüfzeit je Tag und Alter stehen schon gerechnet bei den Hinweisen (Patienten::pruefminuten|alter); ohne den Schalter der Basis gibt es sie nicht.
 */
final class UebersichtAnsicht extends Ansicht {
    /** Gruppe → [Name, Symbol, Satz] in der Reihenfolge der Karte */
    private const PRUEFEN = ['nachtrag' => ['Nachtrag', 'plus', 'Nicht eingetragen oder andere Ziffer?'], 'pruefen' => ['Bitte prüfen', 'suche', 'Diagnose fehlt oder nur Verdacht'],
        'gestrichen' => ['Wird gestrichen', 'warnung', 'Geht so nicht zusammen'], 'potenzial' => ['Potenziale', 'stern', 'Vorsorge, Geriatrie, DMP, Neues']];
    private const MONATE = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const WOCHE = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    private const REGELN = 8;

    /** Quartal der Hinweise: das gewählte, wenn es dazu welche gibt, sonst das laufende */
    private static function hinweisQuartal(string $q): string { $l = Patienten::wahl(); return in_array($q, $l, true) ? $q : $l[0]; }

    // ---- Abrechnung prüfen
    public static function pruefen(\PraxisherzModul $k, string $q): string {
        if (!self::$patienten) return '';
        $p = self::hinweisQuartal($q); $s = Pruefliste::summen($k, $p); $orte = Pruefliste::WO; if (!Regelwerk::mitHzv() && $s['nachtrag']['hzv']['patienten'] + $s['pruefen']['hzv']['patienten'] + $s['gestrichen']['hzv']['patienten'] + $s['potenzial']['hzv']['patienten'] === 0) unset($orte['hzv']);
        $link = static fn(string $art, string $wo): string => self::a('/patienten?' . http_build_query(['q' => $p, 'b' => 'quartal', 'art' => $art] + ($wo !== '' ? ['wo' => $wo] : [])));
        $o = '<section class="card aw-abr"><div class="kartenkopf"><h2>Abrechnung prüfen <span class="muted">' . ($p !== $q ? Quartal::name($p) : 'Zahl anklicken zeigt die Patienten') . '</span></h2>'
            . \PraxisherzModul::hilfe("Jeder Patient zählt je Zeile einmal, auch wenn er über KV und Privat dasteht.\n\nDer Betrag ist eine Schätzung mit Ihrem Durchschnitt aus der Statistik. Aus Potenzialen wird kein Geld gerechnet: Ob eine Leistung nötig ist, entscheidet der Arzt.\n\nNur eintragen, was gemacht und dokumentiert ist.") . '</div><table><thead><tr><th></th>';
        foreach ($orte as $t) $o .= '<th>' . $t . '</th>';
        $o .= '<th class="z">Patienten</th></tr></thead><tbody>';
        foreach (self::PRUEFEN as $g => [$name, $symbol, $satz]) {
            $o .= '<tr class="aw-g-' . $g . '"><th scope="row"><div>' . self::ico($symbol) . '<span><strong>' . $name . '</strong><small>' . $satz . '</small></span></div></th>';
            foreach ($orte as $wo => $t) { $n = $s[$g][$wo]['patienten']; $o .= '<td>' . ($n === 0 ? '<span aria-label="' . $t . ': keine">–</span>' : '<a href="' . $link($g, $wo) . '" aria-label="' . $name . ', ' . $t . ': ' . $n . ($n === 1 ? ' Patient' : ' Patienten') . '">' . Zahl::tausend($n) . '</a>') . '</td>'; }
            $n = $s[$g]['']['patienten']; $b = $s[$g]['']['betrag'];
            $o .= '<td class="z">' . ($n === 0 ? '<strong>–</strong>' : '<a href="' . $link($g, '') . '"><strong>' . Zahl::tausend($n) . '</strong></a>') . ($g === 'potenzial' ? '<small>ohne Betrag</small>' : (Zahl::$geld && $b !== null ? '<small>' . ($g === 'nachtrag' ? 'bis ' . Zahl::euro($b, false) : Zahl::euro($b, false) . ' betroffen') . '</small>' : '')) . '</td></tr>';
        }
        return $o . '</tbody></table></section>';
    }
    /** Für den Überblick: vier Zeilen, das Dringendste zuerst; die Zahl führt zu den Patienten. KV, HZV und Privat getrennt zeigt pruefen(). */
    public static function pruefenKurz(\PraxisherzModul $k, string $q): string {
        if (!self::$patienten) return '';
        $p = self::hinweisQuartal($q); $s = Pruefliste::summen($k, $p); $o = '';
        foreach (['gestrichen', 'pruefen', 'nachtrag', 'potenzial'] as $g) {
            [$name, $symbol, $satz] = self::PRUEFEN[$g]; $n = $s[$g]['']['patienten']; $innen = self::ico($symbol) . '<span><strong>' . $name . '</strong><small>' . $satz . '</small></span><b>' . ($n === 0 ? '–' : Zahl::tausend($n)) . '</b>';
            $o .= '<li class="aw-g-' . $g . '">' . ($n === 0 ? '<div>' . $innen . '</div>' : '<a href="' . self::a('/patienten?' . http_build_query(['q' => $p, 'b' => 'quartal', 'art' => $g])) . '" aria-label="' . $name . ': ' . $n . ($n === 1 ? ' Patient' : ' Patienten') . '">' . $innen . '</a>') . '</li>';
        }
        return '<section class="card aw-pk"><div class="kartenkopf"><h2>Abrechnung prüfen <span class="muted">' . ($p !== $q ? Quartal::name($p) . ', ' : '') . 'Patienten</span></h2></div><ul>' . $o . '</ul></section>';
    }
    /** Die häufigsten offenen Regeln, darunter der Weg zu allen */
    public static function regeln(\PraxisherzModul $k, string $q): string {
        if (!self::$patienten) return '';
        $p = self::hinweisQuartal($q); $l = Pruefliste::regeln($k, $p); if (!$l) return '';
        // Aus jeder Gruppe das Häufigste, damit nicht eine Gruppe die Liste füllt
        $je = $wahl = []; foreach ($l as $x) $je[$x['gruppe']][] = $x;
        for ($i = 0; count($wahl) < self::REGELN && $i < count($l); $i++) foreach ($je as $x) if (isset($x[$i]) && count($wahl) < self::REGELN) $wahl[] = $x[$i];
        usort($wahl, static fn(array $a, array $b): int => $b['patienten'] <=> $a['patienten']);
        return '<section class="card aw-regeln"><div class="kartenkopf"><h2>Je Regel <span class="muted">' . ($p !== $q ? Quartal::name($p) . ', ' : '') . 'was am öftesten offen ist</span></h2></div>' . RegelListe::tabelle($p, $wahl)
            . '<p class="aw-alle"><a href="' . self::a('/patienten/uebersicht?q=' . $p) . '">' . (count($l) > count($wahl) ? 'Alle ' . Zahl::tausend(count($l)) . ' Zeilen ansehen' : 'Mit Filtern ansehen') . '</a></p></section>';
    }

    // ---- EBM, HZV und GOÄ
    /** @param array<string,array<string,mixed>> $reihe zwölf Quartale, die ersten vier nur für die Linie „ein Jahr davor“ */
    public static function bereiche(array $reihe, string $q): string {
        $x = $reihe[$q]; $vor = $reihe[Quartal::minus($q, 4)] ?? null; $geld = Zahl::$geld; $o = '';
        foreach (['kv' => ['EBM', 'KV', 'aw-c-kv', 'kv_fall'], 'hzv' => ['HZV', 'alle Verträge', 'aw-c-hzv', 'hzv_pat'], 'privat' => ['GOÄ', 'Privat', 'aw-c-privat', '']] as $b => [$name, $wo, $klasse, $fall]) {
            $zahl = static fn(array $y): ?int => $b === 'kv' ? $y['w']['faelle'] : $y['zahl'][$b]; $wert = static fn(array $y): int|float|null => $geld ? $y['w'][$b] : $zahl($y);
            $l = array_values(array_map($wert, $reihe)); $alt = $geld ? array_map(static fn(string $y): int|float|null => VerlaufAnsicht::davor($b, $reihe, $y), array_slice(array_map('strval', array_keys($reihe)), -8)) : array_slice($l, 0, 8); if (!array_filter($l, static fn(int|float|null $w): bool => $w !== null)) continue;
            $n = $zahl($x); $je = !$geld ? null : ($fall !== '' ? $x['w'][$fall] : ($n > 0 && $x['w'][$b] !== null ? intdiv($x['w'][$b], $n) : null));
            $r = $geld ? Kennzahlen::aenderungText($b, Kennzahlen::aenderung($b, $x, $vor)) : self::zuVorjahr($n, $vor === null ? null : $zahl($vor), $x['laufend'] || ($vor['laufend'] ?? true)); $w = $wert($x); $einheit = $b === 'hzv' ? ' Patienten' : ' Fälle';
            $o .= '<li><span class="aw-bn"><strong>' . $name . '</strong><small>' . $wo . ($n !== null && $geld ? ' · ' . Zahl::tausend($n) . $einheit : '') . '</small></span><span class="aw-bl">' . Diagramm::klein(array_slice($l, -8), array_filter($alt, static fn(int|float|null $w): bool => $w !== null) ? $alt : [], $klasse) . '</span>'
                . '<span class="aw-bz"><strong>' . ($w === null ? 'fehlt' : ($geld ? Zahl::euro((int)$w, false) : Zahl::tausend((int)$w) . $einheit)) . '</strong><small>' . self::h($r) . '</small>' . ($geld && ($t2 = $x['dazu'][$b]['t2'] ?? null) !== null && $t2 !== $w ? '<small>aus T2med ' . Zahl::euro($t2, false) . '</small>' : '') . ($geld && ($er = ErfahrungAnsicht::dazu($b, $x)) !== null ? '<small>voraussichtlich</small><small>' . Zahl::euro($er['wert'], false) . '</small>' : '') . '</span>' . ($geld ? '<span class="aw-bz">' . ($je === null ? '' : '<strong>' . Kennzahlen::text('kv_fall', $je) . '</strong><small>' . ($b === 'hzv' ? 'je Patient' : ($b === 'kv' && ($x['nenner']['kv_fall'] ?? 0) < (int)$x['w']['faelle'] ? 'je Fall ohne HZV' : 'je Fall')) . '</small>' . ($fall !== '' && ($er = ErfahrungAnsicht::dazu($fall, $x)) !== null ? '<small>voraussichtlich</small><small>' . Kennzahlen::text($fall, $er['wert']) . '</small>' : '')) . '</span>' : '') . ($b === 'privat' ? self::rechnungen($q) : '') . '</li>';
        }
        if ($o === '') return '';
        return '<section class="card aw-bereiche"><div class="kartenkopf"><h2>EBM, HZV und GOÄ <span class="muted">acht Quartale</span></h2></div><ul' . ($geld ? '' : ' class="ohne"') . '>' . $o . '</ul><p class="aw-lin"><span class="aw-l-jetzt">jeweiliges Quartal</span><span class="aw-l-davor">ein Jahr davor</span></p>' . (DazuAnsicht::saetze('umsatz', array_slice($reihe, -8, null, true), $q, $vor) ? '<p class="muted aw-satz">Nicht in jedem Quartal ist alles drin. Was fehlt, steht beim Umsatz.</p>' : '') . '</section>';
    }
    /** Stand der Privatrechnungen dieses Quartals aus der Datensicherung; ohne Beträge oder ohne Lieferung nichts */
    private static function rechnungen(string $q): string {
        $s = Zahl::$geld ? Rechnungen::summen($q) : null; if ($s === null || $s['n'] === 0) return '';
        $teil = static fn(string $name, int $cent, int $n): string => '<span>' . $name . ' <strong>' . Zahl::euro($cent * intdiv(Zahl::EURO, 100), false) . '</strong> (' . Zahl::tausend($n) . ')</span>';
        return '<small class="aw-rg" title="Privatrechnungen mit Rechnungsdatum in diesem Quartal, Stand der Datensicherung von T2med. In Klammern: Zahl der Rechnungen">' . $teil('In Rechnung gestellt', $s['gestellt'], $s['n']) . $teil('bezahlt', $s['bezahlt'], $s['bezahlt_n']) . $teil('offen', $s['offen'], $s['offen_n']) . '</small>';
    }
    /** Änderung einer Zahl zum Vorjahr, '' = nicht vergleichbar */
    public static function zuVorjahr(?int $jetzt, ?int $vor, bool $laufend): string { return $laufend || $jetzt === null || !$vor ? '' : Kennzahlen::aenderungText('faelle', ($jetzt / $vor - 1) * 100); }

    // ---- Prüfzeit je Tag
    public static function kalender(string $q): string {
        $alle = Patienten::pruefminuten(); $von = static fn(string $q): array => array_filter($alle, static fn(string $t): bool => Quartal::vom($t) === $q, ARRAY_FILTER_USE_KEY); $wahl = $q;
        // Ältere Quartale liefert T2med nicht mehr: dann das laufende, mit Namen
        if (!($tage = $von($q)) && !($tage = $von($q = Quartal::laufend()))) return '';
        $a = isset(Angaben::dauerhaft()['aerzte']) ? (float)Angaben::dauerhaft()['aerzte'] : null; $std = Pruefzeit::paket()['stunden_tag']; $voll = $a !== null && $a > 0 ? $std * 60 * $a : (float)max($tage); $lang = 0; $heute = Quartal::heute();
        $o = '<section class="card aw-kal" id="pruefzeit-tage"><div class="kartenkopf"><h2>Prüfzeit je Tag <span class="muted">' . ($q !== $wahl ? Quartal::name($q) . ', ' : '') . 'KV, ganze Praxis</span></h2>' . \PraxisherzModul::hilfe("Minuten aus dem EBM (Anhang 3) mal Anzahl, für alle KV-Leistungen eines Tages zusammen. HZV, Privat und Notdienst zählen nicht mit.\n\n„Lang“ heißt: mehr als $std Stunden je Arztstelle. Die KV schaut je Arzt, an mindestens " . Pruefzeit::paket()['tage'] . " Tagen im Quartal. Das heißt nicht, dass etwas falsch ist.\n\nEine Näherung: Wer in T2med keine Patientennummer hat, fehlt hier.") . '</div><div class="aw-monate">';
        $m = (int)substr(Quartal::beginn($q), 5, 2); $jahr = substr($q, 0, 4);
        for ($i = $m; $i < $m + 3; $i++) {
            $erster = new \DateTimeImmutable(sprintf('%s-%02d-01', $jahr, $i)); $leer = (int)$erster->format('N') - 1; $n = (int)$erster->format('t');
            $o .= '<table><caption>' . self::MONATE[$i] . '</caption><thead><tr>' . implode('', array_map(static fn(string $w): string => '<th scope="col">' . $w . '</th>', self::WOCHE)) . '</tr></thead><tbody><tr>' . str_repeat('<td></td>', $leer);
            for ($d = 1; $d <= $n; $d++) {
                $tag = $erster->modify('+' . ($d - 1) . ' days')->format('Y-m-d'); $x = $tage[$tag] ?? 0; $zu = $a !== null && $x > $voll; if ($zu) $lang++;
                $stufe = $x === 0 ? 's0' : ($zu ? 'lang' : 's' . min(4, max(1, (int)ceil($x / $voll * 4)))); $text = $x === 0 ? '' : VergleichAnsicht::eins($x / 60) . ' Std.' . ($zu ? ', lang' : '');
                $o .= '<td class="' . $stufe . ($tag > $heute ? ' spaeter' : '') . '"' . ($text !== '' ? ' title="' . Quartal::tag($tag) . ': ' . $text . '"' : '') . '>' . $d . ($zu ? '!' : '') . ($text !== '' ? '<span class="sr-only">. ' . $text . '</span>' : '') . '</td>';
                if (($leer + $d) % 7 === 0 && $d < $n) $o .= '</tr><tr>';
            }
            $o .= '</tr></tbody></table>';
        }
        return $o . '</div><p class="aw-kleg"><span>wenig</span><i class="s1"></i><i class="s2"></i><i class="s3"></i><i class="s4"></i><span>viel</span>' . ($a === null ? '<span class="muted">' . (self::$r['admin'] ? '<a href="' . self::a('/einstellungen#f-aerzte') . '">Zahl der Ärzte eintragen</a>, dann stehen hier lange Tage.' : 'Verglichen mit dem längsten Tag.') . '</span>' : '<i class="lang"></i><span>lang: ' . ($lang === 1 ? '1 Tag' : ($lang === 0 ? 'kein Tag' : $lang . ' Tage')) . '</span>') . '</p></section>';
    }

    // ---- Alter
    public static function alter(string $q): string {
        $alle = Patienten::alter(); $wahl = $q; $gut = static fn(string $q): bool => isset($alle[$q]) && array_filter([...$alle[$q]['w'], ...$alle[$q]['m']]) !== [];
        // Nur einzelne Patienten geliefert: Dann sagt das Quartal nichts über das Alter
        if (!$gut($q) && !$gut($q = Quartal::laufend())) return ''; $x = $alle[$q];
        $max = max(1, ...array_map(intval(...), [...$x['w'], ...$x['m']])); $z = static fn(?int $n): string => $n === null ? '<small>unter ' . Patienten::KLEIN . '</small>' : '<strong>' . Zahl::tausend($n) . '</strong>';
        $o = '<section class="card aw-alter" id="alter"><div class="kartenkopf"><h2>Alter der Patienten <span class="muted">' . ($q !== $wahl ? Quartal::name($q) . ', ' : '') . 'Frauen | Männer</span></h2>' . \PraxisherzModul::hilfe('Alle Patienten mit einem Kontakt in diesem Quartal, jeder einmal, gleich ob KV, HZV oder Privat. Alter und Geschlecht kommen aus dem Patientenverzeichnis. Gruppen unter ' . Patienten::KLEIN . ' Patienten stehen nur als „unter ' . Patienten::KLEIN . '“ da.') . '</div><table><thead class="sr-only"><tr><th>Frauen</th><th></th><th>Alter</th><th></th><th>Männer</th></tr></thead><tbody>';
        foreach (array_keys(Patienten::ALTER) as $i => $name) $o .= '<tr><td class="z">' . $z($x['w'][$i]) . '</td><td class="aw-ab">' . Balken::seite((int)$x['w'][$i], $max, true) . '</td><th scope="row">' . $name . '</th><td class="aw-ab">' . Balken::seite((int)$x['m'][$i], $max, false) . '</td><td>' . $z($x['m'][$i]) . '</td></tr>';
        return $o . '</tbody></table></section>';
    }
}
