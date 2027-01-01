<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt).
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/zentral.php';
$dir = sys_get_temp_dir() . '/tf-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('a', 32);

function aufruf(string $dir, string $uri, string $rechte, string $rolle = 'benutzer', array $post = [], int $bestaetigt = 0, array $extra = []): string {
    $server = $extra + ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['admin' => $rolle === 'admin'])), 'REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => 'admin', 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'HTTP_HOST' => 'praxisherz.praxis.example.org', 'PRAXISHERZ_BESTAETIGT' => (string)$bestaetigt];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    // Der Modulschlüssel liegt im Test in einem eigenen Ordner: PraxisherzModul mit diesem Ordner vorab anlegen.
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_TELEFON_PERSONAL' => "$dir/personal_telefon", 'PRAXISHERZ_AUSTAUSCH' => "$dir/austausch-fehlt", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PATH' => '/usr/bin:/bin'];
    // Wie auf dem Server: open_basedir nur Programm- und Testordner (fand den Fehler mit „sqlite:file:…?mode=ro“, Telefon beta.25).
    $ob = dirname(__DIR__, 3) . PATH_SEPARATOR . $dir . PATH_SEPARATOR . sys_get_temp_dir();
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . $ob, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}

$o = aufruf($dir, '/telefon/', 'status');
check(str_contains($o, '#CODE=200') && str_contains($o, 'läuft nicht') && str_contains($o, 'noch keine Leitung'), 'Übersicht');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'status'), '#CODE=403'), 'Einstellungen ohne Recht');
check(str_contains(aufruf($dir, '/telefon/', ''), '#CODE=403'), 'ohne Rechte');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'leitung-speichern', 'praxisherz-csrf' => $csrf, 'anbieter' => '1und1', 'name' => 'Hauptnummer', 'benutzer' => '4930123456', 'passwort' => 'SIPgeheim']);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Hauptnummer'), 'Leitung über das Formular');
$a = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true);
$lid = (string)$a['leitungen'][0]['id'];
$o = aufruf($dir, '/telefon/einstellungen?b=leitungen&leitung=' . $lid, '', 'admin', ['aktion' => 'leitung-speichern', 'praxisherz-csrf' => $csrf, 'id' => $lid, 'anbieter' => '1und1', 'name' => 'Hauptnummer', 'benutzer' => '4930123456', 'codec1' => 'g722', 'codec2' => 'alaw', 'codec3' => '']);
$a = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true);
check($a['leitungen'][0]['codecs'] === 'g722,alaw' && str_contains($o, 'name="codec1"') && str_contains($o, '<option value="g722" selected>')
    && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/pjsip.conf"), "allow=g722,alaw\n"), 'Codecs je Leitung');
$o = aufruf($dir, '/telefon/einstellungen?b=leitungen&leitung=' . $lid, '', 'admin', ['aktion' => 'leitung-speichern', 'praxisherz-csrf' => $csrf, 'id' => $lid, 'anbieter' => '1und1', 'name' => 'Hauptnummer', 'benutzer' => '4930123456', 'codec1' => 'g722']);
check(str_contains($o, 'Rückfall'), 'Codecs ohne Rückfall abgelehnt');
$a = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true);
check(str_starts_with($a['leitungen'][0]['passwort'], 'v1:'), 'Passwort verschlüsselt gespeichert');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'netz-speichern', 'praxisherz-csrf' => $csrf, 'lokal' => '192.0.2.0/24']);
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'nebenstellen-anlegen', 'praxisherz-csrf' => $csrf, 'anzahl' => '2']);
check(str_contains($o, 'Telefone angelegt') && str_contains($o, 'tel=202') && str_contains($o, '>Tasten und Töne</a>'), 'Telefone angelegt');
$o = aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'nebenstelle-speichern', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'name' => 'Empfang', 'warteschlange' => '1']);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'value="Empfang"'), 'Mitarbeiter benennt Telefon');
$o = aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'nebenstelle-loeschen', 'praxisherz-csrf' => $csrf, 'nummer' => '201']);
check(str_contains($o, 'nur Admins'), 'Löschen nur Admin');
// Einrichtung der Telefone (Snom): MAC-Adresse und Schlüssel nur durch Admins.
$o = aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'nebenstelle-mac', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'mac' => '00:04:13:a1:b2:c3']);
check(str_contains($o, 'nur Admins') && !str_contains($o, '000413a1b2c3'), 'MAC-Adresse nur Admin');
$o = aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'prov-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1']);
check(str_contains($o, 'nur Admins'), 'Einrichtung einschalten nur Admin');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'nebenstelle-mac', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'mac' => 'kaputt']);
check(str_contains($o, 'MAC-Adresse ungültig'), 'Ungültige MAC-Adresse abgelehnt');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'nebenstelle-mac', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'mac' => '00:04:13:A1:B2:C3']);
check(str_contains($o, 'value="00:04:13:a1:b2:c3"'), 'MAC-Adresse gespeichert und angezeigt');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'prov-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1']);
check(preg_match('#http://praxisherz\.praxis\.example\.org:8780/[0-9a-f]{32}/\{mac\}\.xml#', $o) === 1 && str_contains($o, '1 Telefon'), 'Adresse für die Telefone mit Schlüssel');
preg_match('#8780/([0-9a-f]{32})/#', $o, $m1);
// „Einrichten erlauben“: Einschalten öffnet es für alle, danach je Telefon oder für alle, Restzeit, beenden; nur Admins, nur mit gültiger Sitzung
$fenster = fn() => json_decode((string)@file_get_contents("$dir/daten/prov-fenster.json"), true) ?: [];
check(($fenster()['alle'] ?? 0) > time() + 1700 && str_contains($o, 'noch 30 Min.') && str_contains($o, 'Einrichten ist jetzt 30 Minuten erlaubt'), 'Einschalten erlaubt das Einrichten für 30 Minuten');
$erl = fn(array $post, string $rechte = '', string $rolle = 'admin') => aufruf($dir, '/telefon/einstellungen', $rechte, $rolle, $post + ['praxisherz-csrf' => $csrf]);
check(str_contains($erl(['aktion' => 'prov-schliessen']), 'Eingerichtete Telefone laufen weiter') && $fenster() === [], 'Einrichten beendet');
check(str_contains($erl(['aktion' => 'prov-erlauben', 'nummer' => 'alle'], 'nebenstellen', 'benutzer'), 'nur Admins') && $fenster() === [], 'Einrichten erlauben nur Admins');
check(!str_contains($erl(['aktion' => 'prov-erlauben', 'nummer' => 'alle', 'praxisherz-csrf' => 'falsch']), 'dürfen sich jetzt') && $fenster() === [], 'Einrichten erlauben nur mit gültiger Sitzung');
$o = $erl(['aktion' => 'prov-erlauben', 'nummer' => '201']);
check(array_keys($fenster()) === ['000413a1b2c3'] && str_contains($o, 'erlaubt, noch 30 Min.') && str_contains($o, 'Telefon 201 darf sich jetzt 30 Minuten lang einrichten'), 'Einrichten für ein Telefon erlaubt');
$o = $erl(['aktion' => 'prov-erlauben', 'nummer' => '202']);
check(str_contains($o, 'keine MAC-Adresse') && !isset($fenster()['alle']), 'ohne MAC-Adresse keine Erlaubnis');
$erl(['aktion' => 'prov-schliessen']);
$erl(['aktion' => 'nebenstelle-mac', 'nummer' => '201', 'mac' => '00:04:13:A1:B2:C3']);
check($fenster() === [], 'Speichern ohne neue MAC-Adresse öffnet nichts');
$o = $erl(['aktion' => 'passwort-neu', 'nummer' => '201']);
check(array_keys($fenster()) === ['000413a1b2c3'] && str_contains($o, 'Einrichten ist jetzt 30 Minuten erlaubt'), 'neues Passwort erlaubt das Einrichten für dieses Telefon');
$erl(['aktion' => 'prov-schliessen']);
$erl(['aktion' => 'telefon-neu', 'nummer' => '201', 'neustart' => '0']);
check(array_keys($fenster()) === ['000413a1b2c3'], '„Einstellungen neu laden“ ist zugleich die Erlaubnis');
file_put_contents("$dir/daten/prov-fenster.json", json_encode(['alle' => time() - 5, '000413a1b2c3' => time() - 1]));
@mkdir("$dir/daten/prov-stand");
file_put_contents("$dir/daten/prov-stand/000413a1b2c3.json", json_encode(['abgewiesen' => ['zeit' => time(), 'ip' => '192.0.2.9']]));
$o = aufruf($dir, '/telefon/einstellungen?b=telefone', '', 'admin');
check(str_contains($o, 'möchte eingerichtet werden') && str_contains($o, '192.0.2.9'), 'Telefon hat gefragt: Erlaubnis gleich in der Liste');
check(!str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone', 'nebenstellen', 'benutzer'), 'möchte eingerichtet werden'), 'Hinweis nur für Admins');
$xml = glob("$dir/daten/prov/*/000413a1b2c3.xml")[0];
file_put_contents("$dir/daten/prov-stand/000413a1b2c3.json", json_encode(['zeit' => time(), 'ip' => '192.0.2.9', 'pruef' => str_repeat('0', 64)]));
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin'), 'Änderung noch nicht abgeholt'), 'Wartende Änderung sichtbar');
file_put_contents("$dir/daten/prov-stand/000413a1b2c3.json", json_encode(['zeit' => time(), 'ip' => '192.0.2.9', 'pruef' => str_repeat('0', 64), 'abgewiesen' => ['zeit' => time(), 'ip' => '192.0.2.10']]));
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin');
check(str_contains($o, 'neue Adresse im Netz') || str_contains($o, 'wartet auf Erlaubnis'), 'Neue Adresse: sagt, was zu tun ist');
file_put_contents("$dir/daten/prov-stand/000413a1b2c3.json", json_encode(['zeit' => time(), 'ip' => '192.0.2.9', 'pruef' => hash_file('sha256', $xml)]));
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin'), 'das eingerichtete Telefon läuft weiter'), 'Abgeholt: nichts zu tun');
unlink("$dir/daten/prov-stand/000413a1b2c3.json");
$datei = glob($dir . '/daten/prov/*/000413a1b2c3.xml');
check(count($datei) === 1 && str_contains((string)file_get_contents($datei[0]), '<user_name idx="1" perm="R">201</user_name>'), 'Einstellungsdatei erzeugt');
// Zweiter Port für Telefone im VPN (Router mit SIP-ALG fangen 5060 ab)
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'nebenstelle-mac', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'mac' => '00:04:13:A1:B2:C3', 'port' => '5062']);
$datei = glob($dir . '/daten/prov/*/000413a1b2c3.xml');
check(str_contains($o, '<option value="5062" selected>') && str_contains((string)file_get_contents($datei[0]), '{{HOST}}:5062</user_host>'), 'Port 5062 gespeichert und in der Einstellungsdatei');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'nebenstelle-mac', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'mac' => '00:04:13:A1:B2:C3', 'port' => '5060']);
check(str_contains((string)file_get_contents($datei[0]), '{{HOST}}</user_host>'), 'Port zurück auf 5060');
// Klingelton je Rufgruppe: in der Einstellungsdatei der Telefone
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'telefone-alle', 'praxisherz-csrf' => $csrf, 'klingelton_normal' => 'silent', 'klingelton_rot' => 'Ringer3', 'zeitserver' => '']);
$x = (string)file_get_contents($datei[0]);
check(str_contains($o, '<option value="silent" selected>') && str_contains($x, '<alert_group_ring_sound perm="R">silent</alert_group_ring_sound>') && str_contains($x, '<alert_external_ring_sound perm="R">Ringer3</alert_external_ring_sound>'), 'Klingelton je Rufgruppe gespeichert');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'telefone-alle', 'praxisherz-csrf' => $csrf, 'klingelton_normal' => 'kaputt', 'klingelton_rot' => 'standard']);
check(!str_contains((string)file_get_contents($datei[0]), 'alert_'), 'Klingelton zurück auf Standard, Unsinn wird Standard');
// Tasten und Kurzwahlen (Snom): gemeinsame Liste, eigene Liste je Telefon, Modell; Firmware je Modell
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=tasten', 'nebenstellen', 'benutzer', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['kurzwahl'], 'ziel' => ['112'], 'name' => ['x']]), 'nur Admins'), 'Tasten nur Admins');
$o = aufruf($dir, '/telefon/einstellungen?b=rufnummern', '', 'admin');
check(str_contains($o, 'Direktdurchwahl (rund um die Uhr)') && str_contains($o, 'name="dw_leitung[]"') && str_contains($o, 'name="dw_ziel[]"') && str_contains($o, 'value="zwecke-speichern"'), 'Feld Direktdurchwahl unter Rufnummern');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['blf', 'leer', 'kurzwahl', 'leer'], 'ziel' => ['202', '', '030 1234567', ''], 'name' => ['', '', 'Labor', '']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Tasten für alle Telefone') && str_contains($o, 'value="030 1234567"'), 'Tasten für alle gespeichert');
$xml = (string)file_get_contents($datei[0]);
check(str_contains($xml, 'perm="">blf &lt;sip:202@{{HOST}};user=phone&gt;|*8</fkey>') && str_contains($xml, 'label="Labor" perm="">speed 0301234567</fkey>') && !str_contains($xml, 'idx="1" context'), 'Tasten in der Einstellungsdatei');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['blf'], 'ziel' => ['799'], 'name' => ['']]);
check(str_contains($o, 'vorhandene Nebenstelle') && str_contains((string)file_get_contents($datei[0]), 'blf &lt;sip:202@'), 'Lampe nur für vorhandene Nebenstellen; alter Stand bleibt');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten&tel=201', '', 'admin', ['aktion' => 'nebenstelle-tasten', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'modell' => 'd735', 'eigene' => '1', 'art' => ['kurzwahl'], 'ziel' => ['112'], 'name' => ['Notruf']]);
check(str_contains($o, 'Gespeichert.') && str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin'), '<option value="D735" selected>') && str_contains($o, 'name="eigene" value="1" checked') && str_contains($o, 'Alle Telefone</a>') && str_contains($o, 'aria-current="page">Tasten</a>'), 'Eigene Tasten und Modell je Telefon');
$xml = (string)file_get_contents($datei[0]);
check(str_contains($xml, 'label="Notruf" perm="">speed 112</fkey>') && !str_contains($xml, 'blf &lt;sip:') && !str_contains($xml, 'firmware'), 'Eigene Tasten gehen vor; ohne Datei keine Firmware');
mkdir("$dir/daten/firmware");
file_put_contents("$dir/daten/firmware/D735.bin", str_repeat('F', 2048));
$o = aufruf($dir, '/telefon/einstellungen?b=tasten&tel=201', '', 'admin', ['aktion' => 'nebenstelle-tasten', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'modell' => 'D735']);
$xml = (string)file_get_contents($datei[0]);
check(preg_match('#<firmware perm="">http://\{\{HOST\}\}:8780/[0-9a-f]{32}/firmware/D735\.bin</firmware>#', (string)file_get_contents(dirname($datei[0]) . '/fw-D735.xml')) === 1 && str_contains($xml, '/firmware/D735.xml</firmware_status>') && !str_contains($xml, '<firmware perm') && str_contains($xml, 'blf &lt;sip:202@'), 'Firmware-Adresse nur in der Firmware-Datei; ohne Haken wieder die gemeinsamen Tasten');
// Wählen am PC: Favoriten für das Menü am Symbol des Agenten (nur Admins), Abfrage durch den Agenten mit dem Starter-Schlüssel
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=pc', 'nebenstellen', 'benutzer', ['aktion' => 'pc-favoriten', 'praxisherz-csrf' => $csrf, 'fav_name' => ['x'], 'fav_nummer' => ['030 12345']]), 'nur Admins'), 'Favoriten nur Admins');
$o = aufruf($dir, '/telefon/einstellungen?b=pc', '', 'admin', ['aktion' => 'pc-favoriten', 'praxisherz-csrf' => $csrf, 'kurztaste' => '1', 'fav_name' => ['Klinik Beispiel, Pforte', '', 'Labor'], 'fav_nummer' => ['030 / 123-4567', '', '+49 30 7654321']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, '2 Favoriten') && str_contains($o, 'value="Klinik Beispiel, Pforte"') && str_contains($o, 'value="0301234567"') && str_contains($o, 'name="kurztaste" value="1" checked'), 'Favoriten gespeichert und angezeigt');
$fav = fn() => json_decode((string)file_get_contents("$dir/daten/pc-favoriten.json"), true);
check($fav() === ['kurztaste' => true, 'favoriten' => [['name' => 'Klinik Beispiel, Pforte', 'nummer' => '0301234567'], ['name' => 'Labor', 'nummer' => '+49307654321']]], 'Favoriten für den Agenten');
$o = aufruf($dir, '/telefon/einstellungen?b=pc', '', 'admin', ['aktion' => 'pc-favoriten', 'praxisherz-csrf' => $csrf, 'fav_name' => ['Nur Name'], 'fav_nummer' => ['']]);
check(str_contains($o, 'Bitte Name und eine gültige Rufnummer eintragen') && count($fav()['favoriten']) === 2, 'Favorit ohne Nummer wird abgelehnt, die Liste bleibt');
aufruf($dir, '/telefon/einstellungen?b=pc', '', 'admin', ['aktion' => 'pc-favoriten', 'praxisherz-csrf' => $csrf, 'fav_name' => ['Labor'], 'fav_nummer' => ['030 7654321']]);
check($fav()['kurztaste'] === false, 'Tastenkürzel abschaltbar');
// Seite eines Telefons (Variante 1, 20.12.2026): Gerät in einem Formular; Modell „automatisch“ nimmt das erkannte Modell für die Firmware
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'name' => 'Empfang', 'modell' => '', 'mac' => '00:04:13:A1:B2:C3', 'port' => '5062', 'warteschlange' => '1']);
check(str_contains($o, 'Gespeichert.') && str_contains($o, '201 · Empfang') && str_contains($o, '<option value="5062" selected>') && str_contains($o, 'automatisch (wird beim ersten Abruf erkannt)'), 'Gerät gespeichert');
check(!str_contains((string)file_get_contents($datei[0]), '<firmware '), 'ohne Modell keine Firmware');
@mkdir("$dir/daten/prov-stand");
file_put_contents("$dir/daten/prov-stand/000413a1b2c3.json", json_encode(['zeit' => time(), 'ip' => '192.0.2.7', 'modell' => 'D735', 'firmware' => '10.1.184.14']));
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'name' => 'Empfang', 'modell' => '', 'mac' => '00:04:13:A1:B2:C3', 'port' => '5060', 'warteschlange' => '1']);
check(str_contains($o, 'automatisch (erkannt: D735)') && str_contains($o, '<dt>Firmware</dt><dd>10.1.184.14</dd>') && str_contains((string)file_get_contents($datei[0]), '/firmware/D735.xml</firmware_status>'), 'erkanntes Modell gilt für die Firmware');
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'name' => 'Empfang', 'modell' => '', 'mac' => '00:04:13:A1:B2:C3', 'port' => '5060', 'warteschlange' => '1', 'webmenue' => 'http://192.0.2.7:8080/']);
check(str_contains($o, 'name="webmenue" value="192.0.2.7:8080"'), 'Adresse fürs Webmenü gespeichert');
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&r=technik', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'name' => 'Empfang', 'modell' => '', 'mac' => '00:04:13:A1:B2:C3', 'port' => '5060', 'warteschlange' => '1', 'geraete' => '2']);
$o2 = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=202&r=technik', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'praxisherz-csrf' => $csrf, 'nummer' => '202', 'name' => 'Labor', 'modell' => '', 'mac' => '', 'port' => '5063', 'warteschlange' => '1']);
$pj = (string)file_get_contents("$dir/daten/asterisk/etc/pjsip-kfx-telefonie.conf");
check(str_contains($o2, '<option value="5063" selected>') && str_contains($pj, 'transport=transport-kfx-phone-tls') && str_contains($pj, 'media_encryption=sdes')
    && is_file("$dir/daten/tls/anlage.crt"), 'Telefon verschlüsselt (Port 5063)');
