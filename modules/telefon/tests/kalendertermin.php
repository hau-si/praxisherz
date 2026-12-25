<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: „Termin geben“ am Anliegen. Das Modul Kalender ist nachgestellt (Übergabe öffnen, Standdateien schreiben); den ganzen Weg mit beiden Modulen und
// Abbruch nach jedem Schritt prüft tests/browser/test_termin_anliegen.py. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Ansicht, Kalendertermin, Kontaktliste, Kurzbogen, Rueckfragen, Sofort, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "$msg (Meldung: {$e->getMessage()})"); return; }
    check(false, $msg);
}

$dir = sys_get_temp_dir() . '/tf-kal-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'nachrichten', 'patienten', 'tasks', 'dokumente', 'personal', 'meldungen', 'kalender/termine'] as $o) mkdir("$dir/$o", 0770, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks"; Rueckfragen::$austausch = "$dir/personal"; Vorgaenge::$austauschDokumente = "$dir/dokumente"; Kalendertermin::$austausch = "$dir/kalender";
$woche = array_fill_keys(['mo', 'di', 'do', 'fr'], ['10:00-11:00']) + ['mi' => ['08:00-09:00'], 'sa' => [], 'so' => []];
file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => true], 'zeiten' => ['format' => 1, 'woche' => ['sprech' => $woche], 'ereignisse' => []]]));
const NAMEN = ['anna' => 'Anna Beispiel', 'carla' => 'Carla Muster', 'dra' => 'Dr. Erika Beispiel'];
$personen = [['l' => 'anna', 'n' => 'Anna Beispiel', 'r' => ['vorgaenge']], ['l' => 'carla', 'n' => 'Carla Muster', 'r' => ['vorgaenge']], ['l' => 'dra', 'n' => 'Dr. Erika Beispiel', 'r' => ['ruecksprache', 'vorgaenge']]];
$umgebung = static fn(string $login, bool $kalender = true): array => ['PRAXISHERZ_BENUTZER' => $login, 'PRAXISHERZ_NAME' => rawurlencode(NAMEN[$login]), 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32), 'PRAXISHERZ_PERSONEN' => rawurlencode(json_encode($personen)),
    'PRAXISHERZ_PRAXIS' => rawurlencode('Praxis Dr. Beispiel'), 'PRAXISHERZ_MENUE' => rawurlencode(json_encode(['apps' => ['/telefon/' => 'Telefon'] + ($kalender ? ['/kalender/' => 'Kalender'] : []), 'ids' => ['/telefon/' => 'telefon', '/kalender/' => 'kalender']]))];
