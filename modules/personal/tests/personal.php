<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul personal: Fachlogik (Akten, Vertragsstände, Tarif, Sonderzahlung, Rechner, Nachweise, Gespräche, Dokumente, Fristen, E-Mail). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Checklisten, Dokumente, Fristen, Gespraeche, Nachweise, Personal, Speicher, Tarif, Urlaub, Werdegang, Zeugnis};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-test-' . bin2hex(random_bytes(4));
mkdir("$dir/schluessel", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
$k = new PraxisherzModul('personal', ['PRAXISHERZ_BENUTZER' => 'erika'], "$dir/verbindungen", "$dir/schluessel");
Gespraeche::$zu = static fn(string $t): string => $k->verschluesseln($t, 'gespraech');
Gespraeche::$auf = static fn(string $t): string => $k->entschluesseln($t, 'gespraech');
Zeugnis::$zu = static fn(string $t): string => $k->verschluesseln($t, 'zeugnis');
Zeugnis::$auf = static fn(string $t): string => $k->entschluesseln($t, 'zeugnis');
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$alle = ['akte' => true, 'gehalt' => true, 'fortbildungen' => true, 'gespraeche' => true];
$heute = '2026-12-02';

// Grundausstattung
check(count(Nachweise::arten()) === count(Nachweise::GRUNDAUSSTATTUNG) && count(Tarif::fassungen()) === 1, 'Arten und Tarif beim ersten Start');
check(substr(sprintf('%o', fileperms("$dir/daten/personal.db")), -3) === '600', 'Datenbank nur für das Modul lesbar');
$t = Tarif::gueltig($heute);
check($t['teiler'] === 167 && (float)$t['wochenstunden'] === 38.5 && count($t['stufen']) === 9 && count($t['tabelle']) === 6, 'Tarif: Aufbau');
foreach ($t['tabelle'] as $zeile) for ($i = 1; $i < 9; $i++) check($zeile[$i] > $zeile[$i - 1], 'Tarif: Stufen steigen');
for ($g = 2; $g <= 6; $g++) check($t['tabelle'][(string)$g][0] > $t['tabelle'][(string)($g - 1)][0], 'Tarif: Gruppen steigen');

// Prüfer und Formatierer
check(Personal::datum('01.02.2015', 'x') === '2015-02-01' && Personal::datum('', 'x') === '' && fehler(fn() => Personal::datum('31.02.2026', 'Datum'), 'gültiges Datum'), 'Datum');
check(Personal::cent('2.540,00', 'x') === 254000 && Personal::cent('2540.5', 'x') === 254050 && Personal::cent('', 'x') === 0 && fehler(fn() => Personal::cent('abc', 'Betrag'), 'Betrag'), 'Betrag');
check(Personal::euro(265791) === '2.657,91 €' && Personal::komma(38.5) === '38,5' && Personal::d('2026-12-01') === '01.12.2026', 'Formate');

// Akten
$logins = ['anna', 'ben', 'erika'];
$anna = Personal::speichern(0, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01',
    'email' => 'anna@example.org', 'notfall' => 'Max Mustermann, 0151 0000000'], $logins, $erika);
check(Personal::mitarbeiter($anna)['name'] === 'Anna Muster' && Personal::zumLogin('anna')['id'] === $anna && Personal::zumLogin('ben') === null && Personal::kuerzel(Personal::mitarbeiter($anna)) === 'AM', 'Akte angelegt');
check(Personal::kuerzel(['vorname' => 'Dr. med. Erika', 'nachname' => 'Beispiel']) === 'EB' && Personal::kuerzel(['vorname' => 'Dr. med.', 'nachname' => 'Beispiel']) === 'DB', 'Initialen ohne Titel');
check(fehler(fn() => Personal::speichern(0, ['vorname' => 'X', 'nachname' => 'Y', 'login' => 'anna'], $logins, $erika), 'schon mit einer anderen Akte'), 'Konto nur einmal verknüpfbar');
check(fehler(fn() => Personal::speichern(0, ['vorname' => 'X', 'nachname' => 'Y', 'login' => 'fremd'], $logins, $erika), 'gibt es in Praxisherz nicht'), 'nur Konten der Basis');
// Ohne das Recht „Gehalt“ verknüpft niemand das eigene Konto mit einer Akte (sonst sähe die Person dort ein fremdes Gehalt).
$benWer = ['login' => 'ben', 'name' => 'Ben Beispiel'];
check(fehler(fn() => Personal::speichern($anna, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'ben'], $logins, $benWer, false), 'eigene Konto'), 'eigenes Konto an fremder Akte abgelehnt');
check(fehler(fn() => Personal::speichern(0, ['vorname' => 'X', 'nachname' => 'Y', 'login' => 'ben'], $logins, $benWer, false), 'eigene Konto') && Personal::zumLogin('anna')['id'] === $anna, 'auch an neuer Akte abgelehnt, Verknüpfung unverändert');
check(fehler(fn() => Personal::speichern(0, ['vorname' => '', 'nachname' => 'Y'], $logins, $erika), 'Vorname fehlt'), 'Vorname ist Pflicht');
check(fehler(fn() => Personal::speichern(0, ['vorname' => 'X', 'nachname' => 'Y', 'eintritt' => '2026-01-01', 'austritt' => '2025-01-01'], $logins, $erika), 'vor dem Eintritt'), 'Austritt nach Eintritt');
check(fehler(fn() => Personal::speichern(0, ['vorname' => 'X', 'nachname' => 'Y', 'email' => 'keine'], $logins, $erika), 'gültige Adresse'), 'E-Mail geprüft');
$ben = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'azubi', 'eintritt' => '2026-08-01', 'probezeit_bis' => '2026-12-31'], $logins, $erika);
$carla = Personal::speichern(0, ['vorname' => 'Carla', 'nachname' => 'Probe', 'art' => 'mfa', 'eintritt' => '2019-01-01', 'austritt' => '2026-06-30', 'berufsjahre_ab' => '2010-08-01'], $logins, $erika);
check(array_column(Personal::liste(true, $heute), 'name') === ['Ben Beispiel', 'Anna Muster'] && count(Personal::liste(false, $heute)) === 1 && count(Personal::liste(null, $heute)) === 3, 'Liste: aktiv, ausgeschieden, alle');
Personal::speichern($anna, ['vorname' => 'Anna', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'anna', 'geburt' => '1990-05-17', 'eintritt' => '2020-03-01', 'berufsjahre_ab' => '2015-02-01', 'telefon' => '0151 1111111'], $logins, $erika);
$v = array_column(Personal::verlauf($anna), 'text');
check(count($v) === 2 && str_contains($v[0], 'Stammdaten geändert') && str_contains($v[0], 'telefon') && !str_contains($v[0], '0151'), 'Verlauf nennt Felder, keine Inhalte');

