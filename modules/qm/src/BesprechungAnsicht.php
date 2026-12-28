<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Seite „Teambesprechung“ (Entwurf A, 24.12.2026): links Termine, „Thema vorschlagen“ und die eigenen Aufgaben, rechts die Besprechung oder ihr Protokoll. „Vorführen“
 * (aus Entwurf C) zeigt denselben Block #bs-live ein Thema nach dem anderen. qm.js speichert die Felder beim Tippen und holt den Block regelmäßig neu;
 * jeder Teil mit data-bs-k wird einzeln ausgetauscht, nie einer, in dem gerade jemand schreibt.
 */
final class BesprechungAnsicht {
    private const KURZ = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    private static function sym(string $s): string { return Ansicht::sym($s); }
    private static function leiten(): bool { return !empty(Ansicht::$r['vorlegen']); }

    /** Darf an dieser Besprechung mitschreiben: wer leitet, als Leitung oder Protokoll eingetragen ist oder QM-Dokumente schreiben darf. */
    public static function schreibt(array $b): bool { return !empty(Ansicht::$r['schreiben']) || Besprechung::leitet($b, Ansicht::$login, self::leiten()); }

    private static function wochentag(string $tag): string { return self::KURZ[(int)date('N', (int)strtotime($tag))]; }

    /** „Heute, 13:00“ bzw. „Mi 27.01.2027, 13:00“. */
    private static function wann(array $b): string { return ($b['tag'] === Besprechung::heute() ? 'Heute' : self::wochentag($b['tag']) . ' ' . Ansicht::d($b['tag'])) . ', ' . $b['uhr']; }
    private static function themenZahl(int $n): string { return $n === 1 ? '1 Thema' : $n . ' Themen'; }
    private static function text(string $t): string { return nl2br(qm_h($t)); }

    /** Formular mit einem Knopf. */
    private static function form(string $aktion, array $felder, string $inhalt, string $klasse = '', string $extra = ''): string {
        $o = '<form method="post" action="' . qm_h(Ansicht::u('/besprechung')) . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . $extra . '>' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . $k . '" value="' . qm_h((string)$w) . '">';
        return $o . $inhalt . '</form>';
    }

    private static function personenWahl(array $personen, string $an, string $anName, string $leer): string {
        $o = '<option value="">' . qm_h($leer) . '</option>';
        $da = false;
        foreach ($personen as $p) { $da = $da || $p['login'] === $an; $o .= '<option value="' . qm_h($p['login']) . '"' . ($p['login'] === $an ? ' selected' : '') . '>' . qm_h($p['name']) . '</option>'; }
        return $o . ($an !== '' && !$da ? '<option value="' . qm_h($an) . '" selected>' . qm_h($anName !== '' ? $anName : $an) . '</option>' : '');
    }

    public static function seite(array $q, string $meldung, array $personen): string {
        Besprechung::pflege();
        if ($n = Besprechung::naechste()) Besprechung::vorschlaege($n);   // vor der Terminliste, sonst zählt sie neue Vorschläge erst beim nächsten Mal
        $zahl = static fn(string $k): int => is_string($q[$k] ?? null) && ctype_digit($q[$k]) && strlen($q[$k]) < 10 ? (int)$q[$k] : 0;
        $b = $zahl('b') > 0 ? Besprechung::eine($zahl('b')) : null;
        if ($b && $b['stand'] === 'entfallen') $b = null;
        $fehlt = $zahl('b') > 0 && !$b;
        $neu = self::leiten() && ($q['neu'] ?? '') === '1';
        $serie = self::leiten() && $zahl('serie') > 0 ? Besprechung::serie($zahl('serie')) : null;
        $alle = ($q['protokolle'] ?? '') === '1';
        if (!$b && !$fehlt && !$neu && !$serie && !$alle) $b = Besprechung::naechste() ?? Besprechung::letzte();
        $vor = $b && $b['stand'] === 'offen' && ($q['vorfuehren'] ?? '') === '1';
        if ($vor) return '<div class="qm bs">' . self::live($b, $personen, true) . '</div>';
        $offen = $b && $b['stand'] === 'offen';
        $o = '<div class="qm bs">' . Ansicht::seitenkopf('besprechung', 'QM', 'Teambesprechung') . $meldung . self::rueck($q)
            . '<div class="bs-raster' . ($neu || $serie || $alle || $zahl('b') > 0 ? ' zuerst' : '') . '"><div class="bs-links">' . self::termine($b) . self::vorschlagen($offen ? $b : null) . self::meine() . '</div><div class="bs-rechts">';
        if ($neu || $serie) $o .= self::terminFormular($serie, $personen);
        elseif ($alle) $o .= self::suche(is_string($q['q'] ?? null) ? mb_substr($q['q'], 0, 100) : '');
        elseif ($offen && ($q['aendern'] ?? '') === '1' && Besprechung::leitet($b, Ansicht::$login, self::leiten())) $o .= self::aendern($b, $personen);
        elseif ($offen) $o .= self::live($b, $personen, false);
        elseif ($b) $o .= self::protokoll($b, ($q['r'] ?? '') === 'abschluss-' . $b['id']);
        elseif ($fehlt) $o .= '<section class="card">' . \PraxisherzModul::leer('team', 'Dieser Termin ist abgesagt oder nicht mehr da.') . '</section>';
        else $o .= '<section class="card">' . \PraxisherzModul::leer('team', 'Themen sammeln, gemeinsam besprechen, Aufgaben verteilen. Das Protokoll entsteht nebenbei.' . (self::leiten() ? '' : ' Einen Termin legt an, wer QM-Dokumente vorlegen darf.'),
            self::leiten() ? '<a class="button primary mit-icon" href="' . qm_h(Ansicht::u('/besprechung', ['neu' => '1'])) . '">' . self::sym('plus') . 'Ersten Termin anlegen</a>' : '') . '</section>';
        return $o . '</div></div></div>';
    }

