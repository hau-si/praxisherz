<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Karte „Medikamente und Impfungen“ am Hausbesuch und in der Patientenübersicht: Rechte, Freigabe, Zwischenspeicher, Text in Spalten.
// Gelesen wird im root-Dienst (tests/core/test_akte_lesen.py). Nur erfundene Personen und Chargen.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{AkteLesen, AkteProbe, Auth, Hausbesuche, PatientenSeite, Request, Verzeichnis, Zeiten};

const PLAN = "Paracetamol AL 500 Tabletten (1-0-0-0)\nIbuprofen AbZ 600 mg Filmtabletten (bis zu 4x/Tag)\nAmoxi 1000 - 1A Pharma (1-1-1-1)";

/** [Umgebung, Browser von carla (MFA), rid mit Nummer, rid ohne Nummer]; $akte = Einstellung, $recht = Recht „Akte“ */
function akte_env(array $akte = ['an' => false, 'freigabe' => '', 'test' => ['4711']], bool $recht = true): array {
    [$env, $con] = con_env(['t2med_akte' => $akte, 't2med_geraet' => ['client_id' => 'test', 'secret_gesetzt' => true, 'verbunden' => true, 'seit' => time()]]);
    AkteProbe::$ordner = $env->dir . '/probelesen'; Verzeichnis::$ordner = $env->dir . '/patienten';
    mkdir(AkteProbe::$ordner, 0700); mkdir(Verzeichnis::$ordner, 0700);
    [$id] = $env->user('carla');
    $env->users->setRoles($id, ['MFA']);
    if ($recht) $env->db->query("INSERT INTO user_overrides(user_id,perm,allow) VALUES(?,'core:akte',1)", [$id]);
    $p = static fn(string $nr): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => 'Max', 'nachname' => 'Müller-Test', 'geburt' => $nr === '' ? '02.04.1970' : '01.04.1970'], 'patient', 'Test');
    $b = new Browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $con);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    return [$env, $b, $p('4711'), $p('')];
}

function besuch(object $env, int $rid): string {
    return '/verwaltung/hausbesuche?id=' . (new Hausbesuche($env->db, new Zeiten($env->db), $env->dir))->vormerken($rid, ['tag' => 'heute', 'grund' => 'Kontrolle'], 'Carla')['id'];
}

function marke(string $html): string { return preg_match('#data-akte="\d+" data-marke="([^"]+)"#', $html, $m) ? $m[1] : ''; }

/** @return array{0:int,1:array} */
function fragen(Browser $b, int $rid, string $marke, string $was = 'oeffnen'): array {
    $r = ($b->web)()->handle(new Request('POST', '/patienten/akte', [], [], [Auth::COOKIE => $b->cookie], ['host' => $b->host, 'user-agent' => 'x', 'origin' => 'https://' . $b->host], $b->ip,
        (string)json_encode(['rid' => $rid, 'marke' => $marke, 'was' => $was])));
    check($r->status !== 200 || $r->header('Cache-Control') === 'no-store', 'nicht im Zwischenspeicher des Browsers');
    return [$r->status, json_decode($r->body, true)];
}

function dateien(string $art = ''): array { return glob(AkteProbe::$ordner . '/' . $art . '*') ?: []; }

/** Auftrag wie der Dienst abholen; liefert [Auftrag, Pfad des Ergebnisses]. */
function abholen(): array {
    [$f] = dateien('auftrag-');
    $a = json_decode((string)file_get_contents($f), true);
    unlink($f);
    return [$a, str_replace('auftrag-', 'ergebnis-', $f)];
}

function e(string $tag, string $text): array { return ['zeit' => $tag . 'T08:36:00+01:00', 'text' => $text, 'gekuerzt' => false]; }

function fertig(array $mehr = []): string {
    return (string)json_encode($mehr + ['stand' => 'fertig', 'gelesen' => time(), 'ab' => date('Y-m-d', strtotime('-10 years')), 'bis' => date('Y-m-d'), 'rest' => '', 'weitere' => false,
        'plan' => [e('2026-12-20', PLAN)], 'impfungen' => [e('2026-10-08', 'Impfung mit Flucelvax gegen Influenza (Ch.B. TST101A) Injektionsort: Unbekannt')]]);
}

