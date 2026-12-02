<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Fragebogen“ (nginx → php-fpm als ks-fragebogen). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle und Rechte als KIENZLE_* übergeben. Ausnahme: POST /starter/fragebogen (Arbeitsplatz-Starter, von der Basis geprüft).
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use KienzleFragebogen\{Ansicht, Bon, Boegen, Einladungen, Pad, Pdf, Postfach, Speicher, Start};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = fb_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$json = static function (array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (($_SERVER['KIENZLE_OEFFENTLICH'] ?? '') === 'starter') {
    // POST /starter/fragebogen: nur mit der Prüfung der Basis (auth_request), nie direkt aus dem Browser.
    header('Referrer-Policy: no-referrer');
    try {
        if (($_SERVER['KIENZLE_STARTER_GEPRUEFT'] ?? '') !== '1') $json(['error' => 'Starter nicht autorisiert.'], 401);
        if ($methode !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '') $json(['error' => 'Nur für den Arbeitsplatz-Starter.'], 403);
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) $json(['error' => 'JSON erforderlich.'], 415);
        $roh = (string)file_get_contents('php://input', false, null, 0, 32769);
        $eingabe = strlen($roh) <= 32768 ? json_decode($roh, true) : null;
        if (!is_array($eingabe)) $json(['error' => 'Ungültige Anfrage.'], 400);
        $json(Start::anlegen(fb_modul(), $eingabe, fb_fhir(), (string)($_SERVER['HTTP_HOST'] ?? '')));
    } catch (InvalidArgumentException | RuntimeException $e) {
        $json(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('fragebogen starter: ' . get_class($e));
        $json(['error' => 'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.'], 500);
    }
}

function fb_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, fb_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Fehlertexte nur mit Unterschrift der Sitzung. */
function fb_weiter(string $ziel, string $ok = '', string $fehler = ''): never {
    $fehler = mb_substr($fehler, 0, 300);
    $q = array_filter(['ok' => $ok, 'fehler' => $fehler, 's' => $fehler !== '' ? fb_zeichen($fehler) : '']);
    $ort = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '');
    $GLOBALS['fb_ort'] = $ort;   // für die Seitentests
    header('Location: ' . $ort, true, 303);
    exit;
}

