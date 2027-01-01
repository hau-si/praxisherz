<?php
declare(strict_types=1);
// Einrichtung → Übersichten: Löschfristen, KI und E-Mails aus der Auskunft der Module und den Einstellungen der Basis. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Backup, Overview, PraxisInternet};

function test_uebersichten(): void {
    [$env, $con] = con_env();
    Overview::$state = $env->dir . '/ueberblick'; mkdir(Overview::$state);
    $ablage = fn(array $d) => file_put_contents(Overview::$state . '/beispiel.json', json_encode($d));
    foreach ($env->modules->all() as $id => $m) if (!empty($m['setup']['overview'])) file_put_contents(Overview::$state . "/$id.json", json_encode(['zeit' => time(), 'items' => [], 'auskunft' => []]));
    $ablage(['zeit' => time(), 'fehler' => '', 'items' => [], 'auskunft' => [
        'fristen' => [['was' => 'Papierkorb <b>', 'nach' => '7 Tagen', 'link' => ''], ['was' => 'Verlauf', 'nach' => '', 'link' => '/beispiel/einstellungen#x'], ['was' => 'Fremd', 'nach' => '1 Tag', 'link' => '/verwaltung/module']],
        'ki' => [['aufgabe' => 'Lesen', 'anbieter' => 'KI-Rechner', 'modell' => 'beispiel-7b', 'extern' => false, 'an' => true, 'grund' => '', 'link' => ''],
            ['aufgabe' => 'Schreiben', 'anbieter' => 'Extern AG', 'modell' => '', 'extern' => true, 'an' => true, 'grund' => '', 'link' => '/beispiel/ki'],
            ['aufgabe' => 'Sortieren', 'anbieter' => '', 'modell' => '', 'extern' => null, 'an' => false, 'grund' => '', 'link' => '/beispiel/ki']],
        'mails' => [['was' => 'Warnung', 'an' => ['praxis@example.org'], 'noetig' => true, 'hinweis' => '', 'link' => ''], ['was' => 'Ohne', 'an' => [], 'noetig' => true, 'hinweis' => '', 'link' => '/beispiel/mail']]]]);
    Backup::$state = $env->dir . '/sicherung'; mkdir(Backup::$state);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $con, new Backup($env->db, $env->modules), null);
    $r = $b->get('/verwaltung/uebersichten');
    check($r->status === 200 && $r->header('Refresh') == '', 'frische Angaben: kein Nachladen (' . $r->status . ')');
    check(str_contains($r->body, 'Papierkorb &lt;b&gt;') && str_contains($r->body, '7 Tagen') && str_contains($r->body, 'nie gelöscht') && str_contains($r->body, 'Feste Fristen ('), 'Löschfristen');
    check(str_contains($r->body, 'href="/beispiel/einstellungen#x"') && !preg_match('#Fremd</div><div class="fr-wahl"><span class="fr-wert">1 Tag</span><a#', $r->body) && str_contains($r->body, 'Fremd</div>'), 'Links nur ins eigene Modul');
    check(str_contains($r->body, 'Datensicherungen') && str_contains($r->body, '/verwaltung/sicherung#aufbewahrung'), 'Fristen der Basis');
    check(str_contains($r->body, '7 Tage, höchstens 50 MB') && str_contains($r->body, 'Kopie der Moduldaten vor einem Update'), 'Systemprotokoll und Kopien vor Updates');
    check(str_contains($r->body, 'Protokoll der Mitarbeiterkarten') && str_contains($r->body, 'Aufträge an die PCs'), 'Karten und Aufträge an die PCs');
    check(!str_contains($r->body, 'Dokumentation der Hausbesuche'), 'Hausbesuche nie benutzt: keine Zeile');
    touch($env->config->dataDir . '/hausbesuche.sqlite');
    check(str_contains(preg_replace('/\s+/', ' ', $h = $b->get('/verwaltung/uebersichten')->body), 'Dokumentation der Hausbesuche') && str_contains($h, '90 Tage') && str_contains($h, '30 Tage'), 'Hausbesuche und ihre Dokumentation haben eigene Fristen');
    $k = $b->get('/verwaltung/uebersichten?ansicht=ki')->body;
    check(str_contains($k, 'Beispiel: Lesen') || str_contains($k, ': Lesen'), 'KI-Aufgabe');
    check(str_contains($k, '>nein<') && str_contains($k, '>ja, zugestimmt<') && str_contains($k, 'Einschalten') && str_contains($k, 'beispiel-7b'), 'KI: extern oder im Haus');
    $m = $b->get('/verwaltung/uebersichten?ansicht=mails')->body;
    check(str_contains($m, 'praxis@example.org') && str_contains($m, '>niemand<') && str_contains($m, 'Eintragen') && str_contains($m, 'Fehler bei der Datensicherung') && str_contains($m, 'kein E-Mail-Versand'), 'E-Mails mit fehlendem Empfänger');
    // Veraltete Angaben: die Seite fragt selbst neu und lädt genau einmal nach
    $ablage(['zeit' => time() - 9999, 'fehler' => '', 'items' => []]);
    $r = $b->get('/verwaltung/uebersichten');
    check(is_file($env->db->directory . '/anfragen/ueberblick.json') && $r->header('Refresh') === null && str_contains($r->body, ' data-nachladen>'), 'neu gefragt; nachgeladen wird im Browser, damit keine Auswahl verloren geht');
    check(str_contains((string)$b->get('/verwaltung/uebersichten?ansicht=ki')->header('Refresh'), 'neu=1'), 'ohne Formular lädt die Seite selbst neu');
    check($b->get('/verwaltung/uebersichten?neu=1')->header('Refresh') == '', 'keine Schleife');
    check(str_contains($r->body, 'Wird gerade geprüft: '), 'Modul ohne Auskunft wird genannt');
    check(str_contains($b->get('/verwaltung/einrichtung')->body, 'href="/verwaltung/uebersichten"'), 'Eintrag in der Seitenleiste');
}

