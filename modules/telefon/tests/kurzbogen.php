<?php
declare(strict_types=1);
// Modul telefon: „Kurzfragebogen schicken“ am Anliegen. Beide Seiten echt: Auftrag hier, Versand und Antwort im Modul Fragebogen (src/Kurzbogen.php dort), Antworten
// zurück am Anliegen – Warnzeichen oben in Rot, „Rückgängig“, nichts doppelt, nichts im Klartext im Austauschordner. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 2) . '/fragebogen/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzFragebogen\{Boegen, Einladungen, Postfach, Scores, Speicher, Kurzbogen as Bogen};
use PraxisherzTelefon\{Anlage, Ansicht, Kurzbogen, Rueckfragen, Sofort, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
date_default_timezone_set('Europe/Berlin');
ini_set('error_log', '/dev/null'); ini_set('display_errors', 'stderr');     // die absichtlichen Fehler unten nicht, echte Abbrüche schon
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "$msg (Meldung: {$e->getMessage()})"); return; }
    check(false, $msg);
}
$js = static fn($x): string => (string)json_encode($x, JSON_UNESCAPED_UNICODE);

$dir = sys_get_temp_dir() . '/tf-kurz-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'nachrichten', 'patienten', 'tasks', 'dokumente', 'personal', 'austausch', 'fb', 'fb-ausgang'] as $o) mkdir("$dir/$o", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
foreach (['telefon', 'fragebogen'] as $m) file_put_contents("$dir/schluessel/$m.key", bin2hex(random_bytes(32)));
Anlage::$data = "$dir/daten"; Speicher::$data = "$dir/fb"; Scores::$musterOrdner = '';
Wiedervorlage::$austausch = "$dir/tasks"; Rueckfragen::$austausch = "$dir/personal"; Vorgaenge::$austauschDokumente = "$dir/dokumente";
Kurzbogen::$austausch = Bogen::$austausch = "$dir/austausch";
$woche = array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], ['08:00-12:00', '15:00-18:00']) + ['sa' => [], 'so' => []];
$verbindung = static function (bool $sms = true) use ($dir, $woche): void {
    file_put_contents("$dir/verbindungen/telefon.json", json_encode(['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => $sms, 'mail' => true], 'zeiten' => ['format' => 1, 'woche' => ['sprech' => $woche], 'ereignisse' => []]]));
};
$verbindung();
file_put_contents("$dir/verbindungen/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/fb-ausgang", 'sms' => true, 'mail' => true]]));
$liste = [['l' => 'anna', 'n' => 'Anna Beispiel', 'r' => ['vorgaenge', 'waehlen']], ['l' => 'carla', 'n' => 'Carla Muster', 'r' => ['vorgaenge']], ['l' => 'dra', 'n' => 'Dr. Erika Beispiel', 'r' => ['ruecksprache']]];
$menue = rawurlencode($js(['apps' => ['/telefon/' => 'Telefon', '/fragebogen/' => 'Fragebogen'], 'ids' => ['/telefon/' => 'telefon', '/fragebogen/' => 'fragebogen']]));
$als = static fn(string $login): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => $login, 'PRAXISHERZ_NAME' => rawurlencode(array_column($liste, 'n', 'l')[$login]), 'PRAXISHERZ_ROLLE' => 'benutzer',
    'PRAXISHERZ_CSRF' => str_repeat('c', 32), 'PRAXISHERZ_PERSONEN' => rawurlencode($js($liste)), 'PRAXISHERZ_PRAXIS' => rawurlencode('Praxis Beispiel'), 'PRAXISHERZ_MENUE' => $menue], "$dir/verbindungen", "$dir/schluessel");
