<?php
declare(strict_types=1);
// Einrichtung → Übersichten: Löschfristen, KI und E-Mails aus der Auskunft der Module und den Einstellungen der Basis. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Backup, Overview};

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
    check(str_contains($r->body, 'Papierkorb &lt;b&gt;') && str_contains($r->body, '7 Tagen') && str_contains($r->body, 'nie gelöscht') && str_contains($r->body, '>fest<'), 'Löschfristen');
    check(str_contains($r->body, 'href="/beispiel/einstellungen#x"') && !preg_match('#Fremd</td>.*?href="/verwaltung/module"#s', strstr($r->body, 'ueb-tab', false) ? substr($r->body, strpos($r->body, 'ueb-tab'), 4000) : ''), 'Links nur ins eigene Modul');
    check(str_contains($r->body, 'Datensicherungen') && str_contains($r->body, '/verwaltung/sicherung#aufbewahrung'), 'Fristen der Basis');
    $k = $b->get('/verwaltung/uebersichten?ansicht=ki')->body;
    check(str_contains($k, 'Beispiel: Lesen') || str_contains($k, ': Lesen'), 'KI-Aufgabe');
    check(str_contains($k, '>nein<') && str_contains($k, '>ja, zugestimmt<') && str_contains($k, 'Einschalten') && str_contains($k, 'beispiel-7b'), 'KI: extern oder im Haus');
    $m = $b->get('/verwaltung/uebersichten?ansicht=mails')->body;
    check(str_contains($m, 'praxis@example.org') && str_contains($m, '>niemand<') && str_contains($m, 'Eintragen') && str_contains($m, 'Fehler bei der Datensicherung') && str_contains($m, 'kein E-Mail-Versand'), 'E-Mails mit fehlendem Empfänger');
    // Veraltete Angaben: die Seite fragt selbst neu und lädt genau einmal nach
    $ablage(['zeit' => time() - 9999, 'fehler' => '', 'items' => []]);
    $r = $b->get('/verwaltung/uebersichten');
    check(is_file($env->db->directory . '/anfragen/ueberblick.json') && str_contains((string)$r->header('Refresh'), 'neu=1'), 'neu gefragt');
    check($b->get('/verwaltung/uebersichten?neu=1')->header('Refresh') == '', 'keine Schleife');
    check(str_contains($r->body, 'Wird gerade geprüft: '), 'Modul ohne Auskunft wird genannt');
    check(str_contains($b->get('/verwaltung/einrichtung')->body, 'href="/verwaltung/uebersichten"'), 'Eintrag in der Seitenleiste');
}

run_tests();
