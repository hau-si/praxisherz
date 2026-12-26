<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Seite „Abläufe“ (/tasks/ablaeufe): Übersicht, Abarbeiten als Assistent (Entwurf B: Schrittliste links, aktueller Schritt rechts)
 * und Editor (Entwurf C: Gliederung links, Felder des gewählten Schritts rechts). Wahl des Nutzers 11.12.2026.
 */
final class AblaufAnsicht {
    public const MELDUNGEN = [
        'ab-gespeichert' => 'Ablauf gespeichert.', 'ab-weg' => 'Ablauf gelöscht.', 'ab-schritt' => 'Schritt gespeichert.', 'ab-schritt-weg' => 'Schritt gelöscht.', 'ab-schritt-reihe' => 'Reihenfolge geändert.',
        'ab-schritt-grundlage' => 'Reihenfolge geändert. Achtung: Eine Rechnung braucht einen Schritt, der jetzt erst nach ihr kommt – er zählt dort nicht mehr mit. Bitte die Rechnung öffnen und die Grundlagen prüfen oder zurückschieben und dort wieder anhaken.',
        'ab-an' => 'Ablauf eingeschaltet.', 'ab-aus' => 'Ablauf ausgeschaltet.', 'ab-muster' => 'Ablauf übernommen. Unter „Bearbeiten“ lässt er sich anpassen.',
        'ab-erledigt' => 'Schritt erledigt.', 'ab-fertig' => 'Alle Schritte erledigt – dieser Durchgang ist abgeschlossen.', 'ab-zurueck' => 'Schritt zurückgenommen.',
        'ab-gestartet' => 'Durchgang gestartet.', 'ab-verworfen' => 'Durchgang verworfen und gelöscht.',
    ];

