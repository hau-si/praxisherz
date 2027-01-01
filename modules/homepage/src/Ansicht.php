<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/** HTML der Seiten (Entwurf B2: Mitteilungen links als Ausklappzeilen, Vorschau rechts). Vertretungspraxen pflegt nur die Basis (Praxis → Öffnungszeiten). */
final class Ansicht {
    /** @var array{mitteilungen:bool,admin:bool} */
    public static array $r = ['mitteilungen' => false, 'admin' => false];
    public static string $csrf = '';
    public static string $praxisName = '';
    /** Internetadressen aus Einrichtung → Praxisdaten der Basis (homepage, impressum, datenschutz, termin). */
    public static array $internet = [];

    private const MELDUNGEN = [
        'angelegt' => 'Mitteilung angelegt.', 'ki' => 'Entwurf der KI gespeichert – noch ausgeschaltet. Bitte prüfen, Zeitraum und Ort einstellen und dann einschalten.', 'gespeichert' => 'Gespeichert.', 'zeiten' => 'Einstellungen für die automatischen Mitteilungen gespeichert.', 'an' => 'Eingeschaltet.', 'aus' => 'Ausgeschaltet.', 'geloescht' => 'Mitteilung gelöscht.',
        'uebertragen' => 'An die Homepage übertragen.', 'bewertung' => 'Bewertung gespeichert und übertragen.',
        'eingerichtet' => 'Verbindung gespeichert.', 'getrennt' => 'Verbindung zur Homepage getrennt.', 'schluessel' => 'Meldung geschlossen.',
        'anfrage' => 'Online-Anfrage gespeichert und an die Homepage übertragen.',
        'texte' => 'Gespeichert.', 'texte-recht' => 'Gespeichert. Bitte lassen Sie den geänderten Einwilligungstext rechtlich prüfen.',
        'google' => 'Einstellung für die Google-Beiträge gespeichert.',
    ];
    /** Stand der Google-Beiträge (null = Basis ohne Verbindung „google_beitraege“), Verbindung der Basis, Auftrag wartet noch. */
    public static ?array $google = null;
    public static ?array $googleVerbindung = null;
    public static bool $googleWartet = false;
    public static int $googleWartetSeit = 0;

    private static function h(string $s): string { return hp_h($s); }

