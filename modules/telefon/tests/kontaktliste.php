<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul telefon: Anliegen auf der Liste „Für den nächsten Kontakt“ der Basis (kontaktliste.json: nur Kennung und Stand). Das Anliegen darf nie verschwinden. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTelefon\{Anlage, Anrufe, Kontaktliste, Rueckfragen, Uebersicht, Vorgaenge, Wiedervorlage};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }

$dir = sys_get_temp_dir() . '/tf-kl-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'basis', 'tasks', 'dokumente', 'dokumente/zustellfehler', 'dokumente/zurueck', 'personal'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Anrufe::$basisOrdner = "$dir/basis";
Vorgaenge::$austauschDokumente = "$dir/dokumente";
Wiedervorlage::$austausch = "$dir/tasks";
Rueckfragen::$austausch = "$dir/personal";
$personen = rawurlencode(json_encode([['l' => 'anna', 'n' => 'Anna Beispiel', 'r' => ['vorgaenge']], ['l' => 'carla', 'n' => 'Carla Muster', 'r' => ['vorgaenge']], ['l' => 'arzt', 'n' => 'Dr. med. Erika Beispiel', 'r' => ['ruecksprache']]]));
$wer = static fn(string $l, string $n): PraxisherzModul => new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => $l, 'PRAXISHERZ_NAME' => rawurlencode($n), 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31), 'PRAXISHERZ_PERSONEN' => $personen], "$dir/verbindungen", "$dir/schluessel");
$k = $GLOBALS['tf_test_modul'] = $wer('anna', 'Anna Beispiel');
Vorgaenge::schluesselSicherstellen($k);

$neu = static fn(string $text): string => Vorgaenge::anlegen($k, ['art' => 'rueckruf', 'name' => 'Max Mustermann', 'text' => $text, 'telefon' => '030 123456']);
$t0 = time() - 600;
/** Datei der Basis: Kennung → [stand, marke, zeit, wer] */
$basis = static function (array $v) use ($dir): void {
    $o = [];
    foreach ($v as $id => $e) $o[$id] = ['stand' => $e[0], 'marke' => $e[1], 'zeit' => $e[2], 'wer' => $e[3] ?? ''];
    file_put_contents("$dir/basis/kontaktliste.json", json_encode(['format' => 1, 'vorgaenge' => (object)$o], JSON_UNESCAPED_UNICODE));
};
$wo = static function (string $id): string {
    $n = Vorgaenge::anzahl();       // sammelt ein und gleicht ab wie jede Seite
    $ort = Vorgaenge::ort($id);
    if ($ort !== 'offen') return (string)$ort;
    $s = Vorgaenge::stand($id);
    $r = Wiedervorlage::spaeter($s) ? 'spaeter' : Vorgaenge::reiter($s);
    check($n[$r] > 0 && in_array($id, array_column(Vorgaenge::liste($GLOBALS['tf_test_modul'], $r), 'id'), true), "Anliegen steht im Reiter $r nicht in der Liste");
    return $r;
};
$verlauf = static fn(string $id): string => (string)json_encode(array_map(static fn($x) => $x['name'] . ' ' . $x['text'], Vorgaenge::bearbeitung((array)Vorgaenge::eins($k, $id))), JSON_UNESCAPED_UNICODE);
$aelter = static function (string $id, string $feld, mixed $wert) use ($dir): void {      // Zeiten im Stand vorgeben
    foreach (['', '/erledigt', '/papierkorb'] as $o) if (is_file($f = "$dir/daten/kienzlefon/vorgaenge$o/$id.stand.json")) { $d = json_decode((string)file_get_contents($f), true); $d[$feld] = $wert; file_put_contents($f, json_encode($d)); }
};

