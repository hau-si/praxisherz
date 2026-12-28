<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Seite „Bescheide“: PDFs hineinziehen, Werte übernehmen, Bescheid und eigene Rechnung nebeneinander. Nur mit dem Recht auf Beträge. */
final class BescheidAnsicht extends Ansicht {
    private const ZEILEN = 20;

    public static function seite(array $in): string {
        [$kopf, $rest] = self::bereiche($in);
        return $kopf . self::sprung($rest) . $rest;
    }
    /** Oben auf der Seite: mit einem Klick zu jeder Karte. Nach vielen Bescheiden liegt der Vergleich sonst weit unten. */
    private static function sprung(string $rest): string {
        $o = ''; foreach (['erfahrung' => 'Berechnung und Bescheid', 'vergleich' => 'Unterschied je Leistung', 'werte' => 'Werte übernehmen', 'abzug' => 'Abzug der HZV'] as $id => $t) if (str_contains($rest, ' id="' . $id . '"')) $o .= '<a class="vg-chip" href="#' . $id . '">' . $t . '</a>';
        return $o === '' ? '' : '<nav class="vg-chips aw-sprung" aria-label="Auf dieser Seite">' . $o . '</nav>';
    }
    /** @return array{string, string} Kopf und alles darunter */
    private static function bereiche(array $in): array {
        $bestand = Bescheid::bestand(); $q = isset($bestand[$in['q'] ?? '']) ? (string)$in['q'] : (string)(array_key_first($bestand) ?? '');
        $kopf = self::kopfzeile('/bescheide') . self::wege('/bescheide') . self::verborgen('/bescheide'); $o = '<div class="aw-zwei aw-ein">' . (self::$r['einlesen'] ? '<div>' . self::hinein() . '</div>' : '') . '<div>' . self::liste($bestand) . '</div></div>';
        if (!$bestand) return [$kopf, $o . KuerzungAnsicht::karte() . ErfahrungAnsicht::karte()];
        if (!Zahl::$geld) return [$kopf, $o . '<p class="muted">Der Vergleich besteht nur aus Beträgen und ist deshalb ausgeblendet.</p>'];
        if (self::$r['admin']) $o .= self::werte($q);
        $o .= KuerzungAnsicht::karte() . ErfahrungAnsicht::karte();
        $o .= '<div class="aw-zeit" id="vergleich">' . self::chips($bestand, $q, '/bescheide') . '</div>';
        $z = isset(Einlesen::bestand()[$q]) ? Zuschlaege::zu($q) : null; $je = $bestand[$q]; $hzv = array_filter($je, static fn(array $b): bool => $b['art'] === 'hzv');
        if ($z === null) $o .= '<p class="muted">Für das ' . Quartal::name($q) . ' ist keine Statistik aus T2med eingelesen. Es stehen nur die Zahlen der Bescheide da.</p>';
        if (count($hzv) > 1) $o .= self::alle($hzv);
        foreach ($je as $b) $o .= match ($b['art']) { 'hzv' => self::nachweis($b, $z, count($hzv) < 3), 'honorar' => self::honorar($b, $z), 'richtig' => self::richtig($b), default => self::napa($b, $z) };
        return [$kopf, $o];
    }
    /** Auf der Übersicht und bei den Zuschlägen: Zu diesem Quartal gibt es einen Bescheid */
    public static function hinweis(string $q): string {
        if (!Zahl::$geld || !($l = Bescheid::zum($q))) return '';
        $hzv = array_filter($l, static fn(array $b): bool => $b['art'] === 'hzv'); $t = []; $n = array_sum(array_map(static fn(array $b): int => count(Bescheid::teile($b)), $hzv));
        if ($hzv) $t[] = 'HZV ' . Zahl::euro(BescheidWerte::nano(array_sum(array_map(static fn(array $b): int => self::nach($b['daten']['buchung']), $hzv)))) . ' nach Kürzung und Verwaltungskosten (' . ($n === 1 ? 'ein Nachweis' : $n . ' Nachweise') . ')';
        foreach ($l as $b) if (isset($b['daten']['summen']['gesamt'])) $t[] = 'KV ' . Zahl::euro(BescheidWerte::nano($b['daten']['summen']['gesamt'][1]));
        if (!$t) return '';
        return '<p class="aw-laufend aw-bescheid" role="note">' . self::ico('dokument') . '<span><strong>Laut Bescheid:</strong> ' . implode(', ', $t) . '. <a href="' . self::a('/bescheide?q=' . $q . '#vergleich') . '">Vergleichen</a></span></p>';
    }
    /** Was für ein Quartal übrig bleibt: Leistungen ohne Kürzung und Verwaltungskosten; Abschläge sind nur Vorauszahlungen */
    private static function nach(array $b): int { return $b['leistung'] + $b['impfung'] - $b['kuerzung'] - $b['vk']; }
    public static function titelVon(array $b): string { return self::name((string)$b['art'], (string)$b['vertrag']) . (($w = self::wer($b)) === '' ? '' : ', ' . $w); }
    /** Wessen Bescheid ist es? Nur wenn es überhaupt mehrere Ärzte oder Betriebsstätten gibt. Ohne das Recht „Zahlen je Arzt sehen“ steht bei der HZV nur „1. Nachweis“ da */
    private static function wer(array $b): string { $s = BescheidTeile::seite((string)$b['art']); return ($b['stelle'] ?? '') !== '' && BescheidTeile::mehrere($s) ? ($s === 'kv' || self::$r['aerzte'] ? BescheidTeile::name($s, (string)$b['stelle']) : BescheidTeile::nummer((string)$b['stelle'])) : ''; }
    /** Ein Ergebnis für die Liste im Browser. @return array{titel:string, quartal:string, text:string, stufe:string, nicht:bool} */
    public static function ergebnis(array $x): array {
        if ($x['art'] === 'datenstelle') return ['titel' => 'Liste der DMP-Datenstelle', 'quartal' => Quartal::name($x['quartal']), 'link' => $x['stand'] === 'rueckfrage' ? '' : '/dmp#datenstelle'] + DatenstelleAnsicht::ergebnis($x);
        [$t, $s] = match ($x['stand']) { 'neu' => ['gelesen', 'ok'], 'ersetzt' => ['gelesen, ersetzt den früheren', 'ok'], 'dazu' => [$x['art'] === 'hzv' ? 'gelesen, Nachweis eines weiteren Arztes. Sie zählen zusammen' : 'gelesen, Bescheid einer weiteren Betriebsstätte. Sie zählen zusammen', 'ok'], 'da' => ['schon da', 'opt'], 'aelter' => ['nicht übernommen: Ein neuerer ist schon da', 'warn'], default => ['nicht übernommen: Für dieses Quartal ist schon einer mit anderen Zahlen da, vielleicht von einem anderen Arzt oder einer anderen Betriebsstätte der Praxis. ' . (($x['ohne'] ?? false) ? 'Die Nummer dazu fehlt oder ist nicht zu vergleichen, deshalb lässt er sich nicht dazuzählen' : 'Auf dem vorhandenen fehlt die Nummer dazu. Lesen Sie ihn noch einmal ein und danach diesen. Kommt diese Meldung dann wieder, lassen sie sich nicht zusammenzählen') . '. Soll nur dieser gelten, löschen Sie zuerst den vorhandenen', 'warn'] }; $nicht = in_array($x['stand'], ['aelter', 'anderer'], true);
        if (isset($x['zuordnung']) && ($x['art'] === 'richtig' || ($x['zuordnung']['da'] && $x['zuordnung']['n'] + $x['zuordnung']['nicht'] > 0) || isset($x['zuordnung']['fehler']))) { $n = $x['zuordnung']['n']; $f = NachmeldenAnsicht::nichtGefunden($x['zuordnung']); $t .= ($n === 0 ? '' : ($n === 1 ? ', eine Aufgabe' : ', ' . Zahl::tausend($n) . ' Aufgaben') . ' unter Patienten, Nachmelden') . ($x['stimmt'] ? '' : ($x['art'] === 'richtig' ? '. Die Summen gehen nicht auf, bitte mit der Mitteilung vergleichen' : '. Die Zahlen passen nicht zusammen oder es fehlt etwas, deshalb ist nichts vorgewählt')) . ($f === '' ? '' : '. ' . rtrim($f, '.')); $x['stimmt'] = $x['stimmt'] && $f === ''; return ['titel' => self::name($x['art'], $x['vertrag']), 'quartal' => Quartal::name($x['quartal']), 'text' => $t, 'stufe' => $x['stimmt'] ? $s : 'warn', 'nicht' => false]; }
        return ['titel' => self::name($x['art'], $x['vertrag']), 'quartal' => Quartal::name($x['quartal']), 'text' => $t . ($x['stimmt'] || $nicht ? '' : '. Die Zahlen passen nicht zusammen oder es fehlt etwas, deshalb ist nichts vorgewählt'), 'stufe' => $x['stimmt'] ? $s : 'warn', 'nicht' => $nicht];
    }
    private static function name(string $art, string $vertrag): string { return $art === 'pruefstelle' ? 'Statistik der Prüfungsstelle' : Bescheid::ARTEN[$art] . ($vertrag === '' ? '' : ' ' . (Regelwerk::nachweise()[$vertrag]['kurz'] ?? $vertrag)); }

