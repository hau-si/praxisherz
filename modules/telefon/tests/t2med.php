<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Telefonverzeichnis (Einlesen der Liste, Suche, Nummern), Statistik, Seiten. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Ansicht, Statistik, StatistikAnsicht, T2med, Verzeichnis};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-t2med-' . bin2hex(random_bytes(4));
mkdir("$dir/daten", 0700, true);
mkdir("$dir/schluessel", 0700);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'mfa1', 'PRAXISHERZ_ROLLE' => 'benutzer', 'PRAXISHERZ_CSRF' => str_repeat('c', 32)], "$dir/verbindungen", "$dir/schluessel");

// Nummern (dieselben Beispiele prüft tests/test_t2med.py für lib/anrufername.agi)
$faelle = json_decode((string)file_get_contents(__DIR__ . '/nummern.json'), true);
foreach ($faelle as [$roh, $vw, $soll]) check(Verzeichnis::schluessel($roh, $vw) === $soll, "Nummer $roh ($vw): " . var_export(Verzeichnis::schluessel($roh, $vw), true));
check(Verzeichnis::anzeige('49301234567') === '0301234567' && Verzeichnis::suchname('Jürgen', 'Groß') === 'juergen gross', 'Anzeige und Suchname');

// Patienten kommen nur über die CSV-Liste aus T2med (kein Abgleich über FHIR, Rückmeldung von T2med 15.12.2026).
check(!method_exists(Verzeichnis::class, 'starten') && !method_exists(Verzeichnis::class, 'schritt') && !method_exists(T2med::class, 'seite') && !method_exists(T2med::class, 'naechste'),
    'kein Laden aller Patienten über FHIR mehr');
check(!defined(T2med::class . '::DEMO_SCHLUESSEL'), 'kein Demo-Schlüssel im Quelltext');
check((new T2med([]))->ohneSchluessel() && !(new T2med(['api_key' => 'eigener-schluessel']))->ohneSchluessel(), 'fehlender Schlüssel erkannt');
Verzeichnis::einstellungenSpeichern(['anrufername' => '1']);
$kopf = 'Patientennummer;Vorname;Nachname;Geburtsdatum;"Telefon (Privat)";"Telefon (Mobil)"';
$liste = static fn(array $zeilen): string => $kopf . "\n" . implode("\n", $zeilen) . "\n";
$vier = [
    '4711;Max;Mustermann;01.01.1970;"030 1234567";"0170 1234567"',
    '4712;Maria;Mustermann;12.03.1975;"030 1234567";',
    '4713;Erika;Beispiel;05.05.1980;"+49 (0)40 9876543";',
    '4714;Jürgen;Groß;kaputt;"1234567";'];
PraxisherzPatienten::$ordner = "$dir/patienten";
check(Verzeichnis::stand()['anzahl'] === 0 && Verzeichnis::suchen('max') === [], 'ohne Verzeichnis der Basis: leer');
// Die Basis liest die Liste ein (Praxis → Patienten); das Telefon liest nur.
check(zentral("$dir/patienten", static function ($z) use ($liste, $vier) {
    $z::einstellungenSpeichern(['ortsvorwahl' => '030']);
    $n = $z::importAblegen($liste($vier));
    $z::abgleich(true);
    return $n;
}) === 4, 'Liste gelesen');
check(Verzeichnis::einstellungen()['ortsvorwahl'] === '030' && Verzeichnis::einstellungen()['anrufername'], 'Ortsvorwahl aus der Basis, Anrufername aus dem Telefon');
check(!method_exists(Verzeichnis::class, 'speichern') && !method_exists(Verzeichnis::class, 'importAblegen') && !method_exists(Verzeichnis::class, 'loeschen'), 'Telefon schreibt nicht ins Verzeichnis');
check(Verzeichnis::stand()['patienten'] === 4, 'Stand: ' . json_encode(Verzeichnis::stand()));

