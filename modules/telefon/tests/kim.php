<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// KIM-Anliegen: Anzeige, Antwort per KIM, Ausnahme „an T2med geben“, Stand aus Dokumente. Nur erfundene Daten; das Modul Dokumente ist nachgestellt.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Ansicht, Akte, Kim, Ki, Kontaktliste, Sms, Sofort, Uebersicht, Verzeichnis, Vorgaenge};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-kim-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ax/anfragen', 'homepage', 'eingang'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Vorgaenge::$austauschDokumente = "$dir/ax";
Vorgaenge::$austauschHomepage = "$dir/fehlt";
Vorgaenge::$eingangSms = "$dir/fehlt/eingang";
putenv('PRAXISHERZ_ASTERISK=/bin/false');
$praxis = rawurlencode((string)json_encode(['name' => 'Praxis Dr. med. Erika Beispiel']));
$server = ['PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31), 'PRAXISHERZ_PRAXIS' => $praxis, 'REQUEST_URI' => '/telefon/'];
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel'] + $server, "$dir/verbindungen", "$dir/schluessel");
$k2 = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'] + $server, "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
Vorgaenge::schluesselSicherstellen($k);

// ---- Dokumente nachgestellt: Nachricht verschlüsselt ablegen, Auftrag öffnen, Stand melden
$paar = sodium_crypto_box_keypair();
$kann = static function (bool $senden, bool $t2med) use ($dir, $paar): void {
    file_put_contents("$dir/ax/kim/dokumente.json", json_encode(['format' => 1, 'pub' => base64_encode(sodium_crypto_box_publickey($paar)), 'senden' => $senden, 't2med' => $t2med]));
};
$nr = 0;
$rein = static function (array $mehr = [], int $vor = 3600) use ($dir, &$nr): string {
    $id = date('Ymd_His', time() - $vor) . '_kim-' . str_pad(dechex(++$nr), 12, '0', STR_PAD_LEFT);
    $zeit = date('c', time() - $vor);
    $roh = json_encode(['typ' => 'kim', 'received_at' => $zeit, 'payload' => $mehr + ['quelle' => 'kim', 'kim' => 'muster@praxis.example.org', 'absender' => 'Praxis Dr. Max Muster', 'betreff' => 'Frau Erika Musterfrau',
        'anliegen' => "Liebe Kollegin,\nbitte <b>Medikamentenplan</b> schicken.\nhttps://example.org/x", 'kim_kennung' => $id, 'echt' => '', '_kienzlefon' => ['erstellt_am' => $zeit]]]);
    $sk = random_bytes(32);
    $iv = random_bytes(12);
    openssl_public_encrypt($sk, $ek, openssl_pkey_get_public((string)file_get_contents("$dir/ax/telefon-schluessel.pem")), OPENSSL_PKCS1_OAEP_PADDING);
    $ct = openssl_encrypt((string)$roh, 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
    file_put_contents("$dir/ax/anfragen/$id.json.enc", json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)]));
    Vorgaenge::einsammeln();
    return $id;
};
$auftraege = static fn(): array => array_map(static fn(string $f): string => basename($f, '.json'), glob("$dir/ax/kim/auftraege/*.json") ?: []);
$lies = static fn(string $job): array => json_decode((string)file_get_contents("$dir/ax/kim/auftraege/$job.json"), true);
$offen = static fn(array $a): array => json_decode((string)sodium_crypto_box_seal_open(base64_decode($a['box']), $paar), true);
$holen = static function (string $job) use ($dir): void { rename("$dir/ax/kim/auftraege/$job.json", "$dir/$job.inarbeit"); };
$melden = static function (string $job, string $id, string $art, string $stand, string $grund = '') use ($dir): void {
    if (!is_dir("$dir/ax/kim/stand")) mkdir("$dir/ax/kim/stand", 0770);
    file_put_contents("$dir/ax/kim/stand/$job.json", json_encode(['format' => 1, 'kennung' => $id, 'art' => $art, 'stand' => $stand, 'grund' => $grund, 'zeit' => time()]));
    Vorgaenge::einsammeln();
};
$neuerJob = static fn(): string => bin2hex(random_bytes(16));
$seite = static function (string $id, array $mehr = [], bool $admin = true) use ($k): string {
    Ansicht::$admin = $admin;
    $v = Vorgaenge::eins($k, $id);
    $b = $v['ort'] === 'offen' ? 'neu' : $v['ort'];
    return Ansicht::start([$v], $b, Vorgaenge::anzahl(), $v, $mehr + ['csrf' => $k->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true, 'praxis' => 'Praxis Beispiel'], 'ich' => 'anna', 'waehlen' => true, 'fertig' => Sofort::angebote($k, $v)], null, null);
};

