<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Blutabnahme mit Zusatzwerten: Terminart anlegen (aus, ohne Buchung durch Patienten), Antwort aus dem Fragebogen als Wunsch am Termin; verlegen, zurück, absagen, anderer Patient, löschen; zwei Praxistage vorher
// „noch etwas ergänzen“ nur mit Zustimmung. Das Modul Fragebogen ist nachgestellt, es wird nichts verschickt. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Aktionen, Ansicht, Anliegen, Blutabnahme, Einladung, LaborAnsicht, Laborwunsch, Nachricht, Pflege, Speicher, TagAnsicht, Terminarten, Terminbogen, Termine, Zeit};

$dir = einrichten();
foreach (['patienten', 'meldungen', 'austausch', 'bogen', 'bogen/antworten'] as $o) mkdir("$dir/$o", 0770);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen"; Anliegen::$austausch = "$dir/austausch"; Terminbogen::$austausch = "$dir/bogen";
$netz = static fn(array $e = [], array $f = []) => verbinden($dir, $e, $f, ['texte' => ['rueck' => 0, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]); $netz();
Speicher::$data = "$dir/daten"; $k = $GLOBALS['kal_test_modul'] = modul($dir);
PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten";
$basis = static function (string $was, mixed ...$a): mixed { Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen(); try { return Verzeichnis::$was(...$a); } finally { Verzeichnis::zuruecksetzen(); } };
$max = $basis('speichern', 0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'handy' => '0171 2345678'], 'patient');
$basis('speichern', 0, ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-02-03', 'handy' => '0171 5550199'], 'patient');
const EVA = ['nummer' => '4712', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-02-03'];
Ansicht::$r = ['kalender' => true, 'einstellen' => true]; Ansicht::$csrf = 'x';
$tun = static fn(array $in): array => Aktionen::tun($k, $in, 'carla', 'Carla Muster');
$paar = sodium_crypto_box_keypair();
$liste = static fn(bool $an = true) => file_put_contents("$dir/bogen/kurzboegen.json", json_encode(['format' => 1, 'zeit' => time(), 'schluessel' => base64_encode(sodium_crypto_box_publickey($paar)), 'boegen' => [['id' => 8, 'titel' => 'Blutabnahme und mehr', 'symbol' => 'dokument', 'ab' => 0], ...($an ? [['id' => 9, 'titel' => 'Vor dem Termin', 'symbol' => 'tropfen', 'ab' => 0]] : [])],
    'kann' => ['neutral', 'aenderungen', 'labor', 'ergaenzen'], 'labor' => $an ? [9] : []]));
$holt = static function (string $ordner = 'auftraege') use ($dir, $paar): array { $o = []; foreach (glob("$dir/bogen/$ordner/*.json") ?: [] as $f) { $o[] = (array)json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)json_decode((string)file_get_contents($f), true)['box']), $paar), true); unlink($f); } return $o; };
$wunsch = static fn(array $pakete, string $frei = ''): array => ['stand' => '0123456789abcdef', 'anlass' => ['id' => 'gu', 'name' => 'Gesundheitsuntersuchung'], 'versicherung' => 'kasse', 'frei' => $frei,
    'pakete' => array_map(static fn(string $p): array => ['id' => $p, 'name' => ['gu-plus' => 'GU plus', 'vitamin-d' => 'Vitamin D'][$p], 'rechnung' => $p === 'gu-plus' ? 'praxis' : 'labor', 'preis_cents' => 3150], $pakete)];
$antwort = static function (string $auftrag, int $id, mixed $labor, string $stand = 'da', int $zeit = 0) use ($dir, $k): void {
    $pub = (string)base64_decode((string)file_get_contents("$dir/bogen/antwort-schluessel")); $kennung = (string)Speicher::zeile('SELECT kennung FROM termine WHERE id = ?', [$id])['kennung'];
    file_put_contents("$dir/bogen/antworten/$auftrag-" . bin2hex(random_bytes(3)) . '.json.enc', base64_encode(sodium_crypto_box_seal((string)json_encode(['format' => 1, 'auftrag' => $auftrag, 'anliegen' => $kennung, 'titel' => 'Vor dem Termin', 'stand' => $stand, 'zeit' => $zeit ?: time(), 'labor' => $labor, 'zeilen' => [['frage' => 'Grund', 'text' => 'x']]]), $pub)));
    Terminbogen::einsammeln($k);
};
$da = static fn(int $id): ?array => Laborwunsch::am($k, $id);
$ids = static fn(int $id): ?array => ($w = $da($id)) ? array_column($w['pakete'], 'id') : null;
$letzter = static fn(): int => Speicher::zahl('SELECT MAX(id) FROM termine');