// Vertragsstände
check(fehler(fn() => Personal::vertragSpeichern($ben, 0, ['ab' => '2026-08-01', 'stunden' => '38,5', 'modus' => 'tarif'], $erika), 'Beginn der Berufsjahre'), 'Tarifgehalt braucht die Berufsjahre');
check(fehler(fn() => Personal::vertragSpeichern($anna, 0, ['ab' => '2020-03-01', 'stunden' => '80', 'modus' => 'tarif'], $erika), 'Wochenstunden'), 'Stunden begrenzt');
check(fehler(fn() => Personal::vertragSpeichern($anna, 0, ['ab' => '2020-03-01', 'stunden' => '30', 'modus' => 'frei'], $erika), 'Monatsgehalt'), 'eigenes Gehalt braucht einen Betrag');
$v1 = Personal::vertragSpeichern($anna, 0, ['ab' => '2020-03-01', 'stunden' => '20', 'tage' => '3', 'urlaub' => '18', 'modus' => 'tarif', 'gruppe' => '2', 'sonder' => 'tarif'], $erika);
$v2 = Personal::vertragSpeichern($anna, 0, ['ab' => '2024-01-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '24', 'modus' => 'tarif', 'gruppe' => '3', 'sonder' => 'tarif', 'notiz' => 'Aufstockung'], $erika);
check(fehler(fn() => Personal::vertragSpeichern($anna, 0, ['ab' => '2024-01-01', 'stunden' => '25', 'modus' => 'tarif'], $erika), 'schon einen Stand'), 'ein Stand je Datum');
check((float)Personal::vertrag($anna, '2023-12-31')['stunden'] === 20.0 && (float)Personal::vertrag($anna, $heute)['stunden'] === 30.0 && Personal::vertrag($anna, '2019-01-01') === null, 'Stand am Stichtag');
$v3 = Personal::vertragSpeichern($anna, 0, ['ab' => '2027-03-01', 'stunden' => '25', 'tage' => '4', 'urlaub' => '24', 'modus' => 'tarif', 'gruppe' => '3'], $erika);
check((float)Personal::vertragKuenftig($anna, $heute)['stunden'] === 25.0 && (float)Personal::vertrag($anna, $heute)['stunden'] === 30.0 && count(Personal::vertraege($anna)) === 3, 'künftiger Stand (Stunden senken)');

// Tarif: Berufsjahr, Stufe, Gehalt
check(Tarif::berufsjahr('2015-02-01', '2026-01-31') === 11 && Tarif::berufsjahr('2015-02-01', '2026-02-01') === 12 && Tarif::berufsjahr('2015-02-01', '2015-02-01') === 1, 'Berufsjahr');
check(Tarif::stufe($t, 1) === 0 && Tarif::stufe($t, 4) === 0 && Tarif::stufe($t, 5) === 1 && Tarif::stufe($t, 12) === 2 && Tarif::stufe($t, 13) === 3 && Tarif::stufe($t, 40) === 8, 'Stufe zum Berufsjahr');
$m = Personal::mitarbeiter($anna, $heute);
$g = Tarif::gehalt($m, Personal::vertrag($anna, $heute), $heute);
check($g['berufsjahr'] === 12 && $g['stufe'] === 2 && $g['voll_cent'] === 341099 && $g['monat_cent'] === 265791 && $g['stunde_cent'] === 2043, 'Gehalt TG III, 30 Std., 12. Berufsjahr: ' . json_encode([$g['monat_cent'], $g['stunde_cent']]));
$n = Tarif::naechsteStufe($m, Personal::vertrag($anna, $heute), $heute);
check($n !== null && $n['datum'] === '2027-02-01' && $n['mehr_cent'] === 4623, 'nächste Stufe: ' . json_encode($n));
// Vollzeit: Stundenlohn = 1/167 des Monatsgehalts
$voll = ['stunden' => 38.5, 'tage' => 5, 'urlaub' => 29, 'modus' => 'tarif', 'gruppe' => 1, 'gehalt_cent' => 0, 'zulage_cent' => 0, 'sonder' => 'tarif', 'sonder_cent' => 0, 'minijob' => 0];
$gv = Tarif::gehalt(['berufsjahre_ab' => '2026-08-01', 'eintritt' => '2026-08-01'], $voll, $heute);
check($gv['monat_cent'] === 293959 && $gv['stunde_cent'] === (int)round(293959 / 167), 'Vollzeit, 1. Berufsjahr');
check(Tarif::naechsteStufe(['berufsjahre_ab' => '1980-01-01', 'eintritt' => '2000-01-01'], $voll, $heute) === null, 'in der letzten Stufe gibt es keine nächste');

// Ausbildung
Personal::vertragSpeichern($ben, 0, ['ab' => '2026-08-01', 'stunden' => '38,5', 'tage' => '5', 'urlaub' => '29', 'modus' => 'azubi', 'sonder' => 'tarif'], $erika);
$mb = Personal::mitarbeiter($ben, $heute);
$gb = Tarif::gehalt($mb, Personal::vertrag($ben, $heute), $heute);
check($gb['monat_cent'] === 105000 && $gb['stufe_text'] === '1. Ausbildungsjahr', 'Ausbildungsvergütung 1. Jahr');
$nb = Tarif::naechsteStufe($mb, Personal::vertrag($ben, $heute), $heute);
check($nb !== null && $nb['datum'] === '2027-08-01' && $nb['mehr_cent'] === 10000, 'nächstes Ausbildungsjahr');

// Sonderzahlung
$s = Tarif::sonderzahlung($m, 2026);
check($s['prozent'] === 70 && $s['monate'] === 12 && $s['basis_cent'] === 265791 && $s['cent'] === 186054, 'Sonderzahlung 70 %: ' . json_encode($s));
$s = Tarif::sonderzahlung($mb, 2026);
check($s['cent'] === 0 && str_contains($s['grund'], 'Wartezeit'), 'Azubi seit August: Wartezeit nicht erfüllt');
$s = Tarif::sonderzahlung($mb, 2027);
check($s['prozent'] === 70 && $s['monate'] === 12 && $s['cent'] > 0, 'im zweiten Jahr 70 %');
Personal::vertragSpeichern($carla, 0, ['ab' => '2019-01-01', 'stunden' => '38,5', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
check(str_contains(Tarif::sonderzahlung(Personal::mitarbeiter($carla), 2026)['grund'], 'nicht beschäftigt'), 'ausgeschieden vor dem 1. Dezember: keine Sonderzahlung');
$dora = Personal::speichern(0, ['vorname' => 'Dora', 'nachname' => 'Test', 'art' => 'mfa', 'eintritt' => '2026-04-01', 'berufsjahre_ab' => '2026-04-01'], $logins, $erika);
Personal::vertragSpeichern($dora, 0, ['ab' => '2026-04-01', 'stunden' => '38,5', 'tage' => '5', 'urlaub' => '29', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $erika);
$s = Tarif::sonderzahlung(Personal::mitarbeiter($dora), 2026);
check($s['prozent'] === 50 && $s['monate'] === 9 && $s['cent'] === (int)round(293959 * 0.5 * 9 / 12), 'erstes Jahr: 50 %, anteilig 9 von 12 Monaten: ' . json_encode($s));
$vd = Personal::vertrag($dora, $heute);
Personal::vertragSpeichern($dora, (int)$vd['id'], ['ab' => '2026-04-01', 'stunden' => '38,5', 'tage' => '5', 'urlaub' => '29', 'modus' => 'frei', 'gehalt' => '3.000,00', 'sonder' => 'betrag', 'sonder_betrag' => '500'], $erika);
check(Tarif::sonderzahlung(Personal::mitarbeiter($dora), 2026)['cent'] === 50000 && Tarif::gehalt(Personal::mitarbeiter($dora), Personal::vertrag($dora, $heute), $heute)['monat_cent'] === 300000, 'eigenes Gehalt und fester Betrag');
Personal::vertragSpeichern($dora, (int)$vd['id'], ['ab' => '2026-04-01', 'stunden' => '38,5', 'modus' => 'frei', 'gehalt' => '3000', 'sonder' => 'keine'], $erika);
check(Tarif::sonderzahlung(Personal::mitarbeiter($dora), 2026)['cent'] === 0, 'keine Sonderzahlung laut Vertrag');
Personal::loeschen($dora);
check(Personal::mitarbeiter($dora) === null && Personal::vertraege($dora) === [] && Personal::verlauf($dora) === [], 'Akte gelöscht samt Verträgen und Verlauf');

// Rechner: Stundenlohn mit und ohne Urlaub, Kosten
$r = Tarif::rechner($m, Personal::vertrag($anna, $heute), $heute);
$bezahlt = 167 * 12 * 30 / 38.5;
check(abs($r['bezahlt_std'] - $bezahlt) < 0.01 && $r['stunde_cent'] === (int)round(265791 * 12 / $bezahlt), 'Rechner: je bezahlter Stunde');
check($r['ohne_urlaub_cent'] === (int)round(265791 * 12 / ($bezahlt - 24 * 30 / 4)) && $r['ohne_urlaub_cent'] > $r['stunde_cent'], 'Rechner: ohne Urlaub teurer');
check($r['anwesend_cent'] > $r['ohne_urlaub_cent'] && $r['kosten_stunde_cent'] === (int)round($r['kosten_jahr_cent'] / $r['anwesend_std']) && $r['kosten_jahr_cent'] === (int)round((265791 * 12 + 186054) * 1.22), 'Rechner: Kosten mit Arbeitgeberanteil');
Tarif::einstellungenSpeichern(['feiertage' => '12', 'ag_prozent' => '21,5', 'ag_minijob' => '31']);
// Fiktiver Stundenlohn mit Krankheitstagen: ohne Eintrag gleich „je anwesender Stunde“
check($r['krank_tage'] === 0.0 && $r['krank_cent'] === $r['anwesend_cent'] && $r['krank_kosten_cent'] === $r['kosten_stunde_cent'], 'Rechner: ohne Krankheitstage kein Unterschied');
check(Tarif::rechner($m, Personal::vertrag($anna, $heute), $heute)['kosten_jahr_cent'] === (int)round((265791 * 12 + 186054) * 1.215), 'Rechner: eigene Sätze');
check(fehler(fn() => Tarif::einstellungenSpeichern(['feiertage' => '99', 'ag_prozent' => '22', 'ag_minijob' => '31']), ''), 'Feiertage begrenzt');
Tarif::einstellungenSpeichern(['feiertage' => '10', 'ag_prozent' => '22', 'ag_minijob' => '31']);

// Neue Fassung des Tarifs: gilt erst ab ihrem Datum, die alte bleibt für Rückblicke
$neu = ['name' => 'Tarifvertrag MFA', 'stufen' => '1, 5, 9, 13, 17, 21, 25, 29, 33', 'wochenstunden' => '38,5', 'teiler' => '167', 'urlaub' => '29', 'urlaub55' => '31', 'sonder_erstes' => '50', 'sonder_danach' => '70', 'sonder_monate' => '6',
    'azubi' => ['1.060,50', '1.161,50', '1.262,50'], 't' => []];
foreach ($t['tabelle'] as $gr => $zeile) foreach ($zeile as $i => $c) $neu['t'][$gr][$i] = number_format(round($c * 1.01) / 100, 2, ',', '.');
Tarif::speichern('2027-01-01', $neu);
check(count(Tarif::fassungen()) === 2 && Tarif::gueltig('2026-12-31')['tabelle']['3'][2] === 341099 && Tarif::gueltig('2027-01-01')['tabelle']['3'][2] === (int)round(341099 * 1.01), 'neue Fassung ab 2027');
check(Tarif::gehalt($m, Personal::vertrag($anna, $heute), $heute)['monat_cent'] === 265791 && Tarif::gehalt($m, Personal::vertrag($anna, '2027-01-15'), '2027-01-15')['monat_cent'] > 265791, 'Gehalt folgt der Fassung');
check(fehler(fn() => Tarif::speichern('2028-01-01', ['t' => []] + $neu), ''), 'unvollständige Tabelle abgelehnt');
$f27 = array_values(array_filter(Tarif::fassungen(), fn($f) => $f['ab'] === '2027-01-01'))[0];
Tarif::loeschen((int)$f27['id']);
check(count(Tarif::fassungen()) === 1 && fehler(fn() => Tarif::loeschen((int)Tarif::fassungen()[0]['id']), ''), 'Fassung löschbar, die letzte nicht');

// Tabelle aus dem Tarifvertrag übernehmen: Bereich, gültig ab – bis, Vorschau, dann speichern (alle Beträge erfunden)
check(Tarif::fassungen()[0]['bereich'] === 'mfa' && Tarif::fassungen()[0]['bis'] === '' && !Tarif::vorhanden('aerzte') && Tarif::vorhanden('mfa'), 'vorhandene Fassung gehört zum MFA-Tarif, Ärzte-Tarif noch ohne Tabelle');
$zeile = fn(array $c) => implode("  ", array_map(fn($x) => number_format($x / 100, 2, ',', '.'), $c));
$mfaText = "Tätigkeitsgruppe I II III IV V VI\n";
for ($i = 0; $i < 9; $i++) $mfaText .= ($i * 4 + 1) . '. – ' . ($i * 4 + 4) . ". Berufsjahr  " . $zeile(array_map(fn($g) => 300000 + $i * 10000 + $g * 1000, [1, 2, 3, 4, 5, 6])) . "\n";
$tab = Tarif::tabelleLesen($mfaText, 'mfa');
check(count($tab) === 6 && count($tab['1']) === 9 && $tab['3'][2] === 323000 && $tab['6'][8] === 386000, 'MFA-Tabelle mit Zeilen je Berufsjahr-Stufe gelesen (Jahreszahlen und Überschrift zählen nicht)');
$quer = '';
for ($g = 1; $g <= 6; $g++) $quer .= 'TG ' . $g . ': ' . $zeile(array_map(fn($i) => 300000 + $i * 10000 + $g * 1000, range(0, 8))) . "\n";
check(Tarif::tabelleLesen($quer, 'mfa') === $tab, 'dieselbe Tabelle mit Zeilen je Tätigkeitsgruppe');
check(fehler(fn() => Tarif::tabelleLesen("nur Text ohne Zahlen", 'mfa'), 'keine Beträge') && fehler(fn() => Tarif::tabelleLesen($zeile([100000, 200000]), 'mfa'), 'passt nicht') && fehler(fn() => Tarif::tabelleLesen($mfaText, 'aerzte'), 'passt nicht')
    && fehler(fn() => Tarif::tabelleLesen($mfaText, 'zahn'), 'Bereich'), 'unpassende Tabellen abgelehnt');
check(fehler(fn() => Tarif::importVorbereiten(['bereich' => 'mfa', 'ab' => '2027-01-01', 'bis' => '2026-12-31', 'text' => $mfaText]), '') && Tarif::importOffen() === null, '„gültig bis“ vor „gültig ab“ abgelehnt');
$imp = Tarif::importVorbereiten(['bereich' => 'mfa', 'ab' => '2027-01-01', 'bis' => '2027-12-31', 'text' => $mfaText]);
check(count(Tarif::fassungen()) === 1 && Tarif::importOffen()['ab'] === '2027-01-01' && $imp['daten']['urlaub'] === $t['urlaub'] && $imp['daten']['azubi'] === $t['azubi'], 'Vorschau speichert noch nichts, Eckwerte aus der bisherigen Fassung');
Tarif::importVerwerfen();
check(Tarif::importOffen() === null && fehler(fn() => Tarif::importUebernehmen(), ''), 'verworfen: nichts zu übernehmen');
Tarif::importVorbereiten(['bereich' => 'mfa', 'ab' => '2027-01-01', 'bis' => '2027-12-31', 'text' => $mfaText]);
Tarif::importUebernehmen();
$fm = Tarif::fassungen('mfa');
check(count($fm) === 2 && $fm[0]['ab'] === '2027-01-01' && $fm[0]['bis'] === '2027-12-31' && $fm[1]['bis'] === '2026-12-31' && Tarif::importOffen() === null, 'übernommen: neue Fassung mit „bis“, die frühere endet am Vortag');
check(Tarif::gueltig('2026-12-31')['tabelle']['3'][2] === 341099 && Tarif::gueltig('2027-06-01')['tabelle']['3'][2] === 323000 && empty(Tarif::gueltig('2027-06-01')['abgelaufen']), 'jede Fassung gilt in ihrem Zeitraum');
$ab28 = Tarif::gueltig('2028-02-01');
check($ab28['ab'] === '2027-01-01' && !empty($ab28['abgelaufen']), 'nach „gültig bis“ ohne neuere Tabelle: letzte Fassung gilt weiter, als abgelaufen gekennzeichnet');
Tarif::loeschen((int)$fm[0]['id']);

// TV-Ärzte/VKA: vier Entgeltgruppen mit eigenen Stufen
$aeText = "Ä1 Ärztin/Arzt " . $zeile([500000, 520000, 540000, 560000, 580000, 600000]) . "\nÄ2 Fachärztin/Facharzt " . $zeile([650000, 700000, 750000, 780000, 800000, 820000])
    . "\nÄ3 Oberärztin/Oberarzt " . $zeile([850000, 900000, 950000]) . "\nÄ4 Leitende Oberärztin " . $zeile([1000000, 1050000]) . "\n";
check(fehler(fn() => Tarif::tabelleLesen($aeText, 'mfa'), 'passt nicht'), 'Ärzte-Tabelle passt nicht zum MFA-Tarif');
Tarif::importVorbereiten(['bereich' => 'aerzte', 'ab' => '2026-01-01', 'bis' => '', 'text' => $aeText]);
Tarif::importUebernehmen();
$ta = Tarif::gueltig($heute, 'aerzte');
check(Tarif::vorhanden('aerzte') && count(Tarif::fassungen('aerzte')) === 1 && count(Tarif::fassungen('mfa')) === 1 && count(Tarif::fassungen()) === 2 && Tarif::gruppen($ta) === 4 && $ta['kurz'] === 'EG' && $ta['wochenstunden'] == 40, 'Ärzte-Tarif als eigener Bereich');
check(Tarif::gruppeText($ta, 2) === 'EG II' && Tarif::gruppeText(Tarif::gueltig($heute), 3) === 'TG III' && count(Tarif::fuerGruppe($ta, 3)['stufen']) === 3 && count(Tarif::fuerGruppe($ta, 1)['stufen']) === 6, 'Gruppen heißen je Tarif, Stufen je Entgeltgruppe');
$arzt = Personal::speichern(0, ['vorname' => 'Frieda', 'nachname' => 'Beispiel', 'art' => 'arzt', 'eintritt' => '2023-01-01', 'berufsjahre_ab' => '2023-01-01'], $logins, $erika);
check(fehler(fn() => Personal::vertragSpeichern($arzt, 0, ['ab' => '2023-01-01', 'stunden' => '40', 'modus' => 'tarif', 'tg' => 'aerzte:5'], $erika), '') && fehler(fn() => Personal::vertragSpeichern($arzt, 0, ['ab' => '2023-01-01', 'stunden' => '40', 'modus' => 'tarif', 'tg' => 'zahn:1'], $erika), ''), 'Gruppe und Tarif geprüft');
Personal::vertragSpeichern($arzt, 0, ['ab' => '2023-01-01', 'stunden' => '20', 'tage' => '3', 'urlaub' => '18', 'modus' => 'tarif', 'tg' => 'aerzte:2', 'sonder' => 'tarif'], $erika);
$va = Personal::vertrag($arzt, $heute);
$ga = Tarif::gehalt(Personal::mitarbeiter($arzt), $va, $heute);
// 01.01.2023 bis 14.07.2026 = 4. Jahr → Stufe 2 der EG II (ab dem 4. Jahr), halbe Stelle
check($va['tarif'] === 'aerzte' && (int)$va['gruppe'] === 2 && $ga['voll_cent'] === 700000 && $ga['monat_cent'] === 350000 && $ga['tarif']['kurz'] === 'EG', 'Gehalt nach TV-Ärzte: Stufe aus den Jahren, anteilig: ' . $ga['voll_cent'] . '/' . $ga['monat_cent'] . ' ' . $ga['stufe_text']);
$na = Tarif::naechsteStufe(Personal::mitarbeiter($arzt), $va, $heute);
check($na !== null && $na['datum'] === '2029-01-01' && $na['mehr_cent'] === 25000, 'nächste Stufe der Entgeltgruppe (ab dem 7. Jahr)');
check(Tarif::sonderzahlung(Personal::mitarbeiter($arzt), 2026)['cent'] === 0, 'TV-Ärzte: keine Sonderzahlung vorgegeben');
check(Tarif::gehalt($m, Personal::vertrag($anna, $heute), $heute)['monat_cent'] === 265791 && (Personal::vertrag($anna, $heute)['tarif'] ?? '') === 'mfa', 'MFA-Verträge bleiben beim MFA-Tarif');
check(Tarif::fuerPerson($arzt)['kurz'] === 'EG' && count(Tarif::fuerPerson($arzt)['stufen']) === 6 && (Tarif::fuerPerson($anna)['kurz'] ?? '') !== 'EG', 'Tabelle je Person');

// Heiligabend und Silvester je Vertragsstand (2036: beide an einem Mittwoch; die Ärztin arbeitet Mo–Mi)
$fa = Personal::mitarbeiter($arzt);
Urlaub::vergessen();
check(Urlaub::halbtag($va, 'h2412') === 'frei' && Urlaub::halbtagVorgabe($va, 'h3112') === 'frei' && Urlaub::halbtag(Personal::vertrag($anna, $heute), 'h2412') === 'halb' && Urlaub::halbtag(null, 'h3112') === 'halb',
    'Vorgabe: TV-Ärzte/VKA ganzer Tag frei, sonst Einstellung der Praxis (halb)');
check(Urlaub::soll($fa, '2036-12-17') > 0 && Urlaub::soll($fa, '2036-12-24') === 0 && Urlaub::tage($fa, '2036-12-22', '2036-12-31') === 4.0, 'TV-Ärzte: 24.12. und 31.12. kosten keinen Urlaub und haben kein Soll: ' . Urlaub::tage($fa, '2036-12-22', '2036-12-31'));
$wie = ['ab' => '2023-01-01', 'stunden' => '20', 'tage' => '3', 'urlaub' => '18', 'modus' => 'tarif', 'tg' => 'aerzte:2', 'sonder' => 'tarif'];
check(fehler(fn() => Personal::vertragSpeichern($arzt, (int)$va['id'], $wie + ['h2412' => 'viertel'], $erika), 'Heiligabend'), 'unbekannte Wahl im Vertrag abgelehnt');
Personal::vertragSpeichern($arzt, (int)$va['id'], $wie + ['h2412' => 'halb', 'h3112' => 'ganz'], $erika);
Urlaub::vergessen();
check(Urlaub::tage($fa, '2036-12-24', '2036-12-24') === 0.5 && Urlaub::soll($fa, '2036-12-24') === (int)round(Urlaub::soll($fa, '2036-12-17') / 2) && Urlaub::tage($fa, '2036-12-31', '2036-12-31') === 1.0, 'eigene Wahl im Vertragsstand geht vor');
Personal::vertragSpeichern($arzt, (int)$va['id'], $wie, $erika);
Urlaub::vergessen();
check(Urlaub::tage($fa, '2036-12-24', '2036-12-24') === 0.0, 'leer = wieder die Vorgabe');

// Ohne Gehalt (Gesellschafterin/Gesellschafter): Stunden und Arbeitstage bleiben, keine Beträge
$ges = Personal::speichern(0, ['vorname' => 'Erika', 'nachname' => 'Muster', 'art' => 'arzt', 'eintritt' => '2020-01-01'], $logins, $erika);
Personal::vertragSpeichern($ges, 0, ['ab' => '2020-01-01', 'stunden' => '40', 'tage' => '5', 'urlaub' => '30', 'modus' => 'ohne', 'zulage' => '500', 'sonder' => 'betrag', 'sonder_betrag' => '1000', 'minijob' => '1'], $erika);
$vg = Personal::vertrag($ges, $heute);
$mg = Personal::mitarbeiter($ges);
$rg = Tarif::rechner($mg, $vg, $heute);
Urlaub::vergessen();
check($vg['modus'] === 'ohne' && (int)$vg['zulage_cent'] === 0 && $vg['sonder'] === 'keine' && (int)$vg['minijob'] === 0 && (int)$vg['gehalt_cent'] === 0, 'ohne Gehalt: keine Beträge gespeichert');
check($rg['gehalt']['monat_cent'] === 0 && $rg['kosten_jahr_cent'] === 0 && $rg['sonder']['cent'] === 0 && Tarif::naechsteStufe($mg, $vg, $heute) === null && Tarif::sonderzahlung($mg, 2026)['cent'] === 0, 'ohne Gehalt: Rechner ergibt nichts, keine Stufe');
check((float)$vg['stunden'] === 40.0 && Urlaub::soll($mg, '2036-12-17') === 480 && Urlaub::tage($mg, '2036-12-15', '2036-12-19') === 5.0 && Urlaub::jahresurlaub($mg, $vg, 2026)['tage'] == 30, 'ohne Gehalt: Stunden, Soll und Urlaub bleiben');
check(!array_filter(Fristen::alle(['akte' => true, 'gehalt' => true, 'fortbildungen' => false, 'gespraeche' => false], $heute, null, $ges), fn($f) => ($f['art'] ?? '') === 'stufe'), 'ohne Gehalt: keine Erinnerung an eine Stufe');
check(fehler(fn() => Tarif::loeschen((int)Tarif::fassungen('aerzte')[0]['id']), ''), 'Tabelle mit laufenden Verträgen nicht löschbar');

// Fortbildungen und Nachweise
$arten = array_column(Nachweise::arten(), null, 'name');
$naepa = (int)array_values(array_filter(Nachweise::arten(), fn($a) => str_contains($a['name'], 'NäPA')))[0]['id'];
$pflicht = array_values(array_filter(Nachweise::arten(), fn($a) => (int)$a['alle'] === 1 && (int)$a['monate'] > 0))[0];
check(Nachweise::plusMonate('2024-01-31', 1) === '2024-02-29' && Nachweise::plusMonate('2023-11-15', 36) === '2026-11-15', 'Monate addieren');
Nachweise::eintragen($anna, ['art' => (string)$naepa, 'datum' => '2024-02-10', 'stunden' => '16', 'anbieter' => 'Akademie Beispiel', 'kosten' => '240,00'], $erika);
$st = array_column(Nachweise::stand($anna), null, 'art');
check($st[$naepa]['bis'] === '2027-02-10' && !$st[$naepa]['fehlt'] && $st[(int)$pflicht['id']]['fehlt'], 'NäPA: Auffrischung nach 36 Monaten; Pflichtnachweis fehlt');
Nachweise::eintragen($anna, ['art' => (string)$pflicht['id'], 'datum' => '2025-11-20'], $erika);
$st = array_column(Nachweise::stand($anna), null, 'art');
check($st[(int)$pflicht['id']]['bis'] === Nachweise::plusMonate('2025-11-20', (int)$pflicht['monate']) && !$st[(int)$pflicht['id']]['fehlt'], 'Pflichtnachweis eingetragen');
check(fehler(fn() => Nachweise::eintragen($anna, ['art' => '9999', 'datum' => '2025-01-01'], $erika), '') && fehler(fn() => Nachweise::eintragen($anna, ['art' => (string)$naepa, 'datum' => ''], $erika), 'fehlt'), 'Nachweis geprüft');
// Eintrag ändern: Datum, Stunden, Kosten; der Verlauf nennt die Änderung
$nwAnna = (int)Speicher::pdo()->query("SELECT id FROM nachweise WHERE mitarbeiter = $anna AND art = $naepa")->fetchColumn();
check(Nachweise::aendern($nwAnna, ['art' => (string)$naepa, 'datum' => '2024-03-10', 'stunden' => '20', 'anbieter' => 'Akademie Beispiel', 'kosten' => '300'], $erika) === $anna
    && Nachweise::eintrag($nwAnna)['datum'] === '2024-03-10' && (float)Nachweise::eintrag($nwAnna)['stunden'] === 20.0 && (int)Nachweise::eintrag($nwAnna)['kosten_cent'] === 30000 && Nachweise::eintrag($nwAnna)['bis'] === '2027-03-10'
    && str_contains(implode(' ', array_column(Personal::verlauf($anna), 'text')), 'vom 10.02.2024 geändert (jetzt'), 'Eintrag geändert, „gültig bis“ neu gerechnet');
check(fehler(fn() => Nachweise::aendern($nwAnna, ['art' => (string)$naepa, 'datum' => ''], $erika), 'fehlt') && fehler(fn() => Nachweise::aendern(9999, ['art' => (string)$naepa, 'datum' => '2024-01-01'], $erika), 'nicht mehr'), 'Ändern geprüft');
// Stunden und Kosten je Jahr, Soll
Nachweise::eintragen($anna, ['art' => (string)$naepa, 'datum' => '2026-05-04', 'stunden' => '8', 'kosten' => '120,50'], $erika);
check(Nachweise::stundenJahr($anna, 2026) === 8.0 && Nachweise::stundenJahr($anna, 2024) === 20.0 && Nachweise::kostenJahr($anna, 2026) === 12050 && Nachweise::kostenJahr($anna, 2025) === 0, 'Stunden und Kosten je Kalenderjahr');
check(Nachweise::soll() === 0.0, 'Soll: Vorgabe aus');
Nachweise::sollSpeichern('20,5');
check(Nachweise::soll() === 20.5 && fehler(fn() => Nachweise::sollSpeichern('5000'), 'Fortbildungsstunden'), 'Soll gespeichert und begrenzt');
Nachweise::sollSpeichern('');
check(Nachweise::soll() === 0.0, 'leer = aus');
// Fortbildung aus dem Urlaubsplan ohne Eintrag: Stunden aus dem Soll der Tage, mit Eintrag im Zeitraum verschwindet sie
$ma = Personal::mitarbeiter($anna);
Speicher::pdo()->exec("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, status, notiz, login, name, zeit) VALUES ($anna, 'fortbildung', '2026-10-05', '2026-10-06', 'genehmigt', 'Notfallkurs', 'erika', 'Erika', 1)");
Speicher::pdo()->exec("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, status, notiz, login, name, zeit) VALUES ($anna, 'fortbildung', '2026-05-04', '2026-05-04', 'genehmigt', '', 'erika', 'Erika', 1)");
Speicher::pdo()->exec("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, status, notiz, login, name, zeit) VALUES ($anna, 'fortbildung', '2026-12-20', '2026-12-20', 'genehmigt', '', 'erika', 'Erika', 1)");
Speicher::pdo()->exec("INSERT INTO abwesenheiten (mitarbeiter, art, von, bis, status, notiz, login, name, zeit) VALUES ($anna, 'urlaub', '2026-11-02', '2026-11-03', 'genehmigt', '', 'erika', 'Erika', 1)");
$offen = Nachweise::ohneEintrag($ma, $heute);
check(count($offen) === 1 && $offen[0]['von'] === '2026-10-05' && $offen[0]['notiz'] === 'Notfallkurs'
    && $offen[0]['stunden'] === round((Urlaub::soll($ma, '2026-10-05') + Urlaub::soll($ma, '2026-10-06')) / 60, 2) && $offen[0]['stunden'] > 0, 'nur die vergangene Fortbildung ohne Eintrag, Stunden aus dem Vertrag: ' . json_encode($offen));
Speicher::pdo()->exec("DELETE FROM abwesenheiten WHERE mitarbeiter = $anna AND von >= '2026-05-01'");
Speicher::pdo()->exec("DELETE FROM nachweise WHERE mitarbeiter = $anna AND datum = '2026-05-04'");
Nachweise::aendern($nwAnna, ['art' => (string)$naepa, 'datum' => '2024-02-10', 'stunden' => '16', 'anbieter' => 'Akademie Beispiel', 'kosten' => '240,00'], $erika);   // Stand wie zuvor für die Fristen-Tests
$eigen = Nachweise::artSpeichern(0, ['name' => 'Impfassistenz', 'bereich' => 'fortbildung', 'monate' => '24', 'alle' => '', 'hinweis' => '']);
check(Nachweise::artLoeschen($eigen) === true && Nachweise::art($eigen) === null && Nachweise::artLoeschen($naepa) === false && (int)Nachweise::art($naepa)['aktiv'] === 0, 'Art ohne Einträge gelöscht, mit Einträgen nur ausgeschaltet');
Nachweise::artSpeichern($naepa, ['aktiv' => '1'] + Nachweise::art($naepa));

// Gespräche: Inhalt verschlüsselt
$gid = Gespraeche::speichern($anna, 0, ['datum' => '2026-03-10', 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel', 'inhalt' => 'Geheimer Inhalt: möchte Impfmanagement übernehmen.', 'ziele' => 'Fortbildung bis Herbst', 'naechstes' => '2027-03-10'], $erika);
$roh = Speicher::pdo()->query('SELECT inhalt, ziele FROM gespraeche')->fetch();
check(str_starts_with($roh['inhalt'], 'v1:') && !str_contains($roh['inhalt'] . $roh['ziele'], 'Impfmanagement') && !str_contains((string)file_get_contents("$dir/daten/personal.db"), 'Geheimer Inhalt'), 'Gespräch liegt verschlüsselt in der Datenbank');
check(Gespraeche::gespraech($gid)['inhalt'] === 'Geheimer Inhalt: möchte Impfmanagement übernehmen.' && Gespraeche::liste($anna, false)[0]['inhalt'] === '' && Gespraeche::stand($anna) === ['letztes' => '2026-03-10', 'naechstes' => '2027-03-10'], 'Gespräch lesen; Liste ohne Inhalt');
check(!str_contains(implode(' ', array_column(Personal::verlauf($anna), 'text')), 'Impfmanagement'), 'Verlauf ohne Gesprächsinhalt');
check(fehler(fn() => Gespraeche::speichern($anna, 0, ['datum' => '', 'art' => 'jahr'], $erika), 'fehlt'), 'Gespräch braucht ein Datum');

// Dokumente
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$did = Dokumente::speichern($anna, 'vertrag', 'Arbeitsvertrag 2020.pdf', $pdf, $erika);
$d = Dokumente::dokument($did);
check($d['titel'] === 'Arbeitsvertrag 2020' && is_file($d['pfad']) && substr(sprintf('%o', fileperms($d['pfad'])), -3) === '600' && str_starts_with($d['pfad'], "$dir/daten/dokumente/"), 'Dokument abgelegt: ' . json_encode($d['titel']));
check(fehler(fn() => Dokumente::speichern($anna, 'vertrag', 'x.pdf', '<html>', $erika), 'PDF') && fehler(fn() => Dokumente::speichern($anna, 'gibtsnicht', 'x.pdf', $pdf, $erika), '') && fehler(fn() => Dokumente::speichern(9999, 'vertrag', 'x.pdf', $pdf, $erika), ''), 'nur PDF, bekannte Art, vorhandene Akte');
$did2 = Dokumente::speichern($carla, 'zeugnis', '../../boese name.pdf', $pdf, $erika);
check(!str_contains(Dokumente::dokument($did2)['titel'], '/') && Dokumente::dokument($did2)['pfad'] === $d['pfad'], 'Titel bereinigt; gleicher Inhalt liegt nur einmal');
check(Dokumente::aendern($did2, 'Zeugnis <MFA>', 'zertifikat', $erika) === $carla && Dokumente::liste($carla)[0]['titel'] === 'Zeugnis <MFA>' && Dokumente::liste($carla)[0]['kategorie'] === 'zertifikat'
    && Dokumente::dokument($did2)['pfad'] === $d['pfad'], 'Dokument umbenannt und Art geändert, Datei bleibt');
check(str_contains(implode(' ', array_column(Personal::verlauf($carla), 'text')), 'umbenannt in „Zeugnis <MFA>“ und verschoben nach „Zertifikate und Fortbildungen“'), 'Änderung im Verlauf');
check(fehler(fn() => Dokumente::aendern($did2, '', 'zeugnis', $erika), '') && fehler(fn() => Dokumente::aendern($did2, 'X', 'gibtsnicht', $erika), 'Art') && fehler(fn() => Dokumente::aendern(9999, 'X', 'zeugnis', $erika), 'nicht mehr'), 'Ändern geprüft');
// Nachträglich einem Fortbildungseintrag zuordnen: nur Einträge derselben Person; 0 löst den Bezug
$nwCarla = Nachweise::eintragen($carla, ['art' => (string)$naepa, 'datum' => '2025-09-01'], $erika);
check(Dokumente::aendern($did2, 'Zeugnis <MFA>', 'zertifikat', $erika, $nwCarla) === $carla && Dokumente::dokument($did2)['nachweis'] === $nwCarla && isset(Dokumente::fuerNachweise($carla)[$nwCarla])
    && str_contains(implode(' ', array_column(Personal::verlauf($carla), 'text')), 'zugeordnet zu NäPA'), 'Dokument nachträglich zugeordnet');
check(Dokumente::aendern($did2, 'Zeugnis <MFA>', 'zertifikat', $erika) === $carla && Dokumente::dokument($did2)['nachweis'] === $nwCarla, 'ohne Angabe bleibt der Bezug');
check(fehler(fn() => Dokumente::aendern($did2, 'Zeugnis <MFA>', 'zertifikat', $erika, $nwAnna), 'Fortbildungseintrag') && fehler(fn() => Dokumente::aendern($did2, 'Zeugnis <MFA>', 'zertifikat', $erika, 9999), 'Fortbildungseintrag'), 'fremder oder unbekannter Eintrag abgelehnt');
check(Dokumente::aendern($did2, 'Zeugnis <MFA>', 'zertifikat', $erika, 0) === $carla && Dokumente::dokument($did2)['nachweis'] === 0 && str_contains(implode(' ', array_column(Personal::verlauf($carla), 'text')), 'vom Fortbildungseintrag gelöst'), 'Bezug gelöst');
Nachweise::loeschen($nwCarla, $erika);
Dokumente::loeschen($did2, $erika);
check(is_file($d['pfad']), 'Datei bleibt, solange ein anderes Dokument sie nutzt');
Dokumente::loeschen($did, $erika);
check(!is_file($d['pfad']) && Dokumente::liste($anna) === [], 'Datei mit dem letzten Dokument gelöscht');
// PDFs zu einem Fortbildungseintrag
$nw = Nachweise::liste($anna)[0];
$z1 = Dokumente::speichern($anna, 'zertifikat', 'Zertifikat.pdf', $pdf, $erika, (int)$nw['id']);
$z2 = Dokumente::speichern($anna, 'rechnung', 'Rechnung.pdf', $pdf . ' ', $erika, (int)$nw['id']);
check(array_column(Dokumente::fuerNachweise($anna)[(int)$nw['id']], 'titel') === ['Zertifikat', 'Rechnung'] && Dokumente::dokument($z1)['nachweis'] === (int)$nw['id']
    && Dokumente::liste($anna)[0]['nachweis_name'] === $nw['art_name'] && str_contains(implode(' ', array_column(Personal::verlauf($anna), 'text')), '(zu ' . $nw['art_name'] . ' vom'), 'zwei PDFs am Eintrag, Bezug in Liste und Verlauf');
check(fehler(fn() => Dokumente::speichern($carla, 'zertifikat', 'x.pdf', $pdf, $erika, (int)$nw['id']), 'Fortbildungseintrag') && fehler(fn() => Dokumente::speichern($anna, 'zertifikat', 'x.pdf', $pdf, $erika, 9999), 'Fortbildungseintrag'), 'fremder oder unbekannter Eintrag abgelehnt');
Nachweise::loeschen((int)$nw['id'], $erika);
check(Dokumente::fuerNachweise($anna) === [] && count(Dokumente::liste($anna)) === 2 && Dokumente::dokument($z2)['nachweis'] === 0, 'Eintrag gelöscht: PDFs bleiben ohne Bezug');
foreach ([$z1, $z2] as $z) Dokumente::loeschen($z, $erika);

// Fristen
$fid = Fristen::anlegen($anna, ['titel' => 'Schlüssel zurückgeben', 'datum' => '2026-12-10'], $erika);
$f = Fristen::alle($alle, $heute);
$arten = array_column($f, 'art');
check(in_array('probezeit', $arten, true) && in_array('stufe', $arten, true) && in_array('vertrag', $arten, true) && in_array('nachweis', $arten, true) && in_array('gespraech', $arten, true) && in_array('eigene', $arten, true) && in_array('fehlt', $arten, true), 'Fristen aller Arten: ' . implode(',', array_unique($arten)));
check($f === array_values($f) && array_column($f, 'datum') === (function (array $d) { sort($d); return $d; })(array_column($f, 'datum')), 'Fristen nach Datum');
check(!in_array($carla, array_column($f, 'mitarbeiter'), true), 'Ausgeschiedene ohne Fristen');
$nurAkte = array_unique(array_column(Fristen::alle(['akte' => true], $heute), 'recht'));
check($nurAkte === ['akte'] && Fristen::alle([], $heute) === [], 'Fristen nur nach Recht');
$stufe = array_values(array_filter($f, fn($x) => $x['art'] === 'stufe' && $x['mitarbeiter'] === $anna))[0];
check($stufe['datum'] === '2027-02-01' && str_contains($stufe['klein'], '46,23') && $stufe['recht'] === 'gehalt', 'Frist „nächste Stufe“ mit Betrag nur für das Recht Gehalt');
check(count(Fristen::alle($alle, $heute, null, $ben)) > 0 && array_unique(array_column(Fristen::alle($alle, $heute, null, $ben), 'mitarbeiter')) === [$ben], 'Fristen einer Person');
check(Fristen::wann(0) === 'heute' && str_contains(Fristen::wann(-3), '3') && str_contains(Fristen::wann(10), '10'), 'Wann-Text');
// Überfällig
$spaeter = Fristen::alle($alle, '2027-03-01');
$nw = array_values(array_filter($spaeter, fn($x) => $x['art'] === 'nachweis' && $x['datum'] === '2027-02-10'));
check($nw && $nw[0]['stufe'] === 'err' && $nw[0]['tage'] < 0, 'abgelaufene Auffrischung ist überfällig');

// E-Mail: jede Frist einmal, ohne Gehalt und ohne Gesprächsinhalt
check(Fristen::mailAdressen() === [] , 'ohne Adresse keine E-Mail');
check(fehler(fn() => Fristen::einstellungenSpeichern(['mail_an' => 'keine-adresse'] + Fristen::VORGABEN), ''), 'E-Mail-Adresse geprüft');
Fristen::einstellungenSpeichern(['mail_an' => 'leitung@example.org, praxis@example.org', 'geburtstage' => '1'] + Fristen::VORGABEN);
check(Fristen::mailAdressen() === ['leitung@example.org', 'praxis@example.org'], 'Adressen gespeichert');
$mail = Fristen::mail('Praxis Dr. med. Erika Beispiel', $heute);
check($mail !== null && str_contains($mail['betreff'], 'Personal') && str_contains($mail['text'], 'Schlüssel zurückgeben') && str_contains($mail['text'], 'Anna Muster') && str_contains($mail['text'], 'Ende der Probezeit'), 'E-Mail mit den nahen Fristen');
check(!str_contains($mail['text'], '€') && !str_contains($mail['text'], '46,23') && !str_contains($mail['text'], 'Impfmanagement'), 'E-Mail ohne Gehalt und ohne Gesprächsinhalt');
check(Fristen::mail('Praxis', $heute) === null, 'jede Frist nur einmal');
Fristen::erledigen($fid, $erika);
check(!in_array('eigene', array_column(Fristen::alle($alle, $heute), 'art'), true), 'eigene Frist erledigt');
$fid2 = Fristen::anlegen($ben, ['titel' => 'Berufsschulzeugnis vorlegen', 'datum' => '2026-12-05'], $erika);
$mail = Fristen::mail('Praxis', $heute);
check($mail !== null && str_contains($mail['text'], 'Berufsschulzeugnis') && !str_contains($mail['text'], 'Schlüssel zurückgeben'), 'nur die neue Frist wird nachgemeldet');
check(fehler(fn() => Fristen::anlegen($anna, ['titel' => '', 'datum' => '2026-12-10'], $erika), 'fehlt') && fehler(fn() => Fristen::anlegen(9999, ['titel' => 'x', 'datum' => '2026-12-10'], $erika), ''), 'Frist geprüft');

// ---- Beginn der Berufsjahre: aus der Stufe und aus den Abschnitten ----
$tf = Tarif::gueltig('2026-06-01');
check(Tarif::beginnAusStufe($tf, 6, '2026-06-01') === '2002-06-01', 'Stufe 7 seit 01.06.2026 → Berufsjahre ab 01.06.2002');
check(Tarif::beginnAusStufe($tf, 0, '2026-06-01') === '2026-06-01' && Tarif::beginnAusStufe($tf, 1, '2024-02-29') === '2020-02-29' && Tarif::beginnAusStufe($tf, 2, '2024-02-29') === '2016-02-29', 'Stufe 1 = das Datum selbst; Schalttag bleibt');
check(Tarif::stufe($tf, Tarif::berufsjahr('2002-06-01', '2026-06-01')) === 6 && Tarif::stufe($tf, Tarif::berufsjahr('2002-06-01', '2026-05-31')) === 5, 'Gegenprobe: am 01.06.2026 beginnt Stufe 7');
check(fehler(fn() => Tarif::beginnAusStufe($tf, 9, '2026-06-01'), 'Stufe'), 'unbekannte Stufe abgelehnt');
$dora = Personal::speichern(0, ['vorname' => 'Dora', 'nachname' => 'Test', 'art' => 'mfa', 'eintritt' => '2026-04-01'], $logins, $erika);
check(Werdegang::ausStufe($dora, ['stufe' => '6', 'seit' => '2026-06-01'], $erika) === '2002-06-01' && Personal::mitarbeiter($dora)['berufsjahre_ab'] === '2002-06-01', 'aus der Stufe in die Stammdaten');
check(fehler(fn() => Werdegang::ausStufe($dora, ['stufe' => 'x', 'seit' => '2026-06-01'], $erika), 'Stufe') && fehler(fn() => Werdegang::ausStufe($dora, ['stufe' => '2', 'seit' => ''], $erika), 'seit'), 'Stufe und Datum sind Pflicht');
$r = Werdegang::rechnen([['id' => 1, 'von' => '2002-06-01', 'bis' => '', 'anteil' => 100]], '2026-12-02');
check($r['beginn'] === '2002-06-01' && $r['text'] === '24 Jahre, 6 Monate, 2 Tage', 'ein durchgehender Abschnitt: Beginn = sein erster Tag');
// Ein Jahr Elternzeit zur Hälfte verschiebt den Beginn um ein halbes Jahr (365 Tage → 182,5).
$r = Werdegang::rechnen([['id' => 1, 'von' => '2010-01-01', 'bis' => '2014-12-31', 'anteil' => 100], ['id' => 2, 'von' => '2015-01-01', 'bis' => '2015-12-31', 'anteil' => 50], ['id' => 3, 'von' => '2016-01-01', 'bis' => '', 'anteil' => 100]], '2026-12-02');
check($r['beginn'] === '2010-07-02' && abs($r['zeilen'][2] - 182.5) < 0.01, 'Elternzeit zählt zur Hälfte');
// Ausbildung zählt nicht, Lücke zählt nicht, Überschneidung nur einmal (höherer Anteil gilt), Zukunft wird abgeschnitten.
$r = Werdegang::rechnen([['id' => 1, 'von' => '2005-08-01', 'bis' => '2008-07-31', 'anteil' => 0], ['id' => 2, 'von' => '2026-01-01', 'bis' => '2026-01-31', 'anteil' => 100], ['id' => 3, 'von' => '2026-01-16', 'bis' => '2026-02-14', 'anteil' => 50],
    ['id' => 4, 'von' => '2026-11-01', 'bis' => '2027-06-30', 'anteil' => 100]], '2026-12-02');
check(abs($r['tage'] - (31 + 7 + 32)) < 0.01 && $r['zeilen'][1] === 0.0, 'Überschneidung, Lücke und Stichtag');
check(Werdegang::rechnen([], '2026-12-02')['beginn'] === '' && Werdegang::rechnen([['id' => 1, 'von' => '2020-01-01', 'bis' => '', 'anteil' => 0]], '2026-12-02')['beginn'] === '', 'ohne zählenden Abschnitt kein Ergebnis');
$w1 = Werdegang::anlegen($dora, ['art' => 'beruf', 'von' => '2012-03-01', 'bis' => '2018-02-28'], $erika);
$w2 = Werdegang::anlegen($dora, ['art' => 'elternzeit', 'von' => '2018-03-01', 'bis' => '2019-02-28', 'notiz' => 'erstes Kind'], $erika);
$w3 = Werdegang::anlegen($dora, ['art' => 'elternzeit', 'von' => '2019-03-01', 'bis' => '2019-08-31', 'anteil' => '0'], $erika);
Werdegang::anlegen($dora, ['art' => 'ausbildung', 'von' => '2009-08-01', 'bis' => '2012-02-29'], $erika);
$wl = Werdegang::liste($dora);
check(count($wl) === 4 && $wl[0]['art'] === 'ausbildung' && $wl[0]['anteil'] === 0 && $wl[1]['anteil'] === 100 && $wl[2]['anteil'] === 50 && $wl[2]['notiz'] === 'erstes Kind' && $wl[3]['anteil'] === 0, 'Abschnitte mit der Vorgabe der Art oder eigener Wahl');
check(fehler(fn() => Werdegang::anlegen($dora, ['art' => 'x', 'von' => '2020-01-01'], $erika), 'Art') && fehler(fn() => Werdegang::anlegen($dora, ['art' => 'beruf', 'von' => '2020-01-01', 'bis' => '2019-01-01'], $erika), 'Ende')
    && fehler(fn() => Werdegang::anlegen($dora, ['art' => 'beruf', 'von' => ''], $erika), 'Von') && fehler(fn() => Werdegang::anlegen($dora, ['art' => 'beruf', 'von' => '2020-01-01', 'anteil' => '70'], $erika), 'zählt')
    && fehler(fn() => Werdegang::anlegen(9999, ['art' => 'beruf', 'von' => '2020-01-01'], $erika), 'Akte') && fehler(fn() => Werdegang::anlegen($dora, ['art' => 'beruf', 'von' => '2100-01-01'], $erika), 'Zukunft'), 'falsche Abschnitte abgelehnt');
$b = Werdegang::uebernehmen($dora, $erika);
check($b === Werdegang::rechnen($wl)['beginn'] && Personal::mitarbeiter($dora)['berufsjahre_ab'] === $b, 'Ergebnis der Abschnitte in die Stammdaten');
check(Werdegang::loeschen($w3, $erika) === $dora && Werdegang::loeschen($w3, $erika) === 0 && count(Werdegang::liste($dora)) === 3, 'Abschnitt löschen');
check(!array_filter(Personal::verlauf($dora), fn($z) => str_contains($z['text'], 'Kind') || str_contains($z['text'], 'Elternzeit')), 'Verlauf ohne Inhalte der Abschnitte');
Personal::loeschen($dora);
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM werdegang')->fetchColumn() === 0, 'mit der Akte gehen die Abschnitte');
// Kontaktdaten aus dem Benutzerkonto: E-Mail-Adresse und Handynummer pflegt die Person unter „Mein Konto“, die Akte zieht nach
$st = Speicher::pdo()->prepare('UPDATE mitarbeiter SET email = ?, telefon = ? WHERE id = ?');
$st->execute(['alt@example.org', '01234 5678', $anna]);
$liste = [['login' => 'anna', 'name' => 'Anna Muster', 'email' => 'anna@example.org', 'handy' => ''], ['login' => 'fremd', 'name' => 'Ohne Akte', 'email' => 'x@example.org', 'handy' => '0151 1']];
check(Personal::kontakte([['login' => 'anna', 'name' => 'Anna Muster']]) === 0 && Personal::mitarbeiter($anna)['email'] === 'alt@example.org' && Personal::ausKonto('anna') === ['email' => false, 'telefon' => false], 'ältere Basis ohne Kontaktdaten: nichts ändert sich');
check(Personal::kontakte($liste) === 1 && Personal::mitarbeiter($anna)['email'] === 'anna@example.org' && Personal::mitarbeiter($anna)['telefon'] === '01234 5678', 'E-Mail aus dem Konto übernommen, leere Handynummer lässt das Telefon der Akte stehen');
check(Personal::kontakte($liste) === 0 && Personal::ausKonto('anna') === ['email' => true, 'telefon' => false] && Personal::ausKonto('') === ['email' => false, 'telefon' => false], 'gleicher Stand: keine Änderung');
$liste[0]['handy'] = '0151 23456789';
check(Personal::kontakte($liste) === 1 && Personal::mitarbeiter($anna)['telefon'] === '0151 23456789', 'Handynummer aus dem Konto übernommen');
$akte = Personal::mitarbeiter($anna);
Personal::speichern($anna, ['email' => 'leitung@example.org', 'telefon' => '0000 000000', 'strasse' => 'Musterweg 1', 'ort' => '12345 Musterstadt'] + $akte, $logins, $erika);
$akte = Personal::mitarbeiter($anna);
check($akte['email'] === 'anna@example.org' && $akte['telefon'] === '0151 23456789' && $akte['strasse'] === 'Musterweg 1', 'die Akte kann E-Mail und Handynummer des Kontos nicht überschreiben, die Anschrift bleibt in der Akte');
Personal::speichern($ben, ['email' => 'ben@example.org', 'telefon' => '01234 999'] + Personal::mitarbeiter($ben), $logins, $erika);
check(Personal::mitarbeiter($ben)['email'] === 'ben@example.org' && Personal::mitarbeiter($ben)['telefon'] === '01234 999', 'Akte ohne Konto: Kontaktdaten weiter von Hand');
Personal::$konten = [];

// ---- Auftrag 12.12.2026: Unterweisung für alle, Team-Übersicht, Meldungen, Protokolle, Fristen ändern, Checklisten, Zeugnis --------------
check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === 26, 'Schema 26');
$hyg = null;
foreach (Nachweise::arten() as $a) if ($a['name'] === 'Hygiene') $hyg = $a;
check($hyg !== null && $hyg['alle'] === 1, 'Art Hygiene ist Pflicht für alle');
$vorher = count(Nachweise::liste($anna)) + count(Nachweise::liste($ben));
$n = Nachweise::fuerAlle([$anna, $ben, $ben, '0'], ['art' => $hyg['id'], 'datum' => '2026-11-20', 'stunden' => '1,5', 'anbieter' => 'Teamtag', 'kosten' => ''], $erika);
check($n === 2 && count(Nachweise::liste($anna)) + count(Nachweise::liste($ben)) === $vorher + 2, 'Unterweisung für zwei Personen auf einmal (doppelte und 0 fallen weg)');
$h = array_values(array_filter(Nachweise::liste($ben), fn($x) => (int)$x['art'] === $hyg['id']))[0];
check($h['datum'] === '2026-11-20' && $h['bis'] === '2027-11-20' && (float)$h['stunden'] === 1.5 && $h['anbieter'] === 'Teamtag', 'Eintrag je Person wie einzeln, gültig bis aus dem Intervall');
check(fehler(fn() => Nachweise::fuerAlle([], ['art' => $hyg['id'], 'datum' => '2026-11-20'], $erika), 'mindestens eine') && fehler(fn() => Nachweise::fuerAlle([$anna, 9999], ['art' => $hyg['id'], 'datum' => '2026-11-20'], $erika), 'Akten'), 'ohne Person oder mit fremder Akte nichts eingetragen');
check(count(array_filter(Nachweise::liste($anna), fn($x) => (int)$x['art'] === $hyg['id'] && $x['datum'] === '2026-11-20')) === 1, 'abgebrochener Lauf: nichts doppelt');
$imVerlauf = static fn(int $ma, string $t): bool => (bool)array_filter(Personal::verlauf($ma), fn($z) => str_contains($z['text'], $t));
check($imVerlauf($ben, 'für mehrere'), 'Verlauf nennt den Sammeleintrag');
$mx = Nachweise::matrix($heute);
check(count($mx['personen']) === count(Personal::liste(true, $heute)) && in_array($hyg['id'], array_column($mx['arten'], 'id'), true), 'Matrix: alle aktiven Personen, Pflichtart dabei');
$zb = null;
foreach ($mx['personen'] as $p) if ($p['m']['id'] === $ben) $zb = $p['stand'][$hyg['id']];
check($zb['stufe'] === 'ok' && $zb['text'] === 'bis 20.11.2027' && $zb['datum'] === '2026-11-20', 'Matrix: Stand je Zelle: ' . json_encode($zb));
$ohneHyg = array_values(array_filter($mx['personen'], fn($p) => $p['stand'][$hyg['id']]['text'] === 'fehlt'));
check(count($ohneHyg) >= 1 && $ohneHyg[0]['stand'][$hyg['id']]['stufe'] === 'err', 'Matrix: fehlende Pflichtart rot');
$f = Nachweise::faelligFuer($hyg['id'], $heute);
check(in_array($ohneHyg[0]['m']['id'], $f, true) && !in_array($ben, $f, true), 'Vorwahl „fehlt oder fällig“: ohne Eintrag ja, frisch eingetragen nein');
$ij = Nachweise::imJahr($ben, 2026);
check(count($ij) >= 1 && $ij[0]['datum'] <= end($ij)['datum'] && !array_filter($ij, fn($x) => substr($x['datum'], 0, 4) !== '2026'), 'Einträge im Jahr, älteste zuerst');

// Fortbildung selbst melden → bestätigen oder ablehnen
Nachweise::$heute = $heute;
$annaM = Personal::mitarbeiter($anna);
$fobi = array_values(array_filter(Nachweise::arten(), fn($a) => $a['bereich'] === 'fortbildung'))[0];
check(fehler(fn() => Nachweise::melden($annaM, ['art' => $fobi['id'], 'datum' => '2027-06-01'], ), 'Zukunft') && fehler(fn() => Nachweise::melden($annaM, ['art' => 0, 'datum' => $heute]), 'Art'), 'Meldung geprüft');
$mid = Nachweise::melden($annaM, ['art' => $fobi['id'], 'datum' => '2026-11-28', 'stunden' => '8', 'anbieter' => 'Fortbildungsakademie', 'notiz' => 'Hygienebeauftragte Tag 1']);
$g = Nachweise::meldung($mid);
check($g && $g['status'] === 'offen' && $g['mitarbeiter'] === $anna && (float)$g['stunden'] === 8.0 && $g['art_name'] === $fobi['name'] && $g['name'] === 'Anna Muster', 'Meldung angelegt');
check(count(Nachweise::meldungen()) === 1 && count(Nachweise::meldungen($anna)) === 1 && Nachweise::meldungen($ben) === [], 'offene Meldungen je Person und gesamt');
$zert = Dokumente::speichern($anna, 'zertifikat', 'Teilnahme.pdf', $pdf . '  ', $erika, 0, 0, $mid);
check(isset(Dokumente::fuerMeldungen($anna)[$mid]) && !array_filter(Dokumente::liste($anna), fn($d) => (int)$d['id'] === $zert), 'PDF an der Meldung, noch nicht unter den Dokumenten der Akte');
check(fehler(fn() => Dokumente::speichern($ben, 'zertifikat', 'x.pdf', $pdf, $erika, 0, 0, $mid), 'Meldung'), 'PDF nur an die eigene Meldung');
$nVor = count(Nachweise::liste($anna));
check(fehler(fn() => Nachweise::meldungEntscheiden($mid, false, '', $erika), 'begründen'), 'Ablehnen braucht eine Antwort');
check(Nachweise::meldungEntscheiden($mid, true, '', $erika, '120') === $anna && count(Nachweise::liste($anna)) === $nVor + 1 && Nachweise::meldung($mid) === null, 'bestätigt = Eintrag, Meldung weg');
$neuN = Nachweise::liste($anna)[0];
check($neuN['datum'] === '2026-11-28' && (float)$neuN['stunden'] === 8.0 && (int)$neuN['kosten_cent'] === 12000 && $neuN['anbieter'] === 'Fortbildungsakademie', 'Eintrag mit den gemeldeten Werten und ergänzten Kosten: ' . json_encode($neuN));
$dz = Dokumente::dokument($zert);
check($dz && $dz['nachweis'] === (int)$neuN['id'] && $dz['meldung'] === 0 && array_filter(Dokumente::liste($anna), fn($d) => (int)$d['id'] === $zert), 'PDF hängt jetzt am Eintrag und steht unter Dokumente');
check(fehler(fn() => Nachweise::meldungEntscheiden($mid, true, '', $erika), 'entschieden'), 'zweimal entscheiden geht nicht');
$mid2 = Nachweise::melden($annaM, ['art' => $fobi['id'], 'datum' => '2026-11-29', 'stunden' => '4']);
$z2 = Dokumente::speichern($anna, 'zertifikat', 'Zweifel.pdf', $pdf . '   ', $erika, 0, 0, $mid2);
check(Nachweise::meldungEntscheiden($mid2, false, 'Bitte das Zertifikat nachreichen.', $erika) === $anna && Dokumente::dokument($z2) === null, 'abgelehnt: PDF gelöscht');
$g2 = Nachweise::meldung($mid2);
check($g2['status'] === 'abgelehnt' && $g2['antwort'] === 'Bitte das Zertifikat nachreichen.' && $g2['entschieden_name'] === $erika['name'] && Nachweise::meldungen() === [] && count(Nachweise::meldungen($anna, null)) === 1, 'abgelehnte Meldung mit Antwort sichtbar, nicht mehr offen');
$mid3 = Nachweise::melden($annaM, ['art' => $fobi['id'], 'datum' => '2026-11-30']);
check(fehler(fn() => Nachweise::meldungZurueck($mid3, $ben), 'gibt es nicht') && Nachweise::meldung($mid3) !== null, 'zurückziehen nur selbst');
Nachweise::meldungZurueck($mid3, $anna);
check(Nachweise::meldung($mid3) === null, 'zurückgezogen');

// Gesprächsprotokoll als PDF: nur mit dem Recht Gespräche, nicht in der Dokumentliste der Akte
$gid2 = Gespraeche::speichern($anna, 0, ['datum' => '2026-11-15', 'art' => 'feedback', 'inhalt' => 'kurz', 'ziele' => ''], $erika);
$prot = Dokumente::speichern($anna, 'vertrag', 'Protokoll Feedback.pdf', $pdf . '    ', $erika, 0, $gid2);
$dp = Dokumente::dokument($prot);
check($dp['kategorie'] === Dokumente::GESPRAECH && $dp['gespraech'] === $gid2 && isset(Dokumente::fuerGespraeche($anna)[$gid2]), 'Protokoll mit Art „Gesprächsprotokolle“ am Gespräch');
check(!array_filter(Dokumente::liste($anna), fn($d) => (int)$d['id'] === $prot) && array_filter(Dokumente::liste($anna, true), fn($d) => (int)$d['id'] === $prot), 'Protokoll nur in der Liste mit dem Recht Gespräche');
check(fehler(fn() => Dokumente::aendern($prot, 'Neu', 'vertrag', $erika), 'Gesprächsprotokolle') && fehler(fn() => Dokumente::speichern($anna, Dokumente::GESPRAECH, 'x.pdf', $pdf, $erika), 'Art') && fehler(fn() => Dokumente::speichern($ben, 'vertrag', 'x.pdf', $pdf, $erika, 0, $gid2), 'Gespräch'), 'Protokoll nicht umbenennbar, Art nicht frei wählbar, fremdes Gespräch abgelehnt');
Gespraeche::loeschen($gid2, $erika);
check(Dokumente::dokument($prot)['gespraech'] === 0 && Dokumente::dokument($prot)['kategorie'] === Dokumente::GESPRAECH, 'Gespräch gelöscht: Protokoll bleibt ohne Bezug');

// Eigene Fristen ändern
$fid2 = Fristen::anlegen($anna, ['titel' => 'Zeugnis schreiben', 'datum' => '2027-01-10'], $erika);
check(Fristen::aendern($fid2, ['titel' => 'Zwischenzeugnis schreiben', 'datum' => '2027-01-20'], $erika) === $anna && Fristen::frist($fid2)['titel'] === 'Zwischenzeugnis schreiben' && Fristen::frist($fid2)['datum'] === '2027-01-20', 'Frist geändert');
check(fehler(fn() => Fristen::aendern($fid2, ['titel' => '', 'datum' => '2027-01-20'], $erika), 'fehlt') && fehler(fn() => Fristen::aendern(9999, ['titel' => 'x', 'datum' => '2027-01-20'], $erika), 'nicht mehr'), 'Frist: Prüfung');
check($imVerlauf($anna, 'Zwischenzeugnis schreiben'), 'Änderung im Verlauf');
check(Fristen::erledigen($fid2, $erika) === $anna && Fristen::frist($fid2)['erledigt'] > 0 && fehler(fn() => Fristen::aendern($fid2, ['titel' => 'x', 'datum' => '2027-01-20'], $erika), 'erledigt'), 'erledigte Frist nicht mehr änderbar');

// Checklisten: Einarbeitung und Austritt
check(count(Checklisten::punkte('einarbeitung')) === count(Checklisten::GRUND['einarbeitung']) && count(Checklisten::punkte('austritt')) === count(Checklisten::GRUND['austritt']), 'Punkte der Grundausstattung');
$pid = Checklisten::punktSpeichern(0, ['liste' => 'einarbeitung', 'titel' => 'Spind zugeteilt', 'tage' => '0', 'selbst' => '1']);
$pe = Checklisten::punkte('einarbeitung');
check(end($pe)['titel'] === 'Spind zugeteilt' && fehler(fn() => Checklisten::punktSpeichern(0, ['liste' => 'x', 'titel' => 'a', 'tage' => '0']), 'Liste') && fehler(fn() => Checklisten::punktSpeichern(0, ['liste' => 'austritt', 'titel' => 'a', 'tage' => '400']), 'Tage'), 'Punkt angelegt, Prüfung');
Checklisten::punktSpeichern($pid, ['liste' => 'einarbeitung', 'titel' => 'Spind und Schlüssel zugeteilt', 'tage' => '-1', 'selbst' => '']);
$pe = Checklisten::punkte('einarbeitung');
$pp = end($pe);
check($pp['titel'] === 'Spind und Schlüssel zugeteilt' && $pp['tage'] === -1 && $pp['selbst'] === 0, 'Punkt geändert');
check(Checklisten::stand($ben, 'einarbeitung')['gesamt'] === 0, 'noch nicht angelegt');
$benM = Personal::mitarbeiter($ben);
check(fehler(fn() => Checklisten::anlegen(Personal::mitarbeiter($anna), 'austritt', $erika), 'Austritt') , 'Austrittsliste braucht ein Austrittsdatum');
$n = Checklisten::anlegen($benM, 'einarbeitung', $erika);
$st = Checklisten::stand($ben, 'einarbeitung');
check($n === count(Checklisten::punkte('einarbeitung')) && $st['gesamt'] === $n && $st['offen'] === $n, 'Einarbeitungsplan angelegt: ' . $n . ' Fristen');
$ersteFrist = $st['punkte'][0];
check($ersteFrist['datum'] === date('Y-m-d', strtotime($benM['eintritt'] . ' -7 days')) && $ersteFrist['gruppe'] === 'einarbeitung', 'Datum = Eintritt + Tage: ' . $ersteFrist['datum']);
$selbst = array_values(array_filter($st['punkte'], fn($x) => $x['selbst'] === 1));
$leitung = array_values(array_filter($st['punkte'], fn($x) => $x['selbst'] === 0));
check($selbst && $leitung, 'Punkte für die Person und für die Leitung');
check(Checklisten::anlegen($benM, 'einarbeitung', $erika) === 0, 'zweites Anlegen: nichts doppelt');
Checklisten::punktSpeichern(0, ['liste' => 'einarbeitung', 'titel' => 'Nachgetragener Punkt', 'tage' => '3']);
check(Checklisten::anlegen($benM, 'einarbeitung', $erika) === 1 && Checklisten::stand($ben, 'einarbeitung')['gesamt'] === $n + 1, 'neuer Punkt wird nachgetragen');
check(fehler(fn() => Fristen::erledigen($leitung[0]['id'], ['login' => 'ben', 'name' => 'Ben Beispiel'], $ben), 'Praxisleitung') && fehler(fn() => Fristen::erledigen($selbst[0]['id'], ['login' => 'anna', 'name' => 'Anna Muster'], $anna), 'Praxisleitung'), 'selbst abhaken nur eigene, freigegebene Punkte');
check(Fristen::erledigen($selbst[0]['id'], ['login' => 'ben', 'name' => 'Ben Beispiel'], $ben) === $ben && Checklisten::stand($ben, 'einarbeitung')['erledigt'] === 1, 'eigener Punkt abgehakt');
$fe = array_values(array_filter(Fristen::alle($alle, $heute, 400, $ben), fn($x) => $x['art'] === 'eigene' && $x['gruppe'] === 'einarbeitung'));
check(count($fe) === $n && $fe[0]['klein'] === 'Checkliste Einarbeitung' && isset($fe[0]['selbst']), 'offene Punkte unter den Fristen mit Gruppe');
Checklisten::punktLoeschen($pid);
check(!array_filter(Checklisten::punkte('einarbeitung'), fn($x) => $x['id'] === $pid), 'Punkt gelöscht');

// Arbeitszeugnis aus Klickvorlagen
$am = Personal::mitarbeiter($anna);
$v = Zeugnis::vorgabe($am, $heute);
check($v['art'] === 'zwischen' && $v['von'] === '2020-03-01' && $v['stufen']['gesamt'] === 2 && str_contains($v['aufgaben'], 'Blutentnahmen'), 'Vorgabe: Zwischenzeugnis für Aktive, Aufgaben der MFA');
$d = Zeugnis::pruefen(['art' => 'zeugnis', 'anrede' => 'w', 'taetigkeit' => 'Medizinische Fachangestellte', 'von' => '2020-03-01', 'bis' => '2026-12-31', 'grund' => 'eigen', 'aufgaben' => "Zu den Aufgaben gehörten:\n- Empfang\n- Labor", 'staerken' => '',
    'stufe_fachwissen' => '3', 'stufe_arbeitsweise' => '3', 'stufe_erfolg' => '2', 'stufe_verhalten' => '3', 'stufe_gesamt' => '3', 'fortbildungen' => '1', 'ort' => 'Musterstadt', 'datum' => '2026-12-31', 'unterschrift' => 'Dr. med. Erika Beispiel'], $am);
$t = Zeugnis::text($am, $d, Zeugnis::fortbildungen($am, $d));
check(str_starts_with($t, 'Frau Anna Muster, geboren am 17.05.1990, war vom 01.03.2020 bis zum 31.12.2026 in unserer Praxis als Medizinische Fachangestellte beschäftigt.'), 'Einleitung: ' . substr($t, 0, 160));
check(str_contains($t, 'stets zu unserer vollsten Zufriedenheit') && str_contains($t, 'Sie arbeitet stets äußerst sorgfältig') && str_contains($t, 'Frau Muster verfügt über ein hervorragendes') && str_contains($t, 'von guter Qualität. Auch anspruchsvolle'), 'Stufen in Zeugnissprache');
check(str_contains($t, 'verlässt unsere Praxis auf eigenen Wunsch') && str_contains($t, 'bedauern das Ausscheiden von Frau Muster sehr') && str_contains($t, 'wünschen ihr'), 'Grund und Schluss mit Pronomen');
check(str_contains($t, 'folgende Fortbildungen besucht: ') && str_contains($t, $fobi['name'] . ' (2026)'), 'Fortbildungen aus der Akte im Zeitraum');
check(!str_contains($t, '{'), 'keine offenen Platzhalter');
$d2 = ['anrede' => 'm', 'art' => 'zwischen', 'grund' => 'ohne', 'stufen' => ['fachwissen' => 1, 'arbeitsweise' => 1, 'erfolg' => 1, 'verhalten' => 1, 'gesamt' => 1], 'fortbildungen' => false, 'aufgaben' => '', 'staerken' => 'Besonders hervorzuheben ist die Ruhe.', 'taetigkeit' => '', 'von' => '2020-03-01', 'bis' => '', 'text' => ''];
$t2 = Zeugnis::text($am, $d2);
check(str_contains($t2, 'Herr Anna Muster, geboren am 17.05.1990, ist seit dem 01.03.2020 in unserer Praxis beschäftigt.') && str_contains($t2, 'zu unserer vollen Zufriedenheit') && !str_contains($t2, 'stets zu unserer') && str_contains($t2, 'Dieses Zwischenzeugnis wird auf Wunsch von Herr Muster ausgestellt.') && str_contains($t2, 'Besonders hervorzuheben'), 'befriedigend, Zwischenzeugnis, Stärken: ' . $t2);
$d3 = $d2 + [];
$d3['anrede'] = 'x';
$t3 = Zeugnis::text($am, $d3);
check(str_contains($t3, 'Anna Muster arbeitet sorgfältig') && str_contains($t3, 'das Anna Muster in der täglichen Arbeit'), 'ohne Anrede: Name statt Pronomen');
check(fehler(fn() => Zeugnis::pruefen(['art' => 'x'], $am), 'Art') && fehler(fn() => Zeugnis::pruefen(['art' => 'zeugnis', 'anrede' => 'w', 'stufe_fachwissen' => '7'], $am), 'Stufe') && fehler(fn() => Zeugnis::pruefen(['art' => 'zeugnis', 'anrede' => 'w', 'grund' => 'x'], $am), 'Grund'), 'Zeugnis: Prüfung');
check(Zeugnis::laden($anna) === null, 'noch kein Entwurf');
Zeugnis::speichern($am, $d, $erika);
$l = Zeugnis::laden($anna);
check($l && $l['stufen']['gesamt'] === 3 && $l['ort'] === 'Musterstadt' && $l['name'] === $erika['name'] && $l['zeit'] > 0, 'Entwurf gespeichert und gelesen');
check(!str_contains((string)Speicher::pdo()->query('SELECT daten FROM zeugnisse')->fetchColumn(), 'Musterstadt'), 'Entwurf liegt verschlüsselt');
check(str_contains(Zeugnis::endtext($am, $l), 'vollsten Zufriedenheit') && Zeugnis::endtext($am, ['text' => 'Eigener Text.'] + $l) === 'Eigener Text.', 'Endtext: frei geänderter geht vor');
$seite = Zeugnis::seite($am, $l, 'Praxis Dr. med. Erika Beispiel');
check(str_contains($seite, '<h1>Arbeitszeugnis</h1>') && str_contains($seite, '<ul><li>Empfang</li><li>Labor</li></ul>') && str_contains($seite, 'Musterstadt, den 31.12.2026') && str_contains($seite, 'Dr. med. Erika Beispiel</p>') && !str_contains($seite, ' style='), 'Druckseite mit Aufzählung, Ort und Unterschrift');
Zeugnis::loeschen($anna, $erika);
check(Zeugnis::laden($anna) === null && $imVerlauf($anna, 'Zeugnisentwurf gelöscht'), 'Entwurf gelöscht');
Nachweise::$heute = '';
echo "personal: Fachlogik in Ordnung\n";
