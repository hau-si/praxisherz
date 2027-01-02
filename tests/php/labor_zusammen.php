<?php
declare(strict_types=1);
// Zusatzwerte zur Blutabnahme mit den echten Modulen: Kalender (Wunsch, Blut) → Kasse (rechnet) → Signatur (Vertrag) → Kasse (Zahlung) → Kalender (Stand). Geprüft wird das gemeinsame Format aus
// docs/MODUL-SCHNITTSTELLE.md („Laborauftrag am Termin“): in Vorschau, Vertrag und Rechnung dieselben Posten, ohne Unterschrift kein Geld. Pad, SumUp und T2med sind nachgestellt. Nur erfundene Daten.
$wurzel = dirname(__DIR__, 2);
require $wurzel . '/modules/kasse/tests/kassen-hilfe.php';
require $wurzel . '/modules/signatur/src/bootstrap.php';
require $wurzel . '/modules/kalender/src/bootstrap.php';
use PraxisherzKalender\{Laborauftrag, Speicher as Kalenderspeicher, Terminarten, Termine, Zeit};
use PraxisherzKasse\{App, Config, Laborauftraege, Laborpakete, Versand, Vertraege};
use PraxisherzSignatur\{Ablage, Seite, Speicher as Signaturspeicher, Vertrag};

$ordner = testordner('labor-zusammen');
date_default_timezone_set('Europe/Berlin');
$aus = $ordner . '/austausch';
foreach (['fragebogen', 'signatur', 'sono', 'kalender', 'nichts'] as $m) mkdir("$aus/$m", 0770, true);
foreach (['kalender', 'signatur', 'schluessel', 'verb'] as $m) mkdir("$ordner/$m", 0700);
foreach (['kalender', 'signatur'] as $m) file_put_contents("$ordner/schluessel/$m.key", str_repeat('ab', 32));
Versand::$austausch = "$aus/fragebogen"; Versand::$austauschSignatur = "$aus/signatur"; Vertraege::$austauschSono = "$aus/sono"; Laborauftraege::$austausch = "$aus/kalender";
Laborauftrag::$austausch = "$aus/kalender"; Ablage::$austausch = "$aus/signatur"; Signaturspeicher::$data = "$ordner/signatur"; Kalenderspeicher::$data = "$ordner/kalender";
PraxisherzKalender\Terminbogen::$austausch = PraxisherzKalender\Anliegen::$austausch = "$aus/nichts"; PraxisherzPatienten::$ordner = '/nirgends';
PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Beispiel'], "$ordner/verbindungen"));
$k = $GLOBALS['kal_test_modul'] = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'kalender', 'PRAXISHERZ_MENUE' => rawurlencode('{"apps":{"/kasse/":"Kasse"},"ids":{"/kasse/":"kasse"}}')], "$ordner/verb", "$ordner/schluessel");
Zeit::$jetzt = (int)strtotime('today 09:00'); $heute = date('Y-m-d', Zeit::$jetzt);      // die Kasse rechnet mit dem echten Tag
$werte = testwerte($ordner); $werte['sumup'] = ['mode' => 'mock'] + $werte['sumup']; $werte['fhir'] = ['mode' => 'mock'] + $werte['fhir'];
$werte['practice'] = ['name' => 'Praxis Dr. med. Erika Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt', 'contact' => ''] + ($werte['practice'] ?? []);
$app = new App(new Config($werte)); $app->db->migrate();
$gleich = static function (mixed $ist, mixed $soll, string $was): void { pruefe($ist === $soll, $was . ': ' . json_encode($ist, JSON_UNESCAPED_UNICODE) . ' statt ' . json_encode($soll, JSON_UNESCAPED_UNICODE)); };
$kasse = static function () use ($app): void { $app->vertraegeAbgleichen(); PraxisherzKasse\Laboranlaesse::listeSchreiben($app->db); };
$kasse();