// ---- Bereitschaft, Herkunft, Anzeige
Vorgaenge::einsammeln();
check(is_file("$dir/ax/kim/bereit"), 'Marke „bereit“ für Dokumente');
$id = $rein();
$v = Vorgaenge::eins($k, $id);
check($v !== null && $v['typ'] === 'kim' && Vorgaenge::herkunft($id) === 'kim' && Vorgaenge::typText($v) === 'KIM' && Vorgaenge::anzahl()['neu'] === 1 && Vorgaenge::anzahl()['spam'] === 0, 'KIM-Anliegen unter „Neu“');
check(Kim::kann() === ['pub' => '', 'senden' => false, 't2med' => false, 'neu' => false, 'anhaenge' => 0, 'anhang_max' => 0], 'ohne Meldung von Dokumente geht nichts');
$html = $seite($id);
check(str_contains($html, 'Praxis Dr. Max Muster (muster@praxis.example.org)') && str_contains($html, 'Frau Erika Musterfrau') && str_contains($html, '&lt;b&gt;Medikamentenplan') && !str_contains($html, '<a href="https://example.org/x"')
    && str_contains($html, '<span class="tag ">KIM</span>') && str_contains($html, 'data-quelle="kim"') && str_contains($html, 'data-gruppe="kim"'), 'Betreff, Text und Absender, gekennzeichnet mit KIM');
check(str_contains($html, 'Antworten können Sie per KIM in T2med') && str_contains($html, '/verwaltung/verbindungen?v=kim') && !str_contains($html, 'value="vorgang-kim"') && str_contains($seite($id, [], false), 'Einrichtung → Verbindungen → KIM'), 'ohne Senden: Grund und Weg statt Knopf');
foreach (['vorgang-mail', 'vorgang-sms', 'vorgang-spam', 'vorgang-dokumente', 'vorgang-ki', 'vorgang-karte', 'vorgang-neutral', 'T2med geben'] as $weg) check(!str_contains($html, $weg . '"') && !str_contains($html, $weg . ' '), "nicht an einem KIM-Anliegen: $weg");
foreach (['dokumente.json' => ['format' => 2, 'pub' => base64_encode(random_bytes(32)), 'senden' => true], 'x' => []] as $f => $d) if ($d) { file_put_contents("$dir/ax/kim/$f", json_encode($d)); check(!Kim::kann()['senden'], 'fremde Fassung gilt nicht'); }
file_put_contents("$dir/ax/kim/dokumente.json", json_encode(['format' => 1, 'pub' => 'kurz', 'senden' => true, 't2med' => true]));
check(!Kim::kann()['senden'] && !Kim::kann()['t2med'], 'ohne brauchbaren Schlüssel kein Senden');

// ---- Nie Patient, Spam, KI, E-Mail oder SMS
check(Verzeichnis::zumAnliegen($v['daten'] + ['vorname' => 'Max', 'nachname' => 'Muster', 'telefon' => '01701234567']) === [], 'Absender wird nie als Patient vorgeschlagen');
check(Ki::teile($v, 'lokal') === [] && !Ki::fuerAntwort($v) && !Vorgaenge::lohntZusammenfassung($v) && !Vorgaenge::dringlichkeitPruefen($v), 'nichts geht an die KI');
check(Sofort::weg($v, null, ['bereit' => true, 'mail_bereit' => true]) === null, 'keine fertige Antwort per SMS oder E-Mail');
wirft(fn() => Vorgaenge::spamSetzen($id, true), 'kein Spam', 'Nur E-Mails');
wirft(fn() => Vorgaenge::smsSenden($k, $id, '01701234567', 'Hallo'), 'keine SMS', 'KIM');
wirft(fn() => Vorgaenge::mailSenden($k, $id, 'Hallo'), 'keine E-Mail', 'keine E-Mail-Adresse');
check(str_starts_with(Akte::text($v), 'Nachricht per KIM – KIM: Anliegen: Liebe Kollegin') && Uebersicht::titel($v) === 'KIM-Nachricht', 'Text für die Akte');

