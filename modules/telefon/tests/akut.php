<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Rund um Mitternacht in einer Zeitzone rechnen, in der gerade kein Tag wechselt: „heute“ muss den ganzen Test über derselbe Tag sein.
if (date('Y-m-d', time() - 600) !== date('Y-m-d', time() + 9000)) date_default_timezone_set('Asia/Tokyo');
// Modul telefon: Akuttermin aus dem Telefonmenü am Anliegen, Zuordnung an den Kalender, Zustand, Texte, Hörprobe. Kalender und Anlage sind nachgestellt;
// den Ablauf am Telefon prüft test_akut.py. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Akut, AkutAnsicht, Anlage, Anrufer, Ansicht, Einfach, Kalendertermin, Rueckfragen, Sofort, Verzeichnis, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text): void {
    try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $text), "$msg (Meldung: {$e->getMessage()})"); return; }
    check(false, $msg);
}

$dir = sys_get_temp_dir() . '/tf-akut-' . bin2hex(random_bytes(4));
$menue = "$dir/kalender/menue";
foreach (['daten/whisper', 'daten/piper/venv/bin', 'daten/asterisk/run', 'daten/kienzlefon/run', 'daten/kienzlefon/akut', 'daten/kienzlefon/einfach', 'schluessel', 'patienten', 'tasks', 'personal', 'dokumente', 'kalender/termine', 'kalender/menue/auftraege', 'kalender/menue/patient'] as $o) mkdir("$dir/$o", 0770, true);
$sp = "$dir/daten/kienzlefon/spool";
foreach (['recording', 'queue', 'processing', 'ready', 'error'] as $o) mkdir("$sp/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Wiedervorlage::$austausch = "$dir/tasks"; Rueckfragen::$austausch = "$dir/personal"; Vorgaenge::$austauschHomepage = Vorgaenge::$austauschDokumente = "$dir/dokumente"; Kalendertermin::$austausch = "$dir/kalender";
$apps = rawurlencode(json_encode(['apps' => ['/telefon/' => 'Telefon', '/kalender/' => 'Kalender'], 'ids' => ['/telefon/' => 'telefon', '/kalender/' => 'kalender']]));
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => rawurlencode('Carla Beispiel'), 'PRAXISHERZ_CSRF' => str_repeat('c', 32), 'PRAXISHERZ_MENUE' => $apps], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
zentral("$dir/patienten", static function ($z) {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'nummer' => '4711', 'handy' => '0170 1234567', 'tel' => ['0170 1234567']], 'patient');
    $z::speichern(0, ['vorname' => 'Petra', 'nachname' => 'Probe', 'geburt' => '03.04.1960', 'nummer' => '4712'], 'patient');
});
Anrufer::einstellungenSpeichern(true, false, false);
Vorgaenge::schluesselSicherstellen($k);

