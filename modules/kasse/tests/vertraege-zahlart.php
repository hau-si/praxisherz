<?php
declare(strict_types=1);
// Kasse: unterschriebener Vertrag (src/Vertraege.php) zusammen mit den Regeln für Rechnungsnummer und Storno. Jeder Vertrag zählt genau so lange als verbraucht, wie eine
// Zahlung oder offene Rechnung dafür gilt: Überweisung doch mit Karte (abgelehnt, bezahlt, noch einmal), „Ersetzt durch“, Storno, falscher Name, Geldeingang später. Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Catalog, Config, Problem, Versand};

$ordner = testordner('vertragzahlart');
$aus = $ordner . '/austausch';
foreach (['fragebogen', 'signatur/vertrag'] as $m) mkdir("$aus/$m", 0770, true);
Versand::$austausch = "$aus/fragebogen"; Versand::$austauschSignatur = "$aus/signatur";
$app = new App(new Config(testwerte($ordner, ['practice' => ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'],
    'bank' => ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51', 'bic' => 'BYLADEM1001', 'purpose' => 'Rechnung {nummer}'], 'sumup' => ['mode' => 'mock']])), new NetzNachbau());
$app->db->migrate();
$leistung = static function (string $name, string $preis) use ($app): string {
    (new Catalog($app->db, $app->config))->saveService(['label' => $name, 'price' => $preis, 'signature' => true]);
    return (string)$app->db->one('SELECT id FROM services WHERE label=?', [$name])['id'];
};
$A = $leistung('Akupunktur', '45,00'); $B = $leistung('Reiseberatung', '30,00');
$n = 0;
$vertrag = static function (string $name, array $ids, int $cent, array $mehr = []) use ($app, $aus, &$n): void {
    $l = array_map(static fn(string $id): array => ['id' => $id, 'name' => $app->db->one('SELECT label FROM services WHERE id=?', [$id])['label'], 'code' => ''], $ids);
    file_put_contents("$aus/signatur/vertrag/" . substr(hash('sha256', 'z' . ++$n), 0, 16) . '.json', json_encode($mehr + ['format' => 1, 'name' => $name, 'geburtsdatum' => '1970-04-01', 'nummer' => '', 'am' => time() - 60, 'titel' => 'Vertrag', 'betrag' => $cent, 'leistungen' => $l]));
};
$besuch = static function (string $name, array $f = []) use ($app): array {
    $f += ['id' => App::id(), 'context_id' => 'k' . App::id(), 'patient_id' => 'p-' . $name, 'patient_name' => $name, 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '', 'oauth_cipher' => '', 'created_at' => time(), 'expires_at' => time() + 3600];
    $app->db->query('INSERT INTO visits (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
    return $app->db->one('SELECT * FROM visits WHERE id=?', [$f['id']]);
};
$start = static fn(array $v, array $ids, string $art, array $mehr = []): array => $app->start($v, $mehr + ['services' => $ids, 'request_id' => App::id(), 'method' => $art]);
$wechsel = static fn(array $v, array $p, string $art): array => $app->switchMethod($v, ['payment_id' => $p['id'], 'request_id' => App::id(), 'method' => $art]);
$karte = static function (array $v, array $p, string $stand) use ($app): array { $app->mock($v, ['payment_id' => $p['id'], 'status' => $stand]); return $app->poll($v, $p['id']); };
/** Offene Leistungen des Vertrags, wie sie ein anderer Besuch dieses Patienten sieht. */
$offen = static function (string $name) use ($app, $besuch): array { $v = $app->state($besuch($name), ['csrf' => 'x'])['vertraege']; pruefe(count($v) === 1, 'ein Vertrag: ' . json_encode($v)); return [$v[0]['offen'], $v[0]['bezahlt'], $v[0]['rest']]; };
$fragt = static function (string $name, array $ids, string $was) use ($besuch, $start): void {
    try { $start($besuch($name), $ids, 'cash'); } catch (Problem $e) { pruefe(str_contains($e->getMessage(), 'Unterschrift erforderlich'), $was . ': ' . $e->getMessage()); return; }
    pruefe(false, $was . ': hätte nach der Unterschrift fragen müssen');
};
$seit = 'Überweisung offen seit ' . date('d.m.Y');

// ---- Überweisung doch mit Karte: Die Rechnung bleibt offen, bis die Karte bestätigt ist – so lange ist auch der Vertrag verbraucht --------------------------------------
$vertrag('Karla Karte', [$A], 4500);
$v = $besuch('Karla Karte');
$t = $start($v, [$A], 'transfer');
$k = $wechsel($v, $t, 'card');
pruefe($offen('Karla Karte') === [[], '', 0], 'während der Karte verbraucht, noch nicht bezahlt');
$karte($v, $k, 'failed');
pruefe(zahlungZeile($app, $t['id'])['payment_status'] === 'transfer_open' && $offen('Karla Karte') === [[], $seit, 0], 'Karte abgelehnt, Überweisung weiter offen: Vertrag bleibt verbraucht ' . json_encode($offen('Karla Karte')));
$fragt('Karla Karte', [$A], 'Karte abgelehnt: kein zweites Mal mit derselben Unterschrift');
// zweiter Versuch von der Überweisung aus, dritter von der abgelehnten Karte aus
$k = $wechsel($v, $t, 'card'); $karte($v, $k, 'failed');
pruefe($offen('Karla Karte')[1] === $seit, 'auch nach der zweiten abgelehnten Karte');
$k = $wechsel($v, $k, 'card'); $k = $karte($v, $k, 'successful');
pruefe($k['invoice_number'] === $t['invoice_number'] && $offen('Karla Karte') === [[], 'bezahlt am ' . date('d.m.Y'), 0], 'Karte bestätigt: dieselbe Rechnung, einmal verbraucht');
$app->storno($k['id'], '');
pruefe($offen('Karla Karte') === [[$A], '', 4500], 'Storno: wieder frei, die abgelöste Überweisung zählt nicht mehr');

// Abgelehnte Karte, dann kommt das Geld doch per Überweisung; danach Storno
$vertrag('Gerd Geld', [$A], 4500);
$v = $besuch('Gerd Geld'); $t = $start($v, [$A], 'transfer');
$karte($v, $wechsel($v, $t, 'card'), 'failed');
$app->geldeingang($t['id'], '', 'anna');
pruefe($offen('Gerd Geld')[1] === 'bezahlt am ' . date('d.m.Y') && $offen('Gerd Geld')[0] === [], 'Geldeingang nach abgelehnter Karte');
$fragt('Gerd Geld', [$A], 'nach dem Geldeingang verbraucht');
$app->storno($t['id'], 'Versehen');
pruefe($offen('Gerd Geld')[0] === [$A], 'nach dem Storno frei');

// Storno der offenen Überweisung nach abgelehnter Karte
$vertrag('Olaf Offen', [$A], 4500);
$v = $besuch('Olaf Offen'); $t = $start($v, [$A], 'transfer');
$karte($v, $wechsel($v, $t, 'card'), 'failed'); $app->storno($t['id'], '');
pruefe($offen('Olaf Offen') === [[$A], '', 4500], 'Storno der offenen Überweisung gibt den Vertrag frei');

// ---- Neue Auswahl im selben Besuch: Die offene Rechnung wird ersetzt, dieselbe Unterschrift gilt weiter ------------------------------------------------------------
$vertrag('Nora Neu', [$A, $B], 7500);
$v = $besuch('Nora Neu'); $t = $start($v, [$A, $B], 'transfer');
$im = $app->state($v, ['csrf' => 'x'])['vertraege'][0];
pruefe(count($im['offen']) === 2 && $im['rest'] === 7500 && $im['bezahlt'] === $seit, 'im selben Besuch weiter wählbar: ' . json_encode($im));
$k = $karte($v, $start($v, [$A], 'card'), 'failed');
pruefe($offen('Nora Neu')[0] === [] && $offen('Nora Neu')[2] === 0, 'neue Auswahl abgelehnt: die offene Rechnung gilt weiter');
$k = $karte($v, $start($v, [$A], 'card'), 'successful');
pruefe($app->db->one('SELECT note FROM stornos WHERE payment_id=?', [$t['id']])['note'] === 'Ersetzt durch Rechnung ' . $k['invoice_number'], 'ersetzt');
pruefe($offen('Nora Neu') === [[$B], 'bezahlt am ' . date('d.m.Y'), 3000], 'nur noch die neue Rechnung zählt, die andere Leistung ist wieder frei: ' . json_encode($offen('Nora Neu')));
pruefe((int)$app->db->one("SELECT COUNT(*) n FROM payments WHERE ohne_unterschrift_von<>''")['n'] === 0, 'nie nach der Unterschrift gefragt');

// ---- Freie Eingabe auf den falschen Namen: storniert, neu auf den richtigen (eigener Vorgang für die stornierte Rechnung) ----------------------------------------------
$vertrag('Fritz Falsch', [$A], 4500); $vertrag('Rita Richtig', [$A], 4500);
$v = $besuch('Ohne Patient', ['patient_id' => 'manual', 'context_id' => 'manual-1', 'patient_birthdate' => '']);
$wer = static fn(string $name): array => ['patient_name' => $name, 'patient_birthdate' => '1970-04-01'];
$t = $start($v, [$A], 'transfer', $wer('Fritz Falsch'));
$frei = static fn(array $mehr) => $app->vertraegeFuer($wer('Fritz Falsch') + $mehr)['vertraege'][0]['offen'];
pruefe($frei([]) === [] && $frei(['visit_id' => $v['id']]) === [$A], 'freie Eingabe: nur im eigenen Besuch noch wählbar');
$app->storno($t['id'], 'falscher Name');
$neu = $start($v, [$A], 'cash', $wer('Rita Richtig'));
pruefe(zahlungZeile($app, $t['id'])['visit_id'] !== $v['id'] && $offen('Fritz Falsch')[0] === [$A] && $offen('Rita Richtig')[0] === [] && $neu['payment_status'] === 'successful', 'je Patient nur die eigene Rechnung');

// ---- Zeitraum: nichts verbraucht, der Text nennt aber weiter die offene Überweisung ------------------------------------------------------------------------------------
$vertrag('Sina Serie', [$A], 4500, ['monate' => 12]);
$v = $besuch('Sina Serie'); $t = $start($v, [$A], 'transfer');
$k = $wechsel($v, $t, 'card'); $karte($v, $k, 'failed');
pruefe($offen('Sina Serie') === [[$A], 'zuletzt Überweisung, offen seit ' . date('d.m.Y'), 4500], 'Zeitraum, Karte abgelehnt: ' . json_encode($offen('Sina Serie')));
$karte($v, $wechsel($v, $k, 'card'), 'successful');
pruefe($offen('Sina Serie')[1] === 'zuletzt bezahlt am ' . date('d.m.Y'), 'Zeitraum, Karte bestätigt');
echo "Verträge mit Wechsel der Zahlungsart, ersetzter Rechnung und Storno: ok\n";
