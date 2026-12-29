<?php
declare(strict_types=1);
// Zuordnungsdatei für „Zahlen aus T2med“: hochladen, gelten lassen, zurückziehen, Abruf nur mit gültiger Lizenz, Unterschrift, Bremse. Nur die erfundene Beispieldatei.
//   php lizenzserver/tests/zuordnung.php
namespace Praxisherz\Lizenzserver;

foreach (['Lizenzen', 'Einrichtung', 'Schema', 'Zuordnung'] as $k) require __DIR__ . '/../src/' . $k . '.php';
$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); }
}
$repo = dirname(__DIR__, 2);
$ohne = static fn(string $f): string => (string)preg_replace(['/^namespace .*$/m', '#/\*\*.*?\*/#s'], '', (string)file_get_contents($repo . $f));
pruefe($ohne('/lizenzserver/src/Schema.php') === $ohne('/core/php/Schema.php'), 'Schema.php wie in der Basis');
pruefe(file_get_contents($repo . '/lizenzserver/src/zuordnung.schema.json') === file_get_contents($repo . '/core/client/starter/testdaten/zuordnung.schema.json'), 'Schema der Zuordnung wie beim Agent');
$demo = (string)file_get_contents($repo . '/core/client/starter/testdaten/zuordnung-demo.json');
$mit = static fn(string $fassung, string $name = 'Demo'): string => str_replace(['"2026-12-26"', '"name": "Demo"'], ['"' . $fassung . '"', '"name": "' . $name . '"'], $demo);

$d = sys_get_temp_dir() . '/zuordnung-test-' . bin2hex(random_bytes(6));
mkdir($d . '/daten', 0700, true);
mkdir($d . '/quelle', 0700);
register_shutdown_function(static function () use ($d) { exec('rm -r ' . escapeshellarg($d)); });
file_put_contents($d . '/quelle/releases.json', '[]');
const PASSWORT = 'Testpasswort-für-die-Verwaltung';
$config = (new Einrichtung($d . '/daten'))->speichern([], PASSWORT, '', '', 'https://lizenz.example.org');
$config['quelle'] = 'ordner:' . $d . '/quelle';
file_put_contents($d . '/daten/config.php', "<?php\nreturn " . var_export($config, true) . ";\n");
$geheim = base64_decode($config['signierschluessel']);
$lizenzen = new Lizenzen($d . '/daten/lizenzen.sqlite', $geheim);
$schluessel = $lizenzen->ausstellen('Praxis Dr. med. Erika Beispiel', 'voll', 0);
$lid = (int)$lizenzen->liste()[0]['id'];

require_once __DIR__ . '/ports.php';
$port = freierPort();
$p = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, dirname(__DIR__) . '/public/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $_, dirname(__DIR__) . '/public',
    ['LIZENZSERVER_TEST' => '1', 'LIZENZSERVER_DATEN' => $d . '/daten', 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
register_shutdown_function(static function () use ($p) { foreach (explode("\n", trim((string)shell_exec('pgrep -P ' . (int)proc_get_status($p)['pid']))) as $k) if ($k !== '') posix_kill((int)$k, 15); proc_terminate($p); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

function griff(string $pfad, array $kopf = [], ?array $post = null): \CurlHandle {
    global $port, $d;
    $c = curl_init('http://127.0.0.1:' . $port . $pfad);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $d . '/kekse.txt', CURLOPT_COOKIEFILE => $d . '/kekse.txt', CURLOPT_HTTPHEADER => $kopf, CURLOPT_TIMEOUT => 20]);
    if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $post);
    return $c;
}
function anfrage(string $pfad, array $kopf = [], ?array $post = null): array {
    $c = griff($pfad, $kopf, $post);
    $text = (string)curl_exec($c);
    return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $text];
}
$seite = '';
$aktion = static function (array $felder) use (&$seite): string {
    preg_match('/name="csrf" value="([0-9a-f]{32})"/', anfrage('/verwaltung/zuordnung')[1], $m);
    return $seite = anfrage('/verwaltung/zuordnung', [], ['csrf' => $m[1] ?? ''] + $felder)[1];
};
$hoch = static function (string $roh, string $notiz = '', string $pw = PASSWORT) use ($aktion): string {
    return $aktion(['aktion' => 'zuordnung-hochladen', 'passwort' => $pw, 'notiz' => $notiz, 'datei' => new \CURLStringFile($roh, 'zuordnung.json', 'application/json')]);
};
$srv = str_repeat('a', 32);
$holen = static function (string $was = '', string $s = '', ?string $key = null) use ($srv, $schluessel): array {
    [$code, $text] = anfrage('/v1/zuordnung' . $was, ['X-Praxisherz-Lizenz: ' . ($key ?? $schluessel), 'X-Praxisherz-Server: ' . ($s ?: $srv)]);
    return [$code, (array)json_decode($text, true)];
};
$lesen = static function (array $a) use ($geheim): ?array {
    $daten = (string)base64_decode($a['daten'] ?? '');
    return sodium_crypto_sign_verify_detached((string)base64_decode($a['signatur'] ?? ''), $daten, sodium_crypto_sign_publickey_from_secretkey($geheim)) ? json_decode($daten, true) : null;
};

