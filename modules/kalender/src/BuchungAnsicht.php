<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Was die übrigen Buchungswege (Telefontermin, weitere Terminarten online, Terminlink, mehrere Termine) auf den Seiten zeigen. Eingehängt sind die Stellen schon; '' = dort steht nichts. */
final class BuchungAnsicht extends Ansicht {
    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Haken „Die Praxis ruft den Patienten an“ in „Name, Dauer und Hinweise“; gespeichert mit dem Knopf der Zeile (Anruf::speichern) */
    public static function anruf(array $a): string { return AnrufAnsicht::haken($a); }
    /** Oben in „Online buchen und absagen“, nicht beim Akuttermin: Aus, nur mit Terminlink, für alle, dazu die Frage; mit eigenen Formularen */
    public static function online(array $a): string {
        $k = \kal_modul(); $art = (string)$a['kennung']; $weg = OnlineArten::weg($a);
        if ($weg === 'aus' && ($g = OnlineArten::geht($k, $a)) !== '') return '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . self::h($g) . '</div></div>';
        $paket = Oeffnung::paket($k); $f = OnlineArten::formular($a);
        $chips = $tage = $min = $anteile = '';
        foreach (OnlineArten::WEGE as $w => $t) $chips .= self::chip('radio', 'online', $w, $t, $w === $weg);
        foreach (OnlineArten::TAGE as $w => $t) $tage .= '<option value="' . $w . '"' . ($w === $f['vorlauf_tage'] ? ' selected' : '') . '>' . $t . '</option>';
        foreach (OnlineArten::SPAETESTENS as $w => $t) $min .= '<option value="' . $w . '"' . ($w === $f['vorlauf_min'] ? ' selected' : '') . '>' . $t . '</option>';
        foreach (Online::ANTEILE as $w => $t) $anteile .= self::chip('radio', 'homepage_anteil', (string)$w, $t, $w === $f['homepage_anteil']);
        $zahlen = OnlineArten::zahlen($a, $paket);
        $neu = T2medSperre::unbestaetigt($art, $paket); $haken = T2medSperre::bestaetigt($art);
        $zeiten = implode(', ', array_filter(array_map(static fn(string $t, array $z): string => $z ? ucfirst($t) . ' ' . Zeit::zeitraeumeText($z) : '', array_keys($woche = Terminarten::zeiten($art)), $woche)));
        $wartet = $weg !== 'aus' ? OnlineArten::wartet() : '';
        return ($wartet !== '' ? '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>' . self::h($wartet) . '</div></div>' : '')
            . self::form('onlineart-speichern', ['art' => $art, 'mehr' => 'absagen'], '<h3>Wer darf online buchen?</h3><div class="vg-chips" role="radiogroup" aria-label="Wer darf online buchen?">' . $chips . '</div>'
            . '<p class="muted" data-wenn="aus">Diese Termine vergeben nur Sie.</p>'
            . '<p class="muted" data-wenn="link">Auf der Homepage steht davon nichts. Nur wer von Ihnen einen Link bekommt, kann wählen.</p>'
            . '<p class="muted" data-wenn="alle">Auf Ihrer Homepage steht dann neben „Ich bin akut krank“ die Kachel „Termin buchen“. Ihr bisheriger Link „Andere Termine“ bleibt.</p>'
            . '<div data-wenn="an"><div data-wenn="alle"><div class="hilfe-zeile"><label for="online-name">Name auf der Homepage</label>' . \PraxisherzModul::hilfe('Einfache Worte, zum Beispiel „Blutabnahme“ statt „Labor nü“.') . '</div><input id="online-name" name="online_name" maxlength="' . OnlineArten::NAME_MAX . '" value="' . self::h((string)$a['online_name']) . '" placeholder="' . self::h((string)$a['name']) . '"></div>'
            . '<div class="form-zwei"><label>Buchbar<select name="vorlauf_tage">' . $tage . '</select></label><label>Spätestens<select name="vorlauf_min">' . $min . '</select></label></div>'
            . '<div data-wenn="alle"><h3>Wie viele Zeiten gehen online?</h3><div class="vg-chips" role="radiogroup" aria-label="Wie viele Zeiten gehen online?">' . $anteile . '</div>'
            . '<p class="kal-folge" data-kal-onlinezahl="' . self::h((string)json_encode($zahlen)) . '" aria-live="polite">' . self::zahlSatz($zahlen[$f['vorlauf_tage']][$f['vorlauf_min']], $f['vorlauf_tage'], $f['homepage_anteil']) . '</p></div>' . self::laenger($a)
            . '<p class="kal-folge" data-wenn="link">Zeiten werden erst reserviert, wenn ein Link unterwegs ist: höchstens ' . OnlineArten::LINK_JE_HALBTAG . ' je halbem Tag.</p>'
            . '<label class="check"><input type="checkbox" name="gesperrt" value="1"' . ($haken && $neu === '' ? ' checked' : '') . '><span>Diese Zeiten sind in T2med gesperrt: <strong>' . self::h($zeiten) . '</strong>. Sonst gibt es Termine doppelt.</span></label>'
            . ($weg !== 'aus' && $neu !== '' ? '<p class="error">Noch nicht online, bitte bestätigen: ' . self::h($neu) . '</p>' : '')
            . (Online::woerterHaken() ? '' : '<p class="error" data-wenn="alle">Vorher müssen die <a href="#woerter">Notfall- und Krisenwörter</a> ärztlich geprüft sein.</p>')
            . '</div><button class="secondary">Speichern</button>', 'kal-einst kal-schmal kal-onlineart')
            . match ($weg) {
                'alle' => '<h3 class="kal-unterteil">Frage vor der Buchung</h3>' . self::frage($a),
                'link' => '<p class="muted kal-unterteil">Mit Terminlink wird nicht gefragt.</p><details class="kal-andere"><summary>Frage vor der Buchung vorbereiten <small class="muted">gilt erst, wenn die Terminart für alle online ist</small></summary><div class="kal-andere-innen">' . self::frage($a) . '</div></details>',
                default => '',
            };
    }

