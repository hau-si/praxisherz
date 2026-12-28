<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Seite „Zuschläge“: was zur Statistik voraussichtlich dazukommt, die Voraussetzungen der Vorhaltepauschale, die Zahlen zum Quartal. Dazu die beiden Karten der Startseite. */
final class ZuschlagAnsicht extends Ansicht {
    private const SCHAETZUNG = 'Schätzung, nicht der Honorarbescheid.';
    public const NUR = 'Praxisherz zählt nur, was schon in der Statistik steht. Eintragen dürfen Sie nur, was wirklich erbracht wurde und für den Patienten nötig war.';
    private const NAEHERUNG = '„Näherung“ heißt: Die Regel steht fest, die genaue Zahl oder der endgültige Betrag aber nicht. „Unsicher“ heißt: Ein Teil der Regel ist nicht belegt.';
    private const MARKEN = ['ja' => ['ok', 'erfüllt'], 'nein' => ['err', 'nicht erfüllt'], 'offen' => ['opt', 'offen']];
    private static string $q = '';
    /** @var list<array<string,mixed>> Zuschlaege::luecken() des gezeigten Quartals */
    private static array $luecken = [];
    /** @var list<string> Vorschläge, die schon dastehen: jeder nur einmal je Seite */
    private static array $gesagt = [];

    public static function seite(\PraxisherzModul $k, array $in): string {
        $bestand = Einlesen::bestand(); $q = self::quartal($bestand, $in['q'] ?? null); $ansicht = $in['ansicht'] ?? '';
        if ($q === null) return self::kopfzeile('/zuschlaege') . self::leer();
        $ansicht = in_array($ansicht, ['voraussetzungen', 'zahlen', 'fragen'], true) && ($ansicht === 'voraussetzungen' || self::$r['admin']) ? $ansicht : (Zahl::$geld ? '' : 'voraussetzungen');      // „Dazu kommt“ sind nur Beträge
        self::$q = $q; $z = Zuschlaege::zu($q); $dazu = $ansicht === '' ? [] : ['ansicht' => $ansicht];
        $o = self::kopfzeile('/zuschlaege') . '<nav class="unter-reiter" aria-label="Zuschläge">';
        foreach ((Zahl::$geld ? ['' => 'Dazu kommt'] : []) + ['voraussetzungen' => 'Vorhaltepauschale'] + (self::$r['admin'] ? ['zahlen' => 'Zahlen zum Quartal', 'fragen' => 'Offene Fragen'] : []) as $n => $t) $o .= '<a href="' . self::a('/zuschlaege?' . http_build_query(['q' => $q] + ($n === '' ? [] : ['ansicht' => $n]))) . '"' . ($n === $ansicht ? ' aria-current="page"' : '') . '>' . $t . ($n === 'fragen' && ($offen = count(Angaben::offen(Angaben::vertraege()))) > 0 ? ' (' . $offen . ')' : '') . '</a>';
        $o .= '</nav><div class="aw-zeit">' . self::chips($bestand, $q, '/zuschlaege', $dazu) . '<p class="muted aw-stand">' . ($h = self::herkunft($z->bereiche))[0] . '</p></div>' . self::verborgen('/zuschlaege') . $h[1] . self::lage($z) . BescheidAnsicht::hinweis($q) . ErfahrungAnsicht::hinweis($q);
        if ($z->kv === null && $z->hzv === null && !in_array($ansicht, ['zahlen', 'fragen'], true)) return $o;
        return $o . match ($ansicht) { 'voraussetzungen' => self::voraussetzungen($k, $z), 'zahlen' => self::zahlen($z), 'fragen' => FragenAnsicht::karte($k, $z), default => self::dazu($z) };
    }

    // ---- Stand der Regeln
    private static function lage(Zuschlaege $z): string {
        $o = '';
        if ($z->laufend()) $o .= self::note('uhr', 'Zwischenstand.', 'Die Statistik umfasst noch nicht das ganze Quartal. Fallzahlen und Zuschläge ändern sich bis zum Quartalsende.');
        if (($g = $z->grund()) !== '') $o .= self::note('warnung', 'Nicht gerechnet.', $g, true);
        foreach ([$z->kv, $z->hzv] as $s) if ($s?->alt) $o .= self::note('warnung', $s->daten['name'] . ': Regeln für dieses Quartal nicht geprüft.', 'Gerechnet ist mit dem Stand für das ' . Quartal::name($s->daten['geprueft_bis']) . ', geprüft am ' . Quartal::tag($s->daten['geprueft_am']) . '. Beträge und Voraussetzungen können sich geändert haben.', true);
        $gut = array_filter([$z->kv, $z->hzv], static fn(?Regelstand $s): bool => $s !== null && !$s->alt);
        if ($gut) $o .= '<p class="muted aw-geprueft-am">Regeln geprüft am ' . implode(' und ', array_unique(array_map(static fn(Regelstand $s): string => Quartal::tag($s->daten['geprueft_am']), $gut))) . ' (' . implode(', ', array_map(static fn(Regelstand $s): string => $s->daten['name'], $gut)) . ').</p>';
        return $o;
    }
    private static function note(string $ico, string $stark, string $text, bool $rot = false): string { return '<p class="aw-laufend' . ($rot ? ' aw-warnung' : '') . '" role="note">' . self::ico($ico) . '<span><strong>' . self::h($stark) . '</strong> ' . self::h($text) . '</span></p>'; }

