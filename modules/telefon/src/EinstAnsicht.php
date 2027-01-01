<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/** Seiten „Einstellungen“ und „Sprachablauf“ des Moduls Telefon mit ihren Bereichen (aus Ansicht.php herausgelöst; Rahmen und Formularbausteine erbt sie von dort). */
final class EinstAnsicht extends Ansicht {
    /** Whisper (optional nachgeladen): Anrufer sprechen Rezept-, Überweisungs-, Termin- und Rückrufwünsche auf; ohne Whisper geht es in die Warteschlange. */
    private static function whisper(string $csrf, callable $knopf): string {
        $o = '<p>' . (Anlage::whisperBereit() ? self::tag('ok', 'Whisper eingerichtet') . ' '
            . (Anlage::whisperLaeuft() ? self::tag('ok', 'Verarbeitung läuft') : self::tag('warn', 'Verarbeitung startet …')) : self::tag('opt', 'nicht eingerichtet')) . '</p>'
            . '<p class="muted">Mit Whisper können Anrufer Rezept, Überweisung, Termin oder Rückruf aufsprechen; das Modul wandelt die Aufnahme auf diesem Server in Text um '
            . '(nichts geht ins Internet) und zeigt sie unter „Anliegen“. Ohne Whisper (und ohne die Wahl „Ohne Whisper“ unten) landen diese Anrufer in der Warteschlange. Braucht einen schnellen Prozessor und '
            . 'mindestens 8 GB Arbeitsspeicher; Whisper wird nur bei Bedarf geladen.</p><div class="tf-knoepfe tf-links">';
        if (!Anlage::whisperBereit()) {
            $o .= '<form method="post" data-frage="Whisper jetzt aus dem Internet laden? Das sind mehrere GB und kann lange dauern."><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf)
                . '"><input type="hidden" name="aktion" value="whisper-einrichten"><label class="check"><input type="checkbox" name="genau" value="1"> Namen genauer erkennen (zusätzlich etwa 3 GB, langsamer)</label> '
                . '<button class="primary" type="submit">Whisper einrichten</button></form>';
        } else {
            $o .= $knopf('whisper-entfernen', 'Whisper entfernen', 'danger', 'Whisper und die Modelle löschen? Anrufer werden dann wieder direkt mit der Praxis verbunden.');
        }
        $o .= '</div>';
        // Ohne Whisper: Worker ohne Sprachmodell, Anliegen nur als Aufnahme (Wunsch des Nutzers 10.12.2026)
        $ohne = Anlage::ohneWhisper();
        $o .= '<h3>Ohne Whisper</h3><p>' . ($ohne ? self::tag('ok', 'an') . ' ' . (Anlage::whisperLaeuft() ? self::tag('ok', 'Annahme läuft') : self::tag('warn', 'startet …')) : self::tag('opt', 'aus')) . '</p>'
            . '<p class="muted">Anliegen werden auch ohne Whisper angenommen: Sie erscheinen mit den Tonaufnahmen, statt Text steht „(Aufnahme anhören)“. Kein Download, kaum Last. '
            . 'Text gibt es bei Bedarf über den Knopf „Mit KI in Text umwandeln“ am Anliegen (KI-Hilfe); Name und Geburtsdatum gehen dabei nie an einen KI-Dienst. '
            . ($ohne && Anlage::whisperBereit() ? 'Whisper bleibt eingerichtet, wird aber nicht benutzt.' : '') . '</p><div class="tf-knoepfe tf-links">'
            . $knopf('ohne-whisper', $ohne ? 'Ohne Whisper ausschalten' : 'Ohne Whisper einschalten', $ohne ? 'secondary' : 'primary', '', $ohne ? [] : ['an' => '1']);
        return $o . '</div>';
    }

