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
    check(count($d) === 1 && $d[0]['pdf'] === '' && $d[0]['text'] === 'Leber: normal' && $steht === ['pdf' => 'fhir', 'kontakt' => 'fhir', 'text' => 'gdt'], 'nur der Rest per GDT: ' . json_encode($steht));
    check($r['satz'] === 'Dokument über FHIR, Telefon und E-Mail über FHIR, Akteneintrag per GDT, weil es über FHIR nicht ging', 'Satz: ' . $r['satz']);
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

/** FHIR-Zugang, der Kontexte wirklich anlegt (kontextOhneAkte der Basis), mit nachgestellten Antworten von T2med. */
function weg_t2med(array $patient, int $status = 200): PraxisherzFhir {
    return new class(['base_url' => 'https://t2med.example.org/fhir', 'api_key' => 'x'], $patient, $status) extends PraxisherzFhir {
        public function __construct(array $v, private array $p, private int $st) { parent::__construct($v); }
        protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array {
            if (str_contains($url, '/Patient')) return ['status' => $this->st, 'body' => $this->st === 200 ? ['resourceType' => 'Bundle', 'entry' => array_map(static fn($p) => ['resource' => $p], $this->p)] : null];
            throw new RuntimeException('LANR unbekannt');       // technischer Grund nach der Patientenprüfung
        }
    };
}

function test_patient_passt_nicht(): void {
    $dir = tmpdir();
    $p = static fn(string $id, string $geb, string $nr): array => ['resourceType' => 'Patient', 'id' => $id, 'birthDate' => $geb, 'name' => [['family' => 'Beispiel', 'given' => ['Erika']]],
        'identifier' => [['system' => PraxisherzFhir::NUMMER, 'value' => $nr]]];
    $ohnePid = ['nummer' => '4711', 'nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1985-05-12'];
    foreach (['anderes Geburtsdatum' => [weg_t2med([$p('p1', '1990-01-01', '4711')]), []], 'andere Nummer' => [weg_t2med([$p('p1', '1985-05-12', '4712')]), []], 'T2med-ID unbekannt' => [weg_t2med([], 404), []],
        'kein Treffer' => [weg_t2med([]), ['patient' => $ohnePid]], 'nicht eindeutig' => [weg_t2med([$p('p1', '1985-05-12', '4711'), $p('p2', '1985-05-12', '4711')]), ['patient' => $ohnePid]]] as $fall => [$f, $mehr]) {
        $steht = [];
        $a = ['fhir' => $f] + $mehr + weg_auftrag(new WegFhir(), $steht, ['bis' => 1]);
        try { PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), $a); check(false, "$fall: abgelegt"); }
        catch (PraxisherzPatientUnpassend $e) { check(weg_dateien($dir) === [] && $steht === [] && str_contains($e->getMessage(), 'T2med'), "$fall: " . $e->getMessage()); }
    }
    // technischer Grund (Arztrolle fehlt), Zugang abgelehnt: GDT darf übernehmen
    foreach ([weg_t2med([$p('p1', '1985-05-12', '4711')]), weg_t2med([], 403)] as $f) {
        $steht = [];
        check(PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), ['fhir' => $f] + weg_auftrag(new WegFhir(), $steht, ['bis' => 1]))['weg'] === 'gdt', 'technischer Grund: per GDT');
    }
    // Antwort auf einen GDT-Auftrag: Patient und Nummer kommen von T2med selbst, die Datei geht an diesen Auftrag zurück
    $k = weg_modul($dir, true, true, true);
    $g = PraxisherzGdt::anlegen($k, "$dir/daten", ['gdt' => base64_encode("01380006302\r\n0133000" . "815\r\n0173101Beispiel\r\n0143102Erika\r\n017310312051985\r\n"), 'aktion' => 'sono', 'arbeitsplatz' => str_repeat('cd', 8)]);
    $steht = [];
    $r = PraxisherzRueckweg::ablegen($k, ['fhir' => weg_t2med([])] + weg_auftrag(new WegFhir(), $steht, ['kontext' => $g['kontext'], 'token' => '', 'daten' => "$dir/daten", 'patient' => []]));
    check($r['weg'] === 'gdt' && weg_dateien($dir)[0]['patient']['nummer'] === '815', 'GDT-Auftrag wird per GDT beantwortet');
}

