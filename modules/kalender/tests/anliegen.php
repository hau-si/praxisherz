<?php
declare(strict_types=1);
// Modul kalender: Termin am Anliegen des Telefons – Übergabe, Vergeben mit einem Klick, SMS-Regeln, Rückgängig, Standdatei und Abbruch nach jedem Schritt.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Anliegen, Belegt, Bon, Nachricht, Pflege, Schon, Speicher, Terminarten, Termine, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'austausch/uebergabe'] as $o) mkdir("$dir/$o", 0700);
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
Verzeichnis::$ordner = PraxisherzPatienten::$ordner = "$dir/patienten";
PraxisherzPatienten::$meldungen = "$dir/meldungen";
Anliegen::$austausch = "$dir/austausch";
Speicher::$data = "$dir/daten";
verbinden($dir);
$k = modul($dir);
$ben = modul($dir, ['PRAXISHERZ_BENUTZER' => 'ben', 'PRAXISHERZ_NAME' => 'Ben%20Beispiel']);
Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.04.1970', 'handy' => '0151 23456789', 'nummer' => '4711'], 'patient', 'x');
Verzeichnis::speichern(0, ['nachname' => 'Probe', 'vorname' => 'Pia', 'geburt' => '03.04.1960', 'nummer' => '4712'], 'patient', 'x');
Verzeichnis::einwilligungSetzen(Verzeichnis::speichern(0, ['nachname' => 'Nein', 'vorname' => 'Nora', 'geburt' => '05.06.1970', 'handy' => '0152 1112223', 'nummer' => '4713'], 'patient', 'x'), 'nein', 'hand', 'x', null, 'sms');

/** Wie das Telefon: Angaben verschlüsselt ablegen, Code zurückgeben. */
$gib = static function (array $mehr = [], ?int $zeit = null) use ($dir): string {
    $code = bin2hex(random_bytes(16));
    $d = $mehr + ['zeit' => $zeit ?? time(), 'login' => 'carla', 'vorgang' => '20270112_085500_ab', 'kennung' => bin2hex(random_bytes(16)), 'fuer' => 'verschluesselt', 'patient' => MAX, 'handy' => '+4915123456789', 'weg' => 'sms', 'stimmt' => false, 'anlass' => 'Geheimes', 'rezept' => true, 'au' => true];
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    file_put_contents("$dir/austausch/uebergabe/" . Anliegen::name($code) . '.json', json_encode(['v' => 1, 'daten' => base64_encode($n . sodium_crypto_secretbox(json_encode($d), $n, Anliegen::schluessel($code)))]));
    return $code;
};
$klick = static fn(string $code, string $uhr, array $mehr = [], ?PraxisherzModul $wer = null, string $tag = '2027-01-12'): array => Anliegen::vergeben($wer ?? $k, $mehr + ['code' => $code, 'art' => 'akut', 'beginn' => uhr($tag, $uhr)], ($wer ?? $k)->benutzer(), ($wer ?? $k)->name());
$datei = static fn(string $v = '20270112_085500_ab'): ?array => json_decode((string)@file_get_contents("$dir/austausch/termine/$v.json"), true);
$auftraege = static fn(): array => array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []);
$leeren = static function (string $o = 'ausgang') use ($dir): void { foreach (glob("$dir/$o/*") ?: [] as $f) if (is_file($f)) unlink($f); };
$offen = static fn(): int => Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'");

// ---- Angebot ----
check(Anliegen::angebot($k, '/kalender', MAX) === null && !Anliegen::da(), 'ohne Terminzeiten kein Angebot');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(Anliegen::da(), 'mit Terminzeiten');
$a = Anliegen::angebot($k, '/kalender', MAX);
check(array_column($a['zeiten'], 'uhr') === ['10:00', '10:05', '10:10'] && $a['zeiten'][0]['nah'] === 'Heute' && $a['termine'] === [] && str_contains($a['sms'], $a['platz']) && str_contains($a['sms'], 'akute Beschwerden'), 'drei nächste Zeiten: ' . json_encode($a, JSON_UNESCAPED_UNICODE));