$als = static fn(string $login, bool $kalender = true): PraxisherzModul => new PraxisherzModul('telefon', $umgebung($login, $kalender), "$dir/verbindungen", "$dir/schluessel");
[$anna, $carla, $dra] = array_map($als, ['anna', 'carla', 'dra']);
$GLOBALS['tf_test_modul'] = $anna;
$paket = zentral("$dir/patienten", static function (string $v): void {
    foreach ([['Mustermann', 'Max', '01.02.1950', '0170 1234567', '4711'], ['Probe', 'Petra', '03.04.1960', '', '4712'], ['Andere', 'Anton', '07.08.1980', '0172 5556667', '4714']] as [$n, $vn, $g, $h, $nr]) $v::speichern(0, ['nachname' => $n, 'vorname' => $vn, 'geburt' => $g, 'handy' => $h, 'nummer' => $nr], 'patient', 'anna');
    $v::einwilligungSetzen($v::speichern(0, ['nachname' => 'Nein', 'vorname' => 'Nora', 'geburt' => '05.06.1970', 'handy' => '0172 1112223', 'nummer' => '4713'], 'patient', 'anna'), 'nein', 'hand', 'Anna', null, 'sms');
});
Vorgaenge::schluesselSicherstellen($anna);
$max = ['name' => 'Max Mustermann', 'telefon' => '0170 1234567', 'art' => 'termin', 'text' => 'Rückenschmerzen, brauche einen Termin'];
$neu = static fn(array $in = []): string => Vorgaenge::anlegen($anna, $in + $max);
$eins = static fn(string $id): array => Vorgaenge::eins($anna, $id);
$kasten = static fn(string $id): ?array => Kalendertermin::kasten($anna, $eins($id));
$taten = static fn(string $id): array => array_values(array_column(array_filter($eins($id)['kommentare'], static fn($x) => ($x['art'] ?? '') === 'tat' && str_contains($x['text'], 'Termin')), 'text'));
/** Seite wie im Router, $k = wer sie sieht */
$html = static function (string $id, ?PraxisherzModul $k = null) use ($anna): string {
    $k ??= $anna;
    $v = Vorgaenge::eins($k, $id);
    return Ansicht::start([$v], 'neu', ['neu' => 1], $v, ['csrf' => 'tok', 'ich' => $k->benutzer(), 'waehlen' => true, 'aerzte' => [], 'fertig' => Sofort::angebote($k, $v), 'kalender' => Kalendertermin::pfad($k), 'kasten' => Kalendertermin::kasten($k, $v), 'zugeordnet' => Sofort::patient($k, $v),
        'sms' => ['bereit' => true, 'mail_bereit' => true, 'praxis' => 'Praxis Dr. Beispiel', 'praxis_daten' => $k->praxis(), 'stand' => []]], null, null);
};
/** Nachgestellter Kalender: Übergabe öffnen, wie Anliegen::lesen im Modul Kalender es tut */
$oeffnen = static function (string $code) use ($dir): ?array {
    $f = "$dir/kalender/uebergabe/" . bin2hex(sodium_crypto_generichash('praxisherz-termin-v1|datei', hex2bin($code), 16)) . '.json';
    if (!is_file($f)) return null;
    $k = base64_decode(json_decode(file_get_contents($f), true)['daten']);
    unlink($f);
    return json_decode((string)sodium_crypto_secretbox_open(substr($k, 24), substr($k, 0, 24), sodium_crypto_generichash('praxisherz-termin-v1|schluessel', hex2bin($code), SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), true);
};
$fassung = 1000;
$melden = static function (string $id, array $x = [], ?string $roh = null) use ($dir, &$fassung): void {
    $d = $x + ['format' => 1, 'fassung' => ++$fassung, 'vorgang' => $id, 'termin' => 7, 'beginn' => strtotime('+3 days 10:30'), 'stand' => 'gebucht', 'sms' => 'wartet', 'wer' => 'Anna Beispiel', 'zeit' => time(), 'fuer' => ''];
    file_put_contents("$dir/kalender/termine/.neu", $roh ?? json_encode($d)); rename("$dir/kalender/termine/.neu", "$dir/kalender/termine/$id.json");
};
$wann = static fn(string $t): string => Kalendertermin::wann(strtotime($t));

ini_set('display_errors', 'stderr');

// ---- 1. Wann es den Kasten gibt ----
$a = $neu();
$x = $kasten($a);
check($x !== null && $x['weg'] === 'sms' && $x['an'] === '+491701234567' && $x['patient'] === ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1950-02-01'], 'Patient steht fest, Nummer hinterlegt: ' . json_encode($x));
$h = $html($a);
check(preg_match('/data-tf-tg="sms"[^>]* data-haupt[^>]* hidden/', $h) === 1 && str_contains($h, 'danach erledigt:') && str_contains($h, 'Andere') && str_contains($h, 'value="vorgang-termin-vergeben"') && str_contains($h, 'Anderen Termin mitteilen'), 'Terminwunsch: Kasten als Hauptschritt, zuerst unsichtbar');
check(Kalendertermin::kasten($als('anna', false), $eins($a)) === null && !str_contains($html($a, $als('anna', false)), 'tf-tg') && str_contains($html($a, $als('anna', false)), 'Termin mitteilen</button>') && !str_contains($html($a, $als('anna', false)), 'Anderen Termin'), 'ohne Zugang zum Kalender alles wie bisher');
Kalendertermin::$austausch = "$dir/fehlt";
check($kasten($a) === null && Kalendertermin::einsammeln($anna) === 0, 'Austauschordner fehlt: kein Kasten, kein Fehler');
Kalendertermin::$austausch = "$dir/kalender";
// Rezept: ruhig, der bisherige Hauptknopf bleibt grün
$rez = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg']);
check(str_contains($html($rez), 'data-tf-tg="sms"') && !str_contains($html($rez), 'data-haupt') && str_contains($html($rez), '<button class="primary mit-icon" type="submit" name="aktion" value="vorgang-sofort"'), 'Rezept: Zeiten ruhig, „SMS: Rezept ist fertig“ bleibt der Hauptknopf');
// Wege der SMS
foreach ([['stimmt', ['nummer' => '4712', 'telefon' => '0171 7654321'], ''], ['keine', ['nummer' => '4711', 'telefon' => '030 1234567'], 'keine Handynummer'], ['keine', ['nummer' => '4711', 'telefon' => '0175 9998887'], 'andere Handynummer'],
    ['keine', ['nummer' => '4713', 'telefon' => '0172 1112223'], 'möchte keine SMS']] as [$weg, $in, $grund]) {
    $i = $neu($in);
    $x = $kasten($i);
    check($x['weg'] === $weg && str_contains($x['grund'], $grund), "Weg $weg ($grund): " . json_encode($x, JSON_UNESCAPED_UNICODE));
    check(str_contains($html($i), $weg === 'stimmt' ? 'Nummer stimmt – eintragen und vergeben:' : 'Es geht keine SMS hinaus.'), "steht vor dem Klick da: $weg");
}
$fremd = $neu(['name' => 'Ina Unbekannt', 'telefon' => '0179 1231231']);
check($kasten($fremd)['patient'] === null && str_contains($html($fremd), 'Erst den Patienten wählen') && !str_contains($html($fremd), 'data-patient='), 'Patient nicht sicher: erst wählen');
wirft(fn() => Kalendertermin::uebergabe($anna, $fremd, ''), 'Übergabe ohne Patient', 'Erst den Patienten');

// ---- 2. Übergabe: verschlüsselt, nur für den gezeigten Stand ----
$b = $neu(['art' => 'rezept', 'text' => 'Ramipril 5 mg und bitte eine AU, seit gestern Rückenschmerzen']);
$marke = $kasten($b)['marke'];
$u = Kalendertermin::uebergabe($anna, $b, $marke);
$datei = glob("$dir/kalender/uebergabe/*.json");
check(count($datei) === 1 && (fileperms($datei[0]) & 0777) === 0660 && !str_contains(file_get_contents($datei[0]) . basename($datei[0]), 'Muster') && !str_contains(basename($datei[0]), $u['code']), 'eine Datei, nichts lesbar');
$d = $oeffnen($u['code']);
check($d['vorgang'] === $b && $d['login'] === 'anna' && $d['kennung'] === $u['kennung'] && $d['weg'] === 'sms' && $d['stimmt'] === false && $d['handy'] === '+491701234567' && $d['rezept'] === true && $d['au'] === true && str_contains($d['anlass'], 'Rückenschmerzen')
    && $d['patient']['nummer'] === '4711' && !str_contains($d['fuer'], 'Muster') && abs(time() - $d['zeit']) < 5, 'Patient, Nummer, Anlass, Rezept und AU: ' . json_encode($d, JSON_UNESCAPED_UNICODE));
check(Vorgaenge::ort($b) === 'offen' && $eins($b)['stand']['termin'] === null, 'Abbruch nach der Übergabe: am Anliegen ist nichts geschehen');
wirft(fn() => Kalendertermin::uebergabe($anna, $b, str_repeat('0', 32)), 'anderer Stand als gezeigt', 'nichts vergeben');
Vorgaenge::patientWaehlen($carla, $b, '4714');
wirft(fn() => Kalendertermin::uebergabe($anna, $b, $marke), 'Carla hat inzwischen den Patienten geändert', 'nichts vergeben');
Vorgaenge::patientWaehlen($carla, $b, '4711');
$ke = Vorgaenge::abschliessen($carla, $b, 'erledigt', 10);
wirft(fn() => Kalendertermin::uebergabe($anna, $b, $marke), 'inzwischen erledigt', 'Carla Muster hat das Anliegen inzwischen erledigt');
Vorgaenge::verschieben($b, 'papierkorb');
wirft(fn() => Kalendertermin::uebergabe($anna, $b, $marke), 'im Papierkorb', 'Papierkorb');
wirft(fn() => Kalendertermin::uebergabe($anna, '20270101_000000_gibtsnicht', $marke), 'unbekanntes Anliegen', 'nicht mehr');
check(glob("$dir/kalender/uebergabe/*.json") === [], 'abgelehnt: nichts abgelegt');

// ---- 3. Standdatei: erledigt, Verlauf, einmal ----
Wiedervorlage::setzen($anna, $a, ['wv' => 'morgen', 'tag' => date('Y-m-d', strtotime('+2 days')), 'fuer' => '']);
$wv = $eins($a)['stand']['wv'];
$zeitVor = Vorgaenge::bewegt($a);
touch("$dir/daten/kienzlefon/vorgaenge/$a.json.enc", $zeitVor - 5000);
$melden($a);
Vorgaenge::einsammeln();        // der Browser ging zu: Der nächste Blick auf die Liste genügt
$st = $eins($a)['stand'];
check(Vorgaenge::ort($a) === 'erledigt' && $st['erledigt']['name'] === 'Anna Beispiel' && $st['erledigt']['von'] === 'anna' && $st['termin']['stand'] === 'gebucht' && $taten($a) === ['hat den Termin ' . $wann('+3 days 10:30') . ' vergeben'], 'erledigt und im Verlauf: ' . json_encode($taten($a), JSON_UNESCAPED_UNICODE));
Kalendertermin::einsammeln($anna);
unlink("$dir/daten/kalendertermine.json");
Kalendertermin::einsammeln($anna);
check(count($taten($a)) === 1, 'zweimal gelesen ändert nichts');
$h = $html($a);
check(str_contains($h, 'Termin ' . $wann('+3 days 10:30')) && str_contains($h, '/kalender/?tag=' . date('Y-m-d', strtotime('+3 days')) . '&amp;id=7#t7') && str_contains($h, 'Im Kalender öffnen') && !str_contains($h, 'data-tf-tg'), 'Termin mit Verweis in den Kalender');
// Zurückgenommen: wieder offen, wie vorher
$melden($a, ['stand' => 'zurueck', 'sms' => 'keine']);
Vorgaenge::einsammeln();
$st = $eins($a)['stand'];
check(Vorgaenge::ort($a) === 'offen' && $st['wv'] === $wv && $st['erledigt'] === null && Vorgaenge::bewegt($a) === $zeitVor - 5000 && $kasten($a) !== null && !str_contains($html($a), 'tf-kalendertermin'), 'Rückgängig: offen, Wiedervorlage und Platz in der Liste wie vorher');
// Neu vergeben, inzwischen hat Carla es wieder geöffnet und selbst erledigt: „zurueck“ bewegt nichts mehr
$melden($a, ['termin' => 8]);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($a) === 'erledigt', 'noch einmal vergeben: wieder erledigt');
Vorgaenge::verschieben($a, 'offen');
$melden($a, ['termin' => 8, 'sms' => 'gesendet']);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($a) === 'offen' && $eins($a)['stand']['termin']['sms'] === 'gesendet', 'von Hand wieder geöffnet: wird nicht noch einmal von selbst erledigt');
sleep(1);
Vorgaenge::abschliessen($carla, $a, 'erledigt', 0);
$melden($a, ['termin' => 8, 'stand' => 'zurueck']);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($a) === 'erledigt' && end($eins($a)['kommentare'])['text'] === 'hat den Termin ' . $wann('+3 days 10:30') . ' zurückgenommen', 'jemand hat es inzwischen selbst erledigt: bleibt so, der Verlauf nennt es');