function test_mittel_und_impfung_in_spalten(): void {
    foreach ([['Paracetamol AL 500 Tabletten (1-0-0-0)', 'Paracetamol AL 500 Tabletten', '1-0-0-0', ['1', '0', '0', '0']], ['Ibuprofen AbZ 600 mg Filmtabletten (bis zu 4x/Tag)', 'Ibuprofen AbZ 600 mg Filmtabletten', 'bis zu 4x/Tag', []],
        ['Amoxi 1000 - 1A Pharma (1-1-1-1)', 'Amoxi 1000 - 1A Pharma', '1-1-1-1', ['1', '1', '1', '1']], ['Mittel (forte) 5 mg (½-0-0,5-1/2)', 'Mittel (forte) 5 mg', '½-0-0,5-1/2', ['½', '0', '0,5', '1/2']],
        ['Salbe (bei Bedarf (höchstens 2x))', 'Salbe', 'bei Bedarf (höchstens 2x)', []], ['Tropfen (1-0-1)', 'Tropfen', '1-0-1', []], ['Ohne Angabe 10 mg', 'Ohne Angabe 10 mg', '', []], ['Offen (1-0-0-0', 'Offen (1-0-0-0', '', []]] as [$z, $m, $einn, $zeiten])
        check(AkteLesen::mittel($z) === ['mittel' => $m, 'einnahme' => $einn, 'zeiten' => $zeiten], "Zeile: $z");
    $i = AkteLesen::impfung("Impfung mit Boostrix Polio gegen TdaP-IPV (Ch.B. TST330) Injektionsort: Oberarm links\nImpfung mit Encepur Erwachsene gegen FSME (Ch.B. ) Injektionsort: Unbekannt");
    check($i === [['stoff' => 'Boostrix Polio', 'gegen' => 'TdaP-IPV', 'charge' => 'TST330', 'ort' => 'Oberarm links'], ['stoff' => 'Encepur Erwachsene', 'gegen' => 'FSME', 'charge' => '', 'ort' => 'Unbekannt']], 'Impfung in Spalten');
    foreach (['Tetanus aufgefrischt', 'Impfung mit X gegen Y', "Impfung mit X gegen Y (Ch.B. 1) Injektionsort: links\nAllergie beachten", ''] as $t) check(AkteLesen::impfung($t) === null, "nicht im Muster, also wörtlich: $t");
}

function test_karte_nur_mit_recht_und_freigabe(): void {
    [$env, $b, $rid] = akte_env();
    $url = besuch($env, $rid);
    $h = $b->get($url)->body;
    check(marke($h) !== '' && str_contains($h, 'Testpatient') && !str_contains($h, 'Paracetamol') && dateien() === [], 'Karte am Besuch; die Seite selbst liest nichts und wartet nicht');
    check(marke($b->get(PatientenSeite::uebersichtAdresse($rid))->body) !== '', 'Karte in der Übersicht');
    check(!str_contains($b->get('/verwaltung/hausbesuche/druck')->body, 'data-akte'), 'nicht im Druck');
    // Ohne Recht: keine Karte, kein Inhalt
    [$env, $b, $rid] = akte_env(recht: false);
    $h = $b->get(besuch($env, $rid))->body;
    check(marke($h) === '' && str_contains($h, 'hb-besuch'), 'ohne Recht „Akte“ keine Karte');
    $kern = marke_kern($b, $rid);
    check($kern !== '' && fragen($b, $rid, $kern)[0] === 403 && dateien() === [], 'ohne Recht kein Lesen');
    // Eingeschaltet ohne Datum gilt nicht; kein Testpatient = keine Karte
    foreach ([[], ['an' => true, 'freigabe' => '', 'test' => []], ['an' => false, 'freigabe' => '2026-01-05', 'test' => ['99']]] as $aus) {
        [$env, $b, $rid] = akte_env($aus);
        check(marke($b->get(besuch($env, $rid))->body) === '' && fragen($b, $rid, marke_kern($b, $rid))[0] === 404 && dateien() === [], 'nicht freigegeben: ' . json_encode($aus));
    }
    // Freigegeben: auch wer keine Nummer hat, bekommt einen klaren Satz statt Inhalt
    [$env, $b, $rid, $ohne] = akte_env(['an' => true, 'freigabe' => '2026-01-05', 'test' => []]);
    $h = $b->get(besuch($env, $ohne))->body;
    check(marke($h) !== '' && !str_contains($h, '>Testpatient<'), 'freigegeben: Karte für alle');
    [$s, $d] = fragen($b, $ohne, marke($h));
    check($s === 200 && $d['stand'] === 'fehler' && str_contains($d['html'], 'Ohne Patientennummer') && dateien() === [], 'ohne Patientennummer nichts lesen');
    check(fragen($b, $rid, 'falsch')[0] === 403 && dateien() === [], 'falsche Marke');
}