// ---- Ein Klick: Termin, SMS, Stand ----
$code = $gib();
check(!str_contains((string)file_get_contents(glob("$dir/austausch/uebergabe/*.json")[0]), 'Mustermann'), 'in der Übergabe steht nichts Lesbares');
$r = $klick($code, '10:30');
$t = Termine::eins($k, $r['termin']);
check($r['stand'] === 'gebucht' && $r['sms'] === 'wartet' && $r['wann'] === 'Di 12.01., 10:30 Uhr' && $r['rueck'] !== null && $r['grund'] === '', 'vergeben: ' . json_encode($r));
check($t['anlass'] === 'Geheimes' && $t['rezept'] && $t['au'] === null && $t['au_fragen'] && $t['quelle'] === 'telefon' && $t['name'] === 'Mustermann, Max', 'Anlass, Rezept und „AU erfragen“ stehen am Termin, Tage nie erfunden');
check(count($auftraege()) === 1 && $auftraege()[0]['an'] === '+4915123456789' && !str_contains($auftraege()[0]['text'], 'Geheimes'), 'eine SMS, ohne Anlass');
$d = $datei();
check(array_keys($d) === ['format', 'fassung', 'vorgang', 'termin', 'beginn', 'stand', 'sms', 'wer', 'zeit', 'fuer'] && $d['stand'] === 'gebucht' && $d['sms'] === 'wartet' && $d['wer'] === 'Carla Muster' && !preg_match('/Mustermann|4711|Geheim|Akut|1512345/', json_encode($d)), 'Standdatei ohne Patient, Terminart und Anlass: ' . json_encode($d));
check((fileperms("$dir/austausch/termine/20270112_085500_ab.json") & 0777) === 0660, 'das Telefon darf sie lesen');
check(glob("$dir/austausch/uebergabe/{,.}[!.]*", GLOB_BRACE) === [], 'Übergabe ist weg');
// Antwort verloren: Der Browser fragt mit derselben Kennung nach; es entsteht nichts Neues
$kennung = (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$r['termin']])['kennung'];
$s = Anliegen::stand($k, $kennung, 'carla');
check($s['termin'] === $r['termin'] && $s['sms'] === 'wartet' && $offen() === 1 && count($auftraege()) === 1 && Anliegen::stand($k, bin2hex(random_bytes(16)), 'carla') === ['stand' => 'unbekannt'], 'Nachfrage nach verlorener Antwort');
scheitert(fn() => $klick($code, '10:35'), InvalidArgumentException::class, 'derselbe Code ein zweites Mal');
// „Es wurde nichts vergeben“ bleibt wahr, auch wenn die Anfrage danach doch noch ankommt
$spaet = $gib(['vorgang' => 'spaet']);
check(Anliegen::stand($k, bin2hex(random_bytes(16)), 'carla', $spaet) === ['stand' => 'unbekannt'], 'Nachfrage vor der Anfrage');
scheitert(fn() => $klick($spaet, '10:35', ['zweiter' => 1]), InvalidArgumentException::class, 'die Anfrage kommt nach der Auskunft an');
check($offen() === 1 && $datei('spaet') === null, 'nichts vergeben');
// Zwei Personen, zwei Codes: Die zweite erfährt, wer schneller war
$m = scheitert(fn() => $klick($gib(['login' => 'ben']), '10:40', ['zweiter' => 1], $ben), Schon::class, 'zweiter Termin für dasselbe Anliegen');
check($m === 'Carla Muster hat für dieses Anliegen schon Di 12.01., 10:30 Uhr vergeben.' && $offen() === 1 && count($auftraege()) === 1, $m);

