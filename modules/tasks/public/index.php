<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Aufgaben“ (ID tasks) (nginx → php-fpm als ph-tasks). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle, Rechte und die Personenliste als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTasks\{AblaufAnsicht, Ablaeufe, AndereModule, Ansicht, Auftraege, Aufgaben, Bestellung, Dienstplan, Einteilung, Geraete, Muster, Notizen, Praxistage, Speicher, Uebernahme, Vorrat};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = tk_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

function tk_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, tk_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung. */
function tk_weiter(string $ziel, string $ok = '', string $fehler = ''): never {
    $fehler = mb_substr($fehler, 0, 300);
    [$ziel, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    // Fehlertext nur mit Unterschrift der Sitzung anzeigen, damit fremde Links keine Meldungen in die Seite schreiben.
    $q = array_filter(['ok' => $ok, 'fehler' => $fehler, 's' => $fehler !== '' ? tk_zeichen($fehler) : '']);
    $ziel = rtrim(preg_replace('/([?&])(ok|fehler|s)=[^&]*&?/', '$1', $ziel) ?? $ziel, '?&');
    $ort = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '') . ($anker !== '' && $fehler === '' ? '#' . $anker : '');
    $GLOBALS['tk_ort'] = $ort;   // für die Seitentests: PHP auf der Kommandozeile merkt sich keine Kopfzeilen
    header('Location: ' . $ort, true, 303);
    exit;
}

