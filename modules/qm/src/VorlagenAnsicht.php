<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** T2med-Vorlagen: Platzhalter suchen und kopieren, Vorlagen aus Bausteinen bauen, fertige Vorlagen prüfen. */
final class VorlagenAnsicht {
    private static function darf(): bool { return !empty(Ansicht::$r['schreiben']); }

    private static function kopieren(string $code): string { return '<button type="button" class="secondary small mit-icon" data-copy="' . qm_h($code) . '">' . Ansicht::sym('kopieren') . '<span data-copy-text>Kopieren</span></button>'; }

    // ---- Platzhalter --------------------------------------------------------------------------------------------------------

    public static function platzhalter(array $q, string $meldung): string {
        $suche = is_string($q['q'] ?? null) ? mb_substr(trim($q['q']), 0, 60) : '';
        $g = is_string($q['g'] ?? null) && isset(Platzhalter::GRUPPEN[$q['g']]) ? $q['g'] : 'Patient';
        $links = '<aside class="vg-spalte"><form method="get" action="' . qm_h(Ansicht::u('/vorlagen')) . '" role="search"><input type="search" name="q" maxlength="60" value="' . qm_h($suche) . '" placeholder="Platzhalter suchen" aria-label="Platzhalter suchen"></form><div class="vg-liste">';
        foreach (Platzhalter::GRUPPEN as $n => [$text]) $links .= Bau::zeile(Ansicht::u('/vorlagen', ['g' => $n]), 'grau', $n, explode('. ', $text)[0], $suche === '' && $n === $g);
        $liste = Platzhalter::alle($suche === '' ? $g : '');
        if ($suche !== '') {
            $worte = preg_split('/\s+/u', mb_strtolower($suche)) ?: [];
            $liste = array_values(array_filter($liste, static function (array $a) use ($worte): bool {
                $wo = mb_strtolower($a['code'] . ' ' . $a['text'] . ' ' . $a['tabelle'] . ' ' . Platzhalter::GRUPPEN[$a['gruppe']][0]);
                foreach ($worte as $w) if (!str_contains($wo, $w)) return false;
                return true;
            }));
        }
        $rechts = '<section class="card"><div class="qm-bf-kopf"><h2>' . qm_h($suche === '' ? $g : 'Suche: ' . $suche) . '</h2><a class="button secondary small mit-icon" href="' . qm_h(Ansicht::u('/vorlagen/testseite.odt', $suche === '' ? ['g' => $g] : [])) . '">' . Ansicht::sym('export') . ($suche === '' ? 'Testseite dieser Gruppe' : 'Testseite mit allen') . '</a></div>'
            . ($suche === '' ? '<p class="muted">' . qm_h(Platzhalter::GRUPPEN[$g][0]) . '</p>' : '');
        if (!$liste) $rechts .= '<p class="muted leerstand">Kein Platzhalter passt dazu.</p>';
        else {
            $rechts .= '<table class="qm-tabelle qm-platzhalter"><thead><tr><th>Platzhalter</th><th>Bedeutung</th><th></th></tr></thead><tbody>';
            foreach ($liste as $a) {
                $mehr = '';
                foreach ($a['parameter'] as $k => $art) $mehr .= '<li><code>' . qm_h($k) . '</code> ' . qm_h((Platzhalter::PARAMETER[$k] ?? '') . ' (' . Platzhalter::werte($art) . ')') . '</li>';
                $rechts .= '<tr><td data-t="Platzhalter"><code>' . qm_h($a['code']) . '</code></td><td data-t="Bedeutung">' . qm_h($a['text']) . ($a['tabelle'] !== '' ? '<br><small class="muted">braucht eine Tabelle „' . qm_h($a['tabelle']) . '“ mit ' . $a['spalten'] . ($a['spalten'] === 1 ? ' Spalte' : ' Spalten') . '</small>' : '')
                    . ($mehr !== '' ? '<details class="fe-mehr"><summary>Angaben in der Klammer</summary><ul class="qm-angaben">' . $mehr . '</ul></details>' : '') . '</td><td>' . self::kopieren($a['code']) . '</td></tr>';
            }
            $rechts .= '</tbody></table>';
        }
        $rechts .= '</section><section class="card"><h2>Testseite</h2><p>Eine Vorlage mit allen Platzhaltern. In T2med als Vorlage laden, bei einem Testpatienten öffnen und ansehen, was leer bleibt.</p><p class="muted">Nicht bei echten Patienten öffnen: Die Seite zeigt sonst sehr viele Patientendaten auf einmal. Mit echtem T2med ist die Liste noch nicht geprüft.</p>'
            . '<a class="button secondary mit-icon" href="' . qm_h(Ansicht::u('/vorlagen/testseite.odt')) . '">' . Ansicht::sym('export') . 'Testseite herunterladen</a></section>';
        return '<div class="qm fe">' . Ansicht::seitenkopf('platzhalter', 'QM', 'T2med-Vorlagen') . $meldung . Bau::raster($links . '</div></aside>', $rechts, $suche !== '' || isset($q['g'])) . '</div>';
    }

