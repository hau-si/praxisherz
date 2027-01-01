<?php
declare(strict_types=1);
// Modul tasks: Scannen von Packungen (PZN, Ablaufdatum, Charge aus dem Code), Merken je Code, „Ersetzt“ per Scan und Bestellartikel
// über das eigene Etikett oder den Strichcode der Packung. Nur erfundene Nummern (Prüfziffern berechnet).
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzTasks\{Bestellung, Scan, Speicher, Vorrat};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-scan-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$GS = "\x1d";

// Prüfziffern
check(Scan::pznGueltig('01234562') && !Scan::pznGueltig('01234563') && Scan::gtinGueltig('04150012345623') && !Scan::gtinGueltig('04150012345624'), 'Prüfziffern PZN und GTIN');

// GS1 mit Trennzeichen: GTIN mit eingebetteter PZN, Seriennummer, Charge, Ablauf; Reihenfolge beliebig
$s = Scan::lesen('010415001234562321SN123456' . $GS . '10AB12C' . $GS . '17270131');
check($s && $s['schluessel'] === 'pzn:01234562' && $s['gtin'] === '04150012345623' && $s['ablauf'] === '2027-01-31' && $s['charge'] === 'AB12C' && !$s['unsicher']
    && $s['text'] === 'PZN 01234562 · Ablauf 31.01.2027 · Charge AB12C', 'GS1 mit Trennzeichen: ' . json_encode($s));
$s = Scan::lesen(']d2010415001234562317280200' . '10LOT9' . $GS . '21XYZ');
check($s && $s['ablauf'] === '2028-02-29' && $s['charge'] === 'LOT9' && !$s['unsicher'], 'Tag 00 = Monatsende, Kennung ]d2');
// Sichtbare Ersatzzeichen aus dem Browser (␝) und was manche Scanner schicken
foreach (['␝', '↔', '<GS>'] as $t) {
    $s = Scan::lesen('010415001234562310AB12C' . $t . '17270131');
    check($s && $s['charge'] === 'AB12C' && $s['ablauf'] === '2027-01-31' && !$s['unsicher'], 'Trenner ' . $t);
}
// Ohne Trennzeichen: Charge am Ende ist eindeutig; folgt noch etwas, wird geraten und gewarnt
$s = Scan::lesen('01041500123456231727013110AB12C');
check($s && $s['charge'] === 'AB12C' && $s['ablauf'] === '2027-01-31' && !$s['unsicher'], 'ohne Trenner, Charge am Ende');
$s = Scan::lesen('010415001234562310AB12C17270131');
check($s && $s['unsicher'] && $s['schluessel'] === 'pzn:01234562', 'ohne Trenner mitten im Code: unsicher');
// Medizinprodukt: GTIN ohne PZN
$s = Scan::lesen('0104012345000016' . '17261231' . '10M77');
check($s && $s['schluessel'] === 'gtin:04012345000016' && $s['pzn'] === '' && $s['ablauf'] === '2026-12-31' && $s['text'] === 'Artikelnummer 4012345000016 · Ablauf 31.12.2026 · Charge M77', 'Medizinprodukt mit GTIN');
check(Scan::lesen('010415001234562417270131') === null && Scan::lesen('010415001234562317271331') === null, 'falsche Prüfziffer und unmögliches Datum abgelehnt');

// IFA-Format
$s = Scan::lesen("[)>\x1e06{$GS}9N110123456212{$GS}1TCH-7{$GS}D270600{$GS}S12345\x1e\x04");
check($s && $s['schluessel'] === 'pzn:01234562' && $s['charge'] === 'CH-7' && $s['ablauf'] === '2027-06-30', 'IFA-Format: ' . json_encode($s));
$s = Scan::lesen('[)>␞06␝9N110123456212␝1TCH-7␝D270600␝S12345␞␄');
check($s && $s['ablauf'] === '2027-06-30' && $s['charge'] === 'CH-7', 'IFA-Format mit sichtbaren Trennern');

// Strichcodes: PZN, EAN, anderer Code; gelesene Kennung wieder lesbar
check(Scan::lesen('-01234562')['schluessel'] === 'pzn:01234562' && Scan::lesen('1234562')['schluessel'] === 'pzn:01234562' && Scan::lesen('-01234563') === null, 'PZN-Strichcode');
check(Scan::lesen('4012345000016')['schluessel'] === 'gtin:04012345000016' && Scan::lesen('4150012345623')['schluessel'] === 'pzn:01234562', 'EAN, auch mit PZN darin');
check(Scan::lesen('REF 4711-A')['schluessel'] === 'code:REF 4711-A' && Scan::lesen('ab') === null && Scan::lesen(str_repeat('x', 400)) === null && Scan::lesen(['x']) === null && Scan::lesen("\xff\xfe") === null, 'anderer Code und Unlesbares');
check(Scan::schluessel('pzn:01234562') === 'pzn:01234562' && Scan::schluessel('gtin:04012345000016') === 'gtin:04012345000016' && Scan::schluessel('code:REF 4711-A') === 'code:REF 4711-A' && Scan::schluessel('') === ''
    && Scan::schluessel('pzn:01234563') === null, 'Kennung bleibt Kennung');
