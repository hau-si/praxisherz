<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/Vorsorge.php';
// Modul Fragebogen: Einstieg public/index.php je Route in einem eigenen PHP-Prozess (Kopfzeilen der Basis nachgestellt, open_basedir wie im Betrieb).
// Ohne Briefkasten; der Weg über den Briefkasten steht in tests/fragebogen.php. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fragebogen-seiten-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ausgang'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/fragebogen.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
define('BASEDIR', implode(':', [realpath($dir) . '/', dirname(__DIR__, 3) . '/', '/usr/bin/', '/tmp/']));
const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

/** Ruft eine Seite auf; Ausgabe mit „#CODE=…“ und „#ORT=…“ (Weiterleitung) am Ende. */
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
function aufruf(string $dir, string $uri, string $rechte, string $rolle = 'mitarbeiter', ?array $post = null, array $kopf = [], ?string $roh = null): string {
    $server = $kopf + ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post !== null || $roh !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/fragebogen', 'PRAXISHERZ_BENUTZER' => 'anna',
        'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => $rolle, 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'HTTP_HOST' => 'praxis.example.org',
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']))];
    $get = [];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = 'require ' . var_export($GLOBALS['fb_hilfe'] ?? dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; $_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post ?? [], true) . ';'
        . ' $GLOBALS["fb_test_modul"] = new PraxisherzModul("fragebogen", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200) . "\n#ORT=" . ($GLOBALS["fb_ort"] ?? ""); });'
        . ' require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_FRAGEBOGEN_SCORES' => $GLOBALS['fb_scores'] ?? "$dir/keine-scores", 'PRAXISHERZ_FRISTEN_DATEI' => (string)getenv('PRAXISHERZ_FRISTEN_DATEI'), 'PRAXISHERZ_DATEN' => "$dir/daten", 'PATH' => '/usr/bin:/bin', 'PRAXISHERZ_AUSTAUSCH_SIGNATUR' => "$dir/austausch", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten"];
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-d', 'open_basedir=' . BASEDIR, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if ($roh !== null) fwrite($pipes[0], $roh);
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
}
function db(string $dir): PDO { return new PDO('sqlite:' . $dir . '/daten/fragebogen.db', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
function ort(string $o): string { return preg_match('/#ORT=(.*)$/', $o, $m) ? $m[1] : ''; }
$post = static fn(array $d) => $d + ['praxisherz-csrf' => CSRF];

// Zugang
check(str_contains(aufruf($dir, '/fragebogen/', ''), '#CODE=403'), 'ohne Recht kein Zugang');
$o = aufruf($dir, '/fragebogen/', 'einladen,lesen');
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Fragebögen</h1>') && str_contains($o, 'Neuen Fragebogen schicken') && str_contains($o, 'Der Briefkasten ist noch nicht verbunden'), 'Startseite');
check(str_contains($o, 'Aufnahmebogen') && !str_contains($o, 'CAT-Test (COPD)</b>') && !str_contains($o, 'href="/fragebogen/einstellungen"') && !str_contains($o, 'href="/fragebogen/vorlagen"'), 'Muster, CAT aus, keine Einstellungen/Vorlagen für die MFA');
check(!str_contains($o, ' style="'), 'keine Inline-Stile (CSP)');
check(str_contains(aufruf($dir, '/fragebogen/einstellungen', 'einladen,lesen'), '#CODE=403'), 'Einstellungen nur für Admins');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen', 'einladen,lesen'), '#CODE=403'), 'Vorlagen nur mit Recht');
check(str_contains(aufruf($dir, '/fragebogen/', 'vorlagen'), '#CODE=303'), 'nur Vorlagen: weiter zu den Vorlagen');
$o = aufruf($dir, '/fragebogen/', 'einladen');
check(str_contains($o, 'class="fb-fehlt') === (str_contains($o, 'noch nicht eingerichtet (Einrichtung → Verbindungen → ') || str_contains($o, 'kein Bondrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“).') || str_contains($o, 'kein Unterschriftenpad eingerichtet (Signatur')), 'graue Versandknöpfe nennen lesbar, was fehlt und wo');
check(!str_contains($o, '>Ausgefüllt') && str_contains($o, '>Verschickt'), 'ohne „lesen“ keine Antworten');
check(str_contains($o, 'data-fb-verschluesselung="') === str_contains($o, 'data-fb-verschluesselung="ersatz"'), 'Startseite zeigt die Verschlüsselung nur beim Ersatzverfahren');

// Einladen (ohne Briefkasten: angelegt, aber nicht verschickt)
$bogen = (int)db($dir)->query("SELECT id FROM boegen WHERE muster = 'aufnahme'")->fetchColumn();
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', ['aktion' => 'einladen', 'bogen' => (string)$bogen]), '#CODE=403'), 'POST ohne CSRF');
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen]), ['HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'POST von fremder Seite');
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']));
check(str_contains(ort($o), 'fehler=') && (int)db($dir)->query('SELECT COUNT(*) FROM einladungen')->fetchColumn() === 0, 'Einladen ohne Recht');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-02-31', 'weg' => 'qr']));
check(str_contains(urldecode(ort($o)), 'Geburtsdatum'), 'ungültiges Geburtsdatum');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Max Mustermann', 'geburtsdatum' => '', 'weg' => 'qr']));
$e = db($dir)->query('SELECT * FROM einladungen')->fetch();
check(str_contains(ort($o), 'ok=eingeladen') && $e['geburtsdatum'] === '' && json_decode($e['fest'], true)['geb_fehlt'] === true, 'ohne Geburtsdatum: geht hinaus, vermerkt');
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen'), 'data-fb-geb-fehlt hidden'), 'Hinweis unter den Feldern (fragebogen.js blendet ihn ein)');
check(str_contains(aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $e['id'], 'einladen'), 'Ohne Geburtsdatum verschickt: Wer den Link hat, kann den Bogen öffnen'), 'Hinweis an der Einladung');
db($dir)->exec('DELETE FROM einladungen');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'weg' => 'sms']));
check(str_contains(urldecode(ort($o)), 'Handynummer'), 'SMS ohne Nummer');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '0170 1234567', 'weg' => 'qr']));
$e = db($dir)->query('SELECT * FROM einladungen')->fetch();
check($e && $e['status'] === 'neu' && $e['name'] === 'Max Mustermann' && str_contains(ort($o), 'reiter=verschickt&id=' . $e['id']) && str_contains(ort($o), 'ok=eingeladen'), 'Einladung angelegt');
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $e['id'], 'einladen');
check(str_contains($o, 'Max Mustermann') && str_contains($o, 'wird übertragen') && str_contains($o, 'Zurückziehen'), 'offene Einladung');
check(str_contains(aufruf($dir, '/fragebogen/druck/' . $e['id'], 'einladen'), '#CODE=404'), 'Bon erst mit Briefkasten');
// „Rückgängig“ gleich nach dem Verschicken: nur kurz und nur mit dem Recht zum Schicken
$rk = new PDO('sqlite:' . (glob("$dir/{daten,fragebogen}/*.db", GLOB_BRACE) ?: glob("$dir/*.db"))[0]);
$versandt = static fn(int $vor) => $rk->prepare('UPDATE einladungen SET nachrichten = ? WHERE id = ?')->execute([json_encode([['art' => 'SMS', 'job' => '20260101-000000-abcdef', 'zeit' => time() - $vor, 'rueck' => 'neu', 'wege' => '']]), $e['id']]);
$versandt(0);
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&ok=gesendet&id=' . $e['id'], 'einladen');
check(preg_match('/<form [^>]*data-rueck="(9|10)"[^>]*>.*?value="senden-zurueck".*?Rückgängig<\/button>/s', $o) === 1, 'Knopf Rückgängig nach dem Verschicken');
check(!str_contains(aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $e['id'], 'einladen'), 'data-rueck'), 'nicht auf anderen Aufrufen');
check(str_contains(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden-zurueck', 'id' => $e['id']]))), 'fehler='), 'schon unterwegs: Meldung');
$versandt(30);
check(!str_contains(aufruf($dir, '/fragebogen/?reiter=verschickt&ok=gesendet&id=' . $e['id'], 'einladen'), 'data-rueck'), 'nach ein paar Sekunden weg');
$rk = null;
check(str_contains(aufruf($dir, '/fragebogen/pdf/' . $e['id'], 'einladen'), '#CODE=403'), 'PDF nur mit „lesen“');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'zurueckziehen', 'id' => $e['id']]));
check(str_contains(ort($o), 'ok=zurueck') && db($dir)->query('SELECT status FROM einladungen')->fetchColumn() === 'zurueckgezogen', 'zurückgezogen');

// Briefkasten eintragen (nicht erreichbar): gespeichert, Prüfung scheitert
check(str_contains(aufruf($dir, '/fragebogen/einstellungen', '', 'admin'), 'Verschlüsselung neuer Einladungen'), 'Einstellungen → Briefkasten zeigt das Verschlüsselungsverfahren');
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => 'briefkasten', 'url' => 'https://192.0.2.1', 'schluessel' => 'zu-kurz']));
check(str_contains(urldecode(ort($o)), 'Format'), 'Schlüssel geprüft');
check(str_ends_with(ort($o), '#briefkasten'), 'Fehler am selben Teil');
// Veränderter Briefkasten: Anleitung und Bestätigen, nur für Admins
$bkSetzen = static function (array $w) use ($dir): void { foreach ($w as $n => $x) db($dir)->prepare('INSERT OR REPLACE INTO einstellungen (name, wert) VALUES (?, ?)')->execute([$n, $x]); };
$bkSetzen(['bk_url' => 'https://192.0.2.1', 'bk_schluessel' => 'x', 'bk_pruefung' => json_encode(['zeit' => time(), 'stufe' => 'ok']), 'bk_pruefung_alarm' => json_encode(['zeit' => time() - 900, 'vorbei' => time() - 60, 'meldung' => 'passt nicht: <b>x</b>', 'abweichend' => ['x']])]);
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin');
check(str_contains($o, 'war verändert') && str_contains($o, 'Geprüft, Hinweis beenden') && str_contains($o, 'neu koppeln') && str_contains($o, '&lt;b&gt;x') && str_contains($o, 'Das bemerkt sie nicht'), 'Vorfall mit Anleitung');
check(str_contains(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'briefkasten-bestaetigen']))), 'fehler=') && db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'bk_pruefung_alarm'")->fetchColumn() !== '', 'bestätigen nur als Admin');
$bkSetzen(['bk_url' => '', 'bk_schluessel' => '', 'bk_pruefung' => '', 'bk_pruefung_alarm' => '']);
// Einstellungen nach Thema: je Teil ein Formular, das nur seine Felder ändert
$es = static fn() => json_decode((string)db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'einstellungen'")->fetchColumn(), true) ?: [];
$ss = static fn() => json_decode((string)db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'score_einstellungen'")->fetchColumn(), true) ?: [];
$sp = static function (string $aktion, array $f) use ($dir, $post): string { return ort(aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => $aktion] + $f))); };
check($sp('ablage', ['automatisch' => '1']) === '/fragebogen/einstellungen?ok=einst#ablage', 'automatische Ablage');
check($sp('kontaktdaten', ['kontakt_telefon' => 'zusatz', 'kontakt_email' => 'leer']) === '/fragebogen/einstellungen?ok=einst#kontaktdaten', 'Kontaktdaten');
// Löschfristen aus der Zeit vor den zentralen Fristen bleiben beim Speichern der übrigen Einstellungen stehen
db($dir)->prepare("UPDATE einstellungen SET wert = ? WHERE name = 'einstellungen'")->execute([json_encode(['behalten_tage' => 60, 'abgelaufen_tage' => 20, 'ohne_tage' => 45] + $es())]);
db($dir)->prepare("REPLACE INTO einstellungen (name, wert) VALUES ('score_einstellungen', ?)")->execute([json_encode(['verlauf_tage' => 365])]);
check($sp('score-einstellungen', ['angaben_tage' => '90']) === '/fragebogen/einstellungen?ok=einst#scores', 'Scores');
check($sp('eintragstypen', ['eintrag_familie' => 'fa', 'eintrag_sozial' => 'soz', 'eintrag_alkohol' => 'alc', 'score_kuerzel' => 'SC']) === '/fragebogen/einstellungen?ok=einst#eintraege', 'Kürzel');
check($sp('schutz', ['faktor' => 'waehlen', 'link_tage' => '10']) === '/fragebogen/einstellungen?ok=einst#schutz', 'Schutz');
$eJetzt = $es();
check(($eJetzt['kontakt_wer'] ?? '') === 'Anna Muster' && time() - (int)($eJetzt['kontakt_wann'] ?? 0) < 120 && str_contains(aufruf($dir, '/fragebogen/einstellungen', '', 'admin'), 'von Anna Muster.'), 'neue Kontaktdaten: vermerkt, wer und wann');
check(array_diff_key($eJetzt, ['kontakt_wer' => 1, 'kontakt_wann' => 1]) == ['faktor' => 'waehlen', 'link_tage' => 10, 'pruefung_sperre' => false, 'automatisch' => true, 'kontakt_telefon' => 'zusatz', 'kontakt_email' => 'leer', 'behalten_tage' => 60, 'abgelaufen_tage' => 20, 'ohne_tage' => 45]
    && $ss() == ['verlauf_tage' => 365, 'angaben_tage' => 90, 'kuerzel' => 'SC'], 'kein Teil setzt die anderen zurück: ' . json_encode([$es(), $ss()]));
$vorher = [$es(), $ss()];
check($sp('stiftdaten', ['stift_im_pdf' => '1']) === '/fragebogen/einstellungen?ok=einst#stiftdaten' && $sp('stiftdaten', []) === '/fragebogen/einstellungen?ok=einst#stiftdaten', 'Strichverlauf an und aus');
$sp('aufbewahrung', ['behalten_tage' => '61', 'abgelaufen_tage' => '21', 'ohne_tage' => '46', 'verlauf_tage' => '5']);
check([$es(), $ss()] === $vorher, 'Löschfristen lassen sich im Modul nicht mehr ändern');
$x = $sp('eintragstypen', ['eintrag_familie' => 'xx', 'score_kuerzel' => 'zu lang!']);
check(str_ends_with($x, '#eintraege') && !str_contains((string)db($dir)->query("SELECT wert FROM einstellungen WHERE name = 'eintragstypen'")->fetchColumn(), 'xx') && $ss() === $vorher[1], 'falsches Kürzel: nichts gespeichert');
foreach (['schutz', 'ablage', 'kontaktdaten', 'stiftdaten', 'eintragstypen', 'score-einstellungen'] as $x) check(!str_contains(ort(aufruf($dir, '/fragebogen/', 'vorlagen,einladen', 'mitarbeiter', $post(['aktion' => $x]))), 'ok='), "$x nur für Admins");
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin');
check(str_contains(aufruf($dir, '/fragebogen/', '', 'admin'), 'einstellungen#briefkasten">Briefkasten verbinden</a>') && str_contains(aufruf($dir, '/fragebogen/bewertung', '', 'admin'), 'einstellungen#briefkasten">Briefkasten verbinden</a>')
    && str_contains(aufruf($dir, '/fragebogen/bewertung', 'bewertung'), 'bitte den Admin fragen'), 'ohne Briefkasten: direkter Weg');
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="utf-8">' . substr($o, 0, (int)strrpos($o, '#CODE=')));
$xp = new DOMXPath($dom);
$aufbau = [];
foreach ($xp->query('//div[@data-einst]/section') as $s) $aufbau[$s->getAttribute('id')] = array_map(static fn($n) => $n->getAttribute('id'), iterator_to_array($xp->query('./section[@id] | ./details[contains(@class, "fold")]', $s), false));
check($aufbau === ['g-ausfuellen' => ['briefkasten', 'tablets', 'schutz', 'feste'], 'g-akte' => ['ablage', 'kontaktdaten', 'eintraege'], 'einwilligung' => [], 'scores' => [], 'aufbewahrung' => [], 'stiftdaten' => []], 'Themen: ' . json_encode($aufbau));
foreach (['schutz' => ['faktor', 'link_tage', 'pruefung_sperre'], 'ablage' => ['automatisch'], 'kontaktdaten' => ['kontakt_telefon', 'kontakt_email'], 'eintraege' => ['eintrag_familie', 'score_kuerzel'], 'scores' => ['angaben_tage'],
    'einwilligung' => ['bogen']] as $id => $namen) foreach ($namen as $n) {
    $da = $xp->query('//form//*[@name="' . $n . '"]');
    check($da->length > 0, "$n steht in den Einstellungen");
    foreach ($da as $f) check($xp->query('ancestor::section[@id="' . $id . '"]', $f)->length === 1, "$n steht unter $id");
}
check($xp->query('//section[@id="aufbewahrung"]//a[@href="/verwaltung/uebersichten"]')->length === 1 && $xp->query('//section[@id="aufbewahrung"]//form')->length === 0, 'Aufbewahrung: nur der Weg zu den Löschfristen');
check($xp->query('//*[@id="pvs"]')->length === 1 && $xp->query('//*[@id="ohne-aufruf"]/ancestor::section[@id="ablage"]')->length === 1 && !str_contains($o, ' style="'), 'PVS-Text und Ablage ohne Aufruf');
$ids = array_map(static fn($n) => $n->nodeValue, iterator_to_array($xp->query('//@id'), false));
check(count($ids) === count(array_unique($ids)), 'keine Kennung doppelt');
foreach (glob(dirname(__DIR__) . '/{src/*.php,public/index.php,public/assets/*.js}', GLOB_BRACE) as $datei) {
    preg_match_all('/(?<![\wäöüß] → )Einstellungen → ([A-ZÄÖÜ][\wäöüß]*(?: (?:und|in) [\wäöüß]+| Kontaktdaten| Links| ablegen)*)/u', (string)file_get_contents($datei), $wege);
    foreach ($wege[1] as $w) check(in_array($w, ['Briefkasten', 'Tablets', 'Schutz und Gültigkeit', 'Aufbewahrung', 'Scores', 'Kürzel in T2med', 'Neue Kontaktdaten', 'Bedienungshilfen'], true) && ($w === 'Bedienungshilfen' || str_contains($o, '<h2>' . $w)), basename($datei) . ": Weg zu $w gibt es");
}
$o = aufruf($dir, '/fragebogen/', 'einladen,lesen');
check(str_contains($o, 'Zusätzlich einen Code per SMS verlangen') && str_contains($o, 'Gültig 10 Tage'), 'Einstellungen wirken im Formular');

