<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Praxen, Mitteilungen, Texte für die Homepage, Adresse, Plugin (mit nachgebautem WordPress) und echte Übertragung. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Ansicht, Homepage, Mitteilungen, Praxen, Speicher, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($text === '' || str_contains($e->getMessage(), $text), "$msg: " . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/hp-test-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/homepage.key", bin2hex(random_bytes(32)));
Speicher::$data = "$dir/daten";
ini_set('error_log', "$dir/fehler.log"); // erwartete Meldungen „Übertragung fehlgeschlagen“
$server = null;
register_shutdown_function(static function () use ($dir, &$server) {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    Speicher::zuruecksetzen();
    exec('rm -r ' . escapeshellarg($dir));
});
$k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");
Mitteilungen::$heute = '2026-12-20';
check(PraxisherzHomepage\Texte::fuerPlugin() === PRAXISHERZ_TEXTE, 'Texte: gleiche Liste in Modul und Plugin (Einzelheiten in texte.php)');

// ---- Vertretungspraxen: nur aus der Basis (Verbindung „zeiten“, Feld praxen) ----
Zeiten::$paket = ['format' => 1, 'stand' => str_repeat('d', 32), 'woche' => [], 'ereignisse' => [], 'praxen' => [
    ['id' => 'aaaaaaaaaaaaaaaa', 'name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789', 'zusatz' => ''],
    ['id' => 'bbbbbbbbbbbbbbbb', 'name' => 'Hausarztpraxis Max Mustermann', 'strasse' => 'Beispielweg 7', 'ort' => '12345 Musterstadt', 'telefon' => '01234 98765', 'zusatz' => 'Mo–Fr 8–12 Uhr'],
    ['id' => '../böse', 'name' => 'X'], ['name' => 'ohne Kennung']]];
check(array_column(Praxen::alle(), 'name') === ['Hausarztpraxis Max Mustermann', 'Praxis Dr. med. Erika Beispiel'], 'Praxen aus der Basis, nach Namen, ungültige weg');
check(Praxen::eine('bbbbbbbbbbbbbbbb')['telefon'] === '01234 98765' && Praxen::eine('cccccccccccccccc') === null, 'eine Praxis');
check(Praxen::zeile(Praxen::eine('bbbbbbbbbbbbbbbb')) === 'Hausarztpraxis Max Mustermann, Beispielweg 7, 12345 Musterstadt, Tel. 01234 98765 – Mo–Fr 8–12 Uhr', 'Zeile für die Homepage');
Zeiten::$paket = null;
check(Praxen::alle() === [], 'ohne Basis keine Praxen');

// ---- Mitteilungen: Prüfung (nur noch Impfstoff und freier Text) ----
$alleOrte = ['leiste', 'kasten'];
wirft(fn() => Mitteilungen::ausFormular(['art' => 'x', 'orte' => $alleOrte]), 'Art Pflicht', 'Art');
wirft(fn() => Mitteilungen::ausFormular(['art' => 'vertretung', 'titel' => 'X', 'orte' => $alleOrte]), 'Vertretung nur in der Basis', 'Praxis → Öffnungszeiten');
wirft(fn() => Mitteilungen::ausFormular(['art' => 'oeffnungszeiten', 'titel' => 'X', 'orte' => $alleOrte]), 'Sonderzeiten nur in der Basis', 'Praxis → Öffnungszeiten');
wirft(fn() => Mitteilungen::ausFormular(['art' => 'frei', 'titel' => 'X']), 'Ort Pflicht', 'erscheinen');
wirft(fn() => Mitteilungen::ausFormular(['art' => 'frei', 'orte' => $alleOrte]), 'freier Text leer', 'Überschrift');
wirft(fn() => Mitteilungen::ausFormular(['art' => 'frei', 'titel' => 'X', 'von' => '2026-12-24', 'bis' => '2026-12-23', 'orte' => $alleOrte]), 'Bis vor Vom', 'Bis');
wirft(fn() => Mitteilungen::ausFormular(['art' => 'frei', 'titel' => 'X', 'von' => '2026-02-30', 'orte' => $alleOrte]), 'ungültiges Datum', 'Datum');
$lax = Mitteilungen::ausFormular(['art' => 'unsinn', 'von' => 'x', 'orte' => ['nirgends']], false);
check($lax['art'] === 'frei' && $lax['von'] === '' && $lax['orte'] === [], 'Vorschau prüft nachsichtig');
$f = Mitteilungen::ausFormular(['art' => 'impfstoff', 'praxen' => ['1'], 'tage_datum' => ['2026-12-31'], 'orte' => ['leiste', 'kasten', 'leiste', 'evil']]);
check($f['praxen'] === [] && $f['tage'] === [] && $f['orte'] === ['leiste', 'kasten'], 'keine Praxen/Tage mehr, Orte ohne Doppelte');

// ---- Mitteilungen: Speichern, Zustand, Texte ----
$i = Mitteilungen::speichern(0, ['art' => 'impfstoff', 'titel' => 'Grippeimpfstoff ist lieferbar', 'text' => 'Bitte vereinbaren Sie einen Termin.', 'orte' => ['kasten']], 'anna');
$v = Mitteilungen::speichern(0, ['art' => 'frei', 'titel' => 'Neue Telefonzeiten', 'text' => 'Ab Januar erreichen Sie uns auch mittwochs nachmittags.', 'von' => '2026-12-22', 'bis' => '2027-01-02', 'orte' => ['leiste', 'kasten']], 'anna');
$o = Mitteilungen::speichern(0, ['art' => 'frei', 'titel' => 'Praxisteam sucht Verstärkung', 'orte' => ['fenster', 'kurzcode']], 'anna', false);
$alt = Mitteilungen::speichern(0, ['art' => 'frei', 'titel' => 'Fortbildung', 'bis' => '2026-12-01', 'orte' => ['leiste']], 'anna');
check(Mitteilungen::zustand(Mitteilungen::eine($v)) === 'geplant' && Mitteilungen::zustand(Mitteilungen::eine($v), '2026-12-22') === 'aktiv' && Mitteilungen::zustand(Mitteilungen::eine($v), '2027-01-03') === 'abgelaufen', 'Zustand nach Datum');
check(Mitteilungen::zustand(Mitteilungen::eine($i)) === 'aktiv' && Mitteilungen::zustand(Mitteilungen::eine($o)) === 'aus' && Mitteilungen::zustand(Mitteilungen::eine($alt)) === 'abgelaufen', 'Zustände');
Mitteilungen::speichern($v, ['art' => 'frei', 'titel' => 'Neue Telefonzeiten', 'text' => 'Ab Januar erreichen Sie uns auch mittwochs nachmittags.', 'von' => '2026-12-22', 'bis' => '2027-01-02', 'orte' => ['leiste']], 'ben');
check(Mitteilungen::eine($v)['geaendert_von'] === 'ben', 'Bearbeiter vermerkt');
$d = Mitteilungen::darstellung(Mitteilungen::eine($v));
check($d['kurz'] === 'Neue Telefonzeiten. Ab Januar erreichen Sie uns auch mittwochs nachmittags.' && $d['punkte'] === [], 'Leiste freier Text: ' . $d['kurz']);
$d = Mitteilungen::darstellung(Mitteilungen::eine($i));
check($d['kurz'] === 'Grippeimpfstoff ist lieferbar. Bitte vereinbaren Sie einen Termin.', 'Leiste Impfstoff: ' . $d['kurz']);
check($d['farbe'] === 'gruen' && $d['symbol'] === 'spritze', 'Farbe und Symbol passend zur Art');
Mitteilungen::speichern($i, ['art' => 'impfstoff', 'titel' => 'Grippeimpfstoff ist lieferbar', 'text' => 'Bitte vereinbaren Sie einen Termin.', 'orte' => ['kasten'], 'farbe' => 'rot', 'symbol' => 'achtung'], 'anna');
$d = Mitteilungen::darstellung(Mitteilungen::eine($i));
check($d['farbe'] === 'rot' && $d['symbol'] === 'achtung', 'Farbe und Symbol gewählt');
$f = Mitteilungen::ausFormular(['art' => 'frei', 'titel' => 'X', 'orte' => ['leiste'], 'farbe' => 'pink', 'symbol' => '<svg>']);
check($f['farbe'] === 'standard' && $f['symbol'] === 'standard' && Mitteilungen::darstellung(['id' => 1] + $f)['farbe'] === 'grau', 'unbekannte Farbe/Symbol = passend zur Art');
check(Mitteilungen::svg('keins') === '' && str_contains(Mitteilungen::svg('uhr'), '<svg') && array_keys(Mitteilungen::SYMBOLE) === array_keys(PRAXISHERZ_HINWEISE_SYMBOLE)
    && array_column(Mitteilungen::SYMBOLE, 1) === array_values(PRAXISHERZ_HINWEISE_SYMBOLE) && array_values(array_diff(array_keys(Mitteilungen::FARBEN), ['standard'])) === PRAXISHERZ_HINWEISE_FARBEN
    && Mitteilungen::FARBE_ZUR_ART === PRAXISHERZ_HINWEISE_FARBE_ZUR_ART && Mitteilungen::SYMBOL_ZUR_ART === PRAXISHERZ_HINWEISE_SYMBOL_ZUR_ART, 'Farben und Symbole gleich in Modul und Plugin');
check(array_column(Mitteilungen::fuerHomepage(), 'id') === ['m' . $i, 'm' . $v], 'an die Homepage: eingeschaltete, nicht abgelaufene (auch geplante)');
Mitteilungen::schalten($o, true, 'anna');
check(count(Mitteilungen::fuerHomepage()) === 3, 'eingeschaltet');
Mitteilungen::loeschen($alt);
check(Mitteilungen::eine($alt) === null, 'gelöscht');

// ---- Adresse ----
check(Homepage::adressePruefen('www.praxis-beispiel.example.org/') === 'https://www.praxis-beispiel.example.org', 'https ergänzt');
check(Homepage::adressePruefen('https://example.org/wordpress/') === 'https://example.org/wordpress', 'Unterordner');
check(Homepage::adressePruefen('http://127.0.0.1:8080') === 'http://127.0.0.1:8080', 'http nur lokal (Tests)');
wirft(fn() => Homepage::adressePruefen('http://example.org'), 'http abgelehnt', 'https');
wirft(fn() => Homepage::adressePruefen('https://user:pw@example.org'), 'Zugangsdaten in der Adresse');
wirft(fn() => Homepage::adressePruefen('https://example.org/?x=1'), 'Abfrage in der Adresse');
wirft(fn() => Homepage::adressePruefen('ftp://example.org'), 'nur https', 'https');
wirft(fn() => Homepage::adressePruefen(''), 'leer');
wirft(fn() => Homepage::einrichten($k, 'https://example.org', 'kurz'), 'Schlüsselformat', 'Format');
wirft(fn() => Homepage::einrichten($k, 'https://example.org', ''), 'Schlüssel Pflicht beim ersten Mal', 'Schlüssel');
check(Homepage::ueberblick()[0]['state'] === 'open', 'Überblick: noch nicht verbunden');

// ---- Plugin-Paket ----
$zip = Homepage::pluginZip();
$tmp = "$dir/p.zip";
file_put_contents($tmp, $zip);
$z = new ZipArchive();
check($z->open($tmp) === true && $z->locateName('praxisherz-hinweise/praxisherz-hinweise.php') !== false && $z->locateName('praxisherz-hinweise/hinweise.js') !== false
    && $z->locateName('praxisherz-hinweise/readme.txt') !== false && $z->locateName('praxisherz-hinweise/oeffnung.js') !== false && $z->locateName('praxisherz-hinweise/anfrage.js') !== false && $z->locateName('praxisherz-hinweise/anfrage.css') !== false && $z->numFiles === 7, 'ZIP mit Plugin-Ordner');
$z->close();
check(Homepage::pluginVersion() === PRAXISHERZ_HINWEISE_VERSION, 'Version aus dem Plugin-Kopf');

// ---- Plugin: Unterschrift, Bereinigung, Ausgabe (nachgebautes WordPress) ----
$schluessel = praxisherz_hinweise_schluessel();
check(preg_match('/^[0-9a-f]{64}$/', $schluessel) === 1 && praxisherz_hinweise_schluessel() === $schluessel, 'Schlüssel erzeugt und behalten');
$jetzt = time();
$koerper = '{"format":1,"zeit":' . $jetzt . ',"hinweise":[]}';
$sig = Homepage::signatur($schluessel, $jetzt, $koerper);
check(praxisherz_hinweise_pruefen($koerper, (string)$jetzt, $sig, $schluessel, 0, $jetzt) === null, 'Unterschrift des Moduls passt zum Plugin');
check(praxisherz_hinweise_pruefen($koerper . ' ', (string)$jetzt, $sig, $schluessel, 0, $jetzt) === 'Schlüssel stimmt nicht', 'veränderter Körper');
check(praxisherz_hinweise_pruefen($koerper, (string)$jetzt, $sig, str_repeat('0', 64), 0, $jetzt) === 'Schlüssel stimmt nicht', 'falscher Schlüssel');
check(str_contains((string)praxisherz_hinweise_pruefen($koerper, (string)($jetzt - 400), Homepage::signatur($schluessel, $jetzt - 400, $koerper), $schluessel, 0, $jetzt), 'Uhrzeit'), 'zu alt');
// Uhr abweichend: Meldung nennt die Uhr der Homepage (Webspaces gehen eher falsch), das Umrechnen und nur nebenbei die Uhr des Praxisservers
$t = Homepage::uhrText($jetzt - 3600, $jetzt);
check(str_contains($t, 'Uhr der Homepage geht um etwa 60 Minuten nach') && str_contains($t, 'Anbieter des Webspaces') && str_contains($t, 'Nur falls'), 'Uhr nach: ' . $t);
$t = Homepage::uhrText($jetzt + 3 * 3600, $jetzt);
check(str_contains($t, 'um etwa 3 Stunden vor'), 'Uhr vor: ' . $t);
check(str_contains(Homepage::uhrText(0, $jetzt), 'nicht zu lesen'), 'ohne Uhrzeit der Homepage');
check(str_contains(Homepage::uhrText($jetzt - 30, $jetzt), 'erneut übertragen'), 'Uhren stimmen wieder');
check(praxisherz_hinweise_pruefen($koerper, (string)$jetzt, $sig, $schluessel, $jetzt + 1, $jetzt) === 'veraltete Übertragung', 'Wiederholung älterer Übertragung');
check(praxisherz_hinweise_pruefen($koerper, (string)$jetzt, $sig, $schluessel, $jetzt + 7200, $jetzt) === null, 'letzte Übertragung aus der Zukunft (Uhr ging damals vor) sperrt nichts');
check(praxisherz_hinweise_pruefen($koerper, '', $sig, $schluessel, 0, $jetzt) !== null, 'ohne Zeit');
// Unterschrift mit dem Signaturschlüssel: Sobald er gemerkt ist, genügt der Übertragungsschlüssel allein auf keiner Route mehr.
[$sgeheim, $soeff] = Homepage::signaturPaar($k);
$fremdpaar = sodium_crypto_sign_keypair();
$anfragen = static function (string $route, ?string $mit, ?string $fuer = null, string $anhang = '') use ($schluessel, $jetzt, $soeff) {
    $b = (string)json_encode(['format' => 1, 'zeit' => $jetzt, 'hinweise' => [], 'quittung' => [], 'version' => '0.0.1', 'signatur' => $soeff]);
    $kopf = ['X-Praxisherz-Zeit' => (string)$jetzt];
    if ($mit !== null) $kopf['X-Praxisherz-Unterschrift'] = bin2hex(sodium_crypto_sign_detached("praxisherz-uebertragung-v1\n" . ($fuer ?? $route) . "\n$jetzt\n$b", $mit));
    $b .= $anhang;
    $kopf['X-Praxisherz-Signatur'] = Homepage::signatur($schluessel, $jetzt, $b);
    $f = ['hinweise' => 'praxisherz_hinweise_empfangen', 'anfragen' => 'praxisherz_anfragen_abgeben', 'bewerbungen' => 'praxisherz_bewerbungen_abgeben', 'plugin' => 'praxisherz_hinweise_plugin_route'][$route];
    return $f(new WP_REST_Request($b, $kopf));
};
$optVorher = $GLOBALS['wp_optionen_speicher'];
check($anfragen('hinweise', null)->data['signatur'] === 'fehlt' && praxisherz_hinweise_signaturschluessel() === '', 'ohne Unterschrift wird kein Signaturschlüssel gemerkt');
check($anfragen('hinweise', sodium_crypto_sign_secretkey($fremdpaar))->data['signatur'] === 'fehlt' && $anfragen('anfragen', null)->data['signatur'] === 'fehlt', 'nur mit dem gemeldeten Schlüssel unterschrieben zählt');
check($anfragen('hinweise', $sgeheim)->data['signatur'] === 'neu' && praxisherz_hinweise_signaturschluessel() === $soeff, 'gemerkt');
foreach (['hinweise', 'anfragen', 'bewerbungen', 'plugin'] as $route) {
    $r = $anfragen($route, $sgeheim);
    check($r->status === 200 && $r->data['ok'] === true, "$route: unterschrieben angenommen: " . json_encode($r->data));
    foreach (['nur HMAC' => [null], 'fremder Schlüssel' => [sodium_crypto_sign_secretkey($fremdpaar)], 'für eine andere Route' => [$sgeheim, $route === 'plugin' ? 'hinweise' : 'plugin'], 'Inhalt geändert' => [$sgeheim, null, ' ']] as $was => $a) {
        $r = $anfragen($route, ...$a);
        check($r->status === 403 && str_contains($r->data['message'], 'Signaturschlüssel neu lernen') && !str_contains($r->data['message'], 'Uhrzeit') && mb_strlen($r->data['message']) <= 160, "$route, $was: abgelehnt: " . json_encode($r->data));
    }
}
$GLOBALS['wp_optionen_speicher'] = $optVorher;
$roh = ['format' => 1, 'zeit' => $jetzt, 'hinweise' => [
    ['id' => 'm1', 'art' => 'frei', 'titel' => '<script>alert(1)</script>Titel', 'kurz' => 'Kurz <b>fett</b>', 'text' => "Zeile 1\nZeile 2", 'punkte' => ['<i>P</i>', ''], 'von' => '2026-12-01', 'bis' => 'morgen', 'orte' => ['kasten', 'leiste', 'boese']],
    ['id' => 'x"y', 'art' => 'frei', 'orte' => ['kasten']], ['id' => 'm2', 'art' => 'hack', 'orte' => ['kasten']], ['id' => 'm3', 'art' => 'frei', 'orte' => []],
    ['id' => 'm4', 'art' => 'impfstoff', 'titel' => 'Später', 'kurz' => 'Später', 'von' => '2099-01-01', 'orte' => ['kasten', 'fenster']],
]];
$h = praxisherz_hinweise_bereinigen($roh);
check(count($h) === 2 && $h[0]['orte'] === ['leiste', 'kasten'] && $h[0]['bis'] === '' && $h[0]['punkte'] === ['<i>P</i>'], 'bereinigt: ' . json_encode($h));
check(praxisherz_hinweise_bereinigen(['format' => 2, 'hinweise' => []]) === null && praxisherz_hinweise_bereinigen('x') === null, 'falsches Format');
$html = praxisherz_hinweise_html($h[0], 'kasten', '2026-12-20');
check(!str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;') && str_contains($html, '&lt;i&gt;P&lt;/i&gt;') && str_contains($html, "Zeile 1<br />\nZeile 2") && !str_contains($html, ' hidden'), 'Kasten maskiert: ' . $html);
check(str_contains(praxisherz_hinweise_html($h[0], 'leiste', '2026-12-20'), '<span class="ph-kurz">Kurz &lt;b&gt;fett&lt;/b&gt;</span>'), 'Leiste maskiert');
check(str_contains(praxisherz_hinweise_html($h[0], 'kasten', '2026-11-30'), ' hidden'), 'vor „Vom“ verborgen');
check(str_contains(praxisherz_hinweise_html($h[1], 'fenster', '2099-01-02'), ' hidden') && str_contains(praxisherz_hinweise_html($h[1], 'fenster'), 'role="dialog"'), 'Fenster erst per Skript');

// ---- Echte Übertragung an das nachgebaute WordPress (php -S) ----
$port = 0;
for ($versuch = 0; $versuch < 5 && !$port; $versuch++) {
    $p = random_int(20000, 60000);
    $s = @stream_socket_server("tcp://127.0.0.1:$p");
    if ($s) { fclose($s); $port = $p; }
}
check($port > 0, 'freier Port');
$optionen = "$dir/wp-optionen.json";
file_put_contents($optionen, json_encode(['praxisherz_hinweise_schluessel' => $schluessel]));
$server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
    $rohr, __DIR__, ['WP_OPTIONEN' => $optionen, 'PATH' => '/usr/bin:/bin']);
for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
Homepage::einrichten($k, "http://127.0.0.1:$port", strtoupper($schluessel));
check(Homepage::eingerichtet() && str_starts_with(Speicher::wert('schluessel'), 'v1:') && !str_contains(Speicher::wert('schluessel'), $schluessel), 'Schlüssel verschlüsselt gespeichert');
$st = Homepage::nachAenderung($k);
check($st !== null && $st['ok'] === true && $st['anzahl'] === 3 && !Homepage::ausstehend(), 'übertragen: ' . json_encode($st));
check(Homepage::hinweise('/homepage') === [], 'nach gelungener Übertragung kein Hinweis für die Startseite');
Speicher::setzen('ausstehend', '1');
check((Homepage::hinweise('/homepage')[0]['stufe'] ?? '') === 'warn' && Homepage::hinweise('/homepage')[0]['marke'] === 'offen', 'Hinweis: Änderungen noch nicht übertragen');
Speicher::setzen('ausstehend', '0');
// Falsche Uhr gemerkt (eine Stunde vor): Die Homepage lehnt ab, das Modul übernimmt ihre Uhrzeit aus der Antwort und schickt sofort noch einmal.
Speicher::setzen('uhr_versatz', '3600');
$st = Homepage::uebertragen($k);
check($st['ok'] === true && Homepage::versatz() === 0, 'Uhr umgerechnet und erneut geschickt: ' . json_encode($st, JSON_UNESCAPED_UNICODE));
// Die Homepage hatte früher eine weit vorgehende Uhr: Deren letzte Übertragung darf neue nicht sperren.
$o = json_decode((string)file_get_contents($optionen), true);
check(($o['praxisherz_hinweise_signaturschluessel'] ?? '') === $soeff, 'Signaturschlüssel in WordPress gemerkt, Uhr trotzdem umgerechnet');
file_put_contents($optionen, json_encode(['praxisherz_hinweise_zuletzt' => time() + 86400 * 30] + $o));
check(Homepage::uebertragen($k)['ok'] === true, 'Uhr der Homepage zurückgestellt: Übertragung geht weiter');
check(Homepage::$homepageUhr > 0 && abs(Homepage::$homepageUhr - time()) < 10, 'Uhrzeit der Homepage aus der Antwort gelesen');
Speicher::setzen('uhr_versatz', '-7200');
check(count(Homepage::hinweise('/homepage')) === 1 && Homepage::hinweise('/homepage')[0]['titel'] === 'Uhr der Homepage weicht ab'
    && str_contains(Homepage::hinweise('/homepage')[0]['text'], 'um etwa 2 Stunden nach') && Homepage::hinweise('/homepage')[0]['zahl'] === 0
    && mb_strlen(Homepage::hinweise('/homepage')[0]['text']) <= 160, 'Hinweis bei großem Versatz: ' . json_encode(Homepage::hinweise('/homepage'), JSON_UNESCAPED_UNICODE));
Speicher::setzen('uhr_versatz', '0');
$wp = json_decode((string)file_get_contents($optionen), true);
check(count($wp["praxisherz_hinweise"]["hinweise"]) === 3 && $wp["praxisherz_hinweise"]["hinweise"][2]["kurz"] === 'Neue Telefonzeiten. Ab Januar erreichen Sie uns auch mittwochs nachmittags.', 'in WordPress angekommen: ' . json_encode(array_column($wp["praxisherz_hinweise"]["hinweise"], "kurz"), JSON_UNESCAPED_UNICODE));
check(Homepage::ueberblick()[0]['state'] === 'done', 'Überblick: verbunden');
// Ausgabe im nachgebauten WordPress mit den empfangenen Daten
$GLOBALS['wp_optionen_speicher'] = $wp;
$leiste = praxisherz_hinweise_block('leiste');
check(str_contains($leiste, 'ph-block-leiste') && str_contains($leiste, 'Neue Telefonzeiten'), 'Leiste ausgegeben');
$kasten = apply_filters('the_content', '<p>Inhalt</p>');
check(str_contains($kasten, 'Grippeimpfstoff ist lieferbar') && str_ends_with($kasten, '<p>Inhalt</p>') && apply_filters('the_content', 'x') === 'x', 'Kasten einmal vor dem Inhalt der Startseite');
check(str_contains(($GLOBALS['wp_kurzcodes']['praxisherz_hinweise'])(), 'Praxisteam sucht Verstärkung'), 'Kurzcode');
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(str_contains($fuss, 'ph-nachreichen') && str_contains($fuss, 'ph-fenster'), 'Leiste ohne wp_body_open im Fuß, Fenster im Fuß');
check(str_contains($kasten, 'ph-farbe-rot') && str_contains($kasten, '<svg class="ph-symbol"') && !str_contains($fuss, 'ph-nachreichen-kasten'), 'Farbe und Symbol in WordPress, Kasten nicht doppelt');
// Startseite ohne Seiteninhalt (Theme baut sie selbst): Kasten im Fuß, das Skript setzt ihn
$GLOBALS['praxisherz_hinweise_kasten'] = false;
$GLOBALS['wp_ist_seite'] = false;
check(apply_filters('the_content', 'x') === 'x', 'Beitragsliste: kein Kasten im Beitrag');
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(str_contains($fuss, 'ph-nachreichen-kasten" hidden data-ziel="" data-lage="anfang"') && str_contains($fuss, 'Grippeimpfstoff ist lieferbar'), 'Kasten im Fuß: ' . substr($fuss, 0, 300));
update_option('praxisherz_hinweise_kasten_ziel', '#aktuelles .liste');
update_option('praxisherz_hinweise_kasten_lage', 'vor');
$GLOBALS['praxisherz_hinweise_kasten'] = false;
ob_start(); do_action('wp_footer'); $fuss = ob_get_clean();
check(str_contains($fuss, 'data-ziel="#aktuelles .liste" data-lage="vor"'), 'eingestellte Stelle');
update_option('praxisherz_hinweise_kasten_ziel', '"><script>');
check(praxisherz_hinweise_kasten_stelle()[0] === '', 'ungültiger Selektor verworfen');

// ---- Automatisch aus Praxis → Öffnungszeiten (Verbindung „zeiten“ der Basis) ----
check(Zeiten::hinweise($k) === [] && Zeiten::abgleich($k) === 'unverändert', 'ohne Paket nichts');
@mkdir("$dir/verbindungen");
$paket = ['format' => 1, 'stand' => str_repeat('a1', 16), 'praxis' => 'Praxis Beispiel', 'woche' => ['sprech' => [], 'telefon' => []], 'ereignisse' => [
    ['id' => 'e1', 'art' => 'urlaub', 'titel' => 'Weihnachtsurlaub', 'von' => '2026-12-23', 'bis' => '2027-01-03', 'homepage' => true, 'telefon' => true,
     'satz' => 'Die Praxis ist vom 23.12. bis 03.01. geschlossen.', 'hinweis' => 'Rezepte bitte vorher bestellen.', 'ansage' => '…',
     'vertretung' => [['von' => '2026-12-23', 'bis' => '2026-12-31', 'praxen' => [['name' => 'Praxis Dr. med. Erika Beispiel', 'strasse' => 'Musterstraße 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 56789', 'zusatz' => '']]],
                      ['von' => '2027-01-02', 'bis' => '2027-01-03', 'praxen' => [['name' => 'Hausarztpraxis Max Mustermann', 'strasse' => '', 'ort' => '', 'telefon' => '01234 98765', 'zusatz' => '']]]]],
    ['id' => 'f-neujahr-2027', 'art' => 'feiertag', 'titel' => 'Neujahr', 'von' => '2027-01-01', 'bis' => '2027-01-01', 'homepage' => true, 'telefon' => true, 'satz' => 'Die Praxis ist am 01.01. (Neujahr) geschlossen.', 'vertretung' => []],
    ['id' => 'f-ostermontag-2027', 'art' => 'feiertag', 'titel' => 'Ostermontag', 'von' => '2027-03-29', 'bis' => '2027-03-29', 'homepage' => false, 'telefon' => true, 'satz' => 'x', 'vertretung' => []],
    ['id' => '<b>', 'art' => 'urlaub', 'titel' => 'kaputt', 'von' => 'morgen', 'bis' => '2027-01-01', 'homepage' => true],
]];
file_put_contents("$dir/verbindungen/homepage.json", json_encode(['zeiten' => $paket]));
$auto = Zeiten::hinweise($k);
check(count($auto) === 2, 'automatische Mitteilungen: ' . count($auto));
check(preg_match('/^m9\d{8}$/', $auto[0]['id']) === 1 && $auto[0]['von'] === '2026-12-09' && $auto[0]['bis'] === '2027-01-03' && $auto[0]['farbe'] === 'rot' && $auto[0]['symbol'] === 'urlaub', 'Urlaub: Nummer, Vorlauf 14 Tage, Farbe');
check($auto[0]['punkte'][0] === '23.12.–31.12.: Praxis Dr. med. Erika Beispiel, Musterstraße 1, 12345 Musterstadt, Tel. 01234 56789' && str_contains($auto[0]['text'], 'Rezepte bitte'), 'Vertretung je Zeitraum: ' . json_encode($auto[0]['punkte'], JSON_UNESCAPED_UNICODE));
check(str_contains($auto[0]['kurz'], 'Vertretung: 23.12.–31.12.: Praxis Dr. med. Erika Beispiel') && $auto[1]['von'] === '2026-12-29' && $auto[1]['symbol'] === 'kalender', 'Kurztext und Feiertag (3 Tage vorher)');
$n = 0;
foreach ($paket['ereignisse'][0]['vertretung'] ?? [] as $v) $n += count($v['praxen']);
check($auto[0]['liste'] === ($n === 1 ? 'Vertretungspraxis:' : 'Vertretungspraxen:') && $auto[1]['liste'] === '', 'Überschrift der Liste: ' . $auto[0]['liste']);
$bl = praxisherz_hinweise_bereinigen(['format' => 1, 'hinweise' => [$auto[0]]]);
$html = praxisherz_hinweise_html($bl[0], 'kasten', '2026-12-20');
check(str_contains($html, '<p class="ph-liste">' . $auto[0]['liste'] . '</p><ul class="ph-punkte">') && strpos($html, 'ph-text') < strpos($html, 'ph-liste'), 'Plugin: erst Text, dann „Vertretungspraxis:“ und Liste');
$v = Ansicht::vorschau([$auto[0]], '2026-12-20');
check(str_contains($v, 'hp-v-liste') && str_contains($v, $auto[0]['liste']), 'Vorschau mit Überschrift der Liste');
// Bereitschaftsdienst an Wochenenden und Feiertagen (Feld „bereitschaft“ der Basis): Leiste kurz, sonst eigener Punkt
check($auto[0]['bereitschaft'] === [] && !str_contains($html, 'Bereitschaftsdienst'), 'ohne Dienst (oder ältere Basis) nichts');
$mit = $paket;
$mit['praxen'] = [['id' => 'cccccccccccccccc', 'name' => 'Bereitschaftspraxis <Musterstadt>', 'strasse' => 'Klinikweg 1', 'ort' => '12345 Musterstadt', 'telefon' => '01234 11611', 'zusatz' => '']];
$mit['ereignisse'][0]['bereitschaft'] = [['wann' => 'Am Wochenende und an Feiertagen', 'zeit' => '9–21 Uhr', 'praxis' => 'cccccccccccccccc'], ['wann' => 'x', 'zeit' => 'y', 'praxis' => 'dddddddddddddddd'], 'Unsinn', ['wann' => 1]];
$mit['ereignisse'][1]['bereitschaft'] = [['wann' => 'Am 01.01.', 'zeit' => '9–21 Uhr', 'praxis' => 'cccccccccccccccc']];
Zeiten::$paket = $mit;
$md = Zeiten::hinweise($k);
check($md[0]['bereitschaft'] === ['Am Wochenende und an Feiertagen: Bereitschaftspraxis <Musterstadt>, Klinikweg 1, 12345 Musterstadt, 9–21 Uhr'] && $md[0]['punkte'] === $auto[0]['punkte'], 'eigenes Feld, Vertretung unverändert');
check(str_ends_with($md[0]['kurz'], '. Am Wochenende und an Feiertagen: Bereitschaftspraxis <Musterstadt>, 9–21 Uhr.') && str_ends_with($md[1]['kurz'], 'geschlossen. Am 01.01.: Bereitschaftspraxis <Musterstadt>, 9–21 Uhr.'), 'Leiste kurz: ' . $md[0]['kurz']);
$bl = praxisherz_hinweise_bereinigen(['format' => 1, 'hinweise' => [$md[0], ['bereitschaft' => ["a\n b", 5, '', ['x']]] + $md[1], ['bereitschaft' => 'x'] + $md[1]]]);
check($bl[1]['bereitschaft'] === ['a b'] && $bl[2]['bereitschaft'] === [], 'Plugin prüft das Feld selbst');
foreach (['kasten', 'fenster', 'kurzcode'] as $ort) {
    $html = praxisherz_hinweise_html($bl[0], $ort, '2026-12-20');
    check(str_contains($html, '<p class="ph-liste">Ärztlicher Bereitschaftsdienst:</p><ul class="ph-punkte"><li>Am Wochenende und an Feiertagen: Bereitschaftspraxis &lt;Musterstadt&gt;, Klinikweg 1, 12345 Musterstadt, 9–21 Uhr</li></ul>')
        && strpos($html, 'Vertretungspraxen:') < strpos($html, 'Bereitschaftsdienst:'), "Plugin $ort: eigener Punkt");
}
$frueher = $bl[0];
unset($frueher['bereitschaft']);
check(!str_contains(praxisherz_hinweise_html($frueher, 'kasten', '2026-12-20'), 'Bereitschaftsdienst'), 'früher gespeicherte Daten ohne das Feld');
check(str_contains(Ansicht::vorschau([$md[0]], '2026-12-20'), 'Ärztlicher Bereitschaftsdienst:</p><ul><li>Am Wochenende'), 'Vorschau im Modul');
check(str_contains(PraxisherzHomepage\Google::text($md[0]), '• Am Wochenende und an Feiertagen: Bereitschaftspraxis'), 'Google-Beitrag');
$mit['ereignisse'][0]['bereitschaft'] = array_map(fn($w) => ['wann' => $w, 'zeit' => '9–21 Uhr', 'praxis' => 'cccccccccccccccc'], ['Samstags', 'Sonntags', 'An Feiertagen']);
Zeiten::$paket = $mit;
check(str_ends_with(Zeiten::hinweise($k)[0]['kurz'], '. Bereitschaftsdienst: Bereitschaftspraxis <Musterstadt>.') && count(Zeiten::hinweise($k)[0]['bereitschaft']) === 3, 'Leiste bei mehr als zwei Zeilen nur die Praxis');
// Dienstplan nach Datum: alle Zeilen kommen auf der Homepage an, auch lange; mehr als das Plugin annimmt wird zusammengefasst statt abgeschnitten
$plan = static fn(int $n): array => array_map(static fn($i) => ['wann' => 'Am ' . sprintf('%02d.08.', $i), 'zeit' => '8–12 Uhr', 'praxis' => 'cccccccccccccccc'], range(1, $n));
foreach ([12 => 12, Zeiten::DIENST_ZEILEN => Zeiten::DIENST_ZEILEN, Zeiten::DIENST_ZEILEN + 1 => 1] as $n => $soll) {
    $mit['ereignisse'][0]['bereitschaft'] = $plan($n);
    Zeiten::$paket = $mit;
    $h0 = Zeiten::hinweise($k)[0];
    check(count($h0['bereitschaft']) === $soll && praxisherz_hinweise_bereinigen(['format' => 1, 'hinweise' => [$h0]])[0]['bereitschaft'] === $h0['bereitschaft'], "$n Zeilen im Plugin");
}
$mit['ereignisse'][0]['bereitschaft'] = [['wann' => 'Am ' . implode(', ', array_fill(0, 35, '01.08.')), 'zeit' => '9–21 Uhr', 'praxis' => 'cccccccccccccccc']];
Zeiten::$paket = $mit;
check(str_ends_with(praxisherz_hinweise_bereinigen(['format' => 1, 'hinweise' => Zeiten::hinweise($k)])[0]['bereitschaft'][0], '9–21 Uhr'), 'lange Zeile nicht abgeschnitten');
// Lange Leiste: erst ohne Anschriften, dann nur der Satz – nie mitten im Wort abgeschnitten
$viele = static fn(int $n, string $name): array => [['von' => $mit['ereignisse'][0]['von'], 'bis' => $mit['ereignisse'][0]['bis'], 'praxen' => array_map(static fn($i) => ['name' => $name . ' ' . $i, 'strasse' => 'Lange Musterstraße 12' . $i, 'ort' => '12345 Musterstadt am See', 'telefon' => '01234 56789'], range(1, $n))]];
$mit['ereignisse'][0]['bereitschaft'] = [['wann' => 'Am Wochenende und an Feiertagen', 'zeit' => '9–21 Uhr', 'praxis' => 'cccccccccccccccc']];
$mit['ereignisse'][0]['vertretung'] = $viele(5, 'Gemeinschaftspraxis Dres. Muster und Beispiel');
Zeiten::$paket = $mit;
$kz = Zeiten::hinweise($k)[0]['kurz'];
check(mb_strlen($kz) <= Zeiten::KURZ_MAX && !str_contains($kz, 'Musterstraße') && str_contains($kz, 'Beispiel 5. Am Wochenende') && str_ends_with($kz, '9–21 Uhr.'), 'Leiste ohne Anschriften: ' . $kz);
$mit['ereignisse'][0]['vertretung'] = $viele(12, 'Gemeinschaftspraxis Dres. Muster und Beispiel');
Zeiten::$paket = $mit;
$h0 = Zeiten::hinweise($k)[0];
check($h0['kurz'] === rtrim($mit['ereignisse'][0]['satz'], '.') . '.' && count($h0['punkte']) === 12 && $h0['bereitschaft'], 'sehr lang: nur der Satz: ' . $h0['kurz']);
Zeiten::$paket = null;
Zeiten::speichern(['aktiv' => '1', 'orte' => ['fenster'], 'farbe' => 'blau', 'symbol' => 'standard', 'vorlauf' => '7', 'feiertage' => '0']);
$auto = Zeiten::hinweise($k);
check($auto[0]['orte'] === ['fenster'] && $auto[0]['farbe'] === 'blau' && $auto[0]['von'] === '2026-12-16' && $auto[1]['von'] === '2027-01-01', 'Einstellungen wirken');
wirft(fn() => Zeiten::speichern(['orte' => [], 'vorlauf' => '1', 'feiertage' => '1']), 'ohne Ort', 'Ort');
wirft(fn() => Zeiten::speichern(['orte' => ['leiste'], 'farbe' => 'pink', 'vorlauf' => '1', 'feiertage' => '1']), 'Farbe');
wirft(fn() => Zeiten::speichern(['orte' => ['leiste'], 'vorlauf' => '99', 'feiertage' => '1']), 'Vorlauf', 'Tage');
// Stand der Schließungen für die Basis (homepage.json): vor der Übertragung in Arbeit, danach fertig; ein geänderter Eintrag zählt wieder als offen
$standOrdner = sys_get_temp_dir() . '/hp-stand-' . bin2hex(random_bytes(4)); mkdir($standOrdner, 0700);
$gemeldet = static function () use ($k, $standOrdner): array { Zeiten::$ordner = $standOrdner; Zeiten::melden($k); return json_decode((string)file_get_contents($standOrdner . '/homepage.json'), true)['ereignisse']; };
$paketJetzt = Zeiten::paket($k); $e0 = $paketJetzt['ereignisse'][0];
check($gemeldet()[$e0['id']]['stand'] === ($e0['homepage'] ? 'laeuft' : 'aus') || $gemeldet()[$e0['id']]['stand'] === 'fertig', 'Stand vor der Übertragung');
check(Zeiten::abgleich($k) === 'übertragen' && Zeiten::abgleich($k) === 'unverändert', 'Abgleich bei neuem Stand');
check($gemeldet()[$e0['id']] === ['pruef' => Zeiten::pruef($e0), 'stand' => 'fertig', 'grund' => ''] && !str_contains((string)file_get_contents($standOrdner . '/homepage.json'), 'Praxis'), 'Stand nach der Übertragung, ohne Texte');
// Vor dem Update schon übertragen, der Merker fehlt noch: nicht ewig „wird übertragen …“
Speicher::setzen('zeiten.uebertragen', '');
check($gemeldet()[$e0['id']]['stand'] === 'fertig', 'nach dem Update gilt die frühere Übertragung');
Zeiten::$paket = ['ereignisse' => [['bis' => '2027-02-01'] + $e0]] + $paketJetzt;
check($gemeldet()[$e0['id']]['stand'] === 'laeuft', 'geänderter Eintrag steht noch nicht auf der Homepage');
Zeiten::$paket = null;
unlink($standOrdner . '/homepage.json'); rmdir($standOrdner); Zeiten::$ordner = null;
$wp = json_decode((string)file_get_contents($optionen), true);
$ids = array_column($wp['praxisherz_hinweise']['hinweise'], 'id');
check(count($ids) === 5 && in_array($auto[0]['id'], $ids, true), 'automatische Mitteilungen in WordPress angekommen (Plugin unverändert): ' . json_encode($ids));
$GLOBALS['wp_optionen_speicher'] = $wp;
check(str_contains(praxisherz_hinweise_block('fenster'), 'Hausarztpraxis Max Mustermann'), 'Fenster zeigt die Vertretung');
Zeiten::speichern(['orte' => ['leiste'], 'vorlauf' => '7', 'feiertage' => '0']);
check(Zeiten::hinweise($k) === [], 'ausgeschaltet');
unlink("$dir/verbindungen/homepage.json");

Homepage::einrichten($k, "http://127.0.0.1:$port", str_repeat('ab', 32));
$st = Homepage::uebertragen($k);
check($st['ok'] === false && str_contains($st['meldung'], 'Schlüssel stimmt nicht'), 'falscher Schlüssel gemeldet: ' . $st['meldung']);
check(Homepage::ueberblick()[0]['state'] === 'error', 'Überblick: Fehler');
$hin = Homepage::hinweise('/homepage');
check(count($hin) === 1 && $hin[0]['stufe'] === 'err' && $hin[0]['zahl'] === 1 && $hin[0]['link'] === '/homepage/' && str_contains($hin[0]['titel'], 'Übertragung fehlgeschlagen') && !str_contains(json_encode($hin), 'Schlüssel'), 'Hinweis für die Startseite bei gescheiterter Übertragung: ' . json_encode($hin, JSON_UNESCAPED_UNICODE));
Homepage::einrichten($k, "http://127.0.0.1:$port/nix", $schluessel);
check(str_contains(Homepage::uebertragen($k)['meldung'], 'Plugin'), 'ohne Plugin: Hinweis');
Homepage::einrichten($k, "http://127.0.0.1:$port/weiter", $schluessel);
check(str_contains(Homepage::uebertragen($k)['meldung'], 'leitet weiter auf https://www.example.org/'), 'Weiterleitung gemeldet');
proc_terminate($server);
proc_close($server);
Homepage::einrichten($k, "http://127.0.0.1:$port", $schluessel);
$st = Homepage::nachAenderung($k);
check($st['ok'] === false && str_contains($st['meldung'], 'nicht erreichbar') && Homepage::ausstehend(), 'nicht erreichbar, bleibt vorgemerkt: ' . $st['meldung']);
Homepage::trennen();
check(!Homepage::eingerichtet() && Homepage::nachAenderung($k) === null, 'getrennt: nur vormerken');

// KI-Entwurf einer Mitteilung: gesäubert, als ausgeschaltete freie Mitteilung gespeichert
$kiP = \PraxisherzHomepage\KiEntwurf::pruefen(['titel' => 'Grippeimpfstoff ist da', 'text' => 'Impfung ohne Termin in der offenen Sprechstunde.', 'farbe' => 'pink', 'symbol' => 'spritze', 'orte' => ['fenster'], 'von' => 'x']);
check($kiP['entwurf'] === ['titel' => 'Grippeimpfstoff ist da', 'text' => 'Impfung ohne Termin in der offenen Sprechstunde.', 'farbe' => 'standard', 'symbol' => 'spritze'], 'KI-Entwurf gesäubert: ' . json_encode($kiP['entwurf'], JSON_UNESCAPED_UNICODE));
$kiId = \PraxisherzHomepage\KiEntwurf::speichern($kiP['entwurf'], 'anna');
$kiM = array_values(array_filter(Mitteilungen::alle(), fn($m) => (int)$m['id'] === $kiId))[0] ?? null;
check($kiM && !$kiM['aktiv'] && $kiM['art'] === 'frei' && $kiM['orte'] === ['leiste', 'kasten'], 'KI-Entwurf als ausgeschaltete Mitteilung');
wirft(fn() => \PraxisherzHomepage\KiEntwurf::pruefen(['titel' => 'Nur Titel']), 'KI-Entwurf ohne Text');
check(mb_strlen(\PraxisherzHomepage\KiEntwurf::ANWEISUNG) < 8000, 'Anweisung passt in einen Auftrag');
echo "Homepage: alle Tests bestanden.\n";
