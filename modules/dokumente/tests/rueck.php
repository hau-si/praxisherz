<?php
declare(strict_types=1);
// Modul Dokumente: Knöpfe beim Vidieren, „Rückgängig“, Wartezeit beim Arzt, „Vom Arzt zurück“, „Von mir vergeben“ (ohne Webserver, nur erfundene Daten).
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Ansicht, AufgabenModul, Dokumente, Mailarchiv, Praxistage, Rueck, Speicher, Vertretung, Vidierknoepfe, Wissen};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/dokumente-rueck-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax', 'tasks', 'personal'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
$verb = static fn(array $v) => file_put_contents("$dir/verbindungen/dokumente.json", json_encode((object)$v));
$verb([]);
Speicher::$data = "$dir/daten";
PraxisherzDokumente\Faxen::$austausch = "$dir/fax";
AufgabenModul::$austausch = "$dir/tasks";
Vertretung::$austausch = "$dir/personal";
$k = $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$personen = [['login' => 'anna', 'name' => 'Anna Muster', 'gruppen' => ['MFA'], 'admin' => false, 'rechte' => ['eingang'], 'farbe' => 1],
    ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel', 'gruppen' => ['Ärzte'], 'admin' => false, 'rechte' => ['vidieren'], 'farbe' => 2],
    ['login' => 'hans', 'name' => 'Dr. med. Hans Muster', 'gruppen' => ['Ärzte'], 'admin' => false, 'rechte' => ['vidieren'], 'farbe' => 3]];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$pdo = Speicher::pdo();
$brief = static function (string $nach, array $mehr = [], ?int $eingang = null) use ($pdo): int {
    $pdo->prepare("INSERT INTO dokumente (quelle, datei, eingang, status, seiten, art, absender, betreff, p_vorname, p_nachname, p_stand, ki_stand) VALUES ('scan', 'x.pdf', ?, 'offen', 1, 'facharzt', 'Kardiologie Beispiel', 'Echo', 'Max', ?, 'hand', 'ok')")->execute([$eingang ?? time(), $nach]);
    $id = (int)$pdo->lastInsertId();
    if ($mehr) Dokumente::setzen($id, $mehr);
    return $id;
};
$rArzt = ['eingang' => false, 'vidieren' => true, 'fax' => false, 'admin' => false];
$rMfa = ['eingang' => true, 'vidieren' => false, 'fax' => false, 'admin' => false];
$titel = static fn(array $h): array => array_column($h, 'titel');
$tag = static fn(int $n): string => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days 12:00'));

// --- Praxistage ---
Praxistage::$paket = null;
check(Praxistage::seit('2026-12-18', '2026-12-21') === 1 && Praxistage::seit('2026-12-18', '2026-12-20') === 0 && Praxistage::seit('2026-12-21', '2026-12-24') === 3 && Praxistage::seit('2026-12-21', '2026-12-21') === 0, 'ohne Öffnungszeiten: Montag bis Freitag');
Praxistage::$paket = ['format' => 1, 'woche' => ['sprech' => ['mo' => ['08:00-12:00'], 'di' => ['08:00-12:00'], 'mi' => [], 'do' => ['08:00-12:00'], 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []]],
    'ereignisse' => [['art' => 'urlaub', 'von' => '2026-12-24', 'bis' => '2027-01-01', 'stunden' => []], ['art' => 'sonder', 'von' => '2026-12-19', 'bis' => '2026-12-19'], ['art' => 'schliessung', 'von' => '2026-12-22', 'bis' => '2026-12-22', 'stunden' => ['10:00-12:00']]]];
check(Praxistage::seit('2026-12-18', '2026-12-19') === 1 && Praxistage::offen('2026-12-22') && !Praxistage::offen('2026-12-23') && !Praxistage::offen('2026-12-28') && Praxistage::ab('2026-12-24') === '2027-01-04', 'Sonderöffnung, stundenweise zu, freier Mittwoch, Urlaub');
Praxistage::$paket['zu'] = ['von' => '2026-12-01', 'bis' => '2027-02-01', 'tage' => ['2026-12-22']];
check(!Praxistage::offen('2026-12-22') && Praxistage::offen('2026-12-23'), 'die Liste geschlossener Tage der Basis geht vor');
check(Praxistage::seitText(strtotime('2026-12-22 10:12'), '2026-12-22') === 'seit 10:12' && Praxistage::seitText(strtotime('2026-12-21 10:12'), '2026-12-22') === 'seit gestern' && Praxistage::seitText(strtotime('2026-12-18 10:12'), '2026-12-22') === 'seit Fr, 18.12.' && Praxistage::seitText(strtotime('2025-12-18 10:12'), '2026-01-02') === 'seit Do, 18.12.2025', 'Wortlaut');
$immer = ['format' => 1, 'zu' => ['von' => $tag(-100), 'bis' => $tag(100), 'tage' => []]];
Praxistage::$paket = $immer;