    private static function u(array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0);
        return tk_basis() . '/ablaeufe' . ($q ? '?' . http_build_query($q) : '');
    }
    private static function ico(string $name): string { tk_modul(); return \PraxisherzModul::symbol($name); }
    private static function tag(string $text, string $art = ''): string { return '<span class="tag' . ($art !== '' ? ' ' . $art : '') . '">' . tk_h($text) . '</span>'; }
    private static function d(string $t): string { return $t === '' ? '' : date('d.m.Y', (int)strtotime($t)); }

    private static function form(string $aktion, array $felder = [], string $klasse = ''): string {
        $o = '<form method="post" action="' . tk_h(tk_basis() . '/ablaeufe') . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '><input type="hidden" name="praxisherz-csrf" value="' . tk_h(Ansicht::$csrf)
            . '"><input type="hidden" name="aktion" value="' . tk_h($aktion) . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . tk_h((string)$k) . '" value="' . tk_h((string)$w) . '">';
        return $o;
    }
    private static function ib(string $symbol, string $titel, string $extra = '', string $klasse = 'ib'): string {
        return '<button class="' . $klasse . '" type="submit" title="' . tk_h($titel) . '" aria-label="' . tk_h($titel) . '"' . $extra . '>' . self::ico($symbol) . '</button>';
    }

    /** Wer ist zuständig? */
    private static function zustaendig(array $a): string {
        return Ansicht::zielText($a, array_column(Aufgaben::plaetze(), 'name', 'id'), array_column(Aufgaben::funktionen(), 'name', 'id'));
    }

    /** Auswahl „Zuständig“ wie bei den Aufgaben. */
    private static function zielWahl(string $wert, string $name = 'ziel'): string {
        $o = '<select name="' . $name . '" required data-suchwahl><option value="alle"' . ($wert === 'alle' ? ' selected' : '') . '>Alle</option><optgroup label="Zuständigkeit">';
        foreach (Aufgaben::funktionen() as $f) $o .= '<option value="funktion:' . (int)$f['id'] . '"' . ($wert === 'funktion:' . $f['id'] ? ' selected' : '') . '>' . tk_h($f['name']) . '</option>';
        $o .= '</optgroup><optgroup label="Arbeitsplatz">';
        foreach (Aufgaben::plaetze() as $p) $o .= '<option value="platz:' . (int)$p['id'] . '"' . ($wert === 'platz:' . $p['id'] ? ' selected' : '') . '>' . tk_h($p['name']) . '</option>';
        return $o . '</optgroup></select>';
    }

    /** Text zum Stand: „Schritt 3 von 6: …“ mit Marke. @return array{0:string,1:string,2:string} Text, Marke, Stufe */
    public static function standText(array $st): array {
        $n = count($st['schritte']);
        $s = $st['schritte'][$st['aktuell']] ?? null;
        if (!$s) return ['Alle ' . $n . ' Schritte erledigt', 'fertig', 'ok'];
        $t = 'Schritt ' . $s['nr'] . ' von ' . $n . ': ' . $s['titel'];
        if ($st['bereit'] && Praxistage::zu()) return [$t, 'Praxis zu', ''];              // heute ist nichts fällig
        return $st['bereit'] ? [$t, 'fällig', 'warn'] : [$t, 'ab ' . self::d($s['ab']), ''];
    }

    /** „jährlich ab 01.12.“, „monatlich ab 15.01.2027“, „einmalig am …“ */
    private static function wiederholung(array $a): string {
        $s = (string)$a['start'];
        if ($a['intervall'] === 'bedarf') return Ablaeufe::INTERVALLE['bedarf'];
        if ($a['intervall'] === 'einmal') return 'einmalig am ' . self::d($s);
        return (Ablaeufe::INTERVALLE[$a['intervall']] ?? '') . ' ab ' . ($a['intervall'] === 'jahr' ? date('d.m.', (int)strtotime($s)) : self::d($s));
    }

    /** Name eines Durchgangs. Bei Bedarf steht hier die Patientennummer: nur für die Anzeige auf der Seite, nie für Adressen, Meldungen oder Hinweise. */
    private static function durchgangText(array $a, string $schluessel, ?array $lauf = null): string {
        if ($a['intervall'] === 'bedarf') {
            $nr = (string)($lauf['nummer'] ?? '');
            return $nr !== '' ? 'Patientennr. ' . $nr : 'Durchgang ' . (int)substr($schluessel, 11) . ' vom ' . self::d(substr($schluessel, 0, 10));
        }
        if ($a['intervall'] === 'einmal') return 'einmalig ab ' . self::d($schluessel);
        if ($a['intervall'] === 'jahr') {
            $y = (int)substr($schluessel, 0, 4);
            return substr($schluessel, 5) === '01-01' ? 'Durchgang ' . $y : 'Durchgang ' . $y . '/' . substr((string)($y + 1), 2);
        }
        return 'Durchgang ab ' . self::d($schluessel);
    }

    /** „Neu starten“ eines Ablaufs bei Bedarf, auf Wunsch mit Patientennummer. */
    private static function startForm(array $a): string {
        return self::form('ablauf-starten', ['ablauf' => (int)$a['id']], 'tk-ab-start')
            . ((int)$a['mit_nummer'] === 1 ? '<label>Patientennummer<input type="text" name="nummer" inputmode="numeric" pattern="[0-9]{1,12}" maxlength="12" autocomplete="off" required title="Nur die Patientennummer aus T2med, kein Name"></label>' : '')
            . '<button class="primary mit-icon">' . self::ico('plus') . 'Neu starten</button></form>';
    }

    // ---- Übersicht ---------------------------------------------------------------------------------------------------

    /** @param list<int> $funktionen */
    public static function uebersicht(string $meldung, array $gruppen, int $platz, array $funktionen): string {
        $o = '<div class="tk">' . Ansicht::kopfzeile('/ablaeufe', Ansicht::zaehler($gruppen)) . $meldung;
        $meine = Ablaeufe::meine($platz, $funktionen);
        $bedarf = Ablaeufe::startbar($platz, $funktionen);
        if ($bedarf) {
            $o .= '<section class="card" id="bedarf"><h2>Bei Bedarf</h2><ul class="tk-liste">';
            foreach ($bedarf as $a) $o .= '<li><span class="tk-text"><strong><a href="' . tk_h(self::u(['ablauf' => (int)$a['id']])) . '">' . tk_h((string)$a['titel']) . '</a></strong>'
                . ((string)$a['hinweis'] !== '' ? '<small>' . tk_h((string)$a['hinweis']) . '</small>' : '') . '</span>' . self::startForm($a) . '</li>';
            $o .= '</ul></section>';
        }
        $o .= '<section class="card"><h2>Meine Abläufe</h2>';
        if (!$meine) $o .= '<p class="muted leerstand">Gerade steht kein Ablauf für Sie an. Abläufe erscheinen hier, wenn ein Durchgang beginnt oder gestartet wird und Sie zuständig sind (Arbeitsplatz oder Zuständigkeit).</p>';
        else $o .= self::laufListe($meine);
        $o .= '</section>';
        if (!Ansicht::$r['listen']) return $o . '</div>';

        // Praxisleitung: alle Abläufe pflegen
        $o .= '<section class="card" id="alle"><div class="tk-kartenkopf"><h2>Alle Abläufe</h2><a class="ib haupt" href="' . tk_h(self::u(['neu' => 1])) . '" title="Neuer Ablauf" aria-label="Neuer Ablauf">' . self::ico('plus') . '</a></div>';
        $liste = Ablaeufe::liste();
        if (!$liste) $o .= '<p class="muted leerstand">Noch keine Abläufe. Ein Ablauf besteht aus mehreren Schritten, die nacheinander erledigt werden, z. B. einmal im Jahr.</p>';
        else {
            $o .= '<div class="tk-breit"><table class="tk-karten"><tr><th>Ablauf</th><th>Zuständig</th><th>Wiederholung</th><th>Schritte</th><th>Ein/Aus</th><th><span class="tk-unsichtbar">Aktionen</span></th></tr>';
            foreach ($liste as $a) {
                $n = count(Ablaeufe::schritte((int)$a['id']));
                $an = (int)$a['aktiv'] === 1;
                $was = '„' . $a['titel'] . '“ ' . ($an ? 'ausschalten' : 'einschalten');
                $o .= '<tr><td><a href="' . tk_h(self::u(['ablauf' => (int)$a['id']])) . '">' . tk_h((string)$a['titel']) . '</a>' . ((string)$a['muster'] !== '' ? ' <small class="tk-eigen">mitgeliefert</small>' : '') . '</td>'
                    . '<td>' . tk_h(self::zustaendig($a)) . '</td><td>' . tk_h(self::wiederholung($a)) . '</td><td>' . $n . '</td>'
                    . '<td>' . self::form('ablauf-aktiv', ['id' => (int)$a['id'], 'an' => $an ? '0' : '1'], 'tk-schaltform') . '<button class="schalter' . ($an ? ' an' : '') . '" role="switch" aria-checked="' . ($an ? 'true' : 'false')
                    . '" title="' . tk_h($was) . '" aria-label="' . tk_h($was) . '"></button></form></td>'
                    . '<td class="tk-rechts"><a class="ib" href="' . tk_h(self::u(['bearbeiten' => (int)$a['id']])) . '" title="Bearbeiten" aria-label="' . tk_h('„' . $a['titel'] . '“ bearbeiten') . '">' . self::ico('bearbeiten') . '</a> '
                    . self::form('ablauf-loeschen', ['id' => (int)$a['id']], 'inline') . self::ib('loeschen', '„' . $a['titel'] . '“ löschen', ' data-loeschen="Ablauf mit allen Durchgängen löschen?"', 'ib rot') . '</form></td></tr>';
            }
            $o .= '</table></div>';
        }
        // Mitgelieferte Abläufe neu hinzufügen
        $o .= '<details class="fold tk-innen" id="muster"><summary>Mitgelieferte Abläufe <span class="muted">· zum Übernehmen und Anpassen</span></summary><div class="tk-muster">';
        foreach (Ablaeufe::MUSTER as $k => $m) {
            $o .= '<div class="tk-musterkarte"><h3>' . tk_h($m['titel']) . '</h3><p class="muted">' . tk_h($m['hinweis']) . '</p><ol>';
            foreach ($m['schritte'] as $s) $o .= '<li>' . tk_h($s['titel']) . ' <small class="muted">' . tk_h(Ablaeufe::ARTEN_KURZ[$s['art']]) . '</small></li>';
            $f = Ablaeufe::musterFunktion($m);
            $o .= '</ol>' . self::form('ablauf-muster', ['vorlage' => $k], 'tk-musterform') . '<label>Zuständig' . self::zielWahl($f ? 'funktion:' . $f[0]['id'] : 'alle') . '</label><button class="secondary">Übernehmen</button></form></div>';
        }
        return $o . '</div></details></section></div>';
    }

    /** Zeilen offener Durchgänge (Übersicht und Startseite). @param list<array{ablauf:array,stand:array}> $liste */
    public static function laufListe(array $liste): string {
        $o = '<ul class="tk-liste">';
        foreach ($liste as ['ablauf' => $a, 'stand' => $st]) {
            [$text, $marke, $stufe] = self::standText($st);
            $n = count($st['schritte']);
            $o .= '<li><span class="tk-ab-fort" aria-hidden="true">' . $st['erledigt'] . '/' . $n . '</span><span class="tk-text"><strong><a href="' . tk_h(self::u(['ablauf' => (int)$a['id'], 'lauf' => $st['schluessel']])) . '">'
                . tk_h((string)$a['titel']) . '</a></strong><small>' . tk_h(self::durchgangText($a, $st['schluessel'], $st['lauf']) . ' · ' . $text) . '</small></span>' . self::tag($marke, $stufe)
                . ' <a class="button ' . ($st['bereit'] ? 'primary' : 'secondary') . ' small" href="' . tk_h(self::u(['ablauf' => (int)$a['id'], 'lauf' => $st['schluessel']])) . '">' . ($st['bereit'] ? 'Weiter' : 'Ansehen') . '</a></li>';
        }
        return $o . '</ul>';
    }

    // ---- Assistent (Abarbeiten) ----------------------------------------------------------------------------------------

    /** Durchgang abarbeiten. $schluessel leer = ältester offener; $schritt 0 = aktueller Schritt. */
    public static function assistent(string $meldung, array $gruppen, array $a, string $schluessel, int $schritt): string {
        $o = '<div class="tk">' . Ansicht::kopfzeile('/ablaeufe', Ansicht::zaehler($gruppen), (string)$a['titel']) . $meldung;
        $offen = Ablaeufe::offeneLaeufe($a);
        $frueher = array_column(Ablaeufe::fruehere((int)$a['id'], '9999'), 'schluessel');
        $bedarf = $a['intervall'] === 'bedarf';
        $weg = false;
        if ($bedarf) {
            // Nie von selbst auf einen anderen Durchgang ausweichen: Er gehört zu einem anderen Patienten.
            if ($schluessel !== '' && !Ablaeufe::lauf((int)$a['id'], $schluessel)) { $schluessel = ''; $weg = true; }
        } elseif ($schluessel === '' || (!in_array($schluessel, $offen, true) && !in_array($schluessel, $frueher, true))) $schluessel = $offen[0] ?? ($frueher[0] ?? '');
        $o .= '<p class="tk-ab-kopf"><a href="' . tk_h(self::u()) . '">← Alle Abläufe</a> · ' . tk_h(self::zustaendig($a)) . ' · ' . tk_h(Ablaeufe::INTERVALLE[$a['intervall']] ?? '')
            . ((int)$a['aktiv'] !== 1 ? ' ' . self::tag('ausgeschaltet', 'warn') : '')
            . (Ansicht::$r['listen'] ? ' · <a href="' . tk_h(self::u(['bearbeiten' => (int)$a['id']])) . '">Bearbeiten</a>' : '') . '</p>';
        if ((string)$a['hinweis'] !== '') $o .= '<p class="muted">' . tk_h((string)$a['hinweis']) . '</p>';
        if ($bedarf && $schluessel === '') return $o . self::bedarfSeite($a, $offen, $weg) . '</div>';
        // Andere Durchgänge zur Wahl (bei Bedarf über „Offene Durchgänge“)
        if ($bedarf) $o .= '<p class="tk-filter"><a class="button small secondary" href="' . tk_h(self::u(['ablauf' => (int)$a['id']])) . '">Alle offenen Durchgänge (' . count($offen) . ')</a></p>';
        $wahl = array_values(array_unique(array_merge($offen, $frueher)));
        rsort($wahl);
        if (!$bedarf && count($wahl) > 1) {
            $o .= '<p class="tk-filter">';
            foreach (array_slice($wahl, 0, 6) as $k) $o .= '<a class="button small ' . ($k === $schluessel ? 'primary' : 'secondary') . '" href="' . tk_h(self::u(['ablauf' => (int)$a['id'], 'lauf' => $k])) . '"' . ($k === $schluessel ? ' aria-current="true"' : '') . '>' . tk_h(self::durchgangText($a, $k)) . '</a> ';
            $o .= '</p>';
        }
        if ($schluessel === '') return $o . '<section class="card"><p class="muted leerstand">Der erste Durchgang beginnt am ' . self::d((string)$a['start']) . '.</p></section></div>';
        $st = Ablaeufe::stand($a, $schluessel);
        if (!$st['schritte']) return $o . '<section class="card">' . self::ohneSchritte($a) . '</section></div>';
        $gew = null;
        foreach ($st['schritte'] as $i => $s) if ((int)$s['id'] === $schritt) $gew = $i;
        $gew ??= $st['aktuell'] ?? count($st['schritte']) - 1;
        $q = ['ablauf' => (int)$a['id'], 'lauf' => $schluessel];

        $o .= '<div class="tk-ab"><nav class="card tk-ab-liste" aria-label="Schritte"><h2>' . tk_h(self::durchgangText($a, $schluessel, $st['lauf'])) . '</h2>' . ($bedarf ? self::laufKopf($a, $st) : '') . '<ol class="tk-ab-schritte">';
        foreach ($st['schritte'] as $i => $s) {
            $klein = match ($s['status']) {
                'fertig' => Ablaeufe::wertText($s, $s['wert']),
                'aktuell' => 'jetzt fällig',
                'wartet' => 'ab ' . self::d($s['ab']),
                default => $s['ab'] !== '' ? 'ab ' . self::d($s['ab']) : '',
            };
            $o .= '<li class="' . $s['status'] . ($i === $gew ? ' gew' : '') . '"><a href="' . tk_h(self::u($q + ['schritt' => (int)$s['id']])) . '"' . ($i === $gew ? ' aria-current="step"' : '') . '><i>'
                . ($s['status'] === 'fertig' ? self::ico('haken') : $s['nr']) . '</i><span><strong>' . tk_h((string)$s['titel']) . '</strong>' . ($klein !== '' ? '<small>' . tk_h($klein) . '</small>' : '') . '</span></a></li>';
        }
        $o .= '</ol>';
        // Versehentlich gestartet oder kein Nachweis: ganzen Durchgang verwerfen
        if ($bedarf && !$st['fertig']) $o .= self::form('ablauf-verwerfen', ['ablauf' => (int)$a['id'], 'lauf' => $schluessel], 'tk-ab-zurueck') . '<button class="link" data-loeschen="Durchgang verwerfen?" title="Löscht diesen Durchgang mit allen Einträgen sofort">Durchgang verwerfen</button></form>';
        $o .= '</nav>' . self::schrittKarte($a, $st, $gew, $q) . '</div>';
        return $o . '</div>';
    }

    private static function ohneSchritte(array $a): string {
        return '<p class="muted leerstand">Dieser Ablauf hat noch keine Schritte. ' . (Ansicht::$r['listen'] ? '<a href="' . tk_h(self::u(['bearbeiten' => (int)$a['id'], 'schritt' => 'neu'])) . '">Ersten Schritt anlegen</a>' : 'Bitte die Praxisleitung fragen.') . '</p>';
    }

    private static function ausgeschaltet(array $a): string {
        if (!Ansicht::$r['listen']) return '<p class="tk-ab-warte">Der Ablauf ist ausgeschaltet. Bitte die Praxisleitung fragen.</p>';
        return '<div class="tk-ab-warte tk-reihe"><span>Der Ablauf ist ausgeschaltet.</span>' . self::form('ablauf-aktiv', ['id' => (int)$a['id'], 'an' => '1', 'von' => 'ablauf'], 'inline') . '<button class="secondary small">Einschalten</button></form></div>';
    }

    /** Wer hat gestartet, wann wird gelöscht? */
    private static function laufKopf(array $a, array $st): string {
        $l = $st['lauf'];
        $o = 'Gestartet am ' . date('d.m.Y', (int)$l['begonnen']) . ((string)$l['name'] !== '' ? ' von ' . $l['name'] : '') . '.';
        $t = Ablaeufe::loeschTage($a, $l);
        if ((int)$l['fertig'] > 0 && $t > 0) $o .= ' Abgeschlossen, wird am ' . date('d.m.Y', (int)$l['fertig'] + $t * 86400) . ' gelöscht.';
        return '<p class="muted tk-klein">' . tk_h($o) . '</p>';
    }

    /** Ablauf „bei Bedarf“ ohne gewählten Durchgang: neu starten, offene und abgeschlossene. @param list<string> $offen */
    private static function bedarfSeite(array $a, array $offen, bool $weg): string {
        $an = (int)$a['aktiv'] === 1;
        $o = $weg ? '<p class="error">Diesen Durchgang gibt es nicht mehr.</p>' : '';
        $o .= '<section class="card"><h2>Neuer Durchgang</h2>' . (!$an ? self::ausgeschaltet($a) : (Ablaeufe::schritte((int)$a['id']) ? self::startForm($a) : self::ohneSchritte($a))) . '</section>';
        $o .= '<section class="card"><h2>Offene Durchgänge</h2>' . ($offen ? self::laufListe(array_map(fn($k) => ['ablauf' => $a, 'stand' => Ablaeufe::stand($a, $k)], $offen)) : '<p class="muted leerstand">Gerade ist kein Durchgang offen.</p>');
        $fertig = array_values(array_filter(Ablaeufe::fruehere((int)$a['id'], '9999', 1000), fn($l) => (int)$l['fertig'] > 0));
        if ($fertig) {
            $o .= '<details class="fold tk-innen"><summary>Abgeschlossen <span class="muted">· ' . count($fertig) . '</span></summary><ul class="tk-liste">';
            foreach ($fertig as $l) {
                $t = Ablaeufe::loeschTage($a, $l);
                $o .= '<li><span class="tk-text"><strong><a href="' . tk_h(self::u(['ablauf' => (int)$a['id'], 'lauf' => $l['schluessel']])) . '">' . tk_h(self::durchgangText($a, (string)$l['schluessel'], $l)) . '</a></strong><small>abgeschlossen am '
                    . date('d.m.Y', (int)$l['fertig']) . ($t > 0 ? ' · wird am ' . date('d.m.Y', (int)$l['fertig'] + $t * 86400) . ' gelöscht' : '') . '</small></span></li>';
            }
            $o .= '</ul></details>';
        }
        return $o . '</section>';
    }

    private static function schrittKarte(array $a, array $st, int $i, array $q): string {
        $s = $st['schritte'][$i];
        $n = count($st['schritte']);
        $w = $s['wert'];
        $o = '<section class="card tk-ab-schritt"><p class="eyebrow">Schritt ' . $s['nr'] . ' von ' . $n . ' · ' . tk_h(Ablaeufe::ARTEN_KURZ[$s['art']] ?? '') . '</p><h2>' . tk_h((string)$s['titel']) . '</h2>';
        if ((string)$s['hinweis'] !== '') $o .= '<p class="muted">' . tk_h((string)$s['hinweis']) . '</p>';
        $zurueck = $i > 0 ? '<a class="button secondary" href="' . tk_h(self::u($q + ['schritt' => (int)$st['schritte'][$i - 1]['id']])) . '">Zurück</a> ' : '';
        if ($s['status'] === 'wartet') {
            $o .= '<p class="tk-ab-warte">Dieser Schritt ist ab ' . self::d($s['ab']) . ' fällig. Bis dahin bleibt der Durchgang hier stehen.</p>';
            if ($s['art'] === 'link' && (string)$s['link'] !== '') $o .= '<p><a href="' . tk_h((string)$s['link']) . '" target="_blank" rel="noopener noreferrer">' . tk_h((string)$s['link']) . '</a></p>';
            return $o . '<p class="actions">' . $zurueck . '</p></section>';
        }
        // Spätere Schritte lassen sich schon vorher eintragen (Wunsch des Nutzers 14.12.2026)
        if ($s['status'] === 'spaeter') $o .= '<p class="tk-ab-warte">Dieser Schritt kommt eigentlich nach „' . tk_h((string)$st['schritte'][$st['aktuell']]['titel']) . '“'
            . ($s['ab'] !== '' ? ' und ist ab ' . self::d($s['ab']) . ' fällig' : '') . '. Sie können ihn schon jetzt eintragen.</p>';
        if ((int)$a['aktiv'] !== 1) return $o . self::ausgeschaltet($a) . '<p class="actions">' . $zurueck . '</p></section>';
        if ($w) $o .= '<p class="tk-ab-erledigt">' . self::ico('haken') . ' Erledigt von ' . tk_h((string)$w['name']) . ' am ' . date('d.m.Y H:i', (int)$w['zeit'])
            . ((int)$w['geaendert'] > 0 ? ', geändert am ' . date('d.m.Y H:i', (int)$w['geaendert']) : '') . ': <strong>' . tk_h(Ablaeufe::wertText($s, $w)) . '</strong></p>';
        $o .= self::form('ablauf-schritt', ['ablauf' => (int)$a['id'], 'lauf' => $st['schluessel'], 'schritt' => (int)$s['id']], 'tk-ab-form');
        $vorher = Ablaeufe::vorher((int)$a['id'], (int)$s['id'], $st['schluessel']);
        $einheit = (string)$s['einheit'];
        switch ($s['art']) {
            case 'zahl':
                $o .= '<label>Zahl<span class="tk-wertfeld"><input type="text" name="wert" inputmode="decimal" autocomplete="off" required maxlength="12" value="' . tk_h($w ? Aufgaben::zahlText((float)$w['wert']) : '') . '">'
                    . ($einheit !== '' ? '<span class="tk-einheit">' . tk_h($einheit) . '</span>' : '') . '</span></label>'
                    . ($vorher && $vorher['wert'] !== null ? '<p class="muted tk-klein">Letzter Durchgang: ' . tk_h(Aufgaben::zahlText((float)$vorher['wert']) . ($einheit !== '' ? ' ' . $einheit : '')) . '</p>' : '');
                break;
            case 'text':
                $o .= '<label>Text<textarea name="text" rows="3" maxlength="' . Ablaeufe::TEXT_MAX . '" required>' . tk_h($w ? (string)$w['text'] : '') . '</textarea></label>'
                    . ($vorher ? '<p class="muted tk-klein">Letzter Durchgang: „' . tk_h(mb_substr((string)$vorher['text'], 0, 200)) . '“</p>' : '');
                break;
            case 'rechnung':
                $o .= self::rechnung($s, $st, $w, $vorher);
                break;
            case 'link':
                $o .= (string)$s['link'] !== '' ? '<p><a class="button secondary mit-icon" href="' . tk_h((string)$s['link']) . '" target="_blank" rel="noopener noreferrer">' . self::ico('link') . 'Öffnen</a> <small class="muted">' . tk_h((string)$s['link']) . '</small></p>'
                    : '<p class="muted">Für diesen Schritt ist noch keine Adresse eingetragen. ' . (Ansicht::$r['listen'] ? '<a href="' . tk_h(self::u(['bearbeiten' => (int)$a['id'], 'schritt' => (int)$s['id']])) . '">Adresse eintragen</a>' : 'Bitte die Praxisleitung fragen.') . '</p>';
                break;
        }
        if ($s['art'] !== 'text') $o .= '<label>Notiz <small class="muted">(freiwillig)</small><input type="text" name="text" maxlength="300" value="' . tk_h($w ? (string)$w['text'] : '') . '"></label>';
        if ($a['intervall'] === 'bedarf') $o .= '<p class="muted tk-klein">Bitte keine Namen eintragen.</p>';
        $offen = count(array_filter($st['schritte'], fn($x) => $x['status'] !== 'fertig'));
        $letzter = !$w && $offen === 1;
        $o .= '<p class="actions">' . $zurueck . '<button class="primary">' . ($w ? 'Änderung speichern' : ($letzter ? 'Übernehmen und abschließen' : 'Übernehmen und weiter')) . '</button></p></form>';
        // Zuletzt erledigten Schritt zurücknehmen (nach der Zeit, auch wenn er vorgezogen war)
        $zl = Ablaeufe::zuletztErledigt($st);
        $istLetzter = $w && $zl && (int)$zl['id'] === (int)$s['id'];
        if ($istLetzter && ($w['login'] === Ansicht::$login || Ansicht::$r['listen'])) {
            $o .= self::form('ablauf-zurueck', ['ablauf' => (int)$a['id'], 'lauf' => $st['schluessel'], 'schritt' => (int)$s['id']], 'tk-ab-zurueck')
                . '<button class="link" data-loeschen="Schritt zurücknehmen?">Schritt zurücknehmen</button></form>';
        }
        return $o . '</section>';
    }

    /** Rechnung: Vorschläge als Chips, je Grundlage eine Karte mit Rechenweg; ohne Skript über :has(). */
    private static function rechnung(array $s, array $st, ?array $w, ?array $vorher): string {
        $alle = array_column($st['schritte'], null, 'id');
        $zahlen = [];
        foreach ($st['schritte'] as $x) if ($x['wert'] && $x['wert']['wert'] !== null) $zahlen[(int)$x['id']] = (float)$x['wert']['wert'];
        $zeilen = Ablaeufe::rechenzeilen($s, $alle, $zahlen);
        if (!$zeilen || in_array(null, array_column($zeilen, 'basis'), true)) return '<p class="error">Für die Rechnung fehlen noch Zahlen: bitte zuerst die Schritte eintragen, aus denen sie rechnet.</p>';
        $vs = Ablaeufe::vorschlaege((string)$s['vorschlaege']) ?: [['art' => 'plus', 'z' => 0.0]];
        $einheit = (string)$s['einheit'] !== '' ? ' ' . $s['einheit'] : '';
        // Vorwahl: gespeicherte Wahl, sonst die des letzten Durchgangs, sonst der erste Vorschlag
        $alt = json_decode((string)($w['daten'] ?? $vorher['daten'] ?? ''), true);
        $vor = '0';
        foreach ($vs as $k => $v) if (($alt['wahl'] ?? '') === Ablaeufe::vorschlagText($v)) $vor = (string)$k;
        if (($alt['wahl'] ?? '') === 'eigene Zahl' && $w) $vor = 'eigen';
        $altVorher = json_decode((string)($vorher['daten'] ?? ''), true);
        $o = '<div class="tk-ab-rech"><fieldset class="tk-chips"><legend>Vorschlag</legend>';
        foreach ($vs as $k => $v) $o .= '<label class="tk-chip"><input type="radio" name="wahl" value="' . $k . '"' . ($vor === (string)$k ? ' checked' : '') . '><span>' . tk_h(Ablaeufe::vorschlagText($v)) . '</span></label>';
        $o .= '<label class="tk-chip"><input type="radio" name="wahl" value="eigen"' . ($vor === 'eigen' ? ' checked' : '') . '><span>eigene Zahl</span></label></fieldset>'
            . ((int)$s['runden'] > 1 ? '<p class="muted tk-klein">Immer aufgerundet auf volle ' . (int)$s['runden'] . '.</p>' : '') . '<div class="tk-ab-karten">';
        foreach ($zeilen as $n => $z) {
            $o .= '<div class="tk-ab-karte"><p class="tk-ab-was">' . tk_h($z['titel']) . '</p>';
            foreach ($vs as $k => $v) {
                $o .= '<div class="tk-ab-erg" data-w="' . $k . '"><p class="tk-ab-zahl">' . tk_h(Aufgaben::zahlText($z['ergebnisse'][$k]) . $einheit) . '</p><p class="muted tk-klein">' . tk_h(Ablaeufe::rechenweg((float)$z['basis'], $v, (int)$s['runden'])) . '</p></div>';
            }
            $eigen = ($alt['wahl'] ?? '') === 'eigene Zahl' && $w ? (string)Aufgaben::zahlText((float)($alt['zeilen'][$n]['ergebnis'] ?? 0)) : '';
            $o .= '<div class="tk-ab-erg" data-w="eigen"><label>Eigene Zahl<span class="tk-wertfeld"><input type="text" name="eigen[' . $n . ']" inputmode="decimal" autocomplete="off" maxlength="12" value="' . tk_h($eigen) . '">'
                . ($einheit !== '' ? '<span class="tk-einheit">' . tk_h(trim($einheit)) . '</span>' : '') . '</span></label><p class="muted tk-klein">Grundlage: ' . tk_h(Aufgaben::zahlText((float)$z['basis']) . $einheit) . '</p></div>';
            $vz = $altVorher['zeilen'][$n] ?? null;
            if (is_array($vz) && isset($vz['ergebnis'])) $o .= '<p class="muted tk-klein">Letzter Durchgang: ' . tk_h(Aufgaben::zahlText((float)$vz['ergebnis']) . $einheit) . '</p>';
            $o .= '</div>';
        }
        return $o . '</div></div>';
    }

    // ---- Editor --------------------------------------------------------------------------------------------------------

    /** Editor: links Gliederung (Kopf + Schritte), rechts der gewählte Teil. $schritt: 0 = Kopf, -1 = neuer Schritt. */
    public static function editor(string $meldung, array $gruppen, ?array $a, int $schritt): string {
        $o = '<div class="tk">' . Ansicht::kopfzeile('/ablaeufe', Ansicht::zaehler($gruppen), $a ? 'Ablauf bearbeiten' : 'Neuer Ablauf') . $meldung
            . '<p class="tk-ab-kopf"><a href="' . tk_h(self::u()) . '">← Alle Abläufe</a>' . ($a ? ' · <a href="' . tk_h(self::u(['ablauf' => (int)$a['id']])) . '">Zum Abarbeiten</a>' : '') . '</p>';
        $schritte = $a ? Ablaeufe::schritte((int)$a['id']) : [];
        $gew = null;
        foreach ($schritte as $s) if ((int)$s['id'] === $schritt) $gew = $s;
        if (!$gew && $schritt > 0) $schritt = 0;
        $o .= '<div class="tk-ab tk-ab-ed"><nav class="card tk-ab-liste" aria-label="Gliederung"><ol class="tk-ab-gl">';
        $o .= '<li class="kopf' . ($schritt === 0 ? ' gew' : '') . '"><a href="' . tk_h($a ? self::u(['bearbeiten' => (int)$a['id']]) : self::u(['neu' => 1])) . '"' . ($schritt === 0 ? ' aria-current="true"' : '') . '><i>' . self::ico('checkliste') . '</i><span><strong>'
            . tk_h($a ? (string)$a['titel'] : 'Neuer Ablauf') . '</strong><small>' . tk_h($a ? self::zustaendig($a) . ' · ' . (Ablaeufe::INTERVALLE[$a['intervall']] ?? '') : 'Titel, Zuständig, Wiederholung') . '</small></span></a></li>';
        foreach ($schritte as $n => $s) {
            $an = (int)$s['id'] === $schritt;
            $o .= '<li class="' . ($an ? 'gew' : '') . '"><a href="' . tk_h(self::u(['bearbeiten' => (int)$a['id'], 'schritt' => (int)$s['id']])) . '"' . ($an ? ' aria-current="true"' : '') . '><i>' . ($n + 1) . '</i><span><strong>' . tk_h((string)$s['titel'])
                . '</strong><small>' . tk_h(Ablaeufe::ARTEN_KURZ[$s['art']] . ((string)$s['faellig'] !== '' ? ' · ' . Ablaeufe::faelligText((string)$s['faellig']) : '')) . '</small></span></a><span class="tk-ab-pfeile">';
            if ($n > 0) $o .= self::form('ablauf-schritt-schieben', ['ablauf' => (int)$a['id'], 'id' => (int)$s['id'], 'richtung' => '-1'], 'inline') . self::ib('hoch', 'Nach oben: ' . $s['titel'], '', 'ib klein') . '</form>';
            if ($n < count($schritte) - 1) $o .= self::form('ablauf-schritt-schieben', ['ablauf' => (int)$a['id'], 'id' => (int)$s['id'], 'richtung' => '1'], 'inline') . self::ib('runter', 'Nach unten: ' . $s['titel'], '', 'ib klein') . '</form>';
            $o .= '</span></li>';
        }
        $o .= '</ol>';
        if ($a && count($schritte) < Ablaeufe::MAX_SCHRITTE) $o .= '<p><a class="button ' . ($schritt === -1 ? 'primary' : 'secondary') . ' small mit-icon" href="' . tk_h(self::u(['bearbeiten' => (int)$a['id'], 'schritt' => 'neu'])) . '">' . self::ico('plus') . 'Schritt</a></p>';
        $o .= '</nav><section class="card tk-ab-schritt">' . ($schritt === 0 || !$a ? self::kopfFormular($a) : self::schrittFormular($a, $schritte, $gew)) . '</section></div>';
        return $o . '</div>';
    }

    private static function kopfFormular(?array $a): string {
        $ziel = $a ? ($a['art'] === 'alle' ? 'alle' : $a['art'] . ':' . $a['ziel']) : 'alle';
        $fest = implode(' ', array_diff(array_keys(Ablaeufe::INTERVALLE), ['bedarf']));
        $tage = $a && $a['intervall'] === 'bedarf' ? (int)$a['loesch_tage'] : Ablaeufe::LOESCH_TAGE;
        $o = '<h2>' . ($a ? 'Ablauf' : 'Neuer Ablauf') . '</h2>' . self::form('ablauf-speichern', ['id' => $a ? (int)$a['id'] : 0]) . '<div class="tk-felder">'
            . '<label>Titel<input type="text" name="titel" maxlength="80" required value="' . tk_h($a ? (string)$a['titel'] : '') . '"></label>'
            . '<label>Zuständig' . self::zielWahl($ziel) . '</label>'
            . '<label>Wiederholung<select name="intervall" data-intervall>';
        foreach (Ablaeufe::INTERVALLE as $k => $t) $o .= '<option value="' . $k . '"' . (($a['intervall'] ?? 'jahr') === $k ? ' selected' : '') . '>' . tk_h($t) . '</option>';
        $o .= '</select></label><label data-nur="' . $fest . '">Erster Durchgang beginnt am<input type="date" name="start" required value="' . tk_h($a && (string)$a['start'] !== '' ? (string)$a['start'] : date('Y-m-d')) . '"></label>'
            . '<label data-nur="bedarf">Abgeschlossene Durchgänge löschen nach Tagen<input type="text" name="loesch_tage" inputmode="numeric" maxlength="3" value="' . tk_h($tage > 0 ? (string)$tage : '') . '"><small class="muted">Vorgabe 30; leer = nie (nur ohne Patientennummer)</small></label></div>'
            . '<div data-nur="bedarf"><label class="check"><input type="checkbox" name="mit_nummer" value="1"' . ((int)($a['mit_nummer'] ?? 0) === 1 ? ' checked' : '') . '> Beim Starten nach der Patientennummer fragen</label></div>'
            . '<label>Hinweis <small class="muted">(freiwillig)</small><input type="text" name="hinweis" maxlength="300" value="' . tk_h($a ? (string)$a['hinweis'] : '') . '"></label>'
            . '<p class="muted tk-klein" data-nur="bedarf">Ein Durchgang beginnt nur mit „Neu starten“; mehrere dürfen gleichzeitig offen sein. Mit Patientennummer wird jeder Durchgang nach seinem Abschluss von selbst gelöscht.</p>'
            . '<p class="muted tk-klein" data-nur="' . $fest . '">Ein Durchgang beginnt am gewählten Tag und dann wieder nach der Wiederholung (z. B. jedes Jahr am selben Tag). Die Schritte erscheinen nacheinander bei den Zuständigen.</p>'
            . '<p class="actions"><button class="primary">' . ($a ? 'Speichern' : 'Ablauf anlegen') . '</button></p></form>';
        return $o;
    }

    /** @param list<array> $schritte */
    private static function schrittFormular(array $a, array $schritte, ?array $s): string {
        $art = (string)($s['art'] ?? 'haken');
        $o = '<h2>' . ($s ? 'Schritt bearbeiten' : 'Neuer Schritt') . '</h2>' . self::form('ablauf-schritt-speichern', ['ablauf' => (int)$a['id'], 'id' => $s ? (int)$s['id'] : 0], 'tk-ab-edform')
            . '<label>Titel<input type="text" name="titel" maxlength="120" required value="' . tk_h((string)($s['titel'] ?? '')) . '"></label>'
            . '<label>Hinweis <small class="muted">(freiwillig, erscheint beim Abarbeiten)</small><input type="text" name="hinweis" maxlength="300" value="' . tk_h((string)($s['hinweis'] ?? '')) . '"></label>'
            . '<label>Art<select name="art" data-intervall>';
        foreach (Ablaeufe::ARTEN as $k => $t) $o .= '<option value="' . $k . '"' . ($art === $k ? ' selected' : '') . '>' . tk_h($t) . '</option>';
        $o .= '</select></label><div class="tk-felder" data-nur="zahl rechnung"><label>Einheit <small class="muted">(z. B. Dosen)</small><input type="text" name="einheit" maxlength="12" value="' . tk_h((string)($s['einheit'] ?? '')) . '"></label></div>';
        // Rechnung: Grundlage = Zahl-Schritte davor
        $davor = [];
        foreach ($schritte as $x) {
            if ($s && (int)$x['id'] === (int)$s['id']) break;
            if ($x['art'] === 'zahl') $davor[] = $x;
        }
        $q = array_map('intval', array_filter(explode(',', (string)($s['quellen'] ?? ''))));
        $o .= '<div data-nur="rechnung"><fieldset class="tk-tage"><legend>Grundlage (Zahlen aus früheren Schritten)</legend>';
        if (!$davor) $o .= '<p class="muted">Davor gibt es noch keinen Schritt mit einer Zahl.</p>';
        foreach ($davor as $x) $o .= '<label class="check"><input type="checkbox" name="quellen[]" value="' . (int)$x['id'] . '"' . (in_array((int)$x['id'], $q, true) ? ' checked' : '') . '> ' . tk_h((string)$x['titel']) . '</label>';
        $o .= '<label class="check"><input type="checkbox" name="zusammen" value="1"' . ((int)($s['zusammen'] ?? 0) === 1 ? ' checked' : '') . '> zusammenzählen (sonst je Grundlage einzeln)</label></fieldset>'
            . '<div class="tk-felder"><label>Vorschläge zur Wahl<input type="text" name="vorschlaege" maxlength="80" value="' . tk_h(str_replace(';', '; ', (string)($s['vorschlaege'] ?? '0;+5 %;+10 %'))) . '"><small class="muted">z. B. „0; +5; +10 %“ – 0 = gleich viel, Semikolon trennt</small></label>'
            . '<label>Aufrunden auf volle<input type="text" name="runden" inputmode="numeric" maxlength="4" value="' . tk_h((int)($s['runden'] ?? 10) > 0 ? (string)(int)($s['runden'] ?? 10) : '') . '"><small class="muted">z. B. 10; leer = ganze Zahlen</small></label></div></div>'
            . '<div class="tk-felder" data-nur="link"><label>Adresse (https://…)<input type="url" name="link" maxlength="300" value="' . tk_h((string)($s['link'] ?? '')) . '"></label></div>';
        // Fälligkeit
        $f = (string)($s['faellig'] ?? '');
        $fa = str_starts_with($f, 'tage:') ? 'tage' : (str_starts_with($f, 'datum:') ? 'datum' : 'sofort');
        $tage = $fa === 'tage' ? substr($f, 5) : '';
        $datum = '';
        $jahr = '0';
        if ($fa === 'datum' && preg_match('/^datum:([0-9]{2})-([0-9]{2}):([01])$/D', $f, $m)) { $datum = $m[2] . '.' . $m[1] . '.'; $jahr = $m[3]; }
        $erster = !$s ? !$schritte : (int)$schritte[0]['id'] === (int)$s['id'];
        $o .= '<fieldset class="tk-ab-faellig"><legend>Fällig</legend>'
            . '<label class="check"><input type="radio" name="faellig_art" value="sofort"' . ($fa === 'sofort' ? ' checked' : '') . '> ' . ($erster ? 'zu Beginn des Durchgangs' : 'sobald der vorige Schritt erledigt ist') . '</label>'
            . '<label class="check"><input type="radio" name="faellig_art" value="tage"' . ($fa === 'tage' ? ' checked' : '') . '> <input class="tk-ab-kurz" type="text" name="faellig_tage" inputmode="numeric" maxlength="3" value="' . tk_h($tage) . '" aria-label="Tage"> Tage ' . ($erster ? 'nach Beginn des Durchgangs' : 'nach dem vorigen Schritt') . '</label>'
            . '<label class="check"><input type="radio" name="faellig_art" value="datum"' . ($fa === 'datum' ? ' checked' : '') . '> ab <input class="tk-ab-kurz" type="text" name="faellig_datum" maxlength="6" placeholder="TT.MM." value="' . tk_h($datum) . '" aria-label="Tag und Monat"> '
            . '<select name="faellig_jahr" aria-label="Jahr"><option value="0"' . ($jahr === '0' ? ' selected' : '') . '>im Jahr des Beginns</option><option value="1"' . ($jahr === '1' ? ' selected' : '') . '>im Folgejahr</option></select></label>'
            . '</fieldset><p class="actions"><button class="primary">' . ($s ? 'Speichern' : 'Schritt anlegen') . '</button>'
            . ($s ? ' <a class="button secondary" href="' . tk_h(self::u(['bearbeiten' => (int)$a['id']])) . '">Abbrechen</a>' : '') . '</p></form>';
        if ($s) $o .= self::form('ablauf-schritt-loeschen', ['ablauf' => (int)$a['id'], 'id' => (int)$s['id']], 'tk-ab-zurueck') . '<button class="link" data-loeschen="Schritt mit seinen Einträgen löschen?">Schritt löschen</button></form>';
        return $o;
    }
}
