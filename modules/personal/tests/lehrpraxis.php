<?php
declare(strict_types=1);
// Modul personal: Lehrpraxis (Blockpraktikum, Famulatur, PJ) – Zeiträume, Höchstzahl, Sperren, Praxisurlaub, freie Wochen, Archiv, Dokumente. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Dokumente, Lehrpraxis, Personal, Speicher, Unterschrift, Urlaub};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-lehr-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
Lehrpraxis::$heute = '2027-02-10';   // Mittwoch
$pdo = Speicher::pdo();
check((int)$pdo->query('PRAGMA user_version')->fetchColumn() === 27, 'Schema 27');
// Praxisurlaub KW 14 (29.03.–02.04.2027) und ein einzelner Schließtag
foreach (['2027-03-29', '2027-03-30', '2027-03-31', '2027-04-01', '2027-04-02', '2027-05-14'] as $t) $pdo->prepare("INSERT INTO praxistage (datum, art, name) VALUES (?, 'zu', 'Praxisurlaub')")->execute([$t]);
Urlaub::vergessen();

// ---- Personen ----
check(fehler(fn() => Lehrpraxis::personSpeichern(0, ['vorname' => 'Mia', 'nachname' => 'Beispiel', 'art' => 'x'], $erika), 'Art')
    && fehler(fn() => Lehrpraxis::personSpeichern(0, ['vorname' => 'Mia', 'nachname' => 'Beispiel', 'art' => 'block', 'email' => 'kaputt'], $erika), 'E-Mail')
    && fehler(fn() => Lehrpraxis::personSpeichern(0, ['vorname' => 'Mia', 'nachname' => 'Beispiel', 'art' => 'block', 'telefon' => 'abc'], $erika), 'Telefon'), 'Eingaben geprüft');
$mia = Lehrpraxis::personSpeichern(0, ['vorname' => 'Mia', 'nachname' => 'Beispiel', 'art' => 'block', 'uni' => 'Uni Beispielstadt', 'telefon' => '0151 00000000', 'email' => 'mia@example.org'], $erika);
$jonas = Lehrpraxis::personSpeichern(0, ['vorname' => 'Jonas', 'nachname' => 'Muster', 'art' => 'famulatur', 'uni' => 'Uni Musterhausen'], $erika);
check(Lehrpraxis::person($mia)['uni'] === 'Uni Beispielstadt' && Lehrpraxis::person($mia)['zeiten'] === [] && Lehrpraxis::person(999) === null, 'Person angelegt');
check((int)$pdo->query('SELECT COUNT(*) FROM mitarbeiter')->fetchColumn() === 0 && Personal::liste() === [], 'keine Personalakte, nicht im Team');

// ---- Zeiträume: 2 × 1 Woche, Höchstzahl 1 ----
check(Lehrpraxis::max() === 1 && Lehrpraxis::voraus() === 12, 'Vorgaben: 1 gleichzeitig, 12 Monate');
$z1 = Lehrpraxis::zeitraumSpeichern(0, $mia, '01.03.2027', '2027-03-05');
$z2 = Lehrpraxis::zeitraumSpeichern(0, $mia, '2027-05-17', '2027-05-21');
check(count(Lehrpraxis::person($mia)['zeiten']) === 2 && Lehrpraxis::zeitraumText(Lehrpraxis::zeiten($mia)) === '01.–05.03.2027 und 17.–21.05.2027', 'zwei getrennte Wochen: ' . Lehrpraxis::zeitraumText(Lehrpraxis::zeiten($mia)));
check(fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-03-04', '2027-03-26'), 'Schon belegt ab 04.03.2027'), 'höchstens einer gleichzeitig');
check(fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $mia, '2027-03-05', '2027-03-08'), 'schon eingetragen'), 'eigene Überschneidung');
check(fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-03-10', '2027-03-08'), 'vor dem Beginn') && fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-03-06', '2027-03-07'), 'kein Werktag')
    && fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-03-29', '2027-04-02'), 'geschlossen') && fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-01-01', '2027-12-31'), 'höchstens'), 'unsinnige Zeiträume abgelehnt');
