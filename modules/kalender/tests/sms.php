<?php
declare(strict_types=1);
// SMS, „Rückgängig“, Hinweise, Patientenkarte, Löschen. Nachgestellter Ausgang und erfundenes Verzeichnis; es wird nichts verschickt.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Auskunft, Hinweise, Karte, Kontakt, Nachricht, Pflege, Rueckgaengig, Speicher, Terminarten, Termine, Zeit};

$dir = einrichten();
mkdir("$dir/patienten");
verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
Terminarten::t2medErledigt();
$auftraege = static function () use ($dir): array { return array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []); };
$leeren = static function () use ($dir): void { foreach (glob("$dir/ausgang/*") ?: [] as $f) unlink($f); };
$heute = '2027-01-12';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');

// ---- Wortlaut: nur Praxis, Tag, Uhrzeit, Hinweis
$in = ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => $heute, 'uhr' => '10:05', 'patient' => MAX, 'handy' => '0151 23456789', 'anliegen' => [3], 'anlass' => 'Geheimes', 'rezept' => 1, 'sms' => 1];
[$m, $ziel] = $tun($in);
$a = $auftraege();
check($m === 'Termin vergeben.' && str_starts_with($ziel, '/?tag=2027-01-12&id=') && count($a) === 1 && $a[0]['an'] === '+4915123456789', "Meldung: $m");
check($a[0]['text'] === 'Praxis Dr. Beispiel: Ihr Termin Di 12.01., 10:05 Uhr. Nur Akutabklärung, keine anderen Anliegen.', $a[0]['text']);
check(($a[0]['ab'] ?? 0) > time(), 'wartet, solange „Rückgängig“ dasteht');
$id = (int)substr((string)strrchr($ziel, '='), 1);
foreach (['neu', 'verlegt', 'absage'] as $art) {
    $t = Nachricht::text(str_repeat('Sehr langer Praxisname ', 9), Termine::eins($k, $id), $art);
    check(mb_strlen($t) <= 320 && !preg_match('/Mustermann|Max|Fieber|Geheim|Akuttermin|Rezept/', $t), "neutral und kurz genug: $t");
}
check(str_contains(scheitert(fn() => Nachricht::senden($k, $id, 'neu', 'x'), InvalidArgumentException::class, 'zweite SMS'), 'schon unterwegs'), 'keine zweite SMS');

