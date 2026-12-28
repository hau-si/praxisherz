<?php
declare(strict_types=1);
// Zusatzwerte zur Blutabnahme (Unterseite von „IGeL“): Pakete, welcher Anlass welche zeigt, Texte für den Patienten, Vorschau. Inhalt baut labor.js, Beträge rechnet Laborpakete.
use PraxisherzKasse\{Kopf, Laboranlaesse, Laborpakete, Suite};
if (!in_array('catalog', Suite::settingsRights(), true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Für die Zusatzwerte fehlt das Recht „Leistungen und GOÄ-Positionen bearbeiten“. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).\n");
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$version = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$base = ks_h(Suite::base() . '/');
$ansichten = ['pakete' => ['Pakete', 'liste'], 'anlaesse' => ['Wer sieht was', 'team'], 'texte' => ['Texte', 'bearbeiten'], 'vorschau' => ['Vorschau', 'ansehen']];
$ansicht = is_string($_GET['ansicht'] ?? null) && isset($ansichten[$_GET['ansicht']]) ? $_GET['ansicht'] : 'pakete';
$labor = new Laborpakete(ks_app()->db);
$daten = $labor->uebersicht() + ['versicherungen' => Laborpakete::VERSICHERUNGEN, 'gebuehr' => Laborpakete::GEBUEHREN, 'name_max' => Laboranlaesse::NAME_MAX, 'kasse_max' => Laboranlaesse::KASSE_MAX, 'textfelder' => array_map(static fn(array $t): array => [$t[0], $t[2], $t[3]], Laborpakete::TEXTE)];
ob_start();
?>
<header class="seitenkopf"><div><p class="eyebrow">Kasse</p><h1>Zusatzwerte zur Blutabnahme</h1></div><?= Kopf::knoepfe('igel', $base, true, true) ?></header>
<?= Kopf::igelReiter('zusatzwerte', $base) ?>
<section class="card lp" data-lp-seite="<?= $ansicht ?>">
<div class="lp-kopf"><h2><?= ['pakete' => 'Pakete', 'anlaesse' => 'Wer sieht was', 'texte' => 'Texte für den Patienten', 'vorschau' => 'Vorschau'][$ansicht] ?> <?= Kopf::hilfe([
    'pakete' => 'Pakete, die ein Patient zur Blutabnahme dazunehmen kann. Auf die Rechnung der Praxis kommen nur Werte des Basislabors (GOÄ 3550 bis 3621, Höchstwert 3541.H). Für alle anderen Werte stellt das Labor die Rechnung; der Betrag ist dann ein Richtwert.',
    'anlaesse' => 'Der Patient sagt zuerst, wofür die Blutabnahme ist. Danach sieht er nur die Pakete dieses Anlasses, die übrigen erst mit „Weitere Pakete ansehen“. Für wen ein Paket gilt (Alter, Geschlecht), steht am Paket. Ohne Pakete gibt es bei diesem Anlass kein Angebot.',
    'texte' => 'Schreiben Sie nicht, dass eine Kasse etwas bezahlt, und versprechen Sie keine Wirkung. Ob ein Wert medizinisch notwendig ist, entscheidet der Arzt.',
    'vorschau' => 'So wählt ein Patient. Hier wird nichts gespeichert und nichts verschickt.'][$ansicht]) ?></h2>
<nav class="unter-reiter" aria-label="Zusatzwerte"><?php foreach ($ansichten as $id => [$name, $symbol]): ?><a href="<?= $base ?>zusatzwerte<?= $id === 'pakete' ? '' : '?ansicht=' . $id ?>"<?= $id === $ansicht ? ' aria-current="page"' : '' ?>><?= Kopf::symbol($symbol) . $name ?></a><?php endforeach ?></nav></div>
<p class="muted lp-noch">Patienten sehen das im Fragebogen „Blutabnahme“. Er ist ab Werk ausgeschaltet: im Modul Fragebogen einschalten, dann im Kalender die Terminart „Blutabnahme“ anlegen.</p>
<div id="lp"></div>
</section>
<?php if ($ansicht === 'pakete'): ?><section class="card" id="gebuehren"><h2>Beratung und Blutabnahme <?= Kopf::hilfe('Kommt einmal zu den gewählten Paketen dazu. Leeres Feld: nicht berechnen. Ohne Begründung gehen höchstens Faktor 2,3 (Beratung) und 1,8 (Blutabnahme). Die Beratung nach Nr. 1 ist neben Laborwerten im Behandlungsfall nur einmal möglich.') ?></h2><div id="lp-gebuehren"></div></section><?php endif ?>
<script type="application/json" id="lp-daten"><?= json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?></script>
<?php
$inhalt = (string)ob_get_clean();
$kopf = '<meta name="praxisherz-csrf" content="' . ks_h(Suite::modul()->csrf()) . '"><link rel="stylesheet" href="' . $base . 'assets/style.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/rahmen.css?v=' . $version . '"><link rel="stylesheet" href="' . $base . 'assets/labor.css?v=' . $version . '">'
    . '<script src="' . $base . 'assets/rueckfrage.js?v=' . $version . '" defer></script><script src="' . $base . 'assets/labor.js?v=' . $version . '" defer></script>';
echo Suite::modul()->rahmen('Kasse – Zusatzwerte zur Blutabnahme', $inhalt, ['roh' => true, 'kopf' => $kopf, 'body' => ' data-base="' . $base . '"']);