// Famulatur über den Praxisurlaub hinweg: erlaubt, mit Hinweis
$p = Lehrpraxis::pruefen('2027-03-08', '2027-04-09');
check($p['sperrt'] === [] && count($p['hinweise']) === 1 && str_contains($p['hinweise'][0], '5 Tage davon ist die Praxis geschlossen'), 'Hinweis auf Praxisurlaub: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
$z3 = Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-03-08', '2027-04-09');
// Ändern prüft ohne sich selbst
check(Lehrpraxis::zeitraumSpeichern($z3, $jonas, '2027-03-08', '2027-04-16') === $z3 && Lehrpraxis::zeiten($jonas)[0]['bis'] === '2027-04-16', 'Zeitraum verlängert');
// Mit Höchstzahl 2 ginge es
Lehrpraxis::einstellungenSpeichern(['lehr_max' => '2', 'lehr_voraus' => '12']);
check(Lehrpraxis::pruefen('2027-03-04', '2027-03-26')['sperrt'] === [], 'bei 2 gleichzeitig frei');
Lehrpraxis::einstellungenSpeichern(['lehr_max' => '1', 'lehr_voraus' => '12']);
check(fehler(fn() => Lehrpraxis::einstellungenSpeichern(['lehr_max' => '0', 'lehr_voraus' => '12']), '1 bis 5') && fehler(fn() => Lehrpraxis::einstellungenSpeichern(['lehr_max' => '1', 'lehr_voraus' => '99']), 'Monate'), 'Einstellungen geprüft');

// ---- Sperre ----
$s = Lehrpraxis::sperreSpeichern('2027-06-07', '2027-06-18', 'Umbau');
check(fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $mia, '2027-06-14', '2027-06-18'), 'Gesperrter Zeitraum ab 14.06.2027 (Umbau)') && count(Lehrpraxis::sperren()) === 1, 'gesperrter Zeitraum');
$b = Lehrpraxis::belegung('2027-03-01', '2027-03-08');
check(count($b) === 6 && $b['2027-03-01']['fest'] === [$mia] && $b['2027-03-08']['fest'] === [$jonas] && !isset($b['2027-03-06']) && Lehrpraxis::belegung('2027-03-29', '2027-03-29')['2027-03-29']['zu'] === 'Praxisurlaub'
    && Lehrpraxis::belegung('2027-06-07', '2027-06-07')['2027-06-07']['sperre'] === 'Umbau', 'Belegung je Werktag');

// ---- Anfrage und freie Wochen ----
$nora = Lehrpraxis::personSpeichern(0, ['vorname' => 'Nora', 'nachname' => 'Test', 'art' => 'block'], $erika);
$za = Lehrpraxis::zeitraumSpeichern(0, $nora, '2027-07-19', '2027-07-23', 'anfrage');
$frei = Lehrpraxis::freieWochen();
check($frei[0] === '2027-02-15' && !in_array('2027-03-01', $frei, true) && !in_array('2027-03-29', $frei, true) && !in_array('2027-04-12', $frei, true) && !in_array('2027-05-10', $frei, true)
    && !in_array('2027-06-07', $frei, true) && !in_array('2027-07-19', $frei, true) && in_array('2027-04-19', $frei, true) && $frei[count($frei) - 1] <= '2028-02-07', 'freie Wochen ohne Belegtes, Urlaub, Sperre, Anfrage: ' . count($frei));
