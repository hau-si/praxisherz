<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Wir liegen zurück“: eintragen, ändern, aufgeholt; die SMS an alle, die noch kommen (wer, welche Nummer, wie oft), Rückgängig, zwei Klicks zugleich, Verlegen und Absagen.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, Nachricht, Pflege, Rueckgaengig, Speicher, TagAnsicht, Terminarten, Termine, Verzug, Zeit};

const TEXT = 'Guten Tag, heute warten Sie etwa 30 Minuten länger. Bitte kommen Sie trotzdem pünktlich. Ihre Praxis Dr. Beispiel';
$bereit = static function (string $dir): PraxisherzModul {
    Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten";
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
    return modul($dir);
};
if (($argv[1] ?? '') === 'kind') {
    [, , $dir, $jetzt, $los, $ids] = $argv;
    Zeit::$jetzt = (int)$jetzt;
    $k = $bereit($dir);
    Verzug::lage($k);
    while (microtime(true) < (float)$los) usleep(50);
    echo count(Verzug::informieren($k, 30, explode(',', $ids), 'x')['nachrichten']);
    exit(0);
}
$dir = einrichten();
foreach (['patienten', 'meldungen'] as $o) mkdir("$dir/$o", 0770);
const TEXTE = ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]];
verbinden($dir, [], [], TEXTE);
$k = $bereit($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$max = Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0170 1234567'], 'patient');
Verzeichnis::zuruecksetzen();
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Ansicht::$r = ['kalender' => true]; Ansicht::$csrf = 'x';
$GLOBALS['kal_test_modul'] = $k;
$jetzt = Zeit::$jetzt;
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Beispiel');
$sms = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []);
// Der Ausgang der Basis hat alles verschickt
$fort = static function (bool $gut = true) use ($k, $dir): void { foreach (glob("$dir/ausgang/*.json") ?: [] as $f) { file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => $gut ? 'gesendet' : 'fehler', 'meldung' => $gut ? '' : 'Nummer nicht erreichbar'])); unlink($f); } Nachricht::abgleichen($k); };
$neu = static fn(string $uhr, string $name, string $handy = '', bool $mitSms = true, array $p = []): int => (static function () use ($k, $uhr, $name, $handy, $mitSms, $p): int {
    $id = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => Zeit::heute(), 'uhr' => $uhr, 'patient' => $p ?: ['nachname' => $name, 'vorname' => 'Eva', 'geburtsdatum' => '1980-01-01'], 'handy' => $handy], 'x')['id'];
    if ($mitSms && $handy !== '') Nachricht::senden($k, $id, 'neu', 'x');
    return $id;
})();
$gruende = static fn(): array => array_column(array_map(static fn(array $z): array => [$z['termin']['name'], $z['grund']], Verzug::lage($k)['anrufen']), 1, 0);
$bekommen = static fn(): array => array_column(Verzug::lage($k)['sms'], 'id');

// ---- Wer es wie erfährt ----
$a = $neu('10:00', '', '0170 1234567', true, MAX);
$b = $neu('10:05', 'Anders', '0151 23456781');
$fest = $neu('10:10', 'Ohnenummer');
$still = $neu('10:15', 'Stille', '0151 23456782', false);
$da = $neu('10:20', 'Schonda', '0151 23456783');
$weg = $neu('10:25', 'Weg', '0151 23456784');
$wechsel = $neu('10:30', 'Wechsel', '0151 23456785');
$fort();
$spaeter = $neu('10:35', 'Unterwegs', '0151 23456786');
$morgen = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-13', 'uhr' => '8:00', 'patient' => ['nachname' => 'Morgen'], 'handy' => '0151 23456787'], 'x')['id'];
Termine::stand($k, $da, 'da', 'x');
Termine::absagen($k, $weg, 'x');
check(Verzug::heute() === null && Verzug::lage($k) === ['sms' => [], 'anrufen' => [], 'informiert' => []], 'ohne Verzug nichts');
$vorher = TagAnsicht::stand($k);
check($tun(['aktion' => 'verzug', 'minuten' => '30']) === ['', '/'] && Verzug::heute() === ['minuten' => 30, 'seit' => $jetzt, 'wer' => 'Carla Beispiel'], 'eingetragen');
check(TagAnsicht::stand($k) !== $vorher, 'andere PCs laden neu');
check(count($sms()) === 1, 'nichts geht von selbst hinaus');
check($bekommen() === [$a, $b, $wechsel], 'nur wer noch kommt und schon die SMS zum Termin hat: ' . json_encode($bekommen()));
check($gruende() === ['Ohnenummer, Eva' => 'keine Handynummer', 'Stille, Eva' => 'hat keine SMS zum Termin bekommen', 'Unterwegs, Eva' => 'die SMS zum Termin ist noch unterwegs'], json_encode($gruende(), JSON_UNESCAPED_UNICODE));
$fort();
check(in_array($spaeter, $bekommen(), true), 'sobald die SMS zum Termin hinaus ist, geht auch diese');
Termine::angabenAendern($k, $wechsel, ['handy' => '0151 99999999'], 'x');
check($gruende()['Wechsel, Eva'] === 'neue Handynummer, noch ohne SMS', 'nur die Nummer, an die schon eine ging');
Termine::angabenAendern($k, $wechsel, ['handy' => '0151 23456785', 'notiz' => 'x'], 'x');
check(in_array($wechsel, $bekommen(), true), 'wieder die alte Nummer');
// SMS aus der Zeit vor dem Prüfwert: gelten, solange niemand die Angaben geändert hat
Speicher::tun("UPDATE nachrichten SET nummer = ''");
check(in_array($b, $bekommen(), true) && $gruende()['Wechsel, Eva'] === 'neue Handynummer, noch ohne SMS', 'ohne Prüfwert vorsichtig');
Nachricht::senden($k, $wechsel, 'neu', 'x', '', true); $fort();
check(in_array($wechsel, $bekommen(), true), 'neue SMS zum Termin, wieder dabei');
$db = new PDO('sqlite:' . PraxisherzPatienten::$ordner . '/patienten.sqlite');
$db->exec("UPDATE patienten SET einw_sms = 'nein'"); Verzeichnis::zuruecksetzen();
check($gruende()['Mustermann, Max'] === 'möchte keine SMS', 'nie bei „keine SMS“');
$db->exec("UPDATE patienten SET einw_sms = ''"); Verzeichnis::zuruecksetzen();

