<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Reiter „Offene Fragen“ der Seite „Zuschläge“ (nur Admin): alles, was sich mit ja oder nein beantworten lässt und noch nie beantwortet wurde, untereinander mit einem Speichern-Knopf. */
final class FragenAnsicht extends Ansicht {
    public static function karte(\PraxisherzModul $k, Zuschlaege $z): string {
        $v = Angaben::vertraege(); $offen = Angaben::offen($v); $wer = Angaben::wer($v); $n = count($offen); $fertig = count(Angaben::fragen($v)) - $n;
        $einst = $fertig === 0 ? '' : '<p class="muted">' . ($fertig === 1 ? 'Eine Frage ist' : $fertig . ' Fragen sind') . ' schon beantwortet. Ändern unter <a href="' . self::a('/einstellungen#zuschlaege') . '">Einstellungen</a>.</p>';
        if ($n === 0) return '<section class="card aw-fragen"><h2>Offene Fragen</h2><p>Alle Fragen sind beantwortet.' . (Zahl::$geld && $z->grund() === '' && $z->fehlen() > 0 ? ' Andere Angaben fehlen noch: <a href="' . VerlaufAnsicht::reiter($z->quartal, 'umsatz', ['k' => 'umsatz'] + VerlaufAnsicht::zumBild()) . '#' . DazuAnsicht::OFFEN . '">Ansehen</a>' : '') . '</p>' . $einst . '</section>';
        // Betrag je Frage über alle Verträge, dazu der Vorschlag aus den eigenen Zahlen
        $um = []; if (Zahl::$geld) foreach ($z->luecken() as $g) foreach ($g['offen'] as $f) $um[$f['feld']] = ['betrag' => ($um[$f['feld']]['betrag'] ?? 0) + (int)$f['betrag'], 'hoechstens' => ($um[$f['feld']]['hoechstens'] ?? false) || $f['hoechstens']];
        $a = Angaben::dauerhaft(); $bloecke = ['KV und Praxis' => [], 'Für alle Verträge der HZV' => []];
        foreach ($offen as $f => $x) {
            $l = $wer[$f] ?? [];
            $bloecke[Angaben::ORT[$x[0]] === 'kv' ? 'KV und Praxis' : (count($l) === 1 ? reset($l) : 'Für alle Verträge der HZV')][$f] = $x;
        }
        $zeiten = Angaben::randzeiten((array)$k->verbindung('zeiten')); $o = '';
        foreach (array_filter($bloecke) as $name => $l) {
            $o .= '<fieldset class="aw-block"><legend>' . self::h((string)$name) . '</legend>';
            foreach ($l as $f => $x) $o .= self::frage((string)$f, $x, $wer[$f] ?? [], $um[$f] ?? null, implode(' ', array_filter([$z->tipp((string)$f), $f === 'randzeiten' && $zeiten ? 'In Ihren Öffnungszeiten steht: ' . implode(', ', $zeiten) . '.' : ''])), $a);
            $o .= '</fieldset>';
        }
        return '<section class="card aw-fragen"><h2>Offene Fragen</h2><p class="muted">' . ($n === 1 ? 'Eine Frage ist' : $n . ' Fragen sind') . ' noch offen. Bis dahin rechnet Praxisherz diese Posten nicht mit. Was Sie nicht wissen, lassen Sie einfach frei.' . ($um ? ' Beträge: ungefähr, für das ' . Quartal::name($z->quartal) . '.' : '') . '</p>'
            . self::form('fragen', ['q' => $z->quartal], $o . '<p><button class="primary">Speichern</button></p>') . $einst . '</section>';
    }

