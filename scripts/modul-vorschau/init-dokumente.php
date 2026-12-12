<?php
declare(strict_types=1);
// Vorschau des Moduls Dokumente: erfundene Briefe in mehreren Zuständen (braucht gs und qpdf; sonst bleibt der Posteingang leer).
require_once dirname(__DIR__, 2) . '/modules/dokumente/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/modules/dokumente/tests/hilfe.php';
use KienzleDokumente\{Dokumente, Speicher, Verarbeitung};
if (!is_dir("$ziel/dokumente")) mkdir("$ziel/dokumente", 0755, true);
if (!is_file("$ziel/schluessel/dokumente.key")) file_put_contents("$ziel/schluessel/dokumente.key", bin2hex(random_bytes(32)));
if (!is_file("$ziel/verbindungen/dokumente.json")) file_put_contents("$ziel/verbindungen/dokumente.json", '{}');
Speicher::$data = "$ziel/dokumente";
if (is_file("$ziel/dokumente/dokumente.db") || !is_executable('/usr/bin/gs') || !is_executable('/usr/bin/qpdf')) return;
$anna = ['login' => 'anna', 'name' => 'Anna Beispiel'];
$personen = [['login' => 'anna', 'name' => 'Dr. med. Erika Beispiel', 'gruppen' => [], 'admin' => true, 'rechte' => [], 'farbe' => 3], ['login' => 'ben', 'name' => 'Ben Beispiel', 'gruppen' => [], 'admin' => false, 'rechte' => [], 'farbe' => 2]];
$neu = static function (string $quelle, array $seiten, string $herkunft, int $vor, array $angaben, array $patient = []) use ($anna): int {
    $id = Dokumente::anlegen($quelle, dk_text_pdf($seiten), $herkunft, time() - $vor);
    Verarbeitung::aufbereiten($id);
    Dokumente::setzen($id, Dokumente::angaben($angaben) + ['ki_stand' => 'ok']);
    if ($patient) Dokumente::setzen($id, ['p_nachname' => $patient[0], 'p_vorname' => $patient[1], 'p_geb' => $patient[2], 'p_nummer' => $patient[3] ?? '', 'p_stand' => ($patient[3] ?? '') !== '' ? 'gefunden' : 'ki', 'p_pid' => ($patient[3] ?? '') !== '' ? 'p-' . $patient[3] : '']);
    return $id;
};
$a = $neu('fax', [DK_BRIEF_KLINIK, ['Laborwerte bei Entlassung', '', 'Hb 10,8 g/dl, Leukozyten 7,2 /nl, CRP 12 mg/l']], '+49 30 5550100', 1500,
    ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt, Innere Medizin', 'datum' => '2026-12-08', 'betreff' => 'Entlassbrief', 'dringend' => true, 'dringend_grund' => 'Neue Krebsdiagnose (Kolonkarzinom)',
        'zusammenfassung' => "Stationär 01.–08.12.2026.\nNeu diagnostiziertes Kolonkarzinom, Operation geplant.\nMedikation: Pantoprazol 40 mg, Metamizol bei Bedarf.\nBitte um zeitnahe Wiedervorstellung und Kontrolle des Blutbildes."], ['Mustermann', 'Max', '1970-04-01', '4711']);
Dokumente::aufgabeNeu($a, 'Patient anrufen, Termin diese Woche', 'ben', date('Y-m-d', time() + 86400), $anna, $personen);
$b = $neu('fax', [DK_BRIEF_HEIM], '+49 30 5550177', 4000, ['art' => 'pflegeheim', 'absender' => 'Seniorenheim Am Beispielpark', 'datum' => '2026-12-10', 'betreff' => 'Bitte um Rückruf', 'dringend' => true, 'dringend_grund' => 'Eilige Anfrage aus dem Pflegeheim',
    'zusammenfassung' => 'Bewohnerin seit heute Morgen verwirrt, trinkt kaum. Bitte um Hausbesuch oder Rückruf noch heute.'], ['Beispiel', 'Berta', '1938-03-03']);
$c = $neu('scan', [DK_BRIEF_FACHARZT], 'scan-0012.pdf', 9000, ['art' => 'facharzt', 'absender' => 'Kardiologische Praxis Dr. Muster', 'datum' => '2026-12-05', 'betreff' => 'Echokardiographie',
    'zusammenfassung' => "Echokardiographie ohne relevanten Befund.\nEmpfehlung: Kontrolle in einem Jahr."], ['Musterfrau', 'Erika', '1955-08-12', '815']);
Dokumente::anArzt($c, 'anna', 'Kontrolle schon einplanen?', $anna, $personen);
$neu('scan', [DK_BRIEF_WERBUNG], 'scan-0013.pdf', 20000, ['art' => 'werbung', 'absender' => 'Musterversand Praxisbedarf', 'betreff' => 'Angebot', 'zusammenfassung' => 'Werbung für Untersuchungsliegen.']);
