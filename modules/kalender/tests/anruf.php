<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Telefontermin „Die Praxis ruft an“: Wortlaut mit „ab“, Nummer für den Anruf, „Nicht erreicht“, Verzug, Zettel, Erinnerung, Zähler, Anliegen. Es wird nichts verschickt und nichts gewählt.
// Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aenderlink, Aktionen, Anliegen, Anruf, Ansicht, Bon, Druck, Erinnerung, Karte, Nachricht, Speicher, TagAnsicht, Terminarten, Termine, VergebenAnsicht, Verzug, WocheAnsicht, Wunsch, Zaehler, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'austausch/uebergabe'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch";
verbinden($dir);
Speicher::$data = "$dir/daten";
$menue = ['PRAXISHERZ_MENUE' => rawurlencode(json_encode(['apps' => ['/telefon/' => 'Telefon'], 'ids' => ['/telefon/' => 'telefon']]))];
$k = $GLOBALS['kal_test_modul'] = modul($dir, $menue);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$pid = Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678'], 'patient');
Verzeichnis::speichern(0, ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburt' => '1960-04-03', 'tel' => ['030 9876543']], 'patient');
Verzeichnis::zuruecksetzen();
const PIA = ['nummer' => '4712', 'vorname' => 'Pia', 'nachname' => 'Probe', 'geburtsdatum' => '1960-04-03'];
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$auftraege = static fn(): array => array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []);
$leeren = static function () use ($dir): void { foreach (glob("$dir/ausgang/*") ?: [] as $f) unlink($f); };
$nr = static fn(array $e): int => (int)substr((string)strrchr($e[1], '='), 1);
$jetzt = Zeit::$jetzt;

Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$tel = Terminarten::speichern($k, '', ['name' => 'Laborbesprechung', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'labor', 'hinweis' => 'Bitte Zettel und Stift bereitlegen.']);
Terminarten::zeitenSpeichern($k, $tel, ['mo' => '10-12', 'di' => '10-12', 'mi' => '10-12', 'do' => '10-12', 'fr' => '10-12']);

// ---- Haken: aus, bis die Praxis ihn setzt; andere Zeilen der Einstellungen ändern ihn nie
$art = static fn(): array => (array)Terminarten::eine($tel);
check(!Anruf::istAnruf($art()) && Anruf::angabe($art(), ['rueckruf' => '112']) === [], 'Vorgabe aus');
$felder = ['aktion' => 'art-speichern', 'art' => $tel, 'mehr' => 'name', 'name' => 'Laborbesprechung', 'dauer' => '10', 'aktiv' => '1', 'farbe' => '7', 'symbol' => 'labor', 'hinweis' => 'Bitte Zettel und Stift bereitlegen.'];
$tun(['anruf' => '1'] + $felder);
check(Anruf::istAnruf($art()), 'Haken gesetzt');
$tun($felder);
check(Anruf::istAnruf($art()), 'ohne das Feld bleibt er');
$tun(['anruf' => ''] + $felder);
check(!Anruf::istAnruf($art()), 'Haken entfernt');
$tun(['anruf' => '1'] + $felder);

