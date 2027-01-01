<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/hp-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ und „#ORT=…“ am Ende. */
function aufruf(string $dir, string $uri, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = []): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/homepage', 'PRAXISHERZ_BENUTZER' => 'anna',
        'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org',
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))] + $kopf;
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . ';'
        . ' $GLOBALS["hp_test_modul"] = new PraxisherzModul("homepage", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["hp_weiter"] ?? ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_HOMEPAGE_KALENDER' => is_dir("$dir/austausch") ? "$dir/austausch" : '', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'error_log=' . $dir . '/fehler.log', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/homepage.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function ort(string $o): string { return preg_match('/#ORT=(.*)$/', $o, $m) ? $m[1] : ''; }

// Zugang und Rechte
check(str_contains(aufruf($dir, '/homepage/', ''), '#CODE=403'), 'ohne Recht kein Zugang');
$o = aufruf($dir, '/homepage/', 'mitteilungen');
check(str_contains($o, '#CODE=200') && str_contains($o, '<aside class="side">') && str_contains($o, 'Neue Mitteilung') && str_contains($o, 'details class="card hp-neu" id="neu" open')
    && str_contains($o, 'Homepage noch nicht verbunden') && !str_contains($o, 'Einstellungen</a>'), 'Startseite im Rahmen, Neu offen ohne Mitteilungen, ohne Einrichtung');
check(str_contains($o, 'trägt man unter <a href="/verwaltung/zeiten">Praxis → Öffnungszeiten</a> ein') && !str_contains($o, 'value="vertretung"') && !str_contains($o, 'Vertretungspraxen</a>')
    && str_contains($o, 'id="hp-vorschau"') && str_contains($o, "script-src 'self'") === false, 'Praxishinweis, Vorschau');
check(str_contains(aufruf($dir, '/homepage/einrichtung', 'mitteilungen'), '#CODE=403') && str_contains(aufruf($dir, '/homepage/plugin.zip', 'mitteilungen'), '#CODE=403'), 'Einrichtung und Plugin nur Admin');
check(str_contains(aufruf($dir, '/homepage/gibtsnicht', 'mitteilungen'), '#CODE=404'), 'unbekannte Seite');
check(str_contains(aufruf($dir, '/homepage/assets/homepage.css', 'mitteilungen'), '.hp-zwei') && str_contains(aufruf($dir, '/homepage/assets/..%2fsrc%2fSpeicher.php', 'mitteilungen'), '#CODE=404'), 'Dateien');

// Vertretungspraxen gibt es nur in der Basis (Praxis → Öffnungszeiten); die eigene Seite ist weg
check(str_contains(aufruf($dir, '/homepage/praxen', 'mitteilungen'), '#CODE=404'), 'keine eigene Praxenliste mehr');
$ids = ['aaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbbb'];
$PRAXEN = [['id' => $ids[0], 'name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789', 'zusatz' => ''],
    ['id' => $ids[1], 'name' => 'Hausarztpraxis Max Mustermann', 'strasse' => '', 'ort' => '', 'telefon' => '01234 98765', 'zusatz' => '']];

// Mitteilung „Freier Text“ (Vertretung gibt es hier nicht mehr)
check(str_contains(ort(aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'anlegen', 'id' => '0', 'art' => 'vertretung', 'titel' => 'X', 'orte' => ['leiste'], 'praxisherz-csrf' => $csrf])), 'fehler='), 'Vertretung abgelehnt');
$neu = ['aktion' => 'anlegen', 'id' => '0', 'art' => 'frei', 'titel' => 'Urlaubsvertretung', 'von' => date('Y-m-d'),
    'bis' => date('Y-m-d', strtotime('+10 days')), 'orte' => ['leiste', 'kasten'], 'sofort' => '1', 'text' => '', 'praxisherz-csrf' => $csrf];