/** Marke der Basis aus der Übersicht (auch ohne Karte) */
function marke_kern(Browser $b, int $rid): string { return preg_match('#data-ph-uebersicht="\d+" data-marke="([^"]+)"#', $b->get(PatientenSeite::uebersichtAdresse($rid))->body, $m) ? $m[1] : ''; }

function test_lesen_zeigen_merken(): void {
    [$env, $b, $rid] = akte_env();
    $m = marke($b->get($url = besuch($env, $rid))->body);
    [, $d] = fragen($b, $rid, $m);
    check($d['stand'] === 'laeuft' && count(dateien()) === 1 && substr(sprintf('%o', fileperms(dateien()[0])), -3) === '600' && !preg_match('/4711|ller/', dateien()[0]), 'ein Auftrag, Dateiname ohne Person');
    fragen($b, $rid, $m);
    check(count(dateien()) === 1, 'zweites Gerät: kein zweiter Auftrag');
    [$a, $f] = abholen();
    check($a === ['art' => 'patient', 'nummer' => '4711', 'nachname' => 'Müller-Test', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'nur_neues' => false], 'Auftrag: ' . json_encode($a));
    // Erster Abschnitt schon da, ältere fehlen noch
    file_put_contents($f, json_encode(['stand' => 'laeuft', 'zeit' => time()]));
    file_put_contents(str_replace('ergebnis-', 'teil-', $f), fertig(['stand' => 'teil', 'ab' => date('Y-m-d', strtotime('-1 year')), 'impfungen' => []]));
    [, $d] = fragen($b, $rid, $m, 'stand');
    check($d['stand'] === 'laeuft' && str_contains($d['html'], 'Paracetamol') && str_contains($d['html'], 'Ältere Einträge werden noch gelesen') && preg_match('#Impfungen in unserer Praxis</h3><p class="al-nichts">Keine Impfung in der Akte gefunden – auch in ImpfDocNE nachsehen\.#', $d['html']) === 1, 'Zwischenstand');
    file_put_contents($f, fertig(['impfungen' => [
        e('2025-10-14', 'Impfung mit Flucelvax gegen Influenza (Ch.B. TST077) Injektionsort: Unbekannt'), e('2026-10-08', 'Impfung mit Flucelvax gegen Influenza (Ch.B. TST101A) Injektionsort: Unbekannt'),
        e('2023-10-10', 'Pneumokokken <b>laut</b> Impfpass'), e('2024-05-02', 'Impfung mit Encepur Erwachsene gegen FSME (Ch.B. TST204) Injektionsort: Oberarm links')]]));
    [, $d] = fragen($b, $rid, $m, 'stand');
    $h = $d['html'];
    $heute = dateien();
    check($d['stand'] === 'fertig' && count($heute) === 1 && str_contains($heute[0], '/heute-'), 'Ergebnis abgeholt und gelöscht, nur der Zwischenspeicher bleibt');
    check(str_contains($h, 'laut T2med vom 20.12.2026, gelesen ' . date('H:')) && str_contains($h, '<td class="frei" colspan="4">bis zu 4x/Tag</td>') && str_contains($h, '<td class="z" data-t="morgens">1</td><td class="z null" data-t="mittags">0</td>'), 'Plan mit Datum und Spalten');
    [$vorn, $alle] = explode('<details', $h);
    check(str_contains($vorn, 'TST101A') && !str_contains($vorn, 'TST077') && str_contains($alle, 'TST077') && str_contains($alle, 'Alle zeigen (4)'), 'je Krankheit die jüngste, der Rest unter „Alle zeigen“');
    check(str_contains($vorn, 'Pneumokokken &lt;b&gt;laut&lt;/b&gt; Impfpass') && !str_contains($h, '<b>laut'), 'nicht im Muster: wörtlich und maskiert');
    check(str_contains($vorn, 'Oberarm links') && !str_contains($h, 'Unbekannt'), 'Injektionsort nur, wenn angegeben');
    check(str_contains($vorn, AkteLesen::NUR_PRAXIS) && !preg_match('/Letzte Impf|Impfstatus|fällig|fehlt/', $h), 'Impfungen nur aus der eigenen Praxis');
    // Gleich noch einmal öffnen: nichts wird neu gelesen
    [, $d] = fragen($b, $rid, $m);
    check($d['stand'] === 'fertig' && $d['html'] === $h && dateien() === $heute, 'aus dem Zwischenspeicher');
    // Nichts lesbar auf der Platte, im Protokoll nur, dass gelesen wurde
    $spur = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($env->dir, FilesystemIterator::SKIP_DOTS)) as $x) $spur .= (string)file_get_contents((string)$x);
    check(!preg_match('/Paracetamol|TST101A|Pneumokokken/', $spur), 'Inhalte der Akte unverschlüsselt gefunden');
    $audit = (string)file_get_contents($env->dir . '/audit.log');
    check(preg_match('/ carla akte-gelesen$/m', $audit) === 1 && !preg_match('/ller-Test|4711|1970/', $audit), 'Protokoll: ' . $audit);
    // Neu laden: nur das letzte Jahr; Älteres bleibt, im neuen Zeitraum zählt nur das Neue
    [, $d] = fragen($b, $rid, $m, 'neu');
    check($d['stand'] === 'laeuft' && str_contains($d['html'], 'TST101A') && preg_match('/laut T2med vom 20\.12\.2026, gelesen \d\d:\d\d<span class="al-laeuft"> – wird neu gelesen …/u', $d['html']) === 1, 'bis dahin steht das Bisherige mit Uhrzeit da');
    [$a, $f] = abholen();
    check($a['nur_neues'] === true, 'sparsam');
    file_put_contents($f, fertig(['ab' => '2026-01-01', 'plan' => [e('2026-12-24', 'Neu 10 mg (0-0-1-0)')], 'impfungen' => [e('2026-11-01', 'Impfung mit Priorix gegen MMR (Ch.B. TST411) Injektionsort: Unbekannt')]]));
    [, $d] = fragen($b, $rid, $m, 'stand');
    check(str_contains($d['html'], 'Neu 10 mg') && !str_contains($d['html'], 'Paracetamol') && str_contains($d['html'], 'TST411') && !str_contains($d['html'], 'TST101A') && str_contains($d['html'], 'TST077') && str_contains($d['html'], 'TST204'), 'gemischt');
    check(str_contains($d['html'], 'Einträge vom ' . date('d.m.Y', strtotime('-10 years'))), 'Zeitraum bleibt der ganze');
    // Später am selben Tag öffnen: frisch lesen, der Plan mit gleichem Datum und anderem Text ersetzt den bisherigen
    [$h] = dateien('heute-');
    $k = substr(basename($h, '.json'), 6);
    $s = $env->users->secrets();
    $alt = json_decode($s->decrypt((string)file_get_contents($h), 'akte-heute:' . $k), true);
    file_put_contents($h, $s->encrypt((string)json_encode(['gelesen' => $alt['gelesen'] - AkteLesen::FRISCH - 1] + $alt), 'akte-heute:' . $k));
    if (date('H:i') > '00:05') {
        [, $d] = fragen($b, $rid, $m);
        check($d['stand'] === 'laeuft' && str_contains($d['html'], 'Neu 10 mg'), 'Öffnen liest frisch und zeigt so lange den Stand von vorhin');
        file_put_contents(abholen()[1], fertig(['ab' => '2026-01-01', 'plan' => [e('2026-12-24', 'Neu 20 mg (0-0-1-0)')], 'impfungen' => []]));
        [, $d] = fragen($b, $rid, $m, 'stand');
        check(str_contains($d['html'], 'Neu 20 mg') && !str_contains($d['html'], 'Neu 10 mg') && substr_count($d['html'], 'laut T2med vom') === 1, 'gleiches Datum, anderer Text: ersetzt');
    }
    foreach (dateien('heute-') as $x) file_put_contents($x, 'kaputt');
    [, $d] = fragen($b, $rid, $m);
    check($d['stand'] === 'laeuft', 'unlesbarer Zwischenspeicher: neu lesen');
}

