<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Termin vergeben, verlegen und die Angaben dazu ändern. Der Patient steht im Kopf der Seite (pk-platz, Praxisherz.patientWahl) und gilt im Tab. */
final class VergebenAnsicht extends Ansicht {
    /** Wunschzeit, mit der die Seite beginnt („um 21.06.2027“), '' = keine */
    private static string $wunsch = '';
    private const HAELFTEN = ['' => 'egal', 'vm' => 'vormittags', 'nm' => 'nachmittags'];

    // ---- Bausteine --------------------------------------------------------------------------------------------------

    /**
     * Patientenkopf der Seite: überall gleich breit direkt unter dem Seitenkopf. „Tag“ und „Termin vergeben“ zeigen ohne Patienten die leere Karte zum Suchen,
     * „Woche“ nur einen schon gewählten (dort sucht niemand). $t = Termin, wenn der Patient feststeht (verlegen, Angaben ändern).
     */
    public static function patientKopf(string $route, array $t = []): string {
        if ($t) return '<div class="pk-platz">' . self::patient($t) . '</div>';
        return in_array($route, ['/', '/woche'], true) && self::mitZeiten() ? '<div class="pk-platz' . ($route === '/woche' ? ' kal-nur-mit' : '') . '">' . self::patientPlatz() . '</div>' : '';
    }

    /** Platz für die Patientenkarte; außerhalb des Formulars, weil die Eingabe von Hand selbst eines ist. */
    public static function patientPlatz(): string {
        return '<div data-kal-patient class="pk-gleich" data-csrf="' . self::h(self::$csrf) . '" data-ziel="' . self::a('/patient') . '"></div><noscript><p class="error">Zum Wählen des Patienten bitte JavaScript einschalten.</p></noscript>' . self::auge(true);
    }
    public static function patientFelder(): string {
        $o = '';
        foreach (['nachname', 'vorname', 'geburtsdatum', 'nummer'] as $f) $o .= '<input type="hidden" name="patient[' . $f . ']" data-kal-feld="' . $f . '" data-wechselt>';
        return $o;
    }
    /** Häkchen „SMS“ der Schnellleiste; sichtbar, sobald eine Handynummer des Patienten bekannt ist. */
    public static function smsHaken(): string {
        return '<label class="check" data-kal-sms hidden><input type="checkbox" name="sms" value="1" disabled><span>SMS mit <span data-kal-was></span> an <span data-kal-nr></span></span></label><input type="hidden" name="handy" data-kal-handy data-wechselt>';
    }

    /** Anlass, Wünsche und Notiz; $t = vorhandener Termin (Angaben ändern). $neu = Adresse, an der ein Anlass mit eigener Dauer oder Fragebogen die Seite neu lädt */
    private static function angaben(string $art, array $t = [], ?string $neu = null): string {
        $gewaehlt = array_map('intval', array_column($t['anliegen'] ?? [], 'id'));
        $chips = '';
        $wechselt = $neu !== null && array_filter(Terminarten::anliegen($art), static fn(array $a): bool => in_array((int)$a['id'], $gewaehlt, true) && ($a['dauer'] || $a['bogen']));
        foreach (Terminarten::anliegen($art) as $a) $chips .= self::chip('checkbox', 'anliegen[]', (string)$a['id'], self::ico((string)$a['symbol']) . self::h((string)$a['name']), in_array((int)$a['id'], $gewaehlt, true), $neu !== null && ($a['dauer'] || $a['bogen'] || $wechselt) ? ' data-kal-neu="' . self::a($neu . ($a['dauer'] || $a['bogen'] ? (in_array((int)$a['id'], $gewaehlt, true) ? '' : '&anlass=' . $a['id']) : '&anlass=' . $a['id'])) . '"' : '');
        $au = $t['au'] ?? null;
        $vor = $au ? Zeit::abstand($au['ab'], $t['tag']) : 0;
        $o = ($chips !== '' ? '<div class="vg-chips" role="group" aria-label="Anlass">' . $chips . '</div>' : '')
            . '<label>Anlass in Worten <small class="muted">freiwillig</small><input name="anlass" maxlength="' . Angaben::TEXT_MAX . '" autocomplete="off" value="' . self::h($t['anlass'] ?? '') . '"></label>'
            . '<div class="vg-chips kal-wuensche" role="group" aria-label="Gewünscht"><span class="muted">Gewünscht:</span>' . self::chip('checkbox', 'rezept', '1', 'Rezept', !empty($t['rezept'])) . self::chip('checkbox', 'au', '1', 'AU', $au !== null, ' data-kal-au') . '</div>'
            . (empty($t['au_fragen']) || !isset($t['id']) ? '' : '<label class="check kal-warn kal-au-offen"><input type="hidden" name="au_offen_da" value="1"><input type="checkbox" name="au_offen" value="1" checked> AU-Wunsch noch offen: bitte erfragen</label>')
            . '<div class="kal-au"><span class="muted">AU ab</span><div class="vg-chips" role="group" aria-label="AU ab">';
        for ($i = 0; $i <= Angaben::AU_ZURUECK; $i++) $o .= self::chip('radio', 'au_vor', (string)$i, $i === 0 ? 'Tag des Termins' : self::n($i, 'Tag', 'Tage') . ' vorher', $i === $vor);
        return $o . '</div><label class="kal-tage-feld">für <input type="number" name="au_tage" min="1" max="' . Angaben::AU_TAGE . '" value="' . (int)($au['tage'] ?? 3) . '"> Tage</label></div>'
            . '<details class="kal-notizfeld"' . (($t['notiz'] ?? '') !== '' ? ' open' : '') . '><summary>Notiz für das Team</summary><textarea name="notiz" rows="2" maxlength="' . Angaben::NOTIZ_MAX . '" aria-label="Notiz für das Team">' . self::h($t['notiz'] ?? '') . '</textarea></details>';
    }