check(str_contains(aufruf($dir, '/homepage/', '', 'mitarbeiter', $neu), '#CODE=403'), 'Mitteilung nur mit Recht');
$o = aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', $neu);
$m = db($dir)->query('SELECT * FROM mitteilungen')->fetch();
check(str_contains(ort($o), 'ok=angelegt') && str_ends_with(ort($o), '#m' . $m['id']) && (int)$m['aktiv'] === 1 && $m['praxen'] === '[]', 'angelegt');
$o = aufruf($dir, '/homepage/?ok=angelegt', 'mitteilungen');
check(str_contains($o, 'Mitteilung angelegt.') && str_contains($o, 'Jetzt auf der Homepage') && str_contains($o, 'class="schalter an"') && str_contains($o, 'Urlaubsvertretung'), 'Zeile mit Schalter');
check(str_contains($o, 'class="hp-v-leiste hp-f-grau"') && str_contains($o, 'Willkommen in der Praxis Dr. med. Erika Beispiel'), 'Vorschau mit Leiste');
check(str_contains($o, 'Noch nicht übertragen') === false && str_contains($o, 'Homepage noch nicht verbunden'), 'ohne Verbindung nur vorgemerkt');
// Fehler beim Speichern bleibt an der Zeile
$o = aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'speichern', 'id' => $m['id'], 'art' => 'vertretung', 'praxen' => [], 'orte' => ['leiste'], 'praxisherz-csrf' => $csrf]);
check(str_contains(ort($o), '?id=' . $m['id']) && str_contains(ort($o), 'fehler=') && str_ends_with(ort($o), '#m' . $m['id']), 'Fehler zurück zur Zeile: ' . ort($o));
check(str_contains(aufruf($dir, '/homepage/?id=' . $m['id'], 'mitteilungen'), 'id="m' . $m['id'] . '" data-id="' . $m['id'] . '" open'), 'Zeile offen');
// Ausschalten und wieder einschalten
aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'schalten', 'id' => $m['id'], 'an' => '0', 'praxisherz-csrf' => $csrf]);
$o = aufruf($dir, '/homepage/', 'mitteilungen');
check((int)db($dir)->query('SELECT aktiv FROM mitteilungen')->fetchColumn() === 0 && str_contains($o, 'Gerade erscheint keine Mitteilung') && str_contains($o, '<span class="tag">aus</span>'), 'ausgeschaltet');
aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'schalten', 'id' => $m['id'], 'an' => '1', 'praxisherz-csrf' => $csrf]);
check((int)db($dir)->query('SELECT aktiv FROM mitteilungen')->fetchColumn() === 1, 'eingeschaltet');

// Vorschau beim Tippen (noch nicht gespeichert)
$vor = static fn(array $post, array $kopf = ['HTTP_X_PRAXISHERZ_CSRF' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb']) => aufruf($dir, '/homepage/vorschau', 'mitteilungen', 'mitarbeiter', $post, $kopf);
$o = $vor(['art' => 'impfstoff', 'titel' => 'Grippeimpfstoff <b>da</b>', 'orte' => ['fenster'], 'farbe' => 'rot', 'symbol' => 'spritze', 'id' => '0', 'datum' => date('Y-m-d')]);
check(str_contains($o, 'hp-v-fenster hp-f-rot hp-v-bearbeitet') && str_contains($o, 'Grippeimpfstoff &lt;b&gt;da&lt;/b&gt;') && str_contains($o, 'Urlaubsvertretung'), 'Vorschau mit ungespeicherter Mitteilung, maskiert');
check(db($dir)->query('SELECT COUNT(*) FROM mitteilungen')->fetchColumn() === 1, 'Vorschau speichert nichts');
$o = $vor(['datum' => date('Y-m-d', strtotime('+30 days'))]);
check(str_contains($o, 'erscheint keine Mitteilung'), 'Vorschau an einem späteren Tag');
check(str_contains($vor(['datum' => '2026-01-01'], []), '#CODE=403'), 'Vorschau ohne CSRF');
check(str_contains(aufruf($dir, '/homepage/vorschau', 'mitteilungen'), '#CODE=405'), 'Vorschau nur POST');

// Löschen
aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'loeschen', 'id' => $m['id'], 'praxisherz-csrf' => $csrf]);
check((int)db($dir)->query('SELECT COUNT(*) FROM mitteilungen')->fetchColumn() === 0, 'gelöscht');