// Suche
$namen = fn(array $l) => array_map(fn($x) => Verzeichnis::name($x), $l);
check($namen(Verzeichnis::suchen('muster ma')) === ['Mustermann, Maria', 'Mustermann, Max'], 'Namensteile, Reihenfolge egal');
check($namen(Verzeichnis::suchen('max mustermann')) === ['Mustermann, Max'] && $namen(Verzeichnis::suchen('Mustermann, Max')) === ['Mustermann, Max'], 'Vor- und Nachname');
check($namen(Verzeichnis::suchen('juergen gross')) === ['Groß, Jürgen'] && $namen(Verzeichnis::suchen('groß')) === ['Groß, Jürgen'], 'Umlaute');
check($namen(Verzeichnis::suchen('4713')) === ['Beispiel, Erika'], 'Patientennummer');
check(count(Verzeichnis::suchen('030 1234567')) === 3 && $namen(Verzeichnis::suchen('0049409876543')) === ['Beispiel, Erika'], 'Telefonnummer');
check($namen(Verzeichnis::suchen('1234567')) === ['Groß, Jürgen', 'Mustermann, Maria', 'Mustermann, Max'], 'Nummer ohne Vorwahl (Ortsvorwahl), Endziffern');
check(Verzeichnis::suchen('%') === [] && Verzeichnis::suchen('') === [], 'leer und Platzhalter');
check(Verzeichnis::suchen('max')[0]['telefone'] === ['030 1234567', '0170 1234567'] && Verzeichnis::suchen('juergen')[0]['geburt'] === '', 'Telefone und ungültiges Geburtsdatum');
// Anrufer
check(Verzeichnis::nachNummer('+491701234567')['vorname'] === 'Max', 'Handy eindeutig');
check(Verzeichnis::nachNummer('0301234567') === null, 'zwei Patienten gleiche Nummer: kein Name');
check(Verzeichnis::nachNummer('unbekannt') === null && Verzeichnis::nachNummer('201') === null, 'unbekannt und Nebenstelle');
// Rauswählen vom PC: Name der gewählten Nummer am Telefon (Wunsch des Nutzers 21.12.2026), gleicher Schalter wie bei Anrufen von außen
check(\PraxisherzTelefon\Anrufe::zielName('+491701234567') === 'Mustermann, Max' && \PraxisherzTelefon\Anrufe::zielName('0301234567') === null
    && \PraxisherzTelefon\Anrufe::zielName('0309999999') === null, 'Name zur gewählten Nummer');
Verzeichnis::einstellungenSpeichern(['anrufername' => '']);
check(\PraxisherzTelefon\Anrufe::zielName('+491701234567') === null, 'ohne Anrufername auch beim Wählen kein Name');
Verzeichnis::einstellungenSpeichern(['anrufername' => '1']);
// Suchfeld am Symbol des Agenten: nur PCs mit eigenem Telefon, Namensteile oder Ziffern, ohne Faxnummern, gebremst
$A = \PraxisherzTelefon\Anrufe::class;
$fehler = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
check(str_contains($fehler(fn() => $A::pcSuche(['q' => 'muster', 'arbeitsplatz' => 'p1'])), 'gehört noch kein Telefon'), 'Suche nur mit Telefon am PC');
file_put_contents(\PraxisherzTelefon\Anlage::$data . '/plaetze.json', json_encode(['@p1' => '201']));
check($A::pcSuche(['q' => 'muster', 'arbeitsplatz' => 'p1'])['treffer'] === [] && $A::pcSuche(['q' => '01701234567', 'arbeitsplatz' => 'p1'])['treffer'] === [],
    'ohne Anmeldung am PC: keine Suche nach Patienten (nur Anrufer des Tages, tests/anrufer.php, und feste Einträge)');
