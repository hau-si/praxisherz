<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Monatsnachweis eines Kühlschranks als Druckansicht (HTML) und als PDF – beide aus denselben Zeilen, damit nie zwei Fassungen entstehen. */
final class KuehlNachweis {
    /** @return array{titel:string,praxis:string,angaben:list<array{0:string,1:string}>,tage:list<array>,abschnitte:list<array{0:string,1:list<array>,2:string}>,hinweise:list<string>,fuss:string} */
    public static function inhalt(array $n, array $praxis): array {
        $k = $n['kuehlschrank'];
        $spanne = static fn(array $b): string => Kuehl::rund($b['min']) . ' bis ' . Kuehl::rund($b['max']) . ' °C';
        $soll = $spanne($n['bereiche'][0]['b']);
        foreach (array_slice($n['bereiche'], 1) as $b) $soll .= ', ab ' . date('d.m.', Kuehl::tagBeginn($b['ab'])) . ' ' . $spanne($b['b']);
        $alle = $n['tage'];
        $angaben = [['Kühlschrank', $k['name']], ['Monat', Kuehl::monatText($n['monat'])], ['Sollbereich', $soll],
            ['Messwerte', number_format($n['anzahl'], 0, ',', '.') . ($k['abstand'] > 0 ? ' (etwa alle ' . Kuehl::dauer($k['abstand']) . ')' : '')],
            ['Niedrigster / höchster Wert', $alle ? Kuehl::grad(min(array_column($alle, 'min'))) . ' / ' . Kuehl::grad(max(array_column($alle, 'max'))) . ' °C' : '–'],
            ['Stand', ['vollstaendig' => $n['stand']['text'], 'laeuft' => 'Monat läuft noch', 'leer' => 'keine Werte', 'ohne' => 'keine Messwerte in diesem Monat'][$n['stand']['art']] ?? 'unvollständig: ' . $n['stand']['text']]];
        $alles = array_merge($n['abweichungen'], $n['luecken']);
        $tage = [];
        $letzter = min(date('Y-m-t', $n['von']), date('Y-m-d', $n['zeit']));
        for ($t = $n['monat'] . '-01'; $t <= $letzter; $t = Kuehl::naechsterTag($t)) {
            $a = Kuehl::tagBeginn($t); $b = Kuehl::tagBeginn(Kuehl::naechsterTag($t));
            $art = [];
            foreach ($alles as $e) if ($e['beginn'] < $b && $e['schluss'] >= $a) $art[$e['art']] = ['warm' => 'zu warm', 'kalt' => 'zu kalt', 'luecke' => 'Werte fehlten'][$e['art']];
            $w = $alle[$t] ?? null;
            if ($w && ($rand = Kuehl::teilweise($k, $w, $n['luecken'])) !== '') $art['rand'] = 'nur ' . $rand;
            $tage[] = [date('d.m.', $a) . ' ' . mb_substr(Kuehl::WOCHENTAGE[(int)date('N', $a)], 0, 2), $w ? Kuehl::grad($w['min']) : '–', $w ? Kuehl::grad($w['max']) : '–', $w ? (string)$w['anzahl'] : '0', implode(', ', $art) ?: ($w ? '' : 'keine Werte'), array_keys(array_intersect_key([1 => 1, 2 => 1, 4 => 1], array_filter([1 => isset($art['kalt']), 2 => isset($art['warm']), 4 => isset($art['kalt']) || isset($art['warm'])])))];   // zuletzt: welche Felder hervorgehoben werden
        }
        // Zeiten ohne Werte am Rand des Monats sind keine Lücke mit Frage, stehen aber ausdrücklich da.
        $rand = [];
        if ($alle) {
            $grenze = max(Kuehl::LUECKE_AB, 3 * $k['abstand']);
            $e = reset($alle)['erste']; $l = end($alle)['letzte'];
            $da = static fn(int $t): bool => (bool)array_filter($n['luecken'], static fn(array $x): bool => $x['beginn'] <= $t && $x['bis'] >= $t);
            if ($e - $n['von'] > $grenze && !$da($e)) $rand[] = 'Vor dem ' . date('d.m., H:i', $e) . ' Uhr liegen keine Messwerte vor.';
            if (min($n['bis'], $n['zeit']) - $l > $grenze && !$da($l)) $rand[] = 'Nach dem ' . date('d.m., H:i', $l) . ' Uhr liegen keine Messwerte vor.';
        }
        $abschnitte = [
            ['Abweichungen', array_map(self::zeile(...), $n['abweichungen']), $alle ? ($rand || $n['luecken'] ? 'In der gemessenen Zeit keine Abweichung vom Sollbereich.' : 'Keine Abweichung vom Sollbereich.') : 'Ohne Messwerte keine Aussage möglich.'],
            ['Zeiten ohne Messwerte', array_map(self::zeile(...), $n['luecken']), $rand ? implode(' ', $rand) : ($alle ? 'Keine Lücken.' : 'Im ganzen Monat liegen keine Messwerte vor.')],
        ];
        if ($n['aufgehoben']) $abschnitte[] = ['Später erledigt', array_map(static fn(array $e): array => [self::zeile($e)[0], 'Die Werte wurden nachgeliefert' . ($e['art'] === 'luecke' ? '' : ' bzw. neu berechnet') . ', frühere Antwort: ' . self::antwort($e['antworten'][0] ?? null), self::frueher($e)], $n['aufgehoben']), ''];
        $h = [];
        if ($n['kurze'] > 0) $h[] = $n['kurze'] . ($n['kurze'] === 1 ? ' kurze Abweichung' : ' kurze Abweichungen') . ' bis ' . max(1, max(array_map(static fn(array $b): int => $b['b']['toleranz'], $n['bereiche']))) . ' Minuten (eingestellte Toleranz) ohne Rückfrage.';
        if ($n['luecken']) $h = array_merge($h, $rand);
        if ($n['belege']) $h[] = 'Dazu abgelegt: ' . implode(', ', array_map(static fn(array $b): string => $b['name'], $n['belege'])) . '.';
        $h[] = 'Das Messgerät schreibt die Werte, Praxisherz wertet sie aus. Ob Impfstoffe oder Medikamente noch verwendet werden dürfen, entscheiden Ärztin oder Arzt nach Fachinformation oder Auskunft des Herstellers.';
        return ['titel' => 'Kühlschrank-Nachweis ' . Kuehl::monatText($n['monat']), 'praxis' => (string)($praxis['name'] ?? ''), 'angaben' => $angaben, 'tage' => $tage, 'abschnitte' => $abschnitte, 'hinweise' => $h,
            'fuss' => 'Erstellt am ' . date('d.m.Y, H:i', $n['zeit']) . ' Uhr mit Praxisherz'];
    }