// Einrichtung (Admin)
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'class="hp-voraus"') && str_contains($o, 'id="google" data-symbol="arztpraxis"'), 'fehlende Voraussetzung ist kein Fehler; Google-Beiträge mit eigenem Symbol');
check(str_contains($o, 'Plugin herunterladen') && str_contains($o, 'Version 0.') && str_contains($o, 'Einstellungen</a>') && str_contains($o, 'type="password"'), 'Einrichtungsseite');
$o = aufruf($dir, '/homepage/', 'mitteilungen');
check(!str_contains($o, 'Kurzcode-Stelle') && !str_contains($o, '(optional)') && str_contains($o, '(freiwillig)') && preg_match('~title="Dort, wo in WordPress der Kurzcode[^"]*"><input[^>]*value="kurzcode"[^>]*>Eigene Stelle auf der Homepage~', $o) === 1, 'Orte und freiwillige Felder in Alltagssprache');
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'einrichten', 'url' => 'http://example.org', 'schluessel' => str_repeat('a', 64), 'praxisherz-csrf' => $csrf]);
check(str_ends_with(ort($o), '#verbindung'), 'Fehler am selben Teil');
check(str_contains(ort($o), 'fehler=') && db($dir)->query("SELECT COUNT(*) FROM einstellungen WHERE name = 'url'")->fetchColumn() == 0, 'nur https');
// 127.0.0.1:9 (Discard) ist nicht erreichbar: gespeichert, Übertragung schlägt fehl und wird gemeldet.
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'einrichten', 'url' => 'http://127.0.0.1:9', 'schluessel' => str_repeat('a', 64), 'praxisherz-csrf' => $csrf]);
check(str_contains(ort($o), 'fehler=') && str_contains(urldecode(ort($o)), 'nicht erreichbar'), 'Übertragung gemeldet: ' . urldecode(ort($o)));
$s = db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'schluessel'")->fetchColumn();
check(str_starts_with($s, 'v1:') && !str_contains($s, str_repeat('a', 64)), 'Schlüssel verschlüsselt');
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'Übertragung fehlgeschlagen') && str_contains($o, 'gespeichert – leer lassen') && !str_contains($o, str_repeat('a', 64)) && str_contains($o, 'Verbindung trennen'), 'Schlüssel nicht wieder angezeigt');
check(str_contains(aufruf($dir, '/homepage/', 'mitteilungen'), 'Erneut übertragen'), 'Knopf zum erneuten Übertragen');
// Fremder Schlüssel auf der Homepage: rot für Admins, bis jemand die Meldung schließt
check(!str_contains(aufruf($dir, '/homepage/einrichtung', '', 'admin'), 'Fremder Schlüssel'), 'ohne Befund keine Karte');
db($dir)->prepare("INSERT INTO einstellungen (name, wert) VALUES ('schluessel_fremd', ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert")->execute([json_encode(['zeit' => time(), 'seit' => time() - 600, 'was' => ['anfrage', 'bewerbung']])]);
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'Sicherheit: fremder Schlüssel auf der Homepage') && str_contains($o, 'für die Online-Anfrage und Bewerbungen, der nicht') && str_contains($o, 'value="schluessel-gesehen"'), 'Karte mit Knopf');
check(str_contains(aufruf($dir, '/homepage/hinweise', '', 'admin'), 'fremder Schlüssel') && !str_contains(aufruf($dir, '/homepage/hinweise', 'mitteilungen'), 'fremder Schlüssel'), 'Hinweis nur für Admins');
check(str_contains(aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'schluessel-gesehen', 'praxisherz-csrf' => $csrf]) . '', 'fehler='), 'schließen nur als Admin');
check(str_contains(ort(aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'schluessel-gesehen', 'praxisherz-csrf' => $csrf])), 'ok=schluessel')
    && !str_contains(aufruf($dir, '/homepage/einrichtung', '', 'admin'), 'Fremder Schlüssel'), 'geschlossen');
aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'trennen', 'praxisherz-csrf' => $csrf]);
check(db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'schluessel'")->fetchColumn() === '', 'getrennt');
$o = aufruf($dir, '/homepage/plugin.zip', '', 'admin');
check(str_starts_with($o, "PK\x03\x04"), 'Plugin als ZIP');

// Automatisch aus Praxis → Öffnungszeiten
check(str_contains(aufruf($dir, '/homepage/', 'mitteilungen'), 'Automatisch aus den Öffnungszeiten') && str_contains(aufruf($dir, '/homepage/', 'mitteilungen'), 'href="/verwaltung/zeiten"'), 'Hinweis ohne Paket');
@mkdir("$dir/verbindungen");
file_put_contents("$dir/verbindungen/homepage.json", json_encode(['zeiten' => ['format' => 1, 'stand' => str_repeat('c', 32), 'woche' => [], 'ereignisse' => [
    ['id' => 'e1', 'art' => 'urlaub', 'titel' => 'Urlaub <b>', 'von' => '2099-12-23', 'bis' => '2099-12-30', 'homepage' => true, 'satz' => 'Die Praxis ist vom 23.12. bis 30.12. geschlossen.', 'vertretung' => []]]]]));
$o = aufruf($dir, '/homepage/', 'mitteilungen');
check(str_contains($o, 'Urlaub &lt;b&gt;') && str_contains($o, 'ab 09.12.') && str_contains($o, 'name="aktion" value="zeiten"'), 'automatische Mitteilung in der Liste');
$o = aufruf($dir, '/homepage/', 'mitteilungen', 'mitarbeiter', ['aktion' => 'zeiten', 'aktiv' => '1', 'orte' => ['kasten'], 'farbe' => 'gruen', 'symbol' => 'standard', 'vorlauf' => '3', 'feiertage' => '1', 'praxisherz-csrf' => $csrf]);
check(str_contains(ort($o), 'ok=zeiten') && str_contains(aufruf($dir, '/homepage/', 'mitteilungen'), 'ab 20.12.'), 'Einstellungen gespeichert: ' . ort($o));
check(str_contains(aufruf($dir, '/homepage/', '', 'mitarbeiter', ['aktion' => 'zeiten', 'orte' => ['kasten'], 'vorlauf' => '3', 'feiertage' => '1', 'praxisherz-csrf' => $csrf]), '#CODE=403'), 'Einstellungen nur mit Recht');

// Öffnungszeiten-Karte und Bereitschaftsdienst (beides aus der Basis, hier nur zu sehen)
check(str_contains(aufruf($dir, '/homepage/oeffnungszeiten', 'mitteilungen'), '#CODE=200'), 'Seite mit Zugang zum Modul');
file_put_contents("$dir/verbindungen/homepage.json", json_encode(['zeiten' => ['format' => 1, 'stand' => str_repeat('d', 32), 'woche' => ['sprech' => ['mo' => ['08:00-12:00'], 'di' => [], 'mi' => [],
    'do' => [], 'fr' => [], 'sa' => [], 'so' => []], 'telefon' => []], 'ereignisse' => [], 'praxen' => $PRAXEN,
    'dienste' => [['wann' => 'mi', 'datum' => '', 'von' => '13:00', 'bis' => '19:00', 'praxis' => $ids[0]], ['wann' => 'fr', 'datum' => '', 'von' => '18:00', 'bis' => '08:00', 'praxis' => 'cccccccccccccccc']],
    'notdienst' => 'Notruf 112, Bereitschaftsdienst 116 117']]));
$menue = static fn(bool $admin, array $basis, array $ids = []): array => ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => array_combine(array_keys($ids), array_map('ucfirst', $ids)) ?: ['/homepage/' => 'Homepage'], 'ids' => $ids, 'admin' => $admin, 'basis' => $basis]))];
$o = aufruf($dir, '/homepage/oeffnungszeiten', 'mitteilungen');
check(!str_contains($o, 'class="button secondary" href="/verwaltung/zeiten') && substr_count($o, 'Bitte den Admin fragen') >= 2, 'ohne Recht für die Öffnungszeiten: keine Knöpfe, die ins Leere führen');
$o = aufruf($dir, '/homepage/oeffnungszeiten', 'mitteilungen', 'mitarbeiter', null, $menue(false, ['zeiten']));
check(str_contains($o, 'Reguläre Sprechzeiten') && str_contains($o, '08:00–12:00 Uhr') && str_contains($o, 'href="/verwaltung/zeiten?ansicht=woche"') && str_contains($o, 'href="/verwaltung/zeiten?ansicht=urlaube"') && str_contains($o, 'href="/verwaltung/zeiten?ansicht=dienst"')
    && str_contains($o, 'class="ph-oeffnung"') && str_contains($o, '/homepage/plugin-dateien/oeffnung.js') && str_contains($o, '[praxisherz_oeffnungszeiten]'), 'Seite Öffnungszeiten');
