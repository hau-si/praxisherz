<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Listen → Chroniker: fünf Gruppen als Schalter, je Zeile Geprüft, Ausblenden, Aufgabe und Akte, dazu Drucken und CSV. Woher eine Zeile kommt, sagt die Regel; hier wird nichts neu entschieden. */
final class ChronikerListe extends PatientenAnsicht {
    /** Gruppe → [Name, Satz für einen Patienten, Satz für mehrere] */
    public const GRUPPEN = ['kontakt' => ['Noch ein Kontakt nötig', 'Bei einem Patienten fehlt noch ein Kontakt', 'Bei %s Patienten fehlt noch ein Kontakt'], 'weg' => ['Nicht da', 'Ein Patient war sonst regelmäßig hier, in diesem Quartal noch nicht', '%s Patienten waren sonst regelmäßig hier, in diesem Quartal noch nicht'],
        'fehlt' => ['Ziffer fehlt', 'Bei einem Patienten steht die Chronikerziffer noch nicht', 'Bei %s Patienten steht die Chronikerziffer noch nicht'], 'pruefen' => ['Bitte prüfen', 'Bei einem Patienten passt etwas zur Chronikerziffer nicht', 'Bei %s Patienten passt etwas zur Chronikerziffer nicht'],
        'mittel' => ['Nur ein Dauermittel?', 'Bei einem Patienten käme statt der 03000 die 03100 infrage', 'Bei %s Patienten käme statt der 03000 die 03100 infrage']];
    /** Eigene Liste für HZV-Verträge, deren Chronikerpauschale mehrere Kontakte im Quartal braucht (Paket: „liste_kontakte“) */
    public const MEHR = ['offen' => ['Kontakt fehlt noch', 'Ein Patient war in diesem Quartal schon da, es fehlt noch ein Kontakt', '%s Patienten waren in diesem Quartal schon da, es fehlt noch ein Kontakt'],
        'keiner' => ['Noch gar nicht da', 'Ein Patient war in diesem Quartal noch gar nicht da', '%s Patienten waren in diesem Quartal noch gar nicht da'],
        'eintragen' => ['Genug Kontakte, Ziffer fehlt', 'Bei einem Patienten sind es genug Kontakte, die Chronikerziffer steht noch nicht', 'Bei %s Patienten sind es genug Kontakte, die Chronikerziffer steht noch nicht']];
    /** Fragen zur 03100 bei nur einer Dauerkrankheit: nur hier, nie als Zahl an anderer Stelle */
    private const MITTEL = ['ebm-versorgung-pruefen', 'ebm-versorgung-wieder'];
    private const ZEIGEN = 300;

