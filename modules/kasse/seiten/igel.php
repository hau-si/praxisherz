<?php
declare(strict_types=1);
// IGeL- und Leistungsliste der Kasse (eigener Reiter neben den Einstellungen): GOÄ-Positionen, Preise, „Unterschrift erforderlich“.
use PraxisherzKasse\Suite;
if (!in_array('catalog', Suite::settingsRights(), true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Für die Leistungsliste der Kasse fehlt das Recht „Leistungen und GOÄ-Positionen bearbeiten“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).\n");
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$version = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$base = ks_h(Suite::base() . '/');
ob_start();
?>
<header class="seitenkopf"><div><p class="eyebrow">Kasse</p><h1>IGeL und Leistungen</h1></div><?= \PraxisherzKasse\Kopf::knoepfe('igel', $base, true, Suite::settingsRights() !== []) ?></header>
<?= \PraxisherzKasse\Kopf::igelReiter('igel', $base) ?>
<p id="message" class="notice" role="status" hidden></p>
<p id="lade" class="muted" role="status">Wird geladen …</p>
<div id="settings" hidden>
<p id="warning" class="inline-error" hidden></p>
<div id="tab-panels"></div>
<section class="card settings-card" id="s-catalog"><div class="kartenkopf"><h2>Leistungen und GOÄ-Positionen <?= \PraxisherzKasse\Kopf::hilfe('Die an der Kasse auswählbaren Leistungen. Mit GOÄ-Ziffer, Faktor und Gebührenrahmen für den Beleg; der GOÄ-Rechner stellt den Faktor so ein, dass der gewünschte Endbetrag genau erreicht wird. Gelöschte Leistungen verschwinden aus der Auswahl, frühere Zahlungen behalten ihre Angaben.') ?></h2><button type="button" id="cat-neu" class="ib haupt" title="Leistung anlegen" aria-label="Leistung anlegen" hidden><?= \PraxisherzKasse\Kopf::symbol('plus') ?></button></div>
<div id="catalog-box"><p class="muted">Wird geladen …</p></div></section>
</div>
<?php
$inhalt = (string)ob_get_clean();
$kopf = '<link rel="stylesheet" href="' . $base . 'assets/style.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/rahmen.css?v=' . $version . '">'
    . '<script src="' . $base . 'assets/goae-calc.js?v=' . $version . '" defer></script><script src="' . $base . 'assets/settings.js?v=' . $version . '" defer></script>';
$k = Suite::modul();
echo $k->rahmen('Kasse – IGeL', $inhalt, ['roh' => true, 'kopf' => $kopf, 'body' => ' data-base="' . $base . '" data-seite="igel"']);
