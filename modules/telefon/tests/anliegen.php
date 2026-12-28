<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Bearbeitung eines Anliegens (nur Handlungen von Menschen), KI-Text ändern ohne stilles Überschreiben, Anliegen selbst aufschreiben,
// Rückfragen an Ärzte mit Kurzantworten, Vertretung und Abwesenden, wann eine Zusammenfassung lohnt. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Akte, Anlage, Ansicht, Rueckfragen, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-anl-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'personal', 'tasks'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks";
Rueckfragen::$austausch = "$dir/personal";
$liste = [['l' => 'anna', 'n' => 'Anna Beispiel', 'r' => ['vorgaenge']], ['l' => 'carla', 'n' => 'Carla Muster', 'r' => ['vorgaenge']],
    ['l' => 'dra', 'n' => 'Dr. Erika Beispiel', 'r' => ['ruecksprache']], ['l' => 'drb', 'n' => 'Dr. Tom Muster', 'r' => ['ruecksprache']]];
$als = static fn(string $login): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => $login, 'PRAXISHERZ_NAME' => rawurlencode(array_column($liste, 'n', 'l')[$login]), 'PRAXISHERZ_ROLLE' => 'benutzer',
    'PRAXISHERZ_CSRF' => str_repeat('c', 32), 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($liste))], "$dir/verbindungen", "$dir/schluessel");
[$anna, $carla, $dra, $drb] = array_map($als, ['anna', 'carla', 'dra', 'drb']);
$personen = $anna->personen();
$fehlt = static function (array $logins) use ($dir): void {
    file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => date('Y-m-d'), 'bis' => date('Y-m-d', time() + 86400 * 5), 'tage' => [Wiedervorlage::heute() => $logins]]));
};