[$anna, $carla, $dra] = array_map($als, ['anna', 'carla', 'dra']);
$GLOBALS['tf_test_modul'] = $anna;
$fb = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verbindungen", "$dir/schluessel");
zentral("$dir/patienten", static function (string $v): void {
    $v::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburt' => '01.02.1950', 'handy' => '0170 1234567', 'nummer' => '4711', 'geschlecht' => 'male'], 'patient', 'anna');
    $v::speichern(0, ['nachname' => 'Muster', 'vorname' => 'Erika', 'geburt' => '03.04.1960', 'handy' => '0173 5556667', 'nummer' => '4714', 'geschlecht' => 'female'], 'patient', 'anna');
    $v::speichern(0, ['nachname' => 'Kind', 'vorname' => 'Kai', 'geburt' => date('d.m.Y', time() - 10 * 366 * 86400), 'handy' => '0171 7654321', 'nummer' => '4712'], 'patient', 'anna');
    $v::einwilligungSetzen($v::speichern(0, ['nachname' => 'Nein', 'vorname' => 'Nora', 'geburt' => '05.06.1970', 'handy' => '0172 1112223', 'nummer' => '4713'], 'patient', 'anna'), 'nein', 'hand', 'Anna', null, 'sms');
});
$neu = static fn(array $in = []): string => Vorgaenge::anlegen($anna, $in + ['art' => 'rueckruf', 'text' => 'Rücken tut weh', 'name' => 'Max Mustermann', 'geburtsdatum' => '01.02.1950', 'telefon' => '0170 1234567']);
$eins = static fn(string $id, ?PraxisherzModul $k = null): array => Vorgaenge::eins($k ?? $anna, $id);
$in = static fn(string $id, string $bereich): bool => in_array($id, array_column(Vorgaenge::liste($anna, $bereich), 'id'), true);
$html = static function (PraxisherzModul $k, string $id, array $mehr = []): string {
    $v = Vorgaenge::eins($k, $id); $b = $k->nachrichtenBereit();
    return Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, $mehr + ['csrf' => 'tok', 'ich' => $k->benutzer(), 'waehlen' => true, 'aerzte' => [], 'fertig' => Sofort::angebote($k, $v),
        'sms' => ['bereit' => $b['sms'], 'mail_bereit' => $b['mail'], 'praxis' => 'Praxis Beispiel', 'praxis_daten' => $k->praxis(), 'stand' => []]], null, null);
};
$auftraege = static fn(): array => glob("$dir/austausch/auftraege/*.json") ?: [];
$sms = static fn(): int => count(glob("$dir/fb-ausgang/*.json") ?: []);
$ordner = "$dir/daten/kienzlefon/vorgaenge";

// ---- 1. Wann es den Knopf gibt --------------------------------------------------------------------------------------------------------
$a = $neu();
$knopf = static fn(string $id): bool => str_contains($html($anna, $id), 'aria-controls="tf-kurz"');
check(!$knopf($a), 'ohne Liste des Moduls Fragebogen kein Knopf');
Boegen::musterAnlegen();
$boegen = array_column(Boegen::alle(), null, 'muster');
Postfach::einrichten($fb, 'https://fragebogen.example.org', str_repeat('ab', 32));
Speicher::setzen('bk_version', \PraxisherzFragebogen\Fachbaustein::AB_STOPP);
Bogen::bereitstellen($fb);
check(!$knopf($a), 'nichts eingeschaltet: kein Knopf');
foreach (['kurzruecken', 'kurzatem'] as $m) Boegen::einschalten((int)$boegen[$m]['id'], true, 'erika');
Bogen::bereitstellen($fb);
$h = $html($anna, $a);
check($knopf($a) && str_contains($h, 'value="vorgang-kurz"') && preg_match_all('/name="bogen" value="\d+"/', $h) === 2 && str_contains($h, 'Rückenschmerzen') && !str_contains($h, 'Harnwege'), 'je eingeschaltetem Bogen ein Knopf');
check(str_contains($h, '[Link zum Fragebogen]') && str_contains($h, 'Im Notfall 112'), 'der Text der SMS steht vor dem Klick da');
$ruecken = (int)$boegen['kurzruecken']['id'];
check(!$knopf($neu(['name' => 'Kai Kind', 'geburtsdatum' => date('d.m.Y', time() - 10 * 366 * 86400), 'telefon' => '0171 7654321'])), 'nicht für Kinder');
check(!$knopf($neu(['name' => 'Nora Nein', 'geburtsdatum' => '05.06.1970', 'telefon' => '0172 1112223'])), 'nicht bei „keine SMS“');
check(!$knopf($neu(['name' => 'Unbekannte Person', 'geburtsdatum' => '', 'telefon' => '0179 9999999'])), 'nicht ohne sicher zugeordneten Patienten');
check(!$knopf($neu(['telefon' => '08651 123456'])), 'nicht an Festnetz');
$verbindung(false); check(!$knopf($a), 'nicht ohne SMS'); $verbindung();
$datei = "$dir/austausch/kurzboegen.json"; $alt = (string)file_get_contents($datei);
file_put_contents($datei, $js(['zeit' => time() - 4000] + json_decode($alt, true)));
check(!$knopf($a), 'veraltete Liste (Abgleich steht): kein Knopf');
file_put_contents($datei, $alt);

