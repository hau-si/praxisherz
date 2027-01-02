<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Antworttexte (SMS mit Platzhaltern je Art) und Akteneintrag in T2med (Aufruf aus der Akte, Patient prüfen, Eintrag schreiben).
// T2med ist nachgestellt. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Akte, Anlage, Ansicht, Antworttexte, Karte, Sms, T2med, Vorgaenge};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-antworten-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
// Namen in SMS stehen nur mit der Einstellung der Praxis (Praxis → Texte und Signatur, „Was Nachrichten nennen dürfen“); die meisten Prüfungen hier laufen mit ihr
const NAMEN = ['texte' => ['nennen' => ['name']]];
mkdir("$dir/verbindungen", 0700);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(NAMEN));
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
$praxis = ['name' => 'Praxis Dr. med. Erika Beispiel', 'contact' => 'Tel. 01234 56789 · praxis@example.org'];

// ---- Antworttexte ----
$GLOBALS['tf_test_modul'] = $k;
check(Antworttexte::kuerzel() === 'TEL' && count(Antworttexte::liste('sms')) === 10 && array_column(Antworttexte::liste('mail'), 'titel') === ['Bitte zurückrufen', 'Erledigt', 'Bitte Termin vereinbaren', 'Karte fehlt'], 'Texte der Basis je Weg: ' . json_encode(array_column(Antworttexte::liste('mail'), 'titel'), JSON_UNESCAPED_UNICODE));
$rezept = ['id' => 'r1', 'typ' => 'rezeptbestellung', 'daten' => ['quelle' => 'homepage', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '01.02.1960',
    'telefon' => '0170 1234567', 'medikamente' => "Ramipril – 5 mg N3\nMetformin – 1000 mg", 'abgabe' => 'E-Rezept auf die Versichertenkarte'], 'stand' => Vorgaenge::stand('r1')];