// ---- Rückgängig: Termin und SMS zusammen ----
scheitert(fn() => Anliegen::zurueck($ben, $r['termin'], 'ben', 'Ben Beispiel'), InvalidArgumentException::class, 'nur wer geklickt hat');
check(Anliegen::zurueck($k, $r['termin'], 'carla', 'Carla Muster')['stand'] === 'zurueck' && $auftraege() === [] && $offen() === 0 && kaestchen() === 0, 'Zeit frei, SMS nicht verschickt');
$z = $datei();
check($z['stand'] === 'zurueck' && $z['fassung'] > $d['fassung'], 'Stand „zurueck“ mit neuer Fassung');
check(Anliegen::zurueck($k, $r['termin'], 'carla', 'Carla Muster')['stand'] === 'zurueck', 'zweimal zurück schadet nicht');
// Danach geht ein neuer Termin; ist die SMS hinaus, bleibt alles
$r = $klick($gib(), '10:30');
$leeren();
check(str_starts_with(scheitert(fn() => Anliegen::zurueck($k, $r['termin'], 'carla', 'Carla Muster'), InvalidArgumentException::class, 'zu spät'), 'Zu spät: Die SMS ist schon unterwegs.') && $offen() === 1 && $datei()['stand'] === 'gebucht', 'zu spät: Termin bleibt');

// ---- Verlegt und abgesagt: Das Anliegen folgt ----
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$f = $datei()['fassung'];
$tun(['aktion' => 'verlegen', 'id' => $r['termin'], 'tag' => '2027-01-14', 'uhr' => '10:20']);
Anliegen::abgleichen($k);
$d = $datei();
check($d['stand'] === 'verlegt' && $d['beginn'] === uhr('2027-01-14', '10:20') && $d['termin'] !== $r['termin'] && $d['fassung'] > $f, 'verlegt: neuer Termin am selben Anliegen');
$tun(['aktion' => 'rueckgaengig', 'id' => Speicher::zahl('SELECT id FROM rueck')]);
Anliegen::abgleichen($k);
check($datei()['stand'] === 'gebucht' && $datei()['termin'] === $r['termin'] && $datei()['beginn'] === uhr('2027-01-12', '10:30'), 'Verlegung zurückgenommen: der alte gilt wieder');
$tun(['aktion' => 'absagen', 'id' => $r['termin']]);
Anliegen::abgleichen($k);
check($datei()['stand'] === 'abgesagt', 'abgesagt');
check(Anliegen::abgleichen($k) === 0, 'nichts Neues: nichts geschrieben');

// ---- SMS-Regeln ----
$leeren();
$nr = static fn(string $v): array => ['vorgang' => $v];
$pia = ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburtsdatum' => '1960-04-03'];
$r = $klick($gib($nr('p1') + ['patient' => $pia, 'handy' => '+491601234567', 'stimmt' => true]), '10:00');
check($r['sms'] === 'keine' && $r['grund'] !== '' && $auftraege() === [] && glob("$dir/meldungen/*") === [] && $datei('p1')['sms'] === 'keine', 'nicht hinterlegt, ohne „Nummer stimmt“: Termin steht, keine SMS, nichts eingetragen');
Anliegen::zurueck($k, $r['termin'], 'carla', 'Carla Muster');
$r = $klick($gib($nr('p2') + ['patient' => $pia, 'handy' => '+491601234567', 'stimmt' => true]), '10:00', ['stimmt' => 1]);
$meldung = json_decode((string)file_get_contents(glob("$dir/meldungen/*.json")[0]), true);
check($r['sms'] === 'wartet' && count($auftraege()) === 1 && $meldung['kontakt_bestaetigt'] === true && $meldung['wer'] === 'Carla Muster' && str_contains($auftraege()[0]['text'], 'akute Beschwerden'), '„Nummer stimmt“: eingetragen und verschickt: ' . json_encode($r));
$leeren(); $leeren('meldungen');
$r = $klick($gib($nr('p3') + ['handy' => '+491609999999', 'stimmt' => false]), '10:05', ['stimmt' => 1, 'zweiter' => 1]);
check($r['sms'] === 'keine' && $auftraege() === [] && glob("$dir/meldungen/*") === [], 'andere Nummer als hinterlegt: keine SMS, auch nicht mit untergeschobenem „stimmt“');
$nora = ['nummer' => '4713', 'vorname' => 'Nora', 'nachname' => 'Nein', 'geburtsdatum' => '1970-06-05'];
check($klick($gib($nr('n1') + ['patient' => $nora, 'handy' => '+491521112223']), '10:10')['sms'] === 'keine' && $auftraege() === [], 'möchte keine SMS');
check($klick($gib($nr('n2') + ['patient' => $nora, 'handy' => '', 'weg' => 'mail']), '10:15', ['zweiter' => 1])['sms'] === 'keine' && $auftraege() === [], 'E-Mail-Anliegen: Mitteilen macht das Telefon');
$leeren();
check($klick($gib($nr('n4') + ['weg' => 'keine']), '10:35', ['zweiter' => 1])['sms'] === 'keine' && $auftraege() === [], 'das Telefon hat „keine SMS“ gezeigt: Dann geht auch keine hinaus');
$m = scheitert(fn() => $klick($gib($nr('n3') + ['patient' => $nora]), '10:20'), InvalidArgumentException::class, 'hat schon Termine');
check(str_contains($m, 'hat inzwischen einen Termin: Di 12.01., 10:10 Uhr'), $m);