    // ---- Oben
    private static function hinein(): string {
        $was = Bescheid::namen(); if ($was === '') return '<section class="card"><h2>Bescheide einlesen</h2><p class="muted">Für Ihre Fachrichtung und Ihr Bundesland kennt Praxisherz noch keine Bescheide.</p></section>';
        return '<section class="card" data-aw-bescheide data-csrf="' . self::h(self::$csrf) . '" data-basis="' . self::h(aw_basis()) . '"><h2>Bescheide einlesen</h2>' . \PraxisherzModul::quellen('datei')
            . '<label class="aw-hinein" data-ablage>' . self::ico('import') . '<span><b class="aw-pc">PDFs hierher ziehen oder <u>auswählen</u></b><b class="aw-handy">PDFs auswählen</b><small>Gern viele auf einmal, auch verschiedene Verträge und Quartale' . (self::$r['dmp'] ? ' und die Liste der DMP-Datenstelle' : '') . '.</small></span><input type="file" multiple accept=".pdf,application/pdf"></label>'
            . '<noscript><p class="error">Zum Einlesen bitte JavaScript einschalten.</p></noscript><div data-aw-lauf hidden><p role="status" data-aw-fortschritt></p><ul class="aw-ergebnisse" data-aw-ergebnisse></ul><p data-aw-weiter hidden><a class="button primary mit-icon" href="' . self::a('/bescheide?neu=1') . '">' . self::ico('haken') . '<span>Fertig, Zahlen ansehen</span></a></p></div>'
            . '<p class="hilfe-zeile muted"><span>Gespeichert werden Zahlen, nie die Datei und nie ein Name. Ausnahme: Aufgaben zum Nachmelden und Prüfen merken sich die Patientennummer.</span>' . \PraxisherzModul::hilfe('Gelesen werden ' . $was . ".\n\nVertrag und Quartal erkennt Praxisherz selbst. Auf den Nachweisen stehen auch Patienten mit Geburtsdatum und Versichertennummer. Diese Listen werden gezählt: wie oft welcher Grund. Hat die HZV eine Leistung mit Wert abgelehnt oder die KV etwas gestrichen, sucht Praxisherz den Patienten im Patientenverzeichnis und merkt sich verschlüsselt die Patientennummer, damit Sie es prüfen oder nachmelden können. Name, Anschrift, Kontonummer, LANR und BSNR werden nicht übernommen." . (self::$r['dmp'] ? "\n\nDie Liste der DMP-Datenstelle („Reminder“) erkennt Praxisherz auch hier. Sie steht danach auf der Seite „DMP“." : '')) . '</p></section>';
    }
    private static function liste(array $bestand): string {
        $o = '<section class="card" id="gelesen"><h2>Gelesen</h2>'; if (!$bestand) return $o . '<p class="muted">Noch nichts.</p></section>';
        $o .= '<ul class="aw-bestand">'; $i = 0;
        foreach ($bestand as $q => $l) {
            $l = array_merge(...array_map(Bescheid::teile(...), $l)); $n = count($l); $o .= '<li><details' . ($i++ === 0 ? ' open' : '') . '><summary><strong>' . Quartal::name((string)$q) . '</strong> <span class="muted">' . ($n === 1 ? 'ein Bescheid' : $n . ' Bescheide') . '</span></summary>';
            foreach ($l as $b) $o .= '<div><span><strong>' . self::h(self::titelVon($b)) . '</strong>' . (BescheidWerte::unsicher($b['daten']) ? ' <span class="tag warn">bitte prüfen</span>' : '') . '<small>' . ($b['datum'] === '' ? '' : 'vom ' . Quartal::tag($b['datum']) . ', ') . 'gelesen am ' . Quartal::tag(Quartal::tagVon((int)$b['zeit'])) . '</small></span>'
                . (self::$r['einlesen'] ? '<span class="aw-knoepfe">' . self::form('bescheid-weg', ['q' => (string)$q, 'art' => $b['art'], 'vertrag' => $b['vertrag'], 'stelle' => $b['stelle']], '<button class="ib rot" title="Löschen" aria-label="Löschen: ' . self::h(self::titelVon($b)) . ', ' . Quartal::name((string)$q) . '" data-loeschen="Löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</span>' : '') . '</div>';
            $o .= '</details></li>';
        }
        return $o . '</ul>' . (Regelwerk::stelle() !== null && Pruefstatistik::bestand() ? '<p class="muted">Die Statistiken der Prüfungsstelle stehen unter <a href="' . self::a('/ziffern?ansicht=vergleich') . '">Ziffern, Vergleich mit der Fachgruppe</a>.</p>' : '') . '</section>';
    }
    private static function werte(string $q): string {
        $l = BescheidWerte::vorschlaege(); $verah = BescheidWerte::verah() ? '<p class="aw-hin">Laut Nachweis ist eine VERAH gemeldet, in Ihren Angaben noch nicht. Die Wochenstunden stehen nicht im Nachweis. <a href="' . self::a('/zuschlaege?ansicht=fragen') . '">Eintragen</a></p>' : '';
        $qm = Qualifikationen::nachweise(); if ($qm['von'] || $qm['mehrere']) $verah .= '<p class="aw-hin">Die Nachweise nennen auch Qualifikationen. ' . QualifikationAnsicht::link('Mit Ihrer Liste vergleichen') . '</p>';
        if (!$l) return '<section class="card" id="werte"><h2>Werte übernehmen</h2><p class="muted">Ihre Angaben stimmen mit den Bescheiden überein, oder es gibt nichts zu übernehmen.</p>' . self::fehlende() . $verah . '</section>';
        $je = []; foreach ($l as $x) $je[$x['q']][$x['wo']][] = $x; $n = count(array_filter($l, static fn(array $x): bool => $x['wahl'])); krsort($je);
        $t = ''; $lang = count($l) > 12; $erste = true;      // viele Vorschläge: je Quartal aufklappen, damit der Knopf erreichbar bleibt
        foreach ($je as $qu => $orte) {
            $alle = array_merge(...array_values($orte)); $an = count(array_filter($alle, static fn(array $x): bool => $x['wahl'])); $kopf = $qu === '' ? 'Gilt dauerhaft' : Quartal::name((string)$qu);
            $t .= $lang ? '<details class="aw-mehr"' . ($erste ? ' open' : '') . '><summary>' . $kopf . ': ' . count($alle) . ', davon ' . $an . ' angehakt</summary>' : '<h3>' . $kopf . '</h3>'; $erste = false;
            foreach ($orte as $wo => $m) {
                $t .= '<fieldset class="aw-werte"><legend>' . self::h($wo) . '</legend>';
                foreach ($m as $x) $t .= '<label class="check"><input type="checkbox" name="w[]" value="' . self::h($x['id']) . '"' . ($x['wahl'] ? ' checked' : '') . '><span><b>' . self::h($x['name']) . ': ' . self::h($x['neu']) . '</b><small>' . ($x['alt'] === null ? 'noch leer' : 'ersetzt ' . self::h($x['alt'])) . ' · ' . self::h($x['hinweis']) . '</small></span></label>';
                $t .= '</fieldset>';
            }
            if ($lang) $t .= '</details>';
        }
        return '<section class="card" id="werte"><div class="kartenkopf"><h2>Werte übernehmen</h2>' . \PraxisherzModul::hilfe('Angehakt ist, was in Ihren Angaben noch leer ist. Steht dort schon etwas anderes, entscheiden Sie. Passen die Zahlen eines Bescheids nicht zusammen oder fehlt etwas, ist daraus nichts angehakt.') . '</div><p class="muted">Aus allen Bescheiden zusammen: ' . (count($l) === 1 ? 'ein Vorschlag' : count($l) . ' Vorschläge') . ', ' . ($n === 0 ? 'keiner' : $n) . ' davon angehakt.</p>' . self::fehlende() . $verah
            . self::form('bescheid-werte', ['q' => $q], $t . '<p><button class="primary mit-icon">' . self::ico('haken') . '<span>Angehakte übernehmen</span></button></p>') . '</section>';
    }

    // ---- HZV
    private static function euro(?int $n): string { return $n === null ? '–' : Zahl::euro($n); }
    private static function cent(int $n): string { return Zahl::euro(BescheidWerte::nano($n)); }
    private static function warnung(array $d): string {
        $o = $d['hinweise'] === [] ? '' : '<p class="aw-laufend aw-warnung" role="note">' . self::ico('warnung') . '<span>' . implode(' ', array_intersect_key(BescheidWerte::HINWEISE, array_flip($d['hinweise']))) . ' Deshalb ist daraus nichts vorgewählt.</span></p>';
        return $o . ($d['fehler'] === [] ? '' : '<p class="aw-laufend aw-warnung" role="note">' . self::ico('warnung') . '<span><strong>Die Summen gehen nicht auf.</strong> Es geht um ' . implode(' und ', array_intersect_key(BescheidWerte::FEHLER, array_flip($d['fehler']))) . '. Bitte mit dem Bescheid vergleichen, bevor Sie Werte übernehmen.</span></p>');
    }
    /** Alle Verträge eines Quartals auf einen Blick */
    private static function alle(array $l): string {
        $o = '<section class="card"><h2>HZV, alle Verträge</h2><div class="aw-rolle"><table class="aw-besch"><thead><tr><th scope="col">Vertrag</th><th scope="col">Leistungen</th><th scope="col">Kürzung</th><th scope="col">Verwaltungskosten</th><th scope="col">bleibt</th></tr></thead><tbody>'; $s = [0, 0, 0, 0];
        foreach ($l as $b) { $x = $b['daten']['buchung']; $w = [$x['leistung'] + $x['impfung'], -$x['kuerzung'], -$x['vk'], self::nach($x)]; foreach ($w as $i => $n) $s[$i] += $n; $o .= '<tr><th scope="row"><a href="#n-' . self::h($b['vertrag']) . '">' . self::h(Regelwerk::nachweise()[$b['vertrag']]['name'] ?? $b['vertrag']) . '</a></th>' . self::vier($w) . '</tr>'; }
        return $o . '</tbody><tfoot><tr><th scope="row">Zusammen</th>' . self::vier($s) . '</tr></tfoot></table></div></section>';
    }
    private static function vier(array $w): string { return '<td data-l="Leistungen">' . self::cent($w[0]) . '</td><td data-l="Kürzung">' . self::cent($w[1]) . '</td><td data-l="Verwaltungskosten">' . self::cent($w[2]) . '</td><td data-l="bleibt"><strong>' . self::cent($w[3]) . '</strong></td>'; }

    private static function nachweis(array $b, ?Zuschlaege $z, bool $offen): string {
        [$d, $v, $q] = [$b['daten'], (string)$b['vertrag'], (string)$b['quartal']]; $teile = $b['teile'] ?? []; $x = Regelwerk::nachweise()[$v] ?? ['name' => $v, 'zeilen' => [], 'gruende' => [], 'geprueft' => true]; $w = BescheidWerte::hzv($v, $q, $d, $z); $bu = $d['buchung'];
        $o = '<details class="card aw-nachweis" id="n-' . self::h($v) . '"' . ($offen ? ' open' : '') . '><summary><h2>HZV ' . self::h($x['name']) . '</h2><span class="muted">' . ($teile ? self::anzahl($teile) . ', ' : (!self::$r['aerzte'] || ($n = self::wer($b)) === '' ? '' : self::h($n) . ', ')) . self::cent(self::nach($bu)) . '</span></summary>' . ($teile ? implode('', array_map(self::warnungVon(...), $teile)) : self::warnung($d)) . (($f = BescheidTeile::fehlt($b)) === null ? '' : '<p class="aw-laufend aw-warnung" role="note">' . self::ico('warnung') . '<span>' . self::fehltText($f) . ' Die Zahlen hier sind dann nicht die der ganzen Praxis.</span></p>');
        if (!in_array($v, Einst::vertraege(), true)) $o .= '<p class="aw-hin">Dieser Vertrag ist in den Einstellungen nicht gewählt. Praxisherz rechnet ihn deshalb nicht.</p>';
        if (!$x['geprueft']) $o .= '<p class="aw-hin">Die Bezeichnungen dieses Vertrags sind noch nicht vollständig hinterlegt. Einzelne Zeilen können ohne Vergleich dastehen.</p>';
        $o .= $teile ? (self::$r['aerzte'] ? self::teile($teile, $x) : '<p class="muted">Die Zahlen sind zusammengezählt. Die einzelnen Nachweise und was darin beanstandet ist, sieht nur, wer das Recht „Zahlen je Arzt sehen“ hat.</p>') : self::wessen($b);
        $o .= self::rechnung($d, $q);
        if (($y = BescheidWerte::nachtraege(Bescheid::bestand())[$v][$q] ?? null) !== null) $o .= '<p class="aw-hin">Später nachgeholt: noch einmal ' . self::cent($y['cent']) . ' Kürzung für dieses Quartal (Nachweis ' . implode(' und ', array_map(Quartal::name(...), array_reverse($y['aus']))) . '). Oben ist sie nicht abgezogen.</p>';
        $o .= '<h3>Zeile für Zeile</h3>' . ($w['verglichen'] ? '<p class="muted">Der größte Unterschied steht oben, auch wenn ein Betrag nur auf einer Seite steht. „–“: Dazu gibt es keine Zahl.</p>' : ($z === null ? '' : '<p class="muted">Dieser Vertrag kommt in Ihrer Statistik für das Quartal nicht vor.</p>')) . self::tabelle($w['zeilen'], false);
        if ($w['frueher']) {
            $o .= '<h3>Korrekturen früherer Quartale</h3><div class="aw-rolle"><table class="aw-besch"><thead><tr><th scope="col">Leistung</th><th scope="col">Quartal</th><th scope="col">Anzahl</th><th scope="col">Betrag</th></tr></thead><tbody>';
            foreach ($w['frueher'] as $y) $o .= '<tr><th scope="row">' . self::h($y['name']) . '</th><td data-l="Quartal">' . Quartal::kurz($y['q']) . '</td><td data-l="Anzahl">' . Zahl::tausend($y['n']) . '</td><td data-l="Betrag">' . Zahl::euro($y['betrag']) . '</td></tr>';
            $o .= '</tbody></table></div>';
        }
        return $o . self::listen($d['listen'], $x, $d['zuordnung'] ?? null) . '</details>';
    }
    /** Erste Seite, Fälle und Obergrenze */
    private static function rechnung(array $d, string $q): string {
        $bu = $d['buchung']; $o = '<table class="aw-aerzte aw-rechnung"><tbody>';
        foreach (['Vertragsleistungen' => $bu['leistung'], 'Impfungen' => $bu['impfung'], 'Kürzung wegen der Obergrenze' => -$bu['kuerzung'], 'Verwaltungskosten' . ($bu['satz'] === null ? '' : ', ' . str_replace('.', ',', (string)($bu['satz'] / 100)) . "\u{A0}%") => -$bu['vk']] as $n => $c) if ($c !== 0) $o .= self::reihe($n, $c);
        foreach ($bu['kuerzung_frueher'] as $qu => $c) $o .= self::reihe('Kürzung für das ' . Quartal::name((string)$qu) . ', jetzt nachgeholt', -$c);
        if ($bu['offen'] !== 0) $o .= self::reihe('Offen aus früheren Abrechnungen', -$bu['offen']);
        $o .= self::reihe('Schon gezahlte Abschläge', -$bu['abschlag']) . self::reihe($bu['schluss'] < 0 ? 'Schlussforderung' : 'Schlusszahlung', $bu['schluss'], true) . '</tbody></table>';
        $f = $d['faelle'][$q] ?? null; $k = [];
        if ($f !== null) $k[] = Zahl::tausend($f[3]) . ' Eingeschriebene, ' . Zahl::tausend($f[2]) . ' Behandlungsfälle' . ($f[1] > 0 ? ', davon ' . Zahl::tausend($f[1]) . ' Vertretungen und Zielaufträge' : '');
        if ($d['obergrenze'] !== null) $k[] = 'Obergrenze ' . self::cent($d['obergrenze']) . ' je Eingeschriebenem';
        if ($d['obergrenzen'] ?? []) $k[] = 'Obergrenze je Eingeschriebenem: ' . implode(', ', array_map(static fn(string $n, int $c): string => self::h($n) . ' ' . self::cent($c), array_keys($d['obergrenzen']), $d['obergrenzen']));
        if ($k) $o .= '<p class="muted">' . implode('. ', $k) . '.</p>';
        return $o;
    }
    private static function anzahl(array $teile): string { $n = count($teile); $hzv = $teile[0]['art'] === 'hzv'; return $n . ($hzv ? ' Nachweise (' : ' Bescheide (') . $n . ($hzv ? ' Ärzte)' : ' Betriebsstätten)'); }
    /** @param list<string> $namen */
    private static function fehltText(array $namen): string { return ($namen && self::$r['aerzte'] ? 'Vermutlich fehlt noch der Nachweis von ' . self::h(implode(' und ', $namen)) . '.' : 'Vermutlich fehlt noch ein Nachweis.') . ' Laut „Ärzte und Qualifikationen“ nehmen mehr Ärzte an diesem Vertrag teil, als Nachweise da sind. Ist jemand ausgeschieden, dort bei der Teilnahme „bis“ eintragen.'; }
    private static function fehlende(): string {
        $l = []; foreach (Bescheid::bestand() as $q => $je) foreach ($je as $b) if (($f = BescheidTeile::fehlt($b)) !== null) $l[] = self::h(self::name('hzv', (string)$b['vertrag'])) . ', ' . Quartal::name((string)$q) . ($f && self::$r['aerzte'] ? ': ' . self::h(implode(', ', $f)) : '');
        return $l ? '<p class="aw-hin">Vermutlich fehlen noch Nachweise anderer Ärzte: ' . implode('; ', array_slice($l, 0, 6)) . (count($l) > 6 ? ' und ' . (count($l) - 6) . ' weitere' : '') . '. Aus diesen Verträgen ist deshalb nichts angehakt. Ist jemand ausgeschieden, bei seiner Teilnahme „bis“ eintragen. ' . QualifikationAnsicht::link('Teilnahme prüfen') . '</p>' : '';
    }
    private static function warnungVon(array $b): string { $w = self::warnung($b['daten']) . ($b['art'] !== 'richtig' || ($f = NachmeldenAnsicht::nichtGefunden($b['daten']['zuordnung'] ?? null)) === '' ? '' : '<p class="aw-hin">' . $f . '</p>'); return $w === '' ? '' : '<p class="aw-von-wem"><strong>' . self::h(self::wer($b)) . '</strong></p>' . $w; }
    /** Auswahl, welcher Arzt aus „Ärzte und Qualifikationen“ zum Nachweis gehört; gilt für alle seine Nachweise */
    private static function wessen(array $b): string {
        if ($b['art'] !== 'hzv' || !self::$r['admin'] || !self::$r['aerzte'] || self::wer($b) === '') return ''; $s = (string)$b['stelle']; $aerzte = BescheidTeile::aerzte(); $da = BescheidTeile::arzt($s); $o = '';
        if (!$aerzte) return '<p class="muted">' . QualifikationAnsicht::link('Ärzte eintragen') . ', dann können Sie hier wählen, wessen Nachweis es ist.</p>';
        foreach ($aerzte as $a => $n) $o .= '<option value="' . self::h((string)$a) . '"' . ((string)$a === $da ? ' selected' : '') . '>' . self::h($n) . '</option>';
        return self::form('bescheid-arzt', ['q' => (string)$b['quartal'], 'stelle' => $s], '<label>Wessen Nachweis ist es?<select name="arzt"><option value="">noch offen</option>' . $o . '</select></label><button class="button secondary">Speichern</button>', 'aw-wessen');
    }
    /** Die einzelnen Bescheide hinter einer Summe, je Arzt oder Betriebsstätte einer. @param list<array<string,mixed>> $l @param array<string,mixed> $x Paket des Vertrags */
    private static function teile(array $l, array $x = []): string {
        $o = '';
        foreach ($l as $b) {
            $d = $b['daten']; $s = (string)$b['stelle'];
            [$wert, $mitte] = match ($b['art']) {
                'hzv' => [self::cent(self::nach($d['buchung'])), self::rechnung($d, (string)$b['quartal']) . self::listen($d['listen'], $x, $d['zuordnung'] ?? null)],
                'honorar' => [isset($d['summen']['gesamt']) ? self::cent($d['summen']['gesamt'][1]) : '', self::summen($d)],
                'richtig' => [$d['gesamt'] === null ? '' : self::cent($d['gesamt']), ''],
                default => [$d['quote'] === null ? '' : self::satz($d['quote']) . ' bezahlt', self::hoechst($d)],
            };
            $o .= '<details class="aw-mehr aw-teil"><summary><strong>' . self::h(self::wer($b)) . '</strong>' . ($wert === '' ? '' : ' <span class="muted">' . $wert . '</span>') . '</summary><div>';
            $o .= self::wessen($b) . $mitte . (self::$r['einlesen'] ? self::form('bescheid-weg', ['q' => (string)$b['quartal'], 'art' => $b['art'], 'vertrag' => $b['vertrag'], 'stelle' => $s], '<button class="button secondary rot mit-icon" data-loeschen="Löschen?">' . self::ico('loeschen') . '<span>Nur diesen löschen</span></button>') : '') . '</div></details>';
        }
        return $o;
    }
    private static function satz(int $hundertstel): string { return str_replace('.', ',', (string)($hundertstel / 100)) . "\u{A0}%"; }
    private static function reihe(string $n, int $cent, bool $fett = false): string { return '<tr' . ($fett ? ' class="aw-summe"' : '') . '><td>' . self::h($n) . '</td><td class="z">' . self::cent($cent) . '</td></tr>'; }
    /** Listen am Ende des Nachweises: gezählt, je Leistung und Grund */
    private static function listen(array $l, array $x, ?array $z): string {
        $gruende = array_column($x['gruende'], 'name', 'id'); $o = '';
        // Unter den Korrekturen stehen auch Leistungen, die nachträglich bezahlt wurden
        if (isset($l['korrektur'])) { $plus = array_values(array_filter($l['korrektur']['gruppen'], static fn(array $g): bool => $g['betrag'] > 0)); $rest = array_values(array_filter($l['korrektur']['gruppen'], static fn(array $g): bool => $g['betrag'] <= 0)); foreach (['korrektur' => $rest, 'plus' => $plus] as $n => $m) $l[$n] = ['n' => array_sum(array_column($m, 'n')), 'betrag' => array_sum(array_column($m, 'betrag')), 'gruppen' => $m] + $l['korrektur']; }
        foreach (['fehler' => 'Nicht bezahlt', 'zurueck' => 'Zurückgehalten', 'korrektur' => 'Nachträglich korrigiert', 'plus' => 'Nachträglich bezahlt'] as $art => $titel) {
            if (!isset($l[$art]) || $l[$art]['n'] === 0) continue;
            $o .= '<h4>' . $titel . ': ' . Zahl::tausend($l[$art]['n']) . ', zusammen ' . self::cent($l[$art]['betrag']) . '</h4><ul class="aw-gruende">';
            foreach ($l[$art]['gruppen'] as $g) $o .= '<li><b>' . Zahl::tausend($g['n']) . ' ×</b> ' . self::h(($g['l'] === '' ? 'andere Leistung' : BescheidWerte::name($g['l'], $x)) . ': ' . ($gruende[$g['g']] ?? 'anderer Grund')) . ' <span class="muted">' . self::cent($g['betrag']) . '</span></li>';
            $o .= '</ul>';
        }
        if ($o === '') return '';
        $s = array_unique(array_merge(...array_values(array_column($l, 'seiten')))); sort($s); $n = count($s); $t = $n === 1 ? 'Seite ' . $s[0] : ($s === range($s[0], $s[$n - 1]) ? 'Seite ' . $s[0] . ' bis ' . $s[$n - 1] : 'Seiten ' . implode(', ', $s));
        return '<h3>' . (array_sum(array_column(array_diff_key($l, ['plus' => 1]), 'n')) > 0 ? 'Beanstandete Leistungen' : 'Korrekturen') . '</h3>' . $o . (in_array(false, array_column($l, 'sicher'), true) ? '<p class="aw-hin">Nicht jede Zeile ließ sich lesen. Die Anzahl kann höher sein.</p>' : '') . '<p class="muted">Welche Patienten es sind, steht im Nachweis selbst (' . $t . ').' . (($z['n'] ?? 0) > 0 ? ' Bei abgelehnten Leistungen mit Wert gibt es dazu eine Aufgabe unter Patienten, Nachmelden.' : '') . '</p>' . (($f = NachmeldenAnsicht::nichtGefunden($z)) === '' ? '' : '<p class="aw-hin">' . $f . '</p>');
    }

    /** @param list<array<string,mixed>> $l */
    private static function tabelle(array $l, bool $honorar): string {
        $kopf = '<thead><tr><th scope="col">' . ($honorar ? 'Ziffer' : 'Leistung') . '</th><th scope="col">Bescheid</th><th scope="col"></th>' . ($honorar ? '<th scope="col">ausgezahlt</th>' : '') . '<th scope="col">Praxisherz</th><th scope="col"></th><th scope="col">Unterschied</th></tr></thead>';
        $n = static fn(?int $x): string => $x === null ? '–' : Zahl::tausend($x);
        $zeile = static function (array $z) use ($honorar, $n): string {
            $u = $z['betrag'] === null || $z['eigen'] === null ? null : $z['betrag'] - $z['eigen'];
            return '<tr><th scope="row">' . self::h($z['name']) . '</th><td data-l="Bescheid, Anzahl">' . $n($z['n']) . '</td><td data-l="Bescheid">' . self::euro($z['betrag']) . '</td>' . ($honorar ? '<td data-l="ausgezahlt">' . self::euro($z['honorar']) . '</td>' : '') . '<td data-l="Praxisherz, Anzahl">' . $n($z['en']) . '</td><td data-l="Praxisherz">' . self::euro($z['eigen']) . '</td><td data-l="Unterschied">'
                . ($u === null ? '–' : (abs($u) < Zahl::EURO / 200 ? 'gleich' : '<strong>' . ($u > 0 ? '+' : '') . Zahl::euro($u) . '</strong>')) . '</td></tr>';
        };
        if (!$l) return '<p class="muted">Keine Zeilen.</p>';
        $tab = static fn(array $m): string => '<div class="aw-rolle"><table class="aw-besch' . ($honorar ? ' aw-honorar' : '') . '">' . $kopf . '<tbody>' . str_replace('">–</td>', '" class="leer">–</td>', implode('', array_map($zeile, $m))) . '</tbody></table></div>';
        return $tab(array_slice($l, 0, self::ZEILEN)) . (count($l) > self::ZEILEN ? '<details class="aw-mehr"><summary>' . (count($l) - self::ZEILEN) . ' weitere</summary>' . $tab(array_slice($l, self::ZEILEN)) . '</details>' : '');
    }

    // ---- KV
    /** Warnungen; bei mehreren Betriebsstätten je Bescheid und dazu die einzelnen */
    private static function mehrere(array $b): string { return isset($b['teile']) ? '<p>' . self::anzahl($b['teile']) . ', zusammengezählt.</p>' . implode('', array_map(self::warnungVon(...), $b['teile'])) . self::teile($b['teile']) : self::warnung($b['daten']); }
    private static function summen(array $d): string {
        if (!$d['summen']) return ''; $x = Regelwerk::bescheid()['honorar']['summen'] ?? [];
        $o = '<div class="aw-rolle"><table class="aw-besch"><thead><tr><th scope="col">Kostenträger</th><th scope="col">Fälle</th><th scope="col">Honorar</th></tr></thead><tbody>';
        foreach ($d['summen'] as $n => [$f, $c]) $o .= '<tr' . (in_array($n, ['gkv', 'gesamt'], true) ? ' class="aw-summe"' : '') . '><th scope="row">' . self::h($x[$n] ?? '') . '</th><td data-l="Fälle">' . Zahl::tausend($f) . '</td><td data-l="Honorar">' . self::cent($c) . '</td></tr>';
        return $o . '</tbody></table></div>';
    }
    private static function honorar(array $b, ?Zuschlaege $z): string {
        $d = $b['daten']; $x = Regelwerk::bescheid()['honorar'] ?? null; if ($x === null) return '';
        $o = '<section class="card" id="honorar"><h2>KV: ' . self::h($x['titel']) . '</h2>' . self::mehrere($b);
        $o .= self::summen($d);
        if ($d['mit_honorar'] !== null) $o .= '<p>' . Zahl::tausend($d['mit_honorar']) . ' Fälle mit Honorar' . ($d['fallwert'] === null ? '' : ', Fallwert ' . self::cent($d['fallwert'])) . '.' . (isset($z?->ergebnis['kv']['faelle']['n']) ? ' <span class="muted">Praxisherz rechnet mit ' . Zahl::tausend($z->ergebnis['kv']['faelle']['n']) . ' Fällen.</span>' : '') . '</p>';
        $o .= self::quoten($d['quoten'], $x['arten']);
        foreach (['gkv', 'sonst'] as $n) if (isset($d['gop'][$n])) {
            $t = self::tabelle(BescheidWerte::kv($d['gop'][$n], $z, $n === 'gkv', $d['unbekannt'][$n] ?? null), true);
            $o .= $n === 'gkv' ? '<h3>Je Ziffer, gesetzliche Kassen</h3><p class="muted">Der größte Unterschied steht oben. „Bescheid“ ist der Gesamtbetrag vor der Quotierung, „ausgezahlt“ das Honorar danach. Ob Ihre Statistik auch „' . self::h($x['summen']['sonst']) . '“ enthält, ist nicht geklärt; dann ist „Praxisherz“ etwas zu hoch.</p>' . $t : '<details class="aw-mehr"><summary>Je Ziffer, ' . self::h($x['summen']['sonst']) . '</summary>' . $t . '</details>';
        }
        return $o . '</section>';
    }
    private static function quoten(array $l, array $arten): string {
        if (!$l) return '';
        $satz = static fn(int $w): string => str_replace('.', ',', number_format($w / 10000, 2)) . "\u{A0}%"; $li = static fn(array $m): string => '<ul class="aw-gruende">' . implode('', array_map(static fn(array $x): string => '<li>' . self::h($arten[$x[0]] ?? '') . ' <b>' . $satz($x[2]) . '</b></li>', $m)) . '</ul>';
        [$weniger, $voll] = [array_values(array_filter($l, static fn(array $x): bool => $x[2] < 1_000_000)), array_values(array_filter($l, static fn(array $x): bool => $x[2] >= 1_000_000))]; usort($weniger, static fn(array $a, array $b): int => $a[2] <=> $b[2]);
        return '<h3>Auszahlungsquoten für Hausärzte</h3>' . ($weniger ? '<p>Nicht voll ausgezahlt wurden:</p>' . $li($weniger) : '<p>Alles wurde voll ausgezahlt.</p>') . ($voll ? '<details class="aw-mehr"><summary>' . count($voll) . ' Leistungsarten zu 100 % oder mehr</summary>' . $li($voll) . '</details>' : '');
    }
    /** Richtigstellungsmitteilung: je Regel eine Zeile, nach Art, der größte Betrag zuerst. Enthält keine Angaben zu Patienten. */
    private static function richtig(array $b): string {
        $d = $b['daten']; $o = '<section class="card" id="richtig"><h2>KV: Richtigstellungsmitteilung</h2>' . ($d['fehler'] === [] || isset($b['teile']) ? '' : '<p class="aw-laufend aw-warnung" role="note">' . self::ico('warnung') . '<span><strong>Die Summen gehen nicht auf.</strong> Es geht um ' . implode(' und ', array_intersect_key(BescheidWerte::FEHLER, array_flip($d['fehler']))) . '. Bitte mit der Mitteilung vergleichen.</span></p>');
        if ($d['gesamt'] !== null) $o .= '<p>Zusammen <strong>' . ($d['gesamt'] > 0 ? '+' : '') . self::cent($d['gesamt']) . '</strong>. <span class="muted">Beträge nach der Gebührenordnung, ausgezahlt wird nach den Regeln der KV.</span></p>';
        if (self::$r['patienten'] && ($n = Nachmelden::offen()) > 0) $o .= '<p><a class="button secondary" href="' . self::a('/patienten/nachmelden') . '">Nachmelden und prüfen (' . Zahl::tausend($n) . ')</a></p>';
        if (($f = NachmeldenAnsicht::nichtGefunden($d['zuordnung'] ?? null)) !== '') $o .= '<p class="aw-hin">' . $f . '</p>';
        if (isset($b['teile'])) $o .= self::mehrere($b);
        foreach (['weg' => 'Gestrichen', 'ersetzt' => 'Ersetzt', 'dazu' => 'Von der KV zugesetzt', 'andere' => 'Andere Regeln'] as $art => $titel) {
            $l = array_values(array_filter($d['regeln'], static fn(array $r): bool => $r['art'] === $art)); if (!$l) continue;
            usort($l, static fn(array $x, array $y): int => [abs($y['s'] ?? 0), $x['k']] <=> [abs($x['s'] ?? 0), $y['k']]); $reihen = array_map(self::regel(...), $l); $auf = $art === 'weg' || $art === 'ersetzt';
            $o .= '<details class="aw-mehr"' . ($auf ? ' open' : '') . '><summary><strong>' . $titel . '</strong>: ' . (count($l) === 1 ? 'eine Regel' : count($l) . ' Regeln') . ', ' . self::cent(array_sum(array_column($l, 's'))) . '</summary>' . implode('', $reihen) . '</details>';
        }
        if (($n = array_sum($d['gestrichen'])) > 0) {
            $k = []; foreach ($d['gestrichen'] as $name => $m) $k[] = $m . ' × ' . ($name === '' ? 'andere Kasse' : self::h((string)$name));
            $o .= '<h3>Ganz gestrichen</h3><p>Bei ' . ($n === 1 ? 'einem Fall' : Zahl::tausend($n) . ' Fällen') . ' hat die KV alle Leistungen gestrichen: ' . implode(', ', $k) . '.</p>';
        }
        if ($d['faelle']) {
            $x = Regelwerk::bescheid()['richtig']['faelle'] ?? []; $o .= '<details class="aw-mehr"><summary>Fallzahlen</summary><table class="aw-aerzte aw-rechnung"><tbody>';
            foreach ($x as $id => $t) if (isset($d['faelle'][$id])) $o .= '<tr><td>' . self::h($t) . '</td><td class="z">' . Zahl::tausend($d['faelle'][$id]) . '</td></tr>';
            $o .= '</tbody></table></details>';
        }
        return $o . '</section>';
    }
    private static function regel(array $r): string {
        $z = []; foreach ($r['gop'] as $g => [$n, $c]) { $g = (string)$g; $z[] = ($g[0] === '+' ? '+' : '−') . ' ' . substr($g, 1) . ' (' . Zahl::tausend($n) . ' ×)' . ($c === null || $c === 0 ? '' : ' ' . self::cent($c)); }
        return '<div class="aw-punkt"><details class="aw-hz"><summary>' . ($r['hzv'] ? '<span class="tag warn">HZV</span>' : '') . '<span class="aw-z">' . self::h($r['k']) . '</span><span class="aw-ftext">' . self::h(mb_strlen($r['t']) > 90 ? mb_substr($r['t'], 0, 88) . ' …' : ($r['t'] === '' ? 'ohne Text' : $r['t'])) . '</span></summary><div class="aw-mehr"><p>' . self::h($r['t']) . '</p>' . ($z ? '<p class="muted">' . self::h(implode(', ', $z)) . '</p>' : '') . '</div></details>'
            . '<div class="aw-tun"><span class="muted">' . ($r['n'] === null ? '' : ($r['n'] === 1 ? 'ein Patient' : Zahl::tausend($r['n']) . ' Patienten')) . '</span> <strong>' . ($r['s'] === null ? '–' : self::cent($r['s'])) . '</strong></div></div>';
    }
    private static function hoechst(array $d): string {
        $pkt = static fn(int $n): string => number_format($n / 10, 1, ',', '.') . ' Punkte'; $o = '<table class="aw-aerzte aw-rechnung"><tbody>';
        foreach (['Fälle mit dem Zuschlag' => Zahl::tausend($d['n']), 'Abgerechnet' => $pkt($d['punkte']), 'Fälle aus Selektivverträgen, die den Höchstwert senken' => Zahl::tausend($d['selektiv']), 'Höchstwert der Praxis' => $pkt($d['hoechst'])] + ($d['quote'] === null ? [] : ['Davon bezahlt' => self::satz($d['quote'])]) as $n => $w) $o .= '<tr><td>' . $n . '</td><td class="z">' . $w . '</td></tr>';
        return $o . '</tbody></table>';
    }
    private static function napa(array $b, ?Zuschlaege $z): string {
        $d = $b['daten']; $p = Regelwerk::bescheid()['napa']['posten'] ?? ''; $e = null; foreach ($z?->ergebnis['kv']['posten'] ?? [] as $x) if ($x['id'] === $p) $e = $x;
        $pkt = static fn(int $n): string => number_format($n / 10, 1, ',', '.') . ' Punkte';
        $o = '<section class="card" id="napa"><h2>KV: Zuschlag ' . self::h($p) . '</h2>' . self::mehrere($b) . self::hoechst($d);
        return $o . ($e === null ? '<p class="muted">Praxisherz rechnet diesen Zuschlag für das Quartal nicht.</p>' : '<p><strong>Praxisherz rechnet:</strong> ' . ($e['punkte'] === null ? '' : $pkt((int)round($e['punkte'] * 10)) . ', ') . Zahl::euro($e['betrag']) . '. <span class="muted">' . self::h(implode(' ', $e['weg'])) . '</span></p>') . '</section>';
    }
}
