<?php
declare(strict_types=1);
// Modul tasks: Bestellliste (Lieferanten, Artikel, Melden mit Schutz gegen Doppelbestellung, Bestellen, Zurücknehmen). Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzTasks\{Ansicht, Bestellung, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-best-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$ben = ['login' => 'ben', 'name' => 'Ben Beispiel'];

check((int)Speicher::pdo()->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION, 'Schema aktuell');
// Lieferanten
$med = Bestellung::lieferantSpeichern(0, ['name' => 'Medizinbedarf Beispiel GmbH', 'kundennr' => '12345', 'email' => 'bestellung@example.org', 'telefon' => '01234 000000']);
$buero = Bestellung::lieferantSpeichern(0, ['name' => 'Bürobedarf Muster KG']);
check(fehler(fn() => Bestellung::lieferantSpeichern(0, ['name' => 'medizinbedarf beispiel gmbh']), 'gibt es schon'), 'Lieferant nicht doppelt');
check(fehler(fn() => Bestellung::lieferantSpeichern(0, ['name' => 'X', 'email' => 'kein-mail']), 'ungültig'), 'E-Mail geprüft');
check(fehler(fn() => Bestellung::lieferantSpeichern(0, ['name' => '']), 'fehlt'), 'Name Pflicht');

// Standardmengen
check(Bestellung::mengen('5, 1;2 2') === [1, 2, 5] && Bestellung::mengen('') === [1], 'Standardmengen sortiert, ohne Doppelte');
check(fehler(fn() => Bestellung::mengen('1, x'), 'ganze Zahlen') && fehler(fn() => Bestellung::mengen('0'), 'ganze Zahlen') && fehler(fn() => Bestellung::mengen('1 2 3 4 5 6'), 'Höchstens 5'), 'falsche Standardmengen');

// Artikel
$hand = Bestellung::artikelSpeichern(0, ['name' => 'Untersuchungshandschuhe Nitril, Gr. M', 'lieferant' => (string)$med, 'artnr' => '4711', 'einheit' => 'Karton', 'mehrzahl' => 'Kartons', 'mengen' => '2, 5']);
$skal = Bestellung::artikelSpeichern(0, ['name' => 'Einmalskalpelle Fig. 11', 'lieferant' => (string)$med, 'einheit' => 'Packung', 'mehrzahl' => 'Packungen']);
$papier = Bestellung::artikelSpeichern(0, ['name' => 'Druckerpapier A4', 'lieferant' => (string)$buero, 'einheit' => '', 'mengen' => '1']);
check(fehler(fn() => Bestellung::artikelSpeichern(0, ['name' => 'X', 'lieferant' => '999']), 'Lieferanten wählen'), 'Lieferant Pflicht');
check(count(Bestellung::artikel()) === 3 && count(Bestellung::artikel($med)) === 2 && Bestellung::einArtikel($papier)['einheit'] === 'Stück', 'Artikel je Lieferant, Einheit Stück als Vorgabe');
$a = Bestellung::einArtikel($hand);
check(Bestellung::mengeText(1, $a) === '1 Karton' && Bestellung::mengeText(2, $a) === '2 Kartons' && Bestellung::mengeText(3, Bestellung::einArtikel($papier)) === '3 Stück', 'Mengentext');
check(fehler(fn() => Bestellung::lieferantLoeschen($med), 'noch Artikel'), 'Lieferant mit Artikeln nicht löschbar');

// Namensschnipsel-Suche (gleich wie im Browser)
check(Ansicht::passt($a, 'hand nitr') && Ansicht::passt($a, 'NITRIL 4711') && Ansicht::passt($a, 'medizin') && !Ansicht::passt($a, 'hand latex') && Ansicht::passt($a, '  '), 'Suche nach Schnipseln');

