<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * HTML des QM-Moduls im Rahmen von Praxisherz (Karten, Knöpfe, Tags aus core.css). Startseite = „Meine Lesemappe“, Handbuch = ein Baum mit Ordnern und Dokumenten, Vorschau,
 * Dokumentseite = Inhalt bzw. Editor mit Freigabeweg, Lesestand und Versionen.
 */
final class Ansicht {
    public const MELDUNGEN = [
        'angelegt' => 'Dokument angelegt. Es ist ein Entwurf, bis es vidiert ist.', 'gespeichert' => 'Gespeichert.', 'eingereicht' => 'Zur Prüfung eingereicht.',
        'vidiert' => 'Vidiert. Diese Fassung gilt ab jetzt.', 'zurueck' => 'Zurückgewiesen. Der Entwurf liegt wieder in Bearbeitung.', 'verworfen' => 'Entwurf verworfen.',
        'geloescht' => 'Entwurf verworfen, das Dokument ist gelöscht.', 'vorgelegt' => 'Vorgelegt.', 'gelesen' => 'Danke, Ihre Lesebestätigung ist gespeichert.',
        'geprueft' => 'Als geprüft bestätigt, die nächste Prüfung ist eingetragen.', 'archiviert' => 'Archiviert.', 'wiederhergestellt' => 'Aus dem Archiv geholt.',
        'ordner' => 'Ordner gespeichert.', 'ordner-weg' => 'Ordner gelöscht.',
        'ziele' => 'Ziele gespeichert.', 'massnahme' => 'Maßnahme gespeichert.', 'massnahme-erledigt' => 'Als erledigt eingetragen.', 'massnahme-offen' => 'Wieder offen.', 'massnahme-weg' => 'Maßnahme gelöscht.',
        'fehler-neu' => 'Eingetragen. Danke.', 'fehler-massnahme' => 'Maßnahme gespeichert. Der Eintrag ist in Arbeit.', 'fehler-team' => 'Steht auf der Liste für die Teambesprechung.', 'fehler-team-weg' => 'Von der Liste genommen.',
        'fehler-besprochen' => 'Als besprochen abgehakt.', 'fehler-erledigt' => 'Erledigt.', 'fehler-offen' => 'Wieder offen.', 'fehler-weg' => 'Eintrag gelöscht.',
        'bs-thema' => 'Steht auf der Liste. Danke.', 'bs-termin' => 'Termin angelegt.', 'bs-termin-zu' => 'Termin angelegt. An dem Tag ist die Praxis geschlossen, deshalb gilt der nächste Praxistag.', 'bs-serie-weg' => 'Es kommen keine weiteren Termine.', 'bs-offen' => 'Wieder offen.',
        'datei-weg' => 'Datei gelöscht.', 'brett-haengt' => 'Hängt jetzt am Schwarzen Brett.', 'brett-vorschlag' => 'Vorschlag gespeichert. Danke.', 'brett-ab' => 'Abgehängt. Nachlesen geht weiter unter „Abgehängt“.', 'brett-weg' => 'Mitteilung gelöscht.',
        'team-danke' => 'Ihre Danke-Karte hängt.', 'team-antwort' => 'Gespeichert. Danke fürs Mitmachen.', 'team-frage' => 'Die neue Frage steht.', 'team-geloest' => 'Aufgelöst. Es gibt jemanden zu beglückwünschen.', 'team-niemand' => 'Aufgelöst. Diesmal lag niemand richtig.', 'team-gezogen' => 'Gezogen.', 'team-ziel-ok' => 'Ziel geschafft. Glückwunsch!', 'team-weg' => 'Gelöscht.',
        'lek-ok' => 'Geschafft. Ihr Nachweis ist gespeichert.', 'lek-frei' => 'Freigeschaltet. Alle sehen die Lektion jetzt.', 'lek-entwurf' => 'Wieder ein Entwurf.', 'lek-weg' => 'Lektion gelöscht.', 'lek-frage-weg' => 'Frage gelöscht.', 'lek-praxis' => 'Praktischer Teil bestätigt.',
        'pfad-weg' => 'Lesepfad gelöscht.', 'pfad-zugewiesen' => 'Zugewiesen. Die Dokumente liegen jetzt in der Lesemappe der Person.', 'pfad-person-weg' => 'Zuweisung beendet.', 'wunde-geaendert' => 'Gespeichert. Der Wundstandard muss neu freigegeben werden.',
        'vorl-neu' => 'Vorlage angelegt.', 'vorl-weg' => 'Vorlage gelöscht.',
        'einstellung' => 'Gespeichert.', 'gef-weg' => 'Beurteilung gelöscht.', 'gef-punkt' => 'Gefährdung gespeichert.', 'gef-punkt-weg' => 'Gefährdung gelöscht.', 'gef-frei' => 'Freigegeben. Alle können die Beurteilung jetzt lesen.', 'gef-frei-person' => 'Freigegeben.',
        'dis-neu' => 'Thema begonnen.', 'dis-beitrag' => 'Beitrag gespeichert.', 'dis-beitrag-weg' => 'Beitrag gelöscht.', 'dis-umfrage' => 'Umfrage gestartet.', 'dis-stimme' => 'Ihre Stimme zählt. Danke.', 'dis-umfrage-ende' => 'Umfrage beendet.', 'dis-fertig' => 'Abgeschlossen.', 'dis-weg' => 'Diskussion gelöscht.', 'dis-schon' => 'Steht schon auf der Liste.',
        'wissen-weg' => 'Beitrag gelöscht.', 'markierung-weg' => 'Markierung gelöscht.',
        'kuehl-antwort' => 'Eingetragen.', 'kuehl-weiter' => 'Eingetragen. Hier ist die nächste offene Frage.', 'kuehl-neu' => 'Kühlschrank angelegt.', 'kuehl-gespeichert' => 'Kühlschrank gespeichert.',
        'kuehl-aus' => 'Wird nicht mehr benutzt. Die Nachweise bleiben.', 'kuehl-an' => 'Wird wieder benutzt.', 'kuehl-weg' => 'Kühlschrank mit allen Werten und Nachweisen gelöscht.',
        'kuehl-eingelesen' => 'Eingelesen. Gleich aufgebaute Dateien gehen ab jetzt von selbst.', 'kuehl-datei-weiter' => 'Erledigt. Hier ist die nächste Datei.', 'kuehl-beleg' => 'Als Beleg abgelegt.', 'kuehl-verworfen' => 'Datei verworfen.',
        'kuehl-eingelesen-anders' => 'Eingelesen. Manche Werte weichen von schon vorhandenen ab, die vorhandenen gelten weiter. War die frühere Datei falsch: am Zahnrad unter „Eingelesene Dateien“ zurücknehmen und diese noch einmal hochladen.',
        'kuehl-zurueck' => 'Die Werte dieser Datei sind wieder entfernt. Fehlen jetzt andere, bitte deren Datei noch einmal hochladen.', 'kuehl-beleg-weg' => 'Beleg gelöscht.',
    ];

    /** @var array{lesen:bool,schreiben:bool,vidieren:bool,vorlegen:bool,admin:bool} */
    public static array $r = ['lesen' => true, 'schreiben' => false, 'vidieren' => false, 'vorlegen' => false, 'befragung' => false, 'kuehlschrank' => false, 'fehlerbuch' => false, 'gefaehrdung' => false, 'leitung' => false, 'fortbildung' => false, 'admin' => false];
    public static string $csrf = '';
    public static string $login = '';
    public static string $name = '';

