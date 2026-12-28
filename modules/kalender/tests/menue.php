<?php
declare(strict_types=1);
// Akuttermin im Telefonmenü, Seite des Kalenders: welche Zeiten, halten, buchen, loslassen, Fristen und Grenzen, Patient zuordnen, Hülle, Aufräumen, Zustand. Das Telefon ist nachgestellt
// (menue_hilfe.php); gegen dieselbe Prüfdatei testet das Modul Telefon. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/menue_hilfe.php';
use PraxisherzKalender\{Absage, Aktionen, Anliegen, Anruf, Besetzung, Belegt, Frei, Hinweise, Klaeren, Kontakt, Menue, MenueAngebot, MenueAuftrag, MenuePatient, Nachricht, Oeffnung, Obergrenze, Online, OnlineAngebot, Pflege, Speicher, T2medSperre, Tagesplan, Tagessperre, Terminarten, Termine, Zaehler, Zeit, Zeitsperre};

$HEUTE = '2027-01-12';
/** Neue leere Praxis: Akuttermin mit 10 Minuten Dauer, Mo, Di, Do, Fr 10–11, Mi 8–9, Menü an. */
$neu = static function (array $art = [], array $woche = WOCHE, ?int $je = null, array $ereignisse = []) use (&$dir, &$k): void {
    Zeit::$jetzt = uhr('2027-01-12', '09:00');
    Speicher::zuruecksetzen();
    $dir = einrichten();
    verbinden($dir, $ereignisse);
    Speicher::$data = "$dir/daten";
    $k = modul($dir);
    Terminarten::speichern($k, 'akut', $art + ['dauer' => 10, 'takt' => 10]);
    Terminarten::zeitenSpeichern($k, 'akut', $woche, $je);
    menue_an($dir, $k);
};
$da = static fn(): array => array_map(static fn(array $p): string => ($p['tag'] === '2027-01-12' ? '' : Zeit::kurz($p['tag']) . ' ') . $p['uhr'], MenueAngebot::frei((array)Terminarten::eine('akut'), Oeffnung::paket($GLOBALS['k'])));
$grund = static fn(string $uhr, string $tag = '2027-01-12'): string => array_column(Frei::tag('akut', $tag, Oeffnung::paket($GLOBALS['k']))['plaetze'], null, 'uhr')[$uhr]['grund'];
$vergeben = static fn(string $uhr, string $tag = '2027-01-12', array $mehr = []): int => Termine::vergeben($GLOBALS['k'], $mehr + ['terminart' => 'akut', 'beginn' => uhr($tag, $uhr), 'patient' => ['nachname' => 'Beispiel' . $uhr]], 'x')['id'];
/** Jede Zeit gehört höchstens einem: gebuchte Termine haben ihre Kästchen, gehaltene auch, sonst liegt nichts herum. */
$stimmig = static function (string $wo): void {
    $soll = 0;
    foreach (Speicher::zeilen("SELECT zellen FROM menue WHERE stand = 'gehalten'") as $z) foreach (json_decode($z['zellen'], true) as [$r, $s, $n]) { $soll++; check((Speicher::zeile('SELECT art, termin FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ?', [$r, $s, $n]) ?? []) === ['art' => 'gesperrt', 'termin' => null], "$wo: gehaltene Zeit hat ihre Kästchen"); }
    check(Speicher::zahl("SELECT COUNT(*) FROM zellen WHERE art = 'gesperrt'") === $soll, "$wo: keine übrigen Kästchen");
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE eingeschoben = 0 AND stand = 'gebucht' AND id NOT IN (SELECT termin FROM zellen WHERE termin IS NOT NULL)") === 0, "$wo: jeder Termin hat Kästchen");
};

// ---- Aus ist aus ----
Speicher::$data = ($dir = einrichten()) . '/daten';
verbinden($dir);
$k = modul($dir);
Anliegen::$austausch = "$dir/austausch";
Menue::anstossen($k);
check(!Menue::an() && !Menue::laeuft() && !is_file(Menue::marke()) && Menue::zustand($k)['art'] === 'aus' && Menue::pruefwert() === '' && !is_dir(Menue::ordner()), 'Vorgabe aus: kein Ordner, kein Dienst');
$ein = ['telefon' => '1', 'gesperrt' => '1'];
check(str_contains(scheitert(fn() => Menue::speichern($k, $ein, 'x'), InvalidArgumentException::class, 'ohne Telefon'), 'Modul Telefon'), 'ohne Modul Telefon');
mkdir("$dir/austausch", 0770);
check(str_contains(scheitert(fn() => Menue::speichern($k, $ein, 'x'), InvalidArgumentException::class, 'ohne Zeiten'), 'Terminzeiten'), 'ohne Terminzeiten');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
scheitert(fn() => Menue::speichern($k, ['gesperrt' => ''] + $ein, 'x'), InvalidArgumentException::class, 'ohne den Haken');
check(!Menue::eingeschaltet() && !T2medSperre::bestaetigt('akut'), 'nichts halb gespeichert');
check(str_starts_with(Menue::speichern($k, $ein, 'Dr. Beispiel'), 'Eingeschaltet.') && Menue::nimmtAn() && T2medSperre::bestaetigt('akut')['name'] === 'Dr. Beispiel' && is_file(Menue::marke()), 'eingeschaltet');
foreach (['', 'auftraege', 'arbeit', 'antworten', 'patient'] as $u) check(is_dir(Menue::ordner($u)) && (fileperms(Menue::ordner($u)) & 0777) === 0770, "Ordner menue/$u");
check(!is_file(Menue::ordner('bereit.json')) && Menue::zustand($k)['grund'] === 'anlauf', 'bereit sagt erst der Dienst: Vorher beantwortet niemand einen Auftrag');

