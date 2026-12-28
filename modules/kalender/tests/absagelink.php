<?php
declare(strict_types=1);
// Link „Absagen: …“ in der SMS zu Terminen des Teams: Voraussetzungen, Wortlaut und Länge, Vorschau = verschickter Text, Absage durch den Patienten, Verlegen, Zurücknehmen und
// die Meldung an das Anliegen im Telefon. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Absagelink, Aktionen, Anliegen, Frei, Nachricht, Oeffnung, Online, Rueckgaengig, Speicher, Terminarten, Termine, VergebenAnsicht, Zeit};

$dir = einrichten();
foreach (['homepage', 'patienten', 'meldungen', 'telefon'] as $o) mkdir("$dir/$o", 0770);
$texte = static fn(array $mehr = [], string $name = 'Praxis Dr. Beispiel'): array => ['texte' => $mehr + ['rueck' => 10, 'praxis' => ['name' => $name, 'telefon' => '030 23125100']]];
verbinden($dir, [], [], $texte());
Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; Anliegen::$austausch = "$dir/telefon";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0170 1234567'], 'patient');
Verzeichnis::zuruecksetzen();
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$jetzt = Zeit::$jetzt;
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$sms = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []);
$leeren = static function () use ($dir): void { array_map('unlink', glob("$dir/ausgang/*") ?: []); };
$neu = static function (string $uhr, array $mehr = []) use ($tun, $k): array { [$m, $ziel] = $tun($mehr + ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => $uhr, 'patient' => MAX, 'handy' => '0170 1234567', 'sms' => 1, 'schon' => 1]); check(str_starts_with($m, 'Termin vergeben.') && !str_contains($m, 'Keine SMS'), $m); return Termine::eins($k, (int)substr((string)strrchr($ziel, '='), 1)); };
const LINK = '~ Absagen: https://www\.example\.org/\?pt#([A-Za-z0-9_-]{22}) ~';
$code = static function () use ($sms): string { $s = $sms(); check(count($s) === 1 && preg_match(LINK, $s[0]['text'], $m) === 1, 'Link in der SMS: ' . json_encode($s)); return $m[1]; };