try {
    $k = fb_modul();
    $r = ['einladen' => $k->recht('einladen'), 'lesen' => $k->recht('lesen'), 'loeschen' => $k->recht('loeschen'), 'vorlagen' => $k->recht('vorlagen'), 'admin' => $k->istAdmin()];
    $r['start'] = $r['einladen'] || $r['lesen'];
    if (!$r['start'] && !$r['vorlagen']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$lokal = fb_lokal()->bereit();
    Ansicht::$deepl = fb_deepl()->bereit();
    Ansicht::$bon = $k->druckerRollen()['bon'] !== '';
    Ansicht::$pad = Pad::bereit();
    $praxis = (string)($k->praxis()['name'] ?? '');
    if ($praxis !== '' && Speicher::wert('praxis') !== $praxis) Speicher::setzen('praxis', $praxis);   // für den Abgleich im Hintergrund
    /** QR-Bon direkt auf den Bondrucker (ohne Druckdialog) bzw. QR-Code aufs Unterschriftenpad. */
    $ausgeben = static function (array $e, string $weg) use ($k, $praxis): void {
        if ($weg === 'druck') {
            $queue = $k->druckerRollen()['bon'];
            if ($queue === '') throw new InvalidArgumentException('Kein Bondrucker zugeordnet: Praxis → Drucker → „Wofür welcher Drucker?“.');
            try {
                $k->drucken($queue, Bon::daten($e, $praxis, $k->bonBreite()), 'Fragebogen QR', ['raw']);
            } catch (RuntimeException $x) {
                throw new InvalidArgumentException('Drucken nicht möglich: ' . $x->getMessage());
            }
        } else {
            try {
                Pad::zeigen($e, $praxis);
            } catch (RuntimeException $x) {
                throw new InvalidArgumentException($x->getMessage());
            }
        }
        Einladungen::wegMerken($e['id'], $weg === 'druck' ? 'qr' : 'pad');
    };
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) {
        $types = ['css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8'];
        $ext = strtolower(pathinfo($m[1], PATHINFO_EXTENSION));
        $file = $root . '/public/assets/' . $m[1];
        if (!isset($types[$ext]) || !is_file($file)) { http_response_code(404); exit; }
        header('Content-Type: ' . $types[$ext]);
        header('Cache-Control: private, max-age=3600');
        readfile($file);
        exit;
    }
    if ($rel === '/hinweise') {
        // Für Seitenleiste und „Mein Überblick“ der Basis: nur Zahlen, keine Patientennamen.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['hinweise' => $r['lesen'] ? Einladungen::hinweise($base) : []]);
    }
    if ($rel === '/start-einloesen') {
        if ($methode !== 'POST' || !$r['start'] || $fremd || !$k->csrfGueltig($_POST['kienzle-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        $p = Start::einloesen((string)($_POST['code'] ?? ''));
        if (!$p) $json(['error' => 'Startlink abgelaufen oder schon verwendet. Bitte erneut aus T2med öffnen.'], 410);
        $json(['patient' => $p]);
    }
    if (preg_match('#^/(pdf|druck)/([A-Za-z0-9_-]{22})$#D', $rel, $m)) {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $e = Einladungen::eins($m[2]);
        header('Cache-Control: no-store');
        if ($m[1] === 'pdf') {
            if (!$r['lesen']) $k->verweigern();
            if (!$e || !in_array($e['status'], ['ausgefuellt', 'abgelegt'], true)) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
            $pdf = Pdf::fragebogen($e, Einladungen::antworten($k, $e), $praxis);
            header('Content-Type: application/pdf');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
            header('Content-Disposition: inline; filename="fragebogen.pdf"');
            echo $pdf;
            exit;
        }
        if (!$r['einladen']) $k->verweigern();
        if (!$e || !in_array($e['status'], ['neu', 'offen'], true) || !Postfach::eingerichtet()) { http_response_code(404); echo 'Diese Einladung ist nicht mehr offen.'; exit; }
        Einladungen::wegMerken($e['id'], 'qr');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::druck($e, $praxis, $base);
        exit;
    }
    if ($rel === '/vorlagen/export') {
        if (!$r['vorlagen']) $k->verweigern();
        $b = Boegen::eins((int)($_GET['id'] ?? 0));
        if (!$b) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="fragebogen-' . (preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $b['titel']) ?: 'vorlage')) ?: 'vorlage') . '.json"');
        echo json_encode(['format' => 'praxisherz-fragebogen', 'version' => 1, 'titel' => $b['titel'], 'kurz' => $b['kurz'], 'daten' => $b['daten']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
    if ($rel === '/vorlagen/import') {
        // Datei roh per fetch (Modul-PHP nimmt keine Formular-Uploads an), Suite-CSRF im Kopf.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['vorlagen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_KIENZLE_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 300001);
        $d = strlen($roh) <= 300000 ? json_decode($roh, true) : null;
        try {
            if (!is_array($d) || ($d['format'] ?? '') !== 'praxisherz-fragebogen' || !is_array($d['daten'] ?? null)) throw new InvalidArgumentException('Das ist keine Fragebogen-Datei von Praxisherz.');
            $id = Boegen::speichern(0, (string)($d['titel'] ?? ''), (string)($d['kurz'] ?? ''), false, $d['daten'], $wer);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'url' => $base . '/vorlagen?id=' . $id . '&ok=import']);
    }

    if ($rel === '') $rel = '/';
    if ($rel === '/' && !$r['start'] && $methode === 'GET') { header('Location: ' . $base . '/vorlagen', true, 303); exit; }
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (!$r[Ansicht::SEITEN[$rel][2]]) $k->verweigern();

    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['kienzle-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $aktion = (string)($_POST['aktion'] ?? '');
        $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
        $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht.');
        $zurueck = $base . '/' . (isset($_POST['reiter']) && isset(Einladungen::REITER[$_POST['reiter']]) ? '?reiter=' . $_POST['reiter'] : '');
        try {
            switch ($aktion) {
                case 'einladen':
                    $darf($r['einladen']);
                    $weg = in_array($_POST['weg'] ?? '', ['qr', 'druck', 'pad', 'sms', 'email'], true) ? (string)$_POST['weg'] : 'qr';
                    $t2 = Start::patient((string)($_POST['kontext'] ?? ''));
                    $patient = $t2 ? ['pid' => $t2['pid'], 'name' => $t2['name'], 'geburtsdatum' => $t2['geburtsdatum'], 'geschlecht' => (string)($t2['geschlecht'] ?? '')]
                        : ['pid' => '', 'name' => (string)($_POST['name'] ?? ''), 'geburtsdatum' => (string)($_POST['geburtsdatum'] ?? ''), 'geschlecht' => (string)($_POST['geschlecht'] ?? '')];
                    $patient['telefon'] = trim((string)($_POST['telefon'] ?? '')) !== '' ? (string)$_POST['telefon'] : (string)($t2['telefon'] ?? '');
                    $patient['email'] = trim((string)($_POST['email'] ?? '')) !== '' ? (string)$_POST['email'] : (string)($t2['email'] ?? '');
                    if ($weg === 'sms' && Einladungen::handy((string)$patient['telefon']) === '') throw new InvalidArgumentException('Für den Versand per SMS fehlt eine gültige Handynummer.');
                    if ($weg === 'email' && trim((string)$patient['email']) === '') throw new InvalidArgumentException('Für den Versand per E-Mail fehlt die E-Mail-Adresse.');
                    $neu = Einladungen::anlegen($k, (int)($_POST['bogen'] ?? 0), $patient, ($_POST['sms_code'] ?? '') === '1', $wer);
                    if (Postfach::eingerichtet()) Einladungen::abgleichen($k, $praxis);       // gleich in den Briefkasten, damit der Link sofort gilt
                    $e = Einladungen::eins($neu['id']);
                    $fehler = '';
                    $direkt = in_array($weg, ['druck', 'pad'], true);
                    try {
                        if (Postfach::eingerichtet()) {
                            // Der SMS-Code (falls verlangt) geht immer per SMS; der Link je nach Wahl.
                            Einladungen::verschicken($k, $e, in_array($weg, ['sms', 'email'], true) ? [$weg] : [], $neu['code'], $praxis);
                            if ($direkt) $ausgeben($e, $weg);
                        } elseif ($neu['code'] !== '' || $weg !== 'qr') {
                            $fehler = 'Die Einladung ist angelegt, aber noch nicht ' . ($direkt ? 'ausgegeben' : 'verschickt') . ': Der Briefkasten ist nicht verbunden.';
                        }
                    } catch (InvalidArgumentException | RuntimeException $x) {
                        $fehler = 'Die Einladung ist angelegt, aber ' . ($weg === 'druck' ? 'das Drucken' : ($weg === 'pad' ? 'die Anzeige am Pad' : 'das Verschicken')) . ' scheiterte: ' . $x->getMessage();
                    }
                    fb_weiter($base . '/?reiter=verschickt&id=' . $neu['id'], $fehler === '' ? match ($weg) { 'qr' => 'eingeladen', 'druck' => 'gedruckt', 'pad' => 'pad', default => 'gesendet' } : '', $fehler);
                case 'senden':
                    $darf($r['einladen']);
                    $e = Einladungen::eins($id);
                    if (!$e || $e['status'] !== 'offen') throw new InvalidArgumentException('Die Einladung ist nicht im Briefkasten.');
                    $weg = in_array($_POST['weg'] ?? '', ['sms', 'email', 'druck', 'pad'], true) ? (string)$_POST['weg'] : 'sms';
                    if (in_array($weg, ['druck', 'pad'], true)) $ausgeben($e, $weg);
                    else Einladungen::verschicken($k, $e, [$weg], '', $praxis);
                    fb_weiter($base . '/?reiter=verschickt&id=' . $id, match ($weg) { 'druck' => 'gedruckt', 'pad' => 'pad', default => 'gesendet' });
                case 'zurueckziehen':
                    $darf($r['einladen']);
                    Einladungen::zurueckziehen($id);
                    if (Postfach::eingerichtet()) Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/?reiter=verschickt', 'zurueck');
                case 'loeschen':
                    $darf($r['loeschen']);
                    $e = Einladungen::eins($id);
                    if (!$e) fb_weiter($zurueck, 'weg');
                    Einladungen::loeschen($id);
                    fb_weiter($base . '/?reiter=' . Einladungen::reiter($e['status'], (int)$e['archiviert']), 'weg');
                case 'pad-weg':
                    $darf($r['einladen']);
                    $e = Einladungen::eins($id);
                    if ($e) Pad::wegnehmen((string)$e['pad']);
                    fb_weiter($base . '/?reiter=verschickt&id=' . $id, 'pad-weg');
                case 'archivieren':
                case 'zurueckholen':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    Einladungen::archivieren($id, $aktion === 'archivieren');
                    fb_weiter($base . '/?reiter=' . ($aktion === 'archivieren' ? 'archiv' : Einladungen::reiter((string)($e['status'] ?? ''))), $aktion === 'archivieren' ? 'archiviert' : 'zurueckgeholt');
                case 'freigeben':
                    $darf($r['lesen']);
                    Einladungen::freigeben($id, $wer);
                    fb_weiter($base . '/?reiter=ausgefuellt&id=' . $id, 'frei');
                case 'ablegen':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    if (!$e || $e['status'] !== 'ausgefuellt') throw new InvalidArgumentException('Dieser Fragebogen ist nicht (mehr) zum Ablegen bereit.');
                    if ((int)$e['geb_ok'] === 0) throw new InvalidArgumentException('Das Geburtsdatum passt nicht. Bitte erst prüfen und freigeben.');
                    $kontext = (string)($_POST['kontext'] ?? '');
                    $p = Start::patient($kontext);
                    $token = $p ? Start::token($k, $kontext) : null;
                    if (!$p || $token === null) throw new InvalidArgumentException('Bitte den Patienten in T2med öffnen und dort „Fragebogen“ klicken; danach hier erneut „In T2med ablegen“.');
                    if (!Start::passt($e, $p)) throw new InvalidArgumentException('Der in T2med geöffnete Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.');
                    $inhalt = Einladungen::antworten($k, $e);
                    $fhir = fb_fhir();
                    try {
                        $fhir->dokumentAblegen($kontext, $token, Pdf::fragebogen($e, $inhalt, $praxis), (string)$e['titel'], time());
                    } catch (RuntimeException $x) {
                        throw new InvalidArgumentException($x->getMessage());
                    }
                    Einladungen::abgelegt($id, $wer, (string)$p['pid']);
                    // Danach (ein Fehler hier nimmt das abgelegte PDF nicht zurück): Akteneintrag mit Kurztexten, geänderte Telefonnummer/E-Mail.
                    $nicht = [];
                    $extra = [];
                    if (($_POST['akte'] ?? '') === '1' && ($e['bogen']['akte'] ?? true)) {
                        try {
                            $fhir->eintragAblegen($kontext, $token, (string)($e['bogen']['kuerzel'] ?? 'FB'), Boegen::akteText($e['bogen'], $inhalt, (string)$e['titel']), time());
                            $extra[] = 'Akteneintrag geschrieben.';
                        } catch (InvalidArgumentException | RuntimeException $x) {
                            $nicht[] = 'Akteneintrag: ' . $x->getMessage();
                        }
                    }
                    $kontakt = Einladungen::kontakt($e, $inhalt);
                    $neuTel = ($_POST['kontakt_telefon'] ?? '') === '1' ? $kontakt['telefon'] : '';
                    $neuMail = ($_POST['kontakt_email'] ?? '') === '1' ? $kontakt['email'] : '';
                    if ($neuTel !== '' || $neuMail !== '') {
                        try {
                            $g = $fhir->kontaktSchreiben((string)$p['pid'], $token, $neuTel, $neuMail);
                            if ($g['telefon'] || $g['email']) $extra[] = 'In T2med geändert: ' . implode(' und ', array_keys(array_filter(['Telefonnummer' => $g['telefon'], 'E-Mail-Adresse' => $g['email']]))) . '.';
                        } catch (InvalidArgumentException | RuntimeException $x) {
                            $nicht[] = 'Kontakt: ' . $x->getMessage();
                        }
                    }
                    if ($nicht) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, '', 'Das PDF liegt in der Akte. ' . implode(' ', $extra) . ' Nicht geklappt – ' . implode(' ', $nicht));
                    fb_weiter($base . '/?reiter=ausgefuellt', $extra ? 'abgelegt-mehr' : 'abgelegt');
                case 'uebersetzen':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    if (!$e || !in_array($e['status'], ['ausgefuellt', 'abgelegt'], true)) throw new InvalidArgumentException('Fragebogen nicht gefunden.');
                    try {
                        $n = Einladungen::uebersetzen($k, $e, fb_lokal());
                    } catch (RuntimeException $x) {
                        throw new InvalidArgumentException($x->getMessage());
                    }
                    fb_weiter($base . '/?id=' . $id, $n > 0 ? 'uebersetzt' : 'nichts-zu-uebersetzen');
                case 'abgleich':
                    $s = Einladungen::abgleichen($k, $praxis);
                    $ziel = ($_POST['zurueck'] ?? '') === 'einstellungen' && $r['admin'] ? $base . '/einstellungen' : $base . '/';
                    if (!Postfach::eingerichtet()) fb_weiter($ziel, '', 'Der Briefkasten ist noch nicht verbunden (Fragebogen → Einstellungen).');
                    fb_weiter($ziel, $s['ok'] ? 'abgleich' : '', $s['ok'] ? '' : $s['meldung']);
                case 'bogen-speichern':
                    $darf($r['vorlagen']);
                    $bid = (int)($_POST['id'] ?? 0);
                    $daten = json_decode((string)($_POST['daten'] ?? ''), true);
                    $stufen = [];
                    foreach (preg_split('/\R/', (string)($_POST['stufen'] ?? '')) ?: [] as $zeile) {
                        if (preg_match('/^\s*(-?\d{1,3})\s*[:=]\s*(.+)$/u', $zeile, $mm)) $stufen[] = ['ab' => (int)$mm[1], 'text' => trim($mm[2])];
                    }
                    try {
                        $bid = Boegen::speichern($bid, (string)($_POST['titel'] ?? ''), (string)($_POST['kurz'] ?? ''), ($_POST['aktiv'] ?? '') === '1',
                            ['einleitung' => (string)($_POST['einleitung'] ?? ''), 'bausteine' => is_array($daten['bausteine'] ?? null) ? $daten['bausteine'] : [],
                                'wertung' => ['aktiv' => ($_POST['wertung'] ?? '') === '1', 'stufen' => $stufen], 'kuerzel' => (string)($_POST['kuerzel'] ?? 'FB'),
                                'akte' => ($_POST['akte'] ?? '') === '1', 'sprachen' => $bid > 0 ? (Boegen::eins($bid)['daten']['sprachen'] ?? []) : []], $wer);
                    } catch (InvalidArgumentException $x) {
                        fb_weiter($base . '/vorlagen?' . ($bid > 0 ? 'id=' . $bid : 'neu=1'), '', $x->getMessage());
                    }
                    fb_weiter($base . '/vorlagen', 'bogen');
                case 'muster-neu':
                    $darf($r['vorlagen']);
                    $n = Boegen::musterHinzufuegen($wer);
                    fb_weiter($base . '/vorlagen', $n > 0 ? 'muster' : '');
                case 'sprache-deepl':
                    $darf($r['vorlagen']);
                    $bid = (int)($_POST['id'] ?? 0);
                    $sp = (string)($_POST['sprache'] ?? '');
                    try {
                        Boegen::spracheUebersetzen($bid, $sp, fb_deepl(), $wer);
                    } catch (RuntimeException $x) {
                        throw new InvalidArgumentException($x->getMessage());
                    }
                    fb_weiter($base . '/vorlagen?id=' . $bid . '&sprache=' . rawurlencode($sp), 'sprache-deepl');
                case 'sprache-speichern':
                    $darf($r['vorlagen']);
                    $bid = (int)($_POST['id'] ?? 0);
                    $sp = (string)($_POST['sprache'] ?? '');
                    Boegen::spracheSpeichern($bid, $sp, is_array($_POST['t'] ?? null) ? $_POST['t'] : [], (string)($_POST['titel_sprache'] ?? ''), (string)($_POST['einleitung_sprache'] ?? ''), $wer);
                    fb_weiter($base . '/vorlagen?id=' . $bid . '&sprache=' . rawurlencode($sp), 'sprache');
                case 'sprache-loeschen':
                    $darf($r['vorlagen']);
                    $bid = (int)($_POST['id'] ?? 0);
                    Boegen::spracheLoeschen($bid, (string)($_POST['sprache'] ?? ''), $wer);
                    fb_weiter($base . '/vorlagen?id=' . $bid, 'sprache-weg');
                case 'bogen-loeschen':
                    $darf($r['vorlagen']);
                    Boegen::loeschen((int)($_POST['id'] ?? 0));
                    fb_weiter($base . '/vorlagen', 'bogen-weg');
                case 'einstellungen':
                    $darf($r['admin']);
                    Einladungen::einstellungenSpeichern($_POST);
                    fb_weiter($base . '/einstellungen', 'einst');
                case 'briefkasten':
                    $darf($r['admin']);
                    Postfach::einrichten($k, (string)($_POST['url'] ?? ''), (string)($_POST['schluessel'] ?? ''));
                    $s = Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/einstellungen', $s['ok'] ? 'bk' : '', $s['ok'] ? '' : 'Gespeichert, aber die Prüfung scheiterte: ' . $s['meldung']);
                case 'briefkasten-trennen':
                    $darf($r['admin']);
                    Postfach::trennen();
                    fb_weiter($base . '/einstellungen', 'bk-weg');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException $e) {
            $hier = (string)($_SERVER['REQUEST_URI'] ?? $base . '/');
            $hier = str_starts_with($hier, $base . '/') ? (string)preg_replace('/([?&])(ok|fehler|s)=[^&]*/', '', $hier) : $base . '/';
            if ($aktion === 'einladen') $hier = $base . '/#einladen';
            fb_weiter(rtrim(explode('#', $hier)[0], '?&'), '', $e->getMessage());
        }
    }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(fb_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $meldung = Ansicht::meldung($ok, $fehler);
    if ($rel === '/') Einladungen::aufraeumen();
    $inhalt = match ($rel) {
        '/' => Ansicht::start($k, $meldung, $_GET),
        '/vorlagen' => Ansicht::vorlagen($meldung, $_GET),
        '/einstellungen' => Ansicht::einstellungen($meldung),
    };
    echo $k->rahmen('Fragebogen', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('fragebogen: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    echo 'Der Fragebogen ist gerade nicht erreichbar.';
}
