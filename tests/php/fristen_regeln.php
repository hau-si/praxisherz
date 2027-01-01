<?php
declare(strict_types=1);
// Löschfristen: PraxisherzFristen in den Modulen ($k->fristen()), Platzbedarf und die Klasse Fristen der Basis. Regeln gleich mit Python: tests/core/test_fristen.py.
require dirname(__DIR__) . '/fristen_attrappe.php';
require dirname(__DIR__, 2) . '/core/php/bootstrap.php';
require dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';
use Praxisherz\Core\{Database, Fristen};

$fehler = 0;
function pruefe(bool $ok, string $text): void { global $fehler; if (!$ok) { $fehler++; fwrite(STDERR, "FEHLER: $text\n"); } }
ini_set('error_log', '/dev/null');
$ordner = sys_get_temp_dir() . '/ph-fristen-' . bin2hex(random_bytes(4));
mkdir($ordner);
$jetzt = (new DateTimeImmutable('2027-06-15 10:00', new DateTimeZone('Europe/Berlin')))->getTimestamp();
$tag = 86400;

// Im Modul: $k->fristen() mit der fristen.json des Beispielmoduls
$k = new PraxisherzModul('beispiel', ['x' => '1'], $ordner);
pruefe($k->fristen()->grenze('auftraege', null, $jetzt) === null, 'Datei der Basis fehlt: nichts löschen');
fristen_attrappe();
pruefe($k->fristen()->grenze('auftraege', null, $jetzt) === $jetzt - 30 * $tag, 'nichts eingestellt: Vorgabe');
pruefe($k->fristen()->grenze('auftraege', 45, $jetzt) === $jetzt - 45 * $tag && $k->fristen()->grenze('auftraege', 3, $jetzt) === $jetzt - 3 * $tag, 'nichts eingestellt: bisheriger Wert des Moduls, auch unter der Untergrenze');
fristen_attrappe(['beispiel.auftraege' => 0]);
pruefe($k->fristen()->grenze('auftraege', 45, $jetzt) === null && $k->fristen()->wert('auftraege', 45) === null && $k->fristen()->text('auftraege') === 'unbegrenzt', 'unbegrenzt');
fristen_attrappe(['beispiel.auftraege' => ['wert' => 7, 'ab' => $jetzt + 100, 'vorher' => 30]]);
$f = $k->fristen();
pruefe($f->grenze('auftraege', null, $jetzt) === $jetzt - 30 * $tag && $f->kommt('auftraege', $jetzt) === ['wert' => 7, 'ab' => $jetzt + 100], 'Kürzen wirkt noch nicht');
pruefe($f->grenze('auftraege', null, $jetzt + 100) === $jetzt + 100 - 7 * $tag && $f->kommt('auftraege', $jetzt + 100) === null, 'Kürzen wirkt nach 24 Stunden');
pruefe($f->endet('auftraege', $jetzt - 20 * $tag, null, $jetzt) === $jetzt + 100 && $f->endet('auftraege', $jetzt, null, $jetzt) === $jetzt + 7 * $tag, '„wird gelöscht am“ kennt das beschlossene Kürzen');
foreach ([[[], true], [null, false], ['{"fristen":', false], ['{"fristen":{"format":1}}', false]] as [$w, $ruht]) {
    fristen_attrappe($w, $ruht);
    pruefe($k->fristen()->grenze('auftraege', 45, $jetzt) === null && $k->fristen()->tag('statistik') === null && $k->fristen()->endet('auftraege', $jetzt) === null && $k->fristen()->wert('auftraege') === 30, 'ruht oder kaputt: nichts löschen, Anzeige geht');
    pruefe($k->fristen()->grenze('zwischenablage', null, $jetzt) === $jetzt - $tag, 'feste Fristen hängen nicht an der Basis');
}
pruefe($k->fristen()->grenze('gibtesnicht') === null, 'nicht beschriebene Frist: nichts löschen');
fristen_attrappe();
pruefe((new PraxisherzModul('beispiel', ['x' => '1'], $ordner))->fristen($ordner . '/fehlt.json')->grenze('auftraege') === null, 'Beschreibung fehlt: nichts löschen');

// Wann verschwindet etwas? Muss zur Grenze passen.
foreach (['tage' => 14, 'monate' => 1, 'jahre' => 3, 'quartale' => 2] as $einheit => $n) foreach (['2027-01-31 08:00', '2028-02-29 23:30', '2027-03-28 03:10', '2026-12-31 12:00'] as $seit) {
    $r = new PraxisherzFristen('x', ['a' => ['einheit' => $einheit, 'vorgabe' => $n]], ['format' => 1, 'werte' => [], 'ruht' => false]);
    $s = (new DateTimeImmutable($seit, new DateTimeZone('Europe/Berlin')))->getTimestamp();
    $e = $r->endet('a', $s, null, $s);
    pruefe($r->grenze('a', null, $e - 2 * $tag) <= $s && $r->grenze('a', null, $e + 2 * $tag) >= $s, "endet passt zur Grenze: $n $einheit ab $seit");
}