// ---- Zeit weg, vorbei, gesperrt: nie still eine andere ----
$n = $offen();
foreach (['10:00' => 'belegt', '08:00' => 'gehört nicht'] as $uhr => $grund) check(str_contains(scheitert(fn() => $klick($gib($nr('x1')), $uhr, ['zweiter' => 1]), Belegt::class, "Zeit $uhr"), $grund), "Grund $grund");
check($offen() === $n && $datei('x1') === null, 'nichts vergeben, kein Stand');
// ---- Code: 120 Sekunden, nur für diese Person, nichts Verändertes ----
foreach (['alt' => $gib([], time() - 121), 'Zukunft' => $gib([], time() + 90), 'andere Person' => $gib(['login' => 'ben']), 'Unsinn' => str_repeat('0', 32), 'leer' => ''] as $was => $c) scheitert(fn() => $klick($c, '10:45', ['zweiter' => 1]), InvalidArgumentException::class, "Code: $was");
$c = $gib(); $x = glob("$dir/austausch/uebergabe/*.json")[0]; file_put_contents($x, str_replace(['a', 'B'], ['b', 'C'], (string)file_get_contents($x)));
scheitert(fn() => $klick($c, '10:45', ['zweiter' => 1]), InvalidArgumentException::class, 'veränderte Übergabe');
check($offen() === $n, 'nichts vergeben');

// ---- Standdatei nicht schreibbar: Termin steht, der nächste Aufruf holt es nach ----
rename("$dir/austausch/termine", "$dir/austausch/weg"); file_put_contents("$dir/austausch/termine", 'im Weg');
$r = $klick($gib($nr('s1')), '10:45', ['zweiter' => 1]);
check($r['stand'] === 'gebucht' && Speicher::zeile("SELECT gemeldet FROM vorgaenge WHERE vorgang = 's1'")['gemeldet'] === '', 'Termin steht, Stand noch nicht gemeldet');
unlink("$dir/austausch/termine"); rename("$dir/austausch/weg", "$dir/austausch/termine");
Pflege::lauf($k);
check($datei('s1')['termin'] === $r['termin'], 'die Pflege holt es nach');
// Fehlt der Ordner (Telefon nicht installiert), geht alles andere weiter
Anliegen::$austausch = "$dir/nirgends";
check(Anliegen::abgleichen($k) === 0, 'ohne gemeinsamen Ordner geschieht nichts');
Anliegen::$austausch = "$dir/austausch";

