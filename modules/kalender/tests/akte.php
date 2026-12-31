<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „In die Akte“: Wortlaut, GDT-Datei an diesen PC, zweiter Klick, geänderte Angaben, ungeklärter Ausgang, Quittung, Verlegen, Löschen, ohne Aufruf über FHIR. Nur erfundene Daten; auf den Seiten ist es Dienstag, 12.01.2027, 10:02 Uhr.
require __DIR__ . '/seitenhilfe.php';
use Praxisherz\Core\Verzeichnis;
use PraxisherzKalender\{Akte, Pflege, Speicher, Terminarten, Termine, Zeit};

const PLATZ = '00112233445566aa';
foreach (['patienten', 'meldungen', 'gdt'] as $o) mkdir("$dir/$o", 0770);
$wege = static fn(array $z, array $mehr = []): null => verbinden($dir, [], [], ['t2med_zugang' => $z + ['weg' => 'gdt', 'gdt' => true, 'aufruf' => false, 'ohne' => false, 'ordner' => "$dir/gdt"]] + $mehr);
$wege([]);
Speicher::$data = "$dir/daten";
$am = ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => PLATZ, 'name' => 'Anmeldung', 'online' => true]))];
$k = modul($dir, $am);
PraxisherzPatienten::$ordner = "$dir/patienten"; PraxisherzPatienten::verzeichnis(); Verzeichnis::$ordner = "$dir/patienten"; Verzeichnis::$nurLesen = false; Verzeichnis::zuruecksetzen();
Verzeichnis::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '1970-04-01', 'geschlecht' => 'male'], 'patient');
Terminarten::zeitenSpeichern($k, 'akut', WOCHE);
$dateien = static fn(): array => array_map(static fn(string $f): array => (array)json_decode((string)file_get_contents($f), true), glob("$dir/gdt/gdt-*.json") ?: []);
$leeren = static function () use ($dir): void { foreach (glob("$dir/gdt/*") ?: [] as $f) unlink($f); };
$neu = static fn(string $uhr, array $mehr = [], array $p = MAX): int => Termine::vergeben($k, $mehr + ['terminart' => 'akut', 'tag' => '2027-01-12', 'uhr' => $uhr, 'patient' => $p], 'x')['id'];
$inhalt = static fn(int $id): string => Akte::inhalt($k, $t = Termine::eins($k, $id), Akte::patient($t));
$stand = static fn(int $id): ?string => Akte::lage($k, Termine::eins($k, $id))['stand'] ?? null;

// ==== Wortlaut ====
$id = $neu('10:20', ['anliegen' => ['2', '3'], 'anlass' => 'seit gestern', 'rezept' => '1', 'au' => '1', 'au_ab' => '10.01.2027', 'au_tage' => '4', 'notiz' => 'INTERN nicht zeigen', 'handy' => '0171 2345678']);
$soll = "Angaben zum Termin am 12.01.2027, 10:20 Uhr (Akuttermin, in der Praxis vergeben)\nAnlass: Halsschmerzen, Fieber\nAngabe dazu: seit gestern\nRezept gewünscht\nKrankschreibung gewünscht: 10.01.2027 bis 13.01.2027 (4 Tage)";
check(Akte::text(Termine::eins($k, $id)) === $soll, 'Wortlaut: ' . Akte::text(Termine::eins($k, $id)));
$t = Termine::eins($k, $id);
check(str_ends_with(Akte::text(['au' => ['ab' => '2027-01-11', 'tage' => 1]] + $t), 'Krankschreibung gewünscht: nur 11.01.2027'), 'ein einzelner Tag');
check(str_contains(Akte::text(['au' => null, 'au_fragen' => true, 'fuer' => 'kind', 'quelle' => 'homepage'] + $t), "online gebucht)\n") && str_ends_with(Akte::text(['au' => null, 'au_fragen' => true, 'fuer' => 'kind'] + $t), "Zeitraum noch zu klären\nGebucht für das eigene Kind"), 'Zeitraum unklar, für das Kind');
$leer = $neu('10:25');
check(Akte::text(Termine::eins($k, $leer)) === '' && $stand($leer) === null, 'nichts gewählt, nichts zu zeigen');

