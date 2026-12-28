<?php
declare(strict_types=1);
// Gemeinsames Format der Summen aus der Datensicherung (docs/MODUL-SCHNITTSTELLE.md): Schemas, Beispiele, Verschlüsselung, Zuordnung. Alles erfunden.
require_once __DIR__ . '/hilfe.php'; nur_mit_zusatz('Auswertung, format');
use PraxisherzAuswertung\{HinweisLieferung, Huelle, Lieferung, Pakete, Patientenhinweise, Schema, Zaehler, Patienten};

$ordner = __DIR__ . '/beispiele/sicherung/'; $lib = dirname(__DIR__) . '/lib/'; $starter = dirname(__DIR__, 3) . '/core/client/starter/testdaten/';
$lies = static fn(string $f): string => (string)file_get_contents($f);
$obj = static fn(string $t): mixed => json_decode($t, false, 32, JSON_THROW_ON_ERROR);
$b64 = static fn(string $t): string => (string)base64_decode(strtr($t, '-_', '+/'), true);

// ---- Beispiele passen, Prüfwerte stimmen
$text = $lies($ordner . 'summen.json'); $d = Lieferung::lesen($text);
check(array_column($d['quartale'], 'q') === ['2026-3', '2026-4'], 'Quartale');
check(Lieferung::lesen("\xEF\xBB\xBF" . $text) === $d, 'BOM am Anfang der Datei stört nicht');
check($d['zuordnung'] === substr(hash_file('sha256', $starter . 'zuordnung-demo.json'), 0, 16), 'Prüfwert der Zuordnung');
Schema::pruefen($lib . 'vorgaben.schema.json', $v = $obj($lies($ordner . 'vorgaben.json')));
$ids = array_column($v->gruppen, 'id');
foreach ($d['quartale'] as $q) check(array_diff(array_column($q['gruppen'], 'id'), $ids) === [], 'nur Gruppen aus den Vorgaben');

// ---- Was nicht hineindarf: je Änderung genau ein Verstoß
$falsch = [
    'unbekanntes Feld' => static function (array &$x): void { $x['patient'] = 'Max Mustermann'; },
    'Name in der Zeile' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['name'] = 'x'; },
    'Name als Ziffer' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['z'] = 'Mustermann'; },
    'Name mit Zahl als Ziffer' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['z'] = 'Muster1'; },
    'lange Nummer als Ziffer' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['z'] = '999999901'; },
    'Datum als Ziffer' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['z'] = '1.2.1960'; },
    'Zeilenende an der Ziffer' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['z'] = "03003\n"; },
    'lange Nummer als Kürzel' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['arzt'] = ['999999901' => 40]; },
    'Name als Kürzel' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['arzt'] = ['Mustermann' => 40]; },
    'lange Nummer in der Abrechnungsart' => static function (array &$x): void { $x['quartale'][0]['zeilen'][9]['a'] = 'GOÄ 999999901'; },
    'Betrag als Kommazahl' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['s'] = 480.5; },
    'Anzahl als Text' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['n'] = '40'; },
    'Anzahl unter null' => static function (array &$x): void { $x['quartale'][0]['offen'] = -1; },
    'andere Stufe' => static function (array &$x): void { $x['stufe'] = 'b'; },
    'anderes Format' => static function (array &$x): void { $x['format'] = 2; },
    'Feld fehlt' => static function (array &$x): void { unset($x['quartale'][0]['kasse']); },
    'Zeile doppelt' => static function (array &$x): void { $x['quartale'][0]['zeilen'][] = $x['quartale'][0]['zeilen'][0]; },
    'Quartal doppelt' => static function (array &$x): void { $x['quartale'][1]['q'] = '2026-3'; },
    'Quartal nach dem Stand' => static function (array &$x): void { $x['quartale'][1]['q'] = '2027-1'; },
    'Stand gibt es nicht' => static function (array &$x): void { $x['stand'] = '2026-12-39T10:00:00Z'; },
    'Vertrag beim EBM' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['v'] = 'AOK_BY_HZV'; },
    'HZV ohne Vertrag' => static function (array &$x): void { $x['quartale'][0]['zeilen'][5]['v'] = ''; },
    'Kürzel zählen anders' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['arzt']['EB']++; },
    'mehr ohne Betrag als Leistungen' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['o'] = 41; },
    'Betrag, obwohl keiner bekannt ist' => static function (array &$x): void { $x['quartale'][0]['zeilen'][0]['o'] = 40; },
    'Fälle nach Scheinart gehen nicht auf' => static function (array &$x): void { $x['quartale'][0]['faelle'][0]['schein']['eigen']--; },
    'Vertrag mit Fassung bei den Eingeschriebenen' => static function (array &$x): void { $x['quartale'][0]['hzv'][0]['v'] = 'AOK_BY_HZV_S15'; },
];
foreach ($falsch as $was => $tun) {
    $x = json_decode($text, true); $tun($x);
    $m = scheitert(static fn() => Lieferung::lesen((string)json_encode($x, JSON_UNESCAPED_UNICODE)), $was);
    check(!preg_match('/muster|999999|patient|1960/iu', $m), "$was: Meldung verrät nichts: $m");
}
check(str_contains(scheitert(static fn() => Lieferung::lesen('{"art":"praxisherz-sicherung-zuordnung"}'), 'Zuordnungsdatei'), 'Zahlen aus T2med'), 'Zuordnungsdatei: sagt, wohin sie gehört');
foreach (['', '{', '[]', 'null', '{"art":"etwas anderes"}'] as $t) check(str_contains(scheitert(static fn() => Lieferung::lesen($t), 'keine Summen-Datei'), 'keine Summen-Datei'), 'verständliche Meldung');

