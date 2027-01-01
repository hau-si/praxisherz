<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul signatur: Datenbank, Vorlagen, Platzhalter, Vorgänge, Aufbewahrung, Ansicht. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzSignatur\{Ansicht, Bausteine, Fhir, Pad, Seite, Speicher, Start};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } fwrite(STDERR, "FEHLER: $msg\n"); exit(1); }

$dir = sys_get_temp_dir() . '/sg-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir;
register_shutdown_function(function () use ($dir) { Speicher::zuruecksetzen(); foreach (array_merge(glob("$dir/unterschriften/*") ?: [], glob("$dir/*") ?: []) as $f) @unlink($f); @rmdir("$dir/unterschriften"); @rmdir($dir); });

// Erster Start: sechs Mustervorlagen (vier für Patienten – darunter „Versand und Einwilligung“ mit Bausteinen –, eine für Team und Praktikum, eine für Auskunft an Angehörige), Schemaversion gesetzt
$vl = Seite::vorlagen();
check(count($vl) === 7 && count(array_unique(array_column($vl, 'art'))) === 5 && in_array('Versand und Einwilligung (Muster)', array_column($vl, 'titel'), true), 'sieben Mustervorlagen erwartet');
check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION, 'Schemaversion');
check(count(Seite::vorlagen()) === 7, 'Muster dürfen nicht doppelt angelegt werden');
check(Seite::ueberblick()[2]['state'] === 'open', 'Überblick: Mustertexte offen');

// Platzhalter
Seite::pruefePlatzhalter('Name {{patient}} am {{ datum }}');
wirft(fn() => Seite::pruefePlatzhalter('Hallo {{nix}}'), 'unbekannter Platzhalter');
wirft(fn() => Seite::pruefePlatzhalter('Hallo {{patient'), 'offene Klammer');
wirft(fn() => Seite::pruefePlatzhalter('Hallo patient}}'), 'schließende Klammer ohne Anfang');
check(Seite::einsetzen('A {{patient}} B {{betrag}}', ['patient' => 'Max Mustermann', 'betrag' => '']) === 'A Max Mustermann B …', 'Einsetzen mit Lücke');
check(Seite::einsetzen('{{patient}}', ['patient' => '{{datum}}']) === '{{datum}}', 'eingesetzter Wert wird nicht erneut ersetzt');

// Eingabeprüfung
wirft(fn() => Seite::zeile("A\x1bB", 'Name', 10), 'Steuerzeichen');
wirft(fn() => Seite::zeile(str_repeat('a', 11), 'Name', 10), 'zu lang');
wirft(fn() => Seite::zeile('  ', 'Name', 10), 'Pflichtfeld leer');
check(Seite::zeile('', 'Name', 10, false) === '', 'optional leer');
wirft(fn() => Seite::text("A\x00B", 'Text'), 'NUL im Text');
check(Seite::text("A\r\nB\tC", 'Text') === "A\nB\tC", 'Zeilenumbruch vereinheitlicht');

// Vorlage anlegen, ändern, löschen
$id = Seite::vorlageSpeichern(['id' => 0, 'art' => 'sonstige', 'titel' => 'Test', 'text' => 'Hallo {{patient}}', 'aktiv' => '1']);
check($id > 0 && (int)Seite::vorlage($id)['muster'] === 0, 'neue Vorlage ist kein Muster');
wirft(fn() => Seite::vorlageSpeichern(['id' => 0, 'art' => 'unbekannt', 'titel' => 'X', 'text' => 'Y']), 'unbekannte Art');
wirft(fn() => Seite::vorlageSpeichern(['id' => 0, 'art' => 'igel', 'titel' => 'X', 'text' => '{{nix}}']), 'unbekannter Platzhalter beim Speichern');
wirft(fn() => Seite::vorlageSpeichern(['id' => 9999, 'art' => 'igel', 'titel' => 'X', 'text' => 'Y']), 'unbekannte Vorlage ändern');
$muster = Seite::vorlagen()[0];
Seite::vorlageSpeichern(['id' => $muster['id'], 'art' => $muster['art'], 'titel' => $muster['titel'], 'text' => $muster['text'], 'aktiv' => '1']);
check((int)Seite::vorlage((int)$muster['id'])['muster'] === 0, 'bearbeitete Mustervorlage gilt als geprüft');

// Vorgang: Text wird fest eingesetzt
$praxis = ['name' => 'Praxis Dr. med. Erika Beispiel'];
$t0 = 1767225600; // fester Zeitpunkt
Speicher::tokenMerken('kontext-abc', 'tok', $t0 + 4 * 3600, ['id' => 'p9', 'name' => 'Max Mustermann', 'geburtsdatum' => '1980-04-12']);
$vid = Seite::vorgangAnlegen(['vorlage_id' => $id, 'patient' => 'Max Mustermann', 'leistung' => 'Ultraschall', 'betrag' => '45,5', 'druck_nachher' => '1'], 'empfang', $praxis, 'kontext-abc', $t0);
$v = Seite::vorgang($vid);
check($v['status'] === 'wartet' && $v['text'] === 'Hallo Max Mustermann' && (int)$v['druck_nachher'] === 1 && (int)$v['druck_vorher'] === 0, 'Vorgang angelegt');
// Hinweise für Seitenleiste und Startseite der Basis: nur Zahlen, kein Patientenname
$hin = Seite::hinweise('/signatur');
check($hin === [['titel' => '1 Unterschrift offen', 'text' => 'Warten auf das Pad', 'marke' => 'wartet', 'stufe' => 'warn', 'zahl' => 1, 'link' => '/signatur/']] && !str_contains(json_encode($hin), 'Mustermann'), 'Hinweis „Unterschrift offen“: ' . json_encode($hin));
\PraxisherzSignatur\Speicher::pdo()->exec("UPDATE vorgaenge SET status='fehler' WHERE id=" . (int)$vid);
$hin = Seite::hinweise('/signatur');
check(count($hin) === 1 && $hin[0]['stufe'] === 'err' && $hin[0]['zahl'] === 1 && $hin[0]['link'] === '/signatur/vorgaenge', 'Hinweis „Vorgang mit Fehler“: ' . json_encode($hin));
\PraxisherzSignatur\Speicher::pdo()->exec("UPDATE vorgaenge SET status='wartet' WHERE id=" . (int)$vid);
check(str_contains((string)file_get_contents(dirname(__DIR__) . '/public/index.php'), "\$darfVorgang ? Seite::hinweise(sg_basis()) : []"), 'Adresse /signatur/hinweise nur mit dem Recht „vorgaenge“');
check((int)$v['kontext_bis'] === $t0 + 4 * 3600 && Seite::kontextGueltig($v, $t0 + 3600) && !Seite::kontextGueltig($v, $t0 + 5 * 3600), 'Kontext gilt 4 Stunden');
Seite::vorlageSpeichern(['id' => $id, 'art' => 'sonstige', 'titel' => 'Test', 'text' => 'Geändert', 'aktiv' => '1']);
check(Seite::vorgang($vid)['text'] === 'Hallo Max Mustermann', 'Vorgangstext bleibt nach Vorlagenänderung');
$igelVorlage = array_values(array_filter(Seite::vorlagen(), fn($x) => $x['art'] === 'igel'))[0];
$igel = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => (int)$igelVorlage['id'], 'patient' => 'Erika Beispiel', 'leistung' => 'Test', 'betrag' => '45,5'], 'empfang', $praxis, '', $t0));
check(str_contains($igel['text'], '45,50') && str_contains($igel['text'], 'Praxis Dr. med. Erika Beispiel') && str_contains($igel['text'], '01.01.2026'), 'Betrag, Praxis und Datum eingesetzt');
check($igel['kontext'] === '' && (int)$igel['kontext_bis'] === 0 && !Seite::kontextGueltig($igel), 'ohne Kontext keine Frist');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $id, 'patient' => '', 'leistung' => ''], 'x', $praxis), 'Patient fehlt');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $id, 'patient' => 'A', 'betrag' => 'abc'], 'x', $praxis), 'Betrag ungültig');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => 9999, 'patient' => 'A'], 'x', $praxis), 'Vorlage unbekannt');
Seite::vorlageSpeichern(['id' => $id, 'art' => 'sonstige', 'titel' => 'Test', 'text' => 'Geändert']); // abgeschaltet
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $id, 'patient' => 'A'], 'x', $praxis), 'abgeschaltete Vorlage');

// Abbrechen und Aufbewahrung
Seite::abbrechen($vid);
check(Seite::vorgang($vid)['status'] === 'abgebrochen', 'abgebrochen');
wirft(fn() => Seite::abbrechen($vid), 'zweites Abbrechen');
wirft(fn() => Seite::abbrechen(9999), 'unbekannter Vorgang');
check(count(Seite::vorgaenge(true)) === 1, 'offene Vorgänge ohne abgebrochene');
check(Seite::aufraeumen($t0 + 10 * 86400) === 0, 'nach 10 Tagen noch aufbewahrt');
check(Seite::aufraeumen($t0 + 31 * 86400) === 1 && Seite::vorgang($vid) === null, 'abgebrochene Vorgänge nach 30 Tagen entfernt');
check(Seite::vorgang((int)$igel['id']) !== null, 'wartende Vorgänge werden nie aufgeräumt');

// Vorlage löschen löst den Verweis, der Vorgang bleibt
$vorl = (int)Seite::vorgang((int)$igel['id'])['vorlage_id'];
wirft(fn() => Seite::vorlageLoeschen($vorl), 'fester IGeL-Vertrag nicht löschbar');
\PraxisherzSignatur\Speicher::pdo()->exec("UPDATE vorlagen SET art='sonstige' WHERE id=" . $vorl);
Seite::vorlageLoeschen($vorl);
check(Seite::vorlage($vorl) === null && Seite::vorgang((int)$igel['id'])['vorlage_id'] === null, 'Vorlage gelöscht, Vorgang bleibt');

// Ansicht: alles maskiert, Rechte steuern die Bereiche
Seite::vorlageSpeichern(['id' => 0, 'art' => 'igel', 'titel' => '<b>Titel</b>', 'text' => 'Text', 'aktiv' => '1']);
$aktiv = Seite::vorlagen(true);
$xss = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => (int)$aktiv[0]['id'], 'patient' => '<script>x</script>'], 'x', $praxis));
$liste = Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, 'Gespeichert.', null);
$einst = Ansicht::seite('/editor', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null);
$start = Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null, null, null, [], Seite::aktuellerVorgang());
check(!str_contains($liste, '<script>x') && str_contains($liste, '&lt;script&gt;x') && !str_contains($einst, '<b>Titel</b>') && str_contains($einst, '&lt;b&gt;Titel'), 'Ausgabe maskiert');
check(str_contains($start, 'name="praxisherz-csrf" value="tok"') && str_contains($start, 'Dokument wählen') && str_contains($start, 'us-links') && str_contains($start, 'name="vorlage_id"') && str_contains($start, 'class="patient-karte us-gewaehlt us-wartet"') && str_contains($start, 'id="n-zur-kasse"') && str_contains($einst, 'id="ed-daten"'), 'Start und Einstellungen');
check(preg_match('~</header><div class="pk-platz"><div id="n-phwahl".*<section class="patient-karte us-gewaehlt us-wartet".*</section></div>.*<div class="us-grid"><aside~s', $start) === 1, 'Patientenkarte über die ganze Breite vor Liste und Arbeitsfläche');
check(str_contains($liste, 'id="vg-suche"') && str_contains($liste, 'data-suche="') && str_contains($liste, 'id="vg-art"'), 'Liste mit Suche und Filtern');
check(!str_contains($start, 'id="vorlagen"') && !str_contains($liste, 'id="vorlagen"'), 'Vorlagen nur unter Einstellungen');
$nurVorgang = Ansicht::seite('/', 'tok', [], [], true, false, null, null);
check(str_contains($nurVorgang, 'Es gibt noch keine eingeschaltete Vorlage. Bitte den Admin fragen.') && !str_contains($nurVorgang, 'Vorlage anlegen</a>'), 'ohne aktive Vorlage Hinweis');
check(str_contains(Ansicht::seite('/', 'tok', [], [], true, true, null, null), '<a class="button primary" href="/signatur/editor">Vorlage anlegen</a>'), 'ohne aktive Vorlage: Weg für Berechtigte');
check(str_contains($start, 'Es ist kein Unterschriftenpad eingerichtet; der Vorgang wartet dann nur in der Liste. Bitte den Admin fragen.'), 'ohne Pad: Admin fragen');
check(!str_contains($start, 'Leistung oder Thema') && !str_contains($start, 'Betrag in Euro') && str_contains($start, 'type="hidden" id="n-leistung"'), 'Formular ohne Leistung/Betrag (kommen aus der Kasse)');
// Archiv: aus der linken Spalte nehmen, bleibt in der Liste (Filter „Archiv“), zurückholen; Kopf mit Reitern und Zahnrad
check(str_contains($start, 'title="Archivieren (bleibt unter „Vorgänge“)"') && str_contains($start, 'class="ib rot"') && str_contains($start, 'data-loeschen="Diesen Vorgang endgültig löschen?"') && str_contains($start, '/einstellungen">') && str_contains($start, '/editor"'), 'Start: Symbole Archivieren/Löschen, Reiter Editor, Zahnrad');
Seite::archivieren((int)$xss['id']);
$startA = Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null);
$listeA = Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null);
// Vorgangsspalte: Archiviertes steht links nur noch im Reiter „Archiv“ (zunächst verborgen, mit Zurückholen), nicht unter „Offen“.
check(str_contains($startA, 'data-gruppe="archiv"') && preg_match('#data-gruppe="archiv"[^>]* hidden#', $startA) === 1 && str_contains($startA, 'data-vg-reiter="archiv"') && str_contains($startA, 'id="vg-links-suche"')
    && str_contains($startA, 'title="Aus dem Archiv zurückholen"') && str_contains($start, 'class="vg-spalte us-links"') && str_contains($start, 'class="vg-ablage"') && !str_contains($start, 'class="ib haupt"'), 'Vorgangsspalte: Reiter, Suche, Archiv, runde Knöpfe');
check(str_contains($listeA, 'data-archiv="1"') && str_contains($listeA, 'id="vg-archiv"') && str_contains($listeA, 'value="zurueckholen"'), 'archiviert: nicht links, in der Liste mit Zurückholen');
Seite::archivieren((int)$xss['id'], false);
check(!(int)Seite::vorgang((int)$xss['id'])['archiviert'], 'zurückgeholt');
$nurVorlage = Ansicht::seite('/editor', 'tok', [], Seite::vorlagen(), false, true, null, null);
check(!str_contains($nurVorlage, '<h2>Neuer Vorgang</h2>') && str_contains($nurVorlage, 'id="ed-daten"') && !str_contains($nurVorlage, 'href="/signatur/"'), 'ohne Vorgangsrecht kein Formular');
check(str_contains(Ansicht::kopf('/signatur', 'tok'), '/signatur/assets/app.js'), 'Kopf bindet Skript ein');
check(!str_contains(Ansicht::kopf('/signatur', 'tok'), 'stiftdaten.js') && str_contains(Ansicht::kopf('/signatur', 'tok', '/einstellungen'), 'stiftdaten.js'), 'Skript für Stiftdaten nur in den Einstellungen');
// Schlüssel für die Stiftdaten: nur mit gültiger Kennung vom Schlüsselblatt
Seite::$stiftDatei = sys_get_temp_dir() . '/sg-stift-' . getmypid() . '.json';
check(Seite::stiftKennung() === '', 'ohne Schlüsselblatt keine Kennung');
file_put_contents(Seite::$stiftDatei, '{"kennung": "<b>"}'); check(Seite::stiftKennung() === '', 'ungültige Kennung zählt nicht');
file_put_contents(Seite::$stiftDatei, '{"kennung": "12AB-34CD"}'); check(Seite::stiftKennung() === '12AB-34CD', 'Kennung vom Schlüsselblatt');
check(Seite::stiftImPdf() && !str_contains(json_encode(array_filter(Seite::ueberblick(), fn($p) => $p['state'] === 'open'), JSON_UNESCAPED_UNICODE), 'Stiftdaten'), 'Stiftdaten im PDF ab Werk an');
unlink(Seite::$stiftDatei);
check(str_contains(json_encode(Seite::ueberblick(), JSON_UNESCAPED_UNICODE), 'Datensicherung eingerichtet sein'), 'ohne Datensicherung steht der Hinweis im Überblick');
Seite::einstellungSetzen('stift_im_pdf', '0'); check(!Seite::stiftImPdf(), 'abschaltbar'); Seite::einstellungSetzen('stift_im_pdf', '1');

// Pad-Software: Upload der signotec-ZIP (Prüfung, feste Dateinamen, nur ELF x86-64)
$elf = "\x7fELF\x02\x01\x01" . str_repeat("\0", 9) . "\x03\x00\x3e\x00" . str_repeat('x', 2000);
$baue = function (array $dateien) use ($dir): string {
    $f = $dir . '/t-' . bin2hex(random_bytes(3)) . '.zip';
    $z = new ZipArchive();
    $z->open($f, ZipArchive::CREATE);
    foreach ($dateien as $n => $inhalt) $z->addFromString($n, $inhalt);
    $z->close();
    $b = (string)file_get_contents($f);
    unlink($f);
    return $b;
};
$gut = ['libSTPadLib.so/x64/libSTPadLib.so' => $elf, 'Demo/x64/libSTCPImageEngine.so' => $elf, 'ReadMe.txt' => "signotec signoPAD-API Linux Release 9.0.1:\n", 'licenses/signotec endnutzer lizenzvertrag.txt' => 'Vertrag', '../evil.so' => $elf];
check(!Pad::status()['installiert'] && Seite::ueberblick()[0]['state'] === 'open', 'Pad-Software zunächst nicht da');
wirft(fn() => Pad::installieren($baue($gut), 'admin', false), 'ohne Lizenzbestätigung');
wirft(fn() => Pad::installieren('', 'admin', true), 'leer');
wirft(fn() => Pad::installieren('kein zip', 'admin', true), 'keine ZIP-Datei');
wirft(fn() => Pad::installieren(str_repeat('P', Pad::MAX_ZIP + 1), 'admin', true), 'zu groß');
wirft(fn() => Pad::installieren($baue(['ReadMe.txt' => 'x']), 'admin', true), 'Bibliotheken fehlen');
wirft(fn() => Pad::installieren($baue(['Demo/x64/libSTPadLib.so' => str_repeat('A', 3000), 'Demo/x64/libSTCPImageEngine.so' => $elf]), 'admin', true), 'keine ELF-Datei');
wirft(fn() => Pad::installieren($baue(['Demo/x64/libSTPadLib.so' => substr_replace($elf, "\x28\x00", 18, 2), 'Demo/x64/libSTCPImageEngine.so' => $elf]), 'admin', true), 'falsche Architektur (ARM)');
check(!is_dir(Pad::ordnerPfad()) || !is_file(Pad::ordnerPfad() . '/libSTPadLib.so'), 'bei Fehlern wird nichts abgelegt');
$stand = Pad::installieren($baue($gut), 'admin', true, $t0);
check($stand['installiert'] && $stand['version'] === '9.0.1' && $stand['von'] === 'admin' && $stand['zeit'] === $t0, 'Pad-Software installiert');
check(is_file(Pad::ordnerPfad() . '/libSTPadLib.so') && is_file(Pad::ordnerPfad() . '/libSTCPImageEngine.so') && is_file(Pad::ordnerPfad() . '/Lizenzvertrag-signotec.txt'), 'Dateien abgelegt');
check(!file_exists($dir . '/evil.so') && !file_exists(dirname($dir) . '/evil.so') && count(glob($dir . '/signotec/*')) === 4, 'nur feste Dateinamen, nichts außerhalb');
check(decoct(fileperms(Pad::ordnerPfad() . '/libSTPadLib.so') & 0777) === '640', 'Dateirechte 0640');
check(Seite::ueberblick()[1]['state'] === 'done', 'Überblick: Pad-Software erledigt');
$htmlAdmin = Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, Pad::status());
check(str_contains($htmlAdmin, 'id="pad-los"') && str_contains($htmlAdmin, 'signoPAD-API Linux 9.0.1') && str_contains($htmlAdmin, 'Pad-Software entfernen'), 'Admin sieht Upload und Stand');
check(!str_contains(Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null), 'id="pad-los"'), 'ohne Admin kein Upload');
Pad::entfernen();
check(!Pad::status()['installiert'] && !is_dir(Pad::ordnerPfad()), 'Pad-Software entfernt');
// Echte signotec-Datei, falls im Arbeitsverzeichnis vorhanden (nicht im Repository)
$echt = glob('/mnt/user-data/uploads/*signoPAD-API_Linux*.zip');
if ($echt) {
    $st = Pad::installieren((string)file_get_contents($echt[0]), 'admin', true);
    check($st['installiert'] && preg_match('/^\d+\.\d+/', $st['version']) === 1, 'echte signotec-ZIP wird akzeptiert');
    Pad::entfernen();
}

