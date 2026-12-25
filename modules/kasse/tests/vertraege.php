<?php
declare(strict_types=1);
// Kasse: Leistungsliste für Signatur und Fragebogen, unterschriebene Verträge von dort (src/Vertraege.php) und die Ansicht „Noch in T2med buchen“. Nur erfundene Daten.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Catalog, Config, Problem, SettingsPage, Settings, Versand, Vertraege, Vorgaenge};

require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';

$ordner = testordner('vertraege');
PraxisherzKasse\Suite::use(new PraxisherzModul('kasse', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna Beispiel'], $ordner . '/verbindungen'));
date_default_timezone_set('Europe/Berlin');      // Zeitzone der Beispieleinstellungen
$aus = $ordner . '/austausch';
foreach (['fragebogen', 'signatur', 'sono'] as $m) mkdir("$aus/$m", 0770, true);
Versand::$austausch = "$aus/fragebogen"; Versand::$austauschSignatur = "$aus/signatur"; PraxisherzKasse\Vertraege::$austauschSono = "$aus/sono";
$werte = testwerte($ordner);
$werte['sumup'] = sumupLive();
$werte['practice'] = ['name' => 'Praxis Dr. med. Erika Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt', 'contact' => ''] + ($werte['practice'] ?? []);
$werte['bank'] = ['holder' => 'Praxis Beispiel', 'iban' => 'DE02 1203 0000 0000 2020 51', 'bic' => 'BYLADEM1001', 'purpose' => 'Rechnung {nummer}'];
$app = new App(new Config($werte)); $app->db->migrate();
$katalog = new Catalog($app->db, $app->config);
$leistung = static function (string $name, string $preis, bool $sig, string $code = '') use ($katalog, $app): string {
    $katalog->saveService(['label' => $name, 'price' => $preis, 'signature' => $sig] + ($code !== '' ? ['goae_code' => $code, 'factor' => '2,3'] : []));
    return (string)$app->db->one('SELECT id FROM services WHERE label=?', [$name])['id'];
};
$sono = $leistung('Ultraschall auf Wunsch', '45,00', true);
$reise = $leistung('Reiseberatung', '30,00', true, '1');
$attest = $leistung('Attest', '10,00', false);

// ---- Leistungsliste -------------------------------------------------------------------------------------------------------------------
Vertraege::listeSchreiben($app->db);
foreach (['fragebogen', 'signatur', 'sono'] as $m) {
    $l = json_decode((string)file_get_contents("$aus/$m/leistungen.json"), true);
    pruefe($l['format'] === 1 && array_column($l['leistungen'], 'name') === ['Attest', 'Reiseberatung', 'Ultraschall auf Wunsch'], "Liste für $m");
    pruefe(array_keys($l) === ['format', 'leistungen'] && array_keys($l['leistungen'][1]) === ['id', 'name', 'code'] && $l['leistungen'][1] === ['id' => $reise, 'name' => 'Reiseberatung', 'code' => '1'], 'nur Bezeichnung, Ziffer und Kennung – keine Preise');
    pruefe((fileperms("$aus/$m/leistungen.json") & 0777) === 0660, 'Liste für das andere Modul lesbar');
}
touch("$aus/signatur/leistungen.json", 1000); clearstatcache();
Vertraege::listeSchreiben($app->db); clearstatcache();
pruefe(filemtime("$aus/signatur/leistungen.json") === 1000, 'unverändert: nicht neu geschrieben');
$katalog->deleteService($attest); Vertraege::listeSchreiben($app->db);
pruefe(!str_contains((string)file_get_contents("$aus/signatur/leistungen.json"), 'Attest'), 'gelöschte Leistung fehlt in der Liste');
rename("$aus/signatur", "$aus/weg"); Vertraege::listeSchreiben($app->db); $app->vertraegeAbgleichen();
pruefe(!is_dir("$aus/signatur"), 'ohne das andere Modul passiert nichts');
rename("$aus/weg", "$aus/signatur");

// ---- Verträge -------------------------------------------------------------------------------------------------------------------------
$n = 0;
$melden = static function (array $d, string $modul = 'signatur', ?string $kennung = null) use ($aus, &$n): string {
    $kennung ??= substr(hash('sha256', 'v' . ++$n), 0, 16);
    @mkdir("$aus/$modul/vertrag");
    file_put_contents("$aus/$modul/vertrag/$kennung.json", is_string($d['roh'] ?? null) ? $d['roh'] : json_encode($d + ['format' => 1, 'name' => 'Erika Beispiel', 'geburtsdatum' => '1970-04-01', 'nummer' => '', 'am' => time() - 60, 'titel' => 'IGeL-Vertrag', 'betrag' => null, 'leistungen' => []]));
    return $kennung;
};
$besuch = static function (array $f = []) use ($app): array {
    static $m = 0;
    $f += ['id' => bin2hex(random_bytes(16)), 'context_id' => 'k' . ++$m, 'patient_id' => 'p' . $m, 'patient_name' => 'Erika Beispiel', 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '4711', 'oauth_cipher' => '', 'created_at' => time(), 'expires_at' => time() + 3600];
    $app->db->query('INSERT INTO visits (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
    return $app->db->one('SELECT * FROM visits WHERE id=?', [$f['id']]);
};
$stand = static fn(array $v): array => $app->state($v, ['csrf' => 'x'])['vertraege'];
$zahlen = static fn(array $v, array $ids, array $mehr = []): array => $app->start($v, $mehr + ['services' => $ids, 'request_id' => App::id(), 'method' => 'transfer']);
$abgelehnt = static function (callable $f, string $was): Problem { try { $f(); } catch (Problem $e) { pruefe($e->http === 409 && str_contains($e->getMessage(), 'Unterschrift erforderlich'), $was . ': ' . $e->getMessage()); return $e; } pruefe(false, $was); throw new LogicException(); };
$S = ['id' => $sono, 'name' => 'Ultraschall auf Wunsch', 'code' => ''];

$v = $besuch();
pruefe($stand($v) === [], 'ohne Vertrag');
$ohne = $melden(['leistungen' => [$S]]);
$da = $stand($v);
pruefe(count($da) === 1 && $da[0]['betrag'] === null && $da[0]['ids'] === [$sono] && $da[0]['am'] === date('d.m.Y') && $da[0]['bezahlt'] === '', 'Vertrag ohne Betrag wird angezeigt: ' . json_encode($da));
pruefe(!is_file("$aus/signatur/vertrag/$ohne.json"), 'Meldung nach dem Einlesen gelöscht');
$abgelehnt(fn() => $zahlen($v, [$sono]), 'Vertrag ohne Betrag zählt nicht als Unterschrift');
pruefe(!str_contains((string)json_encode($app->db->query('SELECT * FROM vertraege')->fetchAll()), 'Beispiel'), 'kein Name im Klartext gespeichert');

// Mit Betrag: gilt für genau diese Leistung und nicht für einen höheren Preis
$melden(['leistungen' => [$S], 'betrag' => 4000], 'signatur', $ohne);
pruefe($stand($v)[0]['betrag'] === 4000, 'neue Meldung ersetzt die frühere');
$abgelehnt(fn() => $zahlen($v, [$sono]), 'teurer als im Vertrag: weiter fragen');
$melden(['leistungen' => [$S], 'betrag' => 4500], 'signatur', $ohne);
$e = $abgelehnt(fn() => $zahlen($v, [$sono, $reise]), 'nur für die Leistung aus dem Vertrag');
pruefe(str_contains($e->getMessage(), 'Reiseberatung') && !str_contains($e->getMessage(), 'Ultraschall'), 'Meldung nennt nur, was fehlt: ' . $e->getMessage());
$z = $zahlen($v, [$sono], ['method' => 'cash']);
pruefe($app->db->one('SELECT ohne_unterschrift_von FROM payments WHERE id=?', [$z['id']])['ohne_unterschrift_von'] === '', 'Vertrag mit Betrag zählt als Unterschrift');
// Eine Unterschrift, eine Behandlung: Danach steht „bezahlt am …“ da, und für die nächste wird wieder gefragt
$v2 = $besuch();
pruefe($stand($v2)[0]['bezahlt'] === 'bezahlt am ' . date('d.m.Y') && $stand($v2)[0]['offen'] === [] && $stand($v2)[0]['rest'] === 0, 'bezahlt am … schützt vor doppeltem Kassieren: ' . json_encode($stand($v2)));
$abgelehnt(fn() => $zahlen($v2, [$sono]), 'schon kassierter Vertrag zählt nicht noch einmal');
$app->db->query('UPDATE payments SET storno_at=? WHERE id=?', [time(), $z['id']]);
pruefe($stand($v2)[0]['bezahlt'] === '' && $stand($v2)[0]['offen'] === [$sono], 'nach dem Storno gilt er wieder');
// Zahlungsart gewechselt (Überweisung → bar): bleibt mit diesem Vertrag kassiert
$ueb = $zahlen($v2, [$sono]);
pruefe($stand($besuch())[0]['bezahlt'] === 'Überweisung offen seit ' . date('d.m.Y') && $stand($besuch())[0]['offen'] === [], 'offene Überweisung ist nicht „bezahlt“');
$app->switchMethod($v2, ['payment_id' => $ueb['id'], 'request_id' => App::id(), 'method' => 'cash']);
pruefe($stand($besuch())[0]['bezahlt'] === 'bezahlt am ' . date('d.m.Y') && $stand($besuch())[0]['offen'] === [], 'nach dem Wechsel der Zahlungsart: ' . json_encode($stand($besuch())));

// Fremde Patienten, andere Nummer, fehlende Angaben
pruefe($stand($besuch(['patient_name' => 'Eva Beispiel', 'patient_nummer' => ''])) === [], 'anderer Name');
pruefe($stand($besuch(['patient_birthdate' => '1970-04-02', 'patient_nummer' => ''])) === [], 'anderes Geburtsdatum');
pruefe($stand($besuch(['patient_birthdate' => '', 'patient_nummer' => ''])) === [], 'ohne Geburtsdatum kein Treffer');
pruefe(count($stand($besuch(['patient_name' => 'Beispiel, Erika', 'patient_nummer' => '']))) === 1, 'Name in anderer Schreibweise');
$melden(['nummer' => '0815', 'leistungen' => [$S], 'betrag' => 9900], 'fragebogen');
pruefe(count($stand($besuch(['patient_nummer' => '4711']))) === 1, 'gleicher Name, andere Patientennummer: nicht derselbe Patient');
pruefe(count($stand($besuch(['patient_nummer' => '00815', 'patient_name' => 'Erika Neuername']))) === 1, 'gleiche Nummer genügt, führende Nullen egal');

// Freie Eingabe: Abfrage mit Name und Geburtsdatum
$app->db->query("UPDATE vertraege SET zahlung=''");
pruefe(count($app->vertraegeFuer(['patient_name' => 'Erika Beispiel', 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '4711'])['vertraege']) === 1 && $app->vertraegeFuer(['patient_name' => 'Erika Beispiel'])['vertraege'] === [], 'freie Eingabe');
$frei = $besuch(['patient_id' => 'manual', 'context_id' => 'manual-1', 'patient_name' => 'Ohne Patient', 'patient_birthdate' => '', 'patient_nummer' => '']);
pruefe($stand($frei) === [], 'freie Eingabe: Stand ohne Patient');
$abgelehnt(fn() => $zahlen($frei, [$sono], ['method' => 'cash', 'patient_name' => 'Eva Fremd', 'patient_birthdate' => '1970-04-01']), 'freie Eingabe, fremder Patient');
pruefe($zahlen($frei, [$sono], ['method' => 'cash', 'patient_name' => 'Erika Beispiel', 'patient_birthdate' => '1970-04-01'])['payment_status'] === 'successful', 'freie Eingabe: Vertrag zählt');

// Leistung über Name und Ziffer, falls die Kennung nicht (mehr) passt; zwei Leistungen eines Vertrags zusammen höchstens der Betrag
$melden(['name' => 'Otto Muster', 'leistungen' => [['id' => str_repeat('0', 32), 'name' => 'reiseberatung', 'code' => '1'], $S, ['id' => '', 'name' => 'Gibt es nicht', 'code' => '']], 'betrag' => 7499]);
$otto = $besuch(['patient_name' => 'Otto Muster', 'patient_nummer' => '']);
$da = $stand($otto)[0]; sort($da['ids']); $soll = [$sono, $reise]; sort($soll);
pruefe($da['ids'] === $soll && in_array('Gibt es nicht', $da['namen'], true), 'über Name und Ziffer gefunden');
$abgelehnt(fn() => $zahlen($otto, [$sono, $reise]), 'beide zusammen kosten mehr als im Vertrag');
pruefe($zahlen($otto, [$reise], ['method' => 'cash'])['payment_status'] === 'successful', 'eine davon passt');
$otto2 = $besuch(['patient_name' => 'Otto Muster', 'patient_nummer' => '']);
pruefe($stand($otto2)[0]['offen'] === [$sono] && $stand($otto2)[0]['rest'] === 4499, 'die andere ist noch offen, der Rest zählt: ' . json_encode($stand($otto2)[0]));
$abgelehnt(fn() => $zahlen($otto2, [$sono]), 'teurer als der Rest des Betrags');
$melden(['name' => 'Otto Muster', 'leistungen' => [$S], 'betrag' => 4500]);
pruefe($zahlen($otto2, [$sono], ['method' => 'cash'])['payment_status'] === 'successful', 'zweiter Vertrag springt ein');
$d = $stand($besuch(['patient_name' => 'Otto Muster', 'patient_nummer' => '']));
pruefe(count($d) === 2 && $d[0]['offen'] === [$sono] && $d[0]['rest'] === 4499 && $d[1]['offen'] === [], 'nur an einem vermerkt, Offenes zuerst: ' . json_encode($d));

// Aus der Leistung wurde inzwischen eine andere: dieselbe Kennung zählt nicht mehr; nur umbenannt mit gleicher Ziffer schon
$melden(['name' => 'Rita Muster', 'leistungen' => [$S, ['id' => $reise, 'name' => 'Beratung Fernreise', 'code' => '1']], 'betrag' => 9000]);
$rita = ['patient_name' => 'Rita Muster', 'patient_nummer' => ''];
pruefe(count($stand($besuch($rita))[0]['ids']) === 2, 'Kennung mit gleicher Ziffer');
$app->db->query("UPDATE services SET label='Kinesiotape' WHERE id=?", [$sono]);
pruefe($stand($besuch($rita))[0]['ids'] === [$reise] && $stand($besuch($rita))[0]['namen'][0] === 'Ultraschall auf Wunsch', 'andere Leistung unter derselben Kennung');
$app->db->query("UPDATE services SET label='Ultraschall auf Wunsch' WHERE id=?", [$sono]);

// Viele Verträge: höchstens fünf, Offenes vor Kassiertem
for ($i = 1; $i <= 8; $i++) $melden(['name' => 'Vera Viel', 'leistungen' => [$S], 'betrag' => 4500, 'am' => time() - $i * 3600]);
$vera = ['patient_name' => 'Vera Viel', 'patient_nummer' => ''];
for ($i = 0; $i < 6; $i++) $zahlen($besuch($vera), [$sono], ['method' => 'cash']);
$d = $stand($besuch($vera));
pruefe(array_map(static fn(array $x): int => count($x['offen']), $d) === [1, 1, 0, 0], 'zwei offene, dann die zwei neuesten kassierten: ' . json_encode($d));

// Widerrufen: „gilt nicht mehr“ an der Kasse, auch für die Unterschrift aus „Zur Unterschrift“; eine erneute Meldung derselben Unterschrift ändert daran nichts
$wer = ['patient_name' => 'Wanda Widerruf', 'patient_nummer' => '99', 'patient_id' => 'wanda'];
$w = $melden(['name' => 'Wanda Widerruf', 'nummer' => '99', 'leistungen' => [$S], 'betrag' => 4500, 'am' => $am = time() - 100]);
$wv = $besuch($wer + ['signiert_at' => time(), 'signiert_fuer' => json_encode([$sono, $reise])]);
$kennung = $stand($wv)[0]['kennung'];
try { $app->vertragUngueltig($besuch(), ['kennung' => $kennung]); pruefe(false, 'fremder Patient darf nichts zurücknehmen'); } catch (Problem $e) { pruefe($e->http === 409, 'fremder Patient'); }
try { $app->vertragUngueltig($besuch(), ['kennung' => $kennung, 'patient_name' => 'Wanda Widerruf', 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '99']); pruefe(false, 'Angaben der Anfrage zählen nur bei freier Eingabe'); } catch (Problem) {}
$app->vertragUngueltig($wv, ['kennung' => $kennung]);
$wv = $app->db->one('SELECT * FROM visits WHERE id=?', [$wv['id']]);
pruefe($stand($wv) === [] && $app->signiertFuer($wv) === [$reise], 'gilt nicht mehr, andere Unterschrift bleibt');
$e = $abgelehnt(fn() => $zahlen($wv, [$sono, $reise]), 'nach dem Widerruf wird wieder gefragt');
pruefe(!str_contains($e->getMessage(), 'Reiseberatung'), 'nur für die widerrufene: ' . $e->getMessage());
$melden(['name' => 'Wanda Widerruf', 'nummer' => '99', 'leistungen' => [$S], 'betrag' => 4500, 'am' => $am], 'signatur', $w);
pruefe($stand($wv) === [], 'dieselbe Unterschrift noch einmal gemeldet: bleibt ungültig');
$melden(['name' => 'Wanda Widerruf', 'nummer' => '99', 'leistungen' => [$S], 'betrag' => 4500], 'signatur');
pruefe(count($stand($wv)) === 1, 'neue Unterschrift gilt');
$frei2 = $besuch(['patient_id' => 'manual', 'context_id' => 'manual-2', 'patient_name' => 'Ohne Patient', 'patient_birthdate' => '', 'patient_nummer' => '']);
$app->vertragUngueltig($frei2, ['kennung' => $stand($wv)[0]['kennung'], 'patient_name' => 'Wanda Widerruf', 'patient_birthdate' => '1970-04-01', 'patient_nummer' => '']);
pruefe($stand($wv) === [], 'freie Eingabe');

// Zeitraum statt einer Behandlung: bis zum letzten Tag zählt jede Zahlung, jede einzeln bis zur Höhe des Betrags
$serie = ['patient_name' => 'Sina Serie', 'patient_nummer' => ''];
$SV = static fn(array $mehr = []): array => $mehr + ['name' => 'Sina Serie', 'leistungen' => [$S], 'betrag' => 4500, 'monate' => 12];
$in12 = static function (int $am, int $monate = 12): string { $z = new DateTimeImmutable(date('Y-m-01', $am)); $z = $z->modify("+$monate months"); return min((int)date('d', $am), (int)$z->format('t')) . '|' . $z->format('m.Y'); };
$kurz = static fn(string $tag): string => (int)substr($tag, 0, 2) . '|' . substr($tag, 3);
$sk = $melden($SV(['am' => $sam = time() - 100 * 86400]));
$sv = $stand($besuch($serie));
pruefe(count($sv) === 1 && $kurz($sv[0]['bis']) === $in12($sam) && $sv[0]['bezahlt'] === '', 'gilt bis, auch nach den 90 Tagen der Einstellung: ' . json_encode($sv));
for ($i = 0, $serienzahlung = []; $i < 3; $i++) $serienzahlung[] = $zahlen($besuch($serie), [$sono], ['method' => 'cash'])['id'];
pruefe((int)$app->db->one("SELECT COUNT(*) n FROM payments WHERE ohne_unterschrift_von<>'' AND id IN (?,?,?)", $serienzahlung)['n'] === 0, 'dreimal bezahlt, nie gefragt');
$app->db->query('UPDATE payments SET paid_at=? WHERE id=?', [time() - 5 * 86400, $serienzahlung[0]]);
$app->db->query('UPDATE payments SET paid_at=? WHERE id=?', [time() - 3 * 86400, $serienzahlung[1]]);
$sv = $stand($besuch($serie))[0];
pruefe($sv['bezahlt'] === 'zuletzt bezahlt am ' . date('d.m.Y') && $sv['offen'] === [$sono] && $sv['rest'] === 4500, 'zuletzt bezahlt am …: ' . json_encode($sv));
$app->db->query('UPDATE payments SET storno_at=? WHERE id=?', [time(), $serienzahlung[2]]);
pruefe($stand($besuch($serie))[0]['bezahlt'] === 'zuletzt bezahlt am ' . date('d.m.Y', time() - 3 * 86400), 'nach dem Storno die Zahlung davor');
$su = $besuch($serie); $sue = $zahlen($su, [$sono]);
pruefe($stand($besuch($serie))[0]['bezahlt'] === 'zuletzt Überweisung, offen seit ' . date('d.m.Y'), 'offene Überweisung ist nicht bezahlt');
$app->switchMethod($su, ['payment_id' => $sue['id'], 'request_id' => App::id(), 'method' => 'cash']);
pruefe($stand($besuch($serie))[0]['bezahlt'] === 'zuletzt bezahlt am ' . date('d.m.Y'), 'Zahlungsart gewechselt');
// Preis im Katalog inzwischen höher: fragen, danach wieder nicht
$app->db->query('UPDATE services SET price_cents=5000 WHERE id=?', [$sono]);
$abgelehnt(fn() => $zahlen($besuch($serie), [$sono]), 'Preis inzwischen höher als im Vertrag');
$app->db->query('UPDATE services SET price_cents=4500 WHERE id=?', [$sono]);
$abgelehnt(fn() => $zahlen($besuch($serie), [$sono, $reise]), 'andere Leistung gehört nicht dazu');
// Fünf neuere Einzelverträge verdrängen ihn nicht
for ($i = 1; $i <= 6; $i++) $melden(['name' => 'Sina Serie', 'leistungen' => [['id' => $reise, 'name' => 'Reiseberatung', 'code' => '1']], 'betrag' => 3000, 'am' => time() - $i * 3600], 'fragebogen');
$sv = $stand($besuch($serie));
pruefe(count($sv) === 5 && $sv[4]['bis'] !== '' && array_filter(array_column(array_slice($sv, 0, 4), 'bis')) === [], 'bleibt unter den fünf gezeigten: ' . json_encode(array_column($sv, 'bis')));
// Widerruf beendet ihn sofort, auch wenn dieselbe Unterschrift noch einmal gemeldet wird
$app->vertragUngueltig($besuch($serie), ['kennung' => 'signatur:' . $sk]); $melden($SV(['am' => $sam]), 'signatur', $sk);
pruefe(array_filter(array_column($stand($besuch($serie)), 'bis')) === [], 'widerrufen');
$abgelehnt(fn() => $zahlen($besuch($serie), [$sono]), 'nach dem Widerruf wird wieder gefragt');
// Letzter Tag, Ende, Tag aus dem Dokument, unerlaubte Werte; Aufräumen löscht nicht vor dem Ende
$zeitraum = static function (array $mehr) use ($melden, $SV, $app): string {
    static $m = 0; $name = 'Zeit Nummer' . ++$m;
    $melden($SV($mehr + ['name' => $name])); $app->vertraegeAbgleichen();
    return (string)($app->db->one('SELECT bis FROM vertraege ORDER BY rowid DESC LIMIT 1')['bis'] ?? '');
};
$um = static fn(string $tag): int => (int)strtotime($tag . ' 12:00');
pruefe($zeitraum(['am' => $um('2025-01-31'), 'monate' => 1]) === '2025-02-28' && $zeitraum(['am' => $um('2025-08-31'), 'monate' => 6]) === '2026-02-28' && $zeitraum(['am' => $um('2025-03-15'), 'monate' => 24]) === '2027-03-15', 'Monatsende');
pruefe($zeitraum(['am' => $um('2026-03-10'), 'bis' => '2027-03-08']) === '2027-03-08' && $zeitraum(['am' => $um('2026-03-10'), 'bis' => '2030-01-01']) === '2027-03-10', 'nie länger als im Dokument und nie länger als der Zeitraum');
foreach ([['monate' => 7], ['monate' => '12'], ['monate' => 0], ['monate' => -1], ['monate' => 1200], ['bis' => 'morgen'], ['bis' => '2027-02-31'], ['bis' => '']] as $falsch) pruefe($zeitraum($falsch) === '', 'eine Behandlung bei ' . json_encode($falsch));
pruefe($zeitraum(['monate' => null]) === '', 'ohne Zeitraum wie bisher eine Behandlung');
$ende = static function (string $name, string $bis, int $am) use ($melden, $SV, $app, $stand, $besuch): int {
    $k = $melden($SV(['name' => $name, 'monate' => 24])); $app->vertraegeAbgleichen();
    $app->db->query('UPDATE vertraege SET bis=?, am=? WHERE kennung=?', [$bis, $am, 'signatur:' . $k]);
    $app->vertraegeAbgleichen();
    return count($stand($besuch(['patient_name' => $name, 'patient_nummer' => ''])));
};
pruefe($ende('Lena Letzter', date('Y-m-d'), time() - 731 * 86400) === 1, 'am letzten Tag noch gültig, auch nach mehr als 730 Tagen nicht weggeräumt');
pruefe($ende('Vera Vorbei', date('Y-m-d', time() - 86400), time() - 731 * 86400) === 0 && $ende('Uwe Um', date('Y-m-d', time() - 86400), time() - 400 * 86400) === 0, 'danach zählt er nicht mehr');
// Unterschrieben nachts um 00:30 Uhr der Praxis, Schaltjahr
pruefe($zeitraum(['am' => (int)strtotime('2024-02-28 23:30 UTC'), 'monate' => 12]) === '2025-02-28' && $zeitraum(['am' => (int)strtotime('2026-06-30 22:15 UTC'), 'monate' => 1]) === '2026-08-01', 'Tag der Unterschrift in der Zeit der Praxis');
// Zwei Leistungen: je Zahlung zusammen höchstens der Betrag
$melden($SV(['name' => 'Zora Zwei', 'leistungen' => [$S, ['id' => $reise, 'name' => 'Reiseberatung', 'code' => '1']], 'betrag' => 7499]));
$zora = ['patient_name' => 'Zora Zwei', 'patient_nummer' => ''];
$zahlen($besuch($zora), [$sono], ['method' => 'cash']); $zahlen($besuch($zora), [$reise], ['method' => 'cash']); $zahlen($besuch($zora), [$sono], ['method' => 'cash']);
$abgelehnt(fn() => $zahlen($besuch($zora), [$sono, $reise]), 'beide zusammen über dem Betrag je Behandlung');
// dieselben beiden als Kombination: gleiche Grenze, sonst gilt der Vertrag auch dafür
$katalog->saveGroup(['label' => 'Reisepaket', 'services' => [$sono, $reise]]);
$paket = (string)$app->db->one("SELECT id FROM service_groups WHERE label='Reisepaket'")['id'];
$abgelehnt(fn() => $zahlen($besuch($zora), [], ['groups' => [$paket]]), 'Kombination über dem Betrag je Behandlung');
$melden($SV(['name' => 'Zora Zwei', 'leistungen' => [$S, ['id' => $reise, 'name' => 'Reiseberatung', 'code' => '1']], 'betrag' => 7500]));
for ($i = 0; $i < 2; $i++) pruefe($zahlen($besuch($zora), [], ['groups' => [$paket], 'method' => 'cash'])['payment_status'] === 'successful', 'Kombination innerhalb des Betrags, auch beim zweiten Mal');
// gleicher Name, aber andere Patientennummer: nie dessen Vertrag
$melden($SV(['name' => 'Nina Nummer', 'nummer' => '501']));
$abgelehnt(fn() => $zahlen($besuch(['patient_name' => 'Nina Nummer', 'patient_nummer' => '502']), [$sono]), 'Zeitraum eines anderen Patienten');
// Ohne Betrag zählt auch ein Zeitraum nicht
$melden($SV(['name' => 'Olga Ohne', 'betrag' => null]));
$abgelehnt(fn() => $zahlen($besuch(['patient_name' => 'Olga Ohne', 'patient_nummer' => '']), [$sono]), 'Zeitraum ohne Betrag');
// Datenbank vom Stand davor: Spalte kommt dazu, vorhandene Verträge gelten für eine Behandlung
$altdb = new PraxisherzKasse\Database($ordner . '/altstand'); $altdb->migrate();
$altdb->pdo->exec("ALTER TABLE vertraege DROP COLUMN bis; INSERT INTO vertraege(kennung,quelle,leistungen,am) VALUES('a','signatur','[]',1); PRAGMA user_version=38"); $altdb->migrate();
pruefe($altdb->one('SELECT bis FROM vertraege')['bis'] === '', 'Umstellung: eine Behandlung');

// Zurückgenommen, abgelaufen, Unbrauchbares
$melden(['weg' => true], 'signatur', $ohne);
pruefe(count($stand($besuch())) === 0, 'zurückgenommener Vertrag gilt nicht mehr');
$alt = $melden(['name' => 'Ida Alt', 'am' => time() - 91 * 86400, 'leistungen' => [$S], 'betrag' => 4500]);
$ida = ['patient_name' => 'Ida Alt', 'patient_nummer' => ''];
pruefe($stand($besuch($ida)) === [], 'nach 90 Tagen abgelaufen');
$lang = $werte; $lang['ablauf'] = ['vertrag_tage' => 120];
$app2 = new App(new Config($lang));
pruefe(count($app2->state($besuch($ida), ['csrf' => 'x'])['vertraege']) === 1, 'Gültigkeit einstellbar');
foreach ([0, 731, 'x'] as $falsch) { $f = $werte; $f['ablauf'] = ['vertrag_tage' => $falsch]; $ok = false; try { new Config($f); } catch (RuntimeException) { $ok = true; } pruefe($ok, 'Gültigkeit außerhalb der Grenzen'); }
$vorher = (int)$app->db->one('SELECT COUNT(*) n FROM vertraege')['n'];
foreach (['kein json', '[]', '{"format":2}'] as $roh) $melden(['roh' => $roh]);
$melden(['leistungen' => []]); $melden(['leistungen' => [$S], 'am' => time() + 86400]); $melden(['leistungen' => [$S], 'geburtsdatum' => '1.4.1970']); $melden(['leistungen' => [$S], 'titel' => str_repeat('x', 40000)]);
symlink('/etc/hostname', "$aus/signatur/vertrag/" . str_repeat('a', 16) . '.json');
file_put_contents("$aus/signatur/vertrag/../vertrag/anders.json", '{}');
$app->vertraegeAbgleichen();
pruefe((int)$app->db->one('SELECT COUNT(*) n FROM vertraege')['n'] === $vorher, 'Unbrauchbares wird nicht übernommen');
pruefe(array_map('basename', glob("$aus/signatur/vertrag/*.json")) === [str_repeat('a', 16) . '.json', 'anders.json'], 'Unbrauchbares gelöscht, Fremdes nicht angefasst');
unlink("$aus/signatur/vertrag/" . str_repeat('a', 16) . '.json');
$app->db->query("UPDATE vertraege SET am = 1000, bis = CASE WHEN bis = '' THEN '' ELSE '2020-01-01' END"); $app->vertraegeAbgleichen();
pruefe((int)$app->db->one('SELECT COUNT(*) n FROM vertraege')['n'] === 0, 'Uraltes wird entfernt');

// ---- „Noch in T2med buchen“ -----------------------------------------------------------------------------------------------------------
$tage = 0;
$zahlung = static function (array $f = []) use ($app, $besuch, &$tage): string {
    $f += ['id' => bin2hex(random_bytes(16)), 'visit_id' => $besuch()['id'], 'request_id' => bin2hex(random_bytes(8)), 'request_hash' => 'x', 'reference' => bin2hex(random_bytes(8)), 'reader_id' => 'r1', 'amount_cents' => 2500, 'services_json' => '[]',
        'payment_status' => 'successful', 'payment_method' => 'card', 't2med_invoice' => 'R' . ++$tage, 'created_at' => time() - $tage * 40 * 86400, 'paid_at' => time() - $tage * 40 * 86400];
    $app->db->query('INSERT INTO payments (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
    return $f['id'];
};
$a = $zahlung(); $b = $zahlung(['payment_method' => 'cash', 'reader_id' => 'cash']);
$zahlung(['payment_status' => 'transfer_open', 'payment_method' => 'transfer', 'paid_at' => null]);      // offene Überweisung gehört nie dazu
$zahlung(['storno_at' => time()]); $zahlung(['voided_at' => time()]); $zahlung(['t2med_done_at' => time()]); $zahlung(['t2med_invoice' => null]); $zahlung(['reader_id' => 'mock-reader']); $zahlung(['payment_status' => 'failed']);
$vg = new Vorgaenge($app->db, $app->config);
$l = $vg->buchen();
pruefe(array_column($l['items'], 'id') === [$a, $b] && $l['zahl'] === 2 && $vg->buchenZahl() === 2, 'nur bezahlte T2med-Rechnungen ohne Haken, über alle Tage: ' . json_encode(array_column($l['items'], 'number')));
pruefe($vg->markDone([$a], true) === 1 && array_column($vg->buchen()['items'], 'id') === [$b], 'abgehakt: verschwindet sofort');
// Zwei PCs: Der zweite Haken ändert nichts mehr, sein „Rückgängig“ (nur geänderte Kennungen) nimmt den ersten nicht zurück
$app->db->query('UPDATE payments SET t2med_done_at=1000 WHERE id=?', [$a]);
$ids = null; pruefe($vg->markDone([$a, $b], true, $ids) === 1 && $ids === [$b] && (int)$app->db->one('SELECT t2med_done_at z FROM payments WHERE id=?', [$a])['z'] === 1000, 'schon abgehakt bleibt, wie es ist: ' . json_encode($ids));
pruefe($vg->markDone([$b], false) === 1 && $vg->markDone([$b], false) === 0, 'zurück nur einmal');
pruefe($vg->markDone([$a], false) === 1 && $vg->buchenZahl() === 2, 'Rückgängig: steht wieder da');
// Inzwischen storniert (anderer PC, Liste noch offen): wird nicht mehr abgehakt; „Rückgängig“ geht auch nach einem Storno noch
$app->db->query('UPDATE payments SET storno_at=? WHERE id=?', [time(), $b]);
pruefe($vg->markDone([$b], true, $g) === 0 && $g === [] && $vg->buchenZahl() === 1, 'Storniertes nicht abhaken');
$app->db->query('UPDATE payments SET storno_at=NULL WHERE id=?', [$b]);
pruefe($vg->buchenZahl() === 2, 'wieder zwei');
// Viele Zeilen: höchstens 500 auf einmal, die Zahl nennt alle; „alle abhaken“ geht für jede angezeigte
$app->db->transaction(function () use ($zahlung): void { for ($i = 0; $i < 510; $i++) $zahlung(['paid_at' => 1700000000 + $i]); });
$l = $vg->buchen(); pruefe(count($l['items']) === 500 && $l['zahl'] === 512, 'viele Zeilen');
pruefe($vg->markDone(array_column($l['items'], 'id'), true) === 500 && count($vg->buchen()['items']) === 12, 'der Rest rückt nach');
$aus1 = $werte; $aus1['fhir']['buchen_liste'] = false;
$zu = new Vorgaenge($app->db, new Config($aus1));
$ok = false; try { $zu->buchen(); } catch (Problem) { $ok = true; }
pruefe(!$zu->buchenAn() && $ok, 'abschaltbar');
pruefe(Settings::SCHEMA['fhir']['fields']['buchen_liste']['default'] === true, 'Vorgabe an');
pruefe(array_column($app->hinweise('/kasse'), 'zahl') === [] || !str_contains((string)json_encode($app->hinweise('/kasse'), JSON_UNESCAPED_UNICODE), 'buchen'), 'keine neue Zahl am Menü');
// Die Patientennummer gehört nach dem Einlesen aus T2med jemand anderem: Der Vertrag des Früheren gilt nicht für den Neuen, ein eigener schon
PraxisherzPatienten::$ordner = "$ordner/verz"; mkdir("$ordner/verz"); PraxisherzPatienten::verzeichnis();
$einlesen = static function (string $z) use ($ordner): void {
    $v = Praxisherz\Core\Verzeichnis::class;
    $v::$ordner = "$ordner/verz"; $v::$nurLesen = false; $v::zuruecksetzen();
    $v::importAblegen("Patientennummer;Vorname;Nachname;Geburtsdatum;Telefon (Privat)\n$z\n"); $v::abgleich(true);
    PraxisherzPatienten::verzeichnis();
};
$einlesen('8801;Pia;Vorher;01.02.1950;');
$melden(['name' => 'Pia Vorher', 'geburtsdatum' => '1950-02-01', 'nummer' => '8801', 'leistungen' => [$S]]);
$pia = $besuch(['patient_name' => 'Pia Vorher', 'patient_birthdate' => '1950-02-01', 'patient_nummer' => '8801']);
pruefe(count($stand($pia)) === 1, 'Vertrag der ersten Person');
$einlesen('8801;Pia;Neuname;01.02.1950;');
pruefe(count($stand(['patient_name' => 'Pia Neuname'] + $pia)) === 1, 'nach der Heirat gilt er weiter');
$einlesen('8801;Max;Nachfolger;09.09.1980;');
$max = $besuch(['patient_name' => 'Max Nachfolger', 'patient_birthdate' => '1980-09-09', 'patient_nummer' => '8801']);
pruefe($stand($max) === [], 'gilt nicht für die andere Person: ' . json_encode($stand($max)));
$melden(['name' => 'Max Nachfolger', 'geburtsdatum' => '1980-09-09', 'nummer' => '8801', 'leistungen' => [$S]]);
pruefe(count($stand($max)) === 1, 'der eigene Vertrag gilt');
echo "Verträge aus Signatur und Fragebogen, Leistungsliste, „Noch in T2med buchen“: ok\n";
// Zusammen mit Rechnungsnummer, Wechsel der Zahlungsart und Storno (eigener Datenordner)
passthru(escapeshellarg(PHP_BINARY) . ' -d date.timezone=Europe/Berlin ' . escapeshellarg(__DIR__ . '/vertraege-zahlart.php'), $code);
exit($code);