function test_teil_inhaltlich_abgelehnt(): void {
    $dir = tmpdir();
    // (a) Eintrag 422, GDT aus: die übrigen Teile gehen trotzdem, die Meldung nennt, was fehlt
    $f = new WegFhir(); $f->f = ['t-aufruf|text' => new RuntimeException('Kürzel unbekannt.', 422)]; $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, false, true, false), weg_auftrag($f, $steht)); check(false, 'abgelegt'); }
    catch (RuntimeException $e) { check($steht === ['pdf' => 'fhir', 'kontakt' => 'fhir'] && str_contains($e->getMessage(), 'Kürzel unbekannt') && str_contains($e->getMessage(), 'Nicht in der Akte: Akteneintrag.'), $e->getMessage()); }
    // Zugang verloren (401) beim Eintrag: der Weg endet, alle offenen Teile stehen in der Meldung
    $f = new WegFhir(); $f->f = ['t-aufruf|text' => new RuntimeException('Zugang weg.', 401)]; $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, false, true, false), weg_auftrag($f, $steht)); check(false, 'abgelegt'); }
    catch (RuntimeException $e) { check($steht === ['pdf' => 'fhir'] && str_contains($e->getMessage(), 'Nicht in der Akte: Akteneintrag, Telefon und E-Mail.'), $e->getMessage()); }
    // ungeklärt: nennt ebenso, was nicht mehr versucht wurde
    $f = new WegFhir(); $f->f = ['t-aufruf|text' => new PraxisherzUnklar('ungeklärt')]; $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, true), weg_auftrag($f, $steht)); check(false, 'abgelegt'); }
    catch (PraxisherzUnklar $e) { check(str_contains($e->getMessage(), 'Nicht mehr versucht: Telefon und E-Mail.') && weg_dateien($dir) === [], $e->getMessage()); }
    // Hauptteil zu groß (413): er geht per GDT, der Rest weiter über FHIR
    $haupt = static function (array $a): array { $a['teile'][0]['haupt'] = true; return $a; };
    $f = new WegFhir(); $f->f = ['t-aufruf|pdf' => new RuntimeException('zu groß', 413)]; $steht = [];
    $r = PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), $haupt(weg_auftrag($f, $steht)));
    $d = weg_dateien($dir);
    check($steht === ['pdf' => 'gdt', 'text' => 'fhir', 'kontakt' => 'fhir'] && count($d) === 1 && $d[0]['text'] === '' && $r['nicht'] === [] && str_contains($r['text'], 'Dokument per GDT') && str_contains($r['text'], 'weil'), json_encode([$steht, $r]));
    // … ohne GDT geht gar nichts hinaus (sonst käme der Eintrag beim nächsten Versuch doppelt)
    $f = new WegFhir(); $f->f = ['t-aufruf|pdf' => new RuntimeException('zu groß', 413)]; $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, false, true, false), $haupt(weg_auftrag($f, $steht))); check(false, 'abgelegt'); }
    catch (RuntimeException $e) { check($steht === [] && $f->a === [], 'Hauptteil fehlt: nichts anderes'); }
}

function test_buendel_teils_angenommen(): void {
    $f = static fn(array $status) => new class(['base_url' => 'https://t2med.example.org/fhir', 'api_key' => 'x'], $status) extends PraxisherzFhir {
        public function __construct(array $v, private array $st) { parent::__construct($v); }
        protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = self::PATIENT): array {
            return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'entry' => array_map(static fn($s) => ['response' => ['status' => $s]], $this->st)]];
        }
    };
    $f(['201 Created', '201'])->transaktionSenden('t', []);
    foreach ([[['201', '422'], true], [['422', '201'], true], [['422', '400'], false], [['422', '503'], true]] as [$st, $unklar]) {
        try { $f($st)->transaktionSenden('t', []); check(false, 'angenommen'); }
        catch (RuntimeException $e) { check(($e instanceof PraxisherzUnklar) === $unklar, implode('+', $st) . ': ' . $e->getMessage()); }
    }
}

