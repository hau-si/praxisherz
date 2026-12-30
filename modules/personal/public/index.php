<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Personal“ (nginx → php-fpm als ph-personal). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle, Rechte und die Personenliste als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzPersonal\{Abschluss, Ansicht, Antraege, Ausbildung, AusbildungAnsicht, Besetzungsplan, BewerbungAnsicht, Bewerbungen, HomepageAnsicht, Textvorlagen, Verdacht, LehrAnsicht, Lehrpraxis, Luecken, Umplanen, Checklisten, Dienst, DienstAnsicht, Dokumente, Einspringen, Fristen, Gespraeche, Nachweise, Personal, Konto, Qualifikationen, Speicher, Tarif, Unterschrift, Urlaub, UrlaubAnsicht, Verbandbuch, VerbandbuchAnsicht, Werdegang, ZeitAnsicht, Zeiten, Zeugnis};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = pe_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

function pe_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, pe_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung. */
function pe_weiter(string $ziel, string $ok = '', string $fehler = '', string $info = '', string $rueck = ''): never {
    $fehler = mb_substr($fehler, 0, 300);
    $info = mb_substr($info, 0, 200);
    [$ziel, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    // Freie Texte (Fehler, Stempel-Meldung) nur mit Unterschrift der Sitzung anzeigen, damit fremde Links keine Meldungen in die Seite schreiben.
    $q = array_filter(['ok' => $ok, 'fehler' => $fehler, 's' => $fehler !== '' ? pe_zeichen($fehler) : '', 'info' => $info, 'si' => $info !== '' ? pe_zeichen('info:' . $info) : '', 'rueck' => $rueck]);
    $ziel = rtrim(preg_replace('/([?&])(ok|fehler|s|info|si|weg|rueck)=[^&]*&?/', '$1', $ziel) ?? $ziel, '?&');
    $ort = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '') . ($anker !== '' && $fehler === '' ? '#' . $anker : '');
    $GLOBALS['pe_ort'] = $ort;   // für die Seitentests: PHP auf der Kommandozeile merkt sich keine Kopfzeilen
    header('Location: ' . $ort, true, 303);
    exit;
}

