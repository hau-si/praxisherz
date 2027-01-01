<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Qualifikationen für Hausbesuche – Akte (Rechte, passende Zeilen), „Mein Bereich“, Verlauf und die Datei für die Basis. Nur erfundene Daten.
require __DIR__ . '/seiten-hilfe.php';
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
use PraxisherzPersonal\{Auskunft, Bewerbungen, Kalender, Personal, Qualifikationen, Speicher, Zeiten};

function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$logins = ['anna', 'ben', 'erika'];
Speicher::$data = "$dir/daten";
Kalender::$ordner = "$dir/basis";
$umgebung = ['PRAXISHERZ_PERSONAL_KALENDER' => "$dir/basis"];
$datei = "$dir/basis/qualifikationen.json";
$lies = static fn(): array => json_decode((string)file_get_contents($datei), true)['personen'];
$heute = Zeiten::heute();
$akte = static function (int $id, array $mehr) use ($logins, $erika): int {
    $m = $id > 0 ? array_intersect_key(Personal::mitarbeiter($id), array_flip(['vorname', 'nachname', 'art', 'login', 'eintritt', 'austritt', 'personalnr'])) : [];
    return Personal::speichern($id, $mehr + $m, $logins, $erika);
};

// ---- Fachlogik ----
$anna = $akte(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'eintritt' => '2020-03-01', 'personalnr' => '4711']);
$ben = $akte(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'arzt', 'eintritt' => '2020-03-01']);
$emil = $akte(0, ['vorname' => 'Emil', 'nachname' => 'Probe', 'art' => 'azubi', 'eintritt' => '2026-08-01']);
$frieda = $akte(0, ['vorname' => 'Frieda', 'nachname' => 'Probe', 'art' => 'sonst', 'eintritt' => '2022-01-01']);
check(Qualifikationen::felder('mfa') === ['naepa', 'verah', 'tele'] && Qualifikationen::felder('arzt') === ['geri', 'palli_zusatz', 'kurs40', 'palli_kvb'] && Qualifikationen::felder('azubi') === [], 'Zeilen je Beschäftigung');
Qualifikationen::speichern($anna, ['naepa' => '01.02.2024', 'verah' => '2023-03-01', 'geri' => '1'], $erika);
check(!file_exists($datei), 'ohne Ordner der Basis keine Datei');
mkdir("$dir/basis", 0700);
Qualifikationen::nachziehen();
$leerAnna = ['login' => 'anna', 'art' => 'mfa', 'naepa' => '2024-02-01', 'verah' => '2023-03-01', 'tele' => '', 'geri' => false, 'palli_zusatz' => false, 'kurs40' => false, 'palli_kvb' => ''];
check($lies() === [$leerAnna], 'Datei nach dem Einrichten; Ärztliches an einer MFA zählt nicht: ' . file_get_contents($datei));
$roh = json_decode((string)file_get_contents($datei), true);
check(array_keys($roh) === ['format', 'stand', 'personen'] && $roh['format'] === 1 && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/D', $roh['stand']) === 1 && (fileperms($datei) & 0777) === 0660 && glob("$dir/basis/*") === [$datei], 'Format, Rechte, keine Zwischendatei');
check(preg_match('/Muster|Anna |4711/', (string)file_get_contents($datei)) === 0, 'kein Name, keine Personalnummer');
check(fehler(fn() => Qualifikationen::speichern($anna, ['naepa' => date('Y-m-d', strtotime('+1 day'))], $erika), 'NäPa: Genehmigung der KVB: Das Datum liegt in der Zukunft') && fehler(fn() => Qualifikationen::speichern($anna, ['verah' => '31.02.2024'], $erika), 'VERAH: bitte ein gültiges Datum'), 'Datum geprüft');
check(fehler(fn() => Qualifikationen::speichern($emil, ['naepa' => '2024-02-01'], $erika), 'keine Qualifikationen') && fehler(fn() => Qualifikationen::speichern(999, [], $erika), 'gibt es nicht mehr'), 'Azubi und fremde Akte abgelehnt');
$v = array_column(Personal::verlauf($anna), 'text');
check($v[0] === 'Qualifikationen geändert (NäPa, VERAH)', 'Verlauf nennt Angaben ohne Werte: ' . $v[0]);
Qualifikationen::speichern($anna, ['naepa' => '2024-02-01', 'verah' => '2023-03-01'], $erika);
check(count(Personal::verlauf($anna)) === count($v), 'nichts geändert, kein Eintrag im Verlauf');

// Ohne Konto wirkt nichts; mit Konto sofort
Qualifikationen::speichern($ben, ['geri' => '1', 'palli_kvb' => '2025-05-05', 'naepa' => '2024-01-01'], $erika);
check(count($lies()) === 1, 'Akte ohne Konto steht nicht in der Datei');
$akte($ben, ['login' => 'ben']);
check(count($lies()) === 2 && $lies()[1] === ['login' => 'ben', 'art' => 'arzt', 'naepa' => '', 'verah' => '', 'tele' => '', 'geri' => true, 'palli_zusatz' => false, 'kurs40' => false, 'palli_kvb' => '2025-05-05'], 'Arzt mit Konto: ' . json_encode($lies()));
check(Qualifikationen::texte($ben, 'arzt') === ['Qualifikation Geriatrie gemeldet (HZV)', 'Palliativmedizin: Genehmigung der KVB nach Anlage 30 vom 05.05.2025'], 'Texte');
$akte($ben, ['login' => 'erika']);
check(array_column($lies(), 'login') === ['anna', 'erika'], 'anderes Konto');
$akte($ben, ['login' => '']);
check(array_column($lies(), 'login') === ['anna'], 'Konto gelöst');
$akte($ben, ['login' => 'ben']);
// Beschäftigung
$akte($anna, ['art' => 'azubi']);
check(array_column($lies(), 'login') === ['ben'], 'als Azubi gilt nichts');
$akte($anna, ['art' => 'arzt']);
check(array_column($lies(), 'login') === ['ben'], 'als Ärztin gilt die NäPa nicht');
$akte($anna, ['art' => 'mfa']);
check($lies()[0] === $leerAnna, 'irrtümlich geänderte Beschäftigung verliert nichts');
// Austritt: sofort bzw. am Tag danach ohne eine Änderung
$akte($anna, ['austritt' => '2021-01-01']);
check(array_column($lies(), 'login') === ['ben'], 'ausgeschieden');
$akte($anna, ['austritt' => $heute]);
check(array_column($lies(), 'login') === ['anna', 'ben'], 'am letzten Arbeitstag noch dabei');
Zeiten::$jetzt = time() + 86400;
Qualifikationen::nachziehen();
check(array_column($lies(), 'login') === ['ben'], 'am Tag nach dem Austritt ohne Zutun weg');
Zeiten::$jetzt = 0;
$akte($anna, ['austritt' => '']);
// Unverändert: Stand bleibt; kaputte Datei wird ersetzt
$vor = (string)file_get_contents($datei);
Zeiten::$jetzt = time() + 60;
Qualifikationen::melden();
Zeiten::$jetzt = 0;
check(file_get_contents($datei) === $vor, 'ohne Änderung bleibt die Datei');
file_put_contents($datei, '{"format":1,"pers');
Qualifikationen::melden();
check(count($lies()) === 2, 'kaputte Datei ersetzt');
// In einer gesperrten Änderung erst nach dem Speichern; scheitert sie, bleibt die Datei
try { Speicher::gesperrt(static function () use ($akte, $ben): void { $akte($ben, ['login' => '']); throw new RuntimeException('x'); }); } catch (RuntimeException) { /* gewollt */ }
check(count($lies()) === 2 && Personal::zumLogin('ben') !== null, 'zurückgenommene Änderung kommt nicht in die Datei');
// Akte gelöscht
Personal::loeschen($ben);
check(array_column($lies(), 'login') === ['anna'] && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM qualifikationen')->fetchColumn() === 1, 'Akte gelöscht: aus Datei und Datenbank');
check(array_filter(Auskunft::sammeln()['fristen'], static fn(array $z): bool => str_contains($z['was'], 'Qualifikationen für Hausbesuche')) !== [], 'steht in der Auskunft');
// Haken: Update schreibt die Datei, Entfernen nimmt sie weg
$haken = static function (string $h) use ($dir): int {
    exec('PRAXISHERZ_DATEN=' . escapeshellarg("$dir/daten") . ' PRAXISHERZ_PERSONAL_KALENDER=' . escapeshellarg("$dir/basis") . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/lib/haken.php') . " $h 2>&1", $x, $code);
    return $code;
};
check($haken('remove') === 0 && !file_exists($datei), 'Modul entfernt: Datei weg');
check($haken('update') === 0 && array_column($lies(), 'login') === ['anna'], 'nach dem Update gemeldet');

// ---- Seiten ----
$stamm = static fn(int $id, string $wer = 'erika', string $rechte = '', string $rolle = 'admin'): string => aufruf($dir, "/personal/team?id=$id&reiter=stamm", $wer, $rechte, $rolle);
$o = $stamm($anna);
check(str_contains($o, '<div id="qualifikationen"><h3>Qualifikationen</h3><p class="pe-hin">Für Hausbesuche und Ziffernvorschläge.') && str_contains($o, 'NäPa: Genehmigung der KVB vom') && str_contains($o, 'name="naepa" value="2024-02-01"')
    && str_contains($o, 'VERAH seit') && str_contains($o, 'VERAH: Telemedizin gemeldet am') && !str_contains($o, 'name="geri"') && !str_contains($o, 'Ohne Konto') && str_contains($o, 'value="qualifikation-speichern"'), 'MFA: nur ihre Zeilen');
check(str_contains($o, 'reiter=fortbildungen">Fortbildungen</a>') && !str_contains($stamm($anna, 'ben', 'eigenes,akte', 'mitarbeiter'), 'Zertifikate stehen unter'), 'Verweis auf Fortbildungen nur mit Recht');
$arzt = $akte(0, ['vorname' => 'Dora', 'nachname' => 'Beispiel', 'art' => 'arzt', 'eintritt' => '2020-03-01']);
$o = $stamm($arzt);
check(str_contains($o, 'Qualifikation Geriatrie gemeldet (HZV)') && str_contains($o, 'Zusatzbezeichnung Palliativmedizin') && str_contains($o, '40-Stunden-Kurs Palliativmedizin (HZV)') && str_contains($o, 'name="palli_kvb"') && !str_contains($o, 'name="naepa"') && str_contains($o, 'Ohne Konto</span> Die Angaben wirken erst'), 'Ärztin: Geriatrie und Palliativmedizin, Hinweis ohne Konto');
check(!str_contains($stamm($emil), 'id="qualifikationen"') && str_contains($stamm($frieda), '<details class="fold" id="qualifikationen"><summary>'), 'Azubi ohne Bereich, Sonstige zugeklappt');
$d = ['aktion' => 'qualifikation-speichern', 'ma' => (string)$arzt, 'geri' => '1', 'palli_kvb' => '2025-05-05'];
foreach ([['anna', 'eigenes'], ['ben', 'eigenes,gehalt,fortbildungen,zeiten,urlaub']] as [$wer, $rechte]) check(str_contains(aufruf($dir, '/personal/', $wer, $rechte, 'mitarbeiter', $post($d)), 'fehler=') && Qualifikationen::texte($arzt, 'arzt') === [], "Speichern nur mit „akte“ ($rechte)");
check(str_contains(aufruf($dir, "/personal/team?id=$arzt&reiter=stamm", 'erika', '', 'admin', $d), '#CODE=403'), 'ohne CSRF-Marke nichts');
$o = aufruf($dir, "/personal/team?id=$arzt&reiter=stamm", 'ben', 'eigenes,akte', 'mitarbeiter', $post($d));
check(ort($o) === "/personal/team?id=$arzt&reiter=stamm&ok=qualifikation#qualifikationen" && count(Qualifikationen::texte($arzt, 'arzt')) === 2, 'gespeichert: ' . ort($o));
$o = aufruf($dir, ort($o), 'erika', '', 'admin');
check(str_contains($o, 'Qualifikationen gespeichert.') && str_contains($o, 'name="geri" value="1" checked') && str_contains($o, 'name="palli_kvb" value="2025-05-05"') && !str_contains($o, ' style="'), 'Formular zeigt den Stand');
$o = aufruf($dir, "/personal/team?id=$arzt&reiter=stamm", 'erika', '', 'admin', $post(['palli_kvb' => $tag('+1 day')] + $d));
check(str_contains(aufruf($dir, ort($o), 'erika', '', 'admin'), 'liegt in der Zukunft'), 'Fehler als Meldung');
check(!str_contains((string)file_get_contents($datei), 'arzt'), 'weiter ohne Konto nicht in der Datei');
// Zweites Fenster: Formular aus der Zeit als MFA, inzwischen Ärztin – nichts wird geleert
$o = aufruf($dir, "/personal/team?id=$arzt&reiter=stamm", 'erika', '', 'admin', $post(['aktion' => 'qualifikation-speichern', 'ma' => (string)$arzt, 'art' => 'mfa', 'naepa' => '2024-02-01']));
check(str_contains(aufruf($dir, ort($o), 'erika', '', 'admin'), 'Die Beschäftigung wurde inzwischen geändert.') && count(Qualifikationen::texte($arzt, 'arzt')) === 2, 'veraltetes Formular leert nichts');
// Über die Seite (mit open_basedir) gespeichert, steht es sofort in der Datei
aufruf($dir, "/personal/team?id=$anna&reiter=stamm", 'erika', '', 'admin', $post(['aktion' => 'qualifikation-speichern', 'ma' => (string)$anna, 'art' => 'mfa', 'verah' => '2023-03-01']));
check($lies() == [['naepa' => ''] + $leerAnna], 'Seite schreibt die Datei: ' . json_encode($lies()));
// Mein Bereich: nur lesen, nur die eigenen
$o = aufruf($dir, '/personal/', 'anna', 'eigenes');
check(str_contains($o, 'Meine Qualifikationen') && str_contains($o, 'VERAH seit 01.03.2023') && !str_contains($o, 'qualifikation-speichern') && !str_contains($o, 'Geriatrie'), 'Mein Bereich nur lesend');
$akte($frieda, ['login' => 'ben']);
check(!str_contains(aufruf($dir, '/personal/', 'ben', 'eigenes'), 'Meine Qualifikationen'), 'ohne Angaben kein Bereich');

// Sprung aus der Basis über den Anmeldenamen
check(ort(aufruf($dir, '/personal/team?konto=ben', 'erika', '', 'admin')) === "/personal/team?id=$frieda&reiter=stamm#qualifikationen", 'zur Akte des Kontos');
check(str_contains(aufruf($dir, ort(aufruf($dir, '/personal/team?konto=niemand', 'erika', '', 'admin')), 'erika', '', 'admin'), 'noch keine Akte'), 'ohne Akte: Meldung');
check(!str_contains(ort(aufruf($dir, '/personal/team?konto=ben', 'anna', 'eigenes,zeiten')), 'id='), 'ohne Recht „akte“ keine Nummer der Akte');

echo "personal: Qualifikationen in Ordnung\n";