// ---- Verschlüsselung: fester Testfall
$h = json_decode($lies($ordner . 'huelle.json'), true); $s = ['geheim' => $b64($h['geheim']), 'pk' => $b64($h['schluessel'])];
check(sodium_crypto_scalarmult_base($s['geheim']) === $s['pk'], 'Schlüsselpaar');
$klar = Huelle::oeffnen($s, $h['paket'], $h['platz'], $h['lauf']);
check($klar !== null && $klar === gzdecode($b64($h['gepackt'])) && Lieferung::lesen($klar)['quartale'] === [$d['quartale'][1]], 'Paket geöffnet');
check(Huelle::oeffnen($s, $h['paket'], $h['platz'], str_repeat('0', 32)) === null, 'anderer Lauf');
check(Huelle::oeffnen($s, $h['paket'], 'fedcba9876543210', $h['lauf']) === null, 'anderer Rechner');
check(Huelle::oeffnen(Huelle::schluessel(), $h['paket'], $h['platz'], $h['lauf']) === null, 'anderer Schlüssel');
$null = rtrim(strtr(base64_encode(str_repeat("\0", 32)), '+/', '-_'), '=');
foreach (['ct' => ($h['paket']['ct'][0] === 'A' ? 'B' : 'A') . substr($h['paket']['ct'], 1), 'epk' => $null, 'iv' => 'AAAA'] as $f => $wert) check(Huelle::oeffnen($s, [$f => $wert] + $h['paket'], $h['platz'], $h['lauf']) === null, "verändert: $f");
foreach ([null, 'x', [], ['epk' => 1, 'iv' => 2, 'ct' => 3], $h['paket'] + ['mehr' => 1]] as $p) check(Huelle::oeffnen($s, $p, $h['platz'], $h['lauf']) === null, 'kein Paket');
// Entpackt zu groß: abgelehnt, ohne den Speicher zu füllen
$es = $b64($h['einmal_geheim']); $epk = $b64($h['paket']['epk']); $iv = random_bytes(12); $marke = '';
$k = hash_hkdf('sha256', sodium_crypto_scalarmult($es, $s['pk']), 32, Huelle::INFO, $epk . $s['pk']);
check($k === $b64($h['schluessel_aes']), 'Schlüsselableitung');
$ct = openssl_encrypt((string)gzencode(str_repeat(' ', Huelle::MAX_KLAR + 1)), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $marke, Huelle::INFO . '|p|l');
$url = static fn(string $t): string => rtrim(strtr(base64_encode($t), '+/', '-_'), '=');
check(Huelle::oeffnen($s, ['epk' => $h['paket']['epk'], 'iv' => $url($iv), 'ct' => $url($ct . $marke)], 'p', 'l') === null, 'entpackt zu groß');