try {
    $k = pe_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['akte' => $k->recht('akte'), 'gehalt' => $k->recht('gehalt'), 'gespraeche' => $k->recht('gespraeche'), 'fortbildungen' => $k->recht('fortbildungen'), 'zeiten' => $k->recht('zeiten'),
        'terminal' => $k->recht('terminal'), 'urlaub' => $k->recht('urlaub'), 'dienstplan' => $k->recht('dienstplan'), 'bewerbungen' => $k->recht('bewerbungen'), 'verbandbuch' => $k->recht('verbandbuch'), 'ausbildung' => $k->recht('ausbildung')];
    $r['leitung'] = $r['akte'] || $r['gehalt'] || $r['gespraeche'] || $r['fortbildungen'] || $r['zeiten'] || $r['bewerbungen'] || $r['ausbildung'];
    $r['einst'] = $r['akte'] || $r['gehalt'] || $r['fortbildungen'] || $r['zeiten'] || $r['urlaub'] || $r['dienstplan'] || $r['verbandbuch'];
    $r['eigenes'] = $k->recht('eigenes') || $r['leitung'] || $r['terminal'] || $r['urlaub'] || $r['dienstplan'] || $r['verbandbuch'];
    if (!$r['eigenes']) $k->verweigern();
    $wer = ['login' => $k->benutzer(), 'name' => $k->name() !== '' ? $k->name() : $k->benutzer()];
    if ($wer['login'] === '') $k->verweigern();
    // Bereiche (Empfang, Labor …) für den Dienstplan führt die Basis, unabhängig vom Modul Aufgaben
    if (method_exists($k, 'bereiche')) Dienst::bereicheSetzen($k->bereiche());
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$login = $wer['login'];
    // Gesprächsnotizen liegen verschlüsselt in der Datenbank (Schlüssel des Moduls, nur für ph-personal lesbar).
    Gespraeche::$zu = static fn(string $t): string => $k->verschluesseln($t, 'gespraech');
    Gespraeche::$auf = static fn(string $t): string => $k->entschluesseln($t, 'gespraech');
    // Entwürfe der Arbeitszeugnisse ebenso (eigener Zweck).
    Zeugnis::$zu = static fn(string $t): string => $k->verschluesseln($t, 'zeugnis');
    Zeugnis::$auf = static fn(string $t): string => $k->entschluesseln($t, 'zeugnis');
    // Verbandbuch: der ganze Eintrag ist verschlüsselt (eigener Zweck), auch wen er betrifft.
    Verbandbuch::$zu = static fn(string $t): string => $k->verschluesseln($t, 'verbandbuch');
    Verbandbuch::$auf = static fn(string $t): string => $k->entschluesseln($t, 'verbandbuch');
    VerbandbuchAnsicht::$wer = $wer;
    $mailWeg = static fn(): ?callable => $k->nachrichtenBereit()['mail'] ? static fn(string $an, string $b, string $t) => $k->mailSenden($an, $b, $t) : null;
    // Bewerbungen von der Homepage übernehmen (Stellen und Lehrpraxis), mit Eingangsbestätigung
    $einsammeln = static function () use ($k, $mailWeg): void {
        try { Bewerbungen::einsammeln($mailWeg(), $k->praxis()['name'] ?: Speicher::einstellung('praxis_name', '')); }
        catch (\Throwable $e) { error_log('personal: Bewerbungen: ' . get_class($e)); }
    };
    $personen = $k->personen();
    // E-Mail-Adresse und Handynummer kommen aus dem Benutzerkonto (Mein Konto); verknüpfte Akten ziehen nach.
    Personal::kontakte($personen);
    // Mitarbeiterkarte: am Sichtschutz vorgemerkte Stempel zuerst (mit ihrer Uhrzeit), dann die Anmeldung mit der eigenen Karte
    // (Pause beenden, erster Arbeitsbeginn des Tages). Ein Fehler hier darf keine Seite verhindern.
    $karteText = '';
    if (!str_starts_with($rel, '/assets/')) {
        try {
            if (method_exists($k, 'kartenStempel')) Zeiten::kartenStempel($k->kartenStempel());
            $auto = method_exists($k, 'karte') ? Zeiten::karteAnmeldung($k->karte(), $wer['login']) : null;
            if ($auto) $karteText = (string)$auto['text'] . ' (Mitarbeiterkarte)';
        } catch (\Throwable) {
            // Stempeln von selbst ist eine Zugabe; die Seite kommt trotzdem
        }
    }
    // Feiertage und Schließtage aus Praxis → Öffnungszeiten merken (schreibt nur bei Änderung oder am neuen Tag).
    if (in_array($rel, ['/urlaub', '/dienstplan', '/hinweise', '/einstellungen', '/'], true) || $rel === '') Urlaub::abgleich($k->verbindung('zeiten'));
    Besetzungsplan::nachziehen();   // Modul Kalender: am neuen Tag oder gleich nach seiner Einrichtung, sonst alle zehn Minuten
    Qualifikationen::nachziehen();
    // Schreibende Anfragen nur von dieser Seite (zusätzlich zur CSRF-Marke).
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);
    $gemerkt = static fn(): ?array => method_exists($k, 'nachrichtGemerkt') ? $k->nachrichtGemerkt(Speicher::$data . '/erinnerung-letzte.json') : null;

    $json = static function (array $d, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    if ($methode === 'GET' && in_array($rel, ['/', '', '/dienstplan', '/hinweise'], true)) Einspringen::abgleichen($k);
    if ($rel === '/hinweise') {
        if ($r['bewerbungen'] || $r['akte']) $einsammeln();
        // Für die Karte „Mein Überblick“ auf der Startseite der Basis (docs/MODUL-SCHNITTSTELLE.md); nur lesend.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if ($r['akte']) Ansicht::$melden = $gemerkt();
        // „stempel“: Stand der eigenen Zeiterfassung, damit die Basis nach der Anmeldung und beim Abmelden nachfragen kann.
        $json(array_filter(['hinweise' => Ansicht::hinweise(), 'stempel' => ZeitAnsicht::stempelInfo(Personal::zumLogin($wer['login'], Zeiten::heute()), $k->csrf(), $karteText)], fn($w) => $w !== null));
    }
    // ---- Stempeln aus der Nachfrage der Basis (nach der Anmeldung, beim Abmelden): nur Kommen und Gehen, nur für sich selbst ----
    if ($rel === '/stempeln') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        $marke = (string)($_SERVER['HTTP_X_PRAXISHERZ_STEMPEL'] ?? '');
        if ($fremd || $k->csrf() === '' || !hash_equals(ZeitAnsicht::marke($k->csrf()), $marke)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $d = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 200), true);
        $art = is_array($d) && in_array($d['art'] ?? '', ['kommt', 'geht', 'luecke'], true) ? $d['art'] : '';
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        if ($art === '' || !$ich || !$ich['aktiv']) $json(['error' => 'Stempeln nicht möglich.'], 422);
        try {
            // „17:00 stimmt“: genau der angezeigte Vorschlag, sonst nichts (Stempelluecken)
            if ($art === 'luecke') $json(['ok' => true, 'stand' => Zeiten::stand((int)$ich['id'])['stand'], 'text' => PraxisherzPersonal\Stempelluecken::bestaetigen($ich, is_string($d['schluessel'] ?? null) ? $d['schluessel'] : '', $wer, $r['zeiten'])]);
            $s = Zeiten::stempeln($ich, $art, $art === 'kommt' ? 'anmeldung' : 'abmeldung');
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'stand' => $s['stand'], 'text' => $s['text']]);
    }
    // ---- Arbeitszeitnachweis zum Drucken: der eigene oder, mit dem Recht „zeiten“, jeder ------------------------------------------
    if ($rel === '/nachweis') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $nr = isset($_GET['ma']) && is_string($_GET['ma']) && ctype_digit($_GET['ma']) ? (int)$_GET['ma'] : ($ich ? (int)$ich['id'] : 0);
        $eigen = $ich && $nr === (int)$ich['id'];
        if (!$r['zeiten'] && !$eigen) $k->verweigern();
        $m = Personal::mitarbeiter($nr);
        if (!$m) { http_response_code(404); echo 'Diese Akte gibt es nicht.'; exit; }
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo ZeitAnsicht::nachweis($m, Zeiten::monat($_GET['monat'] ?? null), $k->praxis()['name'], $eigen || $r['urlaub']);
        exit;
    }
    // ---- Tabelle fürs Lohnbüro (enthält bei Stundenlohn Beträge): nur mit dem Recht für Gehälter -------------------------------
    if ($rel === '/lohn.csv') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        if (!$r['gehalt']) $k->verweigern();
        $monat = Zeiten::monat($_GET['monat'] ?? null);
        header('Cache-Control: no-store');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="lohnbuero-' . $monat . '.csv"');
        echo Abschluss::lohnCsv($monat);
        exit;
    }
    // ---- Auswertung als Tabelle (CSV): eigene Zeiten oder, mit dem Recht „zeiten“, alle -------------------------------------
    if ($rel === '/zeiten-roh.csv' || $rel === '/zeiten-protokoll.csv') {
        // Rohbuchungen (Augenblick des Stempelns) bzw. Änderungsprotokoll eines Monats: die eigenen oder, mit dem Recht „zeiten“, alle.
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $nur = isset($_GET['ma']) && is_string($_GET['ma']) && ctype_digit($_GET['ma']) ? (int)$_GET['ma'] : null;
        if (!$r['zeiten'] && (!$ich || $nur !== (int)$ich['id'])) $k->verweigern();
        $monat = Zeiten::monat($_GET['monat'] ?? null);
        $roh = $rel === '/zeiten-roh.csv';
        header('Cache-Control: no-store');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . ($roh ? 'rohbuchungen-' : 'zeitprotokoll-') . $monat . '.csv"');
        echo $roh ? Zeiten::rohCsv($monat, $nur) : Zeiten::protokollCsv($monat, $nur);
        exit;
    }
    if ($rel === '/zeiten.csv') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $nur = isset($_GET['ma']) && is_string($_GET['ma']) && ctype_digit($_GET['ma']) ? (int)$_GET['ma'] : null;
        if (!$r['zeiten'] && (!$ich || $nur !== (int)$ich['id'])) $k->verweigern();
        $monat = Zeiten::monat($_GET['monat'] ?? null);
        header('Cache-Control: no-store');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="arbeitszeiten-' . $monat . '.csv"');
        echo Zeiten::csv($monat, $nur);
        exit;
    }

    // ---- Fortbildungsnachweis je Person zum Drucken: der eigene oder, mit dem Recht „fortbildungen“, jeder ----------------------
    if ($rel === '/fortbildungen-nachweis') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $nr = isset($_GET['ma']) && is_string($_GET['ma']) && ctype_digit($_GET['ma']) ? (int)$_GET['ma'] : ($ich ? (int)$ich['id'] : 0);
        if (!$r['fortbildungen'] && !($ich && $nr === (int)$ich['id'])) $k->verweigern();
        $m = Personal::mitarbeiter($nr);
        if (!$m) { http_response_code(404); echo 'Diese Akte gibt es nicht.'; exit; }
        $jahr = isset($_GET['jahr']) && is_string($_GET['jahr']) && preg_match('/^(19|20|21)\d\d$/D', $_GET['jahr']) ? (int)$_GET['jahr'] : (int)substr(Zeiten::heute(), 0, 4);
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::fortbildungsnachweis($m, $jahr, $k->praxis()['name']);
        exit;
    }
    // ---- Fortbildungsübersicht des Teams zum Drucken (Berufsgenossenschaft, KV): nur mit dem Recht „fortbildungen“ ---------------
    if ($rel === '/fortbildungen-druck') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        if (!$r['fortbildungen']) $k->verweigern();
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::fortbildungenDruck($k->praxis()['name']);
        exit;
    }
    // ---- Zeitplan der Ausbildung zum Drucken: der eigene oder, mit dem Recht „ausbildung“, jeder ------------------------------------
    if ($rel === '/ausbildung-druck') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $nr = isset($_GET['ma']) && is_string($_GET['ma']) && ctype_digit($_GET['ma']) ? (int)$_GET['ma'] : ($ich ? (int)$ich['id'] : 0);
        if (!$r['ausbildung'] && !($ich && $nr === (int)$ich['id'])) $k->verweigern();
        $m = Personal::mitarbeiter($nr, Zeiten::heute());
        if (!$m || $m['art'] !== 'azubi' || !Ausbildung::uebernommen()) { http_response_code(404); echo 'Für diese Person gibt es keinen Ausbildungsplan.'; exit; }
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo AusbildungAnsicht::druck($m, $k->praxis()['name']);
        exit;
    }
    // ---- Arbeitszeugnis: Druckseite des gespeicherten Entwurfs und Textvorschau aus den Klickvorlagen (nur Recht „akte“) ------------
    if ($rel === '/zeugnis') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        if (!$r['akte']) $k->verweigern();
        $m = isset($_GET['ma']) && is_string($_GET['ma']) && ctype_digit($_GET['ma']) ? Personal::mitarbeiter((int)$_GET['ma']) : null;
        $d = $m ? Zeugnis::laden((int)$m['id']) : null;
        if (!$m || !$d) { http_response_code(404); echo 'Kein gespeicherter Zeugnisentwurf. Bitte in der Akte unter „Zeugnis“ zuerst speichern.'; exit; }
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Zeugnis::seite($m, $d, $k->praxis()['name']);
        exit;
    }
    // ---- Verbandbuch: ein Eintrag zum Drucken – der eigene oder, mit dem Recht „verbandbuch“, jeder --------------------------------
    if ($rel === '/verbandbuch-druck') {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        try { $e = Verbandbuch::lesen(is_string($_GET['e'] ?? null) && ctype_digit($_GET['e']) ? (int)$_GET['e'] : 0, $wer, $r['verbandbuch']); }
        catch (InvalidArgumentException $x) { http_response_code(404); echo $x->getMessage(); exit; }
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo VerbandbuchAnsicht::druck($e, $k->praxis()['name']);
        exit;
    }
    if ($rel === '/zeugnis/vorschau') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['akte']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $d = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 20000), true);
        $m = is_array($d) && isset($d['ma']) && (is_int($d['ma']) || (is_string($d['ma']) && ctype_digit($d['ma']))) ? Personal::mitarbeiter((int)$d['ma']) : null;
        if (!$m) $json(['error' => 'Diese Akte gibt es nicht mehr.'], 422);
        try {
            $z = Zeugnis::pruefen(array_map(fn($w) => is_string($w) ? $w : '', array_filter($d, 'is_scalar')) + ['text' => ''], $m);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'text' => Zeugnis::text($m, $z, $z['fortbildungen'] ? Zeugnis::fortbildungen($m, $z) : [])]);
    }
    // ---- Dokumente der Akte: PDF roh hochladen (per fetch, nie als Formular) und öffnen; nur mit dem Recht „akte“ ------------
    // ---- Stempel-Terminal: Mitarbeiterkarte auf dem Kartenleser dieses PCs (die Basis hat sie geprüft und meldet sie im Kopf) ----
    if ($rel === '/terminal/karte') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['terminal']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $karte = $k->karte();
        if (!$karte) $json(['ok' => true, 'karte' => false]);
        try {
            $s = Zeiten::karte($karte);
        } catch (InvalidArgumentException $e) {
            $json(['ok' => true, 'karte' => true, 'neu' => true, 'art' => 'fehler', 'text' => $e->getMessage()]);
        }
        if (!$s['neu']) $json(['ok' => true, 'karte' => true, 'neu' => false]);
        $gruss = ['kommt' => 'Guten Tag, ', 'geht' => 'Auf Wiedersehen, ', 'weiter' => 'Willkommen zurück, '][$s['art']] ?? '';
        $json(['ok' => true, 'karte' => true, 'neu' => true, 'art' => $s['art'], 'titel' => $gruss . $s['name'], 'text' => $s['text']]);
    }
    if ($rel === '/hochladen') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        // Zu einem Fortbildungseintrag (?nachweis=) genügt das Recht „fortbildungen“, zu einem Gespräch (?gespraech=) das Recht „gespraeche“,
        // zu einer eigenen offenen Fortbildungsmeldung (?meldung=) die Person selbst; freie Dokumente der Akte brauchen „akte“.
        $nachweis = (int)($_GET['nachweis'] ?? 0);
        $gespraech = (int)($_GET['gespraech'] ?? 0);
        $meldung = (int)($_GET['meldung'] ?? 0);
        $ma = (int)($_GET['ma'] ?? 0);
        if (($bwId = (int)($_GET['bewerbung'] ?? 0)) > 0) {
            // Unterlagen zu einer Bewerbung (Lebenslauf, Zeugnisse)
            if (!$r['bewerbungen']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
            if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > Dokumente::MAX) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
            $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, Dokumente::MAX + 1);
            try {
                $name = rawurldecode((string)($_SERVER['HTTP_X_PERSONAL_DATEI'] ?? ''));
                Bewerbungen::dateiSpeichern($bwId, mb_check_encoding($name, 'UTF-8') ? $name : '', $roh);
                Bewerbungen::verlauf($bwId, 'Unterlagen abgelegt', $wer);
            } catch (InvalidArgumentException $e) {
                $json(['error' => $e->getMessage()], 422);
            }
            $json(['ok' => true]);
        }
        if (($lehr = (int)($_GET['lehr'] ?? 0)) > 0) {
            // Dokument zu einer Person der Lehrpraxis (Bewertungsbogen, Rechnung, unterschriebene Erklärung)
            if (!$r['akte']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
            if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > Dokumente::MAX) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
            $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, Dokumente::MAX + 1);
            try {
                $name = rawurldecode((string)($_SERVER['HTTP_X_PERSONAL_DATEI'] ?? ''));
                Lehrpraxis::dokumentSpeichern($lehr, (string)($_SERVER['HTTP_X_PERSONAL_KATEGORIE'] ?? ''), mb_check_encoding($name, 'UTF-8') ? $name : '', $roh, $wer);
            } catch (InvalidArgumentException $e) {
                $json(['error' => $e->getMessage()], 422);
            }
            $json(['ok' => true]);
        }
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $eigeneMeldung = $meldung > 0 && $ich && (int)$ich['id'] === $ma && ($g = Nachweise::meldung($meldung)) && $g['mitarbeiter'] === $ma && $g['status'] === 'offen';
        if ($gespraech > 0 ? !$r['gespraeche'] : (!$r['akte'] && !($nachweis > 0 && $r['fortbildungen']) && !$eigeneMeldung)) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > Dokumente::MAX) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, Dokumente::MAX + 1);
        try {
            $name = rawurldecode((string)($_SERVER['HTTP_X_PERSONAL_DATEI'] ?? ''));
            Dokumente::speichern($ma, (string)($_SERVER['HTTP_X_PERSONAL_KATEGORIE'] ?? ''), mb_check_encoding($name, 'UTF-8') ? $name : '', $roh, $wer, $nachweis, $gespraech, $eigeneMeldung ? $meldung : 0);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true]);
    }
    if (preg_match('#^/dokument/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        header('Cache-Control: no-store');
        $d = Dokumente::dokument((int)$m[1]);
        if (!$d) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }
        // Dokumente zu einem Fortbildungseintrag oder einer Meldung sehen auch das Recht „fortbildungen“ und die Person selbst; Gesprächsprotokolle
        // nur das Recht „gespraeche“ (auch nicht „akte“); alle anderen nur „akte“.
        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
        $eigen = ($d['nachweis'] > 0 || $d['meldung'] > 0) && $ich && (int)$ich['id'] === $d['mitarbeiter'];
        if ($d['kategorie'] === Dokumente::GESPRAECH ? !$r['gespraeche'] : (!$r['akte'] && !(($d['nachweis'] > 0 || $d['meldung'] > 0) && $r['fortbildungen']) && !$eigen)) $k->verweigern();
        Personal::merken($d['mitarbeiter'], $wer, 'Dokument „' . $d['titel'] . '“ geöffnet');
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9 ._-]/', '_', $d['titel']) . '.pdf"');
        header('Content-Length: ' . filesize($d['pfad']));
        readfile($d['pfad']);
        exit;
    }

    if (preg_match('#^/bewerbung-dokument/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        header('Cache-Control: no-store');
        if (!$r['bewerbungen']) $k->verweigern();
        $d = Bewerbungen::datei((int)$m[1]);
        if (!$d || !is_file($d['pfad'])) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9 ._-]/', '_', $d['titel']) . '.pdf"');
        header('Content-Length: ' . filesize($d['pfad']));
        readfile($d['pfad']);
        exit;
    }
    if (preg_match('#^/lehr-dokument/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        header('Cache-Control: no-store');
        if (!$r['akte']) $k->verweigern();
        $d = Lehrpraxis::dokument((int)$m[1]);
        if (!$d) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9 ._-]/', '_', $d['titel']) . '.pdf"');
        header('Content-Length: ' . filesize($d['pfad']));
        readfile($d['pfad']);
        exit;
    }

    if ($rel === '') $rel = '/';
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (!$r[Ansicht::SEITEN[$rel][3]]) $k->verweigern();

    $vbFehler = '';
    if ($rel === '/verbandbuch') {
        VerbandbuchAnsicht::$konten = $personen;
        VerbandbuchAnsicht::$orte = array_values(array_unique(array_column((method_exists($k, 'bereiche') ? $k->bereiche() : null)['liste'] ?? [], 'name')));
    }
    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $aktion = (string)($_POST['aktion'] ?? '');
        $hier = (string)($_SERVER['REQUEST_URI'] ?? $base . '/');
        $hier = str_starts_with($hier, $base . '/') ? $hier : $base . '/';
        $id = (int)($_POST['id'] ?? 0);
        $ma = (int)($_POST['ma'] ?? 0);
        $akte = static fn(int $wen, string $reiter): string => $base . '/team?id=' . $wen . '&reiter=' . $reiter;
        try {
            $hpu = $base . '/team?ansicht=homepage';
            // „Als Vorlage behalten“ im selben Formular: Name eingetragen oder Knopf gedrückt
            $behalten = static fn(string $gruppe): string => ($_POST['behalten'] ?? '') === '1' || trim(is_string($_POST['vorlage_name'] ?? null) ? $_POST['vorlage_name'] : '') !== ''
                ? ' Als Vorlage „' . Textvorlagen::behalten($gruppe, $_POST['vorlage_name'] ?? '', $_POST) . '“ behalten.' : '';
            $zahl = static fn(string $feld): int => is_string($_POST[$feld] ?? null) && ctype_digit($_POST[$feld]) ? (int)$_POST[$feld] : 0;
            $weg = static function (string $ziel, int $eintrag): never {
                [$z, $anker] = array_pad(explode('#', preg_replace('/([?&])(ok|fehler|s|info|si|weg|rueck)=[^&#]*&?/', '$1', $ziel) ?? $ziel, 2), 2, '');
                $z = rtrim($z, '?&');
                $GLOBALS['pe_ort'] = $ort = $z . (str_contains($z, '?') ? '&' : '?') . 'weg=' . $eintrag;
                header('Location: ' . $ort, true, 303);
                exit;
            };
            $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
            switch ($aktion) {
                case 'stempeln':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich || !$ich['aktiv']) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    $art = (string)($_POST['art'] ?? '');
                    if (!in_array($art, ['kommt', 'geht', 'pause', 'weiter'], true)) throw new InvalidArgumentException('Unbekannte Aktion.');
                    pe_weiter($base . '/#uhr', '', '', Zeiten::stempeln($ich, $art)['text']);
                case 'zeit-luecke':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich || !$ich['aktiv']) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    pe_weiter($base . '/#luecken', '', '', PraxisherzPersonal\Stempelluecken::bestaetigen($ich, is_string($_POST['schluessel'] ?? null) ? $_POST['schluessel'] : '', $wer, $r['zeiten']));
                case 'zeit-aendern':
                case 'zeit-nachtragen':
                case 'zeit-loeschen':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    $eigene = $ich ? (int)$ich['id'] : 0;
                    $zurueck = preg_replace('/([?&])(z|nachtrag)=[^&#]*&?/', '$1', $hier) ?? $hier;
                    try {
                        $tag = $aktion === 'zeit-nachtragen' ? (is_string($_POST['tag'] ?? null) ? $_POST['tag'] : '') : (string)(Zeiten::eintrag($id)['tag'] ?? '');
                        // Eigene Zeit: Auch mit dem Recht „zeiten“ gilt die Korrektur nur wie bei allen anderen – sonst gibt eine zweite Person frei.
                        $vier = $r['zeiten'] && Zeiten::zweitePerson($aktion === 'zeit-nachtragen' ? $ma : (int)(Zeiten::eintrag($id)['mitarbeiter'] ?? 0), $eigene);
                        $lt = $r['zeiten'] && !$vier;
                        if (!$lt && !Zeiten::ohneAntrag($tag)) {
                            Zeiten::beantragen(substr($aktion, 5), $id, $_POST, $wer, $aktion === 'zeit-nachtragen' && $ma !== $eigene ? 0 : $eigene, $vier);
                            pe_weiter(rtrim($zurueck, '?&') . '#zeiten', 'zeit-antrag');
                        }
                        if ($aktion === 'zeit-aendern') Zeiten::aendern($id, $_POST, $wer, $lt, $eigene);
                        elseif ($aktion === 'zeit-nachtragen') Zeiten::nachtragen($ma, $_POST, $wer, $lt, $eigene);
                        else Zeiten::loeschen($id, $_POST['grund'] ?? '', $wer, $lt, $eigene);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($hier, '', $e->getMessage());
                    }
                    pe_weiter(rtrim($zurueck, '?&') . '#zeiten', ['zeit-aendern' => 'zeit', 'zeit-nachtragen' => 'zeit-neu', 'zeit-loeschen' => 'zeit-weg'][$aktion]);
                case 'zeit-antrag-zurueck':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    Zeiten::antragZurueck($id, $ich ? (int)$ich['id'] : 0);
                    pe_weiter($hier, 'zeit-antrag-zurueck');
                case 'zeit-antrag-entscheiden':
                    $darf($r['zeiten']);
                    $ja = ($_POST['ja'] ?? '') === '1';
                    Zeiten::antragEntscheiden($id, $ja, $wer, $_POST['bemerkung'] ?? '');
                    pe_weiter($hier, $ja ? 'zeit-antrag-ja' : 'zeit-antrag-nein');
                case 'zeit-akte':
                    $darf($r['zeiten']);
                    Zeiten::teilnahme($ma, ($_POST['zeit'] ?? '') === '1', $wer);
                    if (isset($_POST['zeitmodell'])) Zeiten::zuordnen($ma, $_POST['zeitmodell'], $wer);
                    if (isset($_POST['schutz_von']) || isset($_POST['schutz_bis'])) Zeiten::schutzSetzen($ma, $_POST['schutz_von'] ?? '', $_POST['schutz_bis'] ?? '', $wer);
                    if (($_POST['chip_weg'] ?? '') === '1') Zeiten::chipSetzen($ma, '', $wer);
                    elseif (is_string($_POST['chip'] ?? null) && trim($_POST['chip']) !== '') Zeiten::chipSetzen($ma, $_POST['chip'], $wer);
                    pe_weiter($akte($ma, 'zeiten'), 'zeit-akte');
                case 'zeitmodell':
                    $darf($r['zeiten']);
                    try { Zeiten::modellSpeichern($id, $_POST); } catch (InvalidArgumentException $e) { pe_weiter($base . '/einstellungen?zm=' . $id . '#zeitmodelle', '', $e->getMessage()); }
                    pe_weiter($base . '/einstellungen#zeitmodelle', 'zeitmodell');
                case 'zeitmodell-loeschen':
                    $darf($r['zeiten']);
                    Zeiten::modellLoeschen($id);
                    pe_weiter($base . '/einstellungen#zeitmodelle', 'zeitmodell-weg');
                case 'zeitmodell-vorgabe':
                    $darf($r['zeiten']);
                    Zeiten::vorgabeSetzen($_POST['zeit_modell'] ?? '0');
                    pe_weiter($base . '/einstellungen#zeitmodelle', 'zeitmodell-vorgabe');
                case 'ueberstunden':
                case 'ueberstunden-nicht':
                case 'ueberstunden-weg':
                    $darf($r['zeiten']);
                    try {
                        if ($aktion !== 'ueberstunden-weg') {
                            $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                            Zeiten::ausserhalbEntscheiden($ma, $_POST['tag'] ?? '', $wer, $ich ? (int)$ich['id'] : 0, $aktion === 'ueberstunden', $_POST['grund'] ?? '');
                        } else Zeiten::freigabeZurueck($ma, $_POST['tag'] ?? '', $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($hier, '', $e->getMessage());
                    }
                    pe_weiter($hier, $aktion);
                case 'zeit-speichern':
                    $darf($r['zeiten']);
                    try { Zeiten::einstellungenSpeichern($_POST); } catch (InvalidArgumentException $e) { pe_weiter($base . '/einstellungen#zeit', '', $e->getMessage()); }
                    pe_weiter($base . '/einstellungen#zeit', 'zeit-einst');
                case 'zeit-aufbewahren':
                    $darf($r['zeiten']);
                    Zeiten::aufbewahrenSpeichern($_POST);
                    pe_weiter($base . '/einstellungen#aufbewahrung', 'art');
                case 'monat-bestaetigen':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    Abschluss::bestaetigen($ich, $_POST['monat'] ?? '', $wer);
                    pe_weiter($hier, 'monat-bestaetigt');
                case 'monat-abschliessen':
                    $darf($r['zeiten']);
                    Abschluss::abschliessen($ma, $_POST['monat'] ?? '', $wer);
                    pe_weiter($hier, 'monat-zu');
                case 'monat-alle':
                    $darf($r['zeiten']);
                    [$n, $rest] = Abschluss::alle($_POST['monat'] ?? '', $wer);
                    pe_weiter($hier, '', '', $n . ($n === 1 ? ' Monat' : ' Monate') . ' abgeschlossen' . ($rest > 0 ? ', ' . $rest . ' noch offen (dort fehlt etwas).' : '.'));
                case 'monat-oeffnen':
                    $darf($r['zeiten']);
                    Abschluss::oeffnen($ma, $_POST['monat'] ?? '', $wer);
                    pe_weiter($hier, 'monat-offen');
                case 'krank-au':
                    $darf($r['urlaub']);
                    Urlaub::auSetzen($id, $_POST['au'] ?? '');
                    pe_weiter($hier, 'krank-au');
                case 'chip':
                    $darf($r['terminal']);
                    $s = Zeiten::chip($_POST['chip'] ?? '');
                    pe_weiter($base . '/terminal', '', '', ($s['art'] === 'kommt' ? 'Guten Tag, ' : ($s['art'] === 'geht' ? 'Auf Wiedersehen, ' : '')) . $s['name'] . ($s['art'] === 'weiter' ? ': ' : '. ') . $s['text']);
                case 'ma-speichern':
                    $darf($r['akte']);
                    $neu = Personal::speichern($id, $_POST, array_column($personen, 'login'), $wer, (bool)$r['gehalt']);
                    pe_weiter($akte($neu, $id > 0 ? 'stamm' : ($r['gehalt'] ? 'vertrag' : 'stamm')), $id > 0 ? 'akte' : 'akte-neu');
                case 'qualifikation-speichern':
                    $darf($r['akte']);
                    Qualifikationen::speichern($ma, $_POST, $wer);
                    pe_weiter($akte($ma, 'stamm') . '#qualifikationen', 'qualifikation');
                case 'ma-loeschen':
                    $darf($r['akte']);
                    if (($_POST['sicher'] ?? '') !== '1') throw new InvalidArgumentException('Bitte den Haken zum Löschen setzen.');
                    Personal::loeschen($id);
                    pe_weiter($base . '/team', 'akte-weg');
                case 'vertrag-speichern':
                    $darf($r['gehalt']);
                    try {
                        Personal::vertragSpeichern($ma, $id, $_POST, $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'vertrag') . ($id > 0 ? '&stand=' . $id : ''), '', $e->getMessage());
                    }
                    pe_weiter($akte($ma, 'vertrag'), 'vertrag');
                case 'vertrag-loeschen':
                    $darf($r['gehalt']);
                    pe_weiter($akte(Personal::vertragLoeschen($id, $wer), 'vertrag'), 'vertrag-weg');
                case 'gespraech-speichern':
                    $darf($r['gespraeche']);
                    try {
                        Gespraeche::speichern($ma, $id, $_POST, $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'gespraeche') . ($id > 0 ? '&g=' . $id : '&vorlage=' . (isset(Gespraeche::VORLAGEN[(string)($_POST['art'] ?? '')]) ? (string)$_POST['art'] : 'wahl')), '', $e->getMessage());
                    }
                    pe_weiter($akte($ma, 'gespraeche'), 'gespraech');
                case 'gespraech-loeschen':
                    $darf($r['gespraeche']);
                    pe_weiter($akte(Gespraeche::loeschen($id, $wer), 'gespraeche'), 'gespraech-weg');
                case 'nachweis-eintragen':
                    $darf($r['fortbildungen']);
                    $neu = Nachweise::eintragen($ma, $_POST, $wer);
                    pe_weiter($akte($ma, 'fortbildungen') . '&neu=' . $neu . '#neu', 'nachweis');
                case 'nachweis-aendern':
                    $darf($r['fortbildungen']);
                    try {
                        $mid = Nachweise::aendern($id, $_POST, $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'fortbildungen') . '&nw=' . $id . '#nw', '', $e->getMessage());
                    }
                    pe_weiter($akte($mid, 'fortbildungen'), 'nachweis-geaendert');
                case 'fortbildung-soll':
                    $darf($r['fortbildungen']);
                    Nachweise::sollSpeichern($_POST['soll'] ?? '');
                    pe_weiter($base . '/einstellungen#arten', 'fortbildung-soll');
                case 'nachweis-loeschen':
                    $darf($r['fortbildungen']);
                    pe_weiter($akte(Nachweise::loeschen($id, $wer), 'fortbildungen'), 'nachweis-weg');
                case 'nachweis-alle':
                    // Dieselbe Teilnahme für mehrere Personen (Unterweisung am Teamtag); Team → Fortbildungen
                    $darf($r['fortbildungen']);
                    $ziel = $base . '/team?ansicht=fortbildungen';
                    try {
                        $n = Nachweise::fuerAlle(is_array($_POST['ma'] ?? null) ? $_POST['ma'] : [], $_POST, $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($ziel . '&art=' . (int)($_POST['art'] ?? 0) . '#alle', '', $e->getMessage());
                    }
                    pe_weiter($ziel, '', '', $n === 1 ? 'Für eine Person eingetragen.' : 'Für ' . $n . ' Personen eingetragen.');
                case 'nachweis-melden':
                    // Die Person meldet eine besuchte Fortbildung selbst; gilt erst nach Bestätigung (Recht fortbildungen)
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich || !$ich['aktiv']) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    try {
                        $neu = Nachweise::melden($ich, $_POST);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($base . '/#melden', '', $e->getMessage());
                    }
                    pe_weiter($base . '/?meldung=' . $neu . '#melden', 'meldung');
                case 'meldung-zurueck':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    Nachweise::meldungZurueck($id, $ich ? (int)$ich['id'] : 0);
                    pe_weiter($base . '/#melden', 'meldung-zurueck');
                case 'meldung-entscheiden':
                    $darf($r['fortbildungen']);
                    $ja = ($_POST['ja'] ?? '') === '1';
                    try {
                        Nachweise::meldungEntscheiden($id, $ja, $_POST['antwort'] ?? '', $wer, $_POST['kosten'] ?? '');
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($hier, '', $e->getMessage());
                    }
                    pe_weiter($hier, $ja ? 'meldung-ja' : 'meldung-nein');
                case 'dokument-aendern':
                    $darf($r['akte']);
                    try {
                        $mid = Dokumente::aendern($id, $_POST['titel'] ?? '', $_POST['kategorie'] ?? '', $wer, isset($_POST['nachweis']) ? (int)$_POST['nachweis'] : null);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'dokumente') . '&dok=' . $id, '', $e->getMessage());
                    }
                    pe_weiter($akte($mid, 'dokumente'), 'dok-geaendert');
                case 'dokument-loeschen':
                    $darf($r['akte']);
                    pe_weiter($akte(Dokumente::loeschen($id, $wer), 'dokumente'), 'dok-weg');
                // ---- Weitere Anträge: Arbeitskleidung, Fahrtkosten, Arzttermin ----
                case 'antrag-stellen':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich || !$ich['aktiv']) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    Antraege::stellen($ich, $_POST);
                    pe_weiter($base . '/urlaub?ansicht=sonst', 'antrag');
                case 'antrag-zurueck':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    Antraege::zurueckziehen($id, $ich ? (int)$ich['id'] : 0);
                    pe_weiter($base . '/urlaub?ansicht=sonst', 'antrag-zurueck');
                case 'antrag-entscheiden':
                    $darf($r['urlaub']);
                    Antraege::entscheiden($id, ($_POST['ja'] ?? '') === '1', $_POST['antwort'] ?? '', $wer);
                    pe_weiter($base . '/urlaub?ansicht=sonst', ($_POST['ja'] ?? '') === '1' ? 'antrag-ja' : 'antrag-nein');
                // ---- Ausbildungsweg ----
                case 'ausbildung-stufe':
                case 'ausbildung-zurueck':
                    $darf($r['ausbildung']);
                    $neu = $aktion === 'ausbildung-stufe';
                    $gut = $neu ? Ausbildung::abzeichnen($ma, $zahl('k'), $zahl('war'), $wer) : Ausbildung::zuruecknehmen($ma, $zahl('k'), $zahl('war'), $wer);
                    pe_weiter($hier, $gut ? ($neu ? 'ausb-stufe' : 'ausb-zurueck') : 'ausb-schon');
                case 'ausbildung-uebernehmen':
                    $darf($r['ausbildung']);
                    Ausbildung::uebernehmen();
                    pe_weiter($base . '/team?ansicht=ausbildung', 'ausb-plan');
                case 'ausbildung-bereich':
                    $darf($r['ausbildung']);
                    pe_weiter($base . '/team?ansicht=ausbildung&plan=1&b=' . Ausbildung::bereichSpeichern($id, $_POST), 'ausb-bereich');
                case 'ausbildung-bereich-weg':
                    $darf($r['ausbildung']);
                    Ausbildung::bereichLoeschen($id);
                    pe_weiter($base . '/team?ansicht=ausbildung&plan=1', 'ausb-bereich-weg');
                case 'ausbildung-beginn':
                    $darf($r['ausbildung']);
                    Ausbildung::beginnSetzen($ma, $_POST['ab'] ?? '');
                    pe_weiter($hier, 'ausb-beginn');
                case 'urlaub-antrag':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if ($r['urlaub'] && isset($_POST['ma']) && $ma < 1) throw new InvalidArgumentException('Bitte wählen Sie, für wen Sie eintragen.');
                    $n = 0;
                    $fuer = $r['urlaub'] && $ma > 0 ? Personal::mitarbeiter($ma, Zeiten::heute()) : $ich;
                    if (!$fuer) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    // Die Praxisleitung trägt ein (gilt sofort); den eigenen Urlaub beantragt auch sie, wenn jemand anderes genehmigen kann – hier gilt er sofort.
                    $aid = Urlaub::beantragen($fuer, $_POST, $wer, $r['urlaub']);
                    // Sofort gültige ganztägige Abwesenheit: künftige Dienste dieser Tage fallen aus dem Dienstplan.
                    if ($r['urlaub'] && ($neu = Urlaub::eintrag($aid)) && $neu['status'] === 'genehmigt' && $neu['halb'] === '') $n = Dienst::abwesenheit((int)$fuer['id'], (string)$neu['von'], (string)$neu['bis'], $aid);
                    if (!$r['urlaub'] && Urlaub::einstellung('urlaub_mail') === '1' && ($an = Fristen::mailAdressen()) && $k->nachrichtenBereit()['mail']) {
                        $a = Urlaub::eintrag($aid);
                        try {
                            $k->mailSenden(array_slice($an, 0, 5), 'Praxisherz: neuer Antrag von ' . $fuer['name'], $fuer['name'] . ' beantragt ' . Urlaub::ARTEN[$a['art']] . ' ' . Urlaub::spanne($a['von'], $a['bis'])
                                . ' (' . Urlaub::tageText(Urlaub::tageVon($fuer, $a)) . ").\n\nGenehmigen oder ablehnen: Personal → Urlaub → Anträge.\n");
                        } catch (Throwable) {
                            // Der Antrag steht; die Praxisleitung sieht ihn auch ohne E-Mail (Zähler und Hinweis).
                        }
                    }
                    // Weggefallene Dienste: die Seite nennt sie, mit Link zu den Lücken und „Rückgängig“ (weg = Kennung der Abwesenheit)
                    if ($n > 0) {
                        // Aus dem Dienstplan heraus: gleich daneben die frei gewordenen Dienste untereinander, mit Vorschlägen
                        if ($rel === '/dienstplan' && $r['dienstplan']) $hier = $base . '/dienstplan?' . http_build_query(['woche' => Zeiten::montag((string)Urlaub::eintrag($aid)['von']), 'ausfall' => $aid]);
                        $weg($hier, $aid);
                    }
                    pe_weiter($hier, $r['urlaub'] ? 'urlaub-ein' : 'urlaub-antrag');
                case 'urlaub-entscheiden':
                    $darf($r['urlaub']);
                    $ja = ($_POST['ja'] ?? '') === '1';
                    $e = Urlaub::entscheiden($id, $ja, $_POST['antwort'] ?? '', $wer);
                    if ($ja && $e['halb'] === '' && Dienst::abwesenheit((int)$e['mitarbeiter'], (string)$e['von'], (string)$e['bis'], $id, true) > 0) $weg($hier, $id);
                    pe_weiter($hier, $ja ? 'urlaub-ja' : 'urlaub-nein');
                case 'urlaub-kenntnis':
                    // Hinweis „Resturlaub verfällt“: die Person bestätigt selbst; mit ma vermerkt die Praxisleitung die Übergabe
                    if ($ma > 0) {
                        $darf($r['urlaub']);
                        $fuer = Personal::mitarbeiter($ma, Zeiten::heute());
                        if (!$fuer) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
                        Urlaub::kenntnisBestaetigen($fuer, $wer, true);
                        pe_weiter($hier, 'urlaub-kenntnis-l');
                    }
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    Urlaub::kenntnisBestaetigen($ich, $wer);
                    pe_weiter($hier, 'urlaub-kenntnis');
                case 'urlaub-zurueck':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    Urlaub::zurueckziehen($id, $ich ? (int)$ich['id'] : 0, $wer);
                    pe_weiter($hier, 'urlaub-zurueck');
                case 'urlaub-loeschen':
                    $darf($r['urlaub']);
                    Urlaub::loeschen($id, $wer);
                    if (($n = Dienst::zurueckholen($id)) > 0) pe_weiter($hier, '', '', 'Gestrichen. ' . ($n === 1 ? 'Der weggefallene Dienst steht' : 'Die ' . $n . ' weggefallenen Dienste stehen') . ' wieder im Plan.');
                    pe_weiter($hier, 'urlaub-weg');
                case 'urlaub-ruecknahme':
                    $darf($r['urlaub']);
                    $n = Urlaub::zuruecknehmen($id, $wer);
                    pe_weiter($hier, '', '', 'Zurückgenommen. ' . ($n === 1 ? 'Der Dienst steht' : $n . ' Dienste stehen') . ' wieder im Plan.');
                case 'dienst-speichern':
                    $darf($r['dienstplan']);
                    $fuer = Personal::mitarbeiter($ma, Zeiten::heute());
                    if (!$fuer) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
                    $tag = $id > 0 ? (string)(Dienst::dienst($id)['datum'] ?? '') : (is_string($_POST['datum'] ?? null) ? $_POST['datum'] : '');
                    $k1 = Umplanen::merken([[(int)$fuer['id'], $tag]], $wer['login'], static function () use ($id, $fuer, $tag): string {
                        Dienst::speichern($id, $fuer, $_POST);
                        return DienstAnsicht::wer($fuer, $tag) . ($id > 0 ? 'Dienst geändert.' : 'Dienst eingetragen.');
                    });
                    pe_weiter($hier, 'dienst', '', '', $k1);
                case 'dienst-schicht':
                    // Ein Klick auf eine Schicht: neu eintragen (id 0) oder den Dienst darauf umstellen
                    $darf($r['dienstplan']);
                    $d = $id > 0 ? Dienst::dienst($id) : null;
                    $fuer = Personal::mitarbeiter($d ? (int)$d['mitarbeiter'] : $ma, Zeiten::heute());
                    if (!$fuer || ($id > 0 && !$d)) throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
                    $tag = $d ? (string)$d['datum'] : (is_string($_POST['datum'] ?? null) ? $_POST['datum'] : '');
                    $k1 = Umplanen::merken([[(int)$fuer['id'], $tag]], $wer['login'], static function () use ($id, $fuer, $tag, $zahl): string {
                        Dienst::schichtWaehlen($id, $fuer, $tag, $zahl('schicht'));
                        return DienstAnsicht::wer($fuer, $tag) . Dienst::schicht($zahl('schicht'))['name'] . ' eingetragen.';
                    });
                    pe_weiter($hier, 'dienst', '', '', $k1);
                case 'dienst-platz':
                    $darf($r['dienstplan']);
                    $d = Dienst::dienst($id);
                    $fuer = $d ? Personal::mitarbeiter((int)$d['mitarbeiter'], Zeiten::heute()) : null;
                    if (!$fuer) throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
                    $k1 = Umplanen::merken([[(int)$fuer['id'], (string)$d['datum']]], $wer['login'], static function () use ($id, $fuer, $d): string {
                        Dienst::platzWaehlen($id, $_POST['platz'] ?? '');
                        return DienstAnsicht::wer($fuer, (string)$d['datum']) . 'Arbeitsplatz geändert.';
                    });
                    pe_weiter($hier, 'dienst', '', '', $k1);
                case 'dienst-loeschen':
                    $darf($r['dienstplan']);
                    $d = Dienst::dienst($id);
                    $fuer = $d ? Personal::mitarbeiter((int)$d['mitarbeiter'], Zeiten::heute()) : null;
                    if (!$fuer) pe_weiter($hier, 'dienst-weg');
                    $k1 = Umplanen::merken([[(int)$fuer['id'], (string)$d['datum']]], $wer['login'], static function () use ($id, $fuer, $d): string {
                        Dienst::loeschen($id);
                        return DienstAnsicht::wer($fuer, (string)$d['datum']) . 'Dienst entfernt.';
                    });
                    pe_weiter($hier, 'dienst-weg', '', '', $k1);
                case 'dienst-bewegen':
                    // Ziehen oder „Verschieben“: ohne Rückfrage nur in ein freies Feld ohne Warnung; sonst fragt die Seite nach (?zug=…&zma=…&ztag=…).
                    $darf($r['dienstplan']);
                    $ztag = is_string($_POST['ztag'] ?? null) ? $_POST['ztag'] : '';
                    $zma = $zahl('zma');
                    $plan = Umplanen::plan($id, $zma, $ztag);
                    $basis = $base . '/dienstplan?' . http_build_query(array_filter(['gruppe' => is_string($_GET['gruppe'] ?? null) ? $_GET['gruppe'] : '', 'woche' => Zeiten::montag($ztag)]));
                    $ok = null;
                    $k1 = Umplanen::merken([[(int)$plan['von']['id'], (string)$plan['dienst']['datum']], [$zma, $ztag]], $wer['login'], static function () use (&$ok, $id, $zma, $ztag, $plan): string {
                        $weise = in_array($_POST['weise'] ?? '', ['dazu', 'tauschen'], true) ? (string)$_POST['weise'] : '';
                        $ok = Umplanen::bewegen($id, $zma, $ztag, $weise, is_string($_POST['gesehen'] ?? null) ? $_POST['gesehen'] : '');
                        // Hat inzwischen jemand den Dienst selbst umgelegt, gilt die Ansicht nicht mehr (und „Rückgängig“ kennte sein Feld nicht)
                        if ($ok && [(int)$ok['plan']['von']['id'], (string)$ok['plan']['dienst']['datum']] !== [(int)$plan['von']['id'], (string)$plan['dienst']['datum']]) throw new InvalidArgumentException('Der Dienst wurde gerade von jemand anderem umgelegt. Bitte neu wählen.');
                        return $ok ? DienstAnsicht::zugText($plan, $weise === 'tauschen') : '';
                    });
                    if (!$ok) pe_weiter($basis . '&' . http_build_query(['zug' => $id, 'zma' => $zma, 'ztag' => $ztag]) . '#dp-tag');
                    pe_weiter($basis . '&' . http_build_query(['ma' => $zma, 'tag' => $ztag]), 'dienst', '', '', $k1);
                case 'dienst-einspringen':
                    // Vorschlag zu einer Lücke übernehmen
                    $darf($r['dienstplan']);
                    $key = is_string($_POST['luecke'] ?? null) ? $_POST['luecke'] : '';
                    $l = Luecken::eine($key);
                    if (!$l) throw new InvalidArgumentException('Diese Lücke ist schon besetzt oder gibt es nicht mehr.');
                    $k1 = Umplanen::merken([[$ma, $l['tag']]], $wer['login'], static function () use ($key, $ma, $zahl): string {
                        [$l, $v] = Luecken::fuellen($key, $zahl('schicht'), is_string($_POST['weg'] ?? null) ? $_POST['weg'] : '', $ma, $zahl('dienst'));
                        return DienstAnsicht::wer(['name' => $v['name']], $l['tag']) . ['neu' => $l['name'] . ' eingeteilt.', 'laenger' => 'Dienst verlängert.', 'platz' => 'umgesetzt nach ' . $l['name'] . '.'][$v['weg']];
                    });
                    pe_weiter($hier, 'dienst', '', '', $k1);
                case 'einspringen-fragen':
                    // Geht nach außen: nur eingeschaltet, nur auf Knopfdruck, nur an die eigene Nummer oder Adresse der Person
                    $darf($r['dienstplan']);
                    $a = Einspringen::fragen($k, is_string($_POST['luecke'] ?? null) ? $_POST['luecke'] : '', $zahl('schicht'), is_string($_POST['weg'] ?? null) ? $_POST['weg'] : '', $ma, $zahl('dienst'), $wer);
                    pe_weiter($hier . '#dp-tag', '', '', $a['name'] . ' wird per ' . ($a['per'] === 'sms' ? 'SMS' : 'E-Mail') . ' gefragt.');
                case 'einspringen-zurueck':
                    $darf($r['dienstplan']);
                    Einspringen::zurueckziehen(is_string($_POST['frage'] ?? null) ? $_POST['frage'] : '');
                    pe_weiter($hier . '#dp-tag', '', '', 'Anfrage zurückgezogen.');
                case 'einspringen-antwort':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    $ja = ($_POST['ja'] ?? '') === '1';
                    Einspringen::antworten(is_string($_POST['frage'] ?? null) ? $_POST['frage'] : '', (int)$ich['id'], $ja);
                    pe_weiter($hier, '', '', $ja ? 'Danke! Die Praxisleitung sieht Ihre Zusage.' : 'Danke für die Antwort.');
                case 'einspringen-einst':
                    $darf($r['dienstplan']);
                    Einspringen::einstellen($_POST['art'] ?? null);
                    pe_weiter($base . '/einstellungen#einspringen', 'art');
                case 'dienst-lassen':
                    $darf($r['dienstplan']);
                    $k1 = Umplanen::merken([], $wer['login'], static function (): string {
                        $l = Luecken::lassen(is_string($_POST['luecke'] ?? null) ? $_POST['luecke'] : '');
                        return DienstAnsicht::wer(['name' => $l['name']], $l['tag']) . 'bleibt so.';
                    });
                    pe_weiter($hier, 'dienst', '', '', $k1);
                case 'dienst-rueck':
                    $darf($r['dienstplan']);
                    Umplanen::zurueck(is_string($_POST['rueck'] ?? null) ? $_POST['rueck'] : '', $wer['login']);
                    pe_weiter($hier, '', '', 'Zurückgenommen.');
                case 'dienst-luecken':
                    $darf($r['dienstplan']);
                    Luecken::meldungSpeichern($_POST['platz'] ?? null);
                    pe_weiter($base . '/einstellungen#dienst-luecken', 'art');
                case 'praxisurlaub-gesehen':
                    $darf($r['dienstplan']);
                    Speicher::einstellen('praxisurlaub_dienste', '');
                    pe_weiter($hier, '');
                case 'dienst-veroeffentlichen':
                    $darf($r['dienstplan']);
                    Dienst::veroeffentlichen(Dienst::woche($_POST['woche'] ?? null), $wer);
                    pe_weiter($hier, 'dienst-offen');
                case 'dienst-entwurf':
                    $darf($r['dienstplan']);
                    Dienst::zurueckziehen(Dienst::woche($_POST['woche'] ?? null));
                    pe_weiter($hier, 'dienst-entwurf');
                case 'dienst-kopieren':
                case 'dienst-vorlage':
                    $darf($r['dienstplan']);
                    $n = $aktion === 'dienst-kopieren' ? Dienst::vorwocheKopieren(Dienst::woche($_POST['woche'] ?? null)) : Dienst::vorlageAnwenden(Dienst::woche($_POST['woche'] ?? null), $zahl('vorlage'), $zahl('start'), isset($_POST['anzahl']) ? $zahl('anzahl') : 1);
                    pe_weiter($hier, '', '', Dienst::uebernommenText($n));
                case 'dienst-vorlage-speichern':
                    $darf($r['dienstplan']);
                    // „<Muster>:<Woche>“ = diese Woche des Wechsels ersetzen oder anhängen; 0 = neues Muster.
                    $teile = preg_match('/^(\d{1,9}):(\d{1,2})$/', is_string($_POST['vorlage'] ?? null) ? $_POST['vorlage'] : '', $t) ? [(int)$t[1], (int)$t[2]] : [$zahl('vorlage'), 1];
                    Dienst::vorlageSpeichern(Dienst::woche($_POST['woche'] ?? null), $teile[0], $_POST['name'] ?? '', $teile[1]);
                    pe_weiter($hier, 'dienst-muster');
                case 'dienst-vorlage-loeschen':
                    $darf($r['dienstplan']);
                    Dienst::vorlageLoeschen($id);
                    pe_weiter($base . '/einstellungen#musterwochen', 'dienst-muster-weg');
                case 'dienst-vorlage-kuerzen':
                    $darf($r['dienstplan']);
                    Dienst::vorlageKuerzen($id);
                    pe_weiter($base . '/einstellungen#musterwochen', 'dienst-muster-kurz');
                case 'dienst-standard':
                    $darf($r['dienstplan']);
                    Dienst::standardSetzen($zahl('vorlage'), $zahl('woche'));
                    pe_weiter($base . '/einstellungen#musterwochen', $zahl('vorlage') > 0 ? 'dienst-standard' : 'dienst-standard-aus');
                case 'schicht-speichern':
                    $darf($r['dienstplan']);
                    Dienst::schichtSpeichern($id, $_POST);
                    pe_weiter($base . '/einstellungen#dienstplan', 'schicht');
                case 'schicht-loeschen':
                    $darf($r['dienstplan']);
                    Dienst::schichtLoeschen($id);
                    pe_weiter($base . '/einstellungen#dienstplan', 'schicht-weg');
                case 'tausch-anbieten':
                case 'tausch-uebernehmen':
                case 'tausch-zurueck':
                    $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                    if (!$ich) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
                    if ($aktion === 'tausch-anbieten') Dienst::anbieten(is_string($_POST['dienst'] ?? null) && ctype_digit($_POST['dienst']) ? (int)$_POST['dienst'] : 0, $ich, $_POST['notiz'] ?? '');
                    elseif ($aktion === 'tausch-uebernehmen') Dienst::uebernehmen($id, $ich);
                    else Dienst::tauschZurueck($id, $ich);
                    pe_weiter($hier, ['tausch-anbieten' => 'tausch-an', 'tausch-uebernehmen' => 'tausch-nimmt', 'tausch-zurueck' => 'tausch-zurueck'][$aktion]);
                case 'tausch-entscheiden':
                    $darf($r['dienstplan']);
                    $ja = ($_POST['ja'] ?? '') === '1';
                    Dienst::tauschEntscheiden($id, $ja, $wer);
                    pe_weiter($hier, $ja ? 'tausch-ja' : 'tausch-nein');
                case 'urlaub-jahr':
                    $darf($r['urlaub']);
                    Urlaub::jahrSpeichern($ma, (int)($_POST['jahr'] ?? 0), $_POST, $wer);
                    pe_weiter($hier, 'urlaub-jahr');
                case 'konto-buchen':
                    $darf($r['urlaub']);
                    Konto::buchen($ma, $_POST, $wer);
                    pe_weiter($hier, 'konto');
                case 'konto-buchung-loeschen':
                    $darf($r['urlaub']);
                    Konto::buchungLoeschen($id, $wer);
                    pe_weiter($hier, 'konto-weg');
                case 'urlaub-einst':
                    $darf($r['urlaub']);
                    Urlaub::einstellungenSpeichern($_POST);
                    pe_weiter($base . '/einstellungen#urlaub', 'urlaub-einst');
                case 'urlaub-mindest':
                    $darf($r['urlaub']);
                    Urlaub::mindestSpeichern($_POST);
                    pe_weiter($base . '/einstellungen#mindestbesetzung', 'art');
                case 'konto-ab':
                    $darf($r['urlaub']);
                    Konto::abSpeichern($_POST);
                    pe_weiter($base . '/einstellungen#stundenkonto', 'art');
                case 'sperre-neu':
                    $darf($r['urlaub']);
                    Urlaub::sperreSpeichern($_POST, $wer);
                    pe_weiter($base . '/einstellungen#urlaubssperren', 'sperre-neu');
                case 'sperre-loeschen':
                    $darf($r['urlaub']);
                    Urlaub::sperreLoeschen($id);
                    pe_weiter($base . '/einstellungen#urlaubssperren', 'sperre-weg');
                case 'frist-neu':
                    $darf($r['akte']);
                    Fristen::anlegen($ma, $_POST, $wer);
                    pe_weiter($akte($ma, 'stamm'), 'frist');
                case 'abschnitt-neu':
                    $darf($r['akte']);
                    Werdegang::anlegen($ma, $_POST, $wer);
                    pe_weiter($akte($ma, 'stamm') . '&bj=1#berufsjahre', 'abschnitt');
                case 'abschnitt-loeschen':
                    $darf($r['akte']);
                    $ma = Werdegang::loeschen($id, $wer);
                    pe_weiter($ma > 0 ? $akte($ma, 'stamm') . '&bj=1#berufsjahre' : $base . '/team', 'abschnitt-weg');
                case 'bj-stufe':
                case 'bj-werdegang':
                    $darf($r['akte']);
                    $beginn = $aktion === 'bj-stufe' ? Werdegang::ausStufe($ma, $_POST, $wer) : Werdegang::uebernehmen($ma, $wer);
                    pe_weiter($akte($ma, 'stamm') . '&bj=1#berufsjahre', '', '', 'Beginn der Berufsjahre: ' . Personal::d($beginn) . ' – in die Stammdaten übernommen.');
                case 'frist-erledigt':
                    // Mit dem Recht „akte“ jede Frist; ohne nur eigene Punkte einer Checkliste, die zum Selbst-Abhaken freigegeben sind
                    if ($r['akte']) Fristen::erledigen($id, $wer);
                    else {
                        $ich = Personal::zumLogin($wer['login'], Zeiten::heute());
                        Fristen::erledigen($id, $wer, $ich ? (int)$ich['id'] : 0);
                    }
                    pe_weiter($hier, 'frist-weg');
                case 'frist-aendern':
                    $darf($r['akte']);
                    try {
                        $mid = Fristen::aendern($id, $_POST, $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'stamm') . '&frist=' . $id . '#frist', '', $e->getMessage());
                    }
                    pe_weiter($akte($mid, 'stamm') . '#fristen', 'frist-geaendert');
                case 'checkliste-anlegen':
                    $darf($r['akte']);
                    $fuer = Personal::mitarbeiter($ma, Zeiten::heute());
                    if (!$fuer) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
                    $liste = is_string($_POST['liste'] ?? null) ? $_POST['liste'] : '';
                    try {
                        $n = Checklisten::anlegen($fuer, $liste, $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'stamm') . '#checklisten', '', $e->getMessage());
                    }
                    pe_weiter($akte($ma, 'stamm') . '#checklisten', '', '', $n === 0 ? 'Alle Punkte der Liste stehen schon in der Akte.' : ($n === 1 ? 'Ein Punkt als Frist angelegt.' : $n . ' Punkte als Fristen angelegt.'));
                case 'checkpunkt-speichern':
                    $darf($r['akte']);
                    try { Checklisten::punktSpeichern($id, $_POST); } catch (InvalidArgumentException $e) { pe_weiter($base . '/einstellungen#checklisten', '', $e->getMessage()); }
                    pe_weiter($base . '/einstellungen#checklisten', 'checkpunkt');
                case 'checkpunkt-loeschen':
                    $darf($r['akte']);
                    Checklisten::punktLoeschen($id);
                    pe_weiter($base . '/einstellungen#checklisten', 'checkpunkt-weg');
                case 'zeugnis-speichern':
                    $darf($r['akte']);
                    $fuer = Personal::mitarbeiter($ma, Zeiten::heute());
                    if (!$fuer) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
                    try {
                        Zeugnis::speichern($fuer, Zeugnis::pruefen($_POST, $fuer), $wer);
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($akte($ma, 'zeugnis'), '', $e->getMessage());
                    }
                    pe_weiter(($_POST['drucken'] ?? '') === '1' ? $base . '/zeugnis?ma=' . $ma : $akte($ma, 'zeugnis'), ($_POST['drucken'] ?? '') === '1' ? '' : 'zeugnis');
                case 'zeugnis-loeschen':
                    $darf($r['akte']);
                    Zeugnis::loeschen($ma, $wer);
                    pe_weiter($akte($ma, 'zeugnis'), 'zeugnis-weg');
                case 'tarif-speichern':
                    $darf($r['gehalt']);
                    Tarif::speichern($_POST['ab'] ?? '', $_POST, is_string($_POST['bereich'] ?? null) ? $_POST['bereich'] : 'mfa', $_POST['bis'] ?? '');
                    pe_weiter($base . '/einstellungen#tarif', 'tarif');
                case 'tarif-import':
                    $darf($r['gehalt']);
                    Tarif::importVorbereiten($_POST);
                    pe_weiter($base . '/einstellungen?import=1#tarif-import', 'tarif-import');
                case 'tarif-import-ok':
                    $darf($r['gehalt']);
                    Tarif::importUebernehmen();
                    pe_weiter($base . '/einstellungen#tarif', 'tarif-import-ok');
                case 'tarif-import-weg':
                    $darf($r['gehalt']);
                    Tarif::importVerwerfen();
                    pe_weiter($base . '/einstellungen#tarif', 'tarif-import-weg');
                case 'tarif-loeschen':
                    $darf($r['gehalt']);
                    Tarif::loeschen($id);
                    pe_weiter($base . '/einstellungen#tarif', 'tarif-weg');
                case 'rechner-speichern':
                    $darf($r['gehalt']);
                    Tarif::einstellungenSpeichern($_POST);
                    pe_weiter($base . '/einstellungen#rechner', 'rechner');
                case 'art-speichern':
                    $darf($r['fortbildungen']);
                    Nachweise::artSpeichern($id, $_POST);
                    pe_weiter($base . '/einstellungen#arten', 'art');
                case 'art-aktiv':
                    $darf($r['fortbildungen']);
                    Nachweise::einschalten($id, ($_POST['an'] ?? '') === '1');
                    pe_weiter($base . '/einstellungen#arten', ($_POST['an'] ?? '') === '1' ? 'art-an' : 'art-ab');
                case 'art-loeschen':
                    $darf($r['fortbildungen']);
                    pe_weiter($base . '/einstellungen#arten', Nachweise::artLoeschen($id) ? 'art-weg' : 'art-aus');
                case 'stelle':
                case 'stelle-archiv':
                case 'stelle-loeschen':
                case 'bewerbung-neu':
                case 'bewerbung-schritt':
                case 'bewerbung-einstellen':
                case 'bewerbung-notiz':
                case 'bewerbung-kontakt':
                case 'bewerbung-loeschen':
                case 'bewerbung-dok-loeschen':
                case 'stelle-online':
                    // Stellen und Bewerbungen (Team → Bewerbungen)
                    $darf($r['bewerbungen']);
                    $bwu = $base . '/team?ansicht=bewerbungen';
                    $bid = (int)($_POST['b'] ?? $id);
                    $schritt = is_string($_POST['schritt'] ?? null) && preg_match('/^[a-z]{1,20}$/D', $_POST['schritt']) ? '&schritt=' . $_POST['schritt'] : '';
                    try {
                        switch ($aktion) {
                            case 'stelle':
                                $vl = $behalten('stelle');   // zuerst: scheitert der Name der Vorlage, entsteht keine zweite Stelle beim neuen Versuch
                                $sid = Bewerbungen::stelleSpeichern($id, $_POST);
                                pe_weiter($hpu . '&w=s' . $sid, '', '', 'Stelle gespeichert.' . $vl);
                            case 'stelle-online':
                                Bewerbungen::stelleOnline($id, ($_POST['an'] ?? '') === '1');
                                pe_weiter($hier, '', '', ($_POST['an'] ?? '') === '1' ? 'Die Stelle steht auf der Homepage.' : 'Die Stelle steht nicht mehr auf der Homepage.');
                            case 'stelle-archiv':
                                Bewerbungen::stelleArchiv($id, ($_POST['archiv'] ?? '') === '1');
                                pe_weiter($hpu, '', '', ($_POST['archiv'] ?? '') === '1' ? 'Stelle im Archiv.' : 'Stelle wieder offen.');
                            case 'stelle-loeschen':
                                Bewerbungen::stelleLoeschen($id);
                                pe_weiter($hpu, '', '', 'Stelle gelöscht.');
                            case 'bewerbung-neu':
                                $neuB = Bewerbungen::anlegen($_POST, $wer, (string)($_POST['quelle'] ?? 'email'));
                                pe_weiter($bwu . '&b=' . $neuB, '', '', 'Bewerbung eingetragen. Die Unterlagen hier als PDF ablegen.');
                            case 'bewerbung-schritt':
                                $senden = $k->nachrichtenBereit()['mail'] ? static fn(string $an, string $betreff, string $text) => $k->mailSenden($an, $betreff, $text) : null;
                                $info = Bewerbungen::schritt($id, (string)($_POST['ziel'] ?? ''), $_POST, $wer, $senden);
                                pe_weiter($bwu . '&b=' . $id, '', '', $info);
                            case 'bewerbung-einstellen':
                                $akte = Bewerbungen::einstellen($id, $_POST['eintritt'] ?? '', $wer);
                                pe_weiter($base . '/team?id=' . $akte, '', '', 'Eingestellt. Die Personalakte ist angelegt – bitte Vertrag und Stammdaten ergänzen.');
                            case 'bewerbung-notiz':
                                Bewerbungen::notiz($id, $_POST['notiz'] ?? '', $_POST['bewertung'] ?? 0, $wer);
                                pe_weiter($bwu . '&b=' . $id, '', '', 'Gespeichert.');
                            case 'bewerbung-kontakt':
                                Bewerbungen::kontakt($id, $_POST, $wer);
                                pe_weiter($bwu . '&b=' . $id . $schritt . ($schritt !== '' ? '#bw-schritt' : '#bw-kontakt'), '', '', 'Kontaktdaten gespeichert.');
                            case 'bewerbung-loeschen':
                                Bewerbungen::loeschen($id);
                                pe_weiter($bwu, '', '', 'Bewerbung gelöscht.');
                            case 'bewerbung-dok-loeschen':
                                Bewerbungen::dateiLoeschen($id);
                                pe_weiter($bwu . '&b=' . $bid, '', '', 'Dokument gelöscht.');
                        }
                    } catch (InvalidArgumentException | RuntimeException $e) {
                        $zurueck = match ($aktion) { 'stelle', 'stelle-archiv', 'stelle-loeschen', 'stelle-online' => $hpu . '&w=' . ($id > 0 ? 's' . $id : 'neu'), 'bewerbung-neu' => $bwu . '&bneu=1', 'bewerbung-kontakt' => $bwu . '&b=' . $id . $schritt . '&kontakt=1', default => $bwu . ($bid > 0 ? '&b=' . $bid : '') };
                        pe_weiter($zurueck, '', $e->getMessage());
                    }
                    break;
                case 'hp-platz':
                case 'hp-platz-an':
                    // Lehrplätze auf der Homepage (Team → Homepage)
                    $darf($r['akte']);
                    $art = is_string($_POST[$aktion === 'hp-platz' ? 'platz' : 'id'] ?? null) ? $_POST[$aktion === 'hp-platz' ? 'platz' : 'id'] : '';
                    if ($aktion === 'hp-platz-an') {
                        Lehrpraxis::platzAn($art, ($_POST['an'] ?? '') === '1');
                        pe_weiter($hier, '', '', Lehrpraxis::ARTEN[$art] . (($_POST['an'] ?? '') === '1' ? ' steht auf der Homepage.' : ' steht nicht mehr auf der Homepage.'));
                    }
                    $vl = $behalten('lehre');   // zuerst: Fehlt der Name der Vorlage, ist auch der Text noch nicht gespeichert
                    Lehrpraxis::platzSpeichern($art, $_POST);
                    pe_weiter($hier, '', '', 'Text gespeichert.' . $vl);
                case 'hp-mail':
                    $mail = is_string($_POST['mail'] ?? null) ? $_POST['mail'] : '';
                    $recht = Textvorlagen::recht('mail:' . $mail);
                    $darf($recht !== '' && $r[$recht]);
                    $vl = $behalten('mail:' . $mail);
                    if ($mail === 'lehr_zusage') Lehrpraxis::zusageVorlageSpeichern($_POST['betreff'] ?? '', $_POST['text'] ?? '');
                    elseif ($mail === 'lehr_eingang') Lehrpraxis::eingangVorlageSpeichern($_POST['betreff'] ?? '', $_POST['text'] ?? '');
                    else Bewerbungen::mailSpeichern($mail, $_POST['betreff'] ?? '', $_POST['text'] ?? '');
                    if ($mail === 'eingang' || $mail === 'lehr_eingang') Speicher::einstellen($mail === 'eingang' ? 'bw_auto_eingang' : 'lehr_auto_eingang', ($_POST['auto'] ?? '') === '1' ? '1' : '0');
                    pe_weiter($hier, '', '', 'E-Mail gespeichert.' . $vl);
                case 'hp-vorlage-name':
                case 'hp-vorlage-weg':
                    $recht = Textvorlagen::recht(Textvorlagen::gruppe($id));
                    if ($recht === '') throw new InvalidArgumentException('Diese Vorlage gibt es nicht mehr.');
                    $darf($r[$recht]);
                    if ($aktion === 'hp-vorlage-weg') Textvorlagen::loeschen($id); else Textvorlagen::umbenennen($id, $_POST['name'] ?? '');
                    pe_weiter($hier, '', '', $aktion === 'hp-vorlage-weg' ? 'Vorlage gelöscht.' : 'Vorlage umbenannt.');
                case 'verdacht-echt':
                case 'verdacht-weg':
                    $v = Verdacht::eintrag($id) ?? throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
                    $darf($r[$v['platz'] !== '' ? 'akte' : 'bewerbungen']);
                    if ($aktion === 'verdacht-echt') Verdacht::echt($id, $mailWeg(), $k->praxis()['name']); else Verdacht::loeschen($id);
                    pe_weiter($hier, '', '', $aktion === 'verdacht-echt' ? 'Bewerbung übernommen.' : 'Bewerbung gelöscht.');
                case 'pad-unterschrift':
                    // Erklärung zu Schweigepflicht und Datenschutz am Pad (Modul Signatur); das PDF kommt von dort in die Akte zurück.
                    $darf($r['akte']);
                    $ziel = (string)($_POST['ziel'] ?? '');
                    $zurueck = preg_match('/^lehr:([1-9][0-9]{0,9})$/D', $ziel, $zm) ? $base . '/team?ansicht=lehrpraxis&p=' . $zm[1] . '#lp-person'
                        : (preg_match('/^ma:([1-9][0-9]{0,9})$/D', $ziel, $zm) ? $base . '/team?id=' . $zm[1] . '&reiter=dokumente' : $base . '/team');
                    try { $kennung = Unterschrift::auftrag($ziel); }
                    catch (InvalidArgumentException | RuntimeException $e) { pe_weiter($zurueck, '', $e->getMessage()); }
                    pe_weiter('/signatur/?personal=' . $kennung);
                case 'lehr-person':
                case 'lehr-person-loeschen':
                case 'lehr-archiv':
                case 'lehr-zeit':
                case 'lehr-zeit-status':
                case 'lehr-zeit-loeschen':
                case 'lehr-dok-loeschen':
                case 'lehr-sperre':
                case 'lehr-sperre-loeschen':
                case 'lehr-einst':
                case 'lehr-zusage':
                    $darf($r['akte']);
                    $pid = (int)($_POST['p'] ?? 0);
                    $jahr = is_string($_POST['ab'] ?? null) && preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $_POST['ab']) ? '&ab=' . $_POST['ab'] : '';
                    $lehr = $base . '/team?ansicht=lehrpraxis' . $jahr . (($_POST['archiv'] ?? '') === '1' ? '&archiv=1' : '');
                    $zur = static fn(int $wen, string $anker = 'lp-person'): string => $lehr . ($wen > 0 ? '&p=' . $wen : '') . '#' . $anker;
                    // Sperren und Höchstzahl auch auf der Seite „Homepage“ (Reiter Wochen): dorthin zurück
                    if (is_string($_POST['heim'] ?? null) && isset(Lehrpraxis::ARTEN[$_POST['heim']])) $lehr = $hpu . '&w=' . $_POST['heim'] . '&r=wochen';
                    try {
                        switch ($aktion) {
                            case 'lehr-person':
                                $neuP = Lehrpraxis::personSpeichern($id, $_POST, $wer);
                                $info = '';
                                if ($id === 0 && is_string($_POST['von'] ?? null) && $_POST['von'] !== '') {
                                    try { Lehrpraxis::zeitraumSpeichern(0, $neuP, $_POST['von'], ($_POST['bis'] ?? '') !== '' ? $_POST['bis'] : $_POST['von']); }
                                    catch (InvalidArgumentException $e) { $info = 'Eingetragen, aber ohne Zeitraum: ' . $e->getMessage(); }
                                }
                                pe_weiter($zur($neuP), $info === '' ? ($id > 0 ? 'lehr' : 'lehr-neu') : '', '', $info);
                            case 'lehr-person-loeschen':
                                Lehrpraxis::personLoeschen($id);
                                pe_weiter($lehr, 'lehr-weg');
                            case 'lehr-archiv':
                                Lehrpraxis::archivieren($id, ($_POST['an'] ?? '') === '1');
                                pe_weiter($lehr, ($_POST['an'] ?? '') === '1' ? 'lehr-archiv' : 'lehr-aktuell');
                            case 'lehr-zeit':
                                Lehrpraxis::zeitraumSpeichern(0, $pid, $_POST['von'] ?? '', $_POST['bis'] ?? '');
                                $hin = Lehrpraxis::pruefen(is_string($_POST['von'] ?? null) ? date('Y-m-d', (int)strtotime($_POST['von'])) : '', is_string($_POST['bis'] ?? null) ? date('Y-m-d', (int)strtotime($_POST['bis'])) : '')['hinweise'];
                                $hin = array_values(array_filter($hin, static fn($t) => str_contains($t, 'geschlossen')));
                                pe_weiter($zur($pid), $hin ? '' : 'lehr-zeit', '', $hin ? 'Zeitraum eingetragen. ' . $hin[0] : '');
                            case 'lehr-zeit-status':
                                $st = ($_POST['status'] ?? '') === 'geplant' ? 'geplant' : 'abgesagt';
                                $alt = array_values(array_filter(Lehrpraxis::zeiten($pid), static fn($z) => $z['id'] === $id))[0] ?? throw new InvalidArgumentException('Diesen Zeitraum gibt es nicht mehr.');
                                Lehrpraxis::zeitraumSpeichern($id, $pid, $alt['von'], $alt['bis'], $st);
                                pe_weiter($zur($pid), $st === 'geplant' ? 'lehr-bestaetigt' : 'lehr-abgesagt');
                            case 'lehr-zeit-loeschen':
                                Lehrpraxis::zeitraumLoeschen($id);
                                pe_weiter($zur($pid), 'lehr-weg');
                            case 'lehr-dok-loeschen':
                                $dok = Lehrpraxis::dokument($id);
                                Lehrpraxis::dokumentLoeschen($id);
                                pe_weiter($zur($dok ? $dok['person'] : $pid), 'lehr-weg');
                            case 'lehr-sperre':
                                Lehrpraxis::sperreSpeichern($_POST['von'] ?? '', $_POST['bis'] ?? '', $_POST['grund'] ?? '');
                                pe_weiter($lehr . '&sperre=1#lp-sperren', 'lehr-sperre');
                            case 'lehr-sperre-loeschen':
                                Lehrpraxis::sperreLoeschen($id);
                                pe_weiter($lehr . '&sperre=1#lp-sperren', 'lehr-sperre-weg');
                            case 'lehr-einst':
                                Lehrpraxis::einstellungenSpeichern($_POST);
                                pe_weiter($lehr, 'lehr');
                            case 'lehr-zusage':
                                $pn = Lehrpraxis::person($id) ?? throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
                                if (($_POST['vorlage'] ?? '') === '1') {
                                    Lehrpraxis::zusageVorlageSpeichern($_POST['betreff'] ?? '', $_POST['text'] ?? '');
                                    pe_weiter($lehr . '&zusage=' . $id . '#lp-zusage', 'lehr-vorlage');
                                }
                                if (str_contains(($_POST['betreff'] ?? '') . ($_POST['text'] ?? ''), Lehrpraxis::ZEITRAUM_FEHLT)) pe_weiter($lehr . '&p=' . $id . '&zusage=' . $id . '#lp-zusage', '', 'Nicht verschickt: Bitte zuerst den Zeitraum eintragen.');
                                if ($pn['email'] === '') throw new InvalidArgumentException('Für diese Person ist keine E-Mail-Adresse eingetragen.');
                                if (!$k->nachrichtenBereit()['mail']) throw new InvalidArgumentException('Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).');
                                $k->mailSenden((string)$pn['email'], is_string($_POST['betreff'] ?? null) ? trim($_POST['betreff']) : '', is_string($_POST['text'] ?? null) ? trim(str_replace("\r", '', $_POST['text'])) : '');
                                Lehrpraxis::zusageGemerkt($id, $wer);
                                pe_weiter($zur($id), 'lehr-zusage');
                        }
                    } catch (InvalidArgumentException $e) {
                        pe_weiter($zur($pid > 0 ? $pid : $id), '', $e->getMessage());
                    }
                // ---- Verbandbuch: Angaben nie in eine Adresse; nach einem Fehler erscheint das ausgefüllte Formular sofort wieder ----
                case 'verband-eintragen':
                    if ($rel !== '/verbandbuch') throw new InvalidArgumentException('Unbekannte Aktion.');
                    try { $nr = Verbandbuch::eintragen($_POST, Verbandbuch::personen($personen), $wer); }
                    catch (InvalidArgumentException $e) { $vbFehler = $e->getMessage(); VerbandbuchAnsicht::$werte = $_POST; http_response_code(422); break; }
                    $e = (array)Verbandbuch::eintrag($nr);
                    $sieht = $r['verbandbuch'] || Verbandbuch::eigener($e, $wer);
                    // Den Satz „Eingetragen.“ trägt schon die Leiste „Rückgängig“, solange es sie gibt
                    pe_weiter($base . '/verbandbuch' . ($sieht ? '?e=' . $nr : ''), $sieht ? ($k->rueckRest($e['erstellt'], Zeiten::jetzt()) > 0 ? '' : 'verband-neu') : 'verband-fremd', '', '', (string)$nr);
                case 'verband-zurueck':
                    if ($rel !== '/verbandbuch') throw new InvalidArgumentException('Unbekannte Aktion.');
                    // eine Sekunde Nachlauf wie die Leiste selbst (rueckRest)
                    VerbandbuchAnsicht::$werte = VerbandbuchAnsicht::alsWerte(Verbandbuch::zuruecknehmen($id, $wer['login'], $k->rueckSekunden() > 0 ? $k->rueckSekunden() + 2 : 0));
                    break;
                case 'verband-haken':
                    Verbandbuch::abhaken($id, $zahl('s'), ($_POST['an'] ?? '') === '1', $wer, $r['verbandbuch']);
                    pe_weiter($base . '/verbandbuch?e=' . $id);
                case 'verband-tag':
                    Verbandbuch::tagSetzen($id, $zahl('s'), $_POST['wann'] ?? '', $wer, $r['verbandbuch']);
                    pe_weiter($base . '/verbandbuch?e=' . $id);
                case 'verband-nachtrag':
                    try { Verbandbuch::nachtrag($id, $_POST['text'] ?? '', $wer, $r['verbandbuch']); }
                    catch (InvalidArgumentException $e) { $vbFehler = $e->getMessage(); VerbandbuchAnsicht::$nachtrag = is_string($_POST['text'] ?? null) ? $_POST['text'] : ''; http_response_code(422); break; }
                    pe_weiter($base . '/verbandbuch?e=' . $id, 'verband-nachtrag');
                case 'verband-schritte':
                    $darf($r['verbandbuch']);
                    $art = is_string($_POST['art'] ?? null) ? $_POST['art'] : '';
                    Verbandbuch::schritteSpeichern($art, $_POST, ($_POST['vorgabe'] ?? '') === '1');
                    pe_weiter($base . '/einstellungen?vb=' . $art . '#vb-' . $art, 'verband-schritte');
                case 'erinnerung-speichern':
                    $darf($r['akte']);
                    Fristen::einstellungenSpeichern($_POST);
                    pe_weiter($base . '/einstellungen#erinnerungen', 'erinnerung');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException $e) {
            pe_weiter($hier, '', $e->getMessage());
        }
    }

    // Sprung aus der Basis (Benutzer und Gruppen → Bei Hausbesuchen): Sie kennt nur den Anmeldenamen, nicht die Nummer der Akte
    if ($rel === '/team' && is_string($_GET['konto'] ?? null)) {
        $m = $r['akte'] ? Personal::zumLogin($_GET['konto'], Zeiten::heute()) : null;
        if ($m) pe_weiter($base . '/team?id=' . $m['id'] . '&reiter=stamm#qualifikationen');
        pe_weiter($base . '/team', '', $r['akte'] ? 'Zu diesem Konto gibt es noch keine Akte. Bitte anlegen und dort „Konto in Praxisherz“ wählen.' : 'Akten dürfen Sie nicht öffnen.');
    }
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(pe_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $info = is_string($_GET['info'] ?? null) && is_string($_GET['si'] ?? null) && hash_equals(pe_zeichen('info:' . $_GET['info']), $_GET['si']) ? $_GET['info'] : null;
    $meldung = Ansicht::meldung($ok, $vbFehler !== '' ? $vbFehler : $fehler, $info);
    if ($r['urlaub'] && is_string($_GET['weg'] ?? null) && ctype_digit($_GET['weg'])) $meldung = UrlaubAnsicht::wegMeldung((int)$_GET['weg'], $rel) . $meldung;
    if ($rel === '/team') {
        LehrAnsicht::$mailBereit = $k->nachrichtenBereit()['mail'];
        LehrAnsicht::$praxis = $k->praxis()['name'];
        // Für die Eingangsbestätigung im Hintergrund (der Dienst kennt die Praxis nicht): Namen merken.
        if (LehrAnsicht::$praxis !== '' && Speicher::einstellung('praxis_name', '') !== LehrAnsicht::$praxis) Speicher::einstellen('praxis_name', LehrAnsicht::$praxis);
        BewerbungAnsicht::$mailBereit = LehrAnsicht::$mailBereit;
        BewerbungAnsicht::$praxis = LehrAnsicht::$praxis;
        if ($r['bewerbungen'] || $r['akte']) $einsammeln();
    }
    if ($rel === '/einstellungen') {
        Ansicht::$mailBereit = $k->nachrichtenBereit()['mail'];
        Ansicht::$melden = $gemerkt();
    }
    $inhalt = match ($rel) {
        '/' => Ansicht::start($meldung, $_GET),
        '/urlaub' => UrlaubAnsicht::seite($meldung, $_GET),
        '/dienstplan' => DienstAnsicht::seite($meldung, $_GET),
        '/terminal' => ZeitAnsicht::terminal($meldung),
        '/verbandbuch' => VerbandbuchAnsicht::seite($meldung, $_GET),
        '/team' => Ansicht::team($meldung, $_GET, $personen),
        '/einstellungen' => Ansicht::einstellungen($meldung, $_GET),
    };
    echo $k->rahmen('Personal', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('personal: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Das Modul Personal ist gerade nicht erreichbar.';
}
