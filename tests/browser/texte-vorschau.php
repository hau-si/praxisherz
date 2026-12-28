<?php
declare(strict_types=1);
// Praxis → Texte und Signatur mit den mitgelieferten Texten als HTML-Dateien (für test_texte_seite.py): <Ordner>/liste.html, wahl.html, neu.html, fest.html
require dirname(__DIR__) . '/php/lib.php';

use Praxisherz\Core\{Texte, TexteSeite};

$t = new Texte((new Env())->db);
$t->uebernehmen(array_map(static fn($id) => ['id' => $id, 'auskunft' => ['texte' => ['liste' => null, 'signatur' => '']]], ['telefon', 'dokumente']));
$s = new TexteSeite($t, 'x', 'Praxis Dr. Beispiel', ['telefon', 'dokumente', 'karte', 'fragebogen'], '030 123456');
foreach (['liste' => ['', '', false], 'wahl' => ['', $t->laden()['liste'][0]['id'], false], 'neu' => ['sms', '', true], 'fest' => ['', 'fragebogen_sms', false]] as $name => [$weg, $id, $neu])
    file_put_contents($argv[1] . "/$name.html", '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="/assets/core.css"></head><body><main>'
        . $s->seite($weg, $id, $neu, null) . '</main><nav class="mnav"><a href="/x">Start</a></nav><script src="/assets/core.js"></script></body></html>');
