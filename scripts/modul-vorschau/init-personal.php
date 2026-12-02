<?php
// Erfundene Beispieldaten für die Vorschau des Moduls Personal (Aufruf über init.php oder einzeln): Akten, Vertragsstände, Fortbildungen, Gespräche, Fristen.
$root = dirname(__DIR__, 2);
$ziel = rtrim(getenv('VORSCHAU_DATEN') ?: '/tmp/modul-vorschau', '/');
foreach (['personal', 'schluessel', 'verbindungen'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/schluessel/personal.key")) file_put_contents("$ziel/schluessel/personal.key", bin2hex(random_bytes(32)));
require_once $root . '/modules/personal/src/bootstrap.php';
require_once $root . '/core/php/modul/Kienzle.php';
KienzlePersonal\Speicher::$data = "$ziel/personal";
if (KienzlePersonal\Personal::liste(null)) return;
$k = new KienzleModul('personal', ['KIENZLE_BENUTZER' => 'anna'], "$ziel/verbindungen", "$ziel/schluessel");
KienzlePersonal\Gespraeche::$zu = static fn(string $t): string => $k->verschluesseln($t, 'gespraech');
KienzlePersonal\Gespraeche::$auf = static fn(string $t): string => $k->entschluesseln($t, 'gespraech');
$p = 'KienzlePersonal\Personal';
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
$weg = $p::speichern(0, ['vorname' => 'Gerda', 'nachname' => 'Test', 'art' => 'mfa', 'eintritt' => '2015-01-01', 'austritt' => $t('-8 months'), 'berufsjahre_ab' => '2005-08-01'], $logins, $wer);
$v = static fn(int $ma, array $d) => $p::vertragSpeichern($ma, 0, $d + ['tage' => '5', 'urlaub' => '29', 'modus' => 'tarif', 'gruppe' => '1', 'sonder' => 'tarif'], $wer);
$v($carla, ['ab' => '2016-09-01', 'stunden' => '20', 'tage' => '3', 'urlaub' => '18', 'gruppe' => '2']);
$v($carla, ['ab' => '2021-01-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '24', 'gruppe' => '3', 'notiz' => 'Aufstockung, NäPA abgeschlossen']);
$v($carla, ['ab' => $t('first day of +3 months'), 'stunden' => '25', 'tage' => '4', 'urlaub' => '24', 'gruppe' => '3', 'notiz' => 'auf eigenen Wunsch']);
$v($ben, ['ab' => $t('-5 months'), 'stunden' => '38,5', 'gruppe' => '2']);
$v($dana, ['ab' => '2018-01-01', 'stunden' => '38,5', 'urlaub' => '31', 'gruppe' => '5', 'zulage' => '150']);
$v($emil, ['ab' => date('Y-08-01', strtotime('-16 months')), 'stunden' => '38,5', 'modus' => 'azubi']);
$v($frieda, ['ab' => '2022-01-01', 'stunden' => '8', 'tage' => '2', 'urlaub' => '8', 'modus' => 'frei', 'gehalt' => '520', 'sonder' => 'keine', 'minijob' => '1']);
$v($weg, ['ab' => '2015-01-01', 'stunden' => '30', 'tage' => '4', 'urlaub' => '24', 'gruppe' => '2']);
$art = [];
foreach (KienzlePersonal\Nachweise::arten() as $a) $art[$a['name']] = (int)$a['id'];
$finde = static function (string $teil) use ($art): int { foreach ($art as $n => $id) if (str_contains($n, $teil)) return $id; return 0; };
$n = static function (int $ma, string $teil, string $wann, array $mehr = []) use ($finde, $wer, $t): void {
    if (($id = $finde($teil)) > 0) KienzlePersonal\Nachweise::eintragen($ma, ['art' => (string)$id, 'datum' => $t($wann)] + $mehr, $wer);
};
$n($carla, 'NäPA', '-34 months', ['stunden' => '16', 'anbieter' => 'Akademie Beispiel', 'kosten' => '240']);
$n($dana, 'Strahlenschutz', '-62 months', ['stunden' => '8', 'anbieter' => 'Akademie Beispiel', 'kosten' => '180']);
$pflicht = array_values(array_filter(KienzlePersonal\Nachweise::arten(), fn($a) => (int)$a['alle'] === 1));
foreach ([$carla => '-5 months', $dana => '-11 months -20 days', $emil => '-3 months', $frieda => '-7 months'] as $ma => $wann) {
    foreach ($pflicht as $a) KienzlePersonal\Nachweise::eintragen($ma, ['art' => (string)$a['id'], 'datum' => $t($wann)], $wer);
}
foreach (array_slice($pflicht, 0, 3) as $a) KienzlePersonal\Nachweise::eintragen($ben, ['art' => (string)$a['id'], 'datum' => $t('-4 months')], $wer);
KienzlePersonal\Gespraeche::speichern($carla, 0, ['datum' => $t('-11 months'), 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel', 'inhalt' => "Zufrieden mit dem Wechsel an den Empfang.\nWünscht sich mehr Zeit für Hausbesuche.",
    'ziele' => "Hausbesuche an zwei Nachmittagen\nAuffrischung NäPA anmelden", 'naechstes' => $t('+18 days')], $wer);
KienzlePersonal\Gespraeche::speichern($dana, 0, ['datum' => $t('-4 months'), 'art' => 'jahr', 'mit' => 'Dr. med. Erika Beispiel', 'inhalt' => 'Übergabe der Dienstplanung besprochen.', 'ziele' => 'Dienstplan ab Januar', 'naechstes' => $t('+8 months')], $wer);
KienzlePersonal\Fristen::anlegen($emil, ['titel' => 'Berufsschulzeugnis vorlegen', 'datum' => $t('+9 days')], $wer);
KienzlePersonal\Fristen::anlegen($ben, ['titel' => 'Führungszeugnis nachreichen', 'datum' => $t('-3 days')], $wer);
KienzlePersonal\Dokumente::speichern($carla, 'vertrag', 'Arbeitsvertrag.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", $wer);
KienzlePersonal\Dokumente::speichern($carla, 'zertifikat', 'Zertifikat NäPA.pdf', "%PDF-1.4\n1 0 obj<</A 1>>endobj\ntrailer<<>>\n%%EOF\n", $wer);

// Zeiterfassung: die letzten Wochen (direkt in die Datenbank, damit es wie gestempelt aussieht), heute Carla anwesend, Dana in der Pause, bei Ben fehlt die Abmeldung von gestern.
$pdo = KienzlePersonal\Speicher::pdo();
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
    KienzlePersonal\Zeiten::$jetzt = strtotime("$heute 11:40");
    $e = KienzlePersonal\Zeiten::eintrag($alt);
    KienzlePersonal\Zeiten::aendern($alt, ['kommt' => date('H:i', $e['kommt']), 'geht' => date('H:i', $e['geht'] + 1500), 'pausen' => '12:00-12:30', 'grund' => 'Abmeldung zu früh gestempelt, noch Blutentnahme'], ['login' => 'carla', 'name' => 'Carla Muster'], false, $carla);
    KienzlePersonal\Zeiten::$jetzt = null;
}

