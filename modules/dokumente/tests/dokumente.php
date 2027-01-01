<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Dokumente: Fachlogik ohne Webserver (Eingänge, Aufbereitung mit echtem gs/qpdf/tesseract, KI mit nachgestellter Schnittstelle,
// T2med mit nachgestellter Schnittstelle, Vidieren, Aufgaben, Aufräumen). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Akte, AufgabenModul, Benennung, Dokumente, Fhir, Foto, Ki, Speicher, Uebergabe, Verarbeitung, Wissen};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext', '/usr/bin/tesseract'] as $p) if (!is_executable($p)) { echo "dokumente: übersprungen ($p fehlt)\n"; exit(0); }
$dir = sys_get_temp_dir() . '/dokumente-test-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax/empfang', 'ki', 'arbeit', 'zugang'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => []],
    'ki' => ['ausgang' => "$dir/ki", 'anbieter' => [
        ['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'llama3.1:8b', 'modell_ton' => '', 'bereit' => true],
        ['id' => '0a0a0a0a', 'name' => 'OpenAI', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1-mini', 'modell_ton' => '', 'bereit' => true],
        ['id' => '0b0b0b0b', 'name' => 'IONOS', 'art' => 'ionos', 'extern' => true, 'modell' => 'meta-llama/Llama-3.3-70B-Instruct', 'modell_ton' => '', 'bereit' => false]]]]));
Speicher::$data = "$dir/daten";
PraxisherzDokumente\Faxen::$austausch = "$dir/fax";
$k = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['dk_test_modul'] = $k;
/** Zugang „ohne Aufruf“ so ein- und ausschalten, wie ihn die Basis verteilt (Einrichtung → T2med → Zugang je Modul). */
function zugang(bool $an): void {
    global $dir;
    $f = "$dir/verbindungen/dokumente.json";
    $d = json_decode((string)file_get_contents($f), true);
    unset($d['t2med_geraet']);
    file_put_contents($f, json_encode($d + ($an ? ['t2med_geraet' => ['datei' => "$dir/zugang/dokumente.json"]] : [])));
}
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
$r2 = Fhir::dokumentRessource('ctx-1', dk_text_pdf([['Test']]), 'FA Neurologie: Kopfschmerz', 1796000000);
check($r2['description'] === 'FA Neurologie: Kopfschmerz' && ($r2['content'][0]['attachment']['title'] ?? '') === 'FA Neurologie: Kopfschmerz', 'Titel lesbar in description und attachment.title');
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
file_put_contents("$dir/fax/empfang/fax1.pdf", dk_text_pdf([DK_BRIEF_HEIM]));
file_put_contents("$dir/fax/empfang/fax1.json", json_encode(['name' => 'fax1', 'empfangen' => gmdate('c', time() - 120), 'absender' => '49305550100', 'seiten' => 1, 'status' => 'SUCCESS']));
file_put_contents("$dir/fax/empfang/allein.pdf", $klinik);   // ohne JSON: noch nicht fertig, bleibt liegen
check(Verarbeitung::holen() === 3, 'drei Dokumente übernommen');
check(!is_file("$dir/daten/scan/brief.pdf") && !is_file("$dir/daten/scan/foto.png") && is_file("$dir/daten/scan/.verborgen") && is_file("$dir/daten/scan/frisch.pdf"), 'Scanordner geleert, Frisches und Verborgenes bleibt');
check(count(glob("$dir/daten/scan-fehler/*kaputt.pdf")) === 1, 'Unlesbares liegt im Fehlerordner');
// Noch einmal einlesen überschreibt keinen neuen Scan gleichen Namens; auch lange Namen von früher lassen sich ansehen und löschen
$sfName = '20261220-080000-scan.pdf'; $sfLang = '20261220-080000-' . str_repeat('a', 230) . '.pdf';
file_put_contents("$dir/daten/scan-fehler/$sfName", 'alt'); file_put_contents("$dir/daten/scan-fehler/$sfLang", 'lang'); file_put_contents("$dir/daten/scan/scan.pdf", 'neu');
Verarbeitung::scanFehlerWeg($sfName, true);
$sfNeu = array_values(array_filter(glob("$dir/daten/scan/*") ?: [], fn($f) => file_get_contents($f) === 'alt'));
check(file_get_contents("$dir/daten/scan/scan.pdf") === 'neu' && count($sfNeu) === 1 && !is_file("$dir/daten/scan-fehler/$sfName"), 'gleicher Name: beide Scans bleiben');
unlink($sfNeu[0]); unlink("$dir/daten/scan/scan.pdf");
file_put_contents("$dir/daten/scan-fehler/$sfName", 'alt');
Verarbeitung::scanFehlerWeg($sfName, true);
check(@file_get_contents("$dir/daten/scan/scan.pdf") === 'alt', 'sonst unter dem alten Namen');
unlink("$dir/daten/scan/scan.pdf");
check(is_file(Verarbeitung::scanFehlerPfad($sfLang)), 'langer Name');
Verarbeitung::scanFehlerWeg($sfLang, false);
check(!is_file("$dir/daten/scan-fehler/$sfLang"), 'langer Name gelöscht');
wirft(fn() => Verarbeitung::scanFehlerPfad('../dokumente.db'), 'kein Pfad nach außen');
check(!is_file("$dir/fax/empfang/fax1.pdf") && !is_file("$dir/fax/empfang/fax1.json") && is_file("$dir/fax/empfang/allein.pdf"), 'Fax übernommen, unvollständiges bleibt');
unlink("$dir/fax/empfang/allein.pdf"); unlink("$dir/daten/scan/frisch.pdf");
$alle = Dokumente::liste('offen');
check(count($alle) === 3 && $alle[0]['status'] === 'neu', 'drei neue Dokumente');
// „Älteste zuerst“ (Wunsch des Nutzers 21.12.2026): genau umgekehrte Reihenfolge, solange nichts dringend ist
check(array_column(Dokumente::liste('offen', '', '', 300, [], true), 'id') === array_reverse(array_column($alle, 'id')), 'älteste zuerst');
$nach = [];
foreach ($alle as $d) $nach[$d['quelle'] . ':' . $d['herkunft']] = (int)$d['id'];
check(isset($nach['scan:brief.pdf'], $nach['scan:foto.png'], $nach['fax:49305550100']), 'Quelle und Herkunft: ' . implode(' | ', array_keys($nach)));
[$idKlinik, $idFoto, $idFax] = [$nach['scan:brief.pdf'], $nach['scan:foto.png'], $nach['fax:49305550100']];
check(Dokumente::anlegen('upload', $klinik) === 0, 'dieselbe Datei kommt nicht doppelt');
wirft(fn() => Dokumente::anlegen('upload', 'GIF89a'), 'nur PDF');
check(Verarbeitung::$neueFaxe === 1 && abs((int)Dokumente::eins($idFax)['eingang'] - (time() - 120)) < 5, 'ein neues Fax gezählt, Empfangszeit aus der Meldung der Telefonanlage');
file_put_contents("$dir/fax/empfang/kaputt.pdf", 'kein PDF');
file_put_contents("$dir/fax/empfang/kaputt.json", '{}');
check(Verarbeitung::holen() === 0 && !is_file("$dir/fax/empfang/kaputt.pdf") && Verarbeitung::$neueFaxe === 0, 'unlesbares Fax wird verworfen und nicht jede Minute neu versucht');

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
check(in_array(Verarbeitung::bildArt($png), ['image/png', 'image/jpeg'], true) && imagecreatefromstring($png) && count(glob("$dir/daten/vorschau/$idRoh-1-*")) === 1 && Verarbeitung::seitenbild($d, 1) === $png, 'Seitenbild');
wirft(fn() => Verarbeitung::seitenbild($d, 3), 'Seite 3 gibt es nicht');
Verarbeitung::drehen($idRoh, 1, 90, 'Anna Muster');
check(count(glob("$dir/daten/vorschau/$idRoh-*")) === 0, 'Vorschau nach dem Drehen verworfen');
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
check(Dokumente::titel($d) === 'FA Kardiologische Praxis Dr. Muster: Echo', 'Titel: ' . Dokumente::titel($d));
// --- Benennungsregeln der Praxis ---
check(Benennung::name(['art' => 'facharzt', 'kurz' => 'Neurologie', 'absender' => 'Neurologische Praxis Dr. Beispiel', 'betreff' => 'Kontrolle Epilepsie - Levetiracetam erhöht auf 1000mg 1-0-1', 'datum' => ''])
    === 'FA Neurologie: Kontrolle Epilepsie - Levetiracetam erhöht auf 1000mg 1-0-1', 'Schema Facharzt');
check(Benennung::name(['art' => 'pflegedienst', 'kurz' => 'Musterpflege', 'absender' => '', 'betreff' => '', 'datum' => '']) === 'PD Musterpflege', 'ohne Betreff kein Doppelpunkt');
check(Benennung::name(['art' => 'sonstiges', 'kurz' => '', 'absender' => '', 'betreff' => 'Rechnung', 'datum' => '']) === 'Rechnung' && Benennung::name(['art' => '', 'kurz' => '', 'absender' => '', 'betreff' => '', 'datum' => '']) === 'Dokument', 'leere Teile fallen weg');
Benennung::speichern(['an' => '1', 'muster' => '{kuerzel} {kurz}: {betreff}', 'kz' => Benennung::KUERZEL, 'abk' => "Musterstadt = MUS\nBeispielstadt=BSP\n"]);
check(Benennung::name(['art' => 'krankenhaus', 'kurz' => 'Bad Musterstadt', 'absender' => 'Klinikum Bad Musterstadt', 'betreff' => 'Pneumonie', 'datum' => '']) === 'KH MUS: Pneumonie', 'Abkürzung im Kurznamen');
check(Benennung::name(['art' => 'krankenhaus', 'kurz' => '', 'absender' => 'Klinikum Beispielstadt, Innere', 'betreff' => 'Pneumonie', 'datum' => '']) === 'KH BSP: Pneumonie', 'Abkürzung im Absender');
check(str_contains(Ki::prompt(Ki::laden()), 'Musterstadt = MUS') && str_contains(Ki::prompt(['zusatz' => '', 'prompt' => '']), Ki::FEST), 'KI bekommt die Abkürzungen, fester Schluss');
Benennung::speichern(['an' => '1', 'muster' => '{datum} {art} – {absender}', 'kz' => ['facharzt' => 'Facharzt'] + Benennung::KUERZEL, 'abk' => '']);
check(Dokumente::titel($d) === '05.12.2026 Facharztbrief – Kardiologische Praxis Dr. Muster' && Benennung::laden()['kuerzel']['facharzt'] === 'Facharzt', 'eigenes Muster: ' . Dokumente::titel($d));
foreach ([['muster' => '{gibtsnicht} x'], ['muster' => 'ohne Platzhalter'], ['muster' => '{betreff} }'], ['muster' => '{betreff}', 'kz' => ['facharzt' => 'zu langes Kürzel hier']], ['muster' => '{betreff}', 'abk' => 'ohne Gleichheitszeichen']] as $falsch) {
    $fehler = '';
    try { Benennung::speichern($falsch + ['an' => '1', 'kz' => Benennung::KUERZEL, 'abk' => '']); } catch (InvalidArgumentException $e) { $fehler = $e->getMessage(); }
    check($fehler !== '', 'abgelehnt: ' . json_encode($falsch, JSON_UNESCAPED_UNICODE));
}
Benennung::speichern(['kz' => Benennung::KUERZEL, 'muster' => '{betreff}', 'abk' => '']);
check(Dokumente::titel($d) === 'Facharztbrief Kardiologische Praxis Dr. Muster 05.12.2026', 'ausgeschaltet: ' . Dokumente::titel($d));
Benennung::speichern(['an' => '1', 'vorgabe' => '1', 'abk' => '']);
check(Benennung::laden()['muster'] === Benennung::MUSTER && Benennung::laden()['kuerzel'] === Benennung::KUERZEL, 'Vorgabe wiederhergestellt');
check(Dokumente::dateiname($d) === '2026-12-05_Facharztbrief_Kardiologische-Praxis-Dr-Muster_Musterfrau.pdf', 'Dateiname: ' . Dokumente::dateiname($d));
check($d['p_stand'] === 'hand' && $d['p_geb'] === '1955-08-12' && $d['p_nummer'] === '815', 'Patient von Hand');
check(str_contains(wirft(fn() => Dokumente::patientSpeichern($idFoto, ['nachname' => 'X', 'geburtsdatum' => '31.02.2020'], 'a'), 'Datum'), 'TT.MM.JJJJ'), 'falsches Geburtsdatum');
check(Dokumente::angaben(['art' => 'gibtesnicht', 'dringend' => 'ja', 'dringend_grund' => str_repeat('x', 400)])['art'] === 'sonstiges', 'unbekannte Art wird Sonstiges');

// --- KI: Anbieter kommen aus der Basis; externer Dienst nur mit Zustimmung im Modul ---
check(!Ki::an() && !is_file(Ki::marke()), 'KI ist anfangs aus');
check(count($k->kiAnbieter()) === 3 && $k->kiAnbieterMit('a1b2c3d4')['name'] === 'KI-Server' && $k->kiAnbieterMit('ffffffff') === null, 'Anbieter der Basis');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => 'ffffffff']), 'unbekannt'), 'eingerichteten'), 'unbekannter Anbieter');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => '0a0a0a0a']), 'ohne Zustimmung'), 'zustimmen'), 'externer Dienst nur mit Zustimmung');
check(!Ki::an(), 'ohne Zustimmung bleibt die KI aus');
Ki::speichern($k, ['anbieter' => '0a0a0a0a', 'datenschutz' => '1']);
$e = Ki::laden();
check(Ki::an() && is_file(Ki::marke()) && $e['zugestimmt']['von'] === 'anna' && $e['zugestimmt']['anbieter'] === '0a0a0a0a' && $e['zugestimmt']['anbieter_name'] === 'OpenAI', 'Zustimmung mit Name und Anbieter vermerkt');
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => '0b0b0b0b']), 'anderer Anbieter'), 'zustimmen'), 'anderer externer Anbieter = neue Zustimmung');
Ki::speichern($k, ['anbieter' => '0b0b0b0b', 'datenschutz' => '1']);
check(!Ki::an() && str_contains(Ki::zustand()['grund'], 'noch nicht bestätigt (Einrichtung → Verbindungen → KI)') && !is_file(Ki::marke()), 'in der Basis nicht bestätigter Anbieter bleibt aus');
wirft(fn() => Ki::speichern($k, ['anbieter' => 'a1b2c3d4', 'modell' => 'böses modell']), 'Modellname');
Ki::speichern($k, ['anbieter' => '0a0a0a0a', 'datenschutz' => '1']);

// Auftrag an die Basis: Anweisung, Text und Wunsch „JSON“; die Antwort wird geprüft
$anfragen = [];
$antwort = ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt, Innere Medizin', 'kurz' => 'Beispielstadt', 'datum' => '2026-12-08', 'betreff' => 'Entlassbrief', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.04.1970'],
    'zusammenfassung' => "Stationär 01.–08.12.2026.\nNeu: Kolonkarzinom, OP geplant.\nBitte Blutbildkontrolle.", 'dringend' => true, 'dringend_grund' => 'Neue Krebsdiagnose'];
PraxisherzModul::$kiNachbau = function (array $auftrag, ?string $ton) use (&$anfragen, &$antwort): string {
    $anfragen[] = $auftrag;
    return "```json\n" . json_encode($antwort) . "\n```";
};
Dokumente::setzen($idKlinik, ['status' => 'lesen']);
check(Ki::lauf($k) === [1, 0, false], 'ein Dokument erfasst');
check($anfragen[0]['anbieter'] === '0a0a0a0a' && $anfragen[0]['art'] === 'text' && $anfragen[0]['json'] === true && $anfragen[0]['modell'] === '', 'Auftrag an den gewählten Anbieter');
check(str_contains($anfragen[0]['text'], 'Kolonkarzinom') && str_contains($anfragen[0]['anweisung'], 'dringend'), 'Text und Anweisung');
$d = Dokumente::eins($idKlinik);
check($d['status'] === 'offen' && $d['art'] === 'krankenhaus' && $d['datum'] === '2026-12-08' && (int)$d['dringend'] === 1 && $d['dringend_grund'] === 'Neue Krebsdiagnose' && $d['ki_stand'] === 'ok', 'Angaben der KI übernommen');
check($d['p_nachname'] === 'Mustermann' && $d['p_geb'] === '1970-04-01' && $d['p_stand'] === 'ki', 'Patient von der KI (T2med ist aus: keine Suche)');
check($fhir->suchen === [], 'ohne eingeschaltetes T2med keine Suche');
check($d['kurz'] === 'Beispielstadt' && Dokumente::titel($d) === 'KH Beispielstadt: Entlassbrief', 'Titel: ' . Dokumente::titel($d));
// Eigene Anweisung an die KI: gespeichert, benutzt, Vorgabe wiederherstellbar; ohne Feldnamen abgelehnt
$eigen = str_replace('höchstens 12 Wörter', 'höchstens 6 Wörter', Ki::PROMPT);
Ki::speichern($k, ['anbieter' => Ki::laden()['anbieter'], 'prompt' => $eigen]);
check(Ki::laden()['prompt'] === trim($eigen) && str_contains(Ki::prompt(Ki::laden()), 'höchstens 6 Wörter') && str_contains(Ki::prompt(Ki::laden()), Ki::FEST), 'eigene Anweisung gilt');
$fehler = '';
try { Ki::speichern($k, ['anbieter' => Ki::laden()['anbieter'], 'prompt' => 'Fasse zusammen.']); } catch (InvalidArgumentException $e) { $fehler = $e->getMessage(); }
check(str_contains($fehler, 'Feldnamen') && Ki::laden()['prompt'] === trim($eigen), 'Anweisung ohne Feldnamen abgelehnt');
Ki::speichern($k, ['anbieter' => Ki::laden()['anbieter'], 'prompt' => $eigen, 'prompt_vorgabe' => '1']);
check(Ki::laden()['prompt'] === '' && str_starts_with(Ki::prompt(Ki::laden()), Ki::PROMPT), 'Vorgabe wiederhergestellt');
Ki::speichern($k, ['anbieter' => Ki::laden()['anbieter'], 'prompt' => Ki::PROMPT]);
check(Ki::laden()['prompt'] === '', 'unveränderte Vorgabe wird nicht als eigene gespeichert');
// Der von Hand eingetragene Patient bleibt beim erneuten Lesen
Dokumente::setzen($idFoto, ['status' => 'lesen']);
Ki::lauf($k);
$d = Dokumente::eins($idFoto);
check($d['p_nachname'] === 'Musterfrau' && $d['p_stand'] === 'hand' && $d['art'] === 'krankenhaus', 'Patient von Hand bleibt');
Dokumente::angabenSpeichern($idFoto, ['art' => 'facharzt', 'absender' => 'Kardiologische Praxis Dr. Muster', 'datum' => '05.12.2026', 'zusammenfassung' => 'Echo normal.'], 'Anna Muster');
// Unlesbare Antwort: drei Versuche mit Pause, dann ohne Erfassung in den Posteingang
PraxisherzModul::$kiNachbau = fn() => 'Das kann ich nicht.';
Dokumente::setzen($idFax, ['status' => 'lesen']);
check(Ki::lauf($k) === [0, 1, false] && Dokumente::eins($idFax)['status'] === 'lesen', 'Fehlversuch: bleibt in der Warteschlange');
check(Ki::lauf($k) === [0, 0, false], 'Pause zwischen den Versuchen');
check(Ki::lauf($k, time() + 400) === [0, 1, false] && Ki::lauf($k, time() + 800) === [0, 1, false], 'zweiter und dritter Versuch');
$d = Dokumente::eins($idFax);
check($d['status'] === 'offen' && $d['ki_stand'] === 'fehler' && (int)$d['ki_versuche'] === 3 && str_contains($d['ki_fehler'], 'nicht lesbar'), 'nach drei Versuchen ohne Erfassung im Posteingang');
PraxisherzModul::$kiNachbau = fn() => throw new RuntimeException('Die KI hat nicht geantwortet (HTTP 401): Incorrect API key');
check(str_contains(wirft(fn() => Ki::erfassen($k, $idFax), 'HTTP 401'), 'HTTP 401'), 'Fehler des Dienstes wird gemeldet');
// Die Basis ist beschäftigt (ein anderes Modul hat Vorrang): der Lauf endet, das zählt nicht als Versuch
Dokumente::setzen($idFax, ['status' => 'lesen', 'ki_versuche' => 0]);
PraxisherzModul::$kiNachbau = fn() => throw new RuntimeException('Die KI ist gerade beschäftigt oder antwortet nicht; bitte später erneut versuchen.');
check(Ki::lauf($k) === [0, 0, true] && (int)Dokumente::eins($idFax)['ki_versuche'] === 0 && Dokumente::eins($idFax)['status'] === 'lesen', 'KI beschäftigt: Dokument wartet weiter');