    // ---- Dazu kommt voraussichtlich
    private static function dazu(Zuschlaege $z): string {
        [$kv, $hzv] = [$z->ergebnis['kv'], $z->ergebnis['hzv']]; $o = ''; self::$luecken = $z->luecken(); self::$gesagt = [];
        if ($kv !== null) $o .= self::kv($kv, $z->kv->daten);
        elseif ($z->kv !== null) $o .= '<section class="card"><h2>EBM</h2><p class="muted">Für dieses Quartal ist keine EBM-Statistik eingelesen.</p></section>';
        if ($hzv !== null) $o .= self::hzv($hzv, $z->hzv->daten);
        return '<div class="aw-spalten"><div>' . $o . '</div><div class="aw-seite">' . self::gesamt($z) . self::vergleich($z) . self::nicht($z) . '</div></div>';
    }

    private static function kv(array $e, array $s): string {
        $o = '<section class="card aw-posten-karte"><div class="kartenkopf"><h2>EBM: Dazu kommt voraussichtlich</h2>' . \PraxisherzModul::hilfe("Diese Ziffern setzt die KV selbst zu. In der Statistik von T2med fehlen sie oder stehen dort mit 0 €. Steht ein Betrag schon in der Datei, rechnet Praxisherz ihn nicht noch einmal.\n\n" . self::NAEHERUNG) . '</div>';
        $o .= '<p class="muted">Gerechnet mit ' . Zahl::tausend($e['faelle']['n']) . ' Behandlungsfällen' . ($e['faelle']['kv'] ? ' laut KV.' : ' aus der Statistik.') . '</p>' . self::fehlend($e['fehlt'], $e['ti']['feld'] !== '' ? [['feld' => 'ti_fehlt', 'was' => 'Fehlende TI-Anwendungen', 'fuer' => ['TI-Pauschale'], 'hoechstens' => 0]] : []) . self::fragen('');
        $o .= self::liste($e['posten'], $s) . implode('', array_map(static fn(string $t): string => '<p class="aw-hin">' . self::h('DMP: ' . $t) . '</p>', $e['dmp']['saetze'])) . '<table class="aw-aerzte aw-rechnung"><tbody>' . self::summe('Zwischensumme', $e['zwischensumme'], true) . self::summe('Verwaltungskosten der KV auf diese Zuschläge, ' . self::prozent($e['vk_satz']), $e['vk']);
        if ($e['ti']['betrag'] !== null) $o .= self::summe('TI-Pauschale: ' . $e['ti']['weg'], $e['ti']['betrag']);
        return $o . self::summe('Dazu zur EBM-Summe der Statistik, nach Abzug der Verwaltungskosten', $e['dazu'], true) . '</tbody></table>' . ($e['ti']['weg'] !== '' && $e['ti']['betrag'] === null ? '<p class="muted">TI-Pauschale nicht gerechnet: ' . self::h($e['ti']['weg']) . '</p>' : '') . self::saetze($e) . '</section>';
    }

    private static function hzv(array $e, array $s): string {
        $o = '<section class="card aw-posten-karte"><div class="kartenkopf"><h2>HZV: Dazu kommt voraussichtlich</h2>' . \PraxisherzModul::hilfe("Die Pauschalen der HZV rechnet die HÄVG aus. In der Statistik stehen sie nicht.\n\n" . self::kontakteHilfe(new Gruppen())) . '</div>';
        foreach ($e['vertraege'] as $id => $v) {
            $o .= '<h3>' . self::h($v['name']) . ' <span class="muted">Stand ' . self::h($v['stand']) . '</span></h3>' . self::fehlend($v['fehlt']) . self::fragen((string)$id) . self::liste($v['posten'], $s);
            $o .= '<table class="aw-aerzte aw-rechnung"><tbody>' . self::vertragssumme($v) . '</tbody></table>' . self::saetze($v);
        }
        foreach ($e['ohne'] as $v) $o .= '<p class="muted">' . (($bis = Pakete::ende((string)Einst::land(), (string)Einst::fach(), $v)) !== '' && self::$q > $bis ? 'Der Vertrag ' . self::h(Pakete::vertraege((string)Einst::land(), (string)Einst::fach())[$v] ?? $v) . ' galt nur bis zum ' . Quartal::name($bis) : 'Für den Vertrag ' . self::h($v) . ' gibt es keine Regeln') . '. Er ist nicht gerechnet.</p>';
        if ($e['summe'] === 0 && array_filter($e['vertraege'], static fn(array $v): bool => $v['fehlt'] !== [])) return $o . '<p class="aw-hin">Die HZV-Pauschalen sind noch nicht gerechnet, weil Angaben fehlen.</p></section>';
        return $o . '<table class="aw-aerzte aw-rechnung aw-ende"><tbody>' . self::summe('Verwaltungskosten der HÄVG auf diese Pauschalen' . ($e['satz'] === null ? '' : ', ' . self::prozent($e['satz'])), $e['abzug']) . self::summe('Dazu zur HZV-Summe der Statistik, nach Abzug der Verwaltungskosten', $e['dazu'], true) . '</tbody></table></section>';
    }

