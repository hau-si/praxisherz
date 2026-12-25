<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: „Patient wählt selbst“ am Anliegen (Terminlink per SMS). Das Modul Kalender ist nachgestellt: Übergabe öffnen, Standdateien links/ und termine/ schreiben.
// Das genaue Format steht in kalenderlink-beispiel.json. Den Klickweg prüft tests/browser/test_terminlink_anliegen.py. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Ansicht, Kalenderlink, Kalendertermin, Kontaktliste, Kurzbogen, Rueckfragen, Sofort, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "$msg (Meldung: {$e->getMessage()})"); return; }
    check(false, $msg);
}

$dir = sys_get_temp_dir() . '/tf-link-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'nachrichten', 'patienten', 'tasks', 'dokumente', 'personal', 'meldungen', 'kalender/termine', 'kalender/links'] as $o) mkdir("$dir/$o", 0770, true);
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

$tag = static fn(int $n): string => Wiedervorlage::plus(Wiedervorlage::heute(), $n);
$bis = $tag(14);
/** Standdatei des Kalenders zum Link */
$link = static function (string $id, array $x = [], ?string $roh = null) use ($dir, &$fassung, $bis): void {
    $d = $x + ['format' => 1, 'fassung' => ++$fassung, 'vorgang' => $id, 'stand' => 'wartet', 'bis' => $bis, 'sms' => 'wartet', 'wer' => 'Anna Beispiel', 'zeit' => time(), 'fuer' => ''];
    file_put_contents("$dir/kalender/links/.neu", $roh ?? json_encode($d)); rename("$dir/kalender/links/.neu", "$dir/kalender/links/$id.json");
};
$holen = static function () use ($anna): void { Kalenderlink::einsammeln($anna); Kalendertermin::einsammeln($anna); };
$stand = static fn(string $id): array => Vorgaenge::stand($id, Vorgaenge::ort($id));
$danach = Wiedervorlage::naechster(Wiedervorlage::paket($anna), $bis);
ini_set('display_errors', 'stderr');

// ---- 1. Format (kalenderlink-beispiel.json): genau so liefert es der Kalender ----
$bsp = json_decode((string)file_get_contents(__DIR__ . '/kalenderlink-beispiel.json'), true, 16, JSON_THROW_ON_ERROR);
check(array_keys($bsp['standdatei']) === ['format', 'fassung', 'vorgang', 'stand', 'bis', 'sms', 'wer', 'zeit', 'fuer'], 'Felder der Standdatei');
$l = Kalenderlink::ausStand($bsp['standdatei']);
check($l !== null && Kalenderlink::lebt($l) && $l['bis'] === '2027-01-07' && $l['wer'] === 'Anna Beispiel' && $l['vorher'] === null, 'Beispiel wird gelesen: ' . json_encode($l));
$sms = str_replace('…', str_repeat('A', 22), $bsp['angebot_link']['sms']);
check(mb_strlen($sms) === $bsp['angebot_link']['zeichen'] && $bsp['angebot_link']['zeichen'] <= 160 && preg_match('/^[\x20-\x7eäöüÄÖÜß]+$/uD', $sms) === 1 && preg_match('~#A{22} ~', $sms) === 1, 'Text passt in eine SMS, hinter dem Link steht kein Satzzeichen: ' . mb_strlen($sms));
foreach ([['fassung' => '1'], ['stand' => 'irgendwas'], ['bis' => '2027-02-30'], ['bis' => 'morgen'], ['bis' => null], ['stand' => null]] as $falsch) check(Kalenderlink::ausStand($falsch + $bsp['standdatei']) === null, 'unbrauchbar: ' . json_encode($falsch));