$fuer = Antworttexte::fuer($rezept, $praxis);
check(array_column($fuer, 'titel') === ['E-Rezept auf der Karte', 'Rezept versandt', 'Rezept zum Abholen', 'Bitte zurückrufen', 'Erledigt', 'Bitte Termin vereinbaren'], 'Rezept: eigene Art zuerst, dann alle: ' . json_encode(array_column($fuer, 'titel')));
check($fuer[0]['text'] === 'Guten Tag Max Mustermann, Ihr E-Rezept liegt auf Ihrer Versichertenkarte und kann in jeder Apotheke eingelöst werden. Ihre Praxis Dr. med. Erika Beispiel', 'eingesetzt: ' . $fuer[0]['text']);
$ohneNamen = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1'], "$dir/keine", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $ohneNamen;
$wieOhne = static fn(array $d, ?array $p, string $weg = 'sms'): string => Antworttexte::einsetzen('{{anrede}}, {{vorname}} {{nachname}}: Ihr Rezept ist fertig.', ['daten' => $d] + $rezept, $praxis, null, $p, 900, [], $weg);
check(Antworttexte::fuer($rezept, $praxis)[0]['text'] === 'Guten Tag, Ihr E-Rezept liegt auf Ihrer Versichertenkarte und kann in jeder Apotheke eingelöst werden. Ihre Praxis Dr. med. Erika Beispiel', 'Vorgabe: SMS ohne Namen');
check(!preg_match('/Max|Muster/', $wieOhne($rezept['daten'], null)) && $wieOhne($rezept['daten'], null) === $wieOhne($rezept['daten'], ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1960-02-01', 'geschlecht' => 'male', 'nummer' => '4711']), 'bekannt oder nicht: derselbe Text: ' . $wieOhne($rezept['daten'], null));
check($wieOhne($rezept['daten'], null, 'mail') === $wieOhne($rezept['daten'], null) && str_starts_with(Vorgaenge::mailVorlage(['daten' => ['quelle' => 'email', 'vorname' => 'Max', 'nachname' => 'Mustermann']]), "Guten Tag,\n"), 'E-Mail ebenso, auch die Vorlage der Antwort');
$GLOBALS['tf_test_modul'] = $k;
check(str_contains($wieOhne($rezept['daten'], null, 'mail'), 'Max Mustermann'), 'eingeschaltet: E-Mail mit dem Namen, den der Absender nennt');
check($fuer[3]['text'] === 'Guten Tag Max Mustermann, bitte rufen Sie uns wegen Ihres Anliegens zurück (01234 56789). Ihre Praxis Dr. med. Erika Beispiel', 'Telefon der Praxis: ' . $fuer[3]['text']);
check(Antworttexte::einsetzen('{{anrede}}: {{medikamente}} am {{datum}} {{fachrichtung}}.', $rezept, $praxis, strtotime('2026-11-30 10:00')) === 'Guten Tag Max Mustermann: Ramipril – 5 mg N3, Metformin – 1000 mg am 30.11.2026.', 'Platzhalter, leere fallen weg');
check(Antworttexte::einsetzen('{{anrede}}, x', ['typ' => 'termin', 'daten' => ['vorname' => 'unbekannt']], []) === 'Guten Tag, x', 'ohne Namen');
check(Antworttexte::art('rueckruf_tel_grund') === 'rueckruf' && Antworttexte::art('ueb_req') === 'ueberweisung' && Antworttexte::art('mehrere_anliegen') === 'sonstiges', 'Arten');
check(Antworttexte::art('email') === 'email', 'Art E-Mail');
$nurMail = [['id' => 'a', 'titel' => 'Sonst', 'art' => 'sonstiges', 'text' => 'S'], ['id' => 'b', 'titel' => 'Mail', 'art' => 'email', 'text' => 'M'], ['id' => 'c', 'titel' => 'Rezept', 'art' => 'rezept', 'text' => 'R']];
check(array_column(Antworttexte::fuer(['typ' => 'email', 'daten' => []], ['name' => 'Praxis'], 'mail', null, $nurMail), 'titel') === ['Mail', 'Sonst', 'Rezept'], 'Antwort per E-Mail: Texte für E-Mail zuerst, dann Sonstiges');
check(array_column(Antworttexte::fuer(['typ' => 'sonstiges', 'daten' => []], ['name' => 'Praxis'], 'sms', null, $nurMail), 'titel') === ['Sonst'], 'SMS an Sonstiges: nur passende');
// Rezept/Überweisung (Taste 1 des Sprachmenüs, Typ „Sonstiges“ mit Kategorie) und „Mehrere Anliegen“: der passende Text ist vorgewählt, nie „Bitte zurückrufen“
$taste1 = static fn(string $text = '', array $kommentare = []): array => ['id' => '20261224_080000_pruef', 'typ' => 'sonstiges', 'kommentare' => $kommentare,
    'daten' => ['anliegen' => $text, '_kienzlefon' => ['ivr_kategorie' => 'rezept_ueberweisung']]];
$erster = static fn(array $v): string => Antworttexte::fuer($v, ['name' => 'Praxis'])[0]['titel'];
check(array_column(Antworttexte::fuer($taste1(), ['name' => 'Praxis']), 'titel') === ['E-Rezept auf der Karte', 'Rezept versandt', 'Rezept zum Abholen', 'Überweisung zum Abholen', 'Bitte zurückrufen', 'Erledigt', 'Bitte Termin vereinbaren'], 'Taste 1 ohne Text: Rezept, dann Überweisung, dann alle');
foreach (['Ich brauche Ramipril 5 mg, 100 Stück.' => 'E-Rezept auf der Karte', 'Ich hole mein Rezept morgen bei Ihnen ab.' => 'Rezept zum Abholen', 'Bitte das Rezept, ich komme es morgen abholen.' => 'Rezept zum Abholen',
    'Bitte Ramipril. Ich möchte es heute in der Apotheke abholen.' => 'E-Rezept auf der Karte', 'Eine Überweisung zum Kardiologen bitte.' => 'Überweisung zum Abholen',
    'Eine Überweisung zum Kardiologen und mein Rezept bitte.' => 'E-Rezept auf der Karte', Vorgaenge::OHNE_TEXT => 'E-Rezept auf der Karte'] as $text => $soll) check($erster($taste1($text)) === $soll, "Taste 1, „{$text}“: " . $erster($taste1($text)));
check($erster($taste1('', [['art' => 'ki', 'text' => 'Überweisung zur Kardiologie. Nicht dringend.']])) === 'Überweisung zum Abholen', 'KI-Zusammenfassung: Überweisung');
$liste = static fn(array ...$a): array => ['typ' => 'mehrere_anliegen', 'daten' => ['quelle' => 'homepage', 'anliegen_liste' => $a]];
$ueb = ['typ' => 'ueb_req', 'fachrichtung' => 'Kardiologie', 'abgabe' => 'In der Praxis abholen'];
check($erster($liste($ueb, ['typ' => 'rezeptbestellung', 'abgabe' => 'E-Rezept auf die Versichertenkarte'])) === 'E-Rezept auf der Karte', 'gemischt: Rezept vor Überweisung, das Abholen der Überweisung zählt nicht fürs Rezept');
check($erster($liste($ueb, ['typ' => 'rezeptbestellung', 'abgabe' => 'In der Praxis abholen'])) === 'Rezept zum Abholen' && $erster($liste($ueb, $ueb)) === 'Überweisung zum Abholen', 'gemischt: zum Abholen; nur Überweisungen');
check($erster(['daten' => ['abgabe' => 'In der Praxis abholen'] + $rezept['daten']] + $rezept) === 'Rezept zum Abholen', 'einzelnes Rezept zum Abholen');
check($erster(['typ' => 'sonstiges', 'daten' => ['anliegen' => 'Frage zum Rezept']]) === 'Bitte zurückrufen' && $erster(['typ' => 'termin', 'daten' => []]) === 'Termin: bitte zurückrufen', 'andere Arten wie bisher');
check(!Antworttexte::gemischt($taste1()) && Antworttexte::gemischt($liste($ueb, ['typ' => 'rezeptbestellung'])) && Antworttexte::gemischt($liste(['typ' => 'rezeptbestellung'], ['typ' => 'sonstiges'])) && !Antworttexte::gemischt($liste($ueb, $ueb)), 'mehrere Wünsche erkannt');
// Ein zweiter Wunsch darf nicht mit „SMS senden und erledigt“ verschwinden
foreach (['Eine Überweisung zum Kardiologen und mein Rezept bitte.' => true, 'Eine Überweisung zum Orthopäden und Ibuprofen 600.' => true, 'Ramipril 5 mg, und rufen Sie mich bitte zurück.' => true,
    'Eine Überweisung zum Kardiologen, vielen Dank und auf Wiederhören.' => false, 'Eine Überweisung zum Kardiologen und zum Orthopäden.' => false, 'Ich brauche Ramipril 5 mg und Bisoprolol. Rückruf ist nicht nötig.' => false] as $text => $soll)
    check(Antworttexte::gemischt($taste1($text)) === $soll, "Taste 1, zweiter Wunsch: „{$text}“");
check(Antworttexte::gemischt($taste1('', [['art' => 'ki', 'text' => 'Rezept für Ramipril. Rückruf erbeten.']])), 'KI-Zusammenfassung: Rezept und Rückruf');
check($erster($taste1('Ich hol mein Rezept morgen ab.')) === 'Rezept zum Abholen' && $erster($taste1('Ich komme das Rezept holen.')) === 'Rezept zum Abholen', 'Abholen, gesprochen');
$eigene = [['id' => 'a', 'titel' => 'Karte einlesen', 'art' => 'rezept', 'text' => 'Bitte bringen Sie zuerst Ihre Versichertenkarte vorbei.'], ['id' => 'b', 'titel' => 'Empfang', 'art' => 'rezept', 'text' => 'Liegt zum Abholen am Empfang.'],
    ['id' => 'c', 'titel' => 'Apotheke', 'art' => 'rezept', 'text' => 'Ihr E-Rezept ist da, Sie können das Mittel in der Apotheke abholen.']];
check(array_column(Antworttexte::fuer($taste1(), ['name' => 'P'], 'sms', null, $eigene), 'id') === ['c', 'b', 'a'] && array_column(Antworttexte::fuer($taste1('Ich hole das Rezept ab.'), ['name' => 'P'], 'sms', null, $eigene), 'id') === ['b', 'c', 'a'], 'eigene Texte der Praxis: nie „Karte bringen“ vorgewählt');
check(str_contains(Antworttexte::ersatz($taste1(), 'Praxis'), 'E-Rezept') && str_contains(Antworttexte::ersatz($taste1('Ich hole das Rezept ab.'), 'Praxis'), 'Abholung') && str_contains(Antworttexte::ersatz(['typ' => 'termin'], 'Praxis'), 'Terminwunsch'), 'Vorschlag, wenn alle Texte gelöscht sind');
wirft(fn() => Antworttexte::kuerzelSpeichern('T E L'), 'Kürzel', 'Kürzel');
// Frühere Texte dieses Moduls: gelten, bis die Basis sie übernommen hat, dann räumt das Modul sie weg – das Kürzel bleibt
$alt = ['kuerzel' => 'WEB', 'texte' => [['id' => 'm0000001', 'titel' => 'Karte', 'art' => 'rezept', 'text' => '{{anrede}}, E-Rezept ist auf der Karte.'],
    ['id' => 'abcd1234', 'titel' => 'Für alle', 'art' => 'alle', 'text' => 'Text für alle'], ['id' => 'abcd1235', 'titel' => 'Nur Mail', 'art' => 'email', 'text' => 'Mail']]];
file_put_contents("$dir/daten/antworttexte.json", json_encode($alt));
file_put_contents("$dir/daten/mail-signatur.json", json_encode(['text' => "Ihr Praxisteam\nTel. 030 000000"]));
check(array_column(Antworttexte::liste('sms'), 'titel') === ['Karte', 'Für alle'] && array_column(Antworttexte::liste('mail'), 'titel') === ['Für alle', 'Nur Mail'] && Antworttexte::signatur() === "Ihr Praxisteam\nTel. 030 000000", 'vor der Übernahme gilt die alte Ablage');
$ue = Antworttexte::uebergabe();
check(count($ue['liste']) === 3 && $ue['liste'][0]['wege'] === ['sms'] && $ue['liste'][1]['wege'] === ['sms', 'mail'] && $ue['liste'][2]['wege'] === ['mail'] && $ue['signatur'] === "Ihr Praxisteam\nTel. 030 000000", 'Übergabe an die Basis');
Antworttexte::aufraeumen();
check(Antworttexte::uebergabe() === $ue, 'vorher wird nichts gelöscht');
mkdir("$dir/uebernommen", 0700);
file_put_contents("$dir/uebernommen/telefon.json", json_encode(['texte' => ['format' => 1, 'liste' => $ue['liste'], 'signatur' => $ue['signatur'], 'praxis' => ['name' => 'Praxis Beispiel', 'telefon' => ''], 'uebernommen' => ['telefon']]]));
$GLOBALS['tf_test_modul'] = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1'], "$dir/uebernommen", "$dir/schluessel");
check(Antworttexte::uebergabe() === null && array_column(Antworttexte::liste('sms'), 'titel') === ['Karte', 'Für alle'], 'nach der Übernahme aus der Basis');
Antworttexte::aufraeumen();
check(json_decode((string)file_get_contents("$dir/daten/antworttexte.json"), true) === ['kuerzel' => 'WEB'] && !is_file("$dir/daten/mail-signatur.json") && Antworttexte::kuerzel() === 'WEB', 'alte Ablage weg, Kürzel bleibt');
$GLOBALS['tf_test_modul'] = $k;                      // Basis auf einen Stand vor der Übernahme zurückgesprungen
check(Antworttexte::uebergabe() === $ue, 'Texte und Signatur werden noch einmal angeboten');
touch("$dir/daten/texte-uebernommen.json", time() - 91 * 86400);
Antworttexte::aufraeumen();
check(!is_file("$dir/daten/texte-uebernommen.json"), 'nach 90 Tagen endgültig weg');
check(decoct(fileperms("$dir/daten/antworttexte.json") & 0777) === '600', 'Datei 0600');
Antworttexte::kuerzelSpeichern('TEL');
$GLOBALS['tf_test_modul'] = $k;

// ---- Akteneintrag: Aufruf aus T2med, Patient prüfen, Eintrag schreiben ----
final class AkteT2med extends T2med {
    public array $aufrufe = [];
    public array $patient = ['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'p1', 'identifier' => [['system' => T2med::PATIENTENNUMMER, 'value' => '4711']],
        'name' => [['use' => 'official', 'family' => 'Mustermann', 'given' => ['Max']]], 'birthDate' => '1960-02-01']]]];
    public int $status = 200;
    protected function senden(string $url, string $token, string $methode = 'GET', ?array $koerper = null, string $profil = ''): array {
        $this->aufrufe[] = [$url, $token, $methode, $koerper];
        if ($methode === 'GET') return ['status' => 200, 'body' => $this->patient];
        return ['status' => $this->status, 'body' => ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => '201 Created']]]]];
    }
}
$basis = 'https://t2med.example.org/aps/fhir/api/r4';
$t = new AkteT2med(['base_url' => $basis, 'launch_urls' => [], 'api_key' => 'test-schluessel']);
$ein = ['aktion' => Akte::AKTION, 'context_id' => 'ctx-1', 'oauth_token' => 'token-1', 'fhir_base_url' => $basis];
wirft(fn() => Akte::starten(['fhir_base_url' => 'https://fremd.example.org/fhir'] + $ein, $t, $k, 'praxisherz.example.org'), 'fremde FHIR-Adresse', 'nicht freigegeben');
wirft(fn() => Akte::starten($ein, new AkteT2med(['base_url' => $basis]), $k, 'praxisherz.example.org'), 'ohne API-Schlüssel', 'API-Schlüssel');
$r = Akte::starten($ein, $t, $k, 'praxisherz.example.org');
check(preg_match('#^https://praxisherz\.example\.org/telefon/\#launch=([0-9a-f]{64})&m=telefon$#', $r['url'], $m) === 1, 'Link für den Browser: ' . $r['url']);
$code = $m[1];
check(Akte::istStart($code) && !Akte::istStart(str_repeat('0', 64)), 'Code erkannt');
check(!str_contains((string)implode('', array_map('file_get_contents', glob("$dir/daten/akte/*.json"))), 'token-1'), 'Token nur verschlüsselt');
check(Akte::aktuell($k) === null, 'vor dem Einlösen kein Patient');
$p = Akte::einloesen($code, $t, $k);
check($p['nachname'] === 'Mustermann' && $p['geburt'] === '1960-02-01' && $t->aufrufe[0][0] === "$basis/Patient?identifier=" . rawurlencode(T2med::KONTEXT . '|ctx-1'), 'Patient zum Kontext: ' . json_encode($t->aufrufe[0]));
check(!Akte::istStart($code), 'Code nur einmal');
wirft(fn() => Akte::einloesen($code, $t, $k), 'zweites Einlösen', 'abgelaufen');
// Schnellstart: Fehler beim Laden aus T2med (hier: Kontext ohne Patient) kommt beim Einlösen als Meldung an.
$tLeer = new AkteT2med(['base_url' => $basis, 'launch_urls' => [], 'api_key' => 'test-schluessel']);
$tLeer->patient = ['resourceType' => 'Bundle', 'entry' => []];
$rf = Akte::starten($ein, $tLeer, $k, 'praxisherz.example.org');
parse_str((string)parse_url($rf['url'], PHP_URL_FRAGMENT), $tf);
$vorher = count($tLeer->aufrufe);
wirft(fn() => Akte::einloesen((string)$tf['launch'], $tLeer, $k), 'Ladefehler beim Einlösen', '');
check(count($tLeer->aufrufe) === $vorher && !Akte::istStart((string)$tf['launch']), 'Einlösen fragt T2med nicht erneut, Code verbraucht');
$k2 = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa2'], "$dir/verbindungen", "$dir/schluessel");
check(Akte::aktuell($k)['patient']['nachname'] === 'Mustermann' && Akte::aktuell($k2) === null, 'nur für die Person, die aufgerufen hat');
// Arbeitsplatz = Browser (Cookie tf_platz): an einem anderen Browser derselben Person gilt der Patient nicht.
Akte::$platz = str_repeat('a', 64);
$rp = Akte::starten($ein, $t, $k, 'praxisherz.example.org');
parse_str((string)parse_url($rp['url'], PHP_URL_FRAGMENT), $tp);
Akte::einloesen((string)$tp['launch'], $t, $k);
check(Akte::aktuell($k)['kontext'] === 'ctx-1' && Akte::aktuell($k2)['kontext'] === 'ctx-1', 'am selben Arbeitsplatz gilt der Patient (auch nach Benutzerwechsel)');
Akte::$platz = str_repeat('b', 64);
check(Akte::aktuell($k) === null, 'an einem anderen Browser derselben Person kein Patient');
// Patient im selben Tab aus einem anderen Modul übernehmen und weitergeben (PraxisherzUebergabe der Basis)
$uw = "$dir/austausch";
mkdir("$uw/kasse_telefon", 0770, true); mkdir("$uw/fragebogen_telefon", 0770, true);
\PraxisherzUebergabe::$basis = $uw;
$cu = \PraxisherzUebergabe::schreiben('kasse', 'telefon', 'ctx-k', 'token-k', time() + 600, $basis);
$vorher = count($t->aufrufe);
$pu = Akte::ausUebergabe($k, $t, 'kasse', $cu);
$au = Akte::aktuell($k);
check($pu['nachname'] === 'Mustermann' && $au['kontext'] === 'ctx-k' && $au['token'] === 'token-k' && (int)$au['bis'] <= time() + 600 && count($t->aufrufe) === $vorher + 1, 'Übernahme aus der Kasse an diesem Arbeitsplatz');
Akte::$platz = str_repeat('a', 64);
check(Akte::aktuell($k)['kontext'] === 'ctx-1', 'der andere Arbeitsplatz behält seinen Patienten');
Akte::$platz = str_repeat('b', 64);
$cw = Akte::uebergeben($k, 'fragebogen', 'ctx-k');
$dw = \PraxisherzUebergabe::lesen('telefon', 'fragebogen', $cw);
check($dw['kontext'] === 'ctx-k' && $dw['token'] === 'token-k', 'Weitergabe an den Fragebogen mit demselben Zugang');
wirft(fn() => Akte::uebergeben($k, 'fragebogen', 'ctx-1'), 'fremder Kontext wird nicht weitergegeben', 'nicht mehr geöffnet');
Akte::vergessen($k);
check(Akte::aktuell($k) === null, 'vergessen nur an diesem Arbeitsplatz');
// Einstellung „je Benutzer“: der Patient gilt an allen Browsern derselben Person.
Akte::merkenSetzen('benutzer');
check(Akte::merken() === 'benutzer', 'Einstellung je Benutzer gespeichert');
Akte::$platz = str_repeat('c', 64);
$tb = Akte::aktuell($k);
Akte::$platz = str_repeat('d', 64);
$td = Akte::aktuell($k);
check($tb !== null && $tb['kontext'] === ($td['kontext'] ?? null), 'je Benutzer: an jedem Browser derselbe Patient');
Akte::merkenSetzen('platz');
check(Akte::merken() === 'platz', 'zurück auf je Arbeitsplatz');
try { Akte::merkenSetzen('quatsch'); check(false, 'unbekannte Wahl abgelehnt'); } catch (\InvalidArgumentException) { check(true, 'unbekannte Wahl abgelehnt'); }
Akte::$platz = '';
check(Akte::passt($rezept, $p) && !Akte::passt(['daten' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '02.02.1960']], $p)
    && !Akte::passt(['daten' => ['vorname' => 'Moritz', 'nachname' => 'Mustermann']], $p) && Akte::passt(['daten' => ['nachname' => 'MUSTERMANN', 'geburtsdatum' => '1. Februar 1960']], $p)
    && !Akte::passt(['daten' => ['nachname' => 'unbekannt']], $p), 'Patient passt nur bei gleichem Namen und Geburtsdatum');
