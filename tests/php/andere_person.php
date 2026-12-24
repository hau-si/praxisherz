<?php
declare(strict_types=1);
// Einlesen aus T2med: Hinter einer Patientennummer steht jetzt jemand anderes (Name UND Geburtsdatum anders). Von der früheren Person bleibt nichts – auch keine
// vorgemerkte Erinnerung –, und die Vorschau sagt es vorher. Heirat, berichtigtes Geburtsdatum oder andere Schreibweise löschen nichts. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Recall, Verzeichnis, Zeiten};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
foreach (['patienten', 'aus', 'meld', 'sono', 'dok'] as $d) mkdir("$dir/$d");
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::zuruecksetzen();
Recall::$ausgang = "$dir/aus"; Recall::$meldungen = "$dir/meld"; Recall::$tagesstand = "$dir/tag.json"; Recall::$sono = "$dir/sono"; Recall::$dokumente = "$dir/dok";
Verzeichnis::einstellungenSpeichern(['ortsvorwahl' => '030']);
$recall = new Recall($env->db, new Zeiten($env->db), $dir, ['name' => 'Praxis Beispiel', 'telefon' => '030 1234500', 'signatur' => 'Ihr Praxisteam']);
[$ab] = admin_browser($env, 'adele');

$gelesen = static function (string ...$zeilen): array { Verzeichnis::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat);E-Mail\n" . implode("\n", $zeilen) . "\n"); return Verzeichnis::abgleich(); };
$heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100'], 'fest', 'Anna');

$meldung = static fn(string $nr): string => Verzeichnis::melden(['format' => 1, 'patient' => ['nummer' => $nr, 'nachname' => 'Vorher', 'vorname' => 'Pia', 'geburtsdatum' => '1950-02-01'], 'email' => 'vorher@example.org', 'handy' => '0170 5550001', 'einwilligung' => 'ja'], 'fragebogen');

