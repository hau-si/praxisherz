<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** HTML des Moduls. Texte kommen maskiert heraus; Farben und Größen stehen in public/assets/doku.css. */
final class Ansicht {
    public const SEITEN = ['/' => ['Gespräch', 'mikrofon', 'aufnehmen'], '/offen' => ['Offene Entwürfe', 'liste', 'aufnehmen'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'einstellungen']];
    /** @var array<string,bool> */
    public static array $r = [];
    public static string $csrf = '';

    public static function u(string $pfad, array $q = []): string { return doku_basis() . $pfad . ($q ? '?' . http_build_query($q) : ''); }
    public static function ico(string $name): string { return \PraxisherzModul::symbol($name); }
    public static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . doku_h(self::$csrf) . '">'; }

    public static function kopf(): string {
        $v = static fn(string $f): string => doku_h(doku_basis()) . '/assets/' . $f . '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . doku_h(self::$csrf) . '"><link rel="stylesheet" href="' . $v('doku.css') . '"><script src="' . $v('doku.js') . '" defer></script>';
    }

    public static function kopfzeile(string $route, int $offen): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Doku</p><h1>' . doku_h(self::SEITEN[$route][0]) . '</h1></div><nav class="start-tools" aria-label="Doku">';
        foreach (self::SEITEN as $pfad => [$text, $symbol, $recht]) {
            if (empty(self::$r[$recht])) continue;
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . doku_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . $text
                . ($pfad === '/offen' && $offen > 0 ? '<span class="zaehler leise">' . $offen . '</span>' : '') . '</a>';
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
        if ((int)$s['probe'] === 1) return 'Probeaufnahme';
        $p = $s['patient'];
        $n = trim(($p['nachname'] ?? '') . (($p['vorname'] ?? '') !== '' ? ', ' . $p['vorname'] : ''), ', ');
        return $n !== '' ? $n : 'Patient nicht lesbar';
    }

    // ---- Gespräch --------------------------------------------------------------------------------------------------------------
    public static function leer(\PraxisherzModul $k): string {
        $z = Ki::zustand($k, 'ton');
        $h = \PraxisherzGdt::haken($k);
        $text = $h['gdt'] || $h['fhir'] ? 'Patient in T2med öffnen und dort „Gespräch dokumentieren“ aufrufen.' : 'Für Doku ist noch kein Weg aus T2med eingeschaltet (Einrichtung → T2med → Zugang je Modul).';
        return '<section class="card">' . \PraxisherzModul::leer('mikrofon', $text) . ($z['an'] ? '' : '<p class="gd-grund">' . doku_h($z['grund']) . '</p>')
            . '<div class="gd-mitte">' . self::knopf('probe', [], self::ico('mikrofon') . 'Probeaufnahme ohne Patient', 'button secondary mit-icon') . '</div></section>';
    }

    private static function patientKarte(array $s): string {
        $weg = self::knopf('loeschen', ['s' => $s['id']], self::ico('loeschen'), 'ib rot', ' title="Gespräch und Entwurf löschen" aria-label="Gespräch und Entwurf löschen" data-loeschen="Gespräch löschen?"');
        $wann = 'Gespräch vom ' . doku_uhr((int)$s['erstellt'], 'd.m.Y, H:i') . ' Uhr';
        if ((int)$s['probe'] === 1) return '<section class="card gd-probe"><div><strong>Probeaufnahme</strong><p>Ohne Patient, zum Ausprobieren. ' . doku_h($wann) . '.</p></div>' . $weg . '</section>';
        $p = $s['patient'] + ['nummer' => '', 'nachname' => '', 'vorname' => '', 'geburtsdatum' => '', 'name' => ''];
        $info = array_filter([self::geb($p['geburtsdatum']) !== '' ? 'geb. ' . self::geb($p['geburtsdatum']) : '', $p['nummer'] !== '' ? 'Nr. ' . $p['nummer'] : 'ohne Patientennummer', doku_uhr((int)$s['erstellt'], 'Y-m-d') === doku_uhr(time(), 'Y-m-d') ? '' : $wann]);      // am selben Tag weglassen: die Leiste bleibt am Handy einzeilig
        return '<div class="pk-platz">' . \PraxisherzModul::patientKarte(['id' => 'patient-karte', 'name' => $p['name'], 'nachname' => $p['nachname'], 'vorname' => $p['vorname'], 'info' => implode(' · ', $info), 't2med' => true, 'quelle' => 't2med',
            'akte' => $p['nummer'] !== '', 'nummer' => $p['nummer'], 'modul' => 'doku', 'csrf' => self::$csrf, 'geburtsdatum' => $p['geburtsdatum']], $weg) . '</div>';
    }

    public static function gespraech(\PraxisherzModul $k, array $s): string {
        if ($s['stand'] === 'uebertragen') return self::patientKarte($s) . self::fertig($k, $s);
        return '<div id="gd" data-s="' . $s['id'] . '" data-g="' . (int)$s['g_nr'] . '" data-e="' . (int)$s['e_nr'] . '" data-wartet="' . (self::wartet($s) ? 1 : 0) . '">'
            . self::patientKarte($s) . self::aufnahmeKarte($k, $s) . '<div class="gd-gitter">' . self::gespraechKarte($s) . self::entwurfKarte($k, $s) . '</div></div>';
    }

    public static function wartet(array $s): bool { return $s['e_stand'] === 'wartet' || (bool)array_filter($s['aufnahmen'], static fn(array $a): bool => $a['stand'] === 'wartet'); }

    private static function aufnahmeKarte(\PraxisherzModul $k, array $s): string {
        $z = Ki::zustand($k, 'ton');
        $haupt = Entwurf::istLeer($s['entwurf']) ? 'primary' : 'secondary';      // ein grüner Hauptknopf: erst aufnehmen, mit Entwurf übertragen
        $o = '<section class="card gd-aufnahme" aria-labelledby="gd-auf-h"><h2 id="gd-auf-h">Aufnahme</h2>';
        if (!$z['an']) $o .= '<p class="gd-grund">' . doku_h($z['grund']) . ' Gespräch und Entwurf lassen sich trotzdem von Hand schreiben.</p>';
        else {
            $schon = Aufnahmen::einverstanden($s);
            $o .= '<div id="gd-vor">' . ($schon ? '<p class="gd-klein">' . self::ico('haken') . 'Einverständnis bestätigt um ' . doku_uhr((int)$s['einverstanden'], 'H:i') . ' Uhr.</p>'
                : '<label class="gd-haken"><input type="checkbox" id="gd-ja"> <span>' . doku_h(Aufnahmen::EINVERSTANDEN) . '</span></label>')
                . '<div class="gd-knoepfe"><button type="button" class="button ' . $haupt . ' mit-icon" id="gd-start">' . self::ico('mikrofon') . '<span>' . ($s['aufnahmen'] ? 'Aufnahme fortsetzen' : 'Aufnahme starten') . '</span></button>'
                . '<label class="gd-mikro" id="gd-mikro" hidden><span>Mikrofon</span><select id="gd-mikrowahl"></select></label></div></div>'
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
            $n = 'Aufnahme ' . (int)$a['nr'];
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
        $fest = Sitzungen::hoertNoch($s);
        return '<details class="card gd-gespraech" id="gd-gespraech" open><summary><h2>Gespräch</h2></summary><p class="gd-klein" id="gd-ohne"' . (self::ohneSprecher($s['gespraech']) ? '' : ' hidden') . '>Ohne Sprechertrennung: Die gewählte KI unterscheidet nicht, wer spricht.</p>'
            . '<textarea id="gd-text" maxlength="' . Sitzungen::GESPRAECH_MAX . '" aria-label="Text des Gesprächs" spellcheck="false" data-nicht-merken placeholder="Nach der Aufnahme steht hier das Gespräch. Sie können auch selbst etwas schreiben."' . ($fest ? ' readonly' : '') . '>' . doku_h($s['gespraech']) . '</textarea>'
            . '<p class="gd-klein">Von der Spracherkennung, kann Hörfehler enthalten. Die Nummern der Sprecher gelten nur innerhalb einer Aufnahme.</p></details>';
    }

    public static function ohneSprecher(string $t): bool { return Ki::laden()['sprecher'] && str_contains($t, '--- Aufnahme ') && !str_contains($t, '[Sprecher '); }

    private static function entwurfKarte(\PraxisherzModul $k, array $s): string {
        $zahlen = Entwurf::neueZahlen($s['entwurf'], $s['gespraech']);
        $o = '<section class="card gd-entwurf" aria-labelledby="gd-ent-h"><div class="gd-kopf"><h2 id="gd-ent-h">Entwurf für die Akte</h2><span class="gd-stand" id="gd-gesichert" role="status"></span></div>'
            . '<form method="post" id="gd-akte" action="' . doku_h(self::u('/')) . '" data-nicht-merken>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="uebertragen"><input type="hidden" name="s" value="' . $s['id'] . '"><input type="hidden" name="e_nr" id="gd-enr" value="' . (int)$s['e_nr'] . '">';
        foreach (Entwurf::FELDER as $f => $name) {
            $o .= '<div class="gd-feld"><label for="gd-' . $f . '">' . $name . '</label><textarea name="felder[' . $f . ']" id="gd-' . $f . '" data-feld="' . $f . '" rows="3" maxlength="' . Entwurf::SPEICHER_MAX . '">' . doku_h($s['entwurf'][$f]) . '</textarea>'
                . '<p class="gd-zahl" id="gd-z-' . $f . '"' . (isset($zahlen[$f]) ? '' : ' hidden') . '>' . doku_h(self::zahlenText($zahlen[$f] ?? [])) . '</p></div>';
        }
        $marke = new \PraxisherzMarke((string)$s['marke']);
        $unklar = $marke->unklar(time());
        if ($s['fehler'] !== '' && !$unklar) $o .= '<p class="error" role="alert">' . doku_h($s['fehler']) . '</p>';
        if (!empty(self::$r['uebertragen'])) {
            $grund = $unklar ? '' : Akte::hindernis($k, $s);
            $o .= '<div class="gd-abschluss" id="gd-abschluss"' . ($unklar ? ' hidden' : '') . '><label class="gd-haken"><input type="checkbox" name="geprueft" id="gd-geprueft" value="1"> <span>Ich habe den Entwurf mit dem Gespräch verglichen.</span></label>'
                . '<p class="gd-grund" id="gd-grund"' . ($grund === '' ? ' hidden' : '') . '>' . doku_h($grund) . '</p>'
                . '<button class="button ' . (Entwurf::istLeer($s['entwurf']) ? 'secondary' : 'primary') . ' mit-icon" id="gd-senden">' . self::ico('senden') . 'In die Akte übertragen</button></div>';
        } else $o .= '<p class="gd-klein">Übertragen darf, wer das Recht dazu hat. Der Entwurf bleibt unter „Offene Entwürfe“.</p>';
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
        if ($s['e_stand'] === 'wartet' || Sitzungen::hoertNoch($s) || trim($s['gespraech']) === '') return '';
        $o = $s['e_stand'] === 'fehler' ? '<p class="gd-problem">Die KI hat keinen Entwurf geliefert: ' . doku_h($s['e_fehler']) . '</p>' : '';
        $z = Ki::zustand($k, 'text');
        if (!$z['an']) return $o . '<p class="gd-grund">' . doku_h($z['grund']) . '</p>';
        $leer = Entwurf::istLeer($s['entwurf']);
        if (!$leer && $s['e_quelle'] !== '' && $s['e_quelle'] !== Sitzungen::quelle($s['gespraech'])) $o .= '<p class="gd-klein">Das Gespräch hat sich geändert, seit dieser Entwurf geschrieben wurde.</p>';
        return $o . self::knopf('entwurf', ['s' => $s['id'], 'e_nr' => (int)$s['e_nr']], self::ico('ki') . ($leer ? 'Entwurf schreiben lassen' : 'Neu zusammenfassen'), 'button secondary mit-icon', $leer ? '' : ' data-frage="' . ((int)$s['hand'] === 1 ? 'Ihre Änderungen ersetzen?' : 'Entwurf ersetzen?') . '"');
    }

    private static function fertig(\PraxisherzModul $k, array $s): string {
        [$text, $art] = Akte::gdtStand($k, $s);
        $o = '<section class="card gd-fertig" data-s="' . $s['id'] . '" data-gdt="' . ($s['gdt'] !== '' && $s['gdt_stand'] === '' ? 1 : 0) . '"><h2>Übertragen</h2><p>' . doku_h(doku_uhr((int)$s['uebertragen'])) . ' Uhr' . ($s['uebertragen_von'] !== '' ? ' von ' . doku_h($s['uebertragen_von']) : '') . '. ' . doku_h($s['akte_weg']) . '</p>'
            . '<p id="gd-gdt" class="gd-gdt ' . $art . '"' . ($text === '' ? ' hidden' : '') . ' role="status">' . doku_h($text) . '</p>';
        if ($s['gdt_stand'] === 'fehler' && !empty(self::$r['uebertragen'])) $o .= self::knopf('wiederoeffnen', ['s' => $s['id']], 'Noch einmal übertragen', 'button primary');
        foreach (Entwurf::FELDER as $f => $name) if ($s['entwurf'][$f] !== '') $o .= '<h3>' . $name . '</h3><p class="gd-lesen">' . nl2br(doku_h($s['entwurf'][$f])) . '</p>';
        return $o . '<p class="gd-klein">Gespräch und Entwurf werden hier am ' . doku_uhr(Sitzungen::loeschtAm($s), 'd.m.Y') . ' gelöscht.</p></section>';
    }

    // ---- Offene Entwürfe -------------------------------------------------------------------------------------------------------
    public static function offene(\PraxisherzModul $k): string {
        $zeile = static function (array $s) use ($k): string {
            $m = new \PraxisherzMarke((string)$s['marke']);
            $bald = Sitzungen::loeschtAm($s) - time() < Sitzungen::TAGE_HINWEIS * 86400;
            [$tag, $art] = match (true) {
                $s['stand'] === 'uebertragen' && ($s['gdt_stand'] === 'fehler') => ['nicht geschrieben', 'err'],
                $s['stand'] === 'uebertragen' => ['übertragen', 'ok'],
                (bool)$m->unklar(time()) => ['bitte nachsehen', 'err'],
                $s['fehler'] !== '' => ['nicht übertragen', 'err'],
                $s['e_stand'] === 'wartet' => ['wird geschrieben', ''],
                (bool)$s['hat_entwurf'] => ['zu prüfen', 'warn'],
                (bool)$s['hat_gespraech'] => ['ohne Entwurf', ''],
                default => ['leer', ''],
            };
            return '<li><a href="' . doku_h(Ansicht::u('/', ['s' => $s['id']])) . '"><span class="gd-name">' . doku_h(self::patientName($s)) . '</span><span class="gd-klein">' . doku_h(\PraxisherzModul::wann((int)$s['erstellt']) . ($s['erstellt_von'] !== '' ? ' · ' . $s['erstellt_von'] : ''))
                . ($bald && $s['stand'] === 'offen' ? ' · <strong>wird am ' . doku_uhr(Sitzungen::loeschtAm($s), 'd.m.') . ' gelöscht</strong>' : '') . '</span><span class="tag' . ($art !== '' ? ' ' . $art : '') . '">' . $tag . '</span></a></li>';
        };
        $offen = Sitzungen::liste($k);
        $fertig = Sitzungen::liste($k, 'uebertragen');
        return '<section class="card"><h2>Offen</h2>' . ($offen ? '<ul class="gd-liste" id="gd-liste">' . implode('', array_map($zeile, $offen)) . '</ul>' : \PraxisherzModul::leer('liste', 'Kein Entwurf offen.')) . '</section>'
            . ($fertig ? '<section class="card"><h2>Übertragen</h2><ul class="gd-liste">' . implode('', array_map($zeile, $fertig)) . '</ul></section>' : '');
    }

    // ---- Einstellungen ---------------------------------------------------------------------------------------------------------
    private static function einstForm(string $aktion, string $innen): string {
        return '<form method="post" action="' . doku_h(self::u('/einstellungen')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">' . $innen . '</form>';
    }

    private static function haken(string $name, string $text, bool $an, string $wert = '1'): string {
        return '<label class="gd-haken"><input type="checkbox" name="' . $name . '" value="' . doku_h($wert) . '"' . ($an ? ' checked' : '') . '> <span>' . doku_h($text) . '</span></label>';
    }

    public static function einstellungen(\PraxisherzModul $k): string {
        return '<div data-einst>' . self::einstKi($k) . self::einstAnweisung() . self::einstAkte($k) . self::einstAufbewahrung() . '</div>';
    }

    private static function einstKi(\PraxisherzModul $k): string {
        $e = Ki::laden();
        $liste = $k->kiAnbieter();
        $ton = Ki::zustand($k, 'ton');
        $o = '<details class="fold" id="ki" data-symbol="ki" open><summary><h2>KI</h2><span class="tag ' . ($ton['an'] ? 'ok">an' : 'warn">nicht bereit') . '</span></summary><div class="fold-body">'
            . '<p>Die KI wandelt die Aufnahme in Text um und schreibt einen Entwurf. In die Akte kommt nur, was jemand geprüft und übertragen hat.</p>';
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

    private static function einstAkte(\PraxisherzModul $k): string {
        $e = Akte::einstellung();
        $form = '<h3>Einträge über die T2med-API</h3>';
        foreach (Akte::ARTEN as $w => $t) $form .= '<label class="gd-haken"><input type="radio" name="art" value="' . $w . '"' . ($e['art'] === $w ? ' checked' : '') . '> <span>' . $t . '</span></label>';
        $form .= '<div class="gd-kuerzel">';
        foreach (Entwurf::FELDER as $f => $name) $form .= '<label class="gd-feld"><span>Kürzel ' . $name . '</span><input name="kuerzel[' . $f . ']" value="' . doku_h($e['kuerzel'][$f]) . '" maxlength="12" required class="feld-kurz"></label>';
        return '<details class="fold" id="akte" data-symbol="herz"><summary><h2>In die Akte</h2></summary><div class="fold-body">' . $k->akteQuellen() . '<p>Per GDT kommt immer ein Eintrag mit allen Feldern an, als Befund des Geräts „Praxisherz Gespräch dokumentieren“. Welcher Weg gilt, steht unter Einrichtung → T2med → Zugang je Modul.</p>'
            . self::einstForm('akte', $form . '</div><p class="gd-klein">Das Kürzel muss es in T2med geben. Bei einem gemeinsamen Eintrag gilt das erste.</p><button class="button primary">Speichern</button>') . '</div></details>';
    }

    private static function einstAufbewahrung(): string {
        return '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary><div class="fold-body"><p>Diese Fristen sind fest:</p><ul>'
            . '<li>Ton: gelöscht, sobald der Text da ist, spätestens nach ' . Aufnahmen::TON_STUNDEN . ' Stunden. Er liegt im Arbeitsspeicher und während der Umwandlung kurz in der KI-Warteschlange auf der Platte, nie in der Datenbank oder einer Sicherung.</li>'
            . '<li>Übertragene Gespräche und Entwürfe: ' . Sitzungen::TAGE_UEBERTRAGEN . ' Tage.</li><li>Nicht übertragene: ' . Sitzungen::TAGE_OFFEN . ' Tage nach der letzten Änderung. ' . Sitzungen::TAGE_HINWEIS . ' Tage vorher kommt ein Hinweis auf der Startseite.</li>'
            . '</ul><p class="gd-klein">Was aufzubewahren ist, steht nach dem Übertragen in T2med. Datensicherungen des Servers enthalten Texte so lange, wie die Sicherungen aufbewahrt werden.</p></div></details>';
    }
}
