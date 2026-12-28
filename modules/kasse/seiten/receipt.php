<?php
declare(strict_types=1);
// Zahlungsbeleg eines Besuchs als PDF (GET ?v=<Besuch>&p=<Zahlung>, mit &download=1 als Datei). Gelingt das nicht, erscheint
// eine kleine Fehlerseite mit „Erneut versuchen“ (receipt.js).
use PraxisherzKasse\{App, Problem, Suite};

$sperren = ["default-src 'none'", "script-src 'self'", "style-src 'self'", "frame-ancestors 'none'", "base-uri 'none'", "form-action 'self'"];
foreach (['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
    'Content-Security-Policy' => implode('; ', $sperren)] as $name => $wert) header("$name: $wert");

/** Liefert [PDF, Zahlungs-ID] oder wirft ein Problem mit Meldung für die Fehlerseite. */
$belegHolen = static function (): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new Problem('GET erforderlich.', 405);
    if (!Suite::can('kassieren')) throw new Problem('Für die Kasse fehlt das Recht „Kartenzahlung und Barzahlung aus T2med“.', 403);
    $app = ks_app();
    $besuch = $app->visit($app->browser($_COOKIE['ks_browser'] ?? null), App::string($_GET, 'v', 32));
    $zahlung = App::string($_GET, 'p', 32);
    return [$app->receipt($besuch, $zahlung), $zahlung];
};

try {
    [$pdf, $zahlung] = $belegHolen();
    $art = ($_GET['download'] ?? null) === '1' ? 'attachment' : 'inline';
    $datei = 'Zahlungsbeleg-' . preg_replace('/[^0-9a-f]+/', '', $zahlung) . '.pdf';
    foreach (['Content-Type' => 'application/pdf', 'Content-Disposition' => "$art; filename=\"$datei\"", 'Content-Length' => (string)strlen($pdf)] as $name => $wert) {
        header("$name: $wert");
    }
    echo $pdf;
    return;
} catch (Problem $p) {
    $status = $p->http;
    $meldung = $p->getMessage();
} catch (\Throwable $t) {
    error_log('praxisherz-kasse receipt: ' . get_class($t));
    $status = 500;
    $meldung = 'Der Beleg konnte nicht geladen werden. Bitte erneut versuchen.';
}
http_response_code($status);
header('Content-Type: text/html; charset=UTF-8');
$assets = ks_h(Suite::base() . '/assets/');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Zahlungsbeleg · Kasse</title>
<link rel="stylesheet" href="<?= $assets ?>receipt.css">
<script src="<?= $assets ?>receipt.js" defer></script>
</head>
<body>
<main class="receipt-page">
  <div class="receipt-toolbar">
    <button type="button" id="receipt-retry">Erneut versuchen</button>
    <button type="button" id="receipt-close">Fenster schließen</button>
  </div>
  <section class="receipt-error" role="alert">
    <h1>Beleg nicht verfügbar</h1>
    <p><?= ks_h($meldung) ?></p>
  </section>
</main>
</body>
</html>