// Ohne Anmeldung geht nichts
pruefe(str_contains($hoch($demo), 'Bitte anmelden') && !str_contains($seite, 'Neue Datei'), 'ohne Anmeldung kein Hochladen');
$aktion(['aktion' => 'anmelden', 'passwort' => PASSWORT]);
pruefe(str_contains($seite, 'aria-current="page">Zuordnungsdatei') && str_contains($seite, 'Gerade gilt keine Datei') && !str_contains($seite, 'Zurückziehen'), 'Seite ohne Datei');

// Noch keine Datei: der Stand sagt es unterschrieben, das Paket gibt es nicht
[$code, $a] = $holen('/stand');
$s = $lesen($a);
pruefe($code === 200 && $s === ['format' => 'praxisherz-zuordnung-stand-1', 'zweck' => 't2med-zahlen', 'server' => $srv, 'zeit' => $s['zeit'] ?? 0, 'nummer' => 0, 'fassung' => '', 'pruef' => '', 'notiz' => ''], 'Stand ohne Datei');
pruefe($holen()[0] === 410, 'kein Paket ohne Datei');

// Prüfung beim Hochladen; Meldungen nennen nichts aus der Datei
foreach (['kein JSON' => ['{kaputt', 'kein gültiges JSON'], 'andere Datei' => ['{"format":1}', 'keine Zuordnungsdatei'], 'anderes Format' => [str_replace('"format": 1', '"format": 2', $demo), 'kennt der Lizenzserver noch nicht'],
    'unbekanntes Feld' => [str_replace('"schema": "demo"', '"schema": "demo", "geheimfeld": 1', $demo), 'unvollständig oder fehlerhaft'], 'kein Datum' => [$mit('2026-02-31'), 'kein gültiges Datum'], 'aus der Zukunft' => [$mit('2062-12-26'), 'liegt in der Zukunft'],
    'zu groß' => [$demo . str_repeat(' ', Zuordnung::MAX), 'zu groß'], 'leer' => ['', 'leer']] as $was => [$roh, $text]) {
    pruefe(str_contains($hoch($roh), $text) && str_contains($seite, 'Gerade gilt keine Datei') && !str_contains($seite, 'geheimfeld'), 'abgelehnt: ' . $was);
}
pruefe(str_contains($hoch($demo, '', 'falsch'), 'Passwort falsch') && str_contains($seite, 'Gerade gilt keine Datei'), 'nur mit Passwort');
pruefe(str_contains($aktion(['aktion' => 'zuordnung-hochladen', 'passwort' => PASSWORT]), 'Bitte eine Datei auswählen'), 'ohne Datei');

// Hochladen und abholen: Byte für Byte dieselbe Datei
$hoch($demo, 'für T2med <b>Demo</b>');
pruefe(str_contains($seite, 'Hochgeladen. Nr. 1 (Fassung 26.12.2026)') && str_contains($seite, 'für T2med &lt;b&gt;Demo') && str_contains($seite, hash('sha256', $demo)) && !str_contains($seite, 'kundennr'), 'hochgeladen, ohne Inhalt angezeigt');
[$code, $a] = $holen();
$x = $lesen($a);
pruefe($code === 200 && array_keys($x) === ['format', 'zweck', 'nummer', 'fassung', 'pruef', 'inhalt'] && $x['format'] === 'praxisherz-zuordnung-1' && $x['zweck'] === 't2med-zahlen' && $x['nummer'] === 1 && $x['fassung'] === '2026-12-26'
    && base64_decode($x['inhalt']) === $demo && $x['pruef'] === hash('sha256', $demo), 'Paket');