// ---- 4. Verlegt und abgesagt ----
$c = $neu();
$melden($c); Vorgaenge::einsammeln();
$melden($c, ['termin' => 9, 'stand' => 'verlegt', 'beginn' => strtotime('+5 days 10:10'), 'wer' => 'Carla Muster', 'sms' => 'gesendet']);
$alt = $fassung;
Vorgaenge::einsammeln();
check($taten($c)[1] === 'hat den Termin verlegt: ' . $wann('+5 days 10:10') . ' (vorher ' . $wann('+3 days 10:30') . ')' && str_contains($html($c), 'Termin ' . $wann('+5 days 10:10') . '</strong> (verlegt)'), 'verlegt: neue Zeit und beides im Verlauf');
$melden($c, ['fassung' => $alt - 1]);
Vorgaenge::einsammeln();
check($eins($c)['stand']['termin']['termin'] === 9, 'ältere Fassung (Kalender aus der Sicherung zurückgespielt) ändert nichts');
$melden($c, ['termin' => 9, 'stand' => 'abgesagt', 'beginn' => strtotime('+5 days 10:10'), 'wer' => 'Carla Muster', 'sms' => 'keine']);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($c) === 'erledigt' && str_contains($html($c), 'abgesagt von Carla Muster'), 'abgesagt: steht da, öffnet sich nicht von selbst');
Vorgaenge::verschieben($c, 'offen');
check($kasten($c) !== null, 'danach ist ein neuer Termin möglich');
$melden($c, ['termin' => 11]);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($c) === 'erledigt' && $eins($c)['stand']['termin']['termin'] === 11, 'der neue Termin erledigt das Anliegen');

