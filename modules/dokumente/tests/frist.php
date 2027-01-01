<?php
declare(strict_types=1);
// Modul Dokumente, Anfragen von Kassen und Ämtern mit Frist: Frist im Text finden, Vorschlag, bestätigen, Stufen nach Praxistagen, Liste, Hinweis, „Beantwortet“ mit
// „Rückgängig“, nie nebenbei erledigt. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Ansicht, Dokumente, Frist, FristAnsicht, Karte, Ki, Praxistage, Rueck, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): string { try { $f(); } catch (InvalidArgumentException | RuntimeException $e) { return $e->getMessage(); } check(false, $msg); return ''; }
date_default_timezone_set('Europe/Berlin');
$dir = sys_get_temp_dir() . '/dokumente-frist-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'fax'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/dokumente.json", '{}');
Speicher::$data = "$dir/daten";
PraxisherzDokumente\Faxen::$austausch = "$dir/fax";
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Muster', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
$tag = static fn(int $n): string => date('Y-m-d', (int)strtotime(($n >= 0 ? '+' : '') . $n . ' days 12:00'));
Praxistage::$paket = ['format' => 1, 'zu' => ['von' => $tag(-400), 'bis' => $tag(400), 'tage' => []]];
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$pdo = Speicher::pdo();
$neu = static function (string $text, array $mehr = []) use ($pdo): int {
    $pdo->prepare("INSERT INTO dokumente (quelle, datei, eingang, status, seiten, text) VALUES ('fax', 'x.pdf', ?, 'offen', 1, ?)")->execute([time(), $text]);
    $id = (int)$pdo->lastInsertId();
    if ($mehr) Dokumente::setzen($id, $mehr);
    return $id;
};

// ---- Frist im Text ----------------------------------------------------------------------------------------------------------------
$d = static fn(string $t, string $datum = '2026-12-01'): array => ['text' => $t, 'datum' => $datum, 'eingang' => strtotime('2026-12-03 09:00')];
$f = static fn(string $t): string => Frist::finden($d($t), '2026-12-03')['tag'] ?? '';
foreach (['Bitte antworten Sie bis zum 12.01.2027.' => '2027-01-12', 'Bitte senden Sie uns den Befundbericht innerhalb von 14 Tagen zu.' => '2026-12-15', 'Bitte übersenden Sie die Unterlagen binnen zwei Wochen nach Erhalt.' => '2026-12-17',
    'Wir bitten um Rückantwort bis spätestens 5. Januar 2027.' => '2027-01-05', 'Frist: 20.12.2026' => '2026-12-20', 'Der Patient war arbeitsunfähig bis 20.12.2026.' => '', 'Behandlung vom 01.11.2026 bis zum 20.12.2026.' => '',
    'Bitte antworten Sie bis zum 8. Januar.' => '2027-01-08', 'Stellungnahme bis zum 20.12. erbeten' => '2026-12-20', 'Bitte senden Sie den Bericht in den nächsten 10 Tagen.' => '2026-12-11',
    'Mit freundlichen Grüßen' => ''] as $text => $soll) check($f($text) === $soll, "„{$text}“ → „{$soll}“, nicht „{$f($text)}“");
check(str_contains(Frist::finden($d("Sehr geehrte Damen und Herren,\nBitte antworten Sie bis zum 12.01.2027."), '2026-12-03')['stelle'], 'bis zum 12.01.2027'), 'die Stelle im Brief gehört dazu');

