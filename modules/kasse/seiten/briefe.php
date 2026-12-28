<?php
declare(strict_types=1);
// Briefe aus dem Drucker „vBriefversand“, die auf die Bestätigung warten: Liste mit Vorschau, „Verschicken“ für die ausgewählten, „Verwerfen“ je Brief.
use PraxisherzKasse\{Kopf, Money, Suite};
$k = Suite::modul();
if (!Suite::can('letter')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Für Briefe fehlt das Recht „Rechnungen per Post oder E-Mail versenden“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).\n");
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$version = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$base = ks_h(Suite::base() . '/');
$app = ks_app();
$briefe = $app->briefe()->liste();
$live = (string)$app->config->get('letterxpress', 'mode', 'test') === 'live';
$tag = static fn(string $d): string => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $d, $m) ? "$m[3].$m[2].$m[1]" : $d;
$frei = count(array_filter($briefe, static fn($b) => $b['grund'] === ''));
ob_start();
?>
<header class="seitenkopf"><div><p class="eyebrow">Kasse</p><h1>Briefe</h1></div><?= Kopf::knoepfe('briefe', $base, in_array('catalog', Suite::settingsRights(), true), Suite::settingsRights() !== []) ?></header>
<?php if (!$briefe) { ?>
<p class="leerstand">Kein Brief wartet. Rechnungen, die Sie in T2med auf „vBriefversand“ drucken, erscheinen hier.</p>
<?php } else { ?>
<div class="ks-briefe">
<section class="card"><h2>Warten auf Ihre Bestätigung <?= Kopf::hilfe('Diese Rechnungen wurden in T2med auf „vBriefversand“ gedruckt. Erst mit „Verschicken“ gehen sie an Letterxpress und in die Post. „Verwerfen“ heißt: Der Brief geht nicht hinaus, die Rechnung bleibt offen. Die Anschrift liest Letterxpress aus dem Adressfenster; hier steht, was dort zu lesen ist. Den Preis berechnet Letterxpress nach Seiten, Farbe und Versandart.') ?></h2>
<p class="muted">Druck: <?= ks_h($app->briefe()->druckart()) ?>.<?= $live ? '' : ' Testmodus: Es wird nichts gedruckt oder verschickt.' ?></p>
<?php if (count($briefe) > 1) { ?><label class="check"><input type="checkbox" id="bf-alle"<?= $frei === count($briefe) ? ' checked' : '' ?>> Alle auswählen</label><?php } ?>
<ul class="ks-briefe-liste">
<?php foreach ($briefe as $i => $b) { $pdf = $base . 'beleg.php?e=' . $b['id']; ?>
<li data-brief="<?= $b['id'] ?>" data-nummer="<?= ks_h($b['nummer']) ?>">
<input type="checkbox"<?= $b['grund'] === '' ? ' checked' : '' ?> aria-label="Rechnung <?= ks_h($b['nummer']) ?> auswählen">
<div class="ks-brief-text"><a href="<?= $pdf ?>" target="bf-vorschau" title="Vorschau zeigen"><strong><?= ks_h($b['patient']) ?></strong></a> <span class="muted">Rechnung <?= ks_h($b['nummer']) ?> vom <?= ks_h($tag($b['datum'])) ?>, <?= ks_h(Money::format($b['betrag'])) ?></span>
<span class="ks-brief-an"><?= $b['anschrift'] ? ks_h(implode(', ', $b['anschrift'])) : '<span class="tag warn">Anschrift nicht lesbar</span> Bitte die Vorschau prüfen.' ?></span>
<small class="muted"><?= $b['seiten'] > 0 ? $b['seiten'] . ($b['seiten'] === 1 ? ' Seite' : ' Seiten') . ', ' : '' ?>gedruckt am <?= ks_h(date('d.m.Y, H:i', $b['seit'])) ?> Uhr</small>
<?= $b['grund'] !== '' ? '<span class="tag warn">' . ks_h($b['grund']) . '</span>' : '' ?>
<span class="ks-brief-stand" role="status"><?= ks_h($b['fehler']) ?></span></div>
<span class="ks-brief-knoepfe"><a class="ib" href="<?= $pdf ?>" target="_blank" rel="noopener" title="In neuem Fenster ansehen" aria-label="In neuem Fenster ansehen"><?= Kopf::symbol('ansehen') ?></a><button type="button" class="ib rot" data-verwerfen title="Verwerfen" aria-label="Brief zur Rechnung <?= ks_h($b['nummer']) ?> verwerfen"><?= Kopf::symbol('loeschen') ?></button></span>
</li>
<?php } ?>
</ul>
<p class="row-buttons"><button type="button" class="primary mit-icon" id="bf-senden"><?= Kopf::symbol('senden') ?><span><?= $frei === 1 ? '1 Brief verschicken' : $frei . ' Briefe verschicken' ?></span></button></p>
</section>
<iframe class="ks-briefe-vorschau" name="bf-vorschau" title="Vorschau" src="<?= $base . 'beleg.php?e=' . $briefe[0]['id'] ?>"></iframe>
</div>
<?php } ?>
<?php
$inhalt = (string)ob_get_clean();
$kopf = '<meta name="praxisherz-csrf" content="' . ks_h($k->csrf()) . '"><link rel="stylesheet" href="' . $base . 'assets/style.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/rahmen.css?v=' . $version . '">'
    . '<script src="' . $base . 'assets/rueckfrage.js?v=' . $version . '" defer></script><script src="' . $base . 'assets/briefe.js?v=' . $version . '" defer></script>';
echo $k->rahmen('Briefe', $inhalt, ['roh' => true, 'kopf' => $kopf, 'body' => ' data-base="' . $base . '"']);
