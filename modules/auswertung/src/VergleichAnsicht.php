<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Seite „Ziffern“, Reiter „Vergleich“: eigene Häufigkeit neben der Fachgruppe, nur KV, mit Warnfarben (Warnung.php). Farbe nur, wo deutlich öfter abgerechnet wird; seltener ist neutral, nichts ist „gut“.
 * warnkasten() ist auch für andere Seiten da.
 */
final class VergleichAnsicht extends Ansicht {
    /** Zweite Zeile unter „Ziffern“ */
    public const REITER = ['' => 'Anzahl', 'gruppen' => 'Nach Leistungen', 'vergleich' => 'Vergleich mit der Fachgruppe'];
    private const MARKE = ['rot' => ['err', 'über der Schwelle'], 'gelb' => ['warn', 'kurz davor'], '' => ['', '']];
    /** Ab hier heißt es „viel öfter“ bzw. „viel seltener“ (Hundertstel Prozent) */
    private const OFT = 10000, SELTEN = -5000;

    public static function reiter(string $an, string $q, array $person = []): string {
        return self::hauptreiter('Ziffern', $q) . self::teilzeile(array_map(static fn(string $a, string $name): array => ['/ziffern?' . http_build_query(['q' => $q] + $person + ($a !== '' ? ['ansicht' => $a] : [])), $name, $a === $an], array_keys(self::REITER), self::REITER), 'Ziffern');
    }
    /** Zweite Zeile unter „Grenzen“. @param 'alle'|'einzeln' $an */
    public static function grenzteile(string $an, string $q): string { return self::teilzeile([['/uebersicht?ansicht=grenzen&q=' . $q, 'Auf einen Blick', $an === 'alle'], ['/ziffern?ansicht=grenzen&q=' . $q, 'Im Einzelnen', $an === 'einzeln']], 'Grenzen'); }
    /** Quartale mit EBM-Zahlen oder Statistik der Prüfungsstelle, das neueste zuerst. @return array<string,array<string,array<string,mixed>>> */
    public static function bestand(): array {
        $aus = array_filter(Einlesen::bestand(), static fn(array $b): bool => isset($b['ebm']));
        foreach (Pruefstatistik::bestand() as $p) $aus[$p['quartal']] ??= [];
        krsort($aus);
        return $aus;
    }

    public static function seite(array $in): string {
        $o = self::kopfzeile('/ziffern'); $bestand = self::bestand(); $q = self::quartal(array_filter($bestand), $in['q'] ?? null); if (is_string($in['q'] ?? null) && isset($bestand[$in['q']])) $q = $in['q']; $q ??= array_key_first($bestand);
        if ($q === null) return $o . (Einlesen::bestand() ? self::reiter('vergleich', (string)array_key_first(Einlesen::bestand())) . '<section class="card">' . \PraxisherzModul::leer('statistik', 'Verglichen werden KV-Leistungen. Dafür braucht es die EBM-Statistik oder die Häufigkeitsstatistik der Prüfungsstelle.') . '</section>' : self::leer());
        $aerzte = self::$r['aerzte'] ? Vergleich::kuerzel($q, 'arzt') : []; $wer = is_string($in['arzt'] ?? null) && in_array($in['arzt'], $aerzte, true) ? $in['arzt'] : ''; $person = $wer === '' ? [] : ['arzt' => $wer];
        $z = is_string($in['z'] ?? null) && preg_match('/^\d{5}[A-Z]{0,3}$/D', $in['z']) ? $in['z'] : '';
        $o .= '<div class="aw-zeit">' . self::chips($bestand, $q, '/ziffern', ['ansicht' => 'vergleich'] + $person + ($z !== '' ? ['z' => $z] : [])) . '</div>' . self::verborgen('/ziffern') . self::reiter('vergleich', $q, $person);
        $w = Warnung::stand($q);
        if ($w === null) return $o . '<section class="card">' . \PraxisherzModul::leer('statistik', 'Für Ihre KV und Fachrichtung gibt es hier noch keinen Vergleich.' . (self::$r['admin'] ? ' Beides steht unter Einstellungen → Fachrichtung und HZV.' : '')) . '</section>';
        $o .= self::warnkasten($w);
        if ($z !== '') $o .= self::verlauf($z, $q, $person);
        if ($wer === '') $o .= self::leistungsgruppen($w) . self::altersgruppen($q);
        $o .= '<section class="card aw-ziffern"><div class="kartenkopf"><h2>Je Ziffer</h2>' . ($wer === '' ? '<span class="aw-aus-knoepfe"><a class="ib" href="' . self::a('/vergleich.xlsx?q=' . $q) . '" title="Als Excel" aria-label="Vergleich als Excel">' . self::ico('tabelle') . '</a><a class="ib" href="' . self::a('/vergleich.pdf?q=' . $q) . '" target="_blank" rel="noopener" title="Als PDF zum Drucken" aria-label="Vergleich als PDF zum Drucken">' . self::ico('dokument') . '</a></span>' : '') . '</div>';
        if (count($aerzte) > 1) {
            $chip = static fn(string $name, array $p): string => '<a class="vg-chip' . ($p === $person ? ' on' : '') . '" href="' . self::a('/ziffern?' . http_build_query(['q' => $q, 'ansicht' => 'vergleich'] + $p)) . '"' . ($p === $person ? ' aria-current="true"' : '') . '>' . self::h($name) . '</a>';
            $o .= '<nav class="vg-chips aw-wer" aria-label="Arzt">' . $chip('Ganze Praxis', []) . implode('', array_map(static fn(string $x): string => $chip(Einst::name($x), ['arzt' => $x]), $aerzte)) . '</nav>';
        }
        return $o . ($wer !== '' ? self::jeArzt($q, $wer) : self::tabelle($w)) . '</section>' . self::quellen($w);
    }