function test_nichts_gefunden_und_fehler(): void {
    [$env, $b, $rid] = akte_env();
    $m = marke($b->get(besuch($env, $rid))->body);
    fragen($b, $rid, $m);
    file_put_contents(abholen()[1], fertig(['plan' => [], 'impfungen' => [], 'ab' => '2023-12-25', 'rest' => 'Die Akte ist zu groß (HTTP 413).']));
    [, $d] = fragen($b, $rid, $m, 'stand');
    check(preg_match_all('#gefunden[^<]*<span class="muted">\(Einträge vom 25\.12\.2023 bis#', $d['html']) === 2 && !preg_match('/keine Med|nicht geimpft/i', $d['html']), 'nichts gefunden, mit Zeitraum');
    check(str_contains($d['html'], 'Einträge vor dem 25.12.2023 sind nicht gelesen. Die Akte ist zu groß'), 'was fehlt, steht da');
    fragen($b, $rid, $m, 'neu');
    [$a, $f] = abholen();
    check($a['nur_neues'] === false, 'nach einem unvollständigen Lesen wieder alles');
    file_put_contents($f, json_encode(['stand' => 'fehler', 'meldung' => 'T2med ist <i>aus</i>.']));
    [, $d] = fragen($b, $rid, $m, 'stand');
    check($d['stand'] === 'fehler' && str_contains($d['html'], 'T2med ist &lt;i&gt;aus&lt;/i&gt;. Unten steht der Stand von'), 'Fehler, das Bisherige bleibt mit Uhrzeit');
    // Unvollständig, gekürzt, ohne Text
    $h = AkteLesen::inhalt(['stand' => 'fertig', 'meldung' => '', 'daten' => ['gelesen' => time(), 'ab' => '2016-01-01', 'bis' => '2026-01-01', 'plan' => [['gekuerzt' => true] + e('2026-01-01', 'A (1-0-0-0)'), e('2026-01-01', '')], 'impfungen' => [], 'rest' => '', 'weitere' => true]]);
    foreach (['nicht alle Einträge geliefert', 'Der Text ist gekürzt', 'enthält keinen Text'] as $t) check(str_contains($h, $t), $t);
    // Dienst antwortet nicht
    fragen($b, $rid, $m, 'neu');
    touch(dateien('auftrag-')[0], time() - 90);
    [, $d] = fragen($b, $rid, $m, 'stand');
    check($d['stand'] === 'fehler' && str_contains($d['html'], 'Installer') && dateien('auftrag-') === [], 'Dienst fehlt');
}