check(str_contains($o, 'jeden Mittwoch') && str_contains($o, '13:00–19:00') && str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'Praxis fehlt') && str_contains($o, '(bis Folgetag)')
    && str_contains($o, 'Notruf 112, Bereitschaftsdienst 116 117') && !str_contains($o, 'dienst-speichern') && !str_contains($o, '+ Eintrag'), 'Dienste nur zur Übersicht');
check(str_contains(aufruf($dir, '/homepage/plugin-dateien/oeffnung.js', 'mitteilungen'), 'function status') && str_contains(aufruf($dir, '/homepage/plugin-dateien/praxisherz-hinweise.php', 'mitteilungen'), '#CODE=404'), 'Plugin-Dateien (feste Liste)');
check(str_contains(ort(aufruf($dir, '/homepage/oeffnungszeiten', 'mitteilungen', 'mitarbeiter', ['aktion' => 'dienst-speichern', 'wann' => 'mi', 'praxisherz-csrf' => $csrf])), 'fehler='), 'Dienst hier nicht mehr speicherbar');

check(str_starts_with(aufruf($dir, '/homepage/hinweise', 'mitteilungen'), '{"hinweise":[') && str_contains(aufruf($dir, '/homepage/hinweise', ''), '403'), 'Hinweise für die Basis nur mit Zugang');

// Google-Beiträge (Einrichtung → Google-Beiträge): Auftrag an die Basis, Stand zurück, „G“ an der Mitteilung
check(str_contains(aufruf($dir, '/homepage/einrichtung', '', 'admin'), 'neuere Basis'), 'ohne Verbindung der Basis: Hinweis');
@mkdir("$dir/google");
$verb = json_decode((string)file_get_contents("$dir/verbindungen/homepage.json"), true);
$verb['google_beitraege'] = ['ordner' => "$dir/google", 'stand' => "$dir/google-stand.json", 'verbunden' => true, 'titel' => 'Praxis Dr. med. Erika Beispiel'];
file_put_contents("$dir/verbindungen/homepage.json", json_encode($verb));
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('url', 'https://www.praxis-beispiel.example.org') ON CONFLICT(name) DO UPDATE SET wert = excluded.wert");
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('schluessel', 'v1:erfunden') ON CONFLICT(name) DO UPDATE SET wert = excluded.wert");
db($dir)->exec("INSERT INTO mitteilungen (art, titel, text, praxen, tage, von, bis, orte, farbe, symbol, geaendert, geaendert_von, aktiv, erstellt) VALUES "
    . "('impfstoff', 'Grippeimpfstoff ist lieferbar', 'Bitte vereinbaren Sie einen Termin.', '[]', '[]', '', '', '[\"kasten\"]', 'standard', 'standard', 1, 'anna', 1, 1),"
    . "('frei', 'Ausgeschaltet', 'Nicht zu Google.', '[]', '[]', '', '', '[\"kasten\"]', 'standard', 'standard', 1, 'anna', 0, 1)");