// Lieferungen in Teilen: Art, Nummer und Zahl der Teile sind mit versiegelt
$ct = openssl_encrypt((string)gzencode('{}'), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $marke, Huelle::INFO . '|p|l|hinweise|1|2'); $x = ['epk' => $h['paket']['epk'], 'iv' => $url($iv), 'ct' => $url($ct . $marke)];
check(Huelle::oeffnen($s, $x, 'p', 'l', 'hinweise|1|2') === '{}', 'Teil geöffnet');
foreach (['', 'hinweise|2|2', 'hinweise|1|1', 'verzeichnis|1|2'] as $t) check(Huelle::oeffnen($s, $x, 'p', 'l', $t) === null, "Teil an der falschen Stelle: $t");

// ---- Hinweise je Patient: Vorgaben aus dem Regelpaket, Beispiel, was nicht hineindarf
einrichten(); praxis(); $paket = Patienten::paket('2026-4'); $sperre = $paket['gesperrt'];
Schema::pruefen($lib . 'hinweise-vorgaben.schema.json', $v = $obj(Patientenhinweise::vorgaben($paket, '2027-1')));
check($v->ab === '2026-1' && in_array('F17', $v->icd, true) && in_array('F10', $v->gesperrt, true) && $v->zuschlag[0]->v === 'AOK_BY_HZV' && in_array('0001A', $v->zuschlag[0]->z, true), 'Vorgaben aus dem Regelpaket');
Schema::pruefen($lib . 'hinweise-vorgaben.schema.json', $obj($vor = $lies($ordner . 'hinweise-vorgaben.json')));
$text2 = $lies($ordner . 'hinweise.json'); $d2 = HinweisLieferung::lesen($text2, $sperre); $alle = HinweisLieferung::zusammen([$d2]);
check($d2['vorgaben'] === substr(hash('sha256', $vor), 0, 16) && $d2['zuordnung'] === $d['zuordnung'], 'Prüfwerte');
check(preg_match('/Muster|Erika|Geheim|1980|F10|arzt/u', $text2) === 0, 'nichts zur Person, nichts Gesperrtes');
check($alle['patienten']['1003']['dauer'] === [['C50.9', 'G']] && $alle['zuschlag'][0]['d'] === [['C50*', 'G', true]], 'Dauerdiagnose und erlaubte Diagnosen je Zuschlagsziffer');
// Dasselbe Format rechnet der Auswerter: je Patient unverändert, Alter und Geschlecht kommen dazu
$rechner = new Patientenhinweise($paket, ['ab_quartal' => '2025-4', 'seit' => '2019-01', 'icd' => ['I10.90']], '2026-4', '2026-12-20');
$l = []; foreach ($alle['patienten'] as $nr => $p) $l[$nr] = array_column($rechner->fuer($p + ['geburt' => '1960-01-01', 'geschlecht' => 'w']), 'kennung');
check(in_array('ebm-pauschale-fehlt', $l['1001'], true) && !array_filter($l['1002'], static fn(string $x): bool => str_starts_with($x, 'ebm-')), 'Beispiel gerechnet: ' . json_encode($l));
$falsch = [
    'Name' => static function (array &$x): void { $x['patienten'][0]['name'] = 'Max Mustermann'; },
    'Geburtsdatum' => static function (array &$x): void { $x['patienten'][0]['geburt'] = '1960-02-01'; },
    'Name als Ziffer' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['l'][0][2][0] = 'Mustermann'; },
    'Uhrzeit' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['l'][0][0] = '2026-10-02 09:00'; },
    'Tag nach dem Stand' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['l'][0][0] = '2026-12-24'; },
    'Tag im falschen Quartal' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['l'][0][0] = '2026-09-02'; },
    'Tag gibt es nicht' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['l'][0][0] = '2026-11-31'; },
    'Freitext als Diagnose' => static function (array &$x): void { $x['patienten'][0]['dauer'][0][0] = 'Mustermann'; },
    'gesperrte Diagnose am Fall' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['d'][0][0] = 'F10.2'; },
    'gesperrte Diagnose auf Dauer' => static function (array &$x): void { $x['patienten'][0]['dauer'][0][0] = 'F19.9'; },
    'gesperrte Diagnose im Verzeichnis' => static function (array &$x): void { $x['zuschlag'][0]['d'][0][0] = 'F10*'; },
    'Sperre umgangen mit kurzem Anfang' => static function (array &$x) use ($sperre): void { $x['zuschlag'][0]['d'][0][0] = $sperre[0] . '.*'; },
    'gesichert passt nicht' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['gesichert'] = false; },
    'unbekannte Kontaktart' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['l'][0][3] = 'vermutlich'; },
    'HZV ohne Stand' => static function (array &$x): void { $x['patienten'][2]['hzv'][0] = ['AOK_XX_HZV', '2026-3']; },
    'beendete Teilnahme' => static function (array &$x): void { $x['patienten'][2]['hzv'][0][1] = 'nicht'; },
    'bestätigt im laufenden Quartal ist aktiv' => static function (array &$x): void { $x['patienten'][1]['hzv'][0][2] = '2026-4'; },
    'Vertrag beim EBM' => static function (array &$x): void { $x['patienten'][0]['faelle'][0]['v'] = 'AOK_XX_HZV'; },
    'Vertrag mit Fassung' => static function (array &$x): void { $x['patienten'][2]['faelle'][0]['v'] = 'AOK_XX_HZV_S15'; },
    'letzte Monate verdreht' => static function (array &$x): void { $x['patienten'][0]['letzte'] = ['01732' => ['2025-01', '2026-01']]; },
    'Patient doppelt' => static function (array &$x): void { $x['patienten'][1]['nr'] = '1001'; },
    'Teil über der Zahl der Teile' => static function (array &$x): void { $x['nr'] = 2; },
    'Verzeichnis nur im ersten Teil' => static function (array &$x): void { $x['nr'] = $x['von'] = 2; },
];
$leer = static function (array $x): string { foreach ($x['patienten'] as &$p) $p['letzte'] = (object)$p['letzte']; return (string)json_encode($x, JSON_UNESCAPED_UNICODE); };
check(HinweisLieferung::lesen($leer($d2), $sperre) === $d2, 'Gegenprobe: unverändert gültig');
$nurEiner = ['Name als Ziffer', 'Uhrzeit', 'Tag nach dem Stand', 'Tag im falschen Quartal', 'Tag gibt es nicht', 'Freitext als Diagnose', 'gesichert passt nicht', 'unbekannte Kontaktart', 'HZV ohne Stand', 'beendete Teilnahme',
    'bestätigt im laufenden Quartal ist aktiv', 'Vertrag beim EBM', 'Vertrag mit Fassung', 'letzte Monate verdreht'];