// ---- Prüfdatei: dieselben Bytes wie der Kalender und lib/kzf_akut.py
$b = json_decode((string)file_get_contents(__DIR__ . '/menue-beispiel.json'), true);
$roh = static fn(string $s): string => sodium_base642bin($s, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
foreach ($b['huellen'] as $name => $h) {
    [, $art, $datei] = explode('|', $h['aad']);
    $x = Akut::versiegeln($h['klartext'], $roh($b['kalender']['pk']), $art, $datei, $roh($h['esk']), $roh($h['huelle']['nonce']));
    ksort($x); ksort($h['huelle']);
    check($x === $h['huelle'], "Hülle $name");
}
file_put_contents("$menue/schluessel.json", json_encode($b['dateien']['schluessel.json']));
/** Nachgestellter Kalender: Zuordnung öffnen; null = keine da */
$zuordnung = static function (string $id, bool $weg = true) use ($menue, $b, $roh): ?array {
    clearstatcache();
    $f = "$menue/patient/$id.json";
    if (!is_file($f)) return null;
    check((fileperms($f) & 0777) === 0660, 'Zuordnung 0660');
    $h = json_decode((string)file_get_contents($f), true);
    $epk = $roh($h['epk']);
    $s = hash_hkdf('sha256', sodium_crypto_scalarmult($roh($b['kalender']['geheim']), $epk), 32, 'praxisherz-menue-v1', $epk . $roh($b['kalender']['pk']));
    if ($weg) unlink($f);
    return json_decode((string)sodium_crypto_aead_chacha20poly1305_ietf_decrypt($roh($h['ct']), "praxisherz-menue-v1|patient|$id", $roh($h['nonce']), $s), true);
};

// ---- Anrufe, wie sie kzf_akut.py in die Warteschlange legt
$wav = static fn(float $s): string => 'RIFF' . pack('V', 36 + (int)($s * 16000)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', (int)($s * 8000) * 2) . str_repeat("\x10\x20", (int)($s * 8000));
$nr = 0;
$anruf = static function (?array $akut, string $telefon = '01701234567', float $sek = 3.0) use ($sp, $wav, &$nr): string {
    $id = date('Ymd_His', time() - 60) . '_' . sprintf('%06d', ++$nr);
    mkdir("$sp/queue/$id/audio", 0700, true);
    foreach (['name', 'grund'] as $d) file_put_contents("$sp/queue/$id/audio/$d.wav", $wav($sek / 2));
    $a = static fn(string $feld, string $d): array => ['feld' => $feld, 'datei' => "audio/$d.wav", 'status' => 'recorded', 'transkript' => '', 'versuche' => 0, 'transkribieren' => true, 'datei_vorhanden' => true];
    file_put_contents("$sp/queue/$id/call.json", json_encode(['typ' => 'termin', 'id' => $telefon, 'telefon' => $telefon, 'vorname' => '', 'nachname' => '', 'geburtsdatum' => '', 'grund' => '',
        '_kienzlefon' => ['vorgang_id' => $id, 'erstellt_am' => date('c', time() - 60), 'ivr_kategorie' => 'termin', 'abschluss' => 'abgeschlossen', 'errors' => [], 'audio' => [$a('nachname', 'name'), $a('grund', 'grund')]] + ($akut !== null ? ['akut' => $akut] : [])]));
    return $id;
};
$leer = static function (string $id) use ($sp): void {          // Worker: nichts zu verstehen
    $r = json_decode((string)file_get_contents("$sp/queue/$id/call.json"), true);
    foreach ($r['_kienzlefon']['audio'] as &$a) $a['status'] = 'empty';
    unset($a);
    file_put_contents("$sp/queue/$id/call.json", json_encode($r));
    rename("$sp/queue/$id", "$sp/ready/$id");
};
$beginn = time() + 7200;
$akut = static fn(string $stand, bool $gesagt = true, bool $sms = true): array => ['stand' => $stand, 'beginn' => $stand === 'wunsch' ? 0 : $beginn, 'gesagt' => $gesagt, 'sms' => $sms];
$fassung = 1000;
$melden = static function (string $id, array $x = []) use ($dir, &$fassung, $beginn): void {
    $d = $x + ['format' => 1, 'fassung' => ++$fassung, 'vorgang' => $id, 'termin' => 12, 'beginn' => $beginn, 'stand' => 'gebucht', 'sms' => 'gesendet', 'wer' => 'Patient', 'zeit' => time(), 'fuer' => '', 'menue' => true];
    file_put_contents("$dir/kalender/termine/.neu", json_encode($d)); rename("$dir/kalender/termine/.neu", "$dir/kalender/termine/$id.json");
};
$eins = static function (string $id) use ($k): ?array { Vorgaenge::liste($k, 'neu'); Kalendertermin::einsammeln($k); return Vorgaenge::eins($k, $id); };
$seite = static function (string $id) use ($k, $eins): string {
    $v = $eins($id);
    $g = Vorgaenge::gewaehlt($k, $v);
    return Ansicht::start([$v], 'neu', Vorgaenge::anzahl(), $v, ['csrf' => 'tok', 'ich' => 'carla', 'waehlen' => true, 'patienten' => Verzeichnis::zumAnliegen($v['daten']), 'verzeichnis' => true, 'darf_waehlen_patient' => true, 'gewaehlt' => $g, 'kalender' => Kalendertermin::pfad($k),
        'kasten' => Kalendertermin::kasten($k, $v), 'zugeordnet' => Sofort::patient($k, $v), 'aerzte' => [], 'fertig' => Sofort::angebote($k, $v), 'sms' => ['bereit' => true, 'stand' => []]], null, null);
};
$text = static fn(string $h): string => trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $h)), ENT_QUOTES)));
$uhr = date('H:i', $beginn) . ' Uhr';