// ---- Auf die Liste: aus „Neu“ nach „Später“ mit Marke, sonst bleibt alles ----
$a = $neu('Blutdruck besprechen');
$b = $neu('Zweites Anliegen');
check($wo($a) === 'neu' && Vorgaenge::stand($a)['liste'] === null, 'ohne Datei der Basis: wie bisher unter „Neu“');
$basis([$a => ['offen', '7.1', $t0]]);
check($wo($a) === 'spaeter' && $wo($b) === 'neu', 'auf der Liste ⇒ „Später“, das andere bleibt');
$zeile = PraxisherzTelefon\Ansicht::zeilen(Vorgaenge::liste($k, 'spaeter'), 'spaeter', '', []);
check(substr_count($zeile, 'Auf der Liste') === 1, 'Marke „Auf der Liste“ in der Zeile: ' . strip_tags($zeile));
check(Vorgaenge::inHand(Vorgaenge::stand($a)), 'nichts erledigt oder löscht es von selbst');
$stand = (string)file_get_contents("$dir/daten/kienzlefon/vorgaenge/$a.stand.json");
check(!str_contains($stand . file_get_contents("$dir/daten/kienzlefon/kontaktliste.json"), 'Blutdruck'), 'kein Text im Stand');

// Text oder Datum des Punkts geändert (neue Marke, gleicher Punkt): nichts bewegt sich, auch nicht ein inzwischen nach vorn geholtes
$basis([$a => ['offen', '7.2', time()]]);
check($wo($a) === 'spaeter' && Vorgaenge::stand($a)['liste']['marke'] === '7.2' && Vorgaenge::stand($a)['liste']['seit'] === $t0, 'Text geändert');
Kontaktliste::vor($a);
$basis([$a => ['offen', '7.3', time()]]);
check($wo($a) === 'neu', 'nach vorn geholt, Text geändert ⇒ bleibt vorn');
Kontaktliste::bleibt($a);
check($wo($a) === 'spaeter', '„Nach „Später“ legen“');

// Unlesbare Datei oder keine Sicht auf den Ordner: nichts ändern
file_put_contents("$dir/basis/kontaktliste.json", '{"format":1,"vorgaenge":');
check($wo($a) === 'spaeter', 'halbe Datei ändert nichts');
file_put_contents("$dir/basis/kontaktliste.json", '{"format":2,"vorgaenge":{}}');
check($wo($a) === 'spaeter', 'unbekanntes Format ändert nichts');
Anrufe::$basisOrdner = '';
check($wo($a) === 'spaeter', 'Verbindung nicht zu sehen ändert nichts');
Anrufe::$basisOrdner = "$dir/basis";

// ---- Abgehakt ⇒ erledigt mit Vermerk; Rückgängig ⇒ wieder „Später“; Löschen ⇒ nach vorn ----
$basis([$a => ['erledigt', '7.4', time(), 'Carla Muster']]);
check($wo($a) === 'erledigt', 'abgehakt ⇒ erledigt');
$s = Vorgaenge::stand($a);
check($s['erledigt']['name'] === 'Carla Muster' && $s['erledigt']['von'] === '' && str_contains($verlauf($a), 'Carla Muster ' . Kontaktliste::TAT), 'Vermerk mit Namen im Verlauf: ' . $verlauf($a));
$basis([$a => ['offen', '7.5', time()]]);
check($wo($a) === 'spaeter' && !str_contains($verlauf($a), 'abgehakt'), 'Rückgängig ⇒ wieder „Später“, der Vermerk geht mit zurück');
$basis([]);
check($wo($a) === 'neu' && Vorgaenge::stand($a)['liste'] === null, 'Punkt gelöscht oder zurückgeholt ⇒ wieder „Neu“');
$basis([$a => ['offen', '8.1', time()]]);
check($wo($a) === 'spaeter', 'erneut auf die Liste (neuer Punkt)');
unlink("$dir/basis/kontaktliste.json");
check($wo($a) === 'neu', 'Datei der Basis fehlt ⇒ nach vorn');

// Je Marke einmal: im Telefon wieder geöffnet, bleibt offen; fällt der Punkt nach Tagen aus der Datei, bleibt Erledigtes erledigt
$basis([$a => ['erledigt', '8.2', time(), 'Carla Muster']]);
check($wo($a) === 'erledigt', 'abgehakt, ohne dass „offen“ je zu sehen war');
Vorgaenge::verschieben($a, 'offen');
Vorgaenge::verschieben($b, 'offen');
$basis([$a => ['erledigt', '8.2', time(), 'Carla Muster'], $b => ['offen', '9.1', time()]]);
check($wo($a) === 'neu', 'dieselbe Marke erledigt nicht noch einmal');
$basis([$a => ['erledigt', '8.3', time(), 'Carla Muster']]);
check($wo($a) === 'erledigt' && $wo($b) === 'neu', 'neue Marke erledigt wieder');
$basis([]);
check($wo($a) === 'erledigt', 'Abgehaktes fällt aus der Datei ⇒ bleibt erledigt');

