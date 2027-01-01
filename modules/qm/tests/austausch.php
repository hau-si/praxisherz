<?php
declare(strict_types=1);
// Modul qm: Schwarzes Brett, Diskussionen mit Umfragen, Wissen, Markierungen und Anhänge – Fachlogik und Löschfristen. Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzQm\{Besprechung, Brett, Dateien, Diskussion, Dokumente, Speicher, Wissen};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-austausch-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir . '/daten';
Besprechung::$austausch = $dir . '/austausch';
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$tag = static fn(int $n): string => date('Y-m-d', (int)strtotime("$n days"));
$pdo = Speicher::pdo();

// ---- Schwarzes Brett ------------------------------------------------------------------------------------------------------
$b = ['titel' => 'Neue Schränke', 'text' => "Kommen am Montag.\r\n\r\n\r\nBitte ausräumen.", 'bis' => $tag(20), 'lesen' => '1', 'lesen_bis' => $tag(3)];
$v = Brett::anlegen($b, $anna, false);
check(Brett::zustand(Brett::eine($v)) === 'vorschlag' && Brett::eine($v)['text'] === "Kommen am Montag.\n\nBitte ausräumen.", 'ohne das Recht ist es ein Vorschlag');
check(Brett::anlegen($b, $anna, false) === $v, 'Doppelklick legt nichts zweimal an');
check(count(Brett::liste('vorschlag', 'ben', false)) === 0 && count(Brett::liste('vorschlag', 'erika', true)) === 1 && !Brett::sichtbar(Brett::eine($v), 'ben', false), 'fremde Vorschläge sieht nur, wer aushängen darf');
wirft(static fn() => Brett::gelesen($v, $ben), 'Vorschlag lässt sich nicht bestätigen');
wirft(static fn() => Brett::aendern($v, $b, 'ben', false), 'fremden Vorschlag nicht ändern');
Brett::aushaengen($v, $erika);
check(count(Brett::offen('ben')) === 1 && count(Brett::offen('anna')) === 0, 'alle außer der Verfasserin sollen lesen');
wirft(static fn() => Brett::aendern($v, $b, 'anna', false), 'was hängt, ändert nur, wer aushängen darf');
$h = Brett::hinweise('ben', false, '/qm');
check(count($h) === 1 && $h[0]['zahl'] === 1 && !str_contains(json_encode($h), 'Schränke'), 'Hinweis ohne Überschrift');
check(Brett::hinweise('ben', false, '/qm', $tag(4))[0]['stufe'] === 'err', 'nach der Lesefrist überfällig');
Brett::gelesen($v, $ben); Brett::gelesen($v, $ben);
check(count(Brett::gelesenVon($v)) === 1 && Brett::offen('ben') === [], 'Bestätigung zählt einmal');
Brett::abhaengen($v);
check(Brett::zustand(Brett::eine($v)) === 'weg' && count(Brett::liste('weg', 'ben', false)) === 1, 'abgehängt bleibt nachlesbar');
foreach ([['titel' => ''], ['bis' => ''], ['bis' => $tag(-1)], ['lesen_bis' => $tag(30)], ['link' => 'javascript:alert(1)'], ['link' => 'example.org'], ['text' => str_repeat('x', 3001)]] as $f)
    wirft(static fn() => Brett::anlegen($f + $b, $anna, true), 'abgelehnt: ' . json_encode($f));

// ---- Anhänge: echter Typ zählt, in Teilen, verschwinden mit dem Eintrag -------------------------------------------------------
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$hoch = static fn(string $bytes, string $name, string $id = ''): array => Dateien::teil($bytes, $id !== '' ? $id : bin2hex(random_bytes(16)), 0, strlen($bytes), 'brett', $v, $name, $anna);
check(($hoch($png, 'plan.png')['fertig'] ?? false) === true && count(Dateien::liste('brett', $v)) === 1, 'Bild angehängt');
$d = Dateien::liste('brett', $v)[0];
check(is_file("$dir/daten/dateien/{$d['id']}.png"), 'Datei liegt unter ihrer Nummer');
wirft(static fn() => $hoch('<?php echo 1;', 'boese.png'), 'Inhalt passt nicht zur Endung');
wirft(static fn() => $hoch("MZ\x90\0", 'x.exe'), 'fremder Dateityp');
wirft(static fn() => $hoch("\0\0\0\x18ftypheic\0\0\0\0", 'foto.heic'), 'HEIC-Foto ist kein Video');
check($hoch("\0\0\0\x18ftypisom\0\0\0\0", 'film.mp4')['fertig'] === true, 'MP4 geht');
$pdo->exec("UPDATE brett SET bis = '" . date('Y-m-d', (int)strtotime('-1 year -8 days')) . "' WHERE id = $v");
Brett::aufraeumen();
check(Brett::eine($v) === null && !is_file("$dir/daten/dateien/{$d['id']}.png") && (int)$pdo->query('SELECT COUNT(*) FROM brett_gelesen')->fetchColumn() === 0, 'nach der Frist weg, auch Datei und Bestätigungen');