// ---- 1. Gebucht: Die Standdatei liegt vor dem Anliegen (der Anruf läuft noch) und kommt trotzdem an
$a = date('Ymd_His', time() - 60) . '_' . sprintf('%06d', $nr + 1);
$melden($a);
touch("$dir/kalender/termine/$a.json", time() - 30);      // schon älter: würde sonst als gelesen gemerkt
Kalendertermin::einsammeln($k); Kalendertermin::einsammeln($k);
check($anruf($akut('gebucht')) === $a, 'Kennung');
$v = $eins($a);
check($v['ort'] === 'offen' && Vorgaenge::typText($v) === 'Termin · Akut' && Akut::termin($v['stand']) !== null && $v['stand']['erledigt'] === null, 'Termin am Anliegen, es bleibt offen');
check(Akut::ohneNamen($v) && Kalendertermin::unbekannt($v['stand']) && !$v['stand']['dringend'] && $zuordnung($a) === null, 'noch ohne Namen, nichts von selbst zugeordnet');
$h = $seite($a); $t = $text($h);
check(str_contains($t, "Akuttermin heute, $uhr gebucht") && str_contains($t, 'am Telefon selbst gewählt · SMS verschickt') && str_contains($t, 'Bitte Aufnahme anhören und den Patienten zuordnen, dann steht der Name im Kalender.'), 'Kasten: ' . $t);
check(str_contains($t, 'Passt: Max Mustermann, geb. 01.04.1970'), 'wer passt: ' . $t);
check(preg_match('/name="zuordnen" value="4711"[^>]*><button class="primary[^>]*>.{0,400}Zuordnen und erledigt/s', $h) === 1, 'Hauptknopf „Zuordnen und erledigt“');
check(substr_count($h, 'value="vorgang-erledigt"') === 1 && str_contains($h, 'data-loeschen="Im Kalender steht noch kein Name. Trotzdem?"') && !str_contains($h, 'In den Papierkorb?'), 'kein dritter Knopf, Rückfrage beim Löschen');
check(str_contains($h, '/kalender/?tag=' . date('Y-m-d', $beginn) . '&amp;id=12#t12') && !str_contains($h, 'data-tf-tg') && Kalendertermin::kasten($k, $v) === null, 'Weg in den Kalender, kein zweiter Termin am Anliegen');
check(str_contains(implode('|', array_column($v['kommentare'], 'text')), 'am Telefon selbst gewählt'), 'steht unter „Bearbeitung“');

// ---- 2. Zuordnen: gewählt, geändert, aufgehoben, von Hand
Vorgaenge::patientWaehlen($k, $a, '4711');
$x = $zuordnung($a);
check($x !== null && [$x['format'], $x['vorgang'], $x['patient'], $x['wer']] === [1, $a, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 'Carla Beispiel'] && abs($x['fassung'] / 1000 - time()) < 5, 'Zuordnung: ' . json_encode($x));
$v = $eins($a);
check($v['ort'] === 'offen' && Akut::zugeordnet($v['stand']) && !Akut::ohneNamen($v), 'zugeordnet, bleibt offen');
$h = $seite($a);
check(!str_contains($h, 'Zuordnen und erledigt') && !str_contains($h, 'kein Name') && preg_match('/<button class="primary mit-icon" type="submit">.{0,300}Erledigt/s', $h) === 1 && !str_contains($text($h), 'wird noch'), 'danach nur noch „Erledigt“');
$f1 = $x['fassung'];
Vorgaenge::patientWaehlen($k, $a, '4712');
Vorgaenge::patientWaehlen($k, $a, '4711');      // zwei in einer Sekunde: die Fassung steigt
$x = $zuordnung($a, false);
check($x['patient']['nummer'] === '4711' && $x['fassung'] > $f1, 'geändert');
touch("$menue/patient/$a.json", time() - 200);
check(str_contains($text($seite($a)), 'Der Name wird noch an den Kalender übertragen.'), 'liegt sie länger als zwei Minuten, steht es da');
Vorgaenge::patientWaehlen($k, $a, '');
$x2 = $zuordnung($a);
check($x2['patient'] === null && $x2['fassung'] > $x['fassung'] && Akut::ohneNamen($eins($a)), 'Wahl aufgehoben: wieder ohne Namen');
Vorgaenge::handSetzen($k, $a, '', 'Erika Maria Neu');
check($zuordnung($a)['patient'] === ['nummer' => '', 'vorname' => 'Erika Maria', 'nachname' => 'Neu', 'geburtsdatum' => ''] && !Akut::ohneNamen($eins($a)), 'Name von Hand zählt');
Vorgaenge::patientWaehlen($k, $a, '4711');
$zuordnung($a);
Vorgaenge::abschliessen($k, $a, 'erledigt', 0);
check($eins($a)['ort'] === 'erledigt' && $zuordnung($a) === null, 'erledigt');

// ---- 3. Der Kalender ist gerade nicht erreichbar: nachgeholt mit dem nächsten Lauf
$c = $anruf($akut('gebucht'));
$melden($c);
$eins($c);
rename("$menue/patient", "$menue/weg");
Vorgaenge::patientWaehlen($k, $c, '4711');
check(str_contains($text($seite($c)), 'Der Name wird noch an den Kalender übertragen.'), 'steht am Anliegen');
rename("$menue/weg", "$menue/patient");
Akut::melden($k);
check($zuordnung($c)['patient']['nummer'] === '4711' && !Akut::wartet($c), 'nachgeholt');
Akut::melden($k);
check($zuordnung($c) === null, 'einmal genügt');