// Eigener Server im Praxisnetz: ohne Zustimmung, eigenes Modell und Zusatz der Praxis
Ki::speichern($k, ['anbieter' => 'a1b2c3d4', 'modell' => 'qwen2.5:14b', 'zusatz' => 'Befunde des Labors Beispielstadt sind nie dringend.']);
$e = Ki::laden();
check(Ki::an() && $e['zugestimmt'] === null && !str_contains(Speicher::wert('ki'), 'http'), 'eigener Server ohne Zustimmung; das Modul kennt keine Adresse');
$anfragen = [];
$antwort = ['art' => 'pflegeheim', 'absender' => 'Seniorenheim Am Beispielpark', 'datum' => '10.12.2026', 'betreff' => 'Bitte um Rückruf', 'patient' => ['vorname' => 'Berta', 'nachname' => 'Beispiel', 'geburtsdatum' => '1938-03-03'],
    'zusammenfassung' => 'Bewohnerin verwirrt, trinkt kaum. Bitte um Hausbesuch heute.', 'dringend' => true, 'dringend_grund' => 'Eilige Anfrage aus dem Pflegeheim'];
PraxisherzModul::$kiNachbau = function (array $auftrag, ?string $ton) use (&$anfragen, &$antwort): string { $anfragen[] = $auftrag; return (string)json_encode($antwort); };
check(Ki::lauf($k) === [1, 0, false], 'Fax erfasst');
check(count($anfragen) === 1 && $anfragen[0]['anbieter'] === 'a1b2c3d4' && $anfragen[0]['modell'] === 'qwen2.5:14b', 'eigenes Modell für diese Aufgabe');
check(str_contains($anfragen[0]['anweisung'], 'Labors Beispielstadt') && str_contains($anfragen[0]['text'], 'Eingegangen als: Fax'), 'Zusatz der Praxis und Quelle');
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
Ki::lauf($k);
$d = Dokumente::eins($idWerbung);
check($d['status'] === 'offen' && $d['art'] === 'werbung' && $d['p_stand'] === '' && $d['dringend_grund'] === '', 'Werbung ohne Patient, nicht dringend');

// --- T2med: Suche nur eingeschaltet und angemeldet; eindeutig, mehrdeutig, unbekannt ---
check(str_contains(wirft(fn() => Akte::zuordnen($k, $idKlinik), 'aus'), 'nicht freigeschaltet'), 'T2med aus');
zugang(true);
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