// Pads: anlegen, prüfen, ändern, auswählen, löschen
check(Seite::pads() === [], 'anfangs keine Pads');
$vorl = (int)Seite::vorlagen(true)[0]['id'];
$neu = ['vorlage_id' => $vorl, 'patient' => 'Max Mustermann'];
$v0 = Seite::vorgangAnlegen($neu, 'Dr. med. Erika Beispiel');
check((int)Seite::vorgang($v0)['pad_id'] === 0, 'ohne Pads bleibt die Zuordnung offen');
foreach ([['name' => '', 'adresse' => '192.0.2.10'], ['name' => 'A', 'adresse' => 'nicht gültig!'], ['name' => 'A', 'adresse' => '192.0.2.10', 'port' => '0'], ['name' => 'A', 'adresse' => '192.0.2.10', 'port' => '99999'], ['name' => 'A', 'adresse' => '192.0.2.10', 'port' => 'abc']] as $bad)
    wirft(fn() => Seite::padSpeichern($bad), 'ungültiges Pad ' . json_encode($bad));
$p1 = Seite::padSpeichern(['name' => 'Pad Empfang', 'arbeitsplatz' => 'Anmeldung', 'adresse' => '192.0.2.10', 'aktiv' => '1']);
check(Seite::pad($p1)['port'] === 1002 || (int)Seite::pad($p1)['port'] === 1002, 'Vorgabeport 1002');
$v1 = Seite::vorgangAnlegen($neu, 'x');
check((int)Seite::vorgang($v1)['pad_id'] === $p1, 'ein aktives Pad wird automatisch zugeordnet');
$p2 = Seite::padSpeichern(['name' => 'Pad Labor', 'adresse' => 'pad-labor.example.org', 'port' => '1002', 'aktiv' => '1']);
wirft(fn() => Seite::vorgangAnlegen($neu, 'x'), 'bei mehreren Pads muss gewählt werden');
wirft(fn() => Seite::vorgangAnlegen($neu + ['pad_id' => 9999], 'x'), 'unbekanntes Pad');
$v2 = Seite::vorgangAnlegen($neu + ['pad_id' => $p2], 'x');
check((int)Seite::vorgang($v2)['pad_id'] === $p2, 'gewähltes Pad gespeichert');
Seite::padSpeichern(['id' => $p2, 'name' => 'Pad Labor', 'adresse' => '192.0.2.11', 'port' => '1002']);
check(Seite::pad($p2)['adresse'] === '192.0.2.11' && (int)Seite::pad($p2)['aktiv'] === 0, 'ändern; ohne Haken inaktiv');
$v3 = Seite::vorgangAnlegen($neu, 'x');
check((int)Seite::vorgang($v3)['pad_id'] === $p1, 'inaktive Pads zählen nicht');
$html = Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null, null, null, Seite::pads());
check(!str_contains($html, 'name="pad_id"'), 'kein Auswahlfeld bei einem aktiven Pad');
check(!str_contains($html, 'Unterschriftenpads'), 'Pad-Verwaltung nur für Admins');
// Einstellungen nach Thema; Teile je Recht, alle bisherigen Kennungen, Formulare führen zurück an ihren Teil
$einstSeite = static fn(bool $admin, bool $vorlage): string => Ansicht::seite('/einstellungen', 'tok', [], Seite::vorlagen(), true, $vorlage, null, null, null, $admin ? Pad::status() : null, Seite::pads());
$html = $einstSeite(true, true);
$lage = array_map(static fn(string $id): int|false => strpos($html, ' id="' . $id . '"'), ['g-pad', 'pads', 'pad', 'einwilligungen', 'drucken', 'ohne-akte']);
$sortiert = $lage; sort($sortiert);
check(!in_array(false, $lage, true) && $lage === $sortiert && substr_count($html, 'class="einst-thema"') === 1, 'Einstellungen: Themen ' . json_encode($lage));
check(str_contains($html, '<h2>Einwilligungen') && str_contains($html, '<h2>Drucken') && str_contains($html, '<h2>In die Akte') && str_contains($html, 'action="/signatur/einstellungen#pads"')
    && str_contains($html, 'action="/signatur/einstellungen#drucken"') && str_contains($html, 'action="/signatur/einstellungen#einwilligungen"'), 'Einstellungen: Namen und Ziele');
check(str_contains($html, 'Es ist kein Praxisdrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“).'), 'Drucken ohne Praxisdrucker: Weg');
$html = $einstSeite(false, true);
check(!str_contains($html, 'g-pad') && !str_contains($html, 'id="ohne-akte"') && str_contains($html, 'id="einwilligungen"') && str_contains($html, 'id="drucken"'), 'ohne Admin kein Thema Unterschriftenpad');
$html = Ansicht::seite('/', 'tok', [], Seite::vorlagen(), true, true, null, null, null, null, Seite::pads());
check(str_contains($html, 'Die Software für das Unterschriftenpad fehlt noch') && !str_contains($html, '/signatur/einstellungen#pad"'), 'Pad-Software fehlt: ohne Admin kein Link');
check(str_contains(Ansicht::seite('/', 'tok', [], Seite::vorlagen(), true, true, null, null, null, Pad::status(), Seite::pads()), '<a href="/signatur/einstellungen#pad">Pad-Software hochladen</a>')
    && str_contains(Ansicht::seite('/', 'tok', [], Seite::vorlagen(), true, true, null, null, null, Pad::status(), []), '<a href="/signatur/einstellungen#pads">Pad einrichten</a>'), 'Start: direkte Wege für Admins');
Seite::padSpeichern(['id' => $p2, 'name' => 'Pad Labor', 'adresse' => '192.0.2.11', 'aktiv' => '1']);
$html = Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null, null, Pad::status(), Seite::pads()) . Ansicht::seite('/einstellungen', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null, null, Pad::status(), Seite::pads());
check(str_contains($html, 'name="pad_id"') && str_contains($html, 'Pad Empfang (Anmeldung)') && str_contains($html, 'Unterschriftenpads'), 'Auswahl und Verwaltung sichtbar');
check(!str_contains($html, '" selected>Pad Empfang') && str_contains($html, 'id="n-wahl"'), 'ohne Arbeitsplatz keine Vorwahl; Auswahlkasten für mehrere passende Vorlagen');
$html = Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null, null, null, Seite::pads(), null, 'anmeldung ');
check(str_contains($html, '" selected>Pad Empfang (Anmeldung)'), 'Pad des eigenen Arbeitsplatzes vorgewählt');
Seite::padLoeschen($p1);
check((int)Seite::vorgang($v1)['pad_id'] === 0 && (int)Seite::vorgang($v2)['pad_id'] === $p2, 'Löschen entzieht nur wartenden Vorgängen die Zuordnung dieses Pads');

// Am Pad zeigen
$pa = Seite::padSpeichern(['name' => 'Pad A', 'adresse' => '192.0.2.20', 'aktiv' => '1']);
$vp = Seite::vorgangAnlegen($neu + ['pad_id' => $pa], 'x');
$ohnePad = Seite::vorgangAnlegen($neu + ['pad_id' => $pa], 'x');
Speicher::pdo()->prepare('UPDATE vorgaenge SET pad_id=0 WHERE id=?')->execute([$ohnePad]);
// ohne Zuordnung: bei mehreren Pads wählen (oder das des Arbeitsplatzes), bei einem einzigen von selbst, ohne Pad gar nicht
wirft(fn() => Seite::amPadZeigen($ohnePad), 'mehrere Pads: ohne Wahl nicht am Pad zeigen');
wirft(fn() => Seite::amPadZeigen($ohnePad, 99999), 'unbekanntes Pad');
$zeile = static fn(int $id, string $platz = ''): string => Ansicht::seite('/vorgaenge', 'tok', [Seite::vorgang($id)], Seite::vorlagen(), true, true, null, null, null, null, Seite::pads(), null, $platz);
check(str_contains($zeile($ohnePad), 'class="inline us-padwahl"') && str_contains($zeile($ohnePad), '<option value="' . $pa . '">Pad A</option>'), 'Liste: Pad wählen');
Seite::amPadZeigen($ohnePad, $pa);
check(Seite::vorgang($ohnePad)['status'] === 'am_pad' && (int)Seite::vorgang($ohnePad)['pad_id'] === $pa, 'gewähltes Pad wird gemerkt');
Seite::vomPadNehmen($ohnePad);
Speicher::pdo()->prepare('UPDATE vorgaenge SET pad_id=0 WHERE id=?')->execute([$ohnePad]);
Speicher::pdo()->prepare("UPDATE pads SET arbeitsplatz='Anmeldung' WHERE id=?")->execute([$pa]);
check(array_column(Seite::padWahl(Seite::vorgang($ohnePad), ' anmeldung'), 'id') == [$pa] && !str_contains($zeile($ohnePad, 'Anmeldung'), 'us-padwahl') && str_contains($zeile($ohnePad, 'Anmeldung'), 'Ans Pad schicken'), 'Pad des Arbeitsplatzes geht vor');
Speicher::pdo()->prepare("UPDATE pads SET arbeitsplatz='' WHERE id=?")->execute([$pa]);
$aktivVorher = array_column(Seite::pads(true), 'id');
Speicher::pdo()->prepare('UPDATE pads SET aktiv=0 WHERE id!=?')->execute([$pa]);
Seite::amPadZeigen($ohnePad);
check((int)Seite::vorgang($ohnePad)['pad_id'] === $pa, 'einziges Pad wird von selbst genommen');
Seite::vomPadNehmen($ohnePad);
Speicher::pdo()->exec('UPDATE pads SET aktiv=0');
wirft(fn() => Seite::amPadZeigen($ohnePad), 'ohne Pad nicht am Pad zeigen');
check(str_contains($zeile($ohnePad), 'Kein Pad eingerichtet. Bitte den Admin fragen.') && !str_contains($zeile($ohnePad), 'value="am-pad"'), 'Liste ohne Pad: Grund statt Knopf');
foreach ($aktivVorher as $i) Speicher::pdo()->prepare('UPDATE pads SET aktiv=1 WHERE id=?')->execute([$i]);
wirft(fn() => Seite::amPadZeigen(99999), 'unbekannter Vorgang');
Seite::amPadZeigen($vp);
check(Seite::vorgang($vp)['status'] === 'am_pad', 'Status am_pad');
$zweiter = Seite::vorgangAnlegen($neu + ['pad_id' => $pa], 'x');
wirft(fn() => Seite::amPadZeigen($zweiter), 'ein Pad zeigt nur einen Vorgang');
wirft(fn() => Seite::amPadZeigen($vp), 'schon am Pad');
$html = Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null, null, null, Seite::pads());
check(str_contains($html, 'Vom Pad nehmen') && str_contains($html, 'Ans Pad schicken') && str_contains($html, 's-am_pad'), 'Knöpfe und Status in der Liste');
Seite::vomPadNehmen($vp);
check(Seite::vorgang($vp)['status'] === 'wartet', 'vom Pad genommen');
wirft(fn() => Seite::vomPadNehmen($vp), 'nicht am Pad');
Seite::amPadZeigen($vp);
Seite::abbrechen($vp);
check(Seite::vorgang($vp)['status'] === 'abgebrochen', 'am Pad abbrechbar');
check(in_array((int)$vp, array_map(fn($v) => (int)$v['id'], Seite::vorgaenge(true)), true) === false, 'abgebrochen nicht in offenen');

// Wieder aufnehmen abgebrochener Vorgänge
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'value="wiederaufnehmen"'), 'Knopf Wieder aufnehmen in der Liste');
Seite::wiederaufnehmen($vp);
check(Seite::vorgang($vp)['status'] === 'wartet' && Seite::vorgang($vp)['meldung'] === 'Wieder aufgenommen.', 'wieder aufgenommen: wartet');
check(in_array((int)$vp, array_map(fn($v) => (int)$v['id'], Seite::vorgaenge(true)), true), 'wieder in offenen');
wirft(fn() => Seite::wiederaufnehmen($vp), 'nur abgebrochene wieder aufnehmbar');
wirft(fn() => Seite::wiederaufnehmen(9999), 'unbekannter Vorgang nicht aufnehmbar');
\PraxisherzSignatur\Speicher::pdo()->prepare('UPDATE vorgaenge SET unterschrieben=? WHERE id=?')->execute([time(), $vp]);
Seite::abbrechen($vp);
Seite::wiederaufnehmen($vp);
check(Seite::vorgang($vp)['status'] === 'unterschrieben', 'schon unterschrieben: zurück auf unterschrieben');
Seite::abbrechen($vp);

// Löschen abgebrochener Vorgänge
$lv = Seite::vorgangAnlegen($neu + ['pad_id' => $pa], 'x');
Seite::amPadZeigen($lv);
wirft(fn() => Seite::vorgangLoeschen($lv), 'am Pad liegender Vorgang nicht löschbar');
Seite::abbrechen($lv);
Seite::vorgangLoeschen($lv);
check(Seite::vorgang($lv) === null, 'abgebrochener Vorgang gelöscht');
wirft(fn() => Seite::vorgangLoeschen($lv), 'schon gelöscht');
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'value="vorgang-loeschen"'), 'Löschknopf in der Liste');
// Neuer Vorgang gleich ans Pad; ist das Pad belegt, wartet er
$g1 = Seite::vorgangAnlegen($neu + ['pad_id' => $pa], 'x');
check(Seite::gleichAnsPad($g1) === 'Vorgang angelegt und an das Pad geschickt.' && Seite::vorgang($g1)['status'] === 'am_pad', 'gleich am Pad');
$g2 = Seite::vorgangAnlegen($neu + ['pad_id' => $pa], 'x');
check(str_contains(Seite::gleichAnsPad($g2), 'anderer Vorgang') && Seite::vorgang($g2)['status'] === 'wartet', 'Pad belegt: wartet');
Seite::abbrechen($g1); Seite::abbrechen($g2);

// Ansehen: PDF unterschriebener Vorgänge, sonst der Text; Geburtsdatum und Praxis für das PDF; Löschen entfernt die Dateien
$pv = Seite::vorgangAnlegen($neu + ['pad_id' => $pa, 'geburtsdatum' => '1970-02-01'], 'x', ['name' => 'Praxis Dr. med. Erika Beispiel', 'city' => '12345 Musterstadt', 'fremd' => 'x']);
$row = Seite::vorgang($pv);
check($row['geburtsdatum'] === '01.02.1970' && json_decode($row['praxis'], true) === ['name' => 'Praxis Dr. med. Erika Beispiel', 'city' => '12345 Musterstadt'], 'Geburtsdatum und Praxis am Vorgang');
check(Seite::pdfPfad($pv) === null, 'ohne PDF kein Pfad');
$dok = Ansicht::dokument(['patient' => '<Max>', 'titel' => 'T', 'text' => "Zeile <b>1</b>", 'status' => 'wartet', 'unterschrieben' => 0]);
check(str_contains($dok, 'aria-label="Signatur"') && str_contains($dok, 'aria-current="page"'), 'Ansicht eines offenen Dokuments mit der Kopfleiste des Moduls');
$dokName = static fn(array $x): string => Ansicht::dokument($x + ['patient' => 'Anna von Muster', 'titel' => 'T', 'text' => 'x', 'status' => 'wartet', 'unterschrieben' => 0, 'vorname' => 'Anna', 'nachname' => 'von Muster']);
check(str_contains($dokName(['nummer' => '4711']), '<strong>von Muster, Anna</strong>') && str_contains($dokName(['nummer' => '']), '<strong>Anna von Muster</strong>'), 'Nachname vorn nur mit Patientennummer, sonst der getippte Name');
check(str_contains($dok, '&lt;b&gt;1') && str_contains($dok, 'Noch nicht unterschrieben') && !str_contains($dok, '<b>1'), 'Dokumentansicht maskiert den Text');
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), '/signatur/ansehen/' . $pv . '"'), 'Ansehen in der Liste');
\PraxisherzSignatur\Speicher::pdo()->prepare('UPDATE vorgaenge SET status=\'unterschrieben\', unterschrieben=? WHERE id=?')->execute([time(), $pv]);
@mkdir($dir . '/unterschriften', 0700);
foreach (['png', 'sdb', 'pdf'] as $e) file_put_contents("$dir/unterschriften/$pv.$e", 'x');
check(Seite::pdfPfad($pv) === "$dir/unterschriften/$pv.pdf", 'PDF gefunden');
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'PDF ansehen'), 'PDF ansehen bei unterschriebenen');
Seite::vorgangLoeschen($pv);
check(!is_file("$dir/unterschriften/$pv.png") && !is_file("$dir/unterschriften/$pv.sdb") && !is_file("$dir/unterschriften/$pv.pdf"), 'Löschen entfernt Unterschrift und PDF');

$gelb = Seite::aktuellerVorgang();
check($gelb !== null && $gelb['status'] !== 'abgebrochen', 'aktueller Vorgang ist offen');

// Pad-Ansicht: feste Zeilen mit Stift und Mülleimer, Bearbeiten nur auf Wunsch, Erledigt-Zeichen, Suche im Netz
$px = Seite::padSpeichern(['name' => 'Pad <Test>', 'arbeitsplatz' => 'Anmeldung', 'adresse' => '192.0.2.31', 'aktiv' => '1']);
Ansicht::$padSuche = null; Ansicht::$padBearbeiten = 0;
$admin = Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, Pad::status(), Seite::pads());
check(str_contains($admin, 'class="us-pad-fest"') && str_contains($admin, 'aria-label="Pad Pad &lt;Test&gt; bearbeiten"') && str_contains($admin, 'aria-label="Pad Pad &lt;Test&gt; löschen"'), 'feste Zeile mit Stift und Mülleimer');
check(!str_contains($admin, 'value="Pad &lt;Test&gt;"'), 'eingerichtete Pads zeigen keine Eingabefelder');
check(str_contains($admin, 'Servicemenü') && str_contains($admin, 'obere rechte Ecke') && str_contains($admin, 'Delta und Alpha'), 'Anleitung Servicemenü');
Ansicht::$padBearbeiten = $px;
check(str_contains(Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, Pad::status(), Seite::pads()), 'value="Pad &lt;Test&gt;"'), 'Bearbeiten zeigt Felder');
Ansicht::$padBearbeiten = 0;
check(str_contains($admin, '✓ erledigt') === Pad::status()['installiert'] && (Pad::status()['installiert'] || str_contains($admin, 'tag warn')), 'Erledigt-Zeichen nur mit Software');
$netz = tmpfile(); $pfad = stream_get_meta_data($netz)['uri'];
file_put_contents($pfad, "Main:\n  +-- 192.168.77.0/24 2 0 2\n     |-- 192.168.77.0\n        /32 link BROADCAST\n     |-- 192.168.77.5\n        /32 host LOCAL\n     |-- 127.0.0.1\n        /32 host LOCAL\n     |-- 203.0.113.9\n        /32 host LOCAL\n");
check(Pad::eigeneNetze($pfad) === ['192.168.77'], 'eigene private Netze');
check(Pad::netzGueltig('192.168.1') && Pad::netzGueltig('10.1.2') && Pad::netzGueltig('172.20.5') && !Pad::netzGueltig('172.32.1') && !Pad::netzGueltig('8.8.8') && !Pad::netzGueltig('192.168.1.5') && !Pad::netzGueltig('192.168.999'), 'nur private Netze');
wirft(fn() => Pad::suchen('8.8.8'), 'kein öffentliches Netz durchsuchen');
check(Pad::suchen('192.168.77', 1002, fn($a) => in_array($a, ['192.168.77.20', '192.168.77.82'], true)) === ['192.168.77.20', '192.168.77.82'], 'Treffer der Suche');
Ansicht::$padSuche = ['netz' => '192.168.77', 'netze' => ['192.168.77'], 'treffer' => ['192.168.77.20', '192.0.2.31']];
$treffer = Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, Pad::status(), Seite::pads());
check(str_contains($treffer, 'value="192.168.77.20"') && str_contains($treffer, '>Anlegen<') && str_contains($treffer, 'schon eingerichtet'), 'Treffer zum Hinzufügen');
Ansicht::$padSuche = ['netz' => '192.168.77', 'netze' => ['192.168.77'], 'treffer' => []];
check(str_contains(Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, Pad::status(), Seite::pads()), 'nichts auf Port 1002 gefunden'), 'leere Suche');
Ansicht::$padSuche = null;
Seite::padLoeschen($px);