function test_pc_dieses_browsers(): void {
    $dir = tmpdir();
    weg_modul($dir, true, true, false);
    foreach ([[null, 'Diesen PC erkennen'], [false, 'meldet sich nicht'], [true, '']] as [$online, $wort]) {
        $k = new PraxisherzModul('sono', $online === null ? [] : ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => str_repeat('ef', 8), 'name' => 'Labor', 'online' => $online]))], "$dir/verb");
        $steht = []; $a = weg_auftrag(new WegFhir(), $steht, ['bis' => 1]); unset($a['platz']);
        try { PraxisherzRueckweg::ablegen($k, $a); check($wort === '' && weg_dateien($dir)[0]['platz'] === str_repeat('ef', 8), 'an diesen PC'); }
        catch (RuntimeException $e) { check($wort !== '' && str_contains($e->getMessage(), $wort) && weg_dateien($dir) === [], $e->getMessage()); }
    }
    // Hintergrund ohne gemerkten PC: nie an irgendeinen Agent
    $steht = [];
    foreach (glob("$dir/erg/gdt-*.json") as $x) unlink($x);
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag(new WegFhir(), $steht, ['bis' => 1, 'platz' => ''])); check(false, 'ohne PC abgelegt'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'nicht bekannt') && weg_dateien($dir) === [], $e->getMessage()); }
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
    // Auftrag über GDT ohne erkannten PC: an den PC, an dem die Person sitzt; ist auch der unbekannt, wird nichts geschrieben
    $o = PraxisherzGdt::anlegen($k, "$dir/daten", ['gdt' => base64_encode("01380006302\r\n0133000" . "815\r\n0173101Beispiel\r\n0143102Erika\r\n017310312051985\r\n"), 'aktion' => 'sono']);
    foreach (glob("$dir/erg/gdt-*.json") as $x) unlink($x);
    $steht = [];
    PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['kontext' => $o['kontext'], 'token' => '', 'daten' => "$dir/daten", 'patient' => [], 'platz' => static fn(): string => str_repeat('ef', 8)]));
    check(weg_dateien($dir)[0]['platz'] === str_repeat('ef', 8), 'Auftrag ohne PC: an den eigenen');
    $steht = [];
    try { PraxisherzRueckweg::ablegen(weg_modul($dir, true, true, false), weg_auftrag($f, $steht, ['kontext' => $o['kontext'], 'token' => '', 'daten' => "$dir/daten", 'patient' => [], 'platz' => $wirft])); check(false, 'ohne PC abgelegt'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'PC unbekannt') && weg_dateien($dir) === [], $e->getMessage()); }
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

// ---- Marke „wird geschrieben“ ---------------------------------------------------------------------------------------------------
/** Abbruch mitten im Vorgang (Dienst beendet, Strom weg): nichts danach läuft noch, auch keine Fehlerbehandlung des Moduls. */
final class Abbruch extends Error {}

/** Speicher einer Marke, der bei Ereignis Nummer $bei abbricht (jedes Schreiben zählt davor und danach). */
final class MarkenSpeicher {
    public string $marke = '';
    public int $n = 0;
    public int $bei = 0;
    public function ereignis(): void { if (++$this->n === $this->bei) throw new Abbruch(); }
    public function marke(): PraxisherzMarke {
        return new PraxisherzMarke($this->marke, function (string $neu, string $alt): bool {
            $this->ereignis();
            if ($this->marke !== $alt) return false;
            $this->marke = $neu;
            $this->ereignis();
            return true;
        });
    }
}

function marke_teile(MarkenSpeicher $m, array &$akte): array {
    $teil = static function (string $n) use ($m, &$akte): array { return ['name' => $n, 'gdt' => ['text' => $n], 'fhir' => static function () use ($m, $n, &$akte): void { $m->ereignis(); $akte[] = $n; $m->ereignis(); }]; };
    return [['haupt' => true] + $teil('Dokument'), $teil('Akteneintrag'), ['zusatz' => true] + $teil('Eintrag „fa“')];
}

