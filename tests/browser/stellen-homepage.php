<?php
declare(strict_types=1);
// Hilfe für test_stellen_homepage.py: erfundene Stellen und Lehrplätze aus dem Modul Personal über das Modul Homepage an das nachgebaute
// WordPress übertragen („vorbereiten“), Bewerbungen abholen und in Personal übernehmen („abholen“, gibt JSON aus).
// Aufruf: php tests/browser/stellen-homepage.php <Ordner> <Port> vorbereiten|abholen
$root = dirname(__DIR__, 2);
[, $dir, $port, $was] = $argv;
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/modules/personal/src/bootstrap.php';
require $root . '/modules/homepage/src/bootstrap.php';
use PraxisherzHomepage\{Bewerbungen as Abholen, Homepage, Speicher as HpSpeicher};
use PraxisherzPersonal\{Bewerbungen, Lehrpraxis, Speicher, Verdacht};

foreach (['homepage', 'schluessel', 'austausch/bewerbung', 'fragebogen'] as $o) if (!is_dir("$dir/$o")) mkdir("$dir/$o", 0700, true);
if (!is_file("$dir/schluessel/homepage.key")) file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
HpSpeicher::$data = "$dir/homepage";
Speicher::$data = "$dir/personal";
Abholen::$austausch = Bewerbungen::$austausch = "$dir/austausch";
Lehrpraxis::$austausch = "$dir/fragebogen";
$k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");
if ($was === 'vorbereiten') {
    Bewerbungen::stelleSpeichern(0, Bewerbungen::VORLAGEN['mfa'] + ['stunden' => '20–38 Stunden', 'kontakt' => 'Dr. med. Erika Beispiel', 'online' => 1]);
    Bewerbungen::fertigeStellen();
    foreach (Bewerbungen::stellen() as $s) Bewerbungen::stelleOnline($s['id'], true);
    foreach (array_keys(Lehrpraxis::ARTEN) as $art) Lehrpraxis::platzAn($art, true);
    $schluessel = bin2hex(random_bytes(32));
    file_put_contents("$dir/wp-optionen.json", json_encode(['praxisherz_hinweise_schluessel' => $schluessel]));
    Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
    Abholen::praxisMerken(['name' => 'Praxis Dr. med. Erika Beispiel', 'street' => 'Beispielweg 1', 'city' => '12345 Musterstadt']);
    $s = Homepage::uebertragen($k);
    echo json_encode(['ok' => $s['ok'], 'stellen' => array_column(Bewerbungen::stellen(), 'id', 'art')]);
    exit;
}
$s = Abholen::abholen($k);
$post = [];
$n = Bewerbungen::einsammeln(static function (string $an, string $betreff, string $text) use (&$post): void { $post[] = [$an, $betreff]; }, 'Praxis Beispiel');
echo json_encode(['stand' => $s, 'neu' => $n, 'post' => $post, 'personen' => array_map(static fn($p) => Lehrpraxis::person($p['id']), Lehrpraxis::liste()),
    'bewerbungen' => array_map(static fn($b) => $b + ['texte' => Bewerbungen::angabenText($b['angaben'])], Bewerbungen::liste()), 'verdacht' => Verdacht::liste(['akte' => true, 'bewerbungen' => true])], JSON_UNESCAPED_UNICODE);
