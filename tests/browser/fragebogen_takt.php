<?php
declare(strict_types=1);
// Das Modul Fragebogen auf den Ordnern der Vorschau, wie sein minütlicher Dienst (lib/haken.php abgleich): Bögen anbieten, Aufträge des Kalenders verschicken, Antworten vom Briefkasten
// holen und zurückgeben. Für tests/browser/test_erstvorstellung.py; nur erfundene Daten, SMS landen im Ordner fragebogen-ausgang.
// Aufruf: php tests/browser/fragebogen_takt.php <Ordner der Vorschau> [<Adresse des Briefkastens> <Verbindungsschlüssel>]; mit Adresse wird zuerst verbunden.
$root = dirname(__DIR__, 2); $o = $argv[1];
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/modules/fragebogen/src/bootstrap.php';
use PraxisherzFragebogen\{Einladungen, Kurzbogen, Postfach, Speicher};
Speicher::$data = "$o/fragebogen"; Kurzbogen::$kalender = "$o/austausch/fragebogen_kalender"; Kurzbogen::$austausch = "$o/austausch/fragebogen_telefon";
PraxisherzPatienten::$ordner = "$o/patienten"; PraxisherzPatienten::$meldungen = "$o/meldungen";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$o/verbindungen", "$o/schluessel");
if (isset($argv[3])) {
    foreach (['austausch/fragebogen_kalender', 'austausch/fragebogen_kalender/antworten', 'fragebogen-ausgang'] as $d) if (!is_dir("$o/$d")) mkdir("$o/$d", 0770, true);
    $f = "$o/verbindungen/fragebogen.json"; $v = is_file($f) ? (array)json_decode((string)file_get_contents($f), true) : [];
    file_put_contents($f, json_encode(['nachrichten' => ['ausgang' => "$o/fragebogen-ausgang", 'sms' => true, 'mail' => false], 'texte' => ['rueck' => 0, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]] + $v));
    $k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$o/verbindungen", "$o/schluessel");
    foreach (Speicher::pdo()->query("SELECT id FROM einladungen WHERE status IN ('neu', 'offen')")->fetchAll(PDO::FETCH_COLUMN) as $id) Einladungen::zurueckziehen((string)$id);
    Postfach::einrichten($k, $argv[2], $argv[3]);
}
$n = Kurzbogen::fuerKalender(static function () use ($k): int { Kurzbogen::bereitstellen($k); $n = Kurzbogen::auftraege($k, 'Praxis Dr. Beispiel'); Kurzbogen::aenderungen($k); return $n; });
$s = Einladungen::abgleichen($k, 'Praxis Dr. Beispiel');
Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::melden($k));
echo json_encode(['geschickt' => $n, 'ok' => $s['ok'], 'neu' => $s['neu'], 'meldung' => $s['meldung'] ?? '',
    'sms' => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$o/fragebogen-ausgang/*.json") ?: []),
    'einladungen' => Speicher::pdo()->query("SELECT name, nummer, status, geb_ok FROM einladungen ORDER BY erstellt DESC, rowid DESC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC)]);
