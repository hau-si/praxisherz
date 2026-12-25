<?php
declare(strict_types=1);
// SMS, „Rückgängig“, Hinweise, Patientenkarte, Löschen. Nachgestellter Ausgang und erfundenes Verzeichnis; es wird nichts verschickt.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Auskunft, Hinweise, Karte, Kontakt, Nachricht, Pflege, Rueckgaengig, Speicher, T2medSperre, Tagessperre, Terminarten, Termine, Zeit};

$dir = einrichten();
mkdir("$dir/patienten"); mkdir("$dir/meldungen");
PraxisherzPatienten::$meldungen = "$dir/meldungen";
verbinden($dir);
Speicher::$data = "$dir/daten";
$k = modul($dir);
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
T2medSperre::bestaetigen();
$auftraege = static function () use ($dir): array { return array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []); };
$leeren = static function () use ($dir): void { foreach (glob("$dir/ausgang/*") ?: [] as $f) unlink($f); };
$heute = '2027-01-12';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');

// ---- Wortlaut ohne Verzeichnis (= Nummer nicht hinterlegt): nur Praxis, Tag, Uhrzeit, kein Hinweissatz
$in = ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => $heute, 'uhr' => '10:05', 'patient' => MAX, 'handy' => '0151 23456789', 'anliegen' => [3], 'anlass' => 'Geheimes', 'rezept' => 1, 'sms' => 1];
[$m, $ziel] = $tun($in);
$a = $auftraege();
check($m === 'Termin vergeben.' && str_starts_with($ziel, '/?tag=2027-01-12&id=') && count($a) === 1 && $a[0]['an'] === '+4915123456789', "Meldung: $m");
check($a[0]['text'] === 'Guten Tag, Ihr Termin ist am Dienstag, 12. Januar um 10:05 Uhr. Ihre Praxis Dr. Beispiel', $a[0]['text']);
check(($a[0]['ab'] ?? 0) > time(), 'wartet, solange „Rückgängig“ dasteht');
$id = (int)substr((string)strrchr($ziel, '='), 1);
$lang = modul($dir, ['PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => str_repeat('Sehr langer Praxisname ', 9)]))]);
foreach (['neu', 'verlegt', 'absage'] as $art) foreach ([true, false] as $eigen) {
    $t = Nachricht::text($lang, Termine::eins($k, $id), $art, $eigen);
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
$tun(['aktion' => 'absagen', 'id' => $id, 'von' => 'praxis']);
check(str_contains($auftraege()[1]['text'] ?? '', 'entfällt leider') || str_contains($auftraege()[0]['text'], 'entfällt leider'), 'Absage-SMS');
$leeren();                                                                                             // der Dienst der Basis hat verschickt
$m = scheitert(fn() => $tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']]), InvalidArgumentException::class, 'zu spät');
check(str_contains($m, 'schon verschickt') && Termine::eins($k, $id)['stand'] === 'abgesagt', 'zu spät: bleibt abgesagt');
// Verlegen und zurück
[, $ziel] = $tun(['uhr' => '10:10'] + $in); $id = (int)substr((string)strrchr($ziel, '='), 1);
$leeren();
[, $ziel] = $tun(['aktion' => 'verlegen', 'id' => $id, 'tag' => '2027-01-14', 'uhr' => '10:20', 'sms' => 1]);
check($auftraege()[0]['text'] === 'Guten Tag, Ihr Termin ist jetzt am Donnerstag, 14. Januar um 10:20 Uhr. Der bisherige Termin entfällt. Ihre Praxis Dr. Beispiel', 'Verlegt-SMS: ' . $auftraege()[0]['text']);
$tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']]);
check($auftraege() === [] && Termine::eins($k, $id)['stand'] === 'gebucht' && Termine::eins($k, $id)['uhr'] === '10:10' && count(Termine::amTag($k, '2027-01-14')) === 0, 'Verlegung mit SMS zurückgenommen');

// ---- Eine wartende SMS, die nicht mehr stimmt, geht nicht hinaus
[, $ziel] = $tun(['uhr' => '10:25'] + $in); $id = (int)substr((string)strrchr($ziel, '='), 1);
check(count($auftraege()) === 1, 'wartet');
$tun(['aktion' => 'absagen', 'id' => $id]);                                                            // der Patient, ohne „Bestätigung per SMS“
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
$schreiben = static function () { Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); };      // sonst liest das Modul nur
$anlegen = static function (array $e) use ($schreiben): int { $schreiben(); return Verzeichnis::speichern(0, $e, 'patient'); };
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

// ---- Was die SMS nennt: hinterlegte Nummer mit Hinweissatz; Name und Terminart nur mit den Schaltern der Praxis; an andere Nummern nie mehr als Tag und Uhrzeit
Termine::absagen($k, $kid, 'x'); $leeren();
$letzte = static function () use ($auftraege, $leeren): string { $a = $auftraege(); check(count($a) === 1, 'genau eine SMS: ' . count($a)); $leeren(); return $a[0]['text']; };
$gemeldet = static function () use ($dir): array { $o = array_map(static fn(string $f): array => json_decode((string)file_get_contents($f), true), glob("$dir/meldungen/*.json") ?: []); foreach (glob("$dir/meldungen/*") ?: [] as $f) unlink($f); return $o; };
$fuer = static function (array $patient, string $handy, array $nennen, array $mehr = []) use ($dir, $k): string {
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => $nennen]]);
    [$m, $ziel] = Aktionen::tun($n = modul($dir), $mehr + ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-18', 'uhr' => '10:00', 'patient' => $patient, 'handy' => $handy, 'anliegen' => [3], 'anlass' => 'Geheimes', 'sms' => 1], 'carla', 'Carla Muster');
    Termine::absagen($k, (int)substr((string)strrchr($ziel, '='), 1), 'x', null, 'Test');
    return $m;
};
/** SMS genau eines Termins, ohne ihn danach abzusagen: Absagen hielte sie an */
$sendeText = static function (array $patient, string $handy, array $nennen, array $mehr = [], string $uhr = '10:00') use ($dir, $k, $leeren, $letzte): string {
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => $nennen]]);
    [, $ziel] = Aktionen::tun(modul($dir), $mehr + ['aktion' => 'vergeben', 'terminart' => 'akut', 'tag' => '2027-01-18', 'uhr' => $uhr, 'patient' => $patient, 'handy' => $handy, 'anliegen' => [3], 'anlass' => 'Geheimes', 'sms' => 1], 'carla', 'Carla Muster');
    $t = $letzte();
    Termine::absagen($k, (int)substr((string)strrchr($ziel, '='), 1), 'x');
    return $t;
};
$ihre = '0171 2345678';
$zeit = 'ist am Montag, 18. Januar um 10:00 Uhr.';
$gruss = 'Ihre Praxis Dr. Beispiel';
$akut = 'Nur für akute Beschwerden, keine anderen Anliegen.';
$kurz = "Guten Tag, Ihr Termin $zeit";
check(($t = $sendeText($karin, $ihre, [])) === "$kurz $akut $gruss", "hinterlegt, neutral: $t");
check(($t = $sendeText($karin, $ihre, ['name'])) === "Guten Tag Karin Musterfrau, Ihr Termin $zeit $akut $gruss", "mit Name: $t");
check(($t = $sendeText($karin, $ihre, ['termin'])) === "Guten Tag, Ihr Termin (Akuttermin) $zeit $akut $gruss", "mit Terminart: $t");
check(($t = $sendeText($karin, $ihre, ['erinnerung'])) === "$kurz $akut $gruss", "der dritte Schalter ändert nichts: $t");
foreach ([[], ['name'], ['termin'], ['name', 'termin', 'erinnerung']] as $nennen) {
    check(($t = $sendeText(['nummer' => '', 'vorname' => 'Jonas', 'nachname' => 'Beispiel', 'geburtsdatum' => '1985-03-02'], '0151 23456789', $nennen)) === "$kurz $gruss", 'von Hand, ohne Eintrag: ' . $t);
    check(($t = $sendeText($karin, '0151 23456789', $nennen, ['anders' => Kontakt::lage(Kontakt::eintrag($karin), '+4915123456789')['marke']])) === "$kurz $gruss", 'andere Nummer als hinterlegt: ' . $t);
}
// Die Vorschau zeigt Zeichen für Zeichen, was hinausgeht
use PraxisherzKalender\VergebenAnsicht;
foreach ([[], ['name', 'termin']] as $nennen) foreach ([[$karin, $ihre], [['nummer' => '', 'vorname' => 'Jonas', 'nachname' => 'Beispiel', 'geburtsdatum' => '1985-03-02'], '0151 23456789']] as [$wer, $nr]) {
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => $nennen]]);
    $a = VergebenAnsicht::auskunft(modul($dir), $wer, $nr, 'akut');
    check(str_replace(Nachricht::WANN, 'Montag, 18. Januar um 10:00 Uhr', $a['texte'][$a['nummer']['eigen'] ? 'eigen' : 'sonst']['text']) === $sendeText($wer, $nr, $nennen), 'Vorschau = SMS: ' . json_encode($a['texte'], JSON_UNESCAPED_UNICODE));
}
check(mb_strlen(Nachricht::WANN) === mb_strlen('Montag, 4. Januar um 11:00 Uhr') && str_contains((string)file_get_contents(dirname(__DIR__) . '/public/assets/kalender.js'), "'" . Nachricht::WANN . "'"), 'Platzhalter der Vorschau gleich lang und im Skript derselbe');
// Neutral passt sie in eine SMS, auch am längsten Tag; bei langem Praxisnamen entfällt der Gruß – an jedem Tag, damit die Vorschau stimmt
foreach (['Praxis Dr. med. Beate Beispiel', 'Gemeinschaftspraxis Dr. Muster und Beispiel'] as $name) {
    verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => []]]);
    $m = modul($dir, ['PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => $name]))]);
    foreach (['neu' => 'ist am ', 'verlegt' => 'ist jetzt am ', 'absage' => 'am '] as $art => $folgt) {
        $gruss_da = !($art === 'neu' && str_starts_with($name, 'Gemein'));
        foreach (['2027-09-23' => 'Donnerstag, 23. September', '2027-01-18' => 'Montag, 18. Januar'] as $tag => $wort) {
            $t = Nachricht::text($m, ['tag' => $tag, 'uhr' => '10:00', 'hinweis' => $akut, 'art_name' => 'Akuttermin', 'patient' => ['vorname' => 'Karin', 'nachname' => 'Musterfrau']], $art, true);
            check(mb_strlen($t) <= 160 && str_starts_with($t, ($gruss_da ? 'Guten Tag, ' : '') . 'Ihr Termin ' . $folgt . $wort . ' um 10:00 Uhr') && str_ends_with($t, " Ihre $name") && !str_contains($t, '.,'), mb_strlen($t) . ' Zeichen: ' . $t);
        }
    }
}
verbinden($dir, [], [], ['texte' => ['rueck' => 10, 'nennen' => ['name', 'termin']]]);
// Zu lang: erst fällt die Terminart weg, dann der Name; nie abgeschnitten
$alles = modul($dir, ['PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => str_repeat('Praxis ', 9)]))]);
$riesig = Nachricht::text($alles, ['tag' => $heute, 'uhr' => '10:00', 'hinweis' => str_repeat('h', 120), 'art_name' => 'Akuttermin', 'patient' => ['vorname' => str_repeat('V', 60), 'nachname' => str_repeat('N', 60)]], 'neu', true);
check(mb_strlen($riesig) <= 320 && !str_contains($riesig, 'NN') && str_contains($riesig, '(Akuttermin)') && str_contains($riesig, 'hhh Ihre Praxis Praxis'), 'zu lang: ohne Namen, der Rest vollständig');

// ---- Nummer noch nicht beim Patienten: Haken trägt sie ein (bestätigt), danach gilt sie schon für diese SMS
verbinden($dir);
$anlegen(['nummer' => '4713', 'vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburt' => '1980-05-02']);
$pia = ['nummer' => '4713', 'vorname' => 'Pia', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-02'];
$lage = static fn(array $p, string $n): array => Kontakt::lage(Kontakt::eintrag($p), $n);
check($lage($pia, '+4915123456789') == ['eigen' => false, 'anders' => '', 'eintragen' => true, 'marke' => ''], 'lässt sich eintragen: ' . json_encode($lage($pia, '+4915123456789')));
check($lage($pia, '+491715556667')['eintragen'] === false, 'die Nummer eines Heims nicht');
check(($t = $sendeText($pia, '0151 23456789', [])) === "$kurz $gruss" && $gemeldet() === [], 'ohne Haken wird nichts eingetragen: ' . $t);
check(($t = $sendeText($pia, '0151 23456789', [], ['stimmt' => '+4915123456780'])) === "$kurz $gruss" && $gemeldet() === [], 'Haken zu einer anderen Nummer gilt nicht');
$t = $sendeText($pia, '0151 23456789', [], ['stimmt' => '+4915123456789']);
check($lage($pia, '+4915123456789')['eigen'], 'eben bestätigt zählt sofort');
check($lage($pia, '+4915123456780')['anders'] === '+4915123456789', 'und eine dritte Nummer ist dann eine andere');
$g = $gemeldet();
check($t === "$kurz $akut $gruss" && count($g) === 1 && $g[0]['kontakt_bestaetigt'] === true && $g[0]['handy'] === '+4915123456789' && $g[0]['wer'] === 'Carla Muster' && $g[0]['patient']['nummer'] === '4713', 'eingetragen, dann SMS: ' . $t . json_encode($g));
// Genau diese Meldung nimmt die Basis an; ohne die Marke nicht
$schreiben();
check(Verzeichnis::melden(array_diff_key($g[0], ['kontakt_bestaetigt' => 1, 'telefon' => 1]), 'kalender') === 'ungeprueft' && Verzeichnis::melden($g[0], 'kalender') === 'ok' && $lage($pia, '+4915123456789')['eigen'], 'die Basis übernimmt sie');
check($fuer($pia, '0151 23456789', [], ['stimmt' => '+4915123456789']) === 'Termin vergeben.' && $gemeldet() === [], 'steht schon dort: keine Meldung');
$leeren();
// Beim Patienten steht eine andere: nie ersetzen, ohne die gezeigte Warnung keine SMS
$m = $fuer($pia, '0151 23456780', [], ['stimmt' => '+4915123456780']);
check(str_contains($m, 'inzwischen eine andere Handynummer. Sie wurde nicht geändert.') && str_contains($m, 'Keine SMS: Beim Patienten steht eine andere') && !preg_match('/\d{5}|Beispiel/', $m) && $gemeldet() === [] && $auftraege() === [], "nie von selbst ersetzen: $m");
check(str_contains($fuer($pia, '0151 23456780', [], ['anders' => str_repeat('0', 16)]), 'Keine SMS') && $auftraege() === [], 'falsche Marke');
// Dieselbe Nummer liegt unbestätigt zum Eintragen bereit (aus einem Anliegen): Die andere, die beim Patienten steht, bleibt trotzdem sichtbar und wird nicht ersetzt
file_put_contents("$dir/meldungen/x.json", json_encode(['format' => 1, 'patient' => $pia, 'handy' => '+4915123456780']));
check($lage($pia, '+4915123456780')['anders'] === '+4915123456789' && !$lage($pia, '+4915123456780')['eintragen'], 'wartende Meldung verdeckt die hinterlegte nicht: ' . json_encode($lage($pia, '+4915123456780')));
check(str_contains($fuer($pia, '0151 23456780', [], ['stimmt' => '+4915123456780']), 'Sie wurde nicht geändert') && count($gemeldet()) === 1, 'und nichts Neues wird gemeldet');
$leeren();
// Verzeichnis nicht erreichbar: Termin und neutrale SMS gibt es trotzdem
$anlegen(['nummer' => '4714', 'vorname' => 'Tom', 'nachname' => 'Muster', 'geburt' => '1960-06-03']);
$tom = ['nummer' => '4714', 'vorname' => 'Tom', 'nachname' => 'Muster', 'geburtsdatum' => '1960-06-03'];
PraxisherzPatienten::$meldungen = "$dir/weg";
check(($t = $sendeText($tom, '0160 1234567', ['name'], ['stimmt' => '+491601234567'])) === "$kurz $gruss", "Eintragen gescheitert: neutral: $t");
check(str_contains($fuer($tom, '0160 1234567', [], ['stimmt' => '+491601234567']), 'ließ sich nicht beim Patienten eintragen'), 'und das Team erfährt es');
PraxisherzPatienten::$meldungen = "$dir/meldungen";
// Angaben ändern: derselbe Haken
verbinden($dir);
$x = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-18', 'uhr' => '10:30', 'patient' => $tom], 'x')['id'];
check($tun(['aktion' => 'angaben', 'id' => $x, 'handy' => '0160 1234567', 'stimmt' => '+491601234567'])[0] === 'Angaben gespeichert. Handynummer beim Patienten eingetragen.' && count($gemeldet()) === 1, 'Haken unter „Angaben ändern“');
// Von selbst (Arzt fällt aus, Erinnerung): an eine andere als die hinterlegte Nummer nie
$y = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-18', 'uhr' => '10:35', 'patient' => $pia, 'handy' => '0151 23456780'], 'x')['id'];
check(!Kontakt::vonSelbst(Kontakt::sms(Termine::eins($k, $y))) && Kontakt::vonSelbst(Kontakt::sms(Termine::eins($k, $x))), 'von selbst nur ohne Abweichung');
$leeren();
/** „Rückgängig“ einer Zeile, wie sie „Allen absagen“ vor „Arzt fällt aus“ hinterließ */
$alleAb = static function (string $tag, array $ids, bool $sperren = false) use ($k): array {
    $s = $ohne = [];
    $gesperrt = $sperren && Tagessperre::setzen($tag, true, 'x');
    foreach ($ids as $i) { Termine::absagen($k, $i, 'x', null, 'allen abgesagt'); try { $s[] = Nachricht::senden($k, $i, 'absage', 'x', '', false, true); } catch (InvalidArgumentException) { $ohne[] = $i; } }
    Rueckgaengig::merken('carla', 'alle', $ids, $s, $gesperrt ? $tag : '');
    return [count($s), count($ohne)];
};
check($alleAb('2027-01-18', [$x, $y]) === [1, 1] && count($auftraege()) === 1, 'beide abgesagt, eine SMS von selbst');
Speicher::tun("DELETE FROM verlauf WHERE termin IN (SELECT id FROM termine WHERE tag = '2027-01-18')"); foreach (['nachrichten', 'termin_anliegen'] as $tab) Speicher::tun("DELETE FROM $tab WHERE termin IN (SELECT id FROM termine WHERE tag = '2027-01-18')");
Speicher::tun("DELETE FROM termine WHERE tag = '2027-01-18'"); Speicher::tun('DELETE FROM personen WHERE id NOT IN (SELECT person FROM termine)');
$leeren(); Termine::zurueckholen($k, $kid, 'x');

// ---- Mehrere auf einmal: von selbst nur, wo es sicher geht; „Rückgängig“ nimmt Termine, SMS und Sperre zusammen zurück
$leeren();
$ohne = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-15', 'uhr' => '10:05', 'patient' => ['nachname' => 'Beispiel']], 'x')['id'];
$offenAm = static fn(string $tag): int => Speicher::zahl("SELECT COUNT(*) FROM termine WHERE tag = ? AND stand IN ('vorgemerkt', 'gebucht')", [$tag]);
check($alleAb('2027-01-15', [$kid, $ohne]) === [1, 1] && count($auftraege()) === 1, 'eine SMS, einen anrufen');
check($tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0] === '2 Termine wieder eingetragen.' && $auftraege() === [] && $offenAm('2027-01-15') === 2, 'alle zurück');
check(!Tagessperre::gilt('2027-01-15'), 'der Tag blieb offen');
$alleAb('2027-01-15', [$kid, $ohne], true);
check(str_contains(Rueckgaengig::offen($k, 'carla')['text'], 'Die SMS wird') && Tagessperre::gilt('2027-01-15'), 'eine SMS: Einzahl');
Speicher::tun("INSERT INTO rueck(login, aktion, termine, nachrichten, zeit, gesperrt) SELECT 'mehrzahl', aktion, termine, '[1,2]', zeit, '' FROM rueck ORDER BY id DESC LIMIT 1");
check(str_contains(Rueckgaengig::offen($k, 'mehrzahl')['text'], 'Die SMS werden gleich'), 'mehrere SMS: Mehrzahl');
$m = $tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0];
check($m === '2 Termine wieder eingetragen. Der Tag ist wieder offen für neue Termine.' && !Tagessperre::gilt('2027-01-15'), 'Sperre mit zurückgenommen: ' . $m);
// War der Tag schon vorher gesperrt, bleibt er es
$tun(['aktion' => 'tag-sperren', 'tag' => '2027-01-15']);
$alleAb('2027-01-15', [$kid, $ohne], true); $leeren();
$m = $tun(['aktion' => 'rueckgaengig', 'id' => Rueckgaengig::offen($k, 'carla')['id']])[0];
check($m === '1 von 2 Terminen wieder eingetragen. Die SMS ist schon verschickt. Der Termin bleibt deshalb unverändert.' && Tagessperre::gilt('2027-01-15'), 'vorher gesperrt: bleibt: ' . $m);
$tun(['aktion' => 'tag-freigeben', 'tag' => '2027-01-15']);
Termine::zurueckholen($k, $kid, 'x');

// ---- Rechte
$mfa = modul($dir, ['PRAXISHERZ_RECHTE' => 'kalender']);
foreach (['ausfall-eintragen', 'ausfall-rueck', 'zeiten-speichern', 'art-speichern', 'aufbewahrung', 't2med-gesperrt', 'zeitplan-speichern', 'zeitplan-loeschen', 'art-puffer', 'art-knapp', 'anlass-loeschen'] as $x) check(scheitert(fn() => Aktionen::tun($mfa, ['aktion' => $x, 'tag' => $heute], 'carla', 'x'), InvalidArgumentException::class, $x) === 'Dafür fehlt das Recht.', "Recht für $x");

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