// Eigenes Etikett; fremde Adressen nicht
$s = Scan::lesen('https://praxis.example.org/tasks/bestellung?artikel=12');
check($s && $s['artikel'] === 12 && Scan::lesen('https://praxis.example.org/tasks/geraete?geraet=3') === null && Scan::schluessel('https://praxis.example.org/tasks/bestellung?artikel=12') === null, 'eigenes Etikett');

// ---- Vorrat: Code speichern, Ablauf und Charge aus dem Code, Merken, Ersetzen -------------------------------------------------------
[$koffer, $schrank] = array_map('intval', array_column(Vorrat::orte(), 'id'));
$lief = Bestellung::lieferantSpeichern(0, ['name' => 'Lager Example']);
$art = Bestellung::artikelSpeichern(0, ['name' => 'Adrenalin 1 mg Ampullen', 'lieferant' => (string)$lief, 'mengen' => '1', 'code' => '-01234562']);
check(Bestellung::einArtikel($art)['code'] === 'pzn:01234562' && (int)Bestellung::zumCode('pzn:01234562')['id'] === $art, 'Strichcode am Bestellartikel');
check(fehler(fn() => Bestellung::artikelSpeichern(0, ['name' => 'Doppelt', 'lieferant' => (string)$lief, 'mengen' => '1', 'code' => 'pzn:01234562']), 'hat schon')
    && fehler(fn() => Bestellung::artikelSpeichern(0, ['name' => 'Kaputt', 'lieferant' => (string)$lief, 'mengen' => '1', 'code' => '-01234563']), 'nicht lesbar'), 'Strichcode geprüft');
Bestellung::artikelSpeichern($art, ['name' => 'Adrenalin 1 mg Ampullen', 'lieferant' => (string)$lief, 'mengen' => '1', 'code' => 'pzn:01234562']);
check(Bestellung::einArtikel($art)['code'] === 'pzn:01234562', 'eigener Strichcode bleibt beim Speichern');

// Neu und unbekannt: Vorbelegung aus dem Bestellartikel mit demselben Code
$g = Vorrat::gemerkt('pzn:01234562');
check($g['name'] === 'Adrenalin 1 mg Ampullen' && $g['artikel'] === $art && Vorrat::gemerkt('pzn:09876544') === [], 'Vorbelegung aus dem Bestellartikel');
$roh = '010415001234562321SN1' . $GS . '10AB12C' . $GS . '17270131';
$id = Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'Adrenalin 1 mg', 'menge' => '5 Ampullen', 'art' => 'medikament', 'artikel' => (string)$art, 'code' => $roh, 'ablauf' => '', 'charge' => '']);
$p = Vorrat::position($id);
check($p['code'] === 'pzn:01234562' && $p['ablauf'] === '2027-01-31' && $p['charge'] === 'AB12C', 'Ablauf und Charge aus dem Code: ' . json_encode([$p['ablauf'], $p['charge']]));
// Eingetragenes hat Vorrang vor dem Code
$id2 = Vorrat::speichern(0, ['ort' => (string)$schrank, 'name' => 'Adrenalin 1 mg', 'menge' => '10 Ampullen', 'code' => $roh, 'ablauf' => '03/2028', 'charge' => 'HAND']);
check(Vorrat::position($id2)['ablauf'] === '2028-03-31' && Vorrat::position($id2)['charge'] === 'HAND', 'eingetragene Werte gehen vor');
// Gemerkt: zuletzt Gespeichertes zu diesem Code
$g = Vorrat::gemerkt('pzn:01234562');
check($g['name'] === 'Adrenalin 1 mg' && $g['menge'] === '10 Ampullen' && (int)$g['artikel'] === 0, 'gemerkt je Code: ' . json_encode($g));
check(fehler(fn() => Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'X', 'code' => '010415001234562417270131']), 'nicht lesbar')
    && fehler(fn() => Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'X', 'code' => 'https://praxis.example.org/tasks/bestellung?artikel=1']), 'nicht lesbar'), 'unlesbarer Code abgelehnt');
