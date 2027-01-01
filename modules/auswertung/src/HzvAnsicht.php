<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** „KV und HZV im Vergleich“: Karte beim Patienten ohne HZV und Spalte in der Liste „HZV möglich“. Gerechnet in HzvVergleich; nur mit Recht auf Beträge, nie mit einer Aufforderung. */
final class HzvAnsicht extends Ansicht {
    private const SATZ = 'Schätzung. Die Teilnahme ist freiwillig, entscheidend ist der Nutzen für den Patienten.';
    private const HILFE = "Dieselben Leistungen, einmal über die KV, einmal über den HZV-Vertrag, beides mit den heutigen Beträgen und vor Abzug der Verwaltungskosten.\n\nWas in der HZV in der Pauschale steckt und was einzeln bezahlt wird, sagt der Ziffernkranz des Vertrags. Was nicht dazugehört, läuft weiter über die KV und zählt auf beiden Seiten. Lässt der Vertrag etwas offen oder fehlt ein Betrag, zählt es bei der HZV nicht mit und steht daneben.\n\nObergrenzen und Quoten der ganzen Praxis sind nicht dabei.";
    private const ZEIGEN = 200;

    private static function darf(): bool { return self::$r['betraege'] && Zahl::$geld && Regelwerk::mitHzv() && HzvVergleich::zu()->da(); }
    /** „+12 €“, „−3 €“ */
    private static function mehr(int $n): string { return ($n > 0 ? '+' : '') . Zahl::euro($n, false); }
    private static function spanne(array $e): string { [$a, $b] = HzvVergleich::spanne($e); return self::mehr($a) === self::mehr($b) ? self::mehr($a) : self::mehr($a) . ' bis ' . self::mehr($b); }
    private static function zeitraum(array $e): string { $l = $e['quartale']; return $e['laufend'] ? 'Im laufenden Quartal' : (count($l) === 1 ? 'Im ' . Quartal::name($l[0]) : 'In ' . ([2 => 'zwei', 3 => 'drei', 4 => 'vier'][count($l)]) . ' Quartalen (' . Quartal::kurz($l[0]) . ' bis ' . Quartal::kurz(end($l)) . ')'); }

