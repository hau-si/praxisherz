<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Zeiterfassung (Stempeln, Umkleidezeit, Pflichtpause ergänzen, Warnungen, Korrektur mit Grund, Chip, Auswertung). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzPersonal\{Personal, Speicher, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-zeit-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$t = static fn(string $wann): int => (int)strtotime($wann);
check(date_default_timezone_get() === 'Europe/Berlin', 'Zeit der Praxis');

// Schema 2 auch aus Fassung 1 heraus
check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === 28, 'Schema 28');
$id = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01', 'personalnr' => '7'], ['anna', 'ben'], $erika);
$jung = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'azubi', 'login' => 'ben', 'geburt' => '2010-03-01', 'eintritt' => '2026-09-01'], ['anna', 'ben'], $erika);
Personal::vertragSpeichern($id, 0, ['ab' => '2020-03-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '24', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $erika);
$m = Personal::mitarbeiter($id);
$b = Personal::mitarbeiter($jung);
check((int)$m['zeit'] === 1 && $m['chip'] === '', 'neue Akte nimmt an der Zeiterfassung teil');
check(Zeiten::jugend($b, '2026-12-02') && !Zeiten::jugend($b, '2028-03-01') && !Zeiten::jugend($m, '2026-12-02'), 'unter 18');
check(Zeiten::hm(465) === '7:45' && Zeiten::hm(5) === '0:05' && Zeiten::montag('2026-12-02') === '2026-11-30' && Zeiten::wochentag('2026-12-02') === 'Mi' && Zeiten::monatText('2026-12') === 'Dezember 2026', 'Formatierer');
check(Zeiten::monat('2026-11') === '2026-11' && Zeiten::monat('2026-13') === substr(Zeiten::heute(), 0, 7) && Zeiten::monat(['x']) === substr(Zeiten::heute(), 0, 7), 'Monat prüfen');

// ---- Reine Rechnung: Pflichtpause ergänzen, nie unter die Schwelle ---------------------------------------------------------
$e = static fn(string $von, string $bis, array $pausen = [], array $mehr = []): array => $mehr + ['kommt' => $t("2026-12-01 $von"), 'geht' => $bis === '' ? 0 : $t("2026-12-01 $bis"), 'pause_frei' => 0, 'geaendert' => 0,
    'quelle' => 'klick', 'geloescht' => 0, 'pausen' => array_map(fn($p) => ['von' => $t("2026-12-01 $p[0]"), 'bis' => $t("2026-12-01 $p[1]")], $pausen)];
$jetzt = $t('2026-12-02 12:00');
$r = Zeiten::rechnen([$e('08:00', '14:00')], false, $jetzt);
check($r['netto'] === 360 && $r['ergaenzt'] === 0 && $r['warn'] === [], 'genau 6 Stunden: keine Pause nötig');
$r = Zeiten::rechnen([$e('08:00', '14:10')], false, $jetzt);
check($r['netto'] === 360 && $r['ergaenzt'] === 10 && $r['pflicht'] === 30, '6:10 ohne Pause: nur bis auf 6 Stunden gekürzt');
$r = Zeiten::rechnen([$e('08:00', '16:30')], false, $jetzt);
check($r['netto'] === 480 && $r['ergaenzt'] === 30 && $r['warn'][0] === ['warn', 'Pause ergänzt: 30 Min.'], '8:30 ohne Pause: 30 Minuten ergänzt');
$r = Zeiten::rechnen([$e('08:00', '16:30', [['12:00', '12:30']])], false, $jetzt);
check($r['netto'] === 480 && $r['ergaenzt'] === 0 && $r['pause'] === 30 && $r['anwesend'] === 510, '8:30 mit gestempelter Pause');
$r = Zeiten::rechnen([$e('08:00', '16:30', [['10:00', '10:10'], ['12:00', '12:20']])], false, $jetzt);
check($r['pause'] === 30 && $r['zaehlt'] === 20 && $r['ergaenzt'] === 10 && $r['netto'] === 470, 'Pausen unter 15 Minuten zählen nicht als Ruhepause');
$r = Zeiten::rechnen([$e('07:00', '17:10')], false, $jetzt);
check($r['ergaenzt'] === 45 && $r['netto'] === 565 && $r['pflicht'] === 45, 'über 9 Stunden: 45 Minuten');
$r = Zeiten::rechnen([$e('07:00', '16:10')], false, $jetzt);
check($r['ergaenzt'] === 30 && $r['netto'] === 520, '9:10 ohne Pause: 8:40 mit 30 Minuten (keine 45 nötig)');
$r = Zeiten::rechnen([$e('07:00', '17:00', [['12:00', '12:30']])], false, $jetzt);
check($r['ergaenzt'] === 15 && $r['netto'] === 555, '9:30 mit 30 Minuten Pause: 15 ergänzt');
$r = Zeiten::rechnen([$e('07:00', '12:00'), $e('14:00', '18:30')], false, $jetzt);
check($r['netto'] === 570 && $r['ergaenzt'] === 0 && $r['anwesend'] === 570 && $r['von'] === $t('2026-12-01 07:00') && $r['bis'] === $t('2026-12-01 18:30'), 'Mittag zwischen zwei Anwesenheiten zählt als Pause');
$r = Zeiten::rechnen([$e('06:00', '17:30', [['12:00', '12:45']])], false, $jetzt);
check($r['netto'] === 645 && in_array(['err', 'über 10 Stunden'], $r['warn'], true), 'über 10 Stunden: rot');
$r = Zeiten::rechnen([$e('08:00', '17:00', [['12:00', '12:30']])], false, $jetzt);
check($r['netto'] === 510 && in_array(['opt', 'über 8 Stunden'], $r['warn'], true), 'über 8 Stunden: nur Hinweis');
$r = Zeiten::rechnen([$e('08:00', '13:00')], true, $jetzt);
check($r['ergaenzt'] === 30 && $r['netto'] === 270, 'unter 18: nach 4,5 Stunden 30 Minuten');
$r = Zeiten::rechnen([$e('08:00', '17:30', [['12:00', '12:30']])], true, $jetzt);
check($r['ergaenzt'] === 30 && $r['netto'] === 510 && in_array(['err', 'über 8 Stunden (unter 18)'], $r['warn'], true), 'unter 18: 60 Minuten und höchstens 8 Stunden');
$r = Zeiten::rechnen([$e('08:00', '16:30', [], ['pause_frei' => 1])], false, $jetzt);
check($r['netto'] === 510 && $r['ergaenzt'] === 0 && in_array(['warn', 'ohne Pflichtpause'], $r['warn'], true), '„nicht ergänzen“ der Leitung');
$r = Zeiten::rechnen([$e('08:00', '')], false, $jetzt);
check($r['vergessen'] && $r['netto'] === 0 && $r['warn'][0] === ['err', 'Abmeldung fehlt'] && $r['bis'] === 0, 'Abmeldung fehlt: zählt nicht');
$r = Zeiten::rechnen([$e('08:00', '')], false, $t('2026-12-01 11:30'));
check($r['laeuft'] && $r['netto'] === 210 && $r['bis'] === 0, 'laufender Tag zählt bis jetzt');
$r = Zeiten::rechnen([$e('08:00', '12:00', [], ['geloescht' => 1]), $e('13:00', '15:00', [], ['geaendert' => 1])], false, $jetzt);
check($r['netto'] === 120 && in_array(['opt', 'geändert'], $r['warn'], true), 'gestrichene Einträge zählen nicht, Geändertes ist markiert');

// Wertungsrahmen (Zeitmodell): Zeit außerhalb zählt nur mit Freigabe
$rahmen = ['id' => 1, 'name' => 'Früh', 'ab' => 420, 'bis' => 1080];
$r = Zeiten::rechnen([$e('06:48', '15:00', [['12:00', '12:30']])], false, $jetzt, $rahmen);
check($r['anwesend'] === 492 && $r['gearbeitet'] === 462 && $r['vor'] === 12 && $r['nach'] === 0 && $r['netto'] === 450 && $r['offen'] === 12 && in_array(['warn', '0:12 Std. außerhalb des Rahmens – noch nicht entschieden'], $r['warn'], true), 'vor 07:00 zählt nicht: ' . json_encode($r));
check(end($r['weg']) === ['Gewertet', 450, 'sum'] && array_sum(array_map(fn($z) => $z[2] === 'sum' || $z[2] === 'hin' ? 0 : $z[1], $r['weg'])) === 450, 'Rechenweg geht auf');
$r = Zeiten::rechnen([$e('06:48', '15:00', [['12:00', '12:30']])], false, $jetzt, $rahmen, 12);
check($r['netto'] === 462 && $r['frei'] === 12 && $r['offen'] === 0 && in_array(['opt', 'Überstunden freigegeben'], $r['warn'], true), 'freigegeben zählt');
$r = Zeiten::rechnen([$e('06:30', '19:00', [['06:30', '06:50'], ['18:20', '18:40']])], false, $jetzt, $rahmen, 5);
check($r['vor'] === 10 && $r['nach'] === 40 && $r['draussen'] === 50 && $r['frei'] === 5 && $r['netto'] === $r['gearbeitet'] - 45, 'Pausen außerhalb zählen nicht doppelt, Freigabe nur bis zur Zeit außerhalb');
$r = Zeiten::rechnen([$e('08:00', '16:00')], false, $jetzt, $rahmen);
check($r['draussen'] === 0 && $r['netto'] === 450, 'innerhalb: wie ohne Rahmen');
check(Zeiten::minLesen('07:00', 'x') === 420 && Zeiten::minLesen('', 'x') === -1 && fehler(fn() => Zeiten::minLesen('25:00', 'Ab'), 'Uhrzeit') && Zeiten::minText(1080) === '18:00', 'Uhrzeiten lesen');

// ---- Stempeln ----------------------------------------------------------------------------------------------------------
Zeiten::$jetzt = $t('2026-12-01 07:58:40');
check(Zeiten::stand($id)['stand'] === 'aus', 'anfangs nicht eingestempelt');
check(fehler(fn() => Zeiten::stempeln($m, 'geht'), 'nicht eingestempelt') && fehler(fn() => Zeiten::stempeln($m, 'pause'), 'nicht eingestempelt') && fehler(fn() => Zeiten::stempeln($m, 'tanzen'), 'Unbekannte'), 'falsche Reihenfolge');
check(fehler(fn() => Zeiten::stempeln($m, 'kommt', 'nachtrag'), 'Quelle'), 'Quelle geprüft');
$s = Zeiten::stempeln($m, 'kommt', 'anmeldung');
check($s['stand'] === 'an' && $s['seit'] === $t('2026-12-01 07:58') && $s['text'] === 'Kommen um 07:58 Uhr gestempelt.', 'Kommen auf volle Minute');
check(fehler(fn() => Zeiten::stempeln($m, 'kommt'), 'schon eingestempelt'), 'kein zweites Kommen');
Zeiten::$jetzt = $t('2026-12-01 12:00');
check(Zeiten::stempeln($m, 'pause')['stand'] === 'pause' && fehler(fn() => Zeiten::stempeln($m, 'pause'), 'läuft schon'), 'Pause');
Zeiten::$jetzt = $t('2026-12-01 12:30');
check(Zeiten::stempeln($m, 'weiter')['stand'] === 'an' && fehler(fn() => Zeiten::stempeln($m, 'weiter'), 'keine Pause'), 'Pause beendet');
Zeiten::$jetzt = $t('2026-12-01 16:28');
$s = Zeiten::stempeln($m, 'geht');
check($s['stand'] === 'aus' && $s['art'] === 'geht', 'Gehen');
$tage = Zeiten::tage($m, '2026-12-01', '2026-12-01');
check(count($tage) === 1 && $tage['2026-12-01']['netto'] === 480 && $tage['2026-12-01']['pause'] === 30 && $tage['2026-12-01']['ergaenzt'] === 0 && $tage['2026-12-01']['warn'] === [], 'Tag gerechnet: ' . json_encode($tage['2026-12-01']['warn']));
$z = $tage['2026-12-01']['eintraege'][0];
check($z['quelle'] === 'anmeldung' && $z['quelle_geht'] === 'klick' && $z['kommt_roh'] === $z['kommt'] && $z['geht_roh'] === $z['geht'], 'Quelle und Urfassung');

// Umkleidezeit: Kommen zählt früher, Gehen später; der Augenblick des Stempelns bleibt
check(fehler(fn() => Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_um_kommt' => '45']), 'Umkleidezeit'), 'Umkleidezeit höchstens 30 Minuten');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_selbst' => '1', 'zeit_um_kommt' => '5', 'zeit_um_geht' => '4']);
check(Zeiten::einstellung('zeit_fragen_an') === '0' && Zeiten::einstellung('zeit_um_kommt') === '5', 'Einstellungen gespeichert');
Zeiten::$jetzt = $t('2026-12-02 07:30');   // 15 Stunden nach dem Gehen
Zeiten::stempeln($m, 'kommt');
Zeiten::$jetzt = $t('2026-12-02 13:00');
Zeiten::stempeln($m, 'pause');
Zeiten::stempeln($m, 'geht');   // Pause ohne Dauer fällt weg
$tage = Zeiten::tage($m, '2026-12-02', '2026-12-02');
$z = $tage['2026-12-02']['eintraege'][0];
check($z['kommt'] === $t('2026-12-02 07:25') && $z['kommt_roh'] === $t('2026-12-02 07:30') && $z['um_kommt'] === 5 && $z['geht'] === $t('2026-12-02 13:04') && $z['geht_roh'] === $t('2026-12-02 13:00') && $z['um_geht'] === 4, 'Umkleidezeit');
check($z['pausen'] === [] && $tage['2026-12-02']['netto'] === 339 && $tage['2026-12-02']['warn'] === [], 'leere Pause entfernt, 5:39 ohne Pflichtpause');
// Wieder Kommen kurz nach dem Gehen: nicht vor das letzte Gehen zurückrechnen
Zeiten::$jetzt = $t('2026-12-02 13:06');
Zeiten::stempeln($m, 'kommt');
$z = Zeiten::stand($id)['eintrag'];
check($z['kommt'] === $t('2026-12-02 13:04') && $z['um_kommt'] === 2, 'Umkleidezeit überschneidet nicht');
Zeiten::$jetzt = $t('2026-12-02 18:00');
Zeiten::stempeln($m, 'geht');   // zählt bis 18:04
// Schon zurück, bevor die Umkleidezeit des Gehens um ist: Sie endet mit dem neuen Kommen, nichts zählt doppelt
Zeiten::$jetzt = $t('2026-12-02 18:02');
Zeiten::stempeln($m, 'kommt');
$z = Zeiten::stand($id)['eintrag'];
$alle = Zeiten::tage($m, '2026-12-02', '2026-12-02')['2026-12-02']['eintraege'];
$davor = $alle[count($alle) - 2];
check($z['kommt'] === $t('2026-12-02 18:02') && $z['um_kommt'] === 0 && $davor['geht'] === $t('2026-12-02 18:02') && $davor['um_geht'] === 2 && $davor['geht_roh'] === $t('2026-12-02 18:00'), 'schnelle Rückkehr: Umkleidezeit des Gehens gekürzt');
Zeiten::$jetzt = $t('2026-12-02 18:30');
Zeiten::stempeln($m, 'geht');
Speicher::pdo()->prepare('DELETE FROM zeiten WHERE id = ?')->execute([$z['id']]);
Speicher::pdo()->prepare('UPDATE zeiten SET geht = ?, um_geht = 4 WHERE id = ?')->execute([$t('2026-12-02 18:04'), $davor['id']]);
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_selbst' => '1', 'zeit_fragen_an' => '1', 'zeit_fragen_ab' => '1']);
// Nachtschicht in der Nacht der Zeitumstellung (25.10.2026: die Stunde von 2 bis 3 Uhr gibt es zweimal): „Gehen“ ist die Uhrzeit am nächsten Tag
$nacht = Zeiten::nachtragen($id, ['tag' => '2026-10-24', 'kommt' => '22:00', 'geht' => '06:00', 'pausen' => '01:00-01:30', 'grund' => 'Nachtdienst nachgetragen'], $erika, true);
$z = Zeiten::eintrag($nacht);
check(date('Y-m-d H:i', $z['geht']) === '2026-10-25 06:00' && $z['geht'] - $z['kommt'] === 9 * 3600 && date('Y-m-d H:i', $z['pausen'][0]['von']) === '2026-10-25 01:00' && $z['pausen'][0]['bis'] - $z['pausen'][0]['von'] === 1800, 'Zeitumstellung: Gehen nach der Uhr, neun Stunden');
$zu = \PraxisherzPersonal\Abschluss::zuschlag(Zeiten::tage($m, '2026-10-24', '2026-10-24'));
check($zu['nacht'] === 510 && $zu['sonntag'] === 390, 'Zeitumstellung: Nacht- und Sonntagsminuten nach der Uhr');
Speicher::pdo()->prepare('DELETE FROM zeiten WHERE id = ?')->execute([$nacht]);
Speicher::pdo()->prepare('DELETE FROM pausen WHERE zeit = ?')->execute([$nacht]);

// Ruhezeit unter 11 Stunden
Zeiten::$jetzt = $t('2026-12-03 04:30');
Zeiten::stempeln($m, 'kommt');
Zeiten::$jetzt = $t('2026-12-03 08:00');
Zeiten::stempeln($m, 'geht');
$tage = Zeiten::tage($m, '2026-12-03', '2026-12-03');
check($tage['2026-12-03']['warn'] === [['warn', 'Ruhezeit nur 10:26 Std.']], 'Ruhezeit: ' . json_encode($tage['2026-12-03']['warn'], JSON_UNESCAPED_UNICODE));

// Abmeldung vergessen: nach 16 Stunden wieder „aus“, neues Kommen möglich
Zeiten::$jetzt = $t('2026-12-04 08:00');
Zeiten::stempeln($m, 'kommt');
Zeiten::$jetzt = $t('2026-12-04 23:59');
check(Zeiten::stand($id)['stand'] === 'an', 'läuft noch');
Zeiten::$jetzt = $t('2026-12-07 07:45');
$s = Zeiten::stand($id);
check($s['stand'] === 'aus' && $s['vergessen'] && $s['vergessen']['tag'] === '2026-12-04', 'Abmeldung fehlt erkannt');
$vergessen = (int)$s['vergessen']['id'];
Zeiten::stempeln($m, 'kommt');
check(Zeiten::stand($id)['stand'] === 'an', 'trotz vergessener Abmeldung wieder eingestempelt');

// ---- Korrigieren: nur mit Grund, Urfassung bleibt, Protokoll --------------------------------------------------------------
Zeiten::$jetzt = $t('2026-12-07 12:00');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30'], $anna, false, $id), 'Grund'), 'ohne Grund keine Korrektur');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '', 'grund' => 'vergessen'], $anna, false, $id), 'Gehen'), 'Gehen nötig, wenn der Eintrag nicht mehr läuft');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '8 Uhr', 'geht' => '16:30', 'grund' => 'vergessen'], $anna, false, $id), 'Uhrzeit'), 'Uhrzeit geprüft');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'pausen' => '17:00-17:30', 'grund' => 'vergessen'], $anna, false, $id), 'liegt nicht zwischen'), 'Pause außerhalb');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'pausen' => '12:00-12:30, 12:15-12:45', 'grund' => 'vergessen'], $anna, false, $id), 'überschneiden'), 'Pausen überschneiden sich');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'pausen' => 'mittags', 'grund' => 'vergessen'], $anna, false, $id), 'so eintragen'), 'Pausenformat');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'grund' => 'vergessen'], $anna, false, $jung), 'nicht ändern'), 'fremder Eintrag ohne Recht');
check(Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'pausen' => '12:00–12:30; 15.00 bis 15.15', 'grund' => 'Abmeldung vergessen', 'pause_frei' => '1'], $anna, false, $id) === $id, 'eigene Korrektur');
$z = Zeiten::eintrag($vergessen);
check($z['geht'] === $t('2026-12-04 16:30') && $z['geht_roh'] === 0 && $z['kommt_roh'] === $t('2026-12-04 08:00') && $z['geaendert'] === 1 && count($z['pausen']) === 2 && $z['pause_frei'] === 0, 'korrigiert; „nicht ergänzen“ nur für die Leitung');
$a = Zeiten::aenderungen($id, '2026-12-01', '2026-12-31');
check(count($a) === 1 && $a[0]['vorher'] === '08:00–offen' && $a[0]['nachher'] === '08:00–16:30, Pause 12:00–12:30, Pause 15:00–15:15' && $a[0]['grund'] === 'Abmeldung vergessen' && $a[0]['login'] === 'anna' && $a[0]['art'] === 'aendern', 'Protokoll: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'grund' => 'Notfall, durchgearbeitet', 'pause_frei' => '1'], $erika, true);
check(Zeiten::eintrag($vergessen)['pause_frei'] === 1 && Zeiten::eintrag($vergessen)['pausen'] === [] && Zeiten::tage($m, '2026-12-04', '2026-12-04')['2026-12-04']['netto'] === 510, 'Leitung: ohne Pflichtpause');
check(fehler(fn() => Zeiten::aendern($vergessen, ['kommt' => '22:00', 'geht' => '15:00', 'grund' => 'Test'], $erika, true), '16 Stunden'), 'zu lang');
// Laufender Eintrag: Kommen korrigieren, Gehen bleibt offen
$lauf = (int)Zeiten::stand($id)['eintrag']['id'];
Zeiten::aendern($lauf, ['kommt' => '07:30', 'geht' => '', 'grund' => 'zu spät gestempelt'], $anna, false, $id);
check(Zeiten::stand($id)['seit'] === $t('2026-12-07 07:30') && Zeiten::stand($id)['stand'] === 'an', 'laufender Eintrag korrigiert');
check(fehler(fn() => Zeiten::aendern($lauf, ['kommt' => '13:00', 'geht' => '', 'grund' => 'Test'], $anna, false, $id), 'Zukunft'), 'nicht in die Zukunft');

// Nachtragen und Streichen
check(fehler(fn() => Zeiten::nachtragen($id, ['tag' => '2026-12-08', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Test'], $anna, false, $id), 'Zukunft'), 'kein Nachtrag für morgen');
check(fehler(fn() => Zeiten::nachtragen($id, ['tag' => '2026-10-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Test'], $anna, false, $id), 'nichts nachtragen'), 'selbst nur laufender und voriger Monat');
check(fehler(fn() => Zeiten::nachtragen($id, ['tag' => '2026-12-04', 'kommt' => '10:00', 'geht' => '12:00', 'grund' => 'Test'], $anna, false, $id), 'schon einen anderen Eintrag'), 'keine Überschneidung');
$n = Zeiten::nachtragen($id, ['tag' => '2026-11-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Fortbildung außer Haus'], $anna, false, $id);
check(Zeiten::eintrag($n)['quelle'] === 'nachtrag' && Zeiten::eintrag($n)['kommt_roh'] === 0 && Zeiten::tage($m, '2026-11-30', '2026-11-30')['2026-11-30']['warn'] === [['opt', 'nachgetragen']], 'Nachtrag markiert');
Zeiten::nachtragen($id, ['tag' => '2026-10-30', 'kommt' => '22:00', 'geht' => '02:00', 'grund' => 'Bereitschaft'], $erika, true);
$r = Zeiten::tage($m, '2026-10-30', '2026-10-31');
check(count($r) === 1 && $r['2026-10-30']['netto'] === 240, 'über Mitternacht zählt zum Tag des Kommens');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_selbst' => '0']);
check(fehler(fn() => Zeiten::loeschen($n, 'doch nicht', $anna, false, $id), 'nicht löschen'), 'Selbstkorrektur ausgeschaltet');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_selbst' => '1']);
check(fehler(fn() => Zeiten::loeschen($n, '', $anna, false, $id), 'Grund'), 'Streichen nur mit Grund');
Zeiten::loeschen($n, 'falscher Tag', $anna, false, $id);
check(Zeiten::tage($m, '2026-11-30', '2026-11-30') === [] && Zeiten::eintrag($n)['geloescht'] === 1 && fehler(fn() => Zeiten::loeschen($n, 'nochmal', $erika, true), 'nicht mehr'), 'gestrichen, bleibt in der Datenbank');
$a = Zeiten::aenderungen($id, '2026-11-30', '2026-11-30');
check(count($a) === 2 && $a[0]['art'] === 'loeschen' && $a[0]['nachher'] === '' && $a[1]['art'] === 'nachtrag' && $a[1]['vorher'] === '', 'Nachtrag und Streichung im Protokoll');

// ---- Woche: Ist und Soll aus dem Vertragsstand ----------------------------------------------------------------------------
$w = Zeiten::woche($m, '2026-11-30');
check($w['soll'] === 1800 && count($w['tage']) === 7 && $w['tage']['2026-11-30'] === null && $w['tage']['2026-12-01']['netto'] === 480 && $w['ist'] === 480 + (339 + 300 - 45) + 210 + 510 && !$w['ueber48'], 'Woche: ' . $w['ist']);
Personal::vertragSpeichern($id, 0, ['ab' => '2026-12-07', 'stunden' => '20', 'tage' => '3', 'urlaub' => '18', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $erika);
check(Zeiten::woche($m, '2026-12-07')['soll'] === 1200 && Zeiten::woche($m, '2026-11-30')['soll'] === 1800, 'Soll folgt dem Vertragsstand');
check(Zeiten::woche($b, '2026-11-30')['soll'] === 0, 'ohne Vertragsstand kein Soll');
check(Zeiten::auffaellig(Zeiten::tage($m, '2026-12-01', '2026-12-31')) === 3, 'Auffällige Tage: ' . Zeiten::auffaellig(Zeiten::tage($m, '2026-12-01', '2026-12-31')));

// ---- Chip ---------------------------------------------------------------------------------------------------------------
check(fehler(fn() => Zeiten::chipSetzen($id, 'ab', $erika), '4 bis 64') && fehler(fn() => Zeiten::chipSetzen($id, '<script>', $erika), '4 bis 64'), 'Chip-Nummer geprüft');
Zeiten::chipSetzen($id, '00 04711 ab', $erika);
$chip = (string)Speicher::pdo()->query('SELECT chip FROM mitarbeiter WHERE id = ' . $id)->fetchColumn();
check(strlen($chip) === 64 && !str_contains($chip, '4711'), 'nur der Prüfwert wird gespeichert');
check(fehler(fn() => Zeiten::chipSetzen($jung, '0004711AB', $erika), 'anderen Akte'), 'Chip nur einmal');
check(fehler(fn() => Zeiten::chip('9999999'), 'nicht erkannt') && fehler(fn() => Zeiten::chip(''), 'nicht erkannt'), 'fremder Chip');
Zeiten::$jetzt = $t('2026-12-07 12:10');
$s = Zeiten::chip('0004711ab');
check($s['art'] === 'geht' && $s['name'] === 'Anna' && $s['stand'] === 'aus' && Zeiten::eintrag($lauf)['quelle_geht'] === 'chip', 'Chip: Gehen');
Zeiten::$jetzt = $t('2026-12-07 14:00');
check(Zeiten::chip('0004711AB')['art'] === 'kommt', 'Chip: Kommen');
Zeiten::stempeln($m, 'pause');
Zeiten::$jetzt = $t('2026-12-07 14:20');
check(Zeiten::chip('0004711AB')['art'] === 'weiter', 'Chip: Pause beenden');
Zeiten::$jetzt = $t('2026-12-07 17:00');
Zeiten::stempeln($m, 'geht');
Zeiten::chipSetzen($id, '', $erika);
check(fehler(fn() => Zeiten::chip('0004711AB'), 'nicht erkannt'), 'Chip entfernt');
// Mitarbeiterkarte am Terminal (die Basis meldet Anmeldename, Zeitpunkt des Auflegens und Arbeitsplatz): jedes Auflegen stempelt einmal
Zeiten::$jetzt = $t('2026-12-08 07:58');
$auf = static fn(int $seit, string $login = 'anna', string $platz = 'platz-empfang'): array => ['login' => $login, 'seit' => $seit, 'platz' => $platz];
$s = Zeiten::karte($auf(1000));
check($s['neu'] && $s['art'] === 'kommt' && $s['name'] === 'Anna' && Zeiten::stand($id)['stand'] === 'an' && Zeiten::eintrag((int)Zeiten::stand($id)['eintrag']['id'])['quelle'] === 'karte', 'Karte: Kommen');
check(Zeiten::karte($auf(1000)) === ['neu' => false] && Zeiten::stand($id)['stand'] === 'an', 'liegende Karte stempelt nicht noch einmal');
Zeiten::$jetzt = $t('2026-12-08 07:59');
$s = Zeiten::karte($auf(1060));
check($s['neu'] && $s['art'] === 'schon' && str_contains($s['text'], '07:58') && Zeiten::stand($id)['stand'] === 'an', 'gleich wieder aufgelegt: nichts geändert');
Zeiten::$jetzt = $t('2026-12-08 12:30');
$s = Zeiten::karte($auf(17000));
check($s['neu'] && $s['art'] === 'geht' && Zeiten::stand($id)['stand'] === 'aus', 'Karte: Gehen');
Zeiten::$jetzt = $t('2026-12-08 13:30');
check(Zeiten::karte($auf(17000), null) === ['neu' => false], 'dieselbe Auflage auch später nicht');
check(Zeiten::karte($auf(17000, 'anna', 'platz-labor'))['art'] === 'kommt', 'anderer Arbeitsplatz zählt für sich');
check(fehler(fn() => Zeiten::karte($auf(20000, 'unbekannt')), 'keine Personalakte') && Zeiten::karte($auf(20000, 'unbekannt')) === ['neu' => false], 'Karte ohne Personalakte: einmal Meldung');
Speicher::pdo()->exec("DELETE FROM zeiten WHERE quelle = 'karte'");
// Anmeldung mit der eigenen Karte am PC: erster Arbeitsbeginn des Tages von selbst (wählbar), Pause endet beim Auflegen
Zeiten::$jetzt = $t('2026-12-09 07:58');
$an = static fn(string $zeit, string $login = 'anna'): array => ['login' => $login, 'seit' => (int)strtotime($zeit), 'platz' => 'platz-empfang'];
check(Zeiten::VORGABEN['zeit_karte_kommt'] === '0' && Zeiten::VORGABEN['zeit_karte_weiter'] === '1', 'Vorgabe: nicht von selbst einstempeln, Pause endet mit der Karte');
check(Zeiten::karteAnmeldung($an('2026-12-09 07:57'), 'anna') === null && Zeiten::stand($id)['stand'] === 'aus', 'ohne Einstellung stempelt die Anmeldung nicht');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_karte_kommt' => '1', 'zeit_karte_weiter' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']);
check(Zeiten::karteAnmeldung(null, 'anna') === null && Zeiten::karteAnmeldung($an('2026-12-09 07:58'), 'ben') === null && Zeiten::stand($id)['stand'] === 'aus', 'ohne Karte oder mit fremder Karte (Terminal) geschieht nichts');
$s = Zeiten::karteAnmeldung($an('2026-12-09 07:56'), 'anna');
$e = Zeiten::stand($id)['eintrag'];
check($s !== null && $s['art'] === 'kommt' && str_contains($s['text'], '07:56') && $e['quelle'] === 'karte' && Zeiten::uhr($e['kommt']) === '07:56', 'erste Anmeldung des Tages stempelt den Arbeitsbeginn zum Augenblick des Auflegens');
check(Zeiten::karteAnmeldung($an('2026-12-09 07:56'), 'anna') === null, 'liegende Karte stempelt nicht noch einmal');
// am Sichtschutz vorgemerkt: Pause beginnen; beim nächsten Auflegen endet sie
$wunsch = static fn(string $kennung, string $art, string $zeit, string $login = 'anna'): array => ['id' => str_pad($kennung, 16, '0'), 'login' => $login, 'art' => $art, 'zeit' => (int)strtotime($zeit)];
Zeiten::$jetzt = $t('2026-12-09 12:40');
check(Zeiten::kartenStempel([$wunsch('a1', 'pause', '2026-12-09 12:05')]) === 1 && Zeiten::stand($id)['stand'] === 'pause' && Zeiten::uhr(Zeiten::stand($id)['seit']) === '12:05', 'Pause vom Sichtschutz mit der Uhrzeit des Klicks');
check(Zeiten::kartenStempel([$wunsch('a1', 'pause', '2026-12-09 12:05')]) === 0, 'derselbe Wunsch nur einmal');
$s = Zeiten::karteAnmeldung($an('2026-12-09 12:38'), 'anna');
$e = Zeiten::stand($id)['eintrag'];
check($s !== null && $s['art'] === 'weiter' && Zeiten::stand($id)['stand'] === 'an' && count($e['pausen']) === 1 && Zeiten::uhr($e['pausen'][0]['bis']) === '12:38', 'Karte wieder aufgelegt: Pause beendet');
// Ausstempeln vom Sichtschutz; verarbeitet wird es erst mit der nächsten Anfrage (hier am nächsten Morgen), mit der Uhrzeit des Klicks
Zeiten::$jetzt = $t('2026-12-10 07:50');
check(Zeiten::kartenStempel([$wunsch('a1', 'pause', '2026-12-09 12:05'), $wunsch('a2', 'geht', '2026-12-09 17:03'), $wunsch('a3', 'geht', '2026-12-09 17:04'), $wunsch('a4', 'pause', '2026-12-09 17:05'),
    $wunsch('a5', 'geht', '2026-12-09 17:06', 'unbekannt'), $wunsch('a6', 'kommt', '2026-12-09 17:07'), $wunsch('a7', 'geht', '2026-12-11 09:00')]) === 1, 'nur der passende Wunsch stempelt; doppelte, fremde, unbekannte und künftige verfallen');
$st = Speicher::pdo()->query("SELECT geht, quelle_geht FROM zeiten WHERE tag = '2026-12-09' AND mitarbeiter = " . $id)->fetch();
check(Zeiten::stand($id)['stand'] === 'aus' && Zeiten::uhr((int)$st['geht']) === '17:03' && $st['quelle_geht'] === 'karte', 'Ausstempeln mit der Uhrzeit des Klicks');
// später am selben Tag wiederkommen: nicht von selbst; neuer Tag: wieder
Zeiten::$jetzt = $t('2026-12-09 19:00');
check(Zeiten::karteAnmeldung($an('2026-12-09 18:59'), 'anna') === null && Zeiten::stand($id)['stand'] === 'aus', 'zweite Anmeldung am selben Tag stempelt nicht ein');
Zeiten::$jetzt = $t('2026-12-10 09:30');
$s = Zeiten::karteAnmeldung($an('2026-12-10 07:55'), 'anna');
check($s !== null && Zeiten::uhr(Zeiten::stand($id)['eintrag']['kommt']) === '09:30', 'Auflegen lange her (erste Anfrage kommt spät): es zählt der Augenblick der Anfrage');
// Pause läuft, Einstellung aus: Karte beendet sie nicht
Zeiten::stempeln($m, 'pause');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_karte_kommt' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']);
Zeiten::$jetzt = $t('2026-12-10 10:00');
check(Zeiten::karteAnmeldung($an('2026-12-10 09:59'), 'anna') === null && Zeiten::stand($id)['stand'] === 'pause', 'ohne die Einstellung bleibt die Pause');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1', 'zeit_fragen_an' => '1', 'zeit_fragen_ab' => '1', 'zeit_selbst' => '1', 'zeit_karte_weiter' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']);
Speicher::pdo()->exec("DELETE FROM pausen WHERE zeit IN (SELECT id FROM zeiten WHERE tag >= '2026-12-09')");
Speicher::pdo()->exec("DELETE FROM zeiten WHERE tag >= '2026-12-09'");   // die folgenden Prüfungen rechnen mit dem Stand vom 07.12.
Zeiten::$jetzt = $t('2026-12-07 17:00');