// Vorlagen: speichern, Fehler, Export, Import, löschen
$daten = json_encode(['bausteine' => [['id' => 'a', 'typ' => 'janein', 'frage' => 'Rauchen Sie?', 'pflicht' => true], ['id' => 'b', 'typ' => 'text', 'frage' => 'Wie viel?', 'wenn' => ['id' => 'a', 'wert' => 'ja']]]]);
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => '0', 'titel' => 'Raucherbogen', 'kurz' => '', 'aktiv' => '1', 'daten' => $daten, 'wertung' => '1', 'stufen' => "0: wenig\n5: viel"]));
check(str_contains(ort($o), 'ok=bogen'), 'Bogen gespeichert');
$neu = db($dir)->query("SELECT * FROM boegen WHERE titel = 'Raucherbogen'")->fetch();
check($neu && json_decode($neu['daten'], true)['wertung']['stufen'][1] === ['ab' => 5, 'text' => 'viel'], 'Stufen übernommen');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => '0', 'titel' => 'Leer', 'daten' => '{"bausteine":[]}']));
check(str_contains(ort($o), 'neu=1') && str_contains(urldecode(ort($o)), 'mindestens einen'), 'leerer Bogen abgelehnt');
// Symbol und Farbe (Entwurf C): gespeichert, Unsinn fällt auf die Vorgabe zurück, sichtbar in Vorlagen, Editor und Kacheln
aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => (string)$neu['id'], 'titel' => 'Raucherbogen', 'kurz' => '', 'aktiv' => '1',
    'daten' => $daten, 'wertung' => '1', 'stufen' => "0: wenig\n5: viel", 'symbol' => 'rauchen', 'farbe' => '9']));
$dn = json_decode(db($dir)->query('SELECT daten FROM boegen WHERE id = ' . (int)$neu['id'])->fetchColumn(), true);
check($dn['symbol'] === 'rauchen' && $dn['farbe'] === 9, 'Symbol und Farbe gespeichert');
// „Studierende duzen“ steht nur bei der Anmeldung zur Lehrpraxis und wird mit dem Formular gespeichert
$lehrLesen = static function () use ($dir): array { $b = db($dir)->query("SELECT * FROM boegen WHERE muster = 'lehrpraxis'")->fetch(); return ['daten' => json_decode($b['daten'], true)] + $b; };
$lehrB = $lehrLesen();
$lehrSeite = static fn(): string => aufruf($dir, '/fragebogen/vorlagen?id=' . $lehrB['id'], 'vorlagen', 'mitarbeiter');
check(str_contains($lehrSeite(), 'name="anrede" value="du">') && !str_contains(aufruf($dir, '/fragebogen/vorlagen?id=' . $neu['id'], 'vorlagen', 'mitarbeiter'), 'name="anrede"'), 'Haken „Studierende duzen“ nur bei der Lehrpraxis');
aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => (string)$lehrB['id'], 'titel' => $lehrB['titel'], 'anrede' => 'du', 'akte' => '1', 'daten' => json_encode(['bausteine' => $lehrB['daten']['bausteine']], JSON_UNESCAPED_UNICODE)]));
check(($lehrLesen()['daten']['anrede'] ?? '') === 'du' && str_contains($lehrSeite(), 'name="anrede" value="du" checked>'), 'Haken gespeichert');
// Kurzfragebogen (src/Kurzbogen.php): Hinweis auf die Freigabe, solange er aus ist; Speichern im Editor behält Stopp-Hinweis, „Nichts davon“ und Gültigkeit
$kurzB = static function () use ($dir): array { $b = db($dir)->query("SELECT * FROM boegen WHERE muster = 'kurzatem'")->fetch(); $b['daten'] = json_decode($b['daten'], true); return $b; };
$kb = $kurzB();
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $kb['id'], 'vorlagen');
check(str_contains($o, 'fb-freigabe') && str_contains($o, 'fachliche Freigabe') && str_contains($o, 'wer gewarnt wird: Patient und Praxis oder nur die Praxis') && str_contains($o, 'name="kurzbogen" value="1" checked') && str_contains($o, 'name="link_tage" min="1" max="90" value="2"') && str_contains($o, '"stopp":{"112":'), 'Kurzfragebogen im Editor');
check(preg_match('~<li class="fb-aus">(?:(?!</li>).)*Kurzfragebogen: Husten(?:(?!</li>).)*fachliche Freigabe~s', aufruf($dir, '/fragebogen/vorlagen', 'vorlagen')) === 1, 'in der Liste ausgeschaltet, mit Hinweis auf die Freigabe');
aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => (string)$kb['id'], 'version' => (string)$kb['version'], 'titel' => $kb['titel'], 'kurz' => $kb['kurz'], 'aktiv' => '1', 'akte' => '1', 'kurzbogen' => '1', 'link_tage' => '3',
    'kuerzel' => $kb['daten']['kuerzel'], 'einleitung' => $kb['daten']['einleitung'], 'symbol' => $kb['daten']['symbol'], 'daten' => json_encode(['bausteine' => $kb['daten']['bausteine']], JSON_UNESCAPED_UNICODE)]));
$n = $kurzB();
check((int)$n['aktiv'] === 1 && $n['daten']['kurzbogen'] === true && $n['daten']['link_tage'] === 3 && $n['daten']['bausteine'] == $kb['daten']['bausteine'] && !str_contains(aufruf($dir, '/fragebogen/vorlagen?id=' . $kb['id'], 'vorlagen'), 'fb-freigabe'), 'gespeichert und eingeschaltet: ' . json_encode($n['daten']['link_tage'] ?? null));
db($dir)->exec("UPDATE boegen SET aktiv = 0 WHERE muster = 'kurzatem'");
aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => '0', 'titel' => 'Unsinn', 'daten' => $daten, 'symbol' => '../x', 'farbe' => '99']));
$du = json_decode(db($dir)->query("SELECT daten FROM boegen WHERE titel = 'Unsinn'")->fetchColumn(), true);
check($du['symbol'] === 'dokument' && $du['farbe'] === 0, 'unbekanntes Symbol/Farbe → Vorgabe');
db($dir)->exec("DELETE FROM boegen WHERE titel = 'Unsinn'");
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen');
check(str_contains($o, 'class="fb-sym pf-9 gross"'), 'Symbol in der Vorlagenliste');
$o = aufruf($dir, '/fragebogen/', 'einladen');
check(str_contains($o, 'class="fb-sym pf-9 klein"'), 'Symbol in den Kacheln');
// Patientenkopf direkt unter dem Seitenkopf über die ganze Breite, die Kontaktfelder als Streifen daran (erst mit Patient sichtbar)
check(preg_match('~</header><div class="pk-platz"><div id="fb-patient" class="pk-gleich" data-wahl></div><fieldset class="[^"]*pk-anhang" data-fb-felder hidden>.*?</fieldset></div><div class="fb-zw">~s', $o) === 1, 'Patientenkopf vor Liste und Arbeitsfläche');
check(preg_match('~</header><script type="application/json" id="sc-daten">[^<]*</script><div class="pk-platz"><div id="sc-pkarte" class="pk-gleich"></div><div class="sc-patient pk-anhang sc-wartet" id="sc-patient"[^>]* hidden></div></div><div class="sc-zw">~', aufruf($dir, '/fragebogen/scores', 'scores')) === 1, 'Scores: Patientenkopf vor Liste und Arbeitsfläche');
// Kacheln beim Einladen (Entwurf C + Gruppen aus B): Stern und Reihenfolge je Benutzer, Gruppen, mehrere Bögen in einer Einladung
check(str_contains($o, 'data-fb-ws') && str_contains($o, 'data-fb-korb') && str_contains($o, 'fb-pk-kontakt') && str_contains($o, 'form="fb-einladen" data-fb-feld="email"') && str_contains($o, 'id="fb-einladen"')
    && substr_count($o, 'name="name"') === 1 && !str_contains($o, 'von Hand – oder in T2med') && str_contains($o, 'vg-kopf-knoepfe') && str_contains($o, 'data-fb-abschnitt="fav"') && str_contains($o, 'data-fb-abschnitt="k:Aufnahme und Verwaltung"'), 'Abschnitte, Zeilen und gewählte Bögen');
$wahlApi = static fn(array $d, string $rechte = 'einladen', array $kk = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]): string => aufruf($dir, '/fragebogen/auswahl', $rechte, 'mitarbeiter', null, $kk, (string)json_encode($d));
// Vorbelegung von Handynummer und E-Mail aus dem Verzeichnis: nur mit CSRF-Marke und Recht, ohne Verzeichnis leere Antwort
$kontaktApi = static fn(array $d, string $rechte = 'einladen', array $kk = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]): string => aufruf($dir, '/fragebogen/kontakt', $rechte, 'mitarbeiter', null, $kk, (string)json_encode($d));
$o = $kontaktApi(['nummer' => '4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']);
check(str_contains($o, '#CODE=200') && str_contains($o, '"telefon":""') && str_contains($o, '"email":""'), 'Kontakt-Abfrage ohne Verzeichnis: leer');
check(str_contains($kontaktApi(['nummer' => '4711'], 'einladen', []), '#CODE=403') && str_contains($kontaktApi(['nummer' => '4711'], 'lesen'), '#CODE=403'), 'Kontakt-Abfrage nur mit CSRF-Marke und Recht');
$aufn = (int)db($dir)->query("SELECT id FROM boegen WHERE muster = 'aufnahme'")->fetchColumn();
check(str_contains($wahlApi(['aktion' => 'favorit', 'id' => $aufn, 'an' => true], 'einladen', []), '#CODE=403'), 'Auswahl ohne CSRF');
check(str_contains($wahlApi(['aktion' => 'favorit', 'id' => $aufn, 'an' => true], 'lesen'), '#CODE=403'), 'Auswahl ohne Recht');
check(str_contains($wahlApi(['aktion' => 'unsinn']), '#CODE=422'), 'unbekannte Aktion');
check(str_contains($wahlApi(['aktion' => 'favorit', 'id' => $aufn, 'an' => true]), '"ok":true'), 'Stern gesetzt');
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen'), 'data-fb-bogen="' . $aufn . '" data-kat="Aufnahme und Verwaltung" data-fav="1"'), 'Stern an der Kachel');
check((int)db($dir)->query("SELECT favorit FROM bogen_wahl WHERE benutzer = 'anna' AND bogen_id = $aufn")->fetchColumn() === 1, 'Stern je Benutzer gespeichert');
$aktiv = array_map('intval', db($dir)->query('SELECT id FROM boegen WHERE aktiv = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$umgekehrt = array_reverse($aktiv);
check(str_contains($wahlApi(['aktion' => 'ordnen', 'ids' => $umgekehrt]), '"ok":true'), 'Reihenfolge gespeichert');
$o = aufruf($dir, '/fragebogen/', 'einladen');
// Die Liste zeigt Favoriten oben und den Rest je Kategorie; innerhalb jedes Abschnitts gilt die eigene Reihenfolge.
preg_match_all('/data-fb-bogen="(\d+)" data-kat="([^"]*)" data-fav="(\d)"/', $o, $mm, PREG_SET_ORDER);
$je = [];
foreach ($mm as $m) $je[$m[3] === '1' ? 'fav' : $m[2]][] = (int)$m[1];
$passt = count($mm) === count($umgekehrt) && isset($je['fav']);
foreach ($je as $ids) if ($ids !== array_values(array_intersect($umgekehrt, $ids))) $passt = false;
check($passt, 'Zeilen je Abschnitt in der eigenen Reihenfolge');
check(strpos($o, 'data-fb-abschnitt="fav"') < strpos($o, 'data-fb-bogen="' . $aufn . '"') && strpos($o, 'data-fb-bogen="' . $aufn . '"') < strpos($o, 'data-fb-abschnitt="k:'), 'Favorit steht im Abschnitt Favoriten');
check(strpos($o, 'name="weg" value="druck"') !== false && !str_contains($o, 'data-fb-kat='), 'Versandknöpfe rechts, keine Kategorienspalte mehr');
check(str_contains($wahlApi(['aktion' => 'gruppe-speichern', 'name' => 'Nur einer', 'boegen' => [$aufn]]), '#CODE=422'), 'Gruppe braucht zwei Bögen');
$g = $wahlApi(['aktion' => 'gruppe-speichern', 'name' => 'Neupatient', 'boegen' => [$aufn, $neu['id']]]);
check(str_contains($g, '"ok":true') && str_contains($g, 'Neupatient'), 'Gruppe gespeichert');
$gid = (int)db($dir)->query("SELECT id FROM gruppen WHERE name = 'Neupatient'")->fetchColumn();
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen'), 'Neupatient'), 'Gruppe im Formular');
// Zwei Bögen in einer Einladung, in der gewählten Reihenfolge
$vorher = (int)db($dir)->query('SELECT COUNT(*) FROM einladungen')->fetchColumn();
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'boegen' => [(string)$aufn, (string)$neu['id']], 'reihenfolge' => $neu['id'] . ',' . $aufn,
    'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'weg' => 'qr']));
$e2 = db($dir)->query('SELECT * FROM einladungen ORDER BY rowid DESC LIMIT 1')->fetch();
$teile = json_decode((string)$e2['teile'], true);
check(str_contains(ort($o), 'ok=eingeladen') && (int)db($dir)->query('SELECT COUNT(*) FROM einladungen')->fetchColumn() === $vorher + 1, 'eine Einladung für zwei Bögen');
check(is_array($teile) && array_column($teile, 'bogen_id') === [(int)$neu['id'], $aufn] && $e2['titel'] === 'Raucherbogen · Aufnahmebogen', 'Reihenfolge und Titel der Teile');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'boegen' => [], 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'weg' => 'qr']));
check(str_contains(urldecode(ort($o)), 'mindestens einen'), 'ohne Auswahl abgelehnt');
db($dir)->exec('DELETE FROM einladungen WHERE id = ' . db($dir)->quote($e2['id']));
check(str_contains($wahlApi(['aktion' => 'gruppe-loeschen', 'id' => $gid]), '"ok":true') && (int)db($dir)->query('SELECT COUNT(*) FROM gruppen')->fetchColumn() === 0, 'Gruppe gelöscht');
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $neu['id'], 'vorlagen');
check(str_contains($o, 'data-fb-symwahl') && str_contains($o, 'name="symbol" value="rauchen" checked') && str_contains($o, 'name="farbe" value="9" checked'), 'Auswahl im Editor');
check(str_contains($o, 'id="fb-daten"') && str_contains($o, 'Rauchen Sie?') && str_contains($o, 'value="Raucherbogen"'), 'Editor');
$export = explode("\n#CODE", aufruf($dir, '/fragebogen/vorlagen/export?id=' . $neu['id'], 'vorlagen'))[0];
check(json_decode($export, true)['format'] === 'praxisherz-fragebogen', 'Export');
$o = aufruf($dir, '/fragebogen/vorlagen/import', 'vorlagen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], $export);
check(str_contains($o, '"ok":true') && (int)db($dir)->query("SELECT COUNT(*) FROM boegen WHERE titel = 'Raucherbogen' AND aktiv = 0")->fetchColumn() === 1, 'Import (ausgeschaltet)');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen/import', 'vorlagen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], '{"x":1}'), '#CODE=422'), 'fremde Datei abgelehnt');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen/import', 'vorlagen', 'mitarbeiter', null, [], $export), '#CODE=403'), 'Import ohne CSRF');
// Eigenes Bild zum Zeichnen: roh, geprüft und verkleinert zurück
$bild = imagecreatetruecolor(1200, 800);
ob_start();
imagepng($bild);
$bild = (string)ob_get_clean();
$o = aufruf($dir, '/fragebogen/vorlagen/bild', 'vorlagen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], $bild);
check(str_contains($o, '#CODE=200') && str_contains($o, '"ok":true') && str_contains(stripslashes($o), 'data:image/jpeg;base64,'), 'Bild hochgeladen');
$o = aufruf($dir, '/fragebogen/vorlagen/bild', 'vorlagen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], '<?php echo 1;');
check(str_contains($o, '#CODE=422') && str_contains($o, 'PNG oder JPEG'), 'keine andere Datei');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen/bild', 'vorlagen', 'mitarbeiter', null, [], $bild), '#CODE=403'), 'Bild ohne CSRF');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen/bild', 'einladen,lesen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], $bild), '#CODE=403'), 'Bild nur mit Recht');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-loeschen', 'id' => (string)$neu['id']]));
check(str_contains(ort($o), 'ok=bogen-weg'), 'Bogen gelöscht');

// Start aus T2med, Hinweise, Ablegen ohne T2med
$pdo = db($dir);
$pdo->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['ctx1', json_encode(['pid' => 'p1', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'telefon' => '', 'email' => '']), 'v1:x', time() + 600]);
$pdo->prepare('INSERT INTO starts (hash, kontext, bis) VALUES (?, ?, ?)')->execute([hash('sha256', str_repeat('a', 64)), 'ctx1', time() + 60]);
$o = aufruf($dir, '/fragebogen/start-einloesen', 'einladen', 'mitarbeiter', $post(['code' => str_repeat('a', 64)]));
check(str_contains($o, '"kontext":"ctx1"') && str_contains($o, 'Max Mustermann'), 'Startcode eingelöst');
check(str_contains(aufruf($dir, '/fragebogen/start-einloesen', 'einladen', 'mitarbeiter', $post(['code' => str_repeat('a', 64)])), '#CODE=410'), 'nur einmal');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'kontext' => 'ctx1', 'name' => 'Gefälscht', 'geburtsdatum' => '2000-01-01', 'weg' => 'qr']));
check((string)$pdo->query("SELECT name || '|' || pid FROM einladungen WHERE status = 'neu'")->fetchColumn() === 'Max Mustermann|p1', 'Patient aus dem T2med-Kontext, nicht aus dem Formular');
$id = (string)$pdo->query("SELECT id FROM einladungen WHERE status = 'neu'")->fetchColumn();
$pdo->prepare("UPDATE einladungen SET status = 'ausgefuellt', ausgefuellt = ?, geb_ok = 0 WHERE id = ?")->execute([time(), $id]);
$h = json_decode(explode("\n#CODE", aufruf($dir, '/fragebogen/hinweise', 'lesen'))[0], true)['hinweise'];
check(count($h) === 1 && $h[0]['zahl'] === 1 && !str_contains(json_encode($h), 'Muster'), 'Hinweis ohne Namen');
check(json_decode(explode("\n#CODE", aufruf($dir, '/fragebogen/hinweise', 'einladen'))[0], true)['hinweise'] === [], 'Hinweis nur mit „lesen“');
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'ablegen', 'id' => $id, 'kontext' => 'ctx1']));
check(str_contains(urldecode(ort($o)), 'erst das Geburtsdatum prüfen'), 'Ablegen gesperrt bei falschem Geburtsdatum');
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $id, 'lesen');
check(str_contains($o, 'name="und" value="ablegen" hidden data-fb-frei-ablegen data-pid="p1"') && str_contains($o, 'Geprüft – freigeben und ablegen'), 'Freigeben und ablegen in einem Klick angeboten');
check(str_contains($o, 'id="fb-gebdatum"') && preg_match('~data-fb-ablage-hinweis>Erst oben <a href="#fb-gebdatum">das Geburtsdatum prüfen</a> und „Geprüft – freigeben“ anklicken\.</p>~', $o) === 1
    && preg_match('~disabled data-gesperrt>.*?In die Akte</button>~s', $o) === 1 && !str_contains($o, 'dann genügt ein Klick hier'), 'gesperrter Knopf nennt den wahren Grund mit Sprung dorthin');