// ---- Patient von Hand zuordnen; die Antwort geht trotzdem an die Praxis
zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '12.05.1985', 'nummer' => '4712', 'handy' => '0170 1234567', 'email' => 'erika@example.org'], 'patient', 'Test'));
$x = $rein();
check(Vorgaenge::patientWaehlen($k, $x, '4712') === 'Musterfrau, Erika (Nr. 4712)' && isset(Vorgaenge::stand($x)['patient']), 'Patient von Hand zugeordnet');
$kann(true, false);
$html = $seite($x);
check(str_contains($html, '</svg>Antworten</button>') && !str_contains($html, 'Per KIM antworten') && str_contains($html, '<div class="ph-aw-an"><strong>Praxis Dr. Max Muster</strong><small>muster@praxis.example.org</small></div>') && substr_count($html, 'data-weg=') === 1 && !str_contains($html, 'value="vorgang-sms"') && !str_contains($html, 'value="vorgang-mail"'), 'mit Patient: weiter nur KIM an die Praxis');
Vorgaenge::patientWaehlen($k, $x, '');
Vorgaenge::erledigen($k, $x);

// ---- Antwort per KIM
$kann(true, false);
$html = $seite($id);
check(str_contains($html, '</svg>Antworten</button>') && str_contains($html, 'name="aktion" value="vorgang-kim"') && str_contains($html, 'Per KIM senden und erledigt') && !str_contains($html, 'data-tf-pdf') && !preg_match('~<section [^>]*class="tf-weg tf-mail tf-kim".*?name="(an|betreff|von|kim_an)".*?</section>~s', substr($html, 0, (int)strpos($html, '</section>', (int)strpos($html, 'tf-kim')) + 10)) && !str_contains($html, 'Ausnahme:'), 'Antwortfeld ohne wählbaren Empfänger');
$job = $neuerJob();
check(Vorgaenge::kimSenden($k, $id, "Gern,\nPlan folgt.", $job, 0, 17), 'Antwort aufgegeben');
$a = $lies($job);
$roh = (string)file_get_contents("$dir/ax/kim/auftraege/$job.json");
check(array_keys($a) === ['format', 'art', 'kennung', 'ab', 'box'] && $a['art'] === 'antwort' && $a['kennung'] === $id && $a['ab'] >= time() + 15 && !str_contains($roh, 'Plan') && !str_contains($roh, 'muster') && !str_contains($roh, 'Anna')
    && decoct(fileperms("$dir/ax/kim/auftraege/$job.json") & 0777) === '660', 'Auftrag ohne Empfänger, Text und Name im Klartext');
