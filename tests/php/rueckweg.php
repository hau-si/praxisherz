<?php
declare(strict_types=1);
// Rückweg in die Akte (\PraxisherzRueckweg): FHIR-Kontext des Aufrufs, sonst Device Flow, sonst GDT; ungeklärter Ausgang, Teilablage. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

/** Nachgestellter FHIR-Zugang: $f = 'token|teil' ⇒ Ausnahme; merkt alle geschriebenen Teile. */
final class WegFhir extends PraxisherzFhir {
    public array $a = [];
    public array $f = [];
    public function __construct() { parent::__construct([]); }
    private function tun(string $was, string $kontext, string $token): void {
        if (isset($this->f["$token|$was"])) throw $this->f["$token|$was"];
        $this->a[] = [$was, $kontext];
    }
    public function kontextOhneAkte(array $zugang, array $patient): array {
        if (isset($this->f['kontext'])) throw $this->f['kontext'];
        $this->a[] = ['kontext', $patient['nummer'], $patient['pid'] ?? ''];
        return ['kontext' => 'k-geraet', 'patient' => []];
    }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->tun('pdf', $kontext, $token); }
    public function transaktionSenden(string $token, array $bundle): void { $this->tun('text', $bundle['entry'][0]['resource']['identifier'][0]['value'], $token); }
    public function kontakt(string $token): void { $this->tun('kontakt', '', $token); }
}

function weg_modul(string $dir, bool $gdt, bool $aufruf, bool $ohne, bool $angemeldet = true): PraxisherzModul {
    foreach (['verb', 'erg'] as $o) if (!is_dir("$dir/$o")) mkdir("$dir/$o", 0770);
    foreach (glob("$dir/erg/gdt-*.json") as $f) unlink($f);
    $v = ['t2med_zugang' => ['weg' => $gdt && !$aufruf ? 'gdt' : 'fhir', 'gdt' => $gdt, 'aufruf' => $aufruf, 'ohne' => $ohne] + ($gdt ? ['ordner' => "$dir/erg"] : []), 't2med' => ['base_url' => 'https://t2med.example.org/fhir', 'api_key' => 'erfunden']];
    if ($ohne) $v['t2med_geraet'] = ['datei' => "$dir/zugang/sono.json", 'lanr' => '123456789', 'bsnr' => ''];
    if (!is_dir("$dir/zugang")) mkdir("$dir/zugang", 0770);
    file_put_contents("$dir/zugang/sono.json", json_encode(['token' => $angemeldet ? 't-geraet' : '', 'bis' => time() + 3000]));
    file_put_contents("$dir/verb/sono.json", json_encode($v));
    return new PraxisherzModul('sono', [], "$dir/verb");
}

/** Auftrag mit PDF, Eintrag (mit kodierter Diagnose) und Kontaktdaten. */
function weg_auftrag(WegFhir $f, array &$steht, array $mehr = []): array {
    $jetzt = time();
    $gesichert = static function (string $teil) use (&$steht): Closure { return static function (string $weg, string $kontext) use (&$steht, $teil): void { $steht[$teil] = $weg; }; };
    $t = PraxisherzRueckweg::teile('Leber: normal', '%PDF-1.4 erfunden', 'Sono', $jetzt);
    $t[0] += ['gesichert' => $gesichert('pdf'), 'steht' => isset($steht['pdf'])];
    $t[1] += ['gesichert' => $gesichert('text'), 'steht' => isset($steht['text']), 'nicht' => 'kodierte Diagnosen'];
    $t[] = ['name' => 'Telefon und E-Mail', 'gdt' => null, 'zusatz' => true, 'steht' => isset($steht['kontakt']), 'gesichert' => $gesichert('kontakt'), 'fhir' => static fn($x, $k, $token) => $x->kontakt($token)];
    return $mehr + ['fhir' => $f, 'kontext' => 'k-aufruf', 'token' => 't-aufruf', 'bis' => $jetzt + 3600, 'aktion' => 'sono', 'titel' => 'Sono', 'platz' => str_repeat('ab', 8),
        'patient' => ['pid' => 'p1', 'nummer' => '4711', 'nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1985-05-12'], 'teile' => $t];
}

