<?php
declare(strict_types=1);
// Modul telefon: Löschfristen in PHP (kurzer Verlauf, Merker der Hausbesuche), Auskunft mit Platzbedarf und Listen mit sehr vielen erledigten Anliegen.
// Was die Pflege in Python löscht, prüfen test_anlage.py und test_t2med.py. Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
use PraxisherzTelefon\{Anlage, Auskunft, Besuchsakte, Kurzverlauf, Vorgaenge};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
ini_set('error_log', '/dev/null');      // die Warnungen „es wird nichts gelöscht“ sind hier gewollt
$viele = max(1200, (int)(getenv('TF_VIELE') ?: 1200));       // großer Bestand von Hand: TF_VIELE=20000
$dir = sys_get_temp_dir() . '/tf-fristen-' . bin2hex(random_bytes(4));
foreach (['daten/besuchsakte', 'schluessel', 'patienten'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Vorgaenge::$austauschHomepage = Vorgaenge::$austauschDokumente = "$dir/keine";
$k = $GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna', 'PRAXISHERZ_RECHTE' => 'vorgaenge,patienten'], "$dir/verbindungen", "$dir/schluessel");
zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711'], 'patient'));
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$jetzt = time();

// ---- Kurzer Verlauf
const ALTER = [10, 120, 250, 400, 900];      // Tage
$rest = static function () use ($k, $max, $jetzt): array {
    foreach (ALTER as $t) Kurzverlauf::merken($k, "v:$t", $max, $jetzt - $t * 86400, ['art' => 'sms']);
    Kurzverlauf::pflege($k, $jetzt);
    $z = (new PDO('sqlite:' . Anlage::$data . '/kurzverlauf.sqlite'))->query('SELECT zeit FROM kurz ORDER BY zeit DESC')->fetchAll(PDO::FETCH_COLUMN);
    return array_map(static fn($x) => intdiv($jetzt - (int)$x, 86400), $z);
};
$einst = static fn(string $s) => file_put_contents(Anlage::$data . '/kurzverlauf.json', $s);
foreach ([[[], [10, 120, 250]], [['telefon.kurzverlauf' => 6], [10, 120]], [['telefon.kurzverlauf' => 24], [10, 120, 250, 400]], [['telefon.kurzverlauf' => 0], ALTER], [null, ALTER], ['{"fristen":', ALTER],
    [['telefon.kurzverlauf' => ['wert' => 6, 'ab' => $jetzt + 3600, 'vorher' => null]], [10, 120, 250]], [['telefon.kurzverlauf' => ['wert' => 'x', 'ab' => 0, 'vorher' => null]], ALTER]] as [$werte, $soll]) {
    fristen_attrappe($werte);
    check(($ist = $rest()) === $soll, 'kurzer Verlauf ' . json_encode($werte) . ': ' . json_encode($ist));
}
fristen_attrappe(['telefon.kurzverlauf' => 6], true); check($rest() === ALTER, 'ruht');
check(count(Kurzverlauf::liste($k, $max)) === 5, 'was noch da ist, steht auch in der Übersicht');

// Früher hier Gewähltes gilt weiter, der Wert der Basis geht vor; eine unlesbare Wahl löscht nichts
fristen_attrappe(); $einst('{"monate":24}'); check($rest() === [10, 120, 250, 400], 'frühere Wahl');
fristen_attrappe(['telefon.kurzverlauf' => 6]); check($rest() === [10, 120], 'Basis vor früherer Wahl');
fristen_attrappe(); $einst('{"mona'); check($rest() === ALTER, 'frühere Wahl unlesbar');

// „aus“ ist nie „unbegrenzt“: löscht alles, merkt nichts; die frühere Wahl überlebt das Aus- und Einschalten
$einst('{"monate":6}'); Kurzverlauf::schalten(false);
Kurzverlauf::merken($k, 'v:x', $max, $jetzt, ['art' => 'sms']);
check(!Kurzverlauf::an() && !is_file(Anlage::$data . '/kurzverlauf.sqlite') && Kurzverlauf::bisher() === 6, 'aus');
check(in_array('nicht gespeichert', array_column(Auskunft::sammeln()['fristen'], 'nach'), true), 'aus, in der Auskunft');
Kurzverlauf::schalten(false); Kurzverlauf::schalten(true); check(Kurzverlauf::an() && Kurzverlauf::bisher() === 6 && $rest() === [10, 120], 'wieder ein');
$einst('{"monate":0}'); check(!Kurzverlauf::an() && Kurzverlauf::bisher() === null, 'aus von früher'); Kurzverlauf::schalten(true);
check(Kurzverlauf::an() && $rest() === [10, 120, 250], 'danach die Vorgabe');

// ---- Merker der Hausbesuche: bleiben immer länger als die Dokumentation in der Basis, sonst stünde sie zweimal in der Akte
$merker = static function (array|string|null $werte, bool $ruht = false) use ($jetzt): array {
    foreach ([300, 380, 420, 900, 5000] as $t) { file_put_contents($f = Anlage::$data . sprintf('/besuchsakte/%016x.json', $t), '{}'); touch($f, $jetzt - $t * 86400); }
    fristen_attrappe($werte, $ruht);
    (new ReflectionMethod(Besuchsakte::class, 'aufraeumen'))->invoke(null, $jetzt);
    return array_map(static fn($f) => (int)hexdec(basename($f, '.json')), glob(Anlage::$data . '/besuchsakte/*.json') ?: []);
};
foreach ([[[], [300, 380]], [['basis.besuchsdoku' => 14], [300, 380]], [['basis.besuchsdoku' => 730], [300, 380, 420, 900]], [['basis.besuchsdoku' => 0], [300, 380, 420, 900, 5000]], [null, [300, 380, 420, 900, 5000]]] as [$werte, $soll])
    check(($ist = $merker($werte)) === $soll, 'Merker ' . json_encode($werte) . ': ' . json_encode($ist));
check(count($merker([], true)) === 5, 'Merker: ruht');

// ---- Sehr viele erledigte Anliegen (unbegrenzt): Liste mit Grenze, der Dienst je Minute liest Altes nicht immer wieder
fristen_attrappe(['telefon.erledigt' => 0]);
$id = Vorgaenge::anlegen($k, ['nummer' => '4711', 'art' => 'sonstiges', 'typ' => 'sonstiges', 'text' => 'Bitte um Rückruf', 'anliegen' => 'Bitte um Rückruf', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'telefon' => '0170 1234567']);
Vorgaenge::verschieben($id, 'erledigt');
$o = Anlage::$data . '/kienzlefon/vorgaenge/erledigt';
$neu = [];
for ($i = 1; $i <= $viele; $i++) {
    $n = preg_replace('/^\d{8}_\d{6}/', date('Ymd_His', $jetzt - $i * 3600), $id);
    $neu[] = $n;
    foreach (['.json.enc', '.stand.json'] as $e) if (is_file("$o/$id$e")) { copy("$o/$id$e", "$o/$n$e"); touch("$o/$n$e", $jetzt - $i * 3600); }
}
$mess = static function (callable $f): array { $t = microtime(true); $r = $f(); return [$r, (int)round((microtime(true) - $t) * 1000)]; };
[$liste, $msListe] = $mess(static fn() => Vorgaenge::liste($k, 'erledigt'));
check(count($liste) === Vorgaenge::ZEIGEN && !isset($liste[0]['fehler']) && in_array($neu[0], array_column($liste, 'id'), true) && !in_array(end($neu), array_column($liste, 'id'), true), 'die zuletzt erledigten');
[, $msErst] = $mess(static fn() => Kurzverlauf::lauf($k, $jetzt));
$db = new PDO('sqlite:' . Anlage::$data . '/kurzverlauf.sqlite');
check((int)$db->query("SELECT COUNT(*) FROM kurz WHERE patient <> ''")->fetchColumn() >= min($viele, 300 * 24) - 5 * 24, 'Zeilen geschrieben');
$stand = static function () use ($db): string { return json_encode($db->query('SELECT COUNT(*), SUM(LENGTH(daten)) FROM kurz')->fetch(PDO::FETCH_NUM)) . hash('sha256', implode('', $db->query('SELECT daten FROM kurz ORDER BY quelle')->fetchAll(PDO::FETCH_COLUMN))); };
$war = $stand(); [, $msDann] = $mess(static fn() => Kurzverlauf::lauf($k, $jetzt + 60)); check($stand() === $war, 'zweiter Lauf schreibt nichts neu, auch nichts älter als 60 Tage');
$s = Vorgaenge::listenStand(); [, $msStand] = $mess(static fn() => Vorgaenge::listenStand());
sleep(1); Vorgaenge::verschieben($neu[0], 'papierkorb'); check(Vorgaenge::listenStand() !== $s, 'Änderung am Ordner wird bemerkt');

// ---- Auskunft und Platzbedarf
foreach ([3, 20] as $t) { $n = date('Ymd_His', $jetzt - $t * 86400) . '_000001'; mkdir(Anlage::$data . "/kienzlefon/spool/ready/$n/audio", 0700, true); file_put_contents(Anlage::$data . "/kienzlefon/spool/ready/$n/audio/anliegen.wav", str_repeat('x', 1000)); }
file_put_contents(Anlage::$data . '/kienzlefon/telefonie-audit.jsonl', json_encode(['zeit' => date('c', $jetzt - 86400)]) . "\nkaputt\n");
fristen_attrappe(['telefon.ton' => 30, 'telefon.erledigt' => 0]);
putenv('PRAXISHERZ_ZAHLEN=1');
[$a, $msAuskunft] = $mess(static fn() => array_column(Auskunft::sammeln()['fristen'], null, 'kennung'));
check($a['telefon.ton']['nach'] === '30 Tagen, wenn erledigt' && $a['telefon.ton']['sicherung'] === false && $a['telefon.erledigt']['nach'] === '' && $a['telefon.papierkorb']['nach'] === '7 Tagen'
    && $a['telefon.wahlprotokoll']['max'] === 365 && $a['telefon.statistik']['nach'] === '24 Monaten' && $a['telefon.anmeldungen']['fest'] !== '', 'Auskunft');
foreach (['erledigt' => count(glob("$o/*.json.enc")), 'papierkorb' => 1, 'ton' => 2, 'wahlprotokoll' => 1, 'statistik' => 0] as $n => $zahl) check(($a["telefon.$n"]['zahlen']['anzahl'] ?? -1) === $zahl, "Platzbedarf $n: " . json_encode($a["telefon.$n"]['zahlen']));
check($a['telefon.ton']['zahlen']['bytes'] === 2000 && $a['telefon.ton']['zahlen']['weg']->{'14'} === 1, 'Ton: Bytes und was bei 14 Tagen wegfiele');
check($a['telefon.kurzverlauf']['zahlen']['anzahl'] > 0, 'Platzbedarf kurzer Verlauf');
echo "Telefon Löschfristen: in Ordnung ($viele erledigte: Liste $msListe ms, Dienst $msErst ms, dann $msDann ms, Stand $msStand ms, Auskunft $msAuskunft ms)\n";