// ---- Die SMS: ein Klick, für alle gleich ----
$html = TagAnsicht::seite($k, Zeit::heute());
check(str_contains($html, 'Etwa 30 Minuten Verzug</strong> seit 09:00 <small>(Carla Beispiel)</small>') && str_contains($html, '4 Patienten per SMS informieren') && str_contains($html, TEXT) && str_contains($html, 'Bitte anrufen: 2'), 'Streifen: ' . substr($html, (int)strpos($html, 'kal-verzug'), 600));
check(!str_contains(TagAnsicht::seite($k, '2027-01-13'), 'Minuten Verzug'), 'nur an heute');
$ids = implode(',', [$a, $b, $wechsel, $spaeter, $fest, $still, $da, $weg, $morgen]);
scheitert(fn() => $tun(['aktion' => 'verzug-sms', 'minuten' => '15', 'ids' => $ids]), InvalidArgumentException::class, 'gezeigt waren andere Minuten');
check($sms() === [], 'dann geht nichts hinaus');
check($tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => $ids]) === ['', '/'], 'vier SMS');
check(array_unique(array_column($sms(), 'text')) === [TEXT] && array_column($sms(), 'an') !== [] && !array_diff(array_column($sms(), 'an'), ['+491701234567', '+4915123456781', '+4915123456785', '+4915123456786']), 'eine SMS, neutral, für alle gleich: ' . json_encode($sms()));
check(count(Verzug::lage($k)['informiert']) === 4 && $bekommen() === [] && count($gruende()) === 2, 'danach informiert');
check(str_contains(TagAnsicht::seite($k, Zeit::heute()), '4 informiert') && substr_count(TagAnsicht::seite($k, Zeit::heute()), 'weiß vom Verzug') === 4, 'steht am Termin');
scheitert(fn() => $tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => $ids]), InvalidArgumentException::class, 'zweiter Klick: keine zweite SMS');
check(count($sms()) === 4 && Termine::eins($k, $a)['sms']['art'] === 'neu' && Nachricht::gescheitert() === [], 'die SMS zum Termin bleibt die SMS zum Termin');
// Rückgängig: nichts ging hinaus, alle stehen wieder da
$r = Rueckgaengig::offen($k, 'carla');
check($r['text'] === 'Patienten informiert. Die SMS werden gleich verschickt.', $r['text']);
check($tun(['aktion' => 'rueckgaengig', 'id' => (string)$r['id']])[0] === 'Zurückgenommen. Es ging keine SMS hinaus.' && $sms() === [] && count($bekommen()) === 4 && Verzug::heute()['minuten'] === 30, 'Rückgängig nimmt nur die SMS zurück');
$tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => (string)$a]);
$fort();
scheitert(fn() => $tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]), InvalidArgumentException::class, 'schon verschickt');
check(Verzug::lage($k)['informiert'] === [$a], 'bleibt informiert');