// ---- Terminart anlegen ------------------------------------------------------------------------------------------------
check(Blutabnahme::bogen() === null && str_contains(LaborAnsicht::vorschlag(), 'zuerst den Fragebogen'), 'ohne Fragebogen: sagt, was fehlt');
$liste(); check(str_contains(LaborAnsicht::vorschlag(), 'Vor dem Termin') && LaborAnsicht::einstellung() === '', 'Vorschlag mit dem richtigen Bogen, nicht dem mit dem Namen');
$ziel = $tun(['aktion' => 'blutabnahme']); $blut = (string)Speicher::zeile('SELECT kennung FROM terminarten WHERE labor = 1')['kennung']; $a = Terminarten::eine($blut);
check([(int)$a['aktiv'], (int)$a['online'], (int)$a['telefon'], (int)$a['bogen'], (int)$a['bogen_auto'], $a['name']] === [0, 0, 0, 9, 0, 'Blutabnahme'] && str_contains($ziel[1], $blut), 'ausgeschaltet, nicht buchbar, Bogen gewählt, geht nicht von selbst mit: ' . json_encode($a));
check(!preg_match('/insulin|tablette|blut|labor|wert/iu', $a['hinweis']) && str_contains($a['hinweis'], '12 Stunden') && str_contains($a['vorbereitung'], 'Insulin') && (int)$a['vorbereitung_link'] === 0, 'SMS nur mit dem Hinweis zum Nüchternsein');
check(LaborAnsicht::vorschlag() === '' && str_contains(LaborAnsicht::einstellung(), 'labor_erinnern') && !Blutabnahme::an(), 'danach der Schalter, ab Werk aus'); scheitert(static fn() => Blutabnahme::anlegen($k), InvalidArgumentException::class, 'zweimal');
// Der Name zählt nie: umbenennen ändert nichts; gibt es eine gleichen Namens, bleibt sie, wie sie ist
Terminarten::speichern($k, $blut, ['name' => 'Labor früh', 'aktiv' => '1']); check(!Blutabnahme::fehlt(), 'umbenannt');
Speicher::tun('UPDATE terminarten SET labor = 0 WHERE kennung = ?', [$blut]); $alt = Terminarten::speichern($k, '', ['name' => 'blutabnahme', 'dauer' => 15]);
check(Blutabnahme::anlegen($k) === [$alt, false] && (int)Terminarten::eine($alt)['dauer'] === 15 && (int)Terminarten::eine($alt)['aktiv'] === 1, 'vorhandene Terminart bleibt');
Terminarten::zeitenSpeichern($k, $alt, array_fill_keys(['mo', 'di', 'mi', 'do', 'fr'], '8-9')); $blut = $alt;
$vergibt = static function (string $tag, string $uhr) use ($tun, $blut, $letzter): int { $tun(['aktion' => 'vergeben', 'terminart' => $blut, 'beginn' => (string)uhr($tag, $uhr), 'patient' => MAX, 'handy' => '0171 2345678', 'bogen_frage' => '1', 'bogen' => '1', 'zweiter' => '1', 'schon' => '1']); return $letzter(); };