    /** @param array<string,string> $wer Verträge, die danach fragen @param array{betrag:int, hoechstens:bool}|null $um */
    private static function frage(string $f, array $x, array $wer, ?array $um, string $tipp, array $a): string {
        [, $art, $name, $hilfe, , $wahl] = $x; $id = 'f-' . ZuschlagAnsicht::id($f); $o = ''; $i = 0;
        $hier = Angaben::zentral($f); if ($hier && $art !== 'ja') $o = '<p id="' . $id . '">Setzen Sie die Haken dazu unter ' . QualifikationAnsicht::link() . '.</p>';
        elseif ($art === 'komma') $o = '<input id="' . $id . '" name="a[' . self::h($f) . ']" inputmode="decimal" maxlength="10" autocomplete="off" aria-labelledby="' . $id . '-t">';
        else foreach ($art === 'ja' ? ['1' => 'ja', '0' => 'nein'] : $wahl as $w => $t) $o .= '<label class="check"><input type="radio"' . ($i++ === 0 ? ' id="' . $id . '"' : '') . ' name="a[' . self::h($f) . ']" value="' . self::h((string)$w) . '"> ' . self::h((string)$t) . '</label>';
        $b = $um === null ? '' : DazuAnsicht::etwa($um);
        return '<div class="aw-feld aw-frage"' . ($art === 'komma' || ($hier && $art !== 'ja') ? '' : ' role="radiogroup" aria-labelledby="' . $id . '-t"') . '><p id="' . $id . '-t"><strong>' . self::h($name) . '</strong>' . ($hilfe !== '' ? ' ' . \PraxisherzModul::hilfe($hilfe) : '') . ($b !== '' ? ' <span class="aw-um">' . $b . '</span>' : '') . '</p>'
            . ($tipp !== '' ? '<p class="aw-tipp">' . self::h($tipp) . '</p>' : '') . '<div class="aw-wahl">' . $o . '</div>' . ($hier ? ($art === 'ja' ? (count($wer) > 1 && count($l = array_filter($wer, static fn(string $v): bool => !isset($a["$f.$v"]), ARRAY_FILTER_USE_KEY)) < count($wer) ? '<p class="muted">Noch offen bei ' . self::h(implode(', ', $l)) . '. Ihre Antwort gilt nur dafür.</p>' : '') . '<p class="muted">Die Antwort steht dann unter ' . QualifikationAnsicht::link() . '. Dort lassen sich Arzt und Datum ergänzen.</p>' : '') : self::jeVertrag($f, $x, $wer, $a)) . '</div>';
    }

    /** Abweichende Antwort für einzelne Verträge; '' = die Frage stellt nur einer. @param array<string,string> $wer @param array<string,mixed> $a dauerhafte Angaben */
    public static function jeVertrag(string $f, array $x, array $wer, array $a): string {
        if (count($wer) < 2 && !array_filter(array_keys($wer), static fn(string $v): bool => isset($a["$f.$v"]))) return '';
        $o = ''; $auf = false;
        foreach ($wer as $v => $kurz) {
            $w = $a["$f.$v"] ?? null; $w = is_bool($w) ? ($w ? '1' : '0') : (string)$w; $auf = $auf || $w !== ''; $id = 'f-' . ZuschlagAnsicht::id("$f.$v");
            if ($x[1] === 'komma') { $o .= '<label for="' . $id . '">' . self::h($kurz) . '<input id="' . $id . '" name="a[' . self::h("$f.$v") . ']" inputmode="decimal" maxlength="10" autocomplete="off" placeholder="wie oben" value="' . self::h(str_replace('.', ',', $w)) . '"></label>'; continue; }
            $o .= '<label for="' . $id . '">' . self::h($kurz) . '<select id="' . $id . '" name="a[' . self::h("$f.$v") . ']"><option value="">wie oben</option>';
            foreach ($x[1] === 'ja' ? ['1' => 'ja', '0' => 'nein'] : $x[5] as $n => $t) $o .= '<option value="' . self::h((string)$n) . '"' . ((string)$n === $w ? ' selected' : '') . '>' . self::h((string)$t) . '</option>';
            $o .= '</select></label>';
        }
        return '<details class="aw-mehr"' . ($auf ? ' open' : '') . '><summary>Gilt für ' . self::h(implode(', ', $wer)) . '. Bei einem Vertrag anders?</summary><div class="form-zwei drei">' . $o . '</div></details>';
    }
}
