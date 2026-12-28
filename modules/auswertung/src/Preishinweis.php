<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Unter der Zeile mit dem Stand: welche Beträge noch fehlen (Warnung), welche Praxisherz ergänzt hat und wo seine geprüften Regeln etwas anderes sagen als T2med (beides zum Aufklappen). */
final class Preishinweis extends Ansicht {
    /** Was am Betrag einer Zeile steht, je Art aus Preisliste::werten */
    public const ART = ['ergaenzt' => 'ergänzt', 'eigen' => 'eigener Betrag', 'anders' => 'anders als T2med', 'enthalten' => 'in Pauschale enthalten'];
    /** So viele Ziffern nennt die Warnung je Vertrag */
    private const ZEIGE = 8;

    /** @param array<string,array<string,mixed>> $e Bereich → Einlesung. $nurWarnung = ohne die Listen „Ergänzt“ und „Anders als T2med“ */
    public static function karte(array $e, bool $nurWarnung = false): string {
        $g = new Gruppen(); $fehlt = $liste = $anders = []; $dazu = $goae = $ohne = $schaetzung = $summe = $n = $diff = 0;
        foreach ($e as $b => $x) foreach (Preisliste::zeilen($x) as $z) {
            $ort = $b === 'hzv' ? 'HZV ' . $g->vertrag((string)$z['vertrag']) : ($b === 'ebm' ? 'KV' : 'Privat');
            if ($b === 'goae') {
                if ($z['offen'] > 0) { $goae += $z['offen']; if (($w = Preisliste::goae((string)$z['ziffer'])) === null) $ohne += $z['offen']; else $schaetzung += $z['offen'] * $w; }
                continue;
            }
            if ($z['offen'] > 0) { if ($z['dazu']) $dazu += $z['offen']; else $fehlt[$ort][(string)$z['ziffer']] = ($fehlt[$ort][(string)$z['ziffer']] ?? 0) + $z['offen']; }
            if ($z['art'] === '') continue;
            $z += ['ort' => $ort, 'name' => $g->name($b, (string)$z['vertrag'], (string)$z['ziffer'], (string)$z['text'], 48)];
            if ($z['art'] === 'anders') { $anders[] = $z; $diff += $z['summe'] - $z['t2']; } else { $liste[] = $z; $summe += $z['summe'] - $z['t2']; if ($z['art'] !== 'enthalten') $n += (int)$z['anzahl']; }
        }
        $o = self::warnung($fehlt, $goae, $schaetzung, $ohne);
        if ($dazu > 0) $o .= '<p class="muted aw-preis">' . Zahl::tausend($dazu) . ' Leistungen ohne Betrag stehen nicht in der Summe, weil dafür eine Pauschale oder eine Obergrenze gilt. Gerechnet werden sie unter <a href="' . self::a('/zuschlaege') . '">Zuschläge</a>.</p>';
        if (!Zahl::$geld || $nurWarnung) return $o;
        if ($liste) $o .= self::falte($n > 0 ? 'Ergänzt: ' . Zahl::tausend($n) . ' Leistungen, ' . Zahl::euro($summe) : 'In Pauschalen enthalten: ' . count($liste) . (count($liste) === 1 ? ' Ziffer' : ' Ziffern'),
            'Diese Beträge fehlen in T2med. Praxisherz rechnet sie mit den veröffentlichten Preisen in die Summen ein.', $liste, false);
        if ($anders) $o .= self::falte('Anders als T2med: ' . count($anders) . (count($anders) === 1 ? ' Ziffer, ' : ' Ziffern, ') . ($diff > 0 ? '+' : '') . Zahl::euro($diff), 'Hier nennt T2med einen anderen Betrag als die geprüften Regeln. In den Summen zählt der Betrag von Praxisherz.', $anders, true);
        return $o;
    }

    /** Fehlt irgendwo ein Betrag, der in die Summe gehört? @param array<string,array<string,mixed>> $e */
    public static function offen(array $e): bool {
        foreach ($e as $b => $x) foreach (Preisliste::zeilen($x) as $z) if ($z['offen'] > 0 && ($b === 'goae' || !$z['dazu'])) return true;
        return false;
    }

    /** @param array<string,array<string,int>> $fehlt Ort → Ziffer → Leistungen */
    private static function warnung(array $fehlt, int $goae, int $schaetzung, int $ohne): string {
        if (!$fehlt && $goae === 0) return '';
        $l = '';
        if ($fehlt) {
            $teile = [];
            foreach ($fehlt as $ort => $z) { arsort($z); $teile[] = self::h($ort . ': ' . implode(', ', array_map('strval', array_slice(array_keys($z), 0, self::ZEIGE))) . (count($z) > self::ZEIGE ? ' und ' . (count($z) - self::ZEIGE) . ' weitere' : '')); }
            $l .= '<li><strong>Kein Preis bekannt</strong> bei ' . self::zahl(array_sum(array_map(array_sum(...), $fehlt))) . '. ' . implode('; ', $teile) . '.' . (self::$r['admin'] ? ' <a href="' . self::a('/einstellungen#preise') . '">Beträge eintragen</a>' : '') . '</li>';
        }
        if ($goae > 0) $l .= '<li><strong>Noch nicht berechnet</strong> bei ' . self::zahl($goae) . ' der GOÄ. T2med kennt den Betrag erst mit der Rechnung.' . (Zahl::$geld && $schaetzung > 0 ? ' Geschätzt etwa ' . Zahl::euro($schaetzung, false) . ' mit den üblichen Sätzen, nicht in den Summen.' . ($ohne > 0 ? ' Bei ' . self::zahl($ohne) . ' ist keine Schätzung möglich.' : '') : '') . '</li>';
        return '<div class="aw-laufend" role="note">' . self::ico('warnung') . '<div><strong>Beträge unvollständig.</strong> Die Summen sind zu niedrig, die Anzahl stimmt.<ul>' . $l . '</ul></div></div>';
    }
    private static function zahl(int $n): string { return Zahl::tausend($n) . ($n === 1 ? ' Leistung' : ' Leistungen'); }

