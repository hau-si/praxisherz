<?php
declare(strict_types=1);
// Modul Signatur: Teil an der Übersicht des Patienten (src/Uebersicht.php) – Stand, Rechte, nie raten, kein Vertragstext, Einwilligungen nach dem Löschen des Vorgangs, schnell. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSignatur\{Daten, Karte, Seite, Speicher, Uebersicht};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/sg-ueb-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/keine";
$p = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
$db = Seite::pdo();
$neu = static function (array $f) use ($db): int {
    $f += ['art' => 'aufklaerung', 'titel' => 'Aufklärung Belastungs-EKG', 'text' => 'Geheimer Vertragstext', 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'status' => 'wartet', 'erstellt' => time() - 60, 'erstellt_von' => 'Carla'];
    $db->prepare('INSERT INTO vorgaenge (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return (int)$db->lastInsertId();
};
check(Uebersicht::daten(true, '/signatur', $p) === ['offen' => [], 'verlauf' => []], 'leer');
$tag = static fn(int $n): int => strtotime("-$n days 10:00");
$a = $neu(['erstellt' => $tag(1)]);
$alt = $neu(['status' => 'fehler', 'erstellt' => $tag(12), 'titel' => 'IGeL-Vertrag']);
$u = $neu(['status' => 'uebertragen', 'erstellt' => $tag(5), 'unterschrieben' => $tag(5), 'titel' => 'Datenschutz', 'nummer' => '', 'vorname' => '', 'nachname' => '']);
$neu(['status' => 'unterschrieben', 'erstellt' => $tag(6), 'unterschrieben' => $tag(6), 'ablage' => 'manuell', 'nummer' => '0004711', 'geburtsdatum' => '']);
$neu(['nummer' => '4712']); $neu(['nummer' => '', 'vorname' => 'Eva', 'patient' => 'Eva Mustermann']); $neu(['status' => 'abgebrochen']); $neu(['archiviert' => 1]); $neu(['quelle' => 'personal']); $neu(['quelle' => Daten::ART]);
// Vorgang schon gelöscht, die Einwilligung ist gemerkt
[$hn, $hp] = Karte::werte('4711', 'Max', 'Mustermann', '1970-04-01');
$ein = $db->prepare('INSERT INTO einwilligungen (vorgang_id, schluessel, vorlage_id, original, titel, unterschrieben, bis, nummer_hash, person_hash, widerrufen) VALUES (?, ?, 1, 1, ?, ?, ?, ?, ?, ?)');
$ein->execute([9001, 'h:x', 'Datenschutz', $tag(200), time() + 86400, $hn, $hp, 0]);
$ein->execute([9002, 'h:x', 'Versand und Einwilligung', $tag(300), time() - 1, '', $hp, $tag(100)]);
$ein->execute([$u, 'h:x', 'Datenschutz', $tag(5), time() + 86400, $hn, $hp, 0]);                 // Vorgang noch da: nicht doppelt
$d = Uebersicht::daten(true, '/signatur', $p);
check(array_column($d['offen'], 'titel') === ['Aufklärung Belastungs-EKG', 'IGeL-Vertrag'] && array_column($d['offen'], 'stand') === ['noch offen', 'fehlgeschlagen'] && array_column($d['offen'], 'link') === ["/signatur/#v-$a", '/signatur/vorgaenge'], 'offen: ' . json_encode($d['offen'], JSON_UNESCAPED_UNICODE));
check(array_column($d['verlauf'], 'stand') === ['in der Akte', 'unterschrieben', 'unterschrieben', 'widerrufen'] && $d['verlauf'][1]['text'] === 'noch nicht in der Akte' && $d['verlauf'][0]['link'] === "/signatur/ansehen/$u" && $d['verlauf'][2]['link'] === '', 'verlauf: ' . json_encode($d['verlauf'], JSON_UNESCAPED_UNICODE));
check(!preg_match('/Geheim|(?<!\d)4711(?!\d)|Mustermann|(?<!\d)1970(?!\d)/', (string)json_encode($d)), 'kein Vertragstext, keine Patientendaten');
check(Uebersicht::daten(false, '/signatur', $p) === ['offen' => [], 'verlauf' => []], 'ohne Recht nichts');
check(count(Karte::zeilen(true, '/signatur', $p, '')) === 2 && count(Karte::zeilen(true, '/signatur', $p, (string)$a)) === 1, 'Patientenkarte unverändert');

$db->beginTransaction();
for ($i = 0; $i < 10000; $i++) $neu(['patient' => "Anna Beispiel$i", 'vorname' => 'Anna', 'nachname' => "Beispiel$i", 'nummer' => (string)(10000 + $i), 'geburtsdatum' => date('d.m.Y', -1000000000 + $i * 86400), 'text' => str_repeat('Text ', 1500), 'status' => $i % 10 ? 'uebertragen' : 'wartet', 'unterschrieben' => time() - $i]);
for ($i = 0; $i < 20000; $i++) $ein->execute([10000 + $i * 3, 'p:' . $i, 'Datenschutz', time() - $i, time() + 86400, hash('sha256', "n$i"), hash('sha256', "p$i"), 0]);
$db->commit();
$t = microtime(true);
$e = Uebersicht::daten(true, '/signatur', $p); Karte::zeilen(true, '/signatur', $p, ''); Karte::mehr(true, '/signatur', $p);
$ms = (microtime(true) - $t) * 1000;
check(count($e['verlauf']) === 4 && $ms < 100, sprintf('zu langsam: %.1f ms', $ms));
printf("Signatur, Übersicht des Patienten: in Ordnung (%.1f ms bei 10.000 Vorgängen und 20.000 Einwilligungen)\n", $ms);
