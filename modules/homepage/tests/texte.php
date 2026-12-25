<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Texte und Anzeige auf der Homepage (je Thema der Einstellungen). Gleicher Katalog in Modul und Plugin, Speichern und Zurücksetzen,
// Prüfung im Plugin (nachgebautes WordPress), Vorrang der Kurzcodes, Übernahme des Kastenplatzes, echte Übertragung. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Ansicht, Bewertung, Homepage, Speicher, Texte};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "$msg: " . $e->getMessage()); return; }
    check(false, $msg);
}
$dir = sys_get_temp_dir() . '/hp-texte-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
ini_set('error_log', "$dir/fehler.log");
$server = null;
register_shutdown_function(static function () use ($dir, &$server) {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    Speicher::zuruecksetzen();
    exec('rm -r ' . escapeshellarg($dir));
});
$k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");

// ---- Katalog ----
check(Texte::fuerPlugin() === PRAXISHERZ_TEXTE, 'Kennungen, Standardtexte, Längen und Arten gleich in Modul und Plugin');
check(Texte::EINWILLIGUNG_MIN === PRAXISHERZ_TEXT_EINWILLIGUNG && array_keys(Texte::LAGEN) === PRAXISHERZ_HINWEISE_LAGEN && array_keys(Texte::KATALOG) === array_values(array_diff(array_keys(Texte::TEILE), ['kasten'])), 'Grenzen, Lagen, Teile');
foreach (Texte::felder() as $n => $f) {
    check(mb_strlen($f[1]) <= $f[2] && ($f[1] !== '' || $f[3] === 1), "Standard $n passt");
    check(Texte::pruefen($n, $f[1]) === $f[1], "Standard $n besteht die eigene Prüfung");
    check(Texte::text($n) === $f[1], "vorbelegt: $n");
}

// ---- Modul: speichern, prüfen, zurücksetzen ----
check(json_encode(Texte::fuerHomepage()) === '{"texte":{},"urlaub_anzeige":{"monate":12,"vertretung":true}}', 'ohne Änderung geht nichts hinaus: ' . json_encode(Texte::fuerHomepage()));
check(Texte::speichern('anfrage', ['t' => ['af_fenster' => "  Schreiben\n Sie\u{200B} uns ", 'af_frage_klein' => '', 'af_rezept' => ' ', 'unbekannt' => 'x', 'oe_titel' => 'falscher Teil', 'af_senden' => ['x']]]) === false, 'gespeichert');
check(Texte::text('af_fenster') === 'Schreiben Sie uns' && Texte::text('af_frage_klein') === '' && Texte::text('af_rezept') === 'Rezept' && Texte::text('oe_titel') === 'Öffnungszeiten' && Texte::geaendert('anfrage') === 2, 'eine Zeile, leer erlaubt bzw. Standard');
check((array)Texte::fuerHomepage()['texte'] === ['af_fenster' => 'Schreiben Sie uns', 'af_frage_klein' => ''], 'nur Abweichungen');
wirft(fn() => Texte::speichern('anfrage', ['t' => ['af_fenster' => 'neu', 'af_hinweis' => '<script>']]), 'HTML', 'ohne < und >');
check(Texte::text('af_fenster') === 'Schreiben Sie uns', 'nach einem Fehler nichts gespeichert');
wirft(fn() => Texte::speichern('anfrage', ['t' => ['af_rezept' => str_repeat('ä', 41)]]), 'Länge', '40 Zeichen');
foreach (['', "\u{200B} ", '…', 'ja'] as $leer) {
    wirft(fn() => Texte::speichern('anfrage', ['t' => ['af_einwilligung' => $leer]]), 'Einwilligung der Anfrage nie leer', 'Einwilligung');
    wirft(fn() => Texte::speichern('stellen', ['t' => ['bw_einwilligung' => $leer]]), 'Einwilligung der Bewerbung nie leer', 'Einwilligung');
}
check(Texte::speichern('anfrage', ['t' => ['af_einwilligung' => 'Ich willige in die Übertragung meiner Angaben an die Praxis ein.']]) === true, 'geänderte Einwilligung: Hinweis');
check(Texte::speichern('anfrage', ['t' => ['af_einwilligung' => 'Ich willige in die Übertragung meiner Angaben an die Praxis ein.']]) === false, 'unverändert: kein Hinweis');
check(Texte::speichern('anfrage', ['t' => ['af_einwilligung' => PRAXISHERZ_TEXTE['af_einwilligung'][0], 'af_fenster' => PRAXISHERZ_TEXTE['af_fenster'][0], 'af_frage_klein' => 'Mehreres möglich.']]) === false && Texte::geaendert('anfrage') === 0, 'auf Standard zurückgesetzt');
Texte::speichern('bewertung', ['t' => ['be_knopf' => 'Ihre Meinung', 'af_feedback' => 'Lob und Kritik']]);
check(Bewertung::einstellungen()['text'] === 'Ihre Meinung' && Texte::geaendert('bewertung') === 2 && !isset(((array)Texte::fuerHomepage()['texte'])['be_knopf']), 'Beschriftung der Bewertung an ihrer Stelle');
Bewertung::speichern(false, false);
check(Bewertung::einstellungen() === ['aktiv' => false, 'knopf' => false, 'text' => 'Ihre Meinung'], 'Karte „Praxis bewerten“ behält die Beschriftung');
wirft(fn() => Texte::speichern('urlaub', ['monate' => '25']), 'Zeitraum', '24');
Texte::speichern('urlaub', ['t' => ['ur_titel' => 'Wir machen Urlaub'], 'monate' => '6']);
check(Texte::urlaub() === ['monate' => 6, 'vertretung' => false] && Texte::geaendert('urlaub') === 2, 'Urlaubsliste');
Texte::speichern('urlaub', ['t' => ['ur_titel' => 'Wir machen Urlaub']]);
check(Texte::urlaub() === ['monate' => 6, 'vertretung' => false], 'nur Texte geschickt: Zeitraum und Häkchen bleiben');
wirft(fn() => Texte::speichern('x', []), 'Teil', 'Unbekannt');
wirft(fn() => Texte::speichern('kasten', ['ziel' => '#a', 'lage' => 'vor']), 'Kasten erst nach der Übernahme', 'WordPress');