// ---- Vorschlag nach Texterkennung und KI --------------------------------------------------------------------------------------------
$brief = 'Beispielkasse, Fallmanagement, Krankenkasse. Bitte antworten Sie bis zum ' . date('d.m.Y', strtotime('+10 days')) . ' mit einem kurzen Bericht.';
$a = $neu($brief);
Frist::vorschlagen($a);
$v = Frist::vorschlag(Dokumente::eins($a));
check($v !== null && $v['tag'] === $tag(10) && $v['stelle'] !== '' && Dokumente::eins($a)['frist'] === '' && Dokumente::eins($a)['art'] === '', 'nur ein Vorschlag, eingetragen wird nichts');
$b = $neu('Kardiologie Beispiel. Bitte Kontrolle bis zum ' . date('d.m.Y', strtotime('+10 days')) . '.', ['art' => 'facharzt']);
Frist::vorschlagen($b);
check(Frist::vorschlag(Dokumente::eins($b)) === null, 'Arztbrief: keine Frist');
// Arztbriefe und Laborberichte nennen die Kasse des Patienten: keine Anfrage
foreach (["Radiologie Beispiel\nPatient: Max Mustermann, geb. 01.04.1970, AOK\n\nBefundbericht\nSehr geehrte Kollegin, wir berichten über Herrn Mustermann.", "Kardiologie Beispiel\nKrankenkasse: TK\nBericht vom 10.12.2026. Wir empfehlen eine Kontrolle bis zum " . date('d.m.Y', strtotime('+10 days')) . '.',
    "Labor Beispiel\nVersicherung: BARMER\nEndbefund\nBericht. Bitte beachten Sie die Referenzwerte im Bericht.", "Klinik Beispiel, Deutsche Rentenversicherung\nEntlassungsbericht\nWir bitten um Bericht."] as $text) {
    Frist::vorschlagen($x = $neu($text));
    check(Frist::vorschlag(Dokumente::eins($x)) === null, 'keine Anfrage: ' . strtok($text, "\n"));
}
Frist::vorschlagen($x = $neu("Medizinischer Dienst Beispielland\nSehr geehrte Kollegin,\nbitte senden Sie uns den Entlassungsbericht."));
check(Frist::vorschlag(Dokumente::eins($x)) !== null, 'Medizinischer Dienst bittet um einen Bericht');
$pdo->exec("DELETE FROM dokumente WHERE id = $x");
// Art von Hand gewählt: gleich nach der Frist im Text sehen; doch etwas anderes: der Vorschlag verschwindet
$x = $neu('Beispiel GmbH. Bitte antworten Sie bis zum ' . date('d.m.Y', strtotime('+10 days')) . '.');
$angaben = static fn(string $art): array => ['art' => $art, 'absender' => 'Beispiel', 'kurz' => '', 'betreff' => '', 'datum' => ''];
Dokumente::angabenSpeichern($x, $angaben('anfrage'), 'Anna Muster');
check((Frist::vorschlag(Dokumente::eins($x))['tag'] ?? '') === $tag(10), 'Art von Hand: Frist aus dem Text');
Dokumente::angabenSpeichern($x, $angaben('facharzt'), 'Anna Muster');
check(Frist::vorschlag(Dokumente::eins($x)) === null, 'doch ein Arztbrief: kein Vorschlag mehr');
$c = $neu('Versorgungsamt Beispielland. Wir bitten um einen Befundbericht.');
Frist::vorschlagen($c);
check(Frist::vorschlag(Dokumente::eins($c)) === ['tag' => '', 'stelle' => ''], 'Anfrage ohne Frist im Text: das Feld fragt');
Frist::vorschlagen($c, $tag(20));
check(Frist::vorschlag(Dokumente::eins($c)) === ['tag' => $tag(20), 'stelle' => ''], 'Frist nur von der KI: ohne Stelle, die Seite sagt es');
check(Ki::auswerten((string)json_encode(['art' => 'anfrage', 'frist' => $tag(5)]))['frist'] === $tag(5) && Ki::auswerten((string)json_encode(['art' => 'anfrage', 'frist' => 'bald']))['frist'] === '', 'Antwort der KI geprüft');
check(str_contains(Ki::PROMPT, '"anfrage"') && isset(Dokumente::ARTEN['anfrage'], PraxisherzDokumente\Benennung::KUERZEL['anfrage']), 'neue Art überall eingetragen');

// ---- Stufen und Anzeige -------------------------------------------------------------------------------------------------------------
check(Frist::stufe($tag(0)) === 'err' && Frist::stufe($tag(-2)) === 'err' && Frist::stufe($tag(1)) === 'warn' && Frist::stufe($tag(3)) === 'warn' && Frist::stufe($tag(4)) === '', 'gelb ab drei Praxistagen, rot am Tag');
Praxistage::$paket['zu']['tage'] = [$tag(1), $tag(2), $tag(3)];
check(Frist::stufe($tag(3)) === 'err' && Frist::stufe($tag(6)) === 'warn' && Frist::rest($tag(3)) === 'bis dahin ist zu', 'geschlossene Tage zählen nicht');
Praxistage::$paket['zu']['tage'] = [];
Ansicht::$r = ['eingang' => true, 'vidieren' => false, 'fax' => true, 'admin' => false]; Ansicht::$login = 'anna'; Ansicht::$csrf = 'x';
$kasten = FristAnsicht::kasten(Dokumente::eins($a));
check(str_contains($kasten, 'stimmt</button>') && str_contains($kasten, '1 Woche') && str_contains($kasten, '<q>') && str_contains($kasten, 'Keine Frist'), 'Vorschlag mit einem Klick, Stelle und Schnellwahl');
check(str_contains(FristAnsicht::kasten(Dokumente::eins($neu('x', ['art' => 'anfrage']))), 'Bis wann antworten?'), 'Anfrage ohne Fund: Schnellwahl');
Ansicht::$r = ['eingang' => false, 'vidieren' => false, 'fax' => true, 'admin' => false];
check(!str_contains(FristAnsicht::kasten(Dokumente::eins($a)), '<form'), 'ohne Recht nichts zum Klicken');
Ansicht::$r = ['eingang' => true, 'vidieren' => true, 'fax' => true, 'admin' => false];

