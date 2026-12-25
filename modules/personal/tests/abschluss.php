<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Pausenregel, Entscheidung über Zeit außerhalb des Zeitmodells, Monatsabschluss mit Sperre, Auffälligkeiten (Minijob, Sonntag,
// Schutzzeit), Tabelle fürs Lohnbüro, Löschfrist, Stundenlohn, Vermerk zur Krankheit, Arten im Stundenkonto. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Abschluss, Konto, Personal, Speicher, Tarif, Urlaub, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-abschluss-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$annaWer = ['login' => 'anna', 'name' => 'Anna Muster'];
$t = static fn(string $wann): int => (int)strtotime($wann);
Zeiten::$jetzt = $t('2026-12-07 12:00');   // Montag
$konten = ['anna', 'ben', 'carla'];
$id = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01', 'personalnr' => '7'], $konten, $erika);
$mini = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'ben', 'geburt' => '1985-03-01', 'eintritt' => '2026-01-01', 'personalnr' => '8'], $konten, $erika);
$std = Personal::speichern(0, ['vorname' => 'Carla', 'nachname' => 'Probe', 'art' => 'mfa', 'login' => 'carla', 'geburt' => '1980-03-01', 'eintritt' => '2026-01-01', 'personalnr' => '9'], $konten, $erika);
Personal::vertragSpeichern($id, 0, ['ab' => '2020-03-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $erika);
Personal::vertragSpeichern($mini, 0, ['ab' => '2026-01-01', 'stunden' => '10', 'tage' => '5', 'urlaub' => '30', 'modus' => 'frei', 'gehalt' => '556', 'minijob' => '1', 'sonder' => 'keine'], $erika);
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_selbst' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']);

// ---- Stundenlohn als Vergütung ----------------------------------------------------------------------------------------------------
check(fehler(fn() => Personal::vertragSpeichern($std, 0, ['ab' => '2026-01-01', 'stunden' => '20', 'tage' => '5', 'urlaub' => '30', 'modus' => 'stunde', 'sonder' => 'keine'], $erika), 'Stundenlohn'), 'Stundenlohn ist Pflicht');
Personal::vertragSpeichern($std, 0, ['ab' => '2026-01-01', 'stunden' => '20', 'tage' => '5', 'urlaub' => '30', 'modus' => 'stunde', 'lohn' => '18,50', 'sonder' => 'keine'], $erika);
$v = Personal::vertrag($std, '2026-12-01');
$g = Tarif::gehalt(Personal::mitarbeiter($std), $v, '2026-12-01');
check((int)$v['lohn_cent'] === 1850 && $g['modus'] === 'stunde' && $g['tarif_cent'] === (int)round(1850 * $g['tarif']['teiler'] * 20 / $g['tarif']['wochenstunden']) && $g['monat_cent'] >= $g['tarif_cent'], 'Stundenlohn: Monat geschätzt ' . json_encode([$g['tarif_cent'], $g['monat_cent']]));
check(Tarif::mindestlohn('2025-12-31') === 1282 && Tarif::mindestlohn('2026-06-01') === 1390 && Tarif::mindestlohn('2027-01-01') === 1460 && Tarif::mindestlohn('2020-01-01') === 0, 'Mindestlohn je Stichtag');

// ---- Pausenregel: abziehen oder nur melden -------------------------------------------------------------------------------------------
$e = static fn(string $von, string $bis, array $pausen = []): array => ['kommt' => $t("2026-12-01 $von"), 'geht' => $t("2026-12-01 $bis"), 'pause_frei' => 0, 'geaendert' => 0, 'quelle' => 'klick', 'geloescht' => 0,
    'pausen' => array_map(fn($p) => ['von' => $t("2026-12-01 $p[0]"), 'bis' => $t("2026-12-01 $p[1]")], $pausen)];