// ---- Rückgängig: SMS kommt zurück, Zeit ist frei
$r = Rueckgaengig::offen($k, 'carla');
check($r && $r['rest'] > 0 && str_contains($r['text'], 'SMS') && Rueckgaengig::offen($k, 'ben') === null, 'nur wer geklickt hat');
check($tun(['aktion' => 'rueckgaengig', 'id' => $r['id']])[0] === 'Zurückgenommen.' && $auftraege() === [] && Termine::eins($k, $id)['stand'] === 'abgesagt' && kaestchen() === 0, 'Vergabe zurückgenommen');
scheitert(fn() => $tun(['aktion' => 'rueckgaengig', 'id' => $r['id']]), InvalidArgumentException::class, 'nur einmal');
// Ist die SMS schon hinaus, bleibt der Termin
[, $ziel] = $tun($in); $id = (int)substr((string)strrchr($ziel, '='), 1);
$tun(['aktion' => 'absagen', 'id' => $id, 'sms' => 1]);
check(str_contains($auftraege()[1]['text'] ?? '', 'entfällt leider') || str_contains($auftraege()[0]['text'], 'entfällt leider'), 'Absage-SMS');
$leeren();                                                                                             // der Dienst der Basis hat verschickt
$m = scheitert(fn() => $tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']]), InvalidArgumentException::class, 'zu spät');
check(str_contains($m, 'schon verschickt') && Termine::eins($k, $id)['stand'] === 'abgesagt', 'zu spät: bleibt abgesagt');
// Verlegen und zurück
[, $ziel] = $tun(['uhr' => '10:10'] + $in); $id = (int)substr((string)strrchr($ziel, '='), 1);
$leeren();
[, $ziel] = $tun(['aktion' => 'verlegen', 'id' => $id, 'tag' => '2027-01-14', 'uhr' => '10:20', 'sms' => 1]);
check($auftraege()[0]['text'] === 'Praxis Dr. Beispiel: Ihr Termin ist jetzt Do 14.01., 10:20 Uhr. Der alte entfällt. Nur Akutabklärung, keine anderen Anliegen.', 'Verlegt-SMS: ' . $auftraege()[0]['text']);
$tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']]);
check($auftraege() === [] && Termine::eins($k, $id)['stand'] === 'gebucht' && Termine::eins($k, $id)['uhr'] === '10:10' && count(Termine::amTag($k, '2027-01-14')) === 0, 'Verlegung mit SMS zurückgenommen');

// ---- Eine wartende SMS, die nicht mehr stimmt, geht nicht hinaus
[, $ziel] = $tun(['uhr' => '10:25'] + $in); $id = (int)substr((string)strrchr($ziel, '='), 1);
check(count($auftraege()) === 1, 'wartet');
$tun(['aktion' => 'absagen', 'id' => $id]);                                                            // ohne „Absage per SMS“
check($auftraege() === [], 'abgesagt, bevor die Bestätigung hinaus war');
check($tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0] === 'Zurückgenommen. Die SMS zum Termin ging noch nicht hinaus. Bitte neu schicken.', 'Termin gilt wieder, SMS fehlt');
$tun(['aktion' => 'sms', 'id' => $id]);
scheitert(fn() => $tun(['aktion' => 'sms', 'id' => $id, 'nochmal' => 1]), InvalidArgumentException::class, 'Doppelklick auf „noch einmal“');
check(count($auftraege()) === 1, 'eine SMS');
[$m] = $tun(['aktion' => 'verlegen', 'id' => $id, 'tag' => $heute, 'uhr' => '10:30']);
check(str_contains($m, 'noch angehalten') && $auftraege() === [], 'verlegt ohne SMS: Die alte Uhrzeit geht nicht hinaus');
$id = Termine::amTag($k, $heute); $id = end($id)['id'];
$tun(['aktion' => 'sms', 'id' => $id]);
check(str_contains($tun(['aktion' => 'angaben', 'id' => $id, 'handy' => '0151 23456780'])[0], 'alte Nummer') && $auftraege() === [], 'falsche Nummer berichtigt');
$tun(['aktion' => 'sms', 'id' => $id]);
check($tun(['aktion' => 'angaben', 'id' => $id, 'handy' => '0151 23456780', 'notiz' => 'x'])[0] === 'Angaben gespeichert.' && count($auftraege()) === 1, 'gleiche Nummer: SMS bleibt');
$job = Speicher::zeile('SELECT job FROM nachrichten ORDER BY id DESC')['job'];
$leeren(); file_put_contents("$dir/ausgang/$job.ergebnis", json_encode(['stand' => 'gesendet']));
check($tun(['aktion' => 'sms', 'id' => $id, 'nochmal' => 1])[0] === 'SMS wird verschickt.' && count($auftraege()) === 1, 'ist sie hinaus, geht „noch einmal“ sofort');
$tun(['aktion' => 'absagen', 'id' => $id]);
Speicher::tun('DELETE FROM rueck'); $leeren();

