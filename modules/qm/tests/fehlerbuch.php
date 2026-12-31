<?php
declare(strict_types=1);
// Modul qm: Fehler- und Beschwerdebuch – Migration, Eintragen mit und ohne Namen, eigene Einträge, Maßnahmen getrennt von der Patientenbefragung,
// Punkte für die Teambesprechung, Erledigen, Häufung, Nachweis, Hinweise. Alle Daten erfunden.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzQm\{Befragung, Fehlerbuch, Kuehl, Speicher};
date_default_timezone_set('Europe/Berlin');

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $teil = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { check($teil === '' || str_contains($e->getMessage(), $teil), $msg . ' – Meldung: ' . $e->getMessage()); return; }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}
$dir = sys_get_temp_dir() . '/qm-fehler-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Speicher::$data = $dir . '/daten';
register_shutdown_function(static function () use ($dir) { Speicher::zuruecksetzen(); exec('rm -r ' . escapeshellarg($dir)); });
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$heute = '2026-12-23';

// ---- Migration von Fassung 2 (ausgeliefert mit Basis beta.478) über den Kühlschrank zum Fehlerbuch: Maßnahmen bleiben bei der Befragung ---
$pdo = Speicher::pdo();
check((int)$pdo->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION, 'neue Datenbank hat die aktuelle Fassung');
$schema = static fn(PDO $p): array => $p->query("SELECT type, name, tbl_name FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type, name")->fetchAll(PDO::FETCH_NUM);
$sollSchema = $schema($pdo);
$pdo->exec('DROP TABLE team_danke; DROP TABLE team_fragen; DROP TABLE team_antworten; DROP TABLE team_held; DROP TABLE team_ziele; DROP TABLE team_steck; DROP TABLE team_vorrat;');      // Fassung 7
$pdo->exec('DROP TABLE dateien; DROP TABLE brett; DROP TABLE brett_gelesen; DROP TABLE diskussionen; DROP TABLE diskussion_beitraege; DROP TABLE umfragen; DROP TABLE umfrage_wahl; DROP TABLE umfrage_stimmen; DROP TABLE wissen; DROP TABLE markierungen; DROP TABLE gefaehrdungen; DROP TABLE gefaehrdung_punkte; DROP TABLE lektionen; DROP TABLE lektion_fragen; DROP TABLE lektion_nachweise; DROP TABLE pfade; DROP TABLE pfad_schritte; DROP TABLE pfad_personen; DROP TABLE wundauflagen; DROP TABLE t2vorlagen; ALTER TABLE dokumente DROP COLUMN bereiche; ALTER TABLE dokumente DROP COLUMN notfall');      // Fassung 6
$pdo->exec('DROP TABLE besprechungen; DROP TABLE besprechung_serien; DROP TABLE besprechung_themen; DROP TABLE besprechung_aufgaben; DROP TABLE besprechung_anwesend; DROP TABLE besprechung_lesen; DROP TABLE besprechung_nachtrag;
    DROP TABLE fehlerbuch; DROP INDEX massnahmen_eintrag; ALTER TABLE massnahmen DROP COLUMN eintrag;
    DROP TABLE kuehl_aufbau; DROP TABLE kuehl_dateien; DROP TABLE kuehl_antworten; DROP TABLE kuehl_ereignisse; DROP TABLE kuehl_tage; DROP TABLE kuehl_werte; DROP TABLE kuehl_bereiche; DROP TABLE kuehlschraenke; DROP TABLE einstellungen; PRAGMA user_version = 2');
$pdo->exec("INSERT INTO massnahmen (titel, frage, beschlossen, zustaendig, pruefung, status, ergebnis, erledigt_am, von, angelegt) VALUES ('Alte Maßnahme', 'warten', '2026-10-01', 'Ben Beispiel', '2026-12-01', 'offen', '', '', 'Anna Muster', 1760000000)");
unset($pdo);
Speicher::zuruecksetzen();
$pdo = Speicher::pdo();
check((int)$pdo->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION && Fehlerbuch::zahlen() === ['neu' => 0, 'arbeit' => 0, 'erledigt' => 0], 'Fassung 2 wird umgestellt');
check($schema($pdo) === $sollSchema && Kuehl::hinweise('/qm') === [], 'gleiches Schema wie eine neue Datenbank, ohne Kühlschrank kein Hinweis');
check(count(Befragung::massnahmen()) === 1 && Befragung::massnahmen()[0]['titel'] === 'Alte Maßnahme' && (int)Befragung::massnahmen()[0]['eintrag'] === 0, 'vorhandene Maßnahme bleibt bei der Befragung');
check((int)$pdo->query('PRAGMA secure_delete')->fetchColumn() === 1, 'Gelöschtes wird in der Datei überschrieben');
$alteM = (int)Befragung::massnahmen()[0]['id'];

// ---- Eintragen ------------------------------------------------------------------------------------------------------
$ein = static fn(array $mehr = []): array => $mehr + ['art' => 'fehler', 'bereich' => 'labor', 'tag' => $heute, 'text' => 'Probe zu spät fertig'];
$id = Fehlerbuch::eintragen($ein(['text' => "  Probe  zu spät\r\n\r\n\r\n\r\nKurier war weg \x07 "]), $anna, $heute);
$e = Fehlerbuch::eintrag($id);
check($e['login'] === 'anna' && $e['name'] === 'Anna Muster' && $e['stand'] === 'neu' && $e['text'] === "Probe zu spät\n\nKurier war weg", 'mit Namen eingetragen, Text aufgeräumt');
check(Fehlerbuch::teile($e['text']) === ['Probe zu spät', 'Kurier war weg'], 'erste Zeile = Überschrift');
foreach ([['art' => 'x'], ['art' => ''], ['bereich' => 'keller'], ['text' => " \n "], ['text' => str_repeat('x', 1001)], ['text' => ['x']], ['tag' => ''], ['tag' => '2026-02-30'], ['tag' => '2026-12-24']] as $f)
    wirft(static fn() => Fehlerbuch::eintragen($ein($f), $anna, $heute), 'abgelehnt: ' . json_encode($f));
check(Fehlerbuch::zahlen()['neu'] === 1, 'nichts Halbes gespeichert');
$b = Fehlerbuch::eintragen($ein(['weg' => 'brief']), $anna, $heute);
check(Fehlerbuch::eintrag($b)['weg'] === '', 'Weg nur bei Beschwerden');
Fehlerbuch::loeschen($b);

// ---- Ohne Namen: nichts, was auf die Person oder die Uhrzeit schließen lässt ------------------------------------------
$geheim = ['login' => 'zz-login-zz', 'name' => 'Zz-Name-Zz'];
$pdo->exec("UPDATE massnahmen SET von = 'Anna Muster' WHERE id = $alteM");
check((int)filesize("$dir/daten/qm.db-wal") > 0, 'Schreibprotokoll von SQLite hat Inhalt (Voraussetzung)');
$ohne = Fehlerbuch::eintragen($ein(['ohne' => '1', 'text' => 'Etikett fehlte', 'art' => 'beinahe']), $geheim, $heute);
clearstatcache();
check((int)filesize("$dir/daten/qm.db-wal") === 0, 'Reihenfolge steht auch nicht im Schreibprotokoll von SQLite');
$z = Fehlerbuch::eintrag($ohne);
check($z['login'] === '' && $z['name'] === '' && $z['tag'] === $heute, 'ohne Namen: nur der Tag');
check(array_keys($z) === ['id', 'art', 'bereich', 'tag', 'text', 'login', 'name', 'stand', 'weg', 'antwort', 'team', 'besprochen', 'ergebnis', 'erledigt_am'], 'keine Spalte für Uhrzeit oder Bearbeitende: ' . implode(',', array_keys($z)));
foreach (['', 'anna', 'zz-login-zz'] as $l) {
    check(!Fehlerbuch::eigener($z, $l), "niemandes eigener Eintrag ($l)");
    wirft(static fn() => Fehlerbuch::aendern($ohne, $ein(['text' => 'geändert']), $l, false, $heute), "ohne Namen nicht als eigener änderbar ($l)", 'eigenen Eintrag');
}
check(Fehlerbuch::eintrag($ohne)['text'] === 'Etikett fehlte', 'Text unverändert');
foreach ((array)glob("$dir/daten/*") as $f) if (is_file($f)) check(!str_contains((string)file_get_contents($f), 'zz-login-zz') && !str_contains((string)file_get_contents($f), 'Zz-Name-Zz'), 'in keiner Datei des Moduls: ' . basename($f));
$nr = [];
for ($i = 0; $i < 6; $i++) $nr[] = Fehlerbuch::eintragen($ein(['ohne' => '1', 'text' => "Reihe $i"]), $anna, $heute);
$sortiert = $nr; sort($sortiert);
$abstand = array_map(static fn(int $a, int $b): int => abs($a - $b), array_slice($nr, 1), array_slice($nr, 0, -1));
check(max($abstand) > 1000 && !in_array(1, $abstand, true), 'Nummern sind zufällig, nicht laufend');
array_map(Fehlerbuch::loeschen(...), $nr);

// ---- Eigener Text, solange er neu ist ---------------------------------------------------------------------------------
check(Fehlerbuch::eigener(Fehlerbuch::eintrag($id), 'anna') && !Fehlerbuch::eigener(Fehlerbuch::eintrag($id), 'ben'), 'eigener Eintrag');
Fehlerbuch::aendern($id, $ein(['text' => 'Probe zu spät fertig, Kurier weg']), 'anna', false, $heute);
wirft(static fn() => Fehlerbuch::aendern($id, $ein(), 'ben', false, $heute), 'fremder Eintrag nicht änderbar');
// Haken beim Eintragen vergessen: Name nachträglich entfernen, nur den eigenen
$spaet = Fehlerbuch::eintragen($ein(['text' => 'Haken vergessen']), ['login' => 'anna', 'name' => 'Anna Beispiel'], $heute);
Fehlerbuch::aendern($spaet, $ein(['text' => 'Haken vergessen', 'ohne' => '1']), 'ben', true, $heute);
check(Fehlerbuch::eintrag($spaet)['login'] === 'anna', 'fremden Namen nimmt auch das Recht nicht weg');
Fehlerbuch::aendern($spaet, $ein(['text' => 'Haken vergessen', 'ohne' => '1']), 'anna', false, $heute);
check(Fehlerbuch::eintrag($spaet)['login'] === '' && Fehlerbuch::eintrag($spaet)['name'] === '', 'eigener Name entfernt');
wirft(static fn() => Fehlerbuch::aendern($spaet, $ein(), 'anna', false, $heute), 'danach nicht mehr als eigener änderbar', 'eigenen Eintrag');
Fehlerbuch::loeschen($spaet);
Fehlerbuch::massnahme($id, 0, ['titel' => 'Proben ab 11:30 Uhr bereitstellen', 'zustaendig' => 'Ben Beispiel', 'pruefung' => '2027-01-08'], $anna, $heute);
check(Fehlerbuch::eintrag($id)['stand'] === 'arbeit' && Fehlerbuch::eintrag($id)['name'] === 'Anna Muster', 'Maßnahme ⇒ in Arbeit, Name bleibt');
wirft(static fn() => Fehlerbuch::aendern($id, $ein(), 'anna', false, $heute), 'in Arbeit: eigener Text nicht mehr änderbar');
Fehlerbuch::aendern($id, $ein(['text' => 'Von der Zuständigen geändert']), 'ben', true, $heute);
check(Fehlerbuch::eintrag($id)['text'] === 'Von der Zuständigen geändert' && Fehlerbuch::eintrag($id)['login'] === 'anna', 'mit Recht immer');

// ---- Maßnahmen getrennt von der Befragung --------------------------------------------------------------------------------
$m = Befragung::massnahmen($id)[0];
check($m['von'] === '' && (int)$m['angelegt'] === strtotime('2026-12-23 00:00:00'), 'Maßnahme im Fehlerbuch ohne Person und Uhrzeit');
check(count(Befragung::massnahmen()) === 1 && Befragung::zuPruefen('2027-02-01') === 1, 'Befragung sieht nur ihre Maßnahme');
foreach ([static fn() => Befragung::massnahmeStatus((int)$m['id'], true, $heute), static fn() => Befragung::massnahmeSpeichern((int)$m['id'], ['titel' => 'x', 'beschlossen' => $heute], $anna, $heute),
    static fn() => Fehlerbuch::massnahmeStatus($id, $alteM, true, $heute), static fn() => Fehlerbuch::massnahme($id, $alteM, ['titel' => 'x', 'pruefung' => '2027-01-01'], $anna, $heute),
    static fn() => Fehlerbuch::massnahmeStatus($ohne, (int)$m['id'], true, $heute)] as $i => $f) wirft($f, "fremde Maßnahme nicht erreichbar ($i)", 'nicht gefunden');
Befragung::massnahmeLoeschen((int)$m['id']);
Fehlerbuch::massnahmeLoeschen($id, $alteM);
check(count(Befragung::massnahmen($id)) === 1 && count(Befragung::massnahmen()) === 1, 'Löschen bleibt auf der eigenen Seite');
wirft(static fn() => Fehlerbuch::massnahme($id, 0, ['titel' => ' ', 'pruefung' => '2027-01-08'], $anna, $heute), 'Maßnahme braucht einen Text');
wirft(static fn() => Fehlerbuch::massnahme($id, 0, ['titel' => 'x', 'pruefung' => ''], $anna, $heute), 'Maßnahme braucht „Bis wann?“');
wirft(static fn() => Fehlerbuch::massnahme($id, 0, ['titel' => 'x', 'pruefung' => '2026-12-22'], $anna, $heute), 'nicht vor dem Beschluss');
Fehlerbuch::massnahme($id, (int)$m['id'], ['titel' => 'Proben ab 11 Uhr', 'zustaendig' => '', 'pruefung' => '2027-01-09'], $anna, '2027-01-02');
check(Befragung::massnahmen($id)[0]['titel'] === 'Proben ab 11 Uhr' && Befragung::massnahmen($id)[0]['beschlossen'] === $heute, 'ändern behält den Tag des Beschlusses');

// ---- Überfällig, Hinweise nur mit Zahlen -----------------------------------------------------------------------------------
check(Fehlerbuch::ueberfaellig('2027-01-09') === [] && Fehlerbuch::ueberfaellig('2027-01-10') === [$id => 1], 'überfällig erst am Tag danach');
$h = Fehlerbuch::hinweise('/qm', '2027-01-10');
check(array_column($h, 'titel') === ['1 Maßnahme überfällig', '1 neuer Eintrag'] && array_column($h, 'stufe') === ['err', 'warn'], 'Hinweise: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
$t = json_encode($h, JSON_UNESCAPED_UNICODE);
foreach (['Etikett', 'Zuständigen', 'Anna', 'Labor', 'Proben', (string)$id, (string)$ohne] as $w) check(!str_contains($t, $w), "Hinweise ohne „{$w}“");

// ---- Punkte für die Teambesprechung ------------------------------------------------------------------------------------------
$boese = Fehlerbuch::eintragen($ein(['text' => "Zettel <script>x</script>\nzweite Zeile", 'art' => 'beschwerde', 'bereich' => 'telefon', 'weg' => 'internet']), $anna, $heute);
Fehlerbuch::team($boese, true); Fehlerbuch::team($ohne, true);
Fehlerbuch::besprochen($ohne, true, $heute);
check(count(Fehlerbuch::teamListe()) === 1 && array_column(Fehlerbuch::heuteBesprochen($heute), 'id') === [$ohne] && Fehlerbuch::heuteBesprochen('2026-12-24') === [], 'abgehakt = besprochen');
Fehlerbuch::besprochen($ohne, false, $heute);
check(count(Fehlerbuch::teamListe()) === 2 && Fehlerbuch::eintrag($ohne)['besprochen'] === '', 'Haken wieder weg');
Fehlerbuch::team($boese, false);

// ---- Beschwerde: Weg und Antwort ----------------------------------------------------------------------------------------------
Fehlerbuch::beschwerde($boese, 'antwort', 'ja');
check(Fehlerbuch::eintrag($boese)['weg'] === 'internet' && Fehlerbuch::eintrag($boese)['antwort'] === 'ja', 'Angaben zur Beschwerde');
Fehlerbuch::beschwerde($boese, 'weg', '');
check(Fehlerbuch::eintrag($boese)['weg'] === '', 'Angabe wieder leer');
foreach ([['login', 'x'], ['weg', 'rauchzeichen'], ['antwort', 'vielleicht']] as [$f, $w]) wirft(static fn() => Fehlerbuch::beschwerde($boese, $f, $w), "abgelehnt: $f");
wirft(static fn() => Fehlerbuch::beschwerde($ohne, 'weg', 'brief'), 'nur bei Beschwerden');
Fehlerbuch::aendern($boese, $ein(['text' => 'Zettel']), 'anna', false, $heute);
check(Fehlerbuch::eintrag($boese)['antwort'] === '', 'keine Beschwerde mehr ⇒ Antwort weg');

// ---- Erledigen, wieder öffnen, löschen ------------------------------------------------------------------------------------------
wirft(static fn() => Fehlerbuch::erledigen($id, '  ', $heute), 'Erledigt braucht einen Satz', 'in einem Satz');
Fehlerbuch::erledigen($id, 'Proben stehen um 11 bereit.', '2026-12-30');
$e = Fehlerbuch::eintrag($id);
check($e['stand'] === 'erledigt' && $e['erledigt_am'] === '2026-12-30' && Befragung::massnahmen($id)[0]['status'] === 'erledigt', 'erledigt, offene Maßnahme mit abgeschlossen');
check(Befragung::massnahmen()[0]['status'] === 'offen', 'Maßnahme der Befragung unberührt');
wirft(static fn() => Fehlerbuch::massnahme($id, 0, ['titel' => 'x', 'pruefung' => '2027-02-01'], $anna, $heute), 'erledigt: erst wieder öffnen', 'wieder öffnen');
wirft(static fn() => Fehlerbuch::massnahmeStatus($id, (int)$m['id'], false, $heute), 'erledigt: Maßnahme bleibt');
Fehlerbuch::oeffnen($id);
check(Fehlerbuch::eintrag($id)['stand'] === 'arbeit' && Fehlerbuch::eintrag($id)['erledigt_am'] === '', 'mit Maßnahme wieder in Arbeit');
Fehlerbuch::massnahmeLoeschen($id, (int)$m['id']);
check(Fehlerbuch::eintrag($id)['stand'] === 'neu', 'ohne Maßnahme wieder neu');
Fehlerbuch::massnahme($id, 0, ['titel' => 'Noch eine', 'pruefung' => '2027-01-08'], $anna, $heute);
Fehlerbuch::loeschen($id);
check(Fehlerbuch::eintrag($id) === null && Befragung::massnahmen($id) === [] && count(Befragung::massnahmen()) === 1, 'gelöscht samt Maßnahmen');
wirft(static fn() => Fehlerbuch::loeschen($id), 'zweimal löschen');

// ---- Häufung und Nachweis: zwölf Monate im Kalender --------------------------------------------------------------------------------
foreach (['2025-12-23', '2025-12-24', '2026-03-01'] as $tag) Fehlerbuch::eintragen($ein(['tag' => $tag, 'bereich' => 'rezepte']), $anna, $heute);
check(Fehlerbuch::haeufung($heute) === ['labor' => 2, 'rezepte' => 2], 'Häufung: ' . json_encode(Fehlerbuch::haeufung($heute)));
check(count(Fehlerbuch::nachweis('365', $heute)) === 4 && count(Fehlerbuch::nachweis('alle', $heute)) === 5 && count(Fehlerbuch::nachweis('30', $heute)) === 2, 'Nachweis je Zeitraum');
echo "qm fehlerbuch: alle Tests grün\n";
