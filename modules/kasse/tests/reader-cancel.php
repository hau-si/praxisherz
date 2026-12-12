<?php
declare(strict_types=1);
// Ein Kartenterminal, mehrere Arbeitsplätze: Belegung, Abbruch eines fremden Vorgangs über die Terminalanzeige, Statusabgleich
// vor jedem Abbruch, verlorene Antworten, veraltete Klicks, Erfolg kurz vor dem Abbruch und Trennung der Patienten.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{App, Config};

/** Freie Zahlung (ohne Leistungen) über 23,40 € starten. */
function kassieren(App $app, array $besuch): array {
    return $app->start($besuch, ['request_id' => App::id(), 'services' => [], 'manual_amount' => '23,40']);
}
/** Prüfabstand zurücksetzen, damit der nächste Abruf wirklich bei SumUp nachfragt. */
function sofortPruefen(App $app, string $zahlung): void {
    $app->db->query('UPDATE payments SET checked_at=0 WHERE id=?', [$zahlung]);
}

$werte = testwerte(testordner('terminal'), ['sumup' => sumupLive('terminal-empfang')]);
$netz = new NetzNachbau();
$app = new App(new Config($werte), $netz);
$app->db->migrate();
[$anna, $annaBrowser] = besuchOeffnen($app, 'platz-anna');
[$bert, $bertBrowser] = besuchOeffnen($app, 'platz-bert');
[$carla, $carlaBrowser] = besuchOeffnen($app, 'platz-carla');

// Anna kassiert; Bert sieht in der Terminalanzeige nur das Nötigste (keine Patientendaten), Anna sieht ihren Vorgang dort nicht.
$erste = kassieren($app, $anna);
pruefe($erste['amount_cents'] === 2340, 'Betrag falsch');
$anzeige = $app->state($bert, $bertBrowser)['reader_payment'];
pruefe(($anzeige['id'] ?? '') === $erste['id'], 'Terminalanzeige zeigt nicht den laufenden Vorgang');
pruefe(array_keys($anzeige) === ['id', 'amount_cents', 'reference', 'payment_status', 'error_message'], 'Terminalanzeige enthält mehr als Betrag, Referenz und Status');
pruefe($app->state($anna, $annaBrowser)['reader_payment'] === null, 'Eigene Zahlung erscheint als fremder Vorgang');
abgelehnt(fn() => kassieren($app, $bert), 'Terminal doppelt belegt');
abgelehnt(fn() => $app->poll($bert, $erste['id']), 'Fremde Zahlung über den Zahlungsabruf lesbar');
abgelehnt(fn() => $app->readerAction($anna, $erste['id'], true), 'Eigener Vorgang über die Terminalanzeige abbrechbar');

// SumUp nicht erreichbar: ohne geklärten Stand kein Abbruchauftrag.
$netz->stoerung['status'] = true;
$antwort = $app->readerAction($bert, $erste['id'], true);
pruefe($netz->abbrueche === 0 && $antwort['reader_payment'] !== null, 'Abbruch trotz unbekanntem Zahlungsstand gesendet');
unset($netz->stoerung['status']);

// Antwort auf den Abbruch geht verloren: Der Vorgang bleibt offen, die Meldung sagt das.
$netz->stoerung['abbruch'] = true;
$antwort = $app->readerAction($bert, $erste['id'], true);
pruefe($antwort['reader_payment']['payment_status'] === 'pending' && str_contains($antwort['message'], 'verloren'), 'Verlorene Abbruchantwort als Erfolg gewertet');
unset($netz->stoerung['abbruch']);

// Zweiter Versuch: Abbruch angefragt (HTTP 202), das Terminal bleibt aber belegt, bis SumUp den Abbruch meldet.
$antwort = $app->readerAction($bert, $erste['id'], true);
pruefe($antwort['reader_payment']['payment_status'] === 'cancel_requested' && $netz->abbrueche === 2, 'Abbruch lässt sich nicht wiederholen');
abgelehnt(fn() => kassieren($app, $bert), 'Angenommener Abbruchauftrag gibt das Terminal zu früh frei');
sofortPruefen($app, $erste['id']);
pruefe($app->readerAction($bert, $erste['id'])['reader_payment']['payment_status'] === 'cancel_requested', 'Statusabruf vergisst den Abbruchauftrag');
$netz->amTerminal('cl-1', 'cancelled');
sofortPruefen($app, $erste['id']);
pruefe($app->readerAction($bert, $erste['id'])['reader_payment'] === null, 'Bestätigter Abbruch gibt das Terminal nicht frei');
pruefe(count($netz->kassen) === 1, 'Nach dem Abbruch wurde von selbst eine neue Zahlung gestartet');