// ==== Seite und Klick ====
$h = anfrage('/', null, 'kalender', $am)['html'];
check(substr_count($h, 'name="aktion" value="akte"') === 1 && str_contains($h, '</svg>In die Akte</button>') && str_contains($h, 'Rezept gewünscht'), 'ein Knopf, nur wo etwas gewählt ist');
check(!Speicher::zahl('SELECT COUNT(*) FROM akte'), 'Ansehen schreibt nichts');
$klick = static fn(int $id, ?string $inh = null, string $rechte = 'kalender', ?array $server = null): array => $tun(['aktion' => 'akte', 'id' => (string)$id, 'inhalt' => $inh ?? $inhalt($id), 'von_tag' => '2027-01-12'], $rechte, $server ?? $am);
check(str_contains($text($klick($id, null, 'einstellen')), 'Recht') && str_contains($text($klick($id, 'falsch')), 'inzwischen geändert') && !$dateien(), 'Recht, anderer Stand');
check(str_contains($text($klick($id, null, 'kalender', [])), 'kennt diesen PC nicht') && !$dateien() && $stand($id) === '', 'nie an irgendeinen PC: ' . $text($klick($id, null, 'kalender', [])));
$a = $klick($id);
$d = $dateien();
check($text($a) === 'An den PC für T2med übergeben.' && !preg_match('/Muster|4711|Hals|Rezept/', $a['ort']) && str_contains($a['ort'], 'id=' . $id), $a['ort'] . $text($a));
check(count($d) === 1 && $d[0]['aktion'] === 'kalender' && $d[0]['platz'] === PLATZ && $d[0]['patient']['nummer'] === '4711' && $d[0]['patient']['geburtsdatum'] === '1970-04-01' && $d[0]['patient']['geschlecht'] === 'male' && $d[0]['text'] === $soll && !preg_match('/INTERN|2345678/', (string)json_encode($d)), 'GDT-Datei: ' . json_encode($d));
check($text($klick($id)) === 'Diese Angaben sind schon in der Akte.' && count($dateien()) === 1 && $stand($id) === 'wartet', 'zweiter Klick schreibt nichts');
check(str_contains(anfrage('/', null, 'kalender', $am)['html'], 'wartet auf den PC (') && !str_contains(anfrage('/', null, 'kalender', $am)['html'], 'value="akte"'), 'Anzeige wartet');
$z = Akte::am($id);
check(!preg_match('/Hals|Fieber|gestern|Mustermann/', (string)json_encode($z, JSON_UNESCAPED_UNICODE)), 'in der Datenbank kein lesbarer Inhalt');

// ==== Quittung ====
$quittung = static function (string $stand, string $t = '') use ($dir, $id): void { $n = Akte::am($id)['gdt']; @unlink("$dir/gdt/gdt-$n.json"); file_put_contents("$dir/gdt/quittung-$n.json", json_encode(['stand' => $stand, 'text' => $t, 'zeit' => time()])); };
$quittung('fehler', 'Ordner nicht beschreibbar');
check($stand($id) === 'fehler' && str_contains(anfrage('/', null, 'kalender', $am)['html'], 'Noch einmal in die Akte'), 'nicht geschrieben');
check($text($klick($id)) === 'An den PC für T2med übergeben.' && count($dateien()) === 1, 'dann geht es noch einmal');
$quittung('ok'); Pflege::lauf($k);
check($stand($id) === 'da' && Akte::am($id)['gdt_stand'] === 'ok' && !glob("$dir/gdt/quittung-*") && str_contains(anfrage('/', null, 'kalender', $am)['html'], 'An die Akte übergeben ('), 'geschrieben');

// ==== Angaben geändert, verlegt, zurückgenommen ====
Termine::angabenAendern($k, $id, ['anliegen' => ['2'], 'anlass' => 'seit gestern', 'patient' => MAX], 'x');
check($stand($id) === 'neu' && str_contains(anfrage('/', null, 'kalender', $am)['html'], 'Neu in die Akte'), 'geänderte Angaben: ' . $stand($id));
check($text($klick($id)) === 'An den PC für T2med übergeben.' && !str_contains($dateien()[0]['text'], 'Rezept'), 'neuer Stand geht hinaus');
$leeren();
$v = Termine::verlegen($k, $id, ['tag' => '2027-01-14', 'uhr' => '10:45'], 'x')['id'];
check($stand($v) === 'da' && Akte::am($id) === null && str_contains($text($klick($id)), 'abgesagt oder verlegt') && !$dateien(), 'Vermerk zieht mit, Verlegen allein ist keine Änderung');
check(Termine::verlegenZurueck($k, $v, 'x') === $id && $stand($id) === 'da' && Akte::am($v) === null, 'Verlegung zurückgenommen');

