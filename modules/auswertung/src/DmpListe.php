<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Listen → „DMP ohne Termin“: einladen, anrufen oder in der Akte nachsehen. Gerechnet wird in Dmp; die Adresse der Liste heißt „ohne-termin“, damit dort nichts Medizinisches steht. */
final class DmpListe extends PatientenAnsicht {
    private const ZEIGEN = 200;
    private const ALT = 'Was seitdem dokumentiert wurde, fehlt hier noch. Bitte vor dem Einladen in der Akte nachsehen.';
    private const FELD = ['l' => 'ohne-termin'];

    public static function zahl(): int { return Dmp::zaehler(aw_modul()); }
    private static function name(string $prog): string { return $prog === Dmp::OHNE ? 'DMP' : (Ziffernsuche::DMP[$prog] ?? 'DMP'); }
    private static function mehr(int $n, string $eins, string $viele): string { return $n === 1 ? $eins : Zahl::tausend($n) . ' ' . $viele; }

    public static function zeigen(\PraxisherzModul $k): string {
        $q = Quartal::laufend(); $r = Dmp::rechnen($k); [$l, $weg] = Auslassen::$auch ? [$r['offen'], count(array_filter($r['offen'], static fn(array $z): bool => $z['raus']))] : [array_values(array_filter($r['offen'], static fn(array $z): bool => !$z['raus'])), count(array_filter($r['offen'], static fn(array $z): bool => $z['raus']))];
        $feld = self::FELD + (Auslassen::$auch ? ['aus' => '1'] : []); $u = static fn(string $wo, array $x = []): string => self::a($wo . '?' . http_build_query($x + self::FELD)); $kann = Uebergabe::darf($k) && Uebergabe::zweck($k, 'dmp') !== null;
        $frist = array_values(array_filter(Regelwerk::dmpFristen($q), static fn(array $f): bool => $f['id'] === 'puenktlich'))[0] ?? null;
        $o = '<div class="kartenkopf"><h2>DMP ohne Termin</h2>' . \PraxisherzModul::hilfe("Hier steht, wer in den letzten vier Quartalen eine DMP-Dokumentation hatte, in diesem Quartal aber noch keine und auch keinen Termin bis zum Quartalsende.\n\nPraxisherz geht von einer Dokumentation in jedem Quartal aus. Ist jedes 2. Quartal vereinbart, stellen Sie das je Patient um. Den vereinbarten Abstand liefert T2med hier nicht mit."
            . ($frist !== null ? "\n\nFrist laut KV für dieses Quartal: " . $frist['name'] . ', also bis ' . Quartal::tag(Regelwerk::fristTag($frist, $q)) . '. ' . ($frist['hinweis'] ?? '') : '') . "\n\nHat jemand einen Termin oder eine Dokumentation, verschwindet er mit der nächsten Sicherung von selbst.") . '</div>' . self::termine();
        if ($r['dmp'] === 0) return $o . \PraxisherzModul::leer('info', 'In der Sicherung steht bisher niemand mit einer DMP-Dokumentation aus den letzten vier Quartalen.');
        if (Sicherung::tag((string)Patienten::stand()['stand']) < Quartal::beginn($q)) $o .= '<p class="aw-laufend" role="note">' . self::ico('warnung') . '<span><strong>Die Sicherung ist noch vom ' . Quartal::tag(Sicherung::tag((string)Patienten::stand()['stand'])) . '.</strong> ' . self::ALT . '</span></p>';
        $o .= self::ergebnis($k) . Auslassen::satz($weg, $u('/patienten/listen', Auslassen::$auch ? [] : ['aus' => '1']));
        if ($l) {
            $n = count($l); $eilig = count(array_filter($l, static fn(array $z): bool => $z['dringend']));
            $o .= '<p>' . self::mehr($n, 'Ein Patient ist', 'Patienten sind') . ' in diesem Quartal noch dran' . ($eilig > 0 ? ', ' . ($eilig === $n && $n === 1 ? 'schon seit einem früheren Quartal' : Zahl::tausend($eilig) . ' davon schon seit einem früheren Quartal') : '') . '.' . ($kann ? ' Geben Sie sie einzeln weiter oder haken Sie mehrere an, dann stehen die Knöpfe unten im Bild.' : '') . '</p>'
                . '<p class="aw-raus"><button type="button" class="secondary mit-icon" data-print>' . self::ico('drucken') . 'Drucken</button> <a class="button secondary mit-icon" href="' . $u('/patienten/ohne-termin.csv', Auslassen::$auch ? ['aus' => '1'] : []) . '" download>' . self::ico('export') . 'Als Tabelle (CSV)</a></p>'
                . ($n > self::ZEIGEN ? '<p class="muted aw-treffer">Die ersten ' . self::ZEIGEN . '. Alle stehen in der CSV-Datei.</p>' : '') . self::tabelle($k, array_slice($l, 0, self::ZEIGEN), $feld, $kann ? 'wahl' : '');
            $o .= $kann ? '<div class="aw-kein-druck aw-leiste" data-meldung-hier>' . self::form('dmp-weiter', $feld, '<button class="primary" name="ziel" value="beide">Einladen oder anrufen</button><button class="secondary" name="ziel" value="anruf">Nur anrufen</button><span class="muted" data-aw-angehakt role="status"></span>', 'aw-sform aw-uebergabe', ' id="aw-uebergabe"')
                . '</div><div class="aw-kein-druck"><div class="hilfe-zeile muted"><span>Gilt für die Angehakten.</span>' . \PraxisherzModul::hilfe("„Einladen“ und „Einladen oder anrufen“: Wer Erinnerungen zugestimmt hat und E-Mail oder Handynummer hat, wird unter Praxis → Recall vorgemerkt. Alle anderen kommen dort auf die Liste „Bitte anrufen“.\n\nVormerken verschickt noch nichts, außer Sie haben den Anlass „DMP-Kontrolle“ dort auf „von selbst“ gestellt. In der Nachricht steht „Kontrolltermin“, solange Sie den Text dort nicht ändern.\n\nWer keine Erinnerungen möchte, kommt auf keine der beiden Listen und bleibt hier stehen.") . '</div></div>'
                : '<p class="muted aw-kein-druck">' . (Uebergabe::darf($k) ? 'Zum Einladen und Anrufen bitte zuerst Praxisherz aktualisieren.' : 'Einladen und auf die Anrufliste setzen kann, wer das Recht für den Recall hat.') . '</p>';
        } else $o .= \PraxisherzModul::leer('haken', $r['weiter'] ? 'Alle sind weitergegeben.' : 'Zurzeit ist niemand offen.');
        foreach (['weiter' => ['Schon weitergegeben', 'In diesem Quartal an den Recall gegeben: zum Einladen vorgemerkt oder auf der Anrufliste. Ob schon eine Nachricht hinausging, sehen Sie unter Praxis → Recall. Kommt es zu keinem Termin, holen Sie den Patienten hier zurück.'], 'naechstes' => ['Erst nächstes Quartal dran', 'Bei diesen Patienten haben Sie „jedes 2. Quartal“ gewählt.'], 'weg' => ['Ausgeblendet', 'Von Hand erledigt oder nicht mehr im Programm.']] as $g => [$t, $satz]) {
            $m = array_values(array_filter($r[$g], static fn(array $z): bool => !$z['raus'] || Auslassen::$auch)); if (!$m) continue;
            $o .= '<details class="how aw-kein-druck"><summary>' . $t . ' (' . Zahl::tausend(count($m)) . ')</summary><p class="muted">' . $satz . '</p>' . self::tabelle($k, array_slice($m, 0, self::ZEIGEN), $feld, $g) . (count($m) > self::ZEIGEN ? '<p class="muted">Die ersten ' . self::ZEIGEN . '.</p>' : '') . '</details>';
        }
        return $o . (Termine::t2med() ? '<p class="muted aw-stand">' . Termine::satz() . '</p>' : '');
    }
    /** Ohne Termine darf die Liste nicht „kein Termin“ behaupten */
    private static function termine(): string {
        $w = Dmp::ohneTermine(); if ($w === '') return '';
        return '<div class="aw-laufend" role="note">' . self::ico('warnung') . '<span><strong>Termine sind nicht bekannt.</strong> ' . ['aus' => 'Praxisherz liest sie nicht mit. ', 'neu' => 'Sie kommen mit der nächsten Sicherung. ', 'alt' => 'Die Sicherung ist älter als ' . Dmp::TERMINE_ALT . ' Tage. '][$w] . 'Bitte vor dem Einladen in T2med nachsehen, ob schon einer vergeben ist.</span>'
            . ($w === 'aus' && self::$r['admin'] ? '<a class="button secondary" href="' . self::a('/einstellungen#termine') . '">Termine einschalten</a>' : '') . '</div>';
    }
    /** Steht oben; nach einer Übergabe der Angehakten (oben=1) springt die Seite hierher */
    private static function ergebnis(\PraxisherzModul $k): string {
        $e = Dmp::ergebnis($k); if ($e === null) return '';
        $t = []; if ($e['vorgemerkt'] > 0) $t[] = Zahl::tausend($e['vorgemerkt']) . ' zum Einladen vorgemerkt'; if ($e['anruf'] > 0) $t[] = Zahl::tausend($e['anruf']) . ' auf der Anrufliste'; $rest = array_sum(array_diff_key($e['grund'], ['schon' => 1])); foreach ($e['grund'] as $g => $n) $t[] = Zahl::tausend($n) . ' ' . Uebergabe::GRUND[$g];
        if ($e['warten'] > 0) $t[] = self::mehr($e['warten'], 'einer wird', 'werden') . ($e['alt'] ? ' noch nicht übernommen. Bitte unter Praxis → Recall nachsehen' : ' gerade übernommen. Bitte in etwa einer Minute neu laden');
        return $t ? '<p class="aw-kein-druck"' . (($_GET['oben'] ?? '') === '1' ? ' data-stelle-neu' : '') . '><strong>Heute weitergegeben:</strong> ' . implode(', ', $t) . '.' . ($rest > 0 ? ' ' . self::mehr($rest, 'Einer kam nicht dazu und steht', 'kamen nicht dazu und stehen') . ' weiter in der Liste.' : '') . ' <a href="/verwaltung/recall">Zum Recall</a></p>' : '';
    }

