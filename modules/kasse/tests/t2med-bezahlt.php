<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Zahlungsstand aus der Datensicherung von T2med: von selbst abhaken (nur ein Vermerk), zurücknehmen, „Noch in T2med buchen“ mit Abgleich. Alles erfunden.
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKasse\{App, Config, Problem, T2medBezahlt, Vorgaenge};

function check(bool $ok, string $was): void { if (!$ok) throw new RuntimeException($was); }
$v = Config::parse(file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
$dir = sys_get_temp_dir() . '/ks-t2b-' . bin2hex(random_bytes(6));
$v['app']['state_dir'] = $dir; $v['app']['encryption_key'] = str_repeat('b', 64);
$v['invoice_inbox'] = ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14];
$bau = static function (bool $an) use (&$v): array { $v['invoice_inbox']['bezahlt_abhaken'] = $an; $c = new Config($v); $a = new App($c); $a->db->migrate(); return [$a, new T2medBezahlt($a->db, $c), new Vorgaenge($a->db, $c)]; };
[$app, $t, $vg] = $bau(false);
T2medBezahlt::$austausch = "$dir/austausch"; mkdir("$dir/austausch"); $datei = "$dir/austausch/rechnungen.json";
$jetzt = time(); $heute = date('Y-m-d'); $gestern = date('Y-m-d', $jetzt - 86400);
$liefern = static function (array $l, ?int $stand = null) use ($datei, $jetzt): void { file_put_contents("$datei.neu", json_encode(['format' => 1, 'stand' => $stand ?? $jetzt - 3600, 'ab' => '2025-01-01', 'rechnungen' => $l])); rename("$datei.neu", $datei); };
$r = static fn(string $nr, int $cent, string $stand, array $mehr = []): array => $mehr + ['nr' => $nr, 'cent' => $cent, 'datum' => $gestern, 'stand' => $stand] + ($stand === 'bezahlt' ? ['bezahlt_am' => $gestern] : []);
$rein = static function (string $nr, int $cent, string $name) use (&$app, $gestern): string { $app->storeInvoice(['number' => $nr, 'invoice_date' => $gestern, 'amount_cents' => $cent, 'patient_name' => $name, 'patient_birthdate' => '1980-04-12']); return $app->db->one('SELECT id FROM invoice_inbox WHERE invoice_number=?', [$nr])['id']; };
$offen = static function () use (&$app): array { $o = array_column($app->openInbox(), 'number'); sort($o); return $o; };
$ein = static function (string $id) use (&$app): array { return $app->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$id]); };

$id = ['glatt' => $rein('RE-2026/0042', 4250, 'Erika Musterfrau'), 'zusatz' => $rein('2026-77-2', 5000, 'Max Mustermann'), 'teil' => $rein('RE2026-0044', 6000, 'Anna Beispiel'), 'storno' => $rein('RE2026-0045', 7000, 'Otto Beispiel'),
    'betrag' => $rein('RE2026-0046', 8000, 'Pia Beispiel'), 'doppelt' => $rein('RE2026-0047', 900, 'Ida Beispiel'), 'fehlt' => $rein('RE2026-0048', 1000, 'Ute Beispiel'), 'offen' => $rein('RE2026-0049', 1100, 'Udo Beispiel')];
$alle = [$r('re 2026 0042', 4250, 'bezahlt'), $r('2026/77', 5000, 'bezahlt', ['zusatz' => 2]), $r('2026/77', 5000, 'offen', ['zusatz' => 1]), $r('RE2026-0044', 6000, 'teilweise', ['rest' => 2500, 'bezahlt_am' => $gestern]), $r('RE2026-0045', 7000, 'storniert'),
    $r('RE2026-0046', 8100, 'bezahlt'), $r('RE2026-0047', 900, 'bezahlt'), $r('RE2026-0047', 900, 'offen'), $r('RE2026-0049', 1100, 'offen')];

// ---- Ohne Lieferung und ab Werk aus: nichts
check($t->abgleichen() === [] && count($offen()) === 8 && $t->stand() === null, 'ohne Lieferung passiert nichts');
$liefern($alle); check($t->abgleichen() === [] && count($offen()) === 8 && $t->stand()['stand'] === $jetzt - 3600 && $ein($id['teil'])['t2med_hinweis'] === '', 'ausgeschaltet: nichts abgehakt, kein Hinweis');

