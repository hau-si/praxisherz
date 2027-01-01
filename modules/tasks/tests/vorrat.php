<?php
declare(strict_types=1);
// Modul tasks: Vorrat mit Ablaufdatum (Lagerorte, Vorlauf, Nachbestellen, Ersetzt, Automatik) sowie Gruppen und SSB der Bestellartikel. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();
use PraxisherzTasks\{Ansicht, Bestellung, Speicher, Vorrat};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/tasks-vorrat-' . bin2hex(random_bytes(4));
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = $dir;
$anna = ['login' => 'anna', 'name' => 'Anna Muster'];
$heute = '2026-12-02';
$zeit = mktime(12, 0, 0, 12, 2, 2026);

// Vorgaben: zwei Lagerorte, drei Gruppen, Vorlauf 2 Monate, keine Automatik
check(array_column(Vorrat::orte(), 'name') === ['Notfallkoffer', 'Medikamentenvorrat'] && array_column(Bestellung::gruppen(), 'name') === ['Medikamente', 'Medizinbedarf', 'Büro'], 'Lagerorte und Gruppen vorgegeben');
check(Vorrat::vorlauf() === 2 && !Vorrat::automatisch(), 'Vorlauf 2 Monate, Automatik aus');
[$koffer, $schrank] = array_map('intval', array_column(Vorrat::orte(), 'id'));

// Ablaufdatum: Datum oder Monat von der Packung
check(Vorrat::ablauf('2027-01-31') === '2027-01-31' && Vorrat::ablauf('5.3.2027') === '2027-03-05' && Vorrat::ablauf('02/2028') === '2028-02-29' && Vorrat::ablauf('11.2026') === '2026-11-30'
    && Vorrat::ablauf('2027-04') === '2027-04-30' && Vorrat::ablauf('') === '', 'Ablaufdatum aus Datum oder Monat');
check(fehler(fn() => Vorrat::ablauf('13/2027'), 'Monat') && fehler(fn() => Vorrat::ablauf('31.02.2027'), 'gibt es nicht') && fehler(fn() => Vorrat::ablauf('bald'), 'Datum'), 'falsches Ablaufdatum abgelehnt');

// Zustand: abgelaufen ab dem Tag nach dem Ablauf, Vorlauf in Monaten (Standard oder je Artikel)
check(Vorrat::stufe(['ablauf' => '2026-12-01'], $heute)[0] === 'err' && Vorrat::stufe(['ablauf' => '2026-12-02'], $heute) === ['warn', 'läuft heute ab'], 'abgelaufen erst nach dem Ablauftag');
check(Vorrat::stufe(['ablauf' => '2027-02-02'], $heute) === ['warn', 'in 62 Tagen'] && Vorrat::stufe(['ablauf' => '2027-02-03'], $heute)[0] === 'ok', 'Vorlauf 2 Monate auf den Tag');
check(Vorrat::stufe(['ablauf' => '2027-03-31', 'vorlauf' => 4], $heute)[0] === 'warn' && Vorrat::stufe(['ablauf' => '2027-03-31', 'vorlauf' => 0], $heute)[0] === 'ok' && Vorrat::stufe(['ablauf' => ''], $heute)[0] === 'ok', 'eigener Vorlauf, ohne Ablauf in Ordnung');

// Bestellartikel mit Gruppe und SSB
$apo = Bestellung::lieferantSpeichern(0, ['name' => 'Apotheke am Markt']);
$gr = array_column(Bestellung::gruppen(), 'id', 'name');
$adrArt = Bestellung::artikelSpeichern(0, ['name' => 'Adrenalin-Fertigspritze', 'lieferant' => (string)$apo, 'gruppe' => (string)$gr['Medikamente'], 'ssb' => '1', 'einheit' => 'Stück', 'mengen' => '2']);
$papier = Bestellung::artikelSpeichern(0, ['name' => 'Druckerpapier A4', 'lieferant' => (string)$apo]);
$a = Bestellung::einArtikel($adrArt);
check($a['gruppe_name'] === 'Medikamente' && (int)$a['ssb'] === 1 && (int)Bestellung::einArtikel($papier)['gruppe'] === 0, 'Artikel mit Gruppe und SSB');
check(Ansicht::passt($a, 'ssb medika') && Ansicht::passt($a, 'sprechstunden') && !Ansicht::passt(Bestellung::einArtikel($papier), 'ssb'), 'Suche findet Gruppe und SSB');
check(fehler(fn() => Bestellung::artikelSpeichern(0, ['name' => 'X', 'lieferant' => (string)$apo, 'gruppe' => '999']), 'Gruppe gibt es nicht'), 'unbekannte Gruppe');
$nach = Bestellung::nachGruppen(Bestellung::artikel());
check(array_column($nach, 'name') === ['Medikamente', 'Ohne Gruppe'] && count($nach[0]['artikel']) === 1, 'Artikel nach Gruppen, „Ohne Gruppe“ zuletzt');
$labor = Bestellung::gruppeSpeichern(0, 'Labor');
check(fehler(fn() => Bestellung::gruppeSpeichern(0, 'labor'), 'gibt es schon') && Bestellung::gruppeSpeichern($labor, 'Laborbedarf') === $labor && count(Bestellung::gruppen()) === 4, 'Gruppe anlegen und umbenennen');
Bestellung::gruppeLoeschen((int)$gr['Medikamente']);
check((int)Bestellung::einArtikel($adrArt)['gruppe'] === 0 && Bestellung::einArtikel($adrArt)['gruppe_name'] === '' && count(Bestellung::gruppen()) === 3, 'Gruppe gelöscht, Artikel bleibt ohne Gruppe');

