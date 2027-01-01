<?php
declare(strict_types=1);
// Absender und Verzeichnis der Praxis: an E-Mail- und KIM-Adresse erkennen, bei Scans nur ein eindeutiger Vorschlag, Unbekannte mit einem Klick
// eintragen, Patienten nie als Einrichtung. Mit dem echten Verzeichnis der Basis. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use Praxisherz\Core\Verzeichnis;
use PraxisherzDokumente\{Dokumente, Faxen, Speicher, Wissen};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } check(false, $msg); }
$dir = sys_get_temp_dir() . '/dokumente-absender-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax', 'meldungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/daten";
Faxen::$austausch = "$dir/fax";
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster'], "$dir/verbindungen", "$dir/schluessel");
PraxisherzPatienten::$ordner = "$dir/patienten";
PraxisherzPatienten::$meldungen = "$dir/meldungen";
/** Dokument, wie es nach Aufbereitung und KI an der Anmeldung liegt. */
$neu = function (string $quelle, string $herkunft, array $felder = []): array {
    static $n = 0;                                 // gleicher Inhalt käme nur einmal an
    $id = Dokumente::anlegen($quelle, dk_text_pdf([['Brief ' . ++$n]]), $herkunft);
    Dokumente::setzen($id, $felder + ['status' => 'offen']);
    return Dokumente::eins($id);
};

// Noch kein Verzeichnis: nichts vorschlagen, nichts anbieten
check(Wissen::einrichtung($neu('email', 'befund@labor.example.org')) === null && Wissen::neuerAbsender($neu('email', 'befund@labor.example.org', ['absender' => 'Labor'])) === 'nein', 'ohne Verzeichnis bleibt alles wie bisher');

dk_verzeichnis("$dir/patienten", [
    ['name' => 'Labor Beispielstadt', 'kurz' => 'Labor B', 'email' => 'Befund@labor.example.org', 'fax' => '030 7770001', 'symbol' => 'labor'],
    ['name' => 'Klinikum Beispielstadt', 'kurz' => 'KH Beispiel', 'kim' => 'klinikum@kim.example.org', 'telefon' => '030 7770100', 'symbol' => 'krankenhaus'],
    ['name' => 'Praxis Dr. Muster', 'email' => 'post@mvz.example.org'], ['name' => 'Praxis Dr. Beispiel', 'email' => 'post@mvz.example.org']]);
Verzeichnis::$nurLesen = false;
Verzeichnis::speichern(0, ['nachname' => 'Mustermann', 'vorname' => 'Erna', 'geburt' => '01.02.1950', 'email' => 'erna.mustermann@example.org', 'tel' => ['030 8880001'], 'tel_art' => ['Privat']], 'patient', 'Test');
Verzeichnis::zuruecksetzen();

// ---- E-Mail und KIM -------------------------------------------------------------------------------------------------
$d = $neu('email', 'Befundstelle <befund@LABOR.example.org>', ['absender' => 'noreply']);
Wissen::anwenden((int)$d['id'], true);
$d = Dokumente::eins((int)$d['id']);
check($d['absender'] === 'Labor Beispielstadt' && $d['kurz'] === 'Labor B', 'E-Mail-Adresse erkannt: ' . $d['absender'] . ' / ' . $d['kurz']);
$d = $neu('kim', 'klinikum@kim.example.org');
Wissen::anwenden((int)$d['id']);
check(Dokumente::eins((int)$d['id'])['absender'] === 'Klinikum Beispielstadt', 'KIM-Adresse erkannt');
check(Wissen::einrichtung($neu('email', 'post@mvz.example.org')) === null, 'dieselbe Adresse bei zwei Einrichtungen: nicht raten');
check(Wissen::einrichtung($neu('email', 'erna.mustermann@example.org')) === null, 'Adresse einer Patientin ist nie eine Einrichtung');
// Rang: Regel > Verzeichnis > Gelerntes
$l = $neu('email', 'befund@labor.example.org');
Wissen::lernen($l, ['art' => 'labor', 'absender' => 'Gelernt', 'kurz' => 'Gelernt']);
Wissen::anwenden((int)$l['id']);
$l = Dokumente::eins((int)$l['id']);
check($l['absender'] === 'Labor Beispielstadt' && $l['art'] === 'labor', 'Verzeichnis vor Gelerntem, die gelernte Art bleibt');
Wissen::regelSpeichern(['name' => 'Labor', 'quelle' => 'email', 'herkunft' => 'labor.example.org', 'absender' => 'Laut Regel'], []);
Wissen::anwenden((int)$l['id']);
check(Dokumente::eins((int)$l['id'])['absender'] === 'Laut Regel', 'Regel vor Verzeichnis');
Wissen::regelLoeschen(Wissen::regeln()[0]['id']);

