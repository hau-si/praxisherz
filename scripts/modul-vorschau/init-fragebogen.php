<?php
// Fragebogen: erfundene Einladungen in allen Zuständen (ohne laufenden Briefkasten). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/fragebogen/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Einladungen, Speicher};
if (!is_dir("$ziel/fragebogen")) mkdir("$ziel/fragebogen", 0755, true);
if (!is_file("$ziel/schluessel/fragebogen.key")) file_put_contents("$ziel/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
if (!is_file("$ziel/verbindungen/fragebogen.json")) file_put_contents("$ziel/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$ziel/fragebogen", 'sms' => true, 'mail' => true]]));
Speicher::$data = "$ziel/fragebogen";
Speicher::zuruecksetzen();
$fk = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$ziel/verbindungen", "$ziel/schluessel");
Boegen::musterAnlegen();
Speicher::setzen('bk_url', 'https://fragebogen.example.org');
Speicher::setzen('bk_schluessel', $fk->verschluesseln(str_repeat('0', 64), 'briefkasten'));
Speicher::setzen('bk_version', '9.9.9');   // erfundener Briefkasten kann alle Bausteine
Speicher::setzen('bk_stand', json_encode(['zeit' => time() - 40, 'ok' => true, 'meldung' => '', 'neu' => 0]));
$boegen = [];
foreach (Boegen::alle() as $b) $boegen[$b['muster']] = $b;
// CAT mit erfundenen Platzhaltertexten einschalten (nur Vorschau)
$cat = $boegen['cat']['daten'];
foreach ($cat['bausteine'] as $i => &$x) { $x['frage'] = 'Beispielfrage ' . ($i + 1); $x['links'] = 'trifft gar nicht zu'; $x['rechts'] = 'trifft voll zu'; }
unset($x);
Boegen::speichern($boegen['cat']['id'], 'CAT-Test (COPD)', '8 Fragen mit Punkten', true, $cat, 'anna');
$boegen['cat'] = Boegen::eins($boegen['cat']['id']);
$pdo = Speicher::pdo();
$neu = static function (string $muster, string $name, string $geb, string $status, int $vor, array $antworten = [], int $gebOk = 1, string $wege = 'qr') use ($fk, $boegen, $pdo) {
    $e = Einladungen::anlegen($fk, $boegen[$muster]['id'], ['name' => $name, 'geburtsdatum' => $geb, 'telefon' => '0170 1234567', 'email' => 'patient@example.org'], false, 'anna', time() - $vor);
    $bogen = $boegen[$muster]['daten'];
    $pdo->prepare('UPDATE einladungen SET status = ?, wege = ?, ausgefuellt = ?, antworten = ?, geb_ok = ?, punkte = ?, abgelegt = ?, abgelegt_von = ?, geaendert = ? WHERE id = ?')->execute([
        $status, $wege, $antworten ? time() - $vor + 3000 : 0, $antworten ? $fk->verschluesseln(json_encode(['antworten' => $antworten, 'geburtsdatum' => $gebOk ? $geb : '1975-02-03']), 'antworten') : '',
        $antworten ? $gebOk : -1, $antworten ? Boegen::punkte($bogen, $antworten) : null, $status === 'abgelegt' ? time() - $vor + 6000 : 0, $status === 'abgelegt' ? 'Carla Muster' : '', time() - $vor, $e['id']]);
};
$neu('aufnahme', 'Paul Platzhalter', '1961-07-12', 'abgelegt', 4 * 86400, ['grund' => 'Kontrolle', 'med' => 'nein', 'all' => 'nein']);
$neu('checkup', 'Lena Probe', '1992-03-03', 'offen', 2 * 86400, [], 1, 'sms');
$neu('datenschutz', 'Hans Beispiel', '1949-11-22', 'offen', 86400, [], 1, 'qr');
$neu('aufnahme', 'Erika Musterfrau', '1958-08-12', 'ausgefuellt', 6000, ['grund' => 'Rückenschmerzen seit drei Wochen', 'med' => 'ja', 'medw' => 'Ibuprofen 400 mg bei Bedarf', 'all' => 'nein', 'rauch' => 1], 0);
// Zeichnung: erfundene Striche auf dem Kopf, dazu zwei frühere Bögen derselben erfundenen Patientin
$bogenstrich = static function (int $f, int $x, int $y, int $rx, int $ry, float $von, float $bis): array {
    $s = [$f];
    for ($i = 0; $i <= 12; $i++) { $w = $von + ($bis - $von) * $i / 12; $s[] = (int)round($x + $rx * cos($w)); $s[] = (int)round($y + $ry * sin($w)); }
    return $s;
};
Boegen::einschalten($boegen['kopfschmerz']['id'], true, 'anna');
foreach ([[26, 'abgelegt', [$bogenstrich(1, 250, 190, 60, 20, 3.4, 6.0)]], [12, 'abgelegt', [$bogenstrich(0, 320, 150, 26, 30, 0, 5.5)]],
    [0.1, 'ausgefuellt', [$bogenstrich(0, 320, 150, 26, 30, 0, 5.5), $bogenstrich(1, 750, 270, 90, 35, 0.4, 2.7), $bogenstrich(0, 860, 640, 25, 30, 0, 5.5), [2, 180, 600]]]] as [$tage, $stand, $striche]) {
    $neu('kopfschmerz', 'Nina Beispiel', '1988-06-17', $stand, (int)($tage * 86400) + 7000, ['seit' => 2, 'tage' => 9, 'staerke' => 6, 'warn' => [], 'zeichnen' => ['striche' => $striche]]);
}
// Warnzeichen, die noch niemand gesehen hat: ein wartender Bogen und einer, der schon in der Akte liegt
$neu('kopfschmerz', 'Tom Beispiel', '1979-02-11', 'ausgefuellt', 3400, ['seit' => 0, 'tage' => 2, 'dauer' => 4, 'ort' => [4, 5], 'charakter' => [2], 'staerke' => 9, 'begleit' => [0, 1], 'bewegung' => 0, 'mittel' => 2, 'mittelw' => 'Ibuprofen 400 mg, hilft kaum', 'vorbeug' => 'nein', 'warn' => [0]]);
$neu('kopfschmerz', 'Greta Probe', '1944-10-08', 'abgelegt', 50000, ['seit' => 2, 'tage' => 5, 'staerke' => 7, 'warn' => [1, 2]]);
$pdo->exec("UPDATE einladungen SET warn = 1 WHERE name IN ('Tom Beispiel', 'Greta Probe')");
Boegen::einschalten($boegen['kopfschmerz']['id'], false, 'anna');
$neu('cat', 'Max Mustermann', '1970-04-01', 'ausgefuellt', 3600, ['c1' => 3, 'c2' => 2, 'c3' => 2, 'c4' => 4, 'c5' => 2, 'c6' => 1, 'c7' => 2, 'c8' => 2]);
// Fester Link (erfundener Briefkasten kann ihn) mit drei Eingängen ohne Patient: gefunden, neu, „schon Patient“, aber nicht gefunden
use PraxisherzFragebogen\FesteLinks;
Speicher::setzen('bk_feste', '1');
Boegen::einschalten($boegen['reise']['id'], true, 'anna');
FesteLinks::schalten($fk, $boegen['reise']['id'], true);
$pdo->exec("UPDATE feste_links SET monat = '" . date('Y-m') . "', zahl = 12");
foreach ([['Erik', 'Musterfrau', '1983-09-30', false, 5400], ['Frieda', 'Neuling', '1990-05-04', true, 9000], ['Karl', 'Schonda', '1950-01-02', false, 90000]] as $i => [$vor, $nach, $geb, $istNeu, $her]) {
    $stamm = ['neu' => $istNeu, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb, 'geschlecht' => $istNeu ? 'w' : '', 'strasse' => $istNeu ? 'Beispielweg 1' : '', 'plz' => $istNeu ? '12345' : '', 'ort' => $istNeu ? 'Musterstadt' : '',
        'handy' => $istNeu ? '0170 7654321' : '', 'email' => $istNeu ? 'frieda@example.org' : '', 'versicherung' => $istNeu ? 'gesetzlich' : ''];
    $pdo->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, telefon, email, schluessel, geheim, status, wege, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert, vertretung, fest)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', '', 'ausgefuellt', 'link', 0, ?, 'Fester Link', ?, ?, -1, ?, ?, ?)")->execute([str_repeat((string)($i + 1), 22), $boegen['reise']['id'], $boegen['reise']['titel'], json_encode($boegen['reise']['daten']), "$vor $nach", $geb,
        $istNeu ? $stamm['handy'] : ($i === 0 ? '0170 7654322' : ''), $stamm['email'], time() - $her, time() - $her, $fk->verschluesseln(json_encode(['antworten' => ['land' => 'Thailand'], 'geburtsdatum' => $geb, 'stamm' => $stamm]), 'antworten'), time(), FesteLinks::MARKE, json_encode(['neu' => $istNeu])]);
}
// Scores: das Modul liefert keine mit. Für die Vorschau drei erfundene Beispiele (keine echten klinischen Scores) und ein Verlauf.
use PraxisherzFragebogen\{Mappe, Scores};
$sc = [];
$sc[] = Scores::speichern(0, 'Beispiel-Score Sturzgefahr', 'erfundenes Beispiel mit Punkten', true, Scores::pruefen(['hinweis' => 'Nur ein Beispiel für die Vorschau, kein echter Score.', 'quelle' => 'erfunden',
    'verfasser' => 'Dr. med. Erika Beispiel', 'kategorien' => ['Geriatrie', 'Beispiel'],
    'felder' => [['id' => 'sturz', 'typ' => 'janein', 'frage' => 'Sturz im letzten Jahr', 'punkte' => 2],
        ['id' => 'gehen', 'typ' => 'auswahl', 'frage' => 'Gehen', 'optionen' => [['text' => 'sicher', 'punkte' => 0], ['text' => 'unsicher', 'punkte' => 1], ['text' => 'nur mit Hilfe', 'punkte' => 3]]],
        ['id' => 'mittel', 'typ' => 'mehrfach', 'frage' => 'Medikamente', 'optionen' => [['text' => 'Schlafmittel', 'punkte' => 1], ['text' => 'Blutdrucksenker', 'punkte' => 1]]],
        ['id' => 'hochdruck', 'typ' => 'janein', 'frage' => 'Bluthochdruck', 'angabe' => 'hypertonie']],
    'ergebnisse' => [['id' => 'punkte', 'titel' => 'Punkte', 'formel' => 'summe + wenn(alter >= 75; 2; wenn(alter >= 65; 1; 0))', 'einheit' => 'Punkte',
        'stufen' => [['ab' => 0, 'text' => 'gering', 'art' => 'ok'], ['ab' => 3, 'text' => 'mittel', 'art' => 'warn'], ['ab' => 5, 'text' => 'hoch', 'art' => 'err']]]],
    'ausgabe' => "{{titel}} vom {{datum}}: {{ergebnis}} ({{stufe}})\nGehen: {{gehen}}; Medikamente: {{mittel}}"]), 'anna');