// ---- Ändern: mehr Verspätung informiert noch einmal, weniger nicht; „seit“ bleibt ----
Zeit::$jetzt = $jetzt + 900;
$tun(['aktion' => 'verzug', 'minuten' => '45']);
check(Verzug::heute()['seit'] === $jetzt && in_array($a, $bekommen(), true), '45 Minuten: noch einmal möglich');
$tun(['aktion' => 'verzug', 'minuten' => '15']);
check(!in_array($a, $bekommen(), true), '15 Minuten: weiß schon von 30');
scheitert(fn() => $tun(['aktion' => 'verzug', 'minuten' => '20']), InvalidArgumentException::class, 'nur die vier Zeiten');
scheitert(fn() => $tun(['aktion' => 'verzug', 'minuten' => 'x']), InvalidArgumentException::class, 'nur Zahlen');
check($tun(['aktion' => 'verzug', 'minuten' => '0'])[1] === '/' && Verzug::heute() === null, 'aufgeholt');
$tun(['aktion' => 'verzug', 'minuten' => '30']);
check(!in_array($a, $bekommen(), true) && Verzug::heute()['seit'] === Zeit::$jetzt, 'verklickt: dieselbe SMS geht nicht noch einmal');
$tun(['aktion' => 'verzug', 'minuten' => '0']);
Zeit::$jetzt = $jetzt + 2700; $tun(['aktion' => 'verzug', 'minuten' => '30']);
check(in_array($a, $bekommen(), true), 'ein neuer Verzug später am Tag');
Zeit::$jetzt = $jetzt;

// ---- Was noch im Ausgang wartet, geht mit einer überholten Angabe nicht mehr hinaus ----
$tun(['aktion' => 'verzug', 'minuten' => '0']); $tun(['aktion' => 'verzug', 'minuten' => '30']);
$tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => "$b,$wechsel"]);
check(count($sms()) === 2 && $sms()[0]['bis'] - time() <= 900 && $sms()[0]['bis'] - time() > 890, 'höchstens eine Viertelstunde im Ausgang');
check($tun(['aktion' => 'verzug', 'minuten' => '30'])[0] === '' && count($sms()) === 2, 'dieselbe Zeit noch einmal gewählt: nichts ändert sich');
check($tun(['aktion' => 'verzug', 'minuten' => '45'])[0] === '2 SMS wurden noch angehalten.' && $sms() === [] && !array_diff([$b, $wechsel], $bekommen()), 'aus 30 werden 45: nicht erst die eine, dann die andere SMS');
$tun(['aktion' => 'verzug-sms', 'minuten' => '45', 'ids' => (string)$b]);
check($tun(['aktion' => 'verzug', 'minuten' => '0'])[0] === 'Eine SMS wurde noch angehalten.' && $sms() === [] && Rueckgaengig::offen($k, 'carla') === null, 'aufgeholt: keine SMS mehr');
$tun(['aktion' => 'verzug', 'minuten' => '30']);
check(in_array($b, $bekommen(), true), 'er weiß noch nichts');
Zeit::$jetzt = uhr('2027-01-12', '10:01');
$tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => (string)$b]);
check(count($sms()) === 1 && $sms()[0]['bis'] - time() <= 240, 'nie nach dem Beginn des Termins');
$tun(['aktion' => 'verzug', 'minuten' => '0']);
Zeit::$jetzt = $jetzt;

// ---- Kommt die SMS nicht an, steht der Patient zum Anrufen da ----
$tun(['aktion' => 'verzug', 'minuten' => '0']); $tun(['aktion' => 'verzug', 'minuten' => '30']);
$tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => (string)$b]); $fort(false);
check($gruende()['Anders, Eva'] === 'SMS nicht verschickt' && Nachricht::gescheitert() === [], 'bitte anrufen');
// Der Grund des Anbieters kann die Nummer nennen: Er verschwindet mit den Namen
Speicher::tun("UPDATE nachrichten SET stand = 'fehler', meldung = 'Empfänger +4915123456781 gesperrt' WHERE termin = ? AND art = 'neu'", [$b]);
check(str_contains(TagAnsicht::seite($k, Zeit::heute()), 'SMS nicht verschickt<span data-kal-p>: Empfänger +4915123456781 gesperrt</span>'), 'Namen ausblenden: auch die Nummer im Grund');
Speicher::tun("UPDATE nachrichten SET stand = 'gesendet', meldung = '' WHERE termin = ? AND art = 'neu'", [$b]);
unlink("$dir/verb/kalender.json"); $ohne = modul($dir);
check(Verzug::lage($ohne)['sms'] === [], 'ohne SMS-Verbindung alle anrufen');
verbinden($dir, [], [], TEXTE); $k = modul($dir);