// ---- Wortlaut: überall „ab“, höchstens eine SMS, auch am längsten Tag
$t = ['tag' => '2027-01-12', 'uhr' => '10:20', 'hinweis' => '', 'art_name' => 'Laborbesprechung', 'terminart' => $tel, 'anruf' => true, 'patient' => MAX];
$lang = ['tag' => '2027-09-16', 'uhr' => '10:20'] + $t;                                               // Donnerstag, 16. September
foreach (['neu' => ['Guten Tag, wir rufen Sie am Dienstag, 12. Januar ab 10:20 Uhr an. Ihre Praxis Dr. Beispiel', 95], 'verlegt' => ['Guten Tag, wir rufen Sie jetzt am Dienstag, 12. Januar ab 10:20 Uhr an. Der bisherige Termin entfällt. Ihre Praxis Dr. Beispiel', 132],
    'absage' => ['Guten Tag, unser Anruf am Dienstag, 12. Januar ab 10:20 Uhr entfällt leider. Bitte rufen Sie uns an. Ihre Praxis Dr. Beispiel', 130]] as $was => [$soll, $n]) {
    check(($x = Nachricht::text($k, $t, $was, true, '', '')) === $soll, "$was: $x");
    check(mb_strlen($x = Nachricht::text($k, $lang, $was, true, '', '')) === $n && str_contains($x, 'Donnerstag, 16. September ab 10:20 Uhr'), "$was am längsten Tag: " . mb_strlen($x) . ' ' . $x);
}
check(Nachricht::text($k, ['hinweis' => 'Bitte Zettel bereitlegen.'] + $t, 'neu', true, '', '') === 'Guten Tag, wir rufen Sie am Dienstag, 12. Januar ab 10:20 Uhr an. Bitte Zettel bereitlegen. Ihre Praxis Dr. Beispiel', 'Hinweissatz an die hinterlegte Nummer');
check(!str_contains(Nachricht::text($k, ['hinweis' => 'Bitte Zettel bereitlegen.'] + $t, 'neu', false, '', ''), 'Zettel'), 'an eine andere Nummer nie');
check(Nachricht::onlineText($k, ['handy' => '+4915100000001', 'quelle' => 'homepage'] + $t, 'absage') === 'Guten Tag, unser Anruf am Dienstag, 12. Januar ab 10:20 Uhr ist abgesagt. Ihre Praxis Dr. Beispiel', 'vom Patienten abgesagt');
check(str_starts_with(Nachricht::onlineText($k, ['handy' => '+4915100000001', 'quelle' => 'homepage'] + $t, 'neu'), 'Guten Tag, wir rufen Sie am Dienstag, 12. Januar ab 10:20 Uhr an.'), 'online gebucht');
foreach (['neu', 'verlegt', 'absage'] as $was) check(!preg_match('/ um |morgen|Termin ist|\.,/', $x = Nachricht::text($k, $t, $was, true, '', '')), $x);
// Name und Terminart nur mit Freigabe der Praxis und nur an die hinterlegte Nummer
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => ['name', 'termin']]]);
$offen = modul($dir);
check(str_contains($x = Nachricht::text($offen, $t, 'neu', true, '', ''), ' wir rufen Sie am Dienstag, 12. Januar ab 10:20 Uhr an (Laborbesprechung).') && str_contains($x, 'Mustermann'), $x);
check(str_contains($x = Nachricht::text($offen, $t, 'absage', true, '', ''), ', unser Anruf (Laborbesprechung) am'), $x);
check(!preg_match('/Labor|Muster/', Nachricht::text($offen, $t, 'neu', false, '', '')), 'andere Nummer: neutral');
verbinden($dir); $k = modul($dir);
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
// Erinnerung: derselbe Satz mit Datum, nie „morgen“
check(($x = Erinnerung::text($k, ['tag' => '2027-01-13'] + $t, 'sms', '')) === 'Guten Tag, wir rufen Sie am Mittwoch, 13. Januar ab 10:20 Uhr an. Ihre Praxis Dr. Beispiel', $x);
check(str_contains($x = Erinnerung::text($k, $t, 'mail', ''), "Guten Tag,\n\nwir rufen Sie am Dienstag, 12. Januar ab 10:20 Uhr an."), $x);
// Andere Terminarten behalten ihren Satz
check(Nachricht::text($k, ['anruf' => false] + $t, 'neu', true, '', '') === 'Guten Tag, Ihr Termin ist am Dienstag, 12. Januar um 10:20 Uhr. Ihre Praxis Dr. Beispiel', 'sonst wie bisher');
check(Wunsch::suchen($tel, PraxisherzKalender\Oeffnung::paket($k), 'in 1 Woche')['tage'][0]['zeiten'][0]['satz'] === 'Montag, 18. Januar ab 10:00 Uhr' || str_contains(json_encode(Wunsch::suchen($tel, PraxisherzKalender\Oeffnung::paket($k), 'in 1 Woche')), ' ab 10:00 Uhr'), 'freie Zeiten mit „ab“');
check(VergebenAnsicht::freieZeiten($k, $tel, '2027-01-13', 0)['zeiten'][0]['satz'] === 'Mittwoch, 13. Januar ab 10:00 Uhr' && VergebenAnsicht::freieZeiten($k, 'akut', '2027-01-13', 0)['zeiten'][0]['satz'] === 'Mittwoch, 13. Januar um 08:00 Uhr', 'anderer Tag');

// Die Seite hinter dem Link weiß, dass die Praxis anruft
$r = Aenderlink::fuerHomepage()['regeln'];
check(array_column($r, 'a') === [false, true], json_encode($r));

