<?php
declare(strict_types=1);
// Lesen der Statistikdateien: Art, Zahlen, Ablehnen, was nicht übernommen wird.
require __DIR__ . '/hilfe.php';
use PraxisherzAuswertung\{CsvQuelle, Statistik, Zahl};

$lesen = static fn(string $t): Statistik => (new CsvQuelle($t))->statistik();
// ---- Zahlen exakt
check(Zahl::lesen('6490,469376') === 6490469376000 && Zahl::lesen('0') === 0 && Zahl::lesen('-1,5') === -1500000000 && Zahl::lesen('0,123456789') === 123456789 && Zahl::lesen('0,1234567895') === 123456790, 'Beträge in Milliardstel');
foreach (['1.234,50', '12.5', 'abc', '', '1,', ',5', '1e3', '999999999', '1 000'] as $t) check(Zahl::lesen($t) === null, "kein Betrag: $t");
check(Zahl::anzahl('398') === 398 && Zahl::anzahl('398,0') === 398 && Zahl::anzahl('3,5') === null && Zahl::anzahl('-1') === null, 'Anzahl');
check(glatt(Zahl::euro(6490469376000)) === '6.490,47 €' && glatt(Zahl::euro(5000000)) === '0,01 €' && glatt(Zahl::euro(4999999)) === '0,00 €' && glatt(Zahl::euro(-1500000000)) === '−1,50 €' && glatt(Zahl::euro(-1)) === '0,00 €' && glatt(Zahl::euro(1999500000000, false)) === '2.000 €', 'gerundet erst in der Anzeige');
check(glatt(Zahl::prozent(-0.2227)) === '−22 %' && glatt(Zahl::prozent(0.031)) === '+3 %' && glatt(Zahl::prozent(0.001)) === '0 %' && glatt(Zahl::prozent(12.5)) === '+1.250 %', 'Prozent');

// ---- Drei Arten an der Kopfzeile
foreach (['ebm' => 36, 'hzv' => 19, 'goae' => 13] as $a => $n) {
    $s = $lesen((string)file_get_contents(__DIR__ . "/beispiele/$a.csv"));
    check($s->bereich === $a && $s->gelesen === $n - ($a === 'ebm' ? 1 : 0), "$a: {$s->bereich} {$s->gelesen}");
    check((string)file_get_contents(__DIR__ . "/beispiele/$a.csv") === aw_beispiel($a), "Beispieldatei $a ist aktuell (php modules/auswertung/tests/beispiel.php)");
}
$s = $lesen(aw_beispiel('ebm'));
$soll = 0; foreach (AW_EBM as $z) $soll += $z[2] * $z[4];
check($s->summe() === $soll, 'Summe exakt');
$g = $s->zeilen["\t03230\t"];
check($g['anzahl'] === 398 && $s->anteile['arzt']['EB']["\t03230\t"] === 241 && $s->anteile['arzt']['MM']["\t03230\t"] === 157 && isset($s->anteile['benutzer']['cm']), 'Anteile je Arzt und Benutzer');
check(!preg_match('/99999990[012](?!\d)/', json_encode([$s->anteile, $s->uebergangen, array_column($s->zeilen, 'text')])), 'LANR und BSNR nirgends');
check(!isset($s->anteile['benutzer']['Gelöschter Benutzer']), 'ohne Einträge: nicht dabei');
// GOÄ: gleicher Schlüssel mit anderem Faktor zusammengezählt, Text ohne Leerzeichen am Ende, freie Kürzel
$p = $lesen(aw_beispiel('goae'));
check($p->zeilen["\t7\tGOÄ"]['anzahl'] === 50 && $p->zeilen["\t3\tGOÄ"]['text'] === 'Eingehende, das gewöhnliche Maß übersteigende Beratung' && isset($p->zeilen["\tAmp VitC\tIGEL"]) && count($p->zeilen) === 12, 'GOÄ');
check(!str_contains(json_encode([$p->zeilen, $p->anteile, $p->uebergangen], JSON_UNESCAPED_UNICODE), 'Beispielkasse'), 'Privatabrechnungsgruppe nicht übernommen');

// ---- Schreibweisen: Anführungszeichen, ohne BOM, Windows-1252, LF, „;“ am Ende, andere Spaltenfolge
$t = $lesen("Leistungstext;Ziffer;Summe (€);Anzahl;\n\"Ein \"\"Text\"\"; mit Semikolon\";03230;\"1,50\";3;\n\n");
check($t->zeilen["\t03230\t"] === ['vertrag' => '', 'ziffer' => '03230', 'abr' => '', 'text' => 'Ein "Text"; mit Semikolon', 'anzahl' => 3, 'summe' => 1500000000, 'punkte' => 0], 'Anführungszeichen');
$w = $lesen(mb_convert_encoding("Ziffer;Leistungstext;Anzahl;Summe (€)\n1;Gespräch;2;3\n", 'Windows-1252', 'UTF-8'));
check($w->zeilen["\t1\t"]['text'] === 'Gespräch', 'Windows-1252');
check($lesen("Ziffer;Leistungstext;Anzahl;Summe (€);Neue Spalte\n1;x;2;3;geheim\n")->uebergangen === ['Neue Spalte'], 'unbekannte Spalte wird genannt, nicht gelesen');
check($lesen("Ziffer;Leistungstext;Anzahl;Summe (€)\n1;x;2;3\n;Summe;2;3\n")->summe() === 3 * Zahl::EURO, 'Summenzeile zählt nicht doppelt');
$k = $lesen("Ziffer;Leistungstext;Anzahl;Summe (€);Arztrolle: EB(999999901);Arztrolle: EB(999999902);Arztrolle: 999999903\n1;x;3;3;1;1;1\n");
check($k->anteile['arzt'] === ['EB' => ["\t1\t" => 2], 'ohne Kürzel' => ["\t1\t" => 1]], 'gleiche Kürzel zusammen, nackte Nummer nie gezeigt');