    /** „Rückgängig“ nach Abschluss, Absage und Erledigen: Formular, das qm.js an der Meldung unten anbietet. */
    private static function rueck(array $q): string {
        if (!is_string($q['r'] ?? null) || !preg_match('/^(abschluss|absage|erledigt)-([0-9]{1,9})$/D', $q['r'], $m)) return '';
        [$aktion, $text] = ['abschluss' => ['bs-oeffnen', 'Abgeschlossen und allen vorgelegt.'], 'absage' => ['bs-absage-zurueck', 'Termin abgesagt. Die Themen kommen zum nächsten Mal.'], 'erledigt' => ['bs-offen', 'Aufgabe erledigt.']][$m[1]];
        return self::form($aktion, ['id' => $m[2]], '', 'bs-rueck', ' hidden data-bs-rueck="' . qm_h($text) . '" data-sekunden="' . ($m[1] === 'abschluss' ? 60 : 20) . '"');
    }

    // ---- Linke Spalte -------------------------------------------------------------------------------------------------------

    private static function termine(?array $an): string {
        $zeile = static fn(int $id, string $farbe, string $titel, string $klein, string $klasse = ''): string => '<a class="vg-zeile ' . $farbe . $klasse . ($an && $an['id'] === $id ? ' aktiv" aria-current="true' : '') . '" href="' . qm_h(Ansicht::u('/besprechung', ['b' => $id])) . '"><strong>' . $titel . '</strong><small>' . $klein . '</small></a>';
        $o = '<aside class="vg-spalte"><div class="vg-kopf"><h2>Termine</h2>' . (self::leiten() ? '<span class="vg-kopf-knoepfe"><a class="ib haupt" href="' . qm_h(Ansicht::u('/besprechung', ['neu' => '1'])) . '" title="Neuer Termin" aria-label="Neuer Termin">' . self::sym('plus') . '</a></span>' : '') . '</div><div class="vg-liste">';
        $heute = Besprechung::heute();
        $offene = Besprechung::offene();
        foreach ($offene as $b) {
            $n = count(Besprechung::themen((int)$b['id']));
            $regel = Besprechung::regel((int)$b['serie']);
            $laeuft = $b['tag'] === $heute && Besprechung::begonnen((int)$b['id']);
            $o .= $zeile($b['id'], $b['tag'] < $heute ? 'gelb' : ($b['tag'] === $heute ? 'gruen' : 'grau'), self::wann($b), ($regel !== '' && !$laeuft ? $regel . ' · ' : '') . self::themenZahl($n) . ($laeuft ? ' · läuft' : ($b['tag'] < $heute ? ' · noch nicht abgeschlossen' : '')));
        }
        $fertig = Besprechung::protokolle('', 4);
        foreach (array_slice($fertig, 0, 3) as $b) $o .= $zeile($b['id'], 'grau', Ansicht::d($b['tag']), 'Protokoll · ' . $b['gelesen'] . ' von ' . $b['alle'] . ' gelesen', ' bs-alt');
        if (!$offene && !$fertig) $o .= '<p class="vg-leer">Noch kein Termin.</p>';
        return $o . '</div>' . ($fertig ? '<a class="bs-mehr" href="' . qm_h(Ansicht::u('/besprechung', ['protokolle' => '1'])) . '">Alle Protokolle und Suche</a>' : '') . '</aside>';
    }

    private static function vorschlagen(?array $b): string {
        $ziel = $b ?? Besprechung::naechste();
        return '<section class="card" id="vorschlagen"><h2>Thema vorschlagen</h2>' . self::form('bs-vorschlagen', $b ? ['b' => $b['id']] : [], '<label class="qm-unsichtbar" for="bs-thema">Worüber wollen wir reden?</label>'
            . '<textarea id="bs-thema" name="text" rows="2" required maxlength="' . Besprechung::MAX_THEMA . '" placeholder="Worüber wollen wir reden?"></textarea><button class="secondary">Auf die Liste</button>')
            . '<p class="muted bs-klein">' . ($ziel ? 'Für ' . ($ziel['tag'] === Besprechung::heute() ? 'heute' : self::wochentag($ziel['tag']) . ' ' . date('d.m.', (int)strtotime($ziel['tag']))) . ' · kann jeder, jederzeit' : 'Kommt auf die Liste, sobald ein Termin steht.') . '</p></section>';
    }

