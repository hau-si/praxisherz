<?php
declare(strict_types=1);
// Bilder aus Patientensicht (scripts/bildschirmfotos.sh): eine Kopie des Moduls Fragebogen mit dem laufenden Briefkasten verbinden, einen Aufnahmebogen
// für Max Mustermann (erfunden) schicken und ein Tablet mit „Daten prüfen“ bereitstellen.
// Aufruf: php scripts/modul-vorschau/init-patient.php <Ordner der Kopie> <Adresse des Briefkastens> <Verbindungsschlüssel>; Ausgabe: JSON {bogen: Link, tablet: Link}
$root = dirname(__DIR__, 2);
[, $module, $briefkasten, $geheim] = $argv;
require $root . '/core/php/modul/Praxisherz.php';
spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
$v = Praxisherz\Core\Verzeichnis::class;
$v::$ordner = "$module/patienten"; $v::$meldungen = "$module/meldungen"; $v::$nurLesen = false; $v::zuruecksetzen();
require $root . '/modules/fragebogen/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Daten, Einladungen, Postfach, Speicher, Tablets};
Speicher::$data = "$module/fragebogen";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$module/verbindungen", "$module/schluessel");
foreach (Speicher::pdo()->query("SELECT id FROM einladungen WHERE status IN ('neu', 'offen')")->fetchAll(PDO::FETCH_COLUMN) as $id) Einladungen::zurueckziehen((string)$id);
Postfach::einrichten($k, $briefkasten, $geheim);
$tablet = Tablets::anlegen($k, 'iPad Anmeldung');
// Tablet mit einem Code früherer Art (gilt weiter, der Link öffnet es gleich); einen neuen Code müsste erst ein Gerät einlösen, bevor ein Auftrag dorthin darf
Speicher::pdo()->prepare('UPDATE tablets SET gesehen = CAST(? AS INTEGER) WHERE id = ?')->execute([time(), $tablet]);
Einladungen::abgleichen($k, 'Praxis Dr. Beispiel');
$bogen = array_values(array_filter(Boegen::alle(), static fn(array $b): bool => $b['titel'] === 'Aufnahmebogen' && $b['aktiv']))[0]['id'];
$e = Einladungen::anlegen($k, (int)$bogen, ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'email' => 'max@example.org', 'nummer' => '4711'], false, 'Anna Beispiel');
Einladungen::wegMerken($e['id'], 'email');
Daten::starten($k, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 'tablet:' . $tablet, 'Anna Beispiel', 'Praxis Dr. Beispiel');
$s = Einladungen::abgleichen($k, 'Praxis Dr. Beispiel');
if (!$s['ok']) { fwrite(STDERR, $s['meldung'] . "\n"); exit(1); }
echo json_encode(['bogen' => Einladungen::link($k, (array)Einladungen::eins($e['id'])), 'tablet' => str_replace('#e.', '#', Tablets::koppelLink($k, (array)Tablets::eins($tablet)))]);