// ---- Plugin: Standard, eigene Texte, bösartige Werte ----
$schl = base64_encode(hex2bin(PRAXISHERZ_ANFRAGE_SPKI) . "\x04" . str_repeat("\x05", 64));
update_option('praxisherz_anfrage', praxisherz_anfrage_bereinigen(['schluessel' => $schl, 'arten' => ['rezept', 'ueberweisung', 'sonstiges'], 'knopf' => true, 'termin' => 'https://termin.example.org/']));
$std = praxisherz_anfrage_knopf();
foreach (['af_fenster', 'af_frage', 'af_rezept_klein', 'af_abgabe_karte', 'af_hinweis', 'af_einwilligung', 'af_fertig', 'af_fertig_text', 'af_termin_klein'] as $n) check(str_contains($std, esc_html(PRAXISHERZ_TEXTE[$n][0])), "Standard im Formular: $n");
check(str_contains($std, 'Termin · Rezept · Überweisung · Anfrage'), 'Knopf von selbst');
$boese = ['af_fenster' => '"><img src=x onerror=alert(1)>', 'af_knopf' => "Online\u{202E}Anfrage", 'af_rezept' => str_repeat('ü', 500), 'af_hinweis' => ['x'], 'af_frage' => '', 'af_frage_klein' => '', 'af_einwilligung' => ' ',
    'bw_einwilligung' => 'ok', 'af_termin' => "Kaputt\xff", 'af_senden' => '" onclick="x', 'unbekannt' => 'x', 'af_abgabe' => 5, 'af_fertig' => 'Danke &amp; bis bald'];