    // ---- Warnkasten
    /** Ein Satz oben auf der Seite: was über oder kurz vor der Schwelle liegt. $link = Verweis auf den Vergleich (für andere Seiten). Ohne Vergleich leer. @param array<string,mixed>|null $w aus Warnung::stand() */
    public static function warnkasten(?array $w, bool $link = false): string {
        if ($w === null || (!$w['zeilen'] && !$w['gruppen'])) return '';
        $s = $w['schwellen']; $z = $s['ziffer']; $g = $s['gruppe']; $zahl = static fn(int|float $n): string => Zahl::tausend((int)round($n));
        $hilfe = 'Rot heißt: Bei einer Ziffer treffen alle drei Punkte zu, nach denen eine Praxis in ' . self::h(Einst::landName()) . ' auf die Auswahlliste der Wirtschaftlichkeitsprüfung kommen kann: mindestens ' . $z['abweichung'] . ' % über der Fachgruppe, mehr als ' . $zahl($z['betrag']) . ' Euro im Quartal, und mindestens ' . $z['praxen'] . "\u{A0}" . '% der Praxen rechnen sie ab. Bei einer Leistungsgruppe: mindestens ' . $g['abweichung'] . ' % und ' . $zahl($g['betrag']) . ' Euro. '
            . 'Gelb kommt früher: Zwei Punkte treffen zu, der dritte zu mindestens ' . $z['gelb'] . ' %. Die Vereinbarung nennt die Punkte „unter anderem“, es kann also auch andere Gründe geben. ' . (Regelwerk::stelle() !== null ? 'Geprüft wird nur auf Antrag, bei höchstens 1 % der Ärzte je Quartal. ' : '') . 'Besonderheiten der Praxis zählen.';
        $o = '<section class="aw-kasten ' . ($w['stufe'] === '' ? 'ruhig' : $w['stufe']) . '"' . ($w['stufe'] === 'rot' ? ' role="alert"' : '') . '>' . self::ico($w['stufe'] === '' ? 'info' : 'warnung') . '<div><p class="hilfe-zeile"><strong>' . self::h(Warnung::satz($w)) . '</strong>' . \PraxisherzModul::hilfe($hilfe) . '</p>';
        $punkte = [];
        foreach ($w['gruppen'] as $x) if ($x['stufe'] !== '') $punkte[] = '<b>' . self::h($x['name']) . '</b>: ' . self::abw($x['abw']) . ' je Fall' . (Zahl::$geld ? ', ' . self::cent($x['betrag']) : '') . self::nochEuro($x);
        foreach ($w['zeilen'] as $x) if ($x['stufe'] !== '' && count($punkte) < 8) $punkte[] = '<b><a href="' . self::a('/ziffern?' . http_build_query(['q' => $w['q'], 'ansicht' => 'vergleich', 'z' => $x['z']])) . '">' . self::h($x['z']) . '</a></b> ' . self::h($x['name']) . ': ' . self::abw($x['abw']) . (Zahl::$geld ? ', ' . self::cent($x['betrag']) : '') . ($x['praxen'] !== null ? ', ' . self::eins($x['praxen'] / 100) . "\u{A0}" . '% der Praxen' : ', nur Bundeswert') . ($x['ab'] !== null ? '<small>' . self::noch($x) . '</small>' : '');
        if ($punkte) $o .= '<ul>' . implode('', array_map(static fn(string $p): string => '<li>' . $p . '</li>', $punkte)) . '</ul>';
        $o .= '<p class="aw-woher">' . self::woher($w) . ($link ? ' <a href="' . self::a('/ziffern?' . http_build_query(['q' => $w['q'], 'ansicht' => 'vergleich'])) . '">Vergleich ansehen</a>' : '') . '</p>';
        return $o . '</div></section>';
    }
    /** Dasselbe in einer Zeile für die Übersicht: was rot ist, bei nur einem Punkt der Abstand zur Fachgruppe; die Einzelheiten stehen auf der Seite dahinter. @param array<string,mixed>|null $w aus Warnung::stand() */
    public static function warnzeile(?array $w): string {
        if (($w['stufe'] ?? '') !== 'rot') return '';
        $rot = array_values(array_filter([...$w['zeilen'], ...$w['gruppen']], static fn(array $x): bool => $x['stufe'] === 'rot')); $gelb = count(array_filter([...$w['zeilen'], ...$w['gruppen']], static fn(array $x): bool => $x['stufe'] === 'gelb'));
        $nur = static fn(array $l): array => array_values(array_filter($l, static fn(array $x): bool => $x['stufe'] === 'rot'));
        $satz = Warnung::satz(['zeilen' => $nur($w['zeilen']), 'gruppen' => $nur($w['gruppen'])] + $w);
        $dazu = [...(count($rot) === 1 ? [ltrim(self::abw($rot[0]['abw']), '+') . ' über der Fachgruppe'] : []), Quartal::name($w['q']) . ($w['art'] === 'geschaetzt' ? ', geschätzt' : ''), ...($gelb > 0 ? [$gelb . ' weitere kurz davor'] : [])];
        return '<p class="aw-warnzeile" role="alert">' . self::ico('warnung') . '<strong>' . self::h(str_replace('Über der Schwelle', 'Über der Prüfschwelle', $satz)) . '</strong><span>' . self::h(implode(' · ', $dazu)) . '</span><a href="' . self::a('/ziffern?' . http_build_query(['q' => $w['q'], 'ansicht' => 'vergleich'])) . '">Ansehen</a></p>';
    }
    public static function woher(array $w): string {
        $q = Quartal::name($w['q']);
        $t = match ($w['art']) {
            'genau' => $q . ', Zahlen der Prüfungsstelle.',
            'geschaetzt' => $q . ', geschätzt: Werte der Fachgruppe aus dem ' . Quartal::name((string)$w['bezug']) . '.',
            default => $q . '. Eigene Werte der Fachgruppe fehlen, deshalb Bundeswerte: Rot gibt es damit nicht.' . (self::$r['einlesen'] ? ' <a href="' . self::a('/einlesen#pruefstelle') . '">Statistik der Prüfungsstelle einlesen</a>' : ''),
        };
        return $t . ($w['laufend'] ? ' Stand ' . Quartal::tag($w['stand'], false) . ($w['anteil'] >= 0.1 ? ', auf das Quartalsende hochgerechnet.' : ', für eine Hochrechnung ist es noch zu früh.') : '');
    }
    /** „noch 40 bis Gelb, noch 120 bis Rot“ im laufenden Quartal */
    public static function noch(array $x): string {
        if ($x['ab'] === null) return '';
        $t = [];
        foreach (['gelb' => 'Gelb', 'rot' => 'Rot'] as $k => $name) if ($x['ab'][$k] !== null) $t[] = $x['ab'][$k] <= $x['n'] ? $name . ' ist erreicht' : 'noch ' . Zahl::tausend($x['ab'][$k] - $x['n']) . ' bis ' . $name;
        return 'Bisher ' . Zahl::tausend($x['n']) . ', am Quartalsende etwa ' . Zahl::tausend($x['ende']) . ($t ? ' · ' . implode(', ', $t) : '');
    }
    private static function nochEuro(array $x): string {
        if ($x['ab'] === null || !Zahl::$geld) return '';
        $t = [];
        foreach (['gelb' => 'Gelb', 'rot' => 'Rot'] as $k => $name) $t[] = $x['ab'][$k] <= $x['ab']['ist'] ? $name . ' ist erreicht' : 'noch ' . self::cent($x['ab'][$k] - $x['ab']['ist']) . ' bis ' . $name;
        return '<small>Bisher ' . self::cent($x['ab']['ist']) . ' · ' . implode(', ', $t) . '</small>';
    }
    /** Hundertstel Prozent als „+212 %“ */
    public static function abw(?int $a): string { return $a === null ? '–' : (($r = intdiv($a, 100)) > 0 ? '+' : ($r < 0 ? '−' : '')) . Zahl::tausend(abs($r)) . "\u{A0}%"; }
    public static function cent(int $c): string { return Zahl::euro($c * 10_000_000, false); }
    public static function eins(?float $n): string { return $n === null ? '–' : number_format($n, $n > 0 && $n < 1 ? 2 : 1, ',', '.'); }