// freigeben und ablegen: ohne gültigen Kontext freigegeben, aber nicht abgelegt (gleiche Prüfungen wie „In die Akte“)
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'freigeben', 'id' => $id, 'und' => 'ablegen', 'kontext' => 'gibtsnicht']));
check(str_contains(urldecode(ort($o)), 'in T2med öffnen') && (int)$pdo->query("SELECT geb_ok FROM einladungen WHERE id = " . $pdo->quote($id))->fetchColumn() === 1, 'Freigeben und ablegen: freigegeben, Ablage verlangt Kontext');
// „Erneut an die Kasse geben“ kommt im Verteiler an (vorher: unbekannte Aktion)
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'versand-melden', 'id' => $id]));
check(str_contains(urldecode(ort($o)), 'Nicht weitergegeben') || str_contains(ort($o), 'versand-gemeldet'), 'Rechnungsversand erneut melden: ' . ort($o));
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'ablegen', 'id' => $id, 'kontext' => 'gibtsnicht']));
check(str_contains(urldecode(ort($o)), 'in T2med öffnen'), 'Ablegen nur mit T2med-Kontext');
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $id, 'lesen');
check(str_contains($o, 'Geburtsdatum geprüft') && str_contains($o, 'data-fb-ablegen data-pid="p1"'), 'Ansicht nach Freigabe');
check(!str_contains($o, '>ausgefüllt</span>') && str_contains($o, 'class="vg-ablage"'), 'keine Marke „ausgefüllt“, Ablage als eigene Zeile');
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $id . '&ok=abgelegt-weiter', 'lesen');
check(str_contains($o, '<div class="notice fb-weiter" role="status" data-stelle-neu>Als PDF in der T2med-Akte abgelegt. Hier ist der nächste ausgefüllte Fragebogen.</div>') && str_contains($o, 'data-fb-ablegen'), 'nach dem Ablegen gleich der nächste, Bestätigung darüber');
check(!str_contains(aufruf($dir, '/fragebogen/?ok=quatsch-weiter', 'lesen'), 'fb-weiter'), 'nur bekannte Meldungen');


// Fragebogen 2: Sprachfassungen, Muster, Geschlecht beim Einladen, Ansicht mit Übersetzen und Akteneintrag
$aufId = (int)db($dir)->query("SELECT id FROM boegen WHERE muster = 'aufnahme'")->fetchColumn();
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $aufId, 'vorlagen');
check(str_contains($o, 'id="sprachen"') && str_contains($o, 'Türkisch') && str_contains($o, 'Übersetzung (DeepL)“ einrichten') && str_contains($o, 'name="kuerzel"'), 'Sprachfassungen und Kürzel im Editor');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'sprache-speichern', 'id' => (string)$aufId, 'sprache' => 'tr', 'titel_sprache' => 'Kayıt formu',
    'einleitung_sprache' => 'Hoş geldiniz', 't' => ['grund' => ['frage' => 'Neden geldiniz?'], 'rauch' => ['optionen' => ['Hayır', 'Eskiden', 'Evet']]]]));
check(str_contains(ort($o), 'ok=sprache'), 'Sprachfassung gespeichert');
$d = json_decode((string)db($dir)->query("SELECT daten FROM boegen WHERE id = $aufId")->fetchColumn(), true);
check($d['sprachen']['tr']['bausteine']['rauch']['optionen'] === ['Hayır', 'Eskiden', 'Evet'] && $d['sprachen']['tr']['titel'] === 'Kayıt formu', 'Sprachfassung in der Datenbank');
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $aufId . '&sprache=tr', 'vorlagen');
check(str_contains($o, 'value="Neden geldiniz?"') && str_contains($o, 'Weshalb kommen Sie zu uns?') && str_contains($o, 'lang="tr"'), 'Seite der Sprachfassung');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen?id=' . $aufId . '&sprache=ar', 'vorlagen'), 'dir="rtl"'), 'Arabisch von rechts');
$vorher = (int)db($dir)->query('SELECT COUNT(*) FROM boegen')->fetchColumn();
$neue = static fn(string $wo = ''): int => (int)db($dir)->query("SELECT COUNT(*) FROM boegen WHERE titel LIKE '%(neues Muster)' AND aktiv = 0$wo")->fetchColumn();
check(!str_contains(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen'), 'value="muster-weg"'), 'nichts aufzuräumen: kein Knopf');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'muster-neu']));
check(str_contains(ort($o), 'ok=muster') && ($n = $neue()) > 0 && $n < 25 && (int)db($dir)->query('SELECT COUNT(*) FROM boegen')->fetchColumn() === $vorher + $n, "nur geänderte oder fehlende Muster kommen neu dazu: $n");
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'muster-neu']));
check(str_contains(ort($o), 'ok=muster-da') && $neue() === $n, 'zweiter Klick legt nichts doppelt an');
// Frühere Fassungen legten bei jedem Klick alles noch einmal an: Ein Knopf räumt auf, Benutztes bleibt
db($dir)->exec("INSERT INTO boegen (titel, kurz, daten, aktiv, geaendert) SELECT titel, kurz, daten, 0, geaendert FROM boegen WHERE titel LIKE '%(neues Muster)'");
$ids = db($dir)->query("SELECT id FROM boegen WHERE titel LIKE '%(neues Muster)' ORDER BY id DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
db($dir)->exec('UPDATE boegen SET aktiv = 1 WHERE id = ' . (int)$ids[0]); if (isset($ids[1])) db($dir)->exec('UPDATE boegen SET version = 2 WHERE id = ' . (int)$ids[1]);
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen');
check(str_contains($o, 'value="muster-weg"') && str_contains($o, 'Neue Muster löschen (' . (2 * $n - 2) . ')') && str_contains($o, 'data-loeschen="'), 'Knopf mit Anzahl');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'muster-weg']));
check(str_contains(ort($o), 'ok=muster-weg') && $neue() === 1 && (int)db($dir)->query('SELECT COUNT(*) FROM boegen')->fetchColumn() === $vorher + 2, 'aufgeräumt; Eingeschaltetes, Geändertes und eigene Bögen bleiben');
aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'muster-weg'])); check($neue() === 1, 'ohne Recht nicht');
db($dir)->exec('DELETE FROM boegen WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$aufId, 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'm', 'weg' => 'qr']));
$e2 = db($dir)->query("SELECT * FROM einladungen WHERE geschlecht = 'm'")->fetch();
check($e2 && !in_array('schw', array_column(json_decode($e2['bogen'], true)['bausteine'], 'id'), true), 'Geschlecht beim Einladen: Frage für Frauen fehlt');
$fk = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$dir/verbindungen", "$dir/schluessel");
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true],
    'uebersetzung_lokal' => ['url' => 'http://127.0.0.1:5005', 'api_key' => 'x', 'sprachen' => ['de', 'en', 'tr']]]));
db($dir)->prepare("UPDATE einladungen SET status = 'ausgefuellt', ausgefuellt = ?, geb_ok = 1, antworten = ? WHERE id = ?")->execute([time(),
    $fk->verschluesseln(json_encode(['antworten' => ['grund' => 'Sırt ağrısı', 'med' => 'nein', 'all' => 'nein', 'groesse' => '180', 'gewicht' => '81', 'handy' => '+49 171 9999999'], 'sprache' => 'tr', 'geburtsdatum' => '1970-04-01']), 'antworten'), $e2['id']]);
$o = aufruf($dir, '/fragebogen/?id=' . $e2['id'], 'lesen');
check(str_contains($o, 'Ausgefüllt auf Türkisch') && str_contains($o, 'Freitexte übersetzen') && str_contains($o, 'Akteneintrag für T2med') && str_contains($o, 'Vorschau, Kürzel ANAM')
    && str_contains($o, 'BMI') && str_contains($o, 'Übergewicht') && str_contains($o, 'Für T2med vorgemerkt: Körpergröße 180 cm, Gewicht 81 kg') && str_contains($o, 'Wird automatisch in T2med abgelegt') && str_contains($o, 'name="akte" value="1" checked'), 'Ansicht mit Übersetzen, Rechenfeld, Akte und automatischer Ablage');

// Archiv: aus der Liste nehmen und zurückholen (Recht „lesen“)
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'archivieren', 'id' => $e2['id'], 'reiter' => 'ausgefuellt']));
check(str_contains(ort($o), 'reiter=archiv') && str_contains(ort($o), 'ok=archiviert') && (int)db($dir)->query("SELECT archiviert FROM einladungen WHERE id = '" . $e2['id'] . "'")->fetchColumn() === 1, 'archiviert');
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt', 'lesen');
check(!str_contains($o, '?reiter=ausgefuellt&amp;id=' . $e2['id']) && str_contains($o, '>Archiv'), 'archiviert: nicht mehr unter „Ausgefüllt“');
$o = aufruf($dir, '/fragebogen/?reiter=archiv', 'lesen');
check(str_contains($o, 'reiter=archiv&amp;id=' . $e2['id']) && str_contains($o, 'Aus dem Archiv zurückholen') && !str_contains($o, 'data-loeschen="Fragebogen von'), 'Archiv-Reiter; ohne Recht „loeschen“ kein Mülleimer');
check(str_contains(aufruf($dir, '/fragebogen/?reiter=archiv', 'lesen,loeschen'), 'data-loeschen="Fragebogen von Max Mustermann löschen?"'), 'Mülleimer mit Recht „loeschen“');
check(!str_contains(aufruf($dir, '/fragebogen/?reiter=archiv', 'einladen'), '>Archiv<'), 'Archiv nur mit „lesen“');
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'zurueckholen', 'id' => $e2['id']]));
check(str_contains(ort($o), 'reiter=ausgefuellt') && (int)db($dir)->query("SELECT archiviert FROM einladungen WHERE id = '" . $e2['id'] . "'")->fetchColumn() === 0, 'zurückgeholt');
// Löschen nur mit eigenem Recht
$o = aufruf($dir, '/fragebogen/', 'lesen,einladen', 'mitarbeiter', $post(['aktion' => 'loeschen', 'id' => $e2['id']]));
check(str_contains(urldecode(ort($o)), 'Recht') && (int)db($dir)->query("SELECT COUNT(*) FROM einladungen WHERE id = '" . $e2['id'] . "'")->fetchColumn() === 1, 'Löschen ohne Recht „loeschen“');
$o = aufruf($dir, '/fragebogen/', 'lesen,loeschen', 'mitarbeiter', $post(['aktion' => 'loeschen', 'id' => $e2['id']]));
check(str_contains(ort($o), 'ok=weg') && (int)db($dir)->query("SELECT COUNT(*) FROM einladungen WHERE id = '" . $e2['id'] . "'")->fetchColumn() === 0, 'gelöscht mit Recht „loeschen“');

// Direkt drucken bzw. am Pad zeigen (offene Einladung)
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Moritz Probe', 'geburtsdatum' => '1980-02-03', 'weg' => 'qr']));
$e3 = db($dir)->query("SELECT * FROM einladungen WHERE name = 'Moritz Probe'")->fetch();
db($dir)->prepare("UPDATE einladungen SET status = 'offen' WHERE id = ?")->execute([$e3['id']]);
$o = aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'einladen');
check(str_contains($o, 'Kein Bondrucker zugeordnet') && str_contains($o, 'Kein Unterschriftenpad eingerichtet'), 'ohne Bondrucker und Pad: Knöpfe gesperrt');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $e3['id'], 'weg' => 'druck']));
check(str_contains(urldecode(ort($o)), 'Kein Bondrucker zugeordnet'), 'Drucken ohne Bondrucker');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $e3['id'], 'weg' => 'druck']), ['PRAXISHERZ_DRUCKER' => rawurlencode(json_encode(['bon' => 'Bon1']))]);
check(str_contains(urldecode(ort($o)), 'Bon1') && str_contains(urldecode(ort($o)), 'nicht eingerichtet'), 'Bondrucker zugeordnet, aber unbekannt: klare Meldung');
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', null, ['PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['bon' => 'Bon-2', 'mehrere' => ['bon'], 'alle' => ['bon' => 'Bon1']]))]), 'title="Druckt den QR-Code auf „Bon-2“"'), 'mehrere Bondrucker: Der Knopf nennt den dieses PCs');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $e3['id'], 'weg' => 'pad']));
check(str_contains(urldecode(ort($o)), 'Kein Unterschriftenpad'), 'Pad ohne Signatur');
mkdir("$dir/austausch", 0770);
file_put_contents("$dir/austausch/pads.json", json_encode(['pads' => ['Empfang'], 'zeit' => time()]));
check(!str_contains(aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'einladen'), 'Kein Unterschriftenpad eingerichtet'), 'mit Pad: Knopf frei');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $e3['id'], 'weg' => 'pad']));
$auftraege = glob("$dir/austausch/pad-qr/*.json");
check(str_contains(ort($o), 'ok=pad') && count($auftraege) === 1 && preg_match('#/[0-9a-f]{16}\.json$#', $auftraege[0]) === 1, 'Auftrag für das Pad abgelegt');
$a = json_decode(file_get_contents($auftraege[0]), true);
check($a['format'] === 'praxisherz-pad-qr' && $a['titel'] !== '' && count($a['qr']) >= 21 && strlen($a['qr'][0]) === count($a['qr']) && !str_contains(json_encode($a), 'Moritz') && !str_contains(json_encode(array_diff_key($a, ['bis' => 1])), '1980') && is_int($a['bis']), 'Auftrag ohne Patientendaten');
check(str_contains((string)db($dir)->query("SELECT wege FROM einladungen WHERE id = '" . $e3['id'] . "'")->fetchColumn(), 'pad'), 'Weg „Pad“ gemerkt');
// Vom Pad nehmen: wartender Auftrag wird gelöscht, ein angezeigter bekommt die Marke .weg
$o = aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'einladen');
check(str_contains($o, 'wartet auf ein freies Pad') && str_contains($o, 'value="pad-weg"'), 'Knopf „Vom Pad nehmen“');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'pad-weg', 'id' => $e3['id']]));
check(str_contains(ort($o), 'ok=pad-weg') && glob("$dir/austausch/pad-qr/*.json") === [], 'wartender Auftrag gelöscht');
aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $e3['id'], 'weg' => 'pad']));
$neu = glob("$dir/austausch/pad-qr/*.json")[0];
rename($neu, substr($neu, 0, -5) . '.laeuft');      // der Pad-Dienst hat ihn übernommen
check(str_contains(aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'einladen'), 'steht am Pad'), 'Stand „steht am Pad“');
aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'pad-weg', 'id' => $e3['id']]));
check(is_file(substr($neu, 0, -5) . '.weg') && !str_contains(aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'einladen'), 'value="pad-weg"'), 'angezeigter Auftrag: Marke .weg, Knopf verschwindet');

// Andere Kontaktdaten: Entscheidung im Fragebogen (ohne T2med-Zugang wird sie gemerkt)
db($dir)->prepare("UPDATE einladungen SET status = 'abgelegt', abgelegt = ?, kontakt_offen = ? WHERE id = ?")->execute([time(),
    $fk->verschluesseln(json_encode(['telefon' => '0171 5555555', 't2_telefon' => '0171 1111111', 't2_email' => '', 'wahl' => '']), 'antworten'), $e3['id']]);
