<?php
declare(strict_types=1);
// Modul qm, Kühlschrank: Einstieg public/index.php je Route in einem eigenen PHP-Prozess mit open_basedir (Rechte, Hochladen, Bestätigen,
// Antworten, Nachweis, E-Mail-Weg, Hinweise, Einstellungen). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/qm-kuehl-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
copy(fristen_attrappe(), "$dir/fristen.json");      // Löschfristen der Basis: nichts eingestellt
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const PERSONEN = [['l' => 'anna', 'n' => 'Anna Muster', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']], ['l' => 'ben', 'n' => 'Ben Beispiel', 'g' => ['MFA'], 'a' => false, 'r' => ['lesen']],
    ['l' => 'erika', 'n' => 'Dr. med. Erika Beispiel', 'g' => ['Arzt'], 'a' => true, 'r' => []]];

/** Ruft eine Seite auf; liefert Ausgabe mit „#CODE=…“ am Ende. $roh: Körper einer rohen POST-Anfrage, $kopf: zusätzliche Kopfzeilen. */
function aufruf(string $dir, string $uri, string $wer, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, ?string $roh = null, array $kopf = []): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/qm', 'PRAXISHERZ_BENUTZER' => $wer,
        'PRAXISHERZ_NAME' => rawurlencode(['anna' => 'Anna Muster', 'ben' => 'Ben Beispiel', 'erika' => 'Dr. med. Erika Beispiel'][$wer] ?? $wer), 'PRAXISHERZ_ROLLE' => $rolle,
        'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('b', 64), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode(PERSONEN)),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))] + $kopf;
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . (isset($GLOBALS["qm_ort"]) ? "\n#ORT=" . $GLOBALS["qm_ort"] : ""); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN' => "$dir/austausch", 'PRAXISHERZ_AUSTAUSCH_DOKUMENTE' => "$dir/dokumente", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
/** Ziel der Weiterleitung nach einer Aktion. */
function ort(string $s): string { return preg_match('/#ORT=(.*)/', $s, $m) ? $m[1] : ''; }
/** Stand des Dokuments, wie ihn das Formular der Seite mitschickt. */
function stand(string $seite): string { return preg_match('/name="stand" value="([^"]*)"/', $seite, $m) ? html_entity_decode($m[1]) : ''; }
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/qm.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
date_default_timezone_set('Europe/Berlin');

$mfa = 'lesen,kuehlschrank';
$tut = static fn(string $aktion, array $mehr = [], string $rechte = 'lesen,kuehlschrank', string $rolle = 'mitarbeiter', string $seite = '/qm/kuehlschrank'): string
    => aufruf($dir, $seite, 'anna', $rechte, $rolle, ['aktion' => $aktion, 'praxisherz-csrf' => $csrf] + $mehr);
$hoch = static fn(string $csv, string $name, int $k = 1, string $rechte = 'lesen,kuehlschrank', string $marke = ''): string
    => aufruf($dir, '/qm/kuehlschrank/hochladen', 'anna', $rechte, 'mitarbeiter', null, $csv, ['HTTP_X_PRAXISHERZ_CSRF' => $marke ?: $csrf, 'HTTP_X_QM_NAME' => rawurlencode($name), 'HTTP_X_QM_K' => (string)$k]);
$json = static fn(string $s): array => (array)json_decode(explode("\n#CODE", $s)[0], true);
$zahl = static fn(string $sql): int => (int)db($dir)->query($sql)->fetchColumn();
$tag = static fn(int $vor): string => date('Y-m-d', strtotime("-$vor days 12:00"));

// ---- Leer: erster Schritt mit einem Klick, wer nur liest, bekommt keine Formulare ----------------------------------
$o = aufruf($dir, '/qm/kuehlschrank', 'anna', $mfa);
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Kühlschrank</h1>') && str_contains($o, 'neu=1'), 'ohne Kühlschrank führt ein Knopf direkt zum Anlegen');
$o = aufruf($dir, '/qm/kuehlschrank', 'ben', 'lesen');
check(str_contains($o, '#CODE=200') && !str_contains($o, 'neu=1') && !str_contains($o, 'data-ks-hoch'), 'nur „lesen“: ansehen ohne Knöpfe');
check(str_contains(aufruf($dir, '/qm/kuehlschrank', 'ben', ''), '#CODE=403'), 'ohne Recht kein Zugang');
foreach (['/qm/kuehlschrank/einstellungen', '/qm/kuehlschrank/datei?id=1'] as $u) check(str_contains(aufruf($dir, $u, 'ben', 'lesen'), '#CODE=403'), "$u nur mit dem Recht");
$neu = ['id' => '0', 'name' => 'Impfstoffe <Labor>', 'symbol' => 'spritze', 'min' => '2', 'max' => '8', 'erwartet' => 'tag', 'absender' => 'bericht@example.org', 'kennung' => '', 'toleranz' => '0'];
check(str_contains(ort($tut('kuehl-speichern', $neu, 'lesen')), 'fehlt+Ihnen+das+Recht') && $zahl('SELECT COUNT(*) FROM kuehlschraenke') === 0, 'anlegen nur mit dem Recht');
check(str_contains(aufruf($dir, '/qm/kuehlschrank', 'anna', $mfa, 'mitarbeiter', ['aktion' => 'kuehl-speichern'] + $neu), '#CODE=403'), 'ohne CSRF abgelehnt');
$o = $tut('kuehl-speichern', ['min' => '9'] + $neu);
check($zahl('SELECT COUNT(*) FROM kuehlschraenke') === 0, 'verdrehter Sollbereich wird nicht gespeichert');
$o = $tut('kuehl-speichern', $neu);
check(str_contains($o, '#CODE=303') && ort($o) !== '' && $zahl('SELECT COUNT(*) FROM kuehlschraenke') === 1, 'angelegt: ' . ort($o));
$o = aufruf($dir, '/qm/kuehlschrank', 'anna', $mfa);
check(str_contains($o, 'Impfstoffe &lt;Labor&gt;') && !str_contains($o, '<Labor>') && str_contains($o, 'data-ks-hoch') && str_contains($o, 'Kein Alarm'), 'Name maskiert, Ablagefeld, „Kein Alarm“');
check(!str_contains($o, 'style="') && !str_contains($o, '<style'), 'keine Stile im HTML (CSP)');
$o = aufruf($dir, '/qm/kuehlschrank/einstellungen', 'anna', $mfa);
check(str_contains($o, 'href="/verwaltung/module') || str_contains($o, 'Bitte den Admin fragen') || str_contains($o, 'Modul Dokumente'), 'ohne das Modul Dokumente steht da, was fehlt');

// ---- Hochladen: Rechte, CSRF, erste Datei wartet, danach von selbst ------------------------------------------------
$csv = static function (int $vor, int $von, int $bis, array $warm = [], array $fehlt = []) use ($tag): string {
    $a = "Datum;Uhrzeit;Innen °C;Fühler °C\n";
    for ($z = strtotime($tag($vor) . sprintf(' %02d:00', $von)); $z < strtotime($tag($vor) . sprintf(' %02d:00', $bis)); $z += 600) {
        $h = (int)date('G', $z);
        if (!in_array($h, $fehlt, true)) $a .= date('d.m.Y;H:i', $z) . ';21,4;' . (in_array($h, $warm, true) ? '9,4' : (date('i', $z) < 30 ? '5,1' : '4,8')) . "\n";
    }
    return $a;
};
$erste = $csv(3, 0, 24, [9]);
check(str_contains($hoch($erste, 'a.csv', 1, 'lesen'), '#CODE=403') && str_contains($hoch($erste, 'a.csv', 1, $mfa, 'falsch'), '#CODE=403') && $zahl('SELECT COUNT(*) FROM kuehl_dateien') === 0, 'Hochladen nur mit Recht und CSRF');
check(str_contains(aufruf($dir, '/qm/kuehlschrank/hochladen', 'anna', $mfa), '#CODE=405'), 'nur POST');
check(str_contains($hoch('', 'leer.csv'), '#CODE=422'), 'leere Datei mit Meldung abgelehnt');
$a = $json($hoch($erste, 'Woche "1" <x>.csv'));
check(($a['stand'] ?? '') === 'wartet' && preg_match('#^/qm/kuehlschrank/datei\?id=(\d+)$#', $a['ziel'], $m) === 1 && $zahl('SELECT COUNT(*) FROM kuehl_werte') === 0, 'neuer Aufbau wartet auf Bestätigung: ' . json_encode($a));
$did = $m[1];
$o = aufruf($dir, "/qm/kuehlschrank/datei?id=$did", 'anna', $mfa);
check(str_contains($o, 'Woche &quot;1&quot; &lt;x&gt;.csv') && str_contains($o, 'passt zum Sollbereich') && preg_match('/name="wahl\[1\]" value="([^"]+)" checked/', $o, $m) === 1, 'Vorschau mit Vorschlag');
check(str_contains(aufruf($dir, '/qm/kuehlschrank', 'anna', $mfa), 'Datei prüfen'), 'Seite nennt die wartende Datei');
$o = $tut('kuehl-bestaetigen', ['id' => $did, 'wahl' => ['1' => html_entity_decode($m[1])]]);
check(str_contains($o, '#CODE=303') && $zahl('SELECT COUNT(*) FROM kuehl_werte') === 144, 'bestätigt und eingelesen: ' . $zahl('SELECT COUNT(*) FROM kuehl_werte'));
$a = $json($hoch($csv(2, 0, 24, [], [2, 3, 4, 5]), 'b.csv'));
check(($a['stand'] ?? '') === 'ok' && $zahl('SELECT COUNT(*) FROM kuehl_werte') === 264, 'gleicher Aufbau danach von selbst: ' . json_encode($a));
check(($json($hoch($erste, 'nochmal.csv'))['stand'] ?? '') === 'doppelt' && $zahl('SELECT COUNT(*) FROM kuehl_werte') === 264, 'dieselbe Datei ein zweites Mal ändert nichts');
$a = $json($hoch("Hallo\nkeine Messwerte hier\n", 'brief.csv'));
check(in_array($a['stand'] ?? '', ['fehler', 'wartet'], true) && str_contains($a['ziel'], 'datei?id='), 'Unlesbares wird nie still verworfen');
$tut('kuehl-verwerfen', ['id' => substr($a['ziel'], strrpos($a['ziel'], '=') + 1)]);

// ---- Offene Frage, Antwort mit einem Klick, Name und Zeit von selbst ------------------------------------------------
$o = aufruf($dir, '/qm/kuehlschrank', 'anna', $mfa);
check(str_contains($o, 'Was wurde unternommen?') && preg_match_all('/name="ereignis\[\]" value="(\d+)"/', $o, $m) >= 1 && str_contains($o, 'data-ks-frage'), 'offene Frage steht gleich da');
$ids = $m[1];
$o = aufruf($dir, '/qm/kuehlschrank', 'ben', 'lesen');
check(!str_contains($o, 'data-ks-frage') && str_contains($o, 'Antwort fehlt') && str_contains($o, 'nachweis.pdf'), 'nur „lesen“: sieht den Stand und die Nachweise, antwortet nicht');
check(str_contains(ort($tut('kuehl-antwort', ['k' => '1', 'ereignis' => $ids, 'wahl' => ['Impfstoffe umgelagert']], 'lesen')), 'fehlt+Ihnen+das+Recht') && $zahl('SELECT COUNT(*) FROM kuehl_antworten') === 0, 'antworten nur mit dem Recht');
$o = $tut('kuehl-antwort', ['k' => '1', 'ereignis' => $ids]);
check(str_contains($o, '#CODE=303') && $zahl('SELECT COUNT(*) FROM kuehl_antworten') === 0, 'leere Antwort zählt nicht');
$hin = $json(aufruf($dir, '/qm/hinweise', 'anna', $mfa))['hinweise'];
check(in_array('err', array_column($hin, 'stufe'), true) && str_starts_with($hin[0]['link'], '/qm/kuehlschrank'), 'Hinweis rot, solange die Antwort fehlt: ' . json_encode($hin[0], JSON_UNESCAPED_UNICODE));
check(!str_contains(aufruf($dir, '/qm/hinweise', 'ben', 'lesen'), 'kuehlschrank'), 'wer nicht antworten darf, bekommt keinen Hinweis');
for ($i = 0; $i < 5 && str_contains($o = aufruf($dir, '/qm/kuehlschrank', 'anna', $mfa), 'Antwort fehlt'); $i++) {
    preg_match_all('/name="ereignis\[\]" value="(\d+)"/', $o, $m);
    preg_match('/name="wahl\[\]" value="([^"]+)"/', $o, $w);
    $letzte = $tut('kuehl-antwort', ['k' => '1', 'ereignis' => $m[1], 'wahl' => [html_entity_decode($w[1])], 'text' => $i ? 'Anzeige 5,0 °C' : 'Text mit <b>']);
}
check($i === 2 && $zahl('SELECT COUNT(*) FROM kuehl_antworten') === 2 && str_contains(ort($letzte), 'ok=kuehl-antwort'), 'Abweichung und Lücke nacheinander beantwortet: ' . $i . ' ' . $zahl('SELECT COUNT(*) FROM kuehl_antworten') . ' ' . ort($letzte));
$o = aufruf($dir, '/qm/kuehlschrank?k=1&tag=' . $tag(3), 'ben', 'lesen');
check(str_contains($o, 'Anna Muster') && str_contains($o, 'Text mit &lt;b&gt;') && !str_contains($o, 'mit <b>'), 'Antwort mit Name, maskiert, für alle sichtbar');
check(!in_array('err', array_column($json(aufruf($dir, '/qm/hinweise', 'anna', $mfa))['hinweise'], 'stufe'), true), 'danach kein roter Hinweis');

// ---- Nachweis -----------------------------------------------------------------------------------------------------
$monat = substr($tag(3), 0, 7);
$o = aufruf($dir, "/qm/kuehlschrank/druck?k=1&monat=$monat", 'ben', 'lesen');
check(str_contains($o, 'Kühlschrank-Nachweis') && str_contains($o, 'Text mit &lt;b&gt;') && str_contains($o, 'Praxis Dr. med. Erika Beispiel') && str_contains($o, 'Geprüft'), 'Druckansicht');
$o = aufruf($dir, "/qm/kuehlschrank/nachweis.pdf?k=1&monat=$monat", 'ben', 'lesen');
check(str_starts_with($o, '%PDF-') && str_contains($o, '%%EOF'), 'PDF');
if (is_executable('/usr/bin/pdftotext')) {
    file_put_contents("$dir/n.pdf", explode("\n#CODE", $o)[0]);
    $text = (string)shell_exec('/usr/bin/pdftotext -layout ' . escapeshellarg("$dir/n.pdf") . ' - 2>/dev/null');
    check(str_contains($text, 'Kühlschrank-Nachweis') && str_contains($text, '9,4') && str_contains($text, 'Anna Muster') && str_contains($text, 'Zeiten ohne Messwerte'), 'Text im PDF');
}
foreach (["k=1&monat=2099-01", 'k=9&monat=' . $monat, 'k=1&monat=2026-13', 'k=1'] as $q) check(str_contains(aufruf($dir, "/qm/kuehlschrank/nachweis.pdf?$q", 'ben', 'lesen'), '#CODE=404'), "kein Nachweis für $q");

// ---- E-Mail-Weg: Austauschordner des Moduls Dokumente ----------------------------------------------------------------
mkdir("$dir/dokumente", 0700);
aufruf($dir, '/qm/hinweise', 'anna', $mfa);
check((json_decode((string)file_get_contents("$dir/dokumente/absender.json"), true)['absender'] ?? null) === ['bericht@example.org'], 'QM nennt den Absender');
$mail = static function (string $hex, array $dateien, array $mehr = []) use ($dir): void {
    $liste = [];
    foreach ($dateien as $i => [$name, $inhalt, $art]) {
        file_put_contents("$dir/dokumente/mail-20261201_070500-$hex-$i.$art", $inhalt);
        $liste[] = ['datei' => "mail-20261201_070500-$hex-$i.$art", 'name' => $name, 'art' => $art];
    }
    file_put_contents("$dir/dokumente/mail-20261201_070500-$hex.json", json_encode(['format' => 1, 'von' => 'bericht@example.org', 'betreff' => 'Bericht', 'zeit' => time(), 'bestaetigt' => 'ja', 'dateien' => $liste, 'zu_gross' => [], 'andere' => []] + $mehr));
};
$mail('0a1b2c3d4e5f', [['tag.csv', $csv(1, 0, 24), 'csv'], ['Bericht ' . $monat . '.pdf', "%PDF-1.4\n% erfunden\n", 'pdf']]);
aufruf($dir, '/qm/hinweise', 'ben', 'lesen');
check($zahl('SELECT COUNT(*) FROM kuehl_werte') === 408 && glob("$dir/dokumente/mail-*") === [], 'E-Mail wird mit der Abfrage der Hinweise eingelesen und aufgeräumt: ' . $zahl('SELECT COUNT(*) FROM kuehl_werte'));
$beleg = $zahl("SELECT id FROM kuehl_dateien WHERE art = 'pdf'");
$status = (string)db($dir)->query("SELECT status FROM kuehl_dateien WHERE art = 'pdf'")->fetchColumn();
if ($status === 'beleg') {
    $o = aufruf($dir, "/qm/kuehlschrank/beleg/$beleg.pdf", 'ben', 'lesen');
    check(str_starts_with($o, '%PDF-1.4'), 'PDF des Geräts als Beleg abrufbar');
} else check($status === 'wartet', 'PDF wartet auf den Monat');
check(str_contains(aufruf($dir, '/qm/kuehlschrank/beleg/1.pdf', 'ben', 'lesen'), '#CODE=404'), 'CSV gibt es nicht als Beleg');
file_put_contents("$dir/dokumente/mail-20261201_070600-ffffffffffff.json", json_encode(['format' => 1, 'von' => 'bericht@example.org', 'betreff' => 'x', 'zeit' => time(), 'bestaetigt' => 'ja', 'dateien' => [], 'zu_gross' => ['riesig.csv'], 'andere' => ['werte.xlsx']]));
aufruf($dir, '/qm/hinweise', 'ben', 'lesen');
$o = aufruf($dir, '/qm/kuehlschrank/einstellungen', 'anna', $mfa);
check(str_contains($o, 'riesig.csv') && str_contains($o, 'zu groß') && str_contains($o, 'werte.xlsx') && str_contains($o, 'Dieses Format'), 'nicht lesbare Anhänge stehen mit Grund in der Liste');
file_put_contents("$dir/dokumente/mail-20261201_070700-eeeeeeeeeeee.json", '{"format":1,"dateien":[{"datei":"../../daten/qm.db","name":"x"}]}');
aufruf($dir, '/qm/hinweise', 'ben', 'lesen');
check(is_file("$dir/daten/qm.db"), 'fremde Pfade werden nie angefasst');

// ---- Einstellungen, Löschen nur Admin ------------------------------------------------------------------------------
$o = aufruf($dir, '/qm/kuehlschrank/einstellungen?k=1', 'anna', $mfa);
check(str_contains($o, 'value="bericht@example.org"') && !str_contains($o, 'kuehl-loeschen') && !str_contains($o, 'kuehl-zuruecknehmen'), 'ohne Admin kein Löschen');
check(str_contains(ort($tut('kuehl-loeschen', ['id' => '1'])), 'fehlt+Ihnen+das+Recht'), 'Löschen nur Admin');
$o = aufruf($dir, '/qm/kuehlschrank/einstellungen?k=1', 'erika', '', 'admin');
check(preg_match('/<button[^>]*data-loeschen=/', $o) === 1 && str_contains($o, 'kuehl-loeschen'), 'Admin löscht mit Rückfrage');
$tut('kuehl-aus', ['id' => '1', 'aus' => '1']);
check(json_decode((string)file_get_contents("$dir/dokumente/absender.json"), true)['absender'] === [], 'stillgelegt: Absender nicht mehr genannt');
$o = $tut('kuehl-loeschen', ['id' => '1'], $mfa, 'admin');
check(str_contains($o, '#CODE=303') && $zahl('SELECT COUNT(*) FROM kuehlschraenke') === 0 && $zahl('SELECT COUNT(*) FROM kuehl_werte') === 0, 'gelöscht samt Werten');

// ---- Löschfrist: nur noch nennen, eingestellt wird unter Einrichtung → Übersichten ------------------------------------
$o = aufruf($dir, '/qm/kuehlschrank/einstellungen', 'erika', '', 'admin');
check(str_contains($o, 'nach 5 Jahren gelöscht') && str_contains($o, 'Einrichtung → Übersichten') && !str_contains($o, 'name="jahre"') && !str_contains($o, 'kuehl-jahre'), 'Aufbewahrung ohne eigenes Formular');

echo "qm kühlschrank, seiten: alle Tests grün\n";