    // ---- Vorlagen aus Bausteinen --------------------------------------------------------------------------------------------

    /** Entwürfe sieht nur, wer schreiben oder vidieren darf. */
    public static function sichtbar(array $v): bool { return (int)$v['frei_am'] > 0 || self::darf() || !empty(Ansicht::$r['vidieren']); }

    public static function briefe(array $q, string $meldung): string {
        $liste = array_values(array_filter(Vorlagen::liste(), self::sichtbar(...)));
        $v = is_string($q['v'] ?? null) && ctype_digit($q['v']) ? (array_values(array_filter($liste, static fn(array $x): bool => (int)$x['id'] === (int)$q['v']))[0] ?? null) : null;
        $fehlt = isset($q['v']) && !$v;
        $neu = self::darf() && ($q['neu'] ?? '') === '1';
        if (!$v && !$fehlt && !$neu) $v = $liste[0] ?? null;
        $links = '<aside class="vg-spalte">' . Bau::spaltenkopf('Vorlagen', self::darf() ? Ansicht::u('/vorlagen/briefe', ['neu' => '1']) : '', 'Vorlage anlegen') . ($liste ? '<div class="vg-liste">' : '<p class="vg-leer">Noch keine Vorlagen.</p>');
        foreach ($liste as $z) $links .= Bau::zeile(Ansicht::u('/vorlagen/briefe', ['v' => $z['id']]), (int)$z['frei_am'] > 0 ? 'gruen' : 'gelb', $z['titel'], 'geändert ' . Ansicht::d((int)$z['geaendert']), $v && !$neu && $v['id'] === $z['id'], (int)$z['frei_am'] > 0 ? '' : Ansicht::tag('Entwurf', 'warn'));
        $links .= ($liste ? '</div>' : '') . '</aside>';
        if ($neu) $rechts = self::neu();
        elseif ($v) $rechts = self::darf() && ($q['aendern'] ?? '') === '1' ? self::formular($v) : self::vorlage($v);
        else $rechts = '<section class="card">' . \PraxisherzModul::leer('dokument', $fehlt ? 'Die Vorlage gibt es nicht mehr.' : 'Briefvorlagen für T2med aus fertigen Bausteinen, mit geprüften Platzhaltern.', !$fehlt && self::darf() ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/vorlagen/briefe', ['neu' => '1'])) . '">' . Ansicht::sym('plus') . 'Vorlage anlegen</a>' : '') . '</section>';
        return '<div class="qm fe">' . Ansicht::seitenkopf('briefe', 'QM', 'T2med-Vorlagen') . $meldung . Bau::raster($links, $rechts, $neu || isset($q['v'])) . '</div>';
    }

    private static function neu(): string {
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/vorlagen/briefe', ['neu' => '1']), 'vorl-neu', [], '<h2>Neue Vorlage</h2><div class="qm-felder"><label>Name<input name="titel" maxlength="120" required></label><label>Anfangen mit<select name="anfang">' . Bau::wahl(array_map(static fn(array $a): string => $a[0], Vorlagen::ANFANG), 'arzt') . '</select></label></div>'
            . '<div class="actions"><button>Anlegen</button><a class="button secondary" href="' . qm_h(Ansicht::u('/vorlagen/briefe')) . '">Abbrechen</a></div>') . '</section>';
    }

