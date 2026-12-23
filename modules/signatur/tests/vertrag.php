<?php
declare(strict_types=1);
// Leistungen der Kasse in der Signatur (Vertrag.php): Auswahl an der Vorlage, Betrag im Vertrag, Meldung an die Kasse nach der Unterschrift. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSignatur\{Ablage, Ansicht, Seite, Speicher, Vertrag};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } fwrite(STDERR, "FEHLER: $msg\n"); exit(1); }

$dir = sys_get_temp_dir() . '/sg-vertrag-' . bin2hex(random_bytes(4));
mkdir("$dir/kasse", 0700, true); mkdir("$dir/daten", 0700);
Speicher::$data = "$dir/daten"; Ablage::$austausch = "$dir/kasse";
register_shutdown_function(static function () use ($dir): void {
    Speicher::zuruecksetzen();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
});
$praxis = ['name' => 'Praxis Dr. Beispiel'];
$A = str_repeat('a', 32); $B = str_repeat('b', 32); $C = str_repeat('c', 32);

// Leistungsliste der Kasse: fehlt sie oder ist sie unbrauchbar, geht alles weiter wie ohne Kasse
check(Vertrag::liste() === [], 'ohne Kasse leer');
file_put_contents("$dir/kasse/leistungen.json", '{"format":2,"leistungen":[]}'); check(Vertrag::liste() === [], 'fremdes Format');
file_put_contents("$dir/kasse/leistungen.json", 'kein JSON'); check(Vertrag::liste() === [], 'kaputte Datei');
$liste = [['id' => $A, 'name' => 'Reiseimpfung', 'code' => '5855'], ['id' => $B, 'name' => 'Akupunktur', 'code' => ''], ['id' => $C, 'name' => 'Attest <b>', 'code' => '70'], ['id' => '../x', 'name' => 'Falsch', 'code' => '']];
file_put_contents("$dir/kasse/leistungen.json", json_encode(['format' => 1, 'leistungen' => $liste]));
check(array_column(Vertrag::liste(), 'name') === ['Reiseimpfung', 'Akupunktur', 'Attest b'], 'Liste geprüft: ' . json_encode(Vertrag::liste()));

// Prüfung der Eingaben
check(Vertrag::cent('45') === 4500 && Vertrag::cent('45,5') === 4550 && Vertrag::cent(' 45.00 € ') === 4500 && Vertrag::cent('') === 0, 'Betrag lesen');
wirft(fn() => Vertrag::cent('viel'), 'kein Betrag'); wirft(fn() => Vertrag::cent('-3'), 'negativ'); wirft(fn() => Vertrag::pruefen([['id' => 'x', 'name' => 'y']]), 'falsche Kennung'); wirft(fn() => Vertrag::pruefen('{"a":1}'), 'keine Liste');
foreach ([['Kosten 45,00 €', 4500, true], ['Kosten 45 Euro', 4500, true], ['45,- €', 4500, true], ['145,00 €', 4500, false], ['45,50 €', 4500, false], ['Ziffer 45', 4500, false], ['1.200,00 €', 120000, true], ['1.045,00 €', 4500, false], ['', 0, false]] as [$t, $c, $soll])
    check(Vertrag::betragImText($t, $c) === $soll, "Betrag im Text: $t");

// Vorlage: Leistung gewählt, Betrag gesetzt; Startseite kennt Name, Kennung und den alten Freitext
$neu = static fn(array $mehr): int => Seite::vorlageSpeichern($mehr + ['id' => 0, 'art' => 'igel', 'titel' => 'Vertrag', 'text' => "Vertrag über\n{{leistungen}}", 'aktiv' => '1', 'leistungen' => '']);
$impf = $neu(['titel' => 'Impfvertrag', 'kassenleistungen' => [$liste[0]], 'preis' => '45,00']);
check(Seite::leistungsSchluessel(Seite::vorlage($impf)) === "id:$A|reiseimpfung", 'Schlüssel: ' . Seite::leistungsSchluessel(Seite::vorlage($impf)));
check(str_contains(Ansicht::seite('/', 'tok', [], Seite::vorlagen(), true, true, null, null), 'data-leistungen="id:' . $A . '|reiseimpfung"'), 'Startseite wählt die Vorlage bei der Übergabe aus der Kasse');
check(Seite::vorlageFuerLeistungen([['id' => $A, 'code' => '', 'label' => 'umbenannt']]) === $impf && Seite::vorlageFuerLeistungen([['code' => '', 'label' => 'Reiseimpfung']]) === $impf, 'Vorlage über Kennung und Namen');
$englisch = $neu(['titel' => 'Contract', 'text' => "Contract\n{{leistungen}}", 'sprache' => 'en', 'original' => $impf]);
$frei = $neu(['titel' => 'Frühere Zuordnung', 'leistungen' => 'Akupunktur, 9999', 'text' => 'Akupunktur']);
$allgemein = $neu(['titel' => 'Allgemein']);
$ohnePreis = $neu(['titel' => 'Attestvertrag', 'text' => 'Attest auf Wunsch', 'kassenleistungen' => [$liste[2]], 'preis' => '30']);
// Speichern ohne diese Angaben (z. B. nur Titel) lässt sie stehen
Seite::vorlageSpeichern(['id' => $impf, 'art' => 'igel', 'titel' => 'Impfvertrag 2', 'text' => "Vertrag über\n{{leistungen}}", 'aktiv' => '1']);
check((int)Seite::vorlage($impf)['preis'] === 4500 && Seite::vorlage($impf)['kassenleistungen'] !== '', 'Auswahl bleibt beim Speichern ohne sie');