// Texte und Auswahl
pruefe(PraxisherzFristen::dauer(1, 'tage', true) === '1 Tag' && PraxisherzFristen::dauer(2, 'jahre', true) === '2 Jahren' && PraxisherzFristen::dauer(2, 'jahre') === '2 Jahre', 'Wörter');
pruefe($k->fristen()->stufen('auftraege', 45) === [7, 14, 30, 45, 60, 90, 180, 365, 730, 1095, 1825, 3650, 0] && $k->fristen()->stufen('anmeldungen') === [7, 14, 30, 60, 90], 'Stufen');
$z = $k->fristen()->auskunft('auftraege');
pruefe([$z['nach'], $z['link'], $z['kennung'], $z['wert'], $z['zahlen']] === ['30 Tagen', '', 'beispiel.auftraege', 30, null], 'Zeile der Auskunft');
pruefe($k->fristen()->auskunft('auftraege', 0)['nach'] === '' && $k->fristen()->auskunft('auftraege', null, null, 'Anders', '{x}')['nach'] === '{x}', 'unbegrenzt und eigener Text');

// Platzbedarf
$f = $k->fristen();
$gefragt = 0;
$posten = function () use ($jetzt, $tag, &$gefragt): iterable { $gefragt++; for ($i = 0; $i < 30; $i++) yield [$jetzt - $i * $tag - 10, 2000, 2]; };
pruefe($f->auskunft('auftraege', null, $posten)['zahlen'] === null && $gefragt === 0, 'ohne Auftrag der Basis wird nicht gezählt');
putenv('PRAXISHERZ_ZAHLEN=1');
pruefe(is_array($f->auskunft('auftraege', null, $posten)['zahlen']) && $gefragt === 1, 'auf Auftrag wird gezählt');
$n = $f->zahlen('auftraege', $posten, null, $jetzt);
pruefe([$n['anzahl'], $n['bytes'], $n['je_tag'], $n['alter']] === [60, 60000, 2000, 29] && $n['weg']->{7} === 46 && $n['weg']->{30} === 0, 'Zahlen');
pruefe(json_encode($f->zahlen('auftraege', fn() => [], null, $jetzt)['weg'])[0] === '{' && $f->zahlen('auftraege', fn() => [], null, $jetzt)['je_tag'] === null, 'leer: nicht schätzbar');
pruefe($f->zahlen('auftraege', fn() => [[$jetzt - 5 * $tag, 100]], null, $jetzt)['je_tag'] === null, 'wenige Tage Bestand: noch nicht schätzbar');
pruefe($f->zahlen('anmeldungen', fn() => [[$jetzt - 5 * $tag, 600], [$jetzt - 1, 600]], null, $jetzt)['je_tag'] === 200, 'kurze Frist: nach wenigen Tagen schätzbar');
pruefe($f->zahlen('auftraege', fn() => [[$jetzt - 29 * $tag, null]], null, $jetzt)['bytes'] === null, 'Größe unbekannt ist nicht 0');
pruefe($f->zahlen('auftraege', function () { throw new RuntimeException('x'); }) === null, 'Fehler beim Zählen: unbekannt');
PraxisherzFristen::zuruecksetzen(microtime(true) - 1);
pruefe($f->zahlen('auftraege', $posten, null, $jetzt) === null, 'Zeit abgelaufen: unbekannt');
PraxisherzFristen::zuruecksetzen();
putenv('PRAXISHERZ_ZAHLEN');

// Basis: eigene Werte, Ruhen, Paket
$db = new Database($ordner); $db->migrate();
$b = new Fristen($db);
pruefe($b->regeln()->grenze('hausbesuche', null, $jetzt) === $jetzt - 90 * $tag && json_encode($b->paket()['werte']) === '{}', 'Basis ohne eigene Werte');
$db->store(Fristen::SCHLUESSEL, json_encode(['kalender.termine' => ['wert' => 30, 'ab' => 0, 'vorher' => null], 'basis.hausbesuche' => ['wert' => 0, 'ab' => 0, 'vorher' => null]]));
$p = $b->paket();
pruefe($b->regeln()->grenze('hausbesuche', null, $jetzt) === null && preg_match('/^[0-9a-f]{32}$/D', $p['stand']) === 1 && array_keys((array)$p['werte']) === ['basis.hausbesuche', 'kalender.termine'], 'Basis unbegrenzt, Paket sortiert');
file_put_contents($ordner . '/' . Fristen::RUHEN, '1');
pruefe($b->ruht() && $b->regeln()->grenze('notruf') === null, 'Basis ruht nach dem Zurückspielen');
unlink($ordner . '/' . Fristen::RUHEN);
pruefe(!$b->ruht() && $b->regeln()->grenze('notruf') !== null, 'bestätigt');
$db->store(Fristen::SCHLUESSEL, '{kaputt');
pruefe($b->regeln()->grenze('notruf') === null && $b->paket() === null, 'Einstellung unlesbar: nichts löschen, nichts verteilen');

unset($b, $db);
foreach (glob($ordner . '/*') ?: [] as $d) unlink($d);
@rmdir($ordner);
echo $fehler ? "$fehler Fehler\n" : "Löschfristen: alles in Ordnung\n";
exit($fehler ? 1 : 0);
