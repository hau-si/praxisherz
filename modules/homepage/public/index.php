<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Homepage“ (nginx → php-fpm als ph-homepage). Die Basis hat die Anmeldung vorher geprüft (auth_request)
 * und Benutzer, Rolle und Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzHomepage\{Anfragen, Bewerbungen, Bewertung, Google, Oeffnung, Ansicht, Homepage, Speicher, Mitteilungen, Texte, Zeiten};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = hp_basis();
$path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rel = str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : '/';
$methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

function hp_zeichen(string $text): string { return substr(hash_hmac('sha256', 'meldung:' . $text, hp_modul()->csrf()), 0, 32); }

/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Fehlertexte nur mit Unterschrift der Sitzung. */
function hp_weiter(string $ziel, string $ok = '', string $fehler = '', string $anker = ''): never {
    $fehler = mb_substr($fehler, 0, 300);
    $q = array_filter(['ok' => $ok, 'fehler' => $fehler, 's' => $fehler !== '' ? hp_zeichen($fehler) : '']);
    $ziel = preg_replace('/[?&](ok|fehler|s)=[^&#]*/', '', $ziel) ?? $ziel;
    // Für die Seitentests (CLI kennt keine gesendeten Kopfzeilen) zusätzlich merken.
    $GLOBALS['hp_weiter'] = $ziel . ($q ? (str_contains($ziel, '?') ? '&' : '?') . http_build_query($q) : '') . $anker;
    header('Location: ' . $GLOBALS['hp_weiter'], true, 303);
    exit;
}