$gid = (int)db($dir)->query("SELECT id FROM mitteilungen WHERE titel = 'Grippeimpfstoff ist lieferbar'")->fetchColumn();
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'id="google"') && str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'Mehr erfahren') && !is_file("$dir/google/auftrag.json"), 'Karte, ausgeschaltet kein Auftrag');
check(str_contains(aufruf($dir, '/homepage/einrichtung', 'mitteilungen', 'mitarbeiter', ['aktion' => 'google', 'aktiv' => '1', 'arten' => ['frei'], 'praxisherz-csrf' => $csrf]), '#CODE=403'), 'nur Admin');
check(str_contains(urldecode(ort(aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'google', 'aktiv' => '1', 'praxisherz-csrf' => $csrf]))), 'mindestens eine Art'), 'ohne Art abgelehnt');
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'google', 'aktiv' => '1', 'arten' => ['impfstoff', 'frei', 'zeiten'], 'praxisherz-csrf' => $csrf]);
check(str_contains(ort($o), 'ok=google') && str_ends_with(ort($o), '#google'), 'gespeichert: ' . ort($o));
$a = json_decode((string)file_get_contents("$dir/google/auftrag.json"), true);
check($a['format'] === 1 && count($a['beitraege']) === 1 && $a['beitraege'][0] === ['schluessel' => 'm' . $gid,
    'text' => "Grippeimpfstoff ist lieferbar\n\nBitte vereinbaren Sie einen Termin.", 'url' => 'https://www.praxis-beispiel.example.org'], 'Auftrag: ' . json_encode($a));
unlink("$dir/google/auftrag.json");
aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'google', 'aktiv' => '1', 'arten' => ['impfstoff', 'frei', 'zeiten'], 'praxisherz-csrf' => $csrf]);
check(!is_file("$dir/google/auftrag.json"), 'unverändert: kein neuer Auftrag');
file_put_contents("$dir/google-stand.json", json_encode(['zeit' => time(), 'ok' => true, 'meldung' => '', 'beitraege' => ['m' . $gid => ['status' => 'sichtbar', 'seit' => time()]]]));
check(str_contains(aufruf($dir, '/homepage/', 'mitteilungen'), 'class="tag hp-g ok" title="Google-Beitrag: sichtbar"'), '„G“ an der Mitteilung');
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'Gerade bei Google') && str_contains($o, '<b>Grippeimpfstoff ist lieferbar</b> <span class="tag ok">sichtbar</span>') && !str_contains($o, 'Ausgeschaltet</b>'), 'Liste mit Stand');
file_put_contents("$dir/google-stand.json", json_encode(['zeit' => time(), 'ok' => false, 'meldung' => 'Google lehnt ab (HTTP 403).', 'beitraege' => []]));
check(str_contains(aufruf($dir, '/homepage/einrichtung', '', 'admin'), 'Google: Google lehnt ab (HTTP 403).') && str_contains(aufruf($dir, '/homepage/hinweise', '', 'admin'), 'Google-Beitr'), 'Fehler gemeldet');
// Auftrag liegt lange unabgeholt: klare Meldung statt endlos „wird übertragen“
file_put_contents("$dir/google-stand.json", json_encode(['zeit' => time(), 'ok' => true, 'meldung' => '', 'beitraege' => []]));
file_put_contents("$dir/google/auftrag.json", '{"format":1,"beitraege":[]}');
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'Wird gerade an Google übertragen') && str_contains($o, '<span class="tag ">wird übertragen</span>') && !str_contains($o, 'nicht abgeholt'), 'frischer Auftrag: wird übertragen');
touch("$dir/google/auftrag.json", time() - 900);
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'wartet seit 15 Minuten') && str_contains($o, '<span class="tag err">nicht übertragen</span>') && !str_contains($o, 'Wird gerade an Google'), 'hängender Auftrag gemeldet');
check(str_contains(aufruf($dir, '/homepage/hinweise', '', 'admin'), 'nicht übertragen'), 'hängender Auftrag als Hinweis');
unlink("$dir/google/auftrag.json");
aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'google', 'arten' => ['impfstoff'], 'praxisherz-csrf' => $csrf]);
check(json_decode((string)file_get_contents("$dir/google/auftrag.json"), true)['beitraege'] === [], 'ausgeschaltet: leere Liste löscht bei Google');
check(!str_contains(aufruf($dir, '/homepage/hinweise', '', 'admin'), 'Google-Beitr'), 'ausgeschaltet: kein Hinweis');

// Texte auf der Homepage: je Teil ein Formular, nur Admin
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
// Themen: Schalter und Texte stehen zusammen, jede bisherige Kennung gibt es weiter
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8">' . substr($o, 0, (int)strrpos($o, '#CODE=')));
$xp = new DOMXPath($dom);
$aufbau = [];
foreach ($xp->query('//div[@data-einst]/section') as $s) $aufbau[$s->getAttribute('id')] = array_map(static fn($n) => $n->getAttribute('id'), iterator_to_array($xp->query('./section[@id] | ./details[contains(@class, "fold")]', $s), false));
check($aufbau === ['g-verbindung' => ['verbindung', 'wordpress', 'texte-kasten'], 'g-anfrage' => ['anfrage', 'akuttermin', 'direktlinks', 'texte-anfrage'], 'g-bewertung' => ['bewertung', 'texte-bewertung'], 'g-oeffnungszeiten' => ['texte-oeffnung', 'texte-urlaub'],
    'g-stellen' => ['stellen', 'texte-stellen'], 'google' => []], 'Themen: ' . json_encode($aufbau));