// --- Knöpfe der Praxis ---
check(array_column(Vidierknoepfe::alle(), 'text') === ['Termin vereinbaren', 'Patient anrufen', 'Medikamentenplan anpassen', 'Nur ablegen', 'Patient informieren: unauffällig', 'Patient informieren: Termin'] && Vidierknoepfe::eins('ablegen')['art'] === 'vermerk', 'mitgelieferte Knöpfe');
Vidierknoepfe::speichern(['kennung' => ['anrufen', 'x!', ''], 'text' => ['Patient anrufen', ' Rezept   erstellen ', ''], 'art' => ['aufgabe', 'aufgabe', ''], 'frist' => ['', '1', ''], 'einheit' => ['tage', 'wochen', '']]);
[$b1, $b2] = Vidierknoepfe::alle();
check(count(Vidierknoepfe::alle()) === 2 && $b1['id'] === 'anrufen' && preg_match('/^[0-9a-f]{8}$/D', $b2['id']) === 1 && $b2['text'] === 'Rezept erstellen' && Vidierknoepfe::fristText($b2) === '1 Woche' && Vidierknoepfe::bis($b1) === '', 'gespeichert: Kennung bleibt, neue Zeile bekommt eine');
Praxistage::$paket = ['format' => 1, 'zu' => ['von' => $tag(-100), 'bis' => $tag(100), 'tage' => [$tag(7), $tag(8)]]];
check(Vidierknoepfe::bis($b2) === $tag(9), 'Frist fällt auf geschlossene Tage: nächster Praxistag');
Praxistage::$paket = $immer;
foreach ([['text' => ['A', 'a'], 'art' => ['aufgabe', 'aufgabe']], ['text' => [str_repeat('x', 61)], 'art' => ['aufgabe']], ['text' => ['A'], 'art' => ['weg']], ['text' => ['A'], 'art' => ['aufgabe'], 'frist' => ['-1']]] as $falsch) wirft(fn() => Vidierknoepfe::speichern($falsch), 'falsche Eingabe: ' . json_encode($falsch));
check(count(Vidierknoepfe::alle()) === 2, 'nach einem Fehler bleibt der alte Stand');
Vidierknoepfe::speichern(['text' => ['', '']]);
check(Vidierknoepfe::alle() === [], 'alle entfernt: keine Knöpfe, nicht wieder die mitgelieferten');
Speicher::setzen('vidier_knoepfe', (string)json_encode([$b1, $b2, ['id' => 'ablegen', 'text' => 'Nur ablegen', 'art' => 'vermerk']]));