$sc[] = Scores::speichern(0, 'Beispiel-Rechner Körpermaß', 'erfundenes Beispiel mit Formel', true, Scores::pruefen(['hinweis' => 'Nur ein Beispiel für die Vorschau.', 'quelle' => 'erfunden', 'kategorien' => ['Allgemein', 'Beispiel'],
    'felder' => [['id' => 'gewicht', 'typ' => 'zahl', 'frage' => 'Gewicht', 'angabe' => 'gewicht'], ['id' => 'groesse', 'typ' => 'zahl', 'frage' => 'Größe', 'angabe' => 'groesse']],
    'ergebnisse' => [['id' => 'wert', 'titel' => 'Körpermaß', 'formel' => 'gewicht / (groesse / 100) ^ 2', 'einheit' => 'kg/m²', 'stellen' => 1,
        'stufen' => [['ab' => 0, 'text' => 'niedrig', 'art' => 'warn'], ['ab' => 18.5, 'text' => 'mittel', 'art' => 'ok'], ['ab' => 25, 'text' => 'erhöht', 'art' => 'warn'], ['ab' => 30, 'text' => 'hoch', 'art' => 'err']]]],
    'ausgabe' => '{{titel}}: {{ergebnis}} ({{stufe}}) bei {{groesse}} und {{gewicht}}']), 'anna');
