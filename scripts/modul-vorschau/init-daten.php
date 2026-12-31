<?php
// „Daten prüfen“ in der Vorschau: Fragebogen mit einem laufenden Briefkasten verbinden, ein Tablet koppeln, Max Mustermann (erfunden) privat versichert mit offenen Fragen.
// Aufruf nach init.php: php scripts/modul-vorschau/init-daten.php <Ordner der Module> <Adresse des Briefkastens> <Verbindungsschlüssel>  (genutzt von tests/browser/test_daten_pruefen.py)
// Ausgabe: JSON {koppel: Link für das Tablet, tablet: Kennung}. Mit „pvs“ als zweitem Argument legt es einen Bogen mit Einwilligungstext der Verrechnungsstelle an. Mit „melden“ als zweitem Argument übernimmt es nur die Meldungen der Module ins Verzeichnis und gibt Max aus.
$root = dirname(__DIR__, 2);
[, $module, $was] = $argv;
require $root . '/core/php/modul/Praxisherz.php';
spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
$v = Praxisherz\Core\Verzeichnis::class;
$v::$ordner = "$module/patienten"; $v::$meldungen = "$module/meldungen"; $v::$nurLesen = false; $v::zuruecksetzen();
if (!is_dir("$module/meldungen")) mkdir("$module/meldungen", 0770);
$rid = (int)$v::nachPatientennummer('4711')['rid'];
if ($was === 'melden') {
    $v::$besitzerVon = static fn() => 'fragebogen';
    $v::meldungen(['fragebogen']);
    $e = $v::eintrag($rid);
    echo json_encode(array_intersect_key($e, array_flip(['handy', 'email', 'rechnung', 'geprueft', 'versicherung'])) + ['einw' => array_map(static fn($x) => [$x['stand'], $x['schriftlich']], $v::einwilligungen($e))]);
    exit;
}
if ($was === 'pvs') {       // eingeschalteter Aufnahmebogen mit erfundenem Einwilligungstext der Verrechnungsstelle; Versicherung noch unbekannt: Das Tablet fragt sie, erst mit „Privat“ kommen Text und Unterschrift
    $v::versicherungSetzen($rid, '', 'Vorschau');
    require $root . '/modules/fragebogen/src/bootstrap.php';
    PraxisherzFragebogen\Speicher::$data = "$module/fragebogen";
    $text = "Sehr geehrte Patientin, sehr geehrter Patient,\n\ndie Beispiel PVS (erfunden), Musterstraße 1, 12345 Musterstadt, rechnet die Leistungen der Praxis ab. Dafür gibt die Praxis Name, Anschrift, Geburtsdatum, Diagnosen und Leistungen weiter.\n\n"
        . implode("\n\n", array_map(static fn($n) => "$n. Dieser Absatz ist erfunden und steht für eine Bestimmung der Verrechnungsstelle. Er beschreibt, welche Daten sie erhält, wozu sie diese verwendet und wie lange sie diese aufbewahrt.", range(1, 9)))
        . "\n\nSie können Ihre Einwilligung jederzeit für die Zukunft widerrufen. Letzter Satz des Textes.";
    PraxisherzFragebogen\Boegen::speichern(0, 'Aufnahmebogen Privat', '', true, PraxisherzFragebogen\Boegen::pruefen(['bausteine' => [['id' => 'pvsinfo', 'typ' => 'info', 'frage' => 'Einwilligung in die Abrechnung', 'text' => $text],
        ['id' => 'pvs', 'typ' => 'janein', 'frage' => 'Ich willige in die Weitergabe meiner Daten an die Beispiel PVS und die Abrechnung durch sie ein und entbinde die Praxis insoweit von der Schweigepflicht.'],
        ['id' => 'pvssign', 'typ' => 'unterschrift', 'frage' => 'Ihre Unterschrift dazu', 'wenn' => ['id' => 'pvs', 'wert' => 'ja']]]]), 'Vorschau');
    echo '{}';
    exit;
}
$v::speichern($rid, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'tel' => ['030 1234580', '0151 23456789'], 'tel_art' => ['Privat', ''], 'handy' => '0151 23456789', 'email' => 'max@example.org'], 'patient', 'Vorschau');
$v::versicherungSetzen($rid, 'privat', 'Vorschau');
require $root . '/modules/fragebogen/src/bootstrap.php';
use PraxisherzFragebogen\{Einladungen, Postfach, Speicher, Tablets};
Speicher::$data = "$module/fragebogen";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$module/verbindungen", "$module/schluessel");
foreach (Speicher::pdo()->query("SELECT id FROM einladungen WHERE status IN ('neu', 'offen')")->fetchAll(PDO::FETCH_COLUMN) as $id) Einladungen::zurueckziehen($id);   // erfundene Einladungen ohne Briefkasten
Postfach::einrichten($k, $was, $argv[3]);
$id = Tablets::anlegen($k, 'iPad Anmeldung');
$s = Einladungen::abgleichen($k, 'Praxis Dr. Beispiel');
if (!$s['ok']) { fwrite(STDERR, $s['meldung'] . "\n"); exit(1); }
echo json_encode(['koppel' => Tablets::koppelLink($k, Tablets::eins($id)), 'tablet' => $id]);