// ---- Abbruch zwischen Termin und SMS: „keine“, nichts wird von selbst nachgeschickt ----
$leeren();
$tief = Speicher::schreiben(static fn(): int => Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-13', '08:00'), 'patient' => MAX, 'quelle' => 'telefon', 'schon' => 1], 'Carla Muster')['id']);
Speicher::tun("INSERT INTO vorgaenge(vorgang, termin) VALUES('ab1', ?)", [$tief]);
Pflege::lauf($k);
check($datei('ab1')['sms'] === 'keine' && $auftraege() === [], 'Abbruch vor der SMS');

// ---- „Andere Zeit“: Angaben bleiben hier, der Patient steht fest ----
$id = Anliegen::merken($k, $gib($nr('z1') + ['patient' => $pia, 'handy' => '+491601234567']), 'carla');
check(Anliegen::gemerkt($k, $id, 'ben') === null && Anliegen::gemerkt($k, $id, 'carla')['anlass'] === 'Geheimes' && !str_contains((string)Speicher::zeile('SELECT daten FROM uebergaben')['daten'], 'Geheimes'), 'nur für diese Person, verschlüsselt');
[$m, $ziel] = $tun(['aktion' => 'vergeben', 'vorgang' => $id, 'terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:00'), 'patient' => MAX, 'handy' => '', 'kennung' => bin2hex(random_bytes(16))]);
Anliegen::abgleichen($k);
$neu = (int)substr((string)strrchr($ziel, '='), 1);
check(Termine::eins($k, $neu)['name'] === 'Probe, Pia' && Termine::eins($k, $neu)['au_fragen'] && $datei('z1')['termin'] === $neu, 'Patient aus dem Anliegen, nicht aus dem Formular');
$m = scheitert(fn() => $tun(['aktion' => 'vergeben', 'vorgang' => $id, 'terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:05')]), Schon::class, 'zweites Mal aus derselben Seite');
check(str_contains(Aktionen::zurueck(['aktion' => 'vergeben', 'von_seite' => 'vergeben', 'terminart' => 'akut', 'vorgang' => $id], new Belegt('x')), '&vorgang=' . $id), 'nach einem Fehler bleiben die Angaben');
Speicher::tun('UPDATE uebergaben SET zeit = ?', [time() - Anliegen::SEITE - 5]);
scheitert(fn() => $tun(['aktion' => 'vergeben', 'vorgang' => $id, 'terminart' => 'akut', 'beginn' => uhr('2027-01-14', '10:05')]), InvalidArgumentException::class, 'nach zwei Stunden nicht mehr');

// ---- Weiß der Patient Bescheid? Nur, wenn die letzte SMS noch stimmt ----
$leeren(); $leeren('meldungen');
$sms = static fn(string $v): string => [Anliegen::abgleichen($k), $datei($v)['sms']][1];
$t = $klick($gib($nr('w1')), '10:00', ['zweiter' => 1], null, '2027-01-18')['termin'];
$leeren(); Speicher::tun("UPDATE nachrichten SET stand = 'gesendet' WHERE termin = ?", [$t]);
check($sms('w1') === 'gesendet', 'SMS mit dem Termin ist hinaus');
Termine::absagen($k, $t, 'Carla Muster');
Nachricht::senden($k, $t, 'absage', 'Carla Muster');
$leeren(); Speicher::tun("UPDATE nachrichten SET stand = 'gesendet' WHERE termin = ?", [$t]);
check($sms('w1') === 'gesendet' && $datei('w1')['stand'] === 'abgesagt', 'Absage ist hinaus');
Termine::zurueckholen($k, $t, 'Carla Muster');
check($sms('w1') === 'keine' && $datei('w1')['stand'] === 'gebucht', 'zurückgeholt: Der Patient kennt nur die Absage');
$t = $klick($gib($nr('w2')), '10:10', ['zweiter' => 1], null, '2027-01-18')['termin'];
$leeren(); Speicher::tun("UPDATE nachrichten SET stand = 'gesendet' WHERE termin = ?", [$t]);
Speicher::tun("INSERT INTO nachrichten(termin, art, fassung, stand, zeit, wer) VALUES(?, 'verlegt', 99, 'zurueck', 1, 'x')", [$t]);
check($sms('w2') === 'gesendet', 'eine angehaltene SMS zählt nicht, die davor schon');
// „Nummer stimmt – eintragen“ steht am Knopf: Eingetragen wird auch, wenn gerade keine SMS geht
$ohne = json_decode((string)file_get_contents("$dir/verb/kalender.json"), true); $ohne['nachrichten']['sms'] = false;
$mit = (string)file_get_contents("$dir/verb/kalender.json"); file_put_contents("$dir/verb/kalender.json", json_encode($ohne));
$r = $klick($gib($nr('w3') + ['patient' => $pia, 'handy' => '+491601234567', 'stimmt' => true]), '10:20', ['stimmt' => 1, 'zweiter' => 1], modul($dir), '2027-01-18');
check($r['sms'] === 'keine' && $r['grund'] === 'SMS ist nicht eingerichtet.' && count(glob("$dir/meldungen/*.json")) === 1 && $auftraege() === [], 'ohne SMS trotzdem eingetragen: ' . json_encode($r));
file_put_contents("$dir/verb/kalender.json", $mit);