    /** Anlässe, die länger dauern als die Terminart, stehen online nicht zur Wahl: Die Zeiten dort sind so lang wie sie. */
    public static function laenger(array $a): string {
        $x = array_diff(array_column(Terminarten::anliegen((string)$a['kennung']), 'name', 'id'), array_column(Terminarten::anliegenOnline($a), 'name', 'id'));
        return !$x ? '' : '<p class="muted" data-wenn="alle">Nicht online, weil länger als ' . (int)$a['dauer'] . ' Minuten: ' . self::h(implode(', ', $x)) . '. Das ändern Sie unter <a href="#anlaesse">Anlässe</a>.</p>';
    }

    /** „In den nächsten 4 Wochen sind 46 Zeiten frei: 23 gehen online, 23 bleiben bei Ihnen.“; genauso in buchung.js. @param array{frei:int, online:array<int,int>} $z */
    private static function zahlSatz(array $z, int $tage, int $anteil): string {
        $wann = 'In ' . str_replace('die ', 'den ', OnlineArten::TAGE[$tage]) . (str_ends_with(OnlineArten::TAGE[$tage], 'Monate') ? 'n' : '');
        if (!$z['frei']) return $wann . ' ist keine Zeit frei.';
        $n = min(OnlineArten::HOECHSTENS, $z['online'][$anteil]); $bleibt = $z['frei'] - $n;
        return $wann . ($z['frei'] === 1 ? ' ist 1 Zeit frei: ' : ' sind ' . $z['frei'] . ' Zeiten frei: ') . $n . ($n === 1 ? ' geht online, ' : ' gehen online, ') . $bleibt . ($bleibt === 1 ? ' bleibt bei Ihnen.' : ' bleiben bei Ihnen.');
    }
    /** Grauer Wert dazu, '' = es bleibt beim Wert von „Wenn Patienten absagen oder verschieben“ */
    public static function onlineWert(array $a): string { return ['aus' => 'aus', 'link' => 'nur mit Terminlink', 'alle' => 'für alle'][OnlineArten::weg($a)]; }
    /** Zeile „Zweiter Termin danach“; '' = die Zeile fehlt */
    public static function zweiter(array $a): string { return MehrereAnsicht::zweiter($a); }
    public static function zweiterWert(array $a): string { return MehrereAnsicht::zweiterWert($a); }
    /** „Online buchen“ (Akuttermin), Zeile „Frage vor der Buchung“; '' = die Zeile fehlt */
    public static function frage(array $a): string {
        $an = (string)$a['frage'] !== ''; $richtig = (string)$a['frage_richtig'];
        $vor = $ja = '';
        foreach (Frage::VORSCHLAEGE as [$f, $r, $h]) $vor .= '<button type="button" class="vg-chip" data-kal-vorschlag="' . self::h((string)json_encode([$f, $r, $h], JSON_UNESCAPED_UNICODE)) . '">' . self::h($f) . '</button>';
        foreach (Frage::ANTWORT as $w => $t) $ja .= self::chip('radio', 'richtig', $w, $t, $w === $richtig);
        return self::form('frage-speichern', ['art' => (string)$a['kennung']], ($a['kennung'] === Online::art() ? '<p class="muted">Am besten keine Frage: Wer krank ist, soll schnell durchkommen.</p>' : '')
            . '<div class="hilfe-zeile"><label class="check"><input type="checkbox" name="frage_an" value="1"' . ($an ? ' checked' : '') . '> Vor der Buchung eine Frage stellen</label>' . \PraxisherzModul::hilfe('Nur Organisatorisches fragen, nie nach Beschwerden oder Krankheiten. Die Antwort bleibt im Browser des Patienten und wird nirgends gespeichert. Eine Sperre ist es nicht: Wer zurückgeht und anders antwortet, kommt weiter.') . '</div>'
            . '<div class="kal-fragefelder"><div class="vg-chips kal-vorschlaege" role="group" aria-label="Vorschläge">' . $vor . '</div>'
            . '<label>Ja/Nein-Frage<input name="frage" maxlength="' . Frage::MAX . '" value="' . self::h((string)$a['frage']) . '"></label>'
            . '<div class="kal-weiter"><span>Weiter geht es mit</span><div class="vg-chips" role="radiogroup" aria-label="Weiter geht es mit">' . $ja . '</div></div>'
            . '<label>Hinweis bei der anderen Antwort<textarea name="hinweis" rows="2" maxlength="' . Frage::HINWEIS_MAX . '" placeholder="' . Frage::HINWEIS . '">' . self::h((string)$a['frage_hinweis']) . '</textarea></label>'
            . '<p class="kal-folge" data-kal-fragesatz aria-live="polite">Wer „' . Frage::ANTWORT[$richtig === 'ja' ? 'nein' : 'ja'] . '“ antippt, sieht: „' . self::h(Frage::hinweis($a)) . '“ und kann diesen Termin nicht online buchen.</p></div><button class="secondary">Speichern</button>', 'kal-einst kal-schmal kal-frageform');
    }
    public static function frageWert(array $a): string { return (string)$a['frage'] !== '' ? (string)$a['frage'] : 'keine'; }
    /** „Online buchen“, ganz unten: je weiterer Terminart eine Zeile. Sie ersetzt den Satz „Andere Terminarten kommen später.“ */
    public static function weitere(): string {
        $o = '';
        foreach (Terminarten::liste() as $a) if (OnlineArten::istWeitere($a)) $o .= '<li><a href="' . self::a('/einstellungen?art=' . $a['kennung'] . '&mehr=absagen#absagen') . '">' . self::ico((string)$a['symbol']) . '<strong>' . self::h((string)$a['name']) . '</strong><span class="muted">' . self::onlineWert($a) . '</span></a></li>';
        return $o === '' ? '' : '<h3 class="kal-unterteil">Andere Terminarten online</h3><ul class="kal-weitere">' . $o . '</ul>';
    }