/** Patient mit allem, was am Eintrag hängen kann. Liefert seine Kennung. */
$voll = static function (string $nr, bool $vonHand) use ($heim, $recall, $gelesen, $meldung): int {
    $gelesen("$nr;Pia;Vorher;01.02.1950;030 7770001;"); Verzeichnis::abgleich(true);
    $rid = (int)Verzeichnis::nachPatientennummer($nr)['rid'];
    check($meldung($nr) === 'ok', "$nr: Kontakt gemeldet");
    if ($vonHand) Verzeichnis::speichern($rid, ['nummer' => $nr, 'vorname' => 'Pia', 'nachname' => 'Vorher', 'geburt' => '01.02.1950', 'tel' => ['030 7770001', '030 7770002'], 'email' => 'vorher@example.org',
        'handy' => '0170 5550001', 'rechnung' => 'mail', 'dokumente' => 'mail', 'passwort' => 'geb', 'geschlecht' => 'female', 'anschrift' => 'Vorherweg 1'], 'patient', 'Anna');
    foreach (['sms', 'erinnerung'] as $art) Verzeichnis::einwilligungSetzen($rid, 'ja', 'muendlich', 'Anna', null, $art);
    Verzeichnis::einwilligungSetzen($rid, 'ja', 'hand', 'Anna', null, 'abrechnung');
    Verzeichnis::versicherungSetzen($rid, 'privat', 'Anna');
    Verzeichnis::geprueftSetzen($rid, 'Anna');
    Verzeichnis::heimSetzen($rid, $heim, 0, '214', 'Anna');
    Verzeichnis::notizSpeichern($rid, 'Notiz zur Person vorher', 'Anna');
    Verzeichnis::auskunftSpeichern($rid, 0, ['name' => 'Tom Vorher', 'art' => 'kind', 'telefon' => '0170 5550009', 'umfang' => 'alles'], 'Anna');
    $recall->vormerken($rid, 2, Zeiten::lang(Zeiten::heute()), 'Anna');
    return $rid;
};
$posten = static fn(int $rid): int => (int)(new PDO("sqlite:$dir/recall.sqlite"))->query("SELECT COUNT(*) FROM posten WHERE rid = $rid")->fetchColumn();
/** Alles, was in patienten.sqlite noch zur alten Kennung oder mit „vorher“ zu finden ist (Tabelle => Zeilen); ohne die gelesene Liste. */
$reste = static function (int $rid): array {
    $db = new PDO('sqlite:' . Verzeichnis::datei(), null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $o = [];
    foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT IN ('imp', 'sqlite_sequence', 'meta')")->fetchAll(PDO::FETCH_COLUMN) as $t)
        foreach ($db->query("SELECT * FROM $t")->fetchAll() as $z) if ((int)($z['rid'] ?? 0) === $rid || preg_match('/vorher|555000|777000/i', (string)json_encode($z))) $o[$t][] = $z;
    return $o;
};

// ---- Ohne eigene Änderung und (T2med übernehmen, zusammenführen) mit: alles weg ----
foreach ([['501', false, 't2med'], ['502', true, 't2med'], ['503', true, 'beide']] as [$nr, $vonHand, $wahl]) {
    $rid = $voll($nr, $vonHand);
    check(count($reste($rid)) >= 5 && $posten($rid) === 1, "$nr: vorher alles da: " . implode(', ', array_keys($reste($rid))));
    $v = $gelesen("$nr;Max;Nachfolger;09.09.1980;030 8880001;");
    check([$v['andere'], $v['andere_eigen'], $v['abweichend'], $v['geaendert']] === ($vonHand ? [0, 1, 1, 0] : [1, 0, 0, 0]) && $v['andere_liste'][0]['hier']['nachname'] === 'Vorher', "$nr: Vorschau zählt: " . json_encode($v));
    $s = $ab->get('/verwaltung/patienten?ansicht=pruefen')->body;
    check(str_contains($s, 'andere Person hinter derselben Patientennummer') && str_contains($s, 'Alles zur früheren Person wird entfernt') && str_contains($s, 'vorgemerkte Erinnerungen') && str_contains($s, 'Andere Person hinter derselben Nummer ansehen')
        && str_contains($s, 'davon andere Person') === $vonHand, "$nr: Vorschau sagt es");
    check($reste($rid) !== [] && $posten($rid) === 1, "$nr: Vorschau ändert nichts");
    $r = $ab->post('/verwaltung/patienten', ['aktion' => 'import-anwenden', 'wahl' => $wahl]);
    check($r->status === 303 && str_contains($ab->follow()->body, 'Bei 1 Patientennummer steht jetzt eine andere Person'), "$nr: Meldung danach");
    $e = Verzeichnis::nachPatientennummer($nr);
    check($reste($rid) === [], "$nr ($wahl): von der früheren Person bleibt nichts: " . json_encode($reste($rid), JSON_UNESCAPED_UNICODE));
    check(Verzeichnis::eintrag($rid) === null && (int)$e['rid'] > $rid && $e['nachname'] === 'Nachfolger' && array_column($e['nummern'], 'original') === ['030 8880001'], "$nr: eigener Eintrag mit neuer Kennung");
    foreach (['email', 'handy', 'rechnung', 'dokumente', 'passwort', 'einw', 'einw_sms', 'einw_erinnerung', 'einw_abrechnung', 'versicherung', 'geschlecht', 'anschrift', 'zimmer', 'geprueft_quelle'] as $f) check((string)$e[$f] === '', "$nr: $f leer");
    check((int)$e['heim'] === 0 && (int)$e['geprueft'] === 0 && (int)$e['anfrage'] === 0 && array_keys(Verzeichnis::herkunft($e)) === ['nummer_seit'] && Verzeichnis::nummerSeit($nr) > 0 && Verzeichnis::notizen((int)$e['rid']) === [] && Verzeichnis::auskunftVon((int)$e['rid']) === [], "$nr: auch sonst nichts");
    $verlauf = Verzeichnis::verlauf((int)$e['rid']);
    check(array_column($verlauf, 'text') === ['Andere Person hinter dieser Nummer, Angaben entfernt'] && $verlauf[0]['wer'] === 'Adele', "$nr: Verlauf ohne Namen: " . json_encode($verlauf, JSON_UNESCAPED_UNICODE));
    // Eine verspätete Antwort der früheren Person (sie nennt die alte Nummer) landet nicht bei der neuen
    check($meldung($nr) === 'nummer' && Verzeichnis::eintrag((int)$e['rid'])['email'] === '' && Verzeichnis::eintrag((int)$e['rid'])['einw'] === '', "$nr: verspätete Meldung abgelehnt");
    // Recall: sofort nirgends mehr zu sehen, beim nächsten Lauf des Dienstes auch aus der Datei weg; die neue Person hat nichts vorgemerkt
    check($recall->liste(0, 'faellig') === [] && $recall->fuerPatient((int)$e['rid']) === [], "$nr: keine Erinnerung für die neue Person");
    $recall->lauf();
    check($posten($rid) === 0 && $posten((int)$e['rid']) === 0 && !glob("$dir/aus/*"), "$nr: Erinnerung entfernt, nichts verschickt");
}

// ---- Schon eingereiht: geht an niemanden mehr ----
$rid = $voll('504', false);
Verzeichnis::einwilligungSetzen($rid, 'ja', 'muendlich', 'Anna', null, 'erinnerung');
check($recall->schicken(2, 'Anna') === 1, 'eingereiht');
$gelesen('504;Max;Nachfolger;09.09.1980;030 8880001;nachfolger@example.org'); Verzeichnis::abgleich(true);
$jetzt = (int)strtotime('2026-12-22 10:00:00');
file_put_contents("$dir/meld/recall-briefkasten.json", json_encode(['format' => 1, 'url' => 'https://bogen.example.org', 'abbestellen' => true, 'zeit' => $jetzt]));
check($recall->lauf($jetzt)['uebergeben'] === 0 && $recall->wartend() === 0 && !glob("$dir/aus/*") && Verzeichnis::nachPatientennummer('504')['email'] === 'nachfolger@example.org', 'Warteliste: nichts an die neue Person');

// ---- „Verwerfen“: Der eigene Eintrag bleibt ganz, wie er ist ----
$rid = $voll('505', true);
$gelesen('505;Max;Nachfolger;09.09.1980;030 8880001;'); $v = Verzeichnis::abgleich(true, 'hand');
check($v['ersetzt'] === 0 && Verzeichnis::eintrag($rid)['email'] === 'vorher@example.org' && count(Verzeichnis::notizen($rid)) === 1 && $posten($rid) === 1, 'eigene Fassung behalten: nichts entfernt');

// ---- Dieselbe Person: nichts geht verloren ----
foreach (['Heirat' => 'Pia;Neu-Name;01.02.1950', 'Geburtsdatum berichtigt' => 'Pia;Vorher;02.01.1950', 'Titel und zweiter Vorname, Geburtsdatum berichtigt' => 'Pia Maria;Dr. Vorher;02.01.1950',
    'Geburtsdatum fehlt, neuer Nachname' => 'Pia;Neu-Name;'] as $was => $neu) {
    static $n = 510; $nr = (string)$n++;
    $rid = $voll($nr, false);
    $v = $gelesen("$nr;$neu;030 7770001;");
    check([$v['andere'], $v['andere_eigen'], $v['geaendert']] === [0, 0, 1] && !str_contains($ab->get('/verwaltung/patienten?ansicht=pruefen')->body, 'andere Person hinter'), "$was: keine andere Person: " . json_encode($v));
    Verzeichnis::abgleich(true);
    $e = Verzeichnis::eintrag($rid); $recall->lauf($jetzt);
    check($e !== null && $e['email'] === 'vorher@example.org' && $e['handy'] !== '' && $e['einw'] === 'ja' && $e['versicherung'] === 'privat' && (int)$e['heim'] === $heim && count(Verzeichnis::notizen($rid)) === 1
        && count(Verzeichnis::auskunftVon($rid)) === 1 && $posten($rid) === 1, "$was: alles bleibt");
}
// Dieselbe Person – im Zweifel immer, denn sonst wird gelöscht. Beide Richtungen, auch mit dem Namen in einem Feld.
$andere = static function (string $x, string $y): bool {
    $p = static function (string $s): array { [$v, $n, $g] = explode(';', $s); return ['vorname' => $v, 'nachname' => $n, 'geburt' => $g]; };
    $e = Verzeichnis::anderePerson($p($x), $p($y));
    check($e === Verzeichnis::anderePerson($p($y), $p($x)), "in beiden Richtungen gleich: $x / $y");
    return $e;
};
foreach ([
    'Heirat' => ['Pia;Vorher;1950-02-01', 'Pia;Neuname;1950-02-01'], 'Heirat und Rufname, Geburtsdatum gleich' => ['Pia Maria;Vorher;1950-02-01', 'Mia;Neuname;1950-02-01'],
    'Heirat und Zahlendreher Tag/Monat' => ['Pia;Vorher;1950-02-01', 'Pia;Neuname;1950-01-02'], 'Heirat und Jahr berichtigt' => ['Pia;Vorher;1950-02-01', 'Pia;Neuname;1960-02-01'],
    'Rufname statt Taufname, Tag berichtigt' => ['Johannes;Beispiel;1950-02-01', 'Hans;Beispiel;1950-02-11'],
    'Doppelname, Datum ganz anders' => ['Pia;Vorher;1950-02-01', 'Pia;Vorher-Neuname;1961-07-19'], 'Doppelname gedreht' => ['Pia;Vorher-Neuname;1950-02-01', 'Pia;Neuname Vorher;1961-07-19'],
    'Umlaute' => ['Jörg;Müller Lang;1950-01-01', 'Joerg;Mueller-Lang;1961-07-19'], 'Umlaut ohne Punkte' => ['Jörg;Müller;1950-01-01', 'Jorg;Muller;1961-07-19'],
    'Umlaut zusammengesetzt' => ["Jo\u{308}rg;Mu\u{308}ller;1950-01-01", 'Jörg;Müller;1961-07-19'], 'Eszett' => ['Pia;Groß;1950-01-01', 'Pia;Gross;1961-07-19'], 'Akzent' => ['Ayşe;Şahin;1950-01-01', 'Ayse;Sahin;1961-07-19'],
    'Titel' => ['Dr. med. Pia;Vorher;1950-01-01', 'Pia;Prof. Dr. Vorher;1961-07-19'], 'Vorsatz' => ['Pia;von der Beispiel;1950-01-01', 'Pia;Beispiel;1961-07-19'],
    'vertauscht' => ['Pia;Vorher;1950-01-01', 'Vorher;Pia;1961-07-19'], 'vertauscht, Datum fehlt' => ['Pia;Vorher;', 'Vorher;Pia;1961-07-19'], 'vertauscht, zweiter Vorname' => ['Pia Maria;Vorher;', 'Vorher;Pia;'],
    'Vornamen zusammen' => ['Anna-Lena;Beispiel;1950-01-01', 'Annalena;Beispiel;1961-07-19'], 'andere Reihenfolge' => ['Maria Pia;Beispiel;1950-01-01', 'Pia Maria;Beispiel;1961-07-19'],
    'Tippfehler' => ['Pia;Meier;1950-01-01', 'Pia;Meyer;1961-07-19'], 'Name in einem Feld' => [';Vorher Pia;1950-01-01', 'Pia;Vorher;1961-07-19'],
    'Datum fehlt, Heirat' => ['Pia;Vorher;', 'Pia;Neuname;1950-01-01'], 'Datum fehlt, Rufname' => ['Johannes;Beispiel;1950-01-01', 'Hans;Beispiel;'], 'ein Wort ohne Datum' => ['Vorher;;', 'Pia;Neuname;1950-01-01'], 'Name fehlt' => [';;1950-01-01', 'Pia;Beispiel;1961-07-19'],
] as $was => [$x, $y]) check(!$andere($x, $y), "dieselbe Person: $was");
foreach (['ganz anders' => ['Pia;Vorher;1950-02-01', 'Max;Nachfolger;1980-09-09'], 'nur der Tag gleich' => ['Pia;Vorher;1950-02-01', 'Max;Nachfolger;1950-02-11'], 'gleicher Nachname' => ['Pia;Beispiel;1950-02-01', 'Udo;Beispiel;1980-05-17'],
    'gleicher Vorname' => ['Pia;Vorher;1950-02-01', 'Pia;Nachfolger;1980-05-17'], 'fremde Schrift' => ['Иван;Петров;1950-02-01', 'Олег;Сидоров;1960-07-19'], 'Datum fehlt' => ['Pia;Vorher;', 'Max;Nachfolger;1980-09-09'],
    'nur der Anfangsbuchstabe gleich' => ['Karl G.;Vorher;1950-02-01', 'Otto G.;Nachfolger;1980-09-09'], 'Name in einem Feld' => [';Vorher Pia;1950-02-01', 'Max;Nachfolger;1980-09-09']] as $was => [$x, $y]) check($andere($x, $y), "andere Person: $was");
// Module suchen über Nummer, Name und Geburtsdatum: Mit den Angaben der früheren Person findet niemand die neue – kein Vorbelegen ihrer Adresse, kein Versand an sie
$neu = Verzeichnis::nachPatientennummer('501');
check(Verzeichnis::finden('501', 'Pia', 'Vorher', '1950-02-01') === null && Verzeichnis::finden('501', '', 'Pia Vorher', '1950-02-01') === null && Verzeichnis::sicher(['nummer' => '501', 'vorname' => 'Pia', 'nachname' => 'Vorher', 'geburtsdatum' => '1950-02-01']) === null, 'frühere Person nicht gefunden');
check((int)Verzeichnis::finden('501', '', '', '')['rid'] === (int)$neu['rid'] && (int)Verzeichnis::finden('501', 'Max', 'Nachfolger', '1980-09-09')['rid'] === (int)$neu['rid'], 'neue Person gefunden');
check(!Verzeichnis::dieselbePerson(['nummer' => '501', 'vorname' => 'Pia', 'nachname' => 'Vorher', 'geburtsdatum' => '1950-02-01'], ['nummer' => '501', 'vorname' => 'Max', 'nachname' => 'Nachfolger', 'geburtsdatum' => '1980-09-09'])
    && Verzeichnis::dieselbePerson(['nummer' => '501', 'vorname' => 'Pia', 'nachname' => 'Vorher', 'geburtsdatum' => '1950-02-01'], ['nummer' => '501', 'vorname' => 'Pia', 'nachname' => 'Neuname', 'geburtsdatum' => '1950-02-01']), 'gleiche Nummer');

// ---- Patientennummer hier von Hand geändert: Die frei gewordene Nummer lässt sich neu einlesen ----
$gelesen('530;Kim;Muster;03.03.1970;;'); Verzeichnis::abgleich(true);
$kim = (int)Verzeichnis::nachPatientennummer('530')['rid'];
Verzeichnis::speichern($kim, ['nummer_aendern' => '1', 'nummer' => '531', 'vorname' => 'Kim', 'nachname' => 'Muster', 'geburt' => '03.03.1970'], 'patient', 'Anna');
$gelesen('530;Udo;Muster;04.04.1980;;', '531;Kim;Muster;03.03.1970;;'); Verzeichnis::abgleich(true);
check(Verzeichnis::nachPatientennummer('530')['vorname'] === 'Udo' && (int)Verzeichnis::nachPatientennummer('531')['rid'] === $kim, 'beide Nummern richtig');
echo "Andere Person hinter der Patientennummer in Ordnung.\n";