// ---- 4. Verlegt, abgesagt: nie von selbst erledigt; danach gewöhnliche Anzeige
$melden($c, ['stand' => 'verlegt', 'wer' => 'Anna Muster', 'beginn' => $beginn + 600]);
$v = $eins($c);
check($v['ort'] === 'offen' && str_contains($text($seite($c)), 'Akuttermin heute, ' . date('H:i', $beginn + 600) . ' Uhr (verlegt)'), 'verlegt, bleibt offen');
$melden($c, ['stand' => 'abgesagt', 'wer' => 'Anna Muster', 'beginn' => $beginn + 600]);
$h = $seite($c);
check($eins($c)['ort'] === 'offen' && str_contains($text($h), 'abgesagt von Anna Muster') && !str_contains($h, 'tf-akut'), 'abgesagt');

// ---- 5. Aufgelegt, bevor die Zeit angesagt war
$d = $anruf($akut('gebucht', false, false), '0301239999');
$melden($d, ['sms' => 'keine']);
$v = $eins($d);
$h = $seite($d);
check($v['stand']['dringend'] && !Kalendertermin::weiss($v['stand']['termin']) && str_contains($h, 'tf-akut schlecht') && str_contains($text($h), 'Hat aufgelegt, bevor die Zeit angesagt war. Bitte anrufen.'), 'ohne SMS: anrufen: ' . $text($h));
check(preg_match('/<button class="primary mit-icon" type="submit" title="[^"]*anrufen">/', $h) === 1 && substr_count($h, 'class="primary mit-icon" type="submit"') === 1 && str_contains($h, 'data-frage="Im Kalender steht noch kein Name. Trotzdem?"'), 'Anrufen ist der eine Hauptknopf');
$e = $anruf($akut('gebucht', false, true));
$melden($e);
$h = $seite($e);
check(!$eins($e)['stand']['dringend'] && str_contains($text($h), 'Hat aufgelegt, bevor die Zeit angesagt war.') && !str_contains($text($h), 'Bitte anrufen') && !str_contains($h, 'tf-akut schlecht'), 'mit SMS weiß er es');
$melden($d, ['sms' => 'keine', 'fassung' => ++$fassung]);
check(($eins($d)['stand']['termin']['ungesagt'] ?? false) === true, 'bleibt auch mit neuer Fassung');
$f = $anruf($akut('gebucht', true, false), '0301239998');
$melden($f, ['sms' => 'keine']);
$h = $seite($f);
check(str_contains($text($h), 'keine SMS') && str_contains($text($h), 'Die Zeit wurde am Telefon angesagt.') && !str_contains($h, 'tf-akut schlecht') && str_contains($h, 'data-frage='), 'Festnetz: angesagt, niemand passt');

// ---- 6. Unklar, abgebrochen, weg, nur gewünscht
$g = $anruf($akut('unklar', false, false));
$h = $seite($g); $v = $eins($g);
check($v['stand']['dringend'] && str_contains($text($h), 'Bitte im Kalender nachsehen, ob der Termin steht.') && !str_contains($text($h), 'gebucht') && str_contains($h, '/kalender/?tag=') && !str_contains($h, 'Zuordnen und erledigt') && Kalendertermin::kasten($k, $v) === null, 'unklar: ' . $text($h));
$melden($g, ['sms' => 'wartet']);
check(str_contains($text($seite($g)), "Akuttermin heute, $uhr gebucht") && str_contains($text($seite($g)), 'SMS wird gleich verschickt'), 'kommt der Termin doch, zeigt ihn das Anliegen von selbst');
foreach (['abgebrochen' => "Kein Termin gebucht Wollte heute, $uhr, hat vorher aufgelegt.", 'weg' => "Wollte heute, $uhr. Die Zeit war nicht mehr frei.", 'wunsch' => 'Möchte einen Akuttermin.'] as $stand => $satz) {
    $i = $anruf($akut($stand, false, false));
    $h = $seite($i); $v = $eins($i);
    check(str_contains($text($h), $satz) && !$v['stand']['dringend'] && Vorgaenge::typText($v) === 'Termin · Akut' && !str_contains($h, 'kein Name') && Kalendertermin::kasten($k, $v) !== null, "$stand: " . $text($h));
    Vorgaenge::patientWaehlen($k, $i, '4711');
    check($zuordnung($i) === null, "$stand: ohne Termin keine Zuordnung");
}

