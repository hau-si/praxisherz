<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was „Arzt fällt aus“ auf den Seiten zeigt: Knopf und Kasten auf Tag und Woche, die Seite zum Eintragen und die Telefonliste. */
final class AusfallAnsicht extends Ansicht {
    private static function darf(): bool { return !empty(self::$r['absagen_alle']); }
    private static function ohneRecht(): string { return '<section class="card">' . \PraxisherzModul::leer('schloss', 'Dafür fehlt Ihnen das Recht. Bitte den Admin fragen.') . '</section>'; }

    // ---- Tag und Woche ----------------------------------------------------------------------------------------------

    /** Tag, oben neben den Zahlen: „Arzt fällt aus“. $p = Tagesplan::tag() */
    public static function knopf(array $p): string {
        if (!self::darf() || $p['tag'] < Zeit::heute() || (!$p['zeiten'] && !$p['zeilen'])) return '';
        return '<a class="button secondary small mit-icon kal-af-knopf" href="' . self::a('/ausfall?von=' . $p['tag']) . '">' . self::ico('arzt') . 'Arzt fällt aus</a>';
    }

    /** Woche, „…“ im Kopf eines Tages ab heute: Eintrag „Arzt fällt aus“ */
    public static function woche(string $tag): string { return self::darf() && $tag >= Zeit::heute() ? '<a href="' . self::a('/ausfall?von=' . $tag) . '">Arzt fällt aus</a>' : ''; }

    /** Ganz oben auf Tag, Woche und Telefonliste: wer nicht da ist, wen man noch anrufen muss, „Rückgängig“. $seite = '' | woche | telefonliste | klaeren */
    public static function kasten(\PraxisherzModul $k, string $seite = ''): string {
        $z = Telefonliste::zahlen();
        $ruecks = Ausfall::ruecks();
        $rueck = array_values(array_filter($ruecks, static fn(array $r): bool => !$r['einzeln']))[0] ?? null;
        $o = KlaerungAnsicht::schritte($seite);
        foreach ($ruecks as $r) if ($r['einzeln'] && !empty(self::$r['kalender'])) $o .= KlaerungAnsicht::leiste(['nr' => $r['id'], 'was' => 'ausfall', 'seite' => $seite], self::n($r['zahl'], 'Termin', 'Termine') . ' abgesagt.', $r['rest'], $r['wartet'], Telefonliste::zahlen($r['id'])['offen'], $seite);
        $gesagt = str_contains($o, 'anrufen.');                                                       // steht mit Verweis schon neben „Rückgängig“
        if ($rueck) {
            $m = max(1, (int)ceil($rueck['rest'] / 60));
            $o .= '<div class="kal-hinweis kal-af-rueck" role="status" data-kal-rest="' . $rueck['rest'] . '">' . self::ico('haken') . '<div><strong>' . ($rueck['zahl'] ? self::n($rueck['zahl'], 'Termin', 'Termine') . ' abgesagt.' : 'Eingetragen.') . '</strong>'
                . ($rueck['wartet'] ? ($rueck['wartet'] === 1 ? ' Die Nachricht geht' : ' Die ' . $rueck['wartet'] . ' Nachrichten gehen') . ' in etwa ' . ($m === 1 ? 'einer Minute' : $m . ' Minuten') . ' hinaus.' : '') . ($z['offen'] && $seite !== 'telefonliste' ? ' Bitte ' . self::n($z['offen'], 'Patienten', 'Patienten') . ' anrufen.' : '')
                . (self::darf() ? '<div class="kal-knoepfe">' . self::form('ausfall-rueck', ['id' => $rueck['id']], '<button class="secondary small mit-icon">' . self::ico('rueckgaengig') . 'Rückgängig</button>', 'inline') . '</div>' : '') . '</div></div>';
        }
        if ($steht = Ausfall::stehtNoch()) {
            $o .= '<div class="kal-hinweis err" role="note">' . self::ico('warnung') . '<div><strong>' . (count($steht) === 1 ? '1 Termin steht' : count($steht) . ' Termine stehen') . ' noch in einer Zeit, in der niemand da ist.</strong><ul class="kal-af-steht">';
            foreach (array_slice($steht, 0, 8) as $t) $o .= '<li><a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '">' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . '</a>'
                . (self::darf() ? self::form('ausfall-auch', ['id' => $t['id'], 'seite' => $seite], '<button class="secondary small">Auch absagen</button>', 'inline') : '') . (empty(self::$r['kalender']) ? '' : self::form('ausfall-behalten', ['id' => $t['id'], 'seite' => $seite], '<button class="secondary small">Behalten</button>', 'inline')) . '</li>';
            $o .= '</ul></div></div>';
        }
        if ($seite === 'telefonliste') return $o;
        // Was erst in Wochen beginnt, steht nicht jeden Tag da
        $wer = array_filter(Ausfall::laufende(), static fn(array $a): bool => $a['von'] < Zeit::jetzt() + 7 * 86400);
        $satz = implode(' ', array_map(static fn(array $a): string => self::h(Ausfall::satz($a)), $wer));
        if ($z['offen'] && !$rueck && !$gesagt) $o .= '<div class="kal-hinweis err" role="note">' . self::ico('anruf') . '<div><strong>Noch ' . self::n($z['offen'], 'Patienten', 'Patienten') . ' anrufen.</strong> ' . $satz . '</div><a class="button primary small" href="' . self::a('/telefonliste') . '">Telefonliste</a></div>';
        elseif ($satz !== '') $o .= '<div class="kal-hinweis kal-af-leise" role="note">' . self::ico('arzt') . '<div>' . $satz . '</div><a class="button secondary small" href="' . self::a('/telefonliste') . '">Telefonliste</a></div>';
        return $o;
    }

    // ---- Eintragen ----------------------------------------------------------------------------------------------------