function weg_dateien(string $dir): array { return array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/erg/gdt-*.json")); }

function test_reihenfolge(): void {
    $dir = tmpdir();
    $f = new WegFhir(); $steht = [];
    // Alle drei Wege an, Aufruf gültig: FHIR, nichts sonst
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), weg_auftrag($f, $steht));
    check($r['weg'] === 'fhir' && $r['text'] === '' && $r['nicht'] === [] && $steht === ['pdf' => 'fhir', 'text' => 'fhir', 'kontakt' => 'fhir'] && weg_dateien($dir) === [], 'FHIR zuerst: ' . json_encode($r));
    check($f->a === [['pdf', 'k-aufruf'], ['text', 'k-aufruf'], ['kontakt', '']], 'nur der Kontext des Aufrufs: ' . json_encode($f->a));
    // Aufruf abgelaufen: Device Flow mit Nummer und T2med-ID aus dem Aufruf
    $f = new WegFhir(); $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), weg_auftrag($f, $steht, ['bis' => time() - 5]));
    check($r['weg'] === 'geraet' && $f->a[0] === ['kontext', '4711', 'p1'] && $r['satz'] === 'über den Device Flow, weil der Zugang aus T2med abgelaufen war' && weg_dateien($dir) === [], 'Device Flow: ' . json_encode($r));
    // ohne Freigabe: GDT; was GDT nicht kann, steht in der Meldung
    $f = new WegFhir(); $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['bis' => time() - 5]));
    $d = weg_dateien($dir);
    check($f->a === [] && $r['weg'] === 'gdt' && $r['satz'] === 'per GDT, weil der Zugang aus T2med abgelaufen war' && $r['nicht'] === ['kodierte Diagnosen', 'Telefon und E-Mail'], 'GDT als Ersatz: ' . json_encode($r));
    check(count($d) === 1 && $d[0]['patient']['nummer'] === '4711' && $d[0]['platz'] === str_repeat('ab', 8) && $d[0]['text'] === 'Leber: normal' && base64_decode($d[0]['pdf']) === '%PDF-1.4 erfunden', 'GDT-Datei');
    check(str_contains($r['text'], 'In die Akte per GDT, weil der Zugang aus T2med abgelaufen war.') && str_contains($r['text'], 'von Hand eintragen') && !isset($steht['kontakt']), 'Text: ' . $r['text']);
    // nur GDT an, ohne Kontext: ohne Begründung
    $f = new WegFhir(); $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, false, false), weg_auftrag($f, $steht, ['kontext' => '', 'token' => '', 'bis' => 0]));
    check($r['satz'] === 'per GDT' && $r['grund'] === '', 'nur GDT');
    // Device Flow ohne Anmeldung ⇒ GDT mit beiden Gründen
    $f = new WegFhir(); $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true, false), weg_auftrag($f, $steht, ['bis' => time() - 5]));
    check($r['satz'] === 'per GDT, weil der Zugang aus T2med abgelaufen war und die Anmeldung für den Device Flow fehlt', 'beide Gründe: ' . $r['satz']);
}

function test_laeuft_gleich_ab(): void {
    $dir = tmpdir();
    $f = new WegFhir(); $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['bis' => time() + 60]));
    check($r['weg'] === 'gdt' && $f->a === [] && str_contains($r['satz'], 'gleich abläuft'), 'nicht erst scheitern lassen: ' . $r['satz']);
    // Gibt es keinen Ersatz, wird der Rest der Zeit genutzt
    $f = new WegFhir(); $steht = [];
    check(PraxisherzRueckweg::ablegen(weg_modul($dir, false, true, false), weg_auftrag($f, $steht, ['bis' => time() + 60]))['weg'] === 'fhir', 'ohne Ersatz trotzdem FHIR');
    // abgelaufen, kein Ersatz: verständliche Meldung
    $steht = [];
    foreach ([[false, 'abgelaufen'], [true, 'Patientennummer']] as [$gdt, $wort]) {
        $a = weg_auftrag($f, $steht, ['bis' => time() - 1]); $a['patient']['nummer'] = '';
        try { PraxisherzRueckweg::ablegen(weg_modul($dir, $gdt, true, false), $a); check(false, 'ohne Weg abgelegt'); }
        catch (RuntimeException $e) { check(str_contains($e->getMessage(), $wort) && weg_dateien($dir) === [], 'Meldung: ' . $e->getMessage()); }
    }
}

