<?php
declare(strict_types=1);
// Gemeinsamer T2med-Zugriff der Basis für Module (\PraxisherzFhir, core_api 4): Prüfungen ohne echten T2med-Server.
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

$fehler = 0;
function pruefe(bool $ok, string $text): void { global $fehler; if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); } }
function wirft(callable $f, string $teil): bool { try { $f(); } catch (Throwable $e) { return str_contains($e->getMessage(), $teil); } return false; }

/** T2med nachgestellt: merkt sich die Anfragen, Antworten der Reihe nach. */
final class NachFhir extends PraxisherzFhir {
    public array $anfragen = [];
    public array $antworten = [];
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array {
        $this->anfragen[] = compact('url', 'token', 'methode', 'body', 'mehr', 'profil');
        return array_shift($this->antworten) ?? ['status' => 500, 'body' => null];
    }
}
$basis = 'https://t2med.example.org/aps/fhir/api/r4';
$f = new NachFhir(['base_url' => $basis . '/', 'launch_urls' => ['https://192.0.2.7/aps/fhir/api/r4/'], 'api_key' => 'beispiel']);

// Adressen aus dem Aufruf: nur hinterlegte, nur https
pruefe($f->erlaubt($basis) && $f->erlaubt('https://192.0.2.7/aps/fhir/api/r4'), 'hinterlegte Adressen erlaubt');
pruefe(!$f->erlaubt('https://fremd.example.org/fhir') && !$f->erlaubt('') && !$f->erlaubt('http://192.0.2.7/aps/fhir/api/r4'), 'fremde Adresse und http abgelehnt');
pruefe($f->basisUrl() === $basis && !$f->ohneSchluessel(), 'Basisadresse ohne Schrägstrich');
pruefe(wirft(fn() => (new PraxisherzFhir([]))->basisUrl(), 'nicht eingerichtet') && (new PraxisherzFhir([]))->ohneSchluessel(), 'ohne Einrichtung klare Meldung');
pruefe(wirft(fn() => PraxisherzFhir::kontextPruefen('a/b'), 'Ungültiger T2med-Kontext'), 'Kontext geprüft');

// Patient zum Kontext
$patient = ['resourceType' => 'Patient', 'id' => 'p1', 'gender' => 'male', 'birthDate' => '1970-04-01',
    'name' => [['given' => ['Max'], 'family' => "Muster\x01mann"]],
    'identifier' => [['system' => PraxisherzFhir::NUMMER, 'value' => '4711'], ['system' => PraxisherzFhir::KONTEXT, 'value' => 'k1']],
    'telecom' => [['system' => 'phone', 'value' => '0711 1234', 'rank' => 2], ['system' => 'email', 'value' => 'max@example.org', 'rank' => 1], ['system' => 'phone', 'value' => '0000', 'use' => 'old']],
    'address' => [['line' => ['Hauptstr. 1'], 'postalCode' => '70173', 'city' => 'Stuttgart']]];
$f->antworten[] = ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => $patient]]]];
$p = $f->patient('k1', 'token');
pruefe($p['id'] === 'p1' && $p['nummer'] === '4711' && $p['nachname'] === 'Muster mann' && $p['name'] === 'Max Muster mann', 'Patient gelesen, Steuerzeichen entfernt');
pruefe($p['telefon'] === '0711 1234' && $p['email'] === 'max@example.org' && $p['adresse'] === 'Hauptstr. 1, 70173 Stuttgart' && $p['geschlecht'] === 'male', 'Kontakt und Anschrift');
pruefe($f->anfragen[0]['url'] === $basis . '/Patient?identifier=' . rawurlencode(PraxisherzFhir::KONTEXT . '|k1') && $f->anfragen[0]['methode'] === 'GET', 'Suche über den Kontext');
$f->antworten[] = ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['resource' => $patient], ['resource' => $patient]]]];
pruefe(wirft(fn() => $f->patient('k1', 't'), 'nicht eindeutig'), 'zwei Patienten = nicht eindeutig');
$f->antworten[] = ['status' => 403, 'body' => null];
pruefe(wirft(fn() => $f->patient('k1', 't'), 'HTTP 403'), 'Ablehnung mit Statuscode');