// ---- Bestätigen, Liste, Hinweis -------------------------------------------------------------------------------------------------------
Frist::setzen($a, $tag(2), 0, $anna);
$da = Dokumente::eins($a);
check($da['frist'] === $tag(2) && $da['art'] === 'anfrage' && $da['frist_von'] === 'Anna Muster' && Frist::laeuft($da), 'bestätigt: Art und Frist stehen fest');
Frist::setzen($c, '', 2, $anna);
check(Dokumente::eins($c)['frist'] === $tag(14), 'Schnellwahl 2 Wochen');
wirft(static fn() => Frist::setzen($c, '31.02.2027', 0, $anna), 'ungültiger Tag');
wirft(static fn() => Frist::setzen($c, '', 3, $anna), 'fremde Schnellwahl');
$ids = static fn(array $l): array => array_map(static fn(array $x): int => (int)$x['id'], $l);
check(array_slice($ids(Dokumente::liste('frist')), 0, 2) === [$a, $c] && Dokumente::zahlen('anna')['frist'] === 3 && $ids(Dokumente::liste('offen'))[0] === $a, 'Reiter „Fristen“: nächste zuerst; im Posteingang steht die nahe oben');
check(str_contains(FristAnsicht::marke($da), 'tag warn') && str_contains(FristAnsicht::marke($da), 'Frist ' . date('d.m.', strtotime('+2 days'))), 'Marke in der Liste');
$h = array_values(array_filter(Dokumente::hinweise(['eingang' => true, 'vidieren' => false], 'anna', '/dokumente'), static fn(array $x): bool => str_contains($x['titel'], 'Frist')));
check(count($h) === 1 && $h[0]['titel'] === '1 Anfrage mit Frist' && $h[0]['stufe'] === 'warn' && !str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), 'Beispielkasse'), 'Hinweis auf der Startseite, ohne Namen');

// ---- Nie nebenbei erledigt, „Beantwortet“, „Rückgängig“ ---------------------------------------------------------------------------------
$offen = [];
Dokumente::stapel([$a, $b], 'erledigen', 'Anna Muster', $offen);
check(Dokumente::haelt($a) && $offen === [$a] && Dokumente::eins($a)['status'] === 'offen' && Dokumente::eins($b)['status'] === 'erledigt', '„Mehrere erledigen“ lässt laufende Fristen liegen');
$vorher = Rueck::stand([$a]);
Frist::beantwortet($a, $anna);
$rg = Rueck::merken('beantwortet', $vorher, $anna, '/dokumente/');
check((int)Dokumente::eins($a)['beantwortet'] > 0 && !Frist::laeuft(Dokumente::eins($a)) && str_contains(FristAnsicht::kasten(Dokumente::eins($a)), 'Beantwortet') && FristAnsicht::marke(Dokumente::eins($a)) === '', 'Beantwortet beendet die Frist');
Rueck::zurueck($rg, $anna);
check(Frist::laeuft(Dokumente::eins($a)), 'Rückgängig: die Frist läuft wieder');
Dokumente::erledigen($a, 'Anna Muster');
check(Dokumente::eins($a)['status'] === 'erledigt' && (int)Dokumente::eins($a)['beantwortet'] > 0, '„Erledigt“ (nach der Rückfrage) beendet die Frist mit');
// Fax als Antwort angekommen: Praxisherz fragt, entscheidet aber nichts
$pdo->prepare("INSERT INTO faxe (status, quelle, titel, datei, erstellt, fertig, von, weg, dokument, name, nummer) VALUES ('gesendet', 'dokument', 'x', 'x.pdf', ?, ?, 'Anna', 'fax', ?, 'Versorgungsamt', '49305550199')")->execute([time() + 5, time() + 5, $c]);
$kasten = FristAnsicht::kasten(Dokumente::eins($c));
check(str_contains($kasten, 'Ist die Anfrage damit beantwortet?') && str_contains($kasten, 'Ja, beantwortet und erledigt') && Frist::laeuft(Dokumente::eins($c)), 'nach dem angekommenen Fax: ein Klick');
Frist::ohne($c, $anna);
check(Dokumente::eins($c)['frist'] === '' && Frist::vorschlag(Dokumente::eins($c)) === null, 'Keine Frist: auch kein neuer Vorschlag');
Frist::vorschlagen($c, $tag(3));
check(Frist::vorschlag(Dokumente::eins($c)) === null, 'Abgelehntes kommt nicht wieder');
// In der Akte, aber noch nicht beantwortet: Das Aufräumen löscht es nicht
Speicher::setzen('aufbewahren', '30');
$x = $neu('Anfrage', ['art' => 'anfrage', 'frist' => $tag(20), 'status' => 'erledigt', 'erledigt' => time() - 40 * 86400]);
$y = $neu('Anfrage', ['art' => 'anfrage', 'frist' => $tag(-20), 'beantwortet' => time() - 40 * 86400, 'status' => 'erledigt', 'erledigt' => time() - 40 * 86400]);
Dokumente::aufraeumen();
check(Dokumente::eins($x) !== null && Dokumente::eins($y) === null, 'mit laufender Frist bleibt ein Dokument liegen');
echo "dokumente: Frist ok\n";