check(str_contains($o, '<option value="2" selected>zwei Geräte') && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/pjsip-kfx-telefonie.conf"), "[201]\ntype=aor\nmax_contacts=2\n"), 'zwei Geräte je Nebenstelle');
$o = aufruf($dir, '/telefon/einstellungen?b=telefone', '', 'admin');
check(str_contains($o, 'class="tf-eintrag"') && str_contains($o, 'tel=201') && !str_contains($o, '10.1.184.14') && !str_contains($o, 'name="mac"') && str_contains($o, '?b=alle">') && str_contains($o, '?b=pc">') && str_contains($o, '?b=einrichtung">'), 'schlanke Liste mit vier Reitern');
// Formular je Reiter: der andere Reiter behält seine Angaben
aufruf($dir, '/telefon/einstellungen?b=telefone&tel=202', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'teil' => 'telefon', 'praxisherz-csrf' => $csrf, 'nummer' => '202', 'name' => 'Labor 2', 'direkt' => '1']);
$n202 = array_values(array_filter(json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['nebenstellen'], fn($n) => $n['nummer'] === '202'))[0];
check($n202['name'] === 'Labor 2' && !$n202['warteschlange'] && $n202['port'] === 5063 && $n202['direkt'] === true, 'Reiter „Telefon“ lässt Port und Gerät stehen');
aufruf($dir, '/telefon/einstellungen?b=telefone&tel=202&r=technik', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'teil' => 'technik', 'praxisherz-csrf' => $csrf, 'nummer' => '202', 'modell' => 'D785', 'mac' => '', 'port' => '5063']);
$n202 = array_values(array_filter(json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['nebenstellen'], fn($n) => $n['nummer'] === '202'))[0];
check($n202['name'] === 'Labor 2' && !$n202['warteschlange'] && $n202['modell'] === 'D785' && $n202['direkt'] === true, 'Reiter „Technik“ lässt Name und Warteschlange stehen');
aufruf($dir, '/telefon/einstellungen?b=telefone&tel=202', '', 'admin', ['aktion' => 'nebenstelle-geraet', 'praxisherz-csrf' => $csrf, 'nummer' => '202', 'name' => 'Labor', 'mac' => '', 'port' => '5063', 'warteschlange' => '1']);
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&t=firmware', '', 'admin');
check(str_contains($o, 'Jetzt installieren') && str_contains($o, 'value="modell:D735"'), 'Firmware-Reiter zählt Telefone mit erkanntem Modell');
check(str_contains($o, 'tf-fw-stand') && str_contains($o, '10.1.184.14') && !str_contains($o, 'aktuell</span>') && !str_contains($o, 'älter</span>'), 'installierte Firmware im Firmware-Reiter; ohne bekannte Version keine Farbe');
file_put_contents("$dir/daten/firmware/D735.json", json_encode(['sha256' => '', 'name' => 'snomD735-10.1.215.13-SIP-r.bin', 'version' => '10.1.215.13']));
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&t=firmware', '', 'admin'), '10.1.184.14 <span class="tag warn">älter</span>'), 'gelb: älter als die bereitgestellte');
file_put_contents("$dir/daten/firmware/D735.json", json_encode(['sha256' => '', 'name' => 'snomD735-10.1.184.14-SIP-r.bin']));
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&t=firmware', '', 'admin'), '10.1.184.14 <span class="tag ok">aktuell</span>'), 'grün: aktuell (Version aus dem Dateinamen)');
unlink("$dir/daten/firmware/D735.json");
// Firmware über Link (nur snom.com) und Hinweis auf neue Firmware
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'firmware-link', 'praxisherz-csrf' => $csrf, 'url' => 'https://example.org/snomD735-10.1.1.1-SIP-r.bin']);
check(str_contains($o, 'https-Link von snom.com') && !is_file($dir . '/daten/kienzlefon/auftrag.json'), 'Firmware-Link nur von snom.com');
@unlink($dir . '/daten/kienzlefon/auftrag-status.json');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'firmware-link', 'praxisherz-csrf' => $csrf, 'url' => 'https://downloads.snom.com/fw/10.1.215.13/bin/snomD735-10.1.215.13-SIP-r.bin']);
$auf = json_decode((string)@file_get_contents($dir . '/daten/kienzlefon/auftrag.json'), true);
check(($auf['aktion'] ?? '') === 'firmware-laden' && ($auf['modell'] ?? '') === 'D735' && str_contains((string)($auf['url'] ?? ''), 'snomD735-10.1.215.13'), 'Firmware-Link als Auftrag: ' . json_encode($auf));
@unlink($dir . '/daten/kienzlefon/auftrag.json');
file_put_contents($dir . '/daten/firmware/neu.json', json_encode(['zeit' => time(), 'fehler' => '', 'modelle' => ['D735' => ['version' => '10.9.1.1', 'url' => 'https://downloads.snom.com/fw/10.9.1.1/bin/snomD735-10.9.1.1-SIP-r.bin']]]));
$o = aufruf($dir, '/telefon/einstellungen?b=firmware', '', 'admin');
check(str_contains($o, 'Firmware 10.9.1.1') && str_contains($o, 'Herunterladen') && str_contains($o, 'Jetzt nach neuer Firmware suchen'), 'Hinweis auf neue Firmware');
unlink($dir . '/daten/firmware/neu.json');
$o = aufruf($dir, '/telefon/einstellungen?b=firmware', '', 'admin');
check(str_contains($o, 'Firmware der Telefone') && str_contains($o, '<strong>D735</strong>') && str_contains($o, 'data-tf-firmware="/telefon/firmware"'), 'Firmware in der Liste');
// Design-Linie: je Karte höchstens ein grüner Knopf, keine Karte in der Karte
foreach (['alle', 'firmware', 'sprachmenue', 'einrichtung'] as $b) {
    $karten = array_slice(explode('<section class="card', aufruf($dir, '/telefon/einstellungen?b=' . $b, '', 'admin')), 1);
    check($karten !== [], "Bereich $b vorhanden");
    foreach ($karten as $i => $karte) {
        $karte = explode('</section>', $karte)[0];
        check(substr_count($karte, 'class="primary"') + substr_count($karte, 'class="button primary"') <= 1, "Bereich $b, Karte $i: höchstens ein grüner Knopf");
        check(!str_contains($karte, '<div class="card'), "Bereich $b, Karte $i: keine Karte in der Karte");
    }
}
check(str_contains(aufruf($dir, '/telefon/firmware?modell=D735&von=0&gesamt=5000', 'nebenstellen', 'benutzer', ['x' => '1']), 'nur Admins'), 'Firmware hochladen nur Admins');
check(str_contains(aufruf($dir, '/telefon/firmware?modell=D735&von=0&gesamt=5000', '', 'admin', ['x' => '1']), 'Sitzung abgelaufen'), 'Firmware hochladen nur mit CSRF-Kopf');
check(str_contains(aufruf($dir, '/telefon/firmware?modell=..&von=0&gesamt=5000', '', 'admin', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), 'Modell ungültig'), 'Firmware: Modell geprüft');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'firmware-loeschen', 'praxisherz-csrf' => $csrf, 'modell' => 'D735']);
check(str_contains($o, 'Firmware gelöscht') && !is_file("$dir/daten/firmware/D735.bin") && !str_contains((string)file_get_contents($datei[0]), 'firmware'), 'Firmware gelöscht, Adresse aus der Einstellungsdatei');
// Weitere Tastenarten: Bitte nicht stören, Rufumleitung, Heranholen, Parkplatz
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['ruhe', 'umleitung', 'holen', 'parken'], 'ziel' => ['', '202', '', '702'], 'name' => ['', '', '', '']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Bitte nicht stören an/aus') && str_contains($o, 'value="702"'), 'Weitere Tastenarten gespeichert');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['umleitung'], 'ziel' => [''], 'name' => ['']]);
check(str_contains($o, 'Für die Rufumleitung bitte das Ziel angeben'), 'Rufumleitung ohne Ziel abgelehnt');
aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf]);
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'prov-schluessel-neu', 'praxisherz-csrf' => $csrf]);
preg_match('#8780/([0-9a-f]{32})/#', $o, $m2);
check(($m1[1] ?? '') !== '' && ($m2[1] ?? '') !== '' && $m1[1] !== $m2[1] && !is_dir($dir . '/daten/prov/' . $m1[1]) && is_file($dir . '/daten/prov/' . $m2[1] . '/000413a1b2c3.xml'), 'Neuer Schlüssel ersetzt den alten');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'prov-speichern', 'praxisherz-csrf' => $csrf]);
check(glob($dir . '/daten/prov/*/*') === [], 'Ausgeschaltet: keine Dateien');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'zugang-zeigen', 'praxisherz-csrf' => $csrf, 'nummer' => '201']);
check(!str_contains($o, 'Zugang für Telefon'), 'Zugang nur nach frischer Bestätigung');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'zugang-zeigen', 'praxisherz-csrf' => $csrf, 'nummer' => '201'], time());
check(str_contains($o, 'Zugang für Telefon 201') && preg_match('#<dt>Passwort</dt><dd><code>[A-Za-z0-9]{24}</code>#', $o) === 1, 'Zugang mit Bestätigung');
check(preg_match('#Benutzer <code>admin</code>, Passwort <code>([A-Za-z0-9]{20})</code>#', $o, $am) === 1 && preg_match('#Admin-PIN am Telefon</dt><dd><code>[0-9]{8}</code>#', $o) === 1 && str_contains($o, 'Port 5060, UDP'), 'Admin-Zugang des Telefons im Zugang');
check(!str_contains($o, 'http://admin:') && str_contains($o, 'data-copy="' . ($am[1] ?? 'x') . '">Webmenü-Passwort kopieren'), 'Webmenü-Link ohne Passwort, Passwort zum Kopieren');
$gespeichert = (string)file_get_contents($dir . '/daten/anlage.json');
check(!str_contains($gespeichert, $am[1] ?? 'x') && str_contains($gespeichert, '"admin": "v1:'), 'Admin-Zugang verschlüsselt gespeichert');
// Rückweg nach der Bestätigung (Wunsch des Nutzers 21.12.2026): GET ?tel=&zugang= zeigt den Zugang nur Admins mit frischer Bestätigung.
$o = aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&zugang=201', '', 'admin', [], time());
check(str_contains($o, 'Zugang für Telefon 201') && str_contains($o, 'data-copy="' . ($am[1] ?? 'x') . '">Kopieren</button>'), 'Nach der Bestätigung öffnet sich der Zugang wieder, mit Kopieren-Knopf');
check(!str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&zugang=201', '', 'admin'), 'Zugang für Telefon'), 'Rückweg ohne frische Bestätigung zeigt nichts');
check(!str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&zugang=201', 'nebenstellen', 'benutzer', [], time()), 'Zugang für Telefon'), 'Rückweg nur für Admins');
check(!str_contains(aufruf($dir, '/telefon/einstellungen?b=telefone&tel=201&zugang=299', '', 'admin', [], time()), 'Zugang für Telefon'), 'Rückweg nur für vorhandene Telefone');
check(str_contains(aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'netz-speichern', 'praxisherz-csrf' => 'falsch']), '#CODE=403'), 'CSRF');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'sprachmenue-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1', 'tts' => 'piper']);
check(str_contains($o, 'zuerst die eingehende Telefonleitung'), 'Sprachmenü braucht die Telefonleitung');
$lid = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['leitungen'][0]['id'];
aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'zwecke-speichern', 'praxisherz-csrf' => $csrf, 'tel_leitung_ein' => $lid, 'tel_nummer_ein' => '4930123456', 'tel_aus_zaehlt' => '1']);
// Rufnummern je Bereich speichern: die anderen Bereiche bleiben
$zw = fn() => json_decode((string)file_get_contents("$dir/daten/anlage.json"), true);
$vorZw = $zw();
aufruf($dir, '/telefon/einstellungen?b=ausgehend', '', 'admin', ['aktion' => 'zwecke-speichern', 'teil' => 'aus', 'praxisherz-csrf' => $csrf, 'tel_leitung_aus' => '', 'tel_kennung_aus' => '4930123457', 'tel_aus_zaehlt' => '1', 'tel_ausland' => '1']);
$nachZw = $zw();
check($nachZw['telefon']['nummer_ein'] === '4930123456' && $nachZw['telefon']['leitung_ein'] === $lid && $nachZw['telefon']['kennung_aus'] === '4930123457' && $nachZw['telefon']['ausland'] === true && $nachZw['fax'] === $vorZw['fax'], 'Anrufe nach außen: eingehende Nummer und Fax bleiben');
aufruf($dir, '/telefon/einstellungen?b=rufnummern', '', 'admin', ['aktion' => 'zwecke-speichern', 'teil' => 'ein', 'praxisherz-csrf' => $csrf, 'tel_leitung_ein' => $lid, 'tel_nummer_ein' => '4930123456', 'ueb_leitung' => '', 'ueb_nummer' => '']);
check($zw()['telefon'] == $nachZw['telefon'], 'Anrufe von außen: ausgehende Angaben bleiben');
aufruf($dir, '/telefon/einstellungen?b=fax', '', 'admin', ['aktion' => 'zwecke-speichern', 'teil' => 'fax', 'praxisherz-csrf' => $csrf, 'fax_leitung' => '', 'fax_nummer' => '', 'fax_name' => 'Praxis Beispiel']);
check($zw()['telefon'] == $nachZw['telefon'] && $zw()['fax']['name'] === 'Praxis Beispiel', 'Fax-Leitung: Telefon bleibt');
aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'zwecke-speichern', 'praxisherz-csrf' => $csrf, 'tel_leitung_ein' => $lid, 'tel_nummer_ein' => '4930123456', 'tel_aus_zaehlt' => '1']);
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'sprachmenue-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1', 'tts' => 'piper']);
check(str_contains($o, 'Gespeichert.') && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/extensions-kfx-telefonie.conf"), 'Goto(kienzlefon-entry,s,1)'), 'Sprachmenü über die Seite eingeschaltet');
// Seite „Sprachmenü“: Zeiten, Texte, Tasten (Recht sprachmenue, echte Prüfung durch Kienzlefon über lib/anlage.py).
check(str_contains(aufruf($dir, '/telefon/sprachmenue', 'nebenstellen'), '#CODE=403'), 'Sprachmenü ohne Recht');
// Einfacher Ablauf (Telefon beta.76, Vorgabe): Kette mit Tasten 1/2/3/9, Bausteine einstellbar; danach zurück auf „ausführlich“ für die Tests darunter.
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue');
check(str_contains($o, '#CODE=200') && str_contains($o, 'class="tf-knoten blau an" href="/telefon/sprachmenue?b=e-menue#tf-bereich"') && str_contains($o, 'Taste 1: Rezept oder Überweisung')
    && str_contains($o, 'Taste 2: Terminwunsch') && str_contains($o, 'Taste 3: Mit der Praxis sprechen') && str_contains($o, 'Taste 9: Medizinisches Fachpersonal')
    && str_contains($o, 'name="taste[rezept]" value="1"') && str_contains($o, 'Ansagen fehlen noch'), 'Einfacher Ablauf: Kette und Tasten');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-person', 'sprachmenue');
check(str_contains($o, 'name="text[geburtsdatum]"') && str_contains($o, 'Name, je nach Nummer Geburtsdatum') && !str_contains($o, 'nur bei unbekannter Nummer'), 'Baustein Name und Geburtsdatum');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-fach', 'sprachmenue');
check(str_contains($o, 'href="/telefon/sprachmenue?b=e-fach#tf-bereich" aria-current="true"') && preg_match('#name="text\[fach_hinweis\]"[^>]*>Diese Leitung ist nur für#', $o) === 1 && str_contains($o, 'Rotes Telefon klingelt'), 'Baustein Rotes Telefon mit gesprochenem Text');
$zeitenRecht = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => ['zeiten']]))];
check(str_contains(aufruf($dir, '/telefon/sprachmenue?b=e-zu', 'sprachmenue', 'benutzer', [], 0, $zeitenRecht), 'href="/verwaltung/zeiten">Öffnungszeiten öffnen</a>'), 'Baustein Vertretung');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-menue', 'sprachmenue', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf, 'taste' => ['rezept' => '1', 'termin' => '1']]);
check(str_contains($o, 'nur einmal'), 'Einfach: doppelte Taste abgelehnt');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-person', 'sprachmenue', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf, 'text' => ['danke' => 'Danke und auf Wiederhören.']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Danke und auf Wiederhören.') && is_file("$dir/daten/kienzlefon/einfach.json")
    && str_contains((string)file_get_contents("$dir/daten/kienzlefon/einfach.json"), 'Danke und auf'), 'Einfach: Text gespeichert und an die Anlage gegeben');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf]), 'fehlt das Recht'), 'Einfach nur mit Recht');