// ---- Eingeschaltet: nur Nummer und Betrag genau und ganz bezahlt
[$app, $t, $vg] = $bau(true); $z = $t->abgleichen();
check($z === ['Bezahlt laut T2med: 2 abgehakt'], 'zwei passen: ' . json_encode($z));
check($offen() === ['RE2026-0044', 'RE2026-0045', 'RE2026-0046', 'RE2026-0047', 'RE2026-0048', 'RE2026-0049'], 'die übrigen bleiben offen: ' . json_encode($offen()));
check($ein($id['glatt'])['t2med_bezahlt_am'] === $gestern && $ein($id['teil'])['t2med_hinweis'] === 'teilweise' && $ein($id['storno'])['t2med_hinweis'] === 'storniert' && $ein($id['betrag'])['t2med_hinweis'] === 'betrag' && $ein($id['fehlt'])['t2med_hinweis'] === '' && $ein($id['doppelt'])['t2med_hinweis'] === 'unklar', 'Vermerk und Hinweise');
$vorher = json_encode($app->db->query('SELECT * FROM invoice_inbox ORDER BY id')->fetchAll(), JSON_INVALID_UTF8_SUBSTITUTE); $m = filemtime("$dir/t2med-rechnungen.json"); touch("$dir/t2med-rechnungen.json", 1000); clearstatcache();
check($t->abgleichen() === [] && filemtime("$dir/t2med-rechnungen.json") === 1000 && $vorher === json_encode($app->db->query('SELECT * FROM invoice_inbox ORDER BY id')->fetchAll(), JSON_INVALID_UTF8_SUBSTITUTE), 'derselbe Stand schreibt nichts');

// ---- Keine Einnahme, nirgends
check($app->dayStats()['total_cents'] === 0 && (int)$app->db->one('SELECT COUNT(*) AS n FROM payments')['n'] === 0, 'keine Zahlung, keine Einnahme');
$l = array_values(array_filter($vg->list('tag', $heute)['items'], static fn(array $x): bool => $x['number'] === 'RE-2026/0042'))[0];
check(str_starts_with($l['status'], 'bezahlt laut T2med am ') && $l['paid_cents'] === 0 && $l['laut_t2med'] === true, 'in den Vorgängen nur ein Vermerk');
$p = array_values(array_filter($app->processed(), static fn(array $x): bool => isset($x['laut_t2med'])));
check(count($p) === 2 && $p[0]['amount_cents'] > 0 && $p[0]['method'] === 't2med', 'unter Bezahlt zu sehen');
$log = (string)file_get_contents("$dir/admin-audit.log"); check(str_contains($log, 't2med-bezahlt-abgehakt T2med-Sicherung ' . $id['glatt']) && !preg_match('/0042|Muster/', $log), 'Protokoll mit Quelle, ohne Nummer und Name');

// ---- Kassieren und Verschicken bleiben frei: der Vorgang lässt sich weiter öffnen
check(str_contains($app->inboxVisit($id['glatt'])['url'], '#launch='), 'keine Sperre beim Kassieren');

// ---- Ein Klick zurück, danach nie wieder von selbst
check($t->dochOffen($id['glatt'], 'carla')['message'] !== '' && in_array('RE-2026/0042', $offen(), true), 'wieder offen');
try { $t->dochOffen($id['glatt'], 'carla'); check(false, 'doppelt'); } catch (Problem) {}
$alle[] = $r('X-1', 1, 'offen'); $liefern($alle); check($t->abgleichen() === [] && in_array('RE-2026/0042', $offen(), true), 'nicht erneut abgehakt');
// In T2med zurückgenommen: hier genauso
$alle[1]['stand'] = 'offen'; unset($alle[1]['bezahlt_am']); $alle[2]['cent'] = 4000; $liefern($alle);
check($t->abgleichen() === ['Bezahlt laut T2med: 1 wieder offen'] && in_array('2026-77-2', $offen(), true), 'in T2med wieder offen');

// ---- Hier kassiert: laufende und stornierte Zahlungen schützen vor dem Abhaken
$zahlung = static function (string $nr, int $cent, string $art, int $am, array $mehr = []) use (&$app): string {
    $b = bin2hex(random_bytes(16)); $p = bin2hex(random_bytes(16));
    $app->db->query('INSERT INTO visits(id,context_id,patient_id,patient_name,patient_birthdate,patient_address,oauth_cipher,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?)', [$b, "manual-$b", 'inbox', 'Test Person', '1980-04-12', '[]', '', $am, $am + 9999]);
    $w = $mehr + ['id' => $p, 'visit_id' => $b, 'reference' => "T-$p", 'amount_cents' => $cent, 'reader_id' => 'cash', 'payment_status' => 'successful', 'payment_method' => $art, 'created_at' => $am, 'paid_at' => $am, 't2med_invoice' => $nr];
    $da = array_column($app->db->query('PRAGMA table_info(payments)')->fetchAll(), null, 'name'); foreach ($da as $n => $s) if (!isset($w[$n]) && (int)$s['notnull'] === 1 && $s['dflt_value'] === null && (int)$s['pk'] === 0) $w[$n] = str_contains($s['type'], 'INT') ? $am : bin2hex(random_bytes(8));
    $app->db->query('INSERT INTO payments(' . implode(',', array_keys($w)) . ') VALUES(' . implode(',', array_fill(0, count($w), '?')) . ')', array_values($w)); return $p;
};
$alle[8] = $r('RE2026-0049', 1100, 'bezahlt'); $alle[] = $r('RE2026-0048', 1000, 'bezahlt');
$zahlung('RE2026-0049', 1100, 'card', $jetzt - 60, ['payment_status' => 'pending', 'paid_at' => null]); $zahlung('RE2026-0048', 1000, 'cash', $jetzt - 60, ['storno_at' => $jetzt - 30]);
$liefern($alle); check($t->abgleichen() === [] && $ein($id['offen'])['t2med_bezahlt'] === null && $ein($id['fehlt'])['t2med_bezahlt'] === null, 'laufende Kartenzahlung und Storno: nicht abgehakt');