    private static function kachel(array $p, bool $an, bool $ab = false): string {
        return '<label class="kal-zeit"><input type="radio" name="beginn" value="' . $p['beginn'] . '"' . ($an ? ' checked' : '') . ' data-wann="' . Zeit::kurz($p['tag']) . ', ' . $p['uhr'] . ' Uhr" data-satz="' . Zeit::satz($p['tag'], $p['uhr'], $ab) . '" data-kal-zeit><small>' . Zeit::nah($p['tag']) . '</small><strong>' . $p['uhr'] . '</strong></label>';
    }

    /** Zeiten zur Wahl: die drei nächsten (egal, vormittags, nachmittags), ein anderer Tag oder bewusst eingeschoben. $ohne = Termin, der verlegt wird. */
    private static function zeiten(string $art, array $paket, int $beginn, int $ohne, string $trotz, int $person = 0, bool $auf = false): string {
        $wahl = null;
        $ab = Anruf::istAnruf((array)Terminarten::eine($art));
        if ($beginn) {
            $tag = Zeit::tagVon($beginn);
            foreach (Frei::tag($art, $tag, $paket, $ohne, $person)['plaetze'] as $p) if ($p['beginn'] === $beginn && ($p['frei'] || $p['mehr'])) $wahl = ['tag' => $tag] + $p;
        }
        $chips = $gruppen = '';
        $eigen = $ohne ? (int)(Speicher::zeile('SELECT beginn FROM termine WHERE id = ?', [$ohne])['beginn'] ?? 0) : 0;
        foreach (self::HAELFTEN as $h => $name) {
            // Beim Verschieben drei verschiedene Tage, vor- und nachmittags gemischt (Wunsch des Nutzers 28.12.2026)
            if ($ohne) $z = Frei::vorschlaege($art, $paket, $h, $ohne, $person, $eigen, $h === '' ? $wahl : null);
            else $z = array_values(array_filter(Frei::naechste($art, $paket, 5, '', $h, $ohne, $person), static fn(array $p): bool => $p['beginn'] !== $eigen && $p['beginn'] !== ($wahl['beginn'] ?? 0)));
            if (!$ohne) $z = array_slice($z, 0, $wahl && $h === '' ? 2 : 3);
            if (!$ohne && $wahl && $h === '') array_unshift($z, $wahl);
            $chips .= self::chip('radio', 'haelfte', $h, $name, $h === '', ' data-kal-haelfte');
            $gruppen .= '<div class="kal-zeiten" data-kal-h="' . $h . '"' . ($h === '' ? '' : ' hidden') . '>';
            foreach ($z as $i => $p) $gruppen .= self::kachel($p, $h === '' && $i === 0 && $trotz === '', $ab);
            $gruppen .= $z ? '</div>' : '<p class="muted">In den nächsten 3 Monaten ist ' . ($h === '' ? '' : $name . ' ') . 'nichts frei.</p></div>';
        }
        $tag = $beginn ? Zeit::tagVon($beginn) : Zeit::heute();
        return self::wunsch($art, $ohne, $chips, $person, $auf || $ohne) . $gruppen . '<div class="kal-wunsch-aus" data-kal-wunsch-aus aria-live="polite" hidden></div><p class="kal-gross-fuss"><strong data-kal-wann></strong><button type="button" class="primary" data-kal-klein>Fertig</button></p>'
            . self::frueher($art, $wahl, $paket, $ohne)
            . ($wahl && $wahl['mehr'] ? '<label class="check kal-warn" data-kal-warn="' . $wahl['beginn'] . '"><input type="checkbox" name="mehr" value="1"> ' . Frei::mehrText($wahl) . ' Trotzdem um ' . $wahl['uhr'] . ' vergeben.</label>' : ($trotz === 'mehr' ? '<label class="check kal-warn"><input type="checkbox" name="mehr" value="1"> Trotzdem vergeben</label>' : ''))
            . '<details class="kal-andere" data-kal-andere data-frei="' . self::a('/frei') . '"' . self::holZiel() . ' data-art="' . $art . '" data-ohne="' . $ohne . '"' . (($m = Frei::$laenger[$art] ?? 0) ? ' data-dauer="' . $m . '"' : '') . ($person ? ' data-bei="' . $person . '"' : '') . ($trotz === 'einschieben' ? ' open' : '') . '><summary>' . self::ico('kalender') . 'Anderer Tag oder einschieben</summary><div class="kal-andere-innen"><label>Tag<input type="date" name="tag" value="' . $tag . '" min="' . Zeit::heute() . '" max="' . Zeit::plus(Zeit::heute(), 366) . '" data-kal-tag></label><div class="kal-zeiten klein" data-kal-tageszeiten aria-live="polite"></div>'
            . '<div class="kal-einschieben"><label class="check"><input type="radio" name="beginn" value=""' . ($trotz === 'einschieben' ? ' checked' : '') . ' data-kal-zeit data-kal-ein> Einschieben um</label><input name="uhr" inputmode="numeric" maxlength="5" placeholder="10:05" aria-label="Uhrzeit" value="' . ($beginn && !$wahl ? Zeit::uhrVon($beginn) : '') . '" data-kal-uhr> <small class="muted">auch außerhalb der Terminzeiten oder doppelt, in 5-Minuten-Schritten</small><input type="hidden" name="einschieben" value="1"' . ($trotz === 'einschieben' ? '' : ' disabled') . ' data-kal-einschieben data-wechselt></div></div></details>'
            . BuchungAnsicht::unterZeiten(\kal_modul(), $art, $ohne);
    }