    /** @return array{0:string,1:string,2:string} Zeit und Werte | was unternommen wurde | frühere Antworten */
    private static function zeile(array $e): array {
        $bis = date('Y-m-d', $e['beginn']) === date('Y-m-d', $e['bis']) ? date('H:i', $e['bis']) : date('d.m. H:i', $e['bis']);
        $t = date('d.m. H:i', $e['beginn']) . ' bis ' . $bis . ' Uhr' . ($e['ende'] === 0 ? ' (dauert an)' : '') . ', ' . Kuehl::dauer(max(60, $e['bis'] - $e['beginn']));
        $t .= $e['art'] === 'luecke' ? ', davor ' . Kuehl::grad($e['min']) . ' °C, danach ' . Kuehl::grad($e['max']) . ' °C' : ($e['art'] === 'warm' ? ', höchstens ' . Kuehl::grad($e['max']) : ', mindestens ' . Kuehl::grad($e['min'])) . ' °C';
        return [$t, $e['offen'] && !$e['erneut'] ? 'Antwort fehlt' : self::antwort($e['antworten'][0] ?? null) . ($e['erneut'] ? ' – danach kamen weitere Werte dazu, neue Antwort fehlt' : ''), self::frueher($e)];
    }

    public static function was(array $a): string { return implode(', ', array_filter([implode(', ', $a['wahl']), $a['text']], static fn(string $x): bool => $x !== '')); }
    private static function antwort(?array $a): string { return $a ? self::was($a) . ' (' . $a['name'] . ', ' . date('d.m.Y H:i', $a['zeit']) . ')' : 'Antwort fehlt'; }
    private static function frueher(array $e): string { return implode('; ', array_map(self::antwort(...), array_slice($e['antworten'], 1))); }

