<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Akte probelesen“ (Einrichtung → T2med): Karte, Auftrag, einmaliges Anzeigen. Gelesen wird im root-Dienst (tests/core/test_akte_probe.py).
// Nur erfundene Personen.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\AkteProbe;

const EINGABE = ['nachname' => 'Müller-Test', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01', 'von' => '2026-01-01', 'bis' => '2026-12-31', 'testpatient' => '1'];
/** Nur die Meldung; „Installer“ allein steht auch im Menü (Suche). */
const NICHT_DA = 'Der Dienst zum Probelesen ist nicht eingerichtet';
const URL_PROBE = '/verwaltung/t2med/probelesen';

/** [Umgebung, Admin] mit eigenem flüchtigen Ordner; $da = Anmeldung bei T2med vorhanden. */
function probe_env(bool $da = true): array {
    [$env, $con] = con_env(['letzte' => null, 't2med_geraet' => ['client_id' => 'test', 'secret_gesetzt' => true, 'verbunden' => $da, 'seit' => time()]]);
    AkteProbe::$ordner = $env->dir . '/probelesen';
    mkdir(AkteProbe::$ordner, 0700);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $con);
    $b->get('/verwaltung/t2med');
    return [$env, $b, $con];
}

function dateien(string $art = ''): array { return glob(AkteProbe::$ordner . '/' . $art . '*') ?: []; }

/** Auftrag wie der Dienst abholen und ein Ergebnis hinlegen. */
function antworten(array $d): string {
    [$auftrag] = dateien('auftrag-');
    $ziel = str_replace('auftrag-', 'ergebnis-', $auftrag);
    unlink($auftrag);
    file_put_contents($ziel, json_encode($d));
    return $ziel;
}

function fertig(array $mehr = []): array {
    return $mehr + ['stand' => 'fertig', 'zeit' => time(), 'von' => '2026-01-01', 'bis' => '2026-12-31', 'eintraege' => 61, 'gezeigt' => 2, 'dokumente' => 3, 'weitere_seiten' => false, 'weitere_titel' => 0,
        'fragen' => [['frage' => 'Medikationsplan', 'zahl' => 1, 'zeit' => '2026-03-02T08:36:00+01:00', 'woerter' => [['Medikationsplan', 1]], 'titel' => [['Plan <i>neu</i>', 1]]],
            ['frage' => 'Impfungen', 'zahl' => 0, 'zeit' => '', 'woerter' => [], 'titel' => []]],
        'gruppen' => [['titel' => 'Plan <i>neu</i>', 'zahl' => 60, 'zeit' => '2026-03-02T08:36:00+01:00', 'texte' => [['zeit' => '2026-03-02', 'text' => '<script>alert(1)</script> Geheimtext', 'laenge' => 9000]]],
            ['titel' => 'Befund', 'zahl' => 1, 'zeit' => '', 'texte' => [['zeit' => '', 'text' => '', 'laenge' => 0]]]],
        'aufbau' => "Titel (Zahl):\n- Plan \"neu\" (60)", 'eingabe' => array_diff_key(EINGABE, ['testpatient' => 1])];
}

function test_karte_unter_einrichtung_t2med(): void {
    [, $b] = probe_env();
    $h = $b->get('/verwaltung/t2med')->body;
    check(str_contains($h, 'Akte probelesen</h2>') && str_contains($h, 'action="' . URL_PROBE . '"') && str_contains($h, 'name="testpatient" value="1" required') && str_contains($h, 'Anlage 2'), 'Karte, Formular, Pflichthaken oder Hinweis fehlt');
    check(str_contains($h, 'name="von" value="' . date('Y-m-d', strtotime('-12 months')) . '"') && str_contains($h, 'name="bis" value="' . date('Y-m-d') . '"'), 'Vorgabe letzte 12 Monate');
    check(!str_contains($h, 'Akte lesen</button>') || !preg_match('#<button[^>]* disabled[^>]*>(?:(?!</button>).)*Akte lesen</button>#s', $h), 'angemeldet: Knopf gesperrt');
    check(!str_contains($b->get('/verwaltung/t2med?reiter=gdt')->body, 'name="testpatient"'), 'nur im Reiter FHIR-Verbindung');
    [, $b] = probe_env(false);
    $h = $b->get('/verwaltung/t2med')->body;
    check(preg_match('#<button[^>]* disabled[^>]*>(?:(?!</button>).)*Akte lesen</button>#s', $h) === 1 && str_contains($h, 'fehlt die Anmeldung bei T2med'), 'ohne Anmeldung: Knopf gesperrt mit Weg dorthin');
}