// ---- Selbst aufschreiben ----
Vorgaenge::schluesselSicherstellen($anna);
wirft(fn() => Vorgaenge::anlegen($anna, ['art' => 'unfug', 'text' => 'x', 'name' => 'Max Mustermann']), 'unbekannte Art');
wirft(fn() => Vorgaenge::anlegen($anna, ['art' => 'rezept', 'text' => '', 'name' => '']), 'ganz leer');
$a = Vorgaenge::anlegen($anna, ['art' => 'rezept', 'text' => 'Ramipril 5 mg, holt es morgen ab', 'name' => 'Max Mustermann', 'telefon' => '030 123456', 'dringend' => '1']);
check(Vorgaenge::herkunft($a) === 'hand' && count(glob("$dir/daten/kienzlefon/vorgaenge/$a.json.enc")) === 1 && !str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.json.enc"), 'Ramipril'), 'aufgeschrieben und verschlüsselt: ' . $a);
$v = Vorgaenge::eins($anna, $a);
check($v['typ'] === 'rezeptbestellung' && $v['stand']['dringend'] && $v['daten']['telefon'] === '030 123456' && !Vorgaenge::lohntZusammenfassung($v) && !Vorgaenge::dringlichkeitPruefen($v), 'Rezept, dringend, keine KI');
check(array_column(Vorgaenge::bearbeitung($v), 'text') === ['hat das Anliegen aufgeschrieben'] && Vorgaenge::anzahl()['neu'] === 1, 'steht in der Bearbeitung und unter „Neu“');

// ---- Bearbeitung: nur Menschen, neueste zuerst ----
Vorgaenge::kommentieren($anna, $a, 'Zusammenfassung der KI', 'ki', 'KI');
Vorgaenge::kommentieren($anna, $a, 'nicht dringend', 'kidring', 'KI');
Vorgaenge::uebernehmen($carla, $a);
Vorgaenge::uebernehmen($carla, $a);
Vorgaenge::kommentieren($carla, $a, 'Liegt am Empfang');
$v = Vorgaenge::eins($anna, $a);
check(array_map(fn($x) => $x['name'] . '|' . $x['text'], Vorgaenge::bearbeitung($v)) === ['Carla Muster|Liegt am Empfang', 'Carla Muster|hat übernommen', 'Anna Beispiel|hat das Anliegen aufgeschrieben'],
    'neueste zuerst, nichts von der KI, nichts doppelt: ' . json_encode(array_column(Vorgaenge::bearbeitung($v), 'text'), JSON_UNESCAPED_UNICODE));
for ($i = 1; $i <= 4; $i++) Vorgaenge::kommentieren($carla, $a, "Notiz $i");
$html = Ansicht::start([Vorgaenge::eins($anna, $a)], 'bearbeitung', ['neu' => 0, 'bearbeitung' => 1], Vorgaenge::eins($anna, $a), ['csrf' => 'tok', 'ich' => 'anna'], null, null);
preg_match('#<section class="tf-bearbeitung".*?</section>#s', $html, $m);
check(substr_count(strstr($m[0], '<details', true), '<li') === Ansicht::BEARBEITUNG && str_contains($m[0], 'Ältere anzeigen (2)') && !str_contains($m[0], 'Zusammenfassung der KI') && str_contains($m[0], 'Kommentar schreiben'), 'fünf offen, zwei unter „Ältere anzeigen“, Kommentarfeld');
check(str_contains($html, '<summary>Alle Schritte</summary>') && str_contains($html, 'KI hat auf Dringlichkeit geprüft'), 'technische Schritte nur unter „Mehr“');

// ---- KI-Text ändern ----
$stand = Vorgaenge::textStand('Zusammenfassung der KI');
$r = Vorgaenge::kiTextSetzen($anna, $a, 'ki', "Ramipril 5 mg N3", $stand);
check(!$r['konflikt'] && $r['geaendert'] && $r['von'] === 'Anna Beispiel' && str_contains(Akte::bausteine(Vorgaenge::eins($anna, $a))['ki'], 'Ramipril 5 mg N3'), 'geändert, geht in den Akteneintrag');
$r2 = Vorgaenge::kiTextSetzen($carla, $a, 'ki', 'anders', $stand);
check($r2['konflikt'] && $r2['text'] === 'Ramipril 5 mg N3' && $r2['von'] === 'Anna Beispiel' && Akte::kiKommentar(Vorgaenge::eins($anna, $a), 'ki')['text'] === 'Ramipril 5 mg N3', 'gleichzeitige Änderung überschreibt nicht still');
wirft(fn() => Vorgaenge::kiTextSetzen($anna, $a, 'ki', '  ', $r['stand']), 'leerer Text', 'leer');
wirft(fn() => Vorgaenge::kiTextSetzen($anna, $a, 'kitext:../x.wav', 'x', $r['stand']), 'fremder Name', 'Unbekannter Text');
$r3 = Vorgaenge::kiTextSetzen($carla, $a, 'ki', null, $r['stand']);
check($r3['text'] === 'Zusammenfassung der KI' && !$r3['geaendert'], 'KI-Text wiederhergestellt');
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.kommentare"), 'Ramipril'), 'Texte nur verschlüsselt');
// Dieselbe Änderung über die Adresse der Seite (wie app.js)
$web = static function (array $ein, string $marke, string $rechte = 'vorgaenge') use ($dir, $liste): string {
    $server = ['REQUEST_URI' => '/telefon/vorgaenge/ki-text', 'REQUEST_METHOD' => 'POST', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_RECHTE' => $rechte,
        'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'HTTP_X_PRAXISHERZ_CSRF' => $marke, 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($liste))];
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . ';'
        . ' $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . ');'
        . ' register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PATH' => (string)getenv('PATH')]);
    fwrite($pipes[0], (string)json_encode($ein));
    fclose($pipes[0]);
    $aus = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    proc_close($p);
    check($err === '', 'PHP-Meldung: ' . $err);
    return $aus;
};
$ein = ['id' => $a, 'was' => 'ki', 'stand' => $r3['stand'], 'text' => 'Neu <b>'];
check(str_contains($web($ein, 'falsch'), '#CODE=403') && str_contains($web($ein, str_repeat('a', 32), 'ruecksprache'), '#CODE=403'), 'nur mit Marke und Recht');
$o = $web($ein, str_repeat('a', 32));
check(str_contains($o, '#CODE=200') && str_contains((string)json_decode((string)strstr($o, "\n#CODE", true), true)['html'], 'Neu &lt;b&gt;'), 'gespeichert, Anzeige maskiert: ' . $o);
check(str_contains($web($ein, str_repeat('a', 32)), '#CODE=409'), 'veralteter Stand: Rückfrage');

