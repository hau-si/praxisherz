<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/** Seiten des Moduls (Entwurf A vom 01.12.2026: Liste links, Antworten und „Neuen Fragebogen schicken“ rechts). Alle Texte maskiert. */
final class Ansicht {
    public const MELDUNGEN = [
        'kontakt-geklaert' => 'Übernommen. Kontakt und Einwilligungen gehen ins Verzeichnis.', 'fest-an' => 'Fester Link eingeschaltet.', 'fest-aus' => 'Fester Link ausgeschaltet. Mit derselben Adresse lässt er sich wieder einschalten.', 'zugeordnet' => 'Zugeordnet. Der Fragebogen steht jetzt unter „Ausgefüllt“.', 'zugeordnet-ohne' => 'Zugeordnet. E-Mail, Handynummer und Einwilligungen wurden nicht übernommen, weil sie nicht mit dem Verzeichnis übereinstimmen.', 'fest-nein' => 'Dieser Patient wird dafür nicht mehr vorgeschlagen.',
        'eingeladen' => 'Einladung angelegt.', 'zurueckgenommen' => 'Zurückgenommen: Es wurde nichts verschickt.', 'gesendet' => 'Link verschickt.', 'geb-neu' => 'Geburtsdatum geändert. Der Link ist derselbe und öffnet sich ab jetzt mit dem neuen Datum.', 'geb-neu-alt' => 'Geburtsdatum geändert. Der Link ist derselbe; mit dem neuen Datum wird nach dem Ausfüllen verglichen.', 'zurueck' => 'Einladung zurückgezogen; der Link gilt nicht mehr.', 'weg' => 'Fragebogen gelöscht.',
        'versand-gemeldet' => 'Dem Rechnungsversand der Kasse erneut gemeldet.', 'frei' => 'Freigegeben. Der Fragebogen kann jetzt abgelegt werden.', 'abgelegt' => 'Als PDF in der T2med-Akte abgelegt.', 'abgelegt-weg' => 'An T2med übergeben. Auf welchem Weg, steht am abgelegten Bogen.', 'abgleich' => 'Mit dem Briefkasten abgeglichen.',
        'bogen' => 'Übernommen. Neue Einladungen verwenden ab jetzt diese Fassung.', 'entwurf-weg' => 'Entwurf verworfen.', 'bogen-kopie' => 'Kopie angelegt (noch ausgeschaltet).', 'bogen-weg' => 'Fragebogen gelöscht.', 'einst' => 'Einstellungen gespeichert.', 'bk' => 'Briefkasten verbunden.', 'bk-weg' => 'Verbindung zum Briefkasten getrennt. Dort liegt nichts mehr.', 'bk-weg-rest' => 'Verbindung getrennt. Der Briefkasten war nicht erreichbar, dort liegt vielleicht noch etwas. Bitte löschen Sie ihn auf dem Webspace.', 'bk-echt' => 'Der Briefkasten stimmt mit der erwarteten Version überein.', 'bk-bestaetigt' => 'Bestätigt. Der Hinweis zur Veränderung ist beendet.',
        'import' => 'Fragebogen übernommen.', 'ki' => 'Entwurf der KI gespeichert – noch ausgeschaltet. Bitte prüfen und dann einschalten.', 'abgelegt-mehr' => 'Als PDF in der T2med-Akte abgelegt; Akteneintrag bzw. Kontaktdaten übernommen.',
        'uebersetzt' => 'Freitexte übersetzt (maschinell, auf diesem Server).', 'nichts-zu-uebersetzen' => 'Es gibt keine Freitexte zum Übersetzen.',
        'muster' => 'Neue Muster hinzugefügt (ausgeschaltet; bitte prüfen und einschalten).', 'muster-da' => 'Nichts Neues: Alle mitgelieferten Muster sind schon in der neuesten Fassung da.',
        'muster-weg' => 'Unbenutzte neue Muster gelöscht.', 'muster-keine' => 'Es gibt keine unbenutzten neuen Muster mehr.', 'sprache-deepl' => 'Mit DeepL übersetzt. Bitte prüfen und bei Bedarf verbessern.',
        'anlage-abgelegt' => 'Dokument als eigene PDF in der T2med-Akte abgelegt.', 'anlage-abgelegt-weg' => 'Dokument an T2med übergeben, ohne Aufruf aus der Akte (Device Flow oder GDT). Bitte in der Akte kurz nachsehen.',
        'anlage-name' => 'Bezeichnung geändert.', 'anlage-verworfen' => 'Erledigt. Das Dokument ist gelöscht.', 'anlage-nein' => 'Vermerkt. Sie können das Dokument jetzt noch einmal ablegen.', 'anlage-ja' => 'Vermerkt. Das Dokument steht in der T2med-Akte.',
        'abgelegt-dokumente' => 'Fragebogen in der T2med-Akte abgelegt. Der Patient hat Dokumente mitgeschickt: Bitte unten ansehen und ablegen.',
        'patient-gewaehlt' => 'Patient gewählt. Seine Angaben zu Vorarzt und Vorsorge gehen an die Auswertung.',
        'vorsorge-nein' => 'In Ordnung, der Hinweis kommt bei diesem Fragebogen nicht mehr. Die Fragen finden Sie beim Bearbeiten weiter unter „+“.',
        'vorsorge' => 'Die Fragen „Vorarzt und Vorsorge“ sind eingesetzt und gelten ab dem nächsten Verschicken. Bitte einmal ansehen; Sie können sie ändern wie jede andere Frage.',
        'sprache' => 'Sprachfassung gespeichert.', 'sprache-weg' => 'Sprachfassung gelöscht.',
        'archiviert' => 'Ins Archiv gelegt.', 'zurueckgeholt' => 'Aus dem Archiv zurückgeholt.', 'gedruckt' => 'Der QR-Code wird auf dem Bondrucker gedruckt.',
        'pad-weg' => 'Der QR-Code wird vom Pad genommen.', 'warn-gesehen' => 'Warnzeichen als gesehen vermerkt.', 'warn-zurueck' => 'Zurückgenommen: Das Warnzeichen steht wieder ganz oben.',
        'tablet' => 'Der Fragebogen erscheint gleich auf dem Tablet. Der Patient tippt dort sein Geburtsdatum ein und füllt ihn aus.',
        'tablet-fern' => 'Der Fragebogen liegt für das Tablet bereit. Das Tablet hat sich zuletzt aber nicht gemeldet – bitte prüfen, ob es eingeschaltet ist und die Tablet-Seite zeigt.',
        'tablet-weg' => 'Der Fragebogen wird vom Tablet genommen.', 'tablet-neu' => 'Tablet angelegt. Bitte jetzt mit dem Tablet den QR-Code scannen.',
        'tablet-name' => 'Name des Tablets geändert.', 'tablet-koppeln' => 'Neuer QR-Code erzeugt. Der bisherige gilt nicht mehr.', 'tablet-geloescht' => 'Tablet entfernt.',
        'bewertung' => 'Bewertung gespeichert.', 'bewertung-weg' => 'Bewertung entfernt.',
        'kontakt-frage' => 'Als PDF in der T2med-Akte abgelegt. Der Patient hat andere Kontaktdaten angegeben – bitte unten entscheiden.',
        'kontakt-ja' => 'Telefonnummer bzw. E-Mail-Adresse in T2med ersetzt.', 'kontakt-zusatz' => 'Telefonnummer bzw. E-Mail-Adresse in T2med zusätzlich eingetragen.', 'kontakt-nein' => 'Die neuen Kontaktdaten stehen als Akteneintrag in T2med; die Patientendaten bleiben unverändert.',
        'kontakt-geaendert' => 'In T2med steht etwas anderes, als hier angezeigt war. Bitte unten noch einmal entscheiden.', 'nachgesehen' => 'Vermerkt. Der Bogen steht vollständig in der T2med-Akte.',
        'kontakt-spaeter' => 'Wahl gemerkt. Praxisherz führt sie aus, sobald der Patient in T2med mit „Fragebogen“ geöffnet wird.',
        'pad' => 'Der QR-Code erscheint gleich auf dem Unterschriftenpad. Der Patient scannt ihn mit dem Handy und tippt am Pad auf „Fertig“.',
        'score' => 'Score gespeichert.', 'score-weg' => 'Score gelöscht.', 'score-an' => 'Score eingeschaltet. Er steht jetzt unter „Scores“ zur Auswahl.', 'score-aus' => 'Score ausgeschaltet.', 'bogen-an' => 'Fragebogen eingeschaltet. Er kann jetzt ausgegeben werden.', 'bogen-aus' => 'Fragebogen ausgeschaltet.',
        'score-import' => 'Score übernommen. Er ist noch ausgeschaltet: bitte Formeln und Stufen prüfen (Stift → „Ausprobieren“) und dann einschalten.',
        'scores-import' => 'Scores übernommen. Sie sind noch ausgeschaltet: bitte jeden prüfen (Stift → „Ausprobieren“) und dann einschalten.',
    ];
    private const OHNE_PAD = 'Kein Unterschriftenpad eingerichtet (Signatur → Einstellungen → Unterschriftenpads)';
    /** Pfad → [Knopftext, Symbol, Recht]; Einstellungen zuletzt. */
    public const SEITEN = ['/' => ['Start', 'start', 'start'], '/scores' => ['Scores', 'statistik', 'scores'], '/vorlagen' => ['Vorlagen', 'dok', 'vorlagen'], '/bewertung' => ['Bewertung', 'stimmung', 'bewertung'], '/einstellungen' => ['Einstellungen', 'zahn', 'admin']];
    /** Eigene Namen → gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3); gleiche Bedeutung = gleiches Symbol in allen Modulen. */
    private const SYMBOLE = ['liste' => 'liste', 'dok' => 'pdf', 'zahn' => 'einstellungen', 'dreh' => 'aktualisieren', 'druck' => 'drucken', 'sms' => 'sms', 'mail' => 'mail', 'auge' => 'ansehen', 'hoch' => 'hoch', 'muell' => 'loeschen', 'plus' => 'plus', 'stift' => 'bearbeiten', 'haken' => 'haken', 'zurueck' => 'rueckgaengig', 'export' => 'export', 'sprache' => 'sprache', 'import' => 'import', 'archiv' => 'archiv', 'pad' => 'pad', 'bild' => 'qr', 'stern' => 'stern', 'tablet' => 'bildschirm', 'statistik' => 'statistik'];

    public static string $csrf = '';
    /** @var array{start:bool,einladen:bool,lesen:bool,loeschen:bool,vorlagen:bool,bewertung:bool,scores:bool,admin:bool,warnzeichen:bool} */
    public static array $r = ['start' => true, 'einladen' => false, 'lesen' => false, 'loeschen' => false, 'vorlagen' => false, 'bewertung' => false, 'scores' => false, 'admin' => false, 'warnzeichen' => false];
    /** Tablets der Praxis (Tablets::liste()), für die Knöpfe „Ans Tablet“. */
    public static array $tablets = [];
    /** Bondrucker zugeordnet (Einrichtung → Drucker)? */
    public static bool $bon = false;
    /** Name des Bondruckers an diesem PC (' auf „Bon-2“'), sobald es mehrere gibt. */
    public static string $bonAm = '';
    /** Mindestens ein Unterschriftenpad im Modul Signatur eingerichtet? */
    public static bool $pad = false;
    /** Lokale Übersetzung (LibreTranslate) eingerichtet? */
    public static bool $lokal = false;
    /** DeepL eingerichtet? */
    public static bool $deepl = false;

    public static function kopf(string $base, string $csrf): string {
        $v = self::pruefwert(...);
        return '<meta name="praxisherz-csrf" content="' . fb_h($csrf) . '"><link rel="stylesheet" href="' . fb_h($base) . '/assets/fragebogen.css' . $v('fragebogen.css') . '">'
            . '<link rel="stylesheet" href="' . fb_h($base) . '/assets/scores.css' . $v('scores.css') . '">'
            . '<script src="' . fb_h($base) . '/assets/bausteine.js' . $v('bausteine.js') . '" defer></script>'
            . '<script src="' . fb_h($base) . '/assets/fragebogen.js' . $v('fragebogen.js') . '" defer></script>'
            . '<script src="' . fb_h($base) . '/assets/geri.js' . $v('geri.js') . '" defer></script>'
            . '<script src="' . fb_h($base) . '/assets/scores.js' . $v('scores.js') . '" defer></script>';
    }