zentral("$dir/patienten", fn($z) => $z::speichern(0, ['name' => 'Klinik Beispiel', 'gruppe' => 'Klinik', 'telefon' => '030 5550100'], 'fest'));
check($A::pcSuche(['q' => 'beisp kli', 'arbeitsplatz' => 'p1'])['treffer'][0]['nummer'] === '0305550100', 'feste Einträge findet sie');
check($A::pcSuche(['q' => 'm', 'arbeitsplatz' => 'p1'])['treffer'] === [] && $A::pcSuche(['q' => '12', 'arbeitsplatz' => 'p1'])['treffer'] === [], 'zu kurze Suche: nichts');
for ($i = 0; $i < $A::PC_SUCHE_JE_MINUTE; $i++) $A::pcSuche(['q' => 'bei', 'arbeitsplatz' => 'p1'], 1_800_000_000);
check(str_contains($fehler(fn() => $A::pcSuche(['q' => 'bei', 'arbeitsplatz' => 'p1'], 1_800_000_001)), 'Zu viele Suchen'), 'Suche gebremst');
check($A::pcSuche(['q' => 'bei', 'arbeitsplatz' => 'p1'], 1_800_000_100)['treffer'] !== [], 'nach einer Minute wieder');
zentral("$dir/patienten", fn($z) => $z::entfernen((int)$z::suchen('klinik')[0]['rid']));
@unlink(\PraxisherzTelefon\Anlage::$data . '/plaetze.json'); @unlink(\PraxisherzTelefon\Anlage::$data . '/pc-suche.json');
// Zuordnung eines Anliegens (wie die Middleware Kienzlefon-T2med): gemeinsame Nummer = alle, Name und Geburtsdatum entscheiden.
check($namen(Verzeichnis::alleNachNummer('+49301234567')) === ['Groß, Jürgen', 'Mustermann, Maria', 'Mustermann, Max'], 'gemeinsame Nummer: alle Patienten');
check(Verzeichnis::datum('12. Mai 1985') === '1985-05-12' && Verzeichnis::datum('01.01.1970') === '1970-01-01' && Verzeichnis::datum('1975-03-12') === '1975-03-12'
    && Verzeichnis::datum('31.02.1990') === '' && Verzeichnis::datum('unbekannt') === '', 'Geburtsdatum aus der Spracherkennung');
$pa = Verzeichnis::passende(['030 1234567'], 'Maria', 'Mustermann', '');
check($namen($pa) === ['Mustermann, Maria'] && $pa[0]['sicher'] && $pa[0]['gruende'] === ['nummer', 'name'], 'gemeinsame Nummer + Name: eindeutig');
$pa = Verzeichnis::passende(['030 1234567'], '', 'Mustermann', '');
check($namen($pa) === ['Mustermann, Maria', 'Mustermann, Max'], 'nur Nachname: beide zur Wahl');
$pa = Verzeichnis::passende(['+4930999999'], 'Max', 'Musterman', '1. Januar 1970');
check($namen($pa) === ['Mustermann, Max'] && $pa[0]['gruende'] === ['name', 'geburt'] && $pa[0]['sicher'], 'Nachname falsch verstanden: Vorname + Geburtsdatum');
$pa = Verzeichnis::passende(['030 1234567'], '', '', '');
check(count($pa) === 3 && !$pa[0]['sicher'], 'nur Nummer: alle, nicht sicher');
check(Verzeichnis::passende(['+4930999999'], 'Niemand', 'Unbekannt', '') === [], 'nichts gefunden');
check($namen(Verzeichnis::passende(['040 9876543'], '', '', ''))[0] === 'Beispiel, Erika', 'eindeutige Nummer');
// Zuordnung (Wunsch des Nutzers 16.12.2026): eindeutig von selbst, sonst bis 3 Vorschläge, mehr nur von Hand
$z = Verzeichnis::zuordnen(Verzeichnis::passende(['040 9876543'], '', '', '', 4));
check($z['p'] !== null && $z['p']['vorname'] === 'Erika', 'nur eine Nummer passt: automatisch');
$z = Verzeichnis::zuordnen(Verzeichnis::passende(['030 1234567'], 'Maria', 'Mustermann', '', 4));
check($z['p'] !== null && $z['p']['vorname'] === 'Maria', 'Nummer + Name: automatisch');
$z = Verzeichnis::zuordnen(Verzeichnis::passende(['030 1234567'], '', '', '', 4));
check($z['p'] === null && count($z['vorschlaege']) === 3 && !$z['zuviele'], 'drei zur Wahl');
$zuviel = array_fill(0, 4, ['sicher' => false, 'vorname' => 'X', 'nachname' => 'Y']);
check(Verzeichnis::zuordnen($zuviel) === ['p' => null, 'vorschlaege' => [], 'zuviele' => true], 'mehr als drei: nur von Hand');
check(Verzeichnis::zuordnen([]) === ['p' => null, 'vorschlaege' => [], 'zuviele' => false], 'keiner');
check(Verzeichnis::zumAnliegen(['telefon' => '040 9876543', 'vorname' => '(Aufnahme anhören)', 'nachname' => '(Aufnahme anhören)'])[0]['vorname'] === 'Erika', '„(Aufnahme anhören)“ ist kein Name');