// Akuttermin im Telefonmenü: Baustein nur mit Kalender, Texte, Hörprobe nur mit Recht und festen Namen
$mitKalender = ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/telefon/' => 'Telefon', '/kalender/' => 'Kalender'], 'ids' => ['/telefon/' => 'telefon', '/kalender/' => 'kalender']]))];
check(!str_contains(aufruf($dir, '/telefon/sprachmenue?b=e-akut', 'sprachmenue'), 'Akuttermin buchen'), 'ohne Kalender kein Baustein');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-akut', 'sprachmenue', 'benutzer', [], 0, $mitKalender);
check(str_contains($o, 'href="/telefon/sprachmenue?b=e-akut#tf-bereich" aria-current="true"') && str_contains($o, 'href="/kalender/einstellungen#telefonmenue"') && str_contains($o, '<small>ausgeschaltet</small>')
    && str_contains($o, '<strong>Akuttermin buchen</strong><small>') && !str_contains($o, '<strong>&lt;</strong>')
    && strpos($o, 'b=e-termin#') < strpos($o, 'b=e-akut#') && str_contains($o, 'name="aktion" value="akut-speichern"'), 'Baustein Akuttermin unter dem Terminwunsch');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-akut', 'sprachmenue', 'benutzer', ['aktion' => 'akut-speichern', 'praxisherz-csrf' => $csrf, 'text' => ['akut_frei' => 'Diese Zeiten sind frei:']], 0, $mitKalender);
check(str_contains($o, 'Gespeichert.') && str_contains($o, '>Diese Zeiten sind frei:</textarea>') && str_contains((string)file_get_contents("$dir/daten/kienzlefon/akut.json"), 'Diese Zeiten sind frei:'), 'Text gespeichert und an die Anlage gegeben');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-akut', 'sprachmenue', 'benutzer', ['aktion' => 'akut-speichern', 'praxisherz-csrf' => $csrf, 'text' => ['akut_notfall' => 'Legen Sie auf.']], 0, $mitKalender);
check(!str_contains($o, 'Gespeichert.') && str_contains($o, '1 1 2'), 'ohne Notruf abgelehnt');
check(str_contains(aufruf($dir, '/telefon/sprachmenue', 'vorgaenge', 'benutzer', ['aktion' => 'akut-speichern', 'praxisherz-csrf' => $csrf]), '#CODE=403'), 'Texte nur mit Recht');
if (!is_dir("$dir/daten/kienzlefon/akut")) mkdir("$dir/daten/kienzlefon/akut", 0700, true);
foreach (['akut_frage', 'z-heute-0620'] as $x) file_put_contents("$dir/daten/kienzlefon/akut/$x.wav", 'RIFFtest');
check(str_starts_with(aufruf($dir, '/telefon/akut-ansage/akut_frage', 'sprachmenue'), 'RIFFtest'), 'Hörprobe');
check(str_contains(aufruf($dir, '/telefon/akut-ansage/akut_frage', 'vorgaenge'), '#CODE=403') && str_contains(aufruf($dir, '/telefon/akut-ansage/akut_danke', 'sprachmenue'), '#CODE=404'), 'Hörprobe nur mit Recht und vorhanden');
foreach (['z-heute-0620', '..%2Fstand', 'beispiel9'] as $x) check(str_contains(aufruf($dir, "/telefon/akut-ansage/$x", 'sprachmenue'), '#CODE=404'), "Hörprobe nur feste Namen: $x");
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf, 'ablauf' => 'ausfuehrlich']);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'href="/telefon/sprachmenue?b=e-ablauf#tf-bereich"'), 'Zurück auf ausführlich, Umschalter bleibt');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue');
// Sprachablauf als Kette (Telefon beta.56): links die Bausteine als Links, rechts genau ein Bereich.
check(str_contains($o, '#CODE=200') && str_contains($o, 'Öffnungszeiten') && str_contains($o, 'name="zeit[oeffnungszeiten][montag]"') && !str_contains($o, 'name="ansage[greeting_open]"')
    && str_contains($o, 'class="tf-ablauf"') && str_contains($o, 'href="/telefon/sprachmenue?b=t-menue#tf-bereich"') && str_contains($o, '<em>geschlossen</em>')
    && str_contains($o, 'class="tf-knoten gelb an" href="/telefon/sprachmenue?b=z-oeffnungszeiten#tf-bereich" aria-current="true"'), 'Sprachablauf: Kette, erster Baustein gewählt');
check(str_contains(aufruf($dir, '/telefon/sprachmenue?b=t-begruessung', 'sprachmenue'), 'name="ansage[greeting_open]"'), 'Baustein Begrüßung');
$o = aufruf($dir, '/telefon/sprachmenue?b=t-menue', 'sprachmenue');
check(str_contains($o, 'name="taste[rezept]"') && str_contains($o, 'class="tf-knoten blau an"'), 'Baustein Auswahl');
check(str_contains(aufruf($dir, '/telefon/sprachmenue?b=t-warteschlange', 'sprachmenue'), 'Zahlwörter'), 'Baustein Warteschlange');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue');
$n = 0;
foreach (['telefonzeiten', 'apothekenzeiten', 'fachstellenzeiten', 'oeffnungszeiten'] as $s) $n += substr_count(aufruf($dir, "/telefon/sprachmenue?b=z-$s", 'sprachmenue'), 'data-zeiten-von="oeffnungszeiten" data-zeiten-werte="{');
check($n === 3, 'Zeiten der Praxis übernehmen: Knopf bei Telefonzeiten, Apotheken und Pflege, Krankenhaus (bringt die Werte selbst mit)');
check(str_contains(aufruf($dir, '/telefon/', 'sprachmenue'), '/telefon/sprachmenue'), 'Link zum Sprachmenü in der Übersicht');
preg_match('/name="stand" value="([a-f0-9]{64})"/', $o, $m);
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'sprachmenue-texte', 'praxisherz-csrf' => $csrf, 'stand' => $m[1],
    'zeit' => ['telefonzeiten' => ['montag' => '08:00-12:00, 14:00-17:00', 'dienstag' => '08:00-12:00']], 'ansage' => ['emergency' => 'Bei Notfällen wählen Sie bitte die eins eins zwei.'], 'modus' => ['emergency' => 'immer']]);
check(str_contains($o, 'Gespeichert.') && str_contains(aufruf($dir, '/telefon/sprachmenue?b=z-telefonzeiten', 'sprachmenue'), 'value="08:00-12:00, 14:00-17:00"')
    && str_contains(aufruf($dir, '/telefon/sprachmenue?b=t-begruessung', 'sprachmenue'), 'Bei Notfällen wählen Sie bitte die eins eins zwei.'), 'Zeiten und Text gespeichert');
check(str_contains($o, 'Stimme eingerichtet ist'), 'Hinweis ohne Sprachausgabe');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'sprachmenue-texte', 'praxisherz-csrf' => $csrf, 'stand' => $m[1], 'zeit' => ['telefonzeiten' => ['montag' => '8-12']]]);
check(str_contains($o, 'inzwischen geändert'), 'Veralteter Stand');
preg_match('/name="stand" value="([a-f0-9]{64})"/', $o, $m);
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'sprachmenue-texte', 'praxisherz-csrf' => $csrf, 'stand' => $m[1], 'taste' => ['rezept' => '1']]);
check(str_contains($o, 'doppelt'), 'Doppelte Taste abgelehnt');
check(str_contains(aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'netz-speichern', 'praxisherz-csrf' => $csrf]), 'nur Admins'), 'Andere Aktionen nur Admin');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'sprachmenue-texte', 'praxisherz-csrf' => $csrf]), 'fehlt das Recht'), 'Texte nur mit Recht');
// Öffnungszeiten aus der Basis (Verbindung „zeiten“): Öffnungs- und Telefonzeiten nur anzeigen und beim Speichern nicht überschreiben
@mkdir("$dir/verbindungen");
$vorher = @file_get_contents("$dir/verbindungen/telefon.json");
$verb = json_decode((string)$vorher, true) ?: [];
file_put_contents("$dir/verbindungen/telefon.json", json_encode($verb + ['zeiten' => ['format' => 1, 'stand' => str_repeat('c', 32), 'woche' => [], 'ereignisse' => []]]));
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue');
check(!str_contains($o, 'Urlaube und Schließungen</a>') && str_contains($o, 'Öffnungszeiten der Praxis') && str_contains($o, 'Bitte den Admin fragen.'), 'ohne Recht auf die Öffnungszeiten kein Link ins Leere');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', [], 0, $zeitenRecht);
check(str_contains($o, 'href="/verwaltung/zeiten">Urlaube und Schließungen</a>') && str_contains($o, 'href="/verwaltung/zeiten?ansicht=woche">Zeiten ändern</a>') && str_contains($o, 'name="zeit[oeffnungszeiten][montag]" value="" maxlength="200" placeholder="geschlossen" pattern="[0-9:\\-, ;]*" inputmode="numeric" disabled')
    && !str_contains(aufruf($dir, '/telefon/sprachmenue?b=z-telefonzeiten', 'sprachmenue'), 'data-zeiten-von') && str_contains(aufruf($dir, '/telefon/sprachmenue?b=z-apothekenzeiten', 'sprachmenue'), 'data-zeiten-von'), 'Zeiten aus der Basis nur angezeigt');
$o = aufruf($dir, '/telefon/sprachmenue?b=z-apothekenzeiten', 'sprachmenue');
preg_match('/name="stand" value="([a-f0-9]{64})"/', $o, $m);
$o = aufruf($dir, '/telefon/sprachmenue?b=z-telefonzeiten', 'sprachmenue', 'benutzer', ['aktion' => 'sprachmenue-texte', 'praxisherz-csrf' => $csrf, 'stand' => $m[1], 'zeit' => ['telefonzeiten' => ['montag' => '09:00-10:00']]]);
check(!str_contains($o, 'value="09:00-10:00"') && str_contains($o, 'value="08:00-12:00, 14:00-17:00"'), 'Telefonzeiten trotz Basis überschrieben');
if ($vorher === false) unlink("$dir/verbindungen/telefon.json"); else file_put_contents("$dir/verbindungen/telefon.json", $vorher);
if (!is_dir("$dir/daten/kienzlefon/ansagen-master")) mkdir("$dir/daten/kienzlefon/ansagen-master", 0700, true);
file_put_contents("$dir/daten/kienzlefon/ansagen-master/emergency.wav", 'RIFF0000WAVE');
$o = aufruf($dir, '/telefon/ansage/emergency.wav', 'sprachmenue');
check(str_starts_with($o, 'RIFF0000WAVE'), 'Ansage anhören');
check(str_contains(aufruf($dir, '/telefon/ansage/emergency.wav', 'nebenstellen'), '#CODE=403'), 'Anhören nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/ansage/fehlt.wav', 'sprachmenue'), '#CODE=404'), 'Fehlende Ansage');
check(str_contains(aufruf($dir, '/telefon/sprachmenue?b=t-begruessung', 'sprachmenue'), '/telefon/ansage/emergency.wav'), 'Abspielknopf auf der Seite');
// Wartemusik: Musik von Johannes Plachetka über das Formular (echtes ffmpeg), anhören, zurück zum Klingelzeichen, löschen.
$o = aufruf($dir, '/telefon/sprachmenue?b=wartemusik', 'sprachmenue');
check(str_contains($o, 'id="wartemusik"') && str_contains($o, 'Klingelzeichen') && str_contains($o, 'id="wm-los"') && !str_contains($o, 'value="eigene"'), 'Wartemusik-Abschnitt');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'wartemusik', 'praxisherz-csrf' => $csrf, 'wahl' => 'eigene']);
check(str_contains($o, 'zuerst eine eigene Musikdatei'), 'Eigene ohne Upload');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'wartemusik', 'praxisherz-csrf' => $csrf, 'wahl' => 'plachetka']);
check(str_contains($o, 'Wartemusik eingeschaltet.') && str_contains($o, 'value="plachetka" checked') && str_contains($o, '/telefon/wartemusik.wav'), 'Plachetka eingeschaltet');
check(str_contains((string)file_get_contents("$dir/daten/kienzlefon/kienzlefon.toml"), 'modus = "musik"'), 'kienzlefon.toml: Musik');
check(str_contains((string)file_get_contents("$dir/daten/asterisk/etc/queues-kienzlefon.conf"), 'musicclass=kienzlefon-wartemusik'), 'Warteschlange mit Musik');
check(str_starts_with(aufruf($dir, '/telefon/wartemusik.wav', 'sprachmenue'), 'RIFF'), 'Wartemusik anhören');
check(str_contains(aufruf($dir, '/telefon/wartemusik.wav', 'status'), '#CODE=403'), 'Anhören nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/wartemusik', 'sprachmenue', 'benutzer', ['x' => '1']), 'Sitzung abgelaufen'), 'Upload ohne CSRF-Kopfzeile');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'wartemusik', 'praxisherz-csrf' => $csrf, 'wahl' => 'klingelzeichen']);
check(str_contains($o, 'wieder das Klingelzeichen') && str_contains((string)file_get_contents("$dir/daten/kienzlefon/kienzlefon.toml"), 'modus = "klingelzeichen"'), 'Zurück zum Klingelzeichen');
$o = aufruf($dir, '/telefon/sprachmenue', 'sprachmenue', 'benutzer', ['aktion' => 'wartemusik', 'praxisherz-csrf' => $csrf, 'wahl' => 'entfernen']);
check(str_contains($o, 'Wartemusik gelöscht') && !is_dir("$dir/daten/kienzlefon/wartemusik"), 'Wartemusik gelöscht');
// Vorgänge: eigenes Recht; Schlüsselpaar entsteht beim Anwenden mit Sprachmenü.
check(is_file("$dir/daten/vorgaenge-schluessel") && is_file("$dir/daten/kienzlefon/telepraxis-public.pem"), 'Schlüsselpaar beim Anwenden angelegt');
check(str_contains(aufruf($dir, '/telefon/vorgaenge', 'sprachmenue'), '#CODE=403'), 'Vorgänge ohne Recht');
check(str_contains(aufruf($dir, '/telefon/vorgaenge', 'vorgaenge'), 'Keine neuen Anliegen'), 'Anliegen leer');
$o = aufruf($dir, '/telefon/', 'vorgaenge');
check(str_contains($o, 'class="button primary mit-icon" href="/telefon/" aria-current="page"><svg') && str_contains($o, '</svg>Anliegen</a>') && str_contains($o, '<h1>Anliegen</h1>'), 'Knopf Anliegen, hervorgehoben');
check(str_contains($o, 'class="vg-spalte tf-spalte"') && str_contains($o, 'id="tf-leiste-stand"') && str_contains($o, 'Die Telefonanlage läuft nicht'), 'Vorgangsspalte und Live-Leiste');
check(!str_contains($o, 'href="/telefon/einstellungen"') && !str_contains($o, 'href="/telefon/anlage"'), 'Kein Knopf Einstellungen ohne Recht');
$o = aufruf($dir, '/telefon/', 'status');
check(str_contains($o, '<h1>Telefonanlage</h1>') && str_contains($o, 'href="/telefon/anlage"><svg') && str_contains($o, '</svg>Einstellungen</a>'), 'Ohne Anliegen-Recht: Zustand der Anlage, Einstellungen führt zum Zustand');
$o = aufruf($dir, '/telefon/anlage', 'status,nebenstellen');
check(str_contains($o, 'class="einst-nav"') && str_contains($o, 'href="/telefon/anlage" data-b="uebersicht" class="an" aria-current="page"') && str_contains($o, '<span>Zustand der Anlage</span>') && str_contains($o, '<i class="einst-pkt rot"') && str_contains($o, 'läuft nicht</small>')
    && str_contains($o, 'href="/telefon/einstellungen?b=telefone" data-b="telefone"') && !str_contains($o, 'data-b="leitungen"') && !str_contains($o, 'tf-unter')
    && str_contains($o, 'href="/telefon/anlage" aria-current="page"><svg'), 'Bereichsleiste der Einstellungen: ohne Admin nur Telefone und Zustand, Anlage steht rot');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin');
check(!str_contains($o, 'einst-gruppe') && substr_count($o, 'data-b="') === 8 && str_contains($o, 'tf-einst-liste') && str_contains($o, 'data-b="uebersicht" class="an"') && str_contains($o, 'href="/telefon/anlage">Ansehen</a>')
    && substr_count($o, 'class="card tf-bereich"') === 1, 'Einstellungen für Admins: alle Bereiche in der Leiste, genau ein Bereich rechts');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=aufnahme', '', 'admin'), 'Whisper einrichten') && str_contains(aufruf($dir, '/telefon/einstellungen?b=sprachmenue', '', 'admin'), 'name="tts"'), 'Bereiche Aufnahme und Sprachmenü');