    private static function meine(): string {
        $a = Besprechung::meineAufgaben(Ansicht::$login);
        if (!$a) return '';
        $o = '<section class="card" id="aufgaben"><h2>Meine Aufgaben daraus</h2><ul class="bs-meine">';
        foreach ($a as $x) $o .= '<li><div>' . qm_h($x['text']) . '<small class="muted">' . ($x['bis'] !== '' ? 'bis ' . Ansicht::d($x['bis']) . ' · ' : '') . 'vom <a href="' . qm_h(Ansicht::u('/besprechung', ['b' => $x['besprechung']])) . '">' . Ansicht::d($x['tag']) . '</a></small></div>' . self::spaet($x)
            . self::form('bs-erledigt', ['id' => $x['id']], '<button class="secondary small">Erledigt</button>') . '</li>';
        return $o . '</ul></section>';
    }

    private static function spaet(array $a): string { return $a['bis'] !== '' && $a['bis'] < Besprechung::heute() ? Ansicht::tag('überfällig', 'err') : ''; }

    // ---- Besprechung --------------------------------------------------------------------------------------------------------

    /** Der Block, den mehrere PCs gleichzeitig offen haben. */
    public static function live(array $b, array $personen, bool $vor): string {
        $mehr = Besprechung::vorschlaege($b);
        $inhalt = self::teile($b, $personen, $vor, $mehr);
        return '<section class="card bs-karte' . ($vor ? ' bs-vor' : '') . '" id="bs-live" data-b="' . $b['id'] . '" data-marke="' . md5($inhalt) . '" data-vor="' . ($vor ? '1' : '') . '">' . $inhalt . '</section>';
    }

    /** Inhalt von #bs-live für das regelmäßige Holen. @return array{html:string,marke:string} */
    public static function stand(array $b, array $personen, bool $vor): array {
        $html = self::teile($b, $personen, $vor, Besprechung::vorschlaege($b));
        return ['html' => $html, 'marke' => md5($html)];
    }

