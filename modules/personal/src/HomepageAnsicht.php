<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Team → Stellen (Entwurf C, Wahl des Nutzers 22.12.2026): links Stellen und Lehrplätze mit Schalter und Zahl neuer Bewerbungen, in der Mitte
 * Text | E-Mails | Wochen (nur Lehrplätze), rechts die Vorschau (läuft beim Tippen mit, personal.js). Stellen nur mit dem Recht „bewerbungen“,
 * Lehrplätze nur mit „akte“. Adressen: `?w=block|famulatur|pj|s<id>|neu|verdacht`, `&r=mails|wochen`, `&m=<E-Mail>`, `&vorlage=<Vorlage>` (nur neu).
 */
final class HomepageAnsicht {
    private const MONAT = ['', 'Jan.', 'Feb.', 'März', 'April', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sept.', 'Okt.', 'Nov.', 'Dez.'];

    private static function h(string $s): string { return pe_h($s); }
    public static function u(array $q = []): string { return Ansicht::u('/team', ['ansicht' => 'homepage'] + $q); }

    public static function seite(array $get): string {
        $r = ['akte' => Ansicht::$r['akte'], 'bewerbungen' => Ansicht::$r['bewerbungen']];
        Verdacht::aufraeumen();
        if ($r['akte']) Lehrpraxis::wochenMelden(); else Bewerbungen::stellenMelden();
        if ($r['bewerbungen']) Bewerbungen::fertigeStellen();
        $verdacht = Verdacht::liste($r);
        $stellen = $r['bewerbungen'] ? Bewerbungen::stellen() : [];
        $w = is_string($get['w'] ?? null) ? $get['w'] : '';
        $platz = $r['akte'] && isset(Lehrpraxis::ARTEN[$w]) ? $w : '';
        $s = $r['bewerbungen'] && preg_match('/^s([1-9][0-9]{0,9})$/D', $w, $m) ? Bewerbungen::stelle((int)$m[1]) : null;
        $neu = $r['bewerbungen'] && $w === 'neu';
        if ($platz === '' && !$s && !$neu && $w !== 'verdacht') {
            if ($stellen) $s = $stellen[0]; elseif ($r['akte']) $platz = 'famulatur'; else $neu = true;
        }
        $w = $platz !== '' ? $platz : ($s ? 's' . $s['id'] : ($neu ? 'neu' : 'verdacht'));
        $o = '<div class="pe-hp">' . self::liste($r, $stellen, $w, count($verdacht));
        if ($w === 'verdacht') return $o . self::verdacht($verdacht) . '</div>';
        $reiter = ['text' => 'Text', 'mails' => 'E-Mails'] + ($platz !== '' ? ['wochen' => 'Wochen'] : []);
        if ($neu) unset($reiter['mails']);
        $re = is_string($get['r'] ?? null) && isset($reiter[$get['r']]) ? $get['r'] : 'text';
        $titel = $platz !== '' ? Lehrpraxis::ARTEN[$platz] : ($s ? $s['titel'] : 'Stelle ausschreiben');
        $o .= '<section class="card pe-hpm"><h2>' . self::h($titel) . '</h2>';
        if (count($reiter) > 1) {
            $o .= '<nav class="vg-reiter" aria-label="Bereich">';
            foreach ($reiter as $k => $t) $o .= '<a class="vg-tab' . ($k === $re ? ' on" aria-current="page' : '') . '" href="' . self::h(self::u(['w' => $w, 'r' => $k === 'text' ? '' : $k])) . '">' . $t . '</a>';
            $o .= '</nav>';
        }
        if ($re === 'wochen') [$mitte, $rechts] = [self::wochen($platz), self::vorschauPlatz($platz)];
        elseif ($re === 'mails') [$mitte, $rechts] = self::mails($w, $platz !== '', is_string($get['m'] ?? null) ? $get['m'] : '');
        elseif ($platz !== '') [$mitte, $rechts] = [self::platzForm($platz), self::vorschauPlatz($platz)];
        else [$mitte, $rechts] = self::stelleForm($s, is_string($get['vorlage'] ?? null) ? $get['vorlage'] : '');
        return $o . $mitte . '</section><aside class="card pe-hpv" data-pe-vorschau aria-label="Vorschau">' . $rechts . '</aside></div>';
    }

    // ---- Links: Liste ------------------------------------------------------------------------------------------------------

    private static function liste(array $r, array $stellen, string $w, int $verdacht): string {
        $zeile = static fn(string $ziel, string $titel, string $klein, string $schalter): string => '<li' . ($ziel === $w ? ' class="an"' : '') . '><a href="' . self::h(self::u(['w' => $ziel])) . '"' . ($ziel === $w ? ' aria-current="true"' : '') . '><strong>' . self::h($titel)
            . '</strong>' . ($klein !== '' ? '<small>' . $klein . '</small>' : '') . '</a>' . $schalter . '</li>';
        $neueText = static fn(int $n): string => $n > 0 ? '<span class="tag warn">' . $n . ($n === 1 ? ' neue Bewerbung' : ' neue Bewerbungen') . '</span>' : '';
        $hier = self::u(['w' => $w]);
        $o = '<aside class="card pe-hpl"><div class="pe-plan-kopf"><h2>Auf der Homepage</h2><span class="pe-fuell"></span>'
            . ($r['bewerbungen'] ? '<a class="ib haupt" href="' . self::h(self::u(['w' => 'neu'])) . '" title="Stelle ausschreiben" aria-label="Stelle ausschreiben">' . Ansicht::ico('plus') . '</a>' : '') . '</div>';
        if (!Bewerbungen::homepageDa()) $o .= '<p class="pe-hin">Zum Zeigen braucht es das Modul Homepage. ' . pe_modul()->ziel('modul', 'homepage') . '</p>';
        if ($r['akte']) {
            $je = Lehrpraxis::anfragenJeArt();
            $o .= '<h3>Lehrpraxis</h3><ul>';
            foreach (Lehrpraxis::ARTEN as $k => $t) $o .= $zeile($k, $t, $neueText($je[$k] ?? 0), Ansicht::schalter('hp-platz-an', $k, Lehrpraxis::platz($k)['an'], $t, $hier));
            $o .= '</ul>';
        }
        if ($r['bewerbungen']) {
            $je = Bewerbungen::neueJeStelle();
            $o .= '<h3>Stellen</h3>' . ($stellen ? '<ul>' : '<p class="muted leerstand">Noch keine Stelle.</p>');
            foreach ($stellen as $s) $o .= $zeile('s' . $s['id'], $s['titel'], $neueText($je[$s['id']] ?? 0), Ansicht::schalter('stelle-online', $s['id'], $s['online'] === 1, $s['titel'], $hier));
            if ($stellen) $o .= '</ul>';
        }
        if ($verdacht > 0) $o .= '<ul class="pe-hpverdacht"><li' . ($w === 'verdacht' ? ' class="an"' : '') . '><a href="' . self::h(self::u(['w' => 'verdacht'])) . '"><strong>Verdacht</strong><small>auffällige Bewerbungen</small></a><span class="n">' . $verdacht . '</span></li></ul>';
        $o .= '<p class="pe-hplinks">' . ($r['bewerbungen'] ? '<a href="' . self::h(BewerbungAnsicht::u()) . '">Bewerbungen</a>' : '') . ($r['akte'] ? '<a href="' . self::h(LehrAnsicht::u()) . '">Anfragen der Lehrpraxis</a>' : '')
            . (Bewerbungen::homepageDa() ? '<a href="/homepage/einrichtung#texte-stellen">Überschriften und Formular</a>' : '') . '</p>';
        return $o . '</aside>';
    }

    // ---- Mitte: Vorlagen und Texte -----------------------------------------------------------------------------------------

    /**
     * Auswahl einer Vorlage; personal.js setzt sie in die Felder des Formulars ein und fragt nach, wenn schon getippt wurde.
     * $fuellen setzt Platzhalter gleich ein (E-Mail an eine bestimmte Person).
     */
    public static function vorlagenWahl(string $gruppe, ?callable $fuellen = null): string {
        $daten = [];
        $o = '<div class="pe-vl"><label>Vorlage<select data-pe-vorlage><option value="">Vorlage wählen …</option>';
        foreach (['m' => ['Mitgeliefert', Textvorlagen::mitgeliefert($gruppe)], 'e' => ['Eigene', Textvorlagen::eigene($gruppe)]] as $art => [$t, $l]) {
            if (!$l) continue;
            $o .= '<optgroup label="' . $t . '">';
            foreach ($l as $k => $v) { $daten[$art . $k] = $fuellen ? $fuellen($v['daten']) : $v['daten']; $o .= '<option value="' . self::h($art . $k) . '">' . self::h($v['name']) . '</option>'; }
            $o .= '</optgroup>';
        }
        return $o . '</select></label><script type="application/json" data-pe-vorlagen>' . json_encode((object)$daten, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) . '</script>'
            . '<p class="pe-ueber" role="alert" hidden>Ihren getippten Text überschreiben? <button type="button" class="secondary" data-pe-ja>Überschreiben</button> <button type="button" class="secondary" data-pe-nein>Behalten</button></p></div>';
    }

    /** „Speichern“ und „Als Vorlage behalten“ (Name im selben Formular; speichert den Text mit). */
    private static function knoepfe(string $mehr = ''): string {
        return '<div class="pe-hpk"><button class="primary mit-icon">' . Ansicht::ico('haken') . 'Speichern</button>'
            . '<details class="pe-behalten"><summary>Als Vorlage behalten</summary><div><label>Name der Vorlage<input name="vorlage_name" maxlength="60" placeholder="z. B. Famulatur Sommer"></label>'
            . '<button class="secondary" name="behalten" value="1">Behalten</button><p class="muted">Speichert den Text und legt ihn als Vorlage ab. Gleicher Name ersetzt die frühere Vorlage.</p></div></details>' . $mehr . '</div>';
    }

    private static function eigeneVorlagen(string $gruppe, string $hier): string {
        $l = Textvorlagen::eigene($gruppe);
        if (!$l) return '';
        $o = '<details class="fold pe-eigene"><summary>Eigene Vorlagen <span class="muted">(' . count($l) . ')</span></summary><ul>';
        foreach ($l as $id => $v) $o .= '<li>' . Ansicht::form('hp-vorlage-name', ['id' => $id], '', $hier) . '<input name="name" maxlength="60" required value="' . self::h($v['name']) . '" aria-label="Name der Vorlage"><button class="ib" title="Umbenennen" aria-label="Umbenennen">' . Ansicht::ico('haken') . '</button></form>'
            . Ansicht::form('hp-vorlage-weg', ['id' => $id], 'inline', $hier) . Ansicht::muell('Vorlage löschen', 'Vorlage löschen?') . '</form></li>';
        return $o . '</ul></details>';
    }

    private static function platzForm(string $art): string {
        $p = Lehrpraxis::platz($art);
        $hier = self::u(['w' => $art]);
        return Ansicht::form('hp-platz', ['platz' => $art], 'pe-form', $hier) . self::vorlagenWahl('lehre')
            . '<label>Einleitung<textarea name="text" rows="7" required maxlength="' . Bewerbungen::TEXT_MAX . '">' . self::h($p['text']) . '</textarea></label>'
            . Ansicht::feld('Knopf', 'knopf', $p['knopf'], 'text', ' maxlength="' . Bewerbungen::KNOPF_MAX . '" required') . self::knoepfe() . '</form>' . self::eigeneVorlagen('lehre', $hier);
    }

    private static function vorschauPlatz(string $art): string {
        $p = Lehrpraxis::platz($art);
        $wochen = Lehrpraxis::freieWochen();
        return '<p class="muted">Vorschau der Homepage' . ($p['an'] ? '' : ' <span class="tag warn">aus</span>') . '</p><h3>' . self::h($p['titel']) . '</h3><p class="pe-hptext" data-vs="text">' . self::h($p['text']) . '</p>'
            . '<p class="muted">' . (Lehrpraxis::platzZeitraum($art, $wochen) === 'wochen' ? 'nächste freie Woche ab ' . Personal::d($wochen[0]) : 'auf Anfrage') . '</p><span class="pe-hpknopf" data-vs="knopf">' . self::h($p['knopf']) . '</span>';
    }

    /** @return array{0:string,1:string} */
    private static function stelleForm(?array $s, string $vorlage): array {
        $v = $s ?? ((Bewerbungen::VORLAGEN[$vorlage] ?? ['titel' => '', 'art' => 'mfa', 'umfang' => 'voll_teil', 'text' => '', 'aufgaben' => '', 'profil' => '', 'bieten' => '']) + ['stunden' => '', 'beginn' => '', 'bis' => '', 'kontakt' => '', 'knopf' => '']);
        $knopf = (string)$v['knopf'] !== '' ? (string)$v['knopf'] : Bewerbungen::KNOPF;
        $hier = self::u(['w' => $s ? 's' . $s['id'] : 'neu']);
        $feld = static fn(string $t, string $n, int $z): string => '<label>' . $t . '<textarea name="' . $n . '" rows="' . $z . '" maxlength="' . Bewerbungen::TEXT_MAX . '">' . self::h((string)$v[$n]) . '</textarea></label>';
        $o = Ansicht::form('stelle', ['id' => $s['id'] ?? 0], 'pe-form', $hier) . self::vorlagenWahl('stelle')
            . Ansicht::feld('Titel', 'titel', (string)$v['titel'], 'text', ' maxlength="100" required title="z. B. Medizinische Fachangestellte (m/w/d)"')
            . '<div class="pe-zeile3">' . Ansicht::wahl('Art', 'art', Bewerbungen::ARTEN, (string)$v['art']) . Ansicht::wahl('Umfang', 'umfang', Bewerbungen::UMFANG, (string)$v['umfang'])
            . Ansicht::feld('Stunden', 'stunden', (string)$v['stunden'], 'text', ' maxlength="40" placeholder="20–39 Stunden"') . '</div>' . $feld('Einleitung', 'text', 4)
            . $feld('Ihre Aufgaben <small class="muted">(eine Zeile je Punkt)</small>', 'aufgaben', 5) . $feld('Ihr Profil <small class="muted">(eine Zeile je Punkt)</small>', 'profil', 4) . $feld('Wir bieten <small class="muted">(eine Zeile je Punkt)</small>', 'bieten', 4)
            . '<div class="pe-zeile3">' . Ansicht::feld('Beginn', 'beginn', (string)$v['beginn'], 'date', ' title="leer = ab sofort"') . Ansicht::feld('Ausgeschrieben bis', 'bis', (string)$v['bis'], 'date', ' title="leer = offen"')
            . Ansicht::feld('Ansprechperson', 'kontakt', (string)$v['kontakt'], 'text', ' maxlength="150"') . '</div>'
            . Ansicht::feld('Knopf', 'knopf', $knopf, 'text', ' maxlength="' . Bewerbungen::KNOPF_MAX . '" required')
            . ($s ? '' : '<label class="pe-haken"><input type="checkbox" name="online" value="1" checked> Gleich auf der Homepage zeigen</label>') . self::knoepfe() . '</form>' . self::eigeneVorlagen('stelle', $hier);
        if ($s) {
            $o .= '<details class="fold"><summary>Text für Stellenbörsen</summary><p class="muted">Für die Jobbörse der Arbeitsagentur, Indeed und andere: kopieren und dort einfügen.</p>'
                . '<textarea class="pe-kopiertext" rows="10" readonly data-pe-kopiertext aria-label="Text für Stellenbörsen">' . self::h(Bewerbungen::textFuerBoersen($s, BewerbungAnsicht::$praxis)) . '</textarea>'
                . '<p class="actions"><button type="button" class="secondary mit-icon" data-pe-kopieren>' . Ansicht::ico('kopieren') . 'Text kopieren</button> <span class="muted" data-pe-kopiert hidden>Kopiert.</span></p></details>'
                . '<div class="actions">' . Ansicht::form('stelle-archiv', ['id' => $s['id'], 'archiv' => $s['archiv'] ? 0 : 1], 'inline', self::u()) . '<button class="secondary mit-icon" title="Nicht mehr ausgeschrieben">' . Ansicht::ico('archiv') . ($s['archiv'] ? 'Aus dem Archiv holen' : 'Ins Archiv') . '</button></form> '
                . Ansicht::form('stelle-loeschen', ['id' => $s['id']], 'inline', self::u()) . Ansicht::muell('Stelle löschen', 'Stelle löschen?') . '</form></div>';
        }
        $teil = static function (string $t, string $n) use ($v): string {
            $p = Bewerbungen::punkte((string)$v[$n]);
            return '<div data-vs-teil="' . $n . '"' . ($p ? '' : ' hidden') . '><h4>' . $t . '</h4><ul data-vs-liste="' . $n . '">' . implode('', array_map(static fn($x) => '<li>' . self::h($x) . '</li>', $p)) . '</ul></div>';
        };
        $meta = implode(' · ', array_filter([Bewerbungen::UMFANG[$v['umfang']], (string)$v['stunden'], $v['beginn'] !== '' ? 'ab ' . Personal::d((string)$v['beginn']) : 'ab sofort']));
        return [$o, '<p class="muted">Vorschau der Homepage' . ($s && !$s['online'] ? ' <span class="tag warn">aus</span>' : '') . '</p><h3 data-vs="titel">' . self::h((string)$v['titel']) . '</h3><p class="muted" data-vs-meta>' . self::h($meta) . '</p>'
            . '<p class="pe-hptext" data-vs="text">' . self::h((string)$v['text']) . '</p>' . $teil('Ihre Aufgaben', 'aufgaben') . $teil('Ihr Profil', 'profil') . $teil('Wir bieten', 'bieten')
            . '<p data-vs-teil="kontakt"' . ($v['kontakt'] !== '' ? '' : ' hidden') . '>Ihre Ansprechperson: <span data-vs="kontakt">' . self::h((string)$v['kontakt']) . '</span></p><span class="pe-hpknopf" data-vs="knopf">' . self::h($knopf) . '</span>'];
    }

    // ---- Mitte: E-Mails ----------------------------------------------------------------------------------------------------

    /** @return array{0:string,1:string} */
    private static function mails(string $w, bool $lehre, string $m): array {
        $arten = $lehre ? Textvorlagen::LEHR_MAILS : Textvorlagen::MAILS;
        if (!isset($arten[$m])) $m = (string)array_key_first($arten);
        $o = '<nav class="vg-chips" aria-label="E-Mail wählen">';
        foreach ($arten as $k => $t) $o .= '<a class="vg-chip' . ($k === $m ? ' on" aria-current="page' : '') . '" href="' . self::h(self::u(['w' => $w, 'r' => 'mails', 'm' => $k])) . '">' . self::h($t) . '</a>';
        $o .= '</nav>';
        $v = $m === 'lehr_eingang' ? Lehrpraxis::eingangVorlage() : ($m === 'lehr_zusage' ? Lehrpraxis::zusageVorlage() : array_combine(['betreff', 'text'], Bewerbungen::vorlagen()[$m]));
        $hier = self::u(['w' => $w, 'r' => 'mails', 'm' => $m]);
        $praxis = BewerbungAnsicht::$praxis !== '' ? BewerbungAnsicht::$praxis : 'Ihre Praxis';
        $auto = $m === 'eingang' ? Bewerbungen::autoEingang() : Lehrpraxis::autoEingang();
        $platzhalter = $lehre ? ['{vorname}' => 'Lena', '{nachname}' => 'Beispiel', '{art}' => Lehrpraxis::ARTEN[$w], '{zeitraum}' => '01.–12.03.2027', '{praxis}' => $praxis]
            : ['{vorname}' => 'Lena', '{nachname}' => 'Beispiel', '{stelle}' => Bewerbungen::stelle((int)substr($w, 1))['titel'] ?? '', '{termin}' => 'Mo 08.03.2027, 14:30 Uhr', '{praxis}' => $praxis];
        $o .= Ansicht::form('hp-mail', ['mail' => $m], 'pe-form', $hier) . '<p class="muted">Gilt für alle ' . ($lehre ? 'Lehrplätze' : 'Stellen') . '. Platzhalter: ' . self::h(implode(' ', array_keys($platzhalter))) . '</p>'
            . (in_array($m, ['eingang', 'lehr_eingang'], true) ? '<label class="pe-haken"><input type="checkbox" name="auto" value="1"' . ($auto ? ' checked' : '') . '> Bei Bewerbungen über die Homepage von selbst schicken</label>' : '')
            . self::vorlagenWahl('mail:' . $m) . Ansicht::feld('Betreff', 'betreff', $v['betreff'], 'text', ' maxlength="' . ($lehre ? 120 : 150) . '" required')
            . '<label>Text<textarea name="text" rows="14" maxlength="6000" required>' . self::h($v['text']) . '</textarea></label>' . self::knoepfe() . '</form>' . self::eigeneVorlagen('mail:' . $m, $hier);
        return [$o, '<p class="muted">Vorschau der E-Mail</p><div data-vs-ersetzen="' . self::h((string)json_encode($platzhalter, JSON_UNESCAPED_UNICODE)) . '"><h3 data-vs="betreff">' . self::h(strtr($v['betreff'], $platzhalter)) . '</h3><p class="pe-hptext" data-vs="text">'
            . self::h(strtr($v['text'], $platzhalter)) . '</p></div>'];
    }

    // ---- Mitte: Wochen (nur Lehrplätze) ------------------------------------------------------------------------------------

    private static function wochen(string $art): string {
        $w = Lehrpraxis::freieWochen();
        $o = '<h3>Freie Wochen <span class="muted">(' . count($w) . ')</span></h3>';
        if ($art === 'pj') $o .= '<p class="muted">Beim PJ fragt das Formular den Zeitraum als freien Text ab.</p>';
        if (!$w) $o .= '<p class="muted leerstand">Zurzeit ist keine Woche frei. Auf der Homepage steht „auf Anfrage“.</p>';
        else {
            $je = [];
            foreach (array_slice($w, 0, Lehrpraxis::MAX_WAHL) as $mo) $je[self::MONAT[(int)substr($mo, 5, 2)] . ' ' . substr($mo, 0, 4)][] = substr($mo, 8, 2) . '.–' . date('d.m.', (int)strtotime(Lehrpraxis::plus($mo, 4) . ' 12:00:00'));
            $o .= '<dl class="pe-wochen">';
            foreach ($je as $monat => $l) $o .= '<dt>' . self::h($monat) . '</dt><dd>' . implode('', array_map(static fn($x) => '<span>' . self::h($x) . '</span>', $l)) . '</dd>';
            $o .= '</dl>';
        }
        return $o . '<p class="muted">Belegte und gesperrte Wochen sowie Praxisurlaub fehlen von selbst. Wünsche von der Homepage belegen eine Woche erst, wenn Sie sie bestätigen. <a href="' . self::h(LehrAnsicht::u()) . '">Zum Kalender</a></p>'
            . LehrAnsicht::sperren(['heim' => $art], true) . LehrAnsicht::einstellungen(['heim' => $art], true);
    }

    // ---- Verdacht ----------------------------------------------------------------------------------------------------------

    private static function verdacht(array $liste): string {
        $o = '<section class="card pe-hpm pe-hpbreit"><h2>Verdacht</h2><p class="muted">Auffällige Bewerbungen von der Homepage. Sie zählen nicht als neu und wurden nicht bestätigt; nach ' . pe_modul()->fristen()->text('verdacht', null, true) . ' löscht Praxisherz sie von selbst.</p>';
        if (!$liste) return $o . '<p class="muted leerstand">Nichts Auffälliges.</p></section>';
        $o .= '<ul class="pe-verdacht">';
        foreach ($liste as $v) {
            $d = $v['daten'];
            $wofuer = $v['platz'] !== '' ? Lehrpraxis::ARTEN[$v['platz']] : (Bewerbungen::stelle((int)$d['stelle'])['titel'] ?? 'Initiativbewerbung');
            $o .= '<li><div><p><strong>' . self::h(trim($d['vorname'] . ' ' . $d['nachname'])) . '</strong> <span class="tag">' . self::h($wofuer) . '</span>';
            foreach ($v['gruende'] as $g) $o .= ' <span class="tag warn">' . self::h(Verdacht::GRUENDE[$g] ?? $g) . '</span>';
            $o .= '</p><p class="muted">' . self::h(implode(' · ', array_filter([$d['email'], $d['telefon'], $d['uni'], date('d.m.Y', $v['zeit'])]))) . '</p>';
            foreach (['nachricht', 'ziele', 'zeitraum', 'adresse', 'fach', 'ab'] as $f) if (($d[$f] ?? '') !== '') $o .= '<blockquote class="pe-bw-text">' . nl2br(self::h($d[$f])) . '</blockquote>';
            if ($v['dateien']) $o .= '<p class="muted">Unterlagen (öffnen erst nach „Ist echt“): ' . self::h(implode(', ', $v['dateien'])) . '</p>';
            $hier = self::u(['w' => 'verdacht']);
            $o .= '<p class="muted">' . ($v['weg'] === null ? 'Wird zurzeit nicht von selbst gelöscht.' : 'Wird am ' . date('d.m.Y', $v['weg']) . ' von selbst gelöscht.') . '</p></div><span class="pe-lehrknoepfe">' . Ansicht::form('verdacht-echt', ['id' => $v['id']], 'inline', $hier)
                . '<button class="secondary mit-icon" title="Wie jede andere Bewerbung übernehmen, mit Eingangsbestätigung">' . Ansicht::ico('haken') . 'Ist echt</button></form>' . Ansicht::form('verdacht-weg', ['id' => $v['id']], 'inline', $hier) . Ansicht::muell('Bewerbung löschen', 'Endgültig löschen?') . '</form></span></li>';
        }
        return $o . '</ul></section>';
    }

    /** Link „Verdacht (n)“ für Bewerbungen und Lehrpraxis, nur mit Inhalt. */
    public static function verdachtLink(string $recht): string {
        $n = count(Verdacht::liste(['akte' => $recht === 'akte', 'bewerbungen' => $recht === 'bewerbungen']));
        return $n > 0 ? '<a class="vg-tab" href="' . self::h(self::u(['w' => 'verdacht'])) . '">Verdacht <span class="n">' . $n . '</span></a>' : '';
    }
}