// Kontakt ändern: nur Telefon ersetzen, E-Mail zusätzlich, If-Match mit Version
$f->anfragen = [];
$mit = static fn(array $tel, string $v = '', array $x = []): array => ['status' => 200, 'body' => $x + ['telecom' => array_map(static fn(string $w): array => ['system' => str_contains($w, '@') ? 'email' : 'phone', 'value' => $w], $tel)] + $patient + ($v !== '' ? ['meta' => ['versionId' => $v]] : [])];
$f->antworten = [['status' => 200, 'body' => $patient + ['meta' => ['versionId' => 'p1/_history/7']]], ['status' => 200, 'body' => null], $mit(['0711 9999', 'max@example.org', 'neu@example.org'], '8')];
$g = $f->kontaktSchreiben('p1', 't', '0711 9999', 'neu@example.org', ['email']);
$put = $f->anfragen[1];
pruefe($g === ['telefon' => true, 'email' => true] && $put['methode'] === 'PUT' && in_array('If-Match: W/"7"', $put['mehr'], true), 'Kontakt mit If-Match geschrieben');
$tel = array_column(array_filter($put['body']['telecom'], fn($c) => ($c['use'] ?? '') !== 'old'), 'value');
pruefe(in_array('0711 9999', $tel, true) && !in_array('0711 1234', $tel, true) && in_array('max@example.org', $tel, true) && in_array('neu@example.org', $tel, true), 'Telefon ersetzt, E-Mail ergänzt');
pruefe(array_column($f->anfragen, 'methode') === ['GET', 'PUT', 'GET'], 'frisch gelesen, geschrieben, kontrolliert');

/** Ergebnis von kontaktSchreiben: true = geändert, false = stand schon so, sonst die Ausnahme. */
$k = static function (array $antworten, array $bestaetigt = [], array $zusatz = [], ?NachFhir $wer = null) use ($f): mixed {
    $wer ??= $f; $wer->anfragen = []; $wer->antworten = $antworten;
    try { return $wer->kontaktSchreiben('p1', 't', '0711 5555', '', $zusatz, $bestaetigt)['telefon']; } catch (Throwable $e) { return $e; }
};
$puts = static fn(?NachFhir $wer = null): int => count(array_keys(array_column(($wer ?? $f)->anfragen, 'methode'), 'PUT'));
$ok = ['status' => 200, 'body' => null];
// Keine Versionsnummer: nie von selbst schreiben, sondern fragen
$x = $k([$mit(['0711 1234'])]);
pruefe($x instanceof PraxisherzKontaktFrage && $puts() === 0 && $x->offen === ['telefon' => ['neu' => '0711 5555', 'alt' => '0711 1234']] && !$x->geaendert
    && $x->getMessage() === 'In T2med steht: 0711 1234. Ersetzen durch 0711 5555?', 'ohne Version: Rückfrage, nichts geschrieben');
