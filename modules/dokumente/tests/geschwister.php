<?php
declare(strict_types=1);
// Modul Dokumente: mehrere Anhänge einer Nachricht, der Patient wird einmal zugeordnet (Geschwister). Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Akte, Ansicht, Dokumente, Fhir, Faxen, Geschwister, Ki, Rueck, Speicher, Wissen};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/dokumente-geschwister-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax', 'zugang', 'ki'] as $x) mkdir("$dir/$x", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/zugang/dokumente.json", json_encode(['token' => 'tok', 'bis' => time() + 3600]));
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/fax";
$modul = static function (bool $t2med) use ($dir): PraxisherzModul {
    file_put_contents("$dir/verbindungen/dokumente.json", json_encode((object)($t2med ? ['t2med_geraet' => ['datei' => "$dir/zugang/dokumente.json"]] : [])));
    return $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
};
/** Nachgestelltes T2med: zählt die Suchen. */
final class TestFhir extends Fhir {
    public int $suchen = 0;
    public array $treffer = [];
    public function patientSuchen(array $zugang, string $nachname, string $vorname, string $geburtsdatum): array {
        $this->suchen++;
        return array_values(array_filter($this->treffer, static fn(array $p): bool => $p['nachname'] === $nachname && $p['geburtsdatum'] === $geburtsdatum));
    }
}
$fhir = $GLOBALS['dk_test_fhir'] = new TestFhir(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4']);
$t2 = static fn(string $id, string $nr, string $vor, string $nach, string $geb): array => ['id' => $id, 'nummer' => $nr, 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb, 'adresse' => ''];
$fhir->treffer = [$t2('p-1', '4711', 'Max', 'Mustermann', '1970-04-01'), $t2('p-2', '815', 'Erika', 'Musterfrau', '1955-08-12')];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$max = ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '01.04.1970'];
$erika = ['nachname' => 'Musterfrau', 'vorname' => 'Erika', 'geburtsdatum' => '12.08.1955'];
const BRIEF = "Entlassungsbrief\nMax Mustermann, geb. 01.04.1970\nWir berichten über den Aufenthalt in unserer Klinik.";
const LABOR = "Laborwerte\nHb 14,2 g/dl, Leukozyten 7,2 /nl, CRP 3 mg/l, Kreatinin 0,9 mg/dl, TSH 1,8 mU/l";
const FREMD = "Arztbrief\nPatientin: Frau Erika Musterfrau, geb. 12.08.1955\nEchokardiographie ohne Befund, Kontrolle in einem Jahr.";
$pdo = Speicher::pdo();
$nr = 0;
/** Nachricht mit diesen Texten anlegen; liefert die Nummern. */
$post = static function (array $texte, array $mehr = []) use ($pdo, &$nr): array {
    $kennung = bin2hex(random_bytes(8));
    $ids = [];
    foreach ($texte as $i => $t) {
        $pdo->prepare("INSERT INTO dokumente (quelle, datei, pruef, eingang, status, seiten, art, betreff, ki_stand, text, nachricht) VALUES ('kim', ?, ?, ?, 'offen', 1, 'krankenhaus', ?, 'ok', ?, ?)")
            ->execute(['x' . ++$nr . '.pdf', "p$nr", time(), "Anlage $nr", $t, $kennung]);
        $ids[] = $id = (int)$pdo->lastInsertId();
        if (isset($mehr[$i])) Dokumente::setzen($id, $mehr[$i]);
    }
    return $ids;
};
$d = static fn(int $id): array => Dokumente::eins($id);
$wer = static fn(array $ids): string => implode(',', array_map(static fn(int $i): string => $d($i)['p_nachname'] . ':' . $d($i)['p_stand'], $ids));

