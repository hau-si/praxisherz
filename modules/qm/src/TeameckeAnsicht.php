<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Team-Ecke: Karte auf der ersten Seite des QM und die Seite neben dem Schwarzen Brett. Regeln in Teamecke.php. */
final class TeameckeAnsicht {
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private static function vorlegen(): bool { return !empty(Ansicht::$r['vorlegen']); }
    private static function leitet(): bool { return Teamecke::leitet(Ansicht::$login, self::vorlegen()); }
    private static function monat(string $m): string { return self::MONATE[(int)substr($m, 5)]; }
    private static function d(string $tag): string { return date('d.m.', (int)strtotime($tag)); }
    private static function kopf(string $id, string $symbol, string $titel, string $rechts = ''): string { return '<section class="card te-karte" id="' . $id . '"><div class="qm-bf-kopf"><h2 class="mit-icon">' . Ansicht::sym($symbol) . $titel . '</h2>' . $rechts . '</div>'; }
    private static function mehr(string $titel, string $inhalt): string { return '<details class="fold"><summary><strong>' . $titel . '</strong></summary>' . $inhalt . '</details>'; }

    private static function dankeZeile(array $d, string $hier, bool $loeschen = true): string {
        return '<div class="qm-beitrag' . ($d['an_login'] === Ansicht::$login ? ' te-ich' : '') . '"><p><strong>Danke an ' . ($d['an_login'] === Ansicht::$login ? 'Sie' : qm_h($d['an_name'])) . ':</strong> ' . qm_h($d['text']) . '</p><p class="muted fe-klein">von ' . qm_h($d['name']) . ' · ' . \PraxisherzModul::wann((int)$d['angelegt'], false) . ((int)$d['gefreut'] === 1 ? ' · hat sich gefreut' : '') . '</p>'
            . ($d['an_login'] === Ansicht::$login && (int)$d['gefreut'] === 0 ? Bau::form($hier, 'team-freut', ['id' => $d['id']], '<button class="secondary small mit-icon">' . Ansicht::sym('herz') . 'Freut mich</button>', 'te-freut') : '')
            . ($loeschen && Teamecke::dankeDarfWeg($d, Ansicht::$login, self::vorlegen()) ? Bau::loeschen($hier, 'team-danke-weg', ['id' => $d['id']], 'Karte löschen?') : '') . '</div>';
    }

    private static function meine(array $f): string { return array_column($f['antworten'], 'text', 'login')[Ansicht::$login] ?? ''; }

    private static function antwortFeld(array $f, string $ziel): string {
        $da = self::meine($f);
        $woche = $f['art'] === 'woche';
        return Bau::form($ziel, 'team-antwort', ['id' => $f['id']], '<label>' . ($woche ? 'Ihre Antwort' : 'Ihr Tipp') . '<input name="text" required maxlength="' . ($woche ? 200 : 80) . '" value="' . qm_h($da) . '"' . ($f['art'] === 'schaetz' ? ' inputmode="decimal"' : '') . '></label><button class="secondary">' . ($da !== '' ? 'Ändern' : ($woche ? 'Antworten' : 'Tippen')) . '</button>', 'qm-zeile te-zeile');
    }

    /** Karte unter dem Schwarzen Brett. */
    public static function karte(): string {
        if (!Teamecke::an()) return '';
        $f = Teamecke::aktuelle('woche');
        $o = '<section class="card" id="team"><div class="qm-bf-kopf"><h2><a href="' . qm_h(Ansicht::u('/teamecke')) . '">Team-Ecke</a></h2>' . Bau::ib(Ansicht::u('/teamecke') . '#danke', 'herz', 'Danke sagen', 'haupt') . '</div>';
        if ($f && $f['stand'] === 'offen') {
            $n = count($f['antworten']);
            $o .= '<p class="muted fe-klein">Frage der Woche</p><p class="te-frage">' . qm_h($f['frage']) . '</p>' . (self::meine($f) === '' ? self::antwortFeld($f, Ansicht::u('/')) : '') . ($n > 0 ? '<p><a href="' . qm_h(Ansicht::u('/teamecke')) . '#woche">' . ($n === 1 ? '1 Antwort' : $n . ' Antworten') . ' lesen</a></p>' : '');
        }
        $r = Teamecke::aktuelle('raten');
        if ($r && $r['stand'] === 'offen' && $r['bis'] >= date('Y-m-d') && self::meine($r) === '' && Teamecke::darfRaten($r, Ansicht::$login)) $o .= '<p><a href="' . qm_h(Ansicht::u('/teamecke')) . '#raten">' . Teamecke::ARTEN[$r['art']] . ': Tipps bis ' . self::d($r['bis']) . '</a></p>';
        // Karten an mich, auf die ich noch nicht reagiert habe, stehen vorn; der Hinweis auf der Startseite führt hierher.
        $danke = Teamecke::danke();
        $neu = static fn(array $d): bool => $d['an_login'] === Ansicht::$login && !$d['gefreut'];
        usort($danke, static fn(array $a, array $b): int => $neu($b) <=> $neu($a));
        $danke = array_slice($danke, 0, 2);
        foreach ($danke as $d) $o .= self::dankeZeile($d, Ansicht::u('/'), false);
        return $o . (!$danke && !$f ? '<p class="muted leerstand">Sagen Sie jemandem Danke.</p>' : '') . '</section>';
    }

