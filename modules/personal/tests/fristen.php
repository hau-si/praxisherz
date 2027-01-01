<?php
declare(strict_types=1);
// Löschfristen: je Löschstelle dieselben Fälle (tests/fristen_faelle.php), dazu Übersicht mit Platzbedarf. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzPersonal\{Abschluss, Antraege, Auskunft, Bewerbungen, Lehrpraxis, Speicher, Verbandbuch, Verdacht, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/personal-fristen-' . bin2hex(random_bytes(4));
mkdir("$dir/schluessel", 0700, true); file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$GLOBALS['pe_test_modul'] = $k = new PraxisherzModul('personal', [], "$dir/verbindungen", "$dir/schluessel");
$pdo = Speicher::pdo(); $pdo->exec('PRAGMA foreign_keys = OFF'); $f = $k->fristen(); $nr = 0;
$jetzt = (int)strtotime('2027-03-20 12:00:00'); Zeiten::$jetzt = Bewerbungen::$jetzt = $jetzt;
$tun = static function (string $sql, array $w = []) use ($pdo): int { $pdo->prepare($sql)->execute($w); return (int)$pdo->lastInsertId(); };
$zahl = static fn(string $t): Closure => static fn(): int => (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
$leer = static fn(string ...$t): Closure => static function () use ($pdo, $t): void { foreach ($t as $x) $pdo->exec("DELETE FROM $x"); };
$faelle = static fn(string $name, string $tabelle, Closure $neu, Closure $loeschen, array $mehr = [], mixed ...$rest) => fristen_faelle($f, 'personal', $name, $jetzt, $mehr + ['neu' => $neu, 'zahl' => $zahl($tabelle), 'leeren' => $leer($tabelle), 'loeschen' => $loeschen], ...$rest);

$zeit = static fn(int $z) => $tun("INSERT INTO zeiten (mitarbeiter, tag, kommt, geht, erstellt) VALUES (1, ?, ?, ?, ?)", [date('Y-m-d', $z), $z, $z + 3600, $z]);
$antrag = static function (int $z, string $stand = 'ja') use ($tun, &$nr): void { $tun("INSERT INTO antraege (mitarbeiter, art, marke, zeit, status, e_zeit) VALUES (1, 'kleidung', ?, ?, ?, ?)", ['m' . ++$nr, $z, $stand, $stand === 'offen' ? 0 : $z]); };
$unfall = static function (int $z) use ($tun, &$nr): void { $tun("INSERT INTO verbandbuch (marke, erstellt, inhalt) VALUES (?, ?, 'x')", ['v' . ++$nr, $z]); };
// Arbeitszeiten: immer ganze Kalenderjahre, früher im Modul eingestellt (zeit_aufbewahren)
$frueher = static fn(?int $w) => Speicher::einstellen('zeit_aufbewahren', (string)$w);
$faelle('zeiten', 'zeiten', $zeit, static fn() => Abschluss::aufraeumen(), ['alt' => $frueher], 380 * 86400, 5);
$faelle('antraege', 'antraege', $antrag, static fn() => Antraege::aufraeumen());
$faelle('verbandbuch', 'verbandbuch', $unfall, static fn() => Verbandbuch::aufraeumen());
$antrag(1, 'offen'); Antraege::aufraeumen(); check($zahl('antraege')() === 1, 'offener Antrag bleibt'); $leer('antraege')();

// Lehrpraxis nach einer Zusage: ab Ende des Praktikums
$lehre = static function (int $z, string $status = 'geleistet', string $quelle = '') use ($tun): void {
    $p = $tun("INSERT INTO lehr_personen (vorname, nachname, art, zusage, quelle, login, name, zeit) VALUES ('Lena', 'Beispiel', 'famulatur', ?, ?, 'erika', 'Erika', ?)", [$status === 'geleistet' ? $z : 0, $quelle, $z]);
    $tun('INSERT INTO lehr_zeiten (person, von, bis, status) VALUES (?, ?, ?, ?)', [$p, date('Y-m-d', $z - 10 * 86400), date('Y-m-d', $z), $status]);
};
$spaet = (int)strtotime('2055-03-20 12:00:00'); Bewerbungen::$jetzt = $spaet;      // Zeiträume vor 2000 gelten als vertippt und bleiben
fristen_faelle($f, 'personal', 'lehrpraxis', $spaet, ['neu' => $lehre, 'zahl' => $zahl('lehr_personen'), 'leeren' => $leer('lehr_personen', 'lehr_zeiten'), 'loeschen' => static fn() => Lehrpraxis::aufraeumen()]);
Bewerbungen::$jetzt = $jetzt;

// Fristen mit Obergrenze (Zusage in der Einwilligung der Bewerbung): länger oder „unbegrenzt“ geht nicht, und Ungültiges löscht nichts
$tage = static fn(int $n): int => $jetzt - $n * 86400;
$abgesagt = static fn(int $z) => $tun("INSERT INTO bewerbungen (vorname, nachname, quelle, stand, eingang, abgesagt) VALUES ('Ben', 'Beispiel', 'homepage', 'abgesagt', ?, ?)", [$z, $z]);
$auffaellig = static function (int $z) use ($tun, &$nr): void { $tun("INSERT INTO verdacht (kennung, daten, gruende, zeit) VALUES (?, '{}', 'link', ?)", ['k' . ++$nr, $z]); };
foreach ([['bewerbungen', 'bewerbungen', $abgesagt, 183, 90], ['verdacht', 'verdacht', $auffaellig, 30, 7]] as [$name, $t, $neu, $vorgabe, $kurz]) {
    $rest = static function (array|string|null $datei, array $alter, bool $ruht = false) use ($t, $neu, $tage, $zahl, $leer): int { $leer($t)(); foreach ($alter as $a) $neu($tage($a)); fristen_attrappe($datei, $ruht); Bewerbungen::aufraeumen(); return $zahl($t)(); };
    $n = "personal.$name";
    check($rest([], [$vorgabe + 2, $vorgabe - 2]) === 1, "$name: Vorgabe");
    check($rest([$n => $kurz], [$kurz + 2, $kurz - 2]) === 1, "$name: kürzer");
    check($rest([$n => 1], [$kurz + 2, $kurz - 2]) === 1, "$name: unter dem kleinsten Wert");
    check($rest([$n => 183], [185, 181]) === 1, "$name: längster Wert");
    check($rest([$n => 900], [181]) === 1, "$name: über dem größten Wert löscht nicht früher");
    foreach (['Datei fehlt' => [null, false], 'Datei kaputt' => ['{"fristen":', false], 'Eintrag kaputt' => [[$n => ['wert' => '7', 'ab' => 0, 'vorher' => null]], false], 'ruht' => [[], true], 'ruht mit Wert' => [[$n => $kurz], true]] as $was => [$datei, $ruht]) check($rest($datei, [9000, 5], $ruht) === 2, "$name: $was");
    check($rest([$n => ['wert' => $kurz, 'ab' => max($jetzt, time()) + 86400, 'vorher' => 183]], [$kurz + 2]) === 1, "$name: Kürzen gilt erst später");
    $leer($t)();
}
// Lehrpraxis ohne Zusage: dieselbe Frist wie die Bewerbungen
$anfrage = static function (int $z) use ($lehre): void { $lehre($z, 'anfrage', 'homepage'); };
$rest = static function (array|string|null $datei, array $alter, bool $ruht = false) use ($anfrage, $tage, $zahl, $leer): int { $leer('lehr_personen', 'lehr_zeiten')(); foreach ($alter as $a) $anfrage($tage($a)); fristen_attrappe($datei, $ruht); Lehrpraxis::aufraeumen(); return $zahl('lehr_personen')(); };
check($rest([], [190, 180]) === 1, 'Lehre ohne Zusage: Vorgabe'); check($rest(['personal.bewerbungen' => 90], [95, 85]) === 1, 'Lehre ohne Zusage: kürzer mit den Bewerbungen');
foreach ([[null, false], ['{"fristen":', false], [[], true]] as [$datei, $ruht]) check($rest($datei, [9000], $ruht) === 1, 'Lehre ohne Zusage: im Zweifel nichts');
$leer('lehr_personen', 'lehr_zeiten')(); fristen_attrappe();

// Übersicht: Zahl und Platz nur, wenn die Basis danach fragt
foreach ([2, 3] as $t) foreach ([$zeit, $antrag, $unfall, $lehre, $abgesagt, $auffaellig, $anfrage] as $neu) $neu(time() - $t * 86400);
Zeiten::$jetzt = Bewerbungen::$jetzt = null;
$zeilen = static fn(): array => array_column(array_filter(Auskunft::sammeln()['fristen'], static fn(array $z): bool => isset($z['kennung'])), null, 'kennung');
check(array_filter(array_column($zeilen(), 'zahlen')) === [], 'ohne Auftrag wird nichts gezählt');
putenv('PRAXISHERZ_ZAHLEN=1'); $z = $zeilen();
check(count($z) === count($f->namen()), 'alle Fristen: ' . implode(' ', array_keys($z)));
foreach ($z as $n => $x) check(($x['zahlen']['anzahl'] ?? 0) === 2 && $x['zahlen']['bytes'] > 0, "$n: " . json_encode($x['zahlen']));
echo "personal Löschfristen: in Ordnung\n";