check(Akte::text($rezept) === 'Online-Anfrage über die Homepage – Rezept: Medikamente: Ramipril – 5 mg N3; Metformin – 1000 mg. Abgabe: E-Rezept auf die Versichertenkarte.', 'Vorschlag: ' . Akte::text($rezept));
$mehr = ['typ' => 'mehrere_anliegen', 'daten' => ['quelle' => 'homepage', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'anliegen_liste' => [
    ['typ' => 'rezeptbestellung', 'medikamente' => "Ramipril – 5 mg N3", 'abgabe' => 'In der Praxis abholen'],
    ['typ' => 'ueb_req', 'fachrichtung' => 'Kardiologie', 'abgabe' => 'Per Post'], ['typ' => 'ueb_req', 'fachrichtung' => 'Orthopädie']]]];
check(Akte::text($mehr) === 'Online-Anfrage über die Homepage – Mehrere Anliegen: 1. Rezept (Medikamente: Ramipril – 5 mg N3, Abgabe: In der Praxis abholen). '
    . '2. Überweisung (Überweisung zu: Kardiologie, Abgabe: Per Post). 3. Überweisung (Überweisung zu: Orthopädie).', 'Vorschlag bei mehreren Anliegen: ' . Akte::text($mehr));
check(Antworttexte::einsetzen('{{medikamente}} / {{fachrichtung}}', $mehr, []) === 'Ramipril – 5 mg N3 / Kardiologie, Orthopädie', 'Platzhalter aus mehreren Anliegen');
// Anliegen im Ordner anlegen (Format 2 wie von der Homepage) und Eintrag schreiben
mkdir("$dir/daten/kienzlefon/vorgaenge", 0700, true);
$k->verschluesseln('x', 'vorgaenge');
Vorgaenge::schluesselSicherstellen($k);
$pub = openssl_pkey_get_public((string)file_get_contents("$dir/daten/kienzlefon/telepraxis-public.pem"));
$sk = random_bytes(32); $iv = random_bytes(12); $tag = '';
$ct = openssl_encrypt((string)json_encode(['typ' => 'rezeptbestellung', 'payload' => $rezept['daten'] + ['_kienzlefon' => ['erstellt_am' => '2026-11-30T07:12:00+01:00']]]), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
openssl_public_encrypt($sk, $ek, $pub, OPENSSL_PKCS1_OAEP_PADDING);
$id = '20261130_071200_web-0a1b2c3d4e5f';
file_put_contents("$dir/daten/kienzlefon/vorgaenge/$id.json.enc", json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)]));
$v = Vorgaenge::liste($k, 'offen')[0];
wirft(fn() => Akte::schreiben($k2, $t, $id, $v, 'x', 'TEL'), 'ohne Aufruf aus T2med', 'Kein Patient');
wirft(fn() => Akte::schreiben($k, $t, $id, ['daten' => ['vorname' => 'Erika', 'nachname' => 'Musterfrau']] + $v, 'x', 'TEL'), 'anderer Patient', 'anderer Patient');
$t->status = 403;
wirft(fn() => Akte::schreiben($k, $t, $id, $v, 'Eintrag', 'TEL'), 'T2med lehnt ab', 'lehnt den Akteneintrag ab');
$t->status = 200;
Akte::schreiben($k, $t, $id, $v, "Online-Anfrage: Rezept\nRamipril", 'WEB', strtotime('2026-11-30 08:05'));
$post = end($t->aufrufe);
$obs = $post[3]['entry'][0]['resource'];
check($post[0] === $basis && $post[2] === 'POST' && $post[1] === 'token-1' && $obs['identifier'][0]['value'] === 'ctx-1' && $obs['extension'][0]['valueString'] === 'WEB'
    && $obs['valueString'] === "Online-Anfrage: Rezept\nRamipril", 'Observation mit Kontext und Kürzel: ' . json_encode($post));
$st = Vorgaenge::stand($id);
check(($st['akte']['name'] ?? '') === 'Anna Muster' && str_contains(json_encode(Vorgaenge::kommentare($k, $id), JSON_UNESCAPED_UNICODE), 'hat in die Akte geschrieben'), 'am Anliegen vermerkt');
// Abbruch vor oder nach dem Schreiben und keine Antwort: Frage am Anliegen, nichts geht von selbst oder nebenbei noch einmal hinaus (Entscheidung 25.12.2026)
$ab = new class($verb ?? [], $t) extends T2med {
    public int $da = 0; public string $wie = '';
    public function __construct(array $v, private T2med $vorbild) { parent::__construct(['base_url' => $vorbild->basisUrl(), 'api_key' => 'beispiel']); }
    public function eintragSchreiben(string $basis, string $kontext, string $token, string $kuerzel, string $text, int $zeit): void {
        if ($this->wie === 'vor') throw new Error('Abbruch');
        $this->da++;
        if ($this->wie === 'nach') throw new Error('Abbruch');
        if ($this->wie === 'stumm') throw new PraxisherzUnklar(PraxisherzUnklar::MELDUNG);
    }
};
foreach (['vor', 'nach', 'stumm'] as $wie) foreach ([false, true] as $hart) {
    $akteVorher = Vorgaenge::stand($id)['akte'];
    $ab->da = 0; $ab->wie = $wie; $jz = null;
    $x = null; try { Akte::schreiben($k, $ab, $id, $v, 'Rückruf erledigt', 'TEL'); } catch (Throwable $x) {}
    check($x instanceof PraxisherzUnklar && Vorgaenge::stand($id)['akte'] === $akteVorher, "Abbruch $wie: nicht als geschrieben vermerkt: " . get_debug_type($x) . " " . ($x?->getMessage() ?? ""));
    $m = Vorgaenge::akteMarke($id);
    if ($hart) {
        Vorgaenge::akteMarke($id)->setzen(['Akteneintrag'], 'laeuft', time());
        try { Akte::schreiben($k, $ab, $id, $v, 'Rückruf erledigt', 'TEL'); check(false, 'zweiter Lauf'); } catch (RuntimeException $x) { check($x->getMessage() === PraxisherzMarke::LAEUFT, 'solange es noch laufen könnte: warten'); }
        $jz = time() + 301; $m = Vorgaenge::akteMarke($id);
    }
    $ab->wie = ''; $da = $ab->da;
    try { Akte::schreiben($k, $ab, $id, $v, 'Rückruf erledigt', 'TEL', $jz); check(false, 'über die Frage hinweg'); } catch (PraxisherzUnklar) {}
    check($ab->da === $da, 'nichts wiederholt');
    $vf = $v; $vf['stand']['akte_marke'] = str_replace('"laeuft"', '"unklar"', $m->text());
    $html = Ansicht::start([$vf], 'neu', ['neu' => 1, 'bearbeitung' => 0], $vf, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => ['patient' => $p], 'sms' => ['bereit' => false]], null, null);
    check(str_contains($html, 'Steht der Eintrag in T2med?') && str_contains($html, 'value="vorgang-akte-da"') && str_contains($html, 'Nein, erneut schreiben') && str_contains($html, 'name="nachgesehen"') && str_contains($html, 'In T2med nachsehen'), 'Frage am Anliegen');
    check(substr_count($html, 'Nein, erneut schreiben') === 1, 'ein Knopf „Nein“, der gleich schreibt');
    $html = Ansicht::start([$vf], 'neu', ['neu' => 1, 'bearbeitung' => 0], $vf, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => [], 'sms' => ['bereit' => false]], null, null);
    check(substr_count($html, 'name="wahl" value="nein"') === 1, 'ohne geöffnete Akte: „Nein“ wird vermerkt');
    try { Akte::nachgesehen($k, $id, true, 'veraltet', $jz); check(false, 'veraltete Antwort'); } catch (InvalidArgumentException) {}
    Akte::nachgesehen($k, $id, $da === 1, Vorgaenge::akteMarke($id)->kennung(), $jz);
    if ($da === 0) Akte::schreiben($k, $ab, $id, $v, 'Rückruf erledigt', 'TEL', $jz);
    check($ab->da === 1 && Vorgaenge::stand($id)['akte'] !== null && Vorgaenge::stand($id)['akte_marke'] === '', "Abbruch $wie: am Ende genau einmal");
}
// Geschrieben, aber vor dem Vermerk abgebrochen: nur noch vermerken
Vorgaenge::akteMarke($id)->setzen(['Akteneintrag'], 'ok', time());
wirft(fn() => Akte::schreiben($k, $ab, $id, $v, 'Rückruf erledigt', 'TEL'), 'schon geschrieben', 'steht schon in T2med');
check($ab->da === 1 && Vorgaenge::stand($id)['akte_marke'] === '', 'nachträglich vermerkt');
// Anzeige am Anliegen
$v = Vorgaenge::liste($k, 'offen')[0];
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => ['patient' => $p], 'akte_neu' => true,
    'sms' => ['bereit' => true, 'praxis' => $praxis['name'], 'praxis_daten' => $praxis, 'stand' => []]], null, null);
