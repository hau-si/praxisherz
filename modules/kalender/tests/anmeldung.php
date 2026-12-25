<?php
declare(strict_types=1);
// Selbst anmelden am Eingang, Wartende, Zahlen je Woche, Sprachwahl: Vorgabe aus, nur eindeutige Treffer, nach außen keine Auskunft, Summen über das Löschen hinweg.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Aktionen, Anmeldung, Ansicht, Auswertung, EinstAnsicht, Online, Pflege, Speicher, TagAnsicht, Terminarten, Termine, WartendeAnsicht, Zeit};

$dir = einrichten(); mkdir("$dir/homepage", 0770); verbinden($dir); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage";
$k = $GLOBALS['kal_test_modul'] = modul($dir);
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$neu = static fn(string $uhr, array $p, string $tag = '2027-01-12'): int => Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr($tag, $uhr), 'patient' => $p, 'schon' => 1], 'x')['id'];
$stand = static fn(int $id): string => (string)Speicher::zeile('SELECT stand FROM termine WHERE id = ?', [$id])['stand'];
$code = static fn(): string => Speicher::wert('anmeldung_code');
$da = static function (array $mehr = []) use ($k, $code): string {
    $b = bin2hex(random_bytes(16)); eingang($b, '', $mehr + ['art' => 'da', 'buchung' => $b, 'code' => $code(), 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
    Online::schritt($k); check(in_array($b, soll()['quittung'], true), 'jede Anmeldung wird gleich quittiert');
    return (string)Speicher::zeile('SELECT ergebnis FROM online_eingang WHERE buchung = ?', [$b])['ergebnis'];
};

// ---- Vorgabe aus; erst mit passendem Plugin ----
check(!Anmeldung::an() && !Anmeldung::sprachen(), 'ab Werk aus');
scheitert(fn() => $tun(['aktion' => 'anmelden-an', 'an' => '1']), InvalidArgumentException::class, 'ohne Plugin');
$wp['zeit'] = Zeit::jetzt(); melden(['plugin' => '0.19.0']);
check(str_contains(WartendeAnsicht::einstellung(), 'Plugin auf der Homepage aktualisieren') && !str_contains(WartendeAnsicht::einstellung(), 'Einschalten'), 'älteres Plugin');
melden(['plugin' => '0.20.0', 'adresse' => 'https://www.example.org']);
$tun(['aktion' => 'anmelden-an', 'an' => '1']); check(Online::laeuft(), 'der Dienst läuft auch ohne Online-Buchung');
$bote = static function (): void { bote(['plugin' => '0.20.0', 'adresse' => 'https://www.example.org']); };
Online::schritt($k); $bote(); Online::schritt($k);
check(preg_match('~^https://www\.example\.org/\?pa#[A-Za-z0-9_-]{22}$~D', Anmeldung::adresse()) === 1, Anmeldung::adresse());
$h = WartendeAnsicht::aushang($k); check(str_contains($h, '<svg') && str_contains($h, 'Hier anmelden') && !str_contains($h, $code()) && !str_contains(json_encode(soll()), $code()), 'Aushang; der Code geht nicht mit der Übertragung hinaus');

// ---- Anmelden: nur eindeutige Treffer in der Nähe ----
$t = $neu('10:00', MAX); $spaet = $neu('10:30', ['nummer' => '9', 'vorname' => 'Eva', 'nachname' => 'Müller-Beispiel', 'geburtsdatum' => '1980-01-01']);
foreach ([['code' => str_repeat('A', 22)], ['nachname' => 'Muster'], ['geburtsdatum' => '1970-04-02'], ['geburtsdatum' => 'x'], ['nachname' => ['x']]] as $falsch) check($da($falsch) === 'nichts' && $stand($t) === 'gebucht', json_encode($falsch));
Zeit::$jetzt = uhr('2027-01-12', '07:30'); check($da() === 'nichts', 'zweieinhalb Stunden vorher');
Zeit::$jetzt = uhr('2027-01-12', '09:50'); $bote();
check($da(['nachname' => ' MUSTERMANN ']) === 'ok' && $stand($t) === 'da' && $da() === 'ok', 'angemeldet, zweimal schadet nicht');
check($da(['nachname' => 'mueller beispiel', 'geburtsdatum' => '1980-01-01']) === 'ok' && $stand($spaet) === 'da', 'Umlaute und Bindestrich');
foreach (['Paul', 'Pia'] as $i => $v) $z[] = $neu('10:1' . ($i * 5), ['nummer' => "2$i", 'vorname' => $v, 'nachname' => 'Zwilling', 'geburtsdatum' => '2015-05-05']);
check($da(['nachname' => 'Zwilling', 'geburtsdatum' => '2015-05-05']) === 'nichts' && $stand($z[0]) === 'gebucht', 'Zwillinge klärt der Empfang');
$w = Anmeldung::wartende($k); Zeit::$jetzt += 720;
check(count($w) === 2 && $w[0]['id'] === $t && $w[0]['selbst'] && Anmeldung::wartende($k)[0]['minuten'] === 12, 'Wartende');
check(str_contains($h = TagAnsicht::seite($k, '2027-01-12'), '2 Patienten warten') && str_contains($h, 'am längsten 12 Min.') && str_contains($h, 'selbst angemeldet') && !str_contains(TagAnsicht::seite($k, '2027-01-13'), 'Patienten warten'), 'Karte nur heute');
Termine::stand($k, $t, 'fertig', 'x'); check(count(Anmeldung::wartende($k)) === 1, 'fertig wartet nicht mehr');
$alt = $code(); $tun(['aktion' => 'anmelden-neu']); check($alt !== $code() && $da(['code' => $alt]) === 'nichts', 'neuer Code: alter Aushang gilt nicht mehr');
$tun(['aktion' => 'anmelden-an', 'an' => '0']); check($da() === 'nichts' && str_contains(WartendeAnsicht::aushang($k), 'noch nicht fertig'), 'aus');

// ---- Sprachwahl: nur ein Schalter in der Übertragung ----
Online::schritt($k); check(!isset(soll()['texte']['sprachen']), 'aus');
$tun(['aktion' => 'sprachen-an', 'an' => '1']); Online::schritt($k); check(soll()['texte']['sprachen'] === true && str_contains(EinstAnsicht::seite($k, 'akut'), 'Andere Sprachen'), 'an');

// ---- Zahlen je Woche: gleich vor und nach dem Löschen ----
$x = $neu('10:40', MAX); Zeit::$jetzt = uhr('2027-01-12', '10:50'); Termine::stand($k, $x, 'nicht_erschienen', 'x'); $ab = $neu('10:55', MAX); Termine::absagen($k, $ab, 'x');
Speicher::tun("UPDATE termine SET quelle = 'homepage' WHERE id = ?", [$spaet]);
Zeit::$jetzt = uhr('2027-01-13', '09:00'); $vor = Auswertung::wochen()['2027-01-11'];
check($vor === ['termine' => 5, 'homepage' => 1, 'telefon' => 0, 'team' => 4, 'nicht_erschienen' => 1, 'abgesagt' => 1], json_encode($vor));
Zeit::$jetzt = uhr('2027-02-02', '09:00'); Pflege::loeschen(); Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && Auswertung::wochen()['2027-01-11'] === $vor && Auswertung::wochen('gibtesnicht')['2027-01-11']['termine'] === 0, 'nach dem Löschen dieselben Zahlen');
check(str_contains($h = WartendeAnsicht::auswertung(''), '<td>5</td>') && str_contains($h, '20 %') && !str_contains($h, 'Mustermann'), 'Seite');
Zeit::$jetzt = uhr('2029-03-01', '09:00'); Pflege::loeschen(); check(Speicher::zahl('SELECT COUNT(*) FROM wochen') === 0, 'nach zwei Jahren weg');
echo "Anmelden am Eingang, Wartende, Zahlen je Woche, Sprachen: in Ordnung.\n";