// --- Ein Tipp: gesehen und Aufgabe; Rückgängig nimmt beides zurück ---
$a = $brief('Mustermann');
Dokumente::anArzt($a, 'erika', 'Bitte ansehen', $anna, $personen);
$vor = Rueck::stand([$a]);
$neu = Dokumente::vidierenMitAufgaben($a, '', [], false, $erika, $personen, $b2['id']);
$x = Dokumente::aufgaben($a);
check(count($neu) === 1 && $x[0]['text'] === 'Rezept erstellen' && $x[0]['bis'] === $tag(7) && $x[0]['faellig'] === '' && $x[0]['von_login'] === 'erika' && array_column(Dokumente::aufgabenOffen('anna'), 'id') === $neu, 'Aufgabe mit Frist ist sofort offen');
$rg = Rueck::merken('gesehen', $vor, $erika, '/dokumente/vidieren?id=' . $a, $neu, 'Aufgabe an die Anmeldung „Rezept erstellen“');
$roh = (string)$pdo->query("SELECT posten FROM rueck WHERE id = $rg")->fetchColumn();
check($rg > 0 && !str_contains($roh, 'Mustermann'), 'gemerkt wird nur, was sich ändert: ' . $roh);
Ansicht::$r = $rArzt; Ansicht::$login = 'erika'; Ansicht::$csrf = 'x';
$l = Ansicht::rueck($k, '/vidieren', ['rg' => (string)$rg]);
check(str_contains($l, 'Gesehen: Max Mustermann, ') && str_contains($l, 'data-rueck="10"') && str_contains($l, 'value="rueck"') && !str_contains($l, 'T2med'), 'Satz und Knopf: ' . strip_tags($l));
$verb(['texte' => ['rueck' => 20]]);
check(str_contains(Ansicht::rueck($k, '/vidieren', ['rg' => (string)$rg]), 'data-rueck="20"'), 'so lange, wie die Praxis es unter Texte und Signatur eingestellt hat');
$verb([]);
Ansicht::$login = 'hans';
check(Ansicht::rueck($k, '/vidieren', ['rg' => (string)$rg]) === '' && str_contains(wirft(fn() => Rueck::zurueck($rg, ['login' => 'hans', 'name' => 'Dr. med. Hans Muster']), 'fremd'), 'nicht mehr'), 'nur die Person, die geklickt hat');
Ansicht::$login = 'erika';
$z = Rueck::zurueck($rg, $erika);
$d = Dokumente::eins($a);
check($z === ['ziel' => '/dokumente/vidieren?id=' . $a, 'n' => 1, 'rest' => 0] && $d['status'] === 'arzt' && (int)$d['vidiert_zeit'] === 0 && $d['arzt_frage'] === 'Bitte ansehen' && Dokumente::aufgaben($a) === [] && array_slice(Dokumente::verlauf($a), -1)[0]['text'] === '„Gesehen“ zurückgenommen', 'wieder bei der Ärztin, Aufgabe weg, im Verlauf vermerkt');
check(str_contains(wirft(fn() => Rueck::zurueck($rg, $erika), 'zweimal'), 'schon rückgängig') && Ansicht::rueck($k, '/vidieren', ['rg' => (string)$rg]) === '', 'nur einmal');
// Aufgabe schon erledigt oder Dokument weiter bearbeitet: nichts geschieht
$vor = Rueck::stand([$a]);
$neu = Dokumente::vidierenMitAufgaben($a, 'bis morgen', [], false, $erika, $personen, 'anrufen');
$rg = Rueck::merken('gesehen', $vor, $erika, '/dokumente/vidieren', $neu);
check(Dokumente::eins($a)['vidiert_notiz'] === 'Patient anrufen – bis morgen' && Dokumente::aufgaben($a)[0]['text'] === 'Patient anrufen – bis morgen', 'getippter Vermerk geht mit');
Dokumente::aufgabeErledigt($neu[0], true, 'Anna Muster');
check(str_contains(wirft(fn() => Rueck::zurueck($rg, $erika), 'Aufgabe erledigt'), 'schon erledigt') && Dokumente::eins($a)['status'] === 'vidiert', 'Aufgabe schon erledigt: bleibt');
Dokumente::aufgabeErledigt($neu[0], false, 'Anna Muster');
Dokumente::erledigen($a, 'Anna Muster');
check(str_contains(wirft(fn() => Rueck::zurueck($rg, $erika), 'weiter bearbeitet'), 'weiter bearbeitet') && count(Dokumente::aufgaben($a)) === 1, 'schon erledigt: bleibt samt Aufgabe');
$pdo->exec("UPDATE rueck SET zeit = zeit - 1000 WHERE id = $rg");
check(str_contains(wirft(fn() => Rueck::zurueck($rg, $erika), 'zu spät'), 'nicht mehr') && Ansicht::rueck($k, '/vidieren', ['rg' => (string)$rg]) === '', 'später nicht mehr');
// Dieselbe Aufgabe ist noch offen: nicht doppelt; ist die frühere erledigt, kommt sie neu
$c = $brief('Musterfrau', ['dringend' => 1]);
Dokumente::vidierenMitAufgaben($c, '', [], false, $erika, $personen, 'anrufen');
Dokumente::anArzt($c, 'erika', '', $anna, $personen);
check(Dokumente::vidierenMitAufgaben($c, '', [], false, $erika, $personen, 'anrufen') === [] && count(Dokumente::aufgaben($c)) === 1, 'offene Aufgabe nicht doppelt');
Dokumente::aufgabeErledigt((int)Dokumente::aufgaben($c)[0]['id'], true, 'Anna Muster');
Dokumente::anArzt($c, 'erika', '', $anna, $personen);
check(count(Dokumente::vidierenMitAufgaben($c, '', [], false, $erika, $personen, 'anrufen')) === 1, 'frühere war erledigt: neue Aufgabe');
wirft(fn() => Dokumente::vidierenMitAufgaben($c, '', [], false, $erika, $personen, 'unbekannt'), 'Knopf gibt es nicht');

