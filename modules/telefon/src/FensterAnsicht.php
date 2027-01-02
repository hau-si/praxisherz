<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Telefonfenster (/telefon/fenster): eigenes kleines Fenster für Rechner, die selbst das Telefon sind (PcTelefon), und für Plätze mit Tischtelefon
 * (Tischtelefon: gleiche Ansicht ohne Ton; gesprochen wird am Telefon). Bewusst ohne Seitenleiste, damit das Gespräch weiterläuft, während in Praxisherz geblättert wird. Die Seite enthält weder Zugangsdaten noch Namen; beides holt assets/fenster.js.
 */
final class FensterAnsicht extends Ansicht {
    /** Höchstens so viele Patienten stehen gleich da, die übrigen hinter „Alle anzeigen“. */
    public const DIREKT = 3;
    /** So viele Einträge einer Nummer liefert das Verzeichnis höchstens (core/php/Verzeichnis.php alleNachNummer); bei mehr geht es über die Suche weiter. */
    public const MAX = 50;

    private static function knopf(string $was, string $symbol, string $text, string $klasse = '', string $mehr = ''): string {
        return '<button type="button" class="ff-rund' . ($klasse !== '' ? ' ' . $klasse : '') . '" data-ff="' . $was . '"' . $mehr . '><span class="ff-kreis">' . self::sym($symbol) . '</span><span class="ff-wort">' . tf_h($text) . '</span></button>';
    }

    private static function seite(string $inhalt, string $kopf = '', string $daten = ''): string {
        $core = dirname((string)(new \ReflectionClass('PraxisherzModul'))->getFileName(), 3) . '/public/assets/';
        $v = static fn(string $datei): string => substr((string)@md5_file($datei), 0, 8);
        $eigen = dirname(__DIR__) . '/public/assets/';
        $b = tf_h(tf_basis());
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Telefon</title>'
            . '<link rel="stylesheet" href="/assets/core.css?v=' . $v($core . 'core.css') . '"><link rel="stylesheet" href="' . $b . '/assets/style.css?v=' . $v($eigen . 'style.css') . '">'
            . '<link rel="stylesheet" href="' . $b . '/assets/fenster.css?v=' . $v($eigen . 'fenster.css') . '">' . $kopf . '</head><body class="ff"' . $daten . '>' . $inhalt . '</body></html>';
    }

    /** Hinweis statt Telefon: dieser Rechner ist keins. $grund: unerkannt | angelegt (wird gerade) | fehlt. */
    public static function ohne(string $grund, string $text): string {
        $k = tf_modul();
        $fenster = tf_basis() . '/fenster';
        return self::seite('<main class="ff-leer"><section class="card"><h1>Telefon</h1><p>' . tf_h($text) . '</p>' . match ($grund) {
            // Der Agent dieses PCs öffnet das Fenster neu und meldet den Browser dabei als diesen Arbeitsplatz an
            'unerkannt' => '<p><a class="button primary" href="' . tf_h('praxisherz://?weiter=' . rawurlencode($fenster)) . '">Diesen PC erkennen</a></p><p><small>' . $k->ziel('paket', '', 'Kein Praxisherz-Symbol neben der Uhr? Diesen PC einrichten') . '</small></p>',
            'angelegt' => '<p><a class="button primary" href="' . tf_h($fenster) . '">Noch einmal prüfen</a></p>',
            default => '<p>' . $k->ziel('pc-telefon') . '</p>',
        } . '</section></main>');
    }