// ---- Diskussionen und Umfragen ------------------------------------------------------------------------------------------------
$d = Diskussion::beginnen(['titel' => 'Neue Sprechzeiten', 'text' => 'Mittwoch länger?'], $anna);
Diskussion::schreiben($d, 'Finde ich gut.', $ben);
$alt = Diskussion::vorher(Diskussion::eine($d));
Diskussion::aendern($d, ['titel' => 'Neue Sprechzeiten', 'text' => 'Mittwoch bis 18 Uhr?', 'vorher' => $alt], 'anna', false);
Diskussion::aendern($d, ['titel' => 'Neue Sprechzeiten', 'text' => 'Mittwoch bis 18 Uhr?', 'vorher' => $alt], 'anna', false);
wirft(static fn() => Diskussion::aendern($d, ['titel' => 'Neue Sprechzeiten', 'text' => 'Freitag?', 'vorher' => $alt], 'anna', false), 'alter Stand überschreibt nichts', 'inzwischen');
wirft(static fn() => Diskussion::abschliessen($d, 'x', $ben, false), 'abschließen darf nur, wer begonnen hat oder vorlegen darf');
wirft(static fn() => Diskussion::umfrageNeu($d, ['frage' => 'Mittwoch?', 'antworten' => 'Ja'], 'anna', false), 'eine Antwort reicht nicht');
Diskussion::umfrageNeu($d, ['frage' => 'Mittwoch?', 'antworten' => "Ja\nNein\nJa"], 'anna', false);
Diskussion::umfrageNeu($d, ['frage' => 'Freitag?', 'antworten' => "Ja\nNein", 'anonym' => '1'], 'anna', false);
[$offen, $anonym] = Diskussion::umfragen($d, 'ben');
check(count($offen['wahl']) === 2, 'gleiche Antwort nur einmal');
Diskussion::stimmen((int)$offen['id'], (int)$offen['wahl'][0]['id'], $ben);
Diskussion::stimmen((int)$offen['id'], (int)$offen['wahl'][1]['id'], $ben);
Diskussion::stimmen((int)$anonym['id'], (int)$anonym['wahl'][0]['id'], $ben);
wirft(static fn() => Diskussion::stimmen((int)$anonym['id'], (int)$anonym['wahl'][1]['id'], $ben), 'anonym nur einmal');
wirft(static fn() => Diskussion::stimmen((int)$anonym['id'], (int)$offen['wahl'][0]['id'], $anna), 'Antwort einer anderen Umfrage');
[$offen, $anonym] = Diskussion::umfragen($d, 'ben');
check($offen['wahl'][0]['stimmen'] === 0 && $offen['wahl'][1]['namen'] === ['Ben Beispiel'] && $offen['mein'] === (int)$offen['wahl'][1]['id'], 'mit Namen gilt die letzte Stimme');
check($anonym['wenig'] && (int)$anonym['wahl'][0]['stimmen'] === 0 && (int)$pdo->query('SELECT stimmen FROM umfrage_wahl WHERE id = ' . (int)$anonym['wahl'][0]['id'])->fetchColumn() === 1, 'unter drei Stimmen verrät eine anonyme Umfrage kein Ergebnis');
foreach ([$anna, $erika] as $x) Diskussion::stimmen((int)$anonym['id'], (int)$anonym['wahl'][1]['id'], $x);
$anonym = Diskussion::umfragen($d, 'ben')[1];
check(!$anonym['wenig'] && array_map('intval', array_column($anonym['wahl'], 'stimmen')) === [1, 2] && $anonym['da'] && (int)$pdo->query('SELECT SUM(wahl) FROM umfrage_stimmen WHERE umfrage = ' . (int)$anonym['id'])->fetchColumn() === 0, 'anonym: gezählt, aber nirgends steht, wer was gewählt hat');
check(Diskussion::indieBesprechung($d, $anna) && !Diskussion::indieBesprechung($d, $ben), 'einmal auf die Liste der Teambesprechung');
wirft(static fn() => Diskussion::alsDokument($d, $erika), 'Dokument erst nach dem Abschluss');
Diskussion::abschliessen($d, 'Mittwoch bis 18 Uhr.', $anna, false);
wirft(static fn() => Diskussion::schreiben($d, 'Zu spät', $ben), 'abgeschlossen heißt: keine Beiträge mehr');
$dok = Diskussion::alsDokument($d, $erika);
check(Diskussion::alsDokument($d, $erika) === $dok && str_contains(Dokumente::version((int)Dokumente::dokument($dok)['entwurf'])['inhalt'], 'Mittwoch bis 18 Uhr.'), 'Ergebnis wird einmal zum Entwurf');
Diskussion::aufraeumen((int)strtotime('+2 years -1 day'));
check(Diskussion::eine($d) !== null, 'vor der Frist bleibt die Diskussion');
Diskussion::aufraeumen((int)strtotime('+2 years +8 days'));
check(Diskussion::eine($d) === null && (int)$pdo->query('SELECT (SELECT COUNT(*) FROM umfragen) + (SELECT COUNT(*) FROM umfrage_wahl) + (SELECT COUNT(*) FROM umfrage_stimmen) + (SELECT COUNT(*) FROM diskussion_beitraege)')->fetchColumn() === 0, 'nach der Frist ist alles weg');
check(Dokumente::dokument($dok) !== null, 'das Dokument bleibt');