$ids2 = array_map(static fn($n) => $n->nodeValue, iterator_to_array($xp->query('//@id'), false));
check(count($ids2) === count(array_unique($ids2)), 'keine Kennung doppelt');
foreach ($xp->query('//div[@data-einst]//a[starts-with(@href, "#")]') as $a) check(in_array(substr($a->getAttribute('href'), 1), $ids2, true), 'Sprungziel ' . $a->getAttribute('href'));
check(!str_contains($o, 'Einstellungen → Texte') && !str_contains($o, ' style="'), 'keine alten Wege');
$x = aufruf($dir, '/homepage/einrichtung', '', 'admin', null, $menue(true, []));
foreach (['fragebogen', 'personal', 'telefon', 'kalender'] as $m) check(str_contains($x, 'href="/verwaltung/module#m-' . $m . '">'), "$m fehlt: direkt installieren");
$x = aufruf($dir, '/homepage/einrichtung', '', 'admin', null, $menue(true, [], ['/fragebogen/' => 'fragebogen', '/personal/' => 'personal', '/telefon/' => 'telefon', '/kalender/' => 'kalender']));
check(!str_contains($x, ' installieren</a>') && str_contains($x, 'href="/fragebogen/einstellungen#briefkasten"') && str_contains($x, 'href="/fragebogen/bewertung?ansicht=fragen"') && str_contains($x, 'href="/telefon/"'), 'installiert: weiter zum fehlenden Schritt');
check(str_contains($o, 'id="texte"') && substr_count($o, 'data-hp-texte ') === 6 && str_contains($o, 'name="t[af_einwilligung]"') && str_contains($o, 'data-standard="Anfrage an die Praxis"')
    && str_contains($o, 'Der Platz steht noch in WordPress') && !str_contains($o, 'name="ziel"') && str_contains($o, 'data-hp-plugin-alt'), 'Bereich Texte');
$text = static fn(string $teil, array $felder, string $rechte = '', string $rolle = 'admin'): string => aufruf($dir, '/homepage/einrichtung', $rechte, $rolle, ['aktion' => 'texte', 'id' => $teil, 'praxisherz-csrf' => $csrf] + $felder);
db($dir)->exec("UPDATE einstellungen SET wert = '' WHERE name IN ('url', 'schluessel')");
check(str_contains($text('anfrage', ['t' => ['af_fenster' => 'X']], 'mitteilungen', 'mitarbeiter'), '#CODE=403'), 'Texte nur Admin');
check(str_contains(aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'texte', 'id' => 'anfrage', 't' => ['af_fenster' => 'X']]), '#CODE=403'), 'Texte nur mit CSRF');
$o = $text('anfrage', ['t' => ['af_fenster' => 'Schreiben Sie "uns" & mehr']]);
check(str_ends_with(ort($o), 'ok=texte#texte-anfrage'), 'gespeichert: ' . ort($o));
$o = aufruf($dir, '/homepage/einrichtung?ok=texte', '', 'admin');
check(str_contains($o, 'value="Schreiben Sie &quot;uns&quot; &amp; mehr"') && str_contains($o, '<span class="tag ok">1 geändert</span>'), 'Text angezeigt, maskiert');
$o = $text('anfrage', ['t' => ['af_einwilligung' => ' ']]);
check(str_contains(urldecode(ort($o)), 'Einwilligung darf nicht leer sein') && str_ends_with(ort($o), '#texte-anfrage'), 'leere Einwilligung: ' . ort($o));
check(str_contains(ort($text('stellen', ['t' => ['bw_einwilligung' => 'Ich willige in die Verarbeitung meiner Angaben ein.']])), 'ok=texte-recht'), 'Hinweis bei geänderter Einwilligung');
// Ein Thema zu speichern lässt die Texte und Schalter der anderen, wie sie sind
$stand = static function () use ($dir): array { $s = []; foreach (db($dir)->query("SELECT name, wert FROM einstellungen WHERE name IN ('texte', 'bewertung', 'anfrage', 'urlaub_anzeige')") as $z) $s[$z['name']] = json_decode($z['wert'], true); return $s; };
$text('bewertung', ['t' => ['be_knopf' => 'Ihre Meinung']]);
$text('urlaub', ['t' => ['ur_titel' => 'Wir machen Urlaub'], 'monate' => '6', 'vertretung' => '1']);
$vor = $stand();
check($vor['texte'] == ['af_fenster' => 'Schreiben Sie "uns" & mehr', 'bw_einwilligung' => 'Ich willige in die Verarbeitung meiner Angaben ein.', 'ur_titel' => 'Wir machen Urlaub'] && $vor['bewertung']['text'] === 'Ihre Meinung' && $vor['urlaub_anzeige'] === ['monate' => 6, 'vertretung' => true], 'Texte aus vier Themen: ' . json_encode($vor));
$x = aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'anfrage', 'knopf' => '1', 'arten' => ['rezept'], 'termin' => '', 'praxisherz-csrf' => $csrf]);
check(str_ends_with(ort($x), 'ok=anfrage#anfrage') && array_diff_key($stand(), ['anfrage' => 1]) === array_diff_key($vor, ['anfrage' => 1]), 'Schalter der Online-Anfrage: Texte bleiben');
$vor = $stand();
$x = aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'bewertung', 'praxisherz-csrf' => $csrf]);
check(str_ends_with(ort($x), 'ok=bewertung#bewertung') && $stand()['bewertung'] == ['knopf' => false] + $vor['bewertung'] && $stand()['texte'] === $vor['texte'] && $stand()['anfrage'] === $vor['anfrage'], 'Schalter der Bewertung: Beschriftung und andere Themen bleiben');
$vor = $stand();
$text('oeffnung', ['t' => ['oe_pause' => 'Mittagsruhe']]);
check($stand() == ['texte' => $vor['texte'] + ['oe_pause' => 'Mittagsruhe']] + $vor, 'Texte der Öffnungszeiten: alle anderen bleiben');
$text('oeffnung', ['t' => ['oe_pause' => '']]);
check($stand()['texte'] === $vor['texte'], 'leer = Standard, nur dieser Text');
check(str_contains(ort($text('gibtsnicht', [])), 'fehler=') && str_contains(ort($text('kasten', ['ziel' => '#a', 'lage' => 'vor'])), 'fehler='), 'unbekannter Teil, Kasten noch in WordPress');
db($dir)->exec("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('kasten', '{\"ziel\":\"#aktuelles\",\"lage\":\"vor\"}')");
$o = aufruf($dir, '/homepage/einrichtung', '', 'admin');
check(str_contains($o, 'name="ziel"') && str_contains($o, 'value="#aktuelles"') && str_contains($o, '<option value="vor" selected>'), 'Platz des Kastens nach der Übernahme');
aufruf($dir, '/homepage/einrichtung', '', 'admin', ['aktion' => 'texte', 'id' => 'oeffnung', 't' => ['oe_titel' => 'Sprechzeiten', 'oe_offen' => 'Wir sind da'], 'praxisherz-csrf' => $csrf]);
$o = aufruf($dir, '/homepage/oeffnungszeiten', 'mitteilungen');
check(str_contains($o, '<h3 class="ph-oe-titel">Sprechzeiten</h3>') && str_contains($o, 'Wir sind da'), 'Vorschau der Karte mit eigenen Texten');