$o = aufruf($dir, '/telefon/einstellungen?b=aufnahme', '', 'admin', ['aktion' => 'ohne-whisper', 'praxisherz-csrf' => $csrf, 'an' => '1']);
check(str_contains($o, 'ohne Whisper nur als Aufnahme') && is_file("$dir/daten/whisper/ohne.json") && str_contains($o, 'Ohne Whisper ausschalten'), 'Ohne Whisper einschalten');
$o = aufruf($dir, '/telefon/einstellungen?b=aufnahme', '', 'admin', ['aktion' => 'ohne-whisper', 'praxisherz-csrf' => $csrf]);
clearstatcache(); check(!is_file("$dir/daten/whisper/ohne.json") && str_contains($o, 'Ohne Whisper einschalten'), 'Ohne Whisper ausschalten');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=aufnahme', 'nebenstellen', 'benutzer', ['aktion' => 'ohne-whisper', 'praxisherz-csrf' => $csrf, 'an' => '1']), 'nur Admins'), 'Ohne Whisper nur Admin');
$o = aufruf($dir, '/telefon/einstellungen?b=sprachmenue', '', 'admin');
check(str_contains($o, 'data-stimmprobe="/telefon/stimmprobe"') && str_contains($o, '<option value="de-DE-Chirp3-HD-Enceladus" selected>') && str_contains($o, 'Kore (weiblich)'), 'Stimmenauswahl mit Hörprobe');
check(str_contains(aufruf($dir, '/telefon/stimmprobe?stimme=de-DE-Chirp3-HD-Kore', 'nebenstellen'), '#CODE=403'), 'Hörprobe nur Admin');
check(str_contains(aufruf($dir, '/telefon/stimmprobe?stimme=de-DE-Chirp3-HD-Kore', '', 'admin'), 'Google-API-Schlüssel'), 'Hörprobe ohne Schlüssel erklärt');
check(str_contains(aufruf($dir, '/telefon/anlage', 'vorgaenge'), '#CODE=403'), 'Zustand der Anlage nur mit Recht');
// Offene Gespräche beenden: nur Admins, nur auf der Seite „Telefonanlage“; läuft die Anlage nicht, kommt eine klare Meldung.
check(str_contains(aufruf($dir, '/telefon/anlage', 'status,nebenstellen', 'benutzer', ['aktion' => 'kanaele-beenden', 'praxisherz-csrf' => $csrf]), 'Das dürfen nur Admins'), 'Kanäle beenden nur für Admins');
check(str_contains(aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'kanaele-beenden', 'praxisherz-csrf' => $csrf]), 'Nur auf der Seite'), 'Kanäle beenden nur auf der Seite „Telefonanlage“');
check(str_contains(aufruf($dir, '/telefon/anlage', '', 'admin', ['aktion' => 'kanaele-beenden', 'praxisherz-csrf' => $csrf]), 'Die Telefonanlage läuft nicht.'), 'Kanäle beenden ohne laufende Anlage');
// Telefone neu einrichten: nur Admins; Knopf je Telefon und für alle; ohne laufende Anlage eine klare Meldung.
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'telefon-neu', 'praxisherz-csrf' => $csrf, 'nummer' => 'alle']), 'Das dürfen nur Admins'), 'Neu einrichten nur Admins');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'telefon-neu', 'praxisherz-csrf' => $csrf, 'nummer' => 'alle']);
check(str_contains($o, 'Die Telefonanlage läuft nicht.') && str_contains($o, 'Alle Telefone neu starten') && str_contains($o, 'Einstellungen aller Telefone neu laden') && str_contains($o, 'name="neustart" value="0"') && str_contains($o, 'value="telefon-neu"'), 'Neu einrichten ohne laufende Anlage, Knöpfe sichtbar');
check(str_contains(aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'telefon-neu', 'praxisherz-csrf' => $csrf, 'nummer' => '999']), 'Telefon unbekannt'), 'Neu einrichten: unbekanntes Telefon');
check(str_contains(aufruf($dir, '/telefon/leiste', 'vorgaenge'), 'Die Telefonanlage läuft nicht'), 'Live-Leiste einzeln');
check(str_contains(aufruf($dir, '/telefon/leiste', 'statistik'), '#CODE=403'), 'Live-Leiste nur mit Recht für Anliegen oder Anrufe');
check(str_contains(aufruf($dir, '/telefon/leiste', 'anrufe'), 'Die Telefonanlage läuft nicht'), 'Live-Leiste auch für die Seite „Anrufe“ (nur Recht anrufe)');
// Der Zustand der Anlage wird einige Sekunden gemerkt (jede frische Auskunft startet mehrere Prozesse): die Seite „Zustand der Anlage“ nur eine fast frische, und eine Änderung an der Anlage verwirft sie.
$gemerkt = json_decode((string)file_get_contents("$dir/daten/status-zwischen.json"), true);
check(($gemerkt['status'] ?? null) === ['laeuft' => false] && (fileperms("$dir/daten/status-zwischen.json") & 0777) === 0600, 'Zustand gemerkt (auch unter open_basedir)');
$merken = fn(int $alter) => file_put_contents("$dir/daten/status-zwischen.json", json_encode(['zeit' => time() - $alter, 'status' => ['laeuft' => true, 'leitungen' => [], 'telefone' => [], 'gespraeche' => 3, 'wartend' => 2]]));
// Leiste und Startseite nehmen die Live-Auskunft (nur die Zahl der Warteschlange „praxis“); sie bleibt auch ohne Recht „anrufe“ ohne Nummern.
$merkenLive = static function () use ($dir): void {
    $w = static fn(string $q): array => ['schlange' => $q, 'position' => 1, 'nummer' => '030 1234599', 'wahl' => '0301234599', 'warten' => '0:05'];
    $datei = "$dir/daten/anrufe-zwischen";
    file_put_contents($datei, (new PraxisherzModul('telefon', [], "$dir/verbindungen", "$dir/schluessel"))->verschluesseln((string)json_encode(['laeuft' => true, 'telefone' => [], 'warteschlange' => [$w('praxis'), $w('praxis'), $w('kienzlefon-sonder')]]), 'anrufe-stand'));
    touch($datei, time() + 60);      // gilt auf einem langsamen Rechner, bis der Test sie verwirft
};
$merkenLive();
$merken(4);
$o = aufruf($dir, '/telefon/leiste', 'vorgaenge');
check(str_contains($o, '2 warten') && !str_contains($o, '1234599'), 'Leiste nimmt die Live-Auskunft');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge'), '2 warten'), 'Startseite nimmt die Live-Auskunft');
check(str_contains(aufruf($dir, '/telefon/anlage', 'status,nebenstellen'), 'läuft nicht'), 'Zustand der Anlage fragt fast frisch');
$merken(4);
aufruf($dir, '/telefon/anlage', '', 'admin', ['aktion' => 'kanaele-beenden', 'praxisherz-csrf' => $csrf]);
check(str_contains(aufruf($dir, '/telefon/leiste', 'vorgaenge'), 'Die Telefonanlage läuft nicht'), 'Nach einer Änderung an der Anlage gilt die gemerkte Auskunft nicht mehr');
$py = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]); from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin")).write_payload({"typ": "termin", "id": "+4930123456", "telefon": "+4930123456",'
    . ' "vorname": "Max", "nachname": "Mustermann", "grund": "Impfung", "_kienzlefon": {"erstellt_am": "2026-11-26T09:14:00+01:00"}}, "20261126_091400_000001")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge');
check($rc === 0 && str_contains($o, '<strong>Mustermann, Max</strong>') && preg_match('/data-suche="mustermann, max max mustermann /', $o) === 1 && str_contains($o, 'Impfung') && str_contains($o, 'Neu<span class="n">1</span>') && str_contains($o, 'data-anzahl='), 'Anliegen auf der Seite');
check(str_contains($o, 'class="vg-zeile grau aktiv"') && str_contains($o, 'href="/telefon/?bereich=neu&amp;id=20261126_091400_000001"'), 'Zeile links, erstes Anliegen gewählt');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge'), 'Anliegen<span class="zaehler" title="neue Anliegen">1</span></a>'), 'Zähler am Knopf Anliegen');
check(str_contains(aufruf($dir, '/telefon/anrufe', 'anrufe'), '<span class="zaehler"') === false, 'Ohne Recht kein Zähler');
check(str_contains(aufruf($dir, '/telefon/vorgaenge', 'sprachmenue', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']), '#CODE=403'), 'Erledigen ohne Recht');
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'Erledigt: Max Mustermann, Termin') && str_contains($o, 'value="vorgang-abschluss-zurueck"') && str_contains($o, 'Neu<span class="n">0</span>'), 'Erledigt');
check(str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge'), 'Mustermann, Max'), 'Reiter Erledigt');
check(str_contains(aufruf($dir, '/telefon/sprachmenue', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']), 'fehlt das Recht'), 'Löschen nur auf der Startseite');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'In den Papierkorb gelegt') && !glob("$dir/daten/kienzlefon/vorgaenge/erledigt/*.enc"), 'In den Papierkorb');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=papierkorb', 'vorgaenge');
check(str_contains($o, 'Mustermann, Max') && str_contains($o, 'Endgültig löschen') && str_contains($o, 'Wiederherstellen'), 'Reiter Papierkorb');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=papierkorb', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'endgueltig' => '1', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'endgültig gelöscht') && !glob("$dir/daten/kienzlefon/vorgaenge/papierkorb/*"), 'Endgültig gelöscht');
// Bearbeitung: übernehmen (angemeldeter Benutzer), dringend, Kommentar (verschlüsselt), Zähler-Abfrage.
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
check(json_decode(aufruf($dir, '/telefon/vorgaenge/anzahl', 'vorgaenge') ? strstr(aufruf($dir, '/telefon/vorgaenge/anzahl', 'vorgaenge'), "\n#CODE", true) : '', true)['neu'] === 1, 'Zähler-Abfrage');
check(str_contains(aufruf($dir, '/telefon/vorgaenge/anzahl', 'sprachmenue'), '#CODE=403'), 'Zähler nur mit Recht');
// Hinweise für Seitenleiste und Startseite der Basis: nur die Zahl, kein Inhalt des Anliegens.
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'vorgaenge'), "\n#CODE", true), true);
check(($hin['hinweise'][0] ?? []) === ['titel' => '1 neues Anliegen', 'text' => 'Vom Anrufbeantworter oder von der Homepage', 'marke' => 'neu', 'stufe' => 'warn', 'zahl' => 1, 'ton' => true, 'link' => '/telefon/'] && !str_contains(json_encode($hin), 'Mustermann'), 'Hinweis „neues Anliegen“: ' . json_encode($hin));
check(json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'sprachmenue'), "\n#CODE", true), true) === ['hinweise' => []], 'ohne das Recht „vorgaenge“ keine Hinweise');
check(!str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge'), '"laeuft"'), 'Zustand der Anlage nur für die Startseite (?team=1)');
check(str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', ['x' => '1']), '#CODE=405'), 'Hinweise nur lesend');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=neu', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-uebernehmen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'Übernommen') && str_contains($o, 'In Arbeit<span class="n">1</span>'), 'Übernommen');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge');
check(str_contains($o, 'in Arbeit bei <strong>Ihnen</strong>') && !str_contains($o, 'value="vorgang-uebernehmen"') && str_contains($o, '>ich</span>'), 'Bearbeiter sichtbar, eigenes Anliegen ohne Übernehmen');
aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-dringend', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '1']);
check(str_contains(aufruf($dir, '/telefon/vorgaenge', 'sprachmenue', 'benutzer', ['aktion' => 'vorgang-angaben', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'art' => 'termin']), '#CODE=403'), 'Name und Art ohne Recht');
aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-angaben', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'art' => 'termin', 'name' => 'Lena <b>Muster']);
$o = aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge');
check(str_contains($o, 'Lena &lt;b&gt;Muster') && str_contains($o, '<option value="termin" selected>') && !str_contains($o, 'Lena <b>'), 'Name und Art von Hand');
aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-angaben', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'art' => '', 'name' => '']);
$o = aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-kommentar', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'text' => 'Rezept liegt am Empfang']);
check(preg_match('#<section class="tf-bearbeitung".*?</section>#s', $o, $bearb) && preg_match('#Rezept liegt am Empfang.*als dringend markiert.*hat übernommen#s', $bearb[0]) && !str_contains($bearb[0], 'ingegangen'), 'Bearbeitung offen, neueste zuerst, nur Handlungen von Menschen: ' . ($bearb[0] ?? ''));
check(str_contains($o, 'Kommentar gespeichert') && str_contains($o, 'Rezept liegt am Empfang') && str_contains($o, 'tf-dringend'), 'Kommentar und dringend');
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/20261126_091400_000001.kommentare"), 'Empfang'), 'Kommentar verschlüsselt');
// Wiedervorlage (Entwurf B): Knopf mit Auswahl, danach unter „Später“ mit Hinweis
check(str_contains($o, 'class="secondary mit-icon tf-wv-haupt"') && str_contains($o, 'Wieder vorlegen <small>') && str_contains($o, 'name="wann"') && str_contains($o, 'value="vorgang-wv"')
    && !str_contains($o, 'Später<span'), 'Knopf „Wieder vorlegen“ mit Auswahl; Reiter „Später“ ohne Zahl');
$wvTag = date('Y-m-d', strtotime('+3 days'));
$o = aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-wv', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'wann' => 'datum', 'datum' => $wvTag, 'notiz' => 'Mo nicht erreicht']);
check(str_contains($o, 'Wiedervorlage ') && str_contains($o, 'unter „Später“') && str_contains($o, 'Später<span class="n">1</span>'), 'Wiedervorlage gesetzt');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=spaeter&id=20261126_091400_000001', 'vorgaenge');
check(str_contains($o, 'class="tf-wv-hinweis"') && str_contains($o, 'für alle') && str_contains($o, 'value="vorgang-wv-weg"') && str_contains($o, 'Mo nicht erreicht'), 'Hinweis oben im Anliegen');
check(str_contains(aufruf($dir, '/telefon/?id=20261126_091400_000001', 'vorgaenge'), 'value="vorgang-wv-weg"'), 'Verweis ohne Reiter findet das Anliegen unter „Später“');
aufruf($dir, '/telefon/vorgaenge?bereich=spaeter', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-wv-weg', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(!str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge'), 'Später<span'), 'aufgehoben');
// Liste „Für den nächsten Kontakt“ der Basis: Stand aus dem Ordner der Verbindung „arbeitsplatz“, hier unter open_basedir wie im Betrieb
$klVorher = @file_get_contents("$dir/verbindungen/telefon.json");
if (!is_dir("$dir/verbindungen")) mkdir("$dir/verbindungen", 0700);
mkdir("$dir/arbeitsplatz", 0700);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/arbeitsplatz"]] + (array)json_decode((string)$klVorher, true)));
$klDatei = static fn(array $v): int|false => file_put_contents("$dir/arbeitsplatz/kontaktliste.json", json_encode(['format' => 1, 'vorgaenge' => (object)$v]));
$kl = '20261126_091400_000001';
$klDatei([$kl => ['stand' => 'offen', 'marke' => '1.1', 'zeit' => time(), 'wer' => '']]);
$zahlen = json_decode((string)strtok(aufruf($dir, '/telefon/vorgaenge/live?bereich=bearbeitung', 'vorgaenge'), "\n"), true)['zahlen'];
check($zahlen['spaeter'] === 1 && $zahlen['bearbeitung'] === 0, 'Live-Abfrage übernimmt den Stand der Liste: ' . json_encode($zahlen));
$o = aufruf($dir, "/telefon/?id=$kl", 'vorgaenge');
check(str_contains($o, '<span class="tag opt">Auf der Liste</span>') && str_contains($o, '<div class="tf-wv-hinweis" data-tf-liste="offen">') && str_contains($o, 'value="vorgang-liste-zurueck"') && !str_contains($o, 'data-tf-liste-vorn'), 'unter „Später“ mit Marke und „Zurückholen“');
$o = aufruf($dir, "/telefon/?bereich=spaeter&id=$kl", 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-liste-zurueck', 'praxisherz-csrf' => $csrf, 'id' => $kl]);
check(str_contains($o, 'Zurückgeholt. Der Punkt steht noch auf der Liste') && str_contains($o, 'data-tf-liste-vorn') && str_contains($o, 'data-tf-liste="offen" hidden') && preg_match('#bereich=bearbeitung"[^>]* aria-current="page"#', $o) === 1, 'ohne Patientenkarte zurückgeholt');
$o = aufruf($dir, "/telefon/?bereich=bearbeitung&id=$kl", 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-liste-bleibt', 'praxisherz-csrf' => $csrf, 'id' => $kl]);
check(str_contains($o, 'Dafür fehlt das Recht'), 'nur mit dem Recht „Anliegen“');
$o = aufruf($dir, "/telefon/?bereich=bearbeitung&id=$kl", 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-liste-bleibt', 'praxisherz-csrf' => $csrf, 'id' => $kl]);
check(str_contains($o, 'wartet unter „Später“') && str_contains($o, 'Später<span class="n">1</span>'), 'wieder zurückgelegt');
$klDatei([]);
check(!str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge'), 'Später<span'), 'von der Liste genommen: wieder in „In Arbeit“');
if ($klVorher === false) unlink("$dir/verbindungen/telefon.json"); else file_put_contents("$dir/verbindungen/telefon.json", $klVorher);
aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(is_file("$dir/daten/kienzlefon/vorgaenge/erledigt/20261126_091400_000001.kommentare") && is_file("$dir/daten/kienzlefon/vorgaenge/erledigt/20261126_091400_000001.stand.json"), 'Stand und Kommentare wandern mit');
check(str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge'), 'Rezept liegt am Empfang'), 'Kommentar im Reiter Erledigt');
// Whisper einrichten (nur Admin): Wahl merken, Auftrag ablegen.
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'whisper-einrichten', 'praxisherz-csrf' => $csrf]), 'nur Admins'), 'Whisper nur Admin');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'whisper-einrichten', 'praxisherz-csrf' => $csrf, 'genau' => '1']);
check(str_contains($o, 'Whisper wird geladen (etwa 5 GB') && json_decode((string)file_get_contents("$dir/daten/kienzlefon/auftrag.json"), true)['aktion'] === 'whisper-einrichten', 'Whisper-Auftrag');
check(str_contains((string)file_get_contents("$dir/daten/kienzlefon/kienzlefon.toml"), 'modell_namen = "large-v3"'), 'Genaueres Modell für Namen');
unlink("$dir/daten/kienzlefon/auftrag.json");
// SMS an Anrufer über den Nachrichten-Ausgang (nachgestellt).
@mkdir("$dir/verbindungen", 0700);
@mkdir("$dir/nachrichten", 0770);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => true]]));
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge');
check(!str_contains($o, 'SMS an den Patienten') && !str_contains($o, 'vorgang-sms'), 'Festnetznummer: keine SMS angeboten');
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-sms', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '0170 1234567', 'text' => 'Bitte rufen Sie uns zurück.', 'erledigt' => '1']);
check(str_contains($o, 'nicht hinterlegt') && !glob("$dir/nachrichten/*.json"), 'Nummer nicht beim Patienten: ohne die Rückfrage im Formular geht nichts hinaus');
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-sms', 'ungeprueft' => '1', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '0170 1234567', 'text' => 'Bitte rufen Sie uns zurück.', 'erledigt' => '1']);
check(str_contains($o, 'SMS wird gleich verschickt.') && str_contains($o, 'als erledigt markiert') && count(glob("$dir/nachrichten/*.json") ?: []) === 1, 'SMS beauftragt und erledigt');
// „Rückgängig“ oben auf der nächsten Seite; danach ist das Anliegen wieder offen, der Text steht im Feld, nichts geht hinaus
$rk = static function (string $o): array { preg_match('/<form [^>]*data-rueck="(?:9|10)">(.*?)<\/form>/s', $o, $f); preg_match_all('/name="([a-z_-]+)" value="([^"]*)"/', $f[1] ?? '', $x); return array_map('html_entity_decode', array_combine($x[1], $x[2])); };
$felder = $rk($o);
check(($felder['aktion'] ?? '') === 'vorgang-senden-zurueck' && $felder['id'] === '20261126_091400_000001' && $felder['text'] === 'Bitte rufen Sie uns zurück.' && substr_count($o, 'als erledigt markiert') === 1, 'Knopf Rückgängig: ' . json_encode($felder));
check(!str_contains(aufruf($dir, '/telefon/vorgaenge', 'vorgaenge'), 'data-rueck'), 'nur gleich nach dem Senden');
check(str_contains(aufruf($dir, '/telefon/?id=' . $felder['id'], 'ruecksprache', 'benutzer', $felder), 'fehlt das Recht') && str_contains(aufruf($dir, '/telefon/?id=' . $felder['id'], 'vorgaenge', 'benutzer', ['kennung' => '20260101-000000-abcdef123456'] + $felder), 'Zu spät')
    && str_contains(aufruf($dir, '/telefon/?id=' . $felder['id'], 'vorgaenge', 'benutzer', $felder, 0, ['PRAXISHERZ_BENUTZER' => 'andere']), 'Zu spät') && count(glob("$dir/nachrichten/*.json") ?: []) === 1, 'ohne Recht, fremde Kennung, andere Person');