// Statistik (Tabellen wie lib/telefon-ereignisse)
$s = "$dir/daten/statistik";
mkdir($s, 0700, true);
$pdo = new PDO("sqlite:$s/statistik.sqlite");
$pdo->exec('CREATE TABLE anrufe (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, stunde INTEGER NOT NULL, wochentag INTEGER NOT NULL);
    CREATE TABLE routen (id TEXT NOT NULL, route TEXT NOT NULL, PRIMARY KEY (id, route));
    CREATE TABLE warten (id TEXT PRIMARY KEY, zeit INTEGER NOT NULL, tag TEXT NOT NULL, ergebnis TEXT NOT NULL, sekunden INTEGER NOT NULL);');
$jetzt = strtotime('2026-11-26 10:30:00 Europe/Berlin');
foreach ([[0, 9, 'prescription', 'angenommen', 40], [0, 10, 'prescription', 'angenommen', 80], [0, 10, 'appointment', 'aufgelegt', 200], [1, 8, 'queue', 'angenommen', 30], [20, 9, 'referral', '', 0]] as $i => [$tagZurueck, $std, $route, $erg, $sek]) {
    $t0 = strtotime(date('Y-m-d', $jetzt - $tagZurueck * 86400) . " $std:15:00 Europe/Berlin");
    $pdo->prepare('INSERT INTO anrufe VALUES (?, ?, ?, ?, ?)')->execute(["c$i", $t0, date('Y-m-d', $t0), $std, (int)date('N', $t0)]);
    $pdo->prepare('INSERT INTO routen VALUES (?, ?)')->execute(["c$i", $route]);
    if ($erg !== '') $pdo->prepare('INSERT INTO warten VALUES (?, ?, ?, ?, ?)')->execute(["c$i", $t0, date('Y-m-d', $t0), $erg, $sek]);
}
$a = Statistik::auswerten('woche', $jetzt);
check($a['heute'] === 3 && $a['zeitraum'] === 4 && $a['angenommen'] === 75 && $a['warten'] === 50 && $a['aufgelegt'] === 1 && $a['rueckruf'] === 0, 'Kennzahlen: ' . json_encode($a));
(static function () use ($dir, $jetzt): void {
    $f = glob("$dir/{,*/}statistik/statistik.sqlite", GLOB_BRACE)[0];
    $con = new PDO('sqlite:' . $f);
    $con->exec("INSERT INTO warten (id, zeit, tag, ergebnis, sekunden) VALUES ('q:rr', $jetzt, '" . date('Y-m-d', $jetzt) . "', 'rueckruf', 130)");
    $a = PraxisherzTelefon\Statistik::auswerten('monat', $jetzt);
    check($a['rueckruf'] === 1 && $a['aufgelegt'] === 1 && $a['angenommen'] === 60 && $a['warten'] === 50, 'Rückruf gewünscht: eigener Wert ' . json_encode($a));
    check(str_contains(PraxisherzTelefon\StatistikAnsicht::statistik($a, 'monat'), '1-mal Rückruf gewünscht'), 'Statistik zeigt ihn');
    $con->exec("DELETE FROM warten WHERE id = 'q:rr'");
})();
check($a['routen'] == ['Rezept' => 2, 'Termin' => 1, 'Praxis (persönlich)' => 1] && count($a['verlauf']) === 14 && $a['verlauf']['2026-11-26'] === 3, 'Anliegen und Verlauf');
check($a['muster'][4][10] === 2, 'Wochenmuster (Donnerstag 10 Uhr)');
check(Statistik::auswerten('monat', $jetzt)['routen']['Überweisung'] === 1, 'Monat');
check(Statistik::heute($jetzt) === ['anrufe' => 3, 'routen' => ['Rezept' => 2, 'Termin' => 1], 'warten' => 60], 'Leiste heute');
Ansicht::$statistik = true;
$html = StatistikAnsicht::statistik($a, 'woche');
check(str_contains($html, '75 %') && str_contains($html, '0:50') && str_contains($html, 'tf-muster') && str_contains($html, 'aria-current="page"') && !str_contains($html, 'style="'), 'Statistik-Seite ohne Inline-Styles');
check(str_contains(StatistikAnsicht::statistik(['daten' => false] + Statistik::auswerten('woche', $jetzt), 'woche'), 'Noch keine Anrufe'), 'leere Statistik');

// Anrufe: Namen und Akte, Suchfeld
Ansicht::$patienten = true; Ansicht::$csrf = 'x';
$stand = ['laeuft' => true, 'sprachmenue' => 0, 'warteschlange' => [['schlange' => 'praxis', 'nummer' => '01701234567', 'wahl' => '01701234567', 'warten' => '0:35'], ['schlange' => 'praxis', 'nummer' => '0151 9876543', 'wahl' => '01519876543', 'warten' => '0:10']],
    'telefone' => [['nummer' => '201', 'name' => 'Empfang', 'art' => 'belegt', 'partner' => '+49409876543', 'dauer' => '2:10']]];
$html = Ansicht::anrufeStand($stand, 'x', true);
check(str_contains($html, '<strong>Mustermann, Max</strong>') && str_contains($html, 'data-akte="4711"') && str_contains($html, 'Beispiel, Erika') && str_contains($html, 'data-suche="01519876543"'), 'Namen, Akte, Suchen');
Ansicht::$patienten = false;
check(!str_contains(Ansicht::anrufeStand($stand, 'x', true), 'Mustermann'), 'ohne Recht keine Namen');
// Feste Nummern überstehen ein erneutes Einlesen und „Patienten löschen“.
zentral("$dir/patienten", static function ($z) use ($liste, $vier) {
    $z::speichern(0, ['name' => 'Apotheke am Markt', 'gruppe' => 'Apotheke', 'telefon' => '030 1234590'], 'fest');
    $z::importAblegen($liste($vier));
    $z::abgleich(true, 't2med', true);
});
check(Verzeichnis::stand()['fest'] === 1 && Verzeichnis::stand()['patienten'] === 4 && Verzeichnis::name(Verzeichnis::nachNummer('030 1234590')) === 'Apotheke am Markt', 'feste Nummer bleibt beim erneuten Einlesen: ' . json_encode(Verzeichnis::stand()));
zentral("$dir/patienten", static fn($z) => $z::loeschen());
check(Verzeichnis::stand()['patienten'] === 0 && Verzeichnis::stand()['fest'] === 1, 'Patienten gelöscht, feste Nummer bleibt');
// Ortsvorwahl in der Basis geändert ⇒ mit Sprachmenü schreibt das Telefon die Wahlregeln beim nächsten Hinweis-Abruf neu (einmal).
$angewendet = 0;
Anlage::$runner = static function (string $aktion) use (&$angewendet): array { if ($aktion === 'anwenden') $angewendet++; return ['ok' => true]; };
check(!Anlage::vorwahlNachziehen($k), 'ohne Anlage nichts');
file_put_contents("$dir/daten/anlage.json", json_encode(['kienzlefon' => ['aktiv' => true]]));
Anlage::anwenden($k);
check(!Anlage::vorwahlNachziehen($k) && $angewendet === 1, 'gleiche Vorwahl: nichts');
zentral("$dir/patienten", static fn($z) => $z::einstellungenSpeichern(['ortsvorwahl' => '089']));
check(Anlage::vorwahlNachziehen($k) && $angewendet === 2 && !Anlage::vorwahlNachziehen($k) && $angewendet === 2, 'neue Vorwahl: einmal neu angewendet');
Anlage::$runner = null;
echo "t2med.php: alles in Ordnung\n";