// ---- 2. Knopf nur bei hinterlegter oder bestätigter Handynummer ----
$a = $neu();
check(preg_match('/data-tf-tg="sms"[^>]* data-an="0170 1234567"/', $html($a)) === 1 && str_contains($html($a), 'data-tg-link'), 'hinterlegte Nummer: Platz für „Patient wählt selbst“');
check(!str_contains($html($a), 'Patient wählt selbst</button>') && !str_contains($html($a), 'Link schicken'), 'zu sehen ist davon nichts, bis der Kalender den Weg meldet');
foreach ([['stimmt', ['nummer' => '4712', 'telefon' => '0171 7654321'], true], ['keine', ['nummer' => '4711', 'telefon' => '030 1234567'], false], ['fremd', ['nummer' => '4711', 'telefon' => '0175 9998887'], false], ['nein', ['nummer' => '4713', 'telefon' => '0172 1112223'], false]] as [$weg, $in, $ja]) {
    $i = $neu($in);
    check(str_contains($html($i), 'data-tg-link') === $ja, "Platz für den Link: $weg");
    if (!$ja) wirft(fn() => Kalenderlink::uebergabe($anna, $i, $kasten($i)['marke']), "Übergabe: $weg", 'An diese Nummer geht kein Terminlink. Es wurde nichts verschickt.');
}
$fremd = $neu(['name' => 'Ina Unbekannt', 'telefon' => '0179 1231231']);
wirft(fn() => Kalenderlink::uebergabe($anna, $fremd, ''), 'ohne Patient', 'Erst den Patienten');
wirft(fn() => Kalenderlink::uebergabe($anna, $a, str_repeat('0', 16)), 'veralteter Stand', 'verschickt');
check((glob("$dir/kalender/uebergabe/*.json") ?: []) === [], 'dabei nichts abgelegt');

// ---- 3. Übergabe: dieselbe wie bei „Termin geben“, dazu die Rückrufnummer (auch Festnetz) ----
$d = $oeffnen(Kalenderlink::uebergabe($anna, $a, $kasten($a)['marke'])['code']);
check(array_keys($d) === $bsp['uebergabe_felder'], 'Felder der Übergabe: ' . json_encode(array_keys($d)));
check($d['vorgang'] === $a && $d['handy'] === '+491701234567' && $d['rueckruf'] === '01701234567' && $d['weg'] === 'sms' && $d['stimmt'] === false, 'Inhalt: ' . json_encode($d));
$i = $neu(['nummer' => '4711', 'telefon' => '030 1234567']);
$d = $oeffnen(Kalendertermin::uebergabe($anna, $i, $kasten($i)['marke'])['code']);
check($d['handy'] === '' && $d['rueckruf'] === '0301234567', 'Festnetz als Rückruf auch bei „Termin geben“, aber nie als Handynummer: ' . json_encode($d));

// ---- 4. Der Link gilt: Das Anliegen wartet unter „Später“ bis zum ersten Praxistag danach ----
$link($a); $holen();
$s = $stand($a);
check($s['link']['stand'] === 'wartet' && $s['wv']['tag'] === $danach && $danach > $bis && $s['wv']['grund'] === 'link' && $s['wv']['fuer'] === '' && $s['wv']['von_name'] === 'Anna Beispiel', 'Wiedervorlage: ' . json_encode($s['wv']));
$kurz = Wiedervorlage::datumKurz($bis);
check($taten($a) === ["hat den Terminlink geschickt, er gilt bis $kurz"], 'Zeile im Verlauf: ' . json_encode($taten($a), JSON_UNESCAPED_UNICODE));
$h = $html($a);
check(str_contains($h, '<strong>Terminlink geschickt</strong>, gilt bis ' . $kurz . ' Die SMS wird gleich verschickt.') && str_contains($h, 'data-tf-link-zurueck="' . $a . '"') && str_contains($h, 'data-frage="Link zurückziehen?"') && str_contains($h, 'steht das Anliegen am ' . Wiedervorlage::datumKurz($danach) . ' wieder oben.'), 'Zeile am Anliegen');
check(!str_contains($h, 'data-tg-link') && !str_contains($h, 'data-haupt') && !str_contains($h, 'tf-wv-hinweis"><svg') && str_contains($h, '· wartet auf Terminwahl</small>'), 'kein zweiter Link, die Zeiten sind ruhig, die Wiedervorlage steht nicht doppelt da');
wirft(fn() => Kalenderlink::uebergabe($anna, $a, $kasten($a)['marke']), 'zweiter Klick', 'Anna Beispiel hat gerade schon einen Terminlink geschickt, er gilt bis ' . $kurz . ' Es wurde nichts verschickt.');
$link($a, ['stand' => 'offen', 'sms' => 'gesendet']); $holen(); $holen();
check($stand($a)['link']['sms'] === 'gesendet' && count($taten($a)) === 1 && !str_contains($html($a), 'wird gleich verschickt'), 'SMS ist hinaus: keine zweite Zeile');
$link($a, ['fassung' => 1, 'stand' => 'fehler']); $holen();
check($stand($a)['link']['stand'] === 'offen', 'eine ältere Fassung ändert nichts');
check(Vorgaenge::inHand($stand($a)), 'wer auf den Patienten wartet, hat es in der Hand');

