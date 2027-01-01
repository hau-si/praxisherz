<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * HTML des Moduls im Rahmen von Praxisherz (Karten, Knöpfe, Tags aus core.css; docs/MODUL-GESTALTUNG.md).
 * Start = „Meine Aufgaben“ (Entwurf A), Team = Tafel je Arbeitsplatz (aus Entwurf B), Gerätebuch, Verlauf, Listen (Pflege).
 */
final class Ansicht {
    /** Etikettendrucker zugeordnet (Einrichtung → Drucker) und dessen Etikettengröße. */
    public static bool $etikettDrucker = false;
    /** Name des Etikettendruckers an diesem PC (' „Etikett-2“'), sobald es mehrere gibt. */
    public static string $etikettName = '';
    /** Die Basis führt die Bereiche (Einrichtung → Arbeitsplätze); dann gibt es hier keine eigene Liste mehr. */
    public static bool $bereicheBasis = false;
    /** Führt die Basis die Zuständigkeiten (früher „Funktionen“ dieses Moduls)? */
    public static bool $funktionenBasis = false;
    public static array $etikett = ['breite' => 62, 'hoehe' => 29, 'dpi' => 203, 'name' => '62x29'];

    public const MELDUNGEN = [
        'etikett' => 'Das Etikett wird auf dem Etikettendrucker gedruckt.', 'artikel-etikett' => 'Artikel angelegt. Das Etikett wird auf dem Etikettendrucker gedruckt.',
        'artikel-etiketten' => 'Artikel angelegt. Zwei Etiketten werden auf dem Etikettendrucker gedruckt.', 'etiketten' => 'Die Etiketten werden auf dem Etikettendrucker gedruckt.',
        'platz' => 'Arbeitsplatz für heute gespeichert.', 'aufgabe' => 'Aufgabe gespeichert.', 'aufgabe-weg' => 'Aufgabe gelöscht. Der Verlauf bleibt erhalten.',
        'platz-neu' => 'Arbeitsplatz gespeichert.', 'platz-weg' => 'Arbeitsplatz gelöscht.', 'pc-bereich' => 'Bereich des PCs gespeichert.', 'pc-bereich-weg' => 'Zuordnung des PCs entfernt.', 'funktion' => 'Funktion gespeichert.', 'funktion-weg' => 'Funktion gelöscht.',
        'plan' => 'Wochenplan gespeichert.', 'fenster' => 'Zeitfenster gespeichert.', 'fenster-weg' => 'Zeitfenster gelöscht. Aufgaben darin stehen jetzt ganztags.',
        'fenster-vorschlag' => 'Vormittag und Nachmittag angelegt. Uhrzeiten und Tage lassen sich unten anpassen.', 'raster-kopiert' => 'Auf die gewählten Tage übernommen.',
        'raster-kopiert-teils' => 'Übernommen. Was in einem Zeitfenster stand, das es am Zieltag nicht gibt, blieb weg.', 'uebernommen' => 'Für heute übernommen. Die Aufgaben stehen jetzt bei Ihnen.', 'uebernommen-nichts' => 'Nichts übernommen: Die Aufgaben sind schon erledigt oder übernommen.', 'pflicht' => 'Jetzt Pflicht.', 'optional' => 'Jetzt optional.', 'geraet' => 'Gerät gespeichert.', 'geraet-weg' => 'Gerät aus dem Gerätebuch genommen.', 'wartung' => 'Wartung eingetragen, die nächste Fälligkeit ist berechnet.',
        'abweichung' => 'Eingetragen. Der Wert liegt außerhalb des Sollbereichs; die Praxisleitung sieht das im Überblick.',
        'abweichung-mail' => 'Eingetragen. Der Wert liegt außerhalb des Sollbereichs; die Praxisleitung wurde per E-Mail benachrichtigt.',
        'notiz' => 'Notiz gespeichert.', 'zurueckgenommen' => 'Haken zurückgenommen.', 'meldung' => 'Benachrichtigung gespeichert.',
        'auftrag' => 'Auftrag verschickt.', 'nachricht' => 'Nachricht verschickt.', 'auftrag-erledigt' => 'Erledigt.', 'auftrag-zurueck' => 'Zurückgenommen. Der Eintrag ist wieder offen.', 'auftrag-weg' => 'Zurückgezogen.',
        'pin' => 'Notiz angepinnt.', 'pin-weg' => 'Notiz abgehakt.', 'dok-weg' => 'Dokument gelöscht.', 'dok' => 'Dokument gespeichert.',
        'muster' => 'Mustervorlage übernommen. Die Aufgaben stehen unten in der Liste und lassen sich dort anpassen.',
        'muster-da' => 'Alle Aufgaben dieser Mustervorlage gibt es dort schon.',
        'vorrat' => 'Artikel gespeichert.', 'vorrat-weg' => 'Artikel aus dem Vorrat genommen.', 'vorrat-liste' => 'Auf der Bestellliste. Sobald die neue Ware da ist, bitte mit dem Haken das neue Ablaufdatum eintragen.',
        'vorrat-gemerkt' => 'Als nachbestellt gemerkt. Sobald die neue Ware da ist, bitte mit dem Haken das neue Ablaufdatum eintragen.', 'vorrat-zurueck' => '„Nachbestellt“ zurückgenommen.',
        'vorrat-ersetzt' => 'Neues Ablaufdatum eingetragen.', 'vorrat-einst' => 'Einstellungen gespeichert.', 'ort' => 'Lagerort gespeichert.', 'ort-weg' => 'Lagerort gelöscht.',
        'gruppe' => 'Gruppe gespeichert.', 'gruppe-weg' => 'Gruppe gelöscht. Ihre Artikel stehen jetzt unter „Ohne Gruppe“.',
        'gemeldet' => 'Auf der Bestellliste.', 'weg' => 'Von der Bestellliste genommen.', 'bestellt' => 'Als bestellt abgehakt. Die Artikel stehen jetzt unter „Bestellt“.',
        'zurueck-liste' => 'Wieder auf der Bestellliste.', 'lieferant' => 'Lieferant gespeichert.', 'lieferant-weg' => 'Lieferant gelöscht.', 'artikel' => 'Artikel gespeichert.', 'artikel-weg' => 'Artikel gelöscht.',
    ];
    /** Pfad → [Knopftext, Seitentitel, Symbol, nötiges Recht]; „Einstellungen“ (Pflege der Listen) steht zuletzt. */
    public const SEITEN = ['/' => ['Start', 'Meine Aufgaben', 'haus', 'abhaken'], '/team' => ['Team', 'Team', 'team', 'abhaken'], '/ablaeufe' => ['Abläufe', 'Abläufe', 'checkliste', 'abhaken'], '/geraete' => ['Gerätebuch', 'Gerätebuch', 'geraet', 'abhaken'],
        '/bestellung' => ['Bestellung', 'Bestellung', 'wagen', 'abhaken'], '/vorrat' => ['Vorrat', 'Vorrat', 'vorrat', 'abhaken'], '/verlauf' => ['Verlauf', 'Verlauf', 'uhr', 'abhaken'], '/listen' => ['Listen', 'Einstellungen', 'einstellungen', 'listen'],
        '/raster' => ['Wochenraster', 'Wochenraster', 'kalender', 'listen'], '/aufgabe' => ['Aufgabe', 'Neue Aufgabe', 'plus', 'listen']];
    /**
     * Knopfleiste: höchstens fünf Knöpfe (Gestaltungsregel). Knopf → Seiten, die als Reiter darunter stehen; der Knopf führt zur ersten.
     * „Einstellungen“ (Pflege der Listen) steht zuletzt.
     */
    public const KNOEPFE = ['/' => ['/'], '/team' => ['/team', '/verlauf'], '/ablaeufe' => ['/ablaeufe'], '/bestellung' => ['/bestellung', '/vorrat', '/geraete'], '/listen' => ['/listen', '/raster', '/aufgabe']];
    /** Text eines Knopfs mit mehreren Seiten (sonst der Knopftext der Seite). */
    private const KNOPF_TEXT = ['/bestellung' => 'Material', '/listen' => 'Einstellungen'];
    /** Seiten, die zu einem Knopf gehören, aber keinen eigenen Reiter haben. */
    private const OHNE_REITER = ['/aufgabe'];
    /** Eigene Namen → gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3); gleiche Bedeutung = gleiches Symbol in allen Modulen. */
    private const SYMBOLE = ['haus' => 'start', 'team' => 'team', 'geraet' => 'geraet', 'uhr' => 'uhr', 'liste' => 'liste', 'muell' => 'loeschen', 'pdf' => 'pdf', 'qr' => 'qr', 'notiz' => 'notiz', 'haken' => 'haken', 'wagen' => 'warenkorb', 'plus' => 'plus', 'minus' => 'minus', 'drucker' => 'drucken', 'kopie' => 'kopieren', 'mail' => 'mail', 'zurueck' => 'rueckgaengig', 'stift' => 'bearbeiten', 'vorrat' => 'vorrat'];

