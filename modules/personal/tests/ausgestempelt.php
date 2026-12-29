<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Meldung „ausgestempelt“ an die Basis (die Mitarbeiterkarte verlangt danach wieder das Passwort). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzPersonal\{Ausgestempelt, Kalender, Personal, Speicher, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/personal-geht-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
Kalender::$ordner = "$dir/basis";
$datei = "$dir/basis/ausgestempelt.json";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$akte = static fn(string $vorname, string $login): array => Personal::mitarbeiter(Personal::speichern(0,
    ['vorname' => $vorname, 'nachname' => 'Muster', 'art' => 'mfa', 'login' => $login, 'eintritt' => '2020-03-01'], ['anna', 'ben'], $erika));
$anna = $akte('Anna', 'anna'); $ohne = $akte('Cora', '');
$t = static fn(string $zeit): int => (int)strtotime($zeit);
$lies = static fn(): array => json_decode((string)file_get_contents($datei), true);

Zeiten::stempeln($anna, 'kommt', 'klick', $t('2027-03-10 08:00:00'));
check(!file_exists($datei), 'ohne Ordner der Basis keine Datei, Stempeln geht trotzdem');
mkdir("$dir/basis", 0700);
Zeiten::$jetzt = $t('2027-03-10 12:00:20');
Zeiten::stempeln($anna, 'geht', 'klick');
check($lies() === ['format' => 1, 'personen' => [['login' => 'anna', 'geht' => $t('2027-03-10 12:00:20'), 'da' => false]]], 'ausgestempelt: ' . file_get_contents($datei));
check((fileperms($datei) & 0777) === 0660 && glob("$dir/basis/*.neu") === [] && !preg_match('/Anna|Muster|kommt/', (string)file_get_contents($datei)), 'Rechte, keine Reste, kein Name');
Zeiten::$jetzt = $t('2027-03-10 13:00:00');
Zeiten::stempeln($anna, 'kommt', 'klick');
check($lies()['personen'][0] === ['login' => 'anna', 'geht' => $t('2027-03-10 12:00:20'), 'da' => true], 'wieder da');
$vorher = fileinode($datei);
Zeiten::$jetzt = $t('2027-03-10 14:00:00');
Zeiten::stempeln($anna, 'pause', 'klick'); Zeiten::stempeln($anna, 'weiter', 'klick');
clearstatcache();
check(fileinode($datei) === $vorher, 'Pause schreibt nichts');
Zeiten::$jetzt = $t('2027-03-10 17:00:00');
Zeiten::stempeln($ohne, 'kommt', 'klick'); Zeiten::$jetzt += 60; Zeiten::stempeln($ohne, 'geht', 'klick');
check(array_column($lies()['personen'], 'login') === ['anna'], 'ohne Konto keine Meldung');
Zeiten::$jetzt = $t('2027-03-12 08:00:00');
check(Ausgestempelt::daten() === [], 'älter als gestern: nicht mehr gemeldet');
Ausgestempelt::entfernen();
check(!file_exists($datei), 'beim Entfernen des Moduls gelöscht');
echo "personal: Meldung „ausgestempelt“ in Ordnung\n";