// ---- 5. Der Patient weiß es noch nicht ----
$e = $neu(['nummer' => '4711', 'telefon' => '030 1234567']);
$melden($e, ['termin' => 12, 'sms' => 'keine']);
Vorgaenge::einsammeln();
$h = $html($e);
check(Vorgaenge::ort($e) === 'offen' && str_contains($h, 'steht. Der Patient weiß es noch nicht.') && str_contains($h, 'Weiß Bescheid – erledigt') && str_contains($h, 'Anrufen</button>') && !str_contains($h, 'data-tf-tg') && Vorgaenge::inHand($eins($e)['stand']), 'keine SMS: bleibt offen, mit Anrufen und „Weiß Bescheid“');
check(substr_count(substr($h, strpos($h, 'class="tf-aktionen"'), 6000), 'class="primary') === 1, 'genau ein grüner Knopf');
$melden($e, ['termin' => 12, 'sms' => 'fehler']);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($e) === 'offen' && str_contains($html($e), 'kam nicht an den Versand. Bitte anrufen.'), 'SMS gescheitert: nie stillschweigend erledigt');
wirft(fn() => Kalendertermin::uebergabe($carla, $e, 'x'), 'zweite Person', 'Anna Beispiel hat gerade ' . $wann('+3 days 10:30') . ' vergeben');
// Frage beim Arzt: der Termin steht am Anliegen, die Frage bleibt offen
$r = $neu();
Vorgaenge::ruecksprache($anna, $r, 'dra', $anna->personen(), 'Reicht Dienstag?');
check($kasten($r) === null, 'Frage beim Arzt: kein Kasten');
$melden($r, ['termin' => 13]);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($r) === 'offen' && $eins($r)['stand']['status'] === 'ruecksprache' && $eins($r)['stand']['termin']['termin'] === 13, 'Frage beim Arzt bleibt offen');
// Patient später geändert
$g = $neu();
$fuer = $oeffnen(Kalendertermin::uebergabe($anna, $g, $kasten($g)['marke'])['code'])['fuer'];
$melden($g, ['termin' => 14, 'fuer' => $fuer]);
Vorgaenge::einsammeln();
check(!str_contains($html($g), 'früheren Patienten'), 'derselbe Patient');
Vorgaenge::patientWaehlen($anna, $g, '4714');
check(str_contains($html($g), 'Der Termin gehört zum früheren Patienten: Max Mustermann, geb. 01.02.1950'), 'Patient später geändert: Hinweis');

