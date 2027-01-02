<?php
declare(strict_types=1);
// Modul Dokumente: KIM-Filter – Einstellung, Auftrag an den Dienst (kimfilter.json), Stand, „An T2med geben“, Hinweise; Abruf mit dem echten
// Abrufprogramm gegen den nachgebauten POP3-Server. Der Dienst selbst: test_kimfilter.py. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzDokumente\{Ansicht, Auskunft, Dokumente, Faxen, KimFilter, Messdaten, Post, PostAnsicht, Praxistage, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $teil, string $msg): void { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { check(str_contains($e->getMessage(), $teil), $msg . ': ' . $e->getMessage()); return; } check(false, $msg); }
$python = is_executable('/usr/bin/python3') ? '/usr/bin/python3' : trim((string)shell_exec('command -v python3'));
if ($python === '') { echo "dokumente: KIM-Filter übersprungen (python3 fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-kimfilter-' . bin2hex(random_bytes(4));
foreach (['dokumente', 'schluessel', 'verbindungen', 'run/dokumente', 'proc'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/dokumente";
Faxen::$austausch = "$dir/austausch-telefon";
Messdaten::$austausch = "$dir/austausch-qm";
putenv("PRAXISHERZ_FLUECHTIG=$dir/run");
KimFilter::$proc = "$dir/proc";
Praxistage::$paket = ['format' => 1];       // Montag bis Freitag
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
Post::$programm = [$python, '-I', '-B', dirname(__DIR__) . '/lib/postabruf.py'];
Ansicht::$csrf = 'x';
file_put_contents("$dir/brief.pdf", dk_text_pdf([["Praxis Beispiel", "Befund"]]));
$bild = imagecreatetruecolor(500, 500);          // Rauschen, damit es größer als ein Logo ist
mt_srand(7);
for ($y = 0; $y < 500; $y += 2) for ($x = 0; $x < 500; $x += 2) imagefilledrectangle($bild, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xffffff));
imagejpeg($bild, "$dir/foto.jpg", 92);
$server = proc_open([$python, '-B', __DIR__ . '/post-server.py', "$dir/brief.pdf", 'praxis.beispiel@kv.dox.kim.telematik#mail.kv.dox.kim.telematik:995#Mandant1#Praxisherz#Platz1', "$dir/foto.jpg"],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $rohr);
$port = (int)trim((string)fgets($rohr[1]));
check($port > 0, 'Testserver läuft');
register_shutdown_function(static function () use ($dir, $server, $rohr) { @fclose($rohr[0]); @proc_terminate($server); exec('rm -r ' . escapeshellarg($dir)); });
$sagen = static function (string $befehl) use ($rohr): array { fwrite($rohr[0], $befehl . "\n"); return explode(' ', trim((string)fgets($rohr[1]))); };
$verb = "$dir/verbindungen/dokumente.json";
$id = '0a0b0c0d';
$kim = ['id' => $id, 'art' => 'kim', 'adresse' => 'Praxis.Beispiel@kv.dox.kim.telematik', 'fachdienst' => 'mail.kv.dox.kim.telematik:995', 'mandant' => 'Mandant1', 'client' => 'Praxisherz', 'platz' => 'Platz1',
    'passwort' => 'geheim-nur-im-test', 'host' => '127.0.0.1', 'port' => $port, 'sicher' => 'ohne'];
$form = static fn(array $f = []): array => $f + ['marke' => KimFilter::marke(), 'an' => '1', 'modus' => 'durchreichen', 'quellen' => '192.0.2.20'];
$stand = static function (array $s) use ($dir): void { file_put_contents("$dir/run/dokumente/kimfilter.json", json_encode($s)); };
$datei = "$dir/dokumente/kimfilter.json";
$admin = static fn(): string => (string)json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'admin' => true], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// ---- Ab Werk aus, ohne KIM nicht zu sehen --------------------------------------------------------------------------
check(KimFilter::laden() === ['an' => false, 'modus' => 'durchreichen', 'quellen' => []] && !str_contains(PostAnsicht::filter(), 'KIM-Filter'), 'ab Werk aus, ohne KIM-Postfach keine Zeile');
wirft(fn() => KimFilter::speichern($form()), 'eingeschaltetes KIM-Postfach', 'ohne KIM-Postfach nicht einschaltbar');
dk_postfaecher($verb, [$kim, ['id' => '11111111', 'art' => 'kim', 'an' => false, 'adresse' => 'aus@kv.dox.kim.telematik', 'host' => '192.0.2.9']]);
Post::abgleichen();
$seite = PostAnsicht::filter();
check(str_contains($seite, 'id="kim-filter"') && str_contains($seite, 'name="aktion" value="post-filter"') && str_contains($seite, 'name="quellen"') && str_contains($seite, 'href="/hilfe/kim-filter"')
    && str_contains($seite, 'erst in einer Praxis mit echtem Clientmodul') && str_contains($seite, '86901') && str_contains($seite, 'Das tragen Sie in T2med ein') && str_contains($seite, 'Erst eintragen, wenn der KIM-Filter eingeschaltet') && !is_file($datei), 'Zeile, Formular, Werte und Warnungen; kein Auftrag an den Dienst');

// ---- Eingaben prüfen ------------------------------------------------------------------------------------------------
wirft(fn() => KimFilter::speichern($form(['modus' => 'quatsch'])), 'Stufe', 'unbekannte Stufe');
foreach (['192.0.2.0/24', 'server.example.org', '0.0.0.0', '127.0.0.1', '224.0.0.1', '::1', '::ffff:127.0.0.1', '192.0.2.300'] as $falsch) wirft(fn() => KimFilter::speichern($form(['quellen' => "192.0.2.20 $falsch"])), 'keine IP-Adresse', $falsch);
wirft(fn() => KimFilter::speichern($form(['quellen' => implode(' ', array_map(fn($i) => "192.0.2.$i", range(1, 21)))])), 'Höchstens 20', 'zu viele Rechner');
wirft(fn() => KimFilter::speichern($form()), 'Senden per KIM', 'ohne SMTP-Port am Konto nicht einschaltbar');
wirft(fn() => KimFilter::speichern($form(['marke' => 'alt'])), 'inzwischen geändert', 'zweites Gerät');
wirft(fn() => KimFilter::speichern($form(['quellen' => ['x'], 'modus' => ['y']])), 'Stufe', 'Listen statt Text');
check(!is_file($datei) && !KimFilter::an(), 'nichts davon gespeichert');

check(str_contains(PostAnsicht::filter(), 'Es fehlt noch der SMTP-Port'), 'ohne SMTP-Port steht der Grund da');
$kim += ['smtp_port' => 465, 'smtp_fachdienst' => 'smtp.example.org:465'];
dk_postfaecher($verb, [$kim]);
Post::abgleichen();
check(!str_contains(PostAnsicht::filter(), 'SMTP-Port.</strong>') && !str_contains(PostAnsicht::filter(), 'name="senden"') && str_contains(PostAnsicht::fold(''), 'verbindungen?v=kim#kim-filter') && !str_contains(PostAnsicht::fold(''), 'post-filter"'), 'mit SMTP-Port keine Warnung und keine Wahl; im Modul nur der Weg zur Basis');

// ---- Einschalten: Auftrag ohne Passwort ------------------------------------------------------------------------------
KimFilter::speichern($form(['quellen' => "192.0.2.20, ::ffff:192.0.2.21\n192.0.2.20;2001:DB8::5"]));
$j = json_decode((string)file_get_contents($datei), true);
check($j === ['format' => 1, 'modus' => 'durchreichen', 'quellen' => ['192.0.2.20', '192.0.2.21', '2001:db8::5'], 'konten' => [['id' => $id, 'adresse' => 'praxis.beispiel@kv.dox.kim.telematik', 'host' => '127.0.0.1',
    'port' => $port, 'sicher' => 'ohne', 'abdruck' => '', 'smtp_port' => 465, 'sperre' => Post::sperrdatei('praxis.beispiel@kv.dox.kim.telematik')]]], 'Auftrag: nur eingeschaltete Konten, Adressen einheitlich: ' . json_encode($j));
check((fileperms($datei) & 0777) === 0600 && !str_contains((string)file_get_contents($datei), 'geheim') && glob("$datei.*") === [], 'nur für das Modul lesbar, ohne Passwort, nichts übrig');
touch($datei, 1000000000); clearstatcache();
Post::abgleichen(); clearstatcache();
check(filemtime($datei) === 1000000000, 'ohne Änderung nicht neu geschrieben');
dk_postfaecher($verb, [['abdruck' => 'AB:CD'] + $kim]);
Post::abgleichen();
check(json_decode((string)file_get_contents($datei), true)['konten'][0]['abdruck'] === 'AB:CD', 'geänderter Zugang der Basis kommt beim Dienst an');
dk_postfaecher($verb, [$kim]);
Post::abgleichen();

// ---- Stufen mit Zurückhalten brauchen „Löschen“ ------------------------------------------------------------------------
Post::umgangSpeichern($id, []);
wirft(fn() => KimFilter::speichern($form(['modus' => 'briefe'])), 'löschen', 'ohne Löschen nicht einschaltbar');
Post::umgangSpeichern($id, ['loeschen' => '1']);
KimFilter::speichern($form(['modus' => 'briefe']));
check(KimFilter::haelt(), 'Arztbriefe nur an Praxisherz');
wirft(fn() => Post::umgangSpeichern($id, []), 'Nur durchreichen', 'Löschen lässt sich darunter nicht abschalten');
check(Post::eins($id)['loeschen'] === true, 'Löschen blieb an');

// ---- Stand -------------------------------------------------------------------------------------------------------------
$_SERVER['SERVER_ADDR'] = '192.0.2.10';
check(str_contains(PostAnsicht::filter(), 'T2med war noch nie hier.') && str_contains(PostAnsicht::filter(), '<code>11995</code>') && str_contains(PostAnsicht::filter(), '<code>192.0.2.10</code>') && str_contains(PostAnsicht::filter(), '<code>11465</code>')
    && str_contains(PostAnsicht::filter(), 'sobald der KIM-Filter läuft'), 'Angaben für T2med, immer Abholen und Senden');
$jetzt = time();
$stand(['laeuft_seit' => $jetzt - 500, 'abdruck' => str_repeat('ab', 32), 'zuletzt' => [$id => ['zeit' => $jetzt, 'gezeigt' => 3, 'verborgen' => 2, 'ok' => true, 'meldung' => '']],
    'abgewiesen' => ['adresse' => '192.0.2.66', 'zeit' => $jetzt], 'unbekanntes_konto' => $jetzt, 'smtp' => 0]);
$seite = PostAnsicht::filter();
check(str_contains($seite, ' da: 3 durchgereicht, 2 zurückgehalten.') && str_contains($seite, 'AB:AB:AB') && str_contains($seite, 'Diesen Rechner zulassen') && str_contains($seite, 'value="192.0.2.66"') && str_contains($seite, 'das Praxisherz nicht kennt'), 'Stand des Dienstes');
KimFilter::zulassen('192.0.2.66');
KimFilter::zulassen('192.0.2.66');
check(KimFilter::laden()['quellen'] === ['192.0.2.20', '192.0.2.66'] && !str_contains(PostAnsicht::filter(), 'Diesen Rechner zulassen'), 'Rechner zugelassen, zweimal geklickt nur einmal');
wirft(fn() => KimFilter::zulassen('<script>'), 'ungültig', 'keine Adresse');
$stand(['zuletzt' => [$id => ['zeit' => $jetzt, 'gezeigt' => 5, 'verborgen' => 1, 'probe' => true, 'ok' => true, 'meldung' => '']], 'abgewiesen' => 'x']);
check(str_contains(PostAnsicht::filter(), '5 durchgereicht, 1 wären zurückgehalten worden.'), 'Testbetrieb');
$stand(['zuletzt' => [$id => ['zeit' => $jetzt, 'ok' => false, 'meldung' => 'Das <b>Clientmodul</b> antwortet nicht.']]]);
check(str_contains(PostAnsicht::filter(), 'Das &lt;b&gt;Clientmodul'), 'Fehler, maskiert');
// Nur ein gelungener Abruf zählt; scheitert es eine halbe Stunde lang, gibt es einen Hinweis
$stand(['zuletzt' => [$id => ['zeit' => $jetzt, 'gut' => $jetzt - 7200, 'seit' => $jetzt - 1700, 'ok' => false, 'meldung' => 'Fehler X.']]]);
check(KimFilter::zuletzt($id) === $jetzt - 7200 && str_contains(PostAnsicht::filter(), 'Fehler X.</span> Zuletzt gelungen: ') && !str_contains($admin(), 'bekommt keine KIM-Nachrichten'), 'letzter Versuch und letzter Erfolg getrennt');
$stand(['zuletzt' => [$id => ['zeit' => $jetzt, 'gut' => 0, 'seit' => $jetzt - 1900, 'ok' => false, 'meldung' => 'Fehler X.']]]);
check(KimFilter::zuletzt($id) === 0 && str_contains(PostAnsicht::filter(), 'Gelungen ist noch kein Abruf.') && str_contains($admin(), 'T2med bekommt keine KIM-Nachrichten'), 'scheitert seit über einer halben Stunde: Hinweis');
Post::abgleichen();
check(KimFilter::zuletzt($id) === 0, 'ein gescheiterter Besuch wird nicht als Besuch gemerkt');
$stand([]);
foreach (['zertifikat' => 'lehnt das Zertifikat', 'ohne_tls' => 'STARTTLS', 'version' => 'TLS 1.2', 'abbruch' => 'ohne Begründung', '<b>' => 'ohne Begründung'] as $grund => $satz) {
    $stand(['zuletzt' => [], 'abdruck' => str_repeat('ab', 32), 'handschlag' => ['grund' => $grund, 'zeit' => $jetzt]]);
    check(str_contains($s = PostAnsicht::filter(), $satz) && str_contains($s, 'nicht zu Ende gebracht') && str_contains($s, '/einstellungen/kim-filter.crt" download'), 'Handschlag: ' . $satz);
}
$stand(['zuletzt' => [], 'handschlag' => 'kaputt']);
check(!str_contains(PostAnsicht::filter(), 'nicht zu Ende gebracht'), 'ohne Angabe kein Hinweis');
check(KimFilter::zertifikat() === '', 'noch kein Zertifikat');
@mkdir("$dir/dokumente/kimfilter"); file_put_contents("$dir/dokumente/kimfilter/zert.pem", "-----BEGIN PRIVATE KEY-----\nAAAA\n-----END PRIVATE KEY-----\n-----BEGIN CERTIFICATE-----\nQUJD\n-----END CERTIFICATE-----\n");
check(KimFilter::zertifikat() === "-----BEGIN CERTIFICATE-----\nQUJD\n-----END CERTIFICATE-----\n", 'nur das Zertifikat, nie ein Schlüssel');
// Firewall: nur was der Dienst der Basis meldet, Unbekanntes nie als frei
$fw = static function (?array $s) use ($dir): string {
    PraxisherzModul::$firewallStand = "$dir/firewall.json";
    if ($s === null) @unlink("$dir/firewall.json"); else file_put_contents("$dir/firewall.json", json_encode($s));
    return preg_match('/data-fw="(\w*)"/', PostAnsicht::filter(), $m) ? $m[1] : 'fehlt';
};
$frei = ['state' => 'active', 'networks' => ['192.0.2.0/25', 'fd00::/8'], 'strict' => true, 'custom' => [], 'modul_ports' => ['dokumente/1' => 'tcp:11995-11995:nets']];
check($fw(null) === '' && str_contains(PostAnsicht::filter(), 'unbekannt</span>') && $fw(['state' => 'active']) === '' && $fw(['state' => 'requested']) === '', 'Firewall unbekannt: nie als frei gezeigt');
check($fw($frei) === 'offen' && $fw(['state' => 'off']) === 'aus' && $fw(['modul_ports' => []] + $frei) === 'zu' && str_contains(PostAnsicht::filter(), 'href="/verwaltung/sicherheit?bereich=firewall"'), 'frei, aus, gesperrt mit Weg zur Firewall');
check($fw(['networks' => ['192.0.2.128/25']] + $frei) === 'netz' && $fw(['networks' => ['198.51.100.0/24']] + $frei) === 'netz' && $fw(['networks' => []] + $frei) === 'netz' && $fw(['modul_ports' => ['x/1' => 'tcp:11995-11995:any'], 'networks' => []] + $frei) === 'offen', 'Rechner außerhalb der freigegebenen Netze');
check($fw(['modul_ports' => [], 'custom' => ['tcp 11000-12000']] + $frei) === 'offen' && $fw(['modul_ports' => [], 'custom' => ['udp 11995']] + $frei) === 'zu' && $fw(['modul_ports' => [], 'strict' => false] + $frei) === 'offen', 'eigene Ports und „nur die genannten Ports“');
check(PraxisherzModul::firewallPort(11995, 'fd00::5') === 'offen' && PraxisherzModul::firewallPort(11995, '2001:db8::1') === 'offen', 'ohne Sperre gilt das für jede Adresse');
$fw($frei); check(PraxisherzModul::firewallPort(11995, 'fd00::5') === 'offen' && PraxisherzModul::firewallPort(11995, '2001:db8::1') === 'netz' && PraxisherzModul::firewallPort(11465) === 'zu', 'IPv6-Netz und der andere Port');
// Adresse des Clientmoduls statt des T2med-Rechners
$vorher = KimFilter::laden();
check(!str_contains(PostAnsicht::filter(), 'ist die Adresse des Clientmoduls'), 'richtige Adresse: keine Warnung');
dk_postfaecher($verb, [['host' => '192.0.2.20'] + $kim]);
check(str_contains(PostAnsicht::filter(), '<code>192.0.2.20</code> ist die Adresse des Clientmoduls'), 'Verwechslung wird genannt');
dk_postfaecher($verb, [$kim]);
// Früher ohne Senden gespeichert: gilt jetzt immer für beides
$vorPort = KimFilter::laden();
Speicher::setzen('kimfilter', (string)json_encode(['senden' => false] + $vorPort));
check(KimFilter::laden() === $vorPort, 'alte Wahl zählt nicht mehr');
$seite = PostAnsicht::filter();
check(str_contains($seite, 'Zertifikat (Fingerprint in T2med)') && str_contains($seite, '<code>11465</code>') && str_contains($seite, 'Firewall, Port 11995:') && str_contains($seite, 'Firewall, Port 11465:') && preg_match('#TLS \(SMTP\)</th><td>–</td><td><span class="muted">wie bisher#', $seite) === 1, 'POP3 und SMTP getrennt beschrieben');
check(str_contains($seite, 'weiter in beiden Programmen ankommen'), 'Hinweis zu freien KIM-Mails');
Speicher::setzen('kimfilter', (string)json_encode($vorPort));
file_put_contents("$dir/run/dokumente/kimfilter.json", '{kaputt');
check(KimFilter::stand()['zuletzt'] === [] && str_contains(PostAnsicht::filter(), 'id="kim-filter"'), 'unlesbarer Stand hält die Seite nicht an');

// ---- Dienst läuft nicht, T2med kommt nicht (Praxistage) -------------------------------------------------------------------
$tcp = static fn(string $port): string => "  sl  local_address rem_address   st\n   0: 00000000:$port 00000000:0000 0A 00000000:00000000\n   1: 0100007F:2EDB 0100007F:9999 01 0\n";
file_put_contents("$dir/proc/tcp", $tcp('0016'));
KimFilter::dienstPruefen();
check(KimFilter::fehltSeit() === 0 && is_file("$dir/dokumente/kimfilter.fehlt"), 'fehlt erst kurz: noch kein Hinweis');
touch("$dir/dokumente/kimfilter.fehlt", time() - 600); clearstatcache();
KimFilter::dienstPruefen(); clearstatcache();
check(KimFilter::fehltSeit() > 0 && str_contains($admin(), 'KIM-Filter läuft nicht') && str_contains($admin(), '/einstellungen/kim-filter') && str_contains(PostAnsicht::filter(), 'role="alert">Der KIM-Filter läuft nicht'), 'nach fünf Minuten Hinweis und Meldung');
file_put_contents("$dir/proc/tcp6", $tcp('2EDB'));
KimFilter::dienstPruefen(); clearstatcache();
check(KimFilter::fehltSeit() === 0 && !is_file("$dir/dokumente/kimfilter.fehlt") && !str_contains($admin(), 'läuft nicht'), 'läuft wieder');
$t = static fn(string $s): int => (int)strtotime($s);
check(KimFilter::stunden($t('2026-12-04 18:00'), $t('2026-12-07 08:00')) === 14 && KimFilter::stunden($t('2026-12-07 08:00'), $t('2026-12-08 09:00')) === 25, 'Wochenende zählt nicht');
check(KimFilter::stunden($t('2026-12-04 13:00'), $t('2026-12-05 14:00')) === 11 && KimFilter::stunden($t('2026-12-05 10:00'), $t('2026-12-07 08:00')) === 8 && KimFilter::stunden($t('2026-12-05 08:00'), $t('2026-12-06 20:00')) === 0, 'auch der geschlossene Tag selbst nicht');
$stand(['zuletzt' => [$id => ['zeit' => $t('2026-12-07 08:00'), 'ok' => true]]]);
Post::abgleichen();
unlink("$dir/run/dokumente/kimfilter.json");
check(KimFilter::zuletzt($id) === $t('2026-12-07 08:00'), 'letzter Besuch übersteht einen Neustart');
$h = static fn(string $wann): string => (string)json_encode(KimFilter::hinweise('/dokumente', $t($wann)), JSON_UNESCAPED_UNICODE);
check(!str_contains($h('2026-12-07 20:00'), 'länger nicht') && str_contains($h('2026-12-08 09:00'), 'länger nicht') && !str_contains($h('2026-12-12 09:00'), 'länger nicht'), 'nach 24 Stunden Hinweis, samstags nicht');
Speicher::setzen('kimfilter_zuletzt', '{}');
check(!str_contains($h('2026-12-08 09:00'), 'länger nicht'), 'nie gekommen: kein Hinweis');

// ---- Abruf: Was T2med bekommen hat, gehört T2med -------------------------------------------------------------------------
$stellen = static function () use ($id): void { $alle = json_decode(Speicher::wert('post'), true); foreach ($alle as &$q) if ($q['id'] === $id) $q['stand']['zeit'] = time() - 3600; Speicher::setzen('post', json_encode($alle)); };
dk_postfaecher($verb, [['adresse' => 'praxis.beispiel@kv.dox.kim.telematik'] + $kim]);
check(Post::lauf($k) === [0, 0], 'erster Abruf merkt nur');
$sagen('pdf p1 eins'); $sagen('pdf p2 zwei'); $sagen('neu');
Speicher::pdo()->prepare('INSERT INTO kim_frei (postfach, kennung, grund, zeit) VALUES (?, ?, ?, ?)')->execute([$id, 'p1', 'frist', time()]);
$stellen();
[$neu] = Post::lauf($k);
$gesehen = Speicher::pdo()->query('SELECT kennung, stand FROM post_gesehen')->fetchAll(PDO::FETCH_KEY_PAIR);
$da = $sagen('zahl');
check($neu >= 1 && $gesehen['p1'] === 'gesehen' && !isset($gesehen['p2']) && in_array('p1', $da, true) && !in_array('p2', $da, true), 'p1 liegt unberührt für T2med, p2 übernommen und gelöscht: ' . json_encode([$neu, $gesehen, $da]));
check(KimFilter::frist()['zahl'] === 1 && str_contains($admin(), '1 KIM-Nachricht ging doch an T2med'), 'Frist abgelaufen: gezählt und gemeldet');
$stellen(); Post::lauf($k);
check(KimFilter::frist()['zahl'] === 1, 'nicht doppelt gezählt');
// Selbst mit altem Stand „ok“ löscht Praxisherz nichts, was T2med gezeigt wurde
Speicher::pdo()->exec("UPDATE post_gesehen SET stand = 'ok' WHERE kennung = 'p1'");
$stellen(); Post::lauf($k);
check(in_array('p1', $sagen('zahl'), true), 'an T2med Gegebenes wird nie gelöscht');

// ---- Nicht entschlüsselt: „An T2med geben“ ----------------------------------------------------------------------------------
check(($gesehen['n4'] ?? '') === 'warten' && KimFilter::haengt($id) === 0 && Post::ansehen() === [], 'frisch gescheitert: noch nichts zu tun: ' . json_encode([$gesehen, Post::ansehen()]));
Speicher::pdo()->exec("UPDATE post_gesehen SET versuche = 7, zeit = " . time() . " WHERE kennung = 'n4'");
$seite = PostAnsicht::fold('');
check(KimFilter::haengt($id) === 1 && str_contains($seite, 'post-filter-geben') && str_contains($seite, 'An T2med geben</button>') && !str_contains($seite, 'post-teil') && str_contains($admin(), 'nicht entschlüsseln'), 'nach einer Stunde Knopf und Hinweis, kein „Erledigt“');
Post::unvollstaendigErledigt($id);
check(KimFilter::haengt($id) === 1, '„Erledigt“ gibt nichts nebenbei an T2med');
wirft(fn() => KimFilter::geben($id, 0), 'Inzwischen sind es 1', 'mehr als gezeigt');
Post::$warten = 0;
$belegt = fopen(Post::sperrdatei($kim['adresse']), 'c'); flock($belegt, LOCK_EX);
wirft(fn() => KimFilter::geben($id, 1), 'gerade belegt', 'während eines Abrufs');
check(KimFilter::haengt($id) === 1, 'nichts freigegeben');
fclose($belegt);
check(KimFilter::geben($id, 1) === 1 && KimFilter::geben($id, 1) === 0, 'freigegeben, der zweite Klick tut nichts');
check(Speicher::pdo()->query("SELECT grund FROM kim_frei WHERE kennung = 'n4'")->fetchColumn() === 'hand' && Post::ansehen() === [], 'als Entscheidung von Hand gemerkt');
$sagen('entschluesselt');
$vorher = count(Dokumente::liste('offen'));
$stellen(); Post::lauf($k);
check(count(Dokumente::liste('offen')) === $vorher && in_array('n4', $sagen('zahl'), true), 'freigegeben: kommt nicht mehr in den Posteingang, auch wenn sie jetzt lesbar ist');
KimFilter::speichern($form());
Speicher::pdo()->exec("UPDATE post_gesehen SET stand = 'warten', versuche = 50 WHERE kennung = 'n4'");
check(KimFilter::haengt($id) === 0 && str_contains(PostAnsicht::fold(''), 'post-teil'), 'nur durchreichen: wie bisher „Erledigt“');

Post::unvollstaendigErledigt($id);
check(Post::ansehen() === [], 'erledigt');
Speicher::pdo()->prepare("INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES (?, 'vx', 'virus', 1, ?)")->execute([$id, time()]);
check(str_contains(PostAnsicht::fold(''), 'Schadsoftware'), 'Schadsoftware gemeldet');
Post::unvollstaendigErledigt($id);
check(Post::ansehen() === [] && Speicher::pdo()->query("SELECT stand FROM post_gesehen WHERE kennung = 'vx'")->fetchColumn() === 'virus', '„Erledigt“ nimmt nur den Hinweis weg, T2med bekommt Schadsoftware nie');

// ---- Aufräumen und Ausschalten ------------------------------------------------------------------------------------------------
Speicher::pdo()->prepare('INSERT INTO kim_frei (postfach, kennung, grund, zeit) VALUES (?, ?, ?, ?)')->execute([$id, 'laengst-weg', 'frist', time()]);
$stellen(); Post::lauf($k);
check(Speicher::pdo()->query('SELECT kennung FROM kim_frei ORDER BY kennung')->fetchAll(PDO::FETCH_COLUMN) === ['n4', 'p1'], 'vom Server verschwunden: Merker weg');
dk_postfaecher($verb, [['an' => false] + $kim]);
Post::abgleichen();
check(!is_file($datei) && str_contains($admin(), 'T2med bekommt keine KIM-Nachrichten') && str_contains(PostAnsicht::filter(), 'ruft gerade kein KIM-Postfach ab'), 'Postfach aus, Filter an: deutlicher Hinweis');
dk_postfaecher($verb, [$kim]);
Post::abgleichen();
check(is_file($datei), 'wieder an');
$f = $form(); unset($f['an']);
KimFilter::speichern($f);
check(!is_file($datei) && !KimFilter::an() && KimFilter::laden()['quellen'] === ['192.0.2.20'] && KimFilter::hinweise('/dokumente') === [], 'ausgeschaltet: Dienst hört auf, Angaben bleiben');
dk_postfaecher($verb, []);
Post::abgleichen();
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM kim_frei')->fetchColumn() === 0, 'Postfach entfernt: Merker weg');
check(str_contains((string)json_encode(Auskunft::sammeln(), JSON_UNESCAPED_UNICODE), 'KIM-Filter'), 'Auskunft nennt die Merker');
echo "dokumente: KIM-Filter OK\n";