// ---- 2. Schicken und „Rückgängig“ ------------------------------------------------------------------------------------------------------
$m = Kurzbogen::schicken($anna, $a, $ruecken, 17, 10, '', $kennung);
$v = $eins($a);
check(str_contains($m, 'Rückenschmerzen') && count($auftraege()) === 1 && $v['stand']['kurz']['stand'] === 'unterwegs' && $v['stand']['wv']['grund'] === 'kurz' && $in($a, 'spaeter') && !$in($a, 'neu'), 'geschickt, wartet unter „Später“: ' . $js($v['stand']['kurz']));
check($v['stand']['wv']['tag'] === Wiedervorlage::naechster(Wiedervorlage::paket($anna), Wiedervorlage::heute()), 'spätestens am nächsten Praxistag wieder oben');
$roh = (string)file_get_contents($auftraege()[0]) . file_get_contents("$ordner/$a.stand.json");
foreach (['Muster', '1950-02', '1234567', 'ckenschm'] as $x) check(!str_contains($roh, $x), "Auftrag und Stand ohne Klartext: $x");
check((fileperms($auftraege()[0]) & 0777) === 0660 && json_decode((string)file_get_contents($auftraege()[0]), true)['ab'] >= time() + 15, 'wartet, solange „Rückgängig“ dasteht');
check(!$knopf($a), 'nie zwei zugleich');
wirft(fn() => Kurzbogen::schicken($carla, $a, $ruecken, 17, 10), 'Doppelklick oder zweiter PC', 'schon ein Kurzfragebogen unterwegs');
$h = $html($anna, $a);
check(str_contains($h, 'noch keine Antwort') && str_contains($h, 'hat den Kurzfragebogen „Rückenschmerzen“ geschickt') && str_contains($h, 'wartet auf Fragebogen'), 'steht am Anliegen');
wirft(fn() => Vorgaenge::abschlussZurueck($carla, $a, $kennung), 'nur wer geschickt hat', 'Zu spät');
Vorgaenge::abschlussZurueck($anna, $a, $kennung);
$v = $eins($a);
check(!$auftraege() && $v['stand']['kurz'] === null && $v['stand']['wv'] === null && $in($a, 'neu') && count($v['kommentare']) === 1 && $knopf($a), 'zurückgenommen: alles wie vorher: ' . $js([$v['stand']['kurz'], $v['stand']['wv'], $v['kommentare']]));
check(Vorgaenge::abschlussZurueck($anna, $a, $kennung)['schon'] === true && Bogen::auftraege($fb, 'Praxis Beispiel', time() + 30) === 0 && $sms() === 0, 'zweiter Klick ändert nichts, es geht nichts hinaus');
// Zu spät: Das Modul Fragebogen hat den Auftrag schon
Kurzbogen::schicken($anna, $a, $ruecken, 17, 10, '', $kennung);
$auftrag = $eins($a)['stand']['kurz']['auftrag'];
check(Bogen::auftraege($fb, 'Praxis Beispiel', time() + 30) === 1 && $sms() === 1, 'verschickt');
wirft(fn() => Vorgaenge::abschlussZurueck($anna, $a, $kennung), 'schon verschickt', 'schon unterwegs');
check($eins($a)['stand']['kurz']['stand'] === 'unterwegs' && $eins($a)['stand']['wv'] !== null, 'bleibt dann so stehen');
$e = Speicher::pdo()->query('SELECT * FROM einladungen')->fetch();
check($e['name'] === 'Max Mustermann' && $e['geburtsdatum'] === '1950-02-01' && $e['telefon'] === '+491701234567' && $e['nummer'] === '4711' && $e['geschlecht'] === 'm' && $e['erstellt_von'] === 'Anna Beispiel', 'richtiger Patient: ' . $js(array_intersect_key($e, array_flip(['name', 'geburtsdatum', 'telefon', 'nummer', 'geschlecht']))));