// ---- 7. Leere oder kurze Aufnahme: Mit Termin verschwindet ein Anruf nie
$kurz = $anruf($akut('gebucht'), '01701234567', 0.4);
check(!Vorgaenge::ohneTon("$sp/queue/$kurz") && $eins($kurz) !== null, 'kurz, aber gebucht: da');
foreach (['gebucht', 'unklar'] as $stand) {
    $i = $anruf($akut($stand));
    $eins($i);
    if ($stand === 'gebucht') Vorgaenge::dringend($i, false);
    $leer($i);
    check($eins($i) !== null && $eins($i)['stand']['umwandlung'] === 'leer', "$stand: bleibt mit leerer Aufnahme");
}
foreach (['weg', null] as $stand) {
    $i = $anruf($stand === null ? null : $akut($stand));
    $eins($i);
    $leer($i);
    check($eins($i) === null, 'ohne Termin wie bisher');
}

// ---- 8. Ein gewöhnlicher Anruf und ein Termin vom Team: unverändert
$i = $anruf(null);
check(Vorgaenge::typText($eins($i)) === 'Termin' && !str_contains($seite($i), 'tf-akut') && $eins($i)['stand']['zuordnung'] === null, 'gewöhnlicher Terminwunsch');
$melden($i, ['menue' => null, 'wer' => 'Anna Muster']);
$v = $eins($i);
check($v['ort'] === 'erledigt' && !array_key_exists('menue', $v['stand']['termin']), 'Termin vom Team erledigt das Anliegen wie bisher');
$n = Vorgaenge::anlegen($k, ['name' => 'Max Mustermann', 'art' => 'termin', 'text' => 'x']);
Vorgaenge::patientWaehlen($k, $n, '4711');
check($zuordnung($n) === null, 'andere Anliegen gehen den Kalender nichts an');
// Standdatei ohne Anliegen (endgültig gelöscht), Termin vorbei: gelesen, nicht ewig wieder
$weg = date('Ymd_His', time() - 90000) . '_999999';
$melden($weg, ['beginn' => time() - 60]);
touch("$dir/kalender/termine/$weg.json", time() - 30);
Kalendertermin::einsammeln($k);
check(isset(json_decode((string)file_get_contents("$dir/daten/kalendertermine.json"), true)[$weg]), 'vorbei: gemerkt');

// ---- 9. Zustand für den Kalender
$cfg = ['kienzlefon' => ['aktiv' => true, 'tts' => 'piper']] + Anlage::laden();
$sichern = static function (array $c) use ($dir): void { file_put_contents("$dir/daten/anlage.json", json_encode($c)); };
$stand = static function () use ($k, $menue): string {
    Akut::melden($k);
    clearstatcache();
    check((fileperms("$menue/telefon.json") & 0777) === 0660, 'telefon.json 0660');
    $d = json_decode((string)file_get_contents("$menue/telefon.json"), true);
    check(array_keys($d) === ['format', 'zeit', 'stand'] && $d['format'] === 1 && abs($d['zeit'] - time()) < 5, 'telefon.json');
    return $d['stand'];
};
$sichern(['kienzlefon' => ['aktiv' => false]] + $cfg);
check($stand() === 'ablauf', 'Sprachmenü aus');
$sichern(['kienzlefon' => ['einfach' => ['an' => false]] + $cfg['kienzlefon']] + $cfg);
check($stand() === 'ablauf', 'ausführliches Menü');
$sichern(['kienzlefon' => ['einfach' => ['tasten' => ['termin' => '']]] + $cfg['kienzlefon']] + $cfg);
check($stand() === 'taste', 'keine Taste');
$sichern($cfg);
check($stand() === 'stimme' && !is_file("$dir/daten/kienzlefon/auftrag.json"), 'keine Stimme');
foreach (array_keys(Akut::TEXTE) as $x) foreach (['ulaw', 'wav'] as $e) file_put_contents("$dir/daten/kienzlefon/akut/$x.$e", 'x');
check($stand() === 'aufnahme', 'keine Stimme, aber alles gesprochen: das genügt');
file_put_contents("$dir/daten/whisper/bereit.json", '{}');
file_put_contents("$dir/daten/kienzlefon/run/whisper-health.json", json_encode(['status' => 'ready', 'heartbeat_epoch' => time(), 'updated_at' => date('c'), 'timestamp' => time()]));
if (!Anlage::whisperLaeuft()) check(false, 'Herzschlag im Test');
touch("$dir/daten/kienzlefon/run/akut-ordner");
check($stand() === 'ordner', 'Ordner nicht beschreibbar');
touch("$dir/daten/asterisk/run/asterisk.ctl", time() + 5);
check($stand() === 'ansagen', 'nach einem Neustart zählt die Marke nicht mehr; feste Ansagen des einfachen Ablaufs fehlen');
foreach (array_keys(Einfach::TEXTE) as $x) file_put_contents("$dir/daten/kienzlefon/einfach/$x.ulaw", 'x');
check($stand() === 'ok', 'alles da');
file_put_contents("$dir/daten/live.json", json_encode(['an' => true]));
check($stand() === 'ki', 'KI führt Gespräche');
unlink("$dir/daten/live.json");
file_put_contents("$menue/bereit.json", json_encode(['format' => 1, 'an' => false, 'termintage' => true, 'ansagen' => ['1-0620']]));
check($stand() === 'ok' && !Akut::an(), 'ausgeschaltet: Uhrzeiten braucht es noch nicht');
file_put_contents("$menue/bereit.json", json_encode(['format' => 1, 'an' => true, 'termintage' => true, 'ansagen' => ['1-0620', 'x', '2-0620']]));
check(Akut::an() && Akut::fehlende() === ['z-heute-0620', 'z-morgen-0620', 'z-1-0620', 'z-2-0620'], 'nötige Uhrzeiten');
Akut::melden($k, true);
check(json_decode((string)file_get_contents("$menue/telefon.json"), true)['stand'] === 'ausfall', 'Telefon ausgefallen: Der Kalender sagt nicht „Läuft“');
touch("$menue/bereit.json", time() - 60);
check(!Akut::an(), 'Dienst des Kalenders steht');