$x = $k([$mit(['max@example.org'])], [], ['telefon']);
pruefe($x instanceof PraxisherzKontaktFrage && $puts() === 0 && str_contains($x->getMessage(), 'noch nichts'), 'auch zum Eintragen neben Vorhandenes und in ein leeres Feld');
foreach (['', 'abc', 'p1/_history/', '7/8'] as $v) pruefe($k([$mit(['0711 1234'], '', $v === '' ? [] : ['meta' => ['versionId' => $v]])]) instanceof PraxisherzKontaktFrage, 'unbrauchbare Version zählt nicht: ' . $v);
pruefe($k([$mit(['+49 711 5555'])]) === false && $puts() === 0, 'steht schon dort: keine Frage');
// „Ersetzen“: unmittelbar vorher lesen, danach kontrollieren
pruefe($k([$mit(['0711 1234']), $ok, $mit(['0711 5555'])], ['telefon' => '0711/1234']) === true && $puts() === 1 && !preg_grep('/^If-Match/', $f->anfragen[1]['mehr']) && count($f->anfragen) === 3, 'bestätigt: geschrieben und kontrolliert');
$x = $k([$mit(['0711 7777'])], ['telefon' => '0711 1234']);
pruefe($x instanceof PraxisherzKontaktFrage && $x->geaendert && $puts() === 0 && $x->alt() === ['telefon' => '0711 7777'], 'inzwischen anderer Stand: noch einmal fragen');
$x = $k([$mit(['0711 7777'], '9')], ['telefon' => '0711 1234']);
pruefe($x instanceof PraxisherzKontaktFrage && $puts() === 0, 'auch mit Version gilt die Antwort nur für den gezeigten Wert');
pruefe($k([$mit([]), $ok, $mit(['0711 5555'])], ['telefon' => '']) === true, 'gezeigt war „noch nichts“');
pruefe($k([$mit(['0711 7777']), $ok, $mit(['0711 7777', '0711 5555'])], ['telefon' => '0711 1234'], ['telefon']) === true && array_column($f->anfragen[1]['body']['telecom'], 'value') === ['0711 7777', '0711 5555'], '„Zusätzlich eintragen“ überschreibt nichts');
$x = $k([$mit(['0711 1234']), $ok, $mit(['0711 8888'])], ['telefon' => '0711 1234']);
pruefe($x instanceof PraxisherzKontaktFrage && $x->geaendert && $x->alt() === ['telefon' => '0711 8888'], 'Kontrolle zeigt einen anderen Stand: fragen');
// Versionskonflikt: nie überschreiben, Rückfrage mit frischem Stand
foreach ([409, 412] as $s) {
    $x = $k([$mit(['0711 1234'], '7'), ['status' => $s, 'body' => null], $mit(['0711 4321'], '8')]);
    pruefe($x instanceof PraxisherzKontaktFrage && $x->geaendert && $puts() === 1 && $x->alt() === ['telefon' => '0711 4321'], $s . ': Rückfrage mit frischem Stand');
}
pruefe($k([$mit(['0711 1234'], '7'), ['status' => 409, 'body' => null], $mit(['0711 5555'], '8')]) === true, 'Konflikt, aber der Wert steht inzwischen dort');
$x = $k([$mit(['0711 1234'], '7'), ['status' => 412, 'body' => null], ['status' => 500, 'body' => null]]);
pruefe($x instanceof RuntimeException && !$x instanceof PraxisherzKontaktFrage && str_contains($x->getMessage(), 'inzwischen geändert'), 'Konflikt ohne lesbaren Stand');
// Antwort bleibt aus: Die Kontrolle entscheidet, geschrieben wird nicht noch einmal
pruefe($k([$mit(['0711 1234'], '7'), ['status' => 504, 'body' => null], $mit(['0711 5555'], '8')]) === true && $puts() === 1, 'unklare Antwort, aber gespeichert');
$x = $k([$mit(['0711 1234'], '7'), ['status' => 504, 'body' => null], $mit(['0711 1234'], '7')]);
pruefe($x instanceof RuntimeException && !$x instanceof PraxisherzKontaktFrage && $puts() === 1 && $x->getCode() === 504, 'unklare Antwort, nicht gespeichert');
$x = $k([$mit(['0711 1234'], '7'), $ok, ['status' => 503, 'body' => null]]);
pruefe($x instanceof RuntimeException && str_contains($x->getMessage(), 'ließ sich nicht prüfen'), 'Kontrolle nicht möglich: kein stilles „geschrieben“');
pruefe(($x = $k([$mit(['0711 1234'], '7'), ['status' => 403, 'body' => null]])) instanceof RuntimeException && $x->getCode() === 403 && count($f->anfragen) === 2, 'Ablehnung mit Status');
// Rückfrage ausgeschaltet (Einrichtung → T2med): schreibt ohne Versionsnummer, fragt aber bei Konflikt und abweichender Kontrolle
$aus = new NachFhir(['base_url' => $basis, 'api_key' => 'beispiel', 'kontakt_rueckfrage' => false]);
pruefe($k([$mit(['0711 1234']), $ok, $mit(['0711 5555'])], [], [], $aus) === true && array_column($aus->anfragen, 'methode') === ['GET', 'PUT', 'GET'], 'aus: frisch lesen, schreiben, kontrollieren');
pruefe($k([$mit(['0711 1234']), $ok, $mit(['0711 9999'])], [], [], $aus) instanceof PraxisherzKontaktFrage, 'aus: abweichende Kontrolle fragt trotzdem');
pruefe($k([$mit(['0711 1234']), ['status' => 409, 'body' => null], $mit(['0711 9999'])], [], [], $aus) instanceof PraxisherzKontaktFrage, 'aus: Konflikt fragt trotzdem');
foreach ([null, 0, '', 'nein'] as $w) pruefe($k([$mit(['0711 1234'])], [], [], new NachFhir(['base_url' => $basis, 'kontakt_rueckfrage' => $w])) instanceof PraxisherzKontaktFrage, 'nur ein echtes „aus“ schaltet die Rückfrage ab');
// Gezeigt und ersetzt wird dieselbe Angabe
$viele = ['telecom' => [['system' => 'phone', 'value' => '0170 1111111', 'rank' => 2], ['system' => 'phone', 'value' => '0711 1', 'rank' => 1], ['system' => 'sms', 'value' => '0170 2222222', 'rank' => 1]]] + $patient;
pruefe(PraxisherzFhir::kontaktAlt('telefon', '0170 3333333', PraxisherzFhir::patientLesen($viele)) === '0170 2222222' && PraxisherzFhir::kontaktAlt('email', 'a@example.org', PraxisherzFhir::patientLesen($viele)) === '', 'bisheriger Wert derselben Art');
$f->antworten = [['status' => 200, 'body' => $viele]];
try { $f->kontaktSchreiben('p1', 't', '0170 3333333', ''); pruefe(false, 'müsste fragen'); } catch (PraxisherzKontaktFrage $x) { pruefe($x->alt() === ['telefon' => '0170 2222222'], 'dieselbe Handynummer in der Frage'); }
$f->antworten = [];