// ---- Scans: nur ein eindeutiger Vorschlag, nie von selbst -----------------------------------------------------------
$scan = fn(string $gelesen, string $text = '', string $quelle = 'scan'): array => $neu($quelle, '', ['absender' => $gelesen, 'abs_ki' => $gelesen, 'text' => $text]);
$s = $scan('Klinikum Beispielstadt, Abteilung für Neurologie');
Wissen::anwenden((int)$s['id'], true);
check(Dokumente::eins((int)$s['id'])['absender'] === $s['absender'], 'Scan: nichts wird von selbst eingesetzt');
$v = Wissen::vorschlag($s);
check($v === ['absender' => 'Klinikum Beispielstadt', 'kurz' => 'KH Beispiel', 'bid' => $v['bid'], 'woher' => 'verzeichnis'], 'Name im gelesenen Absender: ' . json_encode($v));
check((Wissen::vorschlag($scan('', "Befund\nTel. 030 / 777 01-00\nFax 030 9999999"))['absender'] ?? '') === 'Klinikum Beispielstadt', 'Telefonnummer im Briefkopf, auch ohne KI');
check((Wissen::vorschlag($scan('Labor', 'Rückfragen an befund@labor.example.org.', 'foto'))['absender'] ?? '') === 'Labor Beispielstadt', 'E-Mail-Adresse im Text');
check(Wissen::vorschlag($scan('Klinikum Beispielstadt', 'Kopie an befund@labor.example.org')) === null, 'zwei Einrichtungen im Dokument: kein Vorschlag');
check(Wissen::vorschlag($scan('Kreisklinik Musterort', 'Tel. 030 8880001')) === null, 'Nummer einer Patientin: kein Vorschlag');
check(Wissen::vorschlag($scan('Klinikum')) === null && Wissen::vorschlag($scan('Praxis')) === null, 'zu allgemein: kein Vorschlag');
check(Wissen::vorschlag($neu('scan', '', ['absender' => 'Von Hand', 'abs_ki' => 'Klinikum Beispielstadt'])) === null, 'von Hand eingetragen: kein Vorschlag mehr');
wirft(fn() => Wissen::vorschlagNehmen((int)$s['id'], 'Etwas anderes', 'Anna Muster'), 'veralteter Vorschlag');
Wissen::vorschlagNehmen((int)$s['id'], 'Klinikum Beispielstadt', 'Anna Muster');
$s = Dokumente::eins((int)$s['id']);
check($s['absender'] === 'Klinikum Beispielstadt' && $s['kurz'] === 'KH Beispiel' && Wissen::vorschlag($s) === null, 'mit einem Klick übernommen, danach keine Zeile mehr');
Wissen::vorschlagNehmen((int)$s['id'], 'Klinikum Beispielstadt', 'Ben Muster');
check(Dokumente::eins((int)$s['id'])['kurz'] === 'KH Beispiel', 'zweiter Klick ändert nichts und meldet keinen Fehler');
// Korrektur merken: derselbe gelesene Absender → Vorschlag; Art bleibt offen
$a = $scan('Kreisklinik Musterort gGmbH');
Dokumente::angabenSpeichern((int)$a['id'], ['art' => 'krankenhaus', 'absender' => 'Kreisklinik Musterort', 'kurz' => 'KH Musterort', 'datum' => ''], 'Anna Muster');
$b = $scan('KREISKLINIK Musterort, gGmbH');
check(Wissen::vorschlag($b) === ['absender' => 'Kreisklinik Musterort', 'kurz' => 'KH Musterort', 'bid' => 0, 'woher' => 'gelernt'], 'Korrektur bei Scans gemerkt: ' . json_encode(Wissen::vorschlag($b)));
Wissen::anwenden((int)$b['id'], true);
check(Dokumente::eins((int)$b['id'])['art'] === '' && Dokumente::eins((int)$b['id'])['absender'] === 'KREISKLINIK Musterort, gGmbH', 'nur Vorschlag, die Art wird nicht gelernt');
check(Wissen::vorschlag($scan('Kreisklinik Musterdorf gGmbH')) === null, 'anderer gelesener Absender: nichts');
// Weiter unten im Brief genannte Einrichtungen (Kopie an …, wohnt im …) sind nicht der Absender – außer der gelesene Name passt dazu
$weit = str_repeat("Echokardiographie: normale systolische Funktion.\n", 30);
check(Wissen::vorschlag($scan('Kardiologie am Markt', $weit . 'Kopie an befund@labor.example.org')) === null && Wissen::vorschlag($scan('Kardiologie am Markt', $weit . 'Rückruf 030 7770100')) === null, 'andere Einrichtung im Brieftext: kein Vorschlag');
check((Wissen::vorschlag($scan('Labor Beispielstadt GbR, Dr. Muster', $weit . 'befund@labor.example.org'))['absender'] ?? '') === 'Labor Beispielstadt', 'Fußzeile des gelesenen Absenders');
// Einmal genau so gespeichert, wie es die KI gelesen hat: nicht jedes Mal wieder fragen
$x = $scan('Klinikum Beispielstadt Kinderklinik');
check(Wissen::vorschlag($x) !== null, 'zuerst ein Vorschlag');
Dokumente::angabenSpeichern((int)$x['id'], ['art' => 'krankenhaus', 'absender' => $x['absender'], 'kurz' => 'KiKli', 'datum' => ''], 'Anna Muster');
check(Wissen::vorschlag(Dokumente::eins((int)$x['id'])) === null, 'Handeingabe gilt, auch wenn der Name gleich bleibt');
check((Wissen::vorschlag($scan('Klinikum Beispielstadt Kinderklinik'))['absender'] ?? '') === 'Klinikum Beispielstadt', 'Verzeichnis geht Gelerntem vor');
// Der Patient selbst hat geschrieben: nichts über ihn merken
$zahl = Wissen::gelerntZahl();
foreach ([['Otto Mustermann', ['p_nachname' => 'Mustermann', 'p_vorname' => 'Otto']], ['Frau Erna Mustermann', []]] as [$gelesen, $f]) {
    $x = $neu('scan', '', $f + ['absender' => $gelesen, 'abs_ki' => $gelesen]);
    Dokumente::angabenSpeichern((int)$x['id'], ['art' => '', 'absender' => $gelesen, 'kurz' => 'privat', 'datum' => ''], 'Anna Muster');
}
check(Wissen::gelerntZahl() === $zahl, 'Name eines Patienten wird nie gemerkt');
// … auch nicht seine E-Mail-Adresse oder Faxnummer; früher schon Gemerktes wird dabei vergessen
$merken = static fn(string $s, string $absender, int $zeit) => Speicher::pdo()->prepare('INSERT OR REPLACE INTO absender_wissen (schluessel, art, kurz, absender, zeit) VALUES (?, ?, ?, ?, ?)')->execute([$s, '', '', $absender, $zeit]);
$kennt = static fn(string $s): bool => (bool)Speicher::pdo()->query('SELECT COUNT(*) FROM absender_wissen WHERE schluessel = ' . Speicher::pdo()->quote($s))->fetchColumn();
$merken('email:erna.mustermann@example.org', 'privat', time());
foreach ([['email', 'Erna.Mustermann@example.org', 'Patientin'], ['fax', '+49308880001', 'Privat'], ['email', 'erna@andere.example.org', 'Erna Mustermann']] as [$quelle, $von, $absender]) {
    $x = $neu($quelle, $von);
    Dokumente::angabenSpeichern((int)$x['id'], ['art' => '', 'absender' => $absender, 'kurz' => '', 'datum' => ''], 'Anna Muster');
}
check(Wissen::gelerntZahl() === $zahl, 'Adresse und Faxnummer eines Patienten werden nie gemerkt');
$x = $neu('fax', '+49307770996');
Dokumente::angabenSpeichern((int)$x['id'], ['art' => '', 'absender' => 'Sanitätshaus Muster', 'kurz' => '', 'datum' => ''], 'Anna Muster');
check($kennt('fax:+49307770996'), 'andere Absender lernt es weiter');
// Aufräumen einmal am Tag: zwei Jahre ungenutzt oder inzwischen Patient
$alt = time() - 731 * 86400;
$merken('fax:+49307770998', 'Lange her', $alt); $merken('fax:+49307770997', 'Kommt noch', $alt);
$merken('email:erna.mustermann@example.org', 'privat', time()); $merken('scan:erna mustermann', 'privat', time());
Wissen::anwenden((int)$neu('fax', '+49307770997')['id']);
check(Wissen::aufraeumen() === 3 && !$kennt('fax:+49307770998') && !$kennt('email:erna.mustermann@example.org') && !$kennt('scan:erna mustermann'), 'Altes und Patienten gelöscht');
check($kennt('fax:+49307770997') && $kennt('fax:+49307770996') && Wissen::gelerntZahl() === $zahl + 2, 'Gebrauchtes bleibt');
$merken('fax:+49307770998', 'Lange her', $alt);
check(Wissen::aufraeumen() === 0 && Wissen::aufraeumen(time() + 86400) === 1, 'einmal am Tag');
$fristen = array_column(PraxisherzDokumente\Auskunft::sammeln()['fristen'], 'nach', 'was');
check(($fristen['Gelernte Absender (Fax, E-Mail, KIM, Scans; nie Patienten)'] ?? '') === '730 Tagen ohne neues Dokument', 'Löschfrist in den Übersichten');
Speicher::setzen('lernen', '0');
check(Wissen::vorschlag($b) === null, 'Lernen aus');
Speicher::setzen('lernen', '1');