    /**
     * @param array $n Nebenstelle dieses Rechners bzw. Tischtelefon des Platzes ($tisch) @param array $telefone alle Telefone (zum Weiterverbinden)
     * @param array{anrufe:bool,patienten:bool,vorgaenge:bool,schlange:bool,einrichten?:bool} $darf
     */
    public static function fenster(array $n, array $telefone, array $praxis, array $darf, bool $klingeltMit, bool $tisch = false): string {
        $h = 'tf_h';
        $core = dirname((string)(new \ReflectionClass('PraxisherzModul'))->getFileName(), 3) . '/public/assets/core.js';
        $eigen = dirname(__DIR__) . '/public/assets/';
        $js = static fn(string $src, string $datei): string => '<script src="' . $src . '?v=' . substr((string)@md5_file($datei), 0, 8) . '" defer></script>';
        $b = $h(tf_basis());
        $kopf = $js('/assets/core.js', $core) . ($tisch ? '' : $js($b . '/assets/jssip.js', $eigen . 'jssip.js')) . $js($b . '/assets/fenster.js', $eigen . 'fenster.js');
        $adresse = implode(', ', array_filter([$praxis['street'] ?? '', $praxis['city'] ?? '']));

        $o = '<header class="ff-kopf"><span class="ff-titel">' . self::sym($tisch ? 'telefon' : 'headset') . '<strong>' . $h((string)$n['name']) . '</strong> <span class="muted">' . $h((string)$n['nummer']) . '</span></span>'
            . '<span class="ff-stand" data-ff-stand role="status"><span class="pkt"></span><span data-ff-stand-text>verbindet …</span></span>'
            . ($darf['schlange'] && $klingeltMit ? '<label class="ff-schlange" title="Aus: Es klingelt hier nicht mehr bei Anrufen von außen."><input type="checkbox" data-ff-schlange checked> Warteschlange</label>' : '')
            . ($tisch ? '' : '<button type="button" class="ib" data-ff="ton" title="Mikrofon, Lautsprecher und Klingeln" aria-label="Mikrofon, Lautsprecher und Klingeln" aria-expanded="false" aria-controls="ff-ton">' . self::sym('einstellungen') . '</button>') . '</header>';
        $o .= '<div class="ff-hinweise" data-ff-hinweise aria-live="polite"></div>';

        // Links: Telefon (Leerlauf mit Wählfeld und letzten Anrufern bzw. laufendes Gespräch)
        $o .= '<main class="ff-raster"><div class="ff-links">';
        $o .= '<section class="card ff-anruf" data-ff-anruf hidden><p class="ff-lage" data-ff-lage></p><h1 data-ff-name></h1><p class="ff-nummer" data-ff-nummer></p>'
            . '<div class="ff-knoepfe" data-ff-knoepfe="klingelt" hidden>' . self::knopf('annehmen', 'telefon', 'Annehmen', 'gruen') . self::knopf('ablehnen', 'auflegen', 'Ablehnen', 'rot') . '</div>'
            . ($tisch ? '<p class="ff-abheben muted" data-ff-abheben hidden>Bitte am Telefon abheben.</p>' : '')
            . '<div class="ff-knoepfe" data-ff-knoepfe="waehlt" hidden>' . self::knopf('auflegen', 'auflegen', 'Auflegen', 'rot') . '</div>'
            . '<div class="ff-knoepfe" data-ff-knoepfe="gespraech" hidden>' . ($tisch ? '' : self::knopf('stumm', 'mikrofon', 'Stumm', '', ' aria-pressed="false"') . self::knopf('halten', 'pause', 'Halten', '', ' aria-pressed="false"')
            . self::knopf('weiter', 'weiterverbinden', 'Verbinden', '', ' aria-expanded="false" aria-controls="ff-weiter"') . self::knopf('tasten', 'tasten', 'Tasten', '', ' aria-expanded="false" aria-controls="ff-tasten"'))
            . self::knopf('auflegen', 'auflegen', 'Auflegen', 'rot') . '</div>';
        if (!$tisch) {       // Halten, Weiterverbinden und Tasten gibt es am Tischtelefon selbst
            $o .= '<div class="ff-tasten" id="ff-tasten" data-ff-tasten hidden>';
            foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '*', '0', '#'] as $t) $o .= '<button type="button" class="secondary" data-ff-taste="' . $t . '">' . $t . '</button>';
            $o .= '</div>';
            // Weiterverbinden: Telefon antippen oder Nummer eingeben, dann ankündigen oder direkt
            $o .= '<div class="ff-weiter" id="ff-weiter" data-ff-weiter hidden><h2>Weiterverbinden an</h2><div class="ff-ziele">';
            foreach ($telefone as $t) if ((string)$t['nummer'] !== (string)$n['nummer'] && ($t['pc'] ?? '') !== PcTelefon::RESERVE) {
                $o .= '<label class="tf-wvchip"><input type="radio" name="ff-ziel" value="' . $h((string)$t['nummer']) . '" data-ff-ziel><span>' . $h((string)$t['name']) . ' <small>' . $h((string)$t['nummer']) . '</small><small data-ff-zustand></small></span></label>';
            }
            $o .= '</div><label class="ff-feld"><span>oder Nummer</span><input type="tel" data-ff-ziel-nummer maxlength="30" autocomplete="off" inputmode="tel"></label>'
                . '<div class="ff-zeile"><button type="button" class="primary" data-ff="ankuendigen">Erst ankündigen</button><button type="button" class="secondary" data-ff="direkt">Direkt verbinden</button></div></div>'
                . '<div class="ff-rueckfrage" data-ff-rueckfrage hidden><p><strong data-ff-rf-name></strong> <span class="muted" data-ff-rf-lage></span></p>'
                . '<div class="ff-zeile"><button type="button" class="primary" data-ff="verbinden" disabled>Jetzt verbinden</button><button type="button" class="secondary" data-ff="zurueck">Zurück zum Anrufer</button></div></div>';
        }
        $o .= '</section>';
        // zweiter Anruf während eines Gesprächs
        $o .= '<section class="card ff-zweiter" data-ff-zweiter hidden><p><strong>Noch ein Anruf</strong><br><span data-ff-zw-name></span></p><div class="ff-zeile">' . ($tisch ? '' : '<button type="button" class="primary" data-ff="zw-annehmen">Annehmen, Gespräch halten</button>')
            . '<button type="button" class="secondary" data-ff="zw-ablehnen">Ablehnen</button></div></section>';
        if (!$tisch) $o .= '<section class="card ff-gehalten" data-ff-gehalten hidden><p><strong>Wartet</strong> <span data-ff-gh-name></span></p><button type="button" class="secondary" data-ff="wechseln">Zurück zu diesem Gespräch</button></section>';
        $o .= '<section class="card ff-ruhe" data-ff-ruhe><form class="ff-waehlen" data-ff-waehlen><label><span class="nur-vorlesen">Telefonnummer</span><input type="tel" name="nummer" placeholder="Nummer wählen" maxlength="30" autocomplete="off" inputmode="tel" required></label>'
            . '<button type="submit" class="primary mit-icon">' . self::sym('telefon') . 'Anrufen</button></form>'
            . ($darf['anrufe'] ? '<div class="ff-letzte"><h2>Letzte Anrufer</h2><div data-ff-letzte><p class="muted">Wird geladen …</p></div></div>' : '') . '</section></div>';

        // Rechts: Patient, Anliegen und Notiz
        $o .= '<div class="ff-rechts" data-ff-rechts hidden>';
        if ($darf['patienten']) $o .= '<div data-ff-karte></div>';
        if ($darf['vorgaenge']) {
            $arten = '';
            foreach (Vorgaenge::HAND as $w => [$typ, $titel]) $arten .= '<label class="tf-wvchip"><input type="radio" name="ff-art" value="' . $w . '"' . ($w === 'sonstiges' ? ' checked' : '') . '><span>' . $h($titel) . '</span></label>';
            $o .= '<section class="card ff-notiz"><label><span>Notiz zum Gespräch</span><textarea data-ff-notiz rows="4" maxlength="2000"></textarea></label><div class="tf-wvchips" role="radiogroup" aria-label="Art des Anliegens">' . $arten . '</div>'
                . '<button type="button" class="primary ff-breit" data-ff="speichern">Als Anliegen speichern</button><p class="ff-meldung" data-ff-meldung role="status" hidden></p></section>';
        }
        $o .= '</div></main>';
        if ($tisch) {
            if (!empty($darf['einrichten'])) $o .= '<footer class="ff-fuss" data-ff-einrichten hidden><p class="muted">„Annehmen“ gibt es hier noch nicht. <a target="_blank" rel="noopener" href="' . $b . '/einstellungen?b=telefone&amp;tel=' . $h((string)$n['nummer']) . '#annehmen">Einschalten</a></p></footer>';
            return self::seite($o, $kopf, ' data-basis="' . $b . '" data-tisch="' . (Tischtelefon::annehmbar($n) ? '1' : '0') . '"');
        }

        // Mikrofon, Lautsprecher, Klingeln
        $wahl = static fn(string $was, string $titel): string => '<label class="ff-feld"><span>' . $titel . '</span><select data-ff-geraet="' . $was . '"><option value="">Wie im System eingestellt</option></select></label>';
        $o .= '<section class="card ff-ton" id="ff-ton" data-ff-ton hidden><div class="kartenkopf"><h2>Mikrofon und Headset</h2><button type="button" class="ib" data-ff="ton" title="Schließen" aria-label="Schließen">' . self::sym('schliessen') . '</button></div>'
            . '<p class="muted">Gilt nur für diesen Rechner. Einmal prüfen, dann ist er bereit.</p><div class="ff-ton-raster"><div>' . $wahl('mik', 'Mikrofon') . '<label class="ff-feld"><span>Pegel (bitte sprechen)</span><meter data-ff-pegel min="0" max="100" value="0"></meter></label></div>'
            . '<div>' . $wahl('hoer', 'Gespräch hören über') . $wahl('kling', 'Klingeln über') . '<p class="muted" data-ff-ohne-ausgang hidden>Dieser Browser kann Lautsprecher und Klingeln nicht auswählen; beides läuft über den Ausgang des Systems. Mit Chrome oder Edge geht die Auswahl.</p></div></div>'
            . '<div class="ff-zeile"><button type="button" class="primary" data-ff="probe">Probeanruf</button><button type="button" class="secondary" data-ff="klingeltest">Klingeln testen</button></div>'
            . '<p class="muted">Beim Probeanruf hören Sie sich selbst.</p></section>';
        $o .= '<footer class="ff-fuss"><p><strong>Notruf 112:</strong> Der Anruf kommt von der Praxis' . ($adresse !== '' ? ' (' . $h($adresse) . ')' : '') . '. Sind Sie woanders, bitte mit dem Handy anrufen oder die Adresse gleich nennen.</p>'
            . '<p class="muted">Von zu Hause: zuerst das VPN der Praxis einschalten.</p></footer>';
        // Ton des Gesprächs und Klingeln getrennt, damit jedes seinen eigenen Ausgang hat
        $o .= '<audio data-ff-audio autoplay></audio><audio data-ff-klingel></audio>';
        $o .= '<template data-ff-sym="mikrofon">' . self::sym('mikrofon') . '</template><template data-ff-sym="mikrofon-aus">' . self::sym('mikrofon-aus') . '</template>';
        return self::seite($o, $kopf, ' data-basis="' . $b . '"');
    }

    /** Letzte Anrufer als Ausschnitt; ein Klick ruft an. */
    public static function letzte(\PraxisherzModul $k): string {
        $h = 'tf_h';
        $o = '';
        $wer = [];
        foreach (array_slice(Anrufer::liste($k), 0, 20) as $e) {
            $w = $wer[$e['nummer']] ??= Anrufer::wer($e['nummer']);
            $name = $w['name'] !== '' ? $w['name'] : ($e['nummer'] === '' ? 'Nummer unterdrückt' : $e['nummer']);
            [$text, $ton] = Anrufer::ERGEBNIS[$e['art']];
            $o .= '<li><span class="ff-l-zeit">' . $h(Anrufer::wann($e['zeit'])) . '</span><span class="ff-l-name"><strong>' . $h($name) . '</strong>' . ($w['fuer'] !== '' ? '<small>' . $h($w['fuer']) . '</small>' : '') . '<small class="ff-l-' . $ton . '">' . $h($text) . '</small></span>'
                . ($e['nummer'] !== '' ? '<button type="button" class="ib" data-ff-ruf="' . $h($e['nummer']) . '" title="' . $h($name) . ' anrufen" aria-label="' . $h($name) . ' anrufen">' . self::sym('telefon') . '</button>' : '') . '</li>';
        }
        return $o === '' ? '<p class="leerstand muted">Heute noch keine Anrufe.</p>' : '<ul class="ff-liste">' . $o . '</ul>';
    }

    private static function zeile(array $p, bool $versteckt = false, string $dazu = ''): string {
        $geb = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$p['geburt']) ? 'geb. ' . date('d.m.Y', (int)strtotime((string)$p['geburt'])) : '';
        return '<li' . ($versteckt ? ' hidden' : '') . '><button type="button" class="ff-patient" data-ff-rid="' . (int)$p['rid'] . '"><strong>' . tf_h(Verzeichnis::name($p)) . '</strong><span class="muted">' . tf_h(implode(' · ', array_filter([$geb, $dazu]))) . '</span></button></li>';
    }

    /**
     * Wer ruft an? Patientenkarte bei genau einem Patienten oder nach der Wahl ($rid bzw. $patient = Patientennummer aus der Suche), sonst die ersten drei zur
     * Auswahl und die übrigen hinter „Alle anzeigen“ mit Suchfeld (fenster.js filtert); dazu die offenen Anliegen. Nach T2med und in die Akte geht nichts von selbst.
     * Ruft eine Auskunftsperson an, stehen die Patienten zur Auswahl, für die sie anrufen darf – auch ein einzelner wird nie von selbst gewählt.
     */
    public static function amTelefon(\PraxisherzModul $k, string $nummer, int $rid, string $patient): array {
        $h = 'tf_h';
        $alle = $nummer === '' ? [] : Verzeichnis::alleNachNummer($nummer, self::MAX);
        $mehr = count($alle) >= self::MAX;
        $leute = array_values(array_filter($alle, static fn(array $p): bool => $p['art'] === 'patient'));
        $ausk = array_column(Verzeichnis::auskunft($nummer, 50, true), null, 'rid');
        $nurAusk = $ausk && !$alle;
        $p = null;
        if ($patient !== '') $p = Verzeichnis::nachPatientennummer($patient) ?? throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht (mehr).');
        elseif ($rid > 0) { foreach ([...array_column($ausk, 'patient'), ...$leute] as $x) if ((int)$x['rid'] === $rid) $p = $x; if ($p === null) throw new \InvalidArgumentException('Zu diesem Anrufer hat sich etwas geändert. Bitte noch einmal wählen.'); }
        elseif (count($alle) === 1 && $leute) $p = $leute[0];
        if ($p !== null && ($rid > 0 || $patient !== '')) Anrufer::wahlMerken($nummer, (int)$p['rid']);
        elseif ($p === null) $leute = Anrufer::sortiert($k, $nummer, $leute);
        $suche = '<div class="ff-suche" data-ff-suche' . ($p !== null ? ' hidden' : '') . '><label class="ff-feld"><span>' . ($p === null && $leute ? 'Jemand anderes? Im Verzeichnis suchen' : 'Patient suchen') . '</span><input type="search" data-ff-suchfeld maxlength="100" placeholder="Name, Geburtsdatum oder Nummer"></label></div>';
        $o = '';
        if ($p !== null) {
            $nr = ltrim((string)$p['nummer'], '0');
            $geb = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$p['geburt']) ? 'geb. ' . date('d.m.Y', (int)strtotime((string)$p['geburt'])) : '';
            $o .= \PraxisherzModul::patientKarte(['nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 'quelle' => 'telefonbuch', 'nummer' => $nr, 'modul' => 'telefon', 'csrf' => $k->csrf(), 'ohne' => ['anrufen'],
                'info' => implode(' · ', array_filter([$geb, $nr !== '' ? 'Nr. ' . $nr : '']))], '<button type="button" class="secondary pk-knopf" data-ff="anderer" title="Anderer Patient" aria-label="Anderer Patient">' . self::sym('suche') . '<span>Anderer Patient</span></button>');
        } elseif ($nurAusk) {
            $name = Verzeichnis::auskunftName($ausk);
            $o .= '<section class="card ff-wahl"><h2>' . $h($name !== '' ? $name . ' ruft an für' : 'Ruft an für') . '</h2><ul class="ff-patienten">'
                . implode('', array_map(static fn(array $a): string => self::zeile($a['patient'], false, ($name === '' ? Verzeichnis::auskunftPerson($a) : $a['wer']) . ($a['umfang'] === 'termine' ? ', Auskunft nur zu Terminen und Rezepten' : '')), array_slice(array_values($ausk), 0, 10)))
                . '</ul>' . (count($ausk) > 10 ? '<p class="muted">Dazu ' . (count($ausk) - 10) . ' weitere Patienten. Bitte im Verzeichnis suchen.</p>' : '') . $suche . '</section>';
            $suche = '';
        } elseif ($leute) {
            $viele = count($leute) > self::DIREKT;
            $o .= '<section class="card ff-wahl"><h2>Wer ruft an?</h2>'
                . ($viele ? '<label class="ff-feld" data-ff-filterfeld hidden><span>Name oder Geburtsdatum</span><input type="search" data-ff-filter maxlength="60" autocomplete="off" aria-controls="ff-namen"></label>' : '')
                . '<ul class="ff-patienten" id="ff-namen">' . implode('', array_map(static fn(array $x, int $i): string => self::zeile($x, $i >= self::DIREKT), $leute, array_keys($leute))) . '</ul>'
                . ($viele ? '<p class="muted" data-ff-niemand role="status" hidden>' . ($mehr ? 'Nicht unter den ersten ' . count($leute) . '. <button type="button" class="small secondary" data-ff="verzeichnis">Im ganzen Verzeichnis suchen</button>' : 'Niemand mit diesem Namen oder Geburtsdatum.') . '</p>'
                    . '<button type="button" class="secondary ff-breit" data-ff="alle">' . ($mehr ? 'Die ersten ' . count($leute) . ' anzeigen' : 'Alle anzeigen (' . count($leute) . ')') . '</button>' : '');
            $o .= $suche . '</section>';
            $suche = '';
        } else {
            $fest = $alle[0] ?? null;
            $o .= '<section class="card ff-wahl"><h2>' . ($fest !== null ? $h(Verzeichnis::name($fest)) : ($nummer === '' ? 'Nummer unterdrückt' : 'Nummer nicht im Verzeichnis')) . '</h2>' . $suche . '</section>';
            $suche = '';
        }
        // Gewählt ist der Patient einer Auskunftsperson: Wer ruft an, und worüber darf gesprochen werden? Sonst nur der Hinweis, für wen sie außerdem anrufen darf
        if ($p !== null && isset($ausk[(int)$p['rid']])) $o .= '<p class="ff-auskunft">' . $h(Verzeichnis::auskunftSatz($ausk[(int)$p['rid']])) . '</p>';
        elseif ($alle && $ausk) {
            $o .= '<section class="card ff-wahl"><h2>Darf auch Auskunft bekommen zu</h2><ul class="ff-patienten">'
                . implode('', array_map(static fn(array $a): string => self::zeile($a['patient'], false, Verzeichnis::auskunftPerson($a) . ($a['umfang'] === 'termine' ? ', nur Termine und Rezepte' : '')), array_slice(array_values($ausk), 0, 10))) . '</ul></section>';
        }
        $o .= $suche !== '' ? '<section class="card ff-wahl" data-ff-anderer hidden>' . str_replace(' hidden', '', $suche) . '</section>' : '';
        $erstes = '';
        if ($k->recht('vorgaenge')) {
            $zeilen = '';
            foreach (array_slice(Anrufer::anliegenZu($k, (int)($p['rid'] ?? 0), $nummer), 0, 5) as $v) {
                $erstes = $erstes === '' ? (string)$v['id'] : $erstes;
                $her = ['email' => 'E-Mail', 'kim' => 'KIM', 'sms' => 'SMS', 'homepage' => 'Homepage', 'hand' => 'aufgeschrieben', 'anruf' => 'Anrufbeantworter'][Vorgaenge::herkunft((string)$v['id'])] ?? '';
                $zeilen .= '<li>' . self::artSymbol($v) . '<span class="ff-l-name"><strong>' . $h(Vorgaenge::typText($v)) . '</strong><small class="muted">' . $h(implode(', ', array_filter([$her, self::wann((int)strtotime((string)$v['zeit']))]))) . '</small></span>'
                    . '<button type="button" class="small secondary" data-ff-dazu="' . $h((string)$v['id']) . '" title="Notiz zu diesem Anliegen speichern">Notiz dazu</button>'
                    . '<a class="button small secondary" target="_blank" rel="noopener" href="' . $h(tf_basis()) . '/?id=' . $h(rawurlencode((string)$v['id'])) . '">Öffnen</a></li>';
            }
            if ($zeilen !== '') $o .= '<section class="card ff-anliegen"><h2>Offene Anliegen</h2><ul class="ff-liste">' . $zeilen . '</ul></section>';
        }
        $anna = $nurAusk ? Verzeichnis::auskunftName($ausk) : '';
        if ($anna !== '') return ['html' => $o, 'name' => $anna . ($p !== null ? ' für ' . Verzeichnis::name($p) : ''), 'patient' => $p !== null ? ltrim((string)$p['nummer'], '0') : ''];
        return ['html' => $o, 'name' => $p !== null ? Verzeichnis::name($p) : (count($alle) === 1 ? Verzeichnis::name($alle[0]) : ''), 'patient' => $p !== null ? ltrim((string)$p['nummer'], '0') : ''];
    }
}