function test_ungeklaert(): void {
    $dir = tmpdir();
    // Zeitablauf nach dem Senden bzw. 5xx beim zweiten Teil: kein anderer Weg, der erste Teil ist gemerkt
    foreach ([[new PraxisherzUnklar('ungeklärt'), 't-aufruf|text', ['bis' => time() + 3600], ['pdf' => 'fhir']], [new PraxisherzUnklar('ungeklärt', 503), 't-aufruf|pdf', [], []], [new PraxisherzUnklar('ungeklärt'), 't-geraet|text', ['bis' => 1], ['pdf' => 'geraet']]] as [$x, $wo, $mehr, $soll]) {
        $f = new WegFhir(); $f->f = [$wo => $x]; $steht = [];
        try { PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), weg_auftrag($f, $steht, $mehr)); check(false, 'ungeklärt weitergemacht'); }
        catch (PraxisherzUnklar) { check($steht === $soll && weg_dateien($dir) === [], 'nichts doppelt: ' . json_encode($steht)); }
    }
    // Ungeklärt nur beim Anlegen des Kontexts: in der Akte steht nichts, GDT darf übernehmen (kontextOhneAkte wirft dann nie PraxisherzUnklar)
    $n = new class(['base_url' => 'https://t2med.example.org/fhir', 'api_key' => 'x']) extends PraxisherzFhir {
        protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array { throw new PraxisherzUnklar('zu langsam', 1); }
    };
    try { $n->kontextOhneAkte(['token' => 't', 'lanr' => '123456789'], ['nummer' => '1', 'nachname' => 'B', 'vorname' => 'E', 'geburtsdatum' => '1985-05-12']); check(false, 'Kontext'); }
    catch (PraxisherzUnklar) { check(false, 'Kontext ohne Akte meldet ungeklärt'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'keinen Kontext'), $e->getMessage()); }
}

function test_abgelehnt_und_teilablage(): void {
    $dir = tmpdir();
    // PDF steht über FHIR, Eintrag sicher abgelehnt: nur der Eintrag geht per GDT
    $f = new WegFhir(); $f->f = ['t-aufruf|text' => new RuntimeException('abgelehnt', 422)]; $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht));
    $d = weg_dateien($dir);
    check(count($d) === 1 && $d[0]['pdf'] === '' && $d[0]['text'] === 'Leber: normal' && $steht === ['pdf' => 'fhir', 'text' => 'gdt'], 'nur der Rest per GDT: ' . json_encode($steht));
    check($r['satz'] === 'Dokument über FHIR, Akteneintrag per GDT, weil es über FHIR nicht ging', 'Satz: ' . $r['satz']);
    // Zugang abgelehnt (403), keine Verbindung: weiter
    foreach ([[403, 'abgelehnt hat'], [PraxisherzFhir::KEINE_VERBINDUNG, 'nicht erreichbar war']] as [$code, $wort]) {
        $f = new WegFhir(); $f->f = ['t-aufruf|pdf' => new RuntimeException('x', $code)]; $steht = [];
        $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht));
        check($r['weg'] === 'gdt' && str_contains($r['satz'], $wort), $r['satz']);
    }
    // erneuter Versuch: was steht, geht nicht noch einmal hinaus
    $f = new WegFhir(); $steht = ['pdf' => 'fhir'];
    PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['bis' => 1]));
    check(weg_dateien($dir)[0]['pdf'] === '', 'PDF nicht doppelt');
    // Zusatz (Kontaktdaten) scheitert: Hinweis, kein anderer Weg
    $f = new WegFhir(); $f->f = ['t-aufruf|kontakt' => new RuntimeException('inzwischen geändert')]; $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), weg_auftrag($f, $steht));
    check($r['weg'] === 'fhir' && str_contains($r['text'], 'inzwischen geändert') === ($r['text'] !== '') && $r['hinweise'] !== [] && weg_dateien($dir) === [], 'Zusatz nur Hinweis: ' . $r['text']);
    // alles scheitert: beide Gründe in der Meldung
    $f = new WegFhir(); $f->f = ['t-aufruf|pdf' => new RuntimeException('Schlüssel falsch', 401), 'kontext' => new RuntimeException('Patient nicht eindeutig')]; $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, false, true, true), weg_auftrag($f, $steht)); check(false, 'abgelegt'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'Schlüssel falsch') && str_contains($e->getMessage(), 'Patient nicht eindeutig'), $e->getMessage()); }
}