// ---- Antwort → Wunsch ---------------------------------------------------------------------------------------------------
$id = $vergibt('2027-01-20', '08:00'); $b = $holt(); check(count($b) === 1 && $b[0]['bogen'] === 9 && !isset($b[0]['ergaenzen']), 'Fragebogen verschickt');
$antwort($b[0]['auftrag'], $id, $wunsch(['gu-plus']), 'pruefen'); check($da($id) === null, 'noch nicht freigegeben: kein Wunsch');
$antwort($b[0]['auftrag'], $id, $wunsch(['gu-plus', 'vitamin-d'], 'Zink')); $w = $da($id);
check($ids($id) === ['gu-plus', 'vitamin-d'] && $w['frei'] === 'Zink' && $w['quelle'] === 'patient' && $w['vertrag'] === '' && !$w['gesehen'] && $w['fassung'] === 1, 'Wunsch am Termin: ' . json_encode($w));
$html = TagAnsicht::seite($k, '2027-01-20'); $zeile = strip_tags(LaborAnsicht::zeile((array)Termine::eins($k, $id)));
check(str_contains($html, 'kal-labor') && $zeile === 'Gesundheitsuntersuchung · Wunsch: GU plus, Vitamin D Labor · anderer Wert: Zink (noch klären) (noch nicht unterschrieben)', "Zeile am Termin: $zeile");
$db = file_get_contents("$dir/daten/kalender.db") . @file_get_contents("$dir/daten/kalender.db-wal"); foreach (['GU plus', 'Zink', 'vitamin-d'] as $x) check(!str_contains($db, $x), "„{$x}“ steht im Klartext in der Datenbank");
check(!array_filter(Speicher::zeilen('SELECT was, wer FROM verlauf'), static fn(array $v): bool => (bool)preg_match('/GU plus|Zink|Vitamin/', implode(' ', $v))) && !preg_match('/GU plus|Vitamin|Gesundheits|Labor/', Nachricht::text($k, (array)Termine::eins($k, $id), 'neu', true)), 'weder im Verlauf noch in der SMS');
$antwort($b[0]['auftrag'], $id, $wunsch([])); check($ids($id) === ['gu-plus', 'vitamin-d'], 'zweimal Angekommenes ändert nichts');
// Unbrauchbares fällt weg, nie der ganze Bogen
foreach ([null, 'x', ['anlass' => 'x'], ['anlass' => [], 'pakete' => 'x']] as $x) check(Laborwunsch::pruefen($x) === null, 'ungültig');
$x = Laborwunsch::pruefen(['anlass' => ['id' => '../x', 'name' => "A\nB"], 'versicherung' => 'y', 'frei' => str_repeat('z', 900), 'pakete' => [['id' => 'a', 'name' => 'A', 'rechnung' => 'x', 'preis_cents' => 1], ['id' => 'b', 'name' => 'B', 'rechnung' => 'labor', 'preis_cents' => -1], ['id' => 'c', 'name' => 'C', 'rechnung' => 'labor', 'preis_cents' => 5, 'mehr' => 'x']]]);
check($x === ['stand' => '', 'anlass' => ['id' => '', 'name' => 'A B'], 'versicherung' => '', 'pakete' => [['id' => 'c', 'name' => 'C', 'rechnung' => 'labor', 'preis_cents' => 5]], 'frei' => str_repeat('z', 500)], 'nur Bekanntes: ' . json_encode($x));

// ---- Verlegen, zurück, absagen, zurückholen: Der Wunsch folgt mit derselben Kennung ------------------------------------------
$kennung = $w['kennung'];
$tun(['aktion' => 'verlegen', 'id' => (string)$id, 'tag' => '2027-01-21', 'uhr' => '08:00']); $neu = $letzter(); check($neu !== $id && $da($id) === null && $da($neu)['kennung'] === $kennung, 'verlegt');
check(Termine::verlegenZurueck($k, $neu, 'x') === $id && $da($id)['kennung'] === $kennung && Speicher::zeilen('PRAGMA foreign_key_check') === [], 'Verlegen zurückgenommen');
Termine::absagen($k, $id, 'x'); check(!str_contains(TagAnsicht::seite($k, '2027-01-20'), 'GU plus'), 'abgesagt: Der Wunsch ruht'); Termine::zurueckholen($k, $id, 'x'); check($da($id)['kennung'] === $kennung && str_contains(TagAnsicht::seite($k, '2027-01-20'), 'GU plus'), 'zurückgeholt');
// Unterschrieben: Eine neue Antwort ändert nichts mehr
Speicher::tun("UPDATE laborwuensche SET vertrag = 'x' WHERE termin = ?", [$id]); check(!Laborwunsch::uebernehmen($k, $id, Laborwunsch::pruefen($wunsch([])), time() + 5) && $ids($id) === ['gu-plus', 'vitamin-d'], 'nach der Unterschrift fest'); Speicher::tun("UPDATE laborwuensche SET vertrag = ''");
check(!Laborwunsch::uebernehmen($k, $id, Laborwunsch::pruefen($wunsch([])), time() - 500), 'eine ältere Antwort überholt nie');
// Derselbe Patient, nur berichtigt: bleibt. Ein anderer: sofort weg, auch in den Antworten
$zu = static function (int $id, ?array $p) use ($k): void { Speicher::schreiben(static fn() => Termine::zuordnen($k, $id, $p, 'Carla Muster')); };
$zu($id, ['nachname' => 'Mustermann-Neu'] + MAX); check($da($id) !== null, 'dieselbe Nummer'); $zu($id, EVA); check($da($id) === null && !Speicher::zahl('SELECT COUNT(*) FROM laborwuensche') && !str_contains(TagAnsicht::seite($k, '2027-01-20'), 'GU plus'), 'anderer Patient');
Termine::absagen($k, $id, 'x'); Terminbogen::nachholen($k); $holt(); $holt('aenderungen');

