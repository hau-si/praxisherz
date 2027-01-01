<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Qualitätsmanagement“ (nginx → php-fpm als ph-qm). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle, Rechte und die Personenliste als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzQm\{Ansicht, AufgabenModul, Befragung, BefragungAnsicht, Besprechung, BesprechungAnsicht, Dokumente, Fehlerbuch, FehlerbuchAnsicht, Gerueste, Import, Konflikt, Kuehl, KuehlAnsicht, KuehlEingang, KuehlNachweis, Seiten, Vorlagen, VorlagenAnsicht};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = qm_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

/** JSON-Antwort für die Hilfsadressen (Bild, Import). */
function qm_json(array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Körper einer rohen Anfrage (Bild, Import); in Tests (CLI) von der Standardeingabe. */
function qm_eingabe(int $max): string { return (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max); }

function qm_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, qm_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung. */
function qm_weiter(string $ziel, string $ok = '', string $fehler = ''): never {
    $fehler = mb_substr($fehler, 0, 300);
    // Fehlertext nur mit Unterschrift der Sitzung anzeigen, damit fremde Links keine Meldungen in die Seite schreiben.
    $q = array_filter(['ok' => $ok, 'fehler' => $fehler, 's' => $fehler !== '' ? qm_zeichen($fehler) : '']);
    $ziel = preg_replace('/[?&](ok|fehler|s)=[^&]*/', '', $ziel) ?? $ziel;
    [$ziel, $anker] = explode('#', $ziel, 2) + [1 => ''];   // „#massnahmen“ gehört hinter die Angaben, sonst käme die Meldung nie an
    $ort = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '') . ($anker !== '' ? '#' . $anker : '');
    $GLOBALS['qm_ort'] = $ort;   // für die Seitentests: PHP auf der Kommandozeile merkt sich keine Kopfzeilen
    header('Location: ' . $ort, true, 303);
    exit;
}

