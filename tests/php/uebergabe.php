<?php
declare(strict_types=1);
// Patientenübergabe zwischen Modulen (\PraxisherzUebergabe): ein Patient aus T2med gilt im selben Tab in Kasse, Signatur, Sono und Fragebogen.
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void { global $fehler; if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); } }
function wirft(callable $f, string $teil): bool { try { $f(); } catch (Throwable $e) { return str_contains($e->getMessage(), $teil); } return false; }

$wurzel = sys_get_temp_dir() . '/ph-uebergabe-' . bin2hex(random_bytes(4));
mkdir($wurzel);
PraxisherzUebergabe::$basis = $wurzel;
$jetzt = time();   // Dateizeiten sind echt (Aufräumen nach Dateialter)

pruefe(PraxisherzUebergabe::ordner('sono', 'kasse') === "$wurzel/kasse_sono" && PraxisherzUebergabe::ordner('kasse', 'sono') === "$wurzel/kasse_sono", 'Ordner unabhängig von der Reihenfolge');
pruefe(wirft(fn() => PraxisherzUebergabe::ordner('../x', 'kasse'), 'Ungültiges Modul'), 'Modulname geprüft');
pruefe(!PraxisherzUebergabe::bereit('kasse', 'fragebogen'), 'ohne gemeinsamen Ordner nicht bereit');
pruefe(wirft(fn() => PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'ctx-1', 'tok', $jetzt + 3600, '', $jetzt), 'gemeinsame Ordner'), 'ohne Ordner klare Meldung');
mkdir("$wurzel/fragebogen_kasse", 0770);
pruefe(PraxisherzUebergabe::bereit('kasse', 'fragebogen') && !PraxisherzUebergabe::bereit('kasse', 'kasse') && !PraxisherzUebergabe::bereit('kasse', 'telefon'), 'nur bekannte, verschiedene Module');
pruefe(wirft(fn() => PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'ctx-1', 'tok', $jetzt - 1, '', $jetzt), 'abgelaufen'), 'abgelaufener Zugang wird nicht weitergegeben');
pruefe(wirft(fn() => PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'a/b', 'tok', $jetzt + 3600, '', $jetzt), 'Kontext'), 'Kontext geprüft');

$code = PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'ctx-1', 'geheim-token-1', $jetzt + 3600, 'https://t2med.example.org/fhir', $jetzt);
pruefe(preg_match('/^[0-9a-f]{32}$/D', $code) === 1, 'Code mit 32 Hex-Zeichen');
$dateien = glob("$wurzel/fragebogen_kasse/uebergabe-fragebogen/*.json");
$inhalt = (string)file_get_contents($dateien[0] ?? '/dev/null');
pruefe(count($dateien) === 1 && !str_contains($inhalt, 'geheim-token-1') && !str_contains($inhalt, 'ctx-1') && !str_contains(basename($dateien[0]), $code), 'Datei verrät weder Code, Kontext noch Token');
pruefe((fileperms($dateien[0]) & 0777) === 0660, 'Datei 0660 (Zielmodul liest und löscht)');
pruefe(wirft(fn() => PraxisherzUebergabe::lesen('signatur', 'fragebogen', $code, $jetzt), 'abgelaufen'), 'falsches abgebendes Modul abgelehnt');
pruefe(wirft(fn() => PraxisherzUebergabe::lesen('kasse', 'fragebogen', str_repeat('0', 32), $jetzt), 'abgelaufen'), 'unbekannter Code abgelehnt');
$d = PraxisherzUebergabe::lesen('kasse', 'fragebogen', $code, $jetzt + 5);
pruefe($d === ['art' => 'fhir', 'kontext' => 'ctx-1', 'token' => 'geheim-token-1', 'bis' => $jetzt + 3600, 'basis' => 'https://t2med.example.org/fhir', 'von' => 'kasse'], 'Übergabe gelesen: ' . json_encode($d));
pruefe(glob("$wurzel/fragebogen_kasse/uebergabe-fragebogen/*.json") === [] && wirft(fn() => PraxisherzUebergabe::lesen('kasse', 'fragebogen', $code, $jetzt + 5), 'abgelaufen'), 'nur einmal einlösbar');