// ---- Zwei Praxistage vorher noch etwas ergänzen -------------------------------------------------------------------------------
$paket = static fn(): array => PraxisherzKalender\Oeffnung::paket($k);
check(Blutabnahme::praxistageVorher($paket(), '2027-01-20', 2) === '2027-01-18' && Blutabnahme::praxistageVorher($paket(), '2027-01-18', 2) === '2027-01-14', 'das Wochenende zählt nicht');
$netz([['art' => 'urlaub', 'titel' => 'Urlaub', 'von' => '2027-01-13', 'bis' => '2027-01-15']], [['datum' => '2027-01-18', 'name' => 'Feiertag']]); $k = $GLOBALS['kal_test_modul'] = modul($dir);
check(Blutabnahme::praxistageVorher($paket(), '2027-01-20', 2) === '2027-01-12', 'Urlaub und Feiertag auch nicht: ' . Blutabnahme::praxistageVorher($paket(), '2027-01-20', 2)); $netz(); $k = $GLOBALS['kal_test_modul'] = modul($dir);
$id = $vergibt('2027-01-20', '08:15'); $b = $holt(); $antwort($b[0]['auftrag'], $id, $wunsch(['gu-plus']));
$um = static function (string $tag, string $uhr) use ($k): int { Zeit::$jetzt = uhr($tag, $uhr); return Blutabnahme::erinnern($k); };
check($um('2027-01-18', '10:00') === 0, 'ab Werk aus'); $tun(['aktion' => 'schalter', 'was' => 'labor_erinnern', 'an' => '1']); check(Blutabnahme::an(), 'eingeschaltet');
check($um('2027-01-18', '10:00') === 0 && $holt() === [], 'ohne Zustimmung nie'); $basis('einwilligungSetzen', $max, 'ja', 'muendlich', 'x', null, 'erinnerung');
check($um('2027-01-18', '08:59') === 0 && $um('2027-01-18', '18:00') === 0 && $um('2027-01-17', '10:00') === 0, 'nicht früher, nicht abends');
$liste(false); check($um('2027-01-18', '10:00') === 0, 'Fragebogen ausgeschaltet'); $liste();
check($um('2027-01-18', '10:00') === 1 && $um('2027-01-18', '11:00') === 0, 'einmal'); $c = $holt();
check(count($c) === 1 && ($c[0]['ergaenzen'] ?? false) === true && $c[0]['bogen'] === 9 && $c[0]['auftrag'] !== $b[0]['auftrag'] && $ids($id) === ['gu-plus'], 'neuer Link, der bisherige Wunsch steht noch da');
$antwort($c[0]['auftrag'], $id, $wunsch(['vitamin-d']), 'da', time() + 5); $w2 = $da($id); check($ids($id) === ['vitamin-d'] && $w2['fassung'] === 2, 'die neue Antwort ersetzt den Wunsch, gleiche Kennung');
// Noch nicht ausgefüllt: Der alte Link gilt nicht mehr. Wer unterschrieben hat oder gerade erst gebucht, bekommt nichts
Zeit::$jetzt = uhr('2027-01-18', '09:00'); Termine::absagen($k, $id, 'x'); $holt('aenderungen'); $id = $vergibt('2027-01-25', '08:00'); $b = $holt(); $fest = $vergibt('2027-01-25', '08:15'); $holt(); Laborwunsch::uebernehmen($k, $fest, Laborwunsch::pruefen($wunsch(['gu-plus'])), time()); Speicher::tun("UPDATE laborwuensche SET vertrag = 'x' WHERE termin = ?", [$fest]);
Zeit::$jetzt = uhr('2027-01-21', '08:00'); $spaet = $vergibt('2027-01-25', '08:30'); $holt();
check($um('2027-01-21', '12:00') === 1, 'nur einer'); Terminbogen::nachholen($k); check(array_column($holt('aenderungen'), 'auftrag') === [$b[0]['auftrag']] && count($holt()) === 1, 'alter Link zurückgezogen, ein neuer');
check(!Speicher::zahl('SELECT COUNT(*) FROM terminboegen WHERE termin IN (?, ?) AND wer = ?', [$fest, $spaet, Blutabnahme::WER]), 'unterschrieben oder kurzfristig');

// ---- Löschfrist ---------------------------------------------------------------------------------------------------------------
Zeit::$jetzt = uhr('2027-02-20', '09:00'); Pflege::loeschen(); check(!Speicher::zahl('SELECT COUNT(*) FROM laborwuensche') && !Speicher::zahl('SELECT COUNT(*) FROM termine'), 'mit dem Termin gelöscht');
echo "Kalender: Blutabnahme und Wunsch nach Zusatzwerten in Ordnung.\n";
