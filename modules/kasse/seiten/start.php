<?php
declare(strict_types=1);
// Startseite der Kasse im Rahmen von Praxisherz: oben der Patient (über die ganze Breite, wie in jedem Modul), links die offenen Rechnungen, rechts das Kassieren (eingebettete Kassenansicht).
use PraxisherzKasse\Suite;
$k = Suite::modul();
if (!Suite::can('kassieren')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Für die Kasse fehlt das Recht „Kartenzahlung und Barzahlung aus T2med“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).\n");
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$version = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$base = ks_h(Suite::base() . '/');
$csrf = ks_h($k->csrf());
$einstellungen = Suite::settingsRights() !== [];
$igel = in_array('catalog', Suite::settingsRights(), true);
ob_start();
?>
<header class="seitenkopf"><div><p class="eyebrow">Kasse</p><h1>Kassieren</h1></div><?= \PraxisherzKasse\Kopf::knoepfe('start', $base, $igel, $einstellungen, '<span id="day-stats" class="muted small"></span>') ?></header>
<div class="pk-platz" id="pk-platz"><div id="patient-karte" class="patient-karte" hidden><button type="button" id="pk-marke" class="pk-marke pk-akte" title="Patientenakte in T2med öffnen"><?= \PraxisherzKasse\Kopf::symbol('herz-voll', 'ico pk-herz') ?><?= \PraxisherzKasse\Kopf::symbol('rechnung', 'ico pk-person') ?><span id="pk-etikett">T2med</span><small id="pk-akte-text" class="pk-akte-text" hidden>Akte öffnen</small></button><div class="pk-text"><button type="button" id="pk-name-knopf" class="pk-name pk-akte" title="Patientenakte in T2med öffnen"><strong id="pk-name"></strong></button><span class="pk-zeile"><span id="pk-geb"></span><button type="button" id="pk-versand" class="pk-versand" hidden></button></span></div><div id="pk-tabs" class="pk-tabs" role="group" aria-label="Ansicht" hidden><button type="button" class="pk-tab" data-tab="rechnung" aria-pressed="true" title="T2m-Rechnung"><?= \PraxisherzKasse\Kopf::symbol('rechnung') ?><span>T2m-Rechnung</span></button><button type="button" class="pk-tab" data-tab="igel" aria-pressed="false" title="IGeL"><?= \PraxisherzKasse\Kopf::symbol('igel') ?><span>IGeL</span></button></div><div class="pk-knoepfe"><button id="pk-zum" class="primary pk-knopf" type="button"><?= \PraxisherzKasse\Kopf::symbol('weiter') ?><span>Zum Patienten</span></button><button id="pk-weg" class="pk-knopf pk-weg pk-symbol" type="button" title="Patient aus der Kasse entfernen" aria-label="Patient aus der Kasse entfernen"><?= \PraxisherzKasse\Kopf::symbol('loeschen') ?></button></div></div><div id="pk-versand-feld" class="pk-anhang pk-versand-feld" hidden></div><div id="pk-wahl" class="pk-wahl" hidden></div></div>
<div class="start-grid">
<aside class="start-left vg-spalte" aria-label="Vorgänge"><div class="vg-kopf"><h2>Vorgänge<?= \PraxisherzKasse\Kopf::hilfe('Rechnungen aus T2med erscheinen hier, sobald sie auf „vKasse“ gedruckt wurden. „Bezahlt“ zeigt die Vorgänge der letzten 7 Tage; dort lässt sich auch stornieren. „Zurückstellen“ blendet eine Rechnung aus „Offen“ aus, ohne sie zu drucken.') ?></h2><span class="vg-kopf-knoepfe"><button id="free-entry" class="ib haupt" type="button" title="Freie Eingabe (IGeL, GOÄ)" aria-label="Freie Eingabe (IGeL, GOÄ)"><?= \PraxisherzKasse\Kopf::symbol('plus') ?></button><button id="inv-refresh" class="ib" type="button" title="Liste aktualisieren" aria-label="Liste aktualisieren"><?= \PraxisherzKasse\Kopf::symbol('aktualisieren') ?></button></span></div><div class="vg-reiter" id="tabs" role="group" aria-label="Stand"></div><p class="vg-ablage" id="ablage"></p>
<input id="inv-search" class="inv-search" type="search" placeholder="Name oder Nummer suchen" autocomplete="off" aria-label="Rechnungen nach Namen suchen">
<div class="vg-chips" id="kinds" role="group" aria-label="Art"></div>
<div id="versand-leiste" class="versand-leiste" hidden></div>
<div id="inbox" class="inbox-list vg-liste"></div><p id="inbox-empty" class="leerstand" hidden>Keine Rechnungen in dieser Ansicht.</p>
</aside>
<section class="start-right" aria-label="Kassieren"><button type="button" id="ks-zurueck" class="ks-zurueck"><?= \PraxisherzKasse\Kopf::symbol('zurueck') ?>Rechnungen</button><iframe id="work" class="work-frame" title="Kassieren" src="about:blank"></iframe><div id="detail" class="start-detail card" hidden></div></section>
</div>
<?php
$inhalt = (string)ob_get_clean();
$kopf = '<meta name="praxisherz-csrf" content="' . $csrf . '"><link rel="stylesheet" href="' . $base . 'assets/style.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/rahmen.css?v=' . $version . '">'
    . '<script src="' . $base . 'assets/rueckfrage.js?v=' . $version . '" defer></script><script src="' . $base . 'assets/start.js?v=' . $version . '" defer></script>';
if (!method_exists($k, 'rahmen')) { header('Location: ' . Suite::base() . '/kassieren'); exit; }
echo $k->rahmen('Kasse', $inhalt, ['roh' => true, 'kopf' => $kopf, 'body' => ' data-base="' . $base . '" data-rueck="' . Suite::rueckSekunden() . '"']);