    public static function html(array $n, array $praxis): string {
        $d = self::inhalt($n, $praxis);
        $base = qm_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . qm_h($d['titel']) . '</title>'
            . '<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg"><link rel="stylesheet" href="' . qm_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . qm_h($base) . '/assets/qm.js' . $v('qm.js') . '" defer></script></head><body class="qm-druck qm-bf-druck ks-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> <a href="' . qm_h(Ansicht::u('/kuehlschrank/nachweis.pdf', ['k' => $n['kuehlschrank']['id'], 'monat' => $n['monat']])) . '">Als PDF speichern</a></p>'
            . '<h1>' . qm_h($d['titel']) . '</h1><p class="ks-praxis">' . qm_h($d['praxis']) . '</p><table class="kopf"><tbody>';
        foreach (array_chunk($d['angaben'], 2) as $paar) { $o .= '<tr>'; foreach ($paar as [$a, $b]) $o .= '<td><small>' . qm_h($a) . '</small><br>' . qm_h($b) . '</td>'; $o .= '</tr>'; }
        $o .= '</tbody></table>';
        foreach ($d['abschnitte'] as [$titel, $zeilen, $leer]) {
            $o .= '<h2>' . qm_h($titel) . '</h2>';
            if (!$zeilen) { $o .= '<p>' . qm_h($leer) . '</p>'; continue; }
            $o .= '<table class="liste"><thead><tr><th>Zeit und Werte</th><th>Was wurde unternommen?</th></tr></thead><tbody>';
            foreach ($zeilen as [$a, $b, $c]) $o .= '<tr><td>' . qm_h($a) . '</td><td>' . qm_h($b) . ($c !== '' ? '<br><small>Frühere Antwort: ' . qm_h($c) . '</small>' : '') . '</td></tr>';
            $o .= '</tbody></table>';
        }
        $o .= '<h2>Tageswerte</h2><table class="liste ks-tw"><thead><tr><th>Tag</th><th class="zahl">niedrigster °C</th><th class="zahl">höchster °C</th><th class="zahl">Messwerte</th><th>Bemerkung</th></tr></thead><tbody>';
        foreach ($d['tage'] as $t) {
            $o .= '<tr>';
            for ($i = 0; $i < 5; $i++) $o .= '<td' . ($i > 0 && $i < 4 ? ' class="zahl"' : '') . '>' . (in_array($i, $t[5], true) ? '<b class="ab">' . qm_h($t[$i]) . '</b>' : qm_h($t[$i])) . '</td>';
            $o .= '</tr>';
        }
        $o .= '</tbody></table>';
        foreach ($d['hinweise'] as $h) $o .= '<p class="ks-dh">' . qm_h($h) . '</p>';
        return $o . '<p class="unterschrift">Geprüft: ______________________________ &nbsp; Datum: ______________</p><p class="fuss">' . qm_h($d['fuss']) . '</p></body></html>';
    }