    /** Was zu diesem Patienten zu sagen ist: nur, was bekannt ist */
    private static function satz(array $z): string {
        $s = []; if ($z['nicht']) $s[] = 'Kam weder in den Recall noch auf die Anrufliste. Bitte selbst klären.'; if ($z['dringend']) $s[] = 'Schon für das ' . Quartal::name($z['seit']) . ' fehlt eine Dokumentation.';
        if ($z['da'] !== '') $s[] = 'War am ' . Quartal::tag($z['da']) . ' da. Bitte die Dokumentation nachsehen.'; elseif ($z['tag'] !== '') $s[] = 'Kontakt am ' . Quartal::tag($z['tag']) . ', nicht sicher persönlich.'; elseif ($z['neu'] !== '') $s[] = 'Ob seit dem ' . Quartal::tag($z['neu']) . ' dokumentiert wurde, ist nicht bekannt.'; elseif ($z['war'] === '') $s[] = 'In diesem Quartal noch kein Kontakt.';
        if ($z['war'] !== '') $s[] = 'Hatte am ' . Quartal::tag($z['war']) . ' einen Termin. Ob es weitere gibt, zeigt erst die nächste Sicherung.';
        if ($z['termin'] !== '') $s[] = 'Nächster Termin erst am ' . Quartal::tag($z['termin']) . '.';
        return implode(' ', $s);
    }
    /** @param string $art wahl = mit Haken, '' = ohne Recht für den Recall, sonst die Gruppe (weiter | naechstes | weg) */
    private static function tabelle(\PraxisherzModul $k, array $l, array $feld, string $art): string {
        $namen = Personen::namen(array_column($l, 'nr')); $wahl = $art === 'wahl'; $offen = $wahl || $art === ''; $q = Quartal::laufend();
        $o = '<div class="aw-rolle"><table class="aw-tab aw-leute aw-chronik aw-ot"><thead><tr>' . ($wahl ? '<th class="aw-wahlfeld aw-kein-druck"><input type="checkbox" data-aw-alle aria-label="Alle anhaken"></th>' : '') . '<th>Patient</th><th>Letzte Dokumentation</th><th>Hinweis</th><th class="aw-kein-druck"><span class="sr-only">Schritte</span></th></tr></thead><tbody>';
        foreach ($l as $z) {
            $n = $z['kennung']; $p = $namen[$z['nr']] ?? null; $name = Personen::name($p, $n); $id = 'aw-d-' . $n; $f = $feld + ['p' => $n];
            $tun = static fn(string $was, string $prog, string $text, string $klasse = 'secondary'): string => '<button class="' . $klasse . '" name="tun" value="' . $was . ':' . $prog . '">' . $text . '</button>';
            $weiter = static fn(string $ziel, string $text, string $symbol): string => '<button class="secondary mit-icon" name="ziel" value="' . $ziel . '">' . self::ico($symbol) . $text . '</button>';
            // je Zeile möglichst wenige Formulare: Bei 200 Zeilen macht das am Handy Sekunden aus
            $merk = static fn(string $b): string => $b === '' ? '' : self::form('dmp-merken', $f, $b, 'inline'); $geben = static fn(string $b): string => self::form('dmp-weiter', $f, $b, 'inline');
            $da = $z['da'] !== '' || $z['war'] !== '' || $z['nicht']; $viele = count($z['prog']) + count($z['aus']) > 1; $raus = ''; $progs = ''; $abstand = '';
            foreach ($z['prog'] as $prog => [$wann, $zwei]) {
                $prog = (string)$prog; $frage = $offen && $prog === 'asthma' && !$zwei && $wann < $q;
                $progs .= '<div class="aw-otp"><strong>' . self::name($prog) . '</strong> ' . Quartal::name($wann) . ($zwei ? ' <span class="tag">jedes 2. Quartal</span>' : '') . ($frage ? '<span class="aw-kein-druck aw-otf"><small class="muted">Gut eingestellt? Jedes 2. Quartal genügt dann.</small>' . $merk($tun('zwei', $prog, 'Jedes 2. Quartal')) . '</span>' : '') . '</div>';
                if ($offen && $wann < $q) $raus .= $tun('raus', $prog, $viele ? self::name($prog) . ': nicht mehr im Programm' : 'Nicht mehr im Programm');
                if (!$frage) $abstand .= $tun($zwei ? 'eins' : 'zwei', $prog, self::name($prog) . ($zwei ? ': wieder jedes Quartal' : ': jedes 2. Quartal'));
            }
            foreach ($z['aus'] as $prog => $e) { $progs .= '<div class="aw-otp muted">' . self::name((string)$prog) . ' beendet (' . self::h($e['wer']) . ', ' . Quartal::tag(Quartal::tagVon($e['zeit'])) . ')</div>'; if ($offen) $raus .= $tun('drin', (string)$prog, self::name((string)$prog) . ': wieder im Programm'); }
            $kann = $wahl && !$z['raus']; $akte = $p === null ? '' : '<span class="zf-akte" data-pk-modul="auswertung" data-pk-csrf="' . self::h(self::$csrf) . '" data-pk-nummer="' . self::h($z['nr']) . '"><button type="button" class="ib pk-akte" title="Akte in T2med öffnen" aria-label="Akte von ' . self::h($name) . ' öffnen">' . self::ico('oeffnen') . '</button></span>';
            $menue = '<details class="aw-wahl"><summary class="ib" title="Mehr" aria-label="Mehr zu ' . self::h($name) . '">' . self::ico('mehr') . '</summary><div>' . $merk(($offen ? $tun('fertig', '', 'Erledigt für dieses Quartal') . $raus : '') . $abstand) . ($kann && $da ? $geben($weiter('beide', 'Trotzdem einladen', 'senden') . $weiter('anruf', 'Trotzdem anrufen', 'anruf')) : '') . '</div></details>';
            $m = $z['merk']; $stand = match ($art) {
                'weiter' => 'Am ' . Quartal::tag(Quartal::tagVon($m['weiter']['zeit'])) . ' ' . Dmp::ZIELE[$m['weiter']['ziel']] . ' (' . $m['weiter']['wer'] . '). ',
                'weg' => $z['letzte'] === '' ? 'Nicht mehr im Programm.' : 'Erledigt für dieses Quartal (' . $m['fertig']['wer'] . ', ' . Quartal::tag(Quartal::tagVon($m['fertig']['zeit'])) . ').', default => '' };
            $hin = $art === 'weg' ? $stand : ($art === 'naechstes' ? 'Dran im ' . Quartal::name(min(array_column($z['prog'], 2))) . '.' : $stand . self::satz($z));
            $schritte = $kann && !$da ? $geben($weiter('beide', 'Einladen', 'senden') . $weiter('anruf', 'Anrufen', 'anruf')) : '';
            if (in_array($art, ['weiter', 'weg'], true)) $schritte = $merk($tun('wieder', '', 'Wieder in die Liste')); $af = $offen ? self::aufgabe($k, $id, $n) : '';
            $o .= '<tr>' . ($wahl ? '<td class="aw-wahlfeld aw-kein-druck">' . ($kann && !$da ? '<input type="checkbox" form="aw-uebergabe" name="p[]" value="' . $n . '" aria-label="' . self::h($name) . ' anhaken">' : '') . '</td>' : '')
                . '<td><a href="' . self::a('/patienten?' . http_build_query(['q' => $q, 'b' => 'quartal', 'p' => $n] + self::FELD)) . '#aw-patient"><strong>' . self::h($name) . '</strong></a>' . ($z['raus'] ? ' <span class="tag opt">nicht mehr bei uns</span>' : '') . '<small class="muted aw-otn">' . (($p['geburt'] ?? '') !== '' ? 'geb. ' . Quartal::tag($p['geburt']) . ' · ' : '') . 'Nr. ' . self::h($z['nr']) . '</small></td><td class="aw-otd">' . $progs . '</td>'
                . '<td class="aw-satz">' . ($offen && $z['dringend'] ? '<span class="tag err">dringend</span> ' : '') . self::h($hin) . '</td><td class="aw-kein-druck" data-meldung-hier><div class="aw-tun">' . $schritte . ($af !== '' ? self::aufgabeKnopf($k, $id) : '') . $akte . ($art === 'weg' ? '' : $menue) . '</div></td></tr>'
                . ($af !== '' ? '<tr class="aw-afz aw-kein-druck"><td colspan="' . ($wahl ? 5 : 4) . '">' . $af . '</td></tr>' : '');
        }
        return $o . '</tbody></table></div>';
    }

