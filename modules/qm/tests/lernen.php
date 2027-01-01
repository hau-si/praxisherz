<?php
declare(strict_types=1);
// Modul qm: interne Fortbildung (Wissenscheck, Nachweise, Ablauf), Lesepfade und Wundstandard (Freigabe). Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzQm\{Dokumente, Lektionen, Lesepfade, Speicher, Wunde};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-lernen-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir . '/daten';
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$leute = [$anna, ['login' => 'ben', 'name' => 'Ben Beispiel'], $erika];
$pdo = Speicher::pdo();

// ---- Lektionen --------------------------------------------------------------------------------------------------------------------
$l = Lektionen::speichern(0, ['titel' => 'Blutabnahme', 'text' => 'Erst fragen, dann stauen.', 'praxis' => '1', 'monate' => '12'], $erika);
check(Lektionen::speichern(0, ['titel' => 'Blutabnahme', 'text' => 'Erst fragen, dann stauen.', 'praxis' => '1', 'monate' => '12'], $erika) === $l, 'Doppelklick legt nichts zweimal an');
wirft(static fn() => Lektionen::speichern(0, ['titel' => 'x', 'monate' => '5'], $erika), 'unbekannter Abstand', 'wie oft');
wirft(static fn() => Lektionen::speichern(0, ['titel' => 'x', 'dokument' => '99'], $erika), 'nur freigegebene Dokumente', 'freigegebene');
check(Lektionen::liste(false) === [] && count(Lektionen::liste(true)) === 1, 'Entwurf sieht das Team nicht');
wirft(static fn() => Lektionen::theorie($l, [], Lektionen::marke([]), $anna), 'Entwurf lässt sich nicht nachweisen', 'freigeschaltet');
$leer = Lektionen::speichern(0, ['titel' => 'Leer', 'monate' => '0'], $erika);
wirft(static fn() => Lektionen::freischalten($leer, true), 'leere Lektion', 'keinen Inhalt');
Lektionen::loeschen($leer);
wirft(static fn() => Lektionen::frageSpeichern($l, ['frage' => 'Wer?', 'antwort' => ['Ja'], 'richtig' => ['0']]), 'zwei Antworten nötig', 'zwei Antworten');
wirft(static fn() => Lektionen::frageSpeichern($l, ['frage' => 'Wer?', 'antwort' => ['Ja', 'Nein']]), 'eine muss richtig sein', 'richtig');
for ($i = 1; $i <= 5; $i++) Lektionen::frageSpeichern($l, ['frage' => "Frage $i", 'antwort' => ['falsch', 'richtig', '', 'auch richtig'], 'richtig' => ['1', '3']]);
Lektionen::frageSpeichern($l, ['frage' => 'Frage 5', 'antwort' => ['falsch', 'richtig', '', 'auch richtig'], 'richtig' => ['1', '3']]);
wirft(static fn() => Lektionen::frageSpeichern($l, ['frage' => 'Frage 5', 'antwort' => ['a', 'b'], 'richtig' => ['0']]), 'gleiche Frage mit anderer Lösung', 'anderen Antworten');
$alt = Lektionen::vorher(Lektionen::eine($l));
$lf = ['titel' => 'Blutabnahme', 'praxis' => '1', 'monate' => '12', 'vorher' => $alt];
Lektionen::speichern($l, ['text' => 'Erst fragen, dann stauen. Ergänzt.'] + $lf, $anna);
wirft(static fn() => Lektionen::speichern($l, ['text' => 'Kurz'] + $lf, $erika), 'zwei Geräte', 'inzwischen');
check(str_ends_with(Lektionen::eine($l)['text'], 'Ergänzt.'), 'der Text bleibt');
$fragen = Lektionen::fragen($l);
check(count($fragen) === 5 && count($fragen[0]['antworten']) === 3 && $fragen[0]['antworten'][2]['ok'], 'leere Antworten fallen weg, richtige bleiben zugeordnet; Doppelklick zählt nicht');
Lektionen::freischalten($l, true);
$m = Lektionen::marke($fragen);
$gut = array_fill_keys(array_column($fragen, 'id'), ['1', '2']);
$teils = $gut;
$teils[$fragen[0]['id']] = ['1'];
$schlecht = $teils;
$schlecht[$fragen[2]['id']] = ['0', '1', '2'];
wirft(static fn() => Lektionen::theorie($l, $schlecht, $m, $anna), '3 von 5 reicht nicht', 'Frage 1, 3');
check((int)$pdo->query('SELECT COUNT(*) FROM lektion_nachweise')->fetchColumn() === 0, 'Fehlversuch steht nirgends');
wirft(static fn() => Lektionen::theorie($l, $gut, 'alt', $anna), 'Fragen inzwischen geändert', 'geändert');
Lektionen::theorie($l, $teils, $m, $anna);
Lektionen::theorie($l, $gut, $m, $anna);
check((int)$pdo->query('SELECT COUNT(*) FROM lektion_nachweise')->fetchColumn() === 1, '80 Prozent genügen; Doppelklick nur einmal');
$le = Lektionen::eine($l);
check(!Lektionen::fertig($le, Lektionen::nachweise('anna')[$l]['anna']), 'Praxis fehlt noch');
wirft(static fn() => Lektionen::praxis($l, 'erika', $leute, $erika), 'nie für sich selbst', 'jemand anderes');
wirft(static fn() => Lektionen::praxis($l, 'fremd', $leute, $erika), 'nur bekannte Personen', 'Person');
Lektionen::praxis($l, 'anna', $leute, $erika);
$n = Lektionen::nachweise('anna')[$l]['anna'];
check(Lektionen::fertig($le, $n) && $n['praxis']['von'] === $erika['name'], 'Theorie und Praxis da');
$spaeter = (int)strtotime('+13 months');
check(!Lektionen::fertig($le, $n, $spaeter) && Lektionen::gilt($le, $n['theorie'], $spaeter) === 'abgelaufen' && Lektionen::offen('anna') === [] && Lektionen::offen('anna', $spaeter) === [$l], 'nach einem Jahr abgelaufen und wieder offen');
check(Lektionen::offen('ben', $spaeter) === [] && Lektionen::hinweise('ben', '/qm') === [], 'wer die Lektion nie hatte und nicht muss, bekommt keinen Hinweis');

