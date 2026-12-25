<?php
declare(strict_types=1);
// Warnzeichen im Fragebogen (src/Warnzeichen.php): Hinweis auf 112 beim Patienten in jeder Sprache, rot ganz oben und auf der Startseite, bis eine Ärztin oder ein Arzt
// „Gesehen“ tippt – auch wenn der Bogen schon abgelegt oder im Archiv ist –, wird vorher nie gelöscht, alte Bögen nach dem Update. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Einladungen, FesteLinks, Karte, Kurzfassung, Sammelbogen, Scores, Speicher, Uebersicht, Warnzeichen};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-warn-' . bin2hex(random_bytes(4));
foreach (['daten', 'schl', 'verb'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = ''; PraxisherzPatienten::$ordner = "$dir/keine";
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$db = Speicher::pdo();

// ---- Beim Patienten --------------------------------------------------------------------------------------------------------------
$roh = ['einleitung' => '', 'bausteine' => [
    ['id' => 'luft', 'typ' => 'janein', 'frage' => 'Haben Sie Luftnot in Ruhe?', 'kurz' => 'Luftnot in Ruhe', 'arzt' => 'warnzeichen'],
    ['id' => 'brust', 'typ' => 'mehrfach', 'frage' => 'Was trifft zu?', 'hilfe' => 'Bei starken Schmerzen sofort 112 rufen.', 'optionen' => [['text' => 'Brustschmerz', 'arzt' => true], ['text' => 'Nichts davon']], 'arzt' => 'warnzeichen'],
    ['id' => 'pflanze', 'typ' => 'text', 'frage' => 'Allergien?', 'arzt' => 'allergie'], ['id' => 'grund', 'typ' => 'text', 'frage' => 'Grund']],
    'sprachen' => ['en' => ['titel' => 'Form', 'einleitung' => '', 'bausteine' => ['luft' => ['frage' => 'Short of breath at rest?'], 'brust' => ['frage' => 'What applies?', 'hilfe' => 'Severe pain: call 112.']]]]];
$bogen = Boegen::pruefen($roh);
$p = Boegen::fuerPatient($bogen, 'w', 50);
$h = array_column($p['bausteine'], 'hilfe', 'id');
check($h['luft'] === 'Im Notfall rufen Sie bitte 112. Ihre Antworten werden nicht sofort gelesen.', 'Hinweis unter der Frage: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check($h['brust'] === 'Bei starken Schmerzen sofort 112 rufen. Ihre Antworten werden nicht sofort gelesen.', '112 nicht doppelt');
check(!isset($h['pflanze']) && !isset($h['grund']), 'nur an Warnzeichen');
check($p['sprachen']['en']['bausteine']['luft']['hilfe'] === 'In an emergency, please call 112. Your answers are not read immediately.' && $p['sprachen']['en']['bausteine']['brust']['hilfe'] === 'Severe pain: call 112. Your answers are not read immediately.', 'auch in der Sprache des Patienten');
check(Boegen::fuerPatient($p, 'w', 50) == $p, 'ein zweites Mal ändert nichts');
check(str_contains((string)json_encode(Boegen::fuerBriefkasten($p)), 'rufen Sie bitte 112') && !str_contains((string)json_encode(Boegen::fuerBriefkasten($p)), 'warnzeichen'), 'im Briefkasten steht der Hinweis, nicht die Einstellung');
$texte = new ReflectionClass(Warnzeichen::class);
foreach (['NOTRUF', 'SPAETER'] as $c) check(array_keys($texte->getConstant($c)) == array_keys(Boegen::SPRACHEN) || !array_diff(array_keys(Boegen::SPRACHEN), array_keys($texte->getConstant($c))), "$c in allen Sprachen");
foreach (Boegen::alle() as $b) foreach (Boegen::fuerPatient($b['daten'], '', null)['bausteine'] as $x) if (($x['arzt'] ?? '') === 'warnzeichen') check(str_contains((string)$x['hilfe'], '112'), 'Muster ' . $b['titel'] . ': 112');

// ---- Eingang ---------------------------------------------------------------------------------------------------------------------
$ein = static function (string $name, array $antworten, array $f = [], ?array $b = null) use ($db, $p): array {
    $f += ['id' => str_pad($name, 22, 'x'), 'bogen_id' => 999, 'titel' => 'Aufnahmebogen', 'bogen' => json_encode($b ?? $p), 'name' => 'Max ' . $name, 'geburtsdatum' => '1970-04-01', 'nummer' => $name === 'Atem' ? '4711' : (string)(crc32($name) % 100000 + 10000), 'schluessel' => 'x', 'geheim' => '',
        'status' => 'offen', 'ablauf' => time() + 9999, 'erstellt' => time(), 'geaendert' => time()];
    $db->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return Einladungen::eins($f['id']);
};
$uebernehmen = new ReflectionMethod(Einladungen::class, 'uebernehmen');
$da = static function (string $name, array $antworten, string $geb = '1970-04-01', array $f = [], ?array $b = null) use ($ein, $uebernehmen, $k): array {
    $e = $ein($name, $antworten, $f, $b);
    $uebernehmen->invoke(null, $k, $e, ['id' => $e['id'], 'antworten' => $antworten, 'geburtsdatum' => $geb], time());
    return Einladungen::eins($e['id']);
};
$a = $da('Atem', ['luft' => 'ja', 'brust' => [1], 'grund' => 'x']);
$n = $da('Normal', ['luft' => 'nein', 'brust' => [1], 'pflanze' => 'Birke']);
$f = $da('Falsch', ['luft' => 'nein', 'brust' => [0]], '1980-01-01');
check([(int)$a['warn'], (int)$n['warn'], (int)$f['warn'], (int)$f['geb_ok']] === [1, 0, 1, 0], 'Warnzeichen erkannt, Allergie allein ist keines, auch bei falschem Geburtsdatum');
check(Warnzeichen::text($k, $a) === 'Luftnot in Ruhe' && Warnzeichen::text($k, $f) === 'Brustschmerz' && Kurzfassung::zeilen($p, Einladungen::antworten($k, $a))['gross'] === ['WARNZEICHEN: LUFTNOT IN RUHE'], 'Text');
$s = Sammelbogen::bauen([['bogen_id' => 1, 'titel' => 'Ohne', 'bogen' => Boegen::pruefen(['einleitung' => '', 'bausteine' => [['id' => 'grund', 'typ' => 'text', 'frage' => 'Grund']]])], ['bogen_id' => 2, 'titel' => 'Mit', 'bogen' => $p]]);
$doppelt = array_values(array_filter($s['bogen']['bausteine'], static fn($b) => $b['frage'] === 'Haben Sie Luftnot in Ruhe?'))[0]['id'];
$da('Sammel', [$doppelt => 'ja'], '1970-04-01', ['teile' => json_encode($s['teile'])], $s['bogen']);
$je = $db->query("SELECT titel, warn FROM einladungen WHERE name = 'Max Sammel'")->fetchAll(PDO::FETCH_KEY_PAIR);
check((int)$je['Ohne'] === 0 && (int)$je['Mit'] === 1, 'Sammelbogen: nur der Teil mit dem Warnzeichen: ' . json_encode($je));

// ---- Startseite: nur Zahlen, nie doppelt gezählt ---------------------------------------------------------------------------------------
$hin = Einladungen::hinweise('/fragebogen');
check($hin[0]['titel'] === 'Fragebogen: 3 mit Warnzeichen' && $hin[0]['stufe'] === 'err' && ($hin[0]['ton'] ?? false) && $hin[0]['link'] === '/fragebogen/?warn=1' && ($hin[0]['vorrang'] ?? false) === true, 'zuerst und rot: ' . json_encode($hin[0], JSON_UNESCAPED_UNICODE));
check($hin[1]['zahl'] === 2 && !str_contains((string)json_encode($hin, JSON_UNESCAPED_UNICODE), 'Max') && !str_contains((string)json_encode($hin, JSON_UNESCAPED_UNICODE), 'Luftnot'), 'übrige ausgefüllte getrennt, kein Name, kein Inhalt');

// ---- Bleibt, bis jemand „Gesehen“ tippt ------------------------------------------------------------------------------------------------
Einladungen::abgelegt($a['id'], 'automatisch', '');
Einladungen::archivieren($f['id'], true);
$db->exec("UPDATE einladungen SET abgelegt = 1 WHERE id = '{$a['id']}'");
Einladungen::abgelegt($n['id'], 'automatisch', '');
$db->exec("UPDATE einladungen SET abgelegt = 1 WHERE id = '{$n['id']}'");
Einladungen::aufraeumen();
check(Einladungen::eins($a['id']) !== null && Einladungen::eins($n['id']) === null && Warnzeichen::anzahl() === 3, 'nach der Aufbewahrungsfrist: nur das Gesehene geht');
$nein = static function (callable $x): string { try { $x(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return ''; };
check(str_contains($nein(static fn() => Einladungen::loeschen($f['id'])), 'Gesehen') && Einladungen::eins($f['id']) !== null, 'nicht löschbar');
$pat = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Atem', 'geburtsdatum' => '1970-04-01']);
$z = Karte::zeilen(['lesen' => true, 'einladen' => true], '/fragebogen', $pat, '');
check(count($z) === 1 && str_contains((string)json_encode($z, JSON_UNESCAPED_UNICODE), 'Warnzeichen im Fragebogen'), 'Patientenkarte, auch aus der Akte: ' . json_encode($z, JSON_UNESCAPED_UNICODE));
check(!str_contains((string)json_encode(Karte::zeilen(['lesen' => false, 'einladen' => true], '/fragebogen', $pat, ''), JSON_UNESCAPED_UNICODE), 'Warnzeichen'), 'nicht ohne das Recht zu lesen');
$u = Uebersicht::daten(['lesen' => true, 'einladen' => true], '/fragebogen', $pat);
check(count($u['offen']) === 1 && $u['offen'][0]['stand'] === 'Warnzeichen ansehen' && !$u['verlauf'], 'Übersicht des Patienten: offen');

// ---- Seiten ------------------------------------------------------------------------------------------------------------------------
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
$seite = static function (string $uri, string $rechte, ?array $post = null) use ($dir): string {
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/fragebogen', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel',
        'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'HTTP_HOST' => 'praxis.example.org'];
    $code = 'require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; $_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = '
        . var_export($post === null ? [] : $post + ['praxisherz-csrf' => CSRF], true) . '; $GLOBALS["fb_test_modul"] = new PraxisherzModul("fragebogen", $_SERVER, ' . var_export("$dir/verb", true) . ', ' . var_export("$dir/schl", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["fb_ort"] ?? ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $r, null, ['PRAXISHERZ_FRAGEBOGEN_SCORES' => "$dir/keine", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PATH' => '/usr/bin:/bin', 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/keine"]);
    fclose($r[0]);
    $o = (string)stream_get_contents($r[1]);
    $err = (string)stream_get_contents($r[2]);
    proc_close($p);
    check($err === '', "$uri: $err");
    return $o;
};
foreach (['ausgefuellt', 'verschickt', 'archiv'] as $r) {
    $o = $seite('/fragebogen/?reiter=' . $r, 'lesen,einladen');
    check(preg_match('/fb-warnliste(.*?)<nav class="vg-reiter/s', $o, $m) === 1 && substr_count($m[1], 'vg-zeile rot') === 3 && str_contains($m[1], 'Luftnot in Ruhe') && str_contains($m[1], 'schon in der Akte'), "Reiter $r: alle ganz oben, vor den Reitern");
    check(substr_count($o, '<strong>Max Falsch</strong>') === 1, "Reiter $r: nicht doppelt");
}
// Zahl am Reiter und Liste sagen dasselbe: Was oben steht, zählt unten nicht mehr mit
$o = $seite('/fragebogen/?reiter=ausgefuellt', 'lesen,einladen');
$rest = (int)$db->query("SELECT COUNT(*) FROM einladungen WHERE status = 'ausgefuellt' AND archiviert = 0 AND vertretung = '' AND warn <> 1")->fetchColumn();
check(preg_match('/reiter=ausgefuellt">[^<]*(?:<span class="n">(\d+)<)?/', $o, $m) === 1 && (int)($m[1] ?? 0) === $rest, "Zahl am Reiter ohne die Warnzeichen: $rest " . json_encode($m));
check(str_contains($seite('/fragebogen/?reiter=archiv', 'lesen'), 'Sonst nichts. Die Warnzeichen stehen oben.'), 'leerer Reiter sagt, wo der Bogen steht');
check(!str_contains($seite('/fragebogen/?reiter=verschickt', 'einladen'), 'fb-warnliste'), 'nicht ohne das Recht zu lesen');
$o = $seite('/fragebogen/?id=' . $a['id'], 'lesen');
check(str_contains($o, 'Bitte gleich einer Ärztin oder einem Arzt zeigen') && !str_contains($o, 'value="warn-gesehen"'), 'MFA: Satz statt Knopf');
check(str_contains($seite('/fragebogen/', 'lesen', ['aktion' => 'warn-gesehen', 'id' => $a['id']]), 'fehler=') && Warnzeichen::anzahl() === 3, 'MFA darf nicht „Gesehen“ tippen');
$o = $seite('/fragebogen/?warn=1', 'lesen,warnzeichen');
check(str_contains($o, 'value="warn-gesehen"') && preg_match('/>Gesehen<\/button>/', $o) === 1, 'von der Startseite gleich zum neuesten Warnzeichen');
$o = $seite('/fragebogen/', 'lesen,warnzeichen', ['aktion' => 'warn-gesehen', 'id' => $a['id']]);
check(str_contains($o, 'ok=warn-gesehen') && Warnzeichen::anzahl() === 2, 'Gesehen');
$o = $seite('/fragebogen/?id=' . $a['id'] . '&ok=warn-gesehen', 'lesen,warnzeichen');
check(preg_match('/data-rueck="\d+".*?value="warn-zurueck"/s', $o) === 1 && str_contains($o, 'Warnzeichen gesehen von Dr. Erika Beispiel, heute'), 'wer und wann, mit Rückgängig');
check(str_contains($o, 'href="/fragebogen/?warn=1">') && str_contains($o, 'Nächstes Warnzeichen ansehen (2)'), 'gleich weiter zum nächsten (am Handy steht die Liste unten)');
check(str_contains($seite('/fragebogen/', 'lesen,warnzeichen', ['aktion' => 'warn-zurueck', 'id' => $a['id']]), 'ok=warn-zurueck') && Warnzeichen::anzahl() === 3, 'zurückgenommen');
Warnzeichen::gesehen($a['id'], 'Dr. Erika Beispiel');
check(str_contains($nein(static fn() => Warnzeichen::gesehen($a['id'], 'x')), 'von Dr. Erika Beispiel'), 'zweites Tippen: von wem');
$db->exec("UPDATE einladungen SET warn_zeit = warn_zeit - 100 WHERE id = '{$a['id']}'");
check($nein(static fn() => Warnzeichen::zurueck($k, $a['id'], 'Dr. Erika Beispiel')) !== '', 'später nicht mehr zurück');
Einladungen::aufraeumen();
check(Einladungen::eins($a['id']) !== null, 'gesehen: noch einen Tag da');
Einladungen::aufraeumen(time() + 86401);
check(Einladungen::eins($a['id']) === null, 'danach die normale Frist');
Einladungen::archivieren($f['id'], false);
Warnzeichen::gesehen($f['id'], 'Dr. Erika Beispiel');
Einladungen::loeschen($f['id']);
check(Einladungen::eins($f['id']) === null, 'gesehen: löschbar');

// ---- Fester Link (ohne Patient) ----------------------------------------------------------------------------------------------------------
$o = $da('Link', ['luft' => 'ja']);
$db->exec("UPDATE einladungen SET vertretung = '" . FesteLinks::MARKE . "', ausgefuellt = 1 WHERE id = '{$o['id']}'");
Einladungen::aufraeumen();
check(Einladungen::eins($o['id']) !== null && str_contains($seite('/fragebogen/?reiter=ohne&id=' . $o['id'], 'lesen,warnzeichen'), 'value="warn-gesehen"') && FesteLinks::anzahl() === 1 && FesteLinks::anzahl(true) === 0, 'ohne Patient: bleibt über die Frist, „Gesehen“ geht dort');

$db->exec('UPDATE einladungen SET warn = 2, warn_von = \'x\', warn_zeit = 1 WHERE warn = 1');
check(str_contains($seite('/fragebogen/?warn=1', 'lesen'), 'Zurzeit ist kein Warnzeichen offen.'), 'Link von der Startseite, jemand war schneller');

// ---- Zeichen, die nur die Praxis warnen, zählen dort wie jedes andere: rot, „Jetzt wichtig“, nie gelöscht vor „Gesehen“ -------------------------------
$kurz = Boegen::fuerPatient(array_column(Boegen::alle(), null, 'muster')['kurzandere']['daten'], 'm', 50);
$nr = static fn(string $id, string $wort): int => (int)array_key_first(array_filter(array_column(array_column($kurz['bausteine'], null, 'id')[$id]['optionen'], 'text'), static fn($t) => str_contains($t, $wort)));
$o = $da('Praxis', ['anjetzt' => [$nr('anjetzt', 'Andere Luftnot'), $nr('anjetzt', 'Lähmung')], 'anheute' => [$nr('anheute', 'kaum trinken')], 'anworum' => 0, 'anseit' => 0, 'anstark' => 0, 'anwunsch' => [0], 'anzeit' => [0]], '1970-04-01', [], $kurz);
check((int)$o['warn'] === 1 && Warnzeichen::text($k, $o) === 'Andere Luftnot; Plötzliche Lähmung, Sprach- oder Sehstörung; Ich kann kaum trinken', 'nur Praxis: ' . Warnzeichen::text($k, $o));
$h = Einladungen::hinweise('/fragebogen')[0];
check($h['stufe'] === 'err' && ($h['vorrang'] ?? false) === true && $h['titel'] === 'Fragebogen: 1 mit Warnzeichen', 'Startseite „Jetzt wichtig“');
check(str_starts_with(Boegen::akteText($kurz, Einladungen::antworten($k, $o), 'Kurzfragebogen'), 'WARNZEICHEN: ANDERE LUFTNOT; PLÖTZLICHE LÄHMUNG'), 'Kurzfassung in der Akte');
Einladungen::abgelegt($o['id'], 'automatisch', '');
$db->exec("UPDATE einladungen SET abgelegt = 1 WHERE id = '{$o['id']}'");
Einladungen::aufraeumen(time() + 400 * 86400);
check(Einladungen::eins($o['id']) !== null, 'auch nach allen Fristen noch da');
Warnzeichen::gesehen($o['id'], 'Dr. Erika Beispiel');
Einladungen::aufraeumen(time() + 86401);
check(Einladungen::eins($o['id']) === null, 'erst nach „Gesehen“ gilt die Frist');

// ---- Update von Fassung 20 ---------------------------------------------------------------------------------------------------------------
$da('Alt', ['luft' => 'ja']); $da('Neben', ['luft' => 'nein']); $da('Selbst', ['luft' => 'ja']); $da('Team', ['luft' => 'ja']);
$db->exec("UPDATE einladungen SET status = 'abgelegt', abgelegt = " . time() . ", abgelegt_von = 'automatisch' WHERE name = 'Max Selbst'");
$db->exec("UPDATE einladungen SET status = 'abgelegt', abgelegt = " . time() . ", abgelegt_von = 'Anna Muster' WHERE name = 'Max Team'");
$db->exec('DROP INDEX einladungen_warn');
foreach (['warn', 'warn_von', 'warn_zeit'] as $c) $db->exec("ALTER TABLE einladungen DROP COLUMN $c");
$db->exec('PRAGMA user_version = 20');
$o = $seite('/fragebogen/', 'lesen');
check(str_contains($o, '#CODE=200') && (int)$db->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION, 'Update');
Warnzeichen::nachtragen($k);
$w = $db->query("SELECT name, warn FROM einladungen WHERE name IN ('Max Alt', 'Max Neben', 'Max Selbst', 'Max Team')")->fetchAll(PDO::FETCH_KEY_PAIR);
check(array_map('intval', $w) == ['Max Alt' => 1, 'Max Neben' => 0, 'Max Selbst' => 1, 'Max Team' => 0], 'nachgetragen: Wartendes und von selbst Abgelegtes, nicht was das Team schon abgelegt hat: ' . json_encode($w));
echo "Warnzeichen im Fragebogen: in Ordnung\n";