$o = aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'lesen');
check(str_contains($o, 'Der Patient hat andere Kontaktdaten angegeben') && str_contains($o, '0171 5555555') && str_contains($o, 'In T2med steht: 0171 1111111. Ersetzen durch 0171 5555555?') && preg_match('/<button[^>]*>.*Ersetzen<\/button>.*Zusätzlich eintragen<\/button>.*Nicht ändern<\/button>/sU', $o) && str_contains($o, 'Kontakt prüfen'), 'Frage nach den Kontaktdaten');
check(!str_contains(ort(aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'kontakt-wahl', 'id' => $e3['id'], 'wahl' => 'ja', 'stand' => 'veraltet']))), 'ok='), 'Antwort nur zu den gezeigten Werten');
$kst = substr(hash('sha256', json_encode(['0171 5555555', '0171 1111111', '', '', ''])), 0, 16);
$o = aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'kontakt-wahl', 'id' => $e3['id'], 'wahl' => 'nein', 'stand' => $kst]));
check(str_contains(ort($o), 'ok=kontakt-spaeter') && str_contains(aufruf($dir, '/fragebogen/?id=' . $e3['id'], 'lesen'), 'Gewählt: nur als Akteneintrag'), 'Wahl ohne T2med-Zugang gemerkt');

// Abgebrochene Ablage: „Steht der Eintrag in T2med?“ statt „In die Akte“; „Ja“ vermerkt nur (das PDF steht), der Rest wartet auf den Zugang
$marke = '{"t":{"Kontaktdaten":["ok",1],"PDF":["laeuft",1],"Akteneintrag":["ok",1]},"v":1,"z":1}';
db($dir)->prepare("UPDATE einladungen SET status = 'ausgefuellt', geb_ok = 1, kontakt_offen = '', marke = ? WHERE id = ?")->execute([$marke, $e3['id']]);
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $e3['id'], 'lesen');
check(str_contains($o, 'Steht der Eintrag in T2med?') && str_contains($o, 'Nein, erneut schreiben') && !str_contains($o, 'data-fb-ablegen'), 'Frage statt Knopf');
$n = ['aktion' => 'ablage-nachgesehen', 'id' => $e3['id'], 'wahl' => 'ja', 'stand' => substr(hash('sha256', $marke), 0, 16)];
check(str_contains(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post($n)), '#CODE=403') || !str_contains(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post($n))), 'ok='), 'nur mit dem Recht „lesen“');
check(str_contains(ort(aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post($n))), 'ok=nachgesehen') && db($dir)->query('SELECT status FROM einladungen WHERE id = ' . db($dir)->quote($e3['id']))->fetchColumn() === 'abgelegt', '„Ja“: abgelegt');

// ---- Tablets und Bewertung (Briefkasten auf einem geschlossenen Anschluss: sofort „nicht erreichbar“) -----------------------
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('bk_url', 'http://127.0.0.1:9') ON CONFLICT(name) DO UPDATE SET wert = excluded.wert");
db($dir)->prepare("INSERT INTO einstellungen (name, wert) VALUES ('bk_schluessel', ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert")->execute([$fk->verschluesseln(str_repeat('a', 64), 'briefkasten')]);
check(str_contains(ort(aufruf($dir, '/fragebogen/einstellungen', 'einladen', 'mitarbeiter', $post(['aktion' => 'tablet-neu', 'name' => 'Wartezimmer']))), '') && (int)db($dir)->query('SELECT COUNT(*) FROM tablets')->fetchColumn() === 0, 'Tablet anlegen nur Admin');
// Offene Einladung ohne Handynummer und E-Mail-Adresse: Feld zum Nachtragen statt eines grauen Knopfs
$nt = str_repeat('N', 22);
$spalten = db($dir)->query("SELECT * FROM einladungen WHERE id = '" . $e3['id'] . "'")->fetch();
$zeile = ['id' => $nt, 'status' => 'offen', 'telefon' => '', 'email' => '', 'nachrichten' => '', 'pad' => '', 'tablet' => '', 'kontakt_offen' => '', 'ablauf' => time() + 86400] + $spalten;
db($dir)->prepare('INSERT INTO einladungen (' . implode(', ', array_keys($zeile)) . ') VALUES (' . implode(', ', array_fill(0, count($zeile), '?')) . ')')->execute(array_values($zeile));
$nachricht = static fn(): array => array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json"));
$vor = count($nachricht());
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $nt, 'einladen');
check(str_contains($o, 'SMS: Handynummer eintragen') && str_contains($o, 'E-Mail: Adresse eintragen') && substr_count($o, 'name="angabe"') === 2, 'Angaben nachtragen');
$x = ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $nt, 'weg' => 'sms', 'angabe' => '030 1234567'])));
check(str_contains(urldecode($x), 'gültige Handynummer') && !str_contains(urldecode($x), '030 1234567') && count($nachricht()) === $vor, 'Festnetz abgelehnt, Nummer nicht in der Adresse');
$x = ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $nt, 'weg' => 'email', 'angabe' => 'max.muster'])));
check(str_contains(urldecode($x), 'E-Mail-Adresse ist ungültig') && !str_contains(urldecode($x), 'muster'), 'falsche Adresse abgelehnt');
check(str_contains(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $nt, 'weg' => 'sms', 'angabe' => '0170 1234567']))), 'ok=gesendet')
    && db($dir)->query("SELECT telefon FROM einladungen WHERE id = '$nt'")->fetchColumn() === '0170 1234567' && count($nachricht()) === $vor + 1, 'Nummer gespeichert und SMS verschickt');
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $nt, 'einladen');
check(!str_contains($o, 'SMS: Handynummer eintragen') && str_contains($o, 'Per SMS</button>'), 'danach genügt ein Klick');
// Patient meldet, sein Geburtsdatum werde nicht angenommen: ein Knopf an der Einladung; ohne Briefkasten geändert, aber noch nicht verschickt
db($dir)->exec("UPDATE einladungen SET wege = 'qr,sms' WHERE id = '$nt'");
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $nt, 'einladen');
check(str_contains($o, 'Geburtsdatum ändern und neu schicken') && str_contains($o, 'Ändern und per SMS schicken') && str_contains($o, 'Nur ändern') && str_contains($o, 'auch in T2med und im Verzeichnis (Praxis → Patienten)'), 'Geburtsdatum ändern an der Einladung');
$gd = (string)db($dir)->query("SELECT geburtsdatum FROM einladungen WHERE id = '$nt'")->fetchColumn();
$aendern = static fn(string $g, string $recht = 'einladen'): string => urldecode(ort(aufruf($dir, '/fragebogen/', $recht, 'mitarbeiter', $post(['aktion' => 'geb-aendern', 'id' => $nt, 'geburtsdatum' => $g, 'weg' => 'sms']))));
$vor = count($nachricht());
check(str_contains($aendern($gd), 'steht schon an der Einladung') && str_contains($aendern(''), 'gültiges Geburtsdatum') && str_contains($aendern('1971-05-02', 'lesen'), 'fehler='), 'gleiches, leeres Datum und ohne Recht: abgelehnt');
check(str_contains($x = $aendern('1971-05-02'), 'noch nicht im Briefkasten') && !str_contains($x, '1971') && count($nachricht()) === $vor, 'Briefkasten nicht erreichbar: gemerkt, aber nicht verschickt: ' . $x);
check(db($dir)->query("SELECT geburtsdatum || status FROM einladungen WHERE id = '$nt'")->fetchColumn() === '1971-05-02neu' && str_contains($o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $nt, 'einladen'), 'Geburtsdatum geändert heute')
    && str_contains($o, 'berichtigen, sonst lässt sich der Bogen'), 'geändert; Hinweis auf T2med und Verzeichnis bleibt stehen');
db($dir)->exec("UPDATE einladungen SET geburtsdatum = '$gd', status = 'offen', fest = '' WHERE id = '$nt'");
// SMS und E-Mail nicht eingerichtet: überall derselbe Grund mit vollem Weg, für andere „Bitte den Admin fragen“
$verb = (string)file_get_contents("$dir/verbindungen/fragebogen.json");
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => false, 'mail' => false]] + json_decode($verb, true)));
foreach (['/fragebogen/', '/fragebogen/?reiter=verschickt&id=' . $nt] as $u) {
    $o = aufruf($dir, $u, 'einladen');
    check(str_contains($o, 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).') && str_contains($o, 'E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).') && str_contains($o, 'Bitte den Admin fragen.'), "$u nennt, was fehlt");
    check(!str_contains(aufruf($dir, $u, '', 'admin'), 'Bitte den Admin fragen.'), "$u: Admins bekommen den Weg");
}
file_put_contents("$dir/verbindungen/fragebogen.json", $verb);
db($dir)->exec("DELETE FROM einladungen WHERE id = '$nt'");
// Noch kein Tablet: Admins sehen ein Plus zur passenden Stelle der Einstellungen, andere nichts.
$o = aufruf($dir, '/fragebogen/', '', 'admin');
check(str_contains($o, 'fb-tablet-plus') && str_contains($o, 'href="/fragebogen/einstellungen#tablets"'), 'ohne Tablet: Plus führt Admins zu den Einstellungen');
check(!str_contains(aufruf($dir, '/fragebogen/', 'einladen'), 'fb-tablet-plus'), 'ohne Tablet: kein Plus ohne Adminrecht');
// QR-Code ist der Hauptweg: genau ein kräftiger Knopf, der hier auch geht (ohne Bondrucker und Pad der Bildschirm), er steht im Formular zuerst
$wege = substr($o, (int)strpos($o, 'fb-wege-qr'), 6000);
check((bool)preg_match('~^fb-wege-qr"><button class="primary mit-icon" name="weg" value="(druck|pad|qr)" title="[^"]*">~', $wege), 'Hauptknopf ist ein QR-Weg und nie grau');
check(preg_match_all('~name="weg" value="(druck|pad|qr)"~', $wege, $m) === 3 && count(array_unique($m[1])) === 3, 'alle drei QR-Wege genau einmal');
check(strpos($wege, 'value="sms"') > strpos($wege, 'fb-wege-sonst') && str_contains($wege, 'value="email"'), 'SMS und E-Mail direkt darunter');
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => 'tablet-neu', 'name' => '']));
check(str_contains(urldecode(ort($o)), 'Namen für das Tablet'), 'Tablet braucht einen Namen');
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => 'tablet-neu', 'name' => 'Wartezimmer']));
$tab = db($dir)->query('SELECT * FROM tablets')->fetch();
check($tab && $tab['name'] === 'Wartezimmer' && str_starts_with($tab['geheim'], 'v1:') && str_contains(ort($o), 'tablet=' . $tab['id']) && str_contains(ort($o), 'ok=tablet-neu'), 'Tablet angelegt, Geheimnis verschlüsselt');
$o = aufruf($dir, '/fragebogen/einstellungen?tablet=' . $tab['id'], '', 'admin');
check(str_contains($o, 'id="tablets"') && str_contains($o, 'Wartezimmer') && str_contains($o, 'QR-Code zum Koppeln') && str_contains($o, 'noch nicht gekoppelt') && str_contains($o, 'Geführter Zugriff')
    && str_contains($o, 'value="tablet-koppeln"') && !str_contains($o, ' style="'), 'Einstellungen: Tablet mit QR-Code und Anleitung');
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => 'tablet-name', 'id' => $tab['id'], 'name' => 'Empfang']));
check(str_contains(ort($o), 'ok=tablet-name') && db($dir)->query('SELECT name FROM tablets')->fetchColumn() === 'Empfang', 'Tablet umbenannt');
$o = aufruf($dir, '/fragebogen/', 'einladen');
check(str_contains($o, 'value="tablet:' . $tab['id'] . '"') && str_contains($o, 'Ans Tablet') && str_contains($o, 'noch nicht gekoppelt'), 'Knopf „Ans Tablet“ beim Einladen');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Erika Beispiel', 'geburtsdatum' => '1980-02-03', 'weg' => 'tablet:' . $tab['id']]));
$et = db($dir)->query("SELECT * FROM einladungen WHERE name = 'Erika Beispiel'")->fetch();
check($et && $et['tablet'] === $tab['id'] && str_contains(urldecode(ort($o)), 'Schicken ans Tablet') && (int)db($dir)->query('SELECT COUNT(*) FROM tablet_post')->fetchColumn() === 1, 'ans Tablet: Auftrag wartet, Meldung nennt den Briefkasten');
check(!str_contains((string)db($dir)->query('SELECT daten FROM tablet_post')->fetchColumn(), 'E. B.') && !str_contains((string)db($dir)->query('SELECT daten FROM tablet_post')->fetchColumn(), '1980'), 'Auftrag ohne lesbare Initialen und Geburtsdatum');
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $et['id'], 'einladen');
check(str_contains($o, 'steht am Tablet „Empfang“') && str_contains($o, 'value="tablet-weg"'), 'Einladung zeigt das Tablet');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'tablet-weg', 'id' => $et['id']]));
check(str_contains(ort($o), 'ok=tablet-weg') && db($dir)->query("SELECT tablet FROM einladungen WHERE id = '" . $et['id'] . "'")->fetchColumn() === '', 'vom Tablet genommen');
$o = aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'einladen', 'bogen' => (string)$bogen, 'name' => 'Erika Beispiel', 'geburtsdatum' => '1980-02-03', 'weg' => 'tablet:' . str_repeat('Z', 22)]));
check(str_contains(urldecode(ort($o)), 'Tablet gibt es nicht'), 'unbekanntes Tablet');
$alt = $tab['geheim'];
aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => 'tablet-koppeln', 'id' => $tab['id']]));
check(db($dir)->query('SELECT geheim FROM tablets')->fetchColumn() !== $alt, 'neu gekoppelt: neues Geheimnis');
// Briefkasten mit einmaligem Koppel-Code: Restzeit, abgelaufen, gekoppelt, früherer Code
db($dir)->exec("INSERT INTO einstellungen (name, wert) VALUES ('bk_koppeln', '1') ON CONFLICT(name) DO UPDATE SET wert = excluded.wert");
$karte = static fn(): string => aufruf($dir, '/fragebogen/einstellungen?tablet=' . $tab['id'], '', 'admin');
check(str_contains($o = $karte(), 'data-fb-koppeln="' . $tab['id'] . '"') && str_contains($o, 'Gilt noch 60 Minuten') && str_contains($o, 'nur für ein Tablet') && str_contains($o, 'Neuen Code zeigen'), 'Code mit Restzeit');
$stand = static fn(string $csrf, string $rolle): string => aufruf($dir, '/fragebogen/tablet-stand', 'einladen', $rolle, null, ['HTTP_X_PRAXISHERZ_CSRF' => $csrf], json_encode(['id' => $tab['id']]));
check(str_contains($stand(CSRF, 'admin'), '"gekoppelt":false') && str_contains($stand(CSRF, 'mitarbeiter'), 'fehlt Ihnen das Recht') && str_contains($stand('falsch', 'admin'), 'Sitzung abgelaufen'), 'Stand der Kopplung nur für Admins und mit CSRF');
db($dir)->exec('UPDATE tablets SET koppel_bis = ' . (time() - 5));
check(str_contains($o = $karte(), 'Der Code ist abgelaufen') && !str_contains($o, 'QR-Code zum Koppeln') && preg_match('/<button class="primary mit-icon">.{0,400}Neuen Code zeigen/s', $o) === 1, 'abgelaufen: nur der Knopf');
aufruf($dir, '/fragebogen/einstellungen', 'einladen', 'mitarbeiter', $post(['aktion' => 'tablet-koppeln', 'id' => $tab['id']]));
check((int)db($dir)->query('SELECT koppel_bis FROM tablets')->fetchColumn() < time(), 'neuer Code nur durch Admins');
db($dir)->exec('UPDATE tablets SET gekoppelt = ' . time() . ', gesehen = ' . time());
check(str_contains($o = $karte(), 'Gekoppelt heute') && !str_contains($o, 'QR-Code zum Koppeln') && str_contains($o, 'Neu koppeln'), 'gekoppelt: kein Code mehr zu sehen');
db($dir)->exec('UPDATE tablets SET gekoppelt = 0');
check(str_contains($o = $karte(), 'früheren Code') && !str_contains($o, 'QR-Code zum Koppeln'), 'früherer Code: läuft weiter, wird nicht mehr gezeigt');
db($dir)->exec("DELETE FROM einstellungen WHERE name = 'bk_koppeln'");

// Bewertung: Rechte, Auswertung, Fragen, Aushang
check(str_contains(aufruf($dir, '/fragebogen/bewertung', 'einladen,lesen'), '#CODE=403'), 'Bewertung nur mit Recht');
check(!str_contains(aufruf($dir, '/fragebogen/', 'einladen,lesen'), 'href="/fragebogen/bewertung"') && str_contains(aufruf($dir, '/fragebogen/', 'einladen,bewertung'), 'href="/fragebogen/bewertung"'), 'Knopf „Bewertung“ nur mit Recht');
check(str_contains(aufruf($dir, '/fragebogen/', 'bewertung'), '#ORT=') && str_contains(aufruf($dir, '/fragebogen/', 'bewertung'), '#CODE=303'), 'nur Bewertung: weiter zur Auswertung');
$o = aufruf($dir, '/fragebogen/bewertung', 'bewertung');
check(str_contains($o, '<h1>Bewertung</h1>') && str_contains($o, 'Noch keine Bewertung eingegangen') && str_contains($o, 'QR-Code und Aushang'), 'leere Auswertung');
$ein = db($dir)->prepare('INSERT INTO bewertungen (tag, quelle, werte, text) VALUES (?, ?, ?, ?)');
$ein->execute([date('Y-m-d'), 'tablet', json_encode(['gesamt' => 4, 'warten' => 2]), $fk->verschluesseln(json_encode(['text' => 'Alles <b>gut</b>, danke!']), 'bewertung')]);
$ein->execute([date('Y-m-d', time() - 5 * 86400), 'link', json_encode(['gesamt' => 3]), '']);
$ein->execute([date('Y-m-d', time() - 120 * 86400), 'link', json_encode(['gesamt' => 1]), '']);
$o = aufruf($dir, '/fragebogen/bewertung', 'bewertung');
check(str_contains($o, 'Zufriedenheit') && str_contains($o, '3,0') && str_contains($o, 'fb-bw-verlauf') && str_contains($o, 'Je Frage') && str_contains($o, 'Wie zufrieden waren Sie mit der Wartezeit?')
    && str_contains($o, 'Alles &lt;b&gt;gut&lt;/b&gt;, danke!') && !str_contains($o, 'bewertung-loeschen') && !str_contains($o, ' style="') && !str_contains($o, date('d.m.Y')), 'Auswertung mit Verlauf, Text maskiert, ohne Tag');
