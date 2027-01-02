<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Dokumente“ (nginx → php-fpm als ph-dokumente). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle, Rechte und die Personenliste als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Akte, Ansicht, Antwort, AntwortFeld, MailAntwort, KimAnhang, AufgabenModul, Beilagen, Dokumente, Erinnern, FaxAnsicht, Faxen, Foto, Frist, Geschwister, Ki, Kim, KimAnsicht, KimAustausch, KimFilter, MailAnsicht, Mailarchiv, Merkblatt, MerkblattAnsicht, Mitteilen, Patientenpost, Post, PostAnsicht, Praxistage, Qr, Rueck, Speicher, Uebergabe, Uebernahme, Verarbeitung, Vertretung, Vidierknoepfe, Wissen};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = dk_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

function dk_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, dk_modul()->csrf()), 0, 32); }

/** Seitenbild ausliefern: Der Browser fragt jedes Mal nach (Anmeldung und Recht werden dabei geprüft), lädt Unverändertes aber nicht neu. */
function dk_bild(string $bild): never {
    $marke = '"' . substr(hash('sha256', $bild), 0, 32) . '"';
    header('Cache-Control: private, no-cache');
    header('ETag: ' . $marke);
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $marke) { http_response_code(304); exit; }
    header('Content-Type: ' . Verarbeitung::bildArt($bild));
    header('Content-Length: ' . strlen($bild));
    echo $bild;
    exit;
}

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung. */
function dk_weiter(string $ziel, string $ok = '', string $fehler = ''): never {
    $fehler = mb_substr($fehler, 0, 300);
    [$ziel, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    // Fehlertext nur mit Unterschrift der Sitzung anzeigen, damit fremde Links keine Meldungen in die Seite schreiben.
    $q = array_filter(['ok' => $ok, 'fehler' => $fehler, 's' => $fehler !== '' ? dk_zeichen($fehler) : '']);
    $ziel = rtrim(preg_replace('/([?&])(ok|fehler|s)=[^&]*&?/', '$1', $ziel) ?? $ziel, '?&');
    $ort = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '') . ($anker !== '' ? '#' . $anker : '');
    $GLOBALS['dk_ort'] = $ort;   // für die Seitentests: PHP auf der Kommandozeile merkt sich keine Kopfzeilen
    header('Location: ' . $ort, true, 303);
    exit;
}

