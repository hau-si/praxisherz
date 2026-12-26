<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// GDT-Weg zu T2med: Auftrag lesen (\PraxisherzGdt), Ergebnis ablegen, Satz 6310 bauen (T2medZugang), Ergebnisse an den Agent (Arbeitsplaetze).
// Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/verbindungen_hilfe.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Arbeitsplaetze, T2medZugang};

/** Erfundener Auftrag von T2med (Satz 6302) im Zeichensatz CP-1252. */
function gdt_auftrag(string $nummer = '4711', string $zs = '3'): string {
    $z = static function (string $f, string $w) use ($zs): string {
        $w = $zs === '3' ? (string)mb_convert_encoding($w, 'Windows-1252', 'UTF-8') : $w;
        return sprintf('%03d', strlen($w) + 9) . $f . $w . "\r\n";
    };
    return $z('8000', '6302') . $z('8100', '00000') . $z('8315', 'PHSO') . $z('8316', 'T2MED_PX') . $z('9206', $zs) . $z('9218', '02.10')
        . $z('3000', $nummer) . $z('3101', 'Müller') . $z('3102', 'Jürgen') . $z('3103', '01021970') . $z('3110', '1')
        . $z('3626', '+49 30 1234567') . $z('3619', 'juergen@example.org');
}

function gdt_modul(string $dir, string $weg, string $ordner = ''): PraxisherzModul {
    @mkdir("$dir/verb", 0700, true);
    file_put_contents("$dir/verb/sono.json", json_encode(['t2med_zugang' => ['weg' => $weg, 'aufruf' => $weg === 'fhir', 'ohne' => false] + ($ordner !== '' ? ['ordner' => $ordner] : [])]));
    return new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'x'], "$dir/verb");
}

function test_lesen(): void {
    $a = PraxisherzGdt::lesen(gdt_auftrag('004711'));
    check($a['satz'] === '6302' && $a['nummer'] === '4711' && $a['nachname'] === 'Müller' && $a['vorname'] === 'Jürgen' && $a['name'] === 'Jürgen Müller', 'Patient gelesen (CP-1252)');
    check($a['geburtsdatum'] === '1970-02-01' && $a['geschlecht'] === 'male' && $a['telefon'] === '+49 30 1234567' && $a['email'] === 'juergen@example.org', 'Geburtsdatum, Geschlecht, Kontakt');
    check($a['empfaenger'] === 'PHSO' && $a['absender'] === 'T2MED_PX', 'Kennungen');
    // CP437 (9206 = 2): ü = 0x81
    $roh = str_replace(['Müller', 'Jürgen'], ["M\x81ller", "J\x81rgen"], gdt_auftrag('4711', '2'));
    check(PraxisherzGdt::lesen($roh)['nachname'] === 'Müller', 'CP437 gelesen');
    foreach (['' => 'leer', str_replace('0138000', '0138000', gdt_auftrag('0')) => 'Patientennummer', "01380006310\r\n" => 'Untersuchungsauftrag', "kaputt\r\n" => 'nicht lesbar'] as $roh => $teil) {
        try { PraxisherzGdt::lesen($roh); check(false, 'ungültiger Auftrag angenommen: ' . $teil); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $teil), 'Meldung ' . $teil . ': ' . $e->getMessage()); }
    }
}

