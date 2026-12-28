<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// PC oder Mac als Telefon: Nebenstellen angleichen (PcTelefon), Seite und Adressen des Telefonfensters mit ihren Rechten. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
$dir = sys_get_temp_dir() . '/tf-pc-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ap'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/ap"]]));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
putenv("PRAXISHERZ_DATEN=$dir/daten");
putenv('PRAXISHERZ_ASTERISK=/bin/false');
putenv('PRAXISHERZ_PROGRAMM=' . dirname(__DIR__));
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Anrufe, Anrufer, FensterAnsicht, PcTelefon, Tischtelefon, Verzeichnis};
require __DIR__ . '/zentral.php';
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");

$k = new PraxisherzModul('telefon', [], "$dir/verbindungen", "$dir/schluessel");
$tisch = static fn(string $nr, bool $ws = true): array => ['nummer' => $nr, 'name' => "Tisch $nr", 'passwort' => 'x', 'warteschlange' => $ws];
$kurz = static fn(array $c): array => array_map(static fn($n) => $n['nummer'] . ($n['warteschlange'] ? 'w' : '') . (isset($n['pc']) ? ':' . $n['pc'] : ''), $c['nebenstellen']);

// Neue Nebenstelle direkt hinter der Reihe der Warteschlange; ist die Nummer vergeben, die nächste freie ohne Warteschlange
$c = PcTelefon::angeglichen(['nebenstellen' => [$tisch('201'), $tisch('202')]], ['a' => 'Empfang', 'b' => 'Labor;<x>'], $k);
check($kurz($c) === ['201w', '202w', '203w:a', '204w:b'] && $c['nebenstellen'][3]['name'] === 'Labor x', 'angelegt: ' . json_encode($kurz($c)));
check(strlen(Anlage::nebenstellePasswort($c, '203', $k)) >= 16 && Anlage::nebenstellePasswort($c, '203', $k) !== Anlage::nebenstellePasswort($c, '204', $k), 'eigene Passwörter');
check($kurz(PcTelefon::angeglichen(['nebenstellen' => [$tisch('201'), $tisch('202', false)]], ['a' => ''], $k)) === ['201w', '202', '203:a'], 'keine Lücke in der Warteschlange');
check($kurz(PcTelefon::angeglichen(['nebenstellen' => []], ['a' => ''], $k)) === ['201w:a'], 'ganz ohne Tischtelefone');
// Weg: gelöscht; mit Sprachmenü mitten in der Reihe bleibt die Nummer frei stehen und wird wieder vergeben
check($kurz(PcTelefon::angeglichen($c, ['b' => ''], $k)) === ['201w', '202w', '204w:b'], 'gelöscht');
$c['kienzlefon'] = ['aktiv' => true];
$alt = Anlage::nebenstellePasswort($c, '203', $k);
$c = PcTelefon::angeglichen($c, ['b' => ''], $k);
check($kurz($c) === ['201w', '202w', '203w:-', '204w:b'] && Anlage::nebenstellePasswort($c, '203', $k) !== $alt && PcTelefon::nebenstellen($c) === ['b' => $c['nebenstellen'][3]], 'Reserve ohne alten Zugang');
check($kurz(PcTelefon::angeglichen($c, ['b' => '', 'neu' => 'Neu'], $k)) === ['201w', '202w', '203w:neu', '204w:b'], 'Reserve wieder vergeben');
check($kurz(PcTelefon::angeglichen($c, [], $k)) === ['201w', '202w'], 'alles weg');

// Nie eine Nummer, die mit 11 beginnt (110, 112): die Anlage nimmt sie nicht an
$c = PcTelefon::angeglichen(['nebenstellen' => array_map($tisch, ['101', '102', '103', '104', '105', '106', '107', '108', '109'])], ['a' => 'A', 'b' => 'B'], $k);
check(array_slice($kurz($c), 9) === ['120:a', '121:b'], 'nach 109 kommt 120: ' . json_encode($kurz($c)));