    /**
     * Je Gruppe, zuletzt Dagewesene zuerst, mit $alt umgekehrt (wer am längsten nicht da war). „Nicht da“ enthält auch, bei wem ein Kontakt für drei von vier Quartalen genügt.
     * @return array<string, list<array{kennung:string, nr:string, zuletzt:string, h:array<string,mixed>, raus:bool}>> raus = nicht mehr bei der Praxis und die Frage deshalb ausgelassen
     */
    public static function gruppen(\PraxisherzModul $k, string $q, bool $alt = false): array {
        $aus = array_fill_keys(array_keys(self::GRUPPEN), []);
        foreach (Patienten::treffer($k, $q) as $n => $x) {
            $da = [];
            foreach ($x['alle'] as $h) if (str_contains($h['kennung'], 'chroniker') || in_array($h['kennung'], self::MITTEL, true)) {
                $g = in_array($h['kennung'], self::MITTEL, true) ? ['mittel'] : ($h['kennung'] === 'chroniker-nicht-da' ? ['weg'] : (str_starts_with($h['kennung'], 'chroniker-kontakt-') ? (in_array($h['kennung'], ['chroniker-kontakt-drei', 'chroniker-kontakt-h'], true) ? ['kontakt', 'weg'] : ['kontakt']) : (in_array($h['gruppe'], ['nachtrag', 'potenzial'], true) ? ['fehlt'] : ['pruefen'])));
                foreach ($g as $y) if (!isset($da[$y])) { $da[$y] = true; $aus[$y][] = ['kennung' => (string)$n, 'nr' => $x['nr'], 'zuletzt' => $x['tag'], 'h' => $h, 'raus' => Auslassen::frage($x['nr'], $h)]; }
            }
        }
        return self::sortiert($aus, $alt);
    }
    /** Wie gruppen(), für die Liste „zwei Kontakte“: nur sicher Eingeschriebene der Verträge mit dieser Regel. Wer die Ziffer schon hat, zählt als fertig. @return array{0:array<string,list<array<string,mixed>>>, 1:int} Gruppen, Zahl der Fertigen */
    public static function mehr(\PraxisherzModul $k, string $q, bool $alt = false): array {
        $aus = array_fill_keys(array_keys(self::MEHR), []); $regeln = Regelwerk::mehrKontakte($q); $alle = Patienten::treffer($k, $q); $fertig = 0;
        $fehlt = array_merge(...array_column($regeln, 'fehlt')); $nach = array_merge(...array_column($regeln, 'nachtragen'));
        foreach (Patienten::jeder($k) as $n => $p) {
            $v = array_filter($p['hzv'] ?? [], static fn(array $x): bool => isset($regeln[$x[0]]) && $x[1] !== 'vertretung' && $x[2] <= $q); if (!$v) continue;
            foreach ($p['faelle'] as $f) if ($f['q'] === $q && isset($regeln[$f['v'] ?? ''])) foreach ($f['l'] as $e) if (in_array((string)$regeln[$f['v']]['ziffer'], array_map('strval', $e[2]), true)) { $fertig++; continue 3; }
            $x = $alle[$n] ?? null; if ($x === null) continue;
            foreach ($x['alle'] as $h) if (($g = in_array($h['kennung'], $fehlt, true) ? 'offen' : (in_array($h['kennung'], $nach, true) ? 'eintragen' : ($h['kennung'] === 'chroniker-nicht-da' ? 'keiner' : ''))) !== '') { $aus[$g][] = ['kennung' => (string)$n, 'nr' => $x['nr'], 'zuletzt' => $x['tag'], 'h' => $h, 'raus' => Auslassen::frage($x['nr'], $h)]; break; }
        }
        return [self::sortiert($aus, $alt), $fertig];
    }
    /** @param array<string,list<array<string,mixed>>> $aus @return array<string,list<array<string,mixed>>> */
    private static function sortiert(array $aus, bool $alt): array {
        foreach ($aus as &$l) usort($l, static fn(array $a, array $b): int => ($alt ? $a['zuletzt'] <=> $b['zuletzt'] : $b['zuletzt'] <=> $a['zuletzt']) ?: $a['nr'] <=> $b['nr']);
        return $aus;
    }
    /** Gruppen, wie die Seite und die Tabelle sie zeigen. @return array{0:array<string,list<array<string,mixed>>>, 1:array<string,int>} Gruppen, je Gruppe Zahl der Ausgelassenen */
    private static function gezeigt(\PraxisherzModul $k, string $q, array $in): array {
        $alle = self::eigene($in) ? self::mehr($k, $q, ($in['sort'] ?? '') === 'alt')[0] : self::gruppen($k, $q, ($in['sort'] ?? '') === 'alt'); $ot = Ziffernsuche::ohneTermin($in); $weg = []; $t = $ot ? Patienten::termine($k) : [];
        foreach ($alle as $g => $l) {
            $weg[$g] = count(array_filter($l, static fn(array $x): bool => $x['raus']));
            $alle[$g] = array_values(array_filter($l, static fn(array $x): bool => (!$x['raus'] || Auslassen::$auch) && (!$ot || Termine::tag(['nr' => $x['nr'], 'naechster_termin' => $t[$x['kennung']] ?? '']) === '')));
        }
        return [$alle, $weg];
    }
    /** Was die Verträge verlangen, wo es vom Üblichen abweicht */
    private static function hzv(): string { $t = Regelwerk::texte('hinweis_chroniker'); return $t ? "\n\n" . implode(' ', array_map(static fn(string $n, string $x): string => "$n in der HZV: $x.", array_keys($t), $t)) . ' Andere HZV-Verträge: ein Kontakt.' : ''; }
    /** Ist es die Liste „zwei Kontakte“? Sonst die allgemeine Chronikerliste. */
    private static function eigene(array $in): bool { return ($in['l'] ?? '') === 'kontakte' && isset(Ziffernsuche::alleListen()['kontakte']); }
    private static function wahl(array $in, array $l): string { return isset($l[$in['g'] ?? '']) ? $in['g'] : (string)(array_key_first(array_filter($l)) ?? array_key_first($l)); }
    /** Was der Vertrag verlangt und bezahlt, dazu, wie viele schon fertig sind */
    private static function stand(\PraxisherzModul $k, string $q): string {
        $o = ''; foreach (Regelwerk::mehrKontakte($q) as $x) { $r = Regelwerk::chroniker()[$x['kurz']] ?? null; $o .= '<li><strong>' . self::h($x['kurz'] . ', Ziffer ' . $x['ziffer']) . (Zahl::$geld && (is_int($x['preis']) || is_float($x['preis'])) ? ': ' . Zahl::euro((int)round($x['preis'] * Zahl::EURO)) . ' je Quartal' : '') . '</strong>' . ($r ? '<br>' . self::h($r['kontakte'] . ' ' . $r['diagnose']) : '') . '</li>'; }
        $n = self::mehr($k, $q)[1]; return '<ul class="aw-mehr">' . $o . '</ul><p><span class="tag ok">' . Zahl::tausend($n) . ' fertig</span> ' . ($n === 1 ? 'Bei einem Patienten' : 'Bei so vielen Patienten') . ' steht die Ziffer in diesem Quartal schon.</p>';
    }