check(str_contains($o, 'gegenüber den 90 Tagen davor') && str_contains($o, '▲'), 'Vergleich mit dem Zeitraum davor');
$o = aufruf($dir, '/fragebogen/bewertung?zeit=alle', 'bewertung,loeschen');
check(str_contains($o, 'value="bewertung-loeschen"') && str_contains($o, '<b>3</b>') && !str_contains($o, 'gegenüber'), 'alles: drei Bewertungen, Löschknopf mit Recht');
$nr = (int)db($dir)->query("SELECT id FROM bewertungen WHERE text <> ''")->fetchColumn();
check(str_contains(urldecode(ort(aufruf($dir, '/fragebogen/bewertung', 'bewertung', 'mitarbeiter', $post(['aktion' => 'bewertung-loeschen', 'nr' => (string)$nr])))), 'fehlt Ihnen das Recht'), 'Entfernen nur mit Recht');
$o = aufruf($dir, '/fragebogen/bewertung', 'bewertung,loeschen', 'mitarbeiter', $post(['aktion' => 'bewertung-loeschen', 'nr' => (string)$nr, 'zeit' => '30']));
check(str_contains(ort($o), 'zeit=30') && str_contains(ort($o), 'ok=bewertung-weg') && (int)db($dir)->query('SELECT COUNT(*) FROM bewertungen')->fetchColumn() === 2, 'Bewertung entfernt');
$o = aufruf($dir, '/fragebogen/bewertung?ansicht=fragen', 'bewertung');
check(str_contains($o, 'Fragen der Bewertung') && str_contains($o, 'name="f[gesamt][text]"') && str_contains($o, ' disabled') && !str_contains($o, 'value="bewertung-speichern"'), 'Fragen ohne Recht nur lesbar');
check(str_contains(urldecode(ort(aufruf($dir, '/fragebogen/bewertung', 'bewertung', 'mitarbeiter', $post(['aktion' => 'bewertung-speichern', 'an' => '1'])))), 'fehlt Ihnen das Recht'), 'Fragen ändern nur mit Recht');
$o = aufruf($dir, '/fragebogen/bewertung?ansicht=fragen', 'bewertung,vorlagen');
check(str_contains($o, 'value="bewertung-speichern"') && str_contains($o, 'name="neu_text"'), 'Fragen mit Recht änderbar');
$o = aufruf($dir, '/fragebogen/bewertung', 'bewertung,vorlagen', 'mitarbeiter', $post(['aktion' => 'bewertung-speichern', 'an' => '1', 'einleitung' => 'Kurz gefragt', 'dank' => 'Danke', 'neu_text' => 'Terminvergabe?', 'neu_typ' => 'gesichter',
    'f' => ['gesamt' => ['text' => 'Gesamt?', 'pos' => '1'], 'warten' => ['weg' => '1'], 'team' => ['text' => 'Team?', 'pos' => '2'], 'erklaert' => ['text' => 'Erklärt?', 'pos' => '3'], 'text' => ['text' => 'Noch etwas?', 'pos' => '4']]]));
check(str_contains(ort($o), 'ansicht=fragen') && str_contains(ort($o), 'ok=bewertung'), 'Fragen gespeichert');
$o = aufruf($dir, '/fragebogen/bewertung?ansicht=fragen', 'bewertung,vorlagen');
check(str_contains($o, 'value="Gesamt?"') && str_contains($o, 'value="Terminvergabe?"') && !str_contains($o, 'f[warten]'), 'geänderte Fragen');
$o = aufruf($dir, '/fragebogen/bewertung?ansicht=aushang', 'bewertung');
check(str_contains($o, 'QR-Code zur Bewertung') && preg_match('#http://127\.0\.0\.1:9/b\#[A-Za-z0-9_-]{22}#', $o) === 1 && str_contains($o, '/fragebogen/bewertung/aushang.pdf'), 'QR-Code und Link');
$o = aufruf($dir, '/fragebogen/bewertung/aushang.pdf', 'bewertung');
check(str_starts_with($o, '%PDF-1.4') && str_contains($o, 'Kurz gefragt'), 'Aushang als PDF');
check(str_contains(aufruf($dir, '/fragebogen/bewertung/aushang.pdf', 'einladen'), '#CODE=403'), 'Aushang nur mit Recht');
aufruf($dir, '/fragebogen/einstellungen', '', 'admin', $post(['aktion' => 'tablet-loeschen', 'id' => $tab['id']]));
check((int)db($dir)->query('SELECT COUNT(*) FROM tablets')->fetchColumn() === 0, 'Tablet entfernt');

// ---- Scores: Mappe, Rechnen auf dem Server, Editor, Import/Export, Rechte ---------------------------------------------------
$kopf = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF];
$api = static fn(array $d, string $rechte = 'scores', array $k = ['HTTP_X_PRAXISHERZ_CSRF' => CSRF]): string => aufruf($dir, '/fragebogen/scores/api', $rechte, 'mitarbeiter', null, $k, (string)json_encode($d));
$js = static fn(string $o): array => (array)json_decode((string)preg_replace('/\n#CODE=.*$/s', '', $o), true);
check(str_contains(aufruf($dir, '/fragebogen/scores', 'einladen,lesen'), '#CODE=403'), 'Scores nur mit Recht');
check(ort(aufruf($dir, '/fragebogen/', 'scores')) === '' && str_contains(aufruf($dir, '/fragebogen/', 'scores'), '#CODE=303'), 'nur Scores: weiter zu den Scores');
$o = aufruf($dir, '/fragebogen/scores', 'scores');
check(str_contains($o, '#CODE=200') && str_contains($o, '<h1>Scores</h1>') && str_contains($o, 'scores.js') && !str_contains($o, ' style="'), 'Seite Scores ohne Inline-Stile');
check(str_contains($o, 'Noch kein anderer Score') && !str_contains($o, 'href="/fragebogen/vorlagen'), 'leer; ohne Recht kein Weg zu den Vorlagen');
// Geri-Assessment: ohne eingeschalteten Score da, mit ?geri=1 gleich offen; speichern, ablegen, zurücknehmen nur mit Recht und passendem Patienten
$gd = static fn(string $o): array => (array)json_decode((string)(preg_match('~id="sc-daten">(.*?)</script>~s', $o, $m) ? $m[1] : ''), true);
check(str_contains($o, 'id="sc-geri-zeile"') && str_contains($o, 'geri.js') && $gd($o)['geri_offen'] === false && $gd($o)['rueck'] === 10 && $gd($o)['geri']['titel'] === 'Geri-Assessment' && count($gd($o)['geri']['alltag']) === 10, 'Geri-Assessment immer in der Liste');
$gs = aufruf($dir, '/fragebogen/scores?geri=1', 'scores');
check($gd($gs)['geri_offen'] === true && str_contains($gs, '<h1>Geri-Assessment</h1>') && str_contains($gs, '<div class="sc-zw geri-auf">') && $gd($gs)['geri']['drucker'] === false && !str_contains($gs, ' style="'), 'mit einem Klick offen, Liste der Scores schon beim Laden weg');
$go = ['name' => 'Otto Beispiel', 'geburtsdatum' => '1938-03-03'];
$ga = ['alltag' => array_fill_keys(array_column($gd($o)['geri']['alltag'], 'id'), 0), 'tug' => 12.5, 'stuerze' => 0, 'uhr' => 2, 'neu' => ['tug', 'stuerze', 'uhr']];
check(str_contains($api(['aktion' => 'geri-speichern', 'patient' => $go, 'fuer' => $go, 'zuletzt' => 0, 'antworten' => $ga], 'einladen,lesen'), '#CODE=403'), 'Geri-Assessment nur mit Recht');
// Vorlage für den Uhrentest: nur mit Recht, nur per Formular mit CSRF-Marke, Patient nie aus der Adresse
$uhr = static fn(array $d, string $rechte = 'scores', string $marke = CSRF, string $q = ''): string => aufruf($dir, '/fragebogen/scores/uhrentest.pdf' . $q, $rechte, 'mitarbeiter', ['praxisherz-csrf' => $marke, 'auftrag' => (string)json_encode($d)]);
$o = $uhr(['patient' => $go, 'fuer' => $go]);
check(str_starts_with($o, '%PDF-') && str_contains($o, '#CODE=200') && str_contains($o, '(Otto Beispiel)') && str_contains($o, '03.03.1938') && !str_contains($o, 'Seite 1') && !str_contains($o, 'Praxis Dr'), 'Vorlage als PDF');
check(str_contains($uhr(['patient' => $go, 'fuer' => $go], 'einladen,lesen,vorlagen'), '#CODE=403') && str_contains($uhr(['patient' => $go, 'fuer' => $go], 'scores', 'falsch'), '#CODE=403'), 'Vorlage nur mit Recht und Marke');
$adresse = '?name=Otto%20Beispiel&geburtsdatum=1938-03-03&auftrag=' . rawurlencode((string)json_encode(['patient' => $go]));
check(str_contains(aufruf($dir, '/fragebogen/scores/uhrentest.pdf' . $adresse, 'scores'), '#CODE=405') && str_contains($uhr([], 'scores', CSRF, $adresse), '#CODE=422'), 'Patient nie aus der Adresse');
check(str_contains($uhr(['patient' => $go, 'fuer' => ['name' => 'Max Mustermann', 'geburtsdatum' => '1938-03-03']]), 'Patient hat inzwischen gewechselt') && str_contains($uhr(['patient' => ['kontext' => 'gibt-es-nicht'], 'fuer' => $go]), '#CODE=422'), 'Vorlage nie für den falschen Patienten');
check(str_contains($api(['aktion' => 'geri-vorlage', 'patient' => $go, 'fuer' => $go]), 'kein Praxisdrucker') && str_contains($api(['aktion' => 'geri-vorlage', 'patient' => $go], 'lesen'), '#CODE=403'), 'Drucken ohne Drucker: klare Meldung');
check(str_contains($api(['aktion' => 'geri-speichern', 'patient' => $go, 'fuer' => ['name' => 'Max Mustermann', 'geburtsdatum' => '1938-03-03'], 'zuletzt' => 0, 'antworten' => $ga]), 'Patient hat inzwischen gewechselt'), 'Patient der Seite passt nicht: nichts gespeichert');
$gj = $js($api(['aktion' => 'geri-speichern', 'patient' => $go, 'fuer' => $go, 'zuletzt' => 0, 'antworten' => $ga]));
check($gj['id'] > 0 && count($gj['verlauf']) === 1 && $gj['verlauf'][0]['abgelegt'] === 0 && $gj['geri']['heute']['id'] === $gj['id'], 'gespeichert, nicht abgelegt');
check(str_contains($api(['aktion' => 'geri-ablegen', 'patient' => $go, 'id' => $gj['id']]), '#CODE=422'), 'ohne Weg in die Akte: klare Meldung');
$gz = db($dir);
$gz->exec('UPDATE score_ergebnisse SET zeit = zeit - 600');
check($js($api(['aktion' => 'laden', 'patient' => $go]))['liegen'] === [], 'nur gespeichert: liegt nicht');
$gz->exec('UPDATE score_ergebnisse SET zeit = zeit + 600');          // zurück auf jetzt: kurz nach Mitternacht wäre es sonst von gestern
$gj = $js($api(['aktion' => 'geri-speichern', 'patient' => $go, 'fuer' => $go, 'zuletzt' => $gj['id'], 'akte' => true, 'antworten' => ['uhr' => 3] + $ga]));
$gz->exec('UPDATE score_ergebnisse SET zeit = zeit - 600');
$h = json_decode(explode("\n#CODE", aufruf($dir, '/fragebogen/hinweise', 'scores'))[0], true)['hinweise'];
check(count($h) === 1 && $h[0]['titel'] === 'Geri-Assessment: 1 noch nicht in der Akte' && !str_contains((string)json_encode($h), $go['name']), 'liegen geblieben: Hinweis ohne Namen');
check(!str_contains(aufruf($dir, '/fragebogen/hinweise', 'einladen'), 'Geri'), 'Hinweis nur mit dem Recht auf Scores');
check(count($js($api(['aktion' => 'laden', 'patient' => ['name' => '']]))['liegen']) === 1 && $js($api(['aktion' => 'geri-ohne-akte', 'patient' => $go, 'id' => $gj['id']]))['liegen'] === [], 'Liste über alle Patienten; „Nicht in die Akte“ nimmt es heraus');
$gz->exec('UPDATE score_ergebnisse SET zeit = zeit + 600');
$gj = $js($api(['aktion' => 'geri-zurueck', 'patient' => $go, 'id' => $gj['id']]));
$gj = $js($api(['aktion' => 'geri-zurueck', 'patient' => $go, 'id' => $gj['geri']['heute']['id']]));
check($gj['verlauf'] === [] && $js($api(['aktion' => 'geri-ablegen', 'patient' => $go, 'id' => 1]))['abgelegt'] === 0, 'Rückgängig; danach gibt es nichts abzulegen');
check((int)db($dir)->query('SELECT COUNT(*) FROM scores')->fetchColumn() === 0, 'kein Score eingebaut');
// Editor: prüfen und rechnen ohne zu speichern, dann anlegen (erfundener Beispiel-Score)
$bsp = ['kategorien' => ['Beispiel'], 'quelle' => 'erfunden', 'felder' => [['id' => 'sturz', 'typ' => 'janein', 'frage' => 'Sturz im letzten Jahr', 'punkte' => 2],
    ['id' => 'gewicht', 'typ' => 'zahl', 'frage' => 'Gewicht', 'angabe' => 'gewicht']],
    'ergebnisse' => [['id' => 'punkte', 'titel' => 'Punkte', 'formel' => 'summe + wenn(alter >= 65; 1; 0) + wenn(gewicht > 100; 1; 0)', 'einheit' => 'Punkte',
        'stufen' => [['ab' => 0, 'text' => 'gering', 'art' => 'ok'], ['ab' => 3, 'text' => 'hoch', 'art' => 'err']]]], 'ausgabe' => '{{titel}}: {{ergebnis}} – {{stufe}} (<b>{{patient}}</b>)'];
$max = ['name' => 'Max Mustermann', 'geburtsdatum' => '1950-04-01', 'geschlecht' => 'm'];
check(str_contains($api(['aktion' => 'probe', 'titel' => 'Beispiel', 'daten' => $bsp, 'patient' => $max, 'antworten' => []], 'scores'), '#CODE=403'), 'Ausprobieren nur mit Recht „vorlagen“');
check(str_contains($api(['aktion' => 'probe', 'daten' => $bsp, 'patient' => $max], 'vorlagen', []), '#CODE=403'), 'API ohne CSRF');
check(str_contains($api(['aktion' => 'probe', 'daten' => $bsp, 'patient' => $max], 'vorlagen', $kopf + ['HTTP_SEC_FETCH_SITE' => 'cross-site']), '#CODE=403'), 'API von fremder Seite');
$j = $js($api(['aktion' => 'probe', 'titel' => 'Beispiel', 'daten' => $bsp, 'patient' => $max, 'antworten' => ['sturz' => 'ja', 'gewicht' => '104,5']], 'vorlagen'));
check(($j['ergebnis']['fertig'] ?? false) === true && str_contains((string)$j['ergebnis']['ausgabe'], 'Beispiel: 4 Punkte – hoch') && $j['braucht'] === ['alter'], 'Ausprobieren rechnet');
$o = $api(['aktion' => 'probe', 'titel' => 'Beispiel', 'daten' => ['felder' => $bsp['felder'], 'ergebnisse' => [['id' => 'x', 'titel' => 'X', 'formel' => 'system("id")']]], 'patient' => []], 'vorlagen');
check(str_contains($o, '#CODE=422') && str_contains($o, 'nicht erlaubt') && (int)db($dir)->query('SELECT COUNT(*) FROM scores')->fetchColumn() === 0, 'unerlaubte Formel abgelehnt, nichts gespeichert');
check(str_contains($api(['aktion' => 'score-speichern', 'id' => 0, 'titel' => 'Beispiel', 'aktiv' => true, 'daten' => $bsp], 'scores'), '#CODE=403'), 'Score anlegen nur mit Recht');
$j = $js($api(['aktion' => 'score-speichern', 'id' => 0, 'titel' => 'Beispiel-Score <i>', 'kurz' => 'erfunden', 'aktiv' => true, 'daten' => $bsp], 'vorlagen'));
$sid = (int)($j['id'] ?? 0);
check($sid > 0 && str_contains((string)$j['url'], 'art=scores'), 'Score angelegt');
$o = aufruf($dir, '/fragebogen/vorlagen?art=scores', 'vorlagen');
check(str_contains($o, 'Beispiel-Score &lt;i&gt;') && !str_contains($o, 'Beispiel-Score <i>') && str_contains($o, 'data-sc-import') && str_contains($o, '/fragebogen/scores/export') && !str_contains($o, ' style="'), 'Liste der Scores, Titel maskiert');
$o = aufruf($dir, '/fragebogen/vorlagen?art=scores&score=' . $sid, 'vorlagen');
check(str_contains($o, 'id="sc-editor-daten"') && str_contains($o, 'So schreiben Sie eine Formel') && !str_contains($o, '<i>"') && !str_contains($o, ' style="'), 'Editor');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen?art=scores', 'scores'), '#CODE=403'), 'Score-Vorlagen nur mit Recht');
// Mappe: rechnen, merken, Verlauf, gemerkte Angabe, löschen
$o = aufruf($dir, '/fragebogen/scores', 'scores');
check(str_contains($o, 'id="sc-daten"') && str_contains($o, '<aside class="vg-spalte sc-spalte" id="sc-liste-karte"><div class="vg-kopf"><h2>Scores</h2></div><div class="vg-liste sc-fest" id="sc-geri-zeile"></div><div class="sc-fest" id="sc-liegen" hidden></div><input type="search" id="sc-suche"')
    && strpos($o, 'id="sc-suche"') < strpos($o, 'id="sc-chips"') && strpos($o, 'id="sc-chips"') < strpos($o, '<div class="vg-liste" id="sc-liste">') && str_contains($o, '<div class="pk-platz"><div id="sc-pkarte" class="pk-gleich">') && stripos($o, 'Beispiel-Score ' . '\\u003Ci' . '\\u003E') !== false && !str_contains($o, 'Beispiel-Score <i>') && !str_contains($o, ' style="'), 'Mappe: Daten im JSON-Block ohne spitze Klammern');