// ---- 5. Der Patient wählt: Der gewöhnliche Termin erledigt das Anliegen, gleich in welcher Reihenfolge ----
foreach ([true, false] as $zuerst) {
    $i = $neu(); $link($i, ['stand' => 'offen', 'sms' => 'gesendet']); $holen();
    $schritte = [static fn() => $link($i, ['stand' => 'gebucht', 'sms' => 'gesendet']), static fn() => $melden($i, ['wer' => 'Patient', 'sms' => 'fehler'])];
    foreach ($zuerst ? $schritte : array_reverse($schritte) as $x) { $x(); $holen(); }
    check(Vorgaenge::ort($i) === 'erledigt' && $stand($i)['wv'] === null && $stand($i)['link']['stand'] === 'gebucht', 'gewählt: erledigt, auch wenn die Bestätigung per SMS scheitert (er weiß es ja)');
    check($taten($i)[1] === 'hat den Termin ' . $wann('+3 days 10:30') . ' selbst gewählt', 'Verlauf: ' . json_encode($taten($i), JSON_UNESCAPED_UNICODE));
    check(!str_contains($html($i), 'tf-terminlink'), 'die Zeile zum Link ist weg');
    $melden($i, ['wer' => 'Patient', 'stand' => 'zurueck', 'sms' => 'keine']); $holen();
    check(Vorgaenge::ort($i) === 'offen' && $stand($i)['wv'] === null, 'Termin zurückgenommen: offen, ohne die Wiedervorlage des Links');
}

// ---- 6. Niemand wählt, oder die SMS kommt nicht an: wieder „Neu“, in Rot ----
foreach ([['abgelaufen', 'Der Patient hat keinen Termin gewählt.', '>kein Termin<'], ['fehler', 'Der Terminlink kam nicht an.</strong> Bitte anrufen.', '>unzustellbar<']] as [$was, $satz, $marke]) {
    $i = $neu(); Vorgaenge::uebernehmen($anna, $i); $link($i); $holen();
    check(Wiedervorlage::spaeter($stand($i)), 'wartet');
    $link($i, ['stand' => $was, 'sms' => $was === 'fehler' ? 'fehler' : 'gesendet']); $holen();
    $s = $stand($i);
    check($s['wv'] === null && $s['status'] === 'neu' && $s['bearbeiter'] === '' && Vorgaenge::reiter($s) === 'neu', "$was: wieder unter „Neu“: " . json_encode($s));
    $h = $html($i);
    check(str_contains($h, $satz) && str_contains($h, 'schlecht" id="tf-terminlink"') && str_contains($h, $marke) && !str_contains($h, 'data-tf-link-zurueck') && str_contains($h, 'data-tg-link'), "$was: rote Zeile, darunter wieder der Kasten");
    // Danach vergibt das Team selbst: Die rote Zeile ist erledigt
    $melden($i, ['sms' => 'keine']); $holen();
    check(!str_contains($html($i), 'tf-terminlink'), 'mit einem Termin ist die Zeile weg');
}
// Der Kalender bleibt stumm (abgeschaltet): Es kommt trotzdem wieder, behauptet aber nicht, was niemand weiß
$i = $neu(); $link($i, ['bis' => $tag(-3), 'stand' => 'offen']); $holen();
check($stand($i)['wv'] === null && Kalenderlink::vergeblich($stand($i)) === 'stumm' && str_contains($html($i), 'Der Terminlink galt bis ' . Wiedervorlage::datumKurz($tag(-3)) . '</strong> Vom Kalender kam kein Termin.'), 'Frist vorbei, keine Meldung');