// ---- 6. E-Mail-Anliegen: Zeit fest, Text ohne Grund ----
$m = date('Ymd_His') . '_mail-0a1b2c3d4e5f';
Vorgaenge::schluesselBereitstellen("$dir/dokumente", true);
$ablegen = new ReflectionMethod(Vorgaenge::class, 'ablegen');
$ablegen->invoke(null, $anna, $m, ['typ' => 'email', 'received_at' => date('c'), 'payload' => ['quelle' => 'email', 'email' => 'max@example.org', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'betreff' => 'Termin', 'anliegen' => 'Ich hätte gern einen Termin.', '_kienzlefon' => ['erstellt_am' => date('c')]]]);
Vorgaenge::patientWaehlen($anna, $m, '4711');
check($kasten($m)['weg'] === 'mail' && $kasten($m)['an'] === '' && $oeffnen(Kalendertermin::uebergabe($anna, $m, $kasten($m)['marke'])['code'])['weg'] === 'mail', 'E-Mail: nie von selbst eine SMS: ' . json_encode([$kasten($m), $eins($m)['daten'] ?? $eins($m)], JSON_UNESCAPED_UNICODE));
$melden($m, ['termin' => 15, 'sms' => 'keine', 'beginn' => strtotime('next monday 10:20')]);
Vorgaenge::einsammeln();
$h = $html($m);
check(Vorgaenge::ort($m) === 'offen' && str_contains($h, 'er E-Mail mitteilen und erledigt') && str_contains($h, date('j', strtotime('next monday')) . '. ') && str_contains($h, '10:20 Uhr') && preg_match('/name="fassung" value="(\d+)"/', $h, $f) === 1, 'E-Mail mit fester Zeit, Text steht da');
check(str_contains($h, 'Adresse stimmt – per E-Mail mitteilen und erledigt') && preg_match('/name="stimmt" value="([0-9a-f]{16})"/', $h, $stimmt) === 1, 'Adresse noch nicht hinterlegt: der Klick bestätigt sie');
wirft(fn() => Kalendertermin::fuerMail($anna, $m, '1'), 'veraltete Seite', 'nichts verschickt');
check(Kalendertermin::fuerMail($anna, $m, $f[1]) === [date('Y-m-d', strtotime('next monday')), '10:20'], 'Tag und Uhrzeit kommen vom Kalender');