$s = $lesen($holen('/stand')[1]);
pruefe($s['nummer'] === 1 && $s['notiz'] === 'für T2med <b>Demo</b>' && $s['pruef'] === $x['pruef'] && !isset($s['inhalt']), 'Stand');

// Doppelt, älter, neuer, zurück, zurückziehen
pruefe(str_contains($hoch($demo), 'schon da (Nr. 1). Sie gilt bereits'), 'doppelt');
pruefe(str_contains($hoch($mit('2026-12-01')), 'älter als eine schon hochgeladene'), 'älter');
pruefe(str_contains($hoch($mit('2026-12-27')), 'Nr. 2 (Fassung 27.12.2026)') && $lesen($holen('/stand')[1])['nummer'] === 2, 'neuere gilt sofort');
pruefe(str_contains($aktion(['aktion' => 'zuordnung-gelten', 'id' => '1', 'passwort' => PASSWORT]), 'Nr. 1 gilt wieder') && $lesen($holen('/stand')[1])['nummer'] === 1, 'frühere gilt wieder');
pruefe(str_contains($aktion(['aktion' => 'zuordnung-gelten', 'id' => '9', 'passwort' => PASSWORT]), 'gibt es nicht') && $lesen($holen('/stand')[1])['nummer'] === 1, 'unbekannte Nummer ändert nichts');
pruefe(str_contains($aktion(['aktion' => 'zuordnung-zurueck', 'passwort' => PASSWORT]), 'Zurückgezogen') && $lesen($holen('/stand')[1])['nummer'] === 0 && $holen()[0] === 410, 'zurückgezogen');
$aktion(['aktion' => 'zuordnung-gelten', 'id' => '2', 'passwort' => PASSWORT]);

// Angaben einer einzelnen Praxis: Hinweis beim Mitschicken, Haken lässt sie weg; alles andere bleibt gleich
$form = anfrage('/verwaltung/zuordnung')[1];
pruefe(preg_match('/<input type="checkbox" name="ohne_praxis" value="1" checked>/', $form) === 1 && str_contains($form, 'Ordner der Sicherungen, Leseprogramm, Uhrzeiten'), 'Haken zum Weglassen ist gesetzt');
$ordner = json_decode($demo, true)['sicherung']['ordner'];
pruefe(str_contains($hoch($mit('2026-12-27') . ' '), 'nur zu einer Praxis passen (Ordner der Sicherungen, Leseprogramm, Uhrzeiten)') && !str_contains($seite, $ordner), 'freundlicher Hinweis ohne Inhalt');
$aktion(['aktion' => 'zuordnung-hochladen', 'passwort' => PASSWORT, 'ohne_praxis' => '1', 'datei' => new \CURLStringFile($mit('2026-12-27'), 'zuordnung.json', 'application/json')]);
$x = $lesen($holen()[1]); $neu = json_decode((string)base64_decode($x['inhalt']), true); $alt = json_decode($mit('2026-12-27'), true);
pruefe(str_contains($seite, 'Weggelassen wurden Angaben') && !str_contains($seite, $ordner) && array_keys($neu['sicherung']) === ['muster'] && $x['pruef'] === hash('sha256', (string)base64_decode($x['inhalt'])), 'weggelassen');
unset($alt['sicherung'], $neu['sicherung']);
pruefe($alt === $neu && str_contains((string)base64_decode($x['inhalt']), '"format": 1,'), 'der Rest bleibt gleich');
$allgemein = (string)base64_decode($x['inhalt']);
pruefe(Zuordnung::jePraxis($allgemein) === [] && Zuordnung::ohneJePraxis($allgemein) === $allgemein, 'Datei für alle bleibt Byte für Byte');
pruefe(str_contains($hoch(str_replace('"muster"', '"musterx"', $allgemein)), 'unvollständig oder fehlerhaft'), 'Dateiname bleibt Pflicht');
$aktion(['aktion' => 'zuordnung-gelten', 'id' => '2', 'passwort' => PASSWORT]);