/** Inhalt der Karte ohne Dienst: $plan = Einträge, sonst wie ein ganzes Lesen */
function zeigen(array $plan, array $mehr = []): string {
    return AkteLesen::inhalt(['stand' => 'fertig', 'meldung' => '', 'daten' => $mehr + ['gelesen' => time(), 'ab' => '2016-01-01', 'bis' => date('Y-m-d'), 'plan' => $plan, 'impfungen' => [], 'rest' => '', 'weitere' => false]]);
}

function test_ungewoehnliche_plaene(): void {
    $heute = date('Y-m-d');
    foreach ([['Mittel (alt) 5 mg (1-0-0-0) (bei Bedarf)', 'Mittel (alt) 5 mg (1-0-0-0)', 'bei Bedarf', []], ['Mittel ()', 'Mittel ()', '', []], ['(1-0-0-0)', '(1-0-0-0)', '', []], ['Mittel (1 - 0 - 0 - 0)', 'Mittel', '1 - 0 - 0 - 0', []],
        ['Mittel (1-0-0-0) nüchtern', 'Mittel (1-0-0-0) nüchtern', '', []], ['Mittel (½-0-0)', 'Mittel', '½-0-0', []], ['Mittel (1½-0-0-¼)', 'Mittel', '1½-0-0-¼', ['1½', '0', '0', '¼']], ["Mittel\t(1-0-0-0)", 'Mittel', '1-0-0-0', ['1', '0', '0', '0']]] as [$z, $m, $einn, $zeiten])
        check(AkteLesen::mittel($z) === ['mittel' => $m, 'einnahme' => $einn, 'zeiten' => $zeiten], "Zeile: $z");
    $t = microtime(true);
    foreach ([str_repeat('(', 20000), str_repeat('()', 10000) . 'x', str_repeat('a (b) ', 3300)] as $lang) { $r = AkteLesen::mittel($lang); check(str_contains($r['mittel'] . $r['einnahme'], substr($lang, 0, 1)), 'lang'); }
    check(microtime(true) - $t < 2, 'lange Zeilen bremsen nicht');
    // Klammer über zwei Zeilen: keine Spalten, der ganze Plan wörtlich
    $h = zeigen([e($heute, "Alpha 5 mg (1-0-0-0)\nBeta 600 mg (bei Bedarf,\nhöchstens 3x)")]);
    check(!str_contains($h, '<table') && str_contains($h, 'Beta 600 mg (bei Bedarf,<br />') && str_contains($h, 'Alpha 5 mg (1-0-0-0)'), 'nicht zeilenweise: wörtlich');
    // Stand sichtbar: alt, ohne Datum, nur so genau wie geliefert, mehrere
    check(!str_contains(zeigen([e($heute, PLAN)]), 'über ein Jahr alt') && str_contains(zeigen([e('2021-03-12', PLAN)]), 'über ein Jahr alt') && str_contains(zeigen([e('2021-03-12', PLAN)]), 'vom 12.03.2021'), 'alter Plan ist gekennzeichnet');
    check(str_contains(zeigen([['zeit' => ''] + e($heute, PLAN)]), 'laut T2med ohne Datum, gelesen'), 'ohne Datum');
    check(str_contains(zeigen([['zeit' => '2021-03'] + e($heute, PLAN)]), 'vom 03.2021,') && str_contains(zeigen([['zeit' => '2021'] + e($heute, PLAN)]), 'vom 2021,'), 'kein erfundener Tag');
    $h = zeigen([e($heute, 'A (1-0-0-0)'), e($heute, 'B (1-0-0-0)')]);
    check(str_contains($h, 'welcher gilt') && substr_count($h, 'laut T2med vom') === 2 && !str_contains(zeigen([e($heute, PLAN)]), 'welcher gilt'), 'zwei Pläne am selben Tag');
}