// ---- Nummer für den Anruf
foreach (['030 / 123 45-67' => '0301234567', '+49 171 2345678' => '+491712345678', '(030) 1234567' => '0301234567', '0171–2345678' => '01712345678'] as $roh => $soll) check(Anruf::pruefen($roh) === $soll, "Nummer $roh");
foreach (['112', '110', '116117', '116 117', '+49 112', '0049116117', '1234', 'nur abends', str_repeat('1', 21), '030 1234567 abends'] as $roh) check(scheitert(fn() => Anruf::pruefen($roh), InvalidArgumentException::class, $roh) === 'Bitte die Nummer des Patienten eintragen.', $roh);
check(scheitert(fn() => Anruf::pruefen('  '), InvalidArgumentException::class, 'leer') === 'Bitte die Nummer eintragen, unter der wir anrufen.', 'leer');
check(Anruf::vorschlag(MAX) === '+491712345678' && Anruf::sauber(Anruf::vorschlag(PIA)) !== '' && str_ends_with(Anruf::vorschlag(PIA), '309876543') && Anruf::vorschlag(['nummer' => '', 'vorname' => 'Un', 'nachname' => 'Bekannt', 'geburtsdatum' => '1950-01-01']) === '', 'Vorschlag: Handy, sonst Telefon: ' . Anruf::vorschlag(PIA));
$in = ['aktion' => 'vergeben', 'terminart' => $tel, 'tag' => '2027-01-12', 'uhr' => '10:20', 'patient' => MAX, 'handy' => '0171 2345678', 'von_seite' => 'vergeben'];
$m = scheitert(fn() => $tun(['rueckruf' => ''] + $in), InvalidArgumentException::class, 'ohne Nummer');
check($m === 'Bitte die Nummer eintragen, unter der wir anrufen.' && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0, 'dann ist nichts vergeben');
scheitert(fn() => $tun(['rueckruf' => '112'] + $in), InvalidArgumentException::class, 'Notruf');
$e = $tun(['rueckruf' => '030 1234567', 'sms' => 1] + $in);
$id = $nr($e); $x = Termine::eins($k, $id);
check($x['rueckruf'] === '0301234567' && $x['handy'] === '+491712345678' && $x['anruf'] && Anruf::ziel($x) === '0301234567', 'Festnetz am Termin, SMS an die Handynummer');
check(count($auftraege()) === 1 && $auftraege()[0]['an'] === '+491712345678' && str_starts_with($auftraege()[0]['text'], 'Guten Tag, wir rufen Sie am Dienstag, 12. Januar ab 10:20 Uhr an. Bitte Zettel und Stift bereitlegen.'), 'SMS: ' . json_encode($auftraege(), JSON_UNESCAPED_UNICODE));
check(!str_contains((string)Speicher::zeile('SELECT daten FROM termine WHERE id = ?', [$id])['daten'], '1234567') && glob("$dir/meldungen/*") === [], 'verschlüsselt, nicht im Verzeichnis');
// Schnellleiste: ein Klick ohne das Feld nimmt die Nummer des Patienten; hat er keine, sagt es die Meldung und führt zum Feld
$pia = $nr($tun(['patient' => PIA, 'handy' => '', 'uhr' => '10:40'] + $in));
check(str_ends_with(Termine::eins($k, $pia)['rueckruf'], '309876543') && Termine::eins($k, $pia)['handy'] === '', 'Festnetz aus dem Verzeichnis');
$ohne = ['patient' => ['nachname' => 'Bekannt', 'vorname' => 'Un', 'geburtsdatum' => '1950-01-01'], 'handy' => '', 'beginn' => (string)uhr('2027-01-12', '11:00'), 'von_seite' => ''] + $in;
$f = null; try { $tun($ohne); } catch (InvalidArgumentException $f) { }
check($f !== null && str_starts_with(Aktionen::zurueck($ohne, $f), '/vergeben?art=' . $tel . '&beginn='), 'führt zum Feld');
// Angaben ändern: Die Nummer lässt sich ändern, aber nicht leeren; ohne das Feld bleibt sie
$tun(['aktion' => 'angaben', 'id' => $id, 'rueckruf' => '030 7654321', 'handy' => '0171 2345678']);
check(Termine::eins($k, $id)['rueckruf'] === '0307654321', 'geändert');
scheitert(fn() => $tun(['aktion' => 'angaben', 'id' => $id, 'rueckruf' => '', 'handy' => '']), InvalidArgumentException::class, 'nicht leeren');
$tun(['aktion' => 'angaben', 'id' => $id, 'handy' => '0171 2345678']);
check(Termine::eins($k, $id)['rueckruf'] === '0307654321', 'ohne das Feld bleibt sie');