// ---- 10. Fehlende Ansagen: höchstens stündlich je Stand
file_put_contents("$dir/daten/piper/bereit.json", '{}');
$auftrag = "$dir/daten/kienzlefon/auftrag.json";
check($stand() === 'ansagen' && json_decode((string)file_get_contents($auftrag), true)['aktion'] === 'erzeugen', 'angestoßen');
unlink($auftrag);
check($stand() === 'ansagen' && !is_file($auftrag), 'nicht gleich wieder');
file_put_contents("$menue/bereit.json", json_encode(['format' => 1, 'an' => true, 'termintage' => true, 'ansagen' => ['3-0485']]));
$stand();
check(is_file($auftrag), 'andere Uhrzeiten: sofort');
$stand();                      // ein Auftrag wartet noch: kein Fehler
unlink($auftrag);

// ---- 10a. Weitere Terminarten: was das Telefon ansagen kann, ohne den Akuttermin aufzuhalten
$bsp = $b['dateien']['arten.json'];
$ansagen = static function (array $arten) use ($dir): void {
    $o = "$dir/daten/kienzlefon/menue"; if (!is_dir($o)) mkdir($o);
    $satz = Akut::bausteine();
    foreach ($arten as $a) { $satz['m-' . $a['nr']] = $a['name'] . ':'; foreach ($a['uhren'] as $u) $satz['u-' . $u] = 'um ' . intdiv((int)$u, 60) . ' Uhr' . ((int)$u % 60 ? ' ' . (int)$u % 60 : '') . '.'; }
    foreach (array_keys($satz) as $x) file_put_contents("$o/$x.ulaw", 'x');
    file_put_contents("$o/stand.json", json_encode(['da' => [], 'weg' => [], 'satz' => array_map(Akut::satzKennung(...), $satz)]));
};
$telefon = static function () use ($k, $menue): array { Akut::melden($k); clearstatcache(); return json_decode((string)file_get_contents("$menue/telefon.json"), true); };
$lebt = static function (bool $an, array $ansagen = ['1-0620']) use ($menue): void { file_put_contents("$menue/bereit.json", json_encode(['format' => 1, 'an' => $an, 'termintage' => true, 'ansagen' => $ansagen])); };
foreach (['z-heute-0620', 'z-morgen-0620', 'z-1-0620'] as $x) file_put_contents("$dir/daten/kienzlefon/akut/$x.ulaw", 'x');
$lebt(true);
check($telefon()['stand'] === 'ok' && !isset($telefon()['arten']), 'ohne weitere Terminart meldet das Telefon dasselbe wie bisher');
file_put_contents("$menue/arten.json", json_encode($bsp));
$t = $telefon();
check($t['stand'] === 'ok' && $t['arten'] === [1] && is_file($auftrag), 'Ansagen fehlen: angestoßen, der Akuttermin läuft weiter: ' . json_encode($t));
unlink($auftrag);
$ansagen($bsp['arten']);
$t = $telefon();
check($t['arten'] === $b['dateien']['telefon.json (weitere Terminarten)']['arten'] && array_keys($t) === array_keys($b['dateien']['telefon.json (weitere Terminarten)']) && !is_file($auftrag), 'alle gesprochen');
$neu = $bsp; $neu['arten'][1]['name'] = 'Labor';
file_put_contents("$menue/arten.json", json_encode($neu));
check($telefon()['arten'] === [1] && Akut::menue()['fehlt'] === ['m-3'] && is_file($auftrag), 'umbenannt: genau ein Satz fehlt');
unlink($auftrag);
$lebt(true, ['4-0700']);
check(($t = $telefon())['stand'] === 'ansagen' && $t['arten'] === [], 'Akut wartet auf Uhrzeiten, die andere auf ihren Namen');
if (is_file($auftrag)) unlink($auftrag);
$lebt(false);
file_put_contents("$menue/arten.json", json_encode(['format' => 1, 'arten' => [$bsp['arten'][1]]]));
[$titel, , $h] = AkutAnsicht::baustein('tok');
check($titel === 'Termine buchen' && str_contains($h, '„Blutabnahme“') && !str_contains($h, 'akut krank“,') && str_contains($h, 'Zeiten und Ausschalten im Kalender'), 'nur eine andere eingeschaltet');
check($telefon()['arten'] === [3], 'nur die andere');
foreach (['{', '{"format":1,"arten":7}', json_encode(['format' => 1, 'arten' => [['nr' => '3'] + $bsp['arten'][1], ['uhren' => ['2500']] + $bsp['arten'][1], 5]])] as $x) { file_put_contents("$menue/arten.json", $x); check(Akut::arten() === [] && !isset($telefon()['arten']), "unbrauchbar: $x"); }
unlink("$menue/arten.json");
if (is_file($auftrag)) unlink($auftrag);
// Am Anliegen steht, welcher Termin es war
$x = $anruf(['art' => 'Blutabnahme'] + $akut('gebucht'));
$melden($x);
$v = $eins($x);
check(Vorgaenge::typText($v) === 'Termin · Blutabnahme' && str_contains($text($seite($x)), 'Termin „Blutabnahme“ ') && !str_contains(AkutAnsicht::kasten($v, ''), 'Akuttermin'), 'Name der Terminart am Anliegen');
$x = $anruf(['art' => 'Blutabnahme'] + $akut('wunsch'));
check(str_contains(AkutAnsicht::kasten($eins($x), ''), 'Möchte einen Termin „Blutabnahme“.'), 'nur gewünscht');
check(Akut::marke(['_kienzlefon' => ['akut' => ['stand' => 'gebucht', 'art' => ['x']]]])['art'] === '', 'geprüft');