// ---- Neues holt es nach vorn wie bei der Wiedervorlage ----
$c = $neu('Kontrolle');
$basis([$c => ['offen', '10.1', $t0]]);
check($wo($c) === 'spaeter', 'auf der Liste');
Vorgaenge::ruecksprache($k, $c, 'arzt', $k->personen(), 'Reicht das nächste Woche?');
check($wo($c) === 'ruecksprache', 'eine offene Frage bleibt beim Arzt');
Vorgaenge::zurueckschicken($wer('arzt', 'Dr. med. Erika Beispiel'), $c, 'Bitte früher');
check($wo($c) === 'bearbeitung', 'Antwort vom Arzt holt es nach vorn');
Kontaktliste::bleibt($c);
$aelter($c, 'liste', ['seit' => time() + 1] + Vorgaenge::stand($c)['liste']);
check($wo($c) === 'spaeter', 'wieder zurückgelegt');
Vorgaenge::uebernehmen($k, $c);
check($wo($c) === 'bearbeitung', '„Übernehmen“ holt es in „In Arbeit“');
Kontaktliste::bleibt($c);
check($wo($c) === 'spaeter', 'zurückgelegt');
Vorgaenge::dringend($c, true);
check($wo($c) === 'bearbeitung', 'nachträglich „dringend“ holt es nach vorn');
Kontaktliste::bleibt($c);
check($wo($c) === 'spaeter', 'bewusst trotz „dringend“ auf der Liste');
Vorgaenge::dringend($c, false);
$aelter($c, 'liste', ['seit' => $t0] + Vorgaenge::stand($c)['liste']);
$aelter($c, 'anrufe', ['k' => ['20261224_080000_000009' => $t0 + 60], 'leer' => false, 'gespraech' => 0]);
check($wo($c) === 'bearbeitung', 'vergeblicher Anruf holt es nach vorn');
$aelter($c, 'anrufe', ['k' => ['20261224_080000_000009' => $t0 + 60], 'leer' => false, 'gespraech' => $t0 + 90]);
check($wo($c) === 'spaeter', 'danach gesprochen');
// Zustellfehler, auch wenn das Anliegen schon erledigt ist
file_put_contents("$dir/daten/mail-marken.json", json_encode(['0a1b2c3d4e5f6a7b' => [$c, time()]]));
file_put_contents("$dir/dokumente/zustellfehler/0a1b2c3d4e5f6a7b.json", json_encode(['marke' => '0a1b2c3d4e5f6a7b', 'code' => '5.1.1', 'zeit' => $t0 - 60]));
check($wo($c) === 'neu', 'unzustellbar holt es nach vorn (auch mit früherer Zeit in der Meldung): ' . $wo($c));

// Carla fehlt heute: Wartendes zählt nicht als liegen geblieben und wird nicht mit übernommen
$d = $neu('Wartet');
Vorgaenge::uebernehmen($wer('carla', 'Carla Muster'), $d);
$basis([$c => ['offen', '10.1', $t0], $d => ['offen', '11.1', time()]]);
check($wo($d) === 'spaeter', 'in Arbeit und auf der Liste ⇒ „Später“');
file_put_contents("$dir/personal/abwesend.json", json_encode(['format' => 1, 'von' => date('Y-m-d'), 'bis' => date('Y-m-d'), 'tage' => [date('Y-m-d') => ['carla']]]));
check(!isset(Vorgaenge::verwaist('anna')['carla']), 'Wartendes ist nicht verwaist');

