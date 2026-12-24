<?php
declare(strict_types=1);
// Unterbesetzt laut Modul Personal: besetzung.json (docs/MODUL-SCHNITTSTELLE.md) lesen und jede Angabe prüfen, Vorrang der Hand, Wirkung am Tag und online, Wortlaut in den Einstellungen.
// Das Modul Personal ist nachgestellt. Nur erfundene Daten; heute = Dienstag, 12.01.2027.
require __DIR__ . '/seitenhilfe.php';
use PraxisherzKalender\{Besetzung, Frei, Oeffnung, Speicher, Tagesplan, Terminarten, Zeit, Zeitplaene};

verbinden($dir); $k = modul($dir); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal"; Zeit::$jetzt = uhr('2027-01-12', '10:02');
$paket = Oeffnung::paket($k);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$datei = "$dir/personal/besetzung.json";
/** Wie Personal: erst .neu, dann umbenennen */
$melden = static function (array|string $d) use ($datei): void { file_put_contents("$datei.neu", is_string($d) ? $d : json_encode($d)); rename("$datei.neu", $datei); };
$gut = ['format' => 1, 'von' => '2027-01-12', 'bis' => '2027-04-14', 'mindest' => true, 'knapp' => ['2027-01-14'], 'weg' => ['mustermann' => ['2027-01-14' => 'ganz', '2027-01-15' => 'nm']]];

// ==== Lesen ===============================================================================================================
check(Besetzung::lesen() === null && Besetzung::personal() === '' && Besetzung::weg('mustermann', '2027-01-14') === '', 'ohne Ordner: nichts gemeldet');
mkdir("$dir/personal");
check(Besetzung::lesen() === null && !Besetzung::knapp('2027-01-14')['knapp'], 'ohne Datei: nichts gemeldet');
// Beispiel aus docs/MODUL-SCHNITTSTELLE.md, Wort für Wort
$melden('{"format":1,"von":"2027-01-04","bis":"2027-04-06","mindest":true,"knapp":["2027-01-12"],"weg":{"mustermann":{"2027-01-12":"ganz","2027-01-13":"nm"}}}');
Zeit::$jetzt = uhr('2027-01-04', '09:00');
check(Besetzung::knapp('2027-01-12') === ['knapp' => true, 'quelle' => 'personal', 'wer' => ''] && Besetzung::weg('mustermann', '2027-01-12') === 'ganz' && Besetzung::weg('mustermann', '2027-01-13') === 'nm' && Besetzung::weg('mustermann', '2027-01-14') === '' && Besetzung::weg('beispiel', '2027-01-12') === '' && Besetzung::weg('', '2027-01-12') === '', 'Beispiel');
Zeit::$jetzt = uhr('2027-01-11', '09:00'); check(Besetzung::lesen() !== null, 'sieben Tage alt gilt noch');
Zeit::$jetzt = uhr('2027-01-12', '10:02'); check(Besetzung::lesen() === null && !Besetzung::knapp('2027-01-12')['knapp'], 'älter als sieben Tage wird nicht beachtet');
foreach (['', '{', '[]', 'null', '5', json_encode(['format' => 2] + $gut), json_encode(['format' => '1'] + $gut), json_encode(['von' => '2027-02-30'] + $gut), json_encode(['bis' => 5] + $gut), str_repeat(' ', 1 << 18) . json_encode($gut)] as $i => $kaputt) { $melden($kaputt); check(Besetzung::lesen() === null, "unbrauchbar $i"); }
// Falsches fällt einzeln weg
$melden(['knapp' => ['2027-01-14', '2027-02-30', '2026-01-01', '2028-01-01', 5, null, ['2027-01-15'], '2027-1-15'], 'weg' => ['mustermann' => ['2027-01-14' => 'ganz', '2027-01-15' => 'krank', '2030-01-01' => 'ganz', 'x' => 'vm'], '4711' => ['2027-01-14' => 'vm'], 'beispiel' => 'ganz']] + $gut);
$d = (array)Besetzung::lesen();
check(array_keys($d['knapp']) === ['2027-01-14'] && $d['weg'] === ['mustermann' => ['2027-01-14' => 'ganz'], 4711 => ['2027-01-14' => 'vm']] && Besetzung::weg('4711', '2027-01-14') === 'vm', json_encode($d));
$melden(['knapp' => 'nein', 'weg' => [], 'mindest' => 1] + $gut);
check(Besetzung::lesen() !== null && Besetzung::personal() === 'ohne', 'mindest nur bei true');
// Eine neue Meldung gilt sofort, auch im Dauerdienst und bei gleicher Größe; ein Verweis zählt nicht
$melden($gut); check(isset(Besetzung::lesen()['knapp']['2027-01-14']), 'erste');
$melden(['knapp' => ['2027-01-15']] + $gut); check(!Besetzung::knapp('2027-01-14')['knapp'] && Besetzung::knapp('2027-01-15')['knapp'], 'gleich große neue Meldung');
rename($datei, "$dir/personal/echt.json"); symlink("$dir/personal/echt.json", $datei); check(Besetzung::lesen() === null, 'Verweis'); unlink($datei); unlink("$dir/personal/echt.json");