// Melden: Standardmenge, Schutz gegen doppeltes Melden, mehr/weniger, setzen
check(Bestellung::melden($hand, 'melden', null, $anna, 1000) === 2, 'melden = kleinste Standardmenge');
check(fehler(fn() => Bestellung::melden($hand, 'melden', null, $ben), 'steht schon auf der Bestellliste (2 Kartons, gemeldet von Anna Muster)'), 'zweites Melden abgelehnt (Doppelbestellung)');
check(Bestellung::melden($hand, 'plus', null, $ben) === 4 && Bestellung::melden($hand, 'minus', null, $ben) === 2, 'bewusst mehr/weniger');
check(Bestellung::einArtikel($hand)['offen_name'] === 'Ben Beispiel', 'letzte Änderung vermerkt');
check(Bestellung::melden($skal, 'setzen', '3', $anna) === 3 && Bestellung::melden($skal, 'setzen', '0', $anna) === 0 && Bestellung::einArtikel($skal)['offen_id'] === null, 'eigene Menge, 0 = entfernen');
check(fehler(fn() => Bestellung::melden($skal, 'setzen', 'viel', $anna), 'ganze Zahl') && fehler(fn() => Bestellung::melden(999, 'melden', null, $anna), 'nicht mehr'), 'falsche Eingaben');
check(fehler(fn() => Bestellung::melden($skal, 'setzen', '99999', $anna), 'ganze Zahl'), 'höchstens vier Stellen');
check(Bestellung::melden($skal, 'minus', null, $anna) === 0 && Bestellung::einArtikel($skal)['offen_id'] === null, 'minus ohne Meldung bleibt 0');
// Zwei Personen melden gleichzeitig: Zwischen Prüfung und Eintragen kommt die Meldung der anderen (hier nachgestellt mit einem Auslöser in der Datenbank).
Speicher::pdo()->exec("CREATE TEMP TRIGGER gleichzeitig BEFORE INSERT ON main.bestellungen WHEN NEW.login = 'ben' BEGIN INSERT INTO bestellungen (artikel, menge, login, name, zeit) VALUES (NEW.artikel, 1, 'anna', 'Anna Muster', 1000); END");
check(fehler(fn() => Bestellung::melden($skal, 'melden', null, $ben), 'steht schon auf der Bestellliste (1 Packung, gemeldet von Anna Muster)'), 'gleichzeitig gemeldet: freundliche Meldung statt Fehlerseite');
check((int)Speicher::pdo()->query("SELECT COUNT(*) FROM bestellungen WHERE artikel = $skal AND bestellt = 0")->fetchColumn() === 1, 'gleichzeitig gemeldet: nur eine offene Zeile');
Bestellung::melden($skal, 'setzen', '0', $anna);
check(Bestellung::melden($skal, 'plus', null, $ben) === 2 && (int)Bestellung::einArtikel($skal)['offen_menge'] === 2, 'gleichzeitig „+“: kommt zur Meldung der anderen dazu');
Speicher::pdo()->exec('DROP TRIGGER gleichzeitig');
Bestellung::melden($skal, 'setzen', '0', $anna);
Bestellung::melden($papier, 'melden', null, $anna);
check(Bestellung::anzahlOffen() === 2 && array_keys(Bestellung::offen()) === [$buero, $med], 'offen je Lieferant');

// Text der Bestellung
$text = Bestellung::text(Bestellung::lieferant($med), Bestellung::offen()[$med], 'Praxis Dr. med. Erika Beispiel', mktime(12, 0, 0, 12, 1, 2026));
check(str_contains($text, 'Kundennummer: 12345') && str_contains($text, 'Datum: 01.12.2026') && str_contains($text, '- 2 Kartons  Untersuchungshandschuhe Nitril, Gr. M (Art.-Nr. 4711)'), 'Bestelltext: ' . $text);