// ---- Unbekannten Absender mit einem Klick ins Verzeichnis -----------------------------------------------------------
$u = $neu('kim', 'Post@Facharzt.example.org', ['absender' => 'Neurologie am Markt', 'kurz' => 'Neurologie', 'art' => 'facharzt']);
check(Wissen::neuerAbsender($u) === '', 'unbekannte Einrichtung');
Wissen::insVerzeichnis((int)$u['id'], 'Anna Muster');
$dateien = glob("$dir/meldungen/*.json");
$m = json_decode((string)file_get_contents($dateien[0]), true);
check(count($dateien) === 1 && $m === ['format' => 1, 'fest' => ['name' => 'Neurologie am Markt', 'kurz' => 'Neurologie', 'symbol' => 'arztpraxis', 'kim' => 'post@facharzt.example.org']], 'Meldung: ' . json_encode($m));
Wissen::insVerzeichnis((int)$u['id'], 'Anna Muster');
check(Wissen::neuerAbsender($u) === 'gemeldet' && count(glob("$dir/meldungen/*.json")) === 1, 'zweimal gedrückt: nur eine Meldung');
Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
check(Verzeichnis::melden($m, 'dokumente') === 'neu', 'die Basis legt den Eintrag an');
Verzeichnis::zuruecksetzen();
check(Wissen::neuerAbsender($u) === 'bekannt' && (Wissen::einrichtung($u)['benennung'] ?? '') === 'Neurologie', 'danach wird der Absender erkannt');
$f = $neu('fax', '+49307770999', ['absender' => 'Pflegedienst Beispiel', 'art' => 'pflegedienst']);
Wissen::insVerzeichnis((int)$f['id'], 'Anna Muster');
check(str_contains(implode('', array_map('file_get_contents', glob("$dir/meldungen/*.json"))), '"fax":"0307770999"'), 'Fax mit Faxnummer');
// Schutz: nie Patienten, nie ohne Namen, nie doppelt bekannte Adressen
check(Wissen::neuerAbsender($neu('email', 'erna.mustermann@example.org', ['absender' => 'Erna Mustermann'])) === 'nein', 'E-Mail-Adresse einer Patientin');
check(Wissen::neuerAbsender($neu('fax', '+49308880001', ['absender' => 'Mustermann'])) === 'nein', 'Nummer einer Patientin');
check(Wissen::neuerAbsender($neu('email', 'e.m@example.org', ['absender' => 'Mustermann, Otto', 'p_nachname' => 'Mustermann', 'p_vorname' => 'Otto'])) === 'nein', 'Dokument kommt vom Patienten selbst');
check(Wissen::neuerAbsender($neu('email', 'x@example.org')) === 'nein' && Wissen::neuerAbsender($scan('Klinik Musterort')) === 'nein', 'ohne Namen oder ohne Adresse');
check(Wissen::neuerAbsender($neu('email', 'post@mvz.example.org', ['absender' => 'MVZ'])) === 'bekannt', 'Adresse steht bei zwei Einrichtungen: bekannt, nichts anlegen');
// Adressen, über die viele schreiben: Als eine Einrichtung eingetragen, trüge danach jeder Brief deren Namen
foreach (['noreply@faxdienst.example.org', 'fax@dienst.example.org', 'Scanner2@praxis.example.org', 'efax-7@dienst.example.org'] as $sammel)
    check(Wissen::neuerAbsender($neu('email', $sammel, ['absender' => 'Klinik Musterort'])) === 'nein', "Sammeladresse $sammel");