// Vorgang ohne Kasse: Leistung und Betrag stehen im Vertrag, unterschreiben, melden
$pad = Seite::padSpeichern(['name' => 'Pad Empfang', 'adresse' => '192.0.2.10', 'aktiv' => '1']);
$vorgang = static function (int $vorlage, array $mehr = []) use ($pad, $praxis): int {
    $id = Seite::vorgangAnlegen($mehr + ['vorlage_id' => $vorlage, 'pad_id' => $pad, 'patient' => 'Erika Beispiel', 'geburtsdatum' => '01.04.1970'], 'anna', $praxis);
    Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=? WHERE id=?")->execute([1790000000, $id]);
    return $id;
};
$datei = static fn(int $id): string => "$dir/kasse/vertrag/" . substr(hash('sha256', 'signatur-vertrag-' . $id . '-' . (int)Seite::vorgang($id)['erstellt']), 0, 16) . '.json';
$lesen = static fn(int $id): ?array => is_file($datei($id)) ? json_decode((string)file_get_contents($datei($id)), true) : null;
$v1 = $vorgang($impf);
check(str_contains((string)Seite::vorgang($v1)['text'], '– GOÄ 5855: Reiseimpfung – 45,00 €'), 'Leistung und Preis im Vertrag: ' . Seite::vorgang($v1)['text']);
check(Vertrag::melden(Seite::vorgang($v1)), 'gemeldet');
check($lesen($v1) === ['format' => 1, 'name' => 'Erika Beispiel', 'geburtsdatum' => '1970-04-01', 'nummer' => '', 'am' => 1790000000, 'titel' => 'Impfvertrag 2', 'betrag' => 4500, 'leistungen' => [$liste[0]]], 'Meldung: ' . json_encode($lesen($v1)));
check((fileperms($datei($v1)) & 0777) === 0660 && glob("$dir/kasse/vertrag/.*.tmp") === [], 'Rechte der Datei, keine Reste');
check($lesen(($v2 = $vorgang($englisch))) === null && Vertrag::melden(Seite::vorgang($v2)) && $lesen($v2)['betrag'] === 4500 && $lesen($v2)['leistungen'] === [$liste[0]], 'Sprachfassung meldet wie das Original');
Vertrag::melden(Seite::vorgang($v3 = $vorgang($frei)));
check($lesen($v3)['leistungen'] === [$liste[1]] && $lesen($v3)['betrag'] === null, 'früherer Freitext bleibt gültig, ohne Betrag');
Vertrag::melden(Seite::vorgang($v4 = $vorgang($ohnePreis)));
check($lesen($v4)['betrag'] === null, 'Betrag nur, wenn er im Text steht');
check(!Vertrag::melden(Seite::vorgang($v5 = $vorgang($allgemein))) && $lesen($v5) === null, 'ohne Leistung keine Meldung');
check(!Vertrag::melden(Seite::vorgang($vorgang($impf, ['geburtsdatum' => '']))), 'ohne Geburtsdatum und Nummer keine Meldung');

// Aus der Kasse: nur was das Dokument deckt, mit dem Preis aus der Übergabe
$k = json_encode([['id' => $A, 'code' => '5855', 'label' => 'Reiseimpfung', 'cent' => 5000], ['id' => $B, 'code' => '', 'label' => 'Akupunktur', 'cent' => 2000]]);
Vertrag::melden(Seite::vorgang($v6 = $vorgang($allgemein, ['quelle' => 'kasse', 'quelle_ref' => 'visit_erfunden', 'leistungen_json' => $k])));
check($lesen($v6)['leistungen'] === [['id' => $A, 'name' => 'Reiseimpfung', 'code' => '5855'], ['id' => $B, 'name' => 'Akupunktur', 'code' => '']] && $lesen($v6)['betrag'] === 7000, 'Übergabe aus der Kasse: ' . json_encode($lesen($v6)));
Vertrag::melden(Seite::vorgang($v7 = $vorgang($impf, ['quelle' => 'kasse', 'quelle_ref' => 'visit_erfunden2', 'leistungen_json' => json_encode([json_decode($k, true)[0]])])));
check($lesen($v7)['betrag'] === 5000 && $lesen($v7)['leistungen'][0]['id'] === $A, 'Preis aus der Kasse geht vor: ' . json_encode($lesen($v7)));