    // ---- Tabellen
    private static function tabelle(array $w): string {
        if (!$w['zeilen']) return '<p class="muted">Je Ziffer braucht es die EBM-Statistik oder die Häufigkeitsstatistik der Prüfungsstelle für dieses Quartals.</p>';
        $lage = static fn(array $z): string => $z['abw'] === null || ($z['klein'] && $z['n'] > 0) ? '' : ($z['abw'] >= self::OFT ? 'oefter' : ($z['abw'] <= self::SELTEN ? 'seltener' : ''));
        $o = '<div class="aw-filter" data-aw-filter hidden><input type="search" placeholder="Ziffer suchen" aria-label="Ziffer oder Leistung suchen" data-aw-suche><div class="vg-chips" role="group" aria-label="Häufigkeit"><button type="button" class="vg-chip" data-aw-lage="oefter" aria-pressed="false" title="Mindestens doppelt so oft wie die Fachgruppe">viel öfter</button><button type="button" class="vg-chip" data-aw-lage="seltener" aria-pressed="false" title="Höchstens halb so oft wie die Fachgruppe">viel seltener oder nie</button></div></div>'
            . '<div class="aw-rolle"><table class="aw-tab aw-vgl" data-aw-tab><thead><tr><th data-aw-sort="z">Ziffer</th><th data-aw-sort="t">Leistung</th><th class="z" data-aw-sort="n">Anzahl</th><th class="z" data-aw-sort="h">je 100 Fälle</th><th class="z" data-aw-sort="f">Fachgruppe</th><th class="z" data-aw-sort="p">Abweichung</th><th class="aw-b"></th><th class="z" data-aw-sort="v" title="Eigene Rechnung">je 100 mit Pauschale</th></tr></thead><tbody>';
        foreach ($w['zeilen'] as $z) {
            [$art, $marke] = self::MARKE[$z['stufe']]; $n = static fn(?float $x): string => $x === null ? '' : (string)round($x, 3); $l = $lage($z);
            $o .= '<tr data-suche="' . self::h($z['z'] . ' ' . $z['name']) . '"' . ($l !== '' ? ' data-l="' . $l . '"' : '') . ' data-z="' . $z['z'] . '" data-t="' . self::h($z['name']) . '" data-n="' . $z['n'] . '" data-h="' . $n($z['je100']) . '" data-f="' . $n($z['fach']) . '" data-p="' . ($z['abw'] ?? '') . '" data-v="' . $n($z['jePauschale']) . '">'
                . '<td class="aw-zi"><a href="' . self::a('/ziffern?' . http_build_query(['q' => $w['q'], 'ansicht' => 'vergleich', 'z' => $z['z']])) . '">' . $z['z'] . '</a></td><td class="aw-le">' . self::h($z['name']) . ($marke !== '' ? ' <span class="tag ' . $art . '">' . $marke . '</span>' : '') . '<small>' . ($z['praxen'] !== null ? self::eins($z['praxen'] / 100) . "\u{A0}" . '% der Praxen rechnen sie ab' : ($z['quelle'] === 'bund' ? 'Bundeswert' : 'Für die Fachgruppe gibt es keinen Wert')) . (($x = self::noch($z)) !== '' && ($z['stufe'] !== '' || $l === 'oefter') ? '. ' . $x : '') . '</small></td>'
                . '<td class="z" data-t="Anzahl"><strong>' . Zahl::tausend($z['n']) . '</strong></td><td class="z" data-t="je 100">' . self::eins($z['je100']) . '</td><td class="z muted" data-t="Fachgruppe">' . self::eins($z['fach']) . ($z['quelle'] === 'bund' ? ' <span class="aw-bund">Bund</span>' : '') . '</td><td class="z aw-pr">' . ($z['klein'] && $z['n'] > 0 ? '<span class="muted" title="Unter ' . Warnung::KLEIN . ' wird nicht bewertet">zu wenige</span>' : self::abw($z['abw'])) . '</td><td class="aw-b">' . ($z['abw'] === null || ($z['klein'] && $z['n'] > 0) ? '' : Balken::mitte($z['abw'], $z['stufe'])) . '</td>'
                . '<td class="z muted aw-neben" data-t="mit Pauschale">' . self::eins($z['jePauschale']) . ($z['bundPauschale'] !== null ? '<small>Bund ' . self::eins($z['bundPauschale']) . '</small>' : '') . '</td></tr>';
        }
        return $o . '</tbody></table></div><p class="muted" data-aw-zahl role="status"></p><p class="hilfe-zeile muted"><span>Öfter oder seltener heißt nicht richtig oder falsch.</span>' . \PraxisherzModul::hilfe('Die Abweichung der Prüfungsstelle ist nach Altersgruppen gewichtet und bezieht sich auf den Betrag je Fall. „Fachgruppe“ rechnet Praxisherz daraus zurück; gemeint sind Praxen, die diese Ziffer abrechnen. Vorsorge und Impfungen zählen je 100 Vorsorge- bzw. Impffälle. Unter ' . Warnung::KLEIN . ' Leistungen wird nicht bewertet.') . '</p>'
            . '<p class="hilfe-zeile muted"><span>„Je 100 mit Pauschale“ ist eine eigene Rechnung.</span>' . \PraxisherzModul::hilfe('Hat eine Praxis viele HZV-Patienten, zählt die KV auch Fälle mit, in denen nur einzelne Leistungen stehen. Dann wirken alle Zahlen je 100 Fälle zu klein. Diese Spalte teilt deshalb nur durch Fälle mit Versicherten- oder Versorgungspauschale (' . Zahl::tausend($w['mitPauschale']) . '). Die Prüfungsstelle rechnet nicht so; Farben gibt es dafür nicht.') . '</p>';
    }
    private static function leistungsgruppen(array $w): string {
        if (!$w['gruppen']) return '';
        $o = '<section class="card"><h2>Leistungsgruppen</h2><div class="aw-rolle"><table class="aw-tab aw-vgl"><thead><tr><th>Gruppe</th><th></th>' . (Zahl::$geld ? '<th class="z">Betrag</th><th class="z">je Fall</th><th class="z">Fachgruppe</th>' : '') . '<th class="z">Abweichung</th><th class="aw-b"></th></tr></thead><tbody>';
        foreach ($w['gruppen'] as $g) $o .= '<tr><td class="aw-zi"><strong>' . self::h($g['name']) . '</strong></td><td class="aw-le">' . ($g['stufe'] !== '' ? '<span class="tag ' . self::MARKE[$g['stufe']][0] . '">' . self::MARKE[$g['stufe']][1] . '</span>' : '') . self::nochEuro($g) . '</td>'
            . (Zahl::$geld ? '<td class="z" data-t="Betrag">' . self::cent($g['betrag']) . '</td><td class="z" data-t="je Fall">' . Zahl::euro($g['je'] * 10_000_000) . '</td><td class="z muted" data-t="Fachgruppe">' . Zahl::euro($g['gew'] * 10_000_000) . '</td>' : '') . '<td class="z aw-pr">' . self::abw($g['abw']) . '</td><td class="aw-b">' . Balken::mitte($g['abw'], $g['stufe']) . '</td></tr>';
        return $o . '</tbody></table></div>' . ($w['art'] === 'geschaetzt' ? '<p class="muted aw-satz">Geschätzt. Ziffern, die im ' . Quartal::name((string)$w['bezug']) . ' nicht vorkamen, fehlen hier; der Betrag kann also höher sein.</p>' : '') . '</section>';
    }
    /** Altersgruppen neben der Fachgruppe; Gruppen unter 5 Fällen stehen nicht da */
    private static function altersgruppen(string $q): string {
        $b = Pruefstatistik::bezug($q, 'gruppen'); $a = $b === null ? null : (Pruefstatistik::daten($b, 'gruppen')['alter'] ?? null);
        if ($a === null) return '';
        $max = max(1, ...array_map(intval(...), $a['praxis']), ...$a['fachgruppe']); $o = '<details class="card aw-fach"><summary><h2>Alter der Patienten</h2></summary><p class="aw-legende"><span class="aw-l-j">Ihre Praxis</span><span class="aw-l-v">Fachgruppe</span></p><table class="aw-aerzte aw-reihe"><thead><tr><th>Jahre</th><th class="z">Praxis</th><th class="z">Fachgruppe</th><th class="aw-b"></th></tr></thead><tbody>';
        foreach (Pruefstatistik::ALTER as $i => $name) $o .= '<tr><td>' . $name . '</td><td class="z"><strong>' . ($a['praxis'][$i] === null ? 'zu wenige' : self::eins($a['praxis'][$i] / 100) . ' %') . '</strong></td><td class="z">' . self::eins($a['fachgruppe'][$i] / 100) . ' %</td><td class="aw-b">' . Balken::paar((int)$a['praxis'][$i], $a['fachgruppe'][$i], $max) . '</td></tr>';
        return $o . '</tbody></table><p class="muted aw-satz">Fälle ohne Vorsorge und Impfungen, Gesamtübersicht der Prüfungsstelle, ' . Quartal::name((string)$b) . '. Mehr ältere Patienten erklären manche Abweichung; in der Abweichung der Leistungsgruppen ist das Alter schon berücksichtigt.</p></details>';
    }