function test_internetadressen(): void {
    [$env, $con] = con_env();
    Overview::$state = $env->dir . '/ueberblick'; mkdir(Overview::$state);
    $ids = array_keys(array_filter($env->modules->all(), fn($m) => !empty($m['setup']['overview'])));
    $ablage = function (?array $internet) use ($ids): void {
        foreach ($ids as $i => $id) file_put_contents(Overview::$state . "/$id.json", json_encode(['zeit' => time(), 'items' => [], 'auskunft' => $internet === null ? null : ['internet' => $i === 0 ? $internet : []]]));
    };
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $con);
    $laden = fn() => (new PraxisInternet($env->db))->laden();
    // Ohne Auskunft: nichts übernehmen, aber neu fragen
    $ablage(null);
    $b->get('/verwaltung/praxis?bereich=internet');
    check($env->db->setting('praxis.internet') === null && is_file($env->db->directory . '/anfragen/ueberblick.json'), 'wartet auf die Auskunft');
    $ablage(['termin' => 'https://termine.example.org/a', 'impressum' => 'javascript:alert(1)']);
    // Ein Modul liefert nie eine Auskunft: Die anderen werden trotzdem übernommen, schon beim Öffnen der Startseite; es folgt später und füllt nur Leeres
    $letztes = end($ids);
    if (count($ids) < 2) throw new RuntimeException('Test braucht zwei Module');
    file_put_contents(Overview::$state . "/$letztes.json", json_encode(['zeit' => time(), 'items' => [], 'auskunft' => null]));
    $b->get('/');
    check($laden()['termin'] === 'https://termine.example.org/a' && (new PraxisInternet($env->db))->offen(), 'Ausfall eines Moduls hält die anderen nicht auf');
    file_put_contents(Overview::$state . "/$letztes.json", json_encode(['zeit' => time(), 'items' => [], 'auskunft' => ['internet' => ['termin' => 'https://termine.example.org/b', 'datenschutz' => 'https://praxis.example.org/ds']]]));
    $b->get('/');
    check($laden()['termin'] === 'https://termine.example.org/a' && $laden()['datenschutz'] === 'https://praxis.example.org/ds', 'spätes Modul füllt nur leere Felder');
    $ablage(['termin' => 'https://termine.example.org/a', 'impressum' => 'javascript:alert(1)']);
    $s = $b->get('/verwaltung/praxis?bereich=internet')->body;
    check($laden() === ['homepage' => '', 'impressum' => '', 'datenschutz' => 'https://praxis.example.org/ds', 'termin' => 'https://termine.example.org/a'], 'vorhandener Eintrag einmal übernommen, Ungültiges nicht');
    check(str_contains($s, 'value="https://termine.example.org/a"') && !str_contains($s, 'abweichend'), 'steht im Formular');
    $r = $b->post('/verwaltung/praxis', ['aktion' => 'internet', 'homepage' => 'praxis.example.org', 'impressum' => '', 'datenschutz' => '', 'termin' => 'https://termine.example.org/neu']);
    check($r->status === 200 && $laden()['homepage'] === 'https://praxis.example.org' && str_contains($r->body, 'abweichend') && str_contains($r->body, 'https://termine.example.org/a'), 'gespeichert, abweichendes Modul wird genannt');
    foreach (['http://praxis.example.org', 'https://praxis.example.org/"><b>', 'javascript:alert(1)'] as $falsch) {
        $r = $b->post('/verwaltung/praxis', ['aktion' => 'internet', 'homepage' => $falsch]);
        check($r->status === 422 && str_contains($r->body, htmlspecialchars($falsch, ENT_QUOTES)), 'abgelehnt, Eingabe bleibt: ' . $falsch);
    }
    check($laden()['termin'] === 'https://termine.example.org/neu', 'nach Fehlern unverändert');
    $ablage(['impressum' => 'https://praxis.example.org/impressum/']);
    $b->get('/');
    check($laden()['impressum'] === '' && !(new PraxisInternet($env->db))->offen(), 'nach dem Speichern keine Übernahme mehr');
}

run_tests();
