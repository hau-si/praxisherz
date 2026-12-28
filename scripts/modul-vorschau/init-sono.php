<?php
// Sono: erfundene Untersuchungen in allen Zuständen, gezeichnete Beispielbilder (keine echten Aufnahmen). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/sono/src/bootstrap.php';
use PraxisherzSono\{Geraete, Messwerte, Speicher as SonoSpeicher, Studien};
if (!is_dir("$ziel/sono")) mkdir("$ziel/sono", 0755, true);
if (!is_file("$ziel/schluessel/sono.key")) file_put_contents("$ziel/schluessel/sono.key", bin2hex(random_bytes(32)));
if (!is_file("$ziel/verbindungen/sono.json")) file_put_contents("$ziel/verbindungen/sono.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org:16567', 'launch_urls' => ['https://t2med.example.org:16567']], 'arbeitsplatz' => ['ordner' => "$ziel/sono-recall"]]));
if (!is_dir("$ziel/sono-recall")) mkdir("$ziel/sono-recall", 0755, true);      // Meldungen an den Recall der Basis
SonoSpeicher::$data = "$ziel/sono";
SonoSpeicher::zuruecksetzen();
// Der Empfang läuft in der Vorschau nicht; der Stand wird als „läuft“ nachgestellt
file_put_contents("$ziel/sono/dienst.json", json_encode(['zeit' => time() + 86400, 'warteliste' => true, 'bilder' => true]));
if (is_file("$ziel/sono/sono.db")) return;
$sk = new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel'], "$ziel/verbindungen", "$ziel/schluessel");
$pdo = SonoSpeicher::pdo();
$g1 = Geraete::speichern(0, ['name' => 'Sono Zimmer 2', 'ae' => 'HS40', 'server_ae' => '']);
$g2 = Geraete::speichern(0, ['name' => 'Echo Zimmer 4', 'ae' => 'ECHO4', 'server_ae' => '']);
Geraete::platzZuordnen($g1, ['id' => 'platz-sono', 'name' => 'Sono-Zimmer']);
$pdo->prepare('UPDATE geraete SET gesehen = ? WHERE id = ?')->execute([time() - 120, $g1]);


// Gezeichnetes Beispielbild: Schallsektor mit Rauschen und Beschriftung
$zeichnen = static function (string $datei, string $klein, int $saat, string $text): void {
    mt_srand($saat);
    $b = imagecreatetruecolor(800, 600);
    imagefill($b, 0, 0, imagecolorallocate($b, 0, 0, 0));
    for ($i = 0; $i < 9000; $i++) {
        $w = deg2rad(mt_rand(-38, 38)); $r = mt_rand(60, 500);
        $x = (int)(400 + sin($w) * $r); $y = (int)(40 + cos($w) * $r);
        $h = (int)max(20, min(235, 70 + 90 * sin($r / (30 + $saat % 17)) + mt_rand(-50, 50)));
        imagefilledellipse($b, $x, $y, mt_rand(3, 9), mt_rand(2, 5), imagecolorallocate($b, $h, $h, $h));
    }
    imagefilledellipse($b, 360 + $saat % 90, 300, 150, 90, imagecolorallocate($b, 12, 12, 12));
    imagestring($b, 3, 12, 10, $text, imagecolorallocate($b, 230, 230, 230));
    imagestring($b, 2, 12, 580, 'Beispielbild (gezeichnet)', imagecolorallocate($b, 160, 160, 160));
    imagejpeg($b, $datei, 85);
    $k = imagescale($b, 360);
    imagejpeg($k, $klein, 80);
};
$studie = static function (array $p, string $art, int $geraet, string $quelle, int $vor, int $bilder, string $status, string $text) use ($pdo, $zeichnen): int {
    $id = Studien::anlegen($p, $art, $geraet, $quelle === 't2med' ? 't2med' : 'hand', 'anna', '', time() - $vor);
    $ordner = Studien::ordner($id);
    if ($bilder) mkdir($ordner, 0700, true);
    for ($n = 1; $n <= $bilder; $n++) {
        $zeichnen("$ordner/$n.jpg", "$ordner/k$n.jpg", $id * 31 + $n, $text . ' ' . $n);
        $pdo->prepare('INSERT INTO bilder (studie, nr, art, datei, sop, zeit, pdf, breite, hoehe) VALUES (?, ?, ?, ?, ?, ?, ?, 800, 600)')->execute([$id, $n, 'bild', "$n.jpg", "v:$id:$n", time() - $vor + 300 + $n * 20, $n <= 3 ? 1 : 0]);
    }
    $pdo->prepare('UPDATE studien SET status = ?, quelle = ?, bilder_zeit = ? WHERE id = ?')->execute([$status, $quelle, $bilder ? time() - $vor + 400 : 0, $id]);
    return $id;
};
$max = ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'm', 'nummer' => '4711', 'pid' => 'p-4711'];
$erika = ['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1958-08-12', 'geschlecht' => 'w', 'nummer' => '1208', 'pid' => 'p-1208'];
// Voruntersuchungen von Max Mustermann (übertragen), dann die heutige mit Bildern und Messwerten
foreach ([[400, ['leber_mcl' => '138', 'milz_l' => '104', 'aorta_d' => '19'], 'Steatose I°'], [170, ['leber_mcl' => '146', 'milz_l' => '106', 'aorta_d' => '20'], 'Steatose II°']] as [$tage, $werte, $leber]) {
    $id = $studie($max, 'abdomen', $g1, 't2med', $tage * 86400, 4, 'bilder', 'Abdomen');
    $b = \PraxisherzSono\Bausteine::normalbefund('abdomen');
    $erste = array_key_first($b['organe']);
    $b['organe'][$erste]['c'] = ['vergrößert', $leber];
    foreach ($werte as $wk => $w) $b['werte'][$wk] = ['w' => $w, 'g' => true];
    $b['beurteilung'] = 'Hepatomegalie mit ' . $leber . '. Sonst unauffälliger Befund.';
    Studien::befundSpeichern($sk, $id, $b, 'Dr. med. Erika Beispiel', time() - $tage * 86400 + 900);
    $pdo->prepare("UPDATE studien SET status = 'uebertragen', uebertragen = ?, uebertragen_von = ?, dok_ok = 1 WHERE id = ?")->execute([time() - $tage * 86400 + 1000, 'Dr. med. Erika Beispiel', $id]);
    $pdo->prepare('UPDATE bilder SET abgelegt = 1 WHERE studie = ?')->execute([$id]);
}
$heute = $studie($max, 'abdomen', $g1, 't2med', 1500, 6, 'bilder', 'Abdomen');
$m = $pdo->prepare('INSERT INTO messwerte (studie, sop, code, schema, bedeutung, wert, einheit, pfad) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
foreach ([['L-1', 'Liver Length MCL', 15.2, 'cm'], ['S-1', 'Spleen Length', 10.8, 'cm'], ['A-1', 'Aorta Diameter', 2.1, 'cm'], ['K-1', 'Rt Kidney Length', 11.2, 'cm'], ['K-2', 'Lt Kidney Length', 11.0, 'cm'], ['X-9', 'Dist 1', 3.4, 'cm']] as [$code, $bed, $w, $e]) {
    $m->execute([$heute, 'v:sr:' . $heute, $code, '99VORSCHAU', $bed, $w, $e, 'Abdomen']);
}
$zeile = static fn(string $code, string $bed, string $zielwert) => ['schema' => '99VORSCHAU', 'code' => $code, 'bedeutung' => $bed, 'pfad' => 'Abdomen', 'ziel' => $zielwert, 'faktor' => 10.0];
$profil = Messwerte::profilPruefen(['name' => 'Beispielprofil', 'hersteller' => 'erfunden', 'zuordnung' => [$zeile('L-1', 'Liver Length MCL', 'leber_mcl'), $zeile('S-1', 'Spleen Length', 'milz_l'), $zeile('A-1', 'Aorta Diameter', 'aorta_d'), $zeile('K-1', 'Rt Kidney Length', 'niere_re_l'), $zeile('K-2', 'Lt Kidney Length', 'niere_li_l')]]);
Messwerte::profilSetzen($g1, $profil['profil']);
$studie($erika, 'carotis', $g1, 't2med', 600, 0, 'warteliste', 'Carotis');
$studie(['name' => 'Paul Platzhalter', 'geburtsdatum' => '1961-07-12', 'geschlecht' => 'm'], 'echo', $g2, 'hand', 5400, 3, 'bilder', 'Echo');

// Schilddrüse mit Knoten: Voruntersuchung (übertragen) und die heutige mit Bildern; TIRADS-Rechner eingeschaltet (in der Praxis Vorgabe: aus)
\PraxisherzSono\Tirads::speichern(true, null, true, 'Dr. med. Erika Beispiel', time() - 200 * 86400, true);
$petra = ['vorname' => 'Petra', 'nachname' => 'Platzhalter', 'geburtsdatum' => '1975-11-03', 'geschlecht' => 'w', 'nummer' => '2203', 'pid' => 'p-2203'];
$id = $studie($petra, 'schilddruese', $g1, 't2med', 170 * 86400, 2, 'bilder', 'Schilddruese');
$b = \PraxisherzSono\Bausteine::normalbefund('schilddruese', 'w');
$b['organe']['o2']['c'] = ['normal groß', 'homogenes, echonormales Parenchym'];
$b['werte'] = ['sd_re_vol' => ['w' => '7,8', 'g' => true], 'sd_li_vol' => ['w' => '8,4', 'g' => true]];
$b['indikation'] = 'Kontrolle';
$b['procedere'] = 'Kontrolle Sono Schilddrüse in 6 Monaten';
$b['lk'] = 'unauff';
$b['herde'] = [['id' => 'h1', 'organ' => 'o2', 'art' => 'knoten', 'lage' => 'Mitte', 'a' => '16', 'b' => '11', 'c' => '13', 'aufbau' => 'solide', 'echo' => 'leicht', 'form' => 'oval', 'rand' => 'glatt', 'kalk' => 'nein', 'hand' => '4']];
$b['beurteilung'] = 'Bekannter Knoten im linken Lappen, bisher größenkonstant.';
$b['hand'] = true;
Studien::befundSpeichern($sk, $id, $b, 'Dr. med. Erika Beispiel', time() - 170 * 86400 + 900);
$pdo->prepare("UPDATE studien SET status = 'uebertragen', uebertragen = ?, uebertragen_von = ?, dok_ok = 1 WHERE id = ?")->execute([time() - 170 * 86400 + 1000, 'Dr. med. Erika Beispiel', $id]);
$pdo->prepare('UPDATE bilder SET abgelegt = 1 WHERE studie = ?')->execute([$id]);
$studie($petra, 'schilddruese', $g1, 't2med', 900, 4, 'bilder', 'Schilddruese');
// viele Bilder: Sie stehen auf breiten Fenstern als Spalte neben dem Befund
$studie(['vorname' => 'Karl', 'nachname' => 'Beispiel', 'geburtsdatum' => '1949-02-17', 'geschlecht' => 'm', 'nummer' => '3310', 'pid' => 'p-3310'], 'abdomen', $g1, 't2med', 3000, 16, 'bilder', 'Abdomen');
// Als wären diese Untersuchungen aus T2med gestartet (erfundener Kontext ohne echten Zugang): Oben stehen „In die Akte“ und „Akte und nächste“
foreach ($pdo->query("SELECT * FROM studien WHERE quelle = 't2med' AND status = 'bilder'")->fetchAll(PDO::FETCH_ASSOC) as $s) {
    $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['vorschau-' . $s['id'], json_encode(['pid' => $s['pid'], 'nummer' => $s['nummer'], 'name' => $s['name'], 'vorname' => $s['vorname'], 'nachname' => $s['nachname'], 'geburtsdatum' => $s['geburtsdatum'], 'geschlecht' => $s['geschlecht']]), 'x', time() + 86400]);
    $pdo->prepare('UPDATE studien SET kontext = ? WHERE id = ?')->execute(['vorschau-' . $s['id'], $s['id']]);
}