// Start aus T2med: Patient per FHIR (hier ersetzt), einmaliger Startcode, 5 Minuten gültig
$fhir = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => ['https://192.0.2.7/aps/fhir/api/r4/']]) extends Fhir {
    public array $aufrufe = [];
    public function patient(string $kontext, string $token): array { $this->aufrufe[] = [$kontext, $token]; return ['id' => 'p1', 'nummer' => '004711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1980-04-12', 'telefon' => '0711 1234', 'email' => 'max@example.invalid', 'adresse' => 'Hauptstr. 1, 70173 Stuttgart', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geschlecht' => 'male']; }
};
check($fhir->erlaubt('https://192.0.2.7/aps/fhir/api/r4') && $fhir->erlaubt('https://t2med.example.org/aps/fhir/api/r4/') && !$fhir->erlaubt('https://boese.example.org/') && !$fhir->erlaubt(''), 'FHIR-Adresse nur aus der Basis');
$eingabe = ['context_id' => 'kontext-1', 'fhir_base_url' => 'https://192.0.2.7/aps/fhir/api/r4', 'oauth_token' => 'tok'];
$a = Start::anlegen($eingabe, $fhir, 'praxisherz.example.org', 1000);
check(preg_match('~^https://praxisherz\.example\.org/signatur/#launch=([0-9a-f]{64})&m=signatur$~D', $a['url'], $mm) === 1 && $fhir->aufrufe === [['kontext-1', 'tok']], 'Startlink');
check(Start::einloesen($mm[1], 1000 + Start::GUELTIG + Start::LADEN_SEKUNDEN + 1) === null, 'abgelaufener Code');
// Schnellstart: Fehler beim Laden aus T2med kommt beim Einlösen als Meldung an (ohne Patientendaten).
$fhirFehler = new class extends Fhir {
    public function __construct() {}
    public function erlaubt(string $url): bool { return true; }
    public function patient(string $kontext, string $token): array { throw new \RuntimeException('T2med antwortet nicht.'); }
};
$af = Start::anlegen($eingabe, $fhirFehler, 'praxisherz.example.org', 2000);
preg_match('~#launch=([0-9a-f]{64})~', $af['url'], $mf);
$ef = Start::einloesen($mf[1], 2001);
check(is_array($ef) && str_contains((string)($ef['fehler'] ?? ''), 'T2med antwortet nicht') && Start::einloesen($mf[1], 2001) === null, 'Ladefehler beim Einlösen, Code danach verbraucht');
// Patient im selben Tab aus einem anderen Modul übernehmen (PraxisherzUebergabe) und weitergeben.
$uw = sys_get_temp_dir() . '/sg-uebergabe-' . bin2hex(random_bytes(4));
mkdir("$uw/kasse_signatur", 0770, true); mkdir("$uw/fragebogen_signatur", 0770, true);
\PraxisherzUebergabe::$basis = $uw;
$jetztU = time();
$cu = \PraxisherzUebergabe::schreiben('kasse', 'signatur', 'kontext-9', 'tok-9', $jetztU + 600, 'https://192.0.2.7/aps/fhir/api/r4', $jetztU);
$fhir->aufrufe = [];
$lu = Start::ausUebergabe('kasse', $cu, $fhir, 'praxisherz.example.org', $jetztU);
$zu = Start::einloesen($lu, $jetztU);
check(is_array($zu) && $zu['patient'] === 'Max Mustermann' && $zu['kontext'] === 'kontext-9' && $fhir->aufrufe === [['kontext-9', 'tok-9']], 'Übernahme aus der Kasse wie ein Aufruf aus T2med');
check(Speicher::tokenHolen('kontext-9', $jetztU) === 'tok-9' && Speicher::tokenBis('kontext-9') === $jetztU + 600, 'Zugang endet wie beim ursprünglichen Aufruf');
check((function () use ($cu, $fhir, $jetztU) { try { Start::ausUebergabe('kasse', $cu, $fhir, 'praxisherz.example.org', $jetztU); return false; } catch (\InvalidArgumentException) { return true; } })(), 'Übergabe nur einmal');
$cw = Start::uebergeben('fragebogen', 'kontext-9', $jetztU);
$dw = \PraxisherzUebergabe::lesen('signatur', 'fragebogen', $cw, $jetztU);
check($dw['kontext'] === 'kontext-9' && $dw['token'] === 'tok-9' && $dw['bis'] === $jetztU + 600, 'Weitergabe an den Fragebogen mit demselben Zugang');
// Patient aus GDT (Basis beta.360): kommt ohne Zugang; mit Weg FHIR lehnt die Signatur deutlich ab (hier ist sie auf FHIR eingestellt)
mkdir("$uw/verb", 0700); mkdir("$uw/sono_daten", 0700); mkdir("$uw/signatur_sono", 0770);
file_put_contents("$uw/verb/sono.json", json_encode(['t2med_zugang' => ['weg' => 'gdt', 'aufruf' => false, 'ohne' => false]]));
$gdtAuftrag = implode('', array_map(fn($z) => sprintf('%03d', strlen($z[1]) + 9) . $z[0] . $z[1] . "\r\n", [['8000', '6302'], ['9206', '2'], ['3000', '4711'], ['3101', 'Mustermann'], ['3102', 'Max'], ['3103', '01041970']]));
$gs = \PraxisherzGdt::anlegen(new PraxisherzModul('sono', [], "$uw/verb"), "$uw/sono_daten", ['gdt' => base64_encode($gdtAuftrag)], $jetztU);
$cg = \PraxisherzUebergabe::schreiben('sono', 'signatur', $gs['kontext'], '', 0, '', $jetztU, "$uw/sono_daten");
check((function () use ($cg, $fhir, $jetztU) { try { Start::ausUebergabe('sono', $cg, $fhir, 'praxisherz.example.org', $jetztU); return false; } catch (\InvalidArgumentException $e) { return str_contains($e->getMessage(), 'ausgeschaltet'); } })(),
    'Patient aus GDT: Signatur mit Weg FHIR meldet es deutlich');
check((function () use ($jetztU) { try { Start::uebergeben('fragebogen', 'unbekannt', $jetztU); return false; } catch (\InvalidArgumentException) { return true; } })(), 'ohne T2med-Zugang keine Weitergabe');
$a = Start::anlegen($eingabe, $fhir, 'praxisherz.example.org', 2000); preg_match('~launch=([0-9a-f]{64})~', $a['url'], $mm);
check(Start::einloesen($mm[1], 2100) === ['patient' => 'Max Mustermann', 'geburtsdatum' => '1980-04-12', 'kontext' => 'kontext-1', 'telefon' => '0711 1234', 'email' => 'max@example.invalid', 'adresse' => 'Hauptstr. 1, 70173 Stuttgart', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geschlecht' => 'male', 'patient_id' => 'p1', 'nummer' => '4711'], 'Code einlösen (Patientennummer ohne führende Nullen)');
check(Speicher::tokenHolen('kontext-1', 2100) === 'tok' && Speicher::tokenHolen('kontext-1', 2000 + 4 * 3600 + 1) === null, 'Token verschlüsselt gemerkt und nach 4 Stunden weg');
check(Start::einloesen($mm[1], 2100) === null && Start::einloesen('abc') === null, 'Code nur einmal');
wirft(fn() => Start::anlegen(['fhir_base_url' => 'https://boese.example.org'] + $eingabe, $fhir, 'praxisherz.example.org'), 'fremde FHIR-Adresse');
wirft(fn() => Start::anlegen(['context_id' => '../x'] + $eingabe, $fhir, 'praxisherz.example.org'), 'ungültiger Kontext');
wirft(fn() => Start::anlegen(['oauth_token' => ''] + $eingabe, $fhir, 'praxisherz.example.org'), 'ohne Token');
wirft(fn() => Start::anlegen($eingabe, $fhir, 'evil.example.org/x'), 'ungültiger Servername');
Start::anlegen($eingabe, $fhir, 'praxisherz.example.org', time());
$vid = Seite::vorgangAnlegen(['vorlage_id' => Seite::vorlagen()[0]['id'], 'patient' => 'Max Mustermann', 'pad_id' => Seite::pads(true)[0]['id'] ?? 0], 'admin', [], 'kontext-1');
// Der Patient gehört zum Kontext: fremder Name, fremdes Geburtsdatum oder unbekannter Kontext werden abgelehnt, die Kennung kommt nie aus dem Formular
$kv = ['vorlage_id' => Seite::vorlagen()[0]['id'], 'pad_id' => Seite::pads(true)[0]['id'] ?? 0];
wirft(fn() => Seite::vorgangAnlegen($kv + ['patient' => 'Erika Beispiel'], 'admin', [], 'kontext-1'), 'anderer Name als im Kontext');
wirft(fn() => Seite::vorgangAnlegen($kv + ['patient' => 'Max Mustermann', 'geburtsdatum' => '1970-02-01'], 'admin', [], 'kontext-1'), 'anderes Geburtsdatum als im Kontext');
wirft(fn() => Seite::vorgangAnlegen($kv + ['patient' => 'Max Mustermann'], 'admin', [], 'kontext-gibt-es-nicht'), 'unbekannter Kontext');
wirft(fn() => Seite::vorgangAnlegen($kv + ['patient' => 'Max Mustermann'], 'admin', [], 'kontext-1', time() + 5 * 3600), 'abgelaufener Kontext');
$fremd = Seite::vorgang(Seite::vorgangAnlegen($kv + ['patient' => 'max  mustermann', 'patient_id' => 'p-fremd', 'telefon' => '0711 77', 'telefon_alt' => '0711 1234', 'kontakt_uebernehmen' => '1'], 'admin', [], 'kontext-1'));
check($fremd['patient_id'] === 'p1' && $fremd['geburtsdatum'] === '12.04.1980', 'Patienten-Kennung und Geburtsdatum aus dem Kontext, nicht aus dem Formular');
Seite::vorgangLoeschen((int)$fremd['id']);
check(Seite::vorgang($vid)['kontext'] === 'kontext-1', 'Kontext am Vorgang');

// Leistungsliste aus der Kasse: Summe und Texte kommen aus der Liste, nicht aus dem Formular
$padT = (int)(Seite::pads(true)[0]['id'] ?? 0);
$kvl = Seite::vorlageSpeichern(['art' => 'igel', 'titel' => 'Kasse-Test', 'text' => "Leistungen:\n{{leistungen}}\nSumme {{betrag}} Euro", 'aktiv' => 1]);
$liste = json_encode([['code' => '410', 'label' => 'Ultraschall Oberbauch', 'cent' => 3000], ['code' => '', 'label' => 'Beratung', 'cent' => 1550]]);
$kid = Seite::vorgangAnlegen(['vorlage_id' => $kvl, 'pad_id' => $padT, 'patient' => 'Kasse Beispiel', 'leistung' => 'ignoriert', 'betrag' => '1,00', 'leistungen_json' => $liste, 'quelle' => 'kasse', 'quelle_ref' => 'abc123'], 'empfang', $praxis, '', $t0);
$kv = Seite::vorgang($kid);
check($kv['quelle'] === 'kasse' && $kv['quelle_ref'] === 'abc123' && count(json_decode($kv['leistungen'], true)) === 2, 'Herkunft und Liste gespeichert');
check(str_contains($kv['text'], 'GOÄ 410: Ultraschall Oberbauch – 30,00 €') && str_contains($kv['text'], '– Beratung – 15,50 €') && str_contains($kv['text'], '45,50'), 'Text mit Leistungsliste und Summe: ' . $kv['text']);
check(!str_contains($kv['text'], 'ignoriert') && !str_contains($kv['text'], '1,00'), 'Formularwerte dürfen die Liste nicht überschreiben');
wirft(fn() => Seite::leistungenPruefen('kein json'), 'Liste kein JSON');
wirft(fn() => Seite::leistungenPruefen(json_encode([['label' => 'X', 'cent' => -5]])), 'negativer Preis');
wirft(fn() => Seite::leistungenPruefen(json_encode([['label' => 'X', 'cent' => '30']])), 'Preis kein Ganzzahl');
wirft(fn() => Seite::leistungenPruefen(json_encode(array_fill(0, Seite::MAX_LEISTUNGEN + 1, ['label' => 'X', 'cent' => 1]))), 'zu viele Positionen');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $kvl, 'pad_id' => $padT, 'patient' => 'A', 'leistungen_json' => $liste, 'quelle' => 'kasse', 'quelle_ref' => '../x'], 'x', $praxis), 'ungültiger Verweis');
check(Seite::leistungenPruefen('') === [], 'leere Liste');
$ohne = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $kvl, 'pad_id' => $padT, 'patient' => 'Ohne Liste', 'leistung' => 'Einzelne Leistung', 'betrag' => '20'], 'empfang', $praxis, '', $t0));
check($ohne['quelle'] === '' && str_contains($ohne['text'], 'Einzelne Leistung'), 'Ohne Liste bleibt es bei der Leistung');

// Kontaktdaten als Platzhalter
$kt = Seite::vorlageSpeichern(['art' => 'sonstige', 'titel' => 'Kontakt-Test', 'text' => 'Tel {{telefon}} Mail {{email}} Geb {{geburtsdatum}} Adr {{adresse}}', 'aktiv' => 1]);
$kd = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $kt, 'pad_id' => $padT, 'patient' => 'K', 'telefon' => '0711 1234', 'email' => 'max@example.invalid', 'geburtsdatum' => '1980-04-12', 'adresse' => 'Hauptstr. 1, 70173 Stuttgart'], 'x', $praxis));
check($kd['text'] === 'Tel 0711 1234 Mail max@example.invalid Geb 12.04.1980 Adr Hauptstr. 1, 70173 Stuttgart', 'Kontaktdaten als Platzhalter');
$kl = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $kt, 'pad_id' => $padT, 'patient' => 'K'], 'x', $praxis));
check($kl['text'] === 'Tel … Mail … Geb … Adr …', 'Ohne Kontaktdaten bleiben Auslassungspunkte');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $kt, 'pad_id' => $padT, 'patient' => 'K', 'email' => 'kein-mail'], 'x', $praxis), 'ungültige E-Mail');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $kt, 'pad_id' => $padT, 'patient' => 'K', 'telefon' => 'abc<script>'], 'x', $praxis), 'ungültiges Telefon');

// API-Schlüssel: leer = klare Meldung, kein Ersatzschlüssel; 403 mit Hinweis
$kopfTest = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'api_key' => '']) extends Fhir {
    public array $kopf = []; public int $status = 403;
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = ''): array { return ['status' => $this->status, 'body' => null]; }
};
try { $kopfTest->patient('k1', 'tok'); check(false, '403 ohne Fehler'); } catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'HTTP 403') && str_contains($e->getMessage(), 'API-Schlüssel'), '403 mit Hinweis auf den API-Schlüssel'); }
$rm = new ReflectionMethod(Fhir::class, 'anfrage');
$ohne = new Fhir(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'api_key' => '']);
try { $ohne->patient('k1', 'tok'); check(false, 'ohne Schlüssel kein Fehler'); } catch (RuntimeException $e) { check($e->getMessage() === Fhir::OHNE_SCHLUESSEL, 'ohne Schlüssel klare Meldung'); }
check(!defined(Fhir::class . '::DEMO_SCHLUESSEL'), 'kein Demo-Schlüssel im Quelltext');

// Editor C: Bausteine prüfen, Klartext, sichere Formatierung, Fassungen, fester Stand am Vorgang, Bilder
$bl = [
    ['typ' => 'text', 'text' => "# Kopf\n**fett** und *kursiv* <script>x</script>\n- eins\n1. zwei"],
    ['typ' => 'patientendaten', 'felder' => ['email', 'telefon', 'boese'], 'aenderbar' => 1],
    ['typ' => 'ankreuz', 'text' => 'SMS an {{telefon}}', 'pflicht' => 1],
    ['typ' => 'einzel', 'frage' => 'Befund?', 'optionen' => ['Post', '', 'E-Mail'], 'pflicht' => 1],
    ['typ' => 'mehrfach', 'frage' => 'Wer?', 'optionen' => ['A', 'B']],
    ['typ' => 'liste', 'eintraege' => ['x', 'y'], 'nummeriert' => 1],
    ['typ' => 'trenner'], ['typ' => 'seite'],
];
$gp = Bausteine::pruefen(json_encode($bl));
check(count($gp) === 8 && $gp[1]['felder'] === ['email', 'telefon'] && $gp[3]['optionen'] === ['Post', 'E-Mail'] && $gp[2]['pflicht'] === true && !$gp[4]['pflicht'], 'Bausteine vereinheitlicht');
check(count(array_unique(array_column($gp, 'id'))) === 8, 'jede Zeile hat eine eigene Kennung');
wirft(fn() => Bausteine::pruefen('[]'), 'leere Vorlage');
wirft(fn() => Bausteine::pruefen([['typ' => 'skript']]), 'unbekannte Art');
wirft(fn() => Bausteine::pruefen([['typ' => 'einzel', 'frage' => 'F', 'optionen' => ['nur eine']]]), 'Auswahl mit einer Möglichkeit');
wirft(fn() => Bausteine::pruefen([['typ' => 'text', 'text' => 'Hallo {{nix}}']]), 'unbekannter Platzhalter im Baustein');
wirft(fn() => Bausteine::pruefen([['typ' => 'bild', 'datei' => '../../etc/passwd']]), 'Bild mit Pfad');
wirft(fn() => Bausteine::pruefen([['typ' => 'patientendaten', 'felder' => []]]), 'Patientendaten ohne Feld');
$ak = Bausteine::pruefen([['typ' => 'ankreuz', 'text' => 'Fotos', 'akte' => 'Fotos für {{patient}}: {{antwort}}'], ['typ' => 'trenner', 'akte' => 'x']]);
check($ak[0]['akte'] === 'Fotos für {{patient}}: {{antwort}}' && !isset($ak[1]['akte']), 'Akteneintrag je Baustein ({{antwort}} erlaubt, Trenner ohne)');
wirft(fn() => Bausteine::pruefen([['typ' => 'text', 'text' => 'x', 'akte' => '{{nix}}']]), 'unbekannter Platzhalter im Akteneintrag');
check(Bausteine::einsetzen($ak, ['patient' => 'Max Mustermann'])[0]['akte'] === 'Fotos für Max Mustermann: {{antwort}}', 'Akteneintrag: Platzhalter eingesetzt, {{antwort}} bleibt fürs Pad');
wirft(fn() => Seite::vorlageSpeichern(['art' => 'sonstige', 'titel' => 'K', 'kuerzel' => 'mit Leer', 'bloecke' => json_encode($bl)]), 'ungültiges Kürzel');
$h = Bausteine::html($gp[0]['text']);
check(str_contains($h, '<h3>Kopf</h3>') && str_contains($h, '<strong>fett</strong>') && str_contains($h, '<em>kursiv</em>') && str_contains($h, '&lt;script&gt;') && !str_contains($h, '<script>')
    && str_contains($h, '<ul><li>eins</li></ul><ol><li>zwei</li></ol>'), 'Formatierung sicher als HTML: ' . $h);
$txt = Bausteine::alsText(Bausteine::einsetzen($gp, ['telefon' => '030 1', 'email' => 'm@example.org']));
check(str_contains($txt, "Kopf\nfett und kursiv") && str_contains($txt, '[ ] SMS an 030 1 *') && str_contains($txt, "( ) Post") && str_contains($txt, 'E-Mail: m@example.org') && str_contains($txt, '1. x'), 'Klartext für Pad und PDF: ' . $txt);
$vid = Seite::vorlageSpeichern(['art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'bloecke' => json_encode($bl)]);
check((int)Seite::vorlage($vid)['version'] === 1, 'neue Vorlage: Fassung 1');
Seite::vorlageSpeichern(['id' => $vid, 'art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'bloecke' => json_encode(Seite::bloeckeVon(Seite::vorlage($vid)))]);
check((int)Seite::vorlage($vid)['version'] === 1, 'unverändert gespeichert: gleiche Fassung');
$geaendert = Seite::bloeckeVon(Seite::vorlage($vid)); $geaendert[2]['text'] = 'SMS bitte';
Seite::vorlageSpeichern(['id' => $vid, 'art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'bloecke' => json_encode($geaendert)]);
check((int)Seite::vorlage($vid)['version'] === 2, 'geändert: Fassung 2');
$vg = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $vid, 'patient' => 'Max Mustermann', 'telefon' => '030 99', 'email' => 'max@example.org', 'pad_id' => (int)(Seite::pads(true)[0]['id'] ?? 0)], 'x', $praxis));
$vb = json_decode($vg['bloecke'], true);
check((int)$vg['vorlage_version'] === 2 && $vb[1]['werte'] === ['email' => 'max@example.org', 'telefon' => '030 99'] && str_contains($vg['text'], '[ ] SMS bitte *'), 'Vorgang: Fassung und fester Stand der Bausteine');
check(Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => (int)Seite::vorlagen(true)[0]['id'], 'patient' => 'K', 'pad_id' => (int)(Seite::pads(true)[0]['id'] ?? 0)], 'x', $praxis))['bloecke'] !== '', 'alte Textvorlage als Text-Baustein');
// Bilder: nur PNG/JPEG, Name = Prüfsumme, im Datenordner
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$bn = Bausteine::bildSpeichern($png);
check(preg_match('/^[0-9a-f]{64}\.png$/D', $bn) === 1 && Bausteine::bildPfad($bn) !== null && Bausteine::bildPfad('../x.png') === null, 'Bild gespeichert');
wirft(fn() => Bausteine::bildSpeichern('<svg onload=x>'), 'kein PNG/JPEG');
check(Bausteine::pruefen([['typ' => 'bild', 'datei' => $bn, 'breite' => 500]])[0]['breite'] === 100, 'Bildbreite begrenzt');
foreach (glob(Speicher::$data . '/bilder/*') ?: [] as $f) @unlink($f); @rmdir(Speicher::$data . '/bilder');
// Editor-Seite: Daten als JSON ohne ausführbares Skript, Palette, Vorlagenliste
Ansicht::$editorVorlage = (string)$vid;
$ed = Ansicht::seite('/editor', 'tok', [], Seite::vorlagen(), true, true, null, null);
check(str_contains($ed, '<script type="application/json" id="ed-daten">') && !str_contains($ed, '<script>x') && str_contains($ed, 'data-typ="mehrfach"') && str_contains($ed, 'id="ed-speichern"')
    && str_contains($ed, 'editor?vorlage=neu'), 'Editor-Seite');