    /** Eine Ziffer über acht Quartale */
    private static function verlauf(string $z, string $q, array $person): string {
        $o = ''; $name = '';
        for ($i = 0; $i < 8; $i++) {
            $x = Quartal::minus($q, $i); $w = Warnung::stand($x); $r = null;
            foreach ($w['zeilen'] ?? [] as $l) if ($l['z'] === $z) { $r = $l; break; }
            if ($r === null) continue;
            $name = $name !== '' ? $name : $r['name'];
            $o .= '<tr' . ($i === 0 ? ' class="an"' : '') . '><td>' . Quartal::kurz($x) . ($w['laufend'] ? ' <small class="muted">hochgerechnet</small>' : '') . '</td><td class="z"><strong>' . Zahl::tausend($w['laufend'] ? $r['ende'] : $r['n']) . '</strong></td><td class="z">' . self::eins($r['je100']) . '</td><td class="z muted">' . self::eins($r['fach']) . ($r['quelle'] === 'bund' ? ' <span class="aw-bund">Bund</span>' : '') . '</td><td class="z">' . ($r['klein'] ? '–' : self::abw($r['abw'])) . '</td><td class="aw-b">' . ($r['abw'] === null || $r['klein'] ? '' : Balken::mitte($r['abw'], $r['stufe'])) . '</td></tr>';
        }
        if ($o === '') return '';
        return '<section class="card aw-verlauf" id="verlauf"><div class="kartenkopf"><h2>' . self::h($name !== '' ? $name . ' (' . $z . ')' : 'Ziffer ' . $z) . '</h2><a class="ib" href="' . self::a('/ziffern?' . http_build_query(['q' => $q, 'ansicht' => 'vergleich'] + $person)) . '" title="Schließen" aria-label="Verlauf schließen">' . self::ico('schliessen') . '</a></div>'
            . (isset(GrenzeAnsicht::GRENZEN[$z]) ? '<p><a href="' . self::a('/ziffern?' . http_build_query(['q' => $q, 'ansicht' => 'grenzen', 'g' => $z])) . '">Einzelansicht mit Grenze und Zahlen je Arzt</a></p>' : '') . '<div class="aw-rolle"><table class="aw-aerzte aw-reihe"><thead><tr><th>Quartal</th><th class="z">Anzahl</th><th class="z">je 100 Fälle</th><th class="z">Fachgruppe</th><th class="z">Abweichung</th><th class="aw-b"></th></tr></thead><tbody>' . $o . '</tbody></table></div></section>';
    }