// ---- Adressen, je Anfrage ein eigener Prozess ----
function aufruf(string $dir, string $uri, string $rechte, ?string $pc = 'pc-a', array|string|null $json = null, array $post = [], array $extra = [], array $get = []): string {
    $server = $extra + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $json !== null || $post ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'benutzer',
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'HTTP_HOST' => 'praxisherz.praxis.example.org', 'HTTP_X_PRAXISHERZ_CSRF' => str_repeat('a', 32)]
        + ($pc !== null ? ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => $pc, 'name' => 'Empfang', 'online' => true, 'erkannt' => true]))] : []);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . '; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true)
        . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $ob = dirname(__DIR__, 3) . PATH_SEPARATOR . $dir . PATH_SEPARATOR . sys_get_temp_dir();
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', "open_basedir=$ob", '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_AUSTAUSCH' => "$dir/fehlt", 'PATH' => '/usr/bin:/bin']);
    fwrite($r[0], $json !== null ? (is_string($json) ? $json : (string)json_encode($json)) : '');
    fclose($r[0]);
    $out = (string)stream_get_contents($r[1]);
    $err = (string)stream_get_contents($r[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
$cfg = ['leitungen' => [['id' => 'l1', 'name' => 'Test', 'anbieter' => 'andere', 'benutzer' => '4930123456', 'passwort' => $k->verschluesseln('nurtest', 'leitung'), 'domain' => 'sip.example.invalid']],
    'telefon' => ['leitung_ein' => 'l1', 'nummer_ein' => '4930123456'], 'netz' => ['lokal' => '192.0.2.0/24'],
    'nebenstellen' => [['passwort' => $k->verschluesseln(str_repeat('A', 24), 'nebenstelle')] + $tisch('201')]] + Anlage::laden();
Anlage::speichern($cfg, $k);
$o = aufruf($dir, '/telefon/fenster', 'waehlen');
check(str_contains($o, 'gehört noch kein Telefon') && str_contains($o, 'Bitte den Admin fragen.') && !str_contains($o, 'href="/hilfe'), 'ohne Zuordnung nur ein Hinweis');
$o = aufruf($dir, '/telefon/fenster', '', 'pc-a', null, [], ['PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['admin' => true]))]);
check(str_contains($o, 'href="/hilfe/arbeitsplatz#zuordnung"'), 'Admin ordnet das Telefon mit einem Klick zu');
$o = aufruf($dir, '/telefon/fenster', 'waehlen', null);
check(str_contains($o, 'erkennt diesen Rechner nicht') && str_contains($o, 'href="praxisherz://?weiter=%2Ftelefon%2Ffenster">Diesen PC erkennen</a>') && str_contains($o, 'arbeitsplatz?einrichten=1#paket'), 'unbekannter Rechner: erkennen lassen');
file_put_contents("$dir/ap/pc-telefon.json", json_encode(['format' => 1, 'telefone' => new stdClass(), 'pc_telefone' => ['pc-a' => 'Empfang']]));
check(str_contains(aufruf($dir, '/telefon/fenster', 'waehlen'), 'fenster.js'), 'erste Anfrage legt die Nebenstelle an');
$neu = Anlage::laden();
check($kurz($neu) === ['201w', '202w:pc-a'], 'Nebenstelle angelegt: ' . json_encode($kurz($neu)) . PcTelefon::fehler());
check(PcTelefon::fuerAgent($neu, 'pc-a') === ['ok' => true, 'fenster' => tf_basis() . '/fenster'] && PcTelefon::fuerAgent($neu, 'pc-x')['fenster'] === '', 'Agent öffnet das Fenster nur an diesem Rechner');
$pw = Anlage::nebenstellePasswort($neu, '202', $k);
$o = aufruf($dir, '/telefon/fenster', 'waehlen');
check(str_contains($o, '#CODE=200') && str_contains($o, 'fenster.js') && !str_contains($o, $pw) && !str_contains($o, 'data-ff-notiz') && !str_contains($o, 'data-ff-letzte'), 'Seite ohne Passwort; Teile nur mit Recht');
check(!preg_match('/ style="| on[a-z]+="|<script>/', $o), 'keine Skripte oder Stile in der Seite');
check(str_contains(aufruf($dir, '/telefon/fenster', 'status'), '#CODE=403'), 'nur mit dem Recht Wählen');
$id = str_repeat('0f', 16);
$o = aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-a', ['fenster' => $id]);
check(str_contains($o, '"nummer":"202"') && str_contains($o, $pw), 'Zugang für den eigenen Rechner');
check(str_contains(aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-b', ['fenster' => $id]), '#CODE=422'), 'anderer Rechner bekommt keinen Zugang');
check(str_contains(aufruf($dir, '/telefon/fenster/zugang', 'waehlen', null, ['fenster' => $id]), '#CODE=422'), 'unbekannter Rechner auch nicht');
$o = aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-a', ['fenster' => $id], [], ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => 'pc-a', 'name' => 'Empfang', 'online' => true, 'erkannt' => false]))]);
check(str_contains($o, '#CODE=422') && str_contains($o, '"grund":"pc"'), 'nur gewählter Rechner: Kennzeichen für „Diesen PC erkennen“');
check(str_contains(aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-a', ['fenster' => $id], [], ['HTTP_X_PRAXISHERZ_CSRF' => 'falsch']), '#CODE=403'), 'nur mit Marke');
foreach (['karte', 'notiz', 'letzte', 'schlange'] as $teil) check(str_contains(aufruf($dir, "/telefon/fenster/$teil", 'waehlen', 'pc-a', ['nummer' => '0301234567', 'text' => 'x', 'art' => 'sonstiges']), '#CODE=403'), "$teil nur mit Recht");
check(PcTelefon::zu($neu, '202') === false, 'Fenster offen');
// Der PC ist nur gewählt („Mein Arbeitsplatz“), Praxisherz erkennt ihn nicht: kein Zugang
$fremd = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => 'pc-a', 'name' => 'Empfang', 'online' => true, 'erkannt' => false]))];
$o = aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-a', ['fenster' => str_repeat('2', 32), 'uebernehmen' => true], [], $fremd);
check(str_contains($o, '#CODE=422') && !str_contains($o, $pw) && str_contains($o, 'Praxisherz-Symbol'), 'fremder Rechner: kein Zugang, klare Meldung');
// zweites Fenster (anderer Browser): erst fragen; Neuladen derselben Seite nicht
$zugang = static fn(array $ein): string => aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-a', $ein);
$gilt = static fn(string $f): bool => str_contains(aufruf($dir, '/telefon/fenster/da', 'waehlen', 'pc-a', ['fenster' => $f]), '"gilt":true');
$id2 = str_repeat('3', 32);
check(str_contains($o = $zugang(['fenster' => $id2]), '"belegt":true') && !str_contains($o, $pw) && $gilt($id) && !$gilt($id2), 'anderes Fenster offen: belegt');
check(str_contains($zugang(['fenster' => $id2, 'vorher' => $id]), $pw) && $gilt($id2) && !$gilt($id), 'Neuladen übernimmt');
check(str_contains($zugang(['fenster' => $id, 'uebernehmen' => true]), $pw) && $gilt($id) && !$gilt($id2), 'Hier übernehmen');
$m = json_decode((string)file_get_contents("$dir/daten/pc-fenster.json"), true);
$m['202']['zeit'] = time() - 60;
file_put_contents("$dir/daten/pc-fenster.json", json_encode($m));
check(str_contains($zugang(['fenster' => $id2]), $pw), 'Fenster ohne Lebenszeichen gilt als zu');
$zugang(['fenster' => $id, 'uebernehmen' => true]);
// Schließen geht ohne Anmeldung, nur mit der Kennung des Fensters
$zu = static fn(string $f, string $art = 'POST'): string => aufruf($dir, '/telefon/ws/zu', '', null, $f, [], ['PRAXISHERZ_OEFFENTLICH' => 'ws-zu', 'PRAXISHERZ_BENUTZER' => '', 'REQUEST_METHOD' => $art]);
foreach ([str_repeat('1', 32), '', '%', $id . 'x'] as $f) check(str_contains($zu($f), '#CODE=204') && !PcTelefon::zu($neu, '202'), 'andere Kennung schließt nichts');
check(str_contains($zu($id, 'GET'), '#CODE=204') && !PcTelefon::zu($neu, '202'), 'nur POST');
check(trim($zu($id)) === '#CODE=204' && PcTelefon::zu($neu, '202'), 'Fenster zu');
// Einstellungen: gehört zum Arbeitsplatz, dort weder Technik noch Löschen
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=202', '', null, null, [], ['PRAXISHERZ_ROLLE' => 'admin'], ['b' => 'telefone', 'tel' => '202']);
check(str_contains($o, 'Dieses Telefon ist ein Rechner') && !str_contains($o, 'nebenstelle-loeschen') && !str_contains($o, 'r=technik') && str_contains($o, 'value="Empfang"'), 'Seite eines Rechners in den Einstellungen');
file_put_contents("$dir/ap/pc-telefon.json", json_encode(['format' => 1, 'telefone' => new stdClass()]));
aufruf($dir, '/telefon/fenster', 'waehlen');
check($kurz(Anlage::laden()) === ['201w'], 'Zuordnung weg: Nebenstelle weg');

// ---- Festes IP-Telefon am Platz (Tischtelefon) ----
function wirft(callable $f, string $teil, string $msg): void { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { check(str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return; } check(false, "$msg: angenommen"); }
Tischtelefon::$takt = 1000;
/** Nachgestellte Anlage: Kanäle, dazu welche Wege das Telefon 201 versteht. */
$kanaele = []; $kennt = []; $gesendet = []; $geraet = 'NOT_INUSE';
$kanal = static fn(string $name, string $uid, string $zustand, array $mehr = []): array => $mehr + ['event' => 'CoreShowChannel', 'channel' => $name, 'uniqueid' => $uid, 'linkedid' => 'anrufer.' . $uid, 'channelstatedesc' => $zustand,
    'connectedlinenum' => '01701234567', 'connectedlinename' => 'Muster, Max', 'duration' => '00:01:05', 'bridgeid' => $zustand === 'Up' ? 'b1' : ''];
Anrufe::$ami = static function (string $was, array $f) use (&$kanaele, &$kennt, &$gesendet, &$geraet, $kanal): array {
    if ($was === 'CoreShowChannels') return [['response' => 'Success'], ...$kanaele, ['event' => 'CoreShowChannelsComplete']];
    if ($was === 'DeviceStateList') return [['event' => 'DeviceStateChange', 'device' => 'PJSIP/201', 'state' => $geraet]];
    $gesendet[] = [$was, $f];
    if ($was === 'Originate') $kanaele = [$kanal('PJSIP/201-000000aa', 'probe.1', 'Ringing')];
    if ($was === 'PJSIPNotify' && in_array(isset($f['Channel']) ? 'dialog' : 'endpunkt', $kennt, true)) foreach ($kanaele as &$c) if (str_starts_with($c['channel'], 'PJSIP/201-')) $c['channelstatedesc'] = 'Up';
    if ($was === 'Hangup') $kanaele = array_values(array_filter($kanaele, static fn($c) => $c['channel'] !== $f['Channel']));
    return [['response' => 'Success']];
};
$tcfg = ['nebenstellen' => [$tisch('201'), $tisch('202'), ['pc' => 'pc-a'] + $tisch('203')]];
$n = Tischtelefon::nebenstelle($tcfg, '201');
check($n !== null && !Tischtelefon::annehmbar($n) && Tischtelefon::nebenstelle($tcfg, '203') === null && Tischtelefon::nebenstelle($tcfg, '') === null, 'nur Tischtelefone; Vorgabe aus');
// Anrufe je Telefon: klingelt, gewählt, im Gespräch; zwei Geräte unter einer Nummer = ein Anruf; der Kanalname bleibt weg
$a = Tischtelefon::anrufe([$kanal('PJSIP/201-00000001', 'u1', 'Ringing'), $kanal('PJSIP/201-00000002', 'u2', 'Ringing', ['linkedid' => 'anrufer.u1']), $kanal('PJSIP/202-00000003', 'u3', 'Up', ['linkedid' => 'u3', 'bridgeid' => '', 'connectedlinenum' => '', 'exten' => '030123456']),
    $kanal('PJSIP/203-00000004', 'u4', 'Up', ['connectedlinenum' => 'anonymous', 'connectedlinename' => 'Anonymous'])]);
check(count($a['201']) === 1 && $a['201'][0] === ['kennung' => Tischtelefon::kennung('u1'), 'lage' => 'klingelt', 'richtung' => 'ein', 'nummer' => '01701234567', 'name' => 'Muster, Max', 'sekunden' => 65], 'klingelt: ' . json_encode($a['201']));
check([$a['202'][0]['lage'], $a['202'][0]['richtung'], $a['202'][0]['nummer'], $a['202'][0]['name']] === ['waehlt', 'aus', '030123456', ''] && [$a['203'][0]['lage'], $a['203'][0]['nummer'], $a['203'][0]['name']] === ['gespraech', '', ''], 'gewählt und unterdrückt');
check(!str_contains((string)json_encode($a), 'PJSIP'), 'kein Kanalname für den PC');
$python = trim((string)shell_exec('/usr/bin/python3 -B -c ' . escapeshellarg("import hashlib; print(hashlib.sha256(b'tisch|u1').hexdigest()[:16])")));
check($python === Tischtelefon::kennung('u1'), 'Kennung wie in telefon-ereignisse');
// Nur der eigene Anruf, nur in der passenden Lage
$kanaele = [$kanal('PJSIP/201-00000001', 'u1', 'Ringing'), $kanal('PJSIP/202-00000002', 'u2', 'Up')];
$tun = static function (string $was, string $uid) use ($k, $tcfg, &$n): void { Tischtelefon::tun($k, $tcfg, $n, $was, Tischtelefon::kennung($uid)); };
wirft(fn() => $tun('auflegen', 'u2'), 'schon vorbei', 'Anruf eines anderen Telefons');
wirft(fn() => $tun('annehmen', 'u1'), 'nicht eingeschaltet', 'Annehmen ohne Schalter');
wirft(fn() => Tischtelefon::tun($k, $tcfg, $n, 'auflegen', 'PJSIP/202-00000002'), 'Ungültige', 'Kanalname vom PC');
wirft(fn() => Tischtelefon::tun($k, $tcfg, $n, 'halten', Tischtelefon::kennung('u1')), 'Ungültige', 'unbekannte Aktion');
check($gesendet === [], 'dabei nichts geschaltet');
$tun('ablehnen', 'u1');
check($gesendet === [['Hangup', ['Channel' => 'PJSIP/201-00000001', 'Cause' => 17]]] && count($kanaele) === 1, 'Ablehnen: nur dieser Kanal');
$kanaele = [$kanal('PJSIP/201-00000005', 'u5', 'Up')];
wirft(fn() => $tun('ablehnen', 'u5'), 'schon angenommen', 'Ablehnen trennt kein Gespräch');
$tun('auflegen', 'u5');
check(end($gesendet) === ['Hangup', ['Channel' => 'PJSIP/201-00000005', 'Cause' => 16]], 'Auflegen');
// Annehmen auf dem gemerkten Weg; nimmt das Telefon nicht ab, sagt die Seite es
$n['annehmen'] = 'dialog'; $kennt = ['dialog'];
$kanaele = [$kanal('PJSIP/201-00000006', 'u6', 'Ringing')]; $gesendet = [];
$tun('annehmen', 'u6'); $tun('annehmen', 'u6');
check($gesendet === [['PJSIPNotify', ['Channel' => 'PJSIP/201-00000006', 'Variable' => 'Event=talk']]], 'Annehmen einmal, zweiter Klick tut nichts');
$kennt = []; $kanaele = [$kanal('PJSIP/201-00000007', 'u7', 'Ringing')];
wirft(fn() => $tun('annehmen', 'u7'), 'am Telefon abheben', 'Telefon reagiert nicht');
check(count($kanaele) === 1, 'der Anruf klingelt weiter');
$echt = Anlage::laden();
// Probe: der erste Weg, auf dem das Telefon abnimmt; danach ist der Probeanruf weg
Anrufe::$ami = static function (string $was, array $f) use (&$kanaele, &$kennt, &$gesendet, &$geraet, $kanal): array {
    if ($was === 'CoreShowChannels') return $kanaele;
    if ($was === 'DeviceStateList') return [['device' => 'PJSIP/201', 'state' => $geraet]];
    $gesendet[] = $was;
    if ($was === 'Originate') $kanaele = [$kanal('PJSIP/201-000000aa', 'probe.1', 'Ringing')];
    if ($was === 'PJSIPNotify' && in_array(isset($f['Channel']) ? 'dialog' : 'endpunkt', $kennt, true)) $kanaele[0]['channelstatedesc'] = 'Up';
    if ($was === 'Hangup') $kanaele = [];
    return [['response' => 'Success']];
};
$weg = static fn(array $c): string => (string)($c['nebenstellen'][0]['annehmen'] ?? '');
foreach (['dialog', 'endpunkt'] as $w) {
    $kennt = [$w]; $gesendet = [];
    $neu = Tischtelefon::einschalten($k, $echt, '201');
    check($weg($neu) === $w && end($gesendet) === 'Hangup' && $kanaele === [], "Probe: $w " . json_encode($gesendet));
}
Anlage::speichern($neu, $k);
$kennt = [];
wirft(fn() => Tischtelefon::einschalten($k, $neu, '201'), 'nicht von selbst abgenommen', 'Probe gescheitert');
check($weg(Anlage::laden()) === '' && $kanaele === [], 'gescheiterte Probe schaltet aus');
Tischtelefon::$webmenue = static function (string $adr, string $pw) use (&$kanaele): bool { check($adr === '10.0.0.7' && strlen($pw) >= 16, 'Webmenü mit eigenem Zugang'); $kanaele[0]['channelstatedesc'] = 'Up'; return true; };
$mitWeb = Anlage::laden(); $mitWeb['nebenstellen'][0]['webmenue'] = '10.0.0.7';
check($weg(Tischtelefon::einschalten($k, $mitWeb, '201')) === 'webmenue', 'Ersatzweg Webmenü');
$mitWeb['nebenstellen'][0]['webmenue'] = '198.51.100.7';
wirft(fn() => Tischtelefon::einschalten($k, $mitWeb, '201'), 'nicht von selbst abgenommen', 'keine Adresse außerhalb der Praxis');
$geraet = 'UNAVAILABLE'; wirft(fn() => Tischtelefon::einschalten($k, $echt, '201'), 'nicht angemeldet', 'abgemeldet');
$geraet = 'INUSE'; $gesendet = []; wirft(fn() => Tischtelefon::einschalten($k, $echt, '201'), 'belegt', 'belegt');
check($gesendet === [], 'im Gespräch kein Probeanruf');
wirft(fn() => Tischtelefon::einschalten($k, $echt, '999'), 'gibt es nicht', 'unbekannt');
$falsch = $echt; $falsch['nebenstellen'][0]['annehmen'] = 'x';
wirft(fn() => Anlage::speichern($falsch, $k), 'Annehmen am PC', 'Prüfung in anlage.py');

// Seite am Platz mit Tischtelefon: ohne Ton und Zugang; der Schalter steht beim Telefon
file_put_contents("$dir/ap/pc-telefon.json", json_encode(['format' => 1, 'telefone' => ['pc-a' => '201']]));
$o = aufruf($dir, '/telefon/fenster', 'waehlen');
check(str_contains($o, 'data-tisch="0"') && str_contains($o, 'fenster.js') && !str_contains($o, 'jssip') && !str_contains($o, 'data-ff-geraet') && !str_contains($o, 'data-ff="halten"') && !str_contains($o, 'einstellungen?b=telefone'), 'Fenster ohne Ton');
check(!preg_match('/ style="| on[a-z]+="|<script>/', $o), 'keine Skripte oder Stile in der Seite');
check(str_contains(aufruf($dir, '/telefon/fenster', '', 'pc-a', null, [], ['PRAXISHERZ_ROLLE' => 'admin']), 'einstellungen?b=telefone&amp;tel=201#annehmen'), 'Admin findet den Schalter');
check(str_contains(aufruf($dir, '/telefon/fenster/tisch', 'waehlen', 'pc-a', []), '"laeuft":false'), 'Stand ohne laufende Anlage');
check(str_contains(aufruf($dir, '/telefon/fenster/tisch', 'waehlen', 'pc-b', []), '#CODE=422') && str_contains(aufruf($dir, '/telefon/fenster/tisch', 'anrufe', 'pc-a', []), '#CODE=403'), 'nur am eigenen Platz und mit Recht');
check(str_contains(aufruf($dir, '/telefon/fenster/zugang', 'waehlen', 'pc-a', ['fenster' => $id]), '#CODE=422'), 'kein Zugang für ein Tischtelefon');
foreach ([['tisch', ['was' => 'annehmen', 'kennung' => str_repeat('a', 16)]], ['waehlen', ['nummer' => '0301234567']]] as [$w, $ein]) check(str_contains(aufruf($dir, "/telefon/fenster/$w", 'waehlen', 'pc-a', $ein, [], $fremd), 'Praxisherz-Symbol'), "$w nur am erkannten Rechner");
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201', '', null, null, [], ['PRAXISHERZ_ROLLE' => 'admin'], ['b' => 'telefone', 'tel' => '201']);
check(str_contains($o, 'value="annehmen-probe"') && str_contains($o, 'Ausprobieren und einschalten') && !str_contains($o, 'value="annehmen-aus"'), 'Schalter beim Telefon');
Anrufe::$basisOrdner = null; $GLOBALS['tf_test_modul'] = $k;
check(PcTelefon::fuerAgent(Anlage::laden(), 'pc-a') === ['ok' => true, 'fenster' => '', 'tisch' => tf_basis() . '/fenster'] && PcTelefon::fuerAgent(Anlage::laden(), 'pc-x') === ['ok' => true, 'fenster' => ''], 'Agent: nur ins Menü, nicht von selbst');
$starter = static fn(array $ein, string $plaetze = 'pc-a,pc-b,unbekannt'): string => aufruf($dir, '/starter/telefon', '', null, $ein, [], ['PRAXISHERZ_OEFFENTLICH' => 'starter', 'PRAXISHERZ_STARTER_GEPRUEFT' => '1', 'PRAXISHERZ_STARTER_PLAETZE' => $plaetze]);
foreach (['anrufer', 'suche', 'telefon', 'schlange', 'akte', 'praxisherz'] as $was) foreach (['', 'pc-b', 'pc-a1'] as $von) check(str_contains($o = $starter(['action' => $was, 'arbeitsplatz' => 'pc-a', 'q' => 'Must'], $von), 'nicht mit Praxisherz verbunden') && !str_contains($o, 'Muster'), "$was nur vom eigenen Rechner: $o");
check(str_contains($starter(['action' => 'waehlen', 'id' => str_repeat('a', 16), 'arbeitsplatz' => 'pc-a'], 'pc-b'), 'nicht mit Praxisherz verbunden'), 'Rückruf aus der Liste nur vom eigenen Rechner');
check(str_contains($o = $starter(['action' => 'waehlen', 'nummer' => '0301234567', 'arbeitsplatz' => 'pc-a'], 'pc-b'), '?waehlen=') && !str_contains($o, '"ok":true'), 'Nummer wählen am fremden Telefon: nur der Link zum Wählfeld: ' . $o);
check(str_contains($starter(['action' => 'anrufer', 'arbeitsplatz' => 'pc-a']), '"anrufer":'), 'am eigenen Rechner wie bisher');
check(str_contains($o = $starter(['action' => 'telefon', 'was' => 'auflegen', 'id' => str_repeat('a', 16), 'arbeitsplatz' => 'pc-a']), 'schon vorbei'), 'Agent: nur der angezeigte Anruf: ' . $o);
check(str_contains($o = $starter(['action' => 'schlange', 'an' => false, 'arbeitsplatz' => 'unbekannt']), 'kein Telefon zugeordnet') && str_contains($starter(['action' => 'schlange', 'an' => 'nein', 'arbeitsplatz' => 'pc-a']), 'Ungültige Anfrage'), 'Agent: Warteschlange nur für das Telefon dieses PCs: ' . $o);
check(str_contains($starter(['action' => 'telefon', 'was' => 'auflegen', 'id' => str_repeat('a', 16), 'arbeitsplatz' => 'pc-b']), 'kein Telefon'), 'Agent: PC ohne Telefon');

// Eine Nummer, viele Patienten: drei gleich, die übrigen versteckt; der gewählte steht beim nächsten Mal oben, ohne Nummer oder Namen in der Datei
zentral("$dir/patienten", static function ($z): void {
    foreach (['Anna', 'Berta', 'Carl', 'Dora', 'Emil'] as $i => $v) $z::speichern(0, ['nachname' => 'Muster', 'vorname' => $v, 'geburt' => '19' . (60 + $i) . '-05-04', 'nummer' => (string)(1001 + $i), 'tel' => ['0301234567'], 'tel_art' => ['']], 'patient');
});
$karte = static fn(int $rid = 0, string $patient = ''): string => FensterAnsicht::amTelefon($k, '0301234567', $rid, $patient)['html'];
$namen = static fn(string $h): array => preg_match_all('/<strong>Muster, (\w+)</', $h, $m) ? $m[1] : [];
$o = $karte();
check($namen($o) === ['Anna', 'Berta', 'Carl', 'Dora', 'Emil'] && substr_count($o, '<li hidden>') === 2 && str_contains($o, 'Alle anzeigen (5)') && str_contains($o, 'data-ff-filter '), 'drei gleich, alle im Suchfeld');
$dora = (int)Verzeichnis::nachPatientennummer('1004')['rid'];
check(str_contains($karte($dora), 'patient-karte') && $namen($karte())[0] === 'Dora', 'zuletzt gewählt steht oben');
$datei = (string)file_get_contents("$dir/daten/nummer-wahl.json");
check(!str_contains($datei, '1234567') && !str_contains($datei, 'Dora') && !preg_match('/\b1004\b/', $datei), 'Merkliste ohne Nummern und Namen');
$karte(0, '1002');
check($namen($karte())[0] === 'Berta', 'auch über die Suche');
Anrufer::wahlMerken('0309999999', $dora); Anrufer::wahlMerken('', $dora);
check(count((array)json_decode((string)file_get_contents("$dir/daten/nummer-wahl.json"), true)) === 1, 'nur bei Nummern mit mehreren Patienten');
echo "pc-telefon.php: alles in Ordnung\n";