// ---- Anliegen am Telefon: Satz mit „ab“, Rückrufnummer der Übergabe, SMS nur ans Handy
$gib = static function (array $mehr) use ($dir): string {
    $code = bin2hex(random_bytes(16));
    $d = $mehr + ['zeit' => time(), 'login' => 'carla', 'vorgang' => 'v1', 'kennung' => bin2hex(random_bytes(16)), 'fuer' => 'x', 'patient' => MAX, 'handy' => '+491712345678', 'weg' => 'sms', 'stimmt' => false, 'anlass' => '', 'rezept' => false, 'au' => false];
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    file_put_contents("$dir/austausch/uebergabe/" . Anliegen::name($code) . '.json', json_encode(['v' => 1, 'daten' => base64_encode($n . sodium_crypto_secretbox(json_encode($d), $n, Anliegen::schluessel($code)))]));
    return $code;
};
$leeren();
foreach ([['v1', '030 555666', '030555666', uhr('2027-01-13', '10:00')], ['v2', '', '+491712345678', uhr('2027-01-13', '11:00')], ['v3', '112', '+491712345678', uhr('2027-01-14', '10:00')]] as [$v, $ruf, $soll, $um]) {
    $r = Anliegen::vergeben($k, ['code' => $gib(['vorgang' => $v, 'rueckruf' => $ruf]), 'art' => $tel, 'beginn' => $um, 'zweiter' => 1], 'carla', 'Carla Muster');
    check(Termine::eins($k, $r['termin'])['rueckruf'] === $soll, "$v: " . Termine::eins($k, $r['termin'])['rueckruf']);      // ohne brauchbare Rückrufnummer die Handynummer
}
foreach ($auftraege() as $a) check($a['an'] === '+491712345678', 'SMS nur an die Handynummer');