// ---- 7. Eigene Wiedervorlage, Dringendes und Fragen beim Arzt bleiben, wo sie sind ----
$i = $neu(); Wiedervorlage::setzen($anna, $i, ['tag' => $tag(2)]);
$eigen = $stand($i)['wv'];
$link($i); $holen();
check($stand($i)['wv'] === $eigen && str_contains($html($i), 'tf-wv-hinweis'), 'eigene Wiedervorlage bleibt');
$link($i, ['stand' => 'abgelaufen']); $holen();
check($stand($i)['wv'] === $eigen, 'auch nach dem Ablauf');
$i = $neu(); Vorgaenge::dringend($i, true); $link($i); $holen();
check($stand($i)['wv'] === null && $stand($i)['link'] !== null, 'Dringendes bleibt oben');
$i = $neu(); Vorgaenge::ruecksprache($anna, $i, 'dra', $anna->personen(), 'Reicht die Sprechstunde?'); $link($i); $holen(); $link($i, ['stand' => 'abgelaufen']); $holen();
check($stand($i)['status'] === 'ruecksprache' && $stand($i)['wv'] === null, 'liegt beim Arzt: bleibt dort');

// ---- 8. Zurückgezogen, von Hand erledigt, unbrauchbar ----
$i = $neu(); $link($i, ['zeit' => time() - 60]); $holen(); $link($i, ['stand' => 'zurueck']); $holen();
check($stand($i)['wv'] === null && !str_contains($html($i), 'tf-terminlink') && str_contains($html($i), 'data-tg-link') && $taten($i)[1] === 'hat den Terminlink zurückgezogen', 'zurückgezogen: alles wie vorher');
$link($i); $holen();
check($stand($i)['link']['stand'] === 'wartet' && $stand($i)['wv']['grund'] === 'link' && count($taten($i)) === 3, 'danach geht ein neuer Link');
Vorgaenge::erledigen($anna, $i);
check($stand($i)['wv'] === null && Kalenderlink::unterwegs($stand($i)) && str_contains($html($i), 'data-tf-link-zurueck'), 'von Hand erledigt: Der Link gilt weiter und lässt sich zurückziehen');
$link($i, ['stand' => 'abgelaufen']); $holen();
check(Vorgaenge::ort($i) === 'erledigt' && !str_contains($html($i), 'tf-terminlink'), 'der Ablauf öffnet es nicht wieder');
$i = $neu();
foreach (['{', '[]', json_encode(['format' => 2, 'vorgang' => $i] + $bsp['standdatei']), json_encode(['vorgang' => 'anderes'] + $bsp['standdatei'])] as $roh) { $link($i, [], $roh); $holen(); check($stand($i)['link'] === null, "unbrauchbar: $roh"); }
foreach ([['bis' => '9999-12-31'], ['bis' => $tag(63)], ['bis' => $tag(-1) . "\n"], ['fassung' => null]] as $x) { $link($i, $x); $holen(); check($stand($i)['link'] === null && $stand($i)['wv'] === null, 'unbrauchbar, das Anliegen bleibt oben: ' . json_encode($x)); }
$link('20260101_000000_hand-00000000ffff'); $holen();
Kalendertermin::$austausch = "$dir/fehlt"; check(Kalenderlink::einsammeln($anna) === 0, 'ohne Kalender'); Kalendertermin::$austausch = "$dir/kalender";