// ---- 10b. Anruf vor dem Termin: Eine neue oder umbenannte Terminart hält keinen Anruf auf
$o = "$dir/daten/kienzlefon/terminanruf"; mkdir($o);
foreach (PraxisherzTelefon\Terminanruf::ANSAGEN as $x) file_put_contents("$o/$x.ulaw", 'x');
$f = static fn(string $name): array => PraxisherzTelefon\Terminanruf::fehlende(['arten' => ['blut' => $name], 'ansagen' => []]);
check($f('Blutabnahme') === ['fest' => [], 'zeiten' => [], 'arten' => ['art-blut']], 'neu');
file_put_contents("$o/art-blut.ulaw", 'x'); file_put_contents("$o/stand.json", json_encode(['satz' => ['art-blut' => Akut::satzKennung('Terminart: Blutabnahme.')]]));
check($f('Blutabnahme')['arten'] === [] && $f(' Labor')['arten'] === ['art-blut'], 'umbenannt');
mkdir("$dir/kalender/ansage");
file_put_contents("$dir/kalender/ansage/bereit.json", json_encode(['format' => 1, 'an' => true, 'ansagen' => [], 'arten' => ['blut' => 'Labor']]));
$sichern(['leitungen' => [['id' => 'l1', 'name' => 'x']]] + $cfg);
PraxisherzTelefon\Terminanruf::lauf();
check(json_decode((string)file_get_contents("$dir/kalender/ansage/telefon.json"), true)['stand'] === 'ok' && is_file($auftrag), 'Anrufe laufen weiter, der neue Name wird gesprochen');
unlink($auftrag);
PraxisherzTelefon\Terminanruf::lauf();
check(!is_file($auftrag), 'höchstens stündlich');
$sichern($cfg);

