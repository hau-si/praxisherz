<?php
declare(strict_types=1);
// Patientenübergabe zwischen Modulen (\KienzleUebergabe): ein Patient aus T2med gilt im selben Tab in Kasse, Signatur, Sono und Fragebogen.
require dirname(__DIR__, 2) . '/core/php/modul/Kienzle.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void { global $fehler; if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); } }
function wirft(callable $f, string $teil): bool { try { $f(); } catch (Throwable $e) { return str_contains($e->getMessage(), $teil); } return false; }

$wurzel = sys_get_temp_dir() . '/ph-uebergabe-' . bin2hex(random_bytes(4));
mkdir($wurzel);
KienzleUebergabe::$basis = $wurzel;
$jetzt = time();   // Dateizeiten sind echt (Aufräumen nach Dateialter)

pruefe(KienzleUebergabe::ordner('sono', 'kasse') === "$wurzel/kasse_sono" && KienzleUebergabe::ordner('kasse', 'sono') === "$wurzel/kasse_sono", 'Ordner unabhängig von der Reihenfolge');
pruefe(wirft(fn() => KienzleUebergabe::ordner('../x', 'kasse'), 'Ungültiges Modul'), 'Modulname geprüft');
pruefe(!KienzleUebergabe::bereit('kasse', 'fragebogen'), 'ohne gemeinsamen Ordner nicht bereit');
pruefe(wirft(fn() => KienzleUebergabe::schreiben('kasse', 'fragebogen', 'ctx-1', 'tok', $jetzt + 3600, '', $jetzt), 'gemeinsame Ordner'), 'ohne Ordner klare Meldung');
mkdir("$wurzel/fragebogen_kasse", 0770);
pruefe(KienzleUebergabe::bereit('kasse', 'fragebogen') && !KienzleUebergabe::bereit('kasse', 'kasse') && !KienzleUebergabe::bereit('kasse', 'telefon'), 'nur bekannte, verschiedene Module');
pruefe(wirft(fn() => KienzleUebergabe::schreiben('kasse', 'fragebogen', 'ctx-1', 'tok', $jetzt - 1, '', $jetzt), 'abgelaufen'), 'abgelaufener Zugang wird nicht weitergegeben');
pruefe(wirft(fn() => KienzleUebergabe::schreiben('kasse', 'fragebogen', 'a/b', 'tok', $jetzt + 3600, '', $jetzt), 'Kontext'), 'Kontext geprüft');

$code = KienzleUebergabe::schreiben('kasse', 'fragebogen', 'ctx-1', 'geheim-token-1', $jetzt + 3600, 'https://t2med.example.org/fhir', $jetzt);
pruefe(preg_match('/^[0-9a-f]{32}$/D', $code) === 1, 'Code mit 32 Hex-Zeichen');
$dateien = glob("$wurzel/fragebogen_kasse/uebergabe-fragebogen/*.json");
$inhalt = (string)file_get_contents($dateien[0] ?? '/dev/null');
pruefe(count($dateien) === 1 && !str_contains($inhalt, 'geheim-token-1') && !str_contains($inhalt, 'ctx-1') && !str_contains(basename($dateien[0]), $code), 'Datei verrät weder Code, Kontext noch Token');
pruefe((fileperms($dateien[0]) & 0777) === 0660, 'Datei 0660 (Zielmodul liest und löscht)');
pruefe(wirft(fn() => KienzleUebergabe::lesen('signatur', 'fragebogen', $code, $jetzt), 'abgelaufen'), 'falsches abgebendes Modul abgelehnt');
pruefe(wirft(fn() => KienzleUebergabe::lesen('kasse', 'fragebogen', str_repeat('0', 32), $jetzt), 'abgelaufen'), 'unbekannter Code abgelehnt');
$d = KienzleUebergabe::lesen('kasse', 'fragebogen', $code, $jetzt + 5);
pruefe($d === ['kontext' => 'ctx-1', 'token' => 'geheim-token-1', 'bis' => $jetzt + 3600, 'basis' => 'https://t2med.example.org/fhir', 'von' => 'kasse'], 'Übergabe gelesen: ' . json_encode($d));
pruefe(glob("$wurzel/fragebogen_kasse/uebergabe-fragebogen/*.json") === [] && wirft(fn() => KienzleUebergabe::lesen('kasse', 'fragebogen', $code, $jetzt + 5), 'abgelaufen'), 'nur einmal einlösbar');

$spaet = KienzleUebergabe::schreiben('kasse', 'fragebogen', 'ctx-2', 'tok-2', $jetzt + 3600, '', $jetzt);
pruefe(wirft(fn() => KienzleUebergabe::lesen('kasse', 'fragebogen', $spaet, $jetzt + KienzleUebergabe::GUELTIG + 1), 'abgelaufen'), 'nach 2 Minuten abgelaufen');
$kurz = KienzleUebergabe::schreiben('kasse', 'fragebogen', 'ctx-3', 'tok-3', $jetzt + 30, '', $jetzt);
pruefe(wirft(fn() => KienzleUebergabe::lesen('kasse', 'fragebogen', $kurz, $jetzt + 31), 'abgelaufen'), 'endet spätestens mit dem T2med-Zugang');
// Verändert: nie raten
$neu = KienzleUebergabe::schreiben('kasse', 'fragebogen', 'ctx-4', 'tok-4', $jetzt + 3600, '', $jetzt);
$datei = glob("$wurzel/fragebogen_kasse/uebergabe-fragebogen/*.json")[0];
$h = json_decode((string)file_get_contents($datei), true);
$h['daten'] = base64_encode(strrev((string)base64_decode($h['daten'])));
file_put_contents($datei, json_encode($h));
pruefe(wirft(fn() => KienzleUebergabe::lesen('kasse', 'fragebogen', $neu, $jetzt), 'abgelaufen') && !is_file($datei), 'veränderte Datei abgelehnt und gelöscht');

foreach (glob("$wurzel/*/*/*") ?: [] as $f) unlink($f);
foreach (glob("$wurzel/*/*") ?: [] as $f) rmdir($f);
foreach (glob("$wurzel/*") ?: [] as $f) rmdir($f);
rmdir($wurzel);
if ($fehler) exit(1);
echo "Patientenübergabe zwischen Modulen: in Ordnung\n";