// ---- Gleiche Zahlen ⇒ gleicher Prüfwert, auch in anderer Reihenfolge
$z = explode("\r\n", trim(aw_beispiel('ebm'))); $kopf = array_shift($z);
check($lesen($kopf . "\r\n" . implode("\r\n", array_reverse($z)))->pruefwert() === $s->pruefwert() && $lesen(aw_beispiel('ebm', true))->pruefwert() !== $s->pruefwert(), 'Prüfwert');

// ---- Alles oder nichts; Meldungen ohne Inhalt der Datei
foreach (['Name', 'Nachname', 'Patient', 'Pat.-Nr.', 'Geburtsdatum', 'geb. am', 'Versichertennummer', 'Versicherten-Nr.', 'KVNR', 'Straße', 'PLZ', 'Telefon', 'Diagnosen', 'VersichertenStatusX', 'E-Mail', 'PatNr', 'Versicherter', 'VNR', 'Fallnummer', 'Fall-ID', 'Geschlecht', 'Alter', 'Behandlungsdatum'] as $sp) {
    $m = scheitert(fn() => $lesen("Ziffer;Leistungstext;Anzahl;Summe (€);$sp\n1;x;2;3;Mustermann\n"), "Spalte $sp");
    check(str_contains($m, 'Angaben zu Patienten') && !str_contains($m, 'Mustermann'), "$sp: $m");
}
foreach (["Ziffer;Leistungstext;Anzahl;Summe (€)\n1;x;2;3\n2;geheim;zwei;3\n" => 'In Zeile 3 ist die Anzahl keine Zahl.', "Ziffer;Leistungstext;Anzahl;Summe (€)\n1;geheim;2;1.234,50\n" => 'In Zeile 2 ist die Summe kein Betrag wie „1234,56“ (ohne Tausenderpunkt).',
    "Ziffer;Leistungstext;Anzahl;Summe (€)\n1;geheim\n" => 'Zeile 2 ist nicht lesbar: Die Felder passen nicht zur Kopfzeile. Bitte die Datei in T2med neu ausgeben.', "Ziffer;Leistungstext;Anzahl;Summe (€)\n;geheim;1;1\n" => 'In Zeile 2 fehlt eine gültige Ziffer.', "Vertrag;Ziffer;Leistungstext;Anzahl;Summe\n;1;geheim;1;1\n" => 'In Zeile 2 fehlt der Vertrag.', '' => 'Die Datei ist leer.'] as $csv => $soll) check(scheitert(fn() => $lesen((string)$csv), $soll) === $soll, $soll);
foreach (["a,b,c\n1,2,3\n", "%PDF-1.7\n", "PK\x03\x04\0\0", "Ziffer;Anzahl\n1;2\n"] as $csv) check(str_contains(scheitert(fn() => $lesen($csv), 'fremd'), 'keine Statistik aus T2med'), 'unbekannte Datei');
check(str_contains(scheitert(fn() => $lesen("Ziffer;Leistungstext;Anzahl;Summe (€)\n"), 'nur Kopf'), 'keine Ziffern') && str_contains(scheitert(fn() => $lesen(str_repeat('x', 2000001)), 'groß'), 'zu groß'), 'leer, zu groß');
check(str_contains(scheitert(fn() => $lesen("Ziffer;Ziffer;Leistungstext;Anzahl;Summe (€)\n1;2;x;1;1\n"), 'doppelt'), 'zweimal'), 'doppelte Spalte');
// Nie Zahlen aus der falschen Spalte: Semikolon im Text ohne Anführungszeichen, ein offenes Anführungszeichen verschluckt die nächste Zeile
$h = "Ziffer;Leistungstext;Anzahl;Summe (€)\n";
foreach (["1;Text;5;7;12\n", "1;\"a;1;1,00\n2;\"b;2;2,00\n", "1;\"a;1;1,00\n2;b;2;2,00\n"] as $csv) check(str_contains(scheitert(fn() => $lesen($h . $csv), 'verrutscht'), 'passen nicht zur Kopfzeile'), $csv);
check($lesen($h . "1;x;5;7;;\n")->summe() === 7 * Zahl::EURO && $lesen($h . "1;\"zwei\nZeilen\";5;7\n")->zeilen["\t1\t"]['text'] === 'zwei Zeilen', 'leere Felder am Ende und ein Umbruch im Text gehen');
check($lesen($h . "1;x;2;3\nSumme;;2;3\nInsgesamt;;2;3\n")->summe() === 3 * Zahl::EURO, 'Summenzeile in der Spalte Ziffer');
// Zu große Zahlen und Riesenzeilen: klare Meldung statt Abbruch
check(str_contains(scheitert(fn() => $lesen($h . str_repeat("1;x;1;99999999,99\n", 300)), 'zu viel Geld'), 'zu hoch'), 'Beträge zu hoch');
check(str_contains(scheitert(fn() => $lesen(str_repeat(';', 1990000)), 'Riesenzeile'), 'keine Statistik'), 'Riesenzeile');
echo "Auswertung, Lesen: ok\n";