// ---- „Noch in T2med buchen“ mit dem Stand der Sicherung
$alt = $jetzt - 5 * 86400;
$z = ['weg' => $zahlung('B-1', 100, 'cash', $alt), 'offen' => $zahlung('B-2', 200, 'card', $alt), 'teil' => $zahlung('B-3', 300, 'transfer', $alt), 'neu' => $zahlung('B-4', 400, 'cash', $jetzt - 60), 'betrag' => $zahlung('B-5', 500, 'cash', $alt), 'fehlt' => $zahlung('B-6', 600, 'card', $alt)];
check($vg->buchenZahl() === 6, 'vor dem Abgleich alle: ' . $vg->buchenZahl());
$liefern([...$alle, $r('B-1', 100, 'bezahlt'), $r('B-2', 200, 'offen'), $r('B-3', 300, 'teilweise', ['rest' => 120, 'bezahlt_am' => $gestern]), $r('B-4', 400, 'offen'), $r('B-5', 555, 'offen')]); $t->abgleichen(); $vg = $bau(true)[2];
$b = $vg->buchen(); $je = array_column($b['items'], 'laut_t2med', 'number'); ksort($je);
check(array_keys($je) === ['B-2', 'B-3', 'B-4', 'B-5', 'B-6'] && $b['sicherung'] === $jetzt - 3600, 'was T2med als bezahlt führt, ist weg: ' . json_encode(array_keys($je)));
check($je['B-2']['stand'] === 'offen' && !$je['B-2']['neu'] && $je['B-3']['rest'] === 120 && $je['B-4']['neu'] && !$je['B-4']['pruefen'] && $je['B-5']['pruefen'] && $je['B-6']['stand'] === 'fehlt', 'Stand je Zeile: ' . json_encode($je));
// Abhaken mit wer und wann; eine spätere Sicherung zeigt sie weiter offen: kommt zurück und lässt sich wieder abhaken
check($vg->markDone([$z['offen']], true, $g, 'carla') === 1 && $vg->buchenZahl() === 4 && $app->db->one('SELECT t2med_done_von AS w FROM payments WHERE id=?', [$z['offen']])['w'] === 'carla' && $vg->markDone([$z['offen']], true) === 0, 'abgehakt');
$app->db->query('UPDATE payments SET t2med_done_at=? WHERE id=?', [$jetzt - 7200, $z['offen']]); $vg = $bau(true)[2];
$x = array_column($vg->buchen()['items'], null, 'number')['B-2'] ?? null; check($x !== null && $x['laut_t2med']['wieder'] && $vg->buchenZahl() === 5, 'laut T2med weiter offen');
check($vg->markDone([$z['offen']], true, $g, 'carla') === 1 && $vg->buchenZahl() === 4 && $vg->markDone([$z['offen']], false) === 1 && $vg->buchenZahl() === 5, 'noch einmal abgehakt und zurück');

// Danach storniert, in T2med storniert oder nur Testmodus: nicht in der Liste, in den Vorgängen steht der Hinweis
$app->db->query('UPDATE payments SET storno_at=? WHERE id=?', [$jetzt, $z['teil']]); check(!in_array('B-3', array_column($vg->buchen()['items'], 'number'), true) && $vg->buchenZahl() === 4, 'hier storniert');
$app->db->query('UPDATE payments SET storno_at=NULL WHERE id=?', [$z['teil']]); $app->db->query("UPDATE payments SET t2med_stand='storniert' WHERE id=?", [$z['teil']]);
$x = array_column($vg->list('tag', date('Y-m-d', $alt))['items'], null, 'number')['B-3']; check($vg->buchenZahl() === 4 && $x['t2med_hinweis'] === 'in T2med storniert', 'in T2med storniert: nichts zu buchen, aber zu sehen');
$app->db->query("UPDATE payments SET t2med_stand='teilweise', reader_id='mock-reader' WHERE id=?", [$z['teil']]); check($vg->buchenZahl() === 4 || $app->config->get('sumup', 'mode') === 'mock', 'Testzahlung'); $app->db->query("UPDATE payments SET reader_id='cash' WHERE id=?", [$z['teil']]);