    private static function vorlage(array $v): string {
        $hier = Ansicht::u('/vorlagen/briefe', ['v' => $v['id']]);
        $frei = (int)$v['frei_am'] > 0;
        $e = Vorlagen::pruefung($v);
        $err = (bool)array_filter($e['funde'], static fn(array $f): bool => $f['stufe'] === 'err');
        $knoepfe = Bau::ib(Ansicht::u('/vorlagen/odt', ['v' => $v['id']]), 'export', 'Als ODT herunterladen', $frei ? 'haupt' : '') . (self::darf() ? Bau::ib(Ansicht::u('/vorlagen/briefe', ['v' => $v['id'], 'aendern' => '1']), 'bearbeiten', 'Bearbeiten') . Bau::loeschen(Ansicht::u('/vorlagen/briefe'), 'vorl-loeschen', ['v' => $v['id']], 'Vorlage löschen?') : '');
        $o = '<section class="card"><div class="fe-kopf"><span class="vg-marken">' . Ansicht::tag($frei ? 'Freigegeben' : 'Entwurf', $frei ? 'ok' : 'warn') . '</span><span class="qm-bf-aktionen">' . $knoepfe . '</span></div><h2 class="fe-text">' . qm_h($v['titel']) . '</h2>'
            . '<p class="muted">' . ($frei ? 'Freigegeben am ' . Ansicht::d((int)$v['frei_am']) . ' von ' . qm_h($v['frei_name']) . '. ' : '') . 'Zuletzt geändert am ' . Ansicht::d((int)$v['geaendert']) . ' von ' . qm_h($v['geaendert_von']) . '.</p><div class="qm-blatt">';
        foreach ($v['bausteine'] as ['art' => $art, 'text' => $text]) { $t = Vorlagen::BAUSTEINE[$art][1] !== '' ? $text : Vorlagen::inhalt($art); $o .= '<div><small class="muted">' . qm_h(Vorlagen::BAUSTEINE[$art][0]) . '</small><p>' . (Bau::text($t) ?: '<span class="muted">leer</span>') . '</p></div>'; }
        if (!$v['bausteine']) $o .= '<p class="muted leerstand">Noch keine Bausteine.</p>';
        $o .= '</div>' . self::ergebnis($e);
        if (!$frei && $v['bausteine'] && !$err && !empty(Ansicht::$r['vidieren'])) $o .= '<div class="actions">' . Bau::knopf($hier, 'vorl-frei', ['v' => $v['id'], 'stand' => Vorlagen::stand($v)], 'Freigeben', 'haken', 'primary') . '</div>';
        return $o . '</section>';
    }

