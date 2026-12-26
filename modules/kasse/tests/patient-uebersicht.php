<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Kasse: Teil an der Übersicht des Patienten (src/PatientUebersicht.php) – offene Rechnungen, Zahlungen, Stornos; nie raten, keine Leistungen, schnell. Nur erfundene Daten.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config, PatientUebersicht};

$ordner = testordner('uebersicht');
$werte = testwerte($ordner);
$werte['invoice_inbox'] = ['enabled' => true, 'key' => str_repeat('b', 64)] + ($werte['invoice_inbox'] ?? []);
$werte['sumup'] = sumupLive();
$app = new App(new Config($werte)); $app->db->migrate();
class_exists('PraxisherzPatienten'); PraxisherzPatienten::$ordner = $ordner . '/keine';
$p = PraxisherzKarte::patient(['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
$u = new PatientUebersicht($app->db, $app->config);
$tag = static fn(int $n): int => strtotime("-$n days 10:00");
$ein = static function (string $tabelle, array $f) use ($app): string {
    $f += ['id' => bin2hex(random_bytes(16))];
    $app->db->query("INSERT INTO $tabelle (" . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
    return $f['id'];
};
$n = 0;
$rechnung = static function (array $f = []) use ($ein, $tag, &$n): string { return $ein('invoice_inbox', $f + ['invoice_number' => 'R' . ++$n, 'invoice_date' => '2026-12-01', 'amount_cents' => 8420, 'patient_name' => 'Mustermann, Max', 'patient_birthdate' => '1970-04-01', 'received_at' => $tag(1)]); };
$zahlung = static function (array $f = [], array $v = []) use ($ein, $tag, &$n): string {
    $b = $ein('visits', $v + ['context_id' => 'k' . ++$n, 'patient_id' => 'p', 'patient_name' => 'Max Mustermann', 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '4711', 'oauth_cipher' => '', 'created_at' => $tag(20), 'expires_at' => $tag(20)]);
    return $ein('payments', $f + ['visit_id' => $b, 'request_id' => "r$n", 'request_hash' => 'x', 'reference' => "ref$n", 'reader_id' => "t$n", 'amount_cents' => 2500, 'services_json' => '["Geheime Leistung"]', 'payment_status' => 'successful', 'payment_method' => 'card', 'created_at' => $tag(20), 'paid_at' => $tag(20)]);
};
pruefe($u->daten($p, '/kasse') === ['offen' => [], 'verlauf' => []], 'leer');
$a = $rechnung();
$rechnung(['parked_at' => time(), 'received_at' => $tag(2)]);
$rechnung(['mail_status' => 'sent', 'received_at' => $tag(5)]);
$rechnung(['received_at' => $tag(100)]);
$rechnung(['patient_name' => 'Mustermann, Eva']); $rechnung(['superseded_at' => time()]);
$rechnung(['invoice_number' => 'BEZ', 'received_at' => $tag(11)]);
$zahlung(['t2med_invoice' => 'BEZ', 'paid_at' => $tag(10), 'amount_cents' => 8420]);
$zahlung(['payment_method' => 'cash'], ['patient_nummer' => '']);
$zahlung(['storno_at' => $tag(20), 'paid_at' => $tag(21)], ['patient_nummer' => '0004711', 'patient_birthdate' => '']);
$zahlung(['payment_status' => 'transfer_open', 'paid_at' => null, 'created_at' => $tag(22), 'payment_method' => 'transfer']);
$zahlung([], ['patient_nummer' => '4712']); $zahlung([], ['patient_nummer' => '', 'patient_name' => 'Eva Mustermann']); $zahlung(['payment_status' => 'failed']); $zahlung(['reader_id' => 'mock-reader']);
$d = $u->daten($p, '/kasse');
pruefe(array_map(static fn($z) => $z['titel'] . '|' . $z['stand'], $d['offen']) === ['Rechnung 84,20 €|noch offen', 'Rechnung 84,20 €|zurückgestellt'] && $d['offen'][0]['link'] === "/kasse/?rechnung=$a", 'offen: ' . json_encode($d['offen'], JSON_UNESCAPED_UNICODE));
pruefe(array_map(static fn($z) => $z['stand'] . '|' . $z['text'], $d['verlauf']) === ['Zahlung folgt|mitgegeben oder verschickt', 'bezahlt|mit Karte', 'bezahlt|IGeL · bar', 'storniert|IGeL', 'Überweisung offen|IGeL', 'hier nicht bezahlt|'], 'verlauf: ' . json_encode($d['verlauf'], JSON_UNESCAPED_UNICODE));
pruefe($d['verlauf'][1]['link'] === '/kasse/vorgaenge?tag=' . date('Y-m-d', $tag(10)), 'Link zum Tag');
pruefe(!preg_match('/Geheim|(?<!\d)4711(?!\d)|Mustermann|(?<!\d)1970(?!\d)/', (string)preg_replace('/rechnung=[0-9a-f]{32}/', '', (string)json_encode($d))), 'keine Leistungen, keine Patientendaten');          // zufällige Kennungen enthalten manchmal dieselben Ziffern
pruefe($u->daten(['nur_nummer' => true] + $p, '/kasse')['offen'] === [], 'Namensvetter: Rechnungen ohne Nummer zählen nicht');

$app->db->transaction(static function () use ($rechnung, $zahlung): void {
    for ($i = 0; $i < 20000; $i++) $zahlung([], ['patient_name' => "Anna Beispiel$i", 'patient_nummer' => (string)(10000 + $i), 'patient_birthdate' => date('Y-m-d', -1000000000 + $i * 86400)]);
    for ($i = 0; $i < 3000; $i++) $rechnung(['patient_name' => "Beispiel$i, Anna", 'patient_birthdate' => date('Y-m-d', -1000000000 + $i * 86400), 'pdf' => str_repeat('x', 30000)]);
});
$t = microtime(true);
$e = $u->daten($p, '/kasse'); $app->offenFuerPatient($p, '', '/kasse');
$ms = (microtime(true) - $t) * 1000;
pruefe(count($e['verlauf']) === 6 && $ms < 100, sprintf('zu langsam: %.1f ms', $ms));
printf("Kasse, Übersicht des Patienten: in Ordnung (%.1f ms bei 20.000 Zahlungen und 3.000 Rechnungen)\n", $ms);