// Positionen anlegen
$adr = Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'Adrenalin 1 mg/ml', 'fach' => 'Fach Medikamente', 'art' => 'medikament', 'ssb' => '1', 'menge' => '5 Ampullen', 'ablauf' => '2026-11-30', 'artikel' => (string)$adrArt]);
$glu = Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'Glukose 40 %', 'ablauf' => '01/2027', 'menge' => '3 Stück']);
$defi = Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'Defi-Elektroden', 'ablauf' => '2027-03-31', 'vorlauf' => '4']);
$beutel = Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'Beatmungsbeutel', 'ablauf' => '']);
$ibu = Vorrat::speichern(0, ['ort' => (string)$schrank, 'name' => 'Ibuprofen 400', 'ablauf' => '2027-09-30']);
check(fehler(fn() => Vorrat::speichern(0, ['ort' => '99', 'name' => 'X']), 'Lagerort wählen') && fehler(fn() => Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => '']), 'fehlt')
    && fehler(fn() => Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'X', 'vorlauf' => '99']), 'Vorlauf') && fehler(fn() => Vorrat::speichern(0, ['ort' => (string)$koffer, 'name' => 'X', 'artikel' => '999']), 'Bestellartikel'), 'Eingaben geprüft');
$l = Vorrat::liste($koffer, $heute);
check(array_column($l, 'name') === ['Adrenalin 1 mg/ml', 'Glukose 40 %', 'Defi-Elektroden', 'Beatmungsbeutel'] && array_column($l, 'stufe') === ['err', 'warn', 'warn', 'ok'] && $l[0]['artikel_name'] === 'Adrenalin-Fertigspritze', 'Liste nach Ablauf, ohne Ablauf zuletzt');
$z = Vorrat::zaehlung($koffer, $heute);
check($z === ['abgelaufen' => 1, 'bald' => 2, 'ok' => 1, 'offen' => 3, 'naechster' => '2027-01-31'] && Vorrat::zaehlung(0, $heute)['ok'] === 2 && count(Vorrat::faellig(0, $heute)) === 3, 'Zählung: ' . json_encode($z));

// Nachbestellen: mit Bestellartikel auf die Bestellliste (Standardmenge), ohne nur gemerkt
check(Vorrat::nachbestellen($adr, $anna, $zeit) === 'liste' && (int)Bestellung::einArtikel($adrArt)['offen_menge'] === 2 && Bestellung::einArtikel($adrArt)['offen_name'] === 'Anna Muster', 'Nachbestellen setzt den Artikel auf die Bestellliste');
check(Vorrat::nachbestellen($adr, $anna, $zeit) === 'liste' && (int)Bestellung::einArtikel($adrArt)['offen_menge'] === 2, 'zweimal Nachbestellen verdoppelt nicht');
check(Vorrat::nachbestellen($glu, $anna, $zeit) === 'gemerkt' && Bestellung::anzahlOffen() === 1, 'ohne Bestellartikel nur gemerkt');
$p = Vorrat::position($glu, $heute);
check(Vorrat::nachbestellt($p) && $p['nachbestellt_name'] === 'Anna Muster' && Vorrat::position($adr, $heute)['artikel_offen'] === true, 'Stand „nachbestellt“');
check(Vorrat::zaehlung($koffer, $heute)['offen'] === 2, 'Abgelaufenes bleibt offen, Nachbestelltes im Vorlauf nicht');
Vorrat::nachbestelltZurueck($glu);
check(!Vorrat::nachbestellt(Vorrat::position($glu, $heute)), 'Nachbestellt zurückgenommen');
Vorrat::nachbestellen($glu, $anna, $zeit);