$sc[] = Scores::speichern(0, 'Beispiel-Score Herz', 'importiert, noch nicht geprüft', false, Scores::pruefen(['quelle' => 'erfunden', 'kategorien' => ['Herz', 'Beispiel'],
    'felder' => [['id' => 'hochdruck', 'typ' => 'janein', 'frage' => 'Bluthochdruck', 'angabe' => 'hypertonie'], ['id' => 'zucker', 'typ' => 'janein', 'frage' => 'Diabetes', 'angabe' => 'diabetes']],
    'ergebnisse' => [['id' => 'punkte', 'titel' => 'Punkte', 'formel' => 'summe + weiblich', 'stufen' => []]], 'ausgabe' => '']), 'anna');
Scores::favorit('anna', $sc[0], true);
$sp = Mappe::patient(['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'm']);
foreach ([[200, ['sturz' => 'nein', 'gehen' => 0, 'mittel' => [], 'hochdruck' => 'ja']], [90, ['sturz' => 'nein', 'gehen' => 1, 'mittel' => [0], 'hochdruck' => 'ja']],
    [2, ['sturz' => 'ja', 'gehen' => 1, 'mittel' => [0, 1], 'hochdruck' => 'ja']]] as [$tage, $a]) Mappe::speichern($fk, $sp, Scores::eins($sc[0]), $a, 'anna', time() - $tage * 86400);
Mappe::speichern($fk, $sp, Scores::eins($sc[1]), ['groesse' => 178, 'gewicht' => 86], 'anna', time() - 90 * 86400);
