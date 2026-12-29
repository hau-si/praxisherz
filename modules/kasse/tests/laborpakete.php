<?php
declare(strict_types=1);
// Zusatzwerte zur Blutabnahme: mitgelieferte Pakete, Beträge auf den Cent, Regeln (Basislabor, Preis, Alter), Auswahl eines Patienten, Rechte.
require dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/lib.php';
use PraxisherzKasse\{Database, GoaeVerzeichnis, Hoechstwert, Laborpakete, Problem};

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function gleich(mixed $ist, mixed $soll, string $was): void { check($ist === $soll, $was . ': ' . json_encode($ist, JSON_UNESCAPED_UNICODE) . ' statt ' . json_encode($soll, JSON_UNESCAPED_UNICODE)); }
function nein(callable $f, string $teil, string $was): void {
    try { $f(); } catch (Problem $p) { check(str_contains($p->getMessage(), $teil), "$was: falsche Meldung: " . $p->getMessage()); return; }
    throw new RuntimeException("$was wurde angenommen");
}

$ordner = [];
try {
    $dir = $ordner[] = sys_get_temp_dir() . '/ks-labor-' . bin2hex(random_bytes(6));
    $db = new Database($dir); $db->migrate();
    $l = new Laborpakete($db);
    $alle = fn(): array => array_column($l->uebersicht()['pakete'], null, 'id');
    $eingabe = static fn(array $p): array => ['werte' => array_column($p['werte'], 'ziffer'), 'alter_von' => (string)$p['alter_von'], 'alter_bis' => (string)$p['alter_bis'], 'gespraech' => (bool)$p['gespraech'], 'aktiv' => (bool)$p['aktiv']] + $p;

    // Mitgeliefert: Betrag von Hand gerechnet (Punkte × 5,82873 Cent × 1,15 je Wert gerundet), an oder aus
    $soll = ['leber-niere' => [1273, 1], 'blutbild' => [536, 1], 'langzeitzucker' => [1341, 1], 'gu-plus' => [3150, 1], 'check-unter-35' => [2546, 1], 'sport' => [1943, 1], 'mineralstoffe' => [1206, 1], 'eisen' => [1340, 1],
        'knochen' => [804, 0], 'eiweiss' => [1743, 0], 'leber-ausfuehrlich' => [1340, 0], 'niere-salze' => [1206, 0], 'bauchspeicheldruese' => [603, 0], 'allergieneigung' => [1676, 0],
        'vitamin-d' => [3217, 1], 'schilddruese' => [1676, 1], 'psa' => [2011, 1], 'lipoprotein-a' => [2011, 0], 'eisenspeicher' => [1676, 0], 'pflanzliche-ernaehrung' => [3352, 0],
        'vitamin-b12' => [1676, 1], 'folsaeure' => [1676, 1], 'roeteln' => [1609, 1], 'windpocken' => [1609, 1], 'hepatitis-b' => [1609, 1], 'masern' => [1609, 1], 'omega-3-index' => [null, 0]];
    gleich(array_map(static fn(array $p): array => [$p['preis'], $p['aktiv']], $alle()), $soll, 'Mitgelieferte Pakete');
    foreach ($alle() as $id => $p) {
        gleich($p['faktor'], '1,15', "$id: Faktor");
        gleich($p['rechnung'], array_filter($p['werte'], static fn(array $w): bool => !$w['basis']) === [] && $p['werte'] !== [] ? 'praxis' : 'labor', "$id: Rechnung");
        check(!preg_match('/kasse|heil|schütz|beugt|bessert/iu', $p['satz'] . $p['hinweis']), "$id: Versprechen im Text");
    }
    $psa = $alle()['psa'];
    gleich([$psa['geschlecht'], $psa['alter_von'], $psa['alter_bis'], $psa['gespraech']], ['m', 45, null, 1], 'PSA');
    // Ziffer und kurzer Name passen zum Verzeichnis
    foreach (['3595' => 'GPT', '3592' => 'Gamma-G', '3590' => '(CK)', '3561' => 'HbA1c', '3621' => 'Magnesium', '3555' => 'Calcium', '3575' => 'Transferrin', '3572' => '(IgE)', '4138' => '25-Hydroxy-Vitamin D', '4030' => '(TSH)', '3908' => '(PSA)', '3730' => 'Lipoprotein', '3742' => 'Ferritin', '4140' => 'Vitamin B12', '4381' => 'HBs-Antigen – Bestimmung von Antikörpern', '4385' => 'Masern-Virus (IgG', '4387' => 'Röteln-Virus (IgG', '4388' => 'Varizella-Zoster-Virus (IgG'] as $z => $text)
        check(str_contains(GoaeVerzeichnis::eintrag((string)$z)['text'], $text), "Ziffer $z ist nicht $text");

    // Basislabor: genau 3550 bis 3621 im Abschnitt M
    foreach (['3550' => true, '3621' => true, '3541' => false, '3511' => false, '3630' => false, '4138' => false, '250' => false, '3622' => false, '' => false] as $z => $ja) gleich(Laborpakete::basislabor((string)$z), $ja, "Basislabor $z");
    $werte = array_column(Laborpakete::werte(), null, 0);
    check(isset($werte['3550'], $werte['4138']) && !isset($werte['3541']) && !isset($werte['3631']), 'Liste der Werte');
    check($werte['3560'][3] === true && str_contains($werte['3560'][2], 'blutzucker') && $werte['4138'][3] === false, 'Suchwörter oder Kennzeichen falsch');

    // Auswahl: doppelte Werte zählen einmal, nichts vom Labor in der Summe
    $a = $l->auswahl(['gu-plus', 'blutbild', 'eisen', 'vitamin-d'], 40, 'w', 'kasse');
    gleich([$a['summe_cents'], $a['abzug_cents'], $a['doppelt'], $a['dazu']], [3150 + 1340 - 402, 536 + 402, true, []], 'GU plus, Blutbild und Eisen');
    gleich(Hoechstwert::summe($a['positionen']), $a['summe_cents'], 'Positionen und Summe');
    check(!in_array('4138', array_column($a['positionen'], 'goae_code'), true), 'Laborwert auf der Rechnung der Praxis');
    gleich(array_column(array_filter($a['pakete'], static fn(array $p): bool => $p['gewaehlt']), 'id'), ['blutbild', 'gu-plus', 'eisen', 'vitamin-d'], 'Gewählt, Praxis zuerst');
    gleich($l->auswahl(['vitamin-d'], 40, 'w', 'hzv')['summe_cents'], 0, 'Nur Labor, HZV');
    // Beratung 80 Punkte × 2,3 = 10,72 €, Blutabnahme 40 Punkte × 1,8 = 4,20 €
    gleich($l->auswahl(['blutbild'], 40, 'w', 'andere')['summe_cents'], 536 + 1072 + 420, 'Patient anderer Hausärzte');
    gleich($l->auswahl(['vitamin-d'], 40, 'w', 'privat')['summe_cents'], 1072 + 420, 'Nur Labor, privat');
    gleich($l->auswahl([], 40, 'w', 'privat')['summe_cents'], 0, 'Nichts gewählt');
    // Höchstwert: über elf H1-Werte gilt 3541.H (480 Punkte × 1,15 = 32,17 €) über alle Pakete zusammen
    foreach (['knochen', 'eiweiss', 'leber-ausfuehrlich', 'niere-salze', 'bauchspeicheldruese'] as $id) $l->handeln(['was' => 'schalten', 'id' => $id, 'an' => true]);
    $a = $l->auswahl(['check-unter-35', 'leber-ausfuehrlich', 'niere-salze', 'bauchspeicheldruese'], 30, 'w', 'kasse');
    gleich($a['hoechstwert'], true, 'Höchstwert');
    // H1: 12 Werte (Fette 4, GPT, GGT, GOT, AP, Bilirubin, Kreatinin, Harnsäure, Harnstoff) + Lipase; dazu Glukose 268, Blutbild 402, Kalium 201, Natrium 201
    gleich($a['summe_cents'], 3217 + 268 + 402 + 201 + 201, 'Summe mit Höchstwert');
    // Doppelte Werte auch beim Labor: zwischen zwei Laborpaketen (Ferritin) und zwischen Praxis und Labor (Blutbild)
    foreach (['eisenspeicher', 'pflanzliche-ernaehrung'] as $id) $l->handeln(['was' => 'schalten', 'id' => $id, 'an' => true]);
    $labor = static fn(array $ids): array => array_map(static fn(array $p): array => [$p['name'], $p['preis_cents'], $p['doppelt']], $l->auswahl($ids, 40, 'w', 'kasse')['labor']);
    gleich($labor(['eisenspeicher', 'pflanzliche-ernaehrung', 'vitamin-d']), [['Vitamin D', 3217, false], ['Eisenspeicher (Ferritin)', 1676, false], ['Pflanzliche Ernährung', 1676, true]], 'Ferritin in zwei Laborpaketen');
    $gemischt = ['was' => 'speichern', 'id' => '', 'name' => 'Gemischt', 'satz' => 'x', 'werte' => ['3550', '4138'], 'rechnung' => 'labor', 'faktor' => '1,15', 'aktiv' => true];
    $g1 = $l->handeln($gemischt)['gewaehlt'];
    gleich($labor([$g1]), [['Gemischt', 402 + 3217, false]], 'Blutbild nur beim Labor');
    gleich($labor([$g1, 'blutbild', 'vitamin-d']), [['Vitamin D', 3217, false], ['Gemischt', 0, true]], 'Blutbild bei der Praxis, Vitamin D schon im anderen Paket');
    gleich($l->auswahl([$g1, 'blutbild'], 40, 'w', 'kasse')['summe_cents'], 536, 'Summe der Praxis bleibt ohne Labor');
    // Eingetragener Preis bleibt; seine Werte zählen beim gerechneten Paket nicht noch einmal, auch wenn das vorher steht
    $g2 = $l->handeln(['name' => 'Festpreis', 'eigener_preis' => '25'] + $gemischt)['gewaehlt'];
    gleich($labor([$g2, 'blutbild', 'vitamin-d']), [['Vitamin D', 0, true], ['Festpreis', 2500, true]], 'Eingetragener Preis');
    foreach ([$g1, $g2] as $id) $l->handeln(['was' => 'loeschen', 'id' => $id, 'stand' => $alle()[$id]['stand']]);
    // Alter und Geschlecht
    $da = static fn(?int $alter, string $g): array => array_column((new Laborpakete($db))->auswahl([], $alter, $g, 'kasse')['pakete'], 'id');
    foreach ([[44, 'm', false], [45, 'm', true], [99, 'm', true], [60, 'w', false], [60, 'd', false], [60, '', false]] as [$alter, $g, $ja]) gleich(in_array('psa', $da($alter, $g), true), $ja, "PSA $alter $g");
    gleich([in_array('check-unter-35', $da(34, 'w'), true), in_array('check-unter-35', $da(35, 'w'), true), $da(17, 'w'), $da(null, 'w')], [true, false, [], []], 'Alter');
    gleich(array_filter($l->auswahl(['psa'], 40, 'm', 'kasse')['pakete'], static fn(array $p): bool => $p['gewaehlt']), [], 'Nicht passendes Paket gewählt');
    nein(fn() => $l->auswahl([], 40, 'w', 'xy'), 'Versicherung', 'Unbekannte Versicherung');

    // Omega-3-Index: erst mit Preis einschaltbar, Zurücksetzen schaltet ihn wieder aus
    nein(fn() => $l->handeln(['was' => 'schalten', 'id' => 'omega-3-index', 'an' => true]), 'zuerst einen Preis', 'Omega-3 ohne Preis');
    $o = $eingabe($alle()['omega-3-index']);
    nein(fn() => $l->handeln(['was' => 'speichern', 'id' => '', 'aktiv' => true] + $o), 'zuerst einen Preis', 'Neues Paket ohne Preis eingeschaltet');
    $l->handeln(['was' => 'speichern', 'eigener_preis' => '39,5'] + $o); $l->handeln(['was' => 'schalten', 'id' => 'omega-3-index', 'an' => true]);
    $p = $alle()['omega-3-index']; gleich([$p['preis'], $p['eigener_preis'], $p['aktiv']], [3950, '39,50', 1], 'Omega-3 mit Preis');
    nein(fn() => $l->handeln(['was' => 'speichern', 'eigener_preis' => ''] + $eingabe($alle()['omega-3-index'])), 'zuerst einen Preis', 'Preis eines eingeschalteten Pakets entfernt');
    $l->handeln(['was' => 'zuruecksetzen', 'id' => 'omega-3-index', 'stand' => $alle()['omega-3-index']['stand']]); gleich([$alle()['omega-3-index']['preis'], $alle()['omega-3-index']['aktiv']], [null, 0], 'Omega-3 zurückgesetzt');

    // Was nicht geht
    $s = $eingabe($alle()['sport']);
    $ohne = fn(array $x) => fn() => $l->handeln($x + ['was' => 'speichern'] + $s);
    nein($ohne(['werte' => ['3590', '4138']]), 'gehört nicht zum Basislabor', 'Vitamin D auf der Rechnung der Praxis');
    nein($ohne(['werte' => []]), 'mindestens einen Wert', 'Paket ohne Werte');
    nein($ohne(['werte' => ['3551']]), 'nur zusammen mit dem Blutbild', 'Differenzierung allein');
    nein($ohne(['werte' => ['3541']]), 'kein Laborwert', 'Höchstwert als Wert');
    nein($ohne(['werte' => ['250']]), 'kein Laborwert', 'Blutabnahme als Wert');
    nein($ohne(['faktor' => '1,3']), 'Begründung', 'Faktor 1,3 ohne Begründung');
    nein($ohne(['faktor' => '1,4', 'begruendung' => 'x']), 'Höchstsatz', 'Faktor 1,4');
    nein($ohne(['alter_von' => '50', 'alter_bis' => '40']), 'mindestens so hoch', 'Alter verdreht');
    nein($ohne(['alter_von' => '-1']), '0 und 120', 'Alter negativ');
    nein($ohne(['name' => ' ']), 'Name', 'Ohne Namen');
    nein($ohne(['geschlecht' => 'x']), 'Geschlecht', 'Geschlecht');
    nein(fn() => $l->handeln(['was' => 'speichern', 'id' => 'gibt-es-nicht'] + $s), 'gibt es nicht mehr', 'Unbekanntes Paket');
    gleich($alle()['sport']['name'], 'Sport', 'Nach Ablehnung unverändert');
    $r = $l->lesen(['was' => 'rechnen', 'werte' => ['3550', '4138'], 'rechnung' => 'labor'] + $s);
    gleich([$r['preis'], $r['meldung']], [402 + 3217, ''], 'Rechnen im Formular');
    check(str_contains($l->lesen(['was' => 'rechnen', 'faktor' => '9'] + $s)['meldung'], 'Höchstsatz'), 'Rechnen ohne Meldung');

    // Der niedrigere Faktor gilt, wenn ein Wert in zwei Paketen steht
    $l->handeln(['was' => 'speichern', 'faktor' => '1,0', 'id' => 'eisen'] + $eingabe($alle()['eisen']));
    $a = $l->auswahl(['blutbild', 'eisen'], 40, 'w', 'kasse');
    gleich($a['summe_cents'], 350 + 134 + 233 + 583, 'Blutbild mit Faktor 1,0');
    $l->handeln(['was' => 'zuruecksetzen', 'id' => 'eisen', 'stand' => $alle()['eisen']['stand']]); gleich($alle()['eisen']['preis'], 1340, 'Eisen zurückgesetzt');
    // Begründung über dem Schwellenwert geht mit in die Position; es zählt die des Pakets, dessen Faktor gilt
    $l->handeln(['was' => 'speichern', 'faktor' => '1,3', 'begruendung' => 'Mehraufwand'] + $eingabe($alle()['langzeitzucker']));
    $grund = static fn(array $ids): array => array_column($l->auswahl($ids, 40, 'w', 'privat')['positionen'], 'reason', 'goae_code');
    gleich($grund(['langzeitzucker']), ['1' => '', '250' => '', '3561' => 'Mehraufwand'], 'Begründung in der Position');
    gleich($grund(['langzeitzucker', 'gu-plus'])['3561'], '', 'Begründung ohne erhöhten Faktor');
    $l->handeln(['was' => 'zuruecksetzen', 'id' => 'langzeitzucker', 'stand' => $alle()['langzeitzucker']['stand']]);

    // Zwei Arbeitsplätze: Der veraltete Stand wird abgelehnt, an und aus ändert nur der Schalter
    $a1 = $a2 = $eingabe($alle()['eisen']);
    $l->handeln(['was' => 'speichern', 'satz' => 'Satz von Platz A'] + $a1);
    foreach (['speichern', 'zuruecksetzen', 'loeschen'] as $was) nein(fn() => $l->handeln(['was' => $was, 'hinweis' => 'Platz B'] + $a2), 'anderen Platz', "Veralteter Stand: $was");
    nein(fn() => $l->handeln(['was' => 'speichern', 'stand' => null] + $a2), 'anderen Platz', 'Ohne Stand');
    gleich([$alle()['eisen']['satz'], $alle()['eisen']['hinweis']], ['Satz von Platz A', ''], 'Änderung von Platz A bleibt');
    $a2 = $eingabe($alle()['eisen']); $l->handeln(['was' => 'schalten', 'id' => 'eisen', 'an' => false]); $l->handeln(['was' => 'ordnen', 'ids' => ['eisen']]);
    $l->handeln(['was' => 'speichern', 'hinweis' => 'Platz B'] + $a2);
    gleich([$alle()['eisen']['hinweis'], $alle()['eisen']['aktiv']], ['Platz B', 0], 'Speichern schaltet nicht wieder ein');
    $l->handeln(['was' => 'zuruecksetzen', 'id' => 'eisen', 'stand' => $alle()['eisen']['stand']]);

    // Neu, kopieren, ordnen, löschen, wieder holen
    $neu = $l->handeln(['was' => 'speichern', 'id' => '', 'name' => 'Eigenes <b>', 'satz' => "Zwei\nZeilen"] + $s)['gewaehlt'];
    gleich([$alle()[$neu]['name'], $alle()[$neu]['satz'], $alle()[$neu]['vorlage']], ['Eigenes <b>', 'Zwei Zeilen', ''], 'Neues Paket');
    nein(fn() => $l->handeln(['was' => 'zuruecksetzen', 'id' => $neu, 'stand' => $alle()[$neu]['stand']]), 'keinen Vorschlag', 'Eigenes Paket zurücksetzen');
    $kopie = $l->handeln(['was' => 'kopieren', 'id' => 'sport'])['gewaehlt'];
    $ids = array_keys($alle()); gleich($ids[array_search('sport', $ids, true) + 1], $kopie, 'Kopie steht dahinter');
    gleich([$alle()[$kopie]['name'], $alle()[$kopie]['aktiv'], $alle()[$kopie]['preis']], ['Sport (Kopie)', 0, 1943], 'Kopie');
    $l->handeln(['was' => 'ordnen', 'ids' => ['vitamin-d', 'eisen', 'leber-niere', 'fremd']]);
    $ids = array_keys($alle()); gleich([$ids[0], $ids[1], array_search('vitamin-d', $ids, true) > array_search($neu, $ids, true)], ['eisen', 'leber-niere', true], 'Reihenfolge, Praxis immer oben');
    foreach ([$neu, $kopie, 'sport'] as $id) $l->handeln(['was' => 'loeschen', 'id' => $id, 'stand' => $alle()[$id]['stand']]);
    gleich($l->uebersicht()['fehlt'], [['id' => 'sport', 'name' => 'Sport']], 'Gelöschter Vorschlag');
    $l->handeln(['was' => 'holen', 'id' => 'sport']); gleich([$alle()['sport']['preis'], $l->uebersicht()['fehlt']], [1943, []], 'Wieder geholt');
    nein(fn() => $l->handeln(['was' => 'holen', 'id' => 'sport']), 'schon in der Liste', 'Doppelt geholt');

    // Erneutes Öffnen bringt Gelöschtes nicht zurück; ein Stand davor bekommt die Pakete
    $l->handeln(['was' => 'loeschen', 'id' => 'knochen', 'stand' => $alle()['knochen']['stand']]); (new Database($dir))->migrate(); check(!isset($alle()['knochen']), 'Gelöschtes Paket kam zurück');
    $db->pdo->exec('DROP TABLE laborpakete; PRAGMA user_version=43'); (new Database($dir))->migrate(); gleich(count($alle()), count(Laborpakete::VORGABEN), 'Update legt die Pakete an');

    // Texte und Gebühren
    $t = $l->texte();
    gleich([$t['laborhinweis'], $t['beschwerden']], ['Richtwert ohne Gewähr. Die Rechnung stellt das Labor, es gilt dessen Preisliste.',
        'Neue Beschwerden? Bitte vereinbaren Sie zuerst einen Arzttermin. Der Arzt entscheidet, ob und welche Werte medizinisch notwendig sind.'], 'Feste Sätze');
    $st = fn(string $was): array => ['was' => $was, 'stand' => $l->uebersicht()['stand'][$was]]; $alt = $st('texte');
    $l->handeln(['texte' => ['frage' => 'Noch etwas?'] + $t] + $alt); gleich([$l->texte()['frage'], $l->texte()['nein']], ['Noch etwas?', 'Nein, danke'], 'Text gespeichert');
    foreach (['texte', 'texte_vorschlag'] as $was) nein(fn() => $l->handeln(['was' => $was, 'texte' => $t] + $alt), 'anderen Platz', "Veraltete Texte: $was");
    nein(fn() => $l->handeln(['texte' => ['laborhinweis' => ''] + $t] + $st('texte')), 'fehlt', 'Leerer Laborhinweis');
    $l->handeln(['was' => 'texte_vorschlag'] + $st('texte')); gleich($l->texte(), $t, 'Texte zurückgesetzt');
    $g = $l->gebuehren(); gleich([$g['hzv'], $g['kasse']], array_fill(0, 2, ['beratung' => '', 'blutabnahme' => '']), 'HZV und Kasse: nicht berechnen');
    $alt = $st('gebuehren'); $l->handeln(['gebuehren' => ['kasse' => ['beratung' => '', 'blutabnahme' => '1,0']] + $g] + $alt);
    nein(fn() => $l->handeln(['gebuehren' => $g] + $alt), 'anderen Platz', 'Veraltete Gebühren'); gleich($l->auswahl(['blutbild'], 40, 'w', 'kasse')['summe_cents'], 536 + 233, 'Blutabnahme mit Faktor 1');
    // Nur die Beratung bei gesetzlich Versicherten: Vorschau und Fragebogen nennen genau sie, schon bevor etwas gewählt ist
    $l->handeln(['gebuehren' => ['kasse' => ['beratung' => '2,3', 'blutabnahme' => '']] + $g] + $st('gebuehren'));
    $x = $l->lesen(['was' => 'auswahl', 'ids' => [], 'alter' => '40', 'geschlecht' => 'w', 'versicherung' => 'kasse', 'anlass' => '']);
    gleich([$x['vorab'], $x['dazu'], $l->dazuWas()], [['was' => 'Beratung', 'cent' => 1072], [], ['hzv' => '', 'kasse' => 'Beratung', 'privat' => 'Beratung und Blutabnahme', 'andere' => 'Beratung und Blutabnahme']], 'Beratung vorab genannt');
    gleich(array_column($l->auswahl(['blutbild'], 40, 'w', 'kasse')['dazu'], 'goae_code'), ['1'], 'Beratung im Angebot');
    nein(fn() => $l->handeln(['gebuehren' => ['kasse' => ['beratung' => '3,5', 'blutabnahme' => '']] + $g] + $st('gebuehren')), 'höchstens Faktor 2,3', 'Beratung über dem Schwellenwert');
    nein(fn() => $l->handeln(['gebuehren' => []] + $st('gebuehren')), 'ungültig', 'Leere Gebühren');

    // Seite und Schnittstelle nur mit dem Recht „catalog“ und mit CSRF-Marke
    $root = $ordner[] = suite(admin_server()); (new Database("$root/daten"))->migrate();
    $seite = static function (array $server, string $body = '') use ($root): array {
        $datei = "$root/auftrag.json"; file_put_contents($datei, json_encode(['root' => $root, 'server' => $server, 'body' => $body]));
        $aus = (string)shell_exec(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/page.php') . ' ' . escapeshellarg($datei) . ' 2>&1');
        preg_match('/\nHTTP (\d+)\n$/', $aus, $m); return [(int)($m[1] ?? 0), $aus];
    };
    [$code, $html] = $seite(['REQUEST_URI' => '/kasse/zusatzwerte'] + staff_server(['catalog']));
    check($code === 200 && str_contains($html, 'id="lp-daten"') && str_contains($html, 'Leber und Niere') && !str_contains($html, ' style='), 'Seite: ' . $code . ' ' . substr($html, -300));
    gleich($seite(['REQUEST_URI' => '/kasse/zusatzwerte'] + staff_server(['kassieren', 'inbox']))[0], 403, 'Seite ohne Recht');
    $post = ['REQUEST_URI' => '/kasse/settings-api.php', 'REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json'];
    $marke = ['HTTP_X_PRAXISHERZ_CSRF' => TEST_CSRF]; $aus = json_encode(['action' => 'labor_aendern', 'was' => 'schalten', 'id' => 'sport', 'an' => false]);
    [$code, $text] = $seite($post + $marke + staff_server(['catalog']), $aus); check($code === 200 && str_contains($text, 'ausgeschaltet'), "Schalten: $code $text");
    gleich($seite($post + $marke + staff_server(['inbox', 'letter']), $aus)[0], 403, 'Schalten ohne Recht');
    gleich($seite($post + staff_server(['catalog']), $aus)[0], 403, 'Schalten ohne CSRF-Marke');
    echo "Laborpakete ok\n";
} finally {
    foreach ($ordner as $d) rmtree($d);
}
