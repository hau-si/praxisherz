<?php
declare(strict_types=1);
// Modul qm: Kühlschranktemperaturen – CSV-Dateien verschiedener Bauart, Sommerzeit, Abweichungen, Lücken, Überlappung, Antworten, Ampel,
// Praxistage, Nachweis, E-Mail-Weg, Aufbewahrung. Alle Dateien sind hier erzeugt und erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzQm\{Kuehl, KuehlDatei, KuehlEingang, Speicher};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-kuehl-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
mkdir($dir . '/austausch', 0700);
Speicher::$data = $dir . '/daten';
KuehlEingang::$austausch = $dir . '/austausch';
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$t = static fn(string $x): int => (int)strtotime($x);
Kuehl::$jetzt = $t('2026-06-30 07:42:00');

/** Alle Reihen einer Datei: bester Vorschlag zuerst */
$lies = static function (string $csv): array {
    $d = KuehlDatei::lesen($csv);
    $r = KuehlDatei::reihen($d, null, Kuehl::jetzt());
    $v = KuehlDatei::vorschlag($d, $r['reihen']);
    $k = array_key_first($v);
    return ['d' => $d, 'r' => $r, 'v' => $v, 'k' => $k, 'zeit' => $r['reihen'][$k]['zeit'] ?? [], 'wert' => $r['reihen'][$k]['wert'] ?? []];
};
$soll = [$t('2026-06-19 12:50'), $t('2026-06-19 13:00'), $t('2026-06-19 13:10')];

// ---- Bauarten von CSV-Dateien ----
$formen = [
    'Semikolon, Dezimalkomma, eine Spalte' => "Zeitpunkt;Temperatur °C;Luftfeuchte %\n19.06.2026 12:50;5,2;61\n19.06.2026 13:00;11,3;60\n19.06.2026 13:10;-0,4;59\n",
    'Komma, Dezimalpunkt, ISO' => "timestamp,temperature,humidity\n2026-06-19 12:50:00,5.2,61\n2026-06-19 13:00:00,11.3,60\n2026-06-19 13:10:00,-0.4,59\n",
    'Tab, Datum und Uhrzeit getrennt' => "Datum\tUhrzeit\tInnen\tKabelfühler\n19.06.26\t12:50\t21,5\t5,2\n19.06.26\t13:00\t21,6\t11,3\n19.06.26\t13:10\t21,4\t-0,4\n",
    'Kopfzeilen davor, Einheitenzeile, Ausreißerzeile' => "Bericht;Kühlschrank Beispiel\nErstellt;01.07.2026 07:00;4320\n\nZeitraum;01.06.2026;30.06.2026\nDatum;Zeit;Temperatur innen;Temperatur Kabel;Feuchte\n;;°C;°C;%\n19.06.2026;12:50:00;21,5;5,2;44\n19.06.2026;13:00:00;21,6;11,3;44\n19.06.2026;13:10:00;21,7;-0,4;45\n",
    'Anführungszeichen und Komma in Zahlen' => "\"Datum/Uhrzeit\",\"Temperatur (°C)\"\n\"19.06.2026 12:50\",\"5,2\"\n\"19.06.2026 13:00\",\"11,3\"\n\"19.06.2026 13:10\",\"-0,4\"\n",
    'neueste zuerst, Einheit an der Zahl' => "Zeit;Messwert\r\n19.06.2026 13:10 Uhr;−0,4 °C\r\n19.06.2026 13:00 Uhr;11,3 °C\r\n19.06.2026 12:50 Uhr;5,2 °C\r\n",
    'ISO mit Versatz' => "time;value\n2026-06-19T10:50:00Z;5.2\n2026-06-19T13:00:00+02:00;11.3\n2026-06-19T11:10:00.000Z;-0.4\n",
    'Unix-Zeit' => "epoch;temp\n{$soll[0]};5.2\n{$soll[1]};11.3\n{$soll[2]};-0.4\n",
    'Millisekunden' => "epoch;temp\n{$soll[0]}000;5.2\n{$soll[1]}000;11.3\n{$soll[2]}000;-0.4\n",
    'amerikanisch' => "Date,Time,Temp\n06/19/2026,12:50 PM,5.2\n06/19/2026,1:00 PM,11.3\n06/19/2026,1:10 PM,-0.4\n",
    'Fahrenheit' => "Date;Temp (°F)\n2026-06-19 12:50;41.36\n2026-06-19 13:00;52.34\n2026-06-19 13:10;31.28\n",
    'ohne Kopfzeile, laufende Nummer' => "1;19.06.2026 12:50;5,2\n2;19.06.2026 13:00;11,3\n3;19.06.2026 13:10;-0,4\n4;19.06.2026 13:10;-0,4\n",
    'Monat als Wort' => "Zeit;Temperatur\nFr, 19. Juni 2026 12:50;5,2\nFr, 19. Juni 2026 13:00;11,3\nFr, 19. Juni 2026 13:10;-0,4\n",
    'sep= von Excel' => "sep=;\nZeit;Temperatur;\n19.06.2026 12:50;5,2;\n19.06.2026 13:00;11,3;\n19.06.2026 13:10;-0,4;\n",
    'UTC in der Überschrift' => "Zeit (UTC);Temperatur\n19.06.2026 10:50;5,2\n19.06.2026 11:00;11,3\n19.06.2026 11:10;-0,4\n",
    'Datum mit 00:00 und Zeit' => "Datum;Zeit;Temperatur\n19.06.2026 00:00:00;12:50;5,2\n19.06.2026 00:00:00;13:00;11,3\n19.06.2026 00:00:00;13:10;-0,4\n",
];
foreach ($formen as $name => $csv) {
    $x = $lies($csv);
    check(array_slice($x['zeit'], 0, 3) === $soll && array_slice($x['wert'], 0, 3) === [520, 1130, -40], $name . ': ' . json_encode([$x['k'], array_map(static fn($z) => date('c', $z), $x['zeit']), $x['wert']]));
}
$mitUmlaut = $formen['Kopfzeilen davor, Einheitenzeile, Ausreißerzeile'];
foreach (['Windows-1252' => mb_convert_encoding($mitUmlaut, 'Windows-1252', 'UTF-8'), 'UTF-8 mit Kennung' => "\xEF\xBB\xBF" . $mitUmlaut, 'UTF-16LE' => "\xFF\xFE" . mb_convert_encoding($mitUmlaut, 'UTF-16LE', 'UTF-8'),
    'UTF-16BE' => "\xFE\xFF" . mb_convert_encoding($mitUmlaut, 'UTF-16BE', 'UTF-8'), 'UTF-16 ohne Kennung' => mb_convert_encoding($mitUmlaut, 'UTF-16LE', 'UTF-8')] as $name => $csv) {
    $x = $lies($csv);
    check($x['zeit'] === $soll && $x['wert'] === [520, 1130, -40] && str_contains($x['d']['vorspann'], 'Kühlschrank Beispiel'), 'Zeichensatz ' . $name);
}
check($lies($formen['Tab, Datum und Uhrzeit getrennt'])['v'][$lies($formen['Tab, Datum und Uhrzeit getrennt'])['k']]['name'] === 'Kabelfühler', 'Kabelfühler vor Innenfühler');