// Ohne Code bleibt alles wie bisher
$id3 = Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'Glukose 40 %', 'ablauf' => '2027-05-31']);
check(Vorrat::position($id3)['code'] === '', 'ohne Code');
// Ersetzen: die Position am Lagerort zuerst, sonst die mit dem frühesten Ablauf
check((int)Vorrat::zumCode('pzn:01234562', $koffer)['id'] === $id && (int)Vorrat::zumCode('pzn:01234562', $schrank)['id'] === $id2 && (int)Vorrat::zumCode('pzn:01234562')['id'] === $id
    && Vorrat::zumCode('pzn:09876544', $koffer) === null && Vorrat::zumCode('') === null, 'Position zum Code');
// Gelöschter Bestellartikel: Verknüpfung im Gemerkten fällt weg
Vorrat::speichern($id, ['ort' => (string)$koffer, 'name' => 'Adrenalin 1 mg', 'menge' => '5 Ampullen', 'artikel' => (string)$art, 'code' => 'pzn:01234562', 'ablauf' => '2027-01-31']);
check((int)Vorrat::gemerkt('pzn:01234562')['artikel'] === $art, 'Bestellartikel gemerkt');
Bestellung::artikelLoeschen($art);
check((int)Vorrat::gemerkt('pzn:01234562')['artikel'] === 0, 'gelöschter Bestellartikel nicht mehr vorbelegt');

// ---- Bestellartikel per Scan -------------------------------------------------------------------------------------------------------
$b = Bestellung::artikelSpeichern(0, ['name' => 'Kanüle grün', 'lieferant' => (string)$lief, 'mengen' => '2', 'code' => '4012345000016']);
check((int)Bestellung::zumScan('4012345000016')['id'] === $b && (int)Bestellung::zumScan('https://praxis.example.org/tasks/bestellung?artikel=' . $b)['id'] === $b, 'Strichcode und eigenes Etikett');
check((int)Bestellung::zumScan('010401234500001617261231' . '10M77')['id'] === $b, 'Packungscode mit Ablauf findet den Artikel');
check(fehler(fn() => Bestellung::zumScan('-09876544'), 'keinen Bestellartikel') && fehler(fn() => Bestellung::zumScan('https://praxis.example.org/tasks/bestellung?artikel=999'), 'nicht mehr') && fehler(fn() => Bestellung::zumScan('x'), 'nicht lesbar'), 'Scan ohne Treffer');

// Warteliste bei „Leer melden“: erster Scan meldet, jeder weitere fragt nach (nie doppelt ohne Antwort), „Ja“ = Standardmenge dazu
$s1 = Bestellung::scanMelden('4012345000016', $anna);
$s2 = Bestellung::scanMelden('4012345000016', $anna);
check($s1['stand'] === 'gemeldet' && $s1['artikel'] === $b && str_starts_with($s1['text'], 'Auf die Bestellliste:'), 'Warteliste: erster Scan meldet: ' . json_encode($s1));
check($s2['stand'] === 'doppelt' && $s2['frage'] === 'Mehr bestellen?' && str_contains($s2['text'], 'Steht schon auf der Bestellliste') && str_starts_with($s2['knopf'], '+ '), 'Warteliste: zweiter Scan fragt: ' . json_encode($s2));
$vorher = (int)Bestellung::einArtikel($b)['offen_menge'];
check(Bestellung::nachbestellen($b, $anna)['stand'] === 'gemeldet' && (int)Bestellung::einArtikel($b)['offen_menge'] === 2 * $vorher, 'Warteliste: „Ja“ legt die Standardmenge dazu');
check(Bestellung::scanMelden('-09876544', $anna)['stand'] === 'unbekannt' && Bestellung::scanMelden('x', $anna)['stand'] === 'fehler', 'Warteliste: unbekannter Strichcode lässt sich zuordnen, nicht Lesbares ist ein Fehler');
check(Bestellung::unbekannterCode('-09876544') !== '' && Bestellung::unbekannterCode('x') === '' && Bestellung::unbekannterCode('https://praxis.example.org/tasks/bestellung?artikel=' . $b) === '', 'nur fremde Strichcodes lassen sich zuordnen');
Bestellung::bestellt((int)Bestellung::einArtikel($b)['lieferant'], $anna);
$s3 = Bestellung::scanMelden('4012345000016', $anna);
check($s3['stand'] === 'unterwegs' && $s3['frage'] === 'Trotzdem nachbestellen?' && Bestellung::einArtikel($b)['offen_id'] === null, 'Warteliste: kürzlich bestellt fragt nach');
check(Bestellung::nachbestellen($b, $anna)['stand'] === 'gemeldet' && Bestellung::einArtikel($b)['offen_id'] !== null, 'Warteliste: trotzdem nachbestellt');
check(fehler(fn() => Bestellung::nachbestellen(999, $anna), 'nicht mehr'), 'Warteliste: unbekannter Artikel');

echo "tasks scan: in Ordnung\n";