function test_auftrag_und_einmaliges_anzeigen(): void {
    [$env, $b] = probe_env();
    $r = $b->post(URL_PROBE, EINGABE);
    check($r->status === 303 && $r->header('Location') === URL_PROBE, 'nach dem Absenden: Adresse ohne Angaben');
    check(count(dateien()) === 1 && substr(sprintf('%o', fileperms(dateien()[0])), -3) === '600', 'genau ein Auftrag, nur für ph-core');
    check(json_decode((string)file_get_contents(dateien()[0]), true) === ['testpatient' => true] + EINGABE || json_decode((string)file_get_contents(dateien()[0]), true) == ['testpatient' => true] + EINGABE, 'Auftrag');
    check(anfragen_v($env) === [], 'kein Auftrag mit Namen auf der Festplatte');
    $r = $b->get(URL_PROBE);
    check($r->header('Refresh') === '2' && str_contains($r->body, 'wird gelesen'), 'Seite wartet');
    $f = antworten(['stand' => 'laeuft']);
    check($b->get(URL_PROBE)->header('Refresh') === '2' && is_file($f), 'Dienst liest noch');
    file_put_contents($f, json_encode(fertig()));
    $r = $b->get(URL_PROBE);
    check(dateien() === [], 'Ergebnis nach dem ersten Anzeigen nicht gelöscht');
    check($r->header('Refresh') === null && $r->header('Cache-Control') === 'no-store', 'nicht im Zwischenspeicher des Browsers');
    $h = $r->body;
    check(preg_match('#Medikationsplan:</strong> <span class="tag ok">gefunden<#', $h) === 1 && preg_match('#Impfungen:</strong> <span class="tag opt">nicht gefunden<#', $h) === 1, 'Antwort auf die beiden Fragen');
    check(!str_contains($h, '<script>alert') && !str_contains($h, '<i>neu') && str_contains($h, '&lt;script&gt;alert(1)&lt;/script&gt; Geheimtext'), 'Text aus der Akte nur als reiner Text');
    foreach (['61 Einträge', '3 Verweise auf Dokumente', '60 · 02.03.2026', 'von 9.000 Zeichen', 'Texte stehen nur bei 2 von 61', '59 Einträge ohne Text gezeigt', 'data-copy="Titel (Zahl):'] as $t) check(str_contains($h, $t), "Anzeige: $t");
    check(str_contains($h, 'data-stelle-neu'), 'nach dem Absenden oben beim Ergebnis anfangen, nicht am Formular darunter');
    check(str_contains($h, 'name="nachname" value="Müller-Test"'), 'Eingabe für „Noch einmal lesen“ übernommen');
    preg_match('#data-copy="([^"]*)"#', $h, $m);
    check(!str_contains($m[1], 'Geheimtext'), 'Aufbau ohne Texte');
    $h = $b->get(URL_PROBE)->body;
    check(!str_contains($h, 'Geheimtext') && str_contains($h, 'nur einmal gezeigt'), 'zweiter Aufruf zeigt nichts mehr');
    // Nichts davon bleibt in Datenbank oder Protokoll; das Protokoll sagt nur, dass gelesen wurde
    $spur = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($env->dir, FilesystemIterator::SKIP_DOTS)) as $d) $spur .= (string)file_get_contents((string)$d);
    check(str_contains($spur, 't2med-akte-probelesen') && !str_contains($spur, 'ller-Test') && !str_contains($spur, 'Geheimtext') && !str_contains($spur, '1970-04-01'), 'Spuren in Datenbank oder Protokoll');
}

function test_nur_wer_gelesen_hat_sieht_das_ergebnis(): void {
    [$env, $b, $con] = probe_env();
    [$bert] = [new Browser($env)];
    [, $secret] = $env->user('bert', true, otp: true);
    $bert->post('/anmelden', ['login' => 'bert', 'password' => 'Wiesen-Blume-Fahrrad-7']); $bert->follow(); $bert->post('/anmelden/code', ['code' => code_now($secret)]);
    $bert->web = fn() => $bert->defaultWeb(null, null, $con);
    $b->post(URL_PROBE, EINGABE);
    antworten(fertig());
    check(!str_contains($bert->get(URL_PROBE)->body, 'Geheimtext') && count(dateien()) === 1, 'anderer Admin sieht oder löscht das Ergebnis');
    check(str_contains($b->get(URL_PROBE)->body, 'Geheimtext'), 'eigenes Ergebnis fehlt');
}

function test_eingabe_wird_geprueft(): void {
    [, $b] = probe_env();
    foreach ([['testpatient' => ''], ['nachname' => ' '], ['vorname' => ''], ['geburtsdatum' => '1970-02-31'], ['von' => ''], ['von' => '2027-01-01']] as $falsch) {
        $r = $b->post(URL_PROBE, $falsch + EINGABE);
        check($r->status === 422 && str_contains($r->body, 'class="error"') && str_contains($r->body, 'action="' . URL_PROBE . '"') && dateien() === [], 'angenommen: ' . json_encode($falsch));
    }
    rmdir(AkteProbe::$ordner);
    $r = $b->post(URL_PROBE, EINGABE);
    check($r->status === 503 && str_contains($r->body, NICHT_DA), 'ohne Ordner (Installer noch nicht gelaufen)');
}