$jetzt = Zeiten::$jetzt;
$r = Zeiten::rechnen([$e('07:00', '15:30')], false, $jetzt);
check($r['netto'] === 480 && $r['ergaenzt'] === 30 && $r['fehlt'] === 0, 'Pause wird abgezogen (Vorgabe)');
$r = Zeiten::rechnen([$e('07:00', '15:30')], false, $jetzt, null, 0, 0, false);
check($r['netto'] === 510 && $r['ergaenzt'] === 0 && $r['fehlt'] === 30 && in_array(['warn', 'Pause fehlt: 30 Min.'], $r['warn'], true) && str_contains(json_encode($r['weg'], JSON_UNESCAPED_UNICODE), 'Pflichtpause fehlt (nicht abgezogen)'), 'ohne Abzug: gemeldet, nicht abgezogen: ' . json_encode($r, JSON_UNESCAPED_UNICODE));
$r = Zeiten::rechnen([$e('07:00', '15:30', [['14:00', '14:30']])], false, $jetzt);
check($r['laengstes'] === 420 && in_array(['warn', 'Pause zu spät: 7:00 Std. am Stück'], $r['warn'], true), 'Pause zu spät: ' . json_encode($r['warn'], JSON_UNESCAPED_UNICODE));
$r = Zeiten::rechnen([$e('07:00', '15:30', [['12:00', '12:30']])], false, $jetzt);
check($r['warn'] === [], 'Pause rechtzeitig: keine Warnung');
// über 10 Stunden gilt für die gearbeitete, nicht für die gewertete Zeit
$rahmen = ['id' => 1, 'name' => 'Tag', 'ab' => 480, 'bis' => 1020];
$r = Zeiten::rechnen([$e('06:00', '17:30', [['12:00', '12:45']])], false, $jetzt, $rahmen);
check($r['gearbeitet'] === 645 && $r['netto'] < 600 && in_array(['err', 'über 10 Stunden'], $r['warn'], true), 'über 10 Stunden trotz Zeitmodell');
$r = Zeiten::rechnen([$e('07:48', '16:30', [['12:00', '12:30']])], false, $jetzt, $rahmen, 0, 12);
check($r['nicht'] === 12 && $r['offen'] === 0 && $r['netto'] === 480 && in_array(['opt', '0:12 Std. außerhalb des Rahmens nicht gewertet'], $r['warn'], true), 'entschieden: nicht gewertet: ' . json_encode($r['warn'], JSON_UNESCAPED_UNICODE));

// ---- Monatsabschluss -------------------------------------------------------------------------------------------------------------------
$tragen = static fn(int $ma, string $tag, string $von = '08:00', string $bis = '16:30', string $pausen = '12:00-12:30'): int => Zeiten::nachtragen($ma, ['tag' => $tag, 'kommt' => $von, 'geht' => $bis, 'pausen' => $pausen, 'grund' => 'Probe'], $erika, true);
foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $tag) $tragen($id, $tag);
$m = Personal::mitarbeiter($id);
check(Abschluss::vorbei('2026-11') && !Abschluss::vorbei('2026-12') && Abschluss::bereich('2026-11') === ['2026-11-01', '2026-11-30'], 'Monat vorbei');
check(fehler(fn() => Abschluss::bestaetigen($m, '2026-12', $annaWer), 'vorbei') && fehler(fn() => Abschluss::bestaetigen($m, 'unsinn', $annaWer), 'Monat') && fehler(fn() => Abschluss::abschliessen($id, '2026-12', $erika), 'noch nicht vorbei'), 'laufender Monat: weder bestätigen noch abschließen');
Abschluss::bestaetigen($m, '2026-11', $annaWer);
check(Abschluss::zeile($id, '2026-11')['bestaetigt'] === $jetzt && Abschluss::zeile($id, '2026-11')['bestaetigt_name'] === 'Anna Muster', 'bestätigt');
$n4 = $tragen($id, '2026-11-05');
check(Abschluss::zeile($id, '2026-11')['bestaetigt'] === 0, 'Änderung nimmt die Bestätigung zurück');
$s = Abschluss::summe($m, '2026-11');
check($s['ist'] === 4 * 480 && $s['soll'] === 21 * 480 && count($s['tage']) === 4 && $s['sonntag'] === 0 && $s['nacht'] === 0, 'Summen: ' . json_encode([$s['ist'], $s['soll']]));
Abschluss::abschliessen($id, '2026-11', $erika);
$z = Abschluss::zeile($id, '2026-11');
check($z['zu'] === $jetzt && $z['zu_name'] === 'Dr. med. Erika Beispiel' && $z['ist'] === 1920 && $z['soll'] === 21 * 480 && Abschluss::zu($id, '2026-11'), 'abgeschlossen mit Summen');
check(fehler(fn() => $tragen($id, '2026-11-06'), 'abgeschlossen') && fehler(fn() => Zeiten::aendern($n4, ['kommt' => '08:00', 'geht' => '17:00', 'pausen' => '12:00-12:30', 'grund' => 'länger'], $erika, true), 'abgeschlossen')
    && fehler(fn() => Zeiten::loeschen($n4, 'weg', $erika, true), 'abgeschlossen') && fehler(fn() => Zeiten::beantragen('aendern', $n4, ['kommt' => '08:00', 'geht' => '17:00', 'grund' => 'länger'], $annaWer, $id), 'abgeschlossen')
    && fehler(fn() => Abschluss::bestaetigen($m, '2026-11', $annaWer), 'schon abgeschlossen'), 'abgeschlossener Monat ist gesperrt');