$daten = json_decode(html_entity_decode(preg_replace('#^.*<script type="application/json" id="ed-daten">(.*?)</script>.*$#s', '$1', $ed)), true);
check(($daten['vorlage']['id'] ?? 0) === $vid && ($daten['vorlage']['version'] ?? 0) === 2 && count($daten['bloecke'] ?? []) === 8, 'Editor-Daten der gewählten Vorlage');
Ansicht::$editorVorlage = '';
// Vorlagenliste: Gruppen, Favoriten, zuletzt gewählt, Suche
check(Seite::gruppenVon(Seite::vorlage($vid)) === ['Administratives'], 'Gruppe aus der Dokumentart vorbelegt');
check(Seite::gruppenPruefen(' IGeL ,igel, Aufklärungen,, Haut & Haar') === 'IGeL, Aufklärungen, Haut & Haar', 'Gruppen bereinigt, doppelte entfernt');
wirft(fn() => Seite::gruppenPruefen('<b>'), 'Gruppe mit Sonderzeichen');
wirft(fn() => Seite::gruppenPruefen('a,b,c,d,e,f,g'), 'zu viele Gruppen');
Seite::vorlageSpeichern(['id' => $vid, 'art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'gruppen' => 'Administratives, Hautarzt', 'bloecke' => json_encode(Seite::bloeckeVon(Seite::vorlage($vid)))]);
check(Seite::vorlage($vid)['gruppen'] === 'Administratives, Hautarzt' && (int)Seite::vorlage($vid)['version'] === 2, 'Gruppen gespeichert, Fassung bleibt');
Seite::favorit($vid, true);
check(Seite::zuletzt()[0] === (int)$vg['vorlage_id'] || Seite::zuletzt() !== [], 'zuletzt gewählte Vorlagen');
$st = Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null);
check(str_contains($st, 'id="dok-suche"') && str_contains($st, 'data-us-abschnitt="fav" open') && str_contains($st, 'data-heim="g:Administratives"') && str_contains($st, 'class="us-korb"') && str_contains($st, 'class="us-sym"') && !str_contains($st, 'data-filter=') && str_contains($st, 'data-favorit="' . $vid . '" aria-pressed="true"') && str_contains($st, 'class="us-chips us-zuletzt"')
    && strpos($st, 'data-favorit="' . $vid . '"') < strpos($st, 'data-favorit="', strpos($st, 'data-favorit="' . $vid . '"') + 5), 'Startseite: Suche, Abschnitte, Favorit oben, Zuletzt, rechte Spalte');
// Symbol und Farbe je Vorlage: ohne Wahl das Symbol der Dokumentart, gewählt gilt die Wahl; Unbekanntes wird abgelehnt
check(Seite::aussehen(Seite::vorlage($vid)) === ['symbol' => 'schutz', 'farbe' => 0], 'Symbol nach Dokumentart');
Seite::vorlageSpeichern(['id' => $vid, 'art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'symbol' => 'spritze', 'farbe' => 7, 'bloecke' => json_encode(Seite::bloeckeVon(Seite::vorlage($vid)))]);
check(Seite::aussehen(Seite::vorlage($vid)) === ['symbol' => 'spritze', 'farbe' => 7] && (int)Seite::vorlage($vid)['version'] === 2, 'Symbol und Farbe gespeichert, Fassung bleibt');
check(str_contains(Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'class="us-sym pf-7"'), 'Symbol in der Farbe auf der Startseite');
wirft(fn() => Seite::vorlageSpeichern(['id' => $vid, 'art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'symbol' => 'gibt-es-nicht', 'bloecke' => json_encode(Seite::bloeckeVon(Seite::vorlage($vid)))]), 'unbekanntes Symbol');
wirft(fn() => Seite::vorlageSpeichern(['id' => $vid, 'art' => 'datenschutz', 'titel' => 'Bausteine', 'aktiv' => 1, 'farbe' => 21, 'bloecke' => json_encode(Seite::bloeckeVon(Seite::vorlage($vid)))]), 'unbekannte Farbe');
check(str_contains(Ansicht::seite('/editor', 'tok', [], Seite::vorlagen(), true, true, null, null), 'id="ed-symwahl"'), 'Editor: Symbolwahl');
// Am Pad blättern vom PC aus: nur für Vorgänge am Pad, nur Weiter/Zurück
wirft(fn() => Seite::padTaste((int)$vg['id'], 'ok'), 'OK vom PC aus gibt es nicht');
$pdoT = \PraxisherzSignatur\Speicher::pdo();
$amPad = (int)$pdoT->query("SELECT id FROM vorgaenge ORDER BY id DESC LIMIT 1")->fetchColumn();
$altStatus = (string)$pdoT->query("SELECT status FROM vorgaenge WHERE id=$amPad")->fetchColumn();
$pdoT->exec("UPDATE vorgaenge SET status='wartet' WHERE id=$amPad");
wirft(fn() => Seite::padTaste($amPad, 'weiter'), 'nicht am Pad');
$pdoT->exec("UPDATE vorgaenge SET status='am_pad' WHERE id=$amPad");
Seite::padTaste($amPad, 'weiter');
check($pdoT->query("SELECT fern FROM vorgaenge WHERE id=$amPad")->fetchColumn() === 'Weiter', 'Weiter für den Pad-Dienst vorgemerkt');
check(str_contains(Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'data-pad-taste="weiter"'), 'Knöpfe unter der Vorschau');
$pdoT->prepare("UPDATE vorgaenge SET status=?, fern='' WHERE id=$amPad")->execute([$altStatus]);
// Drucken vor und nach der Unterschrift: vorher sofort (ohne Vorgang), danach einmal von selbst, zweiter Druck nur auf Wunsch
$auftraege = [];
file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'Praxisdrucker', 'description' => 'Test', 'state' => 'idle']]]));
$lp = function (array $args, string $daten) use (&$auftraege) { $auftraege[] = ['args' => $args, 'daten' => $daten]; return ['code' => 0, 'output' => 'request id is Praxisdrucker-' . count($auftraege) . ' (1 file(s))', 'stderr' => '']; };
$kd = new PraxisherzModul('signatur', ['PRAXISHERZ_DRUCKER' => rawurlencode(json_encode(['buero' => 'Praxisdrucker']))], "$dir/verb", "$dir/schl", "$dir/drucker.json", $lp);
$ohne = new PraxisherzModul('signatur', ['X' => '1'], "$dir/verb", "$dir/schl", "$dir/drucker.json", $lp);
$dvid = (int)$pdoT->query("SELECT id FROM vorlagen WHERE aktiv=1 ORDER BY id LIMIT 1")->fetchColumn();
$vorZahl = (int)$pdoT->query('SELECT COUNT(*) FROM vorgaenge')->fetchColumn();
\PraxisherzSignatur\Druck::vorher($kd, ['vorlage_id' => (string)$dvid, 'patient' => 'Max Mustermann', 'geburtsdatum' => '01.02.1970']);
check(count($auftraege) === 1 && str_starts_with($auftraege[0]['daten'], '%PDF-') && in_array('Praxisdrucker', $auftraege[0]['args'], true), 'Vorher: Dokument sofort am Praxisdrucker');
check(!str_contains(implode(' ', $auftraege[0]['args']), 'Mustermann'), 'Druckauftrag ohne Patientennamen im Titel');
check((int)$pdoT->query('SELECT COUNT(*) FROM vorgaenge')->fetchColumn() === $vorZahl, 'Vorher drucken legt keinen Vorgang an');
try { \PraxisherzSignatur\Druck::vorher($ohne, ['vorlage_id' => (string)$dvid, 'patient' => 'Max Mustermann']); check(false, 'ohne Praxisdrucker'); } catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'kein Praxisdrucker'), 'Meldung ohne Praxisdrucker'); }
\PraxisherzSignatur\Druck::$pdfNachbau = fn(array $d): string => "%PDF-1.4 Entwurf " . $d['titel'];
$dv = Seite::vorgangAnlegen(['vorlage_id' => (string)$dvid, 'patient' => 'Max Mustermann', 'druck_vorher' => '1', 'druck_nachher' => '1', 'pad_id' => (string)($pdoT->query('SELECT id FROM pads WHERE aktiv=1 LIMIT 1')->fetchColumn() ?: 0)], 'test');
$zv = Seite::vorgang($dv);
check((int)$zv['druck_nachher'] === 1 && (int)$zv['druck_vorher'] === 0, 'Danach als Haken am Vorgang, Vorher ist kein Haken mehr');
check(\PraxisherzSignatur\Druck::vorgang($kd, $dv) === 'vor' && count($auftraege) === 2, 'Offener Vorgang: Dokument zum Mitlesen');
wirft(fn() => \PraxisherzSignatur\Druck::vorgang($kd, $dv), 'zweiter Druck ohne Bestätigung');
\PraxisherzSignatur\Druck::vorgang($kd, $dv, true);
check(count($auftraege) === 3, 'zweiter Druck mit Bestätigung');
check((int)Seite::vorgang($dv)['druck_nachher'] === 0, 'Vorher gedruckt: danach nicht von selbst noch einmal');
\PraxisherzSignatur\Druck::danachSetzen($dv, true);
check(\PraxisherzSignatur\Druck::lauf($kd) === [] && \PraxisherzSignatur\Druck::offen() === 0, 'vor der Unterschrift druckt der Lauf nichts');
$pdoT->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=? WHERE id=?")->execute([time(), $dv]);
check(\PraxisherzSignatur\Druck::lauf($kd) === [] && count($auftraege) === 3, 'ohne PDF wartet der Lauf');
@mkdir("$dir/unterschriften", 0700);
file_put_contents("$dir/unterschriften/$dv.pdf", '%PDF-1.4 unterschrieben');
\PraxisherzSignatur\Druck::merken($kd);
check(count(\PraxisherzSignatur\Druck::lauf($ohne)) === 1 && count($auftraege) === 4 && $auftraege[3]['daten'] === '%PDF-1.4 unterschrieben', 'Danach: unterschriebenes PDF von selbst, im Hintergrund mit gemerktem Drucker');
check(\PraxisherzSignatur\Druck::lauf($kd) === [] && count($auftraege) === 4, 'Danach nur einmal');
// Zwei Anmeldeplätze: Der Druck nach der Unterschrift geht an den Drucker des PCs, an dem der Vorgang angelegt wurde – auch vom Pad-Dienst oder von einem anderen PC aus
$pcA = 'a1a1a1a1a1a1a1a1'; $pcB = 'b2b2b2b2b2b2b2b2';
mkdir("$dir/platz"); mkdir("$dir/verb2");
file_put_contents("$dir/verb2/signatur.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/platz"]]));
$standD = static fn(array $pcs) => file_put_contents("$dir/platz/drucker.json", json_encode(['format' => 1, 'alle' => ['buero' => 'A4-1', 'bon' => '', 'etikett' => ''], 'mehrere' => ['buero'], 'drucker' => new stdClass(), 'pcs' => $pcs]));
$standD([$pcB => ['name' => 'Anmeldung 2', 'buero' => 'A4-2']]);
file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'A4-1', 'description' => 'Test', 'state' => 'idle'], ['name' => 'A4-2', 'description' => 'Test', 'state' => 'idle']]]));
$anfrage = static fn(string $pc, array $kopf) => new PraxisherzModul('signatur', ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode(json_encode(['id' => $pc, 'name' => $pc])), 'PRAXISHERZ_DRUCKER' => rawurlencode(json_encode($kopf + ['mehrere' => ['buero']]))], "$dir/verb2", "$dir/schl", "$dir/drucker.json", $lp);
$anA = $anfrage($pcA, ['buero' => 'A4-1']);
$anB = $anfrage($pcB, ['buero' => 'A4-2', 'alle' => ['buero' => 'A4-1']]);
$dienst = new PraxisherzModul('signatur', ['X' => '1'], "$dir/verb2", "$dir/schl", "$dir/drucker.json", $lp);
\PraxisherzSignatur\Druck::merken($anB);
check(Seite::einstellung('drucker_buero') === 'A4-1', 'gemerkt wird der Drucker für alle, nicht der von Anmeldung 2');
$faellig = static function (string $pc) use ($pdoT, $dv): void { $pdoT->prepare("UPDATE vorgaenge SET platz=?, gedruckt_nach=0, druck_nachher=1, meldung='' WHERE id=?")->execute([$pc, $dv]); };
$ziel = static function () use (&$auftraege): string { return end($auftraege)['args'][2]; };
foreach ([[$pcB, $dienst, 'A4-2', 'Pad-Dienst'], [$pcB, $anA, 'A4-2', 'Seite an Anmeldung 1'], [$pcA, $anB, 'A4-1', 'Vorgang von Anmeldung 1, Seite an Anmeldung 2'], ['', $anB, 'A4-1', 'Tablet ohne PC'], ['c3c3c3c3c3c3c3c3', $dienst, 'A4-1', 'entfernter PC']] as [$pc, $wer, $soll, $was]) {
    $faellig($pc);
    \PraxisherzSignatur\Druck::lauf($wer);
    check($ziel() === $soll, $was . ': ' . $ziel());
}
\PraxisherzSignatur\Druck::vorgang($anB, $dv, true);
check($ziel() === 'A4-2', 'Knopf am Vorgang druckt an dem PC, an dem geklickt wird');
$standD([$pcB => ['name' => 'Anmeldung 2', 'buero' => 'Weg']]);
$faellig($pcB); $vorher = count($auftraege);
\PraxisherzSignatur\Druck::lauf($dienst);
check(count($auftraege) === $vorher && str_contains((string)Seite::vorgang($dv)['meldung'], 'Drucker „Weg“ ist in Praxisherz nicht eingerichtet'), 'entfernter Drucker: Meldung am Vorgang, kein Druck woanders');
$pdoT->prepare("UPDATE vorgaenge SET platz='', gedruckt_nach=?, meldung='' WHERE id=?")->execute([time(), $dv]);
@unlink("$dir/platz/drucker.json"); @unlink("$dir/verb2/signatur.json"); @rmdir("$dir/platz"); @rmdir("$dir/verb2");
$seiteD = Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null);
check(str_contains($seiteD, 'data-dw-vor') && str_contains($seiteD, 'data-dw-nach') && !str_contains($seiteD, 'name="druck_vorher"'), 'Drucker-Knopf in der rechten Spalte');
check(str_contains($seiteD, 'data-druck="' . $dv . '"') && str_contains($seiteD, 'Noch einmal drucken?'), 'Drucker am Vorgang fragt vor dem zweiten Druck');
Seite::einstellungSetzen('druck_nachher', '1');
check(str_contains(Ansicht::seite('/', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'data-dw-nach aria-pressed="true"'), 'Vorwahl Danach aus den Einstellungen');
Seite::einstellungSetzen('druck_nachher', '');
\PraxisherzSignatur\Druck::$pdfNachbau = null;
@unlink("$dir/unterschriften/$dv.pdf"); @unlink("$dir/drucker.json"); @rmdir("$dir/druck");
Ansicht::$editorVorlage = (string)$vid;
$ed2 = Ansicht::seite('/editor', 'tok', [], Seite::vorlagen(), true, true, null, null);
check(str_contains($ed2, 'id="ed-vsuche"') && str_contains($ed2, 'class="ed-vgkopf">Administratives') && str_contains($ed2, 'id="ed-gruppen"') && str_contains($ed2, '<option value="Hautarzt">'), 'Editor: Suche, Gruppen');
Ansicht::$editorVorlage = '';
Seite::favorit($vid, false);
wirft(fn() => Seite::favorit(999999, true), 'Favorit unbekannter Vorlage');
// Export und Import: Datei mit Bildern, Import legt neue Vorlagen an (Titel mit „(Import)“), alles geprüft
$bildName = Bausteine::bildSpeichern($png);
$mitBild = Seite::vorlageSpeichern(['art' => 'aufklaerung', 'titel' => 'Export-Test', 'aktiv' => 1, 'gruppen' => 'Aufklärungen', 'kuerzel' => 'AUFK',
    'bloecke' => json_encode([['typ' => 'text', 'text' => 'Hallo {{patient}}'], ['typ' => 'bild', 'datei' => $bildName], ['typ' => 'ankreuz', 'text' => 'Ja', 'akte' => 'OK: {{antwort}}']])]);
$exp = Seite::vorlagenExport([$mitBild]);
$ed = json_decode($exp, true);
check($ed['format'] === Seite::EXPORT_FORMAT && count($ed['vorlagen']) === 1 && isset($ed['bilder'][$bildName]) && !str_contains($exp, 'Max Mustermann'), 'Export mit Bild, ohne Patientendaten');
check(count(json_decode(Seite::vorlagenExport(), true)['vorlagen']) === count(Seite::vorlagen()), 'alle exportieren');
foreach (glob(Speicher::$data . '/bilder/*') ?: [] as $f) @unlink($f);
$anz = count(Seite::vorlagen());
$neuTitel = Seite::vorlagenImport($exp);
check($neuTitel === ['Export-Test (Import)'] && count(Seite::vorlagen()) === $anz + 1, 'Import legt neue Vorlage an');
$imp = null; foreach (Seite::vorlagen() as $x) if ($x['titel'] === 'Export-Test (Import)') $imp = $x;
$ib = Seite::bloeckeVon($imp);
check($imp['gruppen'] === 'Aufklärungen' && $imp['kuerzel'] === 'AUFK' && Bausteine::bildPfad($ib[1]['datei']) !== null && $ib[2]['akte'] === 'OK: {{antwort}}', 'Import: Gruppen, Kürzel, Bild, Akteneintrag');
check(Seite::vorlagenImport($exp) === ['Export-Test (Import 2)'], 'zweiter Import: eigener Titel');
$kaputt = $ed; $kaputt['vorlagen'][] = ['titel' => 'Böse', 'art' => 'sonstige', 'bloecke' => [['typ' => 'text', 'text' => '{{geheim}}']]];
$anz = count(Seite::vorlagen());
wirft(fn() => Seite::vorlagenImport(json_encode($kaputt)), 'Import mit ungültigem Baustein');
check(count(Seite::vorlagen()) === $anz, 'Import: alles oder nichts');
wirft(fn() => Seite::vorlagenImport('{"format":"anders"}'), 'fremde Datei');
$ohneBild = $ed; $ohneBild['bilder'] = [];
wirft(fn() => Seite::vorlagenImport(json_encode($ohneBild)), 'Bild fehlt');
foreach (glob(Speicher::$data . '/bilder/*') ?: [] as $f) @unlink($f); @rmdir(Speicher::$data . '/bilder');
// Signatur 4: Vorlage je IGeL-Leistung, Einwilligungen mit Ablauf, zweite Unterschrift
$fest4 = Seite::festeVorlageId();
$reise = Seite::vorlageSpeichern(['art' => 'igel', 'titel' => 'Reiseimpfung', 'aktiv' => 1, 'leistungen' => ' 5855 , Reiseberatung,5855', 'bloecke' => json_encode([['typ' => 'text', 'text' => 'Reise {{patient}}']])]);
check(Seite::vorlage($reise)['leistungen'] === '5855, Reiseberatung', 'IGeL-Leistungen bereinigt');
check(Seite::vorlageFuerLeistungen([['code' => '5855', 'label' => 'x']]) === $reise && Seite::vorlageFuerLeistungen([['code' => '', 'label' => 'reiseberatung']]) === $reise
    && Seite::vorlageFuerLeistungen([['code' => '1', 'label' => 'Ultraschall']]) === $fest4, 'Vorlage je Leistung, sonst Standard');
$stIgel = Ansicht::seite('/', 'tok', [], Seite::vorlagen(), true, true, null, null);
check(str_contains($stIgel, 'data-leistungen="5855|reiseberatung"') && str_contains($stIgel, 'value="' . $fest4 . '" data-art="igel"') && str_contains($stIgel, 'data-standard="1"'), 'Startseite: Leistungen und Standard für die Auswahl');
wirft(fn() => Seite::leistungenListe(str_repeat('a', 81)), 'zu lange Leistung');
// Einwilligung mit Ablauf
check(Seite::einwilligungMonate() === 24, 'Standard 24 Monate');
Seite::einwilligungMonateSetzen('12');
check(Seite::einwilligungMonate() === 12, 'Monate gespeichert');
wirft(fn() => Seite::einwilligungMonateSetzen('0'), 'Monate 0');
$ds = Seite::vorlageSpeichern(['art' => 'datenschutz', 'titel' => 'Datenschutz neu', 'aktiv' => 1, 'bloecke' => json_encode([['typ' => 'text', 'text' => 'DS']])]);
check((int)Seite::vorlage($ds)['ablauf'] === 1, 'Datenschutz: Einwilligung mit Ablauf vorbelegt');
$padE = (int)(Seite::pads(true)[0]['id'] ?? 0);
$ew = Seite::vorgangAnlegen(['vorlage_id' => $ds, 'patient' => 'Max  Mustermann', 'geburtsdatum' => '01.02.1970', 'pad_id' => $padE], 'x', $praxis);
check(str_starts_with(Seite::vorgang($ew)['patient_schluessel'], 'h:') && !str_contains(Seite::vorgang($ew)['patient_schluessel'], 'Muster'), 'Schlüssel ohne Klartext');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=? WHERE id=?")->execute([strtotime('2026-01-15 10:00'), $ew]);
Seite::einwilligungMerken(Seite::vorgang($ew));
Seite::einwilligungMerken(Seite::vorgang($ew));
$hash = Speicher::pdo()->query("SELECT nummer_hash, person_hash FROM einwilligungen WHERE vorgang_id = $ew")->fetch(PDO::FETCH_NUM);
check($hash === \PraxisherzSignatur\Karte::vomVorgang(Seite::vorgang($ew)) && $hash[1] !== '', 'Einwilligung mit Prüfwerten für die Patientenkarte');
$liste = Seite::einwilligungen(Seite::patientSchluessel('', 'max mustermann', '01.02.1970'), strtotime('2026-06-01'));
check(count($liste) === 1 && $liste[0]['vorlage_id'] === $ds && $liste[0]['gueltig'] && date('Y-m-d', $liste[0]['bis']) === '2027-01-15', 'Einwilligung gültig bis (12 Monate)');
check(!Seite::einwilligungen(Seite::patientSchluessel('', 'max mustermann', '01.02.1970'), strtotime('2027-02-01'))[0]['gueltig'], 'danach abgelaufen');
check(Seite::patientSchluessel('', 'Max', '') === '' && Seite::patientSchluessel('p-7', 'x', '') === 'p:p-7', 'Schlüssel nur mit Geburtsdatum oder T2med-ID');
$einst = Ansicht::seite('/einstellungen', 'tok', [], Seite::vorlagen(), true, true, null, null, null, null);
check(str_contains($einst, 'value="einwilligung-zeit"') && str_contains($einst, 'value="12"'), 'Einstellung Gültigkeit');
Seite::aufraeumen(strtotime('2028-02-01'));
check(Seite::einwilligungen(Seite::patientSchluessel('', 'max mustermann', '01.02.1970')) === [], 'ein Jahr nach Ablauf gelöscht');
// Zweite Unterschrift: Fassung steigt, Vorgang übernimmt die Bezeichnung
$auf = Seite::vorlageSpeichern(['art' => 'aufklaerung', 'titel' => 'Aufklärung OP', 'aktiv' => 1, 'bloecke' => json_encode([['typ' => 'text', 'text' => 'OP']])]);
Seite::vorlageSpeichern(['id' => $auf, 'art' => 'aufklaerung', 'titel' => 'Aufklärung OP', 'aktiv' => 1, 'zweite' => 'Ärztin/Arzt', 'bloecke' => json_encode(Seite::bloeckeVon(Seite::vorlage($auf)))]);
check(Seite::vorlage($auf)['zweite'] === 'Ärztin/Arzt' && (int)Seite::vorlage($auf)['version'] === 2, 'zweite Unterschrift: neue Fassung');
check(Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $auf, 'patient' => 'K', 'pad_id' => $padE], 'x', $praxis))['zweite'] === 'Ärztin/Arzt', 'Vorgang mit zweiter Unterschrift');
$ex4 = json_decode(Seite::vorlagenExport([$reise]), true)['vorlagen'][0];
check($ex4['leistungen'] === '5855, Reiseberatung' && $ex4['sprache'] === 'de', 'Export mit Leistungen und Sprache');
// Übersetzung (DeepL, nachgebaut): Platzhalter und Auszeichnung geschützt, Zeilenanfänge bleiben, Ergebnis inaktiv zum Prüfen
check(\PraxisherzSignatur\Uebersetzung::schuetzen('Hallo {{patient}}, **bitte** *lesen* & __jetzt__ <x>') === 'Hallo <ph>{{patient}}</ph>, <b>bitte</b> <i>lesen</i> &amp; <u>jetzt</u> &lt;x&gt;', 'Text geschützt');
check(\PraxisherzSignatur\Uebersetzung::zurueck('Hello <ph>{{patient}}</ph>, <b>please</b> <i>read</i> &amp; <u>now</u> &lt;x&gt;') === 'Hello {{patient}}, **please** *read* & __now__ <x>', 'zurück in Klartext');
$deepl = new class(['api_key' => '0000-beispiel:fx', 'url' => 'https://api-free.deepl.example.org/v2']) extends \PraxisherzSignatur\Uebersetzung {
    public array $koerper = []; public int $status = 200;
    protected function anfrage(string $koerper): array {
        $this->koerper[] = $koerper;
        preg_match_all('/(?:^|&)text=([^&]*)/', $koerper, $m);
        return ['status' => $this->status, 'body' => ['translations' => array_map(fn($t) => ['text' => 'EN:' . rawurldecode($t)], $m[1])]];
    }
};
$quelle = Seite::vorlageSpeichern(['art' => 'aufklaerung', 'titel' => 'Aufklärung Haut', 'aktiv' => 1, 'kuerzel' => 'HAUT', 'akte' => '', 'bloecke' => json_encode([
    ['typ' => 'text', 'text' => "# Kopf\n- Punkt für {{patient}}\nNormal **fett**"], ['typ' => 'einzel', 'frage' => 'Befund?', 'optionen' => ['Post', 'Mail'], 'akte' => 'Befund: {{antwort}}'],
    ['typ' => 'ankreuz', 'text' => 'Ja, einverstanden']])]);
