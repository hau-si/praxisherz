<?php
declare(strict_types=1);
// Modul telefon: Eine Auskunftsperson ruft an (Praxis → Verzeichnis, „Wer darf Auskunft bekommen?“): „ruft an für …“ in Anruferliste, Live-Teil, Telefonfenster,
// Anliegen und am PC; nie von selbst zugeordnet, nie als Nummer des Patienten gemeldet. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Anrufe, Anrufer, Ansicht, FensterAnsicht, Verzeichnis, Vorgaenge};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

$dir = sys_get_temp_dir() . '/tf-ausk-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'patienten', 'meldungen'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
});
Anlage::$data = "$dir/daten";
PraxisherzPatienten::$meldungen = "$dir/meldungen";
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
$rid = [];
zentral("$dir/patienten", static function ($z) use (&$rid): void {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $rid['max'] = $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1940', 'nummer' => '4711', 'tel' => ['030 1234567']], 'patient');
    $rid['eva'] = $z::speichern(0, ['vorname' => 'Eva', 'nachname' => 'Muster', 'geburt' => '02.02.1950', 'nummer' => '4712', 'tel' => ['030 7654321']], 'patient');
    $rid['tom'] = $z::speichern(0, ['vorname' => 'Tom', 'nachname' => 'Muster', 'geburt' => '03.03.1975', 'nummer' => '4713', 'tel' => ['0171 5556667']], 'patient');
    $z::auskunftSpeichern($rid['max'], 0, ['name' => 'Anna Beispiel', 'art' => 'ehe', 'art_text' => 'Ehefrau', 'telefon' => '0170 1112223', 'umfang' => 'termine'], 'Test');
    $z::auskunftSpeichern($rid['eva'], 0, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '0171 5556667'], 'Test');
    foreach (['max', 'eva'] as $p) $z::auskunftSpeichern($rid[$p], 0, ['name' => 'Pflege Beispiel', 'art' => 'pflegedienst', 'telefon' => '030 5550100'], 'Test');
    $z::auskunftWiderrufen($rid['max'], $z::auskunftSpeichern($rid['max'], 0, ['name' => 'Wilma Weg', 'art' => 'kind', 'telefon' => '030 5550199'], 'Test'), 'Test');
});
$ANNA = '01701112223'; $TOM = '01715556667'; $HEIM = '0305550100'; $WEG = '0305550199';

// ---- Wer ruft an? ----
check(Verzeichnis::auskunft($WEG) === [] && Verzeichnis::auskunft($TOM) === [] && count(Verzeichnis::auskunft($TOM, 5, true)) === 1 && Verzeichnis::auskunft('') === [], 'widerrufen zählt nicht, eigene Nummer geht vor');
$w = Anrufer::wer($ANNA);
check($w['name'] === 'Anna Beispiel' && $w['fuer'] === 'für Mustermann, Max, Auskunft nur zu Terminen und Rezepten' && (int)$w['leute'][0]['rid'] === $rid['max'], 'Anna: ' . json_encode($w));
check(Anrufer::wer($HEIM)['name'] === 'Pflege Beispiel' && Anrufer::wer($HEIM)['fuer'] === 'für 2 Patienten' && count(Anrufer::wer($HEIM)['leute']) === 2, 'Pflegedienst für zwei');
check(Anrufer::wer($TOM)['name'] === 'Muster, Tom' && Anrufer::wer($TOM)['fuer'] === '' && Anrufer::wer($WEG)['name'] === '', 'eigener Patient, Widerruf');
check(!Anrufer::nurVon($ANNA, $rid['max']) && Verzeichnis::nachNummer($ANNA) === null, 'gilt nie als Nummer des Patienten');

// ---- Tagesliste und Live-Teil ----
Ansicht::$patienten = true;
$l = static fn(string $nr): array => ['id' => bin2hex(random_bytes(8)), 'zeit' => time() - 60, 'nummer' => $nr, 'art' => 'angenommen', 'telefon' => ''];
$h = Ansicht::anruferListe([$l($ANNA), $l($HEIM), $l($WEG)], 'x', false);
check(str_contains($h, '<strong>Anna Beispiel</strong>') && str_contains($h, 'ruft an für Mustermann, Max') && str_contains($h, 'data-akte="4711"') && str_contains($h, 'ruft an für 2 Patienten') && !str_contains($h, 'Wilma') && !str_contains($h, '2 Patienten mit dieser Nummer'), 'Letzte Anrufer: ' . $h);
$anrufer = new ReflectionMethod(Ansicht::class, 'anrufer');
$h = $anrufer->invoke(null, $ANNA, '0170 1112223', 'wartet 0:10');
check(str_contains($h, '<strong>Anna Beispiel</strong>') && str_contains($h, 'ruft an für Mustermann, Max · Auskunft nur zu Terminen und Rezepten · wartet 0:10') && str_contains($h, 'data-akte="4711"'), 'Warteschlange: ' . $h);
check(!str_contains($anrufer->invoke(null, $HEIM, '030 5550100'), 'data-akte') && !str_contains($anrufer->invoke(null, $TOM, '0171 5556667'), 'ruft an für'), 'mehrere: keine Akte; eigener Patient wie bisher');
Ansicht::$patienten = false;
check(!str_contains(Ansicht::anruferListe([$l($ANNA)], 'x', false) . $anrufer->invoke(null, $ANNA, '0170 1112223'), 'Anna'), 'ohne Recht auf das Verzeichnis nur die Nummer');
Ansicht::$patienten = true;

