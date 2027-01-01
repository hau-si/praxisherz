<?php
declare(strict_types=1);
// Löschfristen: je Löschstelle dieselben Fälle (tests/fristen_faelle.php), dazu Übersicht mit Platzbedarf. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzAuswertung\{Auskunft, Bogenangaben, Einlesen, Einst, Patienten, Quartal, Speicher};

$dir = einrichten(); file_put_contents("$dir/schluessel/auswertung.key", str_repeat('ab', 32)); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/leer");
fristen_attrappe(); putenv('PRAXISHERZ_FRISTEN_DATEI=' . ($datei = fristen_attrappe()));      // die Fälle schreiben in die Datei der Attrappe
$k = $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); $f = $k->fristen(); $jetzt = Quartal::jetzt();
// ---- Quartale: ganze Quartale, früher im Modul eingestellt („aufheben“)
$q = static fn(int $z): string => Quartal::vom(date('Y-m-d', $z));
$alt = static function (?int $w): void { if ($w === null) Einst::weg('aufheben'); else Einst::setzen('aufheben', $w); };
foreach (['sicherung' => static fn(int $z) => Speicher::tun("INSERT INTO sicherung(quartal, daten) VALUES(?, '{}')", [$q($z)]), 'pruefstatistik' => static fn(int $z) => Speicher::tun("INSERT INTO pruefstatistik VALUES(?, 'ziffern', 1, 'x', '{}')", [$q($z)]),
    'bescheide' => static fn(int $z) => Speicher::tun("INSERT INTO bescheide VALUES(?, 'honorar', '', '', '', 1, 'x', '{}')", [$q($z)]), 'nachmelden' => static fn(int $z) => Speicher::tun("INSERT INTO nachmelden VALUES(?, 'k', 'hzv', 'kv', 'offen', '', 'x', 1, 'y')", [$q($z)])] as $t => $neu)
    fristen_faelle($f, 'auswertung', 'quartale', $jetzt, ['neu' => $neu, 'zahl' => static fn(): int => Speicher::zahl("SELECT COUNT(*) FROM $t"), 'leeren' => static fn() => Speicher::tun("DELETE FROM $t"), 'loeschen' => static fn() => Einlesen::aufraeumen(), 'alt' => $alt], 95 * 86400, 5);
check(Einst::fristBisher() === null, 'nie gewählt'); Einst::setzen('aufheben', 0); check(Einst::fristBisher() === 0, 'nie löschen gewählt');
Speicher::tun("INSERT INTO sicherung(quartal, daten) VALUES('2010-1', '{}')"); Einlesen::aufraeumen(); check(Speicher::zahl('SELECT COUNT(*) FROM sicherung') === 1, 'gewähltes „nie“ gilt weiter'); Einst::weg('aufheben');
// ---- Angaben der Patienten: nach der letzten Angabe
$nr = 70000; $alle = static fn(): array => is_string($w = Einst::lesen('bogen.angaben')) ? (array)json_decode($k->entschluesseln($w, 'auswertung-bogen'), true) : [];
$angabe = static function (int $z) use ($k, $alle, &$nr): void {
    $l = $alle(); $l[(string)++$nr] = ['geb' => '', 'boegen' => [str_repeat('a', 16) => ['tag' => date('Y-m-d', $z), 'checkup' => '2015']], 'hand' => []];
    Einst::setzen('bogen.angaben', $k->verschluesseln((string)json_encode($l, JSON_FORCE_OBJECT), 'auswertung-bogen'));
};
fristen_faelle($f, 'auswertung', 'bogenangaben', $jetzt, ['neu' => $angabe, 'zahl' => static fn(): int => count($alle()), 'leeren' => static fn() => Einst::weg('bogen.angaben'), 'loeschen' => static fn() => Bogenangaben::pflege($k)]);
// ---- Übersicht
check($f->regel('hinweise')['vorgabe'] === Patienten::TAGE, 'feste Frist der Hinweise wie im Code');
$angabe($jetzt); $zeilen = static fn(): array => array_column(array_filter(Auskunft::sammeln()['fristen'], static fn(array $z): bool => isset($z['kennung'])), null, 'kennung');
check($zeilen()['auswertung.quartale']['zahlen'] === null, 'ohne Auftrag wird nichts gezählt'); putenv('PRAXISHERZ_ZAHLEN=1'); $z = $zeilen();
check(array_keys($z) === ['auswertung.quartale', 'auswertung.bogenangaben', 'auswertung.hinweise'] && $z['auswertung.hinweise']['nach'] === '30 Tagen ohne neue Lieferung' && $z['auswertung.quartale']['nach'] === '', 'alle Fristen');
foreach (['quartale', 'bogenangaben'] as $n) check(($z["auswertung.$n"]['zahlen']['anzahl'] ?? 0) === 1 && $z["auswertung.$n"]['zahlen']['bytes'] > 0, "$n: " . json_encode($z["auswertung.$n"]['zahlen']));
echo "Auswertung, Löschfristen: ok\n";
