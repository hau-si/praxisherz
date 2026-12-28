<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Sono“ (nginx → php-fpm als ph-sono). Die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer,
 * Rolle und Rechte als PRAXISHERZ_* übergeben. Ausnahme: POST /starter/sono (Arbeitsplatz-Starter, von der Basis geprüft).
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSono\{Ansicht, Bausteine, EinstAnsicht, Geraete, Import, Messwerte, Pdf, Recall, Speicher, Start, Studien, Tirads, Uebertragung, Weiter};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = sono_basis();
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
/** Roher Körper (in Tests auf der Kommandozeile über $GLOBALS['sono_eingabe']). */
$roh = static fn(int $max): string => isset($GLOBALS['sono_eingabe']) ? substr((string)$GLOBALS['sono_eingabe'], 0, $max + 1) : (string)file_get_contents('php://input', false, null, 0, $max + 1);

if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'starter') {
    // POST /starter/sono: nur mit der Prüfung der Basis (auth_request), nie direkt aus dem Browser.
    header('Referrer-Policy: no-referrer');
    try {
        if (($_SERVER['PRAXISHERZ_STARTER_GEPRUEFT'] ?? '') !== '1') $json(['error' => 'Starter nicht autorisiert.'], 401);
        if ($methode !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '') $json(['error' => 'Nur für den Arbeitsplatz-Starter.'], 403);
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) $json(['error' => 'JSON erforderlich.'], 415);
        $koerper = $roh(32768);
        $eingabe = strlen($koerper) <= 32768 ? json_decode($koerper, true) : null;
        if (!is_array($eingabe)) $json(['error' => 'Ungültige Anfrage.'], 400);
        // Auftrag als GDT-Datei oder Aufruf mit FHIR-Kontext: beide gehen nebeneinander (Einrichtung → T2med → Zugang je Modul).
        if (PraxisherzGdt::istAufruf(sono_modul(), $eingabe)) $json(Start::ausGdt(sono_modul(), $eingabe, (string)($_SERVER['HTTP_HOST'] ?? '')));
        $json(Start::anlegen(sono_modul(), $eingabe, sono_fhir(), (string)($_SERVER['HTTP_HOST'] ?? '')));
    } catch (InvalidArgumentException | RuntimeException $e) {
        $json(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('sono starter: ' . get_class($e));
        $json(['error' => 'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.'], 500);
    }
}