    private static function teile(array $b, array $personen, bool $vor, int $mehr): string {
        $darf = self::schreibt($b);
        $leitet = Besprechung::leitet($b, Ansicht::$login, self::leiten());
        $themen = Besprechung::themen((int)$b['id']);
        $ziel = Ansicht::u('/besprechung', ['b' => $b['id']]);
        $n = count($themen);
        if ($vor) $o = '<div class="bs-vkopf" data-bs-k="kopf"><span>Teambesprechung ' . Ansicht::d($b['tag']) . ($n ? ' · Thema <span data-bs-nr>1</span> von ' . $n : '') . '</span><span class="tag" data-bs-uhr></span><a class="ib" href="' . qm_h($ziel) . '" title="Vorführen beenden" aria-label="Vorführen beenden">' . self::sym('schliessen') . '</a></div>';
        else {
            $wer = array_filter([$b['uhr'] . ' Uhr', $b['leitung_name'] !== '' ? 'Leitung: ' . $b['leitung_name'] : '', $b['protokoll_name'] !== '' ? 'Protokoll: ' . $b['protokoll_name'] : '']);
            $o = '<div data-bs-k="kopf"><div class="bs-kopf"><div><h2>Teambesprechung ' . ($b['tag'] === Besprechung::heute() ? 'heute, ' : 'am ') . Ansicht::d($b['tag']) . '</h2><p class="muted">' . qm_h(implode(' · ', $wer))
                . ($b['plan'] !== $b['tag'] && (int)$b['fest'] === 0 ? ' · verschoben, ' . self::wochentag($b['plan']) . ' ' . date('d.m.', (int)strtotime($b['plan'])) . ' ist geschlossen' : '') . '</p></div><div class="bs-knoepfe">'
                . ($leitet ? '<a class="ib" href="' . qm_h(Ansicht::u('/besprechung', ['b' => $b['id'], 'aendern' => '1'])) . '" title="Termin ändern" aria-label="Termin ändern">' . self::sym('bearbeiten') . '</a>' : '')
                . ($n ? '<a class="button secondary mit-icon" href="' . qm_h(Ansicht::u('/besprechung', ['b' => $b['id'], 'vorfuehren' => '1'])) . '">' . self::sym('bildschirm') . 'Vorführen</a>' : '')
                . '<a class="button secondary mit-icon" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/besprechung/druck', ['b' => $b['id']])) . '">' . self::sym('drucken') . 'Drucken</a></div></div>' . self::leute($b, $personen, $darf) . '</div>'
                . self::letztesMal($b, $darf);
        }
        $o .= '<ol class="bs-themen">';
        foreach ($themen as $t) $o .= self::thema($t, $personen, $darf, $vor);
        $o .= '</ol>';
        if (!$n) $o .= '<div data-bs-k="leer">' . \PraxisherzModul::leer('team', 'Noch keine Themen. Jeder kann links eines vorschlagen.') . '</div>';
        if ($mehr > 0 && !$vor) $o .= '<p class="muted bs-klein" data-bs-k="mehr">' . ($mehr === 1 ? 'Ein weiteres neues Dokument steht' : $mehr . ' weitere neue Dokumente stehen') . ' im <a href="' . qm_h(Ansicht::u('/handbuch')) . '">Handbuch</a>.</p>';
        return $o . ($vor ? self::vorFuss($themen, $darf, $ziel) : self::fuss($b, $themen, $leitet));
    }

    private static function leute(array $b, array $personen, bool $darf): string {
        $o = '<div class="bs-leute" role="group" aria-label="Wer ist dabei?">';
        foreach (Besprechung::anwesende($b, $personen) as $p) {
            $innen = '<span class="avatar klein' . ($p['farbe'] > 0 ? ' pf-' . $p['farbe'] : '') . '" aria-hidden="true">' . qm_h(mb_substr(Dokumente::kuerzel($p['name']), 0, 2)) . '</span>' . qm_h($p['name']) . ($p['da'] ? self::sym('haken') : ($p['abwesend'] ? ' · abwesend' : ' · nicht dabei'));
            $o .= $darf ? '<button type="button" class="bs-person" data-bs-tun="da" data-login="' . qm_h($p['login']) . '" data-an="' . ($p['da'] ? '0' : '1') . '" aria-pressed="' . ($p['da'] ? 'true' : 'false') . '">' . $innen . '</button>' : '<span class="bs-person' . ($p['da'] ? '' : ' nicht') . '">' . $innen . '</span>';
        }
        return $o . '</div>';
    }

    private static function letztesMal(array $b, bool $darf): string {
        $a = Besprechung::vomLetztenMal($b);
        if (!$a) return '';
        $fertig = count(array_filter($a, static fn(array $x): bool => (int)$x['erledigt'] > 0));
        $o = '<div class="bs-letztes" data-bs-k="letztes"><div class="bs-tk"><h3>Vom letzten Mal</h3><span class="muted">' . (count($a) === 1 ? '1 Aufgabe' : count($a) . ' Aufgaben') . ', ' . $fertig . ' erledigt</span></div><ul>';
        foreach ($a as $x) {
            $da = (int)$x['erledigt'] > 0;
            $weiter = !$da && (int)$x['weiter'] === (int)$b['id'];
            $mein = $darf || $x['login'] === Ansicht::$login;
            $o .= '<li>' . ($da ? Ansicht::tag('erledigt', 'ok') : Ansicht::tag('offen', $weiter ? 'warn' : 'err')) . '<span class="bs-was">' . qm_h($x['text']) . '</span><small class="muted">' . qm_h($x['name'] !== '' ? $x['name'] : 'ohne Person') . ($x['bis'] !== '' ? ' · bis ' . date('d.m.', (int)strtotime($x['bis'])) : '') . '</small>'
                . ($mein && !$da ? '<span class="bs-aktionen"><button type="button" class="secondary small" data-bs-tun="erledigt" data-id="' . $x['id'] . '">Erledigt</button>' . ($darf && !$weiter ? '<button type="button" class="secondary small" data-bs-tun="weiter" data-id="' . $x['id'] . '">Weiter offen</button>' : '') . '</span>' : '') . '</li>';
        }
        return $o . '</ul></div>';
    }

    private static function thema(array $t, array $personen, bool $darf, bool $vor): string {
        $id = (int)$t['id'];
        $vertagt = (int)$t['vertagt'] === 1;
        $quelle = Besprechung::QUELLEN[$t['quelle']] ?? null;
        $titel = $t['link'] !== '' && !$vor ? '<a href="' . qm_h(Ansicht::u('') . $t['link']) . '">' . qm_h($t['titel']) . '</a>' : qm_h($t['titel']);
        $leer = trim($t['ergebnis']) === '' && !$t['aufgaben'];
        $o = '<li class="bs-thema' . ($vertagt ? ' vertagt' : '') . '" data-bs-k="t' . $id . '" data-id="' . $id . '"><div class="bs-nr"></div><div class="bs-inhalt"><div class="bs-tk"><h3>' . $titel . '</h3><span class="bs-knoepfe">' . ($quelle ? Ansicht::tag($quelle[0], $quelle[1]) : '');
        if (!$vor) $o .= ($darf ? '<button type="button" class="ib" data-bs-tun="' . ($vertagt ? 'heute' : 'vertagen') . '" data-id="' . $id . '" title="' . ($vertagt ? 'Doch heute besprechen' : 'Vertagen') . '" aria-label="' . ($vertagt ? 'Doch heute besprechen' : 'Vertagen') . '">' . self::sym($vertagt ? 'rueckgaengig' : 'kalender') . '</button>' : '')
            . ($leer && ($darf || ($t['quelle'] === '' && $t['login'] === Ansicht::$login)) ? '<button type="button" class="ib" data-bs-tun="weg" data-id="' . $id . '" title="Von der Liste nehmen" aria-label="Von der Liste nehmen">' . self::sym('schliessen') . '</button>' : '');
        $o .= '</span></div>' . ($t['unter'] !== '' ? '<p class="muted bs-unter">' . qm_h($t['unter']) . '</p>' : '') . ($t['text'] !== '' ? '<p class="bs-text">' . self::text($t['text']) . '</p>' : '');
        if ($vertagt) $o .= '<p class="bs-unter"><b>Vertagt.</b> Kommt zum nächsten Termin.</p>';
        if ($darf) $o .= '<textarea data-bs-feld="ergebnis" data-id="' . $id . '" rows="' . ($vor ? 4 : 1) . '" maxlength="' . Besprechung::MAX_ERGEBNIS . '" aria-label="Ergebnis: ' . qm_h($t['titel']) . '" placeholder="Was wurde besprochen oder beschlossen?">' . qm_h($t['ergebnis']) . '</textarea>';
        elseif (trim($t['ergebnis']) !== '') $o .= '<p class="bs-text">' . self::text($t['ergebnis']) . '</p>';
        foreach ($t['aufgaben'] as $a) $o .= $darf ? self::aufgabe($a, $personen) : '<p class="bs-aufgabe">' . Ansicht::tag('Aufgabe', 'ok') . '<span>' . qm_h($a['text']) . '</span><small class="muted">' . qm_h($a['name']) . ($a['bis'] !== '' ? ' · bis ' . Ansicht::d($a['bis']) : '') . '</small></p>';
        if ($darf && !$vertagt) $o .= '<button type="button" class="bs-plus" data-bs-tun="aufgabe" data-id="' . $id . '">' . self::sym('plus') . 'Aufgabe</button>';
        return $o . '</div></li>';
    }

    private static function aufgabe(array $a, array $personen): string {
        $id = (int)$a['id'];
        return '<div class="bs-aufgabe" data-aufgabe="' . $id . '">' . Ansicht::tag('Aufgabe', 'ok') . '<input type="text" data-bs-feld="text" data-id="' . $id . '" maxlength="' . Besprechung::MAX_AUFGABE . '" value="' . qm_h($a['text']) . '" placeholder="Was ist zu tun?" aria-label="Aufgabe">'
            . '<select data-bs-feld="login" data-id="' . $id . '" aria-label="Wer macht es?">' . self::personenWahl($personen, $a['login'], $a['name'], 'Wer?') . '</select><input type="date" data-bs-feld="bis" data-id="' . $id . '" value="' . qm_h($a['bis']) . '" aria-label="Bis wann?" title="Bis wann?">'
            . '<button type="button" class="ib rot" data-bs-tun="aufgabe-weg" data-id="' . $id . '" data-loeschen="Aufgabe löschen?" title="Aufgabe löschen" aria-label="Aufgabe löschen">' . self::sym('loeschen') . '</button></div>';
    }

    private static function fuss(array $b, array $themen, bool $leitet): string {
        $n = Besprechung::naechste($b);
        $ohne = count(array_filter($themen, static fn(array $t): bool => (int)$t['vertagt'] === 1 || (trim($t['ergebnis']) === '' && !$t['aufgaben'])));
        $satz = ($n ? 'Nächster Termin: ' . Ansicht::d($n['tag']) . '. ' : '') . ($b['tag'] <= Besprechung::heute() && $ohne > 0 ? ($ohne === 1 ? '1 Thema ohne Ergebnis kommt' : $ohne . ' Themen ohne Ergebnis kommen') . ' von selbst mit.' : 'Offene Themen kommen von selbst mit.');
        return '<div class="bs-fuss" data-bs-k="fuss" id="abschluss"><span class="muted">' . $satz . '</span>' . ($leitet && $b['tag'] <= Besprechung::heute() ? self::form('bs-abschliessen', ['id' => $b['id']], '<button>Abschließen und allen vorlegen</button>') : '') . '</div>';
    }

    private static function vorFuss(array $themen, bool $darf, string $ziel): string {
        if (!$themen) return '';
        $o = '<div class="bs-vfuss" data-bs-k="fuss">' . ($darf ? '<button type="button" class="secondary" data-bs-vertagen>Vertagen</button>' : '<span></span>') . '<div class="bs-punkte" role="group" aria-label="Themen">';
        foreach ($themen as $i => $t) $o .= '<button type="button" class="' . ((int)$t['vertagt'] === 1 ? 'vertagt' : (trim($t['ergebnis']) !== '' || $t['aufgaben'] ? 'fertig' : '')) . '" data-bs-zu="' . $t['id'] . '" title="' . qm_h($t['titel']) . '" aria-label="Thema ' . ($i + 1) . ': ' . qm_h($t['titel']) . '"></button>';
        return $o . '</div><button type="button" data-bs-weiter data-ende="' . qm_h($ziel . '#abschluss') . '">Nächstes Thema</button></div>';
    }

    // ---- Termin anlegen und ändern ------------------------------------------------------------------------------------------

    private static function terminFormular(?array $s, array $personen): string {
        $letzte = Besprechung::letzte();
        $tag = $s ? (string)(array_values(array_filter(Besprechung::offene(), static fn(array $b): bool => (int)$b['serie'] === (int)$s['id'] && $b['tag'] >= Besprechung::heute()))[0]['plan'] ?? Besprechung::heute()) : date('Y-m-d', (int)strtotime(Besprechung::heute() . ' +7 days'));
        $art = $s['art'] ?? 'monat';
        $nr = $s && $s['nr'] !== '' ? $s['nr'] : (string)min(4, intdiv((int)substr($tag, 8, 2) - 1, 7) + 1);
        if (!$s && (int)substr($tag, 8, 2) > (int)date('t', (int)strtotime($tag)) - 7) $nr = 'L';
        $o = '<section class="card"><h2>' . ($s ? 'Wiederholung ändern' : 'Neuer Termin') . '</h2>' . self::form('bs-termin', $s ? ['serie' => $s['id']] : [], '<div class="bs-felder"><label>' . ($s ? 'Gilt ab' : 'Erster Termin') . '<input type="date" name="tag" required value="' . $tag . '" min="' . date('Y-m-d', (int)strtotime(Besprechung::heute() . ' -14 days')) . '"></label>'
            . '<label>Uhrzeit<input type="time" name="uhr" required value="' . qm_h($s['uhr'] ?? $letzte['uhr'] ?? '13:00') . '"></label><label>Wie oft?<select name="art">' . self::wahl(array_slice(Besprechung::WIEDERHOLEN, $s ? 1 : 0, null, true), $art) . '</select></label>'
            . '<label class="bs-nr-wahl">An welchem im Monat?<select name="nr" data-bs-wochentag>' . self::wahl(array_map(static fn(string $x): string => 'am ' . $x . ' ' . Besprechung::TAGE[(int)date('N', (int)strtotime($tag))], Besprechung::NR), $nr) . '</select></label>'
            . self::leitungFelder($personen, $s['leitung'] ?? Ansicht::$login, $s['leitung_name'] ?? '', $s['protokoll'] ?? '', $s['protokoll_name'] ?? '')
            . '</div><p class="muted bs-klein">Ist die Praxis an einem Termin geschlossen, rückt er auf den nächsten Praxistag.</p><div class="actions"><button>' . ($s ? 'Speichern' : 'Anlegen') . '</button><a class="button secondary" href="' . qm_h(Ansicht::u('/besprechung')) . '">Abbrechen</a></div>');
        if ($s) $o .= self::form('bs-serie-weg', ['serie' => $s['id']], '<button class="danger" data-loeschen="Keine weiteren Termine?">Wiederholung beenden</button>', 'bs-abstand');
        return $o . '</section>';
    }

    private static function wahl(array $werte, string $an): string {
        $o = '';
        foreach ($werte as $k => $t) $o .= '<option value="' . $k . '"' . ((string)$k === $an ? ' selected' : '') . '>' . qm_h($t) . '</option>';
        return $o;
    }

    private static function leitungFelder(array $personen, string $l, string $ln, string $p, string $pn): string {
        return '<label>Leitung<select name="leitung">' . self::personenWahl($personen, $l, $ln, 'niemand') . '</select></label><label>Protokoll<select name="protokoll">' . self::personenWahl($personen, $p, $pn, 'niemand') . '</select></label>';
    }

    private static function aendern(array $b, array $personen): string {
        $serie = (int)$b['serie'] > 0 && self::leiten() ? Besprechung::serie((int)$b['serie']) : null;
        $o = '<section class="card"><h2>Termin am ' . Ansicht::d($b['tag']) . '</h2>' . self::form('bs-aendern', ['id' => $b['id']], '<div class="bs-felder"><label>Tag<input type="date" name="tag" required value="' . $b['tag'] . '"></label><label>Uhrzeit<input type="time" name="uhr" required value="' . qm_h($b['uhr']) . '"></label>'
            . self::leitungFelder($personen, $b['leitung'], $b['leitung_name'], $b['protokoll'], $b['protokoll_name']) . '</div><p class="muted bs-klein">Leitung und Protokoll dürfen diese Besprechung führen und abschließen.' . ($serie ? ' Gilt nur für diesen Termin. <a href="' . qm_h(Ansicht::u('/besprechung', ['serie' => $serie['id']])) . '">Wiederholung ändern (' . qm_h(Besprechung::regel((int)$serie['id'])) . ')</a>' : '')
            . '</p><div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/besprechung', ['b' => $b['id']])) . '">Abbrechen</a></div>');
        if (self::leiten() && !Besprechung::begonnen((int)$b['id']) && $b['tag'] >= Besprechung::heute()) $o .= self::form('bs-absagen', ['id' => $b['id']], '<button class="secondary">Termin fällt aus</button>', 'bs-abstand');
        return $o . '</section>';
    }

    // ---- Protokoll ----------------------------------------------------------------------------------------------------------

    /** $frisch = eben abgeschlossen: oben beim Protokoll anfangen statt dort, wo unten der Knopf war. */
    private static function protokoll(array $b, bool $frisch): string {
        $id = (int)$b['id'];
        $i = Besprechung::inhalt($b);
        $lesen = Besprechung::lesestand($id);
        $gelesen = count(array_filter($lesen, static fn(array $l): bool => (int)$l['gelesen'] > 0));
        $offen = (bool)array_filter($lesen, static fn(array $l): bool => $l['login'] === Ansicht::$login && (int)$l['gelesen'] === 0);
        $o = '<section class="card bs-protokoll"><div class="bs-kopf"><div><h2' . ($frisch ? ' data-stelle-neu' : '') . '>Protokoll vom ' . Ansicht::d($b['tag']) . '</h2><p class="muted">Teambesprechung · ' . qm_h(self::wer($i)) . '</p></div><div class="bs-knoepfe"><a class="button secondary mit-icon" target="_blank" rel="noopener" href="' . qm_h(Ansicht::u('/besprechung/druck', ['b' => $id])) . '">' . self::sym('drucken') . 'Drucken / PDF</a>'
            . (Besprechung::leitet($b, Ansicht::$login, self::leiten()) && Besprechung::rueckRest($b) > 0 ? self::form('bs-oeffnen', ['id' => $id], '<button class="secondary mit-icon" title="Geht bis zehn Minuten nach dem Abschluss">' . self::sym('rueckgaengig') . 'Wieder öffnen</button>') : '') . '</div></div>';
        if ($offen) $o .= self::form('bs-gelesen', ['id' => $id], '<p><strong>Ihnen zur Kenntnis vorgelegt.</strong></p><button>Als gelesen bestätigen</button>', 'qm-lesen');
        $o .= self::protokollText($b, $i, false);
        if (self::schreibt($b)) $o .= '<details class="fe-mehr"><summary>' . self::sym('plus') . 'Nachtrag</summary>' . self::form('bs-nachtrag', ['id' => $id], '<label>Nachtrag <small>mit Ihrem Namen und der Uhrzeit</small><textarea name="text" rows="3" required maxlength="2000"></textarea></label><button class="secondary">Nachtrag speichern</button>') . '</details>';
        $o .= '<details class="fe-mehr"' . (self::leiten() && $gelesen < count($lesen) ? ' open' : '') . '><summary>' . self::sym('ansehen') . $gelesen . ' von ' . count($lesen) . ' gelesen</summary>';
        if (self::leiten()) { $o .= '<table class="qm-klein-tabelle">'; foreach ($lesen as $l) $o .= '<tr><td>' . qm_h($l['name']) . '</td><td>' . ((int)$l['gelesen'] > 0 ? Ansicht::tag('gelesen ' . date('d.m.', (int)$l['gelesen']), 'ok') : Ansicht::tag('offen', 'warn')) . '</td></tr>'; $o .= '</table>'; }
        else $o .= '<p class="muted">' . ($offen ? 'Ihre Bestätigung fehlt noch.' : 'Sie haben es gelesen.') . '</p>';
        return $o . '</details></section>';
    }

    private static function wer(array $i): string { return implode(' · ', array_filter([($i['uhr'] ?? '') . ' Uhr', ($i['leitung'] ?? '') !== '' ? 'Leitung: ' . $i['leitung'] : '', ($i['protokoll'] ?? '') !== '' ? 'Protokoll: ' . $i['protokoll'] : ''])); }

    /** Festgeschriebener Inhalt mit Nachträgen, für Seite und Ausdruck gleich. */
    private static function protokollText(array $b, array $i, bool $druck): string {
        $aufgabe = static fn(array $a): string => qm_h($a['text']) . ' <span class="muted">(' . qm_h($a['name'] !== '' ? $a['name'] : 'ohne Person') . ($a['bis'] !== '' ? ', bis ' . Ansicht::d($a['bis']) : '') . ')</span>';
        $o = '<p><b>Dabei:</b> ' . qm_h(implode(', ', $i['da'] ?? []) ?: '–') . (!empty($i['nicht']) ? '<br><b>Nicht dabei:</b> ' . qm_h(implode(', ', $i['nicht'])) : '') . '</p>';
        if (!empty($i['vorher'])) { $o .= '<h3>Vom letzten Mal</h3><ul>'; foreach ($i['vorher'] as $a) $o .= '<li>' . $aufgabe($a) . ': ' . ($a['erledigt'] ? 'erledigt' : 'offen') . '</li>'; $o .= '</ul>'; }
        $o .= '<ol class="bs-themen fest">';
        foreach ($i['themen'] ?? [] as $t) {
            $o .= '<li class="bs-thema"><div class="bs-nr"></div><div class="bs-inhalt"><h3>' . qm_h($t['titel']) . '</h3>' . ($t['unter'] !== '' ? '<p class="muted bs-unter">' . qm_h((isset(Besprechung::QUELLEN[$t['quelle']]) ? ucfirst(Besprechung::QUELLEN[$t['quelle']][0]) . ' · ' : '') . $t['unter']) . '</p>' : '')
                . ($t['text'] !== '' ? '<p class="bs-text">' . self::text($t['text']) . '</p>' : '') . ($t['ergebnis'] !== '' ? '<p class="bs-ergebnis">' . self::text($t['ergebnis']) . '</p>' : '');
            foreach ($t['aufgaben'] as $a) $o .= '<p class="bs-aufgabe">' . ($druck ? '<b>Aufgabe:</b> ' : Ansicht::tag('Aufgabe', 'ok')) . '<span>' . $aufgabe($a) . '</span></p>';
            $o .= ($t['offen'] ? '<p class="muted bs-unter">Kommt zum nächsten Termin.</p>' : '') . '</div></li>';
        }
        $o .= '</ol><p class="muted bs-klein">' . (($i['naechster'] ?? '') !== '' ? 'Nächster Termin: ' . Ansicht::d($i['naechster']) . '. ' : '') . 'Abgeschlossen am ' . date('d.m.Y, H:i', (int)$b['abgeschlossen_am']) . ' Uhr von ' . qm_h($i['von'] ?? '') . '.</p>';
        foreach (Besprechung::nachtraege((int)$b['id']) as $n) $o .= '<div class="bs-nachtrag"><b>Nachtrag</b> <small class="muted">' . qm_h($n['name']) . ', ' . date('d.m.Y, H:i', (int)$n['zeit']) . ' Uhr</small><p class="bs-text">' . self::text($n['text']) . '</p></div>';
        return $o;
    }

    private static function suche(string $q): string {
        $liste = Besprechung::protokolle($q);
        $o = '<section class="card"><h2>Protokolle</h2><form class="bs-suche" method="get" action="' . qm_h(Ansicht::u('/besprechung')) . '" role="search"><input type="hidden" name="protokolle" value="1"><label class="qm-unsichtbar" for="bs-q">Protokolle durchsuchen</label><input id="bs-q" type="search" name="q" value="' . qm_h($q) . '" placeholder="Protokoll suchen" title="Thema, Ergebnis, Aufgabe oder Name" autocomplete="off"><button class="secondary">Suchen</button></form>';
        if (!$liste) return $o . '<p class="muted leerstand">' . ($q !== '' ? 'Kein Protokoll mit diesen Wörtern.' : 'Noch keine Protokolle.') . '</p></section>';
        foreach ($liste as $b) $o .= '<div class="qm-eintrag"><div><a href="' . qm_h(Ansicht::u('/besprechung', ['b' => $b['id']])) . '"><strong>' . self::wochentag($b['tag']) . ' ' . Ansicht::d($b['tag']) . '</strong></a><br><span class="muted">' . (($b['stelle'] ?? '') !== '' ? qm_h($b['stelle']) : $b['gelesen'] . ' von ' . $b['alle'] . ' gelesen') . '</span></div></div>';
        return $o . '</section>';
    }

    /** Lesemappe: ungelesene Protokolle wie vorgelegte Dokumente. */
    public static function mappe(array $liste): string {
        $o = '';
        foreach ($liste as $l) {
            $u = qm_h(Ansicht::u('/besprechung', ['b' => $l['id']]));
            $o .= '<div class="qm-eintrag"><div><a href="' . $u . '"><strong>Protokoll der Teambesprechung vom ' . Ansicht::d($l['tag']) . '</strong></a><br><span class="muted">vorgelegt am ' . Ansicht::d((int)$l['am']) . '</span></div><a class="ib" href="' . $u . '" title="Lesen" aria-label="Lesen">' . self::sym('ansehen') . '</a></div>';
        }
        return $o;
    }

    // ---- Drucken ------------------------------------------------------------------------------------------------------------

    /** Protokoll oder, vor dem Abschluss, die Tagesordnung mit Platz zum Schreiben. */
    public static function druck(array $b, array $praxis, array $personen): string {
        $base = qm_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $fertig = $b['stand'] === 'abgeschlossen';
        $i = $fertig ? Besprechung::inhalt($b) : ['uhr' => $b['uhr'], 'leitung' => $b['leitung_name'], 'protokoll' => $b['protokoll_name']];
        $titel = ($fertig ? 'Protokoll der Teambesprechung' : 'Teambesprechung: Themen') . ' ' . Ansicht::d($b['tag']);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $titel . '</title><link rel="stylesheet" href="' . qm_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . qm_h($base) . '/assets/qm.js' . $v('qm.js') . '" defer></script></head>'
            . '<body class="qm-druck bs-druck"><p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button></p><table class="kopf"><tr><td class="praxis">' . qm_h((string)($praxis['name'] ?? '')) . '<br><small>Qualitätsmanagement · Teambesprechung</small></td><td>' . qm_h(self::wer($i)) . '</td><td>Ausdruck vom ' . date('d.m.Y') . '</td></tr></table><h1>' . $titel . '</h1>';
        if ($fertig) return $o . self::protokollText($b, $i, true) . '<p class="unterschrift">Unterschrift Leitung: ______________________________</p></body></html>';
        $da = array_filter(Besprechung::anwesende($b, $personen), static fn(array $p): bool => $p['da']);
        $o .= '<p><b>Dabei:</b> ' . qm_h(implode(', ', array_column($da, 'name')) ?: '–') . '</p><ol class="bs-themen fest">';
        foreach (Besprechung::themen((int)$b['id']) as $t) $o .= '<li class="bs-thema"><div class="bs-nr"></div><div class="bs-inhalt"><h3>' . qm_h($t['titel']) . '</h3>' . ($t['unter'] !== '' ? '<p class="muted bs-unter">' . qm_h($t['unter']) . '</p>' : '') . ($t['text'] !== '' ? '<p class="bs-text">' . self::text($t['text']) . '</p>' : '')
            . (trim($t['ergebnis']) !== '' ? '<p class="bs-ergebnis">' . self::text($t['ergebnis']) . '</p>' : '<div class="bs-platz"></div>') . '</div></li>';
        return $o . '</ol></body></html>';
    }
}
