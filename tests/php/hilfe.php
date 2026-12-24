<?php
declare(strict_types=1);
// Anleitungen im Programm (/hilfe/…): gleiche Fassung wie docs/, vollständig dargestellt; Empfehlungen der Seite KI-Anbieter passen zur Anleitung.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require __DIR__ . '/verbindungen_hilfe.php';

use Praxisherz\Core\{Hilfe, KiSeite};

function test_anleitung_gleich_und_vollstaendig(): void {
    $wurzel = dirname(__DIR__, 2);
    $text = (string)file_get_contents($wurzel . '/docs/KI-SERVER.md');
    check($text !== '' && $text === file_get_contents($wurzel . '/core/hilfe/ki-server.md'), 'docs/KI-SERVER.md und core/hilfe/ki-server.md sind nicht gleich – bitte kopieren');
    $h = Hilfe::seite('ki-server');
    preg_match_all('/^```bash\n(.*?)\n```$/ms', $text, $b);
    check(count($b[1]) > 20 && substr_count($text, '```') === 2 * count($b[1]), 'jeder Befehlskasten ist mit bash gekennzeichnet');
    foreach ($b[1] as $befehl) {
        check(substr_count($h, '<code>' . htmlspecialchars($befehl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code>') >= 1, 'Befehl fehlt oder ist verändert: ' . $befehl);
        check(!preg_match('/^[$#] /', $befehl), 'Befehl ohne Eingabezeichen: ' . $befehl);
    }
    $rest = html_entity_decode(strip_tags((string)preg_replace('#<pre.*?</pre>#s', '', $h)), ENT_QUOTES, 'UTF-8');
    check(!str_contains($rest, '**') && !str_contains($rest, '`') && !str_contains($rest, '](') && !str_contains($rest, '|---'), 'Auszeichnung blieb als Text stehen');
    preg_match_all('/href="#([^"]+)"/', $h, $m);
    check(count($m[1]) >= 6, 'Inhalt mit Verweisen');
    foreach ($m[1] as $ziel) check(substr_count($h, 'id="' . $ziel . '"') === 1, 'Sprungmarke fehlt: ' . $ziel);
    preg_match_all('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', $text, $ip);
    foreach ($ip[0] as $a) check(str_starts_with($a, '192.0.2.') || in_array($a, ['0.0.0.0', '127.0.0.1'], true), 'Adresse nicht aus dem Beispielnetz: ' . $a);
}

function test_darstellung_maskiert(): void {
    $h = Hilfe::html("# T\n\nVor <b>x</b> & `<i>`\n\n## A & B\n\n- eins\n- **zwei**\n\n2. weiter\n\n| K | L |\n|---|---|\n| `a` | <u> |\n\n```bash\necho \"<x>\"\n```\n");
    check(!str_contains($h, '<b>') && !str_contains($h, '<i>') && !str_contains($h, '<u>') && !str_contains($h, '<x>'), 'Text nicht maskiert');
    check(str_contains($h, '<ul><li>eins</li><li><strong>zwei</strong></li></ul><ol start="2"><li>weiter</li></ol>') && str_contains($h, '<th>K</th><th>L</th></tr></thead><tbody><tr><td><code>a</code></td>'), 'Listen und Tabelle: ' . $h);
}

function test_empfehlungen(): void {
    $text = (string)file_get_contents(dirname(__DIR__, 2) . '/docs/KI-SERVER.md');
    foreach (KiSeite::KARTEN as [$karte, $modell, $getestet, $ton]) {
        check(preg_match('/^\| ' . preg_quote($karte, '/') . ' \|.*`' . preg_quote($modell, '/') . '` \| ' . preg_quote($ton, '/') . ' \| ' . ($getestet ? '\*\*In der Praxis getestet\*\*' : 'Nicht selbst getestet') . ' \|$/m', $text) === 1, 'Anleitung nennt für ' . $karte . ' etwas anderes');
        check(isset(KiSeite::LOKAL_TEXT[$modell]), 'Vorschlag fehlt: ' . $modell);
    }
    check(array_sum(array_column(KiSeite::KARTEN, 2)) === 1, 'getestet ist nur eine Lösung');
    foreach (KiSeite::ARTEN as $k => $t) if ($k === 'lokal') check(str_contains($text, $t), 'Art heißt in der Anleitung anders');
    // Beschriftungen, die die Anleitung nennt, gibt es auf der Seite
    [$env, $c] = con_env(['ki' => ['anbieter' => [
        ['id' => 'a1b2c3d4', 'name' => 'Texte', 'art' => 'lokal', 'url' => 'http://192.0.2.20:11434/v1', 'extern' => false, 'modell' => 'gemma4:12b-it-qat'],
        ['id' => '0a0a0a0a', 'name' => 'Fern', 'art' => 'openai', 'extern' => true, 'modell' => 'gpt-4.1']], 'vorrang' => []]]);
    [$b] = admin_browser($env);
    $b->web = fn() => $b->defaultWeb(null, null, $c);
    $s = $b->get('/verwaltung/verbindungen?v=ki')->body;
    foreach (['KI-Anbieter hinzufügen', 'Modell für Texte', 'Modell für Aufnahmen', 'Gleichzeitige Anfragen', 'Denkmodus', 'Wann läuft der eigene Server?', 'Nur zu den Praxiszeiten', 'MAC-Adresse zum Wecken', 'Ersatz bei Ausfall', 'Verbindung prüfen', 'API-Schlüssel'] as $t)
        check(str_contains($s, $t) && str_contains($text, $t), 'Beschriftung stimmt nicht mehr: ' . $t);
    check(str_contains($s, 'datalist id="ki-lokal-text"><option value="gemma4:12b-it-qat"') && str_contains($s, 'list="ki-lokal-text"'), 'Vorschläge für den eigenen Server');
    // Hinweis: beim neuen Eintrag offen, beim eigenen Server zu, bei anderen Arten versteckt (core.js schaltet um)
    check(substr_count($s, 'data-ki-art="lokal"') === 3 && substr_count($s, 'data-ki-art="lokal" open>') === 1 && substr_count($s, 'data-ki-art="lokal" hidden>') === 1 && substr_count($s, 'href="/hilfe/ki-server"') === 3, 'Hinweis zu Karte und Modell');
    check(str_contains($s, 'nicht selbst getestet'), 'Ungetestetes gekennzeichnet');
    $r = $b->get('/hilfe/ki-server');
    check($r->status === 200 && str_contains($r->body, 'Eigener KI-Server in der Praxis') && str_contains($r->body, 'data-copy="nvidia-smi"'), 'Anleitung im Programm');
}

run_tests();