function test_plan_verschwunden_und_zweites_geraet(): void {
    [$env, $b, $rid] = akte_env();
    $m = marke($b->get(besuch($env, $rid))->body);
    fragen($b, $rid, $m);
    file_put_contents(abholen()[1], fertig(['plan' => [e(date('Y-m-d'), PLAN)]]));
    fragen($b, $rid, $m, 'stand');
    // In T2med gelöscht: der alte Plan verschwindet, und ein älterer wird nicht verleugnet, sondern beim nächsten Mal gesucht
    fragen($b, $rid, $m, 'neu');
    file_put_contents(abholen()[1], fertig(['ab' => date('Y-m-d', strtotime('-1 year')), 'plan' => [], 'impfungen' => []]));
    [, $d] = fragen($b, $rid, $m, 'stand');
    check(!str_contains($d['html'], 'Paracetamol') && str_contains($d['html'], 'steht nicht mehr in der Akte') && !str_contains($d['html'], '(Einträge vom ' . date('d.m.Y', strtotime('-10 years'))), 'verschwunden, mit dem wirklich gelesenen Zeitraum');
    fragen($b, $rid, $m, 'neu');
    [$a, $f] = abholen();
    check($a['nur_neues'] === false, 'danach wird alles gelesen');
    file_put_contents($f, fertig());
    fragen($b, $rid, $m, 'stand');
    // Ein anderes Gerät hat die Fehlermeldung schon abgeholt: ein Stand von vor Stunden gilt nicht als „fertig“
    [$h] = dateien('heute-');
    $k = substr(basename($h, '.json'), 6);
    $s = $env->users->secrets();
    $alt = json_decode($s->decrypt((string)file_get_contents($h), 'akte-heute:' . $k), true);
    file_put_contents($h, $s->encrypt((string)json_encode(['gelesen' => $alt['gelesen'] - 300] + $alt), 'akte-heute:' . $k));
    if (date('H:i') > '00:05') {
        [, $d] = fragen($b, $rid, $m, 'stand');
        check($d['stand'] === 'fehler' && str_contains($d['html'], 'unterbrochen') && str_contains($d['html'], 'Unten steht der Stand von'), 'Fehler auch am zweiten Gerät');
    }
    // Andere Nummer im Verzeichnis (falsch zugeordnet, berichtigt): nichts vom bisherigen Patienten
    Verzeichnis::speichern($rid, ['nummer' => '4712', 'vorname' => 'Max', 'nachname' => 'Müller-Test', 'geburt' => '01.04.1970'], 'patient', 'Test');
    [$st, $d] = fragen($b, $rid, $m);
    check($st === 404 && !isset($d['html']), 'neue Nummer: kein Testpatient, kein alter Inhalt');
}