$tragen($id, '2026-10-30');   // andere Monate bleiben frei
Abschluss::oeffnen($id, '2026-11', $erika);
check(!Abschluss::zu($id, '2026-11') && $tragen($id, '2026-11-06') > 0, 'wieder geöffnet');
$verlauf = implode('|', array_column(Personal::verlauf($id), 'text'));
check(str_contains($verlauf, 'Arbeitszeiten November 2026 bestätigt') && str_contains($verlauf, 'abgeschlossen (32:00 Std.)') && str_contains($verlauf, 'wieder geöffnet'), 'Verlauf nennt Bestätigung, Abschluss, Öffnen');

// Hindernisse: fehlende Abmeldung, nicht entschiedene Zeit außerhalb des Zeitmodells
Speicher::pdo()->prepare('INSERT INTO zeiten (mitarbeiter, tag, kommt, kommt_roh, quelle, erstellt) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, '2026-11-09', $t('2026-11-09 08:00'), $t('2026-11-09 08:00'), 'klick', $t('2026-11-09 08:00')]);
$offen = (int)Speicher::pdo()->lastInsertId();
check(str_contains(implode(' ', Abschluss::hindernisse($m, '2026-11')), 'fehlt die Abmeldung') && fehler(fn() => Abschluss::abschliessen($id, '2026-11', $erika), 'Abmeldung') && fehler(fn() => Abschluss::bestaetigen($m, '2026-11', $annaWer), 'Abmeldung'), 'fehlende Abmeldung hält den Abschluss auf');
$of = Abschluss::offenes($m, '2026-11');
check($of[0]['art'] === 'abmeldung' && $of[0]['tage'] === ['2026-11-09' => $offen] && Abschluss::ohneAbmeldung($m, '2026-11') === ['2026-11-09' => $offen], 'offener Eintrag ist genannt');
check(array_values(array_filter(Abschluss::uebersicht('2026-11'), fn($x) => (int)$x['m']['id'] === $id))[0]['offenes'] === $of, 'Übersicht nennt dieselben Punkte');
$au = array_values(array_filter(Abschluss::auffaellig('2026-11-01', '2026-11-30'), fn($x) => $x['tag'] === '2026-11-09'));
check($au !== [] && $au[0]['eintrag'] === $offen && !$au[0]['nachtrag'], 'Auffälligkeit nennt den Eintrag');
Zeiten::aendern($offen, ['kommt' => '08:00', 'geht' => '16:30', 'pausen' => '12:00-12:30', 'grund' => 'vergessen'], $erika, true);
check(Abschluss::hindernisse($m, '2026-11') === [], 'nichts mehr im Weg');
Zeiten::modellSpeichern(0, ['name' => 'Tagdienst', 'ab' => '07:30', 'bis' => '18:00']);
$zm = (int)Speicher::pdo()->query('SELECT MAX(id) FROM zeitmodelle')->fetchColumn();
Zeiten::vorgabeSetzen((string)$zm);
$tragen($id, '2026-11-10', '07:00', '15:30');
$m = Personal::mitarbeiter($id);
check(str_contains(implode(' ', Abschluss::hindernisse($m, '2026-11')), 'noch nicht entschieden'), 'offene Zeit außerhalb hält den Abschluss auf');
check(fehler(fn() => Zeiten::ausserhalbEntscheiden($id, '2026-11-10', $erika, 0, false, ''), 'Grund') && fehler(fn() => Zeiten::ausserhalbEntscheiden($id, '2026-11-10', $annaWer, $id, false, 'privat'), 'andere Person'), 'nicht werten nur mit Grund und nie die eigene Zeit');
check(Zeiten::ausserhalbEntscheiden($id, '2026-11-10', $erika, 0, false, 'nicht angeordnet') === 30, 'nicht gewertet');
$tg = Zeiten::tage($m, '2026-11-10', '2026-11-10')['2026-11-10'];
check($tg['nicht'] === 30 && $tg['offen'] === 0 && $tg['freigabe']['art'] === 'nicht' && $tg['freigabe']['grund'] === 'nicht angeordnet' && Abschluss::hindernisse($m, '2026-11') === [], 'Entscheidung steht am Tag, Abschluss frei');
check(str_contains(implode('|', array_column(Personal::verlauf($id), 'text')), 'nicht angeordnet'), 'Entscheidung im Verlauf');
[$n, $rest] = Abschluss::alle('2026-11', $erika);
check($n >= 1 && Abschluss::zu($id, '2026-11') && fehler(fn() => Zeiten::freigabeZurueck($id, '2026-11-10', $erika), 'abgeschlossen'), 'alle abschließen; Entscheidung danach gesperrt: ' . json_encode([$n, $rest]));
foreach ([$id, $mini, $std] as $x) Abschluss::oeffnen($x, '2026-11', $erika);
Zeiten::vorgabeSetzen('0');

// ---- Auffälligkeiten -------------------------------------------------------------------------------------------------------------------
$bm = Personal::mitarbeiter($mini);
$tragen($mini, '2026-11-16', '08:00', '10:00', '');
$a = Abschluss::auffaellig('2026-11-01', '2026-11-30');
$texte = array_map(fn($x) => $x['m']['name'] . ': ' . $x['text'], $a);
check(count(array_filter($texte, fn($x) => str_starts_with($x, 'Ben Beispiel: Minijob: Aufzeichnung fehlt seit mehr als 7 Tagen'))) === 1 && count(array_filter($texte, fn($x) => str_starts_with($x, 'Ben Beispiel: Minijob: erst nach mehr als 7 Tagen aufgezeichnet'))) === 1,
    'Minijob: fehlende und späte Aufzeichnung: ' . json_encode($texte, JSON_UNESCAPED_UNICODE));
check(count(array_filter($texte, fn($x) => str_starts_with($x, 'Anna Muster: keine Zeit erfasst und keine Abwesenheit eingetragen'))) >= 1 && !in_array('Carla Probe', array_map(fn($x) => $x['m']['name'], $a), true), 'Arbeitstage ohne Zeit; wer nie gestempelt hat, erscheint nicht');
// Sonntag und Schutzzeit
$tragen($id, '2026-11-29', '09:00', '13:00', '');
$tg = Zeiten::tage($m, '2026-11-29', '2026-11-29')['2026-11-29'];
check($tg['sonntag'] && in_array(['opt', 'Sonntagsarbeit'], $tg['warn'], true) && Abschluss::summe($m, '2026-11')['sonntag'] === 240, 'Sonntagsarbeit gekennzeichnet und gezählt');
check(fehler(fn() => Zeiten::schutzSetzen($id, '', '2026-12-01', $erika), 'Beginn') && fehler(fn() => Zeiten::schutzSetzen($id, '2026-12-01', '2026-11-01', $erika), 'vor dem Beginn'), 'Schutzzeit prüfen');
Zeiten::schutzSetzen($id, '2026-11-20', '', $erika);
$tragen($id, '2026-11-23', '07:00', '20:30', '12:00-12:45');
$tg = Zeiten::tage(Personal::mitarbeiter($id), '2026-11-23', '2026-11-29');
check(in_array(['err', 'über 8:30 Std. (Mutterschutz)'], $tg['2026-11-23']['warn'], true) && in_array(['err', 'Arbeit zwischen 20 und 6 Uhr (Mutterschutz)'], $tg['2026-11-23']['warn'], true)
    && in_array(['err', 'Sonn- oder Feiertagsarbeit (Mutterschutz)'], $tg['2026-11-29']['warn'], true), 'Schutzzeit meldet: ' . json_encode($tg['2026-11-23']['warn'], JSON_UNESCAPED_UNICODE));
check(!str_contains(implode('|', array_column(Personal::verlauf($id), 'text')), 'utterschutz') && !str_contains(implode('|', array_column(Personal::verlauf($id), 'text')), 'chwanger'), 'Verlauf nennt keinen Grund');
Zeiten::schutzSetzen($id, '', '', $erika);
check(!str_contains(json_encode(Zeiten::tage(Personal::mitarbeiter($id), '2026-11-23', '2026-11-29'), JSON_UNESCAPED_UNICODE), 'Mutterschutz'), 'Schutzzeit entfernt');
$nacht = Abschluss::zuschlag(Zeiten::tage(Personal::mitarbeiter($id), '2026-11-23', '2026-11-23'));
check($nacht['nacht'] === 30 && $nacht['sonntag'] === 0, 'Stunden zwischen 20 und 6 Uhr: ' . json_encode($nacht));

// ---- Tabelle fürs Lohnbüro -------------------------------------------------------------------------------------------------------------
$tragen($std, '2026-11-02', '08:00', '12:00', '');
$tragen($std, '2026-11-03', '08:00', '12:30', '');
Konto::buchen($id, ['art' => 'auszahlung', 'stunden' => '5', 'grund' => 'Auszahlung November', 'datum' => '2026-11-30'], $erika);
Konto::buchen($id, ['art' => 'verfall', 'stunden' => '2', 'grund' => 'laut Vertrag', 'datum' => '2026-11-30'], $erika);
$b = Konto::buchungen($id);
check(Konto::ausgezahlt($id, '2026-11') === 300 && Konto::ausgezahlt($id, '2026-12') === 0 && count($b) === 2 && (int)$b[0]['minuten'] < 0 && (int)$b[1]['minuten'] < 0 && in_array('verfall', array_column($b, 'art'), true), 'Auszahlung und Verfall senken das Konto');
check(str_contains(implode('|', array_column(Personal::verlauf($id), 'text')), 'Stundenkonto: Auszahlung'), 'Auszahlung im Verlauf');
$csv = Abschluss::lohnCsv('2026-11');
$zeilen = array_map(fn($z) => str_getcsv($z, ';', '"', ''), array_filter(explode("\r\n", substr($csv, 3))));
$kopf = $zeilen[0];
$je = [];
foreach (array_slice($zeilen, 1) as $z) $je[$z[1]] = array_combine($kopf, $z);
check(str_starts_with($csv, "\xEF\xBB\xBF") && count($je) === 3 && $je['Carla Probe']['Vergütung'] === 'Stundenlohn' && $je['Carla Probe']['Gearbeitet (Stunden)'] === '8,50' && $je['Carla Probe']['Stundenlohn (Euro)'] === '18,50'
    && $je['Carla Probe']['Betrag nach gearbeiteten Stunden (Euro)'] === '157,25' && $je['Carla Probe']['Monatsgehalt laut Vertragsstand (Euro)'] === '', 'Stundenlohn: Betrag aus den Stunden: ' . json_encode($je['Carla Probe'], JSON_UNESCAPED_UNICODE));
check($je['Anna Muster']['Überstunden ausgezahlt (Stunden)'] === '5,00' && $je['Anna Muster']['Sonntagsstunden'] === '4,00' && $je['Anna Muster']['Stunden zwischen 20 und 6 Uhr'] === '0,50' && $je['Anna Muster']['Zeiten abgeschlossen'] === 'nein'
    && $je['Ben Beispiel']['Minijob'] === 'ja' && $je['Anna Muster']['Betrag nach gearbeiteten Stunden (Euro)'] === '', 'Zeilen fürs Lohnbüro: ' . json_encode($je['Anna Muster'], JSON_UNESCAPED_UNICODE));

// ---- Krankheit: Bescheinigung und mehr als sechs Wochen -------------------------------------------------------------------------------
$k1 = Urlaub::beantragen(Personal::mitarbeiter($std), ['art' => 'krank', 'von' => '2026-11-30', 'bis' => '2026-12-04'], $erika, true);
$h = Urlaub::krankHinweise(Personal::liste(true, '2026-12-07'), '2026-12-07');
check(count($h) === 1 && $h[0]['art'] === 'au' && $h[0]['id'] === $k1 && $h[0]['tage'] === 5, 'Bescheinigung fehlt: ' . json_encode(array_column($h, 'art')));
check(fehler(fn() => Urlaub::auSetzen($k1, 'unsinn'), 'Vermerk'), 'Vermerk prüfen');
Urlaub::auSetzen($k1, 'eau');
check(Urlaub::krankHinweise(Personal::liste(true, '2026-12-07'), '2026-12-07') === [], 'vermerkt');
$k2 = Urlaub::beantragen(Personal::mitarbeiter($mini), ['art' => 'krank', 'von' => '2026-10-19', 'bis' => '2026-12-04', 'au' => 'papier'], $erika, true);
$h = Urlaub::krankHinweise(Personal::liste(true, '2026-12-07'), '2026-12-07');
check(count($h) === 1 && $h[0]['art'] === 'lang' && $h[0]['tage'] === 47, 'länger als sechs Wochen: ' . json_encode($h[0]['tage'] ?? null));
check(!str_contains(implode('|', array_column(Personal::verlauf($mini), 'text')), 'rank'), 'krank steht nie im Verlauf');
$ms = Urlaub::beantragen(Personal::mitarbeiter($std), ['art' => 'mutterschutz', 'von' => '2026-12-14', 'bis' => '2026-12-18'], $erika, true);
check($ms > 0 && !str_contains(implode('|', array_column(Personal::verlauf($std), 'text')), 'utterschutz') && fehler(fn() => Urlaub::beantragen(Personal::mitarbeiter($std), ['art' => 'mutterschutz', 'von' => '2027-01-11'], ['login' => 'carla', 'name' => 'Carla Probe'], false), 'Praxisleitung'), 'Mutterschutz: nur Leitung, nie im Verlauf');

// ---- Löschfrist ---------------------------------------------------------------------------------------------------------------------------
check(fehler(fn() => Zeiten::aufbewahrenSpeichern(['zeit_aufbewahren' => '1']), 'bitte 2 bis 30 Jahre'), 'unter zwei Jahren nicht möglich');
check(Abschluss::loeschGrenze() === '' && Abschluss::aufraeumen() === 0, 'ohne Frist wird nichts gelöscht');
$alt = Speicher::pdo()->prepare('INSERT INTO zeiten (mitarbeiter, tag, kommt, geht, kommt_roh, quelle, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach (['2023-12-29', '2024-01-02'] as $tag) $alt->execute([$id, $tag, $t("$tag 08:00"), $t("$tag 12:00"), $t("$tag 08:00"), 'klick', $t("$tag 08:00")]);
Speicher::pdo()->prepare('INSERT INTO pausen (zeit, von, bis) SELECT id, kommt + 3600, kommt + 4500 FROM zeiten WHERE tag = ?')->execute(['2023-12-29']);
Speicher::pdo()->prepare('INSERT INTO zeit_monate (mitarbeiter, monat, zu) VALUES (?, ?, 1)')->execute([$id, '2023-12']);
check(Abschluss::aeltester() === '2023-12-29', 'ältester Tag');
// Eigenes Formular: die Löschfrist ändert keine Regel der Zeiterfassung, die Zeiterfassung keine Löschfrist (auch nicht, wenn ein altes Formular sie mitschickt)
$regeln = static fn(): array => array_map(static fn(string $k): string => Zeiten::einstellung($k), ['zeit_an', 'zeit_pause_auto', 'zeit_selbst', 'zeit_zweite', 'zeit_um_kommt', 'zeit_um_geht']);
$vorher = $regeln();
Zeiten::aufbewahrenSpeichern(['zeit_aufbewahren' => '2']);
check($regeln() === $vorher && Zeiten::einstellung('zeit_aufbewahren') === '2', 'Löschfrist ändert nur sich selbst');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_selbst' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0', 'zeit_aufbewahren' => '9']);
check(Zeiten::einstellung('zeit_aufbewahren') === '2', 'Zeiterfassung speichern lässt die Löschfrist stehen');
check(fehler(fn() => Zeiten::aufbewahrenSpeichern([]), 'Löschfrist') && Zeiten::einstellung('zeit_aufbewahren') === '2', 'ohne Feld bleibt die Löschfrist');
check(Abschluss::loeschGrenze() === '2024-01-01' && Abschluss::aufraeumen() === 1 && Abschluss::aeltester() === '2024-01-02' && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM pausen p LEFT JOIN zeiten z ON z.id = p.zeit WHERE z.id IS NULL')->fetchColumn() === 0
    && !Abschluss::zu($id, '2023-12') && Abschluss::aufraeumen() === 0, 'ganze Kalenderjahre vor der Grenze gelöscht, mit Pausen und Abschluss');
check(Abschluss::alteAkten(3, '2026-12-07') === [], 'keine alten Akten');

echo "personal: Abschluss, Auffälligkeiten und Export in Ordnung\n";