// ---- Nur gültige Handynummern, nur vom Team eingetragen oder laut Verzeichnis
check($tun(['uhr' => '10:15', 'handy' => ''] + $in)[0] === 'Termin vergeben. Keine SMS: Keine Handynummer eingetragen. Dieser Patient hat schon einen Termin: Di 12.01., 10:10 Uhr (Akuttermin).', 'ohne Nummer');
[$m, $ziel] = $tun(['uhr' => '10:55', 'handy' => '', 'schon' => '1'] + $in);
check($m === 'Termin vergeben. Keine SMS: Keine Handynummer eingetragen.', 'andere Termine standen schon da: ' . $m);
Termine::absagen($k, (int)substr((string)strrchr($ziel, '='), 1), 'x');
$online = Termine::vergeben($k, ['uhr' => '10:20', 'quelle' => 'homepage'] + $in, 'x')['id'];
check(Termine::eins($k, $online)['handy_von'] === 'patient' && str_contains(Kontakt::sms(Termine::eins($k, $online))['grund'], 'selbst eingetippt'), 'getippte Nummer gilt nicht als bestätigt');
check($auftraege() === [], 'nichts verschickt');
Termine::angabenAendern($k, $online, ['handy' => '0151 23456789'], 'x');
check(Kontakt::sms(Termine::eins($k, $online))['grund'] === '', 'vom Team eingetragen');
// Verzeichnis: eigene Nummer, „keine SMS“, Nummer eines Heims
PraxisherzPatienten::$ordner = "$dir/patienten";
Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$anlegen = static fn(array $e): int => Verzeichnis::speichern(0, $e, 'patient');
Verzeichnis::speichern(0, ['name' => 'Haus Beispiel', 'telefon' => '0171 5556667'], 'fest');
$rid = $anlegen(['nummer' => '4712', 'vorname' => 'Karin', 'nachname' => 'Musterfrau', 'geburt' => '1965-03-02', 'handy' => '0171 2345678']);
Verzeichnis::zuruecksetzen();
$karin = ['nummer' => '4712', 'vorname' => 'Karin', 'nachname' => 'Musterfrau', 'geburtsdatum' => '1965-03-02'];
check(Kontakt::vorschlag($karin) === ['handy' => '+491712345678', 'keine' => false], 'Vorschlag: ' . json_encode(Kontakt::vorschlag($karin)));
$kid = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-15', 'uhr' => '10:00', 'patient' => $karin, 'handy' => '+49 171 2345678'], 'x')['id'];
check(Termine::eins($k, $kid)['handy_von'] === 'verzeichnis' && Kontakt::sms(Termine::eins($k, $kid))['grund'] === '', 'Nummer laut Verzeichnis');

// Die Meldung steht in der Adresse: nie, wem die Nummer gehört
[$m, $ziel] = $tun(['uhr' => '10:50', 'patient' => $karin, 'handy' => '0171 5556667'] + $in);
check(str_contains($m, 'gehört jemand anderem') && !str_contains($m, 'Haus Beispiel') && $auftraege() === [], $m);
Termine::absagen($k, (int)substr((string)strrchr($ziel, '='), 1), 'x');

// ---- Allen absagen: von selbst nur, wo es sicher geht
$leeren();
$ohne = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-15', 'uhr' => '10:05', 'patient' => ['nachname' => 'Beispiel']], 'x')['id'];
$m = $tun(['aktion' => 'alle-absagen', 'tag' => '2027-01-15', 'ids' => [$kid, $ohne], 'sms' => 1])[0];
check(str_starts_with($m, '2 abgesagt, 1 SMS. Bitte noch anrufen: 1.') && count($auftraege()) === 1, $m);
check($tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0] === '2 Termine wieder eingetragen.' && $auftraege() === [] && count(Termine::offeneAm('2027-01-15')) === 2, 'alle zurück');

// ---- Rechte
$mfa = modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']);
foreach (['alle-absagen', 'zeiten-speichern', 'art-speichern', 'aufbewahrung', 't2med-erledigt', 'anlass-loeschen'] as $x) check(scheitert(fn() => Aktionen::tun($mfa, ['aktion' => $x, 'tag' => $heute], 'carla', 'x'), InvalidArgumentException::class, $x) === 'Dafür fehlt das Recht.', "Recht für $x");