// Teilnahme und Hauptschalter
Zeiten::teilnahme($jung, false, $erika);
check(fehler(fn() => Zeiten::stempeln(Personal::mitarbeiter($jung), 'kommt'), 'keine Zeiterfassung'), 'ohne Teilnahme kein Stempeln');
Zeiten::einstellungenSpeichern([]);
check(!Zeiten::an() && fehler(fn() => Zeiten::stempeln($m, 'kommt'), 'ausgeschaltet'), 'Zeiterfassung ausgeschaltet');
Zeiten::einstellungenSpeichern(['zeit_an' => '1', 'zeit_pause_auto' => '1']);

// ---- Auswertung als CSV ---------------------------------------------------------------------------------------------------
$csv = Zeiten::csv('2026-12');
check(str_starts_with($csv, "\xEF\xBB\xBF\"Personalnummer\";\"Name\";\"Datum\"") && str_contains($csv, '"7";"Anna Muster";"01.12.2026";"Di";"07:58";"16:28";"30";"0";"0";"8:00";"8,00";""')
    && str_contains($csv, '"04.12.2026";"Fr";"08:00";"16:30";"0";"0";"0";"8:30";"8,50";"ohne Pflichtpause, über 8 Stunden, geändert"') && str_contains($csv, '"Summe Dezember 2026"') && !str_contains($csv, 'Ben'), 'CSV: ' . $csv);