// Bestellen und Schutz gegen Doppelbestellung nach der Bestellung
check(Bestellung::bestellt($med, $ben) === 1 && Bestellung::anzahlOffen() === 1, 'Lieferant bestellt');
check(fehler(fn() => Bestellung::bestellt($med, $ben), 'nichts zu bestellen'), 'nichts mehr offen');
check(fehler(fn() => Bestellung::melden($hand, 'melden', null, $anna), 'vermutlich unterwegs'), 'kürzlich bestellt: Rückfrage');
check(Bestellung::zuletztBestellt($hand)['bestellt_name'] === 'Ben Beispiel' && Bestellung::zuletztBestellt($hand, 14, time() + 15 * 86400) === null, 'zuletzt bestellt, nach 14 Tagen nicht mehr');
check(Bestellung::melden($hand, 'melden', null, $anna, null, true) === 2, 'trotzdem melden');
$b = Bestellung::bestelltListe();
check(count($b) === 1 && $b[0]['artikel_name'] === 'Untersuchungshandschuhe Nitril, Gr. M' && $b[0]['lieferant_name'] === 'Medizinbedarf Beispiel GmbH', 'Liste „Bestellt“');
Bestellung::zuruecknehmen((int)$b[0]['id']);
check(Bestellung::einArtikel($hand)['offen_menge'] === 4 && Bestellung::bestelltListe() === [], 'Zurücknehmen addiert zur neuen Meldung');
Bestellung::bestellt($med, $ben);
Bestellung::zuruecknehmen((int)Bestellung::bestelltListe()[0]['id']);
check((int)Bestellung::einArtikel($hand)['offen_menge'] === 4, 'Zurücknehmen ohne neue Meldung');
check(fehler(fn() => Bestellung::zuruecknehmen(999), 'nicht mehr'), 'unbekannte Bestellung');

// Löschen: offene Meldung fällt weg, danach Lieferant löschbar
Bestellung::artikelLoeschen($papier);
check(Bestellung::anzahlOffen() === 1 && Bestellung::einArtikel($papier) === null, 'Artikel gelöscht samt Meldung');
Bestellung::lieferantLoeschen($buero);
check(Bestellung::lieferant($buero) === null && count(Bestellung::lieferanten()) === 1, 'Lieferant gelöscht');

// Lieferant aus dem Verzeichnis der Basis: Angaben kommen von dort und ziehen nach
$vzDatei = sys_get_temp_dir() . '/tk-vz-' . bin2hex(random_bytes(4)) . '.json';
Bestellung::$verzeichnis = $vzDatei;
check(Bestellung::feste() === [], 'ohne Datei keine Auswahl');
$schreib = static fn(array $e) => file_put_contents($vzDatei, json_encode(['format' => 1, 'eintraege' => (object)$e]));
$schreib(['h:1|' => ['name' => 'Labor Beispiel', 'telefon' => '030 1234567', 'fax' => '', 'email' => 'bestellung@example.org', 'gruppe' => 'Labor'], 'h:2|' => ['name' => '']]);
check(array_keys(Bestellung::feste()) === ['h:1|'], 'nur gültige Einträge');
$lab = Bestellung::lieferantSpeichern(0, ['vz' => 'h:1|', 'name' => 'egal', 'kundennr' => '77', 'email' => 'falsch']);
check(array_intersect_key(Bestellung::lieferant($lab), array_flip(['name', 'telefon', 'email', 'kundennr', 'vz'])) == ['name' => 'Labor Beispiel', 'telefon' => '030 1234567', 'email' => 'bestellung@example.org', 'kundennr' => '77', 'vz' => 'h:1|'], 'Angaben aus dem Verzeichnis');
check(fehler(fn() => Bestellung::lieferantSpeichern(0, ['vz' => 'h:9|']), 'nicht mehr im Verzeichnis'), 'unbekannter Eintrag');
$schreib(['h:1|' => ['name' => 'Labor Beispiel Nord', 'telefon' => '', 'email' => 'neu@example.org']]);
Bestellung::festeNachziehen();
check(Bestellung::lieferant($lab)['name'] === 'Labor Beispiel Nord' && Bestellung::lieferant($lab)['email'] === 'neu@example.org', 'Änderung nachgezogen');
$schreib(['h:3|' => ['name' => 'Anderer']]);
Bestellung::festeNachziehen();
check(Bestellung::lieferant($lab)['vz'] === '' && Bestellung::lieferant($lab)['name'] === 'Labor Beispiel Nord', 'gelöschter Eintrag: Lieferant bleibt, von Hand änderbar');
unlink($vzDatei);
// QR-Code: feste Prüfwerte (gerechnet mit der früheren, langsameren Fassung) – der Code auf dem Etikett darf sich nie ändern
$qr = static fn(string $text): string => md5(json_encode(PraxisherzTasks\Qr::matrix($text)));
check($qr('https://praxisherz.example.org/tasks/bestellung?artikel=12') === '54454293678f078964bb5618b969d34f' && $qr('A') === 'bc1dd6899865542b49929459b8cd9b6f', 'QR-Codes unverändert');
echo "tasks bestellung: in Ordnung\n";