function test_weg_und_ablage(): void {
    $dir = tmpdir();
    $fhir = gdt_modul($dir, 'fhir');
    check(PraxisherzGdt::istAufruf($fhir, ['context_id' => 'x']) === false, 'FHIR-Aufruf bei FHIR');
    try { PraxisherzGdt::istAufruf($fhir, ['gdt' => 'eA==']); check(false, 'GDT bei FHIR angenommen'); } catch (InvalidArgumentException) {}
    check(!PraxisherzGdt::aktiv($fhir), 'FHIR nicht aktiv');

    mkdir("$dir/erg", 0770);
    // Beide Haken: FHIR-Aufruf und GDT-Datei gehen nebeneinander; FHIR-Übergaben bleiben FHIR
    file_put_contents("$dir/verb/sono.json", json_encode(['t2med_zugang' => ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/erg"]]));
    $beide = new PraxisherzModul('sono', [], "$dir/verb");
    check(PraxisherzGdt::istAufruf($beide, ['context_id' => 'x']) === false && PraxisherzGdt::istAufruf($beide, ['gdt' => 'eA==']) === true && PraxisherzGdt::aktiv($beide) && PraxisherzGdt::weg($beide) === 'fhir', 'GDT und FHIR nebeneinander');
    check(!PraxisherzGdt::alsGdt($beide, ['art' => 'fhir', 'patient' => []]) && PraxisherzGdt::alsGdt($beide, ['art' => 'gdt']), 'Übergabe behält ihre Art');
    $k = gdt_modul($dir, 'gdt', "$dir/erg");
    check(PraxisherzGdt::alsGdt($k, ['art' => 'fhir', 'patient' => []]), 'nur GDT: FHIR-Übergabe mit Patient als GDT');
    try { PraxisherzGdt::istAufruf($k, ['context_id' => 'x']); check(false, 'FHIR-Aufruf bei GDT angenommen'); } catch (InvalidArgumentException) {}
    check(PraxisherzGdt::istAufruf($k, ['gdt' => 'eA==']) && PraxisherzGdt::aktiv($k), 'GDT-Aufruf erkannt');
    $g = PraxisherzGdt::anlegen($k, "$dir/daten", ['gdt' => base64_encode(gdt_auftrag()), 'aktion' => 'sono-archiv', 'arbeitsplatz' => str_repeat('ab', 8)]);
    check(PraxisherzGdt::istKontext($g['kontext']) && $g['patient']['nummer'] === '4711' && $g['patient']['id'] === '', 'Kontext angelegt');
    $d = PraxisherzGdt::holen("$dir/daten", $g['kontext']);
    check($d !== null && $d['aktion'] === 'sono-archiv' && $d['platz'] === str_repeat('ab', 8), 'Auftrag gemerkt');
    // Neue Patientennummer: gleich ans Verzeichnis gemeldet; eine bekannte nicht; ohne Verzeichnis stört es den Aufruf nicht
    mkdir("$dir/verz"); mkdir("$dir/meld");
    [$o, $m, $V] = [PraxisherzPatienten::$ordner, PraxisherzPatienten::$meldungen, 'Praxisherz\\Core\\Verzeichnis'];
    PraxisherzPatienten::$ordner = "$dir/verz"; PraxisherzPatienten::$meldungen = "$dir/meld";
    $ruf = static function (string $nr) use ($k, $dir): array {
        PraxisherzGdt::anlegen($k, "$dir/daten", ['gdt' => base64_encode(gdt_auftrag($nr))]);
        return array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/meld/*.json") ?: []);
    };
    check($ruf('4711') === [], 'ohne Verzeichnis keine Meldung');
    require_once dirname(__DIR__, 2) . '/core/php/Verzeichnis.php';
    [$vo, $vn] = [$V::$ordner, $V::$nurLesen];
    $V::$ordner = "$dir/verz"; $V::$nurLesen = false; $V::zuruecksetzen();
    $V::speichern(0, ['nummer' => '4711', 'vorname' => 'Jürgen', 'nachname' => 'Müller', 'geburt' => '01.02.1970'], 'patient', 'Test');
    $V::zuruecksetzen();
    $x = $ruf('004711');
    check(count($x) === 1 && ($x[0]['ergaenzen'] ?? false) === true && $x[0]['email'] === 'juergen@example.org' && isset($x[0]['telefon']), 'schon im Verzeichnis: nur Telefon und E-Mail zum Ergänzen');
    array_map('unlink', glob("$dir/meld/*.json") ?: []);
    check(!PraxisherzPatienten::neu(['nummer' => '4711', 'vorname' => 'Jürgen', 'nachname' => 'Müller', 'geburtsdatum' => '1970-02-01', 'email' => 'x@example.org'], 'Aufruf aus T2med'), 'ohne ergaenzen (FHIR) keine Meldung');
    $x = $ruf('4712');
    check(count($x) === 1 && $x[0]['patient'] === ['nummer' => '4712', 'vorname' => 'Jürgen', 'nachname' => 'Müller', 'geburtsdatum' => '1970-02-01', 'geschlecht' => 'male'] && $x[0]['anlegen'] && $x[0]['nur_nummer'] && $x[0]['nur_neu']
        && !$x[0]['hand'] && !isset($x[0]['ergaenzen']) && $x[0]['email'] === 'juergen@example.org' && isset($x[0]['telefon']), 'neue Nummer gemeldet: ' . json_encode($x));
    // FHIR-Aufruf: jedes Modul meldet den gelesenen Patienten, auch mit den Feldnamen von Kasse und Telefon
    $neu = static function (array $p) use ($dir): array {
        array_map('unlink', glob("$dir/meld/*.json") ?: []);
        PraxisherzPatienten::neu($p, 'Aufruf aus T2med');
        return array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/meld/*.json") ?: []);
    };
    $soll = ['nummer' => '4713', 'vorname' => 'Eva', 'nachname' => 'Neu', 'geburtsdatum' => '1981-02-03', 'geschlecht' => 'female'];
    foreach ([['geburtsdatum' => '1981-02-03', 'telefon' => '0171 5550101', 'geschlecht' => 'female', 'vorname' => 'Eva', 'nachname' => 'Neu'], ['birthdate' => '1981-02-03', 'given' => 'Eva', 'family' => 'Neu', 'gender' => 'female', 'phone' => '0171 5550101'],
        ['geburt' => '1981-02-03', 'vorname' => 'Eva', 'nachname' => 'Neu', 'geschlecht' => 'female', 'telefone' => ['0171 5550101', '030 5550100']]] as $p) {
        $x = $neu(['nummer' => '4713'] + $p);
        check(count($x) === 1 && $x[0]['patient'] === $soll && $x[0]['handy'] === '0171 5550101' && isset($x[0]['telefon']) === isset($p['telefone']), 'Felder der Module: ' . json_encode($x));
    }
    check($neu(['nummer' => '', 'nachname' => 'Neu', 'geburtsdatum' => '1981-02-03']) === [] && $neu(['nummer' => '4711', 'nachname' => 'Müller', 'geburtsdatum' => '1970-02-01']) === [], 'ohne Nummer oder schon da: nichts');
    foreach (['kasse/src/App.php', 'signatur/src/Start.php', 'fragebogen/src/Start.php', 'sono/src/Start.php', 'telefon/src/Akte.php'] as $f)
        check(str_contains((string)file_get_contents(dirname(__DIR__, 2) . "/modules/$f"), "PraxisherzPatienten::neu("), "FHIR-Aufruf meldet neue Patienten: $f");
    [PraxisherzPatienten::$ordner, PraxisherzPatienten::$meldungen, $V::$ordner, $V::$nurLesen] = [$o, $m, $vo, $vn]; $V::zuruecksetzen();
    check(PraxisherzGdt::holen("$dir/daten", $g['kontext'], time() + 90000) === null, 'nach 24 Stunden abgelaufen');
    check(PraxisherzGdt::holen("$dir/daten", 'gdt-../../x') === null, 'ungültiger Kontext');

    $id = PraxisherzGdt::ablegen($k, "$dir/daten", $g['kontext'], "Leber: normal\nNiere: normal", "%PDF-1.4 erfunden", 'Sonographie');
    $j = json_decode((string)file_get_contents("$dir/erg/gdt-$id.json"), true);
    check($j['format'] === 1 && $j['art'] === 'gdt' && $j['aktion'] === 'sono-archiv' && $j['platz'] === str_repeat('ab', 8) && $j['patient']['nummer'] === '4711'
        && base64_decode($j['pdf']) === '%PDF-1.4 erfunden' && $j['titel'] === 'Sonographie' && (fileperms("$dir/erg/gdt-$id.json") & 0777) === 0660, 'Ergebnisdatei');
    check(!glob("$dir/erg/.*.tmp"), 'keine Zwischendatei');
    // Lange Titel (Benennung in Dokumente bis 150 Zeichen) bleiben ganz – im Ergebnis und in 6227/6304 des Satzes.
    $lang = 'FA Uro: TURP - Belastungsharninkontinenz Grad 1 - Beckenbodentraining, Kontrolle in drei Monaten, Restharn sonographisch unauffällig';
    $j = json_decode((string)file_get_contents("$dir/erg/gdt-" . PraxisherzGdt::ablegen($k, "$dir/daten", $g['kontext'], 'Befund', '%PDF-1.4 erfunden', $lang) . '.json'), true);
    $satz = mb_convert_encoding(base64_decode(T2medZugang::ergebnisAuftrag($j, 'sono', 'sono')['inhalt']), 'UTF-8', 'Windows-1252');
    check($j['titel'] === $lang && str_contains($satz, '6227' . $lang . "\r\n") && str_contains($satz, '6304' . $lang . "\r\n"), 'langer Titel ungekürzt');
    // Ohne Auftrag (Patient aus dem Telefonbuch): an den PC, an dem die Person gerade arbeitet.
    $amPc = new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'x', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode('{"id":"' . str_repeat('cd', 8) . '","name":"Empfang"}')], "$dir/verb");
    $id2 = PraxisherzGdt::senden($amPc, 'sono', ['nummer' => '815', 'nachname' => 'Beispiel'], 'Befund');
    check(json_decode((string)file_get_contents("$dir/erg/gdt-$id2.json"), true)['platz'] === str_repeat('cd', 8), 'Ergebnis ohne Auftrag an den PC der Person');
    foreach ([fn() => PraxisherzGdt::senden($k, 'sono', ['nummer' => '0'], 'x'), fn() => PraxisherzGdt::senden($k, 'sono', ['nummer' => '1'], '', 'kein pdf'),
        fn() => PraxisherzGdt::senden($k, 'sono', ['nummer' => '1'], ''), fn() => PraxisherzGdt::senden($fhir, 'sono', ['nummer' => '1'], 'x')] as $f) {
        try { $f(); check(false, 'ungültiges Ergebnis angenommen'); } catch (RuntimeException) {}
    }
    try { PraxisherzUebergabe::schreiben('sono', 'kasse', $g['kontext'], 'x', time() + 60); check(false, 'GDT-Kontext übergeben'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'GDT'), 'Übergabe mit GDT ohne Datenordner abgelehnt'); }
}

/** Patient aus dem Verzeichnis statt aus einem Auftrag: Das Ergebnis bekommt sein Geschlecht dort, nur bei passendem Geburtsdatum; Bekanntes geht vor. */
function test_geschlecht_aus_dem_verzeichnis(): void {
    $dir = tmpdir(); mkdir("$dir/erg", 0770);
    $k = gdt_modul($dir, 'gdt', "$dir/erg");
    PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::verzeichnis();
    $v = Praxisherz\Core\Verzeichnis::class; $v::$nurLesen = false;
    $v::speichern(0, ['nummer' => '815', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburt' => '02.03.1960', 'geschlecht' => 'female'], 'patient', 'Test');
    $g = static function (array $p) use ($k, $dir): string {
        $id = PraxisherzGdt::senden($k, 'sono', $p + ['nummer' => '815', 'nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1960-03-02'], 'Befund');
        return json_decode((string)file_get_contents("$dir/erg/gdt-$id.json"), true)['patient']['geschlecht'];
    };
    check([$g([]), $g(['geschlecht' => 'unknown']), $g(['geschlecht' => 'male']), $g(['geburtsdatum' => '1961-03-02'])] === ['female', 'female', 'male', 'unknown'], 'Geschlecht im GDT-Ergebnis');
    check((PraxisherzKarte::patient(['nummer' => '815'])['geschlecht'] ?? null) === 'female' && PraxisherzPatienten::geschlecht(['nummer' => '816']) === '', 'Patientenkarte und kein Treffer');
    PraxisherzPatienten::$ordner = "$dir/keine";
    check($g([]) === 'unknown', 'ohne Verzeichnis unbekannt');
    PraxisherzPatienten::$ordner = null;
}

/** Rückschrieb mit Vorrang Device Flow (Basis beta.361): nur wenn für das Modul „ohne Aufruf“ freigegeben und die Anmeldung da ist; sonst GDT. */
function test_vorrang_device_flow(): void {
    $dir = tmpdir();
    mkdir("$dir/erg", 0770); mkdir("$dir/zugang", 0700);
    $zugang = ['weg' => 'gdt', 'aufruf' => false, 'ohne' => true, 'ordner' => "$dir/erg"];
    $schreiben = static function (array $z, bool $mitToken) use ($dir): PraxisherzModul {
        @mkdir("$dir/verb", 0700, true);
        file_put_contents("$dir/zugang/sono.json", json_encode(['token' => $mitToken ? 'zugang-token' : '', 'bis' => time() + 600, 'base_url' => 'https://192.0.2.5/aps/fhir/api/r4']));
        file_put_contents("$dir/verb/sono.json", json_encode(['t2med_zugang' => $z, 't2med' => ['base_url' => 'https://192.0.2.5/aps/fhir/api/r4', 'api_key' => 'x'],
            't2med_geraet' => ['datei' => "$dir/zugang/sono.json", 'lanr' => '123456789', 'bsnr' => '']]));
        return new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'x'], "$dir/verb");
    };
    $aufrufe = [];
    $fehler = '';
    PraxisherzRueckweg::$fhirFabrik = static function (array $v) use (&$aufrufe, &$fehler): PraxisherzFhir {
        return new class($v, $aufrufe, $fehler) extends PraxisherzFhir {
            public function __construct(array $v, private array &$a, private string &$f) { parent::__construct($v); }
            public function kontextOhneAkte(array $zugang, array $patient): array { if ($this->f === 'kontext') throw new RuntimeException('T2med nicht erreichbar'); $this->a[] = ['kontext', $patient['nummer'], $zugang['token']]; return ['kontext' => 'kontext-df', 'patient' => []]; }
            public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->a[] = ['pdf', $kontext, $titel]; }
            public function transaktionSenden(string $token, array $bundle): void { if ($this->f === 'text') throw new RuntimeException('abgelehnt'); $this->a[] = ['text', $bundle['entry'][0]['resource']['valueString']]; }
        };
    };
    $p = ['nummer' => '4711', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01'];
    $k = $schreiben($zugang, true);
    $id = PraxisherzGdt::senden($k, 'sono', $p, 'Leber: normal', '%PDF-1.4 erfunden', 'Sonographie');
    check(str_starts_with($id, 'fhir-') && !glob("$dir/erg/gdt-*.json") && array_column($aufrufe, 0) === ['kontext', 'pdf', 'text'] && $aufrufe[0][2] === 'zugang-token'
        && str_contains($aufrufe[2][1], 'Leber: normal'), 'über den Device Flow abgelegt, keine GDT-Datei: ' . json_encode($aufrufe));
    // Grundstufe GDT: Device Flow scheitert, nicht aktiviert oder keine Anmeldung
    $aufrufe = []; $fehler = 'kontext';
    check(!str_starts_with(PraxisherzGdt::senden($k, 'sono', $p, 'Befund'), 'fhir-') && count(glob("$dir/erg/gdt-*.json")) === 1, 'Fehler im Device Flow: GDT-Datei');
    $fehler = 'text';
$id = PraxisherzGdt::senden($k, 'sono', $p, 'Befund', '%PDF-1.4 erfunden');
    $j = json_decode((string)file_get_contents("$dir/erg/gdt-$id.json"), true);
    check($j['text'] === 'Befund' && $j['pdf'] === '', 'PDF schon in der Akte: nur der Text geht noch per GDT');
    $fehler = '';
    foreach ([[['ohne' => false] + $zugang, true], [$zugang, false]] as [$z, $token]) {
        $aufrufe = [];
        $kk = $schreiben($z, $token);
        check(!str_starts_with(PraxisherzGdt::senden($kk, 'sono', $p, 'Befund'), 'fhir-') && $aufrufe === [], 'nicht aktiviert bzw. ohne Anmeldung: nur GDT');
    }
    PraxisherzRueckweg::$fhirFabrik = null;
}

/** Patient aus GDT an ein anderes Modul weitergeben (Basis beta.360): ohne Zugang, mit Patient, Arbeitsplatz und Frist; Rückschrieb ohne Messauftrag. */
function test_uebergabe_gdt(): void {
    $dir = tmpdir();
    mkdir("$dir/erg", 0770);
    mkdir("$dir/austausch/kasse_sono", 0770, true);
    PraxisherzUebergabe::$basis = "$dir/austausch";
    $sono = gdt_modul($dir, 'gdt', "$dir/erg");
    $jetzt = time();
    $g = PraxisherzGdt::anlegen($sono, "$dir/sono", ['gdt' => base64_encode(gdt_auftrag()), 'aktion' => 'sono', 'arbeitsplatz' => str_repeat('ab', 8)], $jetzt - 3600);
    $code = PraxisherzUebergabe::schreiben('sono', 'kasse', $g['kontext'], '', 0, '', $jetzt, "$dir/sono");
    $roh = (string)file_get_contents(glob("$dir/austausch/kasse_sono/uebergabe-kasse/*.json")[0]);
    check(!str_contains($roh, 'Müller') && !str_contains($roh, '4711'), 'Übergabe verschlüsselt');
    $d = PraxisherzUebergabe::lesen('sono', 'kasse', $code, $jetzt);
    check($d['art'] === 'gdt' && $d['kontext'] === '' && $d['token'] === '' && $d['patient']['nummer'] === '4711' && $d['patient']['nachname'] === 'Müller' && $d['platz'] === str_repeat('ab', 8)
        && $d['bis'] === $jetzt - 3600 + PraxisherzGdt::GUELTIG, 'Patient, Arbeitsplatz und Frist des Auftrags: ' . json_encode($d));
    // Zielmodul mit Weg GDT: eigener Kontext mit eigener Aktion; Ergebnis geht ohne Messauftrag an sein Gerät
    file_put_contents("$dir/verb/kasse.json", json_encode(['t2med_zugang' => ['weg' => 'gdt', 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/erg"]]));
    $kasse = new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'x'], "$dir/verb");
    $u = PraxisherzGdt::uebernehmen($kasse, "$dir/kasse", $d, $jetzt);
    $h = PraxisherzGdt::holen("$dir/kasse", $u['kontext'], $jetzt);
    check($h['aktion'] === 'kasse' && $h['platz'] === str_repeat('ab', 8) && $h['patient']['nummer'] === '4711' && PraxisherzGdt::holen("$dir/kasse", $u['kontext'], $jetzt + 82900) === null,
        'übernommen mit Aktion des Zielmoduls und derselben Frist');
    $id = PraxisherzGdt::ablegen($kasse, "$dir/kasse", $u['kontext'], 'Zahlung: 30,00 €', '', 'Zahlung', $jetzt);
    $j = json_decode((string)file_get_contents("$dir/erg/gdt-$id.json"), true);
    check($j['aktion'] === 'kasse' && $j['patient']['nummer'] === '4711' && $j['platz'] === str_repeat('ab', 8), 'Rückschrieb an das Gerät der Kasse, gleicher PC');
    // Zielmodul mit Weg FHIR: deutlich abgelehnt
    file_put_contents("$dir/verb/kasse.json", json_encode(['t2med_zugang' => ['weg' => 'fhir', 'aufruf' => true, 'ohne' => false]]));
    try { PraxisherzGdt::uebernehmen(new PraxisherzModul('kasse', [], "$dir/verb"), "$dir/kasse", $d, $jetzt); check(false, 'FHIR-Modul übernimmt GDT'); }
    catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'ausgeschaltet'), 'FHIR-Modul: Meldung'); }
    try { PraxisherzUebergabe::lesen('sono', 'kasse', $code, $jetzt); check(false, 'zweimal eingelöst'); } catch (InvalidArgumentException) {}
    // FHIR-Übergabe mit Patient: ein Zielmodul mit Weg GDT übernimmt ohne FHIR; ohne Patientennummer kommt kein Patient mit
    $c2 = PraxisherzUebergabe::schreiben('sono', 'kasse', 'kontext-1', 'token', $jetzt + 600, 'https://t2med.example.org', $jetzt, '', ['nummer' => '0815', 'name' => 'Erika Beispiel', 'geburtsdatum' => '1985-05-12', 'geschlecht' => 'w']);
    $d2 = PraxisherzUebergabe::lesen('sono', 'kasse', $c2, $jetzt);
    check($d2['art'] === 'fhir' && $d2['basis'] === 'https://t2med.example.org' && $d2['patient']['nummer'] === '815' && $d2['patient']['vorname'] === 'Erika' && $d2['patient']['geschlecht'] === 'female', 'FHIR mit Patient');
    file_put_contents("$dir/verb/kasse.json", json_encode(['t2med_zugang' => ['weg' => 'gdt', 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/erg"]]));
    $u2 = PraxisherzGdt::uebernehmen(new PraxisherzModul('kasse', [], "$dir/verb"), "$dir/kasse", $d2, $jetzt);
    check(PraxisherzGdt::holen("$dir/kasse", $u2['kontext'], $jetzt)['patient']['nachname'] === 'Beispiel', 'GDT-Ziel übernimmt den FHIR-Patienten ohne FHIR');
    $c3 = PraxisherzUebergabe::schreiben('sono', 'kasse', 'kontext-1', 'token', $jetzt + 600, '', $jetzt, '', ['name' => 'Ohne Nummer']);
    check(!isset(PraxisherzUebergabe::lesen('sono', 'kasse', $c3, $jetzt)['patient']), 'ohne Patientennummer kein Patient');
    PraxisherzUebergabe::$basis = '/var/spool/praxisherz/austausch';
}

function test_satz_6310(): void {
    $j = ['format' => 1, 'art' => 'gdt', 'zeit' => mktime(14, 30, 5, 3, 2, 2026), 'titel' => 'Sonographie',
        'patient' => ['nummer' => '4711', 'nachname' => 'Müller', 'vorname' => 'Jürgen', 'geburtsdatum' => '1970-02-01', 'geschlecht' => 'female'],
        'text' => "Größe: normal\n" . str_repeat('x', 450), 'pdf' => base64_encode('%PDF-1.4 erfunden')];
    $e = T2medZugang::ergebnisAuftrag($j, 'sono', 'sono');
    $satz = base64_decode($e['inhalt']);
    check(str_starts_with($satz, "01380006310\r\n") && $e['datei'] === 'T2MDPHSO.gdt' && str_contains($satz, "0133000" . "4711\r\n"), 'Kopf, Datei, Patientennummer');
    check((int)substr($satz, 20, 5) === strlen($satz), 'Satzlänge 8100 stimmt');
    check(str_contains($satz, '3101' . mb_convert_encoding('Müller', 'Windows-1252', 'UTF-8')) && str_contains($satz, "3103" . "01021970"), 'CP-1252 und Geburtsdatum');
    foreach (explode("\r\n", rtrim($satz, "\r\n")) as $z) check((int)substr($z, 0, 3) === strlen($z) + 2, 'Zeilenlänge: ' . substr($z, 0, 7));
    check(preg_match_all('/^\d{3}6220/m', $satz) === 4 && str_contains($satz, "0158402SONO00\r\n") && str_contains($satz, '6305C:\\Praxisherz\\GDT\\'), 'Zeilen umgebrochen, Verfahren, Anhang');
    check($e['anhang'] !== null && base64_decode($e['anhang']['daten']) === '%PDF-1.4 erfunden' && str_ends_with($e['anhang']['datei'], '.pdf'), 'PDF-Anhang');
    check(str_contains(base64_decode(T2medZugang::ergebnisAuftrag($j, 'sono', 'sono', 'macos')['inhalt']), '/Users/Shared/Praxisherz/GDT/'), 'Pfad unter macOS');
    try { T2medZugang::ergebnisAuftrag(['pdf' => base64_encode('kein pdf'), 'patient' => ['nummer' => '1']], 'sono', 'sono'); check(false, 'kein PDF angenommen'); } catch (Praxisherz\Core\Problem) {}
}

function test_agent_ergebnisse(): void {
    $env = new Env();
    $dir = tmpdir();
    Arbeitsplaetze::$anrufOrdner = $dir;
    mkdir("$dir/sono");
    $ap = new Arbeitsplaetze($env->db);
    $schreiben = static function (string $platz) use ($dir): string {
        $id = bin2hex(random_bytes(8));
        file_put_contents("$dir/sono/gdt-$id.json", json_encode(['format' => 1, 'art' => 'gdt', 'aktion' => 'sono', 'platz' => $platz, 'zeit' => time(),
            'patient' => ['nummer' => '4711', 'nachname' => 'Beispiel'], 'titel' => 'Sono', 'text' => 'normal', 'pdf' => '']));
        return $id;
    };
    $bauen = static fn(array $j, string $mid, string $sys) => T2medZugang::ergebnisAuftrag($j, (string)$j['aktion'], $mid, $sys);
    $a = str_repeat('a', 16); $b = str_repeat('b', 16);
    foreach ([$a, $b] as $p) $env->db->query("INSERT INTO arbeitsplaetze(id,name,rechner,system,token_hash,erstellt) VALUES(?,?,?,?,?,?)", [$p, 'PC ' . $p[0], 'PC', 'windows', hash('sha256', $p), time()]);
    $schreiben($b);
    check($ap->gdtErgebnisse(['id' => $a, 'version' => '2.10.0'], $bauen) === [], 'alter Agent bekommt nichts');
    check($ap->gdtErgebnisse(['id' => $a, 'version' => '2.10.1'], $bauen) === [] && count(glob("$dir/sono/gdt-*.json")) === 1, 'fremder Arbeitsplatz bekommt nichts');
    $schreiben('');
    $r = $ap->gdtErgebnisse(['id' => $a, 'version' => '2.10.1'], $bauen);
    check($r === [] && count(glob("$dir/sono/gdt-*.json")) === 2, 'mehrere Arbeitsplätze: Ergebnis ohne Arbeitsplatz bekommt keiner');
    $gemeldet = [];
    $ap->gdtErgebnisse(['id' => $a, 'version' => '2.10.1'], $bauen, null, static function (string $m, string $d, string $g) use (&$gemeldet): void { $gemeldet[] = $g; });
    check(count($gemeldet) === 1 && str_contains($gemeldet[0], 'nicht bekannt'), 'es wird gemeldet');
    $env->db->query('DELETE FROM arbeitsplaetze WHERE id=?', [$b]);
    $r = $ap->gdtErgebnisse(['id' => $a, 'version' => '2.10.1'], $bauen);
    check(count($r) === 1 && $r[0]['typ'] === 'gdt2' && $r[0]['modul'] === 'sono' && count(glob("$dir/sono/gdt-*.json")) === 1, 'Ergebnis ohne Arbeitsplatz an den einzigen Agent');
    $env->db->query('INSERT INTO arbeitsplaetze(id,name,rechner,system,token_hash,erstellt) VALUES(?,?,?,?,?,?)', [$b, 'PC b', 'PC', 'windows', hash('sha256', $b), time()]);
    $r2 = $ap->gdtErgebnisse(['id' => $b, 'version' => '2.10.1'], $bauen);
    check(count($r2) === 1 && !glob("$dir/sono/gdt-*.json"), 'Ergebnis an seinen Arbeitsplatz');
    // Liegt die vorige Datei noch bei T2med: Auftrag wartet und kommt nach 30 Sekunden wieder.
    $ap->ergebnis(['id' => $b], $r2[0]['id'], false, 'belegt: vorige Datei liegt noch');
    check($ap->stand($r2[0]['id'], $b) === 'wartet', 'wartet nach „belegt“');
    check($ap->ergebnis(['id' => $b], $r2[0]['id'], false, 'GDT-Datei nicht geschrieben') === true && str_starts_with($ap->stand($r2[0]['id'], $b), 'fehler'), 'endgültiger Fehler gemeldet');
    check($ap->ergebnis(['id' => $b], $r2[0]['id'], true, 'geschrieben') === false, 'Erfolg ist kein Fehler');
    check(!glob("$dir/sono/quittung-*"), 'ohne Wunsch keine Quittung');
    // Quittung: Das Modul erfährt, ob die Datei wirklich am PC geschrieben wurde (nur, wenn es das wollte)
    $k = gdt_modul($dir, 'gdt', "$dir/sono");
    $stand = static fn(string $id): string => PraxisherzGdt::quittung($k, $id)['stand'];
    $legen = static fn(): string => PraxisherzGdt::schreiben($k, 'sono', ['nummer' => '4711', 'nachname' => 'Beispiel'], 'normal', '', 'Sono', $b, null, true);
    $agent = ['id' => $b, 'version' => '2.10.1'];
    $q = $legen();
    check($stand($q) === 'liegt', 'wartet auf den PC');
    $r3 = $ap->gdtErgebnisse($agent, $bauen);
    check($r3[0]['id'] === $q && $stand($q) === 'unterwegs' && !isset($r3[0]['daten']['quittung']), 'abgeholt, noch keine Rückmeldung');
    $ap->ergebnis($agent, $q, false, 'belegt: T2med hat das vorige Ergebnis noch nicht übernommen');
    $daten = static fn(string $id): string => (string)$env->db->one('SELECT daten FROM arbeitsplatz_auftraege WHERE id=?', [$id])['daten'];
    check($stand($q) === 'wartet' && $daten($q) !== '', 'T2med ist noch mit dem vorigen beschäftigt; der Inhalt bleibt');
    $ap->ergebnis($agent, $q, true, 'geschrieben');
    check($daten($q) === '' && !$ap->ergebnis($agent, $q, false, 'belegt: noch da') && $ap->stand($q, $agent['id']) === 'ok: geschrieben', 'übernommen: Inhalt weg, eine späte Rückmeldung ändert nichts');
    check($stand($q) === 'ok' && !str_contains((string)file_get_contents("$dir/sono/quittung-$q.json"), 'Beispiel'), 'erst jetzt geschrieben; nie Patientendaten');
    PraxisherzGdt::quittungWeg($k, $q);
    check($stand($q) === 'weg' && !PraxisherzGdt::zurueckziehen($k, $q), 'gelesen und gelöscht');
    $q = $legen();
    $ap->gdtErgebnisse($agent, $bauen);
    check($ap->ergebnis($agent, $q, false, 'PDF nicht geschrieben') && $daten($q) === '', 'endgültiger Fehler: ins Protokoll, Inhalt weg');
    check(PraxisherzGdt::quittung($k, $q)['text'] === 'PDF nicht geschrieben' && $stand($q) === 'fehler', 'Fehler am PC mit Grund');
    $q = $legen();
    $ap->gdtErgebnisse($agent, static fn() => null);
    check($stand($q) === 'fehler', 'verworfen: auch das erfährt das Modul');
    $q = $legen();
    check(PraxisherzGdt::zurueckziehen($k, $q) && $ap->gdtErgebnisse($agent, $bauen) === [], 'zurückgezogen, bevor ein PC es abholt');
    // Einen Tag lang nicht losgeworden
    $q = $legen();
    $ap->gdtErgebnisse($agent, $bauen);
    $ap->ergebnis($agent, $q, false, 'belegt: noch da');
    $env->db->query('UPDATE arbeitsplatz_auftraege SET erstellt=? WHERE id=?', [time() - 90000, $q]);
    $ap->abholen($env->db->one('SELECT * FROM arbeitsplaetze WHERE id=?', [$b]), '192.0.2.9', '2.10.1', '');
    check($stand($q) === 'fehler' && $ap->stand($q, $b) === 'unbekannt', 'nach einem Tag gescheitert statt still gelöscht');
    foreach (glob("$dir/sono/quittung-*") as $x) unlink($x);
    file_put_contents("$dir/sono/gdt-" . str_repeat('c', 16) . '.json', '{kaputt');
    $ap->gdtErgebnisse(['id' => $b, 'version' => '2.10.1'], $bauen);
    check(!glob("$dir/sono/gdt-*.json"), 'unlesbare Datei entfernt');
    // Nie still verwerfen: Gründe gehen an $melden (Web schreibt sie ins Protokoll).
    $gemeldet = [];
    $melden = static function (string $m, string $d, string $g) use (&$gemeldet): void { $gemeldet[] = "$m|$g"; };
    file_put_contents("$dir/sono/gdt-" . str_repeat('d', 16) . '.json', '{kaputt');
    $schreiben($b);
    $ap->gdtErgebnisse(['id' => $b, 'version' => '2.10.1'], static fn() => null, null, $melden);
    check(in_array('sono|unlesbar', $gemeldet, true) && in_array('sono|verworfen: Modul ist nicht auf dem Zugang GDT', $gemeldet, true), 'Verworfenes gemeldet: ' . json_encode($gemeldet));
    // Ordner ohne Schreibrecht (wie früher unter ProtectSystem=strict): Datei bleibt, wird gemeldet, nichts an den Agent.
    if (posix_geteuid() !== 0) {
        $gemeldet = [];
        $schreiben($b);
        chmod("$dir/sono", 0550);
        $r = $ap->gdtErgebnisse(['id' => $b, 'version' => '2.10.1'], $bauen, null, $melden);
        chmod("$dir/sono", 0770);
        check($r === [] && count(glob("$dir/sono/gdt-*.json")) === 1 && str_contains($gemeldet[0] ?? '', 'nicht übernehmen'), 'nicht löschbar: gemeldet, nicht abgegeben');
        $ap->gdtErgebnisse(['id' => $b, 'version' => '2.10.1'], $bauen);
    }
    Arbeitsplaetze::$anrufOrdner = null;
}

function test_geraete_zusammengelegt(): void {
    // Echte Manifeste: Telefon hat „SMS an Patienten“ und „Patientenübersicht“, Sono kein eigenes Gerät für das Archiv (Wunsch des Nutzers 16.12.2026).
    $json = shell_exec(escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 2) . '/modules'));
    $data = json_decode((string)$json, true);
    $m = Praxisherz\Core\Modules::fromArray(array_values(array_filter($data['modules'], fn($x) => in_array($x['module']['id'], ['telefon', 'sono'], true))));
    $a = static fn(string $mid) => array_column(T2medZugang::geraete($m, $mid), 'aktion');
    check($a('telefon') === ['telefon-patient', 'telefon-sms'], 'Telefon: Patientenübersicht und SMS an Patienten: ' . implode(',', $a('telefon')));
    check(in_array('sono', $a('sono'), true) && in_array('sono-schnell-1', $a('sono'), true) && !in_array('sono-archiv', $a('sono'), true), 'Sono ohne Archiv-Gerät');
    check(T2medZugang::geraet($m, 'telefon') === null && T2medZugang::geraet($m, 'sono-archiv') === null, 'keine Einstiege telefon und sono-archiv mehr');
    check(T2medZugang::kennungen('telefon-sms')['ergebnis'] === 'T2MDPHTS.gdt', 'Akteneinträge des Telefons gehen als T2MDPHTS.gdt zurück');
    check(T2medZugang::kennungen('telefon-patient')['ergebnis'] === 'T2MDPHTP.gdt' && T2medZugang::kennungen('telefon-patient')['auftrag'] === 'PHTPT2MD.gdt' && count(array_unique(T2medZugang::KUERZEL)) === count(T2medZugang::KUERZEL), 'Patientenübersicht: eigene Datei');
}

/** Patient per GDT aus einem anderen Modul ins Telefon übernommen: Der Akteneintrag geht wie bisher an „SMS an Patienten“, nie an „Patientenübersicht“. */
function test_rueckweg_telefon_ersatzgeraet(): void {
    [$env, $con] = con_env(['t2med_zugang' => ['telefon' => ['gdt' => true, 'aufruf' => false], 'sono' => ['gdt' => true, 'aufruf' => false]]]);
    $json = shell_exec(escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-modul-pruefen') . ' --alle --json ' . escapeshellarg(dirname(__DIR__, 2) . '/modules'));
    $m = Praxisherz\Core\Modules::fromArray(json_decode((string)$json, true)['modules']);
    $r = new ReflectionClass(Praxisherz\Core\Web::class);
    $web = $r->newInstanceWithoutConstructor();
    foreach (['modules' => $m, 'connections' => $con] as $name => $wert) $r->getProperty($name)->setValue($web, $wert);
    $bauen = static fn(array $j, string $mid): string => (string)($r->getMethod('gdtErgebnisBauen')->invoke($web, $j, $mid, 'windows')['datei'] ?? '');

    $dir = $env->dir;
    foreach (['verb', 'erg', 'daten'] as $o) if (!is_dir("$dir/$o")) mkdir("$dir/$o", 0700);
    file_put_contents("$dir/verb/telefon.json", json_encode(['t2med_zugang' => ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/erg"]]));
    $telefon = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'x'], "$dir/verb");
    $jetzt = time();
    $ablegen = static function (string $kontext) use ($telefon, $dir, $jetzt): array {
        // wie Akte::inDieAkte: eigene Aktion telefon-sms, bei einem GDT-Kontext gilt dessen Aktion
        $x = PraxisherzRueckweg::ablegen($telefon, ['kontext' => $kontext, 'daten' => "$dir/daten", 'aktion' => 'telefon-sms', 'titel' => 'Telefon', 'jetzt' => $jetzt,
            'patient' => ['nummer' => '4711', 'nachname' => 'Müller', 'vorname' => 'Jürgen', 'geburtsdatum' => '1970-02-01'], 'teile' => PraxisherzRueckweg::teile('Rezept versandt', '', 'Telefon', $jetzt)]);
        return json_decode((string)file_get_contents("$dir/erg/gdt-{$x['kennung']}.json"), true);
    };
    $u = PraxisherzGdt::uebernehmen($telefon, "$dir/daten", ['art' => 'gdt', 'bis' => $jetzt + 3600, 'platz' => str_repeat('ab', 8),
        'patient' => ['nummer' => '4711', 'nachname' => 'Müller', 'vorname' => 'Jürgen', 'geburtsdatum' => '1970-02-01']], $jetzt);
    $j = $ablegen($u['kontext']);
    check($j['aktion'] === 'telefon' && $bauen($j, 'telefon') === 'T2MDPHTS.gdt', 'übernommener Patient: ' . $j['aktion'] . ' → ' . $bauen($j, 'telefon'));
    // Aufruf über ein eigenes Gerät: Antwort an genau dieses Gerät (es ist an diesem PC eingerichtet)
    foreach (['telefon-patient' => 'T2MDPHTP.gdt', 'telefon-sms' => 'T2MDPHTS.gdt'] as $aktion => $datei) {
        $g = PraxisherzGdt::anlegen($telefon, "$dir/daten", ['gdt' => base64_encode(gdt_auftrag()), 'aktion' => $aktion, 'arbeitsplatz' => str_repeat('ab', 8)], $jetzt);
        check($bauen($ablegen($g['kontext']), 'telefon') === $datei, "Auftrag $aktion: Antwort an sein Gerät");
    }
    // Aktion eines fremden Moduls oder unbekannt: ebenfalls das bisherige Ersatzgerät; andere Module unverändert (erstes Gerät)
    check($bauen(['aktion' => 'sono'] + $j, 'telefon') === 'T2MDPHTS.gdt' && $bauen(['aktion' => ''] + $j, 'telefon') === 'T2MDPHTS.gdt', 'fremde Aktion');
    check($bauen(['aktion' => 'unbekannt'] + $j, 'sono') === 'T2MDPHSO.gdt', 'Sono: erstes Gerät');
    check(T2medZugang::rueckAktion($m, 'dokumente', 'x') === 'dokumente', 'Modul ohne Einstieg: sein einziges Gerät');
}

function test_hilfe_vom_autoloader(): void {
    // Echter Starter (frischer PHP-Prozess): PraxisherzGdt::istAufruf(modul(), …) sucht die Klasse, bevor modul() die Modulhilfe lädt
    // (Meldung des Nutzers 16.12.2026: „der Server lehnt den Start ab“ im Fragebogen). Der Autoloader jedes Moduls muss sie deshalb laden.
    $wurzel = dirname(__DIR__, 2);
    foreach (['fragebogen', 'signatur', 'sono', 'telefon', 'dokumente', 'kasse'] as $m) {
        $code = 'require ' . var_export("$wurzel/modules/$m/src/bootstrap.php", true) . '; echo class_exists("PraxisherzGdt") && class_exists("PraxisherzModul", false) ? "ja" : "nein";';
        $aus = shell_exec('cd /tmp && PRAXISHERZ_SUITE_HILFE=' . escapeshellarg("$wurzel/core/php/modul/Praxisherz.php") . ' ' . escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin -r ' . escapeshellarg($code) . ' 2>&1');
        check(trim((string)$aus) === 'ja', "$m: Autoloader lädt die Modulhilfe: " . trim((string)$aus));
    }
}

run_tests();