// Akuttermin online: Zustand aus dem Austauschordner mit dem Kalender, ohne ihn nur der Hinweis
$karte = static fn(string $o): string => preg_match('~<section class="card" id="akuttermin".*?</section>~s', $o, $m) ? $m[0] : '';
$o = $karte(aufruf($dir, '/homepage/einrichtung', '', 'admin'));
check(str_contains($o, 'Nicht eingeschaltet.') && str_contains($o, 'Dafür braucht es das Modul Kalender') && !str_contains($o, 'class="tag'), 'Akuttermin aus: ' . $o);
mkdir("$dir/austausch");
$akut = static function (?array $soll, ?array $ist) use ($dir, $karte): string {
    foreach (['soll' => $soll, 'ist' => $ist] as $n => $d) { @unlink("$dir/austausch/$n.json"); if ($d !== null) file_put_contents("$dir/austausch/$n.json", json_encode($d)); }
    return $karte(aufruf($dir, '/homepage/einrichtung', '', 'admin'));
};
$soll = ['format' => 1, 'folge' => 5, 'zeit' => time(), 'buchen' => true, 'zeigen' => true, 'angebot' => [['platz' => 'x'], ['platz' => 'y']], 'texte' => [], 'quittung' => [], 'frei' => [], 'dienst' => ''];
$ist = ['ok' => true, 'zeit' => time(), 'meldung' => ''];
check(str_contains($akut($soll, null), 'Wird eingerichtet.') && str_contains($o = $akut($soll, $ist), '2 Zeiten angeboten. Letzter Kontakt ') && str_contains($o, '<span class="tag ok">läuft</span>'), 'Akuttermin läuft: ' . $o);
check(str_contains($akut(['buchen' => false] + $soll, $ist), 'Im Kalender angehalten.') && str_contains($akut(['zeit' => time() - 700] + $soll, $ist), 'Der Kalender meldet sich nicht')
    && str_contains($o = $akut($soll, ['ok' => false, 'meldung' => '<b>Störung</b>'] + $ist), '&lt;b&gt;Störung') && str_contains($o, 'tag warn'), 'Akuttermin: angehalten, still, Störung');

