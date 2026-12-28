<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Erstvorstellung mit einem Klick, Fragebogen je Terminart (von selbst, neutral, Gründe, Absage, spätere Zuordnung), Erst- und Zweitbesuch im Quartal, Versicherungsart laut Patient.
// Das Modul Fragebogen und die Homepage sind nachgestellt. Es wird nichts verschickt. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, AnlassAnsicht, Anliegen, Ansicht, ArtenListe, Besuch, BesuchAnsicht, Erstvorstellung, Frei, Klaeren, Oeffnung, Online, OnlineArten, Pflege, Regeln, RegelnAktionen, RegelnAnsicht, Speicher, TagAnsicht, Terminarten, Terminbogen, Termine, VergebenAnsicht, Zeit};

$dir = einrichten();
foreach (['homepage', 'patienten', 'meldungen', 'austausch', 'bogen', 'bogen/antworten'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Terminbogen::$austausch = "$dir/bogen"; Online::$austausch = "$dir/homepage";
verbinden($dir, [], [], ['texte' => ['rueck' => 0, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
$pat = static function (array $p): void { Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); Verzeichnis::speichern(0, $p, 'patient'); Verzeichnis::zuruecksetzen(); };
$pat(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678']);
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$paar = sodium_crypto_box_keypair();
$liste = static fn(array $kann = ['neutral', 'aenderungen']) => file_put_contents("$dir/bogen/kurzboegen.json", json_encode(['format' => 1, 'zeit' => time(), 'schluessel' => base64_encode(sodium_crypto_box_publickey($paar)), 'boegen' => [['id' => 7, 'titel' => 'Aufnahmebogen', 'symbol' => 'dokument', 'ab' => 18], ['id' => 8, 'titel' => 'Vor der Blutabnahme', 'symbol' => 'dokument', 'ab' => 0], ['id' => 9, 'titel' => 'Aufnahmebogen Vertretung', 'symbol' => 'dokument', 'ab' => 0]]] + ($kann ? ['kann' => $kann] : [])));
$klar = static fn(string $datei): array => (array)json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)json_decode((string)file_get_contents($datei), true)['box']), $paar), true);
/** Aufträge bzw. Änderungen im Austauschordner, danach leer (das Modul Fragebogen hat sie geholt) */
$holt = static function (string $ordner = 'auftraege') use ($dir, $klar): array { $o = []; foreach (glob("$dir/bogen/$ordner/*.json") ?: [] as $f) { $o[] = $klar($f); unlink($f); } return $o; };
$stand = static fn(int $id): string => (string)AnlassAnsicht::boegen($k, (array)Termine::eins($k, $id));
$letzter = static fn(): int => Speicher::zahl('SELECT MAX(id) FROM termine');
$liste();

// ---- Ein Klick: Erstvorstellung mit Aufnahmebogen, aber noch nirgends buchbar
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
check(str_contains(BesuchAnsicht::vorschlag(), 'mit „Aufnahmebogen“') && str_contains(BesuchAnsicht::vorschlag(), '30 Minuten'), 'Vorschlag');
$m = $tun(['aktion' => 'erstvorstellung']);
$erst = (string)Speicher::zeile('SELECT kennung FROM terminarten WHERE neu = 1')['kennung']; $a = Terminarten::eine($erst);
check([$a['name'], (int)$a['dauer'], (int)$a['online'], (int)$a['telefon'], (int)$a['bogen'], $a['bogen_titel'], (int)$a['bogen_auto']] === ['Erstvorstellung', 30, 0, 0, 7, 'Aufnahmebogen', 0] && str_contains($m[1], $erst) && str_contains($m[1], 'wann'), 'angelegt: ' . json_encode([$a, $m]));
check(BesuchAnsicht::vorschlag() === '' && scheitert(fn() => $tun(['aktion' => 'erstvorstellung']), InvalidArgumentException::class, 'nur einmal') !== '', 'nur einmal');
$html = ArtenListe::html($k, Terminarten::liste(false), '');
check(str_contains($html, 'Fragebogen geht mit') && preg_match('/data-auto.*<option value="7" selected>Aufnahmebogen/s', $html) === 1 && str_contains($html, 'nur auf Klick'), 'Spalte: ' . $html);
// Umbenannt bleibt sie die für neue Patienten
Terminarten::speichern($k, $erst, ['name' => 'Neuaufnahme']); check(!Erstvorstellung::fehlt(), 'die Eigenschaft zählt, nicht der Name');
scheitert(fn() => $tun(['aktion' => 'art-bogen', 'art' => $erst, 'bogen' => '99']), InvalidArgumentException::class, 'unbekannter Bogen');
$tun(['aktion' => 'art-bogen', 'art' => $erst, 'auto' => '1']); check((int)Terminarten::eine($erst)['bogen_auto'] === 1 && str_contains(ArtenListe::html($k, Terminarten::liste(false), ''), 'Diese SMS nennt nur Ihre Praxis'), 'von selbst');

// ---- Online: neue Patientin bucht, der Aufnahmebogen geht neutral an die Nummer, die sie eintippt
$wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'plugin' => '0.22.0'];
Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '0', 'vorlauf_min' => '15', 'homepage_anteil' => '50', 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'Dr. Beispiel');
Terminarten::zeitenSpeichern($k, $erst, ['do' => '8-12']);
$runde = static function () use ($k): void { bote(); Online::schritt($k); bote(); Online::schritt($k); };
$runde(); OnlineArten::speichern($k, $erst, ['online' => 'alle', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '67', 'gesperrt' => '1'], 'x'); $runde();
$nr = (int)Terminarten::eine($erst)['nr'];
$x = array_column(soll()['arten'], null, 'nr')[$nr];
check($x['neu'] === true && $x['bogen'] === true && !isset($x['besuch']) && !isset($x['versicherung']), 'soll.json: ' . json_encode(array_diff_key($x, ['angebot' => 1])));
$online = static function (array $mehr) use ($runde, $k, $letzter, $nr): int { $z = zeitenVon($nr)[0]; bucht(substr($z, 11), $mehr + ['anlaesse' => [], 'au' => null, 'beratung' => false, 'text' => ''], substr($z, 0, 10)); Online::schritt($k); $runde(); return $letzter(); };
$id = $online(['vorname' => 'Nina', 'nachname' => 'Neumann', 'geburtsdatum' => '1988-03-05', 'handy' => '+491715550101', 'besuch' => 'nein', 'versicherung' => 'gesetzlich']);
$t = Termine::eins($k, $id); $b = $holt();
check($t['terminart'] === $erst && Klaeren::offen() === [], 'kein Klärfall: ' . json_encode(Klaeren::offen()));
check(count($b) === 1 && $b[0]['neutral'] === true && $b[0]['bogen'] === 7 && $b[0]['telefon'] === '+491715550101' && $b[0]['geschlecht'] === '' && $b[0]['nummer'] === '', 'Aufnahmebogen: ' . json_encode($b));
check(Besuch::laut($t) === ['Erstbesuch, laut Patient', 'gesetzlich, laut Patient'] && str_contains(BesuchAnsicht::neu($t), 'Neuer Patient, bitte in T2med anlegen') && !str_contains(BesuchAnsicht::neu($t), 'patient-zuordnen'), 'Team: ' . BesuchAnsicht::neu($t));
Terminbogen::nachholen($k, true); check($holt() === [], 'nie zweimal');
// Die Antworten stehen am Termin
$auftrag = $b[0]['auftrag']; $pub = (string)base64_decode((string)file_get_contents("$dir/bogen/antwort-schluessel"));
$antwort = static function (string $auftrag, string $kennung, array $d) use ($dir, $pub): void { file_put_contents("$dir/bogen/antworten/$auftrag-" . bin2hex(random_bytes(3)) . '.json.enc', base64_encode(sodium_crypto_box_seal((string)json_encode($d + ['format' => 1, 'auftrag' => $auftrag, 'anliegen' => $kennung, 'zeit' => time()]), $pub))); };
$kennung = static fn(int $id): string => (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung'];
$antwort($auftrag, $kennung($id), ['stand' => 'da', 'titel' => 'Aufnahmebogen', 'einladung' => 'abcdefghijklmnopqrstuv', 'zeilen' => [['frage' => 'Vorerkrankungen', 'text' => 'keine bekannt']]]);
Terminbogen::einsammeln($k); check(str_contains($stand($id), 'keine bekannt'), 'Antworten am Termin: ' . $stand($id));
// In T2med angelegt und eingelesen: ein Klick ordnet Termin und Fragebogen zu
$pat(['nummer' => '0815', 'vorname' => 'Nina', 'nachname' => 'Neumann', 'geburt' => '1988-03-05', 'handy' => '']);
check(str_contains($html = BesuchAnsicht::neu(Termine::eins($k, $id)), 'schon Patient') && str_contains($html, 'patient-zuordnen'), $html);
scheitert(fn() => $tun(['aktion' => 'patient-zuordnen', 'id' => (string)$id, 'nummer' => '4711']), InvalidArgumentException::class, 'andere Nummer');
$tun(['aktion' => 'patient-zuordnen', 'id' => (string)$id, 'nummer' => ltrim('0815', '0')]);
$z = $holt('aenderungen');
check(Termine::eins($k, $id)['patient']['nummer'] !== '' && count($z) === 1 && [$z[0]['art'], $z[0]['nummer'], $z[0]['einladung'], $z[0]['geburtsdatum']] === ['patient', '815', 'abcdefghijklmnopqrstuv', '1988-03-05'], 'Zuordnung gemeldet: ' . json_encode($z));
check(str_contains($stand($id), 'keine bekannt') && str_contains(TagAnsicht::seite($k, Termine::eins($k, $id)['tag']), 'laut Patient'), 'Antworten bleiben, auch in der Tagesliste');

// ---- Von außen gleich: Auch wer schon Patient ist (anderes Handy, dasselbe Handy, möchte keine SMS), bekommt genau diese SMS
foreach ([['handy' => '+491715550102'], ['handy' => '+491712345678']] as $i => $h) {
    $id = $online($h + ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'besuch' => 'nein']); $b = $holt();
    check(count($b) === 1 && $b[0]['neutral'] === true && $b[0]['geschlecht'] === '' && $b[0]['telefon'] === $h['handy'], "bekannt $i: " . json_encode($b));
    check(array_column(Klaeren::offen(), 'grund') !== ['unbekannt'] && str_contains(BesuchAnsicht::neu(Termine::eins($k, $id)), 'schon Patient'), 'Team sieht: schon Patient');
    if ($i) continue;
    // Absage: Der verschickte Link gilt danach nicht mehr
    Termine::absagen($k, $id, 'x'); Terminbogen::nachholen($k); $z = $holt('aenderungen');
    check(count($z) === 1 && $z[0]['art'] === 'zurueck' && $z[0]['auftrag'] === $b[0]['auftrag'], 'Absage gemeldet: ' . json_encode($z));
    Terminbogen::nachholen($k); check($holt('aenderungen') === [], 'einmal gemeldet');
}
// Derselbe Mensch mit derselben Nummer noch einmal: nicht noch ein Fragebogen, der Grund steht am Termin
$id = $online(['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'handy' => '+491712345678']);
check($holt() === [] && str_contains($stand($id), 'in den letzten 30 Tagen') && str_contains($stand($id), 'Fragebogen schicken</button>'), $stand($id));
$tun(['aktion' => 'bogen-schicken', 'id' => (string)$id]); check(count($holt()) === 1 && !str_contains($stand($id), 'noch nicht verschickt'), 'mit Klick geht er doch');
// Ein älteres Modul Fragebogen kann das nicht: nichts geht hinaus, der Grund steht da; nach dem Update holt es die Pflege nach
$liste([]); $id = $online(['vorname' => 'Olga', 'nachname' => 'Offen', 'geburtsdatum' => '1990-01-02', 'handy' => '+491715550103']);
check($holt() === [] && str_contains($stand($id), 'Bitte das Modul Fragebogen aktualisieren.'), $stand($id));
$liste(); Terminbogen::nachholen($k); check($holt() === [], 'nicht bei jedem Klick'); Pflege::lauf($k); check(count($holt()) === 1, 'stündlich nachgeholt');
// Zu jung für den Bogen
$id = $online(['vorname' => 'Kim', 'nachname' => 'Klein', 'geburtsdatum' => '2015-01-02', 'handy' => '+491715550104']);
check($holt() === [] && str_contains($stand($id), 'ab 18'), $stand($id));
$n = Termine::verlegen($k, $id, ['beginn' => Frei::naechste($erst, Oeffnung::paket($k), 1)[0]['beginn']], 'x')['id']; check(str_contains($stand($n), 'ab 18') && Speicher::zahl('SELECT COUNT(*) FROM bogen_faellig WHERE termin = ?', [$id]) === 0, 'Verlegen nimmt den Grund mit');
Termine::absagen($k, $n, 'x'); check(Speicher::zahl('SELECT COUNT(*) FROM bogen_faellig') === 0, 'abgesagt: nichts mehr offen');
Termine::zurueckholen($k, $n, 'x'); check(Speicher::zahl('SELECT COUNT(*) FROM bogen_faellig WHERE termin = ?', [$n]) === 1, 'gilt wieder: wieder vorgemerkt'); Termine::absagen($k, $n, 'x');

// ---- Team: Haken vorgewählt, ohne Haken nichts; der Bogen des Anlasses geht vor
$blut = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10]); Terminarten::zeitenSpeichern($k, $blut, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-9'));
$tun(['aktion' => 'art-bogen', 'art' => $blut, 'bogen' => '8']);
check(preg_match('/name="bogen" value="1" form="kal-form">/', AnlassAnsicht::haken($k, Terminarten::eine($blut), 0)) === 1, 'ohne „von selbst“ nicht vorgewählt');
$tun(['aktion' => 'art-bogen', 'art' => $blut, 'auto' => '1']);
check(str_contains(AnlassAnsicht::haken($k, Terminarten::eine($blut), 0), 'form="kal-form" checked>'), 'vorgewählt');
$vergeben = static function (string $uhr, array $mehr) use ($tun, $blut, $letzter): int { $tun($mehr + ['aktion' => 'vergeben', 'terminart' => $blut, 'beginn' => (string)uhr('2027-01-20', $uhr), 'patient' => MAX, 'handy' => '0171 2345678', 'bogen_frage' => '1', 'zweiter' => '1']); return $letzter(); };
$vergeben('08:00', []); check($holt() === [], 'Haken weg: nichts');
$id = $vergeben('08:10', ['bogen' => '1']); $b = $holt(); check(count($b) === 1 && !isset($b[0]['neutral']) && $b[0]['bogen'] === 8, 'Team: ' . json_encode($b));
$tun(['aktion' => 'anlass-speichern', 'aktiv' => '1', 'symbol' => 'person', 'pos' => '50', 'name' => 'Vor der Reise', 'terminart' => $blut, 'dauer' => '', 'bogen' => '9', 'woerter' => 'Reise']); $anlass = Speicher::zahl('SELECT MAX(id) FROM anliegen');
$vergeben('08:20', ['bogen' => '1', 'anliegen' => [(string)$anlass]]); $b = $holt(); check(count($b) === 1 && $b[0]['bogen'] === 9, 'der des Anlasses, nie beide: ' . json_encode($b));
// Telefonmenü und Reihe gehen denselben Weg
$id = (int)Termine::vergeben($k, ['terminart' => $blut, 'beginn' => uhr('2027-03-03', '08:00'), 'patient' => ['nachname' => 'Rita', 'vorname' => 'Ruf', 'geburtsdatum' => '1980-02-02'], 'handy' => '0171 5550177'], 'x')['id'];
Terminbogen::nachholen($k); $b = $holt(); check(count($b) === 1 && $b[0]['neutral'] === true, 'nicht hinterlegte Nummer: neutral ' . json_encode($b));
// Andere Terminart online: nur an eine hinterlegte Nummer, gleich ob es den Patienten hier gibt
$runde(); OnlineArten::speichern($k, $blut, ['online' => 'alle', 'vorlauf_tage' => '28', 'vorlauf_min' => '1440', 'homepage_anteil' => '67', 'gesperrt' => '1'], 'x'); $runde();
$bnr = (int)Terminarten::eine($blut)['nr'];
foreach ([['vorname' => 'Uta', 'nachname' => 'Unbekannt', 'geburtsdatum' => '1981-01-01', 'handy' => '+491715550111'], ['vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'handy' => '+491715550112']] as $w) {
    $z = zeitenVon($bnr)[0]; bucht(substr($z, 11), $w + ['anlaesse' => [], 'au' => null, 'beratung' => false, 'text' => ''], substr($z, 0, 10)); Online::schritt($k); $runde();
    check($holt() === [] && str_contains($stand($letzter()), 'selbst eingetippt'), $w['nachname'] . ': ' . $stand($letzter()));
}
// Kurz vorher geht keiner mehr von selbst
$heute = (int)Termine::vergeben($k, ['terminart' => $blut, 'beginn' => uhr('2027-01-12', '10:00'), 'patient' => ['nachname' => 'Eilig', 'vorname' => 'Eva', 'geburtsdatum' => '1980-02-03'], 'handy' => '0171 5550178', 'schon' => '1', 'einschieben' => '1', 'trotz' => 'x'], 'x')['id'];
Terminbogen::nachholen($k); check($holt() === [] && str_contains($stand($heute), 'weniger als zwei Stunden'), $stand($heute));

// ---- Erst- und Zweitbesuch: ein Quartal weiter zählt neu; dringende Terminarten sind ausgenommen
Regeln::speichern($blut, ['besuch' => 'zweit', 'zweit' => 'tage', 'zweit_tage' => '14', 'zweit_wen' => 'gesetzlich', 'versicherung' => ['gesetzlich', 'hzv']]);
$b = Terminarten::eine($blut); $h = '2027-01-12';
check([$b['besuch'], (int)$b['zweit_ab'], $b['zweit_wen']] === ['zweit', 14, 'gesetzlich'] && Besuch::fuerHomepage($b) === ['besuch' => 'zweit', 'zweit_ab' => 14, 'zweit_wen' => 'gesetzlich', 'versicherung' => 'gesetzlich'], json_encode(Besuch::fuerHomepage($b)));
foreach (json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/homepage/tests/besuch-beispiel.json'), true)['faelle'] as $f) {
    $x = ['kennung' => 'x', 'dringend' => 0, 'besuch' => $f['art']['besuch'] ?? '', 'zweit_ab' => $f['art']['zweit_ab'] ?? 0, 'zweit_wen' => $f['art']['zweit_wen'] ?? '', 'fuer_wen' => json_encode(['versicherung' => array_filter([$f['art']['versicherung'] ?? ''])])];
    check(Besuch::hindernis($x, $f['tag'], $f['war'], $f['vers'], $f['heute']) === $f['hindernis'], 'wie im Browser: ' . json_encode($f));
}
foreach ([['2027-01-20', true, 'gesetzlich', 'abstand'], ['2027-01-26', true, 'gesetzlich', ''], ['2027-01-20', true, 'privat', 'versicherung'], ['2027-01-20', true, '', ''], ['2027-01-20', false, 'gesetzlich', 'besuch'], ['2027-04-01', true, 'gesetzlich', 'besuch'], ['2027-01-20', null, '', '']] as $i => [$tag, $war, $v, $soll]) check(Besuch::hindernis($b, $tag, $war, $v, $h) === $soll, "Fall $i: " . Besuch::hindernis($b, $tag, $war, $v, $h));
Regeln::speichern($blut, ['besuch' => '', 'zweit' => 'quartal', 'zweit_tage' => '', 'zweit_wen' => '']); $b = Terminarten::eine($blut);
check(Besuch::fruehestens($b, '', $h) === '2027-04-01' && Besuch::hindernis($b, '2027-03-31', true, '', $h) === 'abstand' && Besuch::hindernis($b, '2027-04-01', true, '', $h) === '' && Besuch::fruehestens(['zweit_ab' => 90] + $b, '', '2027-03-20') === '2027-04-01', 'nächstes Quartal');
check(Besuch::fuerHomepage(['zweit_ab' => 14, 'besuch' => 'erst'] + Terminarten::eine('akut')) === [] && Besuch::hindernis(['besuch' => 'erst'] + Terminarten::eine('akut'), $h, true, 'privat', $h) === '', 'Akut nie');
foreach ([['zweit' => 'tage', 'zweit_tage' => '91'], ['zweit' => 'x'], ['besuch' => 'x'], ['zweit_wen' => 'x', 'zweit' => 'quartal'], ['neu' => '1', 'bekannt' => '1']] as $f) scheitert(fn() => Regeln::speichern($blut, $f + ['besuch' => '', 'zweit' => '', 'zweit_wen' => '']), InvalidArgumentException::class, json_encode($f));
check(str_contains(RegelnAnsicht::art($b), 'nächsten Quartal') && str_contains(RegelnAnsicht::art($b), 'mit Ihrer KV'), 'Einstellungen');
// Verletzt eine Buchung die eigene Angabe, wird niemand abgewiesen: Das Team sieht es
$o = Besuch::hinweise($k, $b, ['nachname' => 'Neu', 'vorname' => 'Nils', 'geburtsdatum' => '1990-01-01', 'nummer' => ''], '2027-01-20', 0, Besuch::angabe(['besuch' => 'ja', 'versicherung' => 'privat'], $h), $h);
check(count($o) === 1 && str_contains($o[0], 'Zweitbesuch laut Patient') && str_contains($o[0], 'erst ab'), json_encode($o, JSON_UNESCAPED_UNICODE));
check(Besuch::angabe(['besuch' => 'x', 'versicherung' => 'hzv'], $h) === [] && Besuch::angabe([], $h) === [], 'nur bekannte Werte; ein älteres Plugin schickt nichts');
// Team: Besuche zählt der Kalender, vorgeschlagen wird der spätere Beginn
$war = (int)Termine::vergeben($k, ['terminart' => 'akut', 'beginn' => uhr('2027-01-12', '10:30'), 'patient' => MAX, 'zweiter' => '1', 'einschieben' => '1', 'trotz' => 'x'], 'x')['id'];
check(Besuch::schon($k, MAX, $h) === 0, 'gebucht ist noch kein Besuch'); Speicher::tun("UPDATE termine SET stand = 'da' WHERE id = ?", [$war]);
$s = VergebenAnsicht::auskunft($k, MAX, '', $blut)['besuch']; check($s['schon'] === 1 && $s['satz'] === 'Schon 1 Besuch in diesem Quartal.' && $s['wunsch'] === 'ab 01.04.2027', json_encode($s));
check(PraxisherzKalender\Wunsch::lesen($s['wunsch']) !== null && Besuch::schon($k, MAX, '2027-04-02') === 0, 'Wunschzeit versteht der Kalender');
$html = VergebenAnsicht::vergeben($k, $blut, 0, ''); check(str_contains($html, 'data-kal-filterzeile') && str_contains($html, 'data-kal-besuch'), 'Filter');
$tun(['aktion' => 'vergeben', 'terminart' => $blut, 'beginn' => (string)uhr('2027-01-21', '08:00'), 'patient' => MAX, 'zweiter' => '1']); check(Termine::eins($k, $letzter())['tag'] === '2027-01-21', 'gesperrt wird nichts');
Regeln::speichern($blut, ['besuch' => '', 'zweit' => '', 'zweit_wen' => '']);
check(VergebenAnsicht::auskunft($k, MAX, '', $blut)['besuch'] === null && !str_contains(VergebenAnsicht::vergeben($k, $blut, 0, ''), 'data-kal-filterzeile'), 'wer nichts einstellt, sieht nichts davon');
echo "Kalender: Erstvorstellung, Fragebogen je Terminart, Erst- und Zweitbesuch, Versicherung laut Patient in Ordnung.\n";
