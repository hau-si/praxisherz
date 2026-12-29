<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Sono: Fachlogik ohne Webserver (Bausteine, Untersuchungen, Messwerte und Geräteprofil, PDF, Übertragung an T2med mit nachgestellter
// Schnittstelle, Netzwerkablage, Übernahme alter Bilderordner). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSono\{Anleitungen, Ansicht, Bausteine, EinstAnsicht, Fhir, Geraete, Import, Messwerte, Pdf, Speicher, Start, Studien, Tiff, Uebertragung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
$dir = sys_get_temp_dir() . '/sono-test-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ablage'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/sono.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/sono.json", json_encode(['t2med' => ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => []],
    'ablage' => ['ausgang' => "$dir/ablage", 'ziele' => [['id' => 'nas', 'name' => 'Praxis-NAS']]]]));
Speicher::$data = "$dir/daten";
$k = new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel', 'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel']))], "$dir/verbindungen", "$dir/schluessel");

/** Nachgestelltes T2med: merkt sich, was geschrieben würde. */
final class TestFhir extends Fhir {
    public array $dokumente = [];
    public array $eintraege = [];
    public array $bilder = [];
    public function bilderAblegen(string $kontext, string $token, string $tiff, string $titel, int $zeit): void { $this->bilder[] = [$kontext, $tiff, $titel]; }
    public string $fehlerEintrag = '';
    public function patient(string $kontext, string $token): array {
        return ['id' => 'p-4711', 'nummer' => '4711', 'name' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geschlecht' => 'male', 'geburtsdatum' => '1970-04-01', 'telefon' => '', 'email' => '', 'adresse' => ''];
    }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->dokumente[] = [$kontext, $token, $pdf, $titel]; }
    public array $ohneAkte = [];
    public function kontextOhneAkte(array $zugang, array $patient): array {
        $this->ohneAkte[] = [$zugang['token'], $patient['nummer'], $patient['nachname'], $patient['geburtsdatum']];
        return ['kontext' => 'ctx-ga-' . count($this->ohneAkte), 'patient' => $this->patient('', '')];
    }
    public array $diagnosen = [];
    public array $procedere = [];
    public array $weitere = [];
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $diagnosen = [], string $procedere = '', array $weitere = []): void {
        $this->weitere = $weitere;
        if ($this->fehlerEintrag !== '') throw new RuntimeException($this->fehlerEintrag);
        $this->eintraege[] = [$kontext, $kuerzel, $text];
        foreach ($diagnosen as $d) $this->diagnosen[] = $d['icd'] . ':' . $d['rel'];
        if ($procedere !== '') $this->procedere[] = $procedere;
    }
}
$fhir = new TestFhir(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']);
$bild = static function (string $pfad, int $b = 320, int $h = 240): void { $i = imagecreatetruecolor($b, $h); imagefilledellipse($i, 100, 100, 80, 60, imagecolorallocate($i, 200, 200, 200)); imagejpeg($i, $pfad, 80); };
$bildAnlegen = static function (int $studie, int $nr, int $pdf = 0) use ($bild): void {
    $o = Studien::ordner($studie);
    if (!is_dir($o)) mkdir($o, 0700, true);
    $bild("$o/$nr.jpg"); $bild("$o/k$nr.jpg", 90, 60);
    Speicher::pdo()->prepare('INSERT INTO bilder (studie, nr, art, datei, sop, zeit, pdf, breite, hoehe) VALUES (?, ?, ?, ?, ?, ?, ?, 320, 240)')->execute([$studie, $nr, 'bild', "$nr.jpg", "t:$studie:$nr", time(), $pdf]);
    Speicher::pdo()->prepare("UPDATE studien SET status = CASE status WHEN 'warteliste' THEN 'bilder' ELSE status END, bilder_zeit = ? WHERE id = ?")->execute([time(), $studie]);
};

// --- Bausteine: Normalbefund ist vorgewählt, Text entsteht auf dem Server ---
foreach (Bausteine::ARTEN as $art => $name) {
    $v = Bausteine::vorlage($art);
    check($v['titel'] !== '', "$art: Titel fehlt");
    $n = Bausteine::normalbefund($art);
    $t = Bausteine::text($art, $n);
    if ($art !== 'frei') {
        check(count($v['organe']) >= 3 && count($t['zeilen']) >= 3, "$art: Normalbefund hat zu wenige Zeilen");
        check($t['beurteilung'] === $v['normal'], "$art: Beurteilung des Normalbefunds");
        foreach ($t['zeilen'] as $z) check(!str_contains($z[1], '!') && !str_contains($z[1], '+'), "$art: Kennzeichen im Text");
    }
}
$n = Bausteine::normalbefund('abdomen');
$leber = array_key_first($n['organe']);
check($n['organe'][$leber]['c'] === ['normal groß', 'glatt begrenzt', 'homogenes Parenchym'], 'Normalbefund der Leber vorgewählt');
$n['organe'][$leber]['c'] = ['Steatose II°', "Steatose II°", "mit\x07Steuerzeichen"];
$n['organe']['gibtesnicht'] = ['c' => ['x'], 't' => ''];
$n['organe'][$leber]['t'] = "20 mm\x07 Zyste <b>";
$n['werte'] = ['leber_mcl' => ['w' => '152', 'g' => true], 'unbekannt' => ['w' => '1'], 'milz_l' => ['w' => 'abc']];
$p = Bausteine::pruefen('abdomen', $n);
check($p['organe'][$leber]['c'] === ['Steatose II°', 'mit Steuerzeichen'] && !isset($p['organe']['gibtesnicht']), 'Bausteine bereinigt, fremde Abschnitte fallen weg');
check(!str_contains($p['organe'][$leber]['t'], "\x07"), 'Steuerzeichen entfernt');
check(array_keys($p['werte']) === ['leber_mcl'], 'nur bekannte, lesbare Messwerte');
$t = Bausteine::text('abdomen', $p);
check(str_contains($t['beurteilung'], 'Steatose II°') && !str_contains($t['beurteilung'], 'Unauffälliger'), 'Beurteilung nennt das Auffällige: ' . $t['beurteilung']);
check($t['werte'][0][0] === 'Leber (MCL)' && str_contains($t['werte'][0][1], '152'), 'Messwert im Text');
$akte = Bausteine::akte('abdomen', $p, 'voll', '06.12.2026');
$kurz = Bausteine::akte('abdomen', $p, 'kurz', '06.12.2026');
check(str_contains($akte, 'Gallenblase') && str_contains($akte, 'Steatose II°') && strlen($kurz) < strlen($akte) && str_contains($kurz, 'Steatose II°'), 'Akteneintrag voll und kurz');
// Akteneintrag: Überschrift, Leerzeile, je Organ eine Zeile, Leerzeile, Beurteilung; Schallbedingungen bei jeder Untersuchung
foreach (array_keys(Bausteine::ARTEN) as $art) {
    $nb = Bausteine::normalbefund($art);
    check($nb['schall'] === 'gut' && Bausteine::pruefen($art, $nb)['schall'] === 'gut' && Bausteine::text($art, $nb)['zeilen'][0] === ['Schallbedingungen', 'gut.'], "$art: Schallbedingungen gut als Vorgabe");
}
$an = Bausteine::normalbefund('abdomen', 'm');
$an['schall'] = 'eingeschraenkt';
$an['werte'] = ['leber_mcl' => ['w' => '140', 'g' => false]];
$an = Bausteine::pruefen('abdomen', $an, 'm');
$abs = explode("\n\n", Bausteine::akte('abdomen', $an, 'voll', '07.12.2026'));
$zl = explode("\n", $abs[1] ?? '');
check(count($abs) === 3 && $abs[0] === 'Sonographie Abdomen vom 07.12.2026:' && $zl[0] === 'Schallbedingungen: eingeschränkt beurteilbar.' && str_starts_with($zl[1], 'Messwerte: Leber (MCL) 140')
    && str_starts_with($zl[2], 'Leber: ') && count($zl) === 2 + count(Bausteine::vorlage('abdomen', 'm')['organe']) && $abs[2] === 'Beurteilung: Unauffälliger sonographischer Befund des Abdomens.', 'Akteneintrag mit Zeilen je Organ: ' . json_encode($abs, JSON_UNESCAPED_UNICODE));
check(!str_contains(Bausteine::akte('abdomen', $an, 'kurz', '07.12.2026'), "\n"), 'kurzer Akteneintrag bleibt eine Zeile');
// Indikation: Vorschläge je Art, Feld im Befund, erste Zeile im Text und in der Akte
check(Bausteine::vorlage('abdomen')['indikation'] === ['Kontrolle', 'Bauchschmerzen', 'Erhöhte Leberwerte'] && in_array('Dyspnoe', Bausteine::vorlage('echo')['indikation'], true)
    && in_array('Knoten', Bausteine::vorlage('schilddruese')['indikation'], true) && count(array_filter(array_keys(Bausteine::ARTEN), static fn($a) => !Bausteine::vorlage($a)['indikation'])) === 0, 'Indikation: Vorschläge für jede Untersuchungsart');
$bi = Bausteine::pruefen('abdomen', ['indikation' => " Bauchschmerzen\n" . str_repeat('x', 300), 'werte' => ['leber_mcl' => ['w' => '140', 'g' => false]]] + Bausteine::normalbefund('abdomen', 'm'), 'm');
check(mb_strlen($bi['indikation']) === Bausteine::INDIKATION_MAX && Bausteine::normalbefund('carotis')['indikation'] === '', 'Indikation wird begrenzt, Normalbefund ohne Indikation');
$bi['indikation'] = 'Kontrolle, Bauchschmerzen';
$ak = explode("\n", Bausteine::akte('abdomen', $bi, 'voll', '07.12.2026'));
check($ak[2] === 'Indikation: Kontrolle, Bauchschmerzen.' && $ak[3] === 'Schallbedingungen: gut.' && str_starts_with($ak[4], 'Messwerte: ') && Bausteine::text('abdomen', $bi)['zeilen'][0] === ['Indikation', 'Kontrolle, Bauchschmerzen.'], 'Indikation steht zuerst im Befund und in der Akte');
unset($bi['schall']);
$ak = explode("\n", Bausteine::akte('abdomen', Bausteine::pruefen('abdomen', ['indikation' => 'Kontrolle'] + array_diff_key($bi, ['schall' => 1]), 'm'), 'voll', '07.12.2026'));
check($ak[2] === 'Indikation: Kontrolle.' && str_starts_with($ak[3], 'Messwerte: '), 'ohne Schallbedingungen folgen die Messwerte auf die Indikation');
// Abschnitte nur für ein Geschlecht: Prostata (männlich), Uterus (weiblich)
$namen = static fn(array $v) => array_column($v['organe'], 'name');
check(in_array('Prostata', $namen(Bausteine::vorlage('abdomen', 'm')), true) && !in_array('Uterus', $namen(Bausteine::vorlage('abdomen', 'm')), true)
    && in_array('Uterus', $namen(Bausteine::vorlage('abdomen', 'w')), true) && !in_array('Prostata', $namen(Bausteine::vorlage('abdomen', 'w')), true)
    && count(array_intersect(['Prostata', 'Uterus'], $namen(Bausteine::vorlage('abdomen', '')))) === 2 && count(array_intersect(['Prostata', 'Uterus'], $namen(Bausteine::vorlage('abdomen', 'd')))) === 2, 'Abdomen: Prostata nur bei Männern, Uterus nur bei Frauen, bei unbekanntem Geschlecht beide');
$ids = array_column(Bausteine::vorlage('abdomen')['organe'], 'id', 'name');
check($ids['Freie Flüssigkeit'] === 'o10' && $ids['Harnblase'] === 'o9' && $ids['Prostata'] === 'prostata' && $ids['Uterus'] === 'uterus', 'Kennungen der früheren Abschnitte bleiben (alte Befunde passen weiter)');
// Darm im Abdomen (Wunsch des Nutzers, 23.12.2026): steht hinter der Aorta, verschiebt keine frühere Kennung
check($ids['Darm'] === 'darm' && array_search('Darm', array_keys($ids), true) === array_search('Aorta', array_keys($ids), true) + 1
    && in_array('K57.32', array_column(Bausteine::diagnosen('abdomen', Bausteine::pruefen('abdomen', ['organe' => ['darm' => ['c' => ['Divertikulitis'], 't' => '']]])), 'icd'), true), 'Darm mit Diagnosen');
Bausteine::zuruecksetzen('abdomen');
// Organauswahl: Symbole nach dem Namen des Abschnitts
check(array_map([Bausteine::class, 'organSymbol'], ['Leber', 'Niere rechts', 'Freie Flüssigkeit', 'Darm', 'Nebenniere', 'Isthmus']) === ['leber', 'niere', 'tropfen', 'darm', '', ''], 'Organsymbole');
$nm = Bausteine::normalbefund('abdomen', 'm'); $nw = Bausteine::normalbefund('abdomen', 'w'); $nu = Bausteine::normalbefund('abdomen', '');
check($nm['organe']['prostata']['c'] === ['normal groß, glatt begrenzt'] && !isset($nm['organe']['uterus']) && $nw['organe']['uterus']['c'] === ['unauffällig, soweit einsehbar'] && !isset($nw['organe']['prostata'])
    && $nu['organe']['prostata']['c'] === [] && $nu['organe']['uterus']['c'] === [] && $nu['organe']['o1']['c'] !== [], 'Normalbefund wählt den passenden Abschnitt vor, bei unbekanntem Geschlecht keinen');
$fremd = Bausteine::pruefen('abdomen', ['organe' => ['uterus' => ['c' => ['!Myom'], 't' => 'x']]] + $nm, 'm');
check(!isset($fremd['organe']['uterus']) && !str_contains(Bausteine::akte('abdomen', $fremd, 'voll', '07.12.2026'), 'Uterus') && str_contains(Bausteine::akte('abdomen', Bausteine::pruefen('abdomen', $nw, 'w'), 'voll', '07.12.2026'), 'Uterus: unauffällig'), 'Abschnitt des anderen Geschlechts wird verworfen');
$dm = Bausteine::pruefen('abdomen', ['organe' => ['prostata' => ['c' => ['vergrößert'], 't' => '']]] + $nm, 'm');
check(in_array('N40', array_column(Bausteine::diagnosen('abdomen', $dm), 'icd'), true) && str_contains(Bausteine::beurteilung(Bausteine::vorlage('abdomen', 'm'), $dm), 'Prostata: vergrößert'), 'Prostata vergrößert: Diagnose und Beurteilung');
$alt = $an; unset($alt['schall']);
check(Bausteine::pruefen('abdomen', $alt)['schall'] === '' && Bausteine::text('abdomen', Bausteine::pruefen('abdomen', $alt))['zeilen'][0][0] === 'Leber' && Bausteine::pruefen('abdomen', ['schall' => 'unsinn'] + $alt)['schall'] === 'gut', 'alter Befund ohne Schallbedingungen bleibt ohne; Unbekanntes wird gut');
// eigene Bausteine der Praxis
$e = ['titel' => 'Sonographie Abdomen', 'normal' => 'Alles gut.', 'organ' => [['id' => '', 'name' => 'Leber', 'text' => "+unauffällig\n!Zyste\nfrei wählbar"], ['id' => '', 'name' => 'Milz', 'text' => '+normal groß'], ['name' => '', 'text' => 'ohne Namen']], 'werte' => ['leber_mcl']];
try { Bausteine::speichern('abdomen', $e, 'anna'); $eigen = Bausteine::vorlage('abdomen'); } catch (Throwable $x) { check(false, 'Bausteine speichern: ' . $x->getMessage()); }
check(count($eigen['organe']) === 2 && Bausteine::text('abdomen', Bausteine::normalbefund('abdomen'))['beurteilung'] === 'Alles gut.', 'eigene Bausteine gelten');
$e['organ'][] = ['id' => '', 'name' => 'Uterus', 'nur' => 'w', 'text' => '+unauffällig'];
$e['organ'][] = ['id' => '', 'name' => 'Hoden', 'nur' => 'x', 'text' => '+unauffällig'];
Bausteine::speichern('abdomen', $e, 'anna');
$nur = array_column(Bausteine::vorlage('abdomen')['organe'], 'nur', 'name');
check($nur === ['Leber' => '', 'Milz' => '', 'Uterus' => 'w', 'Hoden' => ''] && count(Bausteine::vorlage('abdomen', 'm')['organe']) === 3 && str_contains(EinstAnsicht::bausteine('abdomen'), '<option value="w" selected>nur weiblich</option>'), 'eigene Abschnitte mit „Gilt für“ (Unbekanntes = für alle)');
$e['indikation'] = "Oberbauchschmerzen\n\nKontrolle";
Bausteine::speichern('abdomen', $e, 'anna');
check(Bausteine::vorlage('abdomen')['indikation'] === ['Oberbauchschmerzen', 'Kontrolle'] && str_contains(EinstAnsicht::bausteine('abdomen'), 'name="indikation"'), 'eigene Indikation-Vorschläge');
Bausteine::zuruecksetzen('abdomen');
check(count(Bausteine::vorlage('abdomen')['organe']) > 5, 'mitgelieferte Fassung wieder da');

// --- Geräte und Arbeitsplatz ---
$g1 = Geraete::speichern(0, ['name' => 'Sono Zimmer 2', 'ae' => 'hs40']);
$g2 = Geraete::speichern(0, ['name' => 'Echo', 'ae' => 'ECHO4']);
$ae1 = Geraete::eins($g1)['server_ae'];
check(Geraete::eins($g1)['ae'] === 'HS40' && preg_match('/^PH[A-Z2-9]{8}$/D', $ae1) === 1 && preg_match('/^PH[A-Z2-9]{8}$/D', Geraete::eins($g2)['server_ae']) === 1 && $ae1 !== Geraete::eins($g2)['server_ae'], 'eigener, zufälliger Servername je Gerät');
Geraete::speichern($g1, ['name' => 'Sono Zimmer 2', 'ae' => 'HS40', 'aktiv' => '1', 'ip' => ' 192.0.2.50 ']);
check(Geraete::eins($g1)['server_ae'] === $ae1 && Geraete::eins($g1)['ip'] === '192.0.2.50', 'Ändern behält den Servernamen; Adresse gespeichert');
foreach (['192.0.2', 'sono', '2001:db8::1', '192.0.2.300'] as $falsch) wirft(fn() => Geraete::speichern($g1, ['name' => 'Sono', 'ae' => 'HS40', 'aktiv' => '1', 'ip' => $falsch]), "ungültige Adresse: $falsch");
wirft(fn() => Geraete::speichern(0, ['name' => 'Doppelt', 'ae' => 'HS40']), 'doppelter Gerätename muss scheitern');
wirft(fn() => Geraete::speichern(0, ['name' => 'X', 'ae' => 'mit leer']), 'ungültiger AE-Titel muss scheitern');
Geraete::platzZuordnen($g2, ['id' => 'platz-1', 'name' => 'Zimmer 4']);
check(Geraete::fuerPlatz(['id' => 'platz-1', 'name' => 'Zimmer 4']) === $g2 && Geraete::fuerPlatz(['id' => 'anderer', 'name' => 'x']) !== $g2, 'Gerät am Arbeitsplatz vorgewählt');
Geraete::platzZuordnen($g1, ['id' => 'platz-1', 'name' => 'Zimmer 4']);
check(Geraete::fuerPlatz(['id' => 'platz-1', 'name' => 'Zimmer 4']) === $g1 && Geraete::eins($g2)['plaetze'] === [], 'ein Arbeitsplatz gehört zu einem Gerät');
// Arbeitsplatz ohne Vorwahl (z. B. Anmeldung): Gerät muss gewählt werden
$anm = ['id' => 'platz-anm', 'name' => 'Anmeldung'];
Geraete::wahlMerken($anm, $g2);
Geraete::wahlPlatzSetzen($anm);
check(Geraete::fuerPlatz($anm) === -1 && Geraete::istWahlPlatz($anm) && !Geraete::istWahlPlatz(null), 'Arbeitsplatz ohne Vorwahl: ' . Geraete::fuerPlatz($anm));
Geraete::wahlPlatzSetzen(['id' => 'platz-1', 'name' => 'Zimmer 4']);
check(Geraete::eins($g1)['plaetze'] === [] && Geraete::fuerPlatz(['id' => 'platz-1', 'name' => 'Zimmer 4']) === -1, 'ohne Vorwahl löst die Zuordnung');
Geraete::platzZuordnen($g1, ['id' => 'platz-1', 'name' => 'Zimmer 4']);
check(Geraete::fuerPlatz(['id' => 'platz-1', 'name' => 'Zimmer 4']) === $g1 && count(Geraete::wahlPlaetze()) === 1, 'Zuordnung beendet „ohne Vorwahl“');
wirft(fn() => Geraete::wahlPlatzSetzen([]), 'kein Arbeitsplatz');
Geraete::wahlPlatzLoesen('platz-anm');
check(Geraete::wahlPlaetze() === [] && Geraete::fuerPlatz($anm) === $g2, 'wieder mit Vorwahl');
$w = Anleitungen::werte(Geraete::eins($g1), 'praxisherz.example.org', ['warteliste' => 11112, 'bilder' => 11113]);
check(str_contains(json_encode($w), $ae1) && str_contains(json_encode($w), '11113'), 'Werte für das Gerät');
foreach (array_keys(Anleitungen::HERSTELLER) as $h) check(mb_strlen(Anleitungen::text($h)) > 200, "Anleitung $h");
check(str_contains(Anleitungen::text('samsung'), 'HS40'), 'Anleitung nennt das HS40');

// --- Untersuchung aus T2med ---
$start = Start::anlegen($k, ['context_id' => 'ctx-1', 'oauth_token' => 'geheim-token', 'fhir_base_url' => 'https://t2med.example.org/aps/fhir/api/r4'], $fhir, 'praxis.example.org');
check(preg_match('~^https://praxis\.example\.org/sono/#launch=([0-9a-f]{64})&m=sono$~', $start['url'], $m) === 1, 'Startadresse');
wirft(fn() => Start::anlegen($k, ['context_id' => 'ctx-2', 'oauth_token' => 't', 'fhir_base_url' => 'https://boese.example.org'], $fhir, 'praxis.example.org'), 'fremde FHIR-Adresse muss scheitern');
$pat = Start::einloesen($m[1]);
check($pat !== null && $pat['nummer'] === '4711' && $pat['geschlecht'] === 'm' && $pat['ziel'] === '' && Start::einloesen($m[1]) === null, 'Startcode nur einmal');
// Aufrufe „Archiv“ und „Schnellstart“
check(Start::ziel('sono-archiv') === 'archiv' && Start::ziel('sono-schnell-2') === 'neu:echo' && Start::ziel('sono') === '' && Start::ziel('praxisherz-sono-archiv') === '' && Start::ziel('fremd') === '', 'Ziel aus der Aktion');
Speicher::setzen('schnell_2', 'carotis');
$st = Start::anlegen($k, ['aktion' => 'sono-schnell-2', 'context_id' => 'ctx-1', 'oauth_token' => 'geheim-token', 'fhir_base_url' => 'https://t2med.example.org/aps/fhir/api/r4'], $fhir, 'praxis.example.org');
preg_match('/launch=([0-9a-f]{64})/', $st['url'], $mm);
check((Start::einloesen($mm[1])['ziel'] ?? '') === 'neu:carotis', 'Schnellstart nimmt die eingestellte Untersuchung');
Speicher::setzen('schnell_2', 'gibtesnicht');
check(Start::schnellArt(2) === 'echo' && Start::schnellArt(3) === 'schilddruese', 'Vorgaben der Schnellstarts');
check(!str_contains((string)Speicher::pdo()->query('SELECT token FROM kontexte')->fetchColumn(), 'geheim-token'), 'Token nur verschlüsselt');
$id = Studien::anlegen($pat, 'abdomen', $g1, 't2med', 'anna', 'ctx-1');
$s = Studien::eins($id);
check($s['status'] === 'warteliste' && $s['nr'] === 'PH00000001' && $s['nummer'] === '4711' && preg_match('/^[0-9.]{10,64}$/', $s['uid']) === 1, 'Untersuchung angelegt');
wirft(fn() => Studien::anlegen(['name' => ''], 'abdomen', 0, 'hand', 'anna'), 'ohne Namen');
wirft(fn() => Studien::anlegen(['name' => 'Max Mustermann', 'geburtsdatum' => '32.13.2020'], 'abdomen', 0, 'hand', 'anna'), 'falsches Geburtsdatum');
$hand = Studien::anlegen(['name' => 'Musterfrau, Erika', 'geburtsdatum' => '12.08.1958'], 'echo', 0, 'hand', 'anna');
check(Studien::eins($hand)['nachname'] === 'Musterfrau' && Studien::eins($hand)['geburtsdatum'] === '1958-08-12', 'Name und Datum von Hand');
check(count(Studien::liste('offen')) === 2 && Studien::zaehler()['offen'] === 2, 'Liste offen');

// --- Messwerte vom Gerät, Zuordnung, Profil ---
$ins = Speicher::pdo()->prepare('INSERT INTO messwerte (studie, sop, code, schema, bedeutung, wert, einheit, pfad) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$ins->execute([$id, 'sr1', 'L-1', '99TEST', 'Liver Length', 15.2, 'cm', 'Abdomen']);
$ins->execute([$id, 'sr1', 'X-1', '99TEST', 'Dist 1', 3.3, 'cm', 'Abdomen']);
$ins->execute([$id, 'sr1', 'R-1', '99TEST', 'Residual Volume', 40, 'ml', 'Bladder']);
$empf = Messwerte::empfangen(Geraete::eins($g1));
check(count($empf) === 3, 'empfangene Messwerte gelistet');
check(Messwerte::fuerStudie($id, Geraete::eins($g1)['profil']) === [], 'ohne Zuordnung kommt nichts in den Befund');
check((Messwerte::vorschlag(['bedeutung' => 'Residual Volume', 'einheit' => 'ml', 'code' => 'R-1', 'schema' => '99TEST', 'pfad' => ''])['ziel'] ?? '') === 'restharn', 'Vorschlag Restharn');
check(abs(Messwerte::faktor('cm', 'leber_mcl') - 10.0) < 1e-9, 'cm → mm');
$profil = Messwerte::profilPruefen(['name' => 'Test', 'zuordnung' => [['schema' => '99TEST', 'code' => 'L-1', 'bedeutung' => 'Liver Length', 'pfad' => 'Abdomen', 'ziel' => 'leber_mcl', 'faktor' => 10],
    ['schema' => 'x', 'code' => 'y', 'ziel' => 'gibt-es-nicht', 'faktor' => 1]]]);
check(count($profil['profil']['zuordnung']) === 1 && $profil['verworfen'] === 1, 'Profil geprüft');
Messwerte::profilSetzen($g1, $profil['profil']);
check(Messwerte::fuerStudie($id, Geraete::eins($g1)['profil']) === ['leber_mcl' => '152'], 'Messwert zugeordnet und umgerechnet: ' . json_encode(Messwerte::fuerStudie($id, Geraete::eins($g1)['profil'])));
$b = Studien::befund($k, Studien::eins($id));
check($b['werte']['leber_mcl'] === ['w' => '152', 'g' => true], 'Messwert steht im Befund');
// Genormte Echo-Kennungen gelten ohne Zuordnung; die Einheit wird umgerechnet; eine Zeile des Profils geht vor
$ins->execute([$id, 'sr2', '29436-3', 'LN', 'Left Ventricle Internal End Diastolic Dimension', 4.8, 'cm', 'Left Ventricle']);
$ins->execute([$id, 'sr2', '18043-0', 'LN', 'Left Ventricular Ejection Fraction', 61, '%', 'Left Ventricle']);
$ins->execute([$id, 'sr2', '399023006', 'SRT', 'RVSP', 28, 'mmHg', 'Right Ventricle']);
$ins->execute([$id, 'sr2', '11726-7', 'LN', 'Peak Velocity', 1.2, 'm/s', 'Aortic Valve']);
$w = Messwerte::fuerStudie($id, Geraete::eins($g1)['profil']);
check($w === ['leber_mcl' => '152', 'lvedd' => '48', 'ef' => '61', 'spap' => '28'], 'genormte Echo-Werte ohne Zuordnung, allgemeine Kennung nicht: ' . json_encode($w));
$zeilen = array_column(Messwerte::empfangen(Geraete::eins($g1)), null, 'code');
check($zeilen['29436-3']['genormt'] === true && $zeilen['29436-3']['ziel'] === 'lvedd' && abs($zeilen['29436-3']['faktor'] - 10) < 1e-9 && $zeilen['11726-7']['genormt'] === false && $zeilen['L-1']['genormt'] === false, 'Zuordnungsseite kennt die genormten');
$eigen = Geraete::eins($g1)['profil'];
$eigen['zuordnung'][] = ['schema' => 'LN', 'code' => '29436-3', 'bedeutung' => '', 'pfad' => '', 'ziel' => 'lvesd', 'faktor' => 1];
check(Messwerte::fuerStudie($id, Messwerte::profilPruefen($eigen)['profil'])['lvesd'] === '4,8' && !isset(Messwerte::fuerStudie($id, Messwerte::profilPruefen($eigen)['profil'])['lvedd']), 'eigene Zuordnung geht vor');
foreach (Messwerte::GENORMT as $liste) foreach ($liste as $ziel) check(isset(Messwerte::STANDARD[$ziel]), "genormt: $ziel ist kein Standardwert");
Speicher::pdo()->exec("DELETE FROM messwerte WHERE sop = 'sr2'");
// Einheiten: bekannte Schreibweisen werden umgerechnet, alles andere gilt nicht als fertiger Messwert
foreach ([['mm', 'lvedd', 48, 1.0], ['cm', 'lvedd', 4.8, 10.0], ['m', 'lvedd', 0.048, 1000.0], ['mm[Hg]', 'spap', 28, 1.0], ['mmHg', 'spap', 28, 1.0], ['kPa', 'spap', 4, 7.50062], ['m/s', 'av_vmax', 1.2, 1.0], ['cm/s', 'av_vmax', 120, 0.01], ['m/s', 'aci_re_vmax', 1.2, 100.0],
    ['cm3', 'restharn', 40, 1.0], ['mL', 'restharn', 40, 1.0], ['l', 'restharn', 0.04, 1000.0], ['ml/m2', 'lavi', 30, 1.0], ['cm²', 'av_koef', 2, 1.0], ['cm2', 'av_koef', 2, 1.0], ['mm2', 'av_koef', 200, 0.01],
    ['%', 'ef', 61, 1.0], ['%', 'ef', 0.8, 1.0], ['', 'ef', 61, 1.0], ['1', 'ef', 61, 1.0], ['1', 'ef', 0.61, 100.0], ['', 'e_a', 1.3, 1.0], ['1', 'e_e', 8, 1.0], ['{ratio}', 'e_a', 1.3, 1.0]] as [$von, $ziel, $wert, $soll]) {
    $f = Messwerte::faktor($von, $ziel, $wert);
    check($f !== null && abs($f - $soll) < 1e-9, "$wert $von → $ziel: " . json_encode($f));
}
foreach ([['', 'lvedd', 4.8], ['1', 'lvedd', 4.8], ['xyz', 'lvedd', 4.8], ['cm2', 'la', 18], ['cm/s', 'tapse', 12], ['', 'ef', 0.61], ['', 'ef', 610], ['cm', 'ef', 6], ['%', 'e_a', 120], ['cm/s', 'e_e', 8]] as [$von, $ziel, $wert]) check(Messwerte::faktor($von, $ziel, $wert) === null, "$wert „{$von}“ passt nicht zu $ziel");
foreach (Messwerte::STANDARD as $ziel => [, $einheit]) check(Messwerte::faktor($einheit, $ziel, 5.0) === 1.0, "eigene Einheit von $ziel erkannt");
// Am Befund: Rohwert mit Auswahl statt fertigem Wert; Bestätigtes und ausdrücklich Zugeordnetes gilt
$eo = Studien::anlegen(['name' => 'Paula Platzhalter', 'geburtsdatum' => '02.03.1961'], 'echo', $g1, 'hand', 'anna');
$ins->execute([$eo, 'sr3', '29436-3', 'LN', 'LVIDd', 4.8, '', 'Left Ventricle']);
$ins->execute([$eo, 'sr3', '29469-4', 'LN', 'LA Dimension', 18, 'cm2', 'Left Atrium']);
$ins->execute([$eo, 'sr3', '18043-0', 'LN', 'EF', 0.61, '', 'Left Ventricle']);
$ins->execute([$eo, 'sr3', '18038-0', 'LN', 'E/A', 1.3, '1', 'Mitral Valve']);
$ins->execute([$eo, 'sr3', '77903-3', 'LN', 'TAPSE', 2.2, 'cm', 'Right Ventricle']);
$bo = Studien::befund($k, Studien::eins($eo));
check(array_map(static fn($x) => $x['w'], $bo['werte']) === ['e_a' => '1,3', 'tapse' => '22'] && array_keys($bo['werte_offen']) === ['lvedd', 'la', 'ef'], 'nur Werte mit passender Einheit im Befund: ' . json_encode([$bo['werte'], $bo['werte_offen']]));
check($bo['werte_offen']['lvedd']['wahl'] === [['einheit' => 'mm', 'wert' => '4,8'], ['einheit' => 'cm', 'wert' => '48']] && $bo['werte_offen']['la']['fremd'] && $bo['werte_offen']['la']['wahl'] === [] && array_column($bo['werte_offen']['ef']['wahl'], 'wert') === ['0,61', '61'], 'Auswahl je Größe');
$eh = Ansicht::befundKarte(Studien::eins($eo), Bausteine::vorlage('echo'), $bo, [], '');
check(str_contains($eh, 'Messwerte bestätigen') && str_contains($eh, 'Gerät: 4,8 ohne Einheit') && str_contains($eh, 'Gerät: 18 „cm2“') && str_contains($eh, '4,8 cm = 48 mm') && str_contains($eh, 'data-einheit-ziel="lvedd" data-einheit-wert="48"') && str_contains($eh, 'name="w[lvedd]" value=""') && str_contains($eh, 'name="w[la]" value=""'), 'Rückfrage am Befund mit leerem Feld');
check(!str_contains(json_encode(Bausteine::text('echo', $bo), JSON_UNESCAPED_UNICODE), 'LVEDD'), 'Unbestätigtes steht nicht im Befundtext');
Studien::befundSpeichern($k, $eo, ['werte' => ['lvedd' => ['w' => '48', 'g' => false]] + $bo['werte']] + $bo, 'Anna Muster');
$bo = Studien::befund($k, Studien::eins($eo));
check($bo['werte']['lvedd'] === ['w' => '48', 'g' => false] && array_keys($bo['werte_offen']) === ['la', 'ef'], 'bestätigt: steht im Befund, keine Frage mehr');
$fest = Messwerte::profilPruefen(['zuordnung' => [['schema' => 'LN', 'code' => '29436-3', 'ziel' => 'lvedd', 'faktor' => 10]]])['profil'];
check(Messwerte::fuerStudie($eo, $fest)['lvedd'] === '48' && !isset(Messwerte::offeneEinheiten($eo, $fest)['lvedd']), 'ausdrücklich zugeordnet: der Faktor gilt auch ohne Einheit');
// Vor der Prüfung der Einheiten von selbst Gespeichertes steht nicht mehr im Befund, solange die Frage offen ist; von Hand Eingetragenes bleibt
Studien::befundSpeichern($k, $eo, ['werte' => ['lvedd' => ['w' => '4,8', 'g' => true]] + $bo['werte']] + $bo, 'Anna Muster');
$bo = Studien::befund($k, Studien::eins($eo));
check(!isset($bo['werte']['lvedd']) && isset($bo['werte_offen']['lvedd'], $bo['werte']['tapse']) && !str_contains(json_encode(Bausteine::text('echo', $bo), JSON_UNESCAPED_UNICODE), 'LVEDD'), 'alter Wert des Geräts mit unklarer Einheit nicht im Befund');
$ins->execute([$eo, 'sr4', '29436-3', 'LN', 'LVIDd', 5.0, 'cm', 'Left Ventricle']);
check(Messwerte::fuerStudie($eo, Geraete::eins($g1)['profil'])['lvedd'] === '50' && !isset(Messwerte::offeneEinheiten($eo, Geraete::eins($g1)['profil'])['lvedd']), 'spätere Messung mit Einheit beendet die Frage');
// Spätere Messung ohne Einheit: Der frühere Wert steht nicht als fertig da, aber zur Wahl
check(Studien::befund($k, Studien::eins($eo))['werte']['lvedd'] === ['w' => '50', 'g' => true], 'Messung mit Einheit steht im Befund');
$ins->execute([$eo, 'sr5', '29436-3', 'LN', 'LVIDd', 5.6, '', 'Left Ventricle']);
$bo = Studien::befund($k, Studien::eins($eo));
$eh = Ansicht::befundKarte(Studien::eins($eo), Bausteine::vorlage('echo'), $bo, [], '');
check(!isset($bo['werte']['lvedd']) && $bo['werte_offen']['lvedd']['frueher'] === '50' && str_contains($eh, 'frühere Messung: 50 mm') && str_contains($eh, '5,6 cm = 56 mm') && str_contains($eh, 'name="w[lvedd]" value=""'), 'frühere Messung nur zur Wahl');
// „Zuordnung speichern“ schreibt unveränderte genormte Zeilen nicht fest, geänderte schon
$ins->execute([$eo, 'sr6', '29436-3', 'LN', 'LVEDD', 4.8, 'cm', 'LV']);
$ins->execute([$eo, 'sr6', '18043-0', 'LN', 'EF neu', 0.61, '1', 'LV']);
$profilVor = Geraete::eins($g1)['profil'];
$_GET = [];
$formular = static fn(): array => array_map(static fn($z) => ['schema' => $z['schema'], 'code' => $z['code'], 'bedeutung' => $z['bedeutung'], 'pfad' => $z['pfad'], 'ziel' => $z['ziel'], 'faktor' => Messwerte::genau($z['faktor'])] + ($z['genormt'] ? ['norm' => Messwerte::normVorwahl($z)] : []),
    array_values(array_filter(Messwerte::empfangen(Geraete::eins($g1)), static fn($z) => $z['pfad'] === 'LV')));
$zl = $formular();
check(count($zl) === 2 && count(array_filter($zl, static fn($z) => isset($z['norm']))) === 2, 'zwei genormte Zeilen: ' . json_encode($zl));
Messwerte::zuordnungSpeichern($g1, $zl);
check(Geraete::eins($g1)['profil']['zuordnung'] === $profilVor['zuordnung'], 'unveränderte genormte Zeilen bleiben ohne festen Faktor');
$ins->execute([$eo, 'sr7', '29436-3', 'LN', 'LVEDD', 48, 'mm', 'LV']);
$ins->execute([$eo, 'sr7', '18043-0', 'LN', 'EF neu', 61, '%', 'LV']);
$fw = Messwerte::fuerStudie($eo, Geraete::eins($g1)['profil']);
check([$fw['lvedd'], $fw['ef']] === ['48', '61'], 'andere Einheit danach richtig umgerechnet: ' . json_encode($fw));
foreach ($zl as &$z) if ($z['ziel'] === 'lvedd') $z['faktor'] = '1';
unset($z);
Messwerte::zuordnungSpeichern($g1, $zl);
check(count(Geraete::eins($g1)['profil']['zuordnung']) === count($profilVor['zuordnung']) + 1, 'geänderter Faktor gilt als ausdrückliche Zuordnung');
Messwerte::profilSetzen($g1, $profilVor);
$zf = array_column(array_filter(Messwerte::empfangen(Geraete::eins($g1)), static fn($z) => $z['bedeutung'] === 'LA Dimension'), null, 'code')['29469-4'];
check($zf['ziel'] === '' && $zf['pruefen'] === 'la' && !$zf['genormt'], 'Zuordnungsseite wählt nichts vor, was sonst mit „mal 1“ gespeichert würde');
Speicher::pdo()->prepare('DELETE FROM messwerte WHERE studie = ?')->execute([$eo]);
Speicher::pdo()->prepare('DELETE FROM studien WHERE id = ?')->execute([$eo]);
$export = Messwerte::export(Geraete::eins($g1));
$ej = json_decode($export, true);
check($ej['format'] === Messwerte::FORMAT && count($ej['zuordnung']) === 1 && !str_contains($export, 'Mustermann') && !str_contains($export, '15.2'), 'Export ohne Patientendaten und Werte');
$r = Messwerte::import($g2, $export);
check($r['zeilen'] === 1 && count(Geraete::eins($g2)['profil']['zuordnung']) === 1, 'Profil an anderem Gerät eingelesen');
wirft(fn() => Messwerte::import($g2, '{"format":"anderes"}'), 'fremdes Format muss scheitern');
wirft(fn() => Messwerte::import($g2, 'kein json'), 'kaputte Datei muss scheitern');

// --- Befund speichern, von Hand geänderter Wert gewinnt ---
$b['werte']['leber_mcl'] = ['w' => '148', 'g' => false];
Studien::befundSpeichern($k, $id, $b, 'Dr. med. Erika Beispiel');
$s = Studien::eins($id);
check($s['status'] === 'befund' && !str_contains($s['befund'], 'Leber') && Studien::befund($k, $s)['werte']['leber_mcl']['w'] === '148', 'Befund verschlüsselt, Handwert bleibt');
for ($n = 1; $n <= 3; $n++) $bildAnlegen($id, $n, $n <= 2 ? 1 : 0);
check(count(Studien::bilder($id)) === 3, 'Bilder');
Studien::bildWahl((int)Studien::bilder($id)[2]['id'], true);
check((int)Studien::bilder($id)[2]['pdf'] === 1, 'Bild fürs PDF gewählt');
$pdf = Uebertragung::pdf($k, Studien::eins($id));
check(str_starts_with($pdf, '%PDF-1.') && str_contains($pdf, '%%EOF') && substr_count($pdf, '/Subtype /Image') === 3, 'PDF mit drei Bildern');
if (is_file('/usr/bin/pdftotext')) {
    file_put_contents("$dir/b.pdf", $pdf);
    $txt = (string)shell_exec('/usr/bin/pdftotext -layout ' . escapeshellarg("$dir/b.pdf") . ' - 2>/dev/null');
    check(str_contains($txt, 'Max Mustermann') && !str_contains($txt, 'Patientennummer') && !str_contains($txt, '4711') && str_contains($txt, 'Sonographie Abdomen') && str_contains($txt, '148 mm') && str_contains($txt, 'Praxis Dr. Beispiel'), 'PDF-Text: ' . substr($txt, 0, 300));
}

// --- Vergleich mit Voruntersuchungen ---
$alt = Studien::anlegen($pat, 'abdomen', $g1, 't2med', 'anna', '', time() - 200 * 86400);
$ba = Bausteine::normalbefund('abdomen');
$ba['organe'][$leber]['c'] = ['Steatose I°'];
Studien::befundSpeichern($k, $alt, $ba, 'anna', time() - 200 * 86400);
Speicher::pdo()->prepare("UPDATE studien SET status = 'uebertragen', uebertragen = ? WHERE id = ?")->execute([time() - 200 * 86400, $alt]);
$vor = Studien::vorher(Studien::eins($id));
check(count($vor) === 1 && (int)$vor[0]['id'] === $alt && Studien::vorher(Studien::eins($hand)) === [], 'Voruntersuchung desselben Patienten');
wirft(fn() => Studien::uebernehmen($k, $id, $hand, 'anna'), 'Befund eines anderen Patienten darf nicht übernommen werden');
Studien::uebernehmen($k, $id, $alt, 'anna');
check(Studien::befund($k, Studien::eins($id))['organe'][$leber]['c'] === ['Steatose I°'], 'Befund der Voruntersuchung übernommen');
Studien::befundSpeichern($k, $id, ['leistung' => ['art' => 'privat', 'seite' => 'li', 'text' => 'alt']] + Studien::befund($k, Studien::eins($id)), 'anna');
// Neue Untersuchung derselben Art: der Vorbefund ist vorbelegt (ohne Messwerte); andere Art oder anderer Patient: Normalbefund
$neu = Studien::anlegen($pat, 'abdomen', $g1, 't2med', 'anna');
$bn = Studien::befund($k, Studien::eins($neu));
check(isset($bn['vor']) && $bn['organe'][$leber]['c'] === ['Steatose I°'] && $bn['werte'] === [] && str_contains($bn['beurteilung'], 'Steatose'), 'Vorbefund vorbelegt: ' . json_encode($bn, JSON_UNESCAPED_UNICODE));
check(str_contains(Ansicht::befundKarte(Studien::eins($neu), Bausteine::vorlage('abdomen'), $bn, [], ''), 'id="so-vorbefund"'), 'Hinweis auf den Vorbefund');
$ow = Ansicht::befundKarte(Studien::eins($neu), Bausteine::vorlage('abdomen'), $bn, [], '');
check(preg_match('/class="so-organ auff" data-so-organwahl="' . $leber . '"/', $ow) === 1 && str_contains($ow, 'class="so-organ" data-so-organwahl="darm"') && str_contains($ow, 'so-spiegel')
    && !str_contains(Ansicht::befundKarte(['art' => 'echo'] + Studien::eins($neu), Bausteine::vorlage('echo'), Bausteine::normalbefund('echo') + $bn, [], ''), 'data-so-organwahl'), 'Organauswahl: Leber auffällig, Darm normal, ohne eigene Symbole keine Auswahl');
check(($bn['leistung']['art'] ?? '') === 'privat' && $bn['leistung']['seite'] === 'li' && $bn['leistung']['text'] === Bausteine::leistungText(Bausteine::vorlage('abdomen'), 'privat', 'li') && !empty($bn['leistung_vor'])
    && str_contains(Ansicht::befundKarte(Studien::eins($neu), Bausteine::vorlage('abdomen'), $bn, [], ''), 'id="so-leistung-vor"'), 'Leistung wie zuletzt vorbelegt und markiert: ' . json_encode($bn['leistung'] ?? null));
// Kasse oder Privat laut Verzeichnis der Basis: nur mit Patientennummer und passendem Geburtsdatum, eine gespeicherte Wahl bleibt
check(Studien::versichert(Studien::eins($neu)) === '' && $bn['leistung_verz'] === '', 'ohne Verzeichnis wie bisher');
PraxisherzPatienten::verzeichnis();                                  // Klasse der Basis laden (hier noch ohne Datei)
mkdir("$dir/verz");
$V = Praxisherz\Core\Verzeichnis::class;
$V::$ordner = "$dir/verz"; $V::$nurLesen = false; $V::zuruecksetzen();
$rid = $V::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'versicherung' => 'hzv'], 'patient', 'Test');
$vers = static function (string $w) use ($V, $dir, $rid): void {
    $V::$ordner = "$dir/verz"; $V::$nurLesen = false; $V::zuruecksetzen();
    $V::speichern($rid, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.04.1970', 'versicherung' => $w], 'patient', 'Test');
};
PraxisherzPatienten::$ordner = "$dir/verz";
$karte = static fn(array $s, array $b): string => Ansicht::befundKarte($s, Bausteine::vorlage($s['art']), $b, [], '');
$sn = Studien::eins($neu);
check(Studien::versichert($sn) === 'hzv', 'Versicherung aus dem Verzeichnis: ' . json_encode([$sn['nummer'], $sn['geburtsdatum'], $V::eintrag($rid)['versicherung']]));
$bv = Studien::befund($k, $sn); $kv = $karte($sn, $bv);
check($bv['leistung']['art'] === 'kasse' && $bv['leistung']['text'] === Bausteine::leistungText(Bausteine::vorlage('abdomen'), 'kasse', 'li') && empty($bv['leistung_vor']), 'HZV: Kasse mit denselben Ziffern, obwohl zuletzt Privat');
check(str_contains($kv, 'value="kasse" checked') && str_contains($kv, '<span class="tag ok" data-passt>laut Verzeichnis: Kasse (HZV)</span>') && !str_contains($kv, 'so-leistung-vor'), 'sichtbar „laut Verzeichnis“');
$vers('privat');
$bp = Studien::befund($k, $sn);
check($bp['leistung']['art'] === 'privat' && str_contains($karte($sn, $bp), 'laut Verzeichnis: Privat'), 'Privat ⇒ Privat');
$ven = Studien::eins(Studien::anlegen($pat, 'venen', $g1, 't2med', 'anna'));
check(str_contains($karte($ven, Studien::befund($k, $ven)), 'Seite bitte prüfen') && !str_contains($karte($sn, $bp), 'Seite bitte prüfen'), 'Ziffern mit Seite: Hinweis, weil niemand geklickt hat');
Studien::loeschen((int)$ven['id']);
$vers('gesetzlich');
check(Studien::befund($k, $sn)['leistung']['art'] === 'kasse', 'gesetzlich ⇒ Kasse');
// Andere Wahl gespeichert: bleibt, das Verzeichnis steht daneben
$gw = Studien::anlegen($pat, 'abdomen', $g1, 't2med', 'anna');
Studien::befundSpeichern($k, $gw, ['leistung' => ['art' => 'privat', 'seite' => 're', 'text' => 'eigene Ziffern']] + Studien::befund($k, Studien::eins($gw)), 'anna');
$bg = Studien::befund($k, Studien::eins($gw));
check($bg['leistung'] === ['art' => 'privat', 'seite' => 're', 'text' => 'eigene Ziffern'] && str_contains($karte(Studien::eins($gw), $bg), '<span class="tag warn" data-anders>Im Verzeichnis steht: Kasse</span>'), 'gespeicherte Wahl bleibt: ' . json_encode($bg['leistung']));
Studien::loeschen($gw);
// Nicht sicher derselbe Patient, ohne Nummer oder ohne Angabe: nie eine Vorwahl aus dem Verzeichnis und nie die eines anderen Patienten
check(Studien::versichert(['geburtsdatum' => '1971-04-01'] + $sn) === '' && Studien::versichert(['nummer' => ''] + $sn) === '' && Studien::versichert(['nummer' => '4712'] + $sn) === '' && Studien::versichert(['geburtsdatum' => ''] + $sn) === '', 'nur sicher zugeordnet');
$fremd = Studien::eins(Studien::anlegen(['pid' => '', 'nummer' => '5522', 'name' => 'Erika Beispiel', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburtsdatum' => '1960-03-02', 'geschlecht' => 'female'], 'abdomen', $g1, 'hand', 'anna'));
check(Studien::befund($k, $fremd)['leistung']['art'] === '' && !str_contains($karte($fremd, Studien::befund($k, $fremd)), 'so-leistung-verz'), 'anderer Patient ohne Angabe: keine Vorwahl');
Studien::loeschen((int)$fremd['id']);
$vers('');
check(Studien::befund($k, $sn)['leistung']['art'] === 'privat' && !empty(Studien::befund($k, $sn)['leistung_vor']), 'unbekannt ⇒ wie bisher vom letzten Mal desselben Patienten');
PraxisherzPatienten::$ordner = "$dir/keine";
$sd = Studien::anlegen($pat, 'schilddruese', $g1, 't2med', 'anna');
$bs = Studien::befund($k, Studien::eins($sd));
check(!isset($bs['vor']) && $bs['beurteilung'] === 'Unauffälliger sonographischer Befund der Schilddrüse.' && in_array('kein Knoten', $bs['organe']['o1']['c'], true), 'Schilddrüse beginnt mit dem Normalbefund');
check(!str_contains(Ansicht::befundKarte(Studien::eins($sd), Bausteine::vorlage('schilddruese'), $bs, [], ''), 'so-vorbefund') && isset(Messwerte::STANDARD['sd_vol']), 'ohne Vorbefund kein Hinweis');
check(!isset(Studien::befund($k, Studien::eins($hand))['vor']), 'anderer Patient: kein Vorbefund');
check($bs['schall'] === 'gut' && str_contains(Ansicht::befundKarte(Studien::eins($sd), Bausteine::vorlage('schilddruese'), ['schall' => 'eingeschraenkt'] + $bs, [], ''), 'name="schall" value="eingeschraenkt" checked'), 'Auswahl der Schallbedingungen in der Befundkarte');
$kh = Ansicht::befundKarte(Studien::eins($sd), Bausteine::vorlage('schilddruese'), ['indikation' => 'Knoten <b>'] + $bs, [], '');
check(str_contains($kh, 'data-ind="Hypothyreose"') && str_contains($kh, 'value="Knoten &lt;b&gt;"') && !isset($bn['indikation']) || ($bn['indikation'] ?? '') === '', 'Indikation in der Befundkarte, nicht aus dem Vorbefund');
$km = Ansicht::befundKarte(['geschlecht' => 'm'] + Studien::eins($neu), Bausteine::vorlage('abdomen', 'm'), $bn, [], '');
check(str_contains($km, '<b>Prostata</b>') && !str_contains($km, '<b>Uterus</b>'), 'Befundkarte eines Mannes mit Prostata, ohne Uterus');
$tv = Bausteine::vorlage('thorax');
$tn = Bausteine::normalbefund('thorax');
check(Bausteine::ARTEN['thorax'] === 'Thoraxsonographie' && $tv['titel'] === 'Thoraxsonographie' && count($tv['organe']) === 9 && $tv['werte'] === ['erguss_re', 'erguss_li', 'erguss_re_vol', 'erguss_li_vol'], 'Vorlage Thoraxsonographie: ' . json_encode($tv['werte']));
check(str_contains($tn['beurteilung'], 'Kein Pleuraerguss') && in_array('Lungengleiten vorhanden', $tn['organe']['o1']['c'], true) && in_array('kein Erguss', $tn['organe']['o2']['c'], true), 'Thorax beginnt mit dem Normalbefund');
$tb = $tn; $tb['organe']['o2']['c'] = ['Erguss, echofrei'];
$tdx = Bausteine::diagnosen('thorax', $tb);
check(count($tdx) === 1 && $tdx[0]['icd'] === 'J90' && $tdx[0]['rel'] === 'akut', 'Pleuraerguss als Diagnose: ' . json_encode($tdx, JSON_UNESCAPED_UNICODE));
check(Bausteine::procedereVorgabe('thorax')[0] === 'Kontrolle Thoraxsonographie in 3 Monaten' && Uebertragung::ORDNER_ART['thorax'] === 'Thorax' && isset(Bausteine::SYMBOLE['thorax']), 'Thorax: Procedere, Ordner, Symbol');
Studien::befundSpeichern($k, $neu, Bausteine::normalbefund('abdomen'), 'anna');
check(!isset(Studien::befund($k, Studien::eins($neu))['vor']) && Studien::befund($k, Studien::eins($neu))['organe'][$leber]['c'] !== ['Steatose I°'], 'gespeicherter Befund gilt, nicht mehr der Vorbefund');
check(!isset(Studien::befund($k, Studien::eins($alt))['vor']), 'abgeschlossene Untersuchungen werden nie vorbelegt');
Studien::loeschen($neu); Studien::loeschen($sd);

// --- Übertragung an T2med ---
check(str_contains(Uebertragung::hindernis($k, Studien::eins($hand)), 'nicht aus T2med'), 'ohne T2med kein Senden');
// Bilder als mehrseitige TIFF-Datei
$bild("$dir/t1.jpg"); $bild("$dir/t2.jpg", 200, 300);
$tiff = Tiff::ausDateien(["$dir/t1.jpg", "$dir/t2.jpg", "$dir/gibtesnicht.jpg"]);
check($tiff !== null && str_starts_with($tiff, "II*\0") && Tiff::ausDateien([]) === null, 'TIFF gebaut');
file_put_contents("$dir/t.tif", $tiff);
$py = shell_exec('python3 -c ' . escapeshellarg('import sys
from PIL import Image
i = Image.open(sys.argv[1]); n = i.n_frames; g = []
for s in range(n):
    i.seek(s); i.load(); g.append("%dx%d" % i.size)
print(n, *g)') . ' ' . escapeshellarg("$dir/t.tif") . ' 2>&1');
if (is_string($py) && !str_contains($py, 'No module named')) check(trim($py) === '2 320x240 200x300', 'TIFF hat zwei lesbare Seiten: ' . $py);
else echo "Hinweis: Pillow fehlt, TIFF nicht mit einem zweiten Programm gelesen\n";
$tr = Fhir::dokumentRessource('ctx-1', $tiff, 'Sonographie Bilder', time(), 'image/tiff');
check($tr['content'][0]['attachment']['contentType'] === 'image/tiff' && str_ends_with($tr['content'][0]['attachment']['title'], '.tif'), 'TIFF als Anhang');
// Bilder als eigenes PDF: eine Seite je lesbarem Bild
$bp = Pdf::bilderSeiten([['pfad' => "$dir/t1.jpg", 'titel' => 'Bild 1'], ['pfad' => "$dir/gibtesnicht.jpg", 'titel' => 'Bild 2'], ['pfad' => "$dir/t2.jpg", 'titel' => 'Bild 3']], 'Abdomen Bilder', 'Max Mustermann');
check(is_string($bp) && str_starts_with($bp, '%PDF-') && substr_count($bp, '/Type /Page ') === 2 && str_contains($bp, '/Count 2') && Pdf::bilderSeiten([], 'x', 'y') === null, 'Bilder-PDF mit zwei Seiten');
check(Uebertragung::bilderArt() === '', 'Vorgabe: Bilder nur im Befund-PDF');
Speicher::setzen('akte_bilder', 'tiff');
check(Uebertragung::bilderArt() === 'tiff', 'Bilder zusätzlich als TIFF');
$fhir->fehlerEintrag = 'T2med nicht erreichbar';
check(str_contains(wirft(fn() => Uebertragung::abschliessen($k, $fhir, $id, 'Dr. med. Erika Beispiel', true), 'Fehler beim Eintrag'), 'nicht erreichbar'), 'Fehlermeldung');
$s = Studien::eins($id);
check($s['status'] === 'befund' && (int)$s['dok_ok'] === 1 && $s['fehler'] !== '' && count($fhir->dokumente) === 1, 'Dokument da, Untersuchung bleibt offen');
$fhir->fehlerEintrag = '';
Uebertragung::abschliessen($k, $fhir, $id, 'Dr. med. Erika Beispiel', true);
$s = Studien::eins($id);
check($s['status'] === 'uebertragen' && count($fhir->dokumente) === 1 && count($fhir->eintraege) === 1, 'Dokument nie doppelt');
check(count($fhir->bilder) === 1 && (int)$s['tiff_ok'] === 1 && str_starts_with($fhir->bilder[0][1], "II*\0") && str_contains($fhir->bilder[0][2], 'Bilder'), 'Bilder-TIFF einmal übertragen');
Speicher::setzen('akte_bilder', '');
check($fhir->dokumente[0][1] === 'geheim-token' && str_starts_with($fhir->dokumente[0][2], '%PDF') && $fhir->eintraege[0][1] === 's' && str_contains($fhir->eintraege[0][2], 'Steatose I°'), 'Inhalt der Übertragung');
check(Uebertragung::pdfDatei($id) !== null, 'PDF gemerkt');
wirft(fn() => Studien::befundSpeichern($k, $id, $b, 'anna'), 'übertragener Befund ist nicht änderbar');
Uebertragung::abschliessen($k, $fhir, $hand, 'anna', false);
check(Studien::eins($hand)['status'] === 'uebertragen' && count($fhir->dokumente) === 1, 'Abschließen ohne T2med');
// Abbruch an jeder Stelle: danach steht jeder Teil genau einmal in T2med, gefragt wird nur bei offenem Ausgang (Entscheidung 25.12.2026)
$ab = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']) extends Fhir {
    public array $akte = []; public int $n = 0; public int $bei = 0;
    private function tun(string $was): void { if (++$this->n === $this->bei) throw new Error('Abbruch'); $this->akte[] = $was; if (++$this->n === $this->bei) throw new Error('Abbruch'); }
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void { $this->tun('Befund-PDF'); }
    public function bilderAblegen(string $kontext, string $token, string $tiff, string $titel, int $zeit): void { $this->tun('Bilder als eigenes Dokument'); }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $diagnosen = [], string $procedere = '', array $weitere = []): void { $this->tun('Akteneintrag'); }
};
Speicher::setzen('akte_bilder', 'tiff');
foreach (range(1, 6) as $bei) foreach ([false, true] as $hart) {
    $x = Studien::anlegen(['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711'], 'abdomen', 0, 'hand', 'anna');
    $bildAnlegen($x, 1, 1);
    Speicher::pdo()->prepare('UPDATE studien SET kontext = ?, pid = ? WHERE id = ?')->execute(['ctx-1', 'p-4711', $x]);
    Studien::befundSpeichern($k, $x, ['procedere' => 'Kontrolle in 6 Monaten'] + Studien::befund($k, Studien::eins($x)), 'anna');
    $ab->akte = []; $ab->n = 0; $ab->bei = $bei;
    check(str_contains(wirft(fn() => Uebertragung::abschliessen($k, $ab, $x, 'anna', true), 'Abbruch'), 'nicht sicher'), "Abbruch $bei: Meldung");
    $s = Studien::eins($x); $t = null;
    if ($hart) {      // Vorgang ganz weg: nur „wird geschrieben“ steht da, die Frage kommt nach fünf Minuten
        Speicher::pdo()->prepare("UPDATE studien SET marke = ?, fehler = '' WHERE id = ?")->execute([str_replace('"unklar"', '"laeuft"', $s['marke']), $x]);
        check(str_contains(wirft(fn() => Uebertragung::abschliessen($k, $ab, $x, 'anna', true), 'läuft noch'), 'einen Augenblick') && !Uebertragung::marke(Studien::eins($x))->unklar(time()), 'solange es noch laufen könnte, nichts');
        $t = time() + 301;
    }
    $da = $ab->akte; $m = Uebertragung::marke(Studien::eins($x)); $offen = $m->unklar($t);
    check(count($offen) === 1 && wirft(fn() => Uebertragung::abschliessen($k, $ab, $x, 'anna', true, ['pdf', 'eintrag'], $t), 'Knopf') !== '' && $ab->akte === $da, "Abbruch $bei: der Knopf schreibt nicht über die Frage hinweg");
    $html = Ansicht::befundKarte(['marke' => str_replace('"laeuft"', '"unklar"', $m->text())] + Studien::eins($x), Bausteine::vorlage('abdomen'), Studien::befund($k, Studien::eins($x)), [], '');
    check(str_contains($html, 'Steht der Eintrag in T2med?') && str_contains($html, '>Nein, erneut schreiben<') && !str_contains($html, 'data-so-senden'), 'Frage statt „In die Akte“');
    $kn = Uebertragung::marke(Studien::eins($x))->kennung();
    wirft(fn() => Uebertragung::nachgesehen($k, $ab, $x, 'anna', true, 'veraltet', $t), 'Antwort zu einem anderen Stand');
    Uebertragung::nachgesehen($k, $ab, $x, 'anna', in_array($offen[0], $ab->akte, true), $kn, $t);
    $s = Studien::eins($x);
    check($ab->akte === ['Befund-PDF', 'Bilder als eigenes Dokument', 'Akteneintrag'] && $s['status'] === 'uebertragen' && $s['marke'] === '', "Abbruch $bei: " . json_encode($ab->akte, JSON_UNESCAPED_UNICODE) . $s['status']);
    check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM gesendet WHERE studie = $x AND art = 'proc'")->fetchColumn() === 1, 'Procedere einmal gemerkt');
    Speicher::pdo()->exec("DELETE FROM gesendet WHERE studie = $x"); Speicher::pdo()->exec("DELETE FROM bilder WHERE studie = $x"); Speicher::pdo()->exec("DELETE FROM studien WHERE id = $x");
}
Speicher::setzen('akte_bilder', '');
// ohne Aufruf aus der Akte: nur mit Zugang der Basis; Kontext über die Suche (Patientennummer geprüft)
$ga = Studien::anlegen(['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711'], 'abdomen', 0, 'hand', 'anna');
$bildAnlegen($ga, 1, 1);
$gs = Studien::eins($ga);
check(str_contains(Uebertragung::hindernis($k, $gs), 'nicht aus T2med gestartet') && Uebertragung::ohneAkte($k, $gs) === null, 'ohne Zugang der Basis: Aufruf aus der Akte nötig');
file_put_contents("$dir/verbindungen/sono.json", json_encode(json_decode((string)file_get_contents("$dir/verbindungen/sono.json"), true) + ['t2med_geraet' => ['datei' => "$dir/zugang/sono.json", 'lanr' => '123456789']]));
@mkdir("$dir/zugang");
file_put_contents("$dir/zugang/sono.json", json_encode(['token' => 'zugang-ga', 'bis' => time() + 600, 'base_url' => 'https://t2med.example.org/aps/fhir/api/r4']));
check(Uebertragung::hindernis($k, $gs) === '' && Uebertragung::ohneAkte($k, ['nummer' => ''] + $gs) === null, 'mit Anmeldung übertragbar, ohne Patientennummer nie');
$vorher = count($fhir->dokumente);
Uebertragung::abschliessen($k, $fhir, $ga, 'Dr. med. Erika Beispiel', true);
$gs = Studien::eins($ga);
check($gs['status'] === 'uebertragen' && $gs['kontext'] === 'ctx-ga-1' && $fhir->ohneAkte === [['zugang-ga', '4711', 'Mustermann', '1970-04-01']]
    && count($fhir->dokumente) === $vorher + 1 && $fhir->dokumente[$vorher][0] === 'ctx-ga-1' && $fhir->dokumente[$vorher][1] === 'zugang-ga', 'Befund ohne Aufruf aus der Akte übertragen: ' . json_encode([$gs['status'], $gs['kontext'], $gs['fehler'], $fhir->ohneAkte]));
check(Start::token($k, 'ctx-ga-1') === null && Start::patient('ctx-ga-1')['nummer'] === '4711', 'Kontext gemerkt, kein Token gespeichert');
$fremd = Studien::anlegen(['vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-01-01', 'nummer' => '5'], 'abdomen', 0, 'hand', 'anna');
Speicher::pdo()->prepare('UPDATE studien SET kontext = ? WHERE id = ?')->execute(['ctx-ga-1', $fremd]);
check(str_contains(Uebertragung::hindernis($k, Studien::eins($fremd)), 'anderen Patienten'), 'fremder Kontext bleibt gesperrt, auch mit Anmeldung');
Studien::loeschen($fremd);
Speicher::pdo()->exec('DELETE FROM bilder WHERE studie = ' . (int)$ga); Speicher::pdo()->exec('DELETE FROM studien WHERE id = ' . (int)$ga);
unlink("$dir/zugang/sono.json");
// Ersatzweg GDT (Kette der Basis): Aufruf über FHIR abgelaufen, Patientennummer aus dem Aufruf; kodierte Diagnosen kann GDT nicht
$vorVerb = (string)file_get_contents("$dir/verbindungen/sono.json");
@mkdir("$dir/gdt-erg", 0770);
file_put_contents("$dir/verbindungen/sono.json", json_encode(['t2med_zugang' => ['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false, 'ordner' => "$dir/gdt-erg"]] + array_diff_key(json_decode($vorVerb, true), ['t2med_geraet' => 1])));
$gw = Studien::anlegen(['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'pid' => 'p-1'], 'abdomen', 0, 't2med', 'anna', 'ctx-alt');
$bildAnlegen($gw, 1, 1);
check(Uebertragung::hindernis($k, Studien::eins($gw)) === '' && str_contains(Uebertragung::hindernis($k, ['nummer' => ''] + Studien::eins($gw)), 'Ohne Patientennummer'), 'abgelaufen: mit GDT und Patientennummer übertragbar');
$vorher = count($fhir->dokumente);
$dxB = Bausteine::normalbefund('abdomen');
foreach (Bausteine::vorlage('abdomen')['organe'] as $o) foreach ($o['bausteine'] as $bs) if (($bs['d']['rel'] ?? '') === 'dauerhaft' && Uebertragung::dauerSeit(['nummer' => '4711'], $bs['d']['icd']) === 0) { $dxB['organe'][$o['id']]['c'] = [$bs['t']]; break 2; }
Studien::befundSpeichern($k, $gw, $dxB, 'anna');
check(str_contains(wirft(fn() => Uebertragung::abschliessen($k, $fhir, $gw, 'Dr. med. Erika Beispiel', true), 'PC unbekannt'), 'Diesen PC erkennen') && !glob("$dir/gdt-erg/gdt-*.json"), 'PC unbekannt: keine GDT-Datei an irgendeinen Agent');
$kPc = new PraxisherzModul('sono', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => str_repeat('ab', 8), 'name' => 'Sono', 'online' => true]))], "$dir/verbindungen", "$dir/schluessel");
Uebertragung::abschliessen($kPc, $fhir, $gw, 'Dr. med. Erika Beispiel', true);
$gs = Studien::eins($gw);
$gj = json_decode((string)file_get_contents(glob("$dir/gdt-erg/gdt-*.json")[0] ?? '/dev/null'), true);
check($gs['status'] === 'uebertragen' && count($fhir->dokumente) === $vorher && str_contains($gs['akte_weg'], 'per GDT, weil der Zugang aus T2med abgelaufen war') && $gj['patient']['nummer'] === '4711' && $gj['pdf'] !== '' && $gj['text'] !== '', 'per GDT: ' . $gs['akte_weg']);
check(str_contains(\PraxisherzSono\Ansicht::fertig($gs, Bausteine::text($gs['art'], Studien::befund($k, $gs)), true), 'per GDT, weil'), 'Anzeige an der Untersuchung');
// Dauerdiagnose ging per GDT nur als Text: Die nächste Ablage über FHIR schreibt sie kodiert, danach nicht noch einmal
$dxO = Uebertragung::offen($gs, Studien::befund($k, $gs))['diagnosen'];
check(count($dxO) === 1 && $dxO[0]['rel'] === 'dauerhaft' && str_contains($gs['akte_weg'], 'kodierte Diagnosen') && str_contains($gj['text'], $dxO[0]['icd']) && Uebertragung::dauerSeit($gs, $dxO[0]['icd']) === 0, 'per GDT nicht als kodiert gemerkt: ' . json_encode($dxO));
// Zweite Untersuchung über FHIR, die zusätzlichen Bilder lehnt T2med ab (413): Eintrag mit kodierter Diagnose geht trotzdem über FHIR
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['ctx-w2', json_encode(['pid' => 'p-1', 'nummer' => '4711', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01']), $k->verschluesseln('tok-w2', 't2med'), time() + 3600]);
$gw2 = Studien::anlegen(['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '4711', 'pid' => 'p-1'], 'abdomen', 0, 't2med', 'anna', 'ctx-w2');
$bildAnlegen($gw2, 1, 1);
Studien::befundSpeichern($k, $gw2, $dxB, 'anna');
Speicher::setzen('akte_bilder', 'tiff');
$f413 = new class(['base_url' => 'https://t2med.example.org/fhir', 'api_key' => 'x']) extends Fhir {
    public array $dx = [];
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {}
    public function bilderAblegen(string $kontext, string $token, string $tiff, string $titel, int $zeit): void { throw new RuntimeException('Das PDF ist für T2med zu groß.', 413); }
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $diagnosen = [], string $procedere = '', array $weitere = []): void { $this->dx[] = $diagnosen; }
};
Uebertragung::abschliessen($k, $f413, $gw2, 'Dr. med. Erika Beispiel', true);
Speicher::setzen('akte_bilder', '');
$g2 = Studien::eins($gw2);
check($g2['status'] === 'uebertragen' && count($f413->dx) === 1 && ($f413->dx[0][0]['icd'] ?? '') === $dxO[0]['icd'] && str_contains($g2['akte_weg'], 'Bilder als eigenes Dokument') && count(glob("$dir/gdt-erg/gdt-*.json")) === 1
    && Uebertragung::dauerSeit($g2, $dxO[0]['icd']) > 0, 'FHIR holt die Dauerdiagnose nach, Bilder nur als Hinweis: ' . json_encode([$f413->dx, $g2['akte_weg']]));
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'ctx-w2'");
foreach ([$gw, $gw2] as $x) { Speicher::pdo()->exec('DELETE FROM bilder WHERE studie = ' . (int)$x); Speicher::pdo()->exec('DELETE FROM studien WHERE id = ' . (int)$x); Speicher::pdo()->exec('DELETE FROM gesendet WHERE studie = ' . (int)$x); }
file_put_contents("$dir/verbindungen/sono.json", $vorVerb);
$dr = Fhir::dokumentRessource('ctx-1', '%PDF-x', 'Sonographie', time());
check($dr['resourceType'] === 'DocumentReference' && $dr['content'][0]['attachment']['contentType'] === 'application/pdf' && $dr['content'][0]['attachment']['data'] === base64_encode('%PDF-x'), 'DocumentReference');
check(wirft(fn() => Start::anlegen($k, ['context_id' => 'ctx-1', 'oauth_token' => 'x', 'fhir_base_url' => 'https://t2med.example.org/aps/fhir/api/r4'], $fhir, 'böse host'), 'Servername') !== '', 'Servername geprüft');

// --- Netzwerkordner: Ordner nach Patientennummer ---
check(Uebertragung::ablage($k) === 0, 'ohne gewähltes Ziel wird nichts abgelegt');
Speicher::setzen('ablage_ziel', 'nas');
$n = Uebertragung::ablage($k);
check($n === 5, "3 Bilder + 2 PDF abgelegt, war $n");
$metas = array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/ablage/*.json"));
$ordner = array_unique(array_column($metas, 'ordner'));
sort($ordner);
check(count($ordner) === 2 && preg_match('~^Sono/4711/\d{4}-\d{2}-\d{2}_Abdomen_PH00000001$~', $ordner[0]) === 1 && str_starts_with($ordner[1], 'Sono/ohne-Nummer/'), 'Ordner: ' . json_encode($ordner));
$namen = array_column($metas, 'name');
check(in_array('Bild-001.jpg', $namen, true) && in_array('Befund.pdf', $namen, true), 'Dateinamen');
check(Uebertragung::ablage($k) === 0, 'nichts doppelt');

// --- Auslagern: Bilder liegen nur noch im Netzwerkordner und kommen über den Lesezugriff der Basis zurück ---
$fb = Studien::bilder($id);
$ort = json_decode((string)$fb[0]['nas'], true);
check($ort['z'] === 'nas' && preg_match('~^Sono/4711/\d{4}-\d{2}-\d{2}_Abdomen_PH00000001$~', $ort['o']) === 1 && $ort['n'] === 'Bild-001.jpg', 'Ort im Netzwerkordner gemerkt: ' . $fb[0]['nas']);
check(Uebertragung::ausgelagert($id) === ['fern' => 0, 'unterwegs' => 0] && Ansicht::fernHinweis(Studien::eins($id), $fb, '/sono/?id=' . $id) === '', 'nichts ausgelagert: kein Hinweis');
$gross = (string)Studien::datei($fb[0]);
$inhalt = (string)file_get_contents($gross);
unlink($gross);                                                     // so hinterlässt es der Dienst nach der eingestellten Zeit
Speicher::pdo()->exec('UPDATE bilder SET ausgelagert = ' . time() . ' WHERE id = ' . (int)$fb[0]['id']);
check(Studien::datei(Studien::bild((int)$fb[0]['id'])) === null && Studien::datei($fb[0], 'klein') !== null, 'große Datei fort, Vorschau bleibt');
$hin = Ansicht::fernHinweis(Studien::eins($id), Studien::bilder($id), '/sono/?id=' . $id);
check(str_contains($hin, 'Ein Bild liegt nur noch im Netzwerkordner') && str_contains($hin, 'value="holen"'), 'Hinweis mit Knopf');
check(wirft(fn() => Uebertragung::holenStarten($k, $id), 'Basis aktualisieren') !== '', 'ohne Lesezugriff der Basis: klare Meldung');
foreach (['holen', 'geholt'] as $o) mkdir("$dir/ablage/$o", 0770);
file_put_contents("$dir/verbindungen/sono.json", json_encode(['t2med' => json_decode((string)file_get_contents("$dir/verbindungen/sono.json"), true)['t2med'] ?? null,
    'ablage' => ['ausgang' => "$dir/ablage", 'holen' => "$dir/ablage/holen", 'geholt' => "$dir/ablage/geholt", 'ziele' => [['id' => 'nas', 'name' => 'Praxis-NAS']]]]));
check(Uebertragung::holenStarten($k, $id) === 1 && Uebertragung::holenStarten($k, $id) === 0, 'eine Anfrage, nicht doppelt');
$anfragen = glob("$dir/ablage/holen/*.json");
$anfrage = json_decode((string)file_get_contents($anfragen[0]), true);
check(count($anfragen) === 1 && $anfrage === ['ziel' => 'nas', 'ordner' => $ort['o'], 'name' => 'Bild-001.jpg'], 'Anfrage an die Basis: ' . json_encode($anfrage));
check(str_contains(Ansicht::fernHinweis(Studien::eins($id), Studien::bilder($id), '/'), 'data-so-holen="' . $id . '"'), 'Wartezeile, solange geholt wird');
check(Uebertragung::holenEinsammeln($k, $id) === ['offen' => 1, 'geholt' => 0, 'fehler' => ''], 'noch unterwegs');
$job = basename($anfragen[0], '.json');
file_put_contents("$dir/ablage/geholt/$job.daten", 'kein Bild');       // die Basis antwortet – mit etwas Falschem
file_put_contents("$dir/ablage/geholt/$job.json", '{"ok":true}');
unlink($anfragen[0]);
$e = Uebertragung::holenEinsammeln($k, $id);
check($e['geholt'] === 0 && $e['fehler'] !== '' && Studien::datei(Studien::bild((int)$fb[0]['id'])) === null && !is_file("$dir/ablage/geholt/$job.daten"), 'falscher Inhalt wird nicht übernommen');
Uebertragung::holenStarten($k, $id);
$job = basename(glob("$dir/ablage/holen/*.json")[0], '.json');
file_put_contents("$dir/ablage/geholt/$job.json", '{"ok":false,"meldung":"Datei nicht gefunden."}');
check(Uebertragung::holenEinsammeln($k, $id)['fehler'] === 'Datei nicht gefunden.' && Uebertragung::ausgelagert($id) === ['fern' => 1, 'unterwegs' => 0], 'Fehler der Basis kommt an');
Uebertragung::holenStarten($k, $id, time() - Uebertragung::HOLEN_FRIST - 5);
check(str_contains(Uebertragung::holenEinsammeln($k, $id)['fehler'], 'nicht geantwortet') && !glob("$dir/ablage/holen/*.json"), 'keine Antwort: Anfrage endet nach der Frist');
Uebertragung::holenStarten($k, $id);
$job = basename(glob("$dir/ablage/holen/*.json")[0], '.json');
file_put_contents("$dir/ablage/geholt/$job.daten", $inhalt);
file_put_contents("$dir/ablage/geholt/$job.json", '{"ok":true}');
$e = Uebertragung::holenEinsammeln($k, $id);
$zb = Studien::bild((int)$fb[0]['id']);
check($e === ['offen' => 0, 'geholt' => 1, 'fehler' => ''] && file_get_contents((string)Studien::datei($zb)) === $inhalt && (int)$zb['ausgelagert'] === 0 && (int)$zb['geholt'] > 0 && $zb['hol_job'] === '', 'Bild ist zurück: ' . json_encode($e));
check(!glob("$dir/ablage/geholt/*") && Uebertragung::ausgelagert($id)['fern'] === 0, 'aufgeräumt');
Uebertragung::oeffnen($id);
check(Studien::eins($id)['status'] === 'befund', 'wieder geöffnet');
// Erneut senden mit Bildern als eigenem PDF (dokumentierter Weg): Befund-PDF und Bilder-PDF, kein TIFF
Speicher::setzen('akte_bilder', 'pdf');
[$vorDok, $vorTiff] = [count($fhir->dokumente), count($fhir->bilder)];
Uebertragung::abschliessen($k, $fhir, $id, 'Dr. med. Erika Beispiel', true);
$letztes = end($fhir->dokumente);
check(count($fhir->dokumente) === $vorDok + 2 && count($fhir->bilder) === $vorTiff && str_starts_with($letztes[2], '%PDF-') && str_contains($letztes[3], 'Bilder')
    && (int)Studien::eins($id)['tiff_ok'] === 1, 'Bilder als eigenes PDF übertragen');
Speicher::setzen('akte_bilder', '');
Uebertragung::ablage($k);                                           // neues Befund-PDF in den Netzwerkordner, damit spätere Zählungen stimmen

// --- Symbole je Untersuchungsart, Diagnosen an allen mitgelieferten Vorlagen, Beispiel-Befund ---
require_once dirname(__DIR__, 3) . '/core/php/Symbole.php';
foreach (Bausteine::ARTEN as $art => $name) {
    check(isset(Bausteine::SYMBOLE[$art]) && isset(\Praxisherz\Core\Symbole::ALLE[Bausteine::SYMBOLE[$art]]), "Symbol für $name");
    if ($art === 'frei') continue;
    $zahl = ['akut' => 0, 'dauerhaft' => 0];
    foreach (Bausteine::vorlage($art)['organe'] as $o) foreach ($o['bausteine'] as $b) {
        if (!isset($b['d'])) continue;
        check($b['a'] && !$b['n'], "$name: Diagnose nur an auffälligen Bausteinen ({$b['t']})");
        check(preg_match('/^[A-Z]\d{2}(\.\d{1,2})?$/', $b['d']['icd']) === 1 && $b['d']['text'] !== '', "$name: ICD-Code {$b['d']['icd']}");
        $zahl[$b['d']['rel']]++;
    }
    check($zahl['akut'] + $zahl['dauerhaft'] >= 5, "$name: Diagnosen hinterlegt: " . json_encode($zahl));
}
foreach (array_keys(Pdf::LAYOUTS) as $l) {
    $bsp = Uebertragung::beispielPdf($k, $l);
    check(str_starts_with($bsp, '%PDF-') && strlen($bsp) > 3000 && !str_contains($bsp, '4711'), "Beispiel-Befund $l");
    if (is_file('/usr/bin/pdftotext')) {   // derselbe erfundene Patient wie in den übrigen Beispielen
        file_put_contents("$dir/bsp.pdf", $bsp);
        $txt = (string)shell_exec('/usr/bin/pdftotext -layout ' . escapeshellarg("$dir/bsp.pdf") . ' - 2>/dev/null');
        check(str_contains($txt, '01.04.1970') && !str_contains($txt, '1961'), "Beispiel-Befund $l: Geburtsdatum");
    }
}
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM studien WHERE nr = 'S-BEISPIEL'")->fetchColumn() === 0, 'das Beispiel legt keine Untersuchung an');

// --- Hinweise: nur Zahlen ---
$h = Studien::hinweise($k);
check(!str_contains(json_encode($h), 'Mustermann'), 'Hinweise ohne Namen');

// --- Übernahme alter Bilderordner ---
check(Import::ziel('Alt/4711_Mustermann_Max/2024-03-05/bild1.jpg', 2) === ['nummer' => '4711', 'name' => 'Mustermann Max', 'datum' => '2024-03-05', 'ordner' => '4711_Mustermann_Max'], 'Ziel aus dem Pfad: ' . json_encode(Import::ziel('Alt/4711_Mustermann_Max/2024-03-05/bild1.jpg', 2)));
check(Import::ziel('Alt/Mustermann/bild.jpg', 2) === null, 'ohne Nummer');
check(Import::ziel('000815/US_20231224_1.jpg', 1)['datum'] === '2023-12-24' && Import::ziel('000815/x.jpg', 1)['nummer'] === '815', 'Datum im Dateinamen, führende Nullen');
check(Import::datumIn('05.03.2024') === '2024-03-05' && Import::datumIn('31.02.2024') === null, 'Datum lesen');
$v = Import::vorschau([['Alt/4711_Max/a.jpg', 1700000000000], ['Alt/4711_Max/b.jpg', 1700000000000], ['Alt/ohne/c.jpg', 0], ['Alt/12/x.exe', 0], ['Alt/12/p.gdt', 0]], 2);
check($v['ordner'] === 1 && $v['ohne'] === 1 && $v['fremd'] === 1 && $v['zeilen'][0]['dateien'] === 2, 'Vorschau: ' . json_encode($v));
$gdt = Import::gdt("01380006310\r\n0143000002233\r\n0193101Musterfrau\r\n0143102Erika\r\n017310312081958\r\n01031102\r\n");
check($gdt === ['nummer' => '2233', 'name' => 'Erika Musterfrau', 'vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1958-08-12', 'geschlecht' => 'w'], 'GDT: ' . json_encode($gdt));
$g = "0143000002233\r\n0193101Musterfrau\r\n0143102Erika\r\n017310312081958\r\n";
check(Import::teil('Alt/2233/p.gdt', $g, 0, strlen($g), 0, 2)['stand'] === 'patient', 'GDT merkt den Patienten');
$bild("$dir/alt.jpg");
$roh = (string)file_get_contents("$dir/alt.jpg");
$halb = intdiv(strlen($roh), 2);
check(Import::teil('Alt/2233/2024-03-05/bild1.jpg', substr($roh, 0, $halb), 0, strlen($roh), 0, 2)['stand'] === 'weiter', 'erster Teil');
check(Import::teil('Alt/2233/2024-03-05/bild1.jpg', substr($roh, $halb), $halb, strlen($roh), 0, 2)['stand'] === 'bild', 'zweiter Teil ordnet ein');
check(Import::teil('Alt/2233/2024-03-05/kopie.jpg', $roh, 0, strlen($roh), 0, 2)['stand'] === 'doppelt', 'gleiches Bild nicht doppelt');
$i2 = imagecreatetruecolor(50, 40); ob_start(); imagepng($i2); $png = (string)ob_get_clean();
check(Import::teil('Alt/2233/2024-03-05/bild2.png', $png, 0, strlen($png), 0, 2)['stand'] === 'bild', 'PNG wird JPEG');
check(Import::teil('Alt/2233/2024-03-06/bild3.jpg', 'kein Bild', 0, 9, 0, 2)['stand'] === 'fehler', 'kaputtes Bild');
check(Import::teil('Alt/ohne/bild.jpg', $roh . 'x', 0, strlen($roh) + 1, 0, 2)['stand'] === 'ohne', 'ohne Patientennummer');
check(Import::teil('Alt/2233/x.exe', 'MZ', 0, 2, 0, 2)['stand'] === 'fehler', 'fremde Endung');
wirft(fn() => Import::teil('Alt/2233/2024-03-05/spaet.jpg', 'abc', 5, 10, 0, 2), 'Teile außer der Reihe');
$dcm = str_repeat("\0", 128) . 'DICM' . 'rest';
check(Import::teil('Alt/2233/2024-03-05/us.dcm', $dcm, 0, strlen($dcm), 0, 2)['stand'] === 'dicom' && count(glob("$dir/daten/import/2233_*.dcm")) === 1, 'DICOM wartet auf den Dienst');
$imp = Speicher::pdo()->query("SELECT * FROM studien WHERE quelle = 'import'")->fetchAll();
check(count($imp) === 1 && $imp[0]['name'] === 'Erika Musterfrau' && $imp[0]['geburtsdatum'] === '1958-08-12' && $imp[0]['status'] === 'uebertragen' && date('Y-m-d', (int)$imp[0]['bilder_zeit']) === '2024-03-05', 'übernommene Untersuchung: ' . json_encode($imp));
$ib = Studien::bilder((int)$imp[0]['id']);
check(count($ib) === 2 && Studien::datei($ib[1]) !== null && str_starts_with((string)file_get_contents((string)Studien::datei($ib[1])), "\xFF\xD8") && (int)$ib[0]['abgelegt'] > 0, 'übernommene Bilder als JPEG, nicht erneut ablegen');
check(Import::stand() === ['studien' => 1, 'bilder' => 2, 'wartend' => 1], 'Stand der Übernahme');
// Dateiname „<Patientennummer>_<JJJJMMTT>-<HHMMSS>_<laufende Nummer>“ (Ordner <Nummer>/<JJJJMMTT>)
$zn = Import::ziel('35/20261015/35_20261015-172937_1.jpg', 1);
check($zn === ['nummer' => '35', 'name' => '', 'datum' => '2026-10-15', 'ordner' => '35', 'uhrzeit' => '17:29:37', 'lfd' => 1], 'Ziel aus dem Dateinamen: ' . json_encode($zn));
check(Import::ziel('irgendwo/tief/35_20261015-172937_12.JPG', 3)['nummer'] === '35' && Import::ziel('irgendwo/tief/35_20261015-172937_12.JPG', 3)['lfd'] === 12, 'Dateiname gilt unabhängig von der Ordnerebene');
check(!isset(Import::ziel('35/20261015/35_20261341-172937_1.jpg', 1)['lfd']) && !isset(Import::ziel('35/20261015/35_20261015-252937_1.jpg', 1)['lfd']), 'unmögliches Datum oder Uhrzeit: nicht aus dem Namen');
$bild("$dir/n3.jpg", 300, 200); $bild("$dir/n1.jpg", 280, 200);
$b3 = (string)file_get_contents("$dir/n3.jpg"); $b1 = (string)file_get_contents("$dir/n1.jpg");
check(Import::teil('35/20261015/35_20261015-173012_3.jpg', $b3, 0, strlen($b3), 0, 1)['stand'] === 'bild' && Import::teil('35/20261015/35_20261015-172937_1.jpg', $b1, 0, strlen($b1), 0, 1)['stand'] === 'bild', 'Bilder mit Dateinamen übernommen');
$is = Speicher::pdo()->query("SELECT * FROM studien WHERE nummer = '35'")->fetchAll();
$ib = Speicher::pdo()->query('SELECT nr, zeit FROM bilder WHERE studie = ' . (int)($is[0]['id'] ?? 0) . ' ORDER BY nr')->fetchAll();
check(count($is) === 1 && array_column($ib, 'nr') == [1, 3], 'laufende Nummer aus dem Dateinamen bleibt: ' . json_encode($ib));
check(date('Y-m-d H:i:s', (int)$ib[0]['zeit']) === '2026-10-15 17:29:37' && date('H:i', (int)$is[0]['erstellt']) === '17:30', 'Uhrzeit aus dem Dateinamen: ' . json_encode([$ib, $is[0]['erstellt']]));
check(Uebertragung::ablage($k) === 0, 'Übernommenes geht nicht in den Netzwerkordner');
// Name und Geburtsdatum kommen aus einem Aufruf aus T2med (gleiche Patientennummer, führende Nullen zählen nicht)
$i35 = Studien::eins((int)$is[0]['id']);
check($i35['vorname'] === '' && $i35['nachname'] === '' && str_contains(Ansicht::fertig($i35, [], true), 'aus T2med in Sono geöffnet') && !str_contains(Ansicht::fertig($i35, [], true), 'befund-uebernahme'), 'ohne Namen: Hinweis statt Knopf');
wirft(fn() => Studien::ausUebernahme((int)$i35['id'], 'abdomen', 'anna'), 'ohne Name und Geburtsdatum kein neuer Befund');
$p35 = ['nummer' => '0035', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'm', 'pid' => 'pat-35'];
$hand = Studien::anlegen(['name' => 'Falsch Name', 'geburtsdatum' => '1999-01-01', 'nummer' => '35'], 'abdomen', 0, 'hand', 'anna');
check(Studien::eins((int)$is[0]['id'])['nachname'] === '', 'von Hand angelegte Untersuchung ergänzt Übernahmen nicht');
Studien::loeschen($hand);
check(Import::ausT2med($p35) === 1, 'übernommene Untersuchung ergänzt');
$i35 = Studien::eins((int)$i35['id']);
check([$i35['name'], $i35['vorname'], $i35['nachname'], $i35['geburtsdatum'], $i35['geschlecht'], $i35['pid']] === ['Max Mustermann', 'Max', 'Mustermann', '1970-04-01', 'm', 'pat-35'], 'Name, Geburtsdatum, Geschlecht aus T2med: ' . json_encode($i35));
check(Import::ausT2med($p35) === 0 && Import::ausT2med(['nummer' => '36', 'vorname' => 'Erika', 'nachname' => 'Beispiel']) === 0 && Import::ausT2med(['nummer' => '', 'vorname' => 'X', 'nachname' => 'Y']) === 0, 'nichts doppelt, andere oder fehlende Nummer ändern nichts');
check(Speicher::pdo()->query("SELECT name FROM import_patienten WHERE nummer = '35'")->fetchColumn() === 'Max Mustermann', 'spätere Übernahmen dieser Nummer kennen den Namen');
check(str_contains(Ansicht::fertig($i35, [], true), 'value="befund-uebernahme"') && !str_contains(Ansicht::fertig($i35, [], false), 'befund-uebernahme'), 'Knopf „Befund anlegen“ nur mit Recht');
// neuer Befund zu den übernommenen Bildern: neue Untersuchung mit Kopien, Übernahme bleibt
check(Start::kontextFuer($i35) === '', 'kein Kontext für diesen Patienten');
Speicher::pdo()->prepare('INSERT INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')->execute(['ctx-35', json_encode($p35), '', time() + 600]);
check(Start::kontextFuer($i35) === 'ctx-35', 'Kontext desselben Patienten gefunden');
$nb = Studien::ausUebernahme((int)$i35['id'], 'abdomen', 'anna', Start::kontextFuer($i35));
$ns = Studien::eins($nb);
$nbb = Studien::bilder($nb);
check($ns['status'] === 'befund' && $ns['quelle'] === 't2med' && $ns['kontext'] === 'ctx-35' && $ns['nummer'] === '35' && $ns['art'] === 'abdomen' && $ns['name'] === 'Max Mustermann'
    && count($nbb) === 2 && Studien::datei($nbb[0]) !== null && Studien::datei($nbb[0], 'klein') !== null && (int)$nbb[0]['abgelegt'] === 1
    && count(Studien::bilder((int)$i35['id'])) === 2 && Studien::eins((int)$i35['id'])['quelle'] === 'import', 'neuer Befund mit kopierten Bildern: ' . json_encode([$ns, $nbb]));
check(Uebertragung::ablage($k) === 0, 'kopierte Bilder gehen nicht noch einmal in den Netzwerkordner');
wirft(fn() => Studien::ausUebernahme($nb, 'abdomen', 'anna'), 'nur aus übernommenen Untersuchungen');
wirft(fn() => Studien::ausUebernahme((int)$i35['id'], 'gibtsnicht', 'anna'), 'unbekannte Untersuchungsart');
Studien::loeschen($nb);
Speicher::pdo()->exec("DELETE FROM kontexte WHERE kontext = 'ctx-35'");
wirft(fn() => Uebertragung::oeffnen((int)$imp[0]['id']), 'Übernommenes lässt sich nicht öffnen');
// spätere echte Untersuchung desselben Patienten sieht die übernommene als Voruntersuchung
$neu = Studien::anlegen(['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1958-08-12', 'nummer' => '2233'], 'abdomen', 0, 'hand', 'anna');
check(in_array('import', array_column(Studien::vorher(Studien::eins($neu)), 'quelle'), true), 'übernommene Bilder als Voruntersuchung');
// Nummer mit führenden Nullen von Hand, und Untersuchung ohne Nummer: beide finden die übernommene (Name und Geburtsdatum)
$null = Studien::anlegen(['name' => 'Erika Musterfrau', 'geburtsdatum' => '1958-08-12', 'nummer' => '002233'], 'abdomen', 0, 'hand', 'anna');
check(Studien::eins($null)['nummer'] === '2233' && count(Studien::vorher(Studien::eins($null))) >= 1, 'führende Nullen der Patientennummer zählen nicht');
$impGeb = Speicher::pdo()->query("SELECT geburtsdatum, name FROM studien WHERE nummer = '2233' AND quelle = 'import'")->fetch();
if ($impGeb && $impGeb['geburtsdatum'] !== '') {
    $ohneNr = Studien::anlegen(['name' => $impGeb['name'], 'geburtsdatum' => $impGeb['geburtsdatum'], 'nummer' => ''], 'abdomen', 0, 'hand', 'anna');
    $vo = Studien::vorher(Studien::eins($ohneNr));
    check(in_array('import', array_column($vo, 'quelle'), true) && Studien::gleicherPatient(Studien::eins($ohneNr), $vo[0]), 'ohne Nummer: Zuordnung über Name und Geburtsdatum');
    Speicher::pdo()->exec('DELETE FROM studien WHERE id = ' . (int)$ohneNr);
}
$fremd = Studien::anlegen(['name' => 'Erika Musterfrau', 'geburtsdatum' => '1958-08-12', 'nummer' => '9911'], 'abdomen', 0, 'hand', 'anna');
check(!array_filter(Studien::vorher(Studien::eins($fremd)), static fn($v) => $v['nummer'] !== ''), 'andere Patientennummer: nie derselbe Patient, auch bei gleichem Namen');
Speicher::pdo()->exec('DELETE FROM studien WHERE id IN (' . (int)$null . ', ' . (int)$fremd . ')');
$nurImp = array_values(array_filter(Studien::vorher(Studien::eins($neu)), static fn($v) => $v['quelle'] === 'import'));
$vh = Ansicht::vorher(Studien::eins($neu), $nurImp, 0, 'offen');
check(str_contains($vh, 'id="so-vorher"') && str_contains($vh, 'vgl=') && str_contains($vh, '(übernommen)') && str_contains($vh, 'keinen Befundtext'), 'Voruntersuchungen mit einem Klick, Hinweis bei übernommenen');

// --- Löschen und Aufräumen ---
Studien::abbrechen($neu);
check(Studien::eins($neu)['status'] === 'abgebrochen', 'von der Warteliste genommen');
Studien::loeschen($id);
check(Studien::eins($id) === null && !is_dir(Studien::ordner($id)) && (int)Speicher::pdo()->query("SELECT COUNT(*) FROM messwerte WHERE studie = $id")->fetchColumn() === 0, 'gelöscht mit Bildern und Messwerten');
// --- Diagnosen an Bausteinen, Procedere, Dauerdiagnose nur beim ersten Mal ---
$bs = Bausteine::baustein('!Konkremente | k80.20 | Cholezystolithiasis | dauer');
check($bs === ['t' => 'Konkremente', 'n' => false, 'a' => true, 'd' => ['icd' => 'K80.20', 'text' => 'Cholezystolithiasis', 'rel' => 'dauerhaft']], 'Baustein mit Diagnose: ' . json_encode($bs));
check(!isset(Bausteine::baustein('!Polyp | kein code | x')['d']) && Bausteine::baustein('Zyste | N28.1 | Nierenzyste')['d']['rel'] === 'akut' && Bausteine::icd('k80.2') === 'K80.2' && Bausteine::icd('80.2') === '', 'ICD-Schreibweise');
$vorl = Bausteine::vorlage('abdomen');
$organ = fn(string $name) => array_values(array_filter($vorl['organe'], fn($o) => $o['name'] === $name))[0]['id'];
check(in_array('Kontrolle Sono Abdomen in 6 Monaten', $vorl['procedere'], true) && count($vorl['procedere']) === 3, 'Procedere-Vorschläge: ' . json_encode($vorl['procedere']));
$dxStudie = function () use ($k, $pat, $g1, $organ): array {
    $sid = Studien::anlegen($pat, 'abdomen', $g1, 't2med', 'anna', 'ctx-1');
    $bf = Bausteine::normalbefund('abdomen');
    $bf['organe'][$organ('Gallenblase')]['c'] = ['Konkremente'];
    $bf['organe'][$organ('Niere rechts')]['c'] = ['Harnstau I°'];
    $bf['procedere'] = 'Kontrolle Sono Abdomen in 6 Monaten';
    return [$sid, $bf];
};
[$d1, $bf] = $dxStudie();
$dx = Bausteine::diagnosen('abdomen', $bf);
check(array_column($dx, 'rel', 'icd') === ['K80.20' => 'dauerhaft', 'N13.3' => 'akut'] && $dx[0]['an'] === true, 'Diagnosen aus den gewählten Bausteinen: ' . json_encode($dx));
$txt = Bausteine::text('abdomen', $bf);
check($txt['diagnosen'] === ['Cholezystolithiasis (K80.20 G, Dauerdiagnose)', 'Harnstauungsniere (N13.3 G)'] && $txt['procedere'] === 'Kontrolle Sono Abdomen in 6 Monaten', 'Diagnosen im Befundtext: ' . json_encode($txt['diagnosen']));
check(Bausteine::diagnosen('abdomen', Bausteine::normalbefund('abdomen')) === [], 'Normalbefund ohne Diagnose');
$gepr = Bausteine::pruefen('abdomen', ['dx_aus' => ['n13.3', 'unsinn', 'N13.3']] + $bf);
check($gepr['dx_aus'] === ['N13.3'] && $gepr['procedere'] === 'Kontrolle Sono Abdomen in 6 Monaten' && Bausteine::diagnosen('abdomen', $gepr)[1]['an'] === false, 'abgewählte Diagnose');
Studien::befundSpeichern($k, $d1, $bf, 'Dr. med. Erika Beispiel');
check(Uebertragung::dauerSeit(Studien::eins($d1), 'K80.20') === 0, 'Dauerdiagnose noch nicht geschickt');
$fhir->diagnosen = $fhir->procedere = [];
Uebertragung::abschliessen($k, $fhir, $d1, 'Dr. med. Erika Beispiel', true);
check($fhir->diagnosen === ['K80.20:dauerhaft', 'N13.3:akut'] && $fhir->procedere === ['Kontrolle Sono Abdomen in 6 Monaten'], 'erste Untersuchung schickt beide Diagnosen und das Procedere: ' . json_encode($fhir->diagnosen));
[$d2, $bf2] = $dxStudie();
Studien::befundSpeichern($k, $d2, $bf2, 'Dr. med. Erika Beispiel');
check(Uebertragung::dauerSeit(Studien::eins($d2), 'K80.20') > 0 && str_contains(Ansicht::diagnosen(Studien::eins($d2), $bf2), 'wird nicht erneut geschickt'), 'Hinweis auf die schon geschickte Dauerdiagnose');
$fhir->diagnosen = $fhir->procedere = [];
Uebertragung::abschliessen($k, $fhir, $d2, 'Dr. med. Erika Beispiel', true);
check($fhir->diagnosen === ['N13.3:akut'] && count($fhir->procedere) === 1, 'zweite Untersuchung: Dauerdiagnose nicht noch einmal, akute schon: ' . json_encode($fhir->diagnosen));
$gs = Speicher::pdo()->query('SELECT patient, schluessel FROM gesendet')->fetchAll(PDO::FETCH_NUM);
check(count($gs) === 6 && !str_contains(json_encode($gs), 'Mustermann') && $gs[0][0] === 'n:4711', 'Merkliste ohne Namen: ' . json_encode($gs));
// FHIR: gesicherte Diagnose mit Relevanz, Procedere als Text, alles in einer Transaktion
$cond = Fhir::diagnoseRessource('ctx-1', ['icd' => 'K80.20', 'text' => 'Cholezystolithiasis', 'rel' => 'dauerhaft'], time());
$cj = json_encode($cond);
check($cond['resourceType'] === 'Condition' && $cond['code']['coding'][0]['code'] === 'K80.20' && str_contains($cj, 'icd-10-gm') && str_contains($cj, 'diagnosesicherheit') && str_contains($cj, '"G"') && str_contains($cj, '"dauerhaft"') && !str_contains($cj, 'Mustermann'), 'Condition: ' . $cj);
check(!str_contains($cj, 'seitenlokalisation'), 'ohne Seitenangabe keine Erweiterung');
$cs = Fhir::diagnoseRessource('ctx-1', ['icd' => 'N13.3', 'text' => 'Harnstauungsniere', 'rel' => 'akut', 'seite' => 'R'], time());
$se = array_values(array_filter($cs['code']['coding'][0]['extension'], static fn($x) => str_ends_with($x['url'], '/seitenlokalisation')));
check(count($se) === 1 && $se[0]['valueCoding'] === ['system' => 'https://fhir.kbv.de/CodeSystem/KBV_CS_SFHIR_ICD_SEITENLOKALISATION', 'code' => 'R'] && count($cs['code']['coding'][0]['extension']) === 2, 'Seitenangabe am ICD-Code');
check(!str_contains((string)json_encode(Fhir::diagnoseRessource('ctx-1', ['icd' => 'N13.3', 'text' => 'x', 'rel' => 'akut', 'seite' => 'X'], time())), 'seitenlokalisation'), 'unbekannte Seite geht nicht mit');
// Seitenangabe in der Schreibweise der Bausteine: fünfter Teil R, L oder B (auch ausgeschrieben), nur mit ICD-Code
$sb = Bausteine::baustein('!Harnstau | N13.3 | Harnstauungsniere | akut | r');
check(($sb['d']['seite'] ?? '') === 'R' && (Bausteine::baustein('!Zyste | N28.1 | Nierenzyste | dauer | beidseits')['d']['seite'] ?? '') === 'B' && (Bausteine::baustein('!Zyste | N28.1 | Nierenzyste | dauer | links')['d']['seite'] ?? '') === 'L', 'Seite gelesen');
check(!isset(Bausteine::baustein('!Zyste | N28.1 | Nierenzyste | dauer')['d']['seite']) && !isset(Bausteine::baustein('!Zyste | N28.1 | Nierenzyste | dauer | x')['d']['seite']) && !isset(Bausteine::baustein('!Zyste | | | | R')['d']), 'ohne oder mit unbekannter Seite: keine Angabe');
check(Bausteine::alsText(['bausteine' => [$sb]]) === '!Harnstau | N13.3 | Harnstauungsniere | akut | R' && Bausteine::baustein(Bausteine::alsText(['bausteine' => [$sb]])) === $sb, 'Seite bleibt beim Bearbeiten erhalten');
$proc = \PraxisherzRueckweg::eintrag('ctx-1', 'procedere', 'Kontrolle Sono Abdomen in 6 Monaten', time())['resource'];
check($proc['resourceType'] === 'Procedure' && $proc['code']['text'] === 'Kontrolle Sono Abdomen in 6 Monaten', 'Procedure: ' . json_encode($proc));
$bundle = Fhir::eintragRessource('ctx-1', 'SONO', 'Text', time(), [['icd' => 'K80.20', 'text' => 'Cholezystolithiasis', 'rel' => 'dauerhaft']], 'Kontrolle in 6 Monaten');
check($bundle['type'] === 'transaction' && array_map(fn($e) => $e['resource']['resourceType'], $bundle['entry']) === ['Observation', 'Condition', 'Procedure'] && array_unique(array_map(fn($e) => $e['request']['method'], $bundle['entry'])) === ['POST'], 'eine Transaktion, nur POST');
// Leistung: Vorbelegung je Untersuchung, Kasse oder Privat, Seite bei den Beinvenen, eigene Freitextzeile
$va = Bausteine::vorlage('abdomen');
check($va['leistung']['kasse'] === '33042' && str_starts_with($va['leistung']['privat'], '410 ( Organ: Aorta ), 420 ( Anzahl: 3 ) ( Faktor: 3,5 )') && Bausteine::vorlage('schilddruese')['leistung']['kasse'] === '33012'
    && Bausteine::vorlage('aorta')['leistung'] === ['kasse' => '01747, 01748', 'privat' => ''] && Bausteine::vorlage('thorax')['leistung']['kasse'] === '33040' && Bausteine::vorlage('urogenital')['leistung'] === ['kasse' => '33043', 'privat' => '410 ( Organ: Niere rechts ), 420 ( Anzahl: 2 ) ( Organ: Niere links, Harnblase )'] && Bausteine::vorlage('echo')['leistung']['kasse'] === '', 'Vorbelegung der Leistungsziffern');
$vv = Bausteine::vorlage('venen');
check(Bausteine::leistungText($vv, 'privat', 'li') === '410 ( Organ: Leistenregion li ), 420 ( Anzahl: 3 ) ( Organ: Oberschenkelregion li, Knieregion li, Unterschenkel und Fußbereich li ), 401, 404' && str_contains(Bausteine::leistungText($vv, 'privat', 'unsinn'), 'Leistenregion re'), 'Beinvenen privat mit Seite');
$lb = Bausteine::normalbefund('abdomen');
check($lb['leistung'] === ['art' => '', 'seite' => 're', 'text' => ''] && Bausteine::text('abdomen', $lb)['leistung'] === null && !str_contains(Bausteine::akte('abdomen', $lb, 'voll', '07.12.2026'), 'Leistung'), 'ohne Auswahl keine Leistung');
$lb['leistung'] = ['art' => 'kasse', 'seite' => 'li', 'text' => " 33042\x07 "];
$lb = Bausteine::pruefen('abdomen', $lb);
check($lb['leistung'] === ['art' => 'kasse', 'seite' => 'li', 'text' => '33042'] && Bausteine::text('abdomen', $lb)['leistung'] === ['art' => 'Kasse', 'text' => '33042'], 'Leistung geprüft: ' . json_encode($lb['leistung']));
check(str_ends_with(Bausteine::akte('abdomen', $lb, 'voll', '07.12.2026'), "\n\nLeistung (Kasse): 33042") && str_ends_with(Bausteine::akte('abdomen', $lb, 'kurz', '07.12.2026'), "\n\nLeistung (Kasse): 33042")
    && !str_contains(Bausteine::akte('abdomen', $lb, 'voll', '07.12.2026', false), 'Leistung'), 'Leistung als abgesetzte Zeile im Eintrag');
check(Bausteine::pruefen('abdomen', ['leistung' => ['art' => 'unsinn', 'text' => '33042']] + $lb)['leistung']['text'] === '', 'unbekannte Abrechnungsart: keine Leistung');
$lbundle = Fhir::eintragRessource('ctx-1', 'SONO', 'Text', time(), [], '', [['kuerzel' => 'LEI', 'text' => '33042']]);
check(count($lbundle['entry']) === 2 && $lbundle['entry'][1]['resource']['valueString'] === '33042' && $lbundle['entry'][1]['resource']['extension'][0]['valueString'] === 'LEI' && $lbundle['entry'][0]['resource']['extension'][0]['valueString'] === 'SONO'
    && $lbundle['entry'][1]['resource']['identifier'] === $lbundle['entry'][0]['resource']['identifier'], 'Leistung als eigene Freitextzeile im selben Bundle');
// Übertragung: ohne Kürzel im Sono-Eintrag, mit Kürzel als eigene Zeile
$sl = Studien::anlegen($pat, 'aorta', $g1, 't2med', 'anna', 'ctx-1');
$la = Bausteine::normalbefund('aorta');
$la['leistung'] = ['art' => 'kasse', 'seite' => 're', 'text' => Bausteine::leistungText(Bausteine::vorlage('aorta'), 'kasse', 're')];
Studien::befundSpeichern($k, $sl, $la, 'anna');
check(Speicher::wert('leistung_kuerzel', Bausteine::LEISTUNG_KUERZEL) === 'Leistung', 'Vorgabe: eigene Zeile mit dem Kürzel „Leistung“');
Speicher::setzen('leistung_kuerzel', '');
$fhir->eintraege = [];
Uebertragung::abschliessen($k, $fhir, $sl, 'Dr. med. Erika Beispiel', true, ['eintrag']);
$le = end($fhir->eintraege)[2];
check(str_starts_with($le, 'Ultraschallscreening auf Bauchaortenaneurysmen vom ') && str_ends_with($le, "\n\nLeistung (Kasse): 01747, 01748") && !str_contains($le, 'Anamnese') && str_contains($le, ":\n\nSchallbedingungen: gut.\nAorta abdominalis infrarenal: ") && $fhir->weitere === [['art' => 'anamnese', 'kuerzel' => '', 'text' => 'Aufklärungsgespräch Aortenscreening erfolgt. Pat. stimmt Untersuchung zu.']], 'Aortenscreening: Leistung im Sono-Eintrag: ' . json_encode($le, JSON_UNESCAPED_UNICODE));
Speicher::pdo()->exec("DELETE FROM einstellungen WHERE name = 'leistung_kuerzel'");
$sl2 = Studien::anlegen($pat, 'aorta', $g1, 't2med', 'anna', 'ctx-1');
Studien::befundSpeichern($k, $sl2, $la, 'anna');
Uebertragung::abschliessen($k, $fhir, $sl2, 'Dr. med. Erika Beispiel', true, ['eintrag']);
check(!str_contains(end($fhir->eintraege)[2], 'Leistung') && $fhir->weitere === [['art' => 'anamnese', 'kuerzel' => '', 'text' => 'Aufklärungsgespräch Aortenscreening erfolgt. Pat. stimmt Untersuchung zu.'], ['kuerzel' => 'Leistung', 'text' => '01747, 01748']], 'mit Kürzel: Anamnese und Leistung als eigene Zeilen: ' . json_encode($fhir->weitere));
$bu = Fhir::eintragRessource('ctx-1', 'SONO', 'Text', 1, [], '', $fhir->weitere)['entry'];
check(count($bu) === 3 && $bu[1]['resource']['meta']['profile'] === ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationAnamnese|1.0.0'] && !isset($bu[1]['resource']['extension']) && str_starts_with($bu[1]['resource']['valueString'], 'Aufklärungsgespräch')
    && $bu[2]['resource']['extension'][0]['valueString'] === 'Leistung' && $bu[0]['resource']['extension'][0]['valueString'] === 'SONO', 'Anamnese als eigene Anamnese-Zeile im selben Bundle');
check(str_contains(Bausteine::akte('aorta', $la, 'voll', '07.12.2026'), "\nAnamnese: Aufklärungsgespräch") && Bausteine::text('abdomen', Bausteine::normalbefund('abdomen'))['anamnese'] === '', 'Anamnese bleibt im Befundtext (PDF); andere Arten ohne Anamnese');
check(str_starts_with(Bausteine::vorlage('carotis')['leistung']['privat'], '410 ( Organ: Art. Carotis re. ), 420 ( Anzahl: 3 )') && str_starts_with(Bausteine::vorlage('schilddruese')['leistung']['privat'], '417, 401, 404, 420 ( Anzahl: 2 )'), 'Carotis und Schilddrüse privat');
// Eigene Bausteine: Diagnose und Procedere-Vorschläge bleiben beim Speichern erhalten
$form = ['titel' => $vorl['titel'], 'normal' => $vorl['normal'], 'procedere' => "Kontrolle in 4 Wochen\n\nVorstellung Urologie\nKontrolle in 4 Wochen", 'werte' => $vorl['werte'], 'organ' => []];
foreach ($vorl['organe'] as $o) $form['organ'][] = ['id' => $o['id'], 'name' => $o['name'], 'text' => Bausteine::alsText($o)];
Bausteine::speichern('abdomen', $form, 'anna');
$v2 = Bausteine::vorlage('abdomen');
check($v2['leistung'] === ['kasse' => '', 'privat' => ''], 'eigene Fassung ohne Ziffern bleibt ohne');
$form += ['leistung_kasse' => '33042, 33075', 'leistung_privat' => '410'];
Bausteine::speichern('abdomen', $form, 'anna');
$v2 = Bausteine::vorlage('abdomen');
check($v2['leistung'] === ['kasse' => '33042, 33075', 'privat' => '410'], 'eigene Leistungsziffern gespeichert');
check($v2['eigen'] === true && $v2['procedere'] === ['Kontrolle in 4 Wochen', 'Vorstellung Urologie'] && array_column(Bausteine::diagnosen('abdomen', $bf), 'icd') === ['K80.20', 'N13.3'], 'eigene Bausteine behalten Diagnosen: ' . json_encode($v2['procedere']));
Bausteine::zuruecksetzen('abdomen');

// --- PDF: drei Layouts, Logo, Diagnose und Procedere ---
$lg = imagecreatetruecolor(240, 80); imagesavealpha($lg, true); imagefill($lg, 0, 0, imagecolorallocatealpha($lg, 0, 0, 0, 127)); imagefilledellipse($lg, 40, 40, 60, 60, imagecolorallocate($lg, 29, 107, 87));
ob_start(); imagepng($lg); $png = (string)ob_get_clean();
check(Uebertragung::logo($k) === '' && Uebertragung::layout() === 'c', 'ohne Logo, Vorgabe „Ergebnis zuerst“');
$vb = json_decode((string)file_get_contents("$dir/verbindungen/sono.json"), true);
file_put_contents("$dir/verbindungen/sono.json", json_encode($vb + ['briefkopf' => ['typ' => 'png', 'daten' => base64_encode($png), 'stand' => 'ab12', 'groesse' => strlen($png)]]));
check(Uebertragung::logo($k) === $png && Pdf::logo($png)['farbe'] === '/DeviceRGB' && Pdf::logo('kein Bild') === null && Pdf::logo('') === null, 'Logo aus der Basis');
for ($n = 1; $n <= 7; $n++) $bildAnlegen($d2, $n, 1);
$studie = Studien::eins($d2);
foreach (['a' => 8, 'b' => 8, 'c' => 8, 'unbekannt' => 8] as $layout => $bilderZahl) {
    Speicher::setzen('pdf_layout', $layout);
    $pdf = Uebertragung::pdf($k, $studie, $bf2);
    check(str_starts_with($pdf, '%PDF-1.') && substr_count($pdf, '/Subtype /Image') === $bilderZahl, "Layout $layout: Logo und sieben Bilder, war " . substr_count($pdf, '/Subtype /Image'));
    if (is_file('/usr/bin/pdftotext')) {
        file_put_contents("$dir/l.pdf", $pdf);
        $txt = (string)shell_exec('/usr/bin/pdftotext -layout ' . escapeshellarg("$dir/l.pdf") . ' - 2>/dev/null');
        foreach (['Max Mustermann', 'Praxis Dr. Beispiel', 'Cholezystolithiasis (K80.20 G, Dauerdiagnose)', 'Kontrolle Sono Abdomen in 6 Monaten', 'Konkremente', 'Bild 7', $layout === 'a' || $layout === 'b' ? 'Diagnose' : 'DIAGNOSE'] as $muss)
            check(str_contains($txt, $muss), "Layout $layout: „{$muss}“ fehlt im PDF");
        if ($layout === 'c') check(strpos($txt, 'BEURTEILUNG') < strpos($txt, 'Befund im Einzelnen'), 'Layout C: Ergebnis steht vor dem Befund');
    }
}
Speicher::setzen('pdf_layout', 'c');
file_put_contents("$dir/verbindungen/sono.json", json_encode($vb));
$ohne = Pdf::befund($studie, Bausteine::text('abdomen', Bausteine::normalbefund('abdomen')), [], ['praxis' => 'Praxis Dr. Beispiel', 'zeilen' => ['Musterweg 1, 12345 Musterstadt'], 'layout' => 'b'], '');
check(str_starts_with($ohne, '%PDF-1.') && !str_contains($ohne, '/Subtype /Image'), 'PDF ohne Logo und ohne Bilder');
// Patientenkarte nach Entwurf A: Patient aus dem Telefonbuch blau mit „Akte öffnen“, von Hand grau, ohne Nummer keine Akte
$buch = Studien::anlegen(['name' => 'Beispiel, Erika', 'geburtsdatum' => '14.06.1958', 'nummer' => '2305'], 'echo', 0, 'telefonbuch', 'anna');
Ansicht::$csrf = "csrf-test";
$kb = Ansicht::patientKarte(Studien::eins($buch));
check(Studien::eins($buch)['quelle'] === 'telefonbuch' && str_contains($kb, 'pk-marke pk-akte neutral buch') && str_contains($kb, 'Verzeichnis') && str_contains($kb, 'Akte öffnen') && str_contains($kb, 'data-pk-nummer="2305"'), 'Telefonbuch-Karte: ' . $kb);
$kh = Ansicht::patientKarte(Studien::eins(Studien::anlegen(["name" => "Probe, Jonas", "geburtsdatum" => "03.09.1991"], "echo", 0, "hand", "anna")));
check(str_contains($kh, 'Von Hand') && !str_contains($kh, 'Akte öffnen') && !str_contains($kh, ' buch'), 'Karte von Hand ohne Nummer: ' . $kh);
check(\PraxisherzSono\Ansicht::namensteile(['name' => 'Max Mustermann']) === ['Mustermann', 'Max'] && \PraxisherzSono\Ansicht::namensteile(['name' => 'Mustermann, Max']) === ['Mustermann', 'Max']
    && \PraxisherzSono\Ansicht::namensteile(['name' => 'Beispiel']) === ['Beispiel', '']
    && \PraxisherzSono\Ansicht::namensteile(['name' => 'Erika von der Beispiel']) === ['von der Beispiel', 'Erika']
    && \PraxisherzSono\Ansicht::namensteile(['name' => 'Max Peter Mustermann']) === ['Mustermann', 'Max Peter'], 'Nachname und Vorname für die Patientenkarte');
// Patientennummer neu vergeben: Untersuchung, Vorbefund und Dauerdiagnose der früheren Person gehören nicht zur neuen; nach einer Heirat schon
$frueher = ['pid' => '', 'nummer' => '8801', 'name' => 'Pia Vorher', 'vorname' => 'Pia', 'nachname' => 'Vorher', 'geburtsdatum' => '1950-02-01', 'geschlecht' => 'female'];
$sf = Studien::anlegen($frueher, 'echo', 0, 'hand', 'anna');
Speicher::pdo()->exec("UPDATE studien SET status = 'uebertragen', erstellt = erstellt - 100 WHERE id = $sf");
Speicher::pdo()->prepare("INSERT INTO gesendet (studie, patient, art, schluessel, rel, zeit) VALUES (?, 'n:8801', 'dx', 'K76.0', 'dauerhaft', ?)")->execute([$sf, time() - 100]);
$heirat = Studien::eins(Studien::anlegen(['nachname' => 'Neuname', 'name' => 'Pia Neuname'] + $frueher, 'echo', 0, 'hand', 'anna'));
$neuer = Studien::eins(Studien::anlegen(['nummer' => '8801', 'name' => 'Max Nachfolger', 'vorname' => 'Max', 'nachname' => 'Nachfolger', 'geburtsdatum' => '1980-09-09', 'geschlecht' => 'male'] + $frueher, 'echo', 0, 'hand', 'anna'));
check(array_column(Studien::vorher($heirat), 'id') === [$sf] && Studien::gleicherPatient($heirat, Studien::eins($sf)), 'Heirat: Voruntersuchung bleibt');
check(Studien::vorher($neuer) === [] && !Studien::gleicherPatient($neuer, Studien::eins($sf)), 'andere Person: keine Voruntersuchung');
check(Uebertragung::dauerSeit($heirat, 'K76.0') > 0, 'Dauerdiagnose schon geschickt');
mkdir("$dir/verz2"); PraxisherzPatienten::$ordner = "$dir/verz2"; PraxisherzPatienten::verzeichnis();
foreach (['8801;Pia;Vorher;01.02.1950;', '8801;Max;Nachfolger;09.09.1980;'] as $z) {
    $V::$ordner = "$dir/verz2"; $V::$nurLesen = false; $V::zuruecksetzen();
    $V::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n$z\n"); $V::abgleich(true);
}
PraxisherzPatienten::verzeichnis();
check(Uebertragung::dauerSeit($neuer, 'K76.0') === 0, 'andere Person: ihre Dauerdiagnose geht an T2med');
echo "Sono: Fachlogik in Ordnung\n";
