<?php
declare(strict_types=1);
// „Daten prüfen“ am Unterschriftenpad (src/Daten.php): Auftrag, Antwort mit und ohne Unterschrift, Vergleich, Übernehmen, Aufräumen. Nur erfundene Daten.
// Läuft aus signatur.php in einem eigenen Prozess (eigenes Verzeichnis der Patienten).
$root = dirname(__DIR__, 3);
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/core/php/Verzeichnis.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzSignatur\{Ablage, Ansicht, Bausteine, Daten, Fhir, Karte, Pad, Seite, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $wort, string $msg): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $wort), "$msg: " . $e->getMessage()); return; } check(false, "$msg: kein Fehler"); }

$dir = sys_get_temp_dir() . '/sg-daten-' . bin2hex(random_bytes(4));
foreach (['', '/daten', '/daten/unterschriften', '/patienten', '/meldungen', '/verb', '/key', '/platz'] as $o) mkdir($dir . $o, 0700);
register_shutdown_function(static function () use ($dir): void {
    Speicher::zuruecksetzen(); Verzeichnis::zuruecksetzen();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
});
Speicher::$data = "$dir/daten";
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::$meldungen = "$dir/meldungen";
file_put_contents("$dir/key/signatur.key", str_repeat('ab', 32));
file_put_contents("$dir/verb/signatur.json", json_encode(['arbeitsplatz' => ['ordner' => "$dir/platz"]]));
$k = new PraxisherzModul('signatur', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla'], "$dir/verb", "$dir/key");
$basis = static function (callable $f) use ($dir): mixed {
    Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
    $o = $f(); Verzeichnis::zuruecksetzen();
    return $o;
};
/** Meldungen des Moduls lesen und – wie die Basis – ins Verzeichnis übernehmen. */
$post = static function () use ($dir, $basis): array {
    $o = [];
    foreach (glob("$dir/meldungen/*.json") ?: [] as $f) { $m = json_decode((string)file_get_contents($f), true); unlink($f); $e = $basis(static fn() => Verzeichnis::melden($m, 'signatur')); check($e === 'ok' || ($e === 'gleich' && isset($m['t2med'])), "Meldung angenommen ($e): " . json_encode($m)); $o[] = $m; }
    return $o;
};
const EVA = ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburtsdatum' => '1980-05-06'];
const MAX = ['nummer' => '78', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
foreach ([[EVA, '0170 1234567', 'eva@example.org'], [MAX, '', '']] as [$p, $tel, $mail])
    $basis(static fn() => Verzeichnis::speichern(0, ['nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburt' => $p['geburtsdatum'], 'tel' => array_filter([$tel]), 'email' => $mail], 'patient', 'Test'));
// Aufruf aus T2med ohne Geschlecht: Anrede aus dem Verzeichnis, was T2med schickt, geht vor
$basis(static function (): void { $e = Verzeichnis::nachPatientennummer('77'); Verzeichnis::speichern((int)$e['rid'], ['nummer' => '77', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geburt' => '1980-05-06', 'tel' => ['0170 1234567'], 'geschlecht' => 'female'], 'patient', 'Test'); });
foreach (['unknown' => 'female', 'other' => 'other'] as $t2 => $sollG) {
    $c = bin2hex(random_bytes(32));
    Speicher::pdo()->prepare("INSERT INTO starts (hash, patient, geburtsdatum, kontext, bis, laedt, telefon, email, adresse, vorname, nachname, geschlecht, pid, nummer) VALUES (?, 'Eva Beispiel', '1980-05-06', 'k', ?, 0, '', '', '', 'Eva', 'Beispiel', ?, 'p', '77')")
        ->execute([hash('sha256', $c), time() + 60, $t2]);
    check(\PraxisherzSignatur\Start::einloesen($c)['geschlecht'] === $sollG, "Start aus T2med mit „{$t2}“");
}
$pdo = Speicher::pdo();
$zahl = static fn(string $t): int => (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
/** Wie padauftrag.py: Antworten am Pad, dann Ende. */
$pad = static function (string $status, array $antworten = []) use ($pdo): int {
    $v = $pdo->query('SELECT * FROM vorgaenge WHERE status = "am_pad"')->fetch();
    check(is_array($v), 'Vorgang liegt am Pad');
    $pdo->prepare('UPDATE vorgaenge SET status = ?, antworten = ?, unterschrieben = ? WHERE id = ?')->execute([$status, json_encode($antworten), in_array($status, ['bestaetigt', 'unterschrieben'], true) ? time() : 0, $v['id']]);
    return (int)$v['id'];
};

// Ohne Pad bietet das Modul nichts an; mit Pad ohne Pad-Software steht der Grund dabei
check(Daten::stand($k, true, EVA) === null, 'ohne Pad kein Ziel');
Seite::padSpeichern(['id' => 0, 'name' => 'Pad Anmeldung', 'arbeitsplatz' => '', 'adresse' => '192.0.2.10', 'port' => '1002', 'aktiv' => '1']);
$ziel = Daten::geraete()[0]['id'];
Daten::melden($k);
check((json_decode((string)file_get_contents("$dir/platz/pruefgeraete.json"), true)['geraete'] ?? null) === [['id' => $ziel, 'name' => 'Pad Anmeldung']], 'Geräteliste für die Basis');
check(Daten::stand($k, true, EVA)['ziele'][0] === ['id' => $ziel, 'name' => 'Pad Anmeldung', 'bereit' => false, 'hinweis' => 'Pad-Software fehlt'], 'Hinweis ohne Pad-Software');
wirft(static fn() => Daten::starten($k, true, EVA, $ziel), 'Pad-Software', 'ohne Pad-Software');
is_dir(Pad::ordnerPfad()) || mkdir(Pad::ordnerPfad(), 0700, true);
foreach (Pad::BIBLIOTHEKEN as $b) file_put_contents(Pad::ordnerPfad() . '/' . $b, 'x');
file_put_contents(Pad::ordnerPfad() . '/info.json', '{"version":"1","zeit":1,"von":"test"}');

// Rechte und Eingaben
check(Daten::stand($k, false, EVA) === null, 'ohne Recht nichts');
wirft(static fn() => Daten::starten($k, false, EVA, $ziel), 'Recht', 'ohne Recht');
wirft(static fn() => Daten::starten($k, true, EVA, 'pad:999'), 'nicht mehr', 'fremdes Pad');
wirft(static fn() => Daten::starten($k, true, EVA, 'tablet:1'), 'nicht mehr', 'fremde Geräteart');
wirft(static fn() => Daten::starten($k, true, ['nummer' => '99'] + EVA, $ziel), 'Verzeichnis', 'unbekannter Patient');

// Auf das Pad: Bausteine, nichts vorausgewählt, Patient in der eigenen Tabelle nur verschlüsselt, nicht doppelt, nicht über einen anderen Vorgang
check(Daten::starten($k, true, EVA, $ziel) === 'Liegt am Pad Anmeldung.', 'gestartet');
$v = $pdo->query('SELECT * FROM vorgaenge')->fetch(); $b = json_decode($v['bloecke'], true);
check($v['status'] === 'am_pad' && $v['art'] === 'daten' && $v['geburtsdatum'] === '06.05.1980' && array_column($b, 'id') === ['kontakt', 'versicherung', 'rechnung', 'einw_email', 'einw_sms', 'einw_erinnerung', 'hinweis']
    && $b[0]['werte'] === ['telefon' => '0170 1234567', 'email' => 'eva@example.org'] && !isset($b[1]['vorwahl']) && $b[1]['optionen'][1] === 'Privat', 'Vorgang: ' . json_encode($v));
check(!str_contains((string)$pdo->query('SELECT daten FROM datenpruefung')->fetchColumn(), 'Beispiel'), 'Auftrag verschlüsselt');
$s = Daten::stand($k, true, EVA);
check($s['laeuft']['wo'] === 'Pad Anmeldung' && $s['vergleich'] === null && Daten::stand($k, true, MAX)['laeuft'] === null, 'läuft nur bei diesem Patienten');
wirft(static fn() => Daten::starten($k, true, EVA, $ziel), 'schon am Pad', 'nicht doppelt');
$vorher = [$zahl('vorgaenge'), $zahl('datenpruefung')];
wirft(static fn() => Daten::starten($k, true, MAX, $ziel), '', 'Pad belegt');
check($vorher === [$zahl('vorgaenge'), $zahl('datenpruefung')], 'belegtes Pad hinterlässt nichts');
check(array_filter(Karte::zeilen(true, '/signatur', EVA, ''), static fn($z) => str_contains(json_encode($z, JSON_UNESCAPED_UNICODE), Daten::TITEL)) === [], 'nicht zusätzlich als offener Vorgang in der Karte');
$html = Ansicht::seite('/vorgaenge', 'x', Seite::vorgaenge(), Seite::vorlagen(), true, true, '', '', null, null, Seite::pads(), null, '');
check(str_contains($html, Daten::TITEL), 'Vorgangsliste zeigt ihn ohne Fehler');
wirft(static fn() => Daten::abbrechen($k, true, MAX, $s['laeuft']['kennung']), 'nichts mehr', 'fremder Patient bricht nichts ab');
Daten::abbrechen($k, true, EVA, $s['laeuft']['kennung']);
check($zahl('vorgaenge') === 0 && $zahl('datenpruefung') === 0, 'Abbrechen am PC räumt auf');

// Versicherung unbekannt: „Privat“ und der dabei gewählte Rechnungsweg gehen gleich ans Verzeichnis, ohne Vergleich; „Gesetzlich“ lässt den Rest weg
Daten::starten($k, true, MAX, $ziel); $pad('bestaetigt', ['versicherung' => 0, 'rechnung' => 1]);
Daten::einsammeln($k); $m = $post();
check($m[0]['versicherung'] === 'gesetzlich' && !isset($m[0]['rechnung']) && Daten::stand($k, true, MAX)['vergleich'] === null, 'gesetzlich: ' . json_encode($m));
$basis(static fn() => Verzeichnis::versicherungSetzen((int)Verzeichnis::nachPatientennummer('78')['rid'], '', 'Test'));
Daten::starten($k, true, MAX, $ziel); $pad('bestaetigt', ['versicherung' => 1, 'rechnung' => 1]);
Daten::einsammeln($k); $m = $post();
check($m[0]['versicherung'] === 'privat' && $m[0]['rechnung'] === 'post' && PraxisherzDaten::auftrag(MAX)['rechnung']['wert'] === 'post' && Daten::stand($k, true, MAX)['vergleich'] === null, 'privat: ' . json_encode($m));

// Alles unverändert, ein „Nein“: ohne Unterschrift, kein PDF, nichts zu vergleichen
Daten::starten($k, true, EVA, $ziel);
$pad('bestaetigt', ['kontakt' => ['telefon' => '0170 1234567', 'email' => 'eva@example.org'], 'einw_email' => null, 'einw_sms' => null, 'einw_erinnerung' => 1]);
$s = Daten::stand($k, true, EVA);
$m = $post();
check($s['laeuft'] === null && $s['vergleich'] === null && $zahl('vorgaenge') === 0 && $zahl('datenpruefung') === 0, 'bestätigt: nichts bleibt');
check(count($m) === 1 && $m[0]['geprueft'] === true && $m[0]['einwilligung_erinnerung'] === 'nein' && !isset($m[0]['einwilligung'], $m[0]['einwilligung_sms'], $m[0]['handy']), 'nur das Nein: ' . json_encode($m));

// „Ja“ mit Unterschrift und neue Handynummer: Vergleich; Vorgang bleibt für die Akte
Daten::starten($k, true, EVA, $ziel);
check(array_column(json_decode($pdo->query('SELECT bloecke FROM vorgaenge')->fetchColumn(), true), 'id') === ['kontakt', 'versicherung', 'rechnung', 'einw_email', 'einw_sms', 'hinweis'], 'nur noch offene Fragen');
$vid = $pad('unterschrieben', ['kontakt' => ['telefon' => '0171 7654321', 'email' => 'eva@example.org'], 'einw_email' => 0, 'einw_sms' => null]);
$pdo->exec("UPDATE vorgaenge SET unterschrieben = 1795000000 WHERE id = $vid");
rename("$dir/meldungen", "$dir/weg");
check(str_contains(json_encode(Daten::stand($k, true, EVA)), '"vergleich":null') && $pdo->query('SELECT stand FROM datenpruefung')->fetchColumn() === 'offen', 'Meldung nicht möglich: bleibt für den nächsten Lauf');
rename("$dir/weg", "$dir/meldungen");
file_put_contents("$dir/daten/unterschriften/$vid.pdf", '%PDF-1.4 x');
Ablage::lauf(static fn() => throw new RuntimeException('kein T2med'), null, null, $k);
check(in_array($pdo->query("SELECT ablage FROM vorgaenge WHERE id = $vid")->fetchColumn(), ['fehler', 'manuell'], true), 'PDF geht den üblichen Weg in die Akte');
$s = Daten::stand($k, true, EVA); $m = $post();
check($s['vergleich']['zeilen'] === [['was' => 'Handy', 'bisher' => '0170 1234567', 'neu' => '0171 7654321']] && Daten::stand($k, true, MAX)['vergleich'] === null, 'Vergleich: ' . json_encode($s));
check(count($m) === 1 && $m[0]['einwilligung'] === 'ja' && !isset($m[0]['handy']) && $zahl('vorgaenge') === 1 && $zahl('einwilligungen') === 0, 'einmal gemeldet, Nachweis bleibt: ' . json_encode($m));
check(!str_contains((string)$pdo->query('SELECT daten FROM datenpruefung')->fetchColumn(), '7654321'), 'Vergleich verschlüsselt');
$fhir = new class(['base_url' => 'https://t2med.example.org/aps/fhir/api/r4', 'launch_urls' => ['https://192.0.2.7/']]) extends Fhir {
    public array $neu = []; public bool $aus = false; public string $telefon = '0711 123456';
    public function patient(string $kontext, string $token): array { return ['id' => 'p7', 'nummer' => '77', 'name' => 'Eva Beispiel', 'vorname' => 'Eva', 'nachname' => 'Beispiel', 'geschlecht' => 'female', 'geburtsdatum' => '1980-05-06', 'telefon' => $this->telefon, 'email' => '', 'adresse' => '']; }
    public function kontaktSchreiben(string $pid, string $token, string $telefon, string $email, array $zusatz = [], array $bestaetigt = [], array $nurLeer = []): array {
        if ($this->aus) throw new RuntimeException('T2med antwortet nicht.');
        $this->neu[] = [$pid, $telefon, $email, $zusatz]; return ['telefon' => $telefon !== '', 'email' => $email !== ''];
    }
};
$kenn = $s['vergleich']['kennung'];
wirft(static fn() => Daten::uebernehmen($k, true, MAX, $kenn, static fn() => $fhir), 'schon erledigt', 'fremder Patient übernimmt nichts');
$t = Daten::uebernehmen($k, true, EVA, $kenn, static fn() => $fhir);
$m = $post();
$karte = static fn(string $nr): array => $basis(static fn() => array_map(static fn(array $z): array => [$z['feld'], $z['wert']], Verzeichnis::t2medOffen(Verzeichnis::nachPatientennummer($nr))));
check(str_contains($t, 'steht an der Patientenkarte') && $karte('77') === [['handy', '+491717654321'], ['email', 'eva@example.org']] && $fhir->neu === [] && $m[0]['handy'] === '+491717654321' && $m[0]['wer'] === 'Carla' && Daten::stand($k, true, EVA)['vergleich'] === null, 'ohne offenen Weg nur Verzeichnis, danach fragt die Patientenkarte: ' . $t . json_encode([$m, $karte('77')]));
wirft(static fn() => Daten::uebernehmen($k, true, EVA, $kenn, static fn() => $fhir), 'schon erledigt', 'nur einmal');
check($zahl('vorgaenge') === 1, 'Nachweis bleibt auch nach dem Übernehmen');

// Mit gültigem Aufruf aus T2med: auch dorthin; Festnetznummer bleibt stehen
Speicher::tokenMerken('kontext-7', 'tok-7', time() + 3000, ['id' => 'p7', 'name' => 'Eva Beispiel', 'geburtsdatum' => '1980-05-06', 'nummer' => '77']);
$aendern = static function (string $handy, string $mail) use ($k, $ziel, $pad, $post): string {
    Daten::starten($k, true, EVA, $ziel);
    $pad('bestaetigt', ['kontakt' => ['telefon' => $handy, 'email' => $mail], 'einw_sms' => null]);
    $s = Daten::stand($k, true, EVA); $post();
    return $s['vergleich']['kennung'];
};
$t = Daten::uebernehmen($k, true, EVA, $aendern('0172 1112223', 'eva.neu@example.org'), static fn() => $fhir); $post();
check($t === 'Übernommen, auch in T2med.' && $fhir->neu === [['p7', '0172 1112223', 'eva.neu@example.org', []]] && $karte('77') === [], "T2med: $t " . json_encode($fhir->neu));
$fhir->aus = true;
$t = Daten::uebernehmen($k, true, EVA, $aendern('0172 1112224', 'eva.neu@example.org'), static fn() => $fhir); $m = $post();
check(str_contains($t, 'antwortet nicht') && str_contains($t, 'steht an der Patientenkarte') && $karte('77') === [['handy', '+491721112224']] && $m[0]['handy'] === '+491721112224' && Daten::stand($k, true, EVA)['vergleich'] === null, "T2med aus: $t");
// „Nein“ an der Patientenkarte: Ein Vorgang trägt genau diesen Wert nicht mehr von selbst ein; die andere Angabe und der Knopf gehen weiter
$fhir->aus = false; $fhir->neu = [];
$basis(static function (): void { $e = Verzeichnis::nachPatientennummer('77'); check(Verzeichnis::t2medSetzen((int)$e['rid'], 'handy', Verzeichnis::t2medOffen($e)[0]['kennung'], 'nein', 'Carla'), 'Nein'); });
$offen = static function (array $neu) use ($pdo, $vid): void { $pdo->prepare("UPDATE vorgaenge SET patient_id = 'p7', status = 'uebertragen', kontakt_status = 'offen', kontakt_neu = ? WHERE id = ?")->execute([json_encode($neu), $vid]); };
$offen(['telefon' => '0172-1112224', 'email' => '']);
$t = Seite::kontaktUebernehmen($vid, $fhir, null, 'tok-7', true);
check(str_contains($t, '„Nein“') && $fhir->neu === [] && Seite::vorgang($vid)['kontakt_status'] === 'fehler' && $post() === [], "von selbst nicht gegen das Nein: $t");
$offen(['telefon' => '0172 1112224', 'email' => 'eva.neu@example.org']);
$t = Seite::kontaktUebernehmen($vid, $fhir, null, 'tok-7', true); $post();
check($t === 'E-Mail in T2med übernommen. Telefon nicht in T2med übernommen: an der Patientenkarte steht „Nein“.' && $fhir->neu === [['p7', '', 'eva.neu@example.org', []]], "nur die andere Angabe: $t");
$offen(['telefon' => '0172 1112224', 'email' => '']); $fhir->neu = [];
check(Seite::kontaktUebernehmen($vid, $fhir, null, 'tok-7') === 'Telefon in T2med übernommen.' && count($fhir->neu) === 1, 'der Knopf trägt es ein'); $post();
$offen(['telefon' => '0172 1119999', 'email' => '']); $fhir->neu = [];
check(Seite::kontaktUebernehmen($vid, $fhir, null, 'tok-7', true) === 'Telefon in T2med übernommen.', 'eine andere Nummer geht weiter von selbst'); $post();
$pdo->exec("UPDATE vorgaenge SET kontakt_status = '', kontakt_neu = '' WHERE id = $vid"); $fhir->neu = [];
$kenn = $aendern('0172 1112225', 'eva.neu@example.org');
Daten::verwerfen($k, true, EVA, $kenn);
check($post() === [] && $zahl('datenpruefung') === 0 && PraxisherzDaten::auftrag(EVA)['handy'] === '+491721112224', 'Verworfen: nichts gemeldet');

// Eine neue Prüfung lässt den offenen Vergleich stehen, bis die neue Antwort da ist
$kenn = $aendern('0172 9998887', 'eva.neu@example.org');
Daten::starten($k, true, EVA, $ziel);
$s = Daten::stand($k, true, EVA);
check($s['vergleich']['kennung'] === $kenn && $s['laeuft'] !== null, 'alter Vergleich bleibt während der neuen Prüfung');
Daten::abbrechen($k, true, EVA, $s['laeuft']['kennung']);
check(Daten::stand($k, true, EVA)['vergleich']['kennung'] === $kenn, 'und nach dem Abbrechen');
$neu = $aendern('0172 9998886', 'eva.neu@example.org');
check($neu !== $kenn && $zahl('datenpruefung') === 1, 'die neue Antwort löst ihn ab');
// Vergleich frisch gerechnet: Steht es inzwischen so im Verzeichnis, ist er erledigt
$basis(static fn() => Verzeichnis::melden(['format' => 1, 'patient' => EVA, 'handy' => '0172 9998886', 'wer' => 'Carla'], 'signatur'));
$s = Daten::stand($k, true, EVA);
check($s['vergleich'] === null && $zahl('datenpruefung') === 0, 'inzwischen eingetragen: kein Vergleich mehr ' . json_encode($s));

// Fertig, aber noch nicht gemeldet: Weder „Abbrechen“ noch ein neuer Start wirft die Antwort weg
Daten::starten($k, true, EVA, $ziel);
$kenn = Daten::stand($k, true, EVA)['laeuft']['kennung'];
$pad('unterschrieben', ['einw_sms' => 0]);
rename("$dir/meldungen", "$dir/weg");
$s = Daten::stand($k, true, EVA);
check(($s['laeuft']['fertig'] ?? false) === true, 'Karte nennt „fertig“: ' . json_encode($s));
check(str_contains(Daten::abbrechen($k, true, EVA, $kenn), 'schon fertig'), 'Abbrechen sagt, dass der Patient fertig war');
wirft(static fn() => Daten::starten($k, true, EVA, $ziel), 'schon fertig', 'kein neuer Start davor');
rename("$dir/weg", "$dir/meldungen");
check(Daten::stand($k, true, EVA)['laeuft'] === null, 'nachgeholt');
$m = $post();
check(count($m) === 1 && $m[0]['einwilligung_sms'] === 'ja' && abs($m[0]['zeit'] - time()) < 5, 'Antwort nicht verloren, mit Zeit: ' . json_encode($m));
// Beim Drücken auf „Abbrechen“ gerade fertig geworden
Daten::starten($k, true, EVA, $ziel);
$kenn = Daten::stand($k, true, EVA)['laeuft']['kennung'];
$pad('bestaetigt', []);
check(str_contains(Daten::abbrechen($k, true, EVA, $kenn), 'ist übernommen') && count($post()) === 1, 'Antwort zählt');

// Bleibt die Antwort liegen (Verzeichnis nicht erreichbar), kennt die Liste auch diesen Stand
Daten::starten($k, true, EVA, $ziel);
$pad('bestaetigt', []);
check(str_contains(Ansicht::seite('/vorgaenge', 'x', Seite::vorgaenge(), Seite::vorlagen(), true, true, '', '', null, null, Seite::pads(), null, ''), Daten::TITEL), 'Liste mit bestätigtem Vorgang');
Daten::einsammeln($k); $post();

// Privat: Rechnungsweg vorbelegt; Wahl geht direkt ans Verzeichnis bzw. in den Vergleich
$basis(static fn() => Verzeichnis::melden(['format' => 1, 'patient' => EVA, 'versicherung' => 'privat'], 'fragebogen'));
Daten::starten($k, true, EVA, $ziel);
$b = json_decode($pdo->query('SELECT bloecke FROM vorgaenge WHERE status = "am_pad"')->fetchColumn(), true)[1];
check($b['id'] === 'rechnung' && $b['optionen'] === array_values(PraxisherzDaten::RECHNUNG) && !isset($b['vorwahl']), 'Rechnungen: ' . json_encode($b));
$pad('bestaetigt', ['kontakt' => ['telefon' => '', 'email' => ''], 'rechnung' => 1]);
$s = Daten::stand($k, true, EVA); $post();
if ($s['vergleich'] !== null) { Daten::uebernehmen($k, true, EVA, $s['vergleich']['kennung'], static fn() => $fhir); $post(); }
check(PraxisherzDaten::auftrag(EVA)['rechnung']['wert'] === 'post', 'Rechnungsweg gespeichert');
check(Daten::bloecke(PraxisherzDaten::auftrag(EVA))[1]['vorwahl'] === 1, 'beim nächsten Mal vorbelegt');

// Abrechnung über die PVS: Text aus dem Austauschordner des Fragebogens, wörtlich; „ja“ nur mit Unterschrift; ohne Text kein Punkt
\PraxisherzSignatur\Datenschutz::$austausch = "$dir/austausch"; mkdir("$dir/austausch");
check(Daten::abrechnungText() === null, 'ohne Datei kein Text');
$pt = ['titel' => 'Einwilligung', 'text' => "Erster **Absatz**.\n\n- Zweiter Absatz.", 'frage' => 'Ich willige ein.'];
file_put_contents("$dir/austausch/abrechnung-fragebogen.json", json_encode(['format' => 2] + $pt)); check(Daten::abrechnungText() === null, 'fremdes Format');
file_put_contents("$dir/austausch/abrechnung-fragebogen.json", json_encode(['format' => 1] + $pt)); check(Daten::abrechnungText() === $pt, 'Text gelesen');
Daten::starten($k, true, EVA, $ziel);
$pb = array_column(json_decode($pdo->query('SELECT bloecke FROM vorgaenge WHERE status = "am_pad"')->fetchColumn(), true), null, 'id');
check($pb['pvs']['text'] === "Einwilligung\n\n" . $pt['text'] && $pb['pvs']['woertlich'] === true && $pb['einw_abrechnung']['frage'] === $pt['frage'] && !isset($pb['einw_abrechnung']['vorwahl']), 'Bausteine: ' . json_encode($pb));
$pad('bestaetigt', ['einw_abrechnung' => 0]);
Daten::einsammeln($k); $post();
check(PraxisherzDaten::auftrag(EVA, $pt)['abrechnung'] === $pt, '„ja“ ohne Unterschrift zählt nie');
Daten::starten($k, true, EVA, $ziel); $pad('unterschrieben', ['einw_abrechnung' => 0]);
Daten::einsammeln($k); $pm = $post();
check(!str_contains((string)json_encode($pm), 'Absatz') && $basis(static fn() => Verzeichnis::einwilligungen(Verzeichnis::nachPatientennummer('77'))['abrechnung']['schriftlich']), 'unterschrieben: im Verzeichnis, ohne den Text');
Daten::starten($k, true, EVA, $ziel);
check(!str_contains((string)$pdo->query('SELECT bloecke FROM vorgaenge WHERE status = "am_pad"')->fetchColumn(), 'Ich willige ein.'), 'danach kein Punkt mehr');
$pad('bestaetigt'); Daten::einsammeln($k); $post();
unlink("$dir/austausch/abrechnung-fragebogen.json");

// Am Pad abgebrochen, Verbindung weg, alt
Daten::starten($k, true, MAX, $ziel);
$vid = $pad('abgebrochen');
$pdo->exec("UPDATE vorgaenge SET meldung = 'Am Pad abgebrochen.' WHERE id = $vid");
$s = Daten::stand($k, true, MAX);
check($s['laeuft'] === null && $s['ende']['text'] === 'Am Pad abgebrochen.' && Seite::vorgang($vid) === null, 'am Pad abgebrochen, die Karte nennt den Grund: ' . json_encode($s));
check(!isset(Daten::stand($k, true, EVA)['ende']) && !str_contains((string)$pdo->query('SELECT daten FROM datenpruefung')->fetchColumn(), 'Mustermann'), 'nur bei diesem Patienten, verschlüsselt');
$pdo->exec('UPDATE datenpruefung SET erstellt = erstellt - 7300');
check(!isset(Daten::stand($k, true, MAX)['ende']) && $zahl('datenpruefung') === 0, 'nach zwei Stunden vergessen');
Daten::starten($k, true, MAX, $ziel);
$pad('fehler');
$s = Daten::stand($k, true, MAX);
check(str_contains($s['laeuft']['wo'], 'antwortet nicht') && str_starts_with($s['laeuft']['kennung'], 'f-'), 'Pad antwortet nicht: ' . json_encode($s));
Daten::starten($k, true, MAX, $ziel);
check($zahl('datenpruefung') === 1, 'neuer Versuch ersetzt den gescheiterten');
$pad('fehler');
Daten::einsammeln($k, time() + 90000);
check($zahl('datenpruefung') === 0 && $post() === [], 'Gescheiterte verschwinden nach einem Tag');

// Unverändertes am Pad gilt nie als neue Angabe
$a = PraxisherzDaten::auftrag(EVA);
check(Daten::roh($a, ['kontakt' => ['telefon' => $a['handy_anzeige'], 'email' => $a['email']], 'einw_sms' => 5, 'einw_fremd' => 0])['handy'] === '' && Daten::roh($a, [])['fragen'] === [], 'Antworten bereinigt');

// Eingaben am Pad prüft paddaten.py mit denselben Regeln und Texten wie die Basis
$faelle = ['handy' => ['0170 1234567', '+49 171/76543-21', '0049 160 1234567', '030 123456', '0711 1234567', '123', '+43 664 1234567', '0170 12', 'abc'],
    'email' => ['eva@example.org', 'Eva.B+x@sub.example.org', 'eva@example', 'eva@', 'eva..b@example.org', '.eva@example.org', 'eva @example.org', 'eva@-example.org', "o'b@example.org"]];
$leer = ['handy' => '', 'handy_anzeige' => '', 'email' => '', 'fragen' => [], 'rechnung' => null] + $a;
foreach ($faelle as $feld => $werte) foreach ($werte as $w) $soll[] = [$feld === 'handy' ? 'telefon' : 'email', $w, PraxisherzDaten::pruefen($leer, [$feld => $w])['fehler'][$feld] ?? ''];
$p = proc_open(['python3', '-B', '-c', 'import sys,json; sys.path.insert(0, sys.argv[1]); import paddaten; print(json.dumps([[f, w, paddaten.pruefe_eingabe(f, w)] for f, w, _ in json.load(sys.stdin)]))', dirname(__DIR__) . '/lib'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $r);
fwrite($r[0], json_encode($soll)); fclose($r[0]);
$ist = json_decode((string)stream_get_contents($r[1]), true); proc_close($p);
foreach ($soll as $i => $z) check($ist[$i] === $z, 'gleiche Prüfung am Pad: ' . json_encode([$z, $ist[$i]], JSON_UNESCAPED_UNICODE));
echo "Daten prüfen am Pad: grün.\n";