    // ---- Termin vergeben, verlegen, Angaben ändern ------------------------------------------------------------------

    /** Unter den Zeiten von „Termin vergeben“ und „Verlegen“ ($ohne = Termin, der verlegt wird, sonst 0): „Mehrere Termine“ */
    public static function unterZeiten(\PraxisherzModul $k, string $art, int $ohne): string { return $ohne ? '' : MehrereAnsicht::unterZeiten($art); }
    /** Beim Verlegen eines von mehreren: „nur dieser“, „ab hier alle 4“ (Feld ab_hier) */
    public static function verlegen(array $t): string { return $t['verbund'] ? MehrereAnsicht::verlegen($t) : ''; }
    /** Über der Handynummer: „Nummer für den Anruf“. $nr = steht schon am Termin oder am Anliegen */
    public static function nummer(array $art, string $nr = ''): string { return Anruf::istAnruf($art) ? AnrufAnsicht::nummer($nr) : ''; }
    /** Unter dem Knopf „Termin vergeben“: „Patient wählt selbst“. $vorgang = Kennung aus „Andere Zeit“ des Telefons, sonst '' */
    public static function waehltSelbst(\PraxisherzModul $k, array $art, string $vorgang = ''): string {
        if (!OnlineArten::istWeitere($art) || OnlineArten::geht($k, $art) !== '') return '';                          // ohne Homepage oder SMS: kein Wort davon
        if (OnlineArten::weg($art) === 'aus') return empty(self::$r['einstellen']) ? '' : '<p class="muted kal-selbst-aus kal-selbst-anbieten">Terminlink: für diese Terminart ausgeschaltet. <a href="' . self::a('/einstellungen?art=' . $art['kennung'] . '&mehr=absagen#absagen') . '">Einschalten</a></p>';      // nur wer es ändern kann, und nicht am Handy
        if (($g = Terminlink::grund($k, $art)) !== '') return '<p class="muted kal-selbst-aus">„Patient wählt selbst“ geht gerade nicht. ' . self::h($g) . '</p>';
        $frei = Terminlink::freiJe($k, $art);
        if (max($frei) < Terminlink::MINDEST) return '<p class="muted kal-selbst-aus">„Patient wählt selbst“ geht gerade nicht: Dafür sind zu wenige Zeiten frei.</p>';
        $ab = '';
        foreach ($frei as $t => $n) $ab .= '<option value="' . $t . '" data-frei="' . $n . '">' . Terminlink::AB[$t] . '</option>';
        $text = Terminlink::text($k, $bis = Terminlink::bis()); $zwei = Terminlink::zeichen($text) > Nachricht::EINE;
        return '<details class="kal-selbst" id="selbst"><summary class="button secondary mit-icon">' . self::ico('sms') . 'Patient wählt selbst</summary><div>'
            . '<label>Frühestens<select name="ab_tage" form="kal-form" data-kal-ab>' . $ab . '</select></label>'
            . '<div class="kal-sms"><p>' . self::h($text) . '</p><small class="muted">' . ($zwei ? '2 SMS. ' : '') . 'Name, Terminart und Anlass stehen nie darin.</small></div>'
            . '<p>Der Link gilt bis ' . Zeit::kurz($bis) . ' und nur für einen Termin. <span data-kal-frei>' . (Terminlink::zuWenig($frei[0]) ?: 'Dafür sind gerade ' . $frei[0] . ' Zeiten frei.') . '</span></p>'
            . '<p class="muted">Eilt es, bitte selbst einen Termin vergeben oder anrufen.</p>'
            . '<p class="kal-linkgrund" data-kal-linkgrund hidden></p><button class="primary mit-icon" form="kal-form" name="aktion" value="link-schicken" formnovalidate data-kal-link>' . self::ico('sms') . '<span>Link schicken</span></button></div></details>';
    }