// Ersetzt: neues Ablaufdatum, Stand zurückgesetzt
check(fehler(fn() => Vorrat::ersetzt($adr, '2026-11-01', null, null, $heute), 'Vergangenheit') && fehler(fn() => Vorrat::ersetzt(999, '2028-01-01'), 'nicht mehr'), 'Ersetzt: altes Datum abgelehnt');
Vorrat::ersetzt($adr, '11/2028', '6 Ampullen', 'B77', $heute);
$p = Vorrat::position($adr, $heute);
check($p['ablauf'] === '2028-11-30' && $p['menge'] === '6 Ampullen' && $p['charge'] === 'B77' && (int)$p['nachbestellt'] === 0 && $p['stufe'] === 'ok', 'Ersetzt trägt das neue Ablaufdatum ein');
Vorrat::ersetzt($glu, '', '', null, $heute);
check(Vorrat::position($glu, $heute)['ablauf'] === '' && Vorrat::position($glu, $heute)['menge'] === '3 Stück', 'Ersetzt ohne Ablauf, Menge bleibt');
// Bearbeiten mit neuem Ablaufdatum setzt „nachbestellt“ zurück, sonst nicht
Vorrat::nachbestellen($defi, $anna, $zeit);
Vorrat::speichern($defi, ['ort' => (string)$koffer, 'name' => 'Defi-Elektroden Erwachsene', 'ablauf' => '2027-03-31', 'vorlauf' => '4']);
check((int)Vorrat::position($defi, $heute)['nachbestellt'] > 0, 'Umbenennen lässt „nachbestellt“ stehen');
Vorrat::speichern($defi, ['ort' => (string)$koffer, 'name' => 'Defi-Elektroden Erwachsene', 'ablauf' => '2029-03-31']);
check((int)Vorrat::position($defi, $heute)['nachbestellt'] === 0 && (int)Vorrat::position($defi, $heute)['vorlauf'] === 0, 'neues Ablaufdatum setzt zurück');

// Automatik: nur eingeschaltet, nur mit Bestellartikel, einmal je Ablaufdatum
Bestellung::melden($adrArt, 'setzen', '0', $anna);
Vorrat::speichern($adr, ['ort' => (string)$koffer, 'name' => 'Adrenalin 1 mg/ml', 'ablauf' => '2027-01-15', 'artikel' => (string)$adrArt]);
Vorrat::speichern($glu, ['ort' => (string)$koffer, 'name' => 'Glukose 40 %', 'ablauf' => '2027-01-20']);
check(Vorrat::automatik($zeit, $heute) === 0 && Bestellung::anzahlOffen() === 0, 'Automatik aus: nichts');
check(fehler(fn() => Vorrat::einstellungenSpeichern('0', true), 'Vorlauf') && fehler(fn() => Vorrat::einstellungenSpeichern('25', true), 'Vorlauf'), 'Vorlauf 1 bis 24');
Vorrat::einstellungenSpeichern('3', true);
check(Vorrat::vorlauf() === 3 && Vorrat::automatisch(), 'Einstellungen gespeichert');
check(Vorrat::automatik($zeit, $heute) === 1 && (int)Bestellung::einArtikel($adrArt)['offen_menge'] === 2 && Bestellung::einArtikel($adrArt)['offen_name'] === Vorrat::AUTOMATIK, 'Automatik setzt auf die Bestellliste');
check(!Vorrat::nachbestellt(Vorrat::position($glu, $heute)), 'ohne Bestellartikel bleibt die Aufgabe von Hand');
Bestellung::melden($adrArt, 'setzen', '0', $anna);
Vorrat::nachbestelltZurueck($adr);
check(Vorrat::automatik($zeit, $heute) === 0 && Bestellung::anzahlOffen() === 0, 'Automatik meldet je Ablaufdatum nur einmal');
Vorrat::einstellungenSpeichern('2', false);

// Bestellartikel gelöscht: Verknüpfung fällt weg
Bestellung::artikelLoeschen($adrArt);
check((int)Vorrat::position($adr, $heute)['artikel'] === 0 && Vorrat::nachbestellen($adr, $anna, $zeit) === 'gemerkt', 'gelöschter Bestellartikel: nur noch merken');

// Lagerorte
$kuehl = Vorrat::ortSpeichern(0, 'Kühlschrank');
check(fehler(fn() => Vorrat::ortSpeichern(0, 'kühlschrank'), 'gibt es schon') && fehler(fn() => Vorrat::ortLoeschen($koffer), 'noch Artikel') && count(Vorrat::orte()) === 3, 'Lagerort anlegen, voller Ort nicht löschbar');
Vorrat::ortSpeichern($kuehl, 'Impfstoff-Kühlschrank');
Vorrat::speichern($ibu, ['ort' => (string)$kuehl, 'name' => 'Ibuprofen 400', 'ablauf' => '2027-09-30']);
check(Vorrat::position($ibu)['ort_name'] === 'Impfstoff-Kühlschrank' && Vorrat::liste($schrank) === [], 'Artikel an anderen Ort gelegt');
Vorrat::ortLoeschen($schrank);
Vorrat::loeschen($ibu);
Vorrat::ortLoeschen($kuehl);
check(array_column(Vorrat::orte(), 'name') === ['Notfallkoffer'] && Vorrat::position($ibu) === null, 'Artikel und leere Lagerorte gelöscht');
echo "tasks vorrat: in Ordnung\n";