$enId = $deepl->vorlage($quelle, 'en');
$en = Seite::vorlage($enId); $eb = Seite::bloeckeVon($en);
check($en['sprache'] === 'en' && (int)$en['original'] === $quelle && (int)$en['aktiv'] === 0 && $en['titel'] === 'EN:Aufklärung Haut (Englisch)' && $en['kuerzel'] === 'HAUT', 'Sprachfassung inaktiv mit Verweis');
check($eb[0]['text'] === "# EN:Kopf\n- EN:Punkt für {{patient}}\nEN:Normal **fett**" && $eb[1]['optionen'] === ['EN:Post', 'EN:Mail'] && $eb[1]['akte'] === 'Befund: {{antwort}}' && $eb[2]['text'] === 'EN:Ja, einverstanden', 'Bausteine übersetzt, Akte deutsch');
check(str_contains($deepl->koerper[0], 'target_lang=EN-GB') && str_contains($deepl->koerper[0], 'tag_handling=xml') && str_contains($deepl->koerper[0], 'ignore_tags=ph') && !str_contains($deepl->koerper[0], 'Mustermann'), 'Anfrage an DeepL ohne Patientendaten');
check($deepl->vorlage($quelle, 'en') === $enId, 'erneutes Übersetzen erneuert dieselbe Fassung');
wirft(fn() => $deepl->vorlage($enId, 'tr'), 'Sprachfassung nicht weiter übersetzen');
wirft(fn() => $deepl->vorlage($quelle, 'xx'), 'unbekannte Sprache');
$deepl->status = 456;
$lauf = function (callable $f): string { try { $f(); } catch (RuntimeException $e) { return $e->getMessage(); } return ''; };
check(str_contains($lauf(fn() => $deepl->vorlage($quelle, 'tr')), 'Zeichenkontingent'), 'Kontingent aufgebraucht');
check(str_contains($lauf(fn() => (new \PraxisherzSignatur\Uebersetzung([]))->texte(['a'], 'en')), 'nicht eingerichtet'), 'ohne Verbindung');
Seite::vorlageSpeichern(['id' => $enId, 'art' => 'aufklaerung', 'titel' => $en['titel'], 'aktiv' => 1, 'bloecke' => json_encode($eb)]);
$stSp = Ansicht::seite('/', 'tok', [], Seite::vorlagen(), true, true, null, null);
check(str_contains($stSp, 'class="us-sprache" data-fuer="' . $quelle . '"') && str_contains($stSp, '<option value="' . $enId . '">Englisch</option>') && !str_contains($stSp, 'name="vorlage_id" value="' . $enId . '"'), 'Startseite: Sprachfassung als Auswahl an der deutschen Vorlage');
$vgEn = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $enId, 'patient' => 'Max Mustermann', 'pad_id' => $padE], 'x', $praxis));
check($vgEn['sprache'] === 'en' && str_contains($vgEn['text'], 'EN:Punkt für Max Mustermann'), 'Vorgang in der Sprachfassung');
Ansicht::$editorVorlage = (string)$enId;
$edEn = json_decode(html_entity_decode(preg_replace('#^.*<script type="application/json" id="ed-daten">(.*?)</script>.*$#s', '$1', Ansicht::seite('/editor', 'tok', [], Seite::vorlagen(), true, true, null, null))), true);
check($edEn['vorlage']['sprache'] === 'en' && count($edEn['fassungen']) === 2, 'Editor kennt die Fassungen');
Ansicht::$editorVorlage = '';

// Anrede-Platzhalter
$at = Seite::vorlageSpeichern(['art' => 'sonstige', 'titel' => 'Anrede-Test', 'text' => '{{briefanrede}}|{{anrede}}|{{vorname}}|{{nachname}}', 'aktiv' => 1]);
$an = fn(array $x) => Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann'] + $x, 'x', $praxis))['text'];
check($an(['geschlecht' => 'male', 'vorname' => 'Max', 'nachname' => 'Mustermann']) === 'Sehr geehrter Herr Mustermann|Herr|Max|Mustermann', 'Briefanrede Herr');
check($an(['geschlecht' => 'female', 'vorname' => 'Erika', 'nachname' => 'Musterfrau']) === 'Sehr geehrte Frau Musterfrau|Frau|Erika|Musterfrau', 'Briefanrede Frau');
check($an(['geschlecht' => 'other', 'vorname' => 'Alex', 'nachname' => 'Beispiel']) === 'Guten Tag Alex Beispiel|…|Alex|Beispiel', 'Briefanrede neutral');
check($an([]) === 'Guten Tag Max Mustermann|…|Max|Mustermann', 'Namen aus dem Gesamtnamen');
wirft(fn() => $an(['geschlecht' => 'x']), 'ungültiges Geschlecht');

// In T2med übernehmen (nur Telefon/E-Mail, nur auf Knopfdruck, nach der Unterschrift)
$fake = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']) extends Fhir {
    public array $aufrufe = []; public int $putStatus = 200; public ?array $patient = null;      // geschriebener Stand des Patienten
    public int $postStatus = 201; public ?array $postAntwort = null;
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = 'https://fhir.t2med.de/StructureDefinition/FhirApiPatient|1.0.0'): array {
        $this->aufrufe[] = [$methode, $url, $token, $mehr, $body, $profil];
        if ($methode === 'POST') return ['status' => $this->postStatus, 'body' => $this->postAntwort];
        if ($methode === 'PUT' && $this->putStatus === 200) $this->patient = $body;
        if ($methode === 'GET') return ['status' => 200, 'body' => $this->patient ?? ['resourceType' => 'Patient', 'id' => 'p1', 'meta' => ['versionId' => 'abc/_history/4'], 'address' => [['city' => 'Stuttgart']],
            'telecom' => [['system' => 'phone', 'value' => '0711 1', 'use' => 'home'], ['system' => 'email', 'value' => 'alt@example.invalid', 'use' => 'work']]]];
        return ['status' => $this->putStatus, 'body' => null];
    }
};
Start::anlegen($eingabe, $fhir, 'praxisherz.example.org', time());
$kid2 = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann', 'patient_id' => 'p1', 'telefon_alt' => '0711 1234', 'email_alt' => 'max@example.invalid',
    'telefon' => '0711 9999', 'email' => 'max@example.invalid', 'kontakt_uebernehmen' => '1'], 'x', $praxis, 'kontext-1');