// ==== Vor dem Termintag nur im Menü; ohne Patientennummer; Verzeichnis hilft ====
$spaeter = Termine::vergeben($k, ['terminart' => 'akut', 'tag' => '2027-01-14', 'uhr' => '10:00', 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max', 'geburtsdatum' => '1970-04-01'], 'anliegen' => ['2']], 'x')['id'];
$h = anfrage('/?tag=2027-01-14', null, 'kalender', $am)['html'];
check(str_contains($h, '>Angaben in die Akte</button>') && !str_contains($h, 'kal-akte'), 'vorher nur im Menü');
check($text($klick($spaeter)) === 'An den PC für T2med übergeben.' && $dateien()[0]['patient']['nummer'] === '4711', 'Nummer aus dem Verzeichnis');
$leeren();
$fremd = $neu('10:30', ['anliegen' => ['2']], ['nachname' => 'Unbekannt', 'vorname' => 'Uwe', 'geburtsdatum' => '1980-01-01']);
check(str_contains(anfrage('/', null, 'kalender', $am)['html'], 'Für die Akte fehlt die Patientennummer.') && str_contains($text($klick($fremd)), 'fehlt die Patientennummer') && !$dateien(), 'ohne Nummer');

// ==== Abgebrochen: Es wird gefragt und nie von selbst wiederholt ====
$b = $neu('10:35', ['anliegen' => ['3']]);
$inh = $inhalt($b);
Speicher::tun('INSERT INTO akte(termin, marke) VALUES(?, ?)', [$b, json_encode(['t' => [$inh => ['laeuft', Zeit::jetzt() - 10]], 'v' => 0, 'z' => 0])]);
check($stand($b) === 'laeuft', 'läuft gerade');
Speicher::tun('UPDATE akte SET marke = ? WHERE termin = ?', [json_encode(['t' => [$inh => ['laeuft', Zeit::jetzt() - 7200]], 'v' => 0, 'z' => 0]), $b]);
$h = anfrage('/', null, 'kalender', $am)['html'];
check($stand($b) === 'frage' && str_contains($h, PraxisherzMarke::FRAGE) && str_contains($h, 'name="steht" value="ja"') && str_contains($h, 'name="steht" value="nein"'), 'Frage');
check(str_contains($text($klick($b)), 'nicht sicher') && !$dateien(), 'kein zweiter Eintrag: ' . $text($klick($b)));
$antwort = static fn(string $steht, string $kennung): array => $tun(['aktion' => 'akte-nachgesehen', 'id' => (string)$b, 'inhalt' => $inh, 'kennung' => $kennung, 'steht' => $steht, 'von_tag' => '2027-01-12'], 'kalender', $am);
$kennung = Akte::lage($k, Termine::eins($k, $b))['kennung'];
check(str_contains($text($antwort('ja', 'alt')), 'geändert') && str_contains($text($antwort('', $kennung)), 'wählen'), 'alte Seite, ohne Wahl');
$vorher = Akte::am($b)['marke'];
check(str_contains($text($antwort('ja', $kennung)), 'steht in der Akte') && $stand($b) === 'da' && !$dateien(), 'Ja');
Speicher::tun("UPDATE akte SET marke = ?, zeit = 0, inhalt = '' WHERE termin = ?", [$vorher, $b]);
check($text($antwort('nein', $kennung)) === 'An den PC für T2med übergeben.' && count($dateien()) === 1, 'Nein schreibt genau einmal');
$leeren();

// ==== Kein Weg eingeschaltet: alles wie immer ====
$wege(['gdt' => false, 'weg' => 'fhir']);
$c = $neu('10:40', ['anliegen' => ['3']]);
check(Akte::lage(modul($dir, $am), Termine::eins($k, $c)) === null, 'ohne Weg kein Knopf');

// ==== Ohne Aufruf über FHIR (nur nach Freigabe): feste Eintragsart, kein GDT ====
file_put_contents("$dir/zugang", ''); @mkdir("$dir/z", 0700); file_put_contents("$dir/z/kalender.json", json_encode(['token' => 'erfunden', 'bis' => time() + 3600, 'base_url' => 'https://t2med.example.org/fhir']));
$wege(['ohne' => true], ['t2med' => ['base_url' => 'https://t2med.example.org/fhir', 'api_key' => 'erfunden'], 't2med_geraet' => ['datei' => "$dir/z/kalender.json"]]);
$f = new class { public array $weg = []; public bool $unklar = false;
    public function kontextOhneAkte(array $z, array $p): array { return ['kontext' => 'kontext-1', 'patient' => $p]; }
    public function transaktionSenden(string $token, array $b): void { $this->weg[] = $b; if ($this->unklar) throw new PraxisherzUnklar('Zeit abgelaufen'); } };
PraxisherzRueckweg::$fhirFabrik = static fn(array $v): object => $f;
$k2 = modul($dir, $am);
check(str_starts_with(Akte::eintragen($k2, $c, $inhalt($c), 'x'), 'In die Akte eingetragen.') && !$dateien() && count($f->weg) === 1, 'über FHIR');
$r = $f->weg[0]['entry'][0]['resource'];
check(str_contains($r['meta']['profile'][0], 'FhirApiObservationAnamnese') && str_contains($r['valueString'], 'Anlass: Fieber'), 'Eintragsart Anamnese');
$f->unklar = true;
$e = $neu('10:45', ['anliegen' => ['3']]);
check(str_contains(scheitert(static fn() => Akte::eintragen($k2, $e, $inhalt($e), 'x'), InvalidArgumentException::class, 'unklar'), 'nicht sicher') && $stand($e) === 'frage' && !$dateien(), 'ungeklärt: gefragt, nicht per GDT wiederholt');

// ==== Löschen mit dem Termin ====
Zeit::$jetzt += 40 * 86400;
Pflege::loeschen();
check(Speicher::zahl('SELECT COUNT(*) FROM akte') === 0 && Speicher::zahl('SELECT COUNT(*) FROM termine') === 0, 'mit dem Termin gelöscht');
echo "ok akte\n";