    public static function zeigen(\PraxisherzModul $k, string $q, array $in): string {
        [$l, $weg] = self::gezeigt($k, $q, $in); $g = self::wahl($in, $l); $n = count($l[$g]); $alt = ($in['sort'] ?? '') === 'alt'; $ot = Ziffernsuche::ohneTermin($in); $tm = Termine::t2med();
        $mehr = self::eigene($in); $namen = $mehr ? self::MEHR : self::GRUPPEN; $feld = ['q' => $q, 'l' => $mehr ? 'kontakte' : 'chroniker', 'g' => $g, 'sort' => $alt ? 'alt' : '', 'ot' => $ot ? '1' : '', 'aus' => Auslassen::$auch ? '1' : ''];
        $u = static fn(array $x, string $wo = '/patienten/listen'): string => self::a($wo . '?' . http_build_query(array_filter(array_map(static fn(mixed $y): string => $y === true ? '1' : (string)$y, $x + $feld))));
        $o = ($mehr ? self::stand($k, $q) : '') . '<nav class="vg-chips aw-schalter" aria-label="Gruppe">';
        foreach ($namen as $id => [$t]) $o .= '<a class="vg-chip' . ($id === $g ? ' on' : '') . '" href="' . $u(['g' => $id]) . '"' . ($id === $g ? ' aria-current="true"' : '') . '>' . $t . ' (' . Zahl::tausend(count($l[$id])) . ')</a>';
        $o .= '</nav><div class="kartenkopf"><h2>' . $namen[$g][0] . '</h2>' . \PraxisherzModul::hilfe(Chronikerregeln::satz() . " Anrufe zählen nur als Kontakt im Quartal." . self::hzv() . ($tm ? '' : "\n\nOb ein Termin eingetragen ist, weiß Praxisherz hier nicht.")) . '</div>'
            . '<nav class="vg-chips aw-kein-druck" aria-label="Auswahl"><a class="vg-chip' . ($alt ? ' on' : '') . '" href="' . $u(['sort' => $alt ? '' : 'alt']) . '">Am längsten nicht da zuerst</a>' . Ziffernsuche::ohneTerminChip($ot, $u, []) . '</nav>' . Auslassen::satz($weg[$g], $u(['aus' => !Auslassen::$auch]));
        $o .= Chronikerregeln::karte();
        if ($g === 'mittel') $o .= '<p class="muted">Praxisherz sieht keine Medikamente und nicht jede Krankheit. Bitte in der Akte nachsehen: Gibt es nur diese eine Dauerkrankheit und dafür nur ein Dauermittel?</p>';
        if ($n === 0) return $o . \PraxisherzModul::leer('haken', 'Niemand in dieser Gruppe.');
        $o .= '<p>' . ($n === 1 ? $namen[$g][1] : sprintf($namen[$g][2], Zahl::tausend($n))) . '. ' . (in_array($g, ['kontakt', 'weg', 'offen', 'keiner'], true) ? 'Bitte nur bei medizinischem Anlass einladen.' : self::FEST) . '</p>'
            . '<p class="aw-raus"><button type="button" class="secondary mit-icon" data-print>' . self::ico('drucken') . 'Drucken</button> <a class="button secondary mit-icon" href="' . $u([], '/patienten/chroniker.csv') . '" download>' . self::ico('export') . 'Als Tabelle (CSV)</a></p>';
        $v = array_slice($l[$g], 0, self::ZEIGEN); $wer = Personen::namen(array_column($v, 'nr')); $qs = array_map(static fn(int $i): string => Quartal::minus($q, $i), range(3, 0));
        $abgabe = Ziffernsuche::uebergabe($k, $v, array_filter($feld)); $haken = $abgabe !== '';
        $o .= ($n > self::ZEIGEN ? '<p class="muted aw-treffer">Die ersten ' . self::ZEIGEN . '. Alle stehen in der CSV-Datei.</p>' : '') . '<div class="aw-rolle"><table class="aw-tab aw-leute aw-chronik"><thead><tr>' . ($haken ? '<th class="aw-wahlfeld aw-kein-druck"><input type="checkbox" data-aw-alle aria-label="Alle anhaken"></th>' : '') . '<th>Patient</th><th>geb.</th><th aria-sort="' . ($alt ? 'ascending' : 'descending') . '">Zuletzt hier</th>' . ($tm ? '<th>Nächster Termin</th>' : '') . '<th>Kontakt je Quartal</th><th class="aw-kein-druck"><span class="sr-only">Schritte</span></th></tr></thead><tbody>';
        foreach ($v as $x) {
            $p = $wer[$x['nr']] ?? null; $name = Personen::name($p, $x['kennung']); $id = 'aw-c-' . $x['kennung']; $da = self::kontakte($daten = Patienten::eins($k, $x['kennung']) ?? ['nr' => $x['nr'], 'faelle' => []]); $felder = array_filter($feld) + ['p' => $x['kennung'], 'regel' => $x['h']['kennung']];
            $akte = self::akte($p, $x['nr'], $name);
            $o .= '<tr>' . ($haken ? '<td class="aw-wahlfeld aw-kein-druck">' . (Auslassen::grund($x['nr']) !== '' ? '' : '<input type="checkbox" form="aw-uebergabe" name="p[]" value="' . $x['kennung'] . '" aria-label="' . self::h($name) . ' anhaken">') . '</td>' : '') . '<td><a href="' . $u(['b' => 'quartal', 'p' => $x['kennung']], '/patienten') . '#aw-patient"><strong>' . self::h($name) . '</strong></a>' . Auslassen::marke($x['nr']) . ' <small class="muted">Nr. ' . self::h($x['nr']) . '</small><span class="aw-satz">' . self::h($x['h']['frage']) . '</span></td><td data-t="geb.">' . (($p['geburt'] ?? '') !== '' ? Quartal::tag($p['geburt']) : '–') . '</td><td data-t="Zuletzt">' . ($x['zuletzt'] === '' ? '–' : Quartal::tag($x['zuletzt'])) . '</td>' . ($tm ? '<td data-t="Termin">' . (($m = Termine::tag($daten)) === '' ? '–' : Quartal::tag($m)) . '</td>' : '') . '<td class="aw-kq">';
            foreach ($qs as $y) $o .= '<span' . (isset($da[$y]) ? ' class="ja"' : '') . ' title="' . Quartal::name($y) . (isset($da[$y]) ? ': war da' : ': kein Kontakt') . '">' . Quartal::kurz($y) . '<span class="sr-only">' . (isset($da[$y]) ? ' war da' : ' kein Kontakt') . '</span></span>';
            $o .= '</td><td class="aw-kein-druck"><div class="aw-tun">' . self::erledigen($x['h'], $felder) . self::aufgabeKnopf($k, $id) . $akte . '</div></td></tr>'
                . (($f = self::aufgabe($k, $id, $x['kennung'])) !== '' ? '<tr class="aw-afz aw-kein-druck"><td colspan="' . (5 + ($haken ? 1 : 0) + ($tm ? 1 : 0)) . '">' . $f . '</td></tr>' : '');
        }
        return $o . '</tbody></table></div>' . ($tm ? '<p class="muted aw-stand">' . Termine::satz() . '</p>' : '') . ($haken ? '<div class="aw-kein-druck">' . $abgabe . '</div>' : '');
    }
    /** Quartale mit einem Kontakt: Jeder Fall hat mindestens einen Eintrag mit Ziffern. @return array<string,true> */
    private static function kontakte(array $p): array { $aus = []; foreach ($p['faelle'] as $f) $aus[$f['q']] = true; return $aus; }