// ---- Falsche Zuordnung: ähnliche Nummern, fehlender Zusatz, eigene Überweisung, geänderter Betrag, neuer Druck
foreach ([['RE-2026/0042', 're2026 0042', true], ['2026-1-12', '2026-11-2', false], ['A1-23', 'A12-3', false], ['2026/77', '2026/077', false], ['RE-7', 'RG-7', false]] as [$a, $b, $gleich]) check((T2medBezahlt::norm($a) === T2medBezahlt::norm($b)) === $gleich, "$a und $b");
$vorgestern = date('Y-m-d', $jetzt - 2 * 86400);
$n = ['aehnlich' => $rein('2026-1-12', 3000, 'Eva Beispiel'), 'ohne' => $rein('2026-300', 3100, 'Eva Beispiel'), 'tag' => $rein('2026-301', 3200, 'Eva Beispiel'), 'zwei' => $rein('2026-302', 3300, 'Eva Beispiel'), 'ueberw' => $rein('2026-303', 3400, 'Eva Beispiel'), 'mal' => $rein('2026-304', 3500, 'Eva Beispiel')];
$u = $zahlung('2026-303', 3400, 'transfer', $jetzt - 60, ['payment_status' => 'transfer_open', 'paid_at' => null]);
$fremd = [$r('2026-11-2', 3000, 'bezahlt'), $r('2026-1', 3000, 'bezahlt', ['zusatz' => 2]), $r('2026-300', 3100, 'bezahlt', ['zusatz' => 1]), $r('2026-301', 3200, 'bezahlt', ['zusatz' => 1, 'datum' => $vorgestern]),
    $r('2026-302', 3300, 'bezahlt', ['zusatz' => 1]), $r('2026-302', 3300, 'offen', ['zusatz' => 2]), $r('2026-303', 3400, 'bezahlt'), $r('2026-304', 3500, 'bezahlt')];
$liefern($fremd); $z = $t->abgleichen(); $da = array_map(static fn(string $i): bool => $ein($i)['t2med_bezahlt'] !== null, $n);
check($da === ['aehnlich' => false, 'ohne' => true, 'tag' => false, 'zwei' => false, 'ueberw' => false, 'mal' => true] && $z === ['Bezahlt laut T2med: 2 abgehakt'], 'nur eindeutige: ' . json_encode([$da, $z]));
check($ein($n['tag'])['t2med_hinweis'] === 'unklar' && $ein($n['zwei'])['t2med_hinweis'] === 'unklar' && $ein($n['aehnlich'])['t2med_hinweis'] === '', 'nicht eindeutig');
$t->dochOffen($n['ohne'], 'carla'); $neu = $rein('2026-300', 3100, 'Eva Beispiel'); $neu = $app->db->one('SELECT id FROM invoice_inbox WHERE invoice_number=? AND superseded_at IS NULL', ['2026-300'])['id'];
$fremd[7]['cent'] = 3600; $liefern($fremd); $z = $t->abgleichen();
check($ein($neu)['t2med_bezahlt'] === null && $z === ['Bezahlt laut T2med: 1 wieder offen'] && $ein($n['mal'])['t2med_hinweis'] === 'betrag', 'nach „Doch offen“ gilt das auch für den neuen Druck; anderer Betrag öffnet wieder: ' . json_encode($z));
check((int)$app->db->one("SELECT COUNT(*) AS n FROM payments WHERE t2med_invoice LIKE '2026-3%' OR t2med_invoice LIKE '2026-1%'")['n'] === 1, 'nie eine Zahlung angelegt');
$app->db->query("DELETE FROM payments WHERE id=?", [$u]);

// ---- Lieferung ausgeschaltet: Stand weg, Handhaken gilt weiter, Abgehaktes bleibt
$n = (int)$app->db->one('SELECT COUNT(*) AS n FROM invoice_inbox WHERE t2med_bezahlt IS NOT NULL')['n']; unlink($datei); $t->abgleichen(); $vg = $bau(true)[2];
check($t->stand() === null && $vg->buchenZahl() === 6 && $vg->buchen()['sicherung'] === null && (int)$app->db->one('SELECT COUNT(*) AS n FROM invoice_inbox WHERE t2med_bezahlt IS NOT NULL')['n'] === $n, 'ohne Abgleich mit T2med');
file_put_contents($datei, '{"format":2}'); check($t->abgleichen() === [] && $t->stand() === null, 'fremdes Format');
echo "t2med-bezahlt ok\n";
