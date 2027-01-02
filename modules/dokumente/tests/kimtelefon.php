<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// KIM zwischen Dokumente und Telefon mit dem echten Code beider Module: Anliegen hin, Aufträge zurück, Stände am Anliegen. Ohne Netz, nur erfundene Daten.
$wurzel = dirname(__DIR__, 3);
require_once $wurzel . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once $wurzel . '/modules/telefon/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once $wurzel . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzDokumente\{Faxen, KimAustausch, KimFilter, Post, Praxistage, Speicher};
use PraxisherzTelefon\{Anlage, Kim, Vorgaenge};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/dokumente-kimtelefon-' . bin2hex(random_bytes(4));
foreach (['dokumente', 'telefon', 'schluessel', 'verbindungen', 'ax', 'run/dokumente'] as $o) mkdir("$dir/$o", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
foreach (['dokumente', 'telefon'] as $m) file_put_contents("$dir/schluessel/$m.key", bin2hex(random_bytes(32)));
putenv("PRAXISHERZ_FLUECHTIG=$dir/run");
putenv('PRAXISHERZ_ASTERISK=/bin/false');
Speicher::$data = "$dir/dokumente";
Faxen::$austausch = Vorgaenge::$austauschDokumente = "$dir/ax";
Vorgaenge::$austauschHomepage = "$dir/fehlt";
Vorgaenge::$eingangSms = "$dir/fehlt/eingang";
Anlage::$data = "$dir/telefon";
Praxistage::$paket = ['format' => 1, 'zu' => ['von' => date('Y-m-d', time() - 5 * 86400), 'bis' => date('Y-m-d', time() + 5 * 86400), 'tage' => []]];
$wer = ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_PRAXIS' => rawurlencode('{"name":"Praxis Beispiel"}')];
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', $wer, "$dir/verbindungen", "$dir/schluessel");
$k = $GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', $wer, "$dir/verbindungen", "$dir/schluessel");
$fach = ['id' => '0a0b0c0d', 'art' => 'kim', 'adresse' => 'praxis@anbieter.kim.telematik', 'fachdienst' => 'mail.example.org:995', 'mandant' => 'M1', 'client' => 'C1', 'platz' => 'P1', 'passwort' => 'x', 'host' => '127.0.0.1', 'port' => 1,
    'sicher' => 'ohne', 'smtp_port' => 1, 'smtp_fachdienst' => 'smtp.example.org:465'];
dk_postfaecher("$dir/verbindungen/dokumente.json", [$fach]);
Post::abgleichen();
KimFilter::speichern(['an' => '1', 'marke' => KimFilter::marke(), 'modus' => 'alles', 'quellen' => '192.0.2.20']);
Vorgaenge::schluesselSicherstellen($k);
Vorgaenge::einsammeln();
KimAustausch::anbieten();
check(KimAustausch::bereit() && Kim::kann()['senden'] && Kim::kann()['t2med'], 'beide Seiten bereit');

$nr = 0;
$rein = static function () use (&$nr): string {
    $n = ['kennung' => 'u' . ++$nr, 'von' => 'heim@anbieter.kim.telematik', 'name' => 'Heim Beispiel', 'betreff' => 'Rückfrage', 'zeit' => time() - 4 * 86400, 'nurtext' => 'Bitte um Rückruf.', 'antwort_id' => "<$nr@x.example>"];
    check(KimAustausch::uebergeben(['id' => '0a0b0c0d'], $n), 'übergeben');
    Speicher::pdo()->prepare("INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES ('0a0b0c0d', ?, 'ok', 1, ?)")->execute([$n['kennung'], time()]);
    Vorgaenge::einsammeln();
    return (string)Speicher::pdo()->query("SELECT anliegen FROM kim_nachrichten WHERE kennung = '{$n['kennung']}'")->fetchColumn();
};
$stand = static fn(string $id): string => (string)(Vorgaenge::stand($id)['kim'][0]['stand'] ?? '');
$id = $rein();
$v = Vorgaenge::eins($k, $id);
check($v !== null && $v['daten']['anliegen'] === 'Bitte um Rückruf.' && $v['daten']['kim'] === 'heim@anbieter.kim.telematik' && KimAustausch::ungelesen() === 0, 'Anliegen im Telefon lesbar');

// Ausnahme „an T2med geben“ und zurück, an einer vor vier Tagen geschriebenen Nachricht
check(Kim::t2medGeht($v), 'geht, denn im Postfach liegt sie erst seit eben');
Vorgaenge::kimT2med($k, $id, 10, 0);
KimAustausch::lauf($GLOBALS['dk_test_modul']);
Vorgaenge::einsammeln();
check($stand($id) === 'frei' && Speicher::pdo()->query('SELECT COUNT(*) FROM kim_frei')->fetchColumn() == 1, 'freigegeben: ' . $stand($id));
Vorgaenge::kimT2medZurueck($k, $id);
KimAustausch::lauf($GLOBALS['dk_test_modul']);
Vorgaenge::einsammeln();
check($stand($id) === 'zurueck' && Speicher::pdo()->query('SELECT COUNT(*) FROM kim_frei')->fetchColumn() == 0, 'zurückgenommen: ' . $stand($id));

// Antwort: Dokumente kann den Auftrag öffnen und meldet den Ausgang (hier ohne laufenden Abruf abgelehnt)
$id = $rein();
Vorgaenge::kimSenden($k, $id, 'Wir rufen an.', str_repeat('a', 32), 0);
KimAustausch::ablehnen();
$a = Speicher::pdo()->query("SELECT an, wer, grund FROM kim_antworten WHERE auftrag = '" . str_repeat('a', 32) . "'")->fetch(PDO::FETCH_ASSOC);
Vorgaenge::einsammeln();
check($a === ['an' => 'heim@anbieter.kim.telematik', 'wer' => 'Anna Muster', 'grund' => 'Das KIM-Postfach ist ausgeschaltet.'] && $stand($id) === 'fehler' && str_contains(Kim::satz(Vorgaenge::stand($id)['kim'][0]), 'ausgeschaltet'), 'Auftrag gelesen, Stand am Anliegen: ' . json_encode($a));

// Neue KIM-Nachricht aus einem anderen Anliegen mit PDF: Auftrag und Anhang des Telefons kann Dokumente lesen
dk_verzeichnis("$dir/patienten", [['name' => 'Heim Beispiel', 'telefon' => '030 1234595', 'kim' => 'heim@anbieter.kim.telematik']]);
@unlink("$dir/ax/kim/dokumente.json");
KimAustausch::anbieten();
check(Kim::kann()['neu'] && Kim::kann()['anhaenge'] === 5 && Kim::kann()['anhang_max'] === PraxisherzDokumente\Kim::PDF_MAX, 'Angebot vom Telefon gelesen');
$rid = (int)array_column(Faxen::zentralWege(), 'rid', 'kim')['heim@anbieter.kim.telematik'];
$pdf = dk_text_pdf([['Medikamentenplan Beispiel']]);
Kim::ablegen(str_repeat('b', 32), 'neu', $andere = '20270102_101500_anruf-1a2b', 0, ['text' => 'Anbei der Plan.', 'wer' => 'Anna Muster', 'betreff' => 'Plan', 'an' => ['rid' => $rid, 'bid' => 0, 'wert' => hash('sha256', 'heim@anbieter.kim.telematik')]], [['name' => 'Plan.pdf', 'daten' => $pdf]]);
check(Kim::liegt(str_repeat('b', 32)) && count(glob("$dir/ax/kim/anhaenge/*")) === 1, 'Auftrag mit Anhang liegt da');
file_put_contents("$dir/ax/kim/auftraege/" . str_repeat('b', 32) . '.json', str_replace('"ab":0', '"ab":' . (time() - 1), (string)file_get_contents("$dir/ax/kim/auftraege/" . str_repeat('b', 32) . '.json')));
KimAustausch::ablehnen();
$a = Speicher::pdo()->query("SELECT art, an, wer, grund, stand FROM kim_antworten WHERE auftrag = '" . str_repeat('b', 32) . "'")->fetch(PDO::FETCH_ASSOC);
check($a === ['art' => 'neu', 'an' => 'heim@anbieter.kim.telematik', 'wer' => 'Anna Muster', 'grund' => 'Das KIM-Postfach ist ausgeschaltet.', 'stand' => 'fehler'] && !glob("$dir/ax/kim/anhaenge/*") && !glob("$dir/dokumente/kimanhang/*"), 'neue Nachricht gelesen, Anhänge weg: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
$gemeldet = [];
Kim::staende(static function (string $job, array $d) use (&$gemeldet): void { $gemeldet[$job] = $d; });
check(($gemeldet[str_repeat('b', 32)]['art'] ?? '') === 'neu' && $gemeldet[str_repeat('b', 32)]['kennung'] === $andere && str_contains(Kim::satz($gemeldet[str_repeat('b', 32)]), 'ausgeschaltet'), 'das Telefon versteht den Stand');

// Telefon entfernt: Dokumente gibt nichts mehr her
Kim::abmelden();
check(!KimAustausch::bereit() && !KimAustausch::telefonStill(), 'entfernt: nicht mehr bereit');
echo "dokumente: KIM mit dem Telefon in Ordnung\n";
