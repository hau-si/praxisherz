<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Signatur“ (nginx → php-fpm als ph-signatur). Die Basis hat die Anmeldung vorher geprüft
 * (auth_request) und Benutzer, Rolle und Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSignatur\{Ablage, Ansicht, Daten, Pad, Seite, Speicher, Start};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = preg_match('#^/[a-z0-9-]{1,31}$#D', (string)($_SERVER['PRAXISHERZ_PFAD'] ?? '')) ? (string)$_SERVER['PRAXISHERZ_PFAD'] : '/signatur';
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';

if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'starter') {
    // POST /starter/signatur: nur mit der Prüfung der Basis (auth_request), nie direkt aus dem Browser.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    try {
        if (($_SERVER['PRAXISHERZ_STARTER_GEPRUEFT'] ?? '') !== '1') $antwort(['error' => 'Starter nicht autorisiert.'], 401);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'POST erforderlich.'], 405);
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '') $antwort(['error' => 'Nur für den Arbeitsplatz-Starter.'], 403);
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) $antwort(['error' => 'JSON erforderlich.'], 415);
        $roh = (string)file_get_contents('php://input', false, null, 0, 32769);
        $eingabe = strlen($roh) <= 32768 ? json_decode($roh, true) : null;
        if (!is_array($eingabe)) $antwort(['error' => 'Ungültige Anfrage.'], 400);
        // Auftrag als GDT-Datei oder Aufruf mit FHIR-Kontext: beide gehen nebeneinander (Einrichtung → T2med → Zugang je Modul).
        if (PraxisherzGdt::istAufruf(new PraxisherzModul('signatur'), $eingabe)) $antwort(PraxisherzSignatur\Start::ausGdt(new PraxisherzModul('signatur'), $eingabe, (string)($_SERVER['HTTP_HOST'] ?? '')));
        $antwort(PraxisherzSignatur\Start::anlegen($eingabe, sg_fhir(), (string)($_SERVER['HTTP_HOST'] ?? '')));
    } catch (InvalidArgumentException | RuntimeException $e) {
        $antwort(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('signatur starter: ' . get_class($e));
        $antwort(['error' => 'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.'], 500);
    }
}