// ---- Zettel ----
$rolle = ['PRAXISHERZ_DRUCKER' => rawurlencode(json_encode(['bon' => 'Bon', 'bonbreite' => 80])), 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Müller-Beispiel', 'contact' => 'Tel. 08651 000000 · Beispielweg 1']))];
$t = Termine::eins($k, $neu);
$bon = Bon::daten($t, 'Praxis Dr. Müller-Beispiel', '08651 000000', 58);
check(str_contains($bon, "Donnerstag") && str_contains($bon, '14.01.2027') && str_contains($bon, '10:00 Uhr') && str_contains($bon, '08651 000000') && str_contains($bon, mb_convert_encoding('Müller', 'CP850', 'UTF-8')) && !preg_match('/Probe|Pia|Akut|Geheim/', $bon), 'Zettel: Praxis, Tag, Uhrzeit, Telefon – nie Name, Terminart oder Anlass');
check(Bon::drucken($k, $neu, 'x') === 'Zettel wurde nicht gedruckt: Es ist kein Bondrucker zugeordnet.' && !Bon::gedruckt($neu), 'ohne Bondrucker');
file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'Bon']]]));
$gesehen = null; $geht = true;
$mitBon = new PraxisherzModul('kalender', $rolle + ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_RECHTE' => 'kalender'], "$dir/verb", "$dir/schluessel", "$dir/drucker.json",
    static function (array $args, string $daten) use (&$gesehen, &$geht): array { $gesehen = [$args, $daten]; return $geht ? ['code' => 0, 'output' => 'request id is Bon-1 (1 file(s))'] : ['code' => 1, 'stderr' => 'offline']; });
check(Bon::drucken($mitBon, $neu, 'Carla Muster') === 'Zettel wird gedruckt.' && Bon::gedruckt($neu) && in_array('raw', $gesehen[0], true), 'gedruckt und gemerkt');
// zwei Anmeldeplätze: Die Meldung nennt den Drucker dieses PCs, die Papierbreite ist seine
$platz2 = new PraxisherzModul('kalender', ['PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['bon' => 'Bon', 'bonbreite' => 58, 'mehrere' => ['bon'], 'alle' => ['bon' => 'Bon-1', 'bonbreite' => 80]]))], "$dir/verb", "$dir/schluessel", "$dir/drucker.json",
    static function (array $args, string $daten) use (&$gesehen): array { $gesehen = [$args, $daten]; return ['code' => 0, 'output' => 'request id is Bon-2 (1 file(s))']; });
check(Bon::drucken($platz2, $neu, 'Carla Muster') === 'Zettel wird auf „Bon“ gedruckt.' && $platz2->bonBreite() === 58, 'Drucker dieses PCs');
$geht = false;
$m = Aktionen::tun($mitBon, ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-15', 'uhr' => '10:00', 'patient' => MAX, 'zettel' => 1, 'schon' => 1], 'carla', 'Carla Muster')[0];
check(str_starts_with($m, 'Termin vergeben. Zettel wurde nicht gedruckt.') && Termine::amTag($k, '2027-01-15') !== [], 'Druckfehler: Der Termin bleibt: ' . $m);

// ---- Löschen: Zuordnung, Standdatei und Reste gehen mit ----
Zeit::$jetzt = uhr('2027-02-10', '09:00');
$gib([], time() - 400); touch(glob("$dir/austausch/uebergabe/*.json")[0], time() - 400);
Pflege::lauf($k);
check(Speicher::zahl('SELECT COUNT(*) FROM vorgaenge') === 0 && glob("$dir/austausch/termine/*") === [] && glob("$dir/austausch/uebergabe/*") === [] && Speicher::zahl('SELECT COUNT(*) FROM uebergaben') === 0, 'nach der Löschfrist bleibt nichts');
echo "Kalender: Termin am Anliegen, Standdatei, Rückgängig, „Andere Zeit“ und Zettel in Ordnung.\n";