// Fühler untereinander, mit Messgröße; fehlende Werte
$x = $lies("Sensor;Parameter;Zeitpunkt;Wert\nKühl 1;Temperatur;19.06.2026 12:50;5,2\nKühl 1;Luftfeuchte;19.06.2026 12:50;55,0\nRaum;Temperatur;19.06.2026 12:50;21,0\nKühl 1;Temperatur;19.06.2026 13:00;--\nRaum;Temperatur;19.06.2026 13:00;21,2\nKühl 1;Temperatur;19.06.2026 13:10;5,4\n");
check($x['wert'] === [520, 540] && $x['zeit'] === [$soll[0], $soll[2]] && str_starts_with($x['v'][$x['k']]['name'], 'Kühl 1 Temperatur') && count($x['v']) === 2, 'Langform: ' . json_encode($x['v'], JSON_UNESCAPED_UNICODE));
// Derselbe Aufbau hat denselben Schlüssel, ein anderer nicht
$s1 = KuehlDatei::lesen($formen['Komma, Dezimalpunkt, ISO'])['schluessel'];
check($s1 === KuehlDatei::lesen("timestamp,temperature,humidity\n2026-07-01 00:00:00,4.8,61\n2026-07-01 00:10:00,4.9,61\n")['schluessel'] && $s1 !== KuehlDatei::lesen("timestamp,humidity,temperature\n2026-07-01 00:00:00,60,4.8\n")['schluessel'], 'Schlüssel des Aufbaus');

wirft(fn() => KuehlDatei::lesen(''), 'leere Datei', 'leer');
wirft(fn() => KuehlDatei::lesen("Guten Tag,\nanbei die Werte.\n"), 'Text', 'keine Tabelle');
wirft(fn() => KuehlDatei::lesen("PK\x03\x04xxxx"), 'Excel-Datei', 'keine CSV');
wirft(fn() => KuehlDatei::lesen("Datum;Zeit;Feuchte %\n19.06.2026;12:50;44\n"), 'nur Feuchte', 'Temperaturen');
wirft(fn() => KuehlDatei::lesen("Zeit,Temperatur\n19.06.2026 12:50,5,2\n19.06.2026 13:00,5,3\n"), 'Komma doppelt benutzt', 'Semikolon');

// ---- Sommerzeit ----
$herbst = "Zeit;Temperatur\n";
foreach (['01:30', '02:00', '02:30', '02:00', '02:30', '03:00'] as $i => $u) $herbst .= "26.10.2025 $u;5,$i\n";
$x = $lies($herbst);
check(array_map(static fn($i) => $x['zeit'][$i] - $x['zeit'][0], range(0, 5)) === [0, 1800, 3600, 5400, 7200, 9000], 'doppelte Stunde im Herbst: ' . json_encode(array_map(static fn($z) => date('c', $z), $x['zeit'])));
$zeilen = explode("\n", trim($herbst));
$y = $lies($zeilen[0] . "\n" . implode("\n", array_reverse(array_slice($zeilen, 1))) . "\n");
check($y['zeit'] === $x['zeit'] && $y['wert'] === $x['wert'], 'doppelte Stunde, neueste zuerst');
$x = $lies("Zeit;T\n26.10.2025 02:20;5,0\n26.10.2025 02:50;5,1\n26.10.2025 03:20;5,2\n");
check($x['zeit'][2] - $x['zeit'][0] === 3600, 'Beginn in der doppelten Stunde ohne Rücksprung');
$x = $lies("Zeit;T\n29.03.2026 01:50;5,0\n29.03.2026 03:00;5,1\n");
check($x['zeit'][1] - $x['zeit'][0] === 600, 'Umstellung im Frühjahr');

// ---- Kühlschrank anlegen ----
wirft(fn() => Kuehl::speichern(0, ['name' => '']), 'ohne Namen');
wirft(fn() => Kuehl::speichern(0, ['name' => 'X', 'min' => '8', 'max' => '2']), 'Bereich verdreht');
wirft(fn() => Kuehl::speichern(0, ['name' => 'X', 'absender' => 'nur-name']), 'Absender ohne Adresse');
$impf = Kuehl::speichern(0, ['name' => 'Impfstoffkühlschrank', 'min' => '2', 'max' => '8,0', 'absender' => 'Messung@example.org', 'symbol' => 'spritze']);
wirft(fn() => Kuehl::speichern(0, ['name' => 'impfstoffkühlschrank']), 'doppelter Name');
$k = Kuehl::kuehlschrank($impf);
check($k['min'] === 200 && $k['max'] === 800 && $k['absender'] === 'messung@example.org' && Kuehl::stand($k)['farbe'] === 'grau', 'angelegt, noch grau');

/** CSV mit 10-Minuten-Werten; $sonder = Zeit → Wert, $ohne = [von, bis) */
$csv = static function (string $von, string $bis, array $sonder = [], array $ohne = []) use ($t): string {
    $o = "Zeitpunkt;Kabelfühler °C;Basis °C\n";
    for ($z = $t($von); $z < $t($bis); $z += 600) {
        foreach ($ohne as [$a, $b]) if ($z >= $t($a) && $z < $t($b)) continue 2;
        $o .= date('d.m.Y H:i', $z) . ';' . str_replace('.', ',', (string)($sonder[date('Y-m-d H:i', $z)] ?? 5.0 + ($z / 600 % 7) / 10)) . ";21,4\n";
    }
    return $o;
};
$laden = static fn(string $x, string $n = 'werte.csv', array $h = []): array => KuehlEingang::annehmen($x, $n, $h + ['weg' => 'hochladen', 'wunsch' => $impf]);