Lehrpraxis::einstellungenSpeichern(['lehr_max' => '1', 'lehr_voraus' => '3']);
$frei = Lehrpraxis::freieWochen();
check($frei[count($frei) - 1] <= '2027-05-03' && count($frei) < 12, 'buchbar nur drei Monate voraus');
Lehrpraxis::einstellungenSpeichern(['lehr_max' => '1', 'lehr_voraus' => '12']);
// Eine Anfrage sperrt das Eintragen nicht, es gibt nur einen Hinweis; bestätigen = Status geplant
check(Lehrpraxis::pruefen('2027-07-19', '2027-07-23')['sperrt'] === [] && str_contains(Lehrpraxis::pruefen('2027-07-19', '2027-07-23')['hinweise'][0], 'Anfrage'), 'Anfrage nur als Hinweis');
Lehrpraxis::zeitraumSpeichern($za, $nora, '2027-07-19', '2027-07-23', 'geplant');
check(Lehrpraxis::zeiten($nora)[0]['status'] === 'geplant' && fehler(fn() => Lehrpraxis::zeitraumSpeichern(0, $jonas, '2027-07-22', '2027-07-30'), 'Schon belegt'), 'Anfrage bestätigt');
Lehrpraxis::zeitraumSpeichern($za, $nora, '2027-07-19', '2027-07-23', 'abgesagt');
check(Lehrpraxis::pruefen('2027-07-19', '2027-07-23') === ['sperrt' => [], 'hinweise' => []], 'abgesagt gibt die Woche frei');

// ---- Liste, geleistet, Archiv ----
$l = Lehrpraxis::liste();
check(array_column($l, 'id') === [$mia, $jonas, $nora] && $l[0]['naechster'] === '2027-03-01', 'aktuelle Liste nach nächstem Zeitraum');
Lehrpraxis::$heute = '2027-03-10';
$l = Lehrpraxis::liste();
check(Lehrpraxis::zeiten($mia)[0]['status'] === 'geleistet' && Lehrpraxis::zeiten($mia)[1]['status'] === 'geplant' && Lehrpraxis::person($mia)['archiv'] === 0 && $l[0]['id'] === $jonas, 'erste Woche geleistet, noch nicht im Archiv');
Lehrpraxis::$heute = '2027-06-01';
check(array_column(Lehrpraxis::liste(), 'id') === [$nora] && array_column(Lehrpraxis::liste(true), 'id') === [$mia, $jonas], 'nach dem letzten Zeitraum im Archiv, neueste zuerst');
$a = Lehrpraxis::liste(true, 'beispielstadt');
check(count($a) === 1 && $a[0]['uni'] === 'Uni Beispielstadt' && $a[0]['telefon'] === '0151 00000000' && $a[0]['email'] === 'mia@example.org' && Lehrpraxis::zeitraumText($a[0]['zeiten']) === '01.–05.03.2027 und 17.–21.05.2027', 'Archiv mit Name, Telefon, E-Mail, Zeitraum, Uni; Suche');
// neuer Zeitraum holt aus dem Archiv zurück
Lehrpraxis::zeitraumSpeichern(0, $mia, '2027-09-06', '2027-09-10');
check(Lehrpraxis::person($mia)['archiv'] === 0, 'neuer Zeitraum: wieder aktuell');
Lehrpraxis::archivieren($nora, true);
check(Lehrpraxis::person($nora)['archiv'] === 1, 'von Hand ins Archiv');

// ---- Dokumente ----
$pdf = "%PDF-1.4\nerfundener Bewertungsbogen\n%%EOF";
check(fehler(fn() => Lehrpraxis::dokumentSpeichern($mia, 'bewertung', 'Bogen.pdf', 'kein PDF', $erika), 'Nur PDF') && fehler(fn() => Lehrpraxis::dokumentSpeichern($mia, 'x', 'Bogen.pdf', $pdf, $erika), 'Art des Dokuments'), 'Dokument geprüft');
$d1 = Lehrpraxis::dokumentSpeichern($mia, 'bewertung', 'C:\\Scans\\Bewertungsbogen.pdf', $pdf, $erika);
$d2 = Lehrpraxis::dokumentSpeichern($mia, 'rechnung', 'Rechnung Blockpraktikum.pdf', "%PDF-1.4\nerfundene Rechnung\n%%EOF", $erika);
$d3 = Lehrpraxis::dokumentSpeichern($jonas, 'bewertung', 'Bogen.pdf', $pdf, $erika);
$dl = Lehrpraxis::dokumente($mia);
check(count($dl) === 2 && in_array('Bewertungsbogen', array_column($dl, 'titel'), true) && Lehrpraxis::dokument($d1)['person'] === $mia && is_file(Lehrpraxis::dokument($d1)['pfad'])
    && (fileperms(Lehrpraxis::dokument($d1)['pfad']) & 0777) === 0600 && str_starts_with(Lehrpraxis::dokument($d1)['pfad'], Speicher::$data . '/lehrpraxis/'), 'Dokumente abgelegt');