// ---- Lesepfade ----------------------------------------------------------------------------------------------------------------------
$dok = static function (string $titel) use ($anna, $erika): int {
    $d = Dokumente::anlegen(['titel' => $titel, 'inhalt' => '<p>Text</p>', 'pruef_monate' => 12], $anna);
    Dokumente::einreichen($d, $anna);
    return $d;
};
$d1 = $dok('Hygieneplan');
Dokumente::vidieren($d1, $erika, 'EB');
$d2 = $dok('Schweigepflicht');
$p = Lesepfade::speichern(0, ['titel' => 'Erste Wochen', 'gruppe' => 'azubi']);
check(Lesepfade::speichern(0, ['titel' => 'Erste Wochen', 'gruppe' => 'azubi']) === $p, 'Doppelklick');
wirft(static fn() => Lesepfade::speichern(0, ['titel' => 'x', 'gruppe' => 'alle']), 'unbekannte Gruppe');
wirft(static fn() => Lesepfade::zuweisen($p, 'ben', '', $leute, $erika), 'leerer Pfad', 'leer');
wirft(static fn() => Lesepfade::schrittDazu($p, 'dokument-99', $leute, $erika), 'unbekanntes Dokument');
foreach (["dokument-$d1", "dokument-$d2", "lektion-$l", "lektion-$l"] as $z) Lesepfade::schrittDazu($p, $z, $leute, $erika);
Lesepfade::schrittHoch($p, 'lektion', $l);
check(array_column(Lesepfade::schritte($p), 'titel') === ['Hygieneplan', 'Blutabnahme', 'Schweigepflicht'], 'Reihenfolge änderbar, nichts doppelt');
$frist = date('Y-m-d', (int)strtotime('+28 days'));
Lesepfade::zuweisen($p, 'ben', $frist, $leute, $erika);
$mappe = Dokumente::lesemappe('ben');
check(count($mappe) === 1 && $mappe[0]['titel'] === 'Hygieneplan' && $mappe[0]['frist'] === $frist, 'nur das gültige Dokument liegt in der Lesemappe');
check(Lektionen::offen('ben') === [$l] && Lektionen::hinweise('ben', '/qm')[0]['zahl'] === 1, 'die Lektion ist jetzt offen');
Dokumente::vidieren($d2, $erika, 'EB');
check(Lesepfade::fehlend($p) === ['ben' => [$d2]], 'später freigegebenes Dokument fehlt');
Lesepfade::nachlegen($p, $leute, $erika);
check(Lesepfade::fehlend($p) === [] && count(Dokumente::lesemappe('ben')) === 2, 'nachgelegt');
Lektionen::theorie($l, $gut, $m, $leute[1]);
$f = Lesepfade::fortschritt($p, 'ben');
check($f['alle'] === 3 && $f['fertig'] === 0, 'ohne Praxis zählt die Lektion nicht als erledigt');
Lektionen::praxis($l, 'ben', $leute, $erika);
check(Lesepfade::fortschritt($p, 'ben')['fertig'] === 1, 'Lektion erledigt');
Lesepfade::zuweisen($p, 'ben', '', $leute, $erika);
check(count(Lesepfade::personen($p)) === 1 && Lesepfade::meine('ben')[0]['frist'] === '', 'zweites Zuweisen ändert nur die Frist');
Lesepfade::loeschen($p);
check(Lesepfade::meine('ben') === [] && count(Dokumente::lesemappe('ben')) === 2, 'Pfad weg, Vorgelegtes bleibt');
Lektionen::loeschen($l);
check((int)$pdo->query('SELECT COUNT(*) FROM lektion_nachweise')->fetchColumn() === 4 && Lektionen::fragen($l) === [], 'Nachweise überleben die Lektion');
Lektionen::aufraeumen();
check((int)$pdo->query('SELECT COUNT(*) FROM lektion_nachweise')->fetchColumn() === 4, 'Frist noch nicht um');
Lektionen::aufraeumen((int)strtotime('+10 years +20 days'));
check((int)$pdo->query('SELECT COUNT(*) FROM lektion_nachweise')->fetchColumn() === 0, 'nach der Frist gelöscht');