$k2 = Seite::vorgang($kid2);
check($k2['kontakt_status'] === 'offen' && json_decode($k2['kontakt_neu'], true) === ['telefon' => '0711 9999', 'email' => ''], 'Nur geänderte Angaben vorgemerkt');
wirft(fn() => Seite::kontaktUebernehmen($kid2, $fake), 'vor der Unterschrift keine Übernahme');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben' WHERE id=?")->execute([$kid2]);
check(Seite::kontaktUebernehmen($kid2, $fake) === 'Telefon in T2med übernommen.', 'Übernahme meldet Telefon');
$put = $fake->aufrufe[1];
check($put[0] === 'PUT' && $put[2] === 'tok' && in_array('If-Match: W/"4"', $put[3], true) && $put[4]['address'] === [['city' => 'Stuttgart']] && $put[4]['telecom'][0]['value'] === '0711 9999' && $put[4]['telecom'][1]['value'] === 'alt@example.invalid', 'PUT mit If-Match, Rest unverändert');
check(Seite::vorgang($kid2)['kontakt_status'] === 'geschrieben', 'Status geschrieben');
$ohneHaken = Seite::vorgang(Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann', 'patient_id' => 'p1', 'telefon' => '0711 5', 'telefon_alt' => '0711 6'], 'x', $praxis, 'kontext-1'));
check($ohneHaken['kontakt_status'] === '', 'Ohne Häkchen nichts vorgemerkt');
$kid3 = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann', 'patient_id' => 'p1', 'email' => 'neu@example.invalid', 'email_alt' => 'x@example.invalid', 'kontakt_uebernehmen' => '1'], 'x', $praxis, 'kontext-1');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben' WHERE id=?")->execute([$kid3]);
$fake->putStatus = 409; $fake->patient = null; $fake->aufrufe = [];
$t = Seite::kontaktUebernehmen($kid3, $fake);
$v3 = Seite::vorgang($kid3);
check($v3['kontakt_status'] === 'frage' && $t === 'In T2med hat sich die Angabe inzwischen geändert. In T2med steht: alt@example.invalid. Ersetzen durch neu@example.invalid?' && count($fake->aufrufe) === 3, "Versionskonflikt: Rückfrage mit frischem Stand: $t");
$liste = Ansicht::seite('/vorgaenge', 'tok', [$v3], [], true, true, null, null);
check(str_contains($liste, 'In T2med steht: alt@example.invalid') && preg_match_all('/name="wahl" value="(\w+)"[^>]*>([^<]+)</', $liste, $m) === 3 && array_combine($m[1], $m[2]) === \PraxisherzKontaktFrage::ANTWORTEN, 'Rückfrage mit drei Antworten in der Liste');
wirft(fn() => Seite::kontaktUebernehmen($kid3, $fake, wahl: 'quatsch'), 'nur die drei Antworten');
wirft(fn() => Seite::kontaktUebernehmen($kid2, $fake, wahl: 'ersetzen'), 'ohne offene Frage keine Antwort');
// In T2med steht inzwischen wieder etwas anderes als angezeigt: noch einmal fragen, nichts schreiben
$fake->putStatus = 200; $fake->aufrufe = [];
$fake->patient = ['resourceType' => 'Patient', 'id' => 'p1', 'telecom' => [['system' => 'email', 'value' => 'anders@example.invalid']]];
check(str_contains(Seite::kontaktUebernehmen($kid3, $fake, wahl: 'ersetzen'), 'steht: anders@example.invalid') && array_column($fake->aufrufe, 0) === ['GET'] && Seite::vorgang($kid3)['kontakt_status'] === 'frage', 'anderer Stand als angezeigt');
check(Seite::kontaktUebernehmen($kid3, $fake, wahl: 'ersetzen') === 'E-Mail in T2med übernommen.' && $fake->patient['telecom'][0]['value'] === 'neu@example.invalid' && Seite::vorgang($kid3)['kontakt_status'] === 'geschrieben', '„Ersetzen“');
// Ohne Versionsnummer fragt auch der erste Klick; „Zusätzlich eintragen“ und „Nicht ändern“
$frage = static function () use ($at, $padT, $praxis, $fake): int {
    $id = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann', 'patient_id' => 'p1', 'email' => 'zwei@example.invalid', 'email_alt' => 'x@example.invalid', 'kontakt_uebernehmen' => '1'], 'x', $praxis, 'kontext-1');
    Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben' WHERE id=?")->execute([$id]);
    $fake->patient = ['resourceType' => 'Patient', 'id' => 'p1', 'telecom' => [['system' => 'email', 'value' => 'eins@example.invalid']]]; $fake->aufrufe = [];
    check(Seite::kontaktUebernehmen($id, $fake) === 'In T2med steht: eins@example.invalid. Ersetzen durch zwei@example.invalid?' && array_column($fake->aufrufe, 0) === ['GET'], 'ohne Versionsnummer: fragen, nichts schreiben');
    return $id;
};
Seite::kontaktUebernehmen($frage(), $fake, wahl: 'zusatz');
check(array_column($fake->patient['telecom'], 'value') === ['eins@example.invalid', 'zwei@example.invalid'], '„Zusätzlich eintragen“');
$kn = $frage(); $fake->aufrufe = [];
check(Seite::kontaktUebernehmen($kn, $fake, wahl: 'nicht') === 'In T2med bleibt es, wie es ist.' && $fake->aufrufe === [] && Seite::vorgang($kn)['kontakt_status'] === '', '„Nicht ändern“');
$fake->patient = null;
wirft(fn() => $fake->kontaktSchreiben('../x', 'tok', '0711 1', ''), 'ungültige Patienten-ID');
$fake->aufrufe = [];
check($fake->kontaktSchreiben('p1', 'tok', '0711 1', 'alt@example.invalid') === ['telefon' => false, 'email' => false] && count($fake->aufrufe) === 1, 'Unveränderte Werte: kein PUT');

// Fester IGeL-Vertrag: Art/Aktiv fest, Text änderbar.
$fest = Seite::festeVorlageId();
check($fest > 0, 'fester IGeL-Vertrag vorhanden');
Seite::vorlageSpeichern(['id' => $fest, 'art' => 'sonstige', 'titel' => 'IGeL neu', 'text' => 'Neuer Text {{patient}}', 'aktiv' => '']);
$fv = Seite::vorlage($fest);
check($fv['art'] === 'igel' && (int)$fv['aktiv'] === 1 && $fv['text'] === 'Neuer Text {{patient}}', 'fester IGeL-Vertrag: Text änderbar, Art und Aktiv bleiben');

// Ablage in T2med: direkt (Start aus T2med) oder über die Kasse (Austauschordner); ohne Weg „manuell“.
\PraxisherzSignatur\Ablage::$austausch = $dir . '/austausch';
mkdir($dir . '/austausch', 0770);
@mkdir($dir . '/unterschriften', 0700);
$neuerSignierter = function (string $kontext, string $quelle = '', string $ref = '') use ($at, $padT, $praxis, $dir): int {
    $id = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann'], 'x', $praxis, $kontext);
    Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=?, quelle=?, quelle_ref=?, ablage='' WHERE id=?")->execute([1795000000, $quelle, $ref, $id]);
    file_put_contents("$dir/unterschriften/$id.pdf", "%PDF-1.4 erfunden $id");
    return $id;
};
$direkt = $neuerSignierter('kontext-1');
$ueberKasse = $neuerSignierter('', 'kasse', 'visit_abc-1');
$ohne = $neuerSignierter('');
$ohnePdf = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann'], 'x', $praxis, 'kontext-1');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', ablage='' WHERE id=?")->execute([$ohnePdf]);
check(\PraxisherzSignatur\Ablage::offen(), 'Ablage offen');
$fake->aufrufe = [];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$post = array_values(array_filter($fake->aufrufe, fn($a) => $a[0] === 'POST'));
check(count($post) === 1 && str_ends_with($post[0][1], '/DocumentReference') && $post[0][5] === '' && $post[0][2] === 'tok', 'Direkt: ein POST DocumentReference mit dem Token');
$res = $post[0][4];
check($res['resourceType'] === 'DocumentReference' && $res['meta']['profile'] === [Fhir::ANHANG] && $res['identifier'][0] === ['system' => Fhir::KONTEXT, 'value' => 'kontext-1']
    && $res['content'][0]['attachment']['contentType'] === 'application/pdf' && base64_decode($res['content'][0]['attachment']['data']) === "%PDF-1.4 erfunden $direkt"
    && $res['description'] === 'Anrede-Test (unterschrieben)' && $res['content'][0]['attachment']['title'] === 'Anrede-Test.pdf', 'Aufbau der DocumentReference');
check(Seite::vorgang($direkt)['status'] === 'uebertragen' && Seite::vorgang($direkt)['ablage'] === 'erledigt', 'direkt abgelegt');
check(Seite::vorgang($ueberKasse)['ablage'] === 'an_kasse' && is_file("$dir/austausch/an-kasse/$ueberKasse.pdf"), 'an die Kasse übergeben');
$auftrag = json_decode((string)file_get_contents("$dir/austausch/an-kasse/$ueberKasse.json"), true);
check($auftrag['vorgang'] === $ueberKasse && $auftrag['ref'] === 'visit_abc-1' && $auftrag['zeit'] === 1795000000 && (fileperms("$dir/austausch/an-kasse/$ueberKasse.json") & 0777) === 0660, 'Auftrag für die Kasse (0660)');
check(Seite::vorgang($ohne)['ablage'] === 'manuell' && Seite::vorgang($ohne)['status'] === 'unterschrieben', 'ohne Weg: manuell');
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', [Seite::vorgang($ohne)], [], true, true, null, null), 'Nicht in der Akte, weil die Patientennummer fehlt.'), 'ohne Weg: Grund in der Liste');
check(Seite::vorgang($ohnePdf)['ablage'] === '', 'ohne PDF noch warten');
// Kontaktdaten gehen mit der Ablage von selbst nach T2med, wenn beim Anlegen angehakt (ohne Extra-Knopf)
$fake->putStatus = 200;
$mitKontakt = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann', 'patient_id' => 'p1', 'telefon_alt' => '0711 1234', 'telefon' => '0711 4242', 'kontakt_uebernehmen' => '1'], 'x', $praxis, 'kontext-1');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=?, ablage='' WHERE id=?")->execute([1795000000, $mitKontakt]);
file_put_contents("$dir/unterschriften/$mitKontakt.pdf", "%PDF-1.4 erfunden $mitKontakt");
$fake->aufrufe = [];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$puts = array_values(array_filter($fake->aufrufe, fn($a) => $a[0] === 'PUT'));
check(Seite::vorgang($mitKontakt)['ablage'] === 'erledigt' && Seite::vorgang($mitKontakt)['kontakt_status'] === 'geschrieben' && count($puts) === 1 && $puts[0][4]['telecom'][0]['value'] === '0711 4242', 'Kontaktdaten mit der Ablage übernommen');
// Rechnungsversand: Einzelauswahl mit Bedeutung je Möglichkeit; die Wahl geht nach der Unterschrift an die Kasse (versand/<kennung>.json).
$rvB = Bausteine::pruefen([['typ' => 'einzel', 'frage' => 'Wie möchten Sie Rechnungen erhalten?', 'optionen' => ['Per Brief', '', 'Brief und Kopie', 'Per E-Mail', 'Egal'], 'versand' => ['post', 'x', 'postdup', 'email', 'unsinn']],
    ['typ' => 'mehrfach', 'frage' => 'F', 'optionen' => ['a', 'b'], 'versand' => ['post', 'email']], ['typ' => 'einzel', 'frage' => 'G', 'optionen' => ['a', 'b'], 'versand' => ['', 'quatsch']]]);
check($rvB[0]['versand'] === ['post', 'postdup', 'email', ''] && !isset($rvB[1]['versand']) && !isset($rvB[2]['versand']), 'Rechnungsversand: Bedeutung je Möglichkeit, nur Einzelauswahl: ' . json_encode($rvB));
$rvV = ['id' => 4711, 'patient' => 'Max Mustermann', 'geburtsdatum' => '01.01.1975', 'email' => 'max@example.org', 'telefon' => '0171 5550100', 'bloecke' => json_encode($rvB), 'antworten' => json_encode([$rvB[0]['id'] => 2])];
$RV = \PraxisherzSignatur\Rechnungsversand::class;
check($RV::wahl($rvV) === ['weg' => 'mail', 'duplikat' => false, 'email' => 'max@example.org', 'handy' => '0171 5550100'], 'Rechnungsversand: Wahl E-Mail: ' . json_encode($RV::wahl($rvV)));
check($RV::wahl(['antworten' => json_encode([$rvB[0]['id'] => 1])] + $rvV)['duplikat'] === true && $RV::wahl(['antworten' => json_encode([$rvB[0]['id'] => 3])] + $rvV) === null && $RV::wahl(['antworten' => '{}'] + $rvV) === null, 'Rechnungsversand: Duplikat, ohne Bedeutung, ohne Antwort');
check($RV::text($rvV) === 'per E-Mail an max@example.org' && $RV::melden($rvV), 'Rechnungsversand melden');
$rvD = glob("$dir/austausch/versand/*.json") ?: [];
$rvJ = json_decode((string)file_get_contents($rvD[0] ?? ''), true);
check(count($rvD) === 1 && preg_match('/^[0-9a-f]{16}\.json$/D', basename($rvD[0])) && (fileperms($rvD[0]) & 0777) === 0660 && array_diff_key($rvJ, ['zeit' => 1]) === ['format' => 1, 'name' => 'Max Mustermann', 'geburtsdatum' => '1975-01-01', 'weg' => 'mail', 'duplikat' => false, 'email' => 'max@example.org', 'handy' => '0171 5550100'], 'Rechnungsversand: Datei für die Kasse: ' . json_encode($rvJ));
check(!$RV::melden(['geburtsdatum' => ''] + $rvV) && !$RV::melden(['antworten' => '{}'] + $rvV), 'Rechnungsversand: ohne Geburtsdatum oder Wahl keine Meldung');
unlink($rvD[0]);
// E-Mail mit gewähltem Passwortweg und vorbelegte Möglichkeit
$pwB = Bausteine::pruefen([['typ' => 'einzel', 'frage' => 'Rechnung?', 'optionen' => ['Per Brief', 'E-Mail, Passwort per SMS', 'E-Mail, Passwort Geburtsdatum'], 'versand' => ['post', 'emailsms', 'emailgeb'], 'vorwahl' => 1],
    ['typ' => 'einzel', 'frage' => 'G', 'optionen' => ['a', 'b'], 'vorwahl' => 5], ['typ' => 'mehrfach', 'frage' => 'H', 'optionen' => ['a', 'b'], 'vorwahl' => 0]]);
check($pwB[0]['versand'] === ['post', 'emailsms', 'emailgeb'] && $pwB[0]['vorwahl'] === 1 && !isset($pwB[1]['vorwahl']) && !isset($pwB[2]['vorwahl']), 'Rechnungsversand: Passwortweg und Vorbelegung geprüft: ' . json_encode($pwB));
$pwV = ['bloecke' => json_encode($pwB), 'antworten' => json_encode([$pwB[0]['id'] => 1])] + $rvV;
check(($RV::wahl($pwV)['passwort'] ?? '') === 'sms' && $RV::wahl($pwV)['weg'] === 'mail' && $RV::text($pwV) === 'per E-Mail, Passwort per SMS an max@example.org', 'Rechnungsversand: E-Mail mit SMS: ' . $RV::text($pwV));
$pwV['antworten'] = json_encode([$pwB[0]['id'] => 2]);
check(($RV::wahl($pwV)['passwort'] ?? '') === 'birthdate' && $RV::melden($pwV), 'Rechnungsversand: E-Mail mit Geburtsdatum');
$rvD = glob("$dir/austausch/versand/*.json") ?: [];
check(count($rvD) === 1 && (json_decode((string)file_get_contents($rvD[0]), true)['passwort'] ?? '') === 'birthdate', 'Rechnungsversand: Passwortweg steht in der Datei für die Kasse');
unlink($rvD[0]);
// im Ablauf: die Ablage meldet nach der Unterschrift, auch ohne Weg nach T2med
$rvId = $neuerSignierter('');
Speicher::pdo()->prepare('UPDATE vorgaenge SET bloecke=?, antworten=?, geburtsdatum=? WHERE id=?')->execute([json_encode($rvB), json_encode([$rvB[0]['id'] => 0]), '01.01.1975', $rvId]);
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$rvD = glob("$dir/austausch/versand/*.json") ?: [];
check(count($rvD) === 1 && json_decode((string)file_get_contents($rvD[0]), true)['weg'] === 'post', 'Rechnungsversand: Ablage meldet an die Kasse');
// Verzeichnis der Basis: nach der Unterschrift Wünsche, Kontakt und Einwilligung melden (gilt dort als schriftlich)
$ewB = Bausteine::pruefen(\PraxisherzSignatur\Zentral::musterBloecke());
$ewIds = array_column($ewB, 'id');
check(in_array('einw', $ewIds, true) && $ewB[array_search('einw', $ewIds, true)]['einwilligung'] === ['ja', 'nein'] && $ewB[array_search('dokversand', $ewIds, true)]['dokversand'] === ['mail', 'nein'], 'Muster: Bedeutungen bleiben beim Prüfen');
$ewV = ['id' => 77, 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970', 'nummer' => '4711', 'email' => '', 'telefon' => '', 'bloecke' => json_encode($ewB),
    'antworten' => json_encode(['kontakt' => ['email' => 'max@example.org', 'telefon' => '0170 1234567'], 'rgversand' => 1, 'dokversand' => 0, 'einw' => 0])];
check(\PraxisherzSignatur\Zentral::wahl($ewV) === ['rechnung' => 'mail', 'passwort' => 'geb', 'dokumente' => 'mail', 'einwilligung' => 'ja', 'email' => 'max@example.org', 'handy' => '0170 1234567'],
    'Wahl am Pad: ' . json_encode(\PraxisherzSignatur\Zentral::wahl($ewV)));
$ewSpool = "$dir/patienten-spool"; mkdir($ewSpool, 0770);
\PraxisherzPatienten::$meldungen = "$dir/nicht-da";
check(!\PraxisherzSignatur\Zentral::melden($ewV), 'ohne Verbindung nichts gemeldet');
\PraxisherzPatienten::$meldungen = $ewSpool;
check(\PraxisherzSignatur\Zentral::melden($ewV) && !\PraxisherzSignatur\Zentral::melden(['geburtsdatum' => ''] + $ewV), 'gemeldet, ohne Geburtsdatum nicht');
$ewM = json_decode((string)file_get_contents((glob("$ewSpool/*.json") ?: [''])[0]), true);
check(($ewM['patient'] ?? null) === ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'] && $ewM['einwilligung'] === 'ja' && $ewM['anlegen'] === true, 'Meldung an die Basis: ' . json_encode($ewM));
array_map('unlink', glob("$ewSpool/*.json") ?: []);
\PraxisherzPatienten::$meldungen = null;

// Akteneintrag: direkt nach dem PDF als Freitext mit Kürzel; über die Kasse im Auftrag
$mitAkte = $neuerSignierter('kontext-1');
Speicher::pdo()->prepare("UPDATE vorgaenge SET akte='Einwilligung: ja', kuerzel='EINW' WHERE id=?")->execute([$mitAkte]);
$fake->aufrufe = [];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$posts = array_values(array_filter($fake->aufrufe, fn($a) => $a[0] === 'POST'));
$obs = $posts[1][4]['entry'][0]['resource'] ?? [];
check(count($posts) === 2 && str_ends_with($posts[0][1], '/DocumentReference') && str_ends_with($posts[1][1], '/r4') && $posts[1][4]['type'] === 'transaction'
    && $obs['extension'][0]['valueString'] === 'EINW' && $obs['valueString'] === "Anrede-Test:\nEinwilligung: ja" && $obs['identifier'][0]['value'] === 'kontext-1', 'Akteneintrag nach dem PDF');
// T2med bestätigt den Eintrag nicht: eine Person sieht nach, von selbst geht nichts mehr hinaus
$vu = Seite::vorgang($mitAkte);
check($vu['ablage'] === 'unklar' && str_contains($vu['meldung'], 'In T2med steht schon: Dokument.') && in_array($mitAkte, \PraxisherzSignatur\Ablage::fehlt(), true), 'Eintrag ohne Bestätigung: Frage: ' . $vu['meldung']);
$liste = Ansicht::seite('/vorgaenge', 'tok', [$vu], [], true, true, null, null);
check(str_contains($liste, 'Steht der Eintrag in T2med?') && str_contains($liste, 'value="ja">Ja<') && str_contains($liste, 'value="nein">Nein, erneut schreiben<') && !str_contains($liste, 'ablage-erneut'), 'Frage in der Liste, kein „Erneut ablegen“');
$fake->aufrufe = [];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
wirft(fn() => \PraxisherzSignatur\Ablage::erneut($mitAkte), 'erst nachsehen');
wirft(fn() => \PraxisherzSignatur\Ablage::nachgesehen($mitAkte, true, 'falsch'), 'Antwort nur zum gezeigten Stand');
check($fake->aufrufe === [], 'nichts wiederholt');
$fake->postAntwort = ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => '201 Created']]]];
\PraxisherzSignatur\Ablage::nachgesehen($mitAkte, false, \PraxisherzSignatur\Ablage::marke($vu)->kennung());
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$posts = array_values(array_filter($fake->aufrufe, fn($a) => $a[0] === 'POST'));
check(count($posts) === 1 && str_ends_with($posts[0][1], '/r4') && Seite::vorgang($mitAkte)['ablage'] === 'erledigt', '„Nein, erneut schreiben“: nur der Eintrag, nicht das PDF');
$fake->postAntwort = null;
$kasseAkte = $neuerSignierter('', 'kasse', 'visit_abc-2');
Speicher::pdo()->prepare("UPDATE vorgaenge SET akte='Befund per Post' WHERE id=?")->execute([$kasseAkte]);
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$ka = json_decode((string)file_get_contents("$dir/austausch/an-kasse/$kasseAkte.json"), true);
check($ka['kuerzel'] === 'SIGN' && $ka['akte'] === "Anrede-Test:\nBefund per Post", 'Auftrag an die Kasse mit Akteneintrag (Kürzel SIGN ohne Angabe)');
@unlink("$dir/austausch/an-kasse/$kasseAkte.json"); @unlink("$dir/austausch/an-kasse/$kasseAkte.pdf");
Speicher::pdo()->prepare("UPDATE vorgaenge SET ablage='erledigt' WHERE id=?")->execute([$kasseAkte]);
mkdir("$dir/austausch/von-kasse", 0770);
file_put_contents("$dir/austausch/von-kasse/$ueberKasse.json", json_encode(['vorgang' => $ueberKasse, 'ok' => true, 'meldung' => '']));
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
check(Seite::vorgang($ueberKasse)['status'] === 'uebertragen' && Seite::vorgang($ueberKasse)['ablage'] === 'erledigt' && !is_file("$dir/austausch/von-kasse/$ueberKasse.json"), 'Antwort der Kasse übernommen');
// Fehler von T2med: Meldung mit Auskunft, Knopf „Erneut“ setzt zurück
$fehlerhaft = $neuerSignierter('kontext-1');
$fake->postStatus = 422; $fake->postAntwort = ['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'error', 'diagnostics' => 'description fehlt']]];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$fv = Seite::vorgang($fehlerhaft);
check($fv['ablage'] === 'fehler' && str_contains($fv['meldung'], 'HTTP 422') && str_contains($fv['meldung'], 'description fehlt'), 'Fehler mit Auskunft von T2med');
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', Seite::vorgaenge(), Seite::vorlagen(), true, true, null, null), 'value="ablage-erneut"'), 'Knopf Erneut ablegen');
\PraxisherzSignatur\Ablage::erneut($fehlerhaft);
$fake->postStatus = 201; $fake->postAntwort = ['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'information']]];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
check(Seite::vorgang($fehlerhaft)['status'] === 'uebertragen', 'erneut abgelegt');
wirft(fn() => \PraxisherzSignatur\Ablage::erneut($fehlerhaft), 'abgelegte Vorgänge nicht erneut');
// Für welche Leistungen gilt ein Dokument? Zwei Verträge: der erste zählt nicht für den zweiten.
$idA = str_repeat('a', 32); $idB = str_repeat('b', 32); $idC = str_repeat('c', 32);
$ll = Seite::leistungenPruefen(json_encode([['id' => $idA, 'code' => '1001', 'label' => 'Reiseimpfung Test', 'cent' => 1000], ['id' => $idB, 'code' => '', 'label' => 'Akupunktur Test', 'cent' => 2000], ['id' => 'quatsch', 'code' => '', 'label' => 'Attest Test', 'cent' => 500], ['id' => $idC, 'code' => '', 'label' => 'Laser Test', 'cent' => 700]]));
check($ll[0]['id'] === $idA && !isset($ll[2]['id']), 'Kennung der Leistung geprüft');
$neueV = static fn(string $titel, string $text, string $leistungen, string $art = 'igel'): int => Seite::vorlageSpeichern(['id' => 0, 'art' => $art, 'titel' => $titel, 'text' => $text, 'aktiv' => '1', 'leistungen' => $leistungen]);
$vA = $neueV('Vertrag Impfung', "Vertrag\n{{leistungen}}", '1001'); $vB = $neueV('Vertrag Akupunktur', 'Nur Akupunktur', 'Akupunktur Test'); $vAllg = $neueV('Vertrag allgemein', "Alles\n{{leistungen}}", '');
$vDs = $neueV('Datenschutz ohne Liste', 'Text', '', 'datenschutz'); $vOhne = $neueV('Vertrag ohne Liste', 'Text', '');
$namenD = static fn(int $v): array => array_column(Seite::deckt(Seite::vorlage($v), $ll), 'label');
check($namenD($vA) === ['Reiseimpfung Test', 'Attest Test', 'Laser Test'], 'eigener Vertrag mit Liste: nicht für die Leistung mit eigenem anderem Vertrag: ' . json_encode($namenD($vA)));
check($namenD($vB) === ['Akupunktur Test'], 'Vertrag ohne Liste nur für seine Leistung');
check(count($namenD($vAllg)) === 4, 'allgemeiner Vertrag mit {{leistungen}} gilt für alle');
check($namenD($vOhne) === ['Attest Test', 'Laser Test'] && $namenD($vDs) === [], 'ohne Liste nur, was keinen eigenen Vertrag hat; Datenschutz ist kein Vertrag');
$vBen = Seite::vorlageSpeichern(['id' => 0, 'art' => 'igel', 'titel' => 'Contract', 'text' => 'Only acupuncture', 'aktiv' => '1', 'leistungen' => '', 'sprache' => 'en', 'original' => $vB]);
check($namenD($vBen) === ['Akupunktur Test'], 'Sprachfassung zählt wie ihr Original');
$dv = Seite::vorgangAnlegen(['vorlage_id' => $vB, 'pad_id' => $padT, 'patient' => 'Zwei Verträge', 'leistungen_json' => json_encode($ll), 'quelle' => 'kasse', 'quelle_ref' => 'visit_zwei'], 'x', $praxis);
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=? WHERE id=?")->execute([time(), $dv]);
file_put_contents("$dir/unterschriften/$dv.pdf", '%PDF-1.4 erfunden');
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$da = json_decode((string)file_get_contents("$dir/austausch/an-kasse/$dv.json"), true);
check($da['deckt'] === [['id' => $idB, 'code' => '', 'label' => 'Akupunktur Test']], 'Kasse erfährt, wofür unterschrieben ist: ' . json_encode($da));
check(!array_key_exists('deckt', $auftrag), 'ohne Leistungsliste keine Angabe (gilt wie früher für alles)');
@unlink("$dir/austausch/an-kasse/$dv.json"); @unlink("$dir/austausch/an-kasse/$dv.pdf"); Seite::vorgangLoeschen($dv);
foreach ([$vA, $vB, $vAllg, $vDs, $vOhne, $vBen] as $x) Seite::vorlageLoeschen($x);
// Hinweis „noch nicht in der Akte“: Fehler, kein Weg und seit über einer Stunde hängend; nicht, solange die Ablage läuft, von Hand erledigt oder archiviert ist
$A = \PraxisherzSignatur\Ablage::class;
$setz = static function (int $id, string $ablage, int $zeit): void { Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', ablage=?, unterschrieben=?, archiviert=0 WHERE id=?")->execute([$ablage, $zeit, $id]); };
$vorherFehlt = $A::fehlt();
$h1 = $neuerSignierter('kontext-1'); $h2 = $neuerSignierter('', 'kasse', 'visit_h2'); $h3 = $neuerSignierter('');
$setz($h1, '', time()); $setz($h2, 'an_kasse', time() - 60); $setz($h3, 'hand', time());
check($A::fehlt() === $vorherFehlt, 'laufende und von Hand erledigte Ablage wird nicht gemeldet');
$setz($h1, 'fehler', time()); $setz($h2, 'an_kasse', time() - 7200); $setz($h3, 'manuell', time());
check(array_values(array_diff($A::fehlt(), $vorherFehlt)) === [$h1, $h2, $h3], 'Fehler, hängende Übergabe und kein Weg in die Akte: ' . json_encode($A::fehlt()));
$hinA = array_values(array_filter(Seite::hinweise('/signatur'), fn($x) => str_contains($x['titel'], 'nicht in der Akte')));
$zahlA = count($A::fehlt());
check(count($hinA) === 1 && $hinA[0]['stufe'] === 'err' && $hinA[0]['zahl'] === $zahlA && $hinA[0]['titel'] === "$zahlA unterschriebene Dokumente sind noch nicht in der Akte" && $hinA[0]['link'] === '/signatur/vorgaenge?stand=akte'
    && !str_contains(json_encode($hinA, JSON_UNESCAPED_UNICODE), (string)Seite::vorgang($h1)['patient']), 'roter Hinweis ohne Namen: ' . json_encode($hinA, JSON_UNESCAPED_UNICODE));
check(Seite::fehltText(1) === '1 unterschriebenes Dokument ist noch nicht in der Akte', 'Einzahl');
$lA = Ansicht::seite('/vorgaenge', 'tok', array_map([Seite::class, 'vorgang'], [$h1, $h2, $h3]), [], true, true, null, null);
check(substr_count($lA, 'data-akte="offen"') === 3 && substr_count($lA, 'value="ablage-erneut"') === 2 && substr_count($lA, 'value="ablage-hand"') === 3 && str_contains($lA, 'seit über einer Stunde nicht abgelegt'), 'Liste: Grund, erneut ablegen, von Hand erledigt');
check(str_contains(Ansicht::seite('/', 'tok', [], [], true, true, null, null), 'class="us-akte-fehlt"'), 'Meldung auch auf der Startseite der Signatur');
$A::erneut($h2); check(Seite::vorgang($h2)['ablage'] === '', 'hängende Übergabe lässt sich erneut stellen');
check(!in_array($h2, $A::fehlt(), true) && in_array($h2, $A::fehlt(time() + 7200), true), 'nach „Erneut ablegen“ läuft die Ablage wieder normal: eine Stunde lang keine Meldung');
// Die Kasse war doch fertig, bevor jemand „Erneut ablegen“ gewählt hat: Ihre Antwort gilt, nichts geht ein zweites Mal hinaus. Ein alter Fehler zählt dann nicht mehr.
file_put_contents("$dir/austausch/von-kasse/$h2.json", json_encode(['vorgang' => $h2, 'ok' => false, 'meldung' => 'alt']));
$A::lauf(fn() => $fake); check(Seite::vorgang($h2)['ablage'] === 'an_kasse' && !$A::haengt(Seite::vorgang($h2)), 'alter Fehler der Kasse überholt, Auftrag neu gestellt');
$A::erneut($h1);
$setz($h2, '', time()); @unlink("$dir/austausch/an-kasse/$h2.json");
file_put_contents("$dir/austausch/von-kasse/$h2.json", json_encode(['vorgang' => $h2, 'ok' => true, 'meldung' => '']));
$A::lauf(fn() => $fake); check(Seite::vorgang($h2)['status'] === 'uebertragen' && !is_file("$dir/austausch/an-kasse/$h2.json"), 'schon abgelegt: kein zweites PDF');
// Von Hand erledigt: der Auftrag bei der Kasse wird zurückgenommen, und der Vermerk lässt sich zurücknehmen.
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', ablage='an_kasse', unterschrieben=1000, ablage_seit=0 WHERE id=?")->execute([$h2]);
file_put_contents("$dir/austausch/an-kasse/$h2.json", '{}'); $A::vonHand($h2);
check(Seite::vorgang($h2)['ablage'] === 'hand' && !is_file("$dir/austausch/an-kasse/$h2.json"), 'von Hand: Auftrag an die Kasse zurückgenommen');
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', [Seite::vorgang($h2)], [], true, true, null, null), 'data-frage="Vermerk zurücknehmen?"'), 'Vermerk „von Hand“ lässt sich zurücknehmen');
$A::erneut($h2); check(Seite::vorgang($h2)['ablage'] === '', 'Vermerk zurückgenommen');
$A::vonHand($h3); check(Seite::vorgang($h3)['ablage'] === 'hand' && !in_array($h3, $A::fehlt(), true), 'von Hand abgelegt: nicht mehr melden');
wirft(fn() => $A::vonHand($h3), 'nur einmal von Hand vermerken');
Seite::archivieren($h1); check(!in_array($h1, $A::fehlt(), true), 'archiviert: nicht mehr melden');
Seite::einstellungSetzen('akte_hinweis_ab', (string)(time() + 60));
$setz($h3, 'manuell', time()); $setz($h1, 'fehler', time());
check(!in_array($h3, $A::fehlt(), true) && in_array($h1, $A::fehlt(), true), 'Früheres ohne Weg in die Akte wird nicht rückwirkend gemeldet, Fehlgeschlagenes schon');
Seite::einstellungSetzen('akte_hinweis_ab', '0');
foreach ([$h1, $h2, $h3] as $x) Seite::vorgangLoeschen($x);

// Seite „Vorgänge“: Zeitraum und Filter wie in der Kasse
$f = Seite::listenFilter(['zeit' => 'woche', 'tag' => '2026-12-23', 'stand' => 'akte', 'art' => 'igel', 'archiv' => '1']);
check($f === ['zeit' => 'woche', 'tag' => '2026-12-23', 'stand' => 'akte', 'art' => 'igel', 'archiv' => '1'], 'Filter aus der Adresse');
check(Seite::listenFilter(['zeit' => 'x', 'tag' => '2026-02-31', 'stand' => ['a'], 'art' => '<b>'], 1795000000) === ['zeit' => 'alle', 'tag' => date('Y-m-d', 1795000000), 'stand' => '', 'art' => '', 'archiv' => ''], 'Unbekanntes fällt auf die Vorgabe zurück');
$z = Seite::zeitraum('woche', '2026-12-23');
check($z['titel'] === 'Woche 52/2026 (21.12. – 27.12.2026)' && $z['zurueck'] === '2026-12-14' && $z['weiter'] === '2026-12-28' && $z['bis'] - $z['von'] === 7 * 86400, 'Woche: ' . json_encode($z));
check(Seite::zeitraum('monat', '2026-01-31')['titel'] === 'Januar 2026' && Seite::zeitraum('monat', '2026-01-31')['weiter'] === '2026-02-01' && Seite::zeitraum('jahr', '2026-05-01')['zurueck'] === '2025-01-01' && Seite::zeitraum('alle', '2026-05-01') === null, 'Monat, Jahr, Alle');
$zv = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Zeit Beispiel'], 'x', $praxis);
Speicher::pdo()->prepare('UPDATE vorgaenge SET erstellt=? WHERE id=?')->execute([mktime(23, 59, 0, 3, 10, 2026), $zv]);
$inTag = static fn(string $zeit, string $tag): bool => in_array($zv, array_map('intval', array_column(Seite::vorgaengeListe(Seite::listenFilter(['zeit' => $zeit, 'tag' => $tag])), 'id')), true);
check($inTag('tag', '2026-03-10') && !$inTag('tag', '2026-03-11') && $inTag('woche', '2026-03-09') && $inTag('monat', '2026-03-01') && $inTag('jahr', '2026-12-31') && !$inTag('jahr', '2025-12-31') && $inTag('alle', ''), 'Vorgänge je Zeitraum');
Ansicht::$filter = $f;
$lz = Ansicht::seite('/vorgaenge', 'tok', [Seite::vorgang($zv)], [], true, true, null, null);
Ansicht::$filter = null;
check(str_contains($lz, 'class="zeitwahl"') && str_contains($lz, 'zeit=monat&amp;tag=2026-12-23&amp;stand=akte&amp;art=igel&amp;archiv=1') && str_contains($lz, '>Heute</a>') && str_contains($lz, 'Woche 52/2026') && str_contains($lz, 'tag=2026-12-28')
    && str_contains($lz, 'class="vg-chip on" data-wert="akte" aria-pressed="true"') && !str_contains($lz, '<select id="vg-'), 'Vorgänge: Zeitraum, Pfeile, Datum, Heute, Filterblasen');
// Der Server blendet schon nach den Filterblasen aus (nichts springt beim Laden) und nennt die Zahl
check(preg_match('/<tr hidden data-art/', $lz) === 1 && str_contains($lz, '>0 von 1 Vorgang</p>') && str_contains($lz, 'id="vg-tabelle" hidden') && str_contains($lz, 'id="vg-leer">'), 'Filter wirkt schon im HTML');
Ansicht::$filter = Seite::listenFilter([]);
$lo = Ansicht::seite('/vorgaenge', 'tok', [Seite::vorgang($zv), ['id' => 999999, 'archiviert' => 1] + Seite::vorgang($zv)], [], true, true, null, null);
Ansicht::$filter = null;
check(substr_count($lo, '<tr hidden data-art') === 1 && str_contains($lo, '>1 von 2 Vorgängen</p>') && str_contains($lo, 'id="vg-leer" hidden'), 'Archiviertes ist in „Aktuell“ von Anfang an ausgeblendet');
Seite::vorgangLoeschen($zv);
// Fehlermeldung der Kasse; abgelaufener Token
$k2v = $neuerSignierter('', 'kasse', 'visit_x');
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
file_put_contents("$dir/austausch/von-kasse/$k2v.json", json_encode(['vorgang' => $k2v, 'ok' => false, 'meldung' => 'Zugang abgelaufen']));
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
check(Seite::vorgang($k2v)['ablage'] === 'fehler' && Seite::vorgang($k2v)['meldung'] === 'Kasse: Zugang abgelaufen', 'Fehler der Kasse übernommen');
$alt = $neuerSignierter('kontext-1');
Speicher::pdo()->prepare("UPDATE vorgaenge SET kontext='kontext-unbekannt' WHERE id=?")->execute([$alt]);
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
check(Seite::vorgang($alt)['ablage'] === 'fehler' && str_contains(Seite::vorgang($alt)['meldung'], 'abgelaufen'), 'ohne gültigen Token: Fehler mit Hinweis');
// nach mehr als 4 Stunden: mit Einstellung und Anmeldung der Basis neuer Kontext über die T2med-ID (Geburtsdatum geprüft)
$ga = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'api_key' => 'beispiel']) extends Fhir {
    public array $r = [];
    public function kontextOhneAkte(array $zugang, array $patient): array { $this->r[] = [$zugang['token'], $patient]; return ['kontext' => 'k-neu', 'patient' => []]; }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->r[] = ['pdf', $kontext, $token]; }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void { $this->r[] = ['eintrag', $kontext, $token]; }
};
Speicher::pdo()->prepare("UPDATE vorgaenge SET patient_id = 'p1', geburtsdatum = '1970-04-01', ablage = '', status = 'unterschrieben' WHERE id = ?")->execute([$alt]);
\PraxisherzSignatur\Ablage::lauf(fn() => $ga, null, fn() => null);
check(Seite::vorgang($alt)['ablage'] === 'fehler' && $ga->r === [], 'ohne Zugang der Basis bleibt es beim Hinweis');
Speicher::pdo()->prepare("UPDATE vorgaenge SET ablage = '' WHERE id = ?")->execute([$alt]);
\PraxisherzSignatur\Ablage::lauf(fn() => $ga, null, fn() => ['token' => 'zugang-sg', 'lanr' => '123456789']);
$av = Seite::vorgang($alt);
check($av['ablage'] === 'erledigt' && $av['kontext'] === 'k-neu' && $ga->r[0][0] === 'zugang-sg' && $ga->r[0][1]['pid'] === 'p1' && $ga->r[0][1]['geburtsdatum'] === '1970-04-01' && $ga->r[1] === ['pdf', 'k-neu', 'zugang-sg'],
    'nach 4 Stunden ohne Akte abgelegt: ' . json_encode([$av['ablage'], $av['meldung'], $ga->r]));