    /** Online angeboten und noch nicht vorbei: Das Team kann sie wählen, sie wird dann erst von der Homepage geholt (kalender.js). */
    public static function holbar(array $p): bool { return $p['online'] && !$p['frei'] && $p['beginn'] > Zeit::jetzt(); }

    /** Gibt es online angebotene Zeiten vor der ersten freien? Dann lässt sich die früheste holen. */
    private static function frueher(string $art, ?array $wahl, array $paket, int $ohne): string {
        $f = Online::fruehere($art, $wahl['beginn'] ?? (Frei::naechste($art, $paket, 1, '', '', $ohne)[0]['beginn'] ?? 0));
        return !$f ? '' : '<p class="kal-frueher">' . TagAnsicht::holen($art, $f['beginn'], 'Früher: ' . Zeit::nah($f['tag']) . ', ' . $f['uhr'], '', 'link') . ' <small class="muted">online angeboten, wird erst geholt</small></p>';
    }

    /** Wann soll der Termin sein? Ein Klick auf den Abstand oder selbst schreiben; Tageszeit, Wochentage und Datum grenzen ein. Die Zeiten holt kalender.js (GET /wunsch). */
    private static function wunsch(string $art, int $ohne, string $haelften, int $person, bool $auf): string {
        $w = self::chip('radio', 'wunsch', '', 'so bald wie möglich', true, ' data-kal-wunsch') . '<span class="muted">in</span>';
        foreach (Wunsch::KNOEPFE as $text => $kurz) $w .= self::chip('radio', 'wunsch', $text, $kurz, false, ' data-kal-wunsch title="' . $text . '"');
        $tage = '';
        foreach (Zeitplan::wochentage($art) as $kurz) $tage .= self::chip('checkbox', 'wochentag', (string)(array_search($kurz, array_keys(Zeit::TAGE), true) + 1), ucfirst($kurz), false, ' data-kal-wtag aria-label="' . Zeit::TAGE[$kurz] . '"');
        $felder = '<div class="vg-chips" role="group" aria-label="Wann">' . $w . '</div>'
            . '<div class="kal-wunsch-zeile kal-wunsch-text"><label>Oder schreiben<input type="text" maxlength="60" autocomplete="off" placeholder="in 6 Wochen, nach dem 15.03." value="' . self::h(self::$wunsch) . '" data-kal-wtext></label><label>Datum<input type="date" min="' . Zeit::heute() . '" max="' . Zeit::plus(Zeit::heute(), 380) . '" data-kal-wdatum></label></div>'
            . '<div class="kal-wunsch-zeile"><div class="vg-chips" role="group" aria-label="Tageszeit">' . $haelften . '</div>' . ($tage !== '' ? '<div class="vg-chips" role="group" aria-label="Wochentage">' . $tage . '</div>' : '') . '</div>';
        // Beim Akuttermin zählt der nächste freie: Die Wünsche stehen zugeklappt darüber, sonst offen (Kontrolle in sechs Wochen, nur nachmittags); auch beim Verlegen und nach „Andere Zeit“ im Telefon
        if ($art === Online::art()) $felder = '<details class="kal-andere" data-kal-wuensche' . ($auf ? ' open' : '') . '><summary>Wunschzeit <small class="muted">später, Tageszeit oder Wochentag</small></summary><div class="kal-wuensche">' . $felder . '</div></details>';
        return '<div class="kal-wunsch" data-kal-wunschzeile data-ziel="' . self::a('/wunsch') . '"' . self::holZiel() . ' data-art="' . $art . '" data-ohne="' . $ohne . '"' . (($m = Frei::$laenger[$art] ?? 0) ? ' data-dauer="' . $m . '"' : '') . ($person ? ' data-bei="' . $person . '"' : '') . '><div class="kal-schritt"><h2>Freie Zeiten</h2><button type="button" class="secondary small mit-icon" data-kal-gross title="Nur die freien Zeiten zeigen, ohne Angaben zum Patienten">' . self::ico('ansehen') . 'Groß zeigen</button></div>'
            . $felder . '<p class="kal-verstanden" data-kal-verstanden role="status" hidden></p></div>';
    }

