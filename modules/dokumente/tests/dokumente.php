<?php
declare(strict_types=1);
// Modul Dokumente: Fachlogik ohne Webserver (Eingänge, Aufbereitung mit echtem gs/qpdf/tesseract, KI mit nachgestellter Schnittstelle,
// T2med mit nachgestellter Schnittstelle, Vidieren, Aufgaben, Aufräumen). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Kienzle.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
use KienzleDokumente\{Akte, Dokumente, Fhir, Ki, Speicher, Verarbeitung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext', '/usr/bin/tesseract'] as $p) if (!is_executable($p)) { echo "dokumente: übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-test-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax/eingang', 'telefon', 'arbeit', 'zugang'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => []], 't2med_geraet' => ['datei' => "$dir/zugang/dokumente.json"]]));
Speicher::$data = "$dir/daten";
Verarbeitung::$fax = "$dir/fax";
Ki::$telefon = "$dir/telefon";
$k = new KienzleModul('dokumente', ['KIENZLE_BENUTZER' => 'anna', 'KIENZLE_NAME' => 'Anna%20Muster', 'KIENZLE_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
$personen = [['login' => 'anna', 'name' => 'Anna Muster', 'gruppen' => ['MFA'], 'admin' => false, 'rechte' => ['eingang'], 'farbe' => 1],
    ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel', 'gruppen' => ['Ärzte'], 'admin' => false, 'rechte' => ['vidieren'], 'farbe' => 2],
    ['login' => 'hans', 'name' => 'Dr. med. Hans Muster', 'gruppen' => ['Ärzte'], 'admin' => true, 'rechte' => [], 'farbe' => 3]];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];

/** Nachgestelltes T2med: merkt sich, was gesucht und geschrieben würde. */
final class TestFhir extends Fhir {
    public array $suchen = [], $dokumente = [], $eintraege = [], $kontexte = [];
    public array $treffer = [];
    public string $fehlerEintrag = '';
    public function patientSuchen(array $zugang, string $nachname, string $vorname, string $geburtsdatum): array {
        $this->suchen[] = [$nachname, $vorname, $geburtsdatum];
        return array_values(array_filter($this->treffer, fn($p) => $p['nachname'] === $nachname && $p['geburtsdatum'] === $geburtsdatum));
    }
    public function kontextOhneAkte(array $zugang, array $patient): array { $this->kontexte[] = $patient; return ['kontext' => 'ctx-' . count($this->kontexte), 'patient' => $patient]; }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->dokumente[] = [$kontext, $token, strlen($pdf), $titel]; }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void {
        if ($this->fehlerEintrag !== '') throw new RuntimeException($this->fehlerEintrag);
        $this->eintraege[] = [$kontext, $kuerzel, $text];
    }
}
$fhir = new TestFhir(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']);
$GLOBALS['dk_test_fhir'] = $fhir;
$max = ['id' => 'p-4711', 'nummer' => '004711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'adresse' => 'Musterweg 1, 12345 Beispielstadt'];

// --- Ressourcen für T2med: Aufbau wie in den anderen Modulen ---
$r = Fhir::dokumentRessource('ctx-1', dk_text_pdf([['Test']]), 'Krankenhausbrief Klinikum Beispielstadt 08.12.2026', 1796000000);
check($r['resourceType'] === 'DocumentReference' && ($r['content'][0]['attachment']['contentType'] ?? '') === 'application/pdf', 'DocumentReference');
$e = Fhir::eintragRessource('ctx-1', 'n', "Zeile 1\nZeile 2", 1796000000);
check($e['type'] === 'transaction' && $e['entry'][0]['resource']['valueString'] === "Zeile 1\nZeile 2" && $e['entry'][0]['resource']['extension'][0]['valueString'] === 'n', 'Akteneintrag');

// --- Eingänge: Scanordner (PDF, Bild, Unlesbares), Fax (Paar aus PDF und JSON), nichts doppelt ---
$klinik = dk_text_pdf([DK_BRIEF_KLINIK]);
file_put_contents("$dir/daten/scan-neu.tmp", 'x');
mkdir("$dir/daten/scan", 0700, true);
file_put_contents("$dir/daten/scan/brief.pdf", $klinik);
file_put_contents("$dir/daten/scan/foto.png", dk_scan_png("$dir/arbeit", DK_BRIEF_FACHARZT));
file_put_contents("$dir/daten/scan/kaputt.pdf", 'kein PDF');
file_put_contents("$dir/daten/scan/.verborgen", 'x');
foreach (glob("$dir/daten/scan/*") as $f) touch($f, time() - 60);
touch("$dir/daten/scan/.verborgen", time() - 60);
file_put_contents("$dir/daten/scan/frisch.pdf", dk_text_pdf([['wird gerade geschrieben']]));   // zu frisch: bleibt liegen
file_put_contents("$dir/fax/eingang/fax1.pdf", dk_text_pdf([DK_BRIEF_HEIM]));
file_put_contents("$dir/fax/eingang/fax1.json", json_encode(['absender' => '+49 30 5550100', 'zeit' => time() - 120]));
file_put_contents("$dir/fax/eingang/allein.pdf", $klinik);   // ohne JSON: noch nicht fertig, bleibt liegen
check(Verarbeitung::holen() === 3, 'drei Dokumente übernommen');
check(!is_file("$dir/daten/scan/brief.pdf") && !is_file("$dir/daten/scan/foto.png") && is_file("$dir/daten/scan/.verborgen") && is_file("$dir/daten/scan/frisch.pdf"), 'Scanordner geleert, Frisches und Verborgenes bleibt');
check(count(glob("$dir/daten/scan-fehler/*kaputt.pdf")) === 1, 'Unlesbares liegt im Fehlerordner');
check(!is_file("$dir/fax/eingang/fax1.pdf") && !is_file("$dir/fax/eingang/fax1.json") && is_file("$dir/fax/eingang/allein.pdf"), 'Fax übernommen, unvollständiges bleibt');
unlink("$dir/fax/eingang/allein.pdf"); unlink("$dir/daten/scan/frisch.pdf");
$alle = Dokumente::liste('offen');
check(count($alle) === 3 && $alle[0]['status'] === 'neu', 'drei neue Dokumente');
$nach = [];
foreach ($alle as $d) $nach[$d['quelle'] . ':' . $d['herkunft']] = (int)$d['id'];
check(isset($nach['scan:brief.pdf'], $nach['scan:foto.png'], $nach['fax:Fax von +49 30 5550100']), 'Quelle und Herkunft: ' . implode(' | ', array_keys($nach)));
[$idKlinik, $idFoto, $idFax] = [$nach['scan:brief.pdf'], $nach['scan:foto.png'], $nach['fax:Fax von +49 30 5550100']];
check(Dokumente::anlegen('upload', $klinik) === 0, 'dieselbe Datei kommt nicht doppelt');
wirft(fn() => Dokumente::anlegen('upload', 'GIF89a'), 'nur PDF');
Speicher::setzen('fax', '');
file_put_contents("$dir/fax/eingang/fax2.pdf", dk_text_pdf([['Fax zwei']]));
file_put_contents("$dir/fax/eingang/fax2.json", '{}');
check(Verarbeitung::holen() === 0 && is_file("$dir/fax/eingang/fax2.pdf"), 'Fax abgeschaltet: nichts wird geholt');
unlink("$dir/fax/eingang/fax2.pdf"); unlink("$dir/fax/eingang/fax2.json");
Speicher::setzen('fax', '1');

// --- Aufbereitung: Text bleibt, Bild bekommt Text (OCR), ohne KI danach „offen“ ---
check(Verarbeitung::lauf() === 3, 'drei aufbereitet');
$d = Dokumente::eins($idKlinik);
check($d['status'] === 'offen' && (int)$d['seiten'] === 1 && str_contains($d['text'], 'Kolonkarzinom') && !str_contains($d['schritte'], 'Text erkannt'), 'PDF mit Text: keine Texterkennung');
$d = Dokumente::eins($idFoto);
check($d['status'] === 'offen' && str_contains($d['schritte'], 'Text erkannt') && str_contains($d['text'], 'Echokardiographie'), 'Bild: Text erkannt (' . $d['schritte'] . ')');
check(str_contains(Verarbeitung::text(Dokumente::pfad($d)), 'Echokardiographie'), 'Textebene liegt im PDF');

// Leere Seite entfernen, liegende Seite drehen: Scan mit Seite 1 liegend, Seite 2 leer, Seite 3 aufrecht.
$scan = dk_zusammen("$dir/arbeit", [Verarbeitung::alsPdf(dk_scan_png("$dir/arbeit", DK_BRIEF_KLINIK, 90)), Verarbeitung::alsPdf(dk_leer_png()), Verarbeitung::alsPdf(dk_scan_png("$dir/arbeit", DK_BRIEF_FACHARZT))]);
$idScan = Dokumente::anlegen('scan', $scan, 'scan-3-seiten.pdf');
Verarbeitung::aufbereiten($idScan);
$d = Dokumente::eins($idScan);
check((int)$d['seiten'] === 2 && str_contains($d['schritte'], '1 leere Seite entfernt'), 'leere Seite entfernt: ' . $d['schritte']);
check(str_contains($d['schritte'], '1 Seite gedreht') && str_contains($d['text'], 'Kolonkarzinom') && str_contains($d['text'], 'Echokardiographie'), 'liegende Seite gedreht und gelesen: ' . $d['schritte']);
// Schritte abgeschaltet: nichts wird verändert.
foreach (['leer', 'ocr', 'drehen', 'verkleinern'] as $s) Speicher::setzen($s, '');
$idRoh = Dokumente::anlegen('scan', dk_zusammen("$dir/arbeit", [Verarbeitung::alsPdf(dk_scan_png("$dir/arbeit", DK_BRIEF_WERBUNG)), Verarbeitung::alsPdf(dk_leer_png())]), 'roh.pdf');
Verarbeitung::aufbereiten($idRoh);
$d = Dokumente::eins($idRoh);
check((int)$d['seiten'] === 2 && $d['schritte'] === '' && trim($d['text'], " \n\f") === '', 'ohne Schritte bleibt das Dokument, wie es ist: ' . $d['seiten'] . '/' . $d['schritte'] . '/' . json_encode($d['text']));
foreach (['leer', 'ocr', 'drehen', 'verkleinern'] as $s) Speicher::setzen($s, '1');
// Seiten von Hand
$png = Verarbeitung::seitenbild($d, 1);
check(str_starts_with($png, "\x89PNG") && count(glob("$dir/daten/vorschau/$idRoh-1-*.png")) === 1, 'Seitenbild');
wirft(fn() => Verarbeitung::seitenbild($d, 3), 'Seite 3 gibt es nicht');
Verarbeitung::drehen($idRoh, 1, 90, 'Anna Muster');
check(count(glob("$dir/daten/vorschau/$idRoh-*.png")) === 0, 'Vorschau nach dem Drehen verworfen');
Verarbeitung::seiteLoeschen($idRoh, 2, 'Anna Muster');
check((int)Dokumente::eins($idRoh)['seiten'] === 1, 'Seite entfernt');
check(str_contains(wirft(fn() => Verarbeitung::seiteLoeschen($idRoh, 1, 'Anna Muster'), 'letzte Seite'), 'letzte Seite'), 'die letzte Seite bleibt');
// Verkleinern: großes Bild wird deutlich kleiner, Text bleibt
$gross = imagecreatetruecolor(2480, 3508);
for ($i = 0; $i < 60000; $i++) imagesetpixel($gross, random_int(0, 2479), random_int(0, 3507), random_int(0, 0xffffff));
imagefilledrectangle($gross, 0, 0, 2479, 400, 0xffffff);
ob_start(); imagepng($gross); $grossPng = (string)ob_get_clean();
$grossPdf = Verarbeitung::alsPdf($grossPng);
file_put_contents("$dir/arbeit/gross.pdf", $grossPdf);
$vorher = filesize("$dir/arbeit/gross.pdf");
$gespart = Verarbeitung::verkleinern("$dir/arbeit/gross.pdf", 1);
clearstatcache();
check($vorher < Verarbeitung::KLEINER_AB ? $gespart === 0 : ($gespart >= 20 && filesize("$dir/arbeit/gross.pdf") < $vorher), "Verkleinern ($vorher Bytes, $gespart %)");
check(Verarbeitung::dunkelAnteil("$dir/arbeit/nichtda.png") >= 0, 'fehlendes Bild gilt nicht als leer');

// --- Einheitlicher Name, Angaben von Hand ---
Dokumente::angabenSpeichern($idFoto, ['art' => 'facharzt', 'absender' => "Kardiologische Praxis\nDr. Muster", 'datum' => '05.12.2026', 'betreff' => 'Echo', 'zusammenfassung' => "Echo normal.\nKontrolle in einem Jahr.", 'dringend' => ''], 'Anna Muster');
Dokumente::patientSpeichern($idFoto, ['nachname' => 'Musterfrau', 'vorname' => 'Erika', 'geburtsdatum' => '12.08.1955', 'nummer' => '0815'], 'Anna Muster');
$d = Dokumente::eins($idFoto);
check(Dokumente::titel($d) === 'Facharztbrief Kardiologische Praxis Dr. Muster 05.12.2026', 'Titel: ' . Dokumente::titel($d));
check(Dokumente::dateiname($d) === '2026-12-05_Facharztbrief_Kardiologische-Praxis-Dr-Muster_Musterfrau.pdf', 'Dateiname: ' . Dokumente::dateiname($d));
check($d['p_stand'] === 'hand' && $d['p_geb'] === '1955-08-12' && $d['p_nummer'] === '815', 'Patient von Hand');
check(str_contains(wirft(fn() => Dokumente::patientSpeichern($idFoto, ['nachname' => 'X', 'geburtsdatum' => '31.02.2020'], 'a'), 'Datum'), 'TT.MM.JJJJ'), 'falsches Geburtsdatum');
check(Dokumente::angaben(['art' => 'gibtesnicht', 'dringend' => 'ja', 'dringend_grund' => str_repeat('x', 400)])['art'] === 'sonstiges', 'unbekannte Art wird Sonstiges');

// --- KI: Einstellungen, externer Dienst nur mit Bestätigung ---
check(!Ki::an() && !is_file(Ki::marke()), 'KI ist anfangs aus');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell' => 'gpt-4.1-mini']), 'Schlüssel'), 'API-Schlüssel'), 'OpenAI braucht den Schlüssel');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => 'openai', 'modell' => 'gpt-4.1-mini', 'schluessel' => 'sk-erfunden-0000']), 'Datenschutz'), 'Datenschutz'), 'externer Dienst nur mit Bestätigung');
check(!Ki::an(), 'ohne Bestätigung bleibt die KI aus');
Ki::speichern($k, ['anbieter' => 'openai', 'modell' => 'gpt-4.1-mini', 'schluessel' => 'sk-erfunden-0000', 'datenschutz' => '1']);
$e = Ki::laden();
check(Ki::an() && is_file(Ki::marke()) && $e['bestaetigt']['von'] === 'anna' && $e['bestaetigt']['ziel'] === Ki::OPENAI, 'Bestätigung mit Name und Ziel vermerkt');
check(!str_contains(Speicher::wert('ki'), 'sk-erfunden') && $k->entschluesseln($e['schluessel'], 'ki') === 'sk-erfunden-0000', 'Schlüssel liegt verschlüsselt');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => 'ionos', 'modell' => 'meta-llama/Llama-3.3-70B-Instruct']), 'neues Ziel'), 'Datenschutz'), 'neues Ziel = neue Bestätigung');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'http://ki.example.org/v1', 'modell' => 'x']), 'http außen'), 'https'), 'Server außerhalb nur mit https');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'ftp://192.0.2.20/v1', 'modell' => 'x']), 'ftp');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'http://192.168.1.20:11434/v1', 'modell' => 'böse modell']), 'Modellname');
check(Ki::extern(['anbieter' => 'lokal', 'url' => 'https://ki.example.org/v1']) && !Ki::extern(['anbieter' => 'lokal', 'url' => 'http://192.168.1.20:11434/v1']) && !Ki::extern(['anbieter' => 'lokal', 'url' => 'http://ki.praxis.internal/v1']), 'extern oder Praxisnetz');