$j = $js($api(['aktion' => 'rechnen', 'score' => $sid, 'patient' => $max, 'antworten' => ['sturz' => 'nein']]));
check(($j['fertig'] ?? true) === false && in_array('gewicht', (array)($j['offen'] ?? $j['fehlt'] ?? []), true), 'unvollständig: Gewicht fehlt');
check(str_contains($api(['aktion' => 'speichern', 'score' => $sid, 'patient' => $max, 'antworten' => ['sturz' => 'nein']]), '#CODE=422'), 'unvollständig wird nicht gemerkt');
check(str_contains($api(['aktion' => 'speichern', 'score' => $sid, 'patient' => ['name' => 'Max Mustermann'], 'antworten' => ['sturz' => 'ja', 'gewicht' => 80]]), 'Geburtsdatum'), 'Merken nur mit Name und Geburtsdatum');
$o = $api(['aktion' => 'rechnen', 'score' => $sid, 'patient' => $max, 'antworten' => ['sturz' => 'ja', 'gewicht' => 9000]]);
check(str_contains($o, '#CODE=422') && str_contains($o, 'bis 400'), 'Zahl außerhalb der Grenzen');
$j = $js($api(['aktion' => 'speichern', 'score' => $sid, 'patient' => $max, 'antworten' => ['sturz' => 'ja', 'gewicht' => 80]]));
check(count($j['verlauf'] ?? []) === 1 && (float)($j['angaben']['gewicht']['w'] ?? 0) === 80.0 && ($j['patient']['alter'] ?? 0) >= 76, 'gemerkt: Verlauf und Angabe Gewicht');
$vz = (int)$j['verlauf'][0]['id'];
$roh = (string)db($dir)->query('SELECT patient || daten FROM score_ergebnisse')->fetchColumn() . (string)db($dir)->query('SELECT patient || daten FROM score_angaben')->fetchColumn();
check(!str_contains($roh, 'Mustermann') && !str_contains($roh, '1950') && !str_contains($roh, 'Punkte') && str_starts_with($roh, 'h:'), 'Datenbank: Patient nur als Abdruck, Inhalt verschlüsselt');
$j = $js($api(['aktion' => 'laden', 'patient' => ['name' => 'max  MUSTERMANN', 'geburtsdatum' => '1950-04-01']]));
check(count($j['verlauf'] ?? []) === 1 && str_contains((string)json_encode($j['verlauf'], JSON_UNESCAPED_UNICODE), '3 Punkte'), 'Verlauf beim nächsten Öffnen (Schreibweise des Namens egal)');
check(($js($api(['aktion' => 'laden', 'patient' => ['name' => 'Erika Musterfrau', 'geburtsdatum' => '1950-04-01']]))['verlauf'] ?? null) === [], 'anderer Patient: leerer Verlauf');
$j = $js($api(['aktion' => 'angabe', 'patient' => $max, 'name' => 'groesse', 'wert' => '178']));
check((float)($j['angaben']['groesse']['w'] ?? 0) === 178.0, 'Angabe von Hand');
check(str_contains($api(['aktion' => 'angabe', 'patient' => $max, 'name' => 'gibtsnicht', 'wert' => '1']), '#CODE=422'), 'unbekannte Angabe');
check(str_contains($api(['aktion' => 'ablegen', 'patient' => $max, 'ids' => [$vz]]), '#CODE=422'), 'Ablegen in T2med nur mit geöffnetem Patienten');
check(str_contains($api(['aktion' => 'speichern', 'score' => $sid, 'patient' => ['kontext' => str_repeat('a', 64)], 'antworten' => ['sturz' => 'ja', 'gewicht' => 80]]), 'nicht mehr geöffnet'), 'unbekannter T2med-Kontext');
$j = $js($api(['aktion' => 'favorit', 'patient' => [], 'score' => $sid, 'an' => true]));
check(($j['favoriten'] ?? null) === [$sid], 'Favorit');
$j = $js($api(['aktion' => 'loeschen', 'patient' => $max, 'id' => $vz]));
check(($j['verlauf'] ?? null) === [], 'eigenes Ergebnis von heute entfernt');
// Export und Import: Datei ohne Patientendaten; Übernommenes bleibt ausgeschaltet
check(str_contains(aufruf($dir, '/fragebogen/scores/export', 'scores'), '#CODE=403'), 'Export nur mit Recht');
$datei = (string)preg_replace('/\n#CODE=.*$/s', '', aufruf($dir, '/fragebogen/scores/export?id=' . $sid, 'vorlagen'));
$ex = json_decode($datei, true);
check(($ex['format'] ?? '') === 'praxisherz-score' && count($ex['scores'] ?? []) === 1 && !str_contains($datei, 'Mustermann') && !str_contains($datei, 'anna') && str_contains((string)$ex['hinweis'], 'Ohne Gewähr'), 'Exportdatei');
check(str_contains(aufruf($dir, '/fragebogen/scores/import', 'scores', 'mitarbeiter', null, $kopf, $datei), '#CODE=403'), 'Import nur mit Recht');
check(str_contains(aufruf($dir, '/fragebogen/scores/import', 'vorlagen', 'mitarbeiter', null, [], $datei), '#CODE=403'), 'Import ohne CSRF');
$o = aufruf($dir, '/fragebogen/scores/import', 'vorlagen', 'mitarbeiter', null, $kopf, '{"format":"anderes"}');
check(str_contains($o, '#CODE=422'), 'fremde Datei abgelehnt');
$kaputt = $ex; $kaputt['scores'][] = ['titel' => 'Kaputt', 'felder' => [], 'ergebnisse' => [['id' => 'x', 'titel' => 'X', 'formel' => '1 +']]];
check(str_contains(aufruf($dir, '/fragebogen/scores/import', 'vorlagen', 'mitarbeiter', null, $kopf, (string)json_encode($kaputt)), '#CODE=422') && (int)db($dir)->query('SELECT COUNT(*) FROM scores')->fetchColumn() === 1, 'Datei mit einem fehlerhaften Score: nichts übernommen');
$j = $js(aufruf($dir, '/fragebogen/scores/import', 'vorlagen', 'mitarbeiter', null, $kopf, $datei));
check(str_contains((string)($j['url'] ?? ''), 'ok=score-import'), 'Import');
$z = db($dir)->query('SELECT titel, aktiv FROM scores ORDER BY id DESC')->fetch();
check((int)$z['aktiv'] === 0 && $z['titel'] === 'Beispiel-Score <i> (2)', 'importiert: ausgeschaltet, Name mit Zusatz');
$o = aufruf($dir, '/fragebogen/vorlagen?art=scores', 'vorlagen');
check(str_contains($o, 'bitte prüfen'), 'Liste zeigt „bitte prüfen“');
check(str_contains($o, '<button class="schalter" role="switch" aria-checked="false"') && str_contains($o, '<button class="schalter an" role="switch" aria-checked="true"'), 'Scores: Schiebeschalter an und aus in der Liste');
// Fragebögen: derselbe Schalter in der Liste, schaltet ohne Bearbeiten um
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen');
check(str_contains($o, 'value="bogen-aktiv"') && str_contains($o, 'role="switch" aria-checked="true"') && str_contains($o, 'role="switch" aria-checked="false"') && str_contains($o, 'class="fb-aus"'), 'Fragebögen: Schiebeschalter in der Liste');
$bogenAn = (int)db($dir)->query('SELECT id FROM boegen WHERE aktiv = 1 ORDER BY id LIMIT 1')->fetchColumn();
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-aktiv', 'id' => (string)$bogenAn, 'an' => '0']))), 'ok=bogen-aus') && (int)db($dir)->query('SELECT aktiv FROM boegen WHERE id = ' . $bogenAn)->fetchColumn() === 0, 'Fragebogen ausschalten');
aufruf($dir, '/fragebogen/vorlagen', 'einladen', 'mitarbeiter', $post(['aktion' => 'bogen-aktiv', 'id' => (string)$bogenAn, 'an' => '1']));
check((int)db($dir)->query('SELECT aktiv FROM boegen WHERE id = ' . $bogenAn)->fetchColumn() === 0, 'ohne Recht „Vorlagen“ kein Umschalten');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-aktiv', 'id' => (string)$bogenAn, 'an' => '1']))), 'ok=bogen-an') && (int)db($dir)->query('SELECT aktiv FROM boegen WHERE id = ' . $bogenAn)->fetchColumn() === 1, 'Fragebogen einschalten');
$neuId = (int)db($dir)->query('SELECT MAX(id) FROM scores')->fetchColumn();
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen?art=scores', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'score-aktiv', 'id' => (string)$neuId, 'an' => '1']))), 'ok=score-an'), 'einschalten');
aufruf($dir, '/fragebogen/vorlagen?art=scores', 'scores', 'mitarbeiter', $post(['aktion' => 'score-loeschen', 'id' => (string)$neuId]));
check((int)db($dir)->query('SELECT COUNT(*) FROM scores')->fetchColumn() === 2, 'Löschen nur mit Recht');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen?art=scores', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'score-loeschen', 'id' => (string)$neuId]))), 'ok=score-weg') && (int)db($dir)->query('SELECT COUNT(*) FROM scores')->fetchColumn() === 1, 'Score gelöscht');
// Einstellungen und Starter „Scores“
$o = aufruf($dir, '/fragebogen/einstellungen', '', 'admin');
check(str_contains($o, 'name="angaben_tage" min="1" max="3650" required value="90"') && str_contains($o, 'value="SC"'), 'Einstellungen gespeichert');

// Mitgelieferte Scores: stehen ausgeschaltet unter Vorlagen, auf der Score-Seite erst nach dem Einschalten
$GLOBALS['fb_scores'] = dirname(__DIR__) . '/scores';
db($dir)->exec('DELETE FROM scores');
$o = aufruf($dir, '/fragebogen/vorlagen?art=scores', 'vorlagen');
check(substr_count($o, 'name="aktion" value="score-aktiv"') === 41 && !str_contains($o, 'aria-checked="true"') && str_contains($o, 'CHA₂DS₂-VASc') && !str_contains($o, ' · von '), 'Vorlagen: 41 mitgelieferte Scores, alle aus, ohne Verfasser');
$o = aufruf($dir, '/fragebogen/scores', 'scores');
check(str_contains($o, 'Noch kein anderer Score eingeschaltet') && str_contains($o, 'zunächst alle ausgeschaltet'), 'Score-Seite: Hinweis auf die ausgeschalteten Scores');
unset($GLOBALS['fb_scores']);

// ---- Für wen der Bogen ist, Einwilligungen im Editor, Hervorhebung beim Schicken, „Daten prüfen“ ----
$o = aufruf($dir, '/fragebogen/', 'einladen');
check(preg_match('/data-fb-bogen="' . $bogen . '"[^>]*data-fb-vers="gesetzlich"/', $o) === 1, 'Aufnahmebogen als „gesetzlich“ gekennzeichnet');
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $bogen, 'vorlagen');
check(str_contains($o, 'Dieser Bogen ist für') && str_contains($o, '<option value="gesetzlich" selected>') && !str_contains($o, 'noch nicht festgelegt') && str_contains($o, 'Einwilligungen einfügen') && str_contains($o, 'einwilligung_erinnerung'), 'Editor: für wen, fertige Einwilligungen');
$dat = json_encode(['bausteine' => [['id' => 'a', 'typ' => 'text', 'frage' => 'Sind Sie privat versichert?']]]);
$sp = static fn(string $v): string => aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => '0', 'titel' => 'Eigener Bogen ' . $v, 'daten' => $dat, 'versicherung' => $v]));
foreach (['-' => null, '' => '', 'privat' => 'privat'] as $v => $soll) {
    $sp((string)$v);
    $z = db($dir)->query('SELECT id, daten FROM boegen ORDER BY id DESC LIMIT 1')->fetch();
    check((json_decode($z['daten'], true)['versicherung'] ?? null) === $soll, "gespeichert: „{$v}“");
    if ($v === '-') check(str_contains(aufruf($dir, '/fragebogen/vorlagen?id=' . $z['id'], 'vorlagen'), 'value="-" selected'), 'eigener Bogen: noch nicht festgelegt');
}
$karte = static fn(string $rechte, array $d): array => (array)json_decode(strtok(aufruf($dir, '/fragebogen/patient-karte', $rechte, 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], json_encode(['patient' => ['nummer' => '77', 'nachname' => 'Beispiel', 'vorname' => 'Eva', 'geburtsdatum' => '1980-05-06']] + $d)), "\n"), true);
$j = $karte('einladen,lesen', []);
check(isset($j['zeilen']) && ($j['pruefen'] ?? null) === null, 'ohne Briefkasten kein Gerät: ' . json_encode($j));
// Ältere Basis ohne „Daten prüfen“ (Basis und Module werden getrennt aktualisiert): Die Karte antwortet trotzdem
$hilfe = str_replace(['?callable $pruefen = null): never {', 'final class PraxisherzDaten ', 'dirname(__DIR__)'], ['$ungenutzt = null): never { $pruefen = null;', 'final class PraxisherzDatenSpaeter ', var_export(dirname(__DIR__, 3) . '/core/php', true)], (string)file_get_contents(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'), $n);
check($n > 2 && !str_contains($hilfe, 'class PraxisherzDaten ') && !str_contains($hilfe, '$pruefen = null): never'), 'Modulhilfe ohne „Daten prüfen“ nachgestellt');
file_put_contents("$dir/hilfe-alt.php", $hilfe);
$GLOBALS['fb_hilfe'] = "$dir/hilfe-alt.php";
$j = $karte('einladen,lesen', []);
check(isset($j['zeilen']) && $j['mehrzahl'] === 'Fragebögen' && !isset($j['pruefen']), 'ältere Basis: ' . json_encode($j));
unset($GLOBALS['fb_hilfe']);

// ---- Wege und Kurzfassung für den Arzt ---------------------------------------------------------------------------------------------
$wDaten = json_encode(['bausteine' => [['id' => 'grund', 'typ' => 'text', 'frage' => 'Weshalb kommen Sie?'], ['id' => 'allw', 'typ' => 'text', 'frage' => 'Welche Allergien?', 'kurz' => 'Allergien', 'arzt' => 'allergie'],
    ['id' => 'strasse', 'typ' => 'text', 'frage' => 'Straße', 'nur' => ['versicherung' => ['privat'], 'vertretung' => 'nein'], 'immer_privat' => true]]], JSON_UNESCAPED_UNICODE);
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-speichern', 'id' => '0', 'titel' => 'Wege Test', 'aktiv' => '1', 'akte' => '1', 'versicherung' => '', 'daten' => $wDaten, 'faelle' => ['vertretung' => ['titel' => 'Vertretung kurz']]]));
$wb = db($dir)->query("SELECT * FROM boegen WHERE titel = 'Wege Test'")->fetch() ?: [];
$wb['daten'] = json_decode((string)($wb['daten'] ?? ''), true);
check(isset($wb['id']) && $wb['daten']['faelle'] === ['vertretung' => ['titel' => 'Vertretung kurz']] && $wb['daten']['bausteine'][2]['immer_privat'] === true, 'Wege im Editor gespeichert: ' . substr($o, -300));
$wid = (string)$wb['id'];
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen');
check(str_contains($o, 'Privat unvollständig') && str_contains($o, 'bekommen nicht immer: Straße'), 'geschützte Frage fehlt bei Privat: Marke in der Liste');
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $wid, 'vorlagen');
check(str_contains($o, 'name="faelle[vertretung][titel]" maxlength="80" value="Vertretung kurz"') && str_contains($o, '"arzttypen"'), 'Felder im Editor');
$o = aufruf($dir, '/fragebogen/', 'einladen');
check(str_contains($o, 'name="vers[' . $wid . ']" value="fragen"') && str_contains($o, 'name="vertr[' . $wid . ']" value="1"') && !str_contains($o, 'name="vers[' . $bogen . ']"'), 'Wahl nur in der Zeile, die sie braucht');
$wPost = static fn(array $d): array => $post($d + ['aktion' => 'einladen', 'boegen' => [$wid], 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'weg' => 'qr']);
check(preg_match('/name="vers\[' . $wid . '\]" value="fragen" data-fb-vers-wahl checked/', $o) === 1 && preg_match_all('/data-fb-vers-wahl checked/', $o) === substr_count($o, 'data-fb-weg-noetig'), '„Patient fragen“ ist vorgewählt');
preg_match('/[?&]id=([A-Za-z0-9_-]{22})/', ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $wPost([]))), $wm);
$we = db($dir)->query('SELECT bogen FROM einladungen WHERE id = ' . db($dir)->quote($wm[1] ?? ''))->fetchColumn();
check((bool)array_filter(json_decode((string)$we, true)['bausteine'] ?? [], static fn($x) => !empty($x['versfrage'])), 'ohne Wahl und ohne Angabe im Verzeichnis fragt der Bogen den Patienten');
db($dir)->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$wm[1] ?? '']);
// Nur vorgewählt (der Abruf aus dem Verzeichnis kam nicht rechtzeitig): Der Server sieht selbst nach. Bewusst „Patient fragen“ gilt.
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$vz = \Praxisherz\Core\Verzeichnis::class;
[$vzO, $vzN] = [$vz::$ordner, $vz::$nurLesen];
[$vz::$ordner, $vz::$nurLesen] = ["$dir/patienten", false];
$vz::zuruecksetzen();
@mkdir("$dir/patienten");
$vz::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '1970-04-01', 'versicherung' => 'privat'], 'patient');
$vz::zuruecksetzen();
foreach ([['', 'privat'], ['1', 'fragen']] as [$selbst, $soll]) {
    preg_match('/[?&]id=([A-Za-z0-9_-]{22})/', ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $wPost(['vers' => [$wid => 'fragen'], 'vers_selbst' => $selbst]))), $wm);
    $we = json_decode((string)db($dir)->query('SELECT bogen FROM einladungen WHERE id = ' . db($dir)->quote($wm[1] ?? ''))->fetchColumn(), true);
    check(($we['weg']['versicherung'] ?? null) === $soll, "Vorgabe „Patient fragen“ (bewusst: '$selbst'): " . json_encode($we['weg'] ?? null));
    db($dir)->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$wm[1] ?? '']);
}
foreach (glob("$dir/patienten/*") ?: [] as $f) unlink($f);
rmdir("$dir/patienten");
[$vz::$ordner, $vz::$nurLesen] = [$vzO, $vzN];
$vz::zuruecksetzen();
preg_match('/[?&]id=([A-Za-z0-9_-]{22})/', ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $wPost(['vers' => [$wid => 'privat'], 'vertr' => [$wid => '1']]))), $wm);
$we = db($dir)->query('SELECT * FROM einladungen WHERE id = ' . db($dir)->quote($wm[1] ?? ''))->fetch() ?: null;
check($we !== null && $we['titel'] === 'Vertretung kurz' && (json_decode((string)$we['bogen'], true)['weg'] ?? null) === ['versicherung' => 'privat', 'vertretung' => true], 'Einladung mit Wahl');
db($dir)->prepare('UPDATE einladungen SET status = \'ausgefuellt\', ausgefuellt = ?, antworten = ?, geb_ok = 1 WHERE id = ?')->execute([time(), $fk->verschluesseln((string)json_encode(['antworten' => ['grund' => 'Husten', 'allw' => 'Penicillin <b>']]), 'antworten'), $we['id']]);
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $we['id'], 'einladen,lesen');
check(str_contains($o, '<p class="gross">ALLERGIEN: PENICILLIN &lt;B&gt;</p>') && str_contains($o, 'Privat · Vertretung') && strpos($o, 'class="fb-arzt') < strpos($o, 'class="fb-antworten"'), 'Kurzfassung steht über den Antworten');
db($dir)->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$we['id']]);
db($dir)->prepare('DELETE FROM boegen WHERE id = ?')->execute([$wid]);

