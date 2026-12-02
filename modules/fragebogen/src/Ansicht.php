<?php
declare(strict_types=1);
namespace KienzleFragebogen;

/** Seiten des Moduls (Entwurf A vom 01.12.2026: Liste links, Antworten und „Neuen Fragebogen schicken“ rechts). Alle Texte maskiert. */
final class Ansicht {
    public const MELDUNGEN = [
        'eingeladen' => 'Einladung angelegt.', 'gesendet' => 'Link verschickt.', 'zurueck' => 'Einladung zurückgezogen; der Link gilt nicht mehr.', 'weg' => 'Fragebogen gelöscht.',
        'frei' => 'Freigegeben. Der Fragebogen kann jetzt abgelegt werden.', 'abgelegt' => 'Als PDF in der T2med-Akte abgelegt.', 'abgleich' => 'Mit dem Briefkasten abgeglichen.',
        'bogen' => 'Fragebogen gespeichert.', 'bogen-weg' => 'Fragebogen gelöscht.', 'einst' => 'Einstellungen gespeichert.', 'bk' => 'Briefkasten verbunden.', 'bk-weg' => 'Verbindung zum Briefkasten getrennt.',
        'import' => 'Fragebogen übernommen.', 'abgelegt-mehr' => 'Als PDF in der T2med-Akte abgelegt; Akteneintrag bzw. Kontaktdaten übernommen.',
        'uebersetzt' => 'Freitexte übersetzt (maschinell, auf diesem Server).', 'nichts-zu-uebersetzen' => 'Es gibt keine Freitexte zum Übersetzen.',
        'muster' => 'Mitgelieferte Muster hinzugefügt (ausgeschaltet; bitte prüfen und einschalten).', 'sprache-deepl' => 'Mit DeepL übersetzt. Bitte prüfen und bei Bedarf verbessern.',
        'sprache' => 'Sprachfassung gespeichert.', 'sprache-weg' => 'Sprachfassung gelöscht.',
        'archiviert' => 'Ins Archiv gelegt.', 'zurueckgeholt' => 'Aus dem Archiv zurückgeholt.', 'gedruckt' => 'Der QR-Code wird auf dem Bondrucker gedruckt.',
        'pad-weg' => 'Der QR-Code wird vom Pad genommen.',
        'kontakt-frage' => 'Als PDF in der T2med-Akte abgelegt. Der Patient hat andere Kontaktdaten angegeben – bitte unten entscheiden.',
        'kontakt-ja' => 'Telefonnummer bzw. E-Mail-Adresse in T2med ersetzt.', 'kontakt-nein' => 'Die neuen Kontaktdaten stehen als Akteneintrag in T2med; die Patientendaten bleiben unverändert.',
        'kontakt-spaeter' => 'Wahl gemerkt. Praxisherz führt sie aus, sobald der Patient in T2med mit „Fragebogen“ geöffnet wird.',
        'pad' => 'Der QR-Code erscheint gleich auf dem Unterschriftenpad. Der Patient scannt ihn mit dem Handy und tippt am Pad auf „Fertig“.',
    ];
    /** Pfad → [Knopftext, Symbol, Recht]; Einstellungen zuletzt. */
    public const SEITEN = ['/' => ['Start', 'liste', 'start'], '/vorlagen' => ['Vorlagen', 'dok', 'vorlagen'], '/einstellungen' => ['Einstellungen', 'zahn', 'admin']];
    private const SYMBOLE = [
        'liste' => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        'dok' => '<path d="M6 2h9l4 4v16H6zM9 10h7M9 14h7M9 18h4"/>',
        'zahn' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-2.8 1.2V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-2.8-1.2l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00-1.2-2.8H3a2 2 0 110-4h.1a1.7 1.7 0 001.2-2.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 002.8-1.2V3a2 2 0 114 0v.1a1.7 1.7 0 002.8 1.2l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 001.2 2.8H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
        'dreh' => '<path d="M21 12a9 9 0 01-15.5 6.2M3 12A9 9 0 0118.5 5.8"/><path d="M18 2v4h-4M6 22v-4h4"/>',
        'druck' => '<path d="M6 9V3h12v6M6 18H4v-7h16v7h-2M6 14h12v7H6z"/>',
        'sms' => '<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'auge' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'hoch' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'muell' => '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'stift' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'haken' => '<path d="M5 12l5 5 9-10"/>',
        'zurueck' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/>',
        'export' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'sprache' => '<path d="M4 5h9M8.5 3v2M6 5c0 4 3 7 6 8M11 5c0 3-3 6-6 8"/><path d="M13 21l4-9 4 9M14.5 18h5"/>',
        'import' => '<path d="M12 21V9M7 14l5-5 5 5M5 3h14"/>',
        'archiv' => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9M10 13h4"/>',
        'pad' => '<rect x="3" y="5" width="18" height="13" rx="2"/><path d="M7 14c2-3 3 1 5-1s2-2 5 0M9 21h6"/>',
        'bild' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM18 18h3v3"/>',
    ];