function test_dienst_liest_noch_etwas_anderes(): void {
    [, $b] = probe_env();
    $fremd = AkteProbe::$ordner . '/ergebnis-' . str_repeat('a', 32) . '.json';
    $b->post(URL_PROBE, EINGABE);
    touch(dateien('auftrag-')[0], time() - 90);
    file_put_contents($fremd, json_encode(['zeit' => time(), 'stand' => 'laeuft']));
    touch($fremd, time() - 90);
    $r = $b->get(URL_PROBE);
    check($r->header('Refresh') === '2' && str_contains($r->body, 'Ein anderes Lesen läuft noch') && !str_contains($r->body, NICHT_DA) && count(dateien('auftrag-')) === 1, 'zweiter Auftrag wartet, solange der Dienst liest');
    touch($fremd, time() - 300);
    check(str_contains($b->get(URL_PROBE)->body, NICHT_DA) && dateien('auftrag-') === [], 'eine alte Marke hält nicht auf');
    unlink($fremd);
    // Dieselbe Person schickt während des Lesens noch einmal ab
    $b->post(URL_PROBE, EINGABE);
    $f = antworten(['stand' => 'laeuft']);
    $b->post(URL_PROBE, EINGABE);
    touch(dateien('auftrag-')[0], time() - 90);
    $r = $b->get(URL_PROBE);
    check($r->header('Refresh') === '2' && !str_contains($r->body, NICHT_DA) && count(dateien('auftrag-')) === 1, 'erneutes Absenden während des Lesens');
    file_put_contents($f, json_encode(fertig()));          // Ergebnis des ersten Lesens: nicht zeigen, das zweite steht noch aus
    touch(dateien('auftrag-')[0]);
    check(!str_contains($b->get(URL_PROBE)->body, 'Geheimtext') && is_file($f), 'überholtes Ergebnis gezeigt');
    file_put_contents($f, json_encode(fertig()));
    touch(dateien('auftrag-')[0], time() - 90);
    check(str_contains($b->get(URL_PROBE)->body, NICHT_DA) && dateien() === [], 'nach dem Aufgeben bleibt auch das überholte Ergebnis nicht liegen');
}

function test_anzeige_ohne_echten_fund(): void {
    $frage = static fn(array $mehr): string => AkteProbe::ergebnis(['fragen' => [$mehr + ['frage' => 'Medikationsplan', 'zahl' => 0, 'zeit' => '', 'woerter' => [], 'titel' => [], 'dokumente' => 0, 'dokumentnamen' => [], 'neben' => null]]] + fertig(['ohne_namen' => 1]));
    $h = $frage(['neben' => ['wort' => 'Medikation', 'zahl' => 1, 'dokumente' => 0, 'titel' => [['Notiz', 1]]]]);
    check(str_contains($h, '<span class="tag opt">nicht gefunden<') && str_contains($h, 'Nur das Wort „Medikation“ kommt vor: 1 Eintrag<') && !str_contains($h, 'gefunden</span></p><p>1 Eintrag'), 'Nebenwort ist kein Fund');
    $h = $frage(['dokumente' => 1, 'dokumentnamen' => [['Medikationsplan <b>.pdf', 1]]]);
    check(str_contains($h, '<span class="tag warn">nur als Dokument<') && str_contains($h, '1 Dokument<') && str_contains($h, 'Medikationsplan &lt;b&gt;.pdf'), 'Fund nur im Namen eines Dokuments');
    $h = $frage([]);
    check(str_contains($h, 'in Titel, Text und Dokumentnamen nicht vor') && str_contains($h, 'nicht nach dem Inhalt (1 ohne Namen)'), 'Grenze der Suche genannt');
}

function test_dienst_antwortet_nicht_und_altes_ergebnis(): void {
    [, $b] = probe_env();
    $b->post(URL_PROBE, EINGABE);
    touch(dateien()[0], time() - 120);
    $r = $b->get(URL_PROBE);
    check(str_contains($r->body, NICHT_DA) && dateien() === [] && $r->header('Refresh') === null, 'Dienst fehlt: Meldung statt endlosem Warten, Auftrag gelöscht');
    $b->post(URL_PROBE, EINGABE);
    touch(antworten(['stand' => 'laeuft']), time() - 300);
    check(str_contains($b->get(URL_PROBE)->body, 'unterbrochen') && dateien() === [], 'abgebrochenes Lesen');
    $b->post(URL_PROBE, EINGABE);
    touch(antworten(fertig()), time() - 700);
    check(!str_contains($b->get(URL_PROBE)->body, 'Geheimtext') && dateien() === [], 'nach 10 Minuten nicht mehr zeigen');
    $b->post(URL_PROBE, EINGABE);
    antworten(['stand' => 'fehler', 'meldung' => 'T2med kennt das <b>Lesen</b> nicht.', 'eingabe' => array_diff_key(EINGABE, ['testpatient' => 1])]);
    $h = $b->get(URL_PROBE)->body;
    check(str_contains($h, '&lt;b&gt;Lesen') && str_contains($h, 'value="Müller-Test"') && dateien() === [], 'Fehler des Dienstes mit erhaltener Eingabe');
    $b->post(URL_PROBE, EINGABE);
    file_put_contents(antworten(fertig()), 'kein json');
    check(str_contains($b->get(URL_PROBE)->body, 'nicht lesbar') && dateien() === [], 'unlesbares Ergebnis');
}

run_tests();
