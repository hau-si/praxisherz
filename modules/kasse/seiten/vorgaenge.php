<?php
declare(strict_types=1);
// Vorgänge: alle T2med-Rechnungen und IGeL-Zahlungen eines Tages, einer Woche, eines Monats oder Jahres als Liste mit Excel-Export und Abhaken.
use PraxisherzKasse\Suite;
$k = Suite::modul();
if (!Suite::can('kassieren') && !Suite::can('export') && !Suite::can('paid') && !Suite::can('periods') && !Suite::can('storno')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Für die Vorgänge fehlt ein Recht der Kasse (z. B. „Kassieren“). Bitte den Admin fragen (Praxis → Benutzer und Gruppen von Praxisherz).\n");
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$version = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$base = ks_h(Suite::base() . '/');
$csrf = ks_h($k->csrf());
ob_start();
?>
<header class="seitenkopf"><div><p class="eyebrow">Kasse</p><h1>Vorgänge</h1></div><?= \PraxisherzKasse\Kopf::knoepfe('vorgaenge', $base, in_array('catalog', Suite::settingsRights(), true), Suite::settingsRights() !== []) ?></header>
<section class="card vorgaenge">
<div class="ks-vg-bar">
<nav class="unter-reiter" id="vg-art" aria-label="Zeitraum"></nav>
<span class="ks-vg-nav"><button type="button" id="vg-prev" class="ib" title="Zurück" aria-label="Zurück"><?= \PraxisherzKasse\Kopf::symbol('zurueck') ?></button><input id="vg-date" type="date" aria-label="Tag im Zeitraum"><button type="button" id="vg-next" class="ib" title="Weiter" aria-label="Weiter"><?= \PraxisherzKasse\Kopf::symbol('weiter') ?></button><button type="button" id="vg-today" class="secondary">Heute</button></span>
</div>
<h2><span id="vg-label"></span> <?= \PraxisherzKasse\Kopf::hilfe('„In T2med“: „✓ Akte“ = die Zahlung steht in der T2med-Akte; „abgerechnet“ = Haken, den Sie setzen, sobald die bezahlte Rechnung in T2med als abgerechnet markiert ist. Drucken: Rechnungen der Kasse jederzeit, T2med-Rechnungen so lange, wie offene Rechnungen angeboten werden (Einstellung „Offene Rechnungen anbieten für (Tage)“, Vorgabe 14). Herz: Akte des Patienten in T2med öffnen (wenn die Kasse aus T2med aufgerufen wurde). Stornierte Rechnungen bleiben mit Stornonummer in der Liste und zählen nicht als bezahlt. Ein Klick auf eine Spaltenüberschrift sortiert die Liste (noch einmal klicken: umgekehrt).') ?></h2>
<div class="ks-vg-filter"><div class="start-tabs" id="vg-kind" role="tablist"></div><div class="start-tabs" id="vg-pay" role="tablist" aria-label="Zahlungsart"></div><div class="start-tabs" id="vg-status" role="tablist"></div><input id="vg-search" type="search" placeholder="Name oder Nummer suchen" autocomplete="off" aria-label="Suchen"></div>
<p id="vg-sum" class="muted"></p>
<div class="ks-vg-actions"><a id="vg-export" class="button primary mit-icon" href="#"><?= \PraxisherzKasse\Kopf::symbol('export') ?>Excel-Liste</a><button type="button" id="vg-done" class="secondary">T2med: Auswahl abhaken</button><button type="button" id="vg-undone" class="secondary">Haken entfernen</button></div>
<div class="ks-vg-scroll"><table class="fw-table" id="vg-table"><thead><tr><th><input type="checkbox" id="vg-all" aria-label="Alle T2med-Rechnungen auswählen"></th><th data-key="date">Datum</th><th data-key="art">Art</th><th data-key="number">Nummer</th><th data-key="patient">Patient</th><th data-key="method">Zahlung</th><th data-key="status">Status</th><th class="num" data-key="invoice_cents">Betrag</th><th data-key="done_date">In T2med</th><th><span class="sr-only">Drucken und Akte</span></th><th id="vg-th-buch" hidden>Buchhaltung</th><th id="vg-th-post" hidden>Post</th><th id="vg-th-storno" hidden>Storno</th></tr></thead><tbody id="vg-body"></tbody></table></div>
<p id="vg-empty" class="leerstand" hidden>Keine Vorgänge in diesem Zeitraum.</p>
</section>
<footer>Kasse v<?= $version ?></footer>
<?php
$inhalt = (string)ob_get_clean();
$kopf = '<meta name="praxisherz-csrf" content="' . $csrf . '"><link rel="stylesheet" href="' . $base . 'assets/style.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/rahmen.css?v=' . $version . '">'
    . '<script src="' . $base . 'assets/rueckfrage.js?v=' . $version . '" defer></script><script src="' . $base . 'assets/vorgaenge.js?v=' . $version . '" defer></script>';
echo $k->rahmen('Vorgänge', $inhalt, ['roh' => true, 'kopf' => $kopf, 'body' => ' data-base="' . $base . '"']);