// ---- 7. „Hat aufgelegt“ mit Termin zusammengelegt ----
$auf = Vorgaenge::aufgelegtAnlegen($anna, '+491701234567', time(), false);
$ziel = $neu();
$melden($auf, ['termin' => 16, 'sms' => 'keine']);
Vorgaenge::einsammeln();
Vorgaenge::zusammenlegen($auf, $ziel, $anna);
$melden($auf, ['termin' => 16, 'stand' => 'verlegt', 'sms' => 'gesendet', 'beginn' => strtotime('+6 days 10:00')]);
Vorgaenge::einsammeln();
check(($eins($ziel)['stand']['termin']['beginn'] ?? 0) === strtotime('+6 days 10:00') && Vorgaenge::ort($ziel) === 'erledigt', 'der Termin wandert beim Zusammenlegen mit');

// Am Ziel war ein Termin zurückgenommen: Er verdeckt den gültigen nicht
$auf = Vorgaenge::aufgelegtAnlegen($anna, '+491701234567', time(), false);
$ziel = $neu();
$melden($ziel, ['termin' => 21, 'stand' => 'zurueck', 'sms' => 'keine']);
$melden($auf, ['termin' => 22, 'sms' => 'keine']);
Vorgaenge::einsammeln();
Vorgaenge::zusammenlegen($auf, $ziel, $anna);
check((Kalendertermin::gilt($eins($ziel)['stand'])['termin'] ?? 0) === 22 && $kasten($ziel) === null, 'der gültige Termin bleibt sichtbar, kein zweiter wird angeboten');

// Fertige Angaben der Homepage kommen als Grund mit: Sonst wäre die Überweisung mit dem Termin erledigt, ohne dass sie jemand sieht
$on = date('Ymd_His') . '_web-0a1b2c3d4e60';
$ablegen->invoke(null, $anna, $on, ['typ' => 'mehrere_anliegen', 'received_at' => date('c'), 'payload' => ['quelle' => 'homepage', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.02.1950', 'telefon' => '0170 1234567', 'anliegen_liste' => [
    ['typ' => 'rezeptbestellung', 'medikamente' => "Ramipril 5 mg\nMetformin 1000 mg"], ['typ' => 'ueb_req', 'fachrichtung' => 'Kardiologie'], ['typ' => 'sonstiges', 'anliegen' => 'Bitte ein Termin']], '_kienzlefon' => ['erstellt_am' => date('c')]]]);
