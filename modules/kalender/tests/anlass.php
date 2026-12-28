<?php
declare(strict_types=1);
// „Worum geht es?“: Ein Stichwort bestimmt Terminart, Dauer und Fragebogen; Fragebogen am Termin (Austausch mit dem Modul Fragebogen, hier nachgestellt); KI als letzter Schritt (nachgestellt).
// Es wird nichts verschickt. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, AnlassAnsicht, AnlassKi, Anliegen, Ansicht, Auskunft, EinstWoerter, Frei, Hinweise, Mehrere, Nachricht, Oeffnung, RegelnAktionen, Rueckgaengig, Speicher, TagAnsicht, Terminarten, Terminbogen, Termine, VergebenAnsicht, Woerter, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'austausch/uebergabe', 'bogen', 'bogen/antworten'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Terminbogen::$austausch = "$dir/bogen";
$ki = static fn(array $anbieter): array => ['ki' => ['ausgang' => "$dir/ki", 'anbieter' => $anbieter]];
$lokal = ['id' => 'aaaaaaaa', 'name' => 'KI im Haus', 'art' => 'lokal', 'extern' => false, 'modell' => 'm', 'bereit' => true]; $fern = ['id' => 'bbbbbbbb', 'name' => 'Ferner Dienst', 'art' => 'openai', 'extern' => true, 'modell' => 'm', 'bereit' => true];
verbinden($dir, [], [], $ki([$lokal, $fern]));
Speicher::$data = "$dir/daten";
$k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678'], 'patient');
Verzeichnis::zuruecksetzen();
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');

Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Speicher::tun("UPDATE terminarten SET dauer = 10, takt = 10 WHERE kennung = 'akut'");
$vor = Terminarten::speichern($k, '', ['name' => 'Vorsorge', 'dauer' => '20', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'labor', 'hinweis' => '']);
Terminarten::zeitenSpeichern($k, $vor, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-10'));

// ---- Bögen des Moduls Fragebogen: Liste nur, solange sie frisch ist
$bogenPaar = sodium_crypto_box_keypair();
$liste = static fn(int $zeit) => file_put_contents("$dir/bogen/kurzboegen.json", json_encode(['format' => 1, 'zeit' => $zeit, 'schluessel' => base64_encode(sodium_crypto_box_publickey($bogenPaar)), 'boegen' => [['id' => 7, 'titel' => 'Vorsorge vorbereiten', 'symbol' => 'dokument', 'ab' => 18], ['id' => 8, 'titel' => 'Nur Erwachsene', 'symbol' => 'x<', 'ab' => 60]]]));
$liste(time() - 7200); check(Terminbogen::liste() === [], 'alte Liste zählt nicht');
$liste(time()); check(array_column(Terminbogen::liste(), 'titel') === ['Vorsorge vorbereiten', 'Nur Erwachsene'] && Terminbogen::liste()[8]['symbol'] === 'dokument', 'Bögen des Moduls Fragebogen');

// ---- Einstellungen: Dauer und Fragebogen je Anlass
$an = static function (array $in) use ($tun): int { $tun(['aktion' => 'anlass-speichern', 'aktiv' => '1', 'symbol' => 'person', 'pos' => '50'] + $in); return Speicher::zahl('SELECT MAX(id) FROM anliegen'); };
$check = $an(['name' => 'Gesundheitsuntersuchung', 'terminart' => $vor, 'dauer' => '40', 'bogen' => '7', 'woerter' => 'Vorsorge, Checkup, durchchecken']);
$splitter = $an(['name' => 'Splitter im Finger', 'terminart' => 'akut', 'dauer' => '', 'bogen' => '', 'woerter' => 'Splitter, Holzdorn']);
$a = array_column(Terminarten::anliegen(), null, 'id');
check([(int)$a[$check]['dauer'], (int)$a[$check]['bogen'], $a[$check]['bogen_titel']] === [40, 7, 'Vorsorge vorbereiten'] && $a[$splitter]['dauer'] === null && $a[$splitter]['bogen'] === null, 'Dauer und Fragebogen: ' . json_encode($a[$check]));
foreach (['3', '300', '12', 'x'] as $falsch) scheitert(static fn() => $an(['name' => 'Falsch', 'dauer' => $falsch]), InvalidArgumentException::class, "Dauer $falsch");
$html = EinstWoerter::anlaesse(Terminarten::liste(false), $k)[0];
check(str_contains($html, 'name="dauer"') && str_contains($html, '40 Min., Fragebogen') && str_contains($html, '<option value="7" selected>Vorsorge vorbereiten') && str_contains($html, 'bogen_online'), 'Einstellungen');
unlink("$dir/bogen/kurzboegen.json");
check(str_contains(EinstWoerter::anlaesse(Terminarten::liste(false), $k)[0], 'gerade nicht verfügbar') && str_contains($html = AnlassAnsicht::suche($k, 'akut', ''), 'Gesundheitsuntersuchung') && !str_contains($html, 'Fragebogen'), 'ohne das Modul Fragebogen bleibt die Zuordnung stehen, geschickt wird nichts');
$liste(time());

// ---- Online zählt die Dauer der Terminart: Was länger braucht, vergibt nur das Team
check(!in_array('Gesundheitsuntersuchung', array_column(Woerter::fuerHomepage($k, Terminarten::eine($vor))['anlaesse'], 'name'), true) && in_array('Splitter im Finger', array_column(Woerter::fuerHomepage($k, Terminarten::eine('akut'))['anlaesse'], 'name'), true), 'online ohne die längeren Anlässe');

// ---- Suche: gleiche Regeln wie auf der Homepage, im Browser
$js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/anlass.js');
$kern = substr($js, $i = (int)strpos($js, '  var FUELL = '), (int)strpos($js, '  // ---- Ende der gemeinsamen Wortsuche') - $i);
check(strlen($kern) > 1500 && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/homepage/wordpress/praxisherz-hinweise/anfrage.js'), $kern), 'Wortsuche wörtlich wie in anfrage.js der Homepage');
$d = AnlassAnsicht::daten('akut');
$je = array_column($d, null, 'id');
check($je[$check]['art'] === $vor && $je[$check]['dauer'] === 40 && $je[$check]['bogen'] === 'Vorsorge vorbereiten' && $je[$splitter]['art'] === 'akut' && $je[$splitter]['dauer'] === 10, 'Terminart, Dauer und Bogen je Anlass');
if (is_string($node = trim((string)shell_exec('command -v node'))) && $node !== '') {
    $such = static function (string $text) use ($node, $d): array {
        $p = proc_open([$node, '-e', 'const a = require(process.argv[1]); let s = ""; process.stdin.on("data", (x) => s += x).on("end", () => { const e = JSON.parse(s); console.log(JSON.stringify(a.finden(e.text, e.liste).map((x) => x.id))); });', dirname(__DIR__) . '/public/assets/anlass.js'], [['pipe', 'r'], ['pipe', 'w']], $r);
        fwrite($r[0], (string)json_encode(['text' => $text, 'liste' => $d])); fclose($r[0]); $o = stream_get_contents($r[1]); proc_close($p);
        return (array)json_decode((string)$o, true);
    };
    foreach (['Checkup' => $check, 'vorsorge' => $check, 'möchte sich durchchecken lassen' => $check, 'splitter steckt noch' => $splitter, 'Holzdorn' => $splitter] as $text => $soll) check(($such($text)[0] ?? 0) === $soll, "„{$text}“: " . json_encode($such($text)));
    check($such('xyzzy') === [] && $such('ja') === [], 'nichts gefunden');
}

// ---- Seite „Termin vergeben“: Der Anlass wählt Dauer und Fragebogen vor, die Zeiten sind lang genug
Frei::$laenger = [];
$html = VergebenAnsicht::vergeben($k, $vor, 0, '', anlass: $check);
check(str_contains($html, 'data-kal-anlass-suche') && preg_match('/value="' . $check . '"[^>]*checked/', $html) === 1 && str_contains($html, 'data-dauer="40"') && str_contains($html, 'Fragebogen „Vorsorge vorbereiten“') && str_contains($html, 'name="anlass_wahl" value="' . $check . '"'), 'vorgewählt');
check(!str_contains($html, '09:40') || !str_contains($html, 'value="' . uhr('2027-01-13', '09:40') . '"'), 'nur Zeiten mit vierzig Minuten Platz');
Frei::$laenger = [];
// Mehrere Termine: Der Vorschlag rechnet mit der Dauer des Anlasses, sonst wäre beim Vergeben die Hälfte „nicht mehr frei“
$belegt = Termine::vergeben($k, ['terminart' => $vor, 'beginn' => uhr('2027-01-20', '08:20'), 'patient' => ['nachname' => 'Probe']], 'x')['id'];
$reihe = static fn(string $dauer): array => (static function () use ($dauer, $k, $vor): array { Frei::laengerAus(['art' => $vor, 'dauer' => $dauer]); $z = Mehrere::vorschlag($k, ['art' => $vor, 'beginn' => (string)uhr('2027-01-13', '08:00'), 'weg' => 'reihe', 'abstand' => '1', 'einheit' => 'wochen', 'anzahl' => '2']); Frei::$laenger = []; return array_column($z, 'uhr'); })();
check($reihe('') === ['08:00', '08:00'] && $reihe('40') === ['08:00', '08:40'] && $reihe('41') === ['08:00', '08:00'], 'Vorschlag mit längerem Anlass: ' . json_encode($reihe('40')));
Termine::absagen($k, $belegt, 'x');
// Eine Reihe mit längerem Anlass verlegen: jeder Termin mit seiner Dauer
$tun(['aktion' => 'vergeben', 'terminart' => $vor, 'patient' => ['nachname' => 'Reihe', 'vorname' => 'Rita'], 'anliegen' => [(string)$check], 'mehr' => [(string)uhr('2027-02-03', '08:00'), (string)uhr('2027-02-10', '08:00')], 'mehr_art' => [$vor, $vor], 'mehr_weg' => 'reihe:wochen:1:2']);
$r = array_map('intval', array_column(Speicher::zeilen("SELECT id FROM termine WHERE verbund IS NOT NULL AND stand = 'gebucht' ORDER BY beginn"), 'id'));
$belegt = Termine::vergeben($k, ['terminart' => $vor, 'beginn' => uhr('2027-02-11', '08:20'), 'patient' => ['nachname' => 'Probe']], 'x')['id'];
$m = $tun(['aktion' => 'verlegen', 'id' => (string)$r[0], 'ab_hier' => '1', 'beginn' => (string)uhr('2027-02-04', '08:00')])[0]; check(str_contains($m, 'Do 04.02. ') && !str_contains($m, '..'), $m);
$r = array_map(static fn(array $z): string => date('d.m. H:i', (int)$z['beginn']) . ' ' . ((int)$z['ende'] - (int)$z['beginn']) / 60, Speicher::zeilen("SELECT beginn, ende FROM termine WHERE verbund IS NOT NULL AND stand = 'gebucht' ORDER BY beginn"));
check($r === ['04.02. 08:00 40', '11.02. 08:40 40'], 'Reihe verlegt: ' . json_encode($r));

// ---- Vergeben: Die Dauer rechnet der Server aus dem Anlass; der Fragebogen geht erst nach „Rückgängig“ hinaus und nur an die hinterlegte Nummer
$max = MAX;
$in = ['aktion' => 'vergeben', 'terminart' => $vor, 'beginn' => (string)uhr('2027-01-13', '08:00'), 'patient' => $max, 'handy' => '0171 2345678', 'sms' => '1', 'anliegen' => [(string)$check], 'bogen' => '1'];
$tun($in);
$t = Termine::eins($k, $id = Speicher::zahl('SELECT MAX(id) FROM termine'));
check($t['ende'] - $t['beginn'] === 2400, 'vierzig Minuten: ' . ($t['ende'] - $t['beginn']));
check(scheitert(static fn() => Termine::vergeben($k, ['terminart' => $vor, 'beginn' => uhr('2027-01-13', '08:20'), 'patient' => ['nachname' => 'Probe']] , 'x'), RuntimeException::class, 'belegt') !== '', 'die ganze Zeit ist belegt');
$t['kennung'] = Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung'];
$auftraege = glob("$dir/bogen/auftraege/*.json");
check(count($auftraege) === 1, 'ein Auftrag');
$roh = (string)file_get_contents($auftraege[0]); $offen = json_decode($roh, true);
check(!str_contains($roh, 'Muster') && !str_contains($roh, '1970') && $offen['anliegen'] === $t['kennung'] && $offen['ab'] >= time() && $offen['ab'] <= time() + 110, 'im Ordner steht nichts über den Patienten');
$klar = json_decode((string)sodium_crypto_box_seal_open((string)base64_decode($offen['box']), $bogenPaar), true);
check([$klar['auftrag'], $klar['bogen'], $klar['name'], $klar['geburtsdatum'], $klar['telefon'], $klar['nummer']] === [basename($auftraege[0], '.json'), 7, 'Max Mustermann', '1970-04-01', '+491712345678', '4711'], 'Auftrag: ' . json_encode($klar));
$auftrag = $klar['auftrag'];
$zeile = static fn(): string => AnlassAnsicht::boegen($k, (array)Termine::eins($k, $GLOBALS['id']));
check(str_contains($zeile(), 'Fragebogen verschickt') && str_contains(scheitert(static fn() => $tun(['aktion' => 'bogen-schicken', 'id' => (string)$id]), InvalidArgumentException::class, 'doppelt'), 'schon ein Fragebogen'), 'nie zweimal');

// ---- Antworten: nur mit dem Schlüssel des Kalenders, zweimal Angekommenes ändert nichts
$pub = (string)base64_decode((string)file_get_contents("$dir/bogen/antwort-schluessel"));
$antwort = static function (array $d, ?string $name = null) use ($dir, $pub, $auftrag, $t): void { file_put_contents("$dir/bogen/antworten/" . ($name ?? $auftrag) . '-' . bin2hex(random_bytes(3)) . '.json.enc', base64_encode(sodium_crypto_box_seal((string)json_encode($d + ['format' => 1, 'auftrag' => $auftrag, 'anliegen' => $t['kennung'], 'zeit' => time()]), $pub))); };
$antwort(['stand' => 'pruefen', 'titel' => 'Vorsorge vorbereiten']);
check(Terminbogen::einsammeln($k) === 1 && str_contains($zeile(), 'freigeben'), 'Geburtsdatum stimmt nicht: erst freigeben');
$da = ['stand' => 'da', 'titel' => 'Vorsorge vorbereiten', 'warn' => ['Druck auf der Brust'], 'zeilen' => [['frage' => 'Rauchen', 'text' => 'nein <b>'], ['frage' => 'Beschwerden', 'text' => 'Druck auf der Brust', 'hinweis' => true]]];
$antwort($da, bin2hex(random_bytes(16))); $antwort(['stand' => 'da', 'auftrag' => bin2hex(random_bytes(16))]); file_put_contents("$dir/bogen/antworten/$auftrag-abcdef.json.enc", 'Unsinn');
check(Terminbogen::einsammeln($k) === 0 && !glob("$dir/bogen/antworten/*"), 'Fremdes und Unlesbares fällt weg');
$antwort($da);
$vorher = TagAnsicht::stand($k);
check(Terminbogen::einsammeln($k) === 1 && $vorher !== TagAnsicht::stand($k), 'da, die Tagesliste merkt es');
$html = $zeile();
check(str_contains($html, 'Warnzeichen im Fragebogen') && str_contains($html, 'nein &lt;b&gt;') && str_contains($html, 'data-kal-p') && str_contains($html, 'class="hinweis"'), 'Antworten am Termin: ' . $html);
check(in_array('Warnzeichen im Fragebogen', array_column(Hinweise::liste($k, ['kalender' => true], '/kalender'), 'titel'), true), 'Hinweis in der Seitenleiste');
check(!str_contains(json_encode(Speicher::zeilen('SELECT * FROM terminboegen')), 'Brust'), 'in der Datenbank verschlüsselt');
$antwort(['stand' => 'zurueck']); check(Terminbogen::einsammeln($k) === 0, 'Fertiges bleibt');
$tun(['aktion' => 'bogen-gesehen', 'auftrag' => $auftrag, 'id' => (string)$id]);
check(!str_contains($zeile(), '>Gesehen<') && str_contains($zeile(), 'Warnzeichen im Fragebogen') && !in_array('Warnzeichen im Fragebogen', array_column(Hinweise::liste($k, ['kalender' => true], '/kalender'), 'titel'), true), 'gesehen: Hinweis weg, Warnzeichen bleibt am Termin');
// Verlegen: Der Fragebogen zieht mit, die Dauer bleibt
$neu = Termine::verlegen($k, $id, ['tag' => '2027-01-14', 'uhr' => '08:40'], 'x')['id'];
check(count(Terminbogen::am($k, $neu)) === 1 && Terminbogen::am($k, $id) === [] && ($n = Termine::eins($k, $neu))['ende'] - $n['beginn'] === 2400, 'zieht um');

// ---- Zurücknehmen und Absagen: Was noch nicht hinausging, geht nicht mehr hinaus
$tun(['beginn' => (string)uhr('2027-01-15', '08:00'), 'patient' => ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 'zweiter' => '1'] + $in);
$id2 = Speicher::zahl('SELECT MAX(id) FROM termine');
check(count(glob("$dir/bogen/auftraege/*.json")) === 2, 'zweiter Auftrag');
Termine::absagen($k, $id2, 'x');
check(count(glob("$dir/bogen/auftraege/*.json")) === 1 && Terminbogen::am($k, $id2) === [], 'mit der Absage angehalten');
// Fremde Nummer, zu jung, kein Bogen: Der Termin steht, geschickt wird nichts
foreach ([[['patient' => $max, 'handy' => '0170 9999999'], 'hinterlegt'], [['patient' => ['nummer' => '', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburtsdatum' => '2015-01-01'], 'handy' => ''], 'ab 18'], [['patient' => ['nachname' => 'Probe'], 'handy' => ''], 'Geburtsdatum']] as $i => [$wer, $grund]) {
    $m = RegelnAktionen::nachVergeben($k, ['bogen' => '1'], (int)Termine::vergeben($k, $wer + ['terminart' => $vor, 'beginn' => uhr('2027-01-' . (18 + $i), '08:00'), 'anliegen' => [$check], 'zweiter' => '1'], 'x')['id'], 'x');
    check(str_contains($m, 'Kein Fragebogen') && str_contains($m, $grund), "$grund: $m");
}
check(RegelnAktionen::nachVergeben($k, [], $neu, 'x') === '' && count(glob("$dir/bogen/auftraege/*.json")) === 1, 'ohne Haken kein Fragebogen');

// ---- KI: ab Werk aus, extern nur mit Zustimmung, nie mit Namen, Nummern oder Adressen
check(AnlassKi::anbieter($k) === null && !str_contains(AnlassAnsicht::suche($k, 'akut', ''), 'data-ki'), 'ab Werk aus');
scheitert(static fn() => AnlassKi::fragen($k, 'Ohr'), InvalidArgumentException::class, 'aus');
check(str_contains(scheitert(static fn() => $tun(['aktion' => 'anlass-ki', 'anbieter' => 'bbbbbbbb']), InvalidArgumentException::class, 'extern'), 'Zustimmung'), 'extern nur mit Haken');
$tun(['aktion' => 'anlass-ki', 'anbieter' => 'bbbbbbbb', 'ja' => '1']);
check(AnlassKi::anbieter($k)['id'] === 'bbbbbbbb' && AnlassKi::einstellung()['zugestimmt']['name'] === 'Carla Muster', 'zugestimmt mit Name');
$z = Auskunft::sammeln()['ki'][0]; check($z['an'] === true && $z['extern'] === true && $z['grund'] === '' && $z['anbieter'] !== '', 'steht in den Übersichten der Basis');
$gesehen = null;
PraxisherzModul::$kiNachbau = static function (array $a) use (&$gesehen, $splitter): string { $gesehen = $a; return 'Gern: {"nr": [' . $splitter . ', 9999, "x", ' . $splitter . ']}'; };
$job = AnlassKi::fragen($k, 'Frau Dr. Erika Beispiel, 0171 2345678, geb. 01.02.1960, erika@example.org, es sticht im Gehörgang ' . str_repeat('x', 300));
check(!preg_match('/Beispiel|Erika|0171|1960|example/', $gesehen['text']) && str_contains($gesehen['text'], 'Gehörgang') && mb_strlen(explode('Satz: ', $gesehen['text'])[1]) <= 200, 'was hinausgeht: ' . $gesehen['text']);
check(AnlassKi::stand($k, $job) === ['stand' => 'fertig', 'ids' => [$splitter]], 'nur Nummern aus der Liste, jede einmal');
check(AnlassKi::lesen('kein JSON') === [] && AnlassKi::lesen('{"nr": "x"}') === [] && AnlassKi::stand($k, '../x')['stand'] === 'fehler', 'Unsinn');
PraxisherzModul::$kiNachbau = static function (): string { throw new RuntimeException('Geheime Meldung des Dienstes'); };
check(($e = AnlassKi::stand($k, AnlassKi::fragen($k, 'sticht')))['stand'] === 'fehler' && !str_contains($e['text'], 'Geheime'), 'Fehler der KI');
verbinden($dir, [], [], $ki([$lokal])); $k = $GLOBALS['kal_test_modul'] = modul($dir);
check(AnlassKi::anbieter($k) === null, 'Anbieter in der Basis entfernt');
$tun(['aktion' => 'anlass-ki', 'anbieter' => 'aaaaaaaa']); check(AnlassKi::anbieter($k)['extern'] === false && AnlassKi::einstellung()['zugestimmt'] === null, 'im Haus ohne Zustimmung');
$tun(['aktion' => 'anlass-ki', 'anbieter' => '']); check(AnlassKi::anbieter($k) === null, 'wieder aus');
$z = Auskunft::sammeln()['ki'][0]; check($z['an'] === false && $z['anbieter'] === '' && $z['grund'] === '', 'Übersichten: aus');
echo "Kalender: Anlass bestimmt Terminart, Dauer und Fragebogen; Antworten am Termin; KI-Suche in Ordnung.\n";
