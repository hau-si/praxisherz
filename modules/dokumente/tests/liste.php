<?php
declare(strict_types=1);
// „Auf die Liste“ für den nächsten Kontakt: Vorschlag aus dem Dokument, Stand aus kontaktliste.json der Basis. Nur erfundene Daten.
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Dokumente, Liste, Speicher};
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/dokumente-liste-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'spool'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/spool"]]));
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', [], "$dir/verbindungen", "$dir/schluessel");
Speicher::$data = "$dir/daten";

// Stand der Basis
$datei = "$dir/spool/kontaktliste.json";
$stand = static function (string $roh, int $id = 7) use ($datei): bool { file_put_contents($datei, $roh); Liste::vergessen(); return Liste::offen($id); };
$v = static fn(array $vorgaenge, int $format = 1): string => (string)json_encode(['format' => $format, 'vorgaenge' => (object)$vorgaenge]);
check(!Liste::offen(7), 'ohne Datei keine Marke');
check($stand($v(['7' => ['stand' => 'offen', 'marke' => '1.1', 'zeit' => 1, 'wer' => '']])) && !Liste::offen(8) && !Liste::offen(70), 'offen, nur dieses Dokument');
check(!$stand($v(['7' => ['stand' => 'erledigt', 'marke' => '1.2', 'zeit' => 2, 'wer' => 'Carla Muster']])), 'abgehakt: keine Marke');
check($stand($v(['7' => ['stand' => 'offen', 'marke' => '1.3', 'zeit' => 3, 'wer' => '']])), 'Haken zurückgenommen: Marke wieder da');
foreach (['{"format":1', '[]', '{"format":1,"vorgaenge":"x"}', '{"format":1,"vorgaenge":{"7":"offen"}}', $v(['7' => ['stand' => 'offen']], 2)] as $kaputt) check(!$stand($kaputt), "unlesbar: $kaputt");
rename($datei, "$dir/echt.json"); file_put_contents("$dir/echt.json", $v(['7' => ['stand' => 'offen']])); symlink("$dir/echt.json", $datei); Liste::vergessen();
check(!Liste::offen(7), 'kein Verweis');
unlink($datei);

// Vorschlag
$id = Dokumente::anlegen('upload', dk_text_pdf([['Brief']]), 'a.pdf');
$setzen = static function (array $f, array $tun = []) use ($id): array { Dokumente::setzen($id, $f + ['kern' => (string)json_encode(Dokumente::kernPruefen(['zu_tun' => $tun]))]); return Liste::vorschlag(Dokumente::eins($id)); };
$s = $setzen(['art' => 'facharzt', 'kurz' => 'Kardiologie', 'betreff' => 'Echo ohne Befund', 'dringend' => 0]);
check($s === ['text' => 'Echo ohne Befund', 'auswahl' => [], 'aendern' => true, 'dringend' => false, 'woher' => 'Facharztbrief, Kardiologie'], 'ohne „zu tun“ der Betreff: ' . json_encode($s));
$s = $setzen(['dringend' => 1], ['Kalium kontrollieren']);
check($s['text'] === 'Kalium kontrollieren' && $s['auswahl'] === [] && $s['aendern'] && $s['dringend'], 'ein „zu tun“, dringend');
$s = $setzen([], ['Kalium kontrollieren', 'EKG schreiben', 'Impfpass ansehen']);
check($s['auswahl'] === ['Kalium kontrollieren', 'EKG schreiben', 'Impfpass ansehen'], 'mehrere einzeln');
$anna = ['login' => 'anna', 'name' => 'Anna Beispiel'];
Dokumente::aufgabeNeu($id, 'EKG schreiben', '', '', $anna, []);
check($setzen([], ['Kalium kontrollieren', 'EKG schreiben', 'Impfpass ansehen'])['auswahl'] === ['Kalium kontrollieren', 'Impfpass ansehen'], 'schon als Aufgabe vergeben: nicht noch einmal');
$s = $setzen([], ['EKG schreiben']);
check($s['text'] === 'Echo ohne Befund' && $s['auswahl'] === [], 'alles vergeben: Betreff');
$s = $setzen(['art' => 'sonstiges', 'kurz' => '', 'absender' => '', 'betreff' => '']);
check($s['text'] !== '' && $s['woher'] === '', 'ohne Betreff der Titel, Herkunft leer (Basis schreibt „Dokument“)');
echo "dokumente: Liste ok\n";
