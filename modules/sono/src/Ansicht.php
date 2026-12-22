<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Oberfläche der Arbeitsseite: links die Untersuchungen, in der Mitte der Befund zum Zusammenklicken, rechts PDF-Vorschau und Bilder.
 * Der Befundtext entsteht nur hier auf dem Server (Bausteine::text); das Skript schickt die Auswahl und bekommt die Vorschau zurück.
 */
final class Ansicht {
    public const SEITEN = ['/' => ['Untersuchungen', 'start', 'start'], '/vorgaenge' => ['Vorgänge', 'liste', 'start'], '/bausteine' => ['Bausteine', 'checkliste', 'bausteine'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'admin']];
    public const FARBE = ['warteliste' => 'gelb', 'bilder' => 'blau', 'befund' => 'blau', 'uebertragen' => 'gruen', 'abgebrochen' => 'grau'];
    public const MARKE = ['warteliste' => ['Am Gerät', 'warn'], 'bilder' => ['Bilder da', 'ok'], 'befund' => ['Befund offen', ''], 'uebertragen' => ['Fertig', 'ok'], 'abgebrochen' => ['Abgebrochen', '']];
    /** @var array<string,bool> */
    public static array $r = [];
    public static string $csrf = '';
    /** Suchtext aus der Adresse (?q=, Sprung aus der Suche der Seitenleiste). */
    public static string $suche = '';