    /** Nie „0,00 €“, wo nur Angaben fehlen */
    private static function vertragssumme(array $v): string {
        if ($v['posten'] === [] && $v['fehlt']) return '<tr class="aw-stark"><td>' . self::h('Summe ' . $v['name']) . '</td><td class="z muted">noch nicht gerechnet</td></tr>';
        return self::summe('Summe ' . $v['name'] . ($v['fehlt'] ? ', soweit gerechnet' : ''), $v['summe'], true);
    }

    /** Fehlende Angaben: nie ein geratener Betrag, sondern der Weg zum Feld */
    private static function fehlend(array $f, array $dazu = []): string {
        $o = '';
        foreach ([...$f, ...$dazu] as $x) {
            $ziel = self::feld($x['feld'], self::$q);
            $o .= '<li><span><strong>' . self::h($x['was']) . '</strong><small>für ' . self::h(implode(', ', array_slice($x['fuer'], 0, 3)) . (count($x['fuer']) > 3 ? ' und ' . (count($x['fuer']) - 3) . ' weitere' : '')) . ($x['hoechstens'] > 0 ? '. Die 0000 steht ' . Zahl::mal($x['hoechstens']) . ' da; so viele Patienten waren es höchstens.' : '') . (($x['satz'] ?? '') !== '' ? '. ' . self::h($x['satz']) : '') . '</small></span>'
                . ($ziel === '' ? '<small class="muted">Kann ein Admin ' . ($x['feld'] === 'dmp' ? 'einrichten' : 'eintragen') . '</small>' : '<a class="button secondary" href="' . self::h($ziel) . '">' . ($x['feld'] === 'dmp' ? 'Zahlen aus T2med' : 'Bitte eintragen') . '</a>') . '</li>';
        }
        return $o === '' ? '' : '<ul class="aw-fehlt">' . $o . '</ul>';
    }
    /** Ja/Nein-Fragen, die nie beantwortet wurden, mit dem Betrag, um den es geht */
    private static function fragen(string $v): string {
        $l = []; $tipp = [];
        foreach (self::$luecken as $g) if ($g['v'] === $v) foreach ($g['offen'] as $f) if ($f['frage']) { $l[] = $f['was'] . (($b = DazuAnsicht::etwa($f)) !== '' ? ' (' . $b . ')' : ''); if (!in_array($f['tipp'], self::$gesagt, true)) $tipp[] = self::$gesagt[] = $f['tipp']; }
        if (!$l) return '';
        return '<p class="aw-hin"><strong>' . (count($l) === 1 ? 'Eine Frage offen:' : count($l) . ' Fragen offen:') . '</strong> ' . self::h(implode(', ', $l)) . '.' . self::h(($t = implode(' ', array_filter($tipp))) === '' ? '' : ' ' . $t) . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?q=' . self::$q . '&ansicht=fragen') . '">Beantworten</a>' : '') . '</p>';
    }
    /** Seite und Anker eines Feldes; '' ohne Recht */
    public static function feld(string $f, string $q): string {
        if (!self::$r['admin']) return '';
        // Kommt nur vom Agent: Wer die Basis verwaltet, landet gleich bei der Zuordnung, sonst auf der Seite mit dem Stand
        if ($f === 'dmp') return (aw_modul()->menue()['admin'] ?? false) === true ? SicherungAnsicht::VERWALTUNG . '#zuordnung' : aw_basis() . '/sicherung';
        if (str_starts_with($f, 'betrag:')) return aw_basis() . '/einstellungen?q=' . $q . '#f-' . self::id(substr($f, 7));
        if (isset(Angaben::offen(Angaben::vertraege())[$f])) return aw_basis() . '/zuschlaege?q=' . $q . '&ansicht=fragen#f-' . self::id($f);
        if (Angaben::zentral($f)) return aw_basis() . QualifikationAnsicht::ORT;
        if (isset(Angaben::felder(Angaben::vertraege())[$f])) return aw_basis() . '/einstellungen?q=' . $q . '#f-' . self::id($f);
        return aw_basis() . '/zuschlaege?q=' . $q . '&ansicht=zahlen#f-' . self::id($f);
    }
    public static function id(string $feld): string { return (string)preg_replace('/[^A-Za-z0-9_]/', '-', $feld); }