// ---- Voraussetzungen: Homepage, SMS, Plugin, frischer Kontakt; Vorgabe an ----
check(Absagelink::an() && !Absagelink::gilt($k) && str_contains(Absagelink::fehlt($k), 'Noch kein Kontakt'), 'an, aber noch kein Kontakt');
$t = $neu('10:00');
check($sms()[0]['text'] === 'Guten Tag, Ihr Termin ist am Donnerstag, 14. Januar um 10:00 Uhr. Nur für akute Beschwerden, keine anderen Anliegen. Ihre Praxis Dr. Beispiel' && $t['link'] === '', 'ohne Kontakt wie bisher: ' . $sms()[0]['text']);
$leeren();
Online::schritt($k);
check(soll()['buchen'] === false && soll()['zeigen'] === false && soll()['angebot'] === [] && is_file(Online::marke()), 'der Weg zur Homepage steht, dort ist aber nichts zu buchen');
check(!str_contains((string)file_get_contents("$dir/homepage/soll.json"), 'Mustermann') && Online::zustand($k)['art'] === 'aus', 'ohne Patienten; „Online buchen“ bleibt aus');
bote(['plugin' => '0.16.0']); Online::schritt($k);
check(str_contains(Absagelink::fehlt($k), 'Plugin'), 'Plugin 0.16.0 genügt allein nicht, wenn die Online-Buchung aus ist');
bote(['plugin' => '0.17.0']); Online::schritt($k);
check(Absagelink::fehlt($k) === '' && Absagelink::gilt($k), 'alles da: ' . Absagelink::fehlt($k));
Zeit::$jetzt += 86500; check(str_contains(Absagelink::fehlt($k), 'mehr als einem Tag'), 'Homepage lange still: kein Link'); Zeit::$jetzt = $jetzt;
bote(['plugin' => '0.17.0', 'tabellen' => false, 'meldung' => 'Datenbank.']); check(!Absagelink::gilt($k), 'ohne Tabellen'); bote(['plugin' => '0.17.0']);
$adresse = Speicher::wert('online_adresse');
Speicher::setzen('online_adresse', 'https://www.example.org/' . str_repeat('a', 170)); check(str_contains(Absagelink::fehlt($k), 'zu lang'), 'überlange Adresse'); Speicher::setzen('online_adresse', $adresse);
$tun(['aktion' => 'schalter', 'was' => 'absagelink', 'an' => '0']);
check(!Absagelink::gilt($k) && !str_contains(Nachricht::text($k, $t, 'neu', true), 'Absagen:'), 'ausgeschaltet');
check($tun(['aktion' => 'schalter', 'was' => 'absagelink', 'an' => '1']) === ['Eingeschaltet.', '/einstellungen#absagelink'] && Absagelink::gilt($k), 'wieder an');
scheitert(fn() => $tun(['aktion' => 'schalter', 'was' => 'online_adresse', 'an' => '1']), InvalidArgumentException::class, 'nur bekannte Schalter');
scheitert(fn() => Aktionen::tun(modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']), ['aktion' => 'schalter', 'was' => 'absagelink'], 'ben', 'Ben'), InvalidArgumentException::class, 'nur mit dem Recht „einstellen“');

// ---- Wortlaut: höchstens 160 Zeichen, an jedem Tag gleich; zuerst fällt „Guten Tag, “, dann der Hinweissatz ----
$x = $t;
$platz = 'https://www.example.org/?pt#' . Absagelink::PLATZ;
check(mb_strlen(Absagelink::PLATZ) === 22, 'Platzhalter so lang wie der Code');
check(Nachricht::text($k, $x, 'neu', true) === "Ihr Termin ist am Donnerstag, 14. Januar um 10:00 Uhr. Absagen: $platz Ihre Praxis Dr. Beispiel", 'mit Hinweissatz zu lang: ' . Nachricht::text($k, $x, 'neu', true));
check(Nachricht::text($k, ['hinweis' => ''] + $x, 'neu', true) === "Guten Tag, Ihr Termin ist am Donnerstag, 14. Januar um 10:00 Uhr. Absagen: $platz Ihre Praxis Dr. Beispiel", 'ohne Hinweissatz passt alles');
check(Nachricht::text($k, ['hinweis' => 'Bitte pünktlich.'] + $x, 'neu', true) === "Ihr Termin ist am Donnerstag, 14. Januar um 10:00 Uhr. Bitte pünktlich. Absagen: $platz Ihre Praxis Dr. Beispiel", 'nur „Guten Tag“ fällt weg');
check(Nachricht::text($k, $x, 'verlegt', true) === "Ihr Termin ist jetzt am Donnerstag, 14. Januar um 10:00 Uhr. Absagen: $platz Ihre Praxis Dr. Beispiel", 'verlegt: ' . Nachricht::text($k, $x, 'verlegt', true));
check(Nachricht::text($k, $x, 'absage', true) === 'Guten Tag, Ihr Termin am Donnerstag, 14. Januar um 10:00 Uhr entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', 'Absage ohne Link');
foreach (['neu', 'verlegt', 'absage'] as $art) foreach ([true, false] as $eigen) foreach (['', 'Bitte pünktlich.', $t['hinweis'], str_repeat('Langer Satz. ', 9)] as $hinweis) {
    $formen = [];
    for ($monat = 1; $monat <= 12; $monat++) foreach (['8:05', '10:30'] as $uhr) {
        $tag = sprintf('2027-%02d-%02d', $monat, 2 * $monat);
        $s = Nachricht::text($k, ['tag' => $tag, 'uhr' => $uhr, 'hinweis' => $hinweis] + $x, $art, $eigen);
        check(mb_strlen($s) <= 160 || ($art === 'neu' && $eigen && !str_contains($s, 'Absagen:')), "$art: " . mb_strlen($s) . " Zeichen: $s");
        check($art === 'absage' || (str_contains($s, " Absagen: $platz Ihre Praxis")), "$art: Link, kein Punkt dahinter: $s");
        $formen[str_replace(Zeit::satz($tag, $uhr), '#', $s)] = 1;
    }
    check(count($formen) === 1, "$art: Wortlaut hängt nicht am Datum: " . json_encode(array_keys($formen), JSON_UNESCAPED_UNICODE));
}
// Wie im Telefon: Das Angebot enthält den Platzhalter für Tag und Uhrzeit, ersetzt ergibt er genau den verschickten Text
$a = Anliegen::angebot($k, '/kalender', MAX);
check(str_replace($a['platz'], Zeit::satz($t['tag'], $t['uhr']), $a['sms']) === Nachricht::text($k, $x, 'neu', true), 'Vorschau am Anliegen: ' . $a['sms']);
$aus = VergebenAnsicht::auskunft($k, MAX, '', 'akut');
$t = $neu('10:05');
$c = $code();
foreach ([$aus['texte']['eigen']['text'], $a['sms']] as $vorschau) check(str_replace([Nachricht::WANN, Absagelink::PLATZ], [Zeit::satz('2027-01-14', '10:05'), $c], $vorschau) === $sms()[0]['text'], 'Vorschau = verschickt: ' . $vorschau . ' | ' . $sms()[0]['text']);
check($t['link'] !== '' && !str_contains(json_encode(Speicher::zeilen('SELECT * FROM termine')), $c) && !str_contains(json_encode(Speicher::zeilen('SELECT * FROM nachrichten')), $c), 'der Code steht nirgends in der Datenbank');
// Name und Terminart hat die Praxis selbst eingeschaltet: Sie bleiben, der Hinweissatz weicht
verbinden($dir, [], [], $texte(['nennen' => ['name', 'termin']]));
$s = Nachricht::text(modul($dir), $t, 'neu', true);
check(str_contains($s, 'Mustermann') && str_contains($s, '(Akuttermin)') && str_contains($s, 'Absagen:') && !str_contains($s, 'keine anderen'), $s);
verbinden($dir, [], [], $texte([], str_repeat('Sehr langer Praxisname ', 9)));
foreach (['neu', 'verlegt'] as $art) check(mb_strlen(Nachricht::text(modul($dir), $t, $art, true)) <= 320, 'nie über 320 Zeichen');
verbinden($dir, [], [], $texte());

// ---- Der Patient sagt ab: Zeit frei, sichtbar für das Team, dieselbe Bestätigung wie online ----
$leeren();
$frei = static fn(string $uhr): bool => (bool)array_filter(Frei::tag('akut', '2027-01-14', Oeffnung::paket($k))['plaetze'], static fn(array $p): bool => $p['uhr'] === $uhr && $p['frei']);
sagtAb(str_repeat('A', 22)); Online::schritt($k);
check(Termine::eins($k, $t['id'])['stand'] === 'gebucht' && $sms() === [] && !$frei('10:05'), 'falscher Code bewirkt nichts');
$b = sagtAb($c); Online::schritt($k);
check(Termine::eins($k, $t['id'])['stand'] === 'abgesagt' && $frei('10:05') && in_array($b, soll()['quittung'], true), 'abgesagt, Zeit frei, quittiert');
check(Speicher::zeile("SELECT wer FROM verlauf WHERE termin = ? AND was = 'per Link abgesagt'", [$t['id']])['wer'] === 'Patient', 'im Verlauf steht der Patient');
Zeit::$jetzt += 240; Online::schritt($k); Zeit::$jetzt = $jetzt;
check(count($sms()) === 1 && $sms()[0]['text'] === 'Guten Tag, Ihr Termin am Donnerstag, 14. Januar um 10:05 Uhr ist abgesagt. Ihre Praxis Dr. Beispiel', 'Bestätigung: ' . json_encode($sms(), JSON_UNESCAPED_UNICODE));
$leeren();
sagtAb($c); Online::schritt($k);
check(Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND art = 'absage'", [$t['id']]) === 1, 'zweimal geklickt: eine Bestätigung');

// ---- Verlegen: Die erste und die zweite SMS führen zum selben, jetzt gültigen Termin ----
$t = $neu('10:10'); $eins = $code(); $leeren();
[, $ziel] = $tun(['aktion' => 'verlegen', 'id' => $t['id'], 'tag' => '2027-01-15', 'uhr' => '10:20', 'sms' => 1]);
$n = (int)substr((string)strrchr($ziel, '='), 1);
check($code() === $eins && Termine::eins($k, $t['id'])['link'] === '' && Termine::eins($k, $n)['link'] === $t['link'], 'derselbe Link am neuen Termin');
$leeren();
sagtAb($eins); Online::schritt($k);
check(Termine::eins($k, $n)['stand'] === 'abgesagt', 'die alte SMS sagt den jetzt gültigen Termin ab');
// Ein Termin ohne Link (SMS von früher) bekommt ihn beim Verlegen; zurückgenommen gilt wieder alles wie vorher
$t = $neu('10:15', ['sms' => '']); check($t['link'] === '', 'ohne SMS kein Link'); $leeren();
[, $ziel] = $tun(['aktion' => 'verlegen', 'id' => $t['id'], 'tag' => '2027-01-15', 'uhr' => '10:25', 'sms' => 1]);
check(Termine::eins($k, (int)substr((string)strrchr($ziel, '='), 1))['link'] !== '', 'verlegt: mit Link'); $code();
$tun(['aktion' => 'rueckgaengig', 'id' => (string)Rueckgaengig::offen($k, 'carla')['id']]);
check(Termine::eins($k, $t['id'])['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE link_hash IS NOT NULL AND stand = ?', ['gebucht']) === 1, 'Verlegung zurückgenommen, der Link gilt am alten Termin');
Termine::absagen($k, $t['id'], 'x'); $leeren();
// Ausgeschaltet: Links, die schon draußen sind, gehen weiter; der Dienst endet erst danach
$t = $neu('10:20'); $c = $code(); $leeren();
Absagelink::setzen(false);
check(Online::laeuft(), 'ein Link ist noch draußen');
sagtAb($c); Online::schritt($k);
check(Termine::eins($k, $t['id'])['stand'] === 'abgesagt', 'Absage geht auch nach dem Ausschalten');
Speicher::tun("UPDATE nachrichten SET stand = 'zurueck' WHERE stand = 'wartet'"); Online::schritt($k);
check(!Online::laeuft() && !is_file(Online::marke()) && !is_file("$dir/homepage/soll.json"), 'danach ist Ruhe');
Absagelink::setzen(true); Online::schritt($k); bote(['plugin' => '0.17.0']); Online::schritt($k);
// „Ist da“ oder schon vorbei: nichts geschieht mehr
$t = $neu('10:00', ['tag' => '2027-01-12']); $c = $code(); $leeren();
Zeit::$jetzt = uhr('2027-01-12', '10:01'); sagtAb($c); Online::schritt($k);
check(Termine::eins($k, $t['id'])['stand'] === 'gebucht', 'nach der Uhrzeit nicht mehr'); Zeit::$jetzt = $jetzt;

// ---- Nach außen gleich: richtige und falsche Codes, Termin des Teams oder nicht – Angebot und Quittung sehen gleich aus ----
$bild = [];
foreach (['richtig', 'falsch'] as $wie) {
    $t = $neu('10:30'); $c = $code(); $leeren();
    Online::schritt($k); $vor = soll();
    $b = sagtAb($wie === 'richtig' ? $c : str_repeat('B', 22)); Online::schritt($k);
    $nach = soll();
    $bild[] = [array_values(array_diff($nach['quittung'], $vor['quittung'])) === [$b], array_diff_key($nach, ['zeit' => 1, 'folge' => 1, 'quittung' => 1]) === array_diff_key($vor, ['zeit' => 1, 'folge' => 1, 'quittung' => 1]), $nach['folge'] === $vor['folge']];
    if ($wie === 'falsch') Termine::absagen($k, $t['id'], 'x');
}
check($bild[0] === $bild[1] && $bild[0] === [true, true, true], 'nach außen gleich: ' . json_encode($bild));

// ---- Anliegen im Telefon: Die Standdatei nennt den Patienten als den, der abgesagt hat; ein Verlust der Datei holt sich nach ----
$t = $neu('10:35'); $c = $code(); $leeren();
Speicher::tun("INSERT INTO vorgaenge(vorgang, termin, fuer) VALUES('20270112_090000-abc', ?, 'marke')", [$t['id']]);
Anliegen::abgleichen($k);
$stand = static fn(): array => (array)json_decode((string)file_get_contents("$dir/telefon/termine/20270112_090000-abc.json"), true);
check($stand()['stand'] === 'gebucht' && $stand()['wer'] === 'Carla Muster', 'vorher');
sagtAb($c); Online::schritt($k);
check($stand()['stand'] === 'abgesagt' && $stand()['wer'] === 'Patient' && !str_contains(json_encode($stand()), 'Mustermann'), 'der Dienst meldet es gleich: ' . json_encode($stand()));
echo "Kalender: Link zum Absagen in der SMS des Teams in Ordnung.\n";