// Termin und Wunsch im Kalender, mit der echten Liste der Kasse
$art = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 5]); Kalenderspeicher::tun('UPDATE terminarten SET labor = 1, aktiv = 1 WHERE kennung = ?', [$art]);
$geburt = ((int)date('Y') - 57) . '-01-01';
$id = Termine::vergeben($k, ['terminart' => $art, 'tag' => $heute, 'uhr' => '10:00', 'patient' => ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => $geburt], 'einschieben' => '1', 'mehr' => '1', 'schon' => '1'], 'Carla')['id'];
$liste = Laborauftrag::liste(); pruefe($liste !== null && isset($liste['pakete']['leber-niere'], $liste['pakete']['vitamin-d']) && $liste['versicherungen'] === Laborpakete::VERSICHERUNGEN && count($liste['werte']) === count(Laborpakete::einzelwerte()), 'Der Kalender liest die Liste der Kasse');
$form = static fn(array $m, int $f): array => $m + ['fassung' => (string)$f, 'anlass' => '', 'versicherung' => 'privat'];
Laborauftrag::speichern($k, $id, $form(['pakete' => ['leber-niere', 'vitamin-d'], 'werte' => [Laborauftrag::beschriftung($liste['werte']['z3621'])], 'laborname' => ['Zink'], 'laborpreis' => ['']], 0), 'Carla');
$lage = static function () use ($k, $id, $kasse): string { Laborauftrag::abgleichen($k); $kasse(); Laborauftrag::abgleichen($k); $l = Laborauftrag::lage($k, (array)Termine::eins($k, $id)); return $l['naechster'] . '|' . ($l['vertrag'] ? 'ja' : 'nein') . '|' . $l['zahlung']; };
$gleich($lage(), 'vertrag|nein|', 'zuerst der Vertrag');
$kennung = PraxisherzKalender\Laborwunsch::am($k, $id)['kennung'];

// Kasse: Karte rechnet wie die Vorschau in den Einstellungen; Zahlung ohne Unterschrift geht nicht
parse_str((string)parse_url($app->laborVisit($kennung)['url'], PHP_URL_FRAGMENT), $f); $t = $app->exchange($f['launch'], null); $v = $app->visit($app->browser($t['cookie']), $t['visit_id']);
$c = $app->state($v, ['csrf' => 'x'])['labor'];
$soll = (new Laborpakete($app->db))->auswahl(['leber-niere', 'vitamin-d'], 57, '', 'privat', ['3621'], true);
$gleich([$c['summe_cents'], array_column($c['laborwerte'], 'name'), $c['hindernis']], [$soll['summe_cents'], ['Vitamin D', 'Zink'], ''], 'gleiche Rechnung wie die Vorschau');
abgelehnt(fn() => $app->start($v, ['request_id' => 'labor-zusammen-1', 'method' => 'cash', 'labor' => 1, 'ohne_unterschrift' => true]), 'ohne Unterschrift');

// Vertrag in Signatur mit der Übergabe, wie sie laborauftrag.js baut
$x = $app->laborVertrag($v, ['fassung' => 1]);
$vorlage = array_values(array_filter(Seite::vorlagen(), Seite::fuerLabor(...)))[0];
$vid = Seite::vorgangAnlegen(['vorlage_id' => $vorlage['id'], 'patient' => 'Mustermann, Max', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => $geburt, 'nummer' => $x['nummer'], 'quelle' => 'kasse', 'quelle_ref' => $v['id'],
    'leistungen_json' => json_encode(array_map(static fn(array $p): array => ['code' => $p['code'], 'label' => $p['name'], 'cent' => $p['preis_cents']], $x['posten'])),
    'labor_json' => json_encode(['id' => $x['id'], 'werte' => array_map(static fn(array $w): array => ['name' => $w['name'], 'preis' => $w['schon'] ? 0 : $w['preis_cents']], $x['laborwerte'])])], 'anna', ['name' => 'Praxis Dr. Beispiel']);
