<?php
declare(strict_types=1);
// Zähler für verpasste und kurzfristig geänderte Termine: Vorgabe aus, was zählt und was nie, zurücknehmen, „Entschuldigt“ samt „Rückgängig“, Löschen nach zwölf Monaten und beim
// Ausschalten, keine Wirkung nach außen. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Aenderlink, Aktionen, Ansicht, ErinnerungAnsicht, Online, Pflege, Rueckgaengig, Speicher, Terminarten, Termine, Verschieben, Zaehler, Zeit};

$jetzt = Zeit::$jetzt;
$dir = einrichten(); mkdir("$dir/homepage", 0770); verbinden($dir); Speicher::$data = "$dir/daten"; Online::$austausch = "$dir/homepage"; $k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$B = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10']);
Terminarten::zeitenSpeichern($k, $B, ['mo' => '8-12', 'di' => '8-12', 'mi' => '8-12', 'do' => '8-12', 'fr' => '8-12']);
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$neu = static fn(string $tag, string $uhr, array $patient = MAX, string $art = ''): int => Termine::vergeben($k, ['terminart' => $art ?: $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'schon' => 1], 'Carla')['id'];
$zahl = static fn(string $was = ''): int => Speicher::zahl('SELECT COUNT(*) FROM zaehler' . ($was !== '' ? " WHERE was = '$was'" : ''));
$satz = static fn(): string => Zaehler::satz(Zaehler::fuer($k, MAX));
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = str_repeat('b', 64); ErinnerungAnsicht::$modul = $k;
check((int)Terminarten::eine($B)['warn_minuten'] === 1440 && (int)Terminarten::eine('akut')['warn_minuten'] === 0, 'Vorgaben: ein Tag, beim Akuttermin nie');

// ---- Vorgabe aus: Kein Aufruf tut etwas ----
$t = $neu('2027-01-12', '09:00'); Zeit::$jetzt += 600; Termine::stand($k, $t, 'nicht_erschienen', 'x'); Termine::stand($k, $t, 'gebucht', 'x');
check(!Zaehler::an() && $zahl() === 0 && $satz() === '' && Zaehler::fristen() === [] && ErinnerungAnsicht::verpasst($k)[1] === 'Aus' && ErinnerungAnsicht::absagen((array)Termine::eins($k, $t)) === '', 'aus');
check(str_contains(ErinnerungAnsicht::verpasst($k)[0], 'Bitte vorher rechtlich prüfen lassen, ob und wie Sie Patienten darüber informieren müssen. Praxisherz sperrt niemanden und sagt dem Patienten nichts davon.'), 'der Hinweis steht schon vorher da');
check(Aenderlink::fuerHomepage()['vermerk'] === false, 'die Homepage sagt nichts davon');