// OpenAI: Responses, nur der Text geht hinaus; Antwort wird geprüft
$anfragen = [];
$antwort = ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt, Innere Medizin', 'datum' => '2026-12-08', 'betreff' => 'Entlassbrief', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970'],
    'zusammenfassung' => "Stationär 01.–08.12.2026.\nNeu: Kolonkarzinom, OP geplant.\nBitte Blutbildkontrolle.", 'dringend' => true, 'dringend_grund' => 'Neue Krebsdiagnose'];
Ki::$http = function (string $url, array $kopf, string $koerper) use (&$anfragen, &$antwort): array {
    $anfragen[] = [$url, $kopf, json_decode($koerper, true)];
    return [200, json_encode(['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => "```json\n" . json_encode($antwort) . "\n```"]]]]])];
};
Dokumente::setzen($idKlinik, ['status' => 'lesen']);
check(Ki::lauf($k) === [1, 0, false], 'ein Dokument erfasst');
check($anfragen[0][0] === 'https://api.openai.com/v1/responses' && in_array('Authorization: Bearer sk-erfunden-0000', $anfragen[0][1], true) && $anfragen[0][2]['store'] === false, 'Anfrage an Responses');
check(str_contains($anfragen[0][2]['input'], 'Kolonkarzinom') && str_contains($anfragen[0][2]['instructions'], 'dringend'), 'Text und Anweisung');
$d = Dokumente::eins($idKlinik);
check($d['status'] === 'offen' && $d['art'] === 'krankenhaus' && $d['datum'] === '2026-12-08' && (int)$d['dringend'] === 1 && $d['dringend_grund'] === 'Neue Krebsdiagnose' && $d['ki_stand'] === 'ok', 'Angaben der KI übernommen');
check($d['p_nachname'] === 'Mustermann' && $d['p_geb'] === '1970-04-01' && $d['p_stand'] === 'ki', 'Patient von der KI (T2med ist aus: keine Suche)');
check($fhir->suchen === [], 'ohne eingeschaltetes T2med keine Suche');
check(Dokumente::titel($d) === 'Krankenhausbrief Klinikum Beispielstadt, Innere Medizin 08.12.2026', 'Titel: ' . Dokumente::titel($d));
// Der von Hand eingetragene Patient bleibt beim erneuten Lesen
Dokumente::setzen($idFoto, ['status' => 'lesen']);
Ki::lauf($k);
$d = Dokumente::eins($idFoto);
check($d['p_nachname'] === 'Musterfrau' && $d['p_stand'] === 'hand' && $d['art'] === 'krankenhaus', 'Patient von Hand bleibt');
Dokumente::angabenSpeichern($idFoto, ['art' => 'facharzt', 'absender' => 'Kardiologische Praxis Dr. Muster', 'datum' => '05.12.2026', 'zusammenfassung' => 'Echo normal.'], 'Anna Muster');
// Unlesbare Antwort: drei Versuche mit Pause, dann ohne Erfassung in den Posteingang
Ki::$http = fn() => [200, json_encode(['output_text' => 'Das kann ich nicht.'])];
Dokumente::setzen($idFax, ['status' => 'lesen']);
check(Ki::lauf($k) === [0, 1, false] && Dokumente::eins($idFax)['status'] === 'lesen', 'Fehlversuch: bleibt in der Warteschlange');
check(Ki::lauf($k) === [0, 0, false], 'Pause zwischen den Versuchen');
check(Ki::lauf($k, time() + 400) === [0, 1, false] && Ki::lauf($k, time() + 800) === [0, 1, false], 'zweiter und dritter Versuch');
$d = Dokumente::eins($idFax);
check($d['status'] === 'offen' && $d['ki_stand'] === 'fehler' && (int)$d['ki_versuche'] === 3 && str_contains($d['ki_fehler'], 'nicht lesbar'), 'nach drei Versuchen ohne Erfassung im Posteingang');
Ki::$http = fn() => [401, json_encode(['error' => ['message' => 'Incorrect API key']])];
check(str_contains(wirft(fn() => Ki::erfassen($k, $idFax), 'HTTP 401'), 'HTTP 401') && str_contains(Ki::antwortText(['output_text' => 'x']), 'x'), 'Fehler des Dienstes wird gemeldet');

// Eigener Server im Praxisnetz: Chat completions, ohne Bestätigung, Telefon hat Vorrang
Ki::speichern($k, ['anbieter' => 'lokal', 'url' => 'http://192.168.1.20:11434/v1/', 'modell' => 'llama3.1:8b', 'vorrang' => '1', 'schluessel_entfernen' => '1', 'zusatz' => 'Befunde des Labors Beispielstadt sind nie dringend.']);
$e = Ki::laden();
check(Ki::an() && $e['bestaetigt'] === null && $e['schluessel'] === '' && Ki::basis($e) === 'http://192.168.1.20:11434/v1', 'eigener Server ohne Bestätigung');
$anfragen = [];
$antwort = ['art' => 'pflegeheim', 'absender' => 'Seniorenheim Am Beispielpark', 'datum' => '10.12.2026', 'betreff' => 'Bitte um Rückruf', 'patient' => ['vorname' => 'Berta', 'nachname' => 'Beispiel', 'geburtsdatum' => '1938-03-03'],
    'zusammenfassung' => 'Bewohnerin verwirrt, trinkt kaum. Bitte um Hausbesuch heute.', 'dringend' => true, 'dringend_grund' => 'Eilige Anfrage aus dem Pflegeheim'];
$mit400 = true;
Ki::$http = function (string $url, array $kopf, string $koerper) use (&$anfragen, &$antwort, &$mit400): array {
    $j = json_decode($koerper, true);
    $anfragen[] = [$url, $kopf, $j];
    if ($mit400 && isset($j['response_format'])) return [400, '{"error":"response_format wird nicht unterstützt"}'];
    return [200, json_encode(['choices' => [['message' => ['content' => json_encode($antwort)]]]])];
};
Dokumente::setzen($idFax, ['status' => 'lesen', 'ki_versuche' => 0]);
file_put_contents("$dir/telefon/ki-telefon.json", json_encode(['offen' => 2, 'zeit' => time()]));
check(Ki::lauf($k) === [0, 0, true] && $anfragen === [], 'Telefon wartet: Dokumente warten');
file_put_contents("$dir/telefon/ki-telefon.json", json_encode(['offen' => 2, 'zeit' => time() - 600]));
check(!Ki::telefonZuerst($e), 'alte Meldung des Telefons gilt nicht mehr');
file_put_contents("$dir/telefon/ki-telefon.json", json_encode(['offen' => 2, 'zeit' => time()]));
Dokumente::setzen($idFax, ['eingang' => time() - 3600]);
check(Ki::lauf($k) === [1, 0, false], 'nach einer halben Stunde wartet ein Dokument nicht länger');
check(count($anfragen) === 2 && $anfragen[0][0] === 'http://192.168.1.20:11434/v1/chat/completions' && !isset($anfragen[1][2]['response_format']) && $anfragen[0][1] === ['Content-Type: application/json'], 'Chat completions, bei HTTP 400 ohne JSON-Vorgabe');
check(str_contains($anfragen[1][2]['messages'][0]['content'], 'Labors Beispielstadt') && str_contains($anfragen[1][2]['messages'][1]['content'], 'Eingegangen als: Fax'), 'Zusatz der Praxis und Quelle');
file_put_contents("$dir/telefon/ki-telefon.json", json_encode(['offen' => 0, 'zeit' => time()]));
$d = Dokumente::eins($idFax);
check($d['art'] === 'pflegeheim' && (int)$d['dringend'] === 1 && $d['p_nachname'] === 'Beispiel', 'Fax vom Pflegeheim erfasst');
// Anweisungen im Dokument ändern nichts an der Prüfung der Antwort
$a = Ki::auswerten('{"art":"<script>","absender":["x"],"datum":"gestern","zusammenfassung":"ok","dringend":"vielleicht","patient":"Max"}');
check($a['angaben']['art'] === 'sonstiges' && $a['angaben']['absender'] === '' && $a['angaben']['datum'] === '' && $a['angaben']['dringend'] === 0 && $a['patient']['nachname'] === '', 'Antwort der KI wird Feld für Feld geprüft');
// Neue Dokumente warten jetzt auf die KI
$idWerbung = Dokumente::anlegen('upload', dk_text_pdf([DK_BRIEF_WERBUNG]), 'werbung.pdf');
Verarbeitung::aufbereiten($idWerbung);
check(Dokumente::eins($idWerbung)['status'] === 'lesen', 'mit KI wartet das Dokument auf das Lesen');
$antwort = ['art' => 'werbung', 'absender' => 'Musterversand Praxisbedarf', 'datum' => '', 'betreff' => 'Angebot', 'patient' => ['vorname' => '', 'nachname' => '', 'geburtsdatum' => ''], 'zusammenfassung' => 'Werbung für Untersuchungsliegen.', 'dringend' => false, 'dringend_grund' => 'egal'];
$mit400 = false;
Ki::lauf($k);
$d = Dokumente::eins($idWerbung);
check($d['status'] === 'offen' && $d['art'] === 'werbung' && $d['p_stand'] === '' && $d['dringend_grund'] === '', 'Werbung ohne Patient, nicht dringend');

// --- T2med: Suche nur eingeschaltet und angemeldet; eindeutig, mehrdeutig, unbekannt ---
check(str_contains(wirft(fn() => Akte::zuordnen($k, $idKlinik), 'aus'), 'nicht eingeschaltet'), 'T2med aus');
Speicher::setzen('t2med', '1');
check(str_contains(wirft(fn() => Akte::zuordnen($k, $idKlinik), 'nicht angemeldet'), 'nicht bei T2med angemeldet'), 'ohne Zugang');
file_put_contents("$dir/zugang/dokumente.json", json_encode(['token' => 'tok-erfunden', 'bis' => time() + 3600, 'lanr' => '123456789', 'bsnr' => '987654321']));
check(Akte::hindernis($k) === '', 'Zugang da');
check(Akte::zuordnen($k, $idKlinik) === 'unbekannt' && Dokumente::eins($idKlinik)['p_stand'] === 'unbekannt' && $fhir->suchen === [['Mustermann', 'Max', '1970-04-01']], 'kein Treffer');
$fhir->treffer = [$max, ['id' => 'p-4712', 'nummer' => '4712'] + $max];
check(Akte::zuordnen($k, $idKlinik) === 'mehrdeutig' && count(json_decode(Dokumente::eins($idKlinik)['p_treffer'], true)) === 2, 'zwei Treffer');
wirft(fn() => Akte::waehlen($idKlinik, 'p-9999', 'Anna Muster'), 'fremder Treffer');
wirft(fn() => Akte::ablegen($k, $idKlinik, true, 'Anna Muster'), 'ohne Zuordnung keine Ablage');
Akte::waehlen($idKlinik, 'p-4712', 'Anna Muster');
$d = Dokumente::eins($idKlinik);
check($d['p_stand'] === 'gefunden' && $d['p_pid'] === 'p-4712' && $d['p_nummer'] === '4712' && $d['p_treffer'] === '', 'Treffer gewählt');
$fhir->treffer = [$max];
Dokumente::patientSpeichern($idKlinik, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970'], 'Anna Muster');
check(Akte::zuordnen($k, $idKlinik) === 'gefunden' && Dokumente::eins($idKlinik)['p_nummer'] === '4711', 'eindeutig gefunden, Nummer ohne führende Nullen');
// Die KI sucht nach dem Lesen von selbst
$antwort = ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'datum' => '2026-12-08', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'], 'zusammenfassung' => 'Entlassbrief.', 'dringend' => false];
$d = Dokumente::eins($idScan);
Dokumente::setzen($idScan, ['status' => 'lesen']);
Ki::lauf($k);
check(Dokumente::eins($idScan)['p_stand'] === 'gefunden' && Dokumente::eins($idScan)['p_pid'] === 'p-4711', 'nach dem Lesen in T2med gefunden');

// --- Vidieren: Dringendes liegt von selbst bei den Ärzten, Vorlage an eine Person, Vermerk ---
check(array_column(Dokumente::aerzte($personen), 'login') === ['erika', 'hans'], 'wer vidieren darf');
$zuVidieren = array_column(Dokumente::liste('vidieren', '', 'erika'), 'id');
check(in_array($idKlinik, $zuVidieren) && in_array($idFax, $zuVidieren) && !in_array($idFoto, $zuVidieren), 'Dringendes steht bei den Ärzten');
Speicher::setzen('dringend_arzt', '');
check(Dokumente::liste('vidieren', '', 'erika') === [], 'abgeschaltet: nur Vorgelegtes');
Speicher::setzen('dringend_arzt', '1');
check(Dokumente::liste('offen')[0]['dringend'] == 1, 'Dringendes steht oben');
Dokumente::vidieren($idFax, 'Hausbesuch heute 14 Uhr', $erika);
$d = Dokumente::eins($idFax);
check($d['status'] === 'offen' && $d['vidiert_name'] === 'Dr. med. Erika Beispiel' && !in_array($idFax, array_column(Dokumente::liste('vidieren', '', 'erika'), 'id')), 'dringendes gesehen: bleibt bei der Anmeldung, verschwindet beim Arzt');
wirft(fn() => Dokumente::anArzt($idFoto, 'anna', '', $anna, $personen), 'Anna darf nicht vidieren');
Dokumente::anArzt($idFoto, 'erika', 'Termin vorziehen?', $anna, $personen);
check(Dokumente::eins($idFoto)['status'] === 'arzt' && array_column(Dokumente::liste('arzt'), 'id') === [$idFoto], 'liegt beim Arzt');
check(in_array($idFoto, array_column(Dokumente::liste('vidieren', '', 'erika'), 'id')) && !in_array($idFoto, array_column(Dokumente::liste('vidieren', '', 'hans'), 'id')), 'nur bei der gewählten Ärztin');
wirft(fn() => Dokumente::vidieren($idFoto, '', ['login' => 'hans', 'name' => 'Dr. med. Hans Muster']), 'andere Person');
wirft(fn() => Akte::ablegen($k, $idFoto, false, 'Anna Muster'), 'beim Arzt: keine Ablage');
wirft(fn() => Dokumente::erledigen($idFoto, 'Anna Muster'), 'beim Arzt: nicht erledigen');
Dokumente::vidieren($idFoto, 'Kein Handlungsbedarf', $erika);
$d = Dokumente::eins($idFoto);
check($d['status'] === 'vidiert' && $d['vidiert_notiz'] === 'Kein Handlungsbedarf' && in_array($idFoto, array_column(Dokumente::liste('offen'), 'id')), 'vidiert: zurück bei der Anmeldung');
Dokumente::anArzt($idWerbung, '', '', $anna, $personen);
check(in_array($idWerbung, array_column(Dokumente::liste('vidieren', '', 'hans'), 'id')), 'an alle vorgelegt');
Dokumente::zurueckholen($idWerbung, 'Anna Muster');
check(Dokumente::eins($idWerbung)['status'] === 'offen', 'Vorlage zurückgeholt');

// --- Ablage in T2med: Dokument nie doppelt, Eintrag mit Zusammenfassung und Vermerk ---
check(Speicher::wert('kuerzel') === 'n', 'Kürzel Notiz');
$fhir->fehlerEintrag = 'T2med hat den Eintrag abgelehnt (HTTP 500).';
check(str_contains(wirft(fn() => Akte::ablegen($k, $idKlinik, true, 'Anna Muster'), 'Eintrag scheitert'), 'HTTP 500'), 'Fehler beim Eintrag');
$d = Dokumente::eins($idKlinik);
check((int)$d['dok_ok'] === 1 && (int)$d['eintrag_ok'] === 0 && $d['status'] === 'offen' && str_contains($d['fehler'], 'HTTP 500') && count($fhir->dokumente) === 1, 'Dokument liegt, Eintrag offen');
wirft(fn() => Verarbeitung::drehen($idKlinik, 1, 90, 'Anna Muster'), 'nach der Ablage bleiben die Seiten');
$fhir->fehlerEintrag = '';
Akte::ablegen($k, $idKlinik, true, 'Anna Muster');
$d = Dokumente::eins($idKlinik);
check(count($fhir->dokumente) === 1 && count($fhir->eintraege) === 1 && $d['status'] === 'erledigt' && (int)$d['abgelegt'] > 0 && $d['fehler'] === '', 'zweiter Versuch schickt nur noch den Eintrag');
check($fhir->dokumente[0][1] === 'tok-erfunden' && $fhir->dokumente[0][3] === Dokumente::titel($d) && $fhir->kontexte[0]['pid'] === 'p-4711' && $fhir->kontexte[0]['nummer'] === '4711', 'Kontext für den gefundenen Patienten');
check($fhir->eintraege[0][1] === 'n' && str_contains($fhir->eintraege[0][2], 'Krankenhausbrief') && str_contains($fhir->eintraege[0][2], 'Kolonkarzinom'), 'Eintrag mit Titel und Zusammenfassung');
Dokumente::patientSpeichern($idFoto, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970'], 'Anna Muster');
Akte::zuordnen($k, $idFoto);
Akte::ablegen($k, $idFoto, true, 'Anna Muster');
check(str_contains($fhir->eintraege[1][2], 'Vidiert: Dr. med. Erika Beispiel') && str_contains($fhir->eintraege[1][2], 'Kein Handlungsbedarf'), 'Vermerk der Ärztin steht im Eintrag');
Akte::ablegen($k, $idScan, false, 'Anna Muster');
check(count($fhir->eintraege) === 2 && count($fhir->dokumente) === 3, 'ohne Haken kein Eintrag');
unlink("$dir/zugang/dokumente.json");
check(str_contains(wirft(fn() => Akte::ablegen($k, $idFax, false, 'Anna Muster'), 'abgemeldet'), 'nicht bei T2med angemeldet'), 'ohne Anmeldung keine Ablage');

// --- Aufgaben ---
Dokumente::aufgabeNeu($idFax, "Heim anrufen,\nHausbesuch eintragen", 'anna', date('Y-m-d', time() - 86400), $anna, $personen);
Dokumente::aufgabeNeu($idFax, 'Medikamentenplan faxen', '', '', $anna, $personen);
wirft(fn() => Dokumente::aufgabeNeu($idFax, '  ', '', '', $anna, $personen), 'leere Aufgabe');
wirft(fn() => Dokumente::aufgabeNeu($idFax, 'x', 'niemand', '', $anna, $personen), 'unbekannte Person');
wirft(fn() => Dokumente::aufgabeNeu($idFax, 'x', '', 'morgen', $anna, $personen), 'Datum');
$a = Dokumente::aufgaben($idFax);
check(count($a) === 2 && $a[0]['text'] === 'Heim anrufen, Hausbesuch eintragen' && $a[0]['fuer_name'] === 'Anna Muster', 'Aufgaben angelegt');
check(count(Dokumente::aufgabenOffen('anna')) === 2 && count(Dokumente::aufgabenOffen('erika')) === 1, 'eigene und die für alle');
$h = Dokumente::hinweise(['eingang' => true, 'vidieren' => false], 'anna', '/dokumente');
check(count($h) === 2 && $h[0]['stufe'] === 'err' && $h[0]['marke'] === '1 dringend' && $h[0]['zahl'] === 3 && $h[1]['marke'] === '1 überfällig', 'Hinweise: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
foreach ($h as $x) check(!preg_match('/Muster|Beispiel|Heim/u', $x['titel'] . $x['text'] . $x['marke']), 'Hinweise ohne Namen und Inhalte');
check(Dokumente::hinweise(['eingang' => false, 'vidieren' => true], 'erika', '/dokumente')[0]['link'] === '/dokumente/aufgaben', 'Ärztin: nur die Aufgabe für alle');
check(Dokumente::aufgabeErledigt((int)$a[0]['id'], true, 'Anna Muster') === $idFax && count(Dokumente::aufgabenOffen('anna')) === 1, 'Aufgabe erledigt');
Dokumente::aufgabeErledigt((int)$a[0]['id'], false, 'Anna Muster');
Dokumente::aufgabeLoeschen((int)$a[0]['id']);
check(count(Dokumente::aufgaben($idFax)) === 1, 'Aufgabe gelöscht');

// --- Suche, Zahlen, Erledigen, Papierkorb, Aufräumen ---
check(array_column(Dokumente::liste('alle', 'beispielpark rückruf'), 'id') === [$idFax] && Dokumente::liste('alle', 'gibtesnicht') === [] && count(Dokumente::liste('alle', '100%')) === 0, 'Suche nach Wörtern');
check(array_column(Dokumente::liste('alle', 'Untersuchungsliegen'), 'id') === [$idWerbung], 'Suche im Text des Dokuments');
$z = Dokumente::zahlen('anna');
check($z['offen'] === 3 && $z['erledigt'] === 3 && $z['dringend'] === 1 && $z['papierkorb'] === 0, 'Zahlen: ' . json_encode($z));
$stand = Dokumente::stand();
Dokumente::erledigen($idFax, 'Anna Muster');
check(Dokumente::eins($idFax)['status'] === 'erledigt', 'erledigt');
Dokumente::oeffnen($idFax, 'Anna Muster');
check(Dokumente::eins($idFax)['status'] === 'vidiert', 'wieder offen (war vidiert)');
Dokumente::inPapierkorb($idWerbung, 'Anna Muster');
wirft(fn() => Dokumente::loeschen($idFax), 'endgültig nur aus dem Papierkorb');
Dokumente::wiederherstellen($idWerbung, 'Anna Muster');
check(Dokumente::eins($idWerbung)['status'] === 'offen', 'wiederhergestellt');
Dokumente::inPapierkorb($idWerbung, 'Anna Muster');
$datei = Dokumente::pfad(Dokumente::eins($idWerbung));
check(Dokumente::aufraeumen() === 0 && is_file($datei), 'frisch im Papierkorb bleibt');
check(Dokumente::aufraeumen(time() + 8 * 86400) === 1 && !is_file($datei) && Dokumente::eins($idWerbung) === null, 'Papierkorb nach 7 Tagen geleert');
Dokumente::erledigen($idFax, 'Anna Muster');
check(Dokumente::aufraeumen(time() + 31 * 86400) === 3 && Dokumente::eins($idFax) !== null && Dokumente::eins($idKlinik) === null, 'Erledigtes nach 30 Tagen gelöscht, mit offener Aufgabe bleibt es');
Speicher::setzen('aufbewahren', '0');
foreach (Dokumente::aufgaben($idFax) as $a) Dokumente::aufgabeErledigt((int)$a['id'], true, 'Anna Muster');
check(Dokumente::aufraeumen(time() + 400 * 86400) === 0, '0 Tage = nie löschen');
check(count(Dokumente::verlauf($idFax)) > 5 && Dokumente::stand() !== $stand, 'Verlauf und Stand');
foreach (Dokumente::ueberblick() as $p) check(isset($p['title'], $p['state']) && in_array($p['state'], ['done', 'open'], true), 'Einrichtungs-Überblick');
// KI aus: Wartendes geht an die Anmeldung, Marke verschwindet
$idNeu = Dokumente::anlegen('upload', dk_text_pdf([['Noch ein Brief mit genug Text, damit keine Texterkennung noetig ist.']]), 'neu.pdf');
Verarbeitung::aufbereiten($idNeu);
Ki::speichern($k, ['anbieter' => 'aus']);
check(!Ki::an() && !is_file(Ki::marke()) && Dokumente::eins($idNeu)['status'] === 'offen', 'KI aus: nichts wartet mehr');
echo "dokumente: Fachlogik ok\n";
