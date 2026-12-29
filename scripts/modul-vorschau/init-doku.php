<?php
// Doku: erfundene Gespräche in mehreren Zuständen; KI, GDT-Ordner und Arbeitsplatz sind nachgestellt. Eingebunden von init.php ($ziel).
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__, 2) . '/modules/doku/src/bootstrap.php';
use PraxisherzDoku\{Anweisung, Aufgaben, Entwurf, Ki as DokuKi, Sitzungen, Speicher as DokuSpeicher};
foreach (['doku', 'doku-gdt', 'doku-ki', 'doku-ram/doku'] as $o) if (!is_dir("$ziel/$o")) mkdir("$ziel/$o", 0755, true);
if (!is_file("$ziel/schluessel/doku.key")) file_put_contents("$ziel/schluessel/doku.key", bin2hex(random_bytes(32)));
if (!is_file("$ziel/verbindungen/doku.json")) file_put_contents("$ziel/verbindungen/doku.json", json_encode(['ki' => ['ausgang' => "$ziel/doku-ki", 'anbieter' => [
    ['id' => 'aaaaaaaa', 'name' => 'KI im Haus', 'art' => 'eigen', 'extern' => false, 'modell' => 'text-modell', 'modell_ton' => 'ton-modell', 'bereit' => true],
    ['id' => 'bbbbbbbb', 'name' => 'KI im Rechenzentrum', 'art' => 'stackit', 'extern' => true, 'modell' => 'text-modell', 'modell_ton' => 'ton-modell', 'bereit' => true]]],
    't2med_zugang' => ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => false, 'ordner' => "$ziel/doku-gdt"]]));
DokuSpeicher::$data = "$ziel/doku";
if (is_file("$ziel/doku/doku.db")) return;
$dk = new PraxisherzModul('doku', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Dr.%20med.%20Erika%20Beispiel'], "$ziel/verbindungen", "$ziel/schluessel");
DokuKi::speichern($dk, ['ton_anbieter' => 'aaaaaaaa', 'text_anbieter' => 'aaaaaaaa', 'sprecher' => '1']);
Anweisung::speichern(Anweisung::VORGABE, true, 'Dr. med. Erika Beispiel');
$dokuPatient = static fn(string $nr, string $vor, string $nach, string $geb): array => ['pid' => '', 'nummer' => $nr, 'name' => "$vor $nach", 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb, 'geschlecht' => ''];
$dokuNeu = static function (array $p, int $vor, string $gespraech, array $felder) use ($dk): string {
    $t = time() - $vor;
    $id = Sitzungen::anlegen($dk, $p, 'gdt-' . bin2hex(random_bytes(16)), 'Dr. med. Erika Beispiel', $t);
    if ($gespraech !== '') Sitzungen::gespraechSpeichern($dk, $id, $gespraech, 1, $t);
    if ($felder) Sitzungen::entwurfSpeichern($dk, $id, $felder + Entwurf::leer(), 1, $t);
    return $id;
};
$dokuText = "--- Aufnahme 1, 09:12 Uhr ---\n[Sprecher 1] Guten Tag, was führt Sie heute zu mir?\n[Sprecher 2] Ich habe seit vier Tagen Husten und Halsschmerzen, gestern auch Fieber, achtunddreißig fünf.\n[Sprecher 1] Bekommen Sie gut Luft? Haben Sie Allergien?\n"
    . "[Sprecher 2] Luft bekomme ich gut. Allergien habe ich keine.\n[Sprecher 1] Der Rachen ist gerötet, die Lunge ist frei. Nehmen Sie bei Bedarf Ibuprofen 400, höchstens dreimal am Tag, und trinken Sie viel.\n[Sprecher 1] Wenn es bis Freitag nicht besser ist, kommen Sie bitte noch einmal.";
$dokuMax = $dokuNeu($dokuPatient('4711', 'Max', 'Mustermann', '1970-04-01'), 600, $dokuText, ['anamnese' => "Husten und Halsschmerzen seit 4 Tagen, gestern Fieber 38,5 °C. Keine Atemnot.\nKeine Allergien bekannt.", 'befund' => 'Rachen gerötet, Lunge frei.',
    'therapie' => 'Ibuprofen 600 mg bei Bedarf, höchstens dreimal am Tag. Viel trinken.', 'prozedere' => 'Wiedervorstellung, wenn bis Freitag keine Besserung.']);
DokuSpeicher::pdo()->prepare("UPDATE sitzungen SET id = '00000000000000000000000000004711' WHERE id = ?")->execute([$dokuMax]);      // feste Adresse für die Tests
$dokuNeu($dokuPatient('1208', 'Erika', 'Musterfrau', '1958-08-12'), 60, '', []);
$dokuTom = $dokuNeu($dokuPatient('1310', 'Tom', 'Beispiel', '1985-11-02'), 27 * 86400, "[Sprecher 1] Beispieltext ohne Entwurf.", ['anamnese' => 'Knieschmerzen rechts nach dem Joggen.']);
// Aufgaben am Empfang und Vorschläge der KI (hier eingeschaltet, ab Werk aus)
Aufgaben::einstellen(Aufgaben::VORGABE, true, Aufgaben::pruefwert());
$dokuMarke = static fn(string $id): string => PraxisherzDoku\Zuordnung::marke(Sitzungen::eins($dk, $id));
Aufgaben::geben($dk, $dokuTom, 'aaaaaaaaaaaaaaaa', ['Überweisung Orthopädie, Knie rechts', 'Termin zur Kontrolle in 2 Wochen'], $dokuMarke($dokuTom), 'Dr. med. Erika Beispiel', time() - 1800);
DokuSpeicher::pdo()->prepare('UPDATE sitzungen SET vorschlaege = ?, a_quelle = ? WHERE id = ?')->execute([$dk->verschluesseln((string)json_encode(['Bescheinigung für den Arbeitgeber', 'Termin am Freitag, falls keine Besserung']), 'vorschlaege'),
    Sitzungen::quelle($dokuText), '00000000000000000000000000004711']);
$dokuFertig = $dokuNeu($dokuPatient('1420', 'Lena', 'Muster', '1992-02-20'), 5400, "[Sprecher 1] Beispieltext.", ['anamnese' => 'Kontrolle nach Infekt, beschwerdefrei.', 'befund' => 'Lunge frei.']);
DokuSpeicher::pdo()->prepare("UPDATE sitzungen SET stand = 'uebertragen', uebertragen = ?, uebertragen_von = 'Dr. med. Erika Beispiel', akte_weg = 'An den PC „Zimmer 1“ übergeben.', gdt_stand = 'ok' WHERE id = ?")->execute([time() - 5000, $dokuFertig]);