// ---- Wissen und Markierungen ----------------------------------------------------------------------------------------------------
$w = Wissen::speichern(0, ['titel' => 'Neue Impfempfehlung', 'text' => 'Kurz gefasst.', 'fuer_uns' => 'Impfliste anpassen.', 'quelle' => 'Beispielquelle', 'link' => 'https://example.org/a', 'pruefen' => '2026-01-10'], $erika);
check(Wissen::neu(Wissen::einer($w)) && !Wissen::neu(Wissen::einer($w), time() + 15 * 86400), 'neu für vierzehn Tage');
check(Wissen::faellig(Wissen::einer($w), '2026-01-10') && !Wissen::faellig(Wissen::einer($w), '2026-01-09'), 'Prüfdatum');
check(count(Wissen::hinweise('/qm', '2026-01-10')) === 1 && Wissen::hinweise('/qm', '2026-01-09') === [], 'Hinweis erst am Prüfdatum');
Wissen::geprueft($w, $erika, '2026-01-12');
check(Wissen::einer($w)['pruefen'] === '2027-01-12', 'geprüft gilt ein Jahr');
wirft(static fn() => Wissen::speichern(0, ['titel' => 'x', 'text' => 'y'], $erika), 'ohne Quelle nicht', 'Quelle');
$dok = Dokumente::dokument(Wissen::alsDokument($w, $erika));
check($dok['quelle'] === 'wissen:' . $w && $dok['gueltig'] === null, 'daraus wird ein Entwurf, keine gültige Regel');
check(Wissen::alsDokument($w, $erika) === (int)$dok['id'], 'zweiter Klick führt zum selben Dokument');
$alt = Wissen::vorher(Wissen::einer($w));
$form = ['titel' => 'Neue Impfempfehlung', 'fuer_uns' => 'Impfliste anpassen.', 'quelle' => 'Beispielquelle', 'link' => 'https://example.org/a', 'pruefen' => '2027-01-12', 'vorher' => $alt];
Wissen::speichern($w, ['text' => 'Kurz gefasst, ergänzt.'] + $form, $anna);
wirft(static fn() => Wissen::speichern($w, ['text' => 'Kurz.'] + $form, $erika), 'zwei Geräte', 'inzwischen');
wirft(static fn() => Wissen::speichern($w, ['text' => 'Kurz.', 'vorher' => null] + $form, $erika), 'ohne Stand nicht', 'inzwischen');
check(Wissen::einer($w)['text'] === 'Kurz gefasst, ergänzt.', 'die Ergänzung bleibt');
$m = Wissen::markierungSpeichern(0, ['name' => 'Marcumar', 'wann' => 'Bei Einnahme']);
wirft(static fn() => Wissen::markierungSpeichern(0, ['name' => 'marcumar', 'wann' => 'x']), 'gleicher Name', 'gibt es schon');
$alt = Wissen::vorher(Wissen::markierung($m), Wissen::MARKIERUNG);
Wissen::markierungSpeichern($m, ['name' => 'Marcumar', 'wann' => 'Bei jeder Einnahme', 'vorher' => $alt]);
wirft(static fn() => Wissen::markierungSpeichern($m, ['name' => 'Marcumar', 'wann' => 'x', 'vorher' => $alt]), 'Markierung an zwei Geräten', 'inzwischen');
// Neues Bild: Das alte verschwindet erst, wenn das neue liegt
$bild = static fn(string $bytes): array => Dateien::teil($bytes, bin2hex(random_bytes(16)), 0, strlen($bytes), 'markierung', $m, 'b.png', $anna);
$bild($png);
$b1 = Dateien::liste('markierung', $m)[0];
$pdo->exec("INSERT INTO dateien (art, bezug, name, typ, groesse, sha256, von, am) VALUES ('brett', 999999, 'gross', 'pdf', " . Dateien::MAX_GESAMT . ", 'x', 'x', 0)");
wirft(static fn() => $bild($png . 'x'), 'kein Platz mehr', '5 GB');
check(is_file(Dateien::pfad($b1)) && Dateien::liste('markierung', $m)[0]['id'] === $b1['id'], 'bei einem Fehler bleibt das alte Bild');
$pdo->exec("DELETE FROM dateien WHERE bezug = 999999");
$bild($png . 'x');
check(!is_file(Dateien::pfad($b1)) && count(Dateien::liste('markierung', $m)) === 1, 'sonst ersetzt das neue das alte');
Wissen::markierungWeg($m);
check(Wissen::markierungen() === [], 'Markierung gelöscht');
echo "Schwarzes Brett, Diskussionen, Wissen: ok\n";