$o = aufruf($dir, '/telefon/?id=' . $felder['id'], 'vorgaenge', 'benutzer', $felder);
check(str_contains($o, 'Die SMS wurde nicht verschickt. Das Anliegen ist wieder offen.') && !glob("$dir/nachrichten/*.json") && is_file("$dir/daten/kienzlefon/vorgaenge/20261126_091400_000001.json.enc") && !str_contains($o, 'SMS wird verschickt …'), 'zurückgenommen');
$o = aufruf($dir, '/telefon/?id=' . $felder['id'], 'vorgaenge', 'benutzer', $felder);
check(str_contains($o, 'Schon zurückgenommen: Diese SMS wurde nicht verschickt.') && !str_contains($o, 'Zu spät') && is_file("$dir/daten/kienzlefon/vorgaenge/20261126_091400_000001.json.enc"), 'Seite neu geladen: schon zurückgenommen');
// ausgeschaltet (0 Sekunden): wie früher, ohne Knopf
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['texte' => ['rueck' => 0], 'nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => true]]));
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-sms', 'ungeprueft' => '1', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '0170 1234567', 'text' => 'Bitte rufen Sie uns zurück.', 'erledigt' => '1']);
check(str_contains($o, 'SMS wird verschickt (innerhalb') && !str_contains($o, 'data-rueck') && !str_contains((string)file_get_contents(glob("$dir/nachrichten/*.json")[0]), '"ab"')
    && json_decode((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/erledigt/20261126_091400_000001.stand.json"), true)['rueck'] === null, 'ohne Wartezeit');
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => true]]));
// Seite „SMS“
$o = aufruf($dir, '/telefon/sms', 'vorgaenge', 'benutzer', ['aktion' => 'sms-senden', 'ungeprueft' => '1', 'praxisherz-csrf' => $csrf, 'an_frei' => '0171 7654321', 'text' => 'Probe der Seite']);
$felder = $rk($o);
check(($felder['aktion'] ?? '') === 'sms-zurueck' && str_contains($o, 'Zuletzt gesendet') && count(glob("$dir/nachrichten/*.json") ?: []) === 2, 'Rückgängig auf der Seite SMS');
$o = aufruf($dir, '/telefon/sms', 'vorgaenge', 'benutzer', $felder);
check(str_contains($o, 'Die SMS wurde nicht verschickt.') && !str_contains($o, 'Zuletzt gesendet') && str_contains($o, '>Probe der Seite</textarea>') && str_contains($o, 'value="0171 7654321"') && count(glob("$dir/nachrichten/*.json") ?: []) === 1, 'Seite SMS: zurückgenommen, Text wieder da');
$o = aufruf($dir, '/telefon/sms', 'vorgaenge', 'benutzer', $felder);
check(str_contains($o, 'Schon zurückgenommen: Diese SMS wurde nicht verschickt.') && !str_contains($o, 'Zu spät'), 'Seite SMS: neu geladen');
// mit Akteneintrag bleibt die SMS länger liegen (T2med darf bis zu 30 Sekunden brauchen), der Knopf zeigt trotzdem die eingestellte Zeit
$vorher = glob("$dir/nachrichten/*.json");
$felder = $rk(aufruf($dir, '/telefon/sms', 'vorgaenge', 'benutzer', ['aktion' => 'sms-senden', 'ungeprueft' => '1', 'praxisherz-csrf' => $csrf, 'an_frei' => '0171 7654321', 'text' => 'Mit Akte', 'akte' => '1']));
$neuJob = array_values(array_diff(glob("$dir/nachrichten/*.json"), $vorher));
check(count($neuJob) === 1 && json_decode((string)file_get_contents($neuJob[0]), true)['ab'] > time() + 35 && ($felder['aktion'] ?? '') === 'sms-zurueck', 'mit Akteneintrag länger zurücknehmbar');
aufruf($dir, '/telefon/sms', 'vorgaenge', 'benutzer', $felder);
check(!is_file($neuJob[0]), 'mit Akteneintrag: zurückgenommen');
check(str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge'), 'SMS wird verschickt …'), 'Stand an der Karte');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-sms', 'ungeprueft' => '1', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '12345', 'text' => 'x']);
check(str_contains($o, 'Bitte eine gültige Handynummer'), 'Ungültige Nummer');
// Rufgruppen: eigenes Recht, Schalter in den Einstellungen; ohne laufendes Asterisk meldet die Seite „Steuerung startet“.
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'vorgaenge'), '#CODE=403'), 'Rufgruppen ohne Recht');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen'), 'noch nicht eingeschaltet'), 'Rufgruppen aus');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'sprachmenue-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1', 'tts' => 'piper', 'rufgruppen' => '1']);
check(str_contains($o, 'Gespeichert.') && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/manager_kienzlefon_control.conf"), '[kienzlefon-control]'), 'Rufgruppen eingeschaltet');
$o = aufruf($dir, '/telefon/rufgruppen', 'rufgruppen');
check(str_contains($o, 'Steuerung startet') && str_contains($o, 'name="aktion" value="rufgruppe-schalten"') && str_contains($o, 'ROT') && !str_contains($o, 'Standards speichern'), 'Rufgruppen-Seite für MFA');
check(str_contains(aufruf($dir, '/telefon/rufgruppen?b=reihenfolge', '', 'admin'), 'Standards speichern'), 'Standards für Admins');
check(str_contains(aufruf($dir, '/telefon/', 'rufgruppen'), '/telefon/rufgruppen"><svg'), 'Knopf Rufgruppen');
$o = aufruf($dir, '/telefon/rufgruppen', 'rufgruppen', 'benutzer', ['aktion' => 'rufgruppe-schalten', 'praxisherz-csrf' => $csrf, 'gruppe' => 'normal', 'nummer' => '202', 'an' => '0', 'revision' => 'r1:x:1']);
check(str_contains($o, 'class="error"'), 'Schalten ohne Anlage meldet Fehler');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen', 'benutzer', ['aktion' => 'rufgruppen-speichern', 'praxisherz-csrf' => $csrf]), 'nur Admins'), 'Standards nur Admin');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen', 'benutzer', ['aktion' => 'rufgruppe-zulassen', 'praxisherz-csrf' => $csrf, 'gruppe' => 'specialist', 'nummer' => '202']), 'nur Admins'), 'Zulassen nur Admin');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', '', 'admin', ['aktion' => 'rufgruppe-zulassen', 'praxisherz-csrf' => $csrf, 'gruppe' => 'quatsch', 'nummer' => '202']), 'Ungültige Angaben'), 'Zulassen prüft die Gruppe');
// Klingeln gleichzeitig oder nacheinander (Wunsch des Nutzers 14.12.2026): nur Admin, Reihenfolge und Sekunden aus der Liste.
$o = aufruf($dir, '/telefon/rufgruppen?b=reihenfolge', '', 'admin');
check(str_contains($o, 'Klingeln in „Normal“') && str_contains($o, 'noch Rufstufen') && str_contains($o, 'name="sekunden[]"') && str_contains($o, 'data-tf-reihe-hoch'), 'Karte Klingeln für Admins');
check(!str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen'), 'klingeln-speichern'), 'Karte Klingeln nicht für MFA');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen', 'benutzer', ['aktion' => 'klingeln-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'gleichzeitig']), 'nur Admins'), 'Klingeln nur Admin');
$reihe = array_reverse(array_map('strval', array_column(array_filter(json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['nebenstellen'], fn($n) => !empty($n['warteschlange'])), 'nummer')));
check(count($reihe) >= 2, 'Telefone für die Reihe');
$o = aufruf($dir, '/telefon/rufgruppen', '', 'admin', ['aktion' => 'klingeln-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'nacheinander', 'nummer' => $reihe, 'sekunden' => array_fill(0, count($reihe), '12')]);
$kl = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['kienzlefon']['klingeln'] ?? [];
check(str_contains($o, 'klingeln jetzt nacheinander') && ($kl['art'] ?? '') === 'nacheinander' && array_column($kl['reihe'], 'nummer') === $reihe
    && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/queues-kfx.conf"), 'timeout=' . (12 * count($reihe)) . "\n")
    && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/extensions-kienzlefon.conf"), 'Gosub(ph-klingeln,${EXTEN},1)'), 'Klingeln nacheinander gespeichert');
$o = aufruf($dir, '/telefon/rufgruppen?b=reihenfolge', '', 'admin');
check(str_contains($o, '>nacheinander</span>') && !str_contains($o, 'Rufstufe') && strpos($o, 'name="nummer[]" value="' . $reihe[0] . '"') < strpos($o, 'name="nummer[]" value="' . $reihe[1] . '"'), 'Reihe in gespeicherter Reihenfolge, ohne Rufstufen');
$o = aufruf($dir, '/telefon/rufgruppen', '', 'admin', ['aktion' => 'klingeln-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'nacheinander', 'nummer' => $reihe, 'sekunden' => array_fill(0, count($reihe), '2')]);
check(str_contains($o, 'class="error"') && str_contains($o, '5 bis 120 Sekunden'), 'Zu kurze Zeit abgelehnt');
$o = aufruf($dir, '/telefon/rufgruppen', '', 'admin', ['aktion' => 'klingeln-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'gleichzeitig', 'nummer' => $reihe, 'sekunden' => array_fill(0, count($reihe), '12')]);
check(str_contains($o, 'gleichzeitig') && !str_contains((string)file_get_contents("$dir/daten/asterisk/etc/extensions-kienzlefon.conf"), 'ph-klingeln'), 'Klingeln gleichzeitig');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'sprachmenue-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1', 'tts' => 'piper']);
check(str_contains((string)file_get_contents("$dir/daten/asterisk/etc/manager_kienzlefon_control.conf"), 'ausgeschaltet') && !is_file("$dir/daten/kienzlefon/control-ami.json"), 'Rufgruppen wieder aus');
// Tonaufnahmen anhören (Spool von Kienzlefon nachgestellt), endgültiges Löschen entfernt sie.
$pyTon = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]); from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin")).write_payload({"typ": "rezeptbestellung", "id": "+491701234567", "telefon": "+491701234567",'
    . ' "vorname": "Max", "medikamente": "Ibuprofen 400", "_kienzlefon": {"erstellt_am": "2026-11-26T11:15:00+01:00", "audio": [{"feld": "vorname", "datei": "audio/vorname.wav"},'
    . ' {"feld": "medikamente", "index": 1, "datei": "audio/medikament-01.wav"}, {"feld": "nachname", "datei": "audio/fehlt.wav"}]}}, "20261126_111500_000004")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $pyTon, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
mkdir("$dir/daten/kienzlefon/spool/ready/20261126_111500_000004/audio", 0750, true);
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261126_111500_000004/audio/vorname.wav", 'RIFF0000WAVEvorname');
file_put_contents("$dir/daten/kienzlefon/spool/ready/20261126_111500_000004/audio/medikament-01.wav", 'RIFF0000WAVEmedikament');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=neu', 'vorgaenge');
check($rc === 0 && substr_count($o, 'data-ton-knopf') === 2 && str_contains($o, 'data-ton-welle') && str_contains($o, '/telefon/vorgaenge/ton/20261126_111500_000004/medikament-01.wav') && str_contains($o, 'Medikament 1'), 'Aufnahmen auf der Karte');
check(str_starts_with(aufruf($dir, '/telefon/vorgaenge/ton/20261126_111500_000004/vorname.wav', 'vorgaenge'), 'RIFF0000WAVEvorname'), 'Aufnahme abspielen');
check(str_contains(aufruf($dir, '/telefon/vorgaenge/ton/20261126_111500_000004/vorname.wav', 'rufgruppen'), '#CODE=403'), 'Abspielen nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/vorgaenge/ton/20261126_111500_000004/fehlt.wav', 'vorgaenge'), '#CODE=404'), 'Fehlende Aufnahme');
check(str_contains(aufruf($dir, '/telefon/vorgaenge/ton/..%2F..%2Fanlage/x.wav', 'vorgaenge'), '#CODE=404'), 'Kein Pfad nach außen');
aufruf($dir, '/telefon/vorgaenge?bereich=neu', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_111500_000004']);
check(is_dir("$dir/daten/kienzlefon/spool/ready/20261126_111500_000004"), 'Papierkorb behält die Aufnahmen');
aufruf($dir, '/telefon/vorgaenge?bereich=papierkorb', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'endgueltig' => '1', 'praxisherz-csrf' => $csrf, 'id' => '20261126_111500_000004']);
clearstatcache();
check(!is_dir("$dir/daten/kienzlefon/spool/ready/20261126_111500_000004"), 'Endgültig gelöscht samt Aufnahmen');
// Startseite seit 19.12.2026: Anliegen breit, darüber die schmale Live-Leiste; Warteschlange und Telefone stehen auf der Seite „Anrufe“ (Knopf im Kopf)
$o = aufruf($dir, '/telefon/', 'vorgaenge,anrufe,waehlen,statistik');
check(str_contains($o, 'class="tf-arbeit tf-zwei"') && str_contains($o, 'class="tf-leiste-live"') && !str_contains($o, '<aside class="tf-seite"') && !str_contains($o, 'id="tf-anrufe-live"') && str_contains($o, 'Telefon auswählen, um anzurufen')
    && str_contains($o, 'id="tf-leiste-stand"') && !str_contains($o, 'data-tf-tabs') && str_contains(aufruf($dir, '/telefon/', 'vorgaenge,anrufe,patienten'), 'id="tf-suche"'), 'Startseite mit Live-Leiste und einem Feld zum Suchen und Wählen');
check(str_contains($o, '/telefon/anrufe"><svg') && !str_contains($o, '/telefon/statistik"><svg'), 'Kopf: Anrufe statt Statistik (höchstens fünf Knöpfe)');
check(str_contains(aufruf($dir, '/telefon/statistik', 'vorgaenge,anrufe,statistik'), '/telefon/statistik"') && str_contains(aufruf($dir, '/telefon/anrufe', 'vorgaenge,anrufe,statistik'), '/telefon/statistik"'), 'Statistik bleibt über „Anrufe“ erreichbar');
check(str_contains(aufruf($dir, '/telefon/anrufe', 'vorgaenge,anrufe'), 'id="tf-anrufe-live"'), 'Live-Teil auf der Seite „Anrufe“');
check(str_contains(aufruf($dir, '/telefon/anrufe/stand?ziel=start', 'anrufe'), 'keine Verbindung'), 'Live-Teil für die Startseite');
// Warteschlange an/ab im Browser: nur mit eigenem Recht, nur mit eigenem Telefon
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge,anrufe', 'benutzer', ['aktion' => 'warteschlange', 'praxisherz-csrf' => $csrf, 'an' => '0']), 'Dafür fehlt das Recht'), 'Warteschlange an/ab nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge,warteschlange', 'benutzer', ['aktion' => 'warteschlange', 'praxisherz-csrf' => $csrf, 'an' => '0']), 'Mein Telefon'), 'Warteschlange an/ab braucht das eigene Telefon');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge,warteschlange'), 'Mein Telefon auswählen'), 'Mit Recht „warteschlange“ lässt sich das Telefon wählen');
// Beim Abmelden am PC: Einstellung nur Admin; die Hinweise nennen der Basis das Ziel nur mit Recht, Einstellung und eigenem Telefon
check(!str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge,warteschlange'), '"abmelden"'), 'Ohne Einstellung kein Ziel fürs Abmelden');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=kanaele', 'nebenstellen', 'benutzer', ['aktion' => 'ws-abmelden', 'praxisherz-csrf' => $csrf, 'abmelden' => '1']), 'nur Admins'), 'Abmelden am PC einstellen nur Admin');
$o = aufruf($dir, '/telefon/einstellungen?b=kanaele', '', 'admin', ['aktion' => 'ws-abmelden', 'praxisherz-csrf' => $csrf, 'abmelden' => '1']);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'name="abmelden" value="1" checked'), 'Abmelden am PC eingeschaltet');
check(str_contains($o, 'name="rufversuch"') && str_contains($o, 'value="120"'), 'Rufversuch mit Vorgabe 120 Sekunden einstellbar');
check(!str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge,warteschlange'), '"abmelden"'), 'Ohne eigenes Telefon kein Ziel fürs Abmelden');
aufruf($dir, '/telefon/', 'vorgaenge,warteschlange', 'benutzer', ['aktion' => 'mein-telefon', 'praxisherz-csrf' => $csrf, 'nummer' => '201']);
$o = aufruf($dir, '/telefon/hinweise', 'vorgaenge,warteschlange');
check(str_contains($o, '"abmelden":{"ziel":"/telefon/warteschlange-ab","marke":"' . hash_hmac('sha256', 'praxisherz-telefon-abmelden', $csrf) . '"}'), 'Hinweise nennen das Ziel fürs Abmelden');
check(!str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge'), '"abmelden"'), 'Ohne Recht kein Ziel fürs Abmelden');
check(str_contains(aufruf($dir, '/telefon/warteschlange-ab', 'vorgaenge,warteschlange'), '#CODE=405'), 'Abmelden-Aufruf nur POST');
check(str_contains(aufruf($dir, '/telefon/warteschlange-ab', 'vorgaenge,warteschlange', 'benutzer', ['x' => '1']), '#CODE=403'), 'Abmelden-Aufruf nur mit Marke');
check(str_contains(aufruf($dir, '/telefon/warteschlange-ab', 'vorgaenge', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_ABMELDEN' => hash_hmac('sha256', 'praxisherz-telefon-abmelden', $csrf)]), '#CODE=403'), 'Abmelden-Aufruf nur mit Recht');
$o = aufruf($dir, '/telefon/warteschlange-ab', 'vorgaenge,warteschlange', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_ABMELDEN' => hash_hmac('sha256', 'praxisherz-telefon-abmelden', $csrf)]);
check(str_contains($o, '{"ok":true,"telefon":"","rufgruppen":""}'), 'Abmelden-Aufruf ohne erreichbare Anlage scheitert still');
aufruf($dir, '/telefon/', 'vorgaenge,warteschlange', 'benutzer', ['aktion' => 'mein-telefon', 'praxisherz-csrf' => $csrf, 'nummer' => '']);
aufruf($dir, '/telefon/einstellungen?b=kanaele', '', 'admin', ['aktion' => 'ws-abmelden', 'praxisherz-csrf' => $csrf]);
// Anrufe: Live-Übersicht und Wählen (ohne laufende Anlage).
// Vorbelegung des Wählfelds aus einem anderen Modul: nur eine Nummer, nie anderer Text.
$o = aufruf($dir, '/telefon/?waehlen=%2B4930123456', 'vorgaenge,anrufe,waehlen');
check(str_contains($o, 'Nummer: +4930123456') && str_contains($o, 'Telefon auswählen, um anzurufen'), 'ohne eigenes Telefon: Nummer steht da, zuerst ein Telefon wählen');
check(str_contains($o, 'action="/telefon/?bereich=neu&amp;waehlen=%2B4930123456"'), 'Telefon wählen behält Reiter und Nummer');
$o = aufruf($dir, '/telefon/?waehlen=%2B4930123456', 'vorgaenge,anrufe,waehlen', 'benutzer', ['aktion' => 'mein-telefon', 'praxisherz-csrf' => $csrf, 'nummer' => '201']);
check(str_contains($o, 'aria-label="Nummer" value="+4930123456"'), 'nach der Wahl des Telefons steht die Nummer im Wählfeld');
$o = aufruf($dir, '/telefon/?waehlen=%2B4930123456', 'vorgaenge,anrufe,waehlen');
check(str_contains($o, 'aria-label="Nummer" value="+4930123456"') && str_contains(aufruf($dir, '/telefon/?waehlen=%22%3E%3Cb%3E', 'vorgaenge,anrufe,waehlen'), 'aria-label="Nummer" value=""'), 'Wählfeld vorbelegt');
check(str_contains(aufruf($dir, '/telefon/?waehlen=%2B4930123456', 'vorgaenge,anrufe,waehlen,patienten'), 'aria-label="Patient suchen oder Nummer anrufen" value="+4930123456"'), 'ein Feld zum Suchen und Wählen, vorbelegt');
aufruf($dir, '/telefon/', 'vorgaenge,anrufe,waehlen', 'benutzer', ['aktion' => 'mein-telefon', 'praxisherz-csrf' => $csrf, 'nummer' => '']);
check(str_contains(aufruf($dir, '/telefon/anrufe', 'vorgaenge'), '#CODE=403'), 'Anrufe ohne Recht');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen');
check(str_contains($o, 'Mein Telefon') && str_contains($o, 'keine Verbindung') && str_contains($o, 'data-quelle="/telefon/anrufe/stand"') && str_contains($o, 'Telefon auswählen, um anzurufen') && str_contains($o, 'data-tf-sofort'), 'Anrufe-Seite');
check(str_contains(aufruf($dir, '/telefon/anrufe/stand', 'anrufe'), 'keine Verbindung') && str_contains(aufruf($dir, '/telefon/anrufe/stand', 'waehlen'), '#CODE=403'), 'Live-Teil nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/', 'anrufe'), '/telefon/anrufe"><svg'), 'Knopf Anrufe');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen', 'benutzer', ['aktion' => 'anrufen', 'praxisherz-csrf' => $csrf, 'nummer' => '0301234567']);
check(str_contains($o, 'zuerst Ihr Telefon auswählen'), 'Wählen ohne eigenes Telefon');
$tel = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['nebenstellen'][0]['nummer'];
check(str_contains(aufruf($dir, '/telefon/anrufe/marke', 'anrufe,waehlen'), '"telefon":false') && str_contains(aufruf($dir, '/telefon/anrufe/marke', 'anrufe'), '#CODE=403'), 'Marke zum Wählen aus anderen Modulen nur mit Recht');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen', 'benutzer', ['aktion' => 'mein-telefon', 'praxisherz-csrf' => $csrf, 'nummer' => $tel]);
check(str_contains($o, 'Beim Wählen klingelt zuerst dieses Telefon') && str_contains($o, 'value="' . $tel . '" selected'), 'Mein Telefon gespeichert');
check(preg_match('/"csrf":"[^"]+","telefon":true/', aufruf($dir, '/telefon/anrufe/marke', 'anrufe,waehlen')) === 1, 'Marke mit eigenem Telefon');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen', 'benutzer', ['aktion' => 'anrufen', 'praxisherz-csrf' => $csrf, 'nummer' => '0301234567']);
check(str_contains($o, 'class="error"'), 'Wählen ohne Anlage meldet Fehler');
check(str_contains(aufruf($dir, '/telefon/anrufe', 'anrufe', 'benutzer', ['aktion' => 'anrufen', 'praxisherz-csrf' => $csrf, 'nummer' => '0301234567']), 'fehlt das Recht'), 'Wählen nur mit Recht');
// T2med-Telefonverzeichnis, Statistik
$o = aufruf($dir, '/telefon/patienten/suche?q=muster', 'patienten');
check(str_contains($o, '"verzeichnis":false') && str_contains($o, '"treffer":[]'), 'Suche ohne Verzeichnis');
check(str_contains(aufruf($dir, '/telefon/patienten/suche?q=muster', 'anrufe'), '#CODE=403'), 'Suche braucht Recht patienten');
check(str_contains(aufruf($dir, '/telefon/patienten/wahl?q=muster', 'patienten'), '#CODE=404'), 'Patientenwahl der Module steht in der Basis (/patienten/wahl)');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,patienten,statistik');
check(str_contains($o, 'id="tf-suche"') && str_contains($o, '/telefon/statistik') && str_contains($o, 'tf-leiste'), 'Feld in der Leiste, Reiter Statistik, Zahlen');
check(!str_contains(aufruf($dir, '/telefon/anrufe', 'anrufe'), 'id="tf-suche"'), 'kein Suchfeld ohne Recht');
check(str_contains(aufruf($dir, '/telefon/statistik', 'statistik'), 'Noch keine Anrufe') && str_contains(aufruf($dir, '/telefon/statistik', 'anrufe'), '#CODE=403'), 'Statistik-Seite und Recht');
// Antworttexte und Signatur stehen in der Basis (Praxis → Texte und Signatur); alte Adressen leiten um, Rückfragen und Akteneintrag bleiben hier
foreach (['' => '/verwaltung/texte', '?t=m0000001' => '/verwaltung/texte', '?t=signatur' => '/verwaltung/texte', '?t=rueckfragen' => '/telefon/rueckfragen', '?t=akte' => '/telefon/rueckfragen?b=akte'] as $q => $z) {
    $o = aufruf($dir, '/telefon/antworttexte' . $q, 'vorgaenge');
    check(str_contains($o, '#CODE=303') && !str_contains($o, '<textarea'), "alte Adresse antworttexte$q → $z");
}
$o = aufruf($dir, '/telefon/rueckfragen', 'vorgaenge');
check(str_contains($o, 'name="kurz"') && str_contains($o, 'href="/verwaltung/texte?weg=sms"') === false && str_contains($o, '#CODE=200') && str_contains(aufruf($dir, '/telefon/rueckfragen', 'statistik'), '#CODE=403'), 'Seite Rückfragen und Recht');
$o = aufruf($dir, '/telefon/sms', 'vorgaenge');
check(str_contains($o, 'SMS an Patienten') && str_contains($o, '#CODE=200') && str_contains(aufruf($dir, '/telefon/sms', 'statistik'), '#CODE=403'), 'Seite SMS und Recht: ' . substr($o, -300));
check(!str_contains($o, 'id="tf-sms-wahl"') && str_contains(aufruf($dir, '/telefon/sms', 'vorgaenge,patienten'), 'id="tf-sms-wahl" class="pk-platz pk-gleich tf-sms-wahl" data-nr=""'), 'SMS: Patientenwahl nur mit Recht patienten');
check(str_contains(aufruf($dir, '/telefon/sms?nr=4711', 'vorgaenge,patienten'), 'data-nr="4711"'), 'SMS: gewählte Patientennummer bleibt (Verzeichnis leer ⇒ keine Nummern)');
$o = aufruf($dir, '/telefon/rueckfragen?b=akte', 'vorgaenge', 'benutzer', ['aktion' => 'akte-einst', 'praxisherz-csrf' => $csrf, 'kuerzel' => 'WEB']);
check(str_contains($o, 'Gespeichert.') && json_decode((string)file_get_contents("$dir/daten/antworttexte.json"), true) === ['kuerzel' => 'WEB'], 'Kürzel speichern: ' . substr($o, -300));
$o = aufruf($dir, '/telefon/einstellungen?b=verzeichnis', '', 'admin');
check(str_contains($o, 'id="verzeichnis"') && str_contains($o, 'href="/verwaltung/patienten"') && !str_contains($o, 'praxisherz://'), 'Einstellungen: Telefonbuch steht in der Basis');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'verzeichnis-speichern', 'praxisherz-csrf' => str_repeat('a', 32), 'ortsvorwahl' => '030', 'anrufername' => '1', 'anrufakte' => '']);
check(str_contains($o, 'Gespeichert') && str_contains((string)file_get_contents("$dir/daten/t2med/einstellungen.json"), '"anrufername":true')
    && !str_contains((string)file_get_contents("$dir/daten/t2med/einstellungen.json"), '030'), 'Anrufername speichern (die Ortsvorwahl gehört der Basis)');
// Zwei Formulare, eine Datei: jedes ändert nur seinen Schalter
$schalter = static fn(): array => (array)json_decode((string)file_get_contents("$dir/daten/t2med/einstellungen.json"), true);
check($schalter() === ['anrufername' => true, 'anrufakte' => true] && !str_contains($o, 'name="anrufakte"') && str_contains($o, '?b=anrufakte'), 'Verzeichnis lässt „Akte des Anrufers am PC“ stehen');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'anrufakte-speichern', 'praxisherz-csrf' => $csrf]);
check(str_contains($o, 'Gespeichert') && str_contains($o, 'id="anrufakte"') && str_contains($o, 'Letzte Anrufe: Fenster') && $schalter() === ['anrufername' => true, 'anrufakte' => false], 'Akte am PC ausschalten, Namen bleiben');
aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'verzeichnis-speichern', 'praxisherz-csrf' => $csrf]);
check($schalter() === ['anrufername' => false, 'anrufakte' => false], 'Namen ausschalten');
aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'anrufakte-speichern', 'praxisherz-csrf' => $csrf, 'anrufakte' => '1']);
check($schalter() === ['anrufername' => false, 'anrufakte' => true], 'Akte am PC einschalten, Namen bleiben aus');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'anrufakte-speichern', 'praxisherz-csrf' => $csrf]), 'nur Admins') && $schalter()['anrufakte'] === true, 'Akte am PC nur für Admins');
aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'verzeichnis-speichern', 'praxisherz-csrf' => $csrf, 'anrufername' => '1']);
// Statistik und Telefonverzeichnis mit vorhandenen Datenbanken (nur lesend geöffnet, unter open_basedir)
mkdir("$dir/daten/statistik", 0700, true);
$st = new PDO("sqlite:$dir/daten/statistik/statistik.sqlite");
$st->exec('CREATE TABLE anrufe (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, stunde INTEGER NOT NULL, wochentag INTEGER NOT NULL);
    CREATE TABLE routen (id TEXT NOT NULL, route TEXT NOT NULL, PRIMARY KEY (id, route));
    CREATE TABLE warten (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, ergebnis TEXT NOT NULL, sekunden INTEGER NOT NULL);');
$st->prepare('INSERT INTO anrufe VALUES (?, ?, ?, ?, ?)')->execute(['c1', time(), date('Y-m-d'), 9, 1]);
$st = null;
zentral("$dir/patienten", static fn($z) => $z::stand());          // leeres Verzeichnis der Basis
$o = aufruf($dir, '/telefon/statistik', 'statistik');
check(str_contains($o, '#CODE=200') && !str_contains($o, 'nicht erreichbar'), 'Statistik mit Datenbank unter open_basedir');
$o = aufruf($dir, '/telefon/einstellungen?b=verzeichnis', '', 'admin');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Liste aus T2med einlesen</a>') && str_contains($o, 'leer'), 'Einstellungen mit Verzeichnis unter open_basedir');
// Rücksprache mit dem Arzt und Patient in T2med (Startseite, Entwurf A)
zentral("$dir/patienten", static function ($z) {
    $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'nummer' => '4711', 'tel' => ['030 123456']], 'patient');
    $z::speichern(0, ['vorname' => 'Maria', 'nachname' => 'Mustermann', 'geburt' => '12.03.1975', 'nummer' => '4712', 'tel' => ['030 123456']], 'patient');
});
foreach (glob("$dir/daten/kienzlefon/vorgaenge/{,erledigt/,papierkorb/}*", GLOB_BRACE) ?: [] as $f) if (is_file($f)) unlink($f);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
$personen = ['PRAXISHERZ_PERSONEN' => rawurlencode(json_encode([['l' => 'admin', 'n' => 'Clara Beispiel', 'r' => ['vorgaenge']], ['l' => 'drbeispiel', 'n' => 'Dr. med. Erika Beispiel', 'r' => ['ruecksprache']],
    ['l' => 'mfa2', 'n' => 'Anja Muster', 'r' => ['vorgaenge']]]))];