// Direktlinks fürs Google-Unternehmensprofil: nur Adressen, die gerade etwas öffnen, sonst was fehlt
$direkt = static function (?array $soll, array $anfrage, ?string $plugin = '0.16.0') use ($dir, $akut, &$ist): array {
    $akut($soll, $soll ? $ist : null);
    $db = db($dir);
    $db->prepare("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('anfrage', ?)")->execute([json_encode($anfrage + ['aktiv' => true, 'knopf' => true, 'arten' => ['rezept', 'sonstiges'], 'termin' => 'https://termine.example.org/x', 'kachel' => true])]);
    $db->prepare("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('plugin_wp', ?)")->execute([json_encode(['zeit' => time(), 'version' => $plugin, 'ok' => true])]);
    $seite = aufruf($dir, '/homepage/einrichtung', '', 'admin');
    preg_match('~<section class="card" id="direktlinks".*?</section>~s', $seite, $m);
    preg_match_all('~data-copy="([^"]+)"~', $m[0], $l);
    foreach ($l[1] as $a) check(substr_count($m[0], $a) === 3 && str_contains($m[0], 'href="' . $a . '" target="_blank" rel="noopener">Ansehen'), 'Adresse, Kopieren, Ansehen: ' . $a);
    return [array_map(static fn(string $a): string => (string)strstr($a, '/?'), $l[1]), $m[0], $seite];
};
check(($d = $direkt($soll, []))[0] === [] && str_contains($d[1], 'zuerst die <a href="#verbindung">'), 'ohne Verbindung keine Adresse');
db($dir)->exec("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('url', 'https://www.example.org'), ('schluessel', 'x')");
[$l, $o, $seite] = $direkt($soll, []);
check($l === ['/?anfrage=akut', '/?anfrage=kontakt'] && str_contains($o, 'auf „Buchung“ → „Link hinzufügen“ und die Adresse einfügen.') && str_contains($o, 'Google erlaubt nicht, dass Praxisherz den Link setzt'), 'beide Links: ' . $o);
check(str_contains($seite, 'Kachel „Andere Termine“ zeigen') && str_contains($seite, 'Neben dem Akuttermin steht dort „Andere Termine“') && !str_contains($o, 'hp-voraus'), 'Kachel für alle anderen Termine heißt neben dem Akuttermin anders');
[$l, $o, $seite] = $direkt(['zeigen' => false] + $soll, []);
check($l === ['/?anfrage=kontakt'] && str_contains($o, 'Der Akuttermin ist nicht eingeschaltet') && str_contains($seite, 'Kachel „Termin buchen“ zeigen') && !str_contains($seite, 'Neben dem Akuttermin steht dort'), 'ohne Akuttermin nur Kontakt');
check(($d = $direkt(['buchen' => false] + $soll, ['aktiv' => false]))[0] === ['/?anfrage=akut'] && str_contains($d[1], 'Online-Anfrage</a> ist nicht eingeschaltet'), 'angehalten: Der Link öffnet „Bitte rufen Sie uns an“');
check(($d = $direkt($soll, ['arten' => ['rezept'], 'knopf' => false]))[0] === ['/?anfrage=akut', '/?anfrage=kontakt'] && str_contains($d[1], 'öffnet die Auswahl') && str_contains($d[1], 'Der schwebende Knopf ist ausgeschaltet.'), 'ohne „Sonstiges“, ohne Knopf');
check(($d = $direkt(null, ['aktiv' => false]))[0] === [] && !str_contains($d[1], 'Google-Unternehmensprofil auf'), 'beides aus: keine Adresse');
foreach (['0.15.0', '', null] as $alt) check(($d = $direkt($soll, [], $alt))[0] === [] && str_contains($d[1], 'Plugin ab Version 0.16.0'), 'Plugin zu alt');
// Weitere Terminarten: dritte Adresse erst, wenn die Homepage sie zeigen kann; nur Namen „für alle“, nie die nur mit Terminlink
$weitere = ['arten' => [['nr' => 2, 'name' => 'Blutabnahme & <b>', 'alle' => true, 'angebot' => [['platz' => 'a'], ['platz' => 'b'], ['platz' => 'c']]], ['nr' => 6, 'name' => 'Sondertermin', 'alle' => false, 'angebot' => [['platz' => 'd']]]]] + $soll;
$ist['plugin'] = '0.19.0';
[$l, $o] = $direkt($weitere, [], '0.19.0');
check($l === ['/?anfrage=akut', '/?anfrage=termin', '/?anfrage=kontakt'] && str_contains($o, 'Blutabnahme &amp; &lt;b&gt;') && !str_contains($o, 'Sondertermin'), 'drei Adressen: ' . $o);
check(str_contains($akut($weitere, $ist), '6 Zeiten angeboten'), 'alle Zeiten gezählt');
[$l, , $seite] = $direkt(['zeigen' => false] + $weitere, ['aktiv' => false], '0.19.0');
check($l === ['/?anfrage=termin'] && str_contains($seite, 'Neben „Termin buchen“ steht dort „Andere Termine“'), 'ohne Akuttermin und ohne Online-Anfrage');
$ist['plugin'] = '0.18.0';
check($direkt($weitere, [], '0.18.0')[0] === ['/?anfrage=akut', '/?anfrage=kontakt'], 'älteres Plugin zeigt sie noch nicht');

echo "Homepage-Seiten: alle Tests bestanden.\n";