    /** @param array<string,mixed> $d Patient der Lieferung */
    public static function karte(array $d, ?int $alter): string {
        if (!self::darf()) return ''; $r = HzvVergleich::zu(); if ($r->grund($d) !== '') return '';
        $e = $r->fuer($d, $alter); $n = count($e['vertraege']); $offen = ($d['kasse_hzv'] ?? null) === true ? '' : ' Ob seine Kasse einen Vertrag mit Ihnen hat, ist nicht bekannt.';
        $o = '<section class="card aw-hv" id="hzv-vergleich"><div class="kartenkopf"><h2>KV und HZV im Vergleich</h2>' . \PraxisherzModul::hilfe(self::HILFE) . '</div><p>' . self::zeitraum($e) . ' über die KV: <strong>' . Zahl::euro($e['kv']) . '</strong>. Mit HZV: <strong class="aw-hv-mehr">' . self::spanne($e) . '</strong>' . ($n > 1 ? ', je nach Vertrag' : '') . '.</p>'
            . '<p class="muted">' . ($n > 1 ? 'Welche Kasse der Patient hat, steht nicht in den Zahlen. Es gilt die Zeile seiner Kasse.' : '') . $offen . '</p><div class="aw-liste">';
        foreach ($e['vertraege'] as $x) $o .= '<details class="aw-po"><summary><span class="aw-po-n">' . self::h($x['name']) . '</span>' . ($x['offen'] || $x['fragen'] ? '<span class="tag opt">nicht alles gerechnet</span>' : '') . '<span class="aw-hv-s">' . Zahl::euro($x['summe'], false) . '</span><strong class="aw-hv-d">' . self::mehr($x['mehr']) . '</strong></summary><div>' . self::einzeln($x) . '</div></details>';
        $kv = ($aus = $r->zuschlaegeAus()) === '' ? 'Die Zuschläge der KV je Fall (Vorhaltepauschale) fehlen noch, die KV-Seite ist deshalb zu niedrig.' : ($e['je_fall'] > 0 ? 'In der KV-Summe: Leistungen ' . Zahl::euro($e['leistungen']) . ' und Zuschläge je Fall ' . Zahl::euro($e['je_fall']) . ' (Durchschnitt Ihrer Praxis, ' . Quartal::name($aus) . ').' : '');
        return $o . '</div>' . ($e['ohne'] ? '<p class="aw-hin">Ohne bekannten Betrag bei der KV, dort nicht mitgezählt: ' . self::h(implode(', ', $e['ohne'])) . '.</p>' : '') . '<p class="muted aw-satz">' . trim($kv . ' ' . self::SATZ) . '</p></section>';
    }
    private static function einzeln(array $x): string {
        $o = '<table class="aw-aerzte aw-rechnung"><tbody>'; $zeile = static fn(string $t, int $n, bool $stark = false): string => '<tr' . ($stark ? ' class="aw-stark"' : '') . '><td>' . $t . '</td><td class="z">' . Zahl::euro($n) . '</td></tr>';
        foreach ($x['posten'] as $p) $o .= $zeile(self::h($p['name']) . ($p['n'] > 1 ? ' <span class="muted">' . Zahl::mal($p['n']) . '</span>' : ''), $p['betrag']);
        if ($x['bleibt'] > 0) $o .= $zeile('Läuft weiter über die KV', $x['bleibt']);
        $o .= $zeile('Zusammen mit HZV', $x['summe'], true) . '</tbody></table>';
        if ($x['drin']) $o .= '<p>Mit Pauschalen und Zuschlägen bezahlt: ' . self::h(implode(', ', $x['drin'])) . '.</p>';
        if ($x['offen']) $o .= '<p><strong>Nicht gerechnet,</strong> weil der Betrag oder die Zuordnung offen ist: ' . self::h(implode(', ', $x['offen'])) . '.</p>';
        if ($x['fragen']) $o .= '<p><strong>Nicht gerechnet,</strong> weil eine Angabe der Praxis fehlt: ' . self::h(implode(', ', $x['fragen'])) . '.' . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?ansicht=fragen') . '">Beantworten</a>' : '') . '</p>';
        return $o . ($x['alt'] ? '<p>Die Regeln dieses Vertrags sind für das laufende Quartal noch nicht geprüft.</p>' : '');
    }

    /** Liste „HZV möglich“ mit dem Unterschied; null = Beträge oder Verträge fehlen. @param list<array<string,mixed>> $l @return ?list<array<string,mixed>> */
    public static function liste(\PraxisherzModul $k, array $l, bool $sortiert): ?array {
        if (!self::darf()) return null;
        $r = HzvVergleich::zu(); $namen = null;
        foreach ($l as $i => &$x) {
            $x['vergleich'] = '–'; $x['mehr'] = PHP_INT_MIN; if (!$sortiert && $i >= self::ZEIGEN) continue;      // mehr zeigt die Tabelle nicht
            $d = Patienten::eins($k, $x['kennung']); if ($d === null || $r->grund($d) !== '') continue;
            $namen ??= Personen::alle(); $e = $r->fuer($d, Personen::alter($namen[$x['nr']]['geburt'] ?? '')); $x['mehr'] = HzvVergleich::spanne($e)[0];
            $x['vergleich'] = '<strong class="aw-hv-mehr">' . self::spanne($e) . '</strong><small class="muted aw-hv-kv">KV ' . Zahl::euro($e['kv'], false) . ($e['laufend'] ? ', läuft noch' : (($n = count($e['quartale'])) < HzvVergleich::QUARTALE ? ', ' . $n . ' Quartal' . ($n === 1 ? '' : 'e') : '')) . '</small>';
        }
        unset($x); if ($sortiert) usort($l, static fn(array $a, array $b): int => [$b['mehr'], $a['nr']] <=> [$a['mehr'], $b['nr']]);
        return $l;
    }
    public static function hinweis(): string { return '<p class="hilfe-zeile muted"><span>Höchstens vier ganze Quartale, je nach Vertrag der Kasse. ' . self::SATZ . '</span>' . \PraxisherzModul::hilfe(self::HILFE . "\n\n„Nach Unterschied“ ordnet nach dem kleinsten Unterschied.") . '</p>'; }
}