    /** Die gezeigte Gruppe als Tabelle für Excel. Der Dateiname nennt keinen Patienten. @return array{0:string, 1:string} Inhalt, Name */
    public static function csv(\PraxisherzModul $k, array $in): array {
        $q = self::quartalJetzt($k, $in['q'] ?? null); [$l] = self::gezeigt($k, $q, $in); $g = self::wahl($in, $l); $tm = Termine::t2med(); $t = $tm ? Patienten::termine($k) : []; $namen = Personen::namen(array_column($l[$g], 'nr'));
        // Excel liest ein führendes = + - @ als Formel
        $feld = static fn(string $t): string => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $t) === 1 ? "'" . $t : $t) . '"'; $z = [['Nachname', 'Vorname', 'Nummer', 'Geburtsdatum', 'Zuletzt hier', ...($tm ? ['Nächster Termin'] : []), 'Hinweis']];
        foreach ($l[$g] as $x) { $p = $namen[$x['nr']] ?? null; $z[] = [$p['nachname'] ?? '', $p['vorname'] ?? '', $x['nr'], ($p['geburt'] ?? '') !== '' ? Quartal::tag($p['geburt']) : '', $x['zuletzt'] === '' ? '' : Quartal::tag($x['zuletzt']), ...($tm ? [($m = Termine::tag(['nr' => $x['nr'], 'naechster_termin' => $t[$x['kennung']] ?? ''])) === '' ? '' : Quartal::tag($m)] : []), $x['h']['frage']]; }
        $z[] = [self::HAFTUNG];
        return ["\u{FEFF}" . implode("\r\n", array_map(static fn(array $r): string => implode(';', array_map($feld, $r)), $z)) . "\r\n", 'chroniker-' . (self::eigene($in) ? 'kontakte-' : '') . $g . '-' . $q . '.csv'];
    }
}