// ---- Erste Datei: Vorschau, dann von selbst ----
$warm = ['2026-06-19 12:50' => 9.4, '2026-06-19 13:00' => 11.3];
$r = $laden($csv('2026-06-01', '2026-06-20', $warm));
check($r['status'] === 'wartet' && KuehlEingang::zuPruefen() === 1 && Kuehl::letzter($impf) === null, 'neuer Aufbau wartet');
$v = KuehlEingang::vorschau(KuehlEingang::datei($r['id']));
check($v['reihen'][$v['wahl'][$impf]]['name'] === 'Kabelfühler °C' && count($v['reihen']) === 2, 'Vorschlag Kabelfühler: ' . json_encode($v['wahl']));
wirft(fn() => KuehlEingang::bestaetigen($r['id'], [$impf => ''], $anna), 'nichts gewählt');
$r = KuehlEingang::bestaetigen($r['id'], $v['wahl'], $anna);
check($r['status'] === 'ok' && KuehlEingang::zuPruefen() === 0 && str_contains($r['text'], '2.736 neue Werte'), 'eingelesen: ' . $r['text']);
$tage = Kuehl::tage($impf, '2026-06-01', '2026-06-30');
check(count($tage) === 19 && $tage['2026-06-19']['max'] === 1130 && $tage['2026-06-18']['max'] === 560 && $tage['2026-06-18']['anzahl'] === 144, 'Tageswerte');
$e = Kuehl::offen();
check(count($e) === 1 && $e[0]['art'] === 'warm' && $e[0]['beginn'] === $soll[0] && $e[0]['ende'] === $soll[2] && $e[0]['max'] === 1130, 'Abweichung 12:50 bis 13:10: ' . json_encode($e));
$r2 = $laden($csv('2026-06-01', '2026-06-20', $warm));
check($r2['status'] === 'doppelt', 'dieselbe Datei noch einmal');

// Überlappung: nichts doppelt, nur Neues
$r = $laden($csv('2026-06-18', '2026-06-25', $warm + ['2026-06-23 08:00' => 1.4], [['2026-06-21 02:00', '2026-06-21 08:00']]), 'woche.csv');
check($r['status'] === 'ok' && str_contains($r['text'], '684 neue'), 'überlappende Datei: ' . $r['text']);
$e = Kuehl::offen();
check(array_column($e, 'art') === ['warm', 'luecke', 'kalt'], 'warm, Lücke, kalt: ' . json_encode(array_column($e, 'art')));
check($e[1]['beginn'] === $t('2026-06-21 01:50') && $e[1]['ende'] === $t('2026-06-21 08:00'), 'Lücke');
check($e[2]['min'] === 140 && $e[2]['ende'] - $e[2]['beginn'] === 600, 'zu kalt');

