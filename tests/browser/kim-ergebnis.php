<?php
declare(strict_types=1);
// Gemeinsam für tests/php/kim_kontakt.php und test_kim_suche.py: Suche im KIM-Verzeichnis ohne Konnektor. Statt des root-Diensts beantwortet kim_ergebnis() den Auftrag.
use Praxisherz\Core\{Connections, KimSuche};

function kim_an(string $ordner): void {
    foreach ([$ordner, $ordner . '/stand'] as $o) if (!is_dir($o)) mkdir($o, 0700, true);
    KimSuche::$ordner = $ordner;
    Connections::$state = $ordner . '/stand';
    if (!is_file($ordner . '/stand/status.json')) file_put_contents($ordner . '/stand/status.json', '{"kim_suche": true}');
}

function kim_aus(): void { file_put_contents(Connections::$state . '/status.json', '{}'); }

/** Ergebnis so ablegen, wie es der Dienst tut (core/lib/praxisherz/kim_suche.py); der Auftrag verschwindet dabei. */
function kim_ergebnis(string $nummer, array $treffer, array $mehr = []): array {
    $auftrag = glob(KimSuche::$ordner . '/auftrag-*-' . $nummer . '.json')[0] ?? null;
    if ($auftrag === null) throw new RuntimeException('Kein Auftrag ' . $nummer);
    $frage = json_decode((string)file_get_contents($auftrag), true);
    file_put_contents(str_replace('/auftrag-', '/ergebnis-', $auftrag), json_encode($mehr + ['zeit' => time(), 'stand' => 'fertig', 'treffer' => $treffer, 'mehr' => false, 'satz' => '']));
    unlink($auftrag);
    return $frage;
}

/** Vorschau-Server: beantwortet wartende Aufträge aus einem kleinen erfundenen Verzeichnis, sobald die Seite nachfragt (also erst bei der zweiten Anfrage). */
function kim_vorschau(): void {
    $alle = [
        ['name' => 'Seniorenheim Beispiel gGmbH', 'strasse' => 'Parkweg 1', 'plz' => '12345', 'ort' => 'Musterstadt', 'art' => 'einrichtung', 'fach' => 'Pflege',
            'kim' => [['adresse' => 'seniorenheim-beispiel@beispiel.kim.telematik', 'zusatz' => ''], ['adresse' => 'verordnung@beispiel.kim.telematik', 'zusatz' => 'nur für bestimmte Anwendungen']]],
        ['name' => 'Praxis Dr. Muster', 'strasse' => 'Hauptstr. 5', 'plz' => '12345', 'ort' => 'Musterstadt', 'art' => 'einrichtung', 'fach' => 'Arztpraxis', 'kim' => [['adresse' => 'praxis@beispiel.kim.telematik', 'zusatz' => '']]],
        ['name' => 'Apotheke Muster', 'strasse' => 'Marktplatz 3', 'plz' => '12345', 'ort' => 'Musterstadt', 'art' => 'einrichtung', 'fach' => 'Apotheke', 'kim' => [['adresse' => 'apotheke@beispiel.kim.telematik', 'zusatz' => '']]],
    ];
    foreach (glob(KimSuche::$ordner . '/auftrag-*.json') ?: [] as $f) {
        $frage = (array)json_decode((string)@file_get_contents($f), true);
        $nummer = substr(basename($f, '.json'), -32);
        if (($frage['name'] ?? '') === 'Störung') { kim_ergebnis($nummer, [], ['stand' => 'fehler', 'satz' => 'Der Konnektor antwortet nicht.']); continue; }
        $passt = static fn(array $t): bool => isset($frage['kim']) ? in_array($frage['kim'], array_column($t['kim'], 'adresse'), true)
            : !array_filter(explode(' ', mb_strtolower($frage['name'])), static fn(string $w): bool => !str_contains(mb_strtolower($t['name']), $w)) && str_contains(mb_strtolower($t['ort']), mb_strtolower($frage['ort']));
        kim_ergebnis($nummer, array_values(array_filter($alle, $passt)));
    }
}
