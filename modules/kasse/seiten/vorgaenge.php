<?php
declare(strict_types=1);
// Vorgänge: alle T2med-Rechnungen und IGeL-Zahlungen eines Tages, einer Woche, eines Monats oder Jahres als Liste mit Excel-Export und Abhaken.
use PraxisherzKasse\Suite;
$k = Suite::modul();
if (!Suite::can('kassieren') && !Suite::can('export') && !Suite::can('paid') && !Suite::can('periods') && !Suite::can('storno')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Für die Vorgänge fehlt ein Recht der Kasse (z. B. „Kassieren“). Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).\n");
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$version = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$base = ks_h(Suite::base() . '/');
$csrf = ks_h($k->csrf());
// „Noch in T2med buchen“ (Einstellungen → In die Akte): nur, wer abhaken darf; die Zahl steht nur hier, nicht am Menü.
$liste = new \PraxisherzKasse\Vorgaenge(ks_app()->db, ks_app()->config);
$darfBuchen = Suite::can('paid') && $liste->buchenAn();
$buchen = $darfBuchen && ($_GET['ansicht'] ?? '') === 'buchen';
ob_start();
?>
<header class="seitenkopf"><div><p class="eyebrow">Kasse</p><h1>Vorgänge</h1></div><?= \PraxisherzKasse\Kopf::knoepfe('vorgaenge', $base, in_array('catalog', Suite::settingsRights(), true), Suite::settingsRights() !== []) ?></header>
<?php if ($darfBuchen) { ?>
<nav class="unter-reiter" aria-label="Ansicht"><a href="<?= $base ?>vorgaenge"<?= $buchen ? '' : ' aria-current="page"' ?>>Alle Vorgänge</a><a href="<?= $base ?>vorgaenge?ansicht=buchen"<?= $buchen ? ' aria-current="page"' : '' ?>>Noch in T2med buchen <span class="n" id="vg-buchen-zahl"><?= $liste->buchenZahl() ?></span></a></nav>
<?php } ?>
<section class="card vorgaenge" data-ansicht="<?= $buchen ? 'buchen' : 'alle' ?>">
<div class="ks-vg-bar">
<p class="zeitwahl" id="vg-art" role="group" aria-label="Zeitraum"></p>
<span class="ks-vg-nav"><button type="button" id="vg-prev" class="ib" title="Zurück" aria-label="Zurück"><?= \PraxisherzKasse\Kopf::symbol('zurueck') ?></button><input id="vg-date" type="date" aria-label="Tag im Zeitraum"><button type="button" id="vg-next" class="ib" title="Weiter" aria-label="Weiter"><?= \PraxisherzKasse\Kopf::symbol('weiter') ?></button><button type="button" id="vg-today" class="secondary">Heute</button></span>
</div>
<h2><span id="vg-label"></span> <?= \PraxisherzKasse\Kopf::hilfe('„In T2med“: „✓ Akte“ = die Zahlung steht in der T2med-Akte; „gebucht“ = Haken, den Sie setzen, sobald die Zahlung in T2med an der Rechnung gebucht ist (Haken rechts in der Zeile, wirkt sofort). Drucken: Rechnungen der Kasse jederzeit, T2med-Rechnungen so lange, wie offene Rechnungen angeboten werden (Einstellung „Offene Rechnungen anbieten für (Tage)“, Vorgabe 14). Herz: Akte des Patienten in T2med öffnen (wenn die Kasse aus T2med aufgerufen wurde). Stornierte Rechnungen bleiben mit Stornonummer in der Liste und zählen nicht als bezahlt. Ein Klick auf eine Spaltenüberschrift sortiert die Liste (noch einmal klicken: umgekehrt).') ?></h2>
<div class="ks-vg-filter"><div class="vg-chips" id="vg-kind" role="group" aria-label="Art"></div><div class="vg-chips" id="vg-pay" role="group" aria-label="Zahlungsart"></div><div class="vg-chips" id="vg-status" role="group" aria-label="Status"></div><input id="vg-search" type="search" placeholder="Name oder Nummer suchen" autocomplete="off" aria-label="Suchen"></div>
<p id="vg-sum" class="muted"></p>
<div class="ks-vg-actions"><a id="vg-export" class="button secondary mit-icon" href="#" download><?= \PraxisherzKasse\Kopf::symbol('export') ?>Excel-Liste</a><button type="button" id="vg-done" class="secondary" hidden title="Angehakte Rechnungen sind in T2med gebucht"></button><button type="button" id="vg-undone" class="secondary" hidden title="Angehakte Rechnungen sind doch nicht in T2med gebucht"></button><button type="button" id="vg-druck" class="secondary mit-icon" hidden title="Liste mit Kästchen zum Abhaken auf Papier"><?= \PraxisherzKasse\Kopf::symbol('drucken') ?>Drucken</button><button type="button" id="vg-alle" class="secondary mit-icon" hidden><?= \PraxisherzKasse\Kopf::symbol('haken') ?><span></span></button></div>
<div class="ks-vg-scroll"><table class="fw-table" id="vg-table"><thead><tr><th><input type="checkbox" id="vg-all" aria-label="Alle T2med-Rechnungen auswählen"></th><th><span data-key="date">Datum</span></th><th><span data-key="number">Nummer</span> · <span data-key="art">Art</span></th><th><span data-key="patient">Patient</span></th><th><span data-key="method">Zahlung</span> · <span data-key="status">Status</span></th><th class="num"><span data-key="invoice_cents">Betrag</span></th><th><span data-key="done_date">In T2med</span></th><th id="vg-th-buch" hidden>Buchhaltung</th><th><span class="sr-only">Drucken, Akte, Post und Storno</span></th></tr></thead><tbody id="vg-body"></tbody></table></div>
<p id="vg-empty" class="leerstand" hidden><?= $buchen ? 'Alles gebucht: Zu jeder bezahlten T2med-Rechnung ist der Haken gesetzt.' : 'Keine Vorgänge in diesem Zeitraum.' ?></p>
<p id="vg-weiter" class="ks-vg-weiter" hidden><button type="button" class="secondary"></button></p>
</section>
<?php
$inhalt = (string)ob_get_clean();
$kopf = '<meta name="praxisherz-csrf" content="' . $csrf . '"><link rel="stylesheet" href="' . $base . 'assets/style.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/rahmen.css?v=' . $version . '">'
    . '<script src="' . $base . 'assets/rueckfrage.js?v=' . $version . '" defer></script><script src="' . $base . 'assets/vorgaenge.js?v=' . $version . '" defer></script>';
echo $k->rahmen('Vorgänge', $inhalt, ['roh' => true, 'kopf' => $kopf, 'body' => ' data-base="' . $base . '" data-rueck="' . Suite::rueckSekunden() . '"']);