    /** Seite /ausfall: Wann? Wer? Wer bekommt welche Nachricht? Ansehen ändert nie etwas. @param array<string,mixed> $q Adresse */
    public static function formular(\PraxisherzModul $k, array $q): string {
        if (!self::darf()) return self::ohneRecht();
        try {
            if (is_string($q['frueher'] ?? null) && ctype_digit($q['frueher'])) return self::frueher($k, $q);
            $v = Ausfall::vorschau($k, $q);
        } catch (\InvalidArgumentException $e) { return '<section class="card kal-af"><p>' . self::h($e->getMessage()) . '</p><p><a class="button secondary" href="' . self::a('/telefonliste') . '">Zurück</a></p></section>'; }
        $alt = $v['alt'];
        $basis = Zeit::tag($q['von'] ?? null) ?? Zeit::heute();
        $fest = array_filter(['laenger' => $alt ? (string)$alt['id'] : '', 'wer' => is_string($q['wer'] ?? null) && ctype_digit($q['wer']) ? $q['wer'] : ''], static fn(string $x): bool => $x !== '');
        $ziel = static fn(array $p): string => self::a('/ausfall?' . http_build_query($p + $fest));
        $blase = static fn(string $wann, string $text, array $dazu = []): string => '<a class="vg-chip' . ($v['wann'] === $wann ? ' on' : '') . '"' . ($v['wann'] === $wann ? ' aria-current="true"' : '') . ' href="' . $ziel(['wann' => $wann] + $dazu) . '">' . self::h($text) . '</a>';
        $morgen = Ausfall::morgen($k, $alt ? Zeit::tagVon($alt['bis'] - 1) : ''); $freitag = Ausfall::freitag($alt ? Zeit::tagVon($alt['bis'] - 1) : '');
        $o = '<section class="card kal-af"><h2>' . ($alt ? self::h(self::name0($alt)) . ' ist länger weg' : 'Wer fällt wann aus?') . '</h2>' . ($alt ? '<p class="muted">Bisher eingetragen: bis ' . rtrim(Ausfall::bisText($alt['bis']), '.') . '.</p>' : '')
            . '<div class="kal-af-zeile"><h3>' . ($alt ? 'Bis wann?' : 'Wann?') . '</h3><div class="vg-chips">'
            . ($alt ? '' : ($basis > Zeit::heute() ? $blase('tag', Zeit::kurz($basis), ['von' => $basis]) : '') . $blase('heute', 'Heute'))
            . ($morgen === $basis && !$alt ? '' : $blase('morgen', ($alt ? 'Bis ' : '') . ($morgen === Zeit::plus(Zeit::heute(), 1) ? ($alt ? 'morgen' : 'Morgen') : Zeit::kurz($morgen))))
            . ($freitag !== '' && $freitag !== $morgen ? $blase('freitag', 'Bis ' . Zeit::kurz($freitag)) : '') . '<a class="vg-chip' . ($v['wann'] === 'eigen' ? ' on' : '') . '"' . ($v['wann'] === 'eigen' ? ' aria-current="true"' : '') . ' href="' . $ziel(self::felder($v)) . '">Anderer Zeitraum</a></div>';
        if ($v['wann'] === 'eigen') $o .= self::zeitfelder($q + self::felder($v), $fest, $alt !== null);
        elseif ($v['fehler'] === '') $o .= '<p class="kal-af-wann"><strong>' . self::spanne($v['von'], $v['bis']) . '</strong> <a href="' . $ziel(self::felder($v)) . '">Uhrzeit ändern</a></p>';
        $o .= '</div>';
        if ($v['wahl'] && !$alt) {
            $o .= '<div class="kal-af-zeile"><h3>Wer?</h3><div class="vg-chips">';
            $zeit = $v['wann'] === 'eigen' ? array_intersect_key($q, ['wann' => 1, 'von_tag' => 1, 'von_uhr' => 1, 'bis_tag' => 1, 'bis_uhr' => 1]) : ['wann' => $v['wann']] + ($v['wann'] === 'tag' ? ['von' => $basis] : []);
            foreach ([0 => 'Ganze Praxis'] + $v['wahl'] as $id => $name) $o .= '<a class="vg-chip' . ($v['wer'] === $id ? ' on' : '') . '"' . ($v['wer'] === $id ? ' aria-current="true"' : '') . ' href="' . self::a('/ausfall?' . http_build_query($zeit + ['wer' => $id])) . '">' . self::h($name) . ($v['laut'] && $v['laut'] === $id ? ' <small>laut Personal nicht da</small>' : '') . '</a>';
            $o .= '</div>' . ($v['wer'] === null ? '<p>Bitte wählen, wer ausfällt.</p>' : '') . '</div>';
        }
        if ($v['fehler'] !== '') return $o . '<p class="kal-af-fehler">' . self::h($v['fehler']) . '</p>' . self::fuss() . '</section>';
        if ($v['schon']) return $o . '<p class="kal-af-fehler">' . self::h(Ausfall::satz($v['schon'])) . ' Das ist schon eingetragen.</p><div class="kal-knoepfe"><a class="button primary" href="' . self::a('/ausfall?laenger=' . $v['schon']['id']) . '">Länger weg</a><a class="button secondary" href="' . self::a('/ausfall?frueher=' . $v['schon']['id']) . '">Früher zurück</a></div></section>';
        if ($v['wer'] === null) return $o . '<div class="kal-knoepfe"><button type="button" class="primary" disabled>Termine absagen</button> <a href="' . self::a('/') . '">Abbrechen</a></div></section>';
        return $o . self::absagen($k, $v) . '</section>';
    }

    private static function name0(array $a): string { return $a['ressource'] ? Ressourcen::namen([$a['ressource']])[0] ?? 'Diese Person' : 'Die ganze Praxis'; }
    private static function fuss(): string { return '<p><a href="' . self::a('/') . '">Abbrechen</a></p>'; }

    /** Zeitraum als Felder der Adresse */
    private static function felder(array $v): array {
        if (!$v['bis']) return ['wann' => 'eigen'];
        return ['wann' => 'eigen', 'von_tag' => Zeit::tagVon($v['von']), 'von_uhr' => Zeit::minuteVon($v['von']) ? Zeit::uhrVon($v['von']) : '', 'bis_tag' => Zeit::minuteVon($v['bis']) ? Zeit::tagVon($v['bis']) : Zeit::tagVon($v['bis'] - 1), 'bis_uhr' => Zeit::minuteVon($v['bis']) ? Zeit::uhrVon($v['bis']) : ''];
    }

    private static function spanne(int $von, int $bis): string {
        $ein = Zeit::tagVon($von) === Zeit::tagVon($bis - 1);
        $ab = $von <= Zeit::jetzt() + 60 ? ', ab jetzt' : (Zeit::minuteVon($von) ? ', ab ' . Zeit::uhrVon($von) . ' Uhr' : '');
        if ($ein) return Zeit::kurz(Zeit::tagVon($von)) . ($ab === '' && !Zeit::minuteVon($bis) ? ', ganzer Tag' : $ab) . (Zeit::minuteVon($bis) ? ' bis ' . Zeit::uhrVon($bis) . ' Uhr' : ($ab !== '' ? ' bis Praxisschluss' : ''));
        return Zeit::kurz(Zeit::tagVon($von)) . $ab . ' bis ' . Ausfall::bisText($bis) . (Zeit::minuteVon($bis) ? ' Uhr' : ' einschließlich');
    }