// ---- Einschalten: zählt ab heute ----
scheitert(fn() => Aktionen::tun(modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']), ['aktion' => 'zaehler-speichern', 'an' => '1'], 'ben', 'Ben'), InvalidArgumentException::class, 'nur mit dem Recht „einstellen“');
check($tun(['aktion' => 'zaehler-speichern', 'an' => '1']) === ['Gezählt wird ab heute.', '/einstellungen#zaehler'] && Zaehler::an() && $zahl() === 0 && Aenderlink::fuerHomepage()['vermerk'] === true, 'an; nichts rückwirkend');
Termine::stand($k, $t, 'nicht_erschienen', 'x');
check($satz() === 'In 12 Monaten: 1 × nicht erschienen' && $zahl() === 1, $satz());
Termine::standZurueck($k, $t, 'x'); check($zahl() === 0, 'zurückgenommen: Eintrag weg');
Termine::stand($k, $t, 'nicht_erschienen', 'x'); Termine::stand($k, $t, 'da', 'x'); check($zahl() === 0, 'doch da');
Termine::stand($k, $t, 'gebucht', 'x'); Termine::stand($k, $t, 'nicht_erschienen', 'x');

// ---- Kurzfristig abgesagt: am Telefon nur mit dem Haken, nur innerhalb der Frist ----
$a = $neu('2027-01-13', '09:00'); $b = $neu('2027-01-14', '09:00');
check(str_contains(ErinnerungAnsicht::absagen((array)Termine::eins($k, $a)), 'Als kurzfristig abgesagt zählen') && !str_contains(ErinnerungAnsicht::absagen((array)Termine::eins($k, $a)), 'checked') && ErinnerungAnsicht::absagen((array)Termine::eins($k, $b)) === '', 'Haken nur innerhalb von 24 Stunden, nie vorgewählt');
$tun(['aktion' => 'absagen', 'id' => $a]); check($zahl('abgesagt_kurz') === 0, 'ohne Haken zählt es nicht');
Termine::zurueckholen($k, $a, 'x'); $tun(['aktion' => 'absagen', 'id' => $a, 'selbst' => '1']); check($zahl('abgesagt_kurz') === 1, 'mit Haken');
Termine::zurueckholen($k, $a, 'x'); $tun(['aktion' => 'absagen', 'id' => $a, 'von' => 'praxis', 'selbst' => '1']); check($zahl('abgesagt_kurz') === 0, 'was die Praxis absagt, zählt nie'); Termine::zurueckholen($k, $a, 'x'); $tun(['aktion' => 'absagen', 'id' => $a, 'von' => 'patient', 'selbst' => '1']); check($zahl('abgesagt_kurz') === 1, 'wieder mit Haken');
$tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']]); check($zahl('abgesagt_kurz') === 0 && Termine::eins($k, $a)['stand'] === 'gebucht', 'rückgängig: Eintrag weg');
$tun(['aktion' => 'absagen', 'id' => $a, 'selbst' => '1']); $tun(['aktion' => 'absagen', 'id' => $b, 'selbst' => '1']); check($zahl('abgesagt_kurz') === 1, 'außerhalb der Frist zählt auch der Haken nicht');

// ---- Über den Link: Es gilt, wann es auf dem Webspace ankam ----
Speicher::tun('DELETE FROM zaehler');
$wp['zeit'] = Zeit::$jetzt; melden(['plugin' => '0.18.0']);
$neu = static fn(string $tag, string $uhr, array $patient = MAX, string $art = ''): int => Termine::vergeben($k, ['terminart' => $art ?: $GLOBALS['B'], 'beginn' => uhr($tag, $uhr), 'patient' => $patient, 'handy' => '0170 1234567', 'schon' => 1], 'Carla')['id'];
$link = static function (int $id) use ($k): string { Termine::linkGeben($k, $id); return Termine::absageCode($k, (string)Termine::eins($k, $id)['link']); };
Termine::absagenPerLink($k, $link($neu('2027-01-13', '09:00')), uhr('2027-01-12', '08:55')); check($zahl() === 0, 'mehr als 24 Stunden vorher');
Termine::absagenPerLink($k, $link($neu('2027-01-13', '09:00')), uhr('2027-01-12', '09:05')); check($zahl('abgesagt_kurz') === 1, 'kurzfristig');
melden(['plugin' => '0.17.0']);
Termine::absagenPerLink($k, $link($neu('2027-01-13', '09:00')), uhr('2027-01-12', '09:05')); check($zahl('abgesagt_kurz') === 1, 'älteres Plugin: Dort steht keine Warnung, also zählt es nicht');
melden(['plugin' => '0.18.0']);
// Rechtzeitig abgesagt, aber der Praxisserver war über Nacht aus: nicht „nicht erschienen“, auch wenn das schon jemand vermerkt hat
foreach (['gebucht', 'nicht_erschienen'] as $i => $stand) {
    $t = $neu('2027-01-13', '08:' . $i . '0'); $c = $link($t); Zeit::$jetzt = uhr('2027-01-13', '09:30');
    if ($stand !== 'gebucht') Termine::stand($k, $t, $stand, 'x');
    check(Termine::absagenPerLink($k, $c, uhr('2027-01-13', '08:20')) === null, 'nach der Uhrzeit abgesagt: bleibt');
    $sms = Speicher::zahl('SELECT COUNT(*) FROM nachrichten');
    check(Termine::absagenPerLink($k, $c, uhr('2027-01-12', '07:55')) === $t && Termine::eins($k, $t)['stand'] === 'abgesagt' && $zahl('nicht_erschienen') === 0 && $zahl('abgesagt_kurz') === 1, "$stand: zählt, wann es ankam");
    check(Speicher::zahl('SELECT COUNT(*) FROM nachrichten') === $sms, 'nach der Uhrzeit keine SMS mehr');
    Zeit::$jetzt = $jetzt + 600;
}
Speicher::tun('UPDATE terminarten SET online = 1, verschieben = 1');
$t = $neu('2027-01-13', '09:00'); $c = $link($t);
$n = Verschieben::annehmen($k, ['code' => $c, 'von' => uhr('2027-01-13', '09:00')], str_repeat('a', 32), ['nr' => 0, 'platz' => 'x', 'terminart' => $B, 'beginn' => uhr('2027-01-14', '11:00'), 'ende' => uhr('2027-01-14', '11:10'), 'zellen' => '[]', 'fenster' => 0, 'kontingent' => 0, 'tag' => '2027-01-14'], uhr('2027-01-14', '11:00'), Zeit::jetzt());
check($n['ergebnis'] === 'ok' && $n['termin'] !== $t && $zahl('verschoben_kurz') === 1 && $satz() === 'In 12 Monaten: 1 × kurzfristig abgesagt, 1 × kurzfristig verschoben', json_encode($n) . $satz());

// ---- Nie gezählt: die Praxis, unsichere Patienten, der Akuttermin mit Frist 0 ----
Speicher::tun('DELETE FROM zaehler');
$t = $neu('2027-01-13', '08:00'); Termine::verlegen($k, $t, ['tag' => '2027-01-13', 'uhr' => '08:30', 'schon' => 1], 'x'); $ids = implode(',', array_column(Speicher::zeilen("SELECT id FROM termine WHERE tag = '2027-01-13' AND stand = 'gebucht'"), 'id'));
$tun(['aktion' => 'ausfall-eintragen', 'marke' => str_repeat('a', 32), 'von' => (string)uhr('2027-01-13', '00:00'), 'bis' => (string)uhr('2027-01-14', '00:00'), 'wer' => '0', 'weiter' => 'anruf', 'gezeigt' => $ids, 'ids' => explode(',', $ids)]);
check($ids !== '' && Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = '2027-01-13' AND stand = 'gebucht'") === 0, 'Arzt fällt aus: alle abgesagt');
check($zahl() === 0, 'Praxis verlegt und sagt allen ab');
$t = $neu('2027-01-12', '10:00', ['nachname' => 'Ohnenummer', 'vorname' => 'Kim', 'geburtsdatum' => '1990-01-01']); Zeit::$jetzt = uhr('2027-01-12', '10:30'); Termine::stand($k, $t, 'nicht_erschienen', 'x'); check($zahl() === 0, 'vom Team ohne Patientennummer');
Zeit::$jetzt = uhr('2027-01-12', '10:06');
$t = $neu('2027-01-12', '10:10', MAX, 'akut'); Speicher::tun("UPDATE termine SET quelle = 'homepage', sicher = 0 WHERE id = ?", [$t]); Zeit::$jetzt = uhr('2027-01-12', '10:30'); Termine::stand($k, $t, 'nicht_erschienen', 'x'); check($zahl() === 0, 'online, nicht sicher');
Termine::stand($k, $t, 'gebucht', 'x'); Speicher::tun('UPDATE termine SET sicher = 1 WHERE id = ?', [$t]); Termine::stand($k, $t, 'nicht_erschienen', 'x'); check($zahl() === 1, 'online, sicher');
$t = $neu('2027-01-12', '10:45', MAX, 'akut'); $tun(['aktion' => 'absagen', 'id' => $t, 'selbst' => '1']); check($zahl('abgesagt_kurz') === 0, 'Akuttermin: Frist 0, zählt nie');

// ---- Entschuldigt: ein Klick, im Verlauf steht wer, „Rückgängig“ ----
$e = Zaehler::fuer($k, MAX);
$h = Zaehler::zeile($k, MAX);
check(str_contains($h, 'data-kal-p') && str_contains($h, 'Di 12.01.2027 nicht erschienen') && str_contains($h, 'Entschuldigt') && !str_contains($h, 'kal-fehler'), $h);
check($tun(['aktion' => 'zaehler-entschuldigt', 'eintrag' => $e[0]['id'], 'von_tag' => '2027-01-12'])[0] === 'Eintrag entschuldigt.' && $satz() === '' && Zaehler::zeile($k, MAX) === '', 'weg');
check(Speicher::zeile("SELECT wer FROM verlauf WHERE was = 'entschuldigt'")['wer'] === 'Carla Muster', 'im Verlauf steht, wer');
check($tun(['aktion' => 'zaehler-entschuldigt', 'eintrag' => $e[0]['id']])[0] === 'Der Eintrag ist schon gelöscht.', 'zweimal geklickt');
$r = Rueckgaengig::offen($k, 'carla'); check($r['text'] === 'Eintrag entschuldigt.' && !str_contains(json_encode(Speicher::zeilen('SELECT * FROM rueck')), 'Mustermann'), 'Rückgängig ohne Namen');
check($tun(['aktion' => 'rueckgaengig', 'id' => $r['id']])[0] === 'Zurückgenommen. Der Eintrag steht wieder da.' && $satz() === 'In 12 Monaten: 1 × nicht erschienen', 'steht wieder da');

// ---- Zwölf Monate, auch wenn der Termin längst gelöscht ist; Ausschalten löscht alles ----
Zeit::$jetzt = uhr('2027-03-01', '09:00'); Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM termine') === 0 && $satz() === 'In 12 Monaten: 1 × nicht erschienen' && Zaehler::fristen()[0]['nach'] === '12 Monaten', 'der Termin ist gelöscht, die Zahl bleibt');
Zeit::$jetzt = uhr('2028-01-12', '09:00'); Pflege::loeschen(); check($zahl() === 1, 'genau zwölf Monate: noch da');
Zeit::$jetzt = uhr('2028-01-13', '09:00'); Pflege::loeschen(); check($zahl() === 0 && Speicher::zahl('SELECT COUNT(*) FROM personen') === 0, 'danach samt Person weg');
Zeit::$jetzt = $jetzt; $t = $neu('2027-01-12', '09:00'); Zeit::$jetzt += 1200; Termine::stand($k, $t, 'nicht_erschienen', 'x');
check(str_contains(ErinnerungAnsicht::verpasst($k)[0], 'gezählt: 1 nicht erschienen, 0 kurzfristig abgesagt oder verschoben.') && str_contains(ErinnerungAnsicht::verpasst($k)[0], 'data-loeschen="Zähler löschen und ausschalten?"'), ErinnerungAnsicht::verpasst($k)[0]);
check($tun(['aktion' => 'zaehler-speichern', 'an' => '0'])[0] === 'Der Zähler ist gelöscht und aus.' && $zahl() === 0 && !Zaehler::an(), 'ausgeschaltet: alles weg');
echo "Zähler für verpasste Termine: ok\n";