$t = praxisherz_texte_bereinigen($boese);
check(!isset($t['af_hinweis'], $t['af_frage'], $t['af_einwilligung'], $t['bw_einwilligung'], $t['af_termin'], $t['unbekannt'], $t['af_abgabe']) && !isset($t['af_einwilligung']) && !isset($t['bw_einwilligung']) && !isset($t['unbekannt']) && !isset($t['af_termin'])
    && $t['af_frage_klein'] === '' && mb_strlen($t['af_rezept']) === 40 && $t['af_knopf'] === 'Online Anfrage' && !preg_match('/[<>]/', implode('', $t)), 'Plugin säubert: ' . json_encode($t, JSON_UNESCAPED_UNICODE));
check(praxisherz_texte_bereinigen(null) === [] && praxisherz_texte_bereinigen('x') === [], 'keine Texte');
update_option('praxisherz_texte', $t);
$h = praxisherz_anfrage_knopf();
check(!str_contains($h, '<img') && !str_contains($h, '" onclick="x') && str_contains($h, '&quot; onclick=&quot;x</button>') && str_contains($h, 'Danke &amp; bis bald') && str_contains($h, '<span>Online Anfrage</span>'), 'maskiert ausgegeben');
check(str_contains($h, '<input type="checkbox" name="einwilligung" required> <span>' . esc_html(PRAXISHERZ_TEXTE['af_einwilligung'][0])), 'Einwilligung nie leer, Haken bleibt Pflicht');
check(praxisherz_urlaub_anzeige(['monate' => 99, 'vertretung' => 'nein']) === ['monate' => 12, 'vertretung' => true] && praxisherz_urlaub_anzeige(null) === ['monate' => 12, 'vertretung' => true], 'Urlaubsliste geprüft');
// Texte für das Skript: aus data-texte, sonst Standard
preg_match('/data-texte="([^"]*)"/', $h, $m);
$node = proc_open(['node', '-e', 'const a = require(process.argv[1]); const box = {getAttribute: () => process.argv[2]}; const kaputt = {getAttribute: () => "{x"};'
    . 'process.stdout.write(JSON.stringify([a.textAus(box, "senden", "S"), a.textAus(box, "mehrere", "M"), a.textAus(kaputt, "senden", "S"), a.textAus({getAttribute: () => null}, "senden", "S")]))',
    dirname(__DIR__) . '/wordpress/praxisherz-hinweise/anfrage.js', html_entity_decode($m[1], ENT_QUOTES)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr);
$aus = json_decode((string)stream_get_contents($rohr[1]), true);
$fehler = stream_get_contents($rohr[2]);
proc_close($node);
check($aus === ['" onclick="x', '{n} Anliegen senden', 'S', 'S'], 'Texte im Skript: ' . json_encode($aus) . $fehler);

// Zeichencodes im Text (&quot; bleibt bei esc_attr stehen) dürfen das JSON in den Attributen nicht zerstören
$code = 'Offen &quot;heute&quot; & "morgen" \'x\' &#34;';
update_option('praxisherz_texte', praxisherz_texte_bereinigen(['af_fehler' => $code, 'oe_offen' => $code]));
$offen = praxisherz_oeffnung_bereinigen(['woche' => ['mo' => [['08:00', '12:00']]], 'notdienst' => 'Notdienst &quot;116117&quot;']);
Texte::speichern('oeffnung', ['t' => ['oe_offen' => $code]]);
check(Ansicht::karte($offen) !== '' && preg_match('/data-oeffnung="([^"]*)"/', praxisherz_oeffnung_karte($offen), $m) === 1 && preg_match('/data-oeffnung="([^"]*)"/', Ansicht::karte($offen), $m2) === 1 && $m[1] === $m2[1], 'Karte im Modul und Plugin gleich');
check((json_decode(html_entity_decode($m[1], ENT_QUOTES), true)['texte']['offen'] ?? null) === $code, 'Öffnungszeiten: JSON bleibt lesbar');
preg_match('/data-texte="([^"]*)"/', praxisherz_anfrage_knopf(), $m);
check((json_decode(html_entity_decode($m[1], ENT_QUOTES), true)['fehler'] ?? null) === $code, 'Anfrage: JSON bleibt lesbar');
Texte::speichern('oeffnung', ['t' => ['oe_offen' => '']]);
// Sätze um Vorgangsnummer, weiteres Anliegen, Verschlüsselung und Stellen
update_option('praxisherz_texte', praxisherz_texte_bereinigen(['af_schloss' => '', 'af_nummer' => 'Deine Nummer:', 'af_weiter' => 'Noch etwas', 'af_weiter_klein' => '', 'af_ohne_skript' => 'Ruf uns an.', 'st_kontakt' => 'Frag nach', 'st_alle' => 'Zur Liste']));
$h = praxisherz_anfrage_knopf();
check(str_contains($h, '<p>Deine Nummer: <b class="ph-af-nummer">') && str_contains($h, 'class="ph-af-neu">Noch etwas</button>') && str_contains($h, '<noscript><p class="ph-af-ohne">Ruf uns an.</p>') && !str_contains($h, 'ph-af-schloss') && !str_contains($h, 'ph-af-klein"'), 'weitere Sätze der Anfrage');
foreach (['remove_query_arg' => '"/stellen"', 'add_query_arg' => '"/stellen?ph_stelle=" . $a[1]'] as $f => $r) if (!function_exists($f)) eval("function $f(...\$a) { return $r; }");
update_option('praxisherz_stellen', praxisherz_stellen_bereinigen(['schluessel' => $schl, 'stellen' => [['id' => 7, 'titel' => 'MFA', 'kontakt' => 'Erika Beispiel']]]));
$_GET['ph_stelle'] = '7';
$h = $GLOBALS['wp_kurzcodes']['praxisherz_stellen']([]);
check(str_contains($h, '&larr; Zur Liste</a>') && str_contains($h, '<p>Frag nach Erika Beispiel</p>'), 'weitere Sätze der Stelle: ' . $h);
unset($_GET['ph_stelle']);
delete_option('praxisherz_stellen');

// ---- Angaben am Kurzcode gehen vor ----
$kc = $GLOBALS['wp_kurzcodes'];
update_option('praxisherz_texte', praxisherz_texte_bereinigen(['ur_titel' => 'Wir machen Urlaub', 'ur_vertretung' => 'Es vertritt uns', 'st_titel' => 'Komm ins Team', 'st_leer' => 'Gerade nichts frei', 'oe_titel' => 'Sprechzeiten', 'oe_pause' => 'Kurze Pause']));
update_option('praxisherz_urlaub_anzeige', ['monate' => 1, 'vertretung' => false]);
$tag = static fn(int $n): string => date('Y-m-d', time() + $n * 86400);
update_option('praxisherz_urlaube', [['von' => $tag(5), 'bis' => $tag(9), 'titel' => 'Winter', 'vertretung' => [['name' => 'Praxis Dr. Muster', 'telefon' => '']]], ['von' => $tag(100), 'bis' => $tag(110), 'titel' => 'Sommer', 'vertretung' => []]]);
$h = $kc['praxisherz_urlaube']([]);
check(str_contains($h, 'Wir machen Urlaub') && str_contains($h, 'Winter') && !str_contains($h, 'Sommer') && !str_contains($h, 'Dr. Muster'), 'Urlaub nach Einstellung');
$h = $kc['praxisherz_urlaube'](['titel' => 'Ferien', 'monate' => '12', 'vertretung' => 'ja']);
check(str_contains($h, 'Ferien') && str_contains($h, 'Sommer') && str_contains($h, 'Es vertritt uns Praxis Dr. Muster'), 'Kurzcode geht vor');
check(str_contains($kc['praxisherz_stellen']([]), 'Komm ins Team') && str_contains($kc['praxisherz_stellen']([]), 'Gerade nichts frei') && str_contains($kc['praxisherz_stellen'](['titel' => 'Jobs', 'leer' => 'Nichts']), '<h2>Jobs</h2><p>Nichts</p>'), 'Stellen');
update_option('praxisherz_oeffnung', praxisherz_oeffnung_bereinigen(['woche' => ['mo' => [['08:00', '12:00']]]]));
check(str_contains($kc['praxisherz_oeffnungszeiten']([]), '>Sprechzeiten</h3>') && str_contains($kc['praxisherz_oeffnungszeiten']([]), 'Kurze Pause') && str_contains($kc['praxisherz_oeffnungszeiten'](['titel' => 'Zeiten']), '>Zeiten</h3>')
    && !str_contains($kc['praxisherz_oeffnungszeiten'](['titel' => '']), 'ph-oe-titel'), 'Öffnungszeiten');

// ---- WordPress-Seite: nur noch Schlüssel, Signaturschlüssel, Schalter ----
foreach (['current_user_can' => 'true', 'admin_url' => '"https://www.example.org/wp-admin/" . $a[0]', 'wp_nonce_field' => 'null', 'submit_button' => 'print("<button>" . $a[0] . "</button>")'] as $f => $r) if (!function_exists($f)) eval("function $f(...\$a) { return $r; }");
praxisherz_hinweise_signatur_merken(str_repeat('a', 64));
ob_start(); praxisherz_hinweise_seite(); $wp = (string)ob_get_clean();
check(!str_contains($wp, 'name="ziel"') && !str_contains($wp, 'name="lage"') && str_contains($wp, 'werden in Praxisherz eingestellt') && str_contains($wp, 'name="auto"') && str_contains($wp, 'Signaturschlüssel neu lernen') && str_contains($wp, 'Neuen Schlüssel erzeugen')
    && !isset($GLOBALS['wp_haken']['admin_post_praxisherz_hinweise_stelle']), 'Einstellungsseite in WordPress');

// ---- Echte Übertragung: Kastenplatz übernehmen, Texte ankommen lassen ----
$port = 0;
for ($versuch = 0; $versuch < 5 && !$port; $versuch++) {
    $p = random_int(20000, 60000);
    $s = @stream_socket_server("tcp://127.0.0.1:$p");
    if ($s) { fclose($s); $port = $p; }
}
$schluessel = bin2hex(random_bytes(32));
$optionen = "$dir/wp-optionen.json";
file_put_contents($optionen, json_encode(['praxisherz_hinweise_schluessel' => $schluessel, 'praxisherz_hinweise_auto' => '0', 'praxisherz_hinweise_kasten_ziel' => '#aktuelles .liste', 'praxisherz_hinweise_kasten_lage' => 'nach']));
$server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.log", 'w'], 2 => ['file', "$dir/server.log", 'a']], $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'PATH' => '/usr/bin:/bin']);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
check(Texte::pluginZuAlt() === '?' && Texte::kasten() === null, 'vor der ersten Übertragung unbekannt');
check(Homepage::uebertragen($k)['ok'], 'übertragen');
$wp = static fn(): array => json_decode((string)file_get_contents($optionen), true);
check(Texte::kasten() === ['ziel' => '#aktuelles .liste', 'lage' => 'nach'] && $wp()['praxisherz_hinweise_kasten_ziel'] === '#aktuelles .liste' && Texte::pluginZuAlt() === '', 'Platz aus WordPress übernommen');
check($wp()['praxisherz_texte'] === ['af_feedback' => 'Lob und Kritik', 'ur_titel' => 'Wir machen Urlaub'] && $wp()['praxisherz_urlaub_anzeige'] === ['monate' => 6, 'vertretung' => false], 'Texte in WordPress: ' . json_encode($wp()['praxisherz_texte'], JSON_UNESCAPED_UNICODE));
wirft(fn() => Texte::speichern('kasten', ['ziel' => '"><script>', 'lage' => 'vor']), 'Selektor', 'ungültig');
wirft(fn() => Texte::speichern('kasten', ['ziel' => '#a', 'lage' => 'oben']), 'Lage', 'ungültig');
Texte::speichern('kasten', ['ziel' => '#neu', 'lage' => 'vor']);
check(Homepage::uebertragen($k)['ok'] && $wp()['praxisherz_hinweise_kasten_ziel'] === '#neu' && $wp()['praxisherz_hinweise_kasten_lage'] === 'vor', 'Platz gilt aus Praxisherz');
file_put_contents($optionen, json_encode(['praxisherz_hinweise_kasten_ziel' => '#alt'] + $wp()));
check(Homepage::uebertragen($k)['ok'] && Texte::kasten()['ziel'] === '#neu' && $wp()['praxisherz_hinweise_kasten_ziel'] === '#neu', 'nur einmal übernommen');
Texte::speichern('kasten', ['ziel' => '', 'lage' => 'anfang']);
check(Homepage::uebertragen($k)['ok'] && $wp()['praxisherz_hinweise_kasten_ziel'] === '' && Texte::geaendert('kasten') === 0, 'zurück auf automatisch');
check(!Texte::kastenUebernehmen(['ziel' => '#x', 'lage' => 'vor']), 'danach keine Übernahme mehr');
// Andere Homepage: deren Platz wird übernommen, nicht mit dem der ersten überschrieben (nach dem Trennen und bei geänderter Adresse)
foreach (['#aktuelles' => true, '#zweite' => false] as $ziel => $trennen) {
    if ($trennen) Homepage::trennen();
    file_put_contents($optionen, json_encode(['praxisherz_hinweise_kasten_ziel' => $ziel, 'praxisherz_hinweise_kasten_lage' => 'nach'] + $wp()));
    Homepage::einrichten($k, 'http://' . ($trennen ? 'localhost' : '127.0.0.1') . ":$port", $trennen ? $schluessel : '');
    check(Texte::kasten() === null && Texte::pluginZuAlt() === '?', "neue Homepage: Platz und Plugin-Stand vergessen ($ziel)");
    $s = Homepage::uebertragen($k);
    check($s['ok'] && Texte::kasten() === ['ziel' => $ziel, 'lage' => 'nach'] && $wp()['praxisherz_hinweise_kasten_ziel'] === $ziel, "Platz der neuen Homepage übernommen ($ziel): " . $s['meldung']);
}
Homepage::einrichten($k, "http://127.0.0.1:$port/", $schluessel);
check(Texte::kasten()['ziel'] === '#zweite', 'gleiche Adresse: Platz bleibt');
// Ältere Übertragung ohne Texte und bösartiger Platz: Standard bzw. bisheriger Platz
$GLOBALS['wp_optionen_speicher'] = ['praxisherz_hinweise_schluessel' => $schluessel, 'praxisherz_hinweise_kasten_ziel' => '#bleibt'];
$senden = static function (array $d) use ($schluessel) {
    $z = time();
    $b = (string)json_encode(['format' => 1, 'zeit' => $z, 'hinweise' => []] + $d);
    return praxisherz_hinweise_empfangen(new WP_REST_Request($b, ['X-Praxisherz-Zeit' => (string)$z, 'X-Praxisherz-Signatur' => Homepage::signatur($schluessel, $z, $b)]));
};
check($senden(['texte' => ['af_rezept' => 'Pillen'], 'kasten' => ['ziel' => '"><b>', 'lage' => 'vor']])->data['kasten'] === ['ziel' => '#bleibt', 'lage' => 'anfang'] && praxisherz_text('af_rezept') === 'Pillen', 'ungültiger Platz ändert nichts');
check($senden([])->status === 200 && praxisherz_text('af_rezept') === 'Rezept' && praxisherz_hinweise_kasten_stelle()[0] === '#bleibt', 'ohne Texte: Standard');
// Älteres Plugin: Hinweis im Modul
Ansicht::$csrf = 'x';
Speicher::setzen('plugin_wp', json_encode(['zeit' => time(), 'version' => '0.11.1', 'auto' => false, 'ok' => true, 'meldung' => '']));
check(Texte::pluginZuAlt() === '0.11.1' && str_contains(Ansicht::einrichtung(''), 'gelten erst ab Plugin 0.12.0; in WordPress ist 0.11.1.') && str_contains(Ansicht::einrichtung(''), 'Automatische Aktualisierung ist in WordPress ausgeschaltet'), 'Hinweis bei älterem Plugin');
echo "Texte der Homepage: alle Tests bestanden.\n";