    private static function zeitfelder(array $q, array $fest, bool $nurEnde): string {
        $f = static fn(string $n): string => is_string($q[$n] ?? null) ? $q[$n] : '';
        $feld = static fn(string $vor, string $text): string => '<div class="kal-af-punkt"><label>' . $text . ' am<input type="date" name="' . $vor . '_tag" value="' . self::h($f($vor . '_tag')) . '" min="' . Zeit::heute() . '" required></label><label>um<input name="' . $vor . '_uhr" value="' . self::h($f($vor . '_uhr')) . '" size="6" maxlength="5" placeholder="' . ($vor === 'von' ? 'ab früh' : 'bis abends') . '" inputmode="numeric"></label></div>';
        $o = '<form method="get" action="' . self::a('/ausfall') . '" class="kal-af-eigen"><input type="hidden" name="wann" value="eigen">';
        foreach ($fest as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . self::h((string)$w) . '">';
        return $o . ($nurEnde ? '<input type="hidden" name="von_tag" value="' . Zeit::heute() . '">' : $feld('von', 'Beginnt')) . $feld('bis', 'Endet') . '<button class="secondary">Anzeigen</button><small class="muted">Ohne Uhrzeit gilt der ganze Tag. Dazwischen gibt es durchgehend keine Termine.</small></form>';
    }

    /** Vorschau und Knopf */
    private static function absagen(\PraxisherzModul $k, array $v): string {
        $alt = $v['alt'];
        $n = count($v['termine']); $gruppe = ['sms' => [], 'mail' => [], 'liste' => []];
        $leute = static fn(array $t): string => json_encode($t['patient']) ?: '';
        $mit = array_filter($v['termine'], static fn(array $t): bool => !$t['unklar']);
        foreach ($mit as $t) $gruppe[$t['weg']['weg']][$leute($t)] = true;
        $da = $v['da'] ? '<p class="kal-af-da">' . ($v['da'] === 1 ? '1 Patient ist schon da oder müsste es sein.' : $v['da'] . ' Patienten sind schon da oder müssten es sein.') . ' Bitte im Wartezimmer nachsehen.</p>' : '';
        $versteckt = ['marke' => bin2hex(random_bytes(16)), 'von' => $v['von'], 'bis' => $v['bis'], 'wer' => $v['wer'], 'laenger' => $v['laenger'], 'gezeigt' => implode(',', array_column($v['termine'], 'id'))];
        if (!$n) return self::form('ausfall-eintragen', $versteckt + ['weiter' => $v['weiter'], 'vertretung' => $v['vertretung'], 'sperren' => 1], '<p>' . ($v['da'] > 0 ? 'Es muss kein Termin abgesagt werden.' : 'In dieser Zeit ist kein Termin vergeben.') . '</p>' . $da . '<div class="kal-knoepfe"><button class="primary">Zeit sperren</button> <a href="' . self::a('/') . '">Abbrechen</a></div>');
        $tage = count(array_unique(array_column($v['termine'], 'tag')));
        $bereit = $k->nachrichtenBereit();
        $s = [count($gruppe['sms']), count($gruppe['mail']), count($gruppe['liste'])];
        $wie = array_filter([$s[0] ? ($s[0] === 1 ? '1 bekommt eine SMS' : $s[0] . ' bekommen eine SMS') : '', $s[1] ? ($s[1] === 1 ? '1 bekommt eine E-Mail' : $s[1] . ' bekommen eine E-Mail') : '', $s[2] ? '<strong>' . $s[2] . ' bitte anrufen</strong>' : '']);
        $o = '<div class="kal-af-zahl"><p class="kal-af-gross"><strong>' . self::n(count($mit), 'Termin', 'Termine') . '</strong> an ' . self::n($tage, 'Tag', 'Tagen') . '</p><p>' . ($bereit['sms'] ? '' : 'SMS geht gerade nicht. ') . implode(' · ', $wie) . '</p>' . $da
            . ($s[0] >= 20 ? '<p class="muted">Bei so vielen dauert der Versand länger. Wer zu spät eine SMS bekäme, steht in der Telefonliste.</p>' : '')
            . ($v['online'] !== '' ? '<p class="muted">Die Zeiten von ' . Zeit::kurz($v['online']) . ' gehen dann gleich online, damit alle neu wählen können.</p>' : '') . '</div>';
        // Termine zum Nachsehen; Haken weg = der Termin bleibt
        $zeilen = ['', ''];
        $mehrTage = $tage > 1;
        foreach ($v['termine'] as $t) $zeilen[(int)$t['unklar']] .= '<li><label class="check"><input type="checkbox" name="ids[]" value="' . $t['id'] . '"' . ($t['unklar'] ? '' : ' checked') . '> <span class="kal-uhr">' . ($mehrTage ? Zeit::kurz($t['tag']) . ' ' : '') . $t['uhr'] . '</span> <span>' . self::name($t['name'], 'span') . ' <small class="muted">' . self::h($t['art_name']) . '</small></span></label><small class="kal-af-weg">'
            . match ($t['weg']['weg']) { 'sms' => 'SMS', 'mail' => 'E-Mail', default => '<strong>anrufen:</strong> ' . self::h($t['weg']['grund']) } . '</small></li>';
        $o .= '<details class="kal-af-termine"' . ($zeilen[1] !== '' ? ' open' : '') . '><summary>Termine ansehen</summary><p class="muted">Haken weg: Der Termin bleibt, zum Beispiel, weil ihn jemand anders übernimmt.</p><ul>' . $zeilen[0] . '</ul>' . ($zeilen[1] !== '' ? '<p><strong>Eingeschoben, bei wem steht nicht fest.</strong> Bitte anhaken, was auch entfällt.</p><ul>' . $zeilen[1] . '</ul>' : '') . ($alt ? '' : '<label class="check kal-af-sperren"><input type="checkbox" name="sperren" value="1" checked> Zeit für neue Termine sperren</label>') . '</details>';
        return self::form('ausfall-eintragen', $versteckt, $o . self::nachricht($k, $v, $gruppe) . ($alt ? '<input type="hidden" name="sperren" value="1">' : '')
            . '<div class="kal-knoepfe"><button class="primary" data-kal-zahl>' . self::n(count($mit), 'Termin', 'Termine') . ' absagen</button> <a href="' . self::a('/') . '">Abbrechen</a></div><p class="muted"><span class="kal-af-gesperrt">Neue Termine gibt es in dieser Zeit dann nicht. </span>3 Minuten lang lässt sich alles zurücknehmen. Termine, die nur in T2med stehen, kennt Praxisherz nicht. Bitte dort nachsehen.</p>', 'kal-af-form', ' data-kal-af');
    }

    /** Was steht in der Nachricht? Je Wahl der Wortlaut, zu sehen ist der gewählte (ausfall.css). */
    private static function nachricht(\PraxisherzModul $k, array $v, array $gruppe): string {
        $bsp = null;
        foreach ($v['termine'] as $t) if (!$t['unklar'] && $t['weg']['weg'] !== 'liste' && ($bsp === null || ($t['link'] && !$bsp['link']))) $bsp = $t;
        $t = $bsp ?? $v['termine'][0];
        $ohne = count(array_filter($v['termine'], static fn(array $x): bool => !$x['link'] && !$x['unklar'])); $mit = count(array_filter($v['termine'], static fn(array $x): bool => $x['link'] && !$x['unklar']));
        $wahl = $texte = $css = '';
        foreach (Absage::WEITER as $w => $name) {
            if ($w === 'vertretung' && !$v['praxen']) continue;
            $gewaehlt = isset($v['praxen'][$v['vertretung']]) ? $v['vertretung'] : (string)array_key_first($v['praxen']);
            $code = $w === 'link' && $t['link'] ? (empty($t['terminlink']) ? Aenderlink::platz($t, true) : Terminlink::adresse(str_repeat('…', 22))) : '';
            $an = $v['weiter'] === $w;
            $dazu = match ($w) {
                'link' => $v['knapp'] ? '' : ($mit ? ($ohne ? 'Für ' . self::n($ohne, 'Termin', 'Termine') . ' gibt es online keine Zeiten: Dort steht „Bitte rufen Sie uns an.“' : '') : 'Für diese Termine gibt es online keine Zeiten: Dort steht „Bitte rufen Sie uns an.“'),
                'vertretung' => 'Nur bei dringenden Terminarten. Alle anderen bekommen den Link oder „Bitte rufen Sie uns an.“', 'wir' => 'Alle stehen zusätzlich in der Telefonliste.', default => '',
            };
            $wahl .= '<label class="check"><input type="radio" name="weiter" value="' . $w . '"' . ($an ? ' checked' : '') . '> <span>' . $name . ($dazu !== '' && ($w !== 'link' || $ohne) ? '<small class="muted">' . $dazu . '</small>' : '') . '</span></label>';
            if ($w === 'vertretung') {
                $wahl .= '<label class="kal-af-praxis">Welche Praxis?<select name="vertretung">';
                foreach ($v['praxen'] as $id => $p) $wahl .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === $gewaehlt ? ' selected' : '') . '>' . self::h($p['name']) . '</option>';
                $wahl .= '</select></label>';
            }
            // Die Vertretung bekommen nur dringende Termine zu lesen: Als Beispiel steht dann ein solcher da, je Praxis einer
            $b = $w === 'vertretung' ? array_values(array_filter($v['termine'], static fn(array $x): bool => !$x['unklar'] && $x['weg']['weg'] !== 'liste' && Absage::weiterFuer($x, $w) === $w))[0] ?? $t : $t;
            foreach ($w === 'vertretung' ? $v['praxen'] : ['' => null] as $id => $praxis) {
                $text = $b['weg']['weg'] === 'mail' && !$gruppe['sms'] ? Absage::mail($k, [$b], $w, $code, $praxis, $w === 'link' && !empty($t['terminlink']) ? Terminlink::bis() : '')['text'] : Absage::text($k, [$b], $w, $code, $praxis);
                $texte .= '<blockquote class="kal-wortlaut" data-weiter="' . $w . '"' . ($w === 'vertretung' ? ' data-praxis="' . self::h((string)$id) . '"' . ((string)$id === $gewaehlt ? '' : ' hidden') : '') . '>' . nl2br(self::vorschau($text)) . '</blockquote>';
            }
        }
        // Zu wenige Zeiten für alle: Das steht gleich da, nicht erst unter „Text ändern“
        $hin = array_filter($v['termine'], static fn(array $x): bool => !$x['unklar'] && $x['weg']['weg'] !== 'liste'); $leute = static fn(array $z): int => count(array_unique(array_map(static fn(array $x): string => (string)json_encode($x['patient']), $z)));
        $mitLink = $leute(array_filter($hin, static fn(array $x): bool => $x['link'])); $rufen = $leute($hin) - $mitLink;
        if ($v['knapp']) $texte .= '<p class="kal-af-knapp" data-weiter="link">' . ($mitLink ? ($mitLink === 1 ? '1 Patient bekommt' : $mitLink . ' Patienten bekommen') . ' den Link, ' . ($rufen === 1 ? '1 liest' : $rufen . ' lesen') . ' „Bitte rufen Sie uns an.“ Für mehr sind gerade nicht genug Zeiten frei.' : 'Für den Link sind gerade nicht genug Zeiten frei. Alle lesen „Bitte rufen Sie uns an.“') . '</p>';
        if ($bsp === null) return '<input type="hidden" name="weiter" value="' . $v['weiter'] . '"><input type="hidden" name="vertretung" value="' . self::h($v['vertretung']) . '">';
        return '<div class="kal-af-text"><h3>Das steht in der Nachricht</h3>' . $texte . '<details class="kal-af-wahl"><summary>Text ändern</summary><div role="radiogroup" aria-label="Was steht in der Nachricht?">' . $wahl . '</div></details></div>';
    }