// ---- 3. Antwort mit Warnzeichen: dringend und oben ----------------------------------------------------------------------------------------
$uebernehmen = new ReflectionMethod(Einladungen::class, 'uebernehmen');
$fuelle = static function (string $id, array $antworten, string $geb = '1950-02-01') use ($uebernehmen, $fb): void { $uebernehmen->invoke(null, $fb, Einladungen::eins($id), ['id' => $id, 'antworten' => $antworten, 'geburtsdatum' => $geb], time()); };
$offene = static fn(): string => (string)Speicher::pdo()->query("SELECT id FROM einladungen WHERE status = 'neu'")->fetchColumn();
$ganz = ['rujetzt' => [0], 'ruheute' => [7], 'ruseit' => 0, 'ruwo' => [0, 4], 'rustark' => 8, 'rualltag' => 2, 'ruwunsch' => [0]];
$gut = ['rujetzt' => [5]] + $ganz;
Vorgaenge::erledigen($carla, $a);                    // inzwischen hat jemand das Anliegen erledigt
$fuelle((string)$e['id'], $ganz);
check(Bogen::melden($fb) === 1 && count($post = glob("$dir/austausch/antworten/*.json.enc")) === 1, 'Antwort liegt bereit');
check(!str_contains((string)file_get_contents($post[0]), 'Taub') && !str_contains((string)file_get_contents($post[0]), 'cken'), 'Antwort im Austausch nur verschlüsselt');
copy($post[0], "$dir/kopie.enc");
check(Kurzbogen::einsammeln($anna) === 1 && !glob("$dir/austausch/antworten/*"), 'abgeholt');
$v = $eins($a);
check($v['ort'] === 'offen' && $v['stand']['dringend'] && $v['stand']['wv'] === null && $v['stand']['kurz']['warn'] && Kurzbogen::neu($v['stand']) === 'warn' && $in($a, 'neu'), 'Warnzeichen öffnen auch ein erledigtes Anliegen und machen es dringend: ' . $js($v['stand']));
$klar = (string)file_get_contents("$ordner/$a.stand.json") . file_get_contents("$ordner/$a.kommentare");
check(!str_contains($klar, 'Taub') && !str_contains($klar, 'cken') && !str_contains($klar, 'Genital'), 'Antworten und Titel stehen auch hier nur verschlüsselt');
$h = $html($anna, $a);
$teil = substr($h, (int)strpos($h, 'id="tf-detail"'));
check(str_contains($teil, 'class="tf-kurz-warn" role="alert"') && strpos($teil, 'tf-kurz-warn') < strpos($teil, 'class="tf-aktionen"') && str_contains($teil, 'Taubes Gefühl am Gesäß'), 'Warnzeichen oben in Rot, über den Knöpfen');
check(str_contains($teil, 'tf-kurz-antwort') && strpos($teil, 'tf-kurz-antwort') < strpos($teil, 'Rücken tut weh') && substr_count($teil, '<dt>') === 7 && str_contains($teil, 'class="hinweis"') && str_contains($teil, 'href="/fragebogen/?id=' . $e['id'] . '"'), 'alle Antworten gleich darunter, Weg zum Bogen');
$r = $neu(['art' => 'rezept', 'text' => 'Ibuprofen']);
$rezept = static fn(): string => $html($anna, $r);
check(preg_match('/class="primary mit-icon"[^>]*value="vorgang-sofort"/', $rezept()) === 1, 'Rezept: ein Klick als Hauptschritt');
Vorgaenge::dringend($r, false);
Vorgaenge::kurzBeginnen($anna, $r, str_repeat('0', 32), 'Rückenschmerzen', 0);
Vorgaenge::kurzAngekommen($anna, ['auftrag' => str_repeat('0', 32), 'anliegen' => $r, 'stand' => 'da', 'zeit' => time(), 'titel' => '', 'einladung' => '', 'warn' => ['Taubes Gefühl'], 'achtung' => false, 'zeilen' => [], 'grund' => '']);
check(preg_match('/class="secondary mit-icon"[^>]*value="vorgang-sofort"/', $rezept()) === 1 && preg_match('/class="primary mit-icon"[^>]*title="[^"]*anrufen"/', $rezept()) === 1, 'mit Warnzeichen ist „Zurückrufen“ der Hauptschritt');
Vorgaenge::verschieben($r, 'papierkorb');
check(str_contains($h, '<span class="tag err">Warnzeichen</span>'), 'Marke in der Liste');
check(str_contains($html($dra, $a, ['nur_ruecksprache' => true]), 'tf-kurz-warn') && str_contains($html($dra, $a, ['nur_ruecksprache' => true]), 'tf-kurz-antwort'), 'auch die Ärztin mit einer Rückfrage sieht es');
$hin = array_column(Vorgaenge::hinweise('/telefon', 'anna'), null, 'marke');
check(($hin['Warnzeichen']['stufe'] ?? '') === 'err' && $hin['Warnzeichen']['link'] === '/telefon/?id=' . $a && !str_contains($js($hin), 'Muster'), 'roter Hinweis auf der Startseite, ohne Namen: ' . $js($hin));
Vorgaenge::kurzGesehen($a);
check(Kurzbogen::neu($eins($a)['stand']) === '' && $eins($a)['stand']['dringend'] && !isset(array_column(Vorgaenge::hinweise('/telefon', 'anna'), null, 'marke')['Warnzeichen']), 'angesehen: Hinweis weg, dringend bleibt');
// Dieselbe Meldung noch einmal (Abbruch vor dem Löschen, zweiter Dienst)
copy("$dir/kopie.enc", $post[0]);
check(Kurzbogen::einsammeln($anna) === 0 && !glob("$dir/austausch/antworten/*") && Kurzbogen::neu($eins($a)['stand']) === '' && count(Kurzbogen::daten($eins($a))) === 1, 'zweimal angekommen zählt einmal');