    private static function holZiel(): string { return ' data-hol="' . self::a('/online/') . '" data-csrf="' . self::h(self::$csrf) . '"'; }

    /** Zeiten zur Wunschzeit (GET, JSON); die Anfrage enthält nie etwas über den Patienten. */
    public static function wunschZeiten(\PraxisherzModul $k, string $art, string $text, string $haelfte, string $tage, int $ohne, int $person = 0): array {
        return Wunsch::suchen($art, Oeffnung::paket($k), $text, $haelfte, array_values(array_intersect(range(1, 7), array_map('intval', array_filter(explode(',', $tage), 'ctype_digit')))), $ohne, $person);
    }

    /** Haken „Zettel“, nur mit zugeordnetem Bondrucker. Die Wahl merkt sich der Browser je Person. */
    private static function zettel(\PraxisherzModul $k): string {
        return Bon::drucker($k) === '' ? '' : '<label class="check kal-zettel"><input type="checkbox" name="zettel" value="1" form="kal-form" data-kal-merken="zettel"> Zettel für den Patienten drucken' . (($am = $k->amDrucker('bon')) !== '' ? ' <small>' . trim(\htmlspecialchars($am, ENT_QUOTES)) . '</small>' : '') . '</label>';
    }

    /** Wortlaut wie beim Senden, für Tag und Uhrzeit steht Nachricht::WANN. */
    private static function smsText(\PraxisherzModul $k, array $art, array $patient, string $was, bool $eigen): string {
        return Nachricht::text($k, ['hinweis' => (string)$art['hinweis'], 'art_name' => (string)$art['name'], 'anruf' => Anruf::istAnruf($art), 'patient' => $patient], $was, $eigen, Nachricht::WANN);
    }

    /** Satz unter der Vorschau; dieselben Worte in der Antwort auf die Wahl der Nummer. */
    private static function smsSatz(bool $eigen): string { return $eigen ? 'Der Anlass steht nie in der SMS.' : 'Die Nummer ist nicht beim Patienten hinterlegt. Die SMS nennt nur Praxis, Tag und Uhrzeit.'; }

    /** Häkchen und Vorschau: genau der Text, der hinausgeht; statt des Codes im Link steht „…“ (im Merkmal data-kal-text in voller Länge). $satz '' = noch keine Nummer. */
    private static function smsKasten(string $text, string $satz, string $knopf): string {
        return '<div class="kal-sms">' . $knopf . '<p data-kal-text="' . self::h($text) . '">' . str_replace(self::h(Nachricht::WANN), '<span data-kal-satzzeit>…</span>', self::h((string)preg_replace('/…{2,}/u', '…', $text))) . '</p><small class="muted" data-kal-satz>' . self::h($satz) . '</small></div>';
    }

    private static function wann(array $art): string {
        return '<div class="kal-fazit pf-' . (int)$art['farbe'] . '">' . self::ico((string)$art['symbol']) . '<div><strong data-kal-wann>Bitte eine Zeit wählen</strong><small>' . self::h((string)$art['name']) . ' · ' . (int)$art['dauer'] . ' Min.' . (Anruf::istAnruf($art) ? ' · Praxis ruft an' : '') . '</small></div></div>';
    }

    /** „Bei: egal · Dr. Beispiel · Dr. Muster“, erst mit mehreren Personen an dieser Terminart; $seite = Adresse ohne „bei“. @return array{0:string, 1:int} Auswahl, gewählte Person (0 = egal) */
    private static function beiWem(string $art, int $person, string $seite): array {
        $leute = array_intersect_key(Ressourcen::personen(), array_flip(Ressourcen::bedarf($art)['personen']));
        if (count($leute) < 2) return ['', 0];
        if (!isset($leute[$person])) $person = 0;
        $o = '';
        foreach ([0 => 'egal'] + $leute as $id => $name) $o .= '<a class="vg-chip' . ($id === $person ? ' on" aria-current="true' : '') . '" href="' . self::a($seite . '&bei=' . $id) . '">' . self::h($name) . '</a>';
        return ['<div class="vg-chips kal-beiwem" role="group" aria-label="Bei wem?"><span class="muted">Bei:</span>' . $o . '</div>', $person];
    }

    // ---- Seiten -----------------------------------------------------------------------------------------------------