try {
    $k = dk_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['eingang' => $k->recht('eingang'), 'vidieren' => $k->recht('vidieren'), 'fax' => $k->recht('fax'), 'admin' => $k->istAdmin()];
    if (!$r['eingang'] && !$r['vidieren'] && !$r['fax']) $k->verweigern();
    $wer = ['login' => $k->benutzer(), 'name' => $k->name() !== '' ? $k->name() : $k->benutzer()];
    if ($wer['login'] === '') $k->verweigern();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$login = $wer['login'];
    try { AufgabenModul::melden(); } catch (Throwable) { /* nur Zahlen für „Mein Tag“ in Aufgaben; nie die Seite stören */ }
    Praxistage::$merken = true;
    $personen = $k->personen();
    Vertretung::personen($personen);
    // Per GDT Übergebenes: Hat der PC es geschrieben? Erst dann ist ein Dokument in der Akte und erledigt.
    $stand = $rel === '/stand' ? Dokumente::stand() : '';
    $gdt = [0, 0];
    try { $gdt = Uebergabe::abgleichen($k); } catch (Throwable) { /* der Dienst holt es nach */ }
    // Schreibende Anfragen nur von dieser Seite (zusätzlich zur CSRF-Marke).
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);
    $json = static function (array $d, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };

    $faxStand = static function (): void {
        try { if (Speicher::pdo()->query("SELECT 1 FROM faxe WHERE status = 'wartet' AND dokument > 0 LIMIT 1")->fetchColumn()) Faxen::abgleichen(); } catch (Throwable) { /* kommt mit dem Dienst */ }
    };

    if ($rel === '/patient-karte') PraxisherzKarte::beantworten(...[$k, static fn(array $p, string $vorgang): array => \PraxisherzDokumente\Karte::zeilen($r, $wer['login'], $p, $vorgang), 'mehrzahl' => 'Dokumente',
        'mehr' => static fn(array $p): array => Merkblatt::karte($k, $wer['login'], $p),          // „Merkblatt geben“ in jeder Patientenkarte
        'aktionen' => ['merkblatt' => static fn(array $p, array $in): string|array => Merkblatt::ausgeben($k, $p, $in, $wer), 'merkblatt-zurueck' => static fn(array $p, array $in): string => Merkblatt::zurueck($k, $in, $wer)]]
        + (defined('PraxisherzKarte::MAX_VERLAUF') ? ['uebersicht' => static fn(array $p): array => \PraxisherzDokumente\Uebersicht::daten($r, $wer['login'], $p)] : []));      // Übersicht des Patienten: kennt erst die neuere Basis
    if ($rel === '/hinweise') {
        // Für „Mein Überblick“ und die Zähler der Seitenleiste (docs/MODUL-SCHNITTSTELLE.md): nur Zahlen, nie Namen oder Inhalte.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        // Morgenübersicht der Startseite: offene Arbeit von Personen, die heute fehlen – nur soweit sie die angemeldete Person übernehmen darf
        $fehlt = ($_GET['team'] ?? '') === '1' ? Uebernahme::melden($wer['login'], $r, $personen, $base) : [];
        $json(['hinweise' => [...Dokumente::hinweise($r, $wer['login'], $base, $wer['name']), ...($r['fax'] ? Faxen::hinweise($base) : []), ...($r['eingang'] ? \PraxisherzDokumente\Besuchsdruck::hinweise(dk_modul()) : [])]] + ($fehlt ? ['uebernehmen' => $fehlt] : []));
    }
    if ($rel === '/stand') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        // Ein Fax zu einem Dokument ist unterwegs: Ergebnis gleich von der Telefonanlage holen (sonst erst mit dem Dienst)
        $faxStand();
        // Nur etwas in T2med angekommen, sonst nichts Neues: Die Seite nimmt die Zeilen still heraus, statt neu zu laden
        $json(['stand' => Dokumente::stand()] + ($gdt[0] > 0 && $gdt[1] === 0 ? ['angekommen' => $stand, 'unterwegs' => Uebergabe::nummern()] : []));
    }
    // ---- Faxen direkt am Dokument ----
    if ($rel === '/kontakte') {
        // Empfänger für „Senden“ und „Antworten“ aus dem Verzeichnis der Praxis: nur Einträge mit Faxnummer
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['fax']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $json(['kontakte' => array_map(static fn(array $c): array => ['name' => (string)$c['name'], 'nummer' => Faxen::anzeige((string)$c['nummer']), 'symbol' => (string)$c['symbol'], 'zeichen' => (string)$c['zeichen']], Faxen::kontakte())]);
    }
    if ($rel === '/absender') {
        // Vorschläge beim Tippen für den Absender: feste Einrichtungen des Verzeichnisses (nie Patienten), Name und Benennung
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        $namen = [];
        foreach (Faxen::zentralWege() ?? [] as $z) { $c = Faxen::alsAbsender($z); $kurz = mb_substr($c['benennung'], 0, 40); if (($namen[$c['name']]['kurz'] ?? $kurz) !== $kurz) $kurz = ''; $namen[$c['name']] = ['name' => $c['name'], 'kurz' => $kurz]; }   // zwei Einrichtungen gleichen Namens: Kurzname offen lassen
        $json(['absender' => array_values($namen)]);
    }
    if ($rel === '/antwort/senden' || $rel === '/antwort/ki') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['fax'] || (!$r['eingang'] && !$r['vidieren'])) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden – Ihr Text bleibt stehen.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 65536), true);
        if (!is_array($ein) || !is_int($ein['id'] ?? null)) $json(['error' => 'Ungültige Anfrage.'], 422);
        try {
            if ($rel === '/antwort/ki') $json(Ki::antworten($k, $ein['id'], !empty($ein['neu'])));
            if (!$r['eingang']) $ein['erledigt'] = false;        // „Erledigt“ entscheidet die Anmeldung
            Antwort::senden($k, $ein['id'], $ein, $wer, Ansicht::darfVidieren($ein['id']));
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $json(['error' => $e->getMessage()], 500);
        }
        $json(['ok' => true]);
    }
    // ---- Fax-Ausgang ----
    if (str_starts_with($rel, '/ausgang') && !$r['fax']) $k->verweigern();
    if ($rel === '/ausgang/stand') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        Faxen::abgleichen();   // Stand der Faxe, die unterwegs sind, von der Telefonanlage holen
        Patientenpost::abgleichen($k);   // E-Mails an Patienten: Stand beim Nachrichten-Ausgang der Basis
        $json(['stand' => Faxen::stand()]);
    }
    if (preg_match('#^/ausgang/seite/([0-9]{1,9})/([0-9]{1,3})\.png$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        try {
            $bild = Faxen::seitenbild(Faxen::eins((int)$m[1]) ?? throw new InvalidArgumentException('Fax nicht gefunden.'), (int)$m[2]);
        } catch (InvalidArgumentException | RuntimeException) { http_response_code(404); exit; }
        dk_bild($bild);
    }
    if (preg_match('#^/ausgang/(datei|bericht)/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        $f = Faxen::eins((int)$m[2]);
        // Der Bericht liegt nur als eine Seite auf der Platte; hier kommt das gefaxte Dokument wieder dahinter
        $pdf = !$f ? null : ($m[1] === 'bericht' ? Faxen::bericht($f) : (is_file(Faxen::pfad($f)) ? (string)file_get_contents(Faxen::pfad($f)) : null));
        if ($pdf === null) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }
        header('Content-Type: application/pdf');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: attachment; filename="Fax-' . (int)$m[2] . ($m[1] === 'bericht' ? '-Bericht' : '') . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
    // PDF an eine KIM-Nachricht anhängen: roh, große Dateien in Teilen; zur Nachricht gehört sie erst mit deren Formular (KimAnhang)
    if ($rel === '/kim/anhang') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['fax']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden – Ihr Text bleibt stehen.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, KimAnhang::TEIL_MAX + 1);
        if (strlen($roh) > KimAnhang::TEIL_MAX) $json(['error' => 'Der Teil der Datei ist zu groß.'], 413);
        $zahl = static fn(string $n): int => preg_match('/^[0-9]{1,9}$/D', $x = (string)($_SERVER[$n] ?? '')) ? (int)$x : -1;
        try {
            $a = KimAnhang::teil((string)($_SERVER['HTTP_X_DOKUMENTE_KENNUNG'] ?? ''), $zahl('HTTP_X_DOKUMENTE_AB'), $zahl('HTTP_X_DOKUMENTE_GESAMT'), $roh, rawurldecode((string)($_SERVER['HTTP_X_DOKUMENTE_DATEI'] ?? '')), $wer['login']);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $json(['error' => $e->getMessage()], 500);
        }
        $json(['ok' => true] + ($a ? ['kennung' => $a['kennung'], 'name' => $a['name'], 'groesse' => (int)$a['groesse']] : []));
    }
    if ($rel === '/ausgang/hochladen') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $max = 7 * 1024 * 1024;
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB). Größere Dateien bitte in den Ordner „Fax-Ausgang“ legen.'], 413);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max + 1);
        if (strlen($roh) > $max) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
        try {
            $name = rawurldecode((string)($_SERVER['HTTP_X_DOKUMENTE_DATEI'] ?? ''));
            // Freiwillig Empfänger (z. B. Vertretungsanfrage aus Praxis → Öffnungszeiten): Nummer und Name sind im Entwurf schon eingetragen.
            $nr = rawurldecode((string)($_SERVER['HTTP_X_DOKUMENTE_NUMMER'] ?? ''));
            $nm = rawurldecode((string)($_SERVER['HTTP_X_DOKUMENTE_NAME'] ?? ''));
            $empf = $nr !== '' && mb_check_encoding($nr . $nm, 'UTF-8') ? ['nummer' => $nr, 'name' => $nm] : [];
            $id = Faxen::entwurf(Verarbeitung::alsPdf($roh), 'upload', mb_check_encoding($name, 'UTF-8') ? basename($name) : '', $wer['name'], $empf);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'id' => $id]);
    }

    // Merkblätter der Praxis: ansehen dürfen alle, die Dokumente nutzen; hochladen (roh, nur PDF) nur, wer sie pflegt.
    if ($rel === '/merkblaetter/hochladen') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!MerkblattAnsicht::pflegen()) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $max = 7 * 1024 * 1024;
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max + 1);
        if (strlen($roh) > $max) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
        try {
            $name = rawurldecode((string)($_SERVER['HTTP_X_DOKUMENTE_DATEI'] ?? ''));
            $json(['ok' => true, 'id' => Merkblatt::hochladen($roh, mb_check_encoding($name, 'UTF-8') ? basename($name) : '', is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0, $wer)]);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
    }
    if (preg_match('#^/merkblaetter/datei/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        $mb = Merkblatt::eins((int)$m[1]);
        if (!$mb || !is_file(Merkblatt::pfad($mb))) { http_response_code(404); echo 'Merkblatt nicht gefunden.'; exit; }
        header('Content-Type: application/pdf');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="Merkblatt.pdf"');
        header('Content-Length: ' . filesize(Merkblatt::pfad($mb)));
        readfile(Merkblatt::pfad($mb));
        exit;
    }

    if (preg_match('#^/merkblaetter/qr/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        $link = (string)(Merkblatt::eins((int)$m[1])['link'] ?? '');
        if ($link === '') { http_response_code(404); echo 'Dieses Merkblatt hat keinen Link.'; exit; }
        header('Content-Type: image/svg+xml');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('X-Content-Type-Options: nosniff');
        echo Qr::svg($link);
        exit;
    }

    // Seiten und PDFs der Dokumente: nur wer den Posteingang oder „Zu vidieren“ sieht (wer nur faxt, hat dafür den Ausgang).
    if (preg_match('#^/(seite|datei|original)/#', $rel) && !$r['eingang'] && !$r['vidieren']) $k->verweigern();
    if (preg_match('#^/seite/([0-9]{1,9})/([0-9]{1,3})\.png$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        $d = Dokumente::eins((int)$m[1]);
        try {
            if (!$d) throw new InvalidArgumentException('Dokument nicht gefunden.');
            $bild = Verarbeitung::seitenbild($d, (int)$m[2]);
        } catch (InvalidArgumentException) { http_response_code(404); exit; }
        dk_bild($bild);
    }
    if (preg_match('#^/datei/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        $d = Dokumente::eins((int)$m[1]);
        if (!$d || !is_file(Dokumente::pfad($d))) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }
        header('Content-Type: application/pdf');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: attachment; filename="' . Dokumente::dateiname($d) . '"');
        header('Content-Length: ' . filesize(Dokumente::pfad($d)));
        readfile(Dokumente::pfad($d));
        exit;
    }
    if (preg_match('#^/original/([0-9]{1,9})$#D', $rel, $m)) {
        // Unverändertes Original eines KIM-Anhangs: nur herunterladen, nie im Browser anzeigen.
        if ($methode !== 'GET') { http_response_code(405); exit; }
        $b = Beilagen::eine((int)$m[1]);
        if (!$b || !is_file(Beilagen::pfad($b))) { http_response_code(404); echo 'Datei nicht gefunden.'; exit; }
        header('Content-Type: application/octet-stream');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: attachment; filename="' . Beilagen::ladename($b) . '"');
        header('Content-Length: ' . filesize(Beilagen::pfad($b)));
        readfile(Beilagen::pfad($b));
        exit;
    }
    if ($rel === '/titel') {
        // Titel am Dokument geändert (anklicken, tippen, Enter): leer = wieder der Vorschlag.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        if (!is_array($ein) || !is_int($ein['id'] ?? null) || !is_string($ein['titel'] ?? null)) $json(['error' => 'Ungültige Anfrage.'], 422);
        try {
            Dokumente::titelSpeichern($ein['id'], $ein['titel'], $wer['name']);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $d = Dokumente::eins($ein['id']);
        $json(['ok' => true, 'titel' => Dokumente::titel($d), 'vorschlag' => Dokumente::titelVorschlag($d), 'akte' => $d['akte_text'] === '' ? Akte::eintragText($d) : null, 'stand' => Dokumente::stand()]);
    }
    if ($rel === '/zusammenfassung') {
        // Zusammenfassung am Dokument geändert (anklicken, tippen, Feld verlassen) oder den Text der KI wiederhergestellt.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 32768), true);
        $wieder = is_array($ein) && ($ein['ki'] ?? false) === true;
        if (!is_array($ein) || !is_int($ein['id'] ?? null) || (!$wieder && !is_string($ein['text'] ?? null))) $json(['error' => 'Ungültige Anfrage.'], 422);
        try {
            Dokumente::zusammenfassungSpeichern($ein['id'], $wieder ? null : $ein['text'], $wer['name']);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $d = Dokumente::eins($ein['id']);
        $json(['ok' => true, 'text' => $d['zusammenfassung'], 'von' => $d['zus_von'], 'ki' => $d['zus_ki'] !== '', 'marke' => $d['zus_von'] !== '' ? 'geändert von ' . $d['zus_von'] : ($d['ki_stand'] === 'ok' && $d['zusammenfassung'] !== '' ? 'KI' : ''),
            'akte' => $d['akte_text'] === '' ? Akte::eintragText($d) : null, 'stand' => Dokumente::stand()]);
    }
    if (preg_match('#^/scan-fehler/([A-Za-z0-9._%-]{1,800})$#D', $rel, $m)) {
        // Nicht lesbare Datei aus dem Scaneingang: nur herunterladen, nie im Browser anzeigen.
        if ($methode !== 'GET') { http_response_code(405); exit; }
        if (!$r['eingang']) $k->verweigern();
        try { $pfad = Verarbeitung::scanFehlerPfad(rawurldecode($m[1])); } catch (InvalidArgumentException) { http_response_code(404); echo 'Datei nicht gefunden.'; exit; }
        header('Content-Type: application/octet-stream');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($pfad)) . '"');
        header('Content-Length: ' . filesize($pfad));
        readfile($pfad);
        exit;
    }
    if ($rel === '/hochladen') {
        // Roh per fetch (nie als Formular): eine PDF- oder Bilddatei je Anfrage.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $max = 7 * 1024 * 1024;   // Grenze der Modul-Anfragen (8 MB); Größeres kommt über den Scaneingang
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB). Größere Dateien bitte in den Scaneingang legen.'], 413);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max + 1);
        if (strlen($roh) > $max) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
        try {
            $name = rawurldecode((string)($_SERVER['HTTP_X_DOKUMENTE_DATEI'] ?? ''));
            $id = Dokumente::anlegen('upload', Verarbeitung::alsPdf($roh), mb_check_encoding($name, 'UTF-8') ? basename($name) : '');
            if ($id === 0) $json(['error' => 'Dieses Dokument liegt schon im Eingang.'], 409);
            Dokumente::vermerken($id, $wer['name'], 'Hochgeladen');
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'id' => $id]);
    }

    if (in_array($rel, ['/foto/seite', '/foto/fertig', '/foto/weg'], true)) {
        // Dokument fotografieren: jede Seite roh per fetch, „Fertig“ macht daraus ein Dokument im Posteingang.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            if ($rel === '/foto/weg') { Foto::verwerfen($wer['login']); $json(['ok' => true, 'seiten' => 0]); }
            if ($rel === '/foto/fertig') {
                $id = Foto::fertig($wer['login'], $wer['name']);
                if ($id === 0) $json(['error' => 'Dieses Dokument liegt schon im Eingang.'], 409);
                $json(['ok' => true, 'id' => $id]);
            }
            $max = 7 * 1024 * 1024;
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) $json(['error' => 'Das Foto ist zu groß (höchstens 7 MB).'], 413);
            $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max + 1);
            if (strlen($roh) > $max) $json(['error' => 'Das Foto ist zu groß (höchstens 7 MB).'], 413);
            $json(['ok' => true, 'seiten' => Foto::seite($wer['login'], $roh)]);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $json(['error' => $e->getMessage()], 500);
        }
    }

    // ---- E-Mail-Archiv: Ziehen und Ablegen, Anhänge ----
    if ($rel === '/emails/verschieben') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        $ziel = is_array($ein) && is_scalar($ein['ziel'] ?? null) ? (string)$ein['ziel'] : '';
        if (!is_array($ein) || !preg_match('/^([0-9]{1,9}|erledigt|papierkorb)$/D', $ziel)) $json(['error' => 'Ungültige Anfrage.'], 422);
        $n = 0; $name = ''; $vorher = [];
        try {
            $mids = array_slice(array_unique(array_map('intval', (array)($ein['ids'] ?? []))), 0, 100);
            // Dringendes, das noch niemand ärztlich gesehen hat, geht nicht ohne Rückfrage in den Papierkorb
            if ($ziel === 'papierkorb' && empty($ein['trotzdem'])) {
                $dring = array_filter($mids, static function (int $i): bool { $x = Dokumente::eins($i); return $x !== null && $x['status'] !== 'papierkorb' && Dokumente::dringendOffen($x); });
                if ($dring) $json(['error' => 'Dringende E-Mail, noch nicht ärztlich gesehen.', 'frage' => count($dring) === 1 ? 'Dringend und noch nicht ärztlich gesehen. Trotzdem?' : count($dring) . ' dringende sind noch nicht ärztlich gesehen. Trotzdem?'], 409);
            }
            foreach ($mids as $mid) {
                $alt = Mailarchiv::ort($mid);                   // für „Rückgängig“ im Browser
                $name = Mailarchiv::verschieben($mid, $ziel, $wer['name']);
                $vorher[(string)$mid] = $alt;
                $n++;
            }
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage(), 'n' => $n, 'vorher' => (object)$vorher], 422);
        }
        $json(['ok' => true, 'n' => $n, 'ordner' => $name, 'vorher' => (object)$vorher]);
    }
    if ($rel === '/emails/export') {
        // Mehrere markierte E-Mails in den Rechnungsausgang (Netzwerkordner)
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['eingang']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        $mids = array_values(array_filter(array_map('intval', array_filter((array)($ein['ids'] ?? []), 'is_scalar')), static fn(int $i): bool => $i > 0));
        if (!$mids) $json(['error' => 'Bitte zuerst E-Mails markieren.'], 422);
        try { $a = Mailarchiv::exportierenMehrere($k, $mids, $wer['name']); } catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
        if ($a['fehler']) $json(['error' => $a['n'] . ' von ' . count($mids) . ' abgelegt. Nicht abgelegt: ' . implode(' ', array_slice($a['fehler'], 0, 3))], 422);
        $json(['ok' => $a['schon'] > 0 ? 'mail-exporte-schon' : 'mail-exporte', 'n' => $a['n']]);
    }
    if (preg_match('#^/emails/anhang/([0-9]{1,9})/([0-9]{1,2})\.pdf$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); exit; }
        if (!$r['eingang'] && !$r['vidieren']) $k->verweigern();
        $d = Dokumente::eins((int)$m[1]);
        $pfad = $d && (int)$d['mail_ordner'] > 0 ? Mailarchiv::anhangZeigen((int)$m[1], (int)$m[2]) : null;
        if ($pfad === null) { http_response_code(404); exit; }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="anhang-' . (int)$m[2] . '.pdf"');
        header('Cache-Control: no-store');
        header('Content-Length: ' . filesize($pfad));
        readfile($pfad);
        exit;
    }

    if ($rel === '/aktion') {
        if ($methode !== 'POST') { http_response_code(405); echo 'Nur POST.'; exit; }
        $zurueck = is_string($_POST['zurueck'] ?? null) && preg_match('#^' . preg_quote($base, '#') . '(/[a-z]*)?(\?[A-Za-z0-9=&%_.+-]*)?$#D', $_POST['zurueck']) ? $_POST['zurueck'] : $base . '/';
        $aktion = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '';
        $id = is_scalar($_POST['id'] ?? null) ? (int)$_POST['id'] : 0;
        $mitId = static function (string $ziel) use ($id): string { $ziel = rtrim((string)preg_replace('/(?<=[?&])id=[0-9]*(&|$)/', '', $ziel), '?&'); return $ziel . (str_contains($ziel, '?') ? '&' : '?') . 'id=' . $id; };
        // „Gesehen“ führt zum nächsten Brief; klappt es nicht, bleibt man an diesem – sonst stünde der Fehler am falschen und der Vermerk wäre weg
        $dieser = $aktion !== 'vidieren' || $id < 1 ? $zurueck : (str_contains($zurueck, 'ansicht=uebersicht') ? $base . '/vidieren?ansicht=uebersicht#ue-' . $id
            : $mitId(str_starts_with($zurueck, $base . '/emails') || ($r['eingang'] && !empty($_POST['weiter']) && preg_match('#^' . preg_quote($base, '#') . '/(\?|$)#D', $zurueck)) ? $zurueck : $base . '/vidieren'));
        if ($fremd || !$k->csrfGueltig($_POST['csrf'] ?? null)) dk_weiter($dieser, '', 'Sitzung abgelaufen. Bitte noch einmal versuchen.');
        $text = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
        // Wer darf was: Vidieren nur mit dem Recht „vidieren“, Einstellungen nur Admins, Aufgaben abhaken alle, alles andere die Anmeldung.
        $recht = match ($aktion) {
            'vidieren' => 'vidieren',
            'aufgabe-erledigt', 'uebernehmen', 'uebernehmen-zurueck', 'rueck' => '',          // was übernommen werden darf, prüft Uebernahme je Person; zurücknehmen darf nur, wer geklickt hat (Rueck)
            'merkblatt-stern', 'merkblatt-drucken', 'merkblatt-bon', 'merkblatt-geklaert', 'merkblatt-speichern', 'merkblatt-loeschen' => '',          // ausgeben alle; ändern und löschen prüft MerkblattAnsicht::pflegen
            'aufbereitung', 'ki', 'benennung', 't2med', 'ablauf', 'vidierknoepfe', 'fax-einst', 'fax-drucker', 'post-speichern', 'post-teil', 'post-filter', 'post-filter-rechner', 'post-filter-geben', 'regel-speichern', 'regel-loeschen', 'lernen', 'mail-einst', 'mail-rechnung', 'mail-regel', 'mail-regel-weg' => 'admin',
            'antwort-akte', 'antwort-ohne', 'patient-stimmt', 'erinnern', 'erinnern-weg', 'frist', 'frist-ohne', 'frist-beantwortet', 'mitteilen', 'mitteilen-zurueck', 'mitteilen-bogen', 'mitteilen-geklaert' => $r['eingang'] ? 'eingang' : 'vidieren',
            'dok-senden', 'dok-fax-erneut', 'dok-fax-weg', 'fax-entwurf', 'fax-senden', 'fax-erneut', 'fax-abbrechen', 'fax-loeschen', 'fax-entwurf-zurueck', 'kontakt-favorit', 'fax-frueher', 'kim-senden', 'kim-neu', 'kim-nochmal', 'antworten', 'dok-kim-senden', 'mail-antworten-zurueck', 'mail-antwort-weg', 'kim-antwort', 'kim-antwort-zurueck', 'kim-antwort-nochmal', 'kim-antwort-weg', 'pp-weg', 'pp-patient', 'pp-senden', 'pp-senden-zurueck', 'pp-nochmal', 'pp-einwilligung', 'pp-einwilligung-zurueck' => 'fax',
            default => 'eingang',
        };
        if ($recht !== '' && !$r[$recht]) dk_weiter($zurueck, '', 'Dafür fehlt Ihnen das Recht.');
        // Ein Dokument in den Ausgang kopieren darf nur, wer es auch sehen darf.
        if (in_array($aktion, ['fax-entwurf', 'dok-senden', 'dok-kim-senden', 'dok-fax-erneut', 'dok-fax-weg', 'antworten', 'mail-antwort-weg', 'kim-antwort', 'kim-antwort-nochmal', 'kim-antwort-weg'], true) && !$r['eingang'] && !$r['vidieren']) dk_weiter($zurueck, '', 'Dafür fehlt Ihnen das Recht.');
        // Von der Seite „E-Mails“ aus führen die Aktionen dorthin zurück (ohne die gerade bearbeitete Nachricht), nicht in den Posteingang
        $ausMail = str_starts_with($zurueck, $base . '/emails');
        $heim = static fn(string $sonst): string => $ausMail ? rtrim((string)preg_replace('/([?&])id=[0-9]+&?/', '$1', $zurueck), '?&') : $sonst;
        $bleib = static fn(string $sonst): string => $ausMail ? $zurueck : $sonst;
        // Fax aus dem Formular, das wirklich zu diesem Dokument gehört
        $meinFax = static function () use ($id): int { $f = Faxen::eins((int)($_POST['fax'] ?? 0)); if (!$f || $id <= 0 || (int)$f['dokument'] !== $id) throw new InvalidArgumentException('Fax nicht gefunden.'); return (int)$f['id']; };
        // „Rückgängig“ nach dem Verschicken: So lange bleibt die Nachricht liegen (in der Basis einstellbar, 0 = aus oder ältere Basis)
        $warten = method_exists($k, 'rueckWarten') ? $k->rueckWarten() : 0;
        // Nach dem Speichern steht man wieder am selben Teil der Einstellungen – auch nach einem Fehler
        $teil = ['aufbereitung' => 'aufbereitung', 'ki' => 'ki', 'benennung' => 'benennung', 't2med' => 't2med', 'ablauf' => 'ablauf', 'vidierknoepfe' => 'vidierknoepfe', 'fax-einst' => 'fax', 'fax-drucker' => 'faxdrucker',
            'mail-einst' => 'emails', 'mail-rechnung' => 'rechnungen', 'mail-regel' => 'mail-regeln', 'mail-regel-weg' => 'mail-regeln'][$aktion] ?? '';
        $istMail = static function (int $id): bool { $d = Dokumente::eins($id); return $d !== null && (int)$d['mail_ordner'] > 0; };
        // Nach „Gesehen“, „Erledigt“ und Papierkorb: Seite mit der Nummer des Klicks, dort stehen Satz und „Rückgängig“ (Rueck). In der Adresse nie Namen.
        $weiterMitRueck = static function (string $ziel, int $rg): never {
            [$ziel, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
            $ziel = rtrim((string)preg_replace('/(?<=[?&])(rg|ok|fehler|s)=[^&]*(&|$)/', '', $ziel), '?&');
            if ($rg > 0) $ziel .= (str_contains($ziel, '?') ? '&' : '?') . 'rg=' . $rg;
            dk_weiter($ziel . ($anker !== '' ? '#' . $anker : ''));
        };
        // Patient an einem von mehreren Anhängen einer Nachricht: Der Satz sagt, für wie viele es gilt, „Rückgängig“ nimmt alle zurück (Geschwister)
        $vorPatient = in_array($aktion, ['patient', 'patient-suchen', 'patient-stimmt', 'patient-waehlen', 'nachricht-loesen'], true) ? Geschwister::stand($id) : [];
        $zugeordnet = static function (string $ok) use (&$vorPatient, $id, $wer, $zurueck, $weiterMitRueck): never {
            $rg = $vorPatient ? Rueck::merken('patient', $vorPatient, $wer, $zurueck, [], trim((Ansicht::MELDUNGEN[$ok] ?? '') . ' ' . Geschwister::satz($id))) : 0;
            if ($rg > 0) $weiterMitRueck($zurueck, $rg);
            dk_weiter($zurueck, $ok);
        };
        try {
            switch ($aktion) {
                case 'mail-ordner-neu':
                    $neu = Mailarchiv::ordnerAnlegen($text('name'), (int)($_POST['eltern'] ?? 0));
                    dk_weiter($base . '/emails?o=' . $neu, 'mail-ordner');
                case 'mail-ordner-name':
                    Mailarchiv::ordnerUmbenennen($id, $text('name'));
                    dk_weiter($base . '/emails?o=' . $id, 'mail-ordner');
                case 'mail-ordner-weg':
                    Mailarchiv::ordnerLoeschen($id);
                    dk_weiter($base . '/emails', 'mail-ordner-weg');
                case 'mail-sortieren':
                    Mailarchiv::vorschlaegeAnwenden(0, $wer['name']);
                    dk_weiter($base . '/emails', 'mail-sortiert');
                case 'mail-vorschlag':
                    Mailarchiv::vorschlaegeAnwenden($id, $wer['name']);
                    dk_weiter($heim($base . '/emails'), 'mail-verschoben');
                case 'mail-verschieben':
                    if (!ctype_digit($text('ziel'))) throw new InvalidArgumentException('Bitte einen Ordner wählen.');
                    Mailarchiv::verschieben($id, $text('ziel'), $wer['name']);
                    dk_weiter($heim($base . '/emails'), 'mail-verschoben');
                case 'mail-vorschlag-weg':
                    Mailarchiv::vorschlagWeg($id);
                    dk_weiter($zurueck, 'mail-vorschlag-weg');
                case 'mail-ki':
                    dk_weiter($zurueck, Mailarchiv::einordnen($k, $id, Ki::ZEIT) ? 'mail-ki' : 'mail-ki-spaeter');
                case 'mail-export':
                    Mailarchiv::exportieren($k, $id, $wer['name']);
                    dk_weiter($zurueck, 'mail-export');
                case 'mail-telefon':
                    Mailarchiv::ansTelefon($id, $wer['name']);
                    dk_weiter($zurueck, 'mail-telefon');
                case 'mail-anhang':
                    Mailarchiv::anhangInEingang($id, (int)($_POST['nr'] ?? 0), $wer['name']);
                    dk_weiter($zurueck, 'mail-anhang');
                case 'mail-antwort':
                    Mailarchiv::antworten($k, $id, $text('text'), $wer, trim((string)($k->praxis()['name'] ?? '')), !empty($_POST['erledigt']), $warten);
                    $ziel = !empty($_POST['erledigt']) ? $heim($base . '/emails') : $zurueck;
                    dk_weiter($warten > 0 ? $ziel . (str_contains($ziel, '?') ? '&' : '?') . 'rueck=' . $id : $ziel, 'mail-beantwortet');
                case 'mail-antwort-zurueck':
                    $ort = Mailarchiv::antwortZurueck($k, $id, $text('kennung'), $wer);
                    dk_weiter($base . '/emails?o=' . $ort . '&id=' . $id, 'mail-antwort-zurueck');
                case 'mail-regel-neu':
                    $md = Dokumente::eins($id);
                    if (!$md || (int)$md['mail_ordner'] <= 0) throw new InvalidArgumentException('E-Mail nicht gefunden.');
                    Mailarchiv::regelAnlegen(Mailarchiv::mail($md)['von'], '', (int)$md['mail_ordner']);
                    dk_weiter($zurueck, 'mail-regel');
                case 'mail-regel':
                    Mailarchiv::regelAnlegen($text('absender'), $text('betreff'), (int)($_POST['ordner'] ?? 0));
                    dk_weiter($base . '/einstellungen#' . $teil, 'mail-regel');
                case 'mail-regel-weg':
                    Mailarchiv::regelLoeschen($text('regel'));
                    dk_weiter($base . '/einstellungen#' . $teil, 'mail-regel-weg');
                case 'mail-einst':
                    Mailarchiv::sortierenSpeichern($text('sortieren'));
                    dk_weiter($base . '/einstellungen#' . $teil, 'gespeichert');
                case 'mail-rechnung':
                    Mailarchiv::rechnungsZielSpeichern($k, $text('ziel'), $text('ordner'), !empty($_POST['auto']));
                    dk_weiter($base . '/einstellungen#' . $teil, 'gespeichert');
                case 'scan-fehler-weg':
                case 'scan-fehler-nochmal':
                    Verarbeitung::scanFehlerWeg($text('datei'), $aktion === 'scan-fehler-nochmal');
                    dk_weiter($base . '/#scan-fehler', $aktion === 'scan-fehler-nochmal' ? 'scan-nochmal' : 'scan-weg');
                case 'angaben':
                    Dokumente::angabenSpeichern($id, $_POST, $wer['name']);
                    dk_weiter($zurueck, 'gespeichert');
                case 'absender-nehmen':
                    Wissen::vorschlagNehmen($id, $text('absender'), $wer['name']);
                    dk_weiter($zurueck, 'absender');
                case 'absender-verzeichnis':
                    Wissen::insVerzeichnis($id, $wer['name']);
                    dk_weiter($zurueck, 'absender-neu');
                case 'patient':
                    Dokumente::patientSpeichern($id, $_POST, $wer['name']);
                    $d = Dokumente::eins($id);
                    // „kaum“ = der Hinweis auf den kaum lesbaren Text stand an der Suche: Die Wahl von Hand ist dann die eine Bestätigung
                    if ($d && $d['p_nachname'] !== '' && $d['p_geb'] !== '' && Akte::an() && Akte::hindernis($k) === '')
                        $zugeordnet($text('kaum') === '1' && Wissen::kaumLesbar($d) !== '' ? Akte::stimmt($k, $id, $wer['name'], Akte::patientMarke($d)) : Akte::zuordnen($k, $id, $wer['name']));
                    $zugeordnet('gespeichert');
                case 'patient-suchen':
                    $zugeordnet(isset($_POST['gesehen']) ? Akte::stimmt($k, $id, $wer['name'], $text('gesehen')) : Akte::zuordnen($k, $id, $wer['name']));
                case 'patient-stimmt':
                    Akte::bestaetigen($id, $wer['name'], $text('gesehen'));
                    $zugeordnet('patient-stimmt');
                case 'patient-waehlen':
                    Akte::waehlen($id, $text('pid'), $wer['name']);
                    $zugeordnet('gewaehlt');
                case 'nachricht-loesen':
                    Geschwister::loesen($id, $wer['name']);
                    $zugeordnet('nachricht-geloest');
                case 'ablegen':
                    // Text des Akteneintrags steht rechts am Dokument und lässt sich dort ändern; „Text speichern“ legt noch nicht ab.
                    if (isset($_POST['akte_text'])) Dokumente::akteTextSpeichern($id, $text('akte_text'), $wer['name']);
                    if ($text('nur') === 'speichern') dk_weiter($zurueck . '#dk-akte', 'akte-text');
                    dk_weiter($bleib($base . '/'), Akte::ablegen($k, $id, !empty($_POST['eintrag']), $wer['name'], null, !empty($_POST['trotzdem']), (int)$text('nachgesehen')));
                case 'akte-nochmal':
                    Akte::nochmal($k, $id, $wer['name']);
                    dk_weiter($zurueck, 'akte-nochmal');
                case 'akte-steht':
                    dk_weiter(...(Akte::steht($id, $wer['name']) ? [$bleib($base . '/'), 'abgelegt'] : [$zurueck, 'akte-teil']));
                case 'akte-vorschlag':
                    Dokumente::akteTextSpeichern($id, '', $wer['name']);
                    dk_weiter($zurueck . '#dk-akte', 'akte-text');
                case 'telefonat':
                    Dokumente::telefonat($id, $text('an'), $wer['name']);
                    dk_weiter($zurueck . '#dk-telefonat', 'telefonat');
                case 'telefonat-notiz':
                    Dokumente::telefonatNotiz($id, (int)($_POST['nr'] ?? -1), $text('notiz'), $wer['name']);
                    dk_weiter($zurueck . '#dk-telefonat', 'telefonat-notiz');
                case 'an-arzt':
                    Dokumente::anArzt($id, $text('arzt'), $text('frage'), $wer, $personen);
                    $akte = Akte::beimVorlegen($k, $id, $wer['name']);
                    dk_weiter($heim($base . '/'), 'vorgelegt' . ($akte !== '' ? '-' . $akte : ''));
                case 'uebernehmen':
                    Uebernahme::uebernehmen($text('von'), $wer, $r, $personen);
                    dk_weiter($zurueck);                        // die Zeile „Von … übernommen“ mit „Rückgängig“ ist die Bestätigung
                case 'uebernehmen-zurueck':
                    $n = Uebernahme::zurueck($id, $wer);
                    dk_weiter($zurueck, $n ? 'uebernahme-zurueck' : '', $n ? '' : 'Davon ist nichts mehr offen.');
                case 'zurueckholen':
                    Dokumente::zurueckholen($id, $wer['name']);
                    dk_weiter($bleib($base . '/?id=' . $id), 'zurueck');
                case 'vidieren':
                    $ziel = !empty($_POST['weiter']) ? $zurueck : $base . '/vidieren';
                    $uebersicht = str_contains($zurueck, 'ansicht=uebersicht');
                    if ($uebersicht && preg_match('/^[0-9]{1,9}$/D', $text('danach'))) $ziel .= '#ue-' . $text('danach');
                    // Doppelter Klick (auch auf zwei Knöpfe): Der erste gilt, die Seite zeigt sein Ergebnis mit „Rückgängig“
                    [$vorher, $neue, $mt] = Rueck::gesperrt(static function () use ($k, $id, $wer, $text, $personen, $warten): array {
                        if (Rueck::doppelt($id, $wer['login'])) return [null, [], 0];
                        $d = Dokumente::eins($id);
                        $m = $d ? Mitteilen::gedrueckt($k, $d, $text('knopf')) : null;          // „Patient informieren …“: nur mit Einwilligung, sonst wird es eine Aufgabe
                        $stand = Rueck::stand([$id]);
                        $neu = Dokumente::vidierenMitAufgaben($id, $text('notiz'), is_array($_POST['tun'] ?? null) ? $_POST['tun'] : [], !empty($_POST['vermerk_aufgabe']), $wer, $personen, (string)strtok($text('knopf'), '|'), $m !== null);
                        return [$stand, $neu, $m ? Mitteilen::inSperre($k, $id, $m['text'], $m['weg'], $wer, true, Akte::patientMarke($d), ['n' . Mitteilen::letzte($id)], $warten) : 0];
                    });
                    if ($vorher === null) $weiterMitRueck($ziel, Rueck::ebenGesehen($id, $wer['login']));
                    // Auf Wunsch der Praxis legt Praxisherz ein vidiertes Dokument gleich in die Akte (nur wenn alles eindeutig ist).
                    $notiz = (string)(Dokumente::eins($id)['vidiert_notiz'] ?? '');
                    $abgelegt = Akte::nachVidieren($k, $id, $notiz !== '' && in_array($notiz, array_column(Dokumente::aufgaben($id), 'text'), true));
                    $zusatz = ($neue ? (count($neue) === 1 ? 'Aufgabe' : count($neue) . ' Aufgaben') . ' an die Anmeldung' : ($notiz !== '' ? 'Vermerk' : ''))
                        . ($notiz !== '' ? ' „' . mb_strimwidth($notiz, 0, 60, '…') . '“' : '') . ($abgelegt ? ($neue || $notiz !== '' ? ', ' : '') . (Uebergabe::laufend($id) !== null ? 'geht jetzt an T2med' : 'in die T2med-Akte gelegt') : '');
                    if ($mt > 0 && ($m = Mitteilen::eigene($mt, $wer['login']))) $zusatz = Mitteilen::WEGE[$m['weg']] . ' an den Patienten „' . Mitteilen::TEXTE[$m['text']] . '“' . ($zusatz !== '' ? ', ' . $zusatz : '');
                    // „Gesehen und weiter“ und die Tagesübersicht führen zum nächsten Dokument bzw. zurück in die Übersicht.
                    $weiterMitRueck($ziel, Rueck::merken('gesehen', $vorher, $wer, (string)$dieser, $neue, $zusatz, $mt));
                case 'merkblatt-stern':
                    Merkblatt::favorit($id, $wer['login'], $text('art') === '1');
                    dk_weiter($zurueck . '#m' . $id);
                case 'merkblatt-drucken':
                    Merkblatt::drucken($k, $id, $wer);
                    dk_weiter($zurueck, 'mb-druck');
                case 'merkblatt-bon':
                    Merkblatt::bon($k, $id, $wer);
                    dk_weiter($zurueck, 'mb-druck');
                case 'merkblatt-speichern':
                    if (!MerkblattAnsicht::pflegen()) dk_weiter($zurueck, '', 'Dafür fehlt Ihnen das Recht.');
                    Merkblatt::speichern($id, $text('name'), $text('stichwoerter'), $text('link'), $wer);
                    dk_weiter($zurueck, 'gespeichert');
                case 'merkblatt-loeschen':
                    if (!MerkblattAnsicht::pflegen()) dk_weiter($zurueck, '', 'Dafür fehlt Ihnen das Recht.');
                    Merkblatt::loeschen($id);
                    dk_weiter($zurueck, 'mb-weg');
                case 'merkblatt-geklaert':
                    Merkblatt::abhaken($id);
                    dk_weiter($zurueck, 'geklaert');
                case 'frist':
                    Frist::setzen($id, $text('wochen') !== '' ? '' : $text('tag'), (int)$text('wochen'), $wer);
                    dk_weiter($zurueck, 'frist');
                case 'frist-ohne':
                    Frist::ohne($id, $wer);
                    dk_weiter($zurueck, 'frist-ohne');
                case 'frist-beantwortet':
                    $vorher = Rueck::stand([$id]);
                    Frist::beantwortet($id, $wer);
                    if (!empty($_POST['erledigen']) && $r['eingang'] && !Dokumente::haelt($id)) {
                        if ($istMail($id)) Mailarchiv::verschieben($id, 'erledigt', $wer['name']); else Dokumente::erledigen($id, $wer['name']);
                        $weiterMitRueck($heim($base . '/'), Rueck::merken('beantwortet', $vorher, $wer, $zurueck, [], 'erledigt'));
                    }
                    $weiterMitRueck($zurueck, Rueck::merken('beantwortet', $vorher, $wer, $zurueck));
                case 'mitteilen':
                    $nr = Mitteilen::senden($k, $id, $text('text'), $text('art'), $wer, $r['vidieren'], $text('gesehen'), explode(',', $text('gezeigt')), $warten);
                    dk_weiter($zurueck . (str_contains($zurueck, '?') ? '&' : '?') . 'mt=' . $nr, 'mitgeteilt');
                case 'mitteilen-bogen':
                    $nr = Mitteilen::bogen($k, $id, $wer, $text('gesehen'));
                    dk_weiter($zurueck . (str_contains($zurueck, '?') ? '&' : '?') . 'mt=' . $nr, 'mitteilen-bogen');
                case 'mitteilen-zurueck':
                    Mitteilen::zurueck($k, $id, $wer);
                    dk_weiter($zurueck, 'mitteilen-weg');
                case 'mitteilen-geklaert':
                    Mitteilen::abhaken($id, $wer);
                    dk_weiter($zurueck, 'geklaert');
                case 'wiedervorlage':
                    Dokumente::wiedervorlage($id, $text('wieder'), $text('wieder_notiz'), $wer['name']);
                    dk_weiter($heim($base . '/'), 'wiedervorlage');
                case 'wiedervorlage-weg':
                    Dokumente::wiedervorlageWeg($id, $wer['name']);
                    dk_weiter($bleib($base . '/?id=' . $id), 'wiedervorlage-weg');
                case 'erledigen':
                    $vorher = Rueck::stand([$id]);
                    if ($istMail($id)) Mailarchiv::verschieben($id, 'erledigt', $wer['name']); else Dokumente::erledigen($id, $wer['name']);
                    $weiterMitRueck($heim($base . '/'), Rueck::merken('erledigt', $vorher, $wer, $zurueck));
                case 'oeffnen':
                    Dokumente::oeffnen($id, $wer['name']);
                    if ($istMail($id)) Mailarchiv::telefonDoch($id);
                    dk_weiter($bleib($base . '/?id=' . $id), 'geoeffnet');
                case 'papierkorb':
                    $vorher = Rueck::stand([$id]);
                    if ($istMail($id)) Mailarchiv::verschieben($id, 'papierkorb', $wer['name']); else Dokumente::inPapierkorb($id, $wer['name']);
                    $weiterMitRueck($heim($base . '/'), Rueck::merken('papierkorb', $vorher, $wer, $zurueck));
                case 'rueck':
                    $z = Rueck::zurueck($id, $wer);
                    dk_weiter(str_starts_with($z['ziel'], $base . '/') ? $z['ziel'] : $zurueck, $z['rest'] > 0 ? 'rueck-teil' : 'rueck');
                case 'an-t2med':
                    // Ganze KIM-Nachricht doch an T2med (KIM-Filter); ein zweiter Klick bewirkt nichts
                    $m = KimFilter::amDokument(Dokumente::eins($id) ?? []) ?? throw new InvalidArgumentException(KimFilter::haelt() ? KimFilter::WEG : 'Der KIM-Filter hält gerade nichts zurück.');
                    $vorher = Rueck::stand(array_column(KimFilter::dokumente($m['postfach'], $m['kennung']), 'id'));
                    $stand = KimFilter::freigeben($m['postfach'], $m['kennung'], $wer['name']);
                    if ($stand === 'weg') throw new InvalidArgumentException(KimFilter::WEG);
                    $rg = $stand === 'frei' ? Rueck::merken('t2med', $vorher, $wer, $zurueck, kim: [$m['postfach'], $m['kennung']]) : 0;
                    if ($rg > 0) $weiterMitRueck($heim($base . '/'), $rg);
                    dk_weiter($zurueck, $stand === 'frei' ? 't2med-frei' : 't2med-geholt');
                case 'an-t2med-zurueck':
                    $m = KimFilter::amDokument(Dokumente::eins($id) ?? []) ?? throw new InvalidArgumentException('Die Nachricht liegt nicht mehr im KIM-Postfach, vermutlich hat T2med sie abgeholt.');
                    $stand = KimFilter::zurueck($m['postfach'], $m['kennung'], $wer['name']);
                    if ($stand !== 'zurueck') throw new InvalidArgumentException($stand === 'abgeholt' ? KimFilter::GEHOLT : KimFilter::WEG);
                    dk_weiter($mitId($base . '/'), 't2med-zurueck');
                case 'wiederherstellen':
                    Dokumente::wiederherstellen($id, $wer['name']);
                    if ($istMail($id)) Mailarchiv::telefonDoch($id);
                    dk_weiter($bleib($base . '/?bereich=papierkorb'), 'wieder');
                case 'loeschen':
                    Dokumente::loeschen($id);
                    dk_weiter($heim($base . '/?bereich=papierkorb'), 'geloescht');
                case 'drehen':
                    Verarbeitung::drehen($id, (int)($_POST['seite'] ?? 0), (int)($_POST['grad'] ?? 0), $wer['name']);
                    dk_weiter($zurueck, 'gedreht');
                case 'seite-loeschen':
                    Verarbeitung::seiteLoeschen($id, (int)($_POST['seite'] ?? 0), $wer['name']);
                    dk_weiter($zurueck, 'seite-weg');
                case 'teilen':
                    Verarbeitung::teilen($id, (int)($_POST['seite'] ?? 0), $wer['name']);
                    dk_weiter($zurueck, 'geteilt');
                case 'anhaengen':
                    Verarbeitung::anhaengen($id, (int)($_POST['anderes'] ?? 0), $wer['name']);
                    dk_weiter($zurueck, 'angehaengt');
                case 'stapel':
                    $offen = [];
                    $ids = is_array($_POST['ids'] ?? null) ? array_map('intval', array_filter($_POST['ids'], 'is_scalar')) : [];
                    $vorher = Rueck::stand($ids);
                    Dokumente::stapel($ids, $text('was'), $wer['name'], $offen);
                    $weiterMitRueck($base . '/' . ($offen ? '?uebrig=' . implode(',', $offen) : ''), Rueck::merken($text('was') === 'erledigen' ? 'erledigt' : 'papierkorb', $vorher, $wer, $base . '/'));
                case 'regel-speichern':
                    Wissen::regelSpeichern($_POST, $personen);
                    dk_weiter($base . '/einstellungen#regeln', 'gespeichert');
                case 'regel-loeschen':
                    Wissen::regelLoeschen($text('regel'));
                    dk_weiter($base . '/einstellungen#regeln', 'regel-weg');
                case 'lernen':
                    Speicher::setzen('lernen', empty($_POST['lernen']) ? '0' : '1');
                    if (!empty($_POST['vergessen'])) Wissen::vergessen();
                    dk_weiter($base . '/einstellungen#regeln', 'gespeichert');
                case 'neu-lesen':
                    // Der Dienst übernimmt das Ergebnis; die Seite wartet nicht auf die KI.
                    $d = Dokumente::eins($id);
                    if (!$d || !in_array($d['status'], ['offen', 'vidiert'], true) || !Ki::an()) throw new InvalidArgumentException('Dieses Dokument lässt sich gerade nicht neu lesen.');
                    Dokumente::setzen($id, ['status' => 'lesen', 'ki_versuche' => 0, 'ki_zeit' => 0, 'ki_stand' => '', 'ki_fehler' => '']);
                    Ki::vorherWeg($id);
                    Ki::vorherMerken($d);          // „neu lesen“ darf Vorhandenes überschreiben, aber nicht, was ab jetzt eingetragen wird (und nie eine selbst geschriebene Zusammenfassung)
                    Dokumente::vermerken($id, $wer['name'], 'Neu lesen lassen');
                    if (Ki::ruht($k)) { Ki::erfassen($k, $id, true); dk_weiter($zurueck, 'neu-lesen-spaeter'); }
                    dk_weiter($zurueck, 'neu-lesen');
                case 'aufgabe':
                    $f = Dokumente::aufgabeNeu($id, $text('text'), $text('fuer'), $text('faellig'), $wer, $personen);
                    dk_weiter($zurueck, $f > date('Y-m-d') ? 'aufgabe-geplant' : 'aufgabe');
                case 'erinnern':          // Klick auf „Vormerken“: die einzige Stelle, an der etwas für den Recall vorgemerkt wird (Erinnern.php)
                    Erinnern::vormerken($k, $id, ctype_digit($text('anlass')) ? (int)$text('anlass') : -1, $text('termin'), $text('punkt'), $text('gesehen'), $wer['name']);
                    dk_weiter($zurueck . (str_contains($zurueck, 'ansicht=uebersicht') ? '#ue-' . $id : ''), 'erinnert');          // in „Neu für Sie“ wieder bei diesem Dokument
                case 'erinnern-weg':
                    Erinnern::zuruecknehmen($k, $id, $text('kennung'), $wer['name']);
                    dk_weiter($zurueck . (str_contains($zurueck, 'ansicht=uebersicht') ? '#ue-' . $id : ''), 'erinnert-weg');
                case 'aufgabe-erledigt':
                    Dokumente::aufgabeErledigt((int)($_POST['aufgabe'] ?? 0), !empty($_POST['erledigt']), $wer['name']);
                    dk_weiter($zurueck, 'aufgabe-ok');
                case 'aufgabe-loeschen':
                    Dokumente::aufgabeLoeschen((int)($_POST['aufgabe'] ?? 0), $wer);
                    dk_weiter($zurueck, 'aufgabe-ok');
                case 'dok-senden':
                    // Direkt am Dokument faxen: genau ein Empfänger, sofort
                    $d = Dokumente::eins($id);
                    if (!$d || !is_file(Dokumente::pfad($d)) || in_array($d['status'], ['neu', 'papierkorb'], true)) throw new InvalidArgumentException('Dieses Dokument lässt sich gerade nicht faxen.');
                    Faxen::markePruefen($text('fuer'), Faxen::markeDokument($d));
                    Faxen::dokumentSenden($id, (string)file_get_contents(Dokumente::pfad($d)), ['name' => $text('name'), 'nummer' => $text('nummer')], $wer, $text('schluessel'), ['titel' => Dokumente::titel($d), 'erledigt' => $r['eingang'] && !empty($_POST['erledigt'])]);
                    dk_weiter($zurueck, 'dok-gesendet');
                case 'dok-kim-senden':
                    $d = Dokumente::eins($id);
                    if (!$d || !is_file(Dokumente::pfad($d)) || in_array($d['status'], ['neu', 'papierkorb'], true)) throw new InvalidArgumentException('Dieses Dokument lässt sich gerade nicht senden.');
                    [$eintrag, $fehler] = Kim::dokumentSenden($d, $text('an'), $text('schluessel'), $k, $wer);
                    if ($fehler !== '') dk_weiter($base . '/ausgang?id=' . $eintrag, '', $fehler);
                    if ($r['eingang'] && !empty($_POST['erledigt'])) KimAustausch::erledigen($id, $wer);
                    dk_weiter($zurueck, 'dok-kim-gesendet');
                case 'dok-fax-erneut':
                    Faxen::erneut($meinFax(), $wer);
                    Dokumente::vermerken($id, $wer['name'], 'Fax erneut gesendet');
                    dk_weiter($zurueck, 'dok-fax-erneut');
                case 'dok-fax-weg':
                    Faxen::loeschen($meinFax(), true);
                    dk_weiter($zurueck, 'dok-fax-weg');
                case 'antwort-akte':
                    Akte::antwortAblegen($k, $meinFax(), $wer['name'], null, null, !empty($_POST['trotzdem']));
                    dk_weiter($zurueck, 'antwort-akte');
                case 'antwort-ohne':
                    dk_weiter($zurueck, Akte::antwortOhne($meinFax(), $wer['name']) ? 'antwort-ohne' : 'antwort-teil');
                case 'fax-entwurf':
                    $d = Dokumente::eins($id);
                    if (!$d || !is_file(Dokumente::pfad($d)) || in_array($d['status'], ['neu', 'papierkorb'], true)) throw new InvalidArgumentException('Dieses Dokument lässt sich gerade nicht faxen.');
                    // weg=mail: „An Patienten“ – der Patient des Dokuments wird übernommen; beim Fax nur ein sicher zugeordneter (sein Heim ist dann vorgewählt)
                    $mail = ($_POST['weg'] ?? '') === 'mail';
                    $patient = $mail && $d['p_nachname'] !== '' || !$mail && Faxen::patientSicher($d) ? ['nachname' => $d['p_nachname'], 'vorname' => $d['p_vorname'], 'geburtsdatum' => Dokumente::datumText((string)$d['p_geb']), 'nummer' => $d['p_nummer'], 'quelle' => 'dokument'] : [];
                    $fax = Faxen::entwurf((string)file_get_contents(Dokumente::pfad($d)), 'dokument', Dokumente::titel($d), $wer['name'], [], false, '', $mail ? 'mail' : 'fax', $patient);
                    Dokumente::vermerken($id, $wer['name'], $mail ? 'Als E-Mail an den Patienten in den Ausgang gelegt' : 'Als Fax-Entwurf in den Ausgang gelegt');
                    dk_weiter($base . '/ausgang?id=' . $fax, $mail ? 'pp-entwurf' : 'fax-entwurf');
                case 'kim-neu':
                case 'kim-senden':
                    if ($aktion === 'kim-neu') {
                        [$id, $neu, $fehler] = Kim::neu($_POST, $text('schluessel'), $wer['name'], $wer['login']);
                        if ($fehler !== '') dk_weiter($base . '/ausgang?id=' . $id, '', $fehler);
                        if (!$neu) dk_weiter($base . '/ausgang?id=' . $id, '');                // zweiter Klick: der erste gilt
                    }
                    $zurueck = $dieser = $base . '/ausgang?id=' . $id;
                    if ($aktion === 'kim-senden') Kim::setzen($id, $_POST, $wer['name'], $wer['login']);
                    $buch = Kim::insVerzeichnis(Kim::daten((array)Faxen::eins($id))['an'], $text('buchname')) ? '-buch' : '';
                    if (($_POST['nur'] ?? '') === 'speichern') dk_weiter($zurueck, $buch !== '' ? 'kim-gespeichert-buch' : 'gespeichert');
                    Kim::senden($id, $k, $wer, (string)($k->praxis()['name'] ?? ''));
                    dk_weiter($base . '/ausgang?bereich=gesendet&id=' . $id, 'kim-gesendet' . $buch);
                case 'kim-nochmal':
                    Kim::nochmal($id, $wer['name']);
                    dk_weiter($base . '/ausgang?id=' . $id, '');
                case 'antworten':          // Schreibfeld am Dokument: der Weg steht im Formular, geprüft wird hier noch einmal
                case 'kim-antwort':        // dasselbe aus einer Seite, die vor dem Update geöffnet wurde
                    $weg = $aktion === 'kim-antwort' ? 'kim' : $text('weg');
                    if (in_array($weg, ['kim', 'mail'], true)) $dieser = rtrim((string)preg_replace('/(?<=[?&])antwort=[a-z0-9]*(&|$)/', '', $zurueck), '?&') . (str_contains($zurueck, '?') ? '&' : '?') . 'antwort=' . $weg;      // nach einem Fehler ist das Feld wieder offen
                    if (!($d = Dokumente::eins($id)) || !AntwortFeld::erlaubt($d)) throw new InvalidArgumentException('Auf dieses Dokument können Sie nicht antworten.');
                    $fertig = $r['eingang'] && !empty($_POST['erledigt']);
                    if ($weg === 'kim') $nr = KimAustausch::antworten($id, $text('text'), $text('schluessel'), $wer, $warten, $text('an'), $k->signatur(),
                        ['anhang' => $_POST['anhang'] ?? [], 'ohne_dok' => $aktion === 'antworten' && empty($_POST['mit_dok']), 'erledigt' => $fertig]);
                    elseif ($weg === 'mail') $nr = MailAntwort::senden($k, $d, AntwortFeld::kontakt($d), $text('text'), $text('mailan'), $text('schluessel'), $wer, $warten, $fertig);
                    else throw new InvalidArgumentException('Bitte den Weg wählen.');
                    $ziel = rtrim((string)preg_replace('/(?<=[?&])(ka|ma|antwort)=[a-z0-9]*(&|$)/', '', $zurueck), '?&');
                    if ((Dokumente::eins($id)['status'] ?? '') === 'erledigt' && $d['status'] !== 'erledigt') $ziel = rtrim((string)preg_replace('/(?<=[?&])id=[0-9]*(&|$)/', '', $ziel), '?&');          // weiter mit der Liste
                    dk_weiter($ziel . (str_contains($ziel, '?') ? '&' : '?') . ($weg === 'kim' ? 'ka=' : 'ma=') . $nr, $weg === 'kim' ? 'kim-antwort' : 'mail-antwort');
                case 'mail-antworten-zurueck':
                    MailAntwort::zurueck($k, $id, $wer);
                    dk_weiter($zurueck, 'mail-antwort-zurueck');
                case 'mail-antwort-weg':
                    if (!($d = Dokumente::eins($id)) || !AntwortFeld::erlaubt($d)) throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht.');
                    MailAntwort::abhaken((int)$text('nr'), $id, $wer);
                    dk_weiter($zurueck, 'mail-antwort-weg');
                case 'kim-antwort-nochmal':
                case 'kim-antwort-weg':
                    if (!($d = Dokumente::eins($id)) || !KimAnsicht::antwortErlaubt($d)) throw new InvalidArgumentException('Auf dieses Dokument können Sie nicht per KIM antworten.');
                    KimAustausch::entscheiden((int)$text('nr'), $id, $aktion === 'kim-antwort-nochmal', $wer);
                    dk_weiter($zurueck, $aktion);
                case 'kim-antwort-zurueck':
                    KimAustausch::zurueck($id, $wer);
                    dk_weiter($zurueck, 'kim-antwort-zurueck');
                case 'pp-weg':
                    Patientenpost::wegSetzen($id, $text('weg'), $wer['name']);
                    dk_weiter($base . '/ausgang?id=' . $id, '');
                case 'pp-patient':
                    Faxen::empfaengerMerken($id, $text('empf_name'), $text('empf_nummer'));
                    Patientenpost::patientSetzen($id, $_POST, $wer['name']);
                    dk_weiter($base . '/ausgang?id=' . $id, '');
                case 'pp-senden':
                    if (($_POST['dann'] ?? '') === 'einwilligung') {     // Knopf „Fragebogen zur Einwilligung schicken“ im Senden-Formular: nimmt E-Mail und Handy mit
                        Patientenpost::einwilligungAnfordern($id, $_POST, $wer, (string)($k->praxis()['name'] ?? ''));
                        dk_weiter($base . '/ausgang?id=' . $id, 'pp-einwilligung');
                    }
                    if (($_POST['dann'] ?? '') === 'nicht-von-selbst') {
                        Patientenpost::nichtVonSelbst($id, $wer);
                        dk_weiter($base . '/ausgang?id=' . $id, 'pp-nicht-von-selbst');
                    }
                    Patientenpost::senden($k, $id, $_POST, $wer, $warten);
                    dk_weiter($base . '/ausgang?id=' . $id, 'pp-gesendet');
                case 'pp-senden-zurueck':
                    Patientenpost::zuruecknehmen($k, $id, $wer);
                    dk_weiter($base . '/ausgang?id=' . $id, 'pp-senden-zurueck');
                case 'pp-einwilligung-zurueck':
                    Patientenpost::anforderungZurueck($k, $id, $wer);
                    dk_weiter($base . '/ausgang?id=' . $id, 'pp-einwilligung-zurueck');
                case 'pp-einwilligung':
                    Patientenpost::einwilligungAnfordern($id, $_POST, $wer, (string)($k->praxis()['name'] ?? ''));
                    dk_weiter($base . '/ausgang?id=' . $id, 'pp-einwilligung');
                case 'pp-nochmal':
                    Patientenpost::nochmal($id, $wer['name']);
                    dk_weiter($base . '/ausgang?id=' . $id, 'pp-nochmal');
                case 'fax-senden':
                    if ($f = Faxen::eins($id)) Faxen::markePruefen($text('fuer'), Faxen::markeEntwurf($f));
                    $n = Faxen::senden($id, is_array($_POST['empf'] ?? null) ? $_POST['empf'] : [], is_array($_POST['anhang'] ?? null) ? $_POST['anhang'] : [], $wer, !empty($_POST['merken']));
                    dk_weiter($base . '/ausgang?id=' . $id, $n > 1 ? 'fax-mehrere' : 'fax-gesendet');
                case 'fax-erneut':
                    Faxen::erneut($id, $wer);
                    dk_weiter($base . '/ausgang?id=' . $id, 'fax-erneut');
                case 'fax-abbrechen':
                    Faxen::abbrechen($id, $wer['name']);
                    dk_weiter($zurueck, 'fax-abbruch');
                case 'fax-entwurf-zurueck':
                    Faxen::alsEntwurf($id, $wer['name']);
                    dk_weiter($base . '/ausgang?id=' . $id, 'fax-zurueck');
                case 'fax-loeschen':
                    Faxen::loeschen($id);
                    dk_weiter(preg_replace('/([?&])id=[0-9]+&?/', '$1', $zurueck) ?? $zurueck, 'fax-weg');
                case 'kontakt-favorit':
                    Faxen::favoritSetzen((string)($_POST['nummer'] ?? ''), ($_POST['an'] ?? '') === '1');
                    dk_weiter($zurueck, 'gespeichert');
                case 'fax-frueher':
                    Faxen::entfallenSetzen((string)($_POST['nummer'] ?? ''), ($_POST['an'] ?? '') === '1');
                    dk_weiter($zurueck, 'gespeichert');
                case 'fax-einst':
                    Faxen::einstellungenSpeichern($_POST);
                    dk_weiter($base . '/einstellungen#fax', 'gespeichert');
                case 'fax-drucker':
                    Faxen::druckerSpeichern(is_array($_POST['drucker'] ?? null) ? $_POST['drucker'] : []);
                    dk_weiter($base . '/einstellungen#' . $teil, 'gespeichert');
                case 'aufbereitung':
                    foreach (['leer', 'ocr', 'drehen', 'verkleinern'] as $s) Speicher::setzen($s, empty($_POST[$s]) ? '' : '1');
                    dk_weiter($base . '/einstellungen#aufbereitung', 'gespeichert');
                case 'ki':
                    Ki::speichern($k, $_POST);
                    dk_weiter($base . '/einstellungen#ki', 'gespeichert');
                case 'post-speichern':
                    Post::umgangSpeichern($text('post'), $_POST);
                    dk_weiter($base . '/einstellungen#post', 'post-ok');
                case 'post-teil':
                    Post::unvollstaendigErledigt($text('post'));
                    dk_weiter($base . '/einstellungen#post', 'post-teil');
                case 'post-filter':
                    KimFilter::speichern($_POST);
                    dk_weiter($base . '/einstellungen/kim-filter', KimFilter::raeumt() ? 'filter-raeumt' : (KimFilter::an() ? 'filter-an' : 'filter-aus'));
                case 'post-filter-rechner':
                    KimFilter::zulassen($text('adresse'));
                    dk_weiter($base . '/einstellungen/kim-filter', 'filter-rechner');
                case 'post-filter-geben':
                    $n = KimFilter::geben($text('post'), (int)$text('zahl'));
                    dk_weiter($base . '/einstellungen#post', $n > 0 ? 'filter-geben' : 'filter-nichts');
                case 'benennung':
                    PraxisherzDokumente\Benennung::speichern($_POST);
                    dk_weiter($base . '/einstellungen#benennung', 'gespeichert');
                case 't2med':
                    $kuerzel = trim($text('kuerzel'));
                    if (!preg_match('/^[A-Za-z0-9äöüÄÖÜ]{1,12}$/Du', $kuerzel)) throw new InvalidArgumentException('Kürzel: 1 bis 12 Buchstaben oder Ziffern.');
                    Speicher::setzen('eintrag', empty($_POST['eintrag']) ? '' : '1');
                    Speicher::setzen('arzt_ablage', empty($_POST['arzt_ablage']) ? '' : '1');
                    Speicher::setzen('auto_ablage', empty($_POST['auto_ablage']) ? '' : '1');
                    Speicher::setzen('kuerzel', $kuerzel);
                    dk_weiter($base . '/einstellungen#t2med', 'gespeichert');
                case 'ablauf':
                    $stunden = trim($text('dringend_stunden'));
                    if (!preg_match('/^[0-9]{1,2}$/D', $stunden) || (int)$stunden > 72) throw new InvalidArgumentException('Stunden bitte als Zahl von 0 bis 72 (0 = kein Hinweis).');
                    Speicher::setzen('dringend_arzt', empty($_POST['dringend_arzt']) ? '' : '1');
                    Speicher::setzen('dringend_stunden', (string)(int)$stunden);
                    dk_weiter($base . '/einstellungen#ablauf', 'gespeichert');
                case 'vidierknoepfe':
                    Vidierknoepfe::speichern($_POST);
                    dk_weiter($base . '/einstellungen#' . $teil, 'knoepfe');
                default:
                    dk_weiter($zurueck, '', 'Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            if (in_array($aktion, ['regel-speichern', 'regel-loeschen', 'lernen'], true)) dk_weiter($base . '/einstellungen' . (preg_match('/^(neu|[0-9a-f]{8})$/D', $text('wahl')) ? '?regel=' . $text('wahl') : '') . '#regeln', '', $e->getMessage());
            if (in_array($aktion, ['post-filter', 'post-filter-rechner'], true)) dk_weiter($base . '/einstellungen/kim-filter', '', $e->getMessage());
            if (str_starts_with($aktion, 'post-')) dk_weiter($base . '/einstellungen' . (preg_match('/^([0-9a-f]{8})$/D', $text('wahl')) ? '?post=' . $text('wahl') : '') . '#post', '', $e->getMessage());
            if ($aktion === 'merkblatt-speichern') dk_weiter($zurueck . '?m=' . $id . '#m' . $id, '', $e->getMessage());
            dk_weiter($teil !== '' ? $base . '/einstellungen#' . $teil : (string)$dieser, '', $e->getMessage());
        }
    }

    if ($rel === '/einstellungen/kim-filter') {
        // Abschnitt für Einrichtung → Verbindungen → KIM: core.js holt ihn und setzt ihn dort ein; wer die Adresse öffnet, landet auf der Seite der Basis
        if (!$r['admin']) $k->verweigern();
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        if (($_SERVER['HTTP_X_PRAXISHERZ_TEIL'] ?? '') !== 'kim-filter') { header('Location: ' . KimFilter::BASIS, true, 303); $GLOBALS['dk_ort'] = KimFilter::BASIS; exit; }
        try { Post::abgleichen(); } catch (Throwable) { /* gezeigt wird der letzte Stand */ }
        header('Cache-Control: no-store'); header('Content-Type: text/html; charset=utf-8');
        $f = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(dk_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
        echo '<div data-teil="kim-filter">' . PostAnsicht::filter(Ansicht::meldung(is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null, $f)) . '</div>';
        exit;
    }
    if ($rel === '/einstellungen/kim-filter.crt') {
        if (!$r['admin']) $k->verweigern();
        if (($zert = KimFilter::zertifikat()) === '') { http_response_code(404); echo 'Noch kein Zertifikat vorhanden.'; exit; }
        header('Content-Type: application/x-x509-ca-cert'); header('Content-Disposition: attachment; filename="praxisherz-kim-filter.crt"'); header('Cache-Control: no-store');
        echo $zert; exit;
    }
    if (!in_array($rel, ['/', '/emails', '/ausgang', '/vidieren', '/aufgaben', '/einstellungen', '/foto', '/merkblaetter'], true)) { http_response_code(404); echo 'Seite nicht gefunden.'; exit; }
    if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
    if ($rel === '/einstellungen' && !$r['admin']) $k->verweigern();
    if ($rel === '/vidieren' && !$r['vidieren']) $k->verweigern();
    // Wer nur vidiert, landet dort.
    if ($rel === '/' && !$r['eingang']) { $ziel = $base . ($r['vidieren'] ? '/vidieren' : '/ausgang'); header('Location: ' . $ziel, true, 303); $GLOBALS['dk_ort'] = $ziel; exit; }
    if ($rel === '/aufgaben' && !$r['eingang'] && !$r['vidieren']) $k->verweigern();
    if ($rel === '/foto' && !$r['eingang']) $k->verweigern();
    if ($rel === '/emails' && !$r['eingang']) $k->verweigern();
    if ($rel === '/emails') { try { Mailarchiv::telefonStand(); } catch (Throwable) { /* Stand aus dem Telefon kommt dann mit dem Dienst */ } }
    if (in_array($rel, ['/', '/vidieren', '/emails'], true)) $faxStand();
    if ($rel === '/' && ($_GET['bereich'] ?? '') === 'arzt') Dokumente::wartenGesehen($wer['login']);
    if ($rel === '/ausgang') { Faxen::abgleichen(); Patientenpost::abgleichen($k); }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(dk_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $meldung = Ansicht::meldung($ok, $fehler);
    // Steht „Rückgängig“ da, sagt die Leiste alles; die Meldung „unterwegs“ käme zu früh
    if ($fehler === null && ($rueck = Ansicht::rueck($k, $rel, $_GET)) !== '') $meldung = $rueck . (in_array($ok, ['pp-gesendet', 'pp-einwilligung', 'mail-beantwortet', 'mitgeteilt', 'mitteilen-bogen'], true) ? '' : $meldung);
    $inhalt = match ($rel) {
        '/' => Ansicht::eingang($meldung, $_GET, $personen, $k, 'eingang'),
        '/vidieren' => ($_GET['ansicht'] ?? '') === 'uebersicht' ? Ansicht::uebersicht($meldung, $personen) : Ansicht::eingang($meldung, $_GET, $personen, $k, 'vidieren'),
        '/emails' => MailAnsicht::seite($meldung, $_GET, $personen, $k),
        '/ausgang' => FaxAnsicht::ausgang($meldung, $_GET, $k),
        '/merkblaetter' => '<main class="modul dk">' . MerkblattAnsicht::seite($meldung, $_GET, $k) . '</main>',
        '/aufgaben' => Ansicht::aufgaben($meldung, $wer['name']),
        '/foto' => Ansicht::foto($meldung, $wer['login']),
        '/einstellungen' => Ansicht::einstellungen($meldung, $k),
    };
    echo $k->rahmen('Dokumente', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('dokumente: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Die Dokumente sind gerade nicht erreichbar.';
}