    /** Zusätzliche Felder der Antwort auf die Wahl des Patienten (POST /kalender/patient), im Skript als Ereignis kal:patient: rueckruf = Vorschlag für die Nummer beim Telefontermin, link = bis wann sein Link zu dieser Terminart gilt, '' = keiner unterwegs. @return array<string,mixed> */
    public static function auskunft(\PraxisherzModul $k, array $patient, string $art, int $termin): array {
        $a = (array)Terminarten::eine($art);
        return (Anruf::istAnruf($a) ? ['rueckruf' => AnrufAnsicht::lesbar(Anruf::vorschlag($patient))] : [])
            + ($a && !$termin && OnlineArten::istWeitere($a) && OnlineArten::weg($a) !== 'aus' ? ['link' => ($l = Terminlink::unterwegs($k, $patient, $art)) ? Zeit::kurz((string)$l['bis']) : ''] : []);
    }

    // ---- Tagesliste -------------------------------------------------------------------------------------------------

    /** Knöpfe am Telefontermin statt „Ist da“ und „Fertig“; '' = wie bei jedem Termin. $menue liefert dazu das Menü „…“ */
    public static function knoepfe(array $t, callable $menue): string { return Anruf::istAnruf($t) ? AnrufAnsicht::knoepfe($t, $menue) : ''; }
    /** Vor der Uhrzeit: „ab“ */
    public static function vorUhr(array $t): string { return Anruf::istAnruf($t) ? '<small class="kal-ab">ab</small> ' : ''; }
    /** Hinter den Marken des Termins: „2 von 6“, „1 × nicht erreicht“ */
    public static function marke(array $t): string { return ($t['verbund'] ? MehrereAnsicht::marke($t) : '') . (Anruf::istAnruf($t) ? AnrufAnsicht::marke($t) : ''); }
    /** Im Menü „…“ des Termins, vor „Absagen“: „Alle 6 Termine zeigen“ */
    public static function menue(array $t): string { return $t['verbund'] ? MehrereAnsicht::menue($t) : ''; }
    /** Im Formular „Absagen“: „nur dieser“, „ab hier alle 4“ (Feld ab_hier) */
    public static function absagen(array $t): string { return $t['verbund'] ? MehrereAnsicht::absagen($t) : ''; }
    /** Statt der eigenen Zeile zur SMS: „in der SMS zu Mo 11.01.“, wenn eine SMS für mehrere Termine gilt; '' = die eigene */
    public static function smsAlle(array $t): string { return $t['verbund'] && !$t['sms'] ? MehrereAnsicht::sms($t) : ''; }
    /** „Bitte klären“: je Terminlink, den niemand benutzt hat, eine Zeile (li) */
    public static function linkZeilen(\PraxisherzModul $k): string {
        $o = '';
        foreach (Terminlink::vergeblich() as $l) {
            $wann = Zeit::kurz(Zeit::tagVon((int)$l['zeit'])); $von = $l['wer'] !== '' ? ' von ' . self::h((string)$l['wer']) : '';
            $o .= '<li id="l' . $l['id'] . '"><div>' . ($l['stand'] === 'abgelaufen' ? self::wer($k, $l) . ' hat den Terminlink nicht benutzt (' . self::h((string)$l['art_name']) . ', geschickt am ' . $wann . $von . ').'
                : 'Der Terminlink für ' . self::wer($k, $l) . ' kam nicht an (' . self::h((string)$l['art_name']) . ', ' . $wann . $von . '). ' . self::h((string)$l['meldung'])) . '</div><div class="kal-knoepfe">' . self::linkKnoepfe($l, '')
                . self::form('link-erledigt', ['id' => $l['id']], '<button class="secondary small">Erledigt</button>', 'inline') . '</div></li>';
        }
        return $o;
    }

