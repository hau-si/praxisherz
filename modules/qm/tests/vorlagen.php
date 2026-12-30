<?php
declare(strict_types=1);
// Modul qm: T2med-Vorlagen: Platzhalterliste, Prüfer, ODT schreiben und lesen, Vorlagen aus Bausteinen. Ob T2med die Dateien annimmt, prüft nur ein echtes T2med. Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzQm\{Kuehl, Odt, Platzhalter, Speicher, Vorlagen};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-vorlagen-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir . '/daten';
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
$funde = static fn(string $t, ?array $tab = null): array => Platzhalter::pruefen($t, $tab)['funde'];
$eins = static function (string $t, string $teil, string $statt = '', ?array $tab = null, string $stufe = 'err') use ($funde): void {
    $f = $funde($t, $tab);
    check(count($f) === 1 && $f[0]['stufe'] === $stufe && str_contains($f[0]['text'], $teil) && $f[0]['statt'] === $statt, $t . ': ' . json_encode($f, JSON_UNESCAPED_UNICODE));
};

// ---- Liste -------------------------------------------------------------------------------------------------------------------------
$alle = Platzhalter::alle();
$tabellen = [];
foreach ($alle as $a) {
    check($a['text'] !== '', $a['code'] . ' hat eine Erklärung');
    check(!array_diff_key($a['parameter'], Platzhalter::PARAMETER), $a['code'] . ': jede Angabe ist erklärt');
    if ($a['tabelle'] !== '') { check(!isset($tabellen[$a['tabelle']]), $a['tabelle'] . ': Name nur einmal'); $tabellen[$a['tabelle']] = $a['spalten']; }
}
$e = Platzhalter::pruefen(implode("\n", array_column($alle, 'code')), $tabellen);
check($e['zahl'] === count($alle) && $e['funde'] === [], 'die eigene Liste besteht die Prüfung');

// ---- Prüfer -------------------------------------------------------------------------------------------------------------------------
foreach (['Der Patient.kam zu Fuß, Arzt.name fehlt.', 'Kosten: 5 $', '${Patient.vorname:_}', '${Patient.plzOrt():_}', '${ Diagnosen.alleAkuten( max = 5 , sortierung=Absteigend ):Akutdiagnosen }', '${Bilder.alleEintraege(filter=BEFUND_BILD;BEFUND_FAX,format=a5)}'] as $t) check($funde($t) === [], "$t ist in Ordnung");
$eins('Hallo ${Patient.vorname', 'schließende Klammer');
$eins('$Rechnungsempfaenger.herrFrau()}', 'öffnende Klammer', '${Rechnungsempfaenger.herrFrau()}');
$eins('{Patient.vorname}', 'fehlt das $', '${Patient.vorname}');
$eins('Patient.vorname}', 'Am Anfang', '${Patient.vorname}');
$eins('${Patient.vornahme}', 'wohl „vorname“', '${Patient.vorname}');
$eins('${Pazient.vorname}', 'wohl „Patient“', '${Patient.vorname}');
$eins('${Patient.plzOrt}', 'fehlen die Klammern', '${Patient.plzOrt()}');
$eins('${Patient.vorname()}', 'ohne Klammern', '${Patient.vorname}');
$eins('${Patient.xyzabc}', 'nicht in der Liste', '', null, 'warn');
$eins('${Neuheit.wert}', 'nicht in der Liste', '', null, 'warn');
$eins('${Patient.geburtsdatum(format=TT.TT)}', 'passt „TT.TT“ nicht');
$eins('${Blutdruck.puls(einheit=vielleicht)}', 'JA, NEIN');
$eins('${Blutdruck.puls(max=3)}', 'gibt es hier nicht');
$eins('${Diagnosen.alleAkuten()}', 'Name der Tabelle', '${Diagnosen.alleAkuten():Akutdiagnosen}');
$eins('${Diagnosen.alleAkuten():Akutdiagnose}', 'keine Tabelle', '${Diagnosen.alleAkuten():Akutdiagnosen}', ['Akutdiagnosen' => 2]);
$eins('${Diagnosen.alleAkuten():T}', '3 Spalten, erwartet sind 2', '', ['T' => 3], 'warn');
check($funde('${Diagnosen.alleAkuten(ausrichtung=transponiert):T}', ['T' => 3]) === [] && $funde('${Diagnosen.alleAkuten():T}') === [], 'Spalten nur prüfen, wenn sie bekannt sind');
$eins('${Diagnosen.alleAkuten():T} ${Allergien.alleAllergien():T}', 'dieselbe Tabelle', '', ['T' => 2], 'warn');
foreach (['TT.MM.JJJJ', 'T. MMMM JJJJ', 'JJJJ-MM-TT', 'MM/JJ'] as $f) check(Platzhalter::datumsformat($f), $f);
foreach (['', 'TT.TT', 'YYYY', 'TTT', 'dd.mm.yyyy'] as $f) check(!Platzhalter::datumsformat($f), "$f ist kein Datumsformat");