// ---- 8b. Halbes und Widersprüchliches vom Kalender: Nichts verschwindet, nichts bleibt fälschlich stehen ----
$i = $neu(); $link($i, ['stand' => 'offen', 'sms' => 'fehler']); $holen();
check($stand($i)['wv'] === null && str_contains($html($i), 'kam nicht an'), 'SMS gescheitert, der Link steht noch auf offen: niemand wartet umsonst');
$i = $neu(); Wiedervorlage::setzen($anna, $i, ['tag' => $tag(20)]); $link($i); $holen(); $link($i, ['stand' => 'fehler', 'sms' => 'fehler']); $holen();
check($stand($i)['wv'] === null && str_contains($html($i), '>unzustellbar<'), 'nicht angekommen: wartet auch nicht auf den eigenen Tag');
check(!str_contains($html($i), 'data-haupt') && preg_match('/<button class="primary mit-icon"[^>]*title="[^"]* anrufen"/', $html($i)) === 1, 'nicht angekommen: Anrufen ist der Hauptschritt, nicht die nächste SMS');
Wiedervorlage::setzen($anna, $i, ['tag' => $tag(1)]); $link($i, ['stand' => 'fehler', 'sms' => 'fehler', 'wer' => 'Anna B.']); $holen();
check($stand($i)['wv']['tag'] === $tag(1), 'dieselbe Nachricht noch einmal ändert daran nichts');
$i = $neu(); $link($i); $holen(); $link($i, ['stand' => 'abgelaufen']); $holen(); Vorgaenge::uebernehmen($carla, $i); $link($i, ['stand' => 'abgelaufen', 'sms' => 'gesendet']); $holen();
check($stand($i)['bearbeiter'] === 'carla', 'wer sich schon kümmert, behält das Anliegen');
$i = $neu(); $link($i, ['stand' => 'offen']); $holen(); $link($i, ['stand' => 'gebucht']); $holen();
check($stand($i)['wv'] === null && str_contains($html($i), 'Der Patient hat einen Termin gewählt.</strong> Bitte im Kalender nachsehen') && str_contains($html($i), '>hat gewählt<') && !str_contains($html($i), 'schlecht"'), 'gewählt, aber der Termin fehlt noch: steht da');
check(str_contains($html($i), '<a href="/kalender/">Im Kalender öffnen</a>') && !str_contains($html($i), 'data-tf-tg') && !str_contains((string)strstr((string)strstr($html($i), '<div class="tf-aktionen'), 'tf-mehr', true), '"primary'), 'kein zweiter Termin mit einem Klick');
wirft(fn() => Kalenderlink::uebergabe($anna, $i, $kasten($i)['marke']), 'kein zweiter Link', 'nichts verschickt');
$melden($i, ['wer' => 'Patient', 'sms' => 'gesendet']); $holen();
check(Vorgaenge::ort($i) === 'erledigt' && !str_contains($html($i), 'tf-terminlink'), 'kommt er nach, ist alles gut');
$i = $neu(); $link($i, ['stand' => 'offen']); $holen(); $melden($i, ['wer' => 'Patient', 'sms' => 'gesendet']); $holen();
check($stand($i)['link']['stand'] === 'gebucht' && Vorgaenge::ort($i) === 'erledigt' && !str_contains($html($i), 'tf-terminlink'), 'nur der Termin kam: Der Link ist damit verbraucht');
$melden($i, ['wer' => 'Patient', 'stand' => 'abgesagt', 'sms' => 'keine']); $holen();
check(str_contains($html($i), 'abgesagt vom Patienten.') && !str_contains($html($i), 'tf-terminlink'), 'sagt der Patient ab, steht es am Anliegen');
$i = $neu(); $link($i, ['zeit' => time() - 9]); $holen(); $link($i, ['stand' => 'abgelaufen', 'zeit' => time() - 9]); $holen(); $melden($i, ['sms' => 'keine']); $holen(); $melden($i, ['stand' => 'abgesagt', 'sms' => 'keine']); $holen();
check(!str_contains($html($i), 'keinen Termin gewählt') && str_contains($html($i), 'abgesagt von Anna Beispiel'), 'später doch vergeben und abgesagt: Der alte Link ist kein Thema mehr');
$i = $neu(); $link($i, ['zeit' => time() - 9]); $holen(); $link($i, ['stand' => 'abgelaufen', 'zeit' => time() - 9]); $holen(); $melden($i, ['sms' => 'keine']); $holen(); $melden($i, ['stand' => 'zurueck', 'sms' => 'keine']); $holen();
check(str_contains($html($i), 'keinen Termin gewählt'), '„Rückgängig“ beim Termin: wieder wie davor');
$i = $neu(); $link($i); $holen(); $link($i, ['stand' => 'abgelaufen']); $holen(); Vorgaenge::ruecksprache($anna, $i, 'dra', $anna->personen(), 'Was nun?');
check(!str_contains($html($i, $dra), '>kein Termin<') && str_contains($html($i, $dra), '>für Sie<'), 'beim Arzt zählt dessen Marke');

