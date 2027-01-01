<?php
declare(strict_types=1);
// Modul Fragebogen: Teil an der Übersicht des Patienten (src/Uebersicht.php) – Stand, Rechte, nie raten, keine Antworten, schnell bei vielen Bögen. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Daten, Geri, Karte, Mappe, Speicher, Uebersicht};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-ueb-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/keine";
$p = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
$recht = ['lesen' => true, 'einladen' => false];
$db = Speicher::pdo();
$neu = static function (string $id, array $f) use ($db): void {
    $f += ['id' => $id, 'bogen_id' => 1, 'titel' => 'Rauchen', 'bogen' => str_repeat('{}', 12000), 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'schluessel' => 'x', 'geheim' => 'x', 'status' => 'offen', 'wege' => 'sms', 'ablauf' => time() + 86400, 'erstellt' => time() - 60, 'geaendert' => time()];
    $db->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
};
check(Uebersicht::daten($recht, '/fragebogen', $p) === ['offen' => [], 'verlauf' => []], 'leer');
$tag = static fn(int $n): int => strtotime("-$n days 10:00");
$neu('A', ['erstellt' => $tag(3)]);
$neu('B', ['titel' => 'Aufnahmebogen', 'status' => 'ausgefuellt', 'ausgefuellt' => $tag(1), 'geb_ok' => 0, 'antworten' => 'Geheim', 'nummer' => '', 'erstellt' => $tag(4)]);
$neu('C', ['status' => 'abgelegt', 'abgelegt' => $tag(10), 'abgelegt_von' => 'Carla Muster', 'erstellt' => $tag(12)]);
$neu('D', ['status' => 'abgelaufen', 'geaendert' => $tag(8), 'erstellt' => $tag(22)]);
$neu('E', ['status' => 'ausgefuellt', 'ausgefuellt' => $tag(20), 'archiviert' => 1]);
$neu('F', ['nummer' => '4712']);                                       // anderer Patient
$neu('G', ['nummer' => '', 'name' => 'Eva Mustermann']);               // gleiches Geburtsdatum
$neu('H', ['vertretung' => Daten::MARKE]);                             // „Daten prüfen“ und Vertretungsanfragen sind keine Fragebögen
$d = Uebersicht::daten($recht, '/fragebogen', $p);
check(array_column($d['offen'], 'titel') === ['Fragebogen Rauchen', 'Aufnahmebogen'] && array_column($d['offen'], 'stand') === ['noch offen', 'bitte prüfen'] && $d['offen'][0]['text'] === 'per SMS geschickt, ' . date(date('Y', $tag(3)) === date('Y') ? 'd.m.' : 'd.m.Y', $tag(3))
    && $d['offen'][0]['link'] === '/fragebogen/?reiter=verschickt&id=A' && $d['offen'][1]['stufe'] === 'warn', 'offen: ' . json_encode($d['offen'], JSON_UNESCAPED_UNICODE));
check(array_column($d['verlauf'], 'stand') === ['nicht ausgefüllt', 'in der Akte', 'ausgefüllt'] && $d['verlauf'][1]['text'] === 'abgelegt von Carla Muster' && str_contains($d['verlauf'][2]['link'], 'reiter=archiv'), 'verlauf: ' . json_encode($d['verlauf'], JSON_UNESCAPED_UNICODE));
check(!preg_match('/Geheim|(?<!\d)4711(?!\d)|Mustermann|(?<!\d)1970(?!\d)/', (string)json_encode($d)), 'keine Antworten, keine Patientendaten');
check(Uebersicht::daten(['lesen' => false, 'einladen' => false], '/fragebogen', $p) === ['offen' => [], 'verlauf' => []], 'ohne Recht nichts');
check(count(Karte::zeilen($recht, '/fragebogen', $p, '')) === 2, 'Patientenkarte unverändert');
// Geri-Assessment: Datum, Stand und wer, nie Werte; nur mit dem Recht auf die Scores
mkdir("$dir/schluessel"); file_put_contents("$dir/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel");
$gp = Mappe::patient(['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'quelle' => 'telefonbuch']);
Geri::speichern($k, $gp, ['alltag' => array_fill_keys(array_keys(Geri::ALLTAG), 1), 'tug' => 33.3, 'stuerze' => 1, 'uhr' => 5], 'Carla Muster', 0, [], $tag(5));
$g = Uebersicht::daten(['lesen' => false, 'einladen' => false, 'scores' => true], '/fragebogen', $p, $k);
check($g['offen'] === [] && count($g['verlauf']) === 1 && $g['verlauf'][0]['titel'] === 'Geri-Assessment' && $g['verlauf'][0]['link'] === '/fragebogen/scores?geri=1' && $g['verlauf'][0]['stand'] === 'gespeichert' && !str_contains((string)json_encode($g), '33'), 'Geri-Assessment: ' . json_encode($g, JSON_UNESCAPED_UNICODE));
check(count(Uebersicht::daten($recht, '/fragebogen', $p, $k)['verlauf']) === 3, 'ohne das Recht auf Scores kein Geri-Assessment');

$db->beginTransaction();
for ($i = 0; $i < 5000; $i++) $neu("V$i", ['name' => "Anna Beispiel$i", 'nummer' => (string)(10000 + $i), 'geburtsdatum' => date('Y-m-d', -1000000000 + $i * 86400), 'status' => $i % 25 ? 'abgelegt' : 'offen', 'erstellt' => time() - $i * 600]);
$db->commit();
$t = microtime(true);
$e = Uebersicht::daten($recht, '/fragebogen', $p);
$ms = (microtime(true) - $t) * 1000;
$t = microtime(true); Karte::zeilen($recht, '/fragebogen', $p, ''); $karte = (microtime(true) - $t) * 1000;
check(count($e['verlauf']) === 3 && $ms + $karte < 100, sprintf('zu langsam: %.1f + %.1f ms', $ms, $karte));
printf("Fragebogen, Übersicht des Patienten: in Ordnung (%.1f ms, Karte %.1f ms bei 5.000 Bögen)\n", $ms, $karte);