/** Abbruch an jeder Stelle: Danach steht jeder Teil genau einmal in der Akte, und gefragt wird nur, wenn es wirklich offen ist. */
function test_abbruch_an_jeder_stelle(): void {
    foreach (['fhir', 'gdt'] as $weg) {
        $dir = tmpdir(); $gefragt = $stellen = 0;
        for ($bei = 1; $bei < 60; $bei++) {
            $k = weg_modul($dir, $weg === 'gdt', $weg === 'fhir', false);
            $m = new MarkenSpeicher(); $m->bei = $bei; $akte = [];
            $gdt = static function () use ($dir): array { return array_map(static fn($d) => (string)json_encode($d, JSON_UNESCAPED_UNICODE), weg_dateien($dir)); };
            $los = static function () use ($k, $m, &$akte, $weg): void {
                PraxisherzRueckweg::ablegen($k, ['marke' => $m->marke(), 'fhir' => new WegFhir(), 'kontext' => $weg === 'fhir' ? 'k' : '', 'token' => 't', 'bis' => time() + 3600, 'aktion' => 'sono', 'titel' => 'Test',
                    'platz' => str_repeat('ab', 8), 'patient' => ['nummer' => '4711', 'nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1985-05-12'], 'teile' => marke_teile($m, $akte)]);
            };
            $abgebrochen = false;
            try { $los(); } catch (Abbruch) { $abgebrochen = true; }
            if (!$abgebrochen) break;
            $stellen++;
            for ($runde = 0; $runde < 8; $runde++) {
                $x = $m->marke();
                if ($offen = $x->unklar()) {
                    $gefragt++;
                    try { $los(); check(false, 'schreibt trotz offener Frage'); } catch (RuntimeException) { /* wartet auf die Antwort */ }
                    // Die Person sieht nach: per GDT steht alles in einer Datei
                    $da = $weg === 'gdt' ? $gdt() !== [] : in_array($offen[0], $akte, true);
                    $x->beantworten($da, $x->kennung(), time() + PraxisherzMarke::FRIST);
                    continue;
                }
                $los();
                if (!$m->marke()->fehlt() && !$m->marke()->unklar()) break;
            }
            if ($weg === 'fhir') check($akte === ['Dokument', 'Akteneintrag', 'Eintrag „fa“'], "Abbruch bei $bei: " . json_encode($akte, JSON_UNESCAPED_UNICODE));
            else check(count($gdt()) === 1 && $akte === [], "GDT, Abbruch bei $bei: " . count($gdt()));
        }
        check($stellen >= ($weg === 'fhir' ? 20 : 6) && $gefragt > 0 && $gefragt < $stellen, "$weg: $stellen Stellen, $gefragt Fragen");
    }
}

/** Marke und Quittung vom PC zusammen: eine Datei mit Quittung, die Marke steht, und ein zweiter Aufruf schreibt nichts mehr. */
function test_marke_mit_quittung(): void {
    $dir = tmpdir(); $k = weg_modul($dir, true, false, false); $m = new MarkenSpeicher(); $akte = [];
    $los = static function () use ($k, $m, &$akte): array {
        return PraxisherzRueckweg::ablegen($k, ['marke' => $m->marke(), 'quittung' => true, 'fhir' => new WegFhir(), 'aktion' => 'sono', 'titel' => 'Test', 'platz' => str_repeat('ab', 8),
            'patient' => ['nummer' => '4711', 'nachname' => 'Beispiel', 'vorname' => 'Erika', 'geburtsdatum' => '1985-05-12'], 'teile' => marke_teile($m, $akte)]);
    };
    $r = $los(); $d = array_values(weg_dateien($dir));
    check($r['weg'] === 'gdt' && count($d) === 1 && $d[0]['quittung'] === true && PraxisherzGdt::quittung($k, $r['kennung'])['stand'] === 'liegt', 'Datei mit Quittung');
    check(!$m->marke()->fehlt() && !$m->marke()->unklar() && $m->marke()->steht('Dokument'), 'Marke steht');
    check($los()['kennung'] === '' && count(weg_dateien($dir)) === 1, 'kein zweites Mal');
}