    private static function liste(array $posten, array $s): string {
        $o = ''; $g = '';
        foreach ($posten as $p) {
            if ($s['teil'] === 'kv' && $p['gruppe'] !== $g) { $o .= ($g === '' ? '' : '</div>') . '<h3>' . self::h($p['gruppe']) . '</h3><div class="aw-liste">'; $g = $p['gruppe']; }
            $qu = $s['quellen'][$p['quelle']];
            $o .= '<details class="aw-po"><summary><span class="aw-po-n">' . ($p['ziffer'] !== '' && $s['teil'] === 'kv' ? '<b>' . self::h($p['ziffer']) . '</b> ' : '') . self::h($p['name']) . '</span>' . (['naeherung' => '<span class="tag opt">Näherung</span>', 'unsicher' => '<span class="tag warn">unsicher</span>'][$p['sicher']] ?? '') . ($p['eigen'] ? '<span class="tag opt">eigener Betrag</span>' : '')
                . '<span class="z' . ($p['betrag'] < 0 ? ' aw-minus' : '') . '">' . Zahl::euro($p['betrag']) . '</span></summary><div>' . implode('', array_map(static fn(string $w): string => '<p>' . self::h($w) . '</p>', $p['weg'])) . ($p['hinweis'] !== '' ? '<p>' . self::h($p['hinweis']) . '</p>' : '')
                . '<p class="muted">Quelle: ' . self::quelle($qu) . '</p></div></details>';
        }
        if ($o === '') return '';
        return $s['teil'] === 'kv' ? $o . '</div>' : '<div class="aw-liste">' . $o . '</div>';
    }
    public static function quelle(array $q): string { return $q['url'] === '' ? self::h($q['name']) : '<a href="' . self::h($q['url']) . '" target="_blank" rel="noopener noreferrer">' . self::h($q['name']) . '</a>'; }
    private static function summe(string $t, int $n, bool $stark = false): string { return '<tr' . ($stark ? ' class="aw-stark"' : '') . '><td>' . self::h($t) . '</td><td class="z">' . Zahl::euro($n) . '</td></tr>'; }
    /** Schätzung ohne Cent */
    private static function rund(string $t, int $n, bool $stark = false): string { return '<tr' . ($stark ? ' class="aw-stark"' : '') . '><td>' . self::h($t) . '</td><td class="z">' . Zahl::euro($n, false) . '</td></tr>'; }
    private static function prozent(float $p): string { return rtrim(rtrim(number_format($p, 2, ',', '.'), '0'), ',') . "\u{A0}%"; }
    private static function saetze(array $e): string {
        $o = implode('', array_map(static fn(string $t): string => '<p class="aw-hin">' . self::h($t) . '</p>', $e['hinweise']));
        if ($e['datei']) $o .= '<p class="muted">Schon in der Statistik, daher nicht noch einmal gerechnet: ' . self::h(implode(', ', $e['datei'])) . '.</p>';
        if ($e['aus']) $o .= '<p class="muted">Laut Einstellungen nicht dabei: ' . self::h(implode(', ', array_unique($e['aus']))) . '.</p>';
        return $o;
    }

    private static function gesamt(Zuschlaege $z): string {
        $g = $z->gesamt(); $n = $z->fehlen();
        if (!$g) return '';
        $o = '<section class="card aw-gesamt"><h2>Gesamtschätzung nach Abzügen</h2><p class="muted">' . self::SCHAETZUNG . ' Verwaltungskosten sind hier abgezogen, auf der Übersicht nicht.</p>' . ($n > 0 ? '<p class="aw-hin">Es ' . ($n === 1 ? 'fehlt noch eine Angabe' : 'fehlen noch ' . $n . ' Angaben') . '. Bis dahin ist die Schätzung zu niedrig.</p>' : '') . '<table class="aw-aerzte aw-rechnung"><tbody>';
        foreach ($g as $b => $x) $o .= '<tr class="aw-stark"><td>' . Statistik::BEREICHE[$b] . '</td><td class="z">' . Zahl::euro($x['summe'], false) . '</td></tr>' . implode('', array_map(static fn(string $t, int $n): string => '<tr class="aw-klein"><td>' . $t . '</td><td class="z">' . Zahl::euro($n, false) . '</td></tr>', ['laut Statistik' . ($x['ergaenzt'] !== 0 ? ', mit ergänzten Beträgen' : ''), 'dazu', 'Verwaltungskosten', ...($x['ti'] > 0 ? ['TI-Pauschale'] : [])], [$x['datei'], $x['dazu'], $x['abzug'], ...($x['ti'] > 0 ? [$x['ti']] : [])]));
        if (count($g) > 1) $o .= '<tr class="aw-stark aw-alles"><td>Zusammen</td><td class="z">' . Zahl::euro(array_sum(array_column($g, 'summe')), false) . '</td></tr>';
        $rest = []; foreach ($g as $b => $x) if (($y = $x['datei'] + $x['dazu']) !== 0) $rest[$b === 'ebm' ? 'kv' : 'hzv'] = ($y + $x['abzug']) / $y;
        return $o . '</tbody></table>' . KuerzungAnsicht::zeilen($z->quartal, $z->umsatz()) . ErfahrungAnsicht::schaetzung($z->quartal, $z->umsatz(), array_sum(array_column($g, 'summe')), $rest) . '<p class="muted">Privat und IGeL sind nicht dabei.</p></section>';
    }

