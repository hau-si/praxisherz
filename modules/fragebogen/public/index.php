<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Fragebogen“ (nginx → php-fpm als ph-fragebogen). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle und Rechte als PRAXISHERZ_* übergeben. Ausnahme: POST /starter/fragebogen (Arbeitsplatz-Starter, von der Basis geprüft).
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Anlagen, Ansicht, Auswahl, Bewertung, BewertungAnsicht, Bon, Boegen, Daten, Einladungen, Entwurf, FesteLinks, Geri, Mappe, Pad, Pdf, Postfach, Pruefung, ScoreAnsicht, Scores, Speicher, Start, Tablets, Uebertragung, Wege, Zeichenbild};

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

if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'starter') {
    // POST /starter/fragebogen: nur mit der Prüfung der Basis (auth_request), nie direkt aus dem Browser.
    header('Referrer-Policy: no-referrer');
    try {
        if (($_SERVER['PRAXISHERZ_STARTER_GEPRUEFT'] ?? '') !== '1') $json(['error' => 'Starter nicht autorisiert.'], 401);
        if ($methode !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '') $json(['error' => 'Nur für den Arbeitsplatz-Starter.'], 403);
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) $json(['error' => 'JSON erforderlich.'], 415);
        $roh = (string)file_get_contents('php://input', false, null, 0, 32769);
        $eingabe = strlen($roh) <= 32768 ? json_decode($roh, true) : null;
        if (!is_array($eingabe)) $json(['error' => 'Ungültige Anfrage.'], 400);
        // Auftrag aus T2med als GDT-Datei (eigener Haken unter Einrichtung → T2med → Zugang je Modul), sonst Aufruf über praxisherz:// mit FHIR-Kontext.
        if (PraxisherzGdt::istAufruf(fb_modul(), $eingabe)) $json(Start::ausGdt(fb_modul(), $eingabe, (string)($_SERVER['HTTP_HOST'] ?? '')));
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
    [$ziel, $anker] = explode('#', $ziel, 2) + [1 => ''];          // Sprungziel gehört ans Ende, sonst geht die Meldung verloren
    $ort = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '') . ($anker !== '' ? '#' . $anker : '');
    $GLOBALS['fb_ort'] = $ort;   // für die Seitentests
    header('Location: ' . $ort, true, 303);
    exit;
}

