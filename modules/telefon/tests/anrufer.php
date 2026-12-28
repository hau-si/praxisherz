<?php
declare(strict_types=1);
// Modul telefon: Tagesliste der Anrufer, Rückrufliste „Hat aufgelegt“ (ein Eintrag je Person, erledigt sich selbst), Zusammenführen mit offenen Anliegen,
// Fenster des Agenten (nur Tagesanrufer und feste Einträge, nie Patientennummern). Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Anrufe, Anrufer, Ansicht, Verzeichnis, Vorgaenge, Wiedervorlage};

date_default_timezone_set('Europe/Berlin');
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException | RuntimeException) { return; } check(false, $msg); }

$dir = sys_get_temp_dir() . '/tf-anr-' . bin2hex(random_bytes(4));
foreach (['daten/anrufliste', 'schluessel', 'platz', 'tasks', 'homepage/anfragen', 'patienten'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks";
Vorgaenge::$austauschHomepage = "$dir/homepage";
Vorgaenge::$austauschDokumente = "$dir/keine";
Anrufe::$basisOrdner = "$dir/platz";
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
zentral("$dir/patienten", static function ($z) {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.01.1970', 'nummer' => '4711', 'tel' => ['0170 1234567', '030 1234567']], 'patient');
    $z::speichern(0, ['vorname' => 'Maria', 'nachname' => 'Muster', 'geburt' => '02.02.1980', 'nummer' => '4712', 'tel' => ['030 7654321']], 'patient');
    $z::speichern(0, ['vorname' => 'Lena', 'nachname' => 'Muster', 'geburt' => '03.03.2015', 'nummer' => '4713', 'tel' => ['030 7654321']], 'patient');
    $z::speichern(0, ['name' => 'Pflegeheim Beispiel', 'gruppe' => 'Pflegeheim', 'telefon' => '030 5550100'], 'fest');
});

$verschluesseln = static function (array $daten) use ($dir, $k): string {
    Vorgaenge::schluesselSicherstellen($k);
    $key = random_bytes(32); $iv = random_bytes(12);
    $ct = openssl_encrypt((string)json_encode($daten), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
    openssl_public_encrypt($key, $ek, (string)file_get_contents("$dir/daten/kienzlefon/telepraxis-public.pem"), OPENSSL_PKCS1_OAEP_PADDING);
    return (string)json_encode(['v' => 2, 'cipher' => 'AES-256-GCM'] + array_map('base64_encode', ['ek' => $ek, 'iv' => $iv, 'ct' => $ct, 'tag' => $tag]));
};
/** Anruf wie von lib/telefon-ereignisse */
$anruf = static function (string $art, string $nummer, int $zeit, int $dauer = 40, string $telefon = '') use ($dir, $verschluesseln): string {
    $id = bin2hex(random_bytes(8));
    file_put_contents("$dir/daten/anrufliste/$id.json.enc", $verschluesseln(['format' => 1, 'id' => $id, 'art' => $art, 'zeit' => $zeit, 'ende' => $zeit + $dauer, 'nummer' => $nummer, 'telefon' => $telefon]));
    return $id;
};
$homepage = static function (string $typ, array $payload, int $zeit) use ($dir, $verschluesseln): string {
    $id = date('Ymd_His', $zeit) . '_web-' . bin2hex(random_bytes(6));
    file_put_contents("$dir/homepage/anfragen/$id.json.enc", $verschluesseln(['typ' => $typ, 'received_at' => date('c', $zeit), 'payload' => $payload + ['quelle' => 'homepage', '_kienzlefon' => ['erstellt_am' => date('c', $zeit)]]]));
    return $id;
};
$offen = static fn(): array => Vorgaenge::liste($k, 'neu');
$auf = static fn(): array => array_values(array_filter($offen(), fn($v) => $v['typ'] === 'aufgelegt'));
$zahl = static fn(array $v): int => count($v['stand']['anrufe']['k'] ?? []);
// Dienstag, 22.12.2026, 9 Uhr; Mittwoch ist Praxistag, danach Heiligabend bis Sonntag zu
$t = (int)strtotime('2026-12-22 09:00:00');
$fenster = ['08:00-12:00', '14:00-18:00'];
$woche = ['mo' => $fenster, 'di' => $fenster, 'mi' => $fenster, 'do' => $fenster, 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []];
Wiedervorlage::$paket = ['format' => 1, 'woche' => ['sprech' => $woche, 'telefon' => $woche], 'ereignisse' => [['art' => 'urlaub', 'von' => '2026-12-24', 'bis' => '2026-12-27', 'stunden' => []]]];

check(Anrufer::einstellungen() === ['an' => true, 'zu' => false, 'mehrfach' => true], 'Vorgabe: nur mehrfache Anrufe');
Anrufer::einstellungenSpeichern(true, false, false);   // die Abläufe unten prüfen jeden einzelnen Anruf; der Schalter kommt am Schluss

// ---- Zeiten und Löschen
check(Anrufer::telefonzeit($t, Wiedervorlage::$paket) && !Anrufer::telefonzeit($t + 4 * 3600, Wiedervorlage::$paket) && !Anrufer::telefonzeit((int)strtotime('2026-12-24 09:00'), Wiedervorlage::$paket) && Anrufer::telefonzeit($t, null), 'Telefonzeiten');
$sonder = ['woche' => Wiedervorlage::$paket['woche'], 'ereignisse' => [['art' => 'sonder', 'von' => '2026-12-26', 'bis' => '2026-12-26', 'zeiten' => ['09:00-11:00']]]];
check(Anrufer::telefonzeit((int)strtotime('2026-12-26 10:00'), $sonder) && !Anrufer::telefonzeit((int)strtotime('2026-12-26 12:00'), $sonder), 'Sonderöffnung');
$mi = (int)strtotime('2026-12-23 11:00');
check(!Anrufer::abgelaufen($t, (int)strtotime('2026-12-23 19:59'), Wiedervorlage::$paket) && Anrufer::abgelaufen($t, (int)strtotime('2026-12-23 20:00'), Wiedervorlage::$paket)
    && !Anrufer::abgelaufen($mi, (int)strtotime('2026-12-27 21:00'), Wiedervorlage::$paket) && Anrufer::abgelaufen($mi, (int)strtotime('2026-12-28 20:00'), Wiedervorlage::$paket), 'weg am Abend des nächsten Praxistags, Urlaub zählt nicht');

// ---- Aufgelegt: ein Eintrag je Person, mehrfach weiter oben
$anruf('aufgelegt', '01701234567', $t);
$anruf('aufgelegt', '', $t + 5);
$anruf('aufgelegt', '0309999999', $t + 10);
Anrufer::lauf($k, $t + 45);
check($auf() === [] && count(Anrufer::liste($k)) === 3, 'erst abwarten, ob noch eine Aufnahme kommt: in der Liste, aber noch kein Anliegen');
Anrufer::lauf($k, $t + 70);
check(count($auf()) === 2 && glob("$dir/daten/anrufliste/*") === [], 'zwei Einträge, unterdrückte Nummer nur in der Tagesliste: ' . count($auf()));
check(!str_contains((string)file_get_contents("$dir/daten/anrufliste.enc"), '1234567') && (fileperms("$dir/daten/anrufliste.enc") & 0777) === 0600, 'Tagesliste verschlüsselt');
check($auf()[0]['daten']['telefon'] === '01701234567' && $zahl($auf()[0]) === 1 && Vorgaenge::bearbeitung($auf()[0]) === [], 'ältester zuerst, nichts unter „Bearbeitung“');
$doppelt = $anruf('aufgelegt', '0309999999', $t + 300);
Anrufer::lauf($k, $t + 400);
Anrufer::lauf($k, $t + 401);
check(count($auf()) === 2 && $auf()[0]['daten']['telefon'] === '0309999999' && $zahl($auf()[0]) === 2, 'zweimal angerufen: ein Eintrag, weiter oben');
// gleiche Datei noch einmal (zwei Dienste zugleich): zählt nicht doppelt
file_put_contents("$dir/daten/anrufliste/$doppelt.json.enc", $verschluesseln(['format' => 1, 'id' => $doppelt, 'art' => 'aufgelegt', 'zeit' => $t + 300, 'ende' => $t + 340, 'nummer' => '0309999999', 'telefon' => '']));
Anrufer::lauf($k, $t + 420);
check($zahl($auf()[0]) === 2, 'nichts doppelt');
// Derselbe Patient ruft mit seiner anderen Nummer an
$anruf('besetzt', '+49301234567', $t + 500, 1);
Anrufer::lauf($k, $t + 600);
check(count($auf()) === 2 && array_sum(array_map($zahl, $auf())) === 4, 'zweite Nummer desselben Patienten: selber Eintrag, besetzt zählt auch nach einer Sekunde');

// ---- Gespräch kommt zustande: erledigt sich selbst, ohne Tat
$anruf('angenommen', '01701234567', $t + 700, 10, '201');
Anrufer::lauf($k, $t + 712);
check(count($auf()) === 1, 'durchgekommen: erledigt');
$e = Vorgaenge::liste($k, 'erledigt')[0];
check($e['stand']['selbst']['art'] === 'angenommen' && $e['stand']['erledigt'] === null && Vorgaenge::bearbeitung($e) === [] && ($e['kommentare'] ?? []) === [], 'im Stand vermerkt, nie als Tat einer Person');
$html = Ansicht::start([$e], 'erledigt', ['erledigt' => 1], $e, ['csrf' => 'tok', 'ich' => 'anna'], null, null);
check(str_contains($html, 'Hat sich erledigt:') && str_contains($html, 'kam beim nächsten Anruf durch'), 'Anzeige');
$anruf('erreicht', '0309999999', $t + 800);
Anrufer::lauf($k, $t + 860);
check($auf() === [] && !in_array('erreicht', array_column(Anrufer::liste($k), 'art'), true), 'Rückruf der Praxis erledigt den Eintrag und steht nicht in der Liste');
// danach wieder aufgelegt: neuer Eintrag
$anruf('aufgelegt', '0309999999', $t + 900);
Anrufer::lauf($k, $t + 1000);
check(count($auf()) === 1 && $zahl($auf()[0]) === 1, 'neuer Eintrag nach einem Gespräch');
Vorgaenge::erledigen($k, $auf()[0]['id']);

// ---- Sehr kurz aufgelegt: erst beim zweiten Mal
$anruf('aufgelegt', '0308888888', $t + 1100, 3);
Anrufer::lauf($k, $t + 1200);
check($auf() === [] && count(Anrufer::liste($k)) === 8, 'einmal kurz: nur Tagesliste ' . count(Anrufer::liste($k)));
$anruf('aufgelegt', '0308888888', $t + 1300, 2);
Anrufer::lauf($k, $t + 1400);
check(count($auf()) === 1 && $zahl($auf()[0]) === 2, 'zweimal kurz: beide zählen');
Vorgaenge::erledigen($k, $auf()[0]['id']);

// ---- Außerhalb der Telefonzeiten und Haken
$spaet = (int)strtotime('2026-12-22 19:00');
$anruf('aufgelegt', '0307777777', $spaet);
Anrufer::lauf($k, $spaet + 100);
check($auf() === [], 'abends: nur Tagesliste');
Anrufer::einstellungenSpeichern(true, true, false);
$anruf('aufgelegt', '0307777777', $spaet + 200);
Anrufer::lauf($k, $spaet + 300);
check(count($auf()) === 1, 'mit Haken auch abends');
Vorgaenge::erledigen($k, $auf()[0]['id']);
Anrufer::einstellungenSpeichern(false, false, false);
$anruf('aufgelegt', '0306666666', $t + 1500);
Anrufer::lauf($k, $t + 1600);
check($auf() === [], 'Haken aus: keine Anliegen');
Anrufer::einstellungenSpeichern(true, false, false);

// ---- Band: Aufnahme mit Inhalt, leere Aufnahme
$spool = static function (string $stand, int $zeit, string $nummer, string $status) use ($dir): string {
    $id = date('Ymd_His', $zeit) . '_123456';
    mkdir("$dir/daten/kienzlefon/spool/$stand/$id/audio", 0700, true);
    file_put_contents("$dir/daten/kienzlefon/spool/$stand/$id/call.json", json_encode(['typ' => 'sonstiges', 'id' => $nummer, 'telefon' => $nummer, '_kienzlefon' => ['audio' => [['datei' => 'a.wav', 'status' => $status]]]]));
    return $id;
};
$bid = $spool('queue', $t + 2010, '0305555555', 'recorded');
$anruf('aufgelegt', '0305555555', $t + 2000);
Anrufer::lauf($k, $t + 2100);
$liste = Anrufer::liste($k);
check($liste[1]['nummer'] === '0305555555' || in_array('band', array_column($liste, 'art'), true), 'wartet auf Umwandlung: auf Band');
mkdir("$dir/daten/kienzlefon/spool/ready");
rename("$dir/daten/kienzlefon/spool/queue/$bid", "$dir/daten/kienzlefon/spool/ready/$bid");
mkdir("$dir/daten/kienzlefon/vorgaenge/text", 0700);         // dorthin schreibt der Worker
file_put_contents("$dir/daten/kienzlefon/vorgaenge/text/$bid.json.enc", $verschluesseln(['typ' => 'sonstiges', 'received_at' => date('c', $t + 2010), 'payload' => ['telefon' => '0305555555', 'anliegen' => 'Bitte um Rückruf', '_kienzlefon' => ['erstellt_am' => date('c', $t + 2010)]]]));
Anrufer::lauf($k, $t + 2160);
$b = array_values(array_filter(Anrufer::liste($k), fn($x) => $x['nummer'] === '0305555555'))[0];
check($b['art'] === 'band' && $b['vorgang'] === $bid && $auf() === [], 'auf Band gesprochen: das Anliegen vom Band genügt');
// ruft danach noch zweimal an und legt auf: Vermerk am Anliegen, kein zweiter Eintrag
$anruf('aufgelegt', '0305555555', $t + 2300);
$anruf('aufgelegt', '0305555555', $t + 2400);
Anrufer::lauf($k, $t + 2500);
$v = Vorgaenge::eins($k, $bid);
check($auf() === [] && $zahl($v) === 2 && Vorgaenge::vergeblich($v) === 2 && $offen()[0]['id'] === $bid && str_starts_with(Anrufer::zaehlText($v['stand'], false), 'hat zusätzlich 2-mal angerufen, zuletzt '), 'Vermerk am offenen Anliegen');
$anruf('angenommen', '0305555555', $t + 2600, 10, '201');
Anrufer::lauf($k, $t + 2620);
$v = Vorgaenge::eins($k, $bid);
check($v['ort'] === 'offen' && $v['stand']['anrufe']['gespraech'] === $t + 2600 && Vorgaenge::vergeblich($v) === 0, 'nach dem Gespräch bleibt das Anliegen offen, steht aber nicht mehr oben');
Vorgaenge::erledigen($k, $bid);
$lid = $spool('ready', $t + 2710, '0304444444', 'empty');
$anruf('aufgelegt', '0304444444', $t + 2700);
Anrufer::lauf($k, $t + 2800);
check(count($auf()) === 1 && $auf()[0]['stand']['anrufe']['leer'], 'leere Aufnahme: „Hat aufgelegt“');
Vorgaenge::erledigen($k, $auf()[0]['id']);

// ---- Zusammenführen: Homepage-Anfrage zuerst, dann Anruf – und umgekehrt
$h1 = $homepage('rezeptbestellung', ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-01-01', 'telefon' => '0151 0000000', 'medikamente' => 'Beispielmittel'], $t + 3000);
$anruf('aufgelegt', '01701234567', $t + 3100);
Anrufer::lauf($k, $t + 3200);
check($auf() === [] && $zahl(Vorgaenge::eins($k, $h1)) === 1, 'eindeutiger Patient, andere Nummer: Vermerk an der Homepage-Anfrage');
Vorgaenge::erledigen($k, $h1);
$anruf('aufgelegt', '01701234567', $t + 3300);
Anrufer::lauf($k, $t + 3400);
$a = $auf()[0]['id'];
Vorgaenge::kommentieren($k, $a, 'Rufe gleich zurück');
$h2 = $homepage('ueb_req', ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-01-01', 'telefon' => '01701234567', 'fachrichtung' => 'Kardiologie'], $t + 3500);
Anrufer::lauf($k, $t + 3600);
$v = Vorgaenge::eins($k, $h2);
check($auf() === [] && $zahl($v) === 1 && Vorgaenge::ort($a) === 'papierkorb' && Vorgaenge::stand($a)['selbst']['ziel'] === $h2, 'Anfrage kommt später: Anruf wandert dorthin');
check(array_column(Vorgaenge::bearbeitung($v), 'text') === ['Rufe gleich zurück'], 'Kommentar geht mit, das Zusammenlegen selbst ist keine Tat');
Vorgaenge::erledigen($k, $h2);

// ---- Nicht eindeutig: Familie, Pflegeheim, Mutter für das Kind – nur Hinweis
$h3 = $homepage('rezeptbestellung', ['vorname' => 'Lena', 'nachname' => 'Muster', 'geburtsdatum' => '2015-03-03', 'telefon' => '0307654321', 'medikamente' => 'Beispielsaft'], $t + 4000);
$anruf('aufgelegt', '0307654321', $t + 4100);
$anruf('aufgelegt', '0305550100', $t + 4110);
Anrufer::lauf($k, $t + 4200);
check(count($auf()) === 2 && $zahl(Vorgaenge::eins($k, $h3)) === 0, 'gemeinsame Nummer und Pflegeheim: eigene Einträge');
$fam = array_values(array_filter($auf(), fn($v) => $v['daten']['telefon'] === '0307654321'))[0];
$heim = array_values(array_filter($auf(), fn($v) => $v['daten']['telefon'] === '0305550100'))[0];
check(array_column(Anrufer::vielleicht($k, $fam), 'id') === [$h3] && array_column(Anrufer::vielleicht($k, Vorgaenge::eins($k, $h3)), 'id') === [$fam['id']] && Anrufer::vielleicht($k, $heim) === [], 'Hinweis in beide Richtungen');
$html = Ansicht::start([$fam], 'neu', ['neu' => 1], $fam, ['csrf' => 'tok', 'ich' => 'anna', 'waehlen' => true, 'vielleicht' => Anrufer::vielleicht($k, $fam)], null, null);
check(str_contains($html, 'Vielleicht gleiches Anliegen') && str_contains($html, 'vorgang-zusammen') && str_contains($html, 'Zurückrufen') && str_contains($html, 'Hat aufgelegt'), 'Hinweis mit Knopf');
wirft(fn() => Vorgaenge::zusammenlegen($h3, $fam['id'], $k), 'nur „Hat aufgelegt“ in ein anderes');
wirft(fn() => Vorgaenge::zusammenlegen($heim['id'], $fam['id'], $k), 'nicht zwei „Hat aufgelegt“');
Vorgaenge::zusammenlegen($fam['id'], $h3, $k);
$v = Vorgaenge::eins($k, $h3);
check($zahl($v) === 1 && array_column(Vorgaenge::bearbeitung($v), 'text') === ['hat den Anruf („Hat aufgelegt“) hier dazugelegt'], 'von Hand zusammengelegt: das ist eine Tat');
// zurückgeholt: bleibt getrennt
Vorgaenge::verschieben($fam['id'], 'offen');
Vorgaenge::patientWaehlen($k, $fam['id'], '4713');
Anrufer::lauf($k, $t + 4300);
check(Vorgaenge::ort($fam['id']) === 'offen', 'aus dem Papierkorb geholt: nicht noch einmal von selbst zusammengelegt');
check(Vorgaenge::hinweise('/telefon', 'anna')[0]['titel'] === '2 Anrufer haben aufgelegt' && empty(Vorgaenge::hinweise('/telefon', 'anna')[0]['ton']), 'Hinweis der Basis: eigene Zeile, ohne Ton');

// ---- Wiedervorlage und Rückfragen: nichts verschwindet von selbst
$h4 = $homepage('rezeptbestellung', ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-01-01', 'telefon' => '01701234567', 'medikamente' => 'Beispielmittel'], $t + 5000);
Vorgaenge::einsammeln();
$wv = ['tag' => '2099-01-15', 'fuer' => '', 'fuer_name' => '', 'von' => 'anna', 'von_name' => 'Anna', 'seit' => $t + 5050];
Vorgaenge::wiedervorlageSetzen($h4, $wv);
$bei = static fn(string $id, string $bereich): bool => in_array($id, array_column(Vorgaenge::liste($k, $bereich), 'id'), true);
check($bei($h4, 'spaeter') && !$bei($h4, 'neu'), 'liegt auf Wiedervorlage');
$anruf('aufgelegt', '01701234567', $t + 5100);
Anrufer::lauf($k, $t + 5200);
check($bei($h4, 'neu') && !$bei($h4, 'spaeter') && $zahl(Vorgaenge::eins($k, $h4)) === 1 && in_array('neu', array_column(Vorgaenge::hinweise('/telefon', 'anna'), 'marke'), true), 'vergeblicher Anruf holt es aus „Später“ zurück');
Vorgaenge::wiedervorlageSetzen($h4, ['seit' => $t + 5300] + $wv);
check($bei($h4, 'spaeter'), 'neue Wiedervorlage legt es wieder zurück');
Vorgaenge::wiedervorlageSetzen($h4, $wv);
$anruf('angenommen', '01701234567', $t + 5400, 60, '201');
Anrufer::lauf($k, $t + 5470);
check($bei($h4, 'spaeter') && Vorgaenge::stand($h4)['wv'] !== null, 'nach einem Gespräch wieder unter „Später“');
Vorgaenge::erledigen($k, $h4);
$arzt = [['login' => 'arzt', 'name' => 'Dr. med. Erika Beispiel', 'rechte' => ['ruecksprache']]];
$anruf('aufgelegt', '01701234567', $t + 5500);
Anrufer::lauf($k, $t + 5600);
$a = array_values(array_filter($auf(), fn($v) => $v['daten']['telefon'] === '01701234567'))[0]['id'];
Vorgaenge::ruecksprache($k, $a, 'arzt', $arzt, 'Soll ich einen Termin geben?');
$h5 = $homepage('rezeptbestellung', ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-01-01', 'telefon' => '01701234567', 'medikamente' => 'Beispielmittel'], $t + 5700);
Anrufer::lauf($k, $t + 5800);
check(Vorgaenge::ort($a) === 'offen' && Vorgaenge::meine('arzt')['ruecksprache'] === 1 && array_column(Anrufer::vielleicht($k, Vorgaenge::eins($k, $a)), 'id') === [$h5], 'Frage beim Arzt: nicht von selbst zusammengelegt, nur der Hinweis');
$anruf('angenommen', '01701234567', $t + 5900, 60, '201');
Anrufer::lauf($k, $t + 5970);
check(Vorgaenge::ort($a) === 'offen' && Vorgaenge::meine('arzt')['ruecksprache'] === 1 && Vorgaenge::stand($a)['anrufe']['gespraech'] === $t + 5900, 'Gespräch: die Frage bleibt beim Arzt, „Danach gesprochen“ steht dabei');
Vorgaenge::zusammenlegen($a, $h5, $k);
check(Vorgaenge::meine('arzt')['ruecksprache'] === 1 && Vorgaenge::stand($h5)['status'] === 'ruecksprache' && Vorgaenge::stand($h5)['rs']['von'] === $k->benutzer(), 'von Hand zusammengelegt: die Frage geht mit');
Vorgaenge::erledigen($k, $h5);

// ---- Rückruf der Praxis, während die Aufnahme noch umgewandelt wird und sich als leer herausstellt
$lid = $spool('queue', $t + 6010, '0303333333', 'empty');
$anruf('aufgelegt', '0303333333', $t + 6000);
Anrufer::lauf($k, $t + 6100);
$anruf('erreicht', '0303333333', $t + 6200, 60);
Anrufer::lauf($k, $t + 6300);
check(!in_array('erreicht', array_column(Anrufer::liste($k), 'art'), true), 'Rückrufe stehen nie in der Liste');
rename("$dir/daten/kienzlefon/spool/queue/$lid", "$dir/daten/kienzlefon/spool/ready/$lid");
Anrufer::lauf($k, $t + 6400);
check(array_filter($auf(), fn($v) => $v['daten']['telefon'] === '0303333333') === [], 'schon gesprochen: kein „Hat aufgelegt“ mehr');

// ---- Anzeige „Hat aufgelegt“: Nummer einmal, Zeile erst ab zwei Anrufen
$zeig = static fn(array $st, array $c = []): string => Ansicht::start([$x = ['stand' => $st + $heim['stand']] + $heim], 'neu', ['neu' => 1], $x, $c + ['csrf' => 'tok', 'ich' => 'anna', 'waehlen' => true], null, null);
$html = $zeig(['anrufe' => ['k' => ['a' => time() - 60], 'leer' => false, 'gespraech' => 0]]);
$kopf = substr($html, (int)strpos($html, 'tf-anl-kopf'), 900);
check(substr_count(substr($kopf, 0, (int)strpos($kopf, '</header>')), '0305550100') === 1 && !str_contains($html, 'tf-anruf-zeile'), 'ein Anruf: Nummer und Uhrzeit nur im Kopf');
$html = $zeig(['anrufe' => ['k' => ['a' => time() - 90, 'b' => time() - 60], 'leer' => false, 'gespraech' => 0]], ['namen' => [$heim['id'] => 'Pflegeheim Beispiel'], 'akte' => []]);
check(str_contains($html, '2-mal angerufen, zuletzt ') && str_contains($html, 'Davor: ') && !str_contains($html, 'In die Akte schreiben'), 'zwei Anrufe; fester Eintrag ohne Akteneintrag');

// ---- Fenster des Agenten
file_put_contents("$dir/platz/pc-telefon.json", json_encode(['format' => 1, 'telefone' => ['pc1' => '201', 'pc3' => '202'], 'ohne_anrufer' => ['pc3']]));
$cfg = ['nebenstellen' => [['nummer' => '201', 'name' => 'Empfang 1'], ['nummer' => '202', 'name' => 'Arzt']]];
$f = Anrufer::fuerPc($k, $cfg, 'pc1', $t + 4400);
$roh = (string)json_encode($f, JSON_UNESCAPED_UNICODE);
check($f['an'] && $f['telefon']['name'] === 'Empfang 1' && count($f['anrufer']) === count(Anrufer::liste($k)) && !preg_match('/"47\d\d"/', $roh), 'Anrufer ohne Patientennummern');
$familie = array_values(array_filter($f['anrufer'], fn($x) => count($x['akten']) === 2))[0];
check($familie['name'] === '0307654321' && $familie['akten'] === ['Muster, Lena, 03.03.2015', 'Muster, Maria, 02.02.1980'], 'zwei Patienten: erst wählen ' . json_encode($familie['akten']));
$einer = array_values(array_filter($f['anrufer'], fn($x) => count($x['akten']) === 1))[0];
check($einer['akten'] === ['Mustermann, Max'], 'nur ein Patient: kein Geburtsdatum an den PC ' . json_encode($einer['akten']));
check(!Anrufer::fuerPc($k, $cfg, 'pc3')['an'] && Anrufer::fuerPc($k, $cfg, 'pc3')['anrufer'] === [] && Anrufer::fuerPc($k, $cfg, 'fremd')['anrufer'] === [], 'abgeschaltet oder ohne Telefon: keine Namen');
check(Anrufer::fuerPc($k, $cfg, 'pc3')['telefon'] === ['nummer' => '202', 'name' => 'Arzt', 'schlange' => ''] && Anrufer::fuerPc($k, $cfg, 'fremd')['telefon'] === null, 'ohne Anruferliste bleibt das Telefon (Schalter der Warteschlange)');
// Schalter der Warteschlange: das Telefon dieses PCs, wie die Taste am Telefon
$gesendet = [];
$amiAlt = Anrufe::$ami;
$pause = '0';
Anrufe::$ami = function (string $name, array $felder) use (&$gesendet, &$pause): array {
    $gesendet[] = [$name, $felder];
    if ($name === 'QueueStatus') return [['response' => 'Success'], ['event' => 'QueueMember', 'queue' => 'praxis', 'name' => 'PJSIP/201', 'location' => 'PJSIP/201', 'stateinterface' => 'PJSIP/201', 'paused' => $pause, 'status' => '1']];
    if ($name === 'QueuePause') $pause = $felder['Paused'] === 'true' ? '1' : '0';
    return [['response' => 'Success']];
};
check(Anrufe::schlangeAmPc('pc1', false) === ['ok' => true] && $pause === '1' && in_array(['QueuePause', ['Interface' => 'PJSIP/201', 'Paused' => 'true', 'Reason' => 'Praxisherz']], $gesendet, true), 'PC: abmelden ' . json_encode($gesendet));
check(Anrufe::schlangeAmPc('pc1', true)['ok'] && $pause === '0', 'PC: wieder anmelden');
foreach ([['fremd', true, 'kein Telefon'], ['', false, 'kein Telefon'], ['pc1', 'ja', 'Ungültige'], ['pc1', null, 'Ungültige']] as [$pc, $an, $soll]) {
    $n = count($gesendet);
    try { Anrufe::schlangeAmPc($pc, $an); $m = ''; } catch (InvalidArgumentException $e) { $m = $e->getMessage(); }
    check(str_contains($m, $soll) && count($gesendet) === $n, "Warteschlange abgelehnt: $pc");
}
// Telefon nicht angemeldet: am Tischtelefon „nicht verbunden“, ist der Rechner selbst das Telefon, fehlt nur das offene Telefonfenster
file_put_contents(Anlage::$data . '/anrufe-zwischen', $k->verschluesseln((string)json_encode(['laeuft' => true, 'telefone' => [['nummer' => '201', 'art' => 'aus', 'schlange' => 'an']], 'warteschlange' => []]), 'anrufe-stand'));
check(Anrufer::fuerPc($k, $cfg, 'pc1', $t + 4400)['telefon']['schlange'] === 'getrennt', 'Tischtelefon nicht angemeldet');
$alsPc = $cfg;
foreach ($alsPc['nebenstellen'] as &$n) if ((string)$n['nummer'] === '201') $n['pc'] = 'pc1';
unset($n);
check(Anrufer::fuerPc($k, $alsPc, 'pc1', $t + 4400)['telefon'] === ['name' => 'Telefonfenster ist nicht geöffnet', 'schlange' => '', 'nummer' => '201'], 'Rechner ist das Telefon: Fenster zu');
Anrufe::standVergessen();
Anrufe::$ami = $amiAlt;
Anrufer::akte($k, 'pc1', $familie['id'], 1);
$d = json_decode((string)file_get_contents(glob("$dir/platz/akte-*.json")[0]), true);
check(['format' => 1, 'art' => 'akte', 'platz' => 'pc1', 'nummer' => '4712'] === array_diff_key($d, ['zeit' => 1]), 'Auftrag an die Basis');
wirft(fn() => Anrufer::akte($k, 'pc3', $familie['id'], 0), 'abgeschalteter PC');
wirft(fn() => Anrufer::akte($k, 'pc1', str_repeat('0', 16), 0), 'unbekannter Eintrag');
wirft(fn() => Anrufer::akte($k, 'pc1', $familie['id'], 5), 'unbekannter Patient');

// ---- „In T2med öffnen“ und „In Praxisherz öffnen“
$pw = static fn(int $nr): string => $familie['patienten'][$nr]['pruef'];
check(preg_match('/^[0-9a-f]{16}$/D', $einer['patienten'][0]['pruef']) === 1 && array_diff_key($einer['patienten'][0], ['pruef' => 1]) === ['name' => 'Mustermann, Max', 't2med' => true] && array_column($familie['patienten'], 'name') === $familie['akten'], 'Patienten an gleicher Stelle wie die Akten');
$pflege = array_values(array_filter($f['anrufer'], fn($x) => $x['name'] === 'Pflegeheim Beispiel'))[0];
check($pflege['patienten'] === [], 'fester Eintrag: keine Knöpfe');
$ridVon = static fn(string $nr): int => (int)Verzeichnis::nachPatientennummer($nr)['rid'];
$person = static fn(array $rechte, bool $verzeichnis): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'bea', 'PRAXISHERZ_NAME' => 'Bea', 'PRAXISHERZ_CSRF' => str_repeat('d', 32),
    'PRAXISHERZ_RECHTE' => implode(',', $rechte), 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['basis' => $verzeichnis ? ['patienten'] : []]))], "$dir/verbindungen", "$dir/schluessel");
$code = static function (array $r): string { check(preg_match('#^https://praxis\.example\.org/telefon/anrufer/oeffnen/([0-9a-f]{32})$#D', $r['url'], $m) === 1, 'Link ohne Angaben: ' . $r['url']); return $m[1]; };
$host = 'praxis.example.org';
foreach (Vorgaenge::offene($k) as $v) Vorgaenge::verschieben($v['id'], 'erledigt');
$c = $code(Anrufer::oeffnen($k, 'pc1', $familie['id'], 1, $pw(1), $host));
$datei = glob("$dir/daten/oeffnen/*.json");
check(count($datei) === 1 && !str_contains(basename($datei[0]), $c) && !str_contains((string)file_get_contents($datei[0]), 'rid') && (fileperms($datei[0]) & 0777) === 0600, 'verschlüsselt abgelegt');
$beide = $person(['vorgaenge'], true);
check(Anrufer::oeffnenZiel($beide, $c) === ['ziel' => '/verwaltung/patienten?id=' . $ridVon('4712') . '&ansicht=uebersicht', 'meldung' => ''], 'ohne offenes Anliegen: Seite im Verzeichnis, zweiter Name');
$z = Anrufer::oeffnenZiel($person(['vorgaenge'], false), $c);
check($z['ziel'] === '' && str_contains($z['meldung'], 'fehlt Ihnen das Recht „Verzeichnis“') && !str_contains($z['meldung'], 'Maria'), 'ohne Recht: Meldung ohne Namen');
$homepage('rezept', ['vorname' => 'Maria', 'nachname' => 'Muster', 'geburtsdatum' => '02.02.1980', 'telefon' => '030 7654321', 'medikamente' => 'Beispiel 10 mg'], $t + 4500);
Vorgaenge::einsammeln();
$anl = Vorgaenge::offene($k);
check(count($anl) === 1 && Anrufer::oeffnenZiel($beide, $c)['ziel'] === '/verwaltung/patienten?id=' . $ridVon('4712') . '&ansicht=uebersicht'
    && Anrufer::oeffnenZiel($person(['vorgaenge'], false), $c)['ziel'] === '/telefon/?id=' . $anl[0]['id'], 'immer die Übersicht; ohne Recht auf das Verzeichnis das offene Anliegen');
check(Anrufer::oeffnenZiel($person(['anrufe'], true), $c)['ziel'] === '/verwaltung/patienten?id=' . $ridVon('4712') . '&ansicht=uebersicht', 'ohne Recht auf Anliegen: Verzeichnis');
check(Anrufer::oeffnenZiel($beide, $code(Anrufer::oeffnen($k, 'pc1', $familie['id'], 0, $pw(0), $host)))['ziel'] === '/verwaltung/patienten?id=' . $ridVon('4713') . '&ansicht=uebersicht', 'gleiche Nummer, anderer Patient: nicht das fremde Anliegen');
foreach (['', 'x', str_repeat('0', 32), '../' . $c] as $x) check(Anrufer::oeffnenZiel($beide, $x)['ziel'] === '' && str_contains(Anrufer::oeffnenZiel($beide, $x)['meldung'], 'gilt nicht mehr'), 'falscher Code');
check(Anrufer::oeffnenZiel($beide, $c, time() + 601)['ziel'] === '', 'abgelaufen');
Anrufer::oeffnen($k, 'pc1', $familie['id'], 0, $pw(0), $host, time() + 700);
check(count(glob("$dir/daten/oeffnen/*.json")) === 1, 'Abgelaufenes wird gelöscht');
wirft(fn() => Anrufer::oeffnen($k, 'pc3', $familie['id'], 0, $pw(0), $host), 'abgeschalteter PC');
wirft(fn() => Anrufer::oeffnen($k, 'fremd', $familie['id'], 0, $pw(0), $host), 'PC ohne Telefon');
wirft(fn() => Anrufer::oeffnen($k, 'pc1', $familie['id'], 0, '', $host), 'aus der Liste nur mit Prüfwert');
wirft(fn() => Anrufer::oeffnen($k, 'pc1', $einer['id'], 0, $pw(0), $host), 'Prüfwert eines anderen Eintrags');
wirft(fn() => Anrufer::oeffnen($k, 'pc1', $pflege['id'], 0, $pw(0), $host), 'fester Eintrag');
wirft(fn() => Anrufer::oeffnen($k, 'pc1', $familie['id'], 0, $pw(0), 'böse/host'), 'falscher Servername');
// Fenster „Anruf“: Kennung des klingelnden Anrufs, nur an diesem PC und nur, solange er läuft
$ring = ['format' => 1, 'art' => 'anruf', 'kennung' => 'a1b2c3d4e5f60718', 'zeit' => time(), 'bis' => time() + 900, 'nummer' => '01701234567', 'patienten' => [['rid' => $ridVon('4711'), 'nummer' => '4711', 'name' => 'Mustermann, Max', 'geburtsdatum' => '']], 'oeffnen' => true];
file_put_contents("$dir/platz/pc1.json", json_encode($ring));
check(Anrufer::oeffnenZiel($beide, $code(Anrufer::oeffnen($k, 'pc1', 'a1b2c3d4e5f60718', 0, '', $host)))['ziel'] === '/verwaltung/patienten?id=' . $ridVon('4711') . '&ansicht=uebersicht', 'Anruf klingelt');
wirft(fn() => Anrufer::oeffnen($k, 'pc3', 'a1b2c3d4e5f60718', 0, '', $host), 'klingelt an einem anderen PC');
file_put_contents("$dir/platz/pc1.json", json_encode(['kennung' => 'ffffc3d4e5f60718', 'vorher' => 'a1b2c3d4e5f60718', 'zeile' => 'Wartet: Beispiel, Jonas'] + $ring));
check(Anrufer::oeffnen($k, 'pc1', 'a1b2c3d4e5f60718', 0, '', $host) !== null, 'Zeile kam gerade dazu: der Klick mit der bisherigen Kennung gilt');
file_put_contents("$dir/platz/pc1.json", json_encode($ring));
wirft(fn() => Anrufer::oeffnen($k, 'pc1', 'a1b2c3d4e5f60718', 1, '', $host), 'zweiter Name fehlt');
file_put_contents("$dir/platz/pc1.json", json_encode(['bis' => time() - 1] + $ring));
wirft(fn() => Anrufer::oeffnen($k, 'pc1', 'a1b2c3d4e5f60718', 0, '', $host), 'Anruf vorbei');
unlink("$dir/platz/pc1.json");
Vorgaenge::verschieben($anl[0]['id'], 'erledigt');
// Das Verzeichnis ändert sich zwischen Anzeige und Klick: Es öffnet sich der angezeigte Patient, nicht wer jetzt an dieser Stelle steht
$neueRid = 0;
zentral("$dir/patienten", static function ($z) use (&$neueRid) { $neueRid = $z::speichern(0, ['vorname' => 'Anton', 'nachname' => 'Muster', 'geburt' => '04.04.2020', 'nummer' => '4714', 'tel' => ['030 7654321']], 'patient'); });
check($familie['patienten'][0]['name'] === 'Muster, Lena, 03.03.2015' && Anrufer::wer('0307654321')['patienten'][0]['vorname'] === 'Anton', 'Anton steht jetzt vorn');
check(Anrufer::oeffnenZiel($beide, $code(Anrufer::oeffnen($k, 'pc1', $familie['id'], 0, $pw(0), $host)))['ziel'] === '/verwaltung/patienten?id=' . $ridVon('4713') . '&ansicht=uebersicht', 'Praxisherz: weiter Lena');
foreach (glob("$dir/platz/akte-*.json") as $x) unlink($x);
Anrufer::akte($k, 'pc1', $familie['id'], 0, $pw(0));
check(json_decode((string)file_get_contents(glob("$dir/platz/akte-*.json")[0]), true)['nummer'] === '4713', 'T2med: weiter Lena');
foreach (glob("$dir/platz/akte-*.json") as $x) unlink($x);
$lena = $ridVon('4713');
zentral("$dir/patienten", static function ($z) use ($lena) { $z::speichern($lena, ['vorname' => 'Lena', 'nachname' => 'Muster', 'geburt' => '03.03.2015', 'nummer' => '4713', 'tel' => ['030 1111111']], 'patient'); });
wirft(fn() => Anrufer::akte($k, 'pc1', $familie['id'], 0, $pw(0)), 'Patient gehört nicht mehr zu dieser Nummer: ablehnen');
wirft(fn() => Anrufer::oeffnen($k, 'pc1', $familie['id'], 0, $pw(0), $host), 'ebenso in Praxisherz');
check((glob("$dir/platz/akte-*.json") ?: []) === [], 'kein Auftrag');
$s = fn(string $q, string $pc = 'pc1') => array_column(Anrufe::pcSuche(['q' => $q, 'arbeitsplatz' => $pc], null, $k)['treffer'], 'name');
check($s('muster max') === ['Mustermann, Max', 'Mustermann, Max'] && $s('pflege') === ['Pflegeheim Beispiel'] && $s('muster maria') === [] && $s('muster', 'pc3') === [], 'Suche am PC: Anrufer des Tages und feste Einträge, sonst niemand: ' . json_encode([$s('muster max'), $s('pflege'), $s('muster maria')]));

// ---- Seite „Anrufe“ und Löschen
Ansicht::$patienten = true;
$html = Ansicht::anruferListe(Anrufer::liste($k), 'tok', true);
check(str_contains($html, 'Mustermann, Max') && str_contains($html, 'data-akte="4711"') && str_contains($html, 'Nummer unterdrückt') && str_contains($html, 'hat aufgelegt') && str_contains($html, 'Pflegeheim Beispiel'), 'Tagesliste');
check(substr_count(explode('<details class="how"', $html)[0], '<time>') === 3 && str_contains($html, 'Alle ' . count(Anrufer::liste($k)) . ' anzeigen'), 'nur die drei neuesten, der Rest auf Klick');
Ansicht::$patienten = false;
check(!str_contains(Ansicht::anruferListe(Anrufer::liste($k), 'tok', false), 'Mustermann'), 'ohne Recht keine Namen');
Anrufer::lauf($k, (int)strtotime('2026-12-23 20:01'));
check(Anrufer::liste($k) === [], 'am Abend des nächsten Praxistags leer');

// ---- Rückrufliste: am Tagesende leer (Wunsch des Nutzers 22.12.2026)
$p = Wiedervorlage::$paket;
$um = static fn(string $s): int => (int)strtotime($s);
check(Anrufer::tagesende($um('2026-12-22 09:00'), $p) === $um('2026-12-23') && Anrufer::tagesende($um('2026-12-22 07:00'), $p) === $um('2026-12-23')
    && Anrufer::tagesende($um('2026-12-22 13:00'), $p) === $um('2026-12-23') && Anrufer::tagesende($um('2026-12-22 23:00'), null) === $um('2026-12-23'), 'weg um Mitternacht');
check(Anrufer::tagesende($um('2026-12-22 19:00'), $p) === $um('2026-12-24') && Anrufer::tagesende($um('2026-12-23 19:00'), $p) === $um('2026-12-29'), 'nach der letzten Telefonzeit: bis zum Ende des nächsten Praxistags');
foreach ($auf() as $v) Vorgaenge::verschieben($v['id'], 'erledigt');
$anruf('aufgelegt', '0301110001', $um('2026-12-28 09:00'));
$anruf('aufgelegt', '0301110002', $um('2026-12-28 09:05'));
Anrufer::lauf($k, $um('2026-12-28 23:59'));
check(count($auf()) === 2, 'bis Mitternacht da ' . count($auf()));
$nr = static fn(string $n): string => array_values(array_filter($auf(), fn($v) => $v['daten']['telefon'] === $n))[0]['id'];
[$eins, $zwei] = [$nr('0301110001'), $nr('0301110002')];
Wiedervorlage::setzen($k, $zwei, ['tag' => date('Y-m-d', time() + 86400 * 20)]);
Anrufer::lauf($k, $um('2026-12-29 00:01'));
check(Vorgaenge::ort($eins) === 'papierkorb' && Vorgaenge::stand($eins, 'papierkorb')['selbst']['art'] === 'tagesende' && Vorgaenge::ort($zwei) === 'offen', 'Tagesende: gelöscht, Wiedervorlage bleibt');
check(count(array_filter(Anrufer::liste($k), fn($x) => $x['nummer'] === '0301110001')) === 1, 'in der Tagesliste „Letzte Anrufer“ noch zu sehen');
check(str_contains(Ansicht::start([], 'papierkorb', [], Vorgaenge::eins($k, $eins), ['csrf' => 'tok', 'ich' => 'anna', 'waehlen' => true], null, null), 'wird am Tagesende von selbst gelöscht'), 'Grund steht dabei');
Vorgaenge::verschieben($eins, 'offen');
touch("$dir/daten/kienzlefon/vorgaenge/$eins.json.enc", $um('2026-12-29 10:00'));
Anrufer::lauf($k, $um('2026-12-29 10:01'));
check(Vorgaenge::ort($eins) === 'offen', 'von Hand zurückgeholt: bleibt an diesem Tag');
Anrufer::lauf($k, $um('2026-12-30 00:01'));
check(Vorgaenge::ort($eins) === 'papierkorb', 'und geht am Ende dieses Tages');

// ---- Schalter „Nur, wer mehrmals anruft“
Anrufer::einstellungenSpeichern(true, false, true);
$anruf('aufgelegt', '0302220001', $um('2026-12-30 09:00'));
Anrufer::lauf($k, $um('2026-12-30 09:02'));
$zweites = static fn(): array => array_values(array_filter($auf(), fn($v) => $v['daten']['telefon'] === '0302220001'));
check($zweites() === [] && Anrufer::liste($k)[0]['nummer'] === '0302220001', 'einmal angerufen: nur unter „Letzte Anrufer“');
$anruf('besetzt', '0302220001', $um('2026-12-30 10:00'));
Anrufer::lauf($k, $um('2026-12-30 10:02'));
check(count($zweites()) === 1 && $zahl($zweites()[0]) === 2, 'zweiter Anruf: ein Anliegen mit beiden Anrufen');
$anruf('aufgelegt', '0302220002', $um('2026-12-30 10:10'));
$anruf('angenommen', '0302220002', $um('2026-12-30 10:20'));
$anruf('aufgelegt', '0302220002', $um('2026-12-30 10:40'));
Anrufer::lauf($k, $um('2026-12-30 10:42'));
check(array_filter($auf(), fn($v) => $v['daten']['telefon'] === '0302220002') === [], 'dazwischen gesprochen: der nächste einzelne Anruf zählt neu');

// ---- „Rückruf zugesagt“ (Taste in der Warteschlange): kommt immer und sofort, ein Eintrag je Person, bleibt über Nacht
$um = static fn(string $s): int => (int)strtotime($s);
$von = static fn(string $n): array => array_values(array_filter($offen(), fn($v) => $v['typ'] === 'aufgelegt' && $v['daten']['telefon'] === $n));
Anrufer::einstellungenSpeichern(false, false, true);         // Rückrufliste sogar ganz aus
$anruf('aufgelegt', '0303330001', $um('2026-12-30 11:00'));
$rr = $anruf('rueckruf', '0303330001', $um('2026-12-30 11:30'), 130);
Anrufer::lauf($k, $um('2026-12-30 11:33'));
$v = $von('0303330001');
check(count($v) === 1 && Vorgaenge::rueckruf($v[0]['stand']) === $um('2026-12-30 11:30') + 130 && Vorgaenge::typText($v[0]) === 'Rückruf zugesagt', 'sofort da, auch ohne Rückrufliste');
check(date('H:i', (int)strtotime($v[0]['zeit'])) === '11:32' && Anrufer::liste($k)[0]['art'] === 'rueckruf', 'mit der Uhrzeit der Zusage, auch unter „Letzte Anrufer“');
check($offen()[0]['id'] === $v[0]['id'] && Ansicht::gruppen($v[0]) === ['rueckruf'], 'oben in der Liste, nicht unter der Blase „Aufgelegt“');
$anruf('rueckruf', '0303330001', $um('2026-12-30 11:40'), 125);
$anruf('aufgelegt', '0303330001', $um('2026-12-30 11:50'));
Anrufer::lauf($k, $um('2026-12-30 11:53'));
check(count($von('0303330001')) === 1 && Vorgaenge::rueckruf($von('0303330001')[0]['stand']) === $um('2026-12-30 11:40') + 125, 'zweiter Wunsch und Auflegen: derselbe Eintrag');
$titel = array_column(Vorgaenge::hinweise('/telefon'), 'zahl', 'titel');
check(($titel['1 Rückruf zugesagt'] ?? 0) === 1, 'eigener Hinweis ' . json_encode($titel, JSON_UNESCAPED_UNICODE));
$html = Ansicht::start($offen(), 'neu', ['neu' => 1], $von('0303330001')[0], ['csrf' => 'tok', 'ich' => 'anna', 'waehlen' => true], null, null);
check(str_contains($html, 'Rückruf zugesagt') && str_contains($html, 'data-gruppe="rueckruf"') && !str_contains($html, 'Hat aufgelegt</h2>'), 'Titel „Rückruf zugesagt“');
$id = $von('0303330001')[0]['id'];
Anrufer::lauf($k, $um('2027-01-04 00:05'));
check(Vorgaenge::ort($id) === 'offen', 'das Tagesende löscht keine Zusage');
$anruf('erreicht', '0303330001', $um('2027-01-04 09:00'));
Anrufer::lauf($k, $um('2027-01-04 09:02'));
check(Vorgaenge::ort($id) === 'erledigt' && Vorgaenge::rueckruf(Vorgaenge::stand($id)) === 0 && Vorgaenge::typText(Vorgaenge::eins($k, $id)) === 'Rückruf zugesagt', 'Gespräch: erledigt sich von selbst');
// anderes offenes Anliegen derselben Nummer: die Zusage geht nicht von selbst darin unter; von Hand zusammengelegt bleibt sie sichtbar
$hp = $homepage('sonstiges', ['vorname' => 'Rita', 'nachname' => 'Beispiel', 'telefon' => '0303330002'], $um('2027-01-04 09:10'));
Vorgaenge::liste($k, 'neu');
$anruf('rueckruf', '0303330002', $um('2027-01-04 09:30'), 130);
Anrufer::lauf($k, $um('2027-01-04 09:33'));
Anrufer::lauf($k, $um('2027-01-04 09:34'));
check(count($von('0303330002')) === 1 && Vorgaenge::rueckruf(Vorgaenge::stand($hp)) === 0, 'eigener Eintrag neben dem anderen Anliegen');
Vorgaenge::zusammenlegen($von('0303330002')[0]['id'], $hp, $k);
$v = Vorgaenge::eins($k, $hp);
$html = Ansicht::start([$v], 'neu', ['neu' => 1], $v, ['csrf' => 'tok', 'ich' => 'anna'], null, null);
check(Vorgaenge::rueckruf($v['stand']) > 0 && $offen()[0]['id'] === $hp && substr_count($html, 'Rückruf zugesagt') >= 2, 'zusammengelegt: Zusage bleibt am Anliegen');
// schon in Arbeit oder auf später: der neue Wunsch erscheint trotzdem unter „Neu“
$anruf('rueckruf', '0303330003', $um('2027-01-04 09:40'));
Anrufer::lauf($k, $um('2027-01-04 09:42'));
$anruf('erreicht', '0303330003', $um('2027-01-04 09:45'));
$anruf('rueckruf', '0303330003', $um('2027-01-04 09:50'));
Anrufer::lauf($k, $um('2027-01-04 09:55'));
check(count($von('0303330003')) === 1, 'nach einem Gespräch ein neuer Eintrag');
Anrufer::einstellungenSpeichern(true, false, false);
$anruf('aufgelegt', '0303330004', $um('2027-01-04 10:00'));
Anrufer::lauf($k, $um('2027-01-04 10:02'));
Wiedervorlage::setzen($k, $von('0303330004')[0]['id'], ['tag' => date('Y-m-d', time() + 86400 * 20)]);
$anruf('rueckruf', '0303330004', $um('2027-01-04 10:10'));
Anrufer::lauf($k, $um('2027-01-04 10:12'));
check(count($von('0303330004')) >= 1 && Vorgaenge::rueckruf($von('0303330004')[0]['stand']) > 0 && $von('0303330004')[0]['stand']['wv'] === null, 'Wiedervorlage: Zusage steht eigens unter „Neu“');
// Nummer mehrerer Menschen (Pflegeheim): Ein Gespräch mit jemand anderem nimmt niemandem die Zusage, weder während des Wartens noch danach
Anrufer::einstellungenSpeichern(true, false, false);
$anruf('angenommen', '0305550100', $um('2027-01-05 11:32'), 60, '201');
Anrufer::lauf($k, $um('2027-01-05 11:33'));
$anruf('rueckruf', '0305550100', $um('2027-01-05 11:30'), 300);
Anrufer::lauf($k, $um('2027-01-05 11:36'));
check(count($von('0305550100')) === 1 && Vorgaenge::rueckruf($von('0305550100')[0]['stand']) === $um('2027-01-05 11:35'), 'Gespräch während des Wartens: Zusage bleibt');
$anruf('angenommen', '0305550100', $um('2027-01-05 12:10'), 30, '201');
Anrufer::lauf($k, $um('2027-01-05 12:12'));
$v = $von('0305550100')[0] ?? null;
check($v !== null && Vorgaenge::rueckruf($v['stand']) > 0, 'Gespräch danach mit jemand anderem im Heim: Zusage bleibt');
$html = Ansicht::start($offen(), 'neu', ['neu' => 1], $v, ['csrf' => 'tok', 'ich' => 'anna'], null, null);
check(str_contains($html, 'vielleicht mit jemand anderem') && str_contains($html, '12:10'), 'mit Hinweis');
// beides im selben Lauf, Familie mit gemeinsamer Nummer
$anruf('rueckruf', '0307654321', $um('2027-01-05 13:00'), 120);
$anruf('angenommen', '0307654321', $um('2027-01-05 13:05'), 30, '201');
Anrufer::lauf($k, $um('2027-01-05 13:07'));
check(count($von('0307654321')) === 1, 'Familie, ein Lauf: Zusage bleibt');
// eine Person: derselbe Mensch hat inzwischen gesprochen; was vor dem Tastendruck war, zählt nicht
$anruf('rueckruf', '0301234567', $um('2027-01-05 14:00'), 120);
$anruf('angenommen', '0301234567', $um('2027-01-05 14:01'), 20, '201');
Anrufer::lauf($k, $um('2027-01-05 14:03'));
check(count($von('0301234567')) === 1, 'Gespräch vor dem Tastendruck zählt nicht');
$anruf('angenommen', '0301234567', $um('2027-01-05 14:10'), 20, '201');
Anrufer::lauf($k, $um('2027-01-05 14:12'));
check(count($von('0301234567')) === 0, 'danach gesprochen: erledigt');
echo "OK anrufer\n";
