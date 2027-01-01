<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // nichts eingestellt: Es gelten die Vorgaben
use PraxisherzDoku\{Akte, Anweisung, Aufgaben, Aufnahmen, Auskunft, Bestaetigung, Entwurf, Ki, Konflikt, Sitzungen, Speicher, Start, Unvollstaendig, Woerter, Zuordnung};
// Modul Doku ohne Webseite: Entwurf, Start (GDT, FHIR), Aufnahme in Teilen, KI, zwei Fenster, Rückweg (GDT, FHIR, Device Flow), Löschfristen. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = '', string $klasse = \Throwable::class): \Throwable {
    try { $f(); } catch (\Throwable $e) { check($e instanceof $klasse, "$msg: " . get_class($e) . ' ' . $e->getMessage()); check($teil === '' || str_contains($e->getMessage(), $teil), "$msg: " . $e->getMessage()); return $e; }
    check(false, "$msg: keine Ausnahme"); exit(1);
}
$dir = sys_get_temp_dir() . '/doku-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'gdt', 'fluechtig/daten', 'patienten', 'meldungen'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -rf ' . escapeshellarg($dir)); });
putenv("PRAXISHERZ_FLUECHTIG=$dir/fluechtig"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten"); putenv("PRAXISHERZ_PATIENTEN_MELDUNGEN=$dir/meldungen");
Speicher::$data = "$dir/daten";
file_put_contents("$dir/schluessel/doku.key", bin2hex(random_bytes(32)));
const LOKAL = 'aaaaaaaa'; const EXTERN = 'bbbbbbbb'; const PLATZ = '0123456789abcdef';
$verbinden = static function (array $zugang, array $mehr = []) use ($dir): PraxisherzModul {
    file_put_contents("$dir/verbindungen/doku.json", json_encode(['ki' => ['ausgang' => "$dir", 'anbieter' => [
        ['id' => LOKAL, 'name' => 'KI im Haus', 'art' => 'eigen', 'extern' => false, 'modell' => 'text', 'modell_ton' => 'ton', 'bereit' => true],
        ['id' => EXTERN, 'name' => 'Ferne KI', 'art' => 'stackit', 'extern' => true, 'modell' => 'text', 'modell_ton' => '', 'bereit' => true]]], 't2med_zugang' => $zugang + ['ordner' => "$dir/gdt"]] + $mehr));
    return new PraxisherzModul('doku', ['PRAXISHERZ_BENUTZER' => 'arzt', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel', 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => PLATZ, 'name' => 'Zimmer 1', 'online' => true]))], "$dir/verbindungen", "$dir/schluessel");
};
$nurGdt = ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => false];
$k = $verbinden($nurGdt);
$GLOBALS['doku_test_modul'] = $k;

// ---- Entwurf: strenge Form -----------------------------------------------------------------------------------------------------
$gut = '{"anamnese":"Husten seit 3 Tagen","befund":null,"therapie":"Ibuprofen 400 mg","prozedere":""}';
check(Entwurf::ausAntwort($gut) === ['anamnese' => 'Husten seit 3 Tagen', 'befund' => '', 'therapie' => 'Ibuprofen 400 mg', 'prozedere' => ''], 'Antwort gelesen');
$zaun = str_repeat(chr(96), 3);
check(Entwurf::ausAntwort($zaun . "json\n$gut\n$zaun")['anamnese'] === 'Husten seit 3 Tagen', 'mit Zaun');
foreach (['kein JSON' => 'Hier ist der Entwurf: ' . $gut, 'Liste' => '["a"]', 'Feld fehlt' => '{"anamnese":"","befund":"","therapie":""}', 'Feld zu viel' => substr($gut, 0, -1) . ',"diagnose":"x"}', 'kein Text' => str_replace('null', '["x"]', $gut),
    'doppelt' => substr($gut, 0, -1) . ',"therapie":"anderes"}', 'doppelt, anders geschrieben' => substr($gut, 0, -1) . ',"therapie" : "anderes"}'] as $was => $a) wirft(fn() => Entwurf::ausAntwort($a), "Antwort abgelehnt: $was", 'nicht die erwartete Form', RuntimeException::class);
check(Entwurf::ausAntwort('{"anamnese":"sagt: \"Kopf: ja\": nein","befund":"","therapie":"","prozedere":""}')['anamnese'] === 'sagt: "Kopf: ja": nein', 'Doppelpunkt und Anführungszeichen im Text sind kein Feld');
check(Entwurf::block(['anamnese' => 'A', 'befund' => '', 'therapie' => 'T', 'prozedere' => ' ']) === "ANAMNESE\nA\n\nTHERAPIE\nT", 'Block nur mit gefüllten Feldern');

// Zahlen, die im Gespräch nicht vorkommen
$z = static fn(string $t, string $g): array => Entwurf::neueZahlen(['therapie' => $t] + Entwurf::leer(), $g)['therapie'] ?? [];
check($z('Ramipril 5 mg 1-0-0', 'Ramipril fünf Milligramm, eins null null') === [], 'gesprochene Zahlen erkannt: ' . json_encode($z('Ramipril 5 mg 1-0-0', 'Ramipril fünf Milligramm, eins null null')));
check($z('Ramipril 50 mg', 'Ramipril fünf Milligramm') === ['50 mg'], 'falsche Wirkstärke fällt auf');
check($z('Metoprolol 47,5 mg', 'siebenundvierzig Komma fünf') === [] && $z('2,5 mg', '2.50 mg') === [] && $z('0,5 Tablette', 'eine halbe Tablette') === [], 'Kommazahlen');
check($z('Fieber 38,5 °C', 'gestern achtunddreißig fünf.') === [] && $z('Ibuprofen 60,5 mg', 'sechzig fünf') === ['60,5 mg'], 'Fieber ohne Komma gesprochen, sonst nicht');
check($z('L-Thyroxin 125 µg, 1000 mg', 'hundertfünfundzwanzig Mikrogramm und eintausend') === [] && $z('RR 140/90', '140 zu 90') === ['140/90'], 'große Zahlen, Schreibweise wird lieber einmal zu oft gemeldet');
check($z('Vitamin B12 geben', 'nichts') === [], 'Ziffer im Namen ist keine Zahl');

// ---- Anweisung: ohne ärztliche Freigabe kein Entwurf ------------------------------------------------------------------------------
check(mb_strlen(Anweisung::text()) <= 8000 && Anweisung::MAX + mb_strlen(Anweisung::FEST) < 8000, 'Anweisung passt in den Auftrag');
check(Anweisung::freigabe() === null, 'ab Werk nicht freigegeben');
check(Ki::zustand($k, 'ton')['grund'] !== '' && Auskunft::sammeln()['ki'][0]['an'] === false, 'KI ab Werk aus');
Ki::speichern($k, ['ton_anbieter' => LOKAL, 'text_anbieter' => LOKAL, 'sprecher' => '1']);
check(Ki::zustand($k, 'ton')['an'] && !Ki::zustand($k, 'text')['an'] && str_contains(Ki::zustand($k, 'text')['grund'], 'ärztlich freigegeben'), 'Aufnahme geht, Entwurf erst nach Freigabe');
Anweisung::speichern(Anweisung::VORGABE, true, 'Dr. Erika Beispiel', null, Anweisung::pruefwert());
check(Ki::zustand($k, 'text')['an'] && Anweisung::freigabe()['name'] === 'Dr. Erika Beispiel' && Anweisung::eigene() === '', 'freigegeben; Vorgabe bleibt Vorgabe');
Anweisung::speichern('Schreiben Sie kurz.', false, 'x');
check(!Ki::zustand($k, 'text')['an'] && Anweisung::verfallen() && str_ends_with(Anweisung::text(), Anweisung::FEST), 'Änderung hebt die Freigabe auf, der feste Teil bleibt');
wirft(fn() => Anweisung::speichern(str_repeat('x', Anweisung::MAX + 1), false, 'x'), 'zu lang');
Anweisung::speichern(Anweisung::VORGABE, true, 'Dr. Erika Beispiel');
// Externer Dienst nur mit Zustimmung; ohne Tonmodell keine Aufnahme
wirft(fn() => Ki::speichern($k, ['ton_anbieter' => LOKAL, 'text_anbieter' => EXTERN]), 'extern ohne Zustimmung', 'externer Dienst');
check(str_contains(Ki::speichern($k, ['ton_anbieter' => LOKAL, 'text_anbieter' => EXTERN, 'text_ja' => '1', 'sprecher' => '1']), 'Zustimmung') && Ki::laden()['text']['zugestimmt']['name'] === 'Dr. Erika Beispiel' && Ki::zustand($k, 'text')['an'], 'mit Zustimmung, Name vermerkt');
Ki::speichern($k, ['ton_anbieter' => EXTERN, 'ton_ja' => '1', 'text_anbieter' => LOKAL]);
check(str_contains(Ki::zustand($k, 'ton')['grund'], 'kein Modell für Aufnahmen'), 'Anbieter ohne Tonmodell');
Ki::speichern($k, ['ton_anbieter' => LOKAL, 'text_anbieter' => LOKAL, 'sprecher' => '1']);
check(Ki::laden()['text']['zugestimmt'] === null, 'Zustimmung endet mit dem Anbieter');

// ---- Start: GDT ist der übliche Weg ----------------------------------------------------------------------------------------------
$satz = static function (array $felder): string {
    $o = ''; foreach ($felder as [$f, $w]) $o .= sprintf('%03d', strlen($w) + 9) . $f . $w . "\r\n"; return base64_encode($o);
};
$auftrag = $satz([['8000', '6302'], ['9206', '3'], ['3000', '4711'], ['3101', 'Beispiel'], ['3102', 'Erika'], ['3103', '01011970'], ['3110', '2'], ['8402', 'ALLG00']]);
$ein = ['aktion' => 'doku', 'arbeitsplatz' => PLATZ, 'gdt' => $auftrag];
check(PraxisherzGdt::istAufruf($k, $ein) === true, 'GDT-Auftrag erkannt');
wirft(fn() => PraxisherzGdt::istAufruf($k, ['aktion' => 'doku', 'context_id' => 'x']), 'FHIR-Link bei „nur GDT“', 'ausgeschaltet');
$url = Start::ausGdt($k, $ein, 'praxis.example.org')['url'];
check(preg_match('~^https://praxis\.example\.org/doku/#launch=([0-9a-f]{64})&m=doku$~D', $url, $m) === 1, "Adresse ohne Patientenangaben: $url");
$p = Start::einloesen($k, $m[1]);
check($p['nachname'] === 'Beispiel' && $p['nummer'] === '4711' && $p['geburtsdatum'] === '1970-01-01' && PraxisherzGdt::istKontext($p['kontext']), 'Patient aus dem GDT-Auftrag');
check(Start::einloesen($k, $m[1]) === null && Start::token($k, $p['kontext']) === '', 'Code nur einmal, kein Token');
$rohdatei = (string)file_get_contents("$dir/daten/doku.db") . (string)@file_get_contents("$dir/daten/doku.db-wal");
check(!str_contains($rohdatei, '1970') && !str_contains($rohdatei, 'nachname') && !str_contains($rohdatei, '4711'), 'Patient nur verschlüsselt in der Datenbank');
$id = Sitzungen::fuerAufruf($k, $p, 'Dr. Beispiel');
check(Sitzungen::fuerAufruf($k, $p, 'Dr. Beispiel') === $id, 'zweiter Aufruf am selben Tag: dasselbe Gespräch');
$morgen = time() + 86400;
check(Sitzungen::fuerAufruf($k, $p, 'Dr. Beispiel', $morgen) !== $id && Sitzungen::fuerAufruf($k, ['nummer' => '4712'] + $p, 'Dr. Beispiel') !== $id && Sitzungen::fuerAufruf($k, ['geburtsdatum' => ''] + $p, 'Dr. Beispiel') !== $id, 'anderer Tag, andere Nummer oder fehlendes Geburtsdatum: neues Gespräch');

// ---- Aufnahme in Teilen --------------------------------------------------------------------------------------------------------------
$f1 = '1111111111111111'; $f2 = '2222222222222222';
$ton = "\x1A\x45\xDF\xA3" . random_bytes(5000);
wirft(fn() => Aufnahmen::beginnen($k, $id, $f1, false, 'Dr. Beispiel'), 'ohne Einverständnis', 'Einverständnis');
$nr = Aufnahmen::beginnen($k, $id, $f1, true, 'Dr. Beispiel');
check($nr === 1 && Aufnahmen::einverstanden(Sitzungen::eins($k, $id)) && !Aufnahmen::einverstanden(Sitzungen::eins($k, $id), $morgen), 'Einverständnis gilt für heute');
wirft(fn() => Aufnahmen::beginnen($k, $id, $f2, false, 'x'), 'zweites Fenster', 'anderen Fenster', Konflikt::class);
wirft(fn() => Aufnahmen::teil($id, 1, 0, 'kein Ton'), 'fremdes Format', 'Tonformat');
check(Aufnahmen::teil($id, 1, 0, substr($ton, 0, 2000)) === 2000 && Aufnahmen::teil($id, 1, 0, substr($ton, 0, 2000)) === 2000, 'Teil doppelt geschickt schadet nicht');
check(Aufnahmen::teil($id, 1, 3000, 'xx') === 2000, 'Lücke: Server nennt, was fehlt');
check(Aufnahmen::teil($id, 1, 1500, substr($ton, 1500, 1500)) === 3000, 'überlappender Teil');
check(wirft(fn() => Aufnahmen::beenden($id, 1, strlen($ton)), 'zu früh beendet', '', Unvollstaendig::class)->da === 3000, 'Rest wird nachgefordert');
Aufnahmen::teil($id, 1, 3000, substr($ton, 3000));
$a = Aufnahmen::eine($id, 1);
check(file_get_contents(Aufnahmen::datei($a)) === $ton && str_starts_with(Aufnahmen::datei($a), "$dir/fluechtig/") && (fileperms(Aufnahmen::datei($a)) & 0777) === 0600, 'Ton vollständig, flüchtig, nur für das Modul lesbar');
check(Aufnahmen::beschaeftigt(), 'kein Update während der Aufnahme');
wirft(fn() => Sitzungen::gespraechSpeichern($k, $id, 'von Hand', 1), 'Text während der Aufnahme', '', Konflikt::class);
// nahtlos zweite Aufnahme aus demselben Fenster
check(Aufnahmen::beginnen($k, $id, $f1, false, 'x') === 2, 'zweiter Abschnitt ohne neue Bestätigung');
Aufnahmen::teil($id, 2, 0, $ton);

// ---- KI: Reihenfolge, Fehlversuche, Entwurf ----------------------------------------------------------------------------------------
$rufe = []; $wartet = ['-']; $antwort = $gut;
PraxisherzModul::$kiNachbau = static function (array $x, ?string $datei) use (&$rufe, &$wartet, &$antwort): string {
    $rufe[] = $x;
    if ($x['art'] === 'ton') {
        if (in_array(basename((string)$datei), $wartet, true)) throw new RuntimeException('Die KI ist gerade beschäftigt.');
        return count(array_filter($rufe, static fn($r) => $r['art'] === 'ton')) > 90 ? '' : "[Sprecher 1] Husten seit drei Tagen.\n[Sprecher 2] Ibuprofen 400 Milligramm.";
    }
    if ($antwort instanceof Throwable) throw $antwort;
    return $antwort;
};
$t1 = basename(Aufnahmen::datei($a)); $wartet = [$t1];
Aufnahmen::beenden($id, 1, strlen($ton)); Aufnahmen::beenden($id, 1, strlen($ton)); Aufnahmen::beenden($id, 2, strlen($ton));
check(Ki::lauf($k, $id) === true && Sitzungen::eins($k, $id)['gespraech'] === '' && is_file(Ki::marke()), 'zweite fertig, erste noch nicht: Reihenfolge bleibt, Dienst eingeschaltet');
check($rufe[0]['sprecher'] === true && $rufe[0]['sprache'] === 'de' && $rufe[0]['anbieter'] === LOKAL, 'Auftrag mit Sprechertrennung');
$wartet = ['-'];
check(Ki::lauf($k, $id) === false, 'alles fertig');
$s = Sitzungen::eins($k, $id);
check(strpos($s['gespraech'], '--- Aufnahme 1, ') === 0 && strpos($s['gespraech'], '--- Aufnahme 2, ') > 0 && str_contains($s['gespraech'], '[Sprecher 2]'), 'Text mit Abschnitten');
check($s['entwurf']['therapie'] === 'Ibuprofen 400 mg' && (int)$s['hand'] === 0 && !is_file(Ki::marke()), 'Entwurf von selbst, Dienst wieder aus');
check(!glob("$dir/fluechtig/daten/ton/*") && !Aufnahmen::beschaeftigt(), 'Ton nach der Erkennung gelöscht');
$letzter = end($rufe);
check(!str_contains($letzter['text'] . $letzter['anweisung'], 'Erika') && !str_contains($letzter['text'], '4711') && $letzter['json'] === true, 'keine Felder mit Personenangaben im Auftrag');
$zahl = count($rufe); Ki::lauf($k); check(count($rufe) === $zahl, 'nichts doppelt an die KI');

// Wörterliste: Gehörtes ersetzt das Programm selbst, die richtigen Schreibweisen gehen mit an die KI
check(Woerter::fuerKi() === '' && Woerter::ersetzen('Husten') === 'Husten', 'leere Liste ändert nichts');
check(Woerter::speichern("Apixaban: a pixaban,  Apixa Bahn\r\n\r\nKlinikum Beispielstadt\nIbuprofen: ibu profen", Woerter::pruefwert()) === 3, 'drei Wörter');
check(Woerter::text() === "Apixaban: a pixaban, Apixa Bahn\nKlinikum Beispielstadt\nIbuprofen: ibu profen", 'aufgeräumt gespeichert');
check(Woerter::ersetzen("[Sprecher 1] Nehmen Sie A  Pixaban 5 mg, ibu profen nicht. Sie habe a pixabans?") === "[Sprecher 1] Nehmen Sie Apixaban 5 mg, Ibuprofen nicht. Sie habe a pixabans?", 'nur ganze Wörter, Groß- und Kleinschreibung egal, Zahlen bleiben');
wirft(fn() => Woerter::speichern('xy', str_repeat('0', 64)), 'zweites Gerät', 'inzwischen', Konflikt::class);
foreach (["Apixaban: 5 mg" => 'keine Zahlen', "Apixaban: api\nRivaroxaban: API" => 'steht schon', "Apixaban: Rivaroxaban\nRivaroxaban" => 'selbst als richtiges Wort', '[x]' => 'Sonderzeichen',
    implode("\n", array_map(static fn(int $i): string => "Wort $i", range(1, 201))) => 'höchstens 200'] as $roh => $grund) wirft(fn() => Woerter::speichern((string)$roh, Woerter::pruefwert()), "abgelehnt: $grund", $grund);
Woerter::speichern("Sprech: sprecher", Woerter::pruefwert());
check(Woerter::ersetzen('[Sprecher 1] der Sprecher') === '[Sprecher 1] der Sprech', 'Sprecherzeichen bleiben');
Woerter::speichern("Hustensaft: husten\nApixaban", Woerter::pruefwert());
$wi = Sitzungen::anlegen($k, null, '', 'x');
$nr = Aufnahmen::beginnen($k, $wi, $f1, true, 'x'); Aufnahmen::teil($wi, $nr, 0, $ton); Aufnahmen::beenden($wi, $nr, strlen($ton)); Ki::lauf($k, $wi);
$letzter = end($rufe);
check(str_contains(Sitzungen::eins($k, $wi)['gespraech'], '[Sprecher 1] Hustensaft seit') && str_contains($letzter['text'], "Hustensaft\nApixaban\n\nText des Gesprächs:") && !str_contains($letzter['anweisung'], 'Apixaban'), 'im Text ersetzt, Liste steht vor dem Gespräch');
Sitzungen::loeschen($k, $wi); Woerter::speichern('', Woerter::pruefwert());

// Diktat: ohne Haken, ohne Sprechertrennung; unter das Gespräch oder direkt in ein Feld
$di = Sitzungen::anlegen($k, $p, '', 'x');
$dikt = static function (string $ziel, string $sagt) use ($k, &$di, $f1, $ton, &$diktat): int { $diktat = $sagt; $nr = Aufnahmen::beginnen($k, $di, $f1, false, 'x', null, $ziel); Aufnahmen::teil($di, $nr, 0, $ton); Aufnahmen::beenden($di, $nr, strlen($ton)); return $nr; };
$wieBisher = PraxisherzModul::$kiNachbau;
PraxisherzModul::$kiNachbau = static function (array $x, ?string $d) use (&$diktat, &$rufe, $wieBisher): string { if ($x['art'] !== 'ton') return $wieBisher($x, $d); $rufe[] = $x; return $diktat; };
wirft(fn() => Aufnahmen::beginnen($k, $di, $f1, false, 'x', null, 'diagnose'), 'unbekanntes Ziel', 'Ungültig');
wirft(fn() => Aufnahmen::beginnen($k, $di, $f1, false, 'x'), 'Gespräch weiter nur mit Haken', '');
$dikt('befund', '[Sprecher 1] Lunge frei, Blutdruck 130 zu 80.');
check(Sitzungen::hoertNoch(Sitzungen::eins($k, $di)) && !Sitzungen::hoertGespraech(Sitzungen::eins($k, $di)) && Akte::hindernis($k, Sitzungen::eins($k, $di)) !== '', 'Diktat ins Feld: Gespräch bleibt änderbar, übertragen wartet');
// Während das Diktat umgewandelt wird, tippt jemand im selben Feld und speichert danach mit dem alten Stand
Ki::lauf($k, $di);
$s2 = Sitzungen::eins($k, $di);
check($s2['entwurf']['befund'] === 'Lunge frei, Blutdruck 130 zu 80.' && $s2['gespraech'] === '' && empty(end($rufe)['sprecher']) && !Aufnahmen::einverstanden($s2), 'steht im Feld, nicht im Gespräch');
check(Entwurf::neueZahlen($s2['entwurf'], Sitzungen::gesagt($s2)) === [], 'diktierte Zahlen gelten als gesagt');
$nr2 = Sitzungen::entwurfSpeichern($k, $di, ['befund' => 'Herz rein', 'therapie' => 'Ruhe'] + Entwurf::leer(), 1, null, Entwurf::leer());
check(Sitzungen::eins($k, $di)['entwurf']['befund'] === "Herz rein\nLunge frei, Blutdruck 130 zu 80." && Sitzungen::eins($k, $di)['entwurf']['therapie'] === 'Ruhe' && $nr2 === (int)$s2['e_nr'] + 1, 'Getipptes und Diktiertes bleiben beide');
wirft(fn() => Sitzungen::entwurfSpeichern($k, $di, ['therapie' => 'Sport'] + Entwurf::leer(), 1, null, Entwurf::leer()), 'dasselbe Feld in zwei Fenstern', '', Konflikt::class);
Sitzungen::loeschen($k, $di);
// Unter das Gespräch: eigener Abschnitt; der neue Entwurf der KI lässt Diktiertes im Feld stehen, gelöschtes Diktiertes kommt nicht zurück
$di = Sitzungen::anlegen($k, $p, '', 'x'); $antwort = $gut;
$dikt('befund', 'Rachen gerötet.'); Ki::lauf($k, $di); $dikt('therapie', 'Weg damit.'); Ki::lauf($k, $di); $dikt(Aufnahmen::DIKTAT, 'Patient hustet seit drei Tagen.');
Ki::lauf($k, $di);
$s2 = Sitzungen::eins($k, $di);
check(str_starts_with($s2['gespraech'], '--- Diktat, ') && !str_contains($s2['gespraech'], 'Rachen') && str_contains($s2['entwurf']['befund'], 'Rachen gerötet.') && str_contains($s2['entwurf']['therapie'], 'Weg damit.') && str_contains(end($rufe)['text'], 'allein gesprochen'), 'Diktat unter dem Gespräch: ' . json_encode($s2['entwurf'], JSON_UNESCAPED_UNICODE));
$nr2 = Sitzungen::entwurfSpeichern($k, $di, ['therapie' => 'Ruhe'] + array_intersect_key($s2['entwurf'], Entwurf::FELDER), (int)$s2['e_nr']);
Sitzungen::entwurfBestellen($k, $di, true, $nr2); Ki::lauf($k, $di);
$s2 = Sitzungen::eins($k, $di);
check($s2['e_stand'] === '' && !str_contains($s2['entwurf']['therapie'], 'Weg damit') && substr_count($s2['entwurf']['befund'], 'Rachen gerötet.') === 1, 'neuer Entwurf: Diktiertes bleibt einmal, Gelöschtes bleibt weg');
$dikt('befund', ''); Ki::lauf($k, $di);
check(PraxisherzDoku\Ansicht::diktatStand(Sitzungen::eins($k, $di)) === ['befund' => 'Diktat: kein gesprochener Text erkannt.'], 'leeres Diktat steht am Feld');

// ---- Danach zu tun: Vorschläge, Weitergeben, Abhaken ---------------------------------------------------------------------------------
$marke = static fn(string $id): string => Zuordnung::marke(Sitzungen::eins($k, $id));
check(!Aufgaben::kiAn() && Sitzungen::eins($k, $di)['a_stand'] === '' && count(Aufgaben::liste()) === 5, 'ab Werk ohne Vorschläge der KI, Liste der Praxis da');
wirft(fn() => Aufgaben::einstellen('x', false, str_repeat('0', 64)), 'zweites Gerät', 'inzwischen', Konflikt::class);
check(Aufgaben::einstellen(" Rezept \r\n\nrezept\nBlutabnahme", true, Aufgaben::pruefwert()) === 2 && Aufgaben::liste() === ['Rezept', 'Blutabnahme'], 'Liste aufgeräumt');
foreach (['{"aufgaben":"x"}', '{"aufgaben":[1]}', '{"aufgaben":[],"x":1}', 'nein'] as $x) wirft(fn() => Aufgaben::ausAntwort($x), 'falsche Antwort', 'erwartete Form', RuntimeException::class);
check(Aufgaben::ausAntwort('{"aufgaben":["Röntgen Thorax"," röntgen thorax ","' . str_repeat('x', 300) . '"]}') === ['Röntgen Thorax'], 'Doppeltes und zu Langes weg');
PraxisherzModul::$kiNachbau = static function (array $x, ?string $d) use (&$rufe, $wieBisher): string { if (!str_contains($x['anweisung'] ?? '', '"aufgaben"')) return $wieBisher($x, $d); $rufe[] = $x; return '{"aufgaben":["Röntgen Thorax"]}'; };
check(Aufgaben::bestellen($k, $di) && is_bool(Ki::lauf($k, $di)) && Sitzungen::eins($k, $di)['vorschlaege'] === ['Röntgen Thorax'] && !Aufgaben::bestellen($k, $di), 'Vorschlag der KI, einmal je Stand');
check(!str_contains(json_encode(end($rufe), JSON_UNESCAPED_UNICODE), 'Erika') && !str_contains((string)Speicher::pdo()->query("SELECT vorschlaege FROM sitzungen WHERE id = '$di'")->fetchColumn(), 'Thorax') && Aufgaben::zahl() === 0, 'ohne Namen an die KI, verschlüsselt gespeichert, nichts von selbst am Empfang');
// Gescheitert lässt sich noch einmal bestellen; nach dem Ausschalten geht Wartendes nicht mehr hinaus
Speicher::pdo()->prepare("UPDATE sitzungen SET a_stand = 'fehler', a_fehler = 'x' WHERE id = ?")->execute([$di]);
check(Aufgaben::bestellen($k, $di) && Sitzungen::eins($k, $di)['a_fehler'] === '', 'nach einem Fehler noch einmal');
Aufgaben::einstellen(Aufgaben::listeText(), false, Aufgaben::pruefwert());
$zuvor = count($rufe); Ki::lauf($k, $di);
check(count($rufe) === $zuvor && Sitzungen::eins($k, $di)['a_stand'] === '' && Sitzungen::eins($k, $di)['a_quelle'] === '', 'ausgeschaltet: kein Auftrag mehr');
Aufgaben::einstellen(Aufgaben::listeText(), true, Aufgaben::pruefwert());
$gabe = str_repeat('ab', 8);
wirft(fn() => Aufgaben::geben($k, $di, $gabe, ['', ' '], $marke($di), 'Dr. Beispiel'), 'nichts gewählt', 'mindestens einen');
wirft(fn() => Aufgaben::geben($k, $di, $gabe, ['Rezept'], 'falsch', 'Dr. Beispiel'), 'Patient geändert', '', Konflikt::class);
check(Aufgaben::geben($k, $di, $gabe, ['Rezept', 'rezept', 'Röntgen Thorax'], $marke($di), 'Dr. Beispiel') === 2 && Aufgaben::geben($k, $di, $gabe, ['Rezept'], $marke($di), 'Dr. Beispiel') === 0 && Aufgaben::zahl() === 2, 'zweiter Klick gibt nichts doppelt');
$roh = json_encode(Speicher::pdo()->query('SELECT * FROM aufgaben')->fetchAll());
check(!str_contains($roh, 'Rezept') && $p['vorname'] !== '' && !str_contains($roh, $p['vorname']), 'Patient und Text verschlüsselt');
$l = array_values(Aufgaben::alle($k, 'offen'))[0];
check($l[0]['text'] === 'Rezept' && $l[0]['patient']['nummer'] === $p['nummer'], 'am Empfang lesbar');
check(Aufgaben::abhaken((int)$l[0]['id'], true, 'Carla') && !Aufgaben::abhaken((int)$l[0]['id'], true, 'Anna') && Aufgaben::zahl('erledigt') === 1, 'zweimal abhaken schadet nicht');
wirft(fn() => Aufgaben::zuruecknehmen($di, $gabe), 'schon etwas erledigt', 'schon etwas erledigt');
Aufgaben::abhaken((int)$l[0]['id'], false, 'Carla');
Aufgaben::zuruecknehmen($di, $gabe);
check(Aufgaben::zahl() === 0, 'zurückgenommen: alles dieses Klicks');
Aufgaben::geben($k, $di, str_repeat('cd', 8), ['Rezept', 'Blutabnahme'], $marke($di), 'Dr. Beispiel');
$ohne = Sitzungen::anlegen($k, null, '', 'x');
$vorab = (int)array_values(Aufgaben::alle($k, 'offen'))[0][0]['id'];
Aufgaben::abhaken($vorab, true, 'Carla');
wirft(fn() => Aufgaben::geben($k, $ohne, str_repeat('ef', 8), ['Rezept'], $marke($ohne), 'x'), 'ohne Patient keine Aufgabe', 'Noch ohne Patient');
Sitzungen::zuordnen($k, $di, ['nummer' => '5522', 'vorname' => 'Tom', 'nachname' => 'Anders', 'name' => 'Tom Anders', 'geburtsdatum' => '1981-01-01', 'pid' => '', 'geschlecht' => ''], $marke($di));
Aufgaben::abhaken($vorab, false, 'Carla');
check(array_column(array_column(array_values(Aufgaben::alle($k, 'offen'))[0], 'patient'), 'nummer') === ['5522', '5522'], 'anderer Patient am Gespräch: alle Aufgaben ziehen mit, auch zurückgeholte');
PraxisherzDoku\AufgabenModul::$austausch = "$dir/austausch-aufgaben";
PraxisherzDoku\AufgabenModul::melden();
mkdir("$dir/austausch-aufgaben"); PraxisherzDoku\AufgabenModul::melden();
check(json_decode((string)file_get_contents("$dir/austausch-aufgaben/fuer-aufgaben.json"), true) === ['format' => 1, 'eintraege' => [['ab' => date('Y-m-d', (int)array_values(Aufgaben::alle($k, 'offen'))[0][0]['zeit']), 'fuer' => '', 'art' => 'aufgabe', 'n' => 2]]], 'an „Mein Tag“ nur die Zahl');
Sitzungen::loeschen($k, $di); Sitzungen::loeschen($k, $ohne);
check(Aufgaben::zahl() === 2, 'Gespräch gelöscht: Aufgaben bleiben');
$l = array_values(Aufgaben::alle($k, 'offen'))[0];
Aufgaben::abhaken((int)$l[0]['id'], true, 'Carla', time() - 8 * 86400);
Aufgaben::aufraeumen(time(), $k->fristen());
check(Aufgaben::zahl('erledigt') === 0 && Aufgaben::zahl() === 1, 'Erledigtes nach 7 Tagen weg, Offenes bleibt');
Aufgaben::abhaken((int)$l[1]['id'], true, 'Carla', time() - 8 * 86400); Aufgaben::aufraeumen(time(), $k->fristen());
Aufgaben::einstellen(Aufgaben::VORGABE, false, Aufgaben::pruefwert());
PraxisherzModul::$kiNachbau = $wieBisher;

// Von Hand Geändertes überschreibt die KI nie
$e = (int)$s['e_nr'];
$e = Sitzungen::entwurfSpeichern($k, $id, ['befund' => 'Lunge frei'] + $s['entwurf'], $e);
wirft(fn() => Sitzungen::entwurfSpeichern($k, $id, ['befund' => 'anderes'] + $s['entwurf'], $e - 1), 'zweites Fenster am Entwurf', '', Konflikt::class);
$g = Sitzungen::gespraechSpeichern($k, $id, $s['gespraech'] . "\nZusatz", (int)$s['g_nr']);
wirft(fn() => Sitzungen::gespraechSpeichern($k, $id, 'anderes', $g - 1), 'zweites Fenster am Gespräch', '', Konflikt::class);
check(Sitzungen::entwurfBestellen($k, $id, false) === false && Sitzungen::eins($k, $id)['entwurf']['befund'] === 'Lunge frei', 'nach Änderung von Hand kein neuer Entwurf von selbst');
check(Sitzungen::entwurfBestellen($k, $id, true, $e), 'mit Knopf schon');
$quelle = Sitzungen::eins($k, $id)['e_quelle'];
Sitzungen::entwurfSpeichern($k, $id, ['befund' => 'doch selbst'] + $s['entwurf'], $e); $e++;
check(Sitzungen::entwurfVonKi($k, $id, $quelle, Entwurf::leer()) === false && Sitzungen::eins($k, $id)['entwurf']['befund'] === 'doch selbst', 'inzwischen selbst geschrieben: Antwort der KI verfällt');
// Fehlversuche
$antwort = new RuntimeException('Die KI hat nicht geantwortet.');
Sitzungen::entwurfBestellen($k, $id, true, $e);
$t = time() + 5;
for ($i = 1; $i <= 3; $i++) { Ki::lauf($k, $id, $t); $x = Sitzungen::eins($k, $id); check((int)$x['e_versuche'] === $i && $x['e_stand'] === ($i < 3 ? 'wartet' : 'fehler'), "Versuch $i"); Ki::lauf($k, $id, $t + 5); check((int)Sitzungen::eins($k, $id)['e_versuche'] === $i, 'Pause zwischen Versuchen'); $t += Ki::PAUSE + 1; }
check(Sitzungen::eins($k, $id)['entwurf']['befund'] === 'doch selbst', 'alter Text bleibt bei Fehlern stehen');
$antwort = substr($gut, 0, -1) . ',"diagnose":"x"}';
Sitzungen::entwurfBestellen($k, $id, true, $e); Ki::lauf($k, $id);
check(str_contains(Sitzungen::eins($k, $id)['e_fehler'], 'unbekanntes Feld'), 'falsche Form ist ein Fehlversuch');
$antwort = $gut;
Ki::lauf($k, $id, time() + Ki::PAUSE + 60);
check(Sitzungen::eins($k, $id)['entwurf']['befund'] === '' && Sitzungen::eins($k, $id)['e_stand'] === '', 'danach der neue Entwurf');

// Verlorener Ton, abgerissene Aufnahme, Frist
$pid = Sitzungen::anlegen($k, null, '', 'Dr. Beispiel');
Aufnahmen::beginnen($k, $pid, $f1, true, 'x'); Aufnahmen::teil($pid, 1, 0, $ton);
$pa = Aufnahmen::eine($pid, 1);
check(!Aufnahmen::still($pa) && Aufnahmen::still($pa, time() + Aufnahmen::STILL + 5), 'abgerissen nach einer Weile');
check(Aufnahmen::beginnen($k, $pid, $f2, false, 'x', time() + 200) === 2, 'abgerissene Aufnahme hält niemanden auf');
Aufnahmen::teil($pid, 2, 0, $ton);
unlink(Aufnahmen::datei($pa));
wirft(fn() => Aufnahmen::beenden($pid, 1, null), 'Ton verloren', 'nicht mehr da');
check(Aufnahmen::eine($pid, 1)['stand'] === 'fehler', 'Verlust bleibt sichtbar');
Aufnahmen::altesWeg(time() + Aufnahmen::TON_STUNDEN * 3600 + 300);
check(Aufnahmen::eine($pid, 2)['fehler'] === Aufnahmen::VERLOREN && !glob("$dir/fluechtig/daten/ton/*"), 'Ton nach der Frist gelöscht');
Aufnahmen::beginnen($k, $pid, $f1, false, 'x'); Aufnahmen::beenden($pid, 3, 0);
check(Aufnahmen::eine($pid, 3)['stand'] === 'verworfen', 'sofort beendet: nichts aufgenommen');
Aufnahmen::beginnen($k, $pid, $f1, false, 'x'); Aufnahmen::teil($pid, 4, 0, $ton);
Aufnahmen::verwerfen($pid, 4);
check(!glob("$dir/fluechtig/daten/ton/*"), 'verworfen heißt gelöscht');

/** Übertragen mit dem Patienten, der gerade am Gespräch steht (wie die Seite). */
function uebertragen(PraxisherzModul $k, Closure $fhir, string $id, int $nr, bool $geprueft, string $wer): string {
    return Akte::uebertragen($k, $fhir, $id, $nr, $geprueft, Zuordnung::marke(Sitzungen::eins($k, $id)), $wer);
}

// ---- Rückweg: GDT ------------------------------------------------------------------------------------------------------------------
$fhir = static function (): PraxisherzFhir { throw new RuntimeException('FHIR darf hier nicht benutzt werden'); };
$s = Sitzungen::eins($k, $id); $e = (int)$s['e_nr'];
Sitzungen::entwurfSpeichern($k, $pid, ['befund' => 'Lunge frei'] + Entwurf::leer(), (int)Sitzungen::eins($k, $pid)['e_nr']);
check(str_contains(Akte::hindernis($k, Sitzungen::eins($k, $pid)), 'Noch ohne Patient'), 'ohne Patient geht nichts in die Akte');
wirft(fn() => uebertragen($k, $fhir, $pid, (int)Sitzungen::eins($k, $pid)['e_nr'], true, 'x'), 'ohne Patient auch nicht am Browser vorbei', 'Noch ohne Patient');
wirft(fn() => uebertragen($k, $fhir, $id, $e, false, 'Dr. Beispiel'), 'ohne Haken', 'verglichen');
wirft(fn() => uebertragen($k, $fhir, $id, $e - 1, true, 'Dr. Beispiel'), 'alter Stand', 'inzwischen geändert', Konflikt::class);
$lang = Sitzungen::entwurfSpeichern($k, $id, ['befund' => implode("\n", array_fill(0, 120, 'Zeile'))] + $s['entwurf'], $e);
wirft(fn() => uebertragen($k, $fhir, $id, $lang, true, 'x'), 'zu viele Zeilen für GDT', 'zu viele Zeilen');
$lang = Sitzungen::entwurfSpeichern($k, $id, ['befund' => str_repeat('x', Entwurf::MAX + 1)] + $s['entwurf'], $lang);
wirft(fn() => uebertragen($k, $fhir, $id, $lang, true, 'x'), 'zu lang', 'zu lang');
check(Akte::gdtZeilen("a\n\n" . str_repeat('b', 201)) === 4, 'Zeilen wie in der GDT-Datei');
$e = Sitzungen::entwurfSpeichern($k, $id, $s['entwurf'], $lang);
$satzA = uebertragen($k, $fhir, $id, $e, true, 'Dr. Beispiel');
$dateien = glob("$dir/gdt/gdt-*.json");
$j = json_decode((string)file_get_contents($dateien[0]), true);
check(count($dateien) === 1 && $j['aktion'] === 'doku' && $j['platz'] === PLATZ && $j['patient']['nummer'] === '4711' && $j['text'] === Entwurf::block($s['entwurf']) && $j['quittung'] === true && $j['pdf'] === '', 'eine GDT-Datei an den PC des Auftrags');
check(str_contains($satzA, 'An den PC') && !str_contains($satzA, 'In die Akte übertragen'), 'keine falsche Erfolgsmeldung vor der Quittung');
wirft(fn() => uebertragen($k, $fhir, $id, $e, true, 'x'), 'zweiter Klick', 'schon übertragen');
check(count(glob("$dir/gdt/gdt-*.json")) === 1, 'nichts doppelt');
wirft(fn() => Sitzungen::entwurfSpeichern($k, $id, Entwurf::leer(), $e), 'übertragen ist fest', 'schon übertragen');
check(Akte::gdtStand($k, Sitzungen::eins($k, $id))[1] === 'warn', 'wartet auf den PC');
wirft(fn() => Akte::wiederOeffnen($k, $id), 'ohne Fehler kein zweites Mal', 'doppelt');
$kennung = Sitzungen::eins($k, $id)['gdt'];
$quittieren = static function (string $stand, string $text = '') use ($dir, &$kennung): void { @unlink("$dir/gdt/gdt-$kennung.json"); file_put_contents("$dir/gdt/quittung-$kennung.json", json_encode(['stand' => $stand, 'text' => $text, 'zeit' => time()])); };
$quittieren('fehler', 'Ordner nicht beschreibbar');
Akte::quittungen($k);
check(Akte::gdtStand($k, Sitzungen::eins($k, $id))[1] === 'err' && Sitzungen::zahlen()['gdt'] === 1 && !glob("$dir/gdt/quittung-*"), 'nicht geschrieben wird gemeldet');
Akte::wiederOeffnen($k, $id);
uebertragen($k, $fhir, $id, $e, true, 'Dr. Beispiel');
$kennung = Sitzungen::eins($k, $id)['gdt']; $quittieren('ok'); Akte::quittungen($k, $id);
check(Akte::gdtStand($k, Sitzungen::eins($k, $id))[1] === 'ok' && Sitzungen::zahlen()['gdt'] === 0, 'am PC geschrieben');

// ---- Rückweg: T2med-API (vorbereitet) – Link mit FHIR-Kontext, Device Flow ------------------------------------------------------------
$t2 = ['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => []];
$kf = $verbinden(['weg' => 'fhir', 'gdt' => true, 'aufruf' => true, 'ohne' => false], ['t2med' => $t2]);
$FhirNachbau = new class($t2) extends PraxisherzFhir {
    public array $gesendet = []; public ?Throwable $fehler = null; public string $geb = '1970-01-01';
    public function patient(string $kontext, string $token): array { if ($token !== 'geheim') throw new RuntimeException('Token abgelehnt'); return ['id' => 'pat-1', 'nummer' => '4711', 'name' => 'Erika Beispiel', 'vorname' => 'Erika', 'nachname' => 'Beispiel', 'geburtsdatum' => $this->geb, 'geschlecht' => 'female', 'telefon' => '0170 0000000', 'email' => '']; }
    public function transaktionSenden(string $token, array $bundle): void { $this->gesendet[] = [$token, $bundle]; if ($this->fehler) throw $this->fehler; }
    public function kontextOhneAkte(array $zugang, array $patient): array { return ['kontext' => 'dev-1', 'patient' => ['id' => 'pat-1'] + $patient]; }
};
$f = static fn(): PraxisherzFhir => $FhirNachbau;
$link = ['aktion' => 'doku', 'context_id' => 'ctx-1', 'oauth_token' => 'geheim', 'fhir_base_url' => $t2['base_url']];
check(PraxisherzGdt::istAufruf($kf, $link) === false, 'Link wird erkannt');
wirft(fn() => Start::anlegen($kf, ['fhir_base_url' => 'https://boese.example.org'] + $link, $FhirNachbau, 'praxis.example.org'), 'fremde Adresse', 'nicht freigegeben');
wirft(fn() => Start::anlegen($kf, ['context_id' => 'gdt-' . str_repeat('a', 32)] + $link, $FhirNachbau, 'praxis.example.org'), 'GDT-Kontext über FHIR', 'Ungültiger');
preg_match('/launch=([0-9a-f]{64})/', Start::anlegen($kf, $link, $FhirNachbau, 'praxis.example.org')['url'], $m);
$p = Start::einloesen($kf, $m[1]);
check($p['pid'] === 'pat-1' && !isset($p['telefon']) && Start::token($kf, 'ctx-1') === 'geheim' && !str_contains((string)Speicher::pdo()->query("SELECT token FROM kontexte WHERE kontext = 'ctx-1'")->fetchColumn(), 'geheim'), 'Link eingelöst, Token verschlüsselt');
$neu = static function (PraxisherzModul $k, array $p): array { $id = Sitzungen::anlegen($k, $p, $p['kontext'], 'x'); $e = Sitzungen::entwurfSpeichern($k, $id, ['anamnese' => 'Husten', 'befund' => '', 'therapie' => 'Ruhe', 'prozedere' => ''], 1); return [$id, $e]; };
[$fi, $e] = $neu($kf, $p);
$anzahl = count(glob("$dir/gdt/gdt-*.json"));
check(str_contains(uebertragen($kf, $f, $fi, $e, true, 'x'), 'In die Akte übertragen'), 'über FHIR');
$b = $FhirNachbau->gesendet[0][1];
$obs = array_column($b['entry'], 'resource');
check(count($FhirNachbau->gesendet) === 1 && $b['type'] === 'transaction' && array_column($obs, 'valueString') === ['Husten'] && $obs[1]['code']['text'] === 'Ruhe' && $obs[0]['identifier'][0]['value'] === 'ctx-1', 'eine Transaktion, je Feld ein Eintrag');
check(count(glob("$dir/gdt/gdt-*.json")) === $anzahl, 'nicht zusätzlich per GDT');
$b = Akte::bundle('ctx-1', ['anamnese' => 'A', 'befund' => 'B', 'therapie' => 'T', 'prozedere' => 'P'], time())['entry'];
check(array_keys(Akte::ARTEN) === array_keys(Entwurf::FELDER) && array_map(static fn(array $x): string => $x['resource']['resourceType'] . ' ' . basename($x['resource']['meta']['profile'][0]), $b) === ['Observation FhirApiObservationAnamnese|1.0.0', 'Observation FhirApiObservationBefund|1.0.0', 'Procedure FhirApiProcedureTherapie|1.0.0', 'Procedure FhirApiProcedureProcedere|1.0.0'] && !str_contains((string)json_encode($b), 'Kuerzel'), 'eigene Eintragsarten von T2med, ohne Kürzel');
// Ausgang ungeklärt: fragen, nie von selbst wiederholen und nie auf GDT ausweichen
[$ui, $e] = $neu($kf, $p);
$FhirNachbau->fehler = new PraxisherzUnklar(PraxisherzUnklar::MELDUNG);
wirft(fn() => uebertragen($kf, $f, $ui, $e, true, 'x'), 'ungeklärt', 'nicht sicher');
$x = Sitzungen::eins($kf, $ui); $marke = Akte::marke($x);
check($x['stand'] === 'offen' && $marke->unklar() === [Akte::TEIL] && count(glob("$dir/gdt/gdt-*.json")) === $anzahl, 'steht als offen da, nichts per GDT');
$FhirNachbau->fehler = null; $n = count($FhirNachbau->gesendet);
wirft(fn() => uebertragen($kf, $f, $ui, $e, true, 'x'), 'ohne Antwort geht nichts', 'nicht sicher');
check(count($FhirNachbau->gesendet) === $n, 'nicht wiederholt');
wirft(fn() => Akte::nachgesehen($kf, $f, $ui, true, 'falsch', 'x'), 'alte Frage', 'geändert');
Akte::nachgesehen($kf, $f, $ui, true, Akte::marke(Sitzungen::eins($kf, $ui))->kennung(), 'x');
check(Sitzungen::eins($kf, $ui)['stand'] === 'uebertragen' && count($FhirNachbau->gesendet) === $n, '„Ja“: fertig ohne zweites Schreiben');
// API lehnt ab: der Ersatzweg GDT schreibt genau einmal
[$gi, $e] = $neu($kf, $p);
$FhirNachbau->fehler = new RuntimeException('Zugang abgelehnt', 401);
uebertragen($kf, $f, $gi, $e, true, 'x');
check(Sitzungen::eins($kf, $gi)['gdt'] !== '' && count(glob("$dir/gdt/gdt-*.json")) === $anzahl + 1 && str_contains(Sitzungen::eins($kf, $gi)['akte_weg'], 'per GDT, weil'), 'abgelehnt: per GDT, mit Grund');
$FhirNachbau->fehler = null;
// Device Flow: Aufruf abgelaufen, Freigabe eingetragen
mkdir("$dir/zugang", 0700);
file_put_contents("$dir/zugang/doku.json", json_encode(['token' => 'geraet', 'bis' => time() + 3000]));
$kd = $verbinden(['weg' => 'fhir', 'gdt' => false, 'aufruf' => true, 'ohne' => true], ['t2med' => $t2, 't2med_geraet' => ['datei' => "$dir/zugang/doku.json", 'client_id' => 'c', 'lanr' => '', 'bsnr' => '']]);
[$di, $e] = $neu($kd, $p);
Speicher::pdo()->exec("DELETE FROM kontexte");
if ($kd->ohneAufrufBereit()) {
    uebertragen($kd, $f, $di, $e, true, 'x');
    $l = end($FhirNachbau->gesendet);
    check($l[0] === 'geraet' && $l[1]['entry'][0]['resource']['identifier'][0]['value'] === 'dev-1', 'Device Flow mit neuem Kontext');
} else check(false, 'Device Flow im Test nicht bereit');
$ko = $verbinden(['gdt' => false, 'aufruf' => false, 'ohne' => false]);
[$oi, $e] = $neu($ko, $p);
wirft(fn() => uebertragen($ko, $f, $oi, $e, true, 'x'), 'kein Weg', 'Kein Weg in die Akte');

// ---- Bestätigungen: ab Werk verlangt, nur ein Admin schaltet sie aus -----------------------------------------------------------------
$k = $verbinden($nurGdt);
$admin = new PraxisherzModul('doku', ['PRAXISHERZ_BENUTZER' => 'chef', 'PRAXISHERZ_ROLLE' => 'admin'], "$dir/verbindungen", "$dir/schluessel");
wirft(fn() => Bestaetigung::schalten($k, 'geprueft', false, 'x'), 'nur Admins', 'nur ein Admin');
wirft(fn() => Bestaetigung::schalten($admin, 'alles', false, 'x'), 'nur bekannte', 'Unbekannte');
wirft(fn() => Bestaetigung::vonSelbstSchalten($k, true), 'von selbst: nur Admins', 'nur ein Admin');
check(!Bestaetigung::vonSelbst(), 'von selbst aufnehmen: ab Werk aus');
Bestaetigung::vonSelbstSchalten($admin, true);
check(Bestaetigung::vonSelbst(), 'eingeschaltet');
Bestaetigung::vonSelbstSchalten($admin, false);
check(!Bestaetigung::vonSelbst(), 'wieder aus');
Speicher::setzen('bestaetigungen', 'kaputt');
check(Bestaetigung::noetig('geprueft') && Bestaetigung::noetig('einverstanden'), 'Unlesbares heißt: wird verlangt');
[$bi, $e] = $neu($k, $p);
wirft(fn() => uebertragen($k, $fhir, $bi, $e, false, 'x'), 'an: Haken nötig', 'verglichen');
wirft(fn() => Aufnahmen::beginnen($k, $bi, $f1, false, 'x'), 'an: Einverständnis nötig', 'Ohne Einverständnis');
Bestaetigung::schalten($admin, 'einverstanden', false, 'Chef');
check(Bestaetigung::aus('einverstanden')['name'] === 'Chef' && Bestaetigung::noetig('geprueft'), 'jeder Haken für sich');
$nr = Aufnahmen::beginnen($k, $bi, $f1, false, 'x'); Aufnahmen::beenden($bi, $nr, 0);
check((int)Sitzungen::eins($k, $bi)['einverstanden'] === 0, 'nicht bestätigt wird auch nicht als bestätigt vermerkt');
Bestaetigung::schalten($admin, 'geprueft', false, 'Chef');
wirft(fn() => uebertragen($k, $fhir, $bi, $e - 1, false, 'x'), 'alter Stand geht auch ohne Haken nicht', 'inzwischen geändert', Konflikt::class);
uebertragen($k, $fhir, $bi, $e, false, 'x');
check(Sitzungen::eins($k, $bi)['stand'] === 'uebertragen', 'ohne Haken übertragen');
foreach (array_keys(Bestaetigung::ARTEN) as $x) Bestaetigung::schalten($admin, $x, true, 'Chef');
check(Bestaetigung::noetig('geprueft') && Bestaetigung::noetig('einverstanden'), 'wieder an');
Sitzungen::loeschen($k, $bi);

// ---- Patient zuordnen --------------------------------------------------------------------------------------------------------------
$hand = Zuordnung::pruefen(['nummer' => '0815', 'nachname' => ' Muster ', 'vorname' => 'Max', 'geburtsdatum' => '1980-02-03', 'pid' => 'untergeschoben', 'quelle' => 't2med']);
check($hand['nummer'] === '815' && $hand['nachname'] === 'Muster' && $hand['pid'] === '' && $hand['quelle'] === 'hand', 'nur geprüfte Angaben, nie eine Kennung von T2med aus dem Browser');
foreach ([null, 'x', [], ['nachname' => 'Muster'], ['nachname' => ['x'], 'geburtsdatum' => '1980-02-03'], ['nachname' => 'Muster', 'geburtsdatum' => '1980-02-30'], ['nachname' => 'Muster', 'geburtsdatum' => '1980-02-03', 'nummer' => 'A1']] as $x) wirft(fn() => Zuordnung::pruefen($x), 'unbrauchbare Angaben');
$k = $verbinden($nurGdt);
require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
$v = Praxisherz\Core\Verzeichnis::class;
$v::$ordner = "$dir/patienten"; $v::$nurLesen = false; $v::zuruecksetzen();
$v::speichern(0, ['nummer' => '4712', 'vorname' => 'Lena', 'nachname' => 'Muster-Beispiel', 'geburt' => '20.02.1992', 'geschlecht' => 'female'], 'patient', 'Test');
$v::zuruecksetzen(); $v::$nurLesen = true;
$x = Zuordnung::pruefen(['nummer' => '4712', 'nachname' => 'Muster-Beispiel', 'vorname' => 'Lena', 'geburtsdatum' => '1992-02-20']);
check($x['quelle'] === 'telefonbuch' && $x['geschlecht'] === 'female' && $x['name'] === 'Lena Muster-Beispiel', 'aus dem Verzeichnis');
wirft(fn() => Zuordnung::pruefen(['nummer' => '4712', 'nachname' => 'Muster', 'vorname' => 'Max', 'geburtsdatum' => '1980-02-03']), 'fremde Nummer', 'jemand anderes');
[$zi, $e] = $neu($k, $p);                       // aus T2med aufgerufen, gehört aber zu jemand anderem
Speicher::pdo()->prepare("UPDATE sitzungen SET kontext = 'alt', fehler = 'x' WHERE id = ?")->execute([$zi]);
$alt = Sitzungen::eins($k, $zi); $altMarke = Akte::marke($alt);
wirft(fn() => Sitzungen::zuordnen($k, $zi, $hand, Zuordnung::OHNE), 'zweites Fenster', 'inzwischen', Konflikt::class);
Sitzungen::zuordnen($k, $zi, $hand, Zuordnung::marke($alt));
$x = Sitzungen::eins($k, $zi);
check($x['patient']['nummer'] === '815' && (int)$x['probe'] === 0 && $x['kontext'] === '' && $x['fehler'] === '' && $x['entwurf'] === $alt['entwurf'], 'umgehängt: Text bleibt, Auftrag des bisherigen Patienten ist vergessen');
wirft(fn() => $altMarke->anmelden([Akte::TEIL]), 'Übertragung mit dem alten Patienten kann nichts mehr anmelden', '', RuntimeException::class);
wirft(fn() => Akte::uebertragen($k, $fhir, $zi, $e, true, Zuordnung::marke($alt), 'x'), 'Seite zeigt noch den alten Patienten', 'inzwischen geändert', Konflikt::class);
Sitzungen::zuordnen($k, $zi, $hand, 'egal');
check(Sitzungen::eins($k, $zi)['marke'] === $x['marke'], 'zweiter Klick ändert nichts');
Sitzungen::zuordnen($k, $zi, null, Zuordnung::marke($x));
check((int)Sitzungen::eins($k, $zi)['probe'] === 1 && Sitzungen::eins($k, $zi)['patient'] === [] && Akte::hindernis($k, Sitzungen::eins($k, $zi)) !== '', 'Patient entfernt');
Sitzungen::zuordnen($k, $zi, ['nummer' => ''] + $hand, Zuordnung::OHNE);
check(str_contains(Akte::hindernis($k, Sitzungen::eins($k, $zi)), 'Ohne Patientennummer'), 'ohne Nummer nie per GDT');
Sitzungen::zuordnen($k, $zi, $hand, Zuordnung::marke(Sitzungen::eins($k, $zi)));
uebertragen($k, $fhir, $zi, $e, true, 'x');
$j = json_decode((string)file_get_contents("$dir/gdt/" . 'gdt-' . preg_replace('/^gdt-|\.json$/', '', basename((string)array_reduce(glob("$dir/gdt/gdt-*.json"), fn($a, $b) => $a === null || str_contains((string)file_get_contents($b), '"815"') ? $b : $a))) . '.json'), true);
check($j['patient']['nummer'] === '815', 'geht an die Nummer des zugeordneten Patienten');
wirft(fn() => Sitzungen::zuordnen($k, $zi, null, Zuordnung::marke(Sitzungen::eins($k, $zi))), 'Übertragenes wird nicht mehr umgehängt', '', Throwable::class);
[$zu, $e] = $neu($k, $p);
$z = Sitzungen::eins($k, $zu);
Speicher::pdo()->prepare('UPDATE sitzungen SET marke = ? WHERE id = ?')->execute([json_encode(['t' => [Akte::TEIL => ['unklar', time() - 9999]]]), $zu]);
wirft(fn() => Sitzungen::zuordnen($k, $zu, $hand, Zuordnung::marke($z)), 'Ausgang ungeklärt: erst nachsehen', 'zuerst unten klären');
Sitzungen::loeschen($k, $zu); Sitzungen::loeschen($k, $zi);
Sitzungen::loeschen($k, $pid);

// ---- Patient beim Modulwechsel ------------------------------------------------------------------------------------------------------
PraxisherzUebergabe::$basis = "$dir/austausch";
mkdir("$dir/austausch/doku_sono", 0700, true);
$k = $verbinden($nurGdt);
$g = PraxisherzGdt::anlegen($k, Speicher::$data, $ein, time());
$code = Start::uebergeben($k, 'sono', $g['kontext']);
$d = PraxisherzUebergabe::lesen('doku', 'sono', $code);
check($d['art'] === 'gdt' && $d['patient']['nummer'] === '4711' && $d['token'] === '', 'Doku → Sono über GDT, ohne Zugang');
wirft(fn() => Start::uebergeben($k, 'kasse', $g['kontext']), 'Modul ohne gemeinsamen Ordner', 'gemeinsame Ordner');
wirft(fn() => Start::uebergeben($k, 'sono', '../x'), 'Kontext geprüft');
// Sono → Doku: der Aufruf kam per FHIR, Doku kann hier nur GDT
$vorher = (int)Speicher::pdo()->query('SELECT COUNT(*) FROM sitzungen')->fetchColumn();
$wer = ['nummer' => '4711', 'nachname' => 'Mustermann', 'vorname' => 'Max', 'name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'geschlecht' => 'male'];
$code = PraxisherzUebergabe::schreiben('sono', 'doku', 'ctx-sono', 'geheim', time() + 600, '', null, '', $wer);
$x = Start::ausUebergabe($k, 'sono', $code, $fhir);
check(PraxisherzGdt::istKontext($x['kontext']) && $x['nummer'] === '4711' && $x['bis'] <= time() + 600, 'Sono → Doku nur mit GDT, Frist bleibt');
check((int)Speicher::pdo()->query('SELECT COUNT(*) FROM sitzungen')->fetchColumn() === $vorher, 'Übernehmen legt kein Gespräch an');
check(!str_contains((string)json_encode(Start::fuersTab($x)), 'token') && !isset(Start::fuersTab($x)['pid']) && Start::fuersTab($x)['gdt'] === true, 'im Browser nur Anzeige und Kontext');
wirft(fn() => Start::ausUebergabe($k, 'sono', $code, $fhir), 'nur einmal', 'schon verwendet');
check(Zuordnung::passt($x, ['nummer' => '04711', 'geburtsdatum' => '1970-04-01']) && !Zuordnung::passt($x, ['nummer' => '4712', 'geburtsdatum' => '1970-04-01']) && !Zuordnung::passt($x, null), 'Aufruf gilt nur für den gezeigten Patienten');
// über FHIR: Zugang geht mit
$code = PraxisherzUebergabe::schreiben('sono', 'doku', 'ctx-sono', 'geheim', time() + 600);
$x = Start::ausUebergabe($kf, 'sono', $code, $f);
check($x['kontext'] === 'ctx-sono' && Start::token($kf, 'ctx-sono') === 'geheim' && $x['bis'] <= time() + 600, 'Sono → Doku über FHIR');
check(PraxisherzUebergabe::lesen('doku', 'sono', Start::uebergeben($kf, 'sono', 'ctx-sono'))['token'] === 'geheim', 'und weiter');

// ---- Löschfristen ------------------------------------------------------------------------------------------------------------------
$jetzt = time();
$da = static fn(string $id): bool => Sitzungen::eins($k, $id) !== null;
$leer = Sitzungen::anlegen($k, $p, '', 'x', $jetzt - 90000);
$alt = Sitzungen::anlegen($k, $p, '', 'x', $jetzt - 31 * 86400); Sitzungen::entwurfSpeichern($k, $alt, ['befund' => 'x'], 1, $jetzt - 31 * 86400);
$bald = Sitzungen::anlegen($k, $p, '', 'x', $jetzt - 28 * 86400); Sitzungen::entwurfSpeichern($k, $bald, ['befund' => 'x'], 1, $jetzt - 28 * 86400);
Speicher::pdo()->prepare('UPDATE sitzungen SET uebertragen = ? WHERE id = ?')->execute([$jetzt - 8 * 86400, $id]);
check(Sitzungen::zahlen()['bald'] === 2, 'Hinweis vor dem Löschen');
Sitzungen::aufraeumen($k);
check(!$da($leer) && !$da($alt) && !$da($id) && $da($bald) && $da($fi), 'Leeres nach 1, Übertragenes nach 7, Offenes nach 30 Tagen');
Sitzungen::loeschen($k, $bald);
check(!$da($bald), 'gelöscht');
foreach (Speicher::pdo()->query('SELECT id FROM sitzungen')->fetchAll(PDO::FETCH_COLUMN) as $x) Sitzungen::loeschen($k, $x);
Sitzungen::aufraeumen($k);
check(!is_file(Sitzungen::markePflege()) && (int)Speicher::pdo()->query('SELECT COUNT(*) FROM aufnahmen')->fetchColumn() === 0, 'ohne Gespräche ruht die Pflege');
echo "Doku: alle Tests bestanden\n";