// ---- Gemeinsame Prüfdatei: dieselben Bytes wie im Modul Telefon ----
$b = json_decode((string)file_get_contents(__DIR__ . '/menue-beispiel.json'), true);
$dort = dirname(__DIR__, 2) . '/telefon/tests/menue-beispiel.json';
check(!is_file($dort) || md5_file($dort) === md5_file(__DIR__ . '/menue-beispiel.json'), 'dieselbe Prüfdatei wie im Modul Telefon');
$roh = static fn(string $t): string => (string)base64_decode(strtr($t, '-_', '+/'));
$s = ['geheim' => $roh($b['kalender']['geheim']), 'pk' => $roh($b['kalender']['pk'])];
check(sodium_crypto_scalarmult_base($s['geheim']) === $s['pk'] && $b['info'] === MenueAuftrag::INFO, 'Schlüssel der Prüfdatei');
foreach ($b['huellen'] as $n => $h) {
    $name = basename($h['datei'], '.json'); $art = str_starts_with($h['datei'], 'patient/') ? 'patient' : 'auftrag';
    check($h['aad'] === MenueAuftrag::INFO . "|$art|$name" && MenueAuftrag::oeffnen($s, (string)json_encode($h['huelle']), $art, $name) === $h['klar'], "Hülle „{$n}“");
    check(MenueAuftrag::oeffnen($s, (string)json_encode($h['huelle']), $art === 'patient' ? 'auftrag' : 'patient', $name) === null && MenueAuftrag::oeffnen($s, (string)json_encode($h['huelle']), $art, strrev($name) . '0') === null, "Hülle „{$n}“ passt nur zu ihrer Datei");
}
foreach ($b['falsch'] as $f) check(MenueAuftrag::oeffnen($s, (string)json_encode($f['huelle']), $f['art'] ?? 'auftrag', $f['name']) === null, 'abgelehnt: ' . $f['warum']);
check(array_keys(Menue::bereit($k)) === array_keys($b['dateien']['bereit.json']) && array_keys((array)json_decode((string)file_get_contents(Menue::ordner('schluessel.json')), true)) === array_keys($b['dateien']['schluessel.json']), 'Felder von bereit.json und schluessel.json');

// ---- Welche Zeiten? Zwei bleiben an jedem Tag beim Team; heute und der nächste Termintag ----
$neu();
check($da() === ['10:00', '10:10', '10:20', '10:30', 'Mi 13.01. 08:00', 'Mi 13.01. 08:10', 'Mi 13.01. 08:20', 'Mi 13.01. 08:30'], 'je Tag vier von sechs: ' . json_encode($da(), JSON_UNESCAPED_UNICODE));
check(count(MenueAngebot::fuerAnruf((array)Terminarten::eine('akut'), Oeffnung::paket($k))) === 3, 'eine Ansage nennt höchstens drei');
$bereit = Menue::bereit($k);
check($bereit['an'] && $bereit['termintage'] && count($bereit['ansagen']) === 30 && $bereit['ansagen'][0] === '1-0600' && in_array('3-0480', $bereit['ansagen'], true) && $bereit['ansagen'] === array_values(array_unique($bereit['ansagen'])), 'Uhrzeiten für die Ansagen');
$viele = static fn(int $tage, int $n): bool => Menue::zuViele(array_merge(...array_map(static fn(int $t): array => array_map(static fn(int $i): string => sprintf('%d-%04d', $t, 480 + 5 * $i), range(1, $n)), range(1, $tage))));
check(!$viele(4, 100) && $viele(4, 101) && !$viele(1, 180) && $viele(7, 67), 'höchstens 600 Ansagen: je Uhrzeit auch „heute“ und „morgen“');
$vergeben('10:00'); $vergeben('10:10'); $vergeben('10:20');
check(array_slice($da(), 0, 2) === ['10:30', 'Mi 13.01. 08:00'], 'von drei freien bleibt eine fürs Telefon');
$vergeben('10:30');
check($da()[0] === 'Mi 13.01. 08:00', 'zwei freie gehören dem Team');
foreach (['08:00', '08:10', '08:20', '08:30'] as $u) $vergeben($u, '2027-01-13');
check($da() === [] && Menue::zustand($k)['text'] === 'Läuft. Zurzeit ist keine Zeit frei.' && Menue::bereit($k)['an'], 'alles vergeben: Das Telefon fragt trotzdem, Antwort „voll“');
check(frage('halten', anruf()) === ['stand' => 'voll'], 'nichts frei');

$neu(['vorlauf_min' => 15]); Zeit::$jetzt = uhr($HEUTE, '09:56');
check($da()[0] === '10:20', 'nicht zu kurz vorher');
$neu(['luft' => 3]);
check(!in_array('10:30', $da(), true) && in_array('10:20', $da(), true), 'Luft bleibt frei');
$neu([], WOCHE, 3);
check(array_slice($da(), 0, 3) === ['10:00', '10:10', '10:20'] && !in_array('10:30', $da(), true), 'Höchstzahl je Zeitraum');
$neu(); Obergrenze::speichern('akut', ['max_tag' => '1', 'max_woche' => '']);
check(array_values(array_filter($da(), static fn(string $u): bool => strlen($u) === 5)) === ['10:00'], 'Höchstzahl am Tag');
Obergrenze::speichern('akut', ['max_tag' => '', 'max_woche' => '5']);
check(count($da()) === 5, 'Höchstzahl in der Woche über beide Tage');
$neu(); Speicher::tun("INSERT INTO tage(tag, online_aus) VALUES('2027-01-12', 1)");
check($da()[0] === 'Mi 13.01. 08:00', 'Tag, an dem niemand selbst buchen soll');
$neu(); Tagessperre::setzen($HEUTE, true, 'x');
check($da()[0] === 'Mi 13.01. 08:00', 'gesperrter Tag');
$neu(); Zeitsperre::setzen(['tag' => $HEUTE, 'von' => '10:00', 'bis' => '10:30'], 'x');
check($da()[0] === '10:30', 'gesperrte Zeit');
$neu([], WOCHE, null, [['art' => 'urlaub', 'von' => '2027-01-12', 'bis' => '2027-01-12', 'titel' => 'Zu']]);
check($da()[0] === 'Mi 13.01. 08:00', 'Praxis zu: ' . json_encode($da(), JSON_UNESCAPED_UNICODE));
$neu(); Besetzung::speichern('akut', '50'); Besetzung::setzen($HEUTE, 'knapp', 'x');
check(array_values(array_filter($da(), static fn(string $u): bool => strlen($u) === 5)) === ['10:00'], 'unterbesetzt: halb so viele Zeiten: ' . json_encode($da(), JSON_UNESCAPED_UNICODE));
$neu(); $raus = static fn(string $uhr, int $bleibt, string $stand, string $wer): int => Speicher::tun("INSERT INTO online(platz, terminart, tag, beginn, ende, bis, stand, bleibt, zellen, wer, seit) VALUES(?, 'akut', '2027-01-12', ?, ?, ?, ?, ?, '[]', ?, 1)", ["p$uhr", uhr($HEUTE, $uhr), uhr($HEUTE, $uhr) + 600, uhr($HEUTE, $uhr), $stand, $bleibt, $wer]);
$raus('10:00', 1, 'geholt', 'Carla'); $raus('10:10', 1, 'geholt', '');
check(array_slice($da(), 0, 4) === ['10:10', '10:20', '10:30', '10:40'], 'vom Team gerade geholt: bleibt beim Team: ' . json_encode($da(), JSON_UNESCAPED_UNICODE));
// Freigabe zählt nur, solange online auch gebucht werden kann
$neu(); Speicher::tun("UPDATE terminarten SET freigabe = 'abend', freigabe_uhr = 1080");
check(count($da()) === 8, 'online aus: Die Freigabezeit zählt nicht');
Speicher::tun('UPDATE terminarten SET online = 1');
check(count($da()) === 4 && $da()[3] === '10:30', 'online an: morgen erst ab heute Abend');
Zeit::$jetzt = uhr($HEUTE, '18:00');
check(count($da()) === 4 && $da()[0] === 'Mi 13.01. 08:00', 'ab 18 Uhr');
// Nicht bestätigt: nichts, und das Telefon fragt gar nicht erst
$neu(); Speicher::tun('DELETE FROM t2med_gesperrt');
check($da() === [] && !Menue::bereit($k)['an'] && Menue::zustand($k)['art'] === 'rot' && str_contains(Menue::zustand($k)['text'], 'nicht als in T2med gesperrt'), 'nicht als gesperrt bestätigt');
Menue::speichern($k, $ein, 'x'); Terminarten::zeitenSpeichern($k, 'akut', ['di' => '10-11:30'] + WOCHE);
check(!in_array('11:00', $da(), true) && count($da()) === 10 && Menue::bereit($k)['an'] && Menue::zustand($k)['art'] === 'gelb', 'neue Zeit noch nicht bestätigt, der Rest läuft: ' . json_encode($da(), JSON_UNESCAPED_UNICODE));
// Weiter als sechs Tage geht nicht: „Am Dienstag“ wäre zweideutig
$neu([], ['di' => '10-11']); Zeit::$jetzt = uhr($HEUTE, '11:30');
check($da() === [] && !Menue::bereit($k)['termintage'] && str_contains(Menue::zustand($k)['text'], 'keine Akutzeiten'), 'in sieben Tagen: nicht am Telefon');
Zeit::$jetzt = uhr('2027-01-13', '08:00');
check(count($da()) === 4 && Menue::bereit($k)['termintage'], 'in sechs Tagen schon');
// Überlappende Zeiten (alle 5 Minuten ein Beginn, 10 Minuten Dauer) zählen einmal
$neu(['takt' => 5]);
check(array_slice($da(), 0, 3) === ['10:00', '10:10', '10:20'], 'überlappende Zeiten nur einmal: ' . json_encode($da(), JSON_UNESCAPED_UNICODE));
// Mehrere Personen gleichzeitig, Telefontermin, ausgeschaltet
$neu(); Speicher::tun('UPDATE terminarten SET anruf = 1');
check(!Menue::an() && Menue::zustand($k)['grund'] === 'geht' && frage('halten', anruf()) === ['stand' => 'voll'], 'als Telefontermin eingestellt: nicht am Menü');

