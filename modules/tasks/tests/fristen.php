<?php
declare(strict_types=1);
// Löschfristen: je Löschstelle dieselben Fälle (tests/fristen_faelle.php), dazu Übersicht mit Platzbedarf. Nur erfundene Daten.
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
date_default_timezone_set('Europe/Berlin');
require dirname(__DIR__) . '/src/bootstrap.php';
tk_modul();
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzTasks\{Ablaeufe, Auftraege, Aufgaben, Auskunft, Bestellung, Notizen, Speicher, Uebernahme};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/tasks-fristen-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$pdo = Speicher::pdo(); $pdo->exec('PRAGMA foreign_keys = OFF');
$f = tk_modul()->fristen(); $jetzt = time(); $nr = 0;
$tun = static function (string $sql, array $w = []) use ($pdo): void { $pdo->prepare($sql)->execute($w); };
$faelle = static function (string $name, string $tabelle, Closure $neu, Closure $loeschen) use ($f, $jetzt, $pdo): void {
    fristen_faelle($f, 'tasks', $name, $jetzt, ['neu' => $neu, 'zahl' => static fn(): int => (int)$pdo->query("SELECT COUNT(*) FROM $tabelle")->fetchColumn(), 'leeren' => static fn() => $pdo->exec("DELETE FROM $tabelle"), 'loeschen' => static fn() => $loeschen($jetzt)]);
};
$notiz = static fn(int $z) => $tun("INSERT INTO notizen (platz, text, login, name, zeit, erledigt) VALUES (1, 'Papier auffüllen', 'anna', 'Anna Muster', ?, ?)", [$z, $z]);
$bestellt = static fn(int $z) => $tun("INSERT INTO bestellungen (artikel, menge, login, name, zeit, bestellt) VALUES (1, 2, 'anna', 'Anna Muster', ?, ?)", [$z, $z]);
$auftrag = static fn(int $z, string $art = 'auftrag', int $fertig = 1) => $tun("INSERT INTO auftraege (art, text, von, von_name, zeit, erledigt) VALUES (?, 'Regal prüfen', 'anna', 'Anna Muster', ?, ?)", [$art, $z, $fertig * $z]);
$haken = static function (int $z) use ($tun, &$nr): void { $tun("INSERT INTO erledigt (aufgabe, periode, login, name, kuerzel, zeit) VALUES (1, ?, 'anna', 'Anna Muster', 'AM', ?)", ['p' . ++$nr, $z]); };
$wahl = static fn(int $z) => $tun("INSERT INTO wahl (login, datum, platz) VALUES ('anna', ?, 1)", [date('Y-m-d', $z)]);
$faelle('notizen', 'notizen', $notiz, Notizen::aufraeumen(...));
$faelle('bestellungen', 'bestellungen', $bestellt, Bestellung::aufraeumen(...));
$faelle('auftraege', 'auftraege', $auftrag, Auftraege::aufraeumen(...));
$faelle('nachrichten', 'auftraege', static fn(int $z) => $auftrag($z, 'nachricht', 0), Auftraege::aufraeumen(...));
$faelle('erledigt', 'erledigt', $haken, Aufgaben::aufraeumen(...));
$faelle('wahl', 'wahl', $wahl, Aufgaben::aufraeumen(...));

// Offenes bleibt immer, gleich wie alt
$pdo->exec("INSERT INTO notizen (platz, text, login, name, zeit) VALUES (1, 'offen', 'anna', 'Anna Muster', 1)"); $auftrag(1, 'auftrag', 0);
$pdo->exec("INSERT INTO bestellungen (artikel, menge, login, name, zeit) VALUES (1, 2, 'anna', 'Anna Muster', 1)");
Notizen::aufraeumen(); Auftraege::aufraeumen(); Bestellung::aufraeumen();
foreach (['notizen', 'auftraege', 'bestellungen'] as $t) { check((int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn() === 1, "$t: Offenes bleibt"); $pdo->exec("DELETE FROM $t"); }

// Feste Frist: gilt auch ohne Datei der Basis
$pdo->exec("INSERT INTO uebernahme (datum, aufgabe, login, name, zeit) VALUES ('" . date('Y-m-d', $jetzt - 20 * 86400) . "', 1, 'ben', 'Ben', 1), ('" . date('Y-m-d', $jetzt - 10 * 86400) . "', 1, 'ben', 'Ben', 1)");
fristen_attrappe(null); Uebernahme::aufraeumen(); check((int)$pdo->query('SELECT COUNT(*) FROM uebernahme')->fetchColumn() === 1, 'Übernahmen nach 14 Tagen');

// Durchgänge von Abläufen: eigene Frist je Ablauf, ruhen aber nach dem Zurückspielen einer Sicherung mit
fristen_attrappe([], true);
$pdo->exec("INSERT INTO ablaeufe (titel, art, ziel, intervall, start, erstellt, loesch_tage) VALUES ('Beispiel', 'alle', 0, 'bedarf', '2027-01-01', 1, 30)"); $aid = (int)$pdo->lastInsertId();
$tun("INSERT INTO ablauf_laeufe (ablauf, schluessel, begonnen, fertig, nummer) VALUES (?, 'b1', 1, ?, '4711')", [$aid, $jetzt - 40 * 86400]);
check(Ablaeufe::aufraeumen() === 0, 'Abläufe ruhen'); fristen_attrappe(); check(Ablaeufe::aufraeumen() === 1, 'danach gelöscht');

// Übersicht: alle Fristen mit Zahl und Platz, aber nur, wenn die Basis danach fragt
foreach ([2, 3] as $tage) { $notiz($jetzt - $tage * 86400); $bestellt($jetzt - $tage * 86400); $auftrag($jetzt - $tage * 86400); $auftrag($jetzt - $tage * 86400, 'nachricht', 0); $haken($jetzt - $tage * 86400); $wahl($jetzt - $tage * 86400); }
$zeilen = static fn(): array => array_column(array_filter(Auskunft::sammeln()['fristen'], static fn(array $z): bool => isset($z['kennung'])), null, 'kennung');
check(array_filter(array_column($zeilen(), 'zahlen')) === [], 'ohne Auftrag wird nichts gezählt');
putenv('PRAXISHERZ_ZAHLEN=1'); $z = $zeilen();
check(array_keys($z) === array_map(static fn(string $n): string => "tasks.$n", ['notizen', 'bestellungen', 'auftraege', 'nachrichten', 'erledigt', 'wahl', 'uebernahme']), 'alle Fristen: ' . implode(' ', array_keys($z)));
foreach ($z as $n => $x) check(($x['zahlen']['anzahl'] ?? 0) === ($n === 'tasks.uebernahme' ? 1 : 2) && $x['zahlen']['bytes'] > 0, "$n: " . json_encode($x['zahlen']));
echo "tasks Löschfristen: in Ordnung\n";