    /** Früheres Quartal daneben; was in einem mangels Angabe fehlt, ist auf beiden Seiten nicht dabei */
    private static function vergleich(Zuschlaege $z): string {
        $v = $z->vergleich(); $o = '';
        if ($v === null) return '';
        [$ua, $ub] = [$z->umsatz(), $v->umsatz()]; $ohne = [];
        foreach (['kv' => 'EBM', 'hzv' => 'HZV'] as $t => $name) {
            [$a, $b] = [$z->ergebnis[$t], $v->ergebnis[$t]];
            if ($a === null || $b === null) continue;
            [$na, $nb] = [$a['dazu'], $b['dazu']]; $anteil = static fn(array $e): float => 1 - ($e['vk_satz'] ?? $e['satz'] ?? ($e['summe'] > 0 ? -$e['abzug'] / $e['summe'] * 100 : 0)) / 100;
            foreach (Kennzahlen::draussen($ua[$t], $ub[$t], $z->quartal, $v->quartal) as $x) if ($x['za'] !== 0 || $x['zb'] !== 0) {
                $ti = $x['name'] === 'TI-Pauschale'; $na -= (int)round($x['za'] * ($ti ? 1 : $anteil($a))); $nb -= (int)round($x['zb'] * ($ti ? 1 : $anteil($b))); $ohne[] = $x;
            }
            $o .= '<tr><td>' . $name . '</td><td class="z">' . Zahl::euro($na, false) . '</td><td class="z muted">' . Zahl::euro($nb, false) . '</td></tr>';
        }
        if (($z->ergebnis['kv']['kriterien'] ?? []) !== [] && ($v->ergebnis['kv']['kriterien'] ?? []) !== []) $o .= '<tr><td>Voraussetzungen erfüllt</td><td class="z">' . $z->ergebnis['kv']['erfuellt'] . '</td><td class="z muted">' . $v->ergebnis['kv']['erfuellt'] . '</td></tr>';
        return '<section class="card"><h2>Im Vergleich</h2><table class="aw-aerzte"><thead><tr><th>Dazu</th><th class="z">' . Quartal::kurz($z->quartal) . '</th><th class="z">' . Quartal::kurz($v->quartal) . '</th></tr></thead><tbody>' . $o . '</tbody></table>' . ($ohne ? '<p class="muted aw-satz">' . self::h('Auf beiden Seiten ohne ' . DazuAnsicht::namen($ohne) . '.') . '</p>' : '') . '</section>';
    }

    private static function nicht(Zuschlaege $z): string {
        $o = '';
        foreach ([$z->kv, $z->hzv] as $s) if ($s !== null && $z->ergebnis[$s->daten['teil']] !== null) foreach ($s->daten['nicht'] as [$was, $grund]) $o .= '<li><strong>' . self::h($was) . '</strong><small>' . self::h($grund) . '</small></li>';
        return $o === '' ? '' : '<section class="card"><details class="aw-nicht"><summary><h2>Das rechnet Praxisherz nicht</h2></summary><ul>' . $o . '</ul></details></section>';
    }

    // ---- Vorhaltepauschale
    /** „7 von 10 erfüllt, 1 offen“ */
    private static function zahl(array $e): string { return $e['erfuellt'] . ' von ' . count($e['kriterien']) . ' erfüllt' . ($e['offen'] > 0 ? ', ' . $e['offen'] . ' offen' : ''); }
    private static function folge(array $e, array $s): string {
        $z = array_values(array_filter($s['posten'], static fn(array $p): bool => $p['art'] === 'zuschlag' && in_array($p['basis'], ['VP', 'VS'], true)));
        $o = $e['stufe'] < 0 ? 'Damit gibt es noch keinen Zuschlag.' : 'Daraus folgt ' . ($e['stufe'] === 1 ? 'der höhere Zuschlag' : 'der Zuschlag') . ' (' . implode(', ', array_map(static fn(array $p): string => $p['ziffern'][$e['stufe']], $z)) . ').';
        if (Zahl::$geld && $e['mehr'] !== null && $e['mehr']['betrag'] > 0) $o .= ' Ab ' . $e['mehr']['ab'] . ' Voraussetzungen wären es etwa ' . Zahl::euro($e['mehr']['betrag'], false) . ' mehr im Quartal.';
        return $o . ($e['offen'] > 0 ? ' Offene Punkte zählen noch nicht mit.' : '');
    }
    private static function marke2(array $x): string {
        [$k, $t] = self::MARKEN[$x['stand']];
        return $x['knapp'] ? '<span class="tag warn">' . ($x['stand'] === 'ja' ? 'knapp erfüllt' : 'knapp verfehlt') . '</span>' : "<span class=\"tag $k\">$t</span>";
    }
    private static function ziffern(array $m): string { return implode(', ', array_map(static fn(string $x): string => str_ends_with($x, '*') ? 'alle mit ' . substr($x, 0, -1) : str_replace('-', ' bis ', $x), $m)); }
    private static function anteil(float $p): string { return number_format($p, 1, ',', '.') . "\u{A0}%"; }