// ==== Wirkung =============================================================================================================
$frei = static fn(string $t): array => array_column(array_filter(Frei::tag('akut', $t, $paket)['plaetze'], static fn(array $p): bool => $p['frei']), 'uhr');
$vorher = Besetzung::stand(); $melden($gut);
check(Besetzung::stand() !== $vorher && count($frei('2027-01-14')) === 12 && !Besetzung::wirkt(), 'Vorgabe: alle Zeiten bleiben, auch wenn jemand fehlt');
Besetzung::speichern('akut', '50');
check($frei('2027-01-14') === ['10:00', '10:10', '10:20', '10:30', '10:40', '10:50'] && count($frei('2027-01-15')) === 12, 'nur jede zweite Zeit, nur an diesem Tag: ' . implode(' ', $frei('2027-01-14')) . ' | ' . implode(' ', $frei('2027-01-15')));
Besetzung::setzen('2027-01-14', 'normal', 'Carla'); check(count($frei('2027-01-14')) === 12 && Besetzung::knapp('2027-01-14')['quelle'] === 'hand', 'von Hand geht vor');
Besetzung::setzen('2027-01-14', '', 'Carla'); check(count($frei('2027-01-14')) === 6 && Besetzung::knapp('2027-01-14')['quelle'] === 'personal', 'wieder von selbst');
Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => '2027-01-14', 'zeiten' => '10-11'], 'Carla');
check(count($frei('2027-01-14')) === 12, 'eigene Zeiten an diesem Tag gehen vor');
Zeitplaene::tagWieImmer($k, '2027-01-14');
check(Tagesplan::tag($k, '2027-01-14', $paket)['bleibt'] === ['akut' => 50], 'Tagesliste');

// ==== Seiten ==============================================================================================================
$klar = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('/<\/?(li|p|div|small|span|summary|button|a|label)\b[^>]*>/', ' ', substr($h, (int)strpos($h, '<main')))), ENT_QUOTES)));
$seite = static fn(string $pfad, array $server = []): string => anfrage($pfad, null, 'kalender,absagen_alle,einstellen', $server)['html'];
$h = $seite('/?tag=2027-01-14');
check(preg_match('/Unterbesetzt laut Personal ?: Akuttermin nur jede zweite Zeit\. Trotzdem alle Zeiten/', $klar($h)) === 1 && !str_contains($h, 'mustermann') && !str_contains($h, '>Unterbesetzt</button>'), 'Streifen, ohne wer fehlt: ' . $klar($h));
$tun(['aktion' => 'tag-besetzung', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'wie' => 'normal']);
check(preg_match('/Trotz Unterbesetzung alle Zeiten Carla Muster Aufheben/', $klar($seite('/?tag=2027-01-14'))) === 1, 'umgestellt: ' . $klar($seite('/?tag=2027-01-14')));
$tun(['aktion' => 'tag-besetzung', 'tag' => '2027-01-14', 'von_tag' => '2027-01-14', 'wie' => '']);
$menue = static fn(array $m): array => ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode($m + ['apps' => ['/kalender/' => 'Kalender', '/personal/' => 'Personal'], 'ids' => ['/kalender/' => 'kalender', '/personal/' => 'personal']]))];
$satz = 'Praxisherz erkennt es an der Mindestbesetzung im Modul Personal. Am Tag lässt es sich umstellen.';
check(str_contains($klar($seite('/einstellungen?art=akut&mehr=knapp')), $satz), 'Satz mit Personal');
$melden(['mindest' => false, 'knapp' => []] + $gut);
$h = $seite('/einstellungen?art=akut&mehr=knapp', $menue(['rechte' => ['/personal/' => ['urlaub']]]));
check(str_contains($klar($h), 'Im Modul Personal ist keine Mindestbesetzung eingetragen. Eintragen') && str_contains($h, 'href="/personal/einstellungen#mindestbesetzung">Eintragen</a>') && !str_contains($klar($h), $satz), 'ohne Mindestbesetzung');
foreach ([[], $menue(['rechte' => ['/personal/' => ['eigenes']]]), $menue(['apps' => ['/kalender/' => 'Kalender'], 'rechte' => ['/personal/' => ['urlaub']]])] as $s) check(!str_contains($h = $seite('/einstellungen?art=akut&mehr=knapp', $s), '#mindestbesetzung') && str_contains($h, 'keine Mindestbesetzung eingetragen'), 'Link nur, wer es dort ändern darf');
check(str_contains($seite('/einstellungen?art=akut&mehr=knapp', $menue([])), '#mindestbesetzung'), 'wer in Personal alles darf');
unlink($datei);
check(str_contains($klar($seite('/einstellungen?art=akut&mehr=knapp')), 'Sie stellen es am Tag selbst ein, mit „Unterbesetzt“ unter der Tagesliste.') && str_contains($seite('/?tag=2027-01-14'), 'Unterbesetzt</button>'), 'ohne Personal von Hand');
echo "Kalender: Unterbesetzt laut Modul Personal in Ordnung.\n";
