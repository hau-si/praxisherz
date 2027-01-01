<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** HTML des Moduls. Texte kommen maskiert heraus; Farben und Größen stehen in public/assets/doku.css. */
final class Ansicht {
    public const SEITEN = ['/' => ['Gespräch', 'mikrofon', 'aufnehmen'], '/aufgaben' => ['Aufgaben', 'checkliste', 'aufgaben'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'einstellungen']];
    /** @var array<string,bool> */
    public static array $r = [];
    public static string $csrf = '';
    /** Liste links: so viele Aufnahmen überspringen („Ältere“). */
    public static int $ab = 0;
    private static ?\PraxisherzFristen $fristen = null;
    /** Löschfristen, je Aufruf der Seite einmal gelesen. */
    private static function fristen(): \PraxisherzFristen { return self::$fristen ??= doku_modul()->fristen(); }

    public static function u(string $pfad, array $q = []): string { return doku_basis() . $pfad . ($q ? '?' . http_build_query($q) : ''); }
    public static function ico(string $name): string { return \PraxisherzModul::symbol($name); }
    public static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . doku_h(self::$csrf) . '">'; }

    public static function kopf(): string {
        $v = static fn(string $f): string => doku_h(doku_basis()) . '/assets/' . $f . '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . doku_h(self::$csrf) . '"><link rel="stylesheet" href="' . $v('doku.css') . '"><script src="' . $v('doku.js') . '" defer></script>';
    }

    public static function kopfzeile(string $route): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Doku</p><h1>' . doku_h(self::SEITEN[$route][0]) . '</h1></div><nav class="start-tools" aria-label="Doku">';
        foreach (self::SEITEN as $pfad => [$text, $symbol, $recht]) {
            if (empty(self::$r[$recht])) continue;
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . doku_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . $text . ($pfad === '/aufgaben' && ($n = Aufgaben::zahl()) > 0 ? '<span class="zaehler leise">' . $n . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    public static function meldung(string $ok, string $fehler): string {
        return ($ok !== '' ? '<p class="notice" role="status">' . doku_h($ok) . '</p>' : '') . ($fehler !== '' ? '<p class="error" role="alert">' . doku_h($fehler) . '</p>' : '');
    }

    /** Formular mit einem Knopf und versteckten Feldern. */
    private static function knopf(string $aktion, array $felder, string $innen, string $klasse = 'button secondary', string $attr = ''): string {
        $o = '<form method="post" class="gd-inline" action="' . doku_h(self::u('/')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . doku_h((string)$w) . '">';
        return $o . '<button class="' . $klasse . '"' . $attr . '>' . $innen . '</button></form>';
    }

    private static function geb(string $d): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $d, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    private static function patientName(array $s): string {
        if ((int)$s['probe'] === 1) return 'Ohne Patient';
        $p = $s['patient'];
        $n = trim(($p['nachname'] ?? '') . (($p['vorname'] ?? '') !== '' ? ', ' . $p['vorname'] : ''), ', ');
        return $n !== '' ? $n : 'Patient nicht lesbar';
    }

    // ---- Arbeitsseite: oben der Patient, links die Aufnahmen, rechts Aufnahme, Gespräch und Entwurf ----------------------------------
    /** $s = null: neue Aufnahme. $b = gewählter Reiter („offen“, „fertig“) oder '' = der des Gesprächs. */
    public static function seite(\PraxisherzModul $k, ?array $s, string $b): string {
        $neu = $s === null;
        $s ??= Sitzungen::neu();
        $fertig = $s['stand'] === 'uebertragen';
        $p = $s['patient'] + ['nummer' => '', 'nachname' => '', 'vorname' => '', 'geburtsdatum' => '', 'name' => ''];
        $wem = Zuordnung::marke($s);
        // Wer ein Gespräch öffnet, wählt dessen Patienten für den Tab (core.js)
        $oeffnet = $p['nachname'] !== '' && $p['geburtsdatum'] !== '' ? ' data-ph-oeffnet="' . doku_h((string)json_encode(['quelle' => $p['nummer'] !== '' ? 'telefonbuch' : 'hand', 'vorname' => $p['vorname'], 'nachname' => $p['nachname'],
            'geburtsdatum' => $p['geburtsdatum'], 'nummer' => $p['nummer']], JSON_UNESCAPED_UNICODE)) . '"' : '';
        $o = '<div class="gd-seite"' . $oeffnet . ($fertig ? '' : ' id="gd" data-s="' . $s['id'] . '" data-p="' . $wem . '" data-g="' . (int)$s['g_nr'] . '" data-e="' . (int)$s['e_nr'] . '" data-wartet="' . (self::wartet($s) ? 1 : 0) . '"') . '>'
            . '<div class="pk-platz">' . ((int)$s['probe'] === 1 ? '<div id="gd-wahl" class="pk-gleich"></div>' : self::patientKarte($s, $p, $fertig ? '' : $wem)) . '</div>'
            . '<div class="gd-raster' . ($neu && $b !== '' ? ' gd-liste-vorn' : '') . '">' . self::spalte($k, $s, $b !== '' ? $b : ($fertig ? 'fertig' : 'offen')) . '<div class="gd-arbeit">';
        if ($fertig) return $o . self::fertig($k, $s) . self::danachKarte($k, $s) . '</div></div></div>';
        $h = \PraxisherzGdt::haken($k);
        // Schmal steht die Liste unter der Arbeit: oben ein Sprung dorthin; die Zahl führt doku.js mit
        $offen = Sitzungen::anzahl('offen');
        $o .= $b === 'fertig' || ($neu && $b !== '') ? '' : '<a class="gd-zurliste" id="gd-zurliste" href="#gd-spalte"' . ($offen === 0 ? ' hidden' : '') . '>' . self::ico('liste') . '<span>Offene Aufnahmen (<b>' . $offen . '</b>)</span></a>';
        return $o . ($h['gdt'] || $h['fhir'] ? '' : '<p class="gd-grund">Für Doku ist noch kein Weg nach T2med eingeschaltet (Einrichtung → T2med → Zugang je Modul).</p>')
            . self::aufnahmeKarte($k, $s) . '<div class="gd-gitter">' . self::gespraechKarte($s) . self::entwurfKarte($k, $s) . '</div>' . self::danachKarte($k, $s) . '</div></div></div>';
    }

    /** Patientenleiste der Basis; $wem = Prüfwert für die Mülltonne, '' = der Patient ist fest (übertragen). */
    private static function patientKarte(array $s, array $p, string $wem): string {
        $quelle = in_array($p['quelle'] ?? '', ['telefonbuch', 'hand'], true) ? $p['quelle'] : 't2med';
        $info = array_filter([self::geb($p['geburtsdatum']) !== '' ? 'geb. ' . self::geb($p['geburtsdatum']) : '', $p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : 'ohne Patientennummer']);
        $weg = $wem === '' ? '' : '<form method="post" class="gd-inline" action="' . doku_h(self::u('/')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="patient-weg"><input type="hidden" name="s" value="' . $s['id'] . '"><input type="hidden" name="vorher" value="' . $wem . '">'
            . \PraxisherzModul::patientWeg('Patient entfernen', 'data-loeschen="Patient entfernen?"', 'submit') . '</form>';
        return \PraxisherzModul::patientKarte(['id' => 'patient-karte', 'name' => $p['nachname'] === '' && $p['name'] === '' ? 'Patient nicht lesbar' : $p['name'], 'nachname' => $p['nachname'], 'vorname' => $p['vorname'], 'info' => implode(' · ', $info), 't2med' => $quelle === 't2med',
            'quelle' => $quelle, 'akte' => $p['nummer'] !== '', 'nummer' => $p['nummer'], 'modul' => 'doku', 'csrf' => self::$csrf, 'geburtsdatum' => $p['geburtsdatum']], $weg);
    }

    /** Linke Spalte: Aufnahmen und Entwürfe, „+“ für eine neue Aufnahme. */
    private static function spalte(\PraxisherzModul $k, array $s, string $b): string {
        $zahl = ['offen' => Sitzungen::anzahl('offen'), 'fertig' => Sitzungen::anzahl('uebertragen')];
        $ab = self::$ab < $zahl[$b] ? self::$ab : 0;
        $liste = Sitzungen::liste($k, $b === 'offen' ? 'offen' : 'uebertragen', $ab);
        $o = '<aside class="vg-spalte" id="gd-spalte" data-b="' . $b . '"><div class="vg-kopf"><h2>Aufnahmen</h2><span class="vg-kopf-knoepfe"><a class="ib haupt" id="gd-plus" href="' . doku_h(self::u('/')) . '" title="Neue Aufnahme" aria-label="Neue Aufnahme">' . self::ico('plus') . '</a>'
            . '<a class="ib" href="' . doku_h(self::u('/', $s['id'] !== '' ? ['s' => $s['id'], 'b' => $b] : ['b' => $b])) . '" title="Liste aktualisieren" aria-label="Liste aktualisieren">' . self::ico('aktualisieren') . '</a></span></div><nav class="vg-reiter" aria-label="Stand">';
        foreach (['offen' => 'Offen', 'fertig' => 'Übertragen'] as $w => $t) $o .= '<a class="vg-tab' . ($w === $b ? ' on' : '') . '" href="' . doku_h(self::u('/', ['b' => $w])) . '"' . ($w === $b ? ' aria-current="page"' : '') . '>' . $t . '<span class="n">' . $zahl[$w] . '</span></a>';
        $o .= '</nav><input type="search" id="gd-suche" placeholder="Name oder Nummer suchen" aria-label="Aufnahmen durchsuchen" maxlength="60" autocomplete="off"><div class="vg-liste" id="gd-liste">';
        foreach ($liste as $z) $o .= self::zeile($z, $z['id'] === $s['id']);
        $blatt = static fn(int $n, string $t): string => '<a class="button secondary small" href="' . doku_h(self::u('/', ['b' => $b] + ($n > 0 ? ['ab' => $n] : []))) . '">' . $t . '</a>';
        if ($zahl[$b] > Sitzungen::LISTE) $o .= '<p class="gd-klein">' . ($ab + 1) . ' bis ' . ($ab + count($liste)) . ' von ' . $zahl[$b] . ($ab > 0 ? ' ' . $blatt(max(0, $ab - Sitzungen::LISTE), 'Neuere') : '') . ($ab + count($liste) < $zahl[$b] ? ' ' . $blatt($ab + Sitzungen::LISTE, 'Ältere') : '') . '</p>';
        return $o . '</div><p class="vg-leer" id="gd-leer"' . ($liste ? ' hidden' : '') . '>' . ($b === 'offen' ? 'Keine offene Aufnahme.' : (self::fristen()->wert('uebertragen') === null ? 'Noch nichts übertragen.' : 'Nichts übertragen in den letzten ' . self::fristen()->text('uebertragen', null, true) . '.')) . '</p></aside>';
    }

    /** Eine Zeile der Spalte; $s aus Sitzungen::liste oder ::eins. Löschen gibt es nur an der gewählten. */
    public static function zeile(array $s, bool $aktiv): string {
        $m = new \PraxisherzMarke((string)$s['marke']);
        $entwurf = isset($s['hat_entwurf']) ? (bool)$s['hat_entwurf'] : !Entwurf::istLeer($s['entwurf']);
        $gespraech = isset($s['hat_gespraech']) ? (bool)$s['hat_gespraech'] : $s['gespraech'] !== '';
        [$stand, $farbe] = match (true) {
            $s['stand'] === 'uebertragen' && $s['gdt_stand'] === 'fehler' => ['nicht geschrieben', 'rot'],
            $s['stand'] === 'uebertragen' => ['übertragen', 'grau'],
            (bool)$m->unklar(time()) => ['bitte nachsehen', 'rot'],
            $s['fehler'] !== '' => ['nicht übertragen', 'rot'],
            $s['e_stand'] === 'wartet' => ['Entwurf wird geschrieben', 'blau'],
            $entwurf => ['zu prüfen', 'gelb'],
            $gespraech => ['ohne Entwurf', 'gelb'],
            default => ['noch leer', 'gruen'],
        };
        $ohne = (int)$s['probe'] === 1;
        $weg = $s['stand'] === 'offen' ? Sitzungen::loeschtAm($s, self::fristen()) : null;
        $name = self::patientName($s);
        $o = '<div class="vg-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" data-id="' . $s['id'] . '" data-suche="' . doku_h(mb_strtolower($name . ' ' . ($s['patient']['nummer'] ?? '') . ' ' . self::geb((string)($s['patient']['geburtsdatum'] ?? '')))) . '"><a class="vg-zeile-kopf" href="' . doku_h(self::u('/', ['s' => $s['id']])) . '"'
            . ($aktiv ? ' aria-current="true"' : '') . '><span><strong>' . doku_h($name) . '</strong><small>' . doku_h(\PraxisherzModul::wann((int)$s['erstellt']) . ' · ' . $stand) . '</small>' . ($s['erstellt_von'] !== '' ? '<small>' . doku_h($s['erstellt_von']) . '</small>' : '')
            . ($weg !== null && $weg - time() < Sitzungen::TAGE_HINWEIS * 86400 ? '<small><strong>wird am ' . doku_uhr($weg, 'd.m.') . ' gelöscht</strong></small>' : '') . '</span>' . ($ohne ? '<span class="tag warn">zuordnen</span>' : ($farbe === 'rot' ? '<span class="tag err">Fehler</span>' : '')) . '</a>';
        if ($aktiv) $o .= '<div class="vg-fuss"><span class="vg-aktionen">' . self::knopf('loeschen', ['s' => $s['id'], 'b' => $s['stand'] === 'uebertragen' ? 'fertig' : 'offen'], self::ico('loeschen'), 'ib rot', ' title="Gespräch und Entwurf löschen" aria-label="Gespräch und Entwurf löschen" data-loeschen="Gespräch löschen?"') . '</span></div>';
        return $o . '</div>';
    }

    public static function wartet(array $s): bool { return $s['e_stand'] === 'wartet' || $s['a_stand'] === 'wartet' || (bool)array_filter($s['aufnahmen'], static fn(array $a): bool => $a['stand'] === 'wartet'); }

    private static function aufnahmeKarte(\PraxisherzModul $k, array $s): string {
        $z = Ki::zustand($k, 'ton');
        $haupt = Entwurf::istLeer($s['entwurf']) ? 'primary' : 'secondary';      // ein grüner Hauptknopf: erst aufnehmen, mit Entwurf übertragen
        $o = '<section class="card gd-aufnahme" aria-labelledby="gd-auf-h"><h2 id="gd-auf-h">Aufnahme</h2>';
        if (!$z['an']) $o .= '<p class="gd-grund">' . doku_h($z['grund']) . ' Gespräch und Entwurf lassen sich trotzdem von Hand schreiben.</p>';
        else {
            $schon = Aufnahmen::einverstanden($s);
            $o .= '<div id="gd-vor">' . ($schon ? '<p class="gd-klein">' . self::ico('haken') . 'Einverständnis bestätigt um ' . doku_uhr((int)$s['einverstanden'], 'H:i') . ' Uhr.</p>'
                : (Bestaetigung::noetig('einverstanden') ? '<label class="gd-haken"><input type="checkbox" id="gd-ja"> <span>' . doku_h(Aufnahmen::EINVERSTANDEN) . '</span></label>' : '<p class="gd-klein">Nur aufnehmen, wenn alle im Raum einverstanden sind.</p>'))
                . '<div class="gd-knoepfe"><button type="button" class="button ' . $haupt . ' mit-icon" id="gd-start">' . self::ico('mikrofon') . '<span>' . (array_filter($s['aufnahmen'], static fn(array $a): bool => $a['ziel'] === '') ? 'Aufnahme fortsetzen' : 'Aufnahme starten') . '</span></button><button type="button" class="button secondary mit-icon" id="gd-diktat">' . self::ico('mikrofon') . '<span>Diktieren</span></button>'
                . '<span class="gd-klein" id="gd-dhin">Diktat: nur Sie sprechen' . (Bestaetigung::noetig('einverstanden') && !$schon ? ', ohne Haken' : '') . '.</span><label class="gd-mikro" id="gd-mikro" hidden><span>Mikrofon</span><select id="gd-mikrowahl"></select></label></div></div>'
                . '<div id="gd-laeuft" hidden><p class="gd-zeit"><span class="gd-punkt" aria-hidden="true"></span><strong id="gd-wort">Aufnahme läuft</strong> <span id="gd-uhr">0:00</span></p>'
                . '<meter id="gd-pegel" min="0" max="100" value="0" aria-label="Lautstärke am Mikrofon"></meter><div class="gd-knoepfe"><button type="button" class="button primary" id="gd-ende">Aufnahme beenden</button>'
                . '<button type="button" class="button secondary" id="gd-pause">Pause</button></div></div><p class="error" id="gd-tonfehler" role="alert" hidden></p>';
        }
        return $o . '<div id="gd-lage" aria-live="polite">' . self::lage($k, $s) . '</div></section>';
    }

    /** Was gerade läuft, wartet oder nicht geklappt hat (auch einzeln für /nachsehen). */
    public static function lage(\PraxisherzModul $k, array $s, string $fenster = ''): string {
        $o = '';
        foreach ($s['aufnahmen'] as $a) {
            $n = Aufnahmen::name($a, $s['aufnahmen']);
            if (Aufnahmen::insFeld($a) && in_array($a['stand'], ['wartet', 'leer'], true) && $a['fehler'] === '') continue;          // steht am Feld
            $hin = ['s' => $s['id'], 'nr' => (int)$a['nr']];
            $wegK = self::knopf('verwerfen', $hin, 'Verwerfen', 'button secondary small', ' data-loeschen="Aufnahme löschen?"');
            if ($a['stand'] === 'wartet') $o .= '<p class="gd-wartet">' . $n . ' wird in Text umgewandelt …' . ($a['fehler'] !== '' ? ' Neuer Versuch nach: ' . doku_h($a['fehler']) : '') . '</p>' . (($g = Ki::wartegrund($k, 'ton')) !== '' ? '<p class="gd-grund">' . doku_h($g) . '</p>' : '');
            elseif ($a['stand'] === 'leer') $o .= '<p class="gd-klein">' . $n . ': kein gesprochener Text erkannt.</p>';
            elseif ($a['stand'] === 'fehler') $o .= '<div class="gd-problem"><p>' . $n . ' ist noch nicht im Text: ' . doku_h($a['fehler']) . '</p>'
                . ($a['fehler'] === Aufnahmen::VERLOREN ? self::knopf('verwerfen', $hin, 'Hinweis entfernen', 'button secondary small') : self::knopf('erneut', $hin, 'Noch einmal versuchen', 'button secondary small') . $wegK) . '</div>';
            elseif ($a['stand'] === 'laeuft' && $a['fenster'] !== $fenster) $o .= Aufnahmen::still($a) ? '<div class="gd-problem"><p>' . $n . ' wurde unterbrochen. Was bis dahin ankam, ist noch da.</p>' . self::knopf('erneut', $hin, 'In Text umwandeln', 'button secondary small') . $wegK . '</div>'
                : '<p class="gd-wartet">' . $n . ' läuft in einem anderen Fenster.</p>';
        }
        if ($s['e_stand'] === 'wartet') $o .= '<p class="gd-wartet">Der Entwurf wird geschrieben …' . ($s['e_fehler'] !== '' ? ' Neuer Versuch nach: ' . doku_h($s['e_fehler']) : '') . '</p>' . (($g = Ki::wartegrund($k, 'text')) !== '' ? '<p class="gd-grund">' . doku_h($g) . '</p>' : '');
        return $o;
    }

    private static function gespraechKarte(array $s): string {
        $fest = Sitzungen::hoertGespraech($s);
        return '<details class="card gd-gespraech" id="gd-gespraech" open><summary><h2>Gespräch</h2></summary><p class="gd-klein" id="gd-ohne"' . (self::ohneSprecher($s['gespraech']) ? '' : ' hidden') . '>Ohne Sprechertrennung: Die gewählte KI unterscheidet nicht, wer spricht.</p>'
            . '<textarea id="gd-text" maxlength="' . Sitzungen::GESPRAECH_MAX . '" aria-label="Text des Gesprächs" spellcheck="false" data-nicht-merken placeholder="Nach der Aufnahme steht hier das Gespräch, darunter ein Diktat. Sie können auch selbst etwas schreiben."' . ($fest ? ' readonly' : '') . '>' . doku_h($s['gespraech']) . '</textarea>'
            . '<p class="gd-klein">Von der Spracherkennung, kann Hörfehler enthalten. Die Nummern der Sprecher gelten nur innerhalb einer Aufnahme.</p></details>';
    }

    public static function ohneSprecher(string $t): bool { return Ki::laden()['sprecher'] && str_contains($t, '--- Aufnahme ') && !str_contains($t, '[Sprecher '); }

    private static function entwurfKarte(\PraxisherzModul $k, array $s): string {
        $zahlen = Entwurf::neueZahlen($s['entwurf'], Sitzungen::gesagt($s));
        $mikro = Ki::zustand($k, 'ton')['an'];
        $diktat = self::diktatStand($s);
        $o = '<section class="card gd-entwurf" aria-labelledby="gd-ent-h"><div class="gd-kopf"><h2 id="gd-ent-h">Entwurf für die Akte</h2><span class="gd-stand" id="gd-gesichert" role="status"></span></div>'
            . '<form method="post" id="gd-akte" action="' . doku_h(self::u('/')) . '" data-nicht-merken>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="uebertragen"><input type="hidden" name="s" value="' . $s['id'] . '"><input type="hidden" name="p" value="' . Zuordnung::marke($s) . '"><input type="hidden" name="e_nr" id="gd-enr" value="' . (int)$s['e_nr'] . '">';
        foreach (Entwurf::FELDER as $f => $name) {
            $o .= '<div class="gd-feld"><div class="gd-feldkopf"><label for="gd-' . $f . '">' . $name . '</label>' . ($mikro ? '<button type="button" class="ib" data-diktat="' . $f . '" aria-pressed="false" title="' . $name . ' diktieren" aria-label="' . $name . ' diktieren">' . self::ico('mikrofon') . '</button>' : '') . '</div><textarea name="felder[' . $f . ']" id="gd-' . $f . '" data-feld="' . $f . '" rows="3" maxlength="' . Entwurf::SPEICHER_MAX . '">' . doku_h($s['entwurf'][$f]) . '</textarea>'
                . '<p class="gd-klein gd-diktat" id="gd-d-' . $f . '"' . (isset($diktat[$f]) ? '' : ' hidden') . '>' . doku_h($diktat[$f] ?? '') . '</p>'
                . '<p class="gd-zahl" id="gd-z-' . $f . '"' . (isset($zahlen[$f]) ? '' : ' hidden') . '>' . doku_h(self::zahlenText($zahlen[$f] ?? [])) . '</p></div>';
        }
        $marke = new \PraxisherzMarke((string)$s['marke']);
        $unklar = $marke->unklar(time());
        if ($s['fehler'] !== '' && !$unklar) $o .= '<p class="error" role="alert">' . doku_h($s['fehler']) . '</p>';
        if (!empty(self::$r['uebertragen'])) {
            $grund = $unklar ? '' : Akte::hindernis($k, $s);
            $o .= '<div class="gd-abschluss" id="gd-abschluss"' . ($unklar ? ' hidden' : '') . '>' . (Bestaetigung::noetig('geprueft') ? '<label class="gd-haken"><input type="checkbox" name="geprueft" id="gd-geprueft" value="1"> <span>' . doku_h(Bestaetigung::ARTEN['geprueft'][1]) . '</span></label>' : '')
                . '<p class="gd-grund" id="gd-grund"' . ($grund === '' ? ' hidden' : '') . '>' . doku_h($grund) . '</p>'
                . '<button class="button ' . (Entwurf::istLeer($s['entwurf']) ? 'secondary' : 'primary') . ' mit-icon" id="gd-senden">' . self::ico('ordner') . 'In die Akte</button></div>';
        } else $o .= '<p class="gd-klein">Übertragen darf, wer das Recht dazu hat. Der Entwurf bleibt links unter „Offen“.</p>';
        $o .= '</form>';
        if ($unklar) {
            $o .= '<div class="gd-problem" id="gd-frage"><p><strong>' . \PraxisherzMarke::FRAGE . '</strong> ' . \PraxisherzMarke::HINWEIS . '</p>'
                . (!empty(self::$r['uebertragen']) ? self::knopf('nachgesehen', ['s' => $s['id'], 'stand' => $marke->kennung(), 'wahl' => 'ja'], \PraxisherzMarke::JA, 'button secondary') . self::knopf('nachgesehen', ['s' => $s['id'], 'stand' => $marke->kennung(), 'wahl' => 'nein'], \PraxisherzMarke::NEIN, 'button secondary') : '') . '</div>';
        }
        return $o . '<div id="gd-neu">' . self::neuKnopf($k, $s) . '</div></section>';
    }

    /** @param list<string> $z */
    public static function zahlenText(array $z): string { return $z ? 'Bitte prüfen, steht so nicht im Gespräch: ' . implode(' · ', array_slice($z, 0, 12)) . (count($z) > 12 ? ' …' : '') : ''; }

    /** Knopf „Entwurf schreiben lassen“ bzw. „Neu zusammenfassen“; darunter, warum er fehlt oder was nicht geklappt hat. */
    public static function neuKnopf(\PraxisherzModul $k, array $s): string {
        if ($s['e_stand'] === 'wartet' || Sitzungen::hoertGespraech($s) || trim($s['gespraech']) === '') return '';
        $o = $s['e_stand'] === 'fehler' ? '<p class="gd-problem">Die KI hat keinen Entwurf geliefert: ' . doku_h($s['e_fehler']) . '</p>' : '';
        $z = Ki::zustand($k, 'text');
        if (!$z['an']) return $o . '<p class="gd-grund">' . doku_h($z['grund']) . '</p>';
        $leer = Entwurf::istLeer($s['entwurf']);
        if (!$leer && $s['e_quelle'] !== '' && $s['e_quelle'] !== Sitzungen::quelle($s['gespraech'])) $o .= '<p class="gd-klein">Das Gespräch hat sich geändert, seit dieser Entwurf geschrieben wurde.</p>';
        return $o . self::knopf('entwurf', ['s' => $s['id'], 'e_nr' => (int)$s['e_nr']], self::ico('ki') . ($leer ? 'Entwurf schreiben lassen' : 'Neu zusammenfassen'), 'button secondary mit-icon', $leer ? '' : ' data-frage="' . ((int)$s['hand'] === 1 ? 'Ihre Änderungen ersetzen?' : 'Entwurf ersetzen?') . '"');
    }

    private static function fertig(\PraxisherzModul $k, array $s): string {
        [$text, $art] = Akte::gdtStand($k, $s);
        $o = '<section class="card gd-fertig" data-s="' . $s['id'] . '" data-gdt="' . ($s['gdt'] !== '' && $s['gdt_stand'] === '' ? 1 : 0) . '" data-danach="' . ($s['a_stand'] === 'wartet' ? 1 : 0) . '"><h2>Übertragen</h2><p>' . doku_h(doku_uhr((int)$s['uebertragen'])) . ' Uhr' . ($s['uebertragen_von'] !== '' ? ' von ' . doku_h($s['uebertragen_von']) : '') . '. ' . doku_h($s['akte_weg']) . '</p>'
            . '<p id="gd-gdt" class="gd-gdt ' . $art . '"' . ($text === '' ? ' hidden' : '') . ' role="status">' . doku_h($text) . '</p>';
        if ($s['gdt_stand'] === 'fehler' && !empty(self::$r['uebertragen'])) $o .= self::knopf('wiederoeffnen', ['s' => $s['id']], 'Noch einmal übertragen', 'button primary');
        foreach (Entwurf::FELDER as $f => $name) if ($s['entwurf'][$f] !== '') $o .= '<h3>' . $name . '</h3><p class="gd-lesen">' . nl2br(doku_h($s['entwurf'][$f])) . '</p>';
        $weg = Sitzungen::loeschtAm($s, self::fristen());
        return $o . ($weg === null ? '' : '<p class="gd-klein">Gespräch und Entwurf werden hier am ' . doku_uhr($weg, 'd.m.Y') . ' gelöscht.</p>') . '</section>';
    }

    // ---- Danach zu tun: Punkte für den Empfang -----------------------------------------------------------------------------------
    /** Was an den Feldern über ihr Diktat steht. @return array<string,string> */
    public static function diktatStand(array $s): array {
        $o = [];
        foreach ($s['aufnahmen'] as $a) {
            if (!Aufnahmen::insFeld($a)) continue;
            $t = match ($a['stand']) { 'wartet' => 'Das Diktat wird in Text umgewandelt …', 'leer' => 'Diktat: kein gesprochener Text erkannt.', 'fehler' => 'Das Diktat ist noch nicht im Text. Mehr dazu oben bei „Aufnahme“.', default => '' };
            if ($t !== '') $o[$a['ziel']] = $t; else unset($o[$a['ziel']]);
        }
        return $o;
    }

    /** @param list<string> $punkte */
    private static function punkte(array $punkte): string {
        return implode('', array_map(static fn(string $p): string => self::haken('punkte[]', $p, false, $p), $punkte));
    }

    /** Vorschläge der KI (auch einzeln für /nachsehen); nie angehakt. */
    public static function danachKi(\PraxisherzModul $k, array $s): string {
        if (!Aufgaben::kiAn()) return '';
        if ($s['a_stand'] === 'wartet') return '<p class="gd-wartet">Die KI sucht im Gespräch nach Aufgaben …</p>';
        if ($s['a_stand'] === 'fehler') return '<p class="gd-klein">Die KI hat keine Vorschläge geliefert: ' . doku_h($s['a_fehler']) . '</p>';
        $schon = self::gegebene($k, $s['id']);
        $neu = array_values(array_filter($s['vorschlaege'], static fn(string $p): bool => !isset($schon[mb_strtolower($p)])));
        return $neu ? '<h3>Aus dem Gespräch, von der KI</h3>' . self::punkte($neu) : '';
    }

    /** @return array<string,true> Texte (klein), die zu diesem Gespräch schon am Empfang sind */
    private static function gegebene(\PraxisherzModul $k, string $id): array {
        $o = [];
        foreach (Aufgaben::zum($k, $id) as $l) foreach ($l as $a) $o[mb_strtolower($a['text'])] = true;
        return $o;
    }

    private static function danachKarte(\PraxisherzModul $k, array $s): string {
        $o = '<section class="card gd-danach" id="gd-danach" aria-labelledby="gd-dan-h"><h2 id="gd-dan-h">Danach zu tun</h2>';
        foreach (Aufgaben::zum($k, $s['id']) as $l) {
            $fertig = array_filter($l, static fn(array $a): bool => $a['stand'] === 'erledigt');
            $o .= '<div class="gd-gabe"><div><p class="gd-klein">' . self::ico('haken') . 'An den Empfang gegeben ' . doku_h(\PraxisherzModul::wann((int)$l[0]['zeit'])) . ($l[0]['von'] !== '' ? ' von ' . doku_h($l[0]['von']) : '') . '</p><ul>';
            foreach ($l as $a) $o .= '<li>' . doku_h($a['text']) . ($a['stand'] === 'erledigt' ? ' <span class="tag ok">erledigt</span>' : '') . '</li>';
            $o .= '</ul></div>' . ($fertig ? '' : self::knopf('danach-zurueck', ['s' => $s['id'], 'gabe' => $l[0]['gabe']], 'Zurücknehmen', 'button secondary small')) . '</div>';
        }
        $schon = self::gegebene($k, $s['id']);
        $ki = array_fill_keys(array_map('mb_strtolower', $s['vorschlaege']), true);
        $liste = array_values(array_filter(Aufgaben::liste(), static fn(string $p): bool => !isset($schon[mb_strtolower($p)]) && !isset($ki[mb_strtolower($p)])));
        $haus = $liste ? self::punkte($liste) : '';
        return $o . '<form method="post" id="gd-danach-form" action="' . doku_h(self::u('/')) . '" data-nicht-merken data-ohne="' . (int)$s['probe'] . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="danach"><input type="hidden" name="s" value="' . $s['id'] . '"><input type="hidden" name="p" value="' . Zuordnung::marke($s) . '"><input type="hidden" name="gabe" value="' . bin2hex(random_bytes(8)) . '">'
            . '<div id="gd-danach-ki">' . self::danachKi($k, $s) . '</div>' . ($haus !== '' ? '<h3>Aus der Liste der Praxis</h3><div class="gd-punkte">' . $haus . '</div>' : '') . '<div id="gd-danach-eigene"></div>'
            . '<input name="neu" id="gd-danach-neu" maxlength="' . Aufgaben::TEXT_MAX . '" autocomplete="off" placeholder="Noch etwas dazuschreiben" aria-label="Noch etwas dazuschreiben">'
            . '<div class="gd-knoepfe"><button class="button secondary mit-icon" id="gd-danach-geben">' . self::ico('senden') . '<span>An den Empfang geben</span></button><span class="gd-klein">Von selbst geht nichts an den Empfang.</span></div></form></section>';
    }

    /** Seite „Aufgaben“ für den Empfang. $stand = offen | erledigt */
    public static function aufgaben(\PraxisherzModul $k, string $stand): string {
        $o = '<section class="card gd-aufgaben"><nav class="vg-reiter" aria-label="Stand">';
        foreach (['offen' => 'Offen', 'erledigt' => 'Erledigt'] as $w => $t) $o .= '<a class="vg-tab' . ($w === $stand ? ' on' : '') . '" href="' . doku_h(self::u('/aufgaben', $w === 'offen' ? [] : ['b' => $w])) . '"' . ($w === $stand ? ' aria-current="page"' : '') . '>' . $t . '<span class="n">' . Aufgaben::zahl($w) . '</span></a>';
        $o .= '</nav>';
        $alle = Aufgaben::alle($k, $stand);
        if (!$alle) $o .= \PraxisherzModul::leer('checkliste', $stand === 'offen' ? 'Nichts zu tun. Hier steht, was aus dem Sprechzimmer an den Empfang gegeben wird.' : (self::fristen()->wert('aufgaben') === null ? 'Noch nichts abgehakt.' : 'Nichts abgehakt. Erledigtes steht hier ' . self::fristen()->text('aufgaben') . ' lang.'));
        foreach ($alle as $l) {
            $p = $l[0]['patient'] + ['nummer' => '', 'nachname' => '', 'vorname' => '', 'geburtsdatum' => ''];
            $name = self::patientName(['probe' => 0, 'patient' => $p]);
            $info = array_filter([self::geb((string)$p['geburtsdatum']) !== '' ? 'geb. ' . self::geb((string)$p['geburtsdatum']) : '', $p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : '']);
            $o .= '<div class="gd-auftrag"><div class="gd-auftragkopf"><div><h2>' . doku_h($l[0]['patient'] ? $name : 'Ohne Patient (im Sprechzimmer geändert)') . '</h2><p class="gd-klein">' . doku_h(implode(' · ', [...$info, 'von ' . ($l[0]['von'] !== '' ? $l[0]['von'] : 'unbekannt'), \PraxisherzModul::wann((int)$l[0]['zeit'])])) . '</p></div>'
                . ($p['nummer'] !== '' ? '<span class="akte-zeile" data-pk-modul="doku" data-pk-csrf="' . doku_h(self::$csrf) . '" data-pk-nummer="' . doku_h((string)$p['nummer']) . '"><button type="button" class="ib pk-akte" title="Akte in T2med öffnen" aria-label="Akte von ' . doku_h($name) . ' öffnen">' . self::ico('oeffnen') . '</button></span>' : '') . '</div>';
            foreach ($l as $a) $o .= '<form method="post" class="gd-aufgabe" action="' . doku_h(self::u('/aufgaben')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . ($stand === 'offen' ? 'erledigt' : 'zurueck') . '"><input type="hidden" name="id" value="' . (int)$a['id'] . '"><span>' . doku_h($a['text'])
                . ($stand === 'erledigt' ? '<small>erledigt ' . doku_h(\PraxisherzModul::wann((int)$a['erledigt'])) . ($a['erledigt_von'] !== '' ? ' von ' . doku_h($a['erledigt_von']) : '') . '</small>' : '') . '</span><button class="button secondary small">' . ($stand === 'offen' ? 'Erledigt' : 'Zurückholen') . '</button></form>';
            $o .= '</div>';
        }
        return $o . '</section>';
    }

    // ---- Einstellungen ---------------------------------------------------------------------------------------------------------
    private static function einstForm(string $aktion, string $innen): string {
        return '<form method="post" action="' . doku_h(self::u('/einstellungen')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">' . $innen . '</form>';
    }

    private static function haken(string $name, string $text, bool $an, string $wert = '1'): string {
        return '<label class="gd-haken"><input type="checkbox" name="' . $name . '" value="' . doku_h($wert) . '"' . ($an ? ' checked' : '') . '> <span>' . doku_h($text) . '</span></label>';
    }

    public static function einstellungen(\PraxisherzModul $k): string {
        return '<div data-einst>' . self::einstKi($k) . self::einstAnweisung() . self::einstWoerter() . self::einstDanach() . self::einstAkte($k) . self::einstVonSelbst($k) . self::einstBestaetigung($k) . self::einstAufbewahrung() . '</div>';
    }

    private static function einstKi(\PraxisherzModul $k): string {
        $e = Ki::laden();
        $liste = $k->kiAnbieter();
        $ton = Ki::zustand($k, 'ton');
        $o = '<details class="fold" id="ki" data-symbol="ki" open><summary><h2>KI</h2><span class="tag ' . ($ton['an'] ? 'ok">an' : 'warn">nicht bereit') . '</span></summary><div class="fold-body">'
            . '<p>Die KI wandelt die Aufnahme in Text um und schreibt einen Entwurf. In die Akte kommt nur, was jemand selbst überträgt.</p>';
        if (!$liste) return $o . '<p class="gd-grund">Noch ist kein KI-Anbieter eingerichtet (Einrichtung → Verbindungen → KI).</p></div></details>';
        $form = $extern = '';
        foreach (Ki::AUFGABEN as $art => $titel) {
            $form .= '<h3>' . $titel . '</h3><label class="gd-haken"><input type="radio" name="' . $art . '_anbieter" value=""' . ($e[$art]['anbieter'] === '' ? ' checked' : '') . '> <span>Aus</span></label>';
            foreach ($liste as $a) $form .= '<label class="gd-haken"><input type="radio" name="' . $art . '_anbieter" value="' . doku_h($a['id']) . '"' . ($e[$art]['anbieter'] === $a['id'] ? ' checked' : '') . '> <span>' . doku_h($a['name']) . ' <span class="tag ' . ($a['extern'] ? 'warn">extern' : 'ok">im Praxisnetz') . '</span>'
                . ($a['bereit'] ? '' : ' <span class="tag warn">in der Basis noch nicht bestätigt</span>') . '</span></label>';
            $form .= '<label class="gd-feld"><span>Anderes Modell (freiwillig)</span><input name="' . $art . '_modell" value="' . doku_h($e[$art]['modell']) . '" maxlength="80" list="gd-' . $art . '-modelle" class="feld-mittel"></label>' . \PraxisherzModul::kiVorschlagsliste('gd-' . $art . '-modelle', $art)
                . '<p class="gd-klein">' . doku_h(\PraxisherzModul::kiLeerText($art === 'ton' ? 'ton' : 'lang')) . '</p>';
            if ($art === 'ton') $form .= self::haken('sprecher', 'Sprecher trennen, wenn die KI es kann', $e['sprecher']);
            if (array_filter($liste, static fn(array $a): bool => $a['extern'])) {
                $zu = $e[$art]['zugestimmt'];
                $extern .= self::haken($art . '_ja', $titel . ': Ich habe die Hinweise gelesen und bin berechtigt, für die Praxis zuzustimmen.', false)
                    . ($zu ? '<p class="gd-klein">Zugestimmt von ' . doku_h((string)($zu['name'] ?? '')) . ' am ' . doku_uhr((int)($zu['zeit'] ?? 0), 'd.m.Y') . ' für „' . doku_h((string)($zu['anbieter_name'] ?? '')) . '“.</p>' : '');
                foreach (\PraxisherzModul::kiErsatzHaken(Ki::ersatzExterne($k, $e[$art]['anbieter']), $e[$art]['ersatz_ja']) as $x) $extern .= self::haken($art . '_ersatz_ja[]', $titel . ': ' . $x['text'], $x['an'], $x['id']);
            }
        }
        if ($extern !== '') $form .= '<div class="gd-warnung"><strong>Externer Dienst</strong><p>' . doku_h(Ki::WARNUNG) . '</p>' . $extern . '</div>';
        return $o . self::einstForm('ki', $form . '<button class="button primary">Speichern</button>') . '</div></details>';
    }

    private static function einstAnweisung(): string {
        $f = Anweisung::freigabe();
        $eigen = Anweisung::eigene() !== '';
        return '<details class="fold" id="anweisung" data-symbol="bearbeiten"><summary><h2>Anweisung für den Entwurf</h2><span class="tag ' . ($f ? 'ok">freigegeben' : 'warn">nicht freigegeben') . '</span></summary><div class="fold-body">'
            . '<p>Danach schreibt die KI den Entwurf. Sie gilt erst, wenn eine Ärztin oder ein Arzt sie gelesen und freigegeben hat; nach jeder Änderung neu.</p>'
            . ($f ? '<p class="gd-klein">Freigegeben von ' . doku_h((string)$f['name']) . ' am ' . doku_uhr((int)$f['zeit']) . ' Uhr.</p>' : (Anweisung::verfallen() ? '<p class="gd-grund">Der Text hat sich seit der letzten Freigabe geändert.</p>' : ''))
            . self::einstForm('anweisung', '<input type="hidden" name="gesehen" value="' . Anweisung::pruefwert() . '"><label class="gd-feld"><span>Anweisung <span class="tag">' . ($eigen ? 'geändert' : 'Vorgabe') . '</span></span><textarea name="text" rows="22" maxlength="' . Anweisung::MAX . '" spellcheck="false">' . doku_h($eigen ? Anweisung::eigene() : Anweisung::VORGABE) . '</textarea></label>'
                . '<p class="gd-klein">Immer angehängt wird: „' . doku_h(Anweisung::FEST) . '“</p>' . ($eigen ? self::haken('vorgabe', 'Vorgabe wiederherstellen', false) : '')
                . self::haken('freigeben', 'Ich bin Ärztin oder Arzt, habe die Anweisung gelesen und gebe sie für die Praxis frei.', false) . '<button class="button primary">Speichern</button>')
            . ($f ? self::einstForm('anweisung-sperren', '<button class="button secondary" data-frage="Freigabe zurücknehmen?">Freigabe zurücknehmen</button>') : '') . '</div></details>';
    }

    private static function einstWoerter(): string {
        return '<details class="fold" id="woerter" data-symbol="liste"><summary><h2>Wörterliste</h2></summary><div class="fold-body">'
            . '<p>Namen, die die Spracherkennung oft falsch schreibt: Medikamente, Kliniken, Kollegen, Orte. Je Zeile ein Wort. Wissen Sie, was stattdessen im Text steht, schreiben Sie es nach einem Doppelpunkt dazu.</p>'
            . self::einstForm('woerter', '<input type="hidden" name="gesehen" value="' . Woerter::pruefwert() . '"><label class="gd-feld"><span>Wörter</span><textarea name="text" rows="12" spellcheck="false" placeholder="Apixaban: a pixaban, api xaban&#10;Klinikum Beispielstadt">' . doku_h(Woerter::text()) . '</textarea></label>'
                . '<ul class="gd-klein"><li>Was nach dem Doppelpunkt steht, ersetzt Doku in jeder neuen Aufnahme selbst, aber nur als ganzes Wort.</li><li>Alle Wörter gehen mit an die KI, die den Entwurf schreibt. Bitte keine Namen von Patienten eintragen.</li></ul><button class="button primary">Speichern</button>') . '</div></details>';
    }

    private static function einstDanach(): string {
        return '<details class="fold" id="danach" data-symbol="checkliste"><summary><h2>Danach zu tun</h2></summary><div class="fold-body"><p>Unter dem Entwurf lassen sich Aufgaben anhaken und an den Empfang geben. Dort stehen sie unter Doku → Aufgaben, bis jemand sie abhakt. Sehen kann sie, wer das Recht dazu hat (Einrichtung → Benutzer und Gruppen).</p>'
            . self::einstForm('danach', '<input type="hidden" name="gesehen" value="' . Aufgaben::pruefwert() . '"><label class="gd-feld"><span>Vorschläge der Praxis, je Zeile einer</span><textarea name="liste" rows="8">' . doku_h(Aufgaben::listeText()) . '</textarea></label>'
                . self::haken('ki', 'Die KI schlägt zusätzlich Aufgaben vor, die im Gespräch genannt wurden', Aufgaben::kiAn()) . '<p class="gd-klein">Dafür liest dieselbe KI, die den Entwurf schreibt, das Gespräch ein zweites Mal. Angehakt ist nie etwas; weiter geht nur, was Sie anhaken.</p>'
                . '<details class="gd-mehr"><summary>Auftrag an die KI ansehen</summary><p class="gd-klein">' . nl2br(doku_h(Aufgaben::ANWEISUNG)) . '</p></details><button class="button primary">Speichern</button>') . '</div></details>';
    }

    private static function einstAkte(\PraxisherzModul $k): string {
        return '<details class="fold" id="akte" data-symbol="herz"><summary><h2>In die Akte</h2></summary><div class="fold-body">' . $k->akteQuellen() . '<ul><li>Per GDT kommt ein Eintrag mit allen Feldern an, als Befund des Geräts „Praxisherz Gespräch dokumentieren“.</li>'
            . '<li>Über die T2med-API wird jedes Feld ein eigener Eintrag: Anamnese, Befund, Therapie und Prozedere.</li></ul><p class="gd-klein">Welcher Weg gilt, steht unter Einrichtung → T2med → Zugang je Modul.</p></div></details>';
    }

    private static function einstVonSelbst(\PraxisherzModul $k): string {
        $an = Bestaetigung::vonSelbst();
        $titel = 'Beim Aufruf aus T2med gleich aufnehmen';
        $innen = '<input type="hidden" name="an" value="' . ($an ? '0' : '1') . '">' . ($k->istAdmin() ? '<button class="schalter' . ($an ? ' an' : '') . '" role="switch" aria-checked="' . ($an ? 'true' : 'false') . '" aria-label="' . $titel . '"></button>' : '<span class="tag">' . ($an ? 'an' : 'aus') . '</span>')
            . '<div><strong>' . $titel . '</strong><p>' . (Bestaetigung::noetig('einverstanden') ? 'Nach „Gespräch dokumentieren“ in T2med beginnt die Aufnahme, sobald Sie den Haken zum Einverständnis setzen.'
                : 'Nach „Gespräch dokumentieren“ in T2med beginnt die Aufnahme <strong>sofort</strong>, weil der Haken zum Einverständnis ausgeschaltet ist. Holen Sie das Einverständnis deshalb ein, bevor Sie in T2med klicken. Heimliches Aufnehmen ist strafbar.') . '</p>'
            . '<p class="gd-klein">Gilt für die ganze Praxis und nur, solange zum Patienten an diesem Tag noch nichts aufgenommen oder geschrieben ist. Der Browser muss das Mikrofon an jedem PC einmal dauerhaft erlaubt bekommen.' . ($k->istAdmin() ? '' : ' Ändern kann es nur ein Admin.') . '</p></div>';
        return '<details class="fold" id="von-selbst" data-symbol="mikrofon"><summary><h2>Aufnahme starten</h2></summary><div class="fold-body"><div class="gd-schalter">' . ($k->istAdmin() ? self::einstForm('von-selbst', $innen) : $innen) . '</div></div></details>';
    }

    private static function einstBestaetigung(\PraxisherzModul $k): string {
        $o = '<details class="fold" id="bestaetigungen" data-symbol="haken"><summary><h2>Bestätigungen</h2></summary><div class="fold-body"><p>Diese Haken gelten für die ganze Praxis.' . ($k->istAdmin() ? '' : ' Ändern kann sie nur ein Admin.') . '</p>';
        foreach (Bestaetigung::ARTEN as $art => [$titel, $satz, $hinweis]) {
            $aus = Bestaetigung::aus($art);
            $knopf = $k->istAdmin() ? '<button class="schalter' . ($aus ? '' : ' an') . '" role="switch" aria-checked="' . ($aus ? 'false' : 'true') . '" aria-label="' . $titel . '"></button>' : '<span class="tag">' . ($aus ? 'aus' : 'an') . '</span>';
            $innen = '<input type="hidden" name="art" value="' . $art . '"><input type="hidden" name="an" value="' . ($aus ? '1' : '0') . '">' . $knopf . '<div><strong>' . $titel . '</strong><p>„' . doku_h($satz) . '“</p>'
                . ($aus ? '<p class="gd-klein">Ausgeschaltet von ' . doku_h($aus['name']) . ' am ' . doku_uhr($aus['zeit'], 'd.m.Y') . '.</p>' : '') . '<p class="gd-klein">' . doku_h($hinweis) . '</p></div>';
            $o .= '<div class="gd-schalter">' . ($k->istAdmin() ? self::einstForm('bestaetigung', $innen) : $innen) . '</div>';
        }
        return $o . '</div></details>';
    }

    private static function einstAufbewahrung(): string {
        $f = self::fristen();
        return '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary><div class="fold-body"><p>Die Fristen stellt ein Admin unter Einrichtung → Übersichten ein. Im Moment gilt:</p><ul>'
            . '<li>Ton: gelöscht, sobald der Text da ist, spätestens nach ' . Aufnahmen::TON_STUNDEN . ' Stunden. Er liegt im Arbeitsspeicher und während der Umwandlung kurz in der KI-Warteschlange auf der Platte, nie in der Datenbank oder einer Sicherung.</li>'
            . '<li>Übertragene Gespräche und Entwürfe: ' . $f->text('uebertragen') . '.</li><li>Nicht übertragene: ' . ($f->wert('offen') === null ? 'unbegrenzt' : $f->text('offen') . ' nach der letzten Änderung. ' . Sitzungen::TAGE_HINWEIS . ' Tage vorher kommt ein Hinweis auf der Startseite') . '.</li>'
            . '<li>Aufgaben am Empfang: erledigte ' . $f->text('aufgaben') . ', offene bleiben, bis jemand sie abhakt.</li>'
            . '</ul><p class="gd-klein">Was aufzubewahren ist, steht nach dem Übertragen in T2med. Datensicherungen des Servers enthalten Texte so lange, wie die Sicherungen aufbewahrt werden.</p></div></details>';
    }
}
