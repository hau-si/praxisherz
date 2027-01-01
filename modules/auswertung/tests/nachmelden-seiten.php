<?php
declare(strict_types=1);
// Richtigstellungsmitteilung und „Nachmelden“ über die Seiten: Rechte, Sitzungsschutz, Hochladen, Erledigen. Jede Anfrage in einem eigenen Prozess mit open_basedir wie in seiten.php.
if (($argv[1] ?? '') === 'anfrage') {
    $a = json_decode(base64_decode($argv[3]), true); $dir = $argv[2];
    $_SERVER = $a['server'] + $_SERVER; $_GET = $a['get']; $_POST = $a['post']; $_COOKIE = $a['server']['cookie'] ?? [];
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', $_SERVER, "$dir/verb", "$dir/schluessel");
    register_shutdown_function(static function (): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['aw_ort'] ?? '']); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, nachmelden-seiten');
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-richtigstellung.php';
use PraxisherzAuswertung\{Nachmelden, Speicher};

$dir = einrichten(); $wurzel = dirname(__DIR__, 3); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); praxis();
const VOLL = 'ansehen,betraege,aerzte';
const CSRF = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, ?array $post = null, string $rechte = 'admin', array $server = [], ?string $koerper = null): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null && $koerper === null ? 'GET' : 'POST', 'REQUEST_URI' => '/auswertung' . $pfad, 'PRAXISHERZ_PFAD' => '/auswertung', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => $rechte === 'admin' ? 'admin' : 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => $rechte === 'admin' ? '' : $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung', '/tasks/' => 'Aufgaben'], 'ids' => ['/auswertung/' => 'auswertung', '/tasks/' => 'tasks']]))], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'anfrage', $dir, base64_encode((string)json_encode($a))], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_REGELPAKETE_BESTAND' => (string)getenv('PRAXISHERZ_REGELPAKETE_BESTAND'), 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_AUSWERTUNG_JETZT' => (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT'), 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten"]);
    fwrite($r[0], (string)$koerper); fclose($r[0]);
    $aus = (string)stream_get_contents($r[1]); $fehler = (string)stream_get_contents($r[2]); proc_close($p);
    check($fehler === '', "$pfad: $fehler");
    [$html, $rest] = explode("\n@@", $aus . "\n@@{}");
    return ['html' => glatt($html)] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => ''];
}
$tun = static fn(array $p, string $rechte = 'admin', array $server = []): array => anfrage('/aktion', $p + ['praxisherz-csrf' => CSRF], $rechte, $server);
$text = static function (array $a): string { parse_str((string)parse_url($a['ort'], PHP_URL_QUERY), $q); return (string)($q['ok'] ?? $q['fehler'] ?? ''); };
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); aw_richtig_verzeichnis("$dir/patienten");
$lesen = static fn(string $rechte = 'ansehen,einlesen,betraege', array $s = [], array $o = []): array => anfrage('/bescheide/lesen', null, $rechte, $s + $kopf, aw_richtigstellung($o));
$geheim = static function (string $t, string $wo): void { foreach ([...AW_GEHEIM, ...array_column(AW_RICHTIG_LEUTE, 1), '7100'] as $w) check(!str_contains($t, $w), "$wo: $w"); };

// ---- Leer, Rechte
$lesen('ansehen,einlesen,betraege', [], ['regeln' => [['HO90002', 'Der Abrechnungsfall ' . AW_RICHTIG_HZV, [['73101', 'Hinterwaldner, Eberhardine', '03.09.1962', '-03003(1x)', -1500]]]], 'alle' => [], 'umbruch' => '', 'datum' => '01.08.2026']); $h = anfrage('/patienten/nachmelden', null, 'patienten'); check(str_contains($h['html'], 'Ein Patient ist nicht eindeutig') && str_contains($h['html'], 'Nichts nachzumelden'), 'niemand gefunden: auch ohne Aufgaben gesagt'); $geheim($h['html'], 'nicht gefunden'); $tun(['aktion' => 'bescheid-weg', 'q' => '2026-2', 'art' => 'richtig', 'vertrag' => '']);
$h = anfrage('/patienten/nachmelden', null, 'patienten,einlesen,betraege'); check($h['code'] === 200 && str_contains($h['html'], 'Nichts nachzumelden') && str_contains($h['html'], 'Bescheide einlesen') && !str_contains(anfrage('/patienten/nachmelden', null, 'patienten')['html'], 'Bescheide einlesen'), 'leer');
check(anfrage('/patienten/nachmelden', null, VOLL . ',einlesen')['code'] === 403 && $lesen('ansehen,einlesen')['code'] === 403 && $lesen('ansehen,einlesen,betraege', ['HTTP_X_PRAXISHERZ_CSRF' => 'x'])['code'] === 403, 'Rechte');

// ---- Hochladen
$a = $lesen(); $e = json_decode($a['html'], true)['ergebnisse'][0] ?? null; check($a['code'] === 200 && $e['titel'] === 'Richtigstellungsmitteilung' && $e['quartal'] === '2. Quartal 2026' && str_contains($e['text'], '6 Aufgaben') && $e['stufe'] === 'warn' && !$e['nicht'], 'hochgeladen: ' . $a['html']); $geheim($a['html'], 'Antwort');
$x = $lesen('ansehen,einlesen,betraege', [], ['falsch' => 5, 'datum' => '20.08.2026']); check($x['code'] === 200 && str_contains($x['html'], 'Summen gehen nicht auf'), 'falsche Gesamtsumme gesagt'); $lesen('ansehen,einlesen,betraege', [], ['datum' => '22.08.2026']);
$h = anfrage('/bescheide?q=2026-2', null, 'ansehen,einlesen,betraege'); check(str_contains($h['html'], 'id="richtig"') && str_contains($h['html'], '4 Patienten sind nicht eindeutig') && !str_contains($h['html'], 'Nachmelden und prüfen (6)'), 'Karte ohne Recht auf Patienten'); $geheim($h['html'], 'Bescheide');
check(str_contains(anfrage('/bescheide?q=2026-2')['html'], 'Nachmelden und prüfen (6)'), 'mit Recht der Weg zu den Aufgaben');