// Dokument und Transaktion
$f->anfragen = [];
$f->antworten[] = ['status' => 201, 'body' => null];
$f->dokumentAblegen('k1', 't', '%PDF-1.4 beispiel', "Befund\x07 Herz/Lunge", 1700000000);
$d = $f->anfragen[0];
pruefe($d['url'] === $basis . '/DocumentReference' && $d['profil'] === '' && $d['body']['meta']['profile'] === [PraxisherzFhir::ANHANG], 'DocumentReference angelegt');
pruefe($d['body']['content'][0]['attachment']['title'] === 'Befund  HerzLunge.pdf' && $d['body']['description'] === 'Befund  Herz/Lunge', 'Titel und Dateiname bereinigt');
pruefe(wirft(fn() => $f->dokumentAblegen('k1', 't', 'kein pdf', 'x', 0), 'ungültig'), 'kein PDF abgelehnt');
$f->antworten[] = ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => '201 Created']], ['response' => ['status' => '400', 'outcome' => ['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'error', 'diagnostics' => "Kürzel\nunbekannt"]]]]]]]];
pruefe(wirft(fn() => $f->transaktionSenden('t', ['resourceType' => 'Bundle']), 'Auskunft von T2med: Kürzel unbekannt'), 'jeder Teil der Transaktion geprüft');
$f->antworten[] = ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => [['response' => ['status' => '201 Created']]]]];
$f->transaktionSenden('t', ['resourceType' => 'Bundle']);
pruefe(end($f->anfragen)['url'] === $basis, 'Transaktion an die Basisadresse');

// Antwortprüfung
pruefe(!wirft(fn() => PraxisherzFhir::antwortPruefen(201, null), ''), '2xx ohne Fehler angenommen');
pruefe(wirft(fn() => PraxisherzFhir::antwortPruefen(200, ['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'error']]]), 'HTTP 200'), 'Fehler im OperationOutcome trotz 200');
pruefe(PraxisherzFhir::fehlerText(['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'warning', 'diagnostics' => 'x']]]) === null, 'Warnung ist kein Fehler');
pruefe(wirft(fn() => PraxisherzFhir::antwortPruefen(413, null), 'zu groß'), '413 verständlich');

// Echte Anfrage: ohne Schlüssel keine Verbindung, unerreichbarer Server mit Meldung ohne Zugangsdaten
$echt = new class(['base_url' => 'https://127.0.0.1:1/fhir', 'api_key' => 'geheim-beispiel']) extends PraxisherzFhir {
    public function lesen(string $url): array { return $this->anfrage($url, 'token-beispiel'); }
};
pruefe(wirft(fn() => (new class([]) extends PraxisherzFhir { public function lesen(): array { return $this->anfrage('https://127.0.0.1:1/', 't'); } })->lesen(), 'API-Schlüssel'), 'ohne Schlüssel keine Anfrage');
try { $echt->lesen('https://127.0.0.1:1/fhir/Patient'); pruefe(false, 'unerreichbar müsste werfen'); }
catch (RuntimeException $e) { pruefe(str_contains($e->getMessage(), 'nicht erreichbar') && !str_contains($e->getMessage(), 'geheim') && !str_contains($e->getMessage(), 'token'), 'Meldung ohne Zugangsdaten'); }

// Die Module nutzen den gemeinsamen Zugriff (kein eigenes cURL mehr; die Kasse hat einen eigenen Aufbau und bleibt)
$repo = dirname(__DIR__, 2);
foreach (['signatur/src/Fhir.php' => 'Fhir', 'fragebogen/src/Fhir.php' => 'Fhir', 'sono/src/Fhir.php' => 'Fhir', 'dokumente/src/Fhir.php' => 'Fhir', 'telefon/src/T2med.php' => 'T2med'] as $datei => $klasse) {
    $q = (string)file_get_contents("$repo/modules/$datei");
    pruefe(str_contains($q, "class $klasse extends \\PraxisherzFhir") && !str_contains($q, 'curl_'), "$datei erbt von PraxisherzFhir");
    $toml = (string)file_get_contents("$repo/modules/" . strtok($datei, '/') . '/module.toml');
    pruefe(preg_match('/^core_api = "(\d+)"$/m', $toml, $m) === 1 && (int)$m[1] >= 4, "$datei verlangt core_api 4");
}

// Kontext ohne Aufruf aus der Akte (Device Flow): Suche, Prüfung der Patientennummer, Arzt, Ort, Encounter, Kontrolle
$zugang = ['token' => 'zugang', 'lanr' => '123456789', 'bsnr' => ''];
$pat = fn(string $id, string $nr) => ['resourceType' => 'Patient', 'id' => $id, 'birthDate' => '1970-04-01', 'name' => [['given' => ['Max'], 'family' => 'Mustermann']],
    'identifier' => [['system' => PraxisherzFhir::NUMMER, 'value' => $nr]]];
$bundle = fn(array ...$r) => ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => array_map(fn($x) => ['resource' => $x], $r)]];
$suche = ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'nummer' => '0035'];
$g = new NachFhir(['base_url' => $basis, 'api_key' => 'beispiel']);
$g->antworten = [$bundle($pat('p-35', '35'), $pat('p-36', '36')), $bundle(['resourceType' => 'Practitioner', 'id' => 'arzt-1']),
    $bundle(['resourceType' => 'Organization', 'id' => 'ort-1', 'identifier' => [['value' => '987654321']]]),
    ['status' => 201, 'body' => null, 'location' => $basis . '/Encounter/K-9/_history/0'], $bundle($pat('p-35', '35'))];
$r = $g->kontextOhneAkte($zugang, $suche);
pruefe($r['kontext'] === 'K-9' && $r['patient']['id'] === 'p-35', 'Kontext ohne Akte: ' . json_encode($r));
pruefe($g->anfragen[0]['url'] === $basis . '/Patient?family=Mustermann&given=Max&birthdate=1970-04-01' && $g->anfragen[0]['token'] === 'zugang', 'Suche nach Name und Geburtsdatum');
pruefe($g->anfragen[1]['url'] === $basis . '/Practitioner?identifier=123456789' && $g->anfragen[2]['url'] === $basis . '/Organization?practitioner=arzt-1', 'Arzt und Ort');
pruefe($g->anfragen[3]['methode'] === 'POST' && $g->anfragen[3]['url'] === $basis . '/Encounter' && $g->anfragen[3]['body']['subject']['reference'] === 'Patient/p-35'
    && $g->anfragen[3]['profil'] === PraxisherzT2med::ENCOUNTER, 'Encounter für den richtigen Patienten');
pruefe(str_contains($g->anfragen[4]['url'], rawurlencode(PraxisherzFhir::KONTEXT . '|K-9')) && count($g->anfragen) === 5, 'Kontrolle über den neuen Kontext');
// andere Patientennummer, nicht eindeutig, ohne Nummer, ohne LANR, mehrere Orte ohne BSNR, Kontrolle mit fremdem Patienten
$g = new NachFhir(['base_url' => $basis, 'api_key' => 'beispiel']);
$g->antworten = [$bundle($pat('p-36', '36'))];
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, $suche), 'keinen Patienten') && count($g->anfragen) === 1, 'andere Patientennummer: nichts angelegt');
$g->antworten = [$bundle($pat('p-35', '35'), $pat('p-35b', '35'))];
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, $suche), 'nicht eindeutig'), 'zwei Treffer');
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, ['nummer' => ''] + $suche), 'Ohne Patientennummer'), 'ohne Nummer');
pruefe(wirft(fn() => $g->kontextOhneAkte(['lanr' => ''] + $zugang, $suche), 'LANR'), 'ohne LANR');
$g->antworten = [$bundle($pat('p-35', '35')), $bundle(['resourceType' => 'Practitioner', 'id' => 'arzt-1']), $bundle(['resourceType' => 'Organization', 'id' => 'o1'], ['resourceType' => 'Organization', 'id' => 'o2'])];
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, $suche), 'BSNR'), 'mehrere Betriebsstätten ohne BSNR');
$g = new NachFhir(['base_url' => $basis, 'api_key' => 'beispiel']);
$g->antworten = [$bundle($pat('p-35', '35')), $bundle(['resourceType' => 'Practitioner', 'id' => 'arzt-1']),
    $bundle(['resourceType' => 'Organization', 'id' => 'o1', 'identifier' => [['value' => '111111111']]], ['resourceType' => 'Organization', 'id' => 'o2', 'identifier' => [['value' => '987654321']]]),
    ['status' => 201, 'body' => ['resourceType' => 'Encounter', 'id' => 'K-10']], $bundle($pat('p-99', '35'))];