    private static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0);
        return hp_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }

    private static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . self::h(self::$csrf) . '">'; }

    /** $plugin: Stil und Skript des WordPress-Plugins mitladen (Vorschau der Öffnungszeiten-Karte, gleiche Rechnung wie auf der Homepage). */
    public static function kopf(string $base, string $csrf, bool $plugin = false): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $pv = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/wordpress/praxisherz-hinweise/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . self::h($csrf) . '"><meta name="hp-basis" content="' . self::h($base) . '">'
            . '<link rel="stylesheet" href="' . self::h($base) . '/assets/homepage.css' . $v('homepage.css') . '"><script src="' . self::h($base) . '/assets/homepage.js' . $v('homepage.js') . '" defer></script>'
            . ($plugin ? '<link rel="stylesheet" href="' . self::h($base) . '/plugin-dateien/hinweise.css' . $pv('hinweise.css') . '"><script src="' . self::h($base) . '/plugin-dateien/oeffnung.js' . $pv('oeffnung.js') . '" defer></script>' : '');
    }

    /** Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3). */
    private static function symbol(string $name): string {
        return \PraxisherzModul::symbol(['liste' => 'liste', 'uhr' => 'uhr', 'einrichtung' => 'einstellungen'][$name] ?? $name);
    }

    private static function seitenkopf(string $route, string $titel, string $extra = ''): string {
        $link = static function (string $ziel, string $text, string $r, string $sym) use ($route): string {
            $an = $route === $r;
            return '<a class="button ' . ($an ? 'primary' : 'secondary') . ' mit-icon" href="' . self::h(self::u($ziel)) . '"' . ($an ? ' aria-current="page"' : '') . '>' . self::symbol($sym) . self::h($text) . '</a>';
        };
        $o = '<header class="seitenkopf hp-kopf"><div><p class="eyebrow">Homepage</p><h1>' . self::h($titel) . '</h1></div><nav class="start-tools hp-werkzeuge" aria-label="Homepage">' . $extra
            . $link('/', 'Mitteilungen', 'start', 'start') . $link('/oeffnungszeiten', 'Öffnungszeiten', 'oeffnungszeiten', 'uhr');
        if (self::$r['admin']) $o .= $link('/einrichtung', 'Einstellungen', 'einrichtung', 'einrichtung');
        return $o . '</nav></header>';
    }

    public static function meldung(?string $ok, ?string $fehler): string {
        $o = '';
        if ($ok !== null && isset(self::MELDUNGEN[$ok])) $o .= '<p class="notice" role="status">' . self::h(self::MELDUNGEN[$ok]) . '</p>';
        if ($fehler !== null && $fehler !== '') $o .= '<p class="error" role="alert">' . self::h($fehler) . '</p>';
        return $o;
    }

    /** Zustand der Übertragung als Marke (mit Knopf zum erneuten Übertragen). */
    private static function status(bool $verweis = true): string {
        if (!Homepage::eingerichtet()) {
            return '<p class="hp-status"><span class="tag warn">Homepage noch nicht verbunden</span> '
                . (!$verweis ? '' : (self::$r['admin'] ? '<a href="' . self::h(self::u('/einrichtung')) . '#verbindung">Homepage verbinden</a>' : '<span class="muted">Bitte den Admin fragen (Homepage → Einstellungen → Verbindung).</span>')) . '</p>';
        }
        $s = Homepage::stand();
        $o = '<div class="hp-status">';
        if ($s && $s['ok'] && !Homepage::ausstehend()) $o .= '<span class="tag ok">Homepage aktuell · übertragen ' . self::h(\PraxisherzModul::wann((int)$s['zeit'])) . '</span>';
        else {
            $o .= '<span class="tag err">' . self::h($s && !$s['ok'] ? 'Übertragung fehlgeschlagen' : 'Noch nicht übertragen') . '</span>'
                . ($s && !$s['ok'] ? ' <span class="hp-fehlertext">' . self::h($s['meldung']) . '</span>' : '');
            if (self::$r['mitteilungen']) $o .= '<form method="post" class="inline">' . self::csrfFeld() . '<button name="aktion" value="uebertragen">Erneut übertragen</button></form>';
        }
        return $o . '</div>';
    }

    // ---- Mitteilungen (Startseite) ------------------------------------------------------------------------------------

    public static function start(array $get, string $meldung): string {
        $alle = Mitteilungen::alle();
        $jetzt = $rest = [];
        foreach ($alle as $m) {
            if (Mitteilungen::zustand($m) === 'aktiv') $jetzt[] = $m; else $rest[] = $m;
        }
        $neuOffen = self::$r['mitteilungen'] && (!empty($get['neu']) || !$alle);
        $o = '<div class="hp">' . self::seitenkopf('start', 'Mitteilungen')
            . $meldung . self::status() . '<div class="hp-zwei"><div class="hp-links">';
        if (self::$r['mitteilungen']) {
            $o .= '<details class="card hp-neu" id="neu"' . ($neuOffen ? ' open' : '') . '><summary><h2>Neue Mitteilung</h2></summary>' . self::formular(null) . '</details>';
        }
        $o .= '<section class="card"><div class="hp-kartenkopf"><h2>Jetzt auf der Homepage</h2>' . (self::$r['mitteilungen'] ? '<span class="vg-kopf-knoepfe"><button type="button" class="ib" data-ki-entwurf="' . self::h(hp_basis() . '/ki-entwurf') . '" data-ki-csrf="' . self::h(self::$csrf) . '" data-ki-ziel=".hp-kartenkopf" data-ki-titel="Mitteilung" '
            . 'data-ki-platz="Worum geht es? z. B. „Grippeimpfstoff ist da, Impfung ohne Termin in der offenen Sprechstunde“" title="Mitteilung mit KI erstellen" aria-label="Mitteilung mit KI erstellen">' . \PraxisherzModul::symbol('ki') . '</button> <a class="ib haupt" data-neu href="' . self::h(self::u('/', ['neu' => 1])) . '#neu" title="Neue Mitteilung" aria-label="Neue Mitteilung">' . \PraxisherzModul::symbol('plus') . '</a></span>' : '') . '</div>';
        if (!$jetzt) $o .= '<p class="leerstand">Gerade erscheint keine Mitteilung auf der Homepage.</p>';
        foreach ($jetzt as $m) $o .= self::zeile($m, (int)($get['id'] ?? 0));
        $o .= '</section><section class="card"><h2>Geplant und ausgeschaltet</h2>';
        if (!$rest) $o .= '<p class="leerstand">Keine geplanten oder ausgeschalteten Mitteilungen.</p>';
        foreach ($rest as $m) $o .= self::zeile($m, (int)($get['id'] ?? 0));
        $o .= '</section>' . self::automatisch() . '</div>';
        $datum = is_string($get['datum'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $get['datum']) ? $get['datum'] : Mitteilungen::heute();
        $o .= '<aside class="card hp-vorschau-karte" aria-label="Vorschau"><h2>Vorschau</h2><div id="hp-vorschau" aria-live="polite">' . self::vorschau(self::darstellungen($alle, $datum), $datum) . '</div>'
            . '<form class="hp-datum" method="get" action="' . self::h(self::u('/')) . '"><label for="hp-datum">Ansehen am</label><input type="date" id="hp-datum" name="datum" value="' . self::h($datum) . '">'
            . '<button type="button" class="secondary" data-tage="0">Heute</button><button type="button" class="secondary" data-tage="7">+1 Woche</button><button class="secondary hp-ohne-js">Zeigen</button></form>'
            . '<p class="muted hp-klein">Die Vorschau zeigt Änderungen schon beim Tippen, noch vor dem Speichern. Die echte Homepage sieht je nach Theme etwas anders aus.</p></aside>';
        return $o . '</div></div>';
    }

    /** Darstellungen der Mitteilungen, die am Tag $datum zu sehen sind; $bearbeitet: diese ID immer zeigen (Vorschau beim Bearbeiten). */
    /** Automatische Mitteilungen aus Praxis → Öffnungszeiten (Zeiten::hinweise); null-Paket = Basis liefert noch nichts. */
    public static array $zeiten = [];
    public static bool $zeitenDa = false;

    private static function automatisch(): string {
        $o = '<section class="card"><h2>Automatisch aus den Öffnungszeiten</h2>';
        if (!self::$zeitenDa) return $o . '<p class="muted">Schließungen, Feiertage und Vertretungen pflegt die Praxis unter <a href="/verwaltung/zeiten">Praxis → Öffnungszeiten</a>. '
            . 'Von dort erscheinen sie hier von selbst, sobald dort etwas gespeichert ist.</p></section>';
        $s = Zeiten::einstellung();
        $heute = Mitteilungen::heute();
        if (!$s['aktiv']) $o .= '<p class="muted">Ausgeschaltet – es erscheint nichts automatisch.</p>';
        elseif (!self::$zeiten) $o .= '<p class="muted leerstand">Keine kommende Schließung mit Haken „Homepage“.</p>';
        foreach (self::$zeiten as $z) {
            $marke = $z['von'] > $heute ? '<span class="tag warn">ab ' . self::h(substr($z['von'], 8, 2) . '.' . substr($z['von'], 5, 2) . '.') . '</span>' : '<span class="tag ok">jetzt</span>';
            $o .= '<p class="hp-auto"><span class="hp-punkt hp-f-' . self::h($z['farbe']) . '">' . Mitteilungen::svg($z['symbol']) . '</span> <b>' . self::h($z['titel']) . '</b> ' . $marke . self::gMarke($z['id'])
                . '<br><span class="muted">' . self::h($z['kurz']) . '</span></p>';
        }
        $o .= '<p class="muted hp-klein">Ändern unter <a href="/verwaltung/zeiten">Praxis → Öffnungszeiten</a>.</p>';
        if (self::$r['mitteilungen']) {
            $orte = '';
            foreach (Mitteilungen::ORTE as $k => $v) $orte .= '<label class="check"><input type="checkbox" name="orte[]" value="' . $k . '"' . (in_array($k, $s['orte'], true) ? ' checked' : '') . '> ' . self::h($v) . '</label>';
            $farben = '';
            foreach (Mitteilungen::FARBEN as $k => $v) $farben .= '<option value="' . $k . '"' . ($s['farbe'] === $k ? ' selected' : '') . '>' . self::h($v) . '</option>';
            $symbole = '<option value="standard">Passend zur Art</option>';
            foreach (Mitteilungen::SYMBOLE as $k => $v) $symbole .= '<option value="' . $k . '"' . ($s['symbol'] === $k ? ' selected' : '') . '>' . self::h($v[0]) . '</option>';
            $o .= '<details class="fold"><summary><strong>Einstellungen</strong></summary><form method="post">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="zeiten">'
                . '<label class="check"><input type="checkbox" name="aktiv" value="1"' . ($s['aktiv'] ? ' checked' : '') . '> Automatische Mitteilungen auf der Homepage zeigen</label>'
                . '<fieldset><legend>Wo</legend>' . $orte . '</fieldset>'
                . '<label>Farbe<select name="farbe">' . $farben . '</select></label><label>Symbol<select name="symbol">' . $symbole . '</select></label>'
                . '<label>Schließungen so viele Tage vorher zeigen<input type="number" name="vorlauf" min="0" max="60" value="' . $s['vorlauf'] . '"></label>'
                . '<label>Feiertage so viele Tage vorher zeigen<input type="number" name="feiertage" min="0" max="14" value="' . $s['feiertage'] . '"></label>'
                . '<button>Speichern</button></form></details>';
        }
        return $o . '</section>';
    }

    public static function darstellungen(array $alle, string $datum, ?int $bearbeitet = null): array {
        $out = [];
        foreach (self::$zeiten as $z) if ($z['von'] <= $datum && $z['bis'] >= $datum) $out[] = $z + ['bearbeitet' => false];
        foreach ($alle as $m) {
            $istEs = $bearbeitet !== null && $m['id'] === $bearbeitet;
            if (Mitteilungen::zustand($istEs ? ['aktiv' => true] + $m : $m, $datum) !== 'aktiv') continue;
            $out[] = Mitteilungen::darstellung($m) + ['bearbeitet' => $istEs];
        }
        return $out;
    }

    private static function zeile(array $m, int $offen): string {
        $zustand = Mitteilungen::zustand($m);
        $marke = match ($zustand) {
            'geplant' => '<span class="tag warn">geplant</span>', 'abgelaufen' => '<span class="tag">abgelaufen</span>', 'aus' => '<span class="tag">aus</span>', default => '',
        };
        $o = '';
        $schalter = '';
        if (self::$r['mitteilungen']) {
            $fid = 'hp-s-' . $m['id'];
            $o .= '<form id="' . $fid . '" method="post" hidden>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="schalten"><input type="hidden" name="id" value="' . $m['id'] . '">'
                . '<input type="hidden" name="an" value="' . ($m['aktiv'] ? '0' : '1') . '"></form>';
            $schalter = '<button class="schalter' . ($m['aktiv'] ? ' an' : '') . '" form="' . $fid . '" role="switch" aria-checked="' . ($m['aktiv'] ? 'true' : 'false') . '" title="'
                . ($m['aktiv'] ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . ($m['aktiv'] ? 'Ausschalten' : 'Einschalten') . '"></button>';
        }
        $o .= '<details class="fold hp-zeile" id="m' . $m['id'] . '" data-id="' . $m['id'] . '"' . ($offen === $m['id'] ? ' open' : '') . '><summary>' . $schalter
            . '<span class="hp-punkt hp-f-' . Mitteilungen::farbe($m) . '">' . Mitteilungen::svg(Mitteilungen::symbol($m)) . '</span>'
            . '<b class="hp-zeilentitel">' . self::h(Mitteilungen::titel($m)) . '</b>' . $marke . '<span class="hp-art">' . self::h(Mitteilungen::ARTEN[$m['art']]) . '</span>'
            . self::gMarke('m' . $m['id']) . '<span class="muted hp-zeitraum">' . self::h(Mitteilungen::zeitraumKurz($m)) . '</span></summary><div class="box">';
        if (self::$r['mitteilungen']) $o .= self::formular($m);
        else {
            $d = Mitteilungen::darstellung($m);
            $o .= '<p>' . self::h($d['kurz']) . '</p><p class="muted">Erscheint: ' . self::h(implode(', ', array_map(fn($x) => Mitteilungen::ORTE[$x], $m['orte']))) . '</p>';
        }
        return $o . '</div></details>';
    }

    private static function formular(?array $m): string {
        $neu = $m === null;
        $m ??= ['id' => 0, 'art' => 'frei', 'titel' => '', 'text' => '', 'praxen' => [], 'tage' => [], 'von' => '', 'bis' => '', 'orte' => ['leiste', 'kasten'], 'aktiv' => true, 'farbe' => 'standard', 'symbol' => 'standard'];
        $p = 'f' . $m['id'] . '-';
        $o = '<form method="post" class="hp-form" data-id="' . ($neu ? 'neu' : $m['id']) . '">' . self::csrfFeld() . '<input type="hidden" name="id" value="' . $m['id'] . '">';
        $o .= '<fieldset class="hp-wahl"><legend>Art</legend><div class="hp-chips">';
        foreach (array_intersect_key(Mitteilungen::ARTEN, array_flip(Mitteilungen::EIGENE)) as $a => $text) {
            $o .= '<label class="hp-chip"><input type="radio" name="art" value="' . $a . '"' . ($m['art'] === $a ? ' checked' : '') . ' data-vorgabe="' . self::h(Mitteilungen::VORGABE_TITEL[$a]) . '">' . self::h($text) . '</label>';
        }
        $o .= '</div><p class="muted hp-klein">Urlaub mit Vertretung und geänderte Öffnungszeiten trägt man unter <a href="/verwaltung/zeiten">Praxis → Öffnungszeiten</a> ein; '
            . 'sie erscheinen dann von selbst auf der Homepage, am Telefon und bei Google.</p></fieldset>';
        $o .= '<label for="' . $p . 'titel">Überschrift <span class="muted hp-vorgabe">' . (Mitteilungen::VORGABE_TITEL[$m['art']] !== '' ? '(leer = „' . self::h(Mitteilungen::VORGABE_TITEL[$m['art']]) . '“)' : '(freiwillig)') . '</span></label>'
            . '<input id="' . $p . 'titel" name="titel" maxlength="120" value="' . self::h($m['titel']) . '" placeholder="' . self::h(Mitteilungen::VORGABE_TITEL[$m['art']] ?: 'z. B. Praxis am Freitag geschlossen') . '">';

        $o .= '<div class="hp-reihe"><div><label for="' . $p . 'von">Vom <span class="muted">(leer = sofort)</span></label><input type="date" id="' . $p . 'von" name="von" value="' . self::h($m['von']) . '"></div>'
            . '<div><label for="' . $p . 'bis">Bis <span class="muted">(leer = ohne Ende)</span></label><input type="date" id="' . $p . 'bis" name="bis" value="' . self::h($m['bis']) . '"></div></div>';
        $o .= '<label for="' . $p . 'text">Text <span class="muted">(freiwillig)</span></label><textarea id="' . $p . 'text" name="text" maxlength="1000" rows="3" placeholder="z. B. Bitte vereinbaren Sie einen Termin.">'
            . self::h($m['text']) . '</textarea>';
        $farbe = (string)($m['farbe'] ?? 'standard');
        $o .= '<fieldset class="hp-wahl"><legend>Farbe</legend><div class="hp-chips">';
        foreach (Mitteilungen::FARBEN as $f => $text) {
            $o .= '<label class="hp-chip hp-farbwahl"><input type="radio" name="farbe" value="' . $f . '"' . ($farbe === $f ? ' checked' : '') . '><span class="hp-farbfleck hp-f-' . $f . '"></span>' . self::h($text) . '</label>';
        }
        $symbol = (string)($m['symbol'] ?? 'standard');
        $o .= '</div></fieldset><fieldset class="hp-wahl"><legend>Symbol</legend><div class="hp-chips">'
            . '<label class="hp-chip"><input type="radio" name="symbol" value="standard"' . ($symbol === 'standard' ? ' checked' : '') . '>Passend zur Art</label>';
        foreach (Mitteilungen::SYMBOLE as $sy => [$text]) {
            $o .= '<label class="hp-chip hp-symbolwahl" title="' . self::h($text) . '"><input type="radio" name="symbol" value="' . $sy . '"' . ($symbol === $sy ? ' checked' : '') . '>'
                . ($sy === 'keins' ? self::h($text) : Mitteilungen::svg($sy) . '<span class="hp-unsichtbar">' . self::h($text) . '</span>') . '</label>';
        }
        $o .= '</div></fieldset>';
        $o .= '<fieldset class="hp-wahl"><legend>Wo erscheinen?</legend><div class="hp-chips">';
        foreach (Mitteilungen::ORTE as $ort => $text) {
            $o .= '<label class="hp-chip"' . ($ort === 'kurzcode' ? ' title="Dort, wo in WordPress der Kurzcode [praxisherz_hinweise] steht"' : '') . '><input type="checkbox" name="orte[]" value="' . $ort . '"' . (in_array($ort, $m['orte'], true) ? ' checked' : '') . '>' . self::h($text) . '</label>';
        }
        $o .= '</div></fieldset>';
        if ($neu) $o .= '<label class="check"><input type="checkbox" name="sofort" value="1" checked> Gleich einschalten</label>';
        $o .= '<div class="row-buttons"><button name="aktion" value="' . ($neu ? 'anlegen' : 'speichern') . '">' . ($neu ? 'Anlegen' : 'Speichern') . '</button>';
        if (!$neu) $o .= '<button name="aktion" value="loeschen" class="ib rot" formnovalidate title="Mitteilung löschen" aria-label="Mitteilung löschen" data-loeschen="Mitteilung löschen?">' . self::symbol('loeschen') . '</button>';
        return $o . '</div></form>';
    }

    /** Nachgebaute Homepage mit allen sichtbaren Mitteilungen an ihren Orten. */
    public static function vorschau(array $liste, string $datum): string {
        $nach = static fn(string $ort) => array_values(array_filter($liste, fn($d) => in_array($ort, $d['orte'], true)));
        $klasse = static fn(array $d, string $ort) => 'hp-v-' . $ort . ' hp-f-' . $d['farbe'] . (!empty($d['bearbeitet']) ? ' hp-v-bearbeitet' : '');
        $block = static function (array $d, string $ort) use ($klasse): string {
            $o = '<div class="' . $klasse($d, $ort) . '">' . ($d['titel'] !== '' ? '<strong>' . Mitteilungen::svg($d['symbol'], 'hp-v-symbol') . hp_h($d['titel']) . '</strong>' : '');
            // Wie das Plugin: mit Überschrift der Liste erst der Text, dann „Vertretungspraxen:“ und die Punkte.
            $liste = $d['punkte'] ? (($d['liste'] ?? '') !== '' ? '<p class="hp-v-liste">' . hp_h($d['liste']) . '</p>' : '') . '<ul><li>' . implode('</li><li>', array_map('hp_h', $d['punkte'])) . '</li></ul>' : '';
            $text = $d['text'] !== '' ? '<p>' . nl2br(hp_h($d['text'])) . '</p>' : '';
            $o .= ($d['liste'] ?? '') !== '' ? $text . $liste : $liste . $text;
            if ($d['bereitschaft'] ?? []) $o .= '<p class="hp-v-liste">' . hp_h(Texte::text('oe_dienst')) . ':</p><ul><li>' . implode('</li><li>', array_map('hp_h', $d['bereitschaft'])) . '</li></ul>';
            return $o . '</div>';
        };
        $o = '<div class="hp-seite">';
        foreach ($nach('leiste') as $d) $o .= '<div class="' . $klasse($d, 'leiste') . '">' . Mitteilungen::svg($d['symbol'], 'hp-v-symbol') . hp_h($d['kurz']) . '</div>';
        $o .= '<div class="hp-v-menue">Start · Praxis · Leistungen · Kontakt</div><div class="hp-v-inhalt"><b class="hp-v-gruss">Willkommen' . (self::$praxisName !== '' ? ' in der ' . hp_h(self::$praxisName) : ' in unserer Praxis') . '</b>';
        foreach ($nach('kasten') as $d) $o .= $block($d, 'kasten');
        $o .= '<p class="hp-v-blind">Unsere Sprechzeiten …</p>';
        $kurz = $nach('kurzcode');
        if ($kurz) {
            $o .= '<div class="hp-v-kurzstelle"><span class="hp-v-marke" title="Dort, wo in WordPress der Kurzcode [praxisherz_hinweise] steht">Eigene Stelle auf der Homepage</span>';
            foreach ($kurz as $d) $o .= $block($d, 'kurzcode');
            $o .= '</div>';
        }
        $o .= '</div>';
        $fenster = $nach('fenster');
        if ($fenster) {
            $o .= '<div class="hp-v-schleier"><div class="hp-v-fensterbox hp-f-' . $fenster[0]['farbe'] . '"><span class="hp-v-zu" aria-hidden="true">×</span>' . $block($fenster[0], 'fenster')
                . (count($fenster) > 1 ? '<p class="hp-v-mehr">danach ' . (count($fenster) - 1) . ' weiteres Fenster</p>' : '') . '</div></div>';
        }
        $o .= '</div>';
        if (!$liste) $o .= '<p class="muted hp-klein">Am ' . hp_h(Mitteilungen::datumDeutsch($datum)) . ' erscheint keine Mitteilung.</p>';
        return $o;
    }

    /** Kleines „G“ an Mitteilungen, die gerade als Beitrag im Google-Profil stehen (Farbe nach Zustand bei Google). */
    private static function gMarke(string $schluessel): string {
        $b = self::$google['beitraege'][$schluessel] ?? null;
        if (!is_array($b)) return '';
        [$stufe, $text] = Google::STATUS[$b['status'] ?? ''] ?? ['warn', 'in Prüfung'];
        return '<span class="tag hp-g ' . $stufe . '" title="Google-Beitrag: ' . self::h($text) . '">G</span>';
    }

    /** Einrichtung → Google-Beiträge (Entwurf C): Regel, welche Mitteilungen automatisch als Beitrag ins Google-Profil gehen, und deren Stand. */
    private static function googleKarte(array $beitraege): string {
        $o = '<section class="card" id="google" data-symbol="arztpraxis"><h2>Google-Beiträge</h2>'
            . '<p>Aktive Mitteilungen erscheinen zusätzlich als <b>Beitrag im Google-Unternehmensprofil</b> (Google Suche und Maps), mit dem Knopf <b>„Mehr erfahren“</b>, '
            . 'der auf Ihre Homepage führt. Endet oder schalten Sie eine Mitteilung aus, löscht Praxisherz den Beitrag bei Google wieder.</p>';
        $v = self::$googleVerbindung;
        if ($v === null) return $o . '<p class="hp-voraus">Dafür braucht es eine neuere Basis (ab 0.22.0-beta.241). Bitte unter Einrichtung → Updates die Basis aktualisieren.</p></section>';
        if (!($v['verbunden'] ?? false)) $o .= '<p class="hp-voraus">Das Google-Unternehmensprofil ist noch nicht verbunden. Bitte zuerst unter <a href="/verwaltung/verbindungen?v=google">Einrichtung → Verbindungen → Google-Unternehmensprofil</a> verbinden '
            . '(gleiche Anmeldung wie für die Öffnungszeiten).</p>';
        else $o .= '<p class="muted hp-klein">Google-Standort: <b>' . self::h((string)($v['titel'] ?? '')) . '</b></p>';
        $e = Google::einstellung();
        $o .= '<form method="post" action="' . self::h(self::u('/einrichtung')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="google">'
            . '<label class="check"><input type="checkbox" name="aktiv" value="1"' . ($e['aktiv'] ? ' checked' : '') . '> Aktive Mitteilungen automatisch als Google-Beitrag zeigen</label>'
            . '<fieldset class="hp-arten"><legend>Welche?</legend>';
        foreach (Google::ARTEN as $k => $t) $o .= '<label class="check"><input type="checkbox" name="arten[]" value="' . $k . '"' . (in_array($k, $e['arten'], true) ? ' checked' : '') . '> ' . self::h($t) . '</label>';
        $url = Homepage::eingerichtet() ? Homepage::adresse() : '';
        $o .= '</fieldset><p class="muted hp-klein">Knopf im Beitrag: <b>Mehr erfahren</b> → ' . ($url !== '' && str_starts_with($url, 'https://') ? self::h($url)
                : 'ohne Knopf, solange die Homepage nicht mit https:// verbunden ist (Einstellungen → Verbindung)') . '</p>'
            . '<div class="row-buttons"><button>Speichern</button></div></form>';
        $st = self::$google ?? ['zeit' => 0, 'ok' => true, 'meldung' => '', 'beitraege' => []];
        if (!$st['ok'] && $st['meldung'] !== '') $o .= '<p class="error">Google: ' . self::h((string)$st['meldung']) . '</p>';
        if (!$e['aktiv']) return $o . '</section>';
        $haengt = self::$googleWartetSeit > Google::WARTEN_LANG;
        if ($haengt) $o .= '<p class="error">Die Übertragung wartet seit ' . (int)round(self::$googleWartetSeit / 60) . ' Minuten: Die Basis hat den Auftrag nicht abgeholt. '
            . 'Bitte unter <a href="/verwaltung/updates">Einrichtung → Updates</a> die Basis aktualisieren (ab 0.22.0-beta.268 sieht sie jede Minute nach; ältere nur alle 30 Minuten). '
            . 'Bleibt die Meldung danach stehen, den Server einmal neu starten (Einrichtung → Server → Neustart).</p>';
        $o .= '<h3>Gerade bei Google</h3>';
        if (!$beitraege) $o .= '<p class="muted leerstand">Heute ist keine passende Mitteilung aktiv.</p>';
        else {
            $o .= '<ul class="hp-gliste">';
            foreach ($beitraege as $b) {
                $x = $st['beitraege'][$b['schluessel']] ?? null;
                [$stufe, $text] = is_array($x) ? (Google::STATUS[$x['status'] ?? ''] ?? ['warn', 'in Prüfung'])
                    : ($haengt || (!self::$googleWartet && !$st['ok']) ? ['err', 'nicht übertragen'] : ['', 'wird übertragen']);
                $o .= '<li><b>' . self::h($b['titel']) . '</b> <span class="tag ' . $stufe . '">' . self::h($text) . '</span>'
                    . (is_array($x) && ($x['meldung'] ?? '') !== '' ? ' <span class="muted hp-klein">' . self::h((string)$x['meldung']) . '</span>' : '') . '</li>';
            }
            $o .= '</ul>';
        }
        $o .= '<p class="muted hp-klein">' . (self::$googleWartet && !$haengt ? 'Wird gerade an Google übertragen (dauert bis zu zwei Minuten) … ' : '')
            . ($st['zeit'] > 0 ? 'Zuletzt abgeglichen: ' . self::h(date('d.m.Y, H:i', (int)$st['zeit'])) . ' Uhr. ' : '')
            . 'Google prüft neue Beiträge; „in Prüfung“ wird meist nach einigen Minuten zu „sichtbar“. Beiträge enthalten nur den Text der Mitteilung.</p>';
        return $o . '</section>';
    }

    public static function einrichtung(string $meldung, array $google = []): string {
        $url = Homepage::adresse();
        $hatSchluessel = Speicher::wert('schluessel') !== '';
        $o = '<div class="hp">' . self::seitenkopf('einrichtung', 'Einstellungen') . $meldung . self::status(false);
        $v = self::schluesselFremd() . '<section class="card" id="verbindung" data-symbol="link"><h2>Verbindung zur Homepage ' . \PraxisherzModul::hilfe('Der Praxisserver schickt die Mitteilungen an die Homepage (unterschrieben mit dem Schlüssel). Die Homepage muss den Praxisserver nicht erreichen. Der Schlüssel wird verschlüsselt gespeichert und nicht wieder angezeigt.') . '</h2>'
            . '<form method="post" action="' . self::h(self::u('/einrichtung')) . '" autocomplete="off">' . self::csrfFeld()
            . '<label for="e-url">Adresse der Homepage</label><input id="e-url" name="url" inputmode="url" maxlength="200" value="' . self::h($url !== '' ? $url : (string)(self::$internet['homepage'] ?? '')) . '" placeholder="https://www.praxis-beispiel.example.org" required>'
            . '<label for="e-schluessel">Schlüssel aus WordPress <span class="muted">(Einstellungen → Praxisherz-Hinweise)</span></label>'
            . '<input id="e-schluessel" name="schluessel" type="password" maxlength="64" autocomplete="new-password" spellcheck="false" placeholder="' . ($hatSchluessel ? 'gespeichert – leer lassen, um ihn zu behalten' : '64 Zeichen') . '"' . ($hatSchluessel ? '' : ' required') . '>'
            . '<div class="row-buttons"><button name="aktion" value="einrichten">Speichern und prüfen</button>';
        if (Homepage::eingerichtet()) {
            $v .= '<button name="aktion" value="uebertragen" class="secondary" formnovalidate>Jetzt übertragen</button>'
                . '<button name="aktion" value="trennen" class="secondary" formnovalidate data-loeschen="Verbindung zur Homepage trennen?" title="Die Mitteilungen bleiben hier gespeichert.">Verbindung trennen</button>';
        }
        $v .= '</div></form></section>';
        $v .= '<section class="card" id="wordpress" data-symbol="import"><h2>WordPress einrichten</h2><ol class="steps">'
            . '<li><a class="button secondary" href="' . self::h(self::u('/plugin.zip')) . '" download>Plugin herunterladen</a> <span class="muted">praxisherz-hinweise.zip, Version ' . self::h(Homepage::pluginVersion()) . '</span></li>'
            . '<li>In WordPress: <b>Plugins → Installieren → Plugin hochladen</b> → Datei wählen → <b>Jetzt installieren</b> → <b>Aktivieren</b>.</li>'
            . '<li>In WordPress: <b>Einstellungen → Praxisherz-Hinweise</b> → Schlüssel markieren und kopieren.</li>'
            . '<li>Oben unter „Verbindung zur Homepage“ Adresse und Schlüssel eintragen → <b>Speichern und prüfen</b>.</li></ol>'
            . '<h3>Orte auf der Homepage</h3><ul class="hp-orte">'
            . '<li><b>Leiste oben:</b> auf allen Seiten ganz oben.</li><li><b>Kasten auf der Startseite:</b> über dem Inhalt der Startseite (<a href="#texte-kasten">Platz ändern</a>).</li>'
            . '<li><b>Fenster beim Öffnen:</b> erscheint einmal je Besuch und lässt sich schließen.</li>'
            . '<li><b>Eigene Stelle auf der Homepage:</b> dort, wo in WordPress der Kurzcode <code>[praxisherz_hinweise]</code> in einer Seite oder einem Widget steht.</li></ul>'
            . self::pluginZeile() . '</section>';
        // Ein Bereich je Thema: Schalter und die Texte dazu
        $thema = static fn(string $id, string $titel, string $symbol, string $teile): string => '<section class="einst-thema" id="' . $id . '" data-titel="' . $titel . '" data-symbol="' . $symbol . '">' . $teile . '</section>';
        return $o . '<div data-einst>' . $thema('g-verbindung', 'Verbindung', 'link', $v . self::texteTeil('kasten'))
            . $thema('g-anfrage', 'Online-Anfrage', 'eingang', self::anfrageKarte() . self::akutKarte() . self::direktKarte() . '<span id="texte"></span>' . self::texteTeil('anfrage'))
            . $thema('g-bewertung', 'Praxis bewerten', 'stern', self::bewertungKarte() . self::texteTeil('bewertung'))
            . $thema('g-oeffnungszeiten', 'Öffnungszeiten', 'uhr', self::texteTeil('oeffnung') . self::texteTeil('urlaub'))
            . $thema('g-stellen', 'Stellen und Lehrpraxis', 'team', self::stellenKarte() . self::texteTeil('stellen'))
            . self::googleKarte($google) . '</div></div>';
    }

    private static function texteVerweis(string $teil, string $was): string {
        return $was . ': ' . (self::$r['admin'] ? '<a href="' . self::h(self::u('/einrichtung')) . '#texte-' . $teil . '">Einstellungen → Öffnungszeiten</a>.' : 'Einstellungen → Öffnungszeiten (Admin).');
    }

    /** Texte eines Themas (Schlüssel aus Texte::TEILE): Ausklappzeile mit eigenem Formular. */
    private static function texteTeil(string $teil): string {
        [$titel, $wo] = Texte::TEILE[$teil];
        $n = Texte::geaendert($teil);
        $alt = Texte::pluginZuAlt();
        return '<details class="fold hp-texte" id="texte-' . $teil . '"><summary><h2>' . self::h($titel) . '</h2><span class="muted hp-klein hp-wo">' . self::h($wo) . '</span>'
            . ($n ? '<span class="tag ok">' . $n . ' geändert</span>' : '<span class="tag">Standard</span>') . '</summary>'
            . ($alt === '' ? '' : '<p class="hp-achtung" data-hp-plugin-alt><b>Plugin zu alt:</b> ' . ($teil === 'kasten' ? 'Der Platz des Kastens gilt' : 'Diese Texte gelten') . ' erst ab Plugin ' . Texte::TEXTE_AB
                . ($alt === '?' ? '.' : '; in WordPress ist ' . self::h($alt) . '.') . ' <a href="#wordpress">Zum Plugin</a></p>')
            . '<form method="post" action="' . self::h(self::u('/einrichtung')) . '" data-hp-texte data-meldung-hier>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="texte"><input type="hidden" name="id" value="' . $teil . '">'
            . ($teil === 'kasten' ? self::kastenFelder() : self::textFelder($teil))
            . ($teil === 'kasten' && Texte::kasten() === null ? '' : '<div class="row-buttons"><button>Speichern und übertragen</button>'
                . ($teil === 'oeffnung' ? ' <a class="button secondary" href="' . self::h(self::u('/oeffnungszeiten')) . '">Vorschau</a>' : '') . '</div>') . '</form></details>';
    }

    private static function textFelder(string $teil): string {
        $o = '';
        foreach (Texte::KATALOG[$teil] as $stelle => $felder) {
            $o .= '<fieldset class="hp-textteil"><legend>' . self::h($stelle) . '</legend><div class="hp-textraster">';
            foreach ($felder as $k => [$name, $standard, $max, $art]) {
                $lang = $max > 100;
                $id = 'tx-' . $k;
                $attr = ' id="' . $id . '" name="t[' . $k . ']" maxlength="' . $max . '" data-standard="' . self::h($standard) . '"' . ($art === 2 ? ' required minlength="' . Texte::EINWILLIGUNG_MIN . '"' : '');
                $o .= '<div class="hp-text' . ($lang ? ' hp-text-lang' : '') . '"><label for="' . $id . '">' . self::h($name) . '</label>'
                    . ($lang ? '<textarea' . $attr . ' rows="' . ($max > 300 ? 3 : 2) . '">' . self::h(Texte::text($k)) . '</textarea>'
                        : '<input' . $attr . ' value="' . self::h(Texte::text($k)) . '" placeholder="' . self::h($k === 'af_knopf' ? 'von selbst: Termin · Rezept …' : ($art === 1 ? 'leer = ohne' : $standard)) . '">')
                    . '<button type="button" class="secondary hp-standard" hidden data-hp-standard="' . $id . '">' . self::symbol('rueckgaengig') . 'Auf Standard zurücksetzen</button>'
                    . (isset(Texte::NEBEN_AKUT[$k]) && Texte::neben() ? '<p class="muted hp-klein">Neben ' . (Termine::sichtbar() ? 'dem Akuttermin' : '„Termin buchen“') . ' steht dort „' . self::h(Texte::NEBEN_AKUT[$k]) . '“, solange Sie hier nichts ändern.</p>' : '')
                    . ($art === 2 ? '<p class="hp-achtung" hidden data-hp-recht="' . $id . '">Bitte den geänderten Text rechtlich prüfen lassen. Der Haken bleibt Pflicht.</p>' : '') . '</div>';
            }
            $o .= '</div></fieldset>';
        }
        if ($teil !== 'urlaub') return $o;
        $u = Texte::urlaub();
        return $o . '<div class="hp-textraster"><div class="hp-text"><label for="tx-monate">Zeitraum in Monaten (1 bis 24)</label><input id="tx-monate" name="monate" type="number" min="1" max="24" required value="' . $u['monate'] . '"></div>'
            . '<div class="hp-text hp-text-haken"><label class="check"><input type="checkbox" name="vertretung" value="1"' . ($u['vertretung'] ? ' checked' : '') . '> Vertretungspraxen zeigen</label></div></div>';
    }

    private static function kastenFelder(): string {
        $k = Texte::kasten();
        if ($k === null) return '<p class="muted">Der Platz steht noch in WordPress und wird mit Plugin ' . Texte::TEXTE_AB . ' bei der nächsten Übertragung von selbst übernommen.</p>';
        $o = '<div class="hp-textraster"><div class="hp-text"><label for="tx-ziel">Element der Startseite (CSS-Selektor) ' . \PraxisherzModul::hilfe('Leer lassen: automatisch über dem Inhalt der Startseite. Sonst z. B. #aktuelles – der Name steht im Baukasten von WordPress meist als „HTML-Anker“.') . '</label>'
            . '<input id="tx-ziel" name="ziel" maxlength="200" spellcheck="false" data-standard="" placeholder="leer = automatisch" value="' . self::h($k['ziel']) . '">'
            . '<button type="button" class="secondary hp-standard" hidden data-hp-standard="tx-ziel">' . self::symbol('rueckgaengig') . 'Auf Standard zurücksetzen</button></div>'
            . '<div class="hp-text"><label for="tx-lage">Lage</label><select id="tx-lage" name="lage">';
        foreach (Texte::LAGEN as $w => $t) $o .= '<option value="' . $w . '"' . ($k['lage'] === $w ? ' selected' : '') . '>' . self::h($t) . '</option>';
        return $o . '</select></div></div>';
    }

    /** Rote Meldung, solange ein fremder Schlüssel auf der Homepage nicht als geprüft bestätigt ist. */
    private static function schluesselFremd(): string {
        $s = Homepage::schluesselFremd();
        if (!$s) return '';
        $zeit = static fn(int $t): string => date('d.m.Y, H:i', $t) . ' Uhr';
        return '<section class="card" id="schluessel-fremd" data-symbol="schloss"><h2>Sicherheit: fremder Schlüssel auf der Homepage</h2>'
            . '<p class="error">Auf der Homepage stand ' . self::h($s['seit'] === $s['zeit'] ? 'am ' . $zeit((int)$s['zeit']) : 'zwischen ' . $zeit((int)$s['seit']) . ' und ' . $zeit((int)$s['zeit']))
            . ' ein Schlüssel für ' . self::h(implode(' und ', array_intersect_key(Homepage::SCHLUESSEL, array_flip($s['was'])))) . ', der nicht von diesem Praxisserver ist. Praxisherz überträgt den eigenen sofort wieder.</p>'
            . '<p>Was in dieser Zeit abgeschickt wurde, kann die Praxis nicht lesen; möglicherweise konnte es jemand anderes. Harmlos ist die Meldung, wenn eine Sicherung zurückgespielt oder der Praxisserver neu aufgesetzt wurde. '
            . 'Sonst bitte: in WordPress die Benutzerkonten prüfen und die Passwörter ändern (auch beim Anbieter des Webspaces), danach dort unter Einstellungen → Praxisherz-Hinweise „Neuen Schlüssel erzeugen“ und ihn hier eintragen.</p>'
            . '<form method="post" action="' . self::h(self::u('/einrichtung')) . '">' . self::csrfFeld() . '<button name="aktion" value="schluessel-gesehen" class="secondary">Geprüft, Meldung schließen</button></form></section>';
    }

    /** Stand des Plugins in WordPress: automatisch aktuell, veraltet (von Hand ersetzen) oder unbekannt. */
    private static function pluginZeile(): string {
        $neu = Homepage::pluginVersion();
        $p = Homepage::pluginStand();
        if ($p === null || ($p['version'] ?? '') === '') {
            return '<p class="muted hp-klein">Neue Versionen des Plugins kommen mit Praxisherz. Ab Plugin 0.5.0 spielt Praxisherz sie selbst in WordPress ein '
                . '(in WordPress abschaltbar); ältere Fassungen bitte einmal von Hand ersetzen (erneut hochladen, „Ersetzen“).</p>';
        }
        $wp = (string)$p['version'];
        if (!($p['ok'] ?? true)) return '<p class="error">Plugin in WordPress: Version ' . self::h($wp) . '; automatische Aktualisierung auf ' . self::h($neu) . ' fehlgeschlagen: ' . self::h((string)$p['meldung']) . ' Bitte von Hand ersetzen.</p>';
        if (version_compare($wp, $neu, '<')) return '<p class="error">Plugin in WordPress: Version ' . self::h($wp) . ', neu ist ' . self::h($neu) . '. '
            . (($p['auto'] ?? false) ? 'Praxisherz spielt sie in den nächsten Minuten von selbst ein; sofort geht es mit „Jetzt übertragen“.' : 'Automatische Aktualisierung ist in WordPress ausgeschaltet – bitte von Hand ersetzen.') . '</p>';
        return '<p class="muted hp-klein">Plugin in WordPress: Version ' . self::h($wp) . ' (aktuell)' . (isset($p['aktualisiert']) ? ', automatisch aktualisiert am ' . self::h(date('d.m.Y, H:i', (int)$p['aktualisiert'])) . ' Uhr' : '')
            . (($p['auto'] ?? false) ? '. Neue Versionen spielt Praxisherz selbst ein.' : '. Automatische Aktualisierung ist in WordPress ausgeschaltet.') . '</p>';
    }

    /** Knopf „Praxis bewerten“: führt auf die anonyme Bewertung des Moduls Fragebogen. */
    private static function bewertungKarte(): string {
        $e = Bewertung::einstellungen();
        $link = Bewertung::link();
        $o = '<section class="card" id="bewertung" data-symbol="stern"><h2>Praxis bewerten</h2>'
            . '<p>Ein Knopf auf der Homepage führt Patientinnen und Patienten zur anonymen Bewertung der Praxis (vier Gesichter, eine Minute). '
            . 'Fragen, Aushang und Auswertung stehen im Modul <b>Fragebogen</b> unter <b>Bewertung</b>; Antworten von der Homepage zählt die Auswertung dort eigens.</p>';
        if ($link === '') $o .= '<p class="hp-voraus">' . (self::installiert('fragebogen')
            ? 'Noch nicht möglich: Dafür muss im Fragebogen <a href="/fragebogen/einstellungen#briefkasten">der Briefkasten verbunden</a> und <a href="/fragebogen/bewertung?ansicht=fragen">die Bewertung eingeschaltet</a> sein.'
            : 'Noch nicht möglich: Dafür braucht es das Modul Fragebogen. ' . hp_modul()->ziel('modul', 'fragebogen', 'Fragebogen installieren')) . '</p>';
        $o .= '<form method="post" action="' . self::h(self::u('/einrichtung')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="bewertung">'
            . '<label class="check"><input type="checkbox" name="aktiv" value="1"' . ($e['aktiv'] ? ' checked' : '') . '> Bewertung auf der Homepage anbieten</label>'
            . '<label class="check"><input type="checkbox" name="knopf" value="1"' . ($e['knopf'] ? ' checked' : '') . '> Schwebender Knopf unten links auf jeder Seite</label>'
            . '<p>Beschriftung: „' . self::h($e['text']) . '“ · <a href="#texte-bewertung">Text ändern</a></p>'
            . '<div class="row-buttons"><button>Speichern und übertragen</button></div></form>'
            . '<p class="muted hp-klein">Mit dem Kurzcode <code>[praxisherz_bewertung]</code> setzen Sie den Knopf an eine beliebige Stelle einer Seite. '
            . 'Die Homepage speichert dabei nichts: Der Knopf öffnet die Bewertungsseite des Briefkastens in einem neuen Tab. Plugin ab Version 0.6.0.</p>';
        return $o . '</section>';
    }

    /** Steht das Modul im Menü (nur für die Einstellungen: Admins sehen dort alle)? */
    private static function installiert(string $modul): bool { return in_array($modul, hp_modul()->menue()['ids'], true); }

    /** Stellen und Bewerbungen: nur Anzeige (ausgeschrieben wird im Modul Personal unter Team → Stellen). */
    private static function stellenKarte(): string {
        $o = '<section class="card" id="stellen" data-symbol="team"><h2>Stellen, Lehrpraxis und Bewerbungen</h2>';
        if (!Bewerbungen::da()) return $o . '<p class="muted">Stellen und Lehrplätze schreiben Sie im Modul <b>Personal</b> unter Team → Stellen aus. ' . (self::installiert('personal')
            ? 'Das Modul Personal ist installiert, aber noch nicht verbunden. Bitte Personal und Homepage aktualisieren (Einrichtung → Updates).' : 'Das Modul Personal ist nicht installiert. ' . hp_modul()->ziel('modul', 'personal', 'Personal installieren')) . '</p></section>';
        $stellen = Bewerbungen::stellen();
        $plaetze = Bewerbungen::lehre()['plaetze'];
        $o .= '<p>Texte, freie Wochen und Ein/Aus stehen im Modul <a href="/personal/team?ansicht=homepage">Personal → Team → Stellen</a>, Überschriften und Fragen des Formulars <a href="#texte-stellen">weiter unten</a>.</p>'
            . '<ul><li><code>[praxisherz_stellen]</code> zeigt die offenen Stellen (mit Angaben für die Jobsuche, z. B. Google) und darunter die Lehrpraxis.</li>'
            . '<li><code>[praxisherz_lehrpraxis]</code> zeigt nur die Lehrpraxis, für eine eigene Seite. Bei den Stellen dann <code>[praxisherz_stellen lehrpraxis="nein"]</code>.</li></ul>'
            . '<p class="muted hp-klein">Alle Angaben und bis zu ' . Bewerbungen::MAX_DATEIEN . ' PDF-Dateien (je höchstens 5 MB) werden im Browser verschlüsselt; WordPress sieht nur Geheimtext. '
            . 'Der Praxisserver holt die Bewerbungen jede Minute ab und legt sie im Modul Personal ab.</p>'
            . '<p>' . ($stellen ? '<span class="tag ok">' . count($stellen) . (count($stellen) === 1 ? ' Stelle' : ' Stellen') . ' auf der Homepage</span> ' . self::h(implode(' · ', array_column($stellen, 'titel')))
                : '<span class="tag">keine Stelle auf der Homepage</span>') . '</p>'
            . '<p>' . ($plaetze ? '<span class="tag ok">Lehrpraxis auf der Homepage</span> ' . self::h(implode(' · ', array_column($plaetze, 'titel'))) : '<span class="tag">keine Lehrplätze auf der Homepage</span>') . '</p>';
        $p = Bewerbungen::praxis();
        if ($stellen && ($p['strasse'] === '' || $p['ort'] === '')) $o .= '<p class="hp-klein muted">Für die Jobsuche fehlt die Anschrift der Praxis (Einrichtung → Praxisdaten in Praxisherz).</p>';
        $s = Bewerbungen::stand();
        if ($s && $s['meldung'] !== 'aus') $o .= '<p class="' . ($s['ok'] ? 'muted' : 'error') . '">Zuletzt abgeholt: ' . self::h(date('d.m.Y, H:i', (int)$s['zeit'])) . ' Uhr' . ($s['ok'] ? '' : ' – ' . self::h((string)$s['meldung'])) . '</p>';
        return $o . '<p class="muted hp-klein">Bitte die Datenschutzerklärung der Homepage um das Bewerbungsformular ergänzen.</p></section>';
    }

    /** Akuttermin online: nur Anzeige, eingestellt wird im Modul Kalender. */
    private static function akutKarte(): string {
        $z = Termine::zustand();
        return '<section class="card" id="akuttermin" data-symbol="kalender"><h2>Termine online</h2><p>' . ($z['art'] === 'aus' ? '' : '<span class="tag ' . $z['art'] . '">' . ($z['art'] === 'ok' ? 'läuft' : 'prüfen') . '</span> ') . self::h($z['text']) . '</p>'
            . (self::installiert('kalender') ? '<p>Zeiten, Anlässe und Notfallwörter stehen im <a href="/kalender/einstellungen#online">Kalender → Einstellungen → Online buchen</a>.</p>'
                : '<p class="hp-voraus">Dafür braucht es das Modul Kalender. ' . hp_modul()->ziel('modul', 'kalender', 'Kalender installieren') . '</p>')
            . '<p class="muted hp-klein">Die Kacheln „Ich bin akut krank“ und „Termin buchen“ erscheinen von selbst im Fenster der Online-Anfrage, sobald im Kalender etwas online steht. Der Link zu Ihrer bisherigen Terminbuchung bleibt daneben stehen und heißt dann von selbst „Andere Termine“ '
            . '(anderer Wortlaut: <a href="#texte-anfrage">Texte der Online-Anfrage</a>). Auf eine eigene Seite kommt der Akuttermin mit dem Kurzcode <code>[praxisherz_termin]</code>.</p></section>';
    }

    /** Adressen, die auf der Homepage gleich das richtige Fenster öffnen (anfrage.js, direktlink). Nur, was dort gerade etwas öffnet; sonst steht da, was fehlt. */
    private static function direktKarte(): string {
        $e = Anfragen::einstellungen();
        $url = Homepage::adresse();
        $alt = version_compare((string)(Homepage::pluginStand()['version'] ?? '0'), Termine::PLUGIN_AB, '<');
        $akut = Termine::sichtbar();
        $arten = Termine::arten();
        $auswahl = $e['aktiv'] && ($e['arten'] || $e['termin'] !== '');
        $zeile = static function (string $titel, string $ziel, string $fehlt, string $dazu = '') use ($url): string {
            $a = self::h($url . '/?anfrage=' . $ziel);
            return '<div class="hp-direkt"><h3>' . $titel . '</h3>' . ($fehlt !== '' ? '<p class="muted">' . $fehlt . '</p>'
                : '<div class="hp-code"><code>' . $a . '</code><span class="hp-code-knoepfe"><button type="button" class="secondary" data-copy="' . $a . '">Kopieren</button> <a class="button secondary" href="' . $a . '" target="_blank" rel="noopener">Ansehen</a></span></div>'
                    . ($dazu !== '' ? '<p class="muted hp-klein">' . $dazu . '</p>' : '')) . '</div>';
        };
        $o = '<section class="card" id="direktlinks" data-symbol="link"><h2>Direktlinks</h2>';
        if (!Homepage::eingerichtet()) return $o . '<p class="muted">Dafür zuerst die <a href="#verbindung">Verbindung zur Homepage</a> einrichten.</p></section>';
        if ($alt) return $o . '<p class="muted">Dafür braucht es das Plugin ab Version ' . Termine::PLUGIN_AB . '. <a href="#wordpress">Zum Plugin</a></p></section>';
        $o .= '<p>Zum Beispiel fürs Google-Unternehmensprofil: Wer eine dieser Adressen antippt, landet auf der Homepage gleich an der richtigen Stelle.</p>'
            . $zeile('Akuttermin', 'akut', $akut ? '' : 'Der Akuttermin ist nicht eingeschaltet (Kalender → Einstellungen → Online buchen).')
            . ($arten ? $zeile('Termin buchen', 'termin', '', self::h(implode(', ', $arten))) : '')
            . (($neu = Termine::neu()) !== '' ? $zeile('Neue Patienten', 'neu', '', self::h($neu)) : '')
            . $zeile('Kontakt', 'kontakt', $auswahl ? '' : 'Die <a href="#anfrage">Online-Anfrage</a> ist nicht eingeschaltet.',
                in_array('sonstiges', $e['arten'], true) ? '' : '„Sonstiges Anliegen“ ist oben nicht angehakt: Der Link öffnet die Auswahl.');
        if (!$akut && !$arten && !$auswahl) return $o . '</section>';
        return $o . ($auswahl && !$e['knopf'] ? '<p class="hp-voraus">Der schwebende Knopf ist ausgeschaltet. Die Adressen öffnen dann nur etwas, wenn auf der Startseite der Homepage <code>[praxisherz_anfrage]</code> oder <code>[praxisherz_termin]</code> steht. Bitte mit „Ansehen“ prüfen.</p>' : '')
            . '<p>Im Google-Unternehmensprofil auf „Buchung“ → „Link hinzufügen“ und die Adresse einfügen. Das geht nur dort von Hand: Google erlaubt nicht, dass Praxisherz den Link setzt.</p></section>';
    }

    /** Einrichtung der Online-Anfrage (Rezept, Überweisung, Sonstiges); die Anfragen erscheinen im Modul Telefon unter „Anliegen“. */
    private static function anfrageKarte(): string {
        $e = Anfragen::einstellungen();
        $s = Anfragen::stand();
        $telefon = Anfragen::telefonSchluessel() !== null;
        $kachel = Texte::terminKachel();
        $o = '<section class="card" id="anfrage" data-symbol="eingang"><h2>Online-Anfrage: Termin, Rezept, Überweisung, Sonstiges</h2>'
            . '<p>Patientinnen und Patienten wählen auf der Homepage, was sie brauchen – auch mehreres auf einmal (Rezept, eine oder mehrere Überweisungen, sonstiges Anliegen). '
            . 'Name, Geburtsdatum und Telefon tragen sie nur einmal ein. Die Anfrage erscheint im Modul <b>Telefon</b> unter <b>Anliegen</b> als <b>eine</b> Karte '
            . '(„Homepage · Rezept“ bzw. „Homepage · Mehrere Anliegen“ mit Haken je Anliegen) und wird dort wie ein Anruf bearbeitet. '
            . '„' . self::h($kachel) . '“ öffnet Ihre Online-Terminbuchung in einer neuen Seite.</p>'
            . '<ul class="hp-orte"><li><b>Verschlüsselt im Browser</b> (hybrid X25519 + ML-KEM-768 bzw. ECDH P-256, AES-256-GCM): WordPress und der Hoster sehen nur Geheimtext.</li>'
            . '<li><b>Kein offener Zugang zum Praxisserver:</b> er holt die Anfragen jede Minute selbst ab; danach löscht WordPress sie. Nicht abgeholte löscht WordPress nach 7 Tagen.</li>'
            . '<li><b>Spamschutz ohne Fremddienst:</b> verstecktes Fangfeld, Mindestzeit, Rechenaufgabe im Browser, Grenzen je Anschluss und Tag, Prüfung der Angaben.</li></ul>';
        $v = Anfragen::verfahren();
        $hyb = Anfragen::istHybrid(Speicher::wert('anfrage_oeffentlich'));
        $o .= '<p class="muted hp-klein" data-hp-verschluesselung="' . ($hyb ? 'hybrid' : 'ersatz') . '">Verschlüsselung: '
            . ($hyb ? '<span class="tag ok">Hybridverfahren aktiv</span> X25519 + ML-KEM-768, auch gegen künftige Quantencomputer geschützt.'
                : '<span class="tag warn">Ersatzverfahren</span> P-256 (bisheriges Verfahren). ' . ($v['grund'] === 'mlkem'
                    ? 'Das Hilfsprogramm für das Hybridverfahren (lib/mlkem.py) lässt sich auf diesem Server nicht starten: Python 3 fehlt oder ist beschädigt (Modul neu installieren).'
                    : ($v['grund'] === 'plugin' ? 'Das Plugin in WordPress ist älter als ' . Anfragen::PLUGIN_HYBRID . '; es aktualisiert sich bei der nächsten Übertragung selbst (sonst von Hand ersetzen).'
                        : 'Umstellung mit der nächsten Übertragung.'))) . '</p>';
        if (!$telefon) $o .= '<p class="hp-voraus">' . (self::installiert('telefon') ? 'Das Telefon ist installiert, sein Schlüssel fehlt noch. Bitte einmal <a href="/telefon/">das Telefon öffnen</a>.'
            : 'Das Modul Telefon ist nicht installiert. ' . hp_modul()->ziel('modul', 'telefon', 'Telefon installieren')) . ' Bis dahin bleiben Anfragen verschlüsselt auf der Homepage liegen.</p>';
        $o .= '<form method="post" action="' . self::h(self::u('/einrichtung')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="anfrage">'
            . '<label class="check"><input type="checkbox" name="aktiv" value="1"' . ($e['aktiv'] ? ' checked' : '') . '> Online-Anfrage auf der Homepage anbieten</label>'
            . '<label class="check"><input type="checkbox" name="knopf" value="1"' . ($e['knopf'] ? ' checked' : '') . '> Schwebender Knopf „Termin · Rezept · Überweisung · Anfrage“ unten rechts auf jeder Seite</label>'
            . '<fieldset class="hp-arten"><legend>Angebotene Arten</legend>';
        foreach (Anfragen::ARTEN as $k => $t) $o .= '<label class="check"><input type="checkbox" name="arten[]" value="' . $k . '"' . (in_array($k, $e['arten'], true) ? ' checked' : '') . '> ' . self::h($t) . '</label>';
        $basis = (string)(self::$internet['termin'] ?? '');
        $o .= '</fieldset><label class="check"><input type="checkbox" name="kachel" value="1"' . ($e['kachel'] ? ' checked' : '') . '> Kachel „' . self::h($kachel) . '“ zeigen</label>'
            . ($basis !== '' ? '<p class="hp-klein">Adresse aus den <a href="/verwaltung/praxis?bereich=internet">Praxisdaten</a>: ' . self::h($basis) . '</p>' : '')
            . '<label for="hp-termin">' . ($basis !== '' ? 'Abweichende Adresse zur Terminbuchung' : 'Link zur Terminbuchung (T2med)') . ' ' . \PraxisherzModul::hilfe('Die Adresse Ihrer Online-Terminbuchung, z. B. aus T2med. Dann erscheint auf der Homepage die Kachel „' . $kachel . '“; sie öffnet die Buchung groß in einer neuen Seite.') . '</label>'
            . '<input id="hp-termin" name="termin" type="url" maxlength="' . Anfragen::TERMIN_MAX . '" placeholder="' . self::h($basis !== '' ? $basis : 'https://…') . '" value="' . self::h($e['eigen']) . '">'
            . '' . ($e['eigen'] !== '' && $basis !== '' ? '<p class="hp-klein"><span class="tag warn">abweichend</span> Es gilt diese Adresse, nicht die aus den Praxisdaten. Leeren = wieder wie Praxisdaten.</p>'
                : '<p class="muted hp-klein">Leer = ' . ($basis !== '' ? 'Adresse aus den Praxisdaten.' : 'keine Terminbuchung. Am besten einmal unter Einrichtung → Praxisdaten → Internet eintragen.') . ' Nur https-Adressen.</p>')
            . '<div class="row-buttons"><button>Speichern und übertragen</button></div></form>'
            . '<p class="muted hp-klein">Zusätzlich lässt sich das Formular mit dem Kurzcode <code>[praxisherz_anfrage]</code> auf eine eigene Seite setzen. '
            . 'Bitte die Datenschutzerklärung der Homepage um die Online-Anfrage ergänzen. Mehrere Anliegen und Terminbuchung ab Plugin-Version 0.8.0 (aktualisiert sich selbst).</p>';
        if ($s) {
            $o .= '<p class="' . ($s['ok'] ? 'muted' : 'error') . '">Zuletzt abgeholt: ' . self::h(date('d.m.Y, H:i', (int)$s['zeit'])) . ' Uhr'
                . ($s['ok'] ? '' : ' – ' . self::h((string)$s['meldung']))
                . ((int)($s['zuletzt_neu'] ?? 0) > 0 ? ' · letzte neue Anfrage ' . self::h(date('d.m.Y, H:i', (int)$s['zuletzt_neu'])) . ' Uhr' : '') . '</p>';
        }
        $weg = Anfragen::verworfen();
        if ($weg) {
            $gruende = array_count_values(array_column($weg, 'grund'));
            $o .= '<p class="hp-klein">Verworfen in den letzten 30 Tagen: <b>' . count($weg) . '</b> (' . self::h(implode(', ', array_map(static fn($g, $n) => $n . '× ' . $g, array_keys($gruende), $gruende)))
                . '; zuletzt ' . self::h(date('d.m.Y, H:i', (int)end($weg)['zeit'])) . ' Uhr). Anfragen mit fehlerhaften Angaben werden nicht verworfen, sondern kommen im Telefon mit dem Hinweis „Bitte prüfen“ an.</p>';
        }
        return $o . '</section>';
    }
    // ---- Öffnungszeiten-Karte und Bereitschaftsdienst (Entwurf A, Karte aus Entwurf B) ---------------------------------

    /** Gleiches Markup wie praxisherz_oeffnung_karte() im Plugin (Test vergleicht beide). */
    public static function karte(?array $d, ?string $titel = null): string {
        if (!$d) return '';
        $titel ??= Texte::text('oe_titel');
        $d['texte'] = [];
        foreach (['offen', 'pause', 'zu', 'dienst'] as $k) $d['texte'][$k] = Texte::text('oe_' . $k);
        $o = '<div class="ph-oeffnung" data-oeffnung="' . self::h((string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS)) . '">'
            . ($titel !== '' ? '<h3 class="ph-oe-titel">' . self::h($titel) . '</h3>' : '')
            . '<div class="ph-oe-status" hidden></div><div class="ph-oe-dienst" hidden></div><table class="ph-oe-woche"><tbody>';
        foreach (Oeffnung::gruppen($d['woche']) as $g) {
            $o .= '<tr data-tage="' . self::h(implode(' ', $g['tage'])) . '"><th scope="row">' . self::h($g['label']) . '</th><td>' . self::h($g['text']) . '</td></tr>';
        }
        $o .= '</tbody></table>';
        if ($d['notdienst'] !== '') $o .= '<p class="ph-oe-notdienst">' . self::h($d['notdienst']) . '</p>';
        return $o . '</div>';
    }

    public static function oeffnungszeiten(string $meldung, ?array $woche, ?array $daten, array $dienste, string $notdienst, int $urlaube = 0): string {
        $o = '<div class="hp">' . self::seitenkopf('oeffnungszeiten', 'Öffnungszeiten') . $meldung . '<div class="hp-zwei"><div class="hp-links">';
        $darf = self::$r['admin'] || in_array('zeiten', hp_modul()->menue()['basis'], true);
        $aendern = static fn(string $ziel, string $ansicht): string => $darf ? '<a class="button secondary" href="/verwaltung/zeiten?ansicht=' . $ansicht . '">Ändern</a>' : hp_modul()->ziel($ziel);

        $o .= '<section class="card"><div class="hp-listenkopf"><div><h2>Reguläre Sprechzeiten</h2><p class="muted hp-klein">Gepflegt zentral unter Praxis → Öffnungszeiten, '
            . 'ebenso Feiertage, Urlaub und Sonderöffnungen.</p></div>' . $aendern('zeiten-woche', 'woche') . '</div>';
        if ($woche === null) {
            $o .= '<p class="muted leerstand">Noch keine Sprechzeiten von Praxisherz erhalten. Bitte unter Praxis → Öffnungszeiten → Zeiten eintragen (Praxisherz ab Basis 0.22.0-beta.55).</p>';
        } else {
            $o .= '<table class="hp-tabelle hp-woche"><tbody>';
            foreach (Oeffnung::TAGE as $t => $name) {
                $z = $woche[$t];
                $o .= '<tr><th>' . self::h($name) . '</th><td>' . ($z ? self::h(implode(', ', array_map(fn($f) => $f[0] . '–' . $f[1], $z)) . ' Uhr') : '<span class="muted">geschlossen</span>') . '</td></tr>';
            }
            $o .= '</tbody></table>';
        }
        $o .= '</section>';

        // Bereitschaftsdienst: gepflegt in Praxis → Öffnungszeiten → Bereitschaftsdienst (Basis); hier nur zur Übersicht.
        $o .= '<section class="card hp-liste" id="dienst"><div class="hp-listenkopf"><div><h2>Ärztlicher Bereitschaftsdienst</h2><p class="muted hp-klein">Gepflegt zentral unter '
            . 'Praxis → Öffnungszeiten → Bereitschaftsdienst: jede Woche gleich, an Feiertagen oder einzelnen Tagen abweichend.</p></div>'
            . $aendern('zeiten-dienst', 'dienst') . '</div>';
        $praxen = Praxen::nachId();
        if (!$dienste) $o .= '<p class="muted leerstand">Noch kein Bereitschaftsdienst eingetragen. Außerhalb der Sprechzeiten steht dann nur der Hinweis.</p>';
        else {
            $o .= '<table class="hp-tabelle"><thead><tr><th>Wann</th><th>Zeit</th><th>Praxis</th></tr></thead><tbody>';
            foreach ($dienste as $d) {
                $p = $praxen[$d['praxis']] ?? null;
                $o .= '<tr><td>' . self::h(Oeffnung::wannText($d['wann'], $d['datum'])) . '</td><td class="hp-nowrap">' . self::h($d['von'] . '–' . $d['bis']) . ($d['bis'] <= $d['von'] ? ' <span class="muted">(bis Folgetag)</span>' : '')
                    . '</td><td>' . ($p ? self::h($p['name']) . ($p['telefon'] !== '' ? '<br><span class="muted">' . self::h($p['telefon']) . '</span>' : '') : '<span class="muted">Praxis fehlt</span>') . '</td></tr>';
            }
            $o .= '</tbody></table>';
        }
        $o .= '<p class="muted">Hinweis unter der Karte: ' . ($notdienst !== '' ? self::h($notdienst) : 'keiner') . '</p></section>';

        $o .= '<section class="card"><h2>Auf der Homepage einbinden</h2><p>In WordPress in eine Seite oder ein Widget schreiben (Plugin „Praxisherz-Hinweise“ ab Version 0.3.0):</p>'
            . '<div class="hp-code"><code>[praxisherz_oeffnungszeiten]</code><button type="button" class="secondary" data-kopieren="[praxisherz_oeffnungszeiten]">Kopieren</button></div>'
            . '<p class="muted hp-klein">' . self::texteVerweis('oeffnung', 'Überschrift und Beschriftungen') . ' Nur an einer Stelle anders: <code>titel="Sprechzeiten"</code>.</p>'
            . '<h3>Liste der Praxisurlaube</h3><p>Alle eingetragenen Urlaube der nächsten ' . ((($m = Texte::urlaub()['monate']) === 1) ? 'vier Wochen' : $m . ' Monate') . ' als Liste, zum Beispiel für eine eigene Seite „Urlaub“ (Plugin ab Version 0.10.0). Vergangene Urlaube fallen von selbst heraus.</p>'
            . '<div class="hp-code"><code>[praxisherz_urlaube]</code><button type="button" class="secondary" data-kopieren="[praxisherz_urlaube]">Kopieren</button></div>'
            . '<p class="muted hp-klein">' . self::texteVerweis('urlaub', 'Überschrift, Zeitraum und Vertretungspraxen') . ' Nur an einer Stelle anders: <code>titel="…"</code>, <code>monate="6"</code>, <code>vertretung="nein"</code>. '
            . 'Derzeit ' . ($urlaube === 1 ? 'steht ' : 'stehen ') . '<a href="/verwaltung/zeiten?ansicht=urlaube">' . $urlaube . ($urlaube === 1 ? ' Urlaub' : ' Urlaube') . '</a> an.</p></section>';

        $o .= '</div><aside class="card hp-vorschau-karte" aria-label="Vorschau"><h2>So sieht es auf der Homepage aus ' . \PraxisherzModul::hilfe('Zustand jetzt. Auf der Homepage rechnet der Browser jede Minute neu: „Jetzt geöffnet“, „Mittagspause“ oder „Gerade geschlossen – öffnet in …“; außerhalb der Sprechzeiten erscheint der zuständige Bereitschaftsdienst, bei Urlaub die Vertretung.') . '</h2>'
            . ($daten ? self::karte($daten) : '<p class="muted leerstand">Noch nichts zu zeigen: Sprechzeiten unter Praxis → Öffnungszeiten → Zeiten eintragen.</p>')
            . '</aside></div></div>';
        return $o;
    }
}