    public static string $csrf = '';
    /** @var array{start:bool,einladen:bool,lesen:bool,loeschen:bool,vorlagen:bool,admin:bool} */
    public static array $r = ['start' => true, 'einladen' => false, 'lesen' => false, 'loeschen' => false, 'vorlagen' => false, 'admin' => false];
    /** Bondrucker zugeordnet (Praxis → Drucker)? */
    public static bool $bon = false;
    /** Mindestens ein Unterschriftenpad im Modul Signatur eingerichtet? */
    public static bool $pad = false;
    /** Lokale Übersetzung (LibreTranslate) eingerichtet? */
    public static bool $lokal = false;
    /** DeepL eingerichtet? */
    public static bool $deepl = false;

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="kienzle-csrf" content="' . fb_h($csrf) . '"><link rel="stylesheet" href="' . fb_h($base) . '/assets/fragebogen.css' . $v('fragebogen.css') . '">'
            . '<script src="' . fb_h($base) . '/assets/fragebogen.js' . $v('fragebogen.js') . '" defer></script>';
    }

    public static function ico(string $name): string {
        return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . self::SYMBOLE[$name] . '</svg>';
    }
    private static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null);
        return fb_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }
    private static function form(string $aktion, array $felder = [], string $klasse = '', string $ziel = ''): string {
        $o = '<form method="post"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($ziel !== '' ? ' action="' . fb_h($ziel) . '"' : '') . '><input type="hidden" name="kienzle-csrf" value="' . fb_h(self::$csrf)
            . '"><input type="hidden" name="aktion" value="' . fb_h($aktion) . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . fb_h((string)$k) . '" value="' . fb_h((string)$w) . '">';
        return $o;
    }
    private static function ib(string $symbol, string $titel, string $klasse = '', string $extra = ''): string {
        return '<button class="ib' . ($klasse !== '' ? ' ' . $klasse : '') . '" type="submit" title="' . fb_h($titel) . '" aria-label="' . fb_h($titel) . '"' . $extra . '>' . self::ico($symbol) . '</button>';
    }
    private static function tag(string $text, string $art = ''): string { return '<span class="tag' . ($art !== '' ? ' ' . $art : '') . '">' . fb_h($text) . '</span>'; }
    private static function datum(string $iso): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $iso) ? substr($iso, 8, 2) . '.' . substr($iso, 5, 2) . '.' . substr($iso, 0, 4) : ''; }
    private static function wann(int $t): string {
        if ($t <= 0) return '';
        $tag = date('Y-m-d', $t);
        return ($tag === date('Y-m-d') ? 'heute' : ($tag === date('Y-m-d', time() - 86400) ? 'gestern' : date('d.m.', $t))) . ' ' . date('H:i', $t);
    }

    public static function meldung(?string $ok, ?string $fehler): string {
        if ($fehler !== null && $fehler !== '') return '<p class="error" role="alert">' . fb_h($fehler) . '</p>';
        return $ok !== null && isset(self::MELDUNGEN[$ok]) ? '<p class="notice" role="status">' . fb_h(self::MELDUNGEN[$ok]) . '</p>' : '';
    }

    public static function kopfzeile(string $route, int $zahl = 0, string $titel = 'Fragebogen'): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Anwendungen</p><h1>' . fb_h($titel) . '</h1></div><nav class="start-tools" aria-label="Fragebogen">';
        foreach (self::SEITEN as $pfad => [$text, $symbol, $recht]) {
            if (!self::$r[$recht]) continue;
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . fb_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . fb_h($text)
                . ($pfad === '/' && $zahl > 0 ? '<span class="zaehler">' . $zahl . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    // ---- Startseite --------------------------------------------------------------------------------------------------------

    private static function zeile(array $e, bool $aktiv, string $reiter): string {
        $farbe = match ($e['status']) { 'ausgefuellt' => (int)$e['geb_ok'] === 0 ? 'rot' : 'blau', 'neu', 'offen' => 'gelb', 'abgelegt' => 'gruen', default => 'grau' };
        $marken = match ($e['status']) {
            'ausgefuellt' => self::tag('ausgefüllt', 'ok') . ((int)$e['geb_ok'] === 0 ? self::tag('Geb.-Datum falsch', 'err') : '') . (($e['auto_fehler'] ?? '') !== '' ? self::tag('T2med-Fehler', 'err') : ''),
            'neu' => self::tag('wird übertragen', 'warn'),
            'offen' => implode('', array_map(static fn($w) => self::tag(['qr' => 'QR-Code', 'pad' => 'Pad', 'sms' => 'SMS', 'email' => 'E-Mail'][$w] ?? $w), array_filter(explode(',', (string)$e['wege'])))),
            'abgelegt' => self::tag('in T2med', 'ok') . (($e['kontakt_offen'] ?? '') !== '' ? self::tag('Kontakt prüfen', 'warn') : ''),
            'zurueckgezogen' => self::tag('zurückgezogen'),
            default => self::tag('abgelaufen'),
        };
        $zeit = match ($e['status']) {
            'ausgefuellt' => self::wann((int)$e['ausgefuellt']) . ' ausgefüllt',
            'abgelegt' => 'abgelegt ' . self::wann((int)$e['abgelegt']),
            'neu', 'offen' => 'verschickt ' . self::wann((int)$e['erstellt']) . ' · gilt bis ' . date('d.m.', (int)$e['ablauf']),
            default => 'bis ' . date('d.m.Y', (int)$e['ablauf']),
        };
        $wert = $e['punkte'] !== null ? (int)$e['punkte'] . ' Pkt.' : '';
        return '<div class="vg-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" data-suche="' . fb_h(mb_strtolower($e['name'] . ' ' . $e['titel'])) . '" data-bogen="' . fb_h($e['titel']) . '">'
            . '<a class="vg-zeile-kopf" href="' . fb_h(self::u('/', ['reiter' => $reiter, 'id' => $e['id']])) . '"' . ($aktiv ? ' aria-current="true"' : '') . '><span><strong>' . fb_h($e['name']) . '</strong><small>' . fb_h($e['titel']) . '</small></span>'
            . ($wert !== '' ? '<span class="vg-wert">' . fb_h($wert) . '</span>' : '') . '</a><div class="vg-fuss"><small>' . fb_h($zeit) . '</small><div class="vg-marken">' . $marken . '</div></div>'
            . self::zeilenKnoepfe($e, $reiter) . '</div>';
    }

    /** Runde Knöpfe je Zeile: Archivieren bzw. Zurückholen (Recht „lesen“), Löschen (eigenes Recht „loeschen“, mit Rückfrage). */
    private static function zeilenKnoepfe(array $e, string $reiter): string {
        $o = '';
        $felder = ['id' => $e['id'], 'reiter' => $reiter];
        if (self::$r['lesen'] && (int)($e['archiviert'] ?? 0) === 1) $o .= self::form('zurueckholen', $felder) . self::ib('zurueck', 'Aus dem Archiv zurückholen') . '</form>';
        elseif (self::$r['lesen'] && Einladungen::archivierbar($e)) $o .= self::form('archivieren', $felder) . self::ib('archiv', 'Archivieren') . '</form>';
        if (self::$r['loeschen'] && Einladungen::archivierbar($e)) $o .= self::form('loeschen', $felder) . self::ib('muell', 'Löschen', 'rot', ' data-loeschen="Fragebogen von ' . fb_h($e['name']) . ' löschen?"') . '</form>';
        return $o !== '' ? '<div class="vg-fuss"><span class="vg-aktionen">' . $o . '</span></div>' : '';
    }

    private static function spalte(string $reiter, string $aktiv, array $zaehler): string {
        $liste = Einladungen::liste($reiter);
        $o = '<aside class="vg-spalte"><div class="vg-kopf"><h2>Fragebögen</h2>' . self::form('abgleich', [], 'inline') . self::ib('dreh', 'Jetzt mit dem Briefkasten abgleichen') . '</form></div><nav class="vg-reiter">';
        foreach (Einladungen::REITER as $r => $t) {
            if (!self::$r['lesen'] && in_array($r, ['ausgefuellt', 'abgelegt', 'archiv'], true)) continue;
            $o .= '<a class="vg-tab' . ($r === $reiter ? ' on' : '') . '" href="' . fb_h(self::u('/', ['reiter' => $r])) . '">' . fb_h($t)
                . ($zaehler[$r] > 0 && !in_array($r, ['abgelegt', 'archiv'], true) ? '<span class="n">' . $zaehler[$r] . '</span>' : '') . '</a>';
        }
        $o .= '</nav><input type="search" placeholder="Name oder Fragebogen suchen" aria-label="Suchen" data-fb-suche>';
        $boegen = array_values(array_unique(array_column($liste, 'titel')));
        if (count($boegen) > 1) {
            $o .= '<div class="vg-chips"><button type="button" class="vg-chip on" data-fb-chip="">Alle</button>';
            foreach (array_slice($boegen, 0, 8) as $t) $o .= '<button type="button" class="vg-chip" data-fb-chip="' . fb_h($t) . '">' . fb_h(mb_strimwidth($t, 0, 22, '…')) . '</button>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-liste">';
        foreach ($liste as $e) $o .= self::zeile($e, $e['id'] === $aktiv, $reiter);
        if (!$liste) $o .= '<p class="vg-leer">' . fb_h(match ($reiter) { 'ausgefuellt' => 'Keine ausgefüllten Fragebögen.', 'verschickt' => 'Keine offenen Einladungen.', 'abgelegt' => 'Noch nichts abgelegt.', 'archiv' => 'Das Archiv ist leer.', default => 'Nichts abgelaufen.' }) . '</p>';
        return $o . '</div></aside>';
    }

    /** Antworten als Tabelle (Skalen als Punktreihe), Unterschriften als Bild. */
    private static function antworten(array $e, array $inhalt): string {
        $antworten = (array)($inhalt['antworten'] ?? []);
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
            if ($b['typ'] === 'skala') {
                $punkte = '';
                for ($i = $b['min']; $i <= $b['max']; $i++) $punkte .= '<span class="fb-punkt' . ($w === $i ? ' an' : '') . '">' . $i . '</span>';
                $o .= '<tr><td>' . fb_h($b['frage']) . ($b['links'] !== '' ? '<small>' . fb_h($b['links']) . ' … ' . fb_h($b['rechts']) . '</small>' : '') . '</td><td class="fb-skala">' . $punkte . '</td></tr>';
            } elseif ($b['typ'] === 'unterschrift' && is_string($w) && Boegen::png($w) !== null) {
                $o .= '<tr><td>' . fb_h($b['frage']) . '</td><td><img class="fb-unterschrift" alt="Unterschrift" src="' . fb_h($w) . '"></td></tr>';
            } else {
                $ue = isset($uebersetzt[$b['id']]) && is_string($uebersetzt[$b['id']]) ? '<small class="fb-uebers">Übersetzung' . ($von !== '' && $von !== 'Deutsch' ? ' aus dem ' . fb_h(preg_replace('/sch$/u', 'schen', $von) ?? $von) : '') . ' (maschinell): '
                    . nl2br(fb_h($uebersetzt[$b['id']])) . '</small>' : '';
                $o .= '<tr><td>' . fb_h($b['frage']) . '</td><td class="' . ($w === null ? 'leer' : '') . '">' . nl2br(fb_h(Boegen::antwortText($b, $w))) . $ue . '</td></tr>';
            }
        }
        return $o . '</table>';
    }

    private static function detail(\KienzleModul $k, array $e, string $reiter): string {
        $hier = ['reiter' => $reiter, 'id' => $e['id']];
        $o = '<section class="card fb-detail">';
        if ((int)($e['archiviert'] ?? 0) === 1) $o .= '<p class="fb-hinweis">Im Archiv. ' . (self::$r['lesen'] ? self::form('zurueckholen', $hier, 'inline') . '<button class="secondary mit-icon">' . self::ico('zurueck') . 'Zurückholen</button></form>' : '') . '</p>';
        if (in_array($e['status'], ['ausgefuellt', 'abgelegt'], true)) {
            if (!self::$r['lesen']) return $o . '<p class="muted">Zum Ansehen der Antworten fehlt Ihnen das Recht.</p></section>';
            $inhalt = Einladungen::antworten($k, $e);
            $tags = $e['status'] === 'abgelegt' ? self::tag('abgelegt ' . self::wann((int)$e['abgelegt']) . ($e['abgelegt_von'] !== '' ? ' von ' . $e['abgelegt_von'] : ''), 'ok') : self::tag('ausgefüllt ' . self::wann((int)$e['ausgefuellt']), 'ok');
            $tags .= match ((int)$e['geb_ok']) { 1 => $e['freigegeben_von'] !== '' ? self::tag('Geburtsdatum geprüft', 'ok') : self::tag('Geburtsdatum stimmt', 'ok'), 0 => self::tag('Geburtsdatum passt nicht', 'err'), default => '' };
            $o .= '<div class="fb-detail-kopf"><div><div class="fb-tags">' . $tags . '</div><h2>' . fb_h($e['titel']) . '</h2><p class="muted">' . fb_h($e['name']) . ($e['geburtsdatum'] !== '' ? ' · geb. ' . self::datum($e['geburtsdatum']) : '') . '</p></div>';
            if ($e['punkte'] !== null) {
                $stufe = Boegen::stufe($e['bogen'], (int)$e['punkte']);
                $o .= '<div class="fb-wert"><b>' . (int)$e['punkte'] . '</b><small>von ' . Boegen::hoechstens($e['bogen']) . ($stufe !== '' ? ' · ' . fb_h($stufe) : '') . '</small></div>';
            } else {
                foreach (array_slice(array_filter(Boegen::ergebnisse($e['bogen'], (array)($inhalt['antworten'] ?? [])), static fn($x) => $x['wert'] !== null), 0, 2) as $er) {
                    $o .= '<div class="fb-wert"><b>' . fb_h($er['text']) . '</b><small>' . fb_h($er['titel']) . ($er['stufe'] !== '' ? ' · ' . fb_h($er['stufe']) : '') . '</small></div>';
                }
            }
            $o .= '</div>';
            if ((int)$e['geb_ok'] === 0) {
                $o .= '<div class="fb-warnung"><p><b>Das eingegebene Geburtsdatum (' . fb_h(self::datum((string)($inhalt['geburtsdatum'] ?? ''))) . ') passt nicht zum Patienten.</b> Vielleicht hat jemand anderes den Link benutzt. '
                    . 'Bitte mit dem Patienten klären, bevor der Bogen in die Akte kommt.</p>' . self::form('freigeben', ['id' => $e['id']]) . '<button class="secondary mit-icon">' . self::ico('haken') . 'Geprüft – freigeben</button></form></div>';
            }
            $sprache = (string)($inhalt['sprache'] ?? 'de');
            $freitexte = Einladungen::freitexte($e, $inhalt);
            if ($sprache !== 'de') $o .= '<p class="fb-hinweis">Ausgefüllt auf ' . fb_h(Boegen::SPRACHEN_DE[$sprache] ?? $sprache) . '. Auswahlantworten stehen hier auf Deutsch; Freitexte so, wie sie geschrieben wurden.</p>';
            $o .= self::antworten($e, $inhalt);
            if ($freitexte && self::$lokal) {
                $o .= self::form('uebersetzen', ['id' => $e['id']], 'fb-uebersetzen') . '<button class="secondary mit-icon">' . self::ico('sprache') . (isset($inhalt['uebersetzt']) ? 'Erneut übersetzen' : 'Freitexte übersetzen')
                    . '</button> <small class="muted">auf diesem Server, die Texte verlassen ihn nicht</small></form>';
            } elseif ($freitexte && $sprache !== 'de') {
                $o .= '<p class="muted klein">Freitexte übersetzen: Dafür unter Einrichtung → Verbindungen „Übersetzung auf diesem Server“ einrichten (Admin).</p>';
            }
            $mess = Boegen::messwerte($e['bogen'], (array)($inhalt['antworten'] ?? []));
            if ($mess) $o .= '<p class="muted klein fb-messwerte">Für T2med vorgemerkt: ' . fb_h(implode(', ', array_map(static fn($k, $v) => Boegen::T2MED[$k][0] . ' ' . str_replace('.', ',', (string)$v) . ' ' . Boegen::T2MED[$k][1], array_keys($mess), $mess)))
                . '. Als Messwert überträgt Praxisherz das, sobald T2med es über die Schnittstelle erlaubt; bis dahin steht es im Akteneintrag.</p>';
            if ($e['bogen']['akte'] ?? true) $o .= '<details class="fold fb-akte"><summary>Akteneintrag für T2med (Vorschau, Kürzel ' . fb_h((string)($e['bogen']['kuerzel'] ?? 'FB')) . ')</summary><p class="fb-akte-text">'
                . fb_h(Boegen::akteText($e['bogen'], $inhalt, (string)$e['titel'])) . '</p></details>';
            $o .= '<div class="fb-aktionen">';
            if ($e['status'] === 'ausgefuellt') {
                $o .= self::form('ablegen', ['id' => $e['id']], 'fb-ablegen') . '<input type="hidden" name="kontext" value="" data-fb-kontext>'
                    . '<button class="primary mit-icon" data-fb-ablegen data-pid="' . fb_h($e['pid']) . '" data-geb="' . fb_h($e['geburtsdatum']) . '" data-name="' . fb_h($e['name']) . '"'
                    . ((int)$e['geb_ok'] === 0 ? ' disabled data-gesperrt' : '') . '>' . self::ico('hoch') . 'In T2med ablegen</button>'
                    . '<span class="fb-ablage-wahl">' . (($e['bogen']['akte'] ?? true) ? '<label class="fb-check"><input type="checkbox" name="akte" value="1" checked> mit Akteneintrag</label>' : '')
                    . '</span></form>';
            }
            $o .= '<a class="button secondary mit-icon" href="' . fb_h(self::u('/pdf/' . $e['id'])) . '" target="_blank" rel="noopener">' . self::ico('auge') . 'PDF ansehen</a>'
                . '<span class="rechts">' . ((int)($e['archiviert'] ?? 0) === 0 ? self::form('archivieren', $hier, 'inline') . self::ib('archiv', 'Archivieren') . '</form>' : '')
                . (self::$r['loeschen'] ? self::form('loeschen', $hier, 'inline') . self::ib('muell', 'Fragebogen löschen', 'rot', ' data-loeschen="Fragebogen mit allen Antworten löschen?"') . '</form>' : '') . '</span></div>';
            if ($e['status'] === 'ausgefuellt') $o .= '<p class="muted klein" data-fb-ablage-hinweis>' . (Einladungen::einstellungen()['automatisch'] && (int)$e['geb_ok'] === 1
                ? 'Wird automatisch in T2med abgelegt, sobald der Patient in T2med mit „Fragebogen“ geöffnet ist (oder in den letzten 4 Stunden war).'
                : 'Zum Ablegen den Patienten in T2med öffnen und dort „Fragebogen“ klicken – dann genügt ein Klick hier.') . '</p>';
            if (($e['auto_fehler'] ?? '') !== '') $o .= '<p class="error">Automatische Übertragung: ' . fb_h((string)$e['auto_fehler']) . '</p>';
            $o .= self::kontaktFrage($k, $e);
            return $o . '</section>';
        }
        if (in_array($e['status'], ['neu', 'offen'], true)) {
            $link = Postfach::eingerichtet() ? Einladungen::link($e) : '';
            $o .= '<div class="fb-detail-kopf"><div><div class="fb-tags">' . self::tag($e['status'] === 'neu' ? 'wird übertragen' : 'verschickt', 'warn') . self::tag('gilt bis ' . date('d.m.Y', (int)$e['ablauf'])) . '</div><h2>' . fb_h($e['titel']) . '</h2>'
                . '<p class="muted">' . fb_h($e['name']) . ($e['geburtsdatum'] !== '' ? ' · geb. ' . self::datum($e['geburtsdatum']) : '') . ($e['sms_hash'] !== '' ? ' · mit SMS-Code' : '') . '</p></div></div>';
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
                    . self::form('pad-weg', $hier, 'inline') . '<button class="primary mit-icon">' . self::ico('zurueck') . 'Vom Pad nehmen</button></form></div>';
            }
            if ($link !== '') {
                $o .= '<div class="fb-qr"><div class="fb-qr-bild">' . Qr::svg($link, 'role="img" aria-label="QR-Code zum Fragebogen"') . '</div><div><p>Der Patient kann den Code auch direkt vom Bildschirm scannen.</p>'
                    . '<p class="fb-link"><code>' . fb_h($link) . '</code></p>';
                if (self::$r['einladen']) {
                    $o .= '<div class="fb-aktionen">' . self::form('senden', $hier + ['weg' => 'druck'], 'inline') . '<button class="primary mit-icon"' . (self::$bon ? '' : ' disabled title="Kein Bondrucker zugeordnet (Praxis → Drucker)"') . '>'
                        . self::ico('druck') . 'Erneut drucken</button></form>'
                        . self::form('senden', $hier + ['weg' => 'pad'], 'inline') . '<button class="secondary mit-icon"' . (self::$pad ? '' : ' disabled title="Kein Unterschriftenpad eingerichtet (Modul Signatur)"') . '>'
                        . self::ico('pad') . 'Am Pad zeigen</button></form>'
                        . self::form('senden', $hier + ['weg' => 'sms'], 'inline') . '<button class="secondary mit-icon"' . (Einladungen::handy((string)$e['telefon']) === '' ? ' disabled title="Keine Handynummer"' : '') . '>' . self::ico('sms') . 'Per SMS</button></form>'
                        . self::form('senden', $hier + ['weg' => 'email'], 'inline') . '<button class="secondary mit-icon"' . ($e['email'] === '' ? ' disabled title="Keine E-Mail-Adresse"' : '') . '>' . self::ico('mail') . 'Per E-Mail</button></form></div>';
                }
                $o .= '</div></div>';
            }
            if (self::$r['einladen']) $o .= '<div class="fb-aktionen">' . self::form('zurueckziehen', ['id' => $e['id']], 'rechts') . '<button class="secondary mit-icon" data-loeschen="Einladung zurückziehen? Der Link gilt dann nicht mehr.">'
                . self::ico('zurueck') . 'Zurückziehen</button></form></div>';
            return $o . '</section>';
        }
        $o .= '<div class="fb-tags">' . self::tag($e['status'] === 'zurueckgezogen' ? 'zurückgezogen' : 'abgelaufen') . '</div><h2>' . fb_h($e['titel']) . '</h2><p class="muted">' . fb_h($e['name'])
            . ' · Link galt bis ' . date('d.m.Y', (int)$e['ablauf']) . '. Nicht ausgefüllt.</p>';
        $knoepfe = (self::$r['lesen'] && (int)($e['archiviert'] ?? 0) === 0 ? self::form('archivieren', $hier, 'inline') . self::ib('archiv', 'Archivieren') . '</form>' : '')
            . (self::$r['loeschen'] ? self::form('loeschen', $hier, 'inline') . self::ib('muell', 'Einladung löschen', 'rot', ' data-loeschen="Einladung löschen?"') . '</form>' : '');
        if ($knoepfe !== '') $o .= '<div class="fb-aktionen"><span class="rechts">' . $knoepfe . '</span></div>';
        return $o . '</section>';
    }

    /** Andere Telefonnummer/E-Mail als in T2med: Entscheidung des Praxisteams (Wunsch des Nutzers). */
    private static function kontaktFrage(\KienzleModul $k, array $e): string {
        $d = Uebertragung::kontaktOffen($k, $e);
        if (!$d) return '';
        $zeilen = '';
        if (($d['telefon'] ?? '') !== '') $zeilen .= '<li>Telefonnummer: <b>' . fb_h((string)$d['telefon']) . '</b> <small class="muted">(in T2med: ' . fb_h($d['t2_telefon'] !== '' ? (string)$d['t2_telefon'] : 'keine') . ')</small></li>';
        if (($d['email'] ?? '') !== '') $zeilen .= '<li>E-Mail-Adresse: <b>' . fb_h((string)$d['email']) . '</b> <small class="muted">(in T2med: ' . fb_h($d['t2_email'] !== '' ? (string)$d['t2_email'] : 'keine') . ')</small></li>';
        $o = '<div class="fb-kontaktfrage"><p><b>Der Patient hat andere Kontaktdaten angegeben.</b></p><ul>' . $zeilen . '</ul>';
        if (($d['wahl'] ?? '') !== '') {
            return $o . '<p class="muted klein">Gewählt: ' . ($d['wahl'] === 'ja' ? 'in T2med ersetzen' : 'nur als Akteneintrag')
                . '. Wird ausgeführt, sobald der Patient in T2med mit „Fragebogen“ geöffnet wird.</p></div>';
        }
        if (!self::$r['lesen']) return $o . '</div>';
        $f = ['id' => $e['id']];
        return $o . '<p>In T2med übernehmen?</p><div class="fb-aktionen">' . self::form('kontakt-wahl', $f + ['wahl' => 'ja'], 'inline') . '<button class="primary mit-icon">' . self::ico('haken') . 'Ja, in T2med ersetzen</button></form>'
            . self::form('kontakt-wahl', $f + ['wahl' => 'nein'], 'inline') . '<button class="secondary mit-icon">' . self::ico('dok') . 'Nein, nur als Akteneintrag</button></form></div></div>';
    }

    private static function einladen(\KienzleModul $k): string {
        $boegen = Boegen::alle(true);
        $o = '<section class="card fb-einladen" id="einladen"><h2>Neuen Fragebogen schicken</h2>';
        if (!Postfach::eingerichtet()) $o .= '<p class="fb-warnung">Der Briefkasten ist noch nicht verbunden' . (self::$r['admin'] ? ' (<a href="' . fb_h(self::u('/einstellungen')) . '">Einstellungen</a>)' : ' – bitte den Admin fragen') . '. Einladungen werden erst danach erreichbar.</p>';
        if (!$boegen) return $o . '<p class="muted">Kein Fragebogen eingeschaltet' . (self::$r['vorlagen'] ? ' (<a href="' . fb_h(self::u('/vorlagen')) . '">Vorlagen</a>)' : '') . '.</p></section>';
        $o .= self::form('einladen') . '<input type="hidden" name="kontext" value="" data-fb-kontext><fieldset class="fb-kacheln"><legend>Fragebogen</legend>';
        foreach ($boegen as $i => $b) {
            $fragen = count(array_filter($b['daten']['bausteine'] ?? [], static fn($x) => $x['typ'] !== 'info'));
            $o .= '<label class="fb-kachel"><input type="radio" name="bogen" value="' . $b['id'] . '"' . ($i === 0 ? ' checked' : '') . ' required><b>' . fb_h($b['titel']) . '</b><small>'
                . fb_h($b['kurz'] !== '' ? $b['kurz'] : $fragen . ' Fragen') . '</small></label>';
        }
        $faktor = Einladungen::einstellungen()['faktor'];
        $n = $k->nachrichtenBereit();
        $o .= '</fieldset><fieldset class="fb-patient-felder" data-fb-felder><legend>Patient <small data-fb-quelle>(von Hand – oder in T2med beim Patienten „Fragebogen“ klicken)</small></legend><div class="fb-raster">'
            . '<label>Name<input name="name" maxlength="80" autocomplete="off" required data-fb-feld="name"></label>'
            . '<label>Geburtsdatum<input type="date" name="geburtsdatum" required data-fb-feld="geburtsdatum"></label>'
            . '<label>Geschlecht<select name="geschlecht" data-fb-feld="geschlecht"><option value="">unbekannt</option><option value="w">weiblich</option><option value="m">männlich</option><option value="d">divers</option></select></label>'
            . '<label>Handynummer<input name="telefon" maxlength="40" inputmode="tel" autocomplete="off" data-fb-feld="telefon"></label>'
            . '<label>E-Mail<input type="email" name="email" maxlength="254" autocomplete="off" data-fb-feld="email"></label></div>'
            . ($faktor === 'waehlen' ? '<label class="fb-check"><input type="checkbox" name="sms_code" value="1"> Zusätzlich einen Code per SMS verlangen</label>' : '')
            . ($faktor === 'sms' ? '<p class="muted klein">Der Patient bekommt zusätzlich einen Code per SMS (Einstellungen).</p>' : '') . '</fieldset>'
            . '<p class="fb-weg-frage">Wie bekommt der Patient den Fragebogen? Ein Klick legt die Einladung an und druckt bzw. verschickt sofort.</p>'
            . '<div class="fb-aktionen"><button class="primary mit-icon" name="weg" value="druck"' . (self::$bon ? '' : ' disabled title="Kein Bondrucker zugeordnet (Praxis → Drucker)"') . '>' . self::ico('druck') . 'QR-Code drucken</button>'
            . '<button class="secondary mit-icon" name="weg" value="pad"' . (self::$pad ? '' : ' disabled title="Kein Unterschriftenpad eingerichtet (Modul Signatur)"') . '>' . self::ico('pad') . 'Am Pad zeigen</button>'
            . '<button class="secondary mit-icon" name="weg" value="sms"' . ($n['sms'] ? '' : ' disabled title="SMS ist in der Basis nicht eingerichtet"') . '>' . self::ico('sms') . 'Per SMS</button>'
            . '<button class="secondary mit-icon" name="weg" value="email"' . ($n['mail'] ? '' : ' disabled title="E-Mail ist in der Basis nicht eingerichtet"') . '>' . self::ico('mail') . 'Per E-Mail</button>'
            . '<button class="secondary mit-icon" name="weg" value="qr" title="Nur anlegen; der QR-Code steht dann hier am Bildschirm">' . self::ico('bild') . 'Am Bildschirm zeigen</button></div></form>';
        return $o . '<p class="muted klein">Gültig ' . Einladungen::einstellungen()['link_tage'] . ' Tage, nur einmal. Im Link stehen keine Patientendaten; zur Sicherheit fragt der Fragebogen nach dem Geburtsdatum.</p></section>';
    }

    public static function start(\KienzleModul $k, string $meldung, array $q): string {
        $zaehler = Einladungen::zaehler();
        $reiter = isset(Einladungen::REITER[$q['reiter'] ?? '']) ? (string)$q['reiter'] : (self::$r['lesen'] ? 'ausgefuellt' : 'verschickt');
        if (!self::$r['lesen'] && in_array($reiter, ['ausgefuellt', 'abgelegt', 'archiv'], true)) $reiter = 'verschickt';
        $e = is_string($q['id'] ?? null) ? Einladungen::eins($q['id']) : null;
        $rechts = '<div id="fb-patient" class="patient-karte" hidden><div class="pk-marke neutral"><span>Patient</span></div><div class="pk-text"><strong data-fb-p="name"></strong><span data-fb-p="info"></span></div>'
            . '<div class="pk-knoepfe"><button type="button" class="secondary" data-fb-patient-weg>Entfernen</button></div></div>';
        $eReiter = $e ? Einladungen::reiter($e['status'], (int)$e['archiviert']) : '';
        if ($e) $rechts .= self::detail($k, $e, $eReiter);
        if (self::$r['einladen']) $rechts .= self::einladen($k);
        return self::kopfzeile('/', self::$r['lesen'] ? $zaehler['ausgefuellt'] : 0) . $meldung . '<div class="fb-zw">' . self::spalte($e ? $eReiter : $reiter, $e ? $e['id'] : '', $zaehler) . '<div class="fb-rechts">' . $rechts . '</div></div>';
    }

    // ---- Bon zum Ausdrucken ------------------------------------------------------------------------------------------------

    public static function druck(array $e, string $praxis, string $base): string {
        $link = Einladungen::link($e);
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
        $o = self::kopfzeile('/vorlagen', 0, 'Fragebögen');
        $o .= $meldung;
        $id = (int)($q['id'] ?? 0);
        if ($id > 0 && is_string($q['sprache'] ?? null) && isset(Boegen::SPRACHEN[$q['sprache']])) {
            $b = Boegen::eins($id);
            if ($b) return $o . self::sprachfassung($b, $q['sprache']);
        }
        if ($id > 0 || ($q['neu'] ?? '') === '1') return $o . self::editor($id > 0 ? Boegen::eins($id) : null);
        $o .= '<div class="fb-werkzeuge"><a class="button primary mit-icon" href="' . fb_h(self::u('/vorlagen', ['neu' => '1'])) . '">' . self::ico('plus') . 'Neuer Fragebogen</a>'
            . '<label class="button secondary mit-icon fb-import">' . self::ico('import') . 'Importieren<input type="file" accept=".json,application/json" data-fb-import hidden></label>'
            . self::form('muster-neu', [], 'inline') . '<button class="secondary mit-icon" title="Aufnahmebogen, Datenschutz, Gesundheitsuntersuchung und CAT-Test in der neuesten Fassung zusätzlich anlegen">'
            . self::ico('plus') . 'Muster neu hinzufügen</button></form></div><section class="card"><ul class="fb-vorlagen">';
        foreach (Boegen::alle() as $b) {
            $fragen = count(array_filter($b['daten']['bausteine'] ?? [], static fn($x) => $x['typ'] !== 'info'));
            $o .= '<li><span class="mark-icon">' . self::ico('dok') . '</span><div><b>' . fb_h($b['titel']) . '</b> ' . ($b['aktiv'] ? self::tag('eingeschaltet', 'ok') : self::tag('aus'))
                . (($b['daten']['wertung']['aktiv'] ?? false) ? ' ' . self::tag('mit Punkten') : '')
                . implode('', array_map(static fn($c) => ' ' . self::tag(strtoupper($c)), array_keys($b['daten']['sprachen'] ?? []))) . '<small>' . fb_h($b['kurz']) . ' · ' . $fragen . ' Fragen · geändert ' . date('d.m.Y', $b['geaendert']) . '</small></div>'
                . '<a class="ib" href="' . fb_h(self::u('/vorlagen/export', ['id' => $b['id']])) . '" title="Als Datei sichern" aria-label="' . fb_h($b['titel']) . ' als Datei sichern">' . self::ico('export') . '</a>'
                . '<a class="ib" href="' . fb_h(self::u('/vorlagen', ['id' => $b['id']])) . '" title="Bearbeiten" aria-label="' . fb_h($b['titel']) . ' bearbeiten">' . self::ico('stift') . '</a>'
                . self::form('bogen-loeschen', ['id' => $b['id']], 'inline') . self::ib('muell', 'Fragebogen „' . $b['titel'] . '“ löschen', 'rot', ' data-loeschen="Fragebogen löschen?"') . '</form></li>';
        }
        return $o . '</ul></section><p class="muted klein">Verschickte Einladungen behalten den Stand des Fragebogens zum Zeitpunkt der Einladung.</p>';
    }

    private static function editor(?array $b): string {
        $d = $b['daten'] ?? ['einleitung' => '', 'bausteine' => [], 'wertung' => ['aktiv' => false, 'stufen' => []]];
        $stufen = implode("\n", array_map(static fn($s) => $s['ab'] . ': ' . $s['text'], $d['wertung']['stufen'] ?? []));
        $typen = Boegen::TYPEN;
        return '<section class="card fb-editor">' . self::form('bogen-speichern', ['id' => (int)($b['id'] ?? 0)], 'fb-editor-form')
            . '<input type="hidden" name="daten" value="" data-fb-daten-feld>'
            . '<script type="application/json" id="fb-daten">' . str_replace('</', '<\/', (string)json_encode(['bausteine' => $d['bausteine'], 'typen' => $typen, 'geschlechter' => Boegen::GESCHLECHTER, 'rechnungen' => Boegen::RECHNUNGEN], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)) . '</script>'
            . '<div class="fb-raster"><label>Titel<input name="titel" maxlength="80" required value="' . fb_h((string)($b['titel'] ?? '')) . '"></label>'
            . '<label>Kurzbeschreibung<input name="kurz" maxlength="120" value="' . fb_h((string)($b['kurz'] ?? '')) . '"></label></div>'
            . '<div class="fb-raster"><label class="fb-check"><input type="checkbox" name="aktiv" value="1"' . (($b['aktiv'] ?? true) ? ' checked' : '') . '> Eingeschaltet (kann verschickt werden)</label>'
            . '<label class="fb-check"><input type="checkbox" name="akte" value="1"' . (($d['akte'] ?? true) ? ' checked' : '') . '> Antworten als Akteneintrag in T2med schreiben</label>'
            . '<label>Kürzel des Akteneintrags<input name="kuerzel" maxlength="10" pattern="[A-Za-z0-9ÄÖÜäöü]{1,10}" value="' . fb_h((string)($d['kuerzel'] ?? 'FB')) . '"></label></div>'
            . '<label>Einleitung (erste Seite für den Patienten)<textarea name="einleitung" rows="3" maxlength="3000">' . fb_h((string)($d['einleitung'] ?? '')) . '</textarea></label>'
            . '<details class="fold"' . (($d['wertung']['aktiv'] ?? false) ? ' open' : '') . '><summary>Punkte zählen (Wertung)</summary><label class="fb-check"><input type="checkbox" name="wertung" value="1"'
            . (($d['wertung']['aktiv'] ?? false) ? ' checked' : '') . '> Punkte zusammenzählen (Skalen und Punkte der Antworten)</label>'
            . '<label>Stufen, je Zeile „ab Punkte: Text“<textarea name="stufen" rows="4" placeholder="0: geringe Belastung&#10;10: mittlere Belastung">' . fb_h($stufen) . '</textarea></label></details>'
            . '<h3>Fragen</h3><ol class="fb-bausteine" data-fb-bausteine></ol><div class="fb-aktionen"><select data-fb-neu-typ aria-label="Art des neuen Bausteins">'
            . implode('', array_map(static fn($k, $t) => '<option value="' . fb_h($k) . '">' . fb_h($t) . '</option>', array_keys($typen), $typen)) . '</select>'
            . '<button type="button" class="secondary mit-icon" data-fb-neu>' . self::ico('plus') . 'Baustein hinzufügen</button></div>'
            . '<div class="fb-aktionen fb-speichern"><button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button><a class="button secondary" href="' . fb_h(self::u('/vorlagen')) . '">Abbrechen</a></div>'
            . '<noscript><p class="error">Der Editor braucht JavaScript.</p></noscript></form></section>' . ($b ? self::sprachenKarte($b) : '');
    }

    /** Sprachfassungen eines Bogens: vorhandene ansehen/ändern, neue mit DeepL erzeugen. */
    private static function sprachenKarte(array $b): string {
        $da = $b['daten']['sprachen'] ?? [];
        $o = '<section class="card" id="sprachen"><h2>Sprachfassungen</h2><p class="muted">Der Patient wählt die Sprache auf der ersten Seite des Fragebogens. Antworten zum Ankreuzen erscheinen hier immer auf Deutsch; '
            . 'Freitexte lassen sich mit der lokalen Übersetzung ins Deutsche übersetzen.</p><ul class="fb-sprachen">';
        foreach (Boegen::SPRACHEN as $code => $name) {
            if ($code === 'de') continue;
            $vorhanden = isset($da[$code]);
            $o .= '<li><b>' . fb_h(Boegen::SPRACHEN_DE[$code]) . '</b> <small class="muted">' . fb_h($name) . '</small> ' . ($vorhanden ? self::tag('vorhanden', 'ok') : '')
                . ($vorhanden ? '<a class="ib" href="' . fb_h(self::u('/vorlagen', ['id' => $b['id'], 'sprache' => $code])) . '" title="Ansehen und verbessern" aria-label="' . fb_h(Boegen::SPRACHEN_DE[$code]) . ' ansehen">' . self::ico('stift') . '</a>' : '')
                . (self::$deepl ? self::form('sprache-deepl', ['id' => $b['id'], 'sprache' => $code], 'inline') . '<button class="ib" title="' . ($vorhanden ? 'Mit DeepL neu übersetzen (ersetzt Änderungen)' : 'Mit DeepL übersetzen')
                    . '" aria-label="' . fb_h(Boegen::SPRACHEN_DE[$code]) . ' mit DeepL übersetzen"' . ($vorhanden ? ' data-loeschen="Neu übersetzen? Eigene Änderungen gehen verloren."' : '') . '>' . self::ico('sprache') . '</button></form>' : '')
                . '</li>';
        }
        $o .= '</ul>';
        if (!self::$deepl) $o .= '<p class="muted klein">Für die Übersetzung mit DeepL unter Einrichtung → Verbindungen „Übersetzung (DeepL)“ einrichten (Admin). Es gehen nur Texte der Vorlage an DeepL, nie Antworten.</p>';
        return $o . '</section>';
    }

    /** Eine Sprachfassung: links Deutsch, rechts die Übersetzung zum Verbessern. */
    private static function sprachfassung(array $b, string $code): string {
        $sp = $b['daten']['sprachen'][$code] ?? ['titel' => '', 'einleitung' => '', 'bausteine' => []];
        $rtl = $code === 'ar' ? ' dir="rtl"' : '';
        $feld = static fn(string $name, string $wert, bool $lang = false): string => $lang
            ? '<textarea name="' . fb_h($name) . '" rows="3" lang="' . $code . '"' . $rtl . '>' . fb_h($wert) . '</textarea>'
            : '<input name="' . fb_h($name) . '" value="' . fb_h($wert) . '" lang="' . $code . '"' . $rtl . '>';
        $o = '<section class="card fb-sprachfassung"><div class="fb-detail-kopf"><div><h2>' . fb_h($b['titel']) . ' – ' . fb_h(Boegen::SPRACHEN_DE[$code]) . '</h2>'
            . '<p class="muted">Maschinell übersetzt – bitte von jemandem prüfen lassen, der die Sprache spricht.</p></div>'
            . '<a class="button secondary" href="' . fb_h(self::u('/vorlagen', ['id' => $b['id']])) . '#sprachen">Zurück zum Fragebogen</a></div>'
            . self::form('sprache-speichern', ['id' => $b['id'], 'sprache' => $code]) . '<table class="fb-sprachtabelle"><tr><th>Deutsch</th><th>' . fb_h(Boegen::SPRACHEN_DE[$code]) . '</th></tr>'
            . '<tr><td>' . fb_h($b['titel']) . '</td><td>' . $feld('titel_sprache', (string)($sp['titel'] ?? '')) . '</td></tr>'
            . '<tr><td>' . nl2br(fb_h((string)$b['daten']['einleitung'])) . '</td><td>' . $feld('einleitung_sprache', (string)($sp['einleitung'] ?? ''), true) . '</td></tr>';
        foreach ($b['daten']['bausteine'] as $x) {
            if ($x['typ'] === 'ergebnis') continue;
            $t = $sp['bausteine'][$x['id']] ?? [];
            foreach (Boegen::UEBERSETZBAR as $f) {
                if (($x[$f] ?? '') === '') continue;
                $o .= '<tr><td>' . nl2br(fb_h((string)$x[$f])) . '</td><td>' . $feld('t[' . $x['id'] . '][' . $f . ']', (string)($t[$f] ?? ''), $f === 'text') . '</td></tr>';
            }
            foreach ($x['optionen'] ?? [] as $i => $opt) {
                $o .= '<tr class="fb-opt"><td>– ' . fb_h($opt['text']) . '</td><td>' . $feld('t[' . $x['id'] . '][optionen][' . $i . ']', (string)($t['optionen'][$i] ?? '')) . '</td></tr>';
            }
        }
        return $o . '</table><div class="fb-aktionen"><button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button></form>'
            . self::form('sprache-loeschen', ['id' => $b['id'], 'sprache' => $code], 'rechts') . self::ib('muell', 'Sprachfassung löschen', 'rot', ' data-loeschen="Sprachfassung löschen?"') . '</form></div></section>';
    }

    // ---- Einstellungen ------------------------------------------------------------------------------------------------------

    public static function einstellungen(string $meldung): string {
        $e = Einladungen::einstellungen();
        $s = Postfach::stand();
        $o = self::kopfzeile('/einstellungen', 0, 'Einstellungen') . $meldung . '<section class="card" id="briefkasten"><h2>Briefkasten</h2>';
        if (Postfach::eingerichtet()) {
            $o .= '<p>Verbunden mit <code>' . fb_h(Postfach::adresse()) . '</code>. ' . ($s ? ($s['ok'] ? self::tag('Abgleich ' . self::wann((int)$s['zeit']), 'ok') : self::tag('Fehler ' . self::wann((int)$s['zeit']), 'err') . ' ' . fb_h($s['meldung'])) : self::tag('noch kein Abgleich', 'warn')) . '</p>'
                . '<div class="fb-aktionen">' . self::form('abgleich', ['zurueck' => 'einstellungen'], 'inline') . '<button class="secondary mit-icon">' . self::ico('dreh') . 'Verbindung prüfen</button></form>'
                . self::form('briefkasten-trennen', [], 'inline') . '<button class="secondary" data-loeschen="Verbindung trennen? Offene Einladungen bleiben im Briefkasten, werden aber nicht mehr abgeholt.">Trennen</button></form></div>';
        } else {
            $o .= '<p>Der Briefkasten ist ein kleines Programm auf einer eigenen Subdomain der Praxis (z. B. <code>fragebogen.praxis-beispiel.example.org</code>). Dort öffnen Patienten den Link; '
                . 'ihre Antworten liegen dort nur verschlüsselt, bis dieser Server sie abholt.</p>';
        }
        $o .= '<details class="how"' . (Postfach::eingerichtet() ? '' : ' open') . '><summary>' . (Postfach::eingerichtet() ? 'Adresse oder Schlüssel ändern' : 'Briefkasten verbinden') . '</summary>'
            . '<ol class="schritte"><li>Im Webspace eine Subdomain anlegen, z. B. <code>fragebogen.…</code>, mit SSL-Zertifikat und „immer HTTPS“.</li>'
            . '<li>Den Ordner <code>briefkasten</code> aus dem Praxisherz-Repository dorthin bringen (Git oder FTP) und als Zielordner der Subdomain <code>briefkasten/public</code> einstellen.</li>'
            . '<li>Eine Textdatei <code>einrichtung.txt</code> mit einem selbst gewählten Code (mindestens 12 Zeichen) in den Ordner <code>briefkasten/daten</code> laden.</li>'
            . '<li><code>https://fragebogen.…/einrichten</code> öffnen, den Code eingeben. Die Seite zeigt Adresse und Verbindungsschlüssel – beides hier eintragen.</li></ol>'
            . self::form('briefkasten', [], 'fb-raster') . '<label>Adresse<input name="url" required placeholder="https://fragebogen.praxis-beispiel.example.org" value="' . fb_h(Postfach::adresse()) . '"></label>'
            . '<label>Verbindungsschlüssel<input name="schluessel" autocomplete="off" placeholder="' . (Postfach::eingerichtet() ? 'leer lassen = unverändert' : '64 Zeichen') . '"></label>'
            . '<div><button class="primary">Speichern und prüfen</button></div></form></details></section>';
        $o .= '<section class="card" id="schutz">' . self::form('einstellungen') . '<h2>Schutz und Zeiten</h2><fieldset><legend>Zweiter Schutz neben dem Link</legend>';
        foreach (Einladungen::FAKTOREN as $f => $t) $o .= '<label class="fb-check"><input type="radio" name="faktor" value="' . $f . '"' . ($e['faktor'] === $f ? ' checked' : '') . '> ' . fb_h($t) . '</label>';
        $o .= '<p class="muted klein">Das Geburtsdatum fragt der Fragebogen immer ab; geprüft wird es hier auf dem Server. Der SMS-Code braucht eine Handynummer und SMS in der Basis.</p></fieldset><div class="fb-raster">'
            . '<label>Link gültig (Tage)<input type="number" name="link_tage" min="1" max="90" required value="' . $e['link_tage'] . '"></label>'
            . '<label class="fb-check"><input type="checkbox" name="automatisch" value="1"' . ($e['automatisch'] ? ' checked' : '') . '> Ausgefüllte Fragebögen automatisch in T2med ablegen '
            . '<small class="muted">(PDF und Akteneintrag, sobald der Patient in T2med mit „Fragebogen“ geöffnet ist oder in den letzten 4 Stunden war)</small></label>'
            . '<label>Nach der Ablage in T2med behalten (Tage)<input type="number" name="behalten_tage" min="1" max="365" required value="' . $e['behalten_tage'] . '"></label>'
            . '<label>Abgelaufene Einladungen behalten (Tage)<input type="number" name="abgelaufen_tage" min="1" max="365" required value="' . $e['abgelaufen_tage'] . '"></label></div>'
            . '<p class="muted klein">Ausgefüllte, noch nicht abgelegte Fragebögen werden nie von selbst gelöscht.</p><button class="primary">Speichern</button></form></section>';
        return $o;
    }
}
