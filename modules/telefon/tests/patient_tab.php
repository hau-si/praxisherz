<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Anliegen und Patient des Tabs (nur nach einem Klick, nur gewählt oder sicher zugeordnet) sowie „Adresse beim Patienten speichern“ an E-Mail-Anliegen.
// Seiten über public/index.php, Verzeichnis der Basis im Testordner. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/zentral.php';
$dir = sys_get_temp_dir() . '/tf-tab-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'spool', 'austausch/anfragen'] as $d) mkdir("$dir/$d", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });

$seite = static function (string $uri, array $post = [], string $rechte = 'vorgaenge,patienten') use ($dir): string {
    if ($post) $post += ['praxisherz-csrf' => str_repeat('a', 32)];
    $server = ['PRAXISHERZ_MENUE' => rawurlencode('{"admin":false}'), 'REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Muster',
        'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'HTTP_HOST' => 'praxisherz.praxis.example.org', 'PRAXISHERZ_BESTAETIGT' => '0'];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . ';'
        . ' require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_TELEFON_PERSONAL' => "$dir/fehlt", 'PRAXISHERZ_AUSTAUSCH' => "$dir/austausch", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_PATIENTEN_MELDUNGEN' => "$dir/spool", 'PRAXISHERZ_DATEN' => "$dir/daten",
        'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PATH' => '/usr/bin:/bin'];
    $ob = dirname(__DIR__, 3) . PATH_SEPARATOR . $dir . PATH_SEPARATOR . sys_get_temp_dir();
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . $ob, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $out = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]); proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
};
$seite('/telefon/');      // legt den Schlüssel für Anliegen an
$pub = "$dir/daten/kienzlefon/telepraxis-public.pem";
check(is_file($pub), 'Schlüssel für Anliegen');
$rein = static function (string $id, string $typ, array $daten) use ($dir, $pub): void {
    $roh = json_encode(['typ' => $typ, 'received_at' => '2026-12-20T08:05:00+01:00', 'payload' => $daten + ['_kienzlefon' => ['erstellt_am' => '2026-12-20T08:05:00+01:00']]]);
    $sk = random_bytes(32); $iv = random_bytes(12);
    openssl_public_encrypt($sk, $ek, openssl_pkey_get_public((string)file_get_contents($pub)), OPENSSL_PKCS1_OAEP_PADDING);
    $ct = openssl_encrypt($roh, 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
    file_put_contents("$dir/austausch/anfragen/$id.json.enc", json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)]));
};
$tb = static fn(callable $f): mixed => zentral("$dir/patienten", $f);
$tb(static fn($v) => $v::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['030 1234580']], 'patient', 'Test'));
$ridE = $tb(static fn($v) => $v::speichern(0, ['nummer' => '4812', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburt' => '12.05.1985', 'tel' => ['030 1234581']], 'patient', 'Test'));
const ERSTES = '20261220_080000_mail-0a1b2c3d4e01', MAIL = '20261220_080500_mail-0a1b2c3d4e02', MAIL2 = '20261220_080600_mail-0a1b2c3d4e03', FALSCH = '20261220_080700_mail-0a1b2c3d4e04', SPAM = '20261220_080800_mails-0a1b2c3d4e05';
$rein(ERSTES, 'sonstiges', ['quelle' => 'homepage', 'telefon' => '030 1234580', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'anliegen' => 'Bitte um Rückruf']);
$post = static fn(string $id, array $mehr = []): array => $mehr + ['quelle' => 'email', 'email' => 'Erika.Neu@example.org', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'betreff' => 'Rezept', 'anliegen' => 'Bitte ein Folgerezept', 'anhaenge' => [], 'gesperrt' => [],
    'echt' => 'ja', 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []], 'mail_kennung' => $id];
$rein(MAIL, 'email', $post(MAIL));
$rein(MAIL2, 'email', $post(MAIL2, ['geburtsdatum' => '1985-05-12', 'email' => 'erika.zwei@example.org']));
$rein(FALSCH, 'email', $post(FALSCH, ['geburtsdatum' => '1985-05-12', 'echt' => 'nein']));
$rein(SPAM, 'email', $post(SPAM, ['geburtsdatum' => '1985-05-12', 'spam' => ['punkte' => 8, 'spam' => true, 'gruende' => ['Kurzlink']]]));

// ---- Patient des Tabs -----------------------------------------------------------------------------------------------------
$tab = static function (string $html): ?array {
    if (!preg_match('/ data-ph-klick data-ph-oeffnet="([^"]*)"/', $html, $m)) { check(!str_contains($html, 'data-ph-oeffnet'), 'nie ohne data-ph-klick'); return null; }
    return json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
};
$o = $seite('/telefon/');
check(str_contains($o, 'Mustermann') && str_contains($o, 'class="pk-platz tf-patient mit-karte"') && $tab($o) === null, 'beim Öffnen vorgewählt: der Patient des Tabs bleibt, wer er ist');
$max = ['quelle' => 'telefonbuch', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711'];
check($tab($seite('/telefon/?bereich=neu&id=' . ERSTES)) === $max, 'angeklickt und sicher zugeordnet: gilt im ganzen Tab: ' . json_encode($tab($seite('/telefon/?bereich=neu&id=' . ERSTES))));
check($tab($seite('/telefon/?bereich=neu&id=' . ERSTES, [], 'vorgaenge')) === null, 'ohne Recht auf Patienten nicht');
$o = $seite('/telefon/?bereich=neu&id=' . MAIL);
check(str_contains($o, 'passt: Name') && $tab($o) === null && !str_contains($o, 'vorgang-email'), 'nur ein Merkmal passt: weder Patient des Tabs noch Adresse anbieten');
check(preg_match('#name="nummer" value="4812"><button type="submit" class="secondary mit-icon pk-knopf">.*?Patient stimmt</button>#s', $o) === 1 && str_contains($o, 'data-tf-auf-liste='), 'mit einem Klick bestätigen');
check(!str_contains($seite('/telefon/?bereich=neu&id=' . ERSTES), 'Patient stimmt'), 'sicher zugeordnet: nichts zu bestätigen');
check($tab($seite('/telefon/?bereich=neu&id=' . ERSTES, ['aktion' => 'vorgang-kommentar', 'id' => ERSTES, 'text' => 'Notiz'])) === null, 'ein anderer Knopf am Anliegen wählt niemanden');
$o = $seite('/telefon/?bereich=neu&id=' . ERSTES, ['aktion' => 'vorgang-erledigt', 'id' => ERSTES, 'naechstes' => MAIL2]);
check(str_contains($o, 'Erika') && $tab($o) === null, 'das nächste nach „Erledigt“ ist nicht angeklickt');
check($tab($seite('/telefon/?bereich=neu&id=20261220_080000_mail-ffffffffffff')) === null, 'Anliegen gibt es nicht: kein Patient');

// ---- Adresse beim Patienten speichern --------------------------------------------------------------------------------------
$spool = static fn(): array => glob("$dir/spool/*.json") ?: [];
$merken = static fn(string $id, array $mehr = [], string $rechte = 'vorgaenge,patienten'): string => $seite('/telefon/?bereich=neu&id=' . $id, $mehr + ['aktion' => 'vorgang-email', 'id' => $id], $rechte);
$o = $seite('/telefon/?bereich=neu&id=' . MAIL2);
check(str_contains($o, 'erika.zwei@example.org beim Patienten speichern') && !str_contains($o, 'Bisherige Adresse ersetzen?'), 'sicher zugeordnet: ein Klick, ohne Rückfrage');
check(!str_contains($seite('/telefon/?bereich=neu&id=' . FALSCH), 'value="vorgang-email"') && str_contains($merken(FALSCH), 'class="error"'), 'Absender nicht bestätigt: kein Angebot, auch nicht über das Formular');
check(!str_contains($seite('/telefon/?bereich=spam&id=' . SPAM), 'value="vorgang-email"') && str_contains($merken(SPAM), 'class="error"'), 'Spam: kein Angebot');
check(str_contains($merken(MAIL), 'nicht sicher zugeordnet') && $spool() === [], 'nur der Name passt: abgelehnt');
check(!str_contains($merken(MAIL2, [], 'vorgaenge'), 'gespeichert.') && $spool() === [], 'ohne Recht auf Patienten nicht');
check(!str_contains($merken(MAIL2, ['praxisherz-csrf' => 'falsch']), 'gespeichert.') && $spool() === [], 'falsche Marke');
$o = $merken(MAIL2, ['email' => 'fremd@example.org', 'nummer' => '4711']);
$m = json_decode((string)file_get_contents($spool()[0] ?? '/dev/null'), true);
check(str_contains($o, 'Adresse beim Patienten gespeichert.') && count($spool()) === 1 && $m['email'] === 'erika.zwei@example.org' && $m['patient']['nummer'] === '4812' && $m['wer'] === 'Anna Muster', 'Patient und Adresse kommen vom Server, nie aus dem Formular: ' . json_encode($m));
check(array_diff(array_keys($m), ['format', 'patient', 'email', 'wer', 'kontakt_bestaetigt']) === [] && $m['kontakt_bestaetigt'] === true, 'keine Einwilligung, nichts sonst');
check(!str_contains($o, 'value="vorgang-email"'), 'danach kein Angebot mehr, auch bevor die Basis sie eingetragen hat');
$tb(static fn($v) => check($v::melden($m, 'telefon') === 'ok' && $v::eintrag($ridE)['email'] === 'erika.zwei@example.org' && $v::eintrag($ridE)['einw'] === '', 'im Verzeichnis, ohne Einwilligung'));
unlink($spool()[0]);
// nächste E-Mail mit dieser Adresse: jetzt sicher (Adresse und Name)
$neu = '20261220_091000_mail-0a1b2c3d4e06';
$rein($neu, 'email', $post($neu, ['email' => 'erika.zwei@example.org']));
check(($tab($seite('/telefon/?bereich=neu&id=' . $neu))['nummer'] ?? '') === '4812', 'die nächste E-Mail wird von selbst erkannt');
// andere Adresse: selbst gewählter Patient, Rückfrage mit der bisherigen Adresse
$o = $seite('/telefon/?bereich=neu&id=' . MAIL, ['aktion' => 'vorgang-patient', 'id' => MAIL, 'nummer' => '4812']);
check(($tab($o)['nummer'] ?? '') === '4812', '„Diesen wählen“ gilt auch im Tab');
check(str_contains($o, 'erika.neu@example.org beim Patienten speichern') && str_contains($o, 'data-frage="Bisherige Adresse ersetzen?"') && str_contains($o, 'bisher erika.zwei@example.org'), 'vorhandene Adresse: Rückfrage');
check(str_contains($merken(MAIL), 'inzwischen eine andere Adresse') && $spool() === [], 'ohne Bestätigung nie ersetzt');
check(str_contains($merken(MAIL, ['bisher' => 'erika.zwei@example.org']), 'Adresse beim Patienten gespeichert.') && count($spool()) === 1, 'nach der Rückfrage ersetzt');
check($tab($seite('/telefon/?bereich=neu&id=' . MAIL, ['aktion' => 'vorgang-patient', 'id' => MAIL, 'nummer' => ''])) === null, '„Wahl aufheben“ wählt niemanden');
// Verzeichnis fehlt oder ist älter: Das Anliegen geht weiter
rename("$dir/patienten", "$dir/patienten-weg");
$o = $seite('/telefon/?bereich=neu&id=' . MAIL2);
check(str_contains($o, 'Folgerezept') && $tab($o) === null && !str_contains($o, 'value="vorgang-email"'), 'ohne Verzeichnis kein Fehler');
echo "patient_tab.php: alles in Ordnung\n";