// ---- Stand der SMS und Hinweise: nur Zahlen
$n = Nachricht::senden($k, $kid, 'neu', 'x');
$job = Speicher::zeile('SELECT job FROM nachrichten WHERE id = ?', [$n])['job'];
unlink("$dir/ausgang/$job.json"); file_put_contents("$dir/ausgang/$job.ergebnis", json_encode(['stand' => 'fehler', 'meldung' => 'Zugang abgelehnt']));
Terminarten::zeitenSpeichern($k, 'akut', ['do' => '9-10'] + WOCHE);
verbinden($dir, [['id' => 'a', 'art' => 'geschlossen', 'titel' => 'Fortbildung', 'von' => '2027-01-15', 'bis' => '2027-01-15', 'zeiten' => [], 'stunden' => []]]);
$h = Hinweise::liste(modul($dir), ['kalender' => true, 'einstellen' => true], '/kalender');
check(array_column($h, 'titel') === ['Termine klären', 'SMS nicht verschickt', 'Termine heute', 'Terminzeiten in T2med'] && $h[0]['zahl'] === 2 && $h[2]['zahl'] === 3, json_encode($h, JSON_UNESCAPED_UNICODE));
check(!preg_match('/Muster|Beispiel|4711|4712|Fieber|\+49/', (string)json_encode($h, JSON_UNESCAPED_UNICODE)), 'Hinweise ohne Patienten');
check(array_column(Hinweise::liste($mfa, ['kalender' => true, 'einstellen' => false], '/kalender'), 'marke') === ['klären', 'SMS', 'heute'], 'T2med nur mit Recht');

// ---- Patientenkarte: nur dieser Patient, nie der Anlass
verbinden($dir);
$p = PraxisherzKarte::patient($karin);
$z = Karte::zeilen($k, '/kalender', $p, '');
check(count($z) === 1 && $z[0]['kurz'] === 'Termin Fr 15.01. 10:00', json_encode($z, JSON_UNESCAPED_UNICODE));
$max = PraxisherzKarte::patient(MAX);
$u = Karte::uebersicht($k, '/kalender', $max);
check(count($u['offen']) === 3 && count($u['verlauf']) >= 2 && !preg_match('/Fieber|Geheim|Mustermann|4711/', (string)json_encode($u, JSON_UNESCAPED_UNICODE)), 'Übersicht ohne Anlass und Name');
check(Karte::zeilen($k, '/kalender', PraxisherzKarte::patient(['nummer' => '4799'] + MAX), '') === [], 'andere Patientennummer: nichts');

// ---- Löschen nach Frist, mit allem, was dazugehört
check(Pflege::tage() === 14 && Auskunft::sammeln()['fristen'][0]['nach'] === '14 Tagen', 'Vorgabe 14 Tage');
Zeit::$jetzt = uhr('2027-01-26', '03:00');
check(Pflege::loeschen() === 0 && kaestchen() === 0, 'nach 14 Tagen noch da, Kästchen schon frei');
Zeit::$jetzt = uhr('2027-01-27', '03:00');
$n = Pflege::loeschen();
check($n > 3 && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag <= '2027-01-12'") === 0 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 2, "am 15. Tag gelöscht: $n");
check(Speicher::zahl('SELECT COUNT(*) FROM personen') === 2 && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Personen ohne Termin gelöscht: ' . Speicher::zahl('SELECT COUNT(*) FROM personen'));
$tun(['aktion' => 'aufbewahrung', 'tage' => '1']);
Pflege::lauf($k);
foreach (['termine', 'personen', 'verlauf', 'nachrichten', 'termin_anliegen', 'zellen', 'kontingent'] as $t) check(Speicher::zahl("SELECT COUNT(*) FROM $t") === 0, "$t: Reste");
scheitert(fn() => Pflege::tageSpeichern('0'), InvalidArgumentException::class, 'Frist 0');
check(Terminarten::zeitenText('akut') !== '', 'Zeiten bleiben');
echo "Kalender: SMS, Rückgängig, Hinweise, Patientenkarte und Löschen in Ordnung.\n";