    public static function seite(string $meldung, array $personen): string {
        if (!Teamecke::an()) return '<div class="qm fe">' . Ansicht::seitenkopf('brett', 'QM', 'Team-Ecke') . $meldung . '<section class="card">' . \PraxisherzModul::leer('herz', 'Die Team-Ecke ist ausgeschaltet. Ein Admin schaltet sie auf der ersten Seite des QM unter „Einstellungen“ ein.') . '</section></div>';
        $hier = Ansicht::u('/teamecke');
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('team', 'QM', 'Team-Ecke') . $meldung . self::amt($hier, $personen) . '<div class="te-raster"><div>' . self::danke($hier, $personen) . self::woche($hier) . '</div><div>' . self::raten($hier) . self::ziel($hier, $personen) . self::held($hier, $personen) . self::steck($hier) . '</div></div>';
        return $o . self::frueher() . (self::leitet() ? self::vorrat($hier) : '') . '</div>';
    }

    private static function amt(string $hier, array $personen): string {
        $a = Teamecke::amt();
        $o = '<section class="card te-amt"><p>' . ($a['login'] !== '' ? 'Spaßamt: <strong>' . qm_h($a['name']) . '</strong> bis ' . Ansicht::d($a['bis']) . '. ' : 'Das Spaßamt ist gerade frei. ') . '<span class="muted">Es stellt die Fragen, setzt das Team-Ziel und zieht den Helden des Alltags. Mitmachen ist freiwillig.</span></p>';
        if (self::vorlegen()) {
            $wahl = '<option value="">niemand</option>';
            foreach ($personen as $p) $wahl .= '<option value="' . qm_h($p['login']) . '"' . ($p['login'] === $a['login'] ? ' selected' : '') . '>' . qm_h($p['name']) . '</option>';
            $o .= self::mehr('Spaßamt übergeben', Bau::form($hier, 'team-amt', [], '<label>Wer?<select name="login">' . $wahl . '</select></label><label>Bis<input type="date" name="bis" value="' . qm_h($a['bis'] !== '' ? $a['bis'] : date('Y-m-d', (int)strtotime('+6 months'))) . '"></label><button class="secondary">Übergeben</button>', 'qm-zeile'));
        }
        return $o . '</section>';
    }

    private static function danke(string $hier, array $personen): string {
        $wahl = '<option value="">bitte wählen</option><optgroup label="Einzelne">';
        foreach ($personen as $p) if ($p['login'] !== Ansicht::$login) $wahl .= '<option value="' . qm_h($p['login']) . '">' . qm_h($p['name']) . '</option>';
        $wahl .= '</optgroup><optgroup label="Gemeinsam">' . Bau::wahl(Teamecke::GRUPPEN, '') . '</optgroup>';
        $o = self::kopf('danke', 'herz', 'Danke sagen') . Bau::form($hier . '#danke', 'team-danke', [], '<label>An<select name="an" required>' . $wahl . '</select></label><label>Wofür?<input name="text" required maxlength="200" placeholder="für die Hilfe am vollen Empfang"></label><button class="primary mit-icon">' . Ansicht::sym('herz') . 'Danke sagen</button>') . '<p class="muted fe-klein">Alle mit Zugang zum QM lesen mit. Bitte keine Patientennamen.</p>';
        $l = Teamecke::danke();
        foreach (array_slice($l, 0, 5) as $d) $o .= self::dankeZeile($d, $hier . '#danke');
        if (count($l) > 5) $o .= self::mehr('Frühere Karten', implode('', array_map(static fn(array $d): string => self::dankeZeile($d, $hier . '#danke'), array_slice($l, 5))));
        return $o . '</section>';
    }