// ---- Feste Links: „Ohne Patient“ nur mit Recht „lesen“, vor dem Zuordnen geht nichts in eine Akte ------------------------------------------
$foId = str_repeat('Z', 22);
$foB = db($dir)->query('SELECT id, titel, daten FROM boegen LIMIT 1')->fetch();
db($dir)->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert, vertretung, fest) VALUES (?, ?, ?, ?, 'Frieda <b>Neuling', '1990-05-04', '', '', 'ausgefuellt', 0, ?, 'Fester Link', ?, ?, -1, 0, 'link', ?)")
    ->execute([$foId, $foB['id'], $foB['titel'], $foB['daten'], time(), time(), $fk->verschluesseln((string)json_encode(['antworten' => [], 'geburtsdatum' => '1990-05-04', 'stamm' => ['neu' => true, 'vorname' => 'Frieda', 'nachname' => '<b>Neuling', 'geburtsdatum' => '1990-05-04', 'ort' => 'Musterstadt']]), 'antworten'), '{"neu":true}']);
$o = aufruf($dir, '/fragebogen/?reiter=ohne&id=' . $foId, 'einladen,lesen');
check(str_contains($o, 'Ohne Patient') && str_contains($o, 'Musterstadt') && str_contains($o, 'Frieda &lt;b&gt;Neuling') && !str_contains($o, '<b>Neuling') && !str_contains($o, 'data-ph-oeffnet') && !str_contains($o, 'data-fb-ablegen'), 'Angaben ohne Patient, maskiert, ohne Ablegen');
$o = aufruf($dir, '/fragebogen/?reiter=ohne&id=' . $foId, 'einladen');
check(!str_contains($o, 'Musterstadt') && !str_contains($o, 'Neuling'), 'ohne Recht „lesen“ nichts zu sehen');
foreach (['ablegen', 'freigeben', 'archivieren'] as $x) check(str_contains(urldecode(ort(aufruf($dir, '/fragebogen/', 'einladen,lesen', 'mitarbeiter', $post(['aktion' => $x, 'id' => $foId])))), 'zuerst einem Patienten zuordnen'), "$x erst nach dem Zuordnen");
check(str_contains(urldecode(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'fest-zuordnen', 'id' => $foId, 'name' => 'Frieda Neuling', 'geburtsdatum' => '1990-05-04'])))), 'Recht'), 'Zuordnen braucht „lesen“');
check(str_contains(ort(aufruf($dir, '/fragebogen/', 'einladen,lesen', 'mitarbeiter', $post(['aktion' => 'fest-zuordnen', 'id' => $foId, 'name' => 'Frieda Neuling', 'geburtsdatum' => '1990-05-04', 'nummer' => '99']))), 'ok=zugeordnet')
    && db($dir)->query("SELECT nummer || '|' || vertretung || '|' || geb_ok FROM einladungen WHERE id = '$foId'")->fetchColumn() === '99||1', 'zugeordnet');
db($dir)->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$foId]);

// Kontakt weicht vom Verzeichnis ab: kein Zuordnen mit einem Klick, an allen drei Stellen sichtbar
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$vz = \Praxisherz\Core\Verzeichnis::class;
$vz::$ordner = "$dir/patienten"; $vz::$nurLesen = false; $vz::zuruecksetzen();
$vz::speichern(0, ['nummer' => '99', 'vorname' => 'Frieda', 'nachname' => 'Neuling', 'geburt' => '04.05.1990', 'email' => 'frieda@example.org'], 'patient', 'Test');
$vz::zuruecksetzen();
$foNeu = static function (string $mail) use ($dir, $foId, $fk): void {
    db($dir)->exec("DELETE FROM einladungen WHERE id = '$foId'");
    db($dir)->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert, vertretung, fest) VALUES (?, 0, 'Reise', ?, 'Frieda Neuling', '1990-05-04', '', '', 'ausgefuellt', 0, ?, 'Fester Link', ?, ?, -1, 0, 'link', '{}')")
        ->execute([$foId, json_encode(['bausteine' => [['id' => 'mail', 'typ' => 'email', 'frage' => 'E-Mail?']]]), time(), time(), $fk->verschluesseln((string)json_encode(['antworten' => ['mail' => $mail]]), 'antworten')]);
};
$foNeu('fremd@example.org');
$foListe = static fn(string $id = '') => aufruf($dir, '/fragebogen/?reiter=ohne' . ($id !== '' ? '&id=' . $id : ''), 'einladen,lesen,patienten');
check(str_contains($foListe(), '<strong>Neuling, Frieda</strong>') && str_contains($foListe(), 'data-suche="frieda neuling reise"'), 'Liste: Nachname zuerst, wo das Verzeichnis beide Teile kennt');
db($dir)->exec("UPDATE einladungen SET name = 'Frieda Marie Neuling' WHERE id = '$foId'");
check(str_contains($foListe(), '<strong>Frieda Marie Neuling</strong>'), 'anderer Name als im Verzeichnis: nichts raten');
$foNeu('fremd@example.org');
$foKarte = static fn(array $m = []) => aufruf($dir, '/fragebogen/wartend', 'einladen,lesen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], (string)json_encode($m + ['nummer' => '99', 'name' => 'Frieda Neuling', 'geburtsdatum' => '1990-05-04']));
$o = $foKarte();
check(str_contains($o, '"stand":"anders"') && str_contains($o, 'fremd@example.org') && str_contains($o, 'frieda@example.org'), 'Karte unter dem Patienten nennt die abweichende E-Mail: ' . $o);
check(str_contains($foKarte(['vergleich' => $foId]), '"stand":"anders"') && str_contains($foKarte(['vergleich' => $foId, 'nummer' => '', 'name' => 'Nie Da']), '"stand":""'), 'Vergleich für die Suche');
$o = $foListe();
check(str_contains($o, 'E-Mail weicht ab') && str_contains($o, '>Vergleichen</a>') && !str_contains($o, 'name="vorschlag"'), 'Liste: Marke statt Zuordnen mit einem Klick');
$o = $foListe($foId);
check(str_contains($o, 'im Verzeichnis: frieda@example.org') && preg_match('/<input type="checkbox" name="kontakt" value="1">/', $o) === 1, 'Einzelansicht: beide Angaben, Haken nicht gesetzt');
$foNeu('Frieda@example.org');
$o = $foListe();
check(str_contains($o, 'name="vorschlag"') && !str_contains($o, 'weicht ab') && !str_contains($foListe($foId), 'name="kontakt"'), 'gleiche Adresse: weiter ein Klick');
$foNeu('fremd@example.org');
$foPost = static fn(array $m = []) => ort(aufruf($dir, '/fragebogen/', 'einladen,lesen', 'mitarbeiter', $post($m + ['aktion' => 'fest-zuordnen', 'id' => $foId, 'name' => 'Frieda Neuling', 'geburtsdatum' => '1990-05-04', 'nummer' => '99'])));
check(str_contains($foPost(), 'ok=zugeordnet-ohne') && str_contains(aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $foId, 'einladen,lesen'), 'noch nicht übernommen'), 'ohne Haken zugeordnet: Kontakt nicht übernommen, steht am Bogen');
$foFest = static fn(): array => (array)json_decode((string)db($dir)->query("SELECT fest FROM einladungen WHERE id = '$foId'")->fetchColumn(), true);
$foKlar = static fn(string $rechte) => urldecode(ort(aufruf($dir, '/fragebogen/', $rechte, 'mitarbeiter', $post(['aktion' => 'kontakt-bestaetigen', 'id' => $foId]))));
check(str_contains(aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $foId, 'einladen,lesen'), 'value="kontakt-bestaetigen"') && str_contains($foKlar('einladen'), 'Recht') && ($foFest()['kontakt'] ?? '') === 'nein', 'Bestätigen nur mit „lesen“');
check(str_contains($foKlar('einladen,lesen'), 'ok=kontakt-geklaert') && !isset($foFest()['kontakt']) && $foFest()['muendlich'] === true && !str_contains(aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $foId, 'einladen,lesen'), 'noch nicht übernommen'), 'vom Team geklärt');
$foNeu('fremd@example.org');
check(str_ends_with($foPost(['kontakt' => '1']), 'ok=zugeordnet') && !str_contains(aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $foId, 'einladen,lesen'), 'noch nicht übernommen'), 'mit Haken');
db($dir)->exec("DELETE FROM einladungen WHERE id = '$foId'");

// Handynummer und Adresse eines Heims: steht vor dem Schicken da; ohne diese Rückfrage geht nichts hinaus
$vz::zuruecksetzen(); $vz::$nurLesen = false;
$vz::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => 'station@example.org', 'kim' => ''], 'fest', 'Test');
$heRid = $vz::speichern(0, ['nummer' => '980', 'vorname' => 'Rita', 'nachname' => 'Heim', 'geburt' => '01.01.1935', 'handy' => '0171 4445556'], 'patient', 'Test');
$vz::zuruecksetzen();
$heK = static fn(array $m = []) => json_decode(strtok(aufruf($dir, '/fragebogen/kontakt', 'einladen', 'mitarbeiter', null, ['HTTP_X_PRAXISHERZ_CSRF' => CSRF], (string)json_encode($m + ['nummer' => '980', 'name' => 'Rita Heim', 'geburtsdatum' => '1935-01-01'])), "\n"), true);
$he = $heK();
check(($he['fremd']['telefon']['satz'] ?? '') === 'Die Handynummer gehört SH Beispiel, nicht dem Patienten.' && $he['fremd']['telefon']['frage'] === 'Trotzdem dorthin senden?' && !isset($he['fremd']['email']), 'Vorbelegung nennt das Heim: ' . json_encode($he));
check(isset($heK(['email' => 'station@example.org'])['fremd']['email']) && $heK(['telefon' => '0170 1234567'])['fremd'] === [], 'auch Getipptes');
$heBogen = (string)db($dir)->query('SELECT id FROM boegen WHERE aktiv = 1 LIMIT 1')->fetchColumn();
$hePost = static fn(array $m = []) => urldecode(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post($m + ['aktion' => 'einladen', 'boegen' => [$heBogen], 'nummer' => '980', 'name' => 'Rita Heim', 'geburtsdatum' => '1935-01-01', 'telefon' => '0171 4445556', 'weg' => 'sms']))));
$heZahl = static fn(): int => (int)db($dir)->query("SELECT COUNT(*) FROM einladungen WHERE name = 'Rita Heim'")->fetchColumn();
check(str_contains($hePost(), 'gehört SH Beispiel') && $heZahl() === 0, 'ohne Rückfrage keine Einladung');
check(str_contains($hePost(['weg' => 'qr', 'sms_code' => '1']), 'gehört SH Beispiel') && $heZahl() === 0, 'auch der SMS-Code nicht');
check(!str_contains($hePost(['weg' => 'qr']), 'gehört SH Beispiel') && $heZahl() === 1, 'QR-Code am Bildschirm: nichts geht an die Nummer');
check(!str_contains($hePost(['fremd' => $he['fremd']['telefon']['marke']]), 'gehört SH Beispiel') && $heZahl() === 2, 'nach der Rückfrage');
// Aus einer offenen Einladung noch einmal schicken: Hinweis und Rückfrage am Knopf
db($dir)->exec("UPDATE einladungen SET status = 'offen', schluessel = 'AAAA', ablauf = " . (time() + 86400) . " WHERE name = 'Rita Heim'");
$heId = (string)db($dir)->query("SELECT id FROM einladungen WHERE name = 'Rita Heim' LIMIT 1")->fetchColumn();
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/daten", 'mail' => true, 'sms' => true]] + (array)json_decode($heAlt = (string)@file_get_contents("$dir/verbindungen/fragebogen.json"), true)));
$o = aufruf($dir, '/fragebogen/?reiter=verschickt&id=' . $heId, 'einladen,lesen');
check(preg_match('#name="weg" value="sms">.{0,200}?class="ph-fremd stark".*?name="fremd" value="' . $he['fremd']['telefon']['marke'] . '".*?data-frage="Trotzdem dorthin senden\?"#s', $o) === 1, 'erneut senden: ' . strpos($o, 'ph-fremd'));
check(str_contains(urldecode(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'senden', 'id' => $heId, 'weg' => 'sms'])))), 'Es wurde nichts verschickt'), 'ohne Rückfrage nichts');
if ($heAlt !== '') file_put_contents("$dir/verbindungen/fragebogen.json", $heAlt); else unlink("$dir/verbindungen/fragebogen.json");
db($dir)->exec("DELETE FROM einladungen WHERE name = 'Rita Heim'");

// Nur bestätigter Stand (Bekannt): vor der Freigabe neu mit dem Verzeichnis verglichen, Abweichung sichtbar
$beId = str_repeat('B', 22);
$beFrage = ['id' => 'einw', 'typ' => 'auswahl', 'frage' => 'Unterlagen per E-Mail?', 'optionen' => [['text' => 'Ja'], ['text' => 'Nein']], 'einwilligung' => ['ja', 'nein'], 'bekannt' => 0, 'thema' => 'email'];
$beNeu = static function (string $stand) use ($dir, $beId, $beFrage, $fk): string {
    (new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = '$stand', einw_quelle = 'hand' WHERE nummer = '99'");
    db($dir)->exec("DELETE FROM einladungen WHERE id = '$beId'");
    db($dir)->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, nummer, schluessel, geheim, status, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert) VALUES (?, 0, 'Aufnahme', ?, 'Frieda Neuling', '1990-05-04', '99', '', '', 'ausgefuellt', 0, ?, 'anna', ?, ?, 0, 0)")
        ->execute([$beId, json_encode(['bausteine' => [$beFrage]]), time(), time(), $fk->verschluesseln((string)json_encode(['antworten' => ['einw' => 0], 'bestaetigt' => ['einw']]), 'antworten')]);
    aufruf($dir, '/fragebogen/', 'einladen,lesen', 'mitarbeiter', ['praxisherz-csrf' => CSRF, 'aktion' => 'freigeben', 'id' => $beId]);
    return aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $beId, 'einladen,lesen');
};
$o = $beNeu('ja');
check(str_contains($o, '>Ja (bestätigt)<') && !str_contains($o, 'nur den gezeigten Stand bestätigt'), 'bestätigt, Stand unverändert');
$o = $beNeu('nein');
$beNeu('ja');
(new PDO("sqlite:$dir/patienten/patienten.sqlite"))->exec("UPDATE patienten SET einw = 'nein' WHERE nummer = '99'");
db($dir)->exec("UPDATE einladungen SET zentral_offen = 0 WHERE id = '$beId'");
aufruf($dir, '/fragebogen/', 'einladen,lesen', 'mitarbeiter', ['praxisherz-csrf' => CSRF, 'aktion' => 'versand-melden', 'id' => $beId]);
check(str_contains(aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $beId, 'einladen,lesen'), '>Ja (bestätigt)<'), 'erneut weitergegeben: der Vermerk von damals bleibt');
check(str_contains($o, 'Der Patient hat nur den gezeigten Stand bestätigt') && str_contains($o, 'nicht übernommen: im Verzeichnis steht inzwischen: abgelehnt'), 'inzwischen widerrufen: Hinweis am Bogen');
db($dir)->exec("DELETE FROM einladungen WHERE id = '$beId'");