$g = $offen($a);
check($g['wer'] === 'Anna Beispiel' && str_starts_with($g['text'], "Gern,\nPlan folgt.") && array_keys($g) === ['text', 'wer'], 'verschlüsselt: Text und wer');
$s = Vorgaenge::stand($id);
check(count($s['kim']) === 1 && $s['kim'][0]['stand'] === 'wartet' && !str_contains((string)json_encode($s), 'Plan') && array_column(Vorgaenge::kommentare($k, $id), 'art') === ['kim'] && str_contains(Vorgaenge::kommentare($k, $id)[0]['text'], 'Plan folgt.'), 'Text nur verschlüsselt im Verlauf');
check(!str_contains((string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$id.kommentare"), 'Plan'), 'Verlauf auf der Platte verschlüsselt');
check(!Vorgaenge::kimSenden($k, $id, "Gern,\nPlan folgt.", $job, 0, 17) && $auftraege() === [$job], 'dasselbe Formular noch einmal: nichts');
wirft(fn() => Vorgaenge::kimSenden($k2, $id, 'Auch eine Antwort', $neuerJob(), 0, 17), 'zweiter PC wird gefragt', 'Anna Beispiel schon geantwortet');
// Rückgängig
Vorgaenge::erledigen($k, $id, $job);
check(Vorgaenge::ort($id) === 'erledigt', 'erledigt');
wirft(fn() => Vorgaenge::zuruecknehmen($k2, $id, $job), 'nur wer geschickt hat', 'Zu spät');
$r = Vorgaenge::zuruecknehmen($k, $id, $job);
check($r['art'] === 'kim' && $r['geoeffnet'] && !$r['schon'] && $auftraege() === [] && Vorgaenge::ort($id) === 'offen' && Vorgaenge::stand($id)['kim'] === null && !in_array('kim', array_column(Vorgaenge::kommentare($k, $id), 'art'), true), 'Rückgängig: Auftrag weg, Anliegen wieder offen');
check(Sms::zurueckMeldung('kim', false) === 'Zurückgenommen: Die KIM-Nachricht wurde nicht verschickt.' && Vorgaenge::zuruecknehmen($k, $id, $job)['schon'], 'Meldung und zweiter Klick');
wirft(fn() => Vorgaenge::kimSenden($k, $id, 'Gern', $job, 0), 'zurückgenommenes Formular schickt nicht', 'zurückgenommen');
// abgeholt: zu spät
$job = $neuerJob();
Vorgaenge::kimSenden($k, $id, 'Gern', $job, 0, 17);
Vorgaenge::erledigen($k, $id, $job);
$holen($job);
wirft(fn() => Vorgaenge::zuruecknehmen($k, $id, $job), 'schon unterwegs', 'Zu spät: Die KIM-Nachricht');
$melden($job, $id, 'antwort', 'gesendet');
check(Vorgaenge::stand($id, 'erledigt')['kim'][0]['stand'] === 'gesendet' && Vorgaenge::ort($id) === 'erledigt' && glob("$dir/ax/kim/stand/*") === [] && str_contains($seite($id), 'Die Antwort per KIM ist verschickt'), 'verschickt: Stand am Anliegen, Datei gelöscht');
// Fehlschlag und ungeklärt: wieder unter „Neu“, Hinweis, nie noch einmal
foreach (['fehler' => 'ging nicht hinaus', 'ungeklaert' => 'ist ungeklärt'] as $stand => $satz) {
    $x = $rein();
    $j = $neuerJob();
    Vorgaenge::kimSenden($k, $x, 'Gern', $j, 0, 0);
    Vorgaenge::erledigen($k, $x, $j);
    $holen($j);
    $melden($j, $x, 'antwort', $stand, 'Das Postfach war <b>nicht</b> erreichbar');
    $h = Vorgaenge::hinweise('/telefon', 'anna');
    $zeile = array_values(array_filter($h, static fn(array $z): bool => $z['marke'] === 'KIM'));
    check(Vorgaenge::ort($x) === 'offen' && count($zeile) === 1 && $zeile[0]['link'] === '/telefon/?id=' . $x && !str_contains((string)json_encode($h, JSON_UNESCAPED_UNICODE), 'Muster'), "$stand: wieder offen, Hinweis ohne Namen");
    $html = $seite($x);
    check(str_contains($html, $satz) && str_contains($html, '&lt;b&gt;nicht') && str_contains($html, 'vorgang-kim-gesehen') && str_contains($html, $stand === 'fehler' ? 'nicht verschickt</span>' : 'KIM prüfen</span>') && $auftraege() === [], "$stand am Anliegen, kein neuer Auftrag");
    check(Kontaktliste::wartet(['liste' => ['stand' => 'offen', 'an' => true, 'dringend' => false, 'seit' => time() - 60]] + Vorgaenge::stand($x)) === false, "$stand holt es von der Liste nach vorn");
    Vorgaenge::kimGesehen($x);
    check(!array_filter(Vorgaenge::hinweise('/telefon', 'anna'), static fn(array $z): bool => $z['marke'] === 'KIM') && str_contains($seite($x), $satz) && !str_contains($seite($x), 'vorgang-kim-gesehen'), "$stand gesehen: Hinweis weg, Satz bleibt");
}
// Tage später als unzustellbar zurück: „zurueck“ an einer Antwort heißt nicht „zurückgenommen“
$x = $rein();
$j = $neuerJob();
Vorgaenge::kimSenden($k, $x, 'Gern', $j, 0, 0);
Vorgaenge::erledigen($k, $x, $j);
$holen($j);
$melden($j, $x, 'antwort', 'gesendet');
check(Vorgaenge::ort($x) === 'erledigt', 'verschickt und erledigt');
$melden($j, $x, 'antwort', 'zurueck', 'Adresse unbekannt.');
check(Vorgaenge::ort($x) === 'offen' && str_contains($seite($x), 'kam als unzustellbar zurück. Adresse unbekannt.') && count(array_filter(Vorgaenge::hinweise('/telefon', 'anna'), static fn(array $z): bool => $z['marke'] === 'KIM')) === 1, 'unzustellbar: wieder offen mit Hinweis');
Vorgaenge::kimGesehen($x);
// Dokumente holt nicht ab
$x = $rein();
$j = $neuerJob();
Vorgaenge::kimSenden($k, $x, str_repeat('Lange Antwort. ', 350), $j, 0, 0);
Vorgaenge::erledigen($k, $x, $j);
touch("$dir/ax/kim/auftraege/$j.json", time() - Kim::STOCKT - 5);
Vorgaenge::einsammeln();
check(Vorgaenge::ort($x) === 'offen' && str_contains($seite($x), 'noch nicht hinaus') && mb_strlen(Vorgaenge::kommentare($k, $x)[0]['text']) > 5000, 'liegen geblieben: wieder offen; langer Text ganz im Verlauf');
$da = Vorgaenge::stand($x);
Vorgaenge::einsammeln();
check(Vorgaenge::stand($x) === $da, 'nur einmal gemeldet');
$holen($j);
$melden($j, $x, 'antwort', 'gesendet');
check(Kim::fehler(Vorgaenge::stand($x)) === null, 'doch noch verschickt');
// Abgeholt, aber nie ein Stand: nach zwei Stunden ungeklärt; kommt er doch noch, gilt er
$x = $rein();
$j = $neuerJob();
Vorgaenge::kimSenden($k, $x, 'Gern', $j, 0, 0);
Vorgaenge::erledigen($k, $x, $j);
Vorgaenge::kimVerschollen(time() + Kim::VERSCHOLLEN + 5);
check(Vorgaenge::stand($x)['kim'][0]['stand'] === 'wartet', 'Auftrag liegt noch da: nicht verschollen');
$holen($j);
Vorgaenge::kimVerschollen();
check(Vorgaenge::ort($x) === 'erledigt', 'eben erst abgeholt');
Vorgaenge::kimVerschollen(time() + Kim::VERSCHOLLEN + 5);
check(Vorgaenge::ort($x) === 'offen' && str_contains($seite($x), 'ist ungeklärt') && str_contains((string)json_encode(Vorgaenge::hinweise('/telefon', 'anna'), JSON_UNESCAPED_UNICODE), '1 Nachricht per KIM') && $auftraege() === [], 'ungeklärt, wieder offen, nichts noch einmal');
$melden($j, $x, 'antwort', 'gesendet');
check(Vorgaenge::stand($x)['kim'][0]['stand'] === 'gesendet' && Kim::fehler(Vorgaenge::stand($x)) === null, 'später Stand ersetzt es');
// nichts geht verloren, wenn der Ordner klemmt
$x = $rein();
rename("$dir/ax/kim/dokumente.json", "$dir/dok.json");
wirft(fn() => Vorgaenge::kimSenden($k, $x, 'Gern', $neuerJob(), 0), 'Senden nicht eingerichtet', 'nichts verschickt');
rename("$dir/dok.json", "$dir/ax/kim/dokumente.json");
rename("$dir/ax/kim/auftraege", "$dir/auftraege-weg");
symlink($dir, "$dir/ax/kim/auftraege");
wirft(fn() => Vorgaenge::kimSenden($k, $x, 'Gern', $neuerJob(), 0), 'Verweis statt Ordner', 'nichts verschickt');
check(Vorgaenge::stand($x)['kim'] === null && Vorgaenge::kommentare($k, $x) === [], 'nichts vermerkt, was nicht hinausging');
unlink("$dir/ax/kim/auftraege");
rename("$dir/auftraege-weg", "$dir/ax/kim/auftraege");
wirft(fn() => Vorgaenge::kimSenden($k, $x, 'Gern', '../x', 0), 'Nummer geprüft');
wirft(fn() => Vorgaenge::kimSenden($k, $x, " \n", $neuerJob(), 0), 'leerer Text');
wirft(fn() => Vorgaenge::kimSenden($k, $x, str_repeat('x', Kim::TEXT_MAX + 1), $neuerJob(), 0), 'zu langer Text');

// ---- Ausnahme: an T2med geben – nur ganz unten in „Mehr“
$id = $rein();
check(!str_contains($seite($id), 'T2med geben'), 'Filter aus: keine Zeile, kein Wort');
wirft(fn() => Vorgaenge::kimT2med($k, $id, 10, 17), 'Filter aus', 'nicht mehr an T2med');
$kann(true, true);
$html = $seite($id);
$mehr = substr($html, (int)strpos($html, '<details class="tf-auf tf-mehr">'));
check(substr_count($html, 'Ausnahme: an T2med geben …') === 1 && strpos($mehr, 'Ausnahme: an T2med geben …') > strpos($mehr, 'Alle Schritte') && str_contains($mehr, 'data-frage="Nur nötig, wenn die Nachricht für T2med bestimmt war')
    && preg_match('~Ausnahme: an T2med geben …</button></form></div></details>~', $html) === 1, 'Zeile steht ganz unten in „Mehr“, mit Rückfrage');
$x = $rein([], Kim::IM_POSTFACH + 86400);
check(str_contains($seite($x), 'Ausnahme:'), 'alte Nachricht, eben erst abgerufen: liegt noch im Postfach');
touch("$dir/daten/kienzlefon/vorgaenge/$x.json.enc", time() - Kim::IM_POSTFACH - 60);
clearstatcache();
check(!str_contains($seite($x), 'Ausnahme:'), 'nicht mehr im Postfach: keine Zeile');
$kennung = Vorgaenge::kimT2med($k, $id, 10, 17);
$jobs = $auftraege();
$a = $lies($jobs[0]);
check(count($jobs) === 1 && $a['art'] === 't2med' && $a['kennung'] === $id && array_keys($offen($a)) === ['wer'] && Vorgaenge::ort($id) === 'erledigt' && $kennung !== '', 'an T2med gegeben, Anliegen erledigt');
check(Vorgaenge::kimT2med($k, $id, 10, 17) === $kennung && $auftraege() === $jobs && Vorgaenge::kimT2med($k2, $id, 10, 17) === '' && $auftraege() === $jobs, 'Doppelklick und zweiter PC ändern nichts');
$html = $seite($id);
check(str_contains($html, 'T2med holt die Nachricht beim nächsten Abruf') && !str_contains($html, 'angekommen') && !str_contains($html, 'Ausnahme:') && str_contains($html, 'Doch nicht an T2med geben'), 'Satz am Anliegen');
Vorgaenge::abschlussZurueck($k, $id, $kennung);
check(Vorgaenge::ort($id) === 'offen' && $auftraege() === [] && Vorgaenge::stand($id)['kim'][0]['stand'] === 'zurueck' && Kim::t2medGeht(Vorgaenge::eins($k, $id)), 'Rückgängig vor der Abholung: Auftrag weg, alles wie vorher');
// Dokumente hat schon freigegeben: Gegenauftrag
Vorgaenge::kimT2med($k, $id, 10, 0);
[$j] = $auftraege();
$holen($j);
$melden($j, $id, 't2med', 'frei');
check(Kim::beiT2med(Vorgaenge::stand($id))['stand'] === 'frei' && Vorgaenge::ort($id) === 'erledigt', 'liegt für T2med bereit');
Vorgaenge::kimT2medZurueck($k2, $id);
[$z] = $auftraege();
check($lies($z)['art'] === 't2med-zurueck' && $z !== $j && Vorgaenge::ort($id) === 'offen' && !str_contains($seite($id), 'an T2med geben'), 'Gegenauftrag, Anliegen offen, keine zweite Freigabe solange');
Vorgaenge::kimT2medZurueck($k, $id);
check($auftraege() === [$z], 'zweiter Klick: nichts');
$holen($z);
$melden($z, $id, 't2med-zurueck', 'zurueck');
check(Kim::beiT2med(Vorgaenge::stand($id)) === null && str_contains($seite($id), 'Ausnahme:'), 'zurückgenommen');
// Das Telefon las lange nichts ein: beide Stände zugleich, in beliebiger Reihenfolge
foreach ([true, false] as $freiZuerst) {
    $x = $rein();
    Vorgaenge::kimT2med($k, $x, 10, 0);
    [$j] = $auftraege();
    $holen($j);
    Vorgaenge::kimT2medZurueck($k, $x);
    [$z] = $auftraege();
    $holen($z);
    foreach ($freiZuerst ? [[$j, 't2med', 'frei'], [$z, 't2med-zurueck', 'zurueck']] : [[$z, 't2med-zurueck', 'zurueck'], [$j, 't2med', 'frei']] as [$a, $art, $stand]) $melden($a, $x, $art, $stand);
    check(Vorgaenge::stand($x)['kim'][0]['stand'] === 'zurueck' && str_contains($seite($x), 'Ausnahme:'), 'zurückgenommen bleibt zurückgenommen');
}
// T2med hat sie abgeholt
Vorgaenge::kimT2med($k, $id, 10, 0);
[$j] = $auftraege();
$holen($j);
$melden($j, $id, 't2med', 'frei');
$melden($j, $id, 't2med', 'abgeholt');
check(Vorgaenge::ort($id) === 'erledigt' && str_contains($seite($id), 'Nicht mehr im KIM-Postfach, vermutlich von T2med abgeholt') && !str_contains($seite($id), 'T2med geben'), 'abgeholt');
wirft(fn() => Vorgaenge::kimT2medZurueck($k, $id), 'zu spät', 'Zu spät');
// nicht mehr im Postfach: wieder offen, aber kein Hinweis auf der Startseite
$x = $rein();
Vorgaenge::kimT2med($k, $x, 10, 0);
[$j] = $auftraege();
$holen($j);
$melden($j, $x, 't2med', 'weg');
check(Vorgaenge::ort($x) === 'offen' && str_contains($seite($x), 'ging nicht an T2med') && !str_contains($seite($x), 'T2med geben') && !array_filter(Vorgaenge::hinweise('/telefon', 'anna'), static fn(array $z): bool => $z['marke'] === 'KIM'), 'weg: wieder offen');

// ---- Fremdes im Ordner „stand“
foreach (['keinjob', $neuerJob(), $neuerJob(), $neuerJob()] as $i => $f) file_put_contents("$dir/ax/kim/stand/$f.json", ['{}', 'kaputt', json_encode(['format' => 1, 'kennung' => '../../x', 'art' => 'antwort', 'stand' => 'gesendet']),
    json_encode(['format' => 1, 'kennung' => $x, 'art' => 'antwort', 'stand' => 'gesendet', 'grund' => ['x'], 'zeit' => 'x'])][$i]);
$vor = Vorgaenge::stand($x);
Vorgaenge::einsammeln();
check(Vorgaenge::stand($x) === $vor && glob("$dir/ax/kim/stand/*") === [], 'Unbrauchbares wird verworfen und ändert nichts');
// Modul Telefon wird entfernt: Marke weg, auch wenn der Minutendienst noch einmal läuft; nach dem Installieren wieder da
Kim::abmelden();
Vorgaenge::einsammeln();
check(!is_file("$dir/ax/kim/bereit"), 'entfernt: nicht mehr bereit');
Kim::anmelden();
Vorgaenge::einsammeln();
check(is_file("$dir/ax/kim/bereit") && str_contains((string)file_get_contents(dirname(__DIR__) . '/lib/haken.php'), 'Kim::abmelden()'), 'wieder installiert: bereit');
// Nach dem Ausbau von Dokumente bleibt alles lesbar
Vorgaenge::$austauschDokumente = "$dir/gibtesnicht";
Vorgaenge::einsammeln();
check(str_contains($seite($x), 'Medikamentenplan') && !str_contains($seite($x), 'value="vorgang-kim"'), 'ohne das Modul Dokumente');
// Neue Aktionen stehen an allen Stellen des Routers
$router = (string)file_get_contents(dirname(__DIR__) . '/public/index.php');
foreach (['vorgang-kim', 'vorgang-kim-gesehen', 'vorgang-kim-t2med', 'vorgang-kim-zurueck'] as $aktion) check(substr_count($router, "'$aktion'") >= 3, "Aktion im Router: $aktion");
echo "kim.php ok\n";
