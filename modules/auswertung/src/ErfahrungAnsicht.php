<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** „Berechnung und Bescheid“ auf der Seite „Bescheide“ und die Zeile „Erfahrung aus Bescheiden“ neben Umsatz und Fallwert. Nur Anzeige; gerechnet wird in Erfahrung. */
final class ErfahrungAnsicht extends Ansicht {
    private const NAME = 'Erfahrung aus Bescheiden';
    /** Pauschale an, aber die Berechnung braucht sie nicht mehr */
    private const OHNE = ['passt' => 'Die Berechnung passt inzwischen auch ohne Pauschale. Bitte ausschalten, sonst zählt der Unterschied doppelt.', 'schwankt' => 'Im Mittel gleicht es sich inzwischen aus. Bitte prüfen, ob Sie die Pauschale noch brauchen.'];

    // ---- Karte auf der Seite „Bescheide“
    public static function karte(): string {
        if (!Zahl::$geld || !($l = Erfahrung::uebersicht())) return '';
        $o = '<section class="card" id="erfahrung"><div class="kartenkopf"><h2>Berechnung und Bescheid</h2>' . \PraxisherzModul::hilfe("Verglichen wird nur, was auf beiden Seiten gleich abgegrenzt ist, vor Abzug der Verwaltungskosten.\n\nKV: das ausgezahlte Honorar der gesetzlichen Kassen. Ohne TI-Pauschale, Privat, BG und sonstige Kostenträger. Ob Ihre Statistik sonstige Kostenträger enthält, weiß Praxisherz nicht; dann ist der Unterschied etwas zu groß.\n\nHZV: Leistungen und Impfungen des Quartals nach dem Abzug wegen Mengenbegrenzung. Er steht auf beiden Seiten gleich da und steckt deshalb nie in der Pauschale. Ohne Korrekturen anderer Quartale.\n\nWerte, die Sie schon übernommen haben, sind eingerechnet und zählen nicht doppelt. Der Vorschlag ist der mittlere Wert (Median) der letzten höchstens " . Erfahrung::QUARTALE . ' vergleichbaren Quartale. Warnfarben, Grenzen und der Vergleich mit der Fachgruppe rechnen nie damit.') . '</div>'
            . '<p class="muted">So weit lag die Berechnung von Praxisherz neben Ihren Bescheiden. Mit einem pauschalen Zuschlag oder Abzug sehen Sie auch für Quartale ohne Bescheid, was voraussichtlich kommt.</p><ul class="aw-erf">';
        foreach ($l as $x) $o .= '<li>' . self::teil($x) . '</li>';
        return $o . '</ul><p class="muted">' . DazuAnsicht::SCHAETZUNG . ' Die Pauschale steht immer als eigene Zeile da und wirkt nicht mehr, sobald der Bescheid des Quartals eingelesen ist.</p></section>';
    }
    private static function teil(array $x): string {
        $v = $x['vorschlag']; $g = $x['gilt']; $an = ($g['p'] ?? null) !== null; $n = count($v['aus']); $p = $v['p'] === null ? '' : Erfahrung::prozent($v['p']);
        $aus = $n > 0 ? '<small>' . ($n === 1 ? 'aus einem Quartal: ' : 'aus ' . $n . ' Quartalen: ') . self::quartale($v['aus']) . '</small>' : '';
        $satz = match ($v['art']) {
            'keine' => $x['quartale'] === [] ? 'Die Bescheide dazu sind gelöscht. Die Pauschale gilt weiter, bis Sie sie ausschalten.' : '<b>Noch kein Vergleich möglich</b>',
            'schwankt' => '<b>Schwankt, im Mittel ausgeglichen</b>, ' . self::h($v['warum']) . '. Eine Pauschale hilft hier nicht. Bitte die Unterschiede ansehen.',
            'passt' => "<b>Ihre Berechnung passt</b> (weniger als 0,5\u{A0}% daneben)" . ($v['warum'] === '' ? '' : ', ' . self::h($v['warum'])),
            'gross' => '<b>Hier fehlt vermutlich etwas Bestimmtes</b> (' . $p . '). Eine Pauschale wäre geraten. Bitte zuerst die größten Unterschiede ansehen.',
            default => ($an && $x['neu'] ? '<span class="tag warn">neu</span> ' : '') . 'Vorschlag: <b>' . $p . '</b>' . ($v['warum'] === '' ? '' : ', ' . self::h($v['warum'])),
        };
        $o = '<div class="aw-erf-kopf"><div><h3>' . self::h($x['name']) . '</h3>' . ($an ? '<p><span class="tag ok">an</span> <b>' . Erfahrung::prozent($g['p']) . '</b> ab dem ' . Quartal::name($g['ab']) . ', ' . self::nach($g['aus']) . '</p>' : '') . '<p>' . $satz . $aus . '</p>'
            . ($an && isset(self::OHNE[$v['art']]) ? '<p class="aw-hin">' . self::OHNE[$v['art']] . '</p>' : '') . '</div>' . (self::$r['admin'] ? self::knoepfe($x) : '') . '</div>';
        return $o . self::einzeln($x);
    }
    /** Ein Klick je Zeile; die Zahl lässt sich vorher ändern. Ohne Vorschlag ist das Feld leer. */
    private static function knoepfe(array $x): string {
        $v = $x['vorschlag']; $an = ($x['gilt']['p'] ?? null) !== null; $da = $v['art'] === 'vorschlag'; $id = 'erf-' . ZuschlagAnsicht::id($x['teil']);
        $wert = $da ? str_replace(['−', "\u{A0}%", '+'], ['-', '', ''], Erfahrung::prozent($v['p'])) : '';
        $form = self::form('bescheid-erfahrung', ['teil' => $x['teil']], '<label for="' . $id . '">Prozent, von -30 bis +30</label><span><input id="' . $id . '" name="p" value="' . $wert . '" size="6" maxlength="6" required autocomplete="off"><button class="' . ($v['wahl'] ? 'primary' : 'secondary') . '">' . ($da && !$v['wahl'] ? 'Trotzdem übernehmen' : ($an ? 'Ändern' : 'Übernehmen')) . '</button></span>', 'aw-erf-form');
        $o = $da ? $form : ($v['art'] === 'keine' ? '' : '<details class="aw-mehr"><summary>Trotzdem eine Zahl eintragen</summary>' . $form . '</details>');
        if ($an || ($x['gilt'] === null && $v['wahl'])) $o .= self::form('bescheid-erfahrung-aus', ['teil' => $x['teil']], '<button class="secondary">' . ($an ? 'Ausschalten' : 'Nicht verwenden') . '</button>', 'inline');
        return $o === '' ? '' : '<div class="aw-erf-tun">' . $o . '</div>';
    }
    private static function einzeln(array $x): string {
        if ($x['quartale'] === []) return '';
        $o = '<div class="aw-rolle"><table class="aw-besch"><thead><tr><th scope="col">Quartal</th><th scope="col">Berechnung</th><th scope="col">Bescheid</th><th scope="col">Unterschied</th><th scope="col">Prozent</th></tr></thead><tbody>'; $luecken = false; $neu = null;
        foreach ($x['quartale'] as $m) {
            $kopf = '<tr><th scope="row"><a href="' . self::a('/bescheide?q=' . $m['q'] . '#vergleich') . '">' . Quartal::name($m['q']) . '</a>' . ($m['grund'] === '' ? '' : '<small>Nicht vergleichbar. ' . self::h($m['grund']) . '</small>') . '</th>';
            if ($m['grund'] !== '') { $o .= $kopf . str_repeat('<td class="leer">–</td>', 4) . '</tr>'; continue; }
            $neu ??= $m['q']; $luecken = $luecken || $m['luecken']; $u = $m['bescheid'] - $m['eigen'];
            $o .= $kopf . '<td data-l="Berechnung">' . Zahl::euro($m['eigen']) . '</td><td data-l="Bescheid">' . Zahl::euro($m['bescheid']) . '</td><td data-l="Unterschied">' . ($u > 0 ? '+' : '') . Zahl::euro($u) . '</td><td data-l="Prozent"><strong>' . Erfahrung::prozent((int)round($m['prozent'] * 10)) . '</strong></td></tr>';
        }
        $o .= '</tbody></table></div>'; $l = $neu === null ? [] : Erfahrung::abweichungen($x['teil'], $neu);
        if ($l) {
            $o .= '<h4>Die größten Unterschiede im ' . Quartal::name($neu) . '</h4><ul class="aw-gruende">'; foreach ($l as $y) $o .= '<li>' . self::abweichung($y, $x['teil'], $neu) . '</li>';
            $o .= '</ul><p class="muted">Lässt sich eine davon gezielt einstellen, ist das besser als eine Pauschale.' . ($luecken ? ' Für die Berechnung fehlen noch Angaben.' . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?q=' . $neu) . '">Ansehen</a>' : '') : '') . '</p>';
        }
        return '<details class="aw-mehr"' . ($x['vorschlag']['art'] === 'gross' ? ' open' : '') . '><summary>Quartale und größte Unterschiede</summary>' . $o . '</details>';
    }
    private static function abweichung(array $y, string $teil, string $q): string {
        $e = static fn(?int $n): string => Zahl::euro((int)$n); $dmp = $teil === 'kv' && str_starts_with($y['name'], '92'); $name = '<b>' . self::h($y['name']) . ':</b> ';
        [$text, $ziel, $weg] = match ($y['art']) {
            'quote' => ['gerechnet ' . $e($y['eigen']) . ', ausgezahlt ' . $e($y['bescheid']) . '. Die KV zahlt hier nicht den vollen Betrag aus (Quote).', '', ''],
            'fehlt' => ['im Bescheid ' . $e($y['bescheid']) . ', in der Berechnung nichts.', $teil === 'kv' ? '/einstellungen?q=' . $q . '#zuschlaege' : '/zuschlaege?q=' . $q . '&ansicht=zahlen', $teil === 'kv' ? 'Angaben zu Zuschlägen ansehen' : 'Zahlen zum Quartal ansehen'],
            'zuviel' => ['gerechnet ' . $e($y['eigen']) . ', im Bescheid nichts.', $teil === 'kv' ? '/einstellungen?q=' . $q . '#zuschlaege' : '/zuschlaege?q=' . $q . '&ansicht=zahlen', $teil === 'kv' ? 'Angaben zu Zuschlägen ansehen' : 'Zahlen zum Quartal ansehen'],
            default => ['im Bescheid ' . $e($y['bescheid']) . ', gerechnet ' . $e($y['eigen']) . '.', $y['gleich'] ? '/einstellungen?q=' . $q . '#betraege' : ($teil === 'kv' ? '/ziffern?q=' . $q : '/zuschlaege?q=' . $q . '&ansicht=zahlen'), $y['gleich'] ? 'Beträge ansehen' : ($teil === 'kv' ? 'Ziffern ansehen' : 'Zahlen zum Quartal ansehen')],
        };
        if ($dmp && $y['art'] !== 'quote' && ($d = ZuschlagAnsicht::feld('dmp', $q)) !== '') return $name . $text . ' <a href="' . self::h($d) . '">Zahlen aus T2med ansehen</a>';
        return $name . $text . ($ziel === '' || !self::$r['admin'] ? '' : ' <a href="' . ($ziel[0] === '#' ? $ziel : self::a($ziel)) . '">' . $weg . '</a>');
    }
    /** „nach 2/2026, 3/2026“; ohne Quartale stammt die Zahl nicht aus dem Vorschlag */
    private static function nach(array $l): string { return $l ? 'nach ' . self::quartale($l) : 'von Hand eingetragen'; }
    private static function quartale(array $l): string { sort($l); return implode(', ', array_map(Quartal::kurz(...), array_map('strval', $l))); }

    // ---- Neben Umsatz und Fallwert
    /** Kennzahl → Teile und woraus sie besteht */
    private const TEILE = ['umsatz' => ['kv', 'hzv'], 'kv' => ['kv'], 'hzv' => ['hzv'], 'je_kasse' => ['kv', 'hzv'], 'kv_fall' => ['kv'], 'hzv_pat' => ['hzv']];
    /** Pauschale für eine Kennzahl in deren Einheit. @param array<string,mixed> $x Kennzahlen::quartal() @return array{l:list<array<string,mixed>>, wert:int}|null */
    public static function dazu(string $k, array $x): ?array {
        if (!isset(self::TEILE[$k], $x['q']) || !($x['dazu'] ?? []) || ($x['w'][$k] ?? null) === null || ($k === 'hzv_pat' && $x['art'][$k] === 'haevg')) return null;
        $aus = []; $nenner = $x['nenner'][$k] ?? null;
        foreach (Erfahrung::fuer($x['q'], $x['dazu']) as $y) if (in_array($y['b'], self::TEILE[$k], true)) $aus[] = ['betrag' => $k === 'kv_fall' ? Erfahrung::anteil((int)$x['w'][$k], $y['p']) : ($nenner === null ? $y['betrag'] : intdiv($y['betrag'], $nenner))] + $y;
        return $aus ? ['l' => $aus, 'wert' => (int)$x['w'][$k] + array_sum(array_column($aus, 'betrag'))] : null;
    }
    /** „voraussichtlich 312,4 Tsd. €“ für Kacheln */
    public static function kurz(string $k, array $x): string { return ($d = self::dazu($k, $x)) === null ? '' : 'voraussichtlich ' . Kennzahlen::text($k, $d['wert']); }
    /** Unter der Kennzahl: Berechnung, je Teil eine Zeile, Summe */
    public static function zeilen(string $k, array $x): string {
        if (($d = self::dazu($k, $x)) === null) return ''; $euro = $k === 'umsatz' ? static fn(int $n): string => Zahl::euro($n, false) : static fn(int $n): string => Zahl::euro($n);
        return self::rechnung('Berechnung von Praxisherz', (int)$x['w'][$k], $d['l'], $euro);
    }
    /** @param list<array<string,mixed>> $l */
    private static function rechnung(string $kopf, int $wert, array $l, callable $euro): string {
        $o = '<table class="aw-aerzte aw-rechnung aw-erf-tab"><tbody>' . ($kopf === '' ? '' : '<tr><td>' . $kopf . '</td><td class="z">' . $euro($wert) . '</td></tr>');
        foreach ($l as $y) $o .= '<tr><td>' . self::NAME . (count($l) > 1 || $y['b'] === 'hzv' ? ', ' . self::h($y['name']) : '') . ': ' . Erfahrung::prozent($y['p']) . '<small>' . self::nach($y['aus']) . '</small>' . '</td><td class="z">' . $euro($y['betrag']) . '</td></tr>';
        return $o . '<tr class="aw-stark"><td>voraussichtlich</td><td class="z">' . $euro($wert + array_sum(array_column($l, 'betrag'))) . '</td></tr></tbody></table>';
    }
    /** Seite „Zuschläge“ und die Karte der Startseite: $wert = Schätzung dort, $rest = Anteil, der nach Verwaltungskosten bleibt, je kv und hzv (1.0 = vor Abzug). Die Schätzung selbst steht dort schon in der Zeile darüber */
    public static function schaetzung(string $q, array $umsatz, int $wert, array $rest): string {
        $l = array_map(static fn(array $y): array => ['betrag' => (int)round($y['betrag'] * ($rest[$y['b']] ?? 1.0))] + $y, Erfahrung::fuer($q, $umsatz));
        return $l ? self::rechnung('', $wert, $l, static fn(int $n): string => Zahl::euro($n, false)) : '';
    }
    /** Für Tabelle, Excel und PDF: je Quartal ein Satz, weil dort nur die reine Berechnung steht. @return list<string> */
    public static function saetze(array $reihe): array {
        $je = []; $aus = [];
        foreach ($reihe as $q => $x) if (($d = self::dazu('umsatz', $x)) !== null) { $je[] = Quartal::kurz((string)$q) . ' ' . Kennzahlen::text('umsatz', $d['wert']); foreach ($d['l'] as $y) $aus[$y['name']] = $y['name'] . ' ' . Erfahrung::prozent($y['p']) . ' ' . self::nach($y['aus']); }
        return $je ? [self::NAME . ' (' . implode('; ', $aus) . '): Umsatz voraussichtlich ' . implode(', ', $je) . '. In der Tabelle steht die reine Berechnung.'] : [];
    }

    /** Am Quartal ohne Bescheid: Es gibt einen neuen Vorschlag */
    public static function hinweis(string $q): string {
        if (!Zahl::$geld || !self::$r['admin']) return '';
        $l = $aus = [];
        foreach (Erfahrung::uebersicht() as $x) {
            if ($q < $x['ab']) continue; $v = $x['vorschlag']; $an = ($x['gilt']['p'] ?? null) !== null;
            if ($an && $v['art'] === 'passt') $aus[] = $x['name'];
            elseif ($x['neu']) $l[] = $x['name'] . ($v['art'] === 'vorschlag' ? ' ' . Erfahrung::prozent($v['p']) : '') . ($an ? ' (eingestellt ' . Erfahrung::prozent($x['gilt']['p']) . ')' : '');
        }
        if (!$l && !$aus) return '';
        return '<p class="aw-laufend aw-bescheid" role="note">' . self::ico('dokument') . '<span><strong>' . self::NAME . ':</strong> ' . ($aus ? self::h(implode(', ', $aus)) . ': ' . self::OHNE['passt'] . ' ' : '') . ($l ? ($aus ? 'Neuer' : 'neuer') . ' Vorschlag für ' . self::h(implode(', ', $l)) . '. ' : '') . '<a href="' . self::a('/bescheide#erfahrung') . '">Ansehen</a></span></p>';
    }
}
