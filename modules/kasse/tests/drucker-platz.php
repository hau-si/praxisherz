<?php
declare(strict_types=1);
// Zwei Anmeldeplätze mit je einem Bon- und Praxisdrucker: Ein Klick druckt an dem PC, an dem geklickt wird; was von selbst kommt (Quittung nach
// der Kartenzahlung, Rechnung nach dem Abschluss), druckt an dem PC, an dem die Zahlung begann – auch wenn ein anderer PC oder der Zeitdienst sie
// abschließt. Entfernter Drucker: Meldung, nie still woanders. Nur erfundene Daten, kein Netz.
putenv('PRAXISHERZ_SUITE_HILFE=' . dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php');
require __DIR__ . '/kassen-hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzKasse\{App, Config, Module, OfficePrinter, ReceiptPrinter, Suite};

const PC_A = 'a1a1a1a1a1a1a1a1';
const PC_B = 'b2b2b2b2b2b2b2b2';

final class Lp {
    /** @var list<array{0:string,1:string}> Warteschlange, Daten */
    public static array $auftraege = [];
    /** @var list<string> */
    public static array $da = ['A4-1', 'A4-2', 'Bon-1', 'Bon-2'];
    public static function run(array $args, string $daten): array {
        $q = $args[array_search('-d', $args, true) + 1];
        if (!in_array($q, self::$da, true)) return ['code' => 1, 'output' => '', 'stderr' => 'lp: The printer or class does not exist.'];
        self::$auftraege[] = [$q, $daten];
        return ['code' => 0, 'output' => 'request id is ' . $q . '-' . count(self::$auftraege) . ' (1 file(s))', 'stderr' => ''];
    }
    public static function letzter(): string { return end(self::$auftraege)[0] ?? ''; }
}
final class Bon extends ReceiptPrinter { protected function cups(array $args, string $data): array { return Lp::run($args, $data); } }
final class Buero extends OfficePrinter { protected function run(array $args, string $data): array { return Lp::run($args, $data); } }

$ordner = testordner('platz'); mkdir($ordner);
$basis = testordner('platz-basis'); mkdir("$basis/spool", 0777, true); mkdir("$basis/daten");
file_put_contents("$basis/kasse.json", json_encode(['arbeitsplatz' => ['ordner' => "$basis/spool"]]));
$stand = static fn(array $b = ['bon' => 'Bon-2', 'buero' => 'A4-2']) => file_put_contents("$basis/spool/drucker.json", json_encode(['format' => 1, 'mehrere' => ['buero', 'bon'],
    'alle' => ['buero' => 'A4-1', 'bon' => 'Bon-1', 'etikett' => '', 'bonbreite' => 80], 'drucker' => ['Bon-1' => ['bonbreite' => 80], 'Bon-2' => ['bonbreite' => 58]], 'pcs' => [PC_B => ['name' => 'Anmeldung 2'] + $b]]));
$stand();
/** Anfrage von einem PC ('' = Handy ohne PC) bzw. null = Hintergrunddienst nachstellen. */
$an = static function (?string $pc) use ($basis): void {
    unset($_SERVER['PRAXISHERZ_DRUCKER'], $_SERVER['PRAXISHERZ_ARBEITSPLATZ']);
    if ($pc !== null) {
        $alle = ['buero' => 'A4-1', 'bon' => 'Bon-1', 'etikett' => '', 'bonbreite' => 80];
        $kopf = $pc === PC_B ? ['buero' => 'A4-2', 'bon' => 'Bon-2', 'etikett' => '', 'bonbreite' => 58, 'alle' => $alle] : $alle;
        $_SERVER['PRAXISHERZ_DRUCKER'] = rawurlencode((string)json_encode($kopf + ['mehrere' => ['buero', 'bon']]));
        if ($pc !== '') $_SERVER['PRAXISHERZ_ARBEITSPLATZ'] = rawurlencode((string)json_encode(['id' => $pc, 'name' => $pc]));
    }
    Suite::use(new PraxisherzModul('kasse', $_SERVER + ['X' => '1'], $basis), "$basis/daten");
};
$netz = new NetzNachbau();
$app = static function () use ($ordner, $netz): App {
    $r = Suite::druckerRollen();
    $modell = Suite::bonBreite() === 80 ? 'tm-m30iii' : 'tm-m10';
    $c = new Config(testwerte($ordner, ['sumup' => sumupLive(), 'practice' => ['name' => 'Praxis Beispiel', 'street' => 'Musterstraße 1', 'city' => '12345 Musterstadt'],
        'invoice_inbox' => ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14],
        'printing' => ['enabled' => true, 'model' => $modell, 'transport' => 'cups', 'cups_server' => '', 'queue' => $r['bon'], 'cut' => true, 'card_receipt_auto' => true, 'cash_receipt_auto' => true],
        'office_printing' => ['enabled' => true, 'cups_server' => '', 'queue' => $r['buero'], 'media' => 'A4', 'duplex' => false]]));
    $a = new App($c, $netz, null, new Bon($c), null, new Buero($c));
    $a->db->migrate();
    return $a;
};
$karte = static fn(App $a, array $b): array => $a->start($b, ['request_id' => App::id(), 'services' => [], 'manual_amount' => '23,40', 'method' => 'card']);
$fertig = static function () use ($netz): void { $netz->amTerminal(array_key_last($netz->kassen), 'successful'); };

