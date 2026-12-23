<?php
declare(strict_types=1);
// Modul Sono: Teil an der Übersicht des Patienten (src/Uebersicht.php) – Stand, Rechte, nie raten, nichts aus dem Befund, schnell bei vielen Untersuchungen. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSono\{Karte, Speicher, Studien, Uebersicht};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/so-ueb-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/keine";
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$p = PraxisherzKarte::patient($max);
$recht = ['auftrag' => true, 'befund' => false];
$db = Speicher::pdo();
$neu = static function (array $wer, string $art, string $status, string $tag, array $mehr = []) use ($db): int {
    $id = Studien::anlegen($wer + ['name' => trim($wer['vorname'] . ' ' . $wer['nachname'])], $art, 0, 'hand', 'Carla Muster');
    foreach (['status' => $status, 'erstellt' => strtotime($tag)] + $mehr as $f => $w) $db->prepare("UPDATE studien SET $f = ? WHERE id = ?")->execute([$w, $id]);
    return $id;
};
check(Uebersicht::daten($recht, '/sono', $p) === ['offen' => [], 'verlauf' => []], 'leer');
$a = $neu($max, 'abdomen', 'bilder', 'today 08:05');
$neu($max, 'schilddruese', 'uebertragen', '-7 days 10:00', ['befund_von' => 'Dr. med. Erika Beispiel', 'befund' => 'Geheimer Befund', 'kontext' => 'ctx-1']);
$neu(['nummer' => '0004711'] + $max, 'echo', 'uebertragen', '-20 days 10:00', ['befund_von' => 'Dr. med. Erika Beispiel', 'nummer' => '0004711']);
$neu(['nummer' => ''] + $max, 'frei', 'uebertragen', '-400 days 10:00', ['quelle' => 'import', 'erstellt_von' => '']);
$neu(['nummer' => '4712'] + $max, 'carotis', 'bilder', 'today 09:00');                               // andere Nummer, sonst gleich: nicht dieser Patient
$neu(['nummer' => '', 'vorname' => 'Eva'] + $max, 'venen', 'bilder', 'today 09:00');                 // gleiches Geburtsdatum
$neu($max, 'thorax', 'abgebrochen', 'today 09:00');
$d = Uebersicht::daten($recht, '/sono', $p);
check(count($d['offen']) === 1 && $d['offen'][0]['titel'] === 'Sono Abdomen' && $d['offen'][0]['stand'] === 'Befund fehlt' && $d['offen'][0]['stufe'] === 'warn' && $d['offen'][0]['text'] === 'heute 08:05 · von Carla Muster'
    && $d['offen'][0]['link'] === "/sono/?id=$a", 'offen: ' . json_encode($d['offen'], JSON_UNESCAPED_UNICODE));
check(array_column($d['verlauf'], 'titel') === ['Sono Schilddrüse', 'Echokardiographie', 'Sono'] && array_column($d['verlauf'], 'stand') === ['übertragen', 'abgeschlossen', 'Bilder'] && $d['verlauf'][0]['text'] === 'Dr. med. Erika Beispiel', 'verlauf: ' . json_encode($d['verlauf'], JSON_UNESCAPED_UNICODE));
check(!preg_match('/Geheim|(?<!\d)4711(?!\d)|Mustermann|(?<!\d)1970(?!\d)/', (string)json_encode($d)), 'kein Befund, keine Patientendaten');
check(Uebersicht::daten(['auftrag' => false, 'befund' => false], '/sono', $p) === ['offen' => [], 'verlauf' => []], 'ohne Recht nichts');
check(count(Karte::zeilen($recht, '/sono', $p, '')) === 1 && Karte::zeilen($recht, '/sono', $p, (string)$a) === [], 'Patientenkarte unverändert');
check(count(Uebersicht::daten($recht, '/sono', ['nur_nummer' => true] + $p)['verlauf']) === 2, 'Namensvetter: nur mit Patientennummer');
$db->exec("UPDATE studien SET status = 'befund', fehler = 'T2med antwortet nicht' WHERE id = $a");
check(Uebersicht::daten($recht, '/sono', $p)['offen'][0]['stand'] === 'nicht übertragen', 'Übertragung gescheitert');

// Viele Untersuchungen: gezielt gesucht, nicht alles gelesen
$db->beginTransaction();
$s = $db->prepare("INSERT INTO studien (nr, uid, art, quelle, nummer, name, vorname, nachname, geburtsdatum, status, erstellt, befund) VALUES (?, ?, 'abdomen', 'hand', ?, ?, 'Anna', ?, ?, ?, ?, ?)");
for ($i = 0; $i < 40000; $i++) $s->execute(["V$i", "v.$i", (string)(10000 + $i % 20000), "Anna Beispiel$i", "Beispiel$i", date('Y-m-d', -1000000000 + ($i % 20000) * 86400), $i % 50 ? 'uebertragen' : 'bilder', time() - $i * 600, str_repeat('x', 2000)]);
$db->commit();
$t = microtime(true);
$e = Uebersicht::daten($recht, '/sono', $p); Karte::zeilen($recht, '/sono', $p, '');
$ms = (microtime(true) - $t) * 1000;
check(count($e['verlauf']) === 3 && $ms < 100, sprintf('zu langsam: %.1f ms', $ms));
printf("Sono, Übersicht des Patienten: in Ordnung (%.1f ms bei 40.000 Untersuchungen)\n", $ms);
