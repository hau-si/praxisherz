<?php
declare(strict_types=1);
// Modul telefon: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt).
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/tf-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('a', 32);

function aufruf(string $dir, string $uri, string $rechte, string $rolle = 'benutzer', array $post = [], int $bestaetigt = 0, array $extra = []): string {
    $server = $extra + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => 'admin', 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'HTTP_HOST' => 'praxisherz.praxis.example.org', 'PRAXISHERZ_BESTAETIGT' => (string)$bestaetigt];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    // Der Modulschlüssel liegt im Test in einem eigenen Ordner: PraxisherzModul mit diesem Ordner vorab anlegen.
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_AUSTAUSCH' => "$dir/austausch-fehlt", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PATH' => '/usr/bin:/bin'];
    // Wie auf dem Server: open_basedir nur Programm- und Testordner (fand den Fehler mit „sqlite:file:…?mode=ro“, Telefon beta.25).
    $ob = dirname(__DIR__, 3) . PATH_SEPARATOR . $dir . PATH_SEPARATOR . sys_get_temp_dir();
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'open_basedir=' . $ob, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}

$o = aufruf($dir, '/telefon/', 'status');
check(str_contains($o, '#CODE=200') && str_contains($o, 'läuft nicht') && str_contains($o, 'Noch keine Leitung'), 'Übersicht');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'status'), '#CODE=403'), 'Einstellungen ohne Recht');
check(str_contains(aufruf($dir, '/telefon/', ''), '#CODE=403'), 'ohne Rechte');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'leitung-speichern', 'praxisherz-csrf' => $csrf, 'anbieter' => '1und1', 'name' => 'Hauptnummer', 'benutzer' => '4930123456', 'passwort' => 'SIPgeheim']);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Hauptnummer'), 'Leitung über das Formular');
$a = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true);
check(str_starts_with($a['leitungen'][0]['passwort'], 'v1:'), 'Passwort verschlüsselt gespeichert');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'netz-speichern', 'praxisherz-csrf' => $csrf, 'lokal' => '192.0.2.0/24']);
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'nebenstellen-anlegen', 'praxisherz-csrf' => $csrf, 'anzahl' => '2']);
check(str_contains($o, 'Telefone angelegt') && str_contains($o, 'value="202"'), 'Telefone angelegt');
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
$datei = glob($dir . '/daten/prov/*/000413a1b2c3.xml');
check(count($datei) === 1 && str_contains((string)file_get_contents($datei[0]), '<user_name idx="1" perm="R">201</user_name>'), 'Einstellungsdatei erzeugt');
// Tasten und Kurzwahlen (Snom): gemeinsame Liste, eigene Liste je Telefon, Modell; Firmware je Modell
check(str_contains(aufruf($dir, '/telefon/einstellungen?b=tasten', 'nebenstellen', 'benutzer', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['kurzwahl'], 'ziel' => ['112'], 'name' => ['x']]), 'nur Admins'), 'Tasten nur Admins');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['blf', 'leer', 'kurzwahl', 'leer'], 'ziel' => ['202', '', '030 1234567', ''], 'name' => ['', '', 'Labor', '']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Tasten für alle Telefone') && str_contains($o, '3 für alle') && str_contains($o, 'value="030 1234567"'), 'Tasten für alle gespeichert');
$xml = (string)file_get_contents($datei[0]);
check(str_contains($xml, 'perm="">blf sip:202@{{HOST}}</fkey>') && str_contains($xml, 'label="Labor" perm="">speed 0301234567</fkey>') && !str_contains($xml, 'idx="1" context'), 'Tasten in der Einstellungsdatei');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['blf'], 'ziel' => ['799'], 'name' => ['']]);
check(str_contains($o, 'vorhandene Nebenstelle') && str_contains((string)file_get_contents($datei[0]), 'blf sip:202@'), 'Lampe nur für vorhandene Nebenstellen; alter Stand bleibt');
$o = aufruf($dir, '/telefon/einstellungen?b=tasten&tel=201', '', 'admin', ['aktion' => 'nebenstelle-tasten', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'modell' => 'd735', 'eigene' => '1', 'art' => ['kurzwahl'], 'ziel' => ['112'], 'name' => ['Notruf']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'name="modell" value="D735"') && str_contains($o, 'name="eigene" value="1" checked') && str_contains($o, '1 eigene'), 'Eigene Tasten und Modell je Telefon');
$xml = (string)file_get_contents($datei[0]);
check(str_contains($xml, 'label="Notruf" perm="">speed 112</fkey>') && !str_contains($xml, 'blf sip:') && !str_contains($xml, 'firmware'), 'Eigene Tasten gehen vor; ohne Datei keine Firmware');
mkdir("$dir/daten/firmware");
file_put_contents("$dir/daten/firmware/D735.bin", str_repeat('F', 2048));
$o = aufruf($dir, '/telefon/einstellungen?b=tasten&tel=201', '', 'admin', ['aktion' => 'nebenstelle-tasten', 'praxisherz-csrf' => $csrf, 'nummer' => '201', 'modell' => 'D735']);
$xml = (string)file_get_contents($datei[0]);
check(preg_match('#<firmware perm="">http://\{\{HOST\}\}:8780/[0-9a-f]{32}/firmware/D735\.bin</firmware>#', $xml) === 1 && str_contains($xml, 'blf sip:202@'), 'Firmware-Adresse in der Einstellungsdatei; ohne Haken wieder die gemeinsamen Tasten');
$o = aufruf($dir, '/telefon/einstellungen?b=einrichtung', '', 'admin');
check(str_contains($o, 'Firmware der Telefone') && str_contains($o, '<strong>D735</strong>') && str_contains($o, 'data-tf-firmware="/telefon/firmware"'), 'Firmware in der Liste');
check(str_contains(aufruf($dir, '/telefon/firmware?modell=D735&von=0&gesamt=5000', 'nebenstellen', 'benutzer', ['x' => '1']), 'nur Admins'), 'Firmware hochladen nur Admins');
check(str_contains(aufruf($dir, '/telefon/firmware?modell=D735&von=0&gesamt=5000', '', 'admin', ['x' => '1']), 'Sitzung abgelaufen'), 'Firmware hochladen nur mit CSRF-Kopf');
check(str_contains(aufruf($dir, '/telefon/firmware?modell=..&von=0&gesamt=5000', '', 'admin', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), 'Modell ungültig'), 'Firmware: Modell geprüft');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'firmware-loeschen', 'praxisherz-csrf' => $csrf, 'modell' => 'D735']);
check(str_contains($o, 'Firmware gelöscht') && !is_file("$dir/daten/firmware/D735.bin") && !str_contains((string)file_get_contents($datei[0]), 'firmware'), 'Firmware gelöscht, Adresse aus der Einstellungsdatei');
// Weitere Tastenarten: Bitte nicht stören, Rufumleitung, Heranholen, Parkplatz
$o = aufruf($dir, '/telefon/einstellungen?b=tasten', '', 'admin', ['aktion' => 'tasten-speichern', 'praxisherz-csrf' => $csrf, 'art' => ['ruhe', 'umleitung', 'holen', 'parken'], 'ziel' => ['', '202', '', '702'], 'name' => ['', '', '', '']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, '4 für alle') && str_contains($o, 'Bitte nicht stören an/aus') && str_contains($o, 'value="702"'), 'Weitere Tastenarten gespeichert');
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
check(str_contains(aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'netz-speichern', 'praxisherz-csrf' => 'falsch']), '#CODE=403'), 'CSRF');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'sprachmenue-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1', 'tts' => 'piper']);
check(str_contains($o, 'zuerst die eingehende Telefonleitung'), 'Sprachmenü braucht die Telefonleitung');
$lid = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['leitungen'][0]['id'];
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
check(str_contains(aufruf($dir, '/telefon/sprachmenue?b=e-person', 'sprachmenue'), 'name="text[geburtsdatum]"'), 'Baustein Name und Geburtsdatum');
check(str_contains(aufruf($dir, '/telefon/sprachmenue?b=e-zu', 'sprachmenue'), 'Praxis → Öffnungszeiten'), 'Baustein Vertretung');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-menue', 'sprachmenue', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf, 'taste' => ['rezept' => '1', 'termin' => '1']]);
check(str_contains($o, 'nur einmal'), 'Einfach: doppelte Taste abgelehnt');
$o = aufruf($dir, '/telefon/sprachmenue?b=e-person', 'sprachmenue', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf, 'text' => ['danke' => 'Danke und auf Wiederhören.']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'Danke und auf Wiederhören.') && is_file("$dir/daten/kienzlefon/einfach.json")
    && str_contains((string)file_get_contents("$dir/daten/kienzlefon/einfach.json"), 'Danke und auf'), 'Einfach: Text gespeichert und an die Anlage gegeben');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'einfach-speichern', 'praxisherz-csrf' => $csrf]), 'fehlt das Recht'), 'Einfach nur mit Recht');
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
check(str_contains($o, 'Sprachausgabe eingerichtet ist'), 'Hinweis ohne Sprachausgabe');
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
check(str_contains($o, 'href="/verwaltung/zeiten"') && str_contains($o, 'name="zeit[oeffnungszeiten][montag]" value="" maxlength="200" placeholder="geschlossen" pattern="[0-9:\\-, ;]*" inputmode="numeric" disabled')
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
check(str_contains($o, 'class="button primary mit-icon" href="/telefon/" aria-current="page"><svg') && str_contains($o, '</svg>Start</a>') && str_contains($o, '<h1>Anliegen</h1>'), 'Start = Anliegen, hervorgehoben');
check(str_contains($o, 'class="vg-spalte tf-spalte"') && str_contains($o, 'id="tf-leiste-stand"') && str_contains($o, 'Anlage läuft nicht'), 'Vorgangsspalte und Live-Leiste');
check(!str_contains($o, 'href="/telefon/einstellungen"') && !str_contains($o, 'href="/telefon/anlage"'), 'Kein Knopf Einstellungen ohne Recht');
$o = aufruf($dir, '/telefon/', 'status');
check(str_contains($o, '<h1>Telefonanlage</h1>') && str_contains($o, 'href="/telefon/anlage"><svg') && str_contains($o, '</svg>Einstellungen</a>'), 'Ohne Anliegen-Recht: Zustand der Anlage, Einstellungen führt zum Zustand');
$o = aufruf($dir, '/telefon/anlage', 'status,nebenstellen');
check(str_contains($o, 'class="einst-nav"') && str_contains($o, 'href="/telefon/anlage" class="an" aria-current="page"><i class="einst-pkt rot"></i>Zustand der Anlage')
    && str_contains($o, 'href="/telefon/einstellungen?b=telefone" data-b="telefone"') && !str_contains($o, 'data-b="leitungen"') && !str_contains($o, 'tf-unter')
    && str_contains($o, 'href="/telefon/anlage" aria-current="page"><svg'), 'Bereichsleiste der Einstellungen: ohne Admin nur Telefone und Zustand, Anlage steht rot');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin');
check(str_contains($o, '<small class="einst-gruppe">Anschluss</small>') && str_contains($o, '<small class="einst-gruppe">Anliegen</small>') && str_contains($o, 'data-b="verzeichnis"')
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
check(str_contains(aufruf($dir, '/telefon/leiste', 'vorgaenge'), 'Anlage läuft nicht'), 'Live-Leiste einzeln');
check(str_contains(aufruf($dir, '/telefon/leiste', 'statistik'), '#CODE=403'), 'Live-Leiste nur mit Recht für die Anliegen');
// Der Zustand der Anlage wird einige Sekunden gemerkt (jede frische Auskunft startet mehrere Prozesse): Leiste und Startseite nehmen die
// gemeinsame Auskunft, die Seite „Zustand der Anlage“ nur eine fast frische, und eine Änderung an der Anlage verwirft sie.
$gemerkt = json_decode((string)file_get_contents("$dir/daten/status-zwischen.json"), true);
check(($gemerkt['status'] ?? null) === ['laeuft' => false] && (fileperms("$dir/daten/status-zwischen.json") & 0777) === 0600, 'Zustand gemerkt (auch unter open_basedir)');
$merken = fn(int $alter) => file_put_contents("$dir/daten/status-zwischen.json", json_encode(['zeit' => time() - $alter, 'status' => ['laeuft' => true, 'leitungen' => [], 'telefone' => [], 'gespraeche' => 3, 'wartend' => 2]]));
$merken(4);
$o = aufruf($dir, '/telefon/leiste', 'vorgaenge');
check(str_contains($o, '3 Gespräche') && str_contains($o, '2 in der Warteschlange'), 'Leiste nimmt die gemerkte Auskunft');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge'), '3 Gespräche'), 'Startseite nimmt die gemerkte Auskunft');
check(str_contains(aufruf($dir, '/telefon/anlage', 'status,nebenstellen'), 'läuft nicht'), 'Zustand der Anlage fragt fast frisch');
$merken(4);
aufruf($dir, '/telefon/anlage', '', 'admin', ['aktion' => 'kanaele-beenden', 'praxisherz-csrf' => $csrf]);
check(str_contains(aufruf($dir, '/telefon/leiste', 'vorgaenge'), 'Anlage läuft nicht'), 'Nach einer Änderung an der Anlage gilt die gemerkte Auskunft nicht mehr');
$py = 'import sys; from pathlib import Path; from zoneinfo import ZoneInfo; sys.path.insert(0, sys.argv[1]); from kienzlefon.crypto import TelepraxisEncryptor;'
    . ' TelepraxisEncryptor(Path(sys.argv[2]), Path(sys.argv[3]), ZoneInfo("Europe/Berlin")).write_payload({"typ": "termin", "id": "+4930123456", "telefon": "+4930123456",'
    . ' "vorname": "Max", "nachname": "Mustermann", "grund": "Impfung", "_kienzlefon": {"erstellt_am": "2026-11-26T09:14:00+01:00"}}, "20261126_091400_000001")';
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge');
check($rc === 0 && str_contains($o, 'Max Mustermann') && str_contains($o, 'Impfung') && str_contains($o, 'Neu<span class="n">1</span>') && str_contains($o, 'data-anzahl='), 'Anliegen auf der Seite');
check(str_contains($o, 'class="vg-zeile gruen aktiv"') && str_contains($o, 'href="/telefon/?bereich=neu&amp;id=20261126_091400_000001"'), 'Zeile links, erstes Anliegen gewählt');
check(str_contains(aufruf($dir, '/telefon/', 'vorgaenge'), 'Start<span class="zaehler">1</span></a>'), 'Zähler am Knopf Start');
check(str_contains(aufruf($dir, '/telefon/anrufe', 'anrufe'), 'Start<span class="zaehler">') === false, 'Ohne Recht kein Zähler');
check(str_contains(aufruf($dir, '/telefon/vorgaenge', 'sprachmenue', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']), '#CODE=403'), 'Erledigen ohne Recht');
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'Als erledigt markiert') && str_contains($o, 'Neu<span class="n">0</span>'), 'Erledigt');
check(str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge'), 'Max Mustermann'), 'Reiter Erledigt');
check(str_contains(aufruf($dir, '/telefon/sprachmenue', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']), 'fehlt das Recht'), 'Löschen nur auf der Startseite');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'In den Papierkorb gelegt') && !glob("$dir/daten/kienzlefon/vorgaenge/erledigt/*.enc"), 'In den Papierkorb');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=papierkorb', 'vorgaenge');
check(str_contains($o, 'Max Mustermann') && str_contains($o, 'Endgültig löschen') && str_contains($o, 'Wiederherstellen'), 'Reiter Papierkorb');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=papierkorb', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'endgültig gelöscht') && !glob("$dir/daten/kienzlefon/vorgaenge/papierkorb/*"), 'Endgültig gelöscht');
// Bearbeitung: übernehmen (angemeldeter Benutzer), dringend, Kommentar (verschlüsselt), Zähler-Abfrage.
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
check(json_decode(aufruf($dir, '/telefon/vorgaenge/anzahl', 'vorgaenge') ? strstr(aufruf($dir, '/telefon/vorgaenge/anzahl', 'vorgaenge'), "\n#CODE", true) : '', true)['neu'] === 1, 'Zähler-Abfrage');
check(str_contains(aufruf($dir, '/telefon/vorgaenge/anzahl', 'sprachmenue'), '#CODE=403'), 'Zähler nur mit Recht');
// Hinweise für Seitenleiste und Startseite der Basis: nur die Zahl, kein Inhalt des Anliegens.
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'vorgaenge'), "\n#CODE", true), true);
check(($hin['hinweise'][0] ?? []) === ['titel' => '1 neues Anliegen', 'text' => 'Vom Anrufbeantworter oder von der Homepage', 'marke' => 'neu', 'stufe' => 'warn', 'zahl' => 1, 'ton' => true, 'link' => '/telefon/'] && !str_contains(json_encode($hin), 'Mustermann'), 'Hinweis „neues Anliegen“: ' . json_encode($hin));
check(json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'sprachmenue'), "\n#CODE", true), true) === ['hinweise' => []], 'ohne das Recht „vorgaenge“ keine Hinweise');
check(str_contains(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', ['x' => '1']), '#CODE=405'), 'Hinweise nur lesend');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=neu', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-uebernehmen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001']);
check(str_contains($o, 'Übernommen') && str_contains($o, 'In Bearbeitung<span class="n">1</span>'), 'Übernommen');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge');
check(str_contains($o, 'In Bearbeitung von <strong>admin</strong>') && !str_contains($o, 'title="Übernehmen"') && str_contains($o, '>ich</span>'), 'Bearbeiter sichtbar, eigenes Anliegen ohne Übernehmen');
aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-dringend', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '1']);
$o = aufruf($dir, '/telefon/vorgaenge?bereich=bearbeitung', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-kommentar', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'text' => 'Rezept liegt am Empfang']);
check(str_contains($o, 'Kommentar gespeichert') && str_contains($o, 'Rezept liegt am Empfang') && str_contains($o, 'tf-dringend'), 'Kommentar und dringend');
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/20261126_091400_000001.kommentare"), 'Empfang'), 'Kommentar verschlüsselt');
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
check(str_contains($o, 'Antwort per SMS') && str_contains($o, 'bitte rufen Sie uns wegen Ihres Terminwunsches zurück'), 'SMS-Formular mit Vorlage');
$o = aufruf($dir, '/telefon/vorgaenge', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-sms', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '0170 1234567', 'text' => 'Bitte rufen Sie uns zurück.', 'erledigt' => '1']);
check(str_contains($o, 'SMS wird verschickt') && str_contains($o, 'als erledigt markiert') && count(glob("$dir/nachrichten/*.json") ?: []) === 1, 'SMS beauftragt und erledigt');
check(str_contains(aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge'), 'SMS wird verschickt …'), 'Stand an der Karte');
$o = aufruf($dir, '/telefon/vorgaenge?bereich=erledigt', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-sms', 'praxisherz-csrf' => $csrf, 'id' => '20261126_091400_000001', 'an' => '12345', 'text' => 'x']);
check(str_contains($o, 'Bitte eine gültige Handynummer'), 'Ungültige Nummer');
// Rufgruppen: eigenes Recht, Schalter in den Einstellungen; ohne laufendes Asterisk meldet die Seite „Steuerung startet“.
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'vorgaenge'), '#CODE=403'), 'Rufgruppen ohne Recht');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen'), 'noch nicht eingeschaltet'), 'Rufgruppen aus');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'sprachmenue-speichern', 'praxisherz-csrf' => $csrf, 'aktiv' => '1', 'tts' => 'piper', 'rufgruppen' => '1']);
check(str_contains($o, 'Gespeichert.') && str_contains((string)file_get_contents("$dir/daten/asterisk/etc/manager_kienzlefon_control.conf"), '[kienzlefon-control]'), 'Rufgruppen eingeschaltet');
$o = aufruf($dir, '/telefon/rufgruppen', 'rufgruppen');
check(str_contains($o, 'Steuerung startet') && str_contains($o, 'name="aktion" value="rufgruppe-schalten"') && str_contains($o, 'ROT') && !str_contains($o, 'Standards speichern'), 'Rufgruppen-Seite für MFA');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', '', 'admin'), 'Standards speichern'), 'Standards für Admins');
check(str_contains(aufruf($dir, '/telefon/', 'rufgruppen'), '/telefon/rufgruppen"><svg'), 'Knopf Rufgruppen');
$o = aufruf($dir, '/telefon/rufgruppen', 'rufgruppen', 'benutzer', ['aktion' => 'rufgruppe-schalten', 'praxisherz-csrf' => $csrf, 'gruppe' => 'normal', 'nummer' => '202', 'an' => '0', 'revision' => 'r1:x:1']);
check(str_contains($o, 'class="error"'), 'Schalten ohne Anlage meldet Fehler');
check(str_contains(aufruf($dir, '/telefon/rufgruppen', 'rufgruppen', 'benutzer', ['aktion' => 'rufgruppen-speichern', 'praxisherz-csrf' => $csrf]), 'nur Admins'), 'Standards nur Admin');
// Klingeln gleichzeitig oder nacheinander (Wunsch des Nutzers 14.12.2026): nur Admin, Reihenfolge und Sekunden aus der Liste.
$o = aufruf($dir, '/telefon/rufgruppen', '', 'admin');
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
$o = aufruf($dir, '/telefon/rufgruppen', '', 'admin');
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
aufruf($dir, '/telefon/vorgaenge?bereich=papierkorb', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-loeschen', 'praxisherz-csrf' => $csrf, 'id' => '20261126_111500_000004']);
clearstatcache();
check(!is_dir("$dir/daten/kienzlefon/spool/ready/20261126_111500_000004"), 'Endgültig gelöscht samt Aufnahmen');
// Startseite Entwurf B: Live-Spalte rechts, kein Knopf „Anrufe“, Statistik als eigener Knopf, nächste Schritte als Reiter
$o = aufruf($dir, '/telefon/', 'vorgaenge,anrufe,waehlen,statistik');
check(str_contains($o, 'class="tf-arbeit tf-drei"') && str_contains($o, '<aside class="tf-seite"') && str_contains($o, 'data-quelle="/telefon/anrufe/stand?ziel=start"') && str_contains($o, 'Mein Telefon auswählen')
    && str_contains($o, 'id="tf-leiste-stand"'), 'Startseite mit Live-Spalte');
check(!str_contains($o, '/telefon/anrufe"><svg') && str_contains($o, '/telefon/statistik"><svg'), 'Kopf: Statistik statt Anrufe');
check(!str_contains(aufruf($dir, '/telefon/', 'vorgaenge'), 'id="tf-anrufe-live"'), 'Live-Teil nur mit Recht „anrufe“');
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
check(str_contains($o, 'aria-label="Nummer" value="+4930123456"') && str_contains(aufruf($dir, '/telefon/?waehlen=%22%3E%3Cb%3E', 'vorgaenge,anrufe,waehlen'), 'aria-label="Nummer" value=""'), 'Wählfeld vorbelegt');
check(str_contains(aufruf($dir, '/telefon/anrufe', 'vorgaenge'), '#CODE=403'), 'Anrufe ohne Recht');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen');
check(str_contains($o, 'Mein Telefon') && str_contains($o, 'keine Verbindung') && str_contains($o, 'data-quelle="/telefon/anrufe/stand"') && str_contains($o, 'Nummer wählen'), 'Anrufe-Seite');
check(str_contains(aufruf($dir, '/telefon/anrufe/stand', 'anrufe'), 'keine Verbindung') && str_contains(aufruf($dir, '/telefon/anrufe/stand', 'waehlen'), '#CODE=403'), 'Live-Teil nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/', 'anrufe'), '/telefon/anrufe"><svg'), 'Knopf Anrufe');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen', 'benutzer', ['aktion' => 'anrufen', 'praxisherz-csrf' => $csrf, 'nummer' => '0301234567']);
check(str_contains($o, 'zuerst oben „Mein Telefon“'), 'Wählen ohne eigenes Telefon');
$tel = json_decode((string)file_get_contents("$dir/daten/anlage.json"), true)['nebenstellen'][0]['nummer'];
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen', 'benutzer', ['aktion' => 'mein-telefon', 'praxisherz-csrf' => $csrf, 'nummer' => $tel]);
check(str_contains($o, 'Beim Wählen klingelt zuerst dieses Telefon') && str_contains($o, 'value="' . $tel . '" selected'), 'Mein Telefon gespeichert');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,waehlen', 'benutzer', ['aktion' => 'anrufen', 'praxisherz-csrf' => $csrf, 'nummer' => '0301234567']);
check(str_contains($o, 'class="error"'), 'Wählen ohne Anlage meldet Fehler');
check(str_contains(aufruf($dir, '/telefon/anrufe', 'anrufe', 'benutzer', ['aktion' => 'anrufen', 'praxisherz-csrf' => $csrf, 'nummer' => '0301234567']), 'fehlt das Recht'), 'Wählen nur mit Recht');
// T2med-Telefonverzeichnis, Statistik
$o = aufruf($dir, '/telefon/patienten/suche?q=muster', 'patienten');
check(str_contains($o, '"verzeichnis":false') && str_contains($o, '"treffer":[]'), 'Suche ohne Verzeichnis');
check(str_contains(aufruf($dir, '/telefon/patienten/suche?q=muster', 'anrufe'), '#CODE=403'), 'Suche braucht Recht patienten');
check(str_contains(aufruf($dir, '/telefon/patienten/wahl?q=muster', 'patienten'), '"treffer":[]') && str_contains(aufruf($dir, '/telefon/patienten/wahl?q=muster', 'anrufe'), '#CODE=403'), 'Patientenwahl braucht Recht patienten');
$o = aufruf($dir, '/telefon/anrufe', 'anrufe,patienten,statistik');
check(str_contains($o, 'id="tf-suche"') && str_contains($o, '/telefon/statistik') && str_contains($o, 'tf-leiste'), 'Suchfeld oben, Reiter Statistik, Leiste');
check(!str_contains(aufruf($dir, '/telefon/anrufe', 'anrufe'), 'id="tf-suche"'), 'kein Suchfeld ohne Recht');
check(str_contains(aufruf($dir, '/telefon/statistik', 'statistik'), 'Noch keine Anrufe') && str_contains(aufruf($dir, '/telefon/statistik', 'anrufe'), '#CODE=403'), 'Statistik-Seite und Recht');
// Antworttexte (Einstellungen) mit dem Recht „vorgaenge“
$o = aufruf($dir, '/telefon/antworttexte', 'vorgaenge');
check(str_contains($o, 'Antworttexte für SMS') && str_contains($o, '#CODE=200') && str_contains(aufruf($dir, '/telefon/antworttexte', 'statistik'), '#CODE=403'), 'Seite Antworttexte und Recht');
$o = aufruf($dir, '/telefon/sms', 'vorgaenge');
check(str_contains($o, 'SMS an Patienten') && str_contains($o, '#CODE=200') && str_contains(aufruf($dir, '/telefon/sms', 'statistik'), '#CODE=403'), 'Seite SMS und Recht: ' . substr($o, -300));
check(!str_contains($o, 'id="tf-sms-wahl"') && str_contains(aufruf($dir, '/telefon/sms', 'vorgaenge,patienten'), 'id="tf-sms-wahl" class="tf-sms-wahl" data-nr=""'), 'SMS: Patientenwahl nur mit Recht patienten');
check(str_contains(aufruf($dir, '/telefon/sms?nr=4711', 'vorgaenge,patienten'), 'data-nr="4711"'), 'SMS: gewählte Patientennummer bleibt (Verzeichnis leer ⇒ keine Nummern)');
$o = aufruf($dir, '/telefon/antworttexte', 'vorgaenge', 'benutzer', ['aktion' => 'antworttexte-speichern', 'praxisherz-csrf' => $csrf, 'kuerzel' => 'TEL', 'id' => [''], 'titel' => ['Neu'], 'art' => ['rezept'], 'text' => ['{{anrede}}, fertig.']]);
check(str_contains($o, 'Antworttexte gespeichert.') && str_contains((string)file_get_contents("$dir/daten/antworttexte.json"), 'fertig'), 'Antworttexte speichern: ' . substr($o, -300));
$o = aufruf($dir, '/telefon/einstellungen?b=verzeichnis', '', 'admin');
check(str_contains($o, 'Patienten aus T2med (Telefonverzeichnis)') && !str_contains($o, 'praxisherz-telefonverzeichnis') && !str_contains($o, 'praxisherz://'), 'Einstellungen Telefonverzeichnis ohne früheren Aufruf');
check(str_contains($o, 'nicht vorgesehen') && str_contains($o, 'CSV-Liste'), 'Hinweis: nur CSV-Liste, kein Abgleich mit T2med');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'verzeichnis-speichern', 'praxisherz-csrf' => str_repeat('a', 32), 'ortsvorwahl' => '030', 'anrufername' => '1']);
check(str_contains($o, 'Gespeichert') && str_contains((string)file_get_contents("$dir/daten/t2med/einstellungen.json"), '"030"'), 'Ortsvorwahl speichern');
check(str_contains((string)file_get_contents("$dir/daten/t2med/einstellungen.json"), '"anrufakte":false') && str_contains(aufruf($dir, '/telefon/einstellungen?b=verzeichnis', '', 'admin'), 'name="anrufakte"'), 'Akte am PC anbieten: Schalter');
check(str_contains(aufruf($dir, '/telefon/einstellungen', 'patienten', 'benutzer', ['aktion' => 'verzeichnis-loeschen', 'praxisherz-csrf' => str_repeat('a', 32)]), '#CODE=403') && str_contains(aufruf($dir, '/telefon/einstellungen', 'nebenstellen', 'benutzer', ['aktion' => 'verzeichnis-loeschen', 'praxisherz-csrf' => str_repeat('a', 32)]), 'nur Admins'), 'Verzeichnis löschen nur Admin');
// Statistik und Telefonverzeichnis mit vorhandenen Datenbanken (nur lesend geöffnet, unter open_basedir)
mkdir("$dir/daten/statistik", 0700, true);
$st = new PDO("sqlite:$dir/daten/statistik/statistik.sqlite");
$st->exec('CREATE TABLE anrufe (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, stunde INTEGER NOT NULL, wochentag INTEGER NOT NULL);
    CREATE TABLE routen (id TEXT NOT NULL, route TEXT NOT NULL, PRIMARY KEY (id, route));
    CREATE TABLE warten (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, ergebnis TEXT NOT NULL, sekunden INTEGER NOT NULL);');
$st->prepare('INSERT INTO anrufe VALUES (?, ?, ?, ?, ?)')->execute(['c1', time(), date('Y-m-d'), 9, 1]);
$st = null;
@mkdir("$dir/daten/t2med", 0700, true);
$vz = new PDO("sqlite:$dir/daten/t2med/patienten.sqlite");
$vz->exec('CREATE TABLE patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL, geburt TEXT NOT NULL, suchname TEXT NOT NULL);
    CREATE TABLE telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL); CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT NOT NULL);');
$vz = null;
$o = aufruf($dir, '/telefon/statistik', 'statistik');
check(str_contains($o, '#CODE=200') && !str_contains($o, 'nicht erreichbar'), 'Statistik mit Datenbank unter open_basedir');
$o = aufruf($dir, '/telefon/einstellungen?b=verzeichnis', '', 'admin');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Telefonverzeichnis'), 'Einstellungen mit Verzeichnis unter open_basedir');
// Rücksprache mit dem Arzt und Patient in T2med (Startseite, Entwurf A)
$vz = new PDO("sqlite:$dir/daten/t2med/patienten.sqlite");
$vz->exec("INSERT INTO patienten (rid, id, nummer, vorname, nachname, geburt, suchname) VALUES (1, 'p1', '4711', 'Max', 'Mustermann', '1970-01-01', 'max mustermann'), (2, 'p2', '4712', 'Maria', 'Mustermann', '1975-03-12', 'maria mustermann');
    INSERT INTO telefone (rid, original, schluessel) VALUES (1, '030 123456', '4930123456'), (2, '030 123456', '4930123456'); INSERT INTO meta VALUES ('anzahl', '2'), ('stand', '1');");
$vz = null;
foreach (glob("$dir/daten/kienzlefon/vorgaenge/{,erledigt/,papierkorb/}*", GLOB_BRACE) ?: [] as $f) if (is_file($f)) unlink($f);
exec(implode(' ', array_map('escapeshellarg', ['python3', '-c', $py, dirname(__DIR__) . '/kienzlefon', "$dir/daten/kienzlefon/telepraxis-public.pem", "$dir/daten/kienzlefon/vorgaenge"])), $aus, $rc);
$personen = ['PRAXISHERZ_PERSONEN' => rawurlencode(json_encode([['l' => 'admin', 'n' => 'Clara Beispiel', 'r' => ['vorgaenge']], ['l' => 'drbeispiel', 'n' => 'Dr. med. Erika Beispiel', 'r' => ['ruecksprache']],
    ['l' => 'mfa2', 'n' => 'Anja Muster', 'r' => ['vorgaenge']]]))];
$arzt = ['PRAXISHERZ_BENUTZER' => 'drbeispiel'] + $personen;
$id = '20261126_091400_000001';
$o = aufruf($dir, '/telefon/', 'vorgaenge,patienten', 'benutzer', [], 0, $personen);
check($rc === 0 && str_contains($o, 'Rücksprache mit Arzt') && str_contains($o, '<option value="drbeispiel" selected>Dr. med. Erika Beispiel</option>') && !str_contains($o, 'value="mfa2"'), 'Rücksprache: nur Ärzte zur Wahl');
check(str_contains($o, 'class="tf-patient"') && str_contains($o, 'Max Mustermann') && str_contains($o, 'data-pk-nummer="4711"') && str_contains($o, 'pk-marke pk-akte neutral buch') && !str_contains($o, 'Maria Mustermann') && str_contains($o, 'Telefonnummer, Name'), 'Patient über Nummer und Name eindeutig');
check(!str_contains(aufruf($dir, '/telefon/', 'vorgaenge', 'benutzer', [], 0, $personen), 'class="tf-patient"'), 'Patientenkasten nur mit Recht patienten');
$o = aufruf($dir, '/telefon/', 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-ruecksprache', 'praxisherz-csrf' => $csrf, 'id' => $id, 'an' => 'mfa2', 'frage' => 'x'], 0, $personen);
check(str_contains($o, 'Bitte auswählen, an wen'), 'Rücksprache nur an Ärzte');
$o = aufruf($dir, '/telefon/?bereich=neu&id=' . $id, 'vorgaenge', 'benutzer', ['aktion' => 'vorgang-ruecksprache', 'praxisherz-csrf' => $csrf, 'id' => $id, 'an' => 'drbeispiel', 'frage' => 'Impfung ohne Termin möglich?'], 0, $personen);
check(str_contains($o, 'Zur Rücksprache an Dr. med. Erika Beispiel geschickt') && str_contains($o, 'Rücksprache<span class="n">1</span>'), 'Zur Rücksprache geschickt');
$roh = (string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$id.stand.json") . (string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$id.kommentare");
check(!str_contains($roh, 'Impfung') && str_contains($roh, '"ruecksprache"'), 'Frage nur verschlüsselt');
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'ruecksprache', 'benutzer', [], 0, $arzt), "\n#CODE", true), true);
check(($hin['hinweise'][0]['titel'] ?? '') === '1 Anliegen zur Rücksprache' && count($hin['hinweise']) === 1, 'Hinweis für den Arzt: ' . json_encode($hin));
$o = aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', [], 0, $arzt);
check(str_contains($o, 'Impfung ohne Termin möglich?') && str_contains($o, 'Zurück zur Bearbeitung') && !str_contains($o, '>Erledigt</button>') && !str_contains($o, '?bereich=neu"')
    && str_contains($o, 'Start<span class="zaehler">1</span>'), 'Arzt sieht nur die Rücksprache');
