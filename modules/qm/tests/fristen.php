<?php
declare(strict_types=1);
// Löschfristen: je Löschstelle dieselben Fälle (tests/fristen_faelle.php), dazu Übersicht mit Platzbedarf. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzQm\{Auskunft, Brett, Dateien, Diskussion, Import, Kuehl, Lektionen, Speicher, Teamecke};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/qm-fristen-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$pdo = Speicher::pdo(); $f = qm_modul()->fristen(); $jetzt = time(); $nr = 0;
$tun = static function (string $sql, array $w = []) use ($pdo): void { $pdo->prepare($sql)->execute($w); };
$faelle = static function (string $name, string $tabelle, Closure $neu, Closure $loeschen, array $mehr = [], mixed ...$rest) use ($f, $jetzt, $pdo): void {
    fristen_faelle($f, 'qm', $name, $jetzt, $mehr + ['neu' => $neu, 'zahl' => static fn(): int => (int)$pdo->query("SELECT COUNT(*) FROM $tabelle")->fetchColumn(), 'leeren' => static fn() => $pdo->exec("DELETE FROM $tabelle"), 'loeschen' => $loeschen], ...$rest);
};
$aushang = static fn(int $z) => $tun("INSERT INTO brett (titel, bis, stand, login, name, angelegt) VALUES ('Beispiel', ?, 'aktiv', 'anna', 'Anna Muster', ?)", [date('Y-m-d', $z), $z]);
$danke = static fn(int $z) => $tun("INSERT INTO team_danke (login, name, an_login, an_name, text, angelegt) VALUES ('anna', 'Anna Muster', 'ben', 'Ben Beispiel', 'Danke', ?)", [$z]);
$frage = static fn(int $z) => $tun("INSERT INTO team_fragen (art, frage, login, name, angelegt) VALUES ('woche', 'Kaffee oder Tee?', 'anna', 'Anna Muster', ?)", [$z]);
$thema = static fn(int $z) => $tun("INSERT INTO diskussionen (titel, login, name, angelegt, letzte, stand, fertig_am) VALUES ('Beispiel', 'anna', 'Anna Muster', ?, ?, 'fertig', ?)", [$z, $z, $z]);
$nachweis = static fn(int $z) => $tun("INSERT INTO lektion_nachweise (lektion, titel, login, name, art, am) VALUES (1, 'Beispiel', 'anna', 'Anna Muster', 'theorie', ?)", [$z]);
$wert = static fn(int $z) => $tun('INSERT INTO kuehl_werte (kuehlschrank, zeit, wert) VALUES (1, ?, 50)', [$z]);
$faelle('brett', 'brett', $aushang, static fn() => Brett::aufraeumen());
foreach (['team_danke' => $danke, 'team_fragen' => $frage] as $t => $neu) $faelle('teamecke', $t, $neu, static fn() => Teamecke::aufraeumen($jetzt));
$faelle('diskussionen', 'diskussionen', $thema, static fn() => Diskussion::aufraeumen($jetzt));
$faelle('nachweise', 'lektion_nachweise', $nachweis, static fn() => Lektionen::aufraeumen($jetzt));
// Kühlschrank: ganze Monate, einmal am Tag; früher stand die Frist im Modul (kuehl_jahre)
$pdo->exec("INSERT INTO kuehlschraenke (id, name, angelegt) VALUES (1, 'Labor', 1)");
$neuerTag = static function () use ($pdo): void { $pdo->exec('DELETE FROM kuehl_werte'); Kuehl::einstSetzen('kuehl_aufgeraeumt', ''); Kuehl::einstSetzen('kuehl_werte_ab', '0'); };
$faelle('kuehl_werte', 'kuehl_werte', $wert, static fn() => Kuehl::aufraeumen(), ['leeren' => $neuerTag, 'alt' => static fn(?int $w) => Kuehl::einstSetzen('kuehl_jahre', $w === null ? '' : (string)$w)], 32 * 86400, 3);

// Offenes bleibt immer
$pdo->exec("INSERT INTO diskussionen (titel, login, name, angelegt, letzte) VALUES ('offen', 'anna', 'Anna Muster', 1, 1)");
Diskussion::aufraeumen(); check((int)$pdo->query('SELECT COUNT(*) FROM diskussionen')->fetchColumn() === 1, 'offene Diskussion bleibt'); $pdo->exec('DELETE FROM diskussionen');

// Feste Frist für Zwischendateien: gilt auch ohne Datei der Basis
fristen_attrappe(null); $tmp = Speicher::ordner('tmp');
foreach (['datei-alt' => 2, 'datei-neu' => 0, 'upload-alt' => 2, 'upload-neu' => 0] as $n => $tage) { file_put_contents("$tmp/$n", 'x'); touch("$tmp/$n", $jetzt - $tage * 86400); }
Dateien::aufraeumen(); Import::aufraeumen();
check(array_map('basename', glob("$tmp/*")) === ['datei-neu', 'upload-neu'], 'Zwischendateien nach einem Tag'); fristen_attrappe();

// Übersicht: Zahl und Platz nur, wenn die Basis danach fragt
foreach ([2, 3] as $tage) foreach ([$aushang, $danke, $thema, $nachweis, $wert] as $neu) $neu($jetzt - $tage * 86400);
$zeilen = static fn(): array => array_column(array_filter(Auskunft::sammeln()['fristen'], static fn(array $z): bool => isset($z['kennung'])), null, 'kennung');
check(array_filter(array_column($zeilen(), 'zahlen')) === [], 'ohne Auftrag wird nichts gezählt');
putenv('PRAXISHERZ_ZAHLEN=1'); $z = $zeilen();
foreach (['kuehl_werte', 'brett', 'teamecke', 'diskussionen', 'nachweise'] as $n) check(($z["qm.$n"]['zahlen']['anzahl'] ?? 0) === 2 && $z["qm.$n"]['zahlen']['bytes'] > 0, "qm.$n: " . json_encode($z["qm.$n"]['zahlen'] ?? null));
check(isset($z['qm.import']) && count($z) === 6, 'alle Fristen');
echo "qm Löschfristen: in Ordnung\n";