    /** @var array{abhaken:bool,listen:bool,geraete:bool} */
    public static array $r = ['abhaken' => true, 'listen' => false, 'geraete' => false, 'bestellen' => false, 'vorrat' => false];
    public static string $csrf = '';
    public static string $login = '';
    public static string $name = '';
    /** Aufgabe, deren Feld für Messwert/Notiz aufgeklappt ist (?offen=<id>), und der zuvor eingetippte Wert nach einer Fehlermeldung. */
    public static int $offen = 0;
    public static string $wertVor = '';
    /** Kann die Basis E-Mails für dieses Modul verschicken (Verbindung „nachrichten“)? */
    public static bool $mailBereit = false;
    /** Stand der letzten E-Mail bei Abweichung (PraxisherzModul::nachrichtGemerkt) oder null. */
    public static ?array $melden = null;

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . tk_h($csrf) . '"><link rel="stylesheet" href="' . tk_h($base) . '/assets/tasks.css' . $v('tasks.css') . '">'
            . '<script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script>';
    }

    private static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0 && $w !== false);
        return tk_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }

    /** Hilfe-Knopf „?“ der Basis (PraxisherzModul::hilfe, core_api 3): lange Erklärung erst auf Klick. */
    private static function hilfe(string $text): string { tk_modul(); return \PraxisherzModul::hilfe($text); }

    private static function ico(string $name): string {
        tk_modul();
        $svg = \PraxisherzModul::symbol(self::SYMBOLE[$name] ?? $name);
        // „vorrat“ kennt die Basis erst ab 0.22.0-beta.121; davor das Kasten-Symbol.
        return $name === 'vorrat' && !str_contains($svg, '<path') ? \PraxisherzModul::symbol('archiv') : $svg;
    }

    private static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . tk_h(self::$csrf) . '">'; }

    /** Formularbeginn mit CSRF-Marke und Aktion; weitere versteckte Felder in $felder. */
    private static function form(string $aktion, array $felder = [], string $klasse = '', string $ziel = ''): string {
        $o = '<form method="post"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($ziel !== '' ? ' action="' . tk_h($ziel) . '"' : '') . '>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . tk_h($aktion) . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . tk_h((string)$k) . '" value="' . tk_h((string)$w) . '">';
        return $o;
    }

    /** Runder roter Mülleimer; core.js fragt an der Stelle nach („Frage ✓ ✕“). */
    private static function muell(string $titel, string $frage): string {
        return '<button class="ib rot" type="submit" title="' . tk_h($titel) . '" aria-label="' . tk_h($titel) . '" data-loeschen="' . tk_h($frage) . '">' . self::ico('muell') . '</button>';
    }

    private static function tag(string $text, string $art = ''): string { return '<span class="tag' . ($art !== '' ? ' ' . $art : '') . '">' . tk_h($text) . '</span>'; }
    /** Rundes grünes Plus rechts im Kopf der Liste; ein Klick öffnet das Formular direkt darunter (ohne Skript, docs/MODUL-GESTALTUNG.md). */
    private static function plusFeld(string $titel, string $formular, bool $offen = false, string $id = '', string $klasse = 'ib haupt'): string {
        return '<details class="tk-plus"' . ($id !== '' ? ' id="' . tk_h($id) . '"' : '') . ($offen ? ' open' : '') . '><summary class="' . $klasse . '" title="' . tk_h($titel) . '" aria-label="' . tk_h($titel) . '">' . self::ico('plus') . '</summary>'
            . '<h3>' . tk_h($titel) . '</h3>' . $formular . '</details>';
    }
    /** Weg zum Anlegen der Arbeitsplätze: seit die Basis die Bereiche führt, dort (nur Admins), sonst in den eigenen Einstellungen. */
    private static function plaetzeAnlegen(): string {
        if (self::$bereicheBasis) return tk_modul()->ziel('bereiche', '', 'Arbeitsplätze anlegen');
        return self::$r['listen'] ? '<a class="ziel" href="' . tk_h(self::u('/listen')) . '#arbeitsplaetze">Arbeitsplätze anlegen</a>' : 'Bitte die Praxisleitung fragen.';
    }
    private static function ohnePlaetze(): string { return '<p class="muted leerstand">Es gibt noch keine Arbeitsplätze. ' . self::plaetzeAnlegen() . '</p>'; }
    private static function d(string $t): string { return $t === '' ? '' : date('d.m.Y', (int)strtotime($t)); }

    public static function meldung(?string $ok, ?string $fehler): string {
        if ($fehler !== null && $fehler !== '') return '<p class="error" role="alert">' . tk_h($fehler) . '</p>';
        $text = $ok !== null ? (self::MELDUNGEN[$ok] ?? AblaufAnsicht::MELDUNGEN[$ok] ?? null) : null;
        return $text !== null ? '<p class="notice" role="status">' . tk_h($text) . '</p>' : '';
    }

    /** Seitenkopf: links Modulname und Seitentitel, rechts auf jeder Seite dieselbe Knopfleiste. $zaehler: Pfad → Zahl. */
    public static function kopfzeile(string $route, array $zaehler = [], string $titel = ''): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Aufgaben</p><h1>' . tk_h($titel !== '' ? $titel : self::SEITEN[$route][1]) . '</h1></div><nav class="start-tools" aria-label="Aufgaben">';
        $unter = '';
        foreach (self::KNOEPFE as $knopf => $seiten) {
            $seiten = array_values(array_filter($seiten, static fn(string $s): bool => (bool)self::$r[self::SEITEN[$s][3]]));
            if (!$seiten) continue;
            [$text, , $symbol] = self::SEITEN[$seiten[0]];
            $text = count($seiten) > 1 ? (self::KNOPF_TEXT[$knopf] ?? $text) : $text;
            $n = array_sum(array_map(static fn(string $s): int => (int)($zaehler[$s] ?? 0), $seiten));
            $aktiv = in_array($route, $seiten, true);
            $seiten = array_values(array_diff($seiten, self::OHNE_REITER));
            $o .= '<a class="button ' . ($aktiv ? 'primary' : 'secondary') . ' mit-icon" href="' . tk_h(self::u($seiten[0])) . '"' . ($aktiv ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . tk_h($text)
                . ($n > 0 ? '<span class="zaehler">' . $n . '</span>' : '') . '</a>';
            if ($aktiv && count($seiten) > 1) {
                $unter = '<nav class="unter-reiter" aria-label="' . tk_h($text) . '">';
                foreach ($seiten as $s) {
                    $z = (int)($zaehler[$s] ?? 0);
                    $unter .= '<a href="' . tk_h(self::u($s)) . '"' . ($s === $route ? ' aria-current="page"' : '') . '>' . self::ico(self::SEITEN[$s][2]) . tk_h(self::SEITEN[$s][0]) . ($z > 0 ? '<span class="zaehler">' . $z . '</span>' : '') . '</a>';
                }
                $unter .= '</nav>';
            }
        }
        // „Neue Aufgabe“ auf jeder Seite (Wunsch des Nutzers 16.12.2026: war unter Einstellungen versteckt)
        if (self::$r['listen'] && $route !== '/aufgabe') $o .= '<a class="ib haupt tk-neu" href="' . tk_h(self::u('/aufgabe')) . '" title="Neue Aufgabe" aria-label="Neue Aufgabe">' . self::ico('plus') . '</a>';
        return $o . '</nav></header>' . $unter;
    }

    /** „Gilt für“ einer Aufgabe als Text. @param array<int,string> $plaetze @param array<int,string> $funktionen */
    public static function zielText(array $a, array $plaetze, array $funktionen): string {
        return match ($a['art']) { 'platz' => $plaetze[(int)$a['ziel']] ?? '–', 'funktion' => $funktionen[(int)$a['ziel']] ?? '–', default => 'Alle' };
    }

    /** Eine Zeile zum Abhaken. $quelle: Text vor dem Intervall (Arbeitsplatz oder Funktion), leer auf der Tafel. */
    /**
     * Eine Zeile zum Abhaken (Entwurf B, 28.11.2026). $quelle: Text vor dem Intervall (Arbeitsplatz oder Funktion), leer auf der Tafel.
     * Einfache Aufgaben sind mit einem Klick abgehakt; Messwert-Aufgaben und das Sprechblasen-Symbol klappen ein Feld für Wert und Notiz auf
     * (ohne Skript über ?offen=<id>).
     */
    private static function zeile(array $a, string $quelle, string $zurueck): string {
        $e = $a['erledigt'];
        $id = (int)$a['id'];
        $mess = (int)$a['mess'] === 1;
        $einheit = (string)$a['einheit'];
        $soll = $mess ? Aufgaben::sollText($a) : '';
        $klein = array_filter([$quelle, Aufgaben::intervallText($a), !empty($a['ueberfaellig']) ? 'war fällig am ' . self::d($a['zeitraum']['bis']) : ($a['intervall'] !== 'tag' && $a['zeitraum']['bis'] > date('Y-m-d') ? 'fällig am ' . self::d($a['zeitraum']['bis']) : ''), $soll !== '' ? 'Soll ' . $soll : '', (string)$a['hinweis']], fn($t) => $t !== '');
        $auf = self::$offen === $id;
        $darfNotiz = $e && ($e['login'] === self::$login || self::$r['listen']);
        $panelLink = static fn(string $klasse, string $titel, string $inhalt): string => '<a class="' . $klasse . '" href="' . tk_h($zurueck . '?offen=' . $id . '#a' . $id) . '" data-panel="p' . $id . '" role="button" aria-expanded="' . ($auf ? 'true' : 'false')
            . '" title="' . tk_h($titel) . '" aria-label="' . tk_h($titel . ': ' . $a['titel']) . '">' . $inhalt . '</a>';
        $o = '<li id="a' . $id . '" class="' . trim(($e ? 'fertig' : '') . ($auf ? ' auf' : '') . ((int)($a['pflicht'] ?? 1) === 0 ? ' tk-optional' : '')) . '">';
        if (!$e && $mess) $o .= $panelLink('tk-box', 'Messwert eintragen', '');
        else {
            $o .= self::form($e ? 'zurueck' : 'abhaken', ['aufgabe' => $id], 'tk-haken', $zurueck . '#a' . $id)
                . '<button class="tk-box' . ($e ? ' an' : '') . '" aria-pressed="' . ($e ? 'true' : 'false') . '" title="' . ($e ? 'Haken zurücknehmen' : 'Abhaken') . '" aria-label="' . tk_h(($e ? 'Haken zurücknehmen: ' : 'Abhaken: ') . $a['titel']) . '">'
                . ($e ? self::ico('haken') : '') . '</button></form>';
        }
        $o .= '<span class="tk-text"><strong>' . tk_h((string)$a['titel']) . ((int)($a['pflicht'] ?? 1) === 0 ? ' <small class="tk-eigen" title="Optional: zählt nicht zu den offenen Aufgaben">optional</small>' : '') . '</strong><small>' . tk_h(implode(' · ', $klein))
            . ((int)$a['qm_dok'] > 0 ? ' · <a href="/qm/dokument/' . (int)$a['qm_dok'] . '">QM-Dokument</a>' : '') . '</small>'
            . ($e && (string)$e['notiz'] !== '' ? '<span class="tk-notiz">„' . tk_h((string)$e['notiz']) . '“</span>' : '') . '</span>';
        if ($e && $e['wert'] !== null) $o .= '<span class="tk-wert' . ((int)$e['abweichung'] === 1 ? ' rot' : '') . '">' . tk_h(Aufgaben::zahlText((float)$e['wert']) . ($einheit !== '' ? ' ' . $einheit : '')) . '</span>'
            . ((int)$e['abweichung'] === 1 ? self::tag('außerhalb', 'err') : '');
        if ($e) $o .= '<span class="tk-wer" title="' . tk_h($e['name'] . ', ' . date('d.m.Y H:i', (int)$e['zeit'])) . '">' . tk_h($e['kuerzel']) . ' ' . date(date('Y-m-d', (int)$e['zeit']) === date('Y-m-d') ? 'H:i' : 'd.m.', (int)$e['zeit']) . '</span>';
        elseif (!empty($a['ueberfaellig'])) $o .= self::tag('überfällig', 'err');
        elseif ($a['intervall'] !== 'tag') $o .= self::tag($a['rest'] === 0 ? 'heute fällig' : 'noch ' . $a['rest'] . ($a['rest'] === 1 ? ' Tag' : ' Tage'), $a['rest'] <= 2 ? 'warn' : '');
        if ((!$e && !$mess) || $darfNotiz) $o .= $panelLink('ib klein', $e ? 'Notiz ändern' : 'Mit Notiz abhaken', self::ico('notiz'));
        // Feld für Messwert und Notiz
        if (!$e || $darfNotiz) {
            $o .= '<div class="tk-panel" id="p' . $id . '"' . ($auf ? '' : ' hidden') . '>' . self::form($e ? 'notiz' : 'abhaken', ['aufgabe' => $id], 'tk-panelform', $zurueck . '#a' . $id) . '<div class="tk-pfelder">';
            if (!$e && $mess) $o .= '<label>Messwert<span class="tk-wertfeld"><input type="text" name="wert" inputmode="decimal" autocomplete="off" required maxlength="12" value="' . tk_h($auf ? self::$wertVor : '') . '">'
                . ($einheit !== '' ? '<span class="tk-einheit">' . tk_h($einheit) . '</span>' : '') . '</span></label>';
            $o .= '<label class="tk-pnotiz">' . (!$e && $mess ? 'Notiz (Pflicht, wenn der Wert außerhalb liegt' . ($soll !== '' ? ': ' . tk_h($soll) : '') . ')' : 'Notiz (freiwillig, z. B. „nicht möglich, weil …“)')
                . '<input type="text" name="notiz" maxlength="300" value="' . tk_h($e ? (string)$e['notiz'] : '') . '"></label></div>'
                . '<p class="actions"><button class="primary small">' . ($e ? 'Notiz speichern' : 'Abhaken') . '</button> <a class="button secondary small" href="' . tk_h($zurueck . '#a' . $id) . '" data-panel-zu="p' . $id . '">Abbrechen</a></p></form></div>';
        }
        return $o . '</li>';
    }

    private static function balken(int $fertig, int $gesamt): string {
        return '<progress class="progress" value="' . $fertig . '" max="' . max(1, $gesamt) . '" aria-label="' . $fertig . ' von ' . $gesamt . ' erledigt">' . $fertig . ' von ' . $gesamt . '</progress>';
    }

    /** Zähler der Knopfleiste: offene eigene Aufgaben und überfällige Geräte. @param list<string> $gruppen */
    public static function zaehler(array $gruppen): array {
        if (Praxistage::zu()) return ['/' => 0, '/ablaeufe' => 0, '/geraete' => 0, '/bestellung' => 0, '/vorrat' => 0];
        $mein = Aufgaben::anstehend(Aufgaben::filterFuer(self::$login, $gruppen));
        $ab = count(array_filter(Ablaeufe::meine(Aufgaben::platzVon(self::$login)['platz'], Aufgaben::funktionenVon(self::$login, $gruppen)), fn($x) => $x['stand']['bereit']));
        return ['/' => Aufgaben::stand($mein)['offen'], '/ablaeufe' => $ab, '/geraete' => Geraete::zaehlung()['ueberfaellig'], '/bestellung' => Bestellung::anzahlOffen(), '/vorrat' => Vorrat::zaehlung()['offen']];
    }

    // ---- Start: Meine Aufgaben --------------------------------------------------------------------------------------

    /** Heute ist die Praxis zu: statt der Aufgaben ein kurzer Satz. */
    private static function zuKarte(): string {
        $wieder = Praxistage::wieder();
        return '<section class="card tk-zu"><h2>Heute ist die Praxis zu</h2><p>Es gibt keine Aufgaben.' . ($wieder !== '' ? ' Weiter geht es ' . tk_h($wieder) . '; was bis dahin fällig wäre, steht dann hier.' : '')
            . '</p><p class="muted tk-klein">Ist heute doch offen? ' . tk_modul()->ziel('zeiten') . '</p></section>';
    }

    /** Offene Notizen an den Arbeitsplätzen der Person. */
    private static function meinePins(int $platz, string $hier): string {
        $pins = $platz > 0 ? (Notizen::offen()[$platz] ?? []) : [];
        if (!$pins) return '';
        $o = '<section class="card tk-meinepins"><h2>Notizen an meinem Arbeitsplatz ' . self::tag((string)count($pins), 'warn') . ' <a class="tk-klein" href="' . tk_h(self::u('/team')) . '#pinnwand">zur Pinnwand</a></h2>';
        foreach ($pins as $x) $o .= self::pin($x, $hier);
        return $o . '</section>';
    }

    /** „Aufträge und Nachrichten“: was für mich ist, was ich verschickt habe, Neues hinter dem „+“ (dasselbe wie auf der Startseite der Basis, dazu Zurückziehen). */
    private static function auftragKarte(array $personen): string {
        $wer = self::$login;
        $fuer = Praxistage::zu() ? [] : Auftraege::fuer($wer, $personen);
        $von = Auftraege::von($wer, $personen);
        $ziel = self::u('/') . '#auftraege';
        $o = '<section class="card tk-mitplus tk-auftraege" id="auftraege"><h2>Aufträge und Nachrichten' . ($fuer ? ' ' . self::tag(count($fuer) . ' offen', 'warn') : '') . '</h2>';
        $liste = Auftraege::melden(['login' => $wer], $personen, tk_basis(), '', 0);
        $wahl = '<option value="">Bitte wählen</option><option value="alle">Alle: Nachricht zum Lesen</option><option value="team">Egal wer: Eine Person erledigt es</option><optgroup label="Eine Person">';
        foreach ($liste['personen'] as $p) $wahl .= '<option value="' . tk_h($p['wert']) . '">' . tk_h($p['name']) . '</option>';
        $frist = '';
        foreach ($liste['fristen'] as $f) $frist .= '<option value="' . tk_h($f['wert']) . '">' . tk_h($f['name']) . '</option>';
        $o .= self::plusFeld('Auftrag oder Nachricht schreiben', self::form('auftrag-neu', [], 'tk-auftrag-neu', $ziel)
            . '<label class="tk-auftrag-text">Was? <input name="text" required maxlength="' . Auftraege::TEXT_MAX . '" autocomplete="off"></label>'
            . '<label>Für wen? <select name="an" required>' . $wahl . '</optgroup></select></label><label>Bis wann? <select name="bis">' . $frist . '</select></label>'
            . '<label>oder an einem anderen Tag <input type="date" name="bis_tag" min="' . date('Y-m-d') . '"></label>'
            . '<p class="muted tk-klein">Bitte keine Patientennamen: Aufträge stehen auf der Startseite, die am Empfang einsehbar ist.</p><p class="actions"><button class="primary">Verschicken</button></p></form>', false, '', self::$r['listen'] ? 'ib' : 'ib haupt');
        if ($fuer) {
            $o .= '<ul class="tk-liste">';
            foreach ($fuer as $a) $o .= '<li><span class="tk-text"><strong>' . tk_h($a['text']) . '</strong><small' . ($a['stufe'] === 'err' ? ' class="tk-rot"' : '') . '>' . tk_h($a['klein']) . '</small></span>'
                . self::form('auftrag-erledigt', ['id' => $a['id']], 'inline', $ziel) . '<button class="secondary small mit-icon">' . self::ico('haken') . ($a['art'] === 'nachricht' ? 'Gelesen' : 'Erledigt') . '</button></form></li>';
            $o .= '</ul>';
        }
        if ($von) {
            $o .= '<h3>Von Ihnen</h3><ul class="tk-liste">';
            foreach ($von as $a) $o .= '<li><span class="tk-text"><strong>' . tk_h($a['text']) . '</strong><small>' . tk_h($a['klein']) . '</small></span>' . self::tag($a['offen'] ? 'offen' : ($a['art'] === 'nachricht' ? 'gelesen' : 'erledigt'), $a['offen'] ? 'warn' : 'ok')
                . ($a['offen'] && $a['art'] !== 'nachricht' ? self::form('auftrag-erledigt', ['id' => $a['id']], 'inline', $ziel) . '<button class="ib" title="Selbst erledigt" aria-label="Selbst erledigt">' . self::ico('haken') . '</button></form>' : '')
                . self::form('auftrag-weg', ['id' => $a['id']], 'inline', $ziel) . self::muell($a['offen'] ? 'Zurückziehen' : 'Löschen', $a['offen'] ? 'Zurückziehen?' : 'Löschen?') . '</form></li>';
            $o .= '</ul>';
        }
        if (!$fuer && !$von) $o .= '<p class="muted">Nichts offen. Mit „+“ schreiben Sie einer Kollegin oder allen.</p>';
        return $o . '</section>';
    }

    /**
     * Listen, um die sich die angemeldete Person kümmert (Zuständigkeiten der Basis): je Zeile Zahl, was zu tun ist und Knopf. Gerechnet hat die Basis, die dieselbe
     * Karte auf der Startseite zeigt; die Hinweise dieses Moduls nennen sie deshalb nicht. Gleicher Aufbau wie Zustaendigkeiten::karte.
     */
    private static function zustaendigKarten(): string {
        $d = json_decode(rawurldecode((string)($_SERVER['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true)['zustaendig_karte'] ?? null;
        if (!is_array($d)) return '';
        $text = static fn(mixed $t): string => is_string($t) ? tk_h($t) : '';
        $o = '';
        foreach ((array)($d['karten'] ?? []) as $k) {
            if (!is_array($k)) continue;
            $fuer = array_filter((array)($k['fuer'] ?? []), 'is_string');
            $o .= '<section class="card zk" data-zustaendig><h2>' . $text($k['name'] ?? '') . (($k['vertretung'] ?? false) === true ? ' <span class="tag">in Vertretung' . ($fuer ? ' für ' . tk_h(implode(', ', $fuer)) : '') . '</span>' : '') . '</h2><ul class="zk-liste">';
            foreach ((array)($k['zeilen'] ?? []) as $z) {
                if (!is_array($z) || !is_int($z['n'] ?? null) || !is_string($z['link'] ?? null) || !preg_match('#^/(auswertung|verwaltung)/[^\s<>"]*$#D', $z['link'])) continue;
                $o .= '<li' . (($z['leise'] ?? false) === true ? ' class="leise"' : '') . '><span class="zk-text"><strong>' . number_format($z['n'], 0, ',', '.') . '</strong> ' . $text($z['was'] ?? '') . (($z['dazu'] ?? '') !== '' ? ' <small>' . $text($z['dazu']) . '</small>' : '') . '</span>'
                    . (($z['darf'] ?? false) === true ? '<a class="button secondary small" href="' . tk_h($z['link']) . '">' . $text($z['tun'] ?? 'Öffnen') . '</a>' : '<span class="zk-ohne">Ihnen fehlt das Recht dafür. Bitte bei der Praxisleitung melden.</span>') . '</li>';
            }
            $o .= '</ul></section>';
        }
        return $o === '' && ($f = $text($d['fertig'] ?? '')) !== '' ? '<section class="card zk" data-zustaendig><h2>' . $f . '</h2><p class="zk-fertig">' . self::ico('haken') . 'Auf diesen Listen ist nichts mehr offen.</p></section>' : $o;
    }

    /**
     * @param list<string> $gruppen Gruppen der angemeldeten Person in der Basis
     * @param list<array> $personen Personenliste der Basis
     * @param int $fertig gerade abgehakter Auftrag („Rückgängig“)
     */
    public static function start(string $meldung, array $gruppen, array $personen = [], int $fertig = 0): string {
        $k = tk_modul();
        if ($fertig > 0 && method_exists($k, 'rueckRest') && ($rest = $k->rueckRest(Auftraege::meineZeit($fertig, self::$login))) > 0) {
            $meldung = $k->rueckLeiste($rest, self::u('/'), ['praxisherz-csrf' => self::$csrf, 'aktion' => 'auftrag-zurueck', 'id' => $fertig], (Auftraege::eins($fertig)['art'] ?? '') === 'nachricht' ? 'Als gelesen vermerkt.' : 'Auftrag erledigt.');
        }
        if (Praxistage::zu()) return '<div class="tk">' . self::kopfzeile('/', self::zaehler($gruppen)) . $meldung . self::zustaendigKarten() . self::zuKarte() . self::auftragKarte($personen) . self::meinePins(Aufgaben::platzVon(self::$login)['platz'], self::u('/')) . '</div>';
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $funktionen = array_column(Aufgaben::funktionen(), 'name', 'id');
        $pv = Aufgaben::platzVon(self::$login);
        $je = Einteilung::plaetzeVon(self::$login);
        $heute = Einteilung::fensterAm((int)date('N'));
        $jetzt = Einteilung::aktuell();
        $filter = ['platz' => $pv['platz'], 'plaetze' => array_map(fn($x) => $x['platz'], $je), 'funktionen' => Aufgaben::funktionenVon(self::$login, $gruppen), 'uebernommen' => Uebernahme::von(self::$login, date('Y-m-d'))];
        $fids = $filter['funktionen'];
        $mein = Aufgaben::anstehend($filter);
        $stand = Aufgaben::stand($mein);
        $hier = self::u('/');
        $o = '<div class="tk">' . self::kopfzeile('/', self::zaehler($gruppen)) . $meldung;
        $quelleTag = static fn(string $q): string => match ($q) { 'plan' => ' ' . self::tag('laut Wochenplan'), 'dienst' => ' ' . self::tag('laut Dienstplan'),
            'pc' => ' ' . self::tag('laut PC' . (Einteilung::$pc ? ' „' . Einteilung::$pc['name'] . '“' : '')), default => '' };
        // Der Dienstplan geht vor (Wunsch des Nutzers 16.12.2026): dann bleibt die eigene Wahl ausgegraut.
        $knopf = static fn(array $felder, string $name, bool $an, bool $dienst): string => self::form('platz', $felder, 'inline') . '<button class="small ' . ($an ? 'primary' : 'secondary') . '" aria-pressed="' . ($an ? 'true' : 'false') . '"'
            . ($dienst ? ' disabled title="Der Dienstplan legt den Arbeitsplatz fest."' : '') . '>' . tk_h($name) . '</button></form>';

        $o .= self::zustaendigKarten();
        // Arbeitsplatz für den ganzen Tag; mit Zeitfenstern darunter je Fenster (vormittags kann ein anderer gelten als nachmittags).
        $ganz = $je[0];
        $geteilt = count(array_unique(array_map(fn($f) => $je[$f['id']]['platz'], $heute))) > 1;
        $o .= '<section class="card tk-platz"><div class="tk-platzwahl"><span class="muted">Heute bin ich' . ($heute ? ' (ganzer Tag)' : '') . ':</span>';
        if (!$plaetze) $o .= ' <span class="muted">Es gibt noch keine Arbeitsplätze.</span> ' . self::plaetzeAnlegen();
        $gew = $geteilt ? 0 : ($heute ? $je[$heute[0]['id']]['platz'] : $ganz['platz']);
        $dienstGanz = !$geteilt && ($heute ? $je[$heute[0]['id']]['quelle'] : $ganz['quelle']) === 'dienst';
        foreach ($plaetze as $id => $name) $o .= $knopf(['platz' => $id], $name, $gew === (int)$id, $dienstGanz);
        if (!$geteilt) $o .= $quelleTag($heute ? $je[$heute[0]['id']]['quelle'] : $ganz['quelle']);
        // Vorschlag aus dem PC (Bereich laut Einrichtung → Arbeitsplätze): ein Klick übernimmt ihn als Wahl für heute.
        $vor = Einteilung::pcVorschlag(self::$login);
        if ($vor > 0 && isset($plaetze[$vor]) && !$dienstGanz && ($geteilt || $gew !== $vor) && !array_filter($je, fn($x) => $x['quelle'] === 'wahl')) {
            $o .= '<span class="tk-vorschlag">Sie sitzen am PC' . (Einteilung::$pc ? ' „' . tk_h(Einteilung::$pc['name']) . '“' : '') . ' (' . tk_h($plaetze[$vor]) . '). '
                . self::form('platz', ['platz' => $vor], 'inline') . '<button class="small primary">Heute ' . tk_h($plaetze[$vor]) . '</button></form></span>';
        }
        $wahl = array_filter($je, fn($x) => $x['quelle'] === 'wahl');
        if ($wahl) $o .= self::form('platz', ['platz' => 0], 'inline') . '<button class="link" title="Eigene Wahl für heute zurücknehmen; es gilt wieder der Plan.">Wahl zurücknehmen</button></form>';
        $o .= '</div>';
        if ($heute && $plaetze) {
            $o .= '<details class="tk-fensterwahl"' . ($geteilt ? ' open' : '') . '><summary>' . ($geteilt ? implode(' · ', array_map(fn($f) => tk_h($f['name']) . ': ' . tk_h($plaetze[$je[$f['id']]['platz']] ?? '–'), $heute)) : 'Je Zeitfenster anders wählen') . '</summary>';
            foreach ($heute as $f) {
                $x = $je[$f['id']];
                $o .= '<div class="tk-platzwahl"><span class="muted tk-fname">' . tk_h(Einteilung::fensterText($f)) . ':</span>';
                foreach ($plaetze as $id => $name) $o .= $knopf(['platz' => $id, 'fenster' => $f['id']], $name, $x['platz'] === (int)$id, $x['quelle'] === 'dienst');
                $o .= $quelleTag($x['quelle']) . '</div>';
            }
            $o .= '</details>';
        }
        if ($fids) $o .= '<p class="tk-funktionen"><span class="muted">Zuständig für:</span> ' . implode(' ', array_map(fn($f) => self::tag($funktionen[$f] ?? ''), $fids)) . '</p>';
        if ($stand['gesamt'] > 0) $o .= self::balken($stand['gesamt'] - $stand['offen'], $stand['gesamt']) . '<p class="muted tk-klein">' . ($stand['gesamt'] - $stand['offen']) . ' von ' . $stand['gesamt'] . ' Pflichtaufgaben für heute und diese Woche erledigt.</p>';
        $o .= '</section>';

        // Aufträge an mich ganz oben; ist keiner offen, steht die Karte (Schreiben, „Von Ihnen“) hinter den Aufgaben
        $auftraege = self::auftragKarte($personen);
        $oben = Auftraege::fuer(self::$login, $personen) !== [];
        if ($oben) $o .= $auftraege;
        // Aufgaben von Personen, die heute fehlen (nur Name, nie der Grund); übernommen = steht darunter bei den eigenen Aufgaben
        foreach (Uebernahme::offen(Uebernahme::$personen) as $login => $p) {
            $o .= '<section class="card tk-uebernahme" id="' . tk_h(Uebernahme::anker((string)$login)) . '"><h2>' . tk_h($p['name']) . ' fehlt heute ' . self::tag(count($p['aufgaben']) . ' offen', 'warn') . '</h2>' . self::form('uebernehmen', [])
                . '<ul class="tk-uliste">';
            foreach ($p['aufgaben'] as $a) $o .= '<li><label class="check"><input type="checkbox" name="aufgaben[]" value="' . (int)$a['id'] . '" checked> <span>' . tk_h($a['titel']) . ' <small class="muted">' . tk_h(self::zielText($a, $plaetze, $funktionen)) . '</small></span></label></li>';
            $o .= '</ul><p class="actions"><button class="primary">Für heute übernehmen</button></p></form></section>';
        }

        // Aus anderen Modulen (nur Zahlen mit Link; abgehakt wird dort): Wiedervorlagen im Telefon, Aufgaben zu Dokumenten, QM-Lesepflichten
        $andere = AndereModule::zeilen(self::$login, array_values(array_unique(array_filter(array_merge([(int)$pv['platz']], array_map('intval', $filter['plaetze']))))), in_array('hausbesuche', tk_modul()->menue()['basis'] ?? [], true));
        if ($andere) {
            $o .= '<section class="card tk-andere"><h2>Aus anderen Modulen</h2><ul class="tk-andere-liste">';
            foreach ($andere as $z) $o .= '<li><a href="' . tk_h($z['link']) . '"><strong>' . tk_h($z['titel']) . '</strong><span>' . tk_h($z['text']) . '</span><small class="muted">' . tk_h($z['fuer']) . '</small>'
                . self::ico('weiter') . '</a></li>';
            $o .= '</ul></section>';
        }

        $o .= self::meinePins((int)$pv['platz'], $hier);
        $kein = !array_filter($filter['plaetze']);
        if (!$mein) {
            $o .= '<section class="card"><h2>Heute</h2><p class="muted">' . ($kein && $plaetze ? 'Bitte oben den Arbeitsplatz für heute wählen, dann erscheinen hier die Aufgaben.' : 'Für heute steht nichts an. ✓') . '</p></section>';
        }
        // Reihenfolge aus dem Wochenraster: eingeteilte Aufgaben nach ihrer Stelle, die übrigen danach
        usort($mein, fn($x, $y) => $x['epos'] <=> $y['epos']);
        $offenText = static function (array $teil): string {
            $offen = count(array_filter($teil, fn($a) => !$a['erledigt'] && $a['pflicht'] === 1));
            $opt = count(array_filter($teil, fn($a) => !$a['erledigt'] && $a['pflicht'] === 0));
            return $offen > 0 ? self::tag($offen . ' offen', 'warn') : ($opt > 0 ? self::tag('Pflicht erledigt', 'ok') : self::tag('✓ erledigt', 'ok'));
        };
        // Zeitfenster des Tages (Wochenraster): je Fenster der Arbeitsplatz dieser Zeit
        foreach ($heute as $f) {
            $teil = array_values(array_filter($mein, fn($a) => $a['fenster'] === $f['id']));
            if (!$teil) continue;
            $pl = $je[$f['id']]['platz'];
            $o .= '<section class="card' . ($f['id'] === $jetzt ? ' tk-jetzt' : '') . '" id="f' . $f['id'] . '"><h2>' . tk_h($f['name']) . ' <small class="tk-eigen">' . Einteilung::uhr($f['von']) . '–' . Einteilung::uhr($f['bis']) . '</small>'
                . ($f['id'] === $jetzt ? ' ' . self::tag('jetzt') : '') . ' ' . $offenText($teil) . ($pl > 0 ? ' <small class="muted">' . tk_h($plaetze[$pl] ?? '') . '</small>' : '') . '</h2><ul class="tk-liste">';
            foreach ($teil as $a) $o .= self::zeile($a, $a['art'] === 'platz' ? '' : self::zielText($a, $plaetze, $funktionen), $hier);
            $o .= '</ul></section>';
        }
        foreach (['heute' => 'Heute', 'woche' => 'Diese Woche', 'spaeter' => 'Diesen Monat und später'] as $g => $titel) {
            $teil = array_values(array_filter($mein, fn($a) => !$a['fenster'] && $a['gruppe'] === $g));
            if (!$teil) continue;
            $o .= '<section class="card"><h2>' . ($heute && $g === 'heute' ? 'Ganztags' : $titel) . ' ' . $offenText($teil) . '</h2><ul class="tk-liste">';
            foreach ($teil as $a) $o .= self::zeile($a, self::zielText($a, $plaetze, $funktionen), $hier);
            $o .= '</ul></section>';
        }
        if ($kein && $plaetze && $mein) $o .= '<p class="muted">Ohne Arbeitsplatz erscheinen nur Aufgaben für alle und für Ihre Zuständigkeiten.</p>';

        if (!$oben) $o .= $auftraege;
        // Abläufe (mehrere Schritte nacheinander): fällige Schritte und Durchgänge, die auf ein Datum warten
        $ab = Ablaeufe::meine($pv['platz'], $fids);
        if ($ab) {
            $f = count(array_filter($ab, fn($x) => $x['stand']['bereit']));
            $o .= '<section class="card" id="ablaeufe"><h2>Abläufe ' . ($f > 0 ? self::tag($f . ' fällig', 'warn') : self::tag('wartet', '')) . '</h2>' . AblaufAnsicht::laufListe($ab) . '</section>';
        }

        // Vorrat (Notfallkoffer, Medikamente): Was abläuft, erscheint hier als Aufgabe „Nachbestellen“, bis es nachbestellt bzw. ersetzt ist.
        $vor = self::$r['vorrat'] ? array_values(array_filter(Vorrat::faellig(), fn($p) => $p['stufe'] === 'err' || !Vorrat::nachbestellt($p))) : [];
        if ($vor) {
            $o .= '<section class="card" id="vorrat"><h2>Vorrat: nachbestellen ' . self::tag(count($vor) . ' offen', 'warn') . '</h2><ul class="tk-liste">';
            foreach ($vor as $p) {
                $o .= '<li><span class="tk-text"><strong><a href="' . tk_h(self::u('/vorrat', ['ort' => (int)$p['ort']])) . '#v' . (int)$p['id'] . '">' . tk_h($p['name']) . '</a></strong><small>'
                    . tk_h(implode(' · ', array_filter([(string)$p['ort_name'], (string)$p['menge'], ($p['stufe'] === 'err' ? 'abgelaufen am ' : 'läuft ab am ') . self::d((string)$p['ablauf'])], fn($t) => $t !== ''))) . '</small></span>'
                    . self::tag($p['stufe_text'], $p['stufe']) . self::vorratKnopf($p, $hier . '#vorrat') . '</li>';
            }
            $o .= '</ul></section>';
        }

        $faellig = array_values(array_filter(Geraete::liste(), fn($g) => in_array($g['stufe'], ['err', 'warn'], true)));
        if ($faellig && self::$r['geraete']) {
            $o .= '<section class="card"><h2>Geräte: Wartung fällig</h2><ul class="tk-liste">';
            foreach ($faellig as $g) {
                $o .= '<li><span class="tk-text"><strong><a href="' . tk_h(self::u('/geraete', ['geraet' => $g['id']])) . '">' . tk_h($g['name']) . '</a></strong><small>' . tk_h(implode(' · ', array_filter([$g['standort'], $g['art'], 'fällig am ' . self::d($g['naechste'])]))) . '</small></span>'
                    . self::tag($g['stufe_text'], $g['stufe']) . '</li>';
            }
            $o .= '</ul></section>';
        }
        return $o . '</div>';
    }

    // ---- Team: Tafel je Arbeitsplatz, darunter Funktionen -----------------------------------------------------------

    /** @param list<array{login:string,name:string,gruppen:list<string>}> $personen */
    public static function team(string $meldung, array $personen, array $gruppen): string {
        $alle = Aufgaben::anstehend();
        $besetzung = Aufgaben::besetzung($personen);
        $hier = self::u('/team');
        // Reihenfolge wie im Wochenraster: Zeitfenster nach Uhrzeit, darin die Stelle; nicht Eingeteilte danach
        $fl = Einteilung::fensterNachId();
        $rang = array_flip(array_keys($fl));
        usort($alle, fn($x, $y) => [$x['fenster'] ? $rang[$x['fenster']] : ($x['fenster'] === 0 ? -1 : 99), $x['epos']] <=> [$y['fenster'] ? $rang[$y['fenster']] : ($y['fenster'] === 0 ? -1 : 99), $y['epos']]);
        $o = '<div class="tk" data-neuladen="60">' . self::kopfzeile('/team', self::zaehler($gruppen)) . $meldung;
        $spalte = static function (string $titel, array $teil, string $wer) use ($hier, $fl): string {
            $pflicht = array_values(array_filter($teil, fn($a) => $a['pflicht'] === 1));
            $fertig = count(array_filter($pflicht, fn($a) => $a['erledigt']));
            $s = '<section class="card tk-spalte"><h2><span>' . tk_h($titel) . '</span>' . ($pflicht ? self::tag($fertig . '/' . count($pflicht), $fertig === count($pflicht) ? 'ok' : 'warn') : '') . '</h2>'
                . '<p class="muted tk-klein">' . ($wer !== '' ? tk_h($wer) : 'heute niemand eingetragen') . '</p>';
            if (!$teil) return $s . '<p class="muted leerstand">Keine Aufgaben.</p></section>';
            $s .= ($pflicht ? self::balken($fertig, count($pflicht)) : '') . '<ul class="tk-liste eng">';
            foreach ($teil as $a) $s .= self::zeile($a, $a['fenster'] ? (string)($fl[$a['fenster']]['name'] ?? '') : '', $hier);
            return $s . '</ul></section>';
        };
        $plaetze = Aufgaben::plaetze();
        if (Praxistage::zu()) return $o . self::zuKarte() . self::pinnwand($plaetze, Notizen::offen(), $hier) . '</div>';
        $o .= self::pinnwand($plaetze, Notizen::offen(), $hier);
        $o .= '<h2 class="tk-abschnitt">Arbeitsplätze heute</h2><div class="tk-tafel">';
        foreach ($plaetze as $p) {
            $o .= $spalte($p['name'], array_values(array_filter($alle, fn($a) => $a['art'] === 'platz' && (int)$a['ziel'] === (int)$p['id'])), implode(', ', $besetzung[(int)$p['id']] ?? []));
        }
        if (!$plaetze) $o .= self::ohnePlaetze();
        $o .= '</div>';
        $rest = '';
        $fuerAlle = array_values(array_filter($alle, fn($a) => $a['art'] === 'alle'));
        if ($fuerAlle) $rest .= $spalte('Alle', $fuerAlle, 'gilt für das ganze Team');
        foreach (Aufgaben::funktionen() as $f) {
            $teil = array_values(array_filter($alle, fn($a) => $a['art'] === 'funktion' && (int)$a['ziel'] === (int)$f['id']));
            $namen = array_column(array_filter($personen, fn($p) => in_array($p['login'], $f['personen'], true) || ($f['gruppe'] !== '' && in_array($f['gruppe'], $p['gruppen'], true))), 'name');
            if ($teil) $rest .= $spalte($f['name'], $teil, $namen ? implode(', ', $namen) : 'noch niemandem zugeordnet');
        }
        if ($rest !== '') $o .= '<h2 class="tk-abschnitt">Zuständigkeiten</h2><div class="tk-tafel">' . $rest . '</div>';
        return $o . '</div>';
    }

    /** Eine angepinnte Notiz mit Abhak-Knopf. */
    private static function pin(array $n, string $zurueck): string {
        $wann = date('Y-m-d', (int)$n['zeit']) === date('Y-m-d') ? 'heute ' . date('H:i', (int)$n['zeit']) : date('d.m. H:i', (int)$n['zeit']);
        return '<div class="tk-pin"><p>' . tk_h((string)$n['text']) . '</p><small>' . tk_h($n['name'] . ' · ' . $wann) . '</small>' . self::form('notiz-erledigt', ['id' => (int)$n['id']], 'tk-pinform', $zurueck)
            . '<button class="ib" title="Erledigt, Notiz abnehmen" aria-label="' . tk_h('Notiz abhaken: ' . mb_substr((string)$n['text'], 0, 60)) . '">' . self::ico('haken') . '</button></form></div>';
    }

    /**
     * Pinnwand (Entwurf C): je Arbeitsplatz die offenen Notizen und ein Feld für eine neue. Zugeklappt, wenn nichts hängt.
     * @param list<array{id:int|string,name:string}> $plaetze
     * @param array<int,list<array>> $offen
     */
    private static function pinnwand(array $plaetze, array $offen, string $zurueck): string {
        if (!$plaetze) return '';
        $n = array_sum(array_map('count', $offen));
        $o = '<h2 class="tk-abschnitt" id="pinnwand">Pinnwand ' . ($n > 0 ? self::tag((string)$n, 'warn') : '') . ' <small class="muted">Notizen für die Nächste am Arbeitsplatz – bleiben, bis jemand sie abhakt</small></h2><div class="tk-tafel tk-pinnwand">';
        foreach ($plaetze as $p) {
            $teil = $offen[(int)$p['id']] ?? [];
            $o .= '<section class="card tk-spalte tk-pinspalte"><h2><span>' . tk_h($p['name']) . '</span>' . ($teil ? self::tag((string)count($teil), 'warn') : '') . '</h2>';
            $o .= self::plusFeld('Notiz für ' . $p['name'] . ' anpinnen', self::form('notiz-neu', ['platz' => (int)$p['id']], '', $zurueck . '#pinnwand')
                . '<label><span class="tk-unsichtbar">Notiz für ' . tk_h($p['name']) . '</span><textarea name="text" rows="2" maxlength="300" required placeholder="Was soll die nächste Person wissen?"></textarea></label>'
                . '<p class="actions"><button class="small">Anpinnen</button> <small class="muted">Keine Patientennamen – Kürzel genügen.</small></p></form>', false, '', 'ib');
            foreach ($teil as $x) $o .= self::pin($x, $zurueck . '#pinnwand');
            $o .= '</section>';
        }
        return $o . '</div>';
    }

    // ---- Gerätebuch -------------------------------------------------------------------------------------------------

    private static function feld(string $label, string $name, string $wert, string $typ = 'text', string $extra = ''): string {
        return '<label>' . tk_h($label) . '<input type="' . $typ . '" name="' . $name . '" value="' . tk_h($wert) . '"' . $extra . '></label>';
    }

    /** Verknüpftes Dokument aus dem QM: Link einfügen, gelesen wird er in Aufgaben::qmDokument. */
    private static function qmFeld(int $id): string {
        return self::feld('Anleitung aus dem QM (freiwillig)', 'qm_dok', $id > 0 ? '/qm/dokument/' . $id : '', 'text', ' maxlength="300" placeholder="Link aus dem QM hier einfügen" autocomplete="off"');
    }

    private static function geraetFormular(?array $g): string {
        $w = static fn(string $k): string => (string)($g[$k] ?? '');
        return self::form('geraet-speichern', ['id' => (int)($g['id'] ?? 0)], 'tk-form', self::u('/geraete', ['geraet' => (int)($g['id'] ?? 0)]))
            . '<div class="tk-felder">' . self::feld('Gerät', 'name', $w('name'), 'text', ' maxlength="100" required') . self::feld('Standort', 'standort', $w('standort'), 'text', ' maxlength="60"')
            . self::feld('Seriennummer', 'seriennr', $w('seriennr'), 'text', ' maxlength="60"') . self::feld('Art der Prüfung (z. B. Wartung, MTK, STK)', 'art', $w('art'), 'text', ' maxlength="60"')
            . self::feld('Intervall in Monaten (0 = keine regelmäßige Wartung)', 'monate', (string)(int)($g['monate'] ?? 12), 'number', ' min="0" max="240"')
            . self::feld('Nächste Fälligkeit', 'naechste', $w('naechste'), 'date')
            . self::feld('Firma', 'firma', $w('firma'), 'text', ' maxlength="100"') . self::feld('Ansprechpartner', 'kontakt', $w('kontakt'), 'text', ' maxlength="100"')
            . self::feld('Telefon', 'telefon', $w('telefon'), 'tel', ' maxlength="40"') . self::feld('E-Mail', 'email', $w('email'), 'email', ' maxlength="120"')
            . self::feld('Notiz', 'notiz', $w('notiz'), 'text', ' maxlength="300"')
            . self::qmFeld((int)($g['qm_dok'] ?? 0)) . '</div>'
            . '<p class="actions"><button class="primary">' . ($g ? 'Speichern' : 'Gerät hinzufügen') . '</button></p></form>';
    }

    /** Seite eines Geräts: Kopf mit Fälligkeit und Etikett-Knopf, Reiter Stammdaten | Dokumente | Wartungen. */
    private static function geraeteakte(array $g, string $reiter, bool $darf): string {
        $id = (int)$g['id'];
        $dok = Geraete::dokumente($id);
        $w = Geraete::wartungen($id);
        $alle = ['stamm' => ['Stammdaten', 0], 'dokumente' => ['Dokumente', count($dok)], 'wartungen' => ['Wartungen', count($w)]];
        if (!isset($alle[$reiter])) $reiter = $darf ? 'stamm' : 'dokumente';
        $hier = self::u('/geraete', ['geraet' => $id, 'reiter' => $reiter]);
        $o = '<p><a href="' . tk_h(self::u('/geraete')) . '">← Alle Geräte</a></p><div class="tk-aktekopf"><h2>' . tk_h($g['name']) . '</h2>' . self::tag($g['stufe_text'], $g['stufe'])
            . '<span class="tk-fuell"></span>' . (self::$etikettDrucker ? self::form('geraet-etikett', ['id' => $id], 'inline') . '<button class="secondary small mit-icon" title="Auf dem Etikettendrucker' . tk_h(self::$etikettName) . ' (' . tk_h(self::etikettText()) . ')">'
                . self::ico('qr') . 'Etikett drucken</button></form>' : '')
            . '<a class="button secondary small mit-icon" href="' . tk_h(tk_basis() . '/geraete/etikett/' . $id) . '" target="_blank" rel="noopener">' . self::ico('qr') . (self::$etikettDrucker ? 'Im Browser' : 'Etikett drucken') . '</a></div>'
            . '<section class="card"><nav class="tk-aktereiter" aria-label="Bereiche der Geräteakte">';
        foreach ($alle as $k => [$text, $zahl]) {
            $o .= '<a href="' . tk_h(self::u('/geraete', ['geraet' => $id, 'reiter' => $k])) . '"' . ($k === $reiter ? ' class="on" aria-current="page"' : '') . '>' . $text . ($zahl > 0 ? ' <span class="n">' . $zahl . '</span>' : '') . '</a>';
        }
        $o .= '</nav>';
        if ($reiter === 'stamm') {
            if ($darf) {
                $o .= self::geraetFormular($g) . '<p class="actions">' . self::form('geraet-loeschen', ['id' => $id], 'inline', self::u('/geraete')) . self::muell('Gerät „' . $g['name'] . '“ aus dem Gerätebuch nehmen', 'Gerät löschen?') . '</form></p>';
            } else {
                $zeilen = ['Standort' => $g['standort'], 'Seriennummer' => $g['seriennr'], 'Art der Prüfung' => $g['art'], 'Nächste Fälligkeit' => self::d((string)$g['naechste']), 'Firma' => $g['firma'], 'Ansprechpartner' => $g['kontakt'], 'Telefon' => $g['telefon'], 'Notiz' => $g['notiz']];
                $o .= '<table>';
                foreach ($zeilen as $k => $v) if ((string)$v !== '') $o .= '<tr><th>' . $k . '</th><td>' . tk_h((string)$v) . '</td></tr>';
                $o .= '</table>';
            }
        } elseif ($reiter === 'dokumente') {
            $o .= '<ul class="tk-liste tk-doks">';
            foreach ($dok as $d) {
                $o .= '<li><span class="tk-pdf">' . self::ico('pdf') . '</span><span class="tk-text"><strong>' . tk_h($d['titel']) . '</strong><small>PDF, ' . self::groesse((int)$d['groesse']) . ' · hochgeladen am ' . date('d.m.Y', (int)$d['zeit']) . ' von ' . tk_h($d['name']) . '</small></span>'
                    . '<a class="button secondary small" href="' . tk_h(tk_basis() . '/geraete/dokument/' . (int)$d['id']) . '" target="_blank" rel="noopener">Öffnen</a>'
                    . ($darf ? self::form('dokument-loeschen', ['id' => (int)$d['id']], 'inline', $hier) . self::muell('Dokument „' . $d['titel'] . '“ löschen', 'Dokument löschen?') . '</form>' : '') . '</li>';
            }
            if (!$dok) $o .= '<li class="muted leerstand">Noch keine Dokumente. ' . ($darf ? 'Bedienungsanleitung, Prüfprotokoll oder Einweisungsnachweis als PDF ablegen.' : '') . '</li>';
            $o .= '</ul>';
            if ($darf) $o .= '<div class="tk-ablage" data-hochladen="' . tk_h(tk_basis() . '/geraete/hochladen?geraet=' . $id) . '" data-weiter="' . tk_h($hier) . '" tabindex="0" role="button">' . self::ico('pdf')
                . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB je Datei)</small><input type="file" accept="application/pdf,.pdf" multiple hidden><p class="tk-ablage-stand" role="status" hidden></p></div>';
        } else {
            if ($darf) $o .= '<h3>Wartung eintragen</h3>' . self::form('wartung', ['id' => $id], 'tk-form', $hier) . '<div class="tk-felder">'
                . self::feld('Datum', 'datum', date('Y-m-d'), 'date', ' required') . self::feld('Notiz (z. B. Prüfer, Ergebnis)', 'notiz', '', 'text', ' maxlength="300"') . '</div><p class="actions"><button class="primary">Wartung eintragen</button></p></form>';
            if ($w) {
                $o .= '<h3>Bisherige Wartungen</h3><table><tr><th>Datum</th><th>Notiz</th><th>Eingetragen von</th></tr>';
                foreach ($w as $z) $o .= '<tr><td>' . self::d($z['datum']) . '</td><td>' . tk_h($z['notiz']) . '</td><td>' . tk_h($z['name']) . '</td></tr>';
                $o .= '</table>';
            } else $o .= '<p class="muted leerstand">Noch keine Wartung eingetragen.</p>';
        }
        return $o . '</section>';
    }

    private static function groesse(int $b): string { return $b >= 1048576 ? str_replace('.', ',', (string)round($b / 1048576, 1)) . ' MB' : max(1, (int)round($b / 1024)) . ' KB'; }

    /** Etikett zum Aufkleben (eigene Seite ohne Rahmen): QR-Code mit der Adresse der Geräteakte, Name, Standort, nächste Wartung. */
    public static function etikett(array $g, string $adresse, string $praxis): string {
        $base = tk_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Etikett ' . tk_h($g['name']) . '</title>'
            . '<link rel="stylesheet" href="' . tk_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script></head><body class="tk-druck tk-etikettseite">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> Ausschneiden und auf das Gerät kleben. Der Code öffnet nach der Anmeldung die Geräteakte.</p>'
            . '<div class="tk-etikett">' . Qr::svg($adresse, 'class="tk-qr" role="img" aria-label="QR-Code zur Geräteakte"') . '<div><strong>' . tk_h($g['name']) . '</strong>'
            . ($g['standort'] !== '' ? '<small>' . tk_h($g['standort']) . '</small>' : '') . ($g['seriennr'] !== '' ? '<small>SN ' . tk_h($g['seriennr']) . '</small>' : '')
            . ($g['naechste'] !== '' ? '<small>Nächste Wartung: ' . date('m/Y', (int)strtotime((string)$g['naechste'])) . '</small>' : '') . '<small class="praxis">' . tk_h($praxis) . '</small></div></div></body></html>';
    }

    public static function geraete(string $meldung, array $get, array $gruppen): string {
        $darf = self::$r['geraete'];
        $liste = Geraete::liste();
        $o = '<div class="tk">' . self::kopfzeile('/geraete', self::zaehler($gruppen)) . $meldung;
        // Geräteakte (Entwurf A, Wahl des Nutzers 29.11.2026): eigene Seite je Gerät mit Reitern; lesen dürfen alle, ändern nur mit dem Recht „geraete“.
        $g = (int)($get['geraet'] ?? 0) > 0 ? Geraete::geraet((int)$get['geraet']) : null;
        if ($g) return $o . self::geraeteakte($g, (string)($get['reiter'] ?? ''), $darf) . '</div>';
        $o .= '<section class="card tk-mitplus"><h2>Geräte</h2>' . ($darf ? self::plusFeld('Gerät hinzufügen', self::geraetFormular(null), !$liste) : '');
        if (!$liste) $o .= '<p class="muted leerstand">Noch keine Geräte eingetragen.' . ($darf ? ' Oben das erste Gerät hinzufügen.' : '') . '</p>';
        else {
            if (count($liste) > 9) $o .= '<input type="search" class="tk-suchfeld" data-filtert=".tk-geraete tbody" placeholder="Gerät suchen" aria-label="Gerät suchen">';
            $o .= '<div class="tk-breit"><table class="tk-geraete tk-karten"><tr><th>Gerät</th><th>Intervall</th><th>Nächste Fälligkeit</th><th>Ansprechpartner</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
            foreach ($liste as $x) {
                $kontakt = array_filter([(string)$x['kontakt'], (string)$x['telefon']], fn($t) => $t !== '');
                $auf = tk_h(self::u('/geraete', ['geraet' => $x['id']] + ($darf ? [] : ['reiter' => 'dokumente'])));
                $o .= '<tr><td><a href="' . $auf . '"><strong>' . tk_h($x['name']) . '</strong></a><br><small>' . tk_h(implode(' · ', array_filter([(string)$x['standort'], $x['seriennr'] !== '' ? 'SN ' . $x['seriennr'] : ''], fn($t) => $t !== ''))) . '</small>'
                    . ((int)$x['qm_dok'] > 0 ? '<br><small><a href="/qm/dokument/' . (int)$x['qm_dok'] . '">QM-Dokument</a></small>' : '') . '</td>'
                    . '<td>' . ((int)$x['monate'] > 0 ? ((int)$x['monate'] % 12 === 0 ? ((int)$x['monate'] === 12 ? 'jährlich' : 'alle ' . intdiv((int)$x['monate'], 12) . ' Jahre') : 'alle ' . (int)$x['monate'] . ' Monate') : '–')
                    . ($x['art'] !== '' ? '<br><small>' . tk_h($x['art']) . '</small>' : '') . '</td>'
                    . '<td>' . ($x['naechste'] !== '' ? self::d($x['naechste']) . ' ' : '') . self::tag($x['stufe_text'], $x['stufe']) . ($x['letzte'] !== '' ? '<br><small>zuletzt ' . self::d($x['letzte']) . '</small>' : '') . '</td>'
                    . '<td>' . tk_h($x['firma']) . ($kontakt ? '<br><small>' . tk_h(implode(' · ', $kontakt)) . '</small>' : '')
                    . ($x['email'] !== '' ? '<br><small><a href="mailto:' . tk_h($x['email']) . '">' . tk_h($x['email']) . '</a></small>' : '') . '</td>';
                $o .= '<td class="tk-rechts"><a class="button secondary small" href="' . $auf . '">Öffnen</a></td>';
                $o .= '</tr>';
            }
            $o .= '</table></div>';
        }
        $o .= '</section>';
        return $o . '</div>';
    }

    // ---- Bestellung (Entwurf B zum Melden, Bestellliste aus C; Wahl des Nutzers 01.12.2026) ------------------------------

    public const BESTELL_REITER = ['melden' => 'Leer melden', 'liste' => 'Bestellliste', 'bestellt' => 'Bestellt', 'artikel' => 'Artikel und Lieferanten'];

    /** Passt der Artikel zur Suche? Jeder Namensschnipsel muss in Name, Artikelnummer oder Lieferant vorkommen (wie im Browser, tasks.js). */
    public static function passt(array $a, string $suche): bool {
        $heu = self::suchtext($a);
        foreach (preg_split('/\s+/u', mb_strtolower(trim($suche)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) if (!str_contains($heu, $w)) return false;
        return true;
    }

    /** Suchtext eines Artikels (klein): Name, Artikelnummer, Lieferant, Gruppe und „ssb“. Steht auch in data-suche der Kachel. */
    private static function suchtext(array $a): string {
        return rtrim(mb_strtolower($a['name'] . ' ' . $a['artnr'] . ' ' . $a['lieferant_name'] . ' ' . ($a['gruppe_name'] ?? '') . ((int)($a['ssb'] ?? 0) === 1 ? ' ssb sprechstundenbedarf' : '')));
    }

    private static function ssb(): string { return '<small class="tk-eigen tk-ssb" title="Sprechstundenbedarf">SSB</small>'; }

    private static function mengeKnopf(string $art, int $artikel, string $hier, string $titel, string $symbol, string $klasse = 'ib'): string {
        return self::form('melden', ['artikel' => $artikel, 'art' => $art], 'inline', $hier) . '<button class="' . $klasse . '" type="submit" title="' . tk_h($titel) . '" aria-label="' . tk_h($titel) . '">'
            . self::ico($symbol) . '</button></form>';
    }

    private static function kachel(array $a, string $hier): string {
        $id = (int)$a['id'];
        $offen = $a['offen_id'] !== null;
        $std = self::mengeText0($a['mengen_liste'][0] ?? 1, $a);
        $o = '<li class="tk-kachel' . ($offen ? ' leer' : '') . '" id="k' . $id . '" data-suche="' . tk_h(self::suchtext($a)) . '">'
            . ((int)$a['ssb'] === 1 ? '<span class="tk-kachel-kopf"><small class="muted">' . tk_h($a['lieferant_name']) . '</small>' . self::ssb() . '</span>' : '<small class="muted">' . tk_h($a['lieferant_name']) . '</small>')
            . ($offen ? '<span class="tk-kachel-name">' . tk_h($a['name']) . ($a['artnr'] !== '' ? '<small>Art.-Nr. ' . tk_h($a['artnr']) . '</small>' : '') . '</span>'
                : self::form('melden', ['artikel' => $id, 'art' => 'melden'], 'tk-kachel-form', $hier) . '<button class="tk-kachel-name" type="submit" title="' . tk_h($std . ' melden') . '">' . tk_h($a['name'])
                . ($a['artnr'] !== '' ? '<small>Art.-Nr. ' . tk_h($a['artnr']) . '</small>' : '') . '</button></form>') . '<div class="tk-kachel-fuss">';
        if ($offen) {
            $o .= '<span class="tag" title="' . tk_h('gemeldet von ' . $a['offen_name'] . ', ' . self::wann((int)$a['offen_zeit'])) . '">' . tk_h(Bestellung::mengeText((int)$a['offen_menge'], $a)) . '</span>'
                . '<span class="tk-fuell"></span>' . self::mengeKnopf('minus', $id, $hier, 'Weniger (' . $std . ')', 'minus') . self::mengeKnopf('plus', $id, $hier, 'Mehr (' . $std . ')', 'plus');
        } else {
            $o .= '<span class="muted">' . tk_h($std) . '</span><span class="tk-fuell"></span>' . self::mengeKnopf('melden', $id, $hier, $std . ' melden', 'plus');
        }
        $o .= '</div><details class="tk-menge"><summary>Andere Menge</summary>' . self::form('melden', ['artikel' => $id, 'art' => 'setzen'], 'tk-mengeform', $hier) . '<span class="tk-mengechips">';
        foreach ($a['mengen_liste'] as $m) $o .= '<button class="chip" type="submit" name="menge" value="' . $m . '">' . tk_h(Bestellung::mengeText($m, $a)) . '</button>';
        $o .= '</span><span class="tk-reihe"><input type="number" name="menge" min="0" max="' . Bestellung::MAX_MENGE . '" value="' . ($offen ? (int)$a['offen_menge'] : '') . '" aria-label="Menge" placeholder="Menge">'
            . '<button class="secondary small" type="submit">Setzen</button></span>' . ($offen ? '<small class="muted">0 = von der Liste nehmen</small>' : '') . '</form></details></li>';
        return $o;
    }

    private static function mengeText0(int $m, array $a): string { return 'Standard: ' . Bestellung::mengeText($m, $a); }

    private static function wann(int $zeit): string {
        $tag = date('Y-m-d', $zeit);
        return ($tag === date('Y-m-d') ? 'heute' : ($tag === date('Y-m-d', strtotime('-1 day')) ? 'gestern' : date(date('Y', $zeit) === date('Y') ? 'd.m.' : 'd.m.Y', $zeit))) . ' ' . date('H:i', $zeit);
    }

    /** @param array<string,mixed> $get */
    public static function bestellung(string $meldung, array $get, array $gruppen, string $praxis): string {
        $ansicht = isset(self::BESTELL_REITER[$get['ansicht'] ?? '']) ? (string)$get['ansicht'] : 'melden';
        if ($ansicht === 'artikel' && !self::$r['bestellen']) $ansicht = 'melden';
        $offen = Bestellung::offen();
        $n = array_sum(array_map('count', $offen));
        $zahlen = ['liste' => $n, 'bestellt' => 0];
        $o = '<div class="tk">' . self::kopfzeile('/bestellung', self::zaehler($gruppen)) . $meldung . '<nav class="vg-reiter tk-bestellreiter" aria-label="Bestellung">';
        foreach (self::BESTELL_REITER as $k => $text) {
            if ($k === 'artikel' && !self::$r['bestellen']) continue;
            $o .= '<a class="vg-tab' . ($k === $ansicht ? ' on' : '') . '" href="' . tk_h(self::u('/bestellung', ['ansicht' => $k === 'melden' ? '' : $k])) . '"' . ($k === $ansicht ? ' aria-current="page"' : '') . '>' . $text
                . (($zahlen[$k] ?? 0) > 0 ? ' <span class="n">' . $zahlen[$k] . '</span>' : '') . '</a>';
        }
        $o .= '</nav>';
        $scan = (int)($get['artikel'] ?? 0) > 0 ? Bestellung::einArtikel((int)$get['artikel']) : null;
        if ((int)($get['artikel'] ?? 0) > 0) return $o . ($scan ? self::artikelKarte($scan) : '<section class="card"><p class="muted">Diesen Artikel gibt es nicht mehr.</p></section>') . '</div>';
        return $o . match ($ansicht) {
            'liste' => self::bestellListe($offen, $praxis),
            'bestellt' => self::bestelltSeite(),
            'artikel' => self::artikelSeite($get),
            default => self::meldenSeite($get, $n, count($offen)),
        } . '</div>';
    }

    private static function meldenSeite(array $get, int $n, int $lieferanten): string {
        $lief = (int)($get['lieferant'] ?? 0);
        $gr = (int)($get['gruppe'] ?? 0);
        $nurSsb = ($get['ssb'] ?? '') === '1';
        $suche = is_string($get['suche'] ?? null) ? mb_substr(trim($get['suche']), 0, 60) : '';
        $alle = Bestellung::lieferanten();
        if ($lief > 0 && !in_array($lief, array_map('intval', array_column($alle, 'id')), true)) $lief = 0;
        $alleArtikel = Bestellung::artikel();
        // Untergruppen (Medikamente, Medizinbedarf, Büro …) nur zeigen, wenn Artikel einer Gruppe zugeordnet sind.
        $mitGruppen = (bool)array_filter($alleArtikel, fn($a) => (int)$a['gruppe'] > 0);
        $mitSsb = (bool)array_filter($alleArtikel, fn($a) => (int)$a['ssb'] === 1);
        if (!$mitGruppen || !in_array($gr, array_map('intval', array_column(Bestellung::gruppen(), 'id')), true)) $gr = 0;
        if (!$mitSsb) $nurSsb = false;
        $filter = ['lieferant' => $lief, 'gruppe' => $gr, 'ssb' => $nurSsb ? '1' : '', 'suche' => $suche];
        $hier = self::u('/bestellung', $filter);
        // Scanner: eigenes Etikett oder Strichcode der Packung im Suchfeld. Mit Skript geht der Code an die Aktion „scan-melden“ (Standardmenge
        // auf die Liste); ohne Skript landet er als Suche hier und es erscheint die Karte des Artikels.
        $rohSuche = is_string($get['suche'] ?? null) ? trim($get['suche']) : '';
        if ($rohSuche !== '' && (mb_strlen($rohSuche) >= 7 || str_contains($rohSuche, 'artikel='))) {
            try {
                return self::artikelKarte(Bestellung::zumScan($rohSuche));
            } catch (\InvalidArgumentException) {
                // gewöhnliche Suche
            }
        }
        $gescannt = isset($get['gescannt']) ? Bestellung::einArtikel((int)$get['gescannt']) : null;
        $o = ($gescannt && (int)($gescannt['offen_menge'] ?? 0) > 0 ? '<p class="notice" role="status">Gescannt: „' . tk_h($gescannt['name']) . '“ steht mit ' . tk_h(Bestellung::mengeText((int)$gescannt['offen_menge'], $gescannt)) . ' auf der Bestellliste.</p>' : '')
            . self::form('scan-melden', [], 'tk-scanform', self::u('/bestellung')) . '<input type="hidden" name="code" value="" data-scan-code></form>'
            // Warteliste der Scans (nur mit Skript): jeder Scan wird erfasst und der Reihe nach gemeldet; Doppeltes fragt nach, ohne weitere Scans aufzuhalten.
            . '<section class="card tk-scanwarte" data-scan-warte="' . tk_h(self::u('/bestellung/scan')) . '" aria-live="polite" hidden><div class="tk-scanwarte-kopf"><h2>' . self::ico('qr') . 'Gescannt <span class="n" data-scan-zahl>0</span></h2>'
            . '<span class="tk-reihe"><span class="muted tk-klein" data-scan-offen></span><a class="button secondary small" href="' . tk_h(self::u('/bestellung', ['ansicht' => 'liste'])) . '">Zur Bestellliste</a>'
            . '<button class="secondary small" type="button" data-scan-leeren title="Fertige Einträge aus der Warteliste nehmen (Meldungen bleiben auf der Bestellliste)">Liste leeren</button></span></div>'
            . '<p class="muted tk-klein">Einfach weiterscannen: Jeder Scan wird erfasst und der Reihe nach gemeldet. Steht ein Artikel schon auf der Liste, erscheint hier eine Frage.</p><ol class="tk-scanliste" data-scan-liste></ol>'
            // Unbekannter Strichcode: wer bestellt, wählt den Artikel gleich in der Zeile des Scans (tasks.js)
            . (self::$r['bestellen'] && $alleArtikel ? '<template data-scan-artikel>' . self::artikelOptionen($alleArtikel) . '</template>' : '') . '</section>';
        $o .= '<div class="tk-bestellsuche">' . '<form method="get" action="' . tk_h(self::u('/bestellung')) . '" class="tk-suchform" role="search">'
            . ($lief > 0 ? '<input type="hidden" name="lieferant" value="' . $lief . '">' : '') . ($gr > 0 ? '<input type="hidden" name="gruppe" value="' . $gr . '">' : '') . ($nurSsb ? '<input type="hidden" name="ssb" value="1">' : '')
            . '<input type="search" name="suche" value="' . tk_h($suche) . '" placeholder="Artikel suchen oder Etikett scannen" aria-label="Artikel suchen oder Etikett scannen" maxlength="' . Scan::MAX . '" data-artikel-suche data-scanfeld autocomplete="off"' . (isset($get['gescannt']) ? ' autofocus' : '') . '></form>';
        $chip = static fn(string $text, bool $an, array $q): string => '<a class="chip' . ($an ? ' an' : '') . '" href="' . tk_h(self::u('/bestellung', $q)) . '">' . tk_h($text) . '</a>';
        if ($mitGruppen || $mitSsb) {
            $o .= '<span class="tk-chips" aria-label="Gruppe">' . $chip('Alle Gruppen', $gr === 0 && !$nurSsb, ['gruppe' => 0, 'ssb' => ''] + $filter);
            foreach (Bestellung::nachGruppen($alleArtikel) as $g) if ($g['id'] > 0) $o .= $chip($g['name'], $gr === $g['id'], ['gruppe' => $g['id']] + $filter);
            if ($mitSsb) $o .= $chip('SSB', $nurSsb, ['ssb' => $nurSsb ? '' : '1'] + $filter);
            $o .= '</span>';
        }
        if (count($alle) > 1) {
            $o .= '<span class="tk-chips" aria-label="Lieferant">' . $chip('Alle', $lief === 0, ['lieferant' => 0] + $filter);
            foreach ($alle as $l) $o .= $chip($l['name'], (int)$l['id'] === $lief, ['lieferant' => (int)$l['id']] + $filter);
            $o .= '</span>';
        }
        $o .= '</div>';
        $artikel = array_values(array_filter(Bestellung::artikel($lief), fn($a) => self::passt($a, $suche) && ($gr === 0 || (int)$a['gruppe'] === $gr) && (!$nurSsb || (int)$a['ssb'] === 1)));
        if (!$alleArtikel) {
            return $o . '<section class="card"><p class="muted leerstand">Noch keine Artikel angelegt. ' . (self::$r['bestellen'] ? 'Unter <a href="' . tk_h(self::u('/bestellung', ['ansicht' => 'artikel'])) . '">Artikel und Lieferanten</a> zuerst einen Lieferanten und dann die Artikel eintragen.'
                : 'Die Artikel legt an, wer in der Praxis bestellt.') . '</p></section>';
        }
        $neu = self::$r['bestellen'] && $suche === '' ? '<li class="tk-kachel neu"><a href="' . tk_h(self::u('/bestellung', ['ansicht' => 'artikel'])) . '#artikel-neu">' . self::ico('plus') . 'Artikel anlegen</a></li>' : '';
        if ($mitGruppen) {
            foreach (Bestellung::nachGruppen($artikel) as $g) {
                $o .= '<section class="tk-kgruppe" data-kgruppe><h3>' . tk_h($g['name']) . ' <small class="muted">' . count($g['artikel']) . '</small></h3><ul class="tk-kacheln">';
                foreach ($g['artikel'] as $a) $o .= self::kachel($a, $hier . '#k' . (int)$a['id']);
                $o .= '</ul></section>';
            }
            if ($neu !== '') $o .= '<ul class="tk-kacheln tk-kneu">' . $neu . '</ul>';
        } else {
            $o .= '<ul class="tk-kacheln">';
            foreach ($artikel as $a) $o .= self::kachel($a, $hier . '#k' . (int)$a['id']);
            $o .= $neu . '</ul>';
        }
        $o .= '<p class="muted tk-nichts"' . ($artikel ? ' hidden' : '') . ' data-nichts>Kein Artikel passt zur Suche.</p>';
        $o .= '<div class="tk-bestellleiste"><span><strong>' . ($n === 1 ? '1 Artikel' : $n . ' Artikel') . ' gemeldet</strong>' . ($n > 0 ? ' <span class="muted">bei ' . ($lieferanten === 1 ? '1 Lieferant' : $lieferanten . ' Lieferanten') . '</span>' : '')
            . '</span><a class="button primary mit-icon" href="' . tk_h(self::u('/bestellung', ['ansicht' => 'liste'])) . '">' . self::ico('wagen') . 'Zur Bestellliste</a></div>'
            . '<p class="muted tk-klein">Name oder Plus antippen = Standardmenge auf die Liste. Grün hinterlegte Artikel stehen schon drauf und kommen nicht doppelt dazu; mehr nur über „+“, eine eigene Menge über „Andere Menge“.</p>';
        return $o;
    }

    /** Bestellliste je Lieferant als Blatt (Entwurf C): Drucken/PDF, Text kopieren, E-Mail, als bestellt abhaken. @param array<int,list<array>> $offen */
    private static function bestellListe(array $offen, string $praxis): string {
        if (!$offen) return '<section class="card">' . \PraxisherzModul::leer('vorrat', 'Die Bestellliste ist leer. Unter „Leer melden“ tragen alle ein, was nachbestellt werden muss.') . '</section>';
        $darf = self::$r['bestellen'];
        $hier = self::u('/bestellung', ['ansicht' => 'liste']);
        $o = $darf ? '' : '<p class="muted">Bestellen und abhaken darf, wer in der Praxis bestellt (Recht „Aufgaben: Bestellungen aufgeben, Artikel und Lieferanten pflegen“).</p>';
        $o .= '<div class="tk-blaetter">';
        foreach ($offen as $lid => $zeilen) {
            $l = Bestellung::lieferant($lid);
            if (!$l) continue;
            $text = Bestellung::text($l, $zeilen, $praxis);
            $o .= '<section class="card tk-bestellkarte" id="l' . $lid . '"><div class="tk-kartenkopf"><h2>' . tk_h($l['name']) . ' ' . self::tag((string)count($zeilen)) . '</h2></div>'
                . '<div class="tk-blatt"><p class="muted">' . tk_h(implode(' · ', array_filter([$praxis, $l['kundennr'] !== '' ? 'Kundennr. ' . $l['kundennr'] : '', date('d.m.Y')], fn($t) => $t !== ''))) . '</p>'
                . ($darf && $l['email'] === '' ? '<p>Für „Per E-Mail“ fehlt die Adresse. ' . self::adresseEintragen($l) . '</p>' : '')
                . (($l['email'] . $l['telefon']) !== '' ? '<p class="muted">an: ' . tk_h(implode(' · ', array_filter([(string)$l['email'], $l['telefon'] !== '' ? 'Tel. ' . $l['telefon'] : ''], fn($t) => $t !== ''))) . '</p>' : '')
                . '<table class="tk-bestelltabelle">';
            foreach ($zeilen as $a) {
                $o .= '<tr><td class="tk-menge-zahl">' . tk_h(Bestellung::mengeText((int)$a['offen_menge'], $a)) . '</td><td>' . tk_h($a['name']) . ((int)$a['ssb'] === 1 ? ' ' . self::ssb() : '') . '<br><small class="muted">gemeldet von ' . tk_h((string)$a['offen_name']) . ', ' . self::wann((int)$a['offen_zeit']) . '</small></td>'
                    . '<td class="muted">' . tk_h($a['artnr']) . '</td><td class="tk-rechts">'
                    . ($darf ? self::form('melden', ['artikel' => (int)$a['id'], 'art' => 'setzen', 'menge' => '0'], 'inline', $hier . '#l' . $lid) . '<button class="ib rot" type="submit" title="' . tk_h('„' . $a['name'] . '“ von der Liste nehmen') . '" aria-label="' . tk_h('„' . $a['name'] . '“ von der Liste nehmen') . '" data-loeschen="Von der Liste nehmen?">' . self::ico('muell') . '</button></form>' : '')
                    . '</td></tr>';
            }
            $o .= '</table></div>';
            if ($darf) {
                $mail = $l['email'] !== '' ? 'mailto:' . $l['email'] . '?subject=' . rawurlencode('Bestellung' . ($praxis !== '' ? ' ' . $praxis : '')) . '&body=' . rawurlencode($text) : '';
                $o .= '<textarea class="tk-unsichtbar" id="text' . $lid . '" readonly tabindex="-1" aria-hidden="true">' . tk_h($text) . '</textarea><div class="tk-bestellfuss">'
                    . '<a class="button secondary mit-icon" href="' . tk_h(tk_basis() . '/bestellung/druck?lieferant=' . $lid) . '" target="_blank" rel="noopener">' . self::ico('drucker') . 'Drucken / PDF</a>'
                    . '<button class="secondary mit-icon" type="button" data-kopieren="text' . $lid . '">' . self::ico('kopie') . 'Text kopieren</button>'
                    . ($mail !== '' ? '<a class="button secondary mit-icon" href="' . tk_h($mail) . '">' . self::ico('mail') . 'Per E-Mail</a>' : '')
                    . self::form('bestellt', ['lieferant' => $lid], 'tk-bestelltform', $hier) . '<button class="secondary mit-icon" type="submit">' . self::ico('haken') . 'Als bestellt abhaken</button></form></div>';
            }
            $o .= '</section>';
        }
        return $o . '</div>';
    }

    /** Lieferant ohne E-Mail-Adresse: zum Formular des Lieferanten, bei einem Eintrag aus dem Verzeichnis dorthin (nur da lässt sie sich ändern). */
    private static function adresseEintragen(array $l): string {
        if ((string)($l['vz'] ?? '') !== '') return 'Der Lieferant kommt aus dem Verzeichnis der Praxis. ' . tk_modul()->ziel('verzeichnis', '', 'E-Mail-Adresse dort eintragen');
        return '<a href="' . tk_h(self::u('/bestellung', ['ansicht' => 'artikel', 'l' => (int)$l['id']])) . '#lieferant-' . (int)$l['id'] . '">E-Mail-Adresse eintragen</a>';
    }

    private static function bestelltSeite(): string {
        $liste = Bestellung::bestelltListe();
        $frist = tk_modul()->fristen()->wert('bestellungen');
        if (!$liste) return '<section class="card"><p class="muted leerstand">Noch nichts bestellt. Bestelltes steht hier' . ($frist === null ? '' : ' ' . $frist . ' Tage lang') . '.</p></section>';
        $o = '<section class="card"><div class="tk-breit"><table class="tk-karten"><tr><th>Bestellt</th><th>Lieferant</th><th>Menge</th><th>Artikel</th><th>Gemeldet von</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
        foreach ($liste as $b) {
            $o .= '<tr><td>' . date('d.m.Y', (int)$b['bestellt']) . '<br><small class="muted">' . tk_h($b['bestellt_name']) . '</small></td><td>' . tk_h($b['lieferant_name']) . '</td><td class="tk-menge-zahl">'
                . tk_h(Bestellung::mengeText((int)$b['menge'], $b)) . '</td><td>' . tk_h($b['artikel_name']) . ((int)$b['ssb'] === 1 ? ' ' . self::ssb() : '') . ($b['artnr'] !== '' ? '<br><small class="muted">Art.-Nr. ' . tk_h($b['artnr']) . '</small>' : '') . '</td><td>' . tk_h($b['name']) . '</td><td class="tk-rechts">'
                . (self::$r['bestellen'] ? self::form('bestellung-zurueck', ['id' => (int)$b['id']], 'inline', self::u('/bestellung', ['ansicht' => 'bestellt'])) . '<button class="ib" type="submit" title="Wieder auf die Bestellliste" aria-label="Wieder auf die Bestellliste">' . self::ico('zurueck') . '</button></form>' : '')
                . '</td></tr>';
        }
        return $o . '</table></div><p class="muted tk-klein">' . ($frist === null ? 'Bestelltes wird nicht von selbst gelöscht.' : 'Bestelltes bleibt ' . $frist . ' Tage sichtbar.') . (count($liste) >= Bestellung::LISTE_MAX ? ' Hier stehen die letzten ' . Bestellung::LISTE_MAX . ' Zeilen.' : '') . '</p></section>';
    }

    private static function lieferantFormular(?array $l): string {
        $w = static fn(string $k): string => (string)($l[$k] ?? '');
        $id = (int)($l['id'] ?? 0);
        $feste = Bestellung::feste();
        $vz = isset($feste[$w('vz')]) ? $w('vz') : '';
        $wahl = '';
        if ($feste) {
            $wahl = '<label>Aus dem Verzeichnis<select name="vz" data-fest-wahl="name telefon email"' . (count($feste) >= 8 ? ' data-suchwahl' : '') . '><option value="">von Hand eintragen</option>';
            foreach ($feste as $k => $f) $wahl .= '<option value="' . tk_h((string)$k) . '"' . ($k === $vz ? ' selected' : '') . ' data-suche="' . tk_h(mb_strtolower($f['name'] . ' ' . $f['gruppe'])) . '" data-fest="' . tk_h((string)json_encode($f, JSON_UNESCAPED_UNICODE)) . '">'
                . tk_h($f['name'] . ($f['gruppe'] !== '' ? ' (' . $f['gruppe'] . ')' : '')) . '</option>';
            $wahl .= '</select></label>';
        }
        return self::form('lieferant-speichern', ['id' => $id], 'tk-form', self::u('/bestellung', ['ansicht' => 'artikel'] + ($id > 0 ? ['l' => $id] : [])) . ($id > 0 ? '#lieferant-' . $id : '#lieferanten'))
            . ($wahl !== '' ? '<p class="muted small" data-fest-hinweis' . ($vz === '' ? ' hidden' : '') . '>Name, Telefon und E-Mail kommen aus dem Verzeichnis der Praxis (Praxis → Verzeichnis) und werden dort geändert.</p>' : '')
            . '<div class="tk-felder">' . $wahl
            . self::feld('Name', 'name', $w('name'), 'text', ' maxlength="100" required') . self::feld('Kundennummer', 'kundennr', $w('kundennr'), 'text', ' maxlength="60"')
            . self::feld('E-Mail für Bestellungen', 'email', $w('email'), 'email', ' maxlength="120"') . self::feld('Telefon', 'telefon', $w('telefon'), 'tel', ' maxlength="40"')
            . self::feld('Notiz (z. B. Bestellschluss, Mindestmenge)', 'notiz', $w('notiz'), 'text', ' maxlength="300"') . '</div><p class="actions"><button class="primary">' . ($l ? 'Speichern' : 'Lieferant hinzufügen') . '</button></p></form>';
    }

    /** @param list<array> $gruppen Bestellung::gruppen() – einmal je Seite geladen, nicht je Artikel */
    private static function artikelFormular(?array $a, array $lieferanten, array $gruppen, int $vorwahl = 0): string {
        $w = static fn(string $k): string => (string)($a[$k] ?? '');
        $id = (int)($a['id'] ?? 0);
        $sel = (int)($a['lieferant'] ?? $vorwahl);
        $o = self::form('artikel-speichern', ['id' => $id], 'tk-form', self::u('/bestellung', ['ansicht' => 'artikel'] + ($id > 0 ? ['a' => $id] : [])) . ($id > 0 ? '#artikel-' . $id : '#artikel')) . '<div class="tk-felder">'
            . self::feld('Artikel', 'name', $w('name'), 'text', ' maxlength="100" required') . '<label>Lieferant<select name="lieferant" required data-suchwahl>';
        foreach ($lieferanten as $l) $o .= '<option value="' . (int)$l['id'] . '"' . ((int)$l['id'] === $sel ? ' selected' : '') . '>' . tk_h($l['name']) . '</option>';
        $o .= '</select></label><label>Gruppe<select name="gruppe" data-suchwahl><option value="0">– ohne Gruppe –</option>';
        foreach ($gruppen as $g) $o .= '<option value="' . (int)$g['id'] . '"' . ((int)$g['id'] === (int)($a['gruppe'] ?? 0) ? ' selected' : '') . '>' . tk_h($g['name']) . '</option>';
        return $o . '</select></label>' . self::feld('Artikelnummer', 'artnr', $w('artnr'), 'text', ' maxlength="60"')
            . self::feld('Einheit (z. B. Karton, Packung, Flasche)', 'einheit', $a ? $w('einheit') : 'Packung', 'text', ' maxlength="30"')
            . self::feld('Mehrzahl (z. B. Kartons; leer = wie Einheit)', 'mehrzahl', $a ? $w('mehrzahl') : 'Packungen', 'text', ' maxlength="30"')
            . self::feld('Standardmengen (z. B. 1, 2, 5)', 'mengen', $a ? $w('mengen') : '1', 'text', ' maxlength="30" inputmode="numeric"')
            . self::feld('Notiz', 'notiz', $w('notiz'), 'text', ' maxlength="300"')
            . self::feld('Strichcode der Packung (freiwillig, mit dem Scanner einlesen)', 'code', $w('code'), 'text', ' maxlength="' . Scan::MAX . '" autocomplete="off" data-scanfeld') . '</div>'
            . '<label class="check"><input type="checkbox" name="ssb" value="1"' . ((int)($a['ssb'] ?? 0) === 1 ? ' checked' : '') . '> SSB – wird als Sprechstundenbedarf bezogen</label>'
            . ($a || !self::$etikettDrucker ? '<p class="actions"><button class="primary">' . ($a ? 'Speichern' : 'Artikel anlegen') . '</button></p></form>'
                // Neuer Artikel mit Etikettendrucker: zweiter Knopf druckt gleich das QR-Etikett, „2×“ merkt sich die letzte Wahl je Person.
                : '<label class="check"><input type="checkbox" name="doppelt" value="1"' . (Bestellung::etikettDoppelt(self::$login) ? ' checked' : '') . '> Etikett 2× drucken</label>'
                . '<p class="actions"><button class="primary">Anlegen</button><button class="secondary mit-icon" name="drucken" value="1" title="Auf dem Etikettendrucker' . tk_h(self::$etikettName) . ' (' . tk_h(self::etikettText()) . ')">'
                . self::ico('qr') . 'Anlegen und Etikett drucken</button></p></form>');
    }

    private static function artikelSeite(array $get): string {
        $lieferanten = Bestellung::lieferanten();
        $artikel = Bestellung::artikel();
        $gruppen = Bestellung::gruppen();
        $hier = self::u('/bestellung', ['ansicht' => 'artikel']);
        $o = '<section class="card tk-mitplus" id="lieferanten"><h2>Lieferanten</h2>' . self::plusFeld('Lieferant hinzufügen', self::lieferantFormular(null), !$lieferanten, 'lieferant-neu');
        if (!$lieferanten) $o .= '<p class="muted leerstand">Noch keine Lieferanten. Zuerst einen Lieferanten anlegen, dann die Artikel.</p>';
        foreach ($lieferanten as $l) {
            $zahl = count(array_filter($artikel, fn($a) => (int)$a['lieferant'] === (int)$l['id']));
            $o .= '<details class="tk-innen" id="lieferant-' . (int)$l['id'] . '"' . ((int)($get['l'] ?? 0) === (int)$l['id'] ? ' open' : '') . '><summary>' . tk_h($l['name']) . ' <small class="muted">' . ($zahl === 1 ? '1 Artikel' : $zahl . ' Artikel') . ($l['kundennr'] !== '' ? ' · Kundennr. ' . tk_h($l['kundennr']) : '') . '</small></summary>'
                . self::lieferantFormular($l) . '<p class="actions">' . self::form('lieferant-loeschen', ['id' => (int)$l['id']], 'inline', $hier . '#lieferanten') . self::muell('Lieferant „' . $l['name'] . '“ löschen', 'Lieferant löschen?') . '</form></p></details>';
        }
        $o .= '</section>';
        $o .= '<section class="card" id="gruppen"><h2>Gruppen' . self::hilfe('Untergruppen der Artikel beim Melden, z. B. Medikamente, Medizinbedarf, Büro. Die Gruppe wählen Sie am Artikel.') . '</h2>';
        foreach ($gruppen as $g) {
            $zahl = count(array_filter($artikel, fn($a) => (int)$a['gruppe'] === (int)$g['id']));
            $o .= '<div class="tk-reihe">' . self::form('gruppe-speichern', ['id' => (int)$g['id']], 'inline', $hier . '#gruppen') . '<input type="text" name="name" value="' . tk_h($g['name']) . '" maxlength="40" required aria-label="Name der Gruppe">'
                . '<button class="secondary small">Umbenennen</button></form><small class="muted">' . ($zahl === 1 ? '1 Artikel' : $zahl . ' Artikel') . '</small>'
                . self::form('gruppe-loeschen', ['id' => (int)$g['id']], 'inline', $hier . '#gruppen') . self::muell('Gruppe „' . $g['name'] . '“ löschen; die Artikel bleiben', 'Gruppe löschen?') . '</form></div>';
        }
        $o .= '<div class="tk-reihe">' . self::form('gruppe-speichern', ['id' => 0], 'inline', $hier . '#gruppen') . '<input type="text" name="name" maxlength="40" required placeholder="Neue Gruppe, z. B. Labor" aria-label="Neue Gruppe">'
            . '<button class="secondary small">Gruppe hinzufügen</button></form></div></section>';
        $o .= '<section class="card' . ($lieferanten ? ' tk-mitplus' : '') . '" id="artikel"><div class="tk-kartenkopf"><h2>Artikel</h2>' . ($artikel ? self::etikettKnoepfe([], 'Alle QR-Etiketten') : '') . '</div>';
        if ($lieferanten) {
            $o .= self::plusFeld('Artikel anlegen', self::artikelFormular(null, $lieferanten, $gruppen, (int)($get['lieferant'] ?? 0)), !$artikel, 'artikel-neu');
            $gruppe = null;
            // Das Formular jedes Artikels liegt als <template> in der Seite; tasks.js setzt es beim Aufklappen ein. Hunderte fertige Formulare hielten den
            // Browser beim Öffnen sekundenlang auf. Nur der zuletzt bearbeitete Artikel (?a=) steht gleich da: core.js trägt dort Eingaben und Meldung wieder ein.
            $gleich = (int)($get['a'] ?? 0);
            if (count($artikel) >= 8) $o .= '<p class="tk-alistsuche"><input type="search" placeholder="Artikel suchen" aria-label="Artikel suchen" maxlength="60" autocomplete="off" data-alist-suche></p>';
            foreach ($artikel as $a) {
                if ($gruppe !== (int)$a['lieferant']) { $o .= $gruppe === null ? '' : '</div>'; $gruppe = (int)$a['lieferant']; $o .= '<div data-alist-gruppe><div class="tk-kartenkopf tk-lgruppe"><h3>' . tk_h($a['lieferant_name']) . '</h3>' . self::etikettKnoepfe(['lieferant' => $gruppe]) . '</div>'; }
                $o .= '<details class="tk-innen" id="artikel-' . (int)$a['id'] . '" data-suche="' . tk_h(self::suchtext($a)) . '"' . ($gleich === (int)$a['id'] ? ' open' : '') . '><summary>' . tk_h($a['name']) . ' <small class="muted">' . tk_h(implode(' · ', array_filter([(string)$a['gruppe_name'], (int)$a['ssb'] === 1 ? 'SSB' : '', $a['artnr'] !== '' ? 'Art.-Nr. ' . $a['artnr'] : '',
                    'Standard: ' . implode(' / ', array_map(fn($m) => Bestellung::mengeText($m, $a), $a['mengen_liste']))]))) . '</small></summary>'
                    . ($gleich === (int)$a['id'] ? '' : '<template data-tk-inhalt>')
                    . self::artikelFormular($a, $lieferanten, $gruppen) . '<p class="actions">' . self::etikettKnoepfe(['artikel' => (int)$a['id']], 'QR-Etikett') . self::form('artikel-loeschen', ['id' => (int)$a['id']], 'inline', self::u('/bestellung', ['ansicht' => 'artikel', 'a' => (int)$a['id']]) . '#artikel') . self::muell('Artikel „' . $a['name'] . '“ löschen', 'Artikel löschen?') . '</form></p>'
                    . ($gleich === (int)$a['id'] ? '' : '</template>') . '</details>';
            }
            if ($gruppe !== null) $o .= '</div><p class="muted" data-alist-nichts hidden>Kein Artikel passt zur Suche.</p>';
        } else $o .= '<p class="muted">Artikel lassen sich anlegen, sobald es einen Lieferanten gibt.</p>';
        return $o . '</section>';
    }

    /** Ein Artikel für sich (Ziel des QR-Etiketts, auch am Handy): Stand, Schutz gegen Doppelbestellung, ein Tipp meldet die Standardmenge. */
    private static function artikelKarte(array $a): string {
        $id = (int)$a['id'];
        $hier = self::u('/bestellung', ['artikel' => $id]);
        $std = Bestellung::mengeText($a['mengen_liste'][0] ?? 1, $a);
        $o = '<section class="card tk-scan"><small class="muted">' . tk_h($a['lieferant_name']) . '</small><h2>' . tk_h($a['name']) . '</h2>' . ($a['artnr'] !== '' ? '<p class="muted">Art.-Nr. ' . tk_h($a['artnr']) . '</p>' : '');
        if ($a['offen_id'] !== null) {
            $o .= '<p class="tk-scanstand ok">' . self::ico('haken') . '<span><strong>Steht auf der Bestellliste: ' . tk_h(Bestellung::mengeText((int)$a['offen_menge'], $a)) . '</strong><small>gemeldet von ' . tk_h((string)$a['offen_name']) . ', ' . self::wann((int)$a['offen_zeit']) . '. Nicht noch einmal melden.</small></span></p>'
                . '<div class="tk-reihe">' . self::form('melden', ['artikel' => $id, 'art' => 'plus'], 'inline', $hier) . '<button class="secondary mit-icon" type="submit">' . self::ico('plus') . 'Mehr bestellen (+ ' . tk_h($std) . ')</button></form></div>';
        } else {
            $b = Bestellung::zuletztBestellt($id);
            if ($b) $o .= '<p class="tk-scanstand warn"><span><strong>Am ' . date('d.m.Y', (int)$b['bestellt']) . ' bestellt (' . tk_h(Bestellung::mengeText((int)$b['menge'], $a)) . ')</strong><small>von ' . tk_h((string)$b['bestellt_name']) . ' – vermutlich noch unterwegs.</small></span></p>';
            $o .= self::form('melden', ['artikel' => $id, 'art' => 'melden', 'trotzdem' => $b ? '1' : ''], 'tk-scanform', $hier) . '<button class="primary mit-icon tk-gross" type="submit">' . self::ico('wagen') . tk_h($b ? 'Trotzdem melden: ' . $std : $std . ' auf die Liste') . '</button></form>';
        }
        $o .= '<details class="tk-menge"><summary>Andere Menge</summary>' . self::form('melden', ['artikel' => $id, 'art' => 'setzen'], 'tk-mengeform', $hier) . '<span class="tk-mengechips">';
        foreach ($a['mengen_liste'] as $m) $o .= '<button class="chip" type="submit" name="menge" value="' . $m . '">' . tk_h(Bestellung::mengeText($m, $a)) . '</button>';
        $o .= '</span><span class="tk-reihe"><input type="number" name="menge" min="0" max="' . Bestellung::MAX_MENGE . '" aria-label="Menge" placeholder="Menge"><button class="secondary small" type="submit">Setzen</button></span></form></details>';
        return $o . '<p class="tk-klein"><a href="' . tk_h(self::u('/bestellung')) . '">← Alle Artikel</a>' . (self::$r['bestellen'] ? ' · <a href="' . tk_h(self::u('/bestellung', ['ansicht' => 'artikel', 'a' => $id])) . '#artikel-' . $id . '">Artikel ändern</a>' : '') . ' · <a href="' . tk_h(self::u('/bestellung', ['ansicht' => 'liste'])) . '">Zur Bestellliste</a></p></section>';
    }

    /** Knöpfe „QR-Etiketten“ für A4-Bogen und Etikettendrucker (Rolle); $q wählt Lieferant oder Artikel. */
    private static function etikettKnoepfe(array $q, string $text = 'QR-Etiketten'): string {
        $u = static fn(string $f) => tk_basis() . '/bestellung/etiketten?' . http_build_query($q + ['format' => $f]);
        // Mit zugeordnetem Etikettendrucker druckt der Server direkt (Größe aus Einrichtung → Drucker); sonst Browserdruck in derselben Größe.
        $direkt = self::$etikettDrucker ? self::form('etiketten-drucken', $q, 'inline', isset($q['artikel']) ? self::u('/bestellung', ['ansicht' => 'artikel', 'a' => (int)$q['artikel']]) : '') . '<button class="secondary small mit-icon" title="Direkt auf dem Etikettendrucker' . tk_h(self::$etikettName) . ' (' . tk_h(self::etikettText()) . ')">'
            . self::ico('qr') . 'Etikettendrucker</button></form>'
            : '<a class="button secondary small mit-icon" href="' . tk_h($u('rolle')) . '" target="_blank" rel="noopener" title="Ein Etikett je Seite, Druckfenster des Browsers (' . tk_h(self::etikettText()) . ')">' . self::ico('qr') . 'Einzeln drucken (Browser)</a>';
        return '<span class="tk-reihe"><a class="button secondary small mit-icon" href="' . tk_h($u('bogen')) . '" target="_blank" rel="noopener">' . self::ico('qr') . tk_h($text) . ' (A4-Bogen)</a>'
            . '<a class="button secondary small mit-icon" href="' . tk_h($u('gross')) . '" target="_blank" rel="noopener" title="Großer Artikelname, Etikettenbogen A4 mit 12 Etiketten 105 × 48 mm">' . self::ico('qr') . 'Große Schrift (A4, 105 × 48 mm)</a>'
            . self::hilfe(self::GROSS_HILFE) . $direkt . '</span>';
    }

    /** Großes Format: Standard-Etikettenbogen A4 mit 2 × 6 Etiketten zu 105 × 48 mm ohne Seitenrand (oben und unten je 4,5 mm). */
    public const GROSS_HILFE = 'Passt auf Etikettenbögen A4 mit 12 Etiketten zu 105 × 48 mm (2 Spalten, 6 Reihen, ohne Rand links und rechts), '
        . 'z. B. Avery Zweckform 3424 oder gleich große Bögen anderer Hersteller. Im Druckfenster Skalierung „100 %“ bzw. „Tatsächliche Größe“ und Ränder „Keine“ wählen; '
        . 'zuerst einen Probedruck auf Normalpapier gegen den Bogen halten.';

    public static function etikettText(): string { return self::$etikett['breite'] . ' × ' . self::$etikett['hoehe'] . ' mm'; }

    /** Inhalt eines Bestell-Etiketts für den Etikettendrucker (gleich wie im Browser). */
    public static function bestellEtikettDaten(array $a, string $adresse): array {
        return ['titel' => (string)$a['name'], 'qr' => $adresse . '?artikel=' . (int)$a['id'],
            'zeilen' => [(string)$a['lieferant_name'] . ($a['artnr'] !== '' ? ' · ' . $a['artnr'] : ''), 'Scannen = ' . Bestellung::mengeText($a['mengen_liste'][0] ?? 1, $a) . ' bestellen']];
    }

    /** Inhalt des Geräte-Etiketts für den Etikettendrucker. */
    public static function geraetEtikettDaten(array $g, string $adresse): array {
        return ['titel' => (string)$g['name'], 'qr' => $adresse, 'zeilen' => array_values(array_filter([(string)$g['standort'], $g['seriennr'] !== '' ? 'SN ' . $g['seriennr'] : '',
            $g['naechste'] !== '' ? 'Wartung ' . date('m/Y', (int)strtotime((string)$g['naechste'])) : '']))];
    }

    /** CSS für den Browserdruck: ein Etikett je Seite in der eingestellten Größe. */
    public static function etikettCss(array $e): string {
        $b = (int)$e['breite']; $h = (int)$e['hoehe'];
        $qr = max(10, min($h - 4, intdiv($b, 2)));
        return "/* Etikettengröße aus Einrichtung → Drucker */\n@page { size: {$b}mm {$h}mm; margin: 0; }\n@media print {\n"
            . "  body.tk-druck.rolle { margin: 0; padding: 0; max-width: none; }\n  .rolle .tk-etiketten { display: block; }\n"
            . "  .rolle .tk-etiketten .tk-etikett { width: {$b}mm; height: {$h}mm; border: 0; border-radius: 0; padding: 1.5mm 2mm; gap: 2mm; page-break-after: always; display: flex; overflow: hidden; box-sizing: border-box; }\n"
            . "  .rolle .tk-etiketten .tk-etikett:last-child { page-break-after: auto; }\n  .rolle .tk-etiketten .tk-etikett .tk-qr { width: {$qr}mm; height: {$qr}mm; flex: none; }\n"
            . '  .rolle .tk-etikett strong { font-size: ' . ($h < 30 ? 9 : 11) . "pt; line-height: 1.15; }\n  .rolle .tk-etikett small { font-size: " . ($h < 30 ? 6.5 : 8) . "pt; }\n}\n";
    }

    /**
     * QR-Etiketten zum Aufkleben an Regal oder Schublade (eigene Seite ohne Rahmen). Der Code öffnet nach der Anmeldung die Seite des Artikels.
     * $format: „bogen“ = A4 zum Ausschneiden, „gross“ = A4-Etikettenbogen 105 × 48 mm mit großem Namen, „rolle“ = ein Etikett je Seite (62 × 29 mm) für einen Etikettendrucker. @param list<array> $artikel
     */
    public static function bestellEtiketten(array $artikel, string $adresse, string $format): string {
        $base = tk_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $rolle = $format === 'rolle';
        $gross = $format === 'gross';
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Etiketten Bestellung</title>'
            . '<link rel="stylesheet" href="' . tk_h($base) . '/assets/druck.css' . $v('druck.css') . '">' . ($rolle ? '<link rel="stylesheet" href="' . tk_h($base) . '/etikett.css?g=' . tk_h(self::$etikett['name']) . '">' : '')
            . ($gross ? '<link rel="stylesheet" href="' . tk_h($base) . '/assets/etikett-gross.css' . $v('etikett-gross.css') . '">' : '')
            . '<script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script></head><body class="tk-druck tk-etikettseite' . ($rolle ? ' rolle' : '') . ($gross ? ' gross' : '') . '">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> ' . ($rolle ? 'Ein Etikett je Seite (' . self::etikettText() . ', eingestellt unter Einrichtung → Drucker). Im Druckfenster den Etikettendrucker wählen, Ränder „Keine“.'
                : ($gross ? self::GROSS_HILFE : 'Ausschneiden und an Regal oder Schublade kleben.')) . ' Scannen mit dem Handy öffnet nach der Anmeldung den Artikel; ein Tipp setzt die Standardmenge auf die Bestellliste.</p>'
            . ($rolle && !self::$etikettDrucker && tk_modul()->menue()['admin'] ? '<p class="nicht-drucken">Ohne Druckfenster geht es mit einem zugeordneten Etikettendrucker. ' . tk_modul()->ziel('drucker-etikett') . '</p>' : '');
        if (!$artikel) $o .= '<p>Keine Artikel ausgewählt.</p>';
        $o .= '<div class="tk-etiketten">';
        foreach ($artikel as $a) {
            $o .= '<div class="tk-etikett">' . Qr::svg($adresse . '?artikel=' . (int)$a['id'], 'class="tk-qr" role="img" aria-label="QR-Code zum Artikel"') . '<div><strong>' . tk_h($a['name']) . '</strong>'
                . '<small>' . tk_h($a['lieferant_name']) . ($a['artnr'] !== '' ? ' · ' . tk_h($a['artnr']) : '') . '</small><small>Scannen = ' . tk_h(Bestellung::mengeText($a['mengen_liste'][0] ?? 1, $a)) . ' bestellen</small></div></div>';
        }
        return $o . '</div></body></html>';
    }

    /** Bestellliste zum Drucken oder als PDF (eigene Seite ohne Rahmen), ein Blatt je Lieferant; $lieferant = 0: alle. */
    public static function bestellDruck(int $lieferant, string $praxis): string {
        $base = tk_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bestellung</title>'
            . '<link rel="stylesheet" href="' . tk_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script></head><body class="tk-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button> Danach in Praxisherz „Als bestellt abhaken“.</p>';
        $offen = Bestellung::offen();
        if ($lieferant > 0) $offen = array_intersect_key($offen, [$lieferant => true]);
        if (!$offen) $o .= '<p>Für diesen Lieferanten ist nichts zu bestellen.</p>';
        foreach ($offen as $lid => $zeilen) {
            $l = Bestellung::lieferant($lid);
            if (!$l) continue;
            $o .= '<section><p class="kopf"><span>' . tk_h($praxis) . '</span><span>' . date('d.m.Y') . '</span></p><h1>Bestellung bei ' . tk_h($l['name']) . '</h1>'
                . '<p class="anschrift">' . tk_h(implode(' · ', array_filter([$l['kundennr'] !== '' ? 'Kundennummer ' . $l['kundennr'] : '', (string)$l['email'], $l['telefon'] !== '' ? 'Tel. ' . $l['telefon'] : ''], fn($t) => $t !== ''))) . '</p>'
                . '<table><tr><th class="menge">Menge</th><th>Artikel</th><th class="nr">Art.-Nr.</th></tr>';
            foreach ($zeilen as $a) $o .= '<tr><td class="menge">' . tk_h(Bestellung::mengeText((int)$a['offen_menge'], $a)) . '</td><td>' . tk_h($a['name']) . ((int)$a['ssb'] === 1 ? ' <small>(SSB)</small>' : '') . '</td><td class="nr">' . tk_h($a['artnr']) . '</td></tr>';
            $o .= '</table><p class="fuss">' . (count($zeilen) === 1 ? '1 Position' : count($zeilen) . ' Positionen') . '. Erstellt am ' . date('d.m.Y') . ' mit Praxisherz (Aufgaben → Bestellung).</p></section>';
        }
        return $o . '</body></html>';
    }

    // ---- Vorrat mit Ablaufdatum: Notfallkoffer, Medikamentenvorrat und eigene Lagerorte (Entwurf A, Wahl des Nutzers 02.12.2026) ----

    /** Knopf „Nachbestellen“ bzw. der Stand, wenn schon nachbestellt ist. Nachbestellen dürfen alle mit Zugang (wie das Melden). */
    private static function vorratKnopf(array $p, string $hier): string {
        if ($p['stufe'] === 'ok') return '';
        if ($p['artikel_offen']) return self::tag('auf der Bestellliste');
        if ((int)$p['nachbestellt'] > 0) return '<span class="tag" title="' . tk_h('von ' . $p['nachbestellt_name']) . '">nachbestellt am ' . date('d.m.', (int)$p['nachbestellt']) . '</span>';
        $titel = (int)$p['artikel'] > 0 ? '„' . $p['artikel_name'] . '“ auf die Bestellliste setzen' : 'Als nachbestellt merken (kein Bestellartikel verknüpft)';
        return self::form('vorrat-nachbestellen', ['id' => (int)$p['id']], 'inline', $hier) . '<button class="secondary small mit-icon" type="submit" title="' . tk_h($titel) . '">' . self::ico('wagen') . 'Nachbestellen</button></form>';
    }

    private static function monateText(int $m): string { return $m === 1 ? '1 Monat' : $m . ' Monate'; }

    /** $vor: Vorbelegung für einen neuen Artikel aus einem gescannten Code (Ablaufdatum, Charge, Kennung und das dazu Gemerkte). */
    private static function vorratFormular(?array $p, array $orte, int $ort, array $vor = []): string {
        $neu = $p === null;
        $p ??= $vor ?: null;
        $w = static fn(string $k): string => (string)($p[$k] ?? '');
        $id = $neu ? 0 : (int)($p['id'] ?? 0);
        $sel = (int)($p['ort'] ?? $ort);
        $o = self::form('vorrat-speichern', ['id' => $id] + ($vor ? ['gescannt' => '1'] : []), 'tk-form', self::u('/vorrat', ['ort' => $sel])) . '<div class="tk-felder">'
            . self::artikelWahl((int)($p['artikel'] ?? 0)) . self::feld('Artikel', 'name', $w('name'), 'text', ' maxlength="100" required') . '<label>Lagerort<select name="ort" required data-suchwahl>';
        foreach ($orte as $x) $o .= '<option value="' . (int)$x['id'] . '"' . ((int)$x['id'] === $sel ? ' selected' : '') . '>' . tk_h($x['name']) . '</option>';
        $o .= '</select></label>' . self::feld('Fach oder Platz (z. B. Fach Medikamente)', 'fach', $w('fach'), 'text', ' maxlength="60"') . '<label>Art<select name="art">';
        foreach (Vorrat::ARTEN as $k => $text) $o .= '<option value="' . $k . '"' . ($k === $w('art') ? ' selected' : '') . '>' . tk_h($k === '' ? '– ohne Angabe –' : $text) . '</option>';
        $o .= '</select></label>' . self::feld('Menge (z. B. 5 Ampullen)', 'menge', $w('menge'), 'text', ' maxlength="30"')
            . self::feld('Ablaufdatum (leer = kein Ablauf)', 'ablauf', $w('ablauf'), 'date')
            . self::feld('Charge', 'charge', $w('charge'), 'text', ' maxlength="40"')
            . self::feld('Vorlauf in Monaten (leer = Standard, ' . self::monateText(Vorrat::vorlauf()) . ')', 'vorlauf', (int)($p['vorlauf'] ?? 0) > 0 ? (string)(int)$p['vorlauf'] : '', 'number', ' min="1" max="' . Vorrat::MAX_VORLAUF . '"');
        return $o . self::feld('Notiz', 'notiz', $w('notiz'), 'text', ' maxlength="300"')
            . self::feld('Code der Packung (freiwillig, mit dem Scanner einlesen)', 'code', $w('code'), 'text', ' maxlength="' . Scan::MAX . '" autocomplete="off" data-scanfeld') . '</div>'
            . '<label class="check"><input type="checkbox" name="ssb" value="1"' . ((int)($p['ssb'] ?? 0) === 1 ? ' checked' : '') . '> SSB – wird als Sprechstundenbedarf bezogen</label>'
            . '<p class="actions"><button class="primary">' . (!$neu ? 'Speichern' : 'Artikel hinzufügen') . '</button> <a class="button secondary" href="' . tk_h(self::u('/vorrat', ['ort' => $sel])) . '">Abbrechen</a></p></form>';
    }

    /** @param list<array> $artikel */
    private static function artikelOptionen(array $artikel): string {
        $o = '<select data-suchwahl aria-label="Artikel zu diesem Strichcode"><option value="0">Artikel wählen …</option>';
        foreach ($artikel as $a) $o .= '<option value="' . (int)$a['id'] . '" data-suche="' . tk_h(self::suchtext($a)) . '">' . tk_h($a['name'] . ' (' . $a['lieferant_name'] . ')') . '</option>';
        return $o . '</select>';
    }

    /** Auswahl des Bestellartikels; die Optionen tragen Name und SSB, die tasks.js in leere Felder übernimmt. */
    private static function artikelWahl(int $gewaehlt): string {
        $o = '<label class="tk-voll">Aus Bestellartikel übernehmen (Name, SSB; „Nachbestellen“ setzt ihn auf die Bestellliste)<select name="artikel" data-suchwahl data-artikel-wahl><option value="0">– keiner (nur merken) –</option>';
        foreach (Bestellung::artikel() as $a) $o .= '<option value="' . (int)$a['id'] . '" data-suche="' . tk_h(self::suchtext($a)) . '" data-name="' . tk_h($a['name']) . '" data-ssb="' . (int)$a['ssb'] . '"'
            . ((int)$a['id'] === $gewaehlt ? ' selected' : '') . '>' . tk_h($a['name'] . ' (' . $a['lieferant_name'] . ')') . '</option>';
        return $o . '</select></label>';
    }

    /**
     * „Artikel hinzufügen“ (Entwurf C): links die Bestellartikel als Kacheln nach Gruppen (Klick oder Scan des QR-Etiketts wählt),
     * rechts das kurze Formular mit „Packung scannen“ (Ablaufdatum und Charge kommen aus dem Code). $ba: -1 = noch keiner gewählt, 0 = ohne Bestellartikel.
     */
    private static function vorratNeu(array $orte, int $oid, array $liste, int $ba): string {
        $artikel = Bestellung::artikel();
        if (!$artikel) return '<section class="card" id="formular"><h2>Artikel hinzufügen</h2>' . self::vorratFormular(null, $orte, $oid) . '</section>';
        $ortName = '';
        foreach ($orte as $x) if ((int)$x['id'] === $oid) $ortName = (string)$x['name'];
        $hierZahl = [];
        foreach ($liste as $p) if ((int)$p['artikel'] > 0) $hierZahl[(int)$p['artikel']] = ($hierZahl[(int)$p['artikel']] ?? 0) + 1;
        $gew = $ba > 0 ? Bestellung::einArtikel($ba) : null;
        $u = static fn(array $q): string => self::u('/vorrat', ['ort' => $oid, 'neu' => '1'] + $q);

        $l = '<section class="card tk-vneu-wahl"><h2>Aus der Bestellung übernehmen</h2>'
            . '<form method="get" action="' . tk_h(self::u('/vorrat')) . '" class="tk-vneu-suche" role="search"><input type="hidden" name="ort" value="' . $oid . '"><input type="hidden" name="neu" value="1">'
            . '<input type="search" name="scan" maxlength="' . Scan::MAX . '" placeholder="Artikel suchen oder Etikett scannen" aria-label="Bestellartikel suchen oder QR-Etikett scannen" autocomplete="off" data-scanfeld="senden" data-vneu-suche' . ($gew ? '' : ' autofocus') . '></form>';
        foreach (Bestellung::nachGruppen($artikel) as $g) {
            $l .= '<section class="tk-kgruppe" data-vneu-gruppe><h3>' . tk_h($g['name']) . '</h3><ul class="tk-kacheln tk-vneu-kacheln">';
            foreach ($g['artikel'] as $a) {
                $id = (int)$a['id'];
                $n = $hierZahl[$id] ?? 0;
                $l .= '<li class="tk-kachel' . ($id === $ba ? ' gew' : '') . '" data-suche="' . tk_h(self::suchtext($a)) . '"><a class="tk-kachel-name" href="' . tk_h($u(['ba' => $id])) . '#formular"' . ($id === $ba ? ' aria-current="true"' : '') . '>'
                    . tk_h($a['name']) . ((int)$a['ssb'] === 1 ? ' ' . self::ssb() : '') . '<small>' . tk_h($a['lieferant_name']) . ' · ' . ($n > 0 ? 'hier: ' . $n . '×' : 'noch nicht hier') . '</small></a></li>';
            }
            $l .= '</ul></section>';
        }
        $l .= '<p class="muted leerstand" data-vneu-nichts hidden>Kein Bestellartikel passt. Mit „Enter“ wird der Text als Code gelesen.</p>'
            . '<p><a class="mit-icon' . ($ba === 0 ? ' gew' : '') . '" href="' . tk_h($u(['ba' => '0'])) . '#formular">' . self::ico('plus') . 'Artikel ohne Bestellartikel anlegen</a></p></section>';

        if ($gew) {
            $r = '<section class="card tk-vneu-form" id="formular"><h2>' . tk_h($gew['name']) . ((int)$gew['ssb'] === 1 ? ' ' . self::ssb() : '') . '</h2>' . self::vorratAusArtikel($gew, $orte, $oid, $ortName) . '</section>';
        } elseif ($ba === 0) {
            $r = '<section class="card tk-vneu-form" id="formular"><h2>Artikel ohne Bestellartikel</h2>' . self::vorratFormular(null, $orte, $oid) . '</section>';
        } else {
            $r = '<section class="card tk-vneu-form" id="formular"><h2>Artikel hinzufügen</h2><p class="muted leerstand">Links einen Bestellartikel wählen oder sein QR-Etikett scannen. '
                . 'Danach die Packung scannen: Ablaufdatum und Charge werden übernommen.</p><p><a class="button secondary" href="' . tk_h(self::u('/vorrat', ['ort' => $oid])) . '">Abbrechen</a></p></section>';
        }
        return '<div class="tk-vneu">' . $l . $r . '</div>';
    }

    /** Kurzes Formular für einen neuen Vorratseintrag zu einem Bestellartikel; Name, SSB und Packungscode kommen vom Artikel. */
    private static function vorratAusArtikel(array $a, array $orte, int $oid, string $ortName): string {
        $o = self::form('vorrat-speichern', ['id' => 0, 'artikel' => (int)$a['id'], 'ba' => (int)$a['id']], 'tk-form', self::u('/vorrat', ['ort' => $oid]))
            . '<label class="tk-vneu-scan">' . self::ico('qr') . '<span>Packung scannen</span><input type="text" name="code" value="" maxlength="' . Scan::MAX . '" placeholder="Code auf der Packung scannen …" autocomplete="off" data-scanfeld'
            . ' data-scan-lesen="' . tk_h(tk_basis() . '/vorrat/lesen') . '" data-artikel="' . (int)$a['id'] . '" autofocus></label>'
            . '<p class="tk-vneu-stand" role="status" aria-live="polite" data-scan-stand hidden></p><div class="tk-felder">'
            . self::feld('Ablaufdatum (leer = kein Ablauf)', 'ablauf', '', 'date')
            . self::feld('Charge', 'charge', '', 'text', ' maxlength="40"')
            . self::feld('Menge (z. B. 5 Ampullen)', 'menge', '', 'text', ' maxlength="30"')
            . self::feld('Fach oder Platz (z. B. Fach Medikamente)', 'fach', '', 'text', ' maxlength="60"') . '</div>'
            . '<details class="tk-vneu-mehr"><summary>Weitere Angaben (Name, Lagerort, Art, Vorlauf, Notiz)</summary><div class="tk-felder">'
            . self::feld('Artikel', 'name', (string)$a['name'], 'text', ' maxlength="100" required') . '<label>Lagerort<select name="ort" required>';
        foreach ($orte as $x) $o .= '<option value="' . (int)$x['id'] . '"' . ((int)$x['id'] === $oid ? ' selected' : '') . '>' . tk_h($x['name']) . '</option>';
        $o .= '</select></label><label>Art<select name="art">';
        foreach (Vorrat::ARTEN as $k => $text) $o .= '<option value="' . $k . '">' . tk_h($k === '' ? '– ohne Angabe –' : $text) . '</option>';
        return $o . '</select></label>'
            . self::feld('Vorlauf in Monaten (leer = Standard, ' . self::monateText(Vorrat::vorlauf()) . ')', 'vorlauf', '', 'number', ' min="1" max="' . Vorrat::MAX_VORLAUF . '"')
            . self::feld('Notiz', 'notiz', '', 'text', ' maxlength="300"') . '</div>'
            . '<label class="check"><input type="checkbox" name="ssb" value="1"' . ((int)$a['ssb'] === 1 ? ' checked' : '') . '> SSB – wird als Sprechstundenbedarf bezogen</label></details>'
            . '<p class="actions"><button class="primary mit-icon">' . self::ico('plus') . tk_h('In den Lagerort „' . $ortName . '“') . '</button> <a class="button secondary" href="' . tk_h(self::u('/vorrat', ['ort' => $oid])) . '">Abbrechen</a></p>'
            . '<p class="muted tk-klein">Ohne Scanner: Ablaufdatum und Charge von Hand eintragen. Hat der Bestellartikel noch keinen Packungscode, merkt Praxisherz sich den gescannten.</p></form>';
    }

    private static function vorratEinstellungen(array $orte): string {
        $hier = self::u('/vorrat', ['ansicht' => 'einstellungen']);
        $o = '<section class="card" id="vorlauf"><h2>Nachbestellen</h2>' . self::form('vorrat-einstellungen', [], 'tk-form', $hier)
            . '<div class="tk-felder">' . self::feld('Vorlauf in Monaten: so lange vor dem Ablauf erscheint die Aufgabe „Nachbestellen“', 'vorlauf', (string)Vorrat::vorlauf(), 'number', ' min="1" max="' . Vorrat::MAX_VORLAUF . '" required') . '</div>'
            . '<label class="check"><input type="checkbox" name="auto" value="1"' . (Vorrat::automatisch() ? ' checked' : '') . '> Artikel mit Bestellartikel im Vorlauf von selbst auf die Bestellliste setzen</label>'
            . '<p class="muted tk-klein">Ohne den Haken erscheint die Aufgabe mit dem Knopf „Nachbestellen“. Der Vorlauf lässt sich je Artikel ändern (z. B. länger bei langer Lieferzeit).</p>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form></section>';
        $o .= '<section class="card" id="orte"><h2>Lagerorte</h2><p class="muted">Jeder Lagerort ist ein Reiter, z. B. Notfallkoffer, Medikamentenvorrat, Kühlschrank.</p>';
        foreach ($orte as $x) {
            $zahl = count(Vorrat::liste((int)$x['id']));
            $o .= '<div class="tk-reihe">' . self::form('ort-speichern', ['id' => (int)$x['id']], 'inline', $hier . '#orte') . '<input type="text" name="name" value="' . tk_h($x['name']) . '" maxlength="40" required aria-label="Name des Lagerorts">'
                . '<button class="secondary small">Umbenennen</button></form><small class="muted">' . ($zahl === 1 ? '1 Artikel' : $zahl . ' Artikel') . '</small>'
                . ($zahl === 0 ? self::form('ort-loeschen', ['id' => (int)$x['id']], 'inline', $hier . '#orte') . self::muell('Lagerort „' . $x['name'] . '“ löschen', 'Lagerort löschen?') . '</form>' : '') . '</div>';
        }
        return $o . '<div class="tk-reihe">' . self::form('ort-speichern', ['id' => 0], 'inline', $hier . '#orte') . '<input type="text" name="name" maxlength="40" required placeholder="Neuer Lagerort, z. B. Kühlschrank" aria-label="Neuer Lagerort">'
            . '<button class="secondary small">Lagerort hinzufügen</button></form></div></section>';
    }

    /** @param array<string,mixed> $get */
    public static function vorrat(string $meldung, array $get, array $gruppen): string {
        $darf = self::$r['vorrat'];
        $orte = Vorrat::orte();
        $einst = ($get['ansicht'] ?? '') === 'einstellungen' && $darf;
        $oid = (int)($get['ort'] ?? 0);
        if (!Vorrat::ort($oid)) $oid = (int)($orte[0]['id'] ?? 0);
        $o = '<div class="tk">' . self::kopfzeile('/vorrat', self::zaehler($gruppen)) . $meldung . '<nav class="vg-reiter tk-bestellreiter" aria-label="Vorrat">';
        foreach ($orte as $x) {
            $an = !$einst && (int)$x['id'] === $oid;
            $n = Vorrat::zaehlung((int)$x['id'])['offen'];
            $o .= '<a class="vg-tab' . ($an ? ' on' : '') . '" href="' . tk_h(self::u('/vorrat', ['ort' => (int)$x['id']])) . '"' . ($an ? ' aria-current="page"' : '') . '>' . tk_h($x['name']) . ($n > 0 ? ' <span class="n">' . $n . '</span>' : '') . '</a>';
        }
        if ($darf) $o .= '<a class="vg-tab' . ($einst ? ' on' : '') . '" href="' . tk_h(self::u('/vorrat', ['ansicht' => 'einstellungen'])) . '"' . ($einst ? ' aria-current="page"' : '') . '>Einstellungen</a>';
        $o .= '</nav>';
        if ($einst) return $o . self::vorratEinstellungen($orte) . '</div>';
        $ort = Vorrat::ort($oid);
        if (!$ort) return $o . '<section class="card">' . \PraxisherzModul::leer('vorrat', 'Noch kein Lagerort angelegt.' . ($darf ? '' : ' Bitte die Person fragen, die den Vorrat pflegt.'),
            $darf ? '<a class="button primary mit-icon" href="' . tk_h(self::u('/vorrat', ['ansicht' => 'einstellungen'])) . '#orte">' . self::ico('plus') . 'Lagerort hinzufügen</a>' : '') . '</section></div>';
        $hier = self::u('/vorrat', ['ort' => $oid]);
        $liste = Vorrat::liste($oid);
        $z = Vorrat::zaehlung($oid);
        $o .= '<div class="tk-vkacheln"><div class="tk-vk' . ($z['abgelaufen'] > 0 ? ' rot' : '') . '"><strong>' . $z['abgelaufen'] . '</strong><span>abgelaufen</span></div>'
            . '<div class="tk-vk' . ($z['bald'] > 0 ? ' gelb' : '') . '"><strong>' . $z['bald'] . '</strong><span>' . ($z['bald'] === 1 ? 'läuft' : 'laufen') . ' bald ab (Vorlauf ' . self::monateText(Vorrat::vorlauf()) . ')</span></div>'
            . '<div class="tk-vk"><strong>' . $z['ok'] . '</strong><span>in Ordnung</span></div>'
            . '<div class="tk-vk"><strong>' . ($z['naechster'] !== '' ? self::d($z['naechster']) : '–') . '</strong><span>nächster Ablauf</span></div></div>';

        // Scannen (Recht „vorrat“): Der Code der Packung liefert Ablaufdatum und Charge. Kennt Praxisherz die Packung schon an einem Lagerort,
        // öffnet sich „Ersetzt“ mit dem neuen Ablaufdatum, sonst „Artikel hinzufügen“ – vorbelegt mit dem, was zu diesem Code gemerkt ist.
        $roh = $darf && is_string($get['scan'] ?? null) && trim($get['scan']) !== '' ? $get['scan'] : '';
        $scan = $roh !== '' ? Scan::lesen($roh) : null;
        $vor = [];
        $ersScan = null;
        // Gewählter Bestellartikel für „Artikel hinzufügen“ (Kachel links): ba = Kennung, 0 = ohne Bestellartikel, -1 = noch keiner gewählt
        $ba = $darf && isset($get['ba']) && is_string($get['ba']) && preg_match('/^[0-9]{1,9}$/D', $get['ba']) ? (int)$get['ba'] : -1;
        if ($roh !== '' && $scan && $scan['artikel'] > 0) {
            // QR-Etikett eines Bestellartikels: diesen Artikel für einen neuen Vorratseintrag wählen
            if (Bestellung::einArtikel($scan['artikel'])) $ba = $scan['artikel'];
            else $o .= '<p class="error" role="alert">Den Bestellartikel zu diesem Etikett gibt es nicht mehr.</p>';
            $scan = null;
        } elseif ($roh !== '' && !$scan) {
            $o .= '<p class="error" role="alert">Der Code war nicht lesbar. Bitte noch einmal scannen oder den Artikel von Hand eintragen.</p>';
        }
        if ($scan) {
            $ersScan = ($get['neu'] ?? '') === '1' ? null : Vorrat::zumCode($scan['schluessel'], $oid);
            if (!$ersScan) $vor = ['code' => $scan['schluessel'], 'ablauf' => $scan['ablauf'], 'charge' => mb_substr($scan['charge'], 0, 40), 'ort' => $oid] + Vorrat::gemerkt($scan['schluessel']);
            $o .= '<p class="notice" role="status">Gescannt: ' . tk_h($scan['text']) . ($scan['ablauf'] === '' ? ' – dieser Code enthält kein Ablaufdatum' : '')
                . ($scan['unsicher'] ? '. Der Scanner hat kein Trennzeichen mitgeschickt – bitte Charge und Ablaufdatum mit der Packung vergleichen' : '') . '.</p>';
        }
        $scanFokus = $darf && ($get['gescannt'] ?? '') === '1';
        if ($darf) {
            $o .= '<form method="get" action="' . tk_h(self::u('/vorrat')) . '" class="tk-scan" role="search"><input type="hidden" name="ort" value="' . $oid . '">'
                . '<label class="tk-scanfeld">' . self::ico('qr') . '<input type="text" name="scan" maxlength="' . Scan::MAX . '" placeholder="Packung scannen …" aria-label="Code der Packung scannen" autocomplete="off" data-scanfeld="senden"'
                . ($scanFokus && !$scan ? ' autofocus' : '') . '></label><button class="secondary">Übernehmen</button>'
                . self::hilfe('Mit einem Handscanner den quadratischen Code auf der Packung einlesen: Ablaufdatum, Charge und PZN werden übernommen. Name und Menge stehen nicht im Code; Sie tragen sie beim ersten Mal ein, danach kennt Praxisherz die Packung. Liegt der Artikel schon im Vorrat, öffnet sich „Ersetzt“ mit dem neuen Ablaufdatum. Das QR-Etikett eines Bestellartikels wählt diesen Artikel für einen neuen Eintrag. Der Scanner muss auf die deutsche Tastatur eingestellt sein und am Ende „Enter“ senden.')
                . '</form>';
        }

        // Formulare (ohne Skript über die Adresse): neuer Artikel, bearbeiten, ersetzt.
        $bearb = $darf && (int)($get['e'] ?? 0) > 0 ? Vorrat::position((int)$get['e']) : null;
        $ers = $ersScan ?? ($darf && (int)($get['ersetzt'] ?? 0) > 0 ? Vorrat::position((int)$get['ersetzt']) : null);
        if ($ers) {
            $gleich = $ersScan && $scan['ablauf'] !== '' && $scan['ablauf'] === (string)$ers['ablauf'] && ($scan['charge'] === '' || mb_substr($scan['charge'], 0, 40) === (string)$ers['charge']);
            $hinweis = !$ersScan ? '' : '<p class="' . ($gleich ? 'error' : 'muted') . '">' . ($gleich ? 'Eine Packung mit diesem Ablaufdatum' . ($scan['charge'] !== '' ? ' und dieser Charge' : '') . ' ist schon eingetragen'
                : 'Diesen Artikel kennt Praxisherz schon') . ((int)$ers['ort'] !== $oid ? ' (Lagerort ' . tk_h((string)$ers['ort_name']) . ')' : '') . '. Liegt die Packung zusätzlich im Lagerort? <a href="'
                . tk_h(self::u('/vorrat', ['ort' => $oid, 'neu' => '1', 'scan' => $roh])) . '#formular">Als weiteren Artikel hinzufügen</a></p>';
            $o .= '<section class="card" id="formular"><h2>Ersetzt: ' . tk_h($ers['name']) . '</h2><p class="muted">Die neue Ware liegt im Lagerort? Dann hier ihr Ablaufdatum eintragen'
                . ($ers['ablauf'] !== '' ? ' (bisher ' . self::d((string)$ers['ablauf']) . ')' : '') . '.</p>' . $hinweis . self::form('vorrat-ersetzt', ['id' => (int)$ers['id']] + ($ersScan ? ['gescannt' => '1'] : []), 'tk-form', $hier) . '<div class="tk-felder">'
                . self::feld('Neues Ablaufdatum (leer = kein Ablauf)', 'ablauf', $ersScan ? $scan['ablauf'] : '', 'date', ' autofocus') . self::feld('Menge', 'menge', (string)$ers['menge'], 'text', ' maxlength="30"')
                . self::feld('Charge', 'charge', $ersScan ? mb_substr($scan['charge'], 0, 40) : '', 'text', ' maxlength="40"') . '</div><p class="actions"><button class="primary mit-icon">' . self::ico('haken') . 'Eintragen</button> <a class="button secondary" href="' . tk_h($hier) . '">Abbrechen</a></p></form></section>';
        } elseif ($vor) {
            $o .= '<section class="card" id="formular"><h2>Artikel hinzufügen</h2>' . (isset($vor['name']) ? '' : '<p class="muted">Diese Packung ist neu. Bitte Name und Menge einmal eintragen – beim nächsten Scannen sind sie vorbelegt.</p>')
                . self::vorratFormular(null, $orte, $oid, $vor) . '</section>';
        } elseif ($bearb) {
            $o .= '<section class="card" id="formular"><h2>' . tk_h($bearb['name']) . ' bearbeiten</h2>' . self::vorratFormular($bearb, $orte, $oid) . '<p class="actions">'
                . self::form('vorrat-loeschen', ['id' => (int)$bearb['id']], 'inline', $hier) . self::muell('„' . $bearb['name'] . '“ aus dem Vorrat nehmen', 'Artikel löschen?') . '</form></p></section>';
        } elseif ($darf && (($get['neu'] ?? '') === '1' || $ba >= 0 || !$liste)) {
            $o .= self::vorratNeu($orte, $oid, $liste, $ba);
        }

        $o .= '<section class="card"><div class="tk-kartenkopf"><h2>Inhalt: ' . tk_h($ort['name']) . '</h2><span class="tk-reihe">'
            . ($liste ? '<a class="button secondary mit-icon" href="' . tk_h(tk_basis() . '/vorrat/druck?ort=' . $oid) . '" target="_blank" rel="noopener">' . self::ico('drucker') . 'Prüfliste drucken</a>' : '')
            . ($darf ? '<a class="ib haupt" href="' . tk_h(self::u('/vorrat', ['ort' => $oid, 'neu' => '1'])) . '#formular" title="Artikel hinzufügen" aria-label="Artikel hinzufügen">' . self::ico('plus') . '</a>' : '') . '</span></div>';
        if (!$liste) return $o . '<p class="muted leerstand">Hier ist noch nichts eingetragen.' . ($darf ? ' Oben den ersten Artikel mit Ablaufdatum hinzufügen.' : '') . '</p></section></div>';
        $o .= '<div class="tk-breit"><table class="tk-vorrat tk-karten"><tr><th>Artikel</th><th>Kennzeichen</th><th>Menge</th><th>Ablauf</th><th>Zustand</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
        foreach ($liste as $p) {
            $id = (int)$p['id'];
            $klein = array_filter([(string)$p['fach'], $p['charge'] !== '' ? 'Charge ' . $p['charge'] : '', (int)$p['vorlauf'] > 0 ? 'Vorlauf ' . self::monateText((int)$p['vorlauf']) : '', (string)$p['notiz']], fn($t) => $t !== '');
            $art = ($p['art'] !== '' ? '<small class="tk-eigen">' . tk_h(Vorrat::ARTEN[$p['art']] ?? '') . '</small>' : '') . ((int)$p['ssb'] === 1 ? ($p['art'] !== '' ? ' · ' : '') . self::ssb() : '');
            // Mittlere Fenster: Kennzeichen und Menge stehen unter dem Namen statt in eigenen Spalten (tasks.css)
            $schmal = '<span class="tk-vschmal">' . $art . ($art !== '' && $p['menge'] !== '' ? ' · ' : '') . tk_h($p['menge']) . '</span>';
            $o .= '<tr id="v' . $id . '" class="' . ($p['stufe'] === 'ok' ? '' : 'tk-v' . $p['stufe']) . '"><td><strong>' . tk_h($p['name']) . '</strong>' . ($klein ? '<br><small>' . tk_h(implode(' · ', $klein)) . '</small>' : '') . $schmal . '</td>'
                . '<td>' . $art . '</td><td>' . tk_h($p['menge']) . '</td>'
                . '<td><strong>' . ($p['ablauf'] !== '' ? self::d((string)$p['ablauf']) : 'kein Ablauf') . '</strong></td><td>' . self::tag($p['stufe_text'], $p['stufe']) . '</td><td class="tk-rechts"><span class="tk-vaktionen">' . self::vorratKnopf($p, $hier . '#v' . $id);
            if ($darf) {
                if ((int)$p['nachbestellt'] > 0 && !$p['artikel_offen'] && $p['stufe'] !== 'ok') $o .= self::form('vorrat-zurueck', ['id' => $id], 'inline', $hier . '#v' . $id) . '<button class="ib" type="submit" title="„Nachbestellt“ zurücknehmen" aria-label="„Nachbestellt“ zurücknehmen">' . self::ico('zurueck') . '</button></form>';
                if ($p['stufe'] !== 'ok') $o .= '<a class="ib" href="' . tk_h(self::u('/vorrat', ['ort' => $oid, 'ersetzt' => $id])) . '#formular" title="Ersetzt – neues Ablaufdatum eintragen" aria-label="' . tk_h('„' . $p['name'] . '“ ersetzt – neues Ablaufdatum eintragen') . '">' . self::ico('haken') . '</a>';
                $o .= '<a class="ib" href="' . tk_h(self::u('/vorrat', ['ort' => $oid, 'e' => $id])) . '#formular" title="Bearbeiten" aria-label="' . tk_h('„' . $p['name'] . '“ bearbeiten') . '">' . self::ico('stift') . '</a>';
            }
            $o .= '</span></td></tr>';
        }
        return $o . '</table></div></section><p class="muted tk-klein">Sortiert nach Ablaufdatum. „Nachbestellen“ setzt den verknüpften Bestellartikel auf die Bestellliste; der Haken trägt das Ablaufdatum der neuen Ware ein.'
            . (Vorrat::automatisch() ? ' Artikel mit Bestellartikel kommen im Vorlauf von selbst auf die Bestellliste.' : '') . '</p></div>';
    }

    /** Prüfliste eines Lagerorts zum Ausdrucken (eigene Seite ohne Rahmen): Inhalt mit Ablaufdatum und Kästchen zum Abhaken. */
    public static function vorratDruck(int $ort, string $praxis): string {
        $base = tk_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prüfliste</title>'
            . '<link rel="stylesheet" href="' . tk_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script></head><body class="tk-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button></p>';
        $x = Vorrat::ort($ort);
        if (!$x) return $o . '<p>Diesen Lagerort gibt es nicht.</p></body></html>';
        $liste = Vorrat::liste($ort);
        // Auf dem Papier nach Fach geordnet, damit man den Koffer Fach für Fach durchgehen kann.
        usort($liste, fn($a, $b) => [mb_strtolower((string)$a['fach']), mb_strtolower((string)$a['name'])] <=> [mb_strtolower((string)$b['fach']), mb_strtolower((string)$b['name'])]);
        $o .= '<section><p class="kopf"><span>' . tk_h($praxis) . '</span><span>Stand ' . date('d.m.Y') . '</span></p><h1>Prüfliste ' . tk_h($x['name']) . '</h1>'
            . '<table><tr><th class="tag">✓</th><th>Artikel</th><th>Fach</th><th class="menge">Menge</th><th class="nr">Ablauf</th></tr>';
        foreach ($liste as $p) {
            $o .= '<tr><td class="tag"></td><td>' . tk_h($p['name']) . ((int)$p['ssb'] === 1 ? ' <small>(SSB)</small>' : '') . ($p['charge'] !== '' ? '<br><small>Charge ' . tk_h($p['charge']) . '</small>' : '') . '</td><td>' . tk_h($p['fach']) . '</td>'
                . '<td class="menge">' . tk_h($p['menge']) . '</td><td class="nr">' . ($p['ablauf'] !== '' ? self::d((string)$p['ablauf']) : '–') . ($p['stufe'] === 'err' ? '<br><small>abgelaufen</small>' : ($p['stufe'] === 'warn' ? '<br><small>läuft bald ab</small>' : '')) . '</td></tr>';
        }
        return $o . '</table><p class="fuss">Geprüft am: ____________ &nbsp; von: ______________________ &nbsp; ' . (count($liste) === 1 ? '1 Position' : count($liste) . ' Positionen') . '. Erstellt mit Praxisherz (Aufgaben → Vorrat).</p></section></body></html>';
    }

    // ---- Verlauf ----------------------------------------------------------------------------------------------------

    public static function verlauf(array $get, array $gruppen): string {
        $tage = in_array((int)($get['tage'] ?? 30), [7, 30, 90, 365], true) ? (int)($get['tage'] ?? 30) : 30;
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $funktionen = array_column(Aufgaben::funktionen(), 'name', 'id');
        $o = '<div class="tk">' . self::kopfzeile('/verlauf', self::zaehler($gruppen)) . '<p class="tk-zeitraum"><span class="zeitwahl" role="group" aria-label="Zeitraum">';
        foreach ([7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage', 365 => '1 Jahr'] as $n => $text) {
            $o .= '<a href="' . tk_h(self::u('/verlauf', ['tage' => $n])) . '"' . ($n === $tage ? ' aria-current="true"' : '') . '>' . $text . '</a>';
        }
        $o .= '</span></p>';
        // Versäumtes zuerst (Rotes oben): abgelaufene Zeiträume ohne Haken; die Quote je Arbeitsplatz/Funktion sieht die Praxisleitung.
        $v = Aufgaben::versaeumt($tage);
        $o .= '<section class="card" id="versaeumt"><h2>Nicht erledigt ' . ($v['liste'] ? self::tag((string)count($v['liste']), 'err') : self::tag('✓ nichts versäumt', 'ok')) . '</h2>';
        if (!$v['liste']) $o .= '<p class="muted">In diesem Zeitraum wurde jede fällige Aufgabe abgehakt.</p>';
        else {
            $o .= '<div class="tk-breit"><table class="tk-karten"><tr><th>Fällig bis</th><th>Aufgabe</th><th>Gilt für</th><th>Intervall</th></tr>';
            foreach (array_slice($v['liste'], 0, 200) as $z) {
                $o .= '<tr><td>' . self::d($z['zeitraum']['bis']) . '</td><td>' . tk_h($z['titel']) . '</td><td>' . tk_h(self::zielText($z, $plaetze, $funktionen)) . '</td><td>' . tk_h(Aufgaben::intervallText($z)) . '</td></tr>';
            }
            $o .= '</table></div>' . (count($v['liste']) > 200 ? '<p class="muted">Gezeigt sind die letzten 200 von ' . count($v['liste']) . '.</p>' : '');
        }
        $o .= '</section>';
        if (self::$r['listen'] && $v['quoten']) {
            $o .= '<section class="card"><h2>Erledigt je Arbeitsplatz und Zuständigkeit</h2><div class="tk-breit"><table class="tk-quote"><tr><th>Gilt für</th><th>Erledigt</th><th>Anteil</th></tr>';
            foreach ($v['quoten'] as $q) {
                $pz = (int)round(100 * $q['erledigt'] / max(1, $q['faellig']));
                $o .= '<tr><td>' . tk_h(self::zielText($q, $plaetze, $funktionen)) . '</td><td>' . $q['erledigt'] . ' von ' . $q['faellig'] . '</td><td>' . self::balken($q['erledigt'], $q['faellig']) . ' '
                    . self::tag($pz . ' %', $pz >= 90 ? 'ok' : ($pz >= 60 ? 'warn' : 'err')) . '</td></tr>';
            }
            $o .= '</table></div></section>';
        }
        $reihen = Aufgaben::messreihen(7);
        if ($reihen) {
            $o .= '<section class="card" id="messwerte"><h2>Messwerte</h2><div class="tk-breit"><table class="tk-karten"><tr><th>Aufgabe</th><th>Soll</th><th>Letzte Werte (neueste rechts)</th></tr>';
            foreach ($reihen as $r) {
                $e = (string)$r['aufgabe']['einheit'];
                $werte = '';
                foreach ($r['werte'] as $w) $werte .= '<span class="tk-mw' . ((int)$w['abweichung'] === 1 ? ' rot' : '') . '" title="' . date('d.m.Y H:i', (int)$w['zeit']) . '">' . tk_h(Aufgaben::zahlText((float)$w['wert'])) . '</span>';
                $o .= '<tr><td>' . tk_h($r['aufgabe']['titel']) . '<br><small>' . tk_h(self::zielText($r['aufgabe'], $plaetze, $funktionen)) . '</small></td><td>' . tk_h(Aufgaben::sollText($r['aufgabe']) ?: '–') . '</td><td>'
                    . ($werte !== '' ? '<span class="tk-reihe-mw">' . $werte . '</span>' . ($e !== '' ? ' <small>' . tk_h($e) . '</small>' : '') : '<span class="muted">noch keine Werte</span>') . '</td></tr>';
            }
            $o .= '</table></div></section>';
        }
        $o .= '<section class="card"><h2>Abgehakte Aufgaben</h2>';
        $haken = Aufgaben::verlauf($tage);
        if (!$haken) $o .= '<p class="muted">In diesem Zeitraum wurde nichts abgehakt.</p>';
        else {
            $o .= '<div class="tk-breit"><table class="tk-karten"><tr><th>Wann</th><th>Aufgabe</th><th>Gilt für</th><th>Wert</th><th>Notiz</th><th>Wer</th></tr>';
            foreach ($haken as $z) {
                $o .= '<tr><td>' . date('d.m.Y H:i', (int)$z['zeit']) . '</td><td>' . tk_h($z['titel']) . ((int)$z['aktiv'] === 0 ? ' ' . self::tag('gelöscht') : '') . '</td><td>' . tk_h(self::zielText($z, $plaetze, $funktionen))
                    . '</td><td>' . ($z['wert'] !== null ? '<span class="tk-wert' . ((int)$z['abweichung'] === 1 ? ' rot' : '') . '">' . tk_h(Aufgaben::zahlText((float)$z['wert']) . ((string)$z['einheit'] !== '' ? ' ' . $z['einheit'] : '')) . '</span>'
                        . ((int)$z['abweichung'] === 1 ? ' ' . self::tag('außerhalb', 'err') : '') : '') . '</td><td>' . tk_h((string)$z['notiz']) . '</td><td>' . tk_h($z['name']) . '</td></tr>';
            }
            $o .= '</table></div>';
        }
        $o .= '</section><section class="card"><h2>Wartungen</h2>';
        $w = Geraete::verlauf(max($tage, 365));
        if (!$w) $o .= '<p class="muted leerstand">Noch keine Wartung eingetragen.</p>';
        else {
            $o .= '<div class="tk-breit"><table class="tk-karten"><tr><th>Datum</th><th>Gerät</th><th>Notiz</th><th>Eingetragen von</th></tr>';
            foreach ($w as $z) $o .= '<tr><td>' . self::d($z['datum']) . '</td><td>' . tk_h($z['geraet']) . '</td><td>' . tk_h($z['notiz']) . '</td><td>' . tk_h($z['name']) . '</td></tr>';
            $o .= '</table></div>';
        }
        return $o . '</section></div>';
    }

    // ---- Listen: Aufgaben, Arbeitsplätze, Funktionen, Wochenplan ----------------------------------------------------

    /** Fälligkeit im Zeitraum und Vorlauf (Wunsch des Nutzers 01.12.2026): Felder je Intervall, das Skript zeigt nur die passenden. */
    private static function faelligFelder(?array $a): string {
        $iv = (string)($a['intervall'] ?? '');
        $fm = (int)($a['f_monat'] ?? 0);
        $ft = (int)($a['f_tag'] ?? 0);
        $wahl = static function (string $name, array $optionen, int $wert): string {
            $o = '<select name="' . $name . '">';
            foreach ($optionen as $k => $n) $o .= '<option value="' . (int)$k . '"' . ($k === $wert ? ' selected' : '') . '>' . tk_h($n) . '</option>';
            return $o . '</select>';
        };
        $o = '<label data-nur="woche">Fällig am' . $wahl('f_wochentag', [0 => 'Sonntag (Ende der Woche)', 1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag'], $iv === 'woche' ? $ft : 0) . '</label>';
        $monate = static fn(int $len): array => [0 => 'im letzten Monat'] + array_combine(range(1, $len), array_map(fn($m) => 'im ' . $m . '. Monat', range(1, $len)));
        $o .= '<label data-nur="quartal">Fällig im Quartal' . $wahl('f_monat_quartal', $monate(3), $iv === 'quartal' ? $fm : 0) . '</label>';
        $o .= '<label data-nur="halbjahr">Fällig im Halbjahr' . $wahl('f_monat_halbjahr', $monate(6), $iv === 'halbjahr' ? $fm : 0) . '</label>';
        $o .= '<label data-nur="jahr">Fällig im' . $wahl('f_monat_jahr', [0 => 'Dezember (Ende des Jahres)'] + array_slice(Aufgaben::MONATSNAMEN, 0, 11, true), $iv === 'jahr' ? $fm : 0) . '</label>';
        $tage = [0 => 'am letzten Tag'] + array_combine(range(1, 31), array_map(fn($t) => 'am ' . $t . '.', range(1, 31)));
        $o .= '<label data-nur="monat quartal halbjahr jahr">Tag' . $wahl('f_tag', $tage, in_array($iv, ['monat', 'quartal', 'halbjahr', 'jahr'], true) ? $ft : 0) . '</label>';
        $v = (int)($a['vorlauf'] ?? 0);
        $o .= '<label data-nur="woche monat quartal halbjahr jahr tage einmal">Anzeigen ab … Tagen vor der Fälligkeit<input type="number" name="vorlauf" min="0" max="365" list="tk-vorlauf" placeholder="leer = ab Beginn des Zeitraums" value="' . ($v > 0 ? $v : '') . '">'
            . '<datalist id="tk-vorlauf"><option value="1"><option value="3"><option value="7"><option value="14"><option value="30"><option value="60"></datalist></label>';
        return $o;
    }

    /**
     * Formular einer Aufgabe. $vor (nur neu, aus einer Zelle des Wochenrasters): ziel, tag, fenster, zurueck.
     * @param array{ziel?:string,tag?:int,fenster?:int,zurueck?:string} $vor
     */
    private static function aufgabeFormular(?array $a, array $plaetze, array $funktionen, array $vor = [], string $ziel_url = ''): string {
        $ziel = $a ? ($a['art'] === 'alle' ? 'alle' : $a['art'] . ':' . (int)$a['ziel']) : (string)($vor['ziel'] ?? '');
        $iv = (string)($a['intervall'] ?? 'tag');
        $a0 = [];
        if (!$a && isset($vor['tag'])) $a0 = ['wochentage' => (string)(int)$vor['tag']];
        $versteckt = ['id' => (int)($a['id'] ?? 0)];
        if (!$a && isset($vor['tag'])) $versteckt['einteilen'] = $vor['tag'] . ':' . (int)($vor['fenster'] ?? 0);
        if (($vor['zurueck'] ?? '') !== '') $versteckt['zurueck'] = $vor['zurueck'];
        $o = self::form('aufgabe-speichern', $versteckt, 'tk-form', $ziel_url !== '' ? $ziel_url : self::u('/aufgabe')) . '<div class="tk-felder">'
            . self::feld('Aufgabe', 'titel', (string)($a['titel'] ?? ''), 'text', ' maxlength="120" required')
            . self::feld('Hinweis (freiwillig, z. B. „bis 11:30“)', 'hinweis', (string)($a['hinweis'] ?? ''), 'text', ' maxlength="200"')
            . '<label>Gilt für<select name="ziel" required data-suchwahl><option value="">bitte wählen</option><option value="alle"' . ($ziel === 'alle' ? ' selected' : '') . '>Alle</option><optgroup label="Arbeitsplatz">';
        foreach ($plaetze as $id => $n) $o .= '<option value="platz:' . (int)$id . '"' . ($ziel === 'platz:' . $id ? ' selected' : '') . '>' . tk_h($n) . '</option>';
        $o .= '</optgroup><optgroup label="Zuständigkeit">';
        foreach ($funktionen as $id => $n) $o .= '<option value="funktion:' . (int)$id . '"' . ($ziel === 'funktion:' . $id ? ' selected' : '') . '>' . tk_h($n) . '</option>';
        $o .= '</optgroup></select></label><label>Intervall<select name="intervall" data-intervall>';
        foreach (Aufgaben::INTERVALLE as $k => $n) $o .= '<option value="' . $k . '"' . ($iv === $k ? ' selected' : '') . '>' . tk_h($n) . '</option>';
        $o .= '</select></label>'
            . '<label data-nur="tage">Alle wie viele Tage?<input type="number" name="n" min="2" max="730" value="' . (int)(($a['n'] ?? 0) ?: 14) . '"></label>'
            . '<label data-nur="tage">Beginn<input type="date" name="start" value="' . tk_h((string)(($a['start'] ?? '') ?: date('Y-m-d'))) . '"></label>'
            . '<label data-nur="einmal">Fällig am<input type="date" name="faellig" value="' . tk_h((string)(($a['start'] ?? '') ?: date('Y-m-d'))) . '"></label>'
            . self::faelligFelder($a)
            . self::qmFeld((int)($a['qm_dok'] ?? 0)) . '</div>'
            . '<fieldset class="tk-tage"><legend>Beim Abhaken</legend><label class="check"><input type="checkbox" name="mess" value="1" data-mess' . ((int)($a['mess'] ?? 0) === 1 ? ' checked' : '') . '> Messwert eintragen (z. B. Temperatur)</label></fieldset>'
            . '<div class="tk-felder tk-messfelder" data-mit-mess>' . self::feld('Einheit (z. B. °C)', 'einheit', (string)($a['einheit'] ?? ''), 'text', ' maxlength="12"')
            . self::feld('Sollbereich von (freiwillig)', 'soll_min', isset($a['soll_min']) && $a['soll_min'] !== null ? Aufgaben::zahlText((float)$a['soll_min']) : '', 'text', ' inputmode="decimal" maxlength="12"')
            . self::feld('Sollbereich bis (freiwillig)', 'soll_max', isset($a['soll_max']) && $a['soll_max'] !== null ? Aufgaben::zahlText((float)$a['soll_max']) : '', 'text', ' inputmode="decimal" maxlength="12"') . '</div>'
            . '<fieldset class="tk-tage" data-nur="tag"><legend>An diesen Wochentagen</legend>';
        $wt = (string)($a['wochentage'] ?? ($a0['wochentage'] ?? '12345'));
        foreach (Aufgaben::TAGE as $t => $n) $o .= '<label class="check"><input type="checkbox" name="wochentage[]" value="' . $t . '"' . (str_contains($wt, (string)$t) ? ' checked' : '') . '> ' . $n . '</label>';
        $pf = (int)($a['pflicht'] ?? 1);
        // Wochentage ohne Sprechzeit gleich hier sagen, sonst wundert man sich, warum die Aufgabe dort nie erscheint
        $zu = array_map(static fn(int $t): string => Aufgaben::TAGE[$t], Praxistage::sonstZu());
        if ($zu) $o .= '<small class="muted">' . tk_h(implode(', ', $zu)) . ': Praxis zu, dort erscheint die Aufgabe nur bei einer Sonderöffnung.</small>';
        $o .= '</fieldset><fieldset class="tk-tage"><legend>Verbindlich</legend><label class="check"><input type="radio" name="pflicht" value="1"' . ($pf === 1 ? ' checked' : '') . '> Pflicht</label>'
            . '<label class="check"><input type="radio" name="pflicht" value="0"' . ($pf === 0 ? ' checked' : '') . '> Optional <small class="muted">(zählt nicht zu den offenen Aufgaben und gilt nie als versäumt)</small></label></fieldset>';
        $zurueck = ($vor['zurueck'] ?? '') !== '' ? (string)$vor['zurueck'] : self::u('/listen');
        return $o . '<p class="actions"><button class="primary">' . ($a ? 'Speichern' : 'Aufgabe anlegen') . '</button> <a class="button secondary" href="' . tk_h($zurueck) . '">Abbrechen</a></p></form>';
    }

    /** Mustervorlagen zum Übernehmen (zugeklappt, damit die Seite kurz bleibt). */
    private static function muster(array $plaetze, array $funktionen): string {
        $wahl = '<option value="">bitte wählen</option><option value="alle">Alle</option><optgroup label="Arbeitsplatz">';
        foreach ($plaetze as $id => $n) $wahl .= '<option value="platz:' . (int)$id . '">' . tk_h($n) . '</option>';
        $wahl .= '</optgroup><optgroup label="Zuständigkeit">';
        foreach ($funktionen as $id => $n) $wahl .= '<option value="funktion:' . (int)$id . '">' . tk_h($n) . '</option>';
        $wahl .= '</optgroup>';
        $o = '<div id="muster"><details class="fold tk-innen"><summary>Mustervorlagen <span class="muted">· fertige Listen zum Übernehmen und Anpassen</span></summary>'
            . '<p class="muted">Vorschläge für den Anfang, keine vollständige Pflichtenliste: Bitte prüfen, was für Ihre Praxis gilt. Aufgaben, die es am gewählten Ort schon gibt, werden nicht doppelt angelegt.</p><div class="tk-muster">';
        foreach (Muster::VORLAGEN as $k => $v) {
            $o .= '<div class="tk-musterkarte"><h3>' . tk_h($v['name']) . '</h3><ul>';
            foreach ($v['aufgaben'] as $m) $o .= '<li>' . tk_h($m[0]) . ' <small class="muted">' . tk_h(Aufgaben::INTERVALLE[$m[1]] . (isset($m[3]) ? ', Messwert ' . $m[3][1] . ' bis ' . $m[3][2] . ' ' . $m[3][0] : '')) . '</small></li>';
            $o .= '</ul>' . self::form('muster', ['vorlage' => $k], 'tk-musterform', self::u('/listen')) . '<label>Übernehmen für<select name="ziel" required data-suchwahl>' . $wahl . '</select></label><button class="secondary">Übernehmen</button></form></div>';
        }
        return $o . '</div></details></div>';
    }

    /**
     * Listen zum Ausdrucken (eigene Seite ohne Rahmen): je Arbeitsplatz/Funktion eine Tabelle mit Kästchen – tägliche Aufgaben mit einer
     * Spalte je Wochentag, alle anderen mit einem Feld für Datum und Kürzel. Als Papierliste, falls kein Bildschirm in der Nähe ist.
     */
    public static function druck(string $praxis): string {
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $funktionen = array_column(Aufgaben::funktionen(), 'name', 'id');
        $base = tk_basis();
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Aufgabenlisten</title>'
            . '<link rel="stylesheet" href="' . tk_h($base) . '/assets/druck.css' . $v('druck.css') . '"><script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script></head><body class="tk-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button> Jede Liste beginnt auf einem neuen Blatt.</p>';
        $gruppen = [];
        foreach (Aufgaben::liste() as $a) {
            if ($a['intervall'] === 'einmal') continue;
            $gruppen[self::zielText($a, $plaetze, $funktionen)][] = $a;
        }
        if (!$gruppen) $o .= '<p class="leerstand">Noch keine Aufgaben angelegt.</p>';
        foreach ($gruppen as $name => $liste) {
            $taeglich = array_values(array_filter($liste, fn($a) => $a['intervall'] === 'tag'));
            $rest = array_values(array_filter($liste, fn($a) => $a['intervall'] !== 'tag'));
            $o .= '<section><p class="kopf"><span>' . tk_h($praxis) . '</span><span>Woche vom ____________ bis ____________</span></p><h1>' . tk_h((string)$name) . '</h1>';
            if ($taeglich) {
                $o .= '<table><tr><th>Täglich</th>';
                foreach (Aufgaben::TAGE as $n) $o .= '<th class="tag">' . $n . '</th>';
                $o .= '</tr>';
                foreach ($taeglich as $a) {
                    $o .= '<tr><td>' . tk_h((string)$a['titel']) . self::druckKlein($a) . '</td>';
                    foreach (array_keys(Aufgaben::TAGE) as $t) $o .= '<td class="tag' . (str_contains((string)$a['wochentage'], (string)$t) ? '' : ' aus') . '"></td>';
                    $o .= '</tr>';
                }
                $o .= '</table>';
            }
            if ($rest) {
                $o .= '<table><tr><th>Weitere Aufgaben</th><th class="iv">Intervall</th><th class="wer">Datum, Kürzel</th></tr>';
                foreach ($rest as $a) $o .= '<tr><td>' . tk_h((string)$a['titel']) . self::druckKlein($a) . '</td><td class="iv">' . tk_h(Aufgaben::intervallText($a)) . '</td><td class="wer"></td></tr>';
                $o .= '</table>';
            }
            $o .= '<p class="fuss">In die Kästchen das Kürzel eintragen' . (array_filter($liste, fn($a) => (int)$a['mess'] === 1) ? ', bei Messwerten den Wert' : '') . '. Ausdruck vom ' . date('d.m.Y') . ' aus Praxisherz (Aufgaben).</p></section>';
        }
        return $o . '</body></html>';
    }

    private static function druckKlein(array $a): string {
        $t = array_filter([(string)$a['hinweis'], (int)$a['mess'] === 1 ? 'Messwert' . (Aufgaben::sollText($a) !== '' ? ', Soll ' . Aufgaben::sollText($a) : '') : ''], fn($x) => $x !== '');
        return $t ? '<br><small>' . tk_h(implode(' · ', $t)) . '</small>' : '';
    }

    /** @param list<array{login:string,name:string,gruppen:list<string>}> $personen */
    /**
     * Bereich je PC (unter Einstellungen → Arbeitsplätze): zuordnen am PC selbst, darunter alle zugeordneten PCs. Wer an einem solchen PC
     * sitzt, sieht ohne Auswahl die Aufgaben des Bereichs – außer der Dienstplan oder die eigene Wahl für den Tag sagt etwas anderes.
     */
    private static function pcBereiche(string $hier): string {
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $o = '<h3 id="pc-bereich">Bereich je PC</h3><p class="muted">Wer an einem zugeordneten PC sitzt, sieht ohne Auswahl die Aufgaben dieses Bereichs. Vorrang haben der Dienstplan und eine eigene Wahl für den Tag. Zuordnen geht an dem PC selbst.</p>';
        if (!$plaetze) return $o . '<p class="muted">Zuerst oben einen Arbeitsplatz anlegen.</p>';
        $pc = Einteilung::$pc;
        if ($pc === null) {
            // Erkennung über den Agent (Basis beta.337): Starterprogramm → Code → Browser; danach zurück hierher.
            $o .= '<div class="tk-reihe"><span class="muted">Dieser Browser ist noch keinem PC zugeordnet.</span> <a class="button secondary small" href="praxisherz://?weiter='
                . tk_h(rawurlencode(self::u('/listen') . '#pc-bereich')) . '">Diesen PC erkennen</a></div>';
        } else {
            $jetzt = Einteilung::pcBereich($pc['id']);
            $w = '<select name="platz" aria-label="Bereich dieses PCs"><option value="0">keinem Bereich</option>';
            foreach ($plaetze as $id => $n) $w .= '<option value="' . (int)$id . '"' . ((int)$id === $jetzt ? ' selected' : '') . '>' . tk_h((string)$n) . '</option>';
            $o .= '<div class="tk-reihe">' . self::form('pc-bereich', [], 'inline', $hier) . '<span>Dieser PC (<strong>' . tk_h($pc['name']) . '</strong>) gehört zu</span> ' . $w . '</select> <button class="small primary">Speichern</button></form></div>';
        }
        $liste = Einteilung::pcListe();
        if ($liste) {
            $o .= '<ul class="tk-pcliste">';
            foreach ($liste as $z) $o .= '<li><span>' . tk_h($z['name']) . ' → ' . tk_h((string)($plaetze[$z['platz']] ?? '')) . '</span> '
                . self::form('pc-bereich-weg', ['pc' => $z['pc']], 'inline', $hier) . self::muell('Zuordnung von „' . $z['name'] . '“ entfernen', 'Zuordnung entfernen?') . '</form></li>';
            $o .= '</ul>';
        }
        return $o;
    }

    public static function listen(string $meldung, array $get, array $personen, array $gruppen): string {
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $fl = Aufgaben::funktionen();
        $funktionen = array_column($fl, 'name', 'id');
        $hier = self::u('/listen');
        $o = '<div class="tk">' . self::kopfzeile('/listen', self::zaehler($gruppen)) . $meldung;

        // Bereiche links, Inhalt rechts (Gerüst der Basis, core.js [data-einst]): Aufgaben | Wer macht was (Arbeitsplätze, Funktionen, Wochenplan) | Zeitfenster | Benachrichtigung.
        $o .= '<div data-einst><section class="card" id="aufgaben" data-symbol="checkliste"><div class="tk-kartenkopf"><h2>Aufgaben</h2><span>'
            . '<a class="button secondary small" href="' . tk_h(self::u('/druck')) . '" target="_blank" rel="noopener">Listen drucken</a></span></div>'
            . '<p class="muted">Reihenfolge, Zeitfenster und Wochentage der Aufgaben eines Arbeitsplatzes: <a href="' . tk_h(self::u('/raster')) . '">Wochenraster</a>.</p>'
            . self::muster($plaetze, $funktionen) . '<h3>Angelegte Aufgaben</h3>';
        $liste = Aufgaben::liste();
        if (!$liste) $o .= '<p class="muted leerstand">Noch keine Aufgaben. Mit „Neue Aufgabe“ die erste anlegen, z. B. „Kühlschrank-Temperatur ablesen“ für den Arbeitsplatz Labor, täglich.</p>';
        $gruppe = null;
        $einmal = Aufgaben::einmaligeErledigt();
        foreach ($liste as $x) {
            $g = self::zielText($x, $plaetze, $funktionen);
            if ($g !== $gruppe) {
                if ($gruppe !== null) $o .= '</table></div>';
                $o .= '<h3>' . tk_h($g) . ' <small class="muted">' . ($x['art'] === 'platz' ? 'Arbeitsplatz' : ($x['art'] === 'funktion' ? 'Zuständigkeit' : 'ganzes Team')) . '</small></h3><div class="tk-breit"><table class="tk-karten tk-aufgabentab"><tr><th>Aufgabe</th><th>Intervall</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
                $gruppe = $g;
            }
            $o .= '<tr><td>' . tk_h($x['titel']) . ($x['hinweis'] !== '' ? '<br><small>' . tk_h($x['hinweis']) . '</small>' : '') . '</td><td>' . tk_h(Aufgaben::intervallText($x)) . (Aufgaben::faelligText($x) !== '' ? '<br><small>' . tk_h(Aufgaben::faelligText($x)) . '</small>' : '')
                . ($x['intervall'] === 'einmal' ? '<br><small>' . (isset($einmal[(int)$x['id']]) ? 'erledigt am ' . date('d.m.Y', $einmal[(int)$x['id']]) . ', verschwindet nach ' . Aufgaben::EINMAL_TAGE . ' Tagen' : 'fällig am ' . self::d((string)$x['start'])) . '</small>' : '')
                . ((int)$x['mess'] === 1 ? '<br><small>Messwert' . (Aufgaben::sollText($x) !== '' ? ', Soll ' . tk_h(Aufgaben::sollText($x)) : '') . '</small>' : '')
                . ((int)$x['pflicht'] === 0 ? '<br><small class="tk-eigen">optional</small>' : '') . '</td><td class="tk-rechts">'
                . '<a class="ib" href="' . tk_h(self::u('/aufgabe', ['id' => $x['id']])) . '" title="Aufgabe bearbeiten" aria-label="' . tk_h('Aufgabe „' . $x['titel'] . '“ bearbeiten') . '">' . self::ico('stift') . '</a> '
                . self::form('aufgabe-loeschen', ['id' => $x['id']], 'inline', $hier) . self::muell('Aufgabe „' . $x['titel'] . '“ löschen (der Verlauf bleibt)', 'Aufgabe löschen?') . '</form></td></tr>';
        }
        if ($gruppe !== null) $o .= '</table></div>';
        $o .= '</section>';

        // „Wer macht was“: Orte, Zuständigkeiten und Plan gehören zusammen; jeder Teil behält sein Formular.
        $o .= '<section class="einst-thema" id="g-wer" data-titel="Wer macht was" data-symbol="team">';
        if (self::$bereicheBasis) {
            // Die Bereiche führt die Basis (Wahl des Nutzers 21.12.2026); hier nur der Weg dorthin.
            $o .= '<details class="fold" id="arbeitsplaetze" data-symbol="bildschirm"><summary><h2>Arbeitsplätze</h2></summary><p>Arbeitsplätze (Bereiche wie Empfang oder Labor) und welcher PC zu welchem Bereich gehört, legen Admins zentral fest. Aufgaben und Dienstplan nutzen diese Liste. '
                . tk_modul()->ziel('bereiche', '', 'Arbeitsplätze ändern') . '</p>'
                . '<p class="muted">Zurzeit: ' . tk_h(implode(', ', array_column(Aufgaben::plaetze(), 'name')) ?: 'noch keiner') . '</p></details>';
        } else {
        $o .= '<details class="fold" id="arbeitsplaetze" data-symbol="bildschirm"><summary><h2>Arbeitsplätze</h2></summary><p class="muted">Arbeitsplätze sind Orte wie Empfang oder Labor. Wer heute dort arbeitet, sieht deren Aufgaben. Die Farbe erscheint im Dienstplan (Modul Personal).</p>';
        $farbwahl = static function (int $gew): string {
            $w = '<select name="farbe" aria-label="Farbe des Arbeitsplatzes" title="Farbe im Dienstplan">';
            foreach (Aufgaben::FARBEN as $nr => $fn) $w .= '<option value="' . $nr . '"' . ($nr === $gew ? ' selected' : '') . '>' . tk_h($fn) . '</option>';
            return $w . '</select>';
        };
        foreach (Aufgaben::plaetze() as $pl) {
            $id = (int)$pl['id']; $n = (string)$pl['name']; $f = (int)($pl['farbe'] ?? 0);
            $o .= '<div class="tk-reihe">' . self::form('platz-speichern', ['id' => $id], 'inline', $hier . '#arbeitsplaetze') . '<span class="tk-farbpunkt' . ($f > 0 ? ' pf-' . $f : '') . '" aria-hidden="true"></span>'
                . '<input type="text" name="name" value="' . tk_h($n) . '" maxlength="40" required aria-label="Name des Arbeitsplatzes">' . $farbwahl($f) . '<button class="small secondary">Speichern</button></form>'
                . self::form('platz-loeschen', ['id' => $id], 'inline', $hier . '#arbeitsplaetze') . self::muell('Arbeitsplatz „' . $n . '“ löschen', 'Arbeitsplatz löschen?') . '</form></div>';
        }
        $o .= '<div class="tk-reihe">' . self::form('platz-speichern', ['id' => 0], 'inline', $hier . '#arbeitsplaetze') . '<span class="tk-farbpunkt" aria-hidden="true"></span><input type="text" name="name" maxlength="40" required placeholder="Neuer Arbeitsplatz, z. B. Sprechzimmer 1" aria-label="Neuer Arbeitsplatz">' . $farbwahl(0) . '<button class="small primary">Hinzufügen</button></form></div>';
        $o .= self::pcBereiche($hier) . '</details>';
        }

        $alleGruppen = [];
        foreach ($personen as $p) foreach ($p['gruppen'] as $g) $alleGruppen[$g] = true;
        ksort($alleGruppen);
        $fform = static function (?array $f) use ($personen, $alleGruppen, $hier): string {
            $s = self::form('funktion-speichern', ['id' => (int)($f['id'] ?? 0)], 'tk-form', $hier . '#funktionen') . '<div class="tk-felder">' . self::feld('Name der Funktion', 'name', (string)($f['name'] ?? ''), 'text', ' maxlength="40" required')
                . '<label>Alle aus dieser Gruppe (freiwillig)<select name="gruppe" data-suchwahl><option value="">keine Gruppe</option>';
            $gruppenListe = array_keys($alleGruppen);
            if ($f && $f['gruppe'] !== '' && !isset($alleGruppen[$f['gruppe']])) $gruppenListe[] = $f['gruppe'];
            foreach ($gruppenListe as $g) $s .= '<option value="' . tk_h((string)$g) . '"' . (($f['gruppe'] ?? '') === (string)$g ? ' selected' : '') . '>' . tk_h((string)$g) . '</option>';
            $s .= '</select></label></div><fieldset class="tk-tage"><legend>Einzelne Personen</legend>';
            foreach ($personen as $p) $s .= '<label class="check"><input type="checkbox" name="personen[]" value="' . tk_h($p['login']) . '"' . (in_array($p['login'], $f['personen'] ?? [], true) ? ' checked' : '') . '> ' . tk_h($p['name']) . '</label>';
            if (!$personen) $s .= '<span class="muted">Noch hat niemand Zugang zu diesem Modul.</span> ' . tk_modul()->ziel('benutzer');
            return $s . '</fieldset><p class="actions"><button class="' . ($f ? 'secondary' : 'primary') . '">' . ($f ? 'Speichern' : 'Funktion hinzufügen') . '</button></p></form>';
        };
        if (self::$funktionenBasis) {
            // Die Zuständigkeiten führt die Basis (Entscheidung des Nutzers 26.12.2026); hier nur der Weg dorthin.
            $o .= '<details class="fold" id="funktionen" data-symbol="team"><summary><h2>Zuständigkeiten</h2></summary><p>Wer für Impfungen, Abrechnung oder DMP zuständig ist, legen Admins zentral fest. Aufgaben und Abläufe nutzen diese Liste. '
                . tk_modul()->ziel('zustaendigkeiten', '', 'Zuständigkeiten ändern') . '</p><p class="muted">Zurzeit: ' . tk_h(implode(', ', array_column($fl, 'name')) ?: 'noch keine') . '</p></details>';
        } else {
        $o .= '<details class="fold" id="funktionen" data-symbol="team"><summary><h2>Funktionen' . self::hilfe('Funktionen sind Zuständigkeiten wie Impf- oder Abrechnungsmanagement. Ihre Aufgaben sieht, wer hier eingetragen ist, unabhängig vom Arbeitsplatz.') . '</h2></summary>';
        foreach ($fl as $f) {
            $o .= '<details class="fold tk-innen"><summary>' . tk_h($f['name']) . ' <span class="muted">· ' . (count($f['personen']) === 1 ? '1 Person' : count($f['personen']) . ' Personen') . ($f['gruppe'] !== '' ? ' und Gruppe ' . tk_h($f['gruppe']) : '') . '</span></summary>' . $fform($f)
                . self::form('funktion-loeschen', ['id' => $f['id']], 'inline', $hier . '#funktionen') . self::muell('Funktion „' . $f['name'] . '“ löschen', 'Funktion löschen?') . '</form></details>';
        }
        $o .= '<details class="fold tk-innen"><summary>Neue Funktion</summary>' . $fform(null) . '</details></details>';
        }

        $plan = Aufgaben::plan();
        $o .= '<details class="fold" id="wochenplan" data-symbol="kalender"><summary><h2>Wochenplan' . self::hilfe('Hier legt die Praxisleitung fest, wer an welchem Wochentag wo arbeitet, auf Wunsch je Zeitfenster (z. B. vormittags Anmeldung, nachmittags Labor). Jede Person kann ihren Arbeitsplatz für einen einzelnen Tag auf der Startseite selbst ändern. Ein veröffentlichter Dienstplan (Modul Personal) geht dem Wochenplan vor.') . '</h2></summary>';
        if (Dienstplan::aktiv()) $o .= '<p>Den Plan führt der Dienstplan im Modul Personal: <a href="/personal/dienstplan">Personal → Dienstplan</a>. '
            . 'Wer dort eingeteilt ist, bekommt den Arbeitsplatz von dort. Alle anderen wählen ihn auf der Startseite selbst („Heute bin ich“).</p>';
        elseif (!$plaetze) $o .= self::ohnePlaetze();
        elseif (!$personen) $o .= '<p class="muted">Noch hat niemand Zugang zu diesem Modul. ' . tk_modul()->ziel('benutzer') . '</p>';
        else {
            // je Tag: ganzer Tag, darunter je Zeitfenster dieses Tages („wie ganzer Tag“ = kein eigener Eintrag)
            $fl = Einteilung::fenster();
            $o .= ($fl ? '<p class="muted">Gilt vormittags ein anderer Arbeitsplatz als nachmittags, im jeweiligen Zeitfenster wählen; sonst „wie ganzer Tag“ lassen.</p>' : '')
                . self::form('plan-speichern', [], '', $hier . '#wochenplan') . '<div class="tk-breit"><table class="tk-plan"><tr><th>Person</th>';
            foreach (array_slice(Aufgaben::TAGE, 0, 6, true) as $n) $o .= '<th>' . $n . '</th>';
            $o .= '</tr>';
            foreach ($personen as $p) {
                $o .= '<tr><td>' . tk_h($p['name']) . '</td>';
                foreach (array_slice(Aufgaben::TAGE, 0, 6, true) as $t => $n) {
                    $je = $plan[$p['login']][$t] ?? [];
                    $o .= '<td><select name="plan[' . tk_h($p['login']) . '][' . $t . '][0]" aria-label="' . tk_h($p['name'] . ', ' . $n . ', ganzer Tag') . '"><option value="0">–</option>';
                    foreach ($plaetze as $id => $pn) $o .= '<option value="' . (int)$id . '"' . (($je[0] ?? 0) === (int)$id ? ' selected' : '') . '>' . tk_h($pn) . '</option>';
                    $o .= '</select>';
                    foreach ($fl as $f) {
                        if (!str_contains($f['tage'], (string)$t)) continue;
                        $o .= '<select class="tk-planfenster" name="plan[' . tk_h($p['login']) . '][' . $t . '][' . $f['id'] . ']" aria-label="' . tk_h($p['name'] . ', ' . $n . ', ' . $f['name']) . '" title="' . tk_h($f['name']) . '"><option value="0">' . tk_h($f['name']) . ': wie ganzer Tag</option>';
                        foreach ($plaetze as $id => $pn) $o .= '<option value="' . (int)$id . '"' . (($je[$f['id']] ?? 0) === (int)$id ? ' selected' : '') . '>' . tk_h($f['name'] . ': ' . $pn) . '</option>';
                        $o .= '</select>';
                    }
                    $o .= '</td>';
                }
                $o .= '</tr>';
            }
            $o .= '</table></div><p class="actions"><button class="primary">Wochenplan speichern</button></p></form>';
        }
        $o .= '</details></section>' . self::zeitfensterBereich($hier) . '<details class="fold" id="benachrichtigung" data-symbol="glocke"><summary><h2>Benachrichtigung' . self::hilfe('Liegt ein Messwert außerhalb des Sollbereichs, steht das rot im Überblick der Praxisleitung. Zusätzlich geht eine kurze E-Mail an diese Adressen (höchstens fünf, mit Komma getrennt). Sie enthält Aufgabe, Wert, Sollbereich und die Notiz, keine Patientendaten.') . '</h2></summary>'
            . (self::$mailBereit ? '' : '<p class="notice">E-Mail ist in der Basis für dieses Modul noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail). Bis dahin wird nichts verschickt.</p>')
            . self::meldenZeile(self::$melden)
            . self::form('meldung-speichern', [], 'tk-form', $hier . '#benachrichtigung') . '<div class="tk-felder">' . self::feld('Bei abweichendem Messwert E-Mail an', 'adressen', implode(', ', Aufgaben::meldeAdressen()), 'text', ' maxlength="700" placeholder="praxisleitung@example.org"')
            . '</div><p class="actions"><button class="secondary">Speichern</button></p></form>';
        return $o . '</details></div></div>';
    }

    /** Einstellungen → Zeitfenster: Name, von, bis, Wochentage; Vorschlag „Vormittag/Nachmittag“, solange es keine gibt. */
    private static function zeitfensterBereich(string $hier): string {
        $fl = Einteilung::fenster();
        $o = '<details class="fold" id="zeitfenster" data-symbol="uhr"><summary><h2>Zeitfenster' . self::hilfe('Zeitfenster teilen den Tag, z. B. Vormittag und Nachmittag. Im Wochenraster legen Sie je Arbeitsplatz fest, welche Aufgaben in welchem Zeitfenster anstehen; im Wochenplan, wer vormittags und nachmittags wo arbeitet.') . '</h2></summary>';
        if (!$fl) $o .= '<p class="muted">Noch keine Zeitfenster. Ohne Zeitfenster gelten alle Aufgaben ganztags.</p>' . self::form('fenster-vorschlag', [], 'inline', $hier . '#zeitfenster') . '<button class="secondary">Vormittag 07:30–12:30 und Nachmittag 14:00–18:00 anlegen</button></form>';
        $zeile = static function (?array $f) use ($hier): string {
            $id = (int)($f['id'] ?? 0);
            $tage = (string)($f['tage'] ?? '12345');
            $o = '<div class="tk-fzeile">' . self::form('fenster-speichern', ['id' => $id], 'tk-fform', $hier . '#zeitfenster')
                . '<input type="text" name="name" maxlength="30" required value="' . tk_h((string)($f['name'] ?? '')) . '" placeholder="z. B. Vormittag" aria-label="Name des Zeitfensters">'
                . '<input type="time" name="von" required value="' . ($f ? Einteilung::uhr($f['von']) : '') . '" aria-label="von"> – <input type="time" name="bis" required value="' . ($f ? Einteilung::uhr($f['bis']) : '') . '" aria-label="bis">'
                . '<span class="tk-ftage">';
            foreach (Aufgaben::TAGE as $t => $n) $o .= '<label class="check"><input type="checkbox" name="tage[]" value="' . $t . '"' . (str_contains($tage, (string)$t) ? ' checked' : '') . '> ' . $n . '</label>';
            $o .= '</span><button class="small ' . ($f ? 'secondary' : 'primary') . '">' . ($f ? 'Speichern' : 'Hinzufügen') . '</button></form>';
            if ($f) $o .= self::form('fenster-loeschen', ['id' => $id], 'inline', $hier . '#zeitfenster') . self::muell('Zeitfenster „' . $f['name'] . '“ löschen', 'Zeitfenster löschen?') . '</form>';
            return $o . '</div>';
        };
        foreach ($fl as $f) $o .= $zeile($f);
        if (count($fl) < Einteilung::MAX_FENSTER) $o .= $zeile(null);
        return $o . '</details>';
    }

    /** Seite „Neue Aufgabe“ bzw. „Aufgabe bearbeiten“ (?id=); aus dem Wochenraster mit ?platz=&tag=&fenster= vorbelegt. */
    public static function aufgabeSeite(string $meldung, array $get, array $gruppen): string {
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $funktionen = array_column(Aufgaben::funktionen(), 'name', 'id');
        $a = (int)($get['id'] ?? 0) > 0 ? Aufgaben::aufgabe((int)$get['id']) : null;
        $vor = [];
        $platz = (int)($get['platz'] ?? 0);
        if (!$a && isset($plaetze[$platz])) {
            $vor['ziel'] = 'platz:' . $platz;
            $vor['zurueck'] = self::u('/raster', ['platz' => $platz]);
            $tag = (int)($get['tag'] ?? 0);
            if (isset(Aufgaben::TAGE[$tag])) { $vor['tag'] = $tag; $vor['fenster'] = max(0, (int)($get['fenster'] ?? 0)); }
        }
        if ($a && $a['art'] === 'platz' && ($get['von'] ?? '') === 'raster') $vor['zurueck'] = self::u('/raster', ['platz' => (int)$a['ziel']]);
        $titel = $a ? 'Aufgabe bearbeiten' : 'Neue Aufgabe';
        $o = '<div class="tk">' . self::kopfzeile('/aufgabe', self::zaehler($gruppen), $titel) . $meldung . '<section class="card">';
        if (isset($vor['tag'])) {
            $fl = Einteilung::fensterNachId();
            $o .= '<p class="notice">Für ' . tk_h($plaetze[$platz]) . ', ' . tk_h(Aufgaben::TAGE[$vor['tag']]) . ', ' . tk_h($vor['fenster'] > 0 && isset($fl[$vor['fenster']]) ? $fl[$vor['fenster']]['name'] : 'ganztags')
                . '. Weitere Tage danach im Wochenraster mit „Auf andere Tage übernehmen“ oder hier unter „An diesen Wochentagen“.</p>';
        }
        $url = self::u('/aufgabe', array_filter(['id' => (int)($a['id'] ?? 0), 'platz' => $a ? 0 : $platz, 'tag' => $vor['tag'] ?? 0, 'fenster' => $vor['fenster'] ?? 0, 'von' => $a && isset($vor['zurueck']) ? 'raster' : '']));
        return $o . self::aufgabeFormular($a, $plaetze, $funktionen, $vor, $url) . '</section></div>';
    }

    /**
     * Wochenraster (Entwurf B, Wahl des Nutzers 16.12.2026): je Arbeitsplatz Wochentage nebeneinander, Ganztags und Zeitfenster untereinander.
     * Ziehen ordnet und verschiebt (tasks.js schickt das ganze Raster an /raster/speichern), mit Strg/Alt gezogen = kopieren; „+“ legt in der Zelle an;
     * „Auf andere Tage übernehmen“ je Tag; der kleine Knopf schaltet Pflicht/optional.
     */
    public static function raster(string $meldung, array $get, array $gruppen): string {
        $plaetze = Aufgaben::plaetze();
        $o = '<div class="tk">' . self::kopfzeile('/raster', self::zaehler($gruppen)) . $meldung;
        if (!$plaetze) return $o . '<section class="card">' . self::ohnePlaetze() . '</section></div>';
        $ids = array_map('intval', array_column($plaetze, 'id'));
        $pid = in_array((int)($get['platz'] ?? 0), $ids, true) ? (int)$get['platz'] : $ids[0];
        $hier = self::u('/raster', ['platz' => $pid]);
        $fl = Einteilung::fenster();
        $aufgaben = array_values(array_filter(Aufgaben::liste(), fn($a) => $a['art'] === 'platz' && (int)$a['ziel'] === $pid));
        $zeilen = Einteilung::zeilen();
        // Tage: Mo–Fr, dazu Sa/So, wenn ein Zeitfenster oder eine Zeile sie nutzt
        $tage = [1, 2, 3, 4, 5];
        foreach ([6, 7] as $t) {
            $da = (bool)array_filter($fl, fn($f) => str_contains($f['tage'], (string)$t));
            foreach ($aufgaben as $a) if (isset($zeilen[(int)$a['id']][$t]) || ($a['intervall'] === 'tag' && !isset($zeilen[(int)$a['id']]) && str_contains((string)$a['wochentage'], (string)$t))) $da = true;
            if ($da) $tage[] = $t;
        }
        $sonstZu = Praxistage::sonstZu();
        $namen = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
        $o .= '<section class="card tk-raster" data-raster="' . tk_h(self::u('/raster/speichern')) . '" data-platz="' . $pid . '"><nav class="vg-reiter tk-platzreiter" aria-label="Arbeitsplatz">';
        foreach ($plaetze as $p) $o .= '<a class="vg-tab" href="' . tk_h(self::u('/raster', ['platz' => (int)$p['id']])) . '"' . ((int)$p['id'] === $pid ? ' aria-current="page"' : '') . '>' . tk_h((string)$p['name']) . '</a>';
        $o .= '</nav>';
        $karte = static function (array $a, bool $zeigeIv = true) use ($hier, $pid): string {
            $id = (int)$a['id'];
            $pf = (int)$a['pflicht'] === 1;
            return '<li class="tk-rz' . ($pf ? '' : ' opt') . '" tabindex="0" data-id="' . $id . '" title="' . tk_h((string)$a['titel']) . '">'
                . '<span class="zieh-griff" aria-hidden="true">' . self::ico('griff') . '</span><span class="tk-rztext">' . tk_h((string)$a['titel'])
                . ($zeigeIv && $a['intervall'] !== 'tag' ? '<small>' . tk_h(Aufgaben::intervallText($a)) . '</small>' : '') . '</span>'
                . self::form('pflicht', ['id' => $id], 'tk-pform', $hier) . '<button class="tk-pf' . ($pf ? ' p' : ' o') . '" title="' . ($pf ? 'Pflicht – klicken für optional' : 'Optional – klicken für Pflicht') . '" aria-label="' . tk_h(($pf ? 'Pflicht, umschalten: ' : 'Optional, umschalten: ') . $a['titel']) . '">' . ($pf ? 'Pflicht' : 'optional') . '</button></form>'
                . '<span class="tk-rzwerk"><a class="tk-rzib" href="' . tk_h(self::u('/aufgabe', ['id' => $id, 'von' => 'raster'])) . '" title="Aufgabe bearbeiten" aria-label="' . tk_h('Bearbeiten: ' . $a['titel']) . '">' . self::ico('stift') . '</a>'
                . '<button type="button" class="tk-rzib" data-rz-weg title="Aus diesem Tag nehmen" aria-label="' . tk_h('Aus diesem Tag nehmen: ' . $a['titel']) . '">' . self::ico('schliessen') . '</button></span></li>';
        };
        // nicht eingeteilt: an allen ihren Tagen ganztags (wie vor dem Wochenraster)
        $frei = array_values(array_filter($aufgaben, fn($a) => !isset($zeilen[(int)$a['id']])));
        $o .= '<div class="tk-rzfrei"><h3>Noch nicht eingeteilt <small class="muted">erscheinen an allen ihren Tagen ganztags · in eine Zelle ziehen</small></h3><ul class="tk-rzliste" data-zelle="frei">';
        foreach ($frei as $a) $o .= $karte($a);
        $o .= '</ul></div>';
        $o .= '<div class="tk-breit"><div class="tk-rgitter tk-rg' . count($tage) . '"><div></div>';
        foreach ($tage as $t) {
            $o .= '<div class="tk-rtag"><strong>' . $namen[$t] . (in_array($t, $sonstZu, true) ? '<small class="tk-eigen tk-rzu" title="Laut Praxis → Öffnungszeiten ohne Sprechzeit: An diesem Tag erscheinen nur bei einer Sonderöffnung Aufgaben.">Praxis zu</small>' : '') . '</strong>' . '<details class="tk-kopie"><summary title="Einteilung dieses Tages auf andere Tage übernehmen">' . self::ico('kopieren') . '<span class="tk-unsichtbar">' . $namen[$t] . ' auf andere Tage übernehmen</span></summary>'
                . self::form('raster-kopieren', ['platz' => $pid, 'von' => $t], 'tk-kopieform', $hier) . '<label>Was<select name="fenster"><option value="-1">ganzer Tag</option><option value="0">nur Ganztags</option>';
            foreach ($fl as $f) if (str_contains($f['tage'], (string)$t)) $o .= '<option value="' . $f['id'] . '">nur ' . tk_h($f['name']) . '</option>';
            $o .= '</select></label><fieldset class="tk-tage"><legend>Übernehmen für</legend>';
            foreach (Aufgaben::TAGE as $z => $n) if ($z !== $t) $o .= '<label class="check"><input type="checkbox" name="nach[]" value="' . $z . '"' . '> ' . $n . '</label>';
            $o .= '</fieldset><p class="muted tk-klein">Die Zieltage werden dabei ersetzt.</p><button class="small primary">Übernehmen</button></form></details></div>';
        }
        $reihen = array_merge([['id' => 0, 'name' => 'Ganztags', 'text' => 'ohne feste Zeit', 'tage' => '1234567']], array_map(fn($f) => $f + ['text' => Einteilung::uhr($f['von']) . '–' . Einteilung::uhr($f['bis'])], $fl));
        // Aufgaben je Zelle nach Stelle
        $zellen = [];
        foreach ($aufgaben as $a) foreach ($zeilen[(int)$a['id']] ?? [] as $t => $z) $zellen[$t . ':' . $z['fenster']][] = [$z['pos'], $a];
        foreach ($reihen as $r) {
            $o .= '<div class="tk-rfenster"><strong>' . tk_h($r['name']) . '</strong><small class="tk-eigen">' . tk_h($r['text']) . '</small></div>';
            foreach ($tage as $t) {
                if (!str_contains($r['tage'], (string)$t)) { $o .= '<div class="tk-rzelle aus">kein ' . tk_h($r['name']) . '</div>'; continue; }
                $liste = $zellen[$t . ':' . $r['id']] ?? [];
                usort($liste, fn($x, $y) => $x[0] <=> $y[0]);
                $o .= '<div class="tk-rzelle"><ul class="tk-rzliste" data-zelle="' . $t . ':' . $r['id'] . '" aria-label="' . tk_h($namen[$t] . ', ' . $r['name']) . '">';
                foreach ($liste as [, $a]) $o .= $karte($a, false);
                $o .= '</ul><a class="tk-rzplus" href="' . tk_h(self::u('/aufgabe', ['platz' => $pid, 'tag' => $t, 'fenster' => $r['id']])) . '" title="Neue Aufgabe hier anlegen" aria-label="' . tk_h('Neue Aufgabe: ' . $namen[$t] . ', ' . $r['name']) . '">' . self::ico('plus') . '</a></div>';
            }
        }
        $o .= '</div></div><p class="muted tk-klein">Ziehen am Griff ordnet und verschiebt.<span class="nur-maus"> Mit gedrückter Strg- oder Alt-Taste wird kopiert. Tastatur: Alt + Pfeil hoch/runter ordnet, Alt + Pfeil links/rechts verschiebt auf den Nachbartag.</span> '
            . 'Ein Klick auf „Pflicht“ oder „optional“ schaltet um. Eingeteilte Aufgaben erscheinen nur an ihren Tagen.'
            . ($fl ? '' : ' Zeitfenster wie Vormittag und Nachmittag legen Sie unter <a href="' . tk_h(self::u('/listen')) . '#zeitfenster">Einstellungen → Zeitfenster</a> an.') . '</p><p class="tk-rzstand" data-rz-stand role="status" hidden></p></section>';
        return $o . '</div>';
    }

    /** Ob die letzte E-Mail bei Abweichung rausging. */
    public static function meldenZeile(?array $m): string {
        if (!$m || $m['stand'] === 'unbekannt') return '';
        $wann = $m['zeit'] ? ' (' . date('d.m.Y H:i', (int)$m['zeit']) . ')' : '';
        return match ($m['stand']) {
            'gesendet' => '<p class="muted">Letzte E-Mail' . $wann . ': verschickt.</p>',
            'wartet' => '<p class="notice">Letzte E-Mail' . $wann . ': ' . tk_h($m['meldung']) . '</p>',
            default => '<p class="error">Letzte E-Mail' . $wann . ' nicht verschickt: ' . tk_h($m['meldung']) . '</p>',
        };
    }

    /**
     * Kacheln für „Team heute“ auf der Startseite der Basis (nur Praxisleitung): Besetzung der Arbeitsplätze, Aufgaben je Arbeitsplatz
     * und Funktion, Geräte. Format in docs/MODUL-SCHNITTSTELLE.md. Keine Patientendaten, nur Namen der Mitarbeitenden.
     * @param list<array{login:string,name:string,gruppen:list<string>}> $personen @return list<array>
     */
    public static function teamKacheln(array $personen): array {
        if (Praxistage::zu()) return [];
        $alle = array_values(array_filter(Aufgaben::anstehend(), fn($a) => $a['pflicht'] === 1 && ($a['gruppe'] !== 'spaeter' || $a['rest'] <= 7)));
        $besetzung = Aufgaben::besetzung($personen);
        $plaetze = Aufgaben::plaetze();
        $zaehlen = static fn(array $teil): array => [count(array_filter($teil, fn($a) => $a['erledigt'])), count($teil)];
        $stufe = static fn(int $a, int $b, bool $leer = false): string => $b === 0 || $a === $b ? 'ok' : ($a === 0 || $leer ? 'err' : 'warn');

        // Besetzung: unbesetzt ist nur dann rot, wenn dort heute Aufgaben anstehen.
        $zeilenB = [];
        $besetzt = 0;
        $fehlt = [];
        $zeilenA = [];
        $fertig = $gesamt = 0;
        $haengt = null;
        foreach ($plaetze as $p) {
            $wer = $besetzung[(int)$p['id']] ?? [];
            $teil = array_values(array_filter($alle, fn($a) => $a['art'] === 'platz' && (int)$a['ziel'] === (int)$p['id']));
            [$a, $b] = $zaehlen($teil);
            if ($wer) $besetzt++;
            elseif ($b > 0) $fehlt[] = $p['name'];
            $zeilenB[] = ['titel' => $p['name'], 'text' => $wer ? implode(', ', $wer) : 'heute niemand eingetragen', 'marke' => $wer ? 'besetzt' : 'unbesetzt', 'stufe' => $wer ? 'ok' : ($b > 0 ? 'err' : '')];
            if ($b === 0) continue;
            $fertig += $a; $gesamt += $b;
            $zeilenA[] = ['titel' => $p['name'], 'text' => $wer ? implode(', ', $wer) : 'heute niemand eingetragen', 'marke' => $a . ' von ' . $b, 'stufe' => $stufe($a, $b, !$wer), 'anteil' => [$a, $b]];
            if ($a < $b && ($haengt === null || $a / $b < $haengt[1] / $haengt[2])) $haengt = [$p['name'], $a, $b];
        }
        $rest = [['Alle', array_values(array_filter($alle, fn($a) => $a['art'] === 'alle')), 'gilt für das ganze Team']];
        foreach (Aufgaben::funktionen() as $f) {
            $namen = array_column(array_filter($personen, fn($p) => in_array($p['login'], $f['personen'], true) || ($f['gruppe'] !== '' && in_array($f['gruppe'], $p['gruppen'], true))), 'name');
            $rest[] = [$f['name'], array_values(array_filter($alle, fn($a) => $a['art'] === 'funktion' && (int)$a['ziel'] === (int)$f['id'])), $namen ? implode(', ', $namen) : 'noch niemandem zugeordnet'];
        }
        foreach ($rest as [$name, $teil, $wer]) {
            [$a, $b] = $zaehlen($teil);
            if ($b === 0) continue;
            $fertig += $a; $gesamt += $b;
            $zeilenA[] = ['titel' => $name, 'text' => $wer, 'marke' => $a . ' von ' . $b, 'stufe' => $stufe($a, $b), 'anteil' => [$a, $b]];
            if ($a < $b && ($haengt === null || $a / $b < $haengt[1] / $haengt[2])) $haengt = [$name, $a, $b];
        }
        $out = [];
        if ($plaetze) {
            $out[] = ['titel' => 'Besetzung', 'wert' => $besetzt . ' von ' . count($plaetze) . (count($plaetze) === 1 ? ' Platz' : ' Plätzen'),
                'text' => $fehlt ? implode(', ', $fehlt) . ': niemand' : ($besetzt === count($plaetze) ? 'alle Arbeitsplätze besetzt' : 'ohne Aufgaben unbesetzt'), 'stufe' => $fehlt ? 'err' : 'ok', 'link' => self::u('/team'), 'zeilen' => $zeilenB];
        }
        if ($gesamt > 0) {
            $out[] = ['titel' => 'Aufgaben heute', 'wert' => $fertig . ' von ' . $gesamt, 'text' => $haengt ? $haengt[0] . ' hängt: ' . $haengt[1] . ' von ' . $haengt[2] : 'alles erledigt',
                'stufe' => $fertig === $gesamt ? 'ok' : 'warn', 'link' => self::u('/team'), 'zeilen' => $zeilenA];
        }
        $ab = Aufgaben::abweichungenHeute();
        if ($ab) {
            $pl = array_column($plaetze, 'name', 'id');
            $fu = array_column(Aufgaben::funktionen(), 'name', 'id');
            $out[] = ['titel' => 'Messwerte', 'wert' => count($ab) . ' außerhalb', 'text' => (string)$ab[0]['titel'], 'stufe' => 'err', 'link' => self::u('/verlauf', ['tage' => 7]) . '#messwerte',
                'zeilen' => array_map(fn($z) => ['titel' => (string)$z['titel'], 'text' => self::zielText($z, $pl, $fu) . ' · ' . $z['name'] . ' · ' . date('H:i', (int)$z['zeit']) . ((string)$z['notiz'] !== '' ? ' · „' . $z['notiz'] . '“' : ''),
                    'marke' => Aufgaben::zahlText((float)$z['wert']) . ((string)$z['einheit'] !== '' ? ' ' . $z['einheit'] : ''), 'stufe' => 'err'], array_slice($ab, 0, 10))];
        }
        $faellig = array_values(array_filter(Geraete::liste(), fn($g) => in_array($g['stufe'], ['err', 'warn'], true)));
        $rot = count(array_filter($faellig, fn($g) => $g['stufe'] === 'err'));
        if (Geraete::liste()) {
            $out[] = ['titel' => 'Geräte', 'wert' => $rot > 0 ? $rot . ' überfällig' : ($faellig ? count($faellig) . ' bald fällig' : 'in Ordnung'), 'text' => $faellig ? (string)$faellig[0]['name'] : 'keine Wartung fällig',
                'stufe' => $rot > 0 ? 'err' : ($faellig ? 'warn' : 'ok'), 'link' => self::u('/geraete'),
                'zeilen' => array_map(fn($g) => ['titel' => (string)$g['name'], 'text' => 'Wartung fällig am ' . self::d((string)$g['naechste']), 'marke' => (string)$g['stufe_text'], 'stufe' => (string)$g['stufe']], array_slice($faellig, 0, 12))];
        }
        return $out;
    }

    // ---- Hinweise für die Startseite der Basis ----------------------------------------------------------------------

    /** Was für die angemeldete Person ansteht (GET /tasks/hinweise). Keine Patientendaten. @param list<string> $gruppen @return list<array> */
    public static function hinweise(array $gruppen): array {
        if (Praxistage::zu()) return [];                  // Praxis zu: kein Hinweis, keine Zahl am Menü
        $pv = Aufgaben::platzVon(self::$login);
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $filter = Aufgaben::filterFuer(self::$login, $gruppen);
        $mein = Aufgaben::anstehend($filter);
        $stand = Aufgaben::stand($mein);
        $out = [];
        $platzAufgaben = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1 AND art = \'platz\'')->fetchColumn();
        if (!array_filter($filter['plaetze']) && $platzAufgaben > 0) {
            $out[] = ['titel' => 'Arbeitsplatz für heute wählen', 'text' => 'Dann erscheinen die Aufgaben des Arbeitsplatzes.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u('/')];
        }
        // Aufträge und Nachrichten: Die Startseite zeigt sie einzeln (Feld „auftraege“), hier nur für den Zähler am Menü.
        $auf = Auftraege::fuer(self::$login, Uebernahme::$personen);
        if ($auf) {
            $zahl = count(array_filter($auf, static fn($a) => $a['stufe'] !== ''));
            $err = in_array('err', array_column($auf, 'stufe'), true);
            array_unshift($out, ['titel' => count($auf) === 1 ? '1 Auftrag oder Nachricht für Sie' : count($auf) . ' Aufträge und Nachrichten für Sie', 'text' => $err ? 'Etwas ist überfällig' : '', 'marke' => $err ? 'überfällig' : 'offen',
                'stufe' => $err ? 'err' : ($zahl > 0 ? 'warn' : ''), 'zahl' => $zahl, 'ton' => true, 'auftraege' => true, 'link' => self::u('/') . '#auftraege']);
        }
        if ($stand['gesamt'] > 0) {
            $out[] = ['titel' => $stand['offen'] === 0 ? 'Meine Aufgaben' : ($stand['offen'] === 1 ? '1 Aufgabe zu erledigen' : $stand['offen'] . ' Aufgaben zu erledigen'), 'text' => ($pv['platz'] > 0 ? ($plaetze[$pv['platz']] ?? '') . ' · ' : '') . ($stand['gesamt'] - $stand['offen']) . ' von ' . $stand['gesamt'] . ' erledigt',
                'marke' => $stand['offen'] > 0 ? $stand['offen'] . ' offen' : 'erledigt', 'stufe' => $stand['offen'] > 0 ? 'warn' : 'ok', 'zahl' => $stand['offen'], 'link' => self::u('/')];
        }
        $abl = array_values(array_filter(Ablaeufe::meine($pv['platz'], Aufgaben::funktionenVon(self::$login, $gruppen)), fn($x) => $x['stand']['bereit']));
        if ($abl) {
            [$text] = AblaufAnsicht::standText($abl[0]['stand']);
            $out[] = ['titel' => count($abl) === 1 ? 'Ablauf „' . $abl[0]['ablauf']['titel'] . '“' : count($abl) . ' Abläufe fällig', 'text' => count($abl) === 1 ? $text : 'Warten auf den nächsten Schritt', 'marke' => 'fällig', 'stufe' => 'warn',
                'zahl' => count($abl), 'link' => self::u('/ablaeufe')];
        }
        if (self::$r['listen']) {
            $ab = Aufgaben::abweichungenHeute();
            if ($ab) $out[] = ['titel' => count($ab) === 1 ? '1 Messwert außerhalb des Sollbereichs' : count($ab) . ' Messwerte außerhalb des Sollbereichs', 'text' => (string)$ab[0]['titel'] . ': ' . Aufgaben::zahlText((float)$ab[0]['wert'])
                . ((string)$ab[0]['einheit'] !== '' ? ' ' . $ab[0]['einheit'] : ''), 'marke' => 'außerhalb', 'stufe' => 'err', 'zahl' => count($ab), 'link' => self::u('/verlauf', ['tage' => 7]) . '#messwerte'];
            $m = self::$melden;
            if ($m && $m['stand'] === 'fehler' && $m['zeit'] > time() - 7 * 86400) {
                $out[] = ['titel' => 'E-Mail bei Abweichung nicht verschickt', 'text' => mb_substr($m['meldung'], 0, 160), 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1,
                    'link' => self::u('/listen') . '#benachrichtigung'];
            }
            // Praxisleitung: Was blieb gestern liegen? (Zahl 0: steht im Überblick, zählt aber nicht in der Seitenleiste mit.)
            // Nach Schließtagen zählt der letzte Praxistag.
            $vor = count(Praxistage::davor(date('Y-m-d')));
            $n = count(Aufgaben::versaeumt($vor + 1)['liste']);
            $wann = $vor > 0 ? 'Am letzten Praxistag' : 'Gestern';
            if ($n > 0) $out[] = ['titel' => $wann . ($n === 1 ? ' blieb 1 Aufgabe offen' : ' blieben ' . $n . ' Aufgaben offen'), 'text' => 'Im Verlauf steht, welche', 'marke' => 'nicht erledigt', 'stufe' => 'warn', 'zahl' => 0,
                'link' => self::u('/verlauf', ['tage' => 7]) . '#versaeumt'];
        }
        if (self::$r['bestellen'] && ($n = Bestellung::anzahlOffen()) > 0) {
            $l = count(Bestellung::offen());
            $out[] = ['titel' => $n . ' Artikel zu bestellen', 'text' => 'Bestellliste, bei ' . ($l === 1 ? '1 Lieferant' : $l . ' Lieferanten'), 'marke' => 'zu bestellen', 'stufe' => 'warn', 'zahl' => $n,
                'link' => self::u('/bestellung', ['ansicht' => 'liste'])];
        }
        if (self::$r['vorrat']) {
            $z = Vorrat::zaehlung();
            $bald = $z['offen'] - $z['abgelaufen'];
            if ($z['abgelaufen'] > 0) $out[] = ['titel' => $z['abgelaufen'] . ' Artikel im Vorrat abgelaufen', 'text' => $bald > 0 ? ($bald === 1 ? '1 weiterer läuft' : $bald . ' weitere laufen') . ' bald ab' : 'Bitte ersetzen', 'marke' => 'abgelaufen', 'stufe' => 'err',
                'zahl' => $z['offen'], 'link' => self::u('/vorrat')];
            elseif ($bald > 0) $out[] = ['titel' => $bald === 1 ? '1 Artikel im Vorrat läuft bald ab' : $bald . ' Artikel im Vorrat laufen bald ab', 'text' => 'Bitte nachbestellen', 'marke' => 'nachbestellen', 'stufe' => 'warn', 'zahl' => $bald, 'link' => self::u('/vorrat')];
        }
        if (self::$r['geraete']) {
            $z = Geraete::zaehlung();
            if ($z['ueberfaellig'] > 0) $out[] = ['titel' => 'Wartung bei ' . $z['ueberfaellig'] . ($z['ueberfaellig'] === 1 ? ' Gerät' : ' Geräten') . ' überfällig', 'text' => 'Im Gerätebuch steht, welche', 'marke' => 'überfällig', 'stufe' => 'err', 'zahl' => $z['ueberfaellig'], 'link' => self::u('/geraete')];
            elseif ($z['bald'] > 0) $out[] = ['titel' => 'Wartung bei ' . $z['bald'] . ($z['bald'] === 1 ? ' Gerät' : ' Geräten') . ' bald fällig', 'text' => 'In den nächsten ' . Geraete::BALD_TAGE . ' Tagen, siehe Gerätebuch', 'marke' => 'bald fällig', 'stufe' => 'warn', 'zahl' => 0, 'link' => self::u('/geraete')];
        }
        return $out;
    }
}