// Nur mit gültiger Lizenz, gleiche Regeln wie Updates
pruefe($holen('', str_repeat('b', 32)) === [403, ['fehler' => 'Lizenz nicht gültig (anderer-server).']], 'anderer Server');
pruefe($holen('', '', 'PH-AAAAA-AAAAA-AAAAA-AAAAA-AAAAA')[0] === 403 && anfrage('/v1/zuordnung')[0] === 400, 'unbekannter oder fehlender Schlüssel');
$lizenzen->sperren($lid, true);
pruefe($holen() === [403, ['fehler' => 'Lizenz nicht gültig (gesperrt).']] && $holen('/stand')[0] === 403, 'gesperrt');
$lizenzen->sperren($lid, false);
$lizenzen->verlaengern($lid, time() + 1);
sleep(2);
pruefe($holen() === [403, ['fehler' => 'Lizenz nicht gültig (abgelaufen).']] && $holen('/stand')[0] === 403, 'abgelaufen');
$lizenzen->verlaengern($lid, 0);
foreach (['/daten/lizenzen.sqlite', '/../daten/lizenzen.sqlite', '/verwaltung/zuordnung/2'] as $pfad) pruefe(!str_contains(anfrage($pfad)[1], 'kundennr'), 'nicht öffentlich: ' . $pfad);

// Gleichzeitige Abrufe: Die Bremse je Lizenz zählt jeden einzelnen (genau zehn in der Stunde), jede Antwort ist ganz
$db = new \PDO('sqlite:' . $d . '/daten/lizenzen.sqlite');
$db->exec('DELETE FROM bremse');
$m = curl_multi_init();
$alle = [];
for ($i = 0; $i < 16; $i++) curl_multi_add_handle($m, $alle[] = griff('/v1/zuordnung', ['X-Praxisherz-Lizenz: ' . $schluessel, 'X-Praxisherz-Server: ' . $srv]));
do { curl_multi_exec($m, $offen); curl_multi_select($m, 0.2); } while ($offen);
$codes = array_count_values(array_map(static fn(\CurlHandle $c): int => (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $alle));
pruefe($codes === [200 => 10, 429 => 6] || $codes === [429 => 6, 200 => 10], 'Bremse bei gleichzeitigen Abrufen: ' . json_encode($codes));
foreach ($alle as $c) if (curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200) pruefe(($lesen((array)json_decode((string)curl_multi_getcontent($c), true))['nummer'] ?? 0) === 2, 'jede Antwort vollständig unterschrieben');
pruefe($holen('/stand')[0] === 200, 'der Stand hat eine eigene Bremse');

// Umstellen sperrt gleich zum Schreiben: Schriebe ein Abruf nach dem Lesen dazwischen, scheiterte es sonst mit „database is locked“
$db->setAttribute(\PDO::ATTR_TIMEOUT, 1);
$z = new Zuordnung($d . '/daten/lizenzen.sqlite', $geheim);
$zu = (new \ReflectionMethod($z, 'umschalten'))->invoke($z, static function () use ($db): array {
    try { $db->exec("INSERT INTO bremse (wer, zeit) VALUES ('test', 0)"); return ['gesperrt' => false]; } catch (\PDOException) { return ['gesperrt' => true]; }
});
pruefe($zu['gesperrt'], 'Umstellen und Abrufe kommen sich nicht in die Quere');

$prot = anfrage('/verwaltung/protokoll')[1];
pruefe(str_contains($prot, 'Zuordnungsdatei Nr. 1 (Fassung 26.12.2026) hochgeladen.') && str_contains($prot, 'Zuordnungsdatei Nr. 2 an Lizenz ' . $lid . ' ausgeliefert.') && str_contains($prot, 'zurückgezogen')
    && !str_contains($prot, $schluessel) && !str_contains($prot, 'kundennr'), 'Protokoll ohne Inhalt und ohne Schlüssel');

echo $fehler === 0 ? "Lizenzserver (Zuordnungsdatei): alle Tests grün\n" : "Lizenzserver (Zuordnungsdatei): $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