// ---- ODT ------------------------------------------------------------------------------------------------------------------------------
$odt = Odt::bauen('Probe', Odt::absatz("Zeile <1>\nZeile 2 & \${Patient.vorname}") . Odt::tabelle('Akutdiagnosen', 2, 3));
$d = Odt::lesen($odt);
check(str_contains($d['text'], "Zeile <1>\nZeile 2 & \${Patient.vorname}") && $d['tabellen'] === ['Akutdiagnosen' => 2] && $d['geteilt'] === [], 'geschrieben wie gelesen');
check(substr($odt, 30, 47) === 'mimetypeapplication/vnd.oasis.opendocument.text', 'Art der Datei steht ungepackt vorn');
/** ODT mit eigenem Inhalt bauen. */
$datei = static function (string $xml, string $typ = 'application/vnd.oasis.opendocument.text') use ($dir): string {
    $z = new ZipArchive();
    $z->open("$dir/t.odt", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('mimetype', $typ);
    $z->addFromString('content.xml', $xml);
    $z->close();
    return (string)file_get_contents("$dir/t.odt");
};
$ns = 'xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"';
$e = Vorlagen::pruefen($datei("<r $ns><text:p>\${Patient.<text:span>vorname</text:span>}</text:p><table:table table:name=\"T\"><table:table-header-columns><table:table-column/></table:table-header-columns><table:table-column/></table:table><table:table table:name=\"T\"><table:table-column/></table:table></r>"));
check($e['zahl'] === 1 && count($e['funde']) === 2 && str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'wechselt die Formatierung') && str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'denselben Namen'), 'geteilter Platzhalter und doppelter Tabellenname');
wirft(static fn() => Odt::lesen('Hallo'), 'kein ZIP', 'keine ODT');
wirft(static fn() => Odt::lesen($datei('<a/>', 'application/vnd.openxmlformats')), 'DOCX', 'als ODT speichern');
wirft(static fn() => Odt::lesen($datei('<!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><r>&x;</r>')), 'Entität', 'nicht lesbar');
wirft(static fn() => Odt::lesen($datei('<r>' . str_repeat(' ', 20_000_001) . '</r>')), 'gepackte Riesendatei', 'umfangreich');
wirft(static fn() => Vorlagen::pruefen("\xFF\xFE\x00"), 'Binäres', 'keine ODT');