try {
    $k = qm_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $recht = static fn(string $r): bool => $k->recht($r);
    $r = ['lesen' => true, 'schreiben' => $recht('schreiben'), 'vidieren' => $recht('vidieren'), 'vorlegen' => $recht('vorlegen'), 'befragung' => $recht('befragung'), 'kuehlschrank' => $recht('kuehlschrank'), 'fehlerbuch' => $recht('fehlerbuch'),
        'gefaehrdung' => $recht('gefaehrdung'), 'leitung' => $recht('leitung'), 'fortbildung' => $recht('fortbildung'), 'admin' => $k->istAdmin()];
    if (!$k->recht('lesen') && !array_filter(array_diff_key($r, ['lesen' => 0]))) $k->verweigern();
    $wer = ['login' => $k->benutzer(), 'name' => $k->name() !== '' ? $k->name() : $k->benutzer()];
    try { AufgabenModul::melden(); } catch (Throwable) { /* nur Zahlen für „Mein Tag“ in Aufgaben; nie die Seite stören */ }
    if ($wer['login'] === '') $k->verweigern();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$login = $wer['login'];
    Ansicht::$name = $wer['name'];
    // Schreibende Anfragen nur von dieser Seite (zusätzlich zur CSRF-Marke).
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if (preg_match('#^/bild/([0-9a-f]{64}\.(png|jpg|gif|webp))$#D', $rel, $m)) {
        $datei = Dokumente::bildDatei($m[1]);
        if (!$datei) { http_response_code(404); exit; }
        header('Content-Type: ' . ['png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'][$m[2]]);
        header('Cache-Control: private, max-age=31536000, immutable');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($datei);
        exit;
    }
    if ($rel === '/bild') {
        // Roher Upload (nicht multipart): Für die PHP-Instanz der Module ist file_uploads aus.
        if ($methode !== 'POST') qm_json(['error' => 'Nur POST.'], 405);
        if (!$r['schreiben']) qm_json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            qm_json(['url' => Dokumente::bildSpeichern(qm_eingabe(Dokumente::MAX_BILD + 1))]);
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        }
    }
    if (preg_match('#^/datei/([0-9]{1,9})$#D', $rel, $m)) Seiten::datei((int)$m[1], $r, $wer);
    if ($rel === '/datei/hochladen') {
        // Anhang, roh und in Teilen (nicht multipart); wohin er gehört und wer das darf, prüft Seiten
        if ($methode !== 'POST') qm_json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            @set_time_limit(110);
            qm_json(Seiten::hochladen(qm_eingabe(PraxisherzQm\Dateien::TEIL + 1), $_SERVER, $r, $wer));
        } catch (DomainException $e) {
            qm_json(['error' => $e->getMessage()], 403);
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('qm datei: ' . get_class($e));
            qm_json(['error' => 'Die Datei konnte nicht gespeichert werden.'], 500);
        }
    }
    if (in_array($rel, ['/vorlagen/testseite.odt', '/vorlagen/odt'], true) && $methode === 'GET') Seiten::odt($rel, $_GET);
    if ($rel === '/vorlagen/pruefen' && $methode === 'POST') {
        // Vorlage (ODT) oder Text, roh; nur prüfen, nichts speichern
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            qm_json(['html' => VorlagenAnsicht::ergebnis(Vorlagen::pruefen(qm_eingabe(PraxisherzQm\Odt::MAX_DATEI + 1)))]);
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('qm vorlage: ' . get_class($e));
            qm_json(['error' => 'Die Vorlage konnte nicht geprüft werden.'], 500);
        }
    }
    if ($rel === '/import' && $methode === 'POST') {
        if (!$r['schreiben']) qm_json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $pfad = rawurldecode((string)($_SERVER['HTTP_X_QM_PFAD'] ?? ''));
            $ordner = (int)($_SERVER['HTTP_X_QM_ORDNER'] ?? 0) ?: null;
            $tags = Dokumente::tagsLesen(rawurldecode((string)($_SERVER['HTTP_X_QM_TAGS'] ?? '')));
            $bytes = qm_eingabe(Import::MAX_UPLOAD + 1);
            @set_time_limit(110);
            qm_json(Import::datei($bytes, $pfad, $ordner, $tags, $wer, ($_SERVER['HTTP_X_QM_STRUKTUR'] ?? '1') === '1'));
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('qm import: ' . get_class($e));
            qm_json(['error' => 'Die Datei konnte nicht übernommen werden.'], 500);
        }
    }

    if (($rel === '/import/teil' || $rel === '/import/schritt') && $methode === 'POST') {
        // Große ZIP-Dateien (z. B. Export eines Confluence-Bereichs): in Teilen hochladen, dann schrittweise übernehmen.
        if (!$r['schreiben']) qm_json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $upload = (string)($_SERVER['HTTP_X_QM_UPLOAD'] ?? '');
        try {
            if ($rel === '/import/teil') {
                qm_json(Import::teil(qm_eingabe(Import::MAX_UPLOAD + 1), $upload, (int)($_SERVER['HTTP_X_QM_AB'] ?? -1), (int)($_SERVER['HTTP_X_QM_GROESSE'] ?? 0), $wer['login']));
            }
            @set_time_limit(60);
            qm_json(Import::schritt($upload, $wer['login'], rawurldecode((string)($_SERVER['HTTP_X_QM_PFAD'] ?? '')), max(0, (int)($_SERVER['HTTP_X_QM_AB'] ?? 0)),
                (int)($_SERVER['HTTP_X_QM_ORDNER'] ?? 0) ?: null, Dokumente::tagsLesen(rawurldecode((string)($_SERVER['HTTP_X_QM_TAGS'] ?? ''))), $wer,
                ($_SERVER['HTTP_X_QM_STRUKTUR'] ?? '1') === '1'));
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('qm import: ' . get_class($e));
            qm_json(['error' => 'Die Datei konnte nicht übernommen werden.'], 500);
        }
    }

    if ($rel === '/verschieben') {
        // Ziehen im Handbuch und „Verschieben nach …“: JSON {posten: [{art: dok|ordner, id, ziel}]}, ziel 0 = oberste Ebene.
        if ($methode !== 'POST') qm_json(['error' => 'Nur POST.'], 405);
        if (!$r['schreiben']) qm_json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $d = json_decode(qm_eingabe(40000), true);
            if (!is_array($d) || !is_array($d['posten'] ?? null)) throw new InvalidArgumentException('Angabe nicht lesbar.');
            qm_json(['ok' => true] + Dokumente::bewegen(array_values($d['posten']), $wer));
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        }
    }

    if ($rel === '/kuehlschrank/hochladen') {
        // Datei des Messgeräts, roh (nicht multipart); Name und gewählter Kühlschrank in Kopfzeilen
        if ($methode !== 'POST') qm_json(['error' => 'Nur POST.'], 405);
        if (!$r['kuehlschrank']) qm_json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            @set_time_limit(110);
            $e = KuehlEingang::annehmen(qm_eingabe(PraxisherzQm\KuehlDatei::MAX_BYTES + 1), rawurldecode((string)($_SERVER['HTTP_X_QM_NAME'] ?? '')),
                ['weg' => 'hochladen', 'wunsch' => (int)($_SERVER['HTTP_X_QM_K'] ?? 0), 'monat' => (string)($_SERVER['HTTP_X_QM_MONAT'] ?? ''), 'von' => $wer['name']]);
            $pruefen = in_array($e['status'], ['wartet', 'fehler'], true);
            $monat = $e['monat'] !== '' ? $e['monat'] : ($e['letzte'] ? date('Y-m', $e['letzte']) : '');
            qm_json(['stand' => $e['status'], 'text' => $e['text'], 'ziel' => $pruefen ? Ansicht::u('/kuehlschrank/datei', ['id' => $e['id']]) : Ansicht::u('/kuehlschrank', ['k' => $e['kuehlschrank'], 'monat' => $monat])]);
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('qm kuehlschrank: ' . get_class($e) . ': ' . $e->getMessage());
            qm_json(['error' => 'Die Datei konnte nicht gespeichert werden.'], 500);
        }
    }

    if ($rel === '/besprechung/stand') {
        // Block #bs-live für alle, die die Besprechung gerade offen haben; 204 = nichts Neues
        $b = Besprechung::eine((int)($_GET['b'] ?? 0));
        if (!$b) qm_json(['error' => 'Die Besprechung ist nicht mehr da.'], 404);
        if ($b['stand'] !== 'offen') qm_json(['fertig' => Ansicht::u('/besprechung', $b['stand'] === 'abgeschlossen' ? ['b' => $b['id']] : [])]);
        $s = BesprechungAnsicht::stand($b, $k->personen(), ($_GET['vor'] ?? '') === '1');
        header('Cache-Control: no-store');
        if (($_GET['marke'] ?? '') === $s['marke']) { http_response_code(204); exit; }
        qm_json($s);
    }
    if ($rel === '/besprechung/tun') {
        // Speichern beim Tippen und die Knöpfe der Besprechung: JSON {b, art, id, …}; Antwort mit dem frischen Block
        if ($methode !== 'POST') qm_json(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            $d = json_decode(qm_eingabe(40000), true);
            $b = is_array($d) && is_int($d['b'] ?? null) ? Besprechung::eine($d['b']) : null;
            if (!$b) throw new InvalidArgumentException('Die Besprechung ist nicht mehr da.');
            $art = is_string($d['art'] ?? null) ? $d['art'] : '';
            $id = is_int($d['id'] ?? null) ? $d['id'] : 0;
            $personen = $k->personen();
            $schreibt = BesprechungAnsicht::schreibt($b);
            // Jede Nummer muss zu dieser Besprechung gehören: Wer nur hier Protokoll führt, ändert nichts an einer anderen.
            $thema = static fn(): array => ($t = Besprechung::thema($id)) && (int)$t['besprechung'] === (int)$b['id'] ? $t : throw new InvalidArgumentException('Das Thema steht nicht auf dieser Liste.');
            $aufgabe = static fn(bool $auchFrueher): array => ($a = Besprechung::aufgabe($id)) && ((int)$a['besprechung'] === (int)$b['id'] || ($auchFrueher && in_array($id, array_map('intval', array_column(Besprechung::vomLetztenMal($b), 'id')), true))) ? $a : throw new InvalidArgumentException('Die Aufgabe gehört nicht zu dieser Besprechung.');
            $eigen = $art === 'weg' || $art === 'wieder' ? ($t = $thema()) && $t['quelle'] === '' && $t['login'] === $wer['login'] : (in_array($art, ['erledigt', 'offen'], true) && $aufgabe(true)['login'] === $wer['login']);
            if (!$schreibt && !$eigen) qm_json(['error' => 'Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).'], 403);
            $mehr = [];
            $unklar = array_slice(array_values(array_filter((array)($d['unklar'] ?? []), 'is_string')), 0, 5);
            switch ($art) {
                case 'ergebnis': $thema(); qm_json(['ok' => true] + Besprechung::ergebnis($id, $d['basis'] ?? '', $d['wert'] ?? '', $unklar));
                case 'text': case 'login': case 'bis': $aufgabe($art !== 'text'); qm_json(['ok' => true] + Besprechung::aufgabeFeld($id, $art, $d['basis'] ?? '', $d['wert'] ?? '', $personen, $unklar));
                case 'aufgabe': $thema(); $mehr['neu'] = Besprechung::aufgabeNeu($id); break;
                case 'aufgabe-weg': $aufgabe(false); Besprechung::aufgabeLoeschen($id); break;
                case 'vertagen': case 'heute': $thema(); Besprechung::vertagen($id, $art === 'vertagen'); break;
                case 'weg': case 'wieder': $thema(); Besprechung::weg($id, $art === 'weg'); break;
                case 'ordnen': $thema(); Besprechung::ordnen($id, is_int($d['vor'] ?? null) ? $d['vor'] : 0); break;
                case 'da': Besprechung::daSetzen((int)$b['id'], is_string($d['login'] ?? null) ? $d['login'] : '', ($d['an'] ?? '') === '1', $personen); break;
                case 'erledigt': case 'offen': $aufgabe(true); Besprechung::erledigt($id, $art === 'erledigt', $wer); break;
                case 'weiter': $aufgabe(true); Besprechung::weiterOffen($id, (int)$b['id']); break;
                default: throw new InvalidArgumentException('Unbekannte Aktion.');
            }
            qm_json(['ok' => true] + $mehr + BesprechungAnsicht::stand($b, $personen, ($d['vor'] ?? '') === '1'));
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('qm besprechung: ' . get_class($e) . ': ' . $e->getMessage());
            qm_json(['error' => 'Das konnte nicht gespeichert werden.'], 500);
        }
    }

    // Dateien aus E-Mails einlesen: Die Startseite von Praxisherz fragt die Hinweise laufend ab, ein eigener Dienst ist nicht nötig.
    if ($rel === '/hinweise' || str_starts_with($rel, '/kuehlschrank')) KuehlEingang::lauf();

    if ($rel === '/hinweise') { Import::aufraeumen(); Seiten::aufraeumen(); }      // Reste abgebrochener Importe, Abgelaufenes

    if ($rel === '/hinweise') {
        // Für die Morgenübersicht der Startseite der Basis (docs/MODUL-SCHNITTSTELLE.md); nur lesend, nur Zahlen und Fristen.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($methode !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
        $antwort = ['hinweise' => Dokumente::hinweise($wer['login'], $r, $base)];
        if ($r['befragung']) $antwort['hinweise'] = array_merge($antwort['hinweise'], Befragung::hinweise($base));
        if ($r['fehlerbuch']) $antwort['hinweise'] = array_merge(Fehlerbuch::hinweise($base), $antwort['hinweise']);
        Besprechung::pflege();
        $antwort['hinweise'] = array_merge(Besprechung::hinweise($wer['login'], $r['vorlegen'], $base), $antwort['hinweise'], Seiten::hinweise($wer, $r, $base));
        // Der Kühlschrank steht vorn: Eine offene Abweichung hat Vorrang (die Startseite nimmt höchstens zwölf Zeilen je Modul; darüber entfallen die letzten, die ruhigsten).
        if ($r['kuehlschrank']) $antwort['hinweise'] = array_merge(Kuehl::hinweise($base), $antwort['hinweise']);
        $antwort['hinweise'] = array_slice($antwort['hinweise'], 0, 12);
        // Karte „Team heute“ der Startseite: nur auf Nachfrage und nur mit dem Recht „vorlegen“ (sieht den Lesestand ohnehin).
        if (($_GET['team'] ?? '') === '1' && $r['vorlegen']) $antwort['team'] = Dokumente::teamKacheln($base);
        // Spalte „Team“ der Startseite: Frage der Woche, eigene Danke-Karten und „Danke sagen“ zum Mitmachen ohne Umweg über das QM
        if ($te = PraxisherzQm\Teamecke::start($wer['login'], $k->personen(), $base, $k->csrf())) $antwort['teamecke'] = $te;
        echo json_encode($antwort, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($rel === '/teamecke/start') {
        // Körper JSON {art: antwort, id, text} | {art: freut, id} | {art: danke, an, text}; die Marke kommt aus dem Feld „teamecke“ der Hinweis-Antwort.
        if ($methode !== 'POST') qm_json(['error' => 'Nur POST.'], 405);
        if ($fremd || $k->csrf() === '' || !hash_equals(PraxisherzQm\Teamecke::marke($k->csrf()), (string)($_SERVER['HTTP_X_PRAXISHERZ_TEAM'] ?? ''))) qm_json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        $in = json_decode(qm_eingabe(4096), true);
        if (!is_array($in)) qm_json(['error' => 'Ungültige Anfrage.'], 400);
        try {
            $text = PraxisherzQm\Teamecke::startTat($in, $k->personen(), $wer);
        } catch (InvalidArgumentException $e) {
            qm_json(['error' => $e->getMessage()], 422);
        }
        qm_json(['ok' => true, 'text' => $text, 'teamecke' => PraxisherzQm\Teamecke::start($wer['login'], $k->personen(), $base, $k->csrf())]);
    }

    if ($rel === '') $rel = '/';
    $dokId = preg_match('#^/(dokument|druck)/([0-9]{1,9})$#D', $rel, $m) ? (int)$m[2] : 0;
    $seite = $dokId ? $m[1] : $rel;
    if (preg_match('#^/kuehlschrank/beleg/([0-9]{1,9})\.pdf$#D', $rel, $m)) {
        $b = KuehlEingang::datei((int)$m[1]);
        $p = $b && $b['art'] === 'pdf' && $b['status'] === 'beleg' ? KuehlEingang::pfad($b['id']) : null;
        if (!$p) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        header('Content-Type: application/pdf');
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Disposition: inline; filename="Messgeraet-' . $b['monat'] . '.pdf"');
        readfile($p);
        exit;
    }
    if (!in_array($seite, ['/', '/handbuch', '/neu', '/import', '/befragung', '/befragung/druck', '/fehler', '/fehler/druck', '/fehler/team', '/besprechung', '/besprechung/druck', '/kuehlschrank', '/kuehlschrank/einstellungen', '/kuehlschrank/datei', '/kuehlschrank/druck', '/kuehlschrank/nachweis.pdf', 'dokument', 'druck'], true) && !isset(Seiten::PFADE[$seite])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    // Protokolle entstehen seit 24.12.2026 in der Teambesprechung; alte Lesezeichen auf das frühere Gerüst führen dorthin.
    if ($seite === '/neu' && $methode === 'GET' && ($_GET['geruest'] ?? '') === 'teambesprechung') qm_weiter($base . '/besprechung');
    if (in_array($seite, ['/neu', '/import'], true) && !$r['schreiben']) $k->verweigern();
    if (in_array($seite, ['/befragung', '/befragung/druck'], true) && !$r['befragung']) $k->verweigern();
    if (in_array($seite, ['/kuehlschrank/einstellungen', '/kuehlschrank/datei'], true) && !$r['kuehlschrank']) $k->verweigern();
    if (($noetig = Seiten::PFADE[$seite] ?? '') !== '' && !$r[$noetig]) $k->verweigern();
    $dok = $dokId ? Dokumente::dokument($dokId) : null;
    if ($dokId && (!$dok || ($dok['gueltig'] === null && !$r['schreiben'] && !$r['vidieren']))) { http_response_code(404); echo 'Dokument nicht gefunden.'; exit; }

    $konflikt = null;   // Meldung, wenn das Speichern aus dem Editor auf eine zwischenzeitliche Änderung traf
    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $aktion = (string)($_POST['aktion'] ?? '');
        $hier = (string)($_SERVER['REQUEST_URI'] ?? $base . '/');
        $hier = str_starts_with($hier, $base . '/') ? $hier : $base . '/';
        $zuDok = $dokId ? $base . '/dokument/' . $dokId : $base . '/';
        $bfZeit = isset(Befragung::ZEITEN[(string)($_POST['zeit'] ?? '')]) ? '?zeit=' . $_POST['zeit'] : '';
        try {
            $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
            switch ($aktion) {
                case 'anlegen':
                    $darf($r['schreiben']);
                    $g = Gerueste::alle()[(string)($_POST['geruest'] ?? '')] ?? null;
                    $titel = trim((string)($_POST['titel'] ?? ''));
                    $id = Dokumente::anlegen(['titel' => $titel !== '' ? $titel : ($g['titel'] ?? ''), 'ordner' => $_POST['ordner'] ?? 0, 'tags' => (string)($_POST['tags'] ?? '') !== '' ? $_POST['tags'] : ($g['tags'] ?? ''),
                        'pruef_monate' => $_POST['pruef_monate'] ?? 12,
                        'inhalt' => $g['inhalt'] ?? ''], $wer, $g ? 'geruest:' . $_POST['geruest'] : '');
                    qm_weiter($base . '/dokument/' . $id . '?bearbeiten=1', 'angelegt');
                case 'speichern':
                    $darf($r['schreiben'] && $dok !== null);
                    try {
                        Dokumente::speichern($dokId, $_POST, is_string($_POST['stand'] ?? null) ? $_POST['stand'] : '', $wer);
                    } catch (Konflikt $e) {
                        // Inzwischen von jemand anderem geändert: nichts überschreiben und nicht weiterleiten (dabei ginge die Eingabe verloren),
                        // sondern den Editor mit der eigenen Eingabe und dem neuen Stand noch einmal zeigen.
                        $konflikt = $e->getMessage();
                        break;
                    }
                    qm_weiter($zuDok . '?ansicht=entwurf', 'gespeichert');
                case 'einreichen':
                    $darf($r['schreiben'] && $dok !== null);
                    Dokumente::einreichen($dokId, $wer);
                    qm_weiter($zuDok . '?ansicht=entwurf', 'eingereicht');
                case 'vidieren':
                    $darf($r['vidieren'] && $dok !== null);
                    Dokumente::vidieren($dokId, $wer, trim((string)($_POST['kuerzel'] ?? '')), null, !empty($_POST['erneut']), is_string($_POST['stand'] ?? null) ? $_POST['stand'] : '');
                    // Gleich das nächste Dokument, das auf Vidieren wartet (Entscheidung des Nutzers 21.12.2026)
                    $naechstes = Dokumente::zuVidieren()[0]['id'] ?? 0;
                    qm_weiter($naechstes ? $base . '/dokument/' . $naechstes . '?ansicht=entwurf&nach=' . $dokId : $zuDok, $naechstes ? 'vidiert-weiter' : 'vidiert');
                case 'zurueckweisen':
                    $darf($r['vidieren'] && $dok !== null);
                    Dokumente::zurueckweisen($dokId, (string)($_POST['grund'] ?? ''), $wer);
                    qm_weiter($zuDok . '?ansicht=entwurf', 'zurueck');
                case 'verwerfen':
                    $darf($r['schreiben'] && $dok !== null);
                    $weg = Dokumente::entwurfVerwerfen($dokId, $wer);
                    qm_weiter($weg ? $base . '/handbuch' : $zuDok, $weg ? 'geloescht' : 'verworfen');
                case 'vorlegen':
                    $darf($r['vorlegen']);
                    $personen = $k->personen();
                    $ids = $dokId ? [$dokId] : array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : []);
                    Dokumente::vorlegen($ids, Ansicht::empfaenger($_POST, $personen), $personen, (string)($_POST['frist'] ?? ''), $wer);
                    qm_weiter($hier, 'vorgelegt');
                case 'gelesen':
                    $darf($dok !== null);
                    Dokumente::gelesen($dokId, (int)($_POST['version'] ?? 0), $wer);
                    // Gleich das nächste Dokument der eigenen Lesemappe
                    $naechstes = Dokumente::lesemappe($wer['login'])[0]['id'] ?? 0;
                    qm_weiter($naechstes ? $base . '/dokument/' . $naechstes . '?nach=' . $dokId : $zuDok, $naechstes ? 'gelesen-weiter' : 'gelesen');
                case 'geprueft':
                    $darf($r['vidieren'] && $dok !== null);
                    Dokumente::geprueft($dokId, $wer);
                    qm_weiter($zuDok, 'geprueft');
                case 'archivieren':
                case 'wiederherstellen':
                    $darf($r['vidieren'] && $dok !== null);
                    Dokumente::archivieren($dokId, $aktion === 'archivieren', $wer);
                    qm_weiter($zuDok, $aktion === 'archivieren' ? 'archiviert' : 'wiederhergestellt');
                case 'ordner-anlegen':
                    $darf($r['schreiben']);
                    $neu = Dokumente::ordnerAnlegen((string)($_POST['name'] ?? ''), (int)($_POST['eltern'] ?? 0) ?: null);
                    qm_weiter($base . '/handbuch?auf=' . $neu, 'ordner');
                case 'ordner-aendern':
                    $darf($r['schreiben']);
                    $oid = (int)($_POST['id'] ?? 0);
                    Dokumente::ordnerUmbenennen($oid, (string)($_POST['name'] ?? ''));
                    if (isset($_POST['eltern'])) Dokumente::ordnerVerschieben($oid, (int)$_POST['eltern'] ?: null);
                    qm_weiter($base . '/handbuch?auf=' . $oid, 'ordner');
                case 'ordner-loeschen':
                    $darf($r['schreiben']);
                    Dokumente::ordnerLoeschen((int)($_POST['id'] ?? 0));
                    qm_weiter($base . '/handbuch', 'ordner-weg');
                case 'ziele':
                    $darf($r['befragung']);
                    Befragung::zieleSpeichern(is_array($_POST['ziel'] ?? null) ? $_POST['ziel'] : []);
                    qm_weiter($base . '/befragung' . $bfZeit, 'ziele');
                case 'massnahme':
                    $darf($r['befragung']);
                    Befragung::massnahmeSpeichern((int)($_POST['id'] ?? 0), $_POST, $wer);
                    qm_weiter($base . '/befragung' . $bfZeit . '#massnahmen', 'massnahme');
                case 'massnahme-status':
                    $darf($r['befragung']);
                    Befragung::massnahmeStatus((int)($_POST['id'] ?? 0), ($_POST['erledigt'] ?? '') === '1');
                    qm_weiter($base . '/befragung' . $bfZeit . '#massnahmen', ($_POST['erledigt'] ?? '') === '1' ? 'massnahme-erledigt' : 'massnahme-offen');
                case 'massnahme-loeschen':
                    $darf($r['befragung']);
                    Befragung::massnahmeLoeschen((int)($_POST['id'] ?? 0));
                    qm_weiter($base . '/befragung' . $bfZeit . '#massnahmen', 'massnahme-weg');
                // Fehler- und Beschwerdebuch: eintragen dürfen alle mit Zugang zum QM, eigenen Text ändern, solange er neu ist (prüft Fehlerbuch::aendern), der Rest mit „fehlerbuch“
                case 'fehler-eintragen':
                    Fehlerbuch::eintragen($_POST, $wer);
                    // Mit und ohne Namen dieselbe Antwort und dieselbe Adresse: Auch der Verlauf des Browsers verrät nicht, wer was ohne Namen eingetragen hat.
                    qm_weiter($base . '/fehler?stand=neu', 'fehler-neu');
                case 'fehler-aendern':
                    Fehlerbuch::aendern($fid = (int)($_POST['id'] ?? 0), $_POST, $wer['login'], $r['fehlerbuch']);
                    qm_weiter($base . '/fehler?e=' . $fid, 'gespeichert');
                case 'fehler-angabe':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::beschwerde($fid = (int)($_POST['id'] ?? 0), (string)($_POST['feld'] ?? ''), (string)($_POST['wert'] ?? ''));
                    qm_weiter($base . '/fehler?e=' . $fid, 'gespeichert');
                case 'fehler-massnahme':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::massnahme($fid = (int)($_POST['eintrag'] ?? 0), (int)($_POST['id'] ?? 0), $_POST, $wer);
                    qm_weiter($base . '/fehler?e=' . $fid, 'fehler-massnahme');
                case 'fehler-massnahme-status':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::massnahmeStatus($fid = (int)($_POST['eintrag'] ?? 0), (int)($_POST['id'] ?? 0), ($_POST['erledigt'] ?? '') === '1');
                    qm_weiter($base . '/fehler?e=' . $fid, ($_POST['erledigt'] ?? '') === '1' ? 'massnahme-erledigt' : 'massnahme-offen');
                case 'fehler-massnahme-loeschen':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::massnahmeLoeschen($fid = (int)($_POST['eintrag'] ?? 0), (int)($_POST['id'] ?? 0));
                    qm_weiter($base . '/fehler?e=' . $fid, 'massnahme-weg');
                case 'fehler-team':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::team($fid = (int)($_POST['id'] ?? 0), ($_POST['an'] ?? '') === '1');
                    qm_weiter($base . '/fehler?e=' . $fid, ($_POST['an'] ?? '') === '1' ? 'fehler-team' : 'fehler-team-weg');
                case 'fehler-besprochen':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::besprochen((int)($_POST['id'] ?? 0), ($_POST['ja'] ?? '') === '1');
                    qm_weiter($base . '/fehler?ansicht=team', ($_POST['ja'] ?? '') === '1' ? 'fehler-besprochen' : 'fehler-team');
                case 'fehler-erledigt':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::erledigen($fid = (int)($_POST['id'] ?? 0), $_POST['ergebnis'] ?? '');
                    qm_weiter($base . '/fehler?e=' . $fid, 'fehler-erledigt');
                case 'fehler-oeffnen':
                    $darf($r['fehlerbuch']);
                    Fehlerbuch::oeffnen($fid = (int)($_POST['id'] ?? 0));
                    qm_weiter($base . '/fehler?e=' . $fid, 'fehler-offen');
                case 'fehler-loeschen':
                    $darf($r['fehlerbuch']);
                    $alt = Fehlerbuch::eintrag((int)($_POST['id'] ?? 0));
                    Fehlerbuch::loeschen((int)($_POST['id'] ?? 0));
                    qm_weiter($base . '/fehler?stand=' . ($alt['stand'] ?? 'neu'), 'fehler-weg');
                // Teambesprechung: vorschlagen dürfen alle; Termine legt an, wer vorlegen darf; abschließen außerdem Leitung und Protokoll dieses Termins
                case 'bs-vorschlagen':
                    Besprechung::vorschlagen(is_string($_POST['text'] ?? null) ? $_POST['text'] : '', $wer, $bid = (int)($_POST['b'] ?? 0));
                    qm_weiter(Ansicht::u('/besprechung', ['b' => $bid]), 'bs-thema');
                case 'bs-termin':
                    $darf($r['vorlegen']);
                    $hier = Ansicht::u('/besprechung', ($sid = (int)($_POST['serie'] ?? 0)) > 0 ? ['serie' => $sid] : ['neu' => '1']);
                    $neu = Besprechung::anlegen($_POST, $k->personen(), $sid);
                    qm_weiter(Ansicht::u('/besprechung', ['b' => $neu['id']]), $neu['verschoben'] !== '' ? 'bs-termin-zu' : 'bs-termin');
                case 'bs-serie-weg':
                    $darf($r['vorlegen']);
                    Besprechung::serieBeenden((int)($_POST['serie'] ?? 0));
                    qm_weiter($base . '/besprechung', 'bs-serie-weg');
                case 'bs-aendern':
                case 'bs-abschliessen':
                case 'bs-oeffnen':
                case 'bs-nachtrag':
                    $bs = Besprechung::eine($bid = (int)($_POST['id'] ?? 0)) ?? throw new InvalidArgumentException('Die Besprechung ist nicht mehr da.');
                    $darf($aktion === 'bs-nachtrag' ? BesprechungAnsicht::schreibt($bs) : Besprechung::leitet($bs, $wer['login'], $r['vorlegen']));
                    $hier = Ansicht::u('/besprechung', ['b' => $bid] + ($aktion === 'bs-aendern' ? ['aendern' => '1'] : []));
                    if ($aktion === 'bs-aendern') Besprechung::aendern($bid, $_POST, $k->personen());
                    elseif ($aktion === 'bs-abschliessen') Besprechung::abschliessen($bid, $k->personen(), $wer);
                    elseif ($aktion === 'bs-oeffnen') Besprechung::oeffnen($bid);
                    else Besprechung::nachtragen($bid, $_POST['text'] ?? '', $wer);
                    if ($aktion === 'bs-abschliessen') qm_weiter(Ansicht::u('/besprechung', ['b' => $bid, 'r' => 'abschluss-' . $bid]));
                    qm_weiter(Ansicht::u('/besprechung', ['b' => $bid]), $aktion === 'bs-oeffnen' ? 'bs-offen' : 'gespeichert');
                case 'bs-absagen':
                    $darf($r['vorlegen']);
                    Besprechung::absagen($bid = (int)($_POST['id'] ?? 0));
                    qm_weiter(Ansicht::u('/besprechung', ['r' => 'absage-' . $bid]));
                case 'bs-absage-zurueck':
                    $darf($r['vorlegen']);
                    Besprechung::absageZurueck($bid = (int)($_POST['id'] ?? 0));
                    qm_weiter(Ansicht::u('/besprechung', ['b' => $bid]), 'bs-offen');
                case 'bs-erledigt':
                case 'bs-offen':
                    $darf(Besprechung::aufgabe($aid = (int)($_POST['id'] ?? 0))['login'] === $wer['login'] || $r['schreiben'] || $r['vorlegen']);
                    Besprechung::erledigt($aid, $aktion === 'bs-erledigt', $wer);
                    qm_weiter($aktion === 'bs-erledigt' ? Ansicht::u('/besprechung', ['r' => 'erledigt-' . $aid]) : $base . '/besprechung#aufgaben');
                case 'bs-gelesen':
                    Besprechung::gelesen($bid = (int)($_POST['id'] ?? 0), $wer);
                    // Wartet noch etwas in der Lesemappe, dorthin; sonst bleibt das Protokoll stehen.
                    qm_weiter(Dokumente::lesemappe($wer['login']) || Besprechung::zuLesen($wer['login']) ? $base . '/#mappe' : Ansicht::u('/besprechung', ['b' => $bid]), 'gelesen');
                case 'kuehl-antwort':
                    $darf($r['kuehlschrank']);
                    $ids = array_map('intval', is_array($_POST['ereignis'] ?? null) ? $_POST['ereignis'] : []);
                    $kid = (int)($_POST['k'] ?? 0);
                    $erstes = Kuehl::ereignis($ids[0] ?? 0);
                    $tag = $erstes ? date('Y-m-d', $erstes['beginn']) : '';
                    $hier = Ansicht::u('/kuehlschrank', ['k' => $kid, 'tag' => $tag]);   // bei einer Fehlermeldung zurück zum selben Tag
                    Kuehl::antworten($ids, is_array($_POST['wahl'] ?? null) ? $_POST['wahl'] : [], is_string($_POST['text'] ?? null) ? $_POST['text'] : '', $wer);
                    // Gleich die nächste offene Frage dieses Kühlschranks; sonst bleibt der Tag mit der Antwort stehen
                    $offen = ($_POST['aendern'] ?? '') === '1' ? [] : Kuehl::offen($kid);
                    qm_weiter($offen ? Ansicht::u('/kuehlschrank', ['k' => $kid, 'tag' => date('Y-m-d', $offen[0]['beginn'])]) : $hier, $offen ? 'kuehl-weiter' : 'kuehl-antwort');
                case 'kuehl-speichern':
                    $darf($r['kuehlschrank']);
                    $kid = (int)($_POST['id'] ?? 0);
                    $neu = $kid === 0;
                    $kid = Kuehl::speichern($kid, $_POST, $r['admin'] && ($_POST['rueckwirkend'] ?? '') === '1');
                    KuehlEingang::melden();
                    qm_weiter($neu ? Ansicht::u('/kuehlschrank', ['k' => $kid]) : $base . '/kuehlschrank/einstellungen', $neu ? 'kuehl-neu' : 'kuehl-gespeichert');
                case 'kuehl-aus':
                    $darf($r['kuehlschrank']);
                    Kuehl::stilllegen((int)($_POST['id'] ?? 0), ($_POST['aus'] ?? '') === '1');
                    KuehlEingang::melden();
                    qm_weiter($base . '/kuehlschrank/einstellungen', ($_POST['aus'] ?? '') === '1' ? 'kuehl-aus' : 'kuehl-an');
                case 'kuehl-loeschen':
                    $darf($r['admin']);
                    Kuehl::loeschen((int)($_POST['id'] ?? 0));
                    KuehlEingang::melden();
                    qm_weiter($base . '/kuehlschrank/einstellungen', 'kuehl-weg');
                case 'kuehl-jahre':
                    $darf($r['admin']);
                    Kuehl::jahreSetzen($_POST['jahre'] ?? '');
                    qm_weiter($base . '/kuehlschrank/einstellungen#aufbewahrung', 'gespeichert');
                case 'kuehl-bestaetigen':
                    $darf($r['kuehlschrank']);
                    @set_time_limit(110);
                    $e = KuehlEingang::bestaetigen((int)($_POST['id'] ?? 0), is_array($_POST['wahl'] ?? null) ? $_POST['wahl'] : [], $wer);
                    if (in_array($e['status'], ['wartet', 'fehler'], true)) qm_weiter($hier, '', $e['text']);
                    $naechste = KuehlEingang::wartende()[0]['id'] ?? 0;
                    qm_weiter($naechste ? Ansicht::u('/kuehlschrank/datei', ['id' => (int)$naechste]) : Ansicht::u('/kuehlschrank', ['k' => $e['kuehlschrank']]), $naechste ? 'kuehl-datei-weiter' : ($e['status'] === 'beleg' ? 'kuehl-beleg' : (str_contains($e['text'], 'vorhandenen gelten') ? 'kuehl-eingelesen-anders' : 'kuehl-eingelesen')));
                case 'kuehl-verwerfen':
                    $darf($r['kuehlschrank']);
                    KuehlEingang::verwerfen((int)($_POST['id'] ?? 0));
                    $naechste = KuehlEingang::wartende()[0]['id'] ?? 0;
                    qm_weiter($naechste ? Ansicht::u('/kuehlschrank/datei', ['id' => (int)$naechste]) : $base . '/kuehlschrank', 'kuehl-verworfen');
                case 'kuehl-zuruecknehmen':
                    $darf($r['admin']);
                    KuehlEingang::zuruecknehmen((int)($_POST['id'] ?? 0), $wer);
                    qm_weiter($base . '/kuehlschrank/einstellungen#dateien', 'kuehl-zurueck');
                case 'kuehl-beleg-loeschen':
                    $darf($r['kuehlschrank']);
                    KuehlEingang::belegLoeschen((int)($_POST['id'] ?? 0));
                    qm_weiter($base . '/kuehlschrank/einstellungen#dateien', 'kuehl-beleg-weg');
                default:
                    [$ziel, $ok] = Seiten::aktion($aktion, $_POST, $r, $wer, $k) ?? throw new InvalidArgumentException('Unbekannte Aktion.');
                    qm_weiter($ziel, $ok);
            }
        } catch (InvalidArgumentException $e) {
            qm_weiter($hier, '', $e->getMessage());
        }
    }

    header('Cache-Control: no-store');
    if ($seite === '/kuehlschrank/druck' || $seite === '/kuehlschrank/nachweis.pdf') {
        $ks = Kuehl::kuehlschrank((int)($_GET['k'] ?? 0));
        $monat = $_GET['monat'] ?? null;
        if (!$ks || !Kuehl::monatGueltig($monat) || $monat > date('Y-m', Kuehl::jetzt())) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        $n = Kuehl::nachweis($ks, $monat);
        if ($seite === '/kuehlschrank/nachweis.pdf') {
            $pdf = KuehlNachweis::pdf($n, $k->praxis());
            header('Content-Type: application/pdf');
            header("Content-Security-Policy: default-src 'none'; sandbox");
            header('Content-Disposition: attachment; filename="Kuehlschrank-' . (trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', strtr($ks['name'], ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue'])), '-') ?: 'Nachweis') . '-' . $monat . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
            exit;
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo KuehlNachweis::html($n, $k->praxis());
        exit;
    }
    if ($seite === '/befragung/druck') {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo BefragungAnsicht::druck((string)($_GET['zeit'] ?? ''), $k->praxis());
        exit;
    }
    if ($seite === '/besprechung/druck') {
        $b = Besprechung::eine((int)($_GET['b'] ?? 0));
        if (!$b || $b['stand'] === 'entfallen') { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo BesprechungAnsicht::druck($b, $k->praxis(), $k->personen());
        exit;
    }
    if ($seite === '/fehler/druck' || $seite === '/fehler/team') {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo $seite === '/fehler/druck' ? FehlerbuchAnsicht::druck($_GET['zeit'] ?? '', $k->praxis()) : FehlerbuchAnsicht::druckTeam($k->praxis());
        exit;
    }
    if (isset(Seiten::PFADE[$seite]) && str_ends_with($seite, '/druck')) {
        $d = Seiten::druck($seite, $_GET, $k);
        if ($d === null) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo $d;
        exit;
    }
    if ($seite === 'druck') {
        $v = isset($_GET['v']) && ($r['schreiben'] || $r['vidieren'] || $r['vorlegen']) ? Dokumente::version((int)$_GET['v']) : null;
        if (!$v || (int)$v['dokument'] !== $dokId || !in_array($v['status'], ['freigegeben', 'ersetzt'], true)) $v = $dok['gueltig'] !== null ? Dokumente::version((int)$dok['gueltig']) : null;
        if (!$v) { http_response_code(404); echo 'Keine freigegebene Fassung.'; exit; }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');
        echo Ansicht::druck($dok, $v, $k->praxis());
        exit;
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(qm_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $meldung = $fehler === null && $dokId && in_array($ok, ['gelesen-weiter', 'vidiert-weiter'], true) ? Ansicht::weiter($ok, (int)($_GET['nach'] ?? 0)) : Ansicht::meldung($ok, $fehler);
    if ($konflikt !== null) {
        http_response_code(409);
        $dok = Dokumente::dokument($dokId);
        if (!$dok) { echo 'Dokument nicht gefunden.'; exit; }
        Ansicht::$eingabe = $_POST;
        $_GET['bearbeiten'] = '1';
        $meldung = Ansicht::meldung(null, $konflikt);
    }
    if ($seite === '/kuehlschrank/datei') {
        $datei = KuehlEingang::datei((int)($_GET['id'] ?? 0));
        if (!$datei) { http_response_code(404); echo 'Datei nicht gefunden.'; exit; }
    }
    $inhalt = match ($seite) {
        '/' => Ansicht::start($meldung),
        '/handbuch' => Ansicht::handbuch($_GET, $meldung, $r['vorlegen'] ? $k->personen() : []),
        '/neu' => Ansicht::neu((int)($_GET['ordner'] ?? 0), $meldung, is_string($_GET['geruest'] ?? null) ? $_GET['geruest'] : ''),
        '/import' => Ansicht::import($meldung, (int)($_GET['ordner'] ?? 0)),
        '/befragung' => BefragungAnsicht::seite($_GET, $meldung, $k->personen()),
        '/fehler' => FehlerbuchAnsicht::seite($_GET, $meldung, $r['fehlerbuch'] ? $k->personen() : []),
        '/besprechung' => BesprechungAnsicht::seite($_GET, $meldung, $k->personen()),
        '/kuehlschrank' => KuehlAnsicht::seite($_GET, $meldung),
        '/kuehlschrank/einstellungen' => KuehlAnsicht::einstellungen($_GET, $meldung),
        '/kuehlschrank/datei' => KuehlAnsicht::datei($datei, $meldung),
        'dokument' => Ansicht::dokument($dok, $_GET, $meldung, $r['vorlegen'] ? $k->personen() : []),
        default => Seiten::zeigen($seite, $_GET, $meldung, $k),
    };
    echo $k->rahmen('QM', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf())]);
} catch (Throwable $e) {
    error_log('qm: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Das QM-Handbuch ist gerade nicht erreichbar.';
}