    private static function woche(string $hier): string {
        $f = Teamecke::aktuelle('woche');
        $o = self::kopf('woche', 'sms', 'Frage der Woche');
        if (!$f) $o .= '<p class="muted leerstand">Noch keine Frage gestellt.</p>';
        else {
            $o .= '<p class="te-frage">' . qm_h($f['frage']) . '</p>';
            if ($f['stand'] === 'offen') $o .= self::antwortFeld($f, $hier . '#woche');
            foreach ($f['antworten'] as $a) $o .= '<div class="qm-beitrag"><p><strong>' . qm_h($a['name']) . ':</strong> ' . qm_h($a['text']) . '</p>' . ($a['login'] === Ansicht::$login || self::vorlegen() ? Bau::loeschen($hier . '#woche', 'team-antwort-weg', ['id' => $f['id'], 'login' => $a['login']], 'Antwort löschen?') : '') . '</div>';
        }
        if (self::leitet()) $o .= self::mehr('Neue Frage stellen', Bau::form($hier . '#woche', 'team-woche', [], self::ausVorrat(['woche']) . '<label>Oder selbst schreiben<input name="frage" maxlength="200"></label><button class="secondary">Frage stellen</button><p class="muted fe-klein">Die jetzige Frage wandert zu den früheren.</p>'));
        return $o . '</section>';
    }

    private static function ausVorrat(array $arten): string {
        $o = '';
        foreach ([[false, 'Noch nicht gestellt'], [true, 'Schon gestellt']] as [$alt, $titel]) {
            $t = '';
            foreach (Teamecke::vorrat() as $v) if (in_array($v['art'], $arten, true) && ((int)$v['verwendet'] > 0) === $alt) $t .= '<option value="' . $v['id'] . '">' . qm_h($v['frage'] . ($v['art'] === 'praxis' ? ' (Lösung: ' . ($v['woher'] !== '' ? $v['woher'] : 'selbst ermitteln') . ')' : '')) . '</option>';
            if ($t !== '') $o .= '<optgroup label="' . $titel . '">' . $t . '</optgroup>';
        }
        return '<label>Aus dem Vorrat<select name="vorrat"><option value="">bitte wählen</option>' . $o . '</select></label>';
    }

    private static function raten(string $hier): string {
        $f = Teamecke::aktuelle('raten');
        $o = self::kopf('raten', 'hilfe', $f ? Teamecke::ARTEN[$f['art']] : 'Schätzfrage');
        $heute = date('Y-m-d');
        if (!$f) $o .= '<p class="muted leerstand">Gerade gibt es nichts zu raten.</p>';
        else {
            $offen = $f['stand'] === 'offen';
            $n = count($f['antworten']);
            $o .= '<p class="te-frage">' . qm_h($f['frage']) . '</p>' . ($f['gewinn'] !== '' ? '<p>Zu gewinnen: <strong>' . qm_h($f['gewinn']) . '</strong></p>' : '');
            if ($offen) {
                $laeuft = $f['bis'] >= $heute;
                if ($laeuft && Teamecke::darfRaten($f, Ansicht::$login)) $o .= self::antwortFeld($f, $hier . '#raten');
                elseif ($laeuft) $o .= '<p class="muted">Sie kennen die Lösung, diesmal raten die anderen.</p>';
                $o .= '<p class="muted fe-klein">' . ($n === 1 ? '1 Tipp' : $n . ' Tipps') . ($laeuft ? ' bisher, möglich bis zum ' . self::d($f['bis']) : '. Die Zeit ist vorbei, gleich wird aufgelöst.') . ' Alle Tipps bleiben bis zur Auflösung verdeckt.</p>';
                if (self::leitet()) $o .= Bau::form($hier . '#raten', 'team-aufloesen', ['id' => $f['id']], ($f['loesung'] === '' ? '<label>Lösung<input name="loesung" required maxlength="100"></label>' : '') . '<button class="secondary" data-frage="Jetzt auflösen? Danach sind keine Tipps mehr möglich.">Auflösen</button>', 'qm-zeile');
            } else {
                $o .= '<div class="qm-fueruns"><h3>Lösung: ' . qm_h($f['loesung']) . '</h3><p>' . ($f['gewinner'] !== '' ? 'Gewonnen hat <strong>' . qm_h($f['gewinner']) . '</strong>.' : 'Diesmal lag niemand richtig.') . '</p></div>'
                    . ($n > 0 ? '<p class="muted">' . qm_h(implode(' · ', array_map(static fn(array $a): string => $a['name'] . ': ' . $a['text'], $f['antworten']))) . '</p>' : '');
            }
        }
        if (self::leitet() && (!$f || $f['stand'] !== 'offen')) $o .= self::mehr('Neue Frage starten', Bau::form($hier . '#raten', 'team-raten', [], self::ausVorrat(['wissen', 'praxis']) . '<label>Oder selbst schreiben<input name="frage" maxlength="200"></label><label>Art der eigenen Frage<select name="art"><option value="schaetz">Schätzfrage: Wer am nächsten liegt, gewinnt</option><option value="quiz">Quizfrage: Unter den Richtigen entscheidet das Los</option></select></label>'
            . '<div class="qm-felder"><label>Zu gewinnen <small>freiwillig</small><input name="gewinn" maxlength="100" placeholder="ein Kaffee nach Wahl"></label><label>Tipps bis<input type="date" name="bis" required value="' . date('Y-m-d', (int)strtotime('+14 days')) . '"></label></div><button class="secondary">Starten</button><p class="muted fe-klein">Zahlen aus der Praxis nur als Summe, nie zu einzelnen Personen.</p>'));
        return $o . '</section>';
    }