function sono_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, sono_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Texte nur mit Unterschrift der Sitzung. */
function sono_weiter(string $ziel, string $ok = '', string $fehler = '', bool $oben = false): never {
    $text = mb_substr($fehler !== '' ? $fehler : $ok, 0, 300);
    [$ort, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    $q = $text !== '' ? [($fehler !== '' ? 'fehler' : 'ok') => $text, 's' => sono_zeichen($text)] + ($oben ? ['o' => 1] : []) : [];
    $ort .= ($q ? (str_contains($ort, '?') ? '&' : '?') . http_build_query($q) : '') . ($anker !== '' ? '#' . $anker : '');
    $GLOBALS['sono_ort'] = $ort;   // für die Seitentests
    header('Location: ' . $ort, true, 303);
    exit;
}

/** Ein Klick im Befund-Formular (Name des Knopfs → Auftrag für Studien::befundSpeichern). */
function sono_tun(array $f): array {
    $t = [];
    foreach (['neu', 'weg', 'best', 'tirads', 'abstand'] as $n) if (is_string($f[$n] ?? null) && preg_match('/^[a-z0-9:]{1,60}$/D', $f[$n])) $t[$n] = $f[$n];
    foreach (['normal', 'vor_beu', 'vor_proc'] as $n) if (isset($f[$n])) $t[$n] = true;
    return $t;
}

/** Auswahl der Seite „Vorgänge“, geprüft. */
function sono_vg_wahl(array $e): array {
    $text = static fn(string $n, int $max): string => mb_substr(trim(is_string($e[$n] ?? null) ? $e[$n] : ''), 0, $max);
    return ['zeit' => isset(Studien::ZEITEN[$text('zeit', 10)]) ? $text('zeit', 10) : 'alle', 'tag' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $text('tag', 10), $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $m[0] : date('Y-m-d'),
        'stand' => isset(Studien::STAENDE[$text('stand', 10)]) ? $text('stand', 10) : 'alle', 'art' => isset(Bausteine::ARTEN[$text('art', 20)]) ? $text('art', 20) : '',
        'q' => $text('q', 60), 'seite' => max(1, min(100000, (int)(is_scalar($e['seite'] ?? 1) ? ($e['seite'] ?? 1) : 1)))];
}

/** Letzte bekannte Werte je Messgröße aus den Voruntersuchungen („146 mm (07/2026)“). */
function sono_vorwerte(PraxisherzModul $k, array $vorher): array {
    $aus = [];
    foreach ($vorher as $v) {
        if ($v['quelle'] === 'import') continue;
        foreach (Studien::befund($k, $v)['werte'] as $key => $w) $aus[$key] ??= $w['w'] . ' (' . date('m/Y', (int)($v['bilder_zeit'] ?: $v['erstellt'])) . ')';
    }
    return $aus;
}

/** Datei ausliefern, mit Teilabruf (Range) für Filme. */
function sono_datei(string $pfad, string $typ): never {
    $groesse = (int)filesize($pfad);
    header('Content-Type: ' . $typ);
    // Der Browser fragt jedes Mal nach (Anmeldung und Recht werden dabei geprüft), lädt Unverändertes aber nicht neu
    $marke = '"' . dechex((int)filemtime($pfad)) . '-' . dechex($groesse) . '"';
    header('Cache-Control: private, no-cache');
    header('ETag: ' . $marke);
    header('Accept-Ranges: bytes');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $marke) { http_response_code(304); exit; }
    $von = 0;
    $bis = $groesse - 1;
    $teil = in_array(trim((string)($_SERVER['HTTP_IF_RANGE'] ?? '')), ['', $marke], true) ? (string)($_SERVER['HTTP_RANGE'] ?? '') : '';
    if (preg_match('/^bytes=(\d*)-(\d*)$/D', $teil, $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') { $von = max(0, $groesse - (int)$m[2]); } else { $von = (int)$m[1]; if ($m[2] !== '') $bis = min($bis, (int)$m[2]); }
        if ($von > $bis) { http_response_code(416); header('Content-Range: bytes */' . $groesse); exit; }
        http_response_code(206);
        header('Content-Range: bytes ' . $von . '-' . $bis . '/' . $groesse);
    }
    header('Content-Length: ' . ($bis - $von + 1));
    $f = fopen($pfad, 'rb');
    if ($f === false) { http_response_code(404); exit; }
    fseek($f, $von);
    $rest = $bis - $von + 1;
    while ($rest > 0 && !feof($f)) { $teil = (string)fread($f, min(262144, $rest)); echo $teil; $rest -= strlen($teil); }
    exit;
}

try {
    $k = sono_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['auftrag' => $k->recht('auftrag'), 'befund' => $k->recht('befund'), 'bausteine' => $k->recht('bausteine'), 'admin' => $k->istAdmin()];
    $r['start'] = $r['auftrag'] || $r['befund'];
    if (!$r['start'] && !$r['bausteine']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);
    $csrfKopf = static fn(): bool => !$fremd && $k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null);

    if ($rel === '/hinweise') {
        // Für Seitenleiste und Morgenübersicht der Basis: nur Zahlen, keine Patientennamen.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        Recall::nachholen($k);
        $json(['hinweise' => Studien::hinweise($k)]);
    }
    if ($rel === '/patient-uebergabe' || $rel === '/uebergabe-einloesen') {
        // Patient im selben Tab an ein anderes Modul geben bzw. von dort übernehmen (PraxisherzUebergabe der Basis, mit T2med-Zugang).
        if ($methode !== 'POST' || !$r['start'] || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        try {
            if ($rel === '/patient-uebergabe') $json(['code' => Start::uebergeben($k, (string)($_POST['ziel'] ?? ''), (string)($_POST['kontext'] ?? ''))]);
            $_POST['code'] = Start::ausUebergabe($k, (string)($_POST['von'] ?? ''), (string)($_POST['code'] ?? ''), sono_fhir(), (string)($_SERVER['HTTP_HOST'] ?? ''));
            $rel = '/start-einloesen';
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['error' => $e->getMessage()], 409);
        }
    }
    if ($rel === '/start-einloesen') {
        if ($methode !== 'POST' || !$r['start'] || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        $p = Start::einloesen((string)($_POST['code'] ?? ''));
        if (!$p) $json(['error' => 'Startlink abgelaufen oder schon verwendet. Bitte erneut aus T2med öffnen.'], 410);
        if (isset($p['fehler'])) $json(['error' => $p['fehler']], 502);
        Import::ausT2med($p);
        // Für den Browser: Patient dieses Tabs merken (andere Module übernehmen ihn mit diesem Kontext).
        $pat = ['kontext' => (string)$p['kontext'], 'name' => (string)($p['name'] ?? ''), 'geburtsdatum' => (string)($p['geburtsdatum'] ?? ''), 'nummer' => (string)($p['nummer'] ?? ''), 'geschlecht' => (string)($p['geschlecht'] ?? '')];                                   // übernommene Bilder dieser Patientennummer bekommen Name und Geburtsdatum
        // Gibt es für diesen Patienten schon eine offene Untersuchung, geht es dorthin (z. B. zum Übertragen); sonst zu „Neue Untersuchung“.
        $s = Speicher::pdo()->prepare("SELECT id FROM studien WHERE kontext = ? AND status IN ('warteliste', 'bilder', 'befund') ORDER BY CASE status WHEN 'warteliste' THEN 1 ELSE 0 END, erstellt DESC LIMIT 1");
        $s->execute([$p['kontext']]);
        $id = (int)$s->fetchColumn();
        if ($p['ziel'] === 'archiv') {
            // Aufruf „Archiv“: die neueste Untersuchung dieses Patienten, links alle seine Untersuchungen
            $json(['patient' => $pat, 'ziel' => Ansicht::archivZiel($p)]);
        }
        if (str_starts_with($p['ziel'], 'neu:') && $r['auftrag']) {
            // Schnellstart: sofort auf die Warteliste des Geräts an diesem Arbeitsplatz; muss das Gerät gewählt werden, ist nur die Untersuchung vorgewählt
            $art = substr($p['ziel'], 4);
            $s = Speicher::pdo()->prepare("SELECT id FROM studien WHERE kontext = ? AND art = ? AND status = 'warteliste' ORDER BY erstellt DESC LIMIT 1");
            $s->execute([$p['kontext'], $art]);
            $da = (int)$s->fetchColumn();
            $geraet = Geraete::fuerPlatz($k->arbeitsplatz());
            if (!$da && $geraet === -1) $json(['patient' => $pat, 'ziel' => Ansicht::u('/', ['neu' => 1, 'kontext' => $p['kontext'], 'art' => $art])]);
            if (!$da) $da = Studien::anlegen($p, $art, $geraet, 't2med', $k->name() !== '' ? $k->name() : $k->benutzer(), $p['kontext']);
            $json(['patient' => $pat, 'ziel' => Ansicht::u('/', ['id' => $da])]);
        }
        $json(['patient' => $pat, 'ziel' => $id ? Ansicht::u('/', ['id' => $id]) : Ansicht::u('/', ['neu' => 1, 'kontext' => $p['kontext']])]);
    }
    if (preg_match('#^/bild/(\d{1,9})$#D', $rel, $m) || preg_match('#^/clip/(\d{1,9})\.mp4$#D', $rel, $m)) {
        if (!$r['start']) $k->verweigern();
        $b = Studien::bild((int)$m[1]);
        $film = str_starts_with($rel, '/clip/');
        $p = $b ? Studien::datei($b, $film ? 'film' : (($_GET['g'] ?? '') === 'k' ? 'klein' : 'voll')) : null;
        if ($p === null && $b && !$film && (int)$b['ausgelagert']) $p = Studien::datei($b, 'klein');     // ausgelagert: bis zum Zurückholen nur die Vorschau
        if ($p === null) { http_response_code(404); exit; }
        sono_datei($p, $film ? 'video/mp4' : 'image/jpeg');
    }
    if ($rel === '/patient-karte') PraxisherzKarte::beantworten(...[$k, static fn(array $p, string $vorgang): array => \PraxisherzSono\Karte::zeilen($r, $base, $p, $vorgang), 'mehrzahl' => 'Sono-Untersuchungen']
        + (defined('PraxisherzKarte::MAX_VERLAUF') ? ['uebersicht' => static fn(array $p): array => \PraxisherzSono\Uebersicht::daten($r, $base, $p)] : []));      // Übersicht des Patienten: kennt erst die neuere Basis
    if ($rel === '/bilder-zahl' && $methode === 'GET') {
        // Warten auf Bilder (sono.js, alle 8 s): nur die Zahl – früher holte die Seite sich dafür selbst ganz neu (mit Befund und Vorschau)
        if (!$r['start']) $k->verweigern();
        $s = Studien::eins((int)($_GET['id'] ?? 0));
        if (!$s) $json(['error' => 'Nicht gefunden.'], 404);
        $json(['zahl' => Studien::bilderZahl((int)$s['id'])]);
    }
    if ($rel === '/bilder-stand' && $methode === 'GET') {
        // Neue Bilder am offenen Befund: nur der Bilderteil und die Messwerte des Geräts; das Formular im Browser bleibt, wie es ist
        if (!$r['befund']) $k->verweigern();
        $s = Studien::eins((int)($_GET['id'] ?? 0));
        if (!$s || !in_array($s['status'], Studien::OFFEN, true)) $json(['error' => 'Nicht gefunden.'], 404);
        $bilder = Studien::bilder((int)$s['id']);
        $befund = Studien::befund($k, $s);
        $json(['zahl' => count($bilder), 'bilder' => Ansicht::bilderStreifen($s, $bilder, true), 'werte' => array_map(static fn($w) => $w['w'], array_filter($befund['werte'], static fn($w) => $w['g'])), 'einheiten' => Ansicht::einheitenFrage($befund, (int)$s['geraet']), 'offen' => array_keys($befund['werte_offen'] ?? []), 'vorschau' => Ansicht::vorschau($k, $s, $befund, $bilder)]);
    }
    if ($rel === '/holen-stand') {
        // Abfrage der Seite, solange Bilder aus dem Netzwerkordner geholt werden (nur Zahlen). Sammelt das Geholte ein, schreibt also: nur POST mit Marke.
        if (!$r['start']) $k->verweigern();
        if ($methode !== 'POST' || !$csrfKopf()) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $s = Studien::eins((int)($_GET['id'] ?? 0));
        if (!$s) $json(['error' => 'Nicht gefunden.'], 404);
        $json(Uebertragung::holenEinsammeln($k, (int)$s['id']));
    }
    if (preg_match('#^/beispiel/([abc])\.pdf$#D', $rel, $m)) {
        // Beispiel-Befund für die Einstellungen (erfundene Daten); wird dort in der Seite angezeigt, deshalb aus dem eigenen Ursprung einbettbar.
        if (!$r['admin']) $k->verweigern();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Sonographie-Beispiel-' . $m[1] . '.pdf"');
        header('Cache-Control: no-store');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");
        echo Uebertragung::beispielPdf($k, $m[1]);
        exit;
    }
    if (preg_match('#^/pdf/(\d{1,9})$#D', $rel, $m)) {
        if (!$r['start']) $k->verweigern();
        $s = Studien::eins((int)$m[1]);
        if (!$s || $s['quelle'] === 'import') { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        $fertig = $s['status'] === 'uebertragen' ? Uebertragung::pdfDatei((int)$s['id']) : null;
        $pdf = $fertig !== null ? (string)file_get_contents($fertig) : Uebertragung::pdf($k, $s);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Sonographie-' . preg_replace('/[^A-Za-z0-9]/', '', $s['nr']) . '.pdf"');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        echo $pdf;
        exit;
    }
    if ($rel === '/befund' || $rel === '/bild-wahl') {
        if ($methode !== 'POST' || !$r['befund']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if (!$csrfKopf()) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $koerper = $roh(262144);
        $e = strlen($koerper) <= 262144 ? json_decode($koerper, true) : null;
        if (!is_array($e)) $json(['error' => 'Ungültige Anfrage.'], 400);
        try {
            if ($rel === '/bild-wahl') {
                $s = Studien::bildWahl((int)($e['bild'] ?? 0), !empty($e['an']));
                $befund = Studien::befund($k, $s);
            } else {
                $id = (int)($e['id'] ?? 0);
                $s = Studien::eins($id);
                if (!$s) $json(['error' => 'Untersuchung nicht gefunden.'], 404);
                $vorlage = Bausteine::vorlage($s['art'], (string)$s['geschlecht']);
                $f = [];
                if (is_string($e['form'] ?? null)) parse_str($e['form'], $f);   // Felder des Formulars, wie es auch ohne Skript abgeschickt würde
                // Seite einer anderen Untersuchungsart (in einem zweiten Fenster gewechselt): nicht in den falschen Befund schreiben
                if (isset($f['fuer_art']) && $f['fuer_art'] !== $s['art']) $json(['error' => 'Die Untersuchungsart wurde inzwischen geändert. Bitte die Seite neu laden.'], 409);
                if (!Studien::standPasst($k, $s, $f)) $json(['error' => Studien::ANDERES_FENSTER], 409);
                Ansicht::$fenster = is_string($f['fenster'] ?? null) && preg_match('/^[0-9a-f]{12}$/D', $f['fenster']) ? $f['fenster'] : '';
                $eingabe = $f ? Bausteine::ausFormular($f, $vorlage) : (is_array($e['befund'] ?? null) ? $e['befund'] : (!empty($e['normal']) ? Studien::befund($k, $s) : []));
                $tun = sono_tun($f) + (!empty($e['normal']) ? ['normal' => true] : []);
                Studien::befundSpeichern($k, $id, $eingabe, $wer, null, $tun + ['fenster' => Ansicht::$fenster]);
                $s = Studien::eins($id);
                $befund = Studien::befund($k, $s);
                if ($f) {
                    $frage = Studien::frage($s, $befund);
                    $einst = Tirads::einstellung();
                    $aus = ['kurz' => [], 'herde' => [], 'felder' => [], 'procedere' => $befund['procedere'], 'vorschlag' => Bausteine::beurteilung($vorlage, $befund), 'frage' => $frage, 'gesehen' => Studien::frageKennung($frage), 'hinweis' => Studien::$hinweis, 'info' => Studien::$info,
                        'stand' => Studien::standKennung($s), 'beuhinweis' => Ansicht::beurteilungHinweis($befund), 'masse' => []];
                    $zuletzt = array_intersect_key($tun, ['neu' => 1, 'weg' => 1]) || !empty($e['ganz']) ? Studien::vorbefund($k, $s) : null;
                    foreach ($vorlage['organe'] as $org) {
                        $aus['kurz'][$org['id']] = Ansicht::kurz($s, $org, $befund);
                        $da = is_array($eingabe['organe'][$org['id']]['c'] ?? null) ? $eingabe['organe'][$org['id']]['c'] : [];
                        // Abschnitt neu zeichnen, wenn der Server etwas geändert hat (Herd dazu oder weg, Normalbaustein abgewählt)
                        if (empty($e['ganz']) && (array_diff($da, $befund['organe'][$org['id']]['c']) || array_column(\PraxisherzSono\Herde::amOrgan($befund, $org['id']), 'id') !== array_values(array_column(array_filter($eingabe['herde'], static fn($h) => ($h['organ'] ?? '') === $org['id']), 'id'))))
                            $aus['felder'][$org['id']] = Ansicht::organFeld($s, $vorlage, $org, $befund, $zuletzt ??= Studien::vorbefund($k, $s));
                    }
                    foreach ($befund['herde'] as $h) {
                        $aus['herde'][$h['id']] = Ansicht::herdErgebnis($s, $vorlage, $befund, $h, $einst);
                        foreach (['a', 'b', 'c'] as $m) $aus['masse']['h[' . $h['id'] . '][' . $m . ']'] = \PraxisherzSono\Herde::feld($h, $m);   // „1,8 cm“ steht danach als 18 im Feld
                    }
                    if (!empty($e['ganz'])) $aus += ['inhalt' => Ansicht::befundFelder($s, $vorlage, $befund, sono_vorwerte($k, Studien::vorher($s)), Uebertragung::hindernis($k, $s), $zuletzt, is_string($e['auf'] ?? null) ? $e['auf'] : ''), 'kopf' => Ansicht::kopfFelder($vorlage, $befund)];
                }
            }
            $bilder = Studien::bilder((int)$s['id']);
            $recall = Recall::feld($k, $s, $befund);
            $json(($aus ?? []) + ['ok' => true, 'recall' => $recall, 'recall_stand' => Recall::stand($recall), 'vorschau' => Ansicht::vorschau($k, $s, $befund, $bilder), 'beurteilung' => $befund['beurteilung'], 'hand' => $befund['hand'], 'dx' => Ansicht::diagnosen($s, $befund),
                'zahl' => count(array_filter($bilder, static fn($b) => (int)$b['pdf'] === 1)), 'bilder' => count($bilder)]);
        } catch (InvalidArgumentException $x) {
            $json(['error' => $x->getMessage()], 422);
        }
    }
    if (preg_match('#^/profil/(\d{1,6})(\.json)?$#D', $rel, $m)) {
        if (!$r['admin']) $k->verweigern();
        $g = Geraete::eins((int)$m[1]);
        if (!$g) { http_response_code(404); exit; }
        if (isset($m[2]) && $methode === 'GET') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="sono-profil-' . (preg_replace('/[^A-Za-z0-9_-]+/', '-', $g['profil']['name'] !== '' ? $g['profil']['name'] : $g['ae']) ?: 'geraet') . '.json"');
            header('Cache-Control: no-store');
            echo Messwerte::export($g);
            exit;
        }
        if ($methode !== 'POST' || !$csrfKopf()) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $e = Messwerte::import($g['id'], $roh(512 * 1024));
            $json(['ok' => true, 'meldung' => $e['zeilen'] . ' Zuordnungen eingelesen' . ($e['verworfen'] ? ', ' . $e['verworfen'] . ' nicht lesbar' : '') . '.']);
        } catch (InvalidArgumentException $x) {
            $json(['error' => $x->getMessage()], 422);
        }
    }
    if ($rel === '/import' || $rel === '/import/vorschau') {
        if (!$r['admin']) $json(['error' => 'Nur für Administratoren.'], 403);
        if ($methode !== 'POST' || !$csrfKopf()) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            if ($rel === '/import/vorschau') {
                $e = json_decode($roh(4 * 1024 * 1024), true);
                if (!is_array($e) || !is_array($e['dateien'] ?? null)) $json(['error' => 'Ungültige Anfrage.'], 400);
                $json(['ok' => true] + Import::vorschau(array_slice($e['dateien'], 0, 60000), (int)($e['ebene'] ?? 1)));
            }
            $pfad = rawurldecode((string)($_SERVER['HTTP_X_SONO_PFAD'] ?? ''));
            if ($pfad === '' || strlen($pfad) > 1000) $json(['error' => 'Ungültige Anfrage.'], 400);
            $json(['ok' => true] + Import::teil($pfad, $roh(Import::TEIL + 1024), (int)($_SERVER['HTTP_X_SONO_VON'] ?? 0), (int)($_SERVER['HTTP_X_SONO_GESAMT'] ?? 0), (int)($_SERVER['HTTP_X_SONO_ZEIT'] ?? 0), (int)($_SERVER['HTTP_X_SONO_EBENE'] ?? 1)));
        } catch (InvalidArgumentException $x) {
            $json(['error' => $x->getMessage()], 422);
        }
    }

    if ($rel === '') $rel = '/';
    if ($rel === '/' && !$r['start'] && $methode === 'GET') { header('Location: ' . $base . '/bausteine', true, 303); exit; }
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (!$r[Ansicht::SEITEN[$rel][2]]) $k->verweigern();

    // Vorgänge filtern und suchen: POST, damit kein Name in einer Adresse steht (sono.js bekommt nur die Teile der Seite, ohne Skript kommt die ganze)
    if ($rel === '/vorgaenge' && $methode === 'POST' && $csrfKopf()) {
        $f = sono_vg_wahl(is_array($e = json_decode($roh(4096), true)) ? $e : []);
        $json(['oben' => Ansicht::vorgaengeOben($f), 'liste' => Ansicht::vorgaengeListe($f, Studien::vorgaenge($f, $f['seite'])), 'wahl' => array_diff_key($f, ['q' => 1, 'seite' => 1])]);
    }
    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
    }
    if ($methode === 'POST' && $rel !== '/vorgaenge') {
        $aktion = (string)($_POST['aktion'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht.');
        $hier = Ansicht::u('/', $id ? ['id' => $id] : []);
        $einst = Ansicht::u('/einstellungen');
        try {
            switch ($rel . ' ' . $aktion) {
                case '/ holen':
                    $darf($r['start']);
                    $st = Studien::eins($id) ?? throw new InvalidArgumentException('Untersuchung nicht gefunden.');
                    $n = Uebertragung::holenStarten($k, (int)$st['id']);
                    sono_weiter(is_string($_POST['zurueck'] ?? null) && preg_match('~^' . preg_quote($base, '~') . '/\?[A-Za-z0-9=&%_-]{1,200}$~D', $_POST['zurueck']) ? $_POST['zurueck'] : Ansicht::u('/', ['id' => $id]),
                        $n ? 'Die Bilder werden aus dem Netzwerkordner geholt. Das dauert meist weniger als eine Minute; die Seite lädt dann von selbst neu.' : 'Es gibt nichts zu holen.');
                case '/ anlegen':
                    $darf($r['auftrag']);
                    $kontext = (string)($_POST['kontext'] ?? '');
                    $patient = $kontext !== '' ? Start::patient($kontext) : null;
                    if ($kontext !== '' && !$patient) throw new InvalidArgumentException('Die Verbindung zur Patientenakte ist abgelaufen. Bitte erneut aus T2med öffnen.');
                    $geraet = (int)($_POST['geraet'] ?? 0);
                    if ($geraet <= 0 && Geraete::fuerPlatz($k->arbeitsplatz()) === -1) throw new InvalidArgumentException('Bitte das Gerät wählen, an dem untersucht wird.');
                    $neu = Studien::anlegen($patient ?? ['name' => $_POST['name'] ?? '', 'geburtsdatum' => $_POST['geburtsdatum'] ?? '', 'nummer' => $_POST['nummer'] ?? '',
                        'geschlecht' => Start::geschlecht(is_string($_POST['geschlecht'] ?? null) ? $_POST['geschlecht'] : '')], (string)($_POST['art'] ?? ''), $geraet, $patient ? 't2med' : (($_POST['pquelle'] ?? '') === 'telefonbuch' && trim((string)($_POST['nummer'] ?? '')) !== '' ? 'telefonbuch' : 'hand'), $wer, $patient ? $kontext : '');
                    if (!$patient && ($_POST['pquelle'] ?? '') !== 'telefonbuch') PraxisherzPatienten::neu(Studien::eins($neu) ?? [], $wer, true);      // von Hand mit Patientennummer: gleich ins Verzeichnis
                    if ($patient) Import::ausT2med($patient);           // nur geprüfte Daten aus T2med, nie von Hand eingegebene
                    Geraete::wahlMerken($k->arbeitsplatz(), $geraet);
                    sono_weiter(Ansicht::u('/', ['id' => $neu]), 'Der Patient steht jetzt auf der Warteliste des Geräts.', '', true);
                case '/ befund':
                    // Speichern ohne Skript: gleiche Felder und Knöpfe wie mit Skript
                    $darf($r['befund']);
                    $st = Studien::eins($id) ?? throw new InvalidArgumentException('Untersuchung nicht gefunden.');
                    if (($_POST['fuer_art'] ?? '') !== $st['art']) throw new InvalidArgumentException('Die Untersuchungsart wurde inzwischen geändert. Bitte den Befund noch einmal ansehen.');
                    if (!Studien::standPasst($k, $st, $_POST)) throw new InvalidArgumentException('Nicht gespeichert: Der Befund wurde in einem anderen Fenster geändert. Hier steht der Stand von dort.');
                    $tun = sono_tun($_POST);
                    Studien::befundSpeichern($k, $id, Bausteine::ausFormular($_POST, Bausteine::vorlage($st['art'], (string)$st['geschlecht'])), $wer, null, $tun + ['fenster' => $_POST['fenster'] ?? '']);
                    $auf = isset($tun['neu']) ? explode(':', $tun['neu'])[0] : '';
                    sono_weiter(Ansicht::u('/', array_filter(['id' => $id, 'auf' => $auf])) . ($auf !== '' ? '#organ-' . $auf : ''), Studien::$hinweis === '' ? (Studien::$info ?: 'Befund gespeichert.') : '', Studien::$hinweis);
                case '/ art':
                    $darf($r['befund'] || $r['auftrag']);
                    Studien::artSetzen($id, (string)($_POST['art'] ?? ''));
                    sono_weiter($hier, 'Untersuchungsart geändert. Der bisherige Befund kommt wieder, wenn Sie zurückwechseln.', '', true);
                case '/ abbrechen':
                    $darf($r['auftrag']);
                    Studien::abbrechen($id);
                    sono_weiter(Ansicht::u('/'), 'Von der Warteliste genommen.');
                case '/ loeschen':
                    $darf($r['befund']);
                    sono_weiter(Ansicht::u('/'), rtrim('Untersuchung gelöscht. ' . Recall::loeschen($k, $id)));
                case '/ uebernehmen':
                    $darf($r['befund']);
                    Studien::uebernehmen($k, $id, (int)($_POST['von'] ?? 0), $wer);
                    sono_weiter($hier, 'Befund der Voruntersuchung übernommen. Bitte durchsehen.', Studien::$hinweis);
                case '/ befund-uebernahme':
                    $darf($r['befund']);
                    $v = Studien::eins($id) ?? throw new InvalidArgumentException('Untersuchung nicht gefunden.');
                    $kontext = Start::kontextFuer($v);
                    $neu = Studien::ausUebernahme($id, (string)($_POST['art'] ?? ''), $wer, $kontext);
                    sono_weiter(Ansicht::u('/', ['id' => $neu]), $kontext !== '' || Uebertragung::ohneAkte($k, Studien::eins($neu)) !== null ? 'Neue Untersuchung mit den übernommenen Bildern angelegt. Der Befund lässt sich an T2med übertragen.'
                        : 'Neue Untersuchung mit den übernommenen Bildern angelegt. Zum Übertragen an T2med den Patienten einmal aus T2med in Sono öffnen.');
                case '/ senden':
                case '/ abschliessen':
                case '/ senden-weiter':
                case '/ abschliessen-weiter':
                    $darf($r['befund']);
                    $weiter = str_ends_with($aktion, '-weiter');
                    $aktion = $weiter ? substr($aktion, 0, -7) : $aktion;
                    $st = Studien::eins($id) ?? throw new InvalidArgumentException('Untersuchung nicht gefunden.');
                    // Der Stand der Seite kommt mit: nichts geht verloren, auch wenn das automatische Speichern noch nicht dran war
                    if (isset($_POST['mit_befund'])) {
                        if (($_POST['fuer_art'] ?? '') !== $st['art']) throw new InvalidArgumentException('Die Untersuchungsart wurde inzwischen geändert. Bitte den Befund noch einmal ansehen.');
                        if (!Studien::standPasst($k, $st, $_POST)) throw new InvalidArgumentException('Nicht übertragen: Der Befund wurde in einem anderen Fenster geändert. Hier steht der Stand von dort, bitte ansehen.');
                        Studien::befundSpeichern($k, $id, Bausteine::ausFormular($_POST, Bausteine::vorlage($st['art'], (string)$st['geschlecht'])), $wer, null, ['fenster' => $_POST['fenster'] ?? '']);
                        $st = Studien::eins($id);
                        // Verfallene Übernahme, ungewöhnliche Maße: nur weiter, wenn genau diese Rückfrage auf der Seite stand
                        $frage = Studien::frage($st, Studien::befund($k, $st));
                        if ($frage !== '' && !hash_equals(Studien::frageKennung($frage), (string)(is_string($_POST['gesehen'] ?? null) ? $_POST['gesehen'] : ''))) throw new InvalidArgumentException('Noch nicht übertragen, bitte ansehen: ' . $frage);
                    }
                    $teile = array_values(array_intersect(['pdf', 'eintrag'], is_array($_POST['teile'] ?? null) ? $_POST['teile'] : []));
                    if ($aktion === 'senden' && !$teile && !(int)(Studien::eins($id)['dok_ok'] ?? 0)) throw new InvalidArgumentException('Bitte wählen, was in die Akte soll (PDF, Sono-Eintrag oder beides).');
                    $naechste = $weiter ? Studien::naechste($id) : 0;
                    Uebertragung::abschliessen($k, sono_fhir(), $id, $wer, $aktion === 'senden', $teile);
                    $recall = rtrim(' ' . Recall::melden($k, $id));
                    $getan = $aktion === 'senden' ? 'Untersuchung ' . $st['nr'] . ' ist in der Akte.' : 'Untersuchung ' . $st['nr'] . ' ist abgeschlossen.';
                    if ($aktion === 'senden' && ($weg = trim((string)(Studien::eins($id)['akte_weg'] ?? ''))) !== '') $getan .= ' ' . $weg;
                    $getan .= $recall;
                    if ($weiter && $naechste) sono_weiter(Ansicht::u('/', ['id' => $naechste, 'neu_da' => 1]), $getan . ' Das ist die nächste offene Untersuchung.', '', true);
                    if ($weiter) sono_weiter(Ansicht::u('/', ['liste' => 1]), $getan . ' Es gibt keine weitere offene Untersuchung.', '', true);
                    sono_weiter($hier, ($aktion === 'senden' ? trim('An T2med übertragen. ' . (string)(Studien::eins($id)['akte_weg'] ?? '')) : 'Abgeschlossen.') . $recall);
                case '/ nachgesehen':
                    // „Steht der Eintrag in T2med?“ nach einem Abbruch oder ohne Antwort von T2med
                    $darf($r['befund']);
                    $ja = match ($_POST['wahl'] ?? '') { 'ja' => true, 'nein' => false, default => throw new InvalidArgumentException('Bitte „Ja“ oder „Nein“ wählen.') };
                    try { Uebertragung::nachgesehen($k, sono_fhir(), $id, $wer, $ja, (string)($_POST['stand'] ?? '')); }
                    catch (RuntimeException $x) { throw new InvalidArgumentException('Vermerkt. ' . $x->getMessage()); }
                    sono_weiter($hier, trim('Der Befund steht in der Akte. ' . (string)(Studien::eins($id)['akte_weg'] ?? '')) . rtrim(' ' . Recall::melden($k, $id)));
                case '/ oeffnen':
                    $darf($r['befund']);
                    Uebertragung::oeffnen($id);
                    sono_weiter($hier, 'Wieder geöffnet. Der Befund lässt sich jetzt ändern.');
                case '/bausteine bausteine':
                    Bausteine::speichern((string)($_POST['art'] ?? ''), $_POST, $wer);
                    sono_weiter(Ansicht::u('/bausteine', ['art' => (string)$_POST['art']]), 'Bausteine gespeichert.');
                case '/bausteine bausteine-zurueck':
                    Bausteine::zuruecksetzen((string)($_POST['art'] ?? ''));
                    sono_weiter(Ansicht::u('/bausteine', ['art' => (string)($_POST['art'] ?? 'abdomen')]), 'Mitgelieferte Fassung wiederhergestellt.');
                case '/einstellungen geraet':
                    $g = Geraete::speichern((int)($_POST['g'] ?? 0), $_POST);
                    sono_weiter(Ansicht::u('/einstellungen', ['g' => $g]) . '#geraete', 'Gerät gespeichert. Unten stehen die Werte und die Anleitung für das Gerät.');
                case '/einstellungen geraet-loeschen':
                    Geraete::loeschen((int)($_POST['g'] ?? 0));
                    sono_weiter($einst . '#geraete', 'Gerät entfernt.');
                case '/einstellungen platz':
                    Geraete::platzZuordnen((int)($_POST['g'] ?? 0), $k->arbeitsplatz() ?? []);
                    sono_weiter(Ansicht::u('/einstellungen', ['g' => (int)$_POST['g']]) . '#geraete', 'Arbeitsplatz zugeordnet.');
                case '/einstellungen platz-loesen':
                    Geraete::platzLoesen((string)($k->arbeitsplatz()['id'] ?? ''));
                    sono_weiter(Ansicht::u('/einstellungen', ['g' => (int)($_POST['g'] ?? 0)]) . '#geraete', 'Zuordnung gelöst.');
                case '/einstellungen platz-wahl':
                    Geraete::wahlPlatzSetzen($k->arbeitsplatz() ?? []);
                    sono_weiter($einst . '#geraete', 'An diesem Arbeitsplatz wird das Gerät jetzt bei jeder Untersuchung gewählt.');
                case '/einstellungen platz-wahl-loesen':
                    Geraete::wahlPlatzLoesen((string)($_POST['platz'] ?? ''));
                    sono_weiter($einst . '#geraete', 'Entfernt.');
                case '/einstellungen zuordnung':
                    $g = Geraete::eins((int)($_POST['g'] ?? 0)) ?? throw new InvalidArgumentException('Gerät nicht gefunden.');
                    $profil = $g['profil'];
                    $profil['name'] = mb_substr(trim((string)($_POST['profil_name'] ?? '')), 0, 60);
                    $profil['hersteller'] = mb_substr(trim((string)($_POST['profil_hersteller'] ?? '')), 0, 60);
                    Messwerte::profilSetzen($g['id'], Messwerte::profilPruefen($profil)['profil']);
                    $n = Messwerte::zuordnungSpeichern($g['id'], is_array($_POST['z'] ?? null) ? $_POST['z'] : []);
                    sono_weiter(Ansicht::u('/einstellungen', ['mg' => $g['id']]) . '#messwerte', $n . ' Messwerte zugeordnet.');
                case '/einstellungen bilder':
                    Speicher::setzen('clips', isset(EinstAnsicht::CLIPS[(string)($_POST['clips'] ?? '')]) ? (string)$_POST['clips'] : 'video');
                    $ziele = array_column((array)($k->verbindung('ablage')['ziele'] ?? []), 'id');
                    if (isset($_POST['ablage_ziel'])) Speicher::setzen('ablage_ziel', in_array((string)$_POST['ablage_ziel'], $ziele, true) ? (string)$_POST['ablage_ziel'] : '');
                    if (isset($_POST['ablage_ordner'])) {
                        $o = trim((string)$_POST['ablage_ordner'], "/ \t");
                        if ($o !== '' && (!preg_match('~^[A-Za-z0-9ÄÖÜäöüß _./-]{1,80}$~u', $o) || str_contains($o, '..') || str_contains($o, '//'))) throw new InvalidArgumentException('Unterordner: nur Buchstaben, Ziffern, Leerzeichen, „/“, „_“, „-“ und Punkt.');
                        Speicher::setzen('ablage_ordner', $o);
                    }
                    sono_weiter($einst . '#bilder', 'Gespeichert.');
                case '/einstellungen aufbewahrung':
                    if (isset($_POST['behalten_monate'])) Speicher::setzen('behalten_monate', (string)max(0, min(240, (int)$_POST['behalten_monate'])));
                    if (isset($_POST['warteliste_stunden'])) Speicher::setzen('warteliste_stunden', (string)max(1, min(72, (int)$_POST['warteliste_stunden'])));
                    sono_weiter($einst . '#aufbewahrung', 'Gespeichert.');
                case '/einstellungen pdf':
                    Speicher::setzen('pdf_layout', isset(Pdf::LAYOUTS[(string)($_POST['pdf_layout'] ?? '')]) ? (string)$_POST['pdf_layout'] : 'c');
                    sono_weiter($einst . '#pdf', 'Gespeichert.');
                case '/einstellungen recall':
                    Recall::einstellen(($_POST['recall'] ?? '') === '1');
                    sono_weiter($einst . '#recall', 'Gespeichert.');
                case '/einstellungen tirads':
                    $zurueck = isset($_POST['zuruecksetzen']);
                    $w = [];
                    foreach (Tirads::VORGABE as $n => $v) $w[$n] = $_POST[$n] ?? null;
                    $geprueft = ($_POST['geprueft'] ?? '') === '1';
                    // Zurücksetzen ist auch eine Änderung der Werte: ohne „fachlich geprüft“ bleibt der Rechner danach aus
                    $an = ($_POST['an'] ?? '') === '1' && ($geprueft || !$zurueck);
                    $war = Tirads::an();
                    Tirads::speichern($an, $zurueck ? null : $w, $geprueft, $wer, null, ($_POST['test'] ?? '') === '1');
                    sono_weiter($einst . '#tirads', $zurueck ? 'Größen und Abstände stehen wieder auf der Vorgabe.' . ($war && !$an ? ' Der Rechner ist aus, bis Sie ihn mit „fachlich geprüft“ wieder einschalten.' : '') : 'Gespeichert.');
                case '/einstellungen akte':
                    $kz = trim((string)($_POST['akte_kuerzel'] ?? ''));
                    if (!preg_match('/^[A-Za-z0-9ÄÖÜäöü]{1,12}$/Du', $kz)) throw new InvalidArgumentException('Das Kürzel darf nur Buchstaben und Ziffern enthalten (höchstens 12).');
                    $lk = trim((string)($_POST['leistung_kuerzel'] ?? ''));
                    if (!preg_match('/^[A-Za-z0-9ÄÖÜäöü]{0,12}$/Du', $lk)) throw new InvalidArgumentException('Das Kürzel der Leistung darf nur Buchstaben und Ziffern enthalten (höchstens 12).');
                    Speicher::setzen('akte_kuerzel', $kz);
                    Speicher::setzen('leistung_kuerzel', $lk);
                    Speicher::setzen('akte_umfang', isset(EinstAnsicht::UMFANG[(string)($_POST['akte_umfang'] ?? '')]) ? (string)$_POST['akte_umfang'] : 'voll');
                    $bilderArt = (string)($_POST['akte_bilder'] ?? '');
                    Speicher::setzen('akte_bilder', isset(Uebertragung::BILDER[$bilderArt]) ? $bilderArt : '');
                    foreach ([1, 2, 3] as $n) if (isset(Bausteine::ARTEN[(string)($_POST['schnell_' . $n] ?? '')])) Speicher::setzen('schnell_' . $n, (string)$_POST['schnell_' . $n]);
                    sono_weiter($einst . '#akte', 'Gespeichert.');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $ziel = match (true) {
                $rel === '/bausteine' => Ansicht::u('/bausteine', ['art' => isset(Bausteine::ARTEN[(string)($_POST['art'] ?? '')]) ? (string)$_POST['art'] : 'abdomen']),
                $rel === '/einstellungen' => Ansicht::u('/einstellungen', array_filter(['g' => in_array($aktion, ['geraet', 'platz'], true) ? ((int)($_POST['g'] ?? 0) ?: 'neu') : null])) . '#' . (str_starts_with($aktion, 'geraet') || str_starts_with($aktion, 'platz') ? 'geraete' : ($aktion === 'zuordnung' ? 'messwerte' : $aktion)),
                $aktion === 'anlegen' => Ansicht::u('/', array_filter(['neu' => 1, 'kontext' => (string)($_POST['kontext'] ?? '')])),
                default => $hier,
            };
            sono_weiter($ziel, '', $e->getMessage());
        }
    }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; media-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $text = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : (is_string($_GET['fehler'] ?? null) ? $_GET['fehler'] : '');
    $echt = $text !== '' && is_string($_GET['s'] ?? null) && hash_equals(sono_zeichen($text), $_GET['s']);
    $meldung = $echt ? Ansicht::meldung(isset($_GET['ok']) ? $text : '', isset($_GET['ok']) ? '' : $text, isset($_GET['o'])) : '';
    $zaehler = Studien::zaehler();

    if ($rel === '/vorgaenge') {
        $f = sono_vg_wahl($_POST ?: $_GET);
        $inhalt = Ansicht::kopfzeile($rel, $zaehler['befunden']) . $meldung . Ansicht::vorgaenge($f, Studien::vorgaenge($f, $f['seite']));
    } elseif ($rel === '/bausteine') {
        $art = isset(Bausteine::ARTEN[(string)($_GET['art'] ?? '')]) ? (string)$_GET['art'] : 'abdomen';
        $inhalt = Ansicht::kopfzeile($rel, $zaehler['befunden']) . $meldung . EinstAnsicht::bausteine($art);
    } elseif ($rel === '/einstellungen') {
        $inhalt = Ansicht::kopfzeile($rel, $zaehler['befunden']) . $meldung . EinstAnsicht::einstellungen($k, $_GET, (string)($_SERVER['SERVER_ADDR'] ?? 'Adresse des Praxisherz-Servers'));
    } else {
        Studien::aufraeumen();
        Ansicht::$suche = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 60);
        $bereich = in_array($_GET['bereich'] ?? '', ['offen', 'fertig', 'alle'], true) ? (string)$_GET['bereich'] : (Ansicht::$suche !== '' ? 'alle' : 'offen');
        $geraete = Geraete::liste(true);
        $s = isset($_GET['id']) ? Studien::eins((int)$_GET['id']) : null;
        if ($s && $s['status'] === 'abgebrochen') $s = null;
        if ($s && !in_array($s['status'], Studien::OFFEN, true) && $bereich === 'offen') $bereich = 'alle';
        $liste = Studien::liste($bereich, 200, null, Ansicht::$suche, Studien::LISTE_TAGE);
        $neu = !$s && (isset($_GET['neu']) || (!$liste && $r['auftrag'] && $bereich === 'offen' && !isset($_GET['liste'])));
        $mitte = $oben = '';
        if ($s) {
            $bilder = Studien::bilder((int)$s['id']);
            $g = (int)$s['geraet'] ? Geraete::eins((int)$s['geraet']) : null;
            $zusatz = (Bausteine::ARTEN[$s['art']] ?? 'Sono') . ' · ' . ($s['status'] === 'warteliste' ? 'auf der Warteliste' . ($g ? ' von „' . $g['name'] . '“' : ' aller Geräte') : Ansicht::zeit((int)($s['bilder_zeit'] ?: $s['erstellt']))) . ($s['erstellt_von'] !== '' ? ' · Auftrag von ' . $s['erstellt_von'] : '');
            // Patientenkopf über die ganze Breite (Gestaltungsregel); was zur Untersuchung gehört, steht als Zeile über der Arbeitsfläche
            $oben = Ansicht::patientKarte($s, Ansicht::knoepfe($s, $geraete, $r['befund'], $bereich));
            $mitte = '<p class="so-zurzeile">' . sono_h($zusatz) . '</p>';
            $vorher = Studien::vorher($s);
            $vgl = isset($_GET['vgl']) ? Studien::eins((int)$_GET['vgl']) : null;
            if ($vgl && (!Studien::gleicherPatient($s, $vgl) || (int)$vgl['id'] === (int)$s['id'])) $vgl = null;
            $davor = Ansicht::vorher($s, $vorher, (int)($vgl['id'] ?? 0), $bereich);
            if ($vgl) {
                $davor .= Ansicht::vergleich($s, $vgl, Bausteine::text($vgl['art'], Studien::befund($k, $vgl)), Studien::bilder((int)$vgl['id']), $r['befund'] && in_array($s['status'], Studien::OFFEN, true) && $vgl['art'] === $s['art'] && $vgl['quelle'] !== 'import', $bereich);
            }
            $befund = Studien::befund($k, $s);
            if ($s['status'] === 'uebertragen') {
                $mitte .= '<div class="so-arbeit">' . $davor . Ansicht::bilderStreifen($s, $bilder, false) . Ansicht::fertig($s, Bausteine::text($s['art'], $befund), $r['befund'], Recall::anzeige($k, $s, $befund) . Weiter::knoepfe($k, $s)) . '</div>';
            } elseif ($r['befund']) {
                $mitte .= Ansicht::befundKarte($s, Bausteine::vorlage($s['art'], (string)$s['geschlecht']), $befund, sono_vorwerte($k, $vorher), Uebertragung::hindernis($k, $s),
                    ['zuletzt' => Studien::vorbefund($k, $s), 'mitte' => $davor, 'bilder' => $bilder, 'vorschau' => Ansicht::vorschau($k, $s, $befund, $bilder), 'auf' => is_string($_GET['auf'] ?? null) ? $_GET['auf'] : '']);
            } else {
                $mitte .= '<div class="so-arbeit">' . $davor . Ansicht::bilderStreifen($s, $bilder, false) . '<section class="card"><p class="leerstand">' . ($s['status'] === 'warteliste' ? 'Der Patient steht auf der Warteliste des Geräts.' : 'Die Bilder sind da. Den Befund schreibt die Ärztin oder der Arzt.') . '</p>'
                    . (($k2 = Ansicht::untersuchungKnoepfe($s)) !== '' ? '<div class="so-abschluss">' . $k2 . '</div>' : '') . '</section></div>';
            }
        } elseif ($neu && $r['auftrag']) {
            $patient = is_string($_GET['kontext'] ?? null) ? Start::patient($_GET['kontext']) : null;
            $mitte = Ansicht::neu($patient, $geraete, Geraete::fuerPlatz($k->arbeitsplatz()), isset(Bausteine::ARTEN[(string)($_GET['art'] ?? '')]) ? (string)$_GET['art'] : '');
            $oben = $patient ? Ansicht::neuKarte($patient) : Ansicht::patientWahl(true);
        } else {
            if ($r['auftrag']) $oben = Ansicht::patientWahl(false);
            $mitte = '<section class="card">' . PraxisherzModul::leer('bild', isset($_GET['leer']) ? 'Zu diesem Patienten gibt es in Sono noch keine Untersuchung.' : 'Links eine Untersuchung wählen – oder den Patienten in T2med öffnen und dort „Sono“ anklicken.') . '</section>';
        }
        $zurueck = $s || $neu ? '<p class="so-zurueck"><a class="button secondary mit-icon" href="' . sono_h(Ansicht::u('/', ['bereich' => $bereich, 'liste' => 1])) . '">' . Ansicht::ico('zurueck') . 'Zur Liste</a></p>' : '';
        // Ausdrücklich geöffnete Untersuchung: ihr Patient gilt ab jetzt im Tab (core.js, Praxisherz.patient.oeffnen); Nummern von Hand oder aus Ordnernamen zählen nicht als geprüft.
        $offen = $s && $s['nachname'] !== '' ? ' data-ph-oeffnet="' . sono_h((string)json_encode(['quelle' => in_array($s['quelle'], ['hand', 'geraet', 'import'], true) ? 'hand' : 'telefonbuch', 'vorname' => $s['vorname'], 'nachname' => $s['nachname'],
            'geburtsdatum' => $s['geburtsdatum'], 'nummer' => $s['nummer']], JSON_UNESCAPED_UNICODE)) . '"' : '';
        $inhalt = Ansicht::kopfzeile('/', $zaehler['befunden']) . $meldung . ($oben !== '' ? '<div class="pk-platz">' . $oben . '</div>' : '') . '<div' . $offen . ' class="so-gitter' . ($s || $neu ? ' so-auf' : '') . '">' . Ansicht::spalte($bereich, $liste, (int)($s['id'] ?? 0), $zaehler, Geraete::dienst(), $geraete)
            . '<div class="so-mitte">' . $zurueck . $mitte . '</div></div>' . Ansicht::dialog();
    }
    echo $k->rahmen('Sono', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('sono: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    echo 'Sono ist gerade nicht erreichbar.';
}