    private static function voraussetzungen(\PraxisherzModul $k, Zuschlaege $z): string {
        $e = $z->ergebnis['kv'];
        if ($e === null) return $z->kv === null ? '' : '<section class="card"><p class="muted">Für dieses Quartal ist keine EBM-Statistik eingelesen.</p></section>';
        if ($e['kriterien'] === []) $o = '<div class="aw-spalten"><section class="card aw-vor"><h2>Vorhaltepauschale</h2><p>Die zehn Voraussetzungen gibt es erst seit dem 1. Quartal 2026. Davor bekam jede Praxis dieselbe Vorhaltepauschale je Fall, mit Zu- oder Abschlag nach der Zahl der Fälle je Arzt.</p>';
        else {
        $o = '<div class="aw-spalten"><section class="card aw-vor"><div class="kartenkopf"><h2>Vorhaltepauschale: 10 Voraussetzungen</h2>' . \PraxisherzModul::hilfe("Die KV setzt zur Vorhaltepauschale (03040, 03043) einen Zuschlag zu, wenn in der Praxis mindestens zwei, und einen höheren, wenn mindestens acht von zehn Voraussetzungen erfüllt sind. Gerechnet wird je Quartal über alle Behandlungsfälle der Praxis.\n\n" . self::NUR) . '</div>'
            . '<p class="aw-gross">' . self::zahl($e) . '</p><p>' . self::folge($e, $z->kv->daten) . '</p><ol class="aw-kriterien">';
        foreach ($e['kriterien'] as $x) $o .= self::kriterium($k, $x, $e['faelle']['n'], $z->quartal);
        $o .= '</ol>'; }
        $o .= $e['kriterien'] === [] ? '</section>' : '<p class="muted">Anteile an ' . Zahl::tausend($e['faelle']['n']) . ' Behandlungsfällen' . ($e['faelle']['kv'] ? ' laut KV' : ' aus der Statistik') . '. ' . self::NUR . '</p></section>';
        $p = array_values(array_filter($z->kv->daten['posten'], static fn(array $p): bool => $p['art'] === 'sicherstellung'))[0] ?? null; if ($p === null) return $o . '</div>';
        $ja = count(array_filter($e['bereiche'], static fn(array $b): bool => $b['ja'])); $euro = $ja >= 3 && Zahl::$geld ? Regelstand::betrag($z->kv->daten, $p['id'] . '.' . $ja, Angaben::eigene(), $z->quartal)['wert'] : null;
        $o .= '<div class="aw-seite"><section class="card aw-vor"><div class="kartenkopf"><h2>Sicherstellung (' . self::h((string)($p['ziffer'] ?? $p['id'])) . ')</h2>' . \PraxisherzModul::hilfe("Die KV zahlt je Fall einen festen Betrag, wenn im Quartal Leistungen aus mindestens drei von vier Bereichen erbracht wurden.\n\n" . self::NUR) . '</div><p class="aw-gross">' . $ja . ' von 4 Bereichen</p><p>' . ($euro === null ? 'Ab drei Bereichen gibt es einen Betrag je Fall.' : 'Das gibt ' . Zahl::euro((int)round($euro * Zahl::EURO)) . ' je Fall mit ' . (count($e['je_fall']) === 1 ? 'Versichertenpauschale.' : 'Versicherten- oder Versorgungspauschale, auch im Folgequartal.')) . '</p><ul class="aw-kriterien">';
        foreach ($e['bereiche'] as $b) $o .= '<li><div><strong>' . self::h($b['name']) . '</strong> ' . \PraxisherzModul::hilfe('Ziffern: ' . self::ziffern($b['ziffern'])) . '<small>' . Zahl::mal($b['n']) . ($b['mindestens'] > 1 ? ', nötig ' . Zahl::mal($b['mindestens']) : '') . '</small></div><span class="tag ' . ($b['ja'] ? 'ok">erbracht' : 'err">nicht erbracht') . '</span></li>';
        return $o . '</ul></section></div></div>';
    }
    private static function kriterium(\PraxisherzModul $k, array $x, int $f, string $q): string {
        $t = $x['weil']; $bild = '';
        if ($x['anteil'] !== null) {
            $t = Zahl::tausend($x['zaehler']) . ' von ' . Zahl::tausend($f) . ' = ' . self::anteil($x['anteil']) . ', nötig ' . $x['schwelle'] . "\u{A0}%";
            if ($x['stand'] === 'nein') $t .= '. Es ' . ($x['noch'] === 1 ? 'fehlt eine Leistung.' : 'fehlen ' . Zahl::tausend($x['noch']) . ' Leistungen.');
            elseif ($x['stand'] === 'ja' && $x['knapp'] && $x['reicht'] !== null) $t .= '. Reicht bis ' . Zahl::tausend($x['reicht']) . ' Fälle.';
            if ($x['weil'] !== '') $t .= (str_ends_with($t, '.') ? ' ' : '. ') . $x['weil'];
            $bild = Balken::schwelle($x['anteil'], (float)$x['schwelle']);
        }
        if ($x['art'] === 'randzeiten' && $x['stand'] !== 'ja' && ($r = Angaben::randzeiten((array)$k->verbindung('zeiten')))) $t .= ' In Ihren Öffnungszeiten steht: ' . implode(', ', $r) . '.';
        $hilfe = implode("\n\n", array_filter([$x['hinweis'], $x['ziffern'] ? 'Ziffern: ' . self::ziffern($x['ziffern']) : '']));
        $ziel = $x['feld'] !== '' ? self::feld($x['feld'], $q) : '';
        // Nur mit den Hinweisen je Patient und dem Recht dazu: wer zu genau diesen Ziffern in Frage kommt
        $leute = '';
        if ($x['art'] === '' && self::$patienten && in_array($q, Patienten::wahl(), true) && isset(Voraussetzungen::fuer($q)?->liste[$x['nr']])) {
            $n = Patienten::vorhalte($q)[$x['nr']] ?? 0;
            $leute = $n === 0 ? '<small>Zurzeit kein Patient dazu offen.</small>' : '<a href="' . self::a('/patienten/suche?q=' . $q . '&v=' . $x['nr']) . '">' . ($n === 1 ? 'Ein Patient ansehen' : Zahl::tausend($n) . ' Patienten ansehen') . '</a>';
        }
        return '<li><span class="aw-nr">' . $x['nr'] . '</span><div><strong>' . self::h($x['kurz']) . '</strong> ' . ($hilfe !== '' ? \PraxisherzModul::hilfe($hilfe) : '') . '<small>' . self::h($t) . '</small>' . $bild . ($ziel !== '' ? '<a href="' . self::h($ziel) . '">Bitte eintragen</a>' : '') . $leute . '</div>' . self::marke2($x) . '</li>';
    }