check(substr_count(Zeiten::csv('2026-12', $jung), "\r\n") === 1, 'CSV nur für eine Akte');
Speicher::pdo()->exec("UPDATE mitarbeiter SET personalnr = '=1+1' WHERE id = $id");
check(str_contains(Zeiten::csv('2026-12', $id), "\"'=1+1\";"), 'keine Formeln in der CSV');

// Korrektur beantragen und freigeben: ohne Freigabe ändert sich nichts
Speicher::pdo()->exec("UPDATE mitarbeiter SET personalnr = '' WHERE id = $id");
Speicher::einstellen('zeit_selbst', '1');
// Regel „ohne Freigabe“: heute ist Montag, der 07.12.2026
$regel = static function (string $r): array { Speicher::einstellen('zeit_frei', $r); return array_map(fn($tag) => Zeiten::ohneAntrag($tag), ['2026-12-07', '2026-12-04', '2026-11-30', '2026-10-30']); };
check($regel('nie') === [false, false, false, false] && $regel('tag') === [true, false, false, false] && $regel('woche') === [true, false, false, false] && $regel('monat') === [true, true, false, false] && $regel('immer') === [true, true, true, false], 'Regel: bis wann ohne Freigabe');
Zeiten::einstellungenSpeichern(['zeit_selbst' => '1', 'zeit_pause_auto' => '1', 'zeit_frei' => 'unsinn', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0']);
check(Zeiten::einstellung('zeit_frei') === 'woche', 'unbekannte Regel = Vorgabe (laufende Woche)');
Speicher::einstellen('zeit_an', '1');
$vor = Zeiten::fassung(Zeiten::eintrag($vergessen));
check(fehler(fn() => Zeiten::beantragen('aendern', $vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'grund' => 'Test'], $anna, $jung), 'keine Korrektur beantragen') && fehler(fn() => Zeiten::beantragen('aendern', $vergessen, ['kommt' => '08:00', 'geht' => '16:30', 'grund' => 'Test'], $anna, $id), 'unverändert')
    && fehler(fn() => Zeiten::beantragen('aendern', $vergessen, ['kommt' => '08:00', 'geht' => '17:00', 'grund' => str_repeat('x', 141)], $anna, $id), '140') && fehler(fn() => Zeiten::beantragen('nachtragen', 0, ['tag' => '2026-10-30', 'kommt' => '08:00', 'geht' => '12:00', 'grund' => 'Test'], $anna, $id), 'keine Korrektur'), 'Antrag geprüft wie eine Korrektur');
$a1 = Zeiten::beantragen('aendern', $vergessen, ['kommt' => '08:00', 'geht' => '17:00', 'pausen' => '12:00-12:30', 'grund' => 'länger geblieben'], $anna, $id);
check(Zeiten::fassung(Zeiten::eintrag($vergessen)) === $vor && count(Zeiten::antraegeOffen()) === 1 && Zeiten::antrag($a1)['nachher'] === '08:00–17:00, Pause 12:00–12:30, ohne Pflichtpause' && Zeiten::antrag($a1)['vorher'] === $vor, 'Antrag gespeichert, Zeit unverändert');
check(fehler(fn() => Zeiten::beantragen('loeschen', $vergessen, ['grund' => 'doppelt'], $anna, $id), 'wartet schon') && fehler(fn() => Zeiten::antragEntscheiden($a1, true, $anna), 'andere Person') && fehler(fn() => Zeiten::antragZurueck($a1, $jung), 'wartet nicht'), 'ein Antrag je Eintrag; nicht selbst freigeben; nur selbst zurückziehen');
$zahl = count(Zeiten::aenderungen($id, '2026-12-01', '2026-12-31'));
Zeiten::antragEntscheiden($a1, true, $erika);
$z = Zeiten::eintrag($vergessen);
$pr = Zeiten::aenderungen($id, '2026-12-01', '2026-12-31');
check($z['geht'] === $t('2026-12-04 17:00') && $z['pause_frei'] === 1 && count($pr) === $zahl + 1 && $pr[0]['login'] === 'anna' && str_ends_with($pr[0]['grund'], 'länger geblieben · freigegeben von ' . $erika['name']) && Zeiten::antraegeOffen() === [], 'Freigabe trägt ein; Protokoll nennt beide; „ohne Pflichtpause“ bleibt');
check(fehler(fn() => Zeiten::antragEntscheiden($a1, false, $erika), 'wartet nicht'), 'nur einmal entscheiden');
// inzwischen geänderter Eintrag: Freigabe verweigert; ablehnen; zurückziehen
$a2 = Zeiten::beantragen('loeschen', $vergessen, ['grund' => 'falscher Tag'], $anna, $id);
Zeiten::aendern($vergessen, ['kommt' => '08:00', 'geht' => '16:45', 'grund' => 'Leitung korrigiert'], $erika, true);
check(fehler(fn() => Zeiten::antragEntscheiden($a2, true, $erika), 'inzwischen geändert'), 'veralteter Antrag wird nicht eingetragen');
Zeiten::antragEntscheiden($a2, false, $erika, 'bitte neu stellen');
check(Zeiten::eintrag($vergessen)['geloescht'] === 0 && count(Zeiten::antraegeAbgelehnt($id, true)) === 1 && Zeiten::antraegeAbgelehnt($id) === [] && Zeiten::antraegeVon($id, '2026-12-01', '2026-12-31')[0]['bemerkung'] === 'bitte neu stellen', 'abgelehnt mit Bemerkung, einmal gemeldet');
$a3 = Zeiten::beantragen('nachtragen', 0, ['tag' => '2026-12-03', 'kommt' => '20:00', 'geht' => '21:00', 'grund' => 'Teambesprechung'], $anna, $id);
Zeiten::antragZurueck($a3, $id);
check(Zeiten::antrag($a3) === null && Zeiten::antraegeOffen() === [], 'zurückgezogen');

// Zeitmodelle: Vorgabe, Zuordnung, Freigabe der Überstunden
check(fehler(fn() => Zeiten::modellSpeichern(0, ['name' => 'X', 'ab' => '18:00', 'bis' => '07:00']), 'nach') && fehler(fn() => Zeiten::modellSpeichern(0, ['name' => '']), 'Namen'), 'Zeitmodell prüfen');
$fr = Zeiten::modellSpeichern(0, ['name' => 'Frühdienst', 'ab' => '07:00', 'bis' => '']);
$sp = Zeiten::modellSpeichern(0, ['name' => 'Spät', 'ab' => '', 'bis' => '19:00']);
check(Zeiten::rahmenText(Zeiten::modell($fr)) === 'ab 07:00 Uhr' && Zeiten::rahmen(Personal::mitarbeiter($id)) === null, 'ohne Vorgabe kein Rahmen');
Zeiten::nachtragen($id, ['tag' => '2026-11-20', 'kommt' => '06:40', 'geht' => '13:00', 'grund' => 'Inventur'], $erika, true);
$vor = Zeiten::tage(Personal::mitarbeiter($id), '2026-11-20', '2026-11-20')['2026-11-20']['netto'];
Zeiten::vorgabeSetzen((string)$fr);
$m2 = Personal::mitarbeiter($id);
$tg = Zeiten::tage($m2, '2026-11-20', '2026-11-20')['2026-11-20'];
check($tg['vor'] === 20 && $tg['netto'] === $vor - 20 && Zeiten::rahmen($m2)['name'] === 'Frühdienst', 'Vorgabe der Praxis gilt');
check(count(array_filter(Zeiten::ausserhalbOffen('2026-11-01', $t('2026-12-07 12:00')), fn($x) => $x['tag'] === '2026-11-20')) === 1, 'Liste außerhalb');
check(fehler(fn() => Zeiten::ueberstundenFreigeben($id, '2026-11-20', $anna, $id), 'andere Person') && fehler(fn() => Zeiten::ueberstundenFreigeben($id, '2026-11-19', $erika, 0), 'keine Zeit'), 'eigene und leere Tage nicht freigeben');
check(Zeiten::ueberstundenFreigeben($id, '2026-11-20', $erika, 0) === 20, 'freigegeben');
$tg = Zeiten::tage(Personal::mitarbeiter($id), '2026-11-20', '2026-11-20')['2026-11-20'];
check($tg['netto'] === $vor && $tg['freigabe']['name'] === 'Dr. med. Erika Beispiel' && !in_array('2026-11-20', array_column(Zeiten::ausserhalbOffen('2026-11-01', $t('2026-12-07 12:00')), 'tag'), true), 'zählt nach Freigabe, nicht mehr offen');
check(str_contains(Zeiten::csv('2026-11', $id), '"20.11.2026";"Fr";"06:40";"13:00";"0";"20";"0";"6:00";'), 'CSV mit Freigabe');
Zeiten::freigabeZurueck($id, '2026-11-20', $erika);
Zeiten::zuordnen($id, '-1', $erika);
check(Zeiten::rahmen(Personal::mitarbeiter($id)) === null && Zeiten::tage(Personal::mitarbeiter($id), '2026-11-20', '2026-11-20')['2026-11-20']['netto'] === $vor, 'ohne Rahmen für diese Person');
Zeiten::zuordnen($id, (string)$sp, $erika);
Zeiten::modellLoeschen($sp);
check((int)Personal::mitarbeiter($id)['zeitmodell'] === 0 && Zeiten::modell($sp) === null, 'gelöscht: zurück zur Vorgabe');
Zeiten::modellLoeschen($fr);
check(Zeiten::einstellung('zeit_modell') === '0', 'Vorgabe gelöscht');
// --- Rohbuchungen, Prüfsummenkette, Protokoll bleibt beim Löschen der Akte, Exporte ---
use PraxisherzPersonal\Kette;
$kp = Speicher::pdo();
$kid = Personal::speichern(0, ['vorname' => 'Karla', 'nachname' => 'Kette', 'art' => 'mfa', 'geburt' => '1985-01-01', 'eintritt' => '2020-01-01', 'personalnr' => 'K-77'], ['anna', 'ben'], $erika);
$km = Personal::mitarbeiter($kid);
$t0 = (int)strtotime('2026-11-02 08:00:17');
$rohVor = (int)$kp->query('SELECT COUNT(*) FROM zeit_roh')->fetchColumn();
Zeiten::stempeln($km, 'kommt', 'klick', $t0);
Zeiten::stempeln($km, 'pause', 'klick', $t0 + 4 * 3600 + 5);
Zeiten::stempeln($km, 'weiter', 'klick', $t0 + 4 * 3600 + 1900);
Zeiten::stempeln($km, 'geht', 'klick', $t0 + 8 * 3600);
$roh = Zeiten::rohbuchungen($kid, '2026-11-02', '2026-11-02');
check(count($roh) === 4 && array_column($roh, 'art') === ['kommt', 'pause', 'weiter', 'geht'] && (int)$roh[0]['zeit'] === $t0 && (int)$roh[1]['zeit'] === $t0 + 4 * 3600 + 5 && $roh[0]['herkunft'] === 'stempel' && strlen($roh[3]['kette']) === 64,
    'jeder Stempel steht sekundengenau als Rohbuchung, auch die Pause: ' . json_encode(array_column($roh, 'art')));
check((int)$kp->query('SELECT COUNT(*) FROM zeit_roh')->fetchColumn() === $rohVor + 4 && Kette::pruefen('zeit_roh')['ok'], 'Kette der Rohbuchungen stimmt');
$ke = (int)$roh[0]['eintrag'];
check(count(Zeiten::rohZuEintrag($ke)) === 4, 'Rohbuchungen hängen am Eintrag');
Zeiten::aendern($ke, ['kommt' => '08:15', 'geht' => '16:00', 'grund' => 'Zu früh gestempelt'], $erika, true);
check(count(Zeiten::rohZuEintrag($ke)) === 4 && (int)Zeiten::rohZuEintrag($ke)[0]['zeit'] === $t0, 'eine Korrektur ändert die Rohbuchungen nicht');
$stand = Kette::stand();
check($stand['zeit_aenderungen']['ok'] && $stand['zeit_aenderungen']['zahl'] >= 1 && strlen($stand['zeit_aenderungen']['kopf']) === 64, 'Kette des Änderungsprotokolls stimmt');
$alle = Zeiten::aenderungenAlle('2026-11-01', '2026-11-30');
check(count(array_filter($alle, fn($x) => (int)$x['mitarbeiter'] === $kid)) === 1, 'Gesamtansicht: Änderung der Person im Monat');
$csv = Zeiten::rohCsv('2026-11', $kid);
check(substr_count($csv, "\r\n") === 5 && str_contains($csv, '"K-77";"Karla Kette";"02.11.2026";"08:00:17";"Kommen"') && str_contains($csv, '"Pause beginnt"') && str_contains($csv, '"gestempelt"'), 'Rohbuchungen als CSV: ' . $csv);
$csv = Zeiten::protokollCsv('2026-11', $kid);
check(substr_count($csv, "\r\n") === 2 && str_contains($csv, '"Zu früh gestempelt"') && str_contains($csv, '"geändert"') && str_contains($csv, '"Dr. med. Erika Beispiel"'), 'Protokoll als CSV: ' . $csv);
// Manipulation fällt auf
$aid = (int)$kp->query('SELECT id FROM zeit_aenderungen WHERE mitarbeiter = ' . $kid)->fetchColumn();
$kp->exec("UPDATE zeit_aenderungen SET grund = 'gefälscht' WHERE id = $aid");
check(!Kette::pruefen('zeit_aenderungen')['ok'] && Kette::pruefen('zeit_aenderungen')['fehler'] === $aid, 'geänderte Zeile im Protokoll fällt auf');
$kp->exec("UPDATE zeit_aenderungen SET grund = 'Zu früh gestempelt' WHERE id = $aid");
check(Kette::pruefen('zeit_aenderungen')['ok'], 'zurückgestellt: Kette stimmt wieder');
$rid = (int)$roh[1]['id'];
$alt = $kp->query("SELECT * FROM zeit_roh WHERE id = $rid")->fetch(\PDO::FETCH_ASSOC);
$kp->exec("DELETE FROM zeit_roh WHERE id = $rid");
check(!Kette::pruefen('zeit_roh')['ok'] && Kette::pruefen('zeit_roh')['fehler'] === (int)$roh[2]['id'], 'entfernte Rohbuchung fällt an der nächsten Zeile auf');
$kp->prepare('INSERT INTO zeit_roh (id, mitarbeiter, eintrag, art, zeit, quelle, herkunft, wann, kette) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$alt['id'], $alt['mitarbeiter'], $alt['eintrag'], $alt['art'], $alt['zeit'], $alt['quelle'], $alt['herkunft'], $alt['wann'], $alt['kette']]);
check(Kette::pruefen('zeit_roh')['ok'], 'wieder eingesetzt: Kette stimmt');
// Akte löschen: Protokoll und Rohbuchungen bleiben mit Namen
Personal::loeschen($kid);
check(Personal::mitarbeiter($kid) === null && count(Zeiten::rohbuchungen($kid, '2026-11-02', '2026-11-02')) === 4 && count(Zeiten::aenderungen($kid, '2026-11-01', '2026-11-30')) === 1
    && (Zeiten::personenNamen()[$kid] ?? null) === ['name' => 'Karla Kette', 'nummer' => 'K-77', 'geloescht' => true] && Kette::stand()['zeit_roh']['ok'] && Kette::stand()['zeit_aenderungen']['ok'], 'nach dem Löschen der Akte bleiben Protokoll und Rohbuchungen mit Namen');
check(str_contains(Zeiten::rohCsv('2026-11'), '"Karla Kette"'), 'Export nennt die gelöschte Person weiter');
// Aufbewahrungsfrist: nur vom Anfang her, der Rest bleibt prüfbar
$nVor = Kette::pruefen('zeit_roh')['zahl'];
$weg = Kette::kuerzen('zeit_roh', (int)$kp->query('SELECT zeit FROM zeit_roh ORDER BY id LIMIT 1')->fetchColumn() + 1);
check($weg >= 1 && Kette::pruefen('zeit_roh')['ok'] && Kette::pruefen('zeit_roh')['zahl'] === $nVor - $weg && Kette::anker('zeit_roh') !== '', 'gekürzte Kette bleibt prüfbar (Anker): ' . $weg);
check(Kette::kuerzen('zeit_roh', 0) === 0, 'nichts vor der Grenze: nichts entfernt');

echo "ok\n";