Vorgaenge::patientWaehlen($anna, $on, '4711');
$x = $oeffnen(Kalendertermin::uebergabe($anna, $on, $kasten($on)['marke'])['code']);
check($x['anlass'] === 'Überweisung: Kardiologie. Rezept: Ramipril 5 mg, Metformin 1000 mg. Bitte ein Termin', 'Grund aus der Online-Anfrage: ' . $x['anlass']);

// ---- 8. Unbrauchbares und Abbruch mittendrin ----
$k = $neu();
foreach (['{', '[]', json_encode(['format' => 2]), json_encode(['format' => 1, 'vorgang' => 'anderes', 'termin' => 1, 'fassung' => 99999, 'beginn' => 1, 'stand' => 'gebucht'])] as $roh) { $melden($k, [], $roh); Vorgaenge::einsammeln(); }
$melden('20200101_000000_weg', []);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($k) === 'offen' && $eins($k)['stand']['termin'] === null, 'unlesbar, fremd oder unbekannt: ändert nichts');
check(is_file("$dir/kalender/termine/$k.json") && is_file("$dir/kalender/termine/$a.json"), 'die Dateien gehören dem Kalender, das Telefon löscht sie nicht');
// Der Stand ließ sich nicht schreiben, nur der Verlauf (Abbruch dazwischen): Beim nächsten Blick kommt der Rest, die Zeile steht einmal da
$melden($k, ['termin' => 17, 'zeit' => 1700000000]);
$schreiben = new ReflectionMethod(Vorgaenge::class, 'kommentareSchreiben');
$schreiben->invoke(null, $anna, $k, 'offen', [['von' => '', 'name' => 'Anna Beispiel', 'zeit' => 1700000000, 'text' => 'hat den Termin ' . $wann('+3 days 10:30') . ' vergeben', 'art' => 'tat']]);
Vorgaenge::einsammeln();
check(count($taten($k)) === 1 && Vorgaenge::ort($k) === 'erledigt', 'Abbruch nach dem Verlauf: einmal vermerkt und erledigt');
// Verschoben, aber der Stand fehlt noch
$l = $neu();
Vorgaenge::verschieben($l, 'erledigt');
$melden($l, ['termin' => 18]);
Vorgaenge::einsammeln();
check($eins($l)['stand']['erledigt']['name'] === 'Anna Beispiel' && $eins($l)['stand']['termin']['termin'] === 18, 'Abbruch nach dem Verschieben: Name und Termin kommen nach');
// Gescheitert: Die Standdatei bleibt vorgemerkt und kommt beim nächsten Mal dran
$n = $neu();
$melden($n, ['termin' => 19]);
chmod("$dir/daten/kienzlefon/vorgaenge", 0700);
rename("$dir/schluessel/telefon.key", "$dir/schluessel/weg");
$kaputt = $als('anna');
ini_set('error_log', "$dir/fehler.log");
Kalendertermin::einsammeln($kaputt);
ini_set('error_log', '');
rename("$dir/schluessel/weg", "$dir/schluessel/telefon.key");
Kalendertermin::einsammeln($als('anna'));
check(Vorgaenge::ort($n) === 'erledigt', 'nach einem Fehler nicht vergessen');