// ---- Telefonfenster: Auswahl statt Zuordnung, danach der Hinweis zum Umfang ----
$f = FensterAnsicht::amTelefon($k, $ANNA, 0, '');
check(str_contains($f['html'], 'Anna Beispiel ruft an für') && str_contains($f['html'], 'data-ff-rid="' . $rid['max'] . '"') && str_contains($f['html'], 'Ehefrau, Auskunft nur zu Terminen und Rezepten') && $f['patient'] === '' && $f['name'] === 'Anna Beispiel' && !str_contains($f['html'], 'patient-karte'), 'auch ein einzelner Patient wird nicht von selbst gewählt: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
$f = FensterAnsicht::amTelefon($k, $ANNA, $rid['max'], '');
check($f['patient'] === '4711' && $f['name'] === 'Anna Beispiel für Mustermann, Max' && str_contains($f['html'], 'Anna Beispiel (Ehefrau) ruft an, Auskunft nur zu Terminen und Rezepten'), 'gewählt');
$falsch = false;
try { FensterAnsicht::amTelefon($k, $ANNA, $rid['eva'], ''); } catch (InvalidArgumentException) { $falsch = true; }
check($falsch, 'fremder Patient über die Kennung abgelehnt');
$f = FensterAnsicht::amTelefon($k, $TOM, 0, '');
check($f['patient'] === '4713' && $f['name'] === 'Muster, Tom' && str_contains($f['html'], 'Darf auch Auskunft bekommen zu') && str_contains($f['html'], 'data-ff-rid="' . $rid['eva'] . '"'), 'selbst Patient: eigene Karte, daneben der Hinweis');
check(str_contains(FensterAnsicht::amTelefon($k, $HEIM, 0, '')['html'], 'Pflege Beispiel ruft an für') && !str_contains(FensterAnsicht::amTelefon($k, $WEG, 0, '')['html'], 'Wilma'), 'Pflegedienst; widerrufen unbekannt');

// ---- Anliegen ----
$d = static fn(string $nr, string $vor = '', string $nach = '', string $geb = ''): array => ['telefon' => $nr, 'id' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb];
$z = static fn(array $d): array => Verzeichnis::zuordnen(Verzeichnis::zumAnliegen($d));
$a = $z($d($ANNA));
check($a['p'] === null && count($a['vorschlaege']) === 1 && (int)$a['vorschlaege'][0]['rid'] === $rid['max'] && $a['vorschlaege'][0]['gruende'] === ['auskunft'], 'nur die Nummer: Vorschlag, nie zugeordnet');
check($z($d($HEIM))['p'] === null && count($z($d($HEIM))['vorschlaege']) === 2 && $z($d($WEG))['vorschlaege'] === [], 'mehrere: Vorschläge; widerrufen: nichts');
$a = $z($d($ANNA, 'Max', 'Mustermann', '01.04.1940'));
check((int)$a['p']['rid'] === $rid['max'] && $a['p']['sicher'], 'Name und Geburtsdatum genannt: zugeordnet wie sonst auch');
check((int)$z($d($TOM))['p']['rid'] === $rid['tom'], 'eigene Nummer geht vor, Eva wird nicht vorgeschlagen');
check((int)$z($d($TOM, 'Eva', 'Muster', '02.02.1950'))['p']['rid'] === $rid['eva'], 'Tom ruft für Eva an und nennt ihren Namen');
$kasten = new ReflectionMethod(Ansicht::class, 'patientKasten');
$v = ['id' => '20261223_101500_web-abcdef012345', 'typ' => 'sonstiges', 'daten' => $d($ANNA), 'stand' => []];
$h = $kasten->invoke(null, $v, Verzeichnis::zumAnliegen($v['daten']), true);
check(str_contains($h, 'Anna Beispiel (Ehefrau) ruft an, Auskunft nur zu Terminen und Rezepten') && str_contains($h, 'Bitte prüfen, ob es um diesen Patienten geht') && !str_contains($h, 'mit-karte'), 'Anliegen: Vorschlag mit Person: ' . $h);
// Anliegen angeklickt: „ruft an für …“ allein wählt den Patienten nie für den ganzen Tab
$klick = static fn(array $daten): bool => str_contains($kasten->invoke(null, ['daten' => $daten] + $v, Verzeichnis::zumAnliegen($daten), true, oeffnet: true), 'data-ph-oeffnet');
check(!$klick($d($ANNA)) && !$klick($d($HEIM)) && $klick($d($ANNA, 'Max', 'Mustermann', '01.04.1940')), 'Tab-Patient nur mit sicherer Zuordnung');
$v['daten'] = $d($ANNA, 'Max', 'Mustermann', '01.04.1940');
$p = Verzeichnis::zumAnliegen($v['daten']);
check(str_contains($kasten->invoke(null, $v, $p, true), '<p class="tf-auskunft">'), 'Anliegen: Hinweis an der Karte');

// ---- Nie als Nummer des Patienten: weder von selbst noch angeboten ----
check(!Verzeichnis::handyUebernehmen($v, $p[0]) && Verzeichnis::nummerFehlt($v, $p[0]) === '' && !Verzeichnis::nummerMelden($v, $p[0], 'Carla'), 'Annas Nummer wird nicht bei Max eingetragen');
$v['daten'] = $d($WEG, 'Max', 'Mustermann', '01.04.1940');
check(Verzeichnis::nummerFehlt($v, $p[0]) === '' && (glob("$dir/meldungen/*") ?: []) === [], 'auch nicht die einer früheren Person; keine Meldung');
$v['daten'] = $d('0170 9998887', 'Max', 'Mustermann', '01.04.1940');
check(Verzeichnis::nummerFehlt($v, $p[0]) !== '', 'andere Nummern weiter');

// ---- Gemeinsamer Anschluss: Patient und Auskunftsperson, mehrere Auskunftspersonen, viele Patienten ----
zentral("$dir/patienten", static function ($z) use (&$rid): void {
    $z::auskunftSpeichern($rid['max'], 0, ['name' => 'Anna Beispiel', 'art' => 'ehe', 'art_text' => 'Ehefrau', 'telefon' => '030 1234567'], 'Test');
    $rid['ida'] = $z::speichern(0, ['vorname' => 'Ida', 'nachname' => 'Muster', 'geburt' => '04.04.1945', 'nummer' => '4714', 'tel' => ['030 1234567']], 'patient');
    foreach ([['Bea Beispiel', 'alles'], ['Uwe Beispiel', 'termine']] as [$n, $u]) $z::auskunftSpeichern($rid['eva'], 0, ['name' => $n, 'art' => 'kind', 'telefon' => '030 5550300', 'umfang' => $u], 'Test');
    for ($i = 0; $i < 12; $i++) {
        $p = $z::speichern(0, ['vorname' => 'Test', 'nachname' => "Bewohner$i", 'nummer' => (string)(4800 + $i)], 'patient');
        $z::auskunftSpeichern($p, 0, ['name' => 'Dienst Beispiel', 'art' => 'pflegedienst', 'telefon' => '030 5550400'], 'Test');
    }
});
$a = $z($d('0301234567'));
check($a['p'] === null && count($a['vorschlaege']) === 2 && $a['vorschlaege'][0]['sicher'] === false && $a['vorschlaege'][1]['sicher'] === false, 'gemeinsamer Anschluss: dieselbe Nummer zählt nicht doppelt, niemand gilt als sicher');
$f = FensterAnsicht::amTelefon($k, '0301234567', $rid['max'], '');
check(str_contains($f['html'], 'Unter dieser Nummer auch: Anna Beispiel (Ehefrau)') && !str_contains($f['html'], 'Beispiel (Ehefrau) ruft an') && $f['name'] === 'Mustermann, Max', 'gemeinsamer Anschluss: nie behaupten, dass Anna anruft');
$w = Anrufer::wer('0305550300');
check($w['name'] === 'Bea Beispiel oder Uwe Beispiel' && str_contains($w['fuer'], 'nur zu Terminen und Rezepten'), 'zwei Personen, eine Nummer: beide Namen, engster Umfang: ' . json_encode($w));
check(Anrufer::wer('0305550400')['fuer'] === 'für 12 Patienten', 'richtig gezählt');
$h = FensterAnsicht::amTelefon($k, '0305550400', 0, '')['html'];
check(substr_count($h, 'data-ff-rid') === 10 && str_contains($h, 'Dazu 2 weitere Patienten'), 'viele Patienten: zehn, dann die Suche');

// ---- nichts gespeichert ----
$roh = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/daten", FilesystemIterator::SKIP_DOTS)) as $x) $roh .= file_get_contents($x->getPathname());
check(!preg_match('/Anna|Pflege Beispiel|0170 ?1112223/', $roh), 'das Telefon merkt sich nichts davon');
echo "Auskunftspersonen am Telefon in Ordnung.\n";