$arzt = ['PRAXISHERZ_BENUTZER' => 'drbeispiel'] + $personen;
$id = '20261126_091400_000001';
$o = aufruf($dir, '/telefon/', 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
check($rc === 0 && str_contains($o, 'Arzt fragen</summary>') && str_contains($o, '<option value="drbeispiel" selected>Dr. med. Erika Beispiel</option>') && preg_match('#<select name="an" required>(.*?)</select>#s', $o, $rsWahl) && !str_contains($rsWahl[1], 'value="mfa2"'), 'Rücksprache: nur Ärzte zur Wahl');
// Der Patient ist der Kopf der Seite: gleich hinter dem Seitenkopf, vor Live-Leiste und Liste, in jedem Modul an derselben Stelle
$folge = static fn(string $o): bool => ($a = strpos($o, '</header>')) !== false && ($b = strpos($o, 'class="pk-platz')) !== false && ($d = strpos($o, 'class="tf-leiste-live"')) !== false && ($e = strpos($o, '<aside class="vg-spalte')) !== false
    && $a < $b && $b < $d && $d < $e && substr_count($o, 'pk-platz') === 1;
check($folge($o), 'Kopf über Leiste und Liste');
$leer = aufruf($dir, '/telefon/?bereich=papierkorb', 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
check($folge($leer) && str_contains($leer, 'Kein Anliegen gewählt'), 'ohne Anliegen die leere Karte an derselben Stelle');
$hand = aufruf($dir, '/telefon/?bereich=neu&neu=1', 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
check($folge($hand) && str_contains($hand, 'Kein Patient gewählt') && str_contains($hand, 'data-tf-hand-suche'), 'beim Aufschreiben ebenso');
check(str_contains($o, 'class="pk-platz tf-patient mit-karte"') && str_contains($o, 'tf-zw-wege') && str_contains($o, 'class="tf-auf tf-mehr"') && str_contains($o, 'class="tf-art tf-art-') && !str_contains($o, '<h2 class="tf-name">Max Mustermann') && !str_contains($o, 'tf-anrufer') && str_contains($o, 'Max Mustermann') && str_contains($o, 'data-pk-nummer="4711"') && str_contains($o, 'pk-marke pk-akte neutral buch') && !str_contains($o, 'Maria Mustermann') && str_contains($o, 'Telefonnummer, Name'), 'Patient über Nummer und Name eindeutig');
check(!str_contains(aufruf($dir, '/telefon/', 'vorgaenge', 'benutzer', [], 0, $personen), 'pk-platz'), 'Patientenkasten nur mit Recht patienten');
$o = aufruf($dir, '/telefon/', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-ruecksprache', 'praxisherz-csrf' => $csrf, 'id' => $id, 'an' => 'mfa2', 'frage' => 'x'], 0, $personen);
check(str_contains($o, 'Bitte auswählen, wen Sie'), 'Rücksprache nur an Ärzte');
$o = aufruf($dir, '/telefon/?bereich=neu&id=' . $id, 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-ruecksprache', 'praxisherz-csrf' => $csrf, 'id' => $id, 'an' => 'drbeispiel', 'frage' => 'Impfung ohne Termin möglich?'], 0, $personen);
check(str_contains($o, 'Frage an Dr. med. Erika Beispiel geschickt') && str_contains($o, 'Beim Arzt<span class="n">1</span>'), 'Zur Rücksprache geschickt');
$roh = (string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$id.stand.json") . (string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$id.kommentare");
check(!str_contains($roh, 'Impfung') && str_contains($roh, '"ruecksprache"'), 'Frage nur verschlüsselt');
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'ruecksprache', 'benutzer', [], 0, $arzt), "\n#CODE", true), true);
check(($hin['hinweise'][0]['titel'] ?? '') === '1 Rückfrage an Sie' && count($hin['hinweise']) === 1, 'Hinweis für den Arzt: ' . json_encode($hin));
$o = aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', [], 0, $arzt);
check(str_contains($o, 'Impfung ohne Termin möglich?') && str_contains($o, 'name="kurz" value="Ja, bitte ausstellen"') && str_contains($o, 'Antworten</button>') && !str_contains($o, '>Erledigt</button>') && !str_contains($o, '?bereich=neu"')
    && str_contains($o, 'Anliegen<span class="zaehler" title="neue Anliegen">1</span>'), 'Arzt sieht nur die Rücksprache');
check(str_contains(aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => $id], 0, $arzt), 'fehlt das Recht'), 'Arzt erledigt nicht selbst');
// „Antworten“ ist grün bei der gefragten Ärztin, weiß bei der Admin (dort ist oben schon ein Knopf grün)
$antw = static fn(string $s): string => preg_match('#<button class="(\w+) mit-icon" type="submit">(?:(?!</button>).)*Antworten</button>#s', $s, $m) === 1 ? $m[1] : '';
check($antw($o) === 'primary' && $antw(aufruf($dir, '/telefon/?bereich=ruecksprache&id=' . $id, 'vorgaenge', 'admin', [], 0, $personen)) === 'secondary', 'ein grüner Hauptknopf je Person');
$o = aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-zurueck', 'praxisherz-csrf' => $csrf, 'id' => $id, 'antwort' => 'Ja, gern vormittags'], 0, $arzt);
check(str_contains($o, ' an admin gesendet: „Ja, gern vormittags“') && str_contains($o, 'Kein Anliegen liegt beim Arzt'), 'Zurückgeschickt');
check(str_contains(aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-zurueck', 'praxisherz-csrf' => $csrf, 'id' => $id, 'antwort' => 'x'], 0, $arzt), 'fehlt das Recht'), 'Nur Anliegen zur Rücksprache');
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', [], 0, $personen), "\n#CODE", true), true);
check(($hin['hinweise'][0]['titel'] ?? '') === '1 Antwort vom Arzt', 'Hinweis „Antwort“ für die fragende Person');
$o = aufruf($dir, '/telefon/?bereich=bearbeitung', 'vorgaenge', 'benutzer', [], 0, $personen);
check(str_contains($o, ' antwortet: Ja, gern vormittags') && str_contains($o, '<b class="tf-antwort-text">Ja, gern vormittags</b>') && str_contains($o, ' fragt: Impfung ohne Termin'), 'Frage und Antwort in der Bearbeitung, Antwort auch oben');
check(str_contains($o, 'tf-gelesen" href="/telefon/?bereich=bearbeitung&amp;id=' . $id . '"'), 'von selbst geöffnetes Anliegen: Antwort mit „Gelesen“ bestätigen');
check(str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', [], 0, $personen), 'Antwort vom Arzt'), 'nur die Liste geöffnet (Handy): Antwort gilt noch nicht als gesehen');
check(!str_contains(aufruf($dir, '/telefon/?bereich=bearbeitung&id=' . $id, 'vorgaenge', 'benutzer', [], 0, $personen), 'tf-gelesen'), 'angeklickt: kein Knopf „Gelesen“ mehr');
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', [], 0, $personen), "\n#CODE", true), true);
check($hin === ['hinweise' => []], 'Antwort gesehen');
// Morgenübersicht (?team=1): angefangene Anliegen einer Person, die heute fehlt – nur Zahl und Anmeldename, nie Patient oder Grund
$tel = ['PRAXISHERZ_BENUTZER' => 'carla'] + $personen;
check(!str_contains(aufruf($dir, '/telefon/hinweise?team=1', 'vorgaenge', 'benutzer', [], 0, $tel), '"uebernehmen"'), 'niemand fehlt: nichts zu übernehmen');
mkdir("$dir/personal_telefon");
file_put_contents("$dir/personal_telefon/abwesend.json", json_encode(['format' => 1, 'von' => date('Y-m-d'), 'bis' => date('Y-m-d', time() + 86400), 'tage' => [date('Y-m-d') => ['admin']]]));
$roh = aufruf($dir, '/telefon/hinweise?team=1', 'vorgaenge', 'benutzer', [], 0, $tel);
$u = json_decode((string)strstr($roh, "\n#CODE", true), true)['uebernehmen'] ?? [];
check($u === [['login' => 'admin', 'text' => '1 Anliegen', 'zahl' => 1, 'link' => '/telefon/?bereich=bearbeitung#uebernehmen-admin']] && !str_contains($roh, 'Mustermann'), 'Anliegen einer fehlenden Person: ' . $roh);
check(!str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', [], 0, $tel), '"uebernehmen"') && !str_contains(aufruf($dir, '/telefon/hinweise?team=1', 'ruecksprache', 'benutzer', [], 0, $tel), '"uebernehmen"'), 'nur für die Startseite und nur mit dem Recht');
$o = aufruf($dir, '/telefon/?bereich=bearbeitung', 'vorgaenge', 'benutzer', [], 0, $tel);
check(str_contains($o, 'id="uebernehmen-admin"') && str_contains($o, 'value="vorgang-alle-uebernehmen"'), 'Sprungziel mit „Ich übernehme“');
unlink("$dir/personal_telefon/abwesend.json");
// „+“ im Spaltenkopf: selbst aufschreiben; nach „Erledigt“ öffnet sich das nächste Anliegen
$o = aufruf($dir, '/telefon/?bereich=neu&neu=1', 'vorgaenge', 'benutzer', [], 0, $personen);
check(str_contains($o, 'title="Anliegen selbst aufschreiben"') && str_contains($o, 'value="vorgang-neu"') && str_contains($o, 'name="art" value="rezept"'), 'Formular zum Aufschreiben');
$neu = static fn(array $p): string => aufruf($dir, '/telefon/?bereich=neu&neu=1', 'vorgaenge', 'benutzer', $p + ['aktion' => 'vorgang-neu', 'praxisherz-csrf' => $csrf], 0, $personen);
$o = $neu(['art' => 'sonstiges', 'text' => '', 'name' => '']);
check(str_contains($o, 'class="error"') && str_contains($o, 'value="vorgang-neu"') && !str_contains($o, 'Anliegen aufgeschrieben'), 'leer: Formular bleibt offen');
$o = $neu(['art' => 'rezept', 'text' => 'Ramipril, erstes', 'name' => 'Jonas Beispiel']);
check(str_contains($o, 'Anliegen aufgeschrieben') && str_contains($o, 'Ramipril, erstes') && str_contains($o, 'Aufgeschrieben ') && !str_contains($o, 'data-tf-hand'), 'aufgeschrieben und geöffnet');
$neu(['art' => 'rueckruf', 'text' => 'Rückruf, zweites', 'name' => 'Lena Muster']);
preg_match_all('#bereich=neu&amp;id=([0-9]+_[0-9]+_hand-[0-9a-f]+)"#', aufruf($dir, '/telefon/?bereich=neu', 'vorgaenge', 'benutzer', [], 0, $personen), $hand);
$hand[1] = array_values(array_unique($hand[1]));
check(count($hand[1]) === 2, 'zwei aufgeschriebene Anliegen in der Liste: ' . json_encode($hand[1]));
$o = aufruf($dir, '/telefon/?bereich=neu&id=' . $hand[1][0], 'vorgaenge', 'benutzer', [], 0, $personen);
check(str_contains($o, 'name="naechstes" value="' . $hand[1][1] . '"'), 'nächstes Anliegen im Formular');
$o = aufruf($dir, '/telefon/?bereich=neu&id=' . $hand[1][0], 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => $hand[1][0], 'naechstes' => $hand[1][1]], 0, $personen);
check(str_contains($o, 'tf-zwei offen') && preg_match('#<section class="card tf-vorgang.*#s', $o, $m) && str_contains($m[0], 'name="id" value="' . $hand[1][1] . '"'), 'nach „Erledigt“ öffnet sich das nächste Anliegen');
check(str_contains($o, '<div class="notice tf-rueck" role="status"><span>Erledigt: ') && !str_contains($o, '<p class="notice"'), 'Bestätigung steht über dem nächsten Anliegen');
// Das offene Anliegen hat inzwischen eine Kollegin erledigt: es selbst zeigen und sagen, was war – nie still ein anderes
$anja = ['PRAXISHERZ_BENUTZER' => 'mfa2', 'PRAXISHERZ_NAME' => 'Anja%20Muster'] + $personen;
$o = aufruf($dir, '/telefon/?bereich=neu&id=' . $hand[1][0], 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-kommentar', 'praxisherz-csrf' => $csrf, 'id' => $hand[1][0], 'text' => 'Holt es ab'], 0, $anja);
check(str_contains($o, 'Kommentar gespeichert. Dieses') && preg_match('#Dieses Anliegen hat [^<]+ inzwischen erledigt \(heute \d\d:\d\d\)#', $o) && preg_match('#<section class="card tf-vorgang.*#s', $o, $m) && str_contains($m[0], 'name="id" value="' . $hand[1][0] . '"')
    && str_contains($m[0], 'Wieder öffnen') && str_contains($o, '?bereich=erledigt" aria-current="page"'), 'von einer Kollegin erledigt: das eigene Anliegen bleibt stehen');
check(str_contains(aufruf($dir, '/telefon/?bereich=neu&id=20200101_000000_000000', 'vorgaenge', 'benutzer', [], 0, $personen), 'Dieses Anliegen gibt es nicht mehr.'), 'gelöschtes Anliegen');
$o = aufruf($dir, '/telefon/rueckfragen', 'vorgaenge', 'benutzer', ['aktion' => 'rueckfragen-speichern', 'praxisherz-csrf' => $csrf, 'kurz' => "Ja\nNein", 'v' => ['drbeispiel' => 'admin']], 0, $personen);
check(str_contains($o, "Ja\nNein</textarea>") && !str_contains($o, 'name="v[') && str_contains($o, 'id="vertretung"'), 'Kurzantworten mit Recht „vorgaenge“, Vertretung nur zum Ansehen');
aufruf($dir, '/telefon/rueckfragen', 'vorgaenge', 'benutzer', ['aktion' => 'rueckfragen-speichern', 'praxisherz-csrf' => $csrf, 'kurz' => ''], 0, $personen);
// Einstellungen am Handy: ohne Admin bleibt die Leiste (nur erlaubte Punkte), kein Verweis auf eine gesperrte Übersicht
$o = aufruf($dir, '/telefon/rueckfragen', 'vorgaenge,sprachmenue,rufgruppen');
check(str_contains($o, 'tf-einst-kurz') && !str_contains($o, 'Alle Einstellungen') && str_contains($o, 'data-b="sprachmenue"') && str_contains($o, '<span>Rückfragen</span>') && str_contains($o, '<span>In die Akte</span>') && !str_contains($o, 'data-b="leitungen"'), 'Einstellungen ohne Admin: Leiste statt Übersicht');
$o = aufruf($dir, '/telefon/rueckfragen', '', 'admin');
check(!str_contains($o, 'tf-einst-kurz') && str_contains($o, '/telefon/einstellungen?b=uebersicht">'), 'Einstellungen als Admin: Weg zur Übersicht');
// Leeres Verzeichnis: Weg zum Einlesen nur für Admins
check(!str_contains(aufruf($dir, '/telefon/', 'vorgaenge,patienten'), 'data-einlesen') && str_contains(aufruf($dir, '/telefon/', '', 'admin'), 'data-einlesen="/verwaltung/patienten?ansicht=einlesen"')
    && str_contains(aufruf($dir, '/telefon/', 'vorgaenge,patienten', 'benutzer', [], 0, ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => ['patienten']]))]), 'data-einlesen='), 'Einlesen nur mit Recht auf das Verzeichnis verlinkt');