// ---- basis.json: immer die Drucker für alle, egal welcher PC zuletzt gefragt hat ----
$an(PC_B); Suite::syncBasis();
$d = json_decode((string)file_get_contents("$basis/daten/basis.json"), true);
pruefe($d['drucker']['bon'] === 'Bon-1' && $d['bonbreite'] === 80, 'basis.json hält den Drucker von Anmeldung 2 fest: ' . json_encode($d));
pruefe(Suite::druckerRollen() === ['buero' => 'A4-2', 'bon' => 'Bon-2'] && Suite::bonBreite() === 58, 'Anfrage von Anmeldung 2 kennt ihre Drucker nicht');
$an(null);
pruefe(Suite::druckerRollen() === ['buero' => 'A4-1', 'bon' => 'Bon-1'] && Suite::bonBreite() === 80, 'Hintergrund: Drucker für alle');

// ---- Klick druckt am PC des Klicks, mit dessen Papierbreite; Titel nennen den Drucker ----
$an(PC_B); $app2 = $app();
[$bar] = besuchOeffnen($app2, 'bar-b');
$z = $app2->start($bar, ['request_id' => App::id(), 'services' => [], 'manual_amount' => '10,00', 'method' => 'cash']);
pruefe($z['payment_status'] === 'successful', 'Barzahlung');
$app2->receiptPrint($bar, ['payment_id' => $z['id'], 'request_id' => App::id()]);
pruefe(Lp::letzter() === 'Bon-2', 'Beleg am falschen Drucker: ' . Lp::letzter());
$breite = static function (): int { $b = end(Lp::$auftraege)[1]; return (int)unpack('v', substr($b, strpos($b, "\x30\x70\x30\x01\x01\x31") + 6, 2))[1]; };
pruefe($breite() <= 420, 'Beleg für 80 mm auf 58-mm-Papier: ' . $breite());
$druck = $app2->printSettings();
pruefe($druck['receipt_label'] === 'Bondrucker „Bon-2“' && $druck['office_label'] === 'Praxisdrucker „A4-2“' && $druck['receipt_am'] === ' auf „Bon-2“' && $druck['office_am'] === ' auf „A4-2“', 'Bezeichnung: ' . json_encode($druck, JSON_UNESCAPED_UNICODE));