    private static function held(string $hier, array $personen): string {
        $h = Teamecke::helden();
        $monat = Teamecke::ziehMonat(count($personen));
        $o = self::kopf('held', 'stern', 'Held des Alltags') . ($h ? '<p class="te-frage">' . self::monat($h[0]['monat']) . ': ' . qm_h($h[0]['name']) . '</p>' : '');
        $o .= '<p class="muted">Jede Danke-Karte an eine einzelne Person ist ein Los, einmal im Monat wird gezogen. Eine Rangliste gibt es nicht.</p>';
        if ($monat !== '') {
            $t = Teamecke::lostopf($monat); $min = Teamecke::mindestens(count($personen));
            $o .= '<p>' . ($t['karten'] === 1 ? '1 Los' : $t['karten'] . ' Lose') . ' im ' . self::monat($monat) . '.' . ($t['personen'] < $min ? ' <span class="muted">Gezogen wird, sobald ' . $min . ' verschiedene Personen eine Karte haben (jetzt ' . $t['personen'] . ').</span>' : '') . '</p>'
                . (self::leitet() && $t['personen'] >= $min ? Bau::knopf($hier . '#held', 'team-ziehen', [], 'Für ' . self::monat($monat) . ' ziehen', 'stern', 'secondary', 'Jetzt ziehen? Das geht einmal je Monat.') : '');
        }
        return $o . '</section>';
    }

    private static function ziel(string $hier, array $personen): string {
        $z = Teamecke::ziel();
        $o = self::kopf('ziel', 'flagge', 'Team-Ziel');
        if (!$z) $o .= '<p class="muted leerstand">Noch kein Ziel gesetzt.</p>';
        else {
            $fertig = (int)$z['geschafft'] > 0;
            $o .= '<p class="te-frage">' . qm_h($z['titel']) . '</p>';
            if ($z['art'] === 'lesen') {
                $s = Teamecke::lesestand($personen);
                $fertig = $s['soll'] > 0 && $s['ist'] === $s['soll'];
                $o .= $s['soll'] > 0 ? '<progress class="qm-balken" max="' . $s['soll'] . '" value="' . $s['ist'] . '" aria-label="Lesebestätigungen"></progress><p class="muted">' . $s['ist'] . ' von ' . $s['soll'] . ' Lesebestätigungen am Schwarzen Brett in diesem Monat, rechtzeitig. Gezählt wird nur fürs ganze Team.</p>' : '<p class="muted">Diesen Monat gab es noch nichts zu bestätigen.</p>';
            }
            $o .= '<p>Belohnung: <strong>' . qm_h($z['belohnung']) . '</strong> ' . ($fertig ? Ansicht::tag('geschafft', 'ok') : '') . '</p>';
            if (self::leitet() && !$fertig && $z['art'] === 'hand') $o .= Bau::knopf($hier . '#ziel', 'team-ziel-ok', ['id' => $z['id']], 'Geschafft', 'haken');
        }
        if (self::leitet()) $o .= self::mehr('Neues Ziel setzen', Bau::form($hier . '#ziel', 'team-ziel', [], '<label>Ziel<input name="titel" required maxlength="150"></label><label>Belohnung<input name="belohnung" required maxlength="100" placeholder="Pizza am Freitag"></label><label>Geschafft, wenn<select name="art"><option value="hand">jemand es abhakt</option><option value="lesen">alle Mitteilungen am Brett rechtzeitig bestätigt sind</option></select></label><button class="secondary">Ziel setzen</button>'));
        return $o . '</section>';
    }