// ---- Wiedervorlage ----
Wiedervorlage::$heute = '2026-12-21';
$e = $neu('Mit Wiedervorlage');
Wiedervorlage::setzen($k, $e, ['tag' => '2026-12-22']);
Wiedervorlage::$heute = '2026-12-22';
check($wo($e) === 'neu', 'Wiedervorlage fällig');
$basis([$e => ['offen', '12.1', time()]]);
check($wo($e) === 'spaeter' && Vorgaenge::wiedervorlagen() === [], 'die schon fällige Wiedervorlage hält es nicht vorn und zählt nicht in Aufgaben');
$basis([]);
check($wo($e) === 'neu' && Vorgaenge::stand($e)['wv']['tag'] === '2026-12-22', 'zurückgeholt: Wiedervorlage wie zuvor');
$basis([$e => ['offen', '13.1', time()]]);
$wo($e);
Wiedervorlage::setzen($k, $e, ['tag' => '2026-12-23']);
check($wo($e) === 'spaeter', 'neue Wiedervorlage und Liste');
Wiedervorlage::$heute = '2026-12-23';
check($wo($e) === 'neu', 'neue Wiedervorlage fällig ⇒ nach vorn, obwohl es auf der Liste steht');
Wiedervorlage::$heute = null;

// Abgehakt und zurück: eine Wiedervorlage in der Zukunft gilt danach wieder
Wiedervorlage::setzen($k, $e, ['tag' => $spaeter = date('Y-m-d', time() + 9 * 86400)]);
$basis([$e => ['offen', '13.2', time()]]); $wo($e);
$basis([$e => ['erledigt', '13.3', time(), 'Carla Muster']]);
check($wo($e) === 'erledigt' && Vorgaenge::stand($e)['wv'] === null, 'abgehakt: die Wiedervorlage endet');
$basis([$e => ['offen', '13.4', time()]]);
check($wo($e) === 'spaeter' && Vorgaenge::stand($e)['wv']['tag'] === $spaeter, 'Rückgängig: die Wiedervorlage ist wieder da');
$basis([]);
check($wo($e) === 'spaeter' && Vorgaenge::stand($e)['wv']['tag'] === $spaeter, 'von der Liste: sie gilt weiter');

// ---- Rückgängig nach erneutem „Auf die Liste“: Der früher abgehakte Punkt (kleinere Nummer) schließt nichts ----
$h = $neu('Zweimal auf der Liste');
$basis([$h => ['erledigt', '20.2', time() - 9, 'Carla Muster']]);
check($wo($h) === 'erledigt', 'abgehakt');
Vorgaenge::verschieben($h, 'offen');
$basis([$h => ['offen', '21.1', time()]]);
check($wo($h) === 'spaeter', 'noch einmal auf die Liste');
$basis([$h => ['erledigt', '20.2', time() - 9, 'Carla Muster']]);
check($wo($h) === 'neu' && $wo($h) === 'neu', 'Rückgängig ⇒ offen, nicht erledigt: ' . $wo($h));
$basis([]);
check($wo($h) === 'neu', 'auch danach');

// ---- Abgehakt, aber hier ist noch etwas offen: Das Anliegen bleibt vorn, der Verlauf nennt es ----
$p = $neu('Frage an den Arzt');
$basis([$p => ['offen', '22.1', time() - 5]]); $wo($p);
Vorgaenge::ruecksprache($k, $p, 'arzt', $k->personen(), 'Dosis so lassen?');
$basis([$p => ['erledigt', '22.2', time(), 'Carla Muster']]);
check($wo($p) === 'ruecksprache' && Vorgaenge::stand($p)['liste']['stand'] === 'erledigt' && str_contains($verlauf($p), Kontaktliste::TAT), 'offene Frage bleibt beim Arzt: ' . $wo($p));
$basis([$p => ['offen', '22.3', time()]]);
check($wo($p) === 'ruecksprache' && !str_contains($verlauf($p), 'abgehakt'), 'Rückgängig nimmt den Vermerk wieder weg');
Vorgaenge::zurueckschicken($wer('arzt', 'Dr. med. Erika Beispiel'), $p, 'Bitte halbieren');
$basis([$p => ['erledigt', '22.4', time(), 'Carla Muster']]);
check($wo($p) === 'bearbeitung', 'ungelesene Antwort des Arztes bleibt vorn: ' . $wo($p));
Vorgaenge::antwortGesehen('anna', $p);
$basis([$p => ['offen', '22.5', time()]]); $wo($p);
$basis([$p => ['erledigt', '22.6', time(), 'Carla Muster']]);
check($wo($p) === 'erledigt', 'gelesen ⇒ abgehakt schließt es');
$q = $neu('E-Mail kam nicht an');
$basis([$q => ['offen', '23.1', time()]]); $wo($q);
$aelter($q, 'mail', ['fehler' => ['zeit' => time(), 'code' => '5.1.1', 'gesehen' => false]]);
$basis([$q => ['erledigt', '23.2', time(), 'Carla Muster']]);
check($wo($q) === 'neu', 'unzustellbare Antwort bleibt vorn: ' . $wo($q));