// Editor: Entwurf speichert von selbst, gilt erst nach „Übernehmen“
$edF = static fn(array $m) => $post($m + ['id' => '0', 'entwurf' => '0', 'stand' => '0', 'version' => '0', 'titel' => 'Editorprobe', 'aktiv' => '1', 'als_vers' => 'gesetzlich', 'als_vertr' => '0']);
$edB = static fn(array $b) => json_encode(['bausteine' => $b], JSON_UNESCAPED_UNICODE);
$edJ = static function (string $o): array { check((bool)preg_match('/\{.*\}/s', $o, $m), 'Antwort als JSON: ' . substr($o, 0, 200)); return (array)json_decode($m[0], true); };
$ed1 = [['id' => 'eins', 'typ' => 'janein', 'frage' => 'Rauchen Sie?', 'abschnitt' => 'Gesundheit'], ['id' => 'zwei', 'typ' => 'auswahl', 'frage' => 'Was?', 'optionen' => [['text' => 'Pfeife']]]];
$edP = '/fragebogen/vorlagen/entwurf';
check(str_contains(aufruf($dir, $edP, 'einladen', 'mitarbeiter', $edF(['daten' => $edB($ed1)])), '#CODE=403'), 'Entwurf braucht das Recht „vorlagen“');
check(str_contains(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', ['praxisherz-csrf' => 'falsch'] + $edF(['daten' => $edB($ed1)])), '#CODE=403'), 'Entwurf braucht die CSRF-Marke');
check(str_contains(aufruf($dir, $edP, 'vorlagen'), '#CODE=405'), 'Entwurf nur per POST');
$n0 = (int)db($dir)->query('SELECT COUNT(*) FROM boegen')->fetchColumn();
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF(['daten' => $edB($ed1)])));
check($j['ok'] && $j['entwurf']['stand'] === 1 && str_starts_with($j['fehler'], 'Baustein 2:') && count($j['bogen']['bausteine']) === 2 && !isset($j['bogen']['bausteine'][0]['abschnitt']), 'halbfertig gespeichert, Vorschau trotzdem da');
$edId = (string)$j['entwurf']['id'];
check((int)db($dir)->query('SELECT COUNT(*) FROM boegen')->fetchColumn() === $n0, 'Entwurf legt keinen Bogen an');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen');
check(str_contains($o, 'entwurf=' . $edId) && str_contains($o, 'noch nicht übernommen'), 'neuer Entwurf steht in der Liste');
check(!str_contains(aufruf($dir, '/fragebogen/', 'einladen,lesen'), 'Editorprobe'), 'Entwurf lässt sich nicht schicken');
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF(['entwurf' => $edId, 'stand' => '0', 'daten' => $edB($ed1)])));
check(!isset($j['ok']) && str_contains($j['error'], 'neu laden'), 'veralteter Stand überschreibt nichts');
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $edF(['aktion' => 'bogen-speichern', 'entwurf' => $edId, 'stand' => '1', 'daten' => $edB($ed1)]));
check(str_contains(ort($o), 'entwurf=' . $edId) && (int)db($dir)->query('SELECT COUNT(*) FROM boegen')->fetchColumn() === $n0, 'halbfertig wird nicht übernommen, der Entwurf bleibt');
$edS = (string)db($dir)->query('SELECT stand FROM entwuerfe WHERE id = ' . (int)$edId)->fetchColumn();
$ed1[1]['optionen'][] = ['text' => 'Zigarre'];
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $edF(['aktion' => 'bogen-speichern', 'entwurf' => $edId, 'stand' => $edS, 'daten' => $edB($ed1)]))), 'ok=bogen'), 'Übernehmen');
$edBogen = db($dir)->query("SELECT * FROM boegen WHERE titel = 'Editorprobe'")->fetch();
check($edBogen && !db($dir)->query('SELECT COUNT(*) FROM entwuerfe WHERE id = ' . (int)$edId)->fetchColumn() && json_decode($edBogen['daten'], true)['bausteine'][0]['abschnitt'] === 'Gesundheit', 'übernommen, Entwurf weg, Abschnitt bleibt');
// Änderung am übernommenen Bogen: Patienten bekommen weiter die alte Fassung; Verwerfen stellt nichts um
$ed2 = $ed1; $ed2[0]['frage'] = 'Neue Fassung?';
$edV = ['id' => (string)$edBogen['id'], 'version' => (string)$edBogen['version']];
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF($edV + ['daten' => $edB($ed2)])));
check($j['ok'] && $j['fehler'] === '' && $j['bogen']['bausteine'][0]['frage'] === 'Neue Fassung?', 'Vorschau zeigt den Entwurf');
check(!str_contains((string)db($dir)->query('SELECT daten FROM boegen WHERE id = ' . (int)$edBogen['id'])->fetchColumn(), 'Neue Fassung'), 'gültig bleibt die alte Fassung');
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $edBogen['id'], 'vorlagen');
check(str_contains($o, 'Neue Fassung?') && str_contains($o, 'Patienten bekommen bis zum Übernehmen die bisherige Fassung') && str_contains($o, 'data-fb-uebernehmen'), 'Editor öffnet den Entwurf');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'entwurf-weg', 'entwurf' => (string)$j['entwurf']['id'], 'zurueck' => 'editor']))), 'ok=entwurf-weg')
    && !str_contains(aufruf($dir, '/fragebogen/vorlagen?id=' . $edBogen['id'], 'vorlagen'), 'Neue Fassung?'), 'verworfen');
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF(['nur' => 'ansicht', 'daten' => $edB($ed1)] + $edV)));
check($j['ok'] && !isset($j['entwurf']) && !db($dir)->query('SELECT COUNT(*) FROM entwuerfe WHERE bogen_id = ' . (int)$edBogen['id'])->fetchColumn(), 'nur Ansicht speichert nichts');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-kopieren', 'id' => (string)$edBogen['id']]))), 'ok=bogen-kopie')
    && (int)db($dir)->query("SELECT aktiv FROM boegen WHERE titel = 'Editorprobe (Kopie)'")->fetchColumn() === 0, 'Kopie, ausgeschaltet');
// Schalter in der Liste, während der Bogen im Editor offen ist: kein Konflikt, der Schalter gilt; von Hand umgestellt zählt der Editor
$edAn = static fn(string $an) => aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'bogen-aktiv', 'id' => (string)$edBogen['id'], 'an' => $an]));
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF($edV + ['daten' => $edB($ed2), 'aktiv_vorher' => '1'])));
$edE = ['entwurf' => (string)$j['entwurf']['id'], 'stand' => '1', 'daten' => $edB($ed2), 'aktiv_vorher' => '1'];
$edAn('0');
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF($edV + $edE)));
check(($j['ok'] ?? false) && $j['aktiv'] === false && $j['entwurf']['stand'] === 2, 'Schalter in der Liste sperrt den Editor nicht aus: ' . json_encode($j['error'] ?? ''));
$j = $edJ(aufruf($dir, $edP, 'vorlagen', 'mitarbeiter', $edF(['stand' => '2', 'aktiv_vorher' => '0'] + $edV + $edE)));
check($j['aktiv'] === true, 'im Editor eingeschaltet');
$edAn('0');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $edF(['aktion' => 'bogen-speichern', 'stand' => '3'] + $edV + $edE))), 'ok=bogen')
    && db($dir)->query('SELECT aktiv FROM boegen WHERE id = ' . (int)$edBogen['id'])->fetchColumn() == 0, 'Übernehmen schaltet nicht wieder ein');
$o = aufruf($dir, '/fragebogen/vorlagen/vorschau', 'vorlagen');
check(str_contains($o, 'data-vorschau') && str_contains($o, '/assets/patient.js?v=') && !str_contains($o, 'Editorprobe'), 'Vorschau ohne Daten');
check(str_contains(aufruf($dir, '/fragebogen/vorlagen/vorschau', 'einladen'), '#CODE=403'), 'Vorschau braucht das Recht');
db($dir)->exec("DELETE FROM boegen WHERE titel LIKE 'Editorprobe%'");

// „Vorarzt und Vorsorge“: Knopf in der Liste und im Editor nur, solange die Fragen fehlen
$vsD = json_decode((string)db($dir)->query("SELECT daten FROM boegen WHERE muster = 'aufnahme'")->fetchColumn(), true);
check(str_contains((string)json_encode($vsD), 'chronkrank') && !str_contains(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen'), 'vorsorge-ergaenzen'), 'neue Installation: Fragen sind da, kein Angebot');
$vsD['bausteine'] = array_values(array_filter($vsD['bausteine'], static fn(array $x): bool => !in_array($x['id'], \PraxisherzFragebogen\Vorsorge::IDS, true)));
db($dir)->prepare("UPDATE boegen SET daten = ? WHERE muster = 'aufnahme'")->execute([json_encode($vsD, JSON_UNESCAPED_UNICODE)]);
$vsId = (int)db($dir)->query("SELECT id FROM boegen WHERE muster = 'aufnahme'")->fetchColumn();
$o = aufruf($dir, '/fragebogen/vorlagen', 'vorlagen');
check(substr_count($o, 'value="vorsorge-ergaenzen"') === 1 && str_contains($o, '>Fragen ergänzen</button>'), 'Angebot genau an diesem Bogen');
$o = aufruf($dir, '/fragebogen/vorlagen?id=' . $vsId, 'vorlagen');
preg_match('#id="fb-daten">(.*?)</script>#s', $o, $m); $j = json_decode($m[1] ?? '', true);
check(str_contains($o, 'data-fb-vorsorge') && count($j['vorsorge']['bausteine'] ?? []) === count(\PraxisherzFragebogen\Vorsorge::IDS) && in_array($j['vorsorge']['vor'], array_column($j['bausteine'], 'id'), true), 'Editor bietet dasselbe an');
$vsP = $post(['aktion' => 'vorsorge-ergaenzen', 'id' => (string)$vsId]);
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'einladen,lesen', 'mitarbeiter', $vsP)), 'fehler=') || str_contains(aufruf($dir, '/fragebogen/vorlagen', 'einladen,lesen', 'mitarbeiter', $vsP), '#CODE=403'), 'nur mit dem Recht für Vorlagen');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $vsP)), 'ok=vorsorge') && str_contains((string)db($dir)->query("SELECT daten FROM boegen WHERE id = $vsId")->fetchColumn(), 'chronkrank'), 'ein Klick setzt sie ein');
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $vsP)), 'fehler=') && !str_contains(aufruf($dir, '/fragebogen/vorlagen?id=' . $vsId . '&ok=vorsorge', 'vorlagen'), 'data-fb-vorsorge'), 'danach kein Angebot mehr');
// „Nicht nötig“ und „Patient wählen“
db($dir)->prepare("UPDATE boegen SET daten = ? WHERE muster = 'aufnahme'")->execute([json_encode($vsD, JSON_UNESCAPED_UNICODE)]);
check(str_contains(ort(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen', 'mitarbeiter', $post(['aktion' => 'vorsorge-nein', 'id' => (string)$vsId]))), 'ok=vorsorge-nein') && !str_contains(aufruf($dir, '/fragebogen/vorlagen', 'vorlagen'), 'vorsorge-ergaenzen'), '„Nicht nötig“: kein Angebot mehr');
$vsE = str_repeat('V', 22);
db($dir)->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, nummer, schluessel, geheim, status, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert) VALUES (?, 0, 'Aufnahme', ?, 'Frieda Neuling', '1960-05-04', '', '', '', 'ausgefuellt', 0, ?, 'anna', ?, ?, 1, 0)")
    ->execute([$vsE, json_encode(['titel' => 'Aufnahme', 'bausteine' => \PraxisherzFragebogen\Vorsorge::fragen()]), time(), time(), $fk->verschluesseln((string)json_encode(['antworten' => ['darmberat' => 1]]), 'antworten')]);
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $vsE, 'einladen,lesen');
check(str_contains($o, 'Für die Abrechnung prüfen') && !str_contains($o, 'data-fb-patientwahl'), 'ohne Auswertung nur der Kasten: ' . substr($o, 0, 0));
check(str_contains(ort(aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', $post(['aktion' => 'patient-waehlen', 'id' => $vsE, 'nummer' => '99999']))), 'fehler=') && !str_contains(ort(aufruf($dir, '/fragebogen/', 'einladen', 'mitarbeiter', $post(['aktion' => 'patient-waehlen', 'id' => $vsE, 'nummer' => '99999']))), 'ok='), 'Patient nur aus dem Verzeichnis und nur mit Recht');

// Dokumente vom Patienten: nur mit „lesen“, jedes für sich, am gezeigten Bogen
$dE = str_repeat('D', 22); $dA = array_map(static fn(string $z): string => str_repeat($z, 22), ['a', 'b', 'c']);
db($dir)->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, nummer, schluessel, geheim, status, ablauf, erstellt, erstellt_von, ausgefuellt, antworten, geb_ok, geaendert) VALUES (?, 0, 'Reise', ?, 'Frieda Neuling', '1960-05-04', '99', '', '', 'ausgefuellt', 0, ?, 'anna', ?, ?, 1, 0)")
    ->execute([$dE, json_encode(['titel' => 'Reise', 'bausteine' => [['id' => 'u', 'typ' => 'dokumente', 'frage' => 'Unterlagen', 'namen' => ['Impfpass']]]]), time(), time(),
        $fk->verschluesseln((string)json_encode(['antworten' => ['u' => ['dok' => [['name' => 'Impfpass', 'seiten' => 2, 'pdf' => false]]]]]), 'antworten')]);
@mkdir("$dir/daten/anlagen", 0700);
foreach ([['neu', 'Impf<b>pass', ''], ['neu', 'Befund', ''], ['fehlt', 'Arztbrief', 'kennwort']] as $i => [$st, $nm, $gr]) db($dir)->prepare("INSERT INTO anlagen (id, einladung, quelle, stand, pdf, seiten, groesse, grund, daten, erstellt) VALUES (?, ?, ?, ?, 0, 2, 9, ?, ?, ?)")
    ->execute([$dA[$i], $dE, $dE, $st, $gr, $fk->verschluesseln((string)json_encode(['name' => $nm]), 'antworten'), time()]);
foreach ([0, 1] as $i) file_put_contents("$dir/daten/anlagen/{$dA[$i]}.pdf.enc", $fk->verschluesseln("%PDF-Probe $i", 'antworten'));
$dP = static fn(array $d, string $rechte = 'lesen'): string => urldecode(ort(aufruf($dir, '/fragebogen/', $rechte, 'mitarbeiter', $post($d + ['id' => $dE]))));
$dSt = static fn(int $i): string => (string)db($dir)->query("SELECT stand FROM anlagen WHERE id = '{$dA[$i]}'")->fetchColumn();
$o = aufruf($dir, '/fragebogen/?reiter=ausgefuellt&id=' . $dE, 'lesen');
check(substr_count($o, 'data-fb-dok>') === 3 && str_contains($o, 'Impf&lt;b&gt;pass') && !str_contains($o, 'Impf<b>pass') && str_contains($o, 'mit einem Kennwort geschützt') && str_contains($o, 'kein Virenschutz eingerichtet') && !str_contains($o, ' style="'), 'Abschnitt Dokumente');
check(substr_count($o, 'class="primary') === 1, 'ein grüner Hauptknopf: der Fragebogen selbst, ' . substr_count($o, 'class="primary'));
$o = aufruf($dir, '/fragebogen/anlage/' . $dA[0], 'lesen');
check(str_contains($o, '#CODE=200') && str_contains($o, '%PDF-Probe 0'), 'ansehen');
check(str_contains(aufruf($dir, '/fragebogen/anlage/' . $dA[0], 'einladen'), '#CODE=403') && str_contains(aufruf($dir, '/fragebogen/anlage/' . $dA[2], 'lesen'), '#CODE=404') && str_contains(aufruf($dir, '/fragebogen/anlage/' . str_repeat('x', 22), 'lesen'), '#CODE=404'), 'Recht, ohne Datei, unbekannt');
check(str_contains(aufruf($dir, '/fragebogen/', 'lesen', 'mitarbeiter', ['aktion' => 'anlage-verwerfen', 'id' => $dE, 'anlage' => $dA[1]]), '#CODE=403') && !str_contains($dP(['aktion' => 'anlage-verwerfen', 'anlage' => $dA[1]], 'einladen'), 'ok=') && $dSt(1) === 'neu', 'nur mit CSRF und Recht');
check(str_contains($dP(['aktion' => 'anlage-verwerfen', 'anlage' => $dA[1], 'id' => $vsE]), 'gibt es hier nicht') && $dSt(1) === 'neu', 'nur am eigenen Bogen');
check(str_contains($dP(['aktion' => 'anlage-name', 'anlage' => $dA[0], 'name' => 'Impfpass']), 'ok=anlage-name') && str_contains($dP(['aktion' => 'anlage-ablegen', 'anlage' => $dA[0], 'name' => 'Impf<b>pass']), 'inzwischen geändert'), 'umbenannt; abgelegt wird nur, was zu sehen war');
check(str_contains($dP(['aktion' => 'anlage-ablegen', 'anlage' => $dA[0], 'name' => 'Impfpass']), 'fehler=') && $dSt(0) === 'neu', 'ohne Verbindung zu T2med bleibt es stehen');
check(str_ends_with($dP(['aktion' => 'anlage-verwerfen', 'anlage' => $dA[1]]), 'ok=anlage-verworfen#dokumente') && $dSt(1) === 'verworfen' && !is_file("$dir/daten/anlagen/{$dA[1]}.pdf.enc") && str_contains($dP(['aktion' => 'anlage-verwerfen', 'anlage' => $dA[1]]), 'schon abgelegt oder verworfen'), 'verworfen, zweiter Klick ohne Folgen');
check(str_contains($dP(['aktion' => 'anlage-verwerfen', 'anlage' => $dA[2]]), 'ok=') && $dSt(2) === 'verworfen', '„Erledigt“');
db($dir)->exec("DELETE FROM einladungen WHERE id = '$dE'");

echo "Fragebogen-Seiten: alle Tests bestanden\n";