    private static function steck(string $hier): string {
        $o = self::kopf('steckbriefe', 'person', 'Steckbriefe');
        $l = Teamecke::steckbriefe();
        $mein = [];
        foreach ($l as $s) {
            if ($s['login'] === Ansicht::$login) $mein = $s;
            $o .= '<div class="qm-beitrag"><p><strong>' . qm_h($s['name']) . '</strong></p>';
            foreach (Teamecke::STECK as $f => $t) if ($s[$f] !== '') $o .= '<p><span class="muted">' . $t . ':</span> ' . qm_h($s[$f]) . '</p>';
            $o .= ($s['login'] === Ansicht::$login || self::vorlegen() ? Bau::loeschen($hier . '#steckbriefe', 'team-steck-weg', ['login' => $s['login']], 'Steckbrief löschen?') : '') . '</div>';
        }
        if (!$l) $o .= '<p class="muted leerstand">Neu im Team? Stellen Sie sich kurz vor.</p>';
        $felder = '';
        foreach (Teamecke::STECK as $f => $t) $felder .= '<label>' . $t . ($f === 'als' ? '' : ' <small>freiwillig</small>') . '<input name="' . $f . '" maxlength="150"' . ($f === 'als' ? ' required' : '') . ' value="' . qm_h($mein[$f] ?? '') . '"></label>';
        return $o . self::mehr($mein ? 'Meinen Steckbrief ändern' : 'Meinen Steckbrief schreiben', Bau::form($hier . '#steckbriefe', 'team-steck', $mein ? ['vorher' => Teamecke::vorher($mein)] : [], $felder . '<button class="secondary">Speichern</button>')) . '</section>';
    }

    private static function frueher(): string {
        $o = '';
        foreach (Teamecke::fruehere() as $f) $o .= '<div class="qm-beitrag"><p><strong>' . qm_h($f['frage']) . '</strong> <span class="muted">' . Ansicht::d((int)$f['angelegt']) . '</span></p>' . ($f['loesung'] !== '' ? '<p>Lösung: ' . qm_h($f['loesung']) . ($f['gewinner'] !== '' ? ', gewonnen hat ' . qm_h($f['gewinner']) : '') . '</p>' : '')
            . ($f['antworten'] ? '<p class="muted">' . qm_h(implode(' · ', array_map(static fn(array $a): string => $a['name'] . ': ' . $a['text'], $f['antworten']))) . '</p>' : '') . '</div>';
        return $o === '' ? '' : '<section class="card">' . self::mehr('Frühere Fragen', $o) . '</section>';
    }

    private static function vorrat(string $hier): string {
        $l = Teamecke::vorrat();
        $offen = count(array_filter($l, static fn(array $v): bool => (int)$v['verwendet'] === 0));
        $o = Bau::form($hier . '#vorrat', 'team-vorrat', [], '<label>Art<select name="art">' . Bau::wahl(Teamecke::VORRAT, 'woche') . '</select></label><label>Frage<input name="frage" required maxlength="200"></label><label>Lösung <small>oder woher sie kommt; nur bei Schätzfragen</small><input name="loesung" maxlength="100"></label>'
            . '<label>Passt im <small>freiwillig</small><select name="monat"><option value="">immer</option>' . Bau::wahl(self::MONATE, '') . '</select></label><button class="secondary">Aufnehmen</button>', 'qm-zeile') . '<p class="muted fe-klein">Bitte nichts zu Gesundheit, Aussehen, Glauben, Politik oder Geld. Niemand soll sich erklären müssen.</p>';
        foreach (Teamecke::VORRAT as $art => $t) {
            $o .= '<h3>' . $t . '</h3>';
            foreach ($l as $v) if ($v['art'] === $art) $o .= '<div class="qm-beitrag"><p>' . qm_h($v['frage']) . '</p><p class="muted fe-klein">' . implode(' · ', array_filter([(int)$v['verwendet'] > 0 ? 'gestellt am ' . Ansicht::d((int)$v['verwendet']) : 'noch nicht gestellt', (int)$v['monat'] > 0 ? self::MONATE[(int)$v['monat']] : '', $v['woher'] !== '' ? 'Lösung: ' . qm_h($v['woher']) : ''])) . '</p>' . Bau::loeschen($hier . '#vorrat', 'team-vorrat-weg', ['id' => $v['id']], 'Frage aus dem Vorrat löschen?') . '</div>';
        }
        return '<section class="card" id="vorrat">' . self::mehr('Fragenvorrat (' . $offen . ' noch nicht gestellt)', $o) . '</section>';
    }
}
