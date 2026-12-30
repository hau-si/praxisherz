<?php
// Erfundene Beispieldaten für die Vorschau des Moduls Personal (Aufruf über init.php oder einzeln): Akten, Vertragsstände, Fortbildungen, Gespräche, Fristen.
$root = dirname(__DIR__, 2);
$ziel = rtrim(getenv('VORSCHAU_DATEN') ?: '/tmp/modul-vorschau', '/');
foreach (['personal', 'schluessel', 'verbindungen'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/schluessel/personal.key")) file_put_contents("$ziel/schluessel/personal.key", bin2hex(random_bytes(32)));
require_once $root . '/modules/personal/src/bootstrap.php';
require_once $root . '/core/php/modul/Praxisherz.php';
PraxisherzPersonal\Speicher::$data = "$ziel/personal";
if (PraxisherzPersonal\Personal::liste(null)) return;
$k = new PraxisherzModul('personal', ['PRAXISHERZ_BENUTZER' => 'anna'], "$ziel/verbindungen", "$ziel/schluessel");
PraxisherzPersonal\Gespraeche::$zu = static fn(string $t): string => $k->verschluesseln($t, 'gespraech');
PraxisherzPersonal\Gespraeche::$auf = static fn(string $t): string => $k->entschluesseln($t, 'gespraech');
$p = 'PraxisherzPersonal\Personal';
$wer = ['login' => 'anna', 'name' => 'Dr. med. Erika Beispiel'];
$logins = ['anna', 'ben', 'carla', 'dana', 'emil'];
$t = static fn(string $wann): string => date('Y-m-d', strtotime($wann));
$carla = $p::speichern(0, ['vorname' => 'Carla', 'nachname' => 'Muster', 'art' => 'mfa', 'login' => 'carla', 'beruf' => 'MFA, NäPA', 'personalnr' => '003', 'geburt' => '1988-04-12', 'eintritt' => '2016-09-01',
    'berufsjahre_ab' => date('Y-m-01', strtotime('-12 years +2 months')), 'strasse' => 'Musterweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '01234 000001', 'email' => 'carla@example.org', 'notfall' => 'Max Mustermann (Partner), 01234 000009'], $logins, $wer);
$ben = $p::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'ben', 'beruf' => 'MFA', 'personalnr' => '005', 'geburt' => '1995-11-03', 'eintritt' => $t('-5 months'),
    'probezeit_bis' => $t('+24 days'), 'berufsjahre_ab' => '2019-02-01', 'email' => 'ben@example.org'], $logins, $wer);
$dana = $p::speichern(0, ['vorname' => 'Dana', 'nachname' => 'Beispiel', 'art' => 'mfa', 'login' => 'dana', 'beruf' => 'MFA, Praxismanagerin', 'personalnr' => '001', 'geburt' => '1975-02-20', 'eintritt' => '2006-04-01',
    'berufsjahre_ab' => '1996-08-01'], $logins, $wer);
$emil = $p::speichern(0, ['vorname' => 'Emil', 'nachname' => 'Muster', 'art' => 'azubi', 'login' => 'emil', 'beruf' => 'Auszubildender MFA', 'personalnr' => '006', 'geburt' => '2007-06-30', 'eintritt' => date('Y-08-01', strtotime('-16 months')),
    'befristet_bis' => date('Y-07-31', strtotime('+20 months'))], $logins, $wer);
$frieda = $p::speichern(0, ['vorname' => 'Frieda', 'nachname' => 'Probe', 'art' => 'sonst', 'beruf' => 'Reinigung', 'eintritt' => '2022-01-01'], $logins, $wer);
$greta = $p::speichern(0, ['vorname' => 'Greta', 'nachname' => 'Vorlage', 'art' => 'mfa', 'beruf' => 'MFA', 'personalnr' => '007', 'geburt' => '1991-09-14', 'eintritt' => '2023-03-01', 'berufsjahre_ab' => '2014-08-01'], $logins, $wer);
$weg = $p::speichern(0, ['vorname' => 'Gerda', 'nachname' => 'Test', 'art' => 'mfa', 'eintritt' => '2015-01-01', 'austritt' => $t('-8 months'), 'berufsjahre_ab' => '2005-08-01'], $logins, $wer);
$v = static fn(int $ma, array $d) => $p::vertragSpeichern($ma, 0, $d + ['tage' => '5', 'urlaub' => '29', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $wer);
$v($carla, ['ab' => '2016-09-01', 'stunden' => '20', 'tage' => '3', 'urlaub' => '18', 'gruppe' => '2']);
$v($carla, ['ab' => '2021-01-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '29', 'urlaub_voll' => '1', 'urlaub_extra' => '1', 'urlaub_extra_text' => 'Betriebszugehörigkeit', 'gruppe' => '3', 'notiz' => 'Aufstockung, NäPA abgeschlossen']);
$v($carla, ['ab' => $t('first day of +3 months'), 'stunden' => '25', 'tage' => '4', 'urlaub' => '24', 'gruppe' => '3', 'notiz' => 'auf eigenen Wunsch']);
$v($ben, ['ab' => $t('-5 months'), 'stunden' => '38,5', 'gruppe' => '2']);
$v($dana, ['ab' => '2018-01-01', 'stunden' => '38,5', 'urlaub' => '31', 'gruppe' => '5', 'zulage' => '150']);
$v($emil, ['ab' => date('Y-08-01', strtotime('-16 months')), 'stunden' => '38,5', 'modus' => 'azubi']);
$v($frieda, ['ab' => '2022-01-01', 'stunden' => '8', 'tage' => '2', 'urlaub' => '8', 'modus' => 'frei', 'gehalt' => '520', 'sonder' => 'keine', 'minijob' => '1']);
$v($greta, ['ab' => '2023-03-01', 'stunden' => '20', 'tage' => '4', 'urlaub' => '23', 'gruppe' => '1']);
$v($weg, ['ab' => '2015-01-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '24', 'gruppe' => '2']);
$art = [];
foreach (PraxisherzPersonal\Nachweise::arten() as $a) $art[$a['name']] = (int)$a['id'];
$finde = static function (string $teil) use ($art): int { foreach ($art as $n => $id) if (str_contains($n, $teil)) return $id; return 0; };
$n = static function (int $ma, string $teil, string $wann, array $mehr = []) use ($finde, $wer, $t): void {
    if (($id = $finde($teil)) > 0) PraxisherzPersonal\Nachweise::eintragen($ma, ['art' => (string)$id, 'datum' => $t($wann)] + $mehr, $wer);
};
$n($carla, 'NäPA', '-34 months', ['stunden' => '16', 'anbieter' => 'Akademie Beispiel', 'kosten' => '240']);
$n($dana, 'Strahlenschutz', '-62 months', ['stunden' => '8', 'anbieter' => 'Akademie Beispiel', 'kosten' => '180']);
$pflicht = array_values(array_filter(PraxisherzPersonal\Nachweise::arten(), fn($a) => (int)$a['alle'] === 1));
foreach ([$carla => '-5 months', $dana => '-11 months -20 days', $emil => '-3 months', $frieda => '-7 months'] as $ma => $wann) {
    foreach ($pflicht as $a) PraxisherzPersonal\Nachweise::eintragen($ma, ['art' => (string)$a['id'], 'datum' => $t($wann)], $wer);
}
foreach (array_slice($pflicht, 0, 3) as $a) PraxisherzPersonal\Nachweise::eintragen($ben, ['art' => (string)$a['id'], 'datum' => $t('-4 months')], $wer);
PraxisherzPersonal\Gespraeche::speichern($carla, 0, ['datum' => $t('-11 months'), 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel', 'inhalt' => "Zufrieden mit dem Wechsel an den Empfang.\nWünscht sich mehr Zeit für Hausbesuche.",
    'ziele' => "Hausbesuche an zwei Nachmittagen\nAuffrischung NäPA anmelden", 'naechstes' => $t('+18 days')], $wer);
PraxisherzPersonal\Gespraeche::speichern($dana, 0, ['datum' => $t('-4 months'), 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel', 'inhalt' => 'Übergabe der Dienstplanung besprochen.', 'ziele' => 'Dienstplan ab Januar', 'naechstes' => $t('+8 months')], $wer);
PraxisherzPersonal\Fristen::anlegen($emil, ['titel' => 'Berufsschulzeugnis vorlegen', 'datum' => $t('+9 days')], $wer);
PraxisherzPersonal\Fristen::anlegen($ben, ['titel' => 'Führungszeugnis nachreichen', 'datum' => $t('-3 days')], $wer);
PraxisherzPersonal\Dokumente::speichern($carla, 'vertrag', 'Arbeitsvertrag.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", $wer);
PraxisherzPersonal\Dokumente::speichern($carla, 'zertifikat', 'Zertifikat NäPA.pdf', "%PDF-1.4\n1 0 obj<</A 1>>endobj\ntrailer<<>>\n%%EOF\n", $wer);

// Zeiterfassung: die letzten Wochen (direkt in die Datenbank, damit es wie gestempelt aussieht), heute Carla anwesend, Dana in der Pause, bei Ben fehlt die Abmeldung von gestern.
$pdo = PraxisherzPersonal\Speicher::pdo();
$ein = $pdo->prepare('INSERT INTO zeiten (mitarbeiter, tag, kommt, geht, kommt_roh, geht_roh, quelle, quelle_geht, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$pau = $pdo->prepare('INSERT INTO pausen (zeit, von, bis) VALUES (?, ?, ?)');
$z = static function (int $ma, string $tag, string $von, string $bis, array $pausen = [], string $quelle = 'klick') use ($pdo, $ein, $pau): int {
    $a = strtotime("$tag $von");
    $b = $bis === '' ? 0 : strtotime("$tag $bis");
    $ein->execute([$ma, $tag, $a, $b, $a, $b, $quelle, $b > 0 ? 'klick' : '', $a]);
    $id = (int)$pdo->lastInsertId();
    foreach ($pausen as [$x, $y]) $pau->execute([$id, strtotime("$tag $x"), $y === '' ? 0 : strtotime("$tag $y")]);
    return $id;
};
$heute = date('Y-m-d');
for ($i = 24; $i >= 1; $i--) {
    $tag = date('Y-m-d', strtotime("-$i days 12:00"));
    $wt = (int)date('N', strtotime("$tag 12:00"));
    if ($wt > 5) continue;
    $min = static fn(int $basis) => sprintf('%02d', ($basis + $i * 7) % 12);
    if ($wt <= 4) {
        if ($i === 6) $z($carla, $tag, '07:50', '16:20');                                   // ohne gestempelte Pause: wird ergänzt
        elseif ($wt === 2) { $z($carla, $tag, '07:5' . ($i % 5), '12:3' . ($i % 4)); $z($carla, $tag, '14:00', '18:0' . ($i % 6), [], 'anmeldung'); }
        else $z($carla, $tag, '07:5' . ($i % 5), '15:4' . ($i % 7), [['12:00', '12:3' . ($i % 3)]], 'anmeldung');
    }
    if ($i > 1) $z($ben, $tag, '08:' . $min(0), '16:5' . ($i % 6), [['12:30', '13:0' . ($i % 5)]]);
    $z($dana, $tag, '07:2' . ($i % 8), $wt === 5 ? '13:1' . ($i % 4) : '16:4' . ($i % 9), $wt === 5 ? [] : [['12:15', '13:00']]);
    if ($wt !== 3) $z($emil, $tag, '08:00', '16:30', [['12:00', '12:45']]);
}
$gestern = date('Y-m-d', strtotime('-1 day 12:00'));
$z($ben, $gestern, '08:02', '');
$z($carla, $heute, '07:52', '', [['09:30', '09:45']], 'anmeldung');
$z($dana, $heute, '07:24', '', [['11:25', '']]);
// Eine Korrektur mit Grund (steht im Protokoll)
$alt = (int)$pdo->query("SELECT id FROM zeiten WHERE mitarbeiter = $carla AND geht > 0 ORDER BY kommt DESC LIMIT 1 OFFSET 2")->fetchColumn();
if ($alt > 0) {
    PraxisherzPersonal\Zeiten::$jetzt = strtotime("$heute 11:40");
    $e = PraxisherzPersonal\Zeiten::eintrag($alt);
    // an kurzen Tagen (Pause läge außerhalb der Arbeitszeit) entfällt das Beispiel
    try { PraxisherzPersonal\Zeiten::aendern($alt, ['kommt' => date('H:i', $e['kommt']), 'geht' => date('H:i', $e['geht'] + 1500), 'pausen' => '12:00-12:30', 'grund' => 'Abmeldung zu früh gestempelt, noch Blutentnahme'], ['login' => 'carla', 'name' => 'Carla Muster'], false, $carla); } catch (InvalidArgumentException $x) { }
    // … und eine, die noch auf die Freigabe wartet
    $alt2 = (int)$pdo->query("SELECT id FROM zeiten WHERE mitarbeiter = $carla AND geht > 0 ORDER BY kommt DESC LIMIT 1 OFFSET 1")->fetchColumn();
    if ($alt2 > 0) {
        $e = PraxisherzPersonal\Zeiten::eintrag($alt2);
        try { PraxisherzPersonal\Zeiten::beantragen('aendern', $alt2, ['kommt' => date('H:i', $e['kommt'] - 900), 'geht' => date('H:i', $e['geht']), 'grund' => 'Früher da, Stempeln vergessen'], ['login' => 'carla', 'name' => 'Carla Muster'], $carla); } catch (InvalidArgumentException) { /* Tag außerhalb des erlaubten Zeitraums */ }
    }
    PraxisherzPersonal\Zeiten::$jetzt = null;
}


// Urlaub, Abwesenheiten und Stundenkonto: Feiertage und Schließtage direkt (sonst kommen sie aus Praxis → Öffnungszeiten), ein offener Antrag, Buchungen.
$u = 'PraxisherzPersonal\Urlaub';
$jahr = (int)date('Y');
$tage = $pdo->prepare('INSERT OR REPLACE INTO praxistage (datum, art, name) VALUES (?, ?, ?)');
foreach ([[($jahr) . '-12-25', 'feiertag', '1. Weihnachtstag'], [$jahr . '-12-26', 'feiertag', '2. Weihnachtstag'], [($jahr + 1) . '-01-01', 'feiertag', 'Neujahr'], [($jahr + 1) . '-01-06', 'feiertag', 'Heilige Drei Könige']] as $x) $tage->execute($x);
for ($d = 27; $d <= 31; $d++) $tage->execute(["$jahr-12-$d", 'zu', 'Praxisurlaub']);
$mo = static fn(int $wochen, int $tag = 0): string => date('Y-m-d', strtotime('monday this week 12:00 +' . ($wochen * 7 + $tag) . ' days'));
PraxisherzPersonal\Speicher::einstellen('urlaub_start', (string)$jahr);
PraxisherzPersonal\Speicher::einstellen('urlaub_mindest', '4');
PraxisherzPersonal\Speicher::einstellen('konto_ab', date('Y-m-d', strtotime('-24 days 12:00')));
$u::jahrSpeichern($carla, $jahr, ['uebertrag' => '3', 'zusatz' => '', 'notiz' => ''], $wer);
$u::jahrSpeichern($dana, $jahr, ['uebertrag' => '5,5', 'zusatz' => '', 'notiz' => ''], $wer);
$mm = static fn(int $id) => $p::mitarbeiter($id);
$u::beantragen($mm($carla), ['art' => 'urlaub', 'von' => date('Y-m-d', strtotime('-5 months')), 'bis' => date('Y-m-d', strtotime('-5 months +11 days'))], $wer, true);
$u::beantragen($mm($carla), ['art' => 'urlaub', 'von' => $mo(1), 'bis' => $mo(1, 4)], $wer, true);
$u::beantragen($mm($dana), ['art' => 'urlaub', 'von' => $mo(1, 2), 'bis' => $mo(2, 4)], $wer, true);
$u::beantragen($mm($emil), ['art' => 'schule', 'von' => $mo(0, 2), 'bis' => $mo(0, 2)], $wer, true);
$u::beantragen($mm($emil), ['art' => 'schule', 'von' => $mo(1, 2), 'bis' => $mo(1, 2)], $wer, true);
$u::beantragen($mm($frieda), ['art' => 'krank', 'von' => $mo(0, 3), 'bis' => $mo(0, 4)], $wer, true);
$u::beantragen($mm($dana), ['art' => 'fortbildung', 'von' => $mo(0, 4), 'bis' => $mo(0, 4)], $wer, true);
PraxisherzPersonal\Zeiten::$jetzt = strtotime(date('Y-m-d', strtotime('monday this week 12:00 -3 days')) . ' 10:00');
$u::beantragen($mm($ben), ['art' => 'urlaub', 'von' => $mo(1, 3), 'bis' => $mo(1, 4), 'notiz' => 'Umzug'], ['login' => 'ben', 'name' => 'Ben Beispiel'], false);
$u::beantragen($mm($carla), ['art' => 'urlaub', 'von' => $mo(5), 'halb' => 'nm'], ['login' => 'carla', 'name' => 'Carla Muster'], false);
PraxisherzPersonal\Zeiten::$jetzt = null;
PraxisherzPersonal\Konto::buchen($carla, ['datum' => date('Y-m-d', strtotime('-24 days')), 'stunden' => '14:30', 'grund' => 'Startwert'], $wer);
PraxisherzPersonal\Konto::buchen($dana, ['datum' => date('Y-m-d', strtotime('-24 days')), 'stunden' => '32', 'grund' => 'Startwert'], $wer);
PraxisherzPersonal\Konto::buchen($dana, ['datum' => date('Y-m-d', strtotime('-3 days')), 'stunden' => '-10', 'grund' => 'Auszahlung mit dem Gehalt'], $wer);

// ---- Dienstplan: Arbeitsplätze (wie aus dem Modul Aufgaben), Schichten, diese Woche veröffentlicht, nächste als Entwurf, ein Tauschwunsch ----
$dn = PraxisherzPersonal\Dienst::class;
if (!is_dir("$ziel/austausch/personal_tasks")) mkdir("$ziel/austausch/personal_tasks", 0755, true);
$dn::$austausch = "$ziel/austausch/personal_tasks";
file_put_contents($dn::$austausch . '/plaetze.json', json_encode(['format' => 1, 'plaetze' => [['id' => 1, 'name' => 'Anmeldung', 'farbe' => 12], ['id' => 2, 'name' => 'Labor', 'farbe' => 6], ['id' => 3, 'name' => 'Assistenz'], ['id' => 4, 'name' => 'Telefon']]]));
$dn::vergessen();
$frueh = $dn::schichtSpeichern(0, ['name' => 'Früh', 'von' => '7:30', 'bis' => '13:00', 'pause' => '15']);
$dn::schichtSpeichern(0, ['name' => 'Spät', 'von' => '15:00', 'bis' => '18:00']);
// Ganzer Tag mit Mittagspause: vormittags Anmeldung, danach Labor (Pause mit Uhrzeit, Arbeitsplatz je Block)
$dn::schichtSpeichern(0, ['name' => 'Ganztags', 'von' => '7:30', 'bis' => '16:30', 'p1von' => '12:00', 'p1bis' => '13:00', 'platz' => '1', 'w1um' => '13:00', 'w1platz' => '2']);
$dn::schichtSpeichern(0, ['name' => 'Telefon', 'von' => '8:00', 'bis' => '12:00']);
PraxisherzPersonal\Zeiten::$jetzt = strtotime(date('Y-m-d', strtotime('monday this week 12:00 -3 days')) . ' 10:00');
$wochenplan = [
    [$dana, [[0, '7:30', '16:30', 1, ['p1von' => '12:00', 'p1bis' => '13:00', 'w1um' => '13:00', 'w1platz' => '2']], [1, '7:30', '13:00', 1], [1, '15:00', '18:00', 1], [2, '7:30', '12:00', 2], [3, '7:30', '13:00', 1], [3, '15:00', '18:00', 1]]],
    [$carla, [[0, '7:30', '13:00', 2], [1, '7:30', '17:30', 3, ['p1von' => '12:30', 'p1bis' => '13:15', 'p2von' => '15:30', 'p2bis' => '15:45', 'w1um' => '13:15', 'w1platz' => '4']], [3, '7:30', '13:00', 2], [4, '7:30', '13:00', 3]]],
    [$ben, [[0, '8:00', '18:00', 3, ['p1von' => '13:00', 'p1bis' => '14:30']], [1, '7:30', '13:00', 2], [2, '8:00', '12:00', 3], [3, '8:00', '12:00', 4], [4, '7:30', '13:00', 1]]],
    [$greta, [[0, '15:00', '18:00', 1], [3, '15:00', '18:00', 4], [4, '7:30', '12:00', 4]]],
    [$emil, [[0, '8:00', '13:00', 4], [1, '8:00', '12:00', 4], [3, '8:00', '13:00', 3], [3, '15:00', '18:00', 3], [4, '7:30', '13:00', 2]]],
];
foreach ([0, 1] as $woche) foreach ($wochenplan as [$wen, $zeilen]) foreach ($zeilen as $z) {
    [$tag, $von, $bis, $platz] = $z;
    try { $dn::speichern(0, $mm($wen), ($z[4] ?? []) + ['datum' => $mo($woche, $tag), 'von' => $von, 'bis' => $bis, 'platz' => (string)$platz, 'pause' => $von === '7:30' && $bis === '13:00' ? '15' : '']); } catch (InvalidArgumentException) { /* Urlaub, Berufsschule: kein Dienst */ }
}
// Folgewoche (Entwurf): ein später Dienst vor einem frühen, damit die Prüfung der Ruhezeit etwas zeigt
foreach ([[0, '16:00', '22:00']] as [$tag, $von, $bis]) {
    try { $dn::speichern(0, $mm($emil), ['datum' => $mo(1, $tag), 'von' => $von, 'bis' => $bis, 'platz' => '4']); } catch (InvalidArgumentException) { /* Feiertag, abwesend */ }
}
$dn::veroeffentlichen($mo(0), $wer);
$dn::standardSetzen($dn::vorlageSpeichern($mo(0), 0, 'Normal'));
// Zweite Musterwoche „Unterbesetzt“ (eine Person weniger): in einer fernen Woche zusammenstellen, merken, wieder leeren
$fern = [];
foreach ($wochenplan as [$wen, $zeilen]) if ($wen !== $emil) foreach ($zeilen as [$tag, $von, $bis, $platz]) {
    try { $fern[] = [$dn::speichern(0, $mm($wen), ['datum' => $mo(8, $tag), 'von' => $von, 'bis' => $bis, 'platz' => (string)$platz]), $wen]; } catch (InvalidArgumentException) { /* Feiertag */ }
}
if ($fern) { $dn::vorlageSpeichern($mo(8), 0, 'Unterbesetzt'); foreach ($fern as [$did]) $dn::loeschen($did); }
$letzter = (int)PraxisherzPersonal\Speicher::pdo()->query('SELECT id FROM dienste WHERE mitarbeiter = ' . (int)$ben . " AND datum = '" . $mo(0, 4) . "'")->fetchColumn();
if ($letzter > 0 && $mo(0, 4) > date('Y-m-d')) $dn::anbieten($letzter, $mm($ben), 'Handwerker kommt');
// Die nächste volle Woche ohne Feiertag: veröffentlicht nach dem Muster, dann fällt Dana drei Tage aus – ihre Dienste stehen als Lücken über dem Plan
for ($w = 2; $w < 8; $w++) {
    if (array_filter(range(0, 4), static fn(int $i): bool => $dn::geschlossen($mo($w, $i)) !== '' || $dn::abwesend($dana, $mo($w, $i)))) continue;
    $dn::vorlageAnwenden($mo($w), (int)$dn::vorlagen()[0]['id']);
    // … was durch Feiertage dieser Woche im Muster fehlt, von Hand
    foreach ($wochenplan as [$wen, $zeilen]) foreach ($zeilen as $z) {
        [$tag, $von, $bis, $platz] = $z;
        try { $dn::speichern(0, $mm($wen), ($z[4] ?? []) + ['datum' => $mo($w, $tag), 'von' => $von, 'bis' => $bis, 'platz' => (string)$platz, 'pause' => $von === '7:30' && $bis === '13:00' ? '15' : '']); } catch (InvalidArgumentException) { /* steht schon im Muster */ }
    }
    $dn::veroeffentlichen($mo($w), $wer);
    $weg = $u::beantragen($mm($dana), ['art' => 'krank', 'von' => $mo($w, 1), 'bis' => $mo($w, 3)], $wer, true);
    $dn::abwesenheit($dana, $mo($w, 1), $mo($w, 3), $weg);
    break;
}
PraxisherzPersonal\Zeiten::$jetzt = null;

// Lehrpraxis: erfundene Praktikantinnen und Praktikanten (Blockpraktikum 2 × 1 Woche, Famulatur, PJ, eine Anfrage, eine Sperre, Archiv)
$lp = 'PraxisherzPersonal\Lehrpraxis';
$tagIn = static fn(int $wochen, int $tag = 0): string => date('Y-m-d', strtotime('monday this week 12:00 +' . $wochen . ' weeks +' . $tag . ' days'));
$lehr = static function (array $p, array $zeiten, string $status = 'geplant') use ($lp, $wer, $tagIn): int {
    $id = $lp::personSpeichern(0, $p, $wer);
    foreach ($zeiten as [$von, $bis]) { try { $lp::zeitraumSpeichern(0, $id, $tagIn($von), $tagIn($bis, 4), $status); } catch (InvalidArgumentException) { /* Praxisurlaub oder belegt */ } }
    return $id;
};
$lehrMia = $lehr(['vorname' => 'Mia', 'nachname' => 'Beispiel', 'art' => 'block', 'uni' => 'Universität Beispielstadt', 'telefon' => '0151 00000000', 'email' => 'mia@example.org'], [[2, 2], [9, 9]]);
$lehr(['vorname' => 'Jonas', 'nachname' => 'Muster', 'art' => 'famulatur', 'uni' => 'Universität Musterhausen', 'email' => 'jonas@example.org'], [[4, 7]]);
$lehr(['vorname' => 'Emil', 'nachname' => 'Vorlage', 'art' => 'pj', 'uni' => 'Universität Beispielstadt'], [[20, 32]]);
$lehr(['vorname' => 'Nora', 'nachname' => 'Test', 'art' => 'block', 'uni' => 'Universität Beispielstadt', 'email' => 'nora@example.org'], [[12, 12]], 'anfrage');
try { $lp::sperreSpeichern($tagIn(14), $tagIn(15, 4), 'Umbau'); } catch (InvalidArgumentException) { /* schon da */ }
$lp::dokumentSpeichern($lehrMia, 'datenschutz', 'Erklärung Datenschutz und Schweigepflicht.pdf', "%PDF-1.4\n% erfundenes Beispiel\n%%EOF", $wer);
$alt = $lp::personSpeichern(0, ['vorname' => 'Ida', 'nachname' => 'Fertig', 'art' => 'block', 'uni' => 'Universität Beispielstadt', 'telefon' => '0151 00000001', 'email' => 'ida@example.org'], $wer);
PraxisherzPersonal\Speicher::pdo()->prepare("INSERT INTO lehr_zeiten (person, von, bis, status) VALUES (?, ?, ?, 'geleistet')")->execute([$alt, $tagIn(-10), $tagIn(-10, 4)]);
$lp::archivieren($alt, true);

// Stellen und Bewerbungen: zwei Stellen, drei laufende Bewerbungen in verschiedenen Schritten, eine Absage (alles erfunden)
$bw = 'PraxisherzPersonal\Bewerbungen';
$s1 = $bw::stelleSpeichern(0, $bw::VORLAGEN['mfa'] + ['stunden' => '20–38 Stunden', 'kontakt' => 'Dr. med. Erika Beispiel', 'online' => 1]);
$bw::$austausch = "$ziel/austausch/homepage_personal";
@mkdir($bw::$austausch . '/bewerbung', 0700, true);
$s2 = $bw::stelleSpeichern(0, $bw::VORLAGEN['azubi'] + ['beginn' => (date('Y') + 1) . '-09-01']);
$b1 = $bw::anlegen(['stelle' => $s1, 'vorname' => 'Lea', 'nachname' => 'Muster', 'email' => 'lea@example.org', 'telefon' => '0151 00000002', 'nachricht' => "Guten Tag,\nich bin seit acht Jahren MFA und suche eine neue Herausforderung."], $wer, 'homepage');
$bw::dateiSpeichern($b1, 'Lebenslauf', "%PDF-1.4\n% erfundenes Beispiel\n%%EOF");
$b2 = $bw::anlegen(['stelle' => $s1, 'vorname' => 'Tom', 'nachname' => 'Beispiel', 'email' => 'tom@example.org'], $wer, 'email');
$bw::schritt($b2, 'gespraech', ['termin' => date('Y-m-d', strtotime('+3 days')) . 'T14:30'], $wer, null);
$bw::notiz($b2, 'Freundlich, viel Erfahrung im Labor.', 4, $wer);
$b3 = $bw::anlegen(['stelle' => $s2, 'vorname' => 'Ella', 'nachname' => 'Test', 'email' => 'ella@example.org'], $wer, 'post');
$bw::schritt($b3, 'eingang', [], $wer, null);
$b4 = $bw::anlegen(['stelle' => $s1, 'vorname' => 'Kai', 'nachname' => 'Vorlage'], $wer, 'hand');
$bw::schritt($b4, 'absage', [], $wer, null);

// Homepage: Lehrplätze eingeschaltet, eine Famulatur-Bewerbung mit Zielen, eine eigene Vorlage und zwei auffällige Bewerbungen (Verdacht)
$bw::fertigeStellen();   // Weiterbildung und Facharzt, anfangs aus
$lp::platzAn('block', true);
$lp::platzAn('famulatur', true);
PraxisherzPersonal\Textvorlagen::behalten('lehre', 'Famulatur Sommer', ['text' => 'Sie begleiten die Sprechstunde, untersuchen selbst und fahren mit zu Hausbesuchen.', 'knopf' => 'Bewerbung schicken']);
$frei = $lp::freieWochen();
foreach ([['a1a1a1a1a1a1a1a1', ['platz' => 'famulatur', 'vorname' => 'Lena', 'nachname' => 'Beispiel', 'email' => 'lena@example.org', 'telefon' => '0170 0000000', 'uni' => 'Universität Musterstadt', 'semester' => '7',
        'adresse' => "Beispielweg 1\n12345 Musterstadt", 'famulatur' => 2, 'ziele' => 'Ich möchte sicherer im Ultraschall des Abdomens werden und eigene Gespräche führen.', 'wochen' => array_slice($frei, 9, 4), 'nachricht' => 'Ich freue mich auf Ihre Rückmeldung.']],
    ['b2b2b2b2b2b2b2b2', ['platz' => 'block', 'vorname' => 'Max', 'nachname' => 'Angebot', 'email' => 'max@example.org', 'telefon' => '0170 0000001', 'uni' => '–', 'nachricht' => 'Mehr Besucher für Ihre Seite: www.example.org']],
    ['c3c3c3c3c3c3c3c3', ['platz' => '', 'stelle' => $s1, 'vorname' => 'Eva', 'nachname' => 'Werbung', 'email' => 'eva@example.org', 'nachricht' => 'Wir bringen Sie mit SEO auf die erste Seite.']],
    ['d4d4d4d4d4d4d4d4', ['platz' => '', 'stelle' => (int)$bw::stellen()[array_search('wba', array_column($bw::stellen(), 'art'), true)]['id'], 'vorname' => 'Jana', 'nachname' => 'Beispiel', 'email' => 'jana@example.org', 'telefon' => '0170 0000002',
        'fach' => 'Allgemeinmedizin', 'monate' => 24, 'ab' => 'ab 01.10.' . (date('Y') + 1), 'umfang' => 'teil', 'ziele' => 'Sonographie und Hausbesuche', 'nachricht' => 'Ich suche eine Praxis für meinen letzten Abschnitt der Weiterbildung.']]] as [$kennung, $d]) {
    file_put_contents($bw::$austausch . "/bewerbung/$kennung.json", json_encode(['format' => 1, 'kennung' => $kennung] + $d));
}
$bw::einsammeln();

// Ausbildungsweg: Plan übernommen, Emil im zweiten Jahr mit unterschiedlichem Stand; Anträge von Carla und Ben
$ab = PraxisherzPersonal\Ausbildung::class;
$ab::uebernehmen();
foreach ($ab::plan() as $i => $b) foreach ($b['k'] as $j => $kk) {
    $bis = [4, $j < 3 ? 4 : 2, 4, 3 - $j % 3, max(0, 3 - $j), 2 - $j % 2, 0][$i] ?? 0;
    for ($s = 0; $s < $bis; $s++) { PraxisherzPersonal\Zeiten::$jetzt = strtotime('-' . (60 - $s * 12 - $j) . ' days'); $ab::abzeichnen($emil, $kk['id'], $s, ['login' => 'dana', 'name' => 'Dana Beispiel']); }
}
PraxisherzPersonal\Zeiten::$jetzt = null;
PraxisherzPersonal\Gespraeche::speichern($emil, 0, ['datum' => $t('-4 months'), 'art' => 'ausbildung', 'mit' => 'Dana Beispiel', 'inhalt' => 'Berichtsheft geführt.', 'ziele' => 'Labor festigen', 'naechstes' => $t('+16 days')], $wer);
$an = PraxisherzPersonal\Antraege::class;
$antrag = static function (int $ma, array $d) use ($an): void { $an::stellen(PraxisherzPersonal\Personal::mitarbeiter($ma), $d + ['marke' => bin2hex(random_bytes(16))]); };
$antrag($carla, ['art' => 'kleidung', 'was' => '2 Kasacks, Größe M']);
$an::entscheiden((int)$an::alle(true)[0]['id'], true, 'Bitte selbst bestellen.', $wer);
$antrag($carla, ['art' => 'arzt', 'datum' => $t('+6 days'), 'von' => '08:00', 'bis' => '09:30']);
$antrag($ben, ['art' => 'fahrt', 'datum' => $t('-3 days'), 'was' => 'Kurs in Musterstadt, hin und zurück', 'km' => '42']);

// Verbandbuch: drei erfundene Einträge für Carla (einer von heute mit offenen Schritten), einer für Ben; Schritte beim Nadelstich wie eine Praxis sie festlegen könnte
$vb = PraxisherzPersonal\Verbandbuch::class;
$vb::$zu = static fn(string $t): string => $k->verschluesseln($t, 'verbandbuch');
$vb::$auf = static fn(string $t): string => $k->entschluesseln($t, 'verbandbuch');
$vb::schritteSpeichern('nadel', ['text' => ['Praxisleitung informiert', 'Durchgangsarzt oder Betriebsarzt angerufen', 'Blut abgenommen', 'Der Berufsgenossenschaft gemeldet', '1. Nachkontrolle', '2. Nachkontrolle'],
    'nummer' => ['', '01234 000020'], 'tag' => ['', '', '', '', '1', '1']]);
$carlaW = ['login' => 'carla', 'name' => 'Carla Muster'];
$vbNeu = static function (string $wann, string $art, int $wem, string $ort, string $hergang, string $verletzung, string $hilfe, array $schritte) use ($vb, $carlaW, $dana): int {
    $z = strtotime($wann);
    PraxisherzPersonal\Zeiten::$jetzt = $z + 480;
    return $vb::eintragen(['art' => $art, 'marke' => bin2hex(random_bytes(16)), 'wem' => "ma:$wem", 'tag' => date('Y-m-d', $z), 'um' => date('H:i', $z), 'hilfe_um' => date('H:i', $z + 300), 'ort' => $ort, 'hergang' => $hergang, 'verletzung' => $verletzung, 'hilfe' => $hilfe,
        'helfer' => "ma:$dana", 'zeugen' => 'Dr. med. Erika Beispiel', 'liste' => [$art => $vb::listenMarke($art)], 's' => [$art => array_fill_keys($schritte, '1')]], $vb::personen([]), $carlaW);
};
$vbNeu('-33 months 14:20', 'sturz', $carla, 'Kellertreppe', 'Auf der nassen Stufe ausgerutscht.', 'Prellung am rechten Knie', 'Gekühlt', [0, 1, 2, 3]);
$vbNeu('-3 months 12:05', 'schnitt', $carla, 'Küche', 'Beim Aufschneiden eines Kuchens abgerutscht.', 'Schnitt am linken Daumen', 'Pflaster', [0, 1, 2, 3]);
$vbNeu('-5 weeks 09:10', 'anderes', $ben, 'Anmeldung', 'Finger in der Schublade eingeklemmt.', 'Quetschung am Ringfinger', 'Gekühlt', [0, 1, 2]);
$nadel = $vbNeu('today 10:50', 'nadel', $carla, 'Labor', 'Beim Entsorgen einer gebrauchten Kanüle in den Finger gestochen. Der Abwurfbehälter war voll.', 'Stich in den linken Zeigefinger', 'Wunde versorgt, Pflaster', [0]);
PraxisherzPersonal\Zeiten::$jetzt = strtotime('today 11:10');
$vb::abhaken($nadel, 1, true, $carlaW, false);
$vb::tagSetzen($nadel, 4, date('Y-m-d', strtotime('+20 days')), $carlaW, false);
$vb::nachtrag($nadel, 'Der volle Abwurfbehälter ist ausgetauscht.', ['login' => 'dana', 'name' => 'Dana Beispiel'], true);
PraxisherzPersonal\Zeiten::$jetzt = null;