try {
    $k = tk_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['listen' => $k->recht('listen'), 'geraete' => $k->recht('geraete'), 'bestellen' => $k->recht('bestellen'), 'vorrat' => $k->recht('vorrat')];
    $r['abhaken'] = $k->recht('abhaken') || $r['listen'] || $r['geraete'] || $r['bestellen'] || $r['vorrat'];
    if (!$r['abhaken']) $k->verweigern();
    $wer = ['login' => $k->benutzer(), 'name' => $k->name() !== '' ? $k->name() : $k->benutzer()];
    if ($wer['login'] === '') $k->verweigern();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$login = $wer['login'];
    // Tage, an denen die Praxis zu ist: dort gibt es keine Aufgaben (schreibt nur bei Änderung)
    Praxistage::abgleich($k->verbindung('zeiten'));
    // PC dieses Browsers (Arbeitsplatz der Basis): ist ihm ein Bereich zugeordnet, gilt er für die angemeldete Person ohne eigene Wahl.
    // Bereiche führt die Basis (Einrichtung → Arbeitsplätze, core_api 14): erst die bisherigen melden (die Basis übernimmt sie einmal), dann ihre Liste
    // übernehmen. Der Bereich des PCs ist nur noch ein Vorschlag auf der Startseite.
    Aufgaben::bereicheMelden((string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''));
    $bereiche = method_exists($k, 'bereiche') ? $k->bereiche() : null;
    $basisBereiche = $bereiche !== null && $bereiche['uebernommen'];
    if ($basisBereiche) Aufgaben::bereicheUebernehmen($bereiche['liste']);
    Ansicht::$bereicheBasis = $basisBereiche;
    // Zuständigkeiten führt ebenso die Basis (seit beta.502): erst die bisherigen Funktionen melden, dann ihre Liste übernehmen.
    Aufgaben::funktionenMelden((string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''));
    $zust = method_exists($k, 'zustaendigkeiten') ? $k->zustaendigkeiten() : null;
    if (Ansicht::$funktionenBasis = $zust !== null && $zust['uebernommen']) Aufgaben::funktionenUebernehmen($zust['liste']);
    Einteilung::pcSetzen($wer['login'], method_exists($k, 'arbeitsplatz') ? $k->arbeitsplatz() : null, $basisBereiche);
    // Arbeitsplätze für den Dienstplan des Moduls Personal bereitlegen (schreibt nur bei Änderung; ohne das Modul geschieht nichts).
    Dienstplan::melden();
    AndereModule::melden();
    if (str_starts_with($rel, '/bestellung')) Bestellung::festeNachziehen();   // Lieferanten aus Praxis → Verzeichnis der Basis
    Ansicht::$name = $wer['name'];
    Ansicht::$etikettDrucker = method_exists($k, 'etikett') && ($k->druckerRollen()['etikett'] ?? '') !== '';
    Ansicht::$etikettName = method_exists($k, 'amDrucker') ? str_replace(' auf', '', $k->amDrucker('etikett')) : '';
    Ansicht::$etikett = method_exists($k, 'etikett') ? $k->etikett() : ['breite' => 62, 'hoehe' => 29, 'dpi' => 203, 'name' => '62x29'];
    // Eigene Adresse für QR-Codes auf Etiketten: nur der geprüfte Servername.
    $eigeneAdresse = static function () use (&$base): string {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:[0-9]{1,5})?$/D', $host)) throw new InvalidArgumentException('Servername unbekannt.');
        return 'https://' . $host . $base;
    };
    $personen = $k->personen();
    $gruppen = [];
    Uebernahme::$personen = $personen;
    foreach ($personen as $p) if ($p['login'] === $wer['login']) $gruppen = $p['gruppen'];
    $rueck = method_exists($k, 'rueckSekunden') ? $k->rueckSekunden() : 0;       // „Rückgängig“ nach dem Abhaken eines Auftrags (Praxis → Texte und Signatur)
    // Schreibende Anfragen nur von dieser Seite (zusätzlich zur CSRF-Marke).
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        // Für die Morgenübersicht auf der Startseite der Basis (docs/MODUL-SCHNITTSTELLE.md); nur lesend.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($methode !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
        Vorrat::automatik();   // nur wenn eingeschaltet: Ablaufendes mit Bestellartikel einmal auf die Bestellliste
        Aufgaben::taeglich();
        Ablaeufe::aufraeumen();   // die Startseite fragt minütlich: abgeschlossene Durchgänge mit Patientennummer verschwinden so auch ohne Aufruf des Moduls
        if ($r['listen'] && Aufgaben::meldeAdressen() && method_exists($k, 'nachrichtGemerkt')) Ansicht::$melden = $k->nachrichtGemerkt(Speicher::$data . '/melden-letzte.json');
        $antwort = ['hinweise' => Ansicht::hinweise($gruppen)];
        // Morgenübersicht: eigener Arbeitsplatz (ohne Dienstplan des Moduls Personal kennt ihn nur dieses Modul) und offene Aufgaben Abwesender
        $pv = Aufgaben::platzVon($wer['login']);
        $platz = array_column(Aufgaben::plaetze(), 'name', 'id')[$pv['platz']] ?? '';
        if ($platz !== '') $antwort['arbeitsplatz'] = ['platz' => $platz, 'text' => ['wahl' => 'heute selbst gewählt', 'dienst' => 'laut Dienstplan', 'plan' => 'laut Wochenplan', 'pc' => 'laut PC'][$pv['quelle']] ?? ''];
        if ($r['abhaken'] && ($u = Uebernahme::melden($personen, $base . '/'))) $antwort['uebernehmen'] = $u;
        if ($r['abhaken']) $antwort['auftraege'] = Auftraege::melden($wer, $personen, $base, $k->csrf(), $rueck);
        // Karte „Team heute“ der Startseite: nur auf Nachfrage und nur für die Praxisleitung (Recht „listen“).
        if (($_GET['team'] ?? '') === '1' && $r['listen']) $antwort['team'] = Ansicht::teamKacheln($personen);
        echo json_encode($antwort, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ---- Geräteakte: PDF hochladen (roh per fetch, nie als Formular), öffnen, Etikett ------------------------------------
    $json = static function (array $d, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    if ($rel === '/auftrag') {
        // Auftrag oder Nachricht direkt auf der Startseite der Basis (core.js): schreiben, abhaken bzw. gelesen, zurücknehmen. Der Wortlaut steht nur im Körper.
        // Körper JSON {art: neu, text, an, bis} | {art: erledigt|zurueck, id}; die Marke kommt aus dem Feld „auftraege“ der Hinweis-Antwort.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || $k->csrf() === '' || !hash_equals(Auftraege::marke($k->csrf()), (string)($_SERVER['HTTP_X_PRAXISHERZ_AUFTRAG'] ?? ''))) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        if (!is_array($in)) $json(['error' => 'Ungültige Anfrage.'], 400);
        try {
            $id = (int)($in['id'] ?? 0);
            $text = match ($in['art'] ?? '') {
                'neu' => Auftraege::anlegen($in, $wer, $personen) ? ($in['an'] === 'alle' ? 'Nachricht verschickt.' : 'Auftrag verschickt.') : '',
                'erledigt' => Auftraege::erledigen($id, $wer, $personen),
                'zurueck' => (static function () use ($id, $wer, $rueck): string { Auftraege::zurueck($id, $wer, $rueck + 10); return 'Zurückgenommen.'; })(),
                default => throw new InvalidArgumentException('Ungültige Anfrage.'),
            };
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true, 'text' => $text, 'auftraege' => Auftraege::melden($wer, $personen, $base, $k->csrf(), $rueck)]);
    }
    if ($rel === '/geraete/hochladen') {
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['geraete']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > Geraete::DOK_MAX) $json(['error' => 'Die Datei ist zu groß (höchstens 7 MB).'], 413);
        $roh = (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, Geraete::DOK_MAX + 1);
        try {
            $name = rawurldecode((string)($_SERVER['HTTP_X_TASKS_DATEI'] ?? ''));
            Geraete::dokumentSpeichern((int)($_GET['geraet'] ?? 0), mb_check_encoding($name, 'UTF-8') ? $name : '', $roh, $wer);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 422);
        }
        $json(['ok' => true]);
    }
    if (preg_match('#^/geraete/(dokument|etikett)/([0-9]{1,9})$#D', $rel, $m)) {
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        header('Cache-Control: no-store');
        if ($m[1] === 'dokument') {
            $d = Geraete::dokument((int)$m[2]);
            if (!$d) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }
            header('Content-Type: application/pdf');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
            header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9 ._-]/', '_', $d['titel']) . '.pdf"');
            header('Content-Length: ' . filesize($d['pfad']));
            readfile($d['pfad']);
            exit;
        }
        $g = Geraete::geraet((int)$m[2]);
        if (!$g) { http_response_code(404); echo 'Gerät nicht gefunden.'; exit; }
        // Adresse der Geräteakte für den QR-Code: nur der eigene, geprüfte Servername.
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:[0-9]{1,5})?$/D', $host)) { http_response_code(400); echo 'Servername unbekannt.'; exit; }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::etikett($g, 'https://' . $host . $base . '/geraete?geraet=' . (int)$g['id'], (string)($k->praxis()['name'] ?? ''));
        exit;
    }

    if ($rel === '/bestellung/scan') {
        // Warteliste der Scans bei „Leer melden“ (tasks.js): je Scan eine Anfrage, der Browser nimmt währenddessen weitere Scans an.
        // Körper JSON: {code} = Scan melden (nie doppelt, sondern mit Frage), {artikel, ja: true} = Antwort „mehr bestellen“,
        // {code, artikel, merken: true} = unbekannten Strichcode beim Artikel hinterlegen und melden (Recht „bestellen“).
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        if (!is_array($in)) $json(['error' => 'Ungültige Anfrage.'], 400);
        try {
            if (($in['ja'] ?? false) === true) $json(Bestellung::nachbestellen((int)($in['artikel'] ?? 0), $wer));
            $code = is_string($in['code'] ?? null) ? $in['code'] : '';
            if (($in['merken'] ?? false) === true) {   // unbekannter Strichcode: beim gewählten Artikel hinterlegen, danach melden wie jeder Scan
                if (!$r['bestellen']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
                // Derselbe Code zweimal gescannt und beim ersten schon gemerkt: nichts mehr zu merken, nur melden.
                if (Bestellung::unbekannterCode($code) !== '') try {
                    Bestellung::codeMerken((int)($in['artikel'] ?? 0), $code);
                } catch (InvalidArgumentException $e) {
                    $json(['stand' => 'unbekannt', 'text' => $e->getMessage(), 'waehlen' => true]);
                }
            }
            $erg = Bestellung::scanMelden($code, $wer);
            if ($erg['stand'] === 'unbekannt') $erg += ['waehlen' => $r['bestellen']];
            if ($erg['stand'] === 'unbekannt' && !$r['bestellen']) $erg['text'] .= ' Bitte die Person fragen, die bestellt.';
            $json($erg);
        } catch (InvalidArgumentException $e) {
            $json(['stand' => 'fehler', 'text' => $e->getMessage()]);
        }
    }

    if ($rel === '/raster/speichern') {
        // Wochenraster (tasks.js): nach jedem Ziehen das ganze Raster eines Arbeitsplatzes. Körper JSON {platz, zeilen: [[Aufgabe, Wochentag, Zeitfenster], …]}.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['listen']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 200000), true);
        if (!is_array($in) || !is_array($in['zeilen'] ?? null) || count($in['zeilen']) > 3500) $json(['error' => 'Ungültige Anfrage.'], 400);
        try {
            Einteilung::speichern((int)($in['platz'] ?? 0), $in['zeilen']);
        } catch (InvalidArgumentException $e) {
            $json(['error' => $e->getMessage()], 400);
        }
        $json(['ok' => true]);
    }

    if ($rel === '/vorrat/lesen') {
        // „Packung scannen“ im Formular „Artikel hinzufügen“ (tasks.js): liest den Code und liefert Ablaufdatum und Charge zum Eintragen.
        // Körper JSON {code, artikel}; schreibt nichts.
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$r['vorrat']) $json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode((string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, 4096), true);
        if (!is_array($in)) $json(['error' => 'Ungültige Anfrage.'], 400);
        $json(Vorrat::packungLesen($in['code'] ?? '', (int)($in['artikel'] ?? 0)));
    }

    if ($rel === '/etikett.css') {
        // Seitengröße für den Browserdruck auf Etiketten: die unter Einrichtung → Drucker eingestellte Größe.
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: no-store');
        echo Ansicht::etikettCss(Ansicht::$etikett);
        exit;
    }
    if ($rel === '/bestellung/druck' || $rel === '/bestellung/etiketten') {
        // Bestellliste und QR-Etiketten zum Drucken: eigene Seiten ohne Rahmen, nur lesend, nur für Bestellende.
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        if (!$r['bestellen']) $k->verweigern();
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        if ($rel === '/bestellung/druck') { echo Ansicht::bestellDruck((int)($_GET['lieferant'] ?? 0), (string)($k->praxis()['name'] ?? '')); exit; }
        // Adresse im QR-Code: nur der eigene, geprüfte Servername (wie beim Geräte-Etikett).
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:[0-9]{1,5})?$/D', $host)) { http_response_code(400); echo 'Servername unbekannt.'; exit; }
        $lief = (int)($_GET['lieferant'] ?? 0);
        $nur = (int)($_GET['artikel'] ?? 0);
        $liste = array_values(array_filter(Bestellung::artikel($lief), fn($a) => $nur === 0 || (int)$a['id'] === $nur));
        echo Ansicht::bestellEtiketten($liste, 'https://' . $host . $base . '/bestellung', in_array($_GET['format'] ?? '', ['rolle', 'gross'], true) ? (string)$_GET['format'] : 'bogen');
        exit;
    }

    if ($rel === '/vorrat/druck') {
        // Prüfliste eines Lagerorts zum Ausdrucken: eigene Seite ohne Rahmen, nur lesend.
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::vorratDruck((int)($_GET['ort'] ?? 0), (string)($k->praxis()['name'] ?? ''));
        exit;
    }

    if ($rel === '/druck') {
        // Listen zum Ausdrucken: eigene Seite ohne Rahmen, nur lesend.
        if ($methode !== 'GET') { http_response_code(405); echo 'Nur GET.'; exit; }
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::druck((string)($k->praxis()['name'] ?? ''));
        exit;
    }

    if ($rel === '') $rel = '/';
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (!$r[Ansicht::SEITEN[$rel][3]]) $k->verweigern();

    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $aktion = (string)($_POST['aktion'] ?? '');
        $hier = (string)($_SERVER['REQUEST_URI'] ?? $base . '/');
        $hier = str_starts_with($hier, $base . '/') ? $hier : $base . '/';
        $id = (int)($_POST['id'] ?? 0);
        $seite = $base . $rel;   // aktuelle Seite ohne Parameter
        $logins = array_column($personen, 'login');
        try {
            $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
            // Abläufe: abarbeiten dürfen die Zuständigen (Arbeitsplatz heute oder Funktion), pflegen nur mit Recht „listen“.
            $ablauf = static function () use ($wer, $gruppen, $r): array {
                $a = Ablaeufe::ablauf((int)($_POST['ablauf'] ?? $_POST['id'] ?? 0)) ?? throw new InvalidArgumentException('Diesen Ablauf gibt es nicht mehr.');
                if (!Ablaeufe::fuer($a, Aufgaben::platzVon($wer['login'])['platz'], Aufgaben::funktionenVon($wer['login'], $gruppen), $r['listen'])) throw new InvalidArgumentException('Für diesen Ablauf sind Sie nicht eingetragen.');
                return $a;
            };
            $lauf = is_string($_POST['lauf'] ?? null) && preg_match(Ablaeufe::SCHLUESSEL, $_POST['lauf']) ? $_POST['lauf'] : '';
            switch ($aktion) {
                case 'ablauf-schritt':
                    $a = $ablauf();
                    $sid = (int)($_POST['schritt'] ?? 0);
                    $zu = $base . '/ablaeufe?' . http_build_query(['ablauf' => (int)$a['id'], 'lauf' => $lauf]);
                    try {
                        $erg = Ablaeufe::erledigen($a, $lauf, $sid, $_POST, $wer);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($zu . '&schritt=' . $sid, '', $e->getMessage());
                    }
                    tk_weiter($zu . ($erg['naechster'] ? '&schritt=' . $erg['naechster'] : ''), $erg['fertig'] ? 'ab-fertig' : 'ab-erledigt');
                case 'ablauf-starten':      // „bei Bedarf“; die Patientennummer steht nur im Körper der Anfrage, nie in der Adresse
                    $a = $ablauf();
                    try {
                        $neu = Ablaeufe::starten($a, $_POST['nummer'] ?? '', $wer);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/ablaeufe?ablauf=' . (int)$a['id'], '', $e->getMessage());
                    }
                    tk_weiter($base . '/ablaeufe?' . http_build_query(['ablauf' => (int)$a['id'], 'lauf' => $neu]), 'ab-gestartet');
                case 'ablauf-verwerfen':
                    $a = $ablauf();
                    try {
                        Ablaeufe::verwerfen($a, $lauf);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/ablaeufe?ablauf=' . (int)$a['id'], '', $e->getMessage());
                    }
                    tk_weiter($base . '/ablaeufe', 'ab-verworfen');
                case 'ablauf-zurueck':
                    $a = $ablauf();
                    Ablaeufe::zuruecknehmen($a, $lauf, (int)($_POST['schritt'] ?? 0), $wer, $r['listen']);
                    tk_weiter($base . '/ablaeufe?' . http_build_query(['ablauf' => (int)$a['id'], 'lauf' => $lauf, 'schritt' => (int)($_POST['schritt'] ?? 0)]), 'ab-zurueck');
                case 'ablauf-speichern':
                    $darf($r['listen']);
                    try {
                        $neu = Ablaeufe::speichern($id, $_POST);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/ablaeufe?' . ($id > 0 ? 'bearbeiten=' . $id : 'neu=1'), '', $e->getMessage());
                    }
                    tk_weiter($base . '/ablaeufe?bearbeiten=' . $neu . ($id === 0 ? '&schritt=neu' : ''), 'ab-gespeichert');
                case 'ablauf-aktiv':
                    $darf($r['listen']);
                    Ablaeufe::einschalten($id, ($_POST['an'] ?? '') === '1');
                    tk_weiter($base . '/ablaeufe' . (($_POST['von'] ?? '') === 'ablauf' ? '?ablauf=' . $id : '#alle'), ($_POST['an'] ?? '') === '1' ? 'ab-an' : 'ab-aus');
                case 'ablauf-loeschen':
                    $darf($r['listen']);
                    Ablaeufe::loeschen($id);
                    tk_weiter($base . '/ablaeufe#alle', 'ab-weg');
                case 'ablauf-muster':
                    $darf($r['listen']);
                    $neu = Ablaeufe::musterUebernehmen((string)($_POST['vorlage'] ?? ''), (string)($_POST['ziel'] ?? ''));
                    tk_weiter($base . '/ablaeufe?bearbeiten=' . $neu, 'ab-muster');
                case 'ablauf-schritt-speichern':
                    $darf($r['listen']);
                    $aid = (int)($_POST['ablauf'] ?? 0);
                    try {
                        $sid = Ablaeufe::schrittSpeichern($aid, $id, $_POST);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/ablaeufe?bearbeiten=' . $aid . '&schritt=' . ($id > 0 ? $id : 'neu'), '', $e->getMessage());
                    }
                    tk_weiter($base . '/ablaeufe?bearbeiten=' . $aid . '&schritt=' . $sid, 'ab-schritt');
                case 'ablauf-schritt-loeschen':
                    $darf($r['listen']);
                    try {
                        Ablaeufe::schrittLoeschen((int)($_POST['ablauf'] ?? 0), $id);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/ablaeufe?bearbeiten=' . (int)($_POST['ablauf'] ?? 0) . '&schritt=' . $id, '', $e->getMessage());
                    }
                    tk_weiter($base . '/ablaeufe?bearbeiten=' . (int)($_POST['ablauf'] ?? 0), 'ab-schritt-weg');
                case 'ablauf-schritt-schieben':
                    $darf($r['listen']);
                    $verloren = Ablaeufe::schrittSchieben((int)($_POST['ablauf'] ?? 0), $id, (int)($_POST['richtung'] ?? 0));
                    tk_weiter($base . '/ablaeufe?bearbeiten=' . (int)($_POST['ablauf'] ?? 0) . '&schritt=' . $id, $verloren ? 'ab-schritt-grundlage' : 'ab-schritt-reihe');
                case 'platz':
                    Aufgaben::platzWaehlen($wer['login'], (int)($_POST['platz'] ?? 0), null, max(0, (int)($_POST['fenster'] ?? 0)));
                    tk_weiter($base . '/', 'platz');
                case 'uebernehmen':
                    $n = Uebernahme::uebernehmen(is_array($_POST['aufgaben'] ?? null) ? $_POST['aufgaben'] : [], $wer, $personen);
                    tk_weiter($base . '/', $n > 0 ? 'uebernommen' : 'uebernommen-nichts');
                case 'pflicht':
                    $darf($r['listen']);
                    tk_weiter($hier, Aufgaben::pflichtUmschalten($id) ? 'pflicht' : 'optional');
                case 'raster-kopieren':
                    $darf($r['listen']);
                    $erg = Einteilung::kopieren((int)($_POST['platz'] ?? 0), (int)($_POST['von'] ?? 0), (int)($_POST['fenster'] ?? -1), is_array($_POST['nach'] ?? null) ? array_values($_POST['nach']) : []);
                    tk_weiter($hier, $erg['ausgelassen'] > 0 ? 'raster-kopiert-teils' : 'raster-kopiert');
                case 'fenster-speichern':
                    $darf($r['listen']);
                    Einteilung::fensterSpeichern($id, $_POST);
                    tk_weiter($base . '/listen#zeitfenster', 'fenster');
                case 'fenster-loeschen':
                    $darf($r['listen']);
                    Einteilung::fensterLoeschen($id);
                    tk_weiter($base . '/listen#zeitfenster', 'fenster-weg');
                case 'fenster-vorschlag':
                    $darf($r['listen']);
                    Einteilung::vorschlag();
                    tk_weiter($base . '/listen#zeitfenster', 'fenster-vorschlag');
                case 'abhaken':
                    $aid = (int)($_POST['aufgabe'] ?? 0);
                    try {
                        $erg = Aufgaben::abhaken($aid, $wer, null, $_POST['wert'] ?? null, $_POST['notiz'] ?? '');
                    } catch (InvalidArgumentException $e) {
                        // Feld wieder aufklappen, den eingetippten Wert behalten
                        $w = is_string($_POST['wert'] ?? null) ? mb_substr($_POST['wert'], 0, 12) : '';
                        tk_weiter($seite . '?offen=' . $aid . ($w !== '' ? '&wert=' . rawurlencode($w) : ''), '', $e->getMessage());
                    }
                    $ok = '';
                    if ($erg['abweichung'] && $erg['neu']) {
                        // Abweichung: Praxisleitung per E-Mail benachrichtigen (über die Basis, ohne Patientendaten). Ein Fehler dabei hält das Abhaken nicht auf.
                        $ok = 'abweichung';
                        $an = Aufgaben::meldeAdressen();
                        // Ob die E-Mail rausging, merkt sich das Modul (Einstellungen → Benachrichtigung, roter Hinweis für die Praxisleitung).
                        $merken = static fn(string $job, string $fehler = '') => method_exists($k, 'nachrichtMerken') ? $k->nachrichtMerken(Speicher::$data . '/melden-letzte.json', $job, $fehler) : null;
                        if ($an && !$k->nachrichtenBereit()['mail']) $merken('', 'E-Mail ist in der Basis nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).');
                        if ($an && $k->nachrichtenBereit()['mail']) {
                            try {
                                [$betreff, $text] = Aufgaben::abweichungMail($erg, Ansicht::zielText($erg['aufgabe'], array_column(Aufgaben::plaetze(), 'name', 'id'), array_column(Aufgaben::funktionen(), 'name', 'id')), $wer, $k->praxis()['name']);
                                $merken($k->mailSenden($an, $betreff, $text));
                                $ok = 'abweichung-mail';
                            } catch (Throwable $e) {
                                error_log('tasks abweichung: ' . get_class($e));
                                $merken('', $e->getMessage());
                            }
                        }
                    }
                    tk_weiter($seite . '#a' . $aid, $ok);
                case 'notiz':
                    Aufgaben::notizSetzen((int)($_POST['aufgabe'] ?? 0), $wer, $r['listen'], $_POST['notiz'] ?? '');
                    tk_weiter($seite . '#a' . (int)($_POST['aufgabe'] ?? 0), 'notiz');
                case 'zurueck':
                    Aufgaben::zuruecknehmen((int)($_POST['aufgabe'] ?? 0), $wer, $r['listen']);
                    tk_weiter($seite . '#a' . (int)($_POST['aufgabe'] ?? 0), 'zurueckgenommen');
                case 'meldung-speichern':
                    $darf($r['listen']);
                    Aufgaben::meldeAdressenSpeichern($_POST['adressen'] ?? '');
                    tk_weiter($base . '/listen#benachrichtigung', 'meldung');
                case 'aufgabe-speichern':
                    $darf($r['listen']);
                    try {
                        $neu = Aufgaben::speichern($id, $_POST);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter(str_starts_with($hier, $base . '/aufgabe') ? $hier : $base . '/aufgabe' . ($id > 0 ? '?id=' . $id : ''), '', $e->getMessage());
                    }
                    // aus einer Zelle des Wochenrasters („+“): dort einteilen und zurück ins Raster
                    if ($id === 0 && preg_match('/^([1-7]):([0-9]{1,9})$/D', (string)($_POST['einteilen'] ?? ''), $m)) Einteilung::anhaengen($neu, (int)$m[1], (int)$m[2]);
                    $zu = (string)($_POST['zurueck'] ?? '');
                    tk_weiter(preg_match('#^' . preg_quote($base, '#') . '/raster(\?platz=[0-9]{1,9})?$#D', $zu) ? $zu : $base . '/listen', 'aufgabe');
                case 'auftrag-neu':
                    $bis = (string)($_POST['bis_tag'] ?? '');
                    Auftraege::anlegen(['text' => $_POST['text'] ?? '', 'an' => $_POST['an'] ?? '', 'bis' => $bis !== '' ? $bis : ($_POST['bis'] ?? '')], $wer, $personen);
                    tk_weiter($base . '/#auftraege', ($_POST['an'] ?? '') === 'alle' ? 'nachricht' : 'auftrag');
                case 'auftrag-erledigt':
                    Auftraege::erledigen($id, $wer, $personen);
                    tk_weiter($base . '/?fertig=' . $id . '#auftraege', 'auftrag-erledigt');
                case 'auftrag-zurueck':
                    Auftraege::zurueck($id, $wer, $rueck + 10);
                    tk_weiter($base . '/#auftraege', 'auftrag-zurueck');
                case 'auftrag-weg':
                    Auftraege::loeschen($id, $wer);
                    tk_weiter($base . '/#auftraege', 'auftrag-weg');
                case 'notiz-neu':
                    Notizen::anlegen((int)($_POST['platz'] ?? 0), $_POST['text'] ?? '', $wer);
                    tk_weiter($hier, 'pin');
                case 'notiz-erledigt':
                    Notizen::erledigen($id, $wer);
                    tk_weiter($hier, 'pin-weg');
                case 'melden':
                    $aid = (int)($_POST['artikel'] ?? 0);
                    $art = (string)($_POST['art'] ?? '');
                    try {
                        $menge = Bestellung::melden($aid, $art, $_POST['menge'] ?? null, $wer, null, ($_POST['trotzdem'] ?? '') === '1');
                    } catch (InvalidArgumentException $e) {
                        // Schon auf der Liste oder kürzlich bestellt: auf die Seite des Artikels mit Stand und „Trotzdem melden“.
                        tk_weiter($art === 'melden' ? $base . '/bestellung?artikel=' . $aid : $hier, '', $e->getMessage());
                    }
                    tk_weiter($hier . (str_contains($hier, 'artikel=') || str_contains($hier, 'ansicht=') ? '' : '#k' . $aid), $menge > 0 ? 'gemeldet' : 'weg');
                case 'scan-melden':
                    // Scanner bei „Leer melden“: eigenes Etikett oder Strichcode der Packung → Standardmenge auf die Bestellliste.
                    try {
                        $a = Bestellung::zumScan($_POST['code'] ?? '');
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/bestellung?gescannt=0', '', $e->getMessage());
                    }
                    try {
                        Bestellung::melden((int)$a['id'], 'melden', null, $wer);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/bestellung?artikel=' . (int)$a['id'], '', $e->getMessage());
                    }
                    tk_weiter($base . '/bestellung?gescannt=' . (int)$a['id'], 'gemeldet');
                case 'bestellt':
                    $darf($r['bestellen']);
                    Bestellung::bestellt((int)($_POST['lieferant'] ?? 0), $wer);
                    tk_weiter($base . '/bestellung?ansicht=liste', 'bestellt');
                case 'bestellung-zurueck':
                    $darf($r['bestellen']);
                    Bestellung::zuruecknehmen($id);
                    tk_weiter($base . '/bestellung?ansicht=bestellt', 'zurueck-liste');
                case 'lieferant-speichern':
                    $darf($r['bestellen']);
                    Bestellung::lieferantSpeichern($id, $_POST);
                    tk_weiter($base . '/bestellung?ansicht=artikel' . ($id > 0 ? '&l=' . $id . '#lieferant-' . $id : '#lieferanten'), 'lieferant');
                case 'lieferant-loeschen':
                    $darf($r['bestellen']);
                    Bestellung::lieferantLoeschen($id);
                    tk_weiter($base . '/bestellung?ansicht=artikel#lieferanten', 'lieferant-weg');
                case 'artikel-speichern':
                    $darf($r['bestellen']);
                    $neu = Bestellung::artikelSpeichern($id, $_POST);
                    if ($id === 0 && Ansicht::$etikettDrucker) {
                        $doppelt = ($_POST['doppelt'] ?? '') === '1';
                        Bestellung::etikettDoppeltMerken($wer['login'], $doppelt);
                        if (($_POST['drucken'] ?? '') === '1') {
                            $a = array_values(array_filter(Bestellung::artikel(), fn($x) => (int)$x['id'] === $neu))[0] ?? null;
                            try {
                                if (!$a) throw new RuntimeException('Artikel nicht gefunden.');
                                $daten = Ansicht::bestellEtikettDaten($a, $eigeneAdresse() . '/bestellung');
                                $k->etikettenDrucken($doppelt ? [$daten, $daten] : [$daten], 'Etikett Bestellung');
                            } catch (RuntimeException|InvalidArgumentException $e) {
                                tk_weiter($base . '/bestellung?ansicht=artikel', '', 'Artikel angelegt, das Etikett wurde aber nicht gedruckt: ' . $e->getMessage());
                            }
                            tk_weiter($base . '/bestellung?ansicht=artikel#artikel', $doppelt ? 'artikel-etiketten' : 'artikel-etikett');
                        }
                    }
                    tk_weiter($base . '/bestellung?ansicht=artikel' . ($id > 0 ? '&a=' . $id . '#artikel-' . $id : '#artikel'), 'artikel');
                case 'artikel-loeschen':
                    $darf($r['bestellen']);
                    Bestellung::artikelLoeschen($id);
                    tk_weiter($base . '/bestellung?ansicht=artikel#artikel', 'artikel-weg');
                case 'gruppe-speichern':
                    $darf($r['bestellen']);
                    Bestellung::gruppeSpeichern($id, $_POST['name'] ?? '');
                    tk_weiter($base . '/bestellung?ansicht=artikel#gruppen', 'gruppe');
                case 'gruppe-loeschen':
                    $darf($r['bestellen']);
                    Bestellung::gruppeLoeschen($id);
                    tk_weiter($base . '/bestellung?ansicht=artikel#gruppen', 'gruppe-weg');
                case 'vorrat-nachbestellen':
                    // Wie das Melden: dürfen alle mit Zugang.
                    $art = Vorrat::nachbestellen($id, $wer);
                    tk_weiter($hier, $art === 'liste' ? 'vorrat-liste' : 'vorrat-gemerkt');
                case 'vorrat-zurueck':
                    $darf($r['vorrat']);
                    Vorrat::nachbestelltZurueck($id);
                    tk_weiter($hier, 'vorrat-zurueck');
                case 'vorrat-speichern':
                    $darf($r['vorrat']);
                    try {
                        $neu = Vorrat::speichern($id, $_POST);
                    } catch (InvalidArgumentException $e) {
                        $ba = is_string($_POST['ba'] ?? null) && ctype_digit($_POST['ba']) ? '&ba=' . (int)$_POST['ba'] : '';
                        tk_weiter($base . '/vorrat?ort=' . (int)($_POST['ort'] ?? 0) . ($id > 0 ? '&e=' . $id : '&neu=1' . $ba), '', $e->getMessage());
                    }
                    // Aus der Kachelwahl: zurück zur Wahl für die nächste Packung; nach einem Scan zurück ins Scanfeld.
                    if ($id === 0 && is_string($_POST['ba'] ?? null) && $_POST['ba'] !== '') tk_weiter($base . '/vorrat?ort=' . (int)($_POST['ort'] ?? 0) . '&neu=1', 'vorrat');
                    tk_weiter($base . '/vorrat?ort=' . (int)($_POST['ort'] ?? 0) . (($_POST['gescannt'] ?? '') === '1' ? '&gescannt=1' : '#v' . $neu), 'vorrat');
                case 'vorrat-ersetzt':
                    $darf($r['vorrat']);
                    $pos = Vorrat::position($id);
                    try {
                        Vorrat::ersetzt($id, $_POST['ablauf'] ?? '', $_POST['menge'] ?? null, $_POST['charge'] ?? null);
                    } catch (InvalidArgumentException $e) {
                        tk_weiter($base . '/vorrat?ort=' . (int)($pos['ort'] ?? 0) . '&ersetzt=' . $id, '', $e->getMessage());
                    }
                    tk_weiter($base . '/vorrat?ort=' . (int)($pos['ort'] ?? 0) . (($_POST['gescannt'] ?? '') === '1' ? '&gescannt=1' : '#v' . $id), 'vorrat-ersetzt');
                case 'vorrat-loeschen':
                    $darf($r['vorrat']);
                    $pos = Vorrat::position($id);
                    Vorrat::loeschen($id);
                    tk_weiter($base . '/vorrat?ort=' . (int)($pos['ort'] ?? 0), 'vorrat-weg');
                case 'vorrat-einstellungen':
                    $darf($r['vorrat']);
                    Vorrat::einstellungenSpeichern($_POST['vorlauf'] ?? '', ($_POST['auto'] ?? '') === '1');
                    tk_weiter($base . '/vorrat?ansicht=einstellungen', 'vorrat-einst');
                case 'ort-speichern':
                    $darf($r['vorrat']);
                    Vorrat::ortSpeichern($id, $_POST['name'] ?? '');
                    tk_weiter($base . '/vorrat?ansicht=einstellungen#orte', 'ort');
                case 'ort-loeschen':
                    $darf($r['vorrat']);
                    Vorrat::ortLoeschen($id);
                    tk_weiter($base . '/vorrat?ansicht=einstellungen#orte', 'ort-weg');
                case 'dokument-loeschen':
                    $darf($r['geraete']);
                    $gid = Geraete::dokumentLoeschen($id);
                    tk_weiter($base . '/geraete?geraet=' . $gid . '&reiter=dokumente', 'dok-weg');
                case 'muster':
                    $darf($r['listen']);
                    $erg = Muster::uebernehmen((string)($_POST['vorlage'] ?? ''), (string)($_POST['ziel'] ?? ''));
                    tk_weiter($base . '/listen#aufgaben', $erg['neu'] > 0 ? 'muster' : 'muster-da');
                case 'aufgabe-loeschen':
                    $darf($r['listen']);
                    Aufgaben::loeschen($id);
                    tk_weiter($base . '/listen#aufgaben', 'aufgabe-weg');
                case 'platz-speichern':
                    if (Ansicht::$bereicheBasis) throw new InvalidArgumentException('Arbeitsplätze legen Admins jetzt unter Einrichtung → Arbeitsplätze → Bereiche fest.');
                    $darf($r['listen']);
                    Aufgaben::platzSpeichern($id, (string)($_POST['name'] ?? ''), is_string($_POST['farbe'] ?? null) && ctype_digit($_POST['farbe']) ? (int)$_POST['farbe'] : null);
                    tk_weiter($base . '/listen#arbeitsplaetze', 'platz-neu');
                case 'pc-bereich':
                    if (Ansicht::$bereicheBasis) throw new InvalidArgumentException('Arbeitsplätze legen Admins jetzt unter Einrichtung → Arbeitsplätze → Bereiche fest.');
                    $darf($r['listen']);
                    Einteilung::pcZuordnen((string)(Einteilung::$pc['id'] ?? ''), (string)(Einteilung::$pc['name'] ?? ''), (int)($_POST['platz'] ?? 0));
                    tk_weiter($base . '/listen#arbeitsplaetze', 'pc-bereich');
                case 'pc-bereich-weg':
                    if (Ansicht::$bereicheBasis) throw new InvalidArgumentException('Arbeitsplätze legen Admins jetzt unter Einrichtung → Arbeitsplätze → Bereiche fest.');
                    $darf($r['listen']);
                    Einteilung::pcZuordnen((string)($_POST['pc'] ?? ''), '', 0);
                    tk_weiter($base . '/listen#arbeitsplaetze', 'pc-bereich-weg');
                case 'platz-loeschen':
                    if (Ansicht::$bereicheBasis) throw new InvalidArgumentException('Arbeitsplätze legen Admins jetzt unter Einrichtung → Arbeitsplätze → Bereiche fest.');
                    $darf($r['listen']);
                    Aufgaben::platzLoeschen($id);
                    tk_weiter($base . '/listen#arbeitsplaetze', 'platz-weg');
                case 'funktion-speichern':
                    if (Ansicht::$funktionenBasis) throw new InvalidArgumentException('Zuständigkeiten legen Admins jetzt unter Einrichtung → Benutzer und Gruppen → Zuständigkeiten fest.');
                    $darf($r['listen']);
                    Aufgaben::funktionSpeichern($id, (string)($_POST['name'] ?? ''), (string)($_POST['gruppe'] ?? ''), is_array($_POST['personen'] ?? null) ? array_values($_POST['personen']) : [], $logins);
                    tk_weiter($base . '/listen#funktionen', 'funktion');
                case 'funktion-loeschen':
                    if (Ansicht::$funktionenBasis) throw new InvalidArgumentException('Zuständigkeiten legen Admins jetzt unter Einrichtung → Benutzer und Gruppen → Zuständigkeiten fest.');
                    $darf($r['listen']);
                    Aufgaben::funktionLoeschen($id);
                    tk_weiter($base . '/listen#funktionen', 'funktion-weg');
                case 'plan-speichern':
                    $darf($r['listen']);
                    Aufgaben::planSpeichern(is_array($_POST['plan'] ?? null) ? $_POST['plan'] : [], $logins);
                    tk_weiter($base . '/listen#wochenplan', 'plan');
                case 'geraet-speichern':
                    $darf($r['geraete']);
                    $neu = Geraete::speichern($id, $_POST);
                    tk_weiter($base . '/geraete' . ($id > 0 ? '?geraet=' . $neu : ''), 'geraet');
                case 'wartung':
                    $darf($r['geraete']);
                    Geraete::wartung($id, (string)($_POST['datum'] ?? ''), (string)($_POST['notiz'] ?? ''), $wer);
                    tk_weiter($base . '/geraete?geraet=' . $id . '&reiter=wartungen', 'wartung');
                case 'etiketten-drucken':
                    // QR-Etiketten der Bestellung direkt auf den Etikettendrucker der Praxis (Größe aus Einrichtung → Drucker).
                    $darf($r['bestellen']);
                    $nur = (int)($_POST['artikel'] ?? 0);
                    $liste = array_values(array_filter(Bestellung::artikel((int)($_POST['lieferant'] ?? 0)), fn($a) => $nur === 0 || (int)$a['id'] === $nur));
                    if (!$liste) throw new InvalidArgumentException('Keine Artikel ausgewählt.');
                    $adresse = $eigeneAdresse() . '/bestellung';
                    try {
                        $k->etikettenDrucken(array_map(fn($a) => Ansicht::bestellEtikettDaten($a, $adresse), $liste), 'Etiketten Bestellung');
                    } catch (RuntimeException $e) {
                        throw new InvalidArgumentException($e->getMessage());
                    }
                    tk_weiter($hier, count($liste) === 1 ? 'etikett' : 'etiketten');
                case 'geraet-etikett':
                    $g = Geraete::geraet($id);
                    if (!$g) throw new InvalidArgumentException('Gerät nicht gefunden.');
                    try {
                        $k->etikettenDrucken([Ansicht::geraetEtikettDaten($g, $eigeneAdresse() . '/geraete?geraet=' . $id)], 'Etikett Gerät');
                    } catch (RuntimeException $e) {
                        throw new InvalidArgumentException($e->getMessage());
                    }
                    tk_weiter($hier, 'etikett');
                case 'geraet-loeschen':
                    $darf($r['geraete']);
                    Geraete::loeschen($id);
                    tk_weiter($base . '/geraete', 'geraet-weg');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException $e) {
            tk_weiter($hier, '', $e->getMessage());
        }
    }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(tk_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $meldung = Ansicht::meldung($ok, $fehler);
    Ansicht::$offen = (int)($_GET['offen'] ?? 0);
    Ansicht::$wertVor = is_string($_GET['wert'] ?? null) ? mb_substr($_GET['wert'], 0, 12) : '';
    Ansicht::$mailBereit = $rel === '/listen' && $k->nachrichtenBereit()['mail'];
    if ($rel === '/listen' && method_exists($k, 'nachrichtGemerkt')) Ansicht::$melden = $k->nachrichtGemerkt(Speicher::$data . '/melden-letzte.json');
    Vorrat::automatik();
    Ablaeufe::aufraeumen();   // abgeschlossene Durchgänge „bei Bedarf“ nach ihrer Frist löschen
    $inhalt = match ($rel) {
        '/' => Ansicht::start($meldung, $gruppen, $personen, (int)($_GET['fertig'] ?? 0)),
        '/team' => Ansicht::team($meldung, $personen, $gruppen),
        '/ablaeufe' => (static function () use ($meldung, $gruppen, $wer, $r): string {
            $platz = Aufgaben::platzVon($wer['login'])['platz'];
            $fids = Aufgaben::funktionenVon($wer['login'], $gruppen);
            $schritt = static fn(): int => ($_GET['schritt'] ?? '') === 'neu' ? -1 : (int)($_GET['schritt'] ?? 0);
            if ($r['listen'] && (($_GET['neu'] ?? '') === '1' || (int)($_GET['bearbeiten'] ?? 0) > 0)) {
                $a = Ablaeufe::ablauf((int)($_GET['bearbeiten'] ?? 0));
                return AblaufAnsicht::editor($meldung, $gruppen, $a, $a ? $schritt() : 0);
            }
            $a = Ablaeufe::ablauf((int)($_GET['ablauf'] ?? 0));
            if ($a && Ablaeufe::fuer($a, $platz, $fids, $r['listen'])) {
                return AblaufAnsicht::assistent($meldung, $gruppen, $a, is_string($_GET['lauf'] ?? null) && preg_match(Ablaeufe::SCHLUESSEL, $_GET['lauf']) ? $_GET['lauf'] : '', $schritt());
            }
            return AblaufAnsicht::uebersicht($meldung, $gruppen, $platz, $fids);
        })(),
        '/geraete' => Ansicht::geraete($meldung, $_GET, $gruppen),
        '/bestellung' => Ansicht::bestellung($meldung, $_GET, $gruppen, (string)($k->praxis()['name'] ?? '')),
        '/vorrat' => Ansicht::vorrat($meldung, $_GET, $gruppen),
        '/verlauf' => Ansicht::verlauf($_GET, $gruppen),
        '/listen' => Ansicht::listen($meldung, $_GET, $personen, $gruppen),
        '/raster' => Ansicht::raster($meldung, $_GET, $gruppen),
        '/aufgabe' => Ansicht::aufgabeSeite($meldung, $_GET, $gruppen),
    };
    echo $k->rahmen('Aufgaben', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('tasks: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Die Aufgaben sind gerade nicht erreichbar.';
}