check(str_contains($html, 'In die Akte') && str_contains($html, 'tf-ae-ziel') && substr_count($html, 'patient-karte') <= 1 && str_contains($html, 'geschrieben') && str_contains($html, '<h2 class="tf-name">Rezept</h2>') && str_contains($html, 'Homepage 30.11.'), 'Akteneintrag am Anliegen');
check(!str_contains($html, 'data-sms-text="Guten Tag Max Mustermann') && substr_count($html, 'data-sms-text=') === 1 && str_contains($html, 'data-sms-text="Guten Tag, bitte rufen Sie uns an') && str_contains($html, 'data-frage="Nicht hinterlegt – senden?"') && str_contains($html, 'SMS senden und erledigt') && str_contains($html, 'value="+491701234567"') && str_contains($html, '<section data-weg-teil="sms" class="tf-weg tf-sms"') && preg_match('/<section class="ph-antwort tf-schreiben" id="tf-schreiben"[^>]* hidden>/', $html) === 1 && str_contains($html, '</svg>Antworten</button>') && !str_contains($html, 'SMS schreiben') && substr_count($html, 'data-weg=') === 1 && !str_contains($html, 'value="vorgang-sofort"'), 'kein Patient zugeordnet: SMS-Karte erst auf Klick, nur der neutrale Text, Rückfrage: ' . substr($html, strpos($html, 'tf-sms'), 600));
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => [], 'sms' => ['bereit' => false]], null, null);
check(str_contains($html, 'SMS an Patienten') && str_contains($html, 'Zum Schreiben muss die Akte in T2med offen sein') && !str_contains($html, 'value="vorgang-akte"'), 'ohne Aufruf: Anleitung');
check(!str_contains($html, 'name="akte"'), 'ohne Patient: kein Haken „Auch in die Akte“');
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => ['patient' => ['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburt' => '1971-03-04'] + $p], 'sms' => ['bereit' => false]], null, null);
check(str_contains($html, 'anderer Patient') && str_contains($html, 'Erika Musterfrau') && !str_contains($html, 'value="vorgang-akte"'), 'anderer Patient: Warnung');
// Ein Klick für Eintrag und Erledigt (Wunsch des Nutzers 11.12.2026): Vorschau „Erledigt von …“, Haken vorbelegt
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['csrf' => 'tok', 'ich' => 'mfa1', 'ich_name' => 'Anna Muster', 'waehlen' => false, 'akte' => ['patient' => $p], 'sms' => ['bereit' => false]], null, null);
check(str_contains($html, 'In die Akte und erledigt') && str_contains($html, 'name="erledigt" value="1" checked') && str_contains($html, 'Erledigt von Anna Muster, '), 'Eintrag und Erledigt in einem');
check(substr_count($html, 'name="akte" value="1" checked') === 1 && str_contains($html, 'tf-erledigt-akte') && str_contains($html, 'tf-haken-sym'), '„Erledigt“ schreibt auf Wunsch auch in die Akte, Haken mit Symbol');
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => ['patient' => $p],
    'sms' => ['bereit' => true, 'praxis' => $praxis['name'], 'praxis_daten' => $praxis, 'stand' => []]], null, null);
check(substr_count($html, 'name="akte" value="1" checked') === 2 && str_contains($html, 'Auch in die Akte (mit dem Text der SMS)'), 'SMS und Erledigt: je ein Haken „Auch in die Akte“');
// ohne Aufruf aus der Akte: nur eindeutiger Treffer im Telefonbuch, der zum Anliegen passt
$tb = ['nummer' => '04711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1960-02-01', 'sicher' => true, 'gruende' => ['name' => true, 'geburt' => true]];
check(Akte::ohneAkteTreffer($v, [$tb]) === $tb, 'eindeutiger Treffer');
check(Akte::ohneAkteTreffer($v, [$tb, ['nachname' => 'Mustermann', 'sicher' => true] + $tb]) === null, 'zwei sichere Treffer: keiner');
check(Akte::ohneAkteTreffer($v, [['sicher' => false] + $tb]) === null, 'nur ein Merkmal: keiner');
check(Akte::ohneAkteTreffer($v, [['geburt' => '1960-02-02'] + $tb]) === null && Akte::ohneAkteTreffer($v, [['nummer' => ''] + $tb]) === null, 'anderes Geburtsdatum oder ohne Nummer: keiner');
check(Akte::ohneAkteTreffer(['daten' => ['nachname' => 'Mustermann']] + $v, [$tb]) === null, 'Anliegen ohne Geburtsdatum und Treffer nicht über die Nummer: keiner');
Ansicht::$csrf = 'tok';   // sonst öffnet die Karte keine Akte (setzt im Betrieb public/index.php)
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => ['ohne' => $tb], 'sms' => ['bereit' => false]], null, null);
check(str_contains($html, 'geht in die Akte von <strong>') && str_contains($html, 'name="ohne" value="04711"') && str_contains($html, 'In die Akte und erledigt')
    && !str_contains($html, 'patient-karte') && !str_contains($html, 'pk-herz'), 'Eintrag ohne Aufruf am Anliegen: eine Zeile statt einer zweiten Patientenkarte, kein T2med-Herz');
// Patient von Hand wählen (Regeln: docs/MODUL-GESTALTUNG.md „Patient wählen“): mehrere Treffer ⇒ „Diesen wählen“ und Suchfeld im Telefonbuch
$tb2 = ['nummer' => '815', 'vorname' => 'Moritz', 'nachname' => 'Mustermann', 'geburt' => '1962-05-06', 'sicher' => false, 'gruende' => ['nummer' => true]];
$c = ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => [], 'sms' => ['bereit' => false], 'verzeichnis' => true, 'darf_waehlen_patient' => true];
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, $c + ['patienten' => [['sicher' => false] + $tb, $tb2]], null, null);
check(str_contains($html, 'Mehrere kommen in Frage') && substr_count($html, 'Diesen wählen') === 2 && str_contains($html, 'name="aktion" value="vorgang-patient"') && str_contains($html, 'name="nummer" value="4711"')
    && str_contains($html, 'data-tf-psuche') && str_contains($html, 'data-tf-psuche-feld value="Max Mustermann"') && str_contains($html, 'data-tf-pnummer'), 'mehrere Treffer: wählen und suchen');
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['darf_waehlen_patient' => false] + $c + ['patienten' => [['sicher' => false] + $tb, $tb2]], null, null);
check(!str_contains($html, 'Diesen wählen') && !str_contains($html, 'data-tf-psuche'), 'ohne Recht keine Wahl');
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, $c + ['patienten' => [$tb]], null, null);
check(!str_contains($html, 'Diesen wählen') && str_contains($html, '<div class="pk-anhang tf-panders" id="tf-panders" hidden>') && str_contains($html, 'pk-marke pk-akte neutral buch')
    && str_contains($html, 'aria-label="Anderer Patient"') && str_contains($html, '<strong>Mustermann, Max</strong>') && str_contains($html, 'passt: ') && !str_contains($html, 'title="Wahl aufheben"'), 'eindeutig: Karte „Verzeichnis“, „Anderer Patient“ öffnet die Suche');
// Das Sprachmenü fragt nicht jede Nummer nach dem Geburtsdatum: Marke am Anruf, solange der Patient nicht feststeht und keine Aufnahme dazu da ist
$ohneGeb = static function (array $daten, array $c, string $vid = '20261203_091500_000001') use ($v): bool {
    $x = ['id' => $vid, 'typ' => 'sonstiges', 'daten' => $daten + ['quelle' => '', 'vorname' => '', 'nachname' => 'Mustermann', 'telefon' => '+49301234567', 'id' => '+49301234567', 'anliegen' => 'Rezept']] + $v;
    return str_contains(Ansicht::start([$x], 'neu', ['neu' => 1], $x, $c, null, null), '>Geburtsdatum fehlt</span>');
};
$raten = ['patienten' => [['sicher' => false] + $tb]];
check($ohneGeb(['geburtsdatum' => ''], $c + $raten) && $ohneGeb(['geburtsdatum' => 'unbekannt'], $c + ['patienten' => []]), 'ohne Geburtsdatum: Marke am Anruf');
check(!$ohneGeb(['geburtsdatum' => '01.02.1960'], $c + $raten) && !$ohneGeb(['geburtsdatum' => '', '_kienzlefon' => ['audio' => [['feld' => 'geburtsdatum', 'datei' => 'audio/geburtsdatum.wav']]]], $c + $raten), 'genannt oder aufgenommen: keine Marke');
check(!$ohneGeb(['geburtsdatum' => ''], $c + ['patienten' => [$tb], 'zugeordnet' => $tb]) && !$ohneGeb(['geburtsdatum' => ''], $c + $raten + ['gewaehlt' => $tb]), 'Patient steht fest: keine Marke');
check(!$ohneGeb(['geburtsdatum' => ''], $c + $raten, '20261203_091500_hand-0123456789ab'), 'selbst aufgeschrieben: keine Marke');
zentral("$dir/patienten", static fn($z) => $z::speichern(0, ['vorname' => 'Moritz', 'nachname' => 'Mustermann', 'geburt' => '06.05.1962', 'nummer' => '815', 'tel' => ['0170 7654321']], 'patient'));
wirft(fn() => Vorgaenge::patientWaehlen($k, $id, '999'), 'unbekannte Nummer', 'nicht (eindeutig) im Verzeichnis');
check(Vorgaenge::patientWaehlen($k, $id, '0815') === 'Mustermann, Moritz (Nr. 815)', 'gewählt');
$roh = (string)file_get_contents(glob("$dir/daten/kienzlefon/vorgaenge/$id.stand.json") ? "$dir/daten/kienzlefon/vorgaenge/$id.stand.json" : (glob("$dir/daten/kienzlefon/vorgaenge/*/$id.stand.json")[0] ?? ''));
check($roh !== '' && preg_match('/(?<![0-9A-Za-z+\/])815(?![0-9A-Za-z+\/])/', $roh) === 0 && !str_contains($roh, 'Moritz') && str_contains($roh, 'Anna Muster'), 'im Stand nur verschlüsselt: ' . $roh);
$v = Vorgaenge::liste($k, 'offen')[0];
$gw = Vorgaenge::gewaehlt($k, $v);
check(($gw['nummer'] ?? '') === '815' && str_contains(json_encode(Vorgaenge::kommentare($k, $id), JSON_UNESCAPED_UNICODE), 'hat den Patienten gewählt: Mustermann, Moritz'), 'gewählter Patient lesbar, Kommentar');
check(Akte::ohneAkteTreffer($v, [$tb], $gw) === $gw && Akte::ohneAkteTreffer($v, [], ['geburt' => ''] + $gw) === null, 'gewählter Patient gilt ohne Aufruf (mit Geburtsdatum)');
check(Akte::passtZu($v, ['nummer' => '815', 'vorname' => 'Moritz', 'nachname' => 'Mustermann', 'geburt' => '1962-05-06'], $gw) && !Akte::passtZu($v, $p, $gw) && Akte::passtZu($v, $p, null), 'Akte: gewählter Patient über die Nummer');
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, $c + ['patienten' => [$tb], 'gewaehlt' => $gw], null, null);
check(str_contains($html, 'patient-karte mit-akte tf-pk') && str_contains($html, 'pk-marke pk-akte neutral buch') && str_contains($html, 'data-pk-nummer="815"') && str_contains($html, 'Mustermann, Moritz')
    && str_contains($html, 'gewählt von Anna Muster') && str_contains($html, 'title="Wahl aufheben"') && !str_contains($html, 'passt: ') && !str_contains($html, 'tag t2med'), 'gewählter Patient am Anliegen: Karte „Telefonbuch“ mit Mülltonne');