// --- Patientennummer aus dem Patientenverzeichnis der Basis (nur lesend über PraxisherzPatienten) ---
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
Praxisherz\Core\Verzeichnis::$ordner = "$dir/patienten";
Praxisherz\Core\Verzeichnis::$nurLesen = false;          // der Test schreibt wie die Basis
Praxisherz\Core\Verzeichnis::zuruecksetzen();
foreach ([['Beispiel', 'Lena', '2001-05-05', '501'], ['Beispiel', 'Lara', '2001-05-05', '502'], ['Probe', 'Erika', '1960-01-01', '601'], ['Probe', 'Erika', '1960-01-01', '602'], ['von Muster', 'Jonas', '1990-03-03', '701']] as [$n, $v, $g, $nr]) {
    Praxisherz\Core\Verzeichnis::speichern(0, ['vorname' => $v, 'nachname' => $n, 'geburt' => date('d.m.Y', strtotime($g)), 'nummer' => $nr], 'patient');
}
PraxisherzPatienten::$ordner = "$dir/patienten";
check(PraxisherzDokumente\Telefonbuch::nummer('Beispiel', 'Lena', '2001-05-05') === '501' && PraxisherzDokumente\Telefonbuch::nummer('Beispiel', 'Lara Marie', '2001-05-05') === '502', 'Zwillinge über den Vornamen getrennt');
check(PraxisherzDokumente\Telefonbuch::nummer('Probe', 'Erika', '1960-01-01') === '' && PraxisherzDokumente\Telefonbuch::nummer('Beispiel', '', '2001-05-05') === '' && PraxisherzDokumente\Telefonbuch::nummer('Beispiel', 'Lena', '2001-05-06') === '', 'mehrdeutig, ohne Vorname oder anderes Datum: keine Nummer');
check(PraxisherzDokumente\Telefonbuch::nummer('Muster', 'Jonas', '1990-03-03') === '701' && PraxisherzDokumente\Telefonbuch::nummer('VON MUSTER', 'jonas', '1990-03-03') === '701', 'Namensvorsatz und Schreibweise');
$idTb = Dokumente::anlegen('upload', dk_text_pdf([['Befundbericht Telefonbuch-Probe 2026']]), 'tb.pdf');
Dokumente::patientSpeichern($idTb, ['nachname' => 'Beispiel', 'vorname' => 'Lena', 'geburtsdatum' => '05.05.2001'], 'Anna Muster');
check(Dokumente::eins($idTb)['p_nummer'] === '501' && Dokumente::eins($idTb)['p_stand'] === 'hand', 'von Hand eingetragen: Nummer aus dem Telefonbuch ergänzt');
Dokumente::patientSpeichern($idTb, ['nachname' => 'Probe', 'vorname' => 'Erika', 'geburtsdatum' => '01.01.1960'], 'Anna Muster');
check(Dokumente::eins($idTb)['p_nummer'] === '', 'mehrdeutig: keine Nummer');
Dokumente::setzen($idTb, ['p_stand' => 'ki', 'p_nachname' => 'Beispiel', 'p_vorname' => 'Lara', 'p_geb' => '2001-05-05', 'p_nummer' => '']);
$fhir->treffer = [];
check(Akte::zuordnen($k, $idTb) === 'unbekannt' && Dokumente::eins($idTb)['p_nummer'] === '502', 'Suche ergänzt die Nummer vor T2med');
// Von Hand mit neuer Patientennummer: gleich ans Verzeichnis gemeldet; bekannte Nummer oder Wahl aus dem Verzeichnis nicht
mkdir("$dir/pmeld"); PraxisherzPatienten::$meldungen = "$dir/pmeld";
$pm = static fn(): array => array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/pmeld/*.json") ?: []);
Dokumente::patientSpeichern($idTb, ['nachname' => 'Beispiel', 'vorname' => 'Lena', 'geburtsdatum' => '05.05.2001', 'nummer' => '501'], 'Anna Muster');
Dokumente::patientSpeichern($idTb, ['nachname' => 'Neuling', 'vorname' => 'Nora', 'geburtsdatum' => '06.05.1982', 'nummer' => '7101', 'quelle' => 'telefonbuch'], 'Anna Muster');
check($pm() === [], 'nichts Neues: keine Meldung');
Dokumente::patientSpeichern($idTb, ['nachname' => 'Neuling', 'vorname' => 'Nora', 'geburtsdatum' => '06.05.1982', 'nummer' => '7101'], 'Anna Muster');
check(count($pm()) === 1 && $pm()[0]['patient']['nummer'] === '7101' && $pm()[0]['hand'] === true && $pm()[0]['wer'] === 'Anna Muster', 'neuer Patient gemeldet: ' . json_encode($pm()));
PraxisherzPatienten::$meldungen = null;
PraxisherzPatienten::$ordner = "$dir/kein-verzeichnis";
Dokumente::setzen($idTb, ['status' => 'papierkorb']);
Dokumente::loeschen($idTb);
$fhir->treffer = [$max];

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
check((int)$d['dok_ok'] === 1 && (int)$d['eintrag_ok'] === 0 && $d['status'] === 'offen' && str_contains($d['fehler'], 'HTTP 500') && count($fhir->dokumente) === 1 && (int)$d['dok_bestaetigt'] > 0, 'Dokument liegt und ist bestätigt, Eintrag offen');
wirft(fn() => Verarbeitung::drehen($idKlinik, 1, 90, 'Anna Muster'), 'nach der Ablage bleiben die Seiten');
$fhir->fehlerEintrag = '';
Akte::ablegen($k, $idKlinik, true, 'Anna Muster');
$d = Dokumente::eins($idKlinik);
check(count($fhir->dokumente) === 1 && count($fhir->eintraege) === 1 && $d['status'] === 'erledigt' && (int)$d['abgelegt'] > 0 && $d['fehler'] === '', 'zweiter Versuch schickt nur noch den Eintrag');
check($fhir->dokumente[0][1] === 'tok-erfunden' && $fhir->dokumente[0][3] === Dokumente::titel($d) && $fhir->kontexte[0]['pid'] === 'p-4711' && $fhir->kontexte[0]['nummer'] === '4711', 'Kontext für den gefundenen Patienten');
check($fhir->eintraege[0][1] === 'n' && str_contains($fhir->eintraege[0][2], 'KH Beispielstadt') && str_contains($fhir->eintraege[0][2], 'Kolonkarzinom'), 'Eintrag mit Titel und Zusammenfassung');
Dokumente::patientSpeichern($idFoto, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970'], 'Anna Muster');
Akte::zuordnen($k, $idFoto);
check(str_contains(wirft(fn() => Akte::ablegen($k, $idFoto, true, 'Anna Muster'), 'Patient passt nicht zum Text'), '„Patient stimmt“ anklicken'), 'Patient steht nicht im Text: Ablage nur mit Bestätigung');
// Einmal „Patient stimmt“ gilt überall für dieses Dokument, bis der Patient geändert wird
$dp = Dokumente::eins($idFoto);
check(str_contains(wirft(fn() => Akte::bestaetigen($idFoto, 'Anna Muster', 'jemand|anders'), 'fremde Marke'), 'inzwischen geändert') && Akte::zweifel(Dokumente::eins($idFoto)) !== '', 'Klick auf einen veralteten Patienten gilt nicht');
Akte::bestaetigen($idFoto, 'Anna Muster', Akte::patientMarke($dp));
check(Akte::zweifel(Dokumente::eins($idFoto)) === '' && Akte::antwortHindernis($k, Dokumente::eins($idFoto)) === '', 'bestätigt: keine Warnung, auch nicht für die Antwort');
check(Akte::zweifel(['p_nachname' => 'Anders', 'p_pid' => 'p-1'] + Dokumente::eins($idFoto)) !== '', 'anderer Patient: neu prüfen');
Dokumente::setzen($idFoto, ['p_bestaetigt' => '']);
// Knopf der Karte: suchen und bestätigen in einem; KI unsicher ohne T2med: wie von Hand eingetragen
Dokumente::setzen($idFoto, ['p_stand' => 'ki', 'p_pid' => '', 'p_nummer' => '']);
check(Akte::stimmt($k, $idFoto, 'Anna Muster', Akte::patientMarke(Dokumente::eins($idFoto))) === 'gefunden' && Akte::zweifel(Dokumente::eins($idFoto)) === '', '„Patient stimmt“ sucht und bestätigt');
$kernVor = Dokumente::eins($idFoto)['kern'];
Dokumente::setzen($idFoto, ['p_stand' => 'ki', 'p_bestaetigt' => '', 'kern' => json_encode(['sicher' => ['patient' => 'niedrig']])]);
check(in_array('patient', Dokumente::unsicher(Dokumente::eins($idFoto)), true), 'KI unsicher');
Akte::bestaetigen($idFoto, 'Anna Muster');
check(Dokumente::unsicher(Dokumente::eins($idFoto)) === [] && Dokumente::eins($idFoto)['p_stand'] === 'hand', 'von Hand bestätigt: nicht mehr unsicher');
Dokumente::setzen($idFoto, ['kern' => $kernVor, 'p_bestaetigt' => '']);
Akte::zuordnen($k, $idFoto);
Akte::ablegen($k, $idFoto, true, 'Anna Muster', null, true);
check(str_contains(implode('|', array_column(Dokumente::verlauf($idFoto), 'text')), 'trotz Hinweis bestätigt'), 'Bestätigung steht im Verlauf');
check(str_contains($fhir->eintraege[1][2], 'Vidiert: Dr. med. Erika Beispiel') && str_contains($fhir->eintraege[1][2], 'Kein Handlungsbedarf'), 'Vermerk der Ärztin steht im Eintrag');
Akte::ablegen($k, $idScan, false, 'Anna Muster');
check(count($fhir->eintraege) === 2 && count($fhir->dokumente) === 3, 'ohne Haken kein Eintrag');
unlink("$dir/zugang/dokumente.json");
check(str_contains(wirft(fn() => Akte::ablegen($k, $idFax, false, 'Anna Muster'), 'abgemeldet'), 'nicht bei T2med angemeldet'), 'ohne Anmeldung keine Ablage');

// --- GDT-Weg: Ablage nur an den PC dieses Browsers, nie an irgendeinen ---
mkdir("$dir/gdt-erg", 0770);
$vb = json_decode((string)file_get_contents("$dir/verbindungen/dokumente.json"), true);
$vb['t2med_zugang'] = ['weg' => 'gdt', 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/gdt-erg"];
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($vb));
$gdtModul = fn(?array $platz) => new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin']
    + ($platz !== null ? ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode($platz))] : []), "$dir/verbindungen", "$dir/schluessel");
$faxVorher = Dokumente::eins($idFax);
Dokumente::setzen($idFax, ['p_stand' => 'gefunden', 'p_pid' => 'gdt', 'p_nummer' => '4711', 'p_nachname' => 'Beispiel', 'p_vorname' => 'Jonas', 'p_geb' => '1950-03-02']);
check(Akte::gdt($gdtModul(null)), 'GDT-Weg gewählt');
check(str_contains(wirft(fn() => Akte::ablegen($gdtModul(null), $idFax, false, 'Anna Muster', null, true), 'ohne Arbeitsplatz'), 'Mein Arbeitsplatz'), 'ohne bekannten PC keine Ablage');
check(str_contains(wirft(fn() => Akte::ablegen($gdtModul(['id' => str_repeat('ab', 8), 'name' => 'Empfang', 'online' => false]), $idFax, false, 'Anna Muster', null, true), 'Agent aus'), 'meldet sich nicht'), 'Agent nicht verbunden: keine Ablage');
check(Dokumente::eins($idFax)['status'] === 'offen' && glob("$dir/gdt-erg/gdt-*.json") === [], 'Dokument bleibt offen, nichts unterwegs');
// Agent und Basis nachgestellt: Datei abholen und melden, was am PC daraus wurde
$agent = static function (string $stand, string $text = '') use ($dir): void {
    foreach (glob("$dir/gdt-erg/gdt-*.json") as $f) { unlink($f); file_put_contents("$dir/gdt-erg/quittung-" . substr(basename($f), 4, 16) . '.json', json_encode(['format' => 1, 'stand' => $stand, 'text' => $text, 'zeit' => time()])); }
    foreach (glob("$dir/gdt-erg/quittung-*.json") as $f) file_put_contents($f, json_encode(['format' => 1, 'stand' => $stand, 'text' => $text, 'zeit' => time()]));
};
$empfang = $gdtModul(['id' => str_repeat('ab', 8), 'name' => 'Empfang', 'online' => true]);
check(Akte::ablegen($empfang, $idFax, false, 'Anna Muster', null, true) === 'unterwegs', 'per GDT erst unterwegs');
$erg = glob("$dir/gdt-erg/gdt-*.json");
$j = json_decode((string)file_get_contents($erg[0] ?? ''), true);
$fd = Dokumente::eins($idFax);
check(count($erg) === 1 && $j['platz'] === str_repeat('ab', 8) && $j['patient']['nummer'] === '4711' && $j['pdf'] !== '', 'Auftrag an genau diesen PC');
check($j['titel'] === mb_substr(Dokumente::titel($fd), 0, \PraxisherzGdt::TITEL_MAX) && $j['text'] === Dokumente::titel($fd), 'Titel auch als Befundzeile (ohne Eintrag)');
check($fd['status'] === 'offen' && !(int)$fd['abgelegt'] && $j['quittung'] === true && str_contains(implode('|', array_column(Dokumente::verlauf($idFax), 'text')), 'an den PC „Empfang“'), 'noch nicht erledigt; Verlauf nennt den PC');
// Nie „erledigt“, bevor es am PC geschrieben ist (Wunsch des Nutzers 16.12.2026)
$fdStand = static fn(): string => Dokumente::eins($idFax)['status'] . '|' . ((int)Dokumente::eins($idFax)['abgelegt'] > 0 ? 'Akte' : '') . '|' . (int)Dokumente::eins($idFax)['dok_ok'];
$nochmals = static function () use ($idFax, $empfang): void { Dokumente::setzen($idFax, ['status' => 'offen', 'dok_ok' => 0, 'abgelegt' => 0, 'fehler' => '', 'akte_unklar' => '']); Akte::ablegen($empfang, $idFax, false, 'Anna Muster', null, true); };
check(str_contains(wirft(fn() => Akte::ablegen($empfang, $idFax, false, 'Anna Muster', null, true), 'zweiter Klick'), 'geht gerade an T2med') && count(glob("$dir/gdt-erg/gdt-*.json")) === 1, 'nie doppelt, solange es unterwegs ist');
$zeile = array_values(array_filter(Dokumente::liste('offen'), static fn($x) => (int)$x['id'] === $idFax))[0];
check((int)$zeile['unterwegs'] === 1 && (int)(array_slice(Dokumente::liste('offen'), -1)[0]['id']) === $idFax, 'steht ganz unten: geht gerade an T2med');
check(Uebergabe::abgleichen($empfang) === [0, 0] && $fdStand() === 'offen||1', 'liegt noch: bleibt offen');
$agent('unterwegs'); check(Uebergabe::abgleichen($empfang) === [0, 0] && $fdStand() === 'offen||1', 'abgeholt, noch keine Rückmeldung: bleibt offen');
$agent('wartet'); Uebergabe::abgleichen($empfang, time() + 5000);
check($fdStand() === 'offen||1' && str_contains(Uebergabe::hinweis(Dokumente::eins($idFax)), 'das vorige Dokument noch nicht übernommen'), 'T2med ist noch mit dem vorigen beschäftigt: bleibt offen und sagt es');
$agent('ok'); check(Uebergabe::abgleichen($empfang) === [1, 0] && $fdStand() === 'erledigt|Akte|1' && !glob("$dir/gdt-erg/*"), 'am PC geschrieben: jetzt erledigt');
check(Uebergabe::abgleichen($empfang) === [0, 0] && Dokumente::eins($idFax)['abgelegt_von'] === 'Anna Muster', 'genau einmal');
$nochmals(); $agent('fehler', 'PDF nicht geschrieben');
check(Uebergabe::abgleichen($empfang) === [0, 1] && $fdStand() === 'offen||0' && str_contains(Dokumente::eins($idFax)['fehler'], 'PDF nicht geschrieben') && Akte::unklar(Dokumente::eins($idFax)) === null, 'Fehler am PC: wieder offen mit Grund');
check((int)Dokumente::liste('offen')[0]['dringend'] === 1 || (int)Dokumente::liste('offen')[0]['id'] === $idFax, 'steht oben');
Dokumente::setzen($idFax, ['wieder' => date('Y-m-d', time() + 20 * 86400)]);
check(in_array($idFax, array_map('intval', array_column(Dokumente::liste('offen'), 'id')), true) && !in_array($idFax, array_map('intval', array_column(Dokumente::liste('spaeter'), 'id')), true)
    && in_array('1 Dokument nicht in T2med angekommen', array_column(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => false], 'anna', '/dokumente'), 'titel'), true), 'auch vor der Wiedervorlage sichtbar und gemeldet');
Dokumente::setzen($idFax, ['wieder' => '']);
$nochmals(); Dokumente::erledigen($idFax, 'Anna Muster'); $agent('fehler', 'x'); Uebergabe::abgleichen($empfang);
check($fdStand() === 'vidiert||0', 'von Hand erledigt und gescheitert: wieder offen');
$nochmals(); Uebergabe::abgleichen($empfang, time() + 500); check($fdStand() === 'offen||1', 'PC startet gerade neu: abwarten');
check(Uebergabe::abgleichen($empfang, time() + 700) === [0, 1] && $fdStand() === 'offen||0' && !glob("$dir/gdt-erg/*") && str_contains(Dokumente::eins($idFax)['fehler'], '„Empfang“ hat sich nicht gemeldet'), 'PC meldet sich nicht: zurückgezogen, wieder offen');
$nochmals(); $agent('unterwegs'); Uebergabe::abgleichen($empfang, time() + 700);
check($fdStand() === 'offen||0' && Akte::unklar(Dokumente::eins($idFax))['teil'] === 'dok_ok' && str_contains(wirft(fn() => Akte::ablegen($empfang, $idFax, false, 'Anna Muster', null, true), 'unklar'), 'zuerst in T2med nachsehen'), 'keine Rückmeldung: erst nachsehen lassen');
check(Akte::steht($idFax, 'Anna Muster') && $fdStand() === 'erledigt|Akte|1', '„Steht schon in der Akte“');
// Dokument und Eintrag gehen in einer Datei: beides ungeklärt, eine Antwort genügt
Dokumente::setzen($idFax, ['status' => 'offen', 'dok_ok' => 0, 'eintrag_ok' => 0, 'abgelegt' => 0]); Akte::ablegen($empfang, $idFax, true, 'Anna Muster', null, true);
foreach (glob("$dir/gdt-erg/*") as $f) unlink($f);
Uebergabe::abgleichen($empfang, time() + 700);
check(Akte::unklar(Dokumente::eins($idFax))['teil'] === 'alles' && Akte::steht($idFax, 'Anna Muster') && (int)Dokumente::eins($idFax)['eintrag_ok'] === 1, 'beides in einer Datei');
Dokumente::setzen($idFax, ['eintrag_ok' => 0]); $nochmals(); $agent('ok'); Uebergabe::abgleichen($empfang);
$fd = Dokumente::eins($idFax);
// Kam der Auftrag in T2med nicht an: fertiges Dokument noch einmal schicken (nur erledigt + in der Akte + GDT, an den PC dieses Browsers)
check(Akte::nochmalMoeglich($empfang, $fd) && !Akte::nochmalMoeglich($empfang, ['status' => 'offen'] + $fd) && !Akte::nochmalMoeglich($empfang, ['p_nummer' => ''] + $fd), 'erneut schicken: nur fertige Dokumente mit Patientennummer');
check(str_contains(wirft(fn() => Akte::nochmal($gdtModul(null), $idFax, 'Anna Muster'), 'erneut ohne PC'), 'Mein Arbeitsplatz') && glob("$dir/gdt-erg/gdt-*.json") === [], 'erneut schicken: ohne bekannten PC nichts');
Akte::nochmal($empfang, $idFax, 'Carla Muster');
$erg = glob("$dir/gdt-erg/gdt-*.json");
$j = json_decode((string)file_get_contents($erg[0] ?? ''), true);
check(count($erg) === 1 && $j['platz'] === str_repeat('ab', 8) && $j['patient']['nummer'] === '4711' && $j['pdf'] !== '' && $j['text'] === Dokumente::titel($fd), 'erneut schicken: derselbe Auftrag noch einmal');
check(Dokumente::eins($idFax)['status'] === 'erledigt' && str_contains(implode('|', array_column(Dokumente::verlauf($idFax), 'text')), 'Erneut per GDT an T2med geschickt, an den PC „Empfang“'), 'erneut schicken: bleibt erledigt, Verlauf nennt es');
$agent('ok'); Uebergabe::abgleichen($empfang);
$knoepfe = new ReflectionMethod(\PraxisherzDokumente\Ansicht::class, 'aktionen');
\PraxisherzDokumente\Ansicht::$r = ["eingang" => true, "vidieren" => false, "fax" => false, "admin" => false];
$zeile = $knoepfe->invoke(null, Dokumente::eins($idFax), [], $empfang);
check(str_contains($zeile, 'name="aktion" value="akte-nochmal"') && str_contains($zeile, 'data-frage="Wirklich neu schicken?"'), 'erneut schicken: Zeile im Menü „Mehr“ mit Rückfrage');
check(!str_contains($knoepfe->invoke(null, ['p_nummer' => ''] + Dokumente::eins($idFax), [], $empfang), 'akte-nochmal'), 'erneut schicken: ohne Patientennummer keine Zeile');
Akte::nochmal($empfang, $idFax, 'Carla Muster'); $agent('fehler', 'x'); Uebergabe::abgleichen($empfang);
check($fdStand() === 'vidiert||0', 'erneut geschickt und gescheitert: wieder offen');
// Device Flow und GDT zusammen: Lehnt T2med den Device Flow ab, geht es per GDT weiter (mit Grund im Verlauf); bei ungeklärtem Ausgang nicht
@mkdir("$dir/zugang-beide");
$beide = json_decode((string)file_get_contents("$dir/verbindungen/dokumente.json"), true);
$beide['t2med_geraet'] = ['datei' => "$dir/zugang-beide/dokumente.json", 'lanr' => '123456789'];
$beide['t2med_zugang'] = ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => true, 'ordner' => "$dir/gdt-erg"];
file_put_contents("$dir/zugang-beide/dokumente.json", json_encode(['token' => 'tok-beide', 'bis' => time() + 3000]));
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($beide));
foreach ([[new RuntimeException('T2med lehnt den Zugriff ab.', 403), 'erledigt', 1], [new PraxisherzUnklar(PraxisherzUnklar::MELDUNG, 504), 'offen', 0]] as [$fehlerArt, $sollStatus, $sollDateien]) {
    foreach (glob("$dir/gdt-erg/gdt-*.json") as $f) unlink($f);
    Dokumente::setzen($idFax, ['status' => 'offen', 'dok_ok' => 0, 'eintrag_ok' => 0, 'abgelegt' => 0, 'fehler' => '', 'p_stand' => 'gefunden', 'p_pid' => 'p-4711', 'p_nummer' => '4711']);
    $GLOBALS['dk_test_fhir'] = new class($fehlerArt) extends PraxisherzDokumente\Fhir {
        public function __construct(private Throwable $f) { parent::__construct(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']); }
        public function kontextOhneAkte(array $z, array $p): array { return ['kontext' => 'ctx-df', 'patient' => []]; }
        public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { throw $this->f; }
    };
    $m = $gdtModul(['id' => str_repeat('ab', 8), 'name' => 'Empfang', 'online' => true]);
    try { Akte::ablegen($m, $idFax, true, 'Anna Muster', null, true); } catch (RuntimeException) {}
    $dateien = count(glob("$dir/gdt-erg/gdt-*.json"));
    $agent('ok'); Uebergabe::abgleichen($m);
    check(Dokumente::eins($idFax)['status'] === $sollStatus && $dateien === $sollDateien, 'Kette bei ' . get_class($fehlerArt) . ': ' . Dokumente::eins($idFax)['status'] . ' ' . Dokumente::eins($idFax)['fehler']);
}
check(str_contains(implode('|', array_column(Dokumente::verlauf($idFax), 'text')), 'weil T2med den Zugang über den Device Flow abgelehnt hat'), 'Verlauf nennt den Grund');
// Ungeklärt: ohne „In T2med nachgesehen?“ geht nichts mehr hinaus, auch nicht per GDT; die Bestätigung gilt nur für genau diesen Versuch
$GLOBALS['dk_test_fhir'] = $fhir;
$frage = static fn() => Akte::unklar(Dokumente::eins($idFax));
$stand = $frage();
check($stand !== null && $stand['teil'] === 'dok_ok' && $stand['eintrag'] && !$stand['frisch'], 'ungeklärter Teil gemerkt');
[$vorD, $vorE] = [count($fhir->dokumente), count($fhir->eintraege)];
foreach ([0, $stand['zeit'] - 5] as $falsch) check(str_contains(wirft(fn() => Akte::ablegen($m, $idFax, true, 'Anna Muster', null, true, $falsch), 'ohne Nachsehen'), 'zuerst in T2med nachsehen'), 'erst nachsehen');
check(count($fhir->dokumente) === $vorD && glob("$dir/gdt-erg/gdt-*.json") === [], 'nichts doppelt');
// „Steht schon in der Akte“: nur der Eintrag fehlt noch und geht danach allein hinaus
check(Akte::steht($idFax, 'Anna Muster') === false && $frage() === null && (int)Dokumente::eins($idFax)['dok_ok'] === 1 && Dokumente::eins($idFax)['status'] === 'offen', 'Dokument steht, Eintrag fehlt');
wirft(fn() => Akte::steht($idFax, 'Anna Muster'), 'schon entschieden');
Akte::ablegen($m, $idFax, true, 'Anna Muster', null, true);
check(count($fhir->dokumente) === $vorD && count($fhir->eintraege) === $vorE + 1 && Dokumente::eins($idFax)['status'] === 'erledigt' && Dokumente::eins($idFax)['akte_unklar'] === '', 'nur der Eintrag, dann erledigt');
// Nachgesehen, steht nicht dort: noch einmal
Dokumente::setzen($idFax, ['status' => 'offen', 'dok_ok' => 0, 'eintrag_ok' => 0, 'abgelegt' => 0, 'fehler' => 'x', 'akte_unklar' => 'dok_ok|' . (time() - 60) . '|1']);
Akte::ablegen($m, $idFax, true, 'Anna Muster', null, true, $frage()['zeit']);
check(count($fhir->dokumente) === $vorD + 1 && Dokumente::eins($idFax)['status'] === 'erledigt', 'nach dem Nachsehen erneut abgelegt');
// Eintrag ungeklärt: „steht schon dort“ schließt ab
Dokumente::setzen($idFax, ['status' => 'offen', 'dok_ok' => 1, 'eintrag_ok' => 0, 'abgelegt' => 0, 'fehler' => 'x', 'akte_unklar' => 'eintrag_ok|' . (time() - 60) . '|1']);
check(Akte::steht($idFax, 'Anna Muster') && Dokumente::eins($idFax)['status'] === 'erledigt' && (int)Dokumente::eins($idFax)['abgelegt'] > 0, 'alles in der Akte');
// Zwei Klicks zugleich: der zweite schreibt nicht; ein abgestürzter Versuch vor dem Senden sperrt nicht für immer, einer beim Senden fragt nach
foreach ([['laeuft', 5, 'wird gerade'], ['dok_ok', 5, 'wird gerade'], ['dok_ok', 5000, 'nachsehen']] as [$teil, $alt, $wort]) {
    Dokumente::setzen($idFax, ['status' => 'offen', 'dok_ok' => 0, 'eintrag_ok' => 0, 'abgelegt' => 0, 'fehler' => '', 'akte_unklar' => $teil . '|' . (time() - $alt) . '|1']);
    check(str_contains(wirft(fn() => Akte::ablegen($m, $idFax, true, 'Anna Muster', null, true), "$teil $alt"), $wort), "$teil $alt: $wort");
}
Dokumente::setzen($idFax, ['akte_unklar' => 'laeuft|' . (time() - 5000) . '|1']);
Akte::ablegen($m, $idFax, false, 'Anna Muster', null, true);
check(Dokumente::eins($idFax)['status'] === 'erledigt', 'abgebrochen, bevor etwas gesendet war: geht ohne Rückfrage');
Dokumente::setzen($idFax, ['akte_unklar' => '']);
foreach (glob("$dir/gdt-erg/gdt-*.json") as $f) unlink($f);
$GLOBALS['dk_test_fhir'] = $fhir;
Dokumente::setzen($idFax, array_intersect_key($faxVorher, array_flip(['status', 'abgelegt', 'abgelegt_von', 'erledigt', 'erledigt_von', 'dok_ok', 'eintrag_ok', 'fehler', 'p_stand', 'p_pid', 'p_nummer', 'p_nachname', 'p_vorname', 'p_geb'])));
unset($vb['t2med_zugang']);
file_put_contents("$dir/verbindungen/dokumente.json", json_encode($vb));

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
check(count($h) === 3 && $h[1]['titel'] === '1 Scan nicht lesbar' && $h[0]['stufe'] === 'err' && $h[0]['marke'] === '1 dringend' && $h[0]['zahl'] === 3 && $h[2]['marke'] === '1 überfällig', 'Hinweise: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
foreach ($h as $x) check(!preg_match('/Muster|Beispiel|Heim/u', $x['titel'] . $x['text'] . $x['marke']), 'Hinweise ohne Namen und Inhalte');
check(array_column(Dokumente::hinweise(['eingang' => false, 'vidieren' => true], 'erika', '/dokumente'), 'link') === ['/dokumente/vidieren', '/dokumente/aufgaben'], 'Ärztin: Dringendes, das noch niemand gesehen hat, und die Aufgabe für alle: ' . json_encode(Dokumente::hinweise(['eingang' => false, 'vidieren' => true], 'erika', '/dokumente'), JSON_UNESCAPED_UNICODE));
check(Dokumente::aufgabeErledigt((int)$a[0]['id'], true, 'Anna Muster') === $idFax && count(Dokumente::aufgabenOffen('anna')) === 1, 'Aufgabe erledigt');
// Arbeitsplatz aus dem Modul Aufgaben als Ziel; Zahlen für „Mein Tag“ ohne Text oder Patient
AufgabenModul::$austausch = "$dir/dokumente_tasks";
wirft(fn() => Dokumente::aufgabeNeu($idFax, 'x', 'p:3', '', $anna, $personen), 'Platz ohne Modul Aufgaben');
mkdir("$dir/dokumente_tasks", 0770);
file_put_contents("$dir/dokumente_tasks/plaetze.json", json_encode(['format' => 1, 'plaetze' => [['id' => 3, 'name' => 'Anmeldung'], ['id' => 0, 'name' => 'falsch'], ['id' => 4, 'name' => '']]]));
check(AufgabenModul::plaetze() === [3 => 'Anmeldung'], 'Arbeitsplätze geprüft');
Dokumente::aufgabeNeu($idFax, 'Befund am Empfang ausdrucken', 'p:3', '', $anna, $personen);
wirft(fn() => Dokumente::aufgabeNeu($idFax, 'x', 'p:9', '', $anna, $personen), 'unbekannter Platz');
$pa = array_values(array_filter(Dokumente::aufgabenOffen('erika'), fn($x) => $x['fuer'] === 'p:3'));
check(count($pa) === 1 && $pa[0]['fuer_name'] === 'Anmeldung', 'Aufgabe für einen Arbeitsplatz sehen alle');
AufgabenModul::melden();
$fa = (string)file_get_contents("$dir/dokumente_tasks/fuer-aufgaben.json");
$ziele = array_column(json_decode($fa, true)['eintraege'], 'fuer');
sort($ziele);
check($ziele === ['', 'p:3'] && !preg_match('/Befund|Medikament|Heim|Muster/u', $fa), 'Zahlen für Aufgaben ohne Inhalte: ' . $fa);
Dokumente::aufgabeLoeschen((int)$pa[0]['id']);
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
Speicher::pdo()->exec("UPDATE dokumente SET vidiert_zeit = 1 WHERE status = 'erledigt' AND dringend = 1 AND vidiert_zeit = 0");   // Dringendes bliebe sonst bis „Gesehen“ liegen
check(Dokumente::aufraeumen(time() + 31 * 86400) === 3 && Dokumente::eins($idFax) !== null && Dokumente::eins($idKlinik) === null, 'Erledigtes nach 30 Tagen gelöscht, mit offener Aufgabe bleibt es');
Speicher::setzen('aufbewahren', '0');
foreach (Dokumente::aufgaben($idFax) as $a) Dokumente::aufgabeErledigt((int)$a['id'], true, 'Anna Muster');
check(Dokumente::aufraeumen(time() + 400 * 86400) === 0, '0 Tage = nie löschen');
check(count(Dokumente::verlauf($idFax)) > 5 && Dokumente::stand() !== $stand, 'Verlauf und Stand');
foreach (Dokumente::ueberblick() as $p) check(isset($p['title'], $p['state']) && in_array($p['state'], ['done', 'open'], true), 'Einrichtungs-Überblick');
// KI aus: Wartendes geht an die Anmeldung, Marke verschwindet
$idNeu = Dokumente::anlegen('upload', dk_text_pdf([['Noch ein Brief mit genug Text, damit keine Texterkennung noetig ist.']]), 'neu.pdf');
Verarbeitung::aufbereiten($idNeu);
Ki::speichern($k, ['anbieter' => '']);
check(!Ki::an() && !is_file(Ki::marke()) && Dokumente::eins($idNeu)['status'] === 'offen', 'KI aus: nichts wartet mehr');

// --- Gelernte Absender, Regeln, Doppelte, Teilen, Stapel, Auswertung (KI ist aus: alles gilt ohne KI) ---
$lang = static function (string $kern, string $mehr = ''): array {
    $z = ['Labor Beispielstadt, Musterweg 5, 12345 Beispielstadt', $kern];
    foreach (['Haemoglobin Leukozyten Thrombozyten Kreatinin Harnstoff Natrium Kalium Calcium', 'Bilirubin Cholesterin Triglyzeride Glukose Ferritin Transferrin Albumin Globulin',
        'Befundbericht Untersuchung Material Entnahme Eingang Ausgang Freigabe Kontrolle', 'Normbereich Messwert Einheit Bewertung unauffaellig Verlauf Empfehlung Rueckfrage',
        'Telefonisch erreichbar werktags vormittags nachmittags Vertretung Bereitschaft', 'Patient Mustermann Geburtsdatum 01.02.1950 Auftragsnummer Einsender Praxis Beispiel'] as $x) $z[] = $x;
    if ($mehr !== '') $z[] = $mehr;
    return $z;
};
PraxisherzDokumente\Speicher::pdo()->exec('DELETE FROM absender_wissen');   // oben an einem Scan Gelerntes
$f1 = Dokumente::anlegen('fax', dk_text_pdf([$lang('Laborbefund vom Montag')]), '+4930123456');
Verarbeitung::aufbereiten($f1);
check(Wissen::schluessel(Dokumente::eins($f1)) === 'fax:+4930123456' && Wissen::schluessel(Dokumente::eins($idNeu)) === '' && Wissen::schluessel(['abs_ki' => 'Labor Beispielstadt'] + Dokumente::eins($idNeu)) === 'scan:labor beispielstadt', 'Schlüssel: Faxnummer bzw. bei Scans der von der KI gelesene Absender');
Dokumente::angabenSpeichern($f1, ['art' => 'facharzt', 'absender' => 'Labor Beispielstadt', 'kurz' => 'Beispielstadt', 'datum' => '', 'betreff' => 'Blutbild', 'zusammenfassung' => ''], 'Anna Muster');
check(Wissen::gelerntZahl() === 1, 'Korrektur gelernt');
$f2 = Dokumente::anlegen('fax', dk_text_pdf([$lang('Laborbefund vom Dienstag', 'Zusatz Differentialblutbild Retikulozyten Blutsenkung Gerinnung Quickwert Urinstatus Sediment Keimzahl Antibiogramm Resistenz Nachforderung Zweitprobe Versandzeit Lagerung Kuehlung Transport Zentrifuge Serumroehrchen Citratblut Kapillarblut')]), '+4930123456');
Verarbeitung::aufbereiten($f2);
$d = Dokumente::eins($f2);
check($d['art'] === 'facharzt' && $d['absender'] === 'Labor Beispielstadt' && $d['kurz'] === 'Beispielstadt' && (int)$d['gleich'] === 0, 'bekannter Absender: Angaben stehen schon da, anderes Dokument ist nicht doppelt: ' . json_encode([$d['art'], $d['absender'], $d['gleich']]));
check(str_contains(json_encode(Dokumente::verlauf($f2), JSON_UNESCAPED_UNICODE), 'bekannter Absender'), 'Verlauf nennt die Herkunft der Angaben');
// Dasselbe noch einmal per KIM (anderer Dateiinhalt, gleicher Text) → vermutlich doppelt
$f3 = Dokumente::anlegen('kim', dk_text_pdf([$lang('Laborbefund vom Montag', ' ')]), 'labor@example.org');
Verarbeitung::aufbereiten($f3);
check((int)Dokumente::eins($f3)['gleich'] === $f1, 'gleicher Text auf anderem Weg: doppelt erkannt');
Speicher::setzen('lernen', '0');
check(Wissen::gelernt(Dokumente::eins($f2)) === null, 'Lernen aus: nichts wird eingesetzt');
Speicher::setzen('lernen', '1');
// Regeln
$personenR = [['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel', 'gruppen' => ['Ärzte'], 'admin' => false, 'rechte' => ['vidieren']]];
wirft(fn() => Wissen::regelSpeichern(['name' => 'Leer', 'art' => 'werbung'], $personenR), 'Regel ohne Bedingung');
wirft(fn() => Wissen::regelSpeichern(['name' => 'Nichts', 'wort' => 'newsletter'], $personenR), 'Regel ohne Folge');
wirft(fn() => Wissen::regelSpeichern(['name' => 'Kurz', 'wort' => 'abc', 'art' => 'werbung'], $personenR), 'Wort zu kurz');
wirft(fn() => Wissen::regelSpeichern(['name' => 'Fremd', 'wort' => 'newsletter', 'arzt' => 'anna'], $personenR), 'vorlegen nur an Personen, die vidieren');
Wissen::regelSpeichern(['name' => 'Newsletter', 'wort' => 'Newsletter', 'art' => 'werbung', 'papierkorb' => '3'], $personenR);
Wissen::regelSpeichern(['name' => 'Klinik vorlegen', 'quelle' => 'fax', 'herkunft' => '+4989555', 'art' => 'krankenhaus', 'kurz' => 'MUS', 'arzt' => 'erika'], $personenR);
check(count(Wissen::regeln()) === 2, 'zwei Regeln');
$w1 = Dokumente::anlegen('upload', dk_text_pdf([['Unser Newsletter im Dezember mit vielen neuen Angeboten fuer Ihre Praxis.']]), 'werbung.pdf');
Verarbeitung::aufbereiten($w1);
$d = Dokumente::eins($w1);
check($d['art'] === 'werbung' && (int)$d['weg_ab'] > time() && Wissen::ablaufen() === 0, 'Regel nach Wort: Art gesetzt, Frist läuft');
check(Wissen::ablaufen(time() + 4 * 86400) === 1 && Dokumente::eins($w1)['status'] === 'papierkorb', 'nach der Frist im Papierkorb');
$k1 = Dokumente::anlegen('fax', dk_text_pdf([['Entlassbrief der Klinik mit genug Text fuer die Erkennung ohne Texterkennung.']]), '+498955512');
Verarbeitung::aufbereiten($k1);
$d = Dokumente::eins($k1);
check($d['art'] === 'krankenhaus' && $d['kurz'] === 'MUS' && $d['regel_arzt'] !== '' && $d['status'] === 'offen', 'Regel nach Absender: Art, Kurzname, Vorlage vorgemerkt');
check(Wissen::vorlegen() === 1 && Wissen::vorlegen() === 0, 'einmal vorgelegt');
$d = Dokumente::eins($k1);
check($d['status'] === 'arzt' && $d['arzt'] === 'erika' && $d['regel_arzt'] === '' && array_column(Dokumente::liste('vidieren', '', 'erika'), 'id') === [$k1], 'liegt bei der Ärztin');
$id2 = Wissen::regeln()[1]['id'];
Wissen::regelSpeichern(['regel' => $id2, 'name' => 'Klinik', 'quelle' => 'fax', 'herkunft' => '+4989555', 'art' => 'pflegeheim'], $personenR);
check(Wissen::regeln()[1]['name'] === 'Klinik' && Wissen::regeln()[1]['arzt'] === '', 'Regel geändert');
Wissen::regelLoeschen($id2);
check(count(Wissen::regeln()) === 1, 'Regel gelöscht');
// eArztbrief-Vorgabe geht vor Gelerntem
$e1 = Dokumente::anlegen('kim', dk_text_pdf([['Arztbrief Neurologie fuer Max Mustermann geboren 01.02.1950 mit Verlauf und Empfehlung.']]), 'labor@example.org');
Dokumente::setzen($e1, ['vorgabe' => json_encode(PraxisherzDokumente\Post::brief(['absender' => "Neurologie Beispielstadt\n", 'datum' => '2026-12-10', 'betreff' => 'E-Arztbrief zu Max Mustermann 01.02.1950', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1950-02-01']]))]);
Dokumente::angabenSpeichern($f3, ['art' => 'facharzt', 'absender' => 'Labor per KIM', 'kurz' => '', 'datum' => '', 'betreff' => '', 'zusammenfassung' => ''], 'Anna Muster');
Verarbeitung::aufbereiten($e1);
$d = Dokumente::eins($e1);
check($d['betreff'] !== 'E-Arztbrief zu Max Mustermann 01.02.1950' && !array_key_exists('betreff', json_decode((string)$d['vorgabe'], true)), 'Titel des eArztbriefs wird nicht Betreff');
check($d['absender'] === 'Neurologie Beispielstadt' && $d['datum'] === '2026-12-10' && $d['art'] === 'facharzt' && $d['p_nachname'] === 'Mustermann' && $d['p_geb'] === '1950-02-01' && $d['p_stand'] === 'ki', 'eArztbrief: Absender, Datum, Patient aus der Datei: ' . json_encode([$d['absender'], $d['datum'], $d['art'], $d['p_nachname']]));
// … und gleich in T2med gesucht (Dienst mit Netz), ohne auf die KI zu warten; nur Briefe, nur einmal
$fhir->suchen = [];
file_put_contents("$dir/zugang/dokumente.json", json_encode(['token' => 'tok-erfunden', 'bis' => time() + 3600, 'lanr' => '123456789', 'bsnr' => '987654321']));
$fhir->treffer = [['id' => 'p-5000', 'nummer' => '005000', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1950-02-01', 'adresse' => '']];
check(Akte::briefeZuordnen($k) === 1 && Dokumente::eins($e1)['p_stand'] === 'gefunden' && Dokumente::eins($e1)['p_nummer'] === '5000' && $fhir->suchen === [['Mustermann', 'Max', '1950-02-01']], 'eArztbrief: Patient in T2med gefunden: ' . json_encode($fhir->suchen));
check(Akte::briefeZuordnen($k) === 0 && count($fhir->suchen) === 1, 'kein zweites Mal');
$fhir->treffer = [$max];
unlink("$dir/zugang/dokumente.json");
// Patient passt zum Text?
check(Wissen::patientPasst($d) === '' && str_contains(Wissen::patientPasst(['p_nachname' => 'Beispiel', 'p_geb' => '1950-02-01'] + $d), 'Nachname') && str_contains(Wissen::patientPasst(['p_geb' => '1960-03-04'] + $d), 'Geburtsdatum')
    && str_contains(Wissen::patientPasst(['p_nachname' => 'Beispiel', 'p_geb' => '1960-03-04'] + $d), 'weder'), 'Patientenprüfung');
// Kaum lesbarer Text (Bild, Handschrift, schlechtes Fax) gilt nie als passend; Name und Geburtsdatum genügen auch in einem kurzen Text
foreach (['', 'kurz', "...- - ~ ~ ....... | | ....... ~~ -- .. .. .. .. ..", 'Mustermann', 'geb. 01.02.1950'] as $t) check(Wissen::patientPasst(['text' => $t] + $d) === Wissen::KAUM_LESBAR, "kaum lesbar: „{$t}“");
check(Wissen::patientPasst(['text' => 'Mustermann, 01.02.1950'] + $d) === '' && Wissen::patientPasst(['text' => 'Mustermann', 'p_geb' => ''] + $d) === Wissen::KAUM_LESBAR, 'kurzer Text mit beiden Angaben passt');
check(Wissen::patientPasst(['text' => '', 'p_nachname' => ''] + $d) === '' && Wissen::patientPasst(['text' => '', 'status' => 'neu'] + $d) === '', 'ohne Patient und vor der Aufbereitung kein Hinweis');
check(Wissen::patientPasst(['text' => 'Danke', 'quelle' => 'mail'] + $d) === Wissen::KURZE_MAIL, 'E-Mail mit wenig Text: eigener Wortlaut');
check(Wissen::patientPasst(['p_nachname' => 'Müller-Lüdenscheidt', 'p_geb' => '1950-02-01', 'text' => 'Bericht ueber Frau Mueller Luedenscheidt, geb. 1.2.1950, mit ausreichend langem Text.'] + $d) === '', 'Umlaute und Bindestrich');
// Sammelscan teilen und wieder zusammenfügen
$s1 = Dokumente::anlegen('scan', dk_text_pdf([['Erster Brief Seite eins mit genug Text fuer die Erkennung.'], ['Erster Brief Seite zwei mit genug Text fuer die Erkennung.'], ['Zweiter Brief ganz anderer Inhalt mit genug Text.']]), 'sammel.pdf');
Verarbeitung::aufbereiten($s1);
wirft(fn() => Verarbeitung::teilen($s1, 1, 'Anna Muster'), 'nicht vor Seite 1 teilen');
wirft(fn() => Verarbeitung::teilen($s1, 4, 'Anna Muster'), 'nicht hinter dem Ende teilen');
$s2 = Verarbeitung::teilen($s1, 3, 'Anna Muster');
$a = Dokumente::eins($s1); $b = Dokumente::eins($s2);
check((int)$a['seiten'] === 2 && !str_contains($a['text'], 'Zweiter Brief') && $b !== null && $b['status'] === 'neu' && $b['quelle'] === 'scan', 'geteilt: vorn zwei Seiten, hinten neues Dokument');
Verarbeitung::aufbereiten($s2);
check((int)Dokumente::eins($s2)['seiten'] === 1 && str_contains(Dokumente::eins($s2)['text'], 'Zweiter Brief'), 'abgetrennter Teil ist aufbereitet');
wirft(fn() => Verarbeitung::anhaengen($s1, $s1, 'Anna Muster'), 'nicht an sich selbst hängen');
Verarbeitung::anhaengen($s1, $s2, 'Anna Muster');
check((int)Dokumente::eins($s1)['seiten'] === 3 && str_contains(Dokumente::eins($s1)['text'], 'Zweiter Brief') && Dokumente::eins($s2)['status'] === 'papierkorb', 'zusammengefügt, das andere liegt im Papierkorb');
// „Patient stimmt“ gilt nicht für fremde Seiten, die später angehängt werden; gehören sie sicher demselben Patienten, bleibt es dabei
$pm = ['p_nachname' => 'Mustermann', 'p_vorname' => 'Max', 'p_geb' => '1970-04-01', 'p_nummer' => '4711', 'p_pid' => 'gdt', 'p_stand' => 'gefunden'];
foreach ([['Befundbericht Erika Andermann geboren 05.05.1955 mit genug Text fuer die Erkennung.', false], ['Befundbericht Max Mustermann geboren 01.04.1970 mit genug Text fuer die Erkennung.', true]] as [$zeile, $bleibt]) {
    $h1 = Dokumente::anlegen('scan', dk_text_pdf([['x']]), 'hand.pdf');
    $h2 = Dokumente::anlegen('scan', dk_text_pdf([[$zeile]]), 'anderes.pdf');
    foreach ([$h1, $h2] as $h) { Verarbeitung::aufbereiten($h); Dokumente::setzen($h, $pm + ['status' => 'offen']); }
    Dokumente::setzen($h1, ['p_bestaetigt' => Akte::patientMarke(Dokumente::eins($h1))]);
    check(Akte::zweifel(Dokumente::eins($h1)) === '', 'bestätigt');
    Verarbeitung::anhaengen($h1, $h2, 'Anna Muster');
    check((Dokumente::eins($h1)['p_bestaetigt'] !== '') === $bleibt && (Akte::zweifel(Dokumente::eins($h1)) === '') === $bleibt, 'nach dem Anhängen: ' . ($bleibt ? 'derselbe Patient, keine neue Frage' : 'neu prüfen'));
    Dokumente::setzen($h1, ['status' => 'papierkorb']);
}
// Suche über alle Bereiche und Filter
Dokumente::erledigen($f2, 'Anna Muster');
check(in_array($f2, array_column(Dokumente::liste('offen', 'Dienstag'), 'id'), true) && !in_array($f2, array_column(Dokumente::liste('offen'), 'id'), true), 'Suche findet auch Erledigtes');
check(!in_array($w1, array_column(Dokumente::liste('offen', 'Newsletter'), 'id'), true) && array_column(Dokumente::liste('papierkorb', 'Newsletter'), 'id') === [$w1], 'Papierkorb nur, wenn man dort sucht');
$nurKim = Dokumente::liste('offen', '', '', 300, ['quelle' => 'kim']);
check($nurKim && array_unique(array_column($nurKim, 'quelle')) === ['kim'] && array_unique(array_column(Dokumente::liste('offen', '', '', 300, ['art' => 'facharzt', 'tage' => 7]), 'art')) === ['facharzt'], 'Filter nach Eingang, Art, Zeitraum');
// Stapel
wirft(fn() => Dokumente::stapel([$f1], 'loeschen', 'Anna Muster'), 'Stapel: unbekannte Aktion');
wirft(fn() => Dokumente::stapel([$k1], 'erledigen', 'Anna Muster'), 'Stapel: beim Arzt liegt nichts zum Erledigen');
check(Dokumente::stapel([$f1, $f3, $k1, 999999], 'erledigen', 'Anna Muster') === 2 && Dokumente::eins($f1)['status'] === 'erledigt' && Dokumente::eins($k1)['status'] === 'arzt', 'Stapel erledigt, was geht');
check(Dokumente::stapel([(string)$e1], 'papierkorb', 'Anna Muster') === 1 && Dokumente::eins($e1)['status'] === 'papierkorb', 'Stapel in den Papierkorb');
// Liegezeit und Auswertung
$dr = Dokumente::anlegen('fax', dk_text_pdf([['Kritischer Laborwert bitte sofort Rueckruf mit genug Text fuer die Erkennung.']]), '+4930999', time() - 5 * 3600);
Verarbeitung::aufbereiten($dr);
Dokumente::setzen($dr, ['dringend' => 1]);
check(Wissen::dringendStunden() === 4 && Wissen::dringendUeberfaellig() === 1 && Wissen::dringendUeberfaellig(time() - 2 * 3600) === 0, 'dringend länger als 4 Stunden ungesehen');
check(str_contains(json_encode(Dokumente::hinweise(['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => false], 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE), 'warte'), 'Hinweis für die Anmeldung');
Speicher::setzen('dringend_stunden', '0');
check(Wissen::dringendUeberfaellig() === 0, '0 Stunden = kein Hinweis');
Speicher::setzen('dringend_stunden', '4');
$a = Wissen::auswertung(30);
check($a['gesamt'] >= 8 && $a['erledigt'] >= 3 && ($a['quellen']['fax'] ?? 0) >= 4 && $a['dauer'] !== null && $a['dringend'] >= 1 && !str_contains(json_encode($a), 'Mustermann'), 'Auswertung: ' . json_encode($a));
check(Wissen::dauerText(null) === '–' && Wissen::dauerText(120) === '2 Min.' && Wissen::dauerText(7200) === '2,0 Std.' && Wissen::dauerText(3 * 86400) === '3,0 Tage', 'Dauer als Text');
// --- Laborbericht, Kernaussagen, Sicherheit je Angabe, Fundstellen ---
check(isset(Dokumente::ARTEN['labor']) && array_keys(Dokumente::ARTEN) === array_keys(PraxisherzDokumente\Benennung::KUERZEL) && str_contains(Ki::PROMPT, '"labor"'), 'Laborbericht ist Art, hat ein Kürzel und steht in der Anweisung');
zugang(false);
$kb = Dokumente::anlegen('fax', dk_text_pdf([DK_BRIEF_KLINIK]), '+4930555001');
Verarbeitung::aufbereiten($kb);
$anfragen = [];
$antwort = ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'kurz' => 'Beispielstadt', 'datum' => '2026-12-08', 'betreff' => 'Kolonkarzinom', 'patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'],
    'zusammenfassung' => 'Neu: Kolonkarzinom.', 'dringend' => false, 'diagnosen' => ['Kolonkarzinom, Erstdiagnose 12/2026', '', ['x']], 'medikation' => ['Pantoprazol 40 mg 1-0-0 neu', 'Metamizol 500 mg bei Bedarf'],
    'zu_tun' => array_fill(0, 9, 'Blutbild kontrollieren'), 'sicher' => ['patient' => 'hoch', 'datum' => 'niedrig', 'absender' => 'vielleicht'], 'stellen' => ['diagnose' => 'Neu diagnostiziertes Kolonkarzinom', 'medikation' => 'Pantoprazol 40 mg 1-0-0']];
Dokumente::setzen($kb, ['status' => 'lesen']);
Ki::speichern($k, ['anbieter' => 'a1b2c3d4']);
PraxisherzModul::$kiNachbau = function (array $auftrag, ?string $ton) use (&$anfragen, &$antwort): string { $anfragen[] = $auftrag; return (string)json_encode($antwort); };
$lf = Ki::lauf($k);
check($lf[0] === 1 && str_contains($anfragen[0]['anweisung'], '"diagnosen"') && str_contains($anfragen[0]['anweisung'], '"stellen"'), 'Kernaussagen stehen immer in der Anweisung');
$d = Dokumente::eins($kb);
$kern = Dokumente::kern($d);
check($kern['diagnosen'] === ['Kolonkarzinom, Erstdiagnose 12/2026'] && count($kern['medikation']) === 2 && count($kern['zu_tun']) === 6 && $kern['sicher'] === ['patient' => 'hoch', 'datum' => 'niedrig', 'absender' => ''], 'Kernaussagen geprüft und gespeichert: ' . json_encode($kern));
check(Dokumente::unsicher($d) === ['datum'], 'unsicher ist nur das Datum');
check(str_contains(Akte::eintragText($d), 'Diagnosen: Kolonkarzinom') && str_contains(Akte::eintragText($d), 'Medikation: Pantoprazol') && str_contains(Akte::eintragText($d), 'Zu tun: Blutbild'), 'Kernaussagen im Akteneintrag');
$st = PraxisherzDokumente\Stellen::finden($d);
$klassen = array_count_values(array_column($st[1] ?? [], 0));
check(($klassen['p'] ?? 0) >= 3 && ($klassen['d'] ?? 0) >= 1 && ($klassen['k'] ?? 0) >= 6, 'Fundstellen: Patient, Datum, Diagnose und Medikation: ' . json_encode($klassen));
foreach ($st[1] as [$kl, $x, $y, $b, $h]) check($x >= 0 && $x <= 1000 && $y >= 0 && $y <= 1000 && $b > 0 && $h > 0, 'Rechteck in der Seite');
$svg = PraxisherzDokumente\Stellen::svg($st[1]);
check(str_starts_with($svg, '<svg class="dk-stellen"') && substr_count($svg, '<rect ') === count($st[1]) && !str_contains($svg, 'style=') && PraxisherzDokumente\Stellen::svg([]) === '', 'Markierung als Zeichnung ohne Inline-Style');
check(PraxisherzDokumente\Stellen::finden($d) === $st && count(glob("$dir/daten/vorschau/$kb-stellen-*.json")) === 1, 'Fundstellen zwischengespeichert');
Dokumente::angabenSpeichern($kb, ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'datum' => '08.12.2026'], 'Anna Muster');
check(Dokumente::unsicher(Dokumente::eins($kb)) === [] && Dokumente::kern(Dokumente::eins($kb))['diagnosen'] !== [], 'von Hand bestätigt: nicht mehr unsicher, Kernaussagen bleiben');
check(Dokumente::kernPruefen('Unsinn')['diagnosen'] === [] && Dokumente::kernPruefen(['diagnosen' => 'x', 'sicher' => 'hoch'])['sicher']['patient'] === '', 'Kernaussagen: Unsinn wird leer');

// --- Nur KI im Praxisnetz ---
check(str_contains(wirft(fn() => Ki::speichern($k, ['anbieter' => '0a0a0a0a', 'nur_lokal' => '1', 'datenschutz' => '1']), 'nur lokal'), 'externer Dienst'), 'nur lokal: externer Anbieter abgelehnt');
Ki::speichern($k, ['anbieter' => 'a1b2c3d4', 'nur_lokal' => '1']);
check(Ki::an($k) && Ki::laden()['nur_lokal'] === true, 'nur lokal mit eigenem Server');
$roh = json_decode(Speicher::wert('ki'), true);
Speicher::setzen('ki', json_encode(['anbieter' => '0a0a0a0a', 'zugestimmt' => ['anbieter' => '0a0a0a0a']] + $roh));
check(!Ki::an($k) && str_contains(Ki::zustand($k)['grund'], 'Praxisnetz'), 'ein schon gewählter externer Anbieter wird nicht mehr benutzt');
Ki::speichern($k, ['anbieter' => 'a1b2c3d4']);
check(Ki::an($k) && Ki::laden()['nur_lokal'] === false, 'Schalter wieder aus');

// --- Wiedervorlage ---
$heute = date('Y-m-d');
$in3 = date('Y-m-d', time() + 3 * 86400);
wirft(fn() => Dokumente::wiedervorlage($kb, $heute, '', 'Anna Muster'), 'Wiedervorlage heute');
wirft(fn() => Dokumente::wiedervorlage($kb, '31.02.2031', '', 'Anna Muster'), 'Wiedervorlage: kein Datum');
wirft(fn() => Dokumente::wiedervorlage($kb, date('Y-m-d', time() + 800 * 86400), '', 'Anna Muster'), 'Wiedervorlage zu weit');
Dokumente::wiedervorlage($kb, date('d.m.Y', time() + 3 * 86400), 'Befund nachfragen', 'Anna Muster');
$vor = Dokumente::zahlen('anna');
check(Dokumente::eins($kb)['wieder'] === $in3 && !in_array($kb, array_column(Dokumente::liste('offen'), 'id'), true) && array_column(Dokumente::liste('spaeter'), 'id') === [$kb] && $vor['spaeter'] === 1, 'liegt unter „Später“, nicht mehr im Posteingang');
check(in_array($kb, array_column(Dokumente::liste('offen', 'Kolonkarzinom'), 'id'), true), 'die Suche findet es trotzdem');
check(!Dokumente::wiederFaellig(Dokumente::eins($kb)) && Dokumente::wiederFaellig(Dokumente::eins($kb), $in3), 'fällig am Tag selbst');
Dokumente::setzen($kb, ['wieder' => $heute]);
check(Dokumente::liste('offen')[0]['id'] === $kb && Dokumente::liste('spaeter') === [] && Dokumente::zahlen('anna')['offen'] === $vor['offen'] + 1, 'am Tag wieder oben im Posteingang');
Dokumente::wiedervorlageWeg($kb, 'Anna Muster');
wirft(fn() => Dokumente::wiedervorlageWeg($kb, 'Anna Muster'), 'keine Wiedervorlage mehr');
Dokumente::wiedervorlage($kb, $in3, '', 'Anna Muster');
Dokumente::erledigen($kb, 'Anna Muster');
check(Dokumente::eins($kb)['wieder'] === '', 'Erledigen hebt die Wiedervorlage auf');
wirft(fn() => Dokumente::wiedervorlage($kb, $in3, '', 'Anna Muster'), 'Erledigtes nicht auf Wiedervorlage');
Dokumente::oeffnen($kb, 'Anna Muster');

// --- Frühere Dokumente desselben Patienten ---
$kb2 = Dokumente::anlegen('scan', dk_text_pdf([['Kontrolle nach Operation, Patient Mustermann, Max, geb. 01.04.1970, Verlauf unauffaellig.']]), '', time() - 86400);
Verarbeitung::aufbereiten($kb2);
Dokumente::setzen($kb2, ['p_nachname' => 'mustermann', 'p_vorname' => 'Max', 'p_geb' => '1970-04-01', 'absender' => 'Klinikum Beispielstadt', 'status' => 'offen']);
Dokumente::setzen($kb, ['p_pid' => '', 'p_nummer' => '']);
$fr = array_column(Dokumente::fruehere(Dokumente::eins($kb)), 'id');
check($fr[0] === $kb2 && !in_array($kb, $fr, true), 'früheres Dokument (gleicher Absender zuerst), nie das Dokument selbst: ' . json_encode($fr));
Dokumente::setzen($kb, ['p_nummer' => '8801']); Dokumente::setzen($kb2, ['p_nummer' => '8801', 'p_nachname' => 'Neuname']);
check(array_column(Dokumente::fruehere(Dokumente::eins($kb)), 'id') === [$kb2], 'gleiche Nummer, neuer Nachname: gehört dazu');
Dokumente::setzen($kb2, ['p_nachname' => 'Nachfolger', 'p_vorname' => 'Pia', 'p_geb' => '1988-09-17']);
check(Dokumente::fruehere(Dokumente::eins($kb)) === [], 'Patientennummer neu vergeben: Dokumente der anderen Person gehören nicht dazu');
Dokumente::setzen($kb, ['p_nummer' => '']); Dokumente::setzen($kb2, ['p_nummer' => '', 'p_nachname' => 'mustermann', 'p_vorname' => 'Max', 'p_geb' => '1970-04-01']);
check(Dokumente::fruehere(['p_pid' => '', 'p_nummer' => '', 'p_nachname' => '', 'p_geb' => '', 'id' => 1, 'absender' => '']) === [], 'ohne Patient keine früheren');

// --- Vertretung beim Vidieren ---
mkdir("$dir/personal");
PraxisherzDokumente\Vertretung::$austausch = "$dir/personal";
PraxisherzDokumente\Vertretung::$heute = '2027-03-01';
$melden = function (array $tage, string $bis = '2027-03-21') use ($dir): void { file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => '2027-03-01', 'bis' => $bis, 'tage' => $tage])); PraxisherzDokumente\Vertretung::vergessen(); };
check(!PraxisherzDokumente\Vertretung::bereit() && PraxisherzDokumente\Vertretung::abwesend() === [], 'ohne Meldung des Moduls Personal niemand abwesend');
$drei = [['login' => 'ida', 'name' => 'Dr. med. Ida Beispiel', 'gruppen' => ['Ärzte'], 'admin' => false, 'rechte' => ['vidieren'], 'farbe' => 4], ...$personen];
Dokumente::anArzt($kb, 'erika', '', $anna, $drei);
check(!in_array($kb, array_column(Dokumente::liste('vidieren', '', 'hans'), 'id'), true), 'Erika ist da: Hans sieht es nicht');
$melden(['2027-03-01' => ['erika', 'böse\' OR 1=1'], '2027-03-02' => ['erika'], '2027-03-03' => ['erika'], '2027-03-05' => ['erika']]);
check(PraxisherzDokumente\Vertretung::bereit() && PraxisherzDokumente\Vertretung::abwesend() === ['erika' => '2027-03-03'], 'abwesend bis zum letzten Tag am Stück; ungültige Namen bleiben weg');
check(in_array($kb, array_column(Dokumente::liste('vidieren', '', 'hans'), 'id'), true) && in_array($kb, array_column(Dokumente::liste('vidieren', '', 'ida'), 'id'), true), 'ohne Eintrag sehen es alle Ärztinnen und Ärzte');
// Der Plan kommt mit der Personenliste der Basis (Einrichtung → Benutzer und Gruppen → Vertretung)
$mitPlan = fn(string $v): array => array_map(fn($p) => ['vertretung' => $p['login'] === 'erika' ? $v : ''] + $p, $drei);
PraxisherzDokumente\Vertretung::personen($mitPlan('anna'));
check(PraxisherzDokumente\Vertretung::plan() === [] && PraxisherzDokumente\Vertretung::sieht('hans', 'erika'), 'Vertretung ohne das Recht für Briefe zählt nicht: alle sehen das Dokument');
check(PraxisherzDokumente\Vertretung::zusatz('erika', $drei) === ' – fehlt heute, alle sehen das Dokument' && PraxisherzDokumente\Vertretung::zusatz('hans', $drei) === '', '„An Arzt“ ohne Vertretung');
PraxisherzDokumente\Vertretung::personen($mitPlan('erika'));
check(PraxisherzDokumente\Vertretung::plan() === [], 'sich selbst zählt nicht');
PraxisherzDokumente\Vertretung::personen($mitPlan('ida'));
check(PraxisherzDokumente\Vertretung::plan() === ['erika' => 'ida'] && PraxisherzDokumente\Vertretung::zusatz('erika', $drei) === ' – fehlt heute, Vertretung Dr. med. Ida Beispiel', 'Vertretung aus der Basis, auch in der Auswahl');
check(!in_array($kb, array_column(Dokumente::liste('vidieren', '', 'hans'), 'id'), true) && in_array($kb, array_column(Dokumente::liste('vidieren', '', 'ida'), 'id'), true), 'nur die eingetragene Vertretung sieht es');
wirft(fn() => Dokumente::vidieren($kb, '', ['login' => 'hans', 'name' => 'Dr. med. Hans Muster']), 'Hans vertritt nicht');
$melden(['2027-03-01' => ['erika', 'ida']]);
check(in_array($kb, array_column(Dokumente::liste('vidieren', '', 'hans'), 'id'), true), 'ist auch die Vertretung abwesend, sehen es alle');
$melden(['2027-03-01' => ['erika']], '2027-02-20');
check(PraxisherzDokumente\Vertretung::abwesend() === [], 'veraltete Meldung gilt nicht');
$melden(['2027-03-01' => ['erika']]);
Dokumente::vidieren($kb, '', ['login' => 'ida', 'name' => 'Dr. med. Ida Beispiel']);
check(Dokumente::eins($kb)['status'] === 'vidiert' && str_contains(json_encode(Dokumente::verlauf($kb), JSON_UNESCAPED_UNICODE), 'in Vertretung für Dr. med. Erika Beispiel'), 'in Vertretung vidiert, steht im Verlauf');
PraxisherzDokumente\Vertretung::$heute = null;
$melden([]);

// --- Von selbst ablegen nach dem Vidieren ---
zugang(true);
check(!Akte::autoAn() && Akte::nachVidieren($k, $kb) === false && Dokumente::eins($kb)['status'] === 'vidiert', 'Vorgabe aus: nichts geschieht');
Speicher::setzen('auto_ablage', '1');
check(Akte::nachVidieren($k, $kb) === false, 'ohne gefundenen Patienten bleibt es bei der Anmeldung');
Dokumente::setzen($kb, ['p_stand' => 'gefunden', 'p_pid' => 'p-4711', 'p_nummer' => '4711', 'p_nachname' => 'Mustermann', 'vidiert_notiz' => 'Bitte Termin']);
check(Akte::nachVidieren($k, $kb) === false, 'mit Vermerk der Ärztin bleibt es bei der Anmeldung');
Dokumente::setzen($kb, ['vidiert_notiz' => '', 'p_geb' => '1999-09-09']);
check(Akte::nachVidieren($k, $kb) === false, 'passt der Patient nicht zum Text, bleibt es bei der Anmeldung');
Dokumente::setzen($kb, ['p_geb' => '1970-04-01']);
Dokumente::aufgabeNeu($kb, 'Rückruf', '', '', $anna, $personen);
file_put_contents("$dir/zugang/dokumente.json", json_encode(['token' => 'tok-erfunden', 'bis' => time() + 3600, 'lanr' => '123456789', 'bsnr' => '987654321']));
// Entscheidung vom 21.12.2026: eine offene Aufgabe hält die Ablage nicht auf, das Dokument bleibt damit aber offen sichtbar
check(Akte::nachVidieren($k, $kb) === true && Dokumente::eins($kb)['status'] === 'vidiert' && (int)Dokumente::eins($kb)['abgelegt'] > 0 && Dokumente::aufgabeOffen($kb), 'mit offener Aufgabe: in der Akte und weiter offen');
Speicher::pdo()->prepare('DELETE FROM aufgaben WHERE dokument = ?')->execute([$kb]);
Dokumente::setzen($kb, ['abgelegt' => 0, 'abgelegt_von' => '', 'dok_ok' => 0, 'eintrag_ok' => 0]);
check(Akte::nachVidieren($k, $kb) === true && Dokumente::eins($kb)['status'] === 'erledigt' && (int)Dokumente::eins($kb)['abgelegt'] > 0 && Dokumente::eins($kb)['abgelegt_von'] === 'Von selbst nach dem Vidieren', 'eindeutig: von selbst in der Akte');
Speicher::setzen('auto_ablage', '');
// --- Gleich beim Vorlegen in die Akte (Einstellung; der Eintrag folgt nach dem Vidieren) ---
$vorlage = function (array $mehr = []) use ($kb, $anna, $personen): void {
    Dokumente::setzen($kb, $mehr + ['status' => 'offen', 'abgelegt' => 0, 'abgelegt_von' => '', 'erledigt' => 0, 'dok_ok' => 0, 'eintrag_ok' => 0, 'p_geb' => '1970-04-01', 'p_bestaetigt' => '', 'fehler' => '', 'akte_unklar' => '']);
    Dokumente::anArzt($kb, 'erika', '', $anna, $personen);
};
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$vorlage();
check(Akte::beimVorlegen($k, $kb, 'Anna Muster') === '' && !(int)Dokumente::eins($kb)['dok_ok'], 'Vorgabe aus: beim Vorlegen nichts in die Akte');
Speicher::setzen('arzt_ablage', '1');
check(Akte::beimVorlegen($k, $kb, 'Anna Muster') === 'ablage' && ($x = Dokumente::eins($kb))['status'] === 'arzt' && (int)$x['dok_ok'] === 1 && !(int)$x['eintrag_ok'] && !(int)$x['abgelegt'] && $x['akte_unklar'] === '', 'beim Vorlegen: Dokument in der Akte, bleibt bei der Ärztin');
check(Akte::beimVorlegen($k, $kb, 'Anna Muster') === '', 'nie doppelt');
$e = Speicher::wert('eintrag'); Speicher::setzen('eintrag', '1');
Dokumente::vidieren($kb, 'Bitte Termin', $erika);
check(Akte::nachVidieren($k, $kb) === false && Dokumente::eins($kb)['status'] === 'vidiert', 'mit Vermerk sieht es erst die Anmeldung');
Dokumente::setzen($kb, ['vidiert_notiz' => 'Nur ablegen']);
check(!str_contains(Akte::vorschlag(Dokumente::eins($kb)), 'Nur ablegen') && Akte::nachVidieren($k, $kb) === true && Dokumente::eins($kb)['status'] === 'erledigt', '„Nur ablegen“ ist kein Vermerk: gleich in die Akte, ohne den Zusatz im Eintrag');
Dokumente::setzen($kb, ['status' => 'vidiert', 'abgelegt' => 0, 'eintrag_ok' => 0, 'vidiert_notiz' => 'Bitte Termin']);
Akte::ablegen($k, $kb, true, 'Anna Muster');
check((int)Dokumente::eins($kb)['eintrag_ok'] === 1 && Dokumente::eins($kb)['status'] === 'erledigt', 'dann geht nur noch der Eintrag hinterher');
$vorlage(); Akte::beimVorlegen($k, $kb, 'Anna Muster');
Dokumente::vidieren($kb, '', $erika);
check(Akte::nachVidieren($k, $kb) === true && Dokumente::eins($kb)['status'] === 'erledigt' && (int)Dokumente::eins($kb)['eintrag_ok'] === 1, 'ohne Vermerk: Eintrag und erledigt von selbst');
// Kaum lesbar: nie von selbst in die Akte; genau eine Bestätigung am Dokument, danach wie jedes andere
$textVor = Dokumente::eins($kb)['text'];
Speicher::setzen('auto_ablage', '1');
$vorlage(['text' => 'x1 ~~ ..']);
check(Akte::beimVorlegen($k, $kb, 'Anna Muster') === 'patient' && !(int)Dokumente::eins($kb)['dok_ok'], 'kaum lesbar: nur vorgelegt');
Dokumente::vidieren($kb, '', $erika);
check(Akte::nachVidieren($k, $kb) === false && Dokumente::eins($kb)['status'] === 'vidiert' && !(int)Dokumente::eins($kb)['dok_ok'], 'kaum lesbar: nach dem Vidieren nicht von selbst in die Akte');
$m = wirft(fn() => Akte::ablegen($k, $kb, true, 'Anna Muster'), 'kaum lesbar ohne Bestätigung');
check(str_contains($m, Wissen::KAUM_LESBAR) && str_contains($m, '„Patient stimmt“') && Akte::antwortHindernis($k, Dokumente::eins($kb)) === Wissen::KAUM_LESBAR, 'Hinweis nennt den Grund und den Knopf: ' . $m);
Akte::bestaetigen($kb, 'Anna Muster', Akte::patientMarke(Dokumente::eins($kb)));
Akte::ablegen($k, $kb, true, 'Anna Muster');
check(Dokumente::eins($kb)['status'] === 'erledigt' && (int)Dokumente::eins($kb)['dok_ok'] === 1, 'einmal bestätigt: ein Klick genügt');
Speicher::setzen('auto_ablage', '');
// Heim, Nachricht und Recall: fast ohne Text kein Hindernis; steht in einem kurzen Text ein anderer Patient, schon
$ps = static fn(string $t): bool => PraxisherzDokumente\Faxen::patientSicher(['text' => $t, 'dok_ok' => 0, 'p_bestaetigt' => '', 'status' => 'offen', 'kern' => ''] + Dokumente::eins($kb));
check($ps('') && $ps('x1 ~~ ..') && !$ps('Max Andermann, * 01.01.1980, T. 0123/456-78, F. -79 (Kopie)') && !$ps('Andermann, Max; geb.: 01.01.1980; .... ---- ....'), 'kurzer Text mit anderem Patienten gilt nicht als sicher');
Dokumente::setzen($kb, ['text' => $textVor]);
$vorlage(['p_geb' => '1999-09-09']);
check(Akte::beimVorlegen($k, $kb, 'Anna Muster') === 'patient' && Dokumente::eins($kb)['status'] === 'arzt' && !(int)Dokumente::eins($kb)['dok_ok'], 'Patient passt nicht: nur vorgelegt');
$zugangDatei = file_get_contents("$dir/zugang/dokumente.json"); unlink("$dir/zugang/dokumente.json");
$vorlage();
check(Akte::beimVorlegen($k, $kb, 'Anna Muster') === 'fehler' && Dokumente::eins($kb)['status'] === 'arzt' && Dokumente::eins($kb)['fehler'] !== '', 'T2med nicht erreichbar: vorgelegt, Grund am Dokument: ' . json_encode(Dokumente::eins($kb)['fehler']));
file_put_contents("$dir/zugang/dokumente.json", $zugangDatei);
$vorlage(); Akte::beimVorlegen($k, $kb, 'Anna Muster'); Dokumente::vidieren($kb, '', $erika); Akte::nachVidieren($k, $kb);
Speicher::setzen('arzt_ablage', ''); Speicher::setzen('eintrag', $e);
// --- Medikation nach Art, Aufgabe aus „Zu tun“ ---
$mk = Dokumente::kernPruefen(['medikation' => [['art' => 'abgesetzt', 'text' => 'Metamizol 500 mg'], ['art' => 'neu', 'text' => 'Pantoprazol 40 mg 1-0-0'], ['art' => 'geaendert', 'text' => 'Ramipril 2,5 mg → 5 mg 1-0-0'],
    'ASS 100 mg weiter', ['art' => 'erfunden', 'text' => 'Metformin 1000 mg'], ['art' => 'neu', 'text' => '']], 'zu_tun' => ['Blutbild in 4 Wochen kontrollieren']]);
check($mk['medikation'] === ['Metamizol 500 mg', 'Pantoprazol 40 mg 1-0-0', 'Ramipril 2,5 mg → 5 mg 1-0-0', 'ASS 100 mg weiter', 'Metformin 1000 mg'] && $mk['med_art'] === ['abgesetzt', 'neu', 'geaendert', '', ''], 'Medikation mit Art geprüft: ' . json_encode($mk, JSON_UNESCAPED_UNICODE));
check(Dokumente::kernPruefen(json_decode((string)json_encode($mk), true)) === $mk, 'gespeicherte Kernaussagen bleiben beim Lesen gleich');
check(array_keys(Dokumente::medikation($mk)) === ['neu', 'abgesetzt', 'geaendert', ''] && Dokumente::medikation($mk)[''] === ['ASS 100 mg weiter', 'Metformin 1000 mg'], 'Medikation nach Art geordnet');
check(str_contains(Ki::MEHR, '"geaendert"') && str_contains(Ki::MEHR, '"abgesetzt"'), 'Anweisung verlangt die Art je Medikament');
$md = Dokumente::anlegen('upload', dk_text_pdf([['Medikationsplan nach Entlassung', 'Pantoprazol neu, Metamizol abgesetzt.']]), 'med.pdf');
Dokumente::setzen($md, ['status' => 'offen', 'kern' => json_encode($mk)]);
$et = Akte::eintragText(Dokumente::eins($md));
check(str_contains($et, 'Medikation: neu: Pantoprazol 40 mg 1-0-0; abgesetzt: Metamizol 500 mg; dosis geändert: Ramipril 2,5 mg → 5 mg 1-0-0; ASS 100 mg weiter'), 'Akteneintrag nennt die Art: ' . $et);
check(!Dokumente::aufgabeGibtEs($md, 'Blutbild in 4 Wochen kontrollieren'), 'noch keine Aufgabe zu „Zu tun“');
Dokumente::aufgabeNeu($md, 'Blutbild in 4 Wochen kontrollieren', '', '', $anna, $personen);
check(Dokumente::aufgabeGibtEs($md, 'Blutbild in 4 Wochen kontrollieren') && !Dokumente::aufgabeGibtEs($md, 'Etwas anderes'), 'Aufgabe aus „Zu tun“ wird wiedererkannt');
// Aufgaben mit Zeitangabe („in 6 Monaten“) sind erst ab dem Tag offen (Wunsch des Nutzers 16.12.2026)
foreach (['Kontrolle PSA in 6 Monaten' => '2027-06-10', 'Wiedervorstellung nach 3 Wochen' => '2026-12-31', 'Labor in einem halben Jahr' => '2027-06-10',
    'Kontrolle in 3-6 Monaten' => '2027-03-10', 'Echo in einem Jahr' => '2027-12-10', 'Rückruf in zwei Tagen' => '2026-12-12', 'Rezept ausstellen' => '', 'Kontrolle in 0 Monaten' => ''] as $txt => $soll) {
    check(Dokumente::faelligAus($txt, '2026-12-10') === $soll, "Fälligkeit aus „{$txt}“: " . Dokumente::faelligAus($txt, '2026-12-10'));
}
$mf = array_values(array_filter(Dokumente::aufgaben($md), fn($a) => $a['text'] === 'Blutbild in 4 Wochen kontrollieren'))[0];
check($mf['faellig'] > date('Y-m-d') && !in_array((int)$mf['id'], array_map('intval', array_column(Dokumente::aufgabenOffen('anna'), 'id')), true)
    && in_array((int)$mf['id'], array_map('intval', array_column(Dokumente::aufgabenGeplant('anna'), 'id')), true), 'Aufgabe „in 4 Wochen“: geplant, noch nicht offen: ' . $mf['faellig']);
check(in_array((int)$mf['id'], array_map('intval', array_column(Dokumente::aufgabenOffen('anna', $mf['faellig']), 'id')), true), 'am Tag der Fälligkeit offen');
check(Dokumente::aufgabeNeu($md, 'Kontrolle in 6 Monaten', '', '2027-01-05', $anna, $personen) === '2027-01-05', 'eingetragenes Datum geht vor dem Text');

// --- Dokument fotografieren: zuschneiden, gerade drehen, Seiten sammeln ---
$blatt = imagecreatetruecolor(800, 1000);
imagefill($blatt, 0, 0, 0xF2F2F2);
for ($y = 80; $y < 920; $y += 40) imagefilledrectangle($blatt, 70, $y, 730 - ($y % 120), $y + 12, 0x202020);
$schief = imagerotate($blatt, 4, 0x383838);
check(abs(Foto::schraege(imagerotate($blatt, 3, 0xFFFFFF)) + 3) <= 0.5 && Foto::schraege($blatt) === 0.0, 'Schräge erkannt: ' . Foto::schraege(imagerotate($blatt, 3, 0xFFFFFF)));
$tisch = imagecreatetruecolor(1500, 1300);
imagefill($tisch, 0, 0, 0x383838);
imagecopy($tisch, $schief, 320, 100, 0, 0, imagesx($schief), imagesy($schief));
$rand = Foto::rand($tisch);
check($rand !== null && abs($rand[0] - 320) < 90 && $rand[2] > 700 && $rand[2] < 950 && $rand[3] > 900 && $rand[3] < 1150, 'Blatt auf dem Tisch gefunden: ' . json_encode($rand));
check(Foto::rand($blatt) === null, 'Blatt füllt das Bild: kein Zuschnitt');
ob_start(); imagejpeg($tisch, null, 90); $fotoJpeg = (string)ob_get_clean();
$fertig = imagecreatefromstring(Foto::aufbereiten($fotoJpeg));
check(imagesx($fertig) < 1000 && imagesy($fertig) < 1200 && Foto::schraege($fertig) === 0.0, 'Foto zugeschnitten und gerade: ' . imagesx($fertig) . 'x' . imagesy($fertig) . ' ' . Foto::schraege($fertig));
$ecke = imagecolorat($fertig, (int)(imagesx($fertig) / 2), 20) >> 16 & 255;
check($ecke > 200, 'Papier ist hell: ' . $ecke);
try { Foto::aufbereiten('kein Bild'); check(false, 'kein Foto abgelehnt'); } catch (\InvalidArgumentException) { check(true, ''); }
check(Foto::seite('anna', $fotoJpeg) === 1 && Foto::seite('anna', $fotoJpeg) === 2 && count(Foto::seiten('anna')) === 2 && Foto::seiten('erika') === [], 'zwei Seiten liegen bereit, je Person getrennt');
$fid = Foto::fertig('anna', 'Anna Beispiel');
$fd = Dokumente::eins($fid);
check($fid > 0 && $fd['quelle'] === 'foto' && Verarbeitung::seitenZahl(Dokumente::pfad($fd)) === 2 && Foto::seiten('anna') === [], 'aus den Fotos wird ein Dokument mit zwei Seiten');
try { Foto::fertig('anna', 'Anna Beispiel'); check(false, 'ohne Seite kein Dokument'); } catch (\InvalidArgumentException) { check(true, ''); }
Foto::seite('anna', $fotoJpeg);
touch(Foto::seiten('anna')[0], time() - Foto::ALTER - 60);
check(Foto::aufraeumen() === 1 && Foto::seiten('anna') === [], 'liegen gebliebene Seiten verschwinden nach einem Tag');

Wissen::vergessen();
check(Wissen::gelerntZahl() === 0, 'Gelerntes vergessen');

// ---- Absender eines Faxes steht im Verzeichnis der Praxis (feste Nummern): Benennung von dort (Wunsch des Nutzers 19.12.2026) ------------
$wegeTest = [['rid' => 7, 'bid' => 71, 'pos' => 0, 'name' => 'Seniorenheim Beispiel', 'kurz' => 'APH Beispiel', 'symbol' => 'pflegeheim', 'gruppe' => 'Pflegeheim', 'bereich' => '', 'bereich_kurz' => '', 'bereich_symbol' => '',
        'telefon' => '030 5550101', 'fax' => '030 5550199', 'email' => '', 'kim' => '', 'notiz' => '', 'benennung' => 'APH Beispiel'],
    ['rid' => 7, 'bid' => 72, 'pos' => 1, 'name' => 'Seniorenheim Beispiel', 'kurz' => 'APH Beispiel', 'symbol' => 'pflegeheim', 'gruppe' => 'Pflegeheim', 'bereich' => 'Wohnbereich 1', 'bereich_kurz' => 'WB 1', 'bereich_symbol' => 'EG',
        'telefon' => '030 5550111', 'fax' => '030 5550100', 'email' => '', 'kim' => 'wb-1@heim.kim.example.org', 'notiz' => 'bis 15 Uhr', 'benennung' => 'APH Beispiel WB 1']];
PraxisherzDokumente\Faxen::$wege = fn(string $q) => $wegeTest;
$c = PraxisherzDokumente\Faxen::zurFaxnummer('+49305550100');
check($c !== null && $c['telefon'] === '49305550111' && $c['name'] === 'Seniorenheim Beispiel · Wohnbereich 1' && $c['benennung'] === 'APH Beispiel WB 1' && $c['id'] === 72, 'Absender aus dem Verzeichnis: ' . json_encode($c));
Dokumente::setzen($idFax, ['kurz' => '', 'absender' => '']);
Wissen::anwenden($idFax);
$d = Dokumente::eins($idFax);
check($d['kurz'] === 'APH Beispiel WB 1' && $d['absender'] === 'Seniorenheim Beispiel · Wohnbereich 1', 'Faxeingang: Benennung aus dem Verzeichnis: ' . $d['kurz'] . ' / ' . $d['absender']);
check(str_contains(Dokumente::titel($d), 'APH Beispiel WB 1'), 'Titel des Dokuments enthält Hauptname und Kurzname des Bereichs: ' . Dokumente::titel($d));
PraxisherzDokumente\Faxen::$wege = fn(string $q) => null;
check(PraxisherzDokumente\Faxen::zurFaxnummer('+49305550100') === null, 'ohne Verzeichnis und ohne eigenen Eintrag: unbekannt');
PraxisherzDokumente\Faxen::$wege = null;

// ---- E-Mail-Anliegen: Nachricht verschlüsselt ans Telefon, Anhänge warten hier und kommen mit dem Patienten aus dem Telefon in den Posteingang ----
use PraxisherzDokumente\Anliegen;
check(!Anliegen::moeglich(), 'ohne Schlüssel des Telefons keine Übergabe');
$tk = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
file_put_contents(PraxisherzDokumente\Faxen::$austausch . '/telefon-schluessel.pem', openssl_pkey_get_details($tk)['key']);
check(Anliegen::moeglich(), 'mit Schlüssel des Telefons bereit');
$qa = "$dir/abruf-test"; mkdir($qa);
file_put_contents("$qa/0123456789abcdef.pdf", file_get_contents(Dokumente::pfad(Dokumente::eins($idFax))) . "\n%anliegen-test\n");
$zeitA = time() - 600;
check(Anliegen::uebergeben(['von' => 'Max@Example.org', 'name' => 'Max Mustermann', 'betreff' => 'Rezept', 'text' => "Guten Morgen,\n\nich bräuchte mein Blutdruckmittel.", 'antwort_id' => '<a1@example.org>', 'an' => ['Rezept@Example.org', 'keine adresse'],
    'dateien' => [['datei' => '0123456789abcdef.pdf', 'name' => 'Medikamentenplan.pdf'], ['datei' => '../boese.pdf', 'name' => 'x']], 'gesperrt' => ['start.exe'], 'echt' => 'ja',
    'spam' => ['punkte' => 1, 'spam' => false, 'gruende' => ['ohne Betreff']]], $qa, $zeitA), 'Nachricht übergeben');
$enc = glob(PraxisherzDokumente\Faxen::$austausch . '/anfragen/*_mail-*.json.enc') ?: [];
check(count($enc) === 1 && !is_file("$qa/0123456789abcdef.pdf"), 'eine verschlüsselte Datei für das Telefon, Abruf-Datei aufgeräumt');
$e = json_decode((string)file_get_contents($enc[0]), true);
openssl_private_decrypt(base64_decode($e['ek']), $sk, $tk, OPENSSL_PKCS1_OAEP_PADDING);
$klar = json_decode((string)openssl_decrypt(base64_decode($e['ct']), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, base64_decode($e['iv']), base64_decode($e['tag']), 'praxisherz-vorgang-v2'), true);
$pl = $klar['payload'];
$kennungA = basename($enc[0], '.json.enc');
check($klar['typ'] === 'email' && $pl['quelle'] === 'email' && $pl['email'] === 'max@example.org' && $pl['vorname'] === 'Max' && $pl['nachname'] === 'Mustermann' && $pl['betreff'] === 'Rezept'
    && str_contains($pl['anliegen'], 'Blutdruckmittel') && count($pl['anhaenge']) === 1 && $pl['anhaenge'][0]['name'] === 'Medikamentenplan.pdf' && $pl['gesperrt'] === ['start.exe']
    && $pl['echt'] === 'ja' && $pl['spam']['spam'] === false && $pl['mail_kennung'] === $kennungA && $pl['an'] === ['rezept@example.org'] && !str_contains((string)file_get_contents($enc[0]), 'Mustermann'), 'Inhalt des Anliegens: ' . json_encode($pl));
$vorher = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn();
check(Anliegen::uebernahmen() === 0, 'ohne Wunsch des Telefons kommt nichts in den Posteingang');
@mkdir(PraxisherzDokumente\Faxen::$austausch . '/uebernehmen', 0770);
file_put_contents(PraxisherzDokumente\Faxen::$austausch . '/uebernehmen/' . $kennungA . '.json', json_encode(['kennung' => $kennungA, 'nr' => [], 'wer' => 'Anna Muster',
    'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-01-01', 'nummer' => '4711']]));
check(Anliegen::uebernahmen() === 1 && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM dokumente')->fetchColumn() === $vorher + 1, 'Anhang in den Posteingang übernommen');
$neuD = Dokumente::eins((int)Speicher::pdo()->query('SELECT MAX(id) FROM dokumente')->fetchColumn());
check($neuD['quelle'] === 'email' && $neuD['p_nachname'] === 'Mustermann' && $neuD['p_nummer'] === '4711' && $neuD['p_stand'] === 'telefonbuch' && abs((int)$neuD['eingang'] - $zeitA) < 5, 'mit dem Patienten aus dem Telefon: ' . json_encode([$neuD['p_nachname'], $neuD['p_nummer'], $neuD['p_stand']]));
check(!is_dir(Speicher::ordner('anliegen') . '/' . $kennungA) && Anliegen::uebernahmen() === 0, 'wartende Anhänge sind weg, nichts doppelt');
// Unzustellbar-Meldung zu einer Antwort aus dem Telefon: nur Marke, Statuscode und Zeit gehen hinüber
check(Anliegen::zustellfehler(['marke' => '0a1b2c3d4e5f6a7b', 'code' => '5.1.1'], time()) && Anliegen::zustellfehler(['marke' => 'kaputt'], time()), 'Zustellfehler übergeben');
$zf = json_decode((string)file_get_contents(PraxisherzDokumente\Faxen::$austausch . '/zustellfehler/0a1b2c3d4e5f6a7b.json'), true);
check(array_keys($zf) === ['marke', 'code', 'zeit'] && $zf['code'] === '5.1.1' && count(glob(PraxisherzDokumente\Faxen::$austausch . '/zustellfehler/*.json')) === 1
    && decoct(fileperms(PraxisherzDokumente\Faxen::$austausch . '/zustellfehler/0a1b2c3d4e5f6a7b.json') & 0777) === '660', 'Zustellfehler: nur Marke, Code, Zeit');
// Spam-Nachricht ohne Anhang; liegen gebliebene Anhänge verschwinden nach 30 Tagen
check(Anliegen::uebergeben(['von' => 'x@example.com', 'name' => 'service@bank.example', 'betreff' => '', 'text' => '', 'dateien' => [], 'spam' => ['punkte' => 9, 'spam' => true, 'gruende' => ['typische Spam-Begriffe']]], $qa, time()), 'Spam wird übergeben, nicht verworfen');
check(count(glob(PraxisherzDokumente\Faxen::$austausch . '/anfragen/*_mails-*.json.enc') ?: []) === 1, 'Spam trägt die Kennung „mails“');
file_put_contents("$qa/fedcba9876543210.pdf", file_get_contents(Dokumente::pfad(Dokumente::eins($idFax))) . "\n%anliegen-alt\n");
Anliegen::uebergeben(['von' => 'y@example.org', 'name' => '', 'betreff' => 'Alt', 'text' => 'Text', 'dateien' => [['datei' => 'fedcba9876543210.pdf', 'name' => 'alt.pdf']]], $qa, time());
check(count(glob(Speicher::ordner('anliegen') . '/*', GLOB_ONLYDIR)) === 1 && Anliegen::aufraeumen(time() + 31 * 86400) === 1 && !glob(Speicher::ordner('anliegen') . '/*', GLOB_ONLYDIR), 'liegen gebliebene Anhänge nach 30 Tagen gelöscht');
// ---- Stufe 2: lernender Spamfilter und Virenprüfung (Auftrag des Nutzers 20.12.2026) ----
use PraxisherzDokumente\{Spamfilter, Virenscan};
check(preg_match('/^SPAM_AB = (\d+)/m', (string)file_get_contents(dirname(__DIR__) . '/lib/postabruf.py'), $mm) === 1 && (int)$mm[1] === Spamfilter::SPAM_AB, 'SPAM_AB gleich im Abrufprogramm und im Spamfilter');
$werbung = fn(int $i) => ['von' => "angebot$i@werbung.example.com", 'betreff' => 'Exklusives Angebot Kredit', 'text' => "Sichern Sie sich jetzt den Sofortkredit ohne Schufa. Gewinnspiel Nummer $i, nur heute gratis Bonus abholen.", 'echt' => 'nein'];
$patient = fn(int $i) => ['von' => "person$i@example.org", 'betreff' => 'Rezept und Termin', 'text' => "Guten Tag, ich brauche bitte ein Rezept für mein Blutdruckmittel und einen Termin zur Kontrolle in der Praxis. Vielen Dank, Anfrage $i.", 'echt' => 'ja'];
$mk = Spamfilter::merkmale($werbung(0));
check(count($mk) > 8 && !array_filter($mk, fn($h) => !preg_match('/^[0-9a-f]{12}$/D', $h)) && Spamfilter::merkmale($werbung(0)) === $mk, 'Merkmale sind Prüfwerte und bleiben gleich');
check(Spamfilter::bewerten($mk) === null && Spamfilter::stand() === ['spam' => 0, 'gut' => 0, 'aktiv' => false], 'ohne Gelerntes redet der Filter nicht mit');
$kn = fn(string $art, int $i) => sprintf('20261220_09%02d00_%s-%012x', $i, $art, $i);
for ($i = 1; $i <= Spamfilter::MINDEST; $i++) {
    Spamfilter::merken($kn('mails', $i), Spamfilter::merkmale($werbung($i)));
    check(Spamfilter::lernen($kn('mails', $i), true), "Spam $i gelernt");
    Spamfilter::merken($kn('mail', $i), Spamfilter::merkmale($patient($i)));
    check(Spamfilter::lernen($kn('mail', $i), false), "erwünscht $i gelernt");
}
check(Spamfilter::stand() === ['spam' => Spamfilter::MINDEST, 'gut' => Spamfilter::MINDEST, 'aktiv' => true] && !Spamfilter::lernen($kn('mail', 1), false), 'Stand nach dem Lernen, dieselbe Entscheidung zählt nicht doppelt');
$ws = Spamfilter::bewerten(Spamfilter::merkmale($werbung(99)));
$wg = Spamfilter::bewerten(Spamfilter::merkmale($patient(99)));
check($ws !== null && $ws >= Spamfilter::SICHER_SPAM && $wg !== null && $wg <= Spamfilter::SICHER_GUT, "Werbung wird erkannt ($ws), Anfrage eines Patienten nicht ($wg)");
$an = Spamfilter::anwenden($werbung(99) + ['spam' => ['punkte' => 2, 'spam' => false, 'gruende' => ['viele Links']]], Spamfilter::merkmale($werbung(99)));
check($an['spam'] === ['punkte' => 2 + Spamfilter::PLUS, 'spam' => true, 'gruende' => ['viele Links', 'ähnelt früherem Spam']], 'Gelerntes hebt die Bewertung über die Schwelle: ' . json_encode($an['spam']));
$an = Spamfilter::anwenden($patient(99) + ['spam' => ['punkte' => 6, 'spam' => true, 'gruende' => ['vom Mailanbieter als Spam markiert']]], Spamfilter::merkmale($patient(99)));
check($an['spam']['punkte'] === 6 - Spamfilter::MINUS && $an['spam']['spam'] === false, 'erwünschte Nachricht bleibt trotz Markierung des Anbieters kein Spam');
$roh = (string)file_get_contents($dir . '/daten/spamfilter.json') . implode('', array_map('file_get_contents', glob(Speicher::ordner('anliegen-merkmale') . '/*.json')));
check(!preg_match('/kredit|rezept|example|schufa/i', $roh) && (fileperms($dir . '/daten/spamfilter.json') & 0777) === 0600, 'gespeichert sind nur Prüfwerte, keine Wörter oder Adressen');
// Entscheidung im Telefon geändert: frühere Wertung wird zurückgenommen; Rückmeldungen kommen über den Austauschordner
mkdir(PraxisherzDokumente\Faxen::$austausch . '/spam-lernen', 0770, true);
file_put_contents(PraxisherzDokumente\Faxen::$austausch . '/spam-lernen/a.json', json_encode(['kennung' => $kn('mails', 1), 'spam' => false]));
file_put_contents(PraxisherzDokumente\Faxen::$austausch . '/spam-lernen/b.json', json_encode(['kennung' => '../x', 'spam' => true]));
file_put_contents(PraxisherzDokumente\Faxen::$austausch . '/spam-lernen/c.json', json_encode(['kennung' => $kn('mail', 2), 'spam' => 'ja']));
check(Spamfilter::rueckmeldungen() === 1 && !glob(PraxisherzDokumente\Faxen::$austausch . '/spam-lernen/*.json') && Spamfilter::stand() === ['spam' => Spamfilter::MINDEST - 1, 'gut' => Spamfilter::MINDEST + 1, 'aktiv' => false],
    'Rückmeldung „Kein Spam“ nimmt die frühere Wertung zurück: ' . json_encode(Spamfilter::stand()));
// Übergabe merkt die Merkmale unter der Kennung des Anliegens
check(!Virenscan::bereit() || true, 'Virenprüfung ist freiwillig');
Virenscan::$programm = [];
check(!Virenscan::bereit() && Virenscan::art() === '' && Virenscan::pruefen(__FILE__) === 'fehler', 'ohne ClamAV keine Prüfung');
file_put_contents("$dir/scanner.sh", "#!/bin/sh\nfor letzte; do :; done\ngrep -q VIRUS-TEST-MUSTER \"\$letzte\" && exit 1\nexit 0\n");
Virenscan::$programm = ['/bin/sh', "$dir/scanner.sh"];
file_put_contents("$qa/aaaaaaaaaaaaaaaa.pdf", file_get_contents(Dokumente::pfad(Dokumente::eins($idFax))) . "\n%sauber\n");
file_put_contents("$qa/bbbbbbbbbbbbbbbb.pdf", file_get_contents(Dokumente::pfad(Dokumente::eins($idFax))) . "\n%VIRUS-TEST-MUSTER\n");
check(Virenscan::bereit() && Virenscan::pruefen("$qa/aaaaaaaaaaaaaaaa.pdf") === 'sauber' && Virenscan::pruefen("$qa/bbbbbbbbbbbbbbbb.pdf") === 'virus' && Virenscan::stand()['zahl'] === 1, 'Virenprüfung mit nachgestelltem Programm');
foreach (glob(PraxisherzDokumente\Faxen::$austausch . '/anfragen/*.json.enc') ?: [] as $f) unlink($f);
check(Anliegen::uebergeben(['von' => 'max@example.org', 'name' => 'Max Mustermann', 'betreff' => 'Unterlagen', 'text' => 'Anbei zwei Dateien.',
    'dateien' => [['datei' => 'aaaaaaaaaaaaaaaa.pdf', 'name' => 'Plan.pdf'], ['datei' => 'bbbbbbbbbbbbbbbb.pdf', 'name' => 'Rechnung.pdf']], 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]], $qa, time()), 'Nachricht mit befallenem Anhang übergeben');
$enc = glob(PraxisherzDokumente\Faxen::$austausch . '/anfragen/*_mails-*.json.enc') ?: [];
check(count($enc) === 1 && !is_file("$qa/bbbbbbbbbbbbbbbb.pdf"), 'Virus: Nachricht als Spam gekennzeichnet, befallene Datei gelöscht');
$e = json_decode((string)file_get_contents($enc[0]), true);
openssl_private_decrypt(base64_decode($e['ek']), $sk, $tk, OPENSSL_PKCS1_OAEP_PADDING);
$pl = json_decode((string)openssl_decrypt(base64_decode($e['ct']), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, base64_decode($e['iv']), base64_decode($e['tag']), 'praxisherz-vorgang-v2'), true)['payload'];
check($pl['viren'] === ['Rechnung.pdf'] && array_column($pl['anhaenge'], 'name') === ['Plan.pdf'] && $pl['spam']['spam'] === true && $pl['spam']['gruende'][0] === 'Virus im Anhang', 'Anliegen nennt den befallenen Anhang nur mit Namen: ' . json_encode($pl['spam']));
$kv = basename($enc[0], '.json.enc');
// Prüfung gelingt gerade nicht: Nachricht wartet im Postfach; nach der Wartezeit kommt sie mit Kennzeichen
Virenscan::$programm = ['/bin/sh', '-c', 'exit 2'];
$vn = ['von' => 'max@example.org', 'betreff' => 'Plan', 'text' => 'Anbei.', 'dateien' => [['datei' => 'cccccccccccccccc.pdf', 'name' => 'Plan.pdf']], 'spam' => ['punkte' => 0, 'spam' => false, 'gruende' => []]];
file_put_contents("$qa/cccccccccccccccc.pdf", file_get_contents(Dokumente::pfad(Dokumente::eins($idFax))) . "\n%warten\n");
$vi = null;
check(!Anliegen::uebergeben($vn, $qa, time(), $vi) && $vi === null && is_file("$qa/cccccccccccccccc.pdf"), 'ungeprüfter Anhang: nicht übergeben');
$vj = json_decode(file_get_contents(Speicher::$data . '/viren.json'), true);
foreach ($vj['wartet'] as &$vz) $vz -= 1900;
unset($vz);
file_put_contents(Speicher::$data . '/viren.json', json_encode($vj));
check(Anliegen::uebergeben($vn, $qa, time(), $vi) && ($vi['anhaenge'][0]['ungeprueft'] ?? false) === true && $vj['zahl'] === 2, 'nach der Wartezeit gekennzeichnet übergeben: ' . json_encode($vi['anhaenge'] ?? null));
// Mehrere Anhänge warten gemeinsam; hängt der Dienst, prüft ein Lauf nur einmal
foreach (['dddddddddddddddd', 'eeeeeeeeeeeeeeee'] as $i => $vd) file_put_contents("$qa/$vd.pdf", file_get_contents(Dokumente::pfad(Dokumente::eins($idFax))) . "\n%zwei$i\n");
$vn['dateien'] = [['datei' => 'dddddddddddddddd.pdf', 'name' => 'A.pdf'], ['datei' => 'eeeeeeeeeeeeeeee.pdf', 'name' => 'B.pdf']];
$valt = static function (): void {
    $j = json_decode(file_get_contents(Speicher::$data . '/viren.json'), true);
    $j['wartet'] = array_map(static fn(int $z): int => $z - 1900, $j['wartet']);
    file_put_contents(Speicher::$data . '/viren.json', json_encode($j));
};
check(!Anliegen::uebergeben($vn, $qa, time(), $vi), 'zwei Anhänge warten');
$valt();
check(Anliegen::uebergeben($vn, $qa, time(), $vi) && array_column($vi['anhaenge'], 'ungeprueft') === [true, true], 'beide zugleich nach einer Wartezeit angenommen');
file_put_contents("$qa/ffffffffffffffff.pdf", "%PDF-1.4\n%haengt\n");
Virenscan::$programm = ['/bin/sh', '-c', 'echo x >> "$0"; exit 0', "$dir/aufrufe"];
Virenscan::$haengt = true;
check(Virenscan::annehmen("$qa/ffffffffffffffff.pdf") === 'spaeter' && !is_file("$dir/aufrufe"), 'Dienst hängt: in diesem Lauf nicht noch einmal warten');
$valt();
check(Virenscan::annehmen("$qa/ffffffffffffffff.pdf") === 'sauber' && is_file("$dir/aufrufe"), 'nach der Wartezeit wird wirklich geprüft');
Virenscan::$haengt = false;
check(is_file(Speicher::ordner('anliegen-merkmale') . "/$kv.json") && Spamfilter::lernen($kv, true), 'Merkmale der übergebenen Nachricht liegen zum Lernen bereit');
Virenscan::$programm = null;
// „Patient anrufen“: erste Telefonnummer aus dem Patientenverzeichnis, sonst Handy; ohne zugeordneten Patienten keine
$pt = new ReflectionMethod(PraxisherzDokumente\Ansicht::class, 'patientTelefon');
PraxisherzDokumente\Patientenpost::$verzeichnis = static fn(array $p): ?array => $p['nachname'] === 'Mustermann' ? ['telefone' => ['030 123 456-7'], 'handy' => '+4915112345678'] : null;
$pd = ['p_nachname' => 'Mustermann', 'p_vorname' => 'Max', 'p_geb' => '1970-01-01', 'p_nummer' => '42', 'p_stand' => 'gefunden'];
check($pt->invoke(null, $pd) === '0301234567' && $pt->invoke(null, ['p_stand' => 'ki'] + $pd) === '' && $pt->invoke(null, ['p_nachname' => 'Beispiel'] + $pd) === '', 'Telefonnummer des Patienten zum Anrufen');
PraxisherzDokumente\Patientenpost::$verzeichnis = null;

// --- Titel von Hand (Entwurf Dokumente A): geht vor Benennung, Regeln und KI; der Dateiname bleibt ---
$ti = Dokumente::anlegen('fax', dk_text_pdf([['Praxis Dr. Beispiel', 'Bericht zum Titel von Hand', 'Mit genug Text, damit nichts erkannt werden muss.']]), '+4930555777');
Dokumente::setzen($ti, ['status' => 'offen', 'art' => 'facharzt', 'absender' => 'Praxis Dr. Beispiel', 'datum' => '2026-12-01', 'betreff' => 'Kontrolle']);
$vorschlag = Dokumente::titel(Dokumente::eins($ti));
$datei = Dokumente::dateiname(Dokumente::eins($ti));
Dokumente::titelSpeichern($ti, "  Echo   ohne\nBefund ", 'Anna Muster');
check(Dokumente::titel(Dokumente::eins($ti)) === 'Echo ohne Befund' && Dokumente::dateiname(Dokumente::eins($ti)) === $datei, 'Titel von Hand, Dateiname unverändert: ' . Dokumente::titel(Dokumente::eins($ti)));
Dokumente::angabenSpeichern($ti, ['art' => 'krankenhaus', 'absender' => 'Klinikum Beispielstadt', 'datum' => '2026-12-02', 'betreff' => 'Anders', 'zusammenfassung' => ''], 'Anna Muster');
Wissen::anwenden($ti, true);
check(Dokumente::titel(Dokumente::eins($ti)) === 'Echo ohne Befund' && str_contains(Akte::eintragText(Dokumente::eins($ti)), 'Echo ohne Befund'), 'Titel von Hand bleibt und steht im Akteneintrag');
check(count(array_filter(Dokumente::liste('offen', 'echo ohne'), fn($x) => (int)$x['id'] === $ti)) === 1, 'Suche findet den Titel von Hand');
Dokumente::titelSpeichern($ti, '', 'Anna Muster');
check(Dokumente::titel(Dokumente::eins($ti)) !== $vorschlag && Dokumente::eins($ti)['titel_hand'] === '', 'leer = wieder der Vorschlag');
Dokumente::titelSpeichern($ti, Dokumente::titelVorschlag(Dokumente::eins($ti)), 'Anna Muster');
check(Dokumente::eins($ti)['titel_hand'] === '', 'der Vorschlag selbst wird nicht als eigener Titel gemerkt');
Dokumente::titelSpeichern($ti, str_repeat('ä', 400), 'Anna Muster');
check(mb_strlen(Dokumente::titel(Dokumente::eins($ti))) <= Dokumente::TITEL_MAX, 'Titel begrenzt');

// --- Dringendes bleibt unter „Zu vidieren“, bis es ärztlich gesehen ist (Entscheidung des Nutzers 21.12.2026) ---
Speicher::setzen('dringend_arzt', '1');
$zuSehen = fn(string $wer = 'erika') => array_map(fn($x) => (int)$x['id'], Dokumente::liste('vidieren', '', $wer));
Dokumente::setzen($ti, ['dringend' => 1, 'status' => 'offen']);
check(in_array($ti, $zuSehen(), true), 'dringend: unter „Zu vidieren“');
$zahlV = Dokumente::zahlen('erika')['vidieren'];
Dokumente::erledigen($ti, 'Anna Muster');
check(in_array($ti, $zuSehen(), true) && Dokumente::zahlen('erika')['vidieren'] === $zahlV && Dokumente::dringendOffen(Dokumente::eins($ti)), 'erledigt, aber ungesehen: bleibt unter „Zu vidieren“');
Speicher::setzen('aufbewahren', '1');
Dokumente::aufraeumen(time() + 40 * 86400);
check(Dokumente::eins($ti) !== null, 'Aufräumen lässt Ungesehenes liegen');
Dokumente::vidieren($ti, '', $erika);
check(!in_array($ti, $zuSehen(), true) && Dokumente::eins($ti)['status'] === 'erledigt', 'nach „Gesehen“ weg, Dokument bleibt erledigt');
// Ein Vermerk öffnet das schon erledigte Dokument wieder, sonst erführe die Anmeldung nichts davon
$inOffen = fn() => in_array($ti, array_map(fn($x) => (int)$x['id'], Dokumente::liste('offen')), true);
check(!$inOffen(), 'ohne Vermerk nicht in „Offen“');
Dokumente::setzen($ti, ['vidiert_zeit' => 0]);
Dokumente::vidieren($ti, 'Patient anrufen', $erika);
$d = Dokumente::eins($ti);
check($d['status'] === 'vidiert' && (int)$d['erledigt'] === 0 && $d['erledigt_von'] === '' && $d['vidiert_notiz'] === 'Patient anrufen' && $inOffen() && str_contains(json_encode(Dokumente::verlauf($ti), JSON_UNESCAPED_UNICODE), 'wieder offen'), 'mit Vermerk wieder in „Offen“');
Dokumente::setzen($ti, ['vidiert_zeit' => 0, 'status' => 'erledigt', 'erledigt' => time(), 'abgelegt' => time()]);
Dokumente::vidieren($ti, 'Nur ablegen', $erika);
check(Dokumente::eins($ti)['status'] === 'erledigt', '„Nur ablegen“ an einem abgelegten Dokument: nichts mehr zu tun');
// Dringend und jemand anderem vorgelegt: jede Ärztin darf „Gesehen“ drücken
$hansP = ['login' => 'hans', 'name' => 'Dr. med. Hans Muster'];
Dokumente::setzen($ti, ['vidiert_zeit' => 0, 'vidiert_notiz' => '', 'status' => 'offen', 'erledigt' => 0, 'abgelegt' => 0]);
Dokumente::anArzt($ti, 'erika', 'Bitte ansehen', $anna, $personen);
check(in_array($ti, $zuSehen('hans'), true), 'dringend steht auch bei Hans');
Dokumente::vidieren($ti, '', $hansP);
check(Dokumente::eins($ti)['status'] === 'arzt' && !in_array($ti, $zuSehen('hans'), true) && in_array($ti, $zuSehen(), true), 'ohne Vermerk bleibt es bei Erika liegen');
Dokumente::setzen($ti, ['vidiert_zeit' => 0]);
Dokumente::vidieren($ti, 'Termin vereinbaren', $hansP);
check(Dokumente::eins($ti)['status'] === 'vidiert' && Dokumente::eins($ti)['vidiert_name'] === 'Dr. med. Hans Muster', 'mit Vermerk zurück an die Anmeldung');
Dokumente::setzen($ti, ['vidiert_zeit' => 0, 'status' => 'arzt', 'arzt' => 'erika']);
Speicher::setzen('dringend_arzt', '');
wirft(fn() => Dokumente::vidieren($ti, 'x', $hansP), 'abgeschaltet: nur die gewählte Ärztin');
Speicher::setzen('dringend_arzt', '1');
Dokumente::setzen($ti, ['vidiert_zeit' => 0, 'vidiert_notiz' => '', 'status' => 'erledigt', 'erledigt' => time()]);
Speicher::setzen('dringend_ab', (string)(time() + 3600));
check(!in_array($ti, $zuSehen(), true), 'vor dem Update Erledigtes kommt nicht zurück');
Speicher::setzen('dringend_ab', '0');
Dokumente::setzen($ti, ['dringend' => 0]);
Speicher::setzen('aufbewahren', '0');

// --- Aufbereitung: viel Fehlertext, Zeitgrenze, höchstens drei Anläufe ---
$pr = new ReflectionMethod(Verarbeitung::class, 'programm');
$beginn = microtime(true);
$pr->invoke(null, ['/bin/sh', '-c', 'i=0; while [ $i -lt 4000 ]; do echo "Fehlerzeile mit etwas laengerem Text zum Fuellen der Leitung" >&2; i=$((i+1)); done; echo fertig'], 20);
check(microtime(true) - $beginn < 10, 'viel Fehlertext blockiert nicht');
$beginn = microtime(true);
try { $aus = $pr->invoke(null, ['/bin/sleep', '30'], 1); } catch (\Throwable $e) { $aus = $e; }
check(microtime(true) - $beginn < 8, 'hängendes Programm wird abgebrochen');
$tv = Dokumente::anlegen('scan', dk_text_pdf([['Dokument, dessen Aufbereitung immer wieder abbricht, mit genug Text fuer die Suche.']]), 'x');
Dokumente::setzen($tv, ['versuche' => Verarbeitung::VERSUCHE_MAX]);
Verarbeitung::aufbereiten($tv);
check(in_array(Dokumente::eins($tv)['status'], ['offen', 'lesen'], true), 'nach drei Anläufen ohne Aufbereitung in den Posteingang');
// Nicht lesbare Scans: sichtbar, ansehen, noch einmal einlesen, löschen; alte Vorschaubilder verschwinden
$sf = Verarbeitung::scanFehler();
check(count($sf) >= 1 && is_file(Verarbeitung::scanFehlerPfad($sf[0]['name'])), 'nicht lesbarer Scan steht in der Liste');
wirft(fn() => Verarbeitung::scanFehlerPfad('../dokumente.db'), 'Pfad außerhalb');
Verarbeitung::scanFehlerWeg($sf[0]['name'], false);
check(count(Verarbeitung::scanFehler()) === count($sf) - 1, 'Scan gelöscht');
file_put_contents(Speicher::ordner('vorschau') . '/alt.png', 'x'); touch(Speicher::ordner('vorschau') . '/alt.png', time() - 2 * 86400 - 60);
file_put_contents(Speicher::ordner('vorschau') . '/neu.png', 'x'); touch(Speicher::ordner('vorschau') . '/neu.png', time() - 2 * 86400 + 600);
check(Verarbeitung::vorschauAufraeumen() >= 1 && !is_file(Speicher::ordner('vorschau') . '/alt.png') && is_file(Speicher::ordner('vorschau') . '/neu.png'), 'nach zwei Tagen weg, vorher nicht');
// Je Seite das kleinere Format: Text bleibt PNG, ein verrauschter Scan wird JPEG
$fein = Dokumente::anlegen('scan', dk_text_pdf([['Digital erzeugter Brief']]), 'digital.pdf');
$rausch = imagecreatetruecolor(1240, 1754);
for ($y = 0; $y < 1754; $y += 2) for ($x = 0; $x < 1240; $x += 2) { $g = random_int(200, 255); imagefilledrectangle($rausch, $x, $y, $x + 1, $y + 1, ($g << 16) | ($g << 8) | $g); }
ob_start(); imagepng($rausch); $rauschPdf = Verarbeitung::alsPdf((string)ob_get_clean());
$grob = Dokumente::anlegen('scan', $rauschPdf, 'rauschen.pdf');
foreach ([$fein, $grob] as $x) Dokumente::setzen($x, ['status' => 'offen', 'seiten' => 1]);
check(Verarbeitung::bildArt(Verarbeitung::seitenbild(Dokumente::eins($fein), 1)) === 'image/png' && glob("$dir/daten/vorschau/$fein-1-*.png") && Verarbeitung::bildArt(Verarbeitung::seitenbild(Dokumente::eins($grob), 1)) === 'image/jpeg' && glob("$dir/daten/vorschau/$grob-1-*.jpg"), 'kleineres Format je Seite');
// Beim Erledigen sind die Bilder dieses Dokuments sofort weg, die PDF und andere Bilder bleiben; beim Ansehen entstehen sie neu
Dokumente::erledigen($grob, 'Anna Muster');
check(!glob("$dir/daten/vorschau/$grob-*") && glob("$dir/daten/vorschau/$fein-1-*") && is_file(Dokumente::pfad(Dokumente::eins($grob))) && Verarbeitung::seitenbild(Dokumente::eins($grob), 1) !== '', 'erledigt: Seitenbilder weg, Dokument bleibt');

// --- Texterkennung: Seite für Seite, Bilder im Arbeitsspeicher, danach nirgends Reste; ohne Arbeitsspeicher dasselbe Ergebnis ---
$zweiSeiten = dk_zusammen("$dir/arbeit", [Verarbeitung::alsPdf(dk_scan_png("$dir/arbeit", DK_BRIEF_KLINIK)), Verarbeitung::alsPdf(dk_scan_png("$dir/arbeit", DK_BRIEF_FACHARZT, 90))]);
$lesen = static function () use ($dir, $zweiSeiten): array { file_put_contents("$dir/lesen.pdf", $zweiSeiten); return [...Verarbeitung::erkennen("$dir/lesen.pdf", true), Verarbeitung::text("$dir/lesen.pdf")]; };
$platte = $lesen();
check(substr_count($platte[0], "\n\f\n") === 1 && $platte[1] === 1 && $platte[2] && preg_match('/Kolonkarzinom.*\f.*Echokardiographie/s', $platte[0]) === 1 && preg_match('/Kolonkarzinom.*Echokardiographie/s', $platte[3]) === 1, 'zwei Seiten, eine gedreht: ' . json_encode($platte));
check(!glob("$dir/daten/arbeit/*/*"), 'keine Zwischenbilder übrig');
if (is_writable('/dev/shm') && stat('/dev/shm')['dev'] !== stat("$dir/daten")['dev']) {
    Verarbeitung::$ram = '/dev/shm/dokumente-test-' . bin2hex(random_bytes(4));
    mkdir(Verarbeitung::$ram, 0700);
    check($lesen() === $platte && array_diff(scandir(Verarbeitung::$ram), ['.', '..']) === [], 'im Arbeitsspeicher dasselbe Ergebnis, danach leer');
    rmdir(Verarbeitung::$ram);
}
// Ein Ordner auf derselben Platte ist kein Arbeitsspeicher; eine beschädigte Datei bleibt, wie sie ist
Verarbeitung::$ram = "$dir/daten/arbeit";
check((new ReflectionMethod(Verarbeitung::class, 'ram'))->invoke(null) === '', 'nur ein eingehängter Arbeitsspeicher zählt');
Verarbeitung::$ram = null;
file_put_contents("$dir/kaputt.pdf", "%PDF-1.4\nnichts");
wirft(fn() => Verarbeitung::erkennen("$dir/kaputt.pdf", true), 'nicht lesbar');
check(file_get_contents("$dir/kaputt.pdf") === "%PDF-1.4\nnichts" && !glob("$dir/daten/arbeit/*/*"), 'beschädigte Datei unverändert');