    /** „Früher zurück“: ab wann, und was mit denen geschieht, die ihre Absage schon haben */
    private static function frueher(\PraxisherzModul $k, array $q): string {
        $a = Ausfall::einer((int)$q['frueher']);
        $jetzt = intdiv(Zeit::jetzt(), 60) * 60;
        $wann = in_array($q['wann'] ?? '', ['jetzt', 'morgen', 'eigen'], true) ? $q['wann'] : ($a['von'] > $jetzt ? 'weg' : 'jetzt');
        $f = static fn(string $n): string => is_string($q[$n] ?? null) ? trim($q[$n]) : '';
        $morgen = Ausfall::morgen($k); $fehler = ''; $ab = $jetzt;
        if ($wann === 'weg') $ab = $a['von'];
        if ($wann === 'morgen') $ab = (int)Zeit::punkt($morgen, 0);
        if ($wann === 'eigen') {
            $t = Zeit::tag($f('ab_tag')); $m = [];
            if ($t === null || ($f('ab_uhr') !== '' && !preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/D', $f('ab_uhr'), $m))) $fehler = $f('ab_tag') === '' ? 'Bitte einen Tag wählen.' : 'Uhrzeit bitte wie 10:20 eintragen.';
            else $ab = Zeit::punkt($t, $m ? (int)$m[1] * 60 + (int)$m[2] : 0) ?? $jetzt;
        }
        if ($fehler === '' && $ab >= $a['bis']) $fehler = 'Eingetragen ist nur bis ' . rtrim(Ausfall::bisText($a['bis']), '.') . '. Bitte eine frühere Zeit wählen.';
        $ziel = static fn(array $p): string => self::a('/ausfall?' . http_build_query(['frueher' => $a['id']] + $p));
        $blase = static fn(string $w, string $text, array $p = []): string => '<a class="vg-chip' . ($wann === $w ? ' on' : '') . '"' . ($wann === $w ? ' aria-current="true"' : '') . ' href="' . $ziel(['wann' => $w] + $p) . '">' . $text . '</a>';
        $name = $a['ressource'] ? Ressourcen::namen([$a['ressource']])[0] ?? '' : '';
        $o = '<section class="card kal-af"><h2>' . ($name !== '' ? 'Ab wann ist ' . self::h($name) . ' wieder da?' : 'Ab wann gibt es wieder Termine?') . '</h2><p class="muted">' . self::h(Ausfall::satz($a)) . '</p><div class="vg-chips">'
            . ($a['von'] > $jetzt ? '<a class="vg-chip' . ($wann === 'weg' ? ' on' : '') . '" href="' . $ziel([]) . '">Fällt gar nicht aus</a>' : $blase('jetzt', 'Ab jetzt')) . ((int)Zeit::punkt($morgen, 0) < $a['bis'] && (int)Zeit::punkt($morgen, 0) > $a['von'] ? $blase('morgen', $morgen === Zeit::plus(Zeit::heute(), 1) ? 'Morgen' : Zeit::kurz($morgen)) : '') . $blase('eigen', 'Andere Zeit') . '</div>';
        if ($wann === 'eigen') $o .= '<form method="get" action="' . self::a('/ausfall') . '" class="kal-af-eigen"><input type="hidden" name="frueher" value="' . $a['id'] . '"><input type="hidden" name="wann" value="eigen"><div class="kal-af-punkt"><label>Ab<input type="date" name="ab_tag" value="' . self::h($f('ab_tag') ?: Zeit::heute()) . '" min="' . Zeit::heute() . '" required></label><label>um<input name="ab_uhr" value="' . self::h($f('ab_uhr')) . '" size="6" maxlength="5" placeholder="ab früh" inputmode="numeric"></label></div><button class="secondary">Anzeigen</button></form>';
        if ($fehler !== '') return $o . '<p class="kal-af-fehler">' . self::h($fehler) . '</p><p><a href="' . self::a('/telefonliste') . '">Abbrechen</a></p></section>';
        $l = Ausfall::abWann($a['id'], $ab);
        $personen = static fn(array $ids): int => $ids ? Speicher::zahl('SELECT COUNT(DISTINCT person) FROM termine WHERE id IN (SELECT value FROM json_each(?))', [json_encode($ids)]) : 0;
        $weiss = $personen($l['weiss']); $neu = $personen($l['neu']); $uebrig = $personen(array_values(array_diff($l['weiss'], $l['neu'])));
        $o .= '<div class="kal-af-zahl">' . ($l['still'] ? '<p>' . ($l['still'] && count($l['still']) === 1 ? '1 Termin steht' : count($l['still']) . ' Termine stehen') . ' dann wieder: Diese Patienten wissen noch nichts von der Absage.</p>' : '')
            . ($weiss ? '<p><strong>' . ($weiss === 1 ? '1 Patient hat' : $weiss . ' Patienten haben') . ' die Absage schon.</strong>' . ($neu ? ' ' . ($neu === 1 ? '1 davon hat' : $neu . ' davon haben') . ' einen neuen Termin.' : '') . ' Von selbst kommt niemand zurück.</p>' : '') . (!$l['still'] && !$weiss ? '<p>Ab da war niemandem abgesagt.</p>' : '') . '</div>';
        return $o . self::form('ausfall-frueher', ['id' => $a['id'], 'ab' => $ab], ($uebrig ? '<label class="check"><input type="checkbox" name="fragen" value="1"> ' . ($uebrig === 1 ? 'Diesen Patienten' : ($neu ? 'Die übrigen ' . $uebrig : 'Alle ' . $uebrig)) . ' anrufen und fragen, ob sie doch kommen</label>' : '')
            . '<div class="kal-knoepfe"><button class="primary">' . ($wann === 'weg' ? 'Doch da' : ($ab <= $jetzt ? 'Ab jetzt wieder Termine' : 'Ab ' . Zeit::kurz(Zeit::tagVon($ab)) . (Zeit::minuteVon($ab) ? ', ' . Zeit::uhrVon($ab) : '') . ' wieder Termine')) . '</button> <a href="' . self::a('/telefonliste') . '">Abbrechen</a></div>') . '</section>';
    }

    // ---- Telefonliste -------------------------------------------------------------------------------------------------

    /** @param array<string,mixed> $q bereich, suche, z = aufgeklappte Zeile, ab = Zeiten erst ab diesem Tag */
    public static function telefonliste(\PraxisherzModul $k, array $q): string {
        $bereich = is_string($q['bereich'] ?? null) && isset(Telefonliste::BEREICHE[$q['bereich']]) ? $q['bereich'] : 'anrufen';
        $suche = is_string($q['suche'] ?? null) ? mb_substr(trim($q['suche']), 0, 60) : '';
        $auf = is_string($q['z'] ?? null) && ctype_digit($q['z']) && strlen($q['z']) < 12 ? (int)$q['z'] : 0;
        $zahlen = Telefonliste::zahlen(); $je = Telefonliste::bereiche();
        $laufend = Ausfall::laufende();
        $o = self::kasten($k, 'telefonliste');
        // Wer ist nicht da, mit den zwei Wegen zurück und weiter
        $wer = '';
        foreach ($laufend as $a) $wer .= '<li>' . self::ico('arzt') . '<span>' . self::h(Ausfall::satz($a)) . '</span>' . (self::darf() ? '<span class="kal-knoepfe"><a class="button secondary small" href="' . self::a('/ausfall?frueher=' . $a['id']) . '">Früher zurück</a><a class="button secondary small" href="' . self::a('/ausfall?laenger=' . $a['id']) . '">Länger weg</a></span>' : '') . '</li>';
        if ($wer !== '') $o .= '<ul class="card kal-af-wer">' . $wer . self::schliessung($k, $laufend) . '</ul>';
        $o .= '<section class="card kal-tl" data-kal-tl data-stand="' . self::a('/telefonliste/stand') . '" data-rufen="' . self::a('/telefonliste/rufen') . '" data-csrf="' . self::h(self::$csrf) . '"><div class="zeitkopf"><h2>' . ($zahlen['alle'] ? $zahlen['fertig'] . ' von ' . $zahlen['alle'] . ' erledigt' : 'Telefonliste') . '</h2>'
            . '<a class="ib" href="' . self::a('/telefonliste/druck') . '" target="_blank" rel="noopener" title="Telefonliste drucken" aria-label="Telefonliste drucken" data-tasten-druck>' . self::ico('drucken') . '</a>' . self::auge()
            . '<form method="get" action="' . self::a('/telefonliste') . '" class="kal-tl-suche" role="search"><input type="search" name="suche" value="' . self::h($suche) . '" placeholder="Ruft jemand an? Name suchen" aria-label="Name suchen" maxlength="60" autocomplete="off"></form></div><div class="vg-chips">';
        foreach (Telefonliste::BEREICHE as $b => $t) $o .= '<a class="vg-chip' . ($b === $bereich && $suche === '' ? ' on' : '') . '"' . ($b === $bereich && $suche === '' ? ' aria-current="page"' : '') . ' href="' . self::a('/telefonliste' . ($b === 'anrufen' ? '' : '?bereich=' . $b)) . '"' . ($b === 'spaeter' && !$je[$b] && $bereich !== $b ? ' hidden' : '') . '>' . $t . ' <span class="n" data-kal-n="' . $b . '">' . $je[$b] . '</span></a>';
        $o .= '</div>';
        $zeilen = Telefonliste::zeilen($k, $bereich, $suche, $auf);
        if (!$zeilen) return $o . \PraxisherzModul::leer($suche !== '' ? 'suche' : 'haken', $suche !== '' ? 'Niemand mit diesem Namen.' : match ($bereich) {
            'anrufen' => $je['spaeter'] ? 'Gerade niemand. ' . self::n($je['spaeter'], 'Patient steht', 'Patienten stehen') . ' unter „Später“.' : ($zahlen['alle'] ? 'Alle Patienten sind angerufen.' : 'Es ist niemand anzurufen.'), 'spaeter' => 'Niemand wartet auf einen zweiten Versuch.', 'ohne' => 'Alle haben einen neuen Termin.', default => 'Es wurde niemandem abgesagt.' }) . '</section>';
        $paket = Oeffnung::paket($k);
        $praxen = Absage::praxen($paket);
        $vertretung = array_column($laufend, 'vertretung', 'id');
        $ab = Zeit::tag($q['ab'] ?? null) ?? '';
        $o .= '<p class="muted kal-tl-regel">Zuerst fragen, wer am Apparat ist. Auf den Anrufbeantworter nur: „Bitte rufen Sie ' . self::h(($p = Woerter::praxis($k)[0]) === '' ? 'uns' : (preg_match('/^\S*praxis\b/iu', $p) ? 'die ' : '') . $p) . ' zurück.“</p><ul class="kal-tl-liste">';
        foreach ($zeilen as $z) $o .= self::zeile($k, $z, $bereich, $auf > 0 && $z['id'] === $auf, $paket, $praxen[$vertretung[$z['ausfall']] ?? ''] ?? null, $z['id'] === $auf ? $ab : '');
        return $o . '</ul></section>';
    }

    /** Homepage und Telefonansage wissen nichts von einem Ausfall; die ganze Praxis trägt man unter Praxis → Öffnungszeiten ein. */
    private static function schliessung(\PraxisherzModul $k, array $laufend): string {
        $paket = Oeffnung::paket($k);
        foreach ($laufend as $a) {
            if ($a['ressource'] || !$a['sperrt'] || !$paket) continue;
            $offen = false;
            for ($tag = Zeit::tagVon($a['von']), $i = 0; $tag <= Zeit::tagVon($a['bis'] - 1) && $i < 14 && !$offen; $tag = Zeit::plus($tag, 1), $i++) {
                $lage = Oeffnung::tag($paket, $tag);
                foreach (Terminarten::liste() as $art) foreach (Frei::tag((string)$art['kennung'], $tag, $paket)['plaetze'] as $p) if ($p['beginn'] >= max($a['von'], Zeit::jetzt()) && $p['ende'] <= $a['bis'] && Oeffnung::grund($lage, $m = Zeit::minuteVon($p['beginn']), $m + (int)$art['dauer']) === '') { $offen = true; break 2; }
            }
            if (!$offen) continue;
            $m = $k->menue();
            $von = Zeit::tagVon($a['von']); $bis = Zeit::tagVon($a['bis'] - 1);
            $stunden = $von === $bis && (Zeit::minuteVon($a['von']) || Zeit::minuteVon($a['bis'])) ? Zeit::uhrVon($a['von']) . '-' . (Zeit::minuteVon($a['bis']) ? Zeit::uhrVon($a['bis']) : '23:59') : '';
            return '<li class="kal-af-offen">' . self::ico('warnung') . '<span>Homepage und Telefonansage sagen noch, dass Sie geöffnet haben.' . (!empty($m['admin']) || in_array('zeiten', $m['basis'] ?? [], true) ? '</span><span class="kal-knoepfe"><a class="button secondary small" href="/verwaltung/zeiten?' . self::h(http_build_query(['neu' => 1, 'art' => 'geschlossen', 'von' => $von, 'bis' => $bis] + ($stunden !== '' ? ['stunden' => $stunden] : []))) . '">Praxis geschlossen eintragen</a></span></li>' : ' Bitte jemanden mit dem Recht „Öffnungszeiten“ bitten.</span></li>');
        }
        return '';
    }

    /** Ein Anruf für beide: weitere Termine desselben Patienten und wer sonst unter dieser Nummer zu erreichen ist */
    private static function auchZeile(array $auch): string {
        $eigene = array_filter($auch, static fn(array $x): bool => $x['selbst']); $andere = array_filter($auch, static fn(array $x): bool => !$x['selbst']);
        return ($eigene ? '<small>Auch: ' . implode(', ', array_map(static fn(array $x): string => self::wann($x, 'heute'), $eigene)) . '</small>' : '')
            . ($andere ? '<small>Unter dieser Nummer auch: ' . implode(', ', array_map(static fn(array $x): string => self::name($x['name'], 'span') . ', ' . self::wann($x, 'heute'), $andere)) . '</small>' : '');
    }

    private static function wann(array $t, string $heute = 'Heute'): string { return ($t['tag'] === Zeit::heute() ? $heute : Zeit::kurz($t['tag'])) . ' ' . $t['uhr']; }

    /** @param array<string,mixed> $z Zeile aus Telefonliste::zeilen() */
    private static function zeile(\PraxisherzModul $k, array $z, string $bereich, bool $auf, array $paket, ?array $praxis, string $ab): string {
        $t = $z['t']; $offen = $z['stand'] === 'offen'; $ich = $z['ruft_login'] !== '' && $z['ruft_login'] === $k->benutzer();
        $nr = $z['nummern']['liste']; $erste = $nr[0]['nummer'] ?? '';
        $anlass = self::anlass($t);
        $vorbei = $t['beginn'] <= Zeit::jetzt();
        $o = '<li class="kal-tl-z' . ($offen ? '' : ' fertig') . ($vorbei ? ' vorbei' : '') . ($ich ? ' ich' : ($offen && $z['ruft'] !== '' ? ' fremd' : '')) . '"' . ($z['id'] ? ' id="z' . $z['id'] . '" data-zeile="' . $z['id'] . '" data-fassung="' . $z['fassung'] . '"' : '') . '><div class="kal-tl-kopf"><span class="kal-uhr">' . self::wann($t) . '</span><div class="kal-wer">' . self::name($t['name']) . ' <span data-kal-p>' . self::geb($t['patient']['geburtsdatum']) . '</span><small>' . self::h($t['art_name']) . ($anlass !== '' ? ', ' . self::h($anlass) : '') . (count($z['termine']) > 1 ? ' · auch ' . implode(', ', array_map(static fn(array $x): string => self::wann($x, 'heute'), array_slice($z['termine'], 1))) : '') . '</small>'
            . '<small class="kal-tl-stand" data-kal-stand>' . self::h(self::satz($z, $k->benutzer())) . '</small>' . (self::nurAufBand($t) ? self::aufnahme($k, $t, 'kal-hoeren') : '') . self::auchZeile($z['auch']) . '</div><div class="kal-tl-ruf">';
        if ($erste !== '') $o .= '<a class="kal-nr" data-kal-p href="tel:' . self::h((string)preg_replace('/[^0-9+]/', '', $erste)) . '">' . self::h(self::nr($erste)) . '</a>';
        if ($offen) {
            if ($erste === '') $o .= '<span class="kal-tl-ohne">Nummer bitte in T2med nachsehen</span>';
            $telefon = in_array('telefon', $k->menue()['ids'] ?? [], true) && $erste !== '';
            $fremd = $z['ruft'] !== '' && !$ich;
            $o .= self::form('tl-rufen', ['id' => $z['id'], 'bereich' => $bereich] + ($fremd ? ['trotzdem' => 1] : []), '<button class="' . ($ich || $fremd ? 'secondary' : 'primary') . ' small mit-icon" data-kal-ruf="' . ($telefon ? '1' : '') . '"' . ($fremd ? ' data-frage="Trotzdem anrufen?"' : '') . '>' . self::ico('anruf') . ($telefon ? 'Anrufen' : 'Ich rufe an') . '</button>', 'inline')
                . '<a class="ib" href="' . self::a('/telefonliste?' . ($bereich !== 'anrufen' ? 'bereich=' . $bereich . '&' : '') . 'z=' . $z['id'] . '#z' . $z['id']) . '" title="Öffnen, ohne anzurufen" aria-label="Zeile öffnen, ohne anzurufen" data-kal-auf>' . self::ico('mehr') . '</a>';
        } elseif (!$z['neu'] && $t['stand'] === 'abgesagt' && in_array($z['stand'], ['nachricht', 'erreicht', 'kommt_nicht', 'abgeschlossen'], true)) $o .= self::form('tl-dazu', ['ausfall' => $z['ausfall'], 'person' => $z['person'], 'bereich' => $bereich], '<button class="secondary small">Neuer Termin</button>', 'inline');
        return $o . '</div></div>' . ($offen ? '<div class="kal-tl-mehr" data-kal-mehr' . ($auf ? '' : ' hidden') . '>' . self::mehr($k, $z, $bereich, $paket, $praxis, $ab, $vorbei) . '</div>' : '') . '</li>';
    }

    /** Was in einer Zeile unter dem Namen steht */
    private static function satz(array $z, string $login): string {
        if ($z['stand'] === 'offen') return ($z['sagen'] && $z['neue'] ? 'Neue Zeit sagen: ' . Zeit::kurz($z['neue'][0]['tag']) . ', ' . $z['neue'][0]['uhr'] . ' · ' : '') . Telefonliste::satz($z['z'], $z['t']['beginn'], $z['spaeter'], $login);
        if ($z['sagen']) return implode(' · ', array_filter([($z['stand'] === 'abgeschlossen' ? 'Neue Zeit nicht mehr nötig' : 'Neue Zeit gesagt') . ($z['neue'] ? ': ' . Zeit::kurz($z['neue'][0]['tag']) . ', ' . $z['neue'][0]['uhr'] : '') . ($z['wer'] !== '' ? ' (' . $z['wer'] . ')' : ''), $z['notiz']]));
        $neu = $z['neue'] ? 'Neuer Termin: ' . implode(', ', array_map(static fn(array $n): string => Zeit::kurz($n['tag']) . ', ' . $n['uhr'], $z['neue'])) : '';
        $wer = $z['wer'] !== '' ? ' (' . $z['wer'] . ')' : '';
        $n = $z['nachricht'];
        return match ($z['stand']) {
            'termin' => ($neu !== '' ? $neu : 'Hat einen neuen Termin') . $wer, 'erreicht' => ($neu !== '' ? $neu : 'Erreicht, kein neuer Termin') . $wer, 'kommt' => 'Der Termin steht wieder' . $wer, 'kommt_nicht' => 'Kommt nicht' . $wer, 'abgeschlossen' => 'Abgeschlossen' . $wer,
            default => !$n || ($n['stand'] ?? '') === 'zurueck' ? 'Keine Nachricht verschickt' : (($n['weg'] ?? 'sms') === 'mail' ? 'E-Mail' : 'SMS') . match ($n['stand']) { 'gesendet' => ' verschickt', 'wartet' => ' wird verschickt', default => ' ging nicht hinaus' },
        } . ($z['stand'] !== 'offen' && $z['notiz'] !== '' ? ' · ' . $z['notiz'] : '');
    }

    /** Aufgeklappte Zeile: was zu sagen ist, freie Zeiten zum Antippen, abhaken, Notiz. Ein Formular, jeder Knopf schickt die Notiz mit. */
    private static function mehr(\PraxisherzModul $k, array $z, string $bereich, array $paket, ?array $praxis, string $ab, bool $vorbei): string {
        if ($z['sagen']) return self::sagen($z, $bereich);
        $t = $z['t']; $doch = $z['art'] === 'doch';
        if ($doch) $t['bekannt'] = [];                                                                // stattfinden kann er zur jetzigen Zeit
        $o = '<p class="kal-tl-sagen">' . ($doch ? '„Ihr Termin ' . self::wannSatz($t) . ' kann doch stattfinden. Möchten Sie kommen?“' : '„' . (count($z['termine']) > 1 ? 'Ihre Termine ' . Ressourcen::und(array_map(self::wannSatz(...), $z['termine'])) . ' entfallen' : ($t['anruf'] ? 'Unser Anruf ' : 'Ihr Termin ') . self::wannSatz($t) . ($vorbei ? ' ist ausgefallen.' : ' entfällt')) . ($vorbei && count($z['termine']) === 1 ? '“' : ' leider.“')) . '</p>';
        if ($praxis) $o .= '<p>Dringend: ' . self::h($praxis['name'] . ', ' . ($praxis['anschrift'] !== '' ? $praxis['anschrift'] . ', ' : '') . 'Tel. ' . $praxis['telefon']) . '</p>';
        if ($z['nummern']['ungeprueft']) $o .= '<p class="kal-tl-achtung">' . self::ico('warnung') . '<span>Nummer nicht hinterlegt. Bitte Name und Geburtsdatum erfragen.</span></p>';
        foreach ($z['nummern']['liste'] as $i => $n) if ($i || $n['wem'] !== '') $o .= '<p class="kal-tl-nr">' . ($i ? 'Andere Nummer: ' : '') . '<a class="kal-nr" data-kal-p href="tel:' . self::h((string)preg_replace('/[^0-9+]/', '', $n['nummer'])) . '">' . self::h(self::nr($n['nummer'])) . '</a>' . ($n['wem'] !== '' ? ' <strong>Das ist die Nummer von ' . self::h($n['wem']) . '.</strong>' : '') . '</p>';
        if ($t['verbund'] && ($dazu = Speicher::zeilen("SELECT id, tag, beginn FROM termine WHERE verbund = ? AND id <> ? AND stand IN ('vorgemerkt', 'gebucht') AND beginn > CAST(? AS INTEGER) ORDER BY beginn LIMIT 6", [$t['verbund'], $t['id'], Zeit::jetzt()])))
            $o .= '<p class="kal-tl-achtung">' . self::ico('kalender') . '<span>Dazu gehört: ' . implode(', ', array_map(static fn(array $x): string => '<a href="' . self::a('/?tag=' . $x['tag'] . '&id=' . $x['id']) . '#t' . $x['id'] . '">' . Zeit::kurz((string)$x['tag']) . ', ' . Zeit::uhrVon((int)$x['beginn']) . '</a>', $dazu)) . '. Bitte prüfen.</span></p>';
        $zeiten = Telefonliste::zeiten($z, $paket, $ab !== '' ? 12 : 4, $ab);
        $bei = Ressourcen::mehrere();
        $knoepfe = '';
        foreach ($zeiten as $p) $knoepfe .= '<button class="secondary small" name="was" value="neu:' . $p['beginn'] . ':0">' . ($p['tag'] === Zeit::heute() ? 'Heute' : Zeit::kurz($p['tag'])) . ' ' . $p['uhr'] . ($bei && ($p['bei'] ?? []) ? ' <small>bei ' . self::h(implode(' oder ', Ressourcen::namen($p['bei']))) . '</small>' : '') . '</button>';
        $o .= self::form('tl-schritt', ['id' => $z['id'], 'fassung' => $z['fassung'], 'kennung' => bin2hex(random_bytes(16)), 'bereich' => $bereich],
            ($doch && !$vorbei ? '<div class="kal-tl-neu"><button class="primary small" name="was" value="kommt">Kommt</button><button class="secondary small" name="was" value="kommtnicht">Kommt nicht</button></div>' : '')
            . '<div class="kal-tl-neu"><strong>' . ($doch ? 'Oder neuer Termin' : 'Neuer Termin') . '</strong>' . ($knoepfe !== '' ? $knoepfe : '<span>' . ($ab !== '' ? 'Ab ' . Zeit::kurz($ab) . ' ist nichts frei.' : 'In den nächsten 3 Monaten ist nichts frei.') . '</span>') . '</div>'
            . '<div class="kal-tl-ab"><label>Andere Zeit ab<input type="date" name="ab" form="ab' . $z['id'] . '" value="' . self::h($ab) . '" min="' . Zeit::heute() . '" required></label><button class="secondary small" form="ab' . $z['id'] . '">Zeiten zeigen</button></div>'
            . '<label class="kal-tl-notiz">Notiz<input name="notiz" value="' . self::h($z['notiz']) . '" maxlength="' . Telefonliste::NOTIZ_MAX . '" autocomplete="off" data-kal-notiz></label><small class="muted">Bitte nichts darüber schreiben, warum jemand fehlt.</small>'
            . '<div class="kal-knoepfe">' . ($doch ? '' : '<button class="secondary small" name="was" value="erreicht">Erreicht, kein neuer Termin</button>') . '<button class="secondary small" name="was" value="nicht">Nicht erreicht</button>'
            . '<details class="plus-menue"><summary class="ib" title="Mehr" aria-label="Mehr">' . self::ico('mehr') . '</summary><div class="plus-menue-liste">' . (!$doch && !$vorbei ? '<button class="link" name="was" value="kommt">Doch behalten</button>' : '') . '<button class="link" name="was" value="fertig" data-frage="Nicht mehr nötig?">Von der Liste nehmen</button><button class="link" name="was" value="notiz">Notiz speichern</button><a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '">Zum Tag</a></div></details></div>', 'kal-tl-form');
        return $o . '<form method="get" action="' . self::a('/telefonliste') . '#z' . $z['id'] . '" id="ab' . $z['id'] . '">' . ($bereich !== 'anrufen' ? '<input type="hidden" name="bereich" value="' . $bereich . '">' : '') . '<input type="hidden" name="z" value="' . $z['id'] . '"></form>';
    }

    /** Aufgeklappte Zeile „Neue Zeit sagen“: Der Termin ist schon verlegt, es fehlt nur der Anruf. */
    private static function sagen(array $z, string $bereich): string {
        $t = $z['t']; $n = $z['neue'][0] ?? null;
        $o = '<p class="kal-tl-sagen">„' . ($n ? ($n['anruf'] ? 'Wir rufen Sie jetzt ' . self::wannSatz($n) . ' an. ' : 'Ihr Termin ist jetzt ' . self::wannSatz($n) . '. ') : '') . 'Der bisherige Termin ' . self::wannSatz($t) . ' entfällt.“</p>';
        if ($z['nummern']['ungeprueft']) $o .= '<p class="kal-tl-achtung">' . self::ico('warnung') . '<span>Nummer nicht hinterlegt. Bitte Name und Geburtsdatum erfragen.</span></p>';
        foreach ($z['nummern']['liste'] as $i => $x) if ($i || $x['wem'] !== '') $o .= '<p class="kal-tl-nr">' . ($i ? 'Andere Nummer: ' : '') . '<a class="kal-nr" data-kal-p href="tel:' . self::h((string)preg_replace('/[^0-9+]/', '', $x['nummer'])) . '">' . self::h(self::nr($x['nummer'])) . '</a>' . ($x['wem'] !== '' ? ' <strong>Das ist die Nummer von ' . self::h($x['wem']) . '.</strong>' : '') . '</p>';
        return $o . self::form('tl-schritt', ['id' => $z['id'], 'fassung' => $z['fassung'], 'bereich' => $bereich], '<label class="kal-tl-notiz">Notiz<input name="notiz" value="' . self::h($z['notiz']) . '" maxlength="' . Telefonliste::NOTIZ_MAX . '" autocomplete="off" data-kal-notiz></label>'
            . '<div class="kal-knoepfe"><button class="primary small" name="was" value="erreicht">Gesagt</button><button class="secondary small" name="was" value="nicht">Nicht erreicht</button>' . ($n ? '<a class="button secondary small" href="' . self::a('/verlegen?id=' . $n['id'] . '&klaerung=1&seite=telefonliste') . '">Andere Zeit</a>' : '')
            . '<details class="plus-menue"><summary class="ib" title="Mehr" aria-label="Mehr">' . self::ico('mehr') . '</summary><div class="plus-menue-liste"><button class="link" name="was" value="fertig" data-frage="Nicht mehr nötig?">Von der Liste nehmen</button><button class="link" name="was" value="notiz">Notiz speichern</button>' . ($n ? '<a href="' . self::a('/?tag=' . $n['tag'] . '&id=' . $n['id']) . '#t' . $n['id'] . '">Zum Termin</a>' : '') . '</div></details></div>', 'kal-tl-form');
    }

    /** Zeit zum Vorlesen: die, die der Patient kennt */
    private static function wannSatz(array $t): string { $t = ($t['bekannt'] ?? []) + $t; return ($t['tag'] === Zeit::heute() ? 'heute um ' . $t['uhr'] . ' Uhr' : 'am ' . Zeit::satz($t['tag'], $t['uhr'], !empty($t['anruf']))); }

    /** Zum Ausdrucken: nur wer noch offen ist, ohne Anlass */
    public static function druck(\PraxisherzModul $k): string {
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Telefonliste</title><link rel="stylesheet" href="' . self::datei('druck.css') . '"><script src="' . self::datei('kalender.js') . '" defer></script></head><body class="kal-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> <a href="' . self::a('/telefonliste') . '">Zurück</a> Der Ausdruck enthält Patientendaten. Bitte nicht offen liegen lassen.</p>'
            . '<p class="kopf"><span>' . self::h($k->praxis()['name']) . '</span><span>Stand ' . Zeit::kurz(Zeit::heute()) . ', ' . Zeit::uhrVon(Zeit::jetzt()) . ' Uhr</span></p><h1>Telefonliste</h1>';
        $zeilen = [...Telefonliste::zeilen($k, 'anrufen'), ...Telefonliste::zeilen($k, 'spaeter')];
        usort($zeilen, static fn(array $a, array $b): int => $a['t']['beginn'] <=> $b['t']['beginn']);
        if (!$zeilen) return $o . '<p>Es ist niemand anzurufen.</p></body></html>';
        $o .= '<p>Zuerst fragen, wer am Apparat ist. Termine, die nur in T2med stehen, fehlen hier.</p><table class="kal-tl-druck"><thead><tr><th>Termin</th><th>Patient</th><th>Telefon</th><th class="h">erreicht</th><th>neuer Termin am</th></tr></thead><tbody>';
        foreach ($zeilen as $z) $o .= '<tr><td><strong>' . implode('<br>', array_map(static function (array $t): string { $t = $t['bekannt'] + $t; return Zeit::kurz($t['tag']) . ' ' . $t['uhr']; }, $z['termine'])) . '</strong>' . ($z['sagen'] && $z['neue'] ? '<br>jetzt ' . Zeit::kurz($z['neue'][0]['tag']) . ' ' . $z['neue'][0]['uhr'] : '') . '</td><td><strong>' . self::h($z['t']['name']) . '</strong><br>' . (self::nurAufBand($z['t']) ? 'Name auf der Aufnahme' : self::geb($z['t']['patient']['geburtsdatum'])) . '<br>' . self::h($z['t']['art_name']) . '</td><td>'
            . ($z['nummern']['liste'] ? implode('<br>', array_map(static fn(array $n): string => self::h(self::nr($n['nummer'])) . ($n['wem'] !== '' ? ' (' . self::h($n['wem']) . ')' : ''), $z['nummern']['liste'])) : 'keine Nummer') . ($z['nummern']['ungeprueft'] ? '<br>nicht hinterlegt, Geburtsdatum erfragen' : '') . ($z['versuche'] ? '<br>' . self::h(Telefonliste::versuche($z)) : '') . '</td><td><span class="kasten"></span></td><td></td></tr>';
        return $o . '</tbody></table><p>Nach Gebrauch in den Aktenvernichter.</p></body></html>';
    }
}
