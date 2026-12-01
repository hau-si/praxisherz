<?php
declare(strict_types=1);
namespace KienzleTasks;

/**
 * HTML des Moduls im Rahmen von Praxisherz (Karten, Knöpfe, Tags aus core.css; docs/MODUL-GESTALTUNG.md).
 * Start = „Meine Aufgaben“ (Entwurf A), Team = Tafel je Arbeitsplatz (aus Entwurf B), Gerätebuch, Verlauf, Listen (Pflege).
 */
final class Ansicht {
    public const MELDUNGEN = [
        'platz' => 'Arbeitsplatz für heute gespeichert.', 'aufgabe' => 'Aufgabe gespeichert.', 'aufgabe-weg' => 'Aufgabe gelöscht. Der Verlauf bleibt erhalten.',
        'platz-neu' => 'Arbeitsplatz gespeichert.', 'platz-weg' => 'Arbeitsplatz gelöscht.', 'funktion' => 'Funktion gespeichert.', 'funktion-weg' => 'Funktion gelöscht.',
        'plan' => 'Wochenplan gespeichert.', 'geraet' => 'Gerät gespeichert.', 'geraet-weg' => 'Gerät aus dem Gerätebuch genommen.', 'wartung' => 'Wartung eingetragen, die nächste Fälligkeit ist berechnet.',
        'abweichung' => 'Eingetragen. Der Wert liegt außerhalb des Sollbereichs; die Praxisleitung sieht das im Überblick.',
        'abweichung-mail' => 'Eingetragen. Der Wert liegt außerhalb des Sollbereichs; die Praxisleitung wurde per E-Mail benachrichtigt.',
        'notiz' => 'Notiz gespeichert.', 'meldung' => 'Benachrichtigung gespeichert.',
        'pin' => 'Notiz angepinnt.', 'pin-weg' => 'Notiz abgehakt.', 'dok-weg' => 'Dokument gelöscht.', 'dok' => 'Dokument gespeichert.',
        'muster' => 'Mustervorlage übernommen. Die Aufgaben stehen unten in der Liste und lassen sich dort anpassen.',
        'muster-da' => 'Alle Aufgaben dieser Mustervorlage gibt es dort schon.',
    ];
    /** Pfad → [Knopftext, Seitentitel, Symbol, nötiges Recht]; „Listen“ (Pflege) steht zuletzt. */
    public const SEITEN = ['/' => ['Start', 'Meine Aufgaben', 'haus', 'abhaken'], '/team' => ['Team', 'Team', 'team', 'abhaken'], '/geraete' => ['Gerätebuch', 'Gerätebuch', 'geraet', 'abhaken'],
        '/verlauf' => ['Verlauf', 'Verlauf', 'uhr', 'abhaken'], '/listen' => ['Listen', 'Listen', 'liste', 'listen']];
    private const SYMBOLE = [
        'haus' => '<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>',
        'team' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2"/><path d="M17 14c2 0 4 1 4 4"/>',
        'geraet' => '<path d="M14.5 6.5a4 4 0 005 5L11 20a2.1 2.1 0 01-3-3z"/><path d="M14.5 6.5L17 4"/>',
        'uhr' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'liste' => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'muell' => '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/>',
        'pdf' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
        'qr' => '<rect x="4" y="4" width="6" height="6"/><rect x="14" y="4" width="6" height="6"/><rect x="4" y="14" width="6" height="6"/><path d="M14 14h2v2h-2zM18 18h2v2h-2zM18 14h2M14 18h2"/>',
        'notiz' => '<path d="M4 5h16v11H9l-5 4z"/>',
        'haken' => '<path d="M5 12l5 5 9-10"/>',
        'stift' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
    ];