// ---- Im Telefon abgeschlossen, Punkt noch offen ----
$f = $neu('Hier erledigt');
$basis([$f => ['offen', '14.1', time() - 5]]);
$wo($f);
$kennung = Vorgaenge::abschliessen($k, $f, 'erledigt', 10);
$basis([$f => ['offen', '14.2', time()]]);
check($wo($f) === 'erledigt', 'Text des Punkts geändert: hier Erledigtes bleibt erledigt');
check(Kontaktliste::uebrig() === [], 'solange „Rückgängig“ geht, bleibt der Punkt stehen');
Vorgaenge::abschlussZurueck($k, $f, $kennung);
check($wo($f) === 'spaeter', 'Rückgängig: wieder „Später“, Punkt und Anliegen wie zuvor');
Vorgaenge::abschliessen($k, $f, 'papierkorb', 0);
check(Kontaktliste::uebrig() === [$f], 'danach nimmt die Seite den Punkt von der Liste');
$basis([]);
check($wo($f) === 'papierkorb' && Kontaktliste::uebrig() === [] && Vorgaenge::stand($f)['liste'] === null, 'Punkt weg, Anliegen bleibt im Papierkorb');
$basis([$f => ['offen', '14.3', time()]]);
check($wo($f) === 'spaeter', '„Rückgängig“ in der Liste holt auch das Anliegen zurück');
// Klick „Auf die Liste“ und gleich danach „Erledigt“: das Spätere gilt
$g = $neu('Schnell');
Vorgaenge::abschliessen($k, $g, 'erledigt', 0);
$basis([$g => ['offen', '15.1', time() - 30]]);
check($wo($g) === 'erledigt' && Kontaktliste::uebrig() === [$g], 'nach dem Schritt der Liste erledigt ⇒ bleibt erledigt, der Punkt geht');

// Endgültig gelöscht, während der Punkt offen ist: Die Kennung bleibt gemerkt, bis er weg ist (sonst zeigte er auf nichts)
$x = $neu('Weg damit');
$basis([$x => ['offen', '17.1', time() - 60]]); $wo($x);
Vorgaenge::loeschen($x); Vorgaenge::loeschen($x);
check(Vorgaenge::ort($x) === null && Kontaktliste::uebrig() === [$x], 'endgültig gelöscht ⇒ Punkt wird noch weggenommen');
$basis([$x => ['offen', '17.2', time()], $m0 = '20260101_080000_000001' => ['offen', '18.1', time()]]); Vorgaenge::anzahl();
check(Kontaktliste::uebrig() === [$x], 'auch nach einer Änderung dort; ein hier unbekanntes Anliegen (Sicherung) bleibt unberührt');
$basis([]); Vorgaenge::anzahl();
check(Kontaktliste::uebrig() === [] && !str_contains((string)file_get_contents("$dir/daten/kienzlefon/kontaktliste.json"), $x), 'Punkt weg ⇒ vergessen');