pruefe(wirft(fn() => $g->kontextOhneAkte(['bsnr' => '987654321'] + $zugang, $suche), 'anderen Patienten') && $g->anfragen[3]['body']['serviceProvider']['reference'] === 'Organization/o2', 'BSNR wählt den Ort; Kontrolle verhindert Verwechslung');

// bekannte T2med-ID: direkt lesen statt suchen; Geburtsdatum muss passen
$g = new NachFhir(['base_url' => $basis, 'api_key' => 'beispiel']);
$g->antworten = [['status' => 200, 'body' => $pat('p-35', '35')], $bundle(['resourceType' => 'Practitioner', 'id' => 'arzt-1']), $bundle(['resourceType' => 'Organization', 'id' => 'ort-1']),
    ['status' => 201, 'body' => null, 'location' => 'Encounter/K-11'], $bundle($pat('p-35', '35'))];
pruefe($g->kontextOhneAkte($zugang, ['pid' => 'p-35', 'geburtsdatum' => '1970-04-01'])['kontext'] === 'K-11' && $g->anfragen[0]['url'] === $basis . '/Patient/p-35', 'Lesen über die T2med-ID');
$g->antworten = [['status' => 200, 'body' => $pat('p-35', '35')]];
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, ['pid' => 'p-35', 'geburtsdatum' => '1971-04-01']), 'Geburtsdatum'), 'T2med-ID mit falschem Geburtsdatum: nichts');

