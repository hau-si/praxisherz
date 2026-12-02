<?php
// Fragebogen: erfundene Einladungen in allen Zuständen (ohne laufenden Briefkasten). Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Kienzle.php';
require_once dirname(__DIR__, 2) . '/modules/fragebogen/src/bootstrap.php';
use KienzleFragebogen\{Boegen, Einladungen, Speicher};
if (!is_dir("$ziel/fragebogen")) mkdir("$ziel/fragebogen", 0755, true);
if (!is_file("$ziel/schluessel/fragebogen.key")) file_put_contents("$ziel/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
if (!is_file("$ziel/verbindungen/fragebogen.json")) file_put_contents("$ziel/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$ziel/fragebogen", 'sms' => true, 'mail' => true]]));
Speicher::$data = "$ziel/fragebogen";
Speicher::zuruecksetzen();
$fk = new KienzleModul('fragebogen', ['KIENZLE_BENUTZER' => 'anna'], "$ziel/verbindungen", "$ziel/schluessel");
Boegen::musterAnlegen();
Speicher::setzen('bk_url', 'https://fragebogen.example.org');
Speicher::setzen('bk_schluessel', $fk->verschluesseln(str_repeat('0', 64), 'briefkasten'));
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
$neu('cat', 'Max Mustermann', '1970-04-01', 'ausgefuellt', 3600, ['c1' => 3, 'c2' => 2, 'c3' => 2, 'c4' => 4, 'c5' => 2, 'c6' => 1, 'c7' => 2, 'c8' => 2]);