// ---- Kartenzahlung: Anmeldung 2 startet, ein anderer PC, der Zeitdienst bzw. sie selbst schließt ab ----
foreach ([[PC_B, PC_A, 'Bon-2', 420], [PC_A, PC_B, 'Bon-1', 576], [PC_B, null, 'Bon-2', 420], ['', PC_B, 'Bon-1', 576]] as $i => [$von, $bis, $soll, $punkte]) {
    $an($von); $x = $app();
    [$besuch] = besuchOeffnen($x, 'karte-' . $i);
    $z = $karte($x, $besuch);
    pruefe(zahlungZeile($x, $z['id'])['druck_platz'] === $von, 'PC der Zahlung nicht gemerkt');
    $fertig();
    $vorher = count(Lp::$auftraege);
    $an($bis); $x = $app();
    if ($bis === null) { $x->db->query('UPDATE payments SET created_at = created_at - 600, checked_at = 0 WHERE id=?', [$z['id']]); $x->zahlungenAbgleichen(); }
    else pruefe($x->poll($besuch, $z['id'])['beleg_am'] === 'Bondrucker „' . $soll . '“', "Anzeige $i nennt nicht den Drucker, an dem der Beleg liegt");
    pruefe(count(Lp::$auftraege) === $vorher + 1 && Lp::letzter() === $soll && $breite() === $punkte, "Quittung $i: " . Lp::letzter() . ' ' . $breite() . ', Aufträge ' . (count(Lp::$auftraege) - $vorher));
}

// ---- Rechnung nach dem Abschluss: am Praxisdrucker des PCs, an dem die Zahlung begann; „nochmals drucken“ am PC des Klicks ----
$an(PC_B); $x = $app();
[$besuch] = besuchOeffnen($x, 'rechnung');
$x->storeInvoice(['number' => 'RE2026-0042', 'invoice_date' => '2026-03-15', 'amount_cents' => 4250, 'patient_name' => $besuch['patient_name'], 'patient_birthdate' => $besuch['patient_birthdate']], "%PDF-1.6\nOriginal\n");
$rid = (string)$x->db->one('SELECT id FROM invoice_inbox')['id'];
$z = $x->startInvoice($besuch, ['request_id' => App::id(), 'invoice_id' => $rid, 'method' => 'cash']);
$an(PC_A); $x = $app();
$abschluss = new ReflectionMethod($x, 'finish');
$abschluss->invoke($x, zahlungZeile($x, $z['id']), 'Observation/test');
pruefe(Lp::letzter() === 'A4-2' && str_contains(zahlungZeile($x, $z['id'])['print_info'], '„A4-2“'), 'Rechnung nach dem Abschluss: ' . Lp::letzter());
$x->invoicePrint($besuch, ['payment_id' => $z['id'], 'again' => true]);
pruefe(Lp::letzter() === 'A4-1', '„Nochmals drucken“ geht nicht an den PC des Klicks');

// ---- Entfernter Drucker: verständliche Meldung, kein Druck woanders ----
Lp::$da = ['A4-1', 'Bon-1'];
$an(PC_B); $x = $app();
$vorher = count(Lp::$auftraege);
$aus = $x->receiptPrint($besuch, ['payment_id' => $z['id'], 'request_id' => App::id()]);
pruefe($aus['status'] === 'unknown' && str_contains($aus['message'], 'Den Drucker „Bon-2“ gibt es in Praxisherz nicht mehr') && count(Lp::$auftraege) === $vorher, 'entfernter Drucker: ' . $aus['message']);
Lp::$da = ['A4-1', 'A4-2', 'Bon-1', 'Bon-2'];

// ---- Überblick: auch ein Drucker nur an einem PC zählt ----
$stand();
unset($_SERVER['PRAXISHERZ_DRUCKER']);
Suite::use(new PraxisherzModul('kasse', ['X' => '1'], $basis), "$basis/leer");
pruefe(Suite::druckerRollen()['bon'] === '' && Suite::druckerDa('bon') && Suite::druckerDa('buero'), 'Drucker an einem PC zählt nicht');
Suite::use(null);
echo "Drucker je PC in der Kasse: in Ordnung\n";