// Telefonbuch: steht seit Telefon beta.128 in der Basis (Praxis → Patienten); das Telefon liest nur.
$o = aufruf($dir, '/telefon/telefonbuch', 'patienten');
check(str_contains($o, '#CODE=303') && !str_contains($o, 'buch-speichern'), 'Telefonbuch: Weiterleitung in die Basis');
check(str_contains(aufruf($dir, '/telefon/telefonbuch', 'telefonbuch', 'benutzer', ['aktion' => 'buch-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'fest', 'name' => 'X', 'telefon' => '030 1234590']), '#CODE=403'),
    'kein Bearbeiten mehr im Telefon (Recht „telefonbuch“ gibt es nicht mehr)');
check(str_contains(aufruf($dir, '/telefon/telefonbuch/einlesen', 'patienten', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=404'), 'kein Einlesen mehr im Telefon');
zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'telefon' => '030 1234590'], 'fest'));
$o = aufruf($dir, '/telefon/patienten/suche?q=apotheke', 'patienten');
check(str_contains($o, '"name":"Apotheke am Markt"') && str_contains($o, '"gruppe":"Apotheke"') && str_contains($o, '"nummer":""'), 'Suchfeld oben findet feste Nummern der Basis (ohne „Akte“)');
// SMS ohne Handynummer im Verzeichnis: mit dem Recht darauf gleich der Weg zum Eintrag
zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['vorname' => 'Nora', 'nachname' => 'Nummernlos', 'geburt' => '05.05.1975', 'nummer' => '9555'], 'patient'));
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['sms' => true, 'mail' => true]] + (json_decode((string)@file_get_contents("$dir/verbindungen/telefon.json"), true) ?: [])));
$o = aufruf($dir, '/telefon/sms?nr=9555', 'vorgaenge,patienten', 'benutzer', [], 0, ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => ['patienten']]))]);
check(preg_match('#href="/verwaltung/patienten\?id=\d+">Handynummer eintragen</a>#', $o) === 1 && !str_contains(aufruf($dir, '/telefon/sms?nr=9555', 'vorgaenge,patienten'), 'Handynummer eintragen'), 'SMS: Weg zur Handynummer nur mit Recht');
// Handynummer eines Heims beim Patienten: Die Seite SMS nennt es an der Nummer, der Knopf fragt nach; ohne diesen Hinweis geht nichts hinaus
$hz = [];
zentral("$dir/patienten", static function ($z) use (&$hz) {
    $hz[] = $z::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => '', 'kim' => ''], 'fest');
    $hz[] = $z::speichern(0, ['vorname' => 'Rita', 'nachname' => 'Heim', 'geburt' => '01.01.1935', 'nummer' => '9556', 'handy' => '0171 4445556'], 'patient');
});
$o = aufruf($dir, '/telefon/sms?nr=9556', 'vorgaenge,patienten');
check(str_contains($o, 'Die Handynummer gehört SH Beispiel, nicht dem Patienten.') && preg_match('#data-handy="an_frei,an" data-frage="Trotzdem dorthin senden\?"#', $o) === 1 && preg_match('#name="fremd" value="([a-f0-9]{16})"#', $o, $hzM) === 1, 'SMS: Heim an der Nummer');
$hzCfg = (string)file_get_contents("$dir/verbindungen/telefon.json");
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => true]] + (array)json_decode($hzCfg, true)));
$hzPost = ['aktion' => 'sms-senden', 'ungeprueft' => '1', 'praxisherz-csrf' => $csrf, 'an' => '+491714445556', 'text' => 'Bitte rufen Sie an.'];
check(str_contains($o = aufruf($dir, '/telefon/sms?nr=9556', 'vorgaenge,patienten', 'benutzer', $hzPost), 'Es wurde nichts verschickt') && str_contains($o, '>Bitte rufen Sie an.</textarea>'), 'SMS: ohne Hinweis nichts');
$o = aufruf($dir, '/telefon/sms?nr=9556', 'vorgaenge,patienten', 'benutzer', $hzPost + ['fremd' => $hzM[1]]);
check(str_contains($o, 'SMS wird gleich verschickt') && !str_contains($o, 'nichts verschickt'), 'SMS: nach der Rückfrage');
check(str_contains($o = aufruf($dir, '/telefon/sms', 'vorgaenge', 'benutzer', ['an' => '', 'an_frei' => '0171 4445556'] + $hzPost), 'nichts verschickt') && preg_match('#name="an_frei"[^>]*data-sms-frage="Trotzdem#', $o) === 1 && str_contains($o, 'name="fremd" value="' . $hzM[1]), 'SMS: getippte Heimnummer');
zentral("$dir/patienten", static function ($z) use ($hz) { foreach ($hz as $r) $z::entfernen($r); });
file_put_contents("$dir/verbindungen/telefon.json", $hzCfg);
$o = aufruf($dir, '/telefon/patienten/suche?q=maria', 'patienten');
check(str_contains($o, 'Mustermann') && str_contains($o, '"nummer":"4712"') && !str_contains($o, '"nummer":"4711"'), 'Patienten suchen');
$o = aufruf($dir, '/telefon/einstellungen?b=verzeichnis', '', 'admin');
check(str_contains($o, '3 Patienten'), 'Stand des Verzeichnisses in den Einstellungen');
// Frühere Adressen der Einstellungen führen weiter zum Ziel; die Leiste zeigt die neue Gliederung
foreach (['b=telefone&t=alle' => 'Tasten für alle Telefone', 'b=tasten' => 'Tasten für alle Telefone', 'b=telefone&t=firmware' => 'Firmware', 'b=telefone&t=einrichtung' => 'utomatisch', 'b=leitungen' => '<h2>Leitungen', 'b=kanaele' => 'name="rufversuch"',
    'b=ki' => 'KI-Hilfe', 'b=anrufakte' => 'id="anrufakte"', 'b=ausfall' => 'value="ausfall-speichern"', 'b=verlauf' => 'id="verlauf"', 'b=fax' => 'id="fax"', 'b=netz' => 'id="netz"', 'b=rueckruf' => 'id="rueckruf"', 'b=pc' => 'id="pc"', 'b=ausgehend' => 'id="ausgehend"', 'b=rufnummern' => 'id="rufnummern"', 'b=live' => 'id="live"', 'b=uebersicht' => 'id="uebersicht"', '' => 'id="uebersicht"'] as $q => $text) {
    $o = aufruf($dir, '/telefon/einstellungen' . ($q !== '' ? '?' . $q : ''), '', 'admin');
    check(str_contains($o, '#CODE=200') && str_contains($o, $text), "Einstellungen ?$q");
}
foreach (['Übersicht', 'Telefone', 'Warteschlange', 'Ansagen und Sprachmenü', 'Rückrufe', 'Anliegen', 'In die Akte', 'Leitungen', 'Texte und Signatur'] as $t) check(str_contains($o, "<span>$t</span>"), "Leiste: $t");
// Teile eines Themas sind Reiter mit eigener Adresse; der Reiter der offenen Stelle ist markiert, Störungen tragen einen Punkt
foreach (['/telefon/einstellungen?b=fax' => ['leitungen', 'Fax-Leitung'], '/telefon/einstellungen?b=firmware' => ['telefone', 'Firmware'], '/telefon/einstellungen?b=ws-rueckruf' => ['rueckruf', 'Rückruf anbieten'],
    '/telefon/einstellungen?b=anrufakte' => ['akte', 'Akte des Anrufers am PC'], '/telefon/rueckfragen?b=akte' => ['akte', 'Akteneintrag'], '/telefon/rueckfragen' => ['anliegen', 'Rückfragen'],
    '/telefon/sprachmenue?b=ws-musik' => ['warteschlange', 'Musik'], '/telefon/anlage' => ['uebersicht', 'Zustand der Anlage']] as $q => [$thema, $reiter]) {
    $x = aufruf($dir, $q, '', 'admin');
    check(str_contains($x, 'data-b="' . $thema . '" class="an"') && preg_match('#<a href="' . preg_quote($q, '#') . '" aria-current="page">(<i[^>]*></i>)?' . $reiter . '</a>#', $x) === 1, "Reiter $q");
}
check(str_contains($x, 'aria-current="page"><i class="einst-pkt rot"'), 'Anlage steht: roter Punkt am Reiter');
$x = aufruf($dir, '/telefon/sprachmenue?b=ws-musik&hochgeladen=1', '', 'admin');
check(str_contains($x, 'Eigene Wartemusik eingerichtet') && str_contains($x, 'data-b="warteschlange" class="an"') && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js'), "'&hochgeladen=1'"), 'nach dem Hochladen der Musik wieder bei der Musik');
// Handy: ohne ?id= steht die Liste, mit ?id= das Anliegen mit „Zur Liste“
$o = aufruf($dir, '/telefon/?bereich=bearbeitung', 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
check(str_contains($o, 'tf-arbeit tf-zwei"') && preg_match('/[?&]id=([0-9]{8}_[0-9]{6}_[A-Za-z0-9-]+)|&amp;id=([0-9]{8}_[0-9]{6}_[A-Za-z0-9-]+)/', $o, $mm) === 1, 'Liste ohne gewähltes Anliegen');
$o = aufruf($dir, '/telefon/?bereich=bearbeitung&id=' . (($mm[1] ?? '') ?: $mm[2]), 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
check(str_contains($o, 'tf-arbeit tf-zwei offen"') && str_contains($o, 'Zur Liste</a>'), 'Anliegen mit „Zur Liste“');
// Gemerkte Zuordnung der linken Spalte: nur Prüfwert und Kennung, nie Namen
// (kurz nach einer Änderung am Verzeichnis merkt sich das Modul nichts; ohne die ältere Zeit hinge der Test am Tempo des Rechners)
foreach (glob("$dir/patienten/*.sqlite") ?: [] as $f) touch($f, time() - 10);
aufruf($dir, '/telefon/?bereich=bearbeitung', 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
$z = (string)@file_get_contents("$dir/daten/zuordnung-zwischen.json");
check($z !== '' && !str_contains($z, 'Mustermann') && !str_contains($z, '4711') && (fileperms("$dir/daten/zuordnung-zwischen.json") & 0777) === 0600, 'Zuordnung ohne Namen gemerkt');
// Zugang zu T2med nur in der Basis: kein eigener Schalter mehr, dafür der Weg dorthin
$o = aufruf($dir, '/telefon/rueckfragen?b=akte', 'vorgaenge', 'admin');
check(!str_contains($o, 'name="ohne_akte"') && str_contains($o, '/verwaltung/t2med?reiter=zugang'), 'Akteneintrag: Zugang zu T2med steht in der Basis');
// Letzte Anrufer, Rückrufliste und Fenster des Agenten (Fachlogik in tests/anrufer.php)
$o = aufruf($dir, '/telefon/anrufe', 'anrufe');
check(str_contains($o, 'id="tf-anrufer"') && str_contains($o, 'Heute hat noch niemand angerufen'), 'Seite „Anrufe“ mit Tagesliste');
check(str_contains(aufruf($dir, '/telefon/anrufe/liste', 'anrufe'), 'Letzte Anrufer') && str_contains(aufruf($dir, '/telefon/anrufe/liste', 'vorgaenge'), '#CODE=403'), 'Tagesliste nur mit Recht „anrufe“');
// Rückruf aus der Warteschlange: aus, nur Admins, bleibt beim Speichern der Grenzen
$o = aufruf($dir, '/telefon/einstellungen?b=ws-rueckruf', '', 'admin');
check(str_contains($o, 'value="rueckruf-anbieten"') && str_contains($o, 'name="minuten" value="2"') && !preg_match('/name="an" value="1"[^>]* checked/', $o), 'Rückruf: Vorgabe aus, 2 Minuten');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=ws-rueckruf', 'nebenstellen', 'benutzer', ['aktion' => 'rueckruf-anbieten', 'praxisherz-csrf' => $csrf]), 'nur Admins'), 'Rückruf nur für Admins');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=ws-rueckruf', '', 'admin', ['aktion' => 'rueckruf-anbieten', 'praxisherz-csrf' => $csrf, 'an' => '1', 'minuten' => '16']), '1 bis 15'), 'Minuten geprüft');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=ws-rueckruf', '', 'admin', ['aktion' => 'rueckruf-anbieten', 'praxisherz-csrf' => $csrf, 'an' => '1', 'minuten' => '3', 'text' => ['angebot' => 'Ohne Ziffer']]), '{taste}'), 'Text geprüft');
aufruf($dir, '/telefon/einstellungen?b=ws-rueckruf', '', 'admin', ['aktion' => 'rueckruf-anbieten', 'praxisherz-csrf' => $csrf, 'an' => '1', 'minuten' => '3', 'text' => ['angebot' => 'Rückruf? Bitte die {taste}.', 'zusage' => '']]);
aufruf($dir, '/telefon/einstellungen?b=kanaele', '', 'admin', ['aktion' => 'kanaele-speichern', 'praxisherz-csrf' => $csrf, 'k_gesamt' => '4', 'k_telefon' => '3', 'k_fax' => '3', 'k_ueberlauf' => '2', 'max_wartend' => '5', 'rufversuch' => '120']);
$c = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true);
check(($c['warteschlange']['rueckruf'] ?? null) === ['an' => true, 'minuten' => 3, 'texte' => ['angebot' => 'Rückruf? Bitte die {taste}.']], 'Rückruf gespeichert ' . json_encode($c['warteschlange'] ?? null));
aufruf($dir, '/telefon/einstellungen?b=ws-rueckruf', '', 'admin', ['aktion' => 'rueckruf-anbieten', 'praxisherz-csrf' => $csrf, 'minuten' => '2']);
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=rueckruf', '', 'admin'), 'name="aktion" value="rueckrufliste"'), 'Haken der Rückrufliste');
// Kurzer Verlauf: hier nur noch ein und aus, die Frist steht in der Basis
$kv = aufruf($dir, '/telefon/einstellungen?b=verlauf', '', 'admin');
check(str_contains($kv, 'value="kurzverlauf"') && str_contains($kv, 'Aufbewahrt: 12 Monate.') && str_contains($kv, 'Einrichtung → Übersichten') && !str_contains($kv, 'name="monate"'), 'Kurzer Verlauf: Schalter und Frist');
aufruf($dir, '/telefon/einstellungen?b=verlauf', '', 'admin', ['aktion' => 'kurzverlauf', 'praxisherz-csrf' => $csrf]);
check(!str_contains(aufruf($dir, '/telefon/einstellungen?b=verlauf', '', 'admin'), 'Aufbewahrt:'), 'Kurzer Verlauf aus');
aufruf($dir, '/telefon/einstellungen?b=verlauf', '', 'admin', ['aktion' => 'kurzverlauf', 'praxisherz-csrf' => $csrf, 'an' => '1']);
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=verlauf', '', 'admin'), 'Aufbewahrt: 12 Monate.'), 'Kurzer Verlauf wieder an');
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=rueckruf', 'nebenstellen', 'benutzer', ['aktion' => 'rueckrufliste', 'praxisherz-csrf' => $csrf]), 'nur Admins'), 'Haken nur für Admins');
aufruf($dir, '/telefon/einstellungen?b=rueckruf', '', 'admin', ['aktion' => 'rueckrufliste', 'praxisherz-csrf' => $csrf, 'zu' => '1']);
check(json_decode((string)file_get_contents("$dir/daten/rueckrufliste.json"), true) === ['an' => false, 'zu' => true, 'mehrfach' => false], 'Haken gespeichert');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-zusammen', 'praxisherz-csrf' => $csrf, 'id' => 'x', 'ziel' => 'y']), 'nicht mehr offen'), 'Zusammenlegen prüft beide Anliegen');
// Anliegen vom Band, das als leer verschwand, während es noch offen auf dem Bildschirm stand
$lid = date('Ymd_His', time() - 60) . '_000777';
mkdir("$dir/daten/kienzlefon/spool/ready/$lid/audio", 0700, true);
touch("$dir/daten/kienzlefon/spool/ready/$lid/angezeigt");
file_put_contents("$dir/daten/kienzlefon/spool/ready/$lid/call.json", json_encode(['typ' => 'sonstiges', 'telefon' => '0309990077', '_kienzlefon' => ['audio' => [['feld' => 'anliegen', 'datei' => 'audio/anliegen.wav', 'status' => 'empty']]]]));
check(str_contains(aufruf($dir, "/telefon/vorgaenge/anzahl?text=$lid", 'vorgaenge'), '"text":"leer"') && !str_contains(aufruf($dir, '/telefon/vorgaenge/anzahl', 'vorgaenge'), '"text"'), 'Abfrage der offenen Seite');
$o = aufruf($dir, "/telefon/?bereich=neu&id=$lid", 'vorgaenge');
check(str_contains($o, 'Die Aufnahme war leer, das Anliegen wurde entfernt.') && !str_contains($o, 'card tf-vorgang'), 'verständliche Meldung, kein fremdes Anliegen');
$o = aufruf($dir, "/telefon/?bereich=neu&id=$lid", 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-kommentar', 'praxisherz-csrf' => $csrf, 'id' => $lid, 'text' => 'Nur Rauschen gehört']);
check(str_contains($o, 'Kommentar gespeichert') && str_contains($o, 'Nur Rauschen gehört') && str_contains($o, 'Aufnahme leer') && !str_contains($o, 'Unbekannter Vorgang'), 'Kommentar bleibt, Anliegen kommt zurück');
// „In Praxisherz öffnen“ am PC: Weiterleitung nach der Anmeldung, sonst eine Meldung im Rahmen statt einer Fehlerseite
$code = str_repeat('ab', 16);
$oeffnen = static function (int $rid) use ($dir, $code): void {
    @mkdir("$dir/daten/oeffnen", 0700);
    $m = new PraxisherzModul('telefon', [], "$dir/verbindungen", "$dir/schluessel");
    file_put_contents("$dir/daten/oeffnen/" . hash('sha256', $code) . '.json', $m->verschluesseln((string)json_encode(['rid' => $rid, 'bis' => time() + 600]), 'oeffnen'));
};
$menue = static fn(array $basis): array => ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $basis]))];
$o = aufruf($dir, '/telefon/anrufer/oeffnen/' . $code, 'anrufe');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Dieser Link gilt nicht mehr') && str_contains($o, 'side-foot'), 'unbekannter Code: Meldung im Rahmen');
$rid = 0;
zentral("$dir/patienten", static function ($z) use (&$rid) { $rid = $z::speichern(0, ['vorname' => 'Olga', 'nachname' => 'Oeffner', 'geburt' => '04.04.1974', 'nummer' => '9471', 'tel' => ['030 9471947']], 'patient'); });
$oeffnen($rid);
$o = aufruf($dir, '/telefon/anrufer/oeffnen/' . $code, 'vorgaenge', 'benutzer', [], 0, $menue([]));
check(str_contains($o, '#CODE=200') && str_contains($o, 'fehlt Ihnen das Recht „Verzeichnis“') && !str_contains($o, 'Oeffner'), 'ohne Recht auf das Verzeichnis: Meldung');
check(str_contains(aufruf($dir, '/telefon/anrufer/oeffnen/' . $code, 'anrufe', 'benutzer', [], 0, $menue(['patienten'])), '#CODE=303'), 'mit Recht: weiter zur Seite des Patienten');
// „Zuordnen und erledigt“: erst der Patient, dann erledigt; ohne Recht oder mit unbekannter Nummer bleibt das Anliegen offen
$o = $neu(['art' => 'termin', 'text' => 'Akut', 'name' => 'Olga']);
check(preg_match('#name="id" value="([0-9]+_[0-9]+_hand-[0-9a-f]+)"#', $o, $m) === 1, 'Anliegen zum Zuordnen');
$fertig = static fn(string $rechte, string $nr): string => aufruf($dir, '/telefon/?bereich=neu&id=' . $m[1], $rechte, 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => $m[1], 'zuordnen' => $nr], 0, $personen);
$akte = "$dir/daten/kienzlefon/vorgaenge/{$m[1]}.json.enc";
check(str_contains($fertig('vorgaenge', '9471'), 'fehlt Ihnen das Recht „Verzeichnis“') && is_file($akte), 'Zuordnen nur mit Recht');
check(str_contains($fertig('vorgaenge,patienten', '99999999'), 'steht nicht (eindeutig) im Verzeichnis') && is_file($akte), 'unbekannte Nummer: bleibt offen');
$fertig('vorgaenge,patienten', '9471');
clearstatcache();
$akte = "$dir/daten/kienzlefon/vorgaenge/erledigt/{$m[1]}.stand.json";
check(!is_file("$dir/daten/kienzlefon/vorgaenge/{$m[1]}.json.enc") && isset(json_decode((string)@file_get_contents($akte), true)['patient']['n']), 'zugeordnet und erledigt');
echo "seiten.php (telefon): alles in Ordnung\n";