// ---- 4. Zweiter Bogen, Dringendes bleibt oben, falsches Geburtsdatum --------------------------------------------------------------------------
check($knopf($a), 'nach der Antwort geht ein weiterer');
Kurzbogen::schicken($carla, $a, (int)$boegen['kurzatem']['id'], 0, 0, '', $kennung);
check($kennung === '' && $eins($a)['stand']['wv'] === null && $in($a, 'neu') && count(Kurzbogen::daten($eins($a))) === 2, 'Dringendes geht nicht nach „Später“; der frühere Bogen bleibt lesbar');
check(str_contains($html($anna, $a), '<details class="tf-kurz-antwort"><summary>Kurzfragebogen „Rückenschmerzen“'), 'früherer Bogen zum Aufklappen');
$b = $neu();
Kurzbogen::schicken($anna, $b, $ruecken, 0, 0);
unlink($auftraege()[array_search($eins($a)['stand']['kurz']['auftrag'], array_map(static fn($f) => basename($f, '.json'), $auftraege()), true)]);
Bogen::auftraege($fb, 'Praxis Beispiel');
$id = $offene();
$fuelle($id, $ganz, '1951-02-01');
Bogen::melden($fb); Kurzbogen::einsammeln($anna);
$h = $html($anna, $b);
check($eins($b)['stand']['kurz']['stand'] === 'pruefen' && $eins($b)['stand']['dringend'] && str_contains($h, 'noch nicht freigegeben') && str_contains($h, 'Geburtsdatum passt nicht') && !str_contains($h, 'Taubes'), 'falsches Geburtsdatum: Warnung ohne Antworten');
Einladungen::freigeben($id, 'erika'); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
check($eins($b)['stand']['kurz']['stand'] === 'da' && str_contains($html($anna, $b), 'Taubes Gefühl') && count(Kurzbogen::daten($eins($b))) === 1, 'nach der Freigabe die Antworten');

