<?php
// Erfundene Beispieldaten für die Vorschau des Moduls Tasks (Aufruf über init.php oder einzeln): Aufgaben, Wochenplan, Haken von heute, Gerätebuch.
$root = dirname(__DIR__, 2);
$ziel = rtrim(getenv('VORSCHAU_DATEN') ?: '/tmp/modul-vorschau', '/');
if (!is_dir("$ziel/tasks")) mkdir("$ziel/tasks", 0755, true);
require_once $root . '/modules/tasks/src/bootstrap.php';
PraxisherzTasks\Speicher::$data = "$ziel/tasks";
// Bestellliste: erfundene Lieferanten und Artikel, einiges gemeldet, eines kürzlich bestellt.
if (!PraxisherzTasks\Bestellung::lieferanten()) {
    $b = 'PraxisherzTasks\Bestellung';
    $med = $b::lieferantSpeichern(0, ['name' => 'Medizinbedarf Beispiel GmbH', 'kundennr' => '12345', 'email' => 'bestellung@example.org', 'telefon' => '01234 000000']);
    $buero = $b::lieferantSpeichern(0, ['name' => 'Bürobedarf Muster KG', 'kundennr' => 'K-778', 'email' => 'shop@example.org']);
    $apo = $b::lieferantSpeichern(0, ['name' => 'Apotheke am Markt', 'telefon' => '01234 111111']);
    $art = static fn(string $n, int $l, string $e, string $m, string $mg, string $nr = ''): int => $b::artikelSpeichern(0, ['name' => $n, 'lieferant' => (string)$l, 'einheit' => $e, 'mehrzahl' => $m, 'mengen' => $mg, 'artnr' => $nr]);
    $ids = ['hm' => $art('Untersuchungshandschuhe Nitril, Gr. M', $med, 'Karton', 'Kartons', '2, 4', '4711'), 'hl' => $art('Untersuchungshandschuhe Nitril, Gr. L', $med, 'Karton', 'Kartons', '2', '4712'),
        'sk' => $art('Einmalskalpelle Fig. 11', $med, 'Packung', 'Packungen', '1, 2', '0815'), 'des' => $art('Hautdesinfektion 1 l', $med, 'Flasche', 'Flaschen', '6, 12'),
        'sp' => $art('Spritzen 5 ml', $med, 'Packung', 'Packungen', '1', '2205'), 'tu' => $art('Tupfer steril 7,5 × 7,5 cm', $med, 'Packung', 'Packungen', '5', '2201'),
        'pa' => $art('Druckerpapier A4', $buero, 'Karton', 'Kartons', '1'), 'et' => $art('Etiketten für Laborröhrchen', $buero, 'Rolle', 'Rollen', '2'),
        'ad' => $art('Adrenalin-Fertigspritze (Notfallkoffer)', $apo, 'Stück', '', '1'), 'ib' => $art('Ibuprofen 400 (Praxisbedarf)', $apo, 'Packung', 'Packungen', '1')];
    $jetzt = time();
    $b::melden($ids['ib'], 'melden', null, ['login' => 'ben', 'name' => 'Ben Beispiel'], $jetzt - 9 * 86400);
    $b::bestellt($apo, ['login' => 'anna', 'name' => 'Anna Beispiel'], $jetzt - 3 * 86400);
    foreach ([['hm', 'carla', 'Carla Muster', 2], ['sk', 'ben', 'Ben Beispiel', 26], ['des', 'carla', 'Carla Muster', 27], ['tu', 'dana', 'Dana Beispiel', 70], ['pa', 'ben', 'Ben Beispiel', 1], ['et', 'dana', 'Dana Beispiel', 3], ['ad', 'anna', 'Anna Beispiel', 4]] as [$k, $l, $n, $vorStd])
        $b::melden($ids[$k], 'melden', null, ['login' => $l, 'name' => $n], $jetzt - $vorStd * 3600);
}
// Gruppen und SSB der Bestellartikel; Vorrat mit Ablaufdatum (Notfallkoffer, Medikamentenvorrat) – alles erfunden.
if (!PraxisherzTasks\Vorrat::liste()) {
    $b = 'PraxisherzTasks\Bestellung';
    $v = 'PraxisherzTasks\Vorrat';
    $gr = array_column($b::gruppen(), 'id', 'name');
    $art = [];
    foreach ($b::artikel() as $x) {
        $g = str_contains($x['lieferant_name'], 'Büro') ? 'Büro' : (str_contains($x['lieferant_name'], 'Apotheke') ? 'Medikamente' : 'Medizinbedarf');
        $ssb = preg_match('/Adrenalin|Spritzen|Tupfer|Hautdesinfektion/', $x['name']) ? '1' : '';
        $b::artikelSpeichern((int)$x['id'], ['lieferant' => (string)$x['lieferant'], 'gruppe' => (string)($gr[$g] ?? 0), 'ssb' => $ssb] + $x);
        $art[$x['name']] = (int)$x['id'];
    }
    $ort = array_column($v::orte(), 'id', 'name');
    $in = static fn(int $tage): string => date('Y-m-d', strtotime(($tage >= 0 ? '+' : '') . $tage . ' days'));
    $pos = static fn(string $o, string $n, string $fach, string $a, string $ssb, string $m, string $ab, array $mehr = []): int => $v::speichern(0, ['ort' => (string)$ort[$o], 'name' => $n, 'fach' => $fach, 'art' => $a, 'ssb' => $ssb, 'menge' => $m, 'ablauf' => $ab] + $mehr);
    $k = 'Notfallkoffer';
    $adr = $pos($k, 'Adrenalin 1 mg/ml Ampulle', 'Fach Medikamente', 'medikament', '1', '5 Stück', $in(-2), ['charge' => 'A1234', 'artikel' => (string)($art['Adrenalin-Fertigspritze (Notfallkoffer)'] ?? 0)]);
    $pos($k, 'Glukose 40 % 10 ml', 'Fach Medikamente', 'medikament', '1', '3 Stück', $in(37));
    $pos($k, 'Venenverweilkanüle 18 G', 'Fach Zugang', 'medizinprodukt', '1', '4 Stück', $in(58));
    $pos($k, 'Salbutamol Dosieraerosol', 'Fach Medikamente', 'medikament', '', '1 Stück', $in(150));
    $pos($k, 'Defi-Elektroden Erwachsene', 'Fach Kreislauf', 'medizinprodukt', '', '1 Paar', $in(272), ['vorlauf' => '4']);
    $pos($k, 'Guedel-Tubus Gr. 3', 'Fach Atemwege', 'medizinprodukt', '', '2 Stück', $in(850));
    $pos($k, 'Beatmungsbeutel mit Maske', 'Fach Atemwege', 'medizinprodukt', '', '1 Stück', '');
    $m = 'Medikamentenvorrat';
    $pos($m, 'Lidocain 1 % 5 ml', 'Schrank oben', 'medikament', '1', '10 Ampullen', $in(20));
    $pos($m, 'Ibuprofen 400', 'Schrank oben', 'medikament', '', '2 Packungen', $in(45), ['artikel' => (string)($art['Ibuprofen 400 (Praxisbedarf)'] ?? 0)]);
    $pos($m, 'Diclofenac 75 mg Ampulle', 'Schrank oben', 'medikament', '1', '8 Ampullen', $in(120));
    $pos($m, 'MCP Tropfen', 'Schrank unten', 'medikament', '1', '2 Flaschen', $in(200));
    $pos($m, 'Prednisolon 250 mg', 'Schrank unten', 'medikament', '1', '2 Ampullen', $in(400));
    $v::nachbestellen($adr, ['login' => 'carla', 'name' => 'Carla Muster']);
}
if ((int)PraxisherzTasks\Speicher::pdo()->query('SELECT COUNT(*) FROM aufgaben')->fetchColumn()) return;
$a = 'PraxisherzTasks\Aufgaben';
$g = 'PraxisherzTasks\Geraete';
$p = array_column($a::plaetze(), 'id', 'name');
$f = array_column($a::funktionen(), 'id', 'name');
$alle = ['1', '2', '3', '4', '5', '6', '7'];   // auch am Wochenende, damit die Bilder an jedem Tag gleich aussehen
$neu = static fn(string $titel, string $ziel, string $iv = 'tag', string $hinweis = '', int $qm = 0): int => $a::speichern(0, ['titel' => $titel, 'hinweis' => $hinweis, 'ziel' => $ziel, 'intervall' => $iv, 'wochentage' => $alle, 'qm_dok' => $qm]);
$carla = ['login' => 'carla', 'name' => 'Carla Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];
$dana = ['login' => 'dana', 'name' => 'Dana Beispiel'];
$frueh = static fn(string $uhr): int => (int)strtotime(date('Y-m-d') . ' ' . $uhr);

$id = [];
$id['kasse'] = $neu('Kasse zählen', 'platz:' . $p['Empfang']);
$id['lueften'] = $neu('Wartezimmer lüften', 'platz:' . $p['Empfang']);
$id['post'] = $neu('Post holen', 'platz:' . $p['Empfang']);
$neu('Kartenleser prüfen', 'platz:' . $p['Empfang'], 'woche');
$id['kuehl'] = $neu('Kühlschrank-Temperatur ablesen und eintragen', 'platz:' . $p['Labor'], 'tag', 'morgens', 2);
$id['zentri'] = $neu('Zentrifuge reinigen', 'platz:' . $p['Labor']);
$neu('Laborproben für den Fahrdienst bereitstellen', 'platz:' . $p['Labor'], 'tag', 'bis 11:30');
$neu('Notfallkoffer: Verfalldaten prüfen', 'platz:' . $p['Labor'], 'woche');
$id['ab'] = $neu('Anrufbeantworter abhören', 'platz:' . $p['Telefon']);
$id['rueck'] = $neu('Rückrufliste abarbeiten', 'platz:' . $p['Telefon']);
$neu('Rezeptwünsche weitergeben', 'platz:' . $p['Telefon']);
$id['flaechen'] = $neu('Flächen desinfizieren', 'platz:' . $p['Eingriffsraum'], 'tag', '', 1);
$neu('Sterilgut prüfen', 'platz:' . $p['Eingriffsraum']);
$neu('Sauerstoff prüfen', 'platz:' . $p['Eingriffsraum'], 'woche');
$id['bestand'] = $neu('Impfstoffbestand zählen und nachbestellen', 'funktion:' . $f['Impfmanagement'], 'woche', 'montags');
$neu('Recall-Liste Grippeimpfung abarbeiten', 'funktion:' . $f['Impfmanagement'], 'woche');
$neu('Impfdokumentation stichprobenweise prüfen', 'funktion:' . $f['Impfmanagement'], 'quartal');
$neu('Dienstplan für die nächste Woche aushängen', 'funktion:' . $f['Praxismanagement'], 'woche');
$neu('Abrechnung vorbereiten und Prüfläufe ansehen', 'funktion:' . $f['Abrechnungsmanagement'], 'quartal');
$neu('Fenster schließen und Geräte ausschalten', 'alle', 'tag', 'abends');

$a::funktionSpeichern((int)$f['Impfmanagement'], 'Impfmanagement', '', ['carla'], ['anna', 'ben', 'carla', 'dana', 'emil']);
$a::funktionSpeichern((int)$f['Praxismanagement'], 'Praxismanagement', '', ['ben'], ['anna', 'ben', 'carla', 'dana', 'emil']);
$a::funktionSpeichern((int)$f['Abrechnungsmanagement'], 'Abrechnungsmanagement', 'Arzt', [], ['anna', 'ben', 'carla', 'dana', 'emil']);
// Zuständigkeiten, wie die Basis sie im Kopf mitschickt (router.php): dieselben Kennungen, dazu DMP
file_put_contents($ziel . '/zustaendig.json', json_encode([...array_map(static fn(array $x): array => ['id' => (int)$x['id'], 'name' => $x['name'], 'gruppe' => (string)$x['gruppe'],
    'personen' => ['Impfmanagement' => ['carla'], 'Praxismanagement' => ['ben']][$x['name']] ?? [], 'vertretung' => ''], $a::funktionen()), ['id' => 1000, 'name' => 'DMP', 'gruppe' => '', 'personen' => ['anna', 'carla'], 'vertretung' => 'dana']], JSON_UNESCAPED_UNICODE));
$woche = static fn(int $platz): array => array_fill_keys(range(1, 7), $platz);
// Zeitfenster (an allen Tagen, damit die Bilder an jedem Tag gleich aussehen) und Wochenraster des Empfangs; Ben nachmittags am Telefon.
$e = 'PraxisherzTasks\Einteilung';
$vm = $e::fensterSpeichern(0, ['name' => 'Vormittag', 'von' => '07:30', 'bis' => '12:30', 'tage' => $alle]);
$nm = $e::fensterSpeichern(0, ['name' => 'Nachmittag', 'von' => '14:00', 'bis' => '18:00', 'tage' => ['1', '2', '4', '5', '6', '7']]);
$a::planSpeichern(['carla' => $woche($p['Labor']), 'ben' => array_map(fn($pl) => [0 => $pl, $nm => $p['Telefon']], $woche($p['Empfang'])), 'dana' => $woche($p['Telefon']), 'emil' => $woche($p['Eingriffsraum'])], ['anna', 'ben', 'carla', 'dana', 'emil']);
$a::pflichtUmschalten($id['post']);
$zeilen = [];
foreach (range(1, 7) as $t) {
    $zeilen[] = [$id['lueften'], $t, $vm];
    $zeilen[] = [$id['post'], $t, $vm];
    $zeilen[] = [$id['kasse'], $t, $t === 3 ? $vm : $nm];
}
$e::speichern($p['Empfang'], $zeilen);

foreach ([['kasse', $ben, '07:30'], ['lueften', $ben, '07:35'], ['post', $carla, '09:10'], ['kuehl', $carla, '07:42'], ['zentri', $carla, '07:55'], ['ab', $dana, '07:20'], ['rueck', $dana, '10:05'],
    ['flaechen', $ben, '07:50'], ['bestand', $carla, '08:15']] as [$k, $wer, $uhr]) $a::abhaken($id[$k], $wer, min(time(), $frueh($uhr)));

// Messwert-Aufgabe mit den Werten der letzten sechs Tage; heute ist sie noch offen.
$temp = $a::speichern(0, ['titel' => 'Kühlschrank Impfstoffe: Temperatur', 'ziel' => 'platz:' . $p['Labor'], 'intervall' => 'tag', 'wochentage' => $alle, 'mess' => '1', 'einheit' => '°C', 'soll_min' => '2', 'soll_max' => '8'], time() - 10 * 86400);
foreach ([6 => '5,1', 5 => '4,8', 4 => '5,4', 3 => '6,0', 2 => '8,6', 1 => '5,2'] as $vor => $wert) {
    $a::abhaken($temp, $carla, (int)strtotime(date('Y-m-d', time() - $vor * 86400) . ' 07:40'), $wert, $vor === 2 ? 'Tür stand offen, nach 30 Minuten wieder 5 °C' : '');
}

$tag = static fn(int $t): string => date('Y-m-d', time() + $t * 86400);
$g::speichern(0, ['name' => 'Sterilisator „Steri 1“', 'standort' => 'Eingriffsraum', 'seriennr' => '4711-0001', 'art' => 'Wartung und Validierung', 'monate' => '12', 'naechste' => $tag(-16),
    'firma' => 'Medizintechnik Beispiel GmbH', 'kontakt' => 'Herr Muster', 'telefon' => '030 555 0101', 'email' => 'service@example.org', 'qm_dok' => '1']);
$g::speichern(0, ['name' => 'Defibrillator (AED)', 'standort' => 'Empfang', 'seriennr' => '4711-0002', 'art' => 'STK', 'monate' => '24', 'naechste' => $tag(16), 'firma' => 'Notfalltechnik Beispiel', 'email' => 'service@example.org']);
$ekg = $g::speichern(0, ['name' => 'EKG-Gerät', 'standort' => 'Labor', 'seriennr' => '4711-0003', 'art' => 'STK', 'monate' => '24', 'firma' => 'Medizintechnik Beispiel GmbH', 'kontakt' => 'Herr Muster', 'telefon' => '030 555 0101']);
$g::wartung($ekg, $tag(-180), 'STK ohne Befund', $ben, time() - 180 * 86400);
$g::speichern(0, ['name' => 'Kühlschrank Impfstoffe', 'standort' => 'Labor', 'seriennr' => '4711-0004', 'art' => 'Temperatur täglich als Aufgabe', 'monate' => '0', 'firma' => 'Kältetechnik Beispiel', 'telefon' => '030 555 0102']);
$bd = $g::speichern(0, ['name' => 'Blutdruckmessgerät 3', 'standort' => 'Sprechzimmer 2', 'seriennr' => '4711-0005', 'art' => 'MTK', 'monate' => '24', 'firma' => 'Eichdienst Beispiel', 'email' => 'termin@example.org']);
$g::wartung($bd, $tag(-300), 'MTK bestanden', $dana, time() - 300 * 86400);

// Abläufe: mitgelieferter Ablauf „Grippeimpfstoff bestellen“ (Funktion Impfmanagement = Carla) mit erfundenem letzten Durchgang; im laufenden sind zwei Zahlen eingetragen.
$ab = 'PraxisherzTasks\Ablaeufe';
$grippe = array_values(array_filter($ab::liste(), fn($x) => $x['muster'] === 'grippe'))[0] ?? null;
if ($grippe && !$ab::fruehere((int)$grippe['id'], '9999')) {
    $jetzt = $ab::durchgang($grippe)['schluessel'];
    $vorher = $ab::plusMonate($jetzt, -12);
    $ab::speichern((int)$grippe['id'], ['titel' => $grippe['titel'], 'hinweis' => $grippe['hinweis'], 'ziel' => 'funktion:' . $grippe['ziel'], 'intervall' => 'jahr', 'start' => $vorher]);
    $grippe = $ab::ablauf((int)$grippe['id']);
    $s = array_column($ab::schritte((int)$grippe['id']), 'id');
    $t = (int)strtotime($vorher . ' 10:00');
    foreach ([[0, ['wert' => '180']], [1, ['wert' => '85']], [2, ['wahl' => '1']], [3, []], [4, ['text' => 'Firma Impfstoff Beispiel: 190 + 90 Dosen; Apotheke am Markt informiert']]] as $n => [$i, $d]) {
        $ab::erledigen($grippe, $vorher, (int)$s[$i], $d, $carla, $t + $n * 86400, date('Y-m-d', $t + $n * 86400));
    }
    $ab::erledigen($grippe, $vorher, (int)$s[5], [], $dana, (int)strtotime(substr($vorher, 0, 4) + 1 . '-08-03 09:00'), (substr($vorher, 0, 4) + 1) . '-08-03');
    $ab::erledigen($grippe, $jetzt, (int)$s[0], ['wert' => '190'], $carla);
    $ab::erledigen($grippe, $jetzt, (int)$s[1], ['wert' => '93'], $carla);
}