// ---- Rückfragen an Ärzte ----
check(Rueckfragen::kurz() === Rueckfragen::KURZ && Rueckfragen::KURZ[0] === 'Ja, bitte ausstellen', 'Vorgaben');
Rueckfragen::kurzSpeichern("Ja\n\nNein \nJa");
check(Rueckfragen::kurz() === ['Ja', 'Nein'], 'eigene Kurzantworten');
wirft(fn() => Rueckfragen::kurzSpeichern(str_repeat('x', Rueckfragen::KURZ_LANG + 1)), 'zu lang', 'höchstens');
wirft(fn() => Rueckfragen::kurzSpeichern(implode("\n", range(1, Rueckfragen::KURZ_MAX + 1))), 'zu viele', 'Höchstens');
Rueckfragen::kurzSpeichern('');
check(Rueckfragen::kurz() === Rueckfragen::KURZ, 'leer = Vorgabe');
Vorgaenge::ruecksprache($carla, $a, 'dra', $personen, 'Darf ich verlängern?');
check(Rueckfragen::sieht('dra', 'dra') && !Rueckfragen::sieht('drb', 'dra') && Vorgaenge::meine('dra')['ruecksprache'] === 1 && Vorgaenge::meine('drb')['ruecksprache'] === 0, 'Arzt da: nur er');
$fehlt(['dra']);
check(Rueckfragen::sieht('drb', 'dra') && Vorgaenge::meine('drb')['ruecksprache'] === 1, 'Arzt fehlt, keine Vertretung: alle');
// Der Plan kommt mit der Personenliste der Basis (Einrichtung → Benutzer und Gruppen → Vertretung)
$mitPlan = fn(string $v): array => array_map(fn($p) => ['vertretung' => $p['login'] === 'dra' ? $v : ''] + $p, $personen);
Rueckfragen::personen($mitPlan('anna'));
check(Rueckfragen::plan() === [] && Rueckfragen::sieht('drb', 'dra'), 'Vertretung ohne das Recht für Rückfragen zählt nicht: alle sehen die Frage');
Rueckfragen::personen($mitPlan('dra'));
check(Rueckfragen::plan() === [], 'sich selbst zählt nicht');
Rueckfragen::personen(array_map(fn($p) => array_diff_key($p, ['vertretung' => 1]), $personen));
check(Rueckfragen::plan() === [], 'ältere Basis ohne das Feld: kein Plan');
Rueckfragen::personen($mitPlan('drb'));
check(Rueckfragen::vertretung('dra') === 'drb', 'Vertretung');
$v = Vorgaenge::eins($drb, $a);
$html = Ansicht::start([$v], 'ruecksprache', ['ruecksprache' => 1], $v, ['csrf' => 'tok', 'ich' => 'drb', 'nur_ruecksprache' => true, 'kurz' => Rueckfragen::kurz(), 'abwesend' => Rueckfragen::abwesend(), 'aerzte' => Vorgaenge::aerzte($personen)], null, null);
check(str_contains($html, 'Fehlt heute – Sie vertreten.') && substr_count($html, 'name="kurz"') === 3 && str_contains($html, 'Ich rufe selbst an') && !str_contains($html, 'Urlaub') && !str_contains($html, 'neu=1'), 'Vertretung sieht Frage und Kurzantworten, nie den Grund');
wirft(fn() => Vorgaenge::zurueckschicken($drb, $a, '  '), 'leere Antwort');
$fehlt([]);
Vorgaenge::zurueckschicken($dra, $a, 'Ja, bitte ausstellen');
check(Vorgaenge::stand($a)['status'] === 'bearbeitung' && Vorgaenge::reiter(Vorgaenge::stand($a)) === 'bearbeitung' && Vorgaenge::meine('carla')['antworten'] === 1, 'Antwort bei der Fragenden');
Vorgaenge::antwortZurueck($dra, $a);
check(Vorgaenge::stand($a)['status'] === 'ruecksprache' && Vorgaenge::stand($a)['rs']['an'] === 'dra' && Vorgaenge::meine('carla')['antworten'] === 0, 'Antwort zurückgenommen');
Vorgaenge::zurueckschicken($dra, $a, 'Nein, erst Termin');
wirft(fn() => Vorgaenge::antwortZurueck($drb, $a), 'fremde Antwort');

