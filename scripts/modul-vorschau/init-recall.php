<?php
// Recall in der Vorschau: Max Mustermann (Nr. 4711) hat eine fällige und eine spätere Erinnerung, Erika Musterfrau (Nr. 815) ist im Verzeichnis, damit sich die Kontrolle
// aus ihrem Brief vormerken lässt; Max ist über HZV versichert (Leistung im Sono). Alles erfunden. Aufruf nach init.php: php scripts/modul-vorschau/init-recall.php <Ordner der Module>  (tests/browser/test_recall_karte.py)
use Praxisherz\Core\{Database, Recall, Verzeichnis, Zeiten};
$root = dirname(__DIR__, 2);
$module = $argv[1];
date_default_timezone_set('Europe/Berlin');
spl_autoload_register(static function (string $c) use ($root): void { if (str_starts_with($c, 'Praxisherz\\Core\\') && is_file($f = $root . '/core/php/' . substr($c, 16) . '.php')) require $f; });
Verzeichnis::$ordner = "$module/patienten";
foreach (['recall', 'dokumente-recall'] as $o) if (!is_dir("$module/$o")) mkdir("$module/$o", 0755);
Recall::$dokumente = "$module/dokumente-recall";
$f = "$module/verbindungen/dokumente.json";
file_put_contents($f, json_encode(['arbeitsplatz' => ['ordner' => "$module/dokumente-recall"]] + (json_decode((string)file_get_contents($f), true) ?: [])));
if (!Verzeichnis::nachPatientennummer('815')) Verzeichnis::speichern(0, ['nummer' => '815', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.08.1955', 'geschlecht' => 'female', 'email' => 'erika@example.org', 'tel' => ['0151 23456780'], 'tel_art' => ['']], 'patient', 'Anna Beispiel');
$db = new Database("$module/recall");
$db->migrate();
$r = new Recall($db, new Zeiten($db), "$module/recall");
$max = (int)Verzeichnis::nachPatientennummer('4711')['rid'];
Verzeichnis::versicherungSetzen($max, 'hzv', 'Anna Beispiel');          // Sono: Kasse „laut Verzeichnis“
$r->vormerken($max, 1, Zeiten::lang(Zeiten::heute()), 'Anna Beispiel');
$r->vormerken($max, 2, Zeiten::lang(Zeiten::plus(Zeiten::heute(), 200)), 'Anna Beispiel');
$r->anlaesseMelden();