// ohne Nummer und ID nur mit Prüfung des Aufrufers (z. B. Name auf der Rechnung) und genau einem passenden Treffer
$name = fn(array $p) => $p['name'] === 'Max Mustermann';
$g = new NachFhir(['base_url' => $basis, 'api_key' => 'beispiel']);
$g->antworten = [$bundle($pat('p-35', '35'), ['name' => [['given' => ['Maxi'], 'family' => 'Mustermann']]] + $pat('p-36', '36')), $bundle(['resourceType' => 'Practitioner', 'id' => 'arzt-1']),
    $bundle(['resourceType' => 'Organization', 'id' => 'ort-1']), ['status' => 201, 'body' => null, 'location' => '/Encounter/K-12'], $bundle($pat('p-35', '35'))];
pruefe($g->kontextOhneAkte($zugang, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'pruefen' => $name])['patient']['id'] === 'p-35', 'Name geprüft statt Nummer');
$g->antworten = [$bundle($pat('p-35', '35'), $pat('p-37', '37'))];
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'pruefen' => $name]), 'nicht eindeutig'), 'gleicher Name und Geburtsdatum zweimal: nichts');
pruefe(wirft(fn() => $g->kontextOhneAkte($zugang, ['nachname' => 'Mustermann', 'vorname' => 'Max', 'pruefen' => $name]), 'Geburtsdatum'), 'ohne Geburtsdatum nie');

if ($fehler) { fwrite(STDERR, "$fehler Fehler\n"); exit(1); }
echo "fhir.php: alles in Ordnung\n";