try {
    $k = sg_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    // Schreibende Anfragen nur von Seiten dieses Servers (wie in den übrigen Modulen; ohne Kopf Sec-Fetch-Site = Programm oder älterer Browser).
    if (!in_array((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true) && !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true)) { http_response_code(403); echo 'Nicht erlaubt.'; exit; }
    $darfVorgang = $k->recht('vorgaenge');
    if ($darfVorgang) {
        // Praxisdrucker für den Hintergrund merken; fällige Ausdrucke nach der Unterschrift (je Vorgang einmal, auch der Pad-Dienst druckt).
        try { \PraxisherzSignatur\Druck::merken($k); if (\PraxisherzSignatur\Druck::offen() > 0) \PraxisherzSignatur\Druck::lauf($k); } catch (Throwable) { /* Druck hält keine Seite auf */ }
    }
    $darfVorlage = $k->recht('vorlagen');
    if (!$darfVorgang && !$darfVorlage) $k->verweigern();
    if ($rel === '/hinweise') {
        // Für Seitenleiste und Morgenübersicht der Basis: nur Zahlen, keine Patientennamen.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
        echo json_encode(['hinweise' => $darfVorgang ? Seite::hinweise(sg_basis()) : []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($rel === '/patient-uebergabe' || $rel === '/uebergabe-einloesen') {
        // Patient im selben Tab an ein anderes Modul geben bzw. von dort übernehmen (PraxisherzUebergabe der Basis, mit T2med-Zugang).
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$darfVorgang || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo '{"error":"Nicht erlaubt."}'; exit; }
        try {
            if ($rel === '/patient-uebergabe') { echo json_encode(['code' => PraxisherzSignatur\Start::uebergeben((string)($_POST['ziel'] ?? ''), (string)($_POST['kontext'] ?? ''))]); exit; }
            $_POST['code'] = PraxisherzSignatur\Start::ausUebergabe((string)($_POST['von'] ?? ''), (string)($_POST['code'] ?? ''), sg_fhir(), (string)($_SERVER['HTTP_HOST'] ?? ''));
            $rel = '/start-einloesen';
        } catch (InvalidArgumentException | RuntimeException $e) {
            http_response_code(409); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); exit;
        }
    }
    if ($rel === '/start-einloesen') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$darfVorgang || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo '{"error":"Nicht erlaubt."}'; exit; }
        $z = Start::einloesen((string)($_POST['code'] ?? ''));
        if (!$z) { http_response_code(410); echo '{"error":"Startlink abgelaufen oder schon verwendet. Bitte erneut aus T2med öffnen."}'; exit; }
        if (isset($z['fehler'])) { http_response_code(502); echo json_encode(['error' => $z['fehler']], JSON_UNESCAPED_UNICODE); exit; }
        echo json_encode($z, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($rel === '/zur-kasse') {
        // Patientenübergabe an die Kasse mit dem T2med-Zugang dieses Aufrufs (Knopf „Zur Kasse“ in der Patientenkarte).
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$darfVorgang || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo '{"error":"Nicht erlaubt."}'; exit; }
        $kasse = sg_modulPfad('kasse');
        try {
            if ($kasse === null) throw new InvalidArgumentException('Die Kasse ist nicht installiert oder für Sie nicht freigegeben.');
            $code = \PraxisherzSignatur\Uebergabe::anKasse((string)($_POST['kontext'] ?? ''));
            echo json_encode(['url' => $kasse . '#uebergabe=' . $code]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            http_response_code(409); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
    if ($rel === '/editor/speichern' || $rel === '/editor/bild') {
        // Editor (Bausteine): Speichern als JSON, Bilder roh (nicht multipart, file_uploads ist aus). Recht „vorlagen“, Suite-CSRF im Kopf.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'Nur POST.'], 405);
        if (!$darfVorlage) $antwort(['error' => 'Keine Berechtigung für Vorlagen.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $antwort(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            if ($rel === '/editor/bild') {
                $bytes = (string)file_get_contents('php://input', false, null, 0, \PraxisherzSignatur\Bausteine::MAX_BILD + 1);
                $antwort(['ok' => true, 'datei' => \PraxisherzSignatur\Bausteine::bildSpeichern($bytes)]);
            }
            $in = json_decode((string)file_get_contents('php://input', false, null, 0, 300000), true);
            if (!is_array($in)) $antwort(['error' => 'Ungültige Anfrage.'], 400);
            $id = Seite::vorlageSpeichern(['id' => (int)($in['id'] ?? 0), 'art' => (string)($in['art'] ?? ''), 'titel' => (string)($in['titel'] ?? ''), 'aktiv' => !empty($in['aktiv']), 'kuerzel' => (string)($in['kuerzel'] ?? ''), 'gruppen' => (string)($in['gruppen'] ?? ''), 'leistungen' => (string)($in['leistungen'] ?? ''), 'ablauf' => !empty($in['ablauf']), 'zweite' => (string)($in['zweite'] ?? ''), 'bloecke' => $in['bloecke'] ?? null]
                + (array_key_exists('kassenleistungen', $in) ? ['kassenleistungen' => $in['kassenleistungen']] : []) + (array_key_exists('preis', $in) ? ['preis' => $in['preis']] : []) + (array_key_exists('gilt', $in) ? ['gilt' => $in['gilt']] : [])
                + (array_key_exists('symbol', $in) ? ['symbol' => (string)$in['symbol']] : []) + (array_key_exists('farbe', $in) ? ['farbe' => (int)$in['farbe']] : []));
            $v = Seite::vorlage($id);
            $antwort(['ok' => true, 'id' => $id, 'version' => (int)$v['version']]);
        } catch (InvalidArgumentException $e) {
            $antwort(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('signatur editor: ' . get_class($e) . ': ' . $e->getMessage());
            $antwort(['error' => 'Speichern nicht möglich (' . get_class($e) . ').'], 500);
        }
    }
    if ($rel === '/editor/export') {
        // Vorlagen als JSON-Datei herunterladen (?id=<id> eine, sonst alle). Recht „vorlagen“.
        if (!$darfVorlage) $k->verweigern();
        try {
            $id = (int)($_GET['id'] ?? 0);
            $json = Seite::vorlagenExport($id > 0 ? [$id] : []);
        } catch (InvalidArgumentException $e) { http_response_code(404); echo sg_h($e->getMessage()); exit; }
        $name = $id > 0 ? preg_replace('/[^A-Za-z0-9ÄÖÜäöüß_-]+/u', '-', (string)(Seite::vorlage($id)['titel'] ?? 'vorlage')) : 'alle';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="signatur-vorlagen-' . date('Y-m-d') . '.json"; filename*=UTF-8\'\'' . rawurlencode('signatur-vorlage-' . trim((string)$name, '-') . '-' . date('Y-m-d') . '.json'));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $json;
        exit;
    }
    if ($rel === '/ki-entwurf') {
        // Vorlage von der KI entwerfen lassen (Assistent der Basis). JSON, Suite-CSRF im Kopf, Recht „vorlagen“.
        $antwort = static function (array $d, int $code): never { header('Content-Type: application/json; charset=utf-8'); http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'Nur POST.'], 405);
        if (!$darfVorlage) $antwort(['error' => 'Keine Berechtigung für Vorlagen.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $antwort(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!class_exists('PraxisherzKiEntwurf')) $antwort(['error' => 'Dafür ist eine neuere Basis nötig (Einrichtung → Updates).'], 422);
        $ki = \PraxisherzSignatur\KiEntwurf::class;
        \PraxisherzKiEntwurf::route($k, $ki::ANWEISUNG, [$ki, 'pruefen'], static fn(array $e): string => $base . '/editor?vorlage=' . $ki::speichern($e) . '&ki=1');
    }
    if ($rel === '/editor/uebersetzen') {
        // Sprachfassung mit DeepL anlegen/erneuern (inaktiv, zum Prüfen). JSON {id, sprache}, Suite-CSRF im Kopf, Recht „vorlagen“.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'Nur POST.'], 405);
        if (!$darfVorlage) $antwort(['error' => 'Keine Berechtigung für Vorlagen.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $antwort(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 1000), true);
        try {
            $id = sg_uebersetzung()->vorlage((int)($in['id'] ?? 0), (string)($in['sprache'] ?? ''));
            $antwort(['ok' => true, 'id' => $id]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $antwort(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('signatur uebersetzen: ' . get_class($e));
            $antwort(['error' => 'Übersetzen nicht möglich (' . get_class($e) . ').'], 500);
        }
    }
    if ($rel === '/editor/import') {
        // Exportdatei roh hochladen (nicht multipart). Legt nur neue Vorlagen an.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'Nur POST.'], 405);
        if (!$darfVorlage) $antwort(['error' => 'Keine Berechtigung für Vorlagen.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $antwort(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $titel = Seite::vorlagenImport((string)file_get_contents('php://input', false, null, 0, Seite::MAX_IMPORT + 1));
            $antwort(['ok' => true, 'titel' => $titel]);
        } catch (InvalidArgumentException | JsonException $e) {
            $antwort(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('signatur import: ' . get_class($e));
            $antwort(['error' => 'Import nicht möglich (' . get_class($e) . ').'], 500);
        }
    }
    if ($rel === '/patient-karte') PraxisherzKarte::beantworten(...[$k, static fn(array $p, string $vorgang): array => \PraxisherzSignatur\Karte::zeilen($darfVorgang, sg_basis(), $p, $vorgang),
        static fn(array $p): array => \PraxisherzSignatur\Karte::mehr($darfVorgang, sg_basis(), $p), [
            'widerrufen' => static fn(array $p): string => \PraxisherzSignatur\Karte::widerrufen($darfVorgang, $p),
            'pruefen' => static fn(array $p, array $in): string => Daten::starten($k, $darfVorgang, $p, is_string($in['ziel'] ?? null) ? $in['ziel'] : ''),
            'pruefen-weg' => static fn(array $p, array $in): string => Daten::abbrechen($k, $darfVorgang, $p, is_string($in['kennung'] ?? null) ? $in['kennung'] : ''),
            'pruefen-uebernehmen' => static fn(array $p, array $in): string => Daten::uebernehmen($k, $darfVorgang, $p, is_string($in['kennung'] ?? null) ? $in['kennung'] : '', static fn() => sg_fhir()),
            'pruefen-verwerfen' => static fn(array $p, array $in): string => Daten::verwerfen($k, $darfVorgang, $p, is_string($in['kennung'] ?? null) ? $in['kennung'] : ''),
        ], 'Unterschriften', static fn(array $p): ?array => Daten::stand($k, $darfVorgang, $p)]
        // Kontaktdaten auf Klick nach T2med, mit dem Aufruf, den dieses Modul gerade hat
        + (defined('PraxisherzKarte::T2MED') ? ['t2med' => ['fhir' => static fn() => sg_fhir(), 'zugang' => static fn(string $kontext): ?string => $darfVorgang ? \PraxisherzSignatur\Speicher::tokenHolen($kontext) : null]] : [])
        // Übersicht des Patienten: kennt erst die neuere Basis; Basis und Module werden getrennt aktualisiert
        + (defined('PraxisherzKarte::MAX_VERLAUF') ? ['uebersicht' => static fn(array $p): array => \PraxisherzSignatur\Uebersicht::daten($darfVorgang, sg_basis(), $p)] : []));
    if ($rel === '/einwilligungen') {
        // Gültige/abgelaufene Einwilligungen eines Patienten (für die Dokumentliste). Nur Lesen, nur mit Recht auf Vorgänge.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$darfVorgang) { http_response_code(403); echo '{"error":"Keine Berechtigung."}'; exit; }
        // Der Patient steht im Körper der Anfrage, nie in der Adresse (Protokolle des Webservers).
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) { http_response_code(403); echo '{"error":"Nicht erlaubt."}'; exit; }
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 2000), true);
        $feld = static fn(string $f, int $max): string => is_string($ein[$f] ?? null) ? mb_substr(trim($ein[$f]), 0, $max) : '';
        $s = Seite::patientSchluessel($feld('patient_id', 64), $feld('name', 80), $feld('geb', 20));
        echo json_encode(['einwilligungen' => array_map(fn($e) => ['vorlage' => $e['vorlage_id'], 'bis' => date('d.m.Y', $e['bis']), 'gueltig' => $e['gueltig']], Seite::einwilligungen($s))], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($rel === '/druck') {
        // Drucken vor und nach der Unterschrift. JSON {art: vorher (felder des Formulars) | vorgang (id, nochmal) | danach (id, an)}, Suite-CSRF im Kopf.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{"error":"Nur POST."}'; exit; }
        if (!$darfVorgang) { http_response_code(403); echo '{"error":"Keine Berechtigung."}'; exit; }
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) { http_response_code(403); echo json_encode(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], JSON_UNESCAPED_UNICODE); exit; }
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 40000), true);
        try {
            $art = is_array($in) ? (string)($in['art'] ?? '') : '';
            if ($art === 'vorher') {
                $f = array_filter(is_array($in['felder'] ?? null) ? $in['felder'] : [], 'is_string');
                \PraxisherzSignatur\Druck::vorher($k, $f, (string)($f['kontext'] ?? ''));
                echo json_encode(['ok' => true, 'zeit' => date('H:i'), 'am' => $k->amDrucker('buero')], JSON_UNESCAPED_UNICODE);
            } elseif ($art === 'vorgang') {
                $wo = \PraxisherzSignatur\Druck::vorgang($k, (int)($in['id'] ?? 0), ($in['nochmal'] ?? false) === true);
                echo json_encode(['ok' => true, 'zeit' => date('H:i'), 'wo' => $wo, 'am' => $k->amDrucker('buero')], JSON_UNESCAPED_UNICODE);
            } elseif ($art === 'danach') {
                \PraxisherzSignatur\Druck::danachSetzen((int)($in['id'] ?? 0), ($in['an'] ?? false) === true);
                echo '{"ok":true}';
            } else throw new InvalidArgumentException('Unbekannte Anfrage.');
        } catch (InvalidArgumentException | RuntimeException $e) { http_response_code(409); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
        exit;
    }
    if ($rel === '/pad-taste') {
        // Am Pad weiterblättern vom PC aus. JSON {id, taste: weiter|zurueck}, Suite-CSRF im Kopf, Recht auf Vorgänge.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{"error":"Nur POST."}'; exit; }
        if (!$darfVorgang) { http_response_code(403); echo '{"error":"Keine Berechtigung."}'; exit; }
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) { http_response_code(403); echo json_encode(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], JSON_UNESCAPED_UNICODE); exit; }
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 1000), true);
        try {
            Seite::padTaste((int)($in['id'] ?? 0), (string)($in['taste'] ?? ''));
            echo '{"ok":true}';
        } catch (InvalidArgumentException $e) { http_response_code(409); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
        exit;
    }
    if ($rel === '/favorit') {
        // Favorit einer Vorlage an/aus (für die ganze Praxis, wie im Fax). JSON {id, an}, Suite-CSRF im Kopf.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{"error":"Nur POST."}'; exit; }
        if (!$darfVorgang && !$darfVorlage) { http_response_code(403); echo '{"error":"Keine Berechtigung."}'; exit; }
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) { http_response_code(403); echo json_encode(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], JSON_UNESCAPED_UNICODE); exit; }
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 1000), true);
        try {
            Seite::favorit((int)($in['id'] ?? 0), !empty($in['an']));
            echo '{"ok":true}';
        } catch (InvalidArgumentException $e) { http_response_code(404); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
        exit;
    }
    if (preg_match('#^/bild/([0-9a-f]{64}\.(png|jpg))$#D', $rel, $m)) {
        // Bilder der Vorlagen (Editor-Vorschau, Ansicht). Nur mit Recht auf Vorgänge oder Vorlagen.
        if (!$darfVorgang && !$darfVorlage) $k->verweigern();
        $datei = \PraxisherzSignatur\Bausteine::bildPfad($m[1]);
        if ($datei === null) { http_response_code(404); exit; }
        header('Content-Type: ' . ($m[2] === 'png' ? 'image/png' : 'image/jpeg'));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($datei);
        exit;
    }
    if ($rel === '/pad-hochladen') {
        // Roher Upload (nicht multipart): Für die PHP-Instanz der Module ist file_uploads aus.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'Nur POST.'], 405);
        if (!$k->istAdmin()) $antwort(['error' => 'Nur Admins dürfen die Pad-Software hochladen.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $antwort(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $bytes = (string)file_get_contents('php://input', false, null, 0, Pad::MAX_ZIP + 1);
            $stand = Pad::installieren($bytes, $k->benutzer(), ($_SERVER['HTTP_X_LIZENZ'] ?? '') === '1');
            $antwort(['ok' => true, 'version' => $stand['version']]);
        } catch (InvalidArgumentException $e) {
            $antwort(['error' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $antwort(['error' => $e->getMessage()], 500);
        } catch (Throwable $e) {
            error_log('signatur pad-hochladen: ' . get_class($e) . ': ' . $e->getMessage());
            $antwort(['error' => 'Interner Fehler (' . get_class($e) . '): ' . $e->getMessage()], 500);
        }
    }
    if (preg_match('#^/pad-vorschau/([1-9][0-9]{0,9})\.(png|json)$#D', $rel, $m)) {
        // Live-Vorschau: was der Patient gerade am Pad sieht (vom Pad-Dienst geschrieben, nur während der Vorgang am Pad liegt).
        if (!$darfVorgang) $k->verweigern();
        // Im Arbeitsspeicher, nur wenn das nicht ging, im Datenordner (lib/padauftrag.py, Vorschau)
        $name = '/vorschau/' . $m[1] . '.' . $m[2];
        $datei = \PraxisherzModul::fluechtig(Speicher::$data) . $name;
        if (!is_file($datei)) $datei = Speicher::$data . $name;
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if (!is_file($datei) || is_link($datei)) { http_response_code(404); exit; }
        header('Content-Type: ' . ($m[2] === 'png' ? 'image/png' : 'application/json'));
        readfile($datei);
        exit;
    }
    if (preg_match('#^/ansehen/([1-9][0-9]{0,9})$#D', $rel, $m)) {
        // Dokument ansehen: unterschrieben = das PDF (im Browser), sonst der eingesetzte Text des Vorgangs.
        if (!$darfVorgang) $k->verweigern();
        $v = Seite::vorgang((int)$m[1]);
        if (!$v) { http_response_code(404); echo 'Vorgang nicht gefunden.'; exit; }
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        $pdf = Seite::pdfPfad((int)$v['id']);
        if ($pdf !== null) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_-]+/', '-', 'vorgang-' . $v['id'] . '-' . $v['titel']) . '.pdf"');
            header('Content-Length: ' . filesize($pdf));
            readfile($pdf);
            exit;
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        echo $k->rahmen('Signatur', Ansicht::dokument($v, $darfVorlage, $k->istAdmin()), ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
        exit;
    }
    if ($rel === '') $rel = '/';
    if (!in_array($rel, ['/', '/vorgaenge', '/editor', '/einstellungen'], true)) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if ($rel === '/einstellungen' && !$darfVorlage && !$k->istAdmin()) $k->verweigern();
    if ($rel === '/editor' && !$darfVorlage) $k->verweigern();
    if (!in_array($rel, ['/einstellungen', '/editor'], true) && !$darfVorgang) $k->verweigern();
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    $meldung = $fehler = null;
    $bearbeite = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        try {
            $aktion = (string)($_POST['aktion'] ?? '');
            if ($aktion === 'neu' && $darfVorgang) {
                $neu = Seite::vorgangAnlegen($_POST, $k->benutzer(), $k->praxis(), (string)($_POST['kontext'] ?? ''));
                $meldung = Seite::gleichAnsPad($neu);
            } elseif ($aktion === 'am-pad' && $darfVorgang) {
                Seite::amPadZeigen((int)($_POST['id'] ?? 0), (int)($_POST['pad_id'] ?? 0), (string)($k->arbeitsplatz()['name'] ?? ''));
                $meldung = 'Der Vorgang erscheint jetzt am Pad.';
            } elseif ($aktion === 'vom-pad' && $darfVorgang) {
                Seite::vomPadNehmen((int)($_POST['id'] ?? 0));
                $meldung = 'Vorgang vom Pad genommen.';
            } elseif ($aktion === 'vorgang-loeschen' && $darfVorgang) {
                Seite::vorgangLoeschen((int)($_POST['id'] ?? 0));
                $meldung = 'Vorgang gelöscht.';
            } elseif ($aktion === 'archivieren' && $darfVorgang) {
                Seite::archivieren((int)($_POST['id'] ?? 0));
                $meldung = 'Vorgang archiviert. Er steht weiter unter „Vorgänge“ (Filter „Archiv“).';
            } elseif ($aktion === 'zurueckholen' && $darfVorgang) {
                Seite::archivieren((int)($_POST['id'] ?? 0), false);
                $meldung = 'Vorgang zurückgeholt.';
            } elseif ($aktion === 'wiederaufnehmen' && $darfVorgang) {
                Seite::wiederaufnehmen((int)($_POST['id'] ?? 0));
                $meldung = 'Vorgang wieder aufgenommen.';
            } elseif ($aktion === 'ablage-erneut' && $darfVorgang) {
                Ablage::erneut((int)($_POST['id'] ?? 0), (string)($k->arbeitsplatz()['id'] ?? ''));
                $meldung = 'Das PDF wird in wenigen Sekunden in T2med abgelegt.';
            } elseif ($aktion === 'ablage-hand' && $darfVorgang) {
                Ablage::vonHand((int)($_POST['id'] ?? 0));
                $meldung = 'Als von Hand in T2med abgelegt vermerkt.';
            } elseif ($aktion === 'kontakt-uebernehmen' && $darfVorgang) {
                $wahl = (string)($_POST['wahl'] ?? '');
                if ($wahl !== '' && !hash_equals(substr(hash('sha256', (string)(Seite::vorgang((int)($_POST['id'] ?? 0))['kontakt_frage'] ?? '')), 0, 16), (string)($_POST['stand'] ?? ''))) throw new InvalidArgumentException(PraxisherzKontaktFrage::GEAENDERT);
                $meldung = Seite::kontaktUebernehmen((int)($_POST['id'] ?? 0), sg_fhir(), wahl: $wahl);
            } elseif ($aktion === 'ablage-nachgesehen' && $darfVorgang) {
                $ja = match ($_POST['wahl'] ?? '') { 'ja' => true, 'nein' => false, default => throw new InvalidArgumentException('Bitte „Ja“ oder „Nein“ wählen.') };
                Ablage::nachgesehen((int)($_POST['id'] ?? 0), $ja, (string)($_POST['stand'] ?? ''), (string)($k->arbeitsplatz()['id'] ?? ''));
                $meldung = $ja ? 'Vermerkt. Fehlt noch etwas, folgt es in wenigen Sekunden.' : 'Es wird in wenigen Sekunden noch einmal in T2med abgelegt.';
            } elseif ($aktion === 'abbrechen' && $darfVorgang) {
                Seite::abbrechen((int)($_POST['id'] ?? 0));
                $meldung = 'Vorgang abgebrochen.';
            } elseif ($aktion === 'vorlage-speichern' && $darfVorlage) {
                try {
                    Seite::vorlageSpeichern($_POST);
                    $meldung = 'Vorlage gespeichert.';
                } catch (InvalidArgumentException $e) {
                    $bearbeite = ['id' => (int)($_POST['id'] ?? 0), 'art' => (string)($_POST['art'] ?? 'sonstige'), 'titel' => (string)($_POST['titel'] ?? ''), 'text' => (string)($_POST['text'] ?? ''), 'aktiv' => !empty($_POST['aktiv']) ? 1 : 0, 'muster' => 0];
                    throw $e;
                }
            } elseif ($aktion === 'druck-vorwahl' && ($darfVorlage || $k->istAdmin())) {
                Seite::einstellungSetzen('druck_nachher', ($_POST['druck_nachher'] ?? '') === '1' ? '1' : '');
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'stift-im-pdf' && $k->istAdmin()) {
                $an = ($_POST['stift_im_pdf'] ?? '') === '1';
                Seite::einstellungSetzen('stift_im_pdf', $an ? '1' : '0');
                $meldung = $an ? 'Stiftdaten kommen verschlüsselt ins PDF.' : 'Stiftdaten bleiben ab jetzt beim Vorgang und werden mit ihm gelöscht.';
            } elseif ($aktion === 'einwilligung-zeit' && ($darfVorlage || $k->istAdmin())) {
                Seite::einwilligungMonateSetzen($_POST['monate'] ?? '');
                $meldung = 'Gültigkeit von Einwilligungen gespeichert.';
            } elseif ($aktion === 'vorlage-loeschen' && $darfVorlage) {
                Seite::vorlageLoeschen((int)($_POST['id'] ?? 0));
                $meldung = 'Vorlage gelöscht.';
            } elseif ($aktion === 'pad-suchen' && $k->istAdmin()) {
                $netz = trim((string)($_POST['netz'] ?? ''));
                Ansicht::$padSuche = ['netz' => $netz, 'netze' => [$netz], 'treffer' => Pad::suchen($netz)];
            } elseif ($aktion === 'pad-speichern' && $k->istAdmin()) {
                Ansicht::$padBearbeiten = (int)($_POST['id'] ?? 0);          // bei einem Fehler bleibt das Formular offen
                Seite::padSpeichern($_POST);
                Ansicht::$padBearbeiten = 0;
                $meldung = 'Pad gespeichert.';
            } elseif ($aktion === 'pad-loeschen' && $k->istAdmin()) {
                Seite::padLoeschen((int)($_POST['id'] ?? 0));
                $meldung = 'Pad gelöscht. Wartende Vorgänge lassen sich in der Liste an ein anderes Pad schicken.';
            } elseif ($aktion === 'pad-entfernen' && $k->istAdmin()) {
                Pad::entfernen();
                $meldung = 'Pad-Software entfernt.';
            } else {
                throw new InvalidArgumentException('Unbekannte Aktion oder fehlendes Recht.');
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    }
    // Erklärung aus dem Modul Personal (Datenschutz, Schweigepflicht): Auftrag einlösen und gleich ans Pad des Arbeitsplatzes.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && is_string($_GET['personal'] ?? null) && $rel === '/') {
        if (!$darfVorgang) $fehler = 'Für Unterschriften am Pad fehlt Ihnen das Recht „Vorgänge anlegen“. Bitte den Admin fragen.';
        else try {
            $platz = (string)($k->arbeitsplatz()['name'] ?? '');
            $pad = 0;
            foreach (Seite::pads(true) as $p) if ($platz !== '' && (string)$p['arbeitsplatz'] === $platz) { $pad = (int)$p['id']; break; }
            [, $meldung] = \PraxisherzSignatur\Personalauftrag::einloesen((string)$_GET['personal'], $k->benutzer(), $k->praxis(), null, $pad);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fehler = $e->getMessage();
            if (\PraxisherzSignatur\Personalauftrag::vorlage() === 0) Ansicht::$fehlerZusatz = $darfVorlage ? '<a href="' . sg_h($base) . '/editor">Zum Editor</a>' : 'Bitte den Admin fragen.';
        }
    }
    // Auskunft an Angehörige aus dem Verzeichnis der Basis: genauso, das PDF geht danach dorthin zurück und in die Akte.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && is_string($_GET['auskunft'] ?? null) && $rel === '/') {
        if (!$darfVorgang) $fehler = 'Für Unterschriften am Pad fehlt Ihnen das Recht „Vorgänge anlegen“. Bitte den Admin fragen.';
        else try {
            [, $text] = \PraxisherzSignatur\Auskunftsauftrag::einloesen($k, (string)$_GET['auskunft']);
            if ($text !== '') $meldung = $text;
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fehler = $e->getMessage();
            if (\PraxisherzSignatur\Auskunftsauftrag::vorlage() === 0) Ansicht::$fehlerZusatz = $darfVorlage ? '<a href="' . sg_h($base) . '/editor">Zum Editor</a>' : 'Bitte den Admin fragen.';
        }
    }
    \PraxisherzSignatur\Personalauftrag::aufraeumen();
    \PraxisherzSignatur\Auskunftsauftrag::aufraeumen($k);
    if ($k->istAdmin() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') Ansicht::$padBearbeiten = (int)($_GET['pad'] ?? 0);
    Ansicht::$editorVorlage = (string)($_GET['vorlage'] ?? '');
    Seite::aufraeumen();
    try { Daten::einsammeln($k); Daten::melden($k); } catch (Throwable $e) { error_log('signatur daten: ' . get_class($e)); }   // Antworten vom Pad, Geräteliste für die Basis
    \PraxisherzSignatur\Uebergabe::aufraeumen();   // nicht eingelöste Übergaben an die Kasse (mit T2med-Zugang) nach kurzer Frist entfernen
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $k->rahmen('Signatur', Ansicht::seite($rel, $k->csrf(), $rel === '/vorgaenge' ? Seite::vorgaengeListe(Ansicht::$filter = Seite::listenFilter($_GET)) : Seite::vorgaenge(), Seite::vorlagen(), $darfVorgang, $darfVorlage, $meldung, $fehler, $bearbeite, $k->istAdmin() ? Pad::status() : null, Seite::pads(), Seite::aktuellerVorgang(), (string)($k->arbeitsplatz()['name'] ?? '')), ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf(), $rel)]);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Die Signatur-Seite ist gerade nicht erreichbar.';
}