function test_gdt_kontext_und_platz(): void {
    $dir = tmpdir();
    $k = weg_modul($dir, true, true, true);
    $g = PraxisherzGdt::anlegen($k, "$dir/daten", ['gdt' => base64_encode("01380006302\r\n0133000" . "815\r\n0173101Beispiel\r\n0143102Erika\r\n017310312051985\r\n"), 'aktion' => 'sono-archiv', 'arbeitsplatz' => str_repeat('cd', 8)]);
    $f = new WegFhir(); $steht = [];
    // Aufruf über GDT: Device Flow zuerst (Patient aus der Datei), sonst an den PC des Auftrags
    $r = PraxisherzRueckweg::ablegen($k, weg_auftrag($f, $steht, ['kontext' => $g['kontext'], 'token' => '', 'bis' => null, 'daten' => "$dir/daten", 'patient' => []]));
    check($r['weg'] === 'geraet' && $r['satz'] === 'über den Device Flow' && $f->a[0][1] === '815', 'GDT-Aufruf über den Device Flow: ' . json_encode($r));
    $f = new WegFhir(); $steht = [];
    $wirft = static function (): string { throw new RuntimeException('PC unbekannt'); };
    PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['kontext' => $g['kontext'], 'token' => '', 'daten' => "$dir/daten", 'patient' => [], 'platz' => $wirft]));
    $d = weg_dateien($dir)[0];
    check($d['platz'] === str_repeat('cd', 8) && $d['aktion'] === 'sono-archiv' && $d['patient']['nachname'] === 'Beispiel', 'an den PC des Auftrags');
    // Platz verlangt, aber unbekannt: nichts an irgendeinen PC
    $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['bis' => 1, 'platz' => $wirft])); check(false, 'ohne PC abgelegt'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'PC unbekannt') && weg_dateien($dir) === [], $e->getMessage()); }
    $m = static fn(array $h, array $a) => PraxisherzRueckweg::moeglich(weg_modul($dir, ...$h), $a + ['patient' => ['nummer' => '1', 'geburtsdatum' => '1985-05-12']]);
    check($m([true, true, true], ['kontext' => 'k', 'token' => 't', 'bis' => time() + 9]) === ['fhir', 'geraet', 'gdt'] && $m([true, true, false], ['kontext' => 'k', 'token' => 't', 'bis' => 1]) === ['gdt'] && $m([false, true, false], []) === [], 'mögliche Wege');
}

function test_echte_anfrage(): void {
    // Echte cURL-Fehler: Verbindung abgelehnt = sicher nicht geschrieben; HTTP-Status 5xx/408 = ungeklärt, 4xx = abgelehnt
    $f = new class(['base_url' => 'https://127.0.0.1:1/fhir', 'api_key' => 'erfunden']) extends PraxisherzFhir {};
    try { $f->transaktionSenden('t', PraxisherzRueckweg::freitext('k', 'b', 'x', 1)); check(false, 'abgelegt'); }
    catch (PraxisherzUnklar) { check(false, 'Verbindung abgelehnt gilt als ungeklärt'); }
    catch (RuntimeException $e) { check($e->getCode() === PraxisherzFhir::KEINE_VERBINDUNG, 'Code'); }
    // Server nimmt die Verbindung an, antwortet aber nicht auf TLS: Zeitgrenze vor dem Senden
    $s = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)explode(':', stream_socket_get_name($s, false))[1];
    $f = new class(['base_url' => "https://127.0.0.1:$port/fhir", 'api_key' => 'erfunden']) extends PraxisherzFhir { protected const ZEIT_SCHREIBEN = 1; };
    try { $f->transaktionSenden('t', PraxisherzRueckweg::freitext('k', 'b', 'x', 1)); check(false, 'abgelegt'); }
    catch (PraxisherzUnklar) { check(false, 'Zeitgrenze vor dem Senden gilt als ungeklärt'); }
    catch (RuntimeException) {}
    foreach ([400 => false, 401 => false, 409 => false, 422 => false, 408 => true, 500 => true, 502 => true, 503 => true] as $st => $unklar) {
        try { PraxisherzFhir::antwortPruefen($st, null); check(false, 'angenommen'); }
        catch (RuntimeException $e) { check(($e instanceof PraxisherzUnklar) === $unklar && $e->getCode() === $st, "HTTP $st"); }
    }
}

run_tests();
