<?php
declare(strict_types=1);
// Vorschau „Blutabnahme mit Zusatzwerten“: nach init.php und scripts/kasse-vorschau/init.php aufrufen (VORSCHAU_DATEN = Ordner der Module, VORSCHAU_KASSE = Ordner der Kasse, beide auch für den Server). Heute und am
// nächsten Praxistag Blutabnahmen mit und ohne Zusatzwerte. Ausgabe: Nummer des Termins von Max Mustermann heute. Nur erfundene Daten.
use PraxisherzKalender\{Laborauftrag, Laborliste, Laborwunsch, Speicher, Terminarten, Termine, Zeit};
$ziel = (string)getenv('VORSCHAU_DATEN'); $kassenordner = (string)getenv('VORSCHAU_KASSE'); $wurzel = dirname(__DIR__, 2);
require_once $wurzel . '/core/php/modul/Praxisherz.php';
require_once $wurzel . '/modules/kasse/src/bootstrap.php';
require_once $wurzel . '/modules/kalender/src/bootstrap.php';
date_default_timezone_set('Europe/Berlin');
foreach (["$ziel/austausch/kalender_kasse", "$kassenordner/austausch/kasse_signatur", "$kassenordner/austausch/fragebogen_kasse"] as $o) if (!is_dir($o)) mkdir($o, 0770, true);
Laborauftrag::$austausch = PraxisherzKasse\Laborauftraege::$austausch = "$ziel/austausch/kalender_kasse";
PraxisherzKasse\Versand::$austausch = "$kassenordner/austausch/fragebogen_kasse"; PraxisherzKasse\Versand::$austauschSignatur = "$kassenordner/austausch/kasse_signatur"; PraxisherzKasse\Vertraege::$austauschSono = '/nirgends';
PraxisherzKasse\Suite::$helper = $wurzel . '/core/php/modul/Praxisherz.php'; PraxisherzKasse\Suite::$data = $kassenordner;
$app = ks_app();
$pakete = new PraxisherzKasse\Laborpakete($app->db);
foreach (['gu' => 'Blutfette, Zucker', 'kontrolle' => 'HbA1c, Kreatinin, Urin'] as $id => $text) {
    $a = array_column($pakete->uebersicht()['anlaesse'], null, 'id')[$id];
    $pakete->handeln(['was' => 'anlass_speichern', 'id' => $id, 'stand' => $a['stand'], 'name' => $a['name'], 'frei' => $a['frei'], 'pakete' => $a['pakete'], 'kasse' => $text]);
}
$app->vertraegeAbgleichen();
PraxisherzKasse\Laboranlaesse::listeSchreiben($app->db);

PraxisherzPatienten::$ordner = "$ziel/patienten"; Speicher::$data = "$ziel/kalender"; Speicher::zuruecksetzen();
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'], "$ziel/verbindungen", "$ziel/schluessel");
(new PDO("sqlite:$ziel/patienten/patienten.sqlite"))->exec("UPDATE patienten SET geschlecht = 'male' WHERE nummer = '4711'");
$art = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'farbe' => '7', 'symbol' => 'tropfen']);
Speicher::tun('UPDATE terminarten SET labor = 1, aktiv = 1 WHERE kennung = ?', [$art]);
$wunsch = static fn(string $anlass, array $ids, string $vers = 'hzv'): array => ['stand' => '', 'anlass' => ['id' => $anlass, 'name' => Laborauftrag::liste()['anlaesse'][$anlass]['name']], 'versicherung' => $vers, 'frei' => '',
    'pakete' => array_map(static fn(string $p): array => array_intersect_key(Laborauftrag::liste()['pakete'][$p], ['id' => 1, 'name' => 1, 'rechnung' => 1, 'preis_cents' => 1]), $ids)];
$max = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$morgen = Laborliste::vorgabe($k); $heute = Zeit::heute(); $erster = 0;
foreach ([[$heute, '08:20', $max, $wunsch('gu', ['leber-niere', 'vitamin-d'])],
    [$morgen, '08:00', ['nummer' => '', 'vorname' => 'Nora', 'nachname' => 'Beispiel', 'geburtsdatum' => '1964-02-11'], $wunsch('gu', ['langzeitzucker'])],
    [$morgen, '08:10', ['nummer' => '', 'vorname' => 'Heinz', 'nachname' => 'Beispiel', 'geburtsdatum' => '1951-08-14'], $wunsch('gu', ['leber-niere', 'vitamin-d', 'schilddruese'], 'kasse')],
    [$morgen, '08:20', ['nummer' => '', 'vorname' => 'Paul', 'nachname' => 'Probe', 'geburtsdatum' => '1949-06-30'], $wunsch('kontrolle', [])],
    [$morgen, '08:30', ['nummer' => '', 'vorname' => 'Ute', 'nachname' => 'Muster', 'geburtsdatum' => '1977-09-05'], null]] as [$tag, $uhr, $p, $w]) {
    $id = Termine::vergeben($k, ['terminart' => $art, 'tag' => $tag, 'uhr' => $uhr, 'patient' => $p, 'einschieben' => '1', 'mehr' => '1', 'schon' => '1'], 'Carla Muster')['id'];
    $erster = $erster ?: $id;
    if ($w) Laborwunsch::uebernehmen($k, $id, $w, Zeit::jetzt());
}
Laborauftrag::abgleichen($k);
echo $erster, "\n";