// ---- Die Fragende fehlt oder öffnet die Antwort nicht ----
$fehlt(['carla']);
check(Vorgaenge::reiter(Vorgaenge::stand($a)) === 'neu' && Vorgaenge::anzahl()['neu'] === 1 && count(Vorgaenge::liste($anna, 'neu')) === 1 && Vorgaenge::liste($anna, 'bearbeitung') === [], 'Fragende fehlt: Antwort steht für alle unter „Neu“');
$fehlt([]);
$st = Vorgaenge::stand($a);
$paket = ['format' => 1, 'woche' => ['sprech' => ['mo' => ['08:00-12:00'], 'di' => ['08:00-09:00'], 'mi' => ['08:00-12:00']]], 'ereignisse' => []];
$ts = static fn(string $t): int => (new DateTimeImmutable($t, new DateTimeZone('Europe/Berlin')))->getTimestamp();
check(Rueckfragen::sprechMinuten($ts('2026-12-21 11:30'), $ts('2026-12-22 10:00'), $paket) === 90 && Rueckfragen::sprechMinuten($ts('2026-12-21 11:30'), $ts('2026-12-23 08:30'), $paket) === 120, 'gezählt wird nur Sprechzeit');
Wiedervorlage::$paket = $paket;
$st['antwort']['zeit'] = $ts('2026-12-21 11:30');
check(!Rueckfragen::fuerAlle($st, $ts('2026-12-23 08:29')) && Rueckfragen::fuerAlle($st, $ts('2026-12-23 08:30')) && !Rueckfragen::fuerAlle(['antwort' => ['gesehen' => true] + $st['antwort']] + $st, $ts('2026-12-23 12:00')), 'zwei Stunden Sprechzeit ungeöffnet: für alle; gesehen: nicht');

// ---- „Carla fehlt heute“: alles übernehmen ----
Vorgaenge::antwortGesehen('carla', $a);
$b = Vorgaenge::anlegen($carla, ['art' => 'rueckruf', 'text' => 'Frage zum Befund', 'name' => 'Erika Beispiel']);
Vorgaenge::uebernehmen($carla, $b);
check(Vorgaenge::verwaist('anna') === [], 'Carla ist da');
$fehlt(['carla']);
check(Vorgaenge::verwaist('anna') === ['carla' => ['name' => 'Carla Muster', 'n' => 2]] && Vorgaenge::verwaist('carla') === [], 'zwei angefangene Anliegen: ' . json_encode(Vorgaenge::verwaist('anna')));
check(Vorgaenge::alleUebernehmen($anna, 'carla') === 2 && Vorgaenge::stand($b)['bearbeiter'] === 'anna' && Vorgaenge::verwaist('anna') === [], 'übernommen');
$fehlt([]);
wirft(fn() => Vorgaenge::alleUebernehmen($carla, 'anna'), 'nur bei Abwesenden');

// ---- Tabelle und Zusammenfassung ----
check(Vorgaenge::medikamente("Ramipril – 5 mg N3\nMetformin – 1000 mg, 100 Stück\nSalbe") === [['name' => 'Ramipril', 'staerke' => '5 mg', 'packung' => 'N3'], ['name' => 'Metformin', 'staerke' => '1000 mg', 'packung' => '100 Stück'], ['name' => 'Salbe', 'staerke' => '', 'packung' => '']],
    'Medikament, Stärke, Packung: ' . json_encode(Vorgaenge::medikamente("Ramipril – 5 mg N3\nMetformin – 1000 mg, 100 Stück\nSalbe"), JSON_UNESCAPED_UNICODE));
$x = static fn(string $id, string $typ, array $d): array => ['id' => $id, 'typ' => $typ, 'daten' => $d, 'kommentare' => []];
$lang = str_repeat('Ich habe seit einer Woche Beschwerden und weiß nicht weiter. ', 6);
check(!Vorgaenge::lohntZusammenfassung($x('20261221_080000_web-0a', 'rezeptbestellung', ['quelle' => 'homepage', 'medikamente' => $lang])) && !Vorgaenge::lohntZusammenfassung($x('20261221_080000_web-0a', 'ueb_req', ['quelle' => 'homepage', 'fachrichtung' => 'Kardiologie', 'grund' => $lang])),
    'Homepage-Rezept und -Überweisung nie');