$pfad = Lehrpraxis::dokument($d1)['pfad'];
Lehrpraxis::dokumentLoeschen($d1);
check(is_file($pfad) && Lehrpraxis::dokument($d1) === null, 'gleiche Datei bei anderer Person bleibt');
Lehrpraxis::personLoeschen($jonas);
check(!is_file($pfad) && Lehrpraxis::person($jonas) === null && (int)$pdo->query('SELECT COUNT(*) FROM lehr_zeiten WHERE person = ' . $jonas)->fetchColumn() === 0 && count(Lehrpraxis::dokumente($mia)) === 1, 'Person gelöscht mit Zeiträumen und Dokumenten');
Lehrpraxis::sperreLoeschen($s);
check(Lehrpraxis::sperren() === [], 'Sperre entfernt');

// ---- Antwortschreiben bei Zusage ----
Lehrpraxis::$heute = '2027-08-01';
$z = Lehrpraxis::zusage(Lehrpraxis::person($mia), 'Praxis Dr. Beispiel');
// Die Mails duzen; ein früher unverändert gespeicherter Text mit „Sie“ weicht dem neuen, ein eigener bleibt (Datenbank 26).
check(!preg_match('/\b(Sie|Ihnen|Ihre?n?)\b/u', Lehrpraxis::EINGANG_TEXT . Lehrpraxis::EINGANG_BETREFF . Lehrpraxis::ZUSAGE_TEXT), 'Mails duzen');
Speicher::einstellen('lehr_eingang_text', Lehrpraxis::EINGANG_TEXT_SIE); Speicher::einstellen('lehr_zusage_text', 'Eigener Text für Sie');
$pdo->exec('PRAGMA user_version = 25'); Speicher::zuruecksetzen(); $pdo = Speicher::pdo();
check(Lehrpraxis::eingangVorlage()['text'] === Lehrpraxis::EINGANG_TEXT && Lehrpraxis::zusageVorlage()['text'] === 'Eigener Text für Sie', 'Umstellung auf Du nur bei unverändertem Text');
$pdo->exec("DELETE FROM einstellungen WHERE name = 'lehr_zusage_text'"); Speicher::zuruecksetzen(); $pdo = Speicher::pdo();
check(array_keys(\PraxisherzPersonal\Textvorlagen::mitgeliefert('mail:lehr_zusage')) === ['standard', 'sie'], 'Fassung mit Sie als zweite Vorlage');
check($z['betreff'] === 'Zusage: Blockpraktikum in der Praxis Dr. Beispiel' && str_contains($z['text'], 'Hallo Mia,') && str_contains($z['text'], "\n06.–10.09.2027\n") && !str_contains($z['text'], '01.–05.03.2027') && !str_contains($z['text'], '{'), 'Zusage ausgefüllt, nur kommende Zeiträume');
Lehrpraxis::zusageVorlageSpeichern('Ihr {art}', "Hallo {vorname},\nbis bald: {zeitraum}");
check(Lehrpraxis::zusage(Lehrpraxis::person($mia), '')['text'] === "Hallo Mia,\nbis bald: 06.–10.09.2027" && fehler(fn() => Lehrpraxis::zusageVorlageSpeichern('', 'x'), 'Betreff') && fehler(fn() => Lehrpraxis::zusageVorlageSpeichern('x', str_repeat('a', 6001)), 'Text'), 'eigene Vorlage');
Lehrpraxis::zusageGemerkt($mia, $erika);
check((int)Lehrpraxis::person($mia)['zusage'] > 0 && Lehrpraxis::person($mia)['zusage_name'] === 'Dr. med. Erika Beispiel', 'Zusage vermerkt');

