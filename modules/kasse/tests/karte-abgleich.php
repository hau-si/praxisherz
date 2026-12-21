<?php
declare(strict_types=1);
// Ungeklärte und liegen gebliebene Kartenzahlungen: Start ohne Antwort von SumUp gibt das Terminal nach 10 Minuten ohne Umsatz
// von selbst frei, „Am Terminal geprüft: nicht bezahlt“ von Hand (nur nach Abgleich, mit Protokoll ohne Patientendaten), Zeitdienst
// gleicht laufende Zahlungen auch nach geschlossenem Fenster und abgelaufenem Besuch ab, Nachkontrolle für „nicht erfolgt“ erklärte
// Zahlungen, Hinweise nur als Zahlen. Nur erfundene Daten, kein Netz (NetzNachbau).
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config};

/** Freie Kartenzahlung über 23,40 € starten. */
function kassieren(App $app, array $besuch, string $art = 'card'): array {
    return $app->start($besuch, ['request_id' => App::id(), 'services' => [], 'manual_amount' => '23,40', 'method' => $art]);
}
/** Start, dessen Antwort verloren geht: Die Kasse kennt weder Checkout- noch Transaktionskennung. */
function ohneAntwort(App $app, NetzNachbau $netz, array $besuch): array {
    $netz->stoerung['start'] = true;
    try { return kassieren($app, $besuch); } finally { unset($netz->stoerung['start']); }
}
/** Zahlung um $sekunden altern lassen und den Prüfabstand zurücksetzen. */
function altern(App $app, string $zahlung, int $sekunden): void {
    $app->db->query('UPDATE payments SET created_at = created_at - ?, checked_at = 0, ohne_umsatz_seit = ohne_umsatz_seit - ? WHERE id = ?', [$sekunden, $sekunden, $zahlung]);
}
function titel(App $app): array { return array_column($app->hinweise('/kasse'), 'titel'); }

