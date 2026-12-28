<?php
declare(strict_types=1);
// Feste Dateien der Module (\PraxisherzDatei, core_api 6): lange im Browser mit ?v=, ETag und 304, gepackt nur Text, nur erlaubte Endungen.
// Außerdem: jedes Modul liefert seine Dateien über diesen Baustein und vor jeder anderen Arbeit aus.
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void { global $fehler; if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); } }

$ordner = sys_get_temp_dir() . '/ph-datei-' . bin2hex(random_bytes(4));
mkdir($ordner);
$js = str_repeat("console.log('Praxisherz');\n", 200);
file_put_contents("$ordner/app.js", $js);
file_put_contents("$ordner/klein.css", 'body{margin:0}');
file_put_contents("$ordner/geheim.php", '<?php echo 1;');
file_put_contents("$ordner/drucker.ppd", "*PPD-Adobe: \"4.3\"\n");
$summe = PraxisherzDatei::pruefsumme("$ordner/app.js");
pruefe(preg_match('/^[0-9a-f]{8}$/D', $summe) === 1 && $summe === substr(md5($js), 0, 8), 'Prüfsumme');

// Mit passender Prüfsumme: ein Jahr gültig, gepackt, Vary; ohne oder mit anderer nur eine Stunde.
[$s, $k, $inhalt] = PraxisherzDatei::antwort($ordner, 'app.js', ['css', 'js'], $summe, '', '', 'gzip, deflate, br, zstd');
pruefe($s === 200 && $k['Cache-Control'] === PraxisherzDatei::LANG && ($k['Content-Encoding'] ?? '') === 'gzip' && gzdecode($inhalt) === $js
    && $k['Vary'] === 'Accept-Encoding' && $k['Content-Type'] === 'text/javascript; charset=utf-8' && $k['X-Content-Type-Options'] === 'nosniff', 'app.js mit Prüfsumme');
[$s, $k2, $roh] = PraxisherzDatei::antwort($ordner, 'app.js', ['css', 'js'], 'deadbeef', '', '', '');
pruefe($s === 200 && $k2['Cache-Control'] === PraxisherzDatei::KURZ && !isset($k2['Content-Encoding']) && $roh === $js && $k2['ETag'] !== $k['ETag'], 'fremde Prüfsumme, ungepackt');
pruefe(PraxisherzDatei::antwort($ordner, 'app.js', ['js'], '2.0.0', '2.0.0')[1]['Cache-Control'] === PraxisherzDatei::LANG, 'Version des Moduls als ?v=');
pruefe(PraxisherzDatei::antwort($ordner, 'app.js', ['js'], '', '')[1]['Cache-Control'] === PraxisherzDatei::KURZ, 'ohne ?v= lange gültig');
// Gleicher ETag ⇒ 304 ohne Inhalt (auch in einer Liste); gzip;q=0 heißt ungepackt; kleine Dateien bleiben ungepackt.
[$s, $k3, $leer] = PraxisherzDatei::antwort($ordner, 'app.js', ['js'], $summe, '', 'W/"x", ' . $k['ETag'], 'gzip');
pruefe($s === 304 && $leer === '' && $k3['ETag'] === $k['ETag'], '304 bei gleichem ETag');
pruefe(!isset(PraxisherzDatei::antwort($ordner, 'app.js', ['js'], '', '', '', 'gzip;q=0, deflate')[1]['Content-Encoding']), 'gzip;q=0');
pruefe(!isset(PraxisherzDatei::antwort($ordner, 'klein.css', ['css'], '', '', '', 'gzip')[1]['Content-Encoding']), 'kleine Datei gepackt');
// Nur erlaubte Endungen, nur Namen ohne Pfad; ppd als Anhang.
foreach ([['geheim.php', ['css', 'js', 'php']], ['app.js', ['css']], ['../app.js', ['js']], ['fehlt.js', ['js']], ['.app.js', ['js']]] as [$name, $arten]) {
    pruefe(PraxisherzDatei::antwort($ordner, $name, $arten)[0] === 404, "nicht abgewiesen: $name");
}
$ppd = PraxisherzDatei::antwort($ordner, 'drucker.ppd', ['ppd'], '', '', '', 'gzip');
pruefe($ppd[0] === 200 && $ppd[1]['Content-Disposition'] === 'attachment; filename="drucker.ppd"' && !isset($ppd[1]['Content-Encoding']), 'ppd');
foreach (['app.js', 'klein.css', 'geheim.php', 'drucker.ppd'] as $f) unlink("$ordner/$f");
rmdir($ordner);

// Jedes Modul mit Webseite: Dateien über PraxisherzDatei, gleich nach dem Laden der Modulhilfe (vor Rechten, Datenbank und Seiten); core_api 6.
$wurzel = dirname(__DIR__, 2);
foreach (glob("$wurzel/modules/*/public/index.php") as $router) {
    $id = basename(dirname($router, 2));
    $text = (string)file_get_contents($router);
    $senden = strpos($text, 'PraxisherzDatei::senden(');
    pruefe($senden !== false, "$id: Dateien nicht über PraxisherzDatei");
    pruefe(!str_contains($text, "header('Cache-Control: private, max-age=3600');\n        readfile(\$file);"), "$id: alte Dateiauslieferung");
    pruefe(preg_match('/^core_api = "([6-9]|[1-9][0-9])"$/m', (string)file_get_contents(dirname($router, 2) . '/module.toml')) === 1, "$id: core_api ab 6 fehlt");
    // Vor dem Datei-Zweig nur das Laden der Modulhilfe, keine Rechte- oder Datenprüfung
    $davor = substr($text, 0, (int)$senden);
    $nachTry = substr($davor, (int)strrpos($davor, "\ntry {\n"));
    pruefe($id === 'kasse' || substr_count($nachTry, ';') <= 2, "$id: Arbeit vor der Dateiauslieferung: " . trim($nachTry));
}

if ($fehler) { fwrite(STDERR, "$fehler Fehler\n"); exit(1); }
echo "PraxisherzDatei: Zwischenspeicher, ETag, Packen, Auswahl und alle Module in Ordnung.\n";
