<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Telefon“ (nginx → php-fpm als ph-telefon). Die Basis hat die Anmeldung geprüft
 * (auth_request) und Benutzer, Rolle und Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Besuchsakte, Akut, AkutAnsicht, Kurzbogen, Kalenderlink, Kalendertermin, Ansagenstand, FertigAnsicht, Stoerung, Gerade, Kontaktliste, Sofort, AgentTelefon, Akte, Anlage, Anrufer, Patientenaufruf, Karte, Einfach, FensterAnsicht, PcTelefon, Tischtelefon, Ki, KimAnhang, Live, Stimmprobe, Ansicht, EinstAnsicht, StatistikAnsicht, Antworttexte, Anrufe, Sms, Statistik, T2med, Verzeichnis, Vorgaenge, Wiedervorlage, Rueckfragen, Kurzverlauf, Uebersicht};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Permissions-Policy: microphone=()');     // Mikrofon nur im Telefonfenster (/fenster setzt den Kopf selbst)
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = tf_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';

/** T2med-Zugang aus der Verbindung „t2med“ der Basis (wie Modul Signatur). */
function tf_t2med(PraxisherzModul $k): T2med {
    $v = $k->verbindung('t2med') ?? [];
    $ca = '';
    if (trim((string)($v['ca_pem'] ?? '')) !== '') {
        $ca = Anlage::$data . '/t2med-ca.pem';
        if (!is_file($ca) || file_get_contents($ca) !== trim((string)$v['ca_pem']) . "\n") { file_put_contents($ca, trim((string)$v['ca_pem']) . "\n"); chmod($ca, 0600); }
    }
    return new T2med($v, $ca);
}

/** Anliegen eines Reiters; $nurMeine = nur Rückfragen an diese Person (ohne das Recht „Anliegen“). */
function tf_liste(PraxisherzModul $k, string $bereich, bool $nurMeine): array {
    $liste = Vorgaenge::liste($k, $bereich);
    if ($bereich === 'neu') $liste = Vorgaenge::fehlerZusammenfassen($liste);
    // Ohne den Reiter „Später“ bleiben eigene Rückrufe („In 1 Stunde noch mal“) in der Liste, sonst ließen sie sich nicht mehr öffnen
    if ($nurMeine && $bereich === 'ruecksprache') $liste = [...$liste, ...array_filter(Vorgaenge::selbstListe($k), static fn($v) => Wiedervorlage::spaeter($v['stand']))];
    return $nurMeine ? array_values(array_filter($liste, fn($v) => Rueckfragen::sieht($k->benutzer(), (string)($v['stand']['rs']['an'] ?? '')))) : $liste;
}

/** Namen für die Liste: zugeordnete Patienten, bei „Hat aufgelegt“ auch feste Einträge (Pflegeheim, Klinik). */
function tf_namen(PraxisherzModul $k, array $liste, bool $darfPatienten, bool $darfVorgaenge): array {
    $namen = $darfPatienten || $darfVorgaenge ? Vorgaenge::patientNamen($k, $liste, $darfPatienten, true) : [];
    if ($darfPatienten) foreach ($liste as $v) if (($v['typ'] ?? '') === 'aufgelegt' && ($namen[$v['id']] ?? '') === '') {
        $w = Anrufer::wer((string)($v['daten']['telefon'] ?? ''));
        $namen[$v['id']] = $w['name'] . ($w['name'] !== '' && $w['fuer'] !== '' ? ' ' . $w['fuer'] : '');
    }
    return $namen;
}

/** Prüfwert über alles, was die Liste zeigt (Dateistände, fällige Wiedervorlagen, wer gerade dran ist): gleich = die Liste ist aktuell. */
function tf_marke(PraxisherzModul $k, string $bereich): string {
    return substr(hash('sha256', $bereich . '|' . $k->benutzer() . '|' . Vorgaenge::listenStand() . '|' . json_encode(Gerade::anzeige($k->benutzer()))), 0, 20);
}

/** „Meine Rückrufe“: Anliegen mit „Ich rufe selbst an“ dieser Person. */
function tf_rueckrufe(PraxisherzModul $k): array {
    $o = [];
    try { $v = Vorgaenge::selbstListe($k); } catch (RuntimeException) { return []; }
    $namen = Vorgaenge::patientNamen($k, $v, false);
    foreach ($v as $x) {
        $frage = '';
        foreach ((array)$x['kommentare'] as $y) if (($y['art'] ?? '') === 'frage') $frage = (string)$y['text'];
        $wert = static fn(string $f): string => is_scalar($x['daten'][$f] ?? null) ? (string)$x['daten'][$f] : '';
        $o[] = ['id' => (string)$x['id'], 'name' => Ansicht::anzeigename($x, $namen[$x['id']] ?? ''), 'frage' => $frage, 'nummer' => Anrufe::nummerNormal($wert('telefon')) ?? Anrufe::nummerNormal($wert('id')) ?? '',
            'wann' => Vorgaenge::selbst($x['stand']), 'spaeter' => Wiedervorlage::spaeter($x['stand']) ? Wiedervorlage::wannText($x['stand']['wv']) : '', 'versuch' => (int)($x['stand']['versuch']['n'] ?? 0),
            'ohne_namen' => AkutAnsicht::frage($x)];
    }
    return $o;
}

if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'ws-zu') {
    // Telefonfenster geschlossen (sendBeacon, nginx <pfad>/ws/zu): geht auch nach dem Abmelden; einzig die Zufallskennung des Fensters zählt.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') PcTelefon::geschlossen((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 100));
    http_response_code(204);
    exit;
}
if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'agent') {
    // POST /agent/telefon am Zertifikats-Port: Telefonieren direkt im Agent. Zugang und Zertifikat hat die Basis geprüft, sie nennt auch den Rechner.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['ok' => false, 'text' => 'POST erforderlich.'], 405);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 16385);
        $eingabe = strlen($roh) <= 16384 ? json_decode($roh, true) : null;
        if (!is_array($eingabe)) $antwort(['ok' => false, 'text' => 'Ungültige Anfrage.'], 400);
        $antwort(AgentTelefon::antwort(tf_modul(), $eingabe));
    } catch (InvalidArgumentException | RuntimeException $e) {
        $antwort(['ok' => false, 'text' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('telefon agent: ' . get_class($e));
        $antwort(['ok' => false, 'text' => 'Das hat nicht geklappt. Bitte noch einmal versuchen.'], 500);
    }
}
if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'starter') {
    // POST /starter/telefon: Aufruf „praxisherz://?aktion=telefon…“ aus T2med über den Starter (Schlüssel prüft die Basis).
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    $antwort = static function (array $d, int $code = 200): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    try {
        if (($_SERVER['PRAXISHERZ_STARTER_GEPRUEFT'] ?? '') !== '1') $antwort(['error' => 'Starter nicht autorisiert.'], 401);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $antwort(['error' => 'POST erforderlich.'], 405);
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '') $antwort(['error' => 'Nur für den Arbeitsplatz-Starter.'], 403);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 32769);
        $eingabe = strlen($roh) <= 32768 ? json_decode($roh, true) : null;
        if (!is_array($eingabe)) $antwort(['error' => 'Ungültige Anfrage.'], 400);
        $k = tf_modul();
        // Link tel:… an einem PC (z. B. „Anrufen“ in T2med): Das Telefon des Arbeitsplatzes wählt sofort. Kein Patientenkontext, nichts ins Protokoll.
        // Menü am Symbol des Agenten: Favoriten und die Einstellung zum Tastenkürzel (keine Patientendaten)
        if (($eingabe['action'] ?? '') === 'favoriten') $antwort(Anrufe::pcFavoriten());
        // Alles mit Namen von Patienten oder mit Wirkung auf ein Telefon nur für den Rechner, von dem der Aufruf kommt: Die Basis nennt die Rechner, deren Agent
        // gerade von dieser Adresse aus verbunden ist. Der Schlüssel allein (jeder PC der Praxis hat ihn) genügt nicht.
        if (in_array($eingabe['action'] ?? '', ['suche', 'anrufer', 'telefon', 'schlange', 'akte', 'praxisherz'], true) || (($eingabe['action'] ?? '') === 'waehlen' && ($eingabe['id'] ?? '') !== '')) {
            if (!is_string($eingabe['arbeitsplatz'] ?? null) || $eingabe['arbeitsplatz'] === '' || !in_array($eingabe['arbeitsplatz'], explode(',', (string)($_SERVER['PRAXISHERZ_STARTER_PLAETZE'] ?? '')), true))
                $antwort(['error' => 'Dieser Rechner ist gerade nicht mit Praxisherz verbunden. Bitte in einer Minute noch einmal versuchen.'], 422);
        }
        // Suchfeld am Symbol des Agenten: Namen und Nummern aus dem Patientenverzeichnis (nur PCs mit eigenem Telefon, gebremst)
        if (($eingabe['action'] ?? '') === 'suche') $antwort(Anrufe::pcSuche($eingabe, null, $k));
        // Fenster am Symbol des Agenten: letzte Anrufer (Kennungen statt Patientennummern), Akte und Rückruf zu einem Eintrag
        $pc = is_string($eingabe['arbeitsplatz'] ?? null) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $eingabe['arbeitsplatz']) ? $eingabe['arbeitsplatz'] : '';
        $kennung = is_string($eingabe['id'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $eingabe['id']) ? $eingabe['id'] : '';
        // Dieser Rechner ist das Telefon? Dann öffnet der Agent das Telefonfenster (nur der Pfad, keine Zugangsdaten)
        if (($eingabe['action'] ?? '') === 'fenster') { PcTelefon::abgleichen($k); $antwort(PcTelefon::fuerAgent(Anlage::laden(), $pc)); }
        if (($eingabe['action'] ?? '') === 'anrufer') $antwort(Anrufer::fuerPc($k, Anlage::laden(), $pc));
        $pruef = is_string($eingabe['pruef'] ?? null) ? $eingabe['pruef'] : '';
        // Fenster „Anruf“ des Agenten an einem PC mit Tischtelefon: annehmen, ablehnen, auflegen
        if (($eingabe['action'] ?? '') === 'telefon') { Anrufer::telefonTun($k, Anlage::laden(), $pc, $kennung, is_string($eingabe['was'] ?? null) ? $eingabe['was'] : ''); $antwort(['ok' => true]); }
        // Fenster am Symbol: das Telefon dieses PCs an der Warteschlange an- oder abmelden (schaltet dasselbe wie die Taste am Telefon)
        if (($eingabe['action'] ?? '') === 'schlange') $antwort(Anrufe::schlangeAmPc($pc, $eingabe['an'] ?? null));
        if (($eingabe['action'] ?? '') === 'akte') { Anrufer::akte($k, $pc, $kennung, is_int($eingabe['nr'] ?? null) ? $eingabe['nr'] : 0, $pruef); $antwort(['ok' => true]); }
        // „In Praxisherz öffnen“: der PC bekommt nur einen Link mit Zufallscode, das Ziel bestimmt der Server nach der Anmeldung (/anrufer/oeffnen/<Code>)
        if (($eingabe['action'] ?? '') === 'praxisherz') $antwort(Anrufer::oeffnen($k, $pc, $kennung, is_int($eingabe['nr'] ?? null) ? $eingabe['nr'] : 0, $pruef, (string)($_SERVER['HTTP_HOST'] ?? '')));
        if (($eingabe['action'] ?? '') === 'waehlen' && $kennung !== '') {
            if (Anrufer::pcAus($pc)) $antwort(['error' => 'An diesem PC sind die letzten Anrufer ausgeschaltet.'], 422);
            $eingabe['nummer'] = (string)(Anrufer::eintrag($k, $kennung)['nummer'] ?? '');
        }
        // Wählen lässt nur das eigene Telefon klingeln: Nennt der Aufruf einen anderen Rechner, kommt statt des Anrufs der Link zum Wählfeld.
        if ($pc !== '' && !in_array($pc, explode(',', (string)($_SERVER['PRAXISHERZ_STARTER_PLAETZE'] ?? '')), true)) $eingabe['arbeitsplatz'] = '';
        if (($eingabe['action'] ?? '') === 'waehlen') $antwort(Anrufe::telLink(Anlage::laden(), $eingabe, (string)($_SERVER['HTTP_HOST'] ?? '')));
        // Auftrag aus T2med als GDT-Datei (eigener Haken unter Einrichtung → T2med → Zugang je Modul), sonst Aufruf über praxisherz:// mit FHIR-Kontext.
        if (PraxisherzGdt::istAufruf($k, $eingabe)) $antwort(Akte::ausGdt($eingabe, $k, (string)($_SERVER['HTTP_HOST'] ?? ''), null, Akte::zielZurAktion(is_string($eingabe['aktion'] ?? null) ? $eingabe['aktion'] : '')));
        // Einstiege aus T2med (praxisherz://?aktion=…): „SMS an Patienten“ (telefon-sms), „Patientenübersicht“ (telefon-patient), früher „Akteneintrag aus Telefon“ (telefon).
        if (in_array($eingabe['aktion'] ?? '', [Akte::AKTION, Sms::AKTION, Patientenaufruf::AKTION], true)) $antwort(Akte::starten($eingabe, tf_t2med($k), $k, (string)($_SERVER['HTTP_HOST'] ?? ''), null, Akte::zielZurAktion($eingabe['aktion'])));
        $antwort(['error' => 'Unbekannte Aktion aus T2med.'], 404);
    } catch (InvalidArgumentException | RuntimeException $e) {
        $antwort(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('telefon starter: ' . get_class($e));
        $antwort(['error' => 'Der Aufruf konnte nicht verarbeitet werden. Bitte erneut aus T2med starten.'], 500);
    }
}