    public static function pdf(array $n, array $praxis): string {
        $d = self::inhalt($n, $praxis);
        $p = new Pdf();
        $grau = [0.36, 0.43, 0.41]; $linie = [0.73, 0.78, 0.76]; $hell = [0.93, 0.96, 0.945]; $rot = [0.6, 0.24, 0.17];
        $l = 48.0; $b = Pdf::BREITE - 2 * $l; $y = Pdf::HOEHE - 46;
        $platz = static function (float $h) use (&$y, $p): bool { if ($y - $h > 36) return false; $p->neueSeite(); $y = Pdf::HOEHE - 54; return true; };
        $absatz = static function (float $x, float $max, string $t, float $g, bool $fett = false, array $f = [0.11, 0.17, 0.18]) use (&$y, $p, $platz): void {
            foreach (Pdf::umbrechen([[$t, $fett]], $g, $max) as $z) { $platz($g + 4); $p->zeile($x, $y, $z, $g, $f); $y -= $g + 3.5; }
        };
        $p->text($l, $y, $d['titel'], 17, true); $y -= 17;
        if ($d['praxis'] !== '') { $p->text($l, $y, $d['praxis'], 10.5, false, $grau); $y -= 8; }
        foreach (array_chunk($d['angaben'], 2) as $paar) {
            $p->linie($l, $y, $l + $b, $y, 0.6, $linie);
            $o = $y - 12; $tief = $y;
            foreach ($paar as $i => [$a, $w]) {
                $x = $l + $i * $b / 2;
                $p->text($x, $o, $a, 8, false, $grau);
                $y = $o - 12;
                $absatz($x, $b / 2 - 12, $w, 10, true);
                $tief = min($tief, $y);
            }
            $y = $tief + 5;
        }
        $p->linie($l, $y, $l + $b, $y, 0.6, $linie);
        $y -= 22;
        foreach ($d['abschnitte'] as [$titel, $zeilen, $leer]) {
            $platz(48);
            $p->text($l, $y, $titel, 12, true); $y -= 16;
            if (!$zeilen) { $absatz($l, $b, $leer, 10); $y -= 8; continue; }
            foreach ($zeilen as [$a, $w, $c]) {
                $platz(40);
                $absatz($l, $b, $a, 10, true);
                $absatz($l + 10, $b - 10, $w, 10, false, str_contains($w, 'Antwort fehlt') ? $rot : [0.11, 0.17, 0.18]);
                if ($c !== '') $absatz($l + 10, $b - 10, 'Frühere Antwort: ' . $c, 8.5, false, $grau);
                $y -= 4;
            }
            $y -= 8;
        }
        $sp = [[0, 'Tag', false], [150, 'niedrigster °C', true], [235, 'höchster °C', true], [310, 'Messwerte', true], [330, 'Bemerkung', false]];
        $kopf = static function () use (&$y, $p, $sp, $l, $b, $hell): void {
            $p->rechteck($l, $y - 4.5, $b, 15, $hell);
            foreach ($sp as [$x, $t, $rechts]) $p->text($l + ($rechts ? $x - Pdf::breite($t, 8.5, true) : $x + 4), $y, $t, 8.5, true);
            $y -= 14.5;
        };
        $platz(120);
        $p->text($l, $y, 'Tageswerte', 12, true); $y -= 18;
        $kopf();
        $je = max(10.6, min(12.4, ($y - 36 - 52 - 32) / max(1, count($d['tage']))));   // Zeilen etwas enger, wenn der Monat dann auf eine Seite passt
        foreach ($d['tage'] as $t) {
            if ($platz(12)) $kopf();
            foreach ($sp as $i => [$x, , $rechts]) {
                $fett = in_array($i, $t[5], true);
                $p->text($l + ($rechts ? $x - Pdf::breite($t[$i], 9.5, $fett) : $x + 4), $y, $t[$i], 9.5, $fett, $fett ? $rot : [0.11, 0.17, 0.18]);
            }
            $p->linie($l, $y - $je * 0.29, $l + $b, $y - $je * 0.29, 0.3, $linie);
            $y -= $je;
        }
        $y -= 6;
        foreach ($d['hinweise'] as $h) { $absatz($l, $b, $h, 8.5, false, $grau); $y -= 3; }
        $platz(52);
        $y -= 24;
        $p->linie($l, $y, $l + 220, $y, 0.6, $grau); $p->linie($l + 250, $y, $l + 370, $y, 0.6, $grau);
        $p->text($l, $y - 11, 'Geprüft', 8.5, false, $grau); $p->text($l + 250, $y - 11, 'Datum', 8.5, false, $grau);
        $y -= 26;
        $p->text($l, $y, $d['fuss'], 8.5, false, $grau);
        return $p->ausgabe($d['titel'] . ' – ' . $n['kuehlschrank']['name']);
    }
}