    /** @var array{abhaken:bool,listen:bool,geraete:bool} */
    public static array $r = ['abhaken' => true, 'listen' => false, 'geraete' => false];
    public static string $csrf = '';
    public static string $login = '';
    public static string $name = '';
    /** Aufgabe, deren Feld für Messwert/Notiz aufgeklappt ist (?offen=<id>), und der zuvor eingetippte Wert nach einer Fehlermeldung. */
    public static int $offen = 0;
    public static string $wertVor = '';
    /** Kann die Basis E-Mails für dieses Modul verschicken (Verbindung „nachrichten“)? */
    public static bool $mailBereit = false;

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="kienzle-csrf" content="' . tk_h($csrf) . '"><link rel="stylesheet" href="' . tk_h($base) . '/assets/tasks.css' . $v('tasks.css') . '">'
            . '<script src="' . tk_h($base) . '/assets/tasks.js' . $v('tasks.js') . '" defer></script>';
    }

    private static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0 && $w !== false);
        return tk_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }

    private static function ico(string $name): string {
        return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . self::SYMBOLE[$name] . '</svg>';
    }

    private static function csrfFeld(): string { return '<input type="hidden" name="kienzle-csrf" value="' . tk_h(self::$csrf) . '">'; }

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
    private static function d(string $t): string { return $t === '' ? '' : date('d.m.Y', (int)strtotime($t)); }

    public static function meldung(?string $ok, ?string $fehler): string {
        if ($fehler !== null && $fehler !== '') return '<p class="error" role="alert">' . tk_h($fehler) . '</p>';
        return $ok !== null && isset(self::MELDUNGEN[$ok]) ? '<p class="notice" role="status">' . tk_h(self::MELDUNGEN[$ok]) . '</p>' : '';
    }

    /** Seitenkopf: links Modulname und Seitentitel, rechts auf jeder Seite dieselbe Knopfleiste. $zaehler: Pfad → Zahl. */
    public static function kopfzeile(string $route, array $zaehler = [], string $titel = ''): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Aufgaben</p><h1>' . tk_h($titel !== '' ? $titel : self::SEITEN[$route][1]) . '</h1></div><nav class="start-tools" aria-label="Aufgaben">';
        foreach (self::SEITEN as $pfad => [$text, , $symbol, $recht]) {
            if (!self::$r[$recht]) continue;
            $n = (int)($zaehler[$pfad] ?? 0);
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . tk_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . tk_h($text)
                . ($n > 0 ? '<span class="zaehler">' . $n . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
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
        $o = '<li id="a' . $id . '" class="' . trim(($e ? 'fertig' : '') . ($auf ? ' auf' : '')) . '">';
        if (!$e && $mess) $o .= $panelLink('tk-box', 'Messwert eintragen', '');
        else {
            $o .= self::form($e ? 'zurueck' : 'abhaken', ['aufgabe' => $id], 'tk-haken', $zurueck . '#a' . $id)
                . '<button class="tk-box' . ($e ? ' an' : '') . '" aria-pressed="' . ($e ? 'true' : 'false') . '" title="' . ($e ? 'Haken zurücknehmen' : 'Abhaken') . '" aria-label="' . tk_h(($e ? 'Haken zurücknehmen: ' : 'Abhaken: ') . $a['titel']) . '">'
                . ($e ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>' : '') . '</button></form>';
        }
        $o .= '<span class="tk-text"><strong>' . tk_h((string)$a['titel']) . '</strong><small>' . tk_h(implode(' · ', $klein))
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
        $mein = Aufgaben::anstehend(['platz' => Aufgaben::platzVon(self::$login)['platz'], 'funktionen' => Aufgaben::funktionenVon(self::$login, $gruppen)]);
        return ['/' => Aufgaben::stand($mein)['offen'], '/geraete' => Geraete::zaehlung()['ueberfaellig']];
    }

    // ---- Start: Meine Aufgaben --------------------------------------------------------------------------------------

    /** @param list<string> $gruppen Gruppen der angemeldeten Person in der Basis */
    public static function start(string $meldung, array $gruppen): string {
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $funktionen = array_column(Aufgaben::funktionen(), 'name', 'id');
        $pv = Aufgaben::platzVon(self::$login);
        $fids = Aufgaben::funktionenVon(self::$login, $gruppen);
        $mein = Aufgaben::anstehend(['platz' => $pv['platz'], 'funktionen' => $fids]);
        $stand = Aufgaben::stand($mein);
        $hier = self::u('/');
        $o = '<div class="tk">' . self::kopfzeile('/', self::zaehler($gruppen)) . $meldung;

        $o .= '<section class="card tk-platz"><div class="tk-platzwahl"><span class="muted">Heute bin ich:</span>';
        if (!$plaetze) $o .= ' <span class="muted">Es sind noch keine Arbeitsplätze angelegt.</span>';
        foreach ($plaetze as $id => $name) {
            $o .= self::form('platz', ['platz' => $id], 'inline') . '<button class="small ' . ($pv['platz'] === (int)$id ? 'primary' : 'secondary') . '"' . ($pv['platz'] === (int)$id ? ' aria-pressed="true"' : ' aria-pressed="false"') . '>' . tk_h($name) . '</button></form>';
        }
        if ($pv['quelle'] === 'plan') $o .= ' ' . self::tag('laut Wochenplan');
        if ($pv['quelle'] === 'wahl') $o .= self::form('platz', ['platz' => 0], 'inline') . '<button class="link" title="Eigene Wahl für heute zurücknehmen; es gilt wieder der Wochenplan.">Wahl zurücknehmen</button></form>';
        $o .= '</div>';
        if ($fids) $o .= '<p class="tk-funktionen"><span class="muted">Meine Funktionen:</span> ' . implode(' ', array_map(fn($f) => self::tag($funktionen[$f] ?? ''), $fids)) . '</p>';
        if ($stand['gesamt'] > 0) $o .= self::balken($stand['gesamt'] - $stand['offen'], $stand['gesamt']) . '<p class="muted tk-klein">' . ($stand['gesamt'] - $stand['offen']) . ' von ' . $stand['gesamt'] . ' Aufgaben für heute und diese Woche erledigt.</p>';
        $o .= '</section>';

        $pins = $pv['platz'] > 0 ? (Notizen::offen()[$pv['platz']] ?? []) : [];
        if ($pins) {
            $o .= '<section class="card tk-meinepins"><h2>Notizen an meinem Arbeitsplatz ' . self::tag((string)count($pins), 'warn') . ' <a class="tk-klein" href="' . tk_h(self::u('/team')) . '#pinnwand">zur Pinnwand</a></h2>';
            foreach ($pins as $x) $o .= self::pin($x, $hier);
            $o .= '</section>';
        }
        if (!$mein) {
            $o .= '<section class="card"><h2>Heute</h2><p class="muted">' . ($pv['platz'] === 0 && $plaetze ? 'Bitte oben den Arbeitsplatz für heute wählen, dann erscheinen hier die Aufgaben.' : 'Für heute steht nichts an. ✓') . '</p></section>';
        }
        foreach (['heute' => 'Heute', 'woche' => 'Diese Woche', 'spaeter' => 'Diesen Monat und später'] as $g => $titel) {
            $teil = array_values(array_filter($mein, fn($a) => $a['gruppe'] === $g));
            if (!$teil) continue;
            $offen = count(array_filter($teil, fn($a) => !$a['erledigt']));
            $o .= '<section class="card"><h2>' . $titel . ' ' . ($offen > 0 ? self::tag($offen . ' offen', 'warn') : self::tag('✓ erledigt', 'ok')) . '</h2><ul class="tk-liste">';
            foreach ($teil as $a) $o .= self::zeile($a, self::zielText($a, $plaetze, $funktionen), $hier);
            $o .= '</ul></section>';
        }
        if ($pv['platz'] === 0 && $plaetze && $mein) $o .= '<p class="muted">Ohne Arbeitsplatz erscheinen nur Aufgaben für alle und für Ihre Funktionen.</p>';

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
        $o = '<div class="tk" data-neuladen="60">' . self::kopfzeile('/team', self::zaehler($gruppen)) . $meldung;
        $spalte = static function (string $titel, array $teil, string $wer) use ($hier): string {
            $fertig = count(array_filter($teil, fn($a) => $a['erledigt']));
            $s = '<section class="card tk-spalte"><h2><span>' . tk_h($titel) . '</span>' . ($teil ? self::tag($fertig . '/' . count($teil), $fertig === count($teil) ? 'ok' : 'warn') : '') . '</h2>'
                . '<p class="muted tk-klein">' . ($wer !== '' ? tk_h($wer) : 'heute niemand eingetragen') . '</p>';
            if (!$teil) return $s . '<p class="muted">Keine Aufgaben.</p></section>';
            $s .= self::balken($fertig, count($teil)) . '<ul class="tk-liste eng">';
            foreach ($teil as $a) $s .= self::zeile($a, '', $hier);
            return $s . '</ul></section>';
        };
        $plaetze = Aufgaben::plaetze();
        $o .= self::pinnwand($plaetze, Notizen::offen(), $hier);
        $o .= '<h2 class="tk-abschnitt">Arbeitsplätze heute</h2><div class="tk-tafel">';
        foreach ($plaetze as $p) {
            $o .= $spalte($p['name'], array_values(array_filter($alle, fn($a) => $a['art'] === 'platz' && (int)$a['ziel'] === (int)$p['id'])), implode(', ', $besetzung[(int)$p['id']] ?? []));
        }
        if (!$plaetze) $o .= '<p class="muted">Es sind noch keine Arbeitsplätze angelegt.</p>';
        $o .= '</div>';
        $rest = '';
        $fuerAlle = array_values(array_filter($alle, fn($a) => $a['art'] === 'alle'));
        if ($fuerAlle) $rest .= $spalte('Alle', $fuerAlle, 'gilt für das ganze Team');
        foreach (Aufgaben::funktionen() as $f) {
            $teil = array_values(array_filter($alle, fn($a) => $a['art'] === 'funktion' && (int)$a['ziel'] === (int)$f['id']));
            $namen = array_column(array_filter($personen, fn($p) => in_array($p['login'], $f['personen'], true) || ($f['gruppe'] !== '' && in_array($f['gruppe'], $p['gruppen'], true))), 'name');
            if ($teil) $rest .= $spalte($f['name'], $teil, $namen ? implode(', ', $namen) : 'noch niemandem zugeordnet');
        }
        if ($rest !== '') $o .= '<h2 class="tk-abschnitt">Funktionen</h2><div class="tk-tafel">' . $rest . '</div>';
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
            $o .= '<section class="card tk-spalte"><h2><span>' . tk_h($p['name']) . '</span>' . ($teil ? self::tag((string)count($teil), 'warn') : '') . '</h2>';
            foreach ($teil as $x) $o .= self::pin($x, $zurueck . '#pinnwand');
            if (!$teil) $o .= '<p class="muted tk-klein">Keine Notizen.</p>';
            $o .= '<details class="tk-pinneu"><summary>+ Notiz</summary>' . self::form('notiz-neu', ['platz' => (int)$p['id']], '', $zurueck . '#pinnwand')
                . '<label><span class="tk-unsichtbar">Notiz für ' . tk_h($p['name']) . '</span><textarea name="text" rows="2" maxlength="300" required placeholder="Was soll die nächste Person wissen?"></textarea></label>'
                . '<p class="actions"><button class="small">Anpinnen</button> <small class="muted">Keine Patientennamen – Kürzel genügen.</small></p></form></details></section>';
        }
        return $o . '</div>';
    }

    // ---- Gerätebuch -------------------------------------------------------------------------------------------------

    private static function feld(string $label, string $name, string $wert, string $typ = 'text', string $extra = ''): string {
        return '<label>' . tk_h($label) . '<input type="' . $typ . '" name="' . $name . '" value="' . tk_h($wert) . '"' . $extra . '></label>';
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
            . self::feld('QM-Dokument (Nummer aus der Adresse /qm/dokument/…, freiwillig)', 'qm_dok', (int)($g['qm_dok'] ?? 0) > 0 ? (string)(int)$g['qm_dok'] : '', 'number', ' min="1"') . '</div>'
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
            . '<span class="tk-fuell"></span><a class="button secondary small mit-icon" href="' . tk_h(tk_basis() . '/geraete/etikett/' . $id) . '" target="_blank" rel="noopener">' . self::ico('qr') . 'Etikett drucken</a></div>'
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
            if (!$dok) $o .= '<li class="muted">Noch keine Dokumente. ' . ($darf ? 'Bedienungsanleitung, Prüfprotokoll oder Einweisungsnachweis als PDF ablegen.' : '') . '</li>';
            $o .= '</ul>';
            if ($darf) $o .= '<div class="tk-ablage" data-hochladen="' . tk_h(tk_basis() . '/geraete/hochladen?geraet=' . $id) . '" data-weiter="' . tk_h($hier) . '" tabindex="0" role="button">' . self::ico('pdf')
                . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB)</small><input type="file" accept="application/pdf,.pdf" hidden><p class="tk-ablage-stand" role="status" hidden></p></div>';
        } else {
            if ($darf) $o .= '<h3>Wartung eintragen</h3>' . self::form('wartung', ['id' => $id], 'tk-form', $hier) . '<div class="tk-felder">'
                . self::feld('Datum', 'datum', date('Y-m-d'), 'date', ' required') . self::feld('Notiz (z. B. Prüfer, Ergebnis)', 'notiz', '', 'text', ' maxlength="300"') . '</div><p class="actions"><button class="primary">Wartung eintragen</button></p></form>';
            if ($w) {
                $o .= '<h3>Bisherige Wartungen</h3><table><tr><th>Datum</th><th>Notiz</th><th>Eingetragen von</th></tr>';
                foreach ($w as $z) $o .= '<tr><td>' . self::d($z['datum']) . '</td><td>' . tk_h($z['notiz']) . '</td><td>' . tk_h($z['name']) . '</td></tr>';
                $o .= '</table>';
            } else $o .= '<p class="muted">Noch keine Wartung eingetragen.</p>';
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
        $o .= '<section class="card"><h2>Geräte</h2>';
        if (!$liste) $o .= '<p class="muted">Noch keine Geräte eingetragen.' . ($darf ? ' Unten das erste Gerät hinzufügen.' : '') . '</p>';
        else {
            $o .= '<div class="tk-breit"><table class="tk-geraete"><tr><th>Gerät</th><th>Intervall</th><th>Nächste Fälligkeit</th><th>Ansprechpartner</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
            foreach ($liste as $x) {
                $kontakt = array_filter([(string)$x['kontakt'], (string)$x['telefon']], fn($t) => $t !== '');
                $o .= '<tr><td><strong>' . tk_h($x['name']) . '</strong><br><small>' . tk_h(implode(' · ', array_filter([(string)$x['standort'], $x['seriennr'] !== '' ? 'SN ' . $x['seriennr'] : ''], fn($t) => $t !== ''))) . '</small>'
                    . ((int)$x['qm_dok'] > 0 ? '<br><small><a href="/qm/dokument/' . (int)$x['qm_dok'] . '">QM-Dokument</a></small>' : '') . '</td>'
                    . '<td>' . ((int)$x['monate'] > 0 ? ((int)$x['monate'] % 12 === 0 ? ((int)$x['monate'] === 12 ? 'jährlich' : 'alle ' . intdiv((int)$x['monate'], 12) . ' Jahre') : 'alle ' . (int)$x['monate'] . ' Monate') : '–')
                    . ($x['art'] !== '' ? '<br><small>' . tk_h($x['art']) . '</small>' : '') . '</td>'
                    . '<td>' . ($x['naechste'] !== '' ? self::d($x['naechste']) . ' ' : '') . self::tag($x['stufe_text'], $x['stufe']) . ($x['letzte'] !== '' ? '<br><small>zuletzt ' . self::d($x['letzte']) . '</small>' : '') . '</td>'
                    . '<td>' . tk_h($x['firma']) . ($kontakt ? '<br><small>' . tk_h(implode(' · ', $kontakt)) . '</small>' : '')
                    . ($x['email'] !== '' ? '<br><small><a href="mailto:' . tk_h($x['email']) . '">' . tk_h($x['email']) . '</a></small>' : '') . '</td>';
                if ($darf) $o .= '<td class="tk-rechts"><a class="button primary small mit-icon" href="' . tk_h(self::u('/geraete', ['geraet' => $x['id']])) . '">' . self::ico('stift') . 'Öffnen</a></td>';
                else $o .= '<td class="tk-rechts"><a class="button secondary small" href="' . tk_h(self::u('/geraete', ['geraet' => $x['id'], 'reiter' => 'dokumente'])) . '">Akte</a></td>';
                $o .= '</tr>';
            }
            $o .= '</table></div>';
        }
        $o .= '</section>';
        if ($darf) $o .= '<section class="card"><details class="fold"' . (!$liste ? ' open' : '') . '><summary><h2>Gerät hinzufügen</h2></summary>' . self::geraetFormular(null) . '</details></section>';
        return $o . '</div>';
    }

    // ---- Verlauf ----------------------------------------------------------------------------------------------------

    public static function verlauf(array $get, array $gruppen): string {
        $tage = in_array((int)($get['tage'] ?? 30), [7, 30, 90, 365], true) ? (int)($get['tage'] ?? 30) : 30;
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $funktionen = array_column(Aufgaben::funktionen(), 'name', 'id');
        $o = '<div class="tk">' . self::kopfzeile('/verlauf', self::zaehler($gruppen)) . '<p class="tk-filter">';
        foreach ([7 => '7 Tage', 30 => '30 Tage', 90 => '90 Tage', 365 => '1 Jahr'] as $n => $text) {
            $o .= '<a class="button small ' . ($n === $tage ? 'primary' : 'secondary') . '" href="' . tk_h(self::u('/verlauf', ['tage' => $n])) . '"' . ($n === $tage ? ' aria-current="true"' : '') . '>' . $text . '</a> ';
        }
        $o .= '</p>';
        // Versäumtes zuerst (Rotes oben): abgelaufene Zeiträume ohne Haken; die Quote je Arbeitsplatz/Funktion sieht die Praxisleitung.
        $v = Aufgaben::versaeumt($tage);
        $o .= '<section class="card" id="versaeumt"><h2>Nicht erledigt ' . ($v['liste'] ? self::tag((string)count($v['liste']), 'err') : self::tag('✓ nichts versäumt', 'ok')) . '</h2>';
        if (!$v['liste']) $o .= '<p class="muted">In diesem Zeitraum wurde jede fällige Aufgabe abgehakt.</p>';
        else {
            $o .= '<div class="tk-breit"><table><tr><th>Fällig bis</th><th>Aufgabe</th><th>Gilt für</th><th>Intervall</th></tr>';
            foreach (array_slice($v['liste'], 0, 200) as $z) {
                $o .= '<tr><td>' . self::d($z['zeitraum']['bis']) . '</td><td>' . tk_h($z['titel']) . '</td><td>' . tk_h(self::zielText($z, $plaetze, $funktionen)) . '</td><td>' . tk_h(Aufgaben::intervallText($z)) . '</td></tr>';
            }
            $o .= '</table></div>' . (count($v['liste']) > 200 ? '<p class="muted">Gezeigt sind die letzten 200 von ' . count($v['liste']) . '.</p>' : '');
        }
        $o .= '</section>';
        if (self::$r['listen'] && $v['quoten']) {
            $o .= '<section class="card"><h2>Erledigt je Arbeitsplatz und Funktion</h2><div class="tk-breit"><table class="tk-quote"><tr><th>Gilt für</th><th>Erledigt</th><th>Anteil</th></tr>';
            foreach ($v['quoten'] as $q) {
                $pz = (int)round(100 * $q['erledigt'] / max(1, $q['faellig']));
                $o .= '<tr><td>' . tk_h(self::zielText($q, $plaetze, $funktionen)) . '</td><td>' . $q['erledigt'] . ' von ' . $q['faellig'] . '</td><td>' . self::balken($q['erledigt'], $q['faellig']) . ' '
                    . self::tag($pz . ' %', $pz >= 90 ? 'ok' : ($pz >= 60 ? 'warn' : 'err')) . '</td></tr>';
            }
            $o .= '</table></div></section>';
        }
        $reihen = Aufgaben::messreihen(7);
        if ($reihen) {
            $o .= '<section class="card" id="messwerte"><h2>Messwerte</h2><div class="tk-breit"><table><tr><th>Aufgabe</th><th>Soll</th><th>Letzte Werte (neueste rechts)</th></tr>';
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
            $o .= '<div class="tk-breit"><table><tr><th>Wann</th><th>Aufgabe</th><th>Gilt für</th><th>Wert</th><th>Notiz</th><th>Wer</th></tr>';
            foreach ($haken as $z) {
                $o .= '<tr><td>' . date('d.m.Y H:i', (int)$z['zeit']) . '</td><td>' . tk_h($z['titel']) . ((int)$z['aktiv'] === 0 ? ' ' . self::tag('gelöscht') : '') . '</td><td>' . tk_h(self::zielText($z, $plaetze, $funktionen))
                    . '</td><td>' . ($z['wert'] !== null ? '<span class="tk-wert' . ((int)$z['abweichung'] === 1 ? ' rot' : '') . '">' . tk_h(Aufgaben::zahlText((float)$z['wert']) . ((string)$z['einheit'] !== '' ? ' ' . $z['einheit'] : '')) . '</span>'
                        . ((int)$z['abweichung'] === 1 ? ' ' . self::tag('außerhalb', 'err') : '') : '') . '</td><td>' . tk_h((string)$z['notiz']) . '</td><td>' . tk_h($z['name']) . '</td></tr>';
            }
            $o .= '</table></div>';
        }
        $o .= '</section><section class="card"><h2>Wartungen</h2>';
        $w = Geraete::verlauf(max($tage, 365));
        if (!$w) $o .= '<p class="muted">Noch keine Wartung eingetragen.</p>';
        else {
            $o .= '<div class="tk-breit"><table><tr><th>Datum</th><th>Gerät</th><th>Notiz</th><th>Eingetragen von</th></tr>';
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

    private static function aufgabeFormular(?array $a, array $plaetze, array $funktionen): string {
        $ziel = $a ? ($a['art'] === 'alle' ? 'alle' : $a['art'] . ':' . (int)$a['ziel']) : '';
        $iv = (string)($a['intervall'] ?? 'tag');
        $o = self::form('aufgabe-speichern', ['id' => (int)($a['id'] ?? 0)], 'tk-form', self::u('/listen')) . '<div class="tk-felder">'
            . self::feld('Aufgabe', 'titel', (string)($a['titel'] ?? ''), 'text', ' maxlength="120" required')
            . self::feld('Hinweis (freiwillig, z. B. „bis 11:30“)', 'hinweis', (string)($a['hinweis'] ?? ''), 'text', ' maxlength="200"')
            . '<label>Gilt für<select name="ziel" required><option value="">bitte wählen</option><option value="alle"' . ($ziel === 'alle' ? ' selected' : '') . '>Alle</option><optgroup label="Arbeitsplatz">';
        foreach ($plaetze as $id => $n) $o .= '<option value="platz:' . (int)$id . '"' . ($ziel === 'platz:' . $id ? ' selected' : '') . '>' . tk_h($n) . '</option>';
        $o .= '</optgroup><optgroup label="Funktion">';
        foreach ($funktionen as $id => $n) $o .= '<option value="funktion:' . (int)$id . '"' . ($ziel === 'funktion:' . $id ? ' selected' : '') . '>' . tk_h($n) . '</option>';
        $o .= '</optgroup></select></label><label>Intervall<select name="intervall" data-intervall>';
        foreach (Aufgaben::INTERVALLE as $k => $n) $o .= '<option value="' . $k . '"' . ($iv === $k ? ' selected' : '') . '>' . tk_h($n) . '</option>';
        $o .= '</select></label>'
            . '<label data-nur="tage">Alle wie viele Tage?<input type="number" name="n" min="2" max="730" value="' . (int)(($a['n'] ?? 0) ?: 14) . '"></label>'
            . '<label data-nur="tage">Beginn<input type="date" name="start" value="' . tk_h((string)(($a['start'] ?? '') ?: date('Y-m-d'))) . '"></label>'
            . '<label data-nur="einmal">Fällig am<input type="date" name="faellig" value="' . tk_h((string)(($a['start'] ?? '') ?: date('Y-m-d'))) . '"></label>'
            . self::faelligFelder($a)
            . self::feld('QM-Dokument (Nummer aus der Adresse /qm/dokument/…, freiwillig)', 'qm_dok', (int)($a['qm_dok'] ?? 0) > 0 ? (string)(int)$a['qm_dok'] : '', 'number', ' min="1"') . '</div>'
            . '<fieldset class="tk-tage"><legend>Beim Abhaken</legend><label class="check"><input type="checkbox" name="mess" value="1" data-mess' . ((int)($a['mess'] ?? 0) === 1 ? ' checked' : '') . '> Messwert eintragen (z. B. Temperatur)</label></fieldset>'
            . '<div class="tk-felder tk-messfelder" data-mit-mess>' . self::feld('Einheit (z. B. °C)', 'einheit', (string)($a['einheit'] ?? ''), 'text', ' maxlength="12"')
            . self::feld('Sollbereich von (freiwillig)', 'soll_min', isset($a['soll_min']) && $a['soll_min'] !== null ? Aufgaben::zahlText((float)$a['soll_min']) : '', 'text', ' inputmode="decimal" maxlength="12"')
            . self::feld('Sollbereich bis (freiwillig)', 'soll_max', isset($a['soll_max']) && $a['soll_max'] !== null ? Aufgaben::zahlText((float)$a['soll_max']) : '', 'text', ' inputmode="decimal" maxlength="12"') . '</div>'
            . '<fieldset class="tk-tage" data-nur="tag"><legend>An diesen Wochentagen</legend>';
        foreach (Aufgaben::TAGE as $t => $n) $o .= '<label class="check"><input type="checkbox" name="wochentage[]" value="' . $t . '"' . (str_contains((string)($a['wochentage'] ?? '12345'), (string)$t) ? ' checked' : '') . '> ' . $n . '</label>';
        return $o . '</fieldset><p class="actions"><button class="primary">' . ($a ? 'Speichern' : 'Aufgabe anlegen') . '</button>'
            . ($a ? ' <a class="button secondary" href="' . tk_h(self::u('/listen')) . '">Abbrechen</a>' : '') . '</p></form>';
    }

    /** Mustervorlagen zum Übernehmen (zugeklappt, damit die Seite kurz bleibt). */
    private static function muster(array $plaetze, array $funktionen): string {
        $wahl = '<option value="">bitte wählen</option><option value="alle">Alle</option><optgroup label="Arbeitsplatz">';
        foreach ($plaetze as $id => $n) $wahl .= '<option value="platz:' . (int)$id . '">' . tk_h($n) . '</option>';
        $wahl .= '</optgroup><optgroup label="Funktion">';
        foreach ($funktionen as $id => $n) $wahl .= '<option value="funktion:' . (int)$id . '">' . tk_h($n) . '</option>';
        $wahl .= '</optgroup>';
        $o = '<section class="card" id="muster"><details class="fold tk-innen"><summary>Mustervorlagen <span class="muted">· fertige Listen zum Übernehmen und Anpassen</span></summary>'
            . '<p class="muted">Vorschläge für den Anfang, keine vollständige Pflichtenliste: Bitte prüfen, was für Ihre Praxis gilt. Aufgaben, die es am gewählten Ort schon gibt, werden nicht doppelt angelegt.</p><div class="tk-muster">';
        foreach (Muster::VORLAGEN as $k => $v) {
            $o .= '<div class="tk-musterkarte"><h3>' . tk_h($v['name']) . '</h3><ul>';
            foreach ($v['aufgaben'] as $m) $o .= '<li>' . tk_h($m[0]) . ' <small class="muted">' . tk_h(Aufgaben::INTERVALLE[$m[1]] . (isset($m[3]) ? ', Messwert ' . $m[3][1] . ' bis ' . $m[3][2] . ' ' . $m[3][0] : '')) . '</small></li>';
            $o .= '</ul>' . self::form('muster', ['vorlage' => $k], 'tk-musterform', self::u('/listen')) . '<label>Übernehmen für<select name="ziel" required>' . $wahl . '</select></label><button class="secondary">Übernehmen</button></form></div>';
        }
        return $o . '</div></details></section>';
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
        if (!$gruppen) $o .= '<p>Noch keine Aufgaben angelegt.</p>';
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
    public static function listen(string $meldung, array $get, array $personen, array $gruppen): string {
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $fl = Aufgaben::funktionen();
        $funktionen = array_column($fl, 'name', 'id');
        $hier = self::u('/listen');
        $o = '<div class="tk">' . self::kopfzeile('/listen', self::zaehler($gruppen)) . $meldung;

        $a = (int)($get['aufgabe'] ?? 0) > 0 ? Aufgaben::aufgabe((int)$get['aufgabe']) : null;
        $o .= '<section class="card" id="aufgaben"><h2>' . ($a ? 'Aufgabe bearbeiten' : 'Neue Aufgabe') . '</h2>' . self::aufgabeFormular($a, $plaetze, $funktionen) . '</section>';

        $o .= self::muster($plaetze, $funktionen);

        $o .= '<section class="card"><div class="tk-kartenkopf"><h2>Aufgaben</h2><a class="button secondary small" href="' . tk_h(self::u('/druck')) . '" target="_blank" rel="noopener">Listen drucken</a></div>';
        $liste = Aufgaben::liste();
        if (!$liste) $o .= '<p class="muted">Noch keine Aufgaben. Oben die erste anlegen, z. B. „Kühlschrank-Temperatur ablesen“ für den Arbeitsplatz Labor, täglich.</p>';
        $gruppe = null;
        $einmal = Aufgaben::einmaligeErledigt();
        foreach ($liste as $x) {
            $g = self::zielText($x, $plaetze, $funktionen);
            if ($g !== $gruppe) {
                if ($gruppe !== null) $o .= '</table></div>';
                $o .= '<h3>' . tk_h($g) . ' <small class="muted">' . ($x['art'] === 'platz' ? 'Arbeitsplatz' : ($x['art'] === 'funktion' ? 'Funktion' : 'ganzes Team')) . '</small></h3><div class="tk-breit"><table><tr><th>Aufgabe</th><th>Intervall</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
                $gruppe = $g;
            }
            $o .= '<tr><td>' . tk_h($x['titel']) . ($x['hinweis'] !== '' ? '<br><small>' . tk_h($x['hinweis']) . '</small>' : '') . '</td><td>' . tk_h(Aufgaben::intervallText($x)) . (Aufgaben::faelligText($x) !== '' ? '<br><small>' . tk_h(Aufgaben::faelligText($x)) . '</small>' : '')
                . ($x['intervall'] === 'einmal' ? '<br><small>' . (isset($einmal[(int)$x['id']]) ? 'erledigt am ' . date('d.m.Y', $einmal[(int)$x['id']]) . ', verschwindet nach ' . Aufgaben::EINMAL_TAGE . ' Tagen' : 'fällig am ' . self::d((string)$x['start'])) . '</small>' : '')
                . ((int)$x['mess'] === 1 ? '<br><small>Messwert' . (Aufgaben::sollText($x) !== '' ? ', Soll ' . tk_h(Aufgaben::sollText($x)) : '') . '</small>' : '') . '</td><td class="tk-rechts">'
                . '<a class="ib" href="' . tk_h(self::u('/listen', ['aufgabe' => $x['id']])) . '#aufgaben" title="Aufgabe bearbeiten" aria-label="' . tk_h('Aufgabe „' . $x['titel'] . '“ bearbeiten') . '">' . self::ico('stift') . '</a> '
                . self::form('aufgabe-loeschen', ['id' => $x['id']], 'inline', $hier) . self::muell('Aufgabe „' . $x['titel'] . '“ löschen (der Verlauf bleibt)', 'Aufgabe löschen?') . '</form></td></tr>';
        }
        if ($gruppe !== null) $o .= '</table></div>';
        $o .= '</section>';

        $o .= '<section class="card"><details class="fold"><summary><h2>Arbeitsplätze</h2></summary><p class="muted">Arbeitsplätze sind Orte wie Empfang oder Labor. Wer heute dort arbeitet, sieht deren Aufgaben.</p>';
        foreach ($plaetze as $id => $n) {
            $o .= '<div class="tk-reihe">' . self::form('platz-speichern', ['id' => $id], 'inline', $hier) . '<input type="text" name="name" value="' . tk_h($n) . '" maxlength="40" required aria-label="Name des Arbeitsplatzes"><button class="small secondary">Umbenennen</button></form>'
                . self::form('platz-loeschen', ['id' => $id], 'inline', $hier) . self::muell('Arbeitsplatz „' . $n . '“ löschen', 'Arbeitsplatz löschen?') . '</form></div>';
        }
        $o .= '<div class="tk-reihe">' . self::form('platz-speichern', ['id' => 0], 'inline', $hier) . '<input type="text" name="name" maxlength="40" required placeholder="Neuer Arbeitsplatz, z. B. Sprechzimmer 1" aria-label="Neuer Arbeitsplatz"><button class="small primary">Hinzufügen</button></form></div></details>';

        $alleGruppen = [];
        foreach ($personen as $p) foreach ($p['gruppen'] as $g) $alleGruppen[$g] = true;
        ksort($alleGruppen);
        $fform = static function (?array $f) use ($personen, $alleGruppen, $hier): string {
            $s = self::form('funktion-speichern', ['id' => (int)($f['id'] ?? 0)], 'tk-form', $hier) . '<div class="tk-felder">' . self::feld('Name der Funktion', 'name', (string)($f['name'] ?? ''), 'text', ' maxlength="40" required')
                . '<label>Alle aus dieser Gruppe (freiwillig)<select name="gruppe"><option value="">keine Gruppe</option>';
            $gruppenListe = array_keys($alleGruppen);
            if ($f && $f['gruppe'] !== '' && !isset($alleGruppen[$f['gruppe']])) $gruppenListe[] = $f['gruppe'];
            foreach ($gruppenListe as $g) $s .= '<option value="' . tk_h((string)$g) . '"' . (($f['gruppe'] ?? '') === (string)$g ? ' selected' : '') . '>' . tk_h((string)$g) . '</option>';
            $s .= '</select></label></div><fieldset class="tk-tage"><legend>Einzelne Personen</legend>';
            foreach ($personen as $p) $s .= '<label class="check"><input type="checkbox" name="personen[]" value="' . tk_h($p['login']) . '"' . (in_array($p['login'], $f['personen'] ?? [], true) ? ' checked' : '') . '> ' . tk_h($p['name']) . '</label>';
            if (!$personen) $s .= '<span class="muted">Noch hat niemand Zugang zu diesem Modul.</span>';
            return $s . '</fieldset><p class="actions"><button class="' . ($f ? 'secondary' : 'primary') . '">' . ($f ? 'Speichern' : 'Funktion hinzufügen') . '</button></p></form>';
        };
        $o .= '<details class="fold"><summary><h2>Funktionen</h2></summary><p class="muted">Funktionen sind Zuständigkeiten wie Impf- oder Abrechnungsmanagement. Ihre Aufgaben sieht, wer hier eingetragen ist, unabhängig vom Arbeitsplatz.</p>';
        foreach ($fl as $f) {
            $o .= '<details class="fold tk-innen"><summary>' . tk_h($f['name']) . ' <span class="muted">· ' . (count($f['personen']) === 1 ? '1 Person' : count($f['personen']) . ' Personen') . ($f['gruppe'] !== '' ? ' und Gruppe ' . tk_h($f['gruppe']) : '') . '</span></summary>' . $fform($f)
                . self::form('funktion-loeschen', ['id' => $f['id']], 'inline', $hier) . self::muell('Funktion „' . $f['name'] . '“ löschen', 'Funktion löschen?') . '</form></details>';
        }
        $o .= '<details class="fold tk-innen"><summary>Neue Funktion</summary>' . $fform(null) . '</details></details>';

        $plan = Aufgaben::plan();
        $o .= '<details class="fold"><summary><h2>Wochenplan der Arbeitsplätze</h2></summary><p class="muted">Hier legt die Praxisleitung fest, wer an welchem Wochentag wo arbeitet. Jede Person kann ihren Arbeitsplatz für einen einzelnen Tag auf der Startseite selbst ändern.</p>';
        if (!$personen || !$plaetze) $o .= '<p class="muted">Dafür braucht es mindestens einen Arbeitsplatz und eine Person mit Zugang zu diesem Modul.</p>';
        else {
            $o .= self::form('plan-speichern', [], '', $hier) . '<div class="tk-breit"><table class="tk-plan"><tr><th>Person</th>';
            foreach (array_slice(Aufgaben::TAGE, 0, 6, true) as $n) $o .= '<th>' . $n . '</th>';
            $o .= '</tr>';
            foreach ($personen as $p) {
                $o .= '<tr><td>' . tk_h($p['name']) . '</td>';
                foreach (array_slice(Aufgaben::TAGE, 0, 6, true) as $t => $n) {
                    $o .= '<td><select name="plan[' . tk_h($p['login']) . '][' . $t . ']" aria-label="' . tk_h($p['name'] . ', ' . $n) . '"><option value="0">–</option>';
                    foreach ($plaetze as $id => $pn) $o .= '<option value="' . (int)$id . '"' . (($plan[$p['login']][$t] ?? 0) === (int)$id ? ' selected' : '') . '>' . tk_h($pn) . '</option>';
                    $o .= '</select></td>';
                }
                $o .= '</tr>';
            }
            $o .= '</table></div><p class="actions"><button class="primary">Wochenplan speichern</button></p></form>';
        }
        $o .= '</details><details class="fold" id="benachrichtigung"><summary><h2>Benachrichtigung bei Abweichung</h2></summary><p class="muted">Liegt ein Messwert außerhalb des Sollbereichs, steht das rot im Überblick der Praxisleitung. '
            . 'Zusätzlich geht eine kurze E-Mail an diese Adressen (höchstens fünf, mit Komma getrennt). Sie enthält Aufgabe, Wert, Sollbereich und die Notiz, keine Patientendaten.</p>'
            . (self::$mailBereit ? '' : '<p class="notice">E-Mail ist in der Basis für dieses Modul noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail). Bis dahin wird nichts verschickt.</p>')
            . self::form('meldung-speichern', [], 'tk-form', $hier . '#benachrichtigung') . '<div class="tk-felder">' . self::feld('E-Mail-Adressen', 'adressen', implode(', ', Aufgaben::meldeAdressen()), 'text', ' maxlength="700" placeholder="praxisleitung@example.org"')
            . '</div><p class="actions"><button class="secondary">Speichern</button></p></form>';
        return $o . '</details></section></div>';
    }

    /**
     * Kacheln für „Team heute“ auf der Startseite der Basis (nur Praxisleitung): Besetzung der Arbeitsplätze, Aufgaben je Arbeitsplatz
     * und Funktion, Geräte. Format in docs/MODUL-SCHNITTSTELLE.md. Keine Patientendaten, nur Namen der Mitarbeitenden.
     * @param list<array{login:string,name:string,gruppen:list<string>}> $personen @return list<array>
     */
    public static function teamKacheln(array $personen): array {
        $alle = array_values(array_filter(Aufgaben::anstehend(), fn($a) => $a['gruppe'] !== 'spaeter' || $a['rest'] <= 7));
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
        $pv = Aufgaben::platzVon(self::$login);
        $plaetze = array_column(Aufgaben::plaetze(), 'name', 'id');
        $mein = Aufgaben::anstehend(['platz' => $pv['platz'], 'funktionen' => Aufgaben::funktionenVon(self::$login, $gruppen)]);
        $stand = Aufgaben::stand($mein);
        $out = [];
        $platzAufgaben = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1 AND art = \'platz\'')->fetchColumn();
        if ($pv['platz'] === 0 && $platzAufgaben > 0) {
            $out[] = ['titel' => 'Arbeitsplatz für heute wählen', 'text' => 'Dann erscheinen die Aufgaben des Arbeitsplatzes.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u('/')];
        }
        if ($stand['gesamt'] > 0) {
            $out[] = ['titel' => 'Meine Aufgaben', 'text' => ($pv['platz'] > 0 ? ($plaetze[$pv['platz']] ?? '') . ' · ' : '') . ($stand['gesamt'] - $stand['offen']) . ' von ' . $stand['gesamt'] . ' erledigt',
                'marke' => $stand['offen'] > 0 ? $stand['offen'] . ' offen' : 'erledigt', 'stufe' => $stand['offen'] > 0 ? 'warn' : 'ok', 'zahl' => $stand['offen'], 'link' => self::u('/')];
        }
        if (self::$r['listen']) {
            $ab = Aufgaben::abweichungenHeute();
            if ($ab) $out[] = ['titel' => count($ab) === 1 ? '1 Messwert außerhalb des Sollbereichs' : count($ab) . ' Messwerte außerhalb des Sollbereichs', 'text' => (string)$ab[0]['titel'] . ': ' . Aufgaben::zahlText((float)$ab[0]['wert'])
                . ((string)$ab[0]['einheit'] !== '' ? ' ' . $ab[0]['einheit'] : ''), 'marke' => 'außerhalb', 'stufe' => 'err', 'zahl' => count($ab), 'link' => self::u('/verlauf', ['tage' => 7]) . '#messwerte'];
            // Praxisleitung: Was blieb gestern liegen? (Zahl 0: steht im Überblick, zählt aber nicht in der Seitenleiste mit.)
            $n = count(Aufgaben::versaeumt(1)['liste']);
            if ($n > 0) $out[] = ['titel' => $n === 1 ? 'Gestern blieb 1 Aufgabe offen' : 'Gestern blieben ' . $n . ' Aufgaben offen', 'text' => 'Im Verlauf steht, welche', 'marke' => 'nicht erledigt', 'stufe' => 'warn', 'zahl' => 0,
                'link' => self::u('/verlauf', ['tage' => 7]) . '#versaeumt'];
        }
        if (self::$r['geraete']) {
            $z = Geraete::zaehlung();
            if ($z['ueberfaellig'] > 0) $out[] = ['titel' => 'Gerätebuch', 'text' => 'Wartung überfällig bei ' . $z['ueberfaellig'] . ($z['ueberfaellig'] === 1 ? ' Gerät' : ' Geräten'), 'marke' => 'überfällig', 'stufe' => 'err', 'zahl' => $z['ueberfaellig'], 'link' => self::u('/geraete')];
            elseif ($z['bald'] > 0) $out[] = ['titel' => 'Gerätebuch', 'text' => 'Wartung in den nächsten ' . Geraete::BALD_TAGE . ' Tagen bei ' . $z['bald'] . ($z['bald'] === 1 ? ' Gerät' : ' Geräten'), 'marke' => 'bald fällig', 'stufe' => 'warn', 'zahl' => 0, 'link' => self::u('/geraete')];
        }
        return $out;
    }
}