    /**
     * Eingabe aus dem Editor, die nicht gespeichert wurde, weil inzwischen jemand anderes das Dokument geändert hat (Feldnamen des Formulars):
     * der Editor zeigt sie statt des gespeicherten Stands, damit nichts verloren geht.
     * @var ?array<string,mixed>
     */
    public static ?array $eingabe = null;

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . qm_h($csrf) . '"><meta name="qm-basis" content="' . qm_h($base) . '">'
            . '<link rel="stylesheet" href="' . qm_h($base) . '/assets/qm.css' . $v('qm.css') . '"><script src="' . qm_h($base) . '/assets/qm.js' . $v('qm.js') . '" defer></script>';
    }

    public static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0 && $w !== false);
        return qm_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }

    public static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . qm_h(self::$csrf) . '">'; }

    private static function knopf(string $aktion, array $felder, string $text, string $klasse = '', string $frage = '', string $ziel = ''): string {
        $o = '<form method="post" class="inline"' . ($ziel !== '' ? ' action="' . qm_h($ziel) . '"' : '') . '>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . qm_h($aktion) . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . qm_h($k) . '" value="' . qm_h((string)$w) . '">';
        return $o . '<button' . ($klasse !== '' ? ' class="' . qm_h($klasse) . '"' : '') . ($frage !== '' ? (str_ends_with($aktion, 'loeschen') ? ' data-loeschen="' . qm_h($frage) . '"' : ' data-frage="' . qm_h($frage) . '"') : '') . '>' . qm_h($text) . '</button></form>';
    }

    public static function tag(string $text, string $art = ''): string { return '<span class="tag' . ($art !== '' ? ' ' . $art : '') . '">' . qm_h($text) . '</span>'; }

    public static function d(int|string $t): string {
        if (is_string($t)) return $t === '' ? '' : date('d.m.Y', (int)strtotime($t));
        return $t > 0 ? date('d.m.Y', $t) : '';
    }

    private static function zustandTag(array $dok): string {
        return match ($dok['zustand']) {
            'freigegeben' => self::tag('Freigegeben' . ($dok['vidiert_kuerzel'] ?? '' ? ' · ' . $dok['vidiert_kuerzel'] : ''), 'ok'),
            'faellig' => self::tag('Prüfung fällig', 'err'),
            'pruefung' => self::tag('Zur Prüfung', 'warn'),
            'archiv' => self::tag('Archiviert'),
            default => self::tag('Entwurf'),
        } . ($dok['gueltig'] !== null && ($dok['entwurf_status'] ?? null) ? ' ' . self::tag(($dok['entwurf_status'] === 'pruefung' ? 'V' . $dok['e_nummer'] . ' zur Prüfung' : 'V' . $dok['e_nummer'] . ' in Arbeit'), $dok['entwurf_status'] === 'pruefung' ? 'warn' : '') : '');
    }

    private static function tagsZeigen(array $dok, bool $links = true): string {
        $o = '';
        foreach (Dokumente::tags($dok) as $t) $o .= $links ? '<a class="tag qm-tag" href="' . qm_h(self::u('/handbuch', ['tag' => $t])) . '">' . qm_h($t) . '</a> ' : self::tag($t, 'qm-tag') . ' ';
        return $o;
    }

    /** Seitenkopf mit Unterseiten. */
    private const KACHELSEITEN = ['notfall', 'gefaehrdung', 'fortbildung', 'einarbeitung', 'stand', 'wunde', 'wissen', 'markierungen', 'platzhalter', 'briefe', 'pruefen', 'brett', 'team'];

    /** Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3). */
    public static function sym(string $name): string { qm_modul(); return \PraxisherzModul::symbol($name); }

    public static function seitenkopf(string $route, string $eyebrow, string $titel, string $extra = ''): string {
        // Gemeinsamer Seitenkopf (docs/MODUL-GESTALTUNG.md): auf jeder Seite dieselben Knöpfe mit Symbol, die aktuelle Seite ist „primary“.
        // Die Bereiche der Kacheln gehören zur ersten Seite: dort ist „Start“ hervorgehoben, aria-current steht nur auf der Seite selbst.
        $gruppe = in_array($route, self::KACHELSEITEN, true) ? 'start' : $route;
        $link = static fn(string $ziel, string $text, string $r, string $sym, int $zahl = 0): string => '<a class="button ' . ($gruppe === $r ? 'primary' : 'secondary') . ' mit-icon" href="' . qm_h(self::u($ziel)) . '"'
            . ($route === $r ? ' aria-current="page"' : '') . '>' . self::sym($sym) . qm_h($text) . ($zahl > 0 ? '<span class="zaehler">' . $zahl . '</span>' : '') . '</a>';
        $o = '<header class="seitenkopf qm-kopf"><div><p class="eyebrow">' . $eyebrow . '</p><h1>' . qm_h($titel) . '</h1></div><nav class="start-tools qm-werkzeuge" aria-label="Qualitätsmanagement">'
            . $link('/', 'Start', 'start', 'start') . $link('/handbuch', 'Handbuch', 'handbuch', 'ordner');
        $o .= $link('/besprechung', 'Teambesprechung', $route === 'diskussion' ? $route : 'besprechung', 'team', count(Besprechung::meineAufgaben(self::$login)));
        // „Rückmeldungen“ = Patientenbefragung und Fehlerbuch als zwei Reiter; der Knopf führt dorthin, wo etwas offen ist. Wer nur eines darf, sieht nur das.
        $bf = !empty(self::$r['befragung']); $bfZahl = $bf ? array_sum(array_column(Befragung::hinweise(''), 'zahl')) : 0; $feZahl = !empty(self::$r['fehlerbuch']) ? Fehlerbuch::zahl() : 0;
        $rueck = $route === 'befragung' || $route === 'fehler';
        $o .= $link($bf && ($bfZahl > 0 || $feZahl === 0) ? '/befragung' : '/fehler', 'Rückmeldungen', $rueck ? $route : 'rueckmeldungen', 'flagge', $bfZahl + $feZahl);
        $o .= $link('/kuehlschrank', 'Kühlschrank', 'kuehlschrank', 'thermometer', !empty(self::$r['kuehlschrank']) ? Kuehl::zahl() : 0);
        // Höchstens fünf Knöpfe: Der Import gehört zum Handbuch und steht dort über dem Baum. Das runde Zahnrad für Admins zählt wie ein rundes „+“ nicht mit.
        if (!empty(self::$r['admin'])) $o .= '<a class="ib" href="' . qm_h(self::u('/')) . '#einstellungen" title="Einstellungen" aria-label="Einstellungen">' . self::sym('einstellungen') . '</a>';
        [$name, $reiter] = match (true) {
            $rueck && $bf => ['Rückmeldungen', ['befragung' => ['/befragung', 'Patientenbefragung', $bfZahl], 'fehler' => ['/fehler', 'Fehler und Beschwerden', $feZahl]]],
            in_array($route, ['brett', 'team'], true) && Teamecke::an() => ['Schwarzes Brett', ['brett' => ['/brett', 'Mitteilungen', 0], 'team' => ['/teamecke', 'Team-Ecke', 0]]],
            in_array($route, ['besprechung', 'diskussion'], true) => ['Teambesprechung', ['besprechung' => ['/besprechung', 'Besprechung', 0], 'diskussion' => ['/diskussion', 'Diskussionen', Diskussion::zahlen()['offen']]]],
            in_array($route, ['fortbildung', 'einarbeitung', 'stand'], true) => ['Interne Fortbildung', ['fortbildung' => ['/fortbildung', 'Lektionen', count(Lektionen::offen(self::$login))], 'einarbeitung' => ['/fortbildung/einarbeitung', 'Einarbeitung', 0]] + (!empty(self::$r['fortbildung']) ? ['stand' => ['/fortbildung/stand', 'Wer kann was', 0]] : [])],
            in_array($route, ['wissen', 'markierungen'], true) => ['Wissen', ['wissen' => ['/wissen', 'Beiträge', 0], 'markierungen' => ['/wissen/markierungen', 'Markierungen in T2med', 0]]],
            in_array($route, ['platzhalter', 'briefe', 'pruefen'], true) => ['T2med-Vorlagen', ['platzhalter' => ['/vorlagen', 'Platzhalter', 0], 'briefe' => ['/vorlagen/briefe', 'Vorlagen', 0], 'pruefen' => ['/vorlagen/pruefen', 'Prüfen', 0]]],
            default => ['', []],
        };
        $unter = '';
        foreach ($reiter as $z => [$ziel, $t, $n]) $unter .= '<a href="' . qm_h(self::u($ziel)) . '"' . ($route === $z ? ' aria-current="page"' : '') . '>' . $t . ($n > 0 ? '<span class="n">' . $n . '</span>' : '') . '</a>';
        return $o . '</nav></header>' . ($unter !== '' ? '<nav class="unter-reiter" aria-label="' . $name . '">' . $unter . '</nav>' : '') . $extra;   // unter dem Kopf: Titel und Knopfleiste stehen auf jeder Seite an derselben Stelle
    }

    public static function meldung(?string $ok, ?string $fehler): string {
        $o = '';
        // Nach dem Eintragen steht das Formular nicht mehr da: Die Bestätigung bleibt oben, statt unter einen fremden Eintrag zu rücken (daher kein p.notice).
        if ($ok === 'fehler-neu') $o .= '<div class="notice fe-neu-ok" role="status" data-stelle-neu>' . qm_h(self::MELDUNGEN[$ok]) . '</div>';
        elseif ($ok !== null && isset(self::MELDUNGEN[$ok])) $o .= '<p class="notice" role="status">' . qm_h(self::MELDUNGEN[$ok]) . '</p>';
        if ($fehler !== null && $fehler !== '') $o .= '<p class="error" role="alert">' . qm_h($fehler) . '</p>';
        return $o;
    }

    // ---- Startseite (Lesemappe) -------------------------------------------------------------------------------------

    /** Bestätigung über dem nächsten Dokument: was gerade gelesen bzw. vidiert wurde und wie viele noch warten (bleibt oben, daher kein p.notice). */
    public static function weiter(string $ok, int $nach): string {
        $vor = $nach > 0 ? Dokumente::dokument($nach) : null;
        $noch = $ok === 'gelesen-weiter' ? count(Dokumente::lesemappe(self::$login)) : (self::$r['vidieren'] ? count(Dokumente::zuVidieren()) : 0);
        $titel = $vor && $vor['gueltig'] !== null ? '„' . $vor['titel'] . '“' : 'Das Dokument';
        return '<div class="notice qm-weiter" role="status" data-stelle-neu><span>' . qm_h($titel) . ($ok === 'gelesen-weiter' ? ' ist als gelesen bestätigt.' : ' ist vidiert und gilt ab sofort.')
            . ($noch > 0 ? ($noch > 1 ? ' Hier ist das nächste, ' . $noch . ' sind noch offen.' : ' Hier ist das letzte.') : '') . '</span> <a href="' . qm_h(self::u('/')) . '">Zur Lesemappe</a></div>';
    }

    public static function start(string $meldung): string {
        $mappe = Dokumente::lesemappe(self::$login);
        $protokolle = Besprechung::zuLesen(self::$login);
        $vid = self::$r['vidieren'] ? Dokumente::zuVidieren() : [];
        $faellig = (self::$r['vidieren'] || self::$r['schreiben']) ? Dokumente::faellig() : [];
        $entw = self::$r['schreiben'] ? Dokumente::entwuerfe() : [];
        $heute = date('Y-m-d');
        $o = '<div class="qm">' . self::seitenkopf('start', 'QM', 'Meine Lesemappe') . $meldung
            . '<p class="qm-weg">' . self::sym('flagge') . '<span>Etwas schiefgelaufen?</span><a href="' . qm_h(self::u('/fehler', ['neu' => '1'])) . '">Fehler oder Beschwerde eintragen</a></p>';
        $o .= '<div class="qm-zahlen"><a class="card qm-zahl" href="#mappe"><span class="muted">Für mich zu lesen</span><strong>' . (count($mappe) + count($protokolle)) . '</strong></a>';
        if (self::$r['vidieren']) $o .= '<a class="card qm-zahl" href="#vidieren"><span class="muted">Von mir zu vidieren</span><strong>' . count($vid) . '</strong></a>';
        if ($faellig || self::$r['vidieren']) $o .= '<a class="card qm-zahl" href="' . qm_h(self::u('/handbuch', ['zustand' => 'faellig'])) . '"><span class="muted">Prüfung fällig</span><strong' . ($faellig ? ' class="qm-rot"' : '') . '>' . count($faellig) . '</strong></a>';
        $o .= '<form class="card qm-suche" method="get" action="' . qm_h(self::u('/handbuch')) . '" role="search"><label class="qm-unsichtbar" for="qm-q">Dokument suchen</label>'
            . '<input id="qm-q" name="q" type="search" placeholder="Dokument suchen" title="Wortteile genügen, z. B. „notf“ oder „hyg“" autocomplete="off"><div class="qm-chips">';
        foreach (array_slice(Dokumente::alleTags(), 0, 8, true) as $t => $n) $o .= '<a class="qm-chip" href="' . qm_h(self::u('/handbuch', ['tag' => $t])) . '">#' . qm_h($t) . '</a>';
        $o .= '</div></form></div>' . Kacheln::zeigen();

        $o .= '<div class="qm-zwei"><section class="card"><h2 id="mappe">Zur Kenntnisnahme vorgelegt</h2>';
        if (!$mappe && !$protokolle) $o .= '<p class="muted leerstand">Nichts zu lesen.</p>';
        $o .= BesprechungAnsicht::mappe($protokolle);
        foreach ($mappe as $m) {
            $spaet = $m['frist'] !== '' && $m['frist'] < $heute;
            $o .= '<div class="qm-eintrag"><div><a href="' . qm_h(self::u('/dokument/' . $m['id'])) . '"><strong>' . qm_h($m['titel']) . '</strong></a><br><span class="muted">Version ' . (int)$m['nummer']
                . ' · vorgelegt von ' . qm_h($m['von']) . ' am ' . self::d((int)$m['am']) . '</span>'
                . ($m['frist'] !== '' ? ' ' . ($spaet ? self::tag('überfällig seit ' . self::d($m['frist']), 'err') : '<span class="muted">· bis ' . self::d($m['frist']) . '</span>') : '')
                . '</div><a class="ib" href="' . qm_h(self::u('/dokument/' . $m['id'])) . '" title="Lesen" aria-label="Lesen">' . self::sym('ansehen') . '</a></div>';
        }
        if (self::$r['vidieren']) {
            $o .= '<h2 id="vidieren" class="qm-abstand">Zum Vidieren</h2>';
            if (!$vid) $o .= '<p class="muted leerstand">Nichts liegt zur Prüfung vor.</p>';
            foreach ($vid as $v) $o .= '<div class="qm-eintrag"><div><strong>' . qm_h($v['titel']) . '</strong><br><span class="muted">Version ' . (int)$v['nummer'] . ' von ' . qm_h($v['autor_name'])
                . ' · eingereicht am ' . self::d((int)$v['eingereicht']) . '</span></div><a class="ib" href="' . qm_h(self::u('/dokument/' . $v['id'], ['ansicht' => 'entwurf'])) . '" title="Prüfen und vidieren" aria-label="Prüfen und vidieren">' . self::sym('ansehen') . '</a></div>';
        }
        if ($faellig) {
            $o .= '<h2 class="qm-abstand">Prüfung fällig</h2>';
            foreach ($faellig as $f) $o .= '<div class="qm-eintrag"><div><strong>' . qm_h($f['titel']) . '</strong><br><span class="muted">fällig seit ' . self::d($f['naechste_pruefung'])
                . '</span></div><a class="ib" href="' . qm_h(self::u('/dokument/' . $f['id'])) . '" title="Öffnen" aria-label="Öffnen">' . self::sym('ansehen') . '</a></div>';
        }
        if ($entw) {
            $o .= '<h2 class="qm-abstand">Entwürfe in Arbeit</h2>';
            foreach (array_slice($entw, 0, 10) as $e) $o .= '<div class="qm-eintrag"><div><strong>' . qm_h($e['titel']) . '</strong><br><span class="muted">Version ' . (int)$e['nummer'] . ' · '
                . qm_h($e['autor_name']) . ' · ' . self::d((int)$e['geaendert']) . '</span>' . ($e['notiz'] !== '' ? '<br><span class="muted">' . qm_h($e['notiz']) . '</span>' : '')
                . '</div><a class="ib" href="' . qm_h(self::u('/dokument/' . $e['id'], ['ansicht' => 'entwurf'])) . '" title="Öffnen" aria-label="Öffnen">' . self::sym('ansehen') . '</a></div>';
        }
        $o .= '</section><div>' . BrettAnsicht::karte() . TeameckeAnsicht::karte() . '<section class="card"><h2>Zuletzt freigegeben</h2>';
        $neu = Dokumente::zuletztFreigegeben();
        // Ganz leer: der erste Schritt als Knopf. Gibt es schon Entwürfe, ist das Vidieren dran.
        if (!$neu) $o .= !self::$r['schreiben'] || $entw ? '<p class="muted leerstand">Noch keine freigegebenen Dokumente.</p>'
            : \PraxisherzModul::leer('dokument', 'Noch keine freigegebenen Dokumente.', '<a class="button primary mit-icon" href="' . qm_h(self::u('/neu')) . '">' . self::sym('plus') . 'Dokument anlegen</a> <a class="button secondary" href="' . qm_h(self::u('/import')) . '">Musterdokumente übernehmen</a>');
        foreach ($neu as $n) $o .= '<div class="qm-eintrag"><div><a href="' . qm_h(self::u('/dokument/' . $n['id'])) . '">' . qm_h($n['titel']) . '</a><br><span class="muted">Version ' . (int)$n['nummer']
            . ' · ' . self::d((int)$n['vidiert_am']) . ' · ' . qm_h($n['vidiert_kuerzel']) . '</span></div></div>';
        return $o . '</section></div></div>' . (self::$r['admin'] ? self::einstellungen() : '') . '</div>';
    }

    // ---- Handbuch ---------------------------------------------------------------------------------------------------

    public static function handbuch(array $f, string $meldung, array $personen): string {
        $mitEntwuerfen = self::$r['schreiben'] || self::$r['vidieren'];
        $alleOrdner = Dokumente::ordnerListe();
        $ordnerId = (int)($f['ordner'] ?? 0);
        $bereiche = array_column(qm_modul()->bereiche()['liste'] ?? [], 'name', 'id');
        $bereich = isset($bereiche[(int)($f['bereich'] ?? 0)]) ? (int)$f['bereich'] : 0;
        $f['bereich'] = $bereich;
        $filter = ['bereich' => $bereich ?: '', 'ordner' => $ordnerId ?: '', 'tag' => (string)($f['tag'] ?? ''), 'zustand' => (string)($f['zustand'] ?? ''), 'q' => (string)($f['q'] ?? ''), 'text' => !empty($f['text']) ? '1' : ''];
        $liste = Dokumente::liste($f, $mitEntwuerfen);
        $gefiltert = $filter['tag'] !== '' || $filter['zustand'] !== '' || $filter['q'] !== '' || $bereich > 0;
        $gewaehlt = (int)($f['d'] ?? 0);
        $darf = self::$r['schreiben'];
        $o = '<div class="qm">' . self::seitenkopf('handbuch', 'QM', 'Handbuch') . $meldung . '<div class="qm-baumseite' . ($gewaehlt > 0 ? ' mit-dok' : '') . '">';

        // Suche und Filter
        $o .= '<section class="card qm-baum">' . ($mitEntwuerfen ? self::fortschritt() : '') . '<div class="kartenkopf"><h2>Dokumente</h2>' . (self::$r['schreiben'] ? '<span class="qm-kopf-knoepfe"><a class="button secondary mit-icon small" href="' . qm_h(self::u('/import', $ordnerId > 0 ? ['ordner' => $ordnerId] : [])) . '">' . self::sym('import') . 'Import</a>'
                . '<a class="ib haupt" href="' . qm_h(self::u('/neu', $ordnerId > 0 ? ['ordner' => $ordnerId] : [])) . '" title="Neues Dokument" aria-label="Neues Dokument">' . self::sym('plus') . '</a></span>' : '') . '</div>'
            . '<form class="qm-filter" method="get" action="' . qm_h(self::u('/handbuch')) . '" role="search">';
        foreach (['ordner', 'tag', 'zustand', 'bereich'] as $k) if ($filter[$k] !== '') $o .= '<input type="hidden" name="' . $k . '" value="' . qm_h((string)$filter[$k]) . '">';
        $o .= '<div class="qm-suchzeile"><label class="qm-unsichtbar" for="qm-suche">Suche</label><input id="qm-suche" name="q" type="search" value="' . qm_h($filter['q']) . '" placeholder="Dokument suchen" title="Wortteile genügen, z. B. „desinf“" autocomplete="off" data-live="#qm-liste">'
            . '</div><label class="check"><input type="checkbox" name="text" value="1"' . ($filter['text'] ? ' checked' : '') . '> auch im Text der Dokumente suchen</label><div class="qm-chips">';
        $zustaende = ['' => 'Alle'] + ($mitEntwuerfen ? ['entwurf' => 'Entwurf', 'pruefung' => 'Zur Prüfung'] : []) + ['freigegeben' => 'Freigegeben', 'faellig' => 'Prüfung fällig', 'archiv' => 'Archiv'];
        foreach ($zustaende as $k => $t) $o .= '<a class="qm-chip' . ($filter['zustand'] === $k ? ' an' : '') . '" href="' . qm_h(self::u('/handbuch', array_merge($filter, ['zustand' => $k]))) . '">' . qm_h($t) . '</a>';
        $o .= '</div>';
        if ($bereiche) {
            $o .= '<details class="fold qm-tagwahl"' . ($bereich > 0 ? ' open' : '') . '><summary><strong>Arbeitsplatz' . ($bereich > 0 ? ': ' . qm_h($bereiche[$bereich]) : '') . '</strong></summary><div class="qm-chips">';
            foreach ($bereiche as $nr => $t) $o .= '<a class="qm-chip' . ($nr === $bereich ? ' an' : '') . '" href="' . qm_h(self::u('/handbuch', array_merge($filter, ['bereich' => $nr === $bereich ? '' : $nr]))) . '">' . qm_h($t) . '</a>';
            $o .= '</div><p class="muted">Dokumente ohne Arbeitsplatz gelten für alle und stehen immer mit da.</p></details>';
        }
        $tags = Dokumente::alleTags();
        if ($tags) {
            $o .= '<details class="fold qm-tagwahl"' . ($filter['tag'] !== '' ? ' open' : '') . '><summary><strong>Tags' . ($filter['tag'] !== '' ? ': ' . qm_h($filter['tag']) : '') . '</strong></summary><div class="qm-chips">';
            foreach ($tags as $t => $n) $o .= '<a class="qm-chip' . (mb_strtolower($t) === mb_strtolower($filter['tag']) ? ' an' : '') . '" href="' . qm_h(self::u('/handbuch', array_merge($filter, ['tag' => mb_strtolower($t) === mb_strtolower($filter['tag']) ? '' : $t]))) . '">' . qm_h($t) . ' <small>' . $n . '</small></a>';
            $o .= '</div></details>';
        }
        $o .= '</form>';

        // Ein Baum: Ordner und darin ihre Dokumente
        $kinder = [];
        $eltern = [];
        foreach ($alleOrdner as $ord) { $kinder[$ord['eltern'] ?? 0][] = $ord; $eltern[$ord['id']] = $ord['eltern'] ?? 0; }
        $doks = [];
        foreach ($liste as $d) $doks[(int)$d['ordner']][] = $d;
        $zahl = [];
        $zaehle = function (int $id) use (&$zaehle, &$zahl, $kinder, $doks): int {
            $n = count($doks[$id] ?? []);
            foreach ($kinder[$id] ?? [] as $k) $n += $zaehle($k['id']);
            return $zahl[$id] = $n;
        };
        $zaehle(0);
        // Aufgeklappt: oberste Ebene, der Weg zum gewählten Dokument bzw. zum gerade angelegten Ordner; bei Suche und Filter alles.
        $auf = [];
        $wegZu = function (int $id) use (&$auf, $eltern): void { for ($i = 0; $i < 20 && $id > 0; $i++) { $auf[$id] = true; $id = (int)($eltern[$id] ?? 0); } };
        foreach ($liste as $d) if ((int)$d['id'] === $gewaehlt) $wegZu((int)$d['ordner']);
        $wegZu((int)($f['auf'] ?? 0));
        $wegZu($ordnerId);
        $zeile = function (array $d) use ($filter, $gewaehlt, $darf): string {
            $nr = $d['gueltig'] !== null ? (int)$d['g_nummer'] : (int)$d['e_nummer'];
            $stand = $d['zustand'] === 'freigegeben' && !($d['entwurf_status'] ?? null) ? '<small class="muted" title="Freigegeben' . ((string)($d['vidiert_kuerzel'] ?? '') !== '' ? ' · ' . qm_h($d['vidiert_kuerzel']) : '') . ', ' . self::d((int)$d['vidiert_am']) . '">V' . $nr . '</small>' : self::zustandTag($d);
            if (self::$r['vorlegen'] && (int)$d['vorgelegt'] > 0) $stand .= ' <small class="muted">· ' . (int)$d['gelesen'] . '/' . (int)$d['vorgelegt'] . ' gelesen</small>';
            return '<li class="qm-d' . ((int)$d['id'] === $gewaehlt ? ' gewaehlt' : '') . '" data-dok="' . (int)$d['id'] . '" data-suche="' . qm_h(mb_strtolower($d['titel'] . ' ' . str_replace(',', ' ', $d['tags']))) . '"' . ($darf ? ' draggable="true"' : '') . '>'
                . ($darf ? '<span class="qm-griff" aria-hidden="true" title="Ziehen, um zu verschieben">' . self::sym('griff') . '</span>' : '')
                . '<a href="' . qm_h(self::u('/handbuch', array_merge($filter, ['d' => $d['id']]))) . '" class="qm-titel">' . self::sym('dokument') . '<span>' . self::markieren($d['titel'], $filter['q']) . '</span></a><span class="qm-dstand">' . $stand . '</span>'
                . ($d['treffer'] !== '' ? '<small class="muted qm-treffer">' . self::markieren($d['treffer'], $filter['q']) . '</small>' : '') . '</li>';
        };
        $zweig = function (int $id, int $tiefe) use (&$zweig, $zeile, $kinder, $doks, $zahl, $auf, $gefiltert, $darf): string {
            $o = '';
            if ($tiefe > 8) return $o;
            foreach ($kinder[$id] ?? [] as $k) {
                if ($gefiltert && ($zahl[$k['id']] ?? 0) === 0) continue;
                $offen = $gefiltert || $tiefe === 0 || isset($auf[$k['id']]);
                $o .= '<li class="qm-o" data-ordner="' . $k['id'] . '" id="o' . $k['id'] . '">' . ($darf ? self::ordnerMenue($k) : '')
                    . '<details' . ($offen ? ' open' : '') . '><summary' . ($darf ? ' draggable="true"' : '') . '>' . self::sym('ordner') . '<span class="qm-oname">' . qm_h($k['name']) . '</span> <small class="muted">' . (int)($zahl[$k['id']] ?? 0) . '</small></summary><ul>'
                    . $zweig($k['id'], $tiefe + 1) . '</ul></details></li>';
            }
            foreach ($doks[$id] ?? [] as $d) $o .= $zeile($d);
            return $o;
        };
        $wurzel = $ordnerId > 0 ? Dokumente::ordner($ordnerId) : null;
        $o .= '<div class="qm-b" data-ordner="0"' . ($darf ? ' data-ziehen="1"' : '') . ($gefiltert ? ' data-gefiltert="1"' : '') . ((int)($f['auf'] ?? 0) > 0 ? ' data-auf="' . (int)$f['auf'] . '"' : '') . '>';
        if ($wurzel) {
            $o .= '<p class="qm-nur">Nur Ordner „' . qm_h(Dokumente::ordnerPfadText($ordnerId)) . '“ <a class="button secondary" href="' . qm_h(self::u('/handbuch', array_merge($filter, ['ordner' => '']))) . '">Alle Ordner zeigen</a></p>';
            $inhalt = $zweig($ordnerId, 1);
        } else {
            $o .= '<div class="qm-wurzel">' . self::sym('ordner') . '<strong>Handbuch</strong> <small class="muted">' . (int)$zahl[0] . '</small>' . ($darf ? self::plusMenue(0, 'Handbuch') : '') . '</div>';
            $inhalt = $zweig(0, 0);
        }
        $o .= '<ul class="qm-liste" id="qm-liste">' . $inhalt . '</ul>';
        if (!$liste) $o .= '<p class="muted leerstand">Keine Dokumente gefunden.' . ($filter['q'] !== '' && !$filter['text'] ? ' Tipp: „auch im Text der Dokumente suchen“ einschalten.' : '') . '</p>';
        $o .= '<p class="leerstand qm-leer" hidden>Keine Treffer.</p></div>';
        if ($darf) $o .= '<p class="muted qm-ziehhilfe">Dokumente und Ordner lassen sich in einen anderen Ordner ziehen. Ohne Maus: Dokument anklicken und „Verschieben nach …“ wählen, bei Ordnern über „…“.</p>';
        $gueltige = array_values(array_filter($liste, fn($d) => $d['gueltig'] !== null && $d['zustand'] !== 'archiv'));
        if (self::$r['vorlegen'] && $gueltige && ($filter['tag'] !== '' || $filter['ordner'] !== '' || $filter['q'] !== '' || $bereich > 0)) {
            $o .= '<details class="fold"><summary><strong>Alle ' . count($gueltige) . ' gültigen Dokumente dieser Auswahl vorlegen</strong></summary><p class="muted">Praktisch für die Einarbeitung: z. B. alle Dokumente mit dem Tag „Einarbeitung“ an eine neue Mitarbeiterin.</p>'
                . self::vorlegenFormular(array_map(fn($d) => (int)$d['id'], $gueltige), $personen, self::u('/handbuch', $filter)) . '</details>';
        }
        $o .= '</section>';

        // Vorschau
        if ($gewaehlt > 0 && ($dok = Dokumente::dokument($gewaehlt))) $o .= self::vorschau($dok);
        else $o .= '<aside class="card qm-vorschau qm-hinweis"><p class="muted">Ein Dokument anklicken, um es hier zu sehen.</p></aside>';
        $o .= '</div>';
        if ($darf) {
            // Ziel wählen ohne Ziehen (Handy, Tablet, Tastatur): Liste aller Ordner mit Suche; qm.js schickt die Wahl an /verschieben.
            $o .= '<dialog id="qm-ziel" class="qm-dialog" aria-labelledby="qm-ziel-titel"><h2 id="qm-ziel-titel">Verschieben nach …</h2><p class="muted" id="qm-ziel-was"></p>'
                . '<input type="search" id="qm-ziel-suche" placeholder="Ordner suchen" aria-label="Ordner suchen" autocomplete="off"><ul><li><button type="button" class="secondary" data-ziel="0" data-suche="">Ganz oben (ohne Ordner)</button></li>';
            foreach (Dokumente::ordnerBaum() as $b) $o .= '<li><button type="button" class="secondary" data-ziel="' . $b['id'] . '" data-suche="' . qm_h(mb_strtolower($b['pfad'])) . '">' . qm_h($b['pfad']) . '</button></li>';
            $o .= '</ul><p class="muted" id="qm-ziel-leer" hidden>Kein Ordner gefunden.</p><div class="actions"><button type="button" class="secondary" data-zu>Abbrechen</button></div></dialog>';
        }
        return $o . '</div>';
    }

    /** Aufbau des Handbuchs: wie viele Dokumente schon gelten. Fertig = nichts mehr zu zeigen. */
    private static function fortschritt(): string {
        $z = Dokumente::fortschritt();
        return $z['alle'] === 0 || $z['gueltig'] === $z['alle'] ? '' : '<div class="qm-aufbau"><progress class="qm-balken" max="' . $z['alle'] . '" value="' . $z['gueltig'] . '" aria-label="Aufbau des Handbuchs"></progress><small class="muted">' . $z['gueltig'] . ' von ' . $z['alle'] . ' Dokumenten freigegeben</small></div>';
    }

    /** Notfallseite: alles auf einen Blick, große Knöpfe zu den einzelnen Abläufen. */
    public static function notfall(string $meldung): string {
        $liste = Dokumente::notfall();
        $o = '<div class="qm">' . self::seitenkopf('notfall', 'QM', 'Notfall') . $meldung . '<section class="card qm-notfall"><p class="qm-112">Ersetzt nicht den Notruf 112.</p>';
        $mitTag = $liste ? [] : Dokumente::liste(['tag' => 'Notfall'], self::$r['schreiben']);
        if (!$liste) return $o . \PraxisherzModul::leer('warnung', 'Noch kein Dokument ist für den Notfall gekennzeichnet.' . (self::$r['schreiben'] ? ' Öffnen Sie ein Dokument, klicken Sie auf „Bearbeiten“ und setzen Sie den Haken „Notfall“.' : ''), self::$r['schreiben'] ? '<a class="button primary" href="' . qm_h(self::u('/handbuch', $mitTag ? ['tag' => 'Notfall'] : [])) . '">Zum Handbuch</a>' : '') . self::vielleichtNotfall($mitTag) . '</section></div>';
        $o .= '<nav class="qm-notfall-wahl" aria-label="Abläufe">';
        foreach ($liste as $d) $o .= '<a class="button danger" href="#n' . $d['id'] . '">' . qm_h($d['titel']) . '</a>';
        $o .= '</nav></section>';
        foreach ($liste as $d) $o .= '<section class="card" id="n' . $d['id'] . '"><h2>' . qm_h($d['titel']) . '</h2><article class="qm-text">' . $d['inhalt'] . '</article><p class="muted">Version ' . (int)$d['nummer'] . ', freigegeben am ' . self::d((int)$d['vidiert_am']) . ' · <a href="' . qm_h(self::u('/druck/' . $d['id'])) . '" target="_blank" rel="noopener">Drucken</a></p></section>';
        return $o . '</div>';
    }

    /** Nur solange nichts gekennzeichnet ist: freigegebene Dokumente mit dem Schlagwort „Notfall“ als Links. Den Haken ersetzt das Schlagwort nicht. */
    private static function vielleichtNotfall(array $mitTag): string {
        $links = [];
        foreach ($mitTag as $d) if ($d['gueltig'] !== null) $links[] = '<li><a href="' . qm_h(self::u('/dokument/' . $d['id'])) . '">' . qm_h($d['titel']) . '</a></li>';
        return $links ? '<div class="qm-vielleicht"><h2>Vielleicht gemeint</h2><p class="muted">Freigegebene Dokumente mit dem Schlagwort „Notfall“</p><ul>' . implode('', array_slice($links, 0, 10)) . '</ul></div>' : '';
    }

    /** Einstellungen des Moduls, nur für Administratoren, am Ende der ersten Seite. */
    private static function einstellungen(): string {
        $schalter = static fn(string $was, bool $an, string $titel, string $text): string => Bau::form(self::u('/') . '#einstellungen', 'qm-einstellung', ['was' => $was, 'an' => $an ? '0' : '1'],
            '<button class="schalter' . ($an ? ' an' : '') . '" role="switch" aria-checked="' . ($an ? 'true' : 'false') . '" aria-label="' . $titel . '"></button><span><strong>' . $titel . '</strong><small>' . $text . '</small></span>', 'qm-schalt', ' data-nicht-merken');
        return '<section class="card" id="einstellungen"><h2>Einstellungen</h2>'
            . $schalter('vier_augen', Dokumente::vierAugen(), 'Vier-Augen-Prinzip', 'Wer an einer Fassung geschrieben hat, kann sie nicht selbst vidieren.')
            . $schalter('team_an', Teamecke::an(), 'Team-Ecke', 'Danke-Karten, Frage der Woche, Schätzfrage und mehr neben dem Schwarzen Brett. Mitmachen ist freiwillig.')
            . $schalter('wunde_an', Wunde::an(), 'Wundbehandlung', 'Auswahl der Wundauflage nach dem Standard Ihrer Praxis. Den Inhalt tragen Sie selbst ein, eine Ärztin oder ein Arzt gibt ihn frei. Praxisherz liefert keine fachlichen Vorschläge mit. <a href="' . qm_h(self::u('/wunde/bearbeiten')) . '">Standard pflegen</a>')
            . '<p class="qm-einst-mehr"><a href="' . qm_h(self::u('/kuehlschrank/einstellungen')) . '">Kühlschränke, Sollbereich und E-Mail-Empfang einstellen</a></p></section>';
    }

    /** Aufklappmenü an einem Knopf der Ordnerzeile (geht auch ohne Skript; qm.js schließt es beim Klick daneben). */
    private static function menue(string $klasse, string $symbol, string $titel, string $inhalt): string {
        return '<details class="qm-menue ' . $klasse . '"><summary class="ib klein" title="' . qm_h($titel) . '" aria-label="' . qm_h($titel) . '">' . self::sym($symbol) . '</summary><div class="qm-menue-inhalt">' . $inhalt . '</div></details>';
    }

    /** Das kleine „+“ an jedem Ordner: neues Dokument, Unterordner oder Import genau hier. */
    private static function plusMenue(int $id, string $name): string {
        return self::menue('qm-plus', 'plus', 'Neu in „' . $name . '“', '<a href="' . qm_h(self::u('/neu', ['ordner' => $id])) . '">' . self::sym('dokument') . 'Neues Dokument</a>'
            . '<details><summary>' . self::sym('ordner') . ($id > 0 ? 'Neuer Unterordner' : 'Neuer Ordner') . '</summary><form method="post" action="' . qm_h(self::u('/handbuch')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="ordner-anlegen"><input type="hidden" name="eltern" value="' . $id . '">'
            . '<input name="name" maxlength="80" required placeholder="Name des Ordners" aria-label="Name des Ordners"><button class="secondary">Anlegen</button></form></details>'
            . '<a href="' . qm_h(self::u('/import', ['ordner' => $id])) . '">' . self::sym('import') . 'Dateien importieren</a>');
    }

    /** Knöpfe rechts in der Ordnerzeile: „+“ und „…“ (umbenennen, verschieben, nur diesen Ordner zeigen, löschen). */
    private static function ordnerMenue(array $ord): string {
        $id = (int)$ord['id'];
        return '<div class="qm-werk">' . self::plusMenue($id, $ord['name']) . self::menue('qm-mehr', 'mehr', 'Ordner „' . $ord['name'] . '“ ändern',
            '<details><summary>' . self::sym('bearbeiten') . 'Umbenennen</summary><form method="post" action="' . qm_h(self::u('/handbuch')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="ordner-aendern"><input type="hidden" name="id" value="' . $id . '">'
            . '<input name="name" maxlength="80" required value="' . qm_h($ord['name']) . '" aria-label="Name des Ordners"><button class="secondary">Speichern</button></form></details>'
            . '<button type="button" class="link" data-ziel-wahl="ordner:' . $id . '" data-name="' . qm_h($ord['name']) . '" hidden>' . self::sym('ordner') . 'Verschieben nach …</button>'
            . '<a href="' . qm_h(self::u('/handbuch', ['ordner' => $id])) . '">' . self::sym('filter') . 'Nur diesen Ordner zeigen</a>'
            . self::knopf('ordner-loeschen', ['id' => $id], 'Ordner löschen', 'link qm-rot', 'Das geht nur, wenn der Ordner leer ist.', self::u('/handbuch'))) . '</div>';
    }

    private static function markieren(string $text, string $q): string {
        $h = qm_h($text);
        $q = trim($q);
        if ($q === '') return $h;
        return preg_replace('/(' . preg_quote(qm_h($q), '/') . ')/iu', '<mark>$1</mark>', $h) ?? $h;
    }

    private static function ordnerWahl(array $baum, string $name, ?int $wahl, string $leer): string {
        $o = '<select name="' . qm_h($name) . '"><option value="0">' . qm_h($leer) . '</option>';
        foreach ($baum as $b) $o .= '<option value="' . $b['id'] . '"' . ($wahl === $b['id'] ? ' selected' : '') . '>' . str_repeat('  ', $b['tiefe']) . qm_h($b['name']) . '</option>';
        return $o . '</select>';
    }

    private static function vorschau(array $dok): string {
        $darfEntwurf = self::$r['schreiben'] || self::$r['vidieren'];
        $vid = $dok['gueltig'] !== null ? (int)$dok['gueltig'] : ($darfEntwurf && $dok['entwurf'] !== null ? (int)$dok['entwurf'] : 0);
        $v = $vid ? Dokumente::version($vid) : null;
        $o = '<aside class="card qm-vorschau"><h2>' . qm_h($dok['titel']) . '</h2>';
        $schieben = self::$r['schreiben'] ? '<button type="button" class="button secondary mit-icon" data-ziel-wahl="dok:' . (int)$dok['id'] . '" data-name="' . qm_h($dok['titel']) . '" hidden>' . self::sym('ordner') . 'Verschieben nach …</button>' : '';
        if (!$v) return $o . '<p class="muted">Noch nicht freigegeben.</p><div class="actions">' . $schieben . '</div></aside>';
        $ordner = $dok['ordner'] !== null ? Dokumente::ordner((int)$dok['ordner']) : null;
        $o .= '<p class="muted">Version ' . (int)$v['nummer'] . ($ordner ? ' · ' . qm_h(Dokumente::ordnerPfadText((int)$ordner['id'])) : '') . ' ' . self::tagsZeigen($dok) . '</p><div class="qm-text qm-klein">' . $v['inhalt'] . '</div>';
        if ($v['status'] === 'freigegeben') {
            $o .= '<p><strong>Geprüft und freigegeben</strong><br>' . qm_h($v['vidiert_name']) . ' (' . qm_h($v['vidiert_kuerzel']) . '), ' . self::d((int)$v['vidiert_am'])
                . ($dok['naechste_pruefung'] !== '' ? '<br><span class="muted">Nächste Prüfung: ' . self::d($dok['naechste_pruefung']) . '</span>' : '') . '</p>';
            if (self::$r['vorlegen']) {
                $ls = Dokumente::lesestand((int)$v['id']);
                if ($ls) {
                    $o .= '<p><strong>Gelesen</strong><br>';
                    foreach ($ls as $l) $o .= self::tag($l['name'] . ((int)$l['gelesen'] > 0 ? ' ✓' : ' offen'), (int)$l['gelesen'] > 0 ? 'ok' : 'warn') . ' ';
                    $o .= '</p>';
                }
            }
        } else {
            $o .= '<p>' . self::tag(Dokumente::STATUS[$v['status']] ?? $v['status'], 'warn') . '</p>';
        }
        return $o . '<div class="actions"><a class="button" href="' . qm_h(self::u('/dokument/' . $dok['id'])) . '">Öffnen</a>'
            . ($v['status'] === 'freigegeben' ? '<a class="button secondary" href="' . qm_h(self::u('/druck/' . $dok['id'])) . '" target="_blank" rel="noopener">Drucken</a>' : '') . $schieben . '</div></aside>';
    }

    // ---- Vorlegen ---------------------------------------------------------------------------------------------------

    private static function vorlegenFormular(array $ids, array $personen, string $ziel = ''): string {
        if (!$personen) return '<p class="error">Die Basis liefert keine Personenliste. Bitte die Basis aktualisieren (ab 0.22.0-beta.46).</p>';
        $gruppen = [];
        foreach ($personen as $p) foreach ($p['gruppen'] as $g) $gruppen[$g] = ($gruppen[$g] ?? 0) + 1;
        ksort($gruppen, SORT_NATURAL | SORT_FLAG_CASE);
        $o = '<form method="post" class="qm-vorlegen"' . ($ziel !== '' ? ' action="' . qm_h($ziel) . '"' : '') . '>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="vorlegen">';
        foreach ($ids as $id) $o .= '<input type="hidden" name="ids[]" value="' . (int)$id . '">';
        $o .= '<fieldset><legend>Gruppen</legend><label class="check"><input type="checkbox" name="gruppen[]" value="*" data-gruppe="*"> Alle mit Zugang (' . count($personen) . ')</label>';
        foreach ($gruppen as $g => $n) $o .= '<label class="check"><input type="checkbox" name="gruppen[]" value="' . qm_h($g) . '" data-gruppe="' . qm_h($g) . '"> ' . qm_h($g) . ' (' . $n . ')</label>';
        $o .= '</fieldset><fieldset><legend>Personen</legend>';
        foreach ($personen as $p) $o .= '<label class="check"><input type="checkbox" name="personen[]" value="' . qm_h($p['login']) . '" data-gruppen="' . qm_h(implode("\n", $p['gruppen'])) . '"> ' . qm_h($p['name'])
            . ($p['gruppen'] ? ' <small>' . qm_h(implode(', ', $p['gruppen'])) . '</small>' : '') . '</label>';
        return $o . '</fieldset><label>Lesen bis<input type="date" name="frist" value="' . date('Y-m-d', strtotime('+14 days')) . '"></label><button>Vorlegen</button></form>';
    }

    /** Gewählte Gruppen und Personen in Anmeldenamen auflösen. @return list<string> */
    public static function empfaenger(array $post, array $personen): array {
        $gruppen = array_map('strval', is_array($post['gruppen'] ?? null) ? $post['gruppen'] : []);
        $logins = array_map('strval', is_array($post['personen'] ?? null) ? $post['personen'] : []);
        foreach ($personen as $p) {
            if (in_array('*', $gruppen, true) || array_intersect($p['gruppen'], $gruppen)) $logins[] = $p['login'];
        }
        return array_values(array_unique($logins));
    }

    // ---- Dokument ---------------------------------------------------------------------------------------------------

    public static function dokument(array $dok, array $q, string $meldung, array $personen): string {
        $darfEntwurf = self::$r['schreiben'] || self::$r['vidieren'];
        $darfAlt = $darfEntwurf || self::$r['vorlegen'];
        $id = (int)$dok['id'];
        $gueltig = $dok['gueltig'] !== null ? Dokumente::version((int)$dok['gueltig']) : null;
        $entwurf = $dok['entwurf'] !== null && $darfEntwurf ? Dokumente::version((int)$dok['entwurf']) : null;
        $bearbeiten = self::$r['schreiben'] && !empty($q['bearbeiten']) && (int)$dok['archiviert'] === 0;
        // Welche Fassung zeigen?
        $v = null;
        if (isset($q['v']) && $darfAlt) {
            $v = Dokumente::version((int)$q['v']);
            if ($v && ((int)$v['dokument'] !== $id || (!$darfEntwurf && in_array($v['status'], ['entwurf', 'pruefung'], true)))) $v = null;
        }
        if (!$v && ($q['ansicht'] ?? '') === 'entwurf' && $entwurf) $v = $entwurf;
        if ($bearbeiten) $v = $entwurf ?? $gueltig;
        $v ??= $gueltig ?? $entwurf;
        $ordner = $dok['ordner'] !== null ? Dokumente::ordner((int)$dok['ordner']) : null;
        $pfad = '';
        foreach (Dokumente::ordnerBaum() as $b) if ($ordner && $b['id'] === (int)$ordner['id']) $pfad = $b['pfad'];
        $ort = $ordner ? '<a class="qm-ort" href="' . qm_h(self::u('/handbuch', ['ordner' => $ordner['id']])) . '">' . self::sym('ordner') . qm_h($pfad) . '</a> ' : '';
        $o = '<div class="qm">' . self::seitenkopf('dokument', 'QM', $dok['titel'], '<p class="qm-tags">' . $ort . self::tagsZeigen($dok) . ((int)$dok['archiviert'] === 1 ? self::tag('Archiviert', 'err') : '') . '</p>') . $meldung;
        if (!$v) return $o . '<p class="muted">Dieses Dokument ist noch nicht freigegeben.</p></div>';
        $o .= self::schritte($dok, $gueltig, $entwurf);

        // Umschalter zwischen gültiger Fassung und Entwurf
        if (!$bearbeiten && $gueltig && $entwurf) {
            $o .= '<nav class="vg-reiter qm-reiter" aria-label="Fassung"><a class="vg-tab" href="' . qm_h(self::u('/dokument/' . $id)) . '"' . ((int)$v['id'] === (int)$gueltig['id'] ? ' aria-current="page"' : '') . '>Gültige Fassung (Version ' . (int)$gueltig['nummer'] . ')</a>'
                . '<a class="vg-tab" href="' . qm_h(self::u('/dokument/' . $id, ['ansicht' => 'entwurf'])) . '"' . ((int)$v['id'] === (int)$entwurf['id'] ? ' aria-current="page"' : '') . '>' . ($entwurf['status'] === 'pruefung' ? 'Zur Prüfung' : 'Entwurf') . ' Version ' . (int)$entwurf['nummer'] . '</a></nav>';
        }
        $o .= '<div class="qm-zwei-schmal"><div>';
        if ($bearbeiten) {
            $o .= self::editor($dok, $v);
        } else {
            $o .= '<section class="card">';
            if (!in_array($v['status'], ['freigegeben'], true)) $o .= '<p class="qm-hinweisbalken">' . ($v['status'] === 'ersetzt' ? 'Ältere Fassung (Version ' . (int)$v['nummer'] . '), nicht mehr gültig.' : (Dokumente::STATUS[$v['status']] . ' (Version ' . (int)$v['nummer'] . ') – noch nicht gültig.')) . ($v['notiz'] !== '' ? ' ' . qm_h($v['notiz']) : '') . '</p>';
            $pflicht = $v['status'] === 'freigegeben' ? Dokumente::offeneLesepflicht($id, self::$login) : null;
            $inhalt = $v['inhalt'];
            $vorher = self::vorversion($id, (int)$v['nummer']);
            $zeigeAenderungen = $vorher && ($pflicht || !empty($q['aenderungen']));
            $hinweis = '';
            if ($zeigeAenderungen) {
                [$inhalt, $neu, $weg] = Html::aenderungenMarkieren($inhalt, $vorher['inhalt']);
                $hinweis = 'Gegenüber Version ' . (int)$vorher['nummer'] . ': ' . ($neu === 0 && $weg === 0 ? 'keine inhaltlichen Änderungen erkannt.' : $neu . ' Abschnitt(e) neu oder geändert (markiert)' . ($weg > 0 ? ', ' . $weg . ' entfallen' : '') . '.');
            }
            if ($pflicht) {
                $spaet = $pflicht['frist'] !== '' && $pflicht['frist'] < date('Y-m-d');
                $o .= '<form method="post" class="qm-lesen' . ($spaet ? ' spaet' : '') . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="gelesen"><input type="hidden" name="version" value="' . (int)$v['id'] . '">'
                    . '<p><strong>Ihnen vorgelegt</strong> von ' . qm_h($pflicht['von']) . ($pflicht['frist'] !== '' ? ', bitte lesen bis ' . self::d($pflicht['frist']) : '') . '.' . ($hinweis !== '' ? ' ' . qm_h($hinweis) : '') . '</p>'
                    . '<label class="check"><input type="checkbox" required> Ich habe das Dokument gelesen und verstanden.</label><button>Als gelesen bestätigen</button></form>';
            } elseif ($hinweis !== '') {
                $o .= '<p class="muted">' . qm_h($hinweis) . '</p>';
            } elseif ($vorher && $v['status'] === 'freigegeben') {
                $o .= '<p class="qm-rechts"><a href="' . qm_h(self::u('/dokument/' . $id, ['aenderungen' => 1])) . '">Änderungen zu Version ' . (int)$vorher['nummer'] . ' markieren</a></p>';
            }
            $o .= '<article class="qm-text">' . ($inhalt !== '' ? $inhalt : '<p class="muted leerstand">Noch kein Inhalt.</p>') . '</article></section>';
        }
        $o .= '</div><div class="qm-seite">' . self::aktionen($dok, $v, $gueltig, $entwurf, $bearbeiten, $personen);
        if ($gueltig && (self::$r['vorlegen'] || self::$r['vidieren'])) $o .= self::lesestandKarte($gueltig);
        elseif ($gueltig && ($mein = array_values(array_filter(Dokumente::lesestand((int)$gueltig['id']), fn($l) => $l['login'] === self::$login && (int)$l['gelesen'] > 0)))) {
            $o .= '<section class="card"><p class="notice" role="status">Von Ihnen gelesen am ' . self::d((int)$mein[0]['gelesen']) . '.</p></section>';
        }
        if ($darfAlt) $o .= self::versionenKarte($dok, (int)$v['id']) . self::verlaufKarte($id);
        return $o . '</div></div></div>';
    }

    /** Letzte freigegebene Version vor $nummer (für die Markierung der Änderungen). */
    private static function vorversion(int $dok, int $nummer): ?array {
        $st = Speicher::pdo()->prepare('SELECT * FROM versionen WHERE dokument = ? AND nummer < ? AND vidiert_am > 0 ORDER BY nummer DESC LIMIT 1');
        $st->execute([$dok, $nummer]);
        $r = $st->fetch();
        return is_array($r) ? $r : null;
    }

    private static function schritte(array $dok, ?array $gueltig, ?array $entwurf): string {
        $akt = $entwurf ?? $gueltig;
        if (!$akt) return '';
        $ls = $gueltig ? Dokumente::lesestand((int)$gueltig['id']) : [];
        $gelesen = count(array_filter($ls, fn($l) => (int)$l['gelesen'] > 0));
        $s = [];
        if ($entwurf) {
            $s[] = ['Entwurf · ' . $entwurf['autor_name'], $entwurf['status'] === 'entwurf' ? 'jetzt' : 'fertig'];
            $s[] = ['Zur Prüfung', $entwurf['status'] === 'pruefung' ? 'jetzt' : ''];
            $s[] = ['Vidieren', ''];
            $s[] = ['Vorlegen', ''];
        } else {
            $s[] = ['Entwurf · ' . $gueltig['autor_name'], 'fertig'];
            $s[] = ['Vidiert · ' . $gueltig['vidiert_kuerzel'] . ' ' . date('d.m.', (int)$gueltig['vidiert_am']), 'fertig'];
            $s[] = [$ls ? 'Vorgelegt an ' . count($ls) : 'Noch nicht vorgelegt', $ls ? ($gelesen === count($ls) ? 'fertig' : 'jetzt') : 'jetzt'];
            $s[] = [$ls ? ($gelesen === count($ls) ? 'Alle gelesen' : $gelesen . ' von ' . count($ls) . ' gelesen') : 'Gelesen', $ls && $gelesen === count($ls) ? 'fertig' : ''];
        }
        $s[] = ['Wiedervorlage ' . ($dok['naechste_pruefung'] !== '' ? date('m/Y', (int)strtotime($dok['naechste_pruefung'])) : '–'), Dokumente::zustand($dok + ['entwurf_status' => null]) === 'faellig' ? 'faellig' : ''];
        $o = '<ol class="qm-schritte">';
        foreach ($s as $i => [$t, $k]) $o .= '<li class="' . $k . '">' . ($i + 1) . ' ' . qm_h($t) . '</li>';
        return $o . '</ol>';
    }

    private static function editor(array $dok, array $v): string {
        $baum = Dokumente::ordnerBaum();
        // Nicht gespeicherte Eingabe nach einer zwischenzeitlichen Änderung: Felder und Text wie eingegeben (der Text durch den Reiniger), Stand = der neue.
        $e = self::$eingabe;
        $wert = static fn(string $feld, string $sonst): string => $e !== null && is_string($e[$feld] ?? null) ? mb_substr($e[$feld], 0, 400) : $sonst;
        $inhalt = $e !== null && is_string($e['inhalt'] ?? null) ? Html::reinigen($e['inhalt']) : (string)$v['inhalt'];
        if ($e !== null) {
            $dok = ['titel' => $wert('titel', (string)$dok['titel']), 'ordner' => (int)($e['ordner'] ?? 0) ?: null, 'pruef_monate' => (int)($e['pruef_monate'] ?? $dok['pruef_monate'])] + $dok;
        }
        $tags = $e !== null ? $wert('tags', '') : implode(', ', Dokumente::tags($dok));
        $notiz = $e !== null ? $wert('notiz', '') : ($v['status'] === 'freigegeben' ? '' : (str_starts_with($v['notiz'], 'Zurückgewiesen: ') ? '' : (string)$v['notiz']));
        $o = '<form method="post" class="card qm-editor-form" id="qm-editor-form"' . ($e !== null ? ' data-ungespeichert="1"' : '') . '>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="speichern">'
            . '<input type="hidden" name="stand" value="' . qm_h(Dokumente::stand(Dokumente::dokument((int)$dok['id']) ?? $dok)) . '">'
            . ($e !== null ? '<p class="qm-hinweisbalken">Ihr Text ist noch nicht gespeichert. <a href="' . qm_h(self::u('/dokument/' . $dok['id'], ['ansicht' => 'entwurf'])) . '" target="_blank" rel="noopener">Aktuelle Fassung in einem neuen Tab ansehen</a></p>' : '')
            . ($v['status'] === 'freigegeben' ? '<p class="qm-hinweisbalken">Sie bearbeiten eine Kopie der gültigen Fassung. Beim Speichern entsteht ein neuer Entwurf; die gültige Fassung bleibt gültig, bis der Entwurf vidiert ist.</p>' : '')
            . ($v['status'] === 'pruefung' ? '<p class="qm-hinweisbalken">Dieser Entwurf liegt zur Prüfung. Nach dem Speichern muss er erneut eingereicht werden.</p>' : '')
            . '<div class="qm-felder"><label>Titel<input name="titel" maxlength="150" required value="' . qm_h($dok['titel']) . '"></label><label>Ordner' . self::ordnerWahl($baum, 'ordner', $dok['ordner'] === null ? null : (int)$dok['ordner'], 'ohne Ordner') . '</label>'
            . '<label>Tags <small>mit Komma getrennt</small><input name="tags" maxlength="400" value="' . qm_h($tags) . '" list="qm-tagliste"></label>'
            . '<label>Prüfen alle<select name="pruef_monate">';
        foreach ([12 => '12 Monate', 24 => '24 Monate', 36 => '36 Monate', 6 => '6 Monate', 0 => 'keine Wiedervorlage'] as $m => $t) $o .= '<option value="' . $m . '"' . ((int)$dok['pruef_monate'] === $m ? ' selected' : '') . '>' . $t . '</option>';
        $o .= '</select></label></div><fieldset class="qm-einordnen"><legend>Gilt für <small>ohne Auswahl für alle</small></legend><input type="hidden" name="einordnen" value="1">';
        $an = $e !== null ? array_map('intval', is_array($e['bereiche'] ?? null) ? $e['bereiche'] : []) : Dokumente::bereiche($dok);
        $namen = array_column(qm_modul()->bereiche()['liste'] ?? [], 'name', 'id');
        foreach ($namen as $nr => $t) $o .= '<label class="check"><input type="checkbox" name="bereiche[]" value="' . $nr . '"' . (in_array($nr, $an, true) ? ' checked' : '') . '> ' . qm_h($t) . '</label>';
        foreach (array_diff($an, array_keys($namen)) as $nr) $o .= '<input type="hidden" name="bereiche[]" value="' . $nr . '">';      // Bereich gerade nicht bekannt: Auswahl bleibt
        $o .= '<label class="check qm-notfall-haken"><input type="checkbox" name="notfall" value="1"' . (($e !== null ? ($e['notfall'] ?? '') === '1' : (int)$dok['notfall'] === 1) ? ' checked' : '') . '> Notfall: steht auf der Notfallseite</label></fieldset><datalist id="qm-tagliste">';
        foreach (array_keys(Dokumente::alleTags()) as $t) $o .= '<option value="' . qm_h($t) . '">';
        $o .= '</datalist><div class="qm-leiste" role="toolbar" aria-label="Format">'
            . '<button type="button" data-befehl="formatBlock" data-wert="p" title="Absatz">¶</button><button type="button" data-befehl="formatBlock" data-wert="h2" title="Überschrift">H1</button>'
            . '<button type="button" data-befehl="formatBlock" data-wert="h3" title="Zwischenüberschrift">H2</button><span class="qm-trenner"></span>'
            . '<button type="button" data-befehl="bold" title="Fett (Strg+B)"><strong>F</strong></button><button type="button" data-befehl="italic" title="Kursiv (Strg+I)"><em>K</em></button>'
            . '<button type="button" data-befehl="underline" title="Unterstrichen (Strg+U)"><u>U</u></button><button type="button" data-befehl="strikeThrough" title="Durchgestrichen"><s>S</s></button><span class="qm-trenner"></span>'
            . '<button type="button" data-befehl="insertUnorderedList" title="Aufzählung">• Liste</button><button type="button" data-befehl="insertOrderedList" title="Nummerierung">1. Liste</button>'
            . '<button type="button" data-befehl="checkliste" title="Checkliste">' . self::sym('checkliste') . 'Checkliste</button><button type="button" data-befehl="tabelle" title="Tabelle einfügen">' . self::sym('tabelle') . 'Tabelle</button>'
            . '<button type="button" data-befehl="zeile" title="Tabellenzeile unter der aktuellen einfügen">+ Zeile</button><button type="button" data-befehl="spalte" title="Spalte rechts einfügen">+ Spalte</button>'
            . '<button type="button" data-befehl="bild" title="Bild einfügen (oder einfügen/ziehen)">' . self::sym('bild') . 'Bild</button><button type="button" data-befehl="link" title="Link">' . self::sym('link') . 'Link</button>'
            . '<button type="button" data-befehl="removeFormat" title="Formatierung entfernen">Format löschen</button><span class="qm-trenner"></span>'
            . '<button type="button" data-befehl="undo" title="Rückgängig (Strg+Z)">↶</button><button type="button" data-befehl="redo" title="Wiederholen">↷</button>'
            . '<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden id="qm-bilddatei"></div>'
            . '<div class="qm-text qm-editor" id="qm-editor" contenteditable="true" spellcheck="true" lang="de" aria-label="Inhalt des Dokuments">' . $inhalt . '</div>'
            . '<textarea name="inhalt" id="qm-inhalt" hidden>' . qm_h($inhalt) . '</textarea>'
            . '<label>Was wurde geändert? <small>kurz, für den Verlauf</small><input name="notiz" maxlength="300" value="' . qm_h($notiz) . '"></label>'
            . '<div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(self::u('/dokument/' . $dok['id'], ['ansicht' => $dok['entwurf'] !== null ? 'entwurf' : ''])) . '">Abbrechen</a>'
            . '<span class="muted" id="qm-status" role="status"></span></div></form>';
        return $o;
    }

    private static function aktionen(array $dok, array $v, ?array $gueltig, ?array $entwurf, bool $bearbeiten, array $personen): string {
        $id = (int)$dok['id'];
        $o = '<section class="card qm-aktionen"><h2>' . ($v['status'] === 'freigegeben' ? 'Version ' . (int)$v['nummer'] . ' · gültig' : (Dokumente::STATUS[$v['status']] ?? '') . ' · Version ' . (int)$v['nummer']) . '</h2>';
        if ($v['status'] === 'freigegeben' || $v['status'] === 'ersetzt') {
            $o .= '<p>Vidiert von ' . qm_h($v['vidiert_name']) . ' (' . qm_h($v['vidiert_kuerzel']) . ') am ' . self::d((int)$v['vidiert_am']) . '</p>';
        } else {
            $o .= '<p class="muted">Bearbeitet von ' . qm_h($v['autor_name']) . ', ' . self::d((int)$v['geaendert']) . '</p>';
        }
        if ($v['status'] === 'freigegeben' && $dok['naechste_pruefung'] !== '') $o .= '<p class="muted">Nächste Prüfung: ' . self::d($dok['naechste_pruefung']) . '</p>';
        if ($bearbeiten) return $o . '<p class="muted">Bilder lassen sich auch einfügen (Strg+V) oder in den Text ziehen.</p></section>';
        $o .= '<div class="actions">';
        if (in_array($v['status'], ['freigegeben', 'ersetzt'], true)) $o .= '<a class="button secondary" href="' . qm_h(self::u('/druck/' . $id, ['v' => $v['status'] === 'ersetzt' ? $v['id'] : ''])) . '" target="_blank" rel="noopener">Drucken / PDF</a>';
        if (self::$r['schreiben'] && (int)$dok['archiviert'] === 0 && in_array($v['status'], ['freigegeben', 'entwurf', 'pruefung'], true)) {
            $o .= '<a class="button secondary" href="' . qm_h(self::u('/dokument/' . $id, ['bearbeiten' => 1])) . '">' . ($entwurf ? 'Entwurf bearbeiten' : 'Bearbeiten') . '</a>';
        }
        $o .= '</div>';
        if ($entwurf && (int)$v['id'] === (int)$entwurf['id']) {
            $selbst = self::$r['vidieren'] && Dokumente::vierAugen() && Dokumente::hatGeschrieben($id, $entwurf, ['login' => self::$login, 'name' => self::$name]);
            // Ein grüner Knopf: wer selbst vidieren darf, sieht dort den nächsten Schritt, alle anderen beim Einreichen.
            if (self::$r['schreiben'] && $entwurf['status'] === 'entwurf') $o .= self::knopf('einreichen', [], 'Zur Prüfung einreichen', self::$r['vidieren'] && !$selbst ? 'secondary' : 'primary');
            if ($selbst) $o .= '<p class="muted">Vier-Augen-Prinzip: Sie haben an dieser Fassung geschrieben. Vidieren muss jemand anderes.</p>';
            if (self::$r['vidieren'] && !$selbst) {
                $o .= '<form method="post" class="qm-vidieren">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="vidieren"><input type="hidden" name="stand" value="' . qm_h(Dokumente::stand($dok)) . '"><label>Ihr Kürzel<input name="kuerzel" maxlength="6" required value="' . qm_h(Dokumente::kuerzel(self::$name)) . '"></label>';
                if ($gueltig && Dokumente::lesestand((int)$gueltig['id'])) $o .= '<label class="check"><input type="checkbox" name="erneut" value="1" checked> Allen erneut vorlegen, denen Version ' . (int)$gueltig['nummer'] . ' vorgelegt war</label>';
                $o .= '<button data-frage="Version ' . (int)$entwurf['nummer'] . ' vidieren? Sie gilt dann sofort' . ($gueltig ? ' und ersetzt Version ' . (int)$gueltig['nummer'] : '') . '.">Vidieren und freigeben</button></form>';
                if ($entwurf['status'] === 'pruefung') {
                    $o .= '<details class="fold"><summary><strong>Zurückweisen</strong></summary><form method="post">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="zurueckweisen"><label>Was fehlt oder ist falsch?<input name="grund" maxlength="300" required></label><button class="secondary">Zurückweisen</button></form></details>';
                }
            }
            if (self::$r['schreiben']) $o .= self::knopf('verwerfen', [], 'Entwurf verwerfen', 'danger', $gueltig ? 'Diesen Entwurf verwerfen? Die gültige Fassung bleibt.' : 'Diesen Entwurf verwerfen? Das Dokument wird gelöscht, weil es noch keine gültige Fassung hat.');
        }
        if ($gueltig && (int)$v['id'] === (int)$gueltig['id'] && (int)$dok['archiviert'] === 0) {
            if (self::$r['vorlegen']) $o .= '<details class="fold"><summary><strong>Zur Kenntnis vorlegen</strong></summary>' . self::vorlegenFormular([$id], $personen) . '</details>';
            if (self::$r['vidieren']) $o .= self::knopf('geprueft', [], 'Geprüft, bleibt unverändert gültig', 'secondary', 'Bestätigen, dass das Dokument geprüft wurde und unverändert gilt? Die nächste Prüfung wird neu berechnet.');
        }
        if (self::$r['vidieren']) $o .= (int)$dok['archiviert'] === 1 ? self::knopf('wiederherstellen', [], 'Aus dem Archiv holen', 'secondary')
            : ($gueltig ? self::knopf('archivieren', [], 'Archivieren', 'danger', 'Dokument archivieren? Es gilt dann nicht mehr und verschwindet aus dem Handbuch; Versionen und Lesebestätigungen bleiben erhalten.') : '');
        return $o . '</section>';
    }

    private static function lesestandKarte(array $gueltig): string {
        $ls = Dokumente::lesestand((int)$gueltig['id']);
        $o = '<section class="card"><h2>Lesestand Version ' . (int)$gueltig['nummer'] . '</h2>';
        if (!$ls) return $o . '<p class="muted leerstand">Noch niemandem vorgelegt.</p></section>';
        $heute = date('Y-m-d');
        $o .= '<table class="qm-klein-tabelle">';
        foreach ($ls as $l) {
            $tag = (int)$l['gelesen'] > 0 ? self::tag('gelesen ' . date('d.m.', (int)$l['gelesen']), 'ok') : ($l['frist'] !== '' && $l['frist'] < $heute ? self::tag('überfällig', 'err') : self::tag('offen' . ($l['frist'] !== '' ? ' bis ' . date('d.m.', (int)strtotime($l['frist'])) : ''), 'warn'));
            $o .= '<tr><td>' . qm_h($l['name']) . '</td><td>' . $tag . '</td></tr>';
        }
        return $o . '</table></section>';
    }

    private static function versionenKarte(array $dok, int $aktuell): string {
        $o = '<section class="card"><h2>Versionen</h2><ul class="qm-versionen">';
        foreach (Dokumente::versionen((int)$dok['id']) as $v) {
            $text = 'Version ' . (int)$v['nummer'] . ' · ' . (Dokumente::STATUS[$v['status']] ?? $v['status']) . ' · ' . ((int)$v['vidiert_am'] > 0 ? self::d((int)$v['vidiert_am']) . ' ' . $v['vidiert_kuerzel'] : self::d((int)$v['geaendert']));
            $o .= '<li>' . ((int)$v['id'] === $aktuell ? '<strong>' . qm_h($text) . '</strong>' : '<a href="' . qm_h(self::u('/dokument/' . $dok['id'], ['v' => $v['id']])) . '">' . qm_h($text) . '</a>')
                . ($v['notiz'] !== '' ? '<br><small class="muted">' . qm_h($v['notiz']) . '</small>' : '') . '</li>';
        }
        return $o . '</ul></section>';
    }

    private static function verlaufKarte(int $id): string {
        $o = '<section class="card"><details class="fold"><summary><h2>Verlauf</h2></summary><ul class="qm-versionen">';
        foreach (Dokumente::verlauf($id) as $e) $o .= '<li><small class="muted">' . date('d.m.Y H:i', (int)$e['zeit']) . ' · ' . qm_h($e['wer']) . '</small><br>' . qm_h($e['was']) . '</li>';
        return $o . '</ul></details></section>';
    }

    // ---- Neu, Import ------------------------------------------------------------------------------------------------

    public static function neu(int $ordner, string $meldung, string $geruest = ''): string {
        $baum = Dokumente::ordnerBaum();
        $namen = array_column($baum, 'id', 'name');
        $wahl = Gerueste::alle()[$geruest] ?? null;   // vorgewählt
        if ($wahl && $ordner === 0) $ordner = (int)($namen[$wahl['ordner']] ?? 0);
        $o = '<div class="qm">' . self::seitenkopf('handbuch', 'QM', 'Neues Dokument') . $meldung . '<form method="post" class="card qm-neu">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="anlegen">'
            . '<div class="qm-felder"><label>Titel<input name="titel" maxlength="150" placeholder="z. B. Blutentnahme und Probenversand" data-geruest-titel' . ($wahl ? ' value="' . qm_h($wahl['titel']) . '"' : '') . '></label><label>Ordner' . self::ordnerWahl($baum, 'ordner', $ordner ?: null, 'ohne Ordner') . '</label>'
            . '<label>Tags <small>mit Komma getrennt</small><input name="tags" maxlength="400" placeholder="z. B. Labor, Einarbeitung"' . ($wahl ? ' value="' . qm_h($wahl['tags']) . '"' : '') . '></label><label>Prüfen alle<select name="pruef_monate"><option value="12">12 Monate</option><option value="24">24 Monate</option><option value="36">36 Monate</option><option value="6">6 Monate</option><option value="0">keine Wiedervorlage</option></select></label></div>'
            . '<fieldset><legend>Beginnen mit</legend><label class="check"><input type="radio" name="geruest" value=""' . ($wahl ? '' : ' checked') . '> Leeres Dokument</label>';
        foreach (Gerueste::alle() as $k => $g) $o .= '<label class="check"><input type="radio" name="geruest" value="' . qm_h($k) . '" data-titel="' . qm_h($g['titel']) . '" data-ordner="' . (int)($namen[$g['ordner']] ?? 0) . '" data-tags="' . qm_h($g['tags']) . '"' . ($k === $geruest ? ' checked' : '') . '> Gerüst: ' . qm_h($g['titel']) . '</label>';
        return $o . '</fieldset><p class="muted">Die Gerüste sind eigene, frei verwendbare Gliederungen mit Lücken in [eckigen Klammern]. Inhalte legt die Praxis fest; gültig wird ein Dokument erst durch das Vidieren.</p><button>Anlegen und bearbeiten</button></form></div>';
    }

    public static function import(string $meldung, int $ordner = 0): string {
        $baum = Dokumente::ordnerBaum();
        $o = '<div class="qm">' . self::seitenkopf('handbuch', 'QM', 'Dokumente übernehmen') . $meldung
            . '<div class="qm-zwei"><section class="card"><h2>Word-Dateien übernehmen (z. B. QEP)</h2>'
            . '<p>Die Musterdokumente aus QEP („Qualität und Entwicklung in Praxen“ der KBV) und andere Word-Dateien (.docx) werden als <strong>Entwürfe</strong> angelegt: anpassen, dann vidieren. '
            . 'Überschriften, Listen, Tabellen, Fettdruck, Links und Bilder werden übernommen; Kopf- und Fußzeilen nicht.</p>'
            . '<ol class="steps"><li>Musterdokumente herunterladen (bei QEP im Bereich „OnlinePlus“) und das ZIP entpacken.</li><li>Unten den entpackten <strong>Ordner</strong> wählen (die Unterordner werden zu QM-Ordnern) oder einzelne Dateien bzw. ein ZIP bis 7,5 MB.</li><li>„Übernehmen“ klicken.</li></ol>'
            . '<form id="qm-import" class="qm-import"><div class="qm-felder"><label>Ablegen in' . self::ordnerWahl($baum, 'ordner', $ordner ?: null, 'oberste Ebene') . '</label><label>Tags für alle <small>mit Komma getrennt</small><input name="tags" value="QEP" maxlength="200"></label></div>'
            . '<label class="check"><input type="checkbox" name="struktur" value="1" checked> Ordnerstruktur übernehmen</label>'
            . '<label>Ganzen Ordner wählen<input type="file" name="ordnerwahl" webkitdirectory multiple></label><label class="ablage-feld" data-ablage>oder einzelne Dateien wählen bzw. hierher ziehen (.docx, .zip)<input type="file" name="dateien" multiple accept=".docx,.zip,application/zip,application/vnd.openxmlformats-officedocument.wordprocessingml.document"></label>'
            . '<button id="qm-import-los">Übernehmen</button> <span class="muted" id="qm-import-stand" role="status"></span></form><ul class="qm-ergebnis" id="qm-import-ergebnis"></ul></section>'
            . '<section class="card"><h2>Aus Confluence (Atlassian) übernehmen</h2>'
            . '<p>Ein ganzer Bereich aus Confluence wird übernommen: jede Seite ein Dokument (als <strong>Entwurf</strong>), Seiten mit Unterseiten werden Ordner. '
            . 'Überschriften, Listen, Tabellen, Info-Kästen, Aufgabenlisten, Bilder und Links zwischen den Seiten bleiben erhalten. Angehängte Dateien (PDF, Word) nicht.</p>'
            . '<ol class="steps"><li>In Confluence den Bereich öffnen, dann <strong>Bereichseinstellungen → Bereich exportieren</strong> (je nach Fassung unter „Bereich verwalten“).</li>'
            . '<li><strong>HTML</strong> wählen, „Normaler Export“, exportieren und das ZIP herunterladen (nicht entpacken).</li>'
            . '<li>Im linken Kasten bei „oder einzelne Dateien“ das ZIP wählen (bis 500 MB) und „Übernehmen“ klicken. Ein zweites Mal übernommene Seiten werden übersprungen.</li></ol></section>'
            . '<section class="card"><h2>Woher bekomme ich Muster?</h2><ul class="qm-quellen">';
        foreach (Gerueste::QUELLEN as $q) $o .= '<li><a href="' . qm_h($q['url']) . '" target="_blank" rel="noopener noreferrer">' . qm_h($q['titel']) . '</a><br><small class="muted">' . qm_h($q['hinweis']) . '</small></li>';
        return $o . '</ul><p class="muted">Frei verwendbare Vorlagen unter offener Lizenz gibt es für Arztpraxen kaum. Die Muster der KBV und der KVen dürfen Praxen für sich nutzen und anpassen; '
            . 'das Modul liefert sie deshalb nicht mit, sondern übernimmt die Dateien, die die Praxis selbst herunterlädt. Eigene Gerüste liegen unter „Neues Dokument“.</p>'
            . '<p class="muted">Bitte keine Patientendaten in QM-Dokumente schreiben.</p></section></div></div>';
    }

    // ---- Druck ------------------------------------------------------------------------------------------------------

    public static function druck(array $dok, array $v, array $praxis): string {
        $ordner = $dok['ordner'] !== null ? Dokumente::ordner((int)$dok['ordner']) : null;
        $base = qm_basis();
        $css = '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/druck.css'), 0, 8);
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . qm_h($dok['titel']) . '</title>'
            . '<link rel="stylesheet" href="' . qm_h($base) . '/assets/druck.css' . $css . '"><script src="' . qm_h($base) . '/assets/qm.js" defer></script></head><body class="qm-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken oder als PDF speichern</button></p>'
            . '<table class="kopf"><tr><td rowspan="2" class="praxis">' . qm_h((string)($praxis['name'] ?? '')) . '<br><small>QM-Handbuch' . ($ordner ? ' · ' . qm_h($ordner['name']) : '') . '</small></td>'
            . '<td>Version ' . (int)$v['nummer'] . '</td><td>Freigabe: ' . qm_h($v['vidiert_kuerzel']) . ' am ' . self::d((int)$v['vidiert_am']) . '</td></tr>'
            . '<tr><td>' . ($v['status'] === 'freigegeben' ? 'gültig' : 'ersetzt, nicht mehr gültig') . '</td><td>' . ($dok['naechste_pruefung'] !== '' && $v['status'] === 'freigegeben' ? 'Nächste Prüfung: ' . self::d($dok['naechste_pruefung']) : '') . '</td></tr></table>'
            . '<h1>' . qm_h($dok['titel']) . '</h1><article class="qm-text">' . $v['inhalt'] . '</article>'
            . '<p class="fuss">Ausdruck vom ' . date('d.m.Y') . '. Gültig ist nur die aktuelle Fassung im QM-Handbuch.</p></body></html>';
    }
}