// --- Von Hand gewählt: gilt für alle, eine Suche, keine zweite Nachfrage ---
$k = $modul(true);
[$a, $b, $c] = $ids = $post([BRIEF, LABOR, '']);
$vor = Geschwister::stand($a);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
check($wer($ids) === 'Mustermann:hand,Mustermann:hand,Mustermann:hand', 'von Hand: alle drei: ' . $wer($ids));
Akte::zuordnen($k, $a, 'Anna Muster');
check($wer($ids) === 'Mustermann:gefunden,Mustermann:gefunden,Mustermann:gefunden' && $d($b)['p_pid'] === 'p-1' && $d($c)['p_nummer'] === '4711' && $fhir->suchen === 1, 'in T2med einmal gesucht, alle haben die Kennung');
check(Wissen::patientPasst($d($b)) !== '' && Akte::zweifel($d($a)) === '' && Akte::zweifel($d($b)) === '' && Akte::zweifel($d($c)) === '', 'Name steht nicht im Labor und im Bild: keine zweite Nachfrage');
check(Geschwister::satz($b) === 'Gilt für alle 3 Dokumente dieser Nachricht.', 'Satz: ' . Geschwister::satz($b));
check(str_contains(implode('|', array_column(Dokumente::verlauf($b), 'text')), 'vom anderen Dokument'), 'Verlauf');

// --- „Rückgängig“ nimmt alle zurück; was inzwischen in der Akte ist, bleibt ---
$rg = Rueck::merken('patient', $vor, $anna, '/dokumente/', [], 'Patient in T2med gefunden. ' . Geschwister::satz($a));
check($rg > 0 && Rueck::zurueck($rg, $anna)['n'] === 3 && $wer($ids) === ':,:,:' && $d($b)['p_bestaetigt'] === 'ohne', 'überall zurückgenommen');
wirft(static fn() => Rueck::zurueck($rg, $anna), 'nur einmal');
$vor = Geschwister::stand($a);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
$rg = Rueck::merken('patient', $vor, $anna, '/dokumente/');
Dokumente::setzen($b, ['dok_ok' => 1]);
Dokumente::patientSpeichern($c, $max + ['nummer' => '4711'], 'Anna Muster');
check(wirft(static fn() => Rueck::zurueck($rg, $anna), 'weiter bearbeitet') !== '' && $d($b)['p_nachname'] === 'Mustermann', 'abgelegt oder seitdem geändert: bleibt');