$ordner = testordner('abgleich');
$werte = testwerte($ordner, ['sumup' => sumupLive('terminal-empfang'), 'practice' => ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt']]);
$netz = new NetzNachbau();
$app = new App(new Config($werte), $netz);
$app->db->migrate();
pruefe((int)$app->db->query('PRAGMA user_version')->fetchColumn() === 34, 'Datenbank nicht auf Version 34');
$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
[$anna] = besuchOeffnen($app, 'platz-anna');
[$bert] = besuchOeffnen($app, 'platz-bert');

// ---- Start ohne Antwort: bleibt belegt, bis SumUp 10 Minuten durchgehend keinen Umsatz kennt ----
$erste = ohneAntwort($app, $netz, $anna);
pruefe($erste['payment_status'] === 'unknown' && zahlungZeile($app, $erste['id'])['checkout_id'] === null, 'Verlorener Start nicht als ungeklärt gespeichert');
pruefe($app->poll($anna, $erste['id'])['payment_status'] === 'unknown', 'Ungeklärter Start sofort freigegeben');
$seit = zahlungZeile($app, $erste['id'])['ohne_umsatz_seit'];
pruefe($seit !== null && abs((int)$seit - time()) < 5, 'Beginn „ohne Umsatz“ nicht gemerkt');
altern($app, $erste['id'], 500);
pruefe($app->poll($anna, $erste['id'])['payment_status'] === 'unknown', 'Vor Ablauf der 10 Minuten freigegeben');
abgelehnt(fn() => kassieren($app, $bert), 'Ungeklärte Zahlung gibt das Terminal frei');
// SumUp nicht erreichbar: keine Freigabe, auch wenn die Zeit um ist.
altern($app, $erste['id'], 200);
$netz->stoerung['status'] = true;
pruefe($app->poll($anna, $erste['id'])['payment_status'] === 'unknown', 'Ohne Antwort von SumUp freigegeben');
unset($netz->stoerung['status']);
pruefe(in_array('Kartenzahlung ungeklärt', titel($app), true), 'Hinweis auf das belegte Terminal fehlt');
pruefe(array_sum(array_column($app->hinweise('/kasse'), 'zahl')) === 0, 'Zahl am Menüeintrag zählt mehr als offene Rechnungen');
$app->db->query('UPDATE payments SET checked_at = 0 WHERE id = ?', [$erste['id']]);
$stand = $app->poll($anna, $erste['id']);
$zeile = zahlungZeile($app, $erste['id']);
pruefe($stand['payment_status'] === 'failed' && $zeile['geklaert'] === 'zeit' && str_contains($stand['error_message'], 'nicht erfolgt') && $stand['discardable'] === true,
    'Nach 10 Minuten ohne Umsatz nicht als nicht erfolgt vermerkt: ' . json_encode($stand));
pruefe(!in_array('Kartenzahlung ungeklärt', titel($app), true), 'Hinweis bleibt nach der Freigabe stehen');

// Mit bestätigtem Start (Checkout bekannt) gilt die Frist nicht: Dort meldet das Terminal selbst das Ende.
$zweite = kassieren($app, $bert);
pruefe($zweite['payment_status'] === 'pending', 'Terminal nach der Freigabe nicht frei');
$app->poll($bert, $zweite['id']);
altern($app, $zweite['id'], 5000);
pruefe($app->poll($bert, $zweite['id'])['payment_status'] === 'pending' && zahlungZeile($app, $zweite['id'])['geklaert'] === '', 'Laufende Zahlung mit bekanntem Checkout nach Zeit beendet');
$netz->amTerminal('cl-2', 'cancelled');
$app->db->query('UPDATE payments SET checked_at = 0 WHERE id = ?', [$zweite['id']]);
pruefe($app->poll($bert, $zweite['id'])['payment_status'] === 'cancelled', 'Abbruch am Terminal nicht erkannt');

// Kam die Zahlung trotz verlorener Antwort zustande, zählt der Umsatz – auch nach mehr als 10 Minuten.
[$carla] = besuchOeffnen($app, 'platz-carla');
$dritte = ohneAntwort($app, $netz, $carla);
$app->poll($carla, $dritte['id']);
altern($app, $dritte['id'], 900);
$netz->amTerminal('cl-3', 'successful');
$stand = $app->poll($carla, $dritte['id']);
pruefe($stand['payment_status'] === 'successful' && zahlungZeile($app, $dritte['id'])['ohne_umsatz_seit'] === null, 'Bezahlte Zahlung nach der Frist als nicht erfolgt gewertet');

// ---- „Am Terminal geprüft: nicht bezahlt“ von Hand ----
[$dora] = besuchOeffnen($app, 'platz-dora');
[$emil] = besuchOeffnen($app, 'platz-emil');
$vierte = ohneAntwort($app, $netz, $dora);
pruefe(abgelehnt(fn() => $app->nichtBezahlt($dora, $vierte['id'], 'ben'), 'Eben gestartete Zahlung von Hand beendet')->http === 409, 'Falscher Fehlercode (zu früh)');
altern($app, $vierte['id'], 200);
$netz->stoerung['status'] = true;
pruefe(abgelehnt(fn() => $app->nichtBezahlt($dora, $vierte['id'], 'ben'), 'Ohne Abgleich mit SumUp von Hand beendet')->http === 502, 'Falscher Fehlercode (SumUp nicht erreichbar)');
unset($netz->stoerung['status']);
pruefe(zahlungZeile($app, $vierte['id'])['payment_status'] === 'unknown', 'Abgelehnter Vermerk ändert die Zahlung');
abgelehnt(fn() => $app->nichtBezahlt($dora, App::id(), 'ben'), 'Unbekannte Zahlung von Hand beendet');
// Der fremde Arbeitsplatz (Terminalanzeige) darf den Vorgang beenden; er sieht dabei nichts vom Patienten.
$antwort = $app->nichtBezahlt($emil, $vierte['id'], 'ben');
$zeile = zahlungZeile($app, $vierte['id']);
pruefe($antwort['payment'] === null && $antwort['reader_payment'] === null && str_contains($antwort['message'], 'wieder frei'), 'Antwort des Vermerks falsch: ' . json_encode($antwort));
pruefe($zeile['payment_status'] === 'failed' && $zeile['geklaert'] === 'hand' && str_contains($zeile['error_message'], 'nicht bezahlt'), 'Vermerk von Hand nicht gespeichert');
$protokoll = (string)file_get_contents($ordner . '/admin-audit.log');
pruefe(str_contains($protokoll, 'karte_nicht_bezahlt ben ' . $vierte['id']), 'Vermerk fehlt im Protokoll: ' . $protokoll);
pruefe(!str_contains($protokoll, 'platz-dora') && preg_match('/^\S+ \S+ 192\.0\.2\.10 karte_nicht_bezahlt ben [a-f0-9]{32}$/m', $protokoll) === 1, 'Protokoll enthält mehr als Zeit, Adresse, Anmeldename und Kennung: ' . $protokoll);
pruefe(str_contains($app->nichtBezahlt($emil, $vierte['id'], 'ben')['message'], 'bereits'), 'Zweiter Klick nicht abgefangen');
// Eigene Zahlung; eine laufende Zahlung (Karte kann noch am Terminal sein) muss erst abgebrochen werden.
$fuenfte = kassieren($app, $emil);
altern($app, $fuenfte['id'], 200);
pruefe(abgelehnt(fn() => $app->nichtBezahlt($emil, $fuenfte['id'], 'ben'), 'Laufende Zahlung von Hand beendet')->http === 409, 'Falscher Fehlercode (läuft noch)');
// Meldet SumUp die Zahlung beim Abgleich als bezahlt, bleibt sie bezahlt.
$netz->amTerminal('cl-5', 'successful');
$antwort = $app->nichtBezahlt($emil, $fuenfte['id'], 'ben');
pruefe($antwort['payment']['payment_status'] === 'successful' && str_contains($antwort['message'], 'bezahlt erfasst'), 'Bezahlte Zahlung als nicht bezahlt vermerkt');
// Abgeschlossene Besuche bedienen das Terminal nicht. Das Recht prüft die Schnittstelle vor dem Aufruf.
$app->db->query('UPDATE visits SET completed_at = ? WHERE id = ?', [time(), $dora['id']]);
abgelehnt(fn() => $app->nichtBezahlt($dora, $vierte['id'], 'ben'), 'Abgeschlossener Besuch vermerkt „nicht bezahlt“');
$api = (string)file_get_contents(dirname(__DIR__) . '/seiten/api.php');
$ab = strpos($api, "'karte_nicht_bezahlt'");
pruefe($ab !== false && ($recht = strpos($api, "\$recht('storno'", $ab)) !== false && $recht < strpos($api, '$app->nichtBezahlt(', $ab), 'api.php: „nicht bezahlt“ ohne Prüfung des Rechts');
$skript = (string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
pruefe(str_contains($skript, "api('karte_nicht_bezahlt'") && !preg_match('/\b(alert|confirm)\(/', $skript), 'app.js: Vermerk fehlt oder nutzt ein Browser-Fenster');

// ---- Zeitdienst: Fenster geschlossen, Besuch abgelaufen ----
[$frieda] = besuchOeffnen($app, 'platz-frieda');
$sechste = kassieren($app, $frieda);
$vorher = $netz->anSumup();
pruefe($app->zahlungenAbgleichen() === [] && $netz->anSumup() === $vorher, 'Zeitdienst fragt für eine eben gestartete Zahlung nach');
altern($app, $sechste['id'], 400);
$app->db->query('UPDATE visits SET expires_at = 1 WHERE id = ?', [$frieda['id']]);
abgelehnt(fn() => $app->visit(['hash' => 'x'], $frieda['id']), 'Abgelaufener Besuch noch erreichbar');
$netz->stoerung['status'] = true;
pruefe($app->zahlungenAbgleichen() === [] && zahlungZeile($app, $sechste['id'])['payment_status'] === 'pending', 'Zeitdienst ändert die Zahlung ohne Antwort von SumUp');
unset($netz->stoerung['status']);
$netz->amTerminal('cl-6', 'successful');
$lauf = $app->zahlungenAbgleichen();
$zeile = zahlungZeile($app, $sechste['id']);
pruefe($zeile['payment_status'] === 'successful' && $zeile['paid_at'] !== null && $zeile['transaction_id'] === 'tx-cl-6' && $zeile['geklaert'] === 'dienst' && $zeile['doc_status'] === 'pending',
    'Zeitdienst erfasst die bezahlte Zahlung nicht: ' . json_encode($zeile));
pruefe($lauf === ['Zahlung ' . $sechste['reference'] . ': successful'] && !str_contains(implode(' ', $lauf), 'platz-frieda'), 'Protokollzeile des Zeitdiensts falsch: ' . json_encode($lauf));
pruefe(in_array('1 Kartenzahlung ohne Abschluss', titel($app), true), 'Hinweis „Zahlung ohne Abschluss“ fehlt: ' . json_encode(titel($app)));
pruefe(!str_contains(json_encode($app->hinweise('/kasse')), 'platz-'), 'Hinweise enthalten mehr als Zahlen');
[$gerd] = besuchOeffnen($app, 'platz-gerd');
pruefe(kassieren($app, $gerd)['payment_status'] === 'pending', 'Terminal nach dem Abgleich nicht frei');
pruefe($app->zahlungenAbgleichen() === [], 'Zweiter Lauf meldet erneut');

// Der Zeitdienst gibt auch einen verlorenen Start nach 10 Minuten frei (niemand hat das Fenster offen).
$netz->amTerminal('cl-7', 'cancelled');
$siebte = $app->db->one("SELECT id FROM payments WHERE visit_id = ?", [$gerd['id']])['id'];
altern($app, $siebte, 400);
pruefe($app->zahlungenAbgleichen() === ['Zahlung ' . zahlungZeile($app, $siebte)['reference'] . ': cancelled'], 'Zeitdienst erkennt den Abbruch am Terminal nicht');
[$hanna] = besuchOeffnen($app, 'platz-hanna');
$achte = ohneAntwort($app, $netz, $hanna);
altern($app, $achte['id'], 300);
$app->zahlungenAbgleichen();
pruefe(zahlungZeile($app, $achte['id'])['payment_status'] === 'unknown', 'Zeitdienst gibt vor Ablauf der Frist frei');
altern($app, $achte['id'], 700);
$app->zahlungenAbgleichen();
pruefe(zahlungZeile($app, $achte['id'])['geklaert'] === 'zeit' && zahlungZeile($app, $achte['id'])['payment_status'] === 'failed', 'Zeitdienst gibt den verlorenen Start nicht frei');

// ---- Nachkontrolle: „nicht erfolgt“ erklärt, SumUp meldet später doch bezahlt ----
$vorher = $netz->anSumup();
pruefe($app->zahlungenAbgleichen() === [] && $netz->anSumup() === $vorher, 'Nachkontrolle fragt öfter als alle 10 Minuten');
$netz->amTerminal('cl-8', 'successful');
$app->db->query('UPDATE payments SET checked_at = 0 WHERE id = ?', [$achte['id']]);
$lauf = $app->zahlungenAbgleichen();
$zeile = zahlungZeile($app, $achte['id']);
pruefe($zeile['payment_status'] === 'successful' && $zeile['geklaert'] === 'doch' && $zeile['paid_at'] !== null && str_contains($lauf[0] ?? '', 'nachträglich bezahlt'), 'Nachträglich bezahlte Zahlung nicht erfasst: ' . json_encode($zeile));
// Wurde im Vorgang inzwischen anders kassiert (bar), bleibt die Kartenzahlung „nicht erfolgt“ und wird gemeldet.
[$ida] = besuchOeffnen($app, 'platz-ida');
$neunte = ohneAntwort($app, $netz, $ida);
altern($app, $neunte['id'], 200);
$app->nichtBezahlt($ida, $neunte['id'], 'ben');
$bar = kassieren($app, $ida, 'cash');
pruefe($bar['payment_status'] === 'successful', 'Barzahlung nach dem Vermerk nicht möglich');
$netz->amTerminal('cl-9', 'successful');
$app->db->query('UPDATE payments SET checked_at = 0 WHERE id = ?', [$neunte['id']]);
$app->zahlungenAbgleichen();
$zeile = zahlungZeile($app, $neunte['id']);
pruefe($zeile['payment_status'] === 'failed' && $zeile['geklaert'] === 'doppelt' && $zeile['transaction_id'] === 'tx-cl-9', 'Doppelte Zahlung nicht gemeldet: ' . json_encode($zeile));
pruefe(in_array('Kartenzahlung nachträglich eingegangen', titel($app), true), 'Hinweis auf die nachträglich eingegangene Zahlung fehlt');
pruefe(zahlungZeile($app, $bar['id'])['payment_status'] === 'successful', 'Barzahlung durch die Nachkontrolle verändert');
// Nach einem Tag fragt die Nachkontrolle nicht mehr.
$app->db->query("UPDATE payments SET geklaert = 'hand', checked_at = 0, created_at = ? WHERE id = ?", [time() - 90000, $neunte['id']]);
$vorher = $netz->anSumup();
$app->zahlungenAbgleichen();
pruefe($netz->anSumup() === $vorher, 'Nachkontrolle läuft länger als einen Tag');

// ---- Testmodus: kein Abgleich, kein Knopf nötig ----
$werte['sumup']['mode'] = 'mock';
$werte['app']['state_dir'] = testordner('abgleich-test');
$test = new App(new Config($werte));
$test->db->migrate();
[$jan] = besuchOeffnen($test, 'test-jan');
$zehnte = kassieren($test, $jan);
altern($test, $zehnte['id'], 900);
pruefe($test->zahlungenAbgleichen() === [] && zahlungZeile($test, $zehnte['id'])['payment_status'] === 'pending', 'Testmodus: Zeitdienst ändert Testzahlungen');

// ---- Dienst und Aufruf ----
$modul = (string)file_get_contents(dirname(__DIR__) . '/module.toml');
foreach (['service', 'timer'] as $endung) {
    $name = 'praxisherz-kasse-zahlungen.' . $endung;
    pruefe(str_contains($modul, '"' . $name . '"') && is_file(dirname(__DIR__) . '/systemd/' . $name), $name . ' fehlt in module.toml oder im Ordner systemd');
}
$dienst = (string)file_get_contents(dirname(__DIR__) . '/systemd/praxisherz-kasse-zahlungen.service');
pruefe(preg_match_all('/^Exec\w*=(.*)$/m', $dienst, $exec) === 1 && $exec[1][0] === '/usr/bin/php /opt/praxisherz/kasse/current/bin/praxisherz-kasse zahlungen', 'Aufruf des Diensts falsch');
pruefe(str_contains($dienst, 'User=ph-kasse') && str_contains($dienst, 'Type=oneshot') && str_contains($dienst, 'NoNewPrivileges=yes'), 'Dienst ohne Benutzer, Art oder Härtung');
pruefe(str_contains((string)file_get_contents(dirname(__DIR__) . '/bin/praxisherz-kasse'), "case 'zahlungen':"), 'bin/praxisherz-kasse kennt „zahlungen“ nicht');

// Buchhaltung läuft im selben Dienst mit: nach dem Abgleich, zeitlich begrenzt, mit Schreibrecht für die Ablage; kein eigener Zeitgeber mehr
$prog = (string)file_get_contents(dirname(__DIR__) . '/bin/praxisherz-kasse');
pruefe(strpos($prog, 'zahlungenAbgleichen()') < strpos($prog, 'ks_buchhaltung($app, 20)') && !str_contains($modul, 'kasse-buchhaltung'), 'Buchhaltung nicht im Lauf der Zahlungen');
pruefe(preg_match('#^ReadWritePaths=.*-/var/spool/praxisherz/ablage/kasse( |$)#m', $dienst) === 1, 'Dienst darf die DATEV-Datei nicht ablegen');

echo "OK: verlorener Start nach 10 Minuten frei, Vermerk „nicht bezahlt“ mit Abgleich und Protokoll, Zeitdienst nach geschlossenem Fenster, Nachkontrolle, Hinweise, Testmodus, Dienst.\n";