    /** @param string $trotz einschieben | mehr, wenn die gewünschte Zeit gerade vergeben wurde */
    public static function vergeben(\PraxisherzModul $k, string $wahl, int $beginn, string $trotz, string $vorgang = '', int $person = 0, int $anlass = 0, array $recall = [], array $filter = []): string {
        $arten = Terminarten::liste();
        $art = null;
        // Zu einer Erinnerung im Recall (Knopf in Sono oder „Offen im Recall“): Verweis, Wunschzeit und die Terminart, die zuletzt dafür gewählt war
        $recall = array_filter(['recall' => preg_match(RecallTermin::VERWEIS, $recall['recall'] ?? '') ? $recall['recall'] : '', 'recall_fuer' => preg_match(RecallTermin::FUER, $recall['recall_fuer'] ?? '') ? $recall['recall_fuer'] : '', 'wunsch' => Zeit::tag($recall['wunsch'] ?? '') ?? '']);
        self::$wunsch = ($recall['wunsch'] ?? '') > Zeit::heute() && !$beginn ? 'um ' . date('d.m.Y', (int)Zeit::punkt($recall['wunsch'], 720)) : '';
        if ($wahl === '' && isset($recall['recall_fuer'])) $wahl = RecallTermin::artFuer($recall['recall_fuer']);
        foreach ($arten as $a) if ($a['kennung'] === $wahl) $art = $a;
        $art ??= array_values(array_filter($arten, static fn(array $a): bool => Zeitplan::hatZeiten((string)$a['kennung'])))[0] ?? null;
        if (!$art || (!self::mitZeiten() && $trotz === '')) return self::ohneZeiten();
        $kennung = (string)$art['kennung'];
        $anlass = in_array($anlass, array_map('intval', array_column(Terminarten::anliegen($kennung), 'id')), true) ? $anlass : 0;
        $art['dauer'] = Terminarten::dauer($art, $anlass ? [$anlass] : []);
        Frei::$laenger = [$kennung => (int)$art['dauer']];
        // Aus dem Telefon („Andere Zeit“): Patient, Nummer, Anlass und Wünsche sind schon da
        $v = $vorgang !== '' ? Anliegen::gemerkt($k, $vorgang, $k->benutzer()) : null;
        $mit = ($v ? '&vorgang=' . $vorgang : '') . (isset($recall['recall']) ? '&recall=' . $recall['recall'] : '') . (isset($recall['recall_fuer']) ? '&fuer=' . $recall['recall_fuer'] : '') . (isset($recall['wunsch']) ? '&wunsch=' . $recall['wunsch'] : '');
        $o = $vorgang !== '' && !$v ? '<p class="error">Die Angaben aus dem Telefon sind nicht mehr da. Bitte dort noch einmal auf „Andere Zeit“ klicken.</p>' : '';
        $o .= '<input type="hidden" name="recall" value="' . ($recall['recall'] ?? '') . '" data-kal-recall><div class="vg-chips kal-recall" data-kal-recall-offen data-art="' . $kennung . '" data-ziel="' . self::a('/vergeben') . '" hidden></div>';
        $o .= AnlassAnsicht::suche($k, $kennung, ($beginn ? '&beginn=' . $beginn : '') . $mit);
        $o .= BesuchAnsicht::platz($arten);
        if (count($arten) > 1) {
            $o .= '<div class="kal-schritt"><h2>Terminart</h2></div>' . BesuchAnsicht::filter($arten, $filter) . '<div class="vg-chips kal-arten">';
            foreach ($arten as $a) $o .= '<a class="vg-chip' . ($a['kennung'] === $kennung ? ' on" aria-current="true' : '') . '" href="' . self::a('/vergeben?art=' . $a['kennung'] . ($beginn ? '&beginn=' . $beginn : '') . $mit) . '"' . BesuchAnsicht::merkmale($a) . '>' . self::ico((string)$a['symbol']) . self::h((string)$a['name']) . '</a>';
            $o .= '</div>';
        }
        $sms = $k->nachrichtenBereit()['sms'];
        [$bei, $person] = self::beiWem($kennung, $person, ($ohne = '/vergeben?art=' . $kennung . ($beginn ? '&beginn=' . $beginn : '') . $mit) . ($anlass ? '&anlass=' . $anlass : ''));
        $o .= $bei . self::zeiten($kennung, Oeffnung::paket($k), $beginn, 0, $trotz, $person, $v !== null || self::$wunsch !== '') . '<div class="kal-schritt"><h2>Worum geht es?</h2></div>' . '<p class="muted kal-statt">Ausgeblendet, solange die Namen ausgeblendet sind.</p><div data-kal-p>' . ($v && $v['au'] ? '<p class="kal-au-bitte">' . self::ico('info') . 'AU gewünscht. Bitte erfragen, ab wann und wie viele Tage.</p>' : '') . self::angaben($kennung, ($v ? ['anlass' => $v['anlass'], 'rezept' => $v['rezept']] : []) + ['anliegen' => $anlass ? [['id' => $anlass]] : []], $ohne . ($person ? '&bei=' . $person : '')) . '</div>';
        $handy = BuchungAnsicht::nummer($art, (string)($v['rueckruf'] ?? '')) . '<label>Handynummer <small class="muted">freiwillig</small><input name="handy" type="tel" maxlength="30" autocomplete="off" form="kal-form" data-kal-handy' . ($v && $v['handy'] !== '' ? ' value="' . self::h(self::nr($v['handy'])) . '" data-wieder' : '') . '></label><div data-kal-nummer></div>';
        return '<div class="pk-platz">' . ($v ? self::patientFest($v['patient']) : self::patientPlatz()) . '</div><div class="kal-zwei">' . self::form('vergeben', ['terminart' => $kennung, 'kennung' => bin2hex(random_bytes(16)), 'von_seite' => 'vergeben'] + ($anlass ? ['anlass_wahl' => $anlass] : []) + ($person ? ['bei' => $person] : []) + ($v ? ['vorgang' => $vorgang] : []) + array_intersect_key($recall, ['recall_fuer' => 1]), self::patientFelder() . $o, 'card kal-formular', ' id="kal-form" data-kal-form')
            . '<div class="kal-rechts"><section class="card"><h2>Termin</h2>' . self::wann($art) . $handy . '<div data-kal-meldungen></div>'
            . ($sms ? self::smsKasten(self::smsText($k, $art, [], 'neu', false), '', '<label class="check"><input type="checkbox" name="sms" value="1" form="kal-form" data-kal-smsan disabled> SMS schicken</label>') : '') . ErinnerungAnsicht::haken($k, $art) . AnlassAnsicht::haken($k, $art, $anlass) . self::zettel($k)
            . '</section><div class="kal-fuss">' . ErinnerungAnsicht::sagen($art) . '<button class="primary mit-icon kal-los" form="kal-form">' . self::ico('haken') . '<span>Termin vergeben<small data-kal-wann></small></span></button>' . BuchungAnsicht::waehltSelbst($k, $art, $v ? $vorgang : '') . WartelisteAnsicht::vormerken($art) . '</div></div></div>';
    }