// --- Erledigt, Papierkorb, Mehrere; was bleibt, steht dabei ---
$pdo->exec("UPDATE dokumente SET status = 'erledigt', erledigt = 1");
$pdo->exec('UPDATE aufgaben SET erledigt = 1');
$e = $brief('Beispiel', ['wieder' => $tag(0), 'wieder_notiz' => 'Befund da?', 'fax_stand' => 'gesendet']);
$vor = Rueck::stand([$e]);
Dokumente::erledigen($e, 'Anna Muster');
Ansicht::$login = 'anna'; Ansicht::$r = $rMfa;
$rg = Rueck::merken('erledigt', $vor, $anna, '/dokumente/');
$l = Ansicht::rueck($k, '/', ['rg' => (string)$rg]);
check(str_contains($l, 'Erledigt: Max Beispiel, ') && str_contains($l, 'Was verschickt ist, bleibt verschickt.') && !str_contains($l, '..'), 'Erledigt mit Zusatz: ' . strip_tags($l));
Rueck::zurueck($rg, $anna);
check([Dokumente::eins($e)['status'], Dokumente::eins($e)['wieder'], Dokumente::eins($e)['wieder_notiz']] === ['offen', $tag(0), 'Befund da?'], 'auch die Wiedervorlage ist zurück');
$f = $brief('Beispiel');
$vor = Rueck::stand([$e, $f]);
Dokumente::stapel([$e, $f], 'papierkorb', 'Anna Muster');
$rg = Rueck::merken('papierkorb', $vor, $anna, '/dokumente/');
Dokumente::wiederherstellen($e, 'Anna Muster');
check(str_contains(Ansicht::rueck($k, '/', ['rg' => (string)$rg]), 'In den Papierkorb gelegt: 2 Dokumente. Was in der T2med-Akte steht oder verschickt ist, bleibt.'), 'Mehrere: Zahl statt Namen');
check(Rueck::zurueck($rg, $anna)['rest'] === 1 && Dokumente::eins($f)['status'] === 'offen', 'eines war schon weiter bearbeitet, das andere kommt zurück');
$pdo->exec('UPDATE rueck SET zeit = zeit - 90000');
Dokumente::aufraeumen();
check((int)$pdo->query('SELECT COUNT(*) FROM rueck')->fetchColumn() === 0, 'nach einem Tag gelöscht');
// E-Mail: Rücknahme im Telefon, solange dort noch nichts geschehen ist
$m = Mailarchiv::aufnehmen(['kennung' => date('Ymd_His') . '_mail-0123456789ab', 'von' => 'max@example.org', 'name' => 'Max Mustermann', 'betreff' => 'Rezept', 'text' => 'Bitte ein Rezept.', 'an' => [], 'anhaenge' => []], time());
$vor = Rueck::stand([$m]);
Mailarchiv::verschieben($m, 'erledigt', 'Anna Muster');
check(count(glob("$dir/fax/zurueck/*.json") ?: []) === 1, 'Telefon soll das Anliegen zurücknehmen');
$w = json_decode((string)file_get_contents(glob("$dir/fax/zurueck/*.json")[0]), true);
check(($w['ab'] ?? 0) >= time() + $k->rueckSekunden() && $w['ab'] <= time() + 120, 'aber erst, wenn „Rückgängig“ vorbei ist: sonst läge es dort schon im Papierkorb');
$rg = Rueck::merken('erledigt', $vor, $anna, '/dokumente/emails?id=' . $m);
Rueck::zurueck($rg, $anna);
check(Dokumente::eins($m)['status'] === 'offen' && Mailarchiv::mail(Dokumente::eins($m))['telefon'] === 'offen' && glob("$dir/fax/zurueck/*.json") === [], 'E-Mail zurück, das Telefon behält sein Anliegen');
foreach (['erledigt', 'papierkorb', (string)Mailarchiv::fest('rechnungen')] as $z) {
    Mailarchiv::verschieben($m, $z, 'Anna Muster');
    Mailarchiv::verschieben($m, (string)Mailarchiv::fest('eingang'), 'Anna Muster');
    check(glob("$dir/fax/zurueck/*.json") === [] && Mailarchiv::mail(Dokumente::eins($m))['telefon'] === 'offen', "$z und gleich zurück in den Eingang: das Telefon behält sein Anliegen");
}
Mailarchiv::verschieben($m, 'papierkorb', 'Anna Muster');