// ---- 8c. Der Arzt fällt aus („still“, Format wie termine/): nur ein Vermerk, der Kalender führt seine eigene Liste ----
check(Kalendertermin::ausStand($bsp['termin_ausfall'])['still'] === true, 'Beispiel wird gelesen');
foreach (['abgesagt', 'zurueck'] as $was) {
    $i = $neu(); $melden($i); $holen();
    check(Vorgaenge::ort($i) === 'erledigt', 'vergeben');
    $melden($i, ['stand' => $was, 'still' => true]); $holen(); $melden($i, ['stand' => $was, 'still' => true, 'sms' => 'gesendet']); $holen();
    check(Vorgaenge::ort($i) === 'erledigt' && array_slice($taten($i), 1) === ['hat eingetragen: Termin ' . $wann('+3 days 10:30') . ' entfällt, wird im Kalender geklärt'], "$was, still: ein Vermerk, bleibt erledigt: " . json_encode($taten($i), JSON_UNESCAPED_UNICODE));
    $melden($i); $holen();
    check(Vorgaenge::ort($i) === 'erledigt' && str_ends_with($taten($i)[2], 'zurückgeholt'), 'Ausfall zurückgenommen: Der Termin steht wieder');
}
$i = $neu(); $melden($i, ['sms' => 'keine']); $holen(); $melden($i, ['stand' => 'abgesagt', 'sms' => 'keine', 'still' => true]); $holen();
check(Vorgaenge::ort($i) === 'offen' && str_contains($html($i), '</strong> entfällt, wird im Kalender geklärt.'), 'noch offenes Anliegen: die Zeile sagt es');
foreach (['ja', 1, null] as $x) check(Kalendertermin::ausStand(['termin' => 1, 'fassung' => 1, 'beginn' => 1, 'stand' => 'abgesagt', 'still' => $x])['still'] === false, 'nur true zählt');
check(Kalendertermin::ausStand(['termin' => 1, 'fassung' => 1, 'beginn' => 1, 'stand' => 'gebucht', 'still' => true])['still'] === false, 'ein Termin, der gilt, ist nie still');

// ---- 9. Zusammengelegt: Der Link wandert mit ----
$auf = Vorgaenge::aufgelegtAnlegen($anna, '+491701234567', time(), false);
$ziel = $neu(); $link($auf, ['stand' => 'offen']); $holen();
Vorgaenge::zusammenlegen($auf, $ziel, $anna);
check($stand($ziel)['link']['vorgang'] === $auf && str_contains($html($ziel), 'data-tf-link-zurueck="' . $auf . '"'), 'der Kalender führt ihn weiter zum ersten Anliegen');
$link($auf, ['stand' => 'abgelaufen']); $holen();
check($stand($ziel)['link']['stand'] === 'abgelaufen' && str_contains($html($ziel), 'keinen Termin gewählt'), 'der Ablauf kommt am Ziel an');
$link($ziel, ['fassung' => 1]); $holen();
check($stand($ziel)['link']['vorgang'] === $ziel && $stand($ziel)['link']['stand'] === 'wartet', 'ein neuer Link am Ziel zählt, auch wenn seine Fassung kleiner ist');
$link($auf, ['stand' => 'erledigt', 'zeit' => time() + 5]); $holen();
check($stand($ziel)['link']['vorgang'] === $ziel && $stand($ziel)['link']['stand'] === 'wartet', 'Nachzügler vom alten ändern nichts mehr');

