<?php
declare(strict_types=1);
// Aufrufe ohne jede Zahlung verschwinden nach 90 Tagen; alles mit Zahlung, offenem Dokument oder Unterschrift bleibt (nur erfundene Daten).
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config};

$app = new App(new Config(testwerte(testordner('besuche'))));
$db = $app->db;
$db->migrate();
$db->query("INSERT INTO browsers(hash,csrf,expires_at) VALUES('b','c',1)");
$jetzt = strtotime('2026-12-20 12:00');
$alt = $jetzt - App::BESUCH_TAGE * 86400 - 60;
$besuch = static function (string $id, int $ende, array $mehr = []) use ($db): void {
    $w = $mehr + ['id' => $id, 'context_id' => "k-$id", 'patient_id' => 'p', 'patient_name' => 'Max Mustermann', 'oauth_cipher' => '', 'created_at' => $ende - 3600, 'expires_at' => $ende];
    $db->query('INSERT INTO visits(' . implode(',', array_keys($w)) . ') VALUES(' . implode(',', array_fill(0, count($w), '?')) . ')', array_values($w));
    $db->query('INSERT INTO launch_tickets(hash,visit_id,expires_at) VALUES(?,?,?)', ["t-$id", $id, $ende]);
    $db->query('INSERT INTO visit_access(visit_id,browser_hash) VALUES(?,?)', [$id, 'b']);
};
$besuch('leer', $alt);
$besuch('fertig', $alt, ['completed_at' => $alt]);
$besuch('jung', $alt + 120);
$besuch('signatur', $alt, ['signatur_offen' => 1]);
$besuch('unterschrift', $alt, ['signiert_at' => $alt]);
$staende = ['successful', 'failed', 'cancelled', 'reversed', 'unknown'];
foreach ($staende as $s) {
    $besuch("zahlung-$s", $alt);
    $db->query("INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at) VALUES(?,?,?,'h',?,'r',100,'[]',?,?)",
        ["z-$s", "zahlung-$s", "q-$s", "ref-$s", $s, $alt]);
}
$namen = static fn(): array => array_column($db->query('SELECT id FROM visits ORDER BY id')->fetchAll(), 'id');
$zahlungen = $db->query('SELECT * FROM payments ORDER BY id')->fetchAll();
$bleibt = array_merge(['jung', 'signatur', 'unterschrift'], array_map(static fn(string $s): string => "zahlung-$s", $staende));
sort($bleibt);

pruefe($app->besucheAufraeumen($jetzt) === 2 && $namen() === $bleibt, 'gelöscht wurde das Falsche: ' . implode(', ', $namen()));
pruefe($db->query('SELECT * FROM payments ORDER BY id')->fetchAll() === $zahlungen, 'Zahlungen verändert');
pruefe(zeilen($app, 'launch_tickets') === count($bleibt) && zeilen($app, 'visit_access') === count($bleibt), 'Startcodes oder Zugänge passen nicht zu den Aufrufen');
pruefe($db->query('PRAGMA foreign_key_check')->fetchAll() === [], 'Verweis ins Leere');

// Einmal am Tag, danach nur ein Blick auf den Merker
$besuch('nachzuegler', $alt);
pruefe($app->besucheAufraeumen($jetzt + 3600) === 0 && in_array('nachzuegler', $namen(), true), 'zweiter Lauf am selben Tag');
pruefe($app->besucheAufraeumen($jetzt + 86400) === 2 && !in_array('nachzuegler', $namen(), true) && !in_array('jung', $namen(), true), 'nächster Tag räumt nicht auf');

// Viele auf einmal: in Teilen, ohne auf den nächsten Tag zu warten
$db->transaction(static function () use ($besuch, $alt): void { for ($n = 0; $n < 2100; $n++) $besuch("m$n", $alt); });
$tag = $jetzt + 2 * 86400;
pruefe([$app->besucheAufraeumen($tag), $app->besucheAufraeumen($tag), $app->besucheAufraeumen($tag)] === [2000, 100, 0], 'große Menge nicht in Teilen gelöscht');

$bin = (string)file_get_contents(dirname(__DIR__) . '/bin/praxisherz-kasse');
pruefe(str_contains(explode("case 'zahlungen':", $bin)[1] ?? '', '$app->besucheAufraeumen();'), 'der Zeitdienst räumt nicht auf');
echo "OK: Aufrufe ohne jede Zahlung nach 90 Tagen gelöscht, alles andere bleibt.\n";