// ---- Tagesliste: Knöpfe, „ab“, „Nicht erreicht“, Erreicht, Zurücknehmen
$liste = static fn(string $tag = '2027-01-12'): string => TagAnsicht::seite($k, $tag);
$zeile = static function (int $id, string $h): string { preg_match('~<li class="kal-z[^>]*id="t' . $id . '".*?</li>~s', $h, $m); return $m[0] ?? ''; };
$z = $zeile($id, $liste());
check(str_contains($z, '<small class="kal-ab">ab</small> 10:20') && str_contains($z, 'kal-tel') && !str_contains($z, 'Ist da') && !str_contains($z, '>Fertig<') && str_contains($z, '>Erreicht</button>') && str_contains($z, '>Nicht erreicht</button>'), 'eigene Knöpfe: ' . $z);
check(preg_match('~<button type="button" class="secondary small mit-icon" data-kal-anrufen="0307654321">~', $z) === 1 && str_contains($z, 'Zuerst fragen, wer am Apparat ist.') && !preg_match('~href="[^"]*7654321~', $z) && !str_contains($z, 'tel:'), 'um 09:00 noch nicht dran, Nummer in keiner Adresse: ' . $z);
// Online gebucht: Eine Nummer, die nicht beim Patienten steht, fällt auf, bevor jemand anruft
$vorher = Speicher::zeile('SELECT daten, quelle FROM termine WHERE id = ?', [$id]);
$von = static function (string $handyVon) use ($k, $id, $vorher): void { Speicher::tun("UPDATE termine SET quelle = 'homepage', daten = ? WHERE id = ?", [$k->verschluesseln((string)json_encode(['handy' => '+4915100000009', 'handy_von' => $handyVon, 'rueckruf' => ''] + (array)json_decode($k->entschluesseln((string)$vorher['daten'], 'termin'), true)), 'termin'), $id]); };
$von('patient'); $z = $zeile($id, $liste());
check(str_contains($z, '<span class="tag warn">Nummer vom Patienten angegeben</span>') && str_contains($z, 'Diese Nummer steht nicht beim Patienten.') && !str_contains($z, 'Zuerst fragen, wer am Apparat ist.'), 'fremde Nummer: ' . $z);
$von('verzeichnis'); $z = $zeile($id, $liste());
check(!str_contains($z, 'nicht hinterlegt') && str_contains($z, 'Zuerst fragen, wer am Apparat ist.'), 'hinterlegte Nummer: ' . $z);
Speicher::tun('UPDATE termine SET quelle = ?, daten = ? WHERE id = ?', [$vorher['quelle'], $vorher['daten'], $id]);
Zeit::$jetzt = uhr('2027-01-12', '10:21');
check(Anruf::dran() === $id && str_contains($zeile($id, $liste()), 'class="primary small mit-icon" data-kal-anrufen="0307654321"') && str_contains($zeile($pia, $liste()), 'class="secondary small mit-icon" data-kal-anrufen'), 'jetzt dran: nur dieser Knopf ist grün');
Zeit::$jetzt = uhr('2027-01-12', '10:24');
$fassung = Termine::eins($k, $id)['fassung'];
foreach ([0, 20, 59] as $s) { Zeit::$jetzt = uhr('2027-01-12', '10:24') + $s; $tun(['aktion' => 'nicht-erreicht', 'id' => $id, 'fassung' => $fassung, 'von_tag' => '2027-01-12']); }
$x = Termine::eins($k, $id);
check($x['versuche'] === 1 && $x['stand'] === 'gebucht' && $x['versuch_zeit'] === uhr('2027-01-12', '10:24') && Speicher::zahl("SELECT COUNT(*) FROM verlauf WHERE termin = ? AND was = 'nicht erreicht'", [$id]) === 1, 'dreimal binnen einer Minute zählt einmal, der Termin bleibt offen');
Zeit::$jetzt = uhr('2027-01-12', '10:40');
check(str_contains($zeile($id, $liste()), 'Noch einmal anrufen') && str_contains($zeile($id, $liste()), '1 × nicht erreicht, zuletzt 10:24') && Anruf::dran() === $pia, 'Marke; der Nächste ist dran');
check(str_contains(scheitert(fn() => $tun(['aktion' => 'nicht-erreicht', 'id' => $id, 'fassung' => $fassung]), InvalidArgumentException::class, 'alte Fassung'), 'gerade jemand geändert'), 'Stand der Anzeige');
$tun(['aktion' => 'nicht-erreicht', 'id' => $id, 'fassung' => $x['fassung'], 'von_tag' => '2027-01-12']);
check(Termine::eins($k, $id)['versuche'] === 2, 'zweiter Versuch');
$z = $zeile($id, $liste()); check(str_contains($z, 'Nicht erreicht, abschließen') && !str_contains($z, 'Nicht erschienen') && !str_contains($z, 'Doch nicht da'), 'Menü');
$akut = $nr($tun(['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => '10:50', 'patient' => PIA]));
check(str_contains(scheitert(fn() => $tun(['aktion' => 'nicht-erreicht', 'id' => $akut]), InvalidArgumentException::class, 'kein Telefontermin'), 'kein Telefontermin'), 'nur am Telefontermin');
$morgen = $nr($tun(['tag' => '2027-01-15', 'rueckruf' => '030 1234567'] + $in));
scheitert(fn() => $tun(['aktion' => 'nicht-erreicht', 'id' => $morgen]), InvalidArgumentException::class, 'künftig');
$z = $zeile($morgen, $liste('2027-01-15')); check(!preg_match('/Erreicht|Anrufen|kal-rufnr/', $z) && str_contains($z, 'plus-menue'), 'künftige Tage: nur „…“');
$tun(['aktion' => 'stand', 'id' => $id, 'stand' => 'fertig']);
$z = $zeile($id, $liste()); check(str_contains($z, 'erreicht 10:40') && str_contains($z, 'Zurücknehmen') && !str_contains($z, 'da 10:'), 'erreicht: ' . $z);
$tun(['aktion' => 'stand-zurueck', 'id' => $id]);
check(Termine::eins($k, $id)['stand'] === 'gebucht', 'zurückgenommen');
// Abschließen: zählt nie als verpasster Termin
Zaehler::einschalten();
$tun(['aktion' => 'stand', 'id' => $id, 'stand' => 'nicht_erschienen']);
$h = $liste(); $z = $zeile($id, $h);
check(str_contains($z, '>nicht erreicht</span>') && str_contains($h, '1 nicht erreicht') && !str_contains($h, 'nicht erschienen') && Zaehler::zahlen()['verpasst'] === 0, 'abgeschlossen, nicht gezählt');
check(Speicher::zahl("SELECT COUNT(*) FROM verlauf WHERE termin = ? AND was = 'erreicht'", [$id]) === 1, 'im Verlauf mit eigenen Worten');
check(str_contains(json_encode(Karte::uebersicht($k, '/kalender', MAX), JSON_UNESCAPED_UNICODE), 'nicht erreicht'), 'Patientenübersicht');

// ---- Druck und Woche: „ab“ und „Anruf“, nie die Nummer
$h = Druck::seite($k, '2027-01-12');
check(str_contains($h, '<td>ab <strong>10:40</strong>') && str_contains($h, 'Laborbesprechung · Anruf') && str_contains($h, 'nicht erreicht') && !preg_match('/9876543|7654321|2345678/', $h), 'Druck');
$h = WocheAnsicht::seite($k, '2027-01-12');
check(str_contains($h, 'Anruf ab 10:40 ') && !preg_match('/9876543|7654321|2345678/', $h), 'Woche');

// ---- „Wir liegen zurück“: Telefontermine warten nicht
Zeit::$jetzt = uhr('2027-01-12', '10:30');
Verzug::setzen($k, 30, 'x');
$l = Verzug::lage($k);
check(array_column(array_column($l['anrufen'], 'termin'), 'id') === [$akut] && $l['sms'] === [], 'nur, wer kommt');
$tun(['aktion' => 'absagen', 'id' => $akut]);
check(!Verzug::kommtNoch(), 'kommt niemand mehr, obwohl noch jemand angerufen wird');

// ---- Zettel: Größe 2, ohne Name, Terminart und Nummer
Zeit::$jetzt = $jetzt;
$b = Bon::daten(Termine::eins($k, $pia), 'Praxis Dr. Beispiel', '030 23125100', 80);
check(str_contains($b, "Wir rufen Sie an\n") && str_contains($b, "\x1d\x21\x11Dienstag\n12.01.2027\nab 10:40 Uhr\n\x1d\x21\x00") && !str_contains($b, "\x1d\x21\x22") && str_contains($b, "Passt es nicht?\nTel. 030 23125100") && !preg_match('/Probe|Labor|9876543/', $b), 'Zettel: ' . bin2hex($b));
check(str_contains(Bon::daten(['anruf' => false] + Termine::eins($k, $pia), 'P', '', 80), 'Ihr Termin'), 'sonst wie bisher');

// ---- Umstellen mit vergebenen Terminen: sagt vorher, was das heißt
$h = PraxisherzKalender\BuchungAnsicht::anruf($art());
check(str_contains($h, 'data-kal-umstellen="Trotzdem umstellen?"') && preg_match('/vergebene Termine? w[ie]rde?n? damit zu/', $h) === 1 && str_contains($h, 'So lautet die SMS (') && str_contains($h, 'ab 10:20 Uhr an.'), $h);
$neu = Terminarten::speichern($k, '', ['name' => 'Beratung', 'dauer' => '20', 'aktiv' => '1', 'farbe' => '3', 'symbol' => 'person', 'hinweis' => '']);
$h = PraxisherzKalender\BuchungAnsicht::anruf((array)Terminarten::eine($neu));
check(!str_contains($h, 'umstellen') && !str_contains($h, 'kal-warn') && !str_contains($h, 'checked'), 'ohne vergebene Termine keine Rückfrage');
Terminarten::zeitenSpeichern($k, $neu, ['do' => '8-9']);
foreach (['08:00', '08:20'] as $i => $u) $tun(['aktion' => 'vergeben', 'terminart' => $neu, 'tag' => '2027-01-14', 'uhr' => $u, 'patient' => MAX, 'handy' => '0171 2345678', 'sms' => $i === 0 ? 1 : 0]);
$h = PraxisherzKalender\BuchungAnsicht::anruf((array)Terminarten::eine($neu));
check(str_contains($h, '2 vergebene Termine werden damit zu Telefonterminen. Einer dieser Patienten hat schon eine SMS mit einem Termin in der Praxis bekommen. Bitte selbst Bescheid geben.'), $h);

echo "Kalender: Telefontermin in Ordnung.\n";