// --- 14 Tage nur mit bestätigter Annahme durch T2med und nur, wenn nichts mehr auf das Dokument verweist ---
$wahl = Speicher::eigen('aufbewahren') ? Speicher::wert('aufbewahren') : null;
Speicher::vergessen('aufbewahren');
check(Speicher::fristBisher('aufbewahren') === null, 'nichts eingestellt');
$vor = static fn(int $tage): int => time() - $tage * 86400;
$fall = static function (string $name, array $felder = []) use ($vor): int {
    $id = Dokumente::anlegen('scan', dk_text_pdf([['Aufbewahrung ' . $name]]), $name);
    Dokumente::setzen($id, $felder + ['status' => 'erledigt', 'erledigt' => $vor(15), 'dok_ok' => 1, 'dok_bestaetigt' => $vor(15), 'abgelegt' => $vor(15)]);
    return $id;
};
$weg = $fall('bestätigt');
$bleibt = ['frisch' => $fall('frisch', ['erledigt' => $vor(13)]), 'GDT' => $fall('gdt', ['dok_bestaetigt' => 0]), 'nie abgelegt' => $fall('nie', ['dok_ok' => 0, 'dok_bestaetigt' => 0, 'abgelegt' => 0]), 'ungeklärt' => $fall('unklar', ['akte_unklar' => 'eintrag_ok|5|1']),
    'wieder offen' => $fall('offen', ['status' => 'offen']), 'Frist' => $fall('frist', ['frist' => date('Y-m-d', time() + 86400)]), 'dringend' => $fall('dringend', ['dringend' => 1, 'vidiert_zeit' => 0])];