// ---- Halten und buchen ----
$neu();
$a = anruf(); $h = frage('halten', $a);
check($h['stand'] === 'frei' && zeiten($h) === ['10:00', '10:10', '10:20'] && array_column($h['zeiten'], 'nr') === [1, 2, 3], 'drei Zeiten: ' . json_encode($h));
$stimmig('gehalten');
check($grund('10:00') === Frei::TELEFON && $grund('10:30') === '' && !Frei::tag('akut', $HEUTE, Oeffnung::paket($k))['plaetze'][0]['offen'], 'gehaltene Zeit ist fürs Team nicht frei');
check(str_contains(scheitert(fn() => $vergeben('10:10'), Belegt::class, 'gehalten'), 'wird gerade am Telefon vergeben'), 'das Team bekommt sie nicht');
check(array_column(array_filter(Tagesplan::tag($k, $HEUTE)['zeilen'], static fn(array $z): bool => $z['typ'] === 'telefon'), 'uhr') === ['10:00', '10:10', '10:20'], 'in der Tagesliste');
check(frage('halten', $a) === $h, 'derselbe Anruf noch einmal: dieselben Zeiten');
$h2 = frage('halten', $a2 = anruf(), ['nummer' => '+491701234568']);
check(zeiten($h2) === ['10:30', 'Mi 13.01. 08:00', 'Mi 13.01. 08:10'], 'ein zweiter Anrufer bekommt andere: ' . json_encode(zeiten($h2), JSON_UNESCAPED_UNICODE));
$n = auftrag('buchen', $a, ['nr' => 2, 'vorgang' => 'v1']);
check(MenueAuftrag::runde($k) === ['gebucht' => 1] && antwort($n) === ['stand' => 'gebucht', 'beginn' => uhr($HEUTE, '10:10'), 'sms' => true], 'gebucht');
$t = Termine::eins($k, 1);
check($t['quelle'] === 'telefon' && $t['menue'] && $t['stand'] === 'gebucht' && !$t['eingeschoben'] && $t['uhr'] === '10:10' && $t['name'] === 'ohne Namen' && $t['handy'] === NUMMER && $t['handy_von'] === 'patient' && $t['patient']['nummer'] === '' && Termine::selbstGebucht($t), 'der Termin');
check($grund('10:00') === '' && $grund('10:20') === '' && $grund('10:10') === 'belegt', 'die anderen Zeiten sind wieder frei');
$stimmig('gebucht');
check(array_column(Speicher::zeilen('SELECT was, wer FROM verlauf'), 'wer', 'was') === ['am Telefon gebucht' => 'Patient'] && array_column(Klaeren::offen(), 'grund') === ['telefon'], 'Verlauf und „Bitte klären“');
Anliegen::abgleichen($k);
$st = json_decode((string)file_get_contents("$dir/austausch/termine/v1.json"), true);
check(array_diff_key($st, ['fassung' => 1, 'zeit' => 1]) === ['format' => 1, 'vorgang' => 'v1', 'termin' => 1, 'beginn' => uhr($HEUTE, '10:10'), 'stand' => 'gebucht', 'sms' => 'wartet', 'wer' => 'Patient', 'fuer' => '', 'menue' => true], 'Standdatei für das Anliegen: ' . json_encode($st));
// Zweimal dasselbe: gemerkte Antwort, nie eine zweite Buchung
auftrag('buchen', $a, ['nr' => 1, 'vorgang' => 'v9'], $n); MenueAuftrag::runde($k);
check(antwort($n)['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, 'derselbe Auftrag: dieselbe Antwort');
check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v2']) === ['stand' => 'weg'] && frage('buchen', $a, ['nr' => 2, 'vorgang' => 'v1']) === ['stand' => 'weg'] && frage('halten', $a) === ['stand' => 'voll'], 'ein Anruf bucht einmal');
frage('loslassen', $a);
check(Termine::eins($k, 1)['stand'] === 'gebucht', 'auflegen nach der Buchung ändert nichts');
check(frage('buchen', $a2, ['nr' => 1, 'vorgang' => 'v1', 'nummer' => '+491701234568']) === ['stand' => 'weg'] && $grund('10:30') === '', 'Anliegen hat schon einen Termin: weg, und alles ist frei');
// Was nicht passt
foreach (['andere Nummer' => ['nummer' => '+491701234569'], 'keine Nummer' => ['nummer' => ''], 'falsche Taste' => ['nr' => 7], 'Taste als Text' => ['nr' => '1'], 'ohne Anliegen' => ['vorgang' => ''], 'Pfad als Anliegen' => ['vorgang' => '../x'], 'abgelaufen' => ['zeit' => Zeit::jetzt() - 20, 'bis' => Zeit::jetzt() - 1], 'Frist zu lang' => ['zeit' => Zeit::jetzt() - 9, 'bis' => Zeit::jetzt() + 999], 'aus der Zukunft' => ['zeit' => Zeit::jetzt() + 60, 'bis' => Zeit::jetzt() + 68], 'Zeit als Text' => ['zeit' => (string)Zeit::jetzt()]] as $was => $mehr) {
    frage('halten', $x = anruf(), ['nummer' => '+4917012345' . random_int(100, 999)]);
    $nr = (string)Speicher::zeile("SELECT COUNT(*) AS n FROM menue WHERE stand = 'gehalten'")['n'];
    check($nr === '3' && frage('buchen', $x, $mehr + ['nr' => 1, 'vorgang' => 'x-' . bin2hex(random_bytes(3))]) === ['stand' => 'weg'] && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 0 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, "$was: weg, nichts gebucht, nichts gehalten ($nr)");
}
check(frage('buchen', anruf(), ['nr' => 1, 'vorgang' => 'v3']) === ['stand' => 'weg'] && frage('halten', 'zu kurz') === ['stand' => 'voll'], 'ohne Halten nie gebucht');
$stimmig('danach');
// Festnetz: keine SMS, die Nummer steht als Rückrufnummer am Termin
$neu(); $x = bucht_am_telefon(['nummer' => FESTNETZ]);
check($x['antwort'] === ['stand' => 'gebucht', 'beginn' => uhr($HEUTE, '10:00'), 'sms' => false] && Termine::eins($k, $x['termin'])['handy'] === '' && Termine::eins($k, $x['termin'])['rueckruf'] === FESTNETZ && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 0, 'Festnetz: ohne SMS');
verbinden($dir, [], [], ['nachrichten' => ['sms' => false]]); $k = modul($dir);
check(bucht_am_telefon()['antwort']['sms'] === false && Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === 0, 'SMS nicht eingerichtet');

// ---- Bestätigung: neutral, an die Nummer des Anrufers ----
$neu(); $x = bucht_am_telefon();
Zeit::$jetzt += 200; Nachricht::online($k);
$sms = array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []);
check(count($sms) === 1 && in_array(NUMMER, $sms[0], true) && str_contains((string)json_encode($sms[0], JSON_UNESCAPED_UNICODE), 'Ihr Termin ist am Dienstag, 12. Januar um 10:00 Uhr.') && !preg_match('/akut|ohne Namen/i', (string)json_encode($sms[0], JSON_UNESCAPED_UNICODE)), 'SMS ohne Name und Terminart: ' . json_encode($sms, JSON_UNESCAPED_UNICODE));
check(Speicher::zeile('SELECT wer FROM nachrichten')['wer'] === 'Telefon', 'woher die SMS kam');

// ---- Fristen ----
$neu(); $a = anruf(); frage('halten', $a);
Zeit::$jetzt += Menue::HALTEN - 1;
check(Menue::abgelaufen() === 0 && $grund('10:00') === Frei::TELEFON, 'bis fünf Minuten gehalten');
Zeit::$jetzt += 1;
check($vergeben('10:00') > 0 && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 0, 'danach vergibt das Team sie, auch wenn kein Dienst läuft');
check(frage('buchen', $a, ['nr' => 2, 'vorgang' => 'v1']) === ['stand' => 'weg'] && frage('halten', $a) === ['stand' => 'voll'], 'zu spät gebucht');
frage('halten', $a = anruf(), ['nummer' => '+491701234568']); Zeit::$jetzt -= 3600;
check(Menue::abgelaufen() === 3, 'die Uhr ging vor: Haltungen aus der Zukunft gelten nicht');
// Aufgelegt, bevor das Halten verarbeitet war: gleich, in welcher Reihenfolge die Dateien liegen
foreach ([['0', 'f'], ['f', '0']] as [$x, $y]) {
    $neu(); $a = anruf();
    $h = auftrag('halten', $a, [], str_repeat($x, 32)); auftrag('loslassen', $a, [], str_repeat($y, 32));
    MenueAuftrag::runde($k);
    check(antwort($h)['stand'] === 'frei' && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 0 && kaestchen() === 0 && antwort(str_repeat($y, 32)) === null, 'gleichzeitig: losgelassen wird zuletzt, ohne Antwort');
    check(frage('halten', $a) === ['stand' => 'voll'] && frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']) === ['stand' => 'weg'], 'der Anruf ist zu');
    frage('loslassen', $a = anruf());
    check(frage('halten', $a) === ['stand' => 'voll'] && kaestchen() === 0, 'loslassen vor einem verspäteten halten: nichts bleibt gehalten');
}

// ---- Was sich in fünf Minuten ändern kann ----
$aendern = [
    'Tag gesperrt' => static fn() => Tagessperre::setzen('2027-01-12', true, 'x'),
    'Zeit gesperrt' => static fn() => Zeitsperre::setzen(['tag' => '2027-01-12', 'von' => '10:00', 'bis' => '10:10'], 'x'),
    'Praxis zu' => static function () use (&$dir): void { verbinden($dir, [['art' => 'urlaub', 'von' => '2027-01-12', 'bis' => '2027-01-12', 'titel' => 'Zu']]); $GLOBALS['k'] = modul($dir); },
    'Höchstzahl erreicht' => static function () use ($vergeben): void { $vergeben('10:50'); Obergrenze::speichern('akut', ['max_tag' => '1', 'max_woche' => '']); },
    'Terminart aus' => static fn() => Terminarten::speichern($GLOBALS['k'], 'akut', ['aktiv' => 0]),
    'andere Dauer' => static fn() => Terminarten::speichern($GLOBALS['k'], 'akut', ['dauer' => 15, 'takt' => 15]),
];
foreach ($aendern as $was => $tun) {
    $neu(); $a = anruf(); frage('halten', $a); $tun();
    $termine = Speicher::zahl('SELECT COUNT(*) FROM termine');
    check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']) === ['stand' => 'weg'] && Speicher::zahl('SELECT COUNT(*) FROM termine') === $termine && Speicher::zahl('SELECT COUNT(*) FROM vorgaenge') === 0 && Klaeren::offen() === [] && Speicher::zahl("SELECT COUNT(*) FROM zellen WHERE art = 'gesperrt'") === 0, "$was: weg, und nichts bleibt zurück");
}
$neu([], WOCHE, 3); Obergrenze::speichern('akut', ['max_tag' => '3', 'max_woche' => '3']);
$a = anruf(); $h = frage('halten', $a);
check(count($h['zeiten']) === 2 && Speicher::zahl('SELECT COUNT(*) FROM kontingent') === 2 && Obergrenze::rest('akut', $HEUTE)['tag'] === 1 && Obergrenze::rest('akut', $HEUTE, 0, true)['tag'] === 3, 'Gehaltenes zählt für das Team mit');
check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v1'])['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM kontingent') === 1 && Speicher::zahl('SELECT COUNT(*) FROM kontingent WHERE termin = 1') === 1, 'die eigenen gehaltenen Zeiten sperren den Anruf nicht aus');
$vergeben('10:10'); frage('halten', anruf(), ['nummer' => '+491701234568']);
check(Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gehalten'") === 1 && Obergrenze::rest('akut', $HEUTE)['text'] === '2 vergeben und 1 gerade am Telefon, höchstens 3 am Tag.', 'Satz für das Team: ' . Obergrenze::rest('akut', $HEUTE)['text']);

// ---- Das Team schiebt ein, während jemand wählt: Die Zeit gehört ihm, weder dieser noch der nächste Anrufer bekommt sie ----
foreach (['buchen', 'loslassen', 'Frist'] as $wie) {
    $neu(); $h = zeiten(frage('halten', $a = anruf()));
    check($h[0] === '10:00', 'gehalten: ' . json_encode($h));
    scheitert(fn() => $vergeben('10:00'), Belegt::class, "$wie: ohne Rückfrage geht es nicht");
    $t = $vergeben('10:00', $HEUTE, ['einschieben' => '1']); $stimmig("$wie: eingeschoben");
    if ($wie === 'buchen') check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']) === ['stand' => 'weg'], 'der Anrufer bekommt sie nicht mehr');
    elseif ($wie === 'loslassen') frage('loslassen', $a); else Zeit::$jetzt += Menue::HALTEN + 1;
    check($grund('10:00') === 'belegt' && !in_array('10:00', zeiten(frage('halten', anruf(), ['nummer' => '+491701234568'])), true), "$wie: auch der nächste nicht");
    check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand = 'gebucht'") === 1 && Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ?', [$t]) === 2, "$wie: genau ein Termin mit seinen Kästchen");
    $stimmig("$wie danach");
}
$neu(); frage('halten', $a = anruf()); $vergeben('10:00', $HEUTE, ['einschieben' => '1']);
check(frage('buchen', $a, ['nr' => 2, 'vorgang' => 'v1'])['stand'] === 'gebucht', 'seine anderen Zeiten gelten weiter');

// Ebenso, wenn die Homepage eine Buchung nennt, die hier fehlt (nach dem Zurückspielen einer Sicherung): Diese Sperre darf mit der Haltung nicht verschwinden
foreach (['buchen', 'loslassen'] as $wie) {
    $neu(); frage('halten', $a = anruf()); Speicher::schreiben(static fn() => Online::sperren(uhr($HEUTE, '10:00') . '.1'));
    if ($wie === 'buchen') check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']) === ['stand' => 'weg'], 'dort hat schon jemand gebucht'); else frage('loslassen', $a);
    check($grund('10:00') === 'belegt' && !in_array('10:00', zeiten(frage('halten', anruf(), ['nummer' => '+491701234568'])), true) && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0, "$wie: bleibt gesperrt");
}

// ---- Notschalter ----
$neu(); $a = anruf(); frage('halten', $a);
Menue::anhalten('Carla Beispiel');
check(json_decode((string)file_get_contents(Menue::ordner('bereit.json')), true)['an'] === false && frage('halten', anruf(), ['nummer' => '+491701234568']) === ['stand' => 'voll'] && Menue::zustand($k)['text'] === 'Angehalten von Carla Beispiel, 09:00 Uhr.', 'angehalten');
check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v1'])['stand'] === 'gebucht', 'wer gerade wählt, bekommt seinen Termin noch');
Menue::weiter($k);
check(Menue::nimmtAn() && frage('halten', anruf(), ['nummer' => '+491701234568'])['stand'] === 'frei', 'weiter');
Menue::speichern($k, ['telefon' => '0'], 'x');
check(!Menue::eingeschaltet() && Menue::laeuft() && json_decode((string)file_get_contents(Menue::ordner('bereit.json')), true) === ['format' => 1, 'an' => false, 'termintage' => false, 'ansagen' => []] && is_file(Menue::ordner('schluessel.json')), 'ausgeschaltet; der Dienst läuft weiter, solange ein Termin bevorsteht');
Zeit::$jetzt = uhr($HEUTE, '12:00'); Menue::abgelaufen();
check(!Menue::laeuft(), 'nichts mehr offen'); Menue::anstossen($k);
check(!is_file(Menue::marke()), 'kein Dienst mehr');

// ---- Grenzen: Antwort immer gleich „voll“ ----
$voll = ['stand' => 'voll'];
$andere = static fn(int $i): array => ['nummer' => '+4917100000' . sprintf('%02d', $i)];
$neu([], ['mo' => '8-12', 'di' => '9:30-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
for ($i = 0; $i < 6; $i++) { check(frage('halten', $a = anruf())['stand'] === 'frei', "Anruf $i"); frage('loslassen', $a); }
check(frage('halten', anruf()) === $voll && frage('halten', $a = anruf(), $andere(1))['stand'] === 'frei', 'sechs Anrufe je Nummer in einer Stunde');
frage('loslassen', $a); Zeit::$jetzt += 3601;
check(frage('halten', $a = anruf())['stand'] === 'frei', 'nach einer Stunde wieder'); frage('loslassen', $a);
$neu([], ['mo' => '8-12', 'di' => '9:30-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
for ($i = 1; $i <= 3; $i++) frage('halten', $a = anruf(), $andere($i));
check(frage('halten', anruf(), $andere(4)) === $voll, 'höchstens drei Anrufe gleichzeitig'); frage('loslassen', $a);
check(frage('halten', anruf(), $andere(4))['stand'] === 'frei', 'einer legt auf');
$neu([], ['mo' => '8-12', 'di' => '9:30-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
for ($i = 0; $i < 3; $i++) bucht_am_telefon();
check(frage('halten', anruf()) === $voll && array_count_values(array_column(Klaeren::offen(), 'grund')) === ['telefon' => 3, 'viele' => 1], 'drei Buchungen je Nummer am Tag, „viele“ sieht das Team');
Zeit::$jetzt += 86401; Speicher::tun("UPDATE terminarten SET vorlauf_tage = 3");
check(frage('halten', $a = anruf())['stand'] === 'frei', 'am nächsten Tag wieder'); frage('loslassen', $a);
$neu(['vorlauf_min' => 5], ['mo' => '8-12', 'di' => '9:30-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
for ($i = 0; $i < 6; $i++) { check(Menue::eben() < Menue::VIELE, 'noch nicht viele'); bucht_am_telefon($andere(10 + $i)); }
check(Menue::eben() === 6, 'ungewöhnlich viele in einer Viertelstunde');
for (; $i < 9; $i++) bucht_am_telefon($andere(10 + $i));
// Zwei wählen noch, die zehnte Buchung geht, die elfte nicht mehr: Die Grenze gilt auch beim Buchen
frage('halten', $x = anruf(), $andere(40)); frage('halten', $y = anruf(), $andere(41));
check(frage('buchen', $x, ['nr' => 1, 'vorgang' => 'z1'] + $andere(40))['stand'] === 'gebucht' && frage('buchen', $y, ['nr' => 1, 'vorgang' => 'z2'] + $andere(41)) === ['stand' => 'weg'] && frage('halten', anruf(), $andere(42)) === $voll, 'zehn in einer halben Stunde');
Zeit::$jetzt += 1801;
check(frage('halten', $a = anruf(), $andere(42))['stand'] === 'frei', 'danach wieder'); frage('loslassen', $a);
Speicher::tun("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 20) INSERT INTO menue(anruf, wahl, terminart, tag, beginn, ende, bis, stand, zellen, nummer, zeit) SELECT 'x' || i, 1, 'akut', '2027-01-12', 1, 2, 3, 'gebucht', '[]', 'x', ? FROM n", [uhr($HEUTE, '00:01')]);
check(frage('halten', anruf(), $andere(43)) === $voll, 'dreißig am Tag');

// ---- Hüllen, die nicht passen ----
$neu();
$name = static fn(): string => bin2hex(random_bytes(16));
$gut = versiegeln('auftrag', $eins = $name(), ['format' => 1, 'art' => 'halten', 'anruf' => anruf(), 'nummer' => NUMMER, 'zeit' => Zeit::jetzt(), 'bis' => Zeit::jetzt() + 12]);
$ab = static fn(string $n, string $inhalt): int|false => file_put_contents(Menue::ordner("auftraege/$n"), $inhalt);
$ab($name() . '.json', $gut); $ab($name() . '.json', 'kein JSON'); $ab($name() . '.json', str_repeat('x', 5000)); $ab($n = $name() . '.json', '');
$ab(($x = $name()) . '.json', versiegeln('auftrag', $x, ['format' => 1, 'art' => 'alles', 'anruf' => anruf()])); $ab(($x = $name()) . '.json', versiegeln('auftrag', $x, 'text'));
file_put_contents("$dir/geheim.txt", 'geheim'); symlink("$dir/geheim.txt", Menue::ordner('auftraege/' . $name() . '.json')); mkdir(Menue::ordner('auftraege/' . ($o = $name()) . '.json'));
$ab('.abc.tmp', $gut); $ab('../auftraege/falsch.json', $gut);
check(MenueAuftrag::runde($k) === ['unlesbar' => 5] && glob(Menue::ordner('antworten/*')) === [] && glob(Menue::ordner('arbeit/*')) === [] && kaestchen() === 0 && is_file("$dir/geheim.txt"), 'keine Antwort, nichts gehalten, Dateien weg');
rmdir(Menue::ordner("auftraege/$o.json"));
$ab("$eins.json", $gut); MenueAuftrag::runde($k);
check(antwort($eins)['stand'] === 'frei', 'dieselbe Hülle an ihrer Stelle');
foreach (['auftraege/' . $name() . '.json', 'arbeit/' . $name() . '.json', 'antworten/' . $name() . '.json', 'auftraege/.ab.tmp', '.ab.tmp'] as $f) { file_put_contents(Menue::ordner($f), 'x'); touch(Menue::ordner($f), time() - 601); }
file_put_contents(Menue::ordner('antworten/' . $name() . '.json'), 'x'); touch(Menue::ordner('auftraege/falsch.json'), time() - 601);
MenueAuftrag::reste();
check(count(glob(Menue::ordner('{auftraege,arbeit,antworten}/*.json'), GLOB_BRACE) ?: []) === 1 && !is_file(Menue::ordner('.ab.tmp')) && is_file(Menue::ordner('telefon.json')), 'Reste nach zehn Minuten weg');

// ---- Abbruch an jeder Stelle ----
$neu(); $a = anruf(); frage('halten', $a);
$n = auftrag('buchen', $a, ['nr' => 1, 'vorgang' => 'v1']);
rename(Menue::ordner("auftraege/$n.json"), Menue::ordner("arbeit/$n.json"));                          // beansprucht, dann abgestürzt
MenueAuftrag::runde($k);
check(antwort($n)['stand'] === 'gebucht' && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, 'nach dem Neustart noch rechtzeitig: gebucht');
rmdir(Menue::ordner('antworten')); $a = anruf(); $h = auftrag('halten', $a, ['nummer' => '+491701234568']);
MenueAuftrag::runde($k); check(is_file(Menue::ordner("arbeit/$h.json")), 'Antwort ließ sich nicht schreiben: Der Auftrag bleibt liegen');
mkdir(Menue::ordner('antworten'), 0770); Zeit::$jetzt += 30; MenueAuftrag::runde($k);
check(count(antwort($h)['zeiten']) === 3 && !is_file(Menue::ordner("arbeit/$h.json")), 'die gemerkte Antwort, auch nach der Frist');
$n = auftrag('buchen', $a, ['nr' => 1, 'vorgang' => 'v2', 'nummer' => '+491701234568']); rename(Menue::ordner("auftraege/$n.json"), Menue::ordner("arbeit/$n.json"));
Zeit::$jetzt += 9; MenueAuftrag::runde($k);
check(antwort($n) === ['stand' => 'weg'] && Speicher::zahl('SELECT COUNT(*) FROM termine') === 1, 'Frist vorbei: nie buchen');

// ---- Patient zuordnen ----
$neu(); $x = bucht_am_telefon(); $id = $x['termin']; $v = $x['vorgang'];
$pat = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
$eva = ['nummer' => '', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => ''];
ordnetZu($v, $pat, 1000);
check(MenuePatient::runde($k) === 1 && Termine::eins($k, $id)['patient'] === MAX && glob(Menue::ordner('patient/*')) === [] && glob(Menue::ordner('arbeit/*')) === [], 'zugeordnet, Datei weg');
check(Klaeren::offen() === [] && Speicher::zeile("SELECT wer FROM verlauf WHERE was = 'Patient zugeordnet'")['wer'] === 'Carla Muster' && Termine::fuerPatient($k, MAX, true)[0]['id'] === $id, 'nichts mehr zu klären');
check(Speicher::zahl('SELECT sicher FROM termine WHERE id = ?', [$id]) === 0 && Termine::eins($k, $id)['handy_von'] === 'patient', 'die Nummer gilt weiter als ungeprüft');
ordnetZu($v, $eva, 1000); check(MenuePatient::runde($k) === 0 && Termine::eins($k, $id)['patient'] === MAX && glob(Menue::ordner('arbeit/*')) === [], 'gleiche Fassung: weg ohne Änderung');
ordnetZu($v, $eva, 1001); check(MenuePatient::runde($k) === 1 && Termine::eins($k, $id)['name'] === 'Beispiel, Eva', 'in derselben Sekunde noch einmal gewählt');
ordnetZu($v, null, 1002); MenuePatient::runde($k);
check(Termine::eins($k, $id)['name'] === 'ohne Namen' && array_column(Klaeren::offen(), 'grund') === ['telefon'], 'aufgehoben: wieder zu klären');
$vergeben('10:50', $HEUTE, ['patient' => MAX]); ordnetZu($v, $pat, 1003); MenuePatient::runde($k);
check(array_column(Klaeren::offen(), 'grund') === ['doppelt'], 'hat schon einen Termin');
foreach (['ohne Nachname' => [['nachname' => ''] + $pat, []], 'Feld fehlt' => [['nachname' => 'Neu'], []], 'falsches Anliegen' => [$eva, ['vorgang' => 'anders']], 'Fassung als Text' => [$eva, ['fassung' => '2000']], 'Geburtsdatum' => [['geburtsdatum' => 'morgen'] + $pat, []]] as $was => [$p, $mehr]) {
    ordnetZu($v, $p, 5000, $mehr);
    check(MenuePatient::runde($k) === 0 && Termine::eins($k, $id)['patient'] === MAX && glob(Menue::ordner('{patient,arbeit}/*'), GLOB_BRACE) === [], "$was: weggeworfen");
}
ordnetZu('gibtesnicht', $pat, 1); MenuePatient::runde($k);
check(is_file($f = Menue::ordner('arbeit/p-gibtesnicht.json')), 'ohne Termin wartet sie'); touch($f, time() - 86401); MenuePatient::runde($k); check(!is_file($f), 'nach einem Tag weg');
// Eine Zuordnung, die immer scheitert, hält weder die anderen noch das Löschen auf
Zeit::$jetzt += 120; $y = bucht_am_telefon(['nummer' => '+491701234569']); Speicher::pdo()->exec("CREATE TRIGGER t_kaputt BEFORE UPDATE OF patient ON menue WHEN OLD.vorgang = '$v' BEGIN SELECT RAISE(ABORT, 'kaputt'); END");
ordnetZu($v, $eva, 5500); ordnetZu($y['vorgang'], $eva, 1); $warf = false;
try { MenuePatient::runde($k); } catch (Throwable) { $warf = true; }
check($warf && Termine::eins($k, $y['termin'])['name'] === 'Beispiel, Eva' && is_file($f = Menue::ordner("arbeit/p-$v.json")), 'die andere ist angekommen, die kaputte liegt noch');
ini_set('error_log', '/dev/null'); Pflege::lauf($k); ini_restore('error_log'); check(is_file($f), 'die Pflege läuft durch');
touch($f, time() - 86401); try { MenuePatient::runde($k); } catch (Throwable) { } check(!is_file($f), 'kaputt: nach einem Tag weg');
Speicher::pdo()->exec('DROP TRIGGER t_kaputt');
// Der Dienst misst Abstände nie mit der Uhr des Servers: Zurückgestellt bliebe das Lebenszeichen sonst so lange aus
$quelle = (string)file_get_contents(dirname(__DIR__) . '/src/Menue.php'); $dienst = substr($quelle, $i = (int)strpos($quelle, 'function dienst('), (int)strpos($quelle, '// ---- Zustand') - $i);
check(str_contains($dienst, 'hrtime(true)') && !preg_match('/(?<![\w$])time\(\)/', $dienst), 'Dienst: Abstände mit hrtime');
// Erst die Anrufer
ordnetZu($v, $eva, 6000); auftrag('halten', anruf(), ['nummer' => '+491701234568']);
check(MenuePatient::runde($k) === 0 && is_file(Menue::ordner("arbeit/p-$v.json")), 'ein Anrufer wartet: Die Zuordnung hat Zeit'); MenueAuftrag::runde($k);
Termine::absagen($k, $id, 'x'); check(MenuePatient::runde($k) === 1 && Termine::eins($k, $id)['name'] === 'Beispiel, Eva', 'auch ein abgesagter Termin bekommt den Namen');

// ---- Verlegt: bleibt einer vom Telefon; Zuordnung und Rücknahme ziehen mit ----
$neu(); $x = bucht_am_telefon(); $n2 = Termine::verlegen($k, $x['termin'], ['tag' => $HEUTE, 'uhr' => '10:40'], 'x')['id'];
check(Termine::eins($k, $n2)['menue'] && array_column(Klaeren::offen(), 'termin') === [$n2], 'verlegt');
ordnetZu($x['vorgang'], $pat, 1); check(MenuePatient::runde($k) === 1 && Termine::eins($k, $n2)['patient'] === MAX, 'die Zuordnung trifft den Termin, der jetzt gilt');
check(Termine::verlegenZurueck($k, $n2, 'x') === $x['termin'] && Speicher::zeile("SELECT termin FROM menue WHERE stand = 'gebucht'")['termin'] === $x['termin'], 'verlegen zurückgenommen');
$t = Termine::eins($k, $x['termin']);
check(Kontakt::antwort($t) === NUMMER && !Zaehler::sicher((array)Speicher::zeile('SELECT * FROM termine WHERE id = ?', [$t['id']])) && Termine::absagenPerLink($k, Termine::absageCode($k, $t['link'])) === $t['id'], 'Antwort an die Nummer des Anrufers, kein Zähler, Absagelink gilt');

// ---- Arzt fällt aus: Während jemand wählt, wird eingetragen; wer schon gebucht hat, bekommt die Absage per SMS. Nicht erschienen zählt nicht, die Nummer ist ungeprüft ----
$neu(); $x = bucht_am_telefon(); frage('halten', $a = anruf(), ['nummer' => '+491701234568']);
Aktionen::tun($k, ['aktion' => 'ausfall-eintragen', 'marke' => str_repeat('a', 32), 'von' => (string)Zeit::jetzt(), 'bis' => (string)uhr('2027-01-13', '00:00'), 'wer' => '0', 'sperren' => '1', 'weiter' => 'anruf', 'gezeigt' => (string)$x['termin'], 'ids' => [(string)$x['termin']]], 'carla', 'Carla Muster');
check(frage('buchen', $a, ['nr' => 1, 'vorgang' => 'v2', 'nummer' => '+491701234568']) === ['stand' => 'weg'] && !array_filter($da(), static fn(string $u): bool => strlen($u) === 5), 'heute fällt aus: weg');
Zeit::$jetzt += 181; Absage::lauf($k);
$sms = array_values(array_filter(array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []), static fn(array $s): bool => str_contains((string)$s['text'], 'entfällt')));
check(Termine::eins($k, $x['termin'])['stand'] === 'abgesagt' && count($sms) === 1 && $sms[0]['an'] === NUMMER && !str_contains($sms[0]['text'], 'ohne Namen'), 'Absage per SMS: ' . json_encode($sms, JSON_UNESCAPED_UNICODE));
$neu(); Zaehler::einschalten(); $x = bucht_am_telefon(); ordnetZu($x['vorgang'], $pat, 1); MenuePatient::runde($k); Zeit::$jetzt = uhr($HEUTE, '10:30'); Termine::stand($k, $x['termin'], 'nicht_erschienen', 'x');
check(Termine::eins($k, $x['termin'])['stand'] === 'nicht_erschienen' && Speicher::zahl('SELECT COUNT(*) FROM zaehler') === 0, 'nicht erschienen: kein Zähler');

// ---- Löschen ----
$neu(); $x = bucht_am_telefon(); frage('halten', anruf(), ['nummer' => '+491701234568']);
Zeit::$jetzt = uhr('2027-01-14', '09:00'); Pflege::lauf($k);
check(Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'frei'") === 0 && Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gebucht'") === 1 && Speicher::zahl('SELECT COUNT(*) FROM menue_auftraege') === 0, 'nach einem Tag nur noch die Buchung');
Zeit::$jetzt = uhr('2027-02-01', '09:00'); Pflege::lauf($k);
check(Speicher::zahl('SELECT COUNT(*) FROM menue') === 0 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && Speicher::zahl('SELECT COUNT(*) FROM personen') === 0, 'mit dem Termin gelöscht');

// ---- Zustand: ein Satz, der erste, der zutrifft ----
$neu();
check(Menue::zustand($k)['text'] === 'Läuft. Zurzeit sind 8 Zeiten am Telefon frei.' && Menue::zustand($k)['art'] === 'an', Menue::zustand($k)['text']);
foreach (['ki' => ['an', 'KI'], 'ausfall' => ['rot', 'ausgefallen'], 'ablauf' => ['rot', 'ausführliche Menü'], 'taste' => ['rot', 'keine Taste'], 'stimme' => ['rot', 'keine Stimme'], 'aufnahme' => ['rot', 'nichts aufnehmen'], 'ordner' => ['rot', 'nichts übergeben'], 'ansagen' => ['gelb', 'entstehen gerade']] as $s => [$art, $teil]) { telefon($s); $z = Menue::zustand($k); check($z['art'] === $art && str_contains($z['text'], $teil), "Zustand $s: {$z['text']}"); }
Menue::zustandMerken($k); Zeit::$jetzt += 3600;
check(Menue::zustand($k)['art'] === 'rot' && str_contains(Menue::zustand($k)['text'], 'ließen sich nicht erzeugen'), 'Ansagen nach einer Stunde');
telefon('ausfall'); Menue::zustandMerken($k); Zeit::$jetzt += 700; check(!str_contains((string)json_encode(Hinweise::liste($k, ['kalender' => true], '/kalender'), JSON_UNESCAPED_UNICODE), 'am Telefon geht nicht'), 'Ausfall meldet das Telefon selbst, nicht noch einmal der Kalender');
telefon('stimme'); Menue::zustandMerken($k); Zeit::$jetzt += 700; check(str_contains((string)json_encode(Hinweise::liste($k, ['kalender' => true], '/kalender'), JSON_UNESCAPED_UNICODE), 'am Telefon geht nicht'), 'alles andere schon'); Zeit::$jetzt -= 1400;
telefon('neu'); check(Menue::zustand($k)['grund'] === 'still', 'unbekannter Stand'); telefon('ok');
touch(Menue::ordner('telefon.json'), time() - 301); check(Menue::zustand($k)['text'] === 'Das Modul Telefon meldet sich nicht.', 'Telefon still'); telefon('ok');
touch(Menue::ordner('bereit.json'), time() - 46); check(Menue::zustand($k)['grund'] === 'dienst' && !Menue::lebt(), 'Dienst steht');
touch(Menue::ordner('bereit.json'), time() + 600); check(!Menue::lebt(), 'Datei aus der Zukunft');
// Ein Wochenende, kurz vor Mitternacht, Zeitumstellung
$neu(['vorlauf_min' => 5], ['mo' => '10-11']); Zeit::$jetzt = uhr('2027-01-16', '23:59');
check($da() === ['Mo 18.01. 10:00', 'Mo 18.01. 10:10', 'Mo 18.01. 10:20', 'Mo 18.01. 10:30'], 'am Samstag kurz vor Mitternacht');
$neu(['vorlauf_min' => 5], ['mo' => '0-1', 'so' => '1-4']); verbinden($dir, [], [], ['zeiten' => ['format' => 1, 'woche' => ['sprech' => array_fill_keys(['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'], ['00:00-23:55'])], 'ereignisse' => [], 'feiertage' => ['tage' => []]]]); $k = modul($dir); Zeit::$jetzt = uhr('2027-03-27', '23:58');
$frei = MenueAngebot::frei((array)Terminarten::eine('akut'), Oeffnung::paket($k));
check(count($frei) > 5 && !array_filter($frei, static fn(array $p): bool => $p['ende'] - $p['beginn'] !== 600 || str_starts_with($p['uhr'], '02:')), 'Tag der Zeitumstellung: keine Uhrzeit, die es nicht gibt');
echo "Kalender: Akuttermin im Telefonmenü (Angebot, halten, buchen, Fristen, Grenzen, Zuordnen, Zustand) in Ordnung.\n";
