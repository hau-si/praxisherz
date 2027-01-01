<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Doku“ (nginx → php-fpm als ph-doku). Die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer, Rolle und Rechte
 * als PRAXISHERZ_* übergeben. Ausnahme: POST /starter/doku (Arbeitsplatz-Starter, von der Basis geprüft).
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDoku\{Akte, Ansicht, Anweisung, Aufgaben, AufgabenModul, Aufnahmen, Bestaetigung, Entwurf, Ki, Konflikt, Sitzungen, Start, Unvollstaendig, Woerter, Zuordnung};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: microphone=(self), camera=(), geolocation=()');
header_remove('X-Powered-By');
$base = doku_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$json = static function (array $d, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
/** Roher Körper (in Tests auf der Kommandozeile über $GLOBALS['doku_eingabe']). */
$roh = static fn(int $max): string => isset($GLOBALS['doku_eingabe']) ? substr((string)$GLOBALS['doku_eingabe'], 0, $max + 1) : (string)file_get_contents('php://input', false, null, 0, $max + 1);

if (($_SERVER['PRAXISHERZ_OEFFENTLICH'] ?? '') === 'starter') {
    // POST /starter/doku: nur mit der Prüfung der Basis (auth_request), nie direkt aus dem Browser.
    header('Referrer-Policy: no-referrer');
    try {
        if (($_SERVER['PRAXISHERZ_STARTER_GEPRUEFT'] ?? '') !== '1') $json(['error' => 'Starter nicht autorisiert.'], 401);
        if ($methode !== 'POST') $json(['error' => 'POST erforderlich.'], 405);
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '') $json(['error' => 'Nur für den Arbeitsplatz-Starter.'], 403);
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) $json(['error' => 'JSON erforderlich.'], 415);
        $koerper = $roh(32768);
        $eingabe = strlen($koerper) <= 32768 ? json_decode($koerper, true) : null;
        if (!is_array($eingabe)) $json(['error' => 'Ungültige Anfrage.'], 400);
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        // Zuerst GDT; der FHIR-Zugang wird nur gebaut, wenn der Aufruf wirklich darüber kam (ohne T2med-API gibt es keine Verbindung)
        if (PraxisherzGdt::istAufruf(doku_modul(), $eingabe)) $json(Start::ausGdt(doku_modul(), $eingabe, $host));
        $json(Start::anlegen(doku_modul(), $eingabe, doku_fhir(), $host));
    } catch (PDOException $e) {
        error_log('doku starter: ' . get_class($e));
        $json(['error' => 'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.'], 500);
    } catch (InvalidArgumentException | RuntimeException $e) {
        $json(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('doku starter: ' . get_class($e));
        $json(['error' => 'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.'], 500);
    }
}