    /** Hilfe-Knopf „?“ der Basis (PraxisherzModul::hilfe, core_api 3): lange Erklärung erst auf Klick. */
    private static function pruefwert(string $datei): string { return '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $datei), 0, 8); }

    /** Patientenansicht im Editor: Seite und Programm wie im Briefkasten (Kopien patient.js und patient.css, scripts/briefkasten-soll.py); den Bogen schickt der Editor. */
    public static function vorschauSeite(string $base): string {
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>So sieht es der Patient</title><link rel="stylesheet" href="' . fb_h($base . '/assets/patient.css' . self::pruefwert('patient.css'))
            . '"><script src="' . fb_h($base . '/assets/patient.js' . self::pruefwert('patient.js')) . '" defer></script></head><body><main id="fb" data-vorschau aria-live="polite"><p class="laden">Wird geladen …</p></main></body></html>';
    }

    public static function hilfe(string $text): string { fb_modul(); return \PraxisherzModul::hilfe($text); }

    /** Knopf „Mit KI“ (Assistent der Basis, core.js): $art '' = Fragebogen, score = Score. */
    public static function kiKnopf(string $art, string $titel, string $platz): string {
        return '<button type="button" class="button secondary mit-icon" data-ki-entwurf="' . fb_h(fb_basis() . '/ki-entwurf' . ($art !== '' ? '?art=' . $art : '')) . '" data-ki-csrf="' . fb_h(self::$csrf)
            . '" data-ki-ziel=".fb-werkzeuge" data-ki-titel="' . fb_h($titel) . '" data-ki-platz="' . fb_h($platz) . '">' . self::ico('ki') . 'Mit KI</button>';
    }

    public static function ico(string $name): string {
        fb_modul();
        return \PraxisherzModul::symbol(self::SYMBOLE[$name] ?? $name);
    }
    /** Symbol eines Fragebogens in seiner Farbe (Entwurf C): in Kacheln, Liste der Einladungen und Vorlagen. */
    public static function bogenSymbol(array $aussehen, string $klasse = ''): string {
        return '<span class="fb-sym' . ($aussehen['farbe'] > 0 ? ' pf-' . $aussehen['farbe'] : '') . ($klasse !== '' ? ' ' . $klasse : '') . '" aria-hidden="true">'
            . self::ico($aussehen['symbol']) . '</span>';
    }

    /** Kennt die Basis dieses Symbol? (ältere Basis: neue Symbole fehlen und werden nicht angeboten) */
    private static function symbolDa(string $name): bool {
        return !str_ends_with(self::ico($name), 'aria-hidden="true"></svg>');
    }

    /** Aussehen je Bogen-ID für die Liste der Einladungen. */
    private static ?array $aussehen = null;
    private static function aussehenVon(int $bogenId): array {
        if (self::$aussehen === null) {
            self::$aussehen = [];
            foreach (Boegen::alle() as $b) self::$aussehen[$b['id']] = Boegen::aussehen($b);
        }
        return self::$aussehen[$bogenId] ?? ['symbol' => Boegen::SYMBOL_VORGABE, 'farbe' => 0];
    }

    public static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null);
        return fb_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }
    /** Schiebeschalter „eingeschaltet/aus“ für eine Zeile der Vorlagenlisten (Fragebögen und Scores); schaltet sofort um. */
    public static function schalter(string $aktion, int $id, bool $an, string $titel): string {
        $was = '„' . $titel . '“ ' . ($an ? 'ausschalten' : 'einschalten');
        return self::form($aktion, ['id' => $id, 'an' => $an ? '0' : '1'], 'fb-schaltform') . '<button class="schalter' . ($an ? ' an' : '') . '" role="switch" aria-checked="' . ($an ? 'true' : 'false')
            . '" title="' . fb_h($was) . '" aria-label="' . fb_h($was) . '"></button><span class="fb-schaltwort" aria-hidden="true">' . ($an ? 'an' : 'aus') . '</span></form>';
    }

    public static function form(string $aktion, array $felder = [], string $klasse = '', string $ziel = ''): string {
        $o = '<form method="post"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($ziel !== '' ? ' action="' . fb_h($ziel) . '"' : '') . '><input type="hidden" name="praxisherz-csrf" value="' . fb_h(self::$csrf)
            . '"><input type="hidden" name="aktion" value="' . fb_h($aktion) . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . fb_h((string)$k) . '" value="' . fb_h((string)$w) . '">';
        return $o;
    }
    private static function ib(string $symbol, string $titel, string $klasse = '', string $extra = ''): string {
        return '<button class="ib' . ($klasse !== '' ? ' ' . $klasse : '') . '" type="submit" title="' . fb_h($titel) . '" aria-label="' . fb_h($titel) . '"' . $extra . '>' . self::ico($symbol) . '</button>';
    }
    public static function tag(string $text, string $art = ''): string { return '<span class="tag' . ($art !== '' ? ' ' . $art : '') . '">' . fb_h($text) . '</span>'; }
    private static function datum(string $iso): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $iso) ? substr($iso, 8, 2) . '.' . substr($iso, 5, 2) . '.' . substr($iso, 0, 4) : ''; }
    public static function wann(int $t): string {
        if ($t <= 0) return '';
        $tag = date('Y-m-d', $t);
        return ($tag === date('Y-m-d') ? 'heute' : ($tag === date('Y-m-d', time() - 86400) ? 'gestern' : date(date('Y', $t) === date('Y') ? 'd.m.' : 'd.m.Y', $t))) . ' ' . date('H:i', $t);
    }

    public static function meldung(?string $ok, ?string $fehler): string {
        if ($fehler !== null && $fehler !== '') return '<p class="error" role="alert">' . fb_h($fehler) . '</p>';
        // „…-weiter“: der nächste Bogen ist schon offen; die Bestätigung bleibt darüber stehen (kein p.notice, das core.js in die Karte rückt)
        if ($ok !== null && str_ends_with($ok, '-weiter') && isset(self::MELDUNGEN[$vor = substr($ok, 0, -7)])) return '<div class="notice fb-weiter" role="status" data-stelle-neu>' . fb_h(self::MELDUNGEN[$vor]) . ' Hier ist der nächste ausgefüllte Fragebogen.</div>';
        return $ok !== null && isset(self::MELDUNGEN[$ok]) ? '<p class="notice" role="status">' . fb_h(self::MELDUNGEN[$ok]) . '</p>' : '';
    }

    /** Gleich nach dem Verschicken per SMS oder E-Mail: „Rückgängig“ für ein paar Sekunden (core.js zählt herunter); '' = nichts zurückzunehmen. */
    public static function rueck(\PraxisherzModul $k, string $id): string {
        $e = Einladungen::eins($id);
        $rest = $e ? Einladungen::rueckRest($k, $e) : 0;
        return $rest > 0 ? $k->rueckLeiste($rest, self::u('/'), ['praxisherz-csrf' => self::$csrf, 'aktion' => 'senden-zurueck', 'id' => $id], 'Fragebogen wird gleich verschickt.') : '';
    }

    public static function kopfzeile(string $route, int $zahl = 0, string $titel = 'Fragebogen'): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Fragebogen</p><h1>' . fb_h($titel) . '</h1></div><nav class="start-tools" aria-label="Fragebogen">';
        foreach (self::SEITEN as $pfad => [$text, $symbol, $recht]) {
            if (!self::$r[$recht]) continue;
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . fb_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . fb_h($text)
                . ($pfad === '/' && $zahl > 0 ? '<span class="zaehler">' . $zahl . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    // ---- Startseite --------------------------------------------------------------------------------------------------------

    private static function zeile(array $e, bool $aktiv, string $reiter, ?array $treffer = null): string {
        if ($reiter === 'ohne') return self::zeileOhne($e, $aktiv, $treffer);
        $farbe = match ($e['status']) { 'ausgefuellt' => (int)$e['geb_ok'] === 0 ? 'rot' : 'blau', 'neu', 'offen' => 'gelb', 'abgelegt' => 'gruen', default => 'grau' };
        // Marken nur, wo etwas zu tun ist; den normalen Stand sagen schon Reiter und Zeitangabe.
        $wege = implode(', ', array_map(static fn($w) => ['qr' => 'QR-Code', 'pad' => 'Pad', 'sms' => 'SMS', 'email' => 'E-Mail', 'tablet' => 'Tablet'][$w] ?? $w, array_filter(explode(',', (string)$e['wege']))));
        $klaeren = !empty($e['klaeren']) ? self::tag('Kontakt prüfen', 'warn') : '';
        if (($n = (int)($e['dokumente'] ?? 0)) > 0) $klaeren .= self::tag($n === 1 ? '1 Dokument prüfen' : $n . ' Dokumente prüfen', 'warn');
        $marken = match ($e['status']) {
            'ausgefuellt' => ((int)$e['geb_ok'] === 0 ? (Einladungen::gebFehlte($e) ? self::tag('Geb.-Datum prüfen', 'warn') : self::tag('Geb.-Datum falsch', 'err')) : '') . (($e['auto_fehler'] ?? '') !== '' ? self::tag('T2med-Fehler', 'err') : '') . $klaeren,
            'neu' => self::tag('wird übertragen', 'warn'),
            'abgelegt' => (int)($e['unklar'] ?? 0) > 0 ? self::tag('In T2med nachsehen', 'err') : (empty($e['klaeren']) && ($e['kontakt_offen'] ?? '') !== '' ? self::tag('Kontakt prüfen', 'warn') : '') . $klaeren,
            default => '',
        };
        $zeit = match ($e['status']) {
            'ausgefuellt' => self::wann((int)$e['ausgefuellt']) . ' ausgefüllt',
            'abgelegt' => 'abgelegt ' . self::wann((int)$e['abgelegt']),
            'neu', 'offen' => 'verschickt ' . self::wann((int)$e['erstellt']) . ($wege !== '' ? ' · ' . $wege : '') . ' · gilt bis ' . date('d.m.', (int)$e['ablauf']),
            'zurueckgezogen' => 'zurückgezogen · galt bis ' . date('d.m.Y', (int)$e['ablauf']),
            default => 'abgelaufen am ' . date('d.m.Y', (int)$e['ablauf']),
        };
        $wert = $e['punkte'] !== null ? (int)$e['punkte'] . ' Pkt.' : '';
        return '<div class="vg-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" data-suche="' . fb_h(mb_strtolower($e['name'] . ' ' . $e['titel'])) . '" data-bogen="' . fb_h($e['titel']) . '">'
            . '<a class="vg-zeile-kopf" href="' . fb_h(self::u('/', ['reiter' => $reiter, 'id' => $e['id']])) . '"' . ($aktiv ? ' aria-current="true"' : '') . '><span><strong>' . fb_h($e['anzeige'] ?? $e['name']) . '</strong><small>' . self::bogenSymbol(self::aussehenVon((int)$e['bogen_id']), 'klein') . fb_h($e['titel']) . '</small>' . (($e['pid'] ?? '') !== '' ? ' ' . \PraxisherzModul::t2medMarke() : '') . '</span>'
            . ($wert !== '' ? '<span class="vg-wert">' . fb_h($wert) . '</span>' : '') . '</a>' . ($marken !== '' ? '<div class="vg-marken">' . $marken . '</div>' : '') . '<div class="vg-fuss"><small>' . fb_h($zeit) . '</small>'
            . self::zeilenKnoepfe($e, $reiter) . '</div></div>';
    }

    /** Zeile unter „Ohne Patient“ (über einen festen Link ausgefüllt): was die Person sagt und ob es genau einen passenden Patienten gibt. */
    private static function zeileOhne(array $e, bool $aktiv, ?array $treffer): string {
        $neu = (json_decode((string)$e['fest'], true)['neu'] ?? false) === true;
        $ziel = fb_h(self::u('/', ['reiter' => 'ohne', 'id' => $e['id']]));
        $marke = $treffer ? self::tag('Treffer' . ($treffer['nummer'] !== '' ? ': Nr. ' . $treffer['nummer'] : ''), 'ok') : (FesteLinks::selbst($e) ? self::tag('Termin selbst gebucht') : ($neu ? self::tag('neu bei uns') : self::tag('sagt „schon Patient“, nicht gefunden', 'warn')));
        if ((int)$e['geb_ok'] === 0) $marke .= ' ' . self::tag('Geb.-Datum falsch', 'err');
        // Weicht der Kontakt vom Verzeichnis ab, gibt es keinen Knopf für einen Klick: erst ansehen, dann entscheiden.
        $ab = false;
        if ($treffer) {
            try { $v = FesteLinks::kontaktVergleich(fb_modul(), Einladungen::eins((string)$e['id']) ?? $e, $treffer); $ab = FesteLinks::weichtAb($v); } catch (\Throwable) { $v = []; $ab = true; }
            foreach ($v as $x) if (in_array($x['stand'], ['anders', 'neu'], true)) $marke .= ' ' . self::tag($x['stand'] === 'anders' ? $x['feld'] . ' weicht ab' : $x['feld'] . ' neu', $x['stand'] === 'anders' ? 'warn' : '');
        }
        $neu = $neu || FesteLinks::selbst($e);
        $knopf = $ab ? '<a class="button secondary klein" href="' . $ziel . '">Vergleichen</a>' : ($treffer ? self::form('fest-zuordnen', ['id' => $e['id'], 'vorschlag' => '1']) . '<button class="primary klein" title="Zu ' . fb_h($treffer['name']) . ', geb. ' . self::datum($treffer['geburtsdatum']) . ' – Name und Geburtsdatum stimmen überein">Zuordnen</button></form>'
            : '<a class="button secondary klein" href="' . $ziel . '">' . ($neu ? 'Angaben ansehen' : 'Patient suchen') . '</a>');
        return '<div class="vg-zeile gelb fb-ohne' . ($aktiv ? ' aktiv' : '') . '" data-suche="' . fb_h(mb_strtolower($e['name'] . ' ' . $e['titel'])) . '" data-bogen="' . fb_h($e['titel']) . '"><a class="vg-zeile-kopf" href="' . $ziel . '"' . ($aktiv ? ' aria-current="true"' : '') . '><span><strong>'
            . fb_h($e['anzeige'] ?? $e['name']) . '</strong><small>geb. ' . self::datum((string)$e['geburtsdatum']) . '</small><small>' . self::bogenSymbol(self::aussehenVon((int)$e['bogen_id']), 'klein') . fb_h($e['titel']) . ' · ' . fb_h(self::wann((int)$e['ausgefuellt'])) . '</small></span></a>'
            . '<div class="vg-marken">' . $marke . '</div><div class="vg-fuss">' . $knopf
            . (self::$r['loeschen'] ? '<span class="vg-aktionen">' . self::form('loeschen', ['id' => $e['id'], 'reiter' => 'ohne']) . self::ib('muell', 'Löschen', 'rot', ' data-loeschen="Fragebogen von ' . fb_h($e['name']) . ' löschen?"') . '</form></span>' : '') . '</div></div>';
    }

    /** Runde Knöpfe je Zeile: Archivieren bzw. Zurückholen (Recht „lesen“), Löschen (eigenes Recht „loeschen“, mit Rückfrage). */
    private static function zeilenKnoepfe(array $e, string $reiter): string {
        $o = '';
        $felder = ['id' => $e['id'], 'reiter' => $reiter];
        if (self::$r['lesen'] && (int)($e['archiviert'] ?? 0) === 1) $o .= self::form('zurueckholen', $felder) . self::ib('zurueck', 'Aus dem Archiv zurückholen') . '</form>';
        elseif (self::$r['lesen'] && Einladungen::archivierbar($e)) $o .= self::form('archivieren', $felder) . self::ib('archiv', 'Archivieren') . '</form>';
        if (self::$r['loeschen'] && Einladungen::archivierbar($e)) $o .= self::form('loeschen', $felder) . self::ib('muell', 'Löschen', 'rot', ' data-loeschen="Fragebogen von ' . fb_h($e['name']) . ' löschen?"') . '</form>';
        return $o !== '' ? '<span class="vg-aktionen">' . $o . '</span>' : '';
    }

    /** Bögen mit Warnzeichen, die noch keine Ärztin und kein Arzt gesehen hat: in jedem Reiter ganz oben, auch wenn sie schon abgelegt oder im Archiv sind. */
    private static function warnliste(\PraxisherzModul $k, string $aktiv): string {
        $o = '';
        $namen = Zentral::listennamen($alle = Warnzeichen::offene());
        foreach ($alle as $e) {
            $t = Warnzeichen::text($k, $e);
            $o .= '<div class="vg-zeile rot' . ($e['id'] === $aktiv ? ' aktiv' : '') . '"><a class="vg-zeile-kopf" href="' . fb_h(self::u('/', ['reiter' => Einladungen::reiter((string)$e['status'], (int)$e['archiviert'], (string)$e['vertretung']), 'id' => $e['id']])) . '"'
                . ($e['id'] === $aktiv ? ' aria-current="true"' : '') . '><span><strong>' . fb_h($namen[$e['id']] ?? $e['name']) . '</strong><b class="fb-warntext">' . fb_h($t !== '' ? $t : 'Bitte öffnen') . '</b><small>' . fb_h($e['titel'] . ' · ' . self::wann((int)$e['ausgefuellt'])
                . ($e['status'] === 'abgelegt' ? ' · schon in der Akte' : '')) . '</small></span></a></div>';
        }
        return $o === '' ? '' : '<div class="fb-warnliste" role="region" aria-label="Warnzeichen, noch nicht gesehen"><h3>' . self::ico('warnung') . 'Warnzeichen, noch nicht gesehen</h3>' . $o . '</div>';
    }

    /** Unter der Kurzfassung: „Gesehen“ für Ärztin und Arzt, danach wer es wann gesehen hat. */
    private static function warnLeiste(array $e): string {
        if ((int)$e['warn'] === Warnzeichen::GESEHEN) {
            // Am Handy steht die Liste weit unten: Der nächste ist von hier aus ein Tipp.
            $n = self::$r['lesen'] ? Warnzeichen::anzahl() : 0;
            return '<p class="muted klein" data-fb-warn-gesehen>Warnzeichen gesehen von ' . fb_h((string)$e['warn_von']) . ', ' . fb_h(self::wann((int)$e['warn_zeit'])) . '.</p>'
                . ($n > 0 ? '<p class="actions"><a class="button secondary mit-icon" href="' . fb_h(self::u('/', ['warn' => '1'])) . '">' . self::ico('warnung') . 'Nächstes Warnzeichen ansehen (' . $n . ')</a></p>' : '');
        }
        if ((int)$e['warn'] !== Warnzeichen::OFFEN) return '';
        if (!self::$r['warnzeichen']) return '<div class="fb-warnleiste"><p><b>Bitte gleich einer Ärztin oder einem Arzt zeigen.</b> Der Fragebogen bleibt ganz oben, bis dort jemand „Gesehen“ tippt.'
            . (self::$r['admin'] ? '' : ' Wer das darf, legt der Admin unter Einrichtung → Benutzer und Gruppen fest (Recht „Warnzeichen“).') . '</p></div>';
        return '<div class="fb-warnleiste"><p><b>Noch nicht gesehen.</b> Der Fragebogen bleibt für alle ganz oben, bis Sie hier tippen.</p>' . self::form('warn-gesehen', ['id' => $e['id']]) . '<button class="primary mit-icon">' . self::ico('auge') . 'Gesehen</button></form></div>';
    }

    /** Gleich nach „Gesehen“: „Rückgängig“ für ein paar Sekunden. */
    public static function rueckWarn(\PraxisherzModul $k, string $id, string $wer): string {
        $e = Einladungen::eins($id);
        $rest = $e && (int)$e['warn'] === Warnzeichen::GESEHEN && $e['warn_von'] === $wer ? $k->rueckRest((int)$e['warn_zeit']) : 0;
        return $rest > 0 ? $k->rueckLeiste($rest, self::u('/'), ['praxisherz-csrf' => self::$csrf, 'aktion' => 'warn-zurueck', 'id' => $id], 'Warnzeichen als gesehen vermerkt.') : '';
    }

    /** Wartet Kontakt oder Einwilligung aus diesem Bogen noch auf die Bestätigung (ging an eine Nummer, die nicht beim Patienten steht)? Auch nach dem Ablegen sichtbar. */
    private static function zuKlaeren(\PraxisherzModul $k, array $e): bool {
        if (!self::$r['lesen'] || !in_array($e['status'], ['ausgefuellt', 'abgelegt'], true) || !FesteLinks::fremdesZiel($e) || !FesteLinks::ohneKontakt($e)) return false;
        try { return ($e = Einladungen::eins((string)$e['id'])) !== null && FesteLinks::zurueckgehalten($e, Einladungen::antworten($k, $e)); } catch (\Throwable) { return false; }
    }

    private static function spalte(\PraxisherzModul $k, string $reiter, string $aktiv, array $zaehler, int $ab = 0): string {
        $liste = Einladungen::liste($reiter, $ab);
        $voll = count($liste) >= Einladungen::SEITE;
        $oben = 0;
        if (self::$r['lesen']) {
            // Offene Warnzeichen stehen schon ganz oben: weder in der Liste noch in der Zahl am Reiter ein zweites Mal
            $rest = array_values(array_filter($liste, static fn($e) => (int)$e['warn'] !== Warnzeichen::OFFEN));
            $oben = count($liste) - count($rest);
            $liste = $rest;
            foreach (Warnzeichen::jeReiter() as $r => $n) if (isset($zaehler[$r])) $zaehler[$r] = max(0, $zaehler[$r] - $n);
        }
        $o = '<aside class="vg-spalte"><div class="vg-kopf"><h2>Fragebögen</h2><span class="vg-kopf-knoepfe">'
            . (self::$r['einladen'] ? '<a class="ib haupt" href="' . fb_h(self::u('/')) . '#einladen" title="Neuen Fragebogen schicken" aria-label="Neuen Fragebogen schicken">' . self::ico('plus') . '</a>' : '')
            . self::form('abgleich', [], 'inline') . self::ib('dreh', 'Jetzt mit dem Briefkasten abgleichen') . '</form></span></div>' . (self::$r['lesen'] ? self::warnliste($k, $aktiv) : '') . '<nav class="vg-reiter">';
        $ablage = [];
        foreach (Einladungen::REITER as $r => $t) {
            if (!self::$r['lesen'] && in_array($r, ['ausgefuellt', 'ohne', 'abgelegt', 'archiv'], true)) continue;
            if ($r === 'ohne' && $reiter !== 'ohne' && $zaehler['ohne'] === 0 && !FesteLinks::liste()) continue;      // ohne feste Links kein Reiter
            // Arbeitsreiter oben in einer Reihe, das Abgelegte darunter als „Ablage: …“ (docs/MODUL-GESTALTUNG.md)
            if (!in_array($r, ['ausgefuellt', 'ohne', 'verschickt'], true)) {
                $ablage[] = '<a' . ($r === $reiter ? ' class="on" aria-current="true"' : '') . ' href="' . fb_h(self::u('/', ['reiter' => $r])) . '">' . fb_h($t) . '</a>';
                continue;
            }
            $o .= '<a class="vg-tab' . ($r === $reiter ? ' on' : '') . '" href="' . fb_h(self::u('/', ['reiter' => $r])) . '">' . fb_h($t)
                . ($zaehler[$r] > 0 ? '<span class="n">' . $zaehler[$r] . '</span>' : '') . '</a>';
        }
        $o .= '</nav>' . ($ablage ? '<p class="vg-ablage">Ablage: ' . implode(' · ', $ablage) . '</p>' : '') . '<input type="search" placeholder="Name oder Fragebogen suchen" aria-label="Suchen" data-fb-suche>';
        $boegen = array_values(array_unique(array_column($liste, 'titel')));
        if (count($boegen) > 1) {
            $o .= '<div class="vg-chips"><button type="button" class="vg-chip on" data-fb-chip="">Alle</button>';
            foreach (array_slice($boegen, 0, 8) as $t) $o .= '<button type="button" class="vg-chip" data-fb-chip="' . fb_h($t) . '">' . fb_h(mb_strimwidth($t, 0, 22, '…')) . '</button>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-liste">';
        // Vorschläge nur für die neuesten Zeilen nachschlagen (große Verzeichnisse); ältere zeigen ihn beim Öffnen
        $dok = Anlagen::offenJe();
        $namen = Zentral::listennamen($liste);
        foreach ($liste as $i => $e) $o .= self::zeile($e + ['anzeige' => $namen[$e['id']] ?? $e['name'], 'dokumente' => $dok[$e['id']] ?? 0, 'klaeren' => $reiter !== 'ohne' && self::zuKlaeren($k, $e)], $e['id'] === $aktiv, $reiter, $reiter === 'ohne' && $i < 40 ? FesteLinks::vorschlag($e) : null);
        if (!$liste) $o .= '<p class="vg-leer">' . fb_h($oben > 0 ? 'Sonst nichts. Die Warnzeichen stehen oben.' : match ($reiter) { 'ausgefuellt' => 'Keine ausgefüllten Fragebögen.', 'ohne' => 'Alles zugeordnet.', 'verschickt' => 'Keine offenen Einladungen.', 'abgelegt' => 'Noch nichts abgelegt.', 'archiv' => 'Das Archiv ist leer.', default => 'Nichts abgelaufen.' }) . '</p>';
        $seite = static fn(int $n, string $t): string => '<a href="' . fb_h(self::u('/', ['reiter' => $reiter] + ($n > 0 ? ['ab' => $n] : []))) . '">' . $t . '</a>';
        if ($voll || $ab > 0) $o .= '<p class="vg-leer">' . implode(' · ', array_filter([$ab > 0 ? $seite(max(0, $ab - Einladungen::SEITE), 'Neuere zeigen') : '', $voll ? $seite($ab + Einladungen::SEITE, 'Ältere zeigen') : ''])) . '</p>';
        return $o . '</div></aside>';
    }

    /** Antworten als Tabelle (Skalen als Punktreihe), Unterschriften als Bild. */
    private static function antworten(array $e, array $inhalt): string {
        $antworten = (array)($inhalt['antworten'] ?? []);
        $unklar = (array)($inhalt['unklar'] ?? []);
        $uebersetzt = (array)($inhalt['uebersetzt'] ?? []);
        $von = Boegen::SPRACHEN_DE[(string)($inhalt['uebersetzt_von'] ?? '')] ?? '';
        $o = '<table class="fb-antworten">';
        foreach (Boegen::ergebnisse($e['bogen'], $antworten) as $er) {
            if ($er['wert'] === null) continue;   // fehlende Angaben: nichts berechnen
            $o .= '<tr class="fb-ergebnis"><td>' . fb_h($er['titel']) . '<small>Rechenfeld</small></td><td>' . fb_h($er['text']) . ($er['stufe'] !== '' ? ' <span class="tag">' . fb_h($er['stufe']) . '</span>' : '') . '</td></tr>';
        }
        foreach ($e['bogen']['bausteine'] ?? [] as $b) {
            if ($b['typ'] === 'info' || $b['typ'] === 'ergebnis') continue;
            if (!array_key_exists($b['id'], $antworten) && isset($b['wenn'])) continue;
            $w = $antworten[$b['id']] ?? null;
            if (isset($unklar[$b['id']]) && is_string($unklar[$b['id']])) {
                $o .= '<tr><td>' . fb_h($b['frage']) . '</td><td>' . self::tag('Bitte prüfen', 'err') . ' Eingabe nicht übernommen: „' . fb_h($unklar[$b['id']]) . '“</td></tr>';
                continue;
            }
            if ($b['typ'] === 'skala') {
                $punkte = '';
                for ($i = $b['min']; $i <= $b['max']; $i++) $punkte .= '<span class="fb-punkt' . ($w === $i ? ' an' : '') . '">' . $i . '</span>';
                $o .= '<tr><td>' . fb_h($b['frage']) . ($b['links'] !== '' ? '<small>' . fb_h($b['links']) . ' … ' . fb_h($b['rechts']) . '</small>' : '') . '</td><td class="fb-skala">' . $punkte . '</td></tr>';
            } elseif ($b['typ'] === 'zeichnung' && is_array($w)) {
                $o .= Zeichenbild::zeile(fb_modul(), $e, $b, $w);
            } elseif ($b['typ'] === 'unterschrift' && is_string($w) && Boegen::png($w) !== null) {
                $o .= '<tr><td>' . fb_h($b['frage']) . '</td><td><img class="fb-unterschrift" alt="Unterschrift" src="' . fb_h($w) . '"></td></tr>';
            } elseif ($b['typ'] === 'unterschrift' && is_string($w) && $w !== '') {
                $o .= '<tr><td>' . fb_h($b['frage']) . '</td><td><span class="tag err">Bitte prüfen</span> Unterschrift nicht darstellbar (Bild zu groß oder beschädigt).</td></tr>';
            } else {
                $ue = isset($uebersetzt[$b['id']]) && is_string($uebersetzt[$b['id']]) ? '<small class="fb-uebers">Übersetzung' . ($von !== '' && $von !== 'Deutsch' ? ' aus dem ' . fb_h(preg_replace('/sch$/u', 'schen', $von) ?? $von) : '') . ' (maschinell): '
                    . nl2br(fb_h($uebersetzt[$b['id']])) . '</small>' : '';
                $o .= '<tr><td>' . fb_h($b['frage']) . '</td><td class="' . ($w === null ? 'leer' : '') . '">' . nl2br(fb_h(Boegen::antwortText($b, $w) . Bekannt::zusatz($inhalt, $b['id']))) . $ue . '</td></tr>';
            }
        }
        return $o . '</table>';
    }

    /** Kontakt des Bogens neben dem Verzeichnis; bei Abweichung ein Haken, ohne den nichts davon übernommen wird (gleich in fragebogen.js, kontaktZeilen). $haken = false: nur der Vergleich. */
    private static function kontaktZeilen(array $v, bool $haken = true): string {
        $o = '';
        foreach ($v as $x) {
            $o .= '<p>' . fb_h($x['feld'] . ' im Bogen: ' . $x['wert']) . ' ' . match ($x['stand']) { 'gleich' => self::tag('gleich wie im Verzeichnis', 'ok'), 'anders' => self::tag('im Verzeichnis: ' . $x['da'], 'warn'), 'neu' => self::tag('noch nicht im Verzeichnis'), default => '' } . '</p>';
        }
        if ($haken && FesteLinks::weichtAb($v)) $o .= '<label class="fb-check"><input type="checkbox" name="kontakt" value="1"> Mit dem Patienten geklärt: neue Angaben übernehmen</label>';
        return $o !== '' ? '<div class="fb-kontakt-vgl">' . $o . '</div>' : '';
    }

    /**
     * Ausgefüllter Bogen, dessen Kontaktdaten und Einwilligungen noch nicht gelten: über den festen Link mit abweichendem Kontakt, oder die Einladung ging an eine
     * Nummer bzw. Adresse, die nicht beim Patienten steht. Der Knopf übernimmt sie, nachdem das Team es geklärt hat (FesteLinks::bestaetigen).
     */
    private static function ohneKontakt(\PraxisherzModul $k, array $e, array $inhalt): string {
        if (!FesteLinks::ohneKontakt($e) || !FesteLinks::zurueckgehalten($e, $inhalt)) return '';
        $ziel = implode(' und ', array_filter([(string)$e['telefon'], (string)$e['email']]));
        try { $v = self::kontaktZeilen(FesteLinks::kontaktVergleich($k, $e, ['nummer' => $e['nummer'], 'name' => $e['name'], 'geburtsdatum' => $e['geburtsdatum']]), false); } catch (\Throwable) { $v = ''; }
        return '<div class="fb-warnung"><p><b>' . fb_h(FesteLinks::fremdesZiel($e) ? 'Ging an ' . ($ziel !== '' ? $ziel : 'einen Kontakt') . ' – das steht nicht beim Patienten.' : 'Über den festen Link ausgefüllt, der Kontakt weicht vom Verzeichnis ab.')
            . '</b> Neue Kontaktdaten, Einwilligungen und der Wunsch „per E-Mail“ aus diesem Bogen sind noch nicht übernommen. Bitte zuerst unter der bisherigen Nummer oder in der Praxis nachfragen.</p>' . $v
            . self::form('kontakt-bestaetigen', ['id' => $e['id']]) . '<button class="secondary mit-icon" data-frage="Mit dem Patienten geklärt?">' . self::ico('haken') . 'Geklärt – übernehmen</button></form></div>';
    }

    /**
     * Fragebogen ohne Patient (fester Link): Angaben der Person, Vorschlag oder Suche, darunter die Antworten. Der Patient des Tabs wird dabei nie gewechselt;
     * abgelegt oder weitergegeben wird erst nach dem Zuordnen.
     */
    private static function ohnePatient(\PraxisherzModul $k, array $e): string {
        if (!self::$r['lesen']) return '<section class="card fb-detail"><p class="muted">Zum Ansehen der Antworten fehlt Ihnen das Recht.</p></section>';
        $inhalt = Einladungen::antworten($k, $e); $selbst = FesteLinks::selbst($e);
        $s = (array)($inhalt['stamm'] ?? []) + ['neu' => false, 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '', 'geschlecht' => '', 'strasse' => '', 'plz' => '', 'ort' => '', 'handy' => '', 'email' => '', 'versicherung' => ''];
        $angaben = array_filter(['Vorname' => $s['vorname'], 'Nachname' => $s['nachname'], 'Geburtsdatum' => self::datum($s['geburtsdatum']), 'Geschlecht' => ['w' => 'weiblich', 'm' => 'männlich', 'd' => 'divers'][$s['geschlecht']] ?? '',
            'Anschrift' => trim($s['strasse'] . ', ' . trim($s['plz'] . ' ' . $s['ort']), ', '), 'Handynummer' => $s['handy'], 'E-Mail' => $s['email'], 'Versichert' => Wege::VERSICHERUNG[$s['versicherung']] ?? ''], static fn($x) => $x !== '');
        $o = '<section class="card fb-detail fb-ohne-detail"><div class="fb-detail-kopf"><div><h2>' . fb_h($e['name']) . '</h2><div class="fb-tags">' . ($selbst ? self::tag('Termin selbst gebucht') : ($s['neu'] ? self::tag('neu bei uns') : self::tag('sagt „schon Patient“'))) . ((int)$e['geb_ok'] === 0 ? self::tag('Geburtsdatum passt nicht', 'err') : '')
            . '</div><p class="muted">' . fb_h($e['titel']) . ' · ' . fb_h(self::wann((int)$e['ausgefuellt'])) . '' . ($selbst ? ' ausgefüllt' : ' über den festen Link ausgefüllt') . '</p></div></div>'
            . ($selbst ? '<p class="fb-hinweis">Name, Geburtsdatum und Handynummer hat jemand bei der Buchung selbst angegeben' . ((int)$e['geb_ok'] === 0 ? ', im Bogen aber ein anderes Geburtsdatum' : '') . '. Bis Sie zuordnen, geht nichts in die Akte, ins Verzeichnis oder an die Kasse.</p>' : '') . Kurzfassung::html($e['bogen'], $inhalt) . self::warnLeiste($e);
        if ($v = FesteLinks::vorschlag($e)) {
            $felder = ['id' => $e['id'], 'vorschlag' => '1'];
            $o .= '<div class="fb-treffer"><p><b>' . fb_h($v['name']) . '</b>, geb. ' . self::datum($v['geburtsdatum']) . ($v['nummer'] !== '' ? ', Nr. ' . fb_h($v['nummer']) : '') . '. Name und Geburtsdatum stimmen überein.</p><div class="fb-aktionen">' . self::form('fest-zuordnen', $felder, ($kz = self::kontaktZeilen(FesteLinks::kontaktVergleich($k, $e, $v))) !== '' ? 'fb-mit-kontakt' : 'inline') . $kz
                . '<button class="primary mit-icon">' . self::ico('haken') . 'Ja, gehört zu ' . fb_h($v['name']) . '</button></form>' . self::form('fest-nein', $felder) . '<button class="secondary">Nein</button></form></div></div>';
        }
        $o .= '<table class="fb-antworten fb-stamm">';
        foreach ($angaben as $n => $w) $o .= '<tr><td>' . fb_h($n) . '</td><td>' . fb_h($w) . '</td></tr>';
        $o .= '</table><div class="fb-aktionen"><button type="button" class="secondary" data-copy="' . fb_h(implode("\n", array_map(static fn($n, $w) => $n . ': ' . $w, array_keys($angaben), $angaben))) . '">Alles kopieren</button>'
            . '<a class="button secondary mit-icon" href="' . fb_h(self::u('/pdf/' . $e['id'])) . '" target="_blank" rel="noopener">' . self::ico('auge') . 'PDF ansehen</a>'
            . (self::$r['loeschen'] ? '<span class="rechts">' . self::form('loeschen', ['id' => $e['id'], 'reiter' => 'ohne']) . self::ib('muell', 'Fragebogen löschen', 'rot', ' data-loeschen="Fragebogen mit allen Antworten und Dokumenten löschen?"') . '</form></span>' : '') . '</div>'
            // Suche im Verzeichnis (core.js); fragebogen.js zeigt danach, wem der Bogen zugeordnet würde – zugeordnet wird erst mit dem Knopf
            . '<div class="fb-suche" data-fb-zuordnen data-id="' . fb_h($e['id']) . '" data-geb="' . fb_h($e['geburtsdatum']) . '"><label>Patient suchen<input type="search" placeholder="Name, Geburtsdatum oder Patientennummer" data-fb-psuche value="' . fb_h($v ? '' : $s['nachname']) . '"></label>'
            . self::form('fest-zuordnen', ['id' => $e['id'], 'name' => '', 'geburtsdatum' => '', 'nummer' => '']) . '<p data-fb-zuordnen-text role="status" hidden></p><button class="primary mit-icon" hidden>' . self::ico('haken') . '<span>Zuordnen</span></button></form></div>'
            . ($v ? '' : '<p class="muted klein">Noch nicht in T2med? Dort anlegen und den Patienten aufrufen: Dann fragt Praxisherz unter der Patientenkarte, ob dieser Fragebogen dazugehört.</p>');
        $t = Einladungen::einstellungen()['ohne_tage'];
        return $o . AnlagenAnsicht::abschnitt($k, $e, false, false) . '<h3>Antworten</h3>' . self::antworten($e, $inhalt) . '<p class="muted klein">Ohne Zuordnung wird dieser Fragebogen am ' . date('d.m.Y', (int)$e['ausgefuellt'] + $t * 86400) . ' gelöscht' . ((int)$e['warn'] === Warnzeichen::OFFEN ? ', aber nie, bevor das Warnzeichen gesehen ist' : '') . '.</p></section>';
    }

    /** Zu wem gehören die Angaben zu Vorarzt und Vorsorge? Neue Patienten haben oft noch keine Nummer: Sie warten, bis sie feststeht, oder jemand wählt den Patienten hier. */
    private static function vorsorgePatient(array $e, array $inhalt): string {
        if (($lage = Vorsorge::lage($e, $inhalt)) === '') return '';
        $text = match ($lage) {
            'wartet' => 'Angaben zu Vorarzt und Vorsorge: wartet auf die Patientennummer. Sie gehen von selbst an die Auswertung, sobald sie feststeht.',
            'mehrere' => 'Angaben zu Vorarzt und Vorsorge: Im Verzeichnis gibt es mehrere Patienten mit diesem Namen und Geburtsdatum. Bitte wählen Sie den richtigen.',
            default => 'Angaben zu Vorarzt und Vorsorge: in der Auswertung bei Patientennummer ' . $lage . '.'};
        $offen = in_array($lage, ['wartet', 'mehrere'], true);
        return '<div class="' . ($offen ? 'fb-hinweis' : 'muted klein') . ' fb-vorsorge-patient">' . $text
            . (!Vorsorge::waehlbar($e) ? '' : '<details class="how"><summary>' . ($offen ? 'Patient wählen' : 'Anderen Patienten wählen') . '</summary><div class="fb-suche" data-fb-patientwahl data-geb="' . fb_h($e['geburtsdatum']) . '"><label>Patient suchen<input type="search" placeholder="Name, Geburtsdatum oder Patientennummer" data-fb-psuche value="' . fb_h(Uebertragung::patientFuerT2med($e)['nachname']) . '"></label>'
                . self::form('patient-waehlen', ['id' => $e['id'], 'nummer' => '']) . '<p data-fb-patientwahl-text role="status" hidden></p><button class="primary mit-icon" hidden>' . self::ico('haken') . '<span>Wählen</span></button></form></div></details>') . '</div>';
    }

    private static function detail(\PraxisherzModul $k, array $e, string $reiter): string {
        if ($reiter === 'ohne') return self::ohnePatient($k, $e);
        $hier = ['reiter' => $reiter, 'id' => $e['id']];
        // Geöffneter Fragebogen: sein Patient gilt ab jetzt im Tab (core.js, Praxisherz.patient.oeffnen); Nachname = letztes Wort wie bei der Ablage in T2med.
        $p = Uebertragung::patientFuerT2med($e);
        $p['vorname'] = trim(mb_substr(trim((string)$e['name']), 0, -mb_strlen($p['nachname'])));
        $o = '<section class="card fb-detail"' . ($e['geburtsdatum'] !== '' ? ' data-ph-oeffnet="' . fb_h((string)json_encode(['quelle' => 'telefonbuch', 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburtsdatum' => $e['geburtsdatum'], 'nummer' => $p['nummer']], JSON_UNESCAPED_UNICODE)) . '"' : '') . '>';
        if ((int)($e['archiviert'] ?? 0) === 1) $o .= '<p class="fb-hinweis">Im Archiv. ' . (self::$r['lesen'] ? self::form('zurueckholen', $hier, 'inline') . '<button class="secondary mit-icon">' . self::ico('zurueck') . 'Zurückholen</button></form>' : '') . '</p>';
        if (in_array($e['status'], ['ausgefuellt', 'abgelegt'], true)) {
            if (!self::$r['lesen']) return $o . '<p class="muted">Zum Ansehen der Antworten fehlt Ihnen das Recht.</p></section>';
            $inhalt = Einladungen::antworten($k, $e);
            $stand = $e['status'] === 'abgelegt' ? 'abgelegt ' . self::wann((int)$e['abgelegt']) . ($e['abgelegt_von'] !== '' ? ' von ' . $e['abgelegt_von'] : '') : 'ausgefüllt ' . self::wann((int)$e['ausgefuellt']);
            if ((int)$e['geb_ok'] === 1) $stand .= $e['freigegeben_von'] !== '' ? ' · Geburtsdatum geprüft' : ' · Geburtsdatum stimmt';
            $o .= '<div class="fb-detail-kopf"><div><h2>' . fb_h($e['titel']) . '</h2>' . ((int)$e['geb_ok'] === 0 ? '<div class="fb-tags">' . (Einladungen::gebFehlte($e) ? self::tag('Geburtsdatum prüfen', 'warn') : self::tag('Geburtsdatum passt nicht', 'err')) . '</div>' : '') . '<p class="muted">' . fb_h($e['name']) . ($e['geburtsdatum'] !== '' ? ' · geb. ' . self::datum($e['geburtsdatum']) : '') . '<br>' . fb_h($stand . (($wt = Wege::text($e['bogen']['weg'] ?? [])) !== '' ? ' · ' . $wt : '')) . '</p></div>';
            if ($e['punkte'] !== null) {
                $stufe = Boegen::stufe($e['bogen'], (int)$e['punkte']);
                $o .= '<div class="fb-wert"><b>' . (int)$e['punkte'] . '</b><small>von ' . Boegen::hoechstens($e['bogen']) . ($stufe !== '' ? ' · ' . fb_h($stufe) : '') . '</small></div>';
            } else {
                foreach (array_slice(array_filter(Boegen::ergebnisse($e['bogen'], (array)($inhalt['antworten'] ?? [])), static fn($x) => $x['wert'] !== null), 0, 2) as $er) {
                    $o .= '<div class="fb-wert"><b>' . fb_h($er['text']) . '</b><small>' . fb_h($er['titel']) . ($er['stufe'] !== '' ? ' · ' . fb_h($er['stufe']) : '') . '</small></div>';
                }
            }
            $o .= '</div>' . Kurzfassung::html($e['bogen'], $inhalt) . self::warnLeiste($e);
            $o .= self::ohneKontakt($k, $e, $inhalt);
            if (($bh = Bekannt::hinweis($e, $inhalt)) !== '') $o .= '<p class="fb-warnung">' . fb_h($bh) . '</p>';
            if (($rv = Rechnungsversand::text($e, $inhalt)) !== '') {
                $o .= '<p class="muted klein">Rechnungsversand laut Patient: <strong>' . fb_h($rv) . '</strong>'
                    . (!FesteLinks::anKasse($e) ? '' : ((int)$e['geb_ok'] === 1 ? (is_dir(Rechnungsversand::$austausch) ? (is_file(Rechnungsversand::$austausch . '/versand/' . substr(hash('sha256', (string)$e['id']), 0, 16) . '.json') ? ' – liegt für die Kasse bereit (sie nimmt die Wahl beim Öffnen der Startseite, des Patienten oder der Rechnung an).' : ' – von der Kasse übernommen oder dort schon gelöscht.') : ' – das Modul Kasse ist nicht installiert.') : ' – geht nach der Freigabe an die Kasse.')) . '</p>';
            }
            if ($rv !== '' && FesteLinks::anKasse($e) && (int)$e['geb_ok'] === 1 && is_dir(Rechnungsversand::$austausch)) {
                $o .= self::form('versand-melden', ['id' => $e['id']]) . '<button class="secondary klein">Erneut an die Kasse geben</button></form>';
            }
            if (($vt = Vertrag::text($e, $inhalt)) !== '') {
                $o .= '<p class="muted klein">Vertrag unterschrieben: <strong>' . fb_h($vt) . '</strong>'
                    . (!is_dir(Rechnungsversand::$austausch) ? '' : ((int)$e['geb_ok'] === 1 ? ' – die Kasse zeigt ihn beim Patienten.' : ' – geht nach der Freigabe an die Kasse.')) . '</p>';
            }
            if ((int)$e['geb_ok'] === 0) {
                $angabe = (string)($inhalt['geburtsdatum'] ?? '');
                $fehlte = Einladungen::gebFehlte($e);
                $o .= '<div class="fb-warnung" id="fb-gebdatum"><p>' . ($fehlte ? '<b>Beim Schicken fehlte das Geburtsdatum, angegeben wurde: ' . fb_h(self::datum($angabe)) . '.</b> Der Bogen war deshalb ohne Geburtsdatum zu öffnen. '
                    . 'Bitte prüfen, ob es das des Patienten ist, bevor der Bogen in die Akte kommt. Mit der Freigabe gilt es für diesen Bogen.</p>'
                    : '<b>Das eingegebene Geburtsdatum (' . fb_h(self::datum($angabe)) . ') passt nicht zum Patienten.</b> Vielleicht hat jemand anderes den Link benutzt. '
                    . 'Bitte mit dem Patienten klären, bevor der Bogen in die Akte kommt.</p>') . self::form('freigeben', ['id' => $e['id']]) . '<input type="hidden" name="kontext" value="" data-fb-kontext>'
                    . (($e['bogen']['akte'] ?? true) ? '<input type="hidden" name="akte" value="1">' : '')
                    // Ist der passende Patient aus T2med geöffnet, freigeben und gleich ablegen (ein Klick statt zwei; fragebogen.js blendet ein)
                    . ($e['status'] === 'ausgefuellt' ? '<button class="primary mit-icon" name="und" value="ablegen" hidden data-fb-frei-ablegen data-pid="' . fb_h($e['pid']) . '" data-geb="' . fb_h($fehlte ? $angabe : $e['geburtsdatum']) . '" data-name="' . fb_h($e['name']) . '">'
                        . self::ico('hoch') . 'Geprüft – freigeben und ablegen</button> ' : '')
                    . '<button class="secondary mit-icon">' . self::ico('haken') . 'Geprüft – freigeben</button></form></div>';
            }
            $o .= Vorsorge::kasten($e, $inhalt) . self::vorsorgePatient($e, $inhalt);
            $sprache = (string)($inhalt['sprache'] ?? 'de');
            $freitexte = Einladungen::freitexte($e, $inhalt);
            if ($sprache !== 'de') $o .= '<p class="fb-hinweis">Ausgefüllt auf ' . fb_h(Boegen::SPRACHEN_DE[$sprache] ?? $sprache) . '. Auswahlantworten stehen hier auf Deutsch; Freitexte so, wie sie geschrieben wurden.</p>';
            $ablage = Uebertragung::marke($e);
            $o .= AnlagenAnsicht::abschnitt($k, $e, (int)$e['geb_ok'] !== 0, $e['status'] === 'abgelegt' && !$ablage->fehlt() && !$ablage->unklar());
            $o .= self::antworten($e, $inhalt);
            if ($freitexte && self::$lokal) {
                $o .= self::form('uebersetzen', ['id' => $e['id']], 'fb-uebersetzen') . '<button class="secondary mit-icon">' . self::ico('sprache') . (isset($inhalt['uebersetzt']) ? 'Erneut übersetzen' : 'Freitexte übersetzen')
                    . '</button> <small class="muted">auf diesem Server, die Texte verlassen ihn nicht</small></form>';
            } elseif ($freitexte && $sprache !== 'de') {
                $o .= '<p class="muted klein">Freitexte übersetzen: Dafür unter Einrichtung → Verbindungen → Übersetzung „Übersetzung auf diesem Server“ einrichten (Admin).</p>';
            }
            $mess = Boegen::messwerte($e['bogen'], (array)($inhalt['antworten'] ?? []));
            if ($mess) $o .= '<p class="muted klein fb-messwerte">Für T2med vorgemerkt: ' . fb_h(implode(', ', array_map(static fn($k, $v) => Boegen::T2MED[$k][0] . ' ' . str_replace('.', ',', (string)$v) . ' ' . Boegen::T2MED[$k][1], array_keys($mess), $mess)))
                . '. Als Messwert überträgt Praxisherz das, sobald T2med es über die Schnittstelle erlaubt; bis dahin steht es im Akteneintrag.</p>';
            if ($e['bogen']['akte'] ?? true) $o .= '<details class="fold fb-akte"><summary><h3>Akteneintrag für T2med</h3><span class="muted klein">Vorschau, Kürzel ' . fb_h((string)($e['bogen']['kuerzel'] ?? 'FB')) . '</span></summary><p class="fb-akte-text">'
                . fb_h(Boegen::akteText($e['bogen'], $inhalt + ['tag' => date('Y-m-d', (int)$e['ausgefuellt'] ?: time())], (string)$e['titel'])) . '</p>' . implode('', array_map(static fn($x) => '<p class="muted klein">Eigener Eintrag: ' . fb_h(Boegen::EINTRAGSARTEN[$x['art']] . ($x['titel'] !== '' ? ' „' . $x['titel'] . '“' : ''))
                    . '</p><p class="fb-akte-text">' . fb_h($x['text']) . '</p>', Boegen::akteEintraege($e['bogen'], $inhalt)))
                . implode('', array_map(static fn($x) => '<p class="muted klein">Eigener Eintrag, Kürzel ' . fb_h($x['kuerzel']) . ':</p><p class="fb-akte-text">' . fb_h($x['text']) . '</p>', Boegen::akteEintraegeTyp($e['bogen'], $inhalt)))
                . '</details>';
            $o .= '<div class="fb-aktionen">';
            // Weg ohne geöffnete Akte (Device Flow oder GDT nach Patientennummer): Der Knopf geht dann auch ohne Patienten im Tab.
            $marke = Uebertragung::marke($e);
            $frage = $marke->unklar(time()) || (int)$e['unklar'] > 0 && $marke->unklar();       // jemand muss erst in T2med nachsehen
            $rest = $e['status'] === 'abgelegt' && !$frage && $marke->fehlt() ? $marke->fehlt() : [];
            if ($frage) $o .= '<div class="fb-kontaktfrage" role="group" aria-label="' . \PraxisherzMarke::FRAGE . '"><p><b>' . \PraxisherzMarke::FRAGE . '</b></p><p>' . fb_h(\PraxisherzMarke::HINWEIS) . ' Gemeint ist: ' . fb_h(implode(', ', $marke->unklar())) . '.</p>'
                . '<div class="fb-aktionen">' . self::form('ablage-nachgesehen', ['id' => $e['id'], 'stand' => $marke->kennung(), 'wahl' => 'ja'], 'inline') . '<button class="secondary mit-icon">' . self::ico('haken') . \PraxisherzMarke::JA . '</button></form>'
                . self::form('ablage-nachgesehen', ['id' => $e['id'], 'stand' => $marke->kennung(), 'wahl' => 'nein'], 'inline') . '<button class="secondary mit-icon">' . self::ico('hoch') . \PraxisherzMarke::NEIN . '</button></form></div></div>';
            $wege = $e['status'] === 'ausgefuellt' ? array_values(array_diff(Uebertragung::wege($k, $e, null), ['fhir'])) : [];
            $ohne = $wege ? 'Geht auch ohne geöffnete Akte (' . ($wege[0] === 'gdt' ? 'per GDT' : 'über den Device Flow') . ', nach Patientennummer und Geburtsdatum).' : '';
            if ($rest) $o .= self::form('ablegen', ['id' => $e['id'], 'akte' => '1'], 'inline') . '<button class="primary mit-icon" title="' . fb_h('Fehlt noch in der Akte: ' . implode(', ', $rest)) . '">' . self::ico('hoch') . 'Fehlendes in die Akte</button></form>';
            if ($e['status'] === 'ausgefuellt' && !$frage) {
                $o .= self::form('ablegen', ['id' => $e['id']], 'fb-ablegen') . '<input type="hidden" name="kontext" value="" data-fb-kontext>'
                    . '<button class="primary mit-icon" data-fb-ablegen' . ($ohne !== '' ? ' data-ohne="' . fb_h($ohne) . '"' : '') . ' data-pid="' . fb_h($e['pid']) . '" data-geb="' . fb_h($e['geburtsdatum']) . '" data-name="' . fb_h($e['name']) . '"'
                    . ((int)$e['geb_ok'] === 0 ? ' disabled data-gesperrt' : '') . '>' . self::ico('hoch') . 'In die Akte</button>'
                    . '<span class="fb-ablage-wahl">' . (($e['bogen']['akte'] ?? true) ? '<label class="fb-check"><input type="checkbox" name="akte" value="1" checked> mit Akteneintrag</label>' : '')
                    . '</span></form>';
            }
            $o .= '<a class="button secondary mit-icon" href="' . fb_h(self::u('/pdf/' . $e['id'])) . '" target="_blank" rel="noopener">' . self::ico('auge') . 'PDF ansehen</a>'
                . '<span class="rechts">' . ((int)($e['archiviert'] ?? 0) === 0 ? self::form('archivieren', $hier, 'inline') . self::ib('archiv', 'Archivieren') . '</form>' : '')
                . (self::$r['loeschen'] ? self::form('loeschen', $hier, 'inline') . self::ib('muell', 'Fragebogen löschen', 'rot', ' data-loeschen="Fragebogen mit allen Antworten und Dokumenten löschen?"') . '</form>' : '') . '</span></div>';
            // Von selbst nur mit bekanntem PC (GDT) und nie nach einem ungeklärten Ausgang
            $selbst = !$marke->aufgehoert() && !($wege === ['gdt'] && !Uebertragung::platzBekannt($e));
            if ($e['status'] === 'ausgefuellt' && !$frage) $o .= '<p class="muted klein" data-fb-ablage-hinweis>' . ((int)$e['geb_ok'] === 0 ? 'Erst oben <a href="#fb-gebdatum">das Geburtsdatum prüfen</a> und „Geprüft – freigeben“ anklicken.' : (Einladungen::einstellungen()['automatisch'] && (int)$e['geb_ok'] === 1 && $selbst
                ? ($ohne !== '' ? 'Wird in den nächsten Minuten von selbst in T2med abgelegt. ' . $ohne : 'Wird automatisch in T2med abgelegt, sobald der Patient in T2med mit „Fragebogen“ geöffnet ist (oder in den letzten 4 Stunden war).')
                : ($ohne !== '' ? $ohne : 'Zum Ablegen den Patienten in T2med öffnen und dort „Fragebogen“ klicken – dann genügt ein Klick hier.'))) . '</p>';
            if (($e['akte_weg'] ?? '') !== '') $o .= '<p class="muted klein" data-fb-akte-weg>' . fb_h((string)$e['akte_weg']) . '</p>';
            if (($e['auto_fehler'] ?? '') !== '' && $e['auto_fehler'] !== \PraxisherzMarke::HINWEIS) $o .= '<p class="error">' . ((int)$e['unklar'] > 0 ? 'Übertragung nach T2med: ' : 'Automatische Übertragung: ') . fb_h((string)$e['auto_fehler']) . '</p>';
            $o .= self::kontaktFrage($k, $e);
            return $o . '</section>';
        }
        if (in_array($e['status'], ['neu', 'offen'], true)) {
            $link = Postfach::eingerichtet() ? Einladungen::link($k, $e) : '';
            $o .= '<div class="fb-detail-kopf"><div><h2>' . fb_h($e['titel']) . '</h2>'
                . '<p class="muted">' . fb_h($e['name']) . ($e['geburtsdatum'] !== '' ? ' · geb. ' . self::datum($e['geburtsdatum']) : '') . ($e['sms_hash'] !== '' ? ' · mit SMS-Code' : '') . '<br>' . ($e['status'] === 'neu' ? 'wird übertragen' : 'verschickt ' . self::wann((int)$e['erstellt'])) . ' · gilt bis ' . date('d.m.Y', (int)$e['ablauf']) . '</p></div></div>';
            $ohneDatum = Einladungen::gebFehlte($e);
            if (FesteLinks::fremdesZiel($e) && !$ohneDatum && Einladungen::gebGeaendert($e) === null) $o .= '<p class="fb-hinweis">Nummer oder Adresse steht nicht beim Patienten: Der Bogen zeigt nichts schon Gespeichertes, und neue Kontaktdaten und Einwilligungen daraus bestätigen Sie nach dem Ausfüllen.</p>';
            if ($ohneDatum) $o .= '<p class="fb-hinweis">Ohne Geburtsdatum verschickt: Wer den Link hat, kann den Bogen öffnen. Er zeigt deshalb nichts schon Gespeichertes; Geburtsdatum, neue Kontaktdaten und Einwilligungen prüfen Sie nach dem Ausfüllen.</p>';
            if (($gn = Einladungen::gebGeaendert($e)) !== null) $o .= '<p class="fb-hinweis">Geburtsdatum geändert ' . fb_h(self::wann($gn['zeit']) . ($gn['von'] !== '' ? ' von ' . $gn['von'] : '')) . '. Bitte auch in T2med und im Verzeichnis (Praxis → Patienten) berichtigen, sonst lässt sich der Bogen später nicht zuordnen.' . (FesteLinks::fremdesZiel($e) ? ' Neue Kontaktdaten und Einwilligungen aus dem Bogen bestätigen Sie nach dem Ausfüllen.' : '') . '</p>';
            if ($e['status'] === 'neu') $o .= '<p class="fb-warnung">Die Einladung ist noch nicht im Briefkasten (wird jede Minute erneut versucht). Der Link funktioniert erst danach.</p>';
            $nachrichten = Einladungen::nachrichtenStand($k, $e);
            if ($nachrichten) {
                $o .= '<ul class="fb-nachrichten">';
                foreach ($nachrichten as $n) {
                    [$text, $art] = match ($n['stand']) { 'gesendet' => ['verschickt', 'ok'], 'fehler' => ['nicht verschickt', 'err'], 'wartet' => ['wird verschickt …', 'warn'], default => ['Stand unbekannt', ''] };
                    $o .= '<li>' . fb_h($n['art']) . ' ' . self::wann($n['zeit']) . ' ' . self::tag($text, $art) . ($n['stand'] === 'fehler' && $n['meldung'] !== '' ? ' <small>' . fb_h($n['meldung']) . '</small>' : '') . '</li>';
                }
                $o .= '</ul>';
            }
            $padStand = self::$r['einladen'] ? Pad::stand((string)($e['pad'] ?? '')) : '';
            if ($padStand !== '') {
                $o .= '<div class="fb-padstand">' . self::tag($padStand === 'angezeigt' ? 'steht am Pad' : 'wartet auf ein freies Pad', 'warn')
                    . self::form('pad-weg', $hier, 'inline') . '<button class="secondary mit-icon">' . self::ico('zurueck') . 'Vom Pad nehmen</button></form></div>';
            }
            $amTablet = self::$r['einladen'] && (string)($e['tablet'] ?? '') !== '' ? Tablets::eins((string)$e['tablet']) : null;
            if ($amTablet) {
                $o .= '<div class="fb-padstand">' . self::tag('steht am Tablet „' . $amTablet['name'] . '“', Tablets::verbunden($amTablet) ? 'ok' : 'warn')
                    . (Tablets::verbunden($amTablet) ? '' : ' <small class="muted">Das Tablet meldet sich gerade nicht.</small>')
                    . self::form('tablet-weg', $hier, 'inline') . '<button class="secondary mit-icon">' . self::ico('zurueck') . 'Vom Tablet nehmen</button></form></div>';
            }
            if ($link !== '') {
                $o .= '<div class="fb-qr"><div class="fb-qr-bild">' . Qr::svg($link, 'role="img" aria-label="QR-Code zum Fragebogen"') . '</div><div><p>Der Patient kann den Code auch direkt vom Bildschirm scannen.</p>'
                    . '<p class="fb-link"><code>' . fb_h($link) . '</code></p>';
                if (self::$r['einladen']) {
                    $n = $k->nachrichtenBereit();
                    $o .= '<div class="fb-aktionen">' . self::form('senden', $hier + ['weg' => 'druck'], 'inline') . '<button class="' . (self::$bon ? 'primary' : 'secondary') . ' mit-icon"' . (self::$bon ? (self::$bonAm !== '' ? ' title="Druckt' . fb_h(self::$bonAm) . '"' : '') : ' disabled title="Kein Bondrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“)"') . '>'
                        . self::ico('druck') . 'Erneut drucken</button></form>'
                        . self::form('senden', $hier + ['weg' => 'pad'], 'inline') . '<button class="secondary mit-icon"' . (self::$pad ? '' : ' disabled title="' . self::OHNE_PAD . '"') . '>'
                        . self::ico('pad') . 'Am Pad zeigen</button></form>' . self::tabletKnoepfe($hier)
                        . self::nachschicken($e, $hier, 'sms', $n['sms']) . self::nachschicken($e, $hier, 'email', $n['mail']) . '</div>' . self::fehltNoch($n);
                }
                $o .= '</div></div>';
            }
            if (self::$r['einladen']) $o .= '<div class="fb-aktionen">' . ($link !== '' && Einladungen::gebAenderbar($e) ? self::gebAendern($k, $e, $hier) : '') . self::form('zurueckziehen', ['id' => $e['id']], 'rechts') . '<button class="secondary mit-icon" data-frage="Einladung zurückziehen? Der Link gilt dann nicht mehr.">'
                . self::ico('zurueck') . 'Zurückziehen</button></form></div>';
            return $o . '</section>';
        }
        $o .= '<h2>' . fb_h($e['titel']) . '</h2><p class="muted">' . fb_h($e['name'])
            . ' · ' . ($e['status'] === 'zurueckgezogen' ? 'zurückgezogen' : 'abgelaufen') . ' · Link galt bis ' . date('d.m.Y', (int)$e['ablauf']) . '. Nicht ausgefüllt.</p>';
        $knoepfe = (self::$r['lesen'] && (int)($e['archiviert'] ?? 0) === 0 ? self::form('archivieren', $hier, 'inline') . self::ib('archiv', 'Archivieren') . '</form>' : '')
            . (self::$r['loeschen'] ? self::form('loeschen', $hier, 'inline') . self::ib('muell', 'Einladung löschen', 'rot', ' data-loeschen="Einladung löschen?"') . '</form>' : '');
        if ($knoepfe !== '') $o .= '<div class="fb-aktionen"><span class="rechts">' . $knoepfe . '</span></div>';
        return $o . '</section>';
    }

    /** Andere Telefonnummer/E-Mail als in T2med: Entscheidung des Praxisteams (Wunsch des Nutzers). */
    private static function kontaktFrage(\PraxisherzModul $k, array $e): string {
        $d = Uebertragung::kontaktOffen($k, $e);
        if (!$d) return '';
        $unbekannt = !empty($d['unbekannt']);      // Ablage per GDT oder erst danach bestätigt: T2med wurde nicht gefragt
        $zeilen = '';
        foreach (['telefon' => 'Telefonnummer', 'email' => 'E-Mail-Adresse'] as $art => $name) if (($d[$art] ?? '') !== '')
            $zeilen .= '<li>' . $name . ': ' . fb_h($unbekannt ? (string)$d[$art] : \PraxisherzKontaktFrage::satz((string)($d['t2_' . $art] ?? ''), (string)$d[$art])) . '</li>';
        $o = '<div class="fb-kontaktfrage"><p><b>' . ($unbekannt ? 'Kontaktdaten aus dem Bogen, noch nicht mit T2med verglichen.' : (!empty($d['geaendert']) ? \PraxisherzKontaktFrage::GEAENDERT : 'Der Patient hat andere Kontaktdaten angegeben.')) . '</b></p><ul>' . $zeilen . '</ul>'
            . ($unbekannt ? '<p class="muted klein">Beim Ablegen hat Praxisherz diese Angaben nicht mit T2med verglichen. Beim nächsten Öffnen mit „Fragebogen“ aus T2med vergleicht Praxisherz von selbst; stimmt alles, verschwindet diese Frage.</p>' : '')
            . (!empty($d['unklar']) ? '<p><b>' . \PraxisherzMarke::FRAGE . '</b></p><p>' . fb_h(\PraxisherzMarke::HINWEIS) . ' Gemeint ist der Akteneintrag mit diesen Kontaktdaten.</p>' : '');
        if (($d['wahl'] ?? '') !== '') {
            return $o . '<p class="muted klein">Gewählt: ' . (['ja' => 'in T2med ersetzen', 'zusatz' => 'in T2med zusätzlich eintragen'][$d['wahl']] ?? 'nur als Akteneintrag')
                . '. Wird ausgeführt, sobald der Patient in T2med mit „Fragebogen“ geöffnet wird.</p></div>';
        }
        if (!self::$r['lesen']) return $o . '</div>';
        $f = ['id' => $e['id'], 'stand' => Uebertragung::kontaktKennung($d)];
        $knopf = static fn(string $wahl, string $text, string $ico, string $art = 'secondary'): string => self::form('kontakt-wahl', $f + ['wahl' => $wahl], 'inline') . '<button class="' . $art . ' mit-icon">' . self::ico($ico) . $text . '</button></form>';
        if (!empty($d['unklar'])) return $o . '<div class="fb-aktionen">' . $knopf('da', \PraxisherzMarke::JA, 'haken') . $knopf('nein', \PraxisherzMarke::NEIN, 'hoch') . '</div></div>';
        $w = \PraxisherzKontaktFrage::ANTWORTEN;
        return $o . '<div class="fb-aktionen">' . $knopf('ja', $w['ersetzen'], 'haken', 'primary') . $knopf('zusatz', $w['zusatz'], 'plus') . $knopf('nein', $w['nicht'], 'dok') . '</div>'
            . '<p class="muted klein">Bei „' . $w['nicht'] . '“ steht die Angabe nur als Eintrag in der Akte.</p></div>';
    }

    /** Knopf je Tablet („Ans Tablet Wartezimmer“); $hier = Felder eines eigenen Formulars (bestehende Einladung) oder null (im Formular „einladen“). */
    private static function tabletKnoepfe(?array $hier): string {
        // Noch kein Tablet: Admins bekommen ein kleines Plus, das zur Karte „Tablets“ der Einstellungen führt (dort wird es angelegt und gekoppelt).
        if (!self::$tablets) return self::$r['admin'] ? '<a class="button secondary mit-icon fb-tablet-plus" href="' . fb_h(self::u('/einstellungen')) . '#tablets" title="Tablet (z. B. iPad im Wartezimmer) hinzufügen: '
            . 'öffnet die Einstellungen an der passenden Stelle">' . self::ico('plus') . 'Tablet</a>' : '';
        $o = '';
        foreach (self::$tablets as $t) {
            $knopf = '<button class="secondary mit-icon" name="weg" value="tablet:' . fb_h($t['id']) . '" title="' . (Tablets::verbunden($t) ? 'Der Fragebogen erscheint sofort auf dem Tablet'
                : 'Das Tablet meldet sich gerade nicht' . ((int)$t['gesehen'] > 0 ? ' (zuletzt ' . self::wann((int)$t['gesehen']) . ')' : ' (noch nicht gekoppelt)')) . '">' . self::ico('tablet')
                . fb_h(count(self::$tablets) === 1 ? 'Ans Tablet' : 'Tablet ' . $t['name']) . (Tablets::verbunden($t) ? '' : ' <span class="tag warn">aus</span>') . '</button>';
            $o .= $hier === null ? $knopf : self::form('senden', $hier, 'inline') . $knopf . '</form>';
        }
        return $o;
    }

    private static function einladen(\PraxisherzModul $k): string {
        $boegen = Boegen::alle(true);
        $o = '<section class="card fb-einladen" id="einladen"><h2>Neuen Fragebogen schicken</h2>';
        if (!Postfach::eingerichtet()) $o .= '<p class="fb-warnung">Der Briefkasten ist noch nicht verbunden' . (self::$r['admin'] ? '' : ' – bitte den Admin fragen') . '. Einladungen werden erst danach erreichbar.'
            . (self::$r['admin'] ? ' <a href="' . fb_h(self::u('/einstellungen')) . '#briefkasten">Briefkasten verbinden</a>' : '') . '</p>';
        if (!$boegen) return $o . '<p class="muted">Kein Fragebogen eingeschaltet' . (self::$r['vorlagen'] ? ' (<a href="' . fb_h(self::u('/vorlagen')) . '">Vorlagen</a>)' : '') . '.</p></section>';
        // Zweiter Entwurf C (Wahl des Nutzers 11.12.2026, der erste war zu unübersichtlich): links eine schlichte Liste mit Haken – Favoriten oben,
        // Gruppen, darunter die Kategorien zum Aufklappen –, rechts fest der Patient, die gewählten Bögen und die Versandknöpfe (ohne Scrollen erreichbar).
        // Ohne Skript: Zeilen mit Haken in der Reihenfolge der Liste.
        $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
        $boegen = Auswahl::sortiert($boegen, $k->benutzer());
        $favoriten = count(array_filter($boegen, static fn($b) => $b['favorit']));
        $zeilen = ['fav' => ''];
        foreach (Auswahl::kategorien($boegen) as $kat) $zeilen['k:' . $kat] = '';
        foreach ($boegen as $b) {
            $fragen = count(array_filter($b['daten']['bausteine'] ?? [], static fn($x) => $x['typ'] !== 'info'));
            $zeilen[$b['favorit'] ? 'fav' : 'k:' . $b['kategorie']] .= '<div class="fb-kachel" data-fb-bogen="' . $b['id'] . '" data-kat="' . fb_h($b['kategorie']) . '" data-fav="' . ($b['favorit'] ? '1' : '0') . '"' . (Lehranmeldung::hat($b['daten']) ? ' data-fb-lehr' : '') . ((string)Boegen::versicherung($b) !== '' ? ' data-fb-vers="' . Boegen::versicherung($b) . '"' : '') . ' data-suche="' . fb_h(mb_strtolower($b['titel'] . ' ' . $b['kurz'] . ' ' . $b['kategorie'])) . '">'
                . '<label class="fb-kachel-wahl"><input type="checkbox" name="boegen[]" value="' . $b['id'] . '" data-fb-wahl>' . self::bogenSymbol(Boegen::aussehen($b), 'klein')
                . '<b>' . fb_h($b['titel']) . '</b><small>' . fb_h($b['kurz'] !== '' ? $b['kurz'] : $fragen . ' Fragen') . '</small></label>'
                . '<button type="button" class="fb-stern" data-fb-stern aria-pressed="' . ($b['favorit'] ? 'true' : 'false') . '" title="Favorit (steht dann oben)" aria-label="' . fb_h($b['titel']) . ' als Favorit">'
                . self::ico($b['favorit'] ? 'stern-voll' : 'stern') . '</button>' . self::wegWahl($b) . '</div>';
        }
        $liste = '';
        foreach ($zeilen as $name => $inhalt) {
            $fav = $name === 'fav';
            // Favoriten stehen offen; die Kategorien sind zugeklappt, solange es Favoriten gibt.
            $abschnitt = '<details class="fb-abschnitt' . ($fav ? ' fav' : '') . '" data-fb-abschnitt="' . fb_h($name) . '"' . ($fav || !$favoriten ? ' open' : '') . '><summary>' . self::ico($fav ? 'stern-voll' : 'ordner')
                . '<span>' . ($fav ? 'Favoriten' : fb_h(substr($name, 2))) . '</span><small data-fb-zahl>' . substr_count($inhalt, 'class="fb-kachel"') . '</small></summary><div class="fb-abschnitt-liste" data-fb-liste>' . $inhalt . '</div></details>';
            // Gespeicherte Gruppen und „Zuletzt geschickt“ stehen gleich unter den Favoriten.
            if ($fav) $abschnitt .= '<div class="fb-gruppen" data-fb-gruppen hidden></div>';
            $liste .= $abschnitt;
        }
        $titel = array_column($boegen, 'titel', 'id');
        $zuletzt = array_values(array_filter(Auswahl::zuletzt($wer), static fn($id) => isset($titel[$id])));
        $mitte = '<div class="fb-mitte"><div class="fb-mitte-kopf"><input type="search" class="fb-suche" placeholder="Fragebogen suchen" aria-label="Fragebogen suchen" data-fb-suche>'
            . (self::$r['vorlagen'] ? '<a class="ib" href="' . fb_h(self::u('/vorlagen')) . '" title="Kategorien ändern (je Fragebogen unter Vorlagen)" aria-label="Kategorien ändern">' . self::ico('bearbeiten') . '</a>' : '') . '</div>'
            . '<div class="fb-kacheln" data-fb-kacheln>' . $liste . '</div>'
            . '<p class="muted" data-fb-leer-suche hidden>Kein Fragebogen passt zur Suche.</p>'
            . ($zuletzt ? '<div class="fb-zuletzt" data-fb-zuletzt><h3>Zuletzt geschickt</h3><div class="fb-zuletzt-liste">' . implode('', array_map(static fn($id) => '<button type="button" class="fb-zuletzt-knopf" data-fb-dazu="' . $id . '">'
                . self::ico('plus') . fb_h($titel[$id]) . '</button>', array_slice($zuletzt, 0, 6))) . '</div></div>' : '')
            . '<p class="muted klein" data-fb-ziehen-hinweis>Stern = Favorit · Ziehen oder Alt + Pfeil: eigene Reihenfolge</p></div>';
        $faktor = Einladungen::einstellungen()['faktor'];
        $n = $k->nachrichtenBereit();
        $korb = '<aside class="fb-korb">'
            . ($faktor === 'waehlen' ? '<label class="fb-check"><input type="checkbox" name="sms_code" value="1"> Zusätzlich einen Code per SMS verlangen</label>' : '')
            . ($faktor === 'sms' ? '<p class="muted klein">Der Patient bekommt zusätzlich einen Code per SMS (Einstellungen → Schutz und Gültigkeit).</p>' : '')
            . '<div class="fb-korb-teil" data-fb-korb-teil><h3>Schicken (<span data-fb-anzahl>0</span>)</h3><ol class="fb-korb-liste" data-fb-korb></ol>'
            . '<p class="muted klein" data-fb-lehr-info hidden>Anmeldung zur Lehrpraxis: Es genügt die E-Mail-Adresse. Name, Anschrift und alles Weitere fragt der Bogen; ein Geburtsdatum ist nicht nötig.</p>'
            . '<p class="fb-ablage" data-fb-ablage>Bitte einen Fragebogen anhaken</p><p class="muted klein" data-fb-korb-info hidden></p>'
            . '<details class="fb-gruppe-merken" data-fb-gruppe-merken hidden><summary>' . self::ico('ordner') . 'Als Gruppe merken</summary>'
            . '<label>Name der Gruppe<input maxlength="' . Auswahl::GRUPPE_NAME_MAX . '" placeholder="z. B. Neupatient privat" data-fb-gruppe-name></label>'
            . '<button type="button" class="secondary mit-icon" data-fb-gruppe-speichern>' . self::ico('haken') . 'Gruppe speichern</button>'
            . '<p class="muted klein">Gruppen gelten für alle im Team. Gleicher Name ersetzt die Gruppe.</p></details></div>'
            . self::versandwege($n)
            . self::fehltNoch($n)
            . '<p class="muted klein fb-gilt">Gültig ' . Einladungen::einstellungen()['link_tage'] . ' Tage, einmal ausfüllbar' . self::hilfe('Ein Klick auf einen der Knöpfe druckt bzw. verschickt sofort. Im Link stehen keine Patientendaten.') . '</p></aside>';
        $daten = ['gruppen' => Auswahl::gruppen(), 'max' => Auswahl::BOEGEN_MAX];
        $o .= str_replace('<form method="post"', '<form method="post" id="fb-einladen"', self::form('einladen', [], 'fb-einladen-form')) . '<input type="hidden" name="kontext" value="" data-fb-kontext><input type="hidden" name="reihenfolge" value="" data-fb-reihenfolge><input type="hidden" name="vers_selbst" value="">'
            . '<script type="application/json" id="fb-auswahl">' . str_replace('</', '<\/', (string)json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)) . '</script>'
            . '<div class="fb-ws" data-fb-ws>' . $mitte . $korb . '</div></form>';
        return $o . '</section>';
    }

    /** Wahl in der Zeile (Entwurf A, 22.12.2026): Gesetzlich | Privat | Patient fragen, daneben der Schalter „Vertretung“ – nur, wo der Bogen danach unterscheidet.
     *  Vorgewählt ist „Patient fragen“ (Wunsch des Nutzers 22.12.2026), bis das Verzeichnis die Versicherung kennt. */
    private static function wegWahl(array $b): string {
        $daten = ['versicherung' => Boegen::versicherung($b) ?? ''] + $b['daten'];
        $w = Wege::wahl($daten);
        if (!$w['versicherung'] && !$w['vertretung']) return '';
        $id = (int)$b['id'];
        $o = '';
        if ($w['versicherung']) foreach (Wege::VERSICHERUNG + [Wege::FRAGEN => 'Patient fragen'] as $v => $t) {
            $o .= '<label' . ($v === Wege::FRAGEN ? ' title="Der Fragebogen fragt den Patienten zuerst nach seiner Versicherung; die Antwort kommt ins Verzeichnis"' : '') . '><input type="radio" name="vers[' . $id . ']" value="' . $v . '" data-fb-vers-wahl' . ($v === Wege::FRAGEN ? ' checked' : '') . '><span>' . fb_h($t) . '</span></label>';
        }
        if ($w['vertretung']) $o .= '<label class="fb-weg-vt" title="Der Patient kommt zur Vertretung: kurzer Bogen"><input type="checkbox" name="vertr[' . $id . ']" value="1" data-fb-vertr-wahl><span>' . self::ico('haken') . 'Vertretung</span></label>';
        return '<div class="fb-weg" role="group" aria-label="' . fb_h($b['titel']) . ': für wen?" data-fb-weg="' . fb_h((string)json_encode(Wege::zahlen($daten))) . '"' . ($w['versicherung'] ? ' data-fb-weg-noetig' : '') . '>' . $o . '<small class="fb-weg-zahl" data-fb-weg-zahl aria-live="polite"></small></div>';
    }

    /** Titel und Einleitung je Fall (Bogen-Einstellungen); leer = Titel und Einleitung des Bogens. */
    private static function faelleFelder(array $d): string {
        $f = $d['faelle'] ?? [];
        $o = '<details class="fold"' . ($f ? ' open' : '') . '><summary><h3>Titel und Einleitung je Fall</h3><span class="muted klein">Gesetzlich, Privat, Vertretung</span></summary><p class="muted klein">Leer lassen heißt: Titel und Einleitung von oben gelten. „Vertretung und Privat“ nimmt sonst die der Vertretung.</p><div class="fb-raster">';
        foreach (Wege::FAELLE as $s => $t) $o .= '<fieldset class="fb-fall"><legend>' . fb_h($t) . '</legend><label>Titel<input name="faelle[' . $s . '][titel]" maxlength="80" value="' . fb_h((string)($f[$s]['titel'] ?? '')) . '"></label>'
            . '<label>Einleitung<textarea name="faelle[' . $s . '][einleitung]" rows="3" maxlength="3000">' . fb_h((string)($f[$s]['einleitung'] ?? '')) . '</textarea></label></fieldset>';
        return $o . '</div></details>';
    }

    /**
     * Versandknöpfe (Wahl des Nutzers 22.12.2026: der QR-Code ist der Hauptweg). Oben der QR-Code – gedruckt, am Pad, am Bildschirm –, darunter SMS, E-Mail und
     * Tablet; jeder Weg ist ein Klick. Groß und grün ist der erste QR-Weg, der hier wirklich geht: nie ein grauer Hauptknopf.
     */
    private static function versandwege(array $n): string {
        $haupt = self::$bon ? 'druck' : (self::$pad ? 'pad' : 'qr');
        $qr = [
            'druck' => ['druck', 'QR-Code drucken', 'Drucken', self::$bon, 'Druckt den QR-Code' . (self::$bonAm ?: ' auf dem Bondrucker'), 'Kein Bondrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“)'],
            'pad' => ['pad', 'QR-Code aufs Pad', 'Pad', self::$pad, 'Der QR-Code erscheint auf dem Unterschriftenpad', self::OHNE_PAD],
            'qr' => ['bild', 'QR-Code anzeigen', 'Zeigen', true, 'Der QR-Code steht dann groß hier am Bildschirm', ''],
        ];
        $o = '';
        // Der Hauptknopf steht auch im Quelltext zuerst: Enter im Formular löst ihn aus.
        foreach ([$haupt => $qr[$haupt]] + $qr as $weg => [$ico, $lang, $kurz, $geht, $titel, $fehlt]) {
            $o .= '<button class="' . ($weg === $haupt ? 'primary' : 'secondary') . ' mit-icon" name="weg" value="' . $weg . '" title="' . fb_h($geht ? $titel : $fehlt) . '"' . ($geht ? '' : ' disabled') . '>'
                . self::ico($ico) . ($weg === $haupt ? $lang : $kurz) . '</button>';
        }
        return '<div class="fb-wege"><h4 class="fb-weg-titel">QR-Code zum Scannen</h4><div class="fb-aktionen fb-wege-qr">' . $o . '</div>'
            . '<h4 class="fb-weg-titel">Oder schicken</h4><div class="fb-aktionen fb-wege-sonst' . (count(self::$tablets) > 1 ? ' viele' : '') . '">'
            . '<button class="secondary mit-icon" name="weg" value="sms" data-handy="telefon"' . ($n['sms'] ? '' : ' disabled title="SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS)"') . '>' . self::ico('sms') . '<span><span class="fb-per">Per </span>SMS</span></button>'
            . '<button class="secondary mit-icon" name="weg" value="email"' . ($n['mail'] ? '' : ' disabled title="E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail)"') . '>' . self::ico('mail') . '<span><span class="fb-per">Per </span>E-Mail</span></button>'
            . self::tabletKnoepfe(null) . '</div></div>';
    }

    /** Warum ein Knopf grau ist, als lesbare Zeile mit dem Weg zur Einstellung (core.js macht die Wege für Berechtigte anklickbar). */
    private static function fehltNoch(array $n): string {
        $fehlt = [];
        if (!self::$bon) $fehlt[] = 'Drucken: kein Bondrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“).';
        if (!self::$pad) $fehlt[] = 'Pad: kein Unterschriftenpad eingerichtet (' . ((self::$r['admin'] ?? false) ? '<a href="/signatur/einstellungen#pads">Signatur → Einstellungen → Unterschriftenpads</a>' : 'Signatur → Einstellungen → Unterschriftenpads') . ').';
        if (!$n['sms']) $fehlt[] = 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).';
        if (!$n['mail']) $fehlt[] = 'E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).';
        if ($fehlt && !(self::$r['admin'] ?? false)) $fehlt[] = 'Bitte den Admin fragen.';
        return $fehlt ? '<ul class="fb-fehlt muted klein"><li>' . implode('</li><li>', $fehlt) . '</li></ul>' : '';
    }

    /** Patient meldet, sein Geburtsdatum werde nicht angenommen: ändern und mit einem Klick auf demselben Weg noch einmal schicken. */
    private static function gebAendern(\PraxisherzModul $k, array $e, array $hier): string {
        $n = $k->nachrichtenBereit();
        $geht = array_filter(['sms' => $n['sms'] && Einladungen::handy((string)$e['telefon']) !== '', 'email' => $n['mail'] && $e['email'] !== '']);
        $zuletzt = array_values(array_intersect(array_reverse(explode(',', (string)$e['wege'])), array_keys($geht)));
        $weg = $zuletzt[0] ?? (string)(array_key_first($geht) ?? '');
        $fehlt = (string)$e['geburtsdatum'] === '';
        $was = $fehlt ? 'nachtragen' : 'ändern';
        $hinweis = $frage = '';
        if ($weg !== '') {
            ['eintrag' => $z, 'fremd' => $f] = Zentral::fremde($e, $weg === 'sms' ? (string)$e['telefon'] : '', $weg === 'sms' ? '' : (string)$e['email']);
            if ($f) [$hinweis, $frage] = [\PraxisherzPatienten::fremdHinweis(array_values($f), $z, fb_modul()), \PraxisherzPatienten::fremdFrage(array_values($f))];
        }
        return '<details class="fb-nachtrag"><summary class="button secondary mit-icon">' . self::ico('stift') . 'Geburtsdatum ' . $was . ($weg !== '' ? ' und neu schicken' : '') . '</summary>'
            . '<p class="muted klein">' . ($fehlt ? ((string)$e['anhang'] !== '' ? 'Danach öffnet sich der Bogen nur noch mit diesem Datum. ' : '') : 'Für den Fall, dass der Patient anruft, weil sein Geburtsdatum nicht angenommen wird. Bitte nur ändern, wenn Sie sicher mit dem Patienten sprechen; nennen Sie ihm nicht das gespeicherte Datum. ')
            . 'Der Link bleibt gleich. Berichtigen Sie das Datum bitte auch in T2med und im Verzeichnis (Praxis → Patienten).</p>'
            . self::form('geb-aendern', $hier) . $hinweis . '<label>Geburtsdatum<input type="date" name="geburtsdatum" required min="1900-01-01" max="' . date('Y-m-d') . '" value="' . fb_h((string)$e['geburtsdatum']) . '"></label>'
            . ($weg !== '' ? '<button class="primary mit-icon" name="weg" value="' . $weg . '"' . ($frage !== '' ? ' data-frage="' . fb_h($frage) . '"' : '') . '>' . self::ico($weg === 'sms' ? 'sms' : 'mail') . ($fehlt ? 'Nachtragen' : 'Ändern') . ' und per ' . ($weg === 'sms' ? 'SMS' : 'E-Mail') . ' schicken</button>' : '')
            . '<button class="' . ($weg !== '' ? 'secondary' : 'primary') . ' mit-icon" name="weg" value="">' . self::ico('haken') . ($weg !== '' ? 'Nur ' . $was : ($fehlt ? 'Nachtragen' : 'Ändern')) . '</button></form></details>';
    }

    /** SMS bzw. E-Mail aus einer offenen Einladung: mit Nummer oder Adresse ein Klick, sonst ein Feld zum Nachtragen. */
    private static function nachschicken(array $e, array $hier, string $weg, bool $geht): string {
        $sms = $weg === 'sms';
        $ico = self::ico($sms ? 'sms' : 'mail');
        $da = $sms ? Einladungen::handy((string)$e['telefon']) !== '' : $e['email'] !== '';
        if ($geht && $da) {
            ['eintrag' => $z, 'fremd' => $f] = Zentral::fremde($e, $sms ? (string)$e['telefon'] : '', $sms ? '' : (string)$e['email']);
            // Gehört die Nummer einem Heim oder einer Auskunftsperson, steht es am Knopf, ans Heim nur nach einer Rückfrage
            if ($f) return self::form('senden', $hier + ['weg' => $weg]) . \PraxisherzPatienten::fremdHinweis(array_values($f), $z, fb_modul()) . '<button class="secondary mit-icon"'
                . (($frage = \PraxisherzPatienten::fremdFrage(array_values($f))) !== '' ? ' data-frage="' . fb_h($frage) . '"' : '') . '>' . $ico . ($sms ? 'Per SMS' : 'Per E-Mail') . '</button></form>';
        }
        if (!$geht || $da) return self::form('senden', $hier + ['weg' => $weg], 'inline') . '<button class="secondary mit-icon"' . ($geht ? '' : ' disabled title="' . ($sms ? 'SMS' : 'E-Mail') . ' ist noch nicht eingerichtet"') . '>' . $ico . ($sms ? 'Per SMS' : 'Per E-Mail') . '</button></form>';
        return '<details class="fb-nachtrag"><summary class="button secondary mit-icon">' . $ico . ($sms ? 'SMS: Handynummer eintragen' : 'E-Mail: Adresse eintragen') . '</summary>' . self::form('senden', $hier + ['weg' => $weg])
            . '<label>' . ($sms ? 'Handynummer<input type="tel" name="angabe" maxlength="40" required autocomplete="off" placeholder="z. B. 0170 1234567">' : 'E-Mail-Adresse<input type="email" name="angabe" maxlength="254" required autocomplete="off">') . '</label>'
            . '<button class="primary mit-icon"' . ($sms ? ' data-handy="angabe"' : '') . '>' . $ico . 'Schicken</button></form></details>';
    }

    /**
     * Kontaktfelder des Patienten, hängen als Streifen (pk-anhang) unten an der Patientenkarte; fragebogen.js zeigt sie mit dem Patienten.
     * Sie gehören zum Formular „Schicken“ (form="fb-einladen"); Name, Geburtsdatum und Nummer füllt fragebogen.js aus der Karte.
     */
    private static function kontaktFelder(string $ablage): string {
        $f = ' form="fb-einladen"';
        return '<fieldset class="fb-patient-felder fb-pk-kontakt pk-anhang" data-fb-felder hidden><legend class="sr-only">Angaben zum Patienten</legend>'
            . '<input type="hidden" name="name" value=""' . $f . ' data-fb-feld="name"><input type="hidden" name="nummer" value=""' . $f . ' data-fb-nummer><div class="fb-raster">'
            . '<label>Geburtsdatum<input type="date" name="geburtsdatum"' . $f . ' data-fb-feld="geburtsdatum"></label>'
            . '<label>Geschlecht<select name="geschlecht"' . $f . ' data-fb-feld="geschlecht"><option value="">unbekannt</option><option value="w">weiblich</option><option value="m">männlich</option><option value="d">divers</option></select></label>'
            . '<label>Handynummer<input name="telefon" maxlength="40" inputmode="tel" autocomplete="off"' . $f . ' data-fb-feld="telefon"></label>'
            . '<label>E-Mail<input type="email" name="email" maxlength="254" autocomplete="off"' . $f . ' data-fb-feld="email"></label></div><div data-fb-fremd aria-live="polite"></div>'
            . '<p class="muted klein" data-fb-geb-fehlt hidden>Ohne Geburtsdatum geht der Fragebogen ohne die Sperre hinaus: Wer den Link hat, kann ihn öffnen. Der Patient gibt sein Geburtsdatum an, Sie prüfen es danach.</p>'
            . ($ablage !== '' ? '<p class="ph-ablage" data-fb-ablage-satz hidden>' . self::ico('haken') . ' ' . fb_h($ablage) . '</p>' : '') . '</fieldset>';
    }

    public static function start(\PraxisherzModul $k, string $meldung, array $q): string {
        $zaehler = Einladungen::zaehler();
        $reiter = isset(Einladungen::REITER[$q['reiter'] ?? '']) ? (string)$q['reiter'] : (self::$r['lesen'] ? 'ausgefuellt' : 'verschickt');
        if (!self::$r['lesen'] && in_array($reiter, ['ausgefuellt', 'ohne', 'abgelegt', 'archiv'], true)) $reiter = 'verschickt';
        $e = is_string($q['id'] ?? null) ? Einladungen::eins($q['id']) : null;
        if (!$e && self::$r['lesen'] && ($q['warn'] ?? '') === '1' && ($w = Warnzeichen::offene())) $e = Einladungen::eins((string)$w[0]['id']);      // von der Startseite: gleich das neueste Warnzeichen
        if (!$e && self::$r['lesen'] && ($q['warn'] ?? '') === '1' && $meldung === '') $meldung = '<p class="notice" role="status">Zurzeit ist kein Warnzeichen offen.</p>';      // jemand war schneller oder über die Suche
        if ($e && !self::$r['lesen'] && $e['vertretung'] === FesteLinks::MARKE) $e = null;
        // Patientenkarte der Basis (rot mit Herz „T2med“); fragebogen.js zeichnet sie, sobald ein Patient aus T2med im Tab gespeichert ist.
        // Ohne Patienten aus T2med: Auswahl aus dem Telefonbuch oder von Hand (Praxisherz.patientWahl), nur mit Recht zum Einladen.
        $ablage = $k->ohneAufrufBereit() || \PraxisherzGdt::an($k) ? 'Ausgefüllte Bögen werden mit Patientennummer und Geburtsdatum auch ohne Aufruf aus der Akte abgelegt.' : '';
        $platz = '<div class="pk-platz"><div id="fb-patient"' . (self::$r['einladen'] ? ' class="pk-gleich" data-wahl' : '') . '></div>' . (self::$r['einladen'] ? self::kontaktFelder($ablage) : '') . '</div>';
        $rechts = (self::$r['lesen'] && $zaehler['ohne'] > 0 ? '<div id="fb-wartet" data-offen="' . fb_h($e['id'] ?? '') . '"></div>' : '');
        $eReiter = $e ? Einladungen::reiter($e['status'], (int)$e['archiviert'], (string)$e['vertretung']) : '';
        if ($e) $rechts .= self::detail($k, $e, $eReiter);
        // Am Handy steht die Liste unter dem Formular: deshalb dort ein Verweis gleich unter dem Patientenkopf
        elseif (self::$r['lesen'] && ($n = Warnzeichen::anzahl()) > 0) $rechts = '<a class="fb-warnkurz" href="' . fb_h(self::u('/', ['warn' => '1'])) . '">' . self::ico('warnung') . '<span>' . $n . ($n === 1 ? ' Fragebogen' : ' Fragebögen') . ' mit Warnzeichen ansehen</span></a>' . $rechts;
        if (self::$r['einladen']) $rechts .= self::einladen($k);
        $offen = self::$r['lesen'] ? $zaehler['ausgefuellt'] + $zaehler['ohne'] + array_sum(array_diff_key(Warnzeichen::jeReiter(), ['ausgefuellt' => 1, 'ohne' => 1])) : 0;      // dazu Warnzeichen aus Akte und Archiv
        return self::kopfzeile('/', $offen, 'Fragebögen') . $meldung . $platz . '<div class="fb-zw">' . self::spalte($k, $e ? $eReiter : $reiter, $e ? $e['id'] : '', $zaehler, max(0, min(100000, (int)(is_string($q['ab'] ?? null) ? $q['ab'] : 0)))) . '<div class="fb-rechts">' . $rechts . '</div></div>' . (Einladungen::verfahren()['hybrid'] ? '' : self::verschluesselung());
    }

    /** Einstellungen → Briefkasten (auf der Startseite nur, wenn das Ersatzverfahren läuft): ob neue Einladungen mit dem hybriden (X25519 + ML-KEM-768) oder dem Ersatzverfahren (P-256) verschlüsselt werden. */
    private static function verschluesselung(): string {
        $v = Einladungen::verfahren();
        $alt = (int)Speicher::pdo()->query("SELECT COUNT(*) FROM einladungen WHERE status IN ('neu', 'offen') AND LENGTH(schluessel) < 200")->fetchColumn();
        $o = '<p class="muted klein fb-verschl" data-fb-verschluesselung="' . ($v['hybrid'] ? 'hybrid' : 'ersatz') . '">Verschlüsselung neuer Einladungen: '
            . ($v['hybrid'] ? self::tag('Hybridverfahren aktiv', 'ok') . \PraxisherzModul::hilfe('Das neueste Verfahren (X25519 + ML-KEM-768), auch gegen künftige Quantencomputer geschützt. Sie müssen nichts tun.')
                : self::tag('Ersatzverfahren', 'warn') . ' P-256 (bisheriges Verfahren). Das Hilfsprogramm für das Hybridverfahren (lib/mlkem.py) lässt sich auf diesem Server nicht starten: Python 3 fehlt oder ist beschädigt (Modul neu installieren).');
        if ($alt > 0) $o .= ' ' . $alt . ' offene ' . ($alt === 1 ? 'Einladung nutzt' : 'Einladungen nutzen') . ' noch das bisherige Verfahren (neu verschicken, um umzustellen).';
        return $o . '</p>';
    }

    // ---- Bon zum Ausdrucken ------------------------------------------------------------------------------------------------

    public static function druck(\PraxisherzModul $k, array $e, string $praxis, string $base): string {
        $link = Einladungen::link($k, $e);
        $host = (string)parse_url($link, PHP_URL_HOST);
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Fragebogen – QR-Code</title><link rel="stylesheet" href="' . fb_h($base) . '/assets/druck.css">'
            . '<script src="' . fb_h($base) . '/assets/fragebogen.js" defer></script></head><body class="fb-bon"><main>'
            . '<p class="praxis">' . fb_h($praxis !== '' ? $praxis : 'Ihre Praxis') . '</p><h1>' . fb_h($e['titel']) . '</h1><p>Bitte füllen Sie diesen Fragebogen vor Ihrem Termin aus. Einfach den Code mit der Handykamera scannen.</p>'
            . '<div class="qr">' . Qr::svg($link, 'role="img" aria-label="QR-Code"') . '</div><p class="klein">' . fb_h($host) . '<br>gültig bis ' . date('d.m.Y', (int)$e['ablauf']) . '</p>'
            . '<p class="klein">Zur Sicherheit werden Sie nach Ihrem Geburtsdatum gefragt. Ihre Angaben werden auf Ihrem Gerät verschlüsselt; nur die Praxis kann sie lesen.</p>'
            . '<p class="nicht-drucken"><button type="button" data-fb-drucken>Drucken</button></p></main></body></html>';
    }

    // ---- Vorlagen -----------------------------------------------------------------------------------------------------------

    public static function vorlagen(string $meldung, array $q): string {
        $o = self::kopfzeile('/vorlagen', 0, 'Vorlagen');
        $o .= $meldung;
        $id = (int)($q['id'] ?? 0);
        if ($id > 0 && is_string($q['sprache'] ?? null) && isset(Boegen::SPRACHEN[$q['sprache']])) {
            $b = Boegen::eins($id);
            if ($b) return $o . self::sprachfassung($b, $q['sprache']);
        }
        if ($id > 0 || ($q['neu'] ?? '') === '1') {
            $b = $id > 0 ? Boegen::eins($id) : null;
            $e = $b ? Entwurf::zumBogen($id) : Entwurf::eins((int)($q['entwurf'] ?? 0));
            return $o . self::editor($b, $e && $e['bogen'] === (int)($b['id'] ?? 0) ? $e : null);
        }
        $o .= ScoreAnsicht::reiter('') . '<div class="fb-werkzeuge"><a class="button primary mit-icon" href="' . fb_h(self::u('/vorlagen', ['neu' => '1'])) . '">' . self::ico('plus') . 'Neuer Fragebogen</a>'
            . self::kiKnopf('', 'Fragebogen', 'Was soll der Fragebogen abfragen? z. B. „Kurzer Bogen vor einer Reiseimpfung: Reiseziel, Dauer, Vorerkrankungen, Allergien“')
            . '<label class="button secondary mit-icon fb-import" data-ablage title="Datei wählen oder hierher ziehen">' . self::ico('import') . 'Importieren<input type="file" accept=".json,application/json" data-fb-import hidden></label>'
            . self::form('muster-neu', [], 'inline') . '<button class="secondary mit-icon" title="Mitgelieferte Muster, die Sie noch nicht in der neuesten Fassung haben, ausgeschaltet anlegen (Zusatz „neues Muster“)">'
            . self::ico('plus') . 'Muster neu hinzufügen</button></form>'
            . (($n = count(Boegen::unbenutzteMuster())) ? self::form('muster-weg', [], 'inline') . '<button class="secondary mit-icon" title="Alle Bögen mit dem Zusatz „neues Muster“, die ausgeschaltet, nie geändert und nie verschickt sind" data-loeschen="'
                . ($n === 1 ? 'Unbenutztes neues Muster löschen?' : $n . ' unbenutzte neue Muster löschen?') . '">' . self::ico('muell') . 'Neue Muster löschen (' . $n . ')</button></form>' : '')
            . '</div><section class="card">';
        $alle = Boegen::alle();
        usort($alle, static fn($x, $y) => (int)$y['aktiv'] <=> (int)$x['aktiv']);   // eingeschaltete zuerst, sonst Reihenfolge wie bisher
        $entwuerfe = Entwurf::alle();
        $offen = array_column($entwuerfe, null, 'bogen');
        $o .= (count($alle) > 9 ? '<input type="search" class="fb-suchfeld" data-filtert="#fb-liste" placeholder="Fragebogen suchen" aria-label="Fragebogen suchen">' : '') . '<ul class="fb-vorlagen" id="fb-liste">';
        foreach ($entwuerfe as $e) {
            if ($e['bogen'] !== 0) continue;
            $o .= '<li class="fb-aus">' . self::bogenSymbol(Boegen::aussehen($e), 'gross') . '<div><b>' . fb_h($e['titel'] !== '' ? $e['titel'] : 'Neuer Fragebogen') . '</b><small>' . self::tag('Entwurf', 'warn') . ' noch nicht übernommen · '
                . fb_h($e['von']) . ', ' . self::wann($e['geaendert']) . '</small></div><a class="ib" href="' . fb_h(self::u('/vorlagen', ['neu' => '1', 'entwurf' => $e['id']])) . '" title="Weiter bearbeiten" aria-label="Entwurf weiter bearbeiten">' . self::ico('stift') . '</a>'
                . self::form('entwurf-weg', ['entwurf' => $e['id']], 'inline') . self::ib('muell', 'Entwurf verwerfen', 'rot', ' data-loeschen="Entwurf verwerfen?"') . '</form></li>';
        }
        foreach ($alle as $b) {
            $fragen = count(array_filter($b['daten']['bausteine'] ?? [], static fn($x) => $x['typ'] !== 'info'));
            $o .= '<li' . ($b['aktiv'] ? '' : ' class="fb-aus"') . '>' . self::bogenSymbol(Boegen::aussehen($b), 'gross') . '<div><b>' . fb_h($b['titel']) . '</b>'
                . '<small>' . fb_h(Auswahl::kategorie($b)) . ' · ' . fb_h($b['kurz']) . ' · ' . $fragen . ' Fragen' . (($b['daten']['wertung']['aktiv'] ?? false) ? ' · mit Punkten' : '')
                . (($b['daten']['sprachen'] ?? []) ? ' · auch ' . fb_h(implode(', ', array_map(static fn($c) => Boegen::SPRACHEN_DE[$c] ?? strtoupper((string)$c), array_keys($b['daten']['sprachen'])))) : '') . ' · geändert ' . date('d.m.Y', $b['geaendert']) . '</small>'
                . (($e = $offen[$b['id']] ?? null) ? '<small>' . self::tag('Entwurf', 'warn') . ' Änderungen noch nicht übernommen · ' . fb_h($e['von']) . ', ' . self::wann($e['geaendert']) . '</small>' : '')
                . ($b['aktiv'] && Kurzbogen::ist($b['daten']) && Fachbaustein::sperre($b['daten']) !== '' ? '<small>' . self::tag('Briefkasten zu alt', 'err') . ' Lässt sich erst verschicken, wenn auf dem Webspace Fassung ' . Fachbaustein::AB_STOPP . ' läuft</small>' : '')
                . (($fehlt = Wege::luecken(['versicherung' => Boegen::versicherung($b) ?? ''] + $b['daten'])) ? '<small>' . self::tag('Privat unvollständig', 'err') . ' Privatpatienten bekommen nicht immer: ' . fb_h(implode(', ', array_map(static fn($f) => mb_strimwidth($f, 0, 45, '…'), array_slice($fehlt, 0, 3))) . (count($fehlt) > 3 ? ' und ' . (count($fehlt) - 3) . ' weitere' : '')) . '</small>' : '')
                . (!isset($offen[$b['id']]) && Vorsorge::fehlt($b) ? '<small>Neu: Fragen zu Vorarzt und Vorsorge (Check-up, Haut, Darm, Bauchschlagader) für gesetzlich Versicherte. ' . self::form('vorsorge-ergaenzen', ['id' => $b['id']], 'inline')
                    . '<button class="secondary klein" title="Setzt die Fragen vor Kontakt und Unterschrift ein. Danach können Sie alles ändern.">Fragen ergänzen</button></form> ' . self::form('vorsorge-nein', ['id' => $b['id']], 'inline') . '<button class="secondary klein" title="Diesen Hinweis bei „' . fb_h($b['titel']) . '“ nicht mehr zeigen">Nicht nötig</button></form></small>' : '') . '</div>'
                . self::schalter('bogen-aktiv', (int)$b['id'], (bool)$b['aktiv'], $b['titel'])
                . '<a class="ib" href="' . fb_h(self::u('/vorlagen/export', ['id' => $b['id']])) . '" title="Als Datei sichern" aria-label="' . fb_h($b['titel']) . ' als Datei sichern">' . self::ico('export') . '</a>'
                . '<a class="ib" href="' . fb_h(self::u('/vorlagen', ['id' => $b['id']])) . '" title="Bearbeiten" aria-label="' . fb_h($b['titel']) . ' bearbeiten">' . self::ico('stift') . '</a>'
                . self::form('bogen-kopieren', ['id' => $b['id']], 'inline') . self::ib('kopieren', 'Fragebogen „' . $b['titel'] . '“ kopieren') . '</form>'
                . self::form('bogen-loeschen', ['id' => $b['id']], 'inline') . self::ib('muell', 'Fragebogen „' . $b['titel'] . '“ löschen', 'rot', ' data-loeschen="Fragebogen löschen?"') . '</form></li>';
        }
        return $o . '</ul></section><p class="muted klein">Entwürfe werden nie verschickt. Verschickte Einladungen behalten den Stand des Fragebogens zum Zeitpunkt der Einladung.</p>';
    }

    /** Symbol und Farbe wählen (Entwurf C): aufklappbare Übersicht nach Gruppen, darunter die Farben; ohne Skript reine Auswahlknöpfe. */
    private static function symbolWahl(array $a): string {
        $o = '<details class="fb-symwahl" data-fb-symwahl><summary title="Symbol und Farbe wählen" aria-label="Symbol und Farbe wählen">' . self::bogenSymbol($a, 'gross') . '<span class="muted klein">Symbol</span></summary>'
            . '<div class="fb-symwahl-feld">';
        foreach (Boegen::SYMBOLE as $gruppe => $liste) {
            $knoepfe = '';
            foreach ($liste as $name) {
                if (!self::symbolDa($name) && $name !== $a['symbol']) continue;
                $knoepfe .= '<label class="fb-symknopf" title="' . fb_h($name) . '"><input type="radio" name="symbol" value="' . fb_h($name) . '"' . ($name === $a['symbol'] ? ' checked' : '') . '>' . self::ico($name) . '</label>';
            }
            if ($knoepfe !== '') $o .= '<fieldset><legend>' . fb_h($gruppe) . '</legend><div class="fb-symraster">' . $knoepfe . '</div></fieldset>';
        }
        $o .= '<fieldset><legend>Farbe</legend><div class="fb-farbraster"><label class="fb-farbknopf" title="Vorgabe"><input type="radio" name="farbe" value="0"' . ($a['farbe'] === 0 ? ' checked' : '') . '><span class="fb-sym"></span></label>';
        for ($n = 1; $n <= Boegen::FARBEN; $n++) {
            $o .= '<label class="fb-farbknopf" title="Farbe ' . $n . '"><input type="radio" name="farbe" value="' . $n . '"' . ($a['farbe'] === $n ? ' checked' : '') . '><span class="fb-sym pf-' . $n . '"></span></label>';
        }
        return $o . '</div></fieldset><p class="muted klein">Erscheint auf der Startseite in den Kacheln und vor dem Namen des Bogens in der Liste.</p></div></details>';
    }

    /** Editor (Editor 1, Wahl des Nutzers 22.12.2026): Abschnitte | Frage | Patientenansicht (editor.js). $e = offener Entwurf; $b = übernommener Bogen. */
    private static function editor(?array $b, ?array $e): string {
        $v = $e ?? $b;
        $d = ($v['daten'] ?? []) + ['einleitung' => '', 'bausteine' => [], 'wertung' => ['aktiv' => false, 'stufen' => []]];
        $stufen = implode("\n", array_map(static fn($s) => $s['ab'] . ': ' . $s['text'], $d['wertung']['stufen'] ?? []));
        $vers = $e ? (isset(Boegen::VERSICHERUNG[$d['versicherung'] ?? '-']) ? $d['versicherung'] : null) : ($b ? Boegen::versicherung($b) : '');
        $aussehen = $v ? Boegen::aussehen(['daten' => $d, 'muster' => $b['muster'] ?? '']) : ['symbol' => Boegen::SYMBOL_VORGABE, 'farbe' => 0];
        $js = ['bausteine' => $d['bausteine'], 'gliederung' => Gliederung::vorschlag($d['bausteine'], (string)($b['muster'] ?? '')), 'typen' => Boegen::TYPEN, 'geschlechter' => Boegen::GESCHLECHTER, 'rechnungen' => Boegen::RECHNUNGEN, 'eintraege' => Boegen::EINTRAGSARTEN,
            'eintragstypen' => Boegen::EINTRAEGE, 'einwilligungen' => Muster::einwilligungen(), 'gruppen' => Muster::gruppen(), 'arzt' => Kurzfassung::ARTEN, 'stopp' => array_map('strval', Warnzeichen::STOPP), 'stopptypen' => Warnzeichen::STOPP_TYPEN, 'arzttypen' => Kurzfassung::TYPEN,
            'zeichnen' => ['namen' => Zeichenbild::BILDER_NAMEN, 'bilder' => Zeichenbild::fuerEditor(), 'farben' => Zeichenbild::FARBEN], 'praxis' => Speicher::wert('praxis'), 'kasse' => Vertrag::liste(), 'zusatz' => Muster::geladen('privat')];
        if ($b && Vorsorge::fehlt(['daten' => $d + ['versicherung' => $vers], 'titel' => $v['titel']] + $b)) { [$i, $neu] = Vorsorge::einsatz($d['bausteine']); $js['vorsorge'] = ['vor' => (string)($d['bausteine'][$i]['id'] ?? ''), 'bausteine' => $neu]; }
        return '<section class="card fb-editor">' . self::form('bogen-speichern', ['id' => (int)($b['id'] ?? 0), 'entwurf' => (int)($e['id'] ?? 0), 'stand' => (int)($e['stand'] ?? 0), 'version' => (int)($b['version'] ?? 0)], 'fb-editor-form')
            . '<input type="hidden" name="daten" value="" data-fb-daten-feld>'
            . '<script type="application/json" id="fb-daten">' . str_replace('</', '<\/', (string)json_encode($js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)) . '</script>'
            . '<div class="fb-ed-leiste fb-speichern"><a class="button secondary" href="' . fb_h(self::u('/vorlagen')) . '">Zur Liste</a>'
            . '<span class="tag ok" role="status" data-fb-stand hidden></span>'
            . '<span class="fb-ed-rechtsbuendig"><button type="button" class="ib" data-fb-vor title="Wiederholen (Strg + Y)" aria-label="Wiederholen" hidden>' . self::ico('aktualisieren') . '</button>'
            . '<button type="button" class="secondary mit-icon" data-fb-rueck title="Letzten Schritt zurücknehmen (Strg + Z)" aria-label="Rückgängig" disabled>' . self::ico('rueckgaengig') . '<span>Rückgängig</span></button>'
            . '<button type="submit" form="fb-verwerfen" class="secondary" data-fb-verwerfen data-loeschen="Entwurf verwerfen?"' . ($e ? '' : ' hidden') . '>Verwerfen</button>'
            . '<button class="primary mit-icon" data-fb-uebernehmen title="Ab jetzt bekommen Patienten diese Fassung">' . self::ico('haken') . 'Übernehmen</button></span></div>'
            . ($e ? '<p class="fb-hinweis">Entwurf von ' . fb_h($e['von'] !== '' ? $e['von'] : 'jemandem aus dem Team') . ', ' . self::wann($e['geaendert']) . '. ' . ($b ? 'Patienten bekommen bis zum Übernehmen die bisherige Fassung.' : 'Der Bogen lässt sich erst nach dem Übernehmen verschicken.') . '</p>' : '')
            . (Kurzbogen::ist($d) && !($v['aktiv'] ?? true) ? '<p class="fb-hinweis fb-freigabe">Einschalten heißt fachliche Freigabe: Bitte liest vorher eine Ärztin oder ein Arzt alle Fragen und Warnzeichen, auch wer gewarnt wird: Patient und Praxis oder nur die Praxis.</p>' : '')
            . '<div class="fb-hinweis" data-fb-fehlt role="status" hidden></div>'
            . '<div class="fb-raster fb-kopfraster">' . self::symbolWahl($aussehen)
            . '<label>Titel<input name="titel" maxlength="80" value="' . fb_h((string)($v['titel'] ?? '')) . '"></label>'
            . '<label>Dieser Bogen ist für<select name="versicherung" data-fb-versicherung>' . ($vers === null ? '<option value="-" selected>– noch nicht festgelegt –</option>' : '')
            . implode('', array_map(static fn($w, $t) => '<option value="' . $w . '"' . ($vers === $w ? ' selected' : '') . '>' . fb_h($t) . '</option>', array_keys(Boegen::VERSICHERUNG), Boegen::VERSICHERUNG)) . '</select></label></div>'
            // Höchstens ein Hinweis (editor.js): für wen der Bogen ist bzw. fehlende Einwilligungen
            . '<p class="fb-hinweis" data-fb-bogen-hinweis role="status" hidden><span></span> <button type="button" class="secondary" data-fb-einw-einfuegen>Einwilligungen einfügen</button></p>'
            . '<details class="fold fb-bogen"><summary><h3>Bogen-Einstellungen</h3><span class="muted klein">Einleitung, Kategorie, Akteneintrag, Punkte</span></summary>'
            . '<label>Einleitung (erste Seite für den Patienten)<textarea name="einleitung" rows="3" maxlength="3000">' . fb_h((string)($d['einleitung'] ?? '')) . '</textarea></label>'
            . '<div class="fb-raster"><label class="fb-check"><input type="hidden" name="aktiv_vorher" value="' . (($v['aktiv'] ?? true) ? '1' : '0') . '"><input type="checkbox" name="aktiv" value="1"' . (($v['aktiv'] ?? true) ? ' checked' : '') . '> Eingeschaltet (kann verschickt werden)</label>'
            . '<label class="fb-check"><input type="checkbox" name="akte" value="1"' . (($d['akte'] ?? true) ? ' checked' : '') . '> Antworten als Akteneintrag in T2med schreiben</label>'
            . (Lehranmeldung::hat($d) ? '<label class="fb-check"><input type="checkbox" name="anrede" value="du"' . (($d['anrede'] ?? '') === 'du' ? ' checked' : '') . '> Studierende duzen (E-Mail, SMS und feste Hinweise)</label>' : '')
            . '<label>Kürzel des Akteneintrags<input name="kuerzel" maxlength="10" value="' . fb_h((string)($d['kuerzel'] ?? 'FB')) . '"></label>'
            . '<label>Kurzbeschreibung<input name="kurz" maxlength="120" value="' . fb_h((string)($v['kurz'] ?? '')) . '"></label>'
            // Kurzfragebogen: im Modul Telefon am Anliegen wählbar (Kurzbogen), mit eigenem SMS-Text und kurzer Gültigkeit
            . '<label class="fb-check"><input type="checkbox" name="kurzbogen" value="1"' . (Kurzbogen::ist($d) ? ' checked' : '') . '> Kurzfragebogen: im Telefon am Anliegen wählbar</label>'
            . '<label>Link gültig (Tage)<input type="number" name="link_tage" min="1" max="90" value="' . fb_h((string)($d['link_tage'] ?? '')) . '" placeholder="' . Einladungen::einstellungen()['link_tage'] . '"></label>'
            // Kategorie: ordnet die Kacheln beim Einladen (leer = Kategorie des Musters bzw. „Weitere“)
            . '<label>Kategorie<input name="kategorie" maxlength="' . Auswahl::KATEGORIE_MAX . '" list="fb-kategorien" value="' . fb_h(Auswahl::kategorieText($d['kategorie'] ?? '')) . '" placeholder="'
            . fb_h($b ? Auswahl::kategorie(['daten' => [], 'muster' => $b['muster'] ?? '']) : Auswahl::WEITERE) . '"></label><datalist id="fb-kategorien">'
            . implode('', array_map(static fn($x) => '<option value="' . fb_h($x) . '">', Auswahl::vorschlaege())) . '</datalist></div>'
            . self::faelleFelder($d)
            . '<details class="fold"' . (($d['wertung']['aktiv'] ?? false) ? ' open' : '') . '><summary><h3>Punkte zählen (Wertung)</h3></summary><label class="fb-check"><input type="checkbox" name="wertung" value="1"'
            . (($d['wertung']['aktiv'] ?? false) ? ' checked' : '') . '> Punkte zusammenzählen (Skalen und Punkte der Antworten)</label>'
            . '<label>Stufen, je Zeile „ab Punkte: Text“<textarea name="stufen" rows="4" placeholder="0: geringe Belastung&#10;10: mittlere Belastung">' . fb_h($stufen) . '</textarea></label></details></details>'
            // Handy und schmale Fenster: eine Spalte auf einmal
            . '<div class="vg-chips fb-ed-sicht" role="group" aria-label="Ansicht"><button type="button" class="vg-chip" data-fb-sicht="fragen">Fragen</button><button type="button" class="vg-chip" data-fb-sicht="frage">Bearbeiten</button>'
            . '<button type="button" class="vg-chip" data-fb-sicht="ansicht">Ansicht</button></div>'
            . '<div class="fb-ed" data-sicht="fragen"><div class="fb-gl"><input type="search" class="fb-suchfeld" data-fb-gl-suche placeholder="Frage suchen" aria-label="Frage suchen">'
            . '<p class="fb-hinweis" data-fb-gliedern hidden>Übersichtlicher mit Abschnitten. <button type="button" class="secondary">In Abschnitte gliedern</button></p>'
            . (isset($js['vorsorge']) ? '<p class="fb-hinweis" data-fb-vorsorge>Neu: Fragen zu Vorarzt und Vorsorge (Check-up, Haut, Darm, Bauchschlagader). <button type="button" class="secondary">Fragen ergänzen</button></p>' : '')
            . '<ol class="fb-gliederung" data-fb-gliederung></ol><p class="muted klein" data-fb-leer hidden>Noch keine Fragen.</p><p class="muted klein" data-fb-nichts hidden>Keine passende Frage.</p>'
            . '<div class="fb-gl-neu"><button type="button" class="primary" data-fb-neu title="Neue Frage hinter der gewählten">+ Frage</button><button type="button" class="secondary" data-fb-neu-abschnitt title="Mit der gewählten Frage beginnt ein neuer Abschnitt; der Patient sieht den Namen über den Fragen">+ Abschnitt</button>'
            . '<details class="fb-gruppen" data-fb-gruppen><summary class="button secondary">+ Gruppe</summary><div></div></details></div></div>'
            . '<div class="fb-ed-mitte"><h3 class="fb-ed-wo" data-fb-wahl-titel>Frage</h3><div data-fb-bausteine></div><div class="fb-ed-weiter"><button type="button" class="secondary" data-fb-naechste>Nächste Frage</button></div></div>'
            . '<div class="fb-ed-patient"><h3>So sieht es der Patient</h3><div class="fb-als" data-fb-als></div>'
            . '<div class="fb-geraet"><iframe title="Patientenansicht" data-fb-vorschau></iframe><p data-fb-vorschau-platz>Wird geladen …</p></div>'
            . '<button type="button" class="secondary" data-fb-dorthin hidden>Diese Frage bearbeiten</button></div></div>'
            . '<noscript><p class="error">Der Editor braucht JavaScript.</p></noscript></form>'
            . '<form method="post" id="fb-verwerfen" action="' . fb_h(self::u('/')) . '"><input type="hidden" name="praxisherz-csrf" value="' . fb_h(self::$csrf) . '"><input type="hidden" name="aktion" value="entwurf-weg"><input type="hidden" name="entwurf" value="' . (int)($e['id'] ?? 0)
            . '"><input type="hidden" name="zurueck" value="editor"></form><script src="' . fb_h(fb_basis() . '/assets/editor.js' . self::pruefwert('editor.js')) . '" defer></script></section>' . ($b ? self::festerLink($b) . self::sprachenKarte($b) : '');
    }

    /** Fester Link des Bogens (Entwurf C): Schalter, Adresse, QR-Code. */
    private static function festerLink(array $b): string {
        if (Lehranmeldung::hat($b['daten'])) return '';
        $l = FesteLinks::zumBogen((int)$b['id']);
        $an = $l && (int)$l['an'] === 1;
        $o = '<section class="card fb-fest" id="fester-link"><div class="fb-fest-kopf"><h2>Fester Link' . self::hilfe('Ein Link für alle: Homepage, Bestätigung eines Termins oder QR-Code im Wartezimmer. Der Patient gibt selbst an, wer er ist; der Bogen liegt danach unter „Ohne Patient“, bis Sie ihn zuordnen.')
            . '</h2>' . ($an && !$b['aktiv'] ? self::tag('Fragebogen ist ausgeschaltet', 'warn') : '') . self::schalter('fest-schalten', (int)$b['id'], $an, 'Fester Link') . '</div>';
        if (!Postfach::eingerichtet()) return $o . '<p class="muted">Dafür zuerst den Briefkasten verbinden (Einstellungen → Briefkasten).</p></section>';
        if (!FesteLinks::moeglich()) return $o . '<p class="fb-hinweis">' . fb_h(Fachbaustein::ZU_ALT) . ', dann gehen feste Links (Einstellungen → Briefkasten).</p></section>';
        if (Anlagen::hat($b['daten'])) $o .= '<p class="fb-hinweis">„Dokumente hochladen“ erscheint nur bei Einladungen, nicht über den festen Link: Ihn kann jeder öffnen und beliebige Dateien schicken.</p>';
        if (!$an) return $o . '</section>';
        $url = FesteLinks::url($l);
        return $o . '<p class="fb-link"><code>' . fb_h($url) . '</code></p><div class="fb-aktionen"><button type="button" class="primary" data-copy="' . fb_h($url) . '">Link kopieren</button>'
            . '<a class="button secondary mit-icon" href="' . fb_h(self::u('/fester-link/' . (int)$b['id'] . '.pdf')) . '" target="_blank" rel="noopener">' . self::ico('bild') . 'QR-Code drucken</a>'
            . '<a class="button secondary mit-icon" href="' . fb_h($url) . '" target="_blank" rel="noopener noreferrer">' . self::ico('auge') . 'Ausprobieren</a></div>'
            . '<p class="muted klein">In T2med beim passenden Termintyp in die Bestätigung einfügen. Der Link muss ganz bleiben, auch der Teil hinter #.</p></section>';
    }

    /** Sprachfassungen eines Bogens: vorhandene ansehen/ändern, neue mit DeepL erzeugen. */
    private static function sprachenKarte(array $b): string {
        $da = $b['daten']['sprachen'] ?? [];
        $o = '<section class="card" id="sprachen"><h2>Sprachfassungen' . self::hilfe('Der Patient wählt die Sprache auf der ersten Seite des Fragebogens. Antworten zum Ankreuzen erscheinen hier immer auf Deutsch; Freitexte lassen sich mit der lokalen Übersetzung ins Deutsche übersetzen.') . '</h2><ul class="fb-sprachen">';
        foreach (Boegen::SPRACHEN as $code => $name) {
            if ($code === 'de') continue;
            $vorhanden = isset($da[$code]);
            $o .= '<li><b>' . fb_h(Boegen::SPRACHEN_DE[$code]) . '</b> <small class="muted">' . fb_h($name) . '</small> ' . ($vorhanden ? self::tag('vorhanden', 'ok') : '')
                . ($vorhanden ? '<a class="ib" href="' . fb_h(self::u('/vorlagen', ['id' => $b['id'], 'sprache' => $code])) . '" title="Ansehen und verbessern" aria-label="' . fb_h(Boegen::SPRACHEN_DE[$code]) . ' ansehen">' . self::ico('stift') . '</a>' : '')
                . (self::$deepl ? self::form('sprache-deepl', ['id' => $b['id'], 'sprache' => $code], 'inline') . '<button class="ib" title="' . ($vorhanden ? 'Mit DeepL neu übersetzen (ersetzt Änderungen)' : 'Mit DeepL übersetzen')
                    . '" aria-label="' . fb_h(Boegen::SPRACHEN_DE[$code]) . ' mit DeepL übersetzen"' . ($vorhanden ? ' data-frage="Neu übersetzen? Eigene Änderungen gehen verloren."' : '') . '>' . self::ico('sprache') . '</button></form>' : '')
                . '</li>';
        }
        $o .= '</ul>';
        if (!self::$deepl) $o .= '<p class="muted klein">Für die Übersetzung mit DeepL unter Einrichtung → Verbindungen → Übersetzung „Übersetzung (DeepL)“ einrichten (Admin). Es gehen nur Texte der Vorlage an DeepL, nie Antworten.</p>';
        return $o . '</section>';
    }

    /** Eine Sprachfassung: links Deutsch, rechts die Übersetzung zum Verbessern. */
    private static function sprachfassung(array $b, string $code): string {
        $sp = $b['daten']['sprachen'][$code] ?? ['titel' => '', 'einleitung' => '', 'bausteine' => []];
        $rtl = $code === 'ar' ? ' dir="rtl"' : '';
        // Jedes Feld nennt für Bildschirmleser, wozu es gehört (Übersetzung des Textes links daneben).
        $feld = static function (string $name, string $wert, bool $lang = false, string $vorlage = '') use ($code, $rtl): string {
            $vorlage = trim((string)preg_replace('/\s+/u', ' ', $vorlage));
            $aria = ' aria-label="' . fb_h('Übersetzung (' . Boegen::SPRACHEN_DE[$code] . ')' . ($vorlage !== '' ? ': ' . mb_substr($vorlage, 0, 80) : '')) . '"';
            return $lang
                ? '<textarea name="' . fb_h($name) . '" rows="3" lang="' . $code . '"' . $rtl . $aria . '>' . fb_h($wert) . '</textarea>'
                : '<input name="' . fb_h($name) . '" value="' . fb_h($wert) . '" lang="' . $code . '"' . $rtl . $aria . '>';
        };
        $o = '<section class="card fb-sprachfassung"><div class="fb-detail-kopf"><div><h2>' . fb_h($b['titel']) . ' – ' . fb_h(Boegen::SPRACHEN_DE[$code]) . '</h2>'
            . '<p class="muted">Maschinell übersetzt – bitte von jemandem prüfen lassen, der die Sprache spricht.</p></div>'
            . '<a class="button secondary" href="' . fb_h(self::u('/vorlagen', ['id' => $b['id']])) . '#sprachen">Zurück zum Fragebogen</a></div>'
            . self::form('sprache-speichern', ['id' => $b['id'], 'sprache' => $code]) . '<table class="fb-sprachtabelle"><tr><th>Deutsch</th><th>' . fb_h(Boegen::SPRACHEN_DE[$code]) . '</th></tr>'
            . '<tr><td>' . fb_h($b['titel']) . '</td><td>' . $feld('titel_sprache', (string)($sp['titel'] ?? ''), false, (string)$b['titel']) . '</td></tr>'
            . '<tr><td>' . nl2br(fb_h((string)$b['daten']['einleitung'])) . '</td><td>' . $feld('einleitung_sprache', (string)($sp['einleitung'] ?? ''), true, (string)$b['daten']['einleitung']) . '</td></tr>';
        foreach ($b['daten']['faelle'] ?? [] as $fall => $felder) foreach ($felder as $f => $w) {
            $o .= '<tr><td><small class="muted">' . fb_h(Wege::FAELLE[$fall]) . '</small><br>' . nl2br(fb_h((string)$w)) . '</td><td>' . $feld('faelle_sprache[' . $fall . '][' . $f . ']', (string)($sp['faelle'][$fall][$f] ?? ''), $f === 'einleitung', (string)$w) . '</td></tr>';
        }
        foreach ($b['daten']['bausteine'] as $x) {
            if ($x['typ'] === 'ergebnis') continue;
            $t = $sp['bausteine'][$x['id']] ?? [];
            foreach (Boegen::UEBERSETZBAR as $f) {
                if (($x[$f] ?? '') === '') continue;
                $o .= '<tr><td>' . nl2br(fb_h((string)$x[$f])) . '</td><td>' . $feld('t[' . $x['id'] . '][' . $f . ']', (string)($t[$f] ?? ''), $f === 'text', (string)$x[$f]) . '</td></tr>';
            }
            foreach (Fachbaustein::bezeichnungen($x) as $i => $opt) {
                $o .= '<tr class="fb-opt"><td>– ' . fb_h($opt) . '</td><td>' . $feld('t[' . $x['id'] . '][optionen][' . $i . ']', (string)($t['optionen'][$i] ?? ''), false, $opt) . '</td></tr>';
            }
        }
        return $o . '</table><div class="fb-aktionen"><button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button></form>'
            . self::form('sprache-loeschen', ['id' => $b['id'], 'sprache' => $code], 'rechts') . self::ib('muell', 'Sprachfassung löschen', 'rot', ' data-loeschen="Sprachfassung löschen?"') . '</form></div></section>';
    }

    // ---- Einstellungen ------------------------------------------------------------------------------------------------------

    /** Einstellungen → Tablets: anlegen, koppeln (QR-Code), umbenennen, entfernen. */
    private static function tabletsKarte(\PraxisherzModul $k, array $q): string {
        $o = '<section class="card" id="tablets" data-symbol="pad"><h2>Tablets ' . self::hilfe('Ein Tablet (z. B. ein iPad im Wartezimmer) zeigt eine Seite des Briefkastens. Sie schicken einen Fragebogen mit einem Klick dorthin; '
            . 'am Tablet stehen dann nur die Initialen, und der Patient tippt sein Geburtsdatum ein. Danach kehrt das Tablet von selbst zum Ruhebild zurück. '
            . 'Das Tablet braucht nur Internet, keinen Zugang zum Praxisnetz.') . '</h2>';
        if (!Postfach::eingerichtet()) return $o . '<p class="muted">Bitte zuerst den Briefkasten verbinden (Einstellungen → Briefkasten).</p></section>';
        $offen = is_string($q['tablet'] ?? null) ? $q['tablet'] : '';
        $liste = Tablets::liste();
        if (!$liste) $o .= '<p class="muted leerstand">Noch kein Tablet angelegt.</p>';
        foreach ($liste as $t) {
            $an = Tablets::verbunden($t);
            $wartet = Tablets::wartet($t);
            $gilt = (int)$t['koppel_bis'] > time();
            $o .= '<details class="fold fb-tablet"' . ($offen === $t['id'] ? ' open' : '') . '><summary><b>' . fb_h($t['name']) . '</b> '
                . ($an ? self::tag('verbunden', 'ok') : self::tag((int)$t['gesehen'] > 0 && !$wartet ? 'zuletzt ' . self::wann((int)$t['gesehen']) : 'noch nicht gekoppelt', 'warn'))
                . ($t['auftrag'] !== '' ? ' ' . self::tag('zeigt einen Fragebogen') : '') . (Tablets::mehrere($t) ? ' ' . self::tag('auf mehreren Geräten', 'err') : '') . '</summary><div class="fb-tablet-innen">'
                . (Tablets::mehrere($t) ? '<p class="fb-warnung">Mehrere Geräte nutzen diesen Koppel-Code zur gleichen Zeit. Bitte tippen Sie auf „Neu koppeln“ und scannen Sie den neuen Code mit Ihrem Tablet. Alle anderen Geräte kommen dann nicht mehr hinein. Für ein zweites Tablet der Praxis legen Sie bitte einen eigenen Eintrag an.</p>' : '');
            $code = (int)$t['gekoppelt'] === 0 && (!Tablets::einmal() || ($wartet && $gilt));        // sonst gibt es nichts zu scannen
            if (!$code) $o .= $wartet ? '<p>Der Code ist abgelaufen. Mit einem neuen Code koppeln Sie das Tablet.</p>'
                : (Tablets::frueher($t) ? '<p>Dieses Tablet läuft noch mit einem früheren Code, der nicht abläuft. Es arbeitet normal weiter. Sicherer ist ein neuer Code: Er gilt nur einmal. Dafür „Neu koppeln“ klicken und den neuen Code scannen.</p>'
                    : '<p>Gekoppelt ' . self::wann((int)$t['gekoppelt']) . '. Der Code von damals gilt nicht mehr.</p>');
            else try {
                $link = Tablets::koppelLink($k, $t);
                $o .= '<div class="fb-qr"' . ($wartet ? ' data-fb-koppeln="' . fb_h($t['id']) . '" data-bis="' . (int)$t['koppel_bis'] . '"' : '') . '><div class="fb-qr-bild">' . Qr::svg($link, 'role="img" aria-label="QR-Code zum Koppeln"') . '</div><div>' . ($wartet ? '<p><b data-fb-rest>Gilt noch '
                    . max(1, (int)ceil(((int)$t['koppel_bis'] - time()) / 60)) . ' Minuten</b> und nur für ein Tablet.</p>' : '') . '<ol class="schritte">'
                    . ($wartet ? '<li>Am Tablet die Kamera öffnen und diesen Code scannen.</li>'
                        . '<li>iPad: In Safari auf „Teilen“ → „Zum Home-Bildschirm“ tippen und die Seite über das neue Symbol starten. Erst dann verbindet sich das Tablet.</li>'
                        . '<li>Es erscheint die Uhrzeit mit dem Namen der Praxis. Fertig, der Code ist verbraucht.</li>'
                        : '<li>Am Tablet die Kamera öffnen und diesen Code scannen. Es erscheint die Uhrzeit mit dem Namen der Praxis.</li>'
                        . '<li>iPad: In Safari auf „Teilen“ → „Zum Home-Bildschirm“ tippen. Vom neuen Symbol gestartet, läuft die Seite ohne Adresszeile.</li>')
                    . '<li>Damit niemand die Seite verlässt: Einstellungen → Bedienungshilfen → „Geführter Zugriff“ einschalten und in der Seite dreimal die Seitentaste drücken. '
                    . 'Unter Anzeige &amp; Helligkeit die automatische Sperre auf „Nie“ stellen und das Tablet am Strom lassen.</li></ol>'
                    . '<p class="muted klein">' . ($wartet ? 'Bei Verlust des Geräts „Neu koppeln“ oder das Tablet entfernen.'
                        : 'Der Code ist wie ein Schlüssel für dieses Tablet: bitte nicht fotografieren oder weitergeben. Bei Verlust des Geräts „Neu koppeln“ oder das Tablet entfernen.'
                            . (Postfach::fassung() !== '' ? ' Damit der Code künftig nur einmal gilt, bitte den Briefkasten auf dem Webspace aktualisieren (<a href="#briefkasten-neu">Anleitung</a>).' : '')) . '</p></div></div>';
            } catch (\Throwable) {
                $o .= '<p class="fb-warnung">Der Zugang dieses Tablets ist nicht lesbar. Bitte „' . ($wartet ? 'Neuen Code zeigen' : 'Neu koppeln') . '“ klicken.</p>';
            }
            $o .= '<div class="fb-aktionen">' . self::form('tablet-name', ['id' => $t['id']], 'inline fb-tablet-name') . '<input name="name" maxlength="40" required value="' . fb_h($t['name']) . '" aria-label="Name des Tablets">'
                . '<button class="secondary">Umbenennen</button></form>'
                . self::form('tablet-koppeln', ['id' => $t['id']], 'inline') . ($wartet ? '<button class="' . ($gilt ? 'secondary' : 'primary') . ' mit-icon">' . self::ico('dreh') . 'Neuen Code zeigen</button></form>'
                    : '<button class="secondary mit-icon" data-frage="Neuen QR-Code erzeugen? Das bisher verbundene Gerät kommt dann nicht mehr hinein.">' . self::ico('dreh') . 'Neu koppeln</button></form>')
                . self::form('tablet-loeschen', ['id' => $t['id']], 'inline rechts') . self::ib('muell', 'Tablet entfernen', 'rot', ' data-loeschen="Tablet entfernen?"') . '</form></div></div></details>';
        }
        if (count($liste) < Tablets::MAX) $o .= self::form('tablet-neu', [], 'fb-tablet-neu') . '<label>Neues Tablet<input name="name" maxlength="40" required placeholder="z. B. Wartezimmer"></label>'
            . '<button class="' . ($liste ? 'secondary' : 'primary') . ' mit-icon">' . self::ico('plus') . 'Tablet hinzufügen</button></form>';
        return $o . '</section>';
    }

    /** Stand der Echtheitsprüfung des Briefkastens (Absatz unter der Verbindung). */
    private static function echtheit(): string {
        $p = Pruefung::stand();
        $tag = !$p ? self::tag('noch nicht geprüft', 'warn') : match ($p['stufe']) {
            'ok' => self::tag('Dateien unverändert ' . self::wann((int)$p['zeit']), 'ok'),
            'abweichung' => self::tag('VERÄNDERT ' . self::wann((int)$p['zeit']), 'err'),
            'unbekannt' => self::tag('nicht vergleichbar ' . self::wann((int)$p['zeit']), 'warn'),
            default => self::tag('Prüfung nicht möglich ' . self::wann((int)$p['zeit']), 'warn'),
        };
        $a = Pruefung::alarm();
        $vorfall = !$a ? '' : '<div class="fb-warnung"><p><b>Der Briefkasten ' . ($a['vorbei'] === 0 ? 'ist verändert (seit ' . fb_h(self::wann((int)$a['zeit'])) . ').' : 'war verändert (' . fb_h(self::wann((int)$a['zeit'])) . '), seit ' . fb_h(self::wann((int)$a['vorbei'])) . ' stimmt er wieder.')
            . '</b> ' . fb_h($a['meldung']) . '</p><p>Haben Sie ihn nicht selbst aktualisiert: 1. Den Webspace neu aufsetzen, am besten mit einer neuen Subdomain, und die Passwörter dort ändern. 2. Den Briefkasten neu einrichten (neuer Verbindungsschlüssel). '
            . '3. Offene Einladungen zurückziehen und neu schicken. 4. Auf jedem Tablet die Websitedaten im Browser löschen und es neu koppeln.</p>'
            . self::form('briefkasten-bestaetigen', [], 'inline') . '<button class="secondary mit-icon" data-frage="Webspace geprüft?" title="Beendet den Hinweis und prüft gleich noch einmal.">' . self::ico('haken') . 'Geprüft, Hinweis beenden</button></form></div>';
        return $vorfall . '<p>Echtheit der Seiten und Skripte: ' . $tag . ($p && $p['stufe'] !== 'ok' ? ' ' . fb_h($p['meldung']) : '')
            . self::hilfe('Die Antworten werden im Browser des Patienten mit Skripten verschlüsselt, die der Webspace ausliefert. Dieser Server ruft die öffentlichen Seiten und Skripte in unregelmäßigen Abständen wie ein Patient ab und vergleicht sie mit den erwarteten Prüfsummen. '
                . 'Das ist nur ein Frühwarnsystem und ersetzt keinen sicheren Webspace: Wer ihn übernimmt und die Prüfung kennt, kann ihr die echten und nur Patienten veränderte Dateien zeigen. Das bemerkt sie nicht. Es werden keine Patientendaten übertragen.') . '</p>';
    }

    public static function einstellungen(\PraxisherzModul $k, string $meldung, array $q = []): string {
        $e = Einladungen::einstellungen();
        $s = Postfach::stand();
        $o = self::kopfzeile('/einstellungen', 0, 'Einstellungen') . $meldung . '<div data-einst>';
        // Ein Bereich je Thema mit mehreren Teilen
        $thema = static fn(string $id, string $titel, string $symbol, string $teile): string => '<section class="einst-thema" id="' . $id . '" data-titel="' . $titel . '" data-symbol="' . $symbol . '">' . $teile . '</section>';
        $bk = '<section class="card" id="briefkasten" data-symbol="link"><h2>Briefkasten</h2>';
        $fassung = Postfach::fassung();
        if (Postfach::eingerichtet()) {
            $bk .= '<p>Verbunden mit <code>' . fb_h(Postfach::adresse()) . '</code>. ' . ($s ? ($s['ok'] ? self::tag('Abgleich ' . self::wann((int)$s['zeit']), 'ok') : '') : self::tag('noch kein Abgleich', 'warn')) . '</p>'
                . ($s && !$s['ok'] ? '<p class="error">Abgleich fehlgeschlagen ' . fb_h(self::wann((int)$s['zeit'])) . ': ' . fb_h($s['meldung']) . '</p>' : '')
                . self::echtheit()
                . '<p>Fassung auf dem Webspace: ' . ($fassung !== '' ? '<b>' . fb_h($fassung) . '</b>' : self::tag('noch nicht bekannt', 'warn')) . '</p>'
                . (Umschlag::zuAlt() ? '<p class="fb-warnung">' . fb_h(Fachbaustein::ZU_ALT . '. ' . Umschlag::HINWEIS) . ' <a href="#briefkasten-neu">So geht es</a></p>' : '')
                . '<div class="fb-aktionen">' . self::form('abgleich', ['zurueck' => 'einstellungen'], 'inline') . '<button class="secondary mit-icon">' . self::ico('dreh') . 'Verbindung prüfen</button></form>'
                . self::form('briefkasten-pruefen', [], 'inline') . '<button class="secondary mit-icon">' . self::ico('haken') . 'Auf Veränderung prüfen</button></form>'
                . self::form('briefkasten-trennen', [], 'inline') . '<button class="secondary" data-loeschen="Verbindung zum Briefkasten trennen?" title="Praxisherz holt vorher alles ab und leert den Briefkasten. Offene Links öffnen sich dann nicht mehr.">Verbindung trennen</button></form></div>';
        } else {
            $bk .= '<p>Der Briefkasten ist ein kleines Programm auf einer eigenen Subdomain der Praxis (z. B. <code>fragebogen.praxis-beispiel.example.org</code>). Dort öffnen Patienten den Link; '
                . 'ihre Antworten liegen dort nur verschlüsselt, bis dieser Server sie abholt.</p>';
        }
        $bk .= '<details class="how"' . (Postfach::eingerichtet() ? '' : ' open') . '><summary>' . (Postfach::eingerichtet() ? 'Adresse oder Schlüssel ändern' : 'Briefkasten verbinden') . '</summary>'
            . '<ol class="schritte"><li>Im Webspace eine Subdomain anlegen, z. B. <code>fragebogen.…</code>, mit SSL-Zertifikat und „immer HTTPS“. Am sichersten in einem eigenen Webspace-Paket (Abonnement) mit eigenem Zugang, getrennt von der Praxis-Homepage: Im selben Paket könnte eine gehackte Homepage die Dateien des Briefkastens lesen und ändern.</li>'
            . '<li>Den Ordner <code>briefkasten</code> aus dem Praxisherz-Repository dorthin bringen (Git oder FTP) und als Zielordner der Subdomain <code>briefkasten/public</code> einstellen.</li>'
            . '<li>Eine Textdatei <code>einrichtung.txt</code> mit einem selbst gewählten Code (mindestens 12 Zeichen) in den Ordner <code>briefkasten/daten</code> laden.</li>'
            . '<li><code>https://fragebogen.…/einrichten</code> öffnen, den Code eingeben. Die Seite zeigt Adresse und Verbindungsschlüssel – beides hier eintragen.</li></ol>'
            . self::form('briefkasten', [], 'fb-raster') . '<label>Adresse<input name="url" required placeholder="https://fragebogen.praxis-beispiel.example.org" value="' . fb_h(Postfach::adresse()) . '"></label>'
            . '<label>Verbindungsschlüssel<input name="schluessel" autocomplete="off" placeholder="' . (Postfach::eingerichtet() ? 'leer lassen = unverändert' : '64 Zeichen') . '"></label>'
            . '<div class="fb-los"><button class="primary">Speichern und prüfen</button></div></form></details>';
        if (Postfach::eingerichtet()) $bk .= '<details class="how" id="briefkasten-neu"><summary>Briefkasten aktualisieren</summary><ol class="schritte">'
            . '<li>Im Webspace den Ordner <code>briefkasten</code> auf den neuen Stand bringen: in Plesk unter „Git“ erst „Pull“, dann „Deploy“, oder die Dateien per FTP ersetzen.</li>'
            . '<li>Den Ordner <code>briefkasten/daten</code> dabei behalten: Dort liegen Einstellungen und Datenbank.</li>'
            . '<li>Danach hier „Verbindung prüfen“ anklicken. Oben steht dann die neue Fassung.</li></ol></details>';
        $r = Postfach::rechtliches();
        $eigen = Postfach::rechtlichesEigen();
        $marke = static fn(string $f): string => $eigen[$f] !== '' ? ' ' . self::tag('eigene Adresse', 'warn') : '';
        $vor = static fn(string $f, string $b): string => fb_h($eigen[$f] === '' && $r[$f] !== '' ? $r[$f] : $b);
        $bk .= '<details class="how" id="rechtliches"' . ($r['datenschutz'] === '' || $r['impressum'] === '' ? ' open' : '') . '><summary>Datenschutz und Impressum '
            . ($r['datenschutz'] !== '' && $r['impressum'] !== '' ? self::tag('verlinkt', 'ok') : self::tag('fehlt', 'warn')) . '</summary>'
            . '<p class="muted klein">Unten auf jeder Seite des Briefkastens (Fragebogen am Handy, Bewertung, Startseite) stehen Links zur Datenschutzerklärung und zum Impressum der Praxis. '
            . 'Am Tablet im Wartezimmer stehen dort keine Links, sondern „Hinweise zum Datenschutz erhalten Sie an der Anmeldung.“ Die Adressen gehen mit dem nächsten Abgleich an den Briefkasten.</p>'
            . '<p class="klein">Die Adressen kommen aus <a href="/verwaltung/praxis?bereich=internet">Einrichtung → Praxisdaten → Internet</a>. Hier nur eintragen, wenn für den Briefkasten etwas anderes gelten soll.</p>'
            . self::form('briefkasten-rechtliches', [], 'fb-raster')
            . '<label>Datenschutzerklärung' . $marke('datenschutz') . '<input name="datenschutz" type="url" maxlength="300" placeholder="' . $vor('datenschutz', 'https://praxis-beispiel.example.org/datenschutz/') . '" value="' . fb_h($eigen['datenschutz']) . '"></label>'
            . '<label>Impressum' . $marke('impressum') . '<input name="impressum" type="url" maxlength="300" placeholder="' . $vor('impressum', 'https://praxis-beispiel.example.org/impressum/') . '" value="' . fb_h($eigen['impressum']) . '"></label>'
            . '<div class="fb-los"><button class="primary">Speichern</button></div></form></details>' . self::verschluesselung() . '</section>';
        $schutz = '<section class="card" id="schutz" data-symbol="schloss">' . self::form('schutz') . '<h2>Schutz und Gültigkeit</h2><fieldset><legend>Zweiter Schutz neben dem Link</legend>';
        foreach (Einladungen::FAKTOREN as $f => $t) $schutz .= '<label class="fb-check"><input type="radio" name="faktor" value="' . $f . '"' . ($e['faktor'] === $f ? ' checked' : '') . '> ' . fb_h($t) . '</label>';
        $schutz .= '<p class="muted klein">Ein Fragebogen öffnet sich erst mit dem Geburtsdatum des Patienten. Nur wenn es beim Schicken fehlt, geht er ohne diese Sperre hinaus.' . (Umschlag::zuAlt() ? ' <b>Das gilt erst, wenn der Briefkasten auf dem Webspace aktualisiert ist;</b> bis dahin wird das Datum nur nach dem Ausfüllen verglichen.' : '') . ' Der SMS-Code braucht eine Handynummer und eine SMS-Verbindung (Einrichtung → Verbindungen → SMS).</p></fieldset><div class="fb-raster">'
            . '<label>Link gültig (Tage)<input type="number" name="link_tage" min="1" max="90" required value="' . $e['link_tage'] . '"></label></div>'
            . '<label class="fb-check"><input type="checkbox" name="pruefung_sperre" value="1"' . ($e['pruefung_sperre'] ? ' checked' : '') . '> Neue Einladungen sperren, wenn der Briefkasten verändert wurde oder sich einen Tag lang nicht vergleichen lässt '
            . '<small class="muted">(sonst erscheint nur eine rote Warnung)</small></label>'
            . ($k->darfTexte() ? '<p>Text der Einladung ändern: <a href="' . \PraxisherzModul::texteAdresse('fragebogen_sms') . '">SMS</a> · <a href="' . \PraxisherzModul::texteAdresse('kurzbogen_sms') . '">SMS mit Kurzfragebogen</a> · <a href="' . \PraxisherzModul::texteAdresse('fragebogen_mail') . '">E-Mail</a></p>' : '')
            . '<button class="primary">Speichern</button></form></section>';
        $fest = '<section class="card" id="feste" data-symbol="link"><h2>Feste Links' . self::hilfe('Feste Links schalten Sie am Fragebogen ein (Vorlagen → Stift → „Fester Link“).') . '</h2>';
        $feste = FesteLinks::liste();
        $monat = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int)date('n') - 1];
        foreach ($feste as $l) $fest .= '<div class="fb-fest-zeile"><a href="' . fb_h(self::u('/vorlagen', ['id' => $l['bogen_id']])) . '#fester-link">' . fb_h($l['titel']) . '</a><small class="muted">' . $l['monat_zahl'] . ' im ' . $monat . '</small>' . self::tag($l['aktiv'] ? 'an' : 'Bogen aus', $l['aktiv'] ? 'ok' : 'warn') . '</div>';
        if (!$feste) $fest .= '<p class="muted">Noch kein fester Link. In den ' . (self::$r['vorlagen'] ? '<a href="' . fb_h(self::u('/vorlagen')) . '">Vorlagen</a>' : 'Vorlagen') . ' den Fragebogen öffnen (Stift) und „Fester Link“ einschalten.</p>';
        $fest .= '<p class="muted klein">Bögen ohne Zuordnung werden nach ' . $e['ohne_tage'] . ' Tagen gelöscht (Einstellungen → Aufbewahrung).</p></section>';
        $o .= $thema('g-ausfuellen', 'Ausfüllen', 'link', $bk . self::tabletsKarte($k, $q) . $schutz . $fest);

        $regel = static function (string $n, string $text) use ($e): string {
            $w = '<label>' . $text . '<select name="' . $n . '">';
            foreach (Einladungen::KONTAKT_REGELN as $s => $x) $w .= '<option value="' . $s . '"' . ($e[$n] === $s ? ' selected' : '') . '>' . fb_h($x) . '</option>';
            return $w . '</select></label>';
        };
        $kz = Boegen::eintragKuerzel();
        $kuerzel = '';
        foreach (Boegen::EINTRAEGE as $s => $name) $kuerzel .= '<label>' . fb_h($name) . '<input name="eintrag_' . $s . '" maxlength="10" pattern="[A-Za-z0-9ÄÖÜäöü]{1,10}" autocomplete="off" value="' . fb_h($kz[$s] ?? '') . '"></label>';
        $o .= $thema('g-akte', 'In die Akte', 'herz',
            '<section class="card" id="ablage">' . self::form('ablage') . '<h2>Automatisch ablegen</h2>'
            . '<label class="fb-check"><input type="checkbox" name="automatisch" value="1"' . ($e['automatisch'] ? ' checked' : '') . '> Ausgefüllte Fragebögen automatisch in T2med ablegen '
            . '<small class="muted">(PDF und Akteneintrag, sobald der Patient in T2med mit „Fragebogen“ geöffnet ist oder in den letzten 4 Stunden war)</small></label>'
            . $k->ohneAufrufZeile('Ausgefüllte Bögen werden auch abgelegt, wenn die Akte nicht geöffnet ist – bei Patienten, die schon einmal aus T2med kamen oder im Verzeichnis mit Patientennummer stehen.')
            . '<button class="primary">Speichern</button></form></section>'
            . '<section class="card" id="kontaktdaten">' . self::form('kontaktdaten') . '<h2>Neue Kontaktdaten' . self::hilfe('Gibt der Patient eine andere Telefonnummer oder E-Mail-Adresse an als in T2med steht, geschieht beim Ablegen das hier Gewählte. Bei „Rückfrage“ entscheidet das Praxisteam am abgelegten Fragebogen: ersetzen, zusätzlich eintragen oder nur als Akteneintrag. Nennt T2med keine Versionsnummer oder hat sich dort inzwischen etwas geändert, wird in jedem Fall gefragt (ohne Versionsnummer abschaltbar unter Einrichtung → T2med).') . '</h2>' . \PraxisherzModul::quellen('fhir', 'Weg nach T2med') . '<div class="fb-raster">'
            . $regel('kontakt_telefon', 'Telefonnummer') . $regel('kontakt_email', 'E-Mail-Adresse') . '</div>'
            . '<p class="muted klein">Nur Admins können das ändern.' . ($e['kontakt_wann'] > 0 ? ' Zuletzt geändert ' . fb_h(self::wann($e['kontakt_wann']) . ($e['kontakt_wer'] !== '' ? ' von ' . $e['kontakt_wer'] : '')) . '.' : '') . '</p><button class="primary">Speichern</button></form></section>'
            . '<section class="card" id="eintraege" data-symbol="herz">' . self::form('eintragstypen') . '<h2>Kürzel in T2med' . self::hilfe('Fragen können im Editor einen eigenen Eintragstyp bekommen. Die Antwort steht dann als eigener Eintrag dieser Art in der Akte, mit „' . trim(Boegen::VON_PATIENT)
                . '“ davor (Angabe des Patienten). Vorbelegt sind die Kürzel, die T2med für diese Karteikartentypen mitbringt (fa, soz, alc).') . '</h2>'
            . '' . $k->akteQuellen() . '<p class="muted">Heißen die Karteikartentypen in Ihrem T2med anders, tragen Sie hier Ihr Kürzel ein. Ohne Kürzel bleibt die Antwort im Akteneintrag des Fragebogens. Das Kürzel des Fragebogens selbst steht beim Bogen unter Vorlagen.</p><div class="fb-raster">'
            . $kuerzel . '<label>Scores<input name="score_kuerzel" maxlength="10" required pattern="[A-Za-z0-9ÄÖÜäöü]{1,10}" autocomplete="off" value="' . fb_h(Scores::einstellungen()['kuerzel']) . '"></label>'
            . '</div><button class="primary">Speichern</button></form></section>');

        // Einwilligung: Bogen, den „Fragebogen zur Einwilligung schicken“ (Praxis → Verzeichnis, Dokumente) verschickt, und der Text der PVS
        $eb = Zentral::bogenId();
        $o .= '<section class="card" id="einwilligung" data-symbol="unterschrift">' . self::form('einw-bogen') . '<h2>Einwilligung</h2><h3>Versand von Rechnungen und Dokumenten' . self::hilfe('Fordert jemand unter Praxis → Verzeichnis oder im Modul Dokumente den Fragebogen zur Einwilligung an, schickt dieses Modul ihn innerhalb einer Minute – per E-Mail, ohne E-Mail-Adresse per SMS. Was der Patient wählt (Rechnungen, Dokumente, Passwort) und seine unterschriebene Einwilligung gehen ins Verzeichnis.') . '</h3>'
            . '<label>Fragebogen zur Einwilligung<select name="bogen"><option value="0"' . ($eb === 0 ? ' selected' : '') . '>– keiner –</option>';
        foreach (Boegen::alle() as $b) $o .= '<option value="' . (int)$b['id'] . '"' . ((int)$b['id'] === $eb ? ' selected' : '') . (!$b['aktiv'] ? ' disabled' : '') . '>' . fb_h($b['titel']) . (!$b['aktiv'] ? ' (ausgeschaltet)' : '') . '</option>';
        $o .= '</select></label><p class="muted klein">Der Bogen braucht eine Frage mit der Bedeutung „Einwilligung“ und eine Unterschrift (wie das Muster „Versand und Einwilligung“). '
            . 'Der Text des Musters ist ein Vorschlag und nicht rechtlich geprüft.</p><button class="primary">Speichern</button></form>' . self::pvsText() . '</section>';
        $o .= ScoreAnsicht::einstellungenKarte();
        $tage = static fn(string $n, string $text, int $min, int $max, int $wert): string => '<label>' . $text . '<input type="number" name="' . $n . '" min="' . $min . '" max="' . $max . '" required value="' . $wert . '"></label>';
        $o .= '<section class="card" id="aufbewahrung" data-symbol="archiv">' . self::form('aufbewahrung') . '<h2>Aufbewahrung</h2><p class="muted">Danach löscht der Server von selbst. Zahlen in Tagen. Anmeldungen zur Lehrpraxis löscht er hier 30 Tage nach der Übergabe an das Modul Personal, zurückgezogene Einladungen nach ' . Einladungen::ZURUECK_TAGE . ' Tagen.</p><div class="fb-raster">'
            . $tage('behalten_tage', 'In T2med abgelegte Fragebögen', 1, 365, $e['behalten_tage']) . $tage('abgelaufen_tage', 'Abgelaufene Einladungen', 1, 365, $e['abgelaufen_tage'])
            . $tage('ohne_tage', 'Feste Links: Bögen ohne Zuordnung', 7, 365, $e['ohne_tage']) . $tage('verlauf_tage', 'Verlauf der Scores', 1, 3650, Scores::einstellungen()['verlauf_tage']) . '</div>'
            . '<p class="muted klein">Ausgefüllte, noch nicht abgelegte Fragebögen werden nie von selbst gelöscht. Für abgelegte Fragebögen und Scores ist der Eintrag in der T2med-Akte maßgeblich.</p>'
            . '<button class="primary">Speichern</button></form></section>';
        return $o . self::stiftdaten() . '</div>';
    }

    /** Strichverlauf der Unterschrift (Stiftdaten): Schalter und das Werkzeug zum Öffnen; Schlüssel und PDF bleiben im Browser (stiftdaten.js, dieselbe Datei wie im Modul Signatur). */
    private static function stiftdaten(): string {
        $an = Stiftdaten::gewuenscht(); $s = Stiftdaten::schluessel();
        return '<section class="card" id="stiftdaten" data-symbol="schluessel">' . self::form('stiftdaten') . '<h2>Strichverlauf der Unterschrift' . self::hilfe('Gespeichert wird sonst nur das Bild der Unterschrift. Der Verlauf zeigt zusätzlich, wie schnell und in welcher Reihenfolge geschrieben wurde, mit einem Stift am Tablet auch den Druck. '
            . 'Mit dem Finger geschrieben hilft er bei einem Gutachten weniger als eine Unterschrift am Pad.') . '</h2>'
            . '<p>Der Verlauf liegt verschlüsselt im PDF des Fragebogens und bleibt mit ihm in der Akte. Öffnen lässt er sich nur mit dem Schlüssel vom Schlüsselblatt der Sicherung' . ($s ? ' (Kennung ' . fb_h($s['kennung']) . ')' : '') . '. Am Unterschriftenfeld steht davon nichts: Nennen Sie den Verlauf in der Datenschutzinformation Ihrer Praxis, online und an der Anmeldung.</p>'
            . ($an && !$s ? '<p class="error">Es wird noch nichts aufgezeichnet: Bitte zuerst die Datensicherung einrichten (Einrichtung → Sicherung). Dabei entsteht das Schlüsselblatt mit dem Schlüssel.</p>' : '')
            . '<label class="fb-check"><input type="checkbox" name="stift_im_pdf" value="1"' . ($an ? ' checked' : '') . '> Strichverlauf aufzeichnen und verschlüsselt ins PDF legen</label>'
            . '<p class="muted klein">Es sind biometrische Daten. Bitte klären Sie Rechtsgrundlage und Patienteninformation mit Ihrer Datenschutzberatung. Steht der Verlauf nicht in Ihrer Datenschutzinformation, schalten Sie ihn hier ab. Gilt für neue Einladungen, sobald der Briefkasten auf dem Webspace ab Fassung ' . fb_h(self::STIFT_BRIEFKASTEN) . ' läuft, auch für „Daten prüfen“ am Tablet.</p>'
            . '<button class="primary">Speichern</button></form>'
            . '<details class="how"><summary>Verlauf aus einem PDF öffnen</summary><p>Ohne Schlüssel sehen Sie nur, ob ein Verlauf im PDF ist, zum Beispiel bei einem PDF aus T2med. PDF und Schlüssel bleiben in Ihrem Browser.</p>'
            . '<div id="stift-oeffnen" data-nicht-merken><label for="stift-pdf">PDF des Fragebogens</label><input type="file" id="stift-pdf" accept=".pdf,application/pdf">'
            . '<label for="stift-schluessel">Schlüssel vom Schlüsselblatt</label><input type="text" id="stift-schluessel" maxlength="100" autocomplete="off" autocapitalize="characters" spellcheck="false">'
            . '<p><button class="secondary" type="button" id="stift-los">PDF prüfen</button></p>'
            . '<p id="stift-status" class="muted" role="status" aria-live="polite"></p><div id="stift-ergebnis"></div></div></details></section>'
            . '<script src="' . fb_h(fb_basis() . '/assets/stiftdaten.js' . self::pruefwert('stiftdaten.js')) . '" defer></script>';
    }
    /** Ab dieser Fassung zeichnet der Briefkasten den Verlauf auf. */
    public const STIFT_BRIEFKASTEN = '0.1.1';

    /** „Abrechnung über die PVS“ bei „Daten prüfen“: aus welchem Fragebogen der Einwilligungstext kommt und was dafür fehlt. */
    private static function pvsText(): string {
        $q = Abrechnung::quelle(); $wahl = Abrechnung::wahl();
        $o = self::form('pvs-bogen', [], 'fb-pvs') . '<h3 id="pvs">Abrechnung über die PVS' . self::hilfe('Für Privatpatienten, die dazu noch nichts entschieden haben: „Daten prüfen“ (Tablet und Unterschriftenpad) zeigt den Einwilligungstext Ihrer Verrechnungsstelle und lässt ihn unterschreiben. '
            . 'Der Text kommt wörtlich aus Ihrem Fragebogen: der Hinweis vor der Ja/Nein-Frage zur Verrechnungsstelle. Antwort und Datum stehen im Verzeichnis, der unterschriebene Text geht als PDF in die Akte.') . '</h3>'
            . '<label>Einwilligungstext aus<select name="bogen"><option value="0"' . ($wahl === 0 ? ' selected' : '') . '>automatisch' . ($wahl === 0 && $q['text'] ? ' (' . fb_h($q['bogen']['titel']) . ')' : '') . '</option>';
        foreach (Boegen::alle() as $b) {
            if (Abrechnung::text($b) === null && $b['id'] !== $wahl) continue;
            $o .= '<option value="' . $b['id'] . '"' . ($b['id'] === $wahl ? ' selected' : '') . (!$b['aktiv'] && $b['id'] !== $wahl ? ' disabled' : '') . '>' . fb_h($b['titel']) . (!$b['aktiv'] ? ' (ausgeschaltet)' : '') . '</option>';
        }
        $o .= '</select></label>';
        if ($q['text']) $o .= '<p>' . self::tag('Text vorhanden', 'ok') . ' ' . fb_h('„' . $q['text']['titel'] . '“, ' . number_format(mb_strlen($q['text']['text']), 0, ',', '.') . ' Zeichen, aus „' . $q['bogen']['titel'] . '“.') . '</p>'
            . '<details class="how"><summary>Text ansehen</summary><p>' . nl2br(fb_h($q['text']['text'])) . '</p><p><strong>' . fb_h($q['text']['frage']) . '</strong></p></details>';
        else $o .= '<p>' . self::tag('Text fehlt', 'warn') . ' ' . fb_h($q['grund']) . ' „Daten prüfen“ fragt deshalb nicht nach der PVS.</p>';
        if ($q['text'] && Daten::moeglich() && Speicher::wert('bk_abrechnung') !== '1') $o .= '<p>' . self::tag('Tablet', 'warn') . ' Am Tablet erscheint die Frage erst mit der neuen Fassung des Briefkastens auf dem Webspace (Einstellungen → Briefkasten).</p>';
        return $o . '<button class="primary">Speichern</button></form>';
    }
}
