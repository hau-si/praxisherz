<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Tabelle aller Ziffern mit Suche, Filtern und Sortierung (im Browser), Leistungen über alle Verträge zusammen, Verlauf einer Ziffer. */
final class ZiffernAnsicht extends Ansicht {
    public static function seite(array $in): string {
        if (($in['ansicht'] ?? '') === 'vergleich') return VergleichAnsicht::seite($in);
        if (($in['ansicht'] ?? '') === 'grenzen') return GrenzeAnsicht::seite($in);
        $bestand = Einlesen::bestand(); $q = self::quartal($bestand, $in['q'] ?? null);
        if ($q === null) return self::kopfzeile('/ziffern') . self::leer();
        $t = static fn(string $n): string => is_string($in[$n] ?? null) ? mb_substr($in[$n], 0, 80) : '';
        $aerzte = self::$r['aerzte'] ? Vergleich::kuerzel($q, 'arzt') : []; $nutzer = self::$r['aerzte'] && Einst::jeBenutzer() ? Vergleich::kuerzel($q, 'benutzer') : [];
        [$art, $wer] = in_array($t('arzt'), $aerzte, true) && $t('arzt') !== '' ? ['arzt', $t('arzt')] : (in_array($t('nutzer'), $nutzer, true) && $t('nutzer') !== '' ? ['benutzer', $t('nutzer')] : ['', '']);
        $g = new Gruppen(); $w = new Vergleich($q, $g, $art, $wer);
        $person = $art === '' ? [] : [$art === 'arzt' ? 'arzt' : 'nutzer' => $wer];
        $ansicht = $t('ansicht') === 'gruppen' ? 'gruppen' : '';
        $o = self::kopfzeile('/ziffern') . self::zeile($bestand, $w, '/ziffern', $person + ($ansicht !== '' ? ['ansicht' => $ansicht] : []));
        if ($t('z') !== '' && isset(Statistik::BEREICHE[$t('b')])) $o .= self::verlauf($t('b'), $t('v'), $t('z'), $t('a'), $w, $person);
        $o .= VergleichAnsicht::reiter($ansicht, $q, $person) . '<section class="card aw-ziffern">';
        if (count($aerzte) > 1 || $nutzer) {
            $chip = static fn(string $name, array $p): string => '<a class="vg-chip' . ($p === $person ? ' on' : '') . '" href="' . self::a('/ziffern?' . http_build_query(['q' => $q] + $p + ($ansicht !== '' ? ['ansicht' => $ansicht] : []))) . '"' . ($p === $person ? ' aria-current="true"' : '') . '>' . self::h($name) . '</a>';
            $o .= '<nav class="vg-chips aw-wer" aria-label="Arzt">' . $chip('Alle Ärzte', []) . (count($aerzte) > 1 ? implode('', array_map(static fn(string $x): string => $chip(Einst::name($x), ['arzt' => $x]), $aerzte)) : '') . '</nav>';
            if ($nutzer) $o .= '<details class="aw-aelter"' . ($art === 'benutzer' ? ' open' : '') . '><summary class="vg-chip">Je Benutzer</summary><nav class="vg-chips" aria-label="Benutzer">' . implode('', array_map(static fn(string $x): string => $chip(Einst::name($x), ['nutzer' => $x]), $nutzer)) . '</nav></details>';
        }
        if ($art !== '') $o .= '<p class="muted">Nur Zahlen von ' . self::h(Einst::name($wer)) . '. Beträge stehen je Person nicht in der Datei.</p>';
        return $o . ($ansicht === 'gruppen' ? self::gruppen($w, $person) : self::tabelle($w, $t('gruppe'), $person)) . '</section>';
    }

    /** Steht an jedem Betrag, der nicht so aus T2med kommt */
    private static function preis(array $z): string { return ($t = Preishinweis::ART[$z['art']] ?? '') === '' ? '' : '<small class="muted">' . $t . '</small>'; }
    private static function vorname(Vergleich $w): string { $v = $w->vorquartale(); return count($v) === 1 ? Quartal::kurz($v[0]) : 'Vergleich'; }