function doku_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, doku_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Texte nur mit Unterschrift der Sitzung. $zahl: Die Zahl offener Aufgaben kann sich geändert haben. */
function doku_weiter(string $ziel, string $ok = '', string $fehler = '', bool $zahl = false): never {
    if ($zahl) AufgabenModul::melden();
    $text = mb_substr($fehler !== '' ? $fehler : $ok, 0, 500);
    [$ort, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    if ($text !== '') $ort .= (str_contains($ort, '?') ? '&' : '?') . http_build_query([($fehler !== '' ? 'fehler' : 'ok') => $text, 'z' => doku_zeichen($text)]);
    $ort .= $anker !== '' ? '#' . $anker : '';
    $GLOBALS['doku_ort'] = $ort;   // für die Seitentests
    header('Location: ' . $ort, true, 303);
    exit;
}

/** Stand eines Gesprächs für die offene Seite; Texte nur, wenn sie eine andere Fassung haben als dort. */
function doku_stand(PraxisherzModul $k, array $s, int $g, int $e, string $fenster): array {
    $wer = ['p' => Zuordnung::marke($s), 'zeile' => Ansicht::zeile($s, true)];
    if ($s['stand'] === 'uebertragen') { [$t, $art] = Akte::gdtStand($k, $s); return ['ok' => true, 'fertig' => true, 'gdt' => $t, 'gdt_art' => $art, 'gdt_offen' => $s['gdt'] !== '' && $s['gdt_stand'] === '', 'danach' => Ansicht::danachKi($k, $s), 'danach_wartet' => $s['a_stand'] === 'wartet']; }
    $zahlen = Entwurf::neueZahlen($s['entwurf'], Sitzungen::gesagt($s));
    return $wer + ['ok' => true, 'g' => (int)$s['g_nr'], 'e' => (int)$s['e_nr'], 'wartet' => Ansicht::wartet($s), 'fest' => Sitzungen::hoertGespraech($s), 'danach' => Ansicht::danachKi($k, $s), 'diktat' => (object)Ansicht::diktatStand($s), 'lage' => Ansicht::lage($k, $s, $fenster), 'neu' => Ansicht::neuKnopf($k, $s), 'grund' => Akte::hindernis($k, $s), 'ohne_patient' => (int)$s['probe'] === 1,
        'ohne' => Ansicht::ohneSprecher($s['gespraech']), 'zahlen' => array_map(Ansicht::zahlenText(...), $zahlen)]
        + ((int)$s['g_nr'] !== $g ? ['gespraech' => $s['gespraech']] : []) + ((int)$s['e_nr'] !== $e ? ['entwurf' => array_intersect_key($s['entwurf'], Entwurf::FELDER)] : []);
}

try {
    // Feste Dateien zuerst, vor jeder anderen Arbeit
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden(dirname(__DIR__) . '/public/assets', $m[1], ['css', 'js']);
    $k = doku_modul();
    $r = [];
    foreach (['aufnehmen', 'uebertragen', 'einstellungen', 'aufgaben'] as $x) $r[$x] = $k->recht($x);
    $r['aufnehmen'] = $r['aufnehmen'] || $r['uebertragen'];          // wer übertragen darf, muss den Entwurf auch sehen
    $empfang = $r['aufgaben'];                                       // Hinweis nur für die, die sie erledigen
    $r['aufgaben'] = $r['aufgaben'] || $r['aufnehmen'];              // wer Aufgaben vergibt, darf nachsehen, was daraus wurde
    if (!array_filter($r)) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        // Für Seitenleiste und Startseite der Basis: nur Zahlen, keine Namen.
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $o = [];
        if ($r['aufnehmen']) {
            $z = Sitzungen::zahlen();
            if ($z['gdt'] > 0) $o[] = ['titel' => 'Gesprächsnotiz nicht in T2med', 'text' => $z['gdt'] === 1 ? 'Ein Eintrag wurde am PC nicht für T2med geschrieben.' : $z['gdt'] . ' Einträge wurden am PC nicht für T2med geschrieben.', 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => $z['gdt'], 'link' => '/doku/?b=offen'];
            if ($z['bald'] > 0) $o[] = ['titel' => 'Gesprächsnotizen werden bald gelöscht', 'text' => ($z['bald'] === 1 ? 'Ein Entwurf ist' : $z['bald'] . ' Entwürfe sind') . ' noch nicht übertragen und wird in höchstens ' . Sitzungen::TAGE_HINWEIS . ' Tagen gelöscht.', 'marke' => '', 'stufe' => 'warn', 'zahl' => $z['bald'], 'link' => '/doku/?b=offen'];
            elseif ($z['offen'] > 0) $o[] = ['titel' => $z['offen'] === 1 ? '1 Gesprächsnotiz offen' : $z['offen'] . ' Gesprächsnotizen offen', 'text' => 'Noch nicht in die Akte übertragen.', 'marke' => '', 'stufe' => 'warn', 'zahl' => $z['offen'], 'link' => '/doku/?b=offen'];
        }
        if ($empfang && ($n = Aufgaben::zahl()) > 0) $o[] = ['titel' => $n === 1 ? '1 Aufgabe aus dem Sprechzimmer' : $n . ' Aufgaben aus dem Sprechzimmer', 'text' => 'Nach einem Gespräch an den Empfang gegeben, noch nicht erledigt.', 'marke' => '', 'stufe' => 'warn', 'zahl' => $n, 'link' => '/doku/aufgaben'];
        $json(['hinweise' => $o]);
    }
    if ($rel === '/patient-uebergabe' || $rel === '/uebergabe-einloesen') {
        // Patient im selben Tab an ein anderes Modul geben bzw. von dort übernehmen (PraxisherzUebergabe der Basis)
        if ($methode !== 'POST' || !$r['aufnehmen'] || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        $feld = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
        try {
            $json($rel === '/patient-uebergabe' ? ['code' => Start::uebergeben($k, $feld('ziel'), $feld('kontext'))] : ['patient' => Start::fuersTab(Start::ausUebergabe($k, $feld('von'), $feld('code'), doku_fhir(...)))]);
        } catch (PDOException $e) {
            throw $e;
        } catch (InvalidArgumentException | RuntimeException $e) {
            $json(['error' => $e->getMessage()], 409);
        }
    }
    if ($rel === '/start-einloesen') {
        if ($methode !== 'POST' || !$r['aufnehmen'] || $fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) $json(['error' => 'Nicht erlaubt.'], 403);
        $p = Start::einloesen($k, is_string($_POST['code'] ?? null) ? $_POST['code'] : '');
        if (!$p) $json(['error' => 'Startlink abgelaufen oder schon verwendet. Bitte erneut aus T2med öffnen.'], 410);
        if (isset($p['fehler'])) $json(['error' => $p['fehler']], 502);
        $id = Sitzungen::fuerAufruf($k, $p, $wer);
        $json(['ziel' => Ansicht::u('/', ['s' => $id]), 'patient' => Start::fuersTab($p)] + (Aufnahmen::vonSelbst($k, $id) ? ['aufnehmen' => $id] : []));
    }
    if (in_array($rel, ['/neu', '/zuordnen', '/nachsehen', '/speichern', '/aufnahme-start', '/aufnahme-teil', '/aufnahme-ende'], true)) {
        if ($methode !== 'POST' || !$r['aufnehmen']) $json(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            if ($rel === '/aufnahme-teil') {
                // Roher Ton; wozu er gehört, steht in Kopfzeilen, nie in der Adresse
                $kopf = static fn(string $n): string => (string)($_SERVER['HTTP_X_DOKU_' . $n] ?? '');
                if (!ctype_digit($kopf('NR')) || !ctype_digit($kopf('VON'))) $json(['error' => 'Ungültige Anfrage.'], 400);
                $json(['ok' => true, 'da' => Aufnahmen::teil($kopf('S'), (int)$kopf('NR'), (int)$kopf('VON'), $roh(Aufnahmen::TEIL_MAX))]);
            }
            $koerper = $roh(2 * 1024 * 1024);
            $e = strlen($koerper) <= 2 * 1024 * 1024 ? json_decode($koerper, true) : null;
            // Patient dieses Tabs aus T2med: Dann zählt, was T2med genannt hat, und der Eintrag geht über diesen Aufruf zurück
            $aufruf = $rel === '/neu' && is_string($e['kontext'] ?? null) && $e['kontext'] !== '' ? Start::patient($k, $e['kontext']) : null;
            if ($aufruf && !Zuordnung::passt($aufruf, $e['patient'] ?? null)) $aufruf = null;
            $patient = !$aufruf && is_array($e) && isset($e['patient']) ? Zuordnung::pruefen($e['patient']) : null;
            if ($rel === '/neu' && is_array($e)) {
                $s = Sitzungen::eins($k, Sitzungen::anlegen($k, $aufruf ?? $patient, $aufruf ? $e['kontext'] : '', $wer));
                $json(['s' => $s['id']] + doku_stand($k, $s, 1, 1, ''));
            }
            if (!is_array($e) || !is_string($e['s'] ?? null)) $json(['error' => 'Ungültige Anfrage.'], 400);
            $zahl = static fn(string $n): int => is_int($e[$n] ?? null) ? $e[$n] : 0;
            $fenster = is_string($e['fenster'] ?? null) ? $e['fenster'] : '';
            if ($rel === '/aufnahme-start') {
                $nr = Aufnahmen::beginnen($k, $e['s'], $fenster, ($e['einverstanden'] ?? false) === true, $wer, null, is_string($e['ziel'] ?? null) ? $e['ziel'] : '');
                Ki::markeSetzen();
                $json(['ok' => true, 'nr' => $nr]);
            }
            if ($rel === '/aufnahme-ende') {
                Aufnahmen::beenden($e['s'], $zahl('nr'), $zahl('laenge'));
                Ki::lauf($k, $e['s']);
            }
            if ($rel === '/speichern') {
                if (is_string($e['gespraech'] ?? null)) Sitzungen::gespraechSpeichern($k, $e['s'], $e['gespraech'], $zahl('g'));
                if (is_array($e['felder'] ?? null)) Sitzungen::entwurfSpeichern($k, $e['s'], $e['felder'], $zahl('e'), null, is_array($e['vorher'] ?? null) ? $e['vorher'] : null);
            }
            if ($rel === '/zuordnen') Sitzungen::zuordnen($k, $e['s'], $patient, is_string($e['vorher'] ?? null) ? $e['vorher'] : '');
            if ($rel === '/nachsehen') { Ki::lauf($k, $e['s']); Akte::quittungen($k, $e['s']); }
            $s = Sitzungen::eins($k, $e['s']);
            if (!$s) $json(['error' => 'Dieses Gespräch gibt es nicht mehr.'], 404);
            $json(doku_stand($k, $s, $zahl('g'), $zahl('e'), $fenster));
        } catch (Unvollstaendig $x) {
            $json(['error' => $x->getMessage(), 'da' => $x->da], 409);
        } catch (Konflikt $x) {
            $json(['error' => $x->getMessage(), 'konflikt' => true], 409);
        } catch (InvalidArgumentException $x) {
            $json(['error' => $x->getMessage()], 422);
        } catch (PDOException $x) {
            throw $x;
        } catch (RuntimeException $x) {
            $json(['error' => $x->getMessage(), 'erneut' => true], 503);
        }
    }

    if ($rel === '') $rel = '/';
    if ($rel === '/' && !$r['aufnehmen'] && $methode === 'GET') { header('Location: ' . $base . ($r['aufgaben'] ? '/aufgaben' : '/einstellungen'), true, 303); exit; }
    if ($rel === '/offen' && $methode === 'GET') { if (!$r['aufnehmen']) $k->verweigern(); header('Location: ' . Ansicht::u('/', ['b' => 'offen']), true, 303); exit; }      // frühere Adresse
    if (!isset(Ansicht::SEITEN[$rel])) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if (!$r[Ansicht::SEITEN[$rel][2]]) $k->verweigern();

    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $text = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
        $aktion = $text('aktion');
        $id = $text('s');
        $nr = (int)$text('nr');
        $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht.');
        $hier = preg_match('/^[0-9a-f]{32}$/D', $id) ? Ansicht::u('/', ['s' => $id]) : Ansicht::u('/');
        $einst = Ansicht::u('/einstellungen');
        try {
            switch ($rel . ' ' . $aktion) {
                case '/ patient-weg':
                    Sitzungen::zuordnen($k, $id, null, $text('vorher'));
                    doku_weiter($hier, 'Patient entfernt. Die Aufnahme ist noch da; oben können Sie den richtigen Patienten wählen.');
                case '/ uebertragen':
                    $darf($r['uebertragen']);
                    // Der Stand der Seite kommt mit: Erst sichern (auch wenn das Speichern im Hintergrund noch nicht dran war), dann senden
                    $e = is_array($_POST['felder'] ?? null) ? Sitzungen::entwurfSpeichern($k, $id, $_POST['felder'], (int)$text('e_nr')) : (int)$text('e_nr');
                    doku_weiter($hier, Akte::uebertragen($k, doku_fhir(...), $id, $e, $text('geprueft') === '1', $text('p'), $wer));
                case '/ nachgesehen':
                    $darf($r['uebertragen']);
                    $ja = match ($text('wahl')) { 'ja' => true, 'nein' => false, default => throw new InvalidArgumentException('Bitte „Ja“ oder „Nein“ wählen.') };
                    doku_weiter($hier, Akte::nachgesehen($k, doku_fhir(...), $id, $ja, $text('stand'), $wer));
                case '/ wiederoeffnen':
                    $darf($r['uebertragen']);
                    Akte::wiederOeffnen($k, $id);
                    doku_weiter($hier, 'Der Entwurf ist wieder offen. Bitte noch einmal prüfen und übertragen.');
                case '/ loeschen':
                    $da = array_filter(array_merge([], ...array_values(Aufgaben::zum($k, $id))), static fn(array $a): bool => $a['stand'] === 'offen');
                    Sitzungen::loeschen($k, $id);
                    doku_weiter(Ansicht::u('/', ['b' => $text('b') === 'fertig' ? 'fertig' : 'offen']), 'Gespräch und Entwurf gelöscht.' . ($da ? ' Die Aufgaben am Empfang bleiben stehen.' : ''));
                case '/ erneut':
                    Aufnahmen::beenden($id, $nr, null);
                    Ki::markeSetzen();
                    doku_weiter($hier);
                case '/ verwerfen':
                    Aufnahmen::verwerfen($id, $nr);
                    doku_weiter($hier);
                case '/ entwurf':
                    $z = Ki::zustand($k, 'text');
                    if (!$z['an']) throw new InvalidArgumentException($z['grund']);
                    Sitzungen::entwurfBestellen($k, $id, true, (int)$text('e_nr'));
                    Aufgaben::bestellen($k, $id);
                    Ki::markeSetzen();
                    doku_weiter($hier);
                case '/ danach':
                    $n = Aufgaben::geben($k, $id, $text('gabe'), [...(is_array($_POST['punkte'] ?? null) ? $_POST['punkte'] : []), $text('neu')], $text('p'), $wer);
                    doku_weiter($hier . '#gd-danach', $n === 0 ? 'Schon an den Empfang gegeben.' : ($n === 1 ? '1 Aufgabe' : $n . ' Aufgaben') . ' an den Empfang gegeben.', '', true);
                case '/ danach-zurueck':
                    Aufgaben::zuruecknehmen($id, $text('gabe'));
                    doku_weiter($hier . '#gd-danach', 'Zurückgenommen. Am Empfang steht davon nichts mehr.', '', true);
                case '/aufgaben erledigt':
                case '/aufgaben zurueck':
                    $neu = Aufgaben::abhaken((int)$text('id'), $aktion === 'erledigt', $wer);
                    doku_weiter(Ansicht::u('/aufgaben', $aktion === 'zurueck' ? ['b' => 'erledigt'] : []), $aktion === 'erledigt' ? ($neu ? 'Erledigt. Zurückholen geht unter „Erledigt“.' : 'War schon erledigt.') : ($neu ? 'Die Aufgabe ist wieder offen.' : 'Die Aufgabe war schon offen.'), '', true);
                case '/einstellungen danach':
                    $n = Aufgaben::einstellen($text('liste'), $text('ki') === '1', $text('gesehen'));
                    doku_weiter($einst . '#danach', 'Gespeichert: ' . ($n === 1 ? '1 Vorschlag' : $n . ' Vorschläge') . ' der Praxis, Vorschläge der KI ' . (Aufgaben::kiAn() ? 'an.' : 'aus.'));
                case '/einstellungen ki':
                    doku_weiter($einst . '#ki', Ki::speichern($k, $_POST));
                case '/einstellungen anweisung':
                    doku_weiter($einst . '#anweisung', Anweisung::speichern($text('vorgabe') === '1' ? Anweisung::VORGABE : $text('text'), $text('freigeben') === '1', $wer, null, $text('gesehen')));
                case '/einstellungen anweisung-sperren':
                    Anweisung::sperren();
                    doku_weiter($einst . '#anweisung', 'Freigabe zurückgenommen. Die KI schreibt keine Entwürfe mehr.');
                case '/einstellungen woerter':
                    $n = Woerter::speichern($text('text'), $text('gesehen'));
                    doku_weiter($einst . '#woerter', $n === 0 ? 'Gespeichert. Die Liste ist leer.' : 'Gespeichert: ' . ($n === 1 ? '1 Wort' : $n . ' Wörter') . '. Gilt ab der nächsten Aufnahme.');
                case '/einstellungen von-selbst':
                    Bestaetigung::vonSelbstSchalten($k, $text('an') === '1');
                    doku_weiter($einst . '#von-selbst', $text('an') === '1' ? 'Eingeschaltet. Gilt ab dem nächsten Aufruf aus T2med.' : 'Die Aufnahme beginnt nur noch mit „Aufnahme starten“.');
                case '/einstellungen bestaetigung':
                    Bestaetigung::schalten($k, $text('art'), $text('an') === '1', $wer);
                    doku_weiter($einst . '#bestaetigungen', $text('an') === '1' ? 'Der Haken wird wieder verlangt.' : 'Der Haken ist ausgeschaltet.');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (PDOException $e) {
            throw $e;
        } catch (InvalidArgumentException | RuntimeException $e) {
            doku_weiter($rel === '/einstellungen' ? $einst . '#' . (['ki' => 'ki', 'woerter' => 'woerter', 'danach' => 'danach', 'von-selbst' => 'von-selbst', 'bestaetigung' => 'bestaetigungen'][$aktion] ?? 'anweisung') : ($rel === '/aufgaben' ? Ansicht::u('/aufgaben') : $hier), '', $e->getMessage());
        }
    }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $text = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : (is_string($_GET['fehler'] ?? null) ? $_GET['fehler'] : '');
    $echt = $text !== '' && is_string($_GET['z'] ?? null) && hash_equals(doku_zeichen($text), $_GET['z']);
    $meldung = $echt ? Ansicht::meldung(isset($_GET['ok']) ? $text : '', isset($_GET['ok']) ? '' : $text) : '';
    if ($rel === '/einstellungen') $inhalt = Ansicht::einstellungen($k);
    elseif ($rel === '/aufgaben') $inhalt = Ansicht::aufgaben($k, ($_GET['b'] ?? '') === 'erledigt' ? 'erledigt' : 'offen');
    else {
        $s = is_string($_GET['s'] ?? null) ? Sitzungen::eins($k, $_GET['s']) : null;
        if (!$s && isset($_GET['s'])) $meldung .= Ansicht::meldung('', 'Dieses Gespräch gibt es nicht mehr.');
        Ansicht::$ab = is_string($_GET['ab'] ?? null) && preg_match('/^\d{1,7}$/D', $_GET['ab']) ? (int)$_GET['ab'] : 0;
        $inhalt = Ansicht::seite($k, $s, in_array($_GET['b'] ?? '', ['offen', 'fertig'], true) ? $_GET['b'] : '');
    }
    echo $k->rahmen('Doku', Ansicht::kopfzeile($rel) . $meldung . $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf()]);
} catch (Throwable $e) {
    error_log('doku: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    if (str_starts_with($rel, '/aufnahme-') || in_array($rel, ['/neu', '/zuordnen', '/nachsehen', '/speichern', '/start-einloesen', '/patient-uebergabe', '/uebergabe-einloesen'], true)) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => 'Doku ist gerade nicht erreichbar.', 'erneut' => true], JSON_UNESCAPED_UNICODE); }
    else echo 'Doku ist gerade nicht erreichbar.';
}