// Arbeitsplatz = dieser Browser: der Patient aus T2med („Akteneintrag“, „SMS an Patienten“) gilt nur hier (Akte::$platz).
$tfPlatz = (string)($_COOKIE['tf_platz'] ?? '');
if (!preg_match('/^[0-9a-f]{64}$/D', $tfPlatz)) {
    $tfPlatz = bin2hex(random_bytes(32));
    setcookie('tf_platz', $tfPlatz, ['expires' => time() + 400 * 86400, 'path' => $base . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
}
Akte::$platz = $tfPlatz;

try {
    $k = tf_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    // Rechner als Telefon (Einrichtung → Arbeitsplätze): fehlende Nebenstellen anlegen, überzählige entfernen (tut nur bei einer Änderung etwas).
    PcTelefon::abgleichen($k, $rel === '/fenster');
    // Telefone für Einrichtung → Arbeitsplätze an die Basis melden (schreibt nur bei Änderung).
    Anrufe::telefoneMelden(Anlage::laden());
    Vorgaenge::personenMelden($k->personen());   // wer Anliegen lesen darf, für „Im Telefon beantworten“ in Dokumente
    Rueckfragen::personen($k->personen());       // wer wen vertritt (Einrichtung → Benutzer und Gruppen → Vertretung)
    // Schreibende Anfragen nur von Seiten dieses Servers (wie in den übrigen Modulen; ohne Kopf Sec-Fetch-Site = Programm oder älterer Browser).
    if (!in_array((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD'], true) && !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true)) { http_response_code(403); echo 'Nicht erlaubt.'; exit; }
    $admin = $k->istAdmin();
    $darfStatus = $k->recht('status');
    $darfNebenstellen = $k->recht('nebenstellen');
    $darfSprachmenue = $k->recht('sprachmenue');
    $darfVorgaenge = $k->recht('vorgaenge');
    $darfRufgruppen = $k->recht('rufgruppen');
    $darfAnrufe = $k->recht('anrufe');
    $darfWaehlen = $k->recht('waehlen');
    $darfSchlange = $k->recht('warteschlange');
    // Zustand des eigenen Telefons an der Warteschlange (an|ab; leer = kein Recht, kein Telefon oder nicht in der Warteschlange)
    $schlangeVon = static function (array $stand, string $mein) use ($darfSchlange): string {
        if (!$darfSchlange || $mein === '') return '';
        foreach ($stand['telefone'] ?? [] as $t) if (($t['nummer'] ?? '') === $mein) return (string)($t['schlange'] ?? '');
        return '';
    };
    $darfPatienten = $k->recht('patienten');
    $darfStatistik = $k->recht('statistik');
    $darfRuecksprache = $k->recht('ruecksprache');
    // „In Praxisherz öffnen“ am PC: zum offenen Anliegen oder zur Seite des Patienten im Verzeichnis; ohne Recht oder abgelaufen eine Meldung statt einer Fehlerseite
    if (str_starts_with($rel, '/anrufer/oeffnen')) {
        header('Cache-Control: no-store');
        $z = Anrufer::oeffnenZiel($k, substr($rel, strlen('/anrufer/oeffnen/')));
        if ($z['ziel'] !== '') { header('Location: ' . $z['ziel'], true, 303); exit; }
        echo $k->rahmen('Telefon', '<div class="tf"><section class="card"><h2>Patient öffnen</h2><p class="error" role="alert">' . tf_h($z['meldung']) . '</p><p><a class="button secondary" href="' . tf_h(tf_basis()) . '/">Zum Telefon</a></p></section></div>', ['kopf' => Ansicht::kopf($base)]);
        exit;
    }
    // „Patientenübersicht“ aus T2med: Seite zum Einlösen, danach (?k=<Prüfwert>) weiter zur Übersicht, sonst Meldung oder „Anlegen“. Vor der Rechteprüfung,
    // damit niemand auf einer Fehlerseite landet; was die Person sehen darf, prüft Patientenaufruf.
    if ($rel === '/patient') {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        $zeig = static function (string $inhalt, int $code = 200) use ($k, $base): never { http_response_code($code); echo $k->rahmen('Telefon', $inhalt, ['kopf' => Ansicht::kopf($base)]); exit; };
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $marke = $post ? ($_POST['k'] ?? '') : ($_GET['k'] ?? '');
        if (!$post && $marke === '') $zeig(Patientenaufruf::laden($k->csrf()));
        $s = $k->darfPatienten() || $darfVorgaenge ? Akte::aktuell($k) : null;
        if ($s === null || !is_string($marke) || !hash_equals(Patientenaufruf::marke((string)$s['kontext']), $marke))
            $zeig(Patientenaufruf::meldung(['meldung' => 'Dieser Aufruf gilt nicht mehr. Bitte klicken Sie in der geöffneten Akte in T2med noch einmal auf „Patientenübersicht“.', 'eintrag' => 0]), $post ? 409 : 200);
        $fehler = '';
        if ($post) {
            try {
                if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) throw new InvalidArgumentException('Ihre Sitzung ist abgelaufen. Bitte versuchen Sie es noch einmal.');
                Patientenaufruf::anlegen($k, $s['patient']);
                header('Location: ' . Patientenaufruf::adresse((string)$s['kontext']) . '&w=1', true, 303);
                exit;
            } catch (InvalidArgumentException | RuntimeException $e) { $fehler = $e->getMessage(); }
        }
        $l = Patientenaufruf::lage($k, $s['patient']);
        if ($l['art'] === 'ziel') { header('Location: ' . $l['ziel'], true, 303); exit; }
        if ($l['art'] === 'meldung') $zeig(Patientenaufruf::meldung($l), $post ? 422 : 200);
        $w = $post ? 0 : (int)($_GET['w'] ?? 0);
        if ($w > 0 && $w <= Patientenaufruf::WARTEN_MAX) { header('Refresh: 1; url=' . Patientenaufruf::adresse((string)$s['kontext']) . '&w=' . ($w + 1)); $zeig(Patientenaufruf::warten()); }
        if ($w > 0) $fehler = 'Der Patient ist noch nicht im Verzeichnis angekommen. Bitte versuchen Sie es noch einmal; hilft das nicht, fragen Sie den Admin.';
        $zeig(Patientenaufruf::neu($s['patient'], $l, $marke, $k->csrf(), $fehler), $post ? 422 : 200);
    }
    // Einlösen, Weitergeben und Vergessen des Patienten aus T2med prüfen ihre Rechte selbst (für die Patientenübersicht genügt das Recht auf das Verzeichnis).
    if (!$darfStatus && !$darfNebenstellen && !$darfSprachmenue && !$darfVorgaenge && !$darfRufgruppen && !$darfAnrufe && !$darfWaehlen && !$darfPatienten && !$darfStatistik && !$darfRuecksprache
        && !in_array($rel, ['/verzeichnis/schritt', '/patient-uebergabe', '/patient-vergessen'], true)) $k->verweigern();
    Ansicht::$patienten = $darfPatienten;
    Ansicht::$statistik = $darfStatistik;
    Ansicht::$waehlen = $darfWaehlen;
    Ansicht::$csrf = $k->csrf();
    $json = static function (array $d, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE);
        exit;
    };
    // Telefonfenster: Rechner mit Headset statt Tischtelefon (PcTelefon). Rechte: „Wählen“ fürs Telefon, je Teil die üblichen.
    if ($rel === '/fenster' || str_starts_with($rel, '/fenster/')) {
        header('Cache-Control: no-store');
        $cfg = Anlage::laden();
        if ($rel === '/fenster') {
            if (!$darfWaehlen) $k->verweigern();
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            $ws = preg_match('/^[a-z0-9.-]{1,253}(:[0-9]{1,5})?$/Di', $host) ? ' wss://' . $host : '';    // ältere Safari zählen wss nicht zu 'self'
            header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'$ws; media-src 'self' blob: mediastream:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
            $n = PcTelefon::hier($k, $cfg);
            $tisch = $n === null ? Tischtelefon::hier($k, $cfg) : null;
            if ($n === null && $tisch === null) {
                $a = $k->arbeitsplatz();
                echo FensterAnsicht::ohne(...($a === null ? ['unerkannt', 'Praxisherz erkennt diesen Rechner nicht.']
                    : (isset((PcTelefon::wunsch() ?? [])[$a['id']]) ? ['angelegt', 'Das Telefon für diesen Rechner wird gerade angelegt. Das dauert etwa eine Minute.' . (PcTelefon::fehler() !== '' ? ' ' . PcTelefon::fehler() : '')]
                        : ['fehlt', 'Zum Rechner „' . $a['name'] . '“ gehört noch kein Telefon.'])));
                exit;
            }
            $darf = ['anrufe' => $darfAnrufe, 'patienten' => $darfPatienten, 'vorgaenge' => $darfVorgaenge, 'schlange' => $darfSchlange, 'einrichten' => $admin];
            if ($tisch !== null) { echo FensterAnsicht::fenster($tisch, [], $k->praxis(), $darf, !empty($tisch['warteschlange']), true); exit; }
            header('Permissions-Policy: microphone=(self), speaker-selection=(self), autoplay=(self), camera=(), geolocation=()');
            echo FensterAnsicht::fenster($n, $cfg['nebenstellen'], $k->praxis(), $darf, !empty($n['warteschlange']));
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $json(['fehler' => 'POST erforderlich.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['fehler' => 'Sitzung abgelaufen.'], 403);
        if (!$darfWaehlen) $json(['fehler' => 'Dafür fehlt Ihnen das Recht „Wählen“ im Telefon. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 32768), true);
        $feld = static fn(string $f): string => is_array($ein) && is_string($ein[$f] ?? null) ? $ein[$f] : '';
        try {
            if ($rel === '/fenster/zugang') $json(['ok' => true] + PcTelefon::zugang($k, $cfg, $feld('fenster'), $feld('vorher'), ($ein['uebernehmen'] ?? false) === true));
            if ($rel === '/fenster/da') $json(['ok' => true, 'gilt' => PcTelefon::da($k, $cfg, $feld('fenster'))]);
            if ($rel === '/fenster/telefone') $json(['ok' => true, 'telefone' => (object)Anrufe::erreichbar($cfg)]);
            if ($rel === '/fenster/tisch' || $rel === '/fenster/waehlen') {      // Platz mit Tischtelefon: Stand holen, annehmen, ablehnen, auflegen, wählen
                $n = Tischtelefon::hier($k, $cfg) ?? throw new InvalidArgumentException('Zu diesem Rechner gehört kein Tischtelefon.');
                if ($rel === '/fenster/waehlen' || $feld('was') !== '') PcTelefon::amPlatz($k);
                if ($rel === '/fenster/waehlen') $json(['ok' => true, 'meldung' => Anrufe::waehlenVon($cfg, (string)$n['nummer'], $feld('nummer'))]);
                if ($feld('was') !== '') Tischtelefon::tun($k, $cfg, $n, $feld('was'), $feld('kennung'));
                $json(['ok' => true] + Tischtelefon::stand($k, $cfg, $n));
            }
            if ($rel === '/fenster/letzte') {
                if (!$darfAnrufe) $json(['fehler' => 'Dafür fehlt das Recht.'], 403);
                Anrufer::lauf($k);
                $json(['ok' => true, 'html' => FensterAnsicht::letzte($k)]);
            }
            if ($rel === '/fenster/schlange') {
                if (!$darfSchlange) $json(['fehler' => 'Dafür fehlt das Recht „Warteschlange“.'], 403);
                $n = PcTelefon::hier($k, $cfg) ?? Tischtelefon::hier($k, $cfg) ?? throw new InvalidArgumentException('Dieser Rechner ist nicht als Telefon eingerichtet.');
                if (is_bool($ein['an'] ?? null)) $json(['ok' => true, 'an' => $ein['an'], 'meldung' => Anrufe::warteschlange($k, $cfg, $ein['an'])]);
                $json(['ok' => true, 'an' => Anrufe::anSchlange((string)$n['nummer'])]);
            }
            $nummer = preg_match('/^\+?[0-9]{2,30}$/D', $feld('nummer')) ? $feld('nummer') : '';
            $rid = is_int($ein['rid'] ?? null) ? $ein['rid'] : 0;
            $patient = preg_match('/^[0-9]{1,12}$/D', $feld('patient')) ? $feld('patient') : '';
            if ($rel === '/fenster/karte') {
                if (!$darfPatienten) $json(['fehler' => 'Dafür fehlt das Recht.'], 403);
                $json(['ok' => true] + FensterAnsicht::amTelefon($k, $nummer, $rid, $patient));
            }
            if ($rel === '/fenster/notiz') {
                if (!$darfVorgaenge) $json(['fehler' => 'Dafür fehlt das Recht „Anliegen“.'], 403);
                if ($feld('anliegen') !== '') { Vorgaenge::kommentieren($k, $feld('anliegen'), $feld('text')); $json(['ok' => true, 'id' => $feld('anliegen'), 'meldung' => 'Notiz beim Anliegen gespeichert.']); }
                if (trim($feld('text')) === '') throw new InvalidArgumentException('Bitte zuerst eine kurze Notiz schreiben.');
                $name = '';
                if ($darfPatienten && $rid > 0 && ($p = Verzeichnis::eintrag($rid)) !== null && $p['art'] === 'patient') $name = trim($p['vorname'] . ' ' . $p['nachname']);
                $id = Vorgaenge::anlegen($k, ['art' => $feld('art'), 'text' => $feld('text'), 'telefon' => $nummer, 'nummer' => $darfPatienten ? $patient : '', 'name' => $name]);
                $json(['ok' => true, 'id' => $id, 'meldung' => 'Als Anliegen gespeichert.']);
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['fehler' => $e->getMessage()] + ($e->getMessage() === PcTelefon::NICHT_ERKANNT ? ['grund' => 'pc'] : []), 422);
        }
        $json(['fehler' => 'Nicht gefunden.'], 404);
    }
    // Patientenkarte der Basis (jedes Modul): offene Anliegen, Anrufen und SMS; Rechte prüft Karte je Teil.
    if ($rel === '/patient-karte') PraxisherzKarte::beantworten(...[$k, static fn(array $p, string $vorgang): array => Karte::zeilen($k, $p, $vorgang), static fn(array $p): array => Karte::mehr($k, $p),
        ['sms' => static fn(array $p, array $ein): string|array => Karte::sms($k, tf_t2med($k), $p, $ein),
            'sms-zurueck' => static fn(array $p, array $ein): string => Karte::smsZurueck($k, $ein),
            'aufgabe' => static fn(array $p, array $ein): array => Uebersicht::aufgabe($k, $p, $ein),
            'aufgabe-zurueck' => static fn(array $p, array $ein): string => Uebersicht::aufgabeZurueck($k, $ein),
            'telefon' => static fn(array $p, array $ein): string => Karte::telefon($k, $ein)], 'Anliegen']
        // Kontaktdaten auf Klick nach T2med: nur mit dem Aufruf, der an diesem Arbeitsplatz gerade gilt
        + (defined('PraxisherzKarte::T2MED') && ($darfVorgaenge || $darfPatienten) ? ['t2med' => ['fhir' => static fn(): T2med => tf_t2med($k),
            'zugang' => static fn(string $kontext): ?string => ($a = Akte::aktuell($k)) !== null && hash_equals((string)$a['kontext'], $kontext) ? (string)$a['token'] : null]] : [])
        // Übersicht des Patienten: kennt erst die neuere Basis; Basis und Module werden getrennt aktualisiert
        + (defined('PraxisherzKarte::MAX_VERLAUF') ? ['uebersicht' => static fn(array $p): array => Uebersicht::daten($k, $p), 'nur' => ['anruf' => static fn(array $p): ?array => Uebersicht::anruf($k, $p)]] : []));
    if ($rel === '/patienten/suche') {
        // Suche im Telefonverzeichnis (Suchfeld oben): Name, Nummer, Patientennummer, Geburtsdatum.
        if (!$darfPatienten) $json(['fehler' => 'Dafür fehlt das Recht.'], 403);
        $liste = Verzeichnis::suchen((string)($_GET['q'] ?? ''), 20);
        $json(['treffer' => array_map(fn($p) => ['name' => Verzeichnis::name($p), 'geburt' => $p['geburt'] !== '' ? date('d.m.Y', (int)strtotime($p['geburt'])) : '',
            'nummer' => $p['art'] === 'patient' ? $p['nummer'] : '', 'telefone' => $p['telefone'], 'gruppe' => $p['art'] === 'fest' ? ($p['gruppe'] !== '' ? $p['gruppe'] : 'feste Nummer') : ''], $liste), 'verzeichnis' => Verzeichnis::stand()['anzahl'] > 0]);
    }
    if (in_array($rel, ['/patient-uebergabe', '/uebergabe-einloesen', '/patient-vergessen'], true)) {
        // Patient im selben Tab an ein anderes Modul geben, von dort übernehmen oder vergessen (PraxisherzUebergabe der Basis, mit T2med-Zugang).
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if ((!$darfVorgaenge && !($rel !== '/uebergabe-einloesen' && $k->darfPatienten())) || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        try {
            if ($rel === '/patient-vergessen') { Akte::vergessen($k); $json(['ok' => true]); }
            if ($rel === '/patient-uebergabe') $json(['code' => Akte::uebergeben($k, (string)($_POST['ziel'] ?? ''), (string)($_POST['kontext'] ?? ''))]);
            $p = Akte::ausUebergabe($k, tf_t2med($k), (string)($_POST['von'] ?? ''), (string)($_POST['code'] ?? ''));
            $json(['ok' => true, 'name' => trim(($p['vorname'] ?? '') . ' ' . ($p['nachname'] ?? ''))]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['error' => $e->getMessage()], 409);
        }
    }
    // Dokumentation eines Hausbesuchs in die Akte (Seite Hausbesuche der Basis, core.js): schreiben, Stand, Antwort auf „Steht der Eintrag in T2med?“ (Besuchsakte)
    if ($rel === '/besuch-akte') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if (!$darfVorgaenge || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Dafür fehlt Ihnen im Telefon das Recht für Anliegen, oder die Sitzung ist abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 262144), true);
        try { $json(Besuchsakte::antworten($k, static fn(): T2med => tf_t2med($k), is_array($ein) ? $ein : [])); }
        catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 409); }
    }
    // Klick auf eine freie Zeit am Anliegen: Angaben für den Kalender verschlüsselt ablegen, der Browser bekommt nur den einmaligen Code (Kalendertermin)
    if ($rel === '/termin-uebergabe') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if (!$darfVorgaenge || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Nicht erlaubt. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        $wozu = ($ein['zweck'] ?? '') === 'link' ? Kalenderlink::uebergabe(...) : Kalendertermin::uebergabe(...);     // „Patient wählt selbst“ oder eine Zeit
        try { $json($wozu($k, is_string($ein['id'] ?? null) ? $ein['id'] : '', is_string($ein['marke'] ?? null) ? $ein['marke'] : '')); }
        catch (InvalidArgumentException | RuntimeException $e) { $json(['error' => $e->getMessage()], 409); }
    }
    // Marke zum Wählen aus anderen Modulen (Praxisherz.anrufen in core.js, z. B. „Absender anrufen“ in Dokumente): nur gleiche Herkunft, nur mit Recht „Wählen“.
    // Liefert die CSRF-Marke dieses Moduls und ob ein Telefon bereitsteht (keine Nummer, kein Name).
    if ($rel === '/anrufe/marke') {
        header('Cache-Control: no-store');
        if (!in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true)) $json(['fehler' => 'Nicht erlaubt.'], 403);
        if (!$darfWaehlen) $json(['fehler' => 'Dafür fehlt Ihnen das Recht „Wählen“ im Telefon. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.'], 403);
        $json(['csrf' => $k->csrf(), 'telefon' => Anrufe::meinTelefon($k, Anlage::laden()) !== '']);
    }
    if (in_array($rel, ['/verzeichnis/schritt', '/anrufe/waehlen'], true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $json(['fehler' => 'POST erforderlich.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['fehler' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents('php://input', false, null, 0, 4096), true);
        $ein = is_array($ein) ? $ein : [];
        try {
            if ($rel === '/anrufe/waehlen') {
                if (!$darfWaehlen) $json(['fehler' => 'Dafür fehlt Ihnen das Recht „Wählen“ im Telefon. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.'], 403);
                $json(['ok' => true, 'meldung' => Anrufe::waehlen($k, Anlage::laden(), (string)($ein['nummer'] ?? ''))]);
            }
            // Aufruf „Akteneintrag aus Telefon“: Code einlösen, Patient aus T2med für diese Person merken, dann zum passenden Anliegen.
            if (Akte::istStart((string)($ein['code'] ?? ''))) {
                // Patientenübersicht: das Recht auf das Verzeichnis genügt; ohne beide Rechte bleibt der Patient ungelesen.
                $uebersicht = Akte::startZiel((string)$ein['code'], $k) === 'patient';
                if ($uebersicht && !$darfVorgaenge && !$k->darfPatienten()) $json(['fehler' => 'Für die Seite des Patienten fehlt Ihnen das Recht „Verzeichnis“. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.'], 403);
                if (!$uebersicht && !$darfVorgaenge) $json(['fehler' => 'Dafür fehlt Ihnen das Recht „Anliegen“ im Telefon. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.'], 403);
                $ziel = 'akte';
                $p = Akte::einloesen((string)$ein['code'], tf_t2med($k), $k, null, $ziel);
                // Kontext und Name für den Patienten dieses Tabs (andere Module übernehmen ihn beim Öffnen).
                $kontext = (string)(Akte::aktuell($k)['kontext'] ?? '');
                $weiter = tf_basis() . ($ziel === 'sms' ? '/sms' : '/?akte=1');
                if ($ziel === 'patient') {
                    // Neue Patienten sind schon ans Verzeichnis gemeldet (Akte::starten, GDT): kurz warten, dann die Übersicht; sonst zeigt die Seite Meldung oder „Anlegen“
                    $l = Patientenaufruf::lage($k, $p);
                    $weiter = $l['ziel'] ?: Patientenaufruf::adresse($kontext) . ($l['art'] === 'neu' && PraxisherzPatienten::verzeichnis() ? '&w=1' : '');
                }
                $json(['ok' => true, 'akte' => true, 'weiter' => $weiter, 'kontext' => $kontext, 'vorname' => (string)($p['vorname'] ?? ''), 'nachname' => (string)($p['nachname'] ?? ''), 'nummer' => (string)($p['nummer'] ?? ''),
                    'name' => trim(($p['vorname'] ?? '') . ' ' . ($p['nachname'] ?? '')), 'geburtsdatum' => (string)($p['geburt'] ?? ''), 'geschlecht' => (string)($p['geschlecht'] ?? '')]);
            }
            $json(['fehler' => 'Kein Aufruf aus T2med offen. Bitte frisch aus der Patientenakte starten.'], 422);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['fehler' => $e->getMessage()], 422);
        }
    }
    if (preg_match('#^/ansage/([a-z][a-z0-9_]{0,63})\.wav$#D', $rel, $m)) {
        // Erzeugte Ansage zum Anhören auf der Seite „Sprachmenü“ (feste Praxistexte, keine Anruferdaten).
        if (!$darfSprachmenue) $k->verweigern();
        $file = Anlage::ansageDatei($m[1]);
        if ($file === null) { http_response_code(404); exit; }
        header('Content-Type: audio/wav');
        header('Cache-Control: private, no-cache');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    if (preg_match('#^/ansage-schliessung/([A-Za-z0-9_-]{1,64})\.wav$#D', $rel, $m)) {
        // Ansage zu einem Urlaub oder einer Schließung, Knopf „Anhören“ in Praxis → Öffnungszeiten: Anrufer hören dasselbe, deshalb für alle mit Zugang zum Telefon.
        $file = Ansagenstand::ton(Wiedervorlage::paket($k), $m[1]);
        if ($file === null) { http_response_code(404); exit; }
        header('Content-Type: audio/wav');
        header('Cache-Control: private, no-cache');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    if ($rel === '/wartemusik.wav') {
        if (!$darfSprachmenue) $k->verweigern();
        $file = Anlage::$data . '/kienzlefon/wartemusik/wartemusik.wav16';
        if (!is_file($file) || is_link($file)) { http_response_code(404); exit; }
        header('Content-Type: audio/wav');
        header('Cache-Control: private, no-cache');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    if ($rel === '/wartemusik' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        // Eigene Wartemusik: Datei roh im Anfragekörper (Module haben keine Formular-Uploads), Antwort als JSON.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$darfSprachmenue) { http_response_code(403); echo json_encode(['fehler' => 'Dafür fehlt das Recht.']); exit; }
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) { http_response_code(403); echo json_encode(['fehler' => 'Sitzung abgelaufen. Bitte die Seite neu laden.']); exit; }
        try {
            $bytes = (string)file_get_contents('php://input', false, null, 0, Anlage::WARTEMUSIK_MAX + 1);
            echo json_encode(['ok' => true, 'meldung' => Anlage::wartemusikHochladen(Anlage::laden(), $bytes, $k)], JSON_UNESCAPED_UNICODE);
        } catch (InvalidArgumentException | RuntimeException $e) {
            http_response_code(422);
            echo json_encode(['fehler' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
    if ($rel === '/kim-anhang' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        // PDF zu einer KIM-Nachricht, die noch nicht abgeschickt ist: roh im Anfragekörper, der Dateiname im Kopf; ?weg=<Marke> nimmt eines wieder weg. Antwort als JSON.
        if (!$darfVorgaenge) $json(['fehler' => 'Dafür fehlt das Recht.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['fehler' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $wort = static fn(string $f): string => is_string($_GET[$f] ?? null) ? $_GET[$f] : '';
        try {
            $liste = $wort('weg') !== '' ? KimAnhang::weg($k, $wort('auftrag'), $wort('id'), $wort('weg'))
                : KimAnhang::dazu($k, $wort('auftrag'), $wort('id'), rawurldecode((string)($_SERVER['HTTP_X_TELEFON_DATEI'] ?? '')), (string)file_get_contents('php://input', false, null, 0, KimAnhang::DATEI_MAX + 1));
            $json(['ok' => true, 'liste' => $liste]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['fehler' => $e->getMessage()], 422);
        }
    }
    if ($rel === '/firmware' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        // Firmware der Telefone (nur Admins): Die Datei kommt roh in Teilen (?modell=D735&von=<Stelle>&gesamt=<Größe>); Antwort als JSON.
        if (!$admin) $json(['fehler' => 'Das dürfen nur Admins.'], 403);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['fehler' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $bytes = (string)file_get_contents('php://input', false, null, 0, Anlage::FIRMWARE_TEIL + 1);
            $json(['ok' => true] + Anlage::firmwareTeil((string)($_GET['modell'] ?? ''), $bytes, (int)($_GET['von'] ?? 0), (int)($_GET['gesamt'] ?? 0), rawurldecode((string)($_SERVER['HTTP_X_TELEFON_DATEI'] ?? '')), $k));
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['fehler' => $e->getMessage()], 422);
        }
    }
    if ($rel === '') $rel = '/';
    if (preg_match('#^/vorgaenge/ton/([A-Za-z0-9_-]{1,80})/([A-Za-z0-9_-]{1,80}\.wav)$#D', $rel, $m)) {
        // Tonaufnahme eines Anliegens (Patientendaten): nur mit Recht, nicht zwischenspeichern.
        // Wer nur Rückfragen beantwortet, hört die Aufnahmen der Anliegen, die gerade bei ihm liegen.
        $tst = $darfVorgaenge ? [] : Vorgaenge::stand($m[1]);
        if (!$darfVorgaenge && (!$darfRuecksprache || $tst['status'] !== 'ruecksprache' || !Rueckfragen::sieht($k->benutzer(), (string)($tst['rs']['an'] ?? '')))) $k->verweigern();
        $file = Vorgaenge::tonDatei($m[1], $m[2]);
        if ($file === null) { http_response_code(404); exit; }
        // Teilbereiche (Range), damit der Browser beim Klick in die Lautstärkekurve an die Stelle springen kann.
        $groesse = (int)filesize($file);
        $von = 0;
        $bis = $groesse - 1;
        header('Content-Type: audio/wav');
        header('Cache-Control: no-store');
        header('Accept-Ranges: bytes');
        if (preg_match('/^bytes=(\d*)-(\d*)$/D', (string)($_SERVER['HTTP_RANGE'] ?? ''), $r) && ($r[1] !== '' || $r[2] !== '')) {
            if ($r[1] === '') { $von = max(0, $groesse - (int)$r[2]); }
            else { $von = (int)$r[1]; if ($r[2] !== '') $bis = min($bis, (int)$r[2]); }
            if ($von > $bis || $von >= $groesse) { http_response_code(416); header('Content-Range: bytes */' . $groesse); exit; }
            http_response_code(206);
            header('Content-Range: bytes ' . $von . '-' . $bis . '/' . $groesse);
        }
        header('Content-Length: ' . ($bis - $von + 1));
        $f = fopen($file, 'rb');
        fseek($f, $von);
        echo fread($f, $bis - $von + 1);
        fclose($f);
        exit;
    }
    if (preg_match('#^/akut-ansage/([a-z0-9_]{1,30})$#D', $rel, $m)) {
        // „Ablauf anhören“ im Sprachablauf: nur Ansagen aus der festen Liste (Akut::TEXTE, BEISPIELE)
        if (!$darfSprachmenue) $k->verweigern();
        $datei = Akut::tondatei($m[1]);
        if ($datei === null) { http_response_code(404); exit; }
        header('Content-Type: audio/wav');
        header('Cache-Control: no-cache');
        header('Content-Length: ' . filesize($datei));
        readfile($datei);
        exit;
    }
    if ($rel === '/stimmprobe') {
        // Hörprobe einer Google-Stimme: nur ein fester Beispielsatz geht an Google (zwischengespeichert).
        if (!$admin) $k->verweigern();
        try {
            $mp3 = Stimmprobe::mp3($k, (string)($_GET['stimme'] ?? ''), (string)($_GET['tempo'] ?? ''));
        } catch (InvalidArgumentException | RuntimeException $e) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo $e->getMessage();
            exit;
        }
        header('Content-Type: audio/mpeg');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . strlen($mp3));
        echo $mp3;
        exit;
    }
    if ($rel === '/anrufe/stand') {
        // Live-Übersicht als HTML-Ausschnitt (alle paar Sekunden von assets/app.js abgefragt), frisch aus Asterisk.
        if (!$darfAnrufe) $k->verweigern();
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo Ansicht::anrufeStand(Anrufe::standGemerkt($k, Anlage::laden()), $k->csrf(), $darfWaehlen, ($_GET['ziel'] ?? '') === 'start' ? '/' : '/anrufe');
        exit;
    }
    if ($rel === '/anrufe/liste') {
        // Letzte Anrufer als HTML-Ausschnitt (alle 15 Sekunden)
        if (!$darfAnrufe) $k->verweigern();
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        Anrufer::lauf($k);
        Ansicht::$cfg = Anlage::laden();
        Ansicht::$vorgaenge = $darfVorgaenge ? 0 : null;
        echo Ansicht::anruferListe(Anrufer::liste($k), $k->csrf(), $darfWaehlen);
        exit;
    }
    if ($rel === '/hinweise') {
        // Für Seitenleiste und Morgenübersicht der Basis: nur die Zahl neuer Anliegen, keine Inhalte.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
        if ($darfVorgaenge) Anrufer::lauf($k);      // „Hat aufgelegt“ gleich mitzählen, nicht erst nach dem Minutendienst
        Anlage::vorwahlNachziehen($k);      // Ortsvorwahl im Verzeichnis geändert: Wahlregeln der Anlage neu schreiben
        // Warteschlange: Nach der Anmeldung meldet sich ein Telefon wieder an, das das Abmelden am PC abgemeldet hat; „abmelden“ sagt der Basis,
        // wohin sie beim Abmelden melden soll (nur mit Recht, eingeschalteter Einstellung und eigenem Telefon).
        $zusatz = [];
        $ziel = false;
        if ($darfSchlange && Anrufe::abmeldenAn()) {
            $cfg = Anlage::laden();
            Anrufe::nachAnmeldung($k, $cfg);
            $ziel = Anrufe::meinTelefon($k, $cfg) !== '';
        }
        // Rufgruppen folgen der Person: nach Anmeldung oder Platzwechsel umschalten; beim Abmelden wieder abmelden.
        if ($darfRufgruppen && is_file(Anlage::$data . '/rufgruppen-person.json')) {
            $w = Anrufe::folgenWunsch($k->benutzer());
            if ($w['normal'] || $w['specialist']) $ziel = Anrufe::folgen($k, Anlage::laden()) !== '' || $ziel;
        }
        if ($ziel && $k->csrf() !== '') $zusatz['abmelden'] = ['ziel' => tf_basis() . '/warteschlange-ab', 'marke' => Anrufe::abmeldenMarke($k->csrf())];
        // Startseite: „Telefon … läuft“ (Zustand höchstens eine Minute alt; nur dort, nicht auf jeder Seite)
        if (($_GET['team'] ?? '') === '1' && Anlage::status(60)['laeuft']) $zusatz['laeuft'] = 'Telefon';
        // Morgenübersicht: angefangene Anliegen von Personen, die heute fehlen (Übernehmen selbst nur mit dem Knopf in der Liste)
        if (($_GET['team'] ?? '') === '1' && $darfVorgaenge && ($u = Vorgaenge::uebernehmenMelden($k->benutzer(), tf_basis() . '/?bereich=bearbeitung'))) $zusatz['uebernehmen'] = $u;
        // Telefon ausgefallen: für alle mit Zugang zum Telefon, der Admin mit dem direkten Weg
        $gestoert = [];
        try { $gestoert = Stoerung::hinweise(Anlage::laden(), Anlage::status(30), $admin, tf_basis(), null, $k); } catch (Throwable $e) { error_log('telefon stoerung: ' . get_class($e)); }
        echo json_encode($zusatz + ['hinweise' => [...$gestoert, ...($darfVorgaenge || $darfRuecksprache ? Vorgaenge::hinweise(tf_basis(), $k->benutzer(), $darfVorgaenge, $darfRuecksprache, $admin) : [])]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($rel === '/warteschlange-ab') {
        // Aufruf der Basis beim Abmelden am PC: eigenes Telefon von der Warteschlange abmelden (Marke der Sitzung, keine Eingaben).
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); echo '{"error":"Nur POST."}'; exit; }
        if ((!$darfSchlange && !$darfRufgruppen) || $k->csrf() === '' || !hash_equals(Anrufe::abmeldenMarke($k->csrf()), (string)($_SERVER['HTTP_X_PRAXISHERZ_ABMELDEN'] ?? ''))) { http_response_code(403); echo '{"error":"Nicht erlaubt."}'; exit; }
        try { $nr = $darfSchlange ? Anrufe::beimAbmelden($k, Anlage::laden()) : ''; } catch (RuntimeException) { $nr = ''; }
        $gr = $darfRufgruppen ? Anrufe::folgenEnde($k) : '';
        echo json_encode(['ok' => true, 'telefon' => $nr, 'rufgruppen' => $gr]);
        exit;
    }
    if ($rel === '/leiste') {
        // Live-Leiste auf „Anliegen“ und „Anrufe“ (alle 10 s): nur Zustand und Zahl der Wartenden, keine Nummern. Für alle, die eine der beiden Seiten sehen.
        if (!$darfVorgaenge && !$darfRuecksprache && !$darfAnrufe) $k->verweigern();
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo Ansicht::leisteStand(Anrufe::leiste($k, Anlage::laden()));
        exit;
    }
    if ($rel === '/vorgaenge/anzahl') {
        // Für den Hinweis „neuer Vorgang“ auf der Seite (nur Zahlen, keine Inhalte).
        if (!$darfVorgaenge) $k->verweigern();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $z = Vorgaenge::anzahl();
        if (is_string($_GET['text'] ?? null)) $z['text'] = Vorgaenge::umwandlungFertig($_GET['text']);     // Ist der Text der offenen Aufnahme inzwischen da?
        echo json_encode($z);
        exit;
    }
    if ($rel === '/vorgaenge/live') {
        // Liste links ohne Neuladen (app.js, alle paar Sekunden): Zahlen der Reiter, wer was offen hat oder anruft, und – nur bei Änderungen – die Zeilen.
        if (!$darfVorgaenge && !$darfRuecksprache) $k->verweigern();
        $bereich = $darfVorgaenge && isset(Vorgaenge::BEREICHE[$b = is_string($_GET['bereich'] ?? null) ? $_GET['bereich'] : '']) ? $b : ($darfVorgaenge ? 'neu' : 'ruecksprache');
        $id = is_string($_GET['id'] ?? null) && Vorgaenge::ort($_GET['id']) !== null ? $_GET['id'] : '';
        if ($darfVorgaenge && isset($_GET['offen'])) Gerade::offen($k, $_GET['offen'] === '1' ? $id : '');      // fehlt bei einem Tab im Hintergrund: der sichtbare zählt
        Gerade::abgleichen();
        $zahlen = Vorgaenge::anzahl();       // sammelt neue Anliegen ein, deshalb zuerst
        $marke = tf_marke($k, $bereich);
        $knopf = $darfVorgaenge ? $zahlen['neu'] : Vorgaenge::meine($k->benutzer())['ruecksprache'];      // Zahl am Knopf „Anliegen“ im Seitenkopf
        // Wer nur Rückfragen beantwortet, sieht nur die eigenen; die Zahlen der ganzen Praxis gehen nicht hinaus
        $aus = ['marke' => $marke, 'neu' => $knopf, 'knopf' => $knopf, 'zahlen' => $darfVorgaenge ? array_intersect_key($zahlen, Vorgaenge::BEREICHE) : ['ruecksprache' => count(tf_liste($k, 'ruecksprache', !$admin))]];
        if (is_string($_GET['text'] ?? null) && $darfVorgaenge) $aus['text'] = Vorgaenge::umwandlungFertig($_GET['text']);
        $gerade = Gerade::anzeige($k->benutzer());
        if ($marke !== ($_GET['marke'] ?? '')) {
            $liste = tf_liste($k, $bereich, !$darfVorgaenge && !$admin);
            $aus['html'] = Ansicht::zeilen($liste, $bereich, $id, ['ich' => $k->benutzer(), 'namen' => tf_namen($k, $liste, $darfPatienten, $darfVorgaenge), 'gerade' => $gerade, 'nur_ruecksprache' => !$darfVorgaenge]);
        }
        if (is_string($_GET['id'] ?? null) && $_GET['id'] !== '') {
            $st = $id !== '' ? Vorgaenge::stand($id) : null;
            $aus['anliegen'] = ['ort' => $id !== '' ? Vorgaenge::ort($id) : 'weg', 'gerade' => $gerade[$id]['text'] ?? '', 'vergeblich' => $st !== null && FertigAnsicht::ebenVergeblich($st) && ($st['versuch']['von'] ?? '') === $k->benutzer(),
                'liste' => ($st['liste']['stand'] ?? '') === 'erledigt',      // abgehakt in der Liste „Für den nächsten Kontakt“, vielleicht eben hier an der Karte
                'wer' => ($st['erledigt']['von'] ?? '') === $k->benutzer() || (($st['erledigt']['von'] ?? '') === '' && ($st['erledigt']['name'] ?? '') === ($k->name() ?: $k->benutzer())) ? '' : (string)($st['erledigt']['name'] ?? '')];
        }
        $json($aus);
    }
    if ($rel === '/vorgaenge/sprechzeit') {
        // „Termin mitteilen“: Ist die Praxis dann offen? Nur Tag und Uhrzeit, keine Patientendaten.
        if (!$darfVorgaenge) $k->verweigern();
        $tag = is_string($_GET['tag'] ?? null) ? $_GET['tag'] : '';
        $uhr = is_string($_GET['uhr'] ?? null) ? $_GET['uhr'] : '';
        try { [$tag, $uhr] = Sofort::terminLesen($tag, $uhr); } catch (InvalidArgumentException $e) { $json(['warnung' => $e->getMessage(), 'geht' => false, 'text' => '']); }
        $json(['warnung' => Wiedervorlage::keineSprechzeit($tag, $uhr, Wiedervorlage::paket($k)), 'geht' => true, 'text' => Sofort::terminText($tag, $uhr)]);
    }
    if ($rel === '/vorgaenge/ki-text') {
        // KI-Text direkt am Anliegen ändern (app.js, [data-ki-text]): nur mit Recht, eigener Marke im Kopf und dem Stand, von dem aus geändert wurde.
        if (!$darfVorgaenge) $json(['fehler' => 'Dafür fehlt das Recht.'], 403);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $json(['fehler' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['fehler' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $ein = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 65536), true);
        if (!is_array($ein) || !is_string($ein['id'] ?? null) || !is_string($ein['was'] ?? null) || !is_string($ein['stand'] ?? null)) $json(['fehler' => 'Ungültige Anfrage.'], 422);
        try {
            $erg = Vorgaenge::kiTextSetzen($k, $ein['id'], $ein['was'], empty($ein['original']) ? (string)(is_string($ein['text'] ?? null) ? $ein['text'] : '') : null, $ein['stand']);
            $v = Vorgaenge::eins($k, $ein['id']);
            $json($erg + ['html' => Ki::alsHtml($erg['text']), 'akte' => $v !== null && !isset($v['fehler']) ? array_intersect_key(Akte::bausteine($v), ['ki' => 1, 'text' => 1]) : []], $erg['konflikt'] ? 409 : 200);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['fehler' => $e->getMessage()], 422);
        }
    }
    if ($rel === '/telefonbuch') {
        // Das Telefonbuch steht seit Telefon beta.128 zentral in der Basis (Praxis → Patienten).
        header('Location: /verwaltung/patienten' . (($_GET['art'] ?? '') === 'patient' ? '' : '?art=fest'), true, 303);
        exit;
    }
    if ($rel === '/antworttexte') {
        // Die Texte und die Signatur stehen zentral in der Basis (Praxis → Texte und Signatur); Rückfragen und Akteneintrag haben hier ihre eigene Seite.
        $t = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
        header('Location: ' . (['rueckfragen' => $base . '/rueckfragen', 'akte' => $base . '/rueckfragen?b=akte'][$t] ?? PraxisherzModul::texteAdresse(preg_match('/^[a-z0-9]{3,8}$/D', $t) ? $t : '')), true, 303);
        exit;
    }
    if (!in_array($rel, ['/', '/anlage', '/einstellungen', '/sprachmenue', '/vorgaenge', '/rufgruppen', '/anrufe', '/statistik', '/rueckfragen', '/sms'], true)) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (in_array($rel, ['/rueckfragen', '/sms'], true) && !$darfVorgaenge) $k->verweigern();
    $startseite = $darfVorgaenge || $darfRuecksprache;   // Startseite = Anliegen; sonst zeigt „/“ den Zustand der Anlage
    if ($rel === '/anlage' && !$darfStatus && !$darfNebenstellen && !$admin) $k->verweigern();
    if ($rel === '/statistik' && !$darfStatistik) $k->verweigern();
    if ($rel === '/rufgruppen' && !$darfRufgruppen) $k->verweigern();
    if ($rel === '/anrufe' && !$darfAnrufe) $k->verweigern();
    if ($rel === '/vorgaenge' && !$startseite) $k->verweigern();
    if ($rel === '/einstellungen' && !$darfNebenstellen) $k->verweigern();
    if ($rel === '/sprachmenue' && !$darfSprachmenue) $k->verweigern();
    if ($rel === '/' && !$darfStatus && !$darfNebenstellen && !$darfSprachmenue && !$startseite && !$darfRufgruppen && !$darfAnrufe && !$darfPatienten && !$darfStatistik) $k->verweigern();
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

    $meldung = $fehler = null;
    $neueId = null;
    $rueckgaengig = '';   // eben beantwortete Rückfrage (kurz zurücknehmbar)
    // SMS und E-Mail an Patienten bleiben ein paar Sekunden liegen, solange „Rückgängig“ dasteht (Dauer: Praxis → Texte und Signatur).
    $warten = method_exists($k, 'rueckWarten') ? $k->rueckWarten() : 0;
    $abschluss = null;    // eben erledigt oder in den Papierkorb gelegt: id, kennung, rest
    $gesendet = null;     // eben verschickt: job, zeit, id (Anliegen) und die Eingaben, damit der Text nach „Rückgängig“ wieder im Feld steht
    $akteBleibt = ' Der Eintrag in der T2med-Akte steht schon dort, bitte dort löschen.';
    $eingaben = static fn(): array => array_map(static fn($f) => is_string($_POST[$f] ?? null) ? $_POST[$f] : '', ['an' => 'an', 'an_frei' => 'an_frei', 'von' => 'von', 'text' => 'text', 'weg' => 'weg', 'betreff' => 'betreff', 'auftrag' => 'auftrag']);
    $zugang = null;
    $cfg = Anlage::laden();
    // Zugangsdaten eines Telefons (SIP-Passwort, Webmenü-Passwort, Admin-PIN, Adressen fürs Webmenü); nur nach frischer Bestätigung aufrufen.
    $zugangLaden = function (string $nr) use (&$cfg, $k): array {
        $zugang = ['nummer' => $nr, 'passwort' => Anlage::nebenstellePasswort($cfg, $nr, $k), 'admin' => Anlage::nebenstelleAdmin($cfg, $nr, $k)];
        foreach ($cfg['nebenstellen'] as $n) if ($n['nummer'] === $nr) {
            $zugang['port'] = (int)($n['port'] ?? 5060);
            // Adresse fürs Webmenü: aus der Anmeldung an der Anlage, sonst aus dem letzten Abruf der Einstellungen
            $adr = (string)(Anlage::status()['adressen'][$nr] ?? '');
            $ip = $adr !== '' ? (string)preg_replace('/:[0-9]+$/', '', $adr) : (string)(Anlage::provStand()[(string)($n['mac'] ?? '')]['ip'] ?? '');
            $zugang['ip'] = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : '';
            $zugang['eigene'] = (string)(Anlage::provStand()['#' . $nr]['eigene'] ?? '');
            $zugang['webmenue'] = preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:[0-9]{1,5})?$/D', (string)($n['webmenue'] ?? '')) ? (string)$n['webmenue'] : '';
        }
        return $zugang;
    };
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $rel === '/sms') {
        // SMS an Patienten: eigene Aktionen (Recht „Anliegen“ ist oben geprüft).
        if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        try {
            if (($_POST['aktion'] ?? '') === 'sms-vergessen') { Akte::vergessen($k); $meldung = 'Patient aus T2med vergessen.'; }
            elseif (($_POST['aktion'] ?? '') === 'sms-zurueck') {
                $bleibt = Sms::zuruecknehmen($k, is_string($_POST['kennung'] ?? null) ? $_POST['kennung'] : '', null, $schon);
                $meldung = Sms::zurueckMeldung('sms', (bool)$schon) . ($bleibt ? $akteBleibt : '');
            } else {
                $halten = Sms::haltezeit($warten, !empty($_POST['akte']));   // der Akteneintrag darf dauern, der Knopf steht danach noch da
                $ab = time() + $halten;
                $an = (string)(($_POST['an_frei'] ?? '') !== '' ? $_POST['an_frei'] : ($_POST['an'] ?? ''));
                // Gehört die Nummer einem Heim oder einer Auskunftsperson, muss das vor dem Senden dagestanden haben; sonst steht es jetzt unter der Nummer
                if (($f = Verzeichnis::fremd(Sms::eintrag($k), $an)) && ($grund = \PraxisherzPatienten::fremdPruefen($f, $_POST['fremd'] ?? '')) !== '') throw new InvalidArgumentException($grund);
                // An eine Nummer, die nicht beim Patienten hinterlegt ist, nur nach der Rückfrage im Formular (oder mit dem neutralen Text)
                $akteP = Akte::aktuell($k)['patient'] ?? null;
                if (($_POST['ungeprueft'] ?? '') !== '1' && trim((string)($_POST['text'] ?? '')) !== Sofort::neutralerText($k) && !Sms::hinterlegt($akteP, Sms::eintrag($k), Sms::handy($an))) throw new InvalidArgumentException('Diese Nummer ist beim Patienten nicht hinterlegt. Es wurde nichts verschickt. Bitte die Seite neu laden und noch einmal senden.');
                $meldung = Sms::senden($k, tf_t2med($k), $an, (string)($_POST['text'] ?? ''), !empty($_POST['akte']), Antworttexte::kuerzel(), null, '', $halten, $job);
                if ($warten > 0) $gesendet = ['job' => (string)$job, 'zeit' => time(), 'ab' => $ab, 'id' => ''] + $eingaben();
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        try {
            $aktion = (string)($_POST['aktion'] ?? '');
            $vorgaengeAktionen = ['vorgang-erledigt', 'vorgang-offen', 'vorgang-loeschen', 'vorgang-sms', 'vorgang-uebernehmen', 'vorgang-freigeben', 'vorgang-dringend', 'vorgang-kommentar', 'vorgang-angaben', 'vorgang-anliegen',
                'vorgang-ruecksprache', 'vorgang-zurueck', 'vorgang-akte', 'vorgang-akte-da', 'akte-vergessen', 'vorgang-ki', 'vorgang-ki-text', 'vorgang-ki-antwort', 'vorgang-patient', 'vorgang-nummer', 'vorgang-email', 'vorgang-wv', 'vorgang-wv-weg', 'vorgang-mail', 'vorgang-anhaenge', 'vorgang-dokumente', 'vorgang-zustell-gesehen', 'vorgang-spam',
                'vorgang-neu', 'vorgang-zurueck-weg', 'vorgang-alle-uebernehmen', 'vorgang-zusammen', 'vorgang-senden-zurueck', 'vorgang-sofort', 'vorgang-karte', 'vorgang-termin', 'vorgang-nicht', 'vorgang-selbst', 'vorgang-abschluss-zurueck', 'vorgang-liste-zurueck', 'vorgang-liste-bleibt', 'vorgang-kurz', 'vorgang-neutral', 'vorgang-termin-vergeben', 'vorgang-termin-zurueck', 'vorgang-link', 'vorgang-link-zurueck', 'vorgang-kim', 'vorgang-kim-gesehen', 'vorgang-kim-t2med', 'vorgang-kim-zurueck'];
            $vorgang = in_array($aktion, $vorgaengeAktionen, true);
            // Beim Erledigen (auch nach einer SMS) gleich in die Akte schreiben (Wunsch des Nutzers 19.12.2026): nur mit passendem Patienten aus T2med
            // oder eindeutigem Patienten ohne Aufruf aus der Akte; Text wie im Feld „In die Akte“ (Vorgabe), dazu die SMS. Liefert den Zusatz zur Meldung.
            $akteNebenbei = function (string $id, string $zusatz) use ($k): string {
                try {
                    $v = Vorgaenge::eins($k, $id);
                    if ($v === null || $v['ort'] !== 'erledigt' || isset($v['fehler'])) return '';
                    $text = Akte::zusammensetzen(Akte::bausteine($v)) . ($zusatz !== '' ? "\n" . mb_substr($zusatz, 0, 400) : '');
                    $gewaehlt = Vorgaenge::gewaehlt($k, $v);
                    $kuerzel = Antworttexte::kuerzel();
                    $akte = Akte::aktuell($k);
                    if ($akte !== null && Akte::passtZu($v, $akte['patient'], $gewaehlt)) {
                        Akte::schreiben($k, tf_t2med($k), $id, $v, $text, $kuerzel, null, $gewaehlt);
                        return ' Akteneintrag in T2med geschrieben.';
                    }
                    $treffer = Verzeichnis::zumAnliegen($v['daten'], 8);
                    $p = (Akte::gdt($k) || Akte::ohneAkteAn($k)) ? Akte::ohneAkteTreffer($v, $treffer, $gewaehlt) : null;
                    if ($p === null) return ' Kein Akteneintrag: Patient nicht eindeutig (Akte in T2med öffnen und „SMS an Patienten“ klicken).';
                    Akte::schreibenOhneAkte($k, tf_t2med($k), $id, $v, $treffer, (string)$p['nummer'], $text, $kuerzel, null, $gewaehlt);
                    return ' Akteneintrag in T2med geschrieben.';
                } catch (Throwable $e) {
                    return ' Akteneintrag nicht geschrieben: ' . $e->getMessage();
                }
            };
            $nur = ['nebenstelle-speichern', 'leitung-verbinden', 'sprachmenue-texte', 'einfach-speichern', 'akut-speichern', 'wartemusik', ...$vorgaengeAktionen, 'rufgruppe-schalten', 'rufgruppen-folgen', 'anrufen', 'mein-telefon', 'warteschlange', 'akte-einst', 'rueckfragen-speichern'];
            // Wer nur Rücksprachen bekommt (Recht „ruecksprache“ ohne „vorgaenge“), darf nur antworten und kommentieren – und nur bei Anliegen zur Rücksprache.
            $rsStand = $vorgang || ($aktion === 'anrufen' && ($_POST['id'] ?? '') !== '') ? Vorgaenge::stand((string)($_POST['id'] ?? '')) : [];
            $rsMeine = ($rsStand['status'] ?? '') === 'ruecksprache' && Rueckfragen::sieht($k->benutzer(), (string)($rsStand['rs']['an'] ?? ''));
            // „Ich rufe selbst an“: diesen einen Rückruf führt die Ärztin bzw. der Arzt auch ohne das Recht „Anliegen“ zu Ende (anrufen, nicht erreicht, erledigt)
            $rsSelbst = Vorgaenge::selbst($rsStand + ['status' => '', 'rs' => null]) > 0 && ($rsStand['rs']['an'] ?? '') === $k->benutzer();
            $vorgangErlaubt = $darfVorgaenge ? (!in_array($aktion, ['vorgang-zurueck', 'vorgang-zurueck-weg', 'vorgang-selbst'], true) || $darfRuecksprache || $admin)
                : ($darfRuecksprache && (($rsMeine && in_array($aktion, ['vorgang-zurueck', 'vorgang-kommentar', 'vorgang-selbst'], true)) || ($rsSelbst && (in_array($aktion, ['vorgang-erledigt'], true) || ($aktion === 'vorgang-nicht' && in_array($_POST['was'] ?? '', ['stunde', 'morgen'], true))))
                    || in_array($aktion, ['vorgang-zurueck-weg', 'vorgang-abschluss-zurueck'], true)));
            if (!$admin && !in_array($aktion, $nur, true)) throw new InvalidArgumentException('Das dürfen nur Admins.');
            $erlaubt = match (true) {
                $vorgang => $vorgangErlaubt && in_array($rel, ['/', '/vorgaenge'], true) && (!in_array($aktion, ['vorgang-patient', 'vorgang-nummer', 'vorgang-email'], true) || $darfPatienten),
                $aktion === 'rufgruppe-schalten', $aktion === 'rufgruppen-speichern', $aktion === 'rufgruppen-folgen' => $darfRufgruppen && $rel === '/rufgruppen',
                $aktion === 'klingeln-speichern', $aktion === 'rufgruppe-zulassen' => $admin && $rel === '/rufgruppen',
                $aktion === 'anrufen' => $darfWaehlen && in_array($rel, ['/', '/anrufe', '/vorgaenge'], true),
                $aktion === 'mein-telefon' => ($darfWaehlen || $darfAnrufe || $darfSchlange) && in_array($rel, ['/', '/anrufe', '/vorgaenge'], true),
                $aktion === 'warteschlange' => $darfSchlange && in_array($rel, ['/', '/anrufe', '/vorgaenge'], true),
                $aktion === 'akte-einst', $aktion === 'rueckfragen-speichern' => $darfVorgaenge && $rel === '/rueckfragen',
                in_array($aktion, ['sprachmenue-texte', 'einfach-speichern', 'akut-speichern', 'wartemusik'], true) => $darfSprachmenue && $rel === '/sprachmenue',
                $aktion === 'ki-speichern', $aktion === 'live-speichern', $aktion === 'ws-abmelden', $aktion === 'rueckrufliste', $aktion === 'rueckruf-anbieten', $aktion === 'kurzverlauf', $aktion === 'pc-favoriten', $aktion === 'anrufakte-speichern', $aktion === 'ausfall-speichern', $aktion === 'ausfall-probe' => $admin && $rel === '/einstellungen',
                default => $darfNebenstellen,
            };
            if (!$erlaubt) throw new InvalidArgumentException('Dafür fehlt das Recht. Der Admin vergibt es unter Einrichtung → Benutzer und Gruppen.');
            $neu = match ($aktion) {
                'sprachmenue-texte', 'wartemusik', 'ki-speichern', 'live-speichern', 'ws-abmelden', 'rueckrufliste', 'kurzverlauf', 'pc-favoriten', 'rufgruppe-schalten', 'rufgruppe-zulassen', 'rufgruppen-speichern', 'rufgruppen-folgen', 'anrufen', 'mein-telefon', 'warteschlange', 'akte-einst', 'rueckfragen-speichern' => null,
                'vorgang-erledigt', 'vorgang-offen', 'vorgang-loeschen', 'vorgang-sms', 'vorgang-uebernehmen', 'vorgang-freigeben', 'vorgang-dringend', 'vorgang-kommentar', 'vorgang-angaben', 'vorgang-anliegen', 'vorgang-ruecksprache', 'vorgang-zurueck',
                'vorgang-akte', 'akte-vergessen', 'vorgang-ki', 'vorgang-ki-text', 'vorgang-ki-antwort', 'vorgang-patient', 'vorgang-nummer', 'vorgang-email', 'vorgang-wv', 'vorgang-wv-weg', 'vorgang-mail', 'vorgang-anhaenge', 'vorgang-dokumente', 'vorgang-zustell-gesehen', 'vorgang-spam',
                'vorgang-neu', 'vorgang-zurueck-weg', 'vorgang-alle-uebernehmen', 'vorgang-zusammen', 'vorgang-senden-zurueck', 'vorgang-sofort', 'vorgang-karte', 'vorgang-termin', 'vorgang-nicht', 'vorgang-selbst', 'vorgang-abschluss-zurueck', 'vorgang-liste-zurueck', 'vorgang-liste-bleibt', 'vorgang-kurz', 'vorgang-neutral', 'vorgang-termin-vergeben', 'vorgang-termin-zurueck', 'vorgang-link', 'vorgang-link-zurueck', 'vorgang-kim', 'vorgang-kim-gesehen', 'vorgang-kim-t2med', 'vorgang-kim-zurueck' => null,
                'einfach-speichern' => Einfach::speichern($cfg, $_POST),
                'akut-speichern' => Akut::speichern($cfg, $_POST),
                'whisper-einrichten' => Anlage::whisperWahl($cfg, $_POST),
                'leitung-speichern' => Anlage::leitungSpeichern($cfg, $_POST, $k),
                'leitung-loeschen' => Anlage::leitungLoeschen($cfg, (string)($_POST['id'] ?? '')),
                'zwecke-speichern' => Anlage::zweckeSpeichern($cfg, $_POST),
                'kanaele-speichern' => Anlage::kanaeleSpeichern($cfg, $_POST),
                'rueckruf-anbieten' => Anlage::rueckrufSpeichern($cfg, $_POST),
                'netz-speichern' => Anlage::netzSpeichern($cfg, $_POST),
                'sprachmenue-speichern' => Anlage::sprachmenueSpeichern($cfg, $_POST, $k),
                'klingeln-speichern' => Anlage::klingelnSpeichern($cfg, $_POST),
                'piper-einrichten', 'piper-entfernen', 'kokoro-einrichten', 'kokoro-entfernen', 'ansagen-erzeugen', 'whisper-entfernen', 'ohne-whisper' => null,
                'nebenstellen-anlegen' => Anlage::nebenstellenAnlegen($cfg, (int)($_POST['anzahl'] ?? 0), $k),
                'nebenstelle-speichern' => Anlage::nebenstelleSpeichern($cfg, $_POST),
                'nebenstelle-mac' => Anlage::nebenstelleMac($cfg, $_POST),
                'nebenstelle-geraet' => Anlage::nebenstelleGeraet($cfg, $_POST),
                'annehmen-probe' => Tischtelefon::einschalten($k, $cfg, (string)($_POST['nummer'] ?? '')),
                'annehmen-aus' => Tischtelefon::setzen($cfg, (string)($_POST['nummer'] ?? ''), ''),
                'telefone-alle' => Anlage::telefoneAlle($cfg, $_POST),
                'firmware-quelle' => Anlage::telefoneAlle($cfg, ['firmware_direkt_gesetzt' => '1', 'firmware_direkt' => (string)($_POST['firmware_direkt'] ?? '')]),
                'prov-speichern' => Anlage::provisionierungSpeichern($cfg, $_POST),
                'tasten-speichern' => Anlage::tastenSpeichern($cfg, $_POST),
                'nebenstelle-tasten' => Anlage::nebenstelleTasten($cfg, $_POST),
                'firmware-loeschen' => null,
                'prov-schluessel-neu' => Anlage::provisionierungSchluesselNeu($cfg),
                'nebenstelle-loeschen' => Anlage::nebenstelleLoeschen($cfg, (string)($_POST['nummer'] ?? '')),
                'pc-selbst-weg' => PcTelefon::ohneSelbst($k, (string)($_POST['pc'] ?? '')),
                'passwort-neu' => Anlage::nebenstellePasswortNeu($cfg, (string)($_POST['nummer'] ?? ''), $k),
                'zugang-zeigen', 'verzeichnis-speichern', 'anrufakte-speichern', 'ausfall-speichern', 'ausfall-probe', 'kanaele-beenden', 'leitung-verbinden', 'telefon-neu', 'prov-erlauben', 'prov-schliessen', 'firmware-link', 'firmware-pruefen' => null,
                default => throw new InvalidArgumentException('Unbekannte Aktion.'),
            };
            if ($aktion === 'akte-einst') {
                Antworttexte::kuerzelSpeichern((string)($_POST['kuerzel'] ?? ''));
                if ($admin && isset($_POST['patient_merken'])) Akte::merkenSetzen((string)$_POST['patient_merken']);
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'rueckfragen-speichern') {
                Rueckfragen::kurzSpeichern((string)($_POST['kurz'] ?? ''), is_string($_POST['fragen'] ?? null) ? $_POST['fragen'] : null);
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'anrufen') {
                // Rückruf aus einem Anliegen: die anderen sehen in der Liste „Anna ruft an“; das Ende meldet die Anlage (Gerade)
                $aus = is_string($_POST['id'] ?? null) && ($darfVorgaenge || $rsSelbst) && Vorgaenge::ort($_POST['id']) === 'offen' ? $_POST['id'] : '';
                $ruf = $aus !== '' ? Gerade::anrufVormerken($k, $aus) : '';
                try { $meldung = Anrufe::waehlen($k, $cfg, (string)($_POST['nummer'] ?? ''), $ruf); }
                catch (Throwable $e) { Gerade::anrufVerwerfen($ruf); throw $e; }
                if ($aus !== '') Vorgaenge::anrufBegonnen($k, $aus);
            } elseif ($aktion === 'pc-favoriten') {
                $namen = is_array($_POST['fav_name'] ?? null) ? $_POST['fav_name'] : [];
                $nummern = is_array($_POST['fav_nummer'] ?? null) ? $_POST['fav_nummer'] : [];
                Anrufe::pcFavoritenSpeichern(array_map(fn($i) => [$namen[$i] ?? '', $nummern[$i] ?? ''], array_slice(array_keys($namen + $nummern), 0, 40)), ($_POST['kurztaste'] ?? '') === '1');
                $meldung = 'Gespeichert. Die PCs übernehmen es innerhalb von fünf Minuten.';
            } elseif ($aktion === 'rueckrufliste') {
                Anrufer::einstellungenSpeichern(($_POST['an'] ?? '') === '1', ($_POST['zu'] ?? '') === '1', ($_POST['mehrfach'] ?? '') === '1');
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'kurzverlauf') {
                Kurzverlauf::schalten(($_POST['an'] ?? '') === '1');
                $meldung = !Kurzverlauf::an() ? 'Gespeichert. Der kurze Verlauf ist aus und gelöscht.' : 'Gespeichert.';
            } elseif ($aktion === 'ws-abmelden') {
                Anrufe::abmeldenSetzen(($_POST['abmelden'] ?? '') === '1');
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'warteschlange') {
                $meldung = Anrufe::warteschlange($k, $cfg, ($_POST['an'] ?? '') === '1');
            } elseif ($aktion === 'mein-telefon') {
                $fuerPlatz = ($_POST['platz'] ?? '') === '1';
                Anrufe::meinTelefonSetzen($k, $cfg, (string)($_POST['nummer'] ?? ''), $fuerPlatz);
                $meldung = $fuerPlatz ? 'Gespeichert. Wer an diesem Arbeitsplatz arbeitet, wählt von selbst mit diesem Telefon.' : 'Gespeichert. Beim Wählen klingelt zuerst dieses Telefon.';
            } elseif ($aktion === 'rufgruppen-folgen') {
                $meldung = Anrufe::folgenSetzen($k, $cfg, ($_POST['normal'] ?? '') === '1', ($_POST['specialist'] ?? '') === '1');
            } elseif ($aktion === 'rufgruppe-schalten') {
                $meldung = Anlage::rufgruppeSchalten($_POST, true);
            } elseif ($aktion === 'rufgruppe-zulassen') {
                $meldung = Anlage::rufgruppeZulassen($_POST);
            } elseif ($aktion === 'rufgruppen-speichern') {
                $meldung = Anlage::rufgruppenSpeichern($_POST);
            } elseif ($vorgang) {
                $id = (string)($_POST['id'] ?? '');
                Kontaktliste::abgleichen();         // „Auf die Liste“ gilt vor dem, was gleich danach geklickt wurde
                Vorgaenge::leerZurueck($id);        // während der Bearbeitung als leer entfernt
                $halten = Sms::haltezeit($warten, ($aktion === 'vorgang-sofort' || ($aktion === 'vorgang-sms' && !empty($_POST['erledigt']))) && !empty($_POST['akte']));   // der Akteneintrag darf dauern, der Knopf steht danach noch da
                $ab = time() + $halten;
                $auftrag = '';
                // „Rückgängig“ für Erledigt und Papierkorb: gleiche Sekunden wie beim Senden (Praxis → Texte und Signatur, 0 = aus)
                $sekunden = method_exists($k, 'rueckSekunden') ? $k->rueckSekunden() : 0;
                $abKennung = '';
                $terminRueck = $linkRueck = null;
                // „Max Mustermann, Rezept“ für die Bestätigung – das nächste Anliegen steht dann schon da
                $werWas = static function (string $id) use ($k): string {
                    $v = Vorgaenge::eins($k, $id);
                    if ($v === null || isset($v['fehler'])) return 'Anliegen';
                    return Ansicht::anzeigename($v, Vorgaenge::patientNamen($k, [$v], false)[$id] ?? '') . ', ' . preg_replace('/^Homepage · /u', '', Vorgaenge::typText($v));
                };
                // Fertige Antwort: Empfänger, Text und Haken so hinterlegen, wie sie aus dem Feld gekommen wären (Akteneintrag, „Rückgängig“)
                $verschickt = static function (array $r, bool $erledigt) use (&$auftrag): void { $auftrag = $r['job']; $_POST['an'] = $r['an']; $_POST['text'] = $r['text']; if ($erledigt) $_POST['erledigt'] = '1'; };
                $gleich = $warten > 0 ? ' wird gleich verschickt' : ' wird verschickt';
                $meldung = match ($aktion) {
                    'vorgang-erledigt' => (function () use ($k, $id, $akteNebenbei, $sekunden, $werWas, &$abKennung) {
                        // „Zuordnen und erledigt“ am Akuttermin aus dem Telefonmenü: erst der Patient (nur aus dem Verzeichnis), dann erledigt
                        if (is_string($_POST['zuordnen'] ?? null) && $_POST['zuordnen'] !== '') {
                            if (!$k->recht('patienten')) throw new InvalidArgumentException('Zum Zuordnen fehlt Ihnen das Recht „Verzeichnis“.');
                            Vorgaenge::patientWaehlen($k, $id, $_POST['zuordnen']);
                        }
                        $wer = $werWas($id);
                        $abKennung = Vorgaenge::abschliessen($k, $id, 'erledigt', $sekunden);
                        return 'Erledigt: ' . $wer . '.' . (!empty($_POST['akte']) ? $akteNebenbei($id, '') : '');
                    })(),
                    'vorgang-sofort' => (function () use ($k, $id, $halten, $gleich, $werWas, $verschickt, $akteNebenbei) {
                        $wer = $werWas($id);
                        $r = Sofort::senden($k, $id, is_string($_POST['marke'] ?? null) ? $_POST['marke'] : '', $halten);
                        $verschickt($r, true);
                        return 'SMS' . $gleich . ', erledigt: ' . $wer . '.' . (!empty($_POST['akte']) ? $akteNebenbei($id, 'SMS an ' . $r['an'] . ': ' . $r['text']) : '');
                    })(),
                    'vorgang-karte' => (function () use ($k, $id, $warten, $gleich, $werWas, $verschickt) {
                        $wer = $werWas($id);
                        $r = Sofort::karte($k, $id, $warten, $_POST['fremd'] ?? '', $_POST['stimmt'] ?? '');
                        $verschickt($r, false);
                        return ($r['weg'] === 'mail' ? 'E-Mail' : 'SMS') . $gleich . ': Bitte mit der Karte kommen (' . $wer . '). Das Anliegen wartet bis ' . $r['wann'] . ' unter „Später“.';
                    })(),
                    'vorgang-termin' => (function () use ($k, $id, $warten, $gleich, $werWas, $verschickt) {
                        $wer = $werWas($id);
                        // Termin aus dem Kalender (Feld fassung): Tag und Uhrzeit kommen vom Server, nie aus dem Formular
                        $fest = isset($_POST['fassung']) ? Kalendertermin::fuerMail($k, $id, $_POST['fassung']) : null;
                        [$tag, $uhr] = $fest ?? [(string)($_POST['tag'] ?? ''), (string)($_POST['uhr'] ?? '')];
                        $r = Sofort::termin($k, $id, $tag, $uhr, $fest !== null || ($_POST['trotzdem'] ?? '') === '1', $warten, $_POST['fremd'] ?? '', $_POST['stimmt'] ?? '');
                        $verschickt($r, true);
                        return ($r['weg'] === 'mail' ? 'E-Mail' : 'SMS') . $gleich . ': ' . Sofort::terminText(...Sofort::terminLesen($tag, $uhr)) . '. Erledigt: ' . $wer . '.';
                    })(),
                    // Zeit am Anliegen angeklickt: Vergeben hat sie der Kalender. Geglaubt wird nur seiner Standdatei, nicht dem Formular
                    'vorgang-termin-vergeben' => (function () use ($k, $id, $sekunden, $werWas, &$terminRueck) {
                        Kalendertermin::einsammeln($k);
                        $st = Vorgaenge::stand($id);
                        $t = Kalendertermin::gilt($st) ?? throw new InvalidArgumentException('Vom Kalender ist kein Termin da. Bitte im Kalender nachsehen, ob die Zeit vergeben ist.');
                        if ($sekunden > 0 && $t['wer'] === ($k->name() ?: $k->benutzer())) $terminRueck = ['id' => $id, 'termin' => $t['termin'], 'rest' => $k->rueckRest($t['zeit'])];
                        $o = 'Termin ' . Kalendertermin::wann($t['beginn']) . ' vergeben. ';
                        if (Vorgaenge::ort($id) === 'erledigt') return $o . ($t['sms'] === 'wartet' ? 'SMS wird gleich verschickt. ' : '') . 'Erledigt: ' . $werWas($id) . '.';
                        return $o . (Kalendertermin::weiss($t) ? 'SMS wird gleich verschickt.' : 'Der Patient weiß es noch nicht.');
                    })(),
                    'vorgang-termin-zurueck' => (function () use ($k, $id) {
                        Kalendertermin::einsammeln($k);
                        $t = Vorgaenge::stand($id)['termin'];
                        if (($t['stand'] ?? '') !== 'zurueck') throw new InvalidArgumentException('Nicht sicher, ob der Termin zurückgenommen ist. Bitte im Kalender nachsehen.');
                        return 'Zurückgenommen. ' . Kalendertermin::wann($t['beginn']) . ' ist wieder frei, es ging keine SMS hinaus.' . (Vorgaenge::ort($id) === 'offen' ? ' Das Anliegen ist wieder offen.' : '');
                    })(),
                    // „Patient wählt selbst“: Den Link hat der Kalender verschickt; auch hier zählt nur seine Standdatei
                    'vorgang-link' => (function () use ($k, $id, $sekunden, &$linkRueck) {
                        Kalenderlink::einsammeln($k);
                        $st = Vorgaenge::stand($id, Vorgaenge::ort($id) ?? 'offen');
                        if (!Kalenderlink::unterwegs($st)) throw new InvalidArgumentException('Vom Kalender ist kein Terminlink da. Bitte dort nachsehen.');
                        $l = $st['link'];
                        if ($sekunden > 0 && $l['wer'] === ($k->name() ?: $k->benutzer())) $linkRueck = ['id' => $id, 'vorgang' => $l['vorgang'], 'rest' => $k->rueckRest($l['zeit'])];
                        return 'Der Terminlink wird gleich verschickt und gilt bis ' . Wiedervorlage::datumKurz($l['bis']) . (Wiedervorlage::spaeter($st) ? ' Das Anliegen liegt so lange unter „Später“.' : '');
                    })(),
                    'vorgang-link-zurueck' => (function () use ($k, $id) {
                        Kalenderlink::einsammeln($k);
                        $l = Vorgaenge::stand($id, Vorgaenge::ort($id) ?? 'offen')['link'];
                        if (($l['stand'] ?? '') === 'gebucht') throw new InvalidArgumentException('Der Patient hat gerade einen Termin gewählt.');
                        if (($l['stand'] ?? '') !== 'zurueck') throw new InvalidArgumentException('Nicht sicher, ob der Terminlink zurückgezogen ist. Bitte im Kalender nachsehen.');
                        return $l['sms'] === 'gesendet' ? 'Zurückgezogen. Der Link in der SMS gilt nicht mehr.' : 'Zurückgezogen. Es ging keine SMS hinaus.';
                    })(),
                    'vorgang-nicht' => (function () use ($k, $id, $warten, $gleich, $sekunden, $werWas, $verschickt, &$abKennung) {
                        $wer = $werWas($id);
                        if (($_POST['was'] ?? '') === 'sms') {
                            $r = Sofort::nichtErreicht($k, $id, $warten, $_POST['fremd'] ?? '', $_POST['stimmt'] ?? '');
                            $verschickt($r, false);
                            return 'SMS' . $gleich . ' (' . $wer . '). ' . $r['meldung'];
                        }
                        return $wer . ': ' . Vorgaenge::nichtErreicht($k, $id, (string)($_POST['was'] ?? ''), $sekunden, kennung: $abKennung);
                    })(),
                    'vorgang-kurz' => (function () use ($k, $id, $warten, $sekunden, $werWas, &$abKennung) {
                        $wer = $werWas($id);
                        $m = Kurzbogen::schicken($k, $id, preg_match('/^\d{1,9}$/D', (string)($_POST['bogen'] ?? '')) ? (int)$_POST['bogen'] : 0, $warten, $sekunden, $_POST['fremd'] ?? '', $abKennung, $_POST['stimmt'] ?? '');
                        return $m . ' (' . $wer . ')';
                    })(),
                    // Nummer oder Adresse nicht beim Patienten hinterlegt: der eine Text für alle; das Anliegen bleibt offen
                    'vorgang-neutral' => (function () use ($k, $id, $warten, $gleich, $werWas, $verschickt) {
                        $wer = $werWas($id);
                        $r = Sofort::neutral($k, $id, $warten, $_POST['fremd'] ?? '');
                        $verschickt($r, false);
                        return ($r['weg'] === 'mail' ? 'E-Mail' : 'SMS') . $gleich . ': Bitte rufen Sie uns an (' . $wer . ').';
                    })(),
                    'vorgang-selbst' => (function () use ($k, $id) { $an = ($_POST['an'] ?? '') === '1'; Vorgaenge::selbstAnrufen($k, $id, $an); return $an ? 'Das Anliegen steht jetzt oben unter „Meine Rückrufe“. Das Team sieht, dass Sie selbst anrufen.' : 'Die Frage liegt wieder offen bei Ihnen.'; })(),
                    'vorgang-abschluss-zurueck' => (function () use ($k, $id, $akteBleibt) {
                        $r = Vorgaenge::abschlussZurueck($k, $id, is_string($_POST['kennung'] ?? null) ? $_POST['kennung'] : '');
                        return ($r['schon'] ? 'Schon zurückgenommen.' : 'Zurückgenommen. Das Anliegen liegt wieder, wo es war.') . ($r['akte'] ? $akteBleibt : '') . ($r['sms'] ? ' Schon verschickte Nachrichten bleiben verschickt.' : '');
                    })(),
                    'vorgang-ruecksprache' => (function () use ($k, $id) {
                        $an = (string)($_POST['an'] ?? '');
                        $frage = trim((is_string($_POST['schnell'] ?? null) ? $_POST['schnell'] : '') . "\n" . (string)($_POST['frage'] ?? ''));   // angetippte Frage, dazu Geschriebenes
                        $wer = Vorgaenge::ruecksprache($k, $id, $an, $k->personen(), $frage);
                        Rueckfragen::zuletztMerken($k->benutzer(), $an);
                        return 'Frage an ' . $wer . ' geschickt.';
                    })(),
                    'vorgang-zurueck' => (function () use ($k, $id) {
                        $text = trim((string)($_POST['kurz'] ?? '') !== '' ? (string)$_POST['kurz'] : (string)($_POST['antwort'] ?? ''));
                        $v = Vorgaenge::eins($k, $id);
                        $an = Vorgaenge::zurueckschicken($k, $id, $text);
                        $wer = $v !== null && !isset($v['fehler']) ? Ansicht::anzeigename($v, Vorgaenge::patientNamen($k, [$v], false)[$id] ?? '') : 'diesem Anliegen';
                        return 'Antwort zu ' . $wer . ' an ' . $an . ' gesendet: „' . (mb_strlen($text) > 120 ? mb_substr($text, 0, 118) . ' …' : $text) . '“';
                    })(),
                    'vorgang-zurueck-weg' => (function () use ($k, $id) { Vorgaenge::antwortZurueck($k, $id); return 'Antwort zurückgenommen. Die Frage liegt wieder bei Ihnen.'; })(),
                    'vorgang-neu' => (function () use ($k, $darfPatienten, &$neueId) { $neueId = Vorgaenge::anlegen($k, ['nummer' => $darfPatienten ? ($_POST['nummer'] ?? '') : ''] + $_POST); return 'Anliegen aufgeschrieben. Es steht unter „Neu“.'; })(),
                    'vorgang-alle-uebernehmen' => (function () use ($k) { $n = Vorgaenge::alleUebernehmen($k, (string)($_POST['von'] ?? '')); return $n . ' Anliegen übernommen.'; })(),
                    'vorgang-offen' => (function () use ($k, $id) { $war = Vorgaenge::ort($id); Vorgaenge::verschieben($id, 'offen'); Kontaktliste::vor($id); Vorgaenge::tat($k, $id, $war === 'papierkorb' ? 'hat das Anliegen wiederhergestellt' : 'hat das Anliegen wieder geöffnet'); return 'Wieder offen.'; })(),
                    'vorgang-loeschen' => (function () use ($k, $id, $sekunden, $werWas, &$abKennung) {
                        // Endgültig nur mit dem Knopf, der so heißt: Doppelklick, zweiter PC oder eine neu geladene Seite löschen nie mehr als gedacht
                        if (Vorgaenge::ort($id) === 'papierkorb' && ($_POST['endgueltig'] ?? '') === '1') { Vorgaenge::loeschen($id); return 'Anliegen endgültig gelöscht.'; }
                        $wer = $werWas($id);
                        $abKennung = Vorgaenge::abschliessen($k, $id, 'papierkorb', $sekunden);
                        return 'In den Papierkorb gelegt: ' . $wer . '. ' . Vorgaenge::fristSatz('papierkorb', 'Dort bleibt es {frist}.', 'Dort bleibt es.');
                    })(),
                    'vorgang-sms' => (function () use ($k, $id, $warten, $halten, &$auftrag) { Sofort::hinweisPruefen($k, $id, Sms::handy((string)($_POST['an'] ?? '')), $_POST['fremd'] ?? ''); Sofort::freiPruefen($k, $id, Sms::handy((string)($_POST['an'] ?? '')), (string)($_POST['text'] ?? ''), $_POST); $auftrag = Vorgaenge::smsSenden($k, $id, (string)($_POST['an'] ?? ''), (string)($_POST['text'] ?? ''), $halten); return $warten > 0 ? 'SMS wird gleich verschickt.' : 'SMS wird verschickt (innerhalb einer Minute). Der Stand steht an der Karte.'; })(),
                    'vorgang-senden-zurueck' => (function () use ($k, $id, $akteBleibt) {
                        $r = Vorgaenge::zuruecknehmen($k, $id, is_string($_POST['kennung'] ?? null) ? $_POST['kennung'] : '');
                        return Sms::zurueckMeldung($r['art'], $r['schon']) . ($r['geoeffnet'] ? ' Das Anliegen ist wieder offen.' : '') . ($r['akte'] ? $akteBleibt : '');
                    })(),
                    'vorgang-uebernehmen' => (function () use ($k, $id) { Vorgaenge::uebernehmen($k, $id); return 'Übernommen. Das Anliegen steht jetzt unter „In Arbeit“.'; })(),
                    'vorgang-freigeben' => (function () use ($k, $id) { Vorgaenge::freigeben($id); Vorgaenge::tat($k, $id, 'hat das Anliegen zurück zu „Neu“ gelegt'); return 'Zurück zu „Neu“.'; })(),
                    'vorgang-dringend' => (function () use ($k, $id) { Vorgaenge::dringend($id, ($_POST['an'] ?? '') === '1'); Vorgaenge::tat($k, $id, ($_POST['an'] ?? '') === '1' ? 'hat das Anliegen als dringend markiert' : 'hat „Dringend“ aufgehoben'); return ($_POST['an'] ?? '') === '1' ? 'Als dringend markiert.' : 'Nicht mehr dringend.'; })(),
                    'vorgang-kommentar' => (function () use ($k, $id) { Vorgaenge::kommentieren($k, $id, (string)($_POST['text'] ?? '')); return 'Kommentar gespeichert.'; })(),
                    'vorgang-angaben' => (function () use ($k, $id) { Vorgaenge::handSetzen($k, $id, (string)($_POST['art'] ?? ''), (string)($_POST['name'] ?? '')); return 'Gespeichert.'; })(),
                    'vorgang-wv' => Wiedervorlage::setzen($k, $id, $_POST),
                    'vorgang-wv-weg' => (function () use ($k, $id) { Wiedervorlage::aufheben($k, $id); return 'Wiedervorlage aufgehoben.'; })(),
                    // Den Punkt selbst nimmt app.js von der Liste; hierher kommt, wer keine Patientenkarte hat oder das nicht konnte
                    'vorgang-liste-zurueck' => (function () use ($id) { $drauf = Kontaktliste::drauf(Vorgaenge::stand($id)); Kontaktliste::vor($id); return 'Zurückgeholt.' . ($drauf ? ' Der Punkt steht noch auf der Liste für den nächsten Kontakt, bitte dort abhaken oder löschen.' : ''); })(),
                    'vorgang-liste-bleibt' => (function () use ($id) { Kontaktliste::bleibt($id); return 'Das Anliegen wartet unter „Später“ auf den nächsten Kontakt.'; })(),
                    'vorgang-akte' => (function () use ($k, $id, $sekunden, $werWas, &$abKennung) {
                        Vorgaenge::einsammeln();
                        $v = Vorgaenge::eins($k, $id);
                        $war = (string)($v['ort'] ?? '');
                        if ($v === null || isset($v['fehler']) || !in_array($war, ['offen', 'erledigt'], true) || ($war === 'offen' && Vorgaenge::istSpam($id, $v['stand']))) throw new InvalidArgumentException('Anliegen nicht gefunden.');
                        if (is_string($_POST['nachgesehen'] ?? null)) Akte::nachgesehen($k, $id, false, $_POST['nachgesehen']);      // „Nein, erneut schreiben“
                        $ohne = (string)($_POST['ohne'] ?? '');
                        $gewaehlt = Vorgaenge::gewaehlt($k, $v);   // von Hand gewählter Patient: die Patientennummer entscheidet
                        if ($ohne !== '') {
                            // ohne Aufruf aus der Akte: Patient aus dem Telefonbuch, hier auf dem Server neu ermittelt
                            $d = $v['daten'];
                            $treffer = Verzeichnis::zumAnliegen($d, 8);
                            Akte::schreibenOhneAkte($k, tf_t2med($k), $id, $v, $treffer, $ohne, (string)($_POST['text'] ?? ''), Antworttexte::kuerzel(), null, $gewaehlt);
                        } else {
                            Akte::schreiben($k, tf_t2med($k), $id, $v, (string)($_POST['text'] ?? ''), Antworttexte::kuerzel(), null, $gewaehlt);
                        }
                        // ein Klick für beides (Wunsch des Nutzers 11.12.2026): Haken „Danach als erledigt markieren“, vorbelegt bei offenen Anliegen
                        if ($war === 'offen' && !empty($_POST['erledigt'])) { $wer = $werWas($id); $abKennung = Vorgaenge::abschliessen($k, $id, 'erledigt', $sekunden); return 'Akteneintrag in T2med geschrieben. Erledigt: ' . $wer . '.'; }
                        return 'Akteneintrag in T2med geschrieben.';
                    })(),
                    'vorgang-akte-da' => (function () use ($k, $id) { $da = ($_POST['wahl'] ?? '') !== 'nein'; Akte::nachgesehen($k, $id, $da, (string)($_POST['stand'] ?? '')); return $da ? 'Vermerkt: Der Eintrag steht in T2med.' : 'Vermerkt: Der Eintrag steht nicht in T2med. Zum Schreiben bitte die Akte in T2med öffnen.'; })(),
                    'akte-vergessen' => (function () use ($k) { Akte::vergessen($k); return 'Patient aus T2med vergessen.'; })(),
                    'vorgang-patient' => (function () use ($k, $id) {
                        $wer = Vorgaenge::patientWaehlen($k, $id, (string)($_POST['nummer'] ?? ''));
                        return $wer !== '' ? 'Patient gewählt: ' . $wer . '.' : 'Wahl des Patienten aufgehoben.';
                    })(),
                    // Rückrufnummer beim zugeordneten Patienten speichern: der Patient kommt nie aus dem Formular, nur aus Wahl oder eindeutiger Zuordnung
                    'vorgang-nummer' => (function () use ($k, $id) {
                        $v = Vorgaenge::eins($k, $id);
                        if ($v === null || isset($v['fehler'])) throw new InvalidArgumentException('Das Anliegen gibt es nicht mehr.');
                        $p = Vorgaenge::gewaehlt($k, $v) ?? Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'];
                        if (!Verzeichnis::nummerMelden($v, $p, $k->name(), is_string($_POST['bisher'] ?? null) ? $_POST['bisher'] : '')) throw new InvalidArgumentException('Die Nummer steht schon beim Patienten oder es ist kein Patient zugeordnet.');
                        return 'Die Nummer wird beim Patienten gespeichert.';
                    })(),
                    // Absenderadresse einer E-Mail beim Patienten speichern: Patient und Adresse kommen vom Server, aus dem Formular nur die bisherige (für „ersetzen“)
                    'vorgang-email' => (function () use ($k, $id) {
                        $v = Vorgaenge::eins($k, $id);
                        if ($v === null || isset($v['fehler'])) throw new InvalidArgumentException('Das Anliegen gibt es nicht mehr.');
                        $selbst = Vorgaenge::gewaehlt($k, $v);
                        Verzeichnis::mailMelden($v, $selbst ?? Verzeichnis::zuordnen(Verzeichnis::zumAnliegen((array)$v['daten']))['p'], $selbst !== null, is_string($_POST['bisher'] ?? null) ? $_POST['bisher'] : '', $k->name());
                        return 'Adresse beim Patienten gespeichert.';
                    })(),
                    'vorgang-zusammen' => (function () use ($k, $id) {
                        // „Hat aufgelegt“ geht immer in das andere Anliegen, egal von welchem der beiden aus geklickt wurde
                        $anderes = (string)($_POST['ziel'] ?? '');
                        [$auf, $ziel] = Vorgaenge::herkunft($id) === 'aufgelegt' ? [$id, $anderes] : [$anderes, $id];
                        Vorgaenge::zusammenlegen($auf, $ziel, $k);
                        $_GET['id'] = $ziel;
                        $st = Vorgaenge::stand($ziel);
                        $_GET['bereich'] = Wiedervorlage::spaeter($st) ? 'spaeter' : Vorgaenge::reiter($st);
                        return 'Zusammengelegt. Die Anrufe stehen jetzt bei diesem Anliegen.';
                    })(),
                    'vorgang-ki' => (function () use ($k, $id) { return Ki::zusammenfassen($k, $id) !== null ? 'KI-Zusammenfassung steht beim Anliegen.' : 'Die KI-Zusammenfassung kommt nach. ' . Ki::folgt($k, 'ki', $id); })(),
                    'vorgang-ki-text' => (function () use ($k, $id) { return Ki::inText($k, $id) !== null ? 'Der KI-Text steht bei den Aufnahmen.' : 'Der KI-Text kommt nach. ' . Ki::folgt($k, 'kitext', $id); })(),
                    'vorgang-ki-antwort' => (function () use ($k, $id) { $r = Ki::vorschlagen($k, $id); if ($r === null) return 'Die Vorschläge kommen nach. ' . Ki::folgt($k, 'kisms', $id); $n = count($r); return $n . ($n === 1 ? ' Vorschlag steht' : ' Vorschläge stehen') . ' über dem Antwortfeld.'; })(),
                    // E-Mail-Anliegen: Antwort als E-Mail (nie SMS), Anhänge in den Posteingang von Dokumente, Spam einordnen
                    'vorgang-mail' => (function () use ($k, $id, $warten, &$auftrag) {
                        // Die Antwort an den Absender geht an den, der geschrieben hat; an eine andere gewählte Adresse (Heim beim Patienten eingetragen) nur, wenn es dastand
                        if (is_string($_POST['an'] ?? null) && strcasecmp(trim($_POST['an']), (string)(Vorgaenge::eins($k, $id)['daten']['email'] ?? '')) !== 0) Sofort::hinweisPruefen($k, $id, trim($_POST['an']), $_POST['fremd'] ?? '');
                        Sofort::freiPruefen($k, $id, trim(is_string($_POST['an'] ?? null) && trim($_POST['an']) !== '' ? $_POST['an'] : (string)(Vorgaenge::eins($k, $id)['daten']['email'] ?? '')), (string)($_POST['text'] ?? ''), $_POST);
                        $auftrag = Vorgaenge::mailSenden($k, $id, (string)($_POST['text'] ?? ''), trim((string)($k->praxis()['name'] ?? '')), is_string($_POST['von'] ?? null) ? $_POST['von'] : null, is_string($_POST['an'] ?? null) ? $_POST['an'] : null, $warten); return $warten > 0 ? 'E-Mail wird gleich verschickt.' : 'E-Mail wird verschickt (innerhalb einer Minute).'; })(),
                    // KIM: auf ein KIM-Anliegen nur an den Absender, sonst an den festen Eintrag, von dem es kam (Dokumente verschickt); erledigt wird hier gleich mit, damit ein zweites Absenden nichts mehr tut
                    'vorgang-kim' => (function () use ($k, $id, $warten, &$auftrag) {
                        $wort = static fn(string $f): string => is_string($_POST[$f] ?? null) ? $_POST[$f] : '';
                        $job = $wort('auftrag');
                        if (!Vorgaenge::kimSenden($k, $id, $wort('text'), $job, (int)($_POST['stand'] ?? 0), $warten, $wort('anhaenge'),
                            Vorgaenge::herkunft($id) === 'kim' ? [] : ['betreff' => $wort('betreff'), 'an' => $wort('kim_an'), 'rid' => (int)$wort('kim_rid')])) return 'Diese Antwort wurde schon aufgegeben, sie geht nicht noch einmal hinaus.';
                        $auftrag = $job;
                        if (!empty($_POST['erledigt'])) Vorgaenge::erledigen($k, $id, $job);
                        return ($warten > 0 ? 'KIM-Nachricht wird gleich verschickt.' : 'KIM-Nachricht wird verschickt (innerhalb einer Minute).') . (!empty($_POST['erledigt']) ? ' Anliegen als erledigt markiert.' : '');
                    })(),
                    'vorgang-kim-gesehen' => (function () use ($id) { Vorgaenge::kimGesehen($id); return 'Als gesehen vermerkt.'; })(),
                    'vorgang-kim-t2med' => (function () use ($k, $id, $sekunden, $warten, &$abKennung) { $abKennung = Vorgaenge::kimT2med($k, $id, $sekunden, $warten); return 'T2med holt die Nachricht beim nächsten Abruf. Anliegen erledigt.'; })(),
                    'vorgang-kim-zurueck' => (function () use ($k, $id) { Vorgaenge::kimT2medZurueck($k, $id); return 'Zurückgenommen. Das Anliegen ist wieder offen.'; })(),
                    'vorgang-dokumente' => (function () use ($k, $id) {
                        $v = Vorgaenge::eins($k, $id) ?? throw new InvalidArgumentException('Anliegen nicht gefunden.');
                        $p = Vorgaenge::gewaehlt($k, $v);
                        if ($p === null) { $zp = Verzeichnis::zuordnen(Verzeichnis::zumAnliegen($v['daten'], 8))['p']; $p = $zp !== null && ($zp['sicher'] ?? false) ? $zp : null; }
                        Vorgaenge::nachDokumente($k, $id, $p);
                        return 'Die E-Mail liegt jetzt in Dokumente unter „E-Mails“ und wird dort weiter bearbeitet.';
                    })(),
                    'vorgang-anhaenge' => (function () use ($k, $id) {
                        $v = Vorgaenge::eins($k, $id) ?? throw new InvalidArgumentException('Anliegen nicht gefunden.');
                        // Patient wie am Anliegen zugeordnet: von Hand gewählt, sonst der sichere Treffer im Patientenverzeichnis – auf dem Server neu ermittelt
                        $p = Vorgaenge::gewaehlt($k, $v);
                        if ($p === null) { $zp = Verzeichnis::zuordnen(Verzeichnis::zumAnliegen($v['daten'], 8))['p']; $p = $zp !== null && ($zp['sicher'] ?? false) ? $zp : null; }
                        $n = Vorgaenge::anhaengeUebernehmen($k, $id, $p);
                        Vorgaenge::tat($k, $id, 'hat die Anhänge in den Posteingang gegeben');
                        return $n . ($n === 1 ? ' Anhang geht' : ' Anhänge gehen') . ' in den Posteingang von Dokumente' . ($p !== null ? ' (Patient: ' . trim((string)($p['vorname'] ?? '') . ' ' . (string)($p['nachname'] ?? '')) . ')' : ' (ohne Patient)') . '.';
                    })(),
                    'vorgang-zustell-gesehen' => (function () use ($id) { Vorgaenge::zustellfehlerGesehen($id); return 'Als gesehen vermerkt.'; })(),
                    'vorgang-spam' => (function () use ($k, $id) { $an = ($_POST['an'] ?? '') === '1'; Vorgaenge::spamSetzen($id, $an); Vorgaenge::tat($k, $id, $an ? 'hat die E-Mail als Spam eingeordnet' : 'hat die E-Mail als „Kein Spam“ eingeordnet'); return $an ? 'Als Spam eingeordnet. Die Nachricht liegt jetzt unter „Spam“.' : 'Kein Spam: Die Nachricht steht jetzt unter „Neu“.'; })(),
                    default => (function () use ($k, $id) { Vorgaenge::anliegenAbhaken($k, $id, (int)($_POST['nr'] ?? -1), ($_POST['an'] ?? '') === '1'); Vorgaenge::tat($k, $id, (($_POST['an'] ?? '') === '1' ? 'hat Teil ' : 'hat den Haken entfernt bei Teil ') . ((int)($_POST['nr'] ?? 0) + 1) . (($_POST['an'] ?? '') === '1' ? ' abgehakt' : '')); return 'Gespeichert.'; })(),
                };
                // Wohin danach: Übernommenes bleibt offen stehen, Neues und Zurückgenommenes öffnet sich; sonst folgt das nächste Anliegen (unten).
                if (in_array($aktion, ['vorgang-uebernehmen', 'vorgang-alle-uebernehmen'], true)) $_GET['bereich'] = 'bearbeitung';
                if (in_array($aktion, ['vorgang-freigeben', 'vorgang-neu'], true)) $_GET['bereich'] = 'neu';
                if ($aktion === 'vorgang-zurueck-weg') $_GET['bereich'] = 'ruecksprache';
                if ($aktion === 'vorgang-neu') { $_GET['id'] = (string)$neueId; unset($_GET['neu']); }
                if ($aktion === 'vorgang-alle-uebernehmen') unset($_GET['id']);
                if ($aktion === 'vorgang-zurueck') $rueckgaengig = $id;
                if (in_array($aktion, ['vorgang-senden-zurueck', 'vorgang-abschluss-zurueck', 'vorgang-liste-zurueck', 'vorgang-termin-zurueck', 'vorgang-link-zurueck', 'vorgang-kim-zurueck'], true) || ($aktion === 'vorgang-termin-vergeben' && Vorgaenge::ort($id) !== 'erledigt') || ($aktion === 'vorgang-link' && !Wiedervorlage::spaeter(Vorgaenge::stand($id)))) { $_GET['id'] = $id; unset($_GET['bereich']); }   // zurück zum Anliegen in seinem Reiter
                if ($aktion === 'vorgang-mail' && !empty($_POST['erledigt'])) { Vorgaenge::erledigen($k, $id, $auftrag); $meldung .= ' Anliegen als erledigt markiert.'; }
                if ($aktion === 'vorgang-sms' && !empty($_POST['erledigt'])) {
                    Vorgaenge::erledigen($k, $id, $auftrag);
                    $meldung .= ' Anliegen als erledigt markiert.';
                    if (!empty($_POST['akte'])) $meldung .= $akteNebenbei($id, 'SMS an ' . trim((string)($_POST['an'] ?? '')) . ': ' . trim((string)($_POST['text'] ?? '')));
                }
                if ($abKennung !== '') $abschluss = ['id' => $id, 'kennung' => $abKennung, 'rest' => $sekunden];
                if ($auftrag !== '' && $warten > 0) $gesendet = ['job' => $auftrag, 'zeit' => time(), 'ab' => $ab, 'id' => $id] + $eingaben();
            } elseif ($aktion === 'whisper-einrichten') {
                Anlage::speichern($neu, $k);
                $cfg = $neu;
                Anlage::auftrag('whisper-einrichten');
                $meldung = 'Whisper wird geladen (' . (($neu['kienzlefon']['whisper_genau'] ?? false) ? 'etwa 5 GB' : 'etwa 2 GB') . ', je nach Leitung 10 bis 60 Minuten). Der Stand steht hier.';
            } elseif ($aktion === 'ohne-whisper') {
                if (!($cfg['kienzlefon']['aktiv'] ?? false) && !empty($_POST['an'])) throw new InvalidArgumentException('Erst das Sprachmenü einschalten.');
                Anlage::ohneWhisperSetzen(!empty($_POST['an']));
                $meldung = !empty($_POST['an']) ? 'Anliegen werden jetzt ohne Whisper nur als Aufnahme angenommen. Text gibt es über „Mit KI in Text umwandeln“ am Anliegen.'
                    : (Anlage::whisperBereit() ? 'Anliegen werden wieder mit Whisper in Text umgewandelt.' : 'Aufnahme ohne Whisper ausgeschaltet. Anrufer landen wieder in der Warteschlange.');
            } elseif ($aktion === 'whisper-entfernen') {
                Anlage::auftrag('whisper-entfernen');
                $meldung = 'Whisper wird entfernt.';
            } elseif ($aktion === 'ki-speichern') {
                $meldung = Ki::speichern($k, $_POST);
            } elseif ($aktion === 'live-speichern') {
                $meldung = Live::speichern($k, $_POST);
                if (Live::laden()['an'] && ($cfg['kienzlefon']['aktiv'] ?? false) && Anlage::ttsBereit()) {
                    try { Anlage::auftrag('erzeugen'); $meldung .= ' Die Ansagen des Gesprächs werden jetzt erzeugt (einige Minuten); danach meldet sich die KI.'; }
                    catch (InvalidArgumentException) { $meldung .= ' Ein Auftrag läuft noch; bitte danach „Ansagen erzeugen“ wählen.'; }
                }
            } elseif ($aktion === 'einfach-speichern' || $aktion === 'akut-speichern') {
                $r = Anlage::speichern($neu, $k);
                $cfg = $neu;
                $meldung = 'Gespeichert.';
                if (($neu['kienzlefon']['aktiv'] ?? false) && Einfach::einstellungen($neu)['an'] && Anlage::ttsBereit()) {
                    try { Anlage::auftrag('erzeugen'); $meldung .= ' Die Ansagen werden jetzt neu erzeugt (einige Minuten).'; }
                    catch (InvalidArgumentException) { $meldung .= ' Ein Auftrag läuft noch; bitte danach „Ansagen erzeugen“ wählen.'; }
                }
                if (!($r['laeuft'] ?? false)) $meldung .= ' Hinweis: Die Telefonanlage läuft gerade nicht.';
            } elseif ($aktion === 'sprachmenue-texte') {
                $meldung = Anlage::sprachmenueSchreiben($_POST, $k);
            } elseif ($aktion === 'wartemusik') {
                $meldung = Anlage::wartemusikWaehlen($cfg, (string)($_POST['wahl'] ?? ''), $k);
                $cfg = Anlage::laden();
            } elseif (in_array($aktion, ['piper-einrichten', 'piper-entfernen', 'kokoro-einrichten', 'kokoro-entfernen', 'ansagen-erzeugen'], true)) {
                Anlage::auftrag($aktion === 'ansagen-erzeugen' ? 'erzeugen' : $aktion, !empty($_POST['alle']));
                $meldung = ['piper-einrichten' => 'Piper wird geladen (etwa 200 MB, einige Minuten). Der Stand steht hier.',
                    'piper-entfernen' => 'Piper wird entfernt.', 'kokoro-einrichten' => 'Kokoro wird geladen (mehrere GB, kann lange dauern). Der Stand steht hier.',
                    'kokoro-entfernen' => 'Kokoro wird entfernt.', 'ansagen-erzeugen' => 'Ansagen werden erzeugt. Der Stand steht hier.'][$aktion];
            } elseif ($aktion === 'firmware-link') {
                Anlage::firmwareLink((string)($_POST['url'] ?? ''), (string)($_POST['modell'] ?? ''));
                $meldung = 'Die Firmware wird geladen (einige Minuten). Der Stand steht hier.';
            } elseif ($aktion === 'firmware-pruefen') {
                Anlage::auftrag('firmware-pruefen');
                $meldung = 'Praxisherz sucht nach neuer Firmware. Ergebnis nach dem Neuladen der Seite.';
            } elseif ($aktion === 'telefon-neu') {
                // vorher die Einstellungsdateien neu schreiben: inzwischen erkanntes Modell oder über einen Link geladene Firmware kommen sonst nicht an
                try { Anlage::anwenden($k, $cfg); } catch (RuntimeException) {}
                $meldung = Anlage::telefoneNeu($cfg, (string)($_POST['nummer'] ?? ''), ($_POST['neustart'] ?? '1') !== '0');
            } elseif ($aktion === 'prov-erlauben') {
                $meldung = Anlage::provErlaubenFuer($cfg, (string)($_POST['nummer'] ?? ''));
            } elseif ($aktion === 'prov-schliessen') {
                Anlage::provSchliessen();
                $meldung = 'Beendet. Eingerichtete Telefone laufen weiter.';
            } elseif ($aktion === 'kanaele-beenden') {
                if ($rel !== '/anlage') throw new InvalidArgumentException('Nur auf der Seite „Zustand der Anlage“.');
                $meldung = Anlage::kanaeleBeenden();
            } elseif ($aktion === 'leitung-verbinden') {
                $meldung = Anlage::leitungVerbinden($cfg, (string)($_POST['id'] ?? ''));
            } elseif ($aktion === 'verzeichnis-speichern') {
                Verzeichnis::einstellungenSpeichern(['anrufername' => $_POST['anrufername'] ?? '']);
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'anrufakte-speichern') {
                Verzeichnis::einstellungenSpeichern(['anrufakte' => $_POST['anrufakte'] ?? '']);
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'ausfall-speichern') {
                Stoerung::einstellungSpeichern($_POST);
                $meldung = 'Gespeichert.';
            } elseif ($aktion === 'ausfall-probe') {
                Stoerung::probe($k);
                $meldung = 'Die Probe ist unterwegs. Sie kommt in etwa einer Minute an.';
            } elseif ($aktion === 'firmware-loeschen') {
                Anlage::firmwareLoeschen((string)($_POST['modell'] ?? ''), $k);
                $meldung = 'Firmware gelöscht. Die Telefone dieses Modells bekommen keine Firmware-Adresse mehr.';
            } elseif ($aktion === 'zugang-zeigen') {
                // Heikle Anzeige: Passwort eines Telefons nur nach frischer Bestätigung (Passwort+OTP oder Passkey). Nach der Bestätigung
                // öffnet sich dasselbe Telefon mit den Zugangsdaten wieder (Wunsch des Nutzers 21.12.2026), über ?tel=&zugang=.
                $nr = (string)($_POST['nummer'] ?? '');
                $zurueck = $base . '/einstellungen?b=telefone' . (preg_match('/^[0-9]{2,8}$/D', $nr) ? '&tel=' . rawurlencode($nr) . '&zugang=' . rawurlencode($nr) : '');
                if (!$k->frischBestaetigt(900)) { header('Location: ' . $k->bestaetigenAdresse($zurueck), true, 303); exit; }
                $zugang = $zugangLaden($nr);
            } else {
                $r = Anlage::speichern($neu, $k);
                $stimmeAlt = ($cfg['kienzlefon']['google']['stimme'] ?? '') . '|' . ($cfg['kienzlefon']['google']['tempo'] ?? '');
                $einrichten = Anlage::provNachAenderung($cfg, $neu);
                $cfg = $neu;
                $stimmeNeu = $aktion === 'sprachmenue-speichern' && $stimmeAlt !== ($neu['kienzlefon']['google']['stimme'] ?? '') . '|' . ($neu['kienzlefon']['google']['tempo'] ?? '');
                $meldung = match ($aktion) {
                    'leitung-loeschen' => 'Leitung gelöscht.', 'nebenstellen-anlegen' => 'Telefone angelegt. Die Zugangsdaten stehen beim Telefon unter „Technik“.',
                    'klingeln-speichern' => ($neu['kienzlefon']['klingeln']['art'] === 'nacheinander' ? 'Gespeichert. Die Telefone klingeln jetzt nacheinander in der eingestellten Reihenfolge.' : 'Gespeichert. Alle Telefone klingeln jetzt gleichzeitig.'),
                    'annehmen-probe' => 'Das Telefon hat abgenommen. „Annehmen“ gibt es jetzt auch am PC.', 'annehmen-aus' => '„Annehmen“ am PC ist aus.',
                    'nebenstelle-loeschen' => 'Telefon gelöscht.', 'pc-selbst-weg' => 'Rechner entfernt.', 'prov-schluessel-neu' => 'Neuer Schlüssel vergeben. Die Adresse für die Telefone hat sich geändert.', 'passwort-neu' => $einrichten ? 'Neues Passwort vergeben.' : 'Neues Passwort vergeben. Das Telefon bitte neu einrichten.',
                    default => 'Gespeichert.',
                } . ($einrichten ? ' Einrichten ist jetzt ' . Anlage::PROV_MINUTEN . ' Minuten erlaubt: Bitte das Telefon neu starten (Stecker ziehen und wieder einstecken).' : '')
                  . (($r['neustart'] ?? false) ? ' Die Anlage startet neu, sobald kein Gespräch mehr läuft.' : '')
                  . (!($r['laeuft'] ?? false) ? ' Hinweis: Die Telefonanlage läuft gerade nicht; die Einstellungen gelten beim nächsten Start.' : '');
                // Rückruf aus der Warteschlange: Ansagen gleich sprechen lassen (nur Fehlendes und Geändertes)
                if ($aktion === 'rueckruf-anbieten' && $neu['warteschlange']['rueckruf']['an'] && ($neu['kienzlefon']['aktiv'] ?? false) && Anlage::ttsBereit()) {
                    try { Anlage::auftrag('erzeugen'); } catch (InvalidArgumentException | RuntimeException) { $meldung .= ' Gerade läuft noch ein anderer Auftrag; bitte danach noch einmal speichern.'; }
                }
                // Andere Google-Stimme oder anderes Tempo: Ansagen von selbst neu erzeugen, wenn Google sie spricht.
                if ($stimmeNeu && ($neu['kienzlefon']['aktiv'] ?? false) && (($neu['kienzlefon']['tts'] ?? '') === 'google' || Anlage::googleErsatz()) && Anlage::ttsBereit()) {
                    try { Anlage::auftrag('erzeugen', true); $meldung .= ' Die Ansagen werden mit der neuen Stimme erzeugt.'; } catch (InvalidArgumentException | RuntimeException) {}
                }
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fehler = $e->getMessage();
        }
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    if ($rel === '/einstellungen' && in_array((string)($_GET['b'] ?? ''), ['sprachmenue', 'aufnahme', 'firmware'], true) && in_array(Anlage::auftragStatus()['stand'] ?? '', ['laeuft', 'wartet'], true)) header('Refresh: 5');
    // Knöpfe im Seitenkopf: auf jeder Seite dieselben (docs/MODUL-GESTALTUNG.md).
    Ansicht::$sprachmenue = $darfSprachmenue && (bool)($cfg['kienzlefon']['aktiv'] ?? false);
    Ansicht::$anrufe = $darfAnrufe;
    Ansicht::$startseite = $startseite;
    Ansicht::$rufgruppen = $darfRufgruppen && (bool)($cfg['kienzlefon']['rufgruppen'] ?? false);
    Ansicht::$vorgaenge = $darfVorgaenge ? (int)(Vorgaenge::anzahl()['neu'] ?? 0) : ($darfRuecksprache ? Vorgaenge::meine($k->benutzer())['ruecksprache'] : null);
    Ansicht::$einstellungen = $darfNebenstellen;
    Ansicht::$anliegen = $darfVorgaenge;
    Ansicht::$anlage = $darfStatus || $darfNebenstellen || $admin;
    // Einstellungen: Bereich aus der Adresse (?b=…), sonst der Bereich der gerade ausgeführten Aktion.
    $b = (string)($_GET['b'] ?? '');
    if (!preg_match('/^[a-z0-9-]{1,40}$/D', $b)) $b = '';
    $b = Ansicht::bereichVon($b, is_string($_GET['t'] ?? null) ? $_GET['t'] : '');
    if ($b === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') $b = Ansicht::BEREICH_ZUR_AKTION[(string)($_POST['aktion'] ?? '')] ?? '';
    if ($rel === '/einstellungen' && isset($_GET['leitung'])) $b = 'leitungen';
    if ($rel === '/einstellungen' && isset($_GET['tel'])) $b = 'telefone';
    if ($rel === '/einstellungen' && $b === '') $b = $admin ? 'uebersicht' : 'telefone';
    // Zustand der Anlage: Seiten, die Leitungen und Telefone einzeln zeigen, fragen fast frisch; Seiten mit der Leiste nehmen die Live-Auskunft, alle
    // anderen (nur Marke am Knopf „Zustand“) die letzte gemeinsame. Nach jeder Änderung an der Anlage ist beides verworfen.
    $genau = $rel === '/anlage' || ($rel === '/einstellungen' && in_array($b, ['uebersicht', 'leitungen', 'telefone'], true)) || ($rel === '/' && !$startseite);
    $status = $genau ? Anlage::status(Anlage::STATUS_GENAU) : (in_array($rel, Ansicht::MIT_LEISTE, true) ? Anrufe::leiste($k, $cfg) : Anlage::statusGleich());
    Ansicht::$bereich = $b;
    Ansicht::$cfg = $cfg;
    Ansicht::$laeuft = (bool)($status['laeuft'] ?? false);
    Ansicht::$admin = $admin;
    Ansicht::$status = $status;
    if ($admin && in_array($rel, ['/einstellungen', '/anlage', '/rufgruppen', '/sprachmenue', '/rueckfragen'], true)) {
        try { Ansicht::$stoerungen = Ansicht::stoerungen($cfg, ['status' => $status, 'sms' => $k->nachrichtenBereit()['sms'], 'fax' => tf_fax_bereit()]); } catch (Throwable) {}
    }
    $nameVon = static function (string $nr) use ($cfg): string {
        foreach ($cfg['nebenstellen'] ?? [] as $n) if ((string)$n['nummer'] === $nr && trim((string)$n['name']) !== '') return $nr . ' ' . $n['name'];
        return $nr;
    };
    if ($rel === '/sms') {
        $akte = Akte::aktuell($k);
        // Ohne Aufruf aus T2med: Patient aus dem Telefonbuch (Patientenwahl der Basis, ?nr=<Patientennummer>) liefert seine Handynummern.
        $nr = is_string($_GET['nr'] ?? null) ? (string)$_GET['nr'] : '';
        $buch = $akte === null && $darfPatienten && $nr !== '' ? Verzeichnis::nachPatientennummer($nr) : null;
        $zuletzt = array_map(fn($e) => $e + ['stand' => $k->nachricht($e['job'])], Sms::liste($k));
        $zurueck = $fehler === null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['aktion'] ?? '') === 'sms-zurueck';   // Text und Nummer stehen danach wieder im Feld
        $inhalt = Ansicht::sms(['patient' => $akte['patient'] ?? null, 'buch' => $buch, 'wahl' => $akte === null && $darfPatienten, 'nr' => preg_match('/^[0-9]{1,12}$/D', $nr) ? $nr : '', 'bereit' => $k->nachrichtenBereit()['sms'], 'praxis' => $k->praxis(), 'texte' => Antworttexte::liste('sms'), 'gesendet' => $zuletzt,
            'text' => $fehler !== null || $zurueck ? (string)($_POST['text'] ?? '') : '', 'an' => $fehler !== null || $zurueck ? (string)($_POST['an_frei'] ?? '') : '', 'an_wahl' => $fehler !== null || $zurueck ? (string)($_POST['an'] ?? '') : '', 'eintrag' => $buch ?? ($akte !== null ? Sms::eintrag($k) : null),
            'senden' => $gesendet !== null ? ['rest' => Sms::knopfRest($k, $gesendet)] + $gesendet : null, 'csrf' => $k->csrf()], $meldung, $fehler);
    } elseif ($rel === '/rueckfragen') {
        $inhalt = Ansicht::rueckfragen(['kuerzel' => Antworttexte::kuerzel(), 'aerzte' => Vorgaenge::aerzte($k->personen()), 'admin' => $admin, 'ohne_akte' => Akte::ohneAkteAn($k), 'gdt' => Akte::gdt($k), 'patient_merken' => Akte::merken()], $k->csrf(), $meldung, $fehler);
    } elseif ($rel === '/statistik') {
        $zeitraum = isset(Statistik::ZEITRAUM[(string)($_GET['zeitraum'] ?? '')]) ? (string)$_GET['zeitraum'] : 'woche';
        $inhalt = StatistikAnsicht::statistik(Statistik::auswerten($zeitraum), $zeitraum);
    } elseif ($rel === '/anrufe') {
        $stand = Anrufe::standGemerkt($k, $cfg);
        $mein = Anrufe::meinTelefon($k, $cfg);
        Anrufer::lauf($k);
        $inhalt = Ansicht::anrufe($stand, ['anrufer' => Anrufer::liste($k), 'csrf' => $k->csrf(), 'waehlen' => $darfWaehlen, 'mein' => $mein, 'mein_name' => $nameVon($mein), 'status' => $status, 'schlange' => $schlangeVon($stand, $mein), 'darf_schlange' => $darfSchlange,
            'cfg' => $cfg, 'platz' => $k->arbeitsplatz(), 'platz_telefon' => Anrufe::platzTelefon($k, $cfg)], $meldung, $fehler);
    } elseif ($rel === '/rufgruppen') {
        try {
            $daten = Anlage::rufgruppenLesen();
        } catch (RuntimeException $e) {
            $daten = ['bereit' => false];
            $fehler ??= $e->getMessage();
        }
        $inhalt = Ansicht::rufgruppen($daten + ['klingeln' => Anlage::klingeln($cfg), 'folgen' => Anrufe::folgenWunsch($k->benutzer()), 'mein' => Anrufe::meinTelefon($k, $cfg)], $k->csrf(), $admin, $meldung, $fehler);
    } elseif ($startseite && in_array($rel, ['/', '/vorgaenge'], true)) {
        $nurRs = !$darfVorgaenge;
        $bereich = isset(Vorgaenge::BEREICHE[(string)($_GET['bereich'] ?? '')]) ? (string)$_GET['bereich'] : ($nurRs ? 'ruecksprache' : 'neu');
        // Hat die Aktion das Anliegen abgeschlossen oder weitergegeben? Dann folgt das nächste der Liste.
        $getan = $fehler === null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? (string)($_POST['aktion'] ?? '') : '';
        $abgeschlossen = in_array($getan, ['vorgang-sofort', 'vorgang-kurz', 'vorgang-karte', 'vorgang-termin', 'vorgang-nicht', 'vorgang-erledigt', 'vorgang-loeschen', 'vorgang-zurueck', 'vorgang-ruecksprache', 'vorgang-wv', 'vorgang-liste-bleibt', 'vorgang-spam', 'vorgang-dokumente', 'vorgang-offen', 'vorgang-kim-t2med'], true)
            || (in_array($getan, ['vorgang-sms', 'vorgang-mail', 'vorgang-kim', 'vorgang-akte'], true) && !empty($_POST['erledigt']))
            || ($getan === 'vorgang-termin-vergeben' && Vorgaenge::ort((string)($_POST['id'] ?? '')) === 'erledigt')
            || ($getan === 'vorgang-link' && Vorgaenge::ort((string)($_POST['id'] ?? '')) === 'offen' && Wiedervorlage::spaeter(Vorgaenge::stand((string)$_POST['id'])));
        $gid = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
        $inzwischen = $hinweisOben = '';
        $warLeer = false;
        // Rückmeldungen aus Aufgaben (abgehakte Wiedervorlagen) und – bei einem Verweis ?id= ohne Bereich (z. B. aus Aufgaben) – den passenden Reiter wählen
        Gerade::abgleichen();       // beendete Rückrufe zuerst: „Nicht erreicht“ steht dann gleich am Anliegen
        if ($darfVorgaenge) {
            try { Wiedervorlage::melden(); } catch (Throwable) {}
            Anrufer::lauf($k);
            if ($gid !== '' && ($ort = Vorgaenge::ort($gid)) !== null) {
                $gst = Vorgaenge::stand($gid, $ort);
                $dort = $ort !== 'offen' ? $ort : (Vorgaenge::istSpam($gid, $gst) ? 'spam' : (Wiedervorlage::spaeter($gst) ? 'spaeter' : Vorgaenge::reiter($gst)));
                // Das verlangte Anliegen steht inzwischen woanders (z. B. von einer Kollegin erledigt): es selbst zeigen, nie still ein anderes
                if (isset($_GET['bereich']) && !$abgeschlossen && $dort !== $bereich) {
                    $ichBin = $k->benutzer();
                    $e = $gst['erledigt'];
                    $wannE = $e !== null ? ' (' . Ansicht::wann((int)($e['zeit'] ?? 0)) . ')' : '';
                    $inzwischen = match ($dort) {
                        'erledigt' => ($gst['liste']['stand'] ?? '') === 'erledigt' && $e !== null ? 'Dieses Anliegen wurde über die Liste für den nächsten Kontakt erledigt' . $wannE . '.' : ($gst['selbst'] !== null || $e === null ? 'Dieses Anliegen hat sich inzwischen erledigt.' : (($e['von'] ?? '') === $ichBin ? 'Dieses Anliegen haben Sie schon erledigt' : 'Dieses Anliegen hat ' . (string)($e['name'] ?? '') . ' inzwischen erledigt') . $wannE . '.'),
                        'papierkorb' => 'Dieses Anliegen liegt inzwischen im Papierkorb.',
                        'ruecksprache' => ($gst['rs']['von'] ?? '') === $ichBin ? '' : 'Dieses Anliegen liegt inzwischen beim Arzt.',
                        'bearbeitung' => $gst['bearbeiter'] === $ichBin ? '' : 'Dieses Anliegen bearbeitet inzwischen ' . $gst['name'] . '.',
                        default => '',
                    };
                    if ($inzwischen !== '' && $meldung !== null) $meldung .= ' ' . $inzwischen;   // auch dort, wo gerade geklickt wurde
                }
                if (!isset($_GET['bereich']) || !$abgeschlossen) $bereich = $dort;
            } elseif ($gid !== '' && !$abgeschlossen) $hinweisOben = ($warLeer = Vorgaenge::warLeer($gid)) ? 'Die Aufnahme war leer, das Anliegen wurde entfernt.' : 'Dieses Anliegen gibt es nicht mehr.';
        }
        if ($nurRs) $bereich = 'ruecksprache';
        $marke = tf_marke($k, $bereich);      // vor dem Lesen: Änderungen dazwischen kommen mit der nächsten Abfrage
        try {
            $liste = tf_liste($k, $bereich, $nurRs && !$admin);
        } catch (RuntimeException $e) {
            $liste = [];
            $fehler ??= $e->getMessage();
        }
        $auswahl = null;
        $akte = $darfVorgaenge ? Akte::aktuell($k) : null;
        foreach ($liste as $v) if ($v['id'] === (string)($_GET['id'] ?? '')) $auswahl = $v;
        // Nach dem Aufruf „Akteneintrag aus Telefon“: das offene Anliegen dieses Patienten wählen.
        if ($auswahl === null && $akte !== null && isset($_GET['akte'])) foreach ($liste as $v) if ($auswahl === null && !isset($v['fehler']) && Akte::passtZu($v, $akte['patient'], Vorgaenge::gewaehlt($k, $v))) $auswahl = $v;
        // Ohne Wahl steht am PC das erste Anliegen rechts; am Handy bleibt die Liste stehen, und eine Antwort gilt dann noch nicht als gesehen.
        $gewollt = $auswahl !== null;
        // Nach „Erledigt“ (oder Löschen, Antworten, Wiedervorlage …) öffnet sich das nächste Anliegen der Liste, auch am Handy (Wunsch des Nutzers
        // 21.12.2026); eine Antwort des Arztes gilt dadurch nicht als gesehen.
        $naechstes = !$gewollt && $abgeschlossen;
        if ($nurRs && !$gewollt && !$abgeschlossen && $gid !== '') $hinweisOben = 'Diese Frage ist schon beantwortet oder liegt nicht mehr bei Ihnen.' . ($liste ? ' Hier stehen die übrigen.' : '');
        // Patient des Tabs wird nur, wer angeklickt ist: Klick auf das Anliegen (Seite mit ?id=), auf „Diesen wählen“ oder selbst aufgeschrieben – nie das
        // beim Öffnen vorgewählte, das nächste nach „Erledigt“ oder nach einem anderen Knopf am Anliegen.
        $angeklickt = $gewollt && $fehler === null && ((string)$auswahl['id'] === $gid || $getan === 'vorgang-neu')
            && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' || $getan === 'vorgang-neu' || ($getan === 'vorgang-patient' && (string)($_POST['nummer'] ?? '') !== ''));
        if ($naechstes) foreach ($liste as $v) if ($v['id'] === (string)($_POST['naechstes'] ?? '')) $auswahl = $v;
        if (!$warLeer) $auswahl ??= $liste[0] ?? null;      // sonst stünde unbemerkt ein anderer Patient da
        if ($gewollt) Vorgaenge::antwortGesehen($k->benutzer(), (string)$auswahl['id']);
        if ($gewollt && $darfVorgaenge) Vorgaenge::kurzGesehen((string)$auswahl['id']);
        $stand = [];
        foreach (Vorgaenge::smsListe() as $vid => $jobs) {
            $letzte = is_array($jobs) ? end($jobs) : null;
            if (is_array($letzte)) $stand[(string)$vid] = $k->nachricht((string)($letzte['job'] ?? '')) + ['zeit' => (int)($letzte['zeit'] ?? 0)];
        }
        $mein = $darfWaehlen || $darfAnrufe || $darfSchlange ? Anrufe::meinTelefon($k, $cfg) : '';
        $standLive = $darfAnrufe || ($darfSchlange && $mein !== '') ? Anrufe::standGemerkt($k, $cfg) : [];
        $patienten = null;
        if ($darfPatienten && $auswahl !== null && !isset($auswahl['fehler'])) {
            $d = $auswahl['daten'];
            $patienten = Verzeichnis::zumAnliegen($d);
        }
        // von Hand gewählter Patient (Regeln: docs/MODUL-GESTALTUNG.md „Patient wählen“)
        $gewaehlt = $auswahl !== null && !isset($auswahl['fehler']) && ($darfPatienten || $darfVorgaenge) ? Vorgaenge::gewaehlt($k, $auswahl) : null;
        // Leeres Handyfeld im Patientenverzeichnis füllen, wenn dieselbe Nummer dort schon als Telefonnummer steht; jede andere trägt nur ein Klick ein
        if ($darfVorgaenge && $auswahl !== null && !isset($auswahl['fehler']) && ($auswahl['ort'] ?? '') === 'offen') {
            $zu = $gewaehlt ?? (($zp = Verzeichnis::zuordnen((array)$patienten)['p']) !== null && ($zp['sicher'] ?? false) ? $zp : null);
            try { if (Verzeichnis::handyUebernehmen($auswahl, $zu)) $meldung ??= 'Die Telefonnummer des Patienten steht im Verzeichnis jetzt auch als Handynummer.'; } catch (Throwable) {}
        }
        // Akteneintrag ohne Aufruf aus der Akte: nur mit Einstellung, Anmeldung der Basis und eindeutigem (oder gewähltem) Patienten im Telefonbuch
        $ohneAkte = $akte === null && $darfVorgaenge && ($patienten || $gewaehlt !== null) && $auswahl !== null && (Akte::gdt($k) || Akte::ohneAkteAn($k))
            ? Akte::ohneAkteTreffer($auswahl, (array)$patienten, $gewaehlt) : null;
        $nummerVor = is_string($_GET['waehlen'] ?? null) && preg_match('/^\+?[0-9]{3,20}$/D', $_GET['waehlen']) ? $_GET['waehlen'] : '';
        // „+“ im Spaltenkopf: Anliegen selbst aufschreiben; läuft am eigenen Telefon gerade ein Gespräch, stehen Nummer und passende Patienten bereit
        $aufschreiben = null;
        if ($darfVorgaenge && isset($_GET['neu'])) {
            $partner = '';
            foreach ((array)($standLive['telefone'] ?? []) as $t) if ($mein !== '' && $t['nummer'] === $mein && $t['art'] !== 'aus' && strlen((string)Anrufe::nummerNormal((string)$t['partner'])) >= 5) $partner = (string)$t['partner'];
            $aufschreiben = ['partner' => $partner, 'treffer' => $partner !== '' && $darfPatienten ? Verzeichnis::passende([$partner], '', '', '', 5) : [], 'suche' => $darfPatienten, 'werte' => $fehler !== null ? $_POST : []];
        }
        $hier = '?' . http_build_query(['bereich' => $bereich] + ($gewollt || ($naechstes && $auswahl !== null) ? ['id' => (string)$auswahl['id']] : []) + ($nummerVor !== '' ? ['waehlen' => $nummerVor] : []));
        $vielleicht = $darfVorgaenge && $auswahl !== null && !isset($auswahl['fehler']) ? Anrufer::vielleicht($k, $auswahl) : [];
        $namen = tf_namen($k, $liste, $darfPatienten, $darfVorgaenge);
        // Hier abgeschlossen, der Punkt für den nächsten Kontakt steht aber noch da: die Seite nimmt ihn still von der Liste (app.js)
        $uebrig = $darfVorgaenge ? Kontaktliste::uebrig() : [];
        // Eigenes angeklicktes Anliegen gleich für die anderen anzeigen („Anna hat es offen“); app.js hält es am Leben, sonst verfällt es
        if ($angeklickt && $darfVorgaenge && ($auswahl['ort'] ?? '') === 'offen') Gerade::offen($k, (string)$auswahl['id']);
        // Wer nur Fragen beantwortet, sieht am Reiter die Zahl der eigenen Liste (wie /vorgaenge/live), nicht die aller Ärzte
        $inhalt = Ansicht::start($liste, $bereich, $nurRs && !$admin ? ['ruecksprache' => count($liste)] + Vorgaenge::anzahl() : Vorgaenge::anzahl(), $auswahl, ['csrf' => $k->csrf(), 'hier' => $hier, 'ich' => $k->benutzer(), 'admin' => $admin, 'ruecksprache' => $darfRuecksprache,
            // Vorbelegung des Wählfelds aus einem anderen Modul (z. B. „Absender anrufen“ in Dokumente): nur eine Nummer, gewählt wird erst auf Knopfdruck.
            'nummer_vor' => $nummerVor,
            'waehlen' => $darfWaehlen, 'mein' => $mein, 'mein_name' => $nameVon($mein), 'inzwischen' => $inzwischen, 'hinweis_oben' => $hinweisOben,
            'marke' => $marke, 'gerade' => Gerade::anzeige($k->benutzer()), 'rueckrufe' => $darfRuecksprache ? tf_rueckrufe($k) : [], 'abschluss' => $abschluss, 'termin_rueck' => $terminRueck ?? null, 'link_rueck' => $linkRueck ?? null, 'kalender' => $darfVorgaenge ? Kalendertermin::pfad($k) : '', 'kasten' => $darfVorgaenge && $auswahl !== null ? Kalendertermin::kasten($k, $auswahl) : null, 'misslungen' => (string)$fehler, 'zuletzt_arzt' => Rueckfragen::zuletzt($k->benutzer()),
            'fertig' => $darfVorgaenge && $auswahl !== null ? Sofort::angebote($k, $auswahl) : [],
            'senden' => $gesendet !== null ? ['rest' => Sms::knopfRest($k, $gesendet)] + $gesendet : null, 'entwurf' => $getan === 'vorgang-senden-zurueck' || ($fehler !== null && in_array($_POST['aktion'] ?? '', ['vorgang-sms', 'vorgang-mail', 'vorgang-kim'], true)) ? ['id' => (string)($_POST['id'] ?? '')] + $eingaben() : null,
            'meldung_ort' => $getan === 'vorgang-zurueck' || $gesendet !== null || $abschluss !== null || ($terminRueck ?? $linkRueck ?? null) !== null ? 'oben' : ($getan === 'vorgang-alle-uebernehmen' ? 'liste' : ($naechstes && $auswahl !== null ? 'danach' : '')), 'offen' => $gewollt || $naechstes, 'selbst' => $naechstes, 'angeklickt' => $angeklickt, 'status' => $status, 'aufschreiben' => $aufschreiben,
            'abwesend' => Rueckfragen::abwesend(), 'verwaist' => $darfVorgaenge ? Vorgaenge::verwaist($k->benutzer()) : [], 'rueckgaengig' => $rueckgaengig, 'kurz' => Rueckfragen::kurz(),
            'anrufe' => $darfAnrufe, 'stand' => $darfAnrufe ? $standLive : [], 'schlange' => $schlangeVon($standLive, $mein), 'darf_schlange' => $darfSchlange, 'cfg' => $cfg, 'platz' => $k->arbeitsplatz(), 'platz_telefon' => Anrufe::platzTelefon($k, $cfg), 'nur_ruecksprache' => $nurRs, 'suche' => mb_substr((string)($_GET['suche'] ?? ''), 0, 100),
            'wv' => $darfVorgaenge && $auswahl !== null && ($auswahl['ort'] ?? '') === 'offen' && !isset($auswahl['fehler']) ? ['vorschlaege' => Wiedervorlage::vorschlaege($k), 'plaetze' => Wiedervorlage::plaetze(),
                'wahl' => Wiedervorlage::wahl($k->benutzer()), 'ich' => $k->benutzer(), 'personen' => $k->personen()] : null,
            'aerzte' => $darfVorgaenge ? Vorgaenge::aerzte($k->personen(), $k->benutzer()) : [], 'verzeichnis' => $darfPatienten && Verzeichnis::stand()['anzahl'] > 0,
            'akte' => $akte !== null ? ['patient' => $akte['patient'], 'bis' => (int)$akte['bis']] : ($darfVorgaenge ? ($ohneAkte !== null ? ['ohne' => $ohneAkte] : []) : null), 'akte_neu' => isset($_GET['akte']),
            'ich_name' => $k->name() ?: $k->benutzer(), 'gewaehlt' => $gewaehlt,
            // sicher zugeordneter Patient aus dem Telefonbuch (für den Namen in der SMS, wenn das Anliegen keinen lesbaren Namen hat)
            // (dieselbe Regel wie beim Senden: sonst gälte seine Nummer im SMS-Feld als nicht hinterlegt und an den fertigen Antworten als hinterlegt)
            'zugeordnet' => $auswahl !== null && ($darfPatienten || $darfVorgaenge) ? Sofort::patient($k, $auswahl) : null, 'namen' => $namen, 'vielleicht' => $vielleicht, 'uebrig' => $uebrig, 'darf_waehlen_patient' => $darfVorgaenge && $darfPatienten,
            'sms' => ['bereit' => $k->nachrichtenBereit()['sms'], 'mail_bereit' => $k->nachrichtenBereit()['mail'], 'mail_konten' => method_exists($k, 'mailKonten') ? $k->mailKonten() : [],
                'mail_von' => $auswahl !== null && !isset($auswahl['fehler']) ? Vorgaenge::mailAbsender($k, $auswahl)[0] : '', 'praxis' => trim((string)($k->praxis()['name'] ?? '')), 'praxis_daten' => $k->praxis(), 'stand' => $stand]]
            + ($darfPatienten ? ['patienten' => $patienten ?? []] : []), $meldung, $fehler);
    } elseif ($rel === '/sprachmenue') {
        try {
            $daten = Anlage::sprachmenueLesen();
        } catch (RuntimeException $e) {
            $daten = ['bereit' => false];
            $fehler ??= $e->getMessage();
        }
        if ($meldung === null && isset($_GET['hochgeladen'])) $meldung = 'Eigene Wartemusik eingerichtet und eingeschaltet.';
        EinstAnsicht::$zeitenZentral = $k->verbindung('zeiten') !== null;
        $inhalt = EinstAnsicht::sprachmenue($daten, $k->csrf(), $meldung, $fehler, (string)($cfg['kienzlefon']['wartemusik'] ?? 'klingelzeichen'));
    } elseif ($rel === '/einstellungen') {
        // Rückweg nach der Bestätigung aus „Zugang und Webmenü“: nur Admin, nur mit frischer Bestätigung, nur ein vorhandenes Telefon.
        $zNr = (string)($_GET['zugang'] ?? '');
        if ($zugang === null && $admin && preg_match('/^[0-9]{2,8}$/D', $zNr) && $k->frischBestaetigt(900)
            && in_array($zNr, array_map(fn($n) => (string)$n['nummer'], $cfg['nebenstellen']), true)) {
            try { $zugang = $zugangLaden($zNr); } catch (RuntimeException $e) { $fehler ??= $e->getMessage(); }
        }
        $leitung = $admin && preg_match('/^[a-z0-9]{1,12}$/D', (string)($_GET['leitung'] ?? '')) ? (string)$_GET['leitung'] : null;
        $server = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) ?: 'Adresse des Servers';
        $tv = $k->verbindung('t2med') ?? [];
        Ansicht::$t2med = ['eingerichtet' => trim((string)($tv['base_url'] ?? '')) !== '', 'ohne_schluessel' => trim((string)($tv['base_url'] ?? '')) !== '' && trim((string)($tv['api_key'] ?? '')) === ''];
        $inhalt = EinstAnsicht::einstellungen($cfg, $status, $k->csrf(), $admin, $leitung, $zugang, (string)$server, $meldung, $fehler);
    } else {
        $kanaele = $admin && $rel === '/anlage' && ($status['laeuft'] ?? false) ? Anlage::kanaele() : null;
        $inhalt = Ansicht::uebersicht($cfg, $status, $darfNebenstellen, tf_fax_bereit(), $meldung, $fehler, $rel === '/anlage' ? '/anlage' : '/', $kanaele, $k->csrf());
    }
    echo $k->rahmen('Telefon', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base)]);
} catch (Throwable $e) {
    error_log('telefon: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Die Telefon-Seite ist gerade nicht erreichbar.';
}