check(Wissen::neuerAbsender($neu('email', 'faxinger-praxis@example.org', ['absender' => 'Praxis Faxinger'])) !== '', 'im Zweifel nicht anbieten');
dk_postfaecher("$dir/verbindungen/dokumente.json", [['id' => '0a0a0a0a', 'art' => 'email', 'nutzer' => 'praxis@example.org', 'host' => 'imap.example.org']]);
check(Wissen::neuerAbsender($neu('email', 'Praxis@example.org', ['absender' => 'Klinik Musterort'])) === 'nein', 'an sich selbst weitergeleitet: eigenes Postfach');
$neu('email', 'zentrale@verbund.example.org', ['absender' => 'Klinik Musterort']);
check(Wissen::neuerAbsender($neu('email', 'zentrale@verbund.example.org', ['absender' => 'Klinik Musterort, Chirurgie'])) === '', 'dieselbe Klinik mit Zusatz');
check(Wissen::neuerAbsender($neu('email', 'zentrale@verbund.example.org', ['absender' => 'Pflegeheim Sonnenschein'])) === 'nein', 'über die Adresse schreiben verschiedene Absender');
$p = $neu('email', 'erna.mustermann@example.org', ['absender' => 'Erna Mustermann']);
wirft(fn() => Wissen::insVerzeichnis((int)$p['id'], 'Anna Muster'), 'auch der Klick selbst wird geprüft');
echo "dokumente: Absender ok\n";