// ---- 9b. Viele Browser lesen gleichzeitig, während der Kalender schreibt: jede Zeile einmal, am Ende der letzte Stand ----
$i = $neu(); $holen();
$lese = '$_SERVER = ' . var_export($umgebung('anna'), true) . ' + $_SERVER; require ' . var_export(dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php', true) . '; require ' . var_export(dirname(__DIR__) . '/src/bootstrap.php', true)
    . '; $k = new PraxisherzModul("telefon", $_SERVER, ' . var_export("$dir/verbindungen", true) . ', ' . var_export("$dir/schluessel", true) . '); $ende = microtime(true) + 1.5; while (microtime(true) < $ende) { PraxisherzTelefon\\Kalenderlink::einsammeln($k); PraxisherzTelefon\\Kalendertermin::einsammeln($k); usleep(2000); }';
$leser = [];
for ($n = 0; $n < 4; $n++) $leser[] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $lese], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $rohre[$n], null, ['PRAXISHERZ_TELEFON_KALENDER' => "$dir/kalender", 'PRAXISHERZ_TELEFON_TASKS' => "$dir/tasks", 'PRAXISHERZ_TELEFON_PERSONAL' => "$dir/personal", 'PRAXISHERZ_AUSTAUSCH' => "$dir/dokumente", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PATH' => '/usr/bin:/bin']);
usleep(300000);
foreach ([[], ['stand' => 'offen'], ['stand' => 'offen', 'sms' => 'gesendet'], ['stand' => 'zurueck'], ['stand' => 'wartet', 'wer' => 'Carla Muster'], ['stand' => 'offen', 'wer' => 'Carla Muster', 'sms' => 'gesendet']] as $x) { $link($i, $x); usleep(60000); }
$melden($i, ['wer' => 'Patient', 'sms' => 'wartet']); $link($i, ['stand' => 'gebucht']);
foreach ($leser as $p) check(proc_close($p) === 0, 'Leser ohne Fehler');
$holen();
check(Vorgaenge::ort($i) === 'erledigt' && $stand($i)['link']['stand'] === 'gebucht', 'letzter Stand gilt');
$zeilen = array_values(array_map(static fn($x) => $x['name'] . ' ' . $x['text'], array_filter($eins($i)['kommentare'], static fn($x) => ($x['art'] ?? '') === 'tat' && str_contains($x['text'], 'Termin'))));
check($zeilen === array_values(array_unique($zeilen)) && end($zeilen) === 'Patient hat den Termin ' . $wann('+3 days 10:30') . ' selbst gewählt', 'keine Zeile doppelt: ' . json_encode($zeilen, JSON_UNESCAPED_UNICODE));

// ---- 10. Seiten: geglaubt wird nur dem Kalender ----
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
$senden = static fn(string $aktion, string $id, array $mehr = [], string $login = 'anna'): string => $seite('/telefon/?bereich=neu&id=' . $id, ['aktion' => $aktion, 'praxisherz-csrf' => str_repeat('c', 32), 'id' => $id] + $mehr, null, 'vorgaenge,patienten', $login);
$i = $neu();
$mk = $kasten($i)['marke'];
$frage = ['id' => $i, 'marke' => $mk, 'zweck' => 'link'];
check(str_contains($seite('/telefon/termin-uebergabe', [], $frage, 'ruecksprache'), '#CODE=403'), 'Übergabe nur mit Recht „Anliegen“');
$o = json_decode(explode("\n#CODE", $seite('/telefon/termin-uebergabe', [], $frage))[0], true);
check(array_keys($o) === ['code', 'kennung'] && $oeffnen($o['code'])['vorgang'] === $i, 'der Browser bekommt nur den Code');
$o = $senden('vorgang-link', $i);
check(str_contains($o, 'Vom Kalender ist kein Terminlink da') && $stand($i)['link'] === null, 'der Browser behauptet nur');
$link($i);
$o = $senden('vorgang-link', $i);
check(str_contains($o, 'Der Terminlink wird gleich verschickt und gilt bis ' . $kurz . ' Das Anliegen liegt so lange unter „Später“.') && preg_match('/data-rueck="\d+" data-tf-link-zurueck="' . $i . '"/', $o) === 1, 'Meldung mit „Rückgängig“');
$o = $seite('/telefon/termin-uebergabe', [], $frage);
check(str_contains($o, '#CODE=409') && str_contains($o, 'schon einen Terminlink'), 'zweiter Link abgelehnt');
check(preg_match('/data-rueck="\d+" data-tf-link-zurueck/', $senden('vorgang-link', $i, [], 'carla')) === 0, '„Rückgängig“ nur für die Person, die ihn geschickt hat');
check(str_contains($senden('vorgang-link-zurueck', $i), 'Nicht sicher, ob der Terminlink zurückgezogen ist') && Kalenderlink::unterwegs($stand($i)), 'ohne den Kalender ändert „Zurückziehen“ nichts');
$link($i, ['stand' => 'zurueck', 'sms' => 'wartet']);
$o = $senden('vorgang-link-zurueck', $i);
check(str_contains($o, 'Zurückgezogen. Es ging keine SMS hinaus.') && $stand($i)['wv'] === null, 'rechtzeitig zurückgenommen');
$link($i); $holen(); $link($i, ['stand' => 'zurueck', 'sms' => 'gesendet']);
check(str_contains($senden('vorgang-link-zurueck', $i), 'Zurückgezogen. Der Link in der SMS gilt nicht mehr.'), 'später zurückgezogen');
$link($i); $holen(); $link($i, ['stand' => 'gebucht', 'sms' => 'gesendet']);
check(str_contains($senden('vorgang-link-zurueck', $i), 'Der Patient hat gerade einen Termin gewählt.'), 'der Patient war schneller');
$merk = json_decode((string)file_get_contents("$dir/daten/kalenderlinks.json"), true);
check(is_array($merk) && !array_filter($merk, static fn($x) => preg_match('/^\d+:\d+$/D', $x) !== 1), 'Merkdatei ohne Patientendaten: nur Kennungen und Dateistände');
echo "Telefon: Terminlink am Anliegen bestanden\n";
