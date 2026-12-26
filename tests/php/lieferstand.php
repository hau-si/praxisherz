<?php
declare(strict_types=1);
// Stand der vier Lieferungen aus der T2med-Sicherung (T2medLieferstand): Reihenfolge der Zustände, ältere Agents, je Grund ein Schritt, Quelle-Marken.
namespace Praxisherz\Core;
require __DIR__ . '/lib.php';
date_default_timezone_set('Europe/Berlin');
$env = new \Env(); $jetzt = (int)strtotime('2026-12-26 09:00:00');
Bereiche::$wurzel = $env->dir . '/spool'; mkdir(Bereiche::$wurzel . '/auswertung', 0700, true);
$ls = static fn(int $j): T2medLieferstand => new T2medLieferstand($env->db, '/auswertung', $j);
$datei = static function (array $d): void { file_put_contents(Bereiche::ordner('auswertung') . '/' . T2medLieferstand::DATEI, json_encode(['format' => 1] + $d)); };
$pc = ['id' => 'a', 'name' => 'SERVER', 'online' => true]; $aus = ['online' => false] + $pc;
$c = ['an' => true, 'marke' => '0a0a0a0a', 'gestellt' => $jetzt - 60];
$b = ['stand' => 'gilt', 'fehler' => '', 'programm' => '', 'ordner' => '/a', 'werkzeug' => '/b', 'zeiten' => ['20:00'], 'seit' => $jetzt - 9000];
$art = static fn(string $l, array $c, ?array $pc, array|false|null $b, int $plus = 0): string => $ls($jetzt + $plus)->lage($l, $c, $pc, $b)['art'] ?? '';

$zeig = static fn(string $l, array $c, ?array $pc, array|false|null $b): string => $ls($jetzt)->block($l, $ls($jetzt)->lage($l, $c, $pc, $b) ?? []);

// ---- ohne Antwort
check($art('hinweise', ['an' => false] + $c, $pc, $b) === '' && $art('hinweise', $c, null, $b) === '', 'ausgeschaltet oder Rechner fehlt: kein Block');
check($art('hinweise', $c, $pc, $b) === 'wartet' && $art('hinweise', $c, $pc, null) === 'wartet' && $art('hinweise', $c, $pc, false) === 'wartet', 'wartet, auch bei älterem Agent');
check($art('hinweise', $c, $pc, $b, 539) === 'wartet' && $art('hinweise', $c, $pc, $b, 540) === 'stumm', 'nach zehn Minuten keine Antwort');
check($art('hinweise', $c, $aus, $b) === 'getrennt', 'nicht verbunden');
foreach (['zuordnung' => 'zustimmung', 'fehlt' => 'ordner', 'fehler' => 'ordner'] as $s => $soll) check($art('hinweise', $c, $pc, ['stand' => $s] + $b) === $soll, "Bericht $s");
check($art('hinweise', $c, $pc, ['stand' => 'wartet', 'ordner' => ''] + $b) === 'zustimmung' && $art('hinweise', $c, $pc, ['stand' => 'wartet'] + $b) === 'wartet', 'wartet auf Zustimmung nur, wenn bisher nichts gilt');
check($art('hinweise', $c, $pc, ['programm' => 'alt'] + $b) === 'programm' && $art('hinweise', $c, $pc, ['erlaubt' => ['summen']] + $b) === 'verboten' && $art('auswertung', $c, $pc, ['erlaubt' => ['summen']] + $b) === 'wartet', 'Leseprogramm, Erlaubnis');
$abend = ['gestellt' => $jetzt + 39000] + $c;      // 19:50 Uhr
check($art('hinweise', $abend, $pc, $b, 39000) === 'haelt' && str_contains($ls($jetzt + 39000)->lage('hinweise', $abend, $pc, $b)['text'], '20:45 Uhr') && $art('hinweise', $c, $pc, ['haelt' => true] + $b) === 'haelt', 'T2med sichert selbst');
check(T2medLieferstand::haelt(['00:10'], (int)strtotime('2026-12-25 23:55:00')) === (int)strtotime('2026-12-26 00:55:00') && T2medLieferstand::haelt(['20:00'], $jetzt) === 0, 'auch über Mitternacht');
$go = (string)file_get_contents(dirname(__DIR__, 2) . '/core/client/starter/sicherung.go');
check(preg_match('/sSperreVor\s+= (\d+) \* time.Minute/', $go, $m) && (int)$m[1] * 60 === T2medLieferstand::VOR && preg_match('/sSperreNach\s+= (\d+) \* time.Minute/', $go, $m) && (int)$m[1] * 60 === T2medLieferstand::NACH, 'Sperrzeit wie im Agent');

