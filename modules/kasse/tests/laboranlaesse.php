<?php
declare(strict_types=1);
// „Wer sieht was“: mitgelieferte Zuordnung, Ändern mit Prüfwert, eigene Anlässe, zurücksetzen, Vorschau je Anlass und die Liste für das Modul Fragebogen (labor.json).
require dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/lib.php';
use PraxisherzKasse\{Database, Laboranlaesse, Laborpakete, Problem, Versand};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function gleich(mixed $ist, mixed $soll, string $was): void { check($ist === $soll, $was . ': ' . json_encode($ist, JSON_UNESCAPED_UNICODE) . ' statt ' . json_encode($soll, JSON_UNESCAPED_UNICODE)); }
function nein(callable $f, string $teil, string $was): void {
    try { $f(); } catch (Problem $p) { check(str_contains($p->getMessage(), $teil), "$was: falsche Meldung: " . $p->getMessage()); return; }
    throw new RuntimeException("$was wurde angenommen");
}

$dir = sys_get_temp_dir() . '/ks-anlass-' . bin2hex(random_bytes(6)); $aus = "$dir-aus"; mkdir($aus);
try {
    Versand::$austausch = $aus;
    $db = new Database($dir); $db->migrate();
    $l = new Laborpakete($db);
    $a = fn(string $id): array => array_column($l->uebersicht()['anlaesse'], null, 'id')[$id];
    $liste = fn(): array => json_decode((string)file_get_contents("$aus/labor.json"), true);

    // Mitgeliefert: Jede Kennung gibt es, beim Arzt kein Angebot
    foreach (Laboranlaesse::VORGABEN as $id => [$name, $pakete]) {
        check(array_diff($pakete, array_keys(Laborpakete::VORGABEN)) === [], "$id: unbekanntes Paket");
        $da = $a($id)['pakete']; sort($da); sort($pakete); gleich([$a($id)['name'], $da], [$name, $pakete], $id);
    }
    gleich([$a('arzt')['pakete'], $a('arzt')['frei']], [[], true], 'Vom Arzt angeordnet');

    // Zuordnen: mit Prüfwert, zwei Anlässe auf einmal, ganz oder gar nicht
    $teil = static fn(array $x, array $pakete): array => ['id' => $x['id'], 'stand' => $x['stand'], 'pakete' => $pakete];
    $alt = $a('sport'); $l->handeln(['was' => 'anlass_pakete', 'anlaesse' => [$teil($alt, [...$alt['pakete'], 'blutbild'])]]);
    gleich($a('sport')['pakete'], ['blutbild', 'sport', 'eisen', 'vitamin-d'], 'Paket dazu, Reihenfolge der Seite „Pakete“');
    $arzt = $a('arzt');
    nein(fn() => $l->handeln(['was' => 'anlass_pakete', 'anlaesse' => [$teil($arzt, ['psa']), $teil($alt, [])]]), 'anderen Platz', 'Veralteter Stand');
    gleich($a('arzt')['pakete'], [], 'Nichts halb gespeichert');
    foreach ([null, [], 'x', [$teil($arzt, []), $teil($arzt, []), $teil($arzt, [])], [['id' => 'arzt']]] as $falsch) nein(fn() => $l->handeln(['was' => 'anlass_pakete', 'anlaesse' => $falsch]), '', 'Ungültige Zuordnung');
    $l->handeln(['was' => 'anlass_pakete', 'anlaesse' => [$teil($arzt, ['gibtesnicht', 'psa', 'psa'])]]); gleich($a('arzt')['pakete'], ['psa'], 'Unbekanntes und Doppeltes fällt weg');

    // Eigener Anlass, Name, Reihenfolge, Schalter, löschen
    nein(fn() => $l->handeln(['was' => 'anlass_neu', 'name' => 'sport']), 'gibt es schon', 'Doppelter Name');
    nein(fn() => $l->handeln(['was' => 'anlass_neu', 'name' => ' ']), 'fehlt', 'Leerer Name');
    $u = $l->handeln(['was' => 'anlass_neu', 'name' => 'Vor der Operation']); $neu = end($u['anlaesse']);
    gleich([$neu['name'], $neu['mitgeliefert'], $neu['an']], ['Vor der Operation', false, true], 'Eigener Anlass');
    $u = $l->handeln(['was' => 'anlass_ordnen', 'ids' => [$neu['id'], 'gibtesnicht']]); gleich(array_slice(array_column($u['anlaesse'], 'id'), 0, 2), [$neu['id'], 'gu'], 'Reihenfolge');
    $l->handeln(['was' => 'anlass_speichern', 'id' => $neu['id'], 'stand' => $neu['stand'], 'name' => 'OP', 'frei' => false]);
    gleich(array_column($liste()['anlaesse'], 'id'), array_keys(Laboranlaesse::VORGABEN), 'Ohne Paket und ohne freien Wert sieht ihn kein Patient');
    nein(fn() => $l->handeln(['was' => 'anlass_loeschen', 'id' => $neu['id'], 'stand' => $neu['stand']]), 'anderen Platz', 'Löschen mit veraltetem Stand');
    $l->handeln(['was' => 'anlass_loeschen', 'id' => $neu['id'], 'stand' => $a($neu['id'])['stand']]);
    nein(fn() => $l->handeln(['was' => 'anlass_loeschen', 'id' => 'gu', 'stand' => $a('gu')['stand']]), 'ausschalten', 'Mitgelieferten löschen');
    nein(fn() => $l->handeln(['was' => 'anlass_schalten', 'id' => $neu['id'], 'an' => true]), 'gibt es nicht mehr', 'Gelöschter Anlass');
    $l->handeln(['was' => 'anlass_schalten', 'id' => 'beruf', 'an' => false]); check(!in_array('beruf', array_column($liste()['anlaesse'], 'id'), true), 'Ausgeschaltet, aber beim Patienten');
    for ($i = count($l->uebersicht()['anlaesse']); $i < Laboranlaesse::HOECHSTENS; $i++) $l->handeln(['was' => 'anlass_neu', 'name' => "Anlass $i"]);
    nein(fn() => $l->handeln(['was' => 'anlass_neu', 'name' => 'Einer zu viel']), 'Mehr als', 'Zu viele');

    // Zurücksetzen: einer (Schalter bleibt), dann alles
    $l->handeln(['was' => 'anlass_zuruecksetzen', 'id' => 'arzt', 'stand' => $a('arzt')['stand']]); gleich($a('arzt')['pakete'], [], 'Einer zurückgesetzt');
    $stand = $l->uebersicht()['anlaesse_stand']; $l->handeln(['was' => 'anlass_schalten', 'id' => 'beruf', 'an' => true]);
    nein(fn() => $l->handeln(['was' => 'anlaesse_vorschlag', 'stand' => $stand]), 'anderen Platz', 'Alles zurücksetzen mit veraltetem Stand');
    $l->handeln(['was' => 'anlaesse_vorschlag', 'stand' => $l->uebersicht()['anlaesse_stand']]); gleich(array_column($l->uebersicht()['anlaesse'], 'id'), array_keys(Laboranlaesse::VORGABEN), 'Alles auf dem Vorschlag');

    // Vorschau je Anlass: „weitere“ gekennzeichnet, ohne Pakete kein Angebot, PSA nur Männer ab 45
    $v = fn(string $anlass, int $alter, string $g): array => $l->lesen(['was' => 'auswahl', 'ids' => ['blutbild'], 'alter' => (string)$alter, 'geschlecht' => $g, 'versicherung' => 'kasse', 'anlass' => $anlass]);
    $hier = static fn(array $j): array => array_column(array_filter($j['pakete'], static fn(array $p): bool => !$p['weitere']), 'id');
    gleich($hier($v('gu', 50, 'm')), ['leber-niere', 'blutbild', 'langzeitzucker', 'gu-plus', 'vitamin-d', 'schilddruese', 'psa'], 'GU, Mann 50');
    foreach ([[44, 'm'], [50, 'w'], [50, '']] as [$al, $g]) check(!in_array('psa', array_column($v('gu', $al, $g)['pakete'], 'id'), true), "PSA bei $al $g");
    $j = $v('arzt', 50, 'm'); gleich([$j['angebot'], $j['pakete'], $j['summe_cents'], $j['frei']], [false, [], 0, true], 'Vom Arzt angeordnet: kein Angebot');
    check($v('sport', 50, 'm')['summe_cents'] === 536 && $v('', 50, 'm')['angebot'], 'Vorschau ohne Anlass');

    // labor.json: Preise fertig, Beträge je Versicherung, keine Ziffern, nur Eingeschaltetes; geschrieben nur bei Änderungen
    $d = $liste(); $p = array_column($d['pakete'], null, 'id');
    gleich([$d['format'], $p['gu-plus']['preis_cents'], $p['psa']['geschlecht'], $p['psa']['alter_von'], $p['psa']['gespraech'], $d['dazu']], [1, 3150, 'm', 45, true, ['hzv' => 0, 'kasse' => 0, 'privat' => 1492, 'andere' => 1492]], 'labor.json');
    check(!isset($p['omega-3-index'], $p['knochen']) && !str_contains((string)file_get_contents("$aus/labor.json"), '3595'), 'Ausgeschaltetes oder Ziffern in labor.json');
    gleich(substr(sprintf('%o', fileperms("$aus/labor.json")), -4), '0660', 'Rechte');
    touch("$aus/labor.json", 1000); clearstatcache(); Laboranlaesse::listeSchreiben($db); clearstatcache(); gleich(filemtime("$aus/labor.json"), 1000, 'Unverändert nicht neu geschrieben');
    $l->handeln(['was' => 'schalten', 'id' => 'psa', 'an' => false]); check($liste()['stand'] !== $d['stand'] && !in_array('psa', $liste()['anlaesse'][0]['pakete'], true), 'Paket aus: neue Liste');
    gleich(array_values(array_diff(scandir($aus), ['.', '..'])), ['labor.json'], 'Keine Reste');
    $l->handeln(['was' => 'loeschen', 'id' => 'eisen', 'stand' => array_column($l->uebersicht()['pakete'], 'stand', 'id')['eisen']]); check(!in_array('eisen', $a('sport')['pakete'], true), 'Gelöschtes Paket');
    Versand::$austausch = "$aus/fehlt"; Laboranlaesse::listeSchreiben($db);
    echo "Laboranlaesse ok\n";
} finally { rmtree($dir); rmtree($aus); }