// ---- Vorlagen ---------------------------------------------------------------------------------------------------------------------------
foreach (['', 'Laborblatt'] as $g) { $e = Vorlagen::pruefen(Vorlagen::testseite($g)); check($e['zahl'] === count(Platzhalter::alle($g)) && $e['funde'] === [], "Testseite $g"); }
foreach (array_keys(Vorlagen::ANFANG) as $a) {
    $v = Vorlagen::anlegen(['titel' => "Brief $a", 'anfang' => $a], $anna);
    check(Vorlagen::pruefung(Vorlagen::eine($v))['funde'] === [], "Anfang $a ohne Fund");
}
wirft(static fn() => Vorlagen::anlegen(['titel' => 'x', 'anfang' => 'y'], $anna), 'unbekannter Anfang');
$speichern = static function (string $tun, ?array $b = null, ?string $stand = null) use (&$v, $anna): array {
    $x = Vorlagen::eine($v);
    Vorlagen::speichern($v, ['titel' => $x['titel'], 'b' => $b ?? $x['bausteine'], 'tun' => $tun, 'stand' => $stand ?? Vorlagen::stand($x)], $anna);
    return array_column(Vorlagen::eine($v)['bausteine'], 'art');
};
foreach (array_keys(Vorlagen::BAUSTEINE) as $a) $speichern('neu-' . $a);
check($speichern('fertig') === array_keys(Vorlagen::BAUSTEINE) && Vorlagen::pruefung(Vorlagen::eine($v))['funde'] === [], 'alle Bausteine ohne Fund');
wirft(static fn() => $speichern('neu-diagnosen'), 'Tabelle zweimal', 'nur einmal');
check(array_slice($speichern('runter-0'), 0, 2) === ['absender', 'briefkopf'] && array_slice($speichern('hoch-1'), 0, 2) === ['briefkopf', 'absender'] && $speichern('hoch-0')[0] === 'briefkopf' && count($speichern('weg-0')) === count(Vorlagen::BAUSTEINE) - 1, 'ordnen und entfernen');
wirft(static fn() => $speichern('fertig', [['art' => 'skript']]), 'unbekannter Baustein');
$alt = Vorlagen::stand(Vorlagen::eine($v));
$speichern('fertig', [['art' => 'text', 'text' => "Hallo \${Patient.vornahme}"], ['art' => 'arzt', 'text' => 'untergeschoben']]);
$x = Vorlagen::eine($v);
check($x['bausteine'][1]['text'] === '', 'feste Bausteine nehmen keinen Text an');
wirft(static fn() => $speichern('fertig', [], $alt), 'zweites Gerät', 'inzwischen geändert');
wirft(static fn() => Vorlagen::freigeben($v, Vorlagen::stand($x), $erika), 'mit Fehler keine Freigabe', 'Fehler');
$speichern('fertig', [['art' => 'text', 'text' => 'Hallo ${Patient.vorname}']]);
$x = Vorlagen::eine($v);
wirft(static fn() => Vorlagen::freigeben($v, $alt, $erika), 'andere Fassung', 'inzwischen geändert');
Kuehl::einstSetzen('vier_augen', '1');
wirft(static fn() => Vorlagen::freigeben($v, Vorlagen::stand($x), $anna), 'Vier-Augen-Prinzip', 'jemand anderes');
Vorlagen::freigeben($v, Vorlagen::stand($x), $erika);
check(Vorlagen::eine($v)['frei_name'] === $erika['name'], 'freigegeben');
$speichern('fertig');
check((int)Vorlagen::eine($v)['frei_am'] > 0, 'Speichern ohne Änderung lässt die Freigabe stehen');
$speichern('neu-gruss');
check((int)Vorlagen::eine($v)['frei_am'] === 0, 'jede Änderung hebt sie auf');
// Öffnet LibreOffice die Dateien? Nur wenn es hier installiert ist.
if (is_file('/usr/bin/soffice')) {
    file_put_contents("$dir/test.odt", Vorlagen::testseite());
    exec('HOME=' . escapeshellarg($dir) . ' timeout 120 /usr/bin/soffice --headless --convert-to txt:Text --outdir ' . escapeshellarg($dir) . ' ' . escapeshellarg("$dir/test.odt") . ' 2>&1', $aus, $code);
    check($code === 0 && str_contains((string)@file_get_contents("$dir/test.txt"), '${Patient.vorname}'), 'LibreOffice öffnet die Testseite');
}
check(glob("$dir/daten/tmp/odt-*") === [], 'keine Zwischendatei bleibt liegen');
echo "OK T2med-Vorlagen\n";