// --- Entfernen und ändern gilt für alle offenen, nicht für Abgelegtes, Erledigtes und Papierkorb ---
[$a, $b, $c, $e, $p] = $ids = $post([BRIEF, LABOR, LABOR, LABOR, LABOR]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
Dokumente::setzen($c, ['dok_ok' => 1]); Dokumente::setzen($e, ['status' => 'erledigt']); Dokumente::setzen($p, ['status' => 'papierkorb']);
Dokumente::patientSpeichern($b, ['nachname' => ''], 'Anna Muster');
check($wer($ids) === ':,:,Mustermann:hand,Mustermann:hand,Mustermann:hand', 'entfernt, Fertiges bleibt: ' . $wer($ids));
Geschwister::abgleichen($a);
check($d($a)['p_nachname'] === '', 'von Hand Entferntes kommt nicht von selbst wieder');
check(str_contains(Geschwister::satz($a), '2 von 4') && str_contains(Geschwister::satz($a), 'abgelegt'), 'Satz: ' . Geschwister::satz($a));

// --- Anhang, der erst nach dem Klick fertig wird: „Rückgängig“ nimmt ihn mit, der zurückgenommene Patient kommt nicht wieder ---
$spaet = static function (bool $vorher) use ($post, $max, $erika, $anna, $wer, $d): array {
    $ids = $post([LABOR, LABOR, ''], [[], [], ['status' => 'neu']]);
    if ($vorher) Dokumente::patientSpeichern($ids[0], $max, 'Anna Muster');
    $vor = Geschwister::stand($ids[0]);
    Dokumente::patientSpeichern($ids[0], $erika, 'Anna Muster');
    $rg = Rueck::merken('patient', $vor, $anna, '/dokumente/');
    Dokumente::setzen($ids[2], ['status' => 'offen', 'text' => LABOR]); Wissen::anwenden($ids[2]);
    check($d($ids[2])['p_nachname'] === 'Musterfrau', 'spät fertig: übernommen');
    return [$ids, $rg];
};
[$ids, $rg] = $spaet(false);
check(Rueck::zurueck($rg, $anna) === ['ziel' => '/dokumente/', 'n' => 3, 'rest' => 0] && $wer($ids) === ':,:,:', 'auch der spät fertige ist zurückgenommen: ' . $wer($ids));
foreach ($ids as $i) Geschwister::abgleichen($i);
check($wer($ids) === ':,:,:', 'und kommt nicht von selbst wieder');
Dokumente::patientSpeichern($ids[1], $max, 'Anna Muster');
check($wer($ids) === 'Mustermann:hand,Mustermann:hand,Mustermann:hand', 'neu gewählt gilt wieder für alle');
[$ids, $rg] = $spaet(true);
Rueck::zurueck($rg, $anna);
check($wer($ids) === 'Mustermann:hand,Mustermann:hand,Mustermann:hand', 'vorher gewählter Patient gilt wieder, auch am spät fertigen: ' . $wer($ids));
[$ids, $rg] = $spaet(false);
Dokumente::setzen($ids[2], ['dok_ok' => 1]);
check(Rueck::zurueck($rg, $anna)['rest'] === 1 && $wer($ids) === ':,:,Musterfrau:hand', 'schon in der Akte: bleibt und wird genannt');
Geschwister::abgleichen($ids[0]);
check($wer($ids) === ':,:,Musterfrau:hand', 'gibt den Patienten nicht zurück');

// --- Jede Schreibweise einer anderen Person: nicht mitgezogen, und trägt das Dokument den Patienten schon, bleibt die Nachfrage ---
$ohneKi = ['ki_stand' => ''];
foreach (['Frau Erika Musterfrau, 12.08.1955, Beispielweg 3', "Name Vorname Geburtsdatum\nMusterfrau Erika 12.08.1955", 'Befund, geb. 12. August 1955', 'Befund, geb. 12/08/1955', 'Patient: Erika Musterfrau', 'Name: Musterfrau, Erika',
    'Ihre Patientin Erika Musterfrau (12.08.1955)', "Echokardiographie\nMusterfrau Erika 12.08.1955\nohne Befund", 'Pat.: Musterfrau, Erika', 'PATIENT: MUSTERFRAU, ERIKA', 'Patient: Mustermann, Moritz, geb. 01.04.1970',
    "Patient: Mustermann, Max, geb. 05.09.1999\nEhefrau geb. 01.04.1970", 'Ihr Patient Moritz Mustermann, geb. 01.04.1970', 'Patient: Karl Mustermann, geb. 3. März 1940'] as $t) {
    $t .= "\nDer Befund ist im Ergebnis unauffällig, eine Kontrolle in einem Jahr wird empfohlen.";
    [$a, $b] = $ids = $post([BRIEF, $t], [[], $ohneKi]);
    Dokumente::patientSpeichern($a, $max, 'Anna Muster'); Akte::zuordnen($k, $a, 'Anna Muster');
    check($wer($ids) === 'Mustermann:gefunden,:', "nicht mitgezogen: $t: " . $wer($ids));
    Dokumente::setzen($b, array_intersect_key($d($a), array_flip(['p_vorname', 'p_nachname', 'p_geb', 'p_nummer', 'p_pid', 'p_stand'])));
    check(Akte::zweifel($d($b)) !== '', "Nachfrage bleibt: $t");
}
// Derselbe Patient in anderer Schreibweise, oder gar keine Person: mitgezogen und keine zweite Frage
foreach (['Patient: Max Mustermann, geb. 1. April 1970', 'Patient: Mustermann, Max Peter, 01/04/1970', "Name, Vorname: Mustermann, Max\nAngehörige: Name: Musterfrau, Erika, geb. 12.08.1955", 'Befund, geb. 01.04.1970', 'Röntgen Thorax vom 12.03.2026, zum Vergleich Aufnahme vom 03.05.2019',
    "Labor 12.03.2020 | 13.09.2021 | 14.10.2022\nHb 14,1 | 14,2 | 13,9", 'Sehr geehrte Frau Kollegin, sehr geehrter Herr Dr. Beispiel, anbei die Bilder.', 'Der Patient ist nüchtern. Kalium 4,1'] as $t) {
    [$a, $b] = $ids = $post([BRIEF, $t . "\nDer Befund ist im Ergebnis unauffällig."], [[], $ohneKi]);
    Dokumente::patientSpeichern($a, $max, 'Anna Muster'); Akte::zuordnen($k, $a, 'Anna Muster');
    check($wer($ids) === 'Mustermann:gefunden,Mustermann:gefunden' && Akte::zweifel($d($b)) === '', "einmal genügt: $t: " . $wer($ids) . Akte::zweifel($d($b)));
}
// Patientenverzeichnis: gleicher Nachname, anderer Mensch, ohne jede Bezeichnung daneben
mkdir("$dir/patienten", 0700);
PraxisherzPatienten::$ordner = "$dir/patienten";
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
\Praxisherz\Core\Verzeichnis::$ordner = "$dir/patienten"; \Praxisherz\Core\Verzeichnis::$nurLesen = false; \Praxisherz\Core\Verzeichnis::zuruecksetzen();
\Praxisherz\Core\Verzeichnis::speichern(0, ['vorname' => 'Karl', 'nachname' => 'Mustermann', 'geburt' => '03.03.1940', 'nummer' => '77'], 'patient');
\Praxisherz\Core\Verzeichnis::zuruecksetzen();
[$a, $b] = $ids = $post([BRIEF, "Echokardiographie\nKarl Mustermann 03.03.1940\nohne Befund, Kontrolle in einem Jahr"], [[], $ohneKi]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
check($d($b)['p_nachname'] === '', 'Vater laut Verzeichnis: nicht mitgezogen');
PraxisherzPatienten::$ordner = "$dir/ohne";

// --- Ein Anhang nennt jemand anderen: nicht mitgezogen; seine eigene Wahl ändert die übrigen nicht ---
[$a, $b, $c] = $ids = $post([BRIEF, LABOR, FREMD]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster'); Akte::zuordnen($k, $a, 'Anna Muster');
check($wer($ids) === 'Mustermann:gefunden,Mustermann:gefunden,:' && str_contains(Geschwister::satz($a), '2 von 3') && str_contains(Geschwister::satz($a), 'anderer Patient'), 'anderer Patient im Text: ' . $wer($ids));
Dokumente::patientSpeichern($c, $erika, 'Anna Muster'); Akte::zuordnen($k, $c, 'Anna Muster');
check($wer($ids) === 'Mustermann:gefunden,Mustermann:gefunden,Musterfrau:gefunden', 'jeder behält seinen: ' . $wer($ids));
// falsch gewählt und berichtigt: folgt, wer den falschen mitbekommen hatte
[$a, $b] = $ids = $post([LABOR, LABOR]);
Dokumente::patientSpeichern($a, $erika, 'Anna Muster');
check(Akte::zweifel($d($a)) !== '' && Akte::zweifel($d($b)) !== '', 'nirgends im Text und nicht bestätigt: Nachfrage bleibt');
Dokumente::patientSpeichern($b, $max, 'Anna Muster');
check($wer($ids) === 'Mustermann:hand,Mustermann:hand', 'berichtigt für beide');
Akte::bestaetigen($b, 'Anna Muster');
check(Akte::zweifel($d($a)) === '' && Akte::zweifel($d($b)) === '', 'einmal bestätigt genügt');
// trägt das Dokument den falschen schon, bleibt die Frage trotz Bestätigung am anderen
Dokumente::setzen($a, ['text' => FREMD]);
check(Akte::zweifel($d($a)) === Geschwister::ANDERER, 'anderer Patient im Text: Nachfrage trotz Bestätigung');

// --- Wahl aus mehreren Treffern ---
[$a, $b] = $ids = $post([BRIEF, LABOR]);
$fhir->treffer[] = $t2('p-9', '99', 'Moritz', 'Mustermann', '1970-04-01');
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
check(Akte::zuordnen($k, $a, 'Anna Muster') === 'mehrdeutig' && $d($b)['p_stand'] === 'hand', 'mehrere Treffer: die anderen warten auf die Wahl');
Akte::waehlen($a, 'p-1', 'Anna Muster');
check($d($b)['p_pid'] === 'p-1' && Akte::zweifel($d($b)) === '', 'gewählt: gilt auch dort');
array_pop($fhir->treffer);

// --- Von selbst (eArztbrief): eine Suche, füllt nur Leere, von Hand Gewähltes bleibt, Nachfrage bleibt ---
$fhir->suchen = 0;
$xml = ['vorgabe' => json_encode(['patient' => ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']])];
[$a, $b, $c] = $ids = $post([BRIEF, BRIEF . ' Teil 2', LABOR], [$xml, $xml, []]);
Wissen::anwenden($a); Wissen::anwenden($b);
check($wer($ids) === 'Mustermann:ki,Mustermann:ki,Mustermann:ki' && Akte::briefeZuordnen($k) === 1 && $fhir->suchen === 1, 'eArztbrief: einmal gesucht');
check($wer($ids) === 'Mustermann:gefunden,Mustermann:gefunden,Mustermann:gefunden' && Akte::zweifel($d($c)) !== '', 'alle zugeordnet; ohne Mensch bleibt am Labor die Nachfrage');
Akte::bestaetigen($a, 'Anna Muster');
check(Akte::zweifel($d($c)) === '', '„Patient stimmt“ am Brief genügt');
[$a, $b] = $ids = $post([BRIEF, LABOR], [['p_nachname' => 'Mustermann', 'p_vorname' => 'Max', 'p_geb' => '1970-04-01', 'p_stand' => 'ki']]);
Dokumente::setzen($b, ['p_nachname' => 'Musterfrau', 'p_vorname' => 'Erika', 'p_geb' => '1955-08-12', 'p_stand' => 'hand']);
Akte::zuordnen($k, $a);
check($wer($ids) === 'Mustermann:gefunden,Musterfrau:hand', 'von selbst überschreibt nie den von Hand gewählten');

// --- Spät fertig: übernimmt ohne eigene Suche; zwei Patienten in der Nachricht: entscheidet ein Mensch ---
[$a, $b, $c] = $ids = $post([BRIEF, '', FREMD], [[], ['status' => 'neu'], ['status' => 'neu']]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster'); Akte::zuordnen($k, $a, 'Anna Muster');
check($wer($ids) === 'Mustermann:gefunden,:,:' && str_contains(Geschwister::satz($a), 'folgt'), 'noch in Aufbereitung: folgt');
$fhir->suchen = 0;
foreach ([[$b, LABOR], [$c, FREMD]] as [$i, $t]) { Dokumente::setzen($i, ['status' => 'offen', 'text' => $t]); Wissen::anwenden($i); }
check($wer($ids) === 'Mustermann:gefunden,Mustermann:gefunden,:' && $fhir->suchen === 0 && Akte::zweifel($d($b)) === '', 'nachgezogen, der fremde nicht: ' . $wer($ids));
Dokumente::patientSpeichern($c, $erika, 'Anna Muster');
[$spaet] = $post([LABOR]);
Dokumente::setzen($spaet, ['nachricht' => $d($a)['nachricht']]);
Wissen::anwenden($spaet);
check($d($spaet)['p_nachname'] === '', 'zwei Patienten in der Nachricht: nicht raten');

// --- KI liest später sicher jemand anderen: nur Mitgezogenes weicht ---
$ki = ['vorname' => 'Erika', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1955-08-12'];
[$a, $b] = $post([BRIEF, LABOR]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
Dokumente::setzen($b, ['text' => "Befund Musterfrau Erika 12.08.1955\n" . LABOR]);
check(Geschwister::kiAnders($d($b), $ki) && !Geschwister::kiAnders($d($a), $ki) && !Geschwister::kiAnders($d($b), ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']), 'KI gegen mitgezogen');
Dokumente::patientSpeichern($b, $max, 'Anna Muster');
check(!Geschwister::kiAnders($d($b), $ki), 'hier von Hand gewählt: die KI ändert nichts');

// --- Derselbe Mensch ---
$p = static fn(string $v, string $n, string $g, string $nr = ''): array => ['p_vorname' => $v, 'p_nachname' => $n, 'p_geb' => $g, 'p_nummer' => $nr, 'p_pid' => ''];
check(Geschwister::gleich($p('Max', 'Müller', '1970-04-01'), $p('Max Peter', 'Mueller', '1970-04-01')) && !Geschwister::gleich($p('Tim', 'Muster', '2020-01-01'), $p('Tom', 'Muster', '2020-01-01'))
    && !Geschwister::gleich($p('Max', 'Muster', '1970-04-01'), $p('Max', 'Muster', '1940-04-01')) && !Geschwister::gleich($p('Max', 'Muster', '1970-04-01', '1'), $p('Max', 'Muster', '1970-04-01', '2')), 'Zwillinge, Vater und Sohn, Nummern');
[$a] = $post(["Brief über Tom Muster, geb. 01.01.2020, mit Befund der Praxis"], [$p('Tom', 'Muster', '2020-01-01') + ['p_stand' => 'ki']]);
check(Geschwister::anderer($d($a), $p('Tim', 'Muster', '2020-01-01') + ['p_stand' => 'hand']) && !Geschwister::anderer($d($a), $p('Tom', 'Muster', '2020-01-01') + ['p_stand' => 'hand']), 'Zwilling im Text');

// --- „Nur dieses Dokument“ ---
[$a, $b, $c] = $ids = $post([BRIEF, LABOR, LABOR]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
$vor = Geschwister::stand($b);
Geschwister::loesen($b, 'Anna Muster');
check(Akte::zweifel($d($b)) !== '' && Akte::zweifel($d($c)) === '', 'getrennt: eigene Nachfrage');
Dokumente::patientSpeichern($b, $erika, 'Anna Muster');
check($wer($ids) === 'Mustermann:hand,Musterfrau:hand,Mustermann:hand' && Geschwister::satz($b) === '' && Geschwister::satz($a) === 'Gilt für beide Dokumente dieser Nachricht.', 'andere Zuordnung nur hier');
wirft(static fn() => Geschwister::loesen($b, 'Anna Muster'), 'steht schon für sich');

// --- Ganzer Weg über die KI (Schlange der Basis nachgestellt): der Anhang ohne Namen übernimmt, der fremde behält das Gelesene ---
$mitKi = static function () use ($dir): PraxisherzModul {
    file_put_contents("$dir/verbindungen/dokumente.json", json_encode(['t2med_geraet' => ['datei' => "$dir/zugang/dokumente.json"],
        'ki' => ['ausgang' => "$dir/ki", 'anbieter' => [['id' => 'a1b2c3d4', 'name' => 'KI-Server', 'art' => 'lokal', 'extern' => false, 'modell' => 'm', 'modell_ton' => '', 'bereit' => true]]]]));
    return $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
};
Ki::speichern($mitKi(), ['anbieter' => 'a1b2c3d4']);
file_put_contents("$dir/ki/schlange.stand", json_encode(['zeit' => time(), 'anbieter' => ['a1b2c3d4' => ['grund' => 'beschaeftigt', 'ab' => 0]]]));
$lesen = ['status' => 'lesen', 'ki_stand' => ''];
$fremd = "Echobefund\nMusterfrau Erika 12.08.1955\nEchokardiographie ohne Befund, Kontrolle in einem Jahr.";      // ohne Wort „geb.“: erst die KI erkennt es
[$a, $b, $c] = $ids = $post([BRIEF, LABOR, $fremd], [$lesen, $lesen, $lesen]);
Ki::lauf($mitKi());
Dokumente::patientSpeichern($a, $max, 'Anna Muster');       // während die KI noch liest
check($wer($ids) === 'Mustermann:hand,Mustermann:hand,:', 'KI liest noch: der Anhang mit fremdem Namen wartet: ' . $wer($ids));
$fhir->suchen = 0;
foreach (glob("$dir/ki/w-*.json") ?: [] as $f) {
    $t = (string)json_decode((string)file_get_contents($f), true)['text'];
    $p = str_contains($t, 'Musterfrau') ? $ki : ['vorname' => '', 'nachname' => '', 'geburtsdatum' => ''];
    file_put_contents(substr($f, 0, -5) . '.ergebnis', json_encode(['stand' => 'fertig', 'text' => json_encode(['art' => 'sonstiges', 'zusammenfassung' => 'Test.', 'patient' => $p])]));
    unlink($f);
}
check(Ki::lauf($mitKi())[0] === 3 && $wer($ids) === 'Mustermann:hand,Mustermann:hand,Musterfrau:gefunden' && $fhir->suchen === 1, 'KI: der fremde bekommt seinen, die anderen bleiben: ' . $wer($ids) . ' ' . $fhir->suchen);
$k = $modul(true);

// --- Ohne Nachricht bleibt alles wie bisher ---
[$a] = $post([LABOR]); Dokumente::setzen($a, ['nachricht' => '']);
Dokumente::patientSpeichern($a, $max, 'Anna Muster');
check($d($a)['p_bestaetigt'] === '' && Geschwister::stand($a) === [] && Akte::zweifel($d($a)) !== '', 'einzelnes Dokument unverändert');

// --- Anzeige ---
[$a, $b] = $post([BRIEF, FREMD]);
Dokumente::patientSpeichern($a, $max, 'Anna Muster'); Dokumente::patientSpeichern($b, $erika, 'Anna Muster');
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => false];
$html = Ansicht::eingang('', ['id' => (string)$a], [], $k, 'eingang');
check(str_contains($html, 'Anhang 1 von 2 derselben Nachricht') && str_contains($html, 'id=' . $b) && str_contains($html, '(anderer Patient)') && str_contains($html, 'value="nachricht-loesen"') && str_contains($html, "Anhang\u{a0}2/2"), 'Zeile am Dokument, Link, Ausweg und Kennzeichnung in der Liste');
Ansicht::$r = ['eingang' => false, 'vidieren' => true, 'fax' => false, 'admin' => false];
$html = Ansicht::eingang('', ['id' => (string)$a], [], $k, 'vidieren');
check(str_contains($html, '/vidieren?id=' . $b) && !str_contains($html, 'nachricht-loesen'), 'Ärztin: Links in ihre Ansicht, kein Trennen');

// --- Wie im Browser: zuordnen, „Rückgängig“, „Nur dieses Dokument“ ---
const MARKE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
$aufruf = static function (string $uri, string $rechte, ?array $felder = null) use ($dir): string {
    $server = ['REQUEST_URI' => $uri, 'REQUEST_METHOD' => $felder !== null ? 'POST' : 'GET', 'PRAXISHERZ_PFAD' => '/dokumente', 'PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster',
        'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => $rechte, 'PRAXISHERZ_CSRF' => MARKE, 'HTTP_HOST' => 'praxisherz.example.org'];
    parse_str((string)parse_url($uri, PHP_URL_QUERY), $get);
    $wurzel = dirname(__DIR__, 3);
    $code = '$_SERVER = ' . var_export($server, true) . ' + $_SERVER; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export(($felder ?? []) + ['csrf' => MARKE], true) . '; register_shutdown_function(function () { echo "\n#ORT=" . ($GLOBALS["dk_ort"] ?? ""); });'
        . "require '$wurzel/core/php/modul/Praxisherz.php'; \$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', \$_SERVER, '$dir/verbindungen', '$dir/schluessel'); require '$wurzel/modules/dokumente/public/index.php';";
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_DOKUMENTE_TELEFON' => "$dir/fax", 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/ohne", 'PATH' => '/usr/bin:/bin']);
    fclose($r[0]); $aus = (string)stream_get_contents($r[1]); $err = (string)stream_get_contents($r[2]); proc_close($p);
    check(!preg_match('/(Warning|Notice|Deprecated|Fatal|Uncaught)/', $err), "PHP-Meldung bei $uri: $err");
    return $aus;
};
$modul(false);
[$a, $b, $c] = $ids = $post([BRIEF, LABOR, LABOR]);
$klick = static fn(string $aktion, int $id, array $mehr = [], string $rechte = 'eingang'): string => $aufruf('/dokumente/aktion', $rechte, ['aktion' => $aktion, 'id' => (string)$id, 'zurueck' => "/dokumente/?id=$id"] + $mehr);
$aus = $klick('patient', $b, $max);
check($wer($ids) === 'Mustermann:hand,Mustermann:hand,Mustermann:hand' && preg_match('/#ORT=\S*[?&]rg=(\d+)/', $aus, $m) === 1, 'ein Klick für alle drei: ' . $wer($ids) . substr($aus, -300));
$s = $aufruf("/dokumente/?id=$b&rg=$m[1]", 'eingang');
check(str_contains($s, 'Gilt für alle 3 Dokumente dieser Nachricht.') && str_contains($s, 'value="rueck"') && str_contains($s, 'Nur dieses Dokument'), 'Satz, „Rückgängig“ und „Nur dieses Dokument“ stehen auf der Seite');
$klick('rueck', (int)$m[1]);
check($wer($ids) === ':,:,:', '„Rückgängig“ nimmt alle drei zurück: ' . $wer($ids));
$klick('patient', $b, $max); $klick('nachricht-loesen', $c, [], 'fax');
check($d($c)['nachricht'] !== '', 'ohne Recht am Posteingang kein Trennen');
$klick('nachricht-loesen', $c); $klick('patient', $c, $erika);
check($d($c)['nachricht'] === '' && $wer($ids) === 'Mustermann:hand,Mustermann:hand,Musterfrau:hand', 'getrennt: eine andere Zuordnung gilt nur dort: ' . $wer($ids));
echo "dokumente: Geschwister ok\n";
