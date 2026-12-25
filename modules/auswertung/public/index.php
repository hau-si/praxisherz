<?php
declare(strict_types=1);
/**
 * Einstieg des Moduls „Auswertung“ (nginx → php-fpm als ph-auswertung). Die Basis hat die Anmeldung vorher geprüft (auth_request) und Benutzer, Rolle und
 * Rechte als PRAXISHERZ_* übergeben.
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{Ansicht, CsvQuelle, Einlesen, EinlesenAnsicht, Einst, EinstAnsicht, Gruppen, Hinweise, Konflikt, Quartal, Regeln, Speicher, StartAnsicht, Vergleich, ZiffernAnsicht, ZuschlagAnsicht, Angaben, Regelstand};

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');
$root = dirname(__DIR__);
$base = aw_basis();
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
$zeichen = static fn(string $text): string => substr(hash_hmac('sha256', 'meldung:' . $text, aw_modul()->csrf()), 0, 32);
/** Weiterleitung nach einer Aktion (POST → GET) mit Meldung; Texte nur mit Unterschrift der Sitzung. */
$weiter = static function (string $ziel, string $ok = '', string $fehler = '') use ($base, $zeichen): never {
    $text = mb_substr($fehler !== '' ? $fehler : $ok, 0, 400);
    [$ort, $anker] = array_pad(explode('#', $ziel, 2), 2, '');
    if ($text !== '') $ort .= (str_contains($ort, '?') ? '&' : '?') . http_build_query([($fehler !== '' ? 'fehler' : 'ok') => $text, 's' => $zeichen($text)]);
    $GLOBALS['aw_ort'] = $base . $ort . ($anker !== '' ? '#' . $anker : '');   // für die Seitentests
    header('Location: ' . $GLOBALS['aw_ort'], true, 303);
    exit;
};
$koerper = static function (int $max): string {
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) throw new InvalidArgumentException('Die Datei ist zu groß für eine Statistik (höchstens 2 MB).');
    return (string)file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input', false, null, 0, $max + 1);
};