// ---- liest, gelesen, gescheitert
check($art('hinweise', $c, $pc, ['liest' => ['hinweise' => $jetzt - 30]] + $b) === 'liest' && $art('rechnungen', $c, $pc, ['liest' => ['hinweise' => $jetzt - 30]] + $b) === 'wartet', 'liest laut Agent');
$datei(['hinweise' => ['zuletzt' => null, 'fehler' => null, 'lauf' => ['zeit' => $jetzt - 20, 'marke' => '0a0a0a0a']]]);
check($art('hinweise', $c, $pc, $b) === 'liest' && $art('hinweise', $c, $pc, $b, 1300) === 'stumm', 'liest laut Modul, höchstens zwanzig Minuten');
$neu = ['erlaubt' => ['summen', 'verzeichnis', 'hinweise', 'rechnungen']] + $b;
check($art('hinweise', $c, $pc, $neu) === 'wartet' && $art('hinweise', $c, $pc, ['haelt' => true] + $neu) === 'haelt', 'der neue Agent sagt selbst, ob er liest: ein abgebrochener Lauf im Modul zählt nicht');
check($art('hinweise', ['zeit' => $jetzt - 5, 'gestellt' => $jetzt - 5] + $c, $pc, $b) === 'wartet' && $art('hinweise', ['zeit' => $jetzt - 9000, 'gestellt' => $jetzt - 5, 'marke' => 'ffffffff'] + $c, $pc, $b) === 'liest', 'aus und wieder an: der alte Lauf zählt nicht; zweimal „Jetzt lesen“: er liest noch');
check($art('hinweise', $c, $pc, ['zeiten' => ['08:50']] + $b) === 'haelt', 'solange T2med sichert, liest auch ein älterer Agent nicht');
$l = $ls($jetzt + 1300)->lage('hinweise', $c, $pc, $neu); $alt = $ls($jetzt + 1300)->lage('hinweise', $c, $pc, false);
check($l['art'] === 'stumm' && $l['sofort'] && $alt['art'] === 'stumm' && str_contains($alt['link'], '#agent-neu'), 'keine Antwort: nur ein älterer Agent soll aktualisiert werden');
$da = ['zeit' => $jetzt - 10, 'marke' => '0a0a0a0a', 'stand' => '2026-12-25T19:00:00Z', 'zahl' => 1234];
$datei(['hinweise' => ['zuletzt' => $da, 'fehler' => null, 'lauf' => null]]); $l = $ls($jetzt)->lage('hinweise', $c, $pc, $b);
check($l['art'] === 'gelesen' && str_contains($l['text'], '1.234 Patienten') && str_contains($l['text'], 'Datensicherung vom 25.12.2026') && !$l['laeuft'] && $l['schritt'] === '', 'gelesen mit Zahl: ' . $l['text']);
check($art('hinweise', ['marke' => 'ffffffff', 'gestellt' => $jetzt] + $c, $pc, $b) === 'wartet', 'neue Bitte: wartet wieder, der alte Stand zählt nicht als Antwort');
check($art('hinweise', ['marke' => 'ffffffff', 'gestellt' => $jetzt - 10] + $c, $pc, $b) === 'wartet', 'Antwort auf die vorige Bitte: kommt sie später an, zählt sie trotzdem nicht');
$datei(['hinweise' => ['zuletzt' => ['marke' => ''] + $da, 'fehler' => null, 'lauf' => null]]); check($art('hinweise', ['marke' => 'ffffffff', 'gestellt' => $jetzt - 10] + $c, $pc, $b) === 'gelesen', 'Antwort ohne Marke: dann zählt die Uhrzeit');
$fehler = static function (string $grund, int $zeit = 0) use ($datei, $jetzt): void { $datei(['hinweise' => ['zuletzt' => null, 'fehler' => ['zeit' => $jetzt + $zeit, 'marke' => '0a0a0a0a', 'grund' => $grund], 'lauf' => null]]); };
$fehler('werkzeug');
check($art('hinweise', $c, $pc, $b) === 'verboten' && $art('hinweise', $c, $pc, ['stand' => 'zuordnung'] + $b) === 'zustimmung' && $art('hinweise', $c, $pc, ['programm' => 'fehlt'] + $b) === 'programm' && $art('hinweise', $c, $pc, false) === 'werkzeug', 'älterer Agent: „werkzeug“ wird genauer');
$l = $ls($jetzt)->lage('hinweise', $c, $pc, ['seit' => $jetzt + 5] + $b); check($l['art'] === 'erneut' && $l['sofort'], 'inzwischen zugestimmt: jetzt lesen');
$fehler('verboten'); check($art('hinweise', $c, $pc, ['erlaubt' => ['summen']] + $b) === 'verboten' && str_contains($ls($jetzt)->lage('hinweise', $c, $pc, ['erlaubt' => ['summen']] + $b)['text'], '„Hinweise je Patient“'), 'neuer Agent: „verboten“');
foreach (['keine', 'alt', 'beschaedigt', 'aufbau', 'werte', 'grenze', 'format', 'regeln', 'wenig', 'unbekanntes'] as $g) {
    $fehler($g); $h = $zeig('hinweise', $c, $pc, $b);
    check(substr_count($h, 'Nächster Schritt') === 1 && substr_count($h, '<a ') <= 1 && str_contains($h, 'nicht geklappt') && str_contains($h, 'Letzter Versuch: heute, 09:00 Uhr') && !str_contains($h, 'modul:') && !str_contains($h, '{was}'), "Grund $g: $h");
}
// Unbekannte Angaben: Ist der Agent älter, zuerst ihn aktualisieren
$fehler('werte'); $wer = static fn(string $ist): array => (new T2medLieferstand($env->db, '/auswertung', $jetzt, '2.33.0'))->lage('hinweise', $c, ['version' => $ist] + $pc, $b);
check(str_ends_with($wer('2.32.0')['link'], '#agent-neu') && str_contains($wer('2.32.0')['text'], 'älter als Praxisherz') && str_ends_with($wer('2.33.0')['link'], '#zuordnung'), 'unbekannte Angaben: ' . json_encode($wer('2.32.0')));
// Ohne Admin-Rechte führt kein Weg in die Einrichtung
$fehler('aufbau'); check(!str_contains($h = $ls($jetzt)->block('hinweise', $ls($jetzt)->lage('hinweise', $c, $pc, $b), false), '<a ') && str_contains($h, '(Admin)'), 'nur Text: ' . $h);
// Der Agent ist an einer anderen Lieferung: diese bleibt in der Reihe, auch nach zehn Minuten
$datei([]); $l = $ls($jetzt + 900)->lage('hinweise', $c, $pc, ['liest' => ['summen' => $jetzt + 500]] + $neu); check($l['art'] === 'wartet' && $l['gesperrt'] && str_contains($l['text'], '„Zahlen für die Auswertung“'), 'in der Reihe: ' . json_encode($l));
// Ein scheiterndes nächtliches Lesen verdeckt den bisherigen Stand nicht
$datei(['hinweise' => ['zuletzt' => ['zeit' => $jetzt - 90000] + $da, 'fehler' => ['zeit' => $jetzt - 100, 'marke' => '0a0a0a0a', 'grund' => 'beschaedigt'], 'lauf' => null]]);
check(str_contains($ls($jetzt)->lage('hinweise', $c, $pc, $b)['text'], 'Bisheriger Stand: gestern, 08:00 Uhr, 1.234 Patienten'), 'bisheriger Stand');
// Unbrauchbare Datei des Moduls: wie keine; nichts daraus steht ungeprüft auf der Seite
file_put_contents(Bereiche::ordner('auswertung') . '/' . T2medLieferstand::DATEI, '{"format":1,"hinweise":{"zuletzt":{"zeit":"x"},"fehler":{"zeit":' . $jetzt . ',"grund":"<b>","marke":"0a0a0a0a"},"lauf":[]}}');
check(!str_contains($h = $zeig('hinweise', $c, $pc, $b), '<b>') && str_contains($h, 'Agent am T2med-Server aktualisieren'), 'geprüft');