    /** Ein Arzt neben der ganzen Praxis. Mit der Fachgruppe nicht vergleichbar: Fälle je Arzt kennt die Statistik nicht, deshalb je 100 eigene Fälle mit Pauschale und ohne Farbe. */
    private static function jeArzt(string $q, string $wer): string {
        $e = Einlesen::aktiv($q, 'ebm'); if ($e === null) return '';
        $lies = static function (string $sql, array $p): array { $aus = []; foreach (Speicher::zeilen($sql, $p) as $z) $aus[(string)$z['ziffer']] = (int)$z['n']; return $aus; };
        $er = $lies("SELECT ziffer, SUM(anzahl) AS n FROM anteile WHERE einlesung = ? AND art = 'arzt' AND kuerzel = ? GROUP BY ziffer", [$e['id'], $wer]); $alle = $lies('SELECT ziffer, SUM(anzahl) AS n FROM zeilen WHERE einlesung = ? GROUP BY ziffer', [$e['id']]);
        $mp = static fn(array $x): int => Kennzahlen::mitPauschale(new Zaehler(array_map(static fn(string $z, int $n): array => ['ziffer' => $z, 'anzahl' => $n, 'summe' => 0], array_map('strval', array_keys($x)), $x))); [$a, $b] = [$mp($er), $mp($alle)];
        if ($a < Warnung::KLEIN || $b === 0) return '<p class="muted">Für einen Vergleich gibt es bei ' . self::h(Einst::name($wer)) . ' zu wenige Fälle mit Versichertenpauschale.</p>';
        $namen = []; foreach (Warnung::stand($q)['zeilen'] ?? [] as $z) $namen[$z['z']] = $z['name'];
        $o = '<p class="muted">' . self::h(Einst::name($wer)) . ' neben der ganzen Praxis, je 100 Fälle mit Pauschale. Mit der Fachgruppe lässt sich das nicht vergleichen.</p><div class="aw-filter" data-aw-filter hidden><input type="search" placeholder="Ziffer suchen" aria-label="Ziffer oder Leistung suchen" data-aw-suche></div><div class="aw-rolle"><table class="aw-tab aw-vgl" data-aw-tab><thead><tr><th data-aw-sort="z">Ziffer</th><th data-aw-sort="t">Leistung</th><th class="z" data-aw-sort="n">Anzahl</th><th class="z" data-aw-sort="h">je 100</th><th class="z" data-aw-sort="f">Praxis</th></tr></thead><tbody>';
        arsort($er);
        foreach ($er as $z => $n) { $z = (string)$z; $h = $n / $a * 100; $f = ($alle[$z] ?? 0) / $b * 100; $o .= '<tr data-suche="' . self::h($z . ' ' . ($namen[$z] ?? '')) . '" data-z="' . self::h($z) . '" data-t="' . self::h($namen[$z] ?? '') . '" data-n="' . $n . '" data-h="' . round($h, 3) . '" data-f="' . round($f, 3) . '"><td class="aw-zi">' . self::h($z) . '</td><td class="aw-le">' . self::h($namen[$z] ?? '') . '</td><td class="z" data-t="Anzahl"><strong>' . Zahl::tausend($n) . '</strong></td><td class="z" data-t="je 100">' . self::eins($h) . '</td><td class="z muted" data-t="Praxis">' . self::eins($f) . '</td></tr>'; }
        return $o . '</tbody></table></div><p class="muted" data-aw-zahl role="status"></p>';
    }