$x = $d2; $x['seit'] = '1997-04'; $x['patienten'][0]['letzte'] = ['01732' => ['2024-03', '1998-11'], '01745' => ['1996-02']]; $weg = []; $alt = HinweisLieferung::lesen($leer($x), $sperre, $weg);
check($weg === [] && $alt['patienten'][0]['letzte'] === ['01732' => ['2024-03']] && $alt['seit'] === '2000-01' && count($alt['patienten']) === count($d2['patienten']), 'Einträge vor 2000 stören nicht');
check(!HinweisLieferung::zuViele(20, 100) && HinweisLieferung::zuViele(21, 100) && !HinweisLieferung::zuViele(100, 5000) && HinweisLieferung::zuViele(101, 5000), 'Grenze für ausgelassene Patienten');
foreach ($falsch as $was => $tun) {
    $x = $d2; $tun($x);
    $weg = []; $gelesen = null; $m = '';
    try { $gelesen = HinweisLieferung::lesen($leer($x), $sperre, $weg); } catch (InvalidArgumentException $e) { $m = $e->getMessage(); }
    $einer = in_array($was, $nurEiner, true);      // Passt nur bei einem Patienten etwas nicht, bleibt nur er weg
    check($einer === ($gelesen !== null) && (!$einer || count($weg) === 1 && count($gelesen['patienten']) === count($d2['patienten']) - 1 && !isset(array_column($gelesen['patienten'], null, 'nr')[array_key_first($weg)])), "$was: " . ($einer ? 'nur dieser Patient bleibt weg' : 'ganze Lieferung abgelehnt'));
    if ($einer) $m = (string)reset($weg);
    check(!preg_match('/muster|F1\d|1001|1960|2026/iu', $m), "$was: Meldung verrät nichts: $m");
}
$a = ['von' => 2] + $d2; $a['patienten'] = array_slice($d2['patienten'], 0, 3); $b = ['nr' => 2] + $a; unset($b['zuschlag']); $b['patienten'] = array_slice($d2['patienten'], 3);
check(HinweisLieferung::zusammen([$b, $a]) === $alle, 'zwei Teile, gleich in welcher Reihenfolge');
foreach (['ein Teil fehlt' => [$a], 'Teil doppelt' => [$a, $a], 'anderer Stand' => [$a, ['stand' => '2026-12-19T19:00:00Z'] + $b], 'Patient in zwei Teilen' => [$a, ['patienten' => $a['patienten']] + $b], 'nichts' => []] as $was => $t) scheitert(static fn() => HinweisLieferung::zusammen($t), $was);