// ---- Verlegen am selben Tag: weiß es schon; Absage hält eine wartende SMS an; Zurücknehmen und Pflege gehen ----
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Beispiel');
$n = Termine::verlegen($k, $a, ['tag' => Zeit::heute(), 'uhr' => '10:40'], 'x')['id'];
check(Verzug::lage($k)['informiert'] === [$n], 'verlegt: weiß vom Verzug schon');
check(Termine::verlegenZurueck($k, $n, 'x') === $a && Verzug::lage($k)['informiert'] === [$a], 'und zurück');
$tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => (string)$wechsel]);
check(count($sms()) === 1, 'wartet');
$h = Termine::verlegen($k, $wechsel, ['tag' => '2027-01-14', 'uhr' => '10:40'], 'x');
check($sms() === [] && $h['hinweise'] === [], 'an einem anderen Tag gilt der Verzug nicht: SMS angehalten, ohne falschen Hinweis ' . json_encode($h));
$tun(['aktion' => 'verzug-sms', 'minuten' => '30', 'ids' => (string)$spaeter]);
Termine::absagen($k, $spaeter, 'x');
check($sms() === [], 'abgesagt: keine SMS mehr');
// Vorbei ist vorbei
Zeit::$jetzt = uhr('2027-01-12', '10:06');
check(!in_array($b, $bekommen(), true) && !isset($gruende()['Anders, Eva']), 'nach der Uhrzeit nicht mehr');
Zeit::$jetzt = uhr('2027-01-13', '7:00');
check(Verzug::heute() === null, 'am nächsten Tag ist alles wie immer');
Zeit::$jetzt = uhr('2027-02-12', '7:00');
Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM verzug_info') === 0 && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'aufgeräumt');
Zeit::$jetzt = $jetzt;

// ---- Zwei PCs klicken im selben Augenblick: je Termin eine SMS ----
$ids = []; foreach (['10:00', '10:05', '10:10', '10:15', '10:20'] as $i => $u) $ids[] = $neu($u, "Muster$i", '0151 2345670' . $i);
$fort(); Verzug::setzen($k, 30, 'x');
$los = (string)(microtime(true) + 1.5); $kinder = [];
for ($i = 0; $i < 4; $i++) $kinder[] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'kind', $dir, (string)Zeit::$jetzt, $los, implode(',', $ids)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
$summe = 0; foreach ($kinder as [$p, $r]) { $x = stream_get_contents($r[1]); $f = stream_get_contents($r[2]); check($f === '' && ctype_digit($x), "Kind: $x $f"); $summe += (int)$x; proc_close($p); }
check($summe === 5 && count($sms()) === 5, "zusammen fünf SMS, nicht $summe");

// ---- Ausschalten, Rechte, Länge ----
check($tun(['aktion' => 'schalter', 'was' => 'verzug', 'an' => '0']) === ['Ausgeschaltet.', '/einstellungen#verzug'] && Verzug::heute() === null && !str_contains(TagAnsicht::seite($k, Zeit::heute()), 'Wir liegen zurück'), 'ausgeschaltet: kein Knopf, kein Streifen');
scheitert(fn() => $tun(['aktion' => 'verzug', 'minuten' => '30']), InvalidArgumentException::class, 'ausgeschaltet');
$tun(['aktion' => 'schalter', 'was' => 'verzug', 'an' => '1']);
foreach (['verzug', 'verzug-sms'] as $x) scheitert(fn() => Aktionen::tun(modul($dir, ['PRAXISHERZ_RECHTE' => 'einstellen']), ['aktion' => $x, 'minuten' => '30'], 'x', 'x'), InvalidArgumentException::class, 'Recht kalender');
foreach (['Praxis Dr. Beispiel', '', 'Gemeinschaftspraxis Dr. med. Erika Beispiel und Dr. med. Max Mustermann', str_repeat('Langer Name – ', 12)] as $name) foreach (Verzug::MINUTEN as $m) {
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => $name, 'telefon' => '']]]);
    $s = Nachricht::verzugText(modul($dir), $m);
    check(mb_strlen($s) <= 160 && str_contains($s, "etwa $m Minuten länger") && !str_contains($s, '–'), "Länge: $s");
}
// ---- Eigener Text aus Praxis → Texte und Signatur; ein unbrauchbarer (zu langer) fällt auf die Vorgabe zurück ----
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => ''], 'fest' => ['verzug_sms' => ['betreff' => '', 'text' => 'Wir verspäten uns um {{minuten}} Minuten. {{praxis}}']]]]);
check(Nachricht::verzugText(modul($dir), 45) === 'Wir verspäten uns um 45 Minuten. Praxis Dr. Beispiel', Nachricht::verzugText(modul($dir), 45));
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => ''], 'fest' => ['verzug_sms' => ['betreff' => '', 'text' => str_repeat('zu lang ', 60) . '{{minuten}}']]]]);
check(str_contains(Nachricht::verzugText(modul($dir), 15), 'etwa 15 Minuten länger'), 'zu lang: Vorgabe');
echo "Kalender: „Wir liegen zurück“ in Ordnung.\n";