    public static function u(string $pfad, array $q = []): string { return sono_basis() . $pfad . ($q ? '?' . http_build_query($q) : ''); }
    public static function ico(string $name, string $klasse = 'ico'): string { return \PraxisherzModul::symbol($name, $klasse); }
    /** Symbol der Untersuchungsart (leer, wenn die Basis es noch nicht kennt). */
    public static function artIco(string $art, string $klasse = 'ico so-art'): string {
        $n = Bausteine::SYMBOLE[$art] ?? '';
        $svg = $n !== '' ? self::ico($n, $klasse) : '';
        return str_contains($svg, '<path') ? $svg : '';
    }
    public static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . sono_h(self::$csrf) . '">'; }
    public static function hilfe(string $text): string { return \PraxisherzModul::hilfe($text); }

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . sono_h($csrf) . '"><link rel="stylesheet" href="' . sono_h($base) . '/assets/sono.css' . $v('sono.css') . '">'
            . '<script src="' . sono_h($base) . '/assets/sono.js' . $v('sono.js') . '" defer></script>';
    }

    public static function kopfzeile(string $route, int $zahl = 0, string $titel = ''): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Sono</p><h1>' . sono_h($titel !== '' ? $titel : (self::SEITEN[$route][0] ?? 'Sono')) . '</h1></div><nav class="start-tools" aria-label="Sono">';
        foreach (self::SEITEN as $pfad => [$text, $symbol, $recht]) {
            if (empty(self::$r[$recht])) continue;
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . sono_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . sono_h($text)
                . ($pfad === '/' && $zahl > 0 ? '<span class="zaehler">' . $zahl . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    // ---- Vorgänge: alle Untersuchungen als Tabelle ---------------------------------------------------------------------------
    /** $f: zeit, tag, stand, art, q, seite (aus der Adresse geprüft); $erg aus Studien::vorgaenge. */
    public static function vorgaenge(array $f, array $erg): string {
        $mit = static fn(array $neu): string => self::u('/vorgaenge', array_filter($neu + $f + ['seite' => 1], static fn($w) => $w !== '' && $w !== 'alle' && $w !== 1 && $w !== '1'));
        $o = '<section class="card so-vorgaenge"><form method="get" action="' . sono_h(self::u('/vorgaenge')) . '" class="so-vg-filter" role="search">';
        $o .= '<div class="vg-reiter so-vg-zeit" aria-label="Zeitraum">';
        foreach (Studien::ZEITEN as $w => $t) $o .= '<a class="vg-tab' . ($w === $f['zeit'] ? ' on' : '') . '" href="' . sono_h($mit(['zeit' => $w, 'seite' => 1])) . '"' . ($w === $f['zeit'] ? ' aria-current="page"' : '') . '>' . $t . '</a>';
        $o .= '</div>';
        $r = Studien::zeitraum($f['zeit'], $f['tag']);
        if ($r !== null) {
            $schritt = ['jahr' => '1 year', 'monat' => '1 month', 'woche' => '7 days', 'tag' => '1 day'][$f['zeit']];
            $titel = match ($f['zeit']) { 'jahr' => $r[2]->format('Y'), 'monat' => $r[2]->format('m/Y'), 'woche' => 'Woche ab ' . $r[2]->format('d.m.Y'), default => $r[2]->format('d.m.Y') };
            $o .= '<span class="so-vg-nav"><a class="ib" href="' . sono_h($mit(['tag' => $r[2]->modify('-' . $schritt)->format('Y-m-d'), 'seite' => 1])) . '" title="Zurück" aria-label="Zurück">' . self::ico('zurueck') . '</a><strong>' . sono_h($titel)
                . '</strong><a class="ib" href="' . sono_h($mit(['tag' => $r[2]->modify('+' . $schritt)->format('Y-m-d'), 'seite' => 1])) . '" title="Weiter" aria-label="Weiter">' . self::ico('weiter') . '</a></span>';
        }
        $o .= '<input type="hidden" name="zeit" value="' . sono_h($f['zeit']) . '"><input type="hidden" name="tag" value="' . sono_h($f['tag']) . '">';
        $o .= '<select name="stand" aria-label="Stand" data-so-sofort>';
        foreach (Studien::STAENDE as $w => $t) $o .= '<option value="' . $w . '"' . ($w === $f['stand'] ? ' selected' : '') . '>' . ($w === 'alle' ? 'Jeder Stand' : $t) . '</option>';
        $o .= '</select><select name="art" aria-label="Untersuchung" data-so-sofort><option value="">Alle Untersuchungen</option>';
        foreach (Bausteine::ARTEN as $w => $t) $o .= '<option value="' . $w . '"' . ($w === $f['art'] ? ' selected' : '') . '>' . sono_h($t) . '</option>';
        $o .= '<option value="frei"' . ($f['art'] === 'frei' ? ' selected' : '') . '>Ohne Art (übernommen)</option>';
        $o .= '</select><input type="search" name="q" value="' . sono_h($f['q']) . '" placeholder="Name, Nummer oder Geburtsdatum suchen" aria-label="Suchen" maxlength="60"><button class="secondary mit-icon" type="submit">' . self::ico('suche') . 'Suchen</button></form>';
        $n = (int)$erg['gesamt'];
        $o .= '<p class="muted">' . ($n === 1 ? '1 Untersuchung' : $n . ' Untersuchungen') . ($f['q'] !== '' ? ' zu „' . sono_h($f['q']) . '“' : '') . '</p>';
        if (!$erg['zeilen']) return $o . \PraxisherzModul::leer('bild', 'Keine Untersuchung für diese Auswahl.') . '</section>';
        $o .= '<div class="so-vg-scroll"><table class="so-vg-tabelle"><thead><tr><th>Datum</th><th>Patient</th><th>Geburtsdatum</th><th>Nr.</th><th>Untersuchung</th><th>Bilder</th><th>Stand</th></tr></thead><tbody>';
        foreach ($erg['zeilen'] as $s) {
            [$marke, $klasse] = self::MARKE[$s['status']] ?? ['', ''];
            if ($s['quelle'] === 'import') [$marke, $klasse] = ['Importiert', ''];
            elseif ($s['fehler'] !== '' && $s['status'] !== 'uebertragen') [$marke, $klasse] = ['Fehler', 'err'];
            $link = sono_h(self::u('/', ['id' => $s['id'], 'bereich' => 'alle']));
            $zeit = (int)max((int)$s['bilder_zeit'], (int)$s['erstellt']);
            $o .= '<tr><td>' . date('d.m.Y', $zeit) . '</td><td><a href="' . $link . '">' . sono_h($s['name'] !== '' ? $s['name'] : 'ohne Namen') . '</a></td><td>' . sono_h($s['geburtsdatum'] !== '' ? Studien::datumText($s['geburtsdatum']) : '')
                . '</td><td>' . sono_h($s['nummer']) . '</td><td>' . self::artIco((string)$s['art']) . sono_h(Bausteine::ARTEN[$s['art']] ?? 'Sono') . '</td><td>' . ((int)$s['bilder'] ?: '') . '</td><td><span class="tag ' . $klasse . '">' . sono_h($marke) . '</span></td></tr>';
        }
        $o .= '</tbody></table></div>';
        $seiten = (int)ceil($n / Studien::VORGAENGE_JE_SEITE);
        if ($seiten > 1) {
            $o .= '<nav class="so-vg-seiten" aria-label="Seiten">' . ($f['seite'] > 1 ? '<a class="button secondary" href="' . sono_h($mit(['seite' => $f['seite'] - 1])) . '">Neuere</a>' : '')
                . '<span>Seite ' . (int)$f['seite'] . ' von ' . $seiten . '</span>' . ($f['seite'] < $seiten ? '<a class="button secondary" href="' . sono_h($mit(['seite' => $f['seite'] + 1])) . '">Ältere</a>' : '') . '</nav>';
        }
        return $o . '</section>';
    }

    /** $oben: Die Meldung bleibt oben auf der Seite (als div rückt die Basis sie nicht in die Karte des abgeschickten Formulars). */
    public static function meldung(string $ok, string $fehler, bool $oben = false): string {
        return ($ok !== '' ? ($oben ? '<div class="notice" role="status">' . sono_h($ok) . '</div>' : '<p class="notice" role="status">' . sono_h($ok) . '</p>') : '') . ($fehler !== '' ? '<p class="notice warn" role="alert">' . sono_h($fehler) . '</p>' : '');
    }

    /** Zeitangabe wie in allen Modulen (PraxisherzModul::wann): „heute 14:30“, „gestern 14:30“, „03.12. 14:30“, anderes Jahr „03.12.2025 14:30“. */
    public static function zeit(int $t, ?int $jetzt = null): string {
        $jetzt ??= time();
        $tag = date('Y-m-d', $t);
        return ($tag === date('Y-m-d', $jetzt) ? 'heute' : ($tag === date('Y-m-d', $jetzt - 86400) ? 'gestern' : date(date('Y', $t) === date('Y', $jetzt) ? 'd.m.' : 'd.m.Y', $t))) . ' ' . date('H:i', $t);
    }

    // ---- linke Spalte -------------------------------------------------------------------------------------------------------
    public static function spalte(string $bereich, array $liste, int $aktiv, array $zaehler, array $dienst, array $geraete): string {
        $o = '<aside class="vg-spalte" id="so-spalte"><div class="vg-kopf"><h2>Untersuchungen</h2><span class="vg-kopf-knoepfe">'
            . (!empty(self::$r['auftrag']) ? '<a class="ib haupt" id="so-plus" href="' . sono_h(self::u('/', ['neu' => 1])) . '" title="Neue Untersuchung" aria-label="Neue Untersuchung">' . self::ico('plus') . '</a>' : '')
            . '<a class="ib" href="' . sono_h(self::u('/', ['bereich' => $bereich])) . '" title="Liste aktualisieren" aria-label="Liste aktualisieren">' . self::ico('aktualisieren') . '</a></span></div>';
        $o .= '<div class="vg-reiter">';
        foreach (['offen' => ['Offen', $zaehler['offen']], 'fertig' => ['Fertig', null], 'alle' => ['Alle', null]] as $b => [$t, $n]) {
            $o .= '<a class="vg-tab' . ($b === $bereich ? ' on' : '') . '" href="' . sono_h(self::u('/', ['bereich' => $b])) . '">' . $t . ($n ? '<span class="n">' . (int)$n . '</span>' : '') . '</a>';
        }
        // Tippen filtert die Liste; Enter sucht auf dem Server in allen Untersuchungen (die Liste zeigt ohne Suche nur die letzten Tage).
        $o .= '</div><form method="get" action="' . sono_h(self::u('/')) . '" class="so-suchform" role="search"><input type="hidden" name="bereich" value="alle"><input type="search" name="q" id="so-suche" value="' . sono_h(self::$suche)
            . '" placeholder="Name oder Nummer suchen" title="Mit der Eingabetaste in allen Untersuchungen suchen" aria-label="Untersuchungen durchsuchen" maxlength="60"></form>'
            . (self::$suche === '' ? '<p class="so-tage">' . ($bereich === 'offen' ? 'Alle offenen' : 'Letzte ' . Studien::LISTE_TAGE . ' Tage') . ' · <a href="' . sono_h(self::u('/vorgaenge')) . '">Alle in „Vorgänge“</a></p>'
                : '<p class="so-tage">Suche in allen Untersuchungen · <a href="' . sono_h(self::u('/', ['bereich' => $bereich])) . '">Suche aufheben</a></p>') . '<div class="vg-liste" id="so-liste">';
        foreach ($liste as $s) {
            [$marke, $klasse] = self::MARKE[$s['status']] ?? ['', ''];
            if ($s['quelle'] === 'import') $marke = 'Importiert';
            if ($s['fehler'] !== '' && $s['status'] !== 'uebertragen') [$marke, $klasse] = ['Fehler', 'err'];
            $text = (Bausteine::ARTEN[$s['art']] ?? 'Sono') . ' · ' . self::zeit((int)($s['bilder_zeit'] ?: $s['erstellt'])) . ((int)$s['bilder'] ? ' · ' . (int)$s['bilder'] . ((int)$s['bilder'] === 1 ? ' Bild' : ' Bilder') : '');
            $o .= '<a class="vg-zeile ' . ($s['fehler'] !== '' && $s['status'] !== 'uebertragen' ? 'rot' : (self::FARBE[$s['status']] ?? 'grau')) . ((int)$s['id'] === $aktiv ? ' aktiv' : '') . '" href="' . sono_h(self::u('/', ['id' => $s['id'], 'bereich' => $bereich])) . '" data-suche="'
                . sono_h(mb_strtolower($s['name'] . ' ' . $s['nummer'] . ' ' . ltrim((string)$s['nummer'], '0') . ' ' . ($s['geburtsdatum'] !== '' ? Studien::datumText($s['geburtsdatum']) : ''))) . '"><div class="vg-zeile-kopf"><span><strong>' . sono_h($s['name']) . '</strong><small>' . self::artIco((string)$s['art']) . sono_h($text) . '</small></span><span class="tag ' . $klasse . '">' . sono_h($marke) . '</span></div></a>';
        }
        if (!$liste) $o .= '<p class="vg-leer">' . (self::$suche !== '' ? 'Keine Untersuchung gefunden.' : ($bereich === 'offen' ? 'Keine offene Untersuchung.' : 'Keine Untersuchung in den letzten ' . Studien::LISTE_TAGE . ' Tagen.')) . '</p>';
        $o .= '<p class="vg-leer so-keintreffer" hidden>Hier nichts gefunden. Enter sucht in allen Untersuchungen.</p>';
        $o .= '</div>';
        if (!$geraete) $stand = 'Noch kein Sonogerät eingerichtet (Einstellungen → Geräte).';
        elseif (!$dienst['laeuft']) $stand = 'Der Empfang für die Sonogeräte läuft nicht.';
        else $stand = count($geraete) === 1 ? 'Gerät „' . $geraete[0]['name'] . '“ · Empfang läuft' : count($geraete) . ' Geräte · Empfang läuft';
        return $o . '<p class="vg-leer">' . sono_h($stand) . '</p></aside>';
    }

    // ---- Patientenkarte -------------------------------------------------------------------------------------------------------
    public static function patientKarte(array $s, string $knoepfe = '', string $zusatz = ''): string {
        $t2 = ($s['quelle'] ?? '') === 't2med' || ($s['kontext'] ?? '') !== '';
        $teile = array_filter([$s['geburtsdatum'] !== '' ? 'geb. ' . Studien::datumText($s['geburtsdatum']) : '', $s['nummer'] !== '' ? 'Nr. ' . $s['nummer'] : 'ohne Patientennummer', $zusatz]);
        // Bauteil der Basis (core_api 5): rot mit großem Herz bei Patienten aus T2med, Klick auf Herz oder Name öffnet die Akte
        // Entwurf A (14.12.2026): Farbe nach Quelle; mit Patientennummer öffnet ein Klick die Akte auch ohne Aufruf aus T2med.
        $quelle = $t2 ? 't2med' : (($s['quelle'] ?? '') === 'telefonbuch' ? 'telefonbuch' : '');
        $etikett = ['geraet' => 'Vom Gerät', 'import' => 'Übernommen', 'hand' => 'Von Hand'][$s['quelle'] ?? ''] ?? null;
        return \PraxisherzModul::patientKarte(['id' => 'patient-karte', 'name' => $s['name'], 'info' => implode(' · ', $teile), 't2med' => $t2, 'quelle' => $quelle,
            'akte' => (string)$s['nummer'] !== '', 'nummer' => (string)$s['nummer'], 'modul' => 'sono', 'csrf' => self::$csrf] + ($t2 || $quelle !== '' || $etikett === null ? [] : ['etikett' => $etikett]), $knoepfe);
    }

    /**
     * Patientenwahl der Basis (Telefonbuch oder von Hand, Entwurf A; sono.js): auf der Startseite führt die Wahl zu „Neue Untersuchung“,
     * dort füllt sie Name, Geburtsdatum und Patientennummer.
     */
    public static function patientWahl(bool $imFormular): string {
        $ablage = sono_modul()->ohneAufrufBereit() ? 'Übertragung in T2med ohne Aufruf aus der Akte möglich, wenn Name, Geburtsdatum und Patientennummer zu genau einem Patienten passen.' : '';
        return '<div id="so-phwahl" data-formular="' . ($imFormular ? '1' : '0') . '" data-neu="' . sono_h(self::u('/', ['neu' => 1])) . '"' . ($ablage !== '' ? ' data-ablage="' . sono_h($ablage) . '"' : '') . '></div>';
    }

    /** Adresse „Archiv des Patienten“: neueste Untersuchung, links alle seine Untersuchungen (auch ohne Untersuchung die leere Liste). */
    public static function archivZiel(array $p): string {
        $p += ['nummer' => '', 'name' => '', 'geburtsdatum' => '', 'id' => 0];
        $alle = array_values(array_filter(Studien::liste('alle', 1000), static fn(array $x): bool => Studien::gleicherPatient($x, $p)));
        $q = (string)($p['nummer'] !== '' ? $p['nummer'] : $p['name']);
        return $alle ? self::u('/', ['id' => $alle[0]['id'], 'bereich' => 'alle', 'q' => $q]) : self::u('/', ['bereich' => 'alle', 'q' => $q, 'liste' => 1, 'leer' => 1]);
    }

    // ---- neue Untersuchung -------------------------------------------------------------------------------------------------------
    public static function neu(?array $patient, array $geraete, int $vorwahl, string $art = ''): string {
        $o = '';
        if ($patient) $o .= self::patientKarte($patient + ['quelle' => 't2med'], '<a class="button pk-knopf pk-weg pk-symbol" href="' . sono_h(self::u('/', ['neu' => 1])) . '" title="Patient entfernen" aria-label="Patient entfernen">' . self::ico('loeschen') . '</a>');
        $o .= '<section class="card" id="so-neu"><div class="so-kartenkopf"><h2>Neue Untersuchung</h2>'
            . ($patient ? '<a class="button secondary small mit-icon" id="so-archiv" href="' . sono_h(self::archivZiel($patient)) . '">' . self::ico('archiv') . 'Archiv des Patienten</a>' : '') . '</div><form method="post" action="' . sono_h(self::u('/')) . '" class="stack">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="anlegen">';
        if ($patient) $o .= '<input type="hidden" name="kontext" value="' . sono_h((string)$patient['kontext']) . '">';
        else {
            $o .= '<p class="lead" data-so-handtext>Am einfachsten: den Patienten in T2med öffnen und dort „Sono“ anklicken – Name, Geburtsdatum und Patientennummer kommen dann von selbst. Sonst oben im Verzeichnis suchen oder von Hand eintragen:</p>'
                . '<div class="so-felder" data-so-handfelder><label>Name<input name="name" required maxlength="160" placeholder="Vorname Nachname" autocomplete="off"></label><label>Geburtsdatum<input name="geburtsdatum" inputmode="numeric" placeholder="TT.MM.JJJJ" maxlength="10" autocomplete="off"></label>'
                . '<label>Patientennummer aus T2med ' . self::hilfe('Nach der Patientennummer heißt der Ordner im Netzwerk, und über sie finden sich die Voruntersuchungen. Ohne Nummer landet die Untersuchung unter „ohne-Nummer“.') . '<input name="nummer" inputmode="numeric" maxlength="32" autocomplete="off"></label></div>';
        }
        $o .= '<fieldset class="so-wahl"><legend>Untersuchung</legend><div class="chips">';
        foreach (Bausteine::ARTEN as $id => $name) $o .= '<label class="chip so-artchip"><input type="radio" name="art" value="' . $id . '" required' . ($id === $art ? ' checked' : '') . '>' . self::artIco($id) . sono_h($name) . '</label>';
        $o .= '</div></fieldset>';
        if (count($geraete) > 1) {
            $o .= '<fieldset class="so-wahl"><legend>Gerät</legend><div class="chips">';
            // $vorwahl -1: Arbeitsplatz ohne Vorwahl (z. B. Anmeldung) – das Gerät muss gewählt werden
            foreach ($geraete as $g) $o .= '<label class="chip"><input type="radio" name="geraet" value="' . (int)$g['id'] . '" required' . ((int)$g['id'] === $vorwahl ? ' checked' : '') . '>' . sono_h($g['name']) . '</label>';
            $o .= ($vorwahl === -1 ? '' : '<label class="chip"><input type="radio" name="geraet" value="0"' . ($vorwahl === 0 ? ' checked' : '') . '>Alle Geräte</label>') . '</div>'
                . ($vorwahl === -1 ? '<p class="hinweis">Bitte das Gerät wählen, an dem untersucht wird.</p>' : '') . '</fieldset>';
        } elseif ($geraete) $o .= '<input type="hidden" name="geraet" value="' . (int)$geraete[0]['id'] . '">';
        else $o .= '<p class="error" role="alert">Es ist noch kein Sonogerät eingerichtet. Der Auftrag wird angelegt, erscheint aber auf keinem Gerät.' . (self::$r['admin'] ?? false ? ' <a href="' . sono_h(self::u('/einstellungen', ['g' => 'neu'])) . '#geraete">Sonogerät einrichten</a>' : '') . '</p>';
        return $o . '<p><button class="primary mit-icon" type="submit">' . self::ico('senden') . 'Auf die Warteliste des Geräts</button></p></form></section>';
    }

    // ---- Befund -------------------------------------------------------------------------------------------------------
    private static function chip(string $organ, array $b, bool $an): string {
        return '<label class="chip' . ($b['a'] ? ' auff' : '') . '"><input type="checkbox" name="c[' . sono_h($organ) . '][]" value="' . sono_h($b['t']) . '"' . ($an ? ' checked' : '') . ($b['n'] ? ' data-n' : '') . ($b['a'] ? ' data-a' : '') . '>' . sono_h($b['t']) . '</label>';
    }

    public static function befundKarte(array $s, array $vorlage, array $befund, array $vorwerte, string $hindernis): string {
        $o = '<section class="card" id="so-befundkarte"><div class="so-kartenkopf"><h2>Befund</h2><span class="so-stand" id="so-stand" role="status"></span></div>';
        $o .= '<form method="post" action="' . sono_h(self::u('/')) . '" class="chips so-arten">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="art"><input type="hidden" name="id" value="' . (int)$s['id'] . '">';
        foreach (Bausteine::ARTEN as $id => $name) {
            $o .= '<button type="submit" name="art" value="' . $id . '" class="chip' . ($id === $s['art'] ? ' an' : '') . '"' . ($id === $s['art'] ? ' aria-pressed="true" disabled' : ' data-frage="Zu „' . sono_h($name) . '“ wechseln? Der Befund beginnt dann neu mit dem Normalbefund."') . '>' . sono_h($name) . '</button>';
        }
        $o .= '</form><form id="so-befund" data-id="' . (int)$s['id'] . '" data-ziel="' . sono_h(self::u('/befund')) . '"><p class="so-leiste"><button type="button" class="secondary small mit-icon" id="so-normal" data-frage="Alles auf den Normalbefund zurücksetzen?">' . self::ico('rueckgaengig') . 'Normalbefund</button>'
            . (empty($befund['vor'])
                ? '<span class="hinweis">Der Normalbefund ist vorgewählt. Auffälliges anklicken, Unzutreffendes abwählen.</span></p>'
                : '<span class="hinweis">Zurück zum Normalbefund.</span></p><p class="hinweis" id="so-vorbefund"><span class="tag warn">Vorbefund</span> Vorbelegt mit dem Befund vom <strong>' . date('d.m.Y', (int)$befund['vor']['zeit'])
                    . '</strong> (ohne die damaligen Messwerte). Bitte durchsehen und an heute anpassen.</p>');
        $o .= '<div class="organ" id="so-indikation"><strong>Indikation</strong><div><div class="chips">';
        foreach ($vorlage['indikation'] ?? [] as $iv) $o .= '<button type="button" class="chip" data-ind="' . sono_h($iv) . '">' . sono_h($iv) . '</button>';
        $o .= '</div><input name="indikation" id="so-indikation-text" maxlength="' . Bausteine::INDIKATION_MAX . '" value="' . sono_h((string)($befund['indikation'] ?? '')) . '" placeholder="Warum wird untersucht? (leer = ohne Indikation)" autocomplete="off" aria-label="Indikation"></div></div>';
        $schall = isset(Bausteine::SCHALL[$befund['schall'] ?? '']) ? $befund['schall'] : 'gut';
        $o .= '<div class="organ" id="so-schall"><strong>Schallbedingungen</strong><div><div class="chips">';
        foreach (Bausteine::SCHALL as $wert => $name) $o .= '<label class="chip' . ($wert === 'gut' ? '' : ' auff') . '"><input type="radio" name="schall" value="' . $wert . '"' . ($wert === $schall ? ' checked' : '') . '>' . sono_h($name) . '</label>';
        $o .= '</div></div></div>';
        foreach ($vorlage['organe'] as $org) {
            $b = $befund['organe'][$org['id']] ?? ['c' => [], 't' => ''];
            $o .= '<div class="organ" data-organ="' . sono_h($org['id']) . '"><strong>' . sono_h($org['name']) . '</strong><div><div class="chips">';
            $bekannt = [];
            foreach ($org['bausteine'] as $bs) { $o .= self::chip($org['id'], $bs, in_array($bs['t'], $b['c'], true)); $bekannt[] = $bs['t']; }
            foreach (array_diff($b['c'], $bekannt) as $alt) $o .= self::chip($org['id'], ['t' => $alt, 'n' => false, 'a' => false], true);   // Baustein aus einer früheren Fassung der Vorlage
            $o .= '</div><textarea name="t[' . sono_h($org['id']) . ']" rows="1" maxlength="1500" placeholder="Freier Text (z. B. Größe, Lage)" aria-label="Freier Text zu ' . sono_h($org['name']) . '">' . sono_h($b['t']) . '</textarea></div></div>';
        }
        // Messwerte
        $schluessel = $vorlage['werte'];
        foreach (array_keys($befund['werte']) as $k) if (!in_array($k, $schluessel, true)) $schluessel[] = (string)$k;
        if ($schluessel) {
            $o .= '<div class="organ"><strong>Messwerte ' . self::hilfe('Werte, die das Gerät mitschickt, stehen von selbst hier (Marke „Gerät“). Sie lassen sich überschreiben. Welche Messung des Geräts zu welchem Wert gehört, steht in den Einstellungen unter „Messwerte“.') . '</strong><div class="so-werte">';
            foreach ($schluessel as $k) {
                $w = $befund['werte'][$k] ?? null;
                $o .= '<label class="so-wert' . ($w && $w['g'] ? ' geraet' : '') . '"><span>' . sono_h(Messwerte::name($k)) . '</span><span class="so-eingabe"><input name="w[' . sono_h($k) . ']" value="' . sono_h($w['w'] ?? '') . '" inputmode="decimal" maxlength="12" autocomplete="off"' . ($w && $w['g'] ? ' data-g="1"' : '') . '>'
                    . '<em>' . sono_h(Messwerte::einheit($k)) . '</em></span>' . ($w && $w['g'] ? '<span class="tag ok so-g">Gerät</span>' : '') . (isset($vorwerte[$k]) ? '<small>zuletzt ' . sono_h($vorwerte[$k]) . '</small>' : '') . '</label>';
            }
            $o .= '</div></div>';
        }
        $o .= '<div class="organ"><strong>Beurteilung</strong><div><textarea name="beurteilung" id="so-beurteilung" rows="3" maxlength="2000">' . sono_h($befund['beurteilung']) . '</textarea><input type="hidden" name="hand" id="so-hand" value="' . ($befund['hand'] ? '1' : '') . '">'
            . '<p class="hinweis so-auto"><span id="so-autotext">' . ($befund['hand'] ? 'Von Hand geändert.' : 'Wird aus dem Befund vorgeschlagen.') . '</span> <button type="button" class="link" id="so-auto"' . ($befund['hand'] ? '' : ' hidden') . '>Wieder vorschlagen lassen</button></p></div></div>'
            . '<div class="organ"><strong>Diagnosen ' . self::hilfe('Diagnosen stehen an den Bausteinen (Seite „Bausteine“). Ist ein solcher Baustein gewählt, erscheint die Diagnose hier und geht mit dem Sono-Eintrag als gesicherte Diagnose an T2med. Eine Dauerdiagnose wird je Patient nur beim ersten Mal geschickt.') . '</strong><div id="so-dx">' . self::diagnosen($s, $befund) . '</div></div>'
            . '<div class="organ"><strong>Procedere</strong><div><div class="chips">';
        foreach ($vorlage['procedere'] as $pv) $o .= '<button type="button" class="chip" data-proc="' . sono_h($pv) . '">' . sono_h($pv) . '</button>';
        $o .= '</div><input name="procedere" id="so-procedere" maxlength="300" value="' . sono_h((string)($befund['procedere'] ?? '')) . '" placeholder="z. B. Kontrolle in 6 Monaten (leer = kein Procedere)" autocomplete="off" aria-label="Procedere"></div></div>';
        // Leistung: Kasse oder Privat, Ziffern vorbelegt und änderbar
        $l = ($befund['leistung'] ?? []) + ['art' => '', 'seite' => 're', 'text' => ''];
        $o .= '<div class="organ" id="so-leistung" data-kasse="' . sono_h($vorlage['leistung']['kasse']) . '" data-privat="' . sono_h($vorlage['leistung']['privat']) . '"><strong>Leistung '
            . self::hilfe('Kasse oder Privat wählen: Die Ziffern dieser Untersuchung werden vorbelegt und lassen sich hier ändern. Beim Übertragen gehen sie als Zeile „Leistung“ an T2med. Ohne Auswahl wird keine Leistung übertragen. Die Vorbelegung je Untersuchung steht unter „Bausteine“.') . '</strong><div>' . (!empty($befund['leistung_vor']) ? '<p class="hinweis" id="so-leistung-vor"><span class="tag warn">Wie zuletzt</span> Vorbelegt wie bei der letzten Untersuchung (' . sono_h(Bausteine::LEISTUNG_ARTEN[$l['art']] ?? '') . '). Bitte prüfen.</p>' : '') . '<div class="chips">';
        foreach (['' => 'keine'] + Bausteine::LEISTUNG_ARTEN as $wert => $name) $o .= '<label class="chip"><input type="radio" name="leistung_art" value="' . $wert . '"' . ($wert === $l['art'] ? ' checked' : '') . '>' . sono_h($name) . '</label>';
        $o .= '</div><div id="so-leistung-seite"' . ($l['art'] !== '' && str_contains((string)$vorlage['leistung'][$l['art']], '{seite}') ? '' : ' hidden') . '><div class="chips so-seite">';
        foreach (Bausteine::SEITEN as $wert => $name) $o .= '<label class="chip"><input type="radio" name="leistung_seite" value="' . $wert . '"' . ($wert === $l['seite'] ? ' checked' : '') . '>' . ($wert === 're' ? 'rechts' : 'links') . '</label>';
        $o .= '</div></div><textarea name="leistung" id="so-leistung-text" rows="2" maxlength="' . Bausteine::LEISTUNG_MAX . '" placeholder="Leistungsziffern (erst Kasse oder Privat wählen)" aria-label="Leistungsziffern"' . ($l['art'] === '' ? ' hidden' : '') . '>' . sono_h($l['text']) . '</textarea></div></div></form>';
        // Abschluss
        $o .= '<form method="post" action="' . sono_h(self::u('/')) . '" class="so-abschluss" id="so-abschluss">' . self::csrfFeld() . '<input type="hidden" name="id" value="' . (int)$s['id'] . '">';
        if ($hindernis === '') {
            $o .= '<span class="so-teile"><label><input type="checkbox" name="teile[]" value="pdf" checked' . ((int)$s['dok_ok'] ? ' disabled' : '') . '> PDF in die Akte' . ((int)$s['dok_ok'] ? ' (schon übertragen)' : '') . '</label><label><input type="checkbox" name="teile[]" value="eintrag" checked> Sono-Eintrag, Diagnosen und Procedere in die Akte</label></span>';
        } else $o .= '<p class="hinweis so-hindernis">' . self::ico('info') . sono_h($hindernis) . '</p>';
        $o .= '<span class="so-knoepfe">' . self::untersuchungKnoepfe($s, true) . '<a class="button secondary mit-icon" href="' . sono_h(self::u('/pdf/' . (int)$s['id'])) . '" target="_blank" rel="noopener" id="so-pdf">' . self::ico('pdf') . 'PDF ansehen</a>';
        if ($hindernis === '') $o .= '<button class="primary mit-icon" type="submit" name="aktion" value="senden">' . self::ico('senden') . 'An T2med übertragen</button>';
        else $o .= '<button class="secondary mit-icon" type="submit" name="aktion" value="abschliessen" data-frage="Ohne Übertragung an T2med abschließen? Das PDF bleibt hier und im Netzwerkordner.">' . self::ico('haken') . 'Ohne T2med abschließen</button>';
        return $o . '</span></form>' . self::untersuchungFormulare($s) . ($s['fehler'] !== '' ? '<p class="error">Letzter Versuch: ' . sono_h($s['fehler']) . '</p>' : '') . '</section>';
    }

    /** Diagnosen des Befunds zum An- und Abwählen (wird nach jedem Speichern neu vom Server geholt). */
    public static function diagnosen(array $s, array $befund): string {
        $liste = Bausteine::diagnosen($s['art'], $befund);
        if (!$liste) return '<p class="hinweis">Keine – zu den gewählten Bausteinen ist keine Diagnose hinterlegt.</p>';
        $o = '';
        foreach ($liste as $d) {
            $seit = $d['rel'] === 'dauerhaft' ? Uebertragung::dauerSeit($s, $d['icd']) : 0;
            $o .= '<label class="check so-dx"><input type="checkbox" data-dx="' . sono_h($d['icd']) . '"' . ($d['an'] ? ' checked' : '') . '> ' . sono_h($d['text']) . ' <span class="tag">' . sono_h($d['icd']) . ' G' . (isset($d['seite']) ? ' ' . sono_h($d['seite']) : '') . '</span> <span class="tag' . ($d['rel'] === 'dauerhaft' ? ' ok' : '') . '">'
                . Bausteine::RELEVANZ[$d['rel']] . '</span>' . ($seit ? ' <small>seit ' . date('d.m.Y', $seit) . ' in T2med, wird nicht erneut geschickt</small>' : '') . '</label>';
        }
        return $o;
    }

    /** Fertiger Befund als Text (Vorschau des PDF, abgeschlossene Untersuchung, Voruntersuchung). */
    public static function befundText(array $text, bool $mitTitel = true): string {
        $o = $mitTitel ? '<h3>' . sono_h($text['titel']) . '</h3>' : '';
        if ($text['werte']) {
            $o .= '<dl class="so-wl">';
            foreach ($text['werte'] as [$n, $w]) $o .= '<div><dt>' . sono_h($n) . '</dt><dd>' . sono_h($w) . '</dd></div>';
            $o .= '</dl>';
        }
        foreach ($text['zeilen'] as [$n, $t]) $o .= '<p><b>' . sono_h($n) . ':</b> ' . sono_h($t) . '</p>';
        if ($text['beurteilung'] !== '') $o .= '<p class="so-beu"><b>Beurteilung:</b> ' . nl2br(sono_h($text['beurteilung'])) . '</p>';
        if (!empty($text['diagnosen'])) $o .= '<p><b>Diagnose:</b> ' . sono_h(implode('; ', $text['diagnosen'])) . '</p>';
        if (($text['procedere'] ?? '') !== '') $o .= '<p><b>Procedere:</b> ' . sono_h($text['procedere']) . '</p>';
        if (!empty($text['leistung'])) $o .= '<p><b>Leistung (' . sono_h($text['leistung']['art']) . '):</b> ' . sono_h($text['leistung']['text']) . '</p>';
        return $o;
    }

    /** Vorschau des PDF (Blatt) mit den gewählten Bildern. */
    public static function vorschau(\PraxisherzModul $k, array $s, array $befund, array $bilder): string {
        $p = $k->praxis();
        $o = '<div class="so-blatt"><b>' . sono_h($p['name'] !== '' ? $p['name'] : 'Praxis') . '</b>' . ($p['street'] . $p['city'] !== '' ? '<br><small>' . sono_h(trim($p['street'] . ' · ' . $p['city'], ' ·')) . '</small>' : '') . '<hr>';
        $o .= self::befundText(Bausteine::text($s['art'], $befund));
        $o = str_replace('</h3>', '</h3><p class="so-pat">' . sono_h($s['name'] . ($s['geburtsdatum'] !== '' ? ', geb. ' . Studien::datumText($s['geburtsdatum']) : '')) . ' · ' . date('d.m.Y', (int)($s['bilder_zeit'] ?: $s['erstellt'])) . '</p>', $o);
        $gewaehlt = array_filter($bilder, static fn($b) => (int)$b['pdf'] === 1);
        if ($gewaehlt) {
            $o .= '<div class="so-mini">';
            foreach ($gewaehlt as $b) $o .= '<img src="' . sono_h(self::u('/bild/' . (int)$b['id'], ['g' => 'k'])) . '" alt="Bild ' . (int)$b['nr'] . '" loading="lazy">';
            $o .= '</div>';
        }
        return $o . '</div>';
    }

    public static function vorschauKarte(string $vorschau): string {
        return '<section class="card so-seitenkarte"><div class="so-kartenkopf"><h2>Vorschau PDF</h2></div><div id="so-vorschau">' . $vorschau . '</div></section>';
    }

    // ---- Bilder -------------------------------------------------------------------------------------------------------
    public static function bilderKarte(array $s, array $bilder, bool $waehlbar, string $titel = 'Bilder', string $gruppe = 'a'): string {
        $n = count(array_filter($bilder, static fn($b) => (int)$b['pdf'] === 1));
        $warten = $gruppe === 'a' ? ' data-so-zahl="' . count($bilder) . '" data-so-quelle="' . sono_h(self::u('/bilder-zahl', ['id' => (int)$s['id']])) . '"' : '';
        $o = '<section class="card so-seitenkarte" id="so-bilder-' . $gruppe . '"' . $warten . '><div class="so-kartenkopf"><h2>' . sono_h($titel) . '</h2>' . ($waehlbar && $bilder ? '<span class="tag ok" id="so-zahl">' . $n . ' von ' . count($bilder) . ' im PDF</span>' : '') . '</div>';
        if (!$bilder) return $o . '<p class="leerstand">' . ($s['status'] === 'warteliste' ? 'Noch keine Bilder. Der Patient steht auf der Warteliste des Geräts; die Bilder erscheinen hier von selbst.' : 'Keine Bilder.') . '</p></section>';
        $o .= self::fernHinweis($s, $bilder, self::u('/', ['id' => (int)$s['id']]));
        $o .= '<div class="so-raster" data-gruppe="' . $gruppe . '">';
        foreach ($bilder as $b) {
            $klein = self::u('/bild/' . (int)$b['id'], ['g' => 'k']);
            $o .= '<figure class="so-bild' . ((int)$b['pdf'] && $waehlbar ? ' an' : '') . ((int)($b['ausgelagert'] ?? 0) ? ' so-fern' : '') . '" data-bild="' . (int)$b['id'] . '" data-voll="' . sono_h(self::u('/bild/' . (int)$b['id'])) . '"' . ($b['film'] !== '' && !(int)($b['ausgelagert'] ?? 0) ? ' data-film="' . sono_h(self::u('/clip/' . (int)$b['id'] . '.mp4')) . '"' : '') . ' data-nr="' . (int)$b['nr'] . '">'
                . '<button type="button" class="so-gross" title="Bild ' . (int)$b['nr'] . ' groß ansehen" aria-label="Bild ' . (int)$b['nr'] . ' groß ansehen"><img src="' . sono_h($klein) . '" alt="" loading="lazy" width="' . max(1, (int)$b['breite']) . '" height="' . max(1, (int)$b['hoehe']) . '"></button>'
                . ($b['film'] !== '' ? '<span class="so-film" aria-hidden="true">' . self::ico('weiter') . '</span>' : '')
                . ($waehlbar ? '<button type="button" class="so-hk" role="checkbox" aria-checked="' . ((int)$b['pdf'] ? 'true' : 'false') . '" title="Ins PDF" aria-label="Bild ' . (int)$b['nr'] . ' ins PDF">' . self::ico('haken') . '</button>' : '')
                . '<figcaption>' . (int)$b['nr'] . ($b['film'] !== '' ? ' · Clip' : '') . '</figcaption></figure>';
        }
        return $o . '</div>' . ($waehlbar ? '<p class="hinweis">Haken = kommt ins PDF (höchstens ' . Studien::MAX_PDF_BILDER . '). Alle Bilder liegen im Netzwerkordner.</p>' : '') . '</section>';
    }

    /**
     * Hinweis über den Bildern, wenn große Dateien nur noch im Netzwerkordner liegen (hier dann nur die Vorschau): Knopf „Bilder holen“
     * bzw. – solange die Basis sie holt – eine Wartezeile, die sich selbst erneuert (sono.js).
     */
    public static function fernHinweis(array $s, array $bilder, string $zurueck): string {
        $fern = count(array_filter($bilder, static fn($b) => (int)($b['ausgelagert'] ?? 0) !== 0));
        if (!$fern) return '';
        $unterwegs = count(array_filter($bilder, static fn($b) => (int)($b['ausgelagert'] ?? 0) !== 0 && ($b['hol_job'] ?? '') !== ''));
        if ($unterwegs) return '<p class="hinweis so-fernzeile" data-so-holen="' . (int)$s['id'] . '" aria-busy="true">' . self::ico('aktualisieren') . ' ' . ($unterwegs === 1 ? 'Ein Bild wird' : $unterwegs . ' Bilder werden') . ' aus dem Netzwerkordner geholt …</p>';
        return '<form method="post" action="' . sono_h(self::u('/')) . '" class="so-fernzeile">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="holen"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="zurueck" value="' . sono_h($zurueck) . '">'
            . '<p class="hinweis">' . ($fern === 1 ? 'Ein Bild liegt' : $fern . ' Bilder liegen') . ' nur noch im Netzwerkordner – hier ist die kleine Vorschau zu sehen. '
            . self::hilfe('Ältere Bilder werden nach der eingestellten Zeit ausgelagert (Einstellungen → Bilder), damit der Server nicht vollläuft. Mit „Bilder holen“ kommen sie in voller Größe zurück, zum Beispiel für den Vergleich. Nach einer Woche liegen sie von selbst wieder nur im Netzwerkordner.') . '</p>'
            . '<button class="secondary mit-icon" type="submit">' . self::ico('herunterladen') . 'Bilder holen</button></form>';
    }

    // ---- Voruntersuchungen -------------------------------------------------------------------------------------------------------
    public static function vorher(array $s, array $vorher, int $vgl, string $bereich): string {
        if (!$vorher) return '';
        $o = '<details class="fold so-vorher" id="so-vorher"' . ($vgl || in_array($s['status'], Studien::OFFEN, true) ? ' open' : '') . '><summary><span>Voruntersuchungen</span><span class="zaehler leise">' . count($vorher) . '</span></summary><ul class="so-vorliste">';
        foreach ($vorher as $v) {
            $o .= '<li' . ((int)$v['id'] === $vgl ? ' class="an"' : '') . '><a href="' . sono_h(self::u('/', ['id' => $s['id'], 'vgl' => $v['id'], 'bereich' => $bereich])) . '#so-vergleich"><strong>' . date('d.m.Y', (int)($v['bilder_zeit'] ?: $v['erstellt'])) . '</strong> '
                . self::artIco((string)$v['art']) . sono_h(Bausteine::ARTEN[$v['art']] ?? 'Sono') . ($v['quelle'] === 'import' ? ' (übernommen)' : '') . ' · ' . (int)$v['bilder'] . ' Bilder</a></li>';
        }
        $ohne = !array_filter($vorher, static fn($v) => $v['quelle'] !== 'import');
        return $o . '</ul>' . ($ohne ? '<p class="hinweis">Übernommene Bilder haben keinen Befundtext. Zum Vergleichen ein Datum anklicken.</p>' : '') . '</details>';
    }

    public static function vergleich(array $s, array $v, array $text, array $bilder, bool $uebernehmbar, string $bereich): string {
        $o = '<section class="card so-vergleich" id="so-vergleich"><div class="so-kartenkopf"><h2>Voruntersuchung vom ' . date('d.m.Y', (int)($v['bilder_zeit'] ?: $v['erstellt'])) . '</h2>'
            . '<a class="ib" href="' . sono_h(self::u('/', ['id' => $s['id'], 'bereich' => $bereich])) . '" title="Vergleich schließen" aria-label="Vergleich schließen">' . self::ico('schliessen') . '</a></div>';
        $leer = !$text['zeilen'] && !$text['werte'] && $text['beurteilung'] === '';
        $o .= '<div class="so-vgl-text">' . ($v['quelle'] === 'import' && $leer ? '<p class="hinweis">Übernommene Bilder ohne Befundtext.</p>' : self::befundText($text)) . '</div>';
        if ($bilder) {
            $o .= self::fernHinweis($v, $bilder, self::u('/', ['id' => (int)$s['id'], 'vgl' => (int)$v['id'], 'bereich' => $bereich]));
            $o .= '<div class="so-raster so-vgl-bilder" data-gruppe="b">';
            foreach ($bilder as $b) {
                $o .= '<figure class="so-bild' . ((int)($b['ausgelagert'] ?? 0) ? ' so-fern' : '') . '" data-bild="' . (int)$b['id'] . '" data-voll="' . sono_h(self::u('/bild/' . (int)$b['id'])) . '"' . ($b['film'] !== '' && !(int)($b['ausgelagert'] ?? 0) ? ' data-film="' . sono_h(self::u('/clip/' . (int)$b['id'] . '.mp4')) . '"' : '') . ' data-nr="' . (int)$b['nr'] . '">'
                    . '<button type="button" class="so-gross" title="Mit heute vergleichen" aria-label="Bild ' . (int)$b['nr'] . ' der Voruntersuchung groß ansehen"><img src="' . sono_h(self::u('/bild/' . (int)$b['id'], ['g' => 'k'])) . '" alt="" loading="lazy"></button>'
                    . ($b['film'] !== '' ? '<span class="so-film" aria-hidden="true">' . self::ico('weiter') . '</span>' : '') . '<figcaption>' . (int)$b['nr'] . '</figcaption></figure>';
            }
            $o .= '</div><p class="hinweis">Ein Bild anklicken: Es erscheint groß neben dem heutigen Bild.</p>';
        }
        if ($uebernehmbar) {
            $o .= '<form method="post" action="' . sono_h(self::u('/')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="uebernehmen"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="von" value="' . (int)$v['id'] . '">'
                . '<button class="secondary mit-icon" type="submit" data-frage="Den Befund der Voruntersuchung als Ausgangspunkt übernehmen? Der heutige Befund wird ersetzt; die heutigen Messwerte bleiben.">' . self::ico('kopieren') . 'Befund als Ausgangspunkt übernehmen</button></form>';
        }
        return $o . '</section>';
    }

    // ---- abgeschlossene Untersuchung -------------------------------------------------------------------------------------------------------
    public static function fertig(array $s, array $text, bool $befundRecht): string {
        $o = '<section class="card" id="so-fertig"><div class="so-kartenkopf"><h2>Befund</h2><span class="tag ok">' . ($s['quelle'] === 'import' ? 'Übernommen' : 'Abgeschlossen am ' . date('d.m.Y', (int)$s['uebertragen'])) . '</span></div>';
        if ($s['quelle'] === 'import') {
            $o .= '<p class="hinweis">Diese Bilder stammen aus einem früheren Bilderordner und dienen dem Vergleich. Einen Befundtext gibt es dazu hier nicht.</p>';
            if ($s['vorname'] === '' && $s['nachname'] === '' || $s['geburtsdatum'] === '')
                return $o . '<p class="hinweis">Name oder Geburtsdatum fehlen. Sie werden ergänzt, sobald der Patient einmal aus T2med in Sono geöffnet wird (über die Patientennummer).</p></section>';
            if (!$befundRecht) return $o . '</section>';
            $arten = '';
            foreach (Bausteine::ARTEN as $a => $t) $arten .= '<option value="' . sono_h($a) . '">' . sono_h($t) . '</option>';
            return $o . '<form method="post" action="' . sono_h(self::u('/')) . '" class="so-abschluss">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="befund-uebernahme"><input type="hidden" name="id" value="' . (int)$s['id'] . '">'
                . '<label>Neuer Befund zu diesen Bildern <select name="art" required>' . $arten . '</select></label> <button class="mit-icon" type="submit">' . self::ico('bearbeiten') . 'Befund anlegen</button>'
                . '<p class="hinweis">Legt eine neue Untersuchung mit Kopien der Bilder an. Den Befund schreiben Sie dort wie gewohnt und übertragen ihn bei Bedarf an T2med (dafür den Patienten aus T2med in Sono öffnen).</p></form></section>';
        }
        $o .= '<div class="so-lesen">' . self::befundText($text) . '</div><p class="hinweis">' . sono_h(($s['kontext'] !== '' || $s['akte_weg'] !== '' ? 'An T2med übertragen' : 'Ohne T2med abgeschlossen') . ($s['uebertragen_von'] !== '' ? ' von ' . $s['uebertragen_von'] : '') . '.' . ($s['akte_weg'] !== '' ? ' ' . $s['akte_weg'] : '')) . '</p>'
            . '<div class="so-abschluss">' . self::untersuchungKnoepfe($s) . '<span class="so-knoepfe"><a class="button secondary mit-icon" href="' . sono_h(self::u('/pdf/' . (int)$s['id'])) . '" target="_blank" rel="noopener">' . self::ico('pdf') . 'PDF ansehen</a>';
        if ($befundRecht) {
            $o .= '<form method="post" action="' . sono_h(self::u('/')) . '" class="inline">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="oeffnen"><input type="hidden" name="id" value="' . (int)$s['id'] . '">'
                . '<button class="secondary mit-icon" type="submit" data-frage="Befund wieder öffnen? In T2med bleibt das bisherige Dokument stehen; beim erneuten Übertragen kommt ein weiteres dazu.">' . self::ico('rueckgaengig') . 'Wieder öffnen</button></form>';
        }
        return $o . '</span></div></section>';
    }

    /**
     * Knopf in der Patientenkarte einer Untersuchung: nur „Patient entfernen“ (Wunsch des Nutzers 11.12.2026, wie in den anderen Modulen:
     * der Patient verschwindet aus der Ansicht und aus dem Tab, die Untersuchung bleibt). Löschen und „Von der Warteliste nehmen“
     * stehen unten in der Befundkarte neben „PDF ansehen“.
     */
    public static function knoepfe(array $s, array $geraete, bool $befundRecht, string $bereich = 'offen'): string {
        return '<a class="button pk-knopf pk-weg pk-symbol" href="' . sono_h(self::u('/', ['bereich' => $bereich, 'liste' => 1])) . '" title="Patient entfernen (Untersuchung bleibt)" aria-label="Patient entfernen" data-so-weg>' . self::ico('loeschen') . '</a>';
    }

    /** Löschen (rot, mit Rückfrage) bzw. „Von der Warteliste nehmen“ als eigene Formulare neben „PDF ansehen“; $extern = Knopf steht in einem anderen Formular (form=). */
    public static function untersuchungKnoepfe(array $s, bool $extern = false): string {
        $form = static fn(string $aktion, string $inhalt): string => '<form method="post" action="' . sono_h(self::u('/')) . '" class="inline" id="so-' . $aktion . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . (int)$s['id'] . '">' . $inhalt . '</form>';
        $o = '';
        if ($s['status'] === 'warteliste' && !empty(self::$r['auftrag'])) {
            $knopf = '<button class="secondary mit-icon" type="submit"' . ($extern ? ' form="so-abbrechen"' : '') . ' data-frage="Auftrag von der Warteliste nehmen?">' . self::ico('schliessen') . 'Von der Warteliste nehmen</button>';
            $o .= $extern ? $knopf : $form('abbrechen', $knopf);
        } elseif ($s['status'] !== 'warteliste' && !empty(self::$r['befund'])) {
            $knopf = '<button class="ib rot" type="submit"' . ($extern ? ' form="so-loeschen"' : '') . ' title="Untersuchung löschen" aria-label="Untersuchung löschen" data-loeschen="Untersuchung mit Bildern löschen?">' . self::ico('loeschen') . '</button>';
            $o .= $extern ? $knopf : $form('loeschen', $knopf);
        }
        return $o;
    }

    /** Die leeren Formulare zu untersuchungKnoepfe(…, true) – außerhalb des Abschluss-Formulars. */
    public static function untersuchungFormulare(array $s): string {
        $form = static fn(string $aktion): string => '<form method="post" action="' . sono_h(self::u('/')) . '" class="inline" id="so-' . $aktion . '" hidden>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . (int)$s['id'] . '"></form>';
        if ($s['status'] === 'warteliste' && !empty(self::$r['auftrag'])) return $form('abbrechen');
        if ($s['status'] !== 'warteliste' && !empty(self::$r['befund'])) return $form('loeschen');
        return '';
    }

    /** Großansicht (ein Bild oder zwei nebeneinander); gefüllt vom Skript. */
    public static function dialog(): string {
        return '<dialog id="so-dialog" class="so-dialog" aria-label="Bild groß"><div class="so-dkopf"><span id="so-dtitel"></span><button type="button" class="ib" id="so-dzu" title="Schließen" aria-label="Schließen">' . self::ico('schliessen') . '</button></div>'
            . '<div class="so-dinhalt"><div class="so-dseite" data-seite="a"><p class="so-dname">Heute</p><div class="so-dbild"></div><p class="so-dnav"><button type="button" class="ib" data-schritt="-1" title="Vorheriges Bild" aria-label="Vorheriges Bild">' . self::ico('zurueck') . '</button><span></span><button type="button" class="ib" data-schritt="1" title="Nächstes Bild" aria-label="Nächstes Bild">' . self::ico('weiter') . '</button></p></div>'
            . '<div class="so-dseite" data-seite="b" hidden><p class="so-dname">Voruntersuchung</p><div class="so-dbild"></div><p class="so-dnav"><button type="button" class="ib" data-schritt="-1" title="Vorheriges Bild" aria-label="Vorheriges Bild">' . self::ico('zurueck') . '</button><span></span><button type="button" class="ib" data-schritt="1" title="Nächstes Bild" aria-label="Nächstes Bild">' . self::ico('weiter') . '</button></p></div></div></dialog>';
    }
}