try {
    $k = aw_modul();
    // Feste Dateien zuerst, vor jeder anderen Arbeit; sie enthalten keine Daten der Praxis.
    if (preg_match('#^/assets/([A-Za-z0-9][A-Za-z0-9_.-]{0,80})$#D', $rel, $m)) PraxisherzDatei::senden($root . '/public/assets', $m[1], ['css', 'js']);
    $r = ['ansehen' => $k->recht('ansehen'), 'einlesen' => $k->recht('einlesen'), 'admin' => $k->istAdmin()];
    if (!$r['ansehen'] && !$r['einlesen']) $k->verweigern();
    $wer = $k->name() !== '' ? $k->name() : $k->benutzer();
    Ansicht::$r = $r;
    Ansicht::$csrf = $k->csrf();
    $fremd = !in_array((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'), ['same-origin', 'none'], true);

    if ($rel === '/hinweise') {
        if ($methode !== 'GET') $json(['error' => 'Nur GET.'], 405);
        $json(['hinweise' => Hinweise::liste($r, $base)]);
    }
    if ($rel === '/einlesen/pruefen' || $rel === '/einlesen/uebernehmen') {
        if (!$r['einlesen'] || $fremd) $json(['error' => 'Dafür fehlt das Recht.'], 403);
        if ($methode !== 'POST') $json(['error' => 'Nur POST.'], 405);
        if (!$k->csrfGueltig($_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? null)) $json(['error' => 'Sitzung abgelaufen. Bitte die Seite neu laden.'], 403);
        try {
            if ($rel === '/einlesen/pruefen') {
                $zeit = (string)($_SERVER['HTTP_X_AUSWERTUNG_ZEIT'] ?? '');      // wann die Datei entstand (Angabe des Browsers)
                $json(Einlesen::pruefen(new CsvQuelle($koerper(CsvQuelle::MAX)), $k->benutzer(), ctype_digit($zeit) && strlen($zeit) < 12 ? (int)$zeit : 0));
            }
            $in = json_decode($koerper(20000), true);
            $dateien = is_array($in) && is_array($in['dateien'] ?? null) ? array_values(array_filter($in['dateien'], 'is_array')) : [];
            $e = Speicher::schreiben(static function () use ($in, $dateien, $k, $wer): array {
                if (!Einst::gefragt()) {
                    if (!is_string($in['fach'] ?? null) || !is_string($in['hzv'] ?? null) || $in['hzv'] === '-') throw new InvalidArgumentException('Bitte Fachrichtung und Bundesland wählen.');
                    Einst::paketeSetzen($in['fach'], $in['hzv']);
                }
                return Einlesen::uebernehmen($dateien, $k->benutzer(), $wer);
            });
            Einlesen::aufraeumen();
            $json(['ziel' => $base . ($r['ansehen'] ? '/?' . http_build_query(['q' => $e['quartal'], 'lauf' => $e['lauf']]) : '/einlesen')]);
        } catch (InvalidArgumentException $e) { $json(['error' => $e->getMessage()], 422); }
        catch (Konflikt $e) { $json(['error' => $e->getMessage()], 409); }
    }
    if ($rel === '/aktion') {
        if ($methode !== 'POST') { http_response_code(405); exit("Nur POST.\n"); }
        $f = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
        $aktion = $f('aktion');
        $recht = ['geprueft' => 'ansehen', 'geprueft-weg' => 'ansehen', 'zurueck' => 'einlesen', 'entfernen' => 'einlesen', 'paket' => 'admin', 'hinweise' => 'admin', 'personen' => 'admin', 'je-benutzer' => 'admin', 'gruppe' => 'admin', 'gruppe-weg' => 'admin', 'gruppen-vorgabe' => 'admin', 'aufbewahrung' => 'admin', 'angaben-kv' => 'admin', 'angaben-hzv' => 'admin', 'betraege' => 'admin', 'betrag-zurueck' => 'admin', 'quartal' => 'admin'][$aktion] ?? null;
        if ($fremd || $recht === null || !$r[$recht]) $k->verweigern();
        $q = Quartal::gueltig($f('q')) ? $f('q') : '';
        $heim = match (true) { in_array($aktion, ['geprueft', 'geprueft-weg', 'zurueck'], true) => '/' . ($q !== '' ? '?q=' . $q : ''), $aktion === 'entfernen' => '/einlesen#bestand', $aktion === 'quartal' => '/zuschlaege?ansicht=zahlen' . ($q !== '' ? '&q=' . $q : ''), default => '/einstellungen' . ($q !== '' ? '?q=' . $q : '') . '#' . (['paket' => 'paket', 'hinweise' => 'hinweise', 'personen' => 'personen', 'je-benutzer' => 'personen', 'aufbewahrung' => 'aufbewahrung', 'angaben-kv' => 'zuschlaege', 'angaben-hzv' => 'hzvpauschalen', 'betraege' => 'betraege', 'betrag-zurueck' => 'betraege'][$aktion] ?? 'gruppen') };
        if (!$k->csrfGueltig($f('praxisherz-csrf'))) $weiter($heim, '', 'Sitzung abgelaufen. Bitte noch einmal versuchen.');
        $a = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
        $eins = static function (string $n, array $werte) use ($f): int { if (!ctype_digit($f($n)) || !in_array((int)$f($n), $werte, true)) throw new InvalidArgumentException('Bitte einen Wert aus der Liste wählen.'); return (int)$f($n); };
        try {
            switch ($aktion) {
                case 'geprueft': if ($q === '' || !isset(Einlesen::bestand()[$q])) throw new InvalidArgumentException('Dieses Quartal ist nicht mehr da.'); Regeln::abhaken(new Vergleich($q, new Gruppen()), $f('kennung'), $wer); $weiter($heim, 'Als geprüft vermerkt.');
                case 'geprueft-weg': Regeln::aufheben($f('kennung')); $weiter($heim . ($q !== '' ? '&h=' . rawurlencode($f('kennung')) : ''), 'Vermerk aufgehoben.');
                case 'zurueck': $n = Einlesen::zuruecknehmen($f('lauf')); $weiter($r['ansehen'] ? '/' : '/einlesen', $n === 1 ? 'Rückgängig gemacht.' : $n . ' Dateien rückgängig gemacht.');
                case 'entfernen': $weiter($heim, Einlesen::entfernen(ctype_digit($f('id')) && strlen($f('id')) < 12 ? (int)$f('id') : 0) ? 'Der vorige Stand gilt wieder.' : 'Entfernt.');
                case 'paket': if ($f('hzv') === '-') throw new InvalidArgumentException('Bitte ein Bundesland wählen.'); Einst::paketeSetzen($f('fach'), $f('hzv'), is_string($_POST['kv'] ?? null) ? $_POST['kv'] : null); $weiter($heim, 'Gespeichert.');
                case 'hinweise': $s = $eins('schwelle', Einst::SCHWELLEN); $m = $eins('mindest', Einst::MINDEST); Einst::setzen('schwelle', $s); Einst::setzen('mindest', $m); $weiter($heim, 'Gespeichert.');
                case 'personen': Einst::personenSetzen(is_array($_POST['name'] ?? null) ? $_POST['name'] : [], $k->personen()); $weiter($heim, 'Gespeichert.');
                case 'je-benutzer':
                    $an = $f('an') === '1';
                    Speicher::schreiben(static function () use ($an): void { Einst::setzen('je_benutzer', $an); if (!$an) { Speicher::tun("DELETE FROM anteile WHERE art = 'benutzer'"); Speicher::tun('DELETE FROM vorschau'); } });
                    $weiter($heim, $an ? 'Eingeschaltet. Gilt für Dateien, die Sie ab jetzt einlesen.' : 'Ausgeschaltet, die Zahlen je Benutzer sind gelöscht.');
                case 'gruppe': Gruppen::speichern($f('id'), $f('name'), mb_substr($f('muster'), 0, 20000)); $weiter($heim, 'Gespeichert.');
                case 'gruppe-weg': Gruppen::entfernen($f('id')); $weiter($heim, 'Leistung gelöscht. Ihre Ziffern stehen jetzt unter „Sonstige“.');
                case 'gruppen-vorgabe': Einst::weg('gruppen'); $weiter($heim, 'Die Vorgabe gilt wieder.');
                case 'angaben-kv': case 'angaben-hzv': Angaben::speichern(substr($aktion, 8), $a); $weiter($heim, 'Gespeichert.');
                case 'quartal': if ($q === '' || !isset(Einlesen::bestand()[$q])) throw new InvalidArgumentException('Dieses Quartal ist nicht mehr da.'); Angaben::quartalSpeichern($q, $a, Regelstand::fuer('hzv', Einst::hzv(), Einst::fach(), $q)); $weiter($heim, 'Gespeichert.');
                case 'betraege': case 'betrag-zurueck':
                    $stand = in_array($f('teil'), ['kv', 'hzv'], true) && $q !== '' ? Regelstand::fuer($f('teil'), $f('teil') === 'kv' ? Einst::kv() : Einst::hzv(), Einst::fach(), $q) : null;
                    if ($stand === null) throw new InvalidArgumentException('Für dieses Quartal gibt es keine Regeln.');
                    if ($aktion === 'betraege') Angaben::betraegeSpeichern($stand->daten, $a); else Angaben::betragZurueck($stand->daten, $f('schluessel'));
                    $weiter($heim, $aktion === 'betraege' ? 'Gespeichert.' : 'Die Vorgabe gilt wieder.');
                case 'aufbewahrung': Einst::setzen('aufheben', $eins('aufheben', Einst::AUFHEBEN)); Einlesen::aufraeumen(); $weiter($heim, 'Gespeichert.');
            }
        } catch (InvalidArgumentException $e) { $weiter($heim, '', $e->getMessage()); }
    }
    if ($methode !== 'GET' && $methode !== 'HEAD') { http_response_code(405); exit("Nur GET.\n"); }
    if ($rel === '/' && !$r['ansehen']) { $GLOBALS['aw_ort'] = $base . '/einlesen'; header('Location: ' . $GLOBALS['aw_ort'], true, 303); exit; }
    $recht = ['/' => 'ansehen', '/ziffern' => 'ansehen', '/zuschlaege' => 'ansehen', '/einlesen' => 'einlesen', '/einstellungen' => 'admin'][$rel] ?? null;
    if ($recht === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Diese Seite gibt es nicht.\n"); }
    if (!$r[$recht]) $k->verweigern();
    if ($rel === '/') Einlesen::aufraeumen();
    $html = match ($rel) { '/' => StartAnsicht::seite($k, $_GET), '/ziffern' => ZiffernAnsicht::seite($_GET), '/zuschlaege' => ZuschlagAnsicht::seite($k, $_GET), '/einlesen' => EinlesenAnsicht::seite($k, $_GET), default => EinstAnsicht::seite($k, $_GET) };
    $meldung = '';
    foreach (['ok' => 'notice', 'fehler' => 'error'] as $n => $klasse) if (is_string($_GET[$n] ?? null) && is_string($_GET['s'] ?? null) && hash_equals($zeichen($_GET[$n]), $_GET['s'])) $meldung = '<p class="' . $klasse . '" role="' . ($n === 'ok' ? 'status' : 'alert') . '">' . aw_h($_GET[$n]) . '</p>';
    if ($meldung !== '') $html = (string)preg_replace('~</header>~', '</header>' . str_replace(['\\', '$'], ['\\\\', '\\$'], $meldung), $html, 1);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo $k->rahmen('Auswertung', $html, ['kopf' => Ansicht::kopf(), 'roh' => true]);
} catch (Throwable $e) {
    error_log('Auswertung: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());      // nie der Text: Er könnte Angaben aus der Datei enthalten
    if (PHP_SAPI === 'cli') fwrite(STDERR, $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine() . "\n");
    if (str_starts_with($rel, '/einlesen/') || $rel === '/hinweise') $json(['error' => 'Das hat nicht geklappt. Bitte noch einmal versuchen.'], 500);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Das hat nicht geklappt. Bitte die Seite neu laden.\n");
}