    private static function tabelle(Vergleich $w, string $gruppe, array $person): string {
        if (!$w->zeilen) return '<p class="muted">Hier gibt es keine Einträge.</p>';
        $g = $w->gruppen; $mit = $w->hatVergleich(); $geld = $person === [] && Zahl::$geld;
        $max = max(array_map(static fn(array $z): int => max($z['jetzt'], (int)$z['vor']), $w->zeilen));
        $orte = []; $gr = [];
        foreach ($w->zeilen as $z) { $orte[$z['b'] === 'hzv' ? 'v:' . $z['v'] : ($z['b'] === 'goae' ? 'a:' . $z['a'] : '')] = self::ort($z, $g); $gr[$z['gruppe']] = $g->gruppenname($z['gruppe']); }
        unset($orte['']); asort($orte);
        $o = '<div class="aw-filter" data-aw-filter hidden><input type="search" placeholder="Ziffer suchen" aria-label="Ziffer oder Leistung suchen" data-aw-suche><div class="vg-chips" role="group" aria-label="Bereich">';
        foreach ($w->bereiche as $b => $_) $o .= '<button type="button" class="vg-chip" data-aw-bereich="' . $b . '" aria-pressed="false">' . Statistik::BEREICHE[$b] . '</button>';
        if ($mit) $o .= '<button type="button" class="vg-chip" data-aw-stark aria-pressed="false">nur starke Änderungen</button>';
        $o .= '</div>';
        if (count($orte) > 1) { $o .= '<select data-aw-ort aria-label="Vertrag oder Abrechnungsart"><option value="">Alle Verträge und Arten</option>'; foreach ($orte as $s => $name) $o .= '<option value="' . self::h((string)$s) . '">' . self::h($name) . '</option>'; $o .= '</select>'; }
        if (count($gr) > 1) {
            $o .= '<select data-aw-gruppe aria-label="Leistung"><option value="">Alle Leistungen</option>';
            foreach (array_intersect_key(array_map(static fn(array $x): string => $x['name'], $g->gruppen) + [Gruppen::SONSTIGE => 'Sonstige'], $gr) as $id => $name) $o .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === $gruppe ? ' selected' : '') . '>' . self::h($name) . '</option>';
            $o .= '</select>';
        }
        $o .= '</div>' . ($mit && count($w->vorquartale()) === 1 ? self::legende($w->quartal, $w->vorquartale()[0]) : '') . '<div class="aw-rolle"><table class="aw-tab" data-aw-tab><thead><tr>';
        foreach ([['Ziffer', 'z', ''], ['Leistung', 't', ''], ['Anzahl', 'n', 'z'], ...($mit ? [[self::vorname($w), 'v', 'z'], ['', '', 'aw-b'], ['Änderung', 'p', 'z'], ['', '', 'aw-m']] : [['', '', 'aw-b']]), ...($geld ? [['Summe', 's', 'z']] : [])] as [$name, $s, $kl]) $o .= '<th' . ($kl !== '' ? ' class="' . $kl . '"' : '') . ($s !== '' ? ' data-aw-sort="' . $s . '"' : '') . '>' . $name . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($w->zeilen as $z) {
            $r = $z['vor'] === null || $z['vor'] === 0 || $z['laufend'] ? '' : (string)round($z['jetzt'] / $z['vor'] - 1, 4);
            $suche = $z['z'] . ' ' . ($z['b'] === 'hzv' ? Gruppen::schluessel('hzv', $z['z']) . ' ' . str_pad(Gruppen::schluessel('hzv', $z['z']), 5, '0', STR_PAD_LEFT) . ' ' : '') . $z['text'] . ' ' . $g->name($z['b'], $z['v'], $z['z'], $z['text']) . ' ' . $g->gruppenname($z['gruppe']);
            $o .= '<tr data-b="' . $z['b'] . '" data-ort="' . self::h($z['b'] === 'hzv' ? 'v:' . $z['v'] : ($z['b'] === 'goae' ? 'a:' . $z['a'] : '')) . '" data-g="' . self::h($z['gruppe']) . '" data-suche="' . self::h($suche) . '"' . ($z['stark'] !== '' ? ' data-stark' : '')
                . ' data-n="' . $z['jetzt'] . '" data-v="' . (int)$z['vor'] . '" data-p="' . $r . ($geld ? '" data-s="' . intdiv($z['summe'], 1000) : '') . '" data-z="' . self::h($z['z']) . '" data-t="' . self::h($g->name($z['b'], $z['v'], $z['z'], $z['text'])) . '">'
                . '<td class="aw-zi"><a href="' . self::a(self::ziffer($z, $w->quartal, $person)) . '">' . self::h($z['z']) . '</a></td><td class="aw-le" title="' . self::h($z['text']) . '">' . self::h($g->name($z['b'], $z['v'], $z['z'], $z['text'], 90)) . '<small>' . self::h(self::ort($z, $g)) . '</small></td><td class="z"><strong>' . Zahl::tausend($z['jetzt']) . '</strong></td>'
                . ($mit ? '<td class="z muted">' . ($z['vor'] === null ? '–' : Zahl::tausend($z['vor'])) . '</td>' : '') . '<td class="aw-b">' . Balken::paar($z['jetzt'], $z['vor'], $max) . '</td>'
                . ($mit ? '<td class="z aw-pr">' . Vergleich::aenderung($z) . '</td><td class="aw-m">' . self::marke($z['stark']) . '</td>' : '') . ($geld ? '<td class="z aw-eu">' . Zahl::euro($z['summe']) . self::preis($z) . '</td>' : '') . '</tr>';
        }
        return $o . '</tbody></table></div><p class="muted" data-aw-zahl role="status"></p>' . ($geld ? '<p class="hilfe-zeile muted"><span>Summe laut Statistik, nicht der Auszahlungsbetrag.</span>' . \PraxisherzModul::hilfe(self::GELD) . '</p>' : '')
            . (isset($w->bereiche['hzv']) && Regelwerk::mitHzv() ? '<p class="hilfe-zeile muted"><span>Arztkontakte' . $g->kontakte() . ' sind keine Patientenzahl.</span>' . \PraxisherzModul::hilfe(self::kontakteHilfe($g)) . '</p>' : '');
    }

    /** Dieselbe Leistung über EBM und alle HZV-Verträge zusammen */
    private static function gruppen(Vergleich $w, array $person): string {
        $g = $w->gruppen; $je = []; $eines = count($w->vorquartale()) === 1;
        foreach ($w->zeilen as $z) {
            $x = $je[$z['gruppe']] ?? ['jetzt' => 0, 'vor' => $eines ? 0 : null, 'voll' => true, 'teile' => []];
            $x['jetzt'] += $z['jetzt'];
            if ($z['laufend']) $x['voll'] = false;
            // Fehlt ein Teil im früheren Quartal (z. B. HZV nicht eingelesen), stünde Ganzes neben Halbem: dann keine Vergleichszahl
            $x['vor'] = $z['vor'] === null || $x['vor'] === null ? null : $x['vor'] + $z['vor'];
            $o = $z['b'] === 'goae' ? 'Privat' : self::ort($z, $g); $x['teile'][$o] = ($x['teile'][$o] ?? 0) + $z['jetzt'];
            $je[$z['gruppe']] = $x;
        }
        if (!$je) return '<p class="muted">Hier gibt es keine Einträge.</p>';
        if (count($je) === 1 && isset($je[Gruppen::SONSTIGE])) return '<p class="muted">Für diese Ansicht braucht es Ziffergruppen.' . (self::$r['admin'] ? ' Bitte unter <a href="' . self::a('/einstellungen#gruppen') . '">Einstellungen → Ziffergruppen</a> anlegen.' : ' Der Admin legt sie in den Einstellungen an.') . '</p>';
        $mit = $w->hatVergleich(); $max = max(array_map(static fn(array $x): int => max($x['jetzt'], (int)$x['vor']), $je));
        $o = '<p class="hilfe-zeile muted"><span>Einträge aus EBM, HZV und Privat zusammen.</span>' . \PraxisherzModul::hilfe('Zusammengezählt wird, wie oft die Ziffern einer Leistung eingetragen sind. Verträge nutzen verschiedene Ziffern für dasselbe, manche Leistungen haben mehrere Ziffern. Welche Ziffer wohin gehört, steht in den Einstellungen unter „Ziffergruppen“.') . '</p>'
            . '<div class="aw-rolle"><table class="aw-tab"><thead><tr><th>Leistung</th><th></th><th class="z">Einträge</th>' . ($mit ? '<th class="z">' . self::vorname($w) . '</th>' : '') . '<th class="aw-b"></th>' . ($mit ? '<th class="z">Änderung</th>' : '') . '</tr></thead><tbody>';
        foreach (array_merge(array_map('strval', array_keys($g->gruppen)), [Gruppen::SONSTIGE]) as $id) {
            if (!isset($je[$id])) continue;
            $x = $je[$id]; arsort($x['teile']);
            $o .= '<tr><td class="aw-zi"><a href="' . self::a('/ziffern?' . http_build_query(['q' => $w->quartal, 'gruppe' => $id] + $person)) . '">' . self::h($g->gruppenname($id)) . '</a></td><td class="aw-le aw-teile">' . implode(' · ', array_map(static fn(string $n, int $z): string => self::h($n) . ' ' . Zahl::tausend($z), array_map('strval', array_keys($x['teile'])), $x['teile'])) . '</td><td class="z"><strong>' . Zahl::tausend($x['jetzt']) . '</strong></td>'
                . ($mit ? '<td class="z muted">' . ($x['vor'] === null ? '–' : Zahl::tausend($x['vor'])) . '</td>' : '') . '<td class="aw-b">' . Balken::paar($x['jetzt'], $x['vor'], $max) . '</td>' . ($mit ? '<td class="z aw-pr">' . ($x['voll'] && (int)$x['vor'] > 0 ? Zahl::prozent($x['jetzt'] / $x['vor'] - 1) : '') . '</td>' : '') . '</tr>';
        }
        return $o . '</tbody></table></div>';
    }

    private static function verlauf(string $b, string $v, string $z, string $a, Vergleich $w, array $person): string {
        $x = $w->finde($b, $v, $z, $a); $liste = Vergleich::verlauf($b, $v, $z, $a);
        if (!$liste || !array_filter($liste, static fn(array $l): bool => $l['anzahl'] > 0)) return '';
        $g = $w->gruppen; $text = $x['text'] ?? (string)(Speicher::zeile('SELECT z.text FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.bereich = ? AND z.vertrag = ? AND z.ziffer = ? AND z.abr = ? ORDER BY e.quartal DESC LIMIT 1', [$b, $v, $z, $a])['text'] ?? '');
        $max = max(array_column($liste, 'anzahl')); $ort = self::ort(['b' => $b, 'v' => $v, 'a' => $a], $g);
        $o = '<section class="card aw-verlauf" id="verlauf"><div class="kartenkopf"><h2>' . self::h($g->name($b, $v, $z, $text)) . ' (' . self::h($z) . ')</h2><a class="ib" href="' . self::a('/ziffern?' . http_build_query(['q' => $w->quartal] + $person)) . '" title="Schließen" aria-label="Verlauf schließen">' . self::ico('schliessen') . '</a></div>'
            . '<p class="muted">' . self::h($ort . ($text !== '' ? ' · ' . $text : '')) . ($person ? ' · alle Ärzte zusammen' : '') . '</p><table class="aw-aerzte aw-reihe"><thead><tr><th>Quartal</th><th class="z">Anzahl</th><th class="aw-b"></th>' . (Zahl::$geld ? '<th class="z">Summe laut Statistik</th>' : '') . '</tr></thead><tbody>';
        foreach ($liste as $l) $o .= '<tr' . ($l['quartal'] === $w->quartal ? ' class="an"' : '') . '><td>' . Quartal::kurz($l['quartal']) . ($l['voll'] ? '' : ' <small class="muted">Stand ' . Quartal::tag($l['stand'], false) . '</small>') . '</td><td class="z"><strong>' . Zahl::tausend($l['anzahl']) . '</strong></td><td class="aw-b">' . Balken::einer($l['anzahl'], $max, $l['voll']) . '</td>' . (Zahl::$geld ? '<td class="z">' . Zahl::euro($l['summe']) . self::preis($l) . '</td>' : '') . '</tr>';
        return $o . '</tbody></table>' . ZifferAusAnsicht::schalter($b, $v, $z, ['q' => $w->quartal, 'b' => $b, 'v' => $v, 'z' => $z, 'a' => $a] + $person) . '</section>';
    }
}