    private static function falte(string $titel, string $satz, array $zeilen, bool $anders): string {
        usort($zeilen, static fn(array $a, array $b): int => abs($b['summe'] - $b['t2']) <=> abs($a['summe'] - $a['t2']));
        $o = '<details class="how aw-preis"><summary>' . self::h($titel) . '</summary><p class="muted">' . $satz . ' Ohne Gewähr.</p><div class="aw-rolle"><table class="aw-aerzte"><thead><tr><th>Ziffer</th><th class="z">Anzahl</th>' . ($anders ? '<th class="z">T2med</th>' : '') . '<th class="z">Praxisherz</th><th>Woher</th></tr></thead><tbody>';
        foreach ($zeilen as $z) {
            $r = $z['regel'];
            $woher = $r === null || $r['eigen'] ? 'Ihr eigener Betrag' : ($r['enthalten'] !== '' ? self::h($r['enthalten']) . ' ' : 'Je ' . Zahl::euro($r['wert']) . '. ') . ZuschlagAnsicht::quelle($r['quelle']) . ($r['stelle'] !== '' ? ', ' . self::h($r['stelle']) : '');
            $o .= '<tr><td><strong>' . self::h((string)$z['ziffer']) . '</strong> ' . self::h($z['name']) . ' <small class="muted">' . self::h($z['ort']) . '</small></td><td class="z">' . Zahl::tausend((int)$z['anzahl']) . '</td>' . ($anders ? '<td class="z muted">' . Zahl::euro($z['t2']) . '</td>' : '') . '<td class="z">' . Zahl::euro($z['summe']) . '</td><td><small>' . $woher . '</small></td></tr>';
        }
        return $o . '</tbody></table></div></details>';
    }

    // ---- Einstellungen
    public static function einstellung(): string {
        $g = new Gruppen(); $orte = ['ebm' => 'KV']; foreach (Angaben::vertraege() as $v) $orte["hzv|$v"] = 'HZV ' . $g->vertrag($v);
        $o = '<p class="muted">Für Ziffern, deren Preis weder T2med noch Praxisherz kennt, zum Beispiel Impfungen. Ihr Betrag gilt je Leistung ab dem gewählten Quartal, bis Sie einen neuen eintragen. Sobald T2med oder eine geprüfte Regel einen Betrag hat, geht dieser vor.</p>';
        $f = Preisliste::fehlend();
        if ($f) { $je = self::jeOrt($f, $orte); $o .= '<h3>Ohne Preis in Ihren Zahlen</h3><p>' . implode('; ', array_map(static fn(string $ort, string $t): string => '<strong>' . self::h($ort) . ':</strong> ' . $t, array_keys($je), $je)) . '</p>'; }
        $o .= self::form('preis', [], '<div class="form-zwei"><label>Gilt für<select name="ort">' . implode('', array_map(static fn(string $w, string $n): string => '<option value="' . self::h($w) . '">' . self::h($n) . '</option>', array_keys($orte), $orte)) . '</select></label><label>Ziffer<input name="ziffer" maxlength="8" required autocomplete="off" list="aw-ohne-preis"></label>'
            . '<label>Betrag je Leistung in Euro<input name="betrag" inputmode="decimal" maxlength="10" required autocomplete="off"></label><label>Gültig ab<select name="ab">' . implode('', array_map(static fn(string $q): string => '<option value="' . $q . '">' . Quartal::name($q) . '</option>', Quartal::wahl())) . '</select></label></div>'
            . '<datalist id="aw-ohne-preis">' . implode('', array_map(static fn(string $z): string => '<option value="' . self::h($z) . '">', array_values(array_unique(array_column($f, 'z'))))) . '</datalist><p><button class="primary">Speichern</button></p>');
        $l = '';
        foreach (Preisliste::eigene() as $s => $je) {
            [$b, $v, $z] = explode('|', (string)$s);
            foreach ($je as $ab => $w) $l .= '<li><div><span><strong>' . self::h($z) . '</strong> ' . self::h($b === 'ebm' ? 'KV' : 'HZV ' . $g->vertrag($v)) . '<small>' . self::h($w) . ' € ab ' . Quartal::name((string)$ab) . '</small></span>'
                . self::form('preis-weg', ['schluessel' => (string)$s, 'ab' => (string)$ab], '<button class="ib rot" title="Betrag löschen" aria-label="Betrag löschen: ' . self::h($z) . '" data-loeschen="Betrag löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</div></li>';
        }
        return $o . ($l !== '' ? '<h3>Eingetragen</h3><ul class="aw-bestand">' . $l . '</ul>' : '');
    }
    /** @return array<string,string> */
    private static function jeOrt(array $f, array $orte): array {
        $aus = []; foreach ($f as $x) $aus[$orte[$x['b'] === 'ebm' ? 'ebm' : 'hzv|' . $x['v']] ?? 'HZV ' . $x['v']][] = $x['z'];
        return array_map(static fn(array $l): string => self::h(implode(', ', $l)), $aus);
    }
}