    /** Die offene Liste als Tabelle für Excel. @return array{0:string, 1:string} Inhalt, Name */
    public static function csv(\PraxisherzModul $k): array {
        $l = array_values(array_filter(Dmp::rechnen($k)['offen'], static fn(array $z): bool => !$z['raus'] || Auslassen::$auch)); $namen = Personen::namen(array_column($l, 'nr')); $w = Dmp::ohneTermine();
        // Excel liest ein führendes = + - @ als Formel
        $feld = static fn(string $t): string => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $t) === 1 ? "'" . $t : $t) . '"'; $zeilen = [['Nachname', 'Vorname', 'Nummer', 'Geburtsdatum', 'Letzte Dokumentation', 'Dringend', 'Hinweis']];
        foreach ($l as $z) { $p = $namen[$z['nr']] ?? null; $d = []; foreach ($z['prog'] as $prog => [$wann, $zwei]) $d[] = self::name((string)$prog) . ': ' . Quartal::name($wann) . ($zwei ? ' (jedes 2. Quartal)' : ''); $zeilen[] = [$p['nachname'] ?? '', $p['vorname'] ?? '', $z['nr'], ($p['geburt'] ?? '') !== '' ? Quartal::tag($p['geburt']) : '', implode(', ', $d), $z['dringend'] ? 'ja' : '', self::satz($z)]; }
        if (Sicherung::tag($stand = (string)Patienten::stand()['stand']) < Quartal::beginn(Quartal::laufend())) $zeilen[] = ['Die Sicherung ist noch vom ' . Quartal::tag(Sicherung::tag($stand)) . '. ' . self::ALT];
        if ($w !== '') $zeilen[] = ['Termine sind nicht bekannt. Bitte in T2med nachsehen.'];
        $zeilen[] = [self::HAFTUNG];
        return ["\u{FEFF}" . implode("\r\n", array_map(static fn(array $r): string => implode(';', array_map($feld, $r)), $zeilen)) . "\r\n", 'ohne-termin-' . Quartal::laufend() . '.csv'];
    }
}