    private static function wer(\PraxisherzModul $k, array $l): string { $p = Termine::patientVon($k, (int)$l['person']); return self::name(trim($p['nachname'] . ', ' . $p['vorname'], ', ')); }

    /** Knöpfe zu einem Link, den niemand benutzt hat; $seite = links auf der Seite „Terminlinks“ */
    private static function linkKnoepfe(array $l, string $seite): string {
        $f = ['id' => $l['id']] + ($seite !== '' ? ['seite' => $seite] : []);
        return self::form('link-termin', $f, '<button class="small">Termin vergeben</button>', 'inline') . self::form('link-nochmal', $f, '<button class="secondary small">Noch einmal schicken</button>', 'inline');
    }
    /** Darunter klein: „3 Terminlinks unterwegs“ */
    public static function unterwegs(): string { $n = Terminlink::zahlUnterwegs(); return $n ? '<p class="kal-unterwegs"><a href="' . self::a('/links') . '">' . self::ico('sms') . self::n($n, 'Terminlink', 'Terminlinks') . ' unterwegs</a></p>' : ''; }

    // ---- Seite „Terminlinks“ ----------------------------------------------------------------------------------------

    /** Alle der letzten 30 Tage in vier Gruppen, je Zeile höchstens die Knöpfe, die noch etwas ändern */
    public static function links(\PraxisherzModul $k): string {
        $gruppen = ['Unterwegs' => ['wartet', 'offen'], 'Gebucht' => ['gebucht'], 'Nicht benutzt' => ['abgelaufen', 'fehler'], 'Beendet' => ['zurueck', 'ersetzt', 'erledigt']];
        $liste = Terminlink::liste();
        $zurueck = '<p><a href="' . self::a('/') . '">Zurück zur Tagesliste</a></p>';
        if (!$liste) return '<section class="card">' . \PraxisherzModul::leer('sms', 'In den letzten 30 Tagen wurde kein Terminlink verschickt.') . '</section>' . $zurueck;
        $o = '';
        foreach ($gruppen as $titel => $staende) {
            $zeilen = '';
            foreach ($liste as $l) if (in_array($l['stand'], $staende, true)) $zeilen .= self::linkZeile($k, $l);
            if ($zeilen !== '') $o .= '<section class="card kal-links-liste"><h2>' . $titel . '</h2><ul>' . $zeilen . '</ul></section>';
        }
        return $o . $zurueck;
    }