// --- Wartezeit beim Arzt: Marke, Hinweis höchstens einmal am Tag und nur an Praxistagen ---
foreach ([$e, $f] as $x) if (Dokumente::eins($x)['status'] !== 'erledigt') Dokumente::erledigen($x, 'Anna Muster');
[$g, $h2, $dr] = [$brief('Gestern'), $brief('Heute'), $brief('Dringend', ['dringend' => 1])];
foreach ([$g, $h2, $dr] as $x) Dokumente::anArzt($x, 'erika', '', $anna, $personen);
Dokumente::setzen($g, ['arzt_zeit' => strtotime('yesterday 10:12')]);
Dokumente::setzen($dr, ['arzt_zeit' => strtotime('yesterday 10:12')]);
check(Dokumente::wartetBeimArzt(Dokumente::eins($g)) && !Dokumente::wartetBeimArzt(Dokumente::eins($h2)) && Dokumente::wartenBeimArzt() === 1, 'seit gestern ja, seit heute nein; Dringendes hat seinen eigenen Hinweis');
$s = Ansicht::eingang('', ['bereich' => 'arzt'], $personen, $k, 'eingang');
check(preg_match('/Max|Gestern/', $s) === 1 && substr_count($s, '>seit gestern</span>') === 2 && preg_match('/bei Dr\. med\. Erika Beispiel seit \d\d:\d\d/', str_replace("\u{a0}", ' ', $s)) === 1, 'Zeilen in „Beim Arzt“');
$titelW = '1 Dokument wartet beim Arzt';
check(in_array($titelW, $titel(Dokumente::hinweise($rMfa, 'anna', '/dokumente')), true), 'Hinweis für die Anmeldung');
$ha = Dokumente::hinweise($rArzt, 'erika', '/dokumente')[0];
check($ha['marke'] === '1 wartet länger als einen Tag' && $ha['zahl'] === 3, 'Ärztin: am bestehenden Hinweis, nicht zusätzlich: ' . json_encode($ha, JSON_UNESCAPED_UNICODE));
$beides = Dokumente::hinweise(['eingang' => true, 'vidieren' => true] + $rMfa, 'erika', '/dokumente');
check(!in_array($titelW, $titel($beides), true) && in_array('1 wartet länger als einen Tag', array_column($beides, 'marke'), true) && in_array($titelW, $titel(Dokumente::hinweise(['eingang' => true, 'vidieren' => true] + $rMfa, 'hans', '/dokumente')), true), 'Ärztin mit Posteingang: ihr eigenes nicht zweimal, was bei anderen liegt schon');
Dokumente::wartenGesehen('anna');
check(!in_array($titelW, $titel(Dokumente::hinweise($rMfa, 'anna', '/dokumente')), true) && in_array($titelW, $titel(Dokumente::hinweise($rMfa, 'carla', '/dokumente')), true), 'angesehen: für diese Person bis morgen still');
Speicher::setzen('warten.anna', $tag(-1));
check(in_array($titelW, $titel(Dokumente::hinweise($rMfa, 'anna', '/dokumente')), true), 'am nächsten Tag wieder');
Praxistage::$paket = ['format' => 1, 'zu' => ['von' => $tag(-100), 'bis' => $tag(100), 'tage' => [$tag(0)]]];
check(!in_array($titelW, $titel(Dokumente::hinweise($rMfa, 'anna', '/dokumente')), true) && Dokumente::hinweise($rArzt, 'erika', '/dokumente')[0]['marke'] === '', 'heute ist die Praxis zu: keine Erinnerung');
Praxistage::$paket = $immer;