// ---- Anmeldung über den Fragebogen: freie Wochen hin, Anmeldung zurück ----
Lehrpraxis::$heute = '2027-08-02';
Lehrpraxis::$austausch = "$dir/fragebogen_personal";
Lehrpraxis::wochenMelden();
check(!is_dir(Lehrpraxis::$austausch) && !Lehrpraxis::fragebogenDa() && Lehrpraxis::anmeldungenUebernehmen() === 0, 'ohne Modul Fragebogen geschieht nichts');
mkdir(Lehrpraxis::$austausch . '/anmeldung', 0770, true);
Lehrpraxis::wochenMelden();
$fw = json_decode(file_get_contents(Lehrpraxis::$austausch . '/freie-wochen.json'), true);
check($fw['format'] === 1 && $fw['wochen'] === Lehrpraxis::freieWochen() && !in_array('2027-09-06', $fw['wochen'], true) && in_array('2027-10-04', $fw['wochen'], true)
    && !str_contains(file_get_contents(Lehrpraxis::$austausch . '/freie-wochen.json'), 'Mia'), 'freie Wochen ohne Namen gemeldet');
file_put_contents(Lehrpraxis::$austausch . '/anmeldung/' . str_repeat('a', 16) . '.json', json_encode(['format' => 1, 'name' => 'Lea Marie Probe', 'art' => 'famulatur', 'uni' => 'Universität Beispielstadt', 'semester' => '7',
    'telefon' => '0151 00000003', 'email' => 'lea@example.org', 'wochen' => ['2027-10-04', '2027-10-11', '2027-11-08', '2027-09-06'], 'notiz' => 'Vorerfahrung im Rettungsdienst', 'adresse' => "Musterweg 1\r\n12345 Beispielstadt\x07"]));
file_put_contents(Lehrpraxis::$austausch . '/anmeldung/unsinn.json', '{}');
check(Lehrpraxis::anmeldungenUebernehmen() === 1 && glob(Lehrpraxis::$austausch . '/anmeldung/*') === [] && Lehrpraxis::anfragen() === 1, 'Anmeldung übernommen, Dateien gelöscht');
$lea = (int)$pdo->query("SELECT id FROM lehr_personen WHERE nachname = 'Probe'")->fetchColumn();
$lp = Lehrpraxis::person($lea);
check($lp['adresse'] === "Musterweg 1\n12345 Beispielstadt", 'Anschrift übernommen (Zeilen bleiben, Steuerzeichen nicht): ' . json_encode($lp['adresse']));
check($lp['vorname'] === 'Lea Marie' && $lp['art'] === 'famulatur' && $lp['email'] === 'lea@example.org' && array_map(fn($z) => [$z['von'], $z['bis'], $z['status']], $lp['zeiten']) === [['2027-10-04', '2027-10-15', 'anfrage'], ['2027-11-08', '2027-11-12', 'anfrage']]
    && str_contains($lp['notiz'], 'Semester: 7') && str_contains($lp['notiz'], 'Rettungsdienst') && str_contains($lp['notiz'], 'Wunsch 06.–10.09.2027 nicht eingetragen: Schon belegt'), 'Wochen zu Zeiträumen, belegter Wunsch in der Notiz: ' . json_encode($lp['zeiten']) . $lp['notiz']);
check(!in_array('2027-10-04', json_decode(file_get_contents(Lehrpraxis::$austausch . '/freie-wochen.json'), true)['wochen'], true), 'angefragte Wochen sind nicht mehr frei');