$spaet = PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'ctx-2', 'tok-2', $jetzt + 3600, '', $jetzt);
pruefe(wirft(fn() => PraxisherzUebergabe::lesen('kasse', 'fragebogen', $spaet, $jetzt + PraxisherzUebergabe::GUELTIG + 1), 'abgelaufen'), 'nach 2 Minuten abgelaufen');
$kurz = PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'ctx-3', 'tok-3', $jetzt + 30, '', $jetzt);
pruefe(wirft(fn() => PraxisherzUebergabe::lesen('kasse', 'fragebogen', $kurz, $jetzt + 31), 'abgelaufen'), 'endet spätestens mit dem T2med-Zugang');
// Verändert: nie raten
$neu = PraxisherzUebergabe::schreiben('kasse', 'fragebogen', 'ctx-4', 'tok-4', $jetzt + 3600, '', $jetzt);
$datei = glob("$wurzel/fragebogen_kasse/uebergabe-fragebogen/*.json")[0];
$h = json_decode((string)file_get_contents($datei), true);
$h['daten'] = base64_encode(strrev((string)base64_decode($h['daten'])));
file_put_contents($datei, json_encode($h));
pruefe(wirft(fn() => PraxisherzUebergabe::lesen('kasse', 'fragebogen', $neu, $jetzt), 'abgelaufen') && !is_file($datei), 'veränderte Datei abgelehnt und gelöscht');

// Eigene Eintragsarten von T2med: festes Profil, nie ein Kürzel; Text ohne eigenes Kürzel ist ein Befund
foreach (PraxisherzRueckweg::EINTRAGSARTEN as $art => $profil) {
    $e = PraxisherzRueckweg::eintrag('ctx-1', $art, 'Text', $jetzt);
    $r = $e['resource'];
    pruefe($r['meta']['profile'] === ["https://fhir.t2med.de/StructureDefinition/FhirApi$profil|1.0.0"] && str_starts_with($profil, $r['resourceType']) && $e['request']['url'] === $r['resourceType']
        && ($r['valueString'] ?? $r['code']['text']) === 'Text' && !str_contains((string)json_encode($e), 'Kuerzel'), "Eintragsart $art");
}
pruefe(wirft(fn() => PraxisherzRueckweg::eintrag('ctx-1', 'b', 'Text', $jetzt), 'Unbekannte Eintragsart'), 'nur diese vier');
$nimmt = new class { public array $b = []; public function transaktionSenden(string $token, array $b): void { $this->b[] = $b['entry'][0]['resource']; } };
PraxisherzRueckweg::teile('Text', '', 'Titel', $jetzt)[0]['fhir']($nimmt, 'ctx-1', 't');
PraxisherzRueckweg::teile('Text', '', '', $jetzt, 'web')[0]['fhir']($nimmt, 'ctx-1', 't');
pruefe(str_contains($nimmt->b[0]['meta']['profile'][0], 'ObservationBefund') && $nimmt->b[0]['valueString'] === "Titel\nText" && $nimmt->b[1]['extension'][0]['valueString'] === 'web', 'ohne Kürzel ein Befund, mit Kürzel Freitext');

// Jedes Paar der Module meldet den gemeinsamen Ordner auf beiden Seiten an
foreach (PraxisherzUebergabe::MODULE as $a) {
    preg_match_all('/^\[\[exchange\]\]\s*\nmodule = "([a-z0-9_]+)"/m', (string)file_get_contents(dirname(__DIR__, 2) . "/modules/$a/module.toml"), $m);
    pruefe(!array_diff(PraxisherzUebergabe::MODULE, $m[1], [$a]), "$a: Austauschordner mit allen Modulen, die einen Patienten weitergeben");
}

foreach (glob("$wurzel/*/*/*") ?: [] as $f) unlink($f);
foreach (glob("$wurzel/*/*") ?: [] as $f) rmdir($f);
foreach (glob("$wurzel/*") ?: [] as $f) rmdir($f);
rmdir($wurzel);
if ($fehler) exit(1);
echo "Patientenübergabe zwischen Modulen: in Ordnung\n";