check(str_contains(Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null, null, Pad::status()), 'id="ohne-akte"') && !str_contains(Ansicht::seite('/einstellungen', 'tok', [], [], true, true, null, null), 'id="ohne-akte"'), 'Stand nur für Admins');
// Patient aus dem Telefonbuch (ohne Aufruf aus T2med): Patientennummer, Name und Geburtsdatum gehen an die Anmeldung der Basis
$tb = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '12.04.1970', 'nummer' => '04711'], 'x', $praxis, '');
check(Seite::vorgang($tb)['nummer'] === '4711', 'Patientennummer ohne führende Null gespeichert');
wirft(fn() => Seite::vorgangAnlegen(['vorlage_id' => $at, 'patient' => 'Max Mustermann', 'nummer' => '47a'], 'x', $praxis, ''), 'Patientennummer mit Buchstaben');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=1795000000, ablage='' WHERE id=?")->execute([$tb]);
file_put_contents("$dir/unterschriften/$tb.pdf", "%PDF-1.4 erfunden $tb");
$ga->r = [];
\PraxisherzSignatur\Ablage::lauf(fn() => $ga, null, fn() => ['token' => 'zugang-sg', 'lanr' => '123456789']);
check(Seite::vorgang($tb)['ablage'] === 'erledigt' && ($ga->r[0][1] ?? null) === ['pid' => '', 'nummer' => '4711', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-12'],
    'Telefonbuch-Patient ohne Aufruf abgelegt: ' . json_encode([Seite::vorgang($tb)['ablage'], Seite::vorgang($tb)['meldung'], $ga->r]));
Speicher::pdo()->prepare("UPDATE vorgaenge SET ablage='', status='unterschrieben', kontext='' WHERE id=?")->execute([$tb]);
\PraxisherzSignatur\Ablage::lauf(fn() => $ga, null, fn() => null);
check(Seite::vorgang($tb)['ablage'] === 'manuell', 'ohne Zugang bleibt der Telefonbuch-Patient bei „manuell“');
$html = Ansicht::seite('/vorgaenge', 'tok', [Seite::vorgang($tb)], [], true, true, null, null);
check(str_contains($html, 'Nicht in der Akte: Die Ablage ohne Aufruf aus T2med war nicht eingeschaltet. <span class="ziel-fragen">Bitte den Admin fragen.</span>') && str_contains($html, 'value="ablage-erneut"'), 'manuell mit Patientennummer: Grund und noch einmal ablegen');
// Ersatzweg GDT (gemeinsame Kette der Basis): Aufruf über FHIR älter als 4 Stunden, Patientennummer aus diesem Aufruf, PC des Vorgangs
$wv = "$dir/weg_verb"; mkdir($wv, 0700); mkdir("$dir/weg_erg", 0770);
$wegModul = function (array $z) use ($wv, $dir): PraxisherzModul {
    foreach (glob("$dir/weg_erg/gdt-*.json") as $f) unlink($f);
    file_put_contents("$wv/signatur.json", json_encode(['t2med_zugang' => $z + ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/weg_erg"]]));
    return new PraxisherzModul('signatur', [], $wv);
};
// Ablage ohne Aufruf ist an, es fehlt aber das Geburtsdatum: der Hinweis nennt das, nicht den Schalter
file_put_contents("$wv/signatur.json", json_encode(['t2med_geraet' => ['token' => 'x']]));
$vo = new ReflectionProperty(PraxisherzModul::class, 'verbindungen'); $vorher = $vo->getValue(sg_modul()); $vo->setValue(sg_modul(), $wv);
check(str_contains(Ansicht::seite('/vorgaenge', 'tok', [['geburtsdatum' => ''] + Seite::vorgang($tb)], [], true, true, null, null), 'Nicht in der Akte, weil das Geburtsdatum fehlt.'), 'Geburtsdatum fehlt: Grund');
$vo->setValue(sg_modul(), $vorher);
$wegVorgang = function (string $kx) use ($at, $padT, $praxis, $dir): int {
    Speicher::tokenMerken($kx, "tok-$kx", time() + 3600, ['id' => 'p-7', 'name' => 'Erika Beispiel', 'geburtsdatum' => '1985-05-12', 'nummer' => '0815']);
    $id = Seite::vorgangAnlegen(['vorlage_id' => $at, 'pad_id' => $padT, 'patient' => 'Erika Beispiel', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'nummer' => '99999', 'telefon' => '0711 999', 'telefon_alt' => '0711 1', 'kontakt_uebernehmen' => '1'], 'x', $praxis, $kx);
    Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=1795000000, ablage='', platz=?, akte='Einwilligung: ja' WHERE id=?")->execute([str_repeat('ab', 8), $id]);
    file_put_contents("$dir/unterschriften/$id.pdf", "%PDF-1.4 erfunden $id");
    return $id;
};
$wf = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'api_key' => 'beispiel']) extends Fhir {
    public array $r = []; public ?\Throwable $f = null;
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { if ($this->f) throw $this->f; $this->r[] = 'pdf'; }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void { $this->r[] = 'eintrag'; }
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array { $this->r[] = "kontakt $patientId"; return ['telefon' => true, 'email' => false]; }
};
$w1 = $wegVorgang('k-weg1');
check(Seite::vorgang($w1)['nummer'] === '815', 'Patientennummer aus dem FHIR-Aufruf, nie aus dem Formular: ' . Seite::vorgang($w1)['nummer']);
\PraxisherzSignatur\Ablage::lauf(fn() => $wf, null, null, $wegModul([]));
check($wf->r === ['pdf', 'eintrag', 'kontakt p-7'] && Seite::vorgang($w1)['ablage'] === 'erledigt' && Seite::vorgang($w1)['meldung'] === '' && Seite::vorgang($w1)['kontakt_status'] === 'geschrieben' && !glob("$dir/weg_erg/gdt-*.json"), 'gültiger Aufruf: alles über FHIR, nichts per GDT');
$w2 = $wegVorgang('k-weg2'); $wf->r = [];
Speicher::pdo()->prepare('UPDATE tokens SET bis = ? WHERE kontext = ?')->execute([time() - 1, 'k-weg2']);
\PraxisherzSignatur\Ablage::lauf(fn() => $wf, null, null, $wegModul([]));
$wd = json_decode((string)file_get_contents(glob("$dir/weg_erg/gdt-*.json")[0] ?? '/dev/null'), true); $wvg = Seite::vorgang($w2);
check($wf->r === [] && $wvg['ablage'] === 'erledigt' && str_contains($wvg['meldung'], 'per GDT, weil der Zugang aus T2med abgelaufen war') && str_contains($wvg['meldung'], 'Telefon und E-Mail') && $wvg['kontakt_status'] === 'fehler', 'abgelaufen: per GDT mit Anzeige: ' . $wvg['meldung']);
check($wd['patient']['nummer'] === '815' && $wd['platz'] === str_repeat('ab', 8) && str_contains($wd['text'], 'Einwilligung: ja') && $wd['pdf'] !== '', 'GDT-Ergebnis mit PDF und Text an den PC des Vorgangs');
// Ausgang ungeklärt: nicht von selbst per GDT, bleibt als Fehler zum Klären stehen
$w3 = $wegVorgang('k-weg3'); $wf->f = new \PraxisherzUnklar(\PraxisherzUnklar::MELDUNG);
\PraxisherzSignatur\Ablage::lauf(fn() => $wf, null, null, $wegModul([]));
check(Seite::vorgang($w3)['ablage'] === 'unklar' && str_contains(Seite::vorgang($w3)['meldung'], 'in der Akte nachsehen') && !glob("$dir/weg_erg/gdt-*.json"), 'ungeklärt: kein zweiter Weg');
// Abbruch an jeder Stelle: Danach steht jeder Teil genau einmal in T2med, gefragt wird nur, wenn der Ausgang wirklich offen ist
$akteT2 = [];
$ab = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'api_key' => 'beispiel']) extends Fhir {
    public array $akte = []; public int $n = 0; public int $bei = 0;
    private function tun(string $was): void { if (++$this->n === $this->bei) throw new Error('Abbruch'); $this->akte[] = $was; if (++$this->n === $this->bei) throw new Error('Abbruch'); }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->tun('pdf'); }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void { $this->tun('eintrag'); }
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array { if (in_array('kontakt', $this->akte, true)) return ['telefon' => false, 'email' => false]; $this->tun('kontakt'); return ['telefon' => true, 'email' => false]; }
};
foreach (range(1, 6) as $bei) foreach ([false, true] as $hart) {
    $x = $wegVorgang("k-ab$bei" . ($hart ? 'h' : 'w')); $ab->akte = []; $ab->n = 0; $ab->bei = $bei;
    \PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
    // hart = Dienst weg: Niemand konnte den Stand mehr vermerken, nur die Marke ist da
    if ($hart) Speicher::pdo()->prepare("UPDATE vorgaenge SET status = 'unterschrieben', ablage = '', meldung = '' WHERE id = ?")->execute([$x]);
    for ($i = 0; $i < 4; $i++) {
        \PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
        $v = Seite::vorgang($x);
        if ($v['ablage'] === 'fehler') { \PraxisherzSignatur\Ablage::erneut($x); continue; }        // beim Kontakt abgebrochen: PDF und Eintrag stehen sicher
        if ($v['ablage'] !== 'unklar') break;
        $m = \PraxisherzSignatur\Ablage::marke($v);
        check(count($m->unklar()) === 1, "Abbruch $bei: eine Frage");
        \PraxisherzSignatur\Ablage::nachgesehen($x, in_array(['Dokument' => 'pdf', 'Akteneintrag' => 'eintrag'][$m->unklar()[0]], $ab->akte, true), $m->kennung());
    }
    $zahl = array_count_values($ab->akte);
    check(($zahl['pdf'] ?? 0) === 1 && ($zahl['eintrag'] ?? 0) === 1 && ($zahl['kontakt'] ?? 0) <= 1 && $v['ablage'] === 'erledigt', "Abbruch $bei" . ($hart ? ' (hart)' : '') . ': ' . json_encode($ab->akte) . ' ' . $v['ablage'] . ' ' . $v['meldung']);
}
// Wirklich beendeter Dienst (SIGKILL zwischen PDF und Eintrag und mitten im PDF) in einem eigenen Prozess
foreach (['pdf' => ['Dokument', 'eintrag'], 'eintrag' => ['Akteneintrag', '']] as $wo => [$offenTeil, $rest]) {
    $x = $wegVorgang("k-kill-$wo"); $wegModul([]);
    $skript = 'require $argv[1]; PraxisherzSignatur\\Speicher::$data = $argv[2]; PraxisherzSignatur\\Ablage::$austausch = "/nicht-da"; sg_modul();
        final class Weg extends PraxisherzSignatur\\Fhir { private function tun(string $was): void { file_put_contents($GLOBALS["argv"][2] . "/kill.txt", $was . "\n", FILE_APPEND); if ($was === $GLOBALS["argv"][3]) { exec("kill -9 " . getmypid()); sleep(5); } }
        public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->tun("pdf"); } public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void { $this->tun("eintrag"); } }
        PraxisherzSignatur\\Ablage::lauf(static fn() => new Weg(["base_url" => "https://t2med.example.org/fhir", "api_key" => "x"]), null, null, new PraxisherzModul("signatur", [], $argv[4])); echo "durchgelaufen";';
    @unlink("$dir/kill.txt");
    $aus = shell_exec('PRAXISHERZ_SUITE_HILFE=' . escapeshellarg((string)getenv('PRAXISHERZ_SUITE_HILFE')) . ' ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($skript) . ' -- ' . escapeshellarg(dirname(__DIR__) . '/src/bootstrap.php') . ' ' . escapeshellarg(Speicher::$data) . " $wo " . escapeshellarg($wv) . ' 2>&1');
    $v = Seite::vorgang($x);
    check($v['ablage'] === '' && \PraxisherzSignatur\Ablage::marke($v)->unklar() === [$offenTeil], "Dienst beendet in $wo: " . $v['marke'] . ' ' . $aus);
    $ab->akte = []; $ab->n = $ab->bei = 0; $ab->bei = -1;
    \PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
    check($ab->akte === [] && Seite::vorgang($x)['ablage'] === 'unklar', 'nächster Lauf wiederholt nichts');
    \PraxisherzSignatur\Ablage::nachgesehen($x, true, \PraxisherzSignatur\Ablage::marke(Seite::vorgang($x))->kennung());
    \PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
    check(array_diff($ab->akte, ['kontakt']) === array_filter([$rest]) && Seite::vorgang($x)['ablage'] === 'erledigt', '„Ja“: nur, was noch fehlt: ' . json_encode($ab->akte));
}
// Antwort der Kasse mit offenem Ausgang: dieselbe Frage; der neue Auftrag nennt, was schon steht
$xk = $neuerSignierter('', 'kasse', 'visit_abc-9');
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
$mk = new \PraxisherzMarke(); $mk->setzen(['Dokument'], 'ok', 1); $mk->setzen(['Akteneintrag'], 'unklar', 1);
@mkdir("$dir/austausch/von-kasse", 0770);
file_put_contents("$dir/austausch/von-kasse/$xk.json", json_encode(['vorgang' => $xk, 'ok' => false, 'meldung' => 'Zeitablauf', 'marke' => $mk->text()]));
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
check(Seite::vorgang($xk)['ablage'] === 'unklar', 'Kasse: ungeklärt');
\PraxisherzSignatur\Ablage::nachgesehen($xk, false, \PraxisherzSignatur\Ablage::marke(Seite::vorgang($xk))->kennung());
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
$ma = new \PraxisherzMarke((string)(json_decode((string)file_get_contents("$dir/austausch/an-kasse/$xk.json"), true)['marke'] ?? ''));
check($ma->steht('Dokument') && $ma->fehlt() === ['Akteneintrag'], 'neuer Auftrag an die Kasse mit Marke');
@unlink("$dir/austausch/an-kasse/$xk.json"); @unlink("$dir/austausch/an-kasse/$xk.pdf"); Speicher::pdo()->prepare("UPDATE vorgaenge SET ablage='hand' WHERE id=?")->execute([$xk]);
// Die Kasse bricht mitten im Schreiben ab und antwortet nie: „Erneut ablegen“ übernimmt ihre Marke, gefragt wird statt doppelt geschrieben
$xm = $neuerSignierter('', 'kasse', 'visit_abc-10');
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
$mk = new \PraxisherzMarke(); $mk->setzen(['Dokument'], 'ok', 1); $mk->setzen(['Akteneintrag'], 'laeuft', time() - 7200);
file_put_contents("$dir/austausch/an-kasse/$xm.marke", $mk->text());
Speicher::pdo()->prepare('UPDATE vorgaenge SET unterschrieben = ?, ablage_seit = ? WHERE id = ?')->execute([time() - 7200, time() - 7200, $xm]);
\PraxisherzSignatur\Ablage::erneut($xm);
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
check(\PraxisherzSignatur\Ablage::marke(Seite::vorgang($xm))->unklar() === ['Akteneintrag'] && Seite::vorgang($xm)['ablage'] === 'unklar', 'Marke der Kasse übernommen: ' . json_encode([Seite::vorgang($xm)['ablage'], Seite::vorgang($xm)['marke']]));
foreach (['json', 'pdf', 'marke'] as $endung) @unlink("$dir/austausch/an-kasse/$xm.$endung");
// Ebenso nach „von Hand abgelegt“ und zurückgenommen, und wenn die Antwort mit offenem Ausgang erst nach „Erneut ablegen“ gelesen wird
$haengt = static function () use ($xm, $dir, $mk): void {
    Speicher::pdo()->prepare("UPDATE vorgaenge SET ablage='an_kasse', marke='', unterschrieben=?, ablage_seit=? WHERE id=?")->execute([time() - 7200, time() - 7200, $xm]);
    file_put_contents("$dir/austausch/an-kasse/$xm.marke", $mk->text());
};
$haengt(); \PraxisherzSignatur\Ablage::vonHand($xm); \PraxisherzSignatur\Ablage::erneut($xm);
check(\PraxisherzSignatur\Ablage::marke(Seite::vorgang($xm))->unklar() === ['Akteneintrag'], '„von Hand“ zurückgenommen: Marke noch da');
$haengt(); unlink("$dir/austausch/an-kasse/$xm.marke"); \PraxisherzSignatur\Ablage::erneut($xm);
file_put_contents("$dir/austausch/von-kasse/$xm.json", json_encode(['vorgang' => $xm, 'ok' => false, 'meldung' => 'unterbrochen', 'marke' => $mk->text()]));
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
check(Seite::vorgang($xm)['ablage'] === 'unklar' && !is_file("$dir/austausch/von-kasse/$xm.json"), 'späte Antwort mit offenem Ausgang: gefragt, nicht neu geschrieben');
// Dienst beendet, bevor er die Antwort gespeichert hat: Sie liegt noch da und gilt beim nächsten Lauf
$haengt(); unlink("$dir/austausch/an-kasse/$xm.marke");
file_put_contents("$dir/austausch/von-kasse/$xm.json", json_encode(['vorgang' => $xm, 'ok' => true, 'meldung' => '']));
Speicher::pdo()->exec("CREATE TEMP TRIGGER halt BEFORE UPDATE OF marke ON vorgaenge BEGIN SELECT RAISE(ABORT, 'Abbruch'); END");
try { \PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([])); check(false, 'Abbruch'); } catch (PDOException) {}
Speicher::pdo()->exec('DROP TRIGGER halt');
check(is_file("$dir/austausch/von-kasse/$xm.json"), 'Antwort nicht verloren');
\PraxisherzSignatur\Ablage::lauf(fn() => $ab, null, null, $wegModul([]));
check(Seite::vorgang($xm)['status'] === 'uebertragen' && !is_file("$dir/austausch/von-kasse/$xm.json"), 'beim nächsten Lauf übernommen');
foreach (['json', 'pdf', 'marke'] as $endung) @unlink("$dir/austausch/an-kasse/$xm.$endung");
// PC des Vorgangs unbekannt: nie an irgendeinen Agent; „Erneut ablegen“ merkt den PC dieses Browsers
$wf->f = null; $wf->r = [];
$w4 = $wegVorgang('k-weg4');
Speicher::pdo()->prepare('UPDATE tokens SET bis = ? WHERE kontext = ?')->execute([time() - 1, 'k-weg4']);
Speicher::pdo()->prepare("UPDATE vorgaenge SET platz = '' WHERE id = ?")->execute([$w4]);
\PraxisherzSignatur\Ablage::lauf(fn() => $wf, null, null, $wegModul([]));
check(Seite::vorgang($w4)['ablage'] === 'fehler' && str_contains(Seite::vorgang($w4)['meldung'], 'PC dieses Vorgangs') && !glob("$dir/weg_erg/gdt-*.json"), 'PC unbekannt: ' . Seite::vorgang($w4)['meldung']);
\PraxisherzSignatur\Ablage::erneut($w4, str_repeat('cd', 8));
\PraxisherzSignatur\Ablage::lauf(fn() => $wf, null, null, $wegModul([]));
$wd = json_decode((string)file_get_contents(glob("$dir/weg_erg/gdt-*.json")[0] ?? '/dev/null'), true);
check(Seite::vorgang($w4)['ablage'] === 'erledigt' && ($wd['platz'] ?? '') === str_repeat('cd', 8), 'erneut: an diesen PC');
// Akteneintrag inhaltlich abgelehnt (422): nur er geht per GDT, die Kontaktdaten weiter über FHIR
$w5 = $wegVorgang('k-weg5');
$wn = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'api_key' => 'beispiel']) extends Fhir {
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {}
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void { throw new \RuntimeException('Kürzel unbekannt', 422); }
    public function kontaktSchreiben(string $patientId, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array { return ['telefon' => true, 'email' => false]; }
};
\PraxisherzSignatur\Ablage::lauf(fn() => $wn, null, null, $wegModul([]));
$wd = json_decode((string)file_get_contents(glob("$dir/weg_erg/gdt-*.json")[0] ?? '/dev/null'), true);
check(Seite::vorgang($w5)['kontakt_status'] === 'geschrieben' && Seite::vorgang($w5)['ablage'] === 'erledigt' && $wd['pdf'] === '' && $wd['text'] !== '', 'nur der Eintrag per GDT: ' . Seite::vorgang($w5)['meldung']);
// Patientenübergabe an die Kasse mit dem T2med-Zugang
Speicher::tokenMerken('k-ueb', 'tok-ueb', time() + 3600);
$code = \PraxisherzSignatur\Uebergabe::anKasse('k-ueb');
$ue = "$dir/austausch/uebergabe-kasse/" . \PraxisherzSignatur\Uebergabe::dateiname($code) . '.json';
$roh = (string)file_get_contents($ue);
$ud = json_decode($roh, true);
check(preg_match('/^[0-9a-f]{32}$/D', $code) === 1 && !is_file("$dir/austausch/uebergabe-kasse/$code.json") && !str_contains($ue, $code) && (fileperms($ue) & 0777) === 0660, 'Übergabe für die Kasse (0660), Dateiname ohne den Code');
check($ud['v'] === 2 && $ud['von'] === 'signatur' && !isset($ud['token'], $ud['kontext']) && !str_contains($roh, 'tok-ueb') && !str_contains($roh, 'k-ueb') && !str_contains($roh, $code), 'Übergabedatei ohne Token und Kontext im Klartext');
// So öffnet die Kasse (App::uebergabeEinloesen): Schlüssel nur aus dem Code der Adresse.
$kiste = base64_decode($ud['daten'], true);
$n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
$auf = fn(string $c) => sodium_crypto_secretbox_open(substr($kiste, $n), substr($kiste, 0, $n), sodium_crypto_generichash('praxisherz-uebergabe-v2|schluessel', hex2bin($c), SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
$innen = json_decode((string)$auf($code), true);
check($innen['kontext'] === 'k-ueb' && $innen['token'] === 'tok-ueb' && $innen['bis'] > time() && abs($innen['zeit'] - time()) < 5 && $innen['von'] === 'signatur', 'mit dem Code lesbar: Kontext, Token, Ablauf');
check($auf(str_repeat('0', 32)) === false && $auf(\PraxisherzSignatur\Uebergabe::dateiname($code)) === false, 'ohne den Code (auch mit dem Dateinamen) nicht lesbar');
check(\PraxisherzSignatur\Uebergabe::dateiname($code) === bin2hex(sodium_crypto_generichash('praxisherz-uebergabe-v2|datei', hex2bin($code), 16)), 'Dateiname wie in der Kasse berechnet');
$kasseApp = (string)file_get_contents(dirname(__DIR__, 2) . '/kasse/src/App.php');
check(str_contains($kasseApp, "'praxisherz-uebergabe-v2|datei'") && str_contains($kasseApp, "'praxisherz-uebergabe-v2|schluessel'"), 'Kasse rechnet mit denselben Marken');
wirft(fn() => \PraxisherzSignatur\Uebergabe::anKasse('k-unbekannt'), 'ohne gültigen Token keine Übergabe');
wirft(fn() => \PraxisherzSignatur\Uebergabe::anKasse('../x'), 'ungültiger Kontext');
check(\PraxisherzSignatur\Uebergabe::GUELTIG <= 180 && \PraxisherzSignatur\Uebergabe::aufraeumen() === 0 && is_file($ue), 'frische Übergabe bleibt beim Aufräumen');
touch($ue, time() - \PraxisherzSignatur\Uebergabe::GUELTIG - 5);
$altKlar = "$dir/austausch/uebergabe-kasse/" . str_repeat('a', 32) . '.json';   // frühere Fassung im Klartext, liegengeblieben
file_put_contents($altKlar, '{"kontext":"k-alt","token":"erfunden"}'); touch($altKlar, time() - 600);
$tmpRest = "$dir/austausch/uebergabe-kasse/." . str_repeat('b', 32) . '.tmp';
file_put_contents($tmpRest, 'x'); touch($tmpRest, time() - 600);
check(\PraxisherzSignatur\Uebergabe::aufraeumen() === 3 && !is_file($ue) && !is_file($altKlar) && !is_file($tmpRest), 'abgelaufene Übergaben, frühere Fassung und Zwischendateien werden weggeräumt');
$code2 = \PraxisherzSignatur\Uebergabe::anKasse('k-ueb');
$ue2 = "$dir/austausch/uebergabe-kasse/" . \PraxisherzSignatur\Uebergabe::dateiname($code2) . '.json';
touch($ue2, time() - 600);
$code3 = \PraxisherzSignatur\Uebergabe::anKasse('k-ueb');
check(!is_file($ue2) && $code3 !== $code2, 'die nächste Übergabe räumt alte weg');
check(str_contains((string)file_get_contents(dirname(__DIR__) . '/public/index.php'), 'Uebergabe::aufraeumen()')
    && preg_match('/UEBERGABE_GUELTIG = (\d+)/', (string)file_get_contents(dirname(__DIR__) . '/lib/paddienst.py'), $m) === 1 && (int)$m[1] === \PraxisherzSignatur\Uebergabe::GUELTIG, 'Seitenaufruf und Pad-Dienst räumen mit derselben Frist auf');
// Erklärung für Team und Praktikum aus dem Modul Personal: Auftrag einlösen, Vorgang mit der Vorlage „team“, PDF zurück an Personal (nie T2med).
$pa = "$dir/personal_signatur";
\PraxisherzSignatur\Personalauftrag::$austausch = $pa;
check(!\PraxisherzSignatur\Personalauftrag::da(), 'Personal: ohne Austauschordner nicht da');
mkdir("$pa/auftrag", 0770, true);
check(\PraxisherzSignatur\Personalauftrag::vorlage() > 0, 'Personal: Vorlage der Art team vorhanden');
check(!str_contains(Ansicht::seite('/', 'x', Seite::vorgaenge(), Seite::vorlagen(), true, true, '', '', null, null, Seite::pads(), null, ''), 'Schweigepflicht und Datenschutz (Team'), 'Personal: Team-Vorlage nicht in der Auswahl für Patienten');
$kenn = 'a1b2c3d4e5f60718';
$jetzt = time();
file_put_contents("$pa/auftrag/$kenn.json", json_encode(['format' => 1, 'kennung' => $kenn, 'name' => 'Lena Beispiel', 'vorname' => 'Lena', 'nachname' => 'Beispiel', 'zeit' => $jetzt]));
[$pv, $pm] = \PraxisherzSignatur\Personalauftrag::einloesen($kenn, 'chef', $praxis, $jetzt, $padT);
$v = Seite::vorgang($pv);
check($v['quelle'] === 'personal' && $v['quelle_ref'] === $kenn && $v['art'] === 'team' && $v['patient'] === 'Lena Beispiel' && str_contains($v['text'], 'Schweigepflicht'), 'Personal: Vorgang angelegt');
check(!is_file("$pa/auftrag/$kenn.json") && $pm !== '', 'Personal: Auftrag verbraucht');
$fehlt = false;
try { \PraxisherzSignatur\Personalauftrag::einloesen($kenn, 'chef', $praxis, $jetzt); } catch (InvalidArgumentException) { $fehlt = true; }
check($fehlt, 'Personal: Auftrag nur einmal');
file_put_contents("$pa/auftrag/0000000000000001.json", json_encode(['format' => 1, 'kennung' => '0000000000000001', 'name' => 'X', 'zeit' => $jetzt - 7200]));
$alt = false;
try { \PraxisherzSignatur\Personalauftrag::einloesen('0000000000000001', 'chef', $praxis, $jetzt); } catch (InvalidArgumentException) { $alt = true; }
check($alt, 'Personal: abgelaufener Auftrag abgelehnt');
$boese = false;
try { \PraxisherzSignatur\Personalauftrag::einloesen('../../etc/passwd', 'chef', $praxis, $jetzt); } catch (InvalidArgumentException) { $boese = true; }
check($boese, 'Personal: ungültige Kennung abgelehnt');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=?, ablage='' WHERE id=?")->execute([1795000000, $pv]);
file_put_contents("$dir/unterschriften/$pv.pdf", "%PDF-1.4 erfunden $pv");
$fake->aufrufe = [];
\PraxisherzSignatur\Ablage::lauf(fn() => $fake);
$v = Seite::vorgang($pv);
check($fake->aufrufe === [] && $v['status'] === 'uebertragen' && $v['ablage'] === 'personal', 'Personal: abgelegt, kein Aufruf an T2med');
check(is_file("$pa/fertig/$kenn.pdf") && (fileperms("$pa/fertig/$kenn.pdf") & 0777) === 0660, 'Personal: PDF im Austauschordner (0660)');
$fj = json_decode((string)file_get_contents("$pa/fertig/$kenn.json"), true);
check($fj['kennung'] === $kenn && $fj['zeit'] === 1795000000 && !isset($fj['name']), 'Personal: Rückmeldung ohne Namen');
check(str_contains(Ansicht::seite('/vorgaenge', 'x', Seite::vorgaenge(), Seite::vorlagen(), true, true, '', '', null, null, Seite::pads(), null, ''), 'In der Akte im Modul Personal abgelegt'), 'Personal: Stand in der Liste');
foreach (array_merge(glob("$pa/*/*") ?: [], glob("$pa/*/.*") ?: []) as $f) if (is_file($f)) unlink($f);
foreach (glob("$pa/*") ?: [] as $d) rmdir($d);
rmdir($pa);

foreach (array_merge(glob("$dir/austausch/*/*") ?: [], glob("$dir/austausch/*/.*") ?: []) as $f) if (is_file($f)) unlink($f);
foreach (glob("$dir/austausch/*") ?: [] as $d) rmdir($d);
rmdir("$dir/austausch");

// KI-Entwurf einer Vorlage: geprüft, ausgeschaltet gespeichert, nur erlaubte Bausteine
$kiJ = ['titel' => 'Reiseimpfberatung', 'art' => 'igel', 'bloecke' => [['typ' => 'text', 'text' => "# Reiseimpfberatung\n\nPatient: {{patient}}, Kosten: {{betrag}} €"],
    ['typ' => 'ankreuz', 'text' => 'Ich wurde über die Kosten informiert.', 'pflicht' => true], ['typ' => 'bild', 'datei' => 'x'], ['typ' => 'patientendaten', 'felder' => ['email']],
    ['typ' => 'einzel', 'frage' => 'Einverstanden?', 'optionen' => ['Ja', 'Nein'], 'einwilligung' => ['ja', 'nein']]]];
$kiP = \PraxisherzSignatur\KiEntwurf::pruefen($kiJ);
check(count($kiP['entwurf']['bloecke']) === 3 && !isset($kiP['entwurf']['bloecke'][2]['einwilligung']) && $kiP['vorschau'][1][1] === 'Ankreuzfeld · Pflicht', 'KI-Entwurf: nur erlaubte Bausteine, ohne Einwilligungs-Bedeutung');
$kiId = \PraxisherzSignatur\KiEntwurf::speichern($kiP['entwurf']);
$kiV = Seite::vorlage($kiId);
check($kiV && !(int)$kiV['aktiv'] && $kiV['art'] === 'igel' && $kiV['titel'] === 'Reiseimpfberatung', 'KI-Entwurf als ausgeschaltete Vorlage');
wirft(fn() => \PraxisherzSignatur\KiEntwurf::pruefen(['titel' => 'X', 'bloecke' => [['typ' => 'text', 'text' => 'Hallo {{geheim}}']]]), 'KI-Entwurf mit unbekanntem Platzhalter');
wirft(fn() => \PraxisherzSignatur\KiEntwurf::pruefen(['titel' => '', 'bloecke' => [['typ' => 'text', 'text' => 'Hallo']]]), 'KI-Entwurf ohne Titel');
check(mb_strlen(\PraxisherzSignatur\KiEntwurf::ANWEISUNG) < 8000, 'Anweisung passt in einen Auftrag');
Ansicht::$editorVorlage = 'neu';
check(str_contains(Ansicht::seite('/editor', 'tok', [], Seite::vorlagen(), true, true, null, null), 'data-ki-entwurf="'), 'Editor: Knopf „Mit KI erstellen“');
Ansicht::$editorVorlage = '';
Seite::vorlageLoeschen($kiId);
// „Daten prüfen“ am Pad: eigener Prozess, weil der Test ein eigenes Patientenverzeichnis anlegt
passthru(escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(__DIR__ . '/daten.php'), $rcDaten);
check($rcDaten === 0, 'Daten prüfen am Pad');
passthru(escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(__DIR__ . '/auskunft.php'), $rcAuskunft);
check($rcAuskunft === 0, 'Auskunft an Angehörige am Pad');
echo "Signatur-Tests grün.\n";
