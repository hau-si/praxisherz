<?php
declare(strict_types=1);
// Modul qm, Fehler- und Beschwerdebuch: Einstieg public/index.php je Route in einem eigenen PHP-Prozess mit open_basedir (Rechte, CSRF, ohne Namen,
// Maßnahmen, Teambesprechung, Nachweis, Hinweise, Knopfleiste). Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/qm-fehler-seiten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$csrf = str_repeat('b', 64);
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
    $env = ['PRAXISHERZ_AUSTAUSCH_FRAGEBOGEN' => "$dir/austausch", 'PRAXISHERZ_AUSTAUSCH_DOKUMENTE' => "$dir/dokumente", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_SUITE_HILFE' => dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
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
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/qm.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
date_default_timezone_set('Europe/Berlin');

$tut = static fn(string $aktion, array $mehr = [], string $wer = 'erika', string $rechte = 'lesen,fehlerbuch'): string
    => aufruf($dir, '/qm/fehler', $wer, $rechte, 'mitarbeiter', ['aktion' => $aktion, 'praxisherz-csrf' => $csrf] + $mehr);
$seite = static fn(string $uri, string $wer = 'erika', string $rechte = 'lesen,fehlerbuch', string $rolle = 'mitarbeiter'): string => aufruf($dir, $uri, $wer, $rechte, $rolle);
$zeile = static fn(int $id): array => db($dir)->query("SELECT * FROM fehlerbuch WHERE id = $id")->fetch() ?: [];
$heute = date('Y-m-d');
$ein = ['art' => 'fehler', 'bereich' => 'labor', 'tag' => $heute, 'text' => 'Probe <b>zu spät</b> fertig'];

// ---- Zugang, CSRF, Eintragen für alle ---------------------------------------------------------------------------------
check(str_contains($seite('/qm/fehler', 'ben', ''), '#CODE=403'), 'ohne Recht im QM kein Zugang');
check(str_contains($tut('fehler-eintragen', $ein, 'ben', ''), '#CODE=403'), 'ohne Recht im QM auch kein Eintragen');
$o = $seite('/qm/fehler', 'ben', 'lesen');
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Fehler und Beschwerden</h1>') && str_contains($o, 'fehler?neu=1') && !str_contains($o, 'style="'), 'leere Seite führt zum Eintragen');
$o = $seite('/qm/fehler?neu=1', 'ben', 'lesen');
check(str_contains($o, 'Bitte keine Patientennamen eintragen.') && str_contains($o, 'name="ohne"') && str_contains($o, 'value="' . $heute . '"') && substr_count($o, 'name="bereich"') === 7 && substr_count($o, 'name="art"') === 3, 'Formular vollständig');
check(str_contains($o, 'autocomplete="off" data-fe-neu') && str_contains($o, 'danach nicht mehr ändern') && !str_contains($seite('/qm/fehler?neu=1'), 'danach nicht mehr ändern'), 'Formular bleibt nicht im Browser stehen; Folge des Hakens steht dabei');
foreach ([[], ['praxisherz-csrf' => str_repeat('c', 64)]] as $falsch) check(str_contains(aufruf($dir, '/qm/fehler', 'ben', 'lesen', 'mitarbeiter', ['aktion' => 'fehler-eintragen'] + $falsch + $ein), '#CODE=403'), 'CSRF geprüft');
check(str_contains(aufruf($dir, '/qm/fehler', 'ben', 'lesen', 'mitarbeiter', ['aktion' => 'fehler-eintragen', 'praxisherz-csrf' => $csrf] + $ein, null, ['HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'fremde Seite abgelehnt');
check((int)db($dir)->query('SELECT COUNT(*) FROM fehlerbuch')->fetchColumn() === 0, 'nichts gespeichert');
$mit = $tut('fehler-eintragen', $ein, 'ben', 'lesen');
$a = (int)db($dir)->query('SELECT id FROM fehlerbuch')->fetchColumn();
check(str_contains($mit, '#CODE=303') && $a > 0 && $zeile($a)['name'] === 'Ben Beispiel', 'eintragen darf jede Person mit QM-Zugang');

// ---- Ohne Namen: gleiche Antwort, nichts gespeichert, niemandes Eintrag ---------------------------------------------------
$ohne = $tut('fehler-eintragen', ['ohne' => '1', 'text' => 'Etikett fehlte'] + $ein, 'ben', 'lesen');
check(ort($ohne) === ort($mit) && !str_contains(ort($ohne), 'ben') && $ohne === $mit, 'ohne Namen dieselbe Antwort wie mit Namen: ' . ort($ohne));
$b = (int)db($dir)->query('SELECT id FROM fehlerbuch WHERE id <> ' . $a)->fetchColumn();
check($zeile($b)['login'] === '' && $zeile($b)['name'] === '', 'ohne Namen gespeichert');
$alles = '';
$d = db($dir);
foreach ($d->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) as $tab) foreach ($d->query("SELECT * FROM \"$tab\"") as $z) if ($tab !== 'fehlerbuch' || (int)$z['id'] !== $a) $alles .= $tab . json_encode($z, JSON_UNESCAPED_UNICODE) . "\n";
check(!str_contains($alles, 'ben"') && !str_contains($alles, 'Ben Beispiel'), 'in keiner Tabelle steht, wer ohne Namen eingetragen hat');
check(!preg_match('/fehlerbuch.*(' . date('Y-m-d') . '[ T]\d|' . intdiv(time(), 1000) . '\d{3})/', $alles), 'keine Uhrzeit am Eintrag');
$o = $seite("/qm/fehler?e=$b", 'ben', 'lesen');
check(str_contains($o, 'ohne Namen eingetragen') && !str_contains($o, 'aendern=1') && !str_contains($o, 'fehler-loeschen'), 'ohne Namen: auch für die eintragende Person kein Stift');
check(!str_contains($seite("/qm/fehler?e=$b&aendern=1", 'ben', 'lesen'), 'value="fehler-aendern"'), 'auch nicht über die Adresse');
check(str_contains(rawurldecode(ort($tut('fehler-aendern', ['id' => $b, 'text' => 'x'] + $ein, 'ben', 'lesen'))), 'eigenen+Eintrag') && $zeile($b)['text'] === 'Etikett fehlte', 'auch nicht über die Anfrage');
check($seite("/qm/fehler?e=$b", 'ben', 'lesen') !== '' && str_replace(['Anna Muster', 'anna', 'AM'], ['Ben Beispiel', 'ben', 'BB'], explode('<main', $seite("/qm/fehler?e=$b", 'anna', 'lesen'))[1]) === explode('<main', $seite("/qm/fehler?e=$b", 'ben', 'lesen'))[1], 'die Seite sieht für alle gleich aus');

// ---- Eigener Eintrag, solange er neu ist; alles andere nur mit Recht ---------------------------------------------------------
$o = $seite("/qm/fehler?e=$a", 'ben', 'lesen');
check(str_contains($o, 'aendern=1') && !str_contains($o, 'value="fehler-') && str_contains($o, 'Probe &lt;b&gt;zu spät&lt;/b&gt; fertig'), 'eigener Eintrag: Stift, sonst nur ansehen; Text maskiert');
$o = $seite("/qm/fehler?e=$a", 'anna', 'lesen');
check(str_contains($o, 'von Ben Beispiel') && !str_contains($o, 'aendern=1'), 'andere sehen den Eintrag, ändern ihn nicht');
check(ort($tut('fehler-aendern', ['id' => $a, 'text' => 'Probe zu spät'] + $ein, 'ben', 'lesen')) === "/qm/fehler?e=$a&ok=gespeichert" && $zeile($a)['text'] === 'Probe zu spät', 'eigenen Text geändert');
$tut('fehler-aendern', ['id' => $a, 'text' => 'x'] + $ein, 'anna', 'lesen');
check($zeile($a)['text'] === 'Probe zu spät', 'fremder Eintrag unverändert');
$vorher = [$zeile($a), $zeile($b)];
foreach (['fehler-angabe' => ['id' => $a, 'feld' => 'weg', 'wert' => 'brief'], 'fehler-massnahme' => ['eintrag' => $a, 'titel' => 'x', 'pruefung' => $heute], 'fehler-massnahme-status' => ['eintrag' => $a, 'id' => 1, 'erledigt' => '1'],
    'fehler-massnahme-loeschen' => ['eintrag' => $a, 'id' => 1], 'fehler-team' => ['id' => $a, 'an' => '1'], 'fehler-besprochen' => ['id' => $a, 'ja' => '1'], 'fehler-erledigt' => ['id' => $a, 'ergebnis' => 'x'], 'fehler-oeffnen' => ['id' => $a], 'fehler-loeschen' => ['id' => $a]] as $akt => $felder)
    foreach (['lesen', 'lesen,kuehlschrank,schreiben,befragung,vidieren,vorlegen'] as $rechte) check(str_contains(ort($tut($akt, $felder, 'ben', $rechte)), 'fehlt+Ihnen+das+Recht'), "$akt nur mit dem Recht");
check($vorher === [$zeile($a), $zeile($b)] && (int)db($dir)->query('SELECT COUNT(*) FROM massnahmen')->fetchColumn() === 0, 'nichts verändert');

// ---- Mit Recht: Maßnahme, Teambesprechung, erledigen ---------------------------------------------------------------------------
$o = $seite("/qm/fehler?e=$b");
check(str_contains($o, 'Maßnahme festlegen') && str_contains($o, '<option selected>Dr. med. Erika Beispiel</option>') && str_contains($o, 'data-loeschen="Eintrag löschen?"') && str_contains($o, 'Schon gelöst?'), 'Knöpfe mit dem Recht');
check(str_contains(ort($tut('fehler-massnahme', ['eintrag' => $a, 'id' => 0, 'titel' => 'Früher bereitstellen', 'zustaendig' => 'Anna Muster', 'pruefung' => date('Y-m-d', time() + 86400 * 5)])), 'ok=fehler-massnahme') && $zeile($a)['stand'] === 'arbeit', 'Maßnahme ⇒ in Arbeit');
$mid = (int)db($dir)->query('SELECT id FROM massnahmen')->fetchColumn();
$o = $seite("/qm/fehler?e=$a");
check(str_contains($o, 'Früher bereitstellen') && str_contains($o, 'zuständig: Anna Muster') && str_contains($o, 'fehler-massnahme-loeschen') && str_contains($o, 'Weitere Maßnahme'), 'Maßnahme am Eintrag');
$o = $seite("/qm/fehler?e=$a", 'ben', 'lesen');
check(str_contains($o, 'Früher bereitstellen') && !str_contains($o, 'value="fehler-') && !str_contains($o, 'aendern=1'), 'ohne Recht: sehen, was daraus wurde; in Arbeit kein Stift mehr');
$o = $seite('/qm/befragung', 'erika', 'lesen,befragung');
check(!str_contains($o, 'Früher bereitstellen') && !str_contains($seite('/qm/befragung/druck', 'erika', 'lesen,befragung'), 'Früher bereitstellen'), 'nicht zwischen den Maßnahmen der Befragung');
aufruf($dir, '/qm/befragung', 'erika', 'lesen,befragung', 'mitarbeiter', ['aktion' => 'massnahme-loeschen', 'praxisherz-csrf' => $csrf, 'id' => $mid]);
aufruf($dir, '/qm/befragung', 'erika', 'lesen,befragung', 'mitarbeiter', ['aktion' => 'massnahme-status', 'praxisherz-csrf' => $csrf, 'id' => $mid, 'erledigt' => '1']);
check(db($dir)->query("SELECT status FROM massnahmen WHERE id = $mid")->fetchColumn() === 'offen', 'Recht „befragung“ kommt nicht an die Maßnahmen des Fehlerbuchs');
$tut('fehler-team', ['id' => $a, 'an' => '1']); $tut('fehler-team', ['id' => $b, 'an' => '1']);
$o = $seite('/qm/fehler?ansicht=team', 'erika', 'lesen,fehlerbuch,schreiben');
check(substr_count($o, 'data-fe-sofort') === 2 && str_contains($o, 'geruest=teambesprechung') && str_contains($o, '/qm/fehler/team'), 'Punkte der Teambesprechung');
check(!str_contains($seite('/qm/fehler?ansicht=team', 'ben', 'lesen'), 'data-fe-sofort'), 'abhaken nur mit Recht');
$o = $seite('/qm/neu?geruest=teambesprechung', 'erika', 'lesen,schreiben');
check(preg_match('/value="teambesprechung"[^>]* checked/', $o) && preg_match('/name="punkte" value="1" checked/', $o) && str_contains($o, 'die 2 offenen Punkte'), 'Gerüst und Punkte vorgewählt');
check(preg_match('/name="punkte" value="1">/', $seite('/qm/neu', 'erika', 'lesen,schreiben')) === 1, 'sonst nur auf Wunsch');
$neu = static fn(array $mehr): string => aufruf($dir, '/qm/neu', 'erika', 'lesen,schreiben', 'mitarbeiter', ['aktion' => 'anlegen', 'praxisherz-csrf' => $csrf, 'titel' => 'Teambesprechung', 'ordner' => '0', 'tags' => '', 'geruest' => 'teambesprechung'] + $mehr);
$inhalt = static fn(): string => (string)db($dir)->query('SELECT inhalt FROM versionen ORDER BY id DESC LIMIT 1')->fetchColumn();
$neu([]); check(!str_contains($inhalt(), 'Etikett'), 'ohne Haken bleibt das Protokoll leer');
$neu(['punkte' => '1']); check(str_contains($inhalt(), 'Etikett fehlte (Fehler, Labor') && str_contains($inhalt(), 'Probe zu spät') && !str_contains($inhalt(), 'Ben'), 'Protokoll mit Punkten, ohne Namen');
$tut('fehler-besprochen', ['id' => $b, 'ja' => '1']);
check($zeile($b)['besprochen'] === $heute && str_contains($seite('/qm/fehler?ansicht=team'), 'Heute besprochen'), 'abgehakt');
check(str_contains(ort($tut('fehler-erledigt', ['id' => $a, 'ergebnis' => ''])), 'fehler=Bitte'), 'erledigt nur mit Satz');
$tut('fehler-erledigt', ['id' => $a, 'ergebnis' => 'Proben stehen um 11 <Uhr> bereit.']);
check($zeile($a)['stand'] === 'erledigt' && str_contains($seite("/qm/fehler?e=$a", 'ben', 'lesen'), 'Proben stehen um 11 &lt;Uhr&gt; bereit.'), 'erledigt, für alle zu lesen');

// ---- Nachweis ohne Namen --------------------------------------------------------------------------------------------------------
foreach (['/qm/fehler/druck', '/qm/fehler/druck?zeit=alle', '/qm/fehler/druck?zeit[]=x', '/qm/fehler/team'] as $u) {
    $o = $seite($u, 'ben', 'lesen');
    check(str_contains($o, '#CODE=200') && !str_contains($o, 'Ben Beispiel') && !str_contains($o, 'Anna Muster') && !preg_match('/\b(ben|anna)\b/', $o), "$u ohne Namen");
}
$o = $seite('/qm/fehler/druck');
check(str_contains($o, 'Früher bereitstellen, erledigt ') && str_contains($o, 'Einträge: 2') && str_contains($o, 'Labor' . "\u{A0}" . '2.'), 'Nachweis mit Maßnahme, Stand und Häufung');

// ---- Hinweise und Knopfleiste ---------------------------------------------------------------------------------------------------
$h = static fn(string $rechte): array => (array)json_decode(explode("\n#CODE", $seite('/qm/hinweise', 'erika', $rechte))[0], true);
$fe = static fn(array $h): array => array_values(array_filter($h['hinweise'] ?? [], static fn(array $x): bool => str_contains($x['link'], '/fehler')));
check(count($fe($h('lesen,fehlerbuch'))) === 1 && $fe($h('fehlerbuch'))[0]['titel'] === '1 neuer Eintrag' && !str_contains(json_encode($h('lesen,fehlerbuch')), 'Etikett'), 'Hinweis nur mit der Zahl');
check($fe($h('lesen,kuehlschrank,befragung,vorlegen,schreiben,vidieren')) === [], 'Hinweise nur für Zuständige');
foreach (['/qm/', '/qm/handbuch', '/qm/fehler', '/qm/import', '/qm/kuehlschrank'] as $u) {
    $o = $seite($u, 'erika', '', 'admin');
    preg_match('/<nav class="start-tools[^>]*>(.*?)<\/nav>/s', $o, $n);
    check(substr_count($n[1] ?? '', '<a ') === 5 && substr_count($n[1], 'aria-current') === 1, "$u: fünf Knöpfe, einer aktiv");
}
foreach ([-2, -1] as $tage) db($dir)->exec("INSERT INTO massnahmen (titel, frage, beschlossen, zustaendig, pruefung, status, ergebnis, erledigt_am, von, angelegt, eintrag) VALUES ('Spät', '', '2026-01-02', '', '" . date('Y-m-d', time() + 86400 * $tage) . "', 'offen', '', '', '', 0, $b)");
$z = array_sum(array_column($fe($h('lesen,fehlerbuch')), 'zahl'));
check($z === 3 && preg_match('/Fehler und Beschwerden<span class="zaehler[^>]*>' . $z . '</', $seite('/qm/fehler')) === 1, 'Zähler am Knopf und in der Seitenleiste gleich');
db($dir)->exec("DELETE FROM massnahmen WHERE eintrag = $b");
check(str_contains($seite('/qm/handbuch', 'erika', 'lesen,schreiben'), 'href="/qm/import"') && !str_contains($seite('/qm/handbuch', 'ben', 'lesen'), 'href="/qm/import"'), 'Import steht im Handbuch, nur mit Recht');
foreach (["?e=$a", '?e=abc', '?e[]=1', '?e=999', '?stand=erledigt&alle=1', '?stand[]=x', "?e=$a&m[]=1", '?ansicht[]=team'] as $u) check(str_contains($seite('/qm/fehler' . $u), '#CODE=200'), "Seite hält stand: $u");
$tut('fehler-loeschen', ['id' => $a]);
check($zeile($a) === [] && (int)db($dir)->query('SELECT COUNT(*) FROM massnahmen')->fetchColumn() === 0, 'gelöscht samt Maßnahme');
// Unfälle im Team: Verweis ins Verbandbuch, nur für Personen mit Zugang zum Modul Personal
$mitMenue = static fn(array $ids): string => aufruf($dir, '/qm/fehler', 'ben', 'lesen', 'mitarbeiter', null, null, ['PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => array_fill_keys(array_keys($ids), 'x'), 'ids' => $ids]))]);
check(str_contains($mitMenue(['/qm/' => 'qm', '/personal/' => 'personal']), '<a href="/personal/verbandbuch">Verbandbuch im Modul Personal</a>'), 'Verweis auf das Verbandbuch');
check(!str_contains($mitMenue(['/qm/' => 'qm']), 'verbandbuch') && !str_contains($seite('/qm/fehler', 'ben', 'lesen'), 'verbandbuch'), 'ohne das Modul Personal kein Verweis');

echo "qm fehlerbuch seiten: alle Tests grün\n";