// ---- Aufgaben, auch ohne Hinweise je Patient
$h = anfrage('/patienten/nachmelden', null, 'patienten')['html']; check(str_contains($h, 'Drahtbürst, Jürgen') && str_contains($h, 'Nachmelden<span class="n">6</span>') && !str_contains($h, '€') && str_contains($h, 'Kleine Beträge'), 'Liste ohne Beträge'); check(preg_match('~/auswertung(/patienten/nachmelden\?b=offen&amp;p=[0-9a-f.-]+)#aw-patient"[^>]*><span><strong>Zwirnstein~', $h, $m) === 1 && str_contains(anfrage($z = html_entity_decode($m[1]))['html'], '22,00 €') && !str_contains(anfrage($z, null, 'patienten')['html'], '€'), 'Beträge nur mit Recht'); check(str_contains(anfrage('/patienten', null, 'patienten')['html'], 'Nachmelden und prüfen (6)'), 'Weg dorthin ohne Lieferung');
check(preg_match('/name="nq" value="([^"]+)"><input type="hidden" name="nk" value="([0-9a-f]{20})"><input type="hidden" name="art" value="(\w+)"><input type="hidden" name="nu" value="([^"]+)"/', $h, $m) === 1, 'Formular'); $f = ['nq' => $m[1], 'nk' => $m[2], 'art' => $m[3], 'nu' => $m[4], 'b' => 'offen', 'p' => "$m[1].$m[2]"];
check($tun(['aktion' => 'nachmelden-fertig'] + $f, VOLL)['code'] === 403 && anfrage('/aktion', ['aktion' => 'nachmelden-fertig', 'praxisherz-csrf' => 'x'] + $f, 'patienten')['code'] === 303 && Nachmelden::offen() === 6 && $tun(['aktion' => 'nachmelden-fertig'] + $f, 'patienten', ['HTTP_SEC_FETCH_SITE' => 'cross-site'])['code'] === 403, 'Recht, CSRF, fremde Seite');
$a = $tun(['aktion' => 'nachmelden-fertig'] + $f, 'patienten'); check($a['code'] === 303 && $text($a) === 'Erledigt. Hier ist der nächste Patient.' && Nachmelden::offen() === 5 && !str_contains($a['ort'], $m[2]) && str_contains($a['ort'], '/patienten/nachmelden?b=offen&p='), 'ein Klick, dann der nächste: ' . $a['ort']); $geheim(rawurldecode($a['ort']), 'Adresse');
$h = anfrage(substr($a['ort'], strlen('/auswertung')), null, 'patienten')['html']; check(str_contains($h, 'id="aw-patient"><div class="notice" role="status" data-stelle-neu>Erledigt. Hier ist der nächste Patient.</div>') && !str_contains($h, '<p class="notice" role="status">'), 'Meldung über den vorigen steht über der neuen Karte');
$h = anfrage('/patienten/nachmelden?b=fertig', null, 'patienten')['html']; check(str_contains($h, 'Erledigt, Dr. Erika Beispiel, heute') && str_contains($h, 'Wieder öffnen'), 'erledigt mit Name und Zeit');
check($text($tun(['aktion' => 'nachmelden-fertig'] + $f, 'patienten')) === 'Diese Aufgabe ist nicht mehr da oder schon erledigt.' && $text($tun(['aktion' => 'nachmelden-wieder', 'b' => 'fertig'] + $f, 'patienten')) === 'Wieder offen.' && $text($tun(['aktion' => 'nachmelden-nicht', 'grund' => 'erfunden'] + $f, 'patienten')) === 'Bitte einen Grund aus der Liste wählen.' && $text($tun(['aktion' => 'nachmelden-nicht', 'grund' => 'nicht'] + $f, 'patienten')) === 'Als nicht nötig vermerkt. Hier ist der nächste Patient.' && $text($tun(['aktion' => 'nachmelden-fertig', 'nk' => '../x'] + $f, 'patienten')) === 'Diese Aufgabe gibt es nicht mehr.', 'wieder offen, nicht nötig, Unsinn');
$h = anfrage('/patienten/nachmelden?b=fertig', null, 'patienten')['html']; check(str_contains($h, 'Nicht nötig: War nicht in der HZV'), 'Grund steht da');

// ---- Hinweise an die Basis
$h = anfrage('/hinweise', null, 'patienten')['html']; check(str_contains($h, 'Nachmelden und prüfen') && str_contains($h, '"zahl":5'), $h); $geheim($h, 'Hinweis'); check(!str_contains(anfrage('/hinweise', null, VOLL . ',einlesen')['html'], 'Nachmelden'), 'nur mit Recht');
check($text($tun(['aktion' => 'bescheid-weg', 'q' => '2026-2', 'art' => 'richtig', 'vertrag' => '', 'stelle' => (string)Speicher::zeile("SELECT stelle FROM bescheide WHERE art = 'richtig'")['stelle']], 'ansehen,einlesen,betraege')) === 'Gelöscht.' && Nachmelden::offen() === 0 && Speicher::zahl('SELECT COUNT(*) FROM nachmelden') === 1, 'gelöscht, Erledigtes bleibt');
echo "Nachmelden, Seiten: ok\n";