// ---- 11. Texte und Baustein
$lebt(true, ['3-0485']);
$n = Akut::speichern($cfg, ['text' => ['akut_frei' => " Frei\nsind: ", 'akut_t1' => Akut::TEXTE['akut_t1'][1], 'fremd' => 'x']]);
check($n['kienzlefon']['akut'] === ['texte' => ['akut_frei' => 'Frei sind:']] && Akut::speichern($n, ['text' => ['akut_frei' => '']])['kienzlefon']['akut']['texte'] === [], 'speichern, leer = Vorgabe');
wirft(static fn() => Akut::speichern($cfg, ['text' => ['akut_notfall' => 'Bitte legen Sie auf.']]), 'Notruf muss drinstehen', '1 1 2');
wirft(static fn() => Akut::speichern($cfg, ['text' => ['akut_frage' => 'Drücken Sie die 1.']]), 'Frage nennt beide Tasten', 'die 2');
wirft(static fn() => Akut::speichern($cfg, ['text' => ['akut_voll' => str_repeat('x', 301)]]), 'zu lang', '300');
// Frage nach der Krankschreibung: abschaltbar, und ohne ihre Ansage geht das Buchen wie bisher
check(Akut::einstellungen($cfg) === ['texte' => []] && Akut::fragtKrank(Akut::einstellungen($cfg)), 'Einstellungen von früher: an, nichts Neues darin');
$aus = Akut::speichern($cfg, ['krank_wahl' => '1', 'text' => ['akut_krank' => 'Krankschreibung? Ja: 1, Nein: 2.']]);
check($aus['kienzlefon']['akut'] === ['texte' => ['akut_krank' => 'Krankschreibung? Ja: 1, Nein: 2.'], 'krank' => false] && !Akut::fragtKrank(Akut::einstellungen($aus)), 'ausgeschaltet, Text bleibt');
check(Akut::speichern($aus, ['text' => []])['kienzlefon']['akut']['krank'] === false && !isset(Akut::speichern($aus, ['krank_wahl' => '1', 'krank' => '1'])['kienzlefon']['akut']['krank']), 'ohne das Kästchen unverändert, mit Haken wieder an');
wirft(static fn() => Akut::speichern($cfg, ['text' => ['akut_krank' => 'Brauchen Sie eine Krankschreibung?']]), 'Taste muss drinstehen', 'die 1');
$ton = "$dir/daten/kienzlefon/akut/akut_krank.wav"; @unlink($ton); @unlink(substr($ton, 0, -4) . '.ulaw');
check(!in_array('akut_krank', Akut::fehlende(), true) && !in_array('akut_krank', Akut::menue()['fehlt'], true) && Akut::probe(Akut::einstellungen($cfg)) === Akut::PROBE, 'ohne Ansage: Buchen geht, „Ablauf anhören“ ohne sie');
file_put_contents($ton, 'x'); file_put_contents(substr($ton, 0, -4) . '.ulaw', 'x');
check(in_array('akut_krank', Akut::probe(Akut::einstellungen($cfg)), true) && !in_array('akut_krank', Akut::probe(Akut::einstellungen($aus)), true) && Akut::tondatei('akut_krank') !== null, 'mit Ansage und eingeschaltet auch im Ablauf');
$m = static fn(array $mehr): bool => Akut::marke(['_kienzlefon' => ['akut' => ['stand' => 'gebucht'] + $mehr]])['krank'];
check(!$m([]) && $m(['krank' => true]) && !$m(['krank' => 'ja']) && !$m(['krank' => 1]), 'Vermerk am Anruf geprüft');
foreach (Akut::PROBE as $x) check(isset(Akut::TEXTE[$x]) || in_array($x, Akut::BEISPIELE, true), "Hörprobe $x");
check(Akut::tondatei('akut_frage') !== null && Akut::tondatei('beispiel1') === null && Akut::tondatei('z-heute-0620') === null && Akut::tondatei('../stand') === null, 'nur feste Namen');
[$titel, , $h] = AkutAnsicht::baustein('tok');
check($titel === 'Akuttermin buchen' && str_contains($h, '/kalender/einstellungen#telefonmenue') && str_contains($h, 'Ablauf anhören') && substr_count($h, '<textarea') === count(Akut::TEXTE) + 1 && str_contains($h, 'name="krank_wahl"') && str_contains($h, 'Der Arzt entscheidet.') && str_contains($h, 'Die Ansagen entstehen gerade.'), 'Baustein');
rename($menue, "$menue-weg");
Kalendertermin::$austausch = "$dir/fehlt";
check(AkutAnsicht::baustein('tok') !== null, 'Kalender da, aber noch nie eingeschaltet: der Baustein zeigt den Weg dorthin');
$GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_CSRF' => 'x'], "$dir/verbindungen", "$dir/schluessel");
check(AkutAnsicht::baustein('tok') === null, 'ohne Kalender kein Baustein');
Akut::melden($k);              // ohne Kalender: nichts zu tun, kein Fehler
echo "Telefon: Akuttermin aus dem Telefonmenü bestanden\n";