// ---- Wundstandard ---------------------------------------------------------------------------------------------------------------------
check(!Wunde::an() && Wunde::liste() === [] && Wunde::freigabe() === null, 'ab Werk aus und leer');
check(Wunde::pzn('12345678') && !Wunde::pzn('12345679') && !Wunde::pzn('1234567'), 'Prüfziffer der PZN');
$a = ['name' => 'Schaumverband', 'grund' => ['rot', 'gelb', 'lila'], 'exsudat' => ['wenig', 'mittel', 'viel'], 'pzn' => '1234 5678', 'produkt' => 'Beispielschaum'];
wirft(static fn() => Wunde::speichern(0, ['pzn' => '12345679'] + $a), 'falsche PZN', 'Prüfziffer');
wirft(static fn() => Wunde::speichern(0, ['grund' => []] + $a), 'ohne Wundgrund', 'ankreuzen');
$w = Wunde::speichern(0, $a);
check(Wunde::speichern(0, $a) === $w, 'Doppelklick');
$w2 = Wunde::speichern(0, ['grund' => ['schwarz'], 'wechsel' => 'täglich'] + $a);
check($w2 !== $w && count(Wunde::liste()) === 2, 'gleicher Name für eine andere Wunde ist ein eigener Eintrag');
Wunde::loeschen($w2);
$z = Wunde::eine($w);
check($z['grund'] === ['gelb', 'rot'] && $z['exsudat'] === [] && $z['pzn'] === '12345678', 'Unbekanntes fällt weg, alles angekreuzt heißt immer');
wirft(static fn() => Wunde::freigeben(Wunde::stand(), $erika), 'Warnzeichen sind Pflicht', 'Warnzeichen');
$leer = Wunde::vorher(['text' => ''], ['text']);
Wunde::warnSpeichern('Fieber, Rötung breitet sich aus', $leer);
wirft(static fn() => Wunde::warnSpeichern('Fieber', $leer), 'Warnzeichen an zwei Geräten', 'inzwischen');
wirft(static fn() => Wunde::freigeben('alt', $erika), 'nur die gezeigte Fassung', 'inzwischen geändert');
Wunde::freigeben(Wunde::stand(), $erika);
check(Wunde::freigabe()['name'] === $erika['name'], 'freigegeben');
Wunde::lieferbar($w, false);
check(Wunde::freigabe() !== null, 'Lieferbarkeit berührt die Freigabe nicht');
$alt = Wunde::vorher(Wunde::eine($w));
Wunde::speichern($w, ['wechsel' => 'alle 3 Tage', 'vorher' => $alt] + $a);
wirft(static fn() => Wunde::speichern($w, ['wechsel' => 'täglich', 'vorher' => $alt] + $a), 'Auflage an zwei Geräten', 'inzwischen');
check(Wunde::freigabe() === null, 'jede fachliche Änderung hebt die Freigabe auf');
echo "OK Fortbildung, Lesepfade und Wundstandard\n";