check(Vorgaenge::lohntZusammenfassung($x('20261221_080000_web-0a', 'sonstiges', ['quelle' => 'homepage', 'anliegen' => $lang])) && Vorgaenge::lohntZusammenfassung($x('20261221_080000_mail-0a', 'email', ['quelle' => 'email', 'anliegen' => $lang])), 'viel Text: ja');
check(!Vorgaenge::lohntZusammenfassung($x('20261221_080000_mail-0a', 'email', ['quelle' => 'email', 'anliegen' => 'Bitte rufen Sie mich zurück. Danke.'])) && !Vorgaenge::lohntZusammenfassung($x('20261221_080000_000001', 'sonstiges', ['anliegen' => 'Ich brauche ein Rezept.'])), 'ein, zwei Sätze: nein');
check(Vorgaenge::dringlichkeitPruefen($x('20261221_080000_mail-0a', 'email', ['quelle' => 'email', 'anliegen' => 'Starke Brustschmerzen!'])), 'Dringlichkeit weiter auch bei kurzen Texten');
// ---- Liste: kurze Marken, der Patientenname behält seinen Platz ----
check(Ansicht::kurzname('Dr. med. Erika Beispiel') === 'Dr. Beispiel' && Ansicht::kurzname('Prof. Dr. med. Tom Muster') === 'Prof. Dr. Muster' && Ansicht::kurzname('Erika Beispiel') === 'Erika Beispiel' && Ansicht::kurzname('Dr. Muster') === 'Dr. Muster', 'Kurzname');
$fehlt([]);
$l = Vorgaenge::anlegen($anna, ['art' => 'rezept', 'text' => 'Ramipril', 'name' => 'Max Mustermann', 'telefon' => '030123456', 'dringend' => '1']);
Vorgaenge::ruecksprache($anna, $l, 'dra', [['login' => 'dra', 'name' => 'Dr. med. Erika Beispiel', 'rechte' => ['ruecksprache']]], 'Geht das?');
$zeile = static function (string $ich, bool $nur = false) use ($anna, $l): string {
    $v = Vorgaenge::eins($anna, $l);
    $h = Ansicht::start([$v], 'ruecksprache', [], $v, ['csrf' => 'tok', 'ich' => $ich, 'nur_ruecksprache' => $nur, 'waehlen' => true], null, null);
    return preg_match('#<a class="vg-zeile .*?</a>#s', $h, $m) ? $m[0] : '';
};
check(str_contains($zeile('anna'), ' · bei Dr. Beispiel') && str_contains($zeile('anna'), '<span class="tag err">dringend</span>') && !str_contains($zeile('dra', true), 'bei Dr.'), 'Kurzname in der zweiten Zeile, beim Gefragten gar nicht');
Vorgaenge::dringend($l, false);
check(str_contains($zeile('dra'), '>für Sie</span>') && !str_contains($zeile('dra', true), 'class="tag') && !str_contains($zeile('anna'), 'class="tag'), '„für Sie“');
Vorgaenge::dringend($l, true);
Vorgaenge::zurueckschicken($dra, $l, 'Ja');
check(str_contains($zeile('anna'), 'vg-zeile rot') && str_contains($zeile('anna'), '>Antwort</span>'), 'dringend mit Antwort: roter Rand, Marke „Antwort“');
$fehlt(['anna']);
check(str_contains($zeile('carla'), 'vg-zeile rot') && str_contains($zeile('carla'), '>Antwort vom Arzt</span>'), 'fehlt die Fragende: „Antwort vom Arzt“ auch bei dringend');
// vergeblich angerufen: Zurückrufen ist der grüne Hauptschritt
Vorgaenge::anrufDazu($l, ['aa' => time()]);
$v = Vorgaenge::eins($anna, $l);
$h = Ansicht::start([$v], 'neu', [], $v, ['csrf' => 'tok', 'ich' => 'carla', 'waehlen' => true], null, null);
check(preg_match('#<button class="primary mit-icon" type="submit" title="030123456 anrufen">#', $h) === 1 && preg_match('#<button class="secondary mit-icon" type="submit">[^E]*<svg.*?</svg>Erledigt#s', $h) === 1, 'Hat zusätzlich angerufen: Zurückrufen in Grün');

echo "anliegen.php: alles in Ordnung\n";