// ---- Patientenverzeichnis: Stand aus der Basis
$env->db->store(VerzeichnisAbgleich::KEY . 'lauf', (string)json_encode(['phase' => 'offen', 'zeit' => $jetzt - 5, 'marke' => '0a0a0a0a', 'stand' => '2026-12-25T19:00:00Z', 'stopp' => ['erstes']]));
check($art('verzeichnis', $c, $pc, $b) === 'pruefen', 'wartet auf die Entscheidung');
$env->db->store(VerzeichnisAbgleich::KEY . 'lauf', 'null'); $env->db->store(VerzeichnisAbgleich::KEY . 'letzte', (string)json_encode(['zeit' => $jetzt - 5, 'marke' => '0a0a0a0a', 'stand' => '2026-12-25T19:00:00Z', 'zahlen' => ['zeilen' => 4321]]));
check(str_contains($ls($jetzt)->lage('verzeichnis', $c, $pc, $b)['text'], '4.321 Patienten'), 'übernommen');
$env->db->store(VerzeichnisAbgleich::KEY . 'fehler', (string)json_encode(['grund' => 'wahl', 'zeit' => $jetzt, 'marke' => 'bbbbbbbb'])); check($art('verzeichnis', ['marke' => 'cccccccc', 'gestellt' => $jetzt] + $c, $pc, $b) === 'wartet', 'geänderte Auswahl ist kein Fehler, er liest noch einmal');

// ---- Marken „Quelle“: genau fünf, Hilfe in zwei Sätzen je Teil, unbekannte ergeben nichts
check(array_keys(Symbole::QUELLEN) === ['sicherung', 'fhir', 'gdt', 'datei', 'hand'] && Symbole::quelle('x') === '' && Symbole::quellen([]) === '', 'fünf Quellen');
foreach (Symbole::QUELLEN as $q => [$s, $t]) check(Symbole::gibt($s) && str_contains(Symbole::quelle($q), $t) && str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/docs/MODUL-GESTALTUNG.md'), '„' . $t . '“'), "Quelle $q");
$z = V_quelle(); check(str_contains($z, 'data-hilfe=') && str_contains($z, 'per FHIR') && str_contains($z, 'per GDT') && str_contains($z, 'Weg in die Akte:'), 'Zeile');
function V_quelle(): string { return View::quellen(['fhir', 'gdt'], 'Weg in die Akte'); }
Bereiche::$wurzel = null;
echo "lieferstand.php: alles in Ordnung\n";