    private static function formular(array $v): string {
        // Der erste Absendeknopf ist unsichtbar und speichert nur: Enter in einem Feld soll keinen Baustein verschieben.
        $o = '<button name="tun" value="speichern" class="qm-unsichtbar" tabindex="-1" aria-hidden="true">Speichern</button><label>Name<input name="titel" maxlength="120" required value="' . qm_h($v['titel']) . '"></label><ol class="qm-bausteine">';
        $n = count($v['bausteine']);
        $knopf = static fn(string $tun, string $symbol, string $titel, string $klasse = '', bool $aus = false): string => '<button class="ib' . $klasse . '" name="tun" value="' . $tun . '" title="' . qm_h($titel) . '" aria-label="' . qm_h($titel) . '"' . ($aus ? ' disabled' : '') . '>' . Ansicht::sym($symbol) . '</button>';
        foreach ($v['bausteine'] as $i => ['art' => $art, 'text' => $text]) {
            [$name, $feld] = Vorlagen::BAUSTEINE[$art];
            $o .= '<li><div class="qm-bf-kopf"><strong>' . qm_h($name) . '</strong><span class="qm-bf-aktionen">' . $knopf('hoch-' . $i, 'hoch', $name . ' nach oben', '', $i === 0) . $knopf('runter-' . $i, 'runter', $name . ' nach unten', '', $i === $n - 1) . $knopf('weg-' . $i, 'schliessen', $name . ' entfernen') . '</span></div><input type="hidden" name="b[' . $i . '][art]" value="' . $art . '">'
                . match ($feld) { 'zeile' => '<input name="b[' . $i . '][text]" maxlength="500" aria-label="' . qm_h($name) . '" value="' . qm_h($text) . '">', 'mehrzeilig' => '<textarea name="b[' . $i . '][text]" rows="5" maxlength="5000" aria-label="' . qm_h($name) . '">' . qm_h($text) . '</textarea>', default => '<p class="muted qm-frei">' . Bau::text(Vorlagen::inhalt($art)) . '</p>' } . '</li>';
        }
        $o .= '</ol><fieldset class="qm-risiko"><legend>Baustein ergänzen</legend><div class="vg-chips fe-chips">';
        foreach (Vorlagen::BAUSTEINE as $art => [$name]) $o .= '<button class="vg-chip" name="tun" value="neu-' . $art . '">' . Ansicht::sym('plus') . qm_h($name) . '</button>';
        $o .= '</div></fieldset><p class="muted fe-klein">In Texte passen Platzhalter aus der Liste. <a href="' . qm_h(Ansicht::u('/vorlagen')) . '" target="_blank" rel="noopener">Liste öffnen</a></p>'
            . '<div class="actions"><button name="tun" value="fertig" class="primary">Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/vorlagen/briefe', ['v' => $v['id']])) . '">Zurück</a></div>';
        return '<section class="card fe-formular"><h2>Vorlage bearbeiten</h2>' . Bau::form(Ansicht::u('/vorlagen/briefe', ['v' => $v['id'], 'aendern' => '1']), 'vorl-speichern', ['v' => $v['id'], 'stand' => Vorlagen::stand($v)], $o) . '</section>';
    }

    // ---- Prüfen -------------------------------------------------------------------------------------------------------------

    public static function pruefen(string $meldung): string {
        return '<div class="qm fe">' . Ansicht::seitenkopf('pruefen', 'QM', 'T2med-Vorlagen') . $meldung . '<section class="card" data-qm-pruefen><h2>Vorlage prüfen</h2><p>Findet Tippfehler in Platzhaltern, fehlende Tabellen und falsche Angaben. Nichts wird gespeichert.</p>'
            . '<label class="ks-hinein qm-hoch">' . Ansicht::sym('import') . '<span><span data-ks-stand><u>ODT-Datei wählen</u> oder hierher ziehen</span><small>bis 7 MB; DOC und DOCX zuerst in LibreOffice als ODT speichern</small></span><input type="file" accept=".odt,.ott" aria-label="ODT-Datei wählen"></label>'
            . '<label>oder Text einfügen<textarea rows="5" maxlength="100000" data-nicht-merken placeholder="${Patient.vorname}"></textarea></label><button type="button" class="secondary mit-icon">' . Ansicht::sym('haken') . 'Text prüfen</button><p class="muted fe-klein">Bitte die leere Vorlage nehmen, keinen fertigen Brief mit Patientendaten.</p><div data-qm-ergebnis role="status"></div></section></div>';
    }

    /** Ergebnis der Prüfung als HTML. */
    public static function ergebnis(array $e): string {
        if ($e['zahl'] === 0 && !$e['funde']) return '<p class="muted qm-pruefung">Kein Platzhalter gefunden.</p>';
        $zahl = $e['zahl'] . ($e['zahl'] === 1 ? ' Platzhalter' : ' Platzhalter');
        if (!$e['funde']) return '<p class="qm-geschafft qm-pruefung">' . Ansicht::sym('haken') . '<span>' . $zahl . ' geprüft, nichts gefunden. Ob T2med alles einsetzt, zeigt der Versuch mit einem Testpatienten.</span></p>';
        $o = '<div class="qm-pruefung"><h3>' . $zahl . ' geprüft, ' . (count($e['funde']) === 1 ? 'eine Stelle' : count($e['funde']) . ' Stellen') . ' ansehen</h3><ul class="fe-punkte">';
        foreach (array_slice($e['funde'], 0, 100) as $f) $o .= '<li><div><code>' . qm_h($f['wo']) . '</code><br>' . Ansicht::tag($f['stufe'] === 'err' ? 'Fehler' : 'Hinweis', $f['stufe']) . ' ' . qm_h($f['text']) . ($f['statt'] !== '' ? '<br><small class="muted">Besser: <code>' . qm_h($f['statt']) . '</code></small>' : '') . '</div>' . ($f['statt'] !== '' ? self::kopieren($f['statt']) : '') . '</li>';
        return $o . '</ul></div>';
    }
}