// Bert kassiert jetzt; Carlas veralteter Klick auf „Abbrechen“ (für Annas alten Vorgang) trifft Berts Zahlung nicht.
$zweite = kassieren($app, $bert);
$alt = $app->readerAction($carla, $erste['id'], true);
pruefe($netz->abbrueche === 2 && ($alt['reader_payment']['id'] ?? '') === $zweite['id'], 'Veralteter Abbruch trifft die neue Zahlung');

// Berts Zahlung gelingt kurz vor Carlas Abbruch: frisch nachfragen, Erfolg behalten, nichts abbrechen oder in die Akte schreiben.
$netz->amTerminal('cl-2', 'successful');
$app->db->query('UPDATE payments SET checked_at=? WHERE id=?', [time(), $zweite['id']]);
$antwort = $app->readerAction($carla, $zweite['id'], true);
$zeile = zahlungZeile($app, $zweite['id']);
pruefe($antwort['reader_payment'] === null && str_contains($antwort['message'], 'erfolgreich') && $netz->abbrueche === 2, 'Erfolg vor dem Abbruch nicht frisch abgeglichen');
pruefe($zeile['payment_status'] === 'successful' && $zeile['paid_at'] !== null && $zeile['transaction_id'] === 'tx-cl-2' && $zeile['doc_status'] === 'pending',
    'Erfolgreiche Zahlung oder offene Dokumentation verändert');
pruefe(zeilen($app, 'mock_records') === 0, 'Abbruch schreibt in die Akte');

// Start ohne Antwort (kein Checkout bekannt): Abbruch nur anfragen, Terminal bleibt bis zur Klärung belegt.
$netz->stoerung['start'] = true;
$dritte = kassieren($app, $carla);
unset($netz->stoerung['start']);
pruefe($app->readerAction($anna, $dritte['id'], true)['reader_payment']['payment_status'] === 'cancel_requested', 'Ungeklärter Start wird ohne Prüfung freigegeben');
abgelehnt(fn() => kassieren($app, $anna), 'Ungeklärte Zahlung gibt das Terminal frei');
// Vorgang eines anderen Terminals und abgeschlossene Besuche dürfen das Terminal nicht bedienen.
$app->db->query('UPDATE payments SET reader_id=? WHERE id=?', ['terminal-labor', $dritte['id']]);
abgelehnt(fn() => $app->readerAction($anna, $dritte['id'], true), 'Vorgang eines anderen Terminals abbrechbar');
$app->db->query('UPDATE visits SET completed_at=? WHERE id=?', [time(), $anna['id']]);
abgelehnt(fn() => $app->readerAction($anna, $zweite['id'], true), 'Abgeschlossener Besuch bedient das Terminal');

// Testmodus: Der Abbruch gilt sofort, und der ursprüngliche Arbeitsplatz sieht ihn beim nächsten Abruf.
$werte['sumup']['mode'] = 'mock';
$test = new App(new Config($werte));
[$dora] = besuchOeffnen($test, 'test-dora');
[$emil] = besuchOeffnen($test, 'test-emil');
$vierte = kassieren($test, $dora);
pruefe($test->readerAction($emil, $vierte['id'], true)['reader_payment'] === null, 'Testmodus: Abbruch gibt das Terminal nicht frei');
pruefe($test->poll($dora, $vierte['id'])['payment_status'] === 'cancelled', 'Testmodus: ursprünglicher Arbeitsplatz sieht den Abbruch nicht');

echo "OK: Terminalanzeige ohne Patientendaten, Abbruch nur nach Statusabgleich, verlorene Antworten, Wiederholung, veralteter Klick, Erfolg vor Abbruch, Terminal- und Besuchsgrenzen, Testmodus.\n";