$vertrag = Seite::vorgang($vid);
foreach ($x['posten'] as $p) pruefe(str_contains($vertrag['text'], $p['name']), 'im Vertrag fehlt ' . $p['name']);
pruefe(str_contains($vertrag['text'], 'Summe: ' . number_format($x['summe_cents'] / 100, 2, ',', '.') . ' Euro') && str_contains($vertrag['text'], '– Zink: Preis nennt das Labor') && preg_match('/– Vitamin D: etwa \d+,\d\d €/u', $vertrag['text']) === 1, 'Vertrag: ' . $vertrag['text']);
$gleich($lage(), 'vertrag|nein|', 'am Pad, noch nicht unterschrieben');
Signaturspeicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=? WHERE id=?")->execute([time(), $vid]);
pruefe(Vertrag::melden(Seite::vorgang($vid)), 'Signatur meldet den Vertrag');
$gleich($lage(), 'blut|ja|', 'unterschrieben: jetzt das Blut');
abgelehnt(fn() => $app->start($v, ['request_id' => 'labor-zusammen-2', 'method' => 'cash', 'labor' => 1]), 'keine Vorkasse');

// Blut abgenommen, zahlen, Stand zurück
Laborauftrag::blut($k, $id, false, 'Carla');
$gleich($lage(), 'zahlung|ja|', 'jetzt die Zahlung');
$z = $app->start($v, ['request_id' => 'labor-zusammen-3', 'method' => 'cash', 'labor' => 1]);
$gleich([$z['amount_cents'], $z['payment_status'], $lage()], [$x['summe_cents'], 'successful', '|ja|bezahlt'], 'bezahlt, der Kalender weiß es');
$rechnung = (string)$app->db->one('SELECT invoice_json FROM payments WHERE id=?', [$z['id']])['invoice_json'];
$gleich([array_column(json_decode($rechnung, true)['items'], 'goae_code'), preg_match('/Vitamin D|Zink/', $rechnung)], [array_column($x['posten'], 'code'), 0], 'Rechnung wie Vertrag, ohne Werte vom Labor');
abgelehnt(static function () use ($k, $id, $form): void { try { Laborauftrag::speichern($k, $id, $form(['pakete' => []], 1), 'Carla'); } catch (InvalidArgumentException $e) { throw new PraxisherzKasse\Problem($e->getMessage()); } }, 'bezahlt: Werte gesperrt');

// Storno gibt frei; geänderte Werte brauchen eine neue Unterschrift
$app->storno($z['id'], '', 'anna'); $gleich($lage(), 'zahlung|ja|', 'nach dem Storno');
Laborauftrag::speichern($k, $id, $form(['pakete' => ['leber-niere']], 1), 'Carla'); $gleich($lage(), '|nein|', 'andere Werte');
abgelehnt(fn() => $app->start($v, ['request_id' => 'labor-zusammen-4', 'method' => 'cash', 'labor' => 2]), 'alte Unterschrift gilt nicht für anderes');
Laborauftrag::speichern($k, $id, $form(['pakete' => ['leber-niere', 'vitamin-d'], 'werte' => ['3621'], 'laborname' => ['Zink'], 'laborpreis' => ['']], 2), 'Carla'); $gleich($lage(), 'zahlung|ja|', 'wieder dieselben Werte: Die Unterschrift gilt noch');
// Absage: Der Auftrag gilt nicht mehr
Kalenderspeicher::tun("UPDATE termine SET stand = 'gebucht' WHERE id = ?", [$id]); Termine::absagen($k, $id, 'Carla'); $lage();
$gleich([$app->state($v, ['csrf' => 'x'])['labor']['gilt'], is_file("$aus/kalender/wunsch/$kennung.json")], [false, false], 'abgesagt');
foreach (glob("$aus/kalender/{stand,wunsch}/*", GLOB_BRACE) ?: [] as $f) {
    // Verschlüsseltes erst zurück in Bytes wandeln: In den Buchstaben von Base64 und in Zeitstempeln stünde „Zink“ oder „4711“ sonst ab und zu durch Zufall
    $roh = (string)preg_replace_callback('~[A-Za-z0-9+/_-]{24,}={0,2}~', static fn(array $m): string => (string)base64_decode(strtr($m[0], '-_', '+/')), str_replace('\\/', '/', (string)file_get_contents($f)));
    pruefe(!preg_match('/Muster|Zink|leber|(?<!\d)4711(?!\d)/i', $roh), 'Klartext im Austausch');
}
echo "Zusatzwerte zur Blutabnahme: Kalender, Kasse und Signatur zusammen in Ordnung.\n";
