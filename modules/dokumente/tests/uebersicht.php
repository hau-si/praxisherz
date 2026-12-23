<?php
declare(strict_types=1);
// Modul Dokumente: Teil an der Übersicht des Patienten (src/Uebersicht.php) – Stand, Rechte, nie raten, kein Betreff, Post an den Patienten, schnell. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Karte, Speicher, Uebersicht};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/dk-ueb-' . bin2hex(random_bytes(4));
foreach (['daten', 'personal'] as $o) mkdir("$dir/$o", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
putenv("PRAXISHERZ_DOKUMENTE_PERSONAL=$dir/personal");
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/keine";
$p = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
$mfa = ['eingang' => true, 'vidieren' => false, 'fax' => true];
$arzt = ['eingang' => false, 'vidieren' => true, 'fax' => false];
$db = Speicher::pdo();
$ein = static function (string $tabelle, array $f) use ($db): int {
    $db->prepare("INSERT INTO $tabelle (" . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return (int)$db->lastInsertId();
};
$tag = static fn(int $n): int => strtotime("-$n days 10:00");
$neu = static fn(array $f): int => $ein('dokumente', $f + ['quelle' => 'fax', 'eingang' => $tag(1), 'datei' => 'x.pdf', 'status' => 'offen', 'art' => 'facharzt', 'betreff' => 'Geheimer Betreff', 'text' => 'Geheim', 'p_vorname' => 'Max', 'p_nachname' => 'Mustermann', 'p_geb' => '1970-04-01', 'p_nummer' => '4711', 'p_stand' => 'gefunden']);
check(Uebersicht::daten($mfa, 'carla', $p) === ['offen' => [], 'verlauf' => []], 'leer');
$a = $neu(['art' => 'krankenhaus', 'dringend' => 1]);
$b = $neu(['status' => 'arzt', 'arzt' => 'berta', 'arzt_name' => 'Dr. Berta Beispiel', 'eingang' => $tag(2)]);
$neu(['wieder' => date('Y-m-d', strtotime('+12 days')), 'art' => 'labor', 'eingang' => $tag(3)]);
$c = $neu(['status' => 'erledigt', 'kurz' => 'Kardiologie', 'vidiert_von' => 'berta', 'vidiert_name' => 'Dr. Berta Beispiel', 'vidiert_zeit' => $tag(9), 'abgelegt' => $tag(8), 'erledigt' => $tag(8), 'erledigt_von' => 'Carla', 'eingang' => $tag(11)]);
$neu(['status' => 'erledigt', 'art' => 'sonstiges', 'erledigt' => $tag(20), 'erledigt_von' => 'Carla', 'p_nummer' => '', 'eingang' => $tag(21)]);
$neu(['p_nummer' => '4712']); $neu(['p_nummer' => '', 'p_vorname' => 'Eva']); $neu(['status' => 'papierkorb']); $neu(['art' => 'werbung']);
$neu(['p_stand' => 'ki', 'kern' => json_encode(['sicher' => ['patient' => 'mittel']])]);         // KI nicht sicher
$neu(['mail_ordner' => 1, 'status' => 'erledigt', 'erledigt' => $tag(2)]);                       // E-Mail: steht im Telefon
$ein('aufgaben', ['dokument' => $b, 'text' => 'Termin vereinbaren', 'erstellt' => time(), 'von' => 'Berta', 'faellig' => date('Y-m-d')]);
$json = static fn(array $w): string => (string)json_encode($w + ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'quelle' => 'telefonbuch'], JSON_UNESCAPED_UNICODE);
$fax = static fn(array $f): int => $ein('faxe', $f + ['datei' => 'y.pdf', 'titel' => 'Geheimer Titel', 'erstellt' => $tag(4), 'von' => 'Carla', 'weg' => 'mail', 'patient' => $json([])]);
$g = $fax(['status' => 'gesendet', 'fertig' => $tag(4)]); $f = $fax(['status' => 'fehler', 'erstellt' => $tag(5)]); $fax(['status' => 'gesendet', 'patient' => $json(['nummer' => '24711'])]); $fax(['status' => 'abgebrochen']);
$fax(['status' => 'gesendet', 'fertig' => $tag(30), 'patient' => $json(['nummer' => ''])]); $fax(['status' => 'gesendet', 'patient' => '']);
$d = Uebersicht::daten($mfa, 'carla', $p);
$o = array_map(static fn($z) => $z['titel'] . '|' . $z['stand'] . '|' . $z['stufe'], $d['offen']);
check($o === ['Krankenhausbrief|dringend|err', 'Facharztbrief|beim Arzt|info', 'Laborbericht|am ' . date('d.m.', strtotime('+12 days')) . '|', 'Termin vereinbaren|bis heute|warn', 'E-Mail an den Patienten|nicht gesendet|err'], 'offen: ' . json_encode($d['offen'], JSON_UNESCAPED_UNICODE));
check($d['offen'][0]['text'] === 'Fax, gestern 10:00' && str_ends_with($d['offen'][1]['text'], 'bei Dr. Berta Beispiel') && $d['offen'][0]['link'] === "/dokumente/?id=$a" && $d['offen'][4]['link'] === "/dokumente/ausgang?id=$f", 'woher und bei wem');
check(array_map(static fn($z) => $z['titel'] . '|' . $z['stand'], $d['verlauf']) === ['E-Mail an den Patienten|gesendet', 'Facharztbrief Kardiologie|in der Akte', 'Dokument|erledigt', 'E-Mail an den Patienten|gesendet'] && $d['verlauf'][1]['text'] === 'vidiert von Dr. Berta Beispiel'
    && $d['verlauf'][1]['link'] === "/dokumente/?id=$c" && $d['verlauf'][0]['link'] === "/dokumente/ausgang?bereich=gesendet&id=$g", 'verlauf: ' . json_encode($d['verlauf'], JSON_UNESCAPED_UNICODE));
check(!preg_match('/Geheim|(?<!\d)4711(?!\d)|Mustermann|(?<!\d)1970(?!\d)/', (string)json_encode($d)), 'kein Betreff, keine Patientendaten');
// Rechte: nur vidieren = Vorgelegtes und selbst Vidiertes; ohne „fax“ keine Post
$v = Uebersicht::daten($arzt, 'berta', $p);
check($v['offen'][0]['titel'] === 'Facharztbrief' && $v['offen'][0]['link'] === "/dokumente/vidieren?id=$b" && array_column($v['verlauf'], 'titel') === ['Facharztbrief Kardiologie'] && $v['verlauf'][0]['link'] === '', 'Ärztin: ' . json_encode($v, JSON_UNESCAPED_UNICODE));
$fremd = Uebersicht::daten($arzt, 'clara', $p);
check($fremd['verlauf'] === [] && !in_array('Facharztbrief', array_column($fremd['offen'], 'titel'), true), 'andere Ärztin sieht nichts Fremdes: ' . json_encode($fremd, JSON_UNESCAPED_UNICODE));
check(Uebersicht::daten(['eingang' => false, 'vidieren' => false, 'fax' => false], 'x', $p) === ['offen' => [], 'verlauf' => []], 'ohne Recht nichts');
check(count(Karte::zeilen($mfa, 'carla', $p, '')) === 3, 'Patientenkarte unverändert: ' . json_encode(Karte::zeilen($mfa, 'carla', $p, ''), JSON_UNESCAPED_UNICODE));

$db->beginTransaction();
for ($i = 0; $i < 20000; $i++) $neu(['p_vorname' => 'Anna', 'p_nachname' => "Beispiel$i", 'p_nummer' => (string)(10000 + $i), 'p_geb' => date('Y-m-d', -1000000000 + $i * 86400), 'text' => str_repeat('Text ', 1200), 'status' => $i % 20 ? 'erledigt' : 'offen', 'eingang' => time() - $i * 600]);
for ($i = 0; $i < 5000; $i++) $fax(['status' => 'gesendet', 'patient' => $json(['nummer' => (string)(10000 + $i), 'geburtsdatum' => date('Y-m-d', -1000000000 + $i * 86400)])]);
$db->commit();
$t = microtime(true);
$e = Uebersicht::daten($mfa, 'carla', $p); Karte::zeilen($mfa, 'carla', $p, '');
$ms = (microtime(true) - $t) * 1000;
check(count($e['verlauf']) === 4 && $ms < 100, sprintf('zu langsam: %.1f ms', $ms));
printf("Dokumente, Übersicht des Patienten: in Ordnung (%.1f ms bei 20.000 Dokumenten und 5.000 E-Mails)\n", $ms);