    // ---- Zahlen zum Quartal (nur Admin)
    private static function zahlen(Zuschlaege $z): string {
        $q = $z->quartal; $ist = Angaben::quartal($q); $vq = Quartal::minus($q, 1); $vor = Angaben::quartal($vq); $v = Regelstand::kv($vq) === null ? null : Zuschlaege::zu($vq);
        if (($n = ($v?->ergebnis['kv']['kriterien'] ?? []) === [] ? null : $v->ergebnis['kv']['erfuellt']) !== null) $vor['krit_vor'] = $n; else unset($vor['krit_vor']);
        if ($v !== null && $v->laufend()) unset($vor['krit_vor']); $vorOffen = (int)($v?->ergebnis['kv']['offen'] ?? 0);
        $leer = false; $o = ''; $si = Sicherung::angaben($q);
        foreach (Angaben::jeQuartal(Angaben::vertraege(), $z->hzv) as $wo => $felder) {
            if ($wo === 'KV' && $z->kv === null) $felder = array_intersect_key($felder, ['faelle_kv' => 1] + Angaben::uebersicht(true));      // ohne Regelstand nur, was die Übersicht braucht
            if (!Zahl::$geld) $felder = array_filter($felder, static fn(string|int $n): bool => !Angaben::euro((string)$n), ARRAY_FILTER_USE_KEY);
            $o .= '<fieldset class="aw-block"><legend>' . self::h($wo === 'KV' ? 'KV' : $z->hzv->daten['vertraege'][$wo]['name']) . '</legend><div class="form-zwei drei">';
            foreach ($felder as $f => [$art, $name, $hilfe, $wahl]) {
                $w = isset($ist[$f]) ? str_replace('.', ',', (string)$ist[$f]) : ''; $alt = isset($vor[$f]) && !preg_match('/^k[zbg]\./', $f) && $w === '' && !isset($si[$f]) ? str_replace('.', ',', (string)$vor[$f]) : ''; $leer = $leer || $alt !== ''; $id = 'f-' . self::id($f);
                $o .= '<div class="aw-feld"><label for="' . $id . '">' . self::h($name) . (str_starts_with($hilfe, 'Freiwillig') ? ' <span class="muted">(freiwillig)</span>' : '') . '</label>' . ($hilfe !== '' ? \PraxisherzModul::hilfe($hilfe) : '')
                    . ($art === 'wahl' ? '<select id="' . $id . '" name="a[' . self::h($f) . ']"><option value="">nicht angegeben</option>' . implode('', array_map(static fn(string $n, string $t): string => '<option value="' . $n . '"' . ($n === $w ? ' selected' : '') . '>' . $t . '</option>', array_keys($wahl), $wahl)) . '</select>' : '<input id="' . $id . '" name="a[' . self::h($f) . ']" inputmode="' . ($art === 'komma' ? 'decimal' : 'numeric') . '" maxlength="10" autocomplete="off" value="' . self::h($w) . '">')
                    . (isset($si[$f]) ? '<p class="muted">Aus der Sicherung: <strong>' . Zahl::tausend($si[$f]) . '</strong>' . ($w === '' ? ', wird benutzt' : '. Ihre Angabe geht vor.') . '</p>' : '')
                    . ($alt !== '' ? '<p class="muted">' . ($f === 'krit_vor' ? 'Gerechnet für ' . Quartal::name($vq) : 'Im ' . Quartal::name($vq)) . ': ' . self::h($wahl[$alt] ?? $alt) . ($f === 'krit_vor' && $vorOffen > 0 ? ', ' . $vorOffen . ' noch offen' : '') . ' <button type="button" class="link" data-aw-einsetzen="' . $id . '" data-wert="' . self::h($alt) . '" hidden>einsetzen</button></p>' : '') . '</div>';
            }
            $o .= '</div></fieldset>';
        }
        return '<section class="card aw-zahlen"><h2>Zahlen zum ' . Quartal::name($q) . '</h2><p class="muted">Diese Zahlen stehen in keiner Datei von T2med. ' . ($si ? 'Was in der Sicherung steht, benutzt Praxisherz, solange das Feld leer ist. Leer heißt sonst' : 'Leer heißt') . ': nicht angegeben, dann rechnet Praxisherz den Posten nicht. Freiwillige Felder dürfen leer bleiben.</p>'
            . ($leer ? '<p class="muted">Zahlen aus dem Vorquartal sind nur ein Vorschlag. <button type="button" class="secondary" data-aw-einsetzen="alle" hidden>Alle Vorschläge einsetzen</button></p>' : '') . self::form('quartal', ['q' => $q], $o . '<p><button class="primary">Speichern</button></p>') . '</section>';
    }