check(str_contains(aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-erledigt', 'praxisherz-csrf' => $csrf, 'id' => $id], 0, $arzt), 'fehlt das Recht'), 'Arzt erledigt nicht selbst');
$o = aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-zurueck', 'praxisherz-csrf' => $csrf, 'id' => $id, 'antwort' => 'Ja, gern vormittags'], 0, $arzt);
check(str_contains($o, 'Zurück zur Bearbeitung an admin.') && str_contains($o, 'Keine Anliegen zur Rücksprache'), 'Zurückgeschickt');
check(str_contains(aufruf($dir, '/telefon/', 'ruecksprache', 'benutzer', ['aktion' => 'vorgang-zurueck', 'praxisherz-csrf' => $csrf, 'id' => $id, 'antwort' => 'x'], 0, $arzt), 'fehlt das Recht'), 'Nur Anliegen zur Rücksprache');
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', [], 0, $personen), "\n#CODE", true), true);
check(($hin['hinweise'][0]['titel'] ?? '') === '1 Antwort auf eine Rücksprache', 'Hinweis „Antwort“ für die fragende Person');
$o = aufruf($dir, '/telefon/?bereich=bearbeitung', 'vorgaenge', 'benutzer', [], 0, $personen);
check(str_contains($o, '<strong>Antwort: </strong>Ja, gern vormittags') && str_contains($o, 'zurück zur Bearbeitung') && str_contains($o, '<strong>Rücksprache: </strong>Impfung ohne Termin'), 'Frage und Antwort in den Kommentaren');
$hin = json_decode((string)strstr(aufruf($dir, '/telefon/hinweise', 'vorgaenge', 'benutzer', [], 0, $personen), "\n#CODE", true), true);
check($hin === ['hinweise' => []], 'Antwort gesehen');
// Telefonbuch: feste Nummern, Patienten, Liste aus T2med einlesen
$o = aufruf($dir, '/telefon/telefonbuch', 'patienten');
check(str_contains($o, '#CODE=200') && str_contains($o, 'Feste Nummern<span class="n">0</span>') && str_contains($o, 'Patienten<span class="n">2</span>') && !str_contains($o, 'buch-speichern') && !str_contains($o, 'neu=1'), 'Telefonbuch lesen ohne Bearbeiten');
check(str_contains(aufruf($dir, '/telefon/telefonbuch', 'statistik'), '#CODE=403'), 'Telefonbuch braucht ein Recht');
check(str_contains(aufruf($dir, '/telefon/telefonbuch', 'patienten', 'benutzer', ['aktion' => 'buch-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'fest', 'name' => 'Apotheke am Markt', 'tel' => ['030 1234590']]), 'fehlt das Recht'), 'Bearbeiten nur mit Recht');
$o = aufruf($dir, '/telefon/telefonbuch?neu=1', 'telefonbuch');
check(str_contains($o, 'Neue feste Nummer') && str_contains($o, 'name="tel[]"'), 'Formular für eine feste Nummer');
$o = aufruf($dir, '/telefon/telefonbuch', 'telefonbuch', 'benutzer', ['aktion' => 'buch-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'fest', 'rid' => '0', 'name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'tel' => ['030 1234590', ''], 'tel_art' => ['', '']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'value="Apotheke am Markt"') && str_contains($o, 'Feste Nummern<span class="n">1</span>') && str_contains($o, 'data-loeschen'), 'feste Nummer gespeichert und gezeigt');
$o = aufruf($dir, '/telefon/telefonbuch', 'telefonbuch', 'benutzer', ['aktion' => 'buch-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'fest', 'rid' => '0', 'name' => 'Ohne Nummer']);
check(str_contains($o, 'mindestens eine Telefonnummer'), 'Fehler wird gemeldet');
$o = aufruf($dir, '/telefon/patienten/suche?q=apotheke', 'patienten');
check(str_contains($o, '"name":"Apotheke am Markt"') && str_contains($o, '"gruppe":"Apotheke"') && str_contains($o, '"nummer":""'), 'Suchfeld oben findet feste Nummern (ohne „Akte“)');
$o = aufruf($dir, '/telefon/telefonbuch?art=patient&q=maria', 'patienten');
check(str_contains($o, 'Mustermann, Maria') && !str_contains($o, 'Mustermann, Max'), 'Patienten suchen');
$o = aufruf($dir, '/telefon/telefonbuch?art=patient&id=1', 'telefonbuch,patienten');
check(str_contains($o, 'value="Mustermann"') && str_contains($o, 'readonly') && str_contains($o, 'data-akte="4711"') && str_contains($o, 'T2med'), 'Patient aus T2med: Patientennummer fest, Akte-Knopf');
$o = aufruf($dir, '/telefon/telefonbuch', 'telefonbuch', 'benutzer', ['aktion' => 'buch-speichern', 'praxisherz-csrf' => $csrf, 'art' => 'patient', 'rid' => '1', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'tel' => ['030 123456', '0170 1234567'], 'tel_art' => ['', 'Mobil']]);
check(str_contains($o, 'Gespeichert.') && str_contains($o, 'hier von Hand geändert') && str_contains($o, 'value="0170 1234567"'), 'Patient von Hand geändert');
// Hochladen: Recht und Sitzung; der Körper ist auf der Kommandozeile leer und wird als falsche Datei abgelehnt.
check(str_contains(aufruf($dir, '/telefon/telefonbuch/einlesen', 'patienten', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=403'), 'Einlesen nur mit Recht');
check(str_contains(aufruf($dir, '/telefon/telefonbuch/einlesen', 'telefonbuch', 'benutzer', ['x' => '1']), 'Sitzung abgelaufen'), 'Einlesen nur mit Sitzungsmarke');
$o = aufruf($dir, '/telefon/telefonbuch/einlesen', 'telefonbuch', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]);
check(str_contains($o, '#CODE=422') && str_contains($o, 'Die Datei ist leer'), 'leere Datei abgelehnt: ' . $o);
$o = aufruf($dir, '/telefon/telefonbuch/einlesen/lesen', 'telefonbuch', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]);
check(str_contains($o, '#CODE=422') && str_contains($o, 'keine Liste'), 'Lesen ohne hochgeladene Liste: ' . $o);
check(str_contains(aufruf($dir, '/telefon/telefonbuch/einlesen/lesen', 'patienten', 'benutzer', ['x' => '1'], 0, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf]), '#CODE=403'), 'Lesen nur mit Recht');
$o = aufruf($dir, '/telefon/telefonbuch?art=patient&einlesen=1', 'telefonbuch');
check(str_contains($o, 'id="tb-ablage"') && str_contains($o, 'data-ziel="/telefon/telefonbuch/einlesen"') && str_contains($o, 'id="tb-balken"') && str_contains($o, 'data-teil="'), 'Karte zum Einlesen mit Ablagefläche und Fortschrittsbalken');
check((bool)preg_match('#/telefon/assets/app\.js\?v=[0-9a-f]{8}"#', $o), 'Skript mit Prüfsumme in der Adresse (kein altes Skript aus dem Browser-Speicher)');
// Die Liste kommt im Browser in Teilen (Körper roh); hier legt sie ein eigener Prozess über dieselbe Funktion ab.
$liste = "\xEF\xBB\xBFPatientennummer;Vorname;Nachname;Geburtsdatum;\"Telefon (Privat)\";\"Telefon (Mobil)\"\n4711;Max;Mustermann;\"01.01.1970\";\"030 123456\";\"0170 7654321\"\n4713;Erika;Musterfrau;\"03.09.1978\";;\"0171 1234568\"\n";
$code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; PraxisherzTelefon\\Anlage::$data = ' . var_export("$dir/daten", true)
    . '; echo PraxisherzTelefon\\Verzeichnis::importAblegen(' . var_export($liste, true) . ');';
check(trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code))) === '2', 'Liste abgelegt');
$o = aufruf($dir, '/telefon/telefonbuch?art=patient', 'patienten');
check(!str_contains($o, 'import-anwenden'), 'Vergleich nur mit Recht');
$o = aufruf($dir, '/telefon/telefonbuch?art=patient&pruefen=1', 'telefonbuch');
check(str_contains($o, 'import-anwenden') && str_contains($o, 'value="beide"') && str_contains($o, '0170 7654321') && str_contains($o, 'name="fehlende"') && str_contains($o, 'Noch ist nichts geändert'), 'Vergleich mit Wahl für abweichende und fehlende');
$o = aufruf($dir, '/telefon/telefonbuch', 'telefonbuch', 'benutzer', ['aktion' => 'import-anwenden', 'praxisherz-csrf' => $csrf, 'art' => 'patient', 'wahl' => 'beide']);
check(str_contains($o, 'Liste eingelesen: 1 neu, 0 aus T2med geändert, 1 abweichende zusammengeführt, 1 fehlende behalten.') && !is_file("$dir/daten/t2med/import.json"), 'eingelesen: ' . substr((string)strstr($o, 'Liste eingelesen'), 0, 160));
$o = aufruf($dir, '/telefon/telefonbuch?art=patient&id=1', 'telefonbuch');
check(str_contains($o, 'value="0170 7654321"') && str_contains($o, 'value="0170 1234567"'), 'zusammengeführt: beide Nummern');
$o = aufruf($dir, '/telefon/telefonbuch', 'telefonbuch', 'benutzer', ['aktion' => 'buch-loeschen', 'praxisherz-csrf' => $csrf, 'art' => 'patient', 'rid' => '2']);
check(str_contains($o, 'Eintrag gelöscht.') && !str_contains($o, 'Mustermann, Maria'), 'Eintrag gelöscht');
$o = aufruf($dir, '/telefon/einstellungen', '', 'admin', ['aktion' => 'verzeichnis-loeschen', 'praxisherz-csrf' => $csrf]);
check(str_contains($o, 'Feste Nummern sind geblieben'), 'Patienten löschen');
check(str_contains(aufruf($dir, '/telefon/telefonbuch', 'patienten'), 'Feste Nummern<span class="n">1</span>'), 'feste Nummer bleibt');
echo "seiten.php (telefon): alles in Ordnung\n";