// Abgelehnt oder noch nicht unterschrieben: kein Vertrag
$v = Seite::vorgang($v1);
$mit = static fn(array $b, array $a): array => ['bloecke' => json_encode([$b]), 'antworten' => json_encode($a)] + $v;
check(!Vertrag::melden($mit(['id' => 'q', 'typ' => 'einzel', 'optionen' => ['Ja, ich wünsche die Impfung', 'Nein']], ['q' => 1])) && Vertrag::melden($mit(['id' => 'q', 'typ' => 'einzel', 'optionen' => ['Ja, ich wünsche die Impfung', 'Nein']], ['q' => 0])), '„Nein“ ist kein Vertrag');
check(!Vertrag::melden($mit(['id' => 'q', 'typ' => 'ankreuz', 'text' => 'Ich stimme zu'], ['q' => false])) && Vertrag::melden($mit(['id' => 'q', 'typ' => 'ankreuz', 'text' => 'Kopie gewünscht'], ['q' => false])), 'leeres „Ich stimme zu“ ist kein Vertrag');
// Sprachfassung: „No“ bzw. das leere „I agree“ zählt wie im deutschen Original
$frage = static fn(array $b, array $mehr = []): int => $neu(['titel' => 'Frage ' . bin2hex(random_bytes(3)), 'bloecke' => json_encode([['id' => 'x1', 'typ' => 'text', 'text' => '{{leistungen}}'], $b]), 'kassenleistungen' => [$liste[0]], 'preis' => '45'] + $mehr);
$de = $frage(['id' => 'q1', 'typ' => 'ankreuz', 'text' => 'Ich stimme zu']);
$en = $frage(['id' => 'q1', 'typ' => 'ankreuz', 'text' => 'I agree'], ['sprache' => 'en', 'original' => $de]);
$vEn = Seite::vorgang($vorgang($en));
check($vEn['vertrag'] !== '' && !Vertrag::melden(['antworten' => '{"q1":false}'] + $vEn) && Vertrag::melden(['antworten' => '{"q1":true}'] + $vEn), 'Sprachfassung, Ankreuzfeld');
$de2 = $frage(['id' => 'q1', 'typ' => 'einzel', 'frage' => 'Einverstanden?', 'optionen' => ['Ja', 'Nein']]);
$el = $frage(['id' => 'q1', 'typ' => 'einzel', 'frage' => 'OK?', 'optionen' => ['Ναι', 'Δεν θέλω']], ['sprache' => 'el', 'original' => $de2]);
$vEl = Seite::vorgang($vorgang($el));
check(!Vertrag::melden(['antworten' => '{"q1":1}'] + $vEl) && Vertrag::melden(['antworten' => '{"q1":0}'] + $vEl), 'Sprachfassung, Auswahl');
check(!Vertrag::melden(['unterschrieben' => 0] + $v) && !Vertrag::melden(['quelle' => 'personal'] + $v), 'nicht unterschrieben bzw. Team');

// Zurücknehmen und wieder aufnehmen
@unlink($datei($v1));
Seite::abbrechen($v1); check($lesen($v1) === ['format' => 1, 'weg' => true], 'Abbrechen nimmt den Vertrag zurück: ' . json_encode($lesen($v1)));
Seite::wiederaufnehmen($v1); check(($lesen($v1)['am'] ?? 0) === 1790000000, 'Wiederaufnehmen meldet ihn erneut: ' . json_encode($lesen($v1)));

// Gelöscht, bevor er irgendwo abgelegt war: gilt nicht mehr. Nach der Ablage bleibt er.
$v8 = $vorgang($impf); $f8 = $datei($v8); Vertrag::melden(Seite::vorgang($v8)); Seite::vorgangLoeschen($v8);
check(json_decode((string)file_get_contents($f8), true) === ['format' => 1, 'weg' => true], 'gelöschter Vorgang');
$v9 = $vorgang($impf); $f9 = $datei($v9); Speicher::pdo()->exec("UPDATE vorgaenge SET status='uebertragen' WHERE id=$v9"); Seite::vorgangLoeschen($v9);
check(!is_file($f9), 'abgelegt und danach gelöscht: der Vertrag bleibt gültig');

// Ausfuhr und Einfuhr: Kennungen gelten nur in der eigenen Kasse, der gleiche Name findet die Leistung wieder
$vorher = array_map('intval', array_column(Seite::vorlagen(), 'id'));
Seite::vorlagenImport(str_replace($A, str_repeat('d', 32), Seite::vorlagenExport([$impf])));
$neueste = array_values(array_filter(Seite::vorlagen(), static fn(array $x): bool => !in_array((int)$x['id'], $vorher, true)));
check(count($neueste) === 1 && Vertrag::gewaehlt($neueste[0]) === [$liste[0]], 'Einfuhr: ' . json_encode($neueste));

// Kasse nicht da: nichts geht kaputt
Ablage::$austausch = "$dir/gibt-es-nicht";
check(!Vertrag::melden(Seite::vorgang($v7)) && Vertrag::liste() === [] && !is_dir("$dir/gibt-es-nicht"), 'ohne Kasse keine Datei');
echo "Verträge und Leistungen der Kasse in der Signatur: ok\n";