    /** Patient aus dem Anliegen: steht fest. Wer jemand anderen braucht, wählt ihn im Telefon. */
    private static function patientFest(array $p): string {
        return '<div data-kal-patient data-csrf="' . self::h(self::$csrf) . '" data-ziel="' . self::a('/patient') . '" data-fest="' . self::h((string)json_encode($p, JSON_UNESCAPED_UNICODE)) . '">' . self::patientKarte(['patient' => $p]) . '</div>' . self::auge(true);
    }

    private static function patient(array $t): string { return self::patientKarte($t) . self::auge(true); }

    private static function patientKarte(array $t): string {
        $p = $t['patient'];
        return \PraxisherzModul::patientKarte(['nachname' => $p['nachname'], 'vorname' => $p['vorname'], 'nummer' => $p['nummer'], 'geburtsdatum' => $p['geburtsdatum'], 'quelle' => $p['nummer'] !== '' ? 'telefonbuch' : 'hand', 'modul' => 'kalender', 'csrf' => self::$csrf,
            'info' => implode(' · ', array_filter([self::geb($p['geburtsdatum']), $p['nummer'] !== '' ? 'Nr. ' . ltrim($p['nummer'], '0') : '']))]);
    }

    /** $klaerung = Seite, von der „Andere Zeit“ unter „Termine klären“ kam ('' = Tagesliste): Dann erfährt es der Patient von selbst, oder er kommt auf die Telefonliste. null = gewöhnliches Verlegen */
    public static function verlegen(\PraxisherzModul $k, array $t, string $trotz, int $beginn = 0, string $wunsch = '', ?string $klaerung = null): string {
        $art = (array)Terminarten::eine($t['terminart']);
        $art['dauer'] = Terminarten::dauer($art, array_map('intval', array_column($t['anliegen'], 'id')));
        Frei::$laenger = [$t['terminart'] => (int)$art['dauer']];
        $sms = $k->nachrichtenBereit()['sms'] ? Kontakt::sms($t) : null;
        // Zuerst dieselbe Person wie bisher, außer sie ist an dem Tag nicht da
        $da = Ressourcen::jeTermin($t['tag'])[$t['id']]['id'] ?? 0;
        // Vorgewählt ist die Zeit aus dem Kasten „Termine klären“; ist sie weg oder fehlt sie, der nächste Vorschlag und nicht die nächste freie Zeit: Der Patient muss sie noch rechtzeitig erfahren
        if ($klaerung !== null && $trotz === '' && !($beginn && array_filter(Frei::tag($t['terminart'], Zeit::tagVon($beginn), Oeffnung::paket($k), $t['id'])['plaetze'], static fn(array $p): bool => $p['beginn'] === $beginn && $p['frei'])) && ($v = Klaerung::vorschlaege($k, [$t['id']])[$t['id']] ?? null)) { $beginn = $v['beginn']; if (!$v['bei']) $da = 0; }
        [$bei, $person] = self::beiWem($t['terminart'], ctype_digit($wunsch) ? (int)$wunsch : ($da && !Ressourcen::weg([$da], $t['tag']) ? $da : 0), '/verlegen?id=' . $t['id'] . ($klaerung !== null ? '&klaerung=1' . (in_array($klaerung, ['klaeren', 'telefonliste'], true) ? '&seite=' . $klaerung : '') : ''));
        $kasten = '';
        if ($klaerung !== null) {
            $weg = Absage::weg($k, $t); $sms = null;
            $kasten = '<p>' . match ($weg['weg']) { 'sms' => 'Der Patient bekommt eine SMS.', 'mail' => 'Der Patient bekommt eine E-Mail.', default => 'Bitte anrufen: ' . self::h($weg['grund']) . '. Der Patient steht dann in der Telefonliste.' } . '</p><p class="muted">3 Minuten lang lässt sich alles zurücknehmen.' . ($weg['weg'] === 'liste' ? '' : ' Beginnt der neue Termin in der nächsten Stunde, geht keine Nachricht hinaus: Dann steht der Patient in der Telefonliste.') . '</p>';
        } elseif ($sms && $sms['grund'] === '') $kasten = self::smsKasten(self::smsText($k, $art, $t['patient'], 'verlegt', $sms['eigen']), self::smsSatz($sms['eigen']), '<label class="check"><input type="checkbox" name="sms" value="1" form="kal-form"' . ($sms['keine'] || self::nummerFrage($sms) !== '' ? '' : ' checked') . '> SMS an ' . self::h(self::nr($sms['handy'])) . '</label>' . ($sms['keine'] ? '<p class="error">Der Patient möchte keine SMS.</p>' : ''))
            . self::nummerHinweis($sms, ' form="kal-form"');
        elseif ($sms) $kasten = '<p class="muted">Keine SMS möglich: ' . self::h($sms['grund']) . ' <a href="' . self::a('/angaben?id=' . $t['id']) . '">Nummer eintragen</a></p>';
        return '<div class="kal-zwei">' . self::form($klaerung !== null ? 'klaerung-verlegen' : 'verlegen', ['id' => $t['id'], 'fassung' => $t['fassung'], 'von_seite' => 'verlegen'] + ($klaerung !== null ? ['marke' => bin2hex(random_bytes(16)), 'seite' => $klaerung, 'von_tag' => $t['tag']] : []) + ($person ? ['bei' => $person] : []), '<p class="kal-bisher">Bisher <strong>' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr</strong>. Der alte Termin wird erst frei, wenn der neue steht.</p>' . $bei . self::zeiten($t['terminart'], Oeffnung::paket($k), $beginn, $t['id'], $trotz, $person), 'card kal-formular', ' id="kal-form" data-kal-form="ohne"')
            . '<div class="kal-rechts"><section class="card"><h2>Neue Zeit</h2>' . self::wann($art) . ($klaerung !== null ? $kasten : BuchungAnsicht::verlegen($t) . $kasten . self::zettel($k)) . '</section><div class="kal-fuss">' . ErinnerungAnsicht::sagen($art) . '<button class="primary mit-icon kal-los" form="kal-form"' . ($sms && $sms['grund'] === '' && ($f = self::nummerFrage($sms)) !== '' ? ' data-kal-frage="' . self::h($f) . '"' : '') . '>' . self::ico('haken') . '<span>Termin verlegen<small data-kal-wann></small></span></button><p><a href="' . self::a(in_array($klaerung, ['klaeren', 'telefonliste'], true) ? '/' . $klaerung : '/?tag=' . $t['tag'] . '&id=' . $t['id']) . '">Abbrechen</a></p></div></div></div>';
    }

    public static function aendern(array $t): string {
        $art = (array)Terminarten::eine($t['terminart']);
        return '<div class="kal-zwei">' . self::form('angaben', ['id' => $t['id'], 'fassung' => $t['fassung'], 'von_seite' => 'angaben'], '<div class="kal-schritt"><h2>Worum geht es?</h2></div><p class="muted kal-statt">Ausgeblendet, solange die Namen ausgeblendet sind.</p><div data-kal-p>' . self::angaben($t['terminart'], $t) . '</div>', 'card kal-formular', ' id="kal-form"')
            . '<div class="kal-rechts"><section class="card"><h2>Termin</h2>' . str_replace(['data-kal-wann', 'Bitte eine Zeit wählen'], ['', Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr'], self::wann($art))
            . BuchungAnsicht::nummer($art, $t['rueckruf'] !== '' ? $t['rueckruf'] : $t['handy']) . '<label>Handynummer <small class="muted">freiwillig, für die SMS</small><input name="handy" type="tel" maxlength="30" autocomplete="off" form="kal-form" value="' . self::h(self::nr($t['handy'])) . '" data-kal-handy></label><div data-kal-nummer data-termin="' . $t['id'] . '" data-csrf="' . self::h(self::$csrf) . '" data-ziel="' . self::a('/patient') . '"></div></section><div class="kal-fuss"><button class="primary mit-icon kal-los" form="kal-form">' . self::ico('haken') . 'Speichern</button><p><a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '">Abbrechen</a></p></div></div></div>';
    }

    /**
     * Antwort auf die Wahl eines Patienten (POST, JSON): Handynummer laut Verzeichnis, seine offenen Termine, ob die Nummer (auch) jemand anderem gehört, wie sie zum
     * Eintrag im Verzeichnis steht (Kontakt::lage) und der Wortlaut der SMS für hinterlegte (eigen) und andere Nummern.
     * $handy = im Formular getippte Nummer statt der aus dem Verzeichnis; $termin = vorhandener Termin statt eines Patienten (Angaben ändern). @return array<string,mixed>
     */
    public static function auskunft(\PraxisherzModul $k, array $roh, string $handy, string $art = '', int $termin = 0): array {
        $p = $termin ? (Termine::eins($k, $termin) ?? throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.'))['patient'] : Angaben::patient($roh);
        $v = Kontakt::vorschlag($p);
        $n = \PraxisherzModul::handy($handy) ?: ($handy === '' ? $v['handy'] : '');
        $e = Kontakt::eintrag($p);
        $fremd = $n !== '' ? \PraxisherzPatienten::fremd($e, $n) : [];
        $l = Kontakt::lage($e, $n);
        $a = Terminarten::eine($art);
        $texte = [];
        foreach ($a ? ['eigen' => true, 'sonst' => false] : [] as $x => $eigen) $texte[$x] = ['text' => self::smsText($k, $a, $p, 'neu', $eigen), 'satz' => self::smsSatz($eigen)];
        $was = static fn(bool $eigen): string => ($eigen && $k->darfNennen('name') ? 'Name, ' : '') . ($eigen && $k->darfNennen('termin') ? 'Terminart, ' : '') . 'Tag und Uhrzeit';
        return ['nummer' => $n === '' ? null : ['handy' => $n, 'lesbar' => self::nr($n), 'eigen' => $l['eigen'], 'eintragen' => $l['eintragen'], 'anders' => self::nr($l['anders']), 'marke' => $l['marke']], 'texte' => $texte, 'was' => ['eigen' => $was(true), 'sonst' => $was(false)],
            'handy' => self::nr($v['handy']), 'keine' => $v['keine'], 'termine' => array_map(static fn(array $t): array => ['wann' => Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr', 'art' => $t['terminart'], 'name' => $t['art_name'], 'link' => self::u('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id']], Termine::fuerPatient($k, $p, true)),
            'fremd' => $fremd ? ['satz' => implode(' ', array_unique(array_column($fremd, 'satz'))), 'marken' => implode(',', array_column($fremd, 'marke')), 'stark' => \PraxisherzPatienten::fremdFrage($fremd) !== ''] : null] + ['besuch' => $termin ? null : Besuch::auskunft($k, $p, $art)] + ErinnerungAnsicht::auskunft($k, $p, $art, $termin) + BuchungAnsicht::auskunft($k, $p, $art, $termin) + ['einladung' => $termin ? null : self::eingeladen($k, $p)];
    }

    /** Ist der Patient zu einem Termin eingeladen? Für die Zeile unter den Zeiten (buchung.js). */
    private static function eingeladen(\PraxisherzModul $k, array $p): ?array {
        Einladung::einsammeln($k);
        if (!($e = Einladung::auskunft($k, $p))) return null;
        return ['art' => $e['art'], 'satz' => ($e['name'] !== '' ? 'Eingeladen zu: ' . $e['name'] : 'Zum Termin eingeladen') . ', ' . Zeit::kurz($e['tage'][0]) . ' bis ' . Zeit::kurz($e['tage'][1])] + ($e['davor'] !== '' ? ['davor' => $e['davor'], 'name' => $e['davor_name'], 'spanne' => Mehrere::spanneText($e['von'], $e['bis']) . ' vorher', 'von' => $e['von'], 'bis' => $e['bis']] : []);
    }

    /** Freie Zeiten eines Tages (GET, JSON) */
    public static function freieZeiten(\PraxisherzModul $k, string $art, string $tag, int $ohne, int $person = 0): array {
        $f = Frei::tag($art, $tag, Oeffnung::paket($k), $ohne, $person);
        $eigen = $ohne ? (int)(Speicher::zeile('SELECT beginn FROM termine WHERE id = ?', [$ohne])['beginn'] ?? 0) : 0;
        $ab = Anruf::istAnruf((array)Terminarten::eine($art));
        return ['text' => $f['zu'] !== '' ? 'Geschlossen: ' . $f['zu'] : (Tagessperre::gilt($tag) ? Tagessperre::GRUND . '. Einschieben geht trotzdem.' : ($f['fenster'] ? 'Nichts frei.' : 'An diesem Tag gibt es keine Terminzeiten.')),
            'zeiten' => array_values(array_map(static fn(array $p): array => ['beginn' => $p['beginn'], 'uhr' => $p['uhr'], 'wann' => Zeit::kurz($tag) . ', ' . $p['uhr'] . ' Uhr', 'satz' => Zeit::satz($tag, $p['uhr'], $ab)] + ($p['frei'] ? [] : ['online' => true, 'tag' => $tag]), array_filter($f['plaetze'], static fn(array $p): bool => ($p['frei'] || self::holbar($p)) && $p['beginn'] !== $eigen)))];
    }
}