    private static function linkZeile(\PraxisherzModul $k, array $l): string {
        $offen = in_array($l['stand'], ['wartet', 'offen'], true); $vergeblich = in_array($l['stand'], ['abgelaufen', 'fehler'], true);
        $dazu = match (true) {
            $l['stand'] === 'gebucht' && $l['termin_tag'] !== null => ' <a href="' . self::a('/?tag=' . $l['termin_tag'] . '&id=' . $l['termin']) . '#t' . $l['termin'] . '">' . Zeit::kurz((string)$l['termin_tag']) . ', ' . Zeit::uhrVon((int)$l['termin_beginn']) . ' Uhr</a>',
            $offen => ' <small class="muted">gilt bis ' . Zeit::kurz((string)$l['bis']) . ($l['ab'] > Zeit::heute() ? ', frühestens ' . Zeit::kurz((string)$l['ab']) : '') . '</small>',
            $l['meldung'] !== '' => ' <small class="muted">' . self::h((string)$l['meldung']) . '</small>',
            default => '',
        };
        return '<li><div>' . self::ico((string)$l['symbol']) . '<span>' . self::wer($k, $l) . ' <span class="muted">' . self::h((string)$l['art_name']) . '</span><small class="muted kal-klein">' . (['absage' => 'in der Absage', 'recall' => 'in der Erinnerung'][$l['quelle']] ?? 'geschickt') . ' am ' . Zeit::kurz(Zeit::tagVon((int)$l['zeit'])) . ', ' . Zeit::uhrVon((int)$l['zeit']) . ' Uhr' . ($l['wer'] !== '' ? ' von ' . self::h((string)$l['wer']) : '') . '</small></span></div>'
            . '<div><span class="tag' . ($vergeblich ? ' warn' : ($l['stand'] === 'gebucht' ? ' ok' : '')) . '">' . Terminlink::STAENDE[$l['stand']] . '</span>' . $dazu . '</div><div class="kal-knoepfe">'
            . ($offen ? self::form('link-zurueckziehen', ['id' => $l['id'], 'seite' => 'links'], '<button class="secondary small" data-frage="Link zurückziehen?">Zurückziehen</button>', 'inline') : ($vergeblich ? self::linkKnoepfe($l, 'links') : '')) . '</div></li>';
    }
}
