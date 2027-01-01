<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Löschfristen des Fragebogens: je Löschstelle dieselben Fälle (kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht, alter Modulwert). Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzFragebogen\{Aufbewahrung, Auskunft, Datenschutz, Einladungen, FesteLinks, Lehranmeldung, Mappe, Scores, Speicher, Warnzeichen};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-fristen-' . bin2hex(random_bytes(4)); mkdir("$dir/daten", 0700, true); mkdir("$dir/personal");
Speicher::$data = "$dir/daten"; Lehranmeldung::$austausch = "$dir/keine";
$GLOBALS['fb_test_modul'] = new PraxisherzModul('fragebogen', [], "$dir/verbindungen", "$dir/schluessel");
register_shutdown_function(static function () use ($dir): void { Speicher::zuruecksetzen(); exec('rm -rf ' . escapeshellarg($dir)); });
$pdo = Speicher::pdo(); $f = fb_modul()->fristen(); $jetzt = time(); $nr = 0;
$neu = static function (array $mehr) use ($pdo, &$nr): string {
    $w = $mehr + ['id' => 'e' . ++$nr, 'bogen_id' => 1, 'titel' => 'Aufnahme', 'bogen' => '{}', 'name' => 'Max Mustermann', 'schluessel' => '', 'geheim' => '', 'erstellt' => 1, 'ablauf' => 1, 'geaendert' => 1];
    $pdo->prepare('INSERT INTO einladungen (' . implode(',', array_keys($w)) . ') VALUES (' . implode(',', array_fill(0, count($w), '?')) . ')')->execute(array_values($w));
    return $w['id'];
};
$zahl = static fn(string $t): Closure => static fn(): int => (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
$leer = static fn(string $t): Closure => static function () use ($pdo, $t): void { $pdo->exec("DELETE FROM $t"); };
$frueher = static fn(string $wo, string $feld): Closure => static function (?int $w) use ($wo, $feld): void { Speicher::setzen($wo, $w === null ? '' : (string)json_encode([$feld => $w])); };
$auf = static fn() => Einladungen::aufraeumen($jetzt); $mappe = static fn() => Mappe::aufraeumen($jetzt);

$e = ['zahl' => $zahl('einladungen'), 'leeren' => $leer('einladungen'), 'loeschen' => $auf];
fristen_faelle($f, 'fragebogen', 'abgelegt', $jetzt, ['neu' => fn(int $z) => $neu(['status' => 'abgelegt', 'abgelegt' => $z]), 'alt' => $frueher('einstellungen', 'behalten_tage')] + $e, 7200, 50);
fristen_faelle($f, 'fragebogen', 'abgelaufen', $jetzt, ['neu' => fn(int $z) => $neu(['status' => 'abgelaufen', 'geaendert' => $z]), 'alt' => $frueher('einstellungen', 'abgelaufen_tage')] + $e, 7200, 50);
fristen_faelle($f, 'fragebogen', 'zurueckgezogen', $jetzt, ['neu' => fn(int $z) => $neu(['status' => 'zurueckgezogen', 'geaendert' => $z])] + $e, 7200);
fristen_faelle($f, 'fragebogen', 'ohne_patient', $jetzt, ['neu' => fn(int $z) => $neu(['status' => 'ausgefuellt', 'vertretung' => FesteLinks::MARKE, 'ausgefuellt' => $z]), 'alt' => $frueher('einstellungen', 'ohne_tage')] + $e, 7200, 50);
fristen_faelle($f, 'fragebogen', 'scores_verlauf', $jetzt, ['neu' => fn(int $z) => $pdo->exec("INSERT INTO score_ergebnisse (patient, score_id, zeit, daten) VALUES ('x', 1, $z, 'geheim')"), 'zahl' => $zahl('score_ergebnisse'), 'leeren' => $leer('score_ergebnisse'), 'loeschen' => $mappe,
    'alt' => $frueher('score_einstellungen', 'verlauf_tage')], 7200, 400);
// Gemerkte Angaben nie kürzer als der Verlauf: Für die Fälle ist der Verlauf auf einen Tag gestellt, danach die Kopplung selbst
$angabe = static function (int $z) use ($pdo, &$nr): void { $pdo->exec("INSERT INTO score_angaben (patient, daten, geaendert) VALUES ('p" . ++$nr . "', 'geheim', $z)"); };
foreach ([[[], 729, 1], [[], 731, 0], [['fragebogen.scores_angaben' => 10], 700, 1], [['fragebogen.scores_angaben' => 10, 'fragebogen.scores_verlauf' => 20], 15, 1], [['fragebogen.scores_angaben' => 10, 'fragebogen.scores_verlauf' => 20], 21, 0],
    [['fragebogen.scores_angaben' => 10, 'fragebogen.scores_verlauf' => 0], 4000, 1], [['fragebogen.scores_angaben' => 0, 'fragebogen.scores_verlauf' => 20], 4000, 1], [['fragebogen.scores_angaben' => 900, 'fragebogen.scores_verlauf' => 20], 800, 1],
    [null, 4000, 1], ['kein json', 4000, 1], [['fragebogen.scores_angaben' => 'x'], 4000, 1], [['fragebogen.scores_verlauf' => 'x'], 4000, 1]] as [$w, $tage, $soll]) {
    $pdo->exec('DELETE FROM score_angaben'); fristen_attrappe($w); $angabe($jetzt - $tage * 86400); $mappe(); check($zahl('score_angaben')() === $soll, 'Angaben: ' . json_encode($w) . " nach $tage Tagen");
}
// Frühere Werte: Angaben so lange wie das Längere von Verlauf und Vorbelegen; Zurückgezogenes nie länger als Abgelaufenes
fristen_attrappe();
foreach ([[['verlauf_tage' => 100, 'angaben_tage' => 50], 100], [['verlauf_tage' => 100, 'angaben_tage' => 300], 300], [['angaben_tage' => 1000], 1000], [['angaben_tage' => 90], 730], [[], null]] as [$d, $soll]) {
    Speicher::setzen('score_einstellungen', (string)json_encode($d)); check(Aufbewahrung::bisher('scores_angaben') === $soll, 'früher: ' . json_encode($d));
}
Scores::einstellungenSpeichern(['angaben_tage' => '40']); check(json_decode(Speicher::wert('score_einstellungen'), true) === ['angaben_tage' => 40, 'kuerzel' => 'SCORE'], 'ohne früheren Wert kommt beim Speichern keiner dazu');
Speicher::setzen('score_einstellungen', ''); 
foreach ([3 => 3, 7 => null, 50 => null] as $w => $soll) { Speicher::setzen('einstellungen', (string)json_encode(['abgelaufen_tage' => $w])); check(Aufbewahrung::bisher('zurueckgezogen') === $soll, "zurückgezogen bei $w"); }
Einladungen::einstellungenSpeichern('ablage', []); check(Aufbewahrung::bisher('abgelaufen') === 50, 'bleibt beim Speichern der übrigen Einstellungen'); Speicher::setzen('einstellungen', '');

// Datenschutz-Unterschriften folgen der Frist der Einwilligungen in der Signatur
Speicher::setzen('ds_monate', '12');
$ds = static function (string $ende) use ($pdo, &$nr): void { $pdo->prepare('INSERT INTO datenschutz (einladung, unterschrieben) VALUES (?, ?)')->execute(['d' . ++$nr, strtotime($ende . ' -12 months')]); };
foreach ([[[], '-360 days', 1], [[], '-370 days', 0], [['signatur.einwilligungen' => 3], '-1000 days', 1], [['signatur.einwilligungen' => 3], '-1110 days', 0], [['signatur.einwilligungen' => 0], '-9 years', 1], [null, '-9 years', 1], [['signatur.einwilligungen' => 'x'], '-9 years', 1]] as [$w, $ende, $soll]) {
    $pdo->exec('DELETE FROM datenschutz'); fristen_attrappe($w); $ds($ende); Datenschutz::aufraeumen($jetzt); check($zahl('datenschutz')() === $soll, 'Datenschutz: ' . json_encode($w) . " $ende");
}
// An keinem Tag wird etwas gelöscht, was vor den zentralen Fristen noch geblieben wäre (Monatsenden)
fristen_attrappe();
foreach ([1, 12] as $m) for ($t = strtotime('2027-02-20 12:00'), $i = 0; $i < 50; $i++, $t = strtotime('+1 day', $t)) {
    Speicher::setzen('ds_monate', (string)$m); $pdo->exec('DELETE FROM datenschutz');
    $pdo->prepare('INSERT INTO datenschutz (einladung, unterschrieben) VALUES (?, ?)')->execute(['d' . ++$nr, strtotime("-$m months", $t) - 365 * 86400]);
    Datenschutz::aufraeumen($t); check($zahl('datenschutz')() === 1, "Datenschutz, $m Monate, am " . date('Y-m-d', $t) . ' zu früh gelöscht');
}
// Offenes Warnzeichen schützt auch bei kürzester Frist; die Kopie der Lehranmeldung ist fest
fristen_attrappe(['fragebogen.abgelegt' => 1, 'fragebogen.ohne_patient' => 7]); $leer('einladungen')();
$neu(['status' => 'abgelegt', 'abgelegt' => 5, 'warn' => Warnzeichen::OFFEN]); $neu(['status' => 'ausgefuellt', 'vertretung' => FesteLinks::MARKE, 'ausgefuellt' => 5, 'warn' => Warnzeichen::OFFEN]); $auf(); check($zahl('einladungen')() === 2, 'Warnzeichen');
check($f->regel('lehranmeldung')['vorgabe'] === Lehranmeldung::KOPIE_TAGE, 'fristen.json und Lehranmeldung::KOPIE_TAGE');

// Übersicht: wie bisher, auf Wunsch mit Anzahl und Platz
fristen_attrappe(); $leer('einladungen')(); $leer('score_angaben')(); $leer('datenschutz')(); $leer('score_ergebnisse')();
$z = Auskunft::sammeln()['fristen'];
check(array_slice(array_column($z, 'nach'), 0, 7) === ['30 Tagen', '30 Tagen', '7 Tagen', '90 Tagen', '730 Tagen', '730 Tagen', '1 Jahr nach dem Ablauf'] && array_filter(array_column($z, 'zahlen')) === [], json_encode($z, JSON_UNESCAPED_UNICODE));
Lehranmeldung::$austausch = "$dir/personal"; check(in_array('fragebogen.lehranmeldung', array_column(Auskunft::sammeln()['fristen'], 'kennung'), true), 'Kopie der Lehranmeldung nur mit Personal');
$a = $neu(['status' => 'abgelegt', 'abgelegt' => $jetzt - 3 * 86400, 'antworten' => str_repeat('x', 500)]); $neu(['status' => 'abgelegt', 'abgelegt' => $jetzt - 9 * 86400]); $neu(['status' => 'ausgefuellt', 'ausgefuellt' => $jetzt]);
$pdo->exec("INSERT INTO anlagen (id, einladung, quelle, stand, pdf, groesse, erstellt) VALUES ('a1', '$a', 'b', 'neu', 1, 50000, $jetzt)");
$neu(['status' => 'ausgefuellt', 'vertretung' => FesteLinks::MARKE, 'ausgefuellt' => $jetzt - 86400]); $angabe($jetzt - 5); $ds('-5 days'); $ds('+5 days');
putenv('PRAXISHERZ_ZAHLEN=1'); $z = array_column(array_filter(Auskunft::sammeln()['fristen'], static fn($x) => isset($x['kennung'])), 'zahlen', 'kennung'); putenv('PRAXISHERZ_ZAHLEN');
check($z['fragebogen.abgelegt']['anzahl'] === 2 && $z['fragebogen.abgelegt']['bytes'] > 52000 && ((array)$z['fragebogen.abgelegt']['weg'])[7] === 1 && $z['fragebogen.ohne_patient']['anzahl'] === 1 && $z['fragebogen.scores_angaben']['anzahl'] === 1
    && $z['fragebogen.datenschutz']['anzahl'] === 1 && $z['fragebogen.abgelaufen']['anzahl'] === 0, json_encode($z));
echo "Fragebogen: Löschfristen in Ordnung.\n";