// --- Vom Arzt zurück: Reihenfolge und keine doppelte Zahl ---
$rest = $brief('Neu', [], time() + 60);
Dokumente::vidierenMitAufgaben($g, '', [], false, $erika, $personen, 'anrufen');           // mit Aufgabe
Dokumente::vidieren($h2, '', $erika);                                                      // nur gesehen
$verm = $brief('Vermerk'); Dokumente::anArzt($verm, 'erika', '', $anna, $personen); Dokumente::vidieren($verm, 'Bitte EKG', $erika);
$dr2 = $brief('Oben', ['dringend' => 1], time() - 5000);
$reihe = array_map(static fn(array $x): int => (int)$x['id'], Dokumente::liste('offen'));
check($reihe[0] === $dr2 && count(array_diff(array_slice($reihe, 1, 2), [$g, $verm])) === 0 && $reihe[3] === $rest && in_array($h2, array_slice($reihe, 4), true), 'Dringendes, dann Aufträge vom Arzt, dann der Rest: ' . json_encode($reihe));
$s = Ansicht::eingang('', [], $personen, $k, 'eingang');
check(strpos($s, 'data-id="' . $dr2 . '"') < strpos($s, 'Vom Arzt zurück</h3>') && strpos($s, 'Vom Arzt zurück</h3>') < strpos($s, 'data-id="' . $g . '"') && strpos($s, 'Übrige Post</h3>') < strpos($s, 'data-id="' . $rest . '"') && str_contains($s, 'Erika Beispiel:</b> Bitte EKG</span>') && !str_contains($s, "1\u{a0}Aufgabe"), 'Überschriften, Auftrag in der Zeile, Aufgabe nicht noch einmal als Zahl');
check(!str_contains(Ansicht::eingang('', ['q' => 'Vermerk'], $personen, $k, 'eingang'), 'data-dk-gruppe'), 'in der Suche ohne Überschriften');
$h = array_column(Dokumente::hinweise($rMfa, 'anna', '/dokumente'), null, 'link');
check($h['/dokumente/']['text'] === '2 davon sind mit Auftrag vom Arzt zurück' && $h['/dokumente/aufgaben']['titel'] === '1 Aufgabe zu einem Dokument' && $h['/dokumente/aufgaben']['zahl'] === 0, 'der Auftrag zählt einmal, am Dokument: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
Dokumente::aufgabeNeu($rest, 'Nachfragen', '', '', $anna, $personen);
check(array_column(Dokumente::hinweise($rMfa, 'anna', '/dokumente'), 'zahl', 'link')['/dokumente/aufgaben'] === 1, 'andere Aufgaben zählen weiter');
check(array_column(Dokumente::hinweise($rArzt, 'hans', '/dokumente'), 'zahl', 'link')['/dokumente/aufgaben'] === 2, 'wer den Posteingang nicht sieht, zählt jede Aufgabe');

// --- Von mir vergeben ---
$auf = static fn(array $wer) => Dokumente::aufgabenVergeben($wer['name'], $wer['login']);
$pdo->exec("UPDATE aufgaben SET erstellt = erstellt - 60 WHERE dokument = $g");           // das Älteste steht oben
$v = $auf($erika);
check(array_column($v['offen'], 'text') === ['Patient anrufen', 'Bitte EKG'] && !array_filter($v['offen'], fn($x) => $x['lange']), 'ohne Empfänger und Vermerke ohne Aufgabe: ' . json_encode(array_column($v['offen'], 'text'), JSON_UNESCAPED_UNICODE));
Dokumente::aufgabeNeu($rest, 'Für mich selbst', 'erika', '', $erika, $personen);
$pl = $brief('Plan', ['datum' => $tag(-3)]);
Dokumente::aufgabeNeu($pl, 'Kontrolle in 6 Monaten', 'anna', '', $erika, $personen);
$v = $auf($erika);
check(array_column($v['offen'], 'text') === ['Patient anrufen', 'Bitte EKG', 'Kontrolle in 6 Monaten'], 'an sich selbst nicht, Geplantes zuletzt');
$pdo->exec('UPDATE aufgaben SET erstellt = ' . (new DateTimeImmutable('-2 days noon'))->getTimestamp() . " WHERE dokument = $g");      // mittags: kurz nach Mitternacht wären es sonst drei Tage
$pdo->exec("UPDATE dokumente SET vidiert_zeit = vidiert_zeit - 3 * 86400 WHERE id = $verm");
$lange = static fn(): array => array_column(array_filter($auf($erika)['offen'], fn($x) => $x['lange']), 'text');
check($lange() === ['Bitte EKG'], 'nach drei Praxistagen „lange offen“, nach zweien nicht');
Dokumente::setzen($g, ['dringend' => 1]);
check(count($lange()) === 2, 'dringender Brief: nach einem');
$hv = array_column(Dokumente::hinweise($rArzt, 'erika', '/dokumente', $erika['name']), null, 'link')['/dokumente/aufgaben#vergeben'] ?? [];
check(($hv['titel'] ?? '') === '2 Aufträge von Ihnen sind noch offen' && $hv['zahl'] === 0 && !str_contains(json_encode(Dokumente::hinweise($rArzt, 'hans', '/dokumente', 'Dr. med. Hans Muster')), 'von Ihnen'), 'Hinweis nur für die eigene Startseite');
Praxistage::$paket = ['format' => 1, 'zu' => ['von' => $tag(-100), 'bis' => $tag(100), 'tage' => [$tag(0), $tag(-1), $tag(-2)]]];
check($lange() === [], 'geschlossene Tage zählen nicht');
Praxistage::$paket = $immer;
$pdo->exec("UPDATE aufgaben SET bis = '" . $tag(3) . "', erstellt = erstellt - 9 * 86400 WHERE dokument = $g");
check($lange() === ['Bitte EKG'], 'mit Frist zählt die Frist');
$pdo->exec("UPDATE aufgaben SET bis = '" . $tag(-1) . "' WHERE dokument = $g");
check(in_array('Patient anrufen', $lange(), true) && str_contains(json_encode(Dokumente::hinweise($rMfa, 'anna', '/dokumente'), JSON_UNESCAPED_UNICODE), '1 überfällig'), 'Frist vorbei');
// Erledigt und gelöscht: mit Name und Zeit, sieben Tage lang
$ga = (int)Dokumente::aufgaben($g)[0]['id'];
Dokumente::aufgabeErledigt($ga, true, 'Anna Muster');
$ka = (int)Dokumente::aufgaben($pl)[0]['id'];
Dokumente::aufgabeLoeschen($ka, $anna);
Dokumente::erledigen($verm, 'Anna Muster');
$fertig = $auf($erika)['fertig'];
check(count($fertig) === 3 && $auf($erika)['offen'] === [] && Dokumente::aufgaben($pl) === [] && Dokumente::aufgabenOffen('anna', $tag(300)) !== null && array_sum(array_column($fertig, 'weg')) === 1, 'erledigt, gelöscht und mit dem Dokument erledigt: ' . json_encode(array_column($fertig, 'text'), JSON_UNESCAPED_UNICODE));
Ansicht::$login = 'erika'; Ansicht::$r = $rArzt;
$s = Ansicht::aufgaben('', $erika['name']);
check(str_contains($s, 'Alles erledigt, was Sie vergeben haben.') && str_contains($s, 'gelöscht von Anna Muster, heute') && str_contains($s, 'Vermerk, Max · Anmeldung · erledigt von Anna Muster, heute'), 'Karte nennt Name und Zeit');
wirft(fn() => Dokumente::aufgabeErledigt($ka, false, 'Anna Muster'), 'Gelöschtes lässt sich nicht wieder öffnen');
Dokumente::aufraeumen(time() + 8 * 86400);
check(count($auf($erika)['fertig']) === 2 && Dokumente::aufgabenVergeben($erika['name'], 'erika', time() + 8 * 86400)['fertig'] === [], 'nach sieben Tagen weg');
$eigen = Dokumente::aufgabeNeu($rest, 'Eigene', '', '', $anna, $personen);
$ea = (int)$pdo->query('SELECT MAX(id) FROM aufgaben')->fetchColumn();
Dokumente::aufgabeLoeschen($ea, $anna);
check(!$pdo->query("SELECT 1 FROM aufgaben WHERE id = $ea")->fetchColumn(), 'eigene Aufgabe gelöscht: ganz weg');

// --- Vertretung und Übersicht „Neu für Sie“ ---
$ve = $brief('Vertretung');
Dokumente::anArzt($ve, 'erika', '', $anna, $personen);
Dokumente::setzen($ve, ['arzt_zeit' => strtotime('yesterday 10:12')]);
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => $tag(0), 'bis' => $tag(5), 'tage' => [$tag(0) => ['erika']]]));
Vertretung::vergessen(); Vertretung::personen($personen);
Ansicht::$login = 'hans';
$s = Ansicht::uebersicht('', $personen);
check(preg_match('/id="ue-' . $ve . '".*?seit gestern.*?in Vertretung für Dr\. med\. Erika Beispiel/s', $s) === 1 && substr_count($s, 'name="knopf" value="anrufen"') === substr_count($s, 'class="dk-uezeile'), 'Vertretung sieht Wartezeit und Knöpfe');
$hans = ['login' => 'hans', 'name' => 'Dr. med. Hans Muster'];
Dokumente::vidierenMitAufgaben($ve, '', [], false, $hans, $personen, 'anrufen');
check(array_column($auf($hans)['offen'], 'text') === ['Patient anrufen'] && !in_array('Patient anrufen', array_column($auf($erika)['offen'], 'text'), true), 'vergeben hat es, wer vidiert hat');
AufgabenModul::melden();
check(!str_contains((string)file_get_contents("$dir/tasks/fuer-aufgaben.json"), 'anrufen'), 'an das Modul Aufgaben weiter nur Zahlen');
// Nach „Gesehen“ von selbst per GDT in die Akte: Kommt die Rückmeldung vom PC, bleibt „Rückgängig“ möglich; zurückgenommen und danach angekommen liegt es weiter bei der Ärztin
mkdir("$dir/gdt", 0700);
$verb(['t2med_zugang' => ['gdt' => true, 'ordner' => "$dir/gdt"]]);
Speicher::setzen('auto_ablage', '1');
file_put_contents(dirname(Dokumente::pfad(['datei' => 'x.pdf'])) . '/x.pdf', '%PDF-1.4 erfunden');
$gk = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => str_repeat('ab', 8), 'name' => 'Sprechzimmer', 'online' => true]))], "$dir/verbindungen", "$dir/schluessel");
$ok = static function () use ($dir): void { foreach (glob("$dir/gdt/gdt-*.json") as $f) { unlink($f); file_put_contents("$dir/gdt/quittung-" . substr(basename($f), 4, 16) . '.json', json_encode(['format' => 1, 'stand' => 'ok', 'text' => '', 'zeit' => time()])); } };
foreach ([true, false] as $zuerstDa) {
    $g = $brief('Heimlich', ['text' => 'Bericht über Max Heimlich, mit genug Text zum Lesen und Vergleichen.', 'p_nummer' => '9101', 'p_pid' => 'gdt', 'p_stand' => 'gefunden']);
    Dokumente::anArzt($g, 'erika', '', $anna, $personen);
    $vor = Rueck::stand([$g]);
    Dokumente::vidieren($g, '', $erika);
    PraxisherzDokumente\Akte::nachVidieren($gk, $g);
    $rg = Rueck::merken('gesehen', $vor, $erika, '/dokumente/vidieren');
    check(Dokumente::eins($g)['status'] === 'vidiert' && PraxisherzDokumente\Uebergabe::laufend($g) !== null, 'nach „Gesehen“ unterwegs: ' . Dokumente::eins($g)['fehler']);
    $ok();
    if ($zuerstDa) { PraxisherzDokumente\Uebergabe::abgleichen($gk); check(Dokumente::eins($g)['status'] === 'erledigt', 'angekommen: erledigt'); }
    Rueck::zurueck($rg, $erika);
    PraxisherzDokumente\Uebergabe::abgleichen($gk);
    check(Dokumente::eins($g)['status'] === 'arzt' && (int)Dokumente::eins($g)['dok_ok'] === 1, 'zurückgenommen: liegt wieder bei der Ärztin, das Dokument bleibt in der Akte');
}
$verb([]);
echo "dokumente: Knöpfe beim Vidieren, Rückgängig, Wartezeit, Von mir vergeben ok\n";