// Der Patient am Anliegen wurde inzwischen geändert: deutlich dabeistehen lassen, wessen Antworten das sind
check(!str_contains($html($anna, $b), 'tf-kurz-fremd'), 'gleicher Patient: kein Hinweis');
Vorgaenge::patientWaehlen($anna, $b, '4714');
$h = $html($anna, $b);
check(substr_count($h, 'Max Mustermann, geb. 01.02.1950') === 2 && str_contains($h, 'tf-kurz-fremd') && str_contains($h, 'Antworten von Max'), 'anderer Patient: am Warnzeichen und an den Antworten');
Vorgaenge::patientWaehlen($anna, $b, '');
check(!str_contains($html($anna, $b), 'tf-kurz-fremd'), 'wieder der richtige');
// Freigabe steht noch aus: Ein weiterer Bogen würde die Antworten verdrängen
$p1 = $neu();
Kurzbogen::schicken($anna, $p1, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
$id = $offene();
$fuelle($id, $gut, '1951-02-01'); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
check(!$knopf($p1), 'solange jemand freigeben muss, kein zweiter');
Einladungen::freigeben($id, 'erika'); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
check($knopf($p1) && $eins($p1)['stand']['kurz']['stand'] === 'da', 'danach wieder');
// Nach Warnzeichen geht noch ein Bogen hinaus: Die Warnzeichen bleiben oben, „Zurückrufen“ bleibt der Hauptschritt
Vorgaenge::kurzGesehen($b);
Kurzbogen::schicken($anna, $b, (int)$boegen['kurzatem']['id'], 0, 0);
$h = $html($anna, $b);
check(preg_match('/class="tf-kurz-warn".*?<li>Taubes Gefühl/s', $h) === 1, 'frühere Warnzeichen verschwinden nicht');
$r = $neu(['art' => 'rezept', 'text' => 'Ibuprofen']);
Kurzbogen::schicken($anna, $r, $ruecken, 0, 0);
Vorgaenge::kurzAngekommen($anna, ['auftrag' => $eins($r)['stand']['kurz']['auftrag'], 'anliegen' => $r, 'stand' => 'da', 'zeit' => time(), 'titel' => '', 'einladung' => '', 'warn' => ['Taubes Gefühl'], 'achtung' => false, 'zeilen' => [], 'grund' => '']);
foreach ([1, 2] as $i) {
    Kurzbogen::schicken($anna, $r, $ruecken, 0, 0);
    if ($i === 1) Vorgaenge::kurzAngekommen($anna, ['auftrag' => $eins($r)['stand']['kurz']['auftrag'], 'anliegen' => $r, 'stand' => 'da', 'zeit' => time(), 'titel' => '', 'einladung' => '', 'warn' => ['Taubes Gefühl', 'Fieber'], 'achtung' => false, 'zeilen' => [], 'grund' => '']);
}
check(substr_count($html($anna, $r), '<li>Taubes Gefühl</li>') === 1 && str_contains($html($anna, $r), '<li>Fieber</li>'), 'dasselbe Zeichen aus zwei Bögen steht einmal da');
check(preg_match('/class="secondary mit-icon"[^>]*value="vorgang-sofort"/', $html($anna, $r)) === 1, 'und „Rezept ist fertig“ wird nicht wieder zum Hauptschritt');
array_map('unlink', $auftraege());
// Erster Bogen abgelaufen, zweiter unterwegs, dann kommt doch noch die Antwort auf den ersten
$q = $neu();
Kurzbogen::schicken($anna, $q, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
$erster = $offene();
Einladungen::aufraeumen(time() + 3 * 86400); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
Kurzbogen::schicken($anna, $q, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
$zweiter = $offene();
$fuelle($erster, $ganz); Bogen::melden($fb);
copy($post2 = glob("$dir/austausch/antworten/*.json.enc")[0], "$dir/kopie2.enc");
Kurzbogen::einsammeln($anna);
$v = $eins($q);
check(Kurzbogen::neu($v['stand']) === 'warn' && $v['stand']['dringend'] && $v['stand']['wv'] === null && $v['stand']['kurz']['stand'] === 'unterwegs' && str_contains($html($anna, $q), 'Taubes Gefühl'), 'späte Antwort auf den ersten Bogen geht nicht verloren: ' . $js($v['stand']['kurz']));
$fuelle($zweiter, $gut); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
check(Kurzbogen::neu($eins($q)['stand']) === 'warn' && $eins($q)['stand']['kurz']['stand'] === 'da', 'ungesehene Warnzeichen bleiben, auch wenn der zweite Bogen unauffällig ist');
Vorgaenge::kurzGesehen($q);
copy("$dir/kopie2.enc", $post2);
check(Kurzbogen::einsammeln($anna) === 0 && Kurzbogen::neu($eins($q)['stand']) === '' && count(Kurzbogen::daten($eins($q))) === 2, 'auch die späte Antwort zählt nur einmal');
$q = $neu();
Kurzbogen::schicken($anna, $q, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
$erster = $offene();
Einladungen::aufraeumen(time() + 3 * 86400); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
Kurzbogen::schicken($anna, $q, $ruecken, 0, 0);
$fuelle($erster, $gut); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
check(Kurzbogen::neu($eins($q)['stand']) === 'da' && $eins($q)['stand']['wv'] !== null, 'ohne Warnzeichen: Marke „Antworten da“, der zweite Bogen läuft weiter');
array_map('unlink', $auftraege());
// „Hat aufgelegt“ mit offenem Bogen: bleibt stehen, und beim Zusammenlegen wandert der Bogen mit
$auf = Vorgaenge::aufgelegtAnlegen($anna, '01701234567', time(), false);
Vorgaenge::patientWaehlen($anna, $auf, '4711');
$ziel = $neu();
Kurzbogen::schicken($anna, $auf, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
Vorgaenge::wiedervorlageSetzen($auf, null);
check(Vorgaenge::inHand($eins($auf)['stand']), 'erledigt sich nicht von selbst, solange der Bogen läuft');
Vorgaenge::zusammenlegen($auf, $ziel, $anna);
$fuelle($offene(), $gut); Bogen::melden($fb);
check(Kurzbogen::einsammeln($anna) === 1 && Kurzbogen::neu($eins($ziel)['stand']) === 'da' && str_contains($html($anna, $ziel), 'Antworten da') && $eins($auf)['stand']['kurz'] === null, 'Antwort steht am Ziel: ' . $js([$eins($ziel)['stand']['kurz'], $eins($auf)['stand']['kurz']]));

// ---- 5. Ohne Warnzeichen, vereinbarter Zeitpunkt, Fehler, abgelaufen ----------------------------------------------------------------------------
$c = $neu();
Wiedervorlage::setzen($anna, $c, ['wann' => Wiedervorlage::plus(Wiedervorlage::heute(), 20)]);
$wv = $eins($c)['stand']['wv'];
Kurzbogen::schicken($anna, $c, $ruecken, 17, 10, '', $kennung);
check($eins($c)['stand']['wv'] === $wv, 'ein vereinbarter Zeitpunkt bleibt');
Vorgaenge::abschlussZurueck($anna, $c, $kennung);
check($eins($c)['stand']['wv'] === $wv && $eins($c)['stand']['kurz'] === null, 'auch nach „Rückgängig“');
Vorgaenge::wiedervorlageSetzen($c, null);
Kurzbogen::schicken($anna, $c, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
$fuelle($offene(), $gut); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
$v = $eins($c);
check(!$v['stand']['dringend'] && $v['stand']['wv'] === null && Kurzbogen::neu($v['stand']) === 'da' && !str_contains($html($anna, $c), 'tf-kurz-warn') && str_contains($html($anna, $c), 'Antworten da'), 'ohne Warnzeichen: wieder oben, nicht dringend');
$d = $neu();
$smsVor = $sms();
Kurzbogen::schicken($anna, $d, $ruecken, 0, 0); Boegen::einschalten($ruecken, false, 'erika'); Bogen::auftraege($fb, 'Praxis Beispiel'); Kurzbogen::einsammeln($anna);
check($eins($d)['stand']['kurz']['stand'] === 'fehler' && $eins($d)['stand']['wv'] === null && str_contains($html($anna, $d), 'nicht mehr eingeschaltet') && $sms() === $smsVor, 'nicht verschickt: steht mit Grund da: ' . $sms());
wirft(fn() => Kurzbogen::schicken($anna, $neu(), 99999, 0, 0), 'fremder Bogen', 'lässt sich hier nicht schicken');
Boegen::einschalten($ruecken, true, 'erika');
$f = $neu();
Kurzbogen::schicken($anna, $f, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
Einladungen::aufraeumen(time() + 3 * 86400); Bogen::melden($fb); Kurzbogen::einsammeln($anna);
check($eins($f)['stand']['kurz']['stand'] === 'abgelaufen' && Kurzbogen::neu($eins($f)['stand']) === '' && str_contains($html($anna, $f), 'Link ist abgelaufen') && $knopf($f), 'nicht ausgefüllt: steht da, ohne Hinweis');
// Ordner nicht beschreibbar: nichts bleibt halb stehen
$g = $neu();
rename("$dir/austausch/auftraege", "$dir/austausch/weg"); file_put_contents("$dir/austausch/auftraege", '');
set_error_handler(null);
wirft(fn() => Kurzbogen::schicken($anna, $g, $ruecken, 17, 10), 'kein Platz', 'Es ging nichts hinaus');
unlink("$dir/austausch/auftraege"); rename("$dir/austausch/weg", "$dir/austausch/auftraege");
check($eins($g)['stand']['kurz'] === null && $eins($g)['stand']['wv'] === null && count($eins($g)['kommentare']) === 1, 'alles wie vorher');
// Unsinn im Ordner wird verworfen, Fremdes für unbekannte Anliegen auch
file_put_contents("$dir/austausch/antworten/" . str_repeat('a', 32) . '-abcdef.json.enc', 'kein JSON');
file_put_contents("$dir/austausch/antworten/unsinn.txt.json.enc", 'x');
check(Kurzbogen::einsammeln($anna) === 0 && count(glob("$dir/austausch/antworten/*")) === 1, 'Unlesbares bleibt sieben Tage, falsche Namen gehen gleich');
touch("$dir/austausch/antworten/" . str_repeat('a', 32) . '-abcdef.json.enc', time() - 8 * 86400);
Kurzbogen::einsammeln($anna);
check(!glob("$dir/austausch/antworten/*"), 'danach weg');

// ---- 6. Über die Seite: Rechte, Meldung, „Rückgängig“, gesehen ------------------------------------------------------------------------------
$web = static function (string $adresse, string $login = 'anna', string $rechte = 'vorgaenge,waehlen', ?array $post = null) use ($dir, $liste, $menue): string {
    parse_str((string)parse_url($adresse, PHP_URL_QUERY), $get);
    $server = ($post !== null ? ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded'] : []) + ['REQUEST_URI' => $adresse, 'REQUEST_METHOD' => 'GET', 'PRAXISHERZ_PFAD' => '/telefon', 'PRAXISHERZ_BENUTZER' => $login, 'PRAXISHERZ_ROLLE' => 'benutzer',
        'PRAXISHERZ_NAME' => rawurlencode(array_column($liste, 'n', 'l')[$login]), 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => str_repeat('a', 32), 'PRAXISHERZ_PERSONEN' => rawurlencode((string)json_encode($liste)), 'PRAXISHERZ_MENUE' => $menue];
    $code = '$_POST = ' . var_export($post === null ? [] : $post + ['praxisherz-csrf' => str_repeat('a', 32)], true) . '; $_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true)
        . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true) . '; $GLOBALS["tf_test_modul"] = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . '); require ' . var_export(dirname(__DIR__) . '/public/index.php', true) . ';';
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_ASTERISK' => '/bin/false', 'PRAXISHERZ_PROGRAMM' => dirname(__DIR__),
        'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_TELEFON_PERSONAL' => "$dir/personal", 'PRAXISHERZ_TELEFON_TASKS' => "$dir/tasks", 'PRAXISHERZ_AUSTAUSCH' => "$dir/dokumente", 'PRAXISHERZ_TELEFON_FRAGEBOGEN' => "$dir/austausch", 'PATH' => (string)getenv('PATH')]);
    fclose($pipes[0]);
    $o = (string)stream_get_contents($pipes[1]); $err = (string)stream_get_contents($pipes[2]);
    proc_close($p); clearstatcache();
    check($err === '', 'PHP-Meldung: ' . $err);
    return $o;
};
$n = count($auftraege());
$web('/telefon/?bereich=neu&id=' . $g, 'dra', 'ruecksprache', ['aktion' => 'vorgang-kurz', 'id' => $g, 'bogen' => (string)$ruecken]);
$web('/telefon/?bereich=neu&id=' . $g, 'anna', 'vorgaenge', ['aktion' => 'vorgang-kurz', 'id' => $g, 'bogen' => (string)$ruecken, 'praxisherz-csrf' => 'falsch']);
check(count($auftraege()) === $n && $eins($g)['stand']['kurz'] === null, 'ohne Recht oder Marke geschieht nichts');
$o = $web('/telefon/?bereich=neu&id=' . $g, 'anna', 'vorgaenge', ['aktion' => 'vorgang-kurz', 'id' => $g, 'bogen' => (string)$ruecken]);
check(count($auftraege()) === $n + 1 && str_contains($o, 'wird gleich verschickt') && str_contains($o, 'Max Mustermann') && preg_match('/data-rueck="\d+".*?name="kennung" value="([0-9a-f]{16})"/s', $o, $m) === 1, 'geschickt mit „Rückgängig“ und Namen');
$o = $web('/telefon/?bereich=neu&id=' . $g, 'anna', 'vorgaenge', ['aktion' => 'vorgang-kurz', 'id' => $g, 'bogen' => (string)$ruecken]);
check(count($auftraege()) === $n + 1 && str_contains($o, 'schon ein Kurzfragebogen unterwegs'), 'Seite neu geladen: nicht noch einmal');
$o = $web('/telefon/?bereich=neu', 'anna', 'vorgaenge', ['aktion' => 'vorgang-abschluss-zurueck', 'id' => $g, 'kennung' => $m[1]]);
check(count($auftraege()) === $n && str_contains($o, 'Zurückgenommen') && $eins($g)['stand']['kurz'] === null, 'über die Seite zurückgenommen');
Vorgaenge::ruecksprache($anna, $c, 'dra', $anna->personen(), 'Bitte ansehen');
$o = $web('/telefon/?bereich=ruecksprache&id=' . $c, 'dra', 'ruecksprache');
check(str_contains($o, 'tf-kurz-antwort') && Kurzbogen::neu($eins($c)['stand']) === 'da', 'die gefragte Ärztin sieht die Antworten; „gesehen“ macht sie erst, wer das Anliegen bearbeitet');
$o = $web('/telefon/?id=' . $c);
check(str_contains($o, 'tf-kurz-antwort') && Kurzbogen::neu($eins($c)['stand']) === '', 'geöffnet: gesehen');
// Ohne eigenen Dienst: Der Blick auf die Liste holt die Antworten ab
Kurzbogen::schicken($anna, $g, $ruecken, 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
$fuelle($offene(), $ganz); Bogen::melden($fb);
check(str_contains($web('/telefon/?bereich=neu'), '<span class="tag err">Warnzeichen</span>') && !glob("$dir/austausch/antworten/*"), 'steht beim nächsten Blick auf die Liste da');

// ---- 7. Wen warnt es? Lähmung und andere Luftnot nur die Praxis, Brustschmerz und starke, plötzliche Luftnot auch den Patienten --------------------------------------------------------------------
Boegen::einschalten((int)$boegen['kurzandere']['id'], true, 'erika'); Bogen::bereitstellen($fb);
array_map('unlink', $auftraege());
foreach (['Lähmung' => [3, false], 'Andere Luftnot' => [1, false], 'Schmerz in der Brust' => [2, true], 'plötzliche Luftnot' => [0, true]] as $wort => [$nr, $patient]) {
    $x = $neu();
    Kurzbogen::schicken($anna, $x, (int)$boegen['kurzandere']['id'], 0, 0); Bogen::auftraege($fb, 'Praxis Beispiel');
    $id = $offene();
    $stopp = Boegen::fuerBriefkasten(Einladungen::eins($id)['bogen'])['bausteine'][0]['stopp'];
    check(in_array($nr, $stopp['bei'], true) === $patient && $stopp['art'] === '112', "$wort: Hinweis beim Patienten " . ($patient ? 'ja' : 'nein'));
    $fuelle($id, ['anjetzt' => [$nr], 'anheute' => [4], 'anworum' => 0, 'anseit' => 0, 'anstark' => 0, 'anwunsch' => [0], 'anzeit' => [0]]);
    Bogen::melden($fb); Kurzbogen::einsammeln($anna);
    $v = $eins($x);
    check($v['stand']['dringend'] && $v['stand']['kurz']['warn'] && Kurzbogen::neu($v['stand']) === 'warn' && preg_match('/class="tf-kurz-warn" role="alert".*?<li>[^<]*' . $wort . '/s', $html($anna, $x)) === 1, "$wort: am Anliegen rot und dringend: " . $js($v['stand']['kurz']));
}
echo "Kurzfragebögen am Anliegen ok\n";