foreach (['Aufgabe', 'Fax', 'Erinnerung', 'Mitteilung', 'Übergabe', 'gleich'] as $n) $bleibt[$n] = $fall($n);
$pdo = Speicher::pdo();
Dokumente::aufgabeNeu($bleibt['Aufgabe'], 'Termin vereinbaren', '', '', $anna, $personen);
$pdo->exec("INSERT INTO faxe (status, quelle, titel, datei, erstellt, fertig, weg, dokument) VALUES ('gesendet', 'dokument', 'x', 'x.pdf', " . time() . ', ' . time() . ", 'fax', {$bleibt['Fax']})");
$pdo->exec("INSERT INTO erinnerungen (kennung, dokument, anlass, termin, patient, wer, zeit) VALUES ('auf-1', {$bleibt['Erinnerung']}, 'Kontrolle', '2027-06-01', 'x', 'anna', 1)");
$pdo->exec("INSERT INTO mitteilungen (dokument, weg, wer, zeit) VALUES ({$bleibt['Mitteilung']}, 'sms', 'anna', 1)");
$pdo->exec("INSERT INTO uebergaben (kennung, dokument, art, teile, zeit) VALUES ('auf-2', {$bleibt['Übergabe']}, 'nochmal', 'dok_ok', " . time() . ')');
$fall('verweist', ['status' => 'offen', 'gleich' => $bleibt['gleich']]);
$datei = Dokumente::pfad(Dokumente::eins($weg));
Dokumente::aufraeumen();
check(Dokumente::eins($weg) === null && !is_file($datei), 'nach 14 Tagen gelöscht, wenn T2med es angenommen hat');
foreach ($bleibt as $n => $id) check(Dokumente::eins($id) !== null && is_file(Dokumente::pfad(Dokumente::eins($id))), "$n: bleibt über 14 Tage");
foreach (['GDT', 'nie abgelegt', 'Fax'] as $n) Dokumente::setzen($bleibt[$n], ['erledigt' => $vor(31)]);
Dokumente::aufraeumen();
check(Dokumente::eins($bleibt['GDT']) === null && Dokumente::eins($bleibt['nie abgelegt']) === null && Dokumente::eins($bleibt['Fax']) === null && Dokumente::eins($bleibt['Erinnerung']) !== null, 'alles andere nach 30 Tagen');
$auskunft = static fn(): array => array_column(PraxisherzDokumente\Auskunft::sammeln()['fristen'], 'nach', 'was');
check($auskunft()['Erledigte Dokumente, deren Annahme T2med bestätigt hat'] === '14 Tagen' && $auskunft()['Alle anderen erledigten Dokumente'] === '30 Tagen', 'Übersicht nennt beide Fristen');
// Die eigene Einstellung der Praxis geht vor, auch „nie“
foreach (['0', '30', '90'] as $t) {
    Speicher::setzen('aufbewahren', $t);
    $e = $fall('eigene Frist ' . $t);
    Dokumente::aufraeumen();
    check(Dokumente::eins($e) !== null, "eigene Frist $t geht vor");
}
check($auskunft()['Erledigte Dokumente, deren Annahme T2med bestätigt hat'] === '90 Tagen' && $auskunft()['Alle anderen erledigten Dokumente'] === '90 Tagen', 'frühere eigene Frist gilt für beide Zeilen');
if ($wahl === null) Speicher::vergessen('aufbewahren'); else Speicher::setzen('aufbewahren', $wahl);
check(!array_key_exists('text', Dokumente::liste('', '', '')[0]), 'Listen ohne den erkannten Text');
// Reste abgebrochener Läufe: nach einem Tag weg, auch mit Unterordnern; ein Ordner mit frischer Datei und Ziele von Verweisen bleiben
$arbeit = Speicher::ordner('arbeit');
foreach (glob("$arbeit/*") ?: [] as $f) is_dir($f) ? array_map('unlink', glob("$f/*") ?: []) && rmdir($f) : unlink($f);
mkdir("$arbeit/alt/tief", 0700, true); mkdir("$arbeit/halb"); mkdir("$dir/fremd");
foreach (["$arbeit/alt/tief/a.png", "$arbeit/halb/alt.png", "$arbeit/lose.pdf", "$dir/fremd/bleibt.pdf"] as $f) { file_put_contents($f, 'x'); touch($f, time() - 90000); }
symlink("$dir/fremd", "$arbeit/alt/verweis");
exec('touch -h -d "2 days ago" ' . escapeshellarg("$arbeit/alt/verweis"));
file_put_contents("$arbeit/halb/neu.png", 'x');
foreach (["$arbeit/alt/tief", "$arbeit/alt", "$arbeit/halb"] as $f) touch($f, time() - 90000);
check(Verarbeitung::resteEntfernen() === 2 && array_values(array_diff(scandir($arbeit), ['.', '..'])) === ['halb'] && is_file("$dir/fremd/bleibt.pdf"), 'Reste entfernt: ' . json_encode(scandir($arbeit)));
// --- „Kollegin fehlt“: Aufgaben und Vorlagen übernehmen, rückgängig ---
$heute = date('Y-m-d');
$kb = Dokumente::anlegen('scan', dk_text_pdf([['Kollegin fehlt, erstes Dokument']]), '');
$kb2 = Dokumente::anlegen('scan', dk_text_pdf([['Kollegin fehlt, zweites Dokument']]), '');
$fehlt = function (array $wer) use ($dir, $heute): void { file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => $heute, 'bis' => $heute, 'tage' => [$heute => $wer]])); PraxisherzDokumente\Vertretung::vergessen(); };
Speicher::pdo()->exec("UPDATE aufgaben SET erledigt = 1 WHERE erledigt = 0");
Speicher::pdo()->exec("UPDATE dokumente SET status = 'offen' WHERE status = 'arzt' OR id IN ($kb, $kb2)");
$rMfa = ['eingang' => true, 'vidieren' => false, 'fax' => true, 'admin' => false];
$rArzt = ['eingang' => false, 'vidieren' => true, 'fax' => false, 'admin' => false];
$carla = ['login' => 'carla', 'name' => 'Carla Muster'];
$ida = ['login' => 'ida', 'name' => 'Dr. med. Ida Beispiel'];
$vier = [['login' => 'carla', 'name' => 'Carla Muster', 'gruppen' => ['MFA'], 'admin' => false, 'rechte' => ['eingang'], 'farbe' => 5], ...$drei];
Dokumente::aufgabeNeu($kb, 'Befund anfordern', 'anna', '', $carla, $vier);
Dokumente::aufgabeNeu($kb2, 'Termin vereinbaren', 'anna', $heute, $carla, $vier);
Dokumente::aufgabeNeu($kb2, 'Später nachfragen', 'anna', date('Y-m-d', time() + 5 * 86400), $carla, $vier);
Dokumente::anArzt($kb, 'erika', '', $carla, $vier);
Dokumente::aufgabeNeu($kb, 'Rezept vorbereiten', 'erika', '', $carla, $vier);
use PraxisherzDokumente\Uebernahme;
check(Uebernahme::offen('carla', $rMfa, $vier) === [], 'alle da: keine Zeile');
$fehlt(['anna', 'erika']);
$o = Uebernahme::offen('carla', $rMfa, $vier);
check(array_keys($o) === ['anna', 'erika'] && count($o['anna']['aufgaben']) === 2 && $o['erika']['vorlagen'] === [] && $o['erika']['vertretung'] === 1 && count($o['erika']['aufgaben']) === 1, 'MFA: fällige Aufgaben ja, Vorlagen nur als Hinweis: ' . json_encode($o));
check(Uebernahme::offen('anna', $rMfa, $vier) !== [] && !isset(Uebernahme::offen('anna', $rMfa, $vier)['anna']), 'nie die eigene Zeile');
check(Uebernahme::offen('carla', ['eingang' => false, 'vidieren' => false, 'fax' => true, 'admin' => false], $vier) === [], 'wer nur faxt, sieht nichts');
check(Uebernahme::offen('ida', $rArzt, $vier)['erika']['vorlagen'] === [$kb] && Uebernahme::offen('hans', $rArzt, $vier)['erika']['vorlagen'] === [], 'Vorlage nur für die eingetragene Vertretung (ida)');
PraxisherzDokumente\Vertretung::$aerzte = ['erika', 'hans'];      // ida hat kein Konto (oder das Recht) mehr
check(Uebernahme::offen('hans', $rArzt, $vier)['erika']['vorlagen'] === [$kb] && PraxisherzDokumente\Vertretung::sieht('hans', 'erika'), 'Vertretung ohne Konto: alle Ärzte sehen die Vorlage');
PraxisherzDokumente\Vertretung::$aerzte = ['erika', 'hans', 'ida'];
$m = Uebernahme::melden('carla', $rMfa, $vier, '/dokumente');
check($m[0] === ['login' => 'anna', 'text' => '2 Dokument-Aufgaben', 'zahl' => 2, 'link' => '/dokumente/#uebernehmen-anna'] && $m[1]['zahl'] === 1, 'Feld uebernehmen: ' . json_encode($m));
check(Uebernahme::melden('ida', $rArzt, $vier, '/dokumente')[1] === ['login' => 'erika', 'text' => '1 Dokument-Aufgabe und 1 Vorlage', 'zahl' => 2, 'link' => '/dokumente/vidieren#uebernehmen-erika'], 'Ärztin: Aufgabe und Vorlage');
check(!str_contains(json_encode([$m, $o], JSON_UNESCAPED_UNICODE), 'Mustermann'), 'keine Patientendaten');
wirft(fn() => Uebernahme::uebernehmen('hans', $carla, $rMfa, $vier), 'wer da ist, dem wird nichts abgenommen');
check(Uebernahme::uebernehmen('anna', $carla, $rMfa, $vier) === 2 && count(array_filter(Dokumente::aufgabenOffen('carla'), fn($x) => $x['fuer'] === 'carla' && $x['fuer_name'] === 'Carla Muster')) === 2, 'Aufgaben übernommen');
wirft(fn() => Uebernahme::uebernehmen('anna', $ida, $rArzt, $vier), 'zweiter Klick einer anderen Person: nichts mehr da');
check(Uebernahme::uebernehmen('erika', $carla, $rMfa, $vier) === 1 && Dokumente::eins($kb)['arzt'] === 'erika', 'MFA übernimmt nie die ärztliche Vorlage');
$l = Uebernahme::letzte('carla');
check(count($l) === 2 && $l[1]['name'] === 'Anna Muster' && $l[1]['text'] === '2 Aufgaben' && Uebernahme::letzte('ida') === [] && Uebernahme::letzte('carla', time() + 1000) === [], 'Zeile mit Rückgängig nur für einen selbst und nur eine Viertelstunde: ' . json_encode($l));
wirft(fn() => Uebernahme::zurueck($l[1]['id'], $ida), 'fremde Übernahme nicht rückgängig');
$eine = (int)Speicher::pdo()->query("SELECT id FROM aufgaben WHERE text = 'Befund anfordern'")->fetchColumn();
Dokumente::aufgabeErledigt($eine, true, 'Carla Muster');
check(Uebernahme::zurueck($l[1]['id'], $carla) === 1 && count(Uebernahme::offen('ida', $rArzt, $vier)['anna']['aufgaben']) === 1, 'rückgängig: nur, was noch offen ist');
wirft(fn() => Uebernahme::zurueck($l[1]['id'], $carla), 'nur einmal rückgängig');
check(Uebernahme::uebernehmen('erika', $ida, $rArzt, $vier) === 1 && Dokumente::eins($kb)['arzt'] === 'ida' && Dokumente::eins($kb)['arzt_name'] === 'Dr. med. Ida Beispiel', 'Vertretung übernimmt die Vorlage');
check(Uebernahme::zurueck(Uebernahme::letzte('ida')[0]['id'], $ida) === 1 && Dokumente::eins($kb)['arzt'] === 'erika', 'Vorlage zurück');
check(str_contains(json_encode(Dokumente::bearbeitung(Dokumente::eins($kb)), JSON_UNESCAPED_UNICODE), 'Vorlage von Dr. med. Erika Beispiel übernommen'), 'steht in der Bearbeitung');
$melden([]);
Dokumente::zurueckholen($kb, 'Carla Muster');

echo "dokumente: Fachlogik ok\n";