    // ---- Quellen
    /** @return list<string> Sätze für Seite, Excel und PDF */
    public static function quellenSaetze(array $w): array {
        $aus = [];
        if ($w['bezug'] !== null) $aus[] = 'Fachgruppe: Häufigkeitsstatistik der ' . (Regelwerk::stelle()['stelle'] ?? 'Prüfungsstelle') . ' für Ihre Praxis, ' . Quartal::name($w['bezug']) . '.';
        if (array_filter($w['zeilen'], static fn(array $z): bool => $z['quelle'] === 'bund') && ($b = Regelwerk::vergleichBund('ziffern')) !== null) {
            $aus[] = '„Bund“: ' . Quartal::name($b['faelle']['quartal']) . (array_filter($w['zeilen'], static fn(array $z): bool => $z['bundPauschale'] !== null) ? ', je 100 mit Pauschale ' . Quartal::name($b['pauschale']['quartal']) : '') . '. ' . $b['eigen'] . ' ' . implode(' ', $b['grenzen']);
            foreach ($b['quellen'] as $x) $aus[] = 'Quelle: ' . $x;
        }
        return [...$aus, 'Schwellen: ' . $w['schwellen']['quelle']['name'] . ', geprüft am ' . Quartal::tag($w['schwellen']['stand']) . '. Nur KV: Für die HZV gibt es keine Werte der Fachgruppe.'];
    }
    private static function quellen(array $w): string {
        return '<details class="card aw-fach"><summary><h2>Woher die Vergleichswerte kommen</h2></summary>' . implode('', array_map(static fn(string $s): string => '<p class="muted aw-satz">' . self::h($s) . '</p>', self::quellenSaetze($w))) . '<p class="aw-satz"><a href="' . self::h($w['schwellen']['quelle']['url']) . '" target="_blank" rel="noopener noreferrer">Prüfungsvereinbarung</a>'
            . (($b = Regelwerk::vergleichBund('ziffern')) !== null ? ' · <a href="' . self::h($b['url']) . '" target="_blank" rel="noopener noreferrer">Häufigkeiten der KBV</a>' : '') . '</p></details>';
    }