function test_einstellung(): void {
    [$env, $con] = con_env(['t2med_akte' => ['an' => false, 'freigabe' => '', 'test' => ['4711']], 'letzte' => null]);
    AkteProbe::$ordner = $env->dir . '/probelesen'; Verzeichnis::$ordner = $env->dir . '/patienten';
    mkdir(AkteProbe::$ordner, 0700); mkdir(Verzeichnis::$ordner, 0700);
    Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Theo', 'nachname' => 'Test', 'geburt' => '01.04.1970'], 'patient', 'Test');
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $con);
    $h = $b->get('/verwaltung/t2med')->body;
    check(str_contains($h, 'id="akte-lesen"') && str_contains($h, 'Nur für Testpatienten') && str_contains($h, 'Nr. 4711: Test, Theo') && !preg_match('#name="an" value="1" checked#', $h), 'Karte zeigt Stand und den Namen zur Nummer');
    touch(AkteProbe::$ordner . '/heute-x.json');
    $post = static fn(array $p) => $b->post('/verwaltung/verbindungen', $p + ['aktion' => 't2med-akte', 'zurueck' => 't2med']);
    foreach ([['an' => '1'], ['an' => '1', 'freigabe' => date('Y-m-d', time() + 172800)], ['test' => 'Müller', 'erfunden' => '1'], ['test' => '4711'], ['test' => '1 2 3 4 5 6', 'erfunden' => '1'], ['freigabe' => '2026-02-31']] as $falsch)
        check($post($falsch)->status === 422 && anfragen_v($env) === [], 'angenommen: ' . json_encode($falsch));
    check($post(['test' => '04711, 12', 'erfunden' => '1'])->status === 303, 'speichern');
    $a = req_v($env);
    check(anfragen_v($env) === [] && $a['action'] === 't2med-akte' && $a['daten'] === ['an' => false, 'freigabe' => '', 'test' => ['4711', '12']] && dateien('heute-') === [], 'Auftrag; heute Gelesenes ist weg: ' . json_encode($a));
}

run_tests();