// ---- Dokumente legt die E-Mail in einen Ordner: ein Anliegen auf der Liste gilt als angefasst ----
$m = date('Ymd_His') . '_mail-0a1b2c3d4e5f';
rename("$dir/daten/kienzlefon/vorgaenge/$b.json.enc", "$dir/daten/kienzlefon/vorgaenge/$m.json.enc");
$basis([$m => ['offen', '16.1', time()]]);
check($wo($m) === 'spaeter', 'E-Mail-Anliegen auf der Liste');
file_put_contents("$dir/dokumente/zurueck/$m.json", json_encode(['kennung' => $m]));
check($wo($m) === 'spaeter' && !is_file("$dir/dokumente/zurueck/$m.json"), 'bleibt im Telefon, auch wenn die E-Mail dort abgelegt wird');
// Leere Aufnahme vom Band: sonst verschwindet ein unberührtes Anliegen von selbst
$leer = new ReflectionMethod(Vorgaenge::class, 'unberuehrt');
$frei = ['status' => 'neu', 'dringend' => false, 'anliegen' => [], 'anrufe' => null] + array_fill_keys(['wv', 'liste', 'patient', 'hand', 'akte', 'antwort'], null);
check($leer->invoke(null, '20261224_081200_000001', 'offen', $frei) && !$leer->invoke(null, '20261224_081200_000001', 'offen', ['liste' => Vorgaenge::stand($m)['liste']] + $frei), 'auf der Liste ⇒ nicht unberührt');

// ---- Text und Herkunft des Punkts: in der Sprechstunde verständlich, ohne das Anliegen zu öffnen ----
$text = new ReflectionMethod(PraxisherzTelefon\Ansicht::class, 'listeText');
$woher = new ReflectionMethod(PraxisherzTelefon\Ansicht::class, 'listeWoher');
$v = static fn(array $d, string $typ = 'mehrere_anliegen', array $kommentare = [], string $id = '20261224_081200_web-0a1b2c3d4e5f'): array => ['id' => $id, 'typ' => $typ, 'daten' => $d, 'kommentare' => $kommentare, 'stand' => [], 'zeit' => '2026-12-24T08:12:00+01:00'];
$t = $text->invoke(null, $v(['medikamente' => "Metoprolol 47,5 mg\nRamipril 5 mg\n"], 'rezeptbestellung'));
check($t === 'Rezept: Metoprolol 47,5 mg; Ramipril 5 mg', 'Rezept mit Art, je Medikament getrennt: ' . $t);
$t = $text->invoke(null, $v(['anliegen_liste' => [['typ' => 'rezeptbestellung', 'medikamente' => 'Ibuprofen 400'], ['typ' => 'ueb_req', 'fachrichtung' => 'Kardiologie', 'grund' => 'Kontrolle']]]));
check($t === 'Rezept: Ibuprofen 400; Überweisung: Kardiologie; Kontrolle', 'mehrere Anliegen: ' . $t);
$mail = ['quelle' => 'email', 'betreff' => 'Frage zum Laborwert', 'anliegen' => "Sehr geehrte Damen und Herren,\n\nich hätte eine Frage.\n\nMit freundlichen Grüßen"];
check($text->invoke(null, $v($mail, 'email')) === 'Frage zum Laborwert', 'E-Mail: Betreff statt Anrede und Gruß: ' . $text->invoke(null, $v($mail, 'email')));
check($text->invoke(null, $v($mail, 'email', [['art' => 'ki', 'text' => "Möchte den Kaliumwert besprechen.\nKein Rückruf nötig."]])) === 'Möchte den Kaliumwert besprechen. Kein Rückruf nötig.', 'Zusammenfassung geht vor');
check($woher->invoke(null, $v([])) === 'Online-Anfrage' && $woher->invoke(null, $v([], '', [], $m)) === 'E-Mail', 'Herkunft');

// Fremde Kennungen, Verweise und Unsinn in der Datei stören nicht
file_put_contents("$dir/basis/kontaktliste.json", json_encode(['format' => 1, 'vorgaenge' => ['../x' => ['stand' => 'offen', 'marke' => '1.1'], $m => ['stand' => 'offen', 'marke' => 'x'], $a => 5, '20200101_000000_000001' => ['stand' => 'erledigt', 'marke' => '1.1', 'zeit' => 1]]]));
check($wo($m) === 'neu', 'ungültiger Eintrag gilt wie keiner: nach vorn');
echo "Kontaktliste: alle Prüfungen bestanden.\n";