try {
    $k = hp_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit (PraxisherzDatei der Basis: mit ?v=<Prüfsumme> ein Jahr im Browser, ETag, gepackt).
    // Wer keinen Zugang zum Modul hat, hat die Basis schon abgewiesen; die Dateien enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['mitteilungen' => $k->recht('mitteilungen'), 'admin' => $k->istAdmin()];
    if (!$r['mitteilungen'] && !$r['admin']) $k->verweigern();
    $wer = $k->benutzer();
    if ($wer === '') $k->verweigern();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    Ansicht::$praxisName = $k->praxis()['name'];
    if (method_exists($k, 'internet')) { Ansicht::$internet = $k->internet(); Anfragen::praxisMerken(Ansicht::$internet); }   // ältere Basis: nur eigene Adressen
    Bewerbungen::praxisMerken($k->praxis());   // für die Angaben der Jobsuche (der Hintergrunddienst kennt die Praxis nicht)
    Ansicht::$zeiten = Zeiten::hinweise($k);
    Ansicht::$zeitenDa = Zeiten::paket($k) !== null;
    Ansicht::$google = Google::verbindung($k) !== null ? (Google::stand($k) ?? ['zeit' => 0, 'ok' => true, 'meldung' => '', 'beitraege' => []]) : null;
    Ansicht::$googleVerbindung = Google::verbindung($k);
    Ansicht::$googleWartet = Google::wartet($k);
    Ansicht::$googleWartetSeit = Google::wartetSeit($k);
    // Schreibende Anfragen nur von dieser Seite (zusätzlich zur CSRF-Marke).
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        // Für Seitenleiste und Morgenübersicht der Basis: Stand der Übertragung an die Homepage (keine Inhalte).
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
        echo json_encode(['hinweise' => array_merge($r['admin'] ? Homepage::schluesselHinweise(hp_basis()) : [], Homepage::hinweise(hp_basis()), $r['admin'] ? Anfragen::hinweise(hp_basis()) : [], $r['admin'] ? Bewerbungen::hinweise(hp_basis()) : [], $r['admin'] ? Google::hinweise($k, hp_basis()) : [])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (preg_match('#^/plugin-dateien/(hinweise\.css|oeffnung\.js)$#D', $rel, $m)) {
        // Stil und Skript des WordPress-Plugins für die Vorschau der Öffnungszeiten-Karte (feste Liste)
        header('Content-Type: ' . (str_ends_with($m[1], '.css') ? 'text/css' : 'text/javascript') . '; charset=utf-8');
        header('Cache-Control: private, max-age=3600');
        readfile($root . '/wordpress/praxisherz-hinweise/' . $m[1]);
        exit;
    }
    if ($rel === '/plugin.zip') {
        if (!$r['admin']) $k->verweigern();
        $zip = Homepage::pluginZip();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="praxisherz-hinweise.zip"');
        header('Content-Length: ' . strlen($zip));
        header('Cache-Control: no-store');
        echo $zip;
        exit;
    }
    if ($rel === '/ki-entwurf') {
        // Mitteilung von der KI entwerfen lassen (Assistent der Basis). JSON, Suite-CSRF im Kopf, Recht „mitteilungen“.
        $antwort = static function (array $d, int $code): never { header('Content-Type: application/json; charset=utf-8'); http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
        if ($methode !== 'POST') $antwort(['error' => 'Nur POST.'], 405);
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $antwort(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        if (!$r['mitteilungen']) $antwort(['error' => 'Dafür fehlt Ihnen das Recht.'], 403);
        if (!class_exists('PraxisherzKiEntwurf')) $antwort(['error' => 'Dafür ist eine neuere Basis nötig (Einrichtung → Updates).'], 422);
        $ki = \PraxisherzHomepage\KiEntwurf::class;
        \PraxisherzKiEntwurf::route($k, $ki::ANWEISUNG, [$ki, 'pruefen'], static function (array $e) use ($ki, $wer, $base): string { $id = $ki::speichern($e, $wer); return $base . '/?id=' . $id . '&ok=ki#m' . $id; });
    }
    if ($rel === '/vorschau') {
        // Vorschau beim Tippen: Formular (noch nicht gespeichert) an Stelle der gespeicherten Mitteilung zeigen.
        if ($methode !== 'POST') { http_response_code(405); exit; }
        if ($fremd || !$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen.'; exit; }
        $datum = is_string($_POST['datum'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $_POST['datum']) ? $_POST['datum'] : Mitteilungen::heute();
        $alle = Mitteilungen::alle();
        $bearbeitet = null;
        if ($r['mitteilungen'] && isset($_POST['art'])) {
            $id = (int)($_POST['id'] ?? 0);
            $neu = ['id' => $id ?: 999999999, 'aktiv' => true] + Mitteilungen::ausFormular($_POST, false);
            $bearbeitet = $neu['id'];
            $ersetzt = false;
            foreach ($alle as $i => $m) if ($m['id'] === $id) { $alle[$i] = $neu; $ersetzt = true; }
            if (!$ersetzt) $alle[] = $neu;
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo Ansicht::vorschau(Ansicht::darstellungen($alle, $datum, $bearbeitet), $datum);
        exit;
    }

    if ($rel === '') $rel = '/';
    if (!in_array($rel, ['/', '/oeffnungszeiten', '/einrichtung'], true)) { http_response_code(404); echo 'Nicht gefunden.'; exit; }
    if ($rel === '/einrichtung' && !$r['admin']) $k->verweigern();

    if ($methode === 'POST') {
        if ($fremd || !$k->csrfGueltig($_POST['praxisherz-csrf'] ?? null)) { http_response_code(403); echo 'Sitzung abgelaufen. Bitte die Seite neu laden.'; exit; }
        $aktion = (string)($_POST['aktion'] ?? '');
        $hier = $base . ($rel === '/' ? '/' : $rel);
        $id = (int)($_POST['id'] ?? 0);
        try {
            $darf = static fn(bool $b) => $b ?: throw new InvalidArgumentException('Dafür fehlt Ihnen das Recht.');
            switch ($aktion) {
                case 'anlegen':
                    $darf($r['mitteilungen']);
                    $neu = Mitteilungen::speichern(0, $_POST, $wer, !empty($_POST['sofort']));
                    Homepage::nachAenderung($k);
                    hp_weiter($base . '/', 'angelegt', '', '#m' . $neu);
                case 'speichern':
                    $darf($r['mitteilungen']);
                    Mitteilungen::speichern($id, $_POST, $wer);
                    Homepage::nachAenderung($k);
                    hp_weiter($base . '/?id=' . $id, 'gespeichert', '', '#m' . $id);
                case 'schalten':
                    $darf($r['mitteilungen']);
                    Mitteilungen::schalten($id, ($_POST['an'] ?? '') === '1', $wer);
                    Homepage::nachAenderung($k);
                    hp_weiter($base . '/', ($_POST['an'] ?? '') === '1' ? 'an' : 'aus', '', '#m' . $id);
                case 'loeschen':
                    $darf($r['mitteilungen']);
                    Mitteilungen::loeschen($id);
                    Homepage::nachAenderung($k);
                    hp_weiter($base . '/', 'geloescht');
                case 'uebertragen':
                    $darf($r['mitteilungen'] || $r['admin']);
                    $s = Homepage::uebertragen($k);
                    hp_weiter($hier, $s['ok'] ? 'uebertragen' : '', $s['ok'] ? '' : $s['meldung'], $rel === '/einrichtung' ? '#verbindung' : '');
                case 'zeiten':
                    $darf($r['mitteilungen']);
                    Zeiten::speichern($_POST);
                    Homepage::nachAenderung($k);
                    hp_weiter($base . '/', 'zeiten');
                case 'einrichten':
                    $darf($r['admin']);
                    Homepage::einrichten($k, (string)($_POST['url'] ?? ''), (string)($_POST['schluessel'] ?? ''));
                    $s = Homepage::uebertragen($k);
                    hp_weiter($base . '/einrichtung', $s['ok'] ? 'eingerichtet' : '', $s['ok'] ? '' : $s['meldung'], '#verbindung');
                case 'anfrage':
                    // Online-Anfrage (Rezept, Überweisung, Sonstiges): Einstellungen speichern und mit dem Schlüssel an die Homepage übertragen.
                    $darf($r['admin']);
                    Anfragen::speichern($k, !empty($_POST['aktiv']), !empty($_POST['knopf']), is_array($_POST['arten'] ?? null) ? $_POST['arten'] : [],
                        is_string($_POST['termin'] ?? null) ? $_POST['termin'] : '', !empty($_POST['kachel']));
                    $s = Homepage::eingerichtet() ? Homepage::uebertragen($k) : ['ok' => true];
                    hp_weiter($base . '/einrichtung', $s['ok'] ? 'anfrage' : '', $s['ok'] ? '' : $s['meldung'], '#anfrage');
                case 'bewertung':
                    // Knopf „Praxis bewerten“: führt auf die anonyme Bewertung des Moduls Fragebogen.
                    $darf($r['admin']);
                    Bewertung::speichern(!empty($_POST['aktiv']), !empty($_POST['knopf']), is_string($_POST['text'] ?? null) ? $_POST['text'] : null);
                    $s = Homepage::eingerichtet() ? Homepage::uebertragen($k) : ['ok' => true];
                    hp_weiter($base . '/einrichtung', $s['ok'] ? 'bewertung' : '', $s['ok'] ? '' : $s['meldung'], '#bewertung');
                case 'texte':
                    // Texte und Anzeige auf der Homepage: je Thema der Einstellungen ein Formular.
                    $darf($r['admin']);
                    $teil = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
                    $recht = Texte::speichern($teil, $_POST);
                    $s = ['ok' => true];
                    if (Homepage::eingerichtet()) {
                        Speicher::setzen('ausstehend', '1');
                        $s = Homepage::uebertragen($k);
                    }
                    hp_weiter($base . '/einrichtung', $s['ok'] ? ($recht ? 'texte-recht' : 'texte') : '', $s['ok'] ? '' : 'Gespeichert, aber nicht übertragen: ' . $s['meldung'], '#texte-' . $teil);
                case 'google':
                    // Beiträge im Google-Unternehmensprofil (Entwurf C): Regel speichern und gleich ablegen.
                    $darf($r['admin']);
                    Google::speichern($_POST);
                    Google::abgleich($k);
                    hp_weiter($base . '/einrichtung', 'google', '', '#google');
                case 'schluessel-gesehen':
                    $darf($r['admin']);
                    Homepage::schluesselGesehen();
                    hp_weiter($base . '/einrichtung', 'schluessel', '', '#verbindung');
                case 'trennen':
                    $darf($r['admin']);
                    Homepage::trennen();
                    hp_weiter($base . '/einrichtung', 'getrennt', '', '#verbindung');
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        } catch (InvalidArgumentException $e) {
            $zurueck = ($rel === '/' && $id ? $base . '/?id=' . $id : $hier);
            // Einstellungen: am selben Teil bleiben
            $anker = $rel !== '/einrichtung' ? '' : match ($aktion) {
                'texte' => is_string($_POST['id'] ?? null) && isset(Texte::TEILE[$_POST['id']]) ? '#texte-' . $_POST['id'] : '',
                'anfrage', 'bewertung', 'google' => '#' . $aktion,
                'einrichten', 'uebertragen', 'trennen', 'schluessel-gesehen' => '#verbindung',
                default => '',
            };
            hp_weiter($zurueck, '', $e->getMessage(), $rel === '/' && $id ? '#m' . $id : $anker);
        }
    }

    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=utf-8');
    $ok = is_string($_GET['ok'] ?? null) ? $_GET['ok'] : null;
    $fehler = is_string($_GET['fehler'] ?? null) && is_string($_GET['s'] ?? null) && hash_equals(hp_zeichen($_GET['fehler']), $_GET['s']) ? $_GET['fehler'] : null;
    $meldung = Ansicht::meldung($ok, $fehler);
    $inhalt = match ($rel) {
        '/' => Ansicht::start($_GET, $meldung),
        '/einrichtung' => Ansicht::einrichtung($meldung, Google::beitraege($k)),
        '/oeffnungszeiten' => Ansicht::oeffnungszeiten($meldung, Oeffnung::woche($k), Oeffnung::fuerHomepage($k), Oeffnung::dienste($k), Oeffnung::notdienst($k), count(Oeffnung::urlaubeFuerHomepage($k))),
    };
    echo $k->rahmen('Homepage', $inhalt, ['roh' => true, 'kopf' => Ansicht::kopf($base, $k->csrf(), $rel === '/oeffnungszeiten')]);
} catch (Throwable $e) {
    error_log('homepage: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Das Modul Homepage ist gerade nicht erreichbar.';
}