    // ---- Excel und PDF
    /** @return array{0:string, 1:string, 2:string} Inhalt, Art, Dateiname */
    public static function ausgabe(string $art, array $w, string $praxis): array {
        $kopf = 'Vergleich mit der Fachgruppe, ' . Quartal::name($w['q']); $name = 'Vergleich-' . $w['q'] . '.' . $art; $saetze = [Warnung::satz($w), strip_tags(self::woher($w)), ...self::quellenSaetze($w), 'Öfter oder seltener heißt nicht richtig oder falsch. Unter ' . Warnung::KLEIN . ' Leistungen wird nicht bewertet.', self::HAFTUNG];
        $wort = ['rot' => 'über der Schwelle', 'gelb' => 'kurz davor', '' => '']; $titel = ['Ziffer', 'Leistung', 'Anzahl', 'je 100 Fälle', 'Fachgruppe', 'Woher', 'Abweichung', 'Praxen', 'je 100 mit Pauschale', 'Warnung']; $woher = ['eigen' => 'Prüfungsstelle', 'bund' => 'Bund', '' => ''];
        if ($art === 'xlsx') {
            $t = static fn(string $s, int $f = Xlsx::TEXT): array => [$s, $f]; $z = static fn(?float $n): array => $n === null ? ['–', Xlsx::TEXT] : [round($n, 1), Xlsx::EINS]; $aus = [[$t($kopf, Xlsx::FETT)], [], array_map(static fn(string $s): array => [$s, Xlsx::KOPF], $titel)];
            foreach ($w['zeilen'] as $x) $aus[] = [$t($x['z']), $t($x['name']), [$x['n'], Xlsx::GANZ], $z($x['je100']), $z($x['fach']), $t($woher[$x['quelle']]), $x['klein'] && $x['n'] > 0 ? $t('zu wenige') : $z($x['abw'] === null ? null : $x['abw'] / 100), $z($x['praxen'] === null ? null : $x['praxen'] / 100), $z($x['jePauschale']), $t($wort[$x['stufe']])];
            return [Xlsx::bauen('Vergleich', [...$aus, [], ...array_map(static fn(string $s): array => [$t($s)], $saetze)], [10, 46, 10, 12, 12, 16, 13, 10, 20, 18]), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $name];
        }
        $p = new Pdf(); $grau = [0.36, 0.43, 0.41]; $linie = [0.86, 0.9, 0.89]; $l = 40.0; $r = Pdf::BREITE - 40; $sp = [2 => 400.0, 3 => 460.0, 4 => 530.0, 6 => 600.0, 7 => 650.0];
        $rechts = static function (float $x, float $y, string $t, float $s, bool $fett = false, array $farbe = [0.11, 0.17, 0.18]) use ($p): void { $p->text($x - Pdf::breite($t, $s, $fett), $y, $t, $s, $fett, $farbe); };
        $seite = static function () use ($p, $kopf, $praxis, $grau, $linie, $titel, $l, $r, $sp, $rechts): float { $p->text($l, 545, $kopf, 15, true); if ($praxis !== '') $rechts($r, 547, mb_strimwidth($praxis, 0, 60, '…'), 9, false, $grau); $p->text($l, 518, 'Ziffer', 9, true, $grau); $p->text(90, 518, 'Leistung', 9, true, $grau); foreach ($sp as $i => $x) $rechts($x, 518, $titel[$i], 9, true, $grau); $p->text(670, 518, 'Warnung', 9, true, $grau); $p->linie($l, 512, $r, 512, 0.8, $linie); return 498; };
        $y = $seite();
        foreach ($w['zeilen'] as $x) {
            if ($y < 45) { $p->neueSeite(); $y = $seite(); }
            $p->text($l, $y, $x['z'], 9, true); $p->text(90, $y, mb_strimwidth($x['name'], 0, 52, '…'), 9); $rechts($sp[2], $y, Zahl::tausend($x['n']), 9); $rechts($sp[3], $y, self::eins($x['je100']), 9); $rechts($sp[4], $y, ($x['quelle'] === 'bund' ? 'Bund ' : '') . self::eins($x['fach']), 9);
            $rechts($sp[6], $y, $x['klein'] && $x['n'] > 0 ? 'zu wenige' : str_replace("\u{A0}", ' ', self::abw($x['abw'])), 9, $x['stufe'] !== ''); $rechts($sp[7], $y, $x['praxen'] === null ? '–' : self::eins($x['praxen'] / 100) . ' %', 9); $p->text(670, $y, $wort[$x['stufe']], 9, $x['stufe'] === 'rot'); $p->linie($l, $y - 5, $r, $y - 5, 0.4, $linie); $y -= 15;
        }
        foreach ($saetze as $s) foreach (explode("\n", wordwrap($s, 170, "\n")) as $t) { if ($y < 35) { $p->neueSeite(); $y = $seite(); } $p->text($l, $y - 4, $t, 8, false, $grau); $y -= 12; }
        return [$p->ausgabe($kopf), 'application/pdf', $name];
    }
}