    // ---- Übersicht, Reiter „Umsatz“
    /** @return array{0:string, 1:string} die Karten „Dazu kommt voraussichtlich“ und „Vorhaltepauschale“ */
    public static function start(string $q): array {
        $z = Zuschlaege::zu($q); $ziel = '/zuschlaege?q=' . $q; self::$q = $q;
        if (($g = $z->grund()) !== '') return isset(Pakete::faecher()[(string)Einst::fach()]) ? ['<section class="card aw-start"><h2>Zuschläge und Pauschalen</h2><p class="muted">' . self::h($g) . '</p></section>', ''] : ['', ''];
        [$kv, $hzv] = [$z->ergebnis['kv'], $z->ergebnis['hzv']]; $alt = $z->kv->alt || $z->hzv?->alt;
        $warn = $alt ? '<p class="aw-hin">Die Regeln sind für dieses Quartal nicht geprüft.</p>' : ''; $n = $z->fehlen();
        if ($kv === null && $hzv === null) return ['', ''];
        $vorhalte = $kv === null ? '' : self::vorhalte($kv, $z, $ziel, $warn); if (!Zahl::$geld) return ['', $vorhalte];
        $o = '<section class="card aw-start"><h2>Dazu kommt voraussichtlich</h2><p class="muted">Was KV und HÄVG selbst zusetzen. ' . self::SCHAETZUNG . ' Verwaltungskosten sind nicht abgezogen.' . ($z->laufend() ? ' Zwischenstand.' : '') . '</p>' . $warn . '<table class="aw-aerzte aw-rechnung"><tbody>';
        if ($g = $z->gesamt()) {
            // Zeilen, die zusammen die Schätzung ergeben
            $namen = implode(' und ', array_map(static fn(string $b): string => Statistik::BEREICHE[$b], array_keys($g))); $summe = static fn(string $s): int => array_sum(array_column($g, $s));
            $o .= self::rund($namen . ' laut Statistik', $summe('datei'));
            foreach ($g as $b => $x) $o .= $b === 'hzv' && $x['dazu'] === 0 && array_filter($hzv['vertraege'], static fn(array $v): bool => $v['fehlt'] !== []) ? '<tr><td>dazu HZV</td><td class="z muted">Angaben fehlen</td></tr>' : self::rund('dazu ' . Statistik::BEREICHE[$b], $x['dazu'] + $x['ti']);
            $o .= self::rund($namen . ' mit Zuschlägen', $summe('summe') - $summe('abzug'), true);
        }
        $o .= '</tbody></table>' . ($g ? KuerzungAnsicht::zeilen($q, $z->umsatz()) . ErfahrungAnsicht::schaetzung($q, $z->umsatz(), $summe('summe') - $summe('abzug'), []) : '') . ($n > 0 ? '<p class="aw-hin">' . ($n === 1 ? 'Eine Angabe fehlt' : $n . ' Angaben fehlen') . ' noch. Bis dahin ist die Schätzung zu niedrig.</p>' : '') . '<p><a class="button secondary" href="' . self::a($ziel) . '">Einzeln ansehen</a></p></section>';
        return [$o, $vorhalte];
    }
    private static function vorhalte(array $kv, Zuschlaege $z, string $ziel, string $warn): string {
        $o = '<section class="card aw-start"><h2>Vorhaltepauschale: 10 Voraussetzungen</h2><p><strong>' . self::zahl($kv) . '.</strong> ' . self::folge($kv, $z->kv->daten) . ($z->laufend() ? ' Zwischenstand.' : '') . '</p>' . $warn . '<details class="aw-mehr"><summary>Alle Voraussetzungen</summary><ol class="aw-kurz">';
        foreach ($kv['kriterien'] as $x) $o .= '<li><span>' . self::h($x['kurz']) . '</span>' . self::marke2($x) . '</li>';
        return $o . '</ol></details><p><a class="button secondary" href="' . self::a($ziel . '&ansicht=voraussetzungen') . '">Anteile ansehen</a></p></section>';
    }
}