// ---- Antworten ----
wirft(fn() => Kuehl::antworten([$e[0]['id']], [], ' ', $anna), 'leere Antwort');
wirft(fn() => Kuehl::antworten([$e[0]['id']], ['Erfunden'], '', $anna), 'unbekannte Auswahl allein');
Kuehl::antworten([$e[0]['id']], ['Tür stand offen, wieder geschlossen', 'Hersteller oder Apotheke gefragt'], 'Lieferung eingeräumt', $anna);
Kuehl::antworten([$e[1]['id']], ['Strom war ausgefallen'], '', $anna);
Kuehl::antworten([$e[0]['id']], ['Impfstoffe umgelagert'], '', ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel']);
$w = Kuehl::ereignis($e[0]['id']);
check(count($w['antworten']) === 2 && $w['antworten'][0]['wahl'] === ['Impfstoffe umgelagert'] && $w['antworten'][1]['text'] === 'Lieferung eingeräumt' && $w['offen'] === 0, 'geändert, die frühere bleibt');
check(count(Kuehl::offen()) === 1, 'nur „zu kalt“ offen');

// Lücke wird später in der Mitte gefüllt: Antwort gilt für beide Teile weiter; ganz gefüllt: aufgehoben, Antwort bleibt
$laden("Zeitpunkt;Kabelfühler °C;Basis °C\n21.06.2026 04:50;5,1;21\n21.06.2026 05:00;5,1;21\n", 'nachtrag.csv');
$l = array_values(array_filter(Kuehl::ereignisse($impf, $t('2026-06-21'), $t('2026-06-22')), static fn($x) => $x['art'] === 'luecke'));
check(count($l) === 2 && $l[0]['ende'] === $t('2026-06-21 04:50') && $l[1]['beginn'] === $t('2026-06-21 05:00') && $l[0]['offen'] + $l[1]['offen'] === 0 && count($l[0]['antworten']) === 1 && count($l[1]['antworten']) === 1, 'Lücke geteilt, Antwort gilt für beide: ' . json_encode($l));
$laden($csv('2026-06-21', '2026-06-22'), 'tag21.csv');
$l = Kuehl::ereignisse($impf, $t('2026-06-21'), $t('2026-06-22'), true, true);
check(count($l) === 2 && $l[0]['aufgehoben'] > 0 && $l[1]['aufgehoben'] > 0 && count($l[0]['antworten']) === 1 && count(Kuehl::offen()) === 1, 'Lücke geschlossen: Antwort bleibt für den Nachweis');

// Beantwortete Abweichung wird durch weitere Werte viel schlimmer: noch einmal fragen, alte Antwort bleibt
$laden($csv('2026-06-25', '2026-06-25 07:00', ['2026-06-25 06:40' => 9.0, '2026-06-25 06:50' => 9.2]), 'morgens.csv');
$e = array_values(array_filter(Kuehl::offen(), static fn($x) => $x['art'] === 'warm'))[0];
check($e['ende'] === 0 && $e['beginn'] === $t('2026-06-25 06:40'), 'dauert noch an');
Kuehl::antworten([$e['id']], ['Tür stand offen, wieder geschlossen'], '', $anna);
$laden($csv('2026-06-25 07:00', '2026-06-25 08:00', ['2026-06-25 07:00' => 9.3]), 'kurz.csv');
check(Kuehl::ereignis($e['id'])['offen'] === 0 && Kuehl::ereignis($e['id'])['ende'] === $t('2026-06-25 07:10'), 'wenig länger: Antwort gilt weiter');
$spaeter = [];
for ($z = $t('2026-06-26 10:00'); $z < $t('2026-06-26 13:00'); $z += 600) $spaeter[date('Y-m-d H:i', $z)] = 12.5;
$laden($csv('2026-06-25 08:00', '2026-06-26 10:10', $spaeter), 'a.csv');
$e = array_values(array_filter(Kuehl::offen(), static fn($x) => $x['art'] === 'warm'))[0];
Kuehl::antworten([$e['id']], [], 'Tür zu', $anna);
$laden($csv('2026-06-26 10:10', '2026-06-27', $spaeter), 'b.csv');
$e = Kuehl::ereignis($e['id']);
check($e['offen'] === 1 && $e['erneut'] === 1 && count($e['antworten']) === 1 && $e['ende'] === $t('2026-06-26 13:00'), 'viel länger: erneut gefragt');

// ---- Ampel ----
$k = Kuehl::kuehlschrank($impf);
$laden($csv('2026-06-27', '2026-06-30 07:00'), 'juni-ende.csv');
$s = Kuehl::stand($k);
check($s['farbe'] === 'rot' && $s['satz'] === 'Kühlt richtig, 2 Antworten fehlen' && date('H:i', $s['zeit']) === '06:50', 'rot, aber kühlt richtig: ' . $s['satz']);
Kuehl::antworten(array_column(Kuehl::offen(), 'id'), ['Hersteller oder Apotheke gefragt'], '', $anna);
check(Kuehl::stand($k)['farbe'] === 'gruen' && Kuehl::stand($k)['satz'] === 'Kühlt richtig', 'grün; mehrere auf einmal beantwortet');
Kuehl::$jetzt = $t('2026-07-02 09:00:00');   // Donnerstag
check(Kuehl::stand($k)['farbe'] === 'gelb' && str_starts_with(Kuehl::stand($k)['satz'], 'Keine neuen Werte seit'), 'gelb: keine Datei gekommen');
$zu = ['woche' => ['sprech' => ['mo' => [['08:00', '12:00']], 'do' => [['08:00', '12:00']]]], 'ereignisse' => [['von' => '2026-07-02', 'bis' => '2026-07-03', 'art' => 'urlaub'], ['von' => '2026-07-05', 'bis' => '2026-07-05', 'art' => 'sonder']]];
check(!Kuehl::praxistag('2026-07-02', $zu) && Kuehl::praxistag('2026-07-06', $zu) && !Kuehl::praxistag('2026-07-07', $zu) && Kuehl::praxistag('2026-07-05', $zu), 'Praxistage aus dem Paket');
check(Kuehl::praxistag('2026-07-03', []) && !Kuehl::praxistag('2026-07-04', []), 'ohne Paket Montag bis Freitag');
$h = Kuehl::hinweise('/qm');
check(count($h) === 1 && $h[0]['stufe'] === 'warn' && $h[0]['link'] === '/qm/kuehlschrank?k=' . $impf, 'Hinweis fehlende Werte: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
Kuehl::$jetzt = $t('2026-07-04 09:00:00');   // Samstag
check(Kuehl::hinweise('/qm') === [], 'am Wochenende keine Meldung über fehlende Dateien');
Kuehl::$jetzt = $t('2026-06-30 07:42:00');

// ---- Nachweis ----
check(Kuehl::monatStand($k, '2026-06')['art'] === 'laeuft' && Kuehl::monatStand($k, '2026-05')['art'] === 'leer', 'laufender Monat');
Kuehl::$jetzt = $t('2026-07-02 09:00:00');
check(Kuehl::monatStand($k, '2026-06')['art'] === 'fehlt', 'Monatsende fehlt');
$laden($csv('2026-06-30 07:00', '2026-07-01 07:00', ['2026-06-30 20:00' => 8.6]), 'letzte.csv');
check(Kuehl::monatStand($k, '2026-06') === ['art' => 'offen', 'text' => '1 Antwort fehlt', 'stufe' => 'err'], 'offene Frage im Nachweis');
Kuehl::antworten(array_column(Kuehl::offen(), 'id'), ['Tür stand offen, wieder geschlossen'], '', $anna);
check(Kuehl::monatStand($k, '2026-06')['art'] === 'vollstaendig', 'vollständig');
$n = Kuehl::nachweis($k, '2026-06');
check(count($n['tage']) === 30 && $n['anzahl'] === 30 * 144 && count($n['abweichungen']) === 5 && $n['luecken'] === [] && count($n['aufgehoben']) === 2 && count($n['bereiche']) === 1, 'Angaben des Nachweises: ' . json_encode([$n['anzahl'], count($n['abweichungen'])]));

// Lücke ohne Antwort: nicht vollständig
$laden($csv('2026-07-01 07:00', '2026-07-02 07:00', [], [['2026-07-01 10:00', '2026-07-01 15:00']]), 'juli.csv');
Kuehl::$jetzt = $t('2026-08-03 09:00:00');
$laden($csv('2026-07-02 07:00', '2026-08-01 07:00'), 'juli2.csv');
check(Kuehl::monatStand($k, '2026-07')['art'] === 'offen', 'unbeantwortete Lücke');
Kuehl::antworten(array_column(Kuehl::offen(), 'id'), ['Impfstoffe geprüft, in Ordnung'], '', $anna);

// ---- Sollbereich ändern: gilt ab heute; rückwirkend nur ausdrücklich ----
Kuehl::speichern($impf, ['name' => 'Impfstoffkühlschrank', 'absender' => 'messung@example.org', 'min' => '2', 'max' => '5,3', 'toleranz' => '15']);
check(Kuehl::offen() === [] && Kuehl::bereich($impf, '2026-07-10')['max'] === 800 && Kuehl::bereich($impf, '2026-08-03')['max'] === 530, 'neuer Bereich ab heute');
Kuehl::speichern($impf, ['name' => 'Impfstoffkühlschrank', 'absender' => 'messung@example.org', 'min' => '2', 'max' => '8', 'toleranz' => '15'], true);
$n = Kuehl::nachweis(Kuehl::kuehlschrank($impf), '2026-06');
check($n['kurze'] === 2 && count($n['abweichungen']) === 3, 'kurze Abweichungen bis 15 Minuten: ' . json_encode([$n['kurze'], count($n['abweichungen'])]));
check(count(Kuehl::ereignisse($impf, $t('2026-06-19'), $t('2026-06-20'), true)[0]['antworten']) === 2, 'Antworten überstehen das Neurechnen');

// ---- Zweiter Kühlschrank: Zuordnung und Schutz ----
Kuehl::$jetzt = $t('2026-08-03 09:00:00');
$labor = Kuehl::speichern(0, ['name' => 'Laborkühlschrank', 'symbol' => 'labor', 'absender' => 'messung@example.org', 'kennung' => 'LAB-07', 'erwartet' => 'woche']);
$r = KuehlEingang::annehmen($csv('2026-08-01 07:00', '2026-08-02'), 'export.csv', ['weg' => 'mail', 'von' => 'messung@example.org']);
check($r['status'] === 'wartet' && str_contains($r['text'], 'Nicht eindeutig'), 'zwei mit demselben Absender: nachfragen');
$v = KuehlEingang::vorschau(KuehlEingang::datei($r['id']));
KuehlEingang::bestaetigen($r['id'], [$impf => array_key_first($v['reihen'])], $anna);
$r = KuehlEingang::annehmen($csv('2026-08-02', '2026-08-03'), 'lab-07_august.csv', ['weg' => 'mail', 'von' => 'messung@example.org']);
check($r['status'] === 'wartet' && str_contains($r['text'], 'Laborkühlschrank'), 'Kennung im Dateinamen: ' . $r['text']);
$v = KuehlEingang::vorschau(KuehlEingang::datei($r['id']));
check($v['wahl'][$impf] === '' && $v['wahl'][$labor] !== '', 'Vorschlag nur für den mit der Kennung');
$r = KuehlEingang::bestaetigen($r['id'], $v['wahl'], $anna);
check($r['status'] === 'ok' && $r['kuehlschrank'] === $labor, 'für den Laborkühlschrank eingelesen');
$anders = str_replace('5,', '3,', $csv('2026-07-10', '2026-07-12'));
$r = $laden($anders, 'falsch.csv');
check($r['status'] === 'wartet' && str_contains($r['text'], 'passen nicht'), 'andere Werte zu denselben Zeiten: nachfragen');
KuehlEingang::verwerfen($r['id']);
check(KuehlEingang::zuPruefen() === 0 && KuehlEingang::pfad($r['id']) === null, 'verworfen');
$vor = Kuehl::letzter($labor);
$r = KuehlEingang::annehmen($csv('2026-08-03', '2026-08-03 06:00', ['2026-08-03 03:00' => 15.0]), 'LAB-07 neu.csv', ['weg' => 'mail', 'von' => 'messung@example.org']);
check($r['status'] === 'ok' && count(Kuehl::offen($labor)) === 1, 'gleicher Aufbau geht von selbst');
KuehlEingang::zuruecknehmen($r['id'], $anna);
check(Kuehl::offen($labor) === [] && Kuehl::letzter($labor) === $vor, 'zurückgenommen');
$r = KuehlEingang::annehmen("Zeit;Temperatur\nmorgen;x\n", 'kaputt.csv', ['weg' => 'hochladen', 'wunsch' => $labor]);
check($r['status'] === 'fehler' && KuehlEingang::zuPruefen() === 1 && Kuehl::hinweise('/qm')[0]['link'] === '/qm/kuehlschrank/datei?id=' . $r['id'], 'unlesbar: gemeldet, nicht verworfen');
KuehlEingang::verwerfen($r['id']);
$r = KuehlEingang::annehmen("Zeitpunkt;Kabelfühler °C;Basis °C\n01.01.2031 10:00;5,1;21\n01.01.2031 10:10;5,1;21\n", 'zukunft.csv', ['weg' => 'hochladen', 'wunsch' => $labor]);
check($r['status'] !== 'ok', 'Zukunft abgelehnt');
KuehlEingang::verwerfen($r['id']);

// Eine Datei mit den Fühlern beider Kühlschränke
$beide = static function (string $von, string $bis) use ($t): string { $o = "Zeit;LAB-07;Impfstoffkühlschrank\n"; for ($z = $t($von); $z < $t($bis); $z += 600) $o .= date('d.m.Y H:i', $z) . ";4,1;5,5\n"; return $o; };
$r = KuehlEingang::annehmen($beide('2026-08-03 06:00', '2026-08-03 08:00'), 'beide.csv', ['weg' => 'hochladen', 'wunsch' => $impf]);
$v = KuehlEingang::vorschau(KuehlEingang::datei($r['id']));
check($v['reihen'][$v['wahl'][$impf]]['name'] === 'Impfstoffkühlschrank' && $v['reihen'][$v['wahl'][$labor]]['name'] === 'LAB-07', 'Vorschlag nach Namen: ' . json_encode($v['wahl']));
wirft(fn() => KuehlEingang::bestaetigen($r['id'], [$impf => $v['wahl'][$impf], $labor => $v['wahl'][$impf]], $anna), 'ein Fühler für zwei');
KuehlEingang::bestaetigen($r['id'], $v['wahl'], $anna);
$r = KuehlEingang::annehmen($beide('2026-08-03 08:00', '2026-08-03 09:00'), 'beide2.csv', ['weg' => 'mail', 'von' => 'messung@example.org']);
check($r['status'] === 'ok' && Kuehl::letzter($impf)['wert'] === 550 && Kuehl::letzter($labor)['wert'] === 410, 'gemeinsame Datei von selbst verteilt');

// ---- PDF als Beleg ----
$r = KuehlEingang::annehmen("%PDF-1.4\nerfunden", '20260701_20260801_Monat.pdf', ['weg' => 'hochladen', 'wunsch' => $impf]);
check($r['status'] === 'beleg' && $r['monat'] === '2026-07' && count(KuehlEingang::belege($impf, '2026-07')) === 1 && KuehlEingang::pfad($r['id']) !== null, 'PDF als Beleg zum Juli');
$r = KuehlEingang::annehmen("%PDF-1.4\nzwei", 'bericht.pdf', ['weg' => 'mail', 'von' => 'messung@example.org']);
check($r['status'] === 'wartet', 'PDF ohne Zuordnung wartet');
KuehlEingang::bestaetigen($r['id'], ['kuehlschrank' => $labor, 'monat' => '2026-07'], $anna);
check(count(KuehlEingang::belege($labor, '2026-07')) === 1, 'PDF zugeordnet');

// ---- E-Mail-Weg über den Austauschordner ----
KuehlEingang::melden();
$a = json_decode((string)file_get_contents($dir . '/austausch/absender.json'), true);
check($a['format'] === 1 && $a['absender'] === ['messung@example.org'] && (fileperms($dir . '/austausch/absender.json') & 0777) === 0660, 'Absender gemeldet');
$mail = static function (string $nr, string $echt, string $bytes) use ($dir): void {
    file_put_contents("$dir/austausch/mail-20260803_091500-$nr-1.csv", $bytes);
    file_put_contents("$dir/austausch/mail-20260803_091500-$nr.json", json_encode(['format' => 1, 'von' => 'messung@example.org', 'betreff' => 'Messwerte LAB-07', 'zeit' => 1, 'bestaetigt' => $echt,
        'dateien' => [['datei' => "mail-20260803_091500-$nr-1.csv", 'name' => 'werte.csv', 'art' => 'csv'], ['datei' => '../../daten/qm.db', 'name' => 'x', 'art' => 'csv']], 'zu_gross' => $echt === '' ? ['riesig.csv'] : []]));
};
Kuehl::$jetzt = $t('2026-08-03 12:00:00');
$mail('aaaaaaaaaaaa', 'ja', $csv('2026-08-03 09:00', '2026-08-03 10:00'));
$mail('bbbbbbbbbbbb', 'nein', $csv('2026-08-03 10:00', '2026-08-03 11:00'));
$mail('cccccccccccc', '', $csv('2026-08-03 11:00', '2026-08-03 12:00'));
check(KuehlEingang::einsammeln() === 3 && glob($dir . '/austausch/mail-*') === [] && is_file($dir . '/daten/qm.db'), 'E-Mails eingesammelt');
$w = KuehlEingang::wartende();
check(count($w) === 4 && KuehlEingang::zuPruefen() === 4, 'nach dem Zurücknehmen wieder einmal bestätigen, unbestätigter Absender und zu großer Anhang: ' . json_encode($w, JSON_UNESCAPED_UNICODE));
$grund = array_column($w, 'meldung');
check(count(preg_grep('/nicht bestätigt/', $grund)) === 1 && count(preg_grep('/zu groß/', $grund)) === 1, 'Gründe');
foreach ($w as $x) KuehlEingang::verwerfen((int)$x['id']);
check(KuehlEingang::postabruf() === null, 'kein Postfach');
file_put_contents($dir . '/austausch/stand.json', '{"format":1,"postfach":true,"zeit":1780000000}');
check(KuehlEingang::postabruf() === 1780000000, 'Postabruf läuft');

// ---- Aufbewahrung ----
check(Kuehl::fristBisher() === null, 'nie eingestellt');
Kuehl::einstSetzen('kuehl_jahre', '1');      // früher im Modul eingestellt: gilt weiter
Kuehl::$jetzt = $t('2027-07-15 09:00:00');
Kuehl::aufraeumen();
[$z] = Kuehl::werte($impf, 0, $t('2027-01-01'));
check($z && $z[0] === $t('2026-07-01 00:00') && count(Kuehl::tage($impf, '2026-06-01', '2026-06-30')) === 30, 'Einzelwerte vor Juli weg, Tageswerte bleiben');
check(count(Kuehl::nachweis(Kuehl::kuehlschrank($impf), '2026-06')['abweichungen']) === 3, 'Nachweis Juni bleibt');
$laden($csv('2026-06-01', '2026-06-20'), 'uralt.csv');
check(count(Kuehl::tage($impf, '2026-06-01', '2026-06-30')) === 30 && Kuehl::tage($impf, '2026-06-19', '2026-06-19')['2026-06-19']['max'] === 1130, 'alte Datei ändert abgelaufene Tage nicht');

// ---- Nicht mehr benutzen, löschen ----
Kuehl::stilllegen($labor, true);
check(count(Kuehl::liste()) === 1 && count(Kuehl::liste(true)) === 2 && Kuehl::monate($labor) !== null, 'stillgelegt, Nachweise bleiben');
Kuehl::loeschen($labor);
check(count(Kuehl::liste(true)) === 1 && Kuehl::zeilen('SELECT 1 FROM kuehl_werte WHERE kuehlschrank = ? LIMIT 1', [$labor]) === [], 'endgültig gelöscht');

// ---- Weitere Bauarten (Durchsicht 24.12.2026) ----
Kuehl::$jetzt = $t('2026-06-30 08:00');
$zwei = array_slice($soll, 0, 2);
foreach ([
    'Fahrenheit nur in der Einheitenzeile' => "Date;Time;Probe;Room\n;;°F;°F\n2026-06-19;12:50;41.36;70.1\n2026-06-19;13:00;52.34;70.2\n",
    'Fahrenheit als TempF' => "Date,Time,TempF\n2026-06-19,12:50,41.36\n2026-06-19,13:00,52.34\n",
    'Fahrenheit über der Tabelle' => "Logger\nTemperature Unit: Fahrenheit\n\nDate;Value\n2026-06-19 12:50;41.36\n2026-06-19 13:00;52.34\n",
    'Monat zuerst' => "Time,Temp\n\"Jun 19, 2026 12:50 PM\",5.2\n\"Jun 19, 2026 1:00 PM\",11.3\n",
    'Monat mit Bindestrich' => "Time;Temp\n19-Jun-2026 12:50;5.2\n19-Jun-2026 13:00;11.3\n",
    'Meldung mitten in der Tabelle, Fehlerwerte' => "Zeit;Temperatur\n19.06.2026 12:50;5,2\nVERBINDUNG VERLOREN\n19.06.2026 13:00;11,3\n19.06.2026 13:10;---\n19.06.2026 13:20;999,9\n19.06.2026 13:30;-327,7\n19.06.2026 13:4",
    'zwei Berichte hintereinander' => "Zeit;Raum;Kabel\n19.06.2026 12:50;21,0;5,2\nZeit;Raum;Kabel\n19.06.2026 13:00;21,1;11,3\n",
    'Grenzwerte daneben' => "Zeit;Kabelfühler;Obergrenze;Untergrenze\n19.06.2026 12:50;5,2;8,0;2,0\n19.06.2026 13:00;11,3;8,0;2,0\n",
] as $name => $x) { $l = $lies($x); check($l['zeit'] === $zwei && $l['wert'] === [520, 1130] && $l['r']['unlesbar'] <= 1, $name . ': ' . json_encode([$l['v'], $l['zeit'], $l['wert'], $l['r']['unlesbar']], JSON_UNESCAPED_UNICODE)); }
check($lies("Zeit;Raum;Kabel\n19.06.2026 12:50;21,0;5,2\nZeit;Raum;Kabel\n19.06.2026 13:00;21,1;11,3\n")['r']['unlesbar'] === 0, 'wiederholte Überschrift ist keine unlesbare Zeile');
$l = $lies("Date;Temp\n06/05/2026 12:50;5.2\n06/05/2026 13:00;5.3\n");
check(date('Y-m-d', $l['zeit'][0]) === '2026-06-05', 'mehrdeutiges Datum: das nähere, nie die Zukunft');
$x = $lies("Zeit;Temp\n19.06.2026 12:50;5,2\n19.06.2026 12:50;11,3\n19.06.2026 12:51;5,2\n");
check($x['wert'] === [520, 1130, 520] && count(array_unique($x['zeit'])) === 3, 'zwei Werte in einer Minute: der warme geht nicht verloren');
check(KuehlDatei::lesen("Tag;Zeit;Min °C;Max °C;Mittel °C\n19.06.2026;12:50;4,2;9,2;5,2\n19.06.2026;13:00;4,1;11,2;5,3\n")['mittel'] && !KuehlDatei::lesen("Zeit;Temp;Min;Max\n19.06.2026 12:50;5,2;2;8\n19.06.2026 13:00;5,3;2;8\n")['mittel'], 'Mittelwerte erkannt, Grenzwerte nicht');
wirft(fn() => $lies("Zeit;Temperatur;Feuchte\n19.06.2026 12:50;5,2;44\n19.06.2026 13:00;5,3;44\nZeit;Feuchte;Temperatur\n19.06.2026 13:10;44;5,3\n"), 'Spalten wechseln mittendrin', 'Reihenfolge der Spalten');
wirft(fn() => KuehlDatei::lesen(str_repeat(';', 7_400_000)), 'eine riesige Zeile', 'keine Tabelle');
wirft(fn() => KuehlDatei::lesen(str_repeat("1;2;3\n", 1000)), 'nur Zahlen', 'keine Tabelle');
wirft(fn() => KuehlDatei::lesen(str_repeat("\0\1\2\3", 5000)), 'Binärdatei', 'keine CSV');
// Uhr des Geräts wird im Frühjahr nicht umgestellt: kein Wert fällt auf einen anderen
Kuehl::$jetzt = $t('2026-06-30 08:00');
$o = "Zeit;Temp\n";
for ($i = 0; $i < 30; $i++) $o .= sprintf('29.03.2026 %02d:%02d;5,%d', 1 + intdiv($i, 6), $i % 6 * 10, $i % 10) . "\n";
$x = $lies($o);
check(count($x['zeit']) === 30 && $x['zeit'][29] - $x['zeit'][0] === 29 * 600, 'Uhr bleibt auf Winterzeit: ' . json_encode(array_map(static fn($z) => date('H:i', $z), $x['zeit'])));

// ---- Tagesrand, Monatsanfang, Lücke nie „in Ordnung“ ----
Kuehl::einstSetzen('kuehl_werte_ab', '0');
$rand = Kuehl::speichern(0, ['name' => 'Rand', 'absender' => 'rand@example.org']);
$nimm = static function (string $x, string $n) use ($rand, $anna): array {
    $r = KuehlEingang::annehmen($x, $n, ['weg' => 'hochladen', 'wunsch' => $rand]);
    if ($r['status'] === 'wartet') $r = KuehlEingang::bestaetigen($r['id'], [$rand => '1|'], $anna);
    check($r['status'] === 'ok', $n . ': ' . $r['text']);
    return $r;
};
$nimm($csv('2026-04-10 14:00', '2026-05-01', ['2026-04-19 23:40' => 9.0, '2026-04-19 23:50' => 9.4]), 'april.csv');
$rk = Kuehl::kuehlschrank($rand);
$e = Kuehl::offen($rand);
check(count($e) === 1 && $e[0]['ende'] === $t('2026-04-20') && Kuehl::ereignisse($rand, $t('2026-04-20'), $t('2026-04-21')) === [], 'Ende um Mitternacht zählt nicht zum nächsten Tag');
Kuehl::antworten([$e[0]['id']], ['Tür stand offen, wieder geschlossen'], '', $anna);
check(Kuehl::monatStand($rk, '2026-04')['text'] === 'vollständig ab 10.04.', 'erster Monat nennt den Beginn');
$w = Kuehl::tage($rand, '2026-04-10', '2026-04-20');
check(Kuehl::teilweise($rk, $w['2026-04-10'], []) === 'Werte ab 14:00 Uhr' && Kuehl::teilweise($rk, $w['2026-04-11'], []) === '', 'Tag mit späterem Beginn');
$nimm($csv('2026-05-01', '2026-05-04 08:20'), 'mai.csv');
check(Kuehl::teilweise($rk, Kuehl::tage($rand, '2026-05-04', '2026-05-04')['2026-05-04'], []) === 'Werte bis 08:10 Uhr' && Kuehl::monatStand($rk, '2026-05')['art'] === 'fehlt', 'Werte brechen ab: der Tag ist nicht „in Ordnung“');
$zeilen = PraxisherzQm\KuehlNachweis::inhalt(Kuehl::nachweis($rk, '2026-05'), ['name' => 'Praxis Beispiel'])['tage'];
check($zeilen[3][4] === 'nur Werte bis 08:10 Uhr' && $zeilen[4][4] === 'keine Werte' && $zeilen[2][4] === '', 'steht so im Nachweis: ' . json_encode($zeilen[3], JSON_UNESCAPED_UNICODE));
$i = PraxisherzQm\KuehlNachweis::inhalt(Kuehl::nachweis($rk, '2026-05'), []);
check($i['abschnitte'][1][2] === 'Nach dem 04.05., 08:10 Uhr liegen keine Messwerte vor.' && str_starts_with($i['abschnitte'][0][2], 'In der gemessenen Zeit'), 'nie „Keine Lücken“, wenn Werte fehlen: ' . $i['abschnitte'][1][2]);
check(PraxisherzQm\KuehlNachweis::inhalt(Kuehl::nachweis($rk, '2026-06'), [])['abschnitte'][1][2] === 'Im ganzen Monat liegen keine Messwerte vor.', 'Monat ohne Werte');
$nimm("Zeitpunkt;Kabelfühler °C;Basis °C\n20.06.2026 10:00;5,1;21\n20.06.2026 10:10;5,1;21\n", 'juni.csv');
Kuehl::antworten(array_column(Kuehl::offen($rand), 'id'), ['Strom war ausgefallen'], '', $anna);
$nimm("Zeitpunkt;Kabelfühler °C;Basis °C\n02.03.2026 10:00;5,1;21\n02.03.2026 10:10;5,1;21\n", 'maerz.csv');
check(Kuehl::monatStand($rk, '2026-04')['art'] === 'offen', 'nachgelieferter früherer Wert: Die Lücke dazwischen fragt');

// ---- Nachweis gegen die Rohwerte, unabhängig gerechnet ----
$roh = Speicher::pdo()->query("SELECT zeit, wert FROM kuehl_werte WHERE kuehlschrank = $rand AND zeit >= {$t('2026-04-01')} AND zeit < {$t('2026-05-01')} ORDER BY zeit")->fetchAll(PDO::FETCH_NUM);
$je = [];
foreach ($roh as [$z, $x]) $je[date('d.m.', (int)$z)][] = (int)$x;
$i = PraxisherzQm\KuehlNachweis::inhalt(Kuehl::nachweis($rk, '2026-04'), []);
foreach ($i['tage'] as $z) { $x = $je[substr($z[0], 0, 6)] ?? []; check($z[3] === (string)count($x) && (!$x || ($z[1] === Kuehl::grad(min($x)) && $z[2] === Kuehl::grad(max($x)))), 'Tageswerte wie die Rohwerte: ' . $z[0]); }
check(str_starts_with($i['angaben'][3][1], number_format(count($roh), 0, ',', '.')), 'Anzahl wie die Rohwerte');

// ---- Minute und Sekunde, falsche Datei zurücknehmen, fremder Absender, Abbruch ----
$n = (int)Kuehl::eine('SELECT COUNT(*) AS n FROM kuehl_werte WHERE kuehlschrank = ?', [$rand])['n'];
Kuehl::aufnehmen($rand, [$t('2026-05-02 10:00:23'), $t('2026-05-02 10:10:23')], [Kuehl::werte($rand, $t('2026-05-02 10:00'), $t('2026-05-02 10:01'))[1][0], 940]);
check((int)Kuehl::eine('SELECT COUNT(*) AS n FROM kuehl_werte WHERE kuehlschrank = ?', [$rand])['n'] === $n + 1, 'dieselbe Messung mit Sekunden zählt nur einmal, ein anderer Wert schon');
$falsch = $nimm(str_replace(';5,', ';3,', $csv('2026-06-21', '2026-06-22')), 'falsch.csv');
$richtig = $csv('2026-06-21', '2026-06-22 06:00');
$r = KuehlEingang::annehmen($richtig, 'richtig.csv', ['weg' => 'hochladen', 'wunsch' => $rand]);
check($r['status'] === 'wartet' && str_contains($r['text'], 'passen nicht'), 'widerspricht: nachfragen');
$r = KuehlEingang::bestaetigen($r['id'], [$rand => '1|'], $anna);
check(str_contains($r['text'], 'Werte weichen') && Kuehl::tage($rand, '2026-06-21', '2026-06-21')['2026-06-21']['min'] < 400, 'abweichende Werte überschreiben nichts, das steht dabei: ' . $r['text']);
KuehlEingang::zuruecknehmen($falsch['id'], $anna);
$nimm($richtig, 'richtig.csv');
check(Kuehl::tage($rand, '2026-06-21', '2026-06-21')['2026-06-21']['min'] >= 500, 'nach dem Zurücknehmen lässt sich die richtige Datei noch einmal einlesen');
$r = KuehlEingang::annehmen($csv('2026-06-23', '2026-06-24'), 'fremd.csv', ['weg' => 'mail', 'von' => 'fremd@example.org']);
check($r['status'] === 'wartet' && str_contains($r['text'], 'bei keinem Kühlschrank eingetragen'), 'fremder Absender wird nie von selbst eingelesen');
KuehlEingang::verwerfen($r['id']);
$mail('dddddddddddd', 'ja', $csv('2026-06-24', '2026-06-25'));
Kuehl::einstSetzen('kuehl_versuch', 'mail-20260803_091500-dddddddddddd.json');
check(KuehlEingang::einsammeln() === 0 && glob($dir . '/austausch/mail-*') === [] && str_contains(implode(' ', array_column(KuehlEingang::wartende(), 'meldung')), 'ließ sich nicht einlesen'), 'nach einem Abbruch gemeldet statt endlos wiederholt: ' . json_encode([glob($dir . '/austausch/*'), KuehlEingang::wartende()], JSON_UNESCAPED_UNICODE));

// ---- Tempo: ein Jahr mit 10-Minuten-Werten, dann ein Tag dazu ----
Kuehl::einstSetzen('kuehl_jahre', '5'); Kuehl::einstSetzen('kuehl_aufgeraeumt', '');
$gross = Kuehl::speichern(0, ['name' => 'Groß']);
$z = $w = [];
for ($i = 0, $a = $t('2024-01-01'); $i < 157680; $i++) { $z[] = $a + $i * 600; $w[] = 500 + $i % 40; }
$s = microtime(true);
Speicher::pdo()->exec("UPDATE einstellungen SET wert = '0' WHERE schluessel = 'kuehl_werte_ab'");
Kuehl::aufnehmen($gross, $z, $w);
$ein = microtime(true) - $s;
$s = microtime(true);
$ende = end($z);
Kuehl::aufnehmen($gross, [$ende + 600, $ende + 1200], [500, 510]);
Kuehl::stand(Kuehl::kuehlschrank($gross)); Kuehl::nachweis(Kuehl::kuehlschrank($gross), '2026-05');
$tag = microtime(true) - $s;
check($ein < 20 && $tag < 0.5, sprintf('Tempo: drei Jahre %.1f s, danach %.3f s', $ein, $tag));
echo "qm kuehlschrank: ok\n";