$html = Ansicht::start([$v], 'neu', ['neu' => 1, 'bearbeitung' => 0], $v, ['akte' => ['patient' => $p], 'gewaehlt' => $gw] + $c, null, null);
check(str_contains($html, 'anderer Patient') && str_contains($html, 'gewählt: Mustermann, Moritz, Nr. 815'), 'Akte des anderen Patienten: Warnung mit Wahl');
// Die Nummer geht beim Einlesen aus T2med an jemand anderen: Die Wahl meinte den Früheren – kein Anruf, kein Akteneintrag und keine Handynummer zur neuen Person
$andere = static fn(string $zeile) => zentral("$dir/patienten", static function ($z) use ($zeile) { $z::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n$zeile\n"); return $z::abgleich(true); });
$andere('816;Mia;Muster;06.05.1962;0170 7654322');
Vorgaenge::patientWaehlen($k, $id, '816');
$v2 = Vorgaenge::liste($k, 'offen')[0];
$andere('816;Mia;Neuname;06.05.1962;0170 7654322');
check((Vorgaenge::gewaehlt($k, $v2)['nachname'] ?? '') === 'Neuname', 'Namensänderung: Wahl bleibt');
$jetzt = $v2['stand']['patient']['zeit'];
while (time() <= $jetzt) usleep(50000);
$andere('816;Udo;Nachfolger;17.11.1985;0170 8880001');
check(Vorgaenge::gewaehlt($k, $v2) === null && Vorgaenge::gewaehlteNummer($k, $v2) === '', 'andere Person: Wahl gilt nicht mehr');
Vorgaenge::patientWaehlen($k, $id, '816');
check((Vorgaenge::gewaehlt($k, Vorgaenge::liste($k, 'offen')[0])['nachname'] ?? '') === 'Nachfolger', 'neu gewählt');
check(Vorgaenge::patientWaehlen($k, $id, '') === '' && Vorgaenge::gewaehlt($k, Vorgaenge::liste($k, 'offen')[0]) === null, 'Wahl aufgehoben');
$v = Vorgaenge::liste($k, 'offen')[0];
// ---- SMS an Patienten: Aufruf „SMS an Patienten“ aus T2med, Nummern aus der Akte, Vorlagen, Versand, Akteneintrag ----
check(Sms::nummer('0170 / 123 45 67') === '+491701234567' && Sms::nummer('0049 30 1234567') === '+49301234567' && Sms::nummer('12') === '', 'Nummern vereinheitlicht');
check(Sms::handy('0170 1234567') === '+491701234567' && Sms::handy('030 1234567') === '' && Sms::handy('') === '', 'Sms::handy falsch');
check(Sms::mobil('0170 1234567') && !Sms::mobil('030 1234567') && Sms::mobil('+43 664 1234567'), 'Handynummer erkannt');
$t->patient['entry'][0]['resource']['telecom'] = [['system' => 'phone', 'value' => '030 1234567'], ['system' => 'phone', 'value' => '0170 1234567'], ['system' => 'email', 'value' => 'max@example.org']];
$r = Akte::starten(['aktion' => Sms::AKTION] + $ein, $t, $k, 'praxisherz.example.org', null, 'sms');
parse_str((string)parse_url($r['url'], PHP_URL_FRAGMENT), $teile);
$ziel = '';
$ps = Akte::einloesen((string)$teile['launch'], $t, $k, null, $ziel);
check($ziel === 'sms' && $ps['telefone'] === ['030 1234567', '0170 1234567'], 'Aufruf „SMS an Patienten“ liefert Ziel und Nummern');
$nummern = Sms::nummern($ps);
check(array_column($nummern, 'nummer') === ['+491701234567', '+49301234567'] && $nummern[0]['mobil'] && !$nummern[1]['mobil'], 'Handynummer zuerst');
mkdir("$dir/nachrichten", 0770);
$kontext = ['patient' => $ps, 'bereit' => false, 'praxis' => $praxis, 'texte' => Antworttexte::liste('sms'), 'gesendet' => [], 'text' => '', 'an' => '', 'csrf' => 'tok'];
$html = Ansicht::sms($kontext, null, null);
check(str_contains($html, 'Mustermann, Max') && str_contains($html, 'noch nicht eingerichtet') && !str_contains($html, 'name="text"'), 'Seite ohne eingerichtete SMS');
wirft(fn() => Sms::senden($k, $t, '0170 1234567', 'Ihr Rezept ist fertig.', false, 'TEL'), 'ohne Nachrichten-Ausgang', 'nicht eingerichtet');
file_put_contents("$dir/verbindungen/telefon.json", json_encode(NAMEN + ['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => false]]));
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
$html = Ansicht::sms(['bereit' => true] + $kontext, null, null);
check(str_contains($html, 'name="an" value="+491701234567" checked') && str_contains($html, 'disabled> ') && str_contains($html, 'keine Handynummer') && str_contains($html, 'data-handy="an_frei,an"') && str_contains($html, 'data-sms-text="Guten Tag Max Mustermann, Ihr Rezept ist heute per Post an Sie abgeschickt worden. Ihre Praxis Dr. med. Erika Beispiel"')
    && str_contains($html, 'name="akte" value="1" checked') && !str_contains($html, 'Zuletzt gesendet'), 'Seite mit Patient: ' . substr($html, (int)strpos($html, 'tf-sms-neu'), 900));
$html = Ansicht::sms(['patient' => null, 'bereit' => true] + $kontext, null, null);
check(str_contains($html, 'Mit Eintrag in die Akte') && str_contains($html, 'name="an_frei"') && !str_contains($html, 'name="akte"') && substr_count($html, 'data-sms-text=') === 1 && str_contains($html, 'data-sms-text="Guten Tag, bitte rufen Sie uns an') && str_contains($html, 'data-sms-frei="Nicht hinterlegt – senden?"'), 'Seite ohne Patient: nur der neutrale Text, eine getippte Nummer fragt nach');
wirft(fn() => Sms::senden($k, $t, '12', 'Text', false, 'TEL'), 'ungültige Nummer', 'Handynummer');
wirft(fn() => Sms::senden($k, $t, '0170 1234567', '', false, 'TEL'), 'leerer Text', 'SMS-Text');
$t->aufrufe = [];
$m = Sms::senden($k, $t, '0170 1234567', "Ihr Rezept ist heute\nabgeschickt worden.", true, 'TEL', strtotime('2026-12-06 09:00'));
$auftraege = glob("$dir/nachrichten/*.json") ?: [];
$auftrag = json_decode((string)file_get_contents($auftraege[0]), true);
check(count($auftraege) === 1 && $auftrag['art'] === 'sms' && $auftrag['an'] === '+491701234567' && str_contains($auftrag['text'], 'abgeschickt'), 'SMS beauftragt');
$eintrag = end($t->aufrufe);
check(str_contains($m, 'In die T2med-Akte eingetragen') && $eintrag[2] === 'POST' && $eintrag[3]['entry'][0]['resource']['valueString'] === 'SMS an Patient (+491701234567): Ihr Rezept ist heute abgeschickt worden.'
    && $eintrag[3]['entry'][0]['resource']['extension'][0]['valueString'] === 'TEL', 'Akteneintrag zur SMS: ' . $m);
$zuletzt = Sms::liste($k, strtotime('2026-12-06 09:05'));
check(count($zuletzt) === 1 && $zuletzt[0]['name'] === 'Max Mustermann' && !str_contains((string)file_get_contents(glob("$dir/daten/akte/sms-*.json")[0]), 'Mustermann'), 'Zuletzt gesendet (verschlüsselt)');
check(Sms::liste($k, strtotime('2026-12-07 09:01')) === [] && Sms::liste($k2) === [], 'Liste nur einen Tag und nur für die eigene Person');
// „Rückgängig“: verschwindet aus „Zuletzt gesendet“; steht der Eintrag schon in der Akte, sagt es die Rückgabe
Sms::senden($k, $t, '0170 1234567', 'Zurück damit', true, 'TEL', null, '', 12, $job);
check(count(Sms::liste($k)) === 1 && Sms::zuruecknehmen($k, $job) === true && Sms::liste($k) === [] && !is_file("$dir/nachrichten/$job.json"), 'SMS zurückgenommen, Akteneintrag bleibt');
Sms::senden($k, $t, '0170 1234567', 'Zurück damit', false, 'TEL', null, '', 12, $job);
wirft(fn() => Sms::zuruecknehmen($k2, $job), 'fremde SMS', 'Zu spät');
check(Sms::zuruecknehmen($k, $job) === false, 'ohne Akteneintrag');
check(Sms::zuruecknehmen($k, $job, null, $schon) === false && $schon === true && str_starts_with(Sms::zurueckMeldung('sms', $schon), 'Schon zurückgenommen'), 'noch einmal: schon zurückgenommen, nicht „unterwegs“');
wirft(fn() => Sms::zuruecknehmen($k2, $job), 'fremde, schon zurückgenommene SMS', 'Zu spät');
check(!str_contains((string)file_get_contents("$dir/daten/senden-zurueck.json"), 'mfa') && (fileperms("$dir/daten/senden-zurueck.json") & 0777) === 0600, 'Merkliste ohne Namen');
// Der Akteneintrag folgt erst nach dem Ablegen der SMS und darf dauern: Die SMS bleibt länger liegen, der Knopf zählt ab der fertigen Seite
check(Sms::haltezeit(0, true) === 0 && Sms::haltezeit(17, false) === 17 && Sms::haltezeit(17, true) === 47 && Sms::haltezeit(37, true) === 60, 'Wartezeit mit Akteneintrag');
check(Sms::knopfRest($k, ['zeit' => 1000, 'ab' => 1017], 1000) === 10 && Sms::knopfRest($k, ['zeit' => 1000, 'ab' => 1017], 1003) === 8 && Sms::knopfRest($k, ['zeit' => 1025, 'ab' => 1042], 1025) === 10
    && Sms::knopfRest($k, ['zeit' => 1034, 'ab' => 1042], 1034) === 2 && Sms::knopfRest($k, ['zeit' => 1040, 'ab' => 1042], 1040) === 0, 'Rest am Knopf nach langsamem T2med');
wirft(fn() => Sms::zuruecknehmen($k, ''), 'ohne Kennung', 'Zu spät');
// Patientenkarte: „Rückgängig“ mit der Kennung des Auftrags; danach geht dieselbe Sendung wieder hinaus
$kk = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_RECHTE' => 'vorgaenge,patienten'], "$dir/verbindungen", "$dir/schluessel");
$kFremd = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa2', 'PRAXISHERZ_RECHTE' => 'vorgaenge,patienten'], "$dir/verbindungen", "$dir/schluessel");
$moritz = ['nummer' => '815', 'vorname' => 'Moritz', 'nachname' => 'Mustermann', 'geburtsdatum' => '1962-05-06'];
$eKarte = ['an' => substr(hash('sha256', '+491707654321'), 0, 12), 'text' => 'Aus der Karte', 'sendung' => str_repeat('ab', 16)];
$vorher = count(glob("$dir/nachrichten/*.json") ?: []);
$a1 = Karte::sms($kk, $t, $moritz, $eKarte);
check(is_array($a1) && $a1['rueckgaengig']['aktion'] === 'sms-zurueck' && in_array($a1['rueckgaengig']['sekunden'], [9, 10], true) && Karte::sms($kk, $t, $moritz, $eKarte)['rueckgaengig']['kennung'] === $a1['rueckgaengig']['kennung']
    && count(glob("$dir/nachrichten/*.json") ?: []) === $vorher + 1, 'Karte: SMS wartet, geht nur einmal hinaus: ' . json_encode($a1));
wirft(fn() => Karte::smsZurueck($kFremd, ['kennung' => $a1['rueckgaengig']['kennung']]), 'Karte: fremde SMS', 'Zu spät');
wirft(fn() => Karte::smsZurueck($k, ['kennung' => $a1['rueckgaengig']['kennung']]), 'Karte: ohne Recht', 'Recht');
check(str_contains(Karte::smsZurueck($kk, ['kennung' => $a1['rueckgaengig']['kennung']]), 'nicht verschickt') && count(glob("$dir/nachrichten/*.json") ?: []) === $vorher && Sms::liste($kk) === [], 'Karte: zurückgenommen');
check(str_starts_with(Karte::smsZurueck($kk, ['kennung' => $a1['rueckgaengig']['kennung']]), 'Schon zurückgenommen'), 'Karte: zweiter Klick');
$a2 = Karte::sms($kk, $t, $moritz, $eKarte);
check($a2['rueckgaengig']['kennung'] !== $a1['rueckgaengig']['kennung'] && count(glob("$dir/nachrichten/*.json") ?: []) === $vorher + 1, 'Karte: danach wieder schickbar');
Karte::smsZurueck($kk, ['kennung' => $a2['rueckgaengig']['kennung']]);
// Fremde Nummer: SMS geht hinaus, aber kein Akteneintrag beim aufgerufenen Patienten.
$vorher = count($t->aufrufe);
$m = Sms::senden($k, $t, '0171 7654321', 'Bitte rufen Sie uns an.', true, 'TEL');
check(str_contains($m, 'Kein Akteneintrag') && count($t->aufrufe) === $vorher && count(glob("$dir/nachrichten/*.json") ?: []) === 2, 'fremde Nummer ohne Akteneintrag');
$t->status = 403;
check(str_contains(Sms::senden($k, $t, '0170 1234567', 'Text', true, 'TEL'), 'Akteneintrag ist nicht gelungen'), 'abgelehnter Akteneintrag wird gemeldet');
$t->status = 200;
$html = Ansicht::sms(['bereit' => true, 'gesendet' => [['job' => 'x', 'zeit' => strtotime('2026-12-06 09:00'), 'name' => 'Max Mustermann', 'stand' => ['stand' => 'gesendet', 'meldung' => '']]]] + $kontext, 'SMS wird verschickt.', null);
check(str_contains($html, 'Max Mustermann</span><span class="tag ok">gesendet</span>') && str_contains($html, 'SMS wird verschickt.'), 'Zuletzt gesendet auf der Seite');
Akte::vergessen($k);
check(Akte::aktuell($k) === null, 'vergessen');
// ---- Akteneintrag ohne Aufruf aus der Akte (Anmeldung der Basis) ----
final class OhneT2med extends T2med {
    public array $aufrufe = [];
    public array $gesucht = [];
    public function kontextOhneAkte(array $zugang, array $patient): array { $this->gesucht[] = [$zugang['token'], $patient]; return ['kontext' => 'ctx-ohne', 'patient' => []]; }
    protected function senden(string $url, string $token, string $methode = 'GET', ?array $koerper = null, string $profil = ''): array {
        $this->aufrufe[] = [$url, $token, $methode, $koerper];
        return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => '201 Created']]]]];
    }
}
$to = new OhneT2med(['base_url' => $basis, 'launch_urls' => [], 'api_key' => 'test-schluessel']);
// Geschaltet wird nur in der Basis (Zugang je Modul): ohne Zugang kein Eintrag, der frühere Schalter des Moduls gilt nicht mehr
file_put_contents("$dir/daten/akte/ohne-akte.an", '1');
check(!Akte::ohneAkteAn($k), 'ohne Zugang der Basis aus');
wirft(fn() => Akte::schreibenOhneAkte($k, $to, $id, $v, [$tb], '4711', 'Eintrag', 'TEL'), 'ohne Zugang der Basis', 'Zugang zu T2med');
@mkdir("$dir/zugang", 0700);
file_put_contents("$dir/zugang/telefon.json", json_encode(['token' => 'geraet-token', 'bis' => time() + 3600]));
file_put_contents("$dir/verbindungen/telefon.json", json_encode(NAMEN + ['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => false], 't2med_geraet' => ['datei' => "$dir/zugang/telefon.json", 'lanr' => '123456789']]));
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");
wirft(fn() => Akte::schreibenOhneAkte($k, $to, $id, $v, [$tb], '4712', 'Eintrag', 'TEL'), 'andere Nummer aus dem Browser', 'nicht eindeutig');
wirft(fn() => Akte::schreibenOhneAkte($k, $to, $id, $v, [$tb, ['vorname' => 'Moritz'] + $tb], '4711', 'Eintrag', 'TEL'), 'nicht eindeutig', 'nicht eindeutig');
check($to->aufrufe === [] && $to->gesucht === [], 'bis hier nichts an T2med');
Akte::schreibenOhneAkte($k, $to, $id, $v, [$tb], '4711', 'Rezept bestellt', 'TEL');
$post = end($to->aufrufe);
check($to->gesucht[0][0] === 'geraet-token' && $to->gesucht[0][1] === ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1960-02-01', 'nummer' => '04711']
    && $post[1] === 'geraet-token' && $post[3]['entry'][0]['resource']['identifier'][0]['value'] === 'ctx-ohne' && $post[3]['entry'][0]['resource']['valueString'] === 'Rezept bestellt', 'Eintrag ohne Aufruf: ' . json_encode($post));
check(Akte::ohneAkteAn($k), 'mit Zugang der Basis an');
Ansicht::$bereich = 'akte';
$html = Ansicht::rueckfragen(['admin' => true, 'kuerzel' => 'WEB'], 'tok', null, null);
check(!str_contains($html, 'name="ohne_akte"') && str_contains($html, 'value="WEB"') && str_contains($html, 'href="/verwaltung/t2med?reiter=zugang#zugang-telefon"') && !str_contains(Ansicht::rueckfragen(['kuerzel' => 'WEB'], 'tok', null, null), 'reiter=zugang'), 'kein eigener Schalter mehr, Verweis auf die Basis nur für Admins');
Ansicht::$bereich = '';
// ---- Zugang „GDT“: Eintrag ohne Aufruf nur an den PC dieses Browsers ----
@mkdir("$dir/gdt-erg", 0770);
file_put_contents("$dir/verbindungen/telefon.json", json_encode(NAMEN + ['t2med_zugang' => ['weg' => 'gdt', 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt-erg"]]));
$kg = static fn(?array $pc) => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)]
    + ($pc !== null ? ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode($pc))] : []), "$dir/verbindungen", "$dir/schluessel");
$to->aufrufe = [];
wirft(fn() => Akte::schreibenOhneAkte($kg(null), $to, $id, $v, [$tb], '4711', 'Rückruf erledigt', 'TEL'), 'GDT ohne erkannten PC', 'Diesen PC erkennen');
wirft(fn() => Akte::schreibenOhneAkte($kg(['id' => str_repeat('d', 16), 'name' => 'PC-Empfang', 'online' => false]), $to, $id, $v, [$tb], '4711', 'Rückruf erledigt', 'TEL'), 'GDT mit Agent ohne Verbindung', 'meldet sich nicht');
check(glob("$dir/gdt-erg/gdt-*.json") === [], 'GDT: bis hier nichts geschickt');
// Ist nur GDT an, bekommt das Modul keine FHIR-Verbindung (keine Adresse) – der Eintrag geht trotzdem
Akte::schreibenOhneAkte($kg(['id' => str_repeat('d', 16), 'name' => 'PC-Empfang', 'online' => true]), new T2med([]), $id, $v, [$tb], '4711', 'Rückruf erledigt', 'TEL');
$g = glob("$dir/gdt-erg/gdt-*.json");
$j = json_decode((string)file_get_contents($g[0] ?? '/dev/null'), true);
check(count($g) === 1 && ($j['platz'] ?? '') === str_repeat('d', 16) && ($j['patient']['nummer'] ?? '') === '4711' && str_contains((string)($j['text'] ?? ''), 'Rückruf erledigt') && $to->aufrufe === [],
    'GDT ohne Aufruf an den PC des Browsers, kein FHIR: ' . json_encode($j));
check(str_contains(json_encode(Vorgaenge::kommentare($k, $id), JSON_UNESCAPED_UNICODE), 'Akteneintrag: In die Akte per GDT.'), 'Weg im Verlauf');
// Aufruf über FHIR läuft gleich ab, GDT ist zusätzlich an: Eintrag per GDT nach der Nummer aus dem Aufruf, mit Grund im Verlauf
file_put_contents("$dir/verbindungen/telefon.json", json_encode(NAMEN + ['t2med_zugang' => ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt-erg"]]));
foreach ($g as $f) unlink($f);
$kp = $kg(['id' => str_repeat('d', 16), 'name' => 'PC-Empfang', 'online' => true]);
$r9 = Akte::starten($ein, $t, $kp, 'praxisherz.example.org');
parse_str((string)parse_url($r9['url'], PHP_URL_FRAGMENT), $t9);
Akte::einloesen((string)$t9['launch'], $t, $kp);
$nr9 = ltrim((string)Akte::aktuell($kp)['patient']['nummer'], '0');
$vorher = count($t->aufrufe);
Akte::schreiben($kp, $t, $id, $v, 'Kurz vor Ablauf', 'TEL', (int)Akte::aktuell($kp)['bis'] - 60);
$j = json_decode((string)file_get_contents(glob("$dir/gdt-erg/gdt-*.json")[0] ?? '/dev/null'), true);
check(count($t->aufrufe) === $vorher && $nr9 !== '' && ($j['patient']['nummer'] ?? '') === $nr9 && str_contains(json_encode(Vorgaenge::kommentare($k, $id), JSON_UNESCAPED_UNICODE), 'per GDT, weil der Zugang aus T2med gleich abläuft'), 'Aufruf läuft ab: per GDT');
// Serverfehler von T2med: ungeklärt, nicht per GDT weiter
$t->status = 500;
wirft(fn() => Akte::schreiben($kp, $t, $id, $v, 'Serverfehler', 'TEL'), 'ungeklärter Ausgang', 'zuerst in der Akte nachsehen');
check(count(glob("$dir/gdt-erg/gdt-*.json")) === 1, 'ungeklärt: keine zweite Übergabe per GDT');
$t->status = 200;
Akte::vergessen($kp);
// Ohne Whisper: Name aus dem zugeordneten Patienten statt „(Aufnahme anhören)“ (Hinweis des Nutzers 20.12.2026)
$ohne = ['typ' => 'rezeptbestellung', 'daten' => ['vorname' => Vorgaenge::OHNE_TEXT, 'nachname' => Vorgaenge::OHNE_TEXT]];
check(Antworttexte::einsetzen('{{anrede}}, Ihr Rezept liegt bereit.', $ohne, ['name' => 'Praxis']) === 'Guten Tag, Ihr Rezept liegt bereit.', 'ohne Name keine Platzhalter im Text');
check(Antworttexte::einsetzen('{{anrede}}, Ihr Rezept liegt bereit.', $ohne, ['name' => 'Praxis'], null, ['vorname' => 'Max', 'nachname' => 'Mustermann']) === 'Guten Tag Max Mustermann, Ihr Rezept liegt bereit.', 'Name vom zugeordneten Patienten');
// Anrede mit „Frau/Herr“: nur beim gewählten oder sicher zugeordneten erwachsenen Patienten, E-Mails nur, wenn er selbst schreibt
$erika = ['vorname' => 'Erika', 'nachname' => 'Mustermann', 'geburt' => '1970-03-04', 'geschlecht' => 'female', 'nummer' => ''];
$satz = static fn(array $d, ?array $p): string => Antworttexte::einsetzen('{{anrede}}, {{vorname}} {{nachname}}', ['typ' => 'termin', 'daten' => $d], [], null, $p);
check($satz([], $erika) === 'Guten Tag Frau Mustermann, Erika Mustermann' && $satz([], ['geschlecht' => 'male'] + $erika) === 'Guten Tag Herr Mustermann, Erika Mustermann', 'gewählter Patient: ' . $satz([], $erika));
check($satz(['vorname' => 'Erika', 'nachname' => 'Mustermann', 'geschlecht' => 'female', 'geburtsdatum' => '04.03.1970'], null) === 'Guten Tag Erika Mustermann, Erika Mustermann', 'nicht zugeordnet: neutral, auch wenn das Anliegen ein Geschlecht nennt');
check(str_starts_with($satz([], ['geschlecht' => ''] + $erika), 'Guten Tag Erika Mustermann,') && str_starts_with($satz([], ['geburt' => date('Y-m-d', strtotime('-8 years'))] + $erika), 'Guten Tag Erika Mustermann,'), 'Geschlecht unbekannt oder Kind: neutral');
check(str_starts_with($satz(['nachname' => 'Mustermann'], $erika + ['gruende' => ['nummer', 'name']]), 'Guten Tag Erika Mustermann,') && str_starts_with($satz(['nachname' => 'Mustermann'], $erika + ['gruende' => ['nummer', 'geburt']]), 'Guten Tag Frau Mustermann,')
    && str_starts_with($satz(['vorname' => 'Erika', 'nachname' => 'Mustermann'], $erika + ['gruende' => ['nummer', 'name']]), 'Guten Tag Frau Mustermann,'), 'nur Nummer und Nachname: vielleicht jemand aus der Familie');
$post = static fn(string $vor, string $nach): array => ['daten' => ['quelle' => 'email', 'vorname' => $vor, 'nachname' => $nach]];
check(str_starts_with(Vorgaenge::mailVorlage($post('Erika', 'Mustermann'), $erika), "Guten Tag Frau Mustermann,\n\nvielen Dank") && str_starts_with(Vorgaenge::mailVorlage($post('Otto', 'Mustermann'), $erika), "Guten Tag Otto Mustermann,\n")
    && str_starts_with(Vorgaenge::mailVorlage($post('Erika', 'Mustermann')), "Guten Tag Erika Mustermann,\n") && str_starts_with(Vorgaenge::mailVorlage($post('', ''), $erika), "Guten Tag,\n"), 'Antwort per E-Mail: Patient selbst, Angehöriger, nicht zugeordnet, ohne Namen');
check($satz($post('Otto', 'Mustermann')['daten'], $erika) === 'Guten Tag Otto Mustermann, Erika Mustermann' && str_starts_with($satz($post('', '')['daten'], $erika), 'Guten Tag Erika Mustermann,'), 'Texte in der E-Mail: gleiche Regel, übrige Platzhalter unverändert');
$html = Ansicht::sms(['patient' => $erika + ['telefone' => ['0170 1234567']], 'bereit' => true] + $kontext, null, null);
check(str_contains($html, 'data-sms-text="Guten Tag Frau Mustermann, Ihr Rezept ist heute per Post'), 'Seite SMS');
$ordnerVor = PraxisherzPatienten::$ordner;
zentral("$dir/patienten-anrede", static fn($z) => $z::speichern(0, ['vorname' => 'Erika', 'nachname' => 'Mustermann', 'geburt' => '04.03.1970', 'nummer' => '816', 'geschlecht' => 'female', 'handy' => '0170 7654321'], 'patient', 'Test'));
check(str_starts_with($satz([], ['nummer' => '816', 'geschlecht' => ''] + $erika), 'Guten Tag Frau Mustermann,'), 'T2med ohne Geschlecht: aus dem Verzeichnis');
mkdir("$dir/v-anrede"); file_put_contents("$dir/v-anrede/telefon.json", json_encode(NAMEN + ['nachrichten' => ['ausgang' => "$dir/nachrichten", 'sms' => true, 'mail' => false]]));
$kRecht = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_RECHTE' => 'patienten,vorgaenge'], "$dir/v-anrede", "$dir/schluessel");
check(str_starts_with(Karte::mehr($kRecht, ['nummer' => '816', 'vorname' => 'Erika', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-03-04'])['sms']['texte'][0]['text'] ?? '', 'Guten Tag Frau Mustermann, '), 'SMS aus der Patientenkarte');
// Handynummer nur aus einem Fragebogen, noch nicht bestätigt: Die Karte bietet nur den neutralen Text an und sagt, was fehlt; eigener Text nur nach der Rückfrage
zentral("$dir/patienten-anrede", static function ($z): void { $z::speichern(0, ['vorname' => 'Tim', 'nachname' => 'Muster', 'geburt' => '05.05.1965', 'nummer' => '818'], 'patient', 'Test'); $z::melden(['format' => 1, 'patient' => ['nummer' => '818', 'vorname' => 'Tim', 'nachname' => 'Muster', 'geburtsdatum' => '1965-05-05'], 'handy' => '+491715556667'], 'fragebogen'); });
$tim = ['nummer' => '818', 'vorname' => 'Tim', 'nachname' => 'Muster', 'geburtsdatum' => '1965-05-05'];
$x = Karte::mehr($kRecht, $tim)['sms'];
check(count($x['texte']) === 1 && !str_contains($x['texte'][0]['text'], 'Muster') && str_contains($x['hinweis'], 'noch nicht bestätigt') && $x['frage'] === 'Nicht hinterlegt – senden?' && $x['fremd'] === 'ungeprueft', 'Karte: nicht bestätigte Nummer: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
wirft(fn() => Karte::sms($kRecht, $t, $tim, ['an' => $x['kennung'], 'text' => 'Ihr Rezept ist fertig']), 'Karte: eigener Text ohne Rückfrage', 'noch nicht bestätigt');
// Handynummer eines Heims beim Patienten: keine SMS, die Karte sagt, wem sie gehört; dieselbe Nummer wie die Tochter: Hinweis, nach Widerruf auch eine Rückfrage
$hzP = [];
zentral("$dir/patienten-heim", static function ($z) use (&$hzP) {
    $z::speichern(0, ['name' => 'Seniorenheim Beispiel', 'kurz' => 'SH Beispiel', 'telefon' => '0171 4445556', 'fax' => '', 'email_fest' => '', 'kim' => ''], 'fest', 'Test');
    $z::speichern(0, ['vorname' => 'Rita', 'nachname' => 'Heim', 'geburt' => '01.01.1935', 'nummer' => '980', 'handy' => '0171 4445556'], 'patient', 'Test');
    $hzP['paul'] = $z::speichern(0, ['vorname' => 'Paul', 'nachname' => 'Geteilt', 'geburt' => '02.02.1940', 'nummer' => '981', 'handy' => '0170 7654321'], 'patient', 'Test');
    $hzP['anna'] = $z::auskunftSpeichern($hzP['paul'], 0, ['name' => 'Anna Beispiel', 'art' => 'kind', 'telefon' => '0170 7654321'], 'Test');
});
$hzWer = static fn(string $nr, string $vor, string $nach, string $geb): array => PraxisherzKarte::patient(['nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb]);
$hzR = $hzWer('980', 'Rita', 'Heim', '1935-01-01'); $hzPaul = $hzWer('981', 'Paul', 'Geteilt', '1940-02-02');
$m = Karte::mehr($kRecht, $hzR);
check(!isset($m['sms']) && $m['ohne'] === ['sms' => 'handy', 'wem' => 'SH Beispiel'], 'Karte: Heimnummer: ' . json_encode($m));
$m = Karte::mehr($kRecht, $hzPaul)['sms'];
check($m['hinweis'] === 'Die Handynummer gehört auch Anna Beispiel.' && $m['frage'] === '' && strlen($m['fremd']) === 16, 'Karte: Tochter: ' . json_encode($m));
wirft(fn() => Karte::sms($kRecht, $t, $hzPaul, ['an' => $m['kennung'], 'text' => 'Bitte melden.']), 'Karte: ohne den Hinweis geht nichts', 'nichts verschickt');
$hzZahl = count(glob("$dir/nachrichten/*.json") ?: []);
Karte::sms($kRecht, $t, $hzPaul, ['an' => $m['kennung'], 'text' => 'Bitte melden.', 'fremd' => $m['fremd']]);
check(count(glob("$dir/nachrichten/*.json") ?: []) === $hzZahl + 1, 'mit Hinweis geht sie hinaus');
zentral("$dir/patienten-heim", static fn($z) => $z::auskunftWiderrufen($hzP['paul'], $hzP['anna'], 'Test'));
check(Karte::mehr($kRecht, $hzPaul)['sms']['frage'] === 'Trotzdem dorthin senden?', 'Karte: nach dem Widerruf mit Rückfrage');
check((PraxisherzTelefon\Verzeichnis::fremdeNummer(PraxisherzTelefon\Verzeichnis::nachPatientennummer('981'), '+491707654321')['gilt'] ?? null) === false, 'fertige Antwort: nicht mehr mit einem Klick');
// Von selbst zugeordnet, aber der genannte Name ist ein anderer (Namenssuche trifft auch Namensanfänge): nie „Frau/Herr“ des Treffers
$zu = static function (array $p, array $d) use ($dir, $satz): string {
    static $n = 0;
    zentral("$dir/patienten-zu" . ++$n, static fn($z) => $z::speichern(0, $p + ['nummer' => '901', 'geburt' => '01.02.1960', 'handy' => '0170 1234567', 'tel' => ['0170 1234567']], 'patient', 'Test'));
    $e = PraxisherzTelefon\Verzeichnis::zuordnen(PraxisherzTelefon\Verzeichnis::zumAnliegen($d))['p'];
    check($e !== null && $e['sicher'], 'sicherer Treffer: ' . json_encode($d));
    return strstr($satz($d, $e), ',', true);
};
$tf = ['telefon' => '0170 1234567'];
$chr = ['vorname' => 'Christiane', 'nachname' => 'Beispiel', 'geschlecht' => 'female'];
$hans = ['vorname' => 'Hans', 'nachname' => 'Beispiel', 'geschlecht' => 'male'];
foreach ([[$chr, ['vorname' => 'Christian', 'nachname' => 'Beispiel'] + $tf, 'Guten Tag'], [$chr, ['vorname' => 'Christian', 'nachname' => 'Beispiel', 'geburtsdatum' => '05.06.1958'] + $tf, 'Guten Tag'],
    [['vorname' => 'Paula', 'nachname' => 'Muster', 'geschlecht' => 'female'], ['quelle' => 'homepage', 'vorname' => 'Paul', 'nachname' => 'Muster'] + $tf, 'Guten Tag Paul Muster'],
    [$hans, ['vorname' => 'Maria', 'nachname' => 'Beispiel', 'geburtsdatum' => '01.02.1960'] + $tf, 'Guten Tag Hans Beispiel'],
    [$hans, ['quelle' => 'homepage', 'vorname' => 'Maria', 'nachname' => 'Beispiel', 'geburtsdatum' => '01.02.1960'] + $tf, 'Guten Tag Maria Beispiel'],
    [$hans, ['quelle' => 'homepage', 'vorname' => 'Hans', 'nachname' => 'Beispiel'] + $tf, 'Guten Tag Herr Beispiel'], [$chr, ['vorname' => 'Christiane', 'nachname' => 'Beispiel'] + $tf, 'Guten Tag Frau Beispiel'],
    [$hans, ['geburtsdatum' => '01.02.1960'] + $tf, 'Guten Tag Herr Beispiel']] as [$p, $d, $soll])
    check(($ist = $zu($p, $d)) === $soll, "zugeordnet: $ist statt $soll");
check($satz(['vorname' => 'Otto', 'nachname' => 'Mustermann'], $erika) === 'Guten Tag Frau Mustermann, Erika Mustermann', 'von Hand gewählter Patient gilt');
// „Antworten“: ohne eigenen Weg gilt die Voreinstellung der Praxis, auf eine E-Mail bleibt E-Mail vorgewählt
$wunsch = PraxisherzTelefon\AntwortAnsicht::wunsch(...);
mkdir("$dir/weg", 0700);
zentral("$dir/weg", static fn($v) => $v::antwortVorgabeSpeichern('sms'));
check($wunsch(null, ['antwortweg' => '']) === 'sms' && $wunsch(null, ['antwortweg' => 'mail']) === 'mail' && $wunsch(null, ['antwortweg' => ''], 'email') === ''
    && $wunsch(['antwortweg' => ''], null) === '' && $wunsch(null, null) === '', 'Voreinstellung für Patienten');
if ($ordnerVor !== null) zentral($ordnerVor, static fn() => null);
// Erkannte Arten und Mischsymbol (Wunsch des Nutzers 19.12.2026)
$basis = ['typ' => 'sonstiges', 'daten' => ['_kienzlefon' => ['ivr_kategorie' => 'rezept_ueberweisung']], 'kommentare' => []];
check(Ansicht::erkannteArten($basis) === ['rezeptbestellung'], 'einfacher Ablauf ohne Weiteres: Rezept');
$ki = static fn(string $t): array => ['kommentare' => [['art' => 'ki', 'text' => $t]]] + $basis;
check(Ansicht::erkannteArten($ki('Überweisung zur Kardiologie. Nicht dringend.')) === ['ueb_req'], 'KI: Überweisung');
check(Ansicht::erkannteArten($ki('**Rezept** für Ramipril und Überweisung zum Orthopäden.')) === ['rezeptbestellung', 'ueb_req'], 'KI: Rezept und Überweisung');
check(Ansicht::erkannteArten(['typ' => 'termin', 'daten' => ['medikamente' => 'Ramipril 5 mg'], 'kommentare' => []]) === ['termin', 'rezeptbestellung'], 'Art und Feld');
check(Ansicht::erkannteArten(['typ' => 'sonstiges', 'daten' => [], 'kommentare' => []]) === [], 'unbekannt');
// Genau ein grüner Hauptschritt je Art: Rückruf oder Termin ⇒ „Zurückrufen“ (auch neben einem Rezept), sonst „Erledigt“
$wege = static function (array $daten, bool $waehlen) use ($v, $praxis): array {
    $x = ['typ' => 'mehrere_anliegen', 'daten' => $daten + ['telefon' => '01701234567'] + $v['daten'], 'kommentare' => []] + $v;
    $h = Ansicht::start([$x], 'neu', ['neu' => 1, 'bearbeitung' => 0], $x, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => $waehlen, 'akte' => [], 'sms' => ['bereit' => true, 'praxis' => $praxis['name'], 'praxis_daten' => $praxis, 'stand' => []]], null, null);
    preg_match('/<div class="tf-aktionen">(.*?)<span class="tf-akt-ende">/s', $h, $zeile);
    preg_match_all('/<button[^>]*class="(primary|secondary)[^>]*>(?:<svg.*?<\/svg>)?([^<]*)/s', $zeile[1] ?? '', $m);
    return array_map(static fn(string $a, string $t): string => ($a === 'primary' ? '*' : '') . $t, $m[1], $m[2]);
};
$gemischt = ['medikamente' => 'Ramipril 5 mg', 'anliegen_liste' => [['typ' => 'rezeptbestellung'], ['typ' => 'termin']]];
check($wege($gemischt, true) === ['*Zurückrufen', 'Antworten', 'Erledigt'], 'Rezept und Termin: Zurückrufen kräftig und vorn: ' . json_encode($wege($gemischt, true), JSON_UNESCAPED_UNICODE));
check($wege($gemischt, false) === ['*Erledigt', 'Antworten'], 'ohne Recht zum Wählen: Erledigt kräftig: ' . json_encode($wege($gemischt, false), JSON_UNESCAPED_UNICODE));
check($wege(['medikamente' => 'Ramipril 5 mg', 'anliegen_liste' => [['typ' => 'rezeptbestellung']]], true) === ['*Erledigt', 'Antworten', 'Zurückrufen'], 'nur Rezept ohne sicheren Patienten: Erledigt kräftig, SMS nur als Feld, Zurückrufen direkt sichtbar');
// SMS-Feld: Rezept vom Anrufbeantworter vorbelegt und mit „SMS senden und erledigt“; bei zwei Wünschen bleibt das Anliegen offen
$hatNummer = zentral("$dir/patienten-feld", static fn($z) => $z::eintrag($z::speichern(0, ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.02.1960', 'nummer' => '4711', 'handy' => '0170 1234567'], 'patient', 'Test')));
$smsFeld = static function (array $x) use ($v, $praxis, $hatNummer): string {
    $x = $x + ['kommentare' => []] + $v;
    $x['daten'] += ['telefon' => '01701234567'];
    $h = Ansicht::start([$x], 'neu', ['neu' => 1, 'erledigt' => 3], $x, ['csrf' => 'tok', 'ich' => 'mfa1', 'waehlen' => false, 'akte' => [], 'zugeordnet' => $hatNummer, 'sms' => ['bereit' => true, 'praxis' => $praxis['name'], 'praxis_daten' => $praxis, 'stand' => []]], null, null);
    return preg_match('/<section [^>]*class="tf-weg tf-sms".*?<\/section>/s', $h, $m) ? $m[0] : '';
};
$h = $smsFeld($taste1('Ich brauche Ramipril 5 mg.'));
check(preg_match('/<textarea[^>]*>[^<]*Ihr E-Rezept liegt auf Ihrer Versichertenkarte/', $h) === 1 && str_contains($h, 'SMS senden und erledigt') && preg_match('/class="vg-chip on"[^>]*>E-Rezept auf der Karte</', $h) === 1, 'Rezeptwunsch vom Band: Rezepttext vorgewählt');
$h = $smsFeld($liste(['typ' => 'rezeptbestellung', 'medikamente' => 'Ramipril'], ['typ' => 'sonstiges', 'anliegen' => 'Bitte um Rückruf']));
check(preg_match('/<textarea[^>]*>[^<]*Ihr E-Rezept/', $h) === 1 && !str_contains($h, 'senden und erledigt') && preg_match('/data-offen="1"[^>]*>E-Rezept auf der Karte</', $h) === 1 && preg_match('/data-offen="1"[^>]*>Erledigt</', $h) === 0, 'zwei Wünsche: nach der SMS zum Rezept bleibt das Anliegen offen');
echo "antworten.php: alles in Ordnung\n";