// ---- Schweigepflicht und Datenschutz am Pad (Modul Signatur): Auftrag hin, PDF zurück in die Akte ----
Unterschrift::$austausch = "$dir/personal_signatur";
check(!Unterschrift::da() && Unterschrift::einsammeln() === 0, 'ohne Modul Signatur geschieht nichts');
$ohne = false;
try { Unterschrift::auftrag('lehr:' . $mia); } catch (InvalidArgumentException) { $ohne = true; }
check($ohne, 'Auftrag ohne Signatur abgelehnt');
mkdir(Unterschrift::$austausch, 0770);
$ben = Personal::speichern(0, ['vorname' => 'Ben', 'nachname' => 'Beispiel', 'art' => 'mfa'], [], $erika);
$k1 = Unterschrift::auftrag('lehr:' . $mia);
$k2 = Unterschrift::auftrag('ma:' . $ben);
$a1 = json_decode(file_get_contents(Unterschrift::$austausch . "/auftrag/$k1.json"), true);
check($a1['name'] === 'Mia Beispiel' && $a1['kennung'] === $k1 && !isset($a1['ziel']) && (fileperms(Unterschrift::$austausch . "/auftrag/$k1.json") & 0777) === 0660, 'Auftrag mit Namen, ohne Ziel, 0660');
check(Unterschrift::wartet('lehr:' . $mia) && Unterschrift::wartet('ma:' . $ben) && !Unterschrift::wartet('ma:999'), 'Unterschrift wartet');
// Kennung nur aus Ziffern: PHP führt sie als Zahlenschlüssel, der Auftrag darf trotzdem nicht verloren gehen
$vorZ = Speicher::einstellung('sig_auftraege', '');
Speicher::einstellen('sig_auftraege', json_encode(['1234567890123456' => ['ziel' => 'ma:' . $ben, 'zeit' => time()]]));
check(Unterschrift::wartet('ma:' . $ben), 'Kennung nur aus Ziffern wird erkannt');
Speicher::einstellen('sig_auftraege', $vorZ);
foreach (['lehr:0', 'ma:999', 'x:1', 'lehr:1/../2'] as $falsch) {
    $f = false;
    try { Unterschrift::auftrag($falsch); } catch (InvalidArgumentException) { $f = true; }
    check($f, 'falsches Ziel abgelehnt: ' . $falsch);
}
mkdir(Unterschrift::$austausch . '/fertig', 0770);
$fertig = static function (string $k, string $titel = 'Schweigepflicht und Datenschutz (Team und Praktikum)'): void {
    file_put_contents(Unterschrift::$austausch . "/fertig/$k.pdf", '%PDF-1.4 erfunden ' . $k);
    file_put_contents(Unterschrift::$austausch . "/fertig/$k.json", json_encode(['format' => 1, 'kennung' => $k, 'titel' => $titel, 'zeit' => 1795000000]));
};
$fertig($k1);
$fertig($k2);
$fertig('ffffffffffffffff');   // nie beauftragt: wird verworfen
$vorher = count(Lehrpraxis::dokumente($mia));
check(Unterschrift::einsammeln() === 2, 'zwei PDFs übernommen');
$dl = Lehrpraxis::dokumente($mia);
$neuD = $dl[0];
check(count($dl) === $vorher + 1 && $neuD['kategorie'] === 'datenschutz' && str_contains($neuD['titel'], '(unterschrieben 18.11.2026)') && $neuD['name'] === 'Unterschriftenpad', 'Lehrpraxis: PDF bei der Person');
$md = Dokumente::liste($ben);
check(count($md) === 1 && $md[0]['kategorie'] === 'erklaerung', 'Personalakte: PDF unter Erklärungen');
check(glob(Unterschrift::$austausch . '/fertig/*') === [] && !Unterschrift::wartet('lehr:' . $mia), 'Austauschordner leer, nichts wartet mehr');
$fertig($k1);
check(Unterschrift::einsammeln() === 0, 'dieselbe Kennung kein zweites Mal');

echo "personal: Lehrpraxis in Ordnung\n";