try {
    $k = fb_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['einladen' => $k->recht('einladen'), 'lesen' => $k->recht('lesen'), 'loeschen' => $k->recht('loeschen'), 'vorlagen' => $k->recht('vorlagen'), 'bewertung' => $k->recht('bewertung'), 'scores' => $k->recht('scores'), 'admin' => $k->istAdmin(), 'warnzeichen' => $k->recht('warnzeichen') && $k->recht('lesen')];
    $r['start'] = $r['einladen'] || $r['lesen'];
    if (!$r['start'] && !$r['vorlagen'] && !$r['bewertung'] && !$r['scores']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$lokal = fb_lokal()->bereit();
    Ansicht::$deepl = fb_deepl()->bereit();
    Ansicht::$bon = $k->druckerRollen()['bon'] !== '';
    Ansicht::$bonAm = $k->amDrucker('bon');
    Ansicht::$pad = Pad::bereit();
    Ansicht::$tablets = Postfach::eingerichtet() ? Tablets::liste() : [];
    $praxis = (string)($k->praxis()['name'] ?? '');
    if ($praxis !== '' && Speicher::wert('praxis') !== $praxis) Speicher::setzen('praxis', $praxis);   // für den Abgleich im Hintergrund
    $telefon = method_exists($k, 'textEinsetzen') ? $k->textEinsetzen('{{praxis_telefon}}') : '';      // steht verschlüsselt im Umschlag: „Bitte rufen Sie die Praxis an“
    if ($telefon !== '' && Speicher::wert('praxis_telefon') !== $telefon) Speicher::setzen('praxis_telefon', $telefon);
    if (method_exists($k, 'internet')) Postfach::praxisMerken($k->internet());
    /** Weg aus dem Formular: druck, pad, sms, email, qr oder „tablet:<Kennung>“. @return array{0:string,1:string} Weg und Tablet */
    $wegLesen = static function (array $erlaubt, string $vorgabe): array {
        $w = (string)($_POST['weg'] ?? '');
        if (preg_match('/^tablet:([A-Za-z0-9_-]{22})$/D', $w, $m)) return ['tablet', $m[1]];
        return [in_array($w, $erlaubt, true) ? $w : $vorgabe, ''];
    };
    /** QR-Bon direkt auf den Bondrucker (ohne Druckdialog), QR-Code aufs Unterschriftenpad oder Fragebogen ans Tablet. @return string Meldung */
    $ausgeben = static function (array $e, string $weg, string $tablet = '') use ($k, $praxis): string {
        if ($weg === 'tablet') {
            if (($t = Tablets::eins($tablet)) && Tablets::wartet($t)) Einladungen::abgleichen($k, $praxis);       // vielleicht eben erst gekoppelt
            try {
                $t = Tablets::schicken($k, $tablet, $e);
            } catch (RuntimeException $x) {
                throw new InvalidArgumentException($x->getMessage());
            }
            $s = Einladungen::abgleichen($k, $praxis);          // Auftrag gleich in den Briefkasten
            if (!$s['ok']) throw new InvalidArgumentException('Der Briefkasten ist gerade nicht erreichbar; der Fragebogen erscheint am Tablet, sobald die Verbindung wieder steht. ' . $s['meldung']);
            return Tablets::verbunden(Tablets::eins($tablet) ?? $t) ? 'tablet' : 'tablet-fern';
        }
        if ($weg === 'druck') {
            $queue = $k->druckerRollen()['bon'];
            if ($queue === '') throw new InvalidArgumentException('Kein Bondrucker zugeordnet: Einrichtung → Drucker → „Wofür welcher Drucker?“.');
            try {
                $k->drucken($queue, Bon::daten($k, $e, $praxis, $k->bonBreite()), 'Fragebogen QR', ['raw']);
            } catch (RuntimeException $x) {
                throw new InvalidArgumentException('Drucken nicht möglich: ' . $x->getMessage());
            }
        } else {
            try {
                Pad::zeigen($k, $e, $praxis);
            } catch (RuntimeException $x) {
                throw new InvalidArgumentException($x->getMessage());
            }
        }
        Einladungen::wegMerken($e['id'], $weg === 'druck' ? 'qr' : 'pad');
        return $weg === 'druck' ? 'gedruckt' : 'pad';
    };
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        // Für Seitenleiste und Morgenübersicht der Basis: nur Zahlen, keine Patientennamen.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['hinweise' => array_merge($r['lesen'] ? Einladungen::hinweise($base) : [], $r['scores'] ? Geri::hinweise($k, $base) : [])]);
    }
    if ($rel === '/patient-uebergabe' || $rel === '/uebergabe-einloesen') {
        // Patient im selben Tab an ein anderes Modul geben bzw. von dort übernehmen (PraxisherzUebergabe der Basis, mit T2med-Zugang).
        if ($methode !== 'POST' || !($r['start'] || $r['scores']) || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        try {
            if ($rel === '/patient-uebergabe') $json(['code' => Start::uebergeben($k, (string)($_POST['ziel'] ?? ''), (string)($_POST['kontext'] ?? ''))]);
            $_POST['code'] = Start::ausUebergabe($k, (string)($_POST['von'] ?? ''), (string)($_POST['code'] ?? ''), fb_fhir(), (string)($_SERVER['HTTP_HOST'] ?? ''));
            $rel = '/start-einloesen';
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['error' => $e->getMessage()], 409);
        }
    }
    if ($rel === '/start-einloesen') {
        if ($methode !== 'POST' || !($r['start'] || $r['scores']) || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        $p = Start::einloesen((string)($_POST['code'] ?? ''));
        if (!$p) $json(['error' => 'Startlink abgelaufen oder schon verwendet. Bitte erneut aus T2med öffnen.'], 410);
        if (isset($p['fehler'])) $json(['error' => $p['fehler']], 502);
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
        echo Ansicht::druck($k, $e, $praxis, $base);
        exit;
    }
    if (preg_match('#^/anlage/([A-Za-z0-9_-]{22})$#D', $rel, $m)) {      // Dokument, das der Patient mit dem Fragebogen hochgeladen hat
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['lesen']) $k->verweigern();
        header('Cache-Control: no-store');
        $a = Anlagen::eins($k, $m[1]);
        $pdf = $a ? Anlagen::pdf($k, $a) : null;
        if ($pdf === null) { http_response_code(404); echo 'Dieses Dokument gibt es hier nicht (mehr).'; exit; }
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="dokument.pdf"');
        echo $pdf;
        exit;
    }
    if (preg_match('#^/fester-link/(\d{1,9})\.pdf$#D', $rel, $m)) {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['vorlagen'] && !$r['einladen']) $k->verweigern();
        $l = FesteLinks::zumBogen((int)$m[1]);
        $b = Boegen::eins((int)$m[1]);
        if (!$l || !$b || (int)$l['an'] !== 1) { http_response_code(404); echo 'Für diesen Fragebogen ist kein fester Link eingeschaltet.'; exit; }
        header('Cache-Control: no-store');
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="qr-' . $l['name'] . '.pdf"');
        echo Pdf::festerLink($praxis, $b['titel'], FesteLinks::url($l));
        exit;
    }
    if ($rel === '/bewertung/aushang.pdf') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['bewertung']) $k->verweigern();
        $link = Bewertung::link($k, 'aushang');
        if ($link === '') { http_response_code(404); echo 'Der Briefkasten ist noch nicht verbunden.'; exit; }
        header('Cache-Control: no-store');
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="aushang-bewertung.pdf"');
        echo Pdf::aushang($praxis, $link, Bewertung::einstellungen()['einleitung']);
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
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 600001);
        $d = strlen($roh) <= 600000 ? json_decode($roh, true) : null;
        try {
            if (!is_array($d) || ($d['format'] ?? '') !== 'praxisherz-fragebogen' || !is_array($d['daten'] ?? null)) throw new InvalidArgumentException('Das ist keine Fragebogen-Datei von Praxisherz.');
            $id = Boegen::speichern(0, (string)($d['titel'] ?? ''), (string)($d['kurz'] ?? ''), false, $d['daten'], $wer);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'url' => $base . '/vorlagen?id=' . $id . '&ok=import']);
    }
    if ($rel === '/vorlagen/bild') {      // eigenes Bild für „Auf Bild zeichnen“: roh hinein, geprüft und verkleinert zurück; gespeichert wird es erst mit dem Fragebogen
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['vorlagen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $json(['ok' => true, 'bild' => Zeichenbild::verkleinern((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, Zeichenbild::HOCHLADEN_MAX + 1))]);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
    }
    if ($rel === '/vorlagen/vorschau') {      // Patientenansicht im Editor (iframe): dieselbe Seite wie im Briefkasten, ohne Daten; den Bogen schickt der Editor per postMessage
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['vorlagen']) $k->verweigern();
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; form-action 'none'; frame-ancestors 'self'; base-uri 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::vorschauSeite($base);
        exit;
    }
    if ($rel === '/vorlagen/entwurf') {       // Editor: Entwurf von selbst speichern und die Vorschau dazu liefern (nur=ansicht: nichts speichern)
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['vorlagen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $bid = (int)($_POST['id'] ?? 0);
        $inhalt = Entwurf::ausFormular($_POST);
        $antwort = ['ok' => true];
        try {
            if (($_POST['nur'] ?? '') !== 'ansicht') $antwort['entwurf'] = Entwurf::speichern((int)($_POST['entwurf'] ?? 0), $bid, (int)($_POST['stand'] ?? 0), (int)($_POST['version'] ?? 0), $inhalt, $wer);
            if (isset($antwort['entwurf'])) $antwort['aktiv'] = $antwort['entwurf']['aktiv'];
        } catch (InvalidArgumentException | RuntimeException $x) {
            $json(['error' => $x->getMessage()], $x instanceof PDOException ? 503 : 409);
        }
        $json($antwort + Entwurf::vorschau($inhalt, $bid > 0 ? (Boegen::eins($bid)['daten']['sprachen'] ?? []) : [], ['versicherung' => $_POST['als_vers'] ?? '', 'vertretung' => ($_POST['als_vertr'] ?? '') === '1']));
    }
    if ($rel === '/scores/export') {
        // Datei zum Weitergeben (ein Score oder alle); enthält nie Patientendaten.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['vorlagen']) $k->verweigern();
        $eins = isset($_GET['id']) ? Scores::eins((int)$_GET['id']) : null;
        if (isset($_GET['id']) && !$eins) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        $liste = $eins ? [$eins] : Scores::alle();
        if (!$liste) { http_response_code(404); echo 'Es gibt noch keinen Score.'; exit; }
        $name = $eins ? (preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $eins['titel']) ?: 'score')) ?: 'score') : 'alle-' . date('Y-m-d');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="score-' . trim($name, '-') . '.json"');
        echo Scores::export($liste);
        exit;
    }
    if ($rel === '/scores/import') {
        // Datei roh per fetch (Modul-PHP nimmt keine Formular-Uploads an), Suite-CSRF im Kopf. Übernommene Scores bleiben ausgeschaltet.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['vorlagen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 2000001);
        if (strlen($roh) > 2000000) $json(['error' => 'Die Datei ist zu groß (höchstens 2 MB).'], 413);
        try {
            $ids = Scores::import(json_decode($roh, true), $wer);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'url' => $base . '/vorlagen?art=scores&ok=' . (count($ids) === 1 ? 'score-import' : 'scores-import')]);
    }
    if ($rel === '/patient-karte') {
        // „Daten prüfen“ kennt erst die Basis mit PraxisherzDaten; Basis und Module werden getrennt aktualisiert, die Karte muss auch dazwischen antworten.
        $pruefen = $r['einladen'] && class_exists('PraxisherzDaten') ? ['aktionen' => Daten::aktionen($k, $wer, $praxis), 'pruefen' => static fn(array $p): ?array => Daten::stand($k, $p, $praxis)] : [];
        if (defined('PraxisherzKarte::MAX_VERLAUF')) $pruefen['uebersicht'] = static fn(array $p): array => \PraxisherzFragebogen\Uebersicht::daten($r, $base, $p, $k);      // Übersicht des Patienten
        if (defined('PraxisherzKarte::DATENSCHUTZ_MEHRERE')) {           // ältere Karten kennen nur die Signatur und zeigten sonst die falsche
            $pruefen['mehr'] = static fn(array $p): array => \PraxisherzFragebogen\Datenschutz::karte($r, $base, $p);
            $pruefen['aktionen'] = ($pruefen['aktionen'] ?? []) + ['widerrufen' => static fn(array $p): string => \PraxisherzFragebogen\Datenschutz::widerrufen($r['lesen'], $p)];
        }
        if (defined('PraxisherzKarte::T2MED')) {      // Kontaktdaten auf Klick nach T2med, mit dem Aufruf, den dieses Modul gerade hat
            $pruefen['t2med'] = ['fhir' => static fn(): Fhir => fb_fhir(), 'zugang' => static fn(string $kontext): ?string => $r['lesen'] ? Start::token($k, $kontext) : null];
        }
        PraxisherzKarte::beantworten(...[$k, static fn(array $p, string $vorgang): array => \PraxisherzFragebogen\Karte::zeilen($r, $base, $p, $vorgang), 'mehrzahl' => 'Fragebögen'] + $pruefen);
    }
    if ($rel === '/kontakt') {
        // Handynummer, E-Mail und Geschlecht des gewählten Patienten aus dem Verzeichnis der Basis (Vorbelegung beim Schicken). JSON, Suite-CSRF im Kopf.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$r['einladen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 2001);
        $d = strlen($roh) <= 2000 ? json_decode($roh, true) : null;
        if (!is_array($d)) $json(['error' => 'Ungültige Anfrage.'], 400);
        $text = static fn(string $f): string => is_string($d[$f] ?? null) ? $d[$f] : '';
        // Danach sagt die Seite, wem Nummer und Adresse gehören: die im Verzeichnis und, mit „telefon“/„email“, die gerade in den Feldern
        $kontakt = \PraxisherzFragebogen\Zentral::kontakt($text('nummer'), $text('name'), $text('geburtsdatum'));
        $wem = \PraxisherzFragebogen\Zentral::fremde($d, mb_substr($text('telefon'), 0, 40) ?: $kontakt['telefon'], mb_substr($text('email'), 0, 254) ?: $kontakt['email']);
        $kontakt['fremd'] = array_map(static fn(array $f): array => ['satz' => $f['satz'], 'marke' => $f['marke'], 'frage' => \PraxisherzPatienten::fremdFrage([$f])], $wem['fremd']);
        $t2 = Start::patient($text('kontext'));
        $kontakt['hinterlegt'] = \PraxisherzFragebogen\Zentral::hinterlegt($text('nummer'), $text('name'), $text('geburtsdatum'), mb_substr($text('telefon'), 0, 40), mb_substr($text('email'), 0, 254),
            $t2 ? ['telefon' => (string)($t2['telefon'] ?? ''), 'email' => (string)($t2['email'] ?? '')] : []) !== false;
        $kontakt['aendern'] = $wem['fremd'] && $wem['eintrag'] && $k->darfPatienten() ? '/verwaltung/patienten?id=' . (int)$wem['eintrag']['rid'] . '#fremd' : '';
        $json(['ok' => true] + $kontakt);
    }
    if ($rel === '/wartend') {
        // Über einen festen Link ausgefüllte Bögen, die zum gewählten Patienten passen (Karte unter der Patientenkarte); „nein“ = für ihn nicht mehr fragen.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$r['lesen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 2001);
        $d = strlen($roh) <= 2000 ? json_decode($roh, true) : null;
        if (!is_array($d)) $json(['error' => 'Ungültige Anfrage.'], 400);
        $text = static fn(string $f): string => is_string($d[$f] ?? null) ? mb_substr($d[$f], 0, 160) : '';
        $wen = ['nummer' => $text('nummer'), 'name' => $text('name'), 'geburtsdatum' => $text('geburtsdatum')];
        try { if ($text('nein') !== '') { FesteLinks::ablehnen($text('nein'), $wen); $json(['ok' => true]); } } catch (InvalidArgumentException $x) { $json(['error' => $x->getMessage()], 422); }
        // Suche unter „Ohne Patient“: Kontakt dieses Bogens gegen den gewählten Patienten
        if ($text('vergleich') !== '') { $e = FesteLinks::eins($text('vergleich')); $json(['ok' => $e !== null, 'kontakt' => $e ? FesteLinks::kontaktVergleich($k, $e, $wen) : []]); }
        $o = [];
        foreach (array_slice(FesteLinks::fuerPatient($wen), 0, 5) as $e) {
            $o[] = ['id' => $e['id'], 'titel' => $e['titel'], 'wann' => Ansicht::wann((int)$e['ausgefuellt']), 'kontakt' => FesteLinks::kontaktVergleich($k, Einladungen::eins((string)$e['id']) ?? $e, $wen)];
        }
        $json(['ok' => true, 'boegen' => $o]);
    }
    if ($rel === '/ki-entwurf') {
        // Fragebogen oder Score von der KI entwerfen lassen (Assistent der Basis). JSON, Suite-CSRF im Kopf, Recht „vorlagen“.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$r['vorlagen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if (!class_exists('PraxisherzKiEntwurf')) $json(['error' => 'Dafür ist eine neuere Basis nötig (Einrichtung → Updates).'], 422);
        $ki = \PraxisherzFragebogen\KiEntwurf::class;
        if (($_GET['art'] ?? '') === 'score') {
            \PraxisherzKiEntwurf::route($k, $ki::SCORE, [$ki, 'score'],
                static fn(array $e): string => $base . '/vorlagen?art=scores&score=' . $ki::scoreSpeichern($e, $wer) . '&ok=ki');
        }
        \PraxisherzKiEntwurf::route($k, $ki::BOGEN, [$ki, 'bogen'], static fn(array $e): string => $base . '/vorlagen?id=' . $ki::bogenSpeichern($e, $wer) . '&ok=ki');
    }
    if ($rel === '/tablet-stand') {
        // Seite mit dem Koppel-Code: Hat ein Tablet ihn inzwischen eingelöst? JSON {id}, Suite-CSRF im Kopf; fragt höchstens alle paar Sekunden beim Briefkasten nach.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$r['admin']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $d = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 1000), true);
        $id = is_array($d) && is_string($d['id'] ?? null) ? $d['id'] : '';
        $t = Tablets::eins($id);
        if ($t && Tablets::wartet($t) && Daten::nachsehen($k, $praxis)) $t = Tablets::eins($id);
        $json(['ok' => true, 'gekoppelt' => $t !== null && !Tablets::wartet($t)]);
    }
    if ($rel === '/auswahl') {
        // Kacheln beim Einladen: Stern und Reihenfolge je Benutzer, gespeicherte Gruppen für alle. JSON, Suite-CSRF im Kopf.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$r['einladen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 20001);
        $d = strlen($roh) <= 20000 ? json_decode($roh, true) : null;
        if (!is_array($d)) $json(['error' => 'Ungültige Anfrage.'], 400);
        try {
            $ids = static fn(mixed $l): array => is_array($l) ? array_values(array_filter($l, 'is_int')) : [];
            match ((string)($d['aktion'] ?? '')) {
                'favorit' => Auswahl::favorit($k->benutzer(), (int)($d['id'] ?? 0), ($d['an'] ?? false) === true),
                'ordnen' => Auswahl::ordnen($k->benutzer(), $ids($d['ids'] ?? null)),
                'gruppe-speichern' => Auswahl::gruppeSpeichern((string)($d['name'] ?? ''), $ids($d['boegen'] ?? null), $wer),
                'gruppe-loeschen' => Auswahl::gruppeLoeschen((int)($d['id'] ?? 0)),
                default => throw new InvalidArgumentException('Unbekannte Aktion.'),
            };
        } catch (InvalidArgumentException $x) {
            $json(['error' => $x->getMessage()], 422);
        }
        $json(['ok' => true, 'gruppen' => Auswahl::gruppen()]);
    }
    if ($rel === '/scores/api') {
        // Rechnen, Merken und Ablegen der Scores: JSON hin und zurück, Suite-CSRF im Kopf. Gerechnet wird nur hier auf dem Server.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 300001);
        $d = strlen($roh) <= 300000 ? json_decode($roh, true) : null;
        if (!is_array($d)) $json(['error' => 'Ungültige Anfrage.'], 400);
        $aktion = is_string($d['aktion'] ?? null) ? $d['aktion'] : '';
        $editor = in_array($aktion, ['probe', 'score-speichern'], true);
        if (!$r[$editor ? 'vorlagen' : 'scores']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $stand = static function (array $p) use ($k): array {
            $jetzt = time();
            $tage = Scores::einstellungen()['angaben_tage'];
            $angaben = [];
            foreach (Mappe::angaben($k, $p) as $n => $a) $angaben[$n] = $a + ['alt' => $a['z'] < $jetzt - $tage * 86400];
            $verlauf = Mappe::verlauf($k, $p);
            return ['patient' => ['name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum'], 'geschlecht' => $p['geschlecht'], 'alter' => $p['alter'], 't2med' => $p['kontext'] !== '', 'merkbar' => $p['schluessel'] !== '', 'ablegbar' => Mappe::ablegbar($p, $k) && $p['schluessel'] !== ''],
                'angaben' => $angaben, 'verlauf' => $verlauf, 'geri' => Geri::stand($p, $verlauf, $jetzt), 'liegen' => Geri::liegen($k, $jetzt), 'heute' => date('Y-m-d', $jetzt)];
        };
        try {
            $p = Mappe::patient($d['patient'] ?? []) ?? throw new InvalidArgumentException('Ungültige Anfrage.');
            $score = static function () use ($d): array {
                $s = Scores::eins((int)($d['score'] ?? 0));
                if (!$s || !$s['aktiv']) throw new InvalidArgumentException('Diesen Score gibt es nicht mehr oder er ist ausgeschaltet. Bitte die Seite neu laden.');
                return $s;
            };
            $antworten = is_array($d['antworten'] ?? null) ? $d['antworten'] : [];
            switch ($aktion) {
                case 'laden':
                    Mappe::aufraeumen();
                    Mappe::ausFragebogen($k, $p);
                    $json($stand($p));
                case 'rechnen':
                    $s = $score();
                    $json(Scores::rechnen($s['titel'], $s['daten'], $antworten, $p, null, $d['kommentar'] ?? ''));
                case 'speichern':
                    Mappe::speichern($k, $p, $score(), $antworten, $wer, null, $d['kommentar'] ?? '');
                    $json(['ok' => true] + $stand($p));
                case 'angabe':
                    if ($p['schluessel'] === '') throw new InvalidArgumentException('Zum Merken bitte Name und Geburtsdatum des Patienten angeben.');
                    $name = is_string($d['name'] ?? null) ? $d['name'] : '';
                    Mappe::angabenSetzen($k, $p, [$name => Mappe::angabeWert($name, $d['wert'] ?? null)], 'eingabe');
                    $json(['ok' => true] + $stand($p));
                case 'loeschen':
                    Mappe::loeschen($k, $p, (int)($d['id'] ?? 0), $wer, $r['loeschen']);
                    $json(['ok' => true] + $stand($p));
                case 'ablegen':
                    $ids = is_array($d['ids'] ?? null) ? $d['ids'] : [];
                    if (($d['steht'] ?? false) === true) { Mappe::steht($k, $p, $ids); $json(['ok' => true, 'abgelegt' => 0, 'weg' => ''] + $stand($p)); }
                    $n = Mappe::ablegen($k, fb_fhir(), $p, $ids, null, ($d['nachgesehen'] ?? false) === true);
                    $json(['ok' => true, 'abgelegt' => $n, 'weg' => Mappe::$weg] + $stand($p));
                case 'geri-rechnen':
                    $json(['ok' => true] + Geri::rechnen($p, Geri::pruefen($antworten), Mappe::verlauf($k, $p), time()));
                case 'geri-speichern':
                    // Nur speichern: In die Akte geht es danach mit geri-ablegen, sobald die Zeit für „Rückgängig“ vorbei ist (geri.js).
                    $id = Geri::speichern($k, $p, $antworten, $wer, (int)($d['zuletzt'] ?? 0), is_array($d['fuer'] ?? null) ? $d['fuer'] : [], null, ($d['akte'] ?? false) === true);
                    $json(['ok' => true, 'id' => $id] + $stand($p));
                case 'geri-vorlage':
                    // Leeres Blatt für den Uhrentest gleich auf den Bürodrucker; ohne Drucker öffnet die Seite das PDF (unten, /scores/uhrentest.pdf).
                    $drucker = Geri::drucker($k);
                    if ($drucker === '') throw new InvalidArgumentException('Es ist kein Praxisdrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“).');
                    $pdf = Geri::vorlage($p, is_array($d['fuer'] ?? null) ? $d['fuer'] : []);
                    try { $k->drucken($drucker, $pdf, 'Uhrentest', ['media=A4']); } catch (RuntimeException $x) { throw new InvalidArgumentException('Drucken nicht möglich: ' . $x->getMessage()); }
                    $json(['ok' => true]);
                case 'geri-ohne-akte':
                    Mappe::ohneAkte($k, (int)($d['id'] ?? 0));
                    $json(['ok' => true] + $stand($p));
                case 'geri-zurueck':
                    Geri::zurueck($k, $p, (int)($d['id'] ?? 0), $wer);
                    $json(['ok' => true] + $stand($p));
                case 'geri-ablegen':
                    $n = Geri::ablegen($k, fb_fhir(), $p, (int)($d['id'] ?? 0));
                    $json(['ok' => true, 'abgelegt' => $n, 'weg' => $n ? Mappe::$weg : ''] + $stand($p));
                case 'favorit':
                    Scores::favorit($k->benutzer(), (int)($d['score'] ?? 0), ($d['an'] ?? false) === true);
                    $json(['ok' => true, 'favoriten' => Scores::favoriten($k->benutzer())]);
                case 'probe':
                    // Editor: Beschreibung prüfen und mit den Beispielwerten rechnen, ohne etwas zu speichern.
                    $daten = Scores::pruefen(is_array($d['daten'] ?? null) ? $d['daten'] : []);
                    $titel = trim((string)($d['titel'] ?? '')) !== '' ? mb_substr(trim((string)$d['titel']), 0, 80) : 'Score';
                    $json(['ok' => true, 'daten' => $daten, 'braucht' => ScoreAnsicht::braucht($daten), 'ergebnis' => Scores::rechnen($titel, $daten, $antworten, $p, null, $d['kommentar'] ?? '')]);
                case 'score-speichern':
                    $id = Scores::speichern((int)($d['id'] ?? 0), (string)($d['titel'] ?? ''), (string)($d['kurz'] ?? ''), ($d['aktiv'] ?? false) === true, is_array($d['daten'] ?? null) ? $d['daten'] : [], $wer);
                    $json(['ok' => true, 'id' => $id, 'url' => $base . '/vorlagen?art=scores&ok=score']);
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
    }

    if ($rel === '/scores/uhrentest.pdf') {
        // Vorlage für den Uhrentest im neuen Tab. Nur per Formular (POST): So steht nie ein Name oder Geburtsdatum in der Adresse; der Patient kommt aus dem Aufruf bzw. der Mappe.
        if ($methode !== 'POST') { http_response_code(405); echo 'Nur POST.'; exit; }
        if (!$r['scores'] || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $k->verweigern();
        $d = json_decode(is_string($_POST['auftrag'] ?? null) ? $_POST['auftrag'] : '', true);
        try {
            $pdf = Geri::vorlage(Mappe::patient($d['patient'] ?? null) ?? throw new InvalidArgumentException('Ungültige Anfrage.'), is_array($d['fuer'] ?? null) ? $d['fuer'] : []);
        } catch (InvalidArgumentException $x) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            echo $x->getMessage();
            exit;
        }
        header('Content-Type: application/pdf');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: inline; filename="Uhrentest.pdf"');
        header('Cache-Control: no-store');
        echo $pdf;
        exit;
    }

    if ($rel === '/einstellungen') Daten::geraeteMelden($k);       // Auswahl „Daten prüfen an“ (Einrichtung → Arbeitsplätze → PCs)
    if ($rel === '') $rel = '/';
    if ($rel === '/' && !$r['start'] && $methode === 'GET') { header('Location: ' . $base . ($r['scores'] ? '/scores' : ($r['vorlagen'] ? '/vorlagen' : '/bewertung')), true, 303); exit; }
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (!$r[Ansicht::SEITEN[$rel][2]]) $k->verweigern();

    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $aktion = (string)($_POST['aktion'] ?? '');
        $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
        $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht.');
        $zurueck = $base . '/' . (isset($_POST['reiter']) && isset(Einladungen::REITER[$_POST['reiter']]) ? '?reiter=' . $_POST['reiter'] : '');
        // SMS und E-Mail an Patienten bleiben ein paar Sekunden liegen, solange „Rückgängig“ dasteht
        $warten = method_exists($k, 'rueckWarten') ? $k->rueckWarten() : 0;
        try {
            // Ohne Patient (fester Link) geht nur zuordnen, „nein“ und löschen – nichts davon kommt vorher in eine Akte
            if (in_array($aktion, ['freigeben', 'ablegen', 'archivieren', 'zurueckholen', 'versand-melden', 'kontakt-wahl', 'uebersetzen', 'anlage-ablegen', 'anlage-nachgesehen'], true) && FesteLinks::eins($id)) throw new InvalidArgumentException('Bitte den Fragebogen zuerst einem Patienten zuordnen.');
            switch ($aktion) {
                case 'fest-zuordnen':
                case 'fest-nein':
                    $darf($r['lesen']);
                    if (($_POST['vorschlag'] ?? '') === '1') {
                        // Vorschlag aus dem Verzeichnis: hier noch einmal nachschlagen, nie aus dem Formular
                        $e = FesteLinks::eins($id) ?? throw new InvalidArgumentException('Dieser Fragebogen ist schon zugeordnet oder gelöscht.');
                        $wen = FesteLinks::vorschlag($e) ?? throw new InvalidArgumentException('Der Vorschlag gilt nicht mehr. Bitte den Patienten suchen.');
                    } else {
                        $t2 = Start::patient((string)($_POST['kontext'] ?? ''));
                        $wen = $t2 ? ['pid' => $t2['pid'], 'nummer' => (string)($t2['nummer'] ?? ''), 'name' => $t2['name'], 'geburtsdatum' => $t2['geburtsdatum'], 'geschlecht' => (string)($t2['geschlecht'] ?? '')]
                            : ['nummer' => (string)($_POST['nummer'] ?? ''), 'name' => (string)($_POST['name'] ?? ''), 'geburtsdatum' => (string)($_POST['geburtsdatum'] ?? '')];
                    }
                    if ($aktion === 'fest-nein') { FesteLinks::ablehnen($id, $wen); fb_weiter($base . '/?reiter=ohne&id=' . $id, 'fest-nein'); }
                    $mitKontakt = FesteLinks::zuordnen($k, $id, $wen, $wer, ($_POST['kontakt'] ?? '') === '1');
                    fb_weiter($base . '/?reiter=ausgefuellt&id=' . $id, $mitKontakt ? 'zugeordnet' : 'zugeordnet-ohne');
                case 'fest-schalten':
                    $darf($r['vorlagen']);
                    $an = ($_POST['an'] ?? '') === '1';
                    FesteLinks::schalten($k, (int)$id, $an);
                    if (Postfach::eingerichtet()) Einladungen::abgleichen($k, $praxis);      // gleich in den Briefkasten, damit der Link sofort gilt
                    fb_weiter($base . '/vorlagen?id=' . (int)$id . '#fester-link', $an ? 'fest-an' : 'fest-aus');
                case 'einladen':
                    $darf($r['einladen']);
                    [$weg, $tablet] = $wegLesen(['qr', 'druck', 'pad', 'sms', 'email'], 'qr');
                    if ($weg === 'tablet' && !Tablets::eins($tablet)) throw new InvalidArgumentException('Dieses Tablet gibt es nicht mehr.');
                    $t2 = Start::patient((string)($_POST['kontext'] ?? ''));
                    // Patientennummer aus einem Auftrag per GDT (ohne T2med-ID): damit geht der Bogen auch später noch per GDT zurück.
                    $patient = $t2 ? ['pid' => $t2['pid'], 'name' => $t2['name'], 'geburtsdatum' => $t2['geburtsdatum'], 'nummer' => (string)($t2['nummer'] ?? ''),
                            'geschlecht' => (string)($t2['geschlecht'] ?? '') !== '' ? (string)$t2['geschlecht'] : (string)($_POST['geschlecht'] ?? '')]        // T2med kennt es nicht: Verzeichnis oder Wahl
                        : ['pid' => '', 'name' => (string)($_POST['name'] ?? ''), 'geburtsdatum' => (string)($_POST['geburtsdatum'] ?? ''), 'geschlecht' => (string)($_POST['geschlecht'] ?? ''), 'nummer' => (string)($_POST['nummer'] ?? '')];
                    if ($t2) $patient['t2med'] = ['telefon' => (string)($t2['telefon'] ?? ''), 'email' => (string)($t2['email'] ?? '')];       // dort hinterlegt (Zentral::hinterlegt)
                    $patient['telefon'] = trim((string)($_POST['telefon'] ?? '')) !== '' ? (string)$_POST['telefon'] : (string)($t2['telefon'] ?? '');
                    $patient['email'] = trim((string)($_POST['email'] ?? '')) !== '' ? (string)$_POST['email'] : (string)($t2['email'] ?? '');
                    // Fehlt das Geburtsdatum (das Formular sagt es), geht der Bogen ohne die Sperre hinaus; am Tablet braucht der Patient es zum Anmelden.
                    $patient['ohne_geb'] = trim((string)$patient['geburtsdatum']) === '';
                    if ($weg === 'tablet' && $patient['ohne_geb']) throw new InvalidArgumentException('Am Tablet tippt der Patient sein Geburtsdatum ein. Bitte oben eintragen.');
                    if ($weg === 'sms' && Einladungen::handy((string)$patient['telefon']) === '') throw new InvalidArgumentException('Für den Versand per SMS fehlt eine gültige Handynummer.');
                    if ($weg === 'email' && trim((string)$patient['email']) === '') throw new InvalidArgumentException('Für den Versand per E-Mail fehlt die E-Mail-Adresse.');
                    \PraxisherzFragebogen\Zentral::fremdPruefen($patient, [$weg, ($_POST['sms_code'] ?? '') === '1' ? 'sms' : ''], (string)$patient['telefon'], (string)$patient['email'], $_POST['fremd'] ?? '');
                    // Gewählte Bögen (Kacheln mit Haken, ältere Formulare: ein „bogen“) in der Reihenfolge des Korbs (reihenfolge = Kennungen mit Komma).
                    $wahl = is_array($_POST['boegen'] ?? null) ? array_values(array_filter($_POST['boegen'], 'is_string')) : (is_string($_POST['bogen'] ?? null) ? [$_POST['bogen']] : []);
                    $folge = array_values(array_filter(explode(',', (string)($_POST['reihenfolge'] ?? '')), 'ctype_digit'));
                    $wahl = array_values(array_unique(array_merge(array_values(array_intersect($folge, $wahl)), $wahl)));
                    // Je Bogen die Wahl aus der Zeile: Gesetzlich | Privat | Patient fragen und der Schalter „Vertretung“. Ohne Wahl gilt das Verzeichnis, sonst fragt der Bogen den Patienten (Einladungen::anlegen).
                    foreach ($wahl as $bid) {
                        if (!($wb = Boegen::eins((int)$bid)) || !array_filter($ww = Wege::wahl(['versicherung' => Boegen::versicherung($wb) ?? ''] + $wb['daten']))) continue;
                        $v = is_string($_POST['vers'][$bid] ?? null) ? $_POST['vers'][$bid] : '';
                        if ($v === Wege::FRAGEN && ($_POST['vers_selbst'] ?? '') !== '1') $v = '';      // nur die Vorgabe, nicht bewusst gewählt: erst im Verzeichnis nachsehen
                        $patient['wege'][(int)$bid] = ['versicherung' => $v, 'vertretung' => ($_POST['vertr'][$bid] ?? '') === '1', 'selbst' => ($_POST['vers_selbst'] ?? '') === '1'];
                    }
                    $neu = Einladungen::anlegen($k, $wahl, $patient, ($_POST['sms_code'] ?? '') === '1', $wer);
                    if (Postfach::eingerichtet()) Einladungen::abgleichen($k, $praxis);       // gleich in den Briefkasten, damit der Link sofort gilt
                    $e = Einladungen::eins($neu['id']);
                    $fehler = '';
                    $direkt = in_array($weg, ['druck', 'pad', 'tablet'], true);
                    $gut = match ($weg) { 'qr' => 'eingeladen', 'druck' => 'gedruckt', 'pad' => 'pad', 'tablet' => 'tablet', default => 'gesendet' };
                    try {
                        if (Postfach::eingerichtet()) {
                            // Der SMS-Code (falls verlangt) geht immer per SMS; der Link je nach Wahl.
                            Einladungen::verschicken($k, $e, in_array($weg, ['sms', 'email'], true) ? [$weg] : [], $neu['code'], $praxis, in_array($weg, ['sms', 'email'], true) ? $warten : 0, true);
                            if ($direkt) $gut = $ausgeben($e, $weg, $tablet);
                        } elseif ($neu['code'] !== '' || $weg !== 'qr') {
                            $fehler = 'Die Einladung ist angelegt, aber noch nicht ' . ($direkt ? 'ausgegeben' : 'verschickt') . ': Der Briefkasten ist nicht verbunden (Einstellungen → Briefkasten).';
                        }
                    } catch (InvalidArgumentException | RuntimeException $x) {
                        $fehler = 'Die Einladung ist angelegt, aber ' . ($weg === 'druck' ? 'das Drucken' : ($weg === 'pad' ? 'die Anzeige am Pad' : ($weg === 'tablet' ? 'das Schicken ans Tablet' : 'das Verschicken'))) . ' scheiterte: ' . $x->getMessage();
                    }
                    fb_weiter($base . '/?reiter=verschickt&id=' . $neu['id'], $fehler === '' ? $gut : '', $fehler);
                case 'senden':
                    $darf($r['einladen']);
                    $e = Einladungen::eins($id);
                    if (!$e || $e['status'] !== 'offen') throw new InvalidArgumentException('Die Einladung ist nicht im Briefkasten.');
                    [$weg, $tablet] = $wegLesen(['sms', 'email', 'druck', 'pad'], 'sms');
                    $gut = 'gesendet';
                    if (in_array($weg, ['sms', 'email'], true) && isset($_POST['angabe'])) {     // Nummer oder Adresse fehlte und steht jetzt im Feld
                        Einladungen::angabeNachtragen($id, $weg, (string)$_POST['angabe']);
                        $e = Einladungen::eins($id);
                    }
                    if (in_array($weg, ['druck', 'pad', 'tablet'], true)) $gut = $ausgeben($e, $weg, $tablet);
                    else {
                        try { \PraxisherzFragebogen\Zentral::fremdPruefen($e, [$weg], (string)$e['telefon'], (string)$e['email'], $_POST['fremd'] ?? ''); }
                        catch (InvalidArgumentException $x) { fb_weiter($base . '/?reiter=verschickt&id=' . $id, '', $x->getMessage()); }       // an der Einladung steht es dann über dem Knopf
                        Einladungen::verschicken($k, $e, [$weg], '', $praxis, $warten);
                    }
                    fb_weiter($base . '/?reiter=verschickt&id=' . $id, $gut);
                case 'geb-aendern':
                    // Der Patient sagt, sein Geburtsdatum werde nicht angenommen: am selben Link ändern und auf Wunsch gleich noch einmal schicken
                    $darf($r['einladen']);
                    $zurueck = $base . '/?reiter=verschickt&id=' . $id;
                    try { Einladungen::gebAendern($id, (string)($_POST['geburtsdatum'] ?? ''), $wer); }
                    catch (InvalidArgumentException $x) { fb_weiter($zurueck, '', $x->getMessage()); }
                    $e = Einladungen::eins($id);
                    $amTablet = '';
                    if ($e && (string)$e['tablet'] !== '') {       // der Auftrag am Tablet prüft noch das alte Datum
                        try { Tablets::schicken($k, (string)$e['tablet'], $e); }
                        catch (InvalidArgumentException | RuntimeException $x) { $amTablet = 'Geburtsdatum geändert, aber nicht am Tablet: ' . $x->getMessage(); }
                    }
                    $s = Einladungen::abgleichen($k, $praxis);
                    $e = Einladungen::eins($id);
                    if (!$s['ok'] || !$e || $e['status'] !== 'offen') fb_weiter($zurueck, '', 'Geburtsdatum geändert, aber noch nicht im Briefkasten; bis dahin gilt dort das alte. Bitte erst danach schicken. ' . $s['meldung']);
                    [$weg] = $wegLesen(['sms', 'email'], '');
                    if ($weg === '') fb_weiter($zurueck, $amTablet === '' ? ((string)$e['anhang'] !== '' ? 'geb-neu' : 'geb-neu-alt') : '', $amTablet);
                    try {
                        \PraxisherzFragebogen\Zentral::fremdPruefen($e, [$weg], (string)$e['telefon'], (string)$e['email'], $_POST['fremd'] ?? '');
                        Einladungen::verschicken($k, $e, [$weg], '', $praxis, $warten);
                    } catch (InvalidArgumentException | RuntimeException $x) { fb_weiter($zurueck, '', 'Geburtsdatum geändert, aber nicht noch einmal verschickt: ' . $x->getMessage()); }
                    fb_weiter($zurueck, $amTablet === '' ? 'gesendet' : '', $amTablet);
                case 'senden-zurueck':
                    $darf($r['einladen']);
                    $art = Einladungen::zuruecknehmen($k, $id);
                    if ($art === 'neu' && Postfach::eingerichtet()) Einladungen::abgleichen($k, $praxis);     // Link gleich ungültig
                    fb_weiter($art === 'neu' ? $base . '/' : $base . '/?reiter=verschickt&id=' . $id, 'zurueckgenommen');
                case 'tablet-weg':
                    $darf($r['einladen']);
                    $e = Einladungen::eins($id);
                    if ($e) { Tablets::wegnehmen($e); Einladungen::abgleichen($k, $praxis); }
                    fb_weiter($base . '/?reiter=verschickt&id=' . $id, 'tablet-weg');
                case 'tablet-neu':
                    $darf($r['admin']);
                    $tid = Tablets::anlegen($k, (string)($_POST['name'] ?? ''));
                    Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/einstellungen?tablet=' . $tid . '#tablets', 'tablet-neu');
                case 'tablet-name':
                    $darf($r['admin']);
                    Tablets::umbenennen($id, (string)($_POST['name'] ?? ''));
                    Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/einstellungen?tablet=' . rawurlencode($id) . '#tablets', 'tablet-name');
                case 'tablet-koppeln':
                    $darf($r['admin']);
                    Tablets::neuKoppeln($k, $id);
                    Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/einstellungen?tablet=' . rawurlencode($id) . '#tablets', 'tablet-koppeln');
                case 'tablet-loeschen':
                    $darf($r['admin']);
                    Tablets::loeschen($id);
                    Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/einstellungen#tablets', 'tablet-geloescht');
                case 'bewertung-speichern':
                    $darf($r['vorlagen'] || $r['admin']);
                    Bewertung::speichern($_POST);
                    Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/bewertung?ansicht=fragen', 'bewertung');
                case 'bewertung-loeschen':
                    $darf($r['loeschen']);
                    Bewertung::loeschen((int)($_POST['nr'] ?? 0));
                    fb_weiter($base . '/bewertung' . (isset(Bewertung::ZEITEN[$_POST['zeit'] ?? '']) ? '?zeit=' . $_POST['zeit'] : ''), 'bewertung-weg');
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
                    fb_weiter($base . '/?reiter=' . Einladungen::reiter($e['status'], (int)$e['archiviert'], (string)$e['vertretung']), 'weg');
                case 'pad-weg':
                    $darf($r['einladen']);
                    $e = Einladungen::eins($id);
                    if ($e) Pad::wegnehmen((string)$e['pad']);
                    fb_weiter($base . '/?reiter=verschickt&id=' . $id, 'pad-weg');
                case 'warn-gesehen':
                    $darf($r['warnzeichen']);
                    PraxisherzFragebogen\Warnzeichen::gesehen($id, $wer);
                    fb_weiter($base . '/?id=' . $id, 'warn-gesehen');
                case 'warn-zurueck':
                    $darf($r['warnzeichen']);
                    PraxisherzFragebogen\Warnzeichen::zurueck($k, $id, $wer);
                    fb_weiter($base . '/?id=' . $id, 'warn-zurueck');
                case 'archivieren':
                case 'zurueckholen':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    Einladungen::archivieren($id, $aktion === 'archivieren');
                    fb_weiter($base . '/?reiter=' . ($aktion === 'archivieren' ? 'archiv' : Einladungen::reiter((string)($e['status'] ?? ''))), $aktion === 'archivieren' ? 'archiviert' : 'zurueckgeholt');
                case 'kontakt-bestaetigen':
                    $darf($r['lesen']);
                    FesteLinks::bestaetigen($k, $id, $wer);
                    $e = Einladungen::eins($id);
                    fb_weiter($base . '/?reiter=' . ((int)($e['archiviert'] ?? 0) === 1 ? 'archiv' : Einladungen::reiter((string)($e['status'] ?? ''))) . '&id=' . $id, 'kontakt-geklaert');
                case 'patient-waehlen':
                    $darf($r['lesen']);
                    \PraxisherzFragebogen\Vorsorge::waehlen($k, $id, (string)($_POST['nummer'] ?? ''));
                    fb_weiter($base . '/?reiter=' . Einladungen::reiter((string)(Einladungen::eins($id)['status'] ?? '')) . '&id=' . $id, 'patient-gewaehlt');
                case 'versand-melden':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    if (!$e || (int)$e['geb_ok'] !== 1) throw new InvalidArgumentException('Erst das Geburtsdatum prüfen und freigeben.');
                    $antworten = Einladungen::antworten($k, $e);
                    $erneut = !empty($antworten['bestaetigt']) && (int)$e['zentral_offen'] !== 1;      // schon gemeldet: Vermerk am Bogen bleibt, wie er war
                    $antworten = \PraxisherzFragebogen\Bekannt::auffrischen($k, $e, $antworten, $erneut);
                    if (!empty($antworten['ungeprueft'])) throw new InvalidArgumentException('Das Verzeichnis ist gerade nicht lesbar. Bitte gleich noch einmal versuchen.');
                    $zentral = $erneut ? \PraxisherzFragebogen\Zentral::melden($e, $antworten) : \PraxisherzFragebogen\Zentral::meldenMerken($e, $antworten);
                    \PraxisherzFragebogen\Vertrag::melden($e, $antworten);
                    if (!\PraxisherzFragebogen\Rechnungsversand::melden($e, $antworten) && !$zentral) throw new InvalidArgumentException('Nicht weitergegeben: keine Wahl im Bogen, kein Geburtsdatum oder Kasse und Verzeichnis sind nicht erreichbar.');
                    fb_weiter($base . '/?reiter=ausgefuellt&id=' . $id, 'versand-gemeldet');
                case 'freigeben':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    Einladungen::freigeben($id, $wer, $e && Einladungen::gebFehlte($e) ? (string)(Einladungen::antworten($k, $e)['geburtsdatum'] ?? '') : '');
                    if (($e = Einladungen::eins($id)) && (int)$e['geb_ok'] === 1) { \PraxisherzFragebogen\Bekannt::auffrischen($k, $e, Einladungen::antworten($k, $e)); \PraxisherzFragebogen\Rechnungsversand::melden($e, Einladungen::antworten($k, $e)); \PraxisherzFragebogen\Vertrag::melden($e, Einladungen::antworten($k, $e)); \PraxisherzFragebogen\Zentral::meldenMerken($e, Einladungen::antworten($k, $e)); \PraxisherzFragebogen\Lehranmeldung::melden($e, Einladungen::antworten($k, $e)); \PraxisherzFragebogen\Vorsorge::melden($e, Einladungen::antworten($k, $e)); }
                    // „Geprüft – freigeben und ablegen“: weiter wie „In T2med ablegen“ (gleiche Prüfungen), sonst zurück zum Bogen
                    if (($_POST['und'] ?? '') !== 'ablegen') fb_weiter($base . '/?reiter=ausgefuellt&id=' . $id, 'frei');
                    // kein break: weiter mit „ablegen“
                case 'ablegen':
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    if (!$e || !($e['status'] === 'ausgefuellt' || ($e['status'] === 'abgelegt' && Uebertragung::marke($e)->fehlt()))) throw new InvalidArgumentException('Dieser Fragebogen ist nicht (mehr) zum Ablegen bereit.');
                    if ((int)$e['geb_ok'] === 0) throw new InvalidArgumentException('Bitte erst das Geburtsdatum prüfen und freigeben.');
                    $kontext = (string)($_POST['kontext'] ?? '');
                    $p = Start::patient($kontext);
                    if ($p !== null && !Start::passt($e, $p)) throw new InvalidArgumentException('Der in T2med geöffnete Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.');
                    // Aufruf aus T2med, sonst Device Flow, sonst GDT (Kette der Basis)
                    try {
                        $erg = Uebertragung::ablegen($k, fb_fhir(), $e, $p ?? Uebertragung::kontextFuer($e), $praxis, $wer, ($_POST['akte'] ?? '') === '1');
                    } catch (RuntimeException $x) {
                        throw new InvalidArgumentException($x->getMessage());
                    }
                    $extra = $erg['extra']; $nicht = $erg['nicht'];
                    if ($nicht) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, '', 'Das PDF liegt in der Akte. ' . implode(' ', $extra) . ' Nicht geklappt – ' . implode(' ', $nicht));
                    if ($erg['kontakt']) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, 'kontakt-frage');
                    if (isset(Anlagen::offenJe()[$id])) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, 'abgelegt-dokumente');      // erst dessen Dokumente, dann der nächste
                    // Gleich der nächste ausgefüllte Bogen (Entscheidung des Nutzers 21.12.2026), Bestätigung darüber – außer am abgelegten steht noch etwas zu tun
                    $naechster = $erg['lesen'] ? '' : Einladungen::naechster($p);
                    if ($erg['weg'] !== 'fhir') fb_weiter($base . ($naechster !== '' ? '/?reiter=ausgefuellt&id=' . $naechster : '/?reiter=abgelegt&id=' . $id), 'abgelegt-weg' . ($naechster !== '' ? '-weiter' : ''));
                    fb_weiter($base . '/?reiter=ausgefuellt' . ($naechster !== '' ? '&id=' . $naechster : ''), ($extra ? 'abgelegt-mehr' : 'abgelegt') . ($naechster !== '' ? '-weiter' : ''));
                case 'anlage-ablegen':
                case 'anlage-nachgesehen':
                case 'anlage-name':
                case 'anlage-verwerfen':
                    // Dokumente vom Patienten: jedes für sich prüfen und als eigene PDF ablegen
                    $darf($r['lesen']);
                    $aid = is_string($_POST['anlage'] ?? null) ? $_POST['anlage'] : '';
                    $a = Anlagen::eins($k, $aid);
                    if (!$a || $a['einladung'] !== $id) throw new InvalidArgumentException('Dieses Dokument gibt es hier nicht (mehr).');
                    $e = Einladungen::eins($id) ?? throw new InvalidArgumentException('Fragebogen nicht gefunden.');
                    $zurueck = $base . '/?reiter=' . Einladungen::reiter((string)$e['status'], (int)$e['archiviert'], (string)$e['vertretung']) . '&id=' . $id . '#dokumente';
                    if ($aktion === 'anlage-name') { Anlagen::umbenennen($k, $aid, (string)($_POST['name'] ?? '')); fb_weiter($zurueck, 'anlage-name'); }
                    if ($aktion === 'anlage-verwerfen') { Anlagen::verwerfen($k, $aid, $wer); fb_weiter($zurueck, 'anlage-verworfen'); }
                    if ($aktion === 'anlage-nachgesehen') {
                        $ja = match ($_POST['wahl'] ?? '') { 'ja' => true, 'nein' => false, default => throw new InvalidArgumentException('Bitte „Ja“ oder „Nein“ wählen.') };
                        Anlagen::nachgesehen($k, $aid, $ja, (string)($_POST['stand'] ?? ''), $wer);
                        fb_weiter($zurueck, $ja ? 'anlage-ja' : 'anlage-nein');
                    }
                    if (($_POST['name'] ?? '') !== $a['name']) throw new InvalidArgumentException('Die Bezeichnung wurde inzwischen geändert. Bitte noch einmal ansehen und dann ablegen.');
                    try { $satz = Anlagen::ablegen($k, fb_fhir(), $aid, Start::patient((string)($_POST['kontext'] ?? '')), $wer); }
                    catch (RuntimeException $x) { throw new InvalidArgumentException($x->getMessage()); }
                    fb_weiter($zurueck, $satz === '' ? 'anlage-abgelegt' : 'anlage-abgelegt-weg');
                case 'ablage-nachgesehen':
                    // „Steht der Eintrag in T2med?“ nach einem Abbruch oder ohne Antwort von T2med; danach geht gleich hinaus, was noch fehlt
                    $darf($r['lesen']);
                    $ja = match ($_POST['wahl'] ?? '') { 'ja' => true, 'nein' => false, default => throw new InvalidArgumentException('Bitte „Ja“ oder „Nein“ wählen.') };
                    try {
                        $erg = Uebertragung::nachgesehen($k, fb_fhir(), $id, $ja, (string)($_POST['stand'] ?? ''), $praxis, $wer);
                    } catch (RuntimeException $x) {
                        throw new InvalidArgumentException('Vermerkt. ' . $x->getMessage());
                    }
                    if ($erg && $erg['nicht']) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, '', 'Vermerkt. Nicht geklappt – ' . implode(' ', $erg['nicht']));
                    fb_weiter($base . '/?reiter=abgelegt&id=' . $id, $erg && $erg['kontakt'] ? 'kontakt-frage' : 'nachgesehen');
                case 'kontakt-wahl':
                    // Neue Telefonnummer/E-Mail: „ja“ = in T2med ersetzen, „nein“ = nur als Akteneintrag; sofort, wenn ein T2med-Zugang da ist, sonst später automatisch.
                    $darf($r['lesen']);
                    $e = Einladungen::eins($id);
                    if (!$e) throw new InvalidArgumentException('Fragebogen nicht gefunden.');
                    if (($_POST['wahl'] ?? '') === 'da') {
                        Uebertragung::kontaktErledigt($k, $e);
                        fb_weiter($base . '/?reiter=abgelegt&id=' . $id, 'kontakt-nein');
                    }
                    Uebertragung::waehlen($k, $e, (string)($_POST['wahl'] ?? ''), (string)($_POST['stand'] ?? ''));
                    try {
                        [$p, $token] = Uebertragung::zugang($k, fb_fhir(), $e, Uebertragung::kontextFuer($e));
                        if ($p === null) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, 'kontakt-spaeter');
                        // Steht in T2med inzwischen etwas anderes als angezeigt: mit dem frischen Stand noch einmal fragen
                        if (!Uebertragung::kontaktAusfuehren($k, fb_fhir(), Einladungen::eins($id) ?? $e, $p, $token)) fb_weiter($base . '/?reiter=abgelegt&id=' . $id, 'kontakt-geaendert');
                    } catch (PraxisherzUnklar $x) {
                        throw new InvalidArgumentException($x->getMessage());
                    } catch (RuntimeException $x) {
                        throw new InvalidArgumentException('In T2med nicht geklappt: ' . $x->getMessage() . ' Die Wahl bleibt gemerkt und wird später erneut versucht.');
                    }
                    fb_weiter($base . '/?reiter=abgelegt&id=' . $id, ['ja' => 'kontakt-ja', 'zusatz' => 'kontakt-zusatz'][(string)($_POST['wahl'] ?? '')] ?? 'kontakt-nein');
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
                    $ziel = ($_POST['zurueck'] ?? '') === 'einstellungen' && $r['admin'] ? $base . '/einstellungen#briefkasten' : $base . '/';
                    if (!Postfach::eingerichtet()) fb_weiter($ziel, '', 'Der Briefkasten ist noch nicht verbunden (Einstellungen → Briefkasten).');
                    fb_weiter($ziel, $s['ok'] ? 'abgleich' : '', $s['ok'] ? '' : $s['meldung']);
                case 'bogen-speichern':
                    $darf($r['vorlagen']);
                    $bid = (int)($_POST['id'] ?? 0);
                    $inhalt = Entwurf::ausFormular($_POST);
                    $eid = (int)($_POST['entwurf'] ?? 0);
                    try {
                        Entwurf::uebernehmen($eid, $bid, (int)($_POST['stand'] ?? 0), $inhalt, $wer);
                    } catch (InvalidArgumentException $x) {
                        // Was eingegeben ist, bleibt als Entwurf erhalten – außer jemand anderes hat ihn inzwischen geändert.
                        try { $eid = Entwurf::speichern($eid, $bid, (int)($_POST['stand'] ?? 0), (int)($_POST['version'] ?? (Boegen::eins($bid)['version'] ?? 0)), $inhalt, $wer)['id']; } catch (InvalidArgumentException | RuntimeException) { /* Meldung unten nennt den Grund */ }
                        fb_weiter($base . '/vorlagen?' . ($bid > 0 ? 'id=' . $bid : ($eid > 0 ? 'neu=1&entwurf=' . $eid : 'neu=1')), '', $x->getMessage());
                    }
                    fb_weiter($base . '/vorlagen', 'bogen');
                case 'muster-neu':
                    $darf($r['vorlagen']);
                    $n = Boegen::musterHinzufuegen($wer);
                    fb_weiter($base . '/vorlagen', $n > 0 ? 'muster' : 'muster-da');
                case 'muster-weg':
                    $darf($r['vorlagen']);
                    fb_weiter($base . '/vorlagen', Boegen::musterAufraeumen() > 0 ? 'muster-weg' : 'muster-keine');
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
                    Boegen::spracheSpeichern($bid, $sp, is_array($_POST['t'] ?? null) ? $_POST['t'] : [], (string)($_POST['titel_sprache'] ?? ''), (string)($_POST['einleitung_sprache'] ?? ''), $wer, is_array($_POST['faelle_sprache'] ?? null) ? $_POST['faelle_sprache'] : []);
                    fb_weiter($base . '/vorlagen?id=' . $bid . '&sprache=' . rawurlencode($sp), 'sprache');
                case 'sprache-loeschen':
                    $darf($r['vorlagen']);
                    $bid = (int)($_POST['id'] ?? 0);
                    Boegen::spracheLoeschen($bid, (string)($_POST['sprache'] ?? ''), $wer);
                    fb_weiter($base . '/vorlagen?id=' . $bid, 'sprache-weg');
                case 'bogen-aktiv':
                    $darf($r['vorlagen']);
                    Boegen::einschalten((int)($_POST['id'] ?? 0), ($_POST['an'] ?? '') === '1', $wer);
                    fb_weiter($base . '/vorlagen', ($_POST['an'] ?? '') === '1' ? 'bogen-an' : 'bogen-aus');
                case 'score-aktiv':
                    $darf($r['vorlagen']);
                    Scores::einschalten((int)($_POST['id'] ?? 0), ($_POST['an'] ?? '') === '1');
                    fb_weiter($base . '/vorlagen?art=scores', ($_POST['an'] ?? '') === '1' ? 'score-an' : 'score-aus');
                case 'score-loeschen':
                    $darf($r['vorlagen']);
                    Scores::loeschen((int)($_POST['id'] ?? 0));
                    fb_weiter($base . '/vorlagen?art=scores', 'score-weg');
                case 'score-einstellungen':
                    $darf($r['admin']);
                    Scores::einstellungenSpeichern(['angaben_tage' => $_POST['angaben_tage'] ?? '']);
                    fb_weiter($base . '/einstellungen#scores', 'einst');
                case 'bogen-loeschen':
                    $darf($r['vorlagen']);
                    Boegen::loeschen((int)($_POST['id'] ?? 0));
                    fb_weiter($base . '/vorlagen', 'bogen-weg');
                case 'bogen-kopieren':
                    $darf($r['vorlagen']);
                    fb_weiter($base . '/vorlagen?id=' . Boegen::kopieren((int)($_POST['id'] ?? 0), $wer), 'bogen-kopie');
                case 'vorsorge-ergaenzen':
                    $darf($r['vorlagen']);
                    \PraxisherzFragebogen\Vorsorge::speichern((int)($_POST['id'] ?? 0), $wer);
                    fb_weiter($base . '/vorlagen?id=' . (int)($_POST['id'] ?? 0), 'vorsorge');
                case 'vorsorge-nein':
                    $darf($r['vorlagen']);
                    \PraxisherzFragebogen\Vorsorge::ablehnen((int)($_POST['id'] ?? 0));
                    fb_weiter($base . '/vorlagen', 'vorsorge-nein');
                case 'entwurf-weg':
                    $darf($r['vorlagen']);
                    $e = Entwurf::eins((int)($_POST['entwurf'] ?? 0));
                    if ($e) Entwurf::loeschen($e['id']);
                    fb_weiter($base . '/vorlagen' . ($e && $e['bogen'] > 0 && ($_POST['zurueck'] ?? '') === 'editor' ? '?id=' . $e['bogen'] : ''), 'entwurf-weg');
                case 'schutz':
                case 'ablage':
                case 'kontaktdaten':
                    $darf($r['admin']);
                    Einladungen::einstellungenSpeichern($aktion, $_POST, $wer);
                    fb_weiter($base . '/einstellungen#' . $aktion, 'einst');
                case 'aufbewahrung':
                    // Fristen der Einladungen und der Scores stehen in einem Formular: alles oder nichts
                    $darf($r['admin']);
                    if (!isset($_POST['verlauf_tage'])) throw new InvalidArgumentException('Bitte alle Fristen angeben.');
                    Speicher::zusammen(static function (): void { Einladungen::einstellungenSpeichern('aufbewahrung', $_POST); Scores::einstellungenSpeichern(['verlauf_tage' => $_POST['verlauf_tage']]); });
                    fb_weiter($base . '/einstellungen#aufbewahrung', 'einst');
                case 'stiftdaten':
                    $darf($r['admin']);
                    Speicher::setzen('stift_im_pdf', ($_POST['stift_im_pdf'] ?? '') === '1' ? '1' : '');
                    fb_weiter($base . '/einstellungen#stiftdaten', 'einst');
                case 'einw-bogen':
                    $darf($r['admin']);
                    \PraxisherzFragebogen\Zentral::bogenSetzen((int)($_POST['bogen'] ?? 0));
                    fb_weiter($base . '/einstellungen#einwilligung', 'einst');
                case 'pvs-bogen':
                    $darf($r['admin']);
                    \PraxisherzFragebogen\Abrechnung::wahlSetzen((int)($_POST['bogen'] ?? 0));
                    \PraxisherzFragebogen\Abrechnung::bereitstellen();
                    fb_weiter($base . '/einstellungen#pvs', 'einst');
                case 'eintragstypen':
                    $darf($r['admin']);
                    Speicher::zusammen(static function (): void { Boegen::eintragKuerzelSpeichern($_POST); Scores::einstellungenSpeichern(array_intersect_key($_POST, ['score_kuerzel' => 1])); });
                    fb_weiter($base . '/einstellungen#eintraege', 'einst');
                case 'briefkasten':
                    $darf($r['admin']);
                    Postfach::einrichten($k, (string)($_POST['url'] ?? ''), (string)($_POST['schluessel'] ?? ''));
                    $s = Einladungen::abgleichen($k, $praxis);
                    fb_weiter($base . '/einstellungen#briefkasten', $s['ok'] ? 'bk' : '', $s['ok'] ? '' : 'Gespeichert, aber die Prüfung scheiterte: ' . $s['meldung']);
                case 'briefkasten-pruefen':
                    $darf($r['admin']);
                    $e = Pruefung::jetzt();
                    fb_weiter($base . '/einstellungen#briefkasten', $e['stufe'] === 'ok' ? 'bk-echt' : '', $e['stufe'] === 'ok' ? '' : $e['meldung']);
                case 'briefkasten-bestaetigen':
                    $darf($r['admin']);
                    Pruefung::bestaetigen();
                    $e = Pruefung::jetzt();
                    fb_weiter($base . '/einstellungen#briefkasten', in_array($e['stufe'], ['ok', 'unbekannt'], true) ? 'bk-bestaetigt' : '', in_array($e['stufe'], ['ok', 'unbekannt'], true) ? '' : $e['meldung']);
                case 'briefkasten-rechtliches':
                    $darf($r['admin']);
                    Postfach::rechtlichesSpeichern($_POST);
                    $s = Postfach::eingerichtet() ? Einladungen::abgleichen($k, $praxis) : ['ok' => true];
                    fb_weiter($base . '/einstellungen#rechtliches', $s['ok'] ? 'einst' : '', $s['ok'] ? '' : 'Gespeichert, aber der Abgleich scheiterte: ' . $s['meldung']);
                case 'briefkasten-trennen':
                    $darf($r['admin']);
                    fb_weiter($base . '/einstellungen#briefkasten', Einladungen::trennen($k, $praxis) ? 'bk-weg' : 'bk-weg-rest');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException $e) {
            $hier = (string)($_SERVER['REQUEST_URI'] ?? $base . '/');
            $hier = str_starts_with($hier, $base . '/') ? (string)preg_replace('/([?&])(ok|fehler|s)=[^&]*/', '', $hier) : $base . '/';
            if ($aktion === 'einladen') $hier = $base . '/#einladen';
            // Einstellungen: am selben Teil bleiben
            $anker = !str_starts_with($hier, $base . '/einstellungen') ? '' : match (true) {
                in_array($aktion, ['schutz', 'ablage', 'kontaktdaten', 'aufbewahrung', 'stiftdaten'], true) => '#' . $aktion,
                str_starts_with($aktion, 'tablet-') => '#tablets',
                default => ['score-einstellungen' => '#scores', 'eintragstypen' => '#eintraege', 'einw-bogen' => '#einwilligung', 'pvs-bogen' => '#pvs', 'briefkasten-rechtliches' => '#rechtliches',
                    'briefkasten' => '#briefkasten', 'briefkasten-pruefen' => '#briefkasten', 'briefkasten-trennen' => '#briefkasten'][$aktion] ?? '',
            };
            fb_weiter(rtrim(explode('#', $hier)[0], '?&') . $anker, '', $e->getMessage());
        }
    }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(fb_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $meldung = $ok === 'gesendet' && $r['einladen'] ? Ansicht::rueck($k, (string)($_GET['id'] ?? '')) : '';
    if ($ok === 'warn-gesehen' && $r['warnzeichen']) $meldung = Ansicht::rueckWarn($k, (string)($_GET['id'] ?? ''), $wer);
    if ($meldung === '') $meldung = Ansicht::meldung($ok, $fehler);
    if ($rel === '/') Einladungen::aufraeumen();
    $inhalt = match ($rel) {
        '/' => Ansicht::start($k, $meldung, $_GET),
        '/scores' => ScoreAnsicht::seite($k, $meldung, $_GET),
        '/vorlagen' => ($_GET['art'] ?? '') === 'scores' ? ScoreAnsicht::vorlagen($meldung, $_GET) : Ansicht::vorlagen($meldung, $_GET),
        '/bewertung' => BewertungAnsicht::seite($k, $meldung, $_GET),
        '/einstellungen' => Ansicht::einstellungen($k, $meldung, $_GET),
    };
    echo $k->rahmen('Fragebogen', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('fragebogen: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    echo 'Der Fragebogen ist gerade nicht erreichbar.';
}