// ---- 9. Seiten: Route, Aktionen, Rechte ----
$seite = static function (string $uri, array $post = [], ?array $json = null, string $rechte = 'vorgaenge,patienten', string $login = 'anna', string $marke = '') use ($dir, $umgebung): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $post || $json !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_RECHTE' => $rechte, 'HTTP_X_PRAXISHERZ_CSRF' => $marke !== '' ? $marke : str_repeat('c', 32), 'HTTP_HOST' => 'praxisherz.example.org', 'PRAXISHERZ_RUECK' => '10'] + $umgebung($login);
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . '; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true)
        . '; $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . '); register_shutdown_function(function () { echo "\n#CODE=" . (http_response_code() ?: 200); }); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $env = ['PRAXISHERZ_TELEFON_KALENDER' => "$dir/kalender", 'PRAXISHERZ_TELEFON_PERSONAL' => "$dir/personal", 'PRAXISHERZ_TELEFON_TASKS' => "$dir/tasks", 'PRAXISHERZ_AUSTAUSCH' => "$dir/dokumente", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_PATIENTEN_MELDUNGEN' => "$dir/meldungen", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__), 'PATH' => '/usr/bin:/bin'];
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    fwrite($pipes[0], $json !== null ? (string)json_encode($json) : ''); fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]); proc_close($p);
    check($err === '', "$uri: PHP-Meldung: $err");
    return $out;
};
$s = $neu();
$mk = $kasten($s)['marke'];
foreach ([['ruecksprache', ''], ['vorgaenge', str_repeat('f', 32)]] as [$rechte, $marke]) check(str_contains($seite('/telefon/termin-uebergabe', [], ['id' => $s, 'marke' => $mk], $rechte, 'anna', $marke), '#CODE=403'), 'Übergabe nur mit Recht „Anliegen“ und eigener Marke');
check(glob("$dir/kalender/uebergabe/*.json") === [], 'dabei nichts abgelegt');
$o = json_decode(explode("\n#CODE", $seite('/telefon/termin-uebergabe', [], ['id' => $s, 'marke' => $mk]))[0], true);
check(array_keys($o) === ['code', 'kennung'] && $oeffnen($o['code'])['vorgang'] === $s, 'der Browser bekommt nur den Code');
$senden = static fn(string $aktion, string $id, array $mehr = [], string $login = 'anna'): string => $seite('/telefon/?bereich=neu&id=' . $id, ['aktion' => $aktion, 'praxisherz-csrf' => str_repeat('c', 32), 'id' => $id] + $mehr, null, 'vorgaenge,patienten', $login);
// Der Browser behauptet nur: Ohne Standdatei geschieht nichts
$o = $senden('vorgang-termin-vergeben', $s);
check(str_contains($o, 'Vom Kalender ist kein Termin da') && Vorgaenge::ort($s) === 'offen', 'geglaubt wird nur dem Kalender');
$melden($s, ['termin' => 20]);
$o = $senden('vorgang-termin-vergeben', $s);
check(str_contains($o, 'Termin ' . $wann('+3 days 10:30') . ' vergeben. SMS wird gleich verschickt. Erledigt: Max Mustermann, Termin') && str_contains($o, 'data-tf-termin-zurueck="20"') && Vorgaenge::ort($s) === 'erledigt', 'Meldung mit „Rückgängig“');
$o = $senden('vorgang-termin-vergeben', $s, [], 'carla');
check(!str_contains($o, 'data-tf-termin-zurueck'), '„Rückgängig“ nur für die Person, die vergeben hat');
$o = $senden('vorgang-termin-zurueck', $s);
check(str_contains($o, 'Nicht sicher, ob der Termin zurückgenommen ist') && Vorgaenge::ort($s) === 'erledigt', 'Rückgängig ohne den Kalender ändert nichts');
$melden($s, ['termin' => 20, 'stand' => 'zurueck', 'sms' => 'keine']);
$o = $senden('vorgang-termin-zurueck', $s);
check(str_contains($o, 'ist wieder frei') && str_contains($o, 'Das Anliegen ist wieder offen.') && Vorgaenge::ort($s) === 'offen', 'zurückgenommen');
$o = $senden('vorgang-termin', $m, ['fassung' => $f[1], 'stimmt' => $stimmt[1], 'tag' => '2030-01-01', 'uhr' => '03:00']);
$auftrag = glob("$dir/nachrichten/*.json");
check(count($auftrag) === 1, 'eine Nachricht: ' . strip_tags(implode(' ', preg_match_all('#<p class="error[^>]*>.*?</p>#s', $o, $x) ? $x[0] : [])));
$job = json_decode((string)file_get_contents($auftrag[0]), true);
check(Vorgaenge::ort($m) === 'erledigt' && str_contains(json_encode($job, JSON_UNESCAPED_UNICODE), '10:20 Uhr') && !preg_match('/2030-01-01|01\.01\.|03:00/', (string)json_encode($job)), 'E-Mail mit der Zeit aus dem Kalender, nicht aus dem Formular');
echo "Telefon: Termin am Anliegen bestanden\n";