    /** Knopf für einen Auftrag (Laden, Entfernen, Erzeugen) als kleines Formular, wahlweise mit Rückfrage. */
    private static function auftragKnopf(string $csrf): callable {
        return static fn(string $aktion, string $text, string $klasse = '', string $frage = '', array $extra = []) => '<form method="post"' . ($frage !== '' ? ' data-frage="' . tf_h($frage) . '"' : '')
            . '><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">'
            . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . tf_h($v) . '">', array_keys($extra), $extra))
            . '<button class="' . $klasse . '" type="submit">' . tf_h($text) . '</button></form>';
    }

    /** Stand des letzten Auftrags (Laden, Entfernen, Erzeugen) als Zeile. */
    private static function auftragStand(): string {
        $st = Anlage::auftragStatus();
        $namen = ['piper-einrichten' => 'Piper einrichten', 'piper-entfernen' => 'Piper entfernen', 'kokoro-einrichten' => 'Kokoro einrichten', 'kokoro-entfernen' => 'Kokoro entfernen',
            'erzeugen' => 'Ansagen erzeugen', 'whisper-einrichten' => 'Whisper einrichten', 'whisper-entfernen' => 'Whisper entfernen', '' => 'Auftrag'];
        $stand = match ($st['stand'] ?? '') {
            'laeuft', 'wartet' => self::tag('warn', 'läuft'), 'fertig' => self::tag('ok', 'fertig'), 'fehler' => self::tag('err', 'Fehler'), default => '',
        };
        return $stand === '' ? '' : '<p>' . tf_h($namen[$st['aktion'] ?? ''] ?? 'Auftrag') . ': ' . $stand . ' <span class="muted">' . tf_h((string)($st['meldung'] ?? '')) . '</span></p>';
    }

    /** Ansagen: Piper (optional nachgeladen) einrichten/entfernen, Ansagen erzeugen, Stand des letzten Auftrags. */
    private static function ansagen(string $csrf, string $tts): string {
        $knopf = self::auftragKnopf($csrf);
        $o = '<p>' . (Anlage::piperBereit() ? self::tag('ok', 'Piper eingerichtet') : self::tag('opt', 'Piper nicht geladen'))
            . ' ' . (Anlage::kokoroBereit() ? self::tag('ok', 'Kokoro eingerichtet') : '') . (Anlage::googleBereit() ? ' ' . self::tag('ok', 'Google-Schlüssel gespeichert') : '')
            . (Anlage::googleErsatz() ? ' ' . self::tag('warn', 'Google spricht, solange Piper nicht eingerichtet ist') : '')
            . ' <span class="muted">Erzeugte Ansagen: ' . Anlage::ansagenAnzahl() . '</span></p>'
            . '<p class="muted">Eigene Aufnahmen über das Telefon (Nummer 777 wählen) haben Vorrang vor erzeugten Ansagen. '
            . self::hilfe('Piper ist die Stimme auf diesem Server. Sie wird nur bei Bedarf geladen (Python-Pakete mit festen Versionen und die Stimme „Thorsten“, zusammen etwa 200 MB), damit das Modul klein bleibt.') . '</p><div class="tf-knoepfe tf-links">';
        if (!Anlage::piperBereit()) $o .= $knopf('piper-einrichten', 'Piper einrichten', Anlage::ttsBereit() || $tts === 'kokoro' ? 'secondary' : 'primary', 'Piper und die Stimme jetzt aus dem Internet laden (etwa 200 MB)?');
        else $o .= $knopf('piper-entfernen', 'Piper entfernen', 'danger', 'Piper und die Stimme löschen? Erzeugte Ansagen bleiben.');
        if ($tts === 'kokoro' || Anlage::kokoroBereit()) $o .= Anlage::kokoroBereit() ? $knopf('kokoro-entfernen', 'Kokoro entfernen', 'danger', 'Kokoro löschen? Erzeugte Ansagen bleiben.')
            : $knopf('kokoro-einrichten', 'Kokoro einrichten', Anlage::ttsBereit() ? 'secondary' : 'primary', 'Kokoro-Thorsten jetzt laden? Das sind mehrere GB (PyTorch, Modell) und dauert lange.');
        if (Anlage::ttsBereit()) $o .= $knopf('ansagen-erzeugen', 'Geänderte Ansagen erzeugen', 'primary') . $knopf('ansagen-erzeugen', 'Alle neu erzeugen', 'secondary', 'Alle Ansagen neu sprechen lassen – auch Urlaub, Vertretung, Feiertage und den einfachen Ablauf? Das dauert einige Minuten (bei Google viele Anfragen).', ['alle' => '1']);
        $o .= '</div>';
        return $o . self::auftragStand();
    }

    private const TAGE = ['montag' => 'Mo', 'dienstag' => 'Di', 'mittwoch' => 'Mi', 'donnerstag' => 'Do', 'freitag' => 'Fr', 'samstag' => 'Sa', 'sonntag' => 'So'];
    private const ZEIT_HILFE = [
        'oeffnungszeiten' => 'Wann die Praxis geöffnet ist. Danach richten sich Begrüßung und Ansage der Öffnungszeiten.',
        'telefonzeiten' => 'Wann Anrufer zur Praxis durchgestellt werden. Außerhalb nimmt das Sprachmenü nur Anliegen auf.',
        'apothekenzeiten' => 'Wann Apotheken und Pflegedienste die eigene Taste nutzen können.',
        'fachstellenzeiten' => 'Wann Krankenhäuser, Rettungsdienst, Notärzte und Kollegen das rote Telefon erreichen.',
    ];
    /** Abschnitte der Seite: Titel und die Gruppen bzw. Namen der Ansagen von Kienzlefon. */
    private const TEXTE = [
        'begruessung' => ['Begrüßung und Notfall', ['greeting_open', 'greeting_closed', 'emergency', 'urgent_help']],
        'menue' => ['Menü und Tasten', ['menu_open', 'menu_closed', 'opening_hours_choice', 'zeiten_und_menue']],
        'anliegen' => ['Aufnahme von Anliegen', ['datenerfassung', 'abschluss_und_fehler']],
        'warteschlange' => ['Warteschlange', ['warteschlange']],
        'verwaltung' => ['Ansagen-Telefon (777)', ['interne_verwaltung']],
        'weitere' => ['Weitere Texte', ['weitere_ansagen']],
    ];

    /** Knöpfe zum Webmenü des Telefons (angemeldet): eingetragene Adresse, sonst die gesehene; dazu die eigene Adresse des Telefons, wenn sie abweicht. */
    private static function webmenueLinks(array $zugang): string {
        $pw = (string)($zugang['admin']['passwort'] ?? '');
        if ($pw === '') return '';
        $o = '';
        foreach ([[(string)($zugang['webmenue'] ?? ''), 'eingetragene Adresse'], [(string)($zugang['ip'] ?? ''), 'Adresse der Anmeldung'], [(string)($zugang['eigene'] ?? ''), 'eigene Adresse des Telefons – nur von einem PC im selben Netz wie das Telefon']] as $i => [$adr, $was]) {
            if ($adr === '' || ($i === 1 && ($zugang['webmenue'] ?? '') !== '') || ($i === 2 && $adr === ($zugang['ip'] ?? ''))) continue;
            // Ohne Passwort in der Adresse: Browser lassen es weg und schicken erst einen abgelehnten Versuch; Snom sperrt nach wenigen
            // Fehlversuchen auch das richtige Passwort eine Weile (Meldung des Nutzers 20.12.2026).
            $o .= '<p><a class="button secondary" target="_blank" rel="noopener noreferrer" href="' . tf_h('http://' . $adr . '/') . '">Webmenü öffnen: ' . tf_h($adr) . '</a> <span class="muted">' . tf_h($was) . '</span></p>';
        }
        return $o !== '' ? '<p><button type="button" class="small secondary" data-copy="' . tf_h($pw) . '">Webmenü-Passwort kopieren</button></p>' . $o
            . '<p class="muted">Im Anmeldefenster Benutzer <code>admin</code> und das kopierte Passwort. Nach drei falschen Versuchen sperrt das Telefon die Anmeldung für einige Minuten, '
            . 'auch mit dem richtigen Passwort. Merkt sich der Browser ein altes Passwort, ein privates Fenster nehmen.</p>'
            : '<p class="muted">Adresse des Telefons unbekannt (nicht angemeldet).</p>';
    }

    private static function verborgen(string $csrf, string $stand): string {
        return '<input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="sprachmenue-texte"><input type="hidden" name="stand" value="' . tf_h($stand) . '">';
    }

    private static function ansageFeld(array $a, bool $anhoeren): string {
        $h = 'tf_h';
        $n = (string)$a['name'];
        $o = '<div class="tf-ansage"><label for="a-' . $h($n) . '">' . $h((string)$a['label']) . '</label>';
        if ($a['erzeugt']) {
            $o .= '<textarea id="a-' . $h($n) . '" rows="2" disabled>' . $h((string)$a['text']) . '</textarea><small class="muted">Wird aus den Menütasten erzeugt, weil die Tasten geändert sind.</small>';
        } else {
            $zeilen = max(1, min(6, (int)ceil(mb_strlen((string)$a['text']) / 90)));
            $o .= '<textarea id="a-' . $h($n) . '" name="ansage[' . $h($n) . ']" rows="' . $zeilen . '" maxlength="5000">' . $h((string)$a['text']) . '</textarea>';
            if ((string)$a['text'] !== (string)$a['standard']) $o .= '<small class="muted">Vorgabe: ' . $h((string)$a['standard']) . '</small>';
        }
        $o .= '<div class="tf-ansage-zeile">';
        if ($a['modus'] !== null) {
            $o .= '<label class="tf-inline">Spielen: <select name="modus[' . $h((string)$a['modus_name']) . ']">';
            foreach (Anlage::MODI as $k => $v) $o .= '<option value="' . $k . '"' . ($k === $a['modus'] ? ' selected' : '') . '>' . $h($v) . '</option>';
            $o .= '</select></label>';
        }
        $hoer = preg_replace('/^(opening_hours|phone_hours)_.*$/', '$1', $n);
        if ($anhoeren && Anlage::ansageDatei((string)$hoer) !== null) $o .= '<audio controls preload="none" src="' . $h(tf_basis()) . '/ansage/' . $h((string)$hoer) . '.wav"></audio>';
        return $o . '</div></div>';
    }

    /** Seite „Sprachmenü“: Zeiten, Ansagetexte und Menütasten als Ausklappzeilen. */
    /** Wartemusik: Klingelzeichen, Musik von Johannes Plachetka oder eigene Datei (Upload per fetch, assets/app.js). */
    private static function wartemusik(string $csrf, string $modus): string {
        $h = 'tf_h';
        $w = Anlage::wartemusik();
        $wahl = $modus === 'musik' && $w['bereit'] ? $w['quelle'] : 'klingelzeichen';
        $marke = match ($wahl) { 'plachetka' => self::tag('ok', 'Musik von Johannes Plachetka'), 'eigene' => self::tag('ok', 'eigene Musik'), default => self::tag('opt', 'Klingelzeichen') };
        $punkt = static fn(string $wert, string $text, bool $an = true) => $an ? '<label class="check"><input type="radio" name="wahl" value="' . $wert . '"' . ($wahl === $wert ? ' checked' : '') . '> ' . $text . '</label>' : '';
        $o = '<p class="muted">Was Anrufer in der Warteschlange hören. Am Telefon anhören: 8805 wählen (sobald Musik eingerichtet ist).</p>'
            . '<form method="post" class="tf-form">' . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="wartemusik">'
            . $punkt('klingelzeichen', 'Klingelzeichen')
            . $punkt('plachetka', 'Wartemelodie von Johannes Plachetka (41 Sekunden, frei nutzbar unter MIT-Lizenz)')
            . $punkt('eigene', 'Eigene Musik (hochgeladen' . ($w['dauer'] ? ', ' . $h(gmdate($w['dauer'] >= 3600 ? 'G:i:s' : 'i:s', $w['dauer'])) . ' min' : '') . ')', $w['quelle'] === 'eigene')
            . '<button class="primary" type="submit">Speichern</button></form>';
        if ($w['bereit']) $o .= '<p class="tf-ansage-zeile">Eingerichtet: <audio controls preload="none" src="' . $h(tf_basis()) . '/wartemusik.wav"></audio></p>';
        $o .= '<h3>Eigene Musik hochladen</h3><p class="muted">MP3, WAV, OGG, FLAC oder M4A, höchstens 7 MB und 30 Minuten. Die Lautstärke wird angeglichen. '
            . '<strong>Nur Musik verwenden, für die die Praxis die Rechte hat</strong> (z. B. GEMA-freie Musik); urheberrechtlich geschützte Musik in der Warteschleife ist meldepflichtig.</p>'
            . '<div class="tf-ansage-zeile"><input type="file" id="wm-datei" accept="audio/*,.mp3,.wav,.ogg,.flac,.m4a"><button type="button" class="secondary" id="wm-los" data-ziel="' . $h(tf_basis()) . '/wartemusik" data-csrf="' . $h($csrf)
            . '" data-max="' . Anlage::WARTEMUSIK_MAX . '">Hochladen und einschalten</button></div><p class="muted" id="wm-status" role="status"></p>';
        if ($w['bereit']) $o .= '<form method="post"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf)
            . '"><input type="hidden" name="aktion" value="wartemusik"><input type="hidden" name="wahl" value="entfernen"><button class="small danger" type="submit" data-loeschen="Wartemusik löschen?" title="Danach hören Anrufer das Klingelzeichen.">Wartemusik löschen</button></form>';
        return self::karte('wartemusik', 'Wartemusik', $marke, $o);
    }

    /** Öffnungszeiten kommen aus der Basis (Verbindung „zeiten“): Öffnungs- und Telefonzeiten nur anzeigen. */
    public static bool $zeitenZentral = false;

    /**
     * Direktdurchwahlen (Wunsch des Nutzers 21.12.2026): eine Rufnummer oder ganze Leitung klingelt rund um die Uhr an einem Telefon,
     * ohne Sprachmenü, Warteschlange und Öffnungszeiten. Gespeicherte Zeilen und eine leere zum Ergänzen.
     */
    /** Warum die letzte Anmeldung des Telefons abgelehnt wurde (Sicherheitsereignis der Anlage, letzte 24 Stunden). */
    /** Codecs einer Leitung in der Reihenfolge des Vorrangs (1. bis 3. Wahl); leer = Vorgabe des Anbieters. */
    private static function codecFelder(string $wahl, bool $fax, string $anbieter = ''): string {
        $h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
        $liste = array_values(array_filter(explode(',', $wahl)));
        $html = '<fieldset class="tf-codecs"><legend>Codecs (Reihenfolge des Vorrangs)</legend>';
        foreach ([1, 2, 3] as $i) {
            $opt = ['' => $i === 1 ? 'Vorgabe des Anbieters' : '–'] + Anlage::CODEC_NAMEN;
            $html .= '<label>' . $i . '. Wahl <select name="codec' . $i . '">';
            foreach ($opt as $w => $l) $html .= '<option value="' . $h($w) . '"' . (($liste[$i - 1] ?? '') === $w ? ' selected' : '') . '>' . $h($l) . '</option>';
            $html .= '</select></label>';
        }
        // voip2gsm: Vorgabe alaw/ulaw; G.722 geht, wenn es im Kundenbereich von voip2gsm eingestellt ist (Angabe des Nutzers 21.12.2026)
        if ($anbieter === 'voip2gsm') $html .= '<p class="muted tf-klein">voip2gsm: G.722 nur wählen, wenn im Kundenbereich von voip2gsm „HD nutzen, falls verfügbar“ eingeschaltet ist. Verschlüsselung (TLS/SRTP) bietet voip2gsm nicht an.</p>';
        return $html . '<p class="muted tf-klein">Vorgabe: alaw und ulaw. G.722 (HD) nur wählen, wenn der Anbieter es nachweislich kann und Gespräche damit hörbar sind; alaw oder ulaw muss als Rückfall dabei sein. '
            . ($fax ? '<strong>Über diese Leitung läuft Fax: sie bleibt fest bei alaw/ulaw.</strong>' : 'Läuft über die Leitung Fax, gilt dort immer alaw/ulaw.') . '</p></fieldset>';
    }

    private static function ablehnung(array $a, bool $laeuft): string {
        $h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
        if (!$laeuft) return '';
        if (($a['grund'] ?? '') === '') return '<dt>Anmeldung</dt><dd><span class="muted">In den letzten 24 Stunden ist keine Anmeldung dieses Telefons an der Anlage angekommen. '
            . 'Dann hält etwas sie unterwegs auf: Firewall des Servers (Port 5060, 5062 bzw. 5063 für das Netz des Telefons), VPN oder Router. '
            . 'Steht das Telefon hinter einem VPN-Router, unter „Port“ 5062 wählen.</span> <a href="/verwaltung/sicherheit?bereich=firewall">Firewall öffnen</a></dd>';
        $zeit = (new \DateTimeImmutable('@' . (int)($a['zeit'] ?? 0)))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i');
        $tipp = str_contains((string)$a['grund'], 'Netz') ? ' – die Adresse gehört nicht zu „Netz der Telefone“ bzw. „Anmelden erlaubt aus“. Für ein VPN dessen Netz dort ergänzen, z. B. 192.0.2.0/24, 198.51.100.0/24.'
            : (str_contains((string)$a['grund'], 'Passwort') ? ' – im Telefon das Passwort aus „Zugangsdaten“ eintragen oder das Telefon neu einrichten lassen.' : '');
        return '<dt>Abgelehnt</dt><dd>' . self::tag('err', (string)$a['grund']) . ' ' . $h($zeit) . ' von ' . $h($a['adresse'] ?? '') . '<span class="muted">' . $h($tipp) . '</span>'
            . (str_contains((string)$a['grund'], 'Netz') ? ' ' . self::einstLink('/einstellungen?b=netz', 'Netz ergänzen') : '') . '</dd>';
    }

    private static function durchwahlFeld(array $cfg, array $leitungen): string {
        $h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
        $telefone = ['' => 'Telefon wählen'];
        foreach ($cfg['nebenstellen'] as $n) $telefone[(string)$n['nummer']] = $n['nummer'] . ' – ' . ($n['name'] ?? '');
        $zeilen = (array)($cfg['durchwahlen'] ?? []);
        if (count($zeilen) < Anlage::DURCHWAHL_MAX) $zeilen[] = ['leitung' => '', 'nummer' => '', 'ziel' => ''];
        $wahl = static function (string $name, array $werte, string $ist) use ($h): string {
            $o = '<select name="' . $name . '[]">';
            foreach ($werte as $w => $t) $o .= '<option value="' . $h($w) . '"' . ((string)$w === $ist ? ' selected' : '') . '>' . $h($t) . '</option>';
            return $o . '</select>';
        };
        $o = '<fieldset class="tf-durchwahl"><legend>Direktdurchwahl (rund um die Uhr)</legend>'
            . '<p class="muted">Anrufe auf diese Rufnummer klingeln immer direkt am gewählten Telefon. '
            . self::hilfe('Ohne Sprachmenü, Warteschlange und Öffnungszeiten, auch nachts und am Wochenende. Ohne Rufnummer gehört die ganze Leitung der Durchwahl (z. B. eine eigene Leitung nur dafür). Zum Entfernen die Leitung auf „keine“ stellen.') . '</p>';
        foreach ($zeilen as $d) {
            $o .= '<div class="tf-dw-zeile">' . '<label><span>Leitung</span>' . $wahl('dw_leitung', $leitungen, (string)($d['leitung'] ?? '')) . '</label>'
                . '<label><span>Rufnummer (leer = ganze Leitung)</span><input name="dw_nummer[]" value="' . $h($d['nummer'] ?? '') . '" placeholder="z. B. 4930123458" inputmode="tel"></label>'
                . '<label><span>Klingelt an</span>' . $wahl('dw_ziel', $telefone, (string)($d['ziel'] ?? '')) . '</label></div>';
        }
        return $o . '</fieldset>';
    }

    /** Recht der Basis „zeiten“ (Praxis → Öffnungszeiten)? */
    private static function darfZeiten(): bool { $m = tf_modul()->menue(); return $m['admin'] || in_array('zeiten', $m['basis'], true); }

    public static function sprachmenue(array $d, string $csrf, ?string $meldung, ?string $fehler, string $wartemusik = 'klingelzeichen'): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile('/sprachmenue') . self::meldungen($meldung, $fehler) . self::einstAuf('/sprachmenue', self::$bereich);
        $eigene = in_array(self::$bereich, ['zeiten', 'ws-ansagen', 'ws-musik'], true) ? self::$bereich : '';   // eigene Seiten ohne die Kette des Ablaufs
        self::$alsZeile = $eigene === 'zeiten';
        if (!($d['bereit'] ?? false)) {
            return $o . '<section class="card"><p>Das Sprachmenü ist noch nicht eingeschaltet.' . (self::$admin ? ' ' . self::einstLink('/einstellungen?b=sprachmenue', 'Jetzt einschalten') : ' Bitte den Admin fragen.') . '</p></section>' . self::einstZu() . '</div>';
        }
        $st = Anlage::auftragStatus();
        $tts = Anlage::ttsBereit();
        if ($eigene === '') $o .= '<p class="muted">So läuft ein Anruf ab. Ein Klick auf einen Baustein zeigt seine Zeiten, Texte oder Tasten.' . self::hilfe('Änderungen gelten sofort; geänderte Texte werden danach mit der Stimme neu gesprochen. Platzhalter im Text: {praxisname}.') . '</p>';
        if (!$tts) $o .= '<p>' . self::tag('warn', 'keine Stimme') . ' Geänderte Texte werden erst gesprochen, wenn eine Stimme eingerichtet ist. ' . self::einstLink('/einstellungen?b=sprachmenue', 'Stimme einrichten') . '</p>';
        if (in_array($st['stand'] ?? '', ['laeuft', 'wartet'], true)) $o .= '<p>' . self::tag('warn', 'Ansagen werden erzeugt') . ' <span class="muted">' . $h((string)($st['meldung'] ?? '')) . '</span></p>';
        elseif (($st['stand'] ?? '') === 'fehler') $o .= '<p>' . self::tag('err', 'Fehler beim Erzeugen') . ' <span class="muted">' . $h((string)($st['meldung'] ?? '')) . '</span></p>';
        $stand = (string)$d['stand'];
        if (self::$zeitenZentral && $eigene !== 'ws-ansagen' && $eigene !== 'ws-musik') {
            $zs = Anlage::zeitenStand();
            $o .= '<p class="muted">Öffnungs- und Telefonzeiten, Urlaube, Feiertage und Vertretungen kommen aus den Öffnungszeiten der Praxis. '
                . 'Für jede Schließung entsteht dort automatisch eine Ansage' . ($zs ? ' (zurzeit ' . (int)($zs['ansagen'] ?? 0) . ')' : '') . '. '
                . (self::darfZeiten() ? tf_modul()->ziel('zeiten-woche', '', 'Zeiten ändern') . ' · ' . tf_modul()->ziel('zeiten', '', 'Urlaube und Schließungen') : 'Bitte den Admin fragen.') . '</p>';
        }
        // Bereiche (rechts) und ihr Kurztext für den Baustein (links): Kennung → HTML bzw. Text.
        $teile = $kurz = $titelVon = [];
        foreach ($d['zeiten'] as $s => $z) {
            $zentral = self::$zeitenZentral && in_array($s, ['oeffnungszeiten', 'telefonzeiten'], true);
            $tage = array_keys(array_filter($z['tage'], fn($v) => trim((string)$v) !== ''));
            $pflicht = in_array($s, ['oeffnungszeiten', 'telefonzeiten'], true);
            $marke = $tage ? self::tag('ok', implode(', ', array_map(fn($t) => self::TAGE[$t] ?? $t, $tage))) : ($pflicht ? self::tag('warn', 'keine Zeiten') : self::tag('opt', 'aus'));
            $kurz['z-' . $s] = $tage ? implode(', ', array_map(fn($t) => self::TAGE[$t] ?? $t, $tage)) : ($pflicht ? 'keine Zeiten eingetragen' : 'aus');
            $titelVon['z-' . $s] = (string)$z['titel'];
            $f = '<p class="muted">' . $h(self::ZEIT_HILFE[$s] ?? '') . ' Mehrere Zeiträume mit Komma trennen, z. B. 08:00-12:00, 14:00-18:00; leer = geschlossen.</p><div class="tf-zeiten">';
            foreach ($z['tage'] as $tag => $v) {
                $f .= '<label for="z-' . $h($s . '-' . $tag) . '">' . $h(ucfirst((string)$tag)) . '</label><input id="z-' . $h($s . '-' . $tag) . '" name="zeit[' . $h($s) . '][' . $h((string)$tag) . ']" value="' . $h((string)$v)
                    . '" maxlength="200" placeholder="geschlossen" pattern="[0-9:\-, ;]*" inputmode="numeric"' . ($zentral ? ' disabled' : '') . '>';
            }
            $f .= '</div>';
            if ($s !== 'oeffnungszeiten' && !$zentral) {
                $f .= '<p><button type="button" class="small secondary" data-zeiten-von="oeffnungszeiten" data-zeiten-werte="' . $h((string)json_encode($d['zeiten']['oeffnungszeiten']['tage'] ?? [], JSON_UNESCAPED_UNICODE))
                    . '" title="Kopiert die Zeiten aus „Öffnungszeiten“ der Praxis in dieses Schema (alle sieben Tage). Es wird noch nichts gespeichert: danach unten auf „Speichern“ drücken, vorher kann man einzelne Tage noch ändern.">Zeiten der Praxis übernehmen</button> <span class="muted" data-zeiten-status></span></p>';
            }
            $teile['z-' . $s] = $zentral
                ? self::karte('z-' . $s, (string)$z['titel'], $marke, '<p class="muted">Kommt aus den Öffnungszeiten der Praxis. ' . (self::darfZeiten() ? tf_modul()->ziel('zeiten-woche', '', 'Dort ändern') : '') . '</p>' . $f)
                : self::karte('z-' . $s, (string)$z['titel'], $marke, '<form method="post" class="tf-form tf-breit">' . self::verborgen($csrf, $stand) . $f . '<button class="primary" type="submit">Speichern</button></form>');
        }
        $gruppen = [];
        foreach ($d['ansagen'] as $a) $gruppen[$a['gruppe']][] = $a;
        $nachName = array_column($d['ansagen'], null, 'name');
        $vergeben = [];
        foreach (self::TEXTE as $id => [$titel, $namen]) {
            $liste = [];
            foreach ($namen as $t) {
                foreach (isset($nachName[$t]) ? [$nachName[$t]] : ($gruppen[$t] ?? []) as $a) {
                    if (isset($vergeben[$a['name']]) || $a['name'] === 'specialist_agent') continue;      // spielt diese Anlage nicht (fachstellen_ansage aus)
                    $vergeben[$a['name']] = true;
                    $liste[] = $a;
                }
            }
            if (!$liste && $id !== 'menue') continue;
            $f = '';
            if ($id === 'menue') {
                $f .= '<p class="muted">Tasten der Auswahlmenüs. Leer = Auswahl aus. Ändert man Tasten, werden die Menütexte daraus erzeugt.</p><div class="tf-tasten">';
                foreach ($d['tasten'] as $m) {
                    $f .= '<fieldset><legend>' . $h((string)$m['titel']) . '</legend>';
                    foreach ($m['tasten'] as $t) {
                        $f .= '<label>' . $h((string)$t['label']) . '<input name="taste[' . $h((string)$t['id']) . ']" value="' . $h((string)$t['taste']) . '" maxlength="1" pattern="[0-9*#]?" class="tf-taste" title="Vorgabe: '
                            . $h((string)$t['standard'] ?: 'keine') . '"></label>';
                    }
                    $f .= '</fieldset>';
                }
                $f .= '</div>';
            }
            $zahlen = array_filter($liste, fn($a) => str_starts_with((string)$a['name'], 'queue_digit_'));
            $haupt = array_filter($liste, fn($a) => !str_starts_with((string)$a['name'], 'queue_digit_'));
            foreach ($haupt as $a) $f .= self::ansageFeld($a, true);
            if ($zahlen) {
                $f .= '<details class="how"><summary>Zahlwörter für die Warteposition (' . count($zahlen) . ')</summary><div class="tf-zahlen">';
                foreach ($zahlen as $a) $f .= '<label>' . $h((string)$a['label']) . '<input name="ansage[' . $h((string)$a['name']) . ']" value="' . $h((string)$a['text']) . '" maxlength="200"></label>';
                $f .= '</div></details>';
            }
            $marke = self::tag('ok', count($liste) . ' ' . (count($liste) === 1 ? 'Text' : 'Texte'));
            $kurz['t-' . $id] = count($liste) . ' ' . (count($liste) === 1 ? 'Text' : 'Texte');
            $titelVon['t-' . $id] = $titel;
            $teile['t-' . $id] = self::karte('t-' . $id, $titel, $marke, '<form method="post" class="tf-form tf-breit">' . self::verborgen($csrf, $stand) . $f . '<button class="primary" type="submit">Speichern</button></form>');
        }
        $teile['wartemusik'] = self::wartemusik($csrf, $wartemusik);
        $w = Anlage::wartemusik();
        $kurz['wartemusik'] = $wartemusik === 'musik' && $w['bereit'] ? ($w['quelle'] === 'eigene' ? 'eigene Musik' : 'Musik von Johannes Plachetka') : 'Klingelzeichen';
        $e = Einfach::einstellungen(self::$cfg);
        foreach (self::einfachTeile($e, $csrf, $wartemusik === 'musik' && $w['bereit']) as $id => [$titel, $knapp, $html]) { $teile[$id] = $html; $kurz[$id] = $knapp; $titelVon[$id] = $titel; }
        if ($eigene === 'zeiten') {
            // Zeiten und Ansagen: eine Zeile je Zeitplan und die Ansage bei geschlossener Praxis; ein Klick klappt den Eintrag auf
            self::$alsZeile = false;
            $zeilen = '';
            foreach ($teile as $id => $html) if (str_starts_with((string)$id, 'z-') || $id === 'e-zu') $zeilen .= $html;
            return $o . '<section class="card tf-bereich"><h2>Zeiten und Ansagen</h2>' . $zeilen . (self::darfZeiten() ? '<p><a class="button secondary mit-icon" href="/verwaltung/zeiten">' . self::sym('kalender') . 'Urlaub und Vertretung eintragen</a></p>' : '') . '</section>' . self::einstZu() . '</div>';
        }
        if ($eigene !== '') return $o . $teile[$eigene === 'ws-musik' ? 'wartemusik' : 't-warteschlange'] . self::einstZu() . '</div>';
        $gewaehlt = isset($teile[self::$bereich]);   // am Handy: erst der Ablauf, nach einem Klick nur das Formular
        $b = isset($teile[self::$bereich]) ? self::$bereich : ($e['an'] ? 'e-menue' : (string)array_key_first($teile));
        $kette = $e['an'] ? self::ablaufEinfach($e, $teile, $kurz, $titelVon, $nachName, $b) : self::ablauf($d, $teile, $kurz, $titelVon, $nachName, $b);
        return $o . '<div class="tf-ablauf-seite' . ($gewaehlt ? ' offen' : '') . '">' . $kette . '<div id="tf-bereich"><a class="tf-zurueck" href="' . $h(tf_basis()) . '/sprachmenue">' . self::sym('zurueck') . 'Zum Ablauf</a>' . $teile[$b] . '</div></div>' . self::einstZu() . '</div>';
    }

    /**
     * Einstellungen → KI-Zusammenfassung (Wunsch des Nutzers 10.12.2026; keine Entwürfe gezeigt). Die Anbieter stehen in der Basis
     * (Einrichtung → Verbindungen → KI-Anbieter); hier wählt man je Aufgabe einen davon. Bei einem externen Dienst steht die Warnung
     * über dem Formular; ohne Haken lehnt Ki::speichern ab.
     */
    private static function kiKarte(string $csrf): string {
        $h = 'tf_h';
        $e = Ki::laden();
        $k = tf_modul();
        $z = Ki::zustand($k);
        $liste = $k->kiAnbieter();
        $an = $z['zusammen'] || $z['umwandeln'];
        $externGewaehlt = (bool)array_filter($z['anbieter'], fn($a) => is_array($a) && $a['extern'])
            || (bool)array_filter(array_keys(Ki::AUFGABEN), fn($a) => (Ki::ersatz($k, $a, $e) ?: [])['extern'] ?? false);
        $marke = $z['grund'] !== '' ? self::tag('warn', 'nicht bereit') : (!$an ? self::tag('opt', 'aus') : ($externGewaehlt ? self::tag('warn', 'externer Dienst') : self::tag('ok', 'im Praxisnetz')));
        $o = '<p class="muted">Am Anliegen erscheinen die Knöpfe „Mit KI zusammenfassen“ und „Mit KI in Text umwandeln“. Dorthin geht nur das Anliegen selbst (Aufnahme bzw. Text von Medikamenten, Fachrichtung, Grund, Anliegen) – '
            . 'nie Name, Geburtsdatum, Rückruf- oder Anrufernummer. Das Ergebnis steht verschlüsselt als Kommentar am Anliegen.</p>'
            . ($z['grund'] !== '' ? '<p class="error">' . self::mitWeg($z['grund']) . '</p>' : '')
            . implode('', array_map(fn($t) => '<p class="notice warn">' . $h($t) . '</p>', $z['ersatz_fehlt']));
        if (!$liste) return self::karte('ki', 'KI-Hilfe', self::tag('opt', 'aus'), '<p>Die KI kann Anliegen zusammenfassen, Aufnahmen in Text umwandeln und Antworten vorschlagen. Dafür fehlt noch ein KI-Anbieter.</p>'
            . '<p><a class="button primary" href="/verwaltung/verbindungen?v=ki">KI-Anbieter eintragen</a></p>');
        $o .= '<p class="muted">' . ('Anbieter und Schlüssel: <a href="/verwaltung/verbindungen?v=ki">KI-Anbieter öffnen</a>.' . self::hilfe('Dort steht auch, welches Modul zuerst bedient wird, wenn mehrere gleichzeitig etwas von der KI wollen.')) . '</p>';
        $wahl = ['' => 'Aus'];
        $extern = false;
        foreach ($liste as $a) {
            $extern = $extern || $a['extern'];
            $wahl[$a['id']] = $a['name'] . ($a['extern'] ? ' (extern)' : ' (im Praxisnetz)') . ($a['bereit'] ? '' : ' – in der Basis noch nicht bestätigt');
        }
        $zu = $e['zugestimmt'];
        if ($extern) {
            $warnung = '<div class="notice warn tf-ki-warnung" role="alert"><strong>Datenschutz: externer KI-Dienst</strong><p>' . $h(Ki::WARNUNG) . '</p></div>';
            $o .= is_array($zu) ? '<p>' . self::tag('warn', 'externer Dienst') . ' <span class="muted">Zugestimmt von ' . $h((string)($zu['name'] ?? '')) . ' am '
                . $h(date('d.m.Y, H:i', (int)($zu['zeit'] ?? 0))) . ' Uhr für ' . $h(implode(', ', array_map('strval', (array)($zu['namen'] ?? [])))) . '.</span></p>'
                . '<details class="how"><summary>Hinweise noch einmal lesen</summary>' . $warnung . '</details>'
                : '<details class="how" data-ki-warnung' . ($externGewaehlt ? ' open' : '') . '><summary>Vor der Wahl eines externen Dienstes lesen</summary>' . $warnung . '</details>';
        }
        $f = self::auswahl('zusammen', 'Anliegen zusammenfassen mit', $wahl, $e['zusammen'])
            . self::feld('modell_text', 'Anderes Modell für die Zusammenfassung (freiwillig)', $e['modell_text'], self::kiLeer('kurz', 'Leer = das Modell, das beim Anbieter in der Basis eingetragen ist.'), 'text', ' maxlength="80" list="tf-ki-text"')
            . self::auswahl('umwandeln', 'Aufnahmen in Text umwandeln mit', $wahl, $e['umwandeln'])
            . self::feld('modell_ton', 'Anderes Modell für die Umwandlung (freiwillig)', $e['modell_ton'], self::kiLeer('ton', 'Leer = das Modell für Aufnahmen, das beim Anbieter in der Basis eingetragen ist.'), 'text', ' maxlength="80" list="tf-ki-ton"')
            . self::kiListen('tf-ki')
            . self::auswahl('antwort', 'Antworten vorschlagen mit (Anliegen „Sonstiges“ und E-Mails)', $wahl, $e['antwort'])
            . '<p class="muted">Ist hier ein Anbieter gewählt, bereitet Praxisherz zu jedem neuen Anliegen „Sonstiges“ bis zu drei kurze Antworten vor. Sie stehen als Vorschläge über dem SMS-Feld; geschickt wird nichts von selbst. An die KI geht nur der Text des Anliegens, nie Name, Geburtsdatum oder Nummern.</p>'
            . self::haken('namen', 'Name des Anrufers (Vor- und Nachname) mit in Text umwandeln', $e['namen'], 'Die Aufnahme des Namens geht dann ebenfalls an den Anbieter für „Aufnahmen in Text umwandeln“. '
                . 'So steht der Name auch ohne Whisper in der Liste, und der Patient lässt sich im Verzeichnis zuordnen. Der Name geht dann auch an die Zusammenfassung. Vorgabe: aus.')
            . self::auswahl('ton', 'Was die Zusammenfassung bekommt', Ki::TON, $e['ton'])
            . self::auswahl('automatisch', 'Automatisch an die KI senden', Ki::AUTOMATISCH, $e['automatisch'])
            . '<p class="muted">Automatisch: Neue Anliegen ab dem Einschalten gehen innerhalb etwa einer Minute an die KI, ohne Knopfdruck; das Ergebnis steht wie sonst als Kommentar am Anliegen. '
            . 'Klappt es nicht, wird es bis zu ' . Ki::AUTO_VERSUCHE . '-mal versucht; danach bleibt der Knopf am Anliegen. Ist der KI-Rechner aus, warten die Anliegen und werden nachgeholt, sobald er wieder an ist.</p>'
            . '<label for="tf-ki-prompt">Anweisung an die KI (Prompt)<textarea id="tf-ki-prompt" name="prompt" rows="6" maxlength="' . Ki::MAX_PROMPT . '">' . $h(Ki::prompt($e)) . '</textarea>'
            . '<small class="muted">Leer = Vorgabe. Die KI bekommt danach die Art aus dem Telefonmenü und die Angaben zum Anliegen.</small></label>'
            . ($extern ? self::haken('datenschutz', 'Ich habe die Hinweise gelesen und stimme für die Praxis zu (nötig, wenn ein externer Anbieter neu gewählt ist).', false) : '') . self::ersatzHaken(Ki::ersatzExterne($k, $e), $e['ersatz_ja']);
        return self::karte('ki', 'KI-Hilfe', $marke, $o . self::formular($csrf, 'ki-speichern', $f, 'Speichern', 'tf-form tf-breit'));
    }

    /** Ein Haken je externem Ersatzanbieter; er zeigt den gespeicherten Stand, Abwählen nimmt die Zustimmung zurück. */
    private static function ersatzHaken(array $ersatz, array $stand): string {
        return implode('', array_map(fn($x) => '<label class="check"><input type="checkbox" name="ersatz_ja[]" value="' . tf_h($x['id']) . '"' . ($x['an'] ? ' checked' : '') . '> ' . tf_h($x['text']) . '</label>',
            \PraxisherzModul::kiErsatzHaken($ersatz, $stand)));
    }

    /** Hinweis unter einem Modellfeld (mit der Empfehlung bei IONOS, wenn die Basis sie kennt). */
    private static function kiLeer(string $aufgabe, string $sonst): string {
        return method_exists(\PraxisherzModul::class, 'kiLeerText') ? \PraxisherzModul::kiLeerText($aufgabe) : $sonst;
    }

    /** Vorschlagslisten der Basis für die Modellfelder ($id-text, $id-ton). */
    private static function kiListen(string $id): string {
        return method_exists(\PraxisherzModul::class, 'kiVorschlagsliste')
            ? \PraxisherzModul::kiVorschlagsliste($id . '-text', 'text') . \PraxisherzModul::kiVorschlagsliste($id . '-ton', 'ton') : '';
    }

    /** Live-Gespräch mit der KI (Wunsch des Nutzers 12.12.2026; keine Entwürfe gezeigt): Anbieter für Antworten und Verstehen, wann, Texte, Hinweise. */
    private static function liveKarte(string $csrf): string {
        $h = 'tf_h';
        $e = Live::laden();
        $k = tf_modul();
        $liste = $k->kiAnbieter();
        $grund = Live::grund($k, self::$cfg);
        if (!$liste) return self::karte('live', 'Gespräch mit der KI am Telefon', self::tag('opt', 'aus'), '<p>Die KI kann Anliegen am Telefon im Gespräch aufnehmen. Dafür fehlt noch ein KI-Anbieter.</p>'
            . '<p><a class="button primary" href="/verwaltung/verbindungen?v=ki">KI-Anbieter eintragen</a></p>');
        $externe = $e['an'] ? Live::externe($e, $k) + array_intersect_key(Live::ersatzExterne($e, $k), $e['ersatz_ja']) : [];
        $marke = !$e['an'] ? self::tag('opt', 'aus') : ($grund !== '' ? self::tag('warn', 'nicht bereit') : ($externe ? self::tag('warn', 'externer Dienst') : self::tag('ok', 'im Praxisnetz')));
        $o = '<p class="muted">Nach der Begrüßung meldet sich die KI, nimmt das Anliegen im Gespräch auf und fragt nach, was dem Team fehlt (z. B. Stärke und Packungsgröße eines Medikaments). '
            . 'Danach fragt die Anlage wie bisher mit festen Ansagen nach Name und Geburtsdatum – diese Aufnahmen gehen nie an die KI. Am Ende steht ein Anliegen mit Zusammenfassung, Wortlaut und Aufnahme. '
            . 'Die KI gibt keine medizinische Auskunft und verspricht nichts; bei Anzeichen eines Notfalls verweist sie auf die 112. Mit jeder Taste kommen Anrufende ins Tastenmenü.</p>'
            . '<p class="muted"><strong>Ist kein Platz frei oder antwortet die KI nicht, läuft der Anruf ohne Wartezeit weiter wie bisher</strong> (Tastenmenü). '
            . 'Gleichzeitig führt die KI so viele Gespräche, wie der gewählte Anbieter gleichzeitige Anfragen bekommt – das stellen Sie beim '
            . '<a href="/verwaltung/verbindungen?v=ki">KI-Anbieter</a> ein'
            . ($e['an'] && $e['anbieter'] !== '' && $e['anbieter_ton'] !== '' ? ' (zurzeit ' . Live::plaetze($e, $k) . ')' : '') . '. Das Gespräch braucht den einfachen Ablauf des Sprachmenüs.</p>'
            . ($e['an'] && $grund !== '' ? '<p class="error">' . self::mitWeg($grund) . '</p>' : '')
            . ($e['an'] ? implode('', array_map(fn($t) => '<p class="notice warn">' . $h($t) . '</p>', Live::ersatzFehlt($e, $k))) : '');
        $wahl = ['' => 'Bitte wählen'];
        $wahlTon = ['' => 'Bitte wählen'];
        foreach ($liste as $a) {
            $name = $a['name'] . ($a['extern'] ? ' (extern)' : ' (im Praxisnetz)') . ($a['bereit'] ? '' : ' – in der Basis noch nicht bestätigt');
            $wahl[$a['id']] = $name . ', ' . $a['plaetze'] . ($a['plaetze'] === 1 ? ' Anfrage' : ' Anfragen') . ' gleichzeitig';
            $wahlTon[$a['id']] = $name . ($a['modell_ton'] === '' ? ' – ohne Modell für Aufnahmen' : '');
        }
        $zu = $e['zugestimmt'];
        $warnung = '<div class="notice warn tf-ki-warnung" role="alert"><strong>Datenschutz: externer Dienst im Gespräch</strong><p>' . $h(Live::WARNUNG) . '</p></div>';
        $o .= is_array($zu) && $externe ? '<p>' . self::tag('warn', 'externer Dienst') . ' <span class="muted">Zugestimmt von ' . $h((string)($zu['name'] ?? '')) . ' am '
            . $h(date('d.m.Y, H:i', (int)($zu['zeit'] ?? 0))) . ' Uhr für ' . $h(implode(', ', array_map('strval', (array)($zu['namen'] ?? [])))) . '.</span></p>'
            . '<details class="how"><summary>Hinweise noch einmal lesen</summary>' . $warnung . '</details>'
            : '<details class="how"><summary>Vor der Wahl eines externen Dienstes lesen</summary>' . $warnung . '</details>';
        $texte = '';
        foreach (Live::TEXTE as $n => [$titel, $vorgabe]) {
            $texte .= '<div class="tf-ansage"><label for="lv-' . $n . '">' . $h($titel) . '</label><textarea id="lv-' . $n . '" name="text[' . $n . ']" rows="2" maxlength="' . Live::MAX_TEXT
                . '" placeholder="' . $h($vorgabe) . '">' . $h(Live::text($e, $n)) . '</textarea></div>';
        }
        $f = self::haken('an', 'Die KI nimmt Anliegen im Gespräch auf', $e['an'])
            . self::auswahl('anbieter', 'Antworten der KI von', $wahl, $e['anbieter'])
            . self::feld('modell', 'Anderes Modell für die Antworten (freiwillig)', $e['modell'], self::kiLeer('gespraech', 'Leer = das Modell für Texte, das beim Anbieter in der Basis eingetragen ist.'), 'text', ' maxlength="80" list="tf-live-text"')
            . self::auswahl('anbieter_ton', 'Verstehen (Sprache in Text) mit', $wahlTon, $e['anbieter_ton'])
            . self::feld('modell_ton', 'Anderes Modell für das Verstehen (freiwillig)', $e['modell_ton'], self::kiLeer('ton', 'Leer = das Modell für Aufnahmen des Anbieters.') . ' Der Anbieter muss Aufnahmen in Text umwandeln können.', 'text', ' maxlength="80" list="tf-live-ton"')
            . self::kiListen('tf-live')
            . self::auswahl('wann', 'Wann die KI Gespräche führt', Live::WANN, $e['wann'])
            . self::feld('runden', 'Höchstens so viele Wortwechsel je Gespräch', (string)$e['runden'], 'Danach schließt die KI ab und die Anlage fragt nach dem Namen.', 'number', ' min="' . Live::RUNDEN[0] . '" max="' . Live::RUNDEN[1] . '" required')
            . '<label for="tf-live-anweisung">Hinweise der Praxis für die KI (freiwillig)<textarea id="tf-live-anweisung" name="anweisung" rows="4" maxlength="' . Live::MAX_ANWEISUNG . '" '
            . 'placeholder="z. B. Rezepte liegen nach zwei Werktagen bereit. Für Impfungen bitte nach dem Impfstoff fragen.">' . $h($e['anweisung']) . '</textarea>'
            . '<small class="muted">Die festen Regeln (keine medizinische Auskunft, nie nach Namen fragen, Notfall) gelten immer und stehen nicht hier.</small></label>'
            . '<details class="how"><summary>Feste Ansagen des Gesprächs</summary>' . $texte . '</details>'
            . self::haken('datenschutz', 'Ich habe die Hinweise gelesen und stimme für die Praxis zu (nötig, wenn ein externer Dienst neu beteiligt ist).', false)
            . self::ersatzHaken(Live::ersatzExterne($e, $k), $e['ersatz_ja']);
        return self::karte('live', 'Gespräch mit der KI am Telefon', $marke, $o . self::formular($csrf, 'live-speichern', $f, 'Speichern', 'tf-form tf-breit'));
    }

    /** Kopf eines Formulars des einfachen Ablaufs. */
    private static function einfachForm(string $csrf, string $innen): string {
        return '<form method="post" class="tf-form tf-breit"><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="einfach-speichern">'
            . $innen . '<button class="primary" type="submit">Speichern</button></form>';
    }

    /** Textfelder: Es steht immer der Text da, der gesprochen wird; die unveränderte Vorgabe speichert Einfach::speichern als leer. */
    private static function einfachTexte(array $e, array $namen): string {
        $h = 'tf_h';
        $o = '';
        foreach ($namen as $n) {
            [$titel, $vorgabe] = Einfach::TEXTE[$n];
            $wert = trim((string)($e['texte'][$n] ?? ''));
            $o .= '<div class="tf-ansage"><label for="e-' . $h($n) . '">' . $h($titel) . '</label><textarea id="e-' . $h($n) . '" name="text[' . $h($n) . ']" rows="2" maxlength="' . Einfach::MAX_TEXT
                . '" placeholder="' . $h($vorgabe) . '">' . $h($wert !== '' ? $wert : $vorgabe) . '</textarea>' . ($wert !== '' ? '<small class="muted">Leer = Vorgabe: „' . $h($vorgabe) . '“</small>' : '') . '</div>';
        }
        return $o;
    }

    /**
     * Bausteine des einfachen Ablaufs (Wunsch des Nutzers 10.12.2026; keine Entwürfe gezeigt): Kennung → [Titel, Kurztext, Bereich].
     * „e-ablauf“ (einfach oder ausführlich) gibt es immer, damit man zurückschalten kann.
     */
    private static function einfachTeile(array $e, string $csrf, bool $musik = false): array {
        $h = 'tf_h';
        $out = [];
        $bereit = Einfach::bereit($e);
        $hinweis = $e['an'] && !$bereit ? '<p>' . self::tag('warn', 'Ansagen fehlen noch') . ' <span class="muted">Bis sie erzeugt sind, spielt das Telefon das ausführliche Menü. '
            . (Anlage::ttsBereit() ? 'Sie entstehen nach dem Speichern von selbst.' : 'Dafür fehlt noch eine Stimme.') . '</span>' . (Anlage::ttsBereit() ? '' : ' ' . self::einstLink('/einstellungen?b=sprachmenue', 'Stimme einrichten')) . '</p>' : '';
        $wahl = '';
        foreach (['einfach' => 'Einfach: 1 Rezept/Überweisung, 2 Termin, 3 Praxis, 9 Fachpersonal', 'ausfuehrlich' => 'Ausführlich: bisheriges Menü mit Untermenüs'] as $w => $l) {
            $wahl .= '<label class="tf-wahl"><input type="radio" name="ablauf" value="' . $w . '"' . (($w === 'einfach') === $e['an'] ? ' checked' : '') . '> ' . $h($l) . '</label>';
        }
        $out['e-ablauf'] = ['Art des Ablaufs', $e['an'] ? 'einfach' : 'ausführlich', self::karte('e-ablauf', 'Art des Ablaufs', self::tag('ok', $e['an'] ? 'einfach' : 'ausführlich'),
            $hinweis . self::einfachForm($csrf, '<p class="muted">Der einfache Ablauf fragt nur das Nötigste ab: den Namen, das Geburtsdatum und das Anliegen als Aufnahme. Steht die Nummer im Verzeichnis, entfällt die Frage nach dem Geburtsdatum meistens; '
                . 'manchmal kommt sie trotzdem, und bei fremden Nummern fehlt sie manchmal. So verrät das Telefon nicht sicher, wer Patient ist. Rezept und Termin gehen auch bei geschlossener Praxis.</p>' . $wahl))];
        if (!$e['an']) return $out;
        // Tasten
        $f = '<p class="muted">Leer = Funktion aus. Jede Ziffer nur einmal.</p><div class="tf-tasten"><fieldset><legend>Tasten</legend>';
        foreach (Einfach::FUNKTIONEN as $fn => $l) {
            $f .= '<label>' . $h($l) . '<input name="taste[' . $fn . ']" value="' . $h($e['tasten'][$fn]) . '" maxlength="1" pattern="[0-9]?" class="tf-taste" title="Vorgabe: ' . Einfach::TASTEN[$fn] . '"></label>';
        }
        $f .= '</fieldset></div><p class="muted">{taste} im Text wird durch die Taste ersetzt.</p>';
        $belegt = array_filter($e['tasten'], fn($t) => $t !== '');
        $out['e-menue'] = ['Auswahl mit Tasten', implode(' · ', array_map(fn($fn) => $e['tasten'][$fn] . ' ' . ['rezept' => 'Rezept/Überweisung', 'termin' => 'Termin', 'praxis' => 'Praxis', 'fach' => 'Fachpersonal'][$fn], array_keys($belegt))),
            self::karte('e-menue', 'Auswahl mit Tasten', $hinweis !== '' ? self::tag('warn', 'noch nicht aktiv') : self::tag('ok', count($belegt) . ' Tasten'), $hinweis . self::einfachForm($csrf, $f . self::einfachTexte($e, Einfach::BAUSTEINE['e-menue'][1])))];
        $hilfe = [
            'e-rezept' => 'Nach Name (und Geburtsdatum) spricht der Anrufer sein Rezept oder seine Überweisung auf. Das Anliegen steht danach unter „Anliegen“ als „Rezept/Überweisung“ mit Aufnahme; Whisper schreibt den Text dazu.',
            'e-termin' => 'Wie Rezept: Name (und Geburtsdatum), dann der Terminwunsch als Aufnahme. Steht unter „Anliegen“ als „Termin“.',
            'e-person' => 'Das Telefon fragt nach dem Namen und je nach Nummer nach dem Geburtsdatum: Steht sie im Verzeichnis, meistens nicht, sonst meistens schon. Welche Nummern gefragt werden, wechselt jedes Quartal. Fehlt das Geburtsdatum, steht das am Anliegen, solange der Patient nicht feststeht. Ohne übertragene Nummer fragt es nach einer Rückrufnummer.',
            'e-praxis' => 'Zu Telefonzeiten geht der Anruf in die Warteschlange der Praxis. Außerhalb sagt das Telefon den Text unten und bietet die Tasten noch einmal an.',
            'e-fach' => 'Wer die Taste für Fachpersonal drückt, hört erst diese Ansage; danach klingelt das rote Telefon. Beim Warten kommt keine weitere Ansage, nur ' . ($musik ? 'die Wartemusik' : 'das Klingelzeichen') . '.',
            'e-zu' => 'Ist die Praxis geschlossen, sagt das Telefon nach der Begrüßung an, wer vertritt (Vertretungspraxis aus den Öffnungszeiten, sonst Bereitschaftsdienst) und wann die Praxis wieder öffnet. Danach gehen Rezept, Termin und Fachpersonal weiter.',
        ];
        $knapp = ['e-rezept' => 'Aufnahme → „Anliegen“', 'e-termin' => 'Aufnahme → „Anliegen“', 'e-person' => 'Name, je nach Nummer Geburtsdatum',
            'e-praxis' => 'Warteschlange, nur zu Telefonzeiten', 'e-zu' => 'Vertretung bzw. Wiederöffnung',
            'e-fach' => '„' . mb_strimwidth(Einfach::text($e, 'fach_hinweis'), 0, 58, ' …') . '“'];
        foreach ($hilfe as $id => $text) {
            [$titel, $namen] = Einfach::BAUSTEINE[$id];
            $extra = $id === 'e-fach' ? '<p><a href="' . $h(tf_basis()) . '/sprachmenue?b=e-menue#tf-bereich">Taste und Menütext ändern</a> · <a href="' . $h(tf_basis()) . '/sprachmenue?b=z-fachstellenzeiten#tf-bereich">Zeiten ändern</a></p>' : '';
            if ($id === 'e-zu') {
                $zu = Einfach::zuAbschnitte();
                $extra = $zu ? '<details class="how" open><summary>So klingt es in den nächsten Tagen</summary><ul class="tf-zu">' . implode('', array_map(fn($x) => '<li><span class="muted">'
                    . $h(date('d.m. H:i', (int)strtotime($x['von'])) . ' – ' . date('d.m. H:i', (int)strtotime($x['bis']))) . '</span> ' . $h($x['text']) . '</li>', $zu)) . '</ul></details>'
                    : '<p class="muted">Die Ansagen entstehen aus den Öffnungszeiten der Praxis, sobald die Sprachausgabe eingerichtet ist.</p>';
                $extra .= '<p class="muted">Vertretungen und Bereitschaftsdienst stehen in den Öffnungszeiten der Praxis.' . (self::darfZeiten() ? ' ' . tf_modul()->ziel('zeiten') : '') . '</p>';
            }
            $out[$id] = [$titel, $knapp[$id], self::karte($id, $titel, '', '<p class="muted">' . $h($text) . '</p>' . $extra . self::einfachForm($csrf, self::einfachTexte($e, $namen)))];
            if ($id === 'e-termin' && $e['tasten']['termin'] !== '' && ($akut = AkutAnsicht::baustein($csrf)) !== null) $out['e-akut'] = $akut;
        }
        return $out;
    }

    /** Sprachablauf „einfach“ als Kette (wie ablauf): geöffnet Begrüßung → Tasten → …; geschlossen Ansage → Vertretung → Tasten 1, 2, 9. */
    private static function ablaufEinfach(array $e, array $teile, array $kurz, array $titelVon, array $nachName, string $aktuell): string {
        $h = 'tf_h';
        $base = $h(tf_basis());
        $gezeigt = [];
        $knoten = function (string $id, string $symbol, string $titel, string $text, string $farbe = '', string $ziel = '') use ($teile, $kurz, $aktuell, $base, $h, &$gezeigt): string {
            if ($id !== '' && !isset($teile[$id])) return '';
            if ($id !== '') $gezeigt[$id] = true;
            $klasse = 'tf-knoten' . ($farbe !== '' ? ' ' . $farbe : '') . ($id !== '' && $id === $aktuell ? ' an' : '');
            $innen = self::sym($symbol) . '<span><strong>' . $h($titel) . '</strong><small>' . $h($text !== '' ? $text : ($kurz[$id] ?? '')) . '</small></span>';
            if ($id !== '') return '<a class="' . $klasse . '" href="' . $base . '/sprachmenue?b=' . $id . '#tf-bereich"' . ($id === $aktuell ? ' aria-current="true"' : '') . '>' . $innen . '</a>';
            return $ziel !== '' ? '<a class="' . $klasse . '" href="' . $h($ziel) . '">' . $innen . '</a>' : '<div class="' . $klasse . ' fest">' . $innen . '</div>';
        };
        $pfeil = '<span class="tf-pfeil" aria-hidden="true">' . self::sym('runter') . '</span>';
        $kette = static fn(array $k) => implode($pfeil, array_values(array_filter($k, fn($x) => $x !== '')));
        $t = $e['tasten'];
        $taste = static fn(string $f, string $l) => $t[$f] !== '' ? 'Taste ' . $t[$f] . ': ' . $l : '';
        $ausschnitt = static function (string $name) use ($nachName): string {
            $x = trim((string)($nachName[$name]['text'] ?? ''));
            return $x === '' ? '' : '„' . (mb_strlen($x) > 58 ? mb_substr($x, 0, 56) . ' …' : $x) . '“';
        };
        $anliegen = static fn(string $farbe) => [
            $t['rezept'] !== '' ? $knoten('e-rezept', 'notiz', $taste('rezept', 'Rezept oder Überweisung'), '', $farbe) : '',
            $t['termin'] !== '' ? $knoten('e-termin', 'kalender', $taste('termin', 'Terminwunsch'), '', $farbe) : '',
            $knoten('e-akut', 'kalender', $titelVon['e-akut'] ?? '', '', $farbe),
            $knoten('e-person', 'person', 'Name, je nach Nummer Geburtsdatum', ''),
            $knoten('', 'notiz', 'Anliegen aufnehmen', 'steht danach unter „Anliegen“ mit Aufnahme und Text', '', tf_basis() . '/'),
        ];
        $nummer = trim((string)(self::$cfg['telefon']['nummer_ein'] ?? ''));
        $offen = $kette([
            $knoten('t-begruessung', 'ansage', 'Begrüßung', $ausschnitt('greeting_open'), 'gruen'),
            $knoten('e-menue', 'tasten', 'Auswahl mit Tasten', '', 'blau'),
            ...$anliegen(''),
        ]);
        $praxis = $t['praxis'] !== '' ? $kette([
            $knoten('e-praxis', 'wartet', $taste('praxis', 'Mit der Praxis sprechen'), ''),
            $knoten('z-telefonzeiten', 'uhr', 'Ist Telefonzeit?', ($kurz['z-telefonzeiten'] ?? ''), 'gelb'),
            $knoten('t-warteschlange', 'wartet', 'Warteschlange', 'Ansage der Warteposition'),
            $knoten('wartemusik', 'musik', 'Wartemusik', ''),
        ]) : '';
        $fach = $t['fach'] !== '' ? $kette([
            $knoten('e-fach', 'ansage', $taste('fach', 'Medizinisches Fachpersonal'), '', 'rot'),
            $knoten('z-fachstellenzeiten', 'uhr', 'Zeiten des roten Telefons', '', 'gelb'),
            $knoten('', 'flagge', 'Rotes Telefon klingelt', 'mit Vorrang; Warten ohne Ansage', 'rot', self::$rufgruppen ? tf_basis() . '/rufgruppen' : ''),
        ]) : '';
        $zu = $kette([
            $knoten('t-begruessung', 'ansage', 'Ansage', $ausschnitt('greeting_closed'), 'rot'),
            $knoten('e-zu', 'kalender', 'Vertretung und Wiederöffnung', '', 'gelb'),
            $knoten('e-menue', 'tasten', 'Auswahl mit Tasten', implode(' · ', array_filter([$t['rezept'] !== '' ? $t['rezept'] . ' Rezept' : '', $t['termin'] !== '' ? $t['termin'] . ' Termin' : '',
                $t['fach'] !== '' ? $t['fach'] . ' Fachpersonal' : ''])), 'blau'),
            ...$anliegen(''),
        ]);
        $o = '<nav class="tf-ablauf" aria-label="Sprachablauf">'
            . $kette([
                $knoten('e-ablauf', 'einstellungen', 'Einfacher Ablauf', 'umschalten auf ausführlich'),
                $knoten('', 'anruf', 'Anruf kommt', $nummer !== '' ? 'Telefonnummer ' . $nummer : 'Telefonnummer der Praxis', '', self::$admin ? tf_basis() . '/einstellungen?b=rufnummern' : ''),
                $knoten('z-oeffnungszeiten', 'uhr', 'Ist die Praxis geöffnet?', '', 'gelb'),
            ])
            . '<div class="tf-zweige"><div class="tf-zweig"><em>geöffnet</em>' . $offen . '</div><div class="tf-zweig"><em>geschlossen</em>' . $zu . '</div></div>';
        $neben = $praxis . $fach;
        foreach ($teile as $id => $x) {
            $id = (string)$id;
            if (isset($gezeigt[$id]) || str_starts_with($id, 't-') || in_array($id, ['z-apothekenzeiten'], true)) continue;
            $neben .= $knoten($id, str_starts_with($id, 'z-') ? 'uhr' : 'notiz', $titelVon[$id] ?? $id, '');
        }
        return $o . ($neben !== '' ? '<p class="tf-ablauf-titel">Weitere Tasten und Einstellungen</p><div class="tf-neben">' . $neben . '</div>' : '') . '</nav>';
    }

    /**
     * Sprachablauf als Kette von oben nach unten (Entwurf A, Wahl des Nutzers 02.12.2026): Jeder Baustein ist ein Link, der rechts seinen Bereich zeigt.
     * Die Reihenfolge ist fest (sie gehört zur Anlage); eingestellt werden Zeiten, Texte und Tasten.
     */
    private static function ablauf(array $d, array $teile, array $kurz, array $titelVon, array $nachName, string $aktuell): string {
        $h = 'tf_h';
        $base = $h(tf_basis());
        $gezeigt = [];
        $ausschnitt = static function (string $name) use ($nachName): string {
            $t = trim((string)($nachName[$name]['text'] ?? ''));
            return $t === '' ? '' : '„' . (mb_strlen($t) > 58 ? mb_substr($t, 0, 56) . ' …' : $t) . '“';
        };
        $knoten = function (string $id, string $symbol, string $titel, string $text, string $farbe = '', string $ziel = '') use ($teile, $kurz, $aktuell, $base, $h, &$gezeigt): string {
            if ($id !== '' && !isset($teile[$id])) return '';
            if ($id !== '') $gezeigt[$id] = true;
            $klasse = 'tf-knoten' . ($farbe !== '' ? ' ' . $farbe : '') . ($id !== '' && $id === $aktuell ? ' an' : '');
            $innen = self::sym($symbol) . '<span><strong>' . $h($titel) . '</strong><small>' . $h($text !== '' ? $text : ($kurz[$id] ?? '')) . '</small></span>';
            if ($id !== '') return '<a class="' . $klasse . '" href="' . $base . '/sprachmenue?b=' . $id . '#tf-bereich"' . ($id === $aktuell ? ' aria-current="true"' : '') . '>' . $innen . '</a>';
            return $ziel !== '' ? '<a class="' . $klasse . '" href="' . $h($ziel) . '">' . $innen . '</a>' : '<div class="' . $klasse . ' fest">' . $innen . '</div>';
        };
        $pfeil = '<span class="tf-pfeil" aria-hidden="true">' . self::sym('runter') . '</span>';
        $kette = static fn(array $k) => implode($pfeil, array_values(array_filter($k, fn($x) => $x !== '')));
        $tasten = [];
        foreach (($d['tasten'][0]['tasten'] ?? []) as $t) if ((string)$t['taste'] !== '') $tasten[] = $t['taste'] . ' ' . $t['label'];
        $tastenText = $tasten ? implode(' · ', array_slice($tasten, 0, 4)) . (count($tasten) > 4 ? ' …' : '') : 'Tasten der Auswahl';
        $nummer = trim((string)(self::$cfg['telefon']['nummer_ein'] ?? ''));
        $offen = $kette([
            $knoten('t-begruessung', 'ansage', 'Begrüßung', $ausschnitt('greeting_open'), 'gruen'),
            $knoten('t-menue', 'tasten', 'Auswahl mit Tasten', $tastenText, 'blau'),
            $knoten('z-telefonzeiten', 'uhr', 'Ist Telefonzeit?', ($kurz['z-telefonzeiten'] ?? '') . ' – sonst nur Anliegen', 'gelb'),
            $knoten('t-warteschlange', 'wartet', 'Warteschlange', 'Ansage der Warteposition'),
            $knoten('wartemusik', 'musik', 'Wartemusik', ''),
            self::$rufgruppen ? $knoten('', 'team', 'Telefone klingeln', 'Rufgruppen „Normal“ und „ROT“', '', tf_basis() . '/rufgruppen')
                : $knoten('', 'team', 'Telefone klingeln', 'alle Telefone der Warteschlange'),
        ]);
        $zu = $kette([
            $knoten('t-begruessung', 'ansage', 'Ansage', $ausschnitt('greeting_closed'), 'rot'),
            $knoten('t-anliegen', 'notiz', 'Anliegen aufnehmen', 'Rezept, Überweisung, Termin, Rückruf – steht danach unter „Anliegen“'),
        ]);
        $o = '<nav class="tf-ablauf" aria-label="Sprachablauf">'
            . $kette([
                $knoten('', 'anruf', 'Anruf kommt', $nummer !== '' ? 'Telefonnummer ' . $nummer : 'Telefonnummer der Praxis', '', self::$admin ? tf_basis() . '/einstellungen?b=rufnummern' : ''),
                $knoten('z-oeffnungszeiten', 'uhr', 'Ist die Praxis geöffnet?', '', 'gelb'),
            ])
            . '<div class="tf-zweige"><div class="tf-zweig"><em>geöffnet</em>' . $offen . '</div><div class="tf-zweig"><em>geschlossen</em>' . $zu . '</div></div>';
        $neben = $knoten('z-apothekenzeiten', 'uhr', 'Apotheken und Pflegedienste', 'eigene Taste: ' . ($kurz['z-apothekenzeiten'] ?? ''))
            . $knoten('z-fachstellenzeiten', 'flagge', 'Fachstellen (rotes Telefon)', 'Krankenhaus, Rettungsdienst, Kollegen: ' . ($kurz['z-fachstellenzeiten'] ?? ''), 'rot');
        foreach ($teile as $id => $x) if (!isset($gezeigt[$id])) $neben .= $knoten((string)$id, str_starts_with((string)$id, 'z-') ? 'uhr' : 'notiz', $titelVon[$id] ?? (string)$id, '');
        return $o . ($neben !== '' ? '<p class="tf-ablauf-titel">Eigene Wege und weitere Texte</p><div class="tf-neben">' . $neben . '</div>' : '') . '</nav>';
    }

    public static function einstellungen(array $cfg, array $status, string $csrf, bool $admin, ?string $leitung, ?array $zugang, string $server, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $o = '<div class="tf">' . self::kopfzeile('/einstellungen') . self::meldungen($meldung, $fehler);
        $teile = [];
        $leitungen = ['' => '– keine –'];
        foreach ($cfg['leitungen'] as $l) $leitungen[$l['id']] = $l['name'] ?: $l['id'];
        if ($admin && self::$bereich === 'uebersicht') return $o . self::einstAuf('/einstellungen', 'uebersicht') . self::uebersichtKarte() . self::einstZu() . '</div>';
        if ($admin) {
            // Leitungen
            $liste = '';
            foreach ($cfg['leitungen'] as $l) {
                $z = self::zweckeVon($cfg, $l['id']);
                $reg = !empty($status['laeuft']) ? self::regTag($status['leitungen'][$l['id']] ?? null, (string)($status['gruende'][$l['id']] ?? '')) : '';
                $liste .= '<a class="tf-eintrag' . ($l['id'] === $leitung ? ' an' : '') . '" href="' . $h(tf_basis()) . '/einstellungen?b=leitungen&amp;leitung=' . $h($l['id']) . '"><span><strong>' . $h($l['name'] ?: $l['id']) . '</strong><small>'
                    . $h(implode(' · ', array_filter([Anlage::ANBIETER[$l['anbieter']] ?? $l['anbieter'], (string)$l['benutzer'], implode(', ', $z)]))) . '</small></span>' . $reg . '<span class="ib" aria-hidden="true">' . self::sym('bearbeiten') . '</span></a>';
            }
            $e = ['id' => '', 'name' => '', 'anbieter' => '1und1', 'benutzer' => '', 'domain' => '', 'nummer' => '', 'proxy' => '', 'identify' => '', 'client_uri' => '', 'from_user' => '', 'ablauf' => ''];
            foreach ($cfg['leitungen'] as $l) if ($l['id'] === $leitung) $e = $l + $e;
            $neu = $e['id'] === '';
            $form = '<input type="hidden" name="id" value="' . $h($e['id']) . '">'
                . self::feld('name', 'Name (z. B. „1&1 Hauptnummer“)', (string)$e['name'])
                . self::auswahl('anbieter', 'Anbieter', Anlage::ANBIETER, (string)$e['anbieter'])
                . self::feld('benutzer', 'SIP-Benutzername', (string)$e['benutzer'], 'Steht in den Zugangsdaten des Anbieters, oft die Rufnummer.', 'text', ' autocomplete="off"')
                . self::feld('passwort', 'SIP-Passwort', '', $neu ? '' : 'Leer lassen, um das gespeicherte Passwort zu behalten.', 'password', ' autocomplete="new-password"')
                . self::feld('nummer', 'Rufnummer der Leitung', (string)$e['nummer'], 'Für voip2gsm und Fonial Pflicht (z. B. 4930123456).')
                . '<details class="how"><summary>Weitere Angaben (nur bei Bedarf)</summary>'
                . self::feld('domain', 'SIP-Server', (string)$e['domain'], 'Leer = Vorgabe des Anbieters.')
                . self::feld('proxy', 'Outbound-Proxy', (string)$e['proxy'], 'Fonial: sbc.sip.plusnet.de (Vorgabe).')
                . self::feld('identify', 'Absender-Netz des Anbieters', (string)$e['identify'], 'Leer = Vorgabe; „-“ = keines.')
                . self::feld('client_uri', 'Client-URI', (string)$e['client_uri'], 'Leer = sip:<Benutzer>@<Server>.')
                . self::feld('from_user', 'From-User', (string)$e['from_user'], 'Leer = Benutzername.')
                . self::feld('ablauf', 'Registrierung erneuern nach (Sekunden)', (string)($e['ablauf'] ?? ''), 'Leer = 120 (sipgate trunking 600). Ein kürzerer Abstand bringt Anrufe nach einer neuen Internetadresse schneller zurück.', 'number', ' min="60" max="3600"')
                . '</details>' . self::codecFelder((string)($e['codecs'] ?? ''), !$neu && (string)($cfg['fax']['leitung'] ?? '') === (string)$e['id'], (string)$e['anbieter']);
            // Liste; ein Klick öffnet eine Leitung, „+“ eine neue (ohne Leitung steht das Formular gleich da)
            $auf = !$neu || isset($_GET['neu']) || !$cfg['leitungen'];
            $weg = $neu ? '' : '<form method="post" action="' . $h(tf_basis()) . '/einstellungen?b=leitungen"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="leitung-loeschen"><input type="hidden" name="id" value="' . $h($e['id']) . '">'
                . '<button class="danger mit-icon" type="submit" data-loeschen="Leitung löschen?">' . self::sym('loeschen') . 'Leitung löschen</button></form>';
            $teile['leitungen'] = '<section class="card tf-bereich" id="leitungen"><div class="kartenkopf"><h2>Leitungen</h2><a class="ib haupt" href="' . $h(tf_basis()) . '/einstellungen?b=leitungen&amp;neu=1" title="Leitung hinzufügen" aria-label="Leitung hinzufügen">' . self::sym('plus') . '</a></div>'
                . ($liste !== '' ? '<div class="tf-eintraege">' . $liste . '</div>' : '<p class="leerstand">Noch keine Leitung. Tragen Sie die Zugangsdaten Ihres Telefonanbieters ein.</p>')
                . ($auf ? '<div class="tf-offen"><h3>' . ($neu ? 'Neue Leitung' : $h($e['name'] ?: $e['id'])) . '</h3>' . (!$neu && !empty($status['laeuft']) ? self::verbindenKnopf((string)$e['id'], $csrf, '/einstellungen?b=leitungen&leitung=' . $e['id']) : '') . self::formular($csrf, 'leitung-speichern', $form, $neu ? 'Leitung hinzufügen' : 'Speichern') . $weg . '</div>' : '') . '</section>';

            // Rufnummern und Zwecke
            $f = $cfg['fax'];
            $t = $cfg['telefon'];
            $u = $cfg['ueberlauf'];
            $form = '<input type="hidden" name="teil" value="ein"><fieldset><legend>Telefonnummer der Praxis</legend>' . self::auswahl('tel_leitung_ein', 'Leitung für eingehende Anrufe', $leitungen, (string)$t['leitung_ein'])
                . self::feld('tel_nummer_ein', 'Telefonnummer der Praxis (wie der Anbieter sie schickt)', (string)$t['nummer_ein'], 'z. B. 4930123456') . '</fieldset>'
                . '<fieldset><legend>Überlauf (sipgate trunking, erprobt)</legend>' . self::auswahl('ueb_leitung', 'Leitung für den Überlauf', $leitungen, (string)$u['leitung'])
                . self::feld('ueb_nummer', 'Rufnummer des Überlaufs', (string)$u['nummer']) . '</fieldset>'
                . self::durchwahlFeld($cfg, $leitungen);
            $aus = '<input type="hidden" name="teil" value="aus">' . self::auswahl('tel_leitung_aus', 'Leitung für ausgehende Anrufe', ['' => 'wie eingehend'] + array_slice($leitungen, 1, null, true), (string)$t['leitung_aus'])
                . self::feld('tel_kennung_aus', 'Absendernummer beim Anrufen', (string)$t['kennung_aus'], 'Leer = Telefonnummer der Praxis.')
                . self::haken('tel_aus_zaehlt', 'Ausgehende Gespräche zählen zur Kanalgrenze', (bool)$t['aus_zaehlt'])
                . self::haken('tel_ausland', 'Auslandsgespräche (00…) erlauben', (bool)$t['ausland'])
                . self::haken('tel_sonder', 'Sonderrufnummern (0900, 0137, 118…) erlauben', (bool)$t['sonderrufnummern']);
            $faxForm = '<input type="hidden" name="teil" value="fax">' . self::auswahl('fax_leitung', 'Leitung für Fax', $leitungen, (string)$f['leitung'])
                . self::feld('fax_nummer', 'Faxnummer (wie der Anbieter sie schickt)', (string)$f['nummer'], 'z. B. 4930123459')
                . self::feld('fax_kennung', 'Absendernummer für Faxe', (string)$f['kennung'], 'Leer = Faxnummer.')
                . self::feld('fax_name', 'Faxkennung (Absenderkennung im Faxkopf, Anzeige beim Empfänger)', (string)$f['name'], 'Leer = Name der Praxis. Bis 60 Zeichen; als Kopfzeile jeder Seite. Im Faxprotokoll (Stationskennung) sind technisch nur 20 Zeichen möglich, dort steht die gekürzte Form.')
                . self::haken('fax_t38', 'Faxe über T.38 übertragen, wenn der Anbieter es unterstützt (sonst als Ton über die Sprachleitung)', !empty($f['t38']), 'Scheitern Faxe oft, obwohl die Gegenstelle abnimmt, kann T.38 helfen – aber nur, wenn Ihr Telefonanbieter es anbietet (bitte dort nachfragen). Ohne Unterstützung des Anbieters ausgeschaltet lassen.');
            $zweck = $t['leitung_ein'] !== '' || $f['leitung'] !== '';
            $ohne = $cfg['leitungen'] ? '' : '<p>Zuerst eine Leitung eintragen. ' . self::einstLink('/einstellungen?b=leitungen&neu=1', 'Leitung eintragen') . '</p>';
            $teile['rufnummern'] = self::karte('rufnummern', 'Anrufe von außen', $zweck ? '' : self::tag('err', 'fehlt'), $ohne . self::formular($csrf, 'zwecke-speichern', $form, 'Speichern'));
            $teile['ausgehend'] = self::karte('ausgehend', 'Anrufe nach außen', '', $ohne . self::formular($csrf, 'zwecke-speichern', $aus, 'Speichern'));
            $teile['fax'] = self::karte('fax', 'Fax-Leitung', $f['leitung'] !== '' ? self::tag('ok', (string)$f['nummer'] ?: 'gewählt') : self::tag('opt', 'aus'), $ohne . (tf_fax_bereit() ? '' : '<p>Zum Senden und Empfangen fehlt das Modul Dokumente. ' . self::einstLink('/verwaltung/module#m-dokumente', 'Dokumente installieren') . '</p>')
                . self::formular($csrf, 'zwecke-speichern', $faxForm, 'Speichern'));

            // Rückruf aus der Warteschlange (Taste während des Wartens)
            $rr = Anlage::rueckruf($cfg);
            $menue = (bool)($cfg['kienzlefon']['aktiv'] ?? false);
            $felder = self::haken('an', 'Rückruf anbieten', $rr['an']) . self::feld('minuten', 'Nach … Minuten', (string)$rr['minuten'], '', 'number', ' min="1" max="15" required');
            foreach (Anlage::RUECKRUF_TEXTE as $name => [$titel, $vorlage]) $felder .= '<label>' . $h($titel) . '<textarea name="text[' . $name . ']" rows="3" maxlength="300">' . $h($rr['texte'][$name] ?? $vorlage) . '</textarea></label>';
            $teile['ws-rueckruf'] = self::karte('ws-rueckruf', 'Rückruf anbieten', !$rr['an'] ? self::tag('opt', 'aus') : ($menue && Anlage::rueckrufBereit() ? self::tag('ok', 'an') : self::tag('warn', 'noch nicht zu hören')),
                '<p class="muted">Wer lange wartet, kann die 5 drücken und wird zurückgerufen. Bei „Anliegen“ steht dann oben „Rückruf zugesagt“. '
                . self::hilfe('Wer nicht drückt, wartet weiter und behält seinen Platz. Das Angebot hört nur, wer mit einer Nummer anruft, die Sie zurückrufen können – nicht bei unterdrückter Nummer. Es kommt nach der eingestellten Zeit und danach im selben Abstand wieder; klingeln die Telefone gerade, kann es sich etwas verschieben. Der Eintrag bleibt auch über Nacht stehen und erledigt sich von selbst, sobald Sie miteinander gesprochen haben. Für die Warteschlange der Fachstellen gilt das nicht.') . '</p>'
                . ($menue ? ($rr['an'] && !Anlage::rueckrufBereit() ? '<p class="notice">' . (Anlage::ttsBereit() ? 'Die Ansagen werden erzeugt. Bis dahin hören Anrufer kein Angebot.' : 'Zum Sprechen der Ansagen fehlt eine Stimme. Bis dahin hören Anrufer kein Angebot. ' . self::einstLink('/einstellungen?b=sprachmenue', 'Stimme einrichten')) . '</p>' : '')
                    : '<p class="notice">Das geht nur mit eingeschaltetem Sprachmenü. ' . self::einstLink('/einstellungen?b=sprachmenue', 'Sprachmenü öffnen') . '</p>')
                . self::formular($csrf, 'rueckruf-anbieten', $felder . '<small class="muted">Für {taste} sagt die Ansage die Ziffer 5. Leeres Feld = Vorlage.</small>', 'Speichern'));

            // Kanäle und Warteschlange
            $k = $cfg['kanaele'];
            $form = self::feld('k_gesamt', 'Gleichzeitige Gespräche insgesamt (Hauptanschluss)', (string)$k['gesamt'], 'Empfehlung 4.', 'number', ' min="1" max="60"')
                . self::feld('k_telefon', 'davon höchstens Telefon', (string)$k['telefon'], 'Empfehlung 3.', 'number', ' min="1" max="60"')
                . self::feld('k_fax', 'davon höchstens Fax', (string)$k['fax'], 'Empfehlung 3.', 'number', ' min="1" max="60"')
                . self::feld('k_ueberlauf', 'Gespräche über den Überlauf', (string)$k['ueberlauf'], 'Zusätzlich zum Hauptanschluss, Empfehlung 2.', 'number', ' min="1" max="30"')
                . self::feld('max_wartend', 'Höchstens wartende Anrufer', (string)$cfg['warteschlange']['max_wartend'], 'Weitere Anrufer hören „besetzt“, Empfehlung 5.', 'number', ' min="1" max="50"')
                . self::feld('rufversuch', 'Rufversuch in Sekunden', (string)($cfg['warteschlange']['rufversuch'] ?? 120), 'So lange klingeln die Telefone am Stück, dann 1 Sekunde Pause und von vorn. Wer genau in dieser Pause abnimmt, hört „aufgelegt“, und der Anrufer kommt zurück in die Warteschlange – deshalb lang wählen, Empfehlung 120. Telefone mit späterer Rufstufe kommen erst beim nächsten Rufversuch dazu. Gilt nicht bei „nacheinander klingeln“.', 'number', ' min="10" max="600"');
            $teile['kanaele'] = self::karte('kanaele', 'Grenzen', '', '<p class="muted">Die Warteposition wird beim Eintritt und danach jede Minute angesagt.</p>'
                . self::formular($csrf, 'kanaele-speichern', $form, 'Speichern')
                . (self::sichtbar('/rufgruppen') ? '<p>' . self::einstLink('/rufgruppen?b=reihenfolge', 'Reihenfolge beim Klingeln ändern') . '</p>' : '')
                . '<h3>Beim Abmelden am PC</h3>' . self::formular($csrf, 'ws-abmelden', '<label class="check"><input type="checkbox" name="abmelden" value="1"' . (Anrufe::abmeldenAn() ? ' checked' : '') . '> Telefon des Arbeitsplatzes von der Warteschlange abmelden</label>'
                    . '<small class="muted">Gilt für Personen mit dem Recht „eigenes Telefon an der Warteschlange an- und abmelden“: Bei „Abmelden“, „Benutzer wechseln“ und „Gehen stempeln und abmelden“ klingelt ihr Telefon (das des Arbeitsplatzes geht vor) bei Anrufen von außen nicht mehr. Meldet sich an diesem Telefon wieder jemand mit dem Recht an, ist es von selbst wieder angemeldet. Die Taste „Warteschlange an/ab“ am Telefon schaltet jederzeit um.</small>', 'Speichern'));
        }

        if ($admin) {
            $rl = Anrufer::einstellungen();
            $teile['rueckruf'] = self::karte('rueckruf', 'Rückrufliste', self::tag($rl['an'] ? 'ok' : 'opt', $rl['an'] ? 'an' : 'aus'),
                '<p class="muted">Wer anruft und niemanden erreicht, erscheint unter „Anliegen“ als „Hat aufgelegt“ – ein Eintrag je Person mit der Zahl der Anrufe. Kommt ein Gespräch zustande, erledigt er sich von selbst. <strong>Am Tagesende wird die Liste gelöscht.</strong> '
                . self::hilfe('Auch bei leerer Aufnahme. Gibt es von derselben Person schon ein offenes Anliegen, steht der Anruf dort. Wer in den ersten 5 Sekunden auflegt, hat sich meist verwählt: Das zählt erst, wenn dieselbe Nummer noch einmal anruft. Anrufe mit unterdrückter Nummer stehen nur unter „Anrufe“. Gelöscht wird um Mitternacht in den Papierkorb. Einträge mit Wiedervorlage oder Rückfrage beim Arzt bleiben. Wer erst nach der letzten Telefonzeit anruft, bleibt bis zum Ende des nächsten Praxistags.') . '</p>'
                . self::formular($csrf, 'rueckrufliste', self::haken('an', '„Hat aufgelegt“ unter „Anliegen“ zeigen', $rl['an']) . self::haken('mehrfach', 'Nur, wer mehrmals anruft', $rl['mehrfach'], 'Wer nur einmal angerufen hat, steht unter „Anrufe“ bei „Letzte Anrufer“ und nicht bei den Anliegen. Mehrmals heißt: heute oder am letzten Praxistag schon einmal vergeblich angerufen.') . self::haken('zu', 'Auch außerhalb der Telefonzeiten', $rl['zu'], 'Sonst zählt nachts, am Wochenende und im Urlaub nur, wer auf Band sprechen wollte (leere Aufnahme). Die Tagesliste unter „Anrufe“ zeigt immer alle.'), 'Speichern'));
            $kv = Kurzverlauf::an();
            $dauer = tf_modul()->fristen()->text('kurzverlauf', Kurzverlauf::bisher());
            $teile['verlauf'] = self::karte('verlauf', 'Kurzer Verlauf je Patient', self::tag($kv ? 'ok' : 'opt', $kv ? $dauer : 'aus'),
                '<p class="muted">' . tf_h(Vorgaenge::fristSatz('erledigt', 'Erledigte Anliegen werden nach {frist} gelöscht', 'Erledigte Anliegen werden nicht gelöscht', true)) . ', die Anrufer am nächsten Praxistag. In der Übersicht des Patienten bleibt eine kurze Zeile. '
                . self::hilfe('Gemerkt wird nur: wann, was (z. B. „Rezept“ oder „Anruf“) und wer es erledigt hat. Kein Text, keine Aufnahme, keine Rufnummer. Nur, wenn der Patient sicher feststeht; Anrufe nur, wenn die Nummer zu genau einem Patienten gehört. Löschen Sie einen Patienten aus dem Verzeichnis, verschwinden seine Zeilen in der Nacht darauf.') . '</p>'
                . self::formular($csrf, 'kurzverlauf', self::haken('an', 'Kurzen Verlauf merken', $kv, 'Ausschalten löscht alles, was schon gemerkt ist.') . '<small class="muted">' . ($kv ? 'Aufbewahrt: ' . tf_h($dauer) . '. ' : '') . 'Die Löschfristen stellt ein Admin unter Einrichtung → Übersichten ein.</small>', 'Speichern'));
            // Wählen am PC: Favoriten für das Menü am Symbol des Agenten, Tastenkürzel für die markierte Nummer
            $pc = Anrufe::pcFavoriten();
            $zeilen = '';
            for ($i = 0; $i < Anrufe::PC_FAVORITEN_MAX; $i++) {
                $f = $pc['favoriten'][$i] ?? ['name' => '', 'nummer' => ''];
                $zeilen .= '<div class="tf-fav-zeile"><input name="fav_name[]" maxlength="40" value="' . tf_h($f['name']) . '" placeholder="Name, z. B. Klinik Pforte" aria-label="Name ' . ($i + 1) . '">'
                    . '<input name="fav_nummer[]" inputmode="tel" maxlength="30" value="' . tf_h($f['nummer']) . '" placeholder="Rufnummer" aria-label="Rufnummer ' . ($i + 1) . '"></div>';
            }
            $teile['pc'] = self::karte('pc', 'Wählen am PC', $pc['favoriten'] ? self::tag('ok', count($pc['favoriten']) . (count($pc['favoriten']) === 1 ? ' Favorit' : ' Favoriten')) : '',
                '<p class="muted">Ein Klick auf das Herz-Symbol des Praxisherz-Agenten zeigt die letzten Anrufer und ein Feld zum Wählen. '
                . self::hilfe('Unter Windows zeigt der Rechtsklick dazu die Nummer aus der Zwischenablage und diese Favoriten. Voraussetzung: Zum PC gehört ein Telefon. Ohne Telefon öffnet sich die Seite des Telefons mit der Nummer im Wählfeld. Die Favoriten bekommt jeder PC der Praxis – bitte nur Einrichtungen eintragen (Klinik, Apotheke, Labor), keine Patienten. Ob ein PC die letzten Anrufer zeigt, legen Sie unter „Einrichtung → Arbeitsplätze → PCs“ fest.') . ' <a href="/hilfe/arbeitsplatz#zuordnung">Telefone den PCs zuordnen</a></p>'
                . self::formular($csrf, 'pc-favoriten', '<label class="check"><input type="checkbox" name="kurztaste" value="1"' . ($pc['kurztaste'] ? ' checked' : '') . '> Markierte Nummer mit Strg + Alt + W wählen</label>'
                    . '<small class="muted">Nummer in einem beliebigen Programm markieren, dann Strg + Alt + W drücken. Die Markierung liegt danach in der Zwischenablage.</small>'
                    . '<h3>Favoriten</h3><div class="tf-fav">' . $zeilen . '</div>', 'Speichern'));
            // Sprachmenü (Kienzlefon 2.7)
            $kz = $cfg['kienzlefon'];
            $form = self::haken('aktiv', 'Sprachmenü einschalten (Anrufer hören Begrüßung und Menü, statt direkt in der Warteschlange zu landen)', (bool)$kz['aktiv'])
                . self::haken('rufgruppen', 'Rufgruppen: Telefone in „Normal“ (Taste 1) und „ROT“ (Taste 9) unter „Warteschlange“ an- und abmelden', (bool)($kz['rufgruppen'] ?? false))
                . self::auswahl('tts', 'Sprachausgabe der Ansagen', Anlage::SPRACHAUSGABE, (string)$kz['tts'])
                . '<details class="how"' . ($kz['tts'] === 'google' ? ' open' : '') . '><summary>Google (wahlweise)</summary><p class="muted">Nur die festen Ansagetexte der Praxis gehen an Google, keine Anrufer- oder Patientendaten. '
                . 'Schlüssel: Google Cloud Console → APIs & Dienste → Anmeldedaten (Text-to-Speech API freigeben).</p>'
                . self::feld('google_schluessel', 'Google-API-Schlüssel', '', ($kz['google']['schluessel'] ?? '') !== '' ? 'Gespeichert. Leer lassen, um ihn zu behalten.' : 'Noch keiner gespeichert.', 'password', ' autocomplete="new-password"')
                . (($kz['google']['schluessel'] ?? '') !== '' ? self::haken('google_entfernen', 'Gespeicherten Schlüssel löschen', false) : '')
                . self::stimmeWahl((string)($kz['google']['stimme'] ?? '') ?: Stimmprobe::VORGABE)
                . self::feld('google_tempo', 'Sprechtempo', (string)($kz['google']['tempo'] ?? ''), 'Leer = 0,93 (0,25 bis 2).') . '</details>';
            $teile['aufnahme'] = self::karte('aufnahme', 'Aufnahme von Anliegen', Anlage::ohneWhisper() ? self::tag('ok', 'ohne Whisper') : (Anlage::whisperBereit() ? self::tag('ok', 'eingerichtet') : self::tag('opt', 'aus')),
                self::whisper($csrf, self::auftragKnopf($csrf)) . self::auftragStand());
            $teile['sprachmenue'] = self::karte('sprachmenue', 'Sprachmenü und Stimme', $kz['aktiv'] ? self::tag('ok', 'an') : self::tag('opt', 'aus'),
                '<p class="muted">Erst einschalten, wenn die Ansagen erzeugt sind. '
                . self::hilfe('Zum Sprachmenü gehören Öffnungs- und Telefonzeiten, Begrüßung, Menü (Praxis, Rezept, Überweisung, Termin) sowie der Weg für Apotheken und Fachstellen.') . '</p>'
                . ($kz['aktiv'] ? '<p><a class="button secondary" href="' . $h(tf_basis()) . '/sprachmenue">Ablauf ansehen und ändern</a></p>' : '')
                . self::formular($csrf, 'sprachmenue-speichern', $form, 'Speichern')) . self::karte('ansagen', 'Ansagen', '', self::ansagen($csrf, (string)$kz['tts']));
        }

        // Telefone (Variante 1, Wahl des Nutzers 20.12.2026): eine Karte mit vier Reitern – Geräte (Liste, Klick öffnet das Telefon), Für alle,
        // Firmware, Einrichtung. Ohne Admin nur die Liste mit Name und Warteschlange.
        // Die Angaben der Telefone kosten eine Abfrage an der Anlage: nicht für Bereiche, die gar kein Telefon zeigen.
        $ohneTelefon = ['leitungen', 'rufnummern', 'ausgehend', 'fax', 'kanaele', 'rueckruf', 'ws-rueckruf', 'verlauf', 'pc', 'aufnahme', 'sprachmenue', 'live', 'ki', 'netz', 'verzeichnis', 'anrufakte', 'ausfall', 'uebersicht'];
        $provStand = $admin && !in_array(self::$bereich, $ohneTelefon, true) ? Anlage::provStand() : [];
        $akt = (string)($_POST['aktion'] ?? '');
        $tab = self::$bereich;
        if ($akt === 'telefon-neu' && str_starts_with((string)($_POST['nummer'] ?? ''), 'modell:')) $tab = 'firmware';
        if ($akt === 'prov-erlauben' && ($_POST['nummer'] ?? '') === 'alle') $tab = 'einrichtung';
        if (!$admin || !in_array($tab, ['alle', 'firmware', 'einrichtung'], true)) $tab = 'geraete';
        $tel = is_string($_GET['tel'] ?? null) ? (string)$_GET['tel'] : '';
        if ($tel === '' && in_array($akt, ['nebenstelle-geraet', 'nebenstelle-mac', 'nebenstelle-tasten', 'zugang-zeigen', 'passwort-neu', 'telefon-neu', 'prov-erlauben', 'nebenstelle-speichern', 'annehmen-probe', 'annehmen-aus'], true)) $tel = (string)($_POST['nummer'] ?? '');
        if ($zugang) $tel = (string)$zugang['nummer'];
        $gewaehlt = null;
        if ($admin && ($tab === 'geraete' || isset($_GET['tel']))) foreach ($cfg['nebenstellen'] as $n) if ((string)$n['nummer'] === $tel) $gewaehlt = $n;
        if ($gewaehlt !== null) $tab = 'geraete';
        if (isset($_GET['tel']) && $gewaehlt !== null) self::$bereich = 'telefone';
        // Reiter im geöffneten Telefon: Telefon | Tasten | Technik (Zugangsdaten und Zustand stehen unter Technik)
        $tr = is_string($_GET['r'] ?? null) && in_array($_GET['r'], ['tasten', 'technik'], true) ? (string)$_GET['r'] : 'telefon';
        if ($zugang || in_array($akt, ['nebenstelle-mac', 'zugang-zeigen', 'passwort-neu', 'telefon-neu', 'prov-erlauben'], true)) $tr = 'technik';
        elseif ($akt === 'nebenstelle-tasten') $tr = 'tasten';
        $bu = $h(tf_basis()) . '/einstellungen?b=telefone';
        $zugangHtml = '';
        if ($zugang) {
            $zugangHtml = '<div class="card tf-zugang"><h3>Zugang für Telefon ' . $h($zugang['nummer']) . '</h3><dl><dt>Server (Registrar)</dt><dd><code>' . $h($server) . '</code>, Port ' . (int)($zugang['port'] ?? 5060) . ', UDP</dd>'
                . '<dt>Benutzer</dt><dd><code>' . $h($zugang['nummer']) . '</code></dd><dt>Passwort</dt><dd><code>' . $h($zugang['passwort']) . '</code></dd>'
                . (($zugang['admin']['passwort'] ?? '') !== '' ? '<dt>Webmenü des Telefons</dt><dd>Benutzer <code>admin</code>, Passwort <code>' . $h($zugang['admin']['passwort']) . '</code> <button type="button" class="small secondary" data-copy="' . $h($zugang['admin']['passwort']) . '">Kopieren</button></dd>'
                    . '<dt>Admin-PIN am Telefon</dt><dd><code>' . $h($zugang['admin']['pin']) . '</code></dd>' : '') . '</dl>'
                . self::webmenueLinks($zugang)
                . '<p class="muted">Webmenü-Passwort und Admin-PIN setzt die automatische Einrichtung (mit MAC-Adresse) beim nächsten Start des Telefons.</p>'
                . '<p class="muted">Nur hier sichtbar und nach dem Neuladen wieder verborgen. Nicht aufschreiben oder weitergeben.</p></div>';
        }
        if (!$admin) {
            // Mitarbeiter mit dem Recht „Namen der Telefone und Warteschlange ändern“: schlichte Liste
            $liste = '<table class="tf-tabelle"><tr><th>Nr.</th><th>Name</th><th>Warteschlange</th><th>Angemeldet</th></tr>';
            foreach ($cfg['nebenstellen'] as $n) {
                $s = $status['telefone'][$n['nummer']] ?? '';
                $liste .= '<tr><td>' . $h($n['nummer']) . '</td><td colspan="2"><form method="post" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="nebenstelle-speichern">'
                    . '<input type="hidden" name="nummer" value="' . $h($n['nummer']) . '"><input name="name" value="' . $h($n['name']) . '" maxlength="30" aria-label="Name">'
                    . '<label class="check"><input type="checkbox" name="warteschlange" value="1"' . ($n['warteschlange'] ? ' checked' : '') . '> ja</label><button class="small" type="submit">Speichern</button></form></td>'
                    . '<td>' . ($s === 'Avail' ? self::tag('ok', 'ja') : self::tag('warn', 'nein')) . '</td></tr>';
            }
            $inhalt = $cfg['nebenstellen'] ? $liste . '</table>' : '<p class="muted leerstand">Noch keine Telefone.</p>';
        } else {
            $pv = $cfg['provisionierung'];
            $mitMac = count(array_filter($cfg['nebenstellen'], fn($n) => ($n['mac'] ?? '') !== ''));
            $danach = '';   // zweite Karte unter dem Bereich (je Karte ein grüner Knopf)
            $eigeneZahl = count(array_filter($cfg['nebenstellen'], fn($n) => is_array($n['tasten'] ?? null)));
            $liste = '<datalist id="tf-tasten-ziele">';
            foreach ($cfg['nebenstellen'] as $n) $liste .= '<option value="' . $h($n['nummer']) . '">' . $h($n['name']) . '</option>';
            $liste .= '</datalist>';
            $zeilen = static function (array $tasten) use ($h): string {
                $o = '<table class="tf-tabelle tf-tastentabelle"><tr><th>Taste</th><th>Art</th><th>Telefon oder Nummer</th><th>Beschriftung</th></tr>';
                $anzahl = min(Anlage::TASTEN_MAX, max(8, count($tasten) + 4));
                for ($i = 0; $i < $anzahl; $i++) {
                    $t = $tasten[$i] ?? ['art' => 'leer', 'ziel' => '', 'name' => ''];
                    $opt = '';
                    foreach (Anlage::TASTEN_ARTEN as $w => $text) $opt .= '<option value="' . $w . '"' . (($t['art'] ?? 'leer') === $w ? ' selected' : '') . '>' . $h($text) . '</option>';
                    $o .= '<tr><td>' . ($i + 1) . '</td><td><select name="art[]" aria-label="Art der Taste ' . ($i + 1) . '">' . $opt . '</select></td>'
                        . '<td><input name="ziel[]" value="' . $h((string)($t['ziel'] ?? '')) . '" maxlength="30" list="tf-tasten-ziele" inputmode="tel" placeholder="Nummer" aria-label="Ziel der Taste ' . ($i + 1) . '"></td>'
                        . '<td><input name="name[]" value="' . $h((string)($t['name'] ?? '')) . '" maxlength="20" placeholder="Beschriftung" aria-label="Beschriftung der Taste ' . ($i + 1) . '"></td></tr>';
                }
                return $o . '</table>';
            };
            $erkl = '<p class="muted">Belegung der Funktionstasten der Snom-Telefone, in der Reihenfolge der Tasten am Gerät. <b>Lampe (BLF)</b> zeigt, ob ein Telefon frei ist, klingelt oder spricht; ein Druck ruft sie an. '
                . '<b>Kurzwahl</b> wählt eine Nummer. <b>Warteschlange an/ab</b> und <b>Bitte nicht stören</b> schalten das eigene Telefon um (Lampe an = abgemeldet bzw. Ruhe); bei Ruhe hören interne Anrufer „besetzt“. '
                . '<b>Rufumleitung</b> leitet interne Anrufe an das Ziel im Feld daneben (Ziffern, z. B. ein anderes Telefon; Anrufe aus der Warteschlange leitet sie nicht um). <b>Heranholen</b> nimmt den Anruf an, der gerade an einem anderen Telefon klingelt. '
                . '<b>Parkplatz</b> (701–704 im Feld daneben): Ein Gespräch parken Sie, indem Sie es an 700 weiterleiten; die Lampe des belegten Parkplatzes leuchtet, ein Druck holt das Gespräch an dieses Telefon. Die Telefone übernehmen die Tasten beim nächsten Start (automatische Einrichtung mit MAC-Adresse). Ein Punkt ● am Telefon heißt: eigene Belegung.</p>';
            $erkl = '<details class="how"><summary>Was die Tasten können</summary>' . $erkl . '</details>';
            $aktion = static fn(string $a, string $nummer, string $text, string $klasse, string $frage = '') => '<form method="post"' . ($frage !== '' ? ' data-frage="' . $h($frage) . '"' : '') . '><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">'
                . '<input type="hidden" name="aktion" value="' . $a . '"><input type="hidden" name="nummer" value="' . $h($nummer) . '"><button class="' . $klasse . '" type="submit">' . $h($text) . '</button></form>';
            if ($gewaehlt !== null) {
                // ---- Seite eines Telefons: Gerät, Tasten, Zustand, Aktionen ----
                $n = $gewaehlt;
                $nr = (string)$n['nummer'];
                $s = $status['telefone'][$nr] ?? '';
                $ps = $provStand[(string)($n['mac'] ?? '')] ?? null;
                $erkannt = (string)($ps['modell'] ?? '');
                $modelle = ['' => 'automatisch' . ($erkannt !== '' ? ' (erkannt: ' . $erkannt . ')' : ' (wird beim ersten Abruf erkannt)')];
                foreach (array_unique([...Anlage::MODELLE, ...array_keys(Anlage::firmwareListe()), (string)($n['modell'] ?? '')]) as $m) if ($m !== '') $modelle[$m] = $m;
                $telefonForm = '<input type="hidden" name="nummer" value="' . $h($nr) . '"><input type="hidden" name="teil" value="telefon">'
                    . self::feld('name', 'Name', (string)$n['name'], '', 'text', ' maxlength="30"')
                    . self::haken('warteschlange', 'Klingelt in der Warteschlange mit', (bool)$n['warteschlange'])
                    . self::haken('direkt', 'Wählt direkt, wenn am PC gewählt wird', ($n['direkt'] ?? true) !== false,
                        'Mit Haken geht das Telefon beim Wählen vom PC (Knopf „Zurückrufen“, Telefon-Link in T2med) sofort über Lautsprecher oder Headset an und wählt. Ohne Haken klingelt es zuerst, und Sie heben ab. Snom-Telefone bekommen die Einstellung dafür mit der automatischen Einrichtung.');
                $geraet = '<input type="hidden" name="nummer" value="' . $h($nr) . '"><input type="hidden" name="teil" value="technik">'
                    . self::auswahl('modell', 'Modell', $modelle, (string)($n['modell'] ?? ''))
                    . self::feld('mac', 'MAC-Adresse', self::macAnzeige((string)($n['mac'] ?? '')), 'Steht auf dem Aufkleber und im Webmenü des Telefons. Damit holt sich das Telefon seine Einstellungen selbst. Leer = nicht automatisch einrichten.', 'text', ' maxlength="17" placeholder="00:04:13:…"')
                    . self::auswahl('port', 'Port', ['5060' => 'Port 5060 (üblich)', '5062' => 'Port 5062 (VPN, wenn das Telefon sonst bei „registrierend“ bleibt)',
                        '5063' => 'Port 5063, verschlüsselt (TLS + SRTP)'], (string)(int)($n['port'] ?? 5060))
                    . '<p class="hilfe-zeile muted tf-klein">Verschlüsselt: Anmeldung und Sprache gehen verschlüsselt über das Netz. Snom-Telefone bekommen das mit der automatischen Einrichtung; danach einmal „Neu starten“. Andere Telefone: Transport TLS, Port 5063, SRTP „Pflicht“ von Hand einstellen. Klappt es nicht, zurück auf 5060.</p>'
                    . self::feld('webmenue', 'Adresse fürs Webmenü (nur bei Bedarf)', (string)($n['webmenue'] ?? ''), 'Leer = die erkannte Adresse. Für Telefone hinter einem VPN-Router, wenn dort eine Weiterleitung eingerichtet ist, z. B. 192.0.2.7:8080.', 'text', ' maxlength="260"')
                    . self::auswahl('geraete', 'Geräte unter dieser Nummer', ['1' => 'ein Gerät', '2' => 'zwei Geräte (z. B. Tischtelefon und schnurloses Telefon)'], (string)(int)($n['geraete'] ?? 1));
                $eigene = is_array($n['tasten'] ?? null);
                $tasten = '<input type="hidden" name="nummer" value="' . $h($nr) . '">'
                    . self::haken('eigene', 'Eigene Tasten für dieses Telefon (sonst gelten die Tasten für alle Telefone)', $eigene)
                    . $liste . $zeilen($eigene ? $n['tasten'] : (array)($cfg['tasten'] ?? []));
                $an = $provStand['#' . $nr] ?? null;   // aus der laufenden Anmeldung
                $fwJetzt = (string)(($an['firmware'] ?? '') ?: ($ps['firmware'] ?? ''));
                $mdJetzt = (string)(($an['modell'] ?? '') ?: ($ps['modell'] ?? ''));
                $eigeneAdr = (string)($an['eigene'] ?? '');
                $gesehen = (string)preg_replace('/:[0-9]+$/', '', (string)($status['adressen'][$nr] ?? ''));
                $zustand = '<dl class="tf-zustand"><dt>Angemeldet</dt><dd>' . ($s === 'Avail' ? self::tag('ok', 'ja') . (($status['adressen'][$nr] ?? '') !== '' ? ' über ' . $h((string)$status['adressen'][$nr]) : '') : self::tag('warn', 'nein')) . '</dd>'
                    . ($s !== 'Avail' ? self::ablehnung((array)($status['abgelehnt'][$nr] ?? []), !empty($status['laeuft'])) : '')
                    . ($eigeneAdr !== '' && $eigeneAdr !== $gesehen ? '<dt>Eigene Adresse</dt><dd>' . $h($eigeneAdr) . ' <span class="muted">(im Netz des Telefons, z. B. hinter einem VPN-Router)</span></dd>' : '')
                    . '<dt>Gerät</dt><dd>' . ($mdJetzt !== '' ? $h($mdJetzt) : '<span class="muted">noch nicht erkannt</span>') . '</dd>'
                    . '<dt>Firmware</dt><dd>' . ($fwJetzt !== '' ? $h($fwJetzt) : '<span class="muted">noch nicht erkannt</span>') . '</dd>'
                    . '<dt>Zuletzt eingerichtet</dt><dd>' . ($ps && $ps['zeit'] > 0 ? $h((new \DateTimeImmutable('@' . $ps['zeit']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i')) . ' von ' . $h($ps['ip']) : '<span class="muted">noch nie</span>') . '</dd>' . self::einrichtenStand($cfg, (string)($n['mac'] ?? ''), $s === 'Avail') . '</dl>';
                $tabs = '';
                foreach (['telefon' => 'Telefon', 'tasten' => 'Tasten', 'technik' => 'Technik'] as $x => $name) {
                    $tabs .= '<a class="vg-tab" href="' . $bu . '&amp;tel=' . $h($nr) . ($x === 'telefon' ? '' : '&amp;r=' . $x) . '"' . ($x === $tr ? ' aria-current="page"' : '') . '>' . $name . '</a>';
                }
                $inhalt = '<p><a href="' . $bu . '">' . self::sym('zurueck') . ' Alle Telefone</a></p><h2>' . $h($nr . ' · ' . $n['name']) . ' ' . ($s === 'Avail' ? self::tag('ok', 'angemeldet') : self::tag('warn', 'nicht angemeldet')) . '</h2>'
                    . '<nav class="vg-reiter" aria-label="Telefon ' . $h($nr) . '">' . $tabs . '</nav>';
                if (($n['pc'] ?? '') !== '') {
                    // PC oder Mac als Telefon: gehört zum Arbeitsplatz, wird dort angelegt und entfernt (PcTelefon) – oder am Rechner selbst eingeschaltet (AgentTelefon)
                    $selbst = AgentTelefon::rechner()[(string)$n['pc']] ?? null;
                    $inhalt = '<p><a href="' . $bu . '">' . self::sym('zurueck') . ' Alle Telefone</a></p><h2>' . $h($nr . ' · ' . $n['name']) . ' ' . ($s === 'Avail' ? self::tag('ok', 'angemeldet') : self::tag('warn', 'nicht angemeldet')) . '</h2>'
                        . '<p class="muted">' . ($n['pc'] === PcTelefon::RESERVE ? 'Diese Nummer gehörte zu einem Rechner und ist frei. Der nächste Rechner, der ein Telefon wird, bekommt sie.'
                            : ($selbst ? 'Dieses Telefon ist ein Rechner. Es wurde dort am Praxisherz-Symbol eingeschaltet, am ' . $h(date('d.m.Y', $selbst['seit'])) . ', zuletzt benutzt am ' . $h(date('d.m.Y', $selbst['zuletzt'])) . '. Nach dem Entfernen kann es dort jederzeit wieder eingeschaltet werden.'
                                : 'Dieses Telefon ist ein Rechner. Festgelegt wird das unter Einrichtung → Arbeitsplätze.')) . '</p>'
                        . ($selbst ? '<form method="post"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="pc-selbst-weg"><input type="hidden" name="pc" value="' . $h((string)$n['pc']) . '">'
                            . '<button class="danger mit-icon" type="submit" data-loeschen="Rechner entfernen?" title="Der Rechner ist dann kein Telefon mehr">' . self::sym('loeschen') . 'Rechner entfernen</button></form>'
                            : '<p><a class="button secondary" href="/verwaltung/arbeitsplaetze#zuordnung">Zu den Arbeitsplätzen</a></p>')
                        . ($n['pc'] === PcTelefon::RESERVE ? '' : self::formular($csrf, 'nebenstelle-geraet', $telefonForm, 'Speichern', 'tf-form tf-schmal'));
                } elseif ($tr === 'telefon') {
                    // „Annehmen am PC“ (Tischtelefon): der Schalter geht nur an, wenn das Telefon beim Probeanruf wirklich abgenommen hat
                    $kann = Tischtelefon::annehmbar($n);
                    $inhalt .= self::formular($csrf, 'nebenstelle-geraet', $telefonForm, 'Speichern', 'tf-form tf-schmal')
                        . '<section class="tf-abstand" id="annehmen"><h3>Annehmen am PC</h3><p>' . ($kann ? self::tag('ok', 'an') . ' Klingelt dieses Telefon, gibt es am PC des Platzes „Annehmen“. Gesprochen wird am Telefon.'
                            : self::tag('off', 'aus') . ' Ablehnen und Auflegen gehen am PC immer. Für „Annehmen“ probiert Praxisherz aus, ob das Telefon mitmacht: Es klingelt einmal kurz. Bitte nicht abheben.') . '</p><div class="tf-knoepfe tf-links">'
                        . $aktion('annehmen-probe', $nr, $kann ? 'Noch einmal ausprobieren' : 'Ausprobieren und einschalten', $kann ? 'small secondary' : 'primary')
                        . ($kann ? $aktion('annehmen-aus', $nr, 'Ausschalten', 'small secondary') : '') . '</div></section>'
                        . '<form method="post"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="nebenstelle-loeschen"><input type="hidden" name="nummer" value="' . $h($nr) . '">'
                        . '<button class="danger mit-icon" type="submit" data-loeschen="Telefon ' . $h($nr) . ' löschen?">' . self::sym('loeschen') . 'Telefon löschen</button></form>';
                } elseif ($tr === 'tasten') {
                    $inhalt .= $erkl . self::formular($csrf, 'nebenstelle-tasten', $tasten, 'Tasten speichern', 'tf-form tf-breit');
                } else {
                    $inhalt .= '<div class="tf-telefon"><section>' . self::formular($csrf, 'nebenstelle-geraet', $geraet, 'Speichern', 'tf-form tf-schmal') . '</section>'
                        . '<section><h3>Zustand</h3>' . $zustand . '<div class="tf-knoepfe">'
                        . ($pv['aktiv'] && ($n['mac'] ?? '') !== '' ? $aktion('prov-erlauben', $nr, 'Einrichten erlauben', 'small secondary') : '')
                        . $aktion('zugang-zeigen', $nr, 'Zugang und Webmenü', 'small secondary')
                        . '<form method="post"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="telefon-neu"><input type="hidden" name="nummer" value="' . $h($nr) . '">'
                        . '<input type="hidden" name="neustart" value="0"><button class="small secondary" type="submit">Einstellungen neu laden</button></form>'
                        . $aktion('telefon-neu', $nr, 'Neu starten', 'small secondary', 'Telefon ' . $nr . ' holt seine Einstellungen neu und startet neu (etwa eine Minute nicht erreichbar). Weiter?')
                        . $aktion('passwort-neu', $nr, 'Neues Passwort', 'small secondary', 'Neues Passwort für ' . $nr . '? Das Telefon muss danach neu eingerichtet werden.')
                        . '</div>' . $zugangHtml . '</section></div>';
                }
            } elseif ($tab === 'geraete') {
                // ---- Liste: schlank, Klick öffnet das Telefon ----
                $zeilenHtml = $wartend = '';
                foreach ($cfg['nebenstellen'] as $n) {
                    $nr = (string)$n['nummer'];
                    $s = $status['telefone'][$nr] ?? '';
                    $ps = $provStand[(string)($n['mac'] ?? '')] ?? null;
                    // Neues oder zurückgesetztes Telefon hat vergeblich nach seinen Einstellungen gefragt: gleich hier erlauben
                    $mac = (string)($n['mac'] ?? '');
                    if ($pv['aktiv'] && $mac !== '' && $s !== 'Avail' && ($ab = Anlage::provAbgewiesen($mac)) !== null && Anlage::provRest($mac) === 0) {
                        $wartend .= '<div class="tf-offen"><p><strong>Telefon ' . $h($nr . ' · ' . $n['name']) . ' möchte eingerichtet werden</strong> (' . $h(date('H:i', $ab['zeit'])) . ' Uhr, Adresse ' . $h($ab['ip'])
                            . '). Ist das Ihr Gerät, erlauben Sie es und starten Sie das Telefon danach neu.</p>' . $aktion('prov-erlauben', $nr, 'Einrichten erlauben', 'primary') . '</div>';
                    }
                    $modell = Anlage::modellVon($n, $provStand);
                    $fwJetzt = (string)(($provStand['#' . $nr]['firmware'] ?? '') ?: ($ps['firmware'] ?? ''));
                    $port = (int)($n['port'] ?? 5060);
                    $unter = ($n['pc'] ?? '') === PcTelefon::RESERVE ? ['frei'] : (($n['pc'] ?? '') !== '' ? ['PC oder Mac', $s === 'Avail' ? 'angemeldet' : 'nicht angemeldet', $n['warteschlange'] ? 'klingelt mit' : 'klingelt nicht mit'] : array_filter([$modell !== '' ? $modell : 'Modell unbekannt', $s === 'Avail' ? 'angemeldet' : 'nicht angemeldet', $n['warteschlange'] ? 'klingelt mit' : 'klingelt nicht mit',
                        is_array($n['tasten'] ?? null) ? 'eigene Tasten' : '', $port === 5062 ? 'VPN' : ($port === 5063 ? 'verschlüsselt' : ''), ($n['mac'] ?? '') !== '' ? '' : 'ohne MAC-Adresse']));
                    $zeilenHtml .= '<a class="tf-eintrag" href="' . $bu . '&amp;tel=' . $h($nr) . '"><i class="tf-punkt' . ($s === 'Avail' ? ' an' : ' aus') . '" aria-hidden="true"></i><span><strong>' . $h($nr . ' · ' . $n['name']) . '</strong><small>'
                        . $h(implode(' · ', $unter)) . '</small></span><span class="ib" aria-hidden="true">' . self::sym('bearbeiten') . '</span></a>';
                }
                $inhalt = $cfg['nebenstellen']
                    ? $wartend . '<div class="tf-eintraege">' . $zeilenHtml . '</div>'
                        . '<div class="tf-knoepfe tf-links tf-abstand"><form method="post" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="telefon-neu"><input type="hidden" name="nummer" value="alle">'
                        . '<input type="hidden" name="neustart" value="0"><button class="small secondary" type="submit">Einstellungen aller Telefone neu laden</button></form> '
                        . '<form method="post" class="tf-inline" data-frage="Alle angemeldeten Telefone holen ihre Einstellungen neu und starten neu (je etwa eine Minute nicht erreichbar; Telefone im Gespräch werden ausgelassen). Weiter?">'
                        . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="telefon-neu"><input type="hidden" name="nummer" value="alle">'
                        . '<button class="small secondary" type="submit">Alle Telefone neu starten</button></form></div>'
                        . '<p class="muted">Neu laden genügt nach Änderungen an Tasten, Klingelton oder Namen und stört nicht. ' . self::hilfe('Neu starten ist nötig für Firmware und Port, oder wenn ein Telefon hängt. Telefone im Gespräch werden ausgelassen.') . '</p>'
                    : '<p class="leerstand">Es ist noch kein Telefon angelegt. Legen Sie das erste an.</p>';
                if (isset($_GET['neu']) || !$cfg['nebenstellen']) $inhalt = '<div class="tf-offen"><h3>Neue Telefone</h3>' . self::formular($csrf, 'nebenstellen-anlegen', self::feld('anzahl', 'Anzahl', '1', 'Nummern ab 201; jedes bekommt ein eigenes Passwort.', 'number', ' min="1" max="20"'), 'Anlegen', 'tf-form tf-schmal') . '</div>' . $inhalt;
            } elseif ($tab === 'alle') {
                // ---- Für alle Telefone: Tasten, Klingeltöne, Zeitserver ----
                $form = self::auswahl('klingelton_normal', 'Klingelton bei Anrufen aus der Warteschlange (Normal)', Anlage::KLINGELTOENE, (string)($cfg['klingelton']['normal'] ?? 'standard'))
                    . self::auswahl('klingelton_rot', 'Klingelton bei Anrufen aus ROT (Fachpersonal, rotes Telefon)', Anlage::KLINGELTOENE, (string)($cfg['klingelton']['rot'] ?? 'standard'))
                    . self::auswahl('weiterverbinden', 'Weiterverbinden (Taste „Transfer“ und Lampentaste im Gespräch)', Anlage::WEITERVERBINDEN, (string)($pv['weiterverbinden'] ?? 'angekuendigt'))
                    . self::auswahl('thema', 'Farbschema der Anzeige', Anlage::THEMEN, (string)($pv['thema'] ?? 'Dark'))
                    . self::auswahl('telefonbuch', 'Telefonbuch am Telefon (Taste „Verzeichnis“)', Anlage::TELEFONBUCH, (string)($pv['telefonbuch'] ?? 'fest'))
                    . self::auswahl('privat', 'Wenn ein Privatpatient anruft', Anlage::PRIVAT, (string)($pv['privat'] ?? 'aus'))
                    . self::feld('zeitserver', 'Zeitserver der Telefone', (string)($pv['zeitserver'] ?? ''), 'Leer = de.pool.ntp.org. Die Telefone stellen damit Uhrzeit und Datum (Anrufliste).', 'text', ' maxlength="253" placeholder="de.pool.ntp.org"');
                $inhalt = $erkl . self::formular($csrf, 'tasten-speichern', $liste . $zeilen((array)($cfg['tasten'] ?? [])), 'Tasten speichern', 'tf-form tf-breit')
                    . '<p class="muted">Eigene Tasten für ein einzelnes Telefon stellen Sie beim Telefon unter „Tasten“ ein' . ($eigeneZahl ? ' (' . $eigeneZahl . ' mit eigenen Tasten)' : '') . '.</p>';
                $danach = self::karte('toene', 'Klingeltöne, Anzeige und Telefonbuch', '', '<p class="muted">Gilt für Snom-Telefone mit automatischer Einrichtung. '
                    . self::hilfe('Das Telefon speichert kein Telefonbuch: Bei jeder Suche fragt es den Server und bekommt nur die Treffer. Patienten erscheinen erst ab drei Buchstaben, und nur, wenn Sie das hier einschalten. Interne Anrufe klingeln wie am Telefon eingestellt. Die Telefone übernehmen Änderungen beim nächsten Abruf oder sofort mit „Einstellungen aller Telefone neu laden“ (unter Telefone).') . '</p>'
                    . self::formular($csrf, 'telefone-alle', $form, 'Speichern', 'tf-form tf-schmal'));
            } elseif ($tab === 'firmware') {
            $fw = Anlage::firmwareListe();
            $modelle = array_values(array_unique(array_filter(array_map(fn($n) => Anlage::modellVon($n, $provStand), $cfg['nebenstellen']))));
            $inhalt = '';
            // Installierte Firmware je Telefon, dort wo man aktualisiert (Wunsch des Nutzers 20.12.2026): grün = aktuell, gelb = älter als die
            // bereitgestellte bzw. die neueste bei Snom gefundene Version.
            $neuBekannt = (array)Anlage::firmwareNeu()['modelle'];
            $zeilenFw = '';
            foreach ($cfg['nebenstellen'] as $n) {
                $nr = (string)$n['nummer'];
                $m = Anlage::modellVon($n, $provStand);
                $ist = (string)(($provStand['#' . $nr]['firmware'] ?? '') ?: ($provStand[(string)($n['mac'] ?? '')]['firmware'] ?? ''));
                $da = (string)($fw[$m]['version'] ?? '');
                if ($da === '' && isset($fw[$m]) && preg_match('/-([0-9]{1,3}(?:\.[0-9]{1,4}){2,4})-SIP/', (string)$fw[$m]['name'], $vm)) $da = $vm[1];
                $bei = is_array($neuBekannt[$m] ?? null) ? (string)($neuBekannt[$m]['version'] ?? '') : '';
                $soll = $da !== '' && ($bei === '' || version_compare($da, $bei, '>=')) ? $da : ($bei !== '' ? $bei : $da);
                $zustand = $ist === '' ? '<span class="muted">unbekannt (Telefon nicht angemeldet)</span>'
                    : $h($ist) . ' ' . ($soll === '' ? '' : (version_compare($ist, $soll, '>=') ? self::tag('ok', 'aktuell') : self::tag('warn', 'älter')));
                $zeilenFw .= '<tr><td><a href="' . $bu . '&amp;tel=' . $h($nr) . '"><strong>' . $h($nr) . '</strong> ' . $h($n['name']) . '</a></td><td data-was="Modell">' . ($m !== '' ? $h($m) : '<span class="muted">–</span>') . '</td><td data-was="Installiert">' . $zustand . '</td>'
                    . '<td data-was="Bereitgestellt">' . ($da !== '' ? $h($da) : ($m !== '' && isset($fw[$m]) ? 'Datei ohne Versionsangabe' : '<span class="muted">keine</span>')) . '</td><td data-was="Neueste bei Snom">' . ($bei !== '' ? $h($bei) : '<span class="muted">–</span>') . '</td></tr>';
            }
            if ($zeilenFw !== '') {
                $inhalt = '<table class="tf-tabelle tf-zustandstab tf-fw-stand"><tr><th>Telefon</th><th>Modell</th><th>Installiert</th><th>Bereitgestellt</th><th>Neueste bei Snom</th></tr>' . $zeilenFw . '</table>';
            }
            $inhalt .= self::formular($csrf, 'firmware-quelle', self::auswahl('firmware_direkt', 'Die Telefone holen die Firmware', ['' => 'vom Praxisherz-Server (zentral, auch ohne Internet am Telefon)', '1' => 'direkt bei Snom im Internet (nur für über einen Link geladene Firmware)'],
                ($pv['firmware_direkt'] ?? false) ? '1' : ''), 'Speichern', 'tf-form tf-schmal');
            $stand = $inhalt;
            $inhalt = '<div class="tf-firmware" data-tf-firmware="' . $h(tf_basis()) . '/firmware" data-csrf="' . $h($csrf) . '" data-teil="' . Anlage::FIRMWARE_TEIL . '" data-max="' . Anlage::FIRMWARE_MAX . '">'
                . '<p class="muted">Die Telefone installieren neue Firmware beim nächsten Start selbst. ' . self::hilfe('Die Datei laden Sie beim Hersteller für genau Ihr Modell herunter (Snom: Service → Firmware). Praxisherz legt sie auf dem Server ab; jedes Telefon mit diesem Modell bekommt ihre Adresse in seine Einstellungen und aktualisiert sich beim nächsten Start selbst. Das Modell steht beim Telefon unter „Technik“. Während der Aktualisierung das Telefon nicht vom Strom trennen.') . '</p>';
            if ($fw) {
                $inhalt .= '<table class="tf-tabelle tf-fw-dateien"><tr><th>Modell</th><th>Datei</th><th>Größe</th><th>Hochgeladen</th><th>Telefone</th><th></th></tr>';
                foreach ($fw as $m => $f) {
                    $zahl = count(array_filter($cfg['nebenstellen'], fn($n) => Anlage::modellVon($n, $provStand) === $m && ($n['mac'] ?? '') !== ''));
                    $inhalt .= '<tr><td><strong>' . $h($m) . '</strong></td><td>' . $h($f['name'] !== '' ? $f['name'] : $m . '.bin') . ($f['sha256'] !== '' ? '<br><small class="muted" title="Prüfsumme SHA-256: ' . $h($f['sha256']) . '">SHA-256 ' . $h(substr($f['sha256'], 0, 16)) . '…</small>' : '')
                        . '</td><td>' . number_format($f['groesse'] / 1048576, 1, ',', '.') . ' MB</td><td>' . $h(date('d.m.Y H:i', $f['zeit'])) . '</td><td>' . ($zahl > 0 ? $zahl : self::tag('warn', 'keines')) . '</td><td>'
                        . ($zahl > 0 ? '<form method="post" class="tf-inline" data-frage="Alle ' . $zahl . ' Telefone ' . $h($m) . ' holen jetzt ihre Einstellungen, installieren die Firmware und starten neu (einige Minuten nicht erreichbar; Telefone im Gespräch werden ausgelassen). Weiter?">'
                            . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="telefon-neu"><input type="hidden" name="nummer" value="modell:' . $h($m) . '">'
                            . '<button class="small secondary" type="submit">Jetzt installieren</button></form> ' : '')
                        . '<form method="post"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="firmware-loeschen"><input type="hidden" name="modell" value="' . $h($m) . '">'
                        . self::loeschKnopf('Firmware löschen', 'Firmware für ' . $m . ' löschen?') . '</form></td></tr>';
                }
                $inhalt .= '</table>';
            } else {
                $inhalt .= '<p class="muted leerstand">Noch keine Firmware hochgeladen.</p>';
            }
            $opt = '';
            foreach ($modelle as $m) $opt .= '<option value="' . $h($m) . '">';
            // Hinweis auf neuere Firmware (täglich geprüft; nur Hinweis, Laden per Knopf) und Laden über einen Link von snom.com
            $neu = Anlage::firmwareNeu();
            $hinweise = '';
            foreach ((array)$neu['modelle'] as $m => $x) {
                if (!is_array($x) || !preg_match('/^[A-Z][A-Z0-9]{1,9}$/D', (string)$m)) continue;
                $da = (string)($fw[$m]['version'] ?? '');
                if ($da !== '' && version_compare($da, (string)$x['version'], '>=')) continue;
                // ohne bereitgestellte Datei: kein Hinweis, wenn alle Telefone dieses Modells schon so neu sind
                $laufend = array_filter(Anlage::provStand(), fn($p) => $p['modell'] === $m && $p['firmware'] !== '');
                if ($da === '' && $laufend && !array_filter($laufend, fn($p) => version_compare($p['firmware'], (string)$x['version'], '<'))) continue;
                $hinweise .= '<li>' . self::tag('warn', 'neu') . ' <strong>' . $h((string)$m) . '</strong>: Firmware ' . $h((string)$x['version']) . ($da !== '' ? ' (bereitgestellt: ' . $h($da) . ')' : '')
                    . '<form method="post" class="tf-inline" data-frage="Firmware ' . $h((string)$x['version']) . ' für ' . $h((string)$m) . ' laden? Die Telefone installieren sie bei ihrem nächsten Abruf (einmal am Tag von selbst oder sofort mit „Jetzt installieren“). Ein Update kann schiefgehen – erst an einem Telefon ausprobieren.">'
                    . '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="firmware-link"><input type="hidden" name="url" value="' . $h((string)$x['url']) . '">'
                    . '<button class="small secondary" type="submit">Herunterladen</button></form></li>';
            }
            $inhalt .= ($hinweise !== '' ? '<ul class="tf-fw-neu">' . $hinweise . '</ul>' : '')
                . '<p class="muted">' . ((int)$neu['zeit'] > 0 ? 'Zuletzt nach neuer Firmware gesucht: ' . $h(date('d.m.Y H:i', (int)$neu['zeit'])) . '. ' : '') . $h((string)$neu['fehler']) . '</p>'
                . '<form method="post" class="tf-form tf-schmal"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="firmware-link">'
                . '<label>Link zur Firmware (snom.com)<input name="url" maxlength="400" placeholder="https://downloads.snom.com/fw/10.1.215.13/bin/snomD735-10.1.215.13-SIP-r.bin"></label>'
                . '<button class="primary" type="submit">Über Link laden</button></form>'
                . '<form method="post" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="firmware-pruefen"><button class="small secondary" type="submit">Jetzt nach neuer Firmware suchen</button></form>'
                . '<p class="muted">Oder die Datei selbst hochladen:</p>';
            $inhalt .= '<div class="tf-form tf-schmal"><label>Modell<input data-fw-modell list="tf-fw-modelle" maxlength="10" placeholder="z. B. D735" autocomplete="off"></label><datalist id="tf-fw-modelle">' . $opt . '</datalist>'
                . '<label>Firmware-Datei<input type="file" data-fw-datei></label><button type="button" class="secondary" data-fw-senden>Hochladen</button>'
                . '<progress class="progress" data-fw-balken max="100" value="0" hidden></progress><p class="muted" data-fw-stand role="status"></p></div>'
                . (!$pv['aktiv'] ? '<p class="muted">Ausgeliefert wird die Firmware erst, wenn die Telefone automatisch eingerichtet werden. <a href="' . $h(tf_basis()) . '/einstellungen?b=einrichtung">Einschalten</a></p>' : '') . '</div>';
            $danach = self::karte('firmware-laden', 'Neue Firmware laden', '', $inhalt);
            $inhalt = $stand;
            } else {
                // ---- Einrichtung: automatisch an/aus, Adresse für die Telefone ----
                $adresse = 'http://' . $server . ':8780/' . $pv['schluessel'] . '/{mac}.xml';
                $form = self::haken('aktiv', 'Telefone mit eingetragener MAC-Adresse automatisch einrichten (Snom)', (bool)$pv['aktiv'], 'Schaltet den Einrichtungsdienst (Port 8780) ein: Telefone mit eingetragener MAC-Adresse und der richtigen Adresse holen sich Benutzer, Passwort, Server und Namen selbst. Aus = Dienst liefert nichts und alle Einstellungsdateien werden gelöscht.');
            $inhalt = '<p class="muted">Ein Snom-Telefon holt sich beim Start seine Zugangsdaten selbst; dafür muss Port <code>8780</code> (TCP) in der <a href="/verwaltung/sicherheit?bereich=firewall">Firewall</a> für das Praxisnetz frei sein, nie für das Internet. '
                . self::hilfe('Zugangsdaten sind Benutzer, Passwort, Server und Anzeigename. Tragen Sie bei jedem Telefon unter „Technik“ die MAC-Adresse ein (steht auf dem Gerät und im Webmenü des Telefons) und geben Sie dem Telefon einmal die Adresse, die nach dem Einschalten hier steht. Der Dienst ist nur aus den Praxisnetzen erreichbar.') . '</p>'
                . self::formular($csrf, 'prov-speichern', $form, 'Speichern', 'tf-form tf-schmal');
            if ($pv['aktiv']) {
                $rest = Anlage::provRest();
                $erlauben = self::karte('erlauben', 'Einrichten erlauben', $rest > 0 ? self::tag('ok', 'noch ' . $rest . ' Min.') : self::tag('opt', 'aus'),
                    '<p class="muted">Neue und zurückgesetzte Telefone bekommen ihre Zugangsdaten nur, solange Sie es erlauben. Eingerichtete Telefone laufen immer weiter. '
                    . self::hilfe('Beim Eintragen einer MAC-Adresse, bei einem neuen Passwort und bei „Einstellungen neu laden“ erlaubt Praxisherz es von selbst für das betroffene Telefon. Geänderte Tasten, Töne und Namen holt ein eingerichtetes Telefon einmal am Tag und beim Neustart selbst ab, ohne Erlaubnis.') . '</p><div class="tf-knoepfe tf-links">'
                    . $aktion('prov-erlauben', 'alle', $rest > 0 ? 'Wieder ' . Anlage::PROV_MINUTEN . ' Minuten' : 'Alle Telefone ' . Anlage::PROV_MINUTEN . ' Minuten erlauben', $rest > 0 ? 'small secondary' : 'primary')
                    . (Anlage::provFenster() ? $aktion('prov-schliessen', '', 'Jetzt beenden', 'small secondary') : '') . '</div>');
                $danach = $erlauben . self::karte('adresse', 'Adresse für die Telefone', '', '<p><code>' . $h($adresse) . '</code></p>'
                    . '<p class="muted">Im Webmenü des Telefons als Adresse der Einstellungsdatei eintragen (Snom: Setup → Erweitert → Update → „Einstellungs-URL“, je nach Firmware leicht anders), '
                    . 'oder im DHCP-Server als Option 66. <code>{mac}</code> ersetzt das Telefon selbst. Die Adresse enthält einen geheimen Schlüssel: nicht weitergeben. '
                    . ($mitMac === 0 ? 'Noch bei keinem Telefon ist eine MAC-Adresse eingetragen.' : $mitMac . ' Telefon(e) mit MAC-Adresse.') . '</p>'
                    . '<form method="post" data-frage="Neuen Schlüssel vergeben? Die bisherige Adresse gilt dann nicht mehr; alle Telefone brauchen die neue Adresse."><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="prov-schluessel-neu"><button class="small secondary" type="submit">Neuen Schlüssel vergeben</button></form>');
            }
            }
            
        }
        // Die Bereiche „alle“, „firmware“ und „einrichtung“ sind eigene Reiter der Leiste; gebaut wird nur der gewählte
        $titelTab = ['geraete' => 'Telefone', 'alle' => 'Tasten für alle Telefone', 'firmware' => 'Firmware der Telefone', 'einrichtung' => 'Automatisch einrichten'][$tab];
        if ($tab !== 'geraete') $teile[$tab] = self::karte($tab, $titelTab, $tab === 'einrichtung' ? (($cfg['provisionierung']['aktiv'] ?? false) ? self::tag('ok', 'an') : self::tag('opt', 'aus')) : '', $inhalt) . $danach;
        else $teile['telefone'] = '<section class="card tf-bereich" id="telefone">' . ($gewaehlt !== null ? '' : '<div class="kartenkopf"><h2>Telefone ' . ($cfg['nebenstellen'] ? '' : self::tag('err', 'fehlt')) . '</h2>'
            . ($admin ? '<a class="ib haupt" href="' . $bu . '&amp;neu=1" title="Telefon anlegen" aria-label="Telefon anlegen">' . self::sym('plus') . '</a>' : '') . '</div>') . '<div class="tf-body">' . $inhalt . '</div></section>';

        if ($admin) {
            $nz = $cfg['netz'];
            $form = self::feld('lokal', 'Netz der Telefone', (string)$nz['lokal'], 'Netz, in dem die Telefone stehen, z. B. 192.0.2.0/24. Mehrere (z. B. Praxisnetz und VPN) mit Komma trennen.', 'text', '',
                'Die Adressbereiche, in denen die Telefone stehen (Schreibweise 192.0.2.0/24). Asterisk weiß damit, welche Telefone im eigenen Netz sind und keine Adressumsetzung (NAT) brauchen. '
                . 'Ohne diese Angabe kann sich kein Telefon anmelden. Mehrere Netze, z. B. Praxisnetz und VPN, mit Komma trennen.')
                . self::feld('erlaubt', 'Anmelden erlaubt aus', (string)$nz['erlaubt'], 'Leer = nur aus dem Netz der Telefone. Mehrere mit Komma trennen. Bei Telefonen über VPN auch das Netz eintragen, aus dem sich das Telefon meldet (steht in dessen Anmeldung als Adresse). 0.0.0.0/0 nur mit VPN oder zusätzlichem Schutz.', 'text', '',
                'Aus welchen Adressbereichen sich Telefone anmelden dürfen. Geprüft werden die Absenderadresse der Anmeldung und die Adresse, die das Telefon als Kontakt angibt; beide müssen in einem dieser Netze liegen. '
                . 'Leer = nur das Netz der Telefone. Läuft ein Telefon über VPN, nennt es oft die Adresse seines eigenen Heimnetzes (z. B. 198.51.100.x) als Kontakt: Dieses Netz muss dann hier mit eingetragen werden. '
                . '0.0.0.0/0 erlaubt jeden und ist nur mit VPN oder anderem Schutz sinnvoll. Mehrere Netze mit Komma trennen.')
                . self::feld('extern', 'Öffentliche Adresse (nur bei Bedarf)', (string)$nz['extern'], 'Für Anbieter, die ohne sie keinen Ton haben (z. B. praxis.example.org).', 'text', '',
                'Name oder Adresse, unter der die Anlage aus dem Internet erreichbar ist. Nur nötig, wenn der Anbieter sonst keinen Ton liefert (Telefonanlage hinter einem Router mit Adressumsetzung). Im Praxisnetz allein leer lassen.');
            $teile['netz'] = self::karte('netz', 'Netz', $nz['lokal'] !== '' ? self::tag('ok', $nz['lokal']) : self::tag('warn', 'offen'), self::formular($csrf, 'netz-speichern', $form, 'Netz speichern')
                . '<p class="muted">In der <a href="/verwaltung/sicherheit?bereich=firewall">Firewall</a> die Einträge „Telefon: …“ freischalten (Telefone 5060/UDP aus dem Praxisnetz, Anbieter 5070/UDP und Sprache 12000–12999/UDP von überall).</p>');
            $teile['verzeichnis'] = self::verzeichnisFold($csrf, self::$t2med);
            $teile['anrufakte'] = self::anrufakteFold($csrf);
            $teile['ausfall'] = self::ausfallKarte($csrf);
            $teile['ki'] = self::kiKarte($csrf);
            $teile['live'] = self::liveKarte($csrf);
        }
        $b = self::$bereich;
        if ($leitung !== null) $b = 'leitungen';
        if ($zugang !== null) $b = 'telefone';
        if (!isset($teile[$b])) $b = 'telefone';
        return $o . self::einstAuf('/einstellungen', $b) . $teile[$b] . self::einstZu() . '</div>';
    }

    /** „Ausfall melden“: Fällt das Telefon aus, auf Wunsch zusätzlich zur roten Zeile der Startseite eine E-Mail oder SMS (Stoerung::melden). */
    private static function ausfallKarte(string $csrf): string {
        $k = tf_modul();
        $e = Stoerung::einstellung();
        $da = $k->nachrichtenBereit();
        $fehlt = static fn(bool $gut, string $was, string $v): string => $gut ? '' : '<p class="muted">' . $was . ' ist noch nicht eingerichtet. <a href="/verwaltung/verbindungen?v=' . $v . '">Einrichten</a></p>';
        $form = self::haken('an', 'Bei Ausfall zusätzlich benachrichtigen', $e['an'], 'Auf der Startseite steht ein Ausfall immer. Hier kommt auf Wunsch eine Nachricht dazu: nach zwei Minuten Dauer, bei einem langen Ausfall alle vier Stunden noch einmal.')
            . self::feld('mail', 'E-Mail an', $e['mail'], '', 'email') . $fehlt($da['mail'], 'E-Mail', 'mail')
            . self::feld('handy', 'SMS an', $e['handy'], '', 'tel') . $fehlt($da['sms'], 'SMS', 'sms')
            . self::auswahl('immer', 'Wann', ['0' => 'Zu den Sprechzeiten und eine Stunde davor', '1' => 'Immer, auch nachts und am Wochenende'], $e['immer'] ? '1' : '0');
        $o = self::formular($csrf, 'ausfall-speichern', $form, 'Speichern', 'tf-form tf-schmal');
        if ($e['mail'] !== '' || $e['handy'] !== '') $o .= '<form method="post"><input type="hidden" name="praxisherz-csrf" value="' . tf_h($csrf) . '"><input type="hidden" name="aktion" value="ausfall-probe"><button class="secondary" type="submit">Probe schicken</button></form>';
        foreach (Stoerung::letzte($k) as $art => $n) {
            $o .= '<p>' . ($art === 'mail' ? 'Letzte E-Mail' : 'Letzte SMS') . ' ' . tf_h(date('d.m. H:i', $n['zeit'])) . ' ' . match ($n['stand']) { 'gesendet' => self::tag('ok', 'verschickt'), 'fehler' => self::tag('err', 'nicht verschickt'), 'wartet' => self::tag('warn', 'unterwegs'), default => '' }
                . ($n['stand'] === 'fehler' && $n['meldung'] !== '' ? ' ' . tf_h($n['meldung']) : '') . '</p>';
        }
        return self::karte('ausfall', 'Ausfall melden', $e['an'] ? self::tag('ok', 'an') : self::tag('opt', 'aus'), $o
            . '<p class="muted">Ist das Internet der Praxis ausgefallen, kann Praxisherz auch keine E-Mail und keine SMS schicken. Die Nachricht nennt nie Patienten.</p>');
    }

    /** Übersicht: was nicht stimmt oder fehlt, je mit direktem Weg; sonst ein Satz. Am Handy steht darüber die Liste aller Bereiche. */
    private static function uebersichtKarte(): string {
        $h = 'tf_h';
        $o = '<section class="card tf-bereich" id="uebersicht"><h2>Übersicht</h2>';
        if (!self::$stoerungen) return $o . '<p>' . self::tag('ok', 'alles in Ordnung') . ' Die Anlage läuft, Leitungen und Telefone sind angemeldet.</p></section>';
        $o .= '<div class="tf-eintraege">';
        foreach (self::$stoerungen as $s) {
            $o .= '<div class="tf-eintrag"><i class="einst-pkt ' . ($s['farbe'] === 'rot' ? 'rot' : 'gelb') . '" title="' . ($s['farbe'] === 'rot' ? 'Störung' : 'noch offen') . '"></i><span>' . $h($s['text']) . '</span><a class="button small secondary" href="' . $h($s['ziel']) . '">' . $h($s['knopf']) . '</a></div>';
        }
        return $o . '</div></section>';
    }

    /** Zeile „Einrichten“ im Zustand eines Telefons: erlaubt mit Restzeit, Änderung wartet, vergeblich gefragt. */
    private static function einrichtenStand(array $cfg, string $mac, bool $angemeldet): string {
        if (!($cfg['provisionierung']['aktiv'] ?? false) || $mac === '') return '';
        $rest = Anlage::provRest($mac);
        $ab = $angemeldet ? null : Anlage::provAbgewiesen($mac);
        $t = $rest > 0 ? self::tag('ok', 'erlaubt, noch ' . $rest . ' Min.') . ' <span class="muted">Telefon jetzt neu starten.</span>'
            : ($ab !== null ? self::tag('warn', 'wartet auf Erlaubnis') . ' <span class="muted">Gefragt um ' . tf_h(date('H:i', $ab['zeit'])) . ' Uhr von ' . tf_h($ab['ip']) . '.</span>'
            : (Anlage::provAusstehend($cfg, $mac) && Anlage::provAbgewiesen($mac) !== null ? self::tag('warn', 'Änderung noch nicht abgeholt') . ' <span class="muted">Das Telefon hat eine neue Adresse im Netz. Bitte einmal „Einstellungen neu laden“ klicken.</span>'
            : (Anlage::provAusstehend($cfg, $mac) ? self::tag('opt', 'Änderung noch nicht abgeholt') . ' <span class="muted">Das Telefon holt sie heute noch selbst, sofort mit „Einstellungen neu laden“.</span>'
            : '<span class="muted">nicht erlaubt; das eingerichtete Telefon läuft weiter</span>')));
        return '<dt>Einrichten</dt><dd>' . $t . '</dd>';
    }
}