function test_marke_ablehnung_und_unklar(): void {
    $dir = tmpdir(); $k = weg_modul($dir, false, true, false);
    $m = new MarkenSpeicher(); $akte = []; $wirft = [];
    $los = static function () use ($k, $m, &$akte, &$wirft): ?Throwable {
        $t = marke_teile($m, $akte);
        foreach ($t as $i => $x) $t[$i]['fhir'] = static function () use ($x, &$wirft): void { if (isset($wirft[$x['name']])) throw $wirft[$x['name']]; $x['fhir'](); };
        try { PraxisherzRueckweg::ablegen($k, ['marke' => $m->marke(), 'fhir' => new WegFhir(), 'kontext' => 'k', 'token' => 't', 'bis' => time() + 3600, 'teile' => $t]); return null; } catch (Throwable $e) { return $e; }
    };
    // sicher abgelehnt: wiederholbar, das Dokument geht nicht noch einmal hinaus; ein abgelehnter Zusatz bleibt weg
    $wirft = ['Akteneintrag' => new RuntimeException('HTTP 422', 422), 'Eintrag „fa“' => new RuntimeException('HTTP 422', 422)];
    check($los() instanceof RuntimeException && $akte === ['Dokument'] && $m->marke()->fehlt() === ['Akteneintrag'] && !$m->marke()->unklar(), 'nur der Eintrag fehlt: ' . $m->marke);
    $wirft = [];
    check($los() === null && $akte === ['Dokument', 'Akteneintrag', 'Eintrag „fa“'], 'Rest nachgeholt: ' . json_encode($akte));
    check($los() === null && count(array_keys($akte, 'Dokument')) === 1, 'alles da: nichts mehr zu tun');
    // unklar: gesperrt bis zur Antwort, Antwort gilt nur für den gezeigten Stand
    $m = new MarkenSpeicher(); $akte = []; $wirft = ['Akteneintrag' => new PraxisherzUnklar('Zeitablauf')];
    check((static function () use ($k, $m, &$akte): ?Throwable {
        $t = marke_teile($m, $akte); $t[1]['fhir'] = static function (): void { throw new PraxisherzUnklar('Zeitablauf'); };
        try { PraxisherzRueckweg::ablegen($k, ['marke' => $m->marke(), 'fhir' => new WegFhir(), 'kontext' => 'k', 'token' => 't', 'bis' => time() + 3600, 'teile' => $t]); return null; } catch (Throwable $e) { return $e; }
    })() instanceof PraxisherzUnklar && $m->marke()->unklar() === ['Akteneintrag'], 'unklar gemerkt');
    $x = $m->marke(); $alt = $x->kennung();
    try { $x->beantworten(true, 'falsch'); check(false, 'fremde Kennung'); } catch (InvalidArgumentException) { /* richtig */ }
    check($x->beantworten(false, $alt) === ['Akteneintrag'] && $m->marke()->fehlt() === ['Akteneintrag', 'Eintrag „fa“'], '„Nein“: darf neu geschrieben werden: ' . $m->marke);
    try { $m->marke()->beantworten(true, $alt); check(false, 'zweite Antwort'); } catch (InvalidArgumentException) { /* richtig */ }
}

function test_marke_zwei_laeufe_und_versuche(): void {
    $m = new MarkenSpeicher(); $a = $m->marke(); $b = $m->marke();
    $a->setzen(['Dokument'], 'laeuft', 1000);
    try { $b->setzen(['Dokument'], 'laeuft', 1000); check(false, 'zweiter Lauf schreibt mit'); } catch (RuntimeException $e) { check($e->getMessage() === PraxisherzMarke::LAEUFT, 'zweiter Lauf wartet'); }
    check($m->marke()->laeuft(1010) && $m->marke()->unklar(1010) === [] && $m->marke()->unklar(1000 + PraxisherzMarke::FRIST) === ['Dokument'] && !$m->marke()->laeuft(1000 + PraxisherzMarke::FRIST), 'nach der Frist lebt der andere Lauf nicht mehr');
    // Höchstzahl mit wachsendem Abstand
    $m = new MarkenSpeicher(); $jetzt = 100000; $n = 0; $abstand = [];
    for ($t = $jetzt; $t < $jetzt + 10 * 86400; $t += 60) if ($m->marke()->faellig($t)) { $m->marke()->versuch($t); $abstand[] = $t; $n++; }
    check($n === PraxisherzMarke::VERSUCHE && $m->marke()->aufgehoert(), "höchstens 10 Versuche: $n");
    check($abstand[1] - $abstand[0] === 600 && $abstand[2] - $abstand[1] === 1200 && $abstand[9] - $abstand[8] === PraxisherzMarke::PAUSE_MAX, 'Abstand wächst: ' . json_encode($abstand));
    $m->marke()->vonVorn();
    check(!$m->marke()->aufgehoert() && $m->marke()->faellig($jetzt + 600), 'von Hand: zählt neu');
    check((new PraxisherzMarke('kaputt'))->fehlt() === [] && (new PraxisherzMarke('{"t":{"x":["böse",1],"y":"z"}}'))->unklar() === [], 'unlesbare Marke');
}

run_tests();
