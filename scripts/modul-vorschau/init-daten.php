<?php
// „Daten prüfen“ in der Vorschau: Fragebogen mit einem laufenden Briefkasten verbinden, ein Tablet koppeln, Max Mustermann (erfunden) privat versichert mit offenen Fragen.
// Aufruf nach init.php: php scripts/modul-vorschau/init-daten.php <Ordner der Module> <Adresse des Briefkastens> <Verbindungsschlüssel>  (genutzt von tests/browser/test_daten_pruefen.py)
// Ausgabe: JSON {koppel: Link für das Tablet, tablet: Kennung}. Mit „melden“ als zweitem Argument übernimmt es nur die Meldungen der Module ins Verzeichnis und gibt Max aus.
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