// ---- Muster der Zifferngruppen: der Agent rechnet mit denselben Fällen
foreach (json_decode($lies($ordner . 'muster.json'), true)['faelle'] as [$b, $z, $m, $ja]) {
    check(((new Zaehler([['ziffer' => $z, 'anzahl' => 1, 'summe' => 0]], $b === 'hzv'))->n([$m]) === 1) === $ja, "Muster $m gegen $z ($b)");
}

// ---- Zuordnung: Demo passt, Prüfwerte gehören zum erfundenen Aufbau, nichts Ausführbares
$schema = $starter . 'zuordnung.schema.json'; $roh = $lies($starter . 'zuordnung-demo.json');
Schema::pruefen($schema, $obj($roh)); $z = json_decode($roh, true); $sql = [];
preg_match_all('/^CREATE TABLE demo\.(\w+) \((.*)\);$/m', $lies($starter . 'demo.sql'), $t, PREG_SET_ORDER);
foreach ($t as $x) $sql[$x[1]] = array_map(static fn(string $s): string => explode(' ', $s)[0], preg_split('/, (?=[a-z])/', $x[2]) ?: []);
check(count($sql) === count(array_unique(array_column($z['tabellen'], 'tabelle'))), 'jede Tabelle der Demo ist zugeordnet');
foreach ($z['tabellen'] as $name => $x) {
    $spalten = $sql[$x['tabelle']] ?? [];
    check(array_diff([...array_values($x['spalten']), ...array_keys($x['nur'] ?? [])], $spalten) === [], "Spalten von $name");
    check($x['aufbau'] === hash('sha256', implode(',', $spalten)), "Prüfwert von $name");
}
foreach ([
    'Befehl' => static function (array &$x): void { $x['befehl'] = 'x'; },
    'Abfrage als Tabelle' => static function (array &$x): void { $x['tabellen']['tag']['tabelle'] = 'a; drop table b'; },
    'unbekannte Lieferung' => static function (array &$x): void { $x['erlaubt'][] = 'alles'; },
    'nichts erlaubt' => static function (array &$x): void { $x['erlaubt'] = []; },
    'freie Bemerkung' => static function (array &$x): void { $x['tabellen']['telefon']['spalten']['bemerkung'] = 'anmerkung'; },
    'unbekannte Tabelle' => static function (array &$x): void { $x['tabellen']['kartei'] = $x['tabellen']['tag']; },
    'Ordner mit ..' => static function (array &$x): void { $x['sicherung']['ordner'] = '/srv/../etc'; },
    'Werkzeug ohne vollen Pfad' => static function (array &$x): void { $x['sicherung']['werkzeug'] = 'lesen'; },
    'Muster trifft alles' => static function (array &$x): void { $x['sicherung']['muster'] = '*.*'; },
    'unbekannte Bedeutung' => static function (array &$x): void { $x['werte']['fall.klasse']['1'] = 'selektiv'; },
    'ohne Prüfwert' => static function (array &$x): void { unset($x['tabellen']['tag']['aufbau']); },
] as $was => $tun) {
    $x = $z; $tun($x);
    scheitert(static fn() => Schema::pruefen($schema, $obj((string)json_encode($x))), $was);
}
$x = $z; unset($x['tabellen']['patient'], $x['tabellen']['schein']); foreach (array_keys($x['tabellen']) as $t) if (preg_match('/^(patient_|telefon|email|teil|karte|termin|video|diag|dmp|hzvkasse|hzvregel|pin|privatrechnung|zahlung)/', $t)) unset($x['tabellen'][$t]);
Schema::pruefen($schema, $obj((string)json_encode($x)));       // Altersgruppen, Scheinart und alles für die anderen Lieferungen sind freiwillig
echo "OK Format der Summen und der Hinweise je Patient\n";
