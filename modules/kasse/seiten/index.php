<?php
declare(strict_types=1);
// Kassenansicht (/kasse/kassieren). Aufgerufen aus T2med über den Starter (#launch=…), aus der Startseite eingebettet
// (?neu=1 freie Eingabe, ?rechnung=<id> Rechnung aus dem Eingang, ?eingebettet=1) oder im Testmodus mit dem Testpatienten.
// Die Seite liefert nur das Gerüst; Inhalte füllt assets/app.js über api.php.
use KienzleKasse\{Kopf, Suite};

$sym = static fn(string $name, string $klasse = 'ico'): string => Kopf::symbol($name, $klasse);

if (!Suite::can('kassieren')) {
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    $weiter = Suite::settingsRights()
        ? sprintf('<p><a href="%s">Zu den freigegebenen Bereichen der Kasse</a></p>', ks_h(ks_url('settings.php'))) : '';
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Kasse</title>',
        '<link rel="stylesheet" href="', ks_h(ks_url('assets/style.css')), '">',
        '<main><section class="card"><h1>Kasse</h1>',
        '<p>Für die Kasse fehlt das Recht „Kartenzahlung und Barzahlung aus T2med“. ',
        'Bitte den Admin fragen (Praxis → Benutzer und Gruppen von Praxisherz).</p>', $weiter,
        '<p><a href="/">Zu Praxisherz</a></p></section></main></html>';
    return;
}

try {
    $einstellung = ks_app()->config;
    $testbetrieb = $einstellung->get('sumup', 'mode') === 'mock' && $einstellung->get('fhir', 'mode') === 'mock';
} catch (\Throwable) {
    $testbetrieb = false;
}
foreach ([
    'Cache-Control' => 'no-store',
    'Referrer-Policy' => 'no-referrer',
    'X-Content-Type-Options' => 'nosniff',
    'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'self'",
] as $name => $wert) header("$name: $wert");

$k = Suite::modul();
$stand = ks_h(trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')));
$marke = ks_h($k->csrf());
$base = ks_h(Suite::base() . '/');
$assets = $base . 'assets/';
// Modul „Signatur“ (Unterschrift am Pad), wenn installiert und für diesen Benutzer sichtbar: dann gibt es „Zur Unterschrift“.
$signatur = '';
foreach ($k->menue()['ids'] as $pfad => $modulId) {
    if ($modulId === 'signatur') $signatur = $pfad;
}
// Eingebettet in die Startseite: kompakte Arbeitsfläche ohne Kopf (Klassen am body für embed.css).
$modus = match (true) {
    isset($_GET['rechnung']) => 'embed rechnung',
    isset($_GET['neu']) => 'embed frei',
    isset($_GET['eingebettet']) => 'embed',
    default => '',
};
// Nicht eingebettet (Aufruf aus T2med, Kassenansicht direkt): im Rahmen von Praxisherz mit Seitenleiste.
$rahmen = $modus === '' && method_exists($k, 'rahmen');
$skripte = '';
foreach (['rueckfrage', 'tipfit', 'goae-calc', 'app'] as $skript) {
    $skripte .= '<script src="' . $assets . $skript . '.js?v=' . $stand . '" defer></script>';
}
$bodyDaten = ' data-base="' . $base . '" data-signatur="' . ks_h($signatur) . '"';

/** Versteckter Knopf der Zahlungskarte (app.js blendet je nach Zustand ein). */
$knopf = static fn(string $id, string $klasse, string $text): string => "<button id=\"$id\" class=\"$klasse\" hidden>$text</button>";
/** Statuszeile unter einem Knopf (role=status, zunächst versteckt). */
$status = static fn(string $id): string => "<p id=\"$id\" class=\"muted\" role=\"status\" hidden></p>";
$zahlarten = [['card', 'karte', 'Karte', ''], ['cash', 'bar', 'Bar', ''], ['transfer', 'ueberweisung', 'Überweisung', 'pay-transfer-label']];
$rahmenarten = [
    'standard' => 'Ärztlich · Schwelle 2,3 / max. 3,5',
    'technical' => 'Technisch (A, E, O) · Schwelle 1,8 / max. 2,5',
    'lab' => 'Labor (M / Nr. 437) · Schwelle 1,15 / max. 1,3',
];

if ($rahmen) {
    ob_start();
} else { ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="kienzle-csrf" content="<?= $marke ?>">
<title>Kasse · Praxisherz</title>
<link rel="stylesheet" href="<?= $assets ?>style.css?v=<?= $stand ?>">
<link rel="stylesheet" href="<?= $assets ?>embed.css?v=<?= $stand ?>">
<?= $skripte ?>
</head>
<body class="<?= $modus ?>"<?= $bodyDaten ?>><main>
<?php }

if ($rahmen) { ?>
<header class="seitenkopf">
  <div><p class="eyebrow">Kasse</p></div>
  <span class="start-tools"><span id="mode" class="badge" hidden>TESTMODUS</span><a class="button secondary" href="<?= $base ?>">← Zur Kasse</a></span>
</header>
<?php } else { ?>
<header class="top">
  <a class="brand" href="/">
    <span class="mark" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 64 64" aria-hidden="true"><path d="M32 57C10 41 5 29 5 20 5 12 11 6 19 6c5 0 10 3 13 8 3-5 8-8 13-8 8 0 14 6 14 14 0 9-5 21-27 37z" fill="#fff"/><path d="M13 31h11l4-8 7 16 4-8h12" fill="none" stroke="#12695d" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
    <div><strong>Kasse</strong><span>Praxisherz · T2med</span></div>
  </a>
  <span id="mode" class="badge" hidden>TESTMODUS</span>
</header>
<?php } ?>

<section id="welcome" class="card">
  <h1>Kartenzahlung</h1>
  <p>Bitte diese Seite aus der Patientenakte in T2med öffnen.</p>
  <form id="manual-form" class="manual-form" autocomplete="off">
    <h2>Manuelle Kartenzahlung</h2>
    <p class="muted small">Ohne Patientenakte: Betreff und Betrag werden an SumUp übergeben und die Zahlung startet am Kartenterminal. Keine Patientendaten eintragen.</p>
    <label for="manual-label">Betreff</label>
    <input id="manual-label" required maxlength="80" placeholder="z. B. Selbstzahler-Leistung">
    <label for="manual-amount">Betrag in Euro</label>
    <input id="manual-amount" required maxlength="12" inputmode="decimal" placeholder="z. B. 25,00">
    <button type="submit" class="primary wide">Kartenzahlung starten</button>
  </form>
  <a class="button secondary wide settings-link" href="<?= $base ?>settings.php"><?= $sym('einstellungen') ?> Einstellungen der Kasse</a>
  <button id="demo" class="secondary"<?= $testbetrieb ? '' : ' hidden' ?>>Testpatient öffnen (Testmodus)</button>
</section>

<div hidden id="workspace">
<section class="patient">
  <span class="eyebrow">AKTUELLER PATIENT</span>
  <div class="patient-head">
    <h1 id="patient-name"></h1>
    <span id="patient-link" class="tag t2med" title="Mit der T2med-Akte verbunden: Zahlungen werden dort dokumentiert" hidden><?= $sym('herz-voll') ?>T2med</span>
  </div>
  <p id="patient-birth"></p>
  <div class="work-tabs" role="group" aria-label="Ansicht">
    <button type="button" class="work-tab" data-tab="rechnung" aria-pressed="true"><svg class="tab-ico heart" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 12.572l-7.5 7.428l-7.5 -7.428a5 5 0 1 1 7.5 -6.566a5 5 0 1 1 7.5 6.572"/></svg><span>T2med-Rechnung</span></button>
    <button type="button" class="work-tab" data-tab="igel" aria-pressed="false"><svg class="tab-ico" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16l1-4l2 1l1-4l2.5 1.5L12 7l2 3l2.5-1.5L17 12l2.5 .5L19 16"/><path d="M4 16c0 1.5 1 2 2 2h12c1.5 0 2.500-.8 3-2l2 1l-2 1"/><path d="M8 18v2M15 18v2"/><path d="M18.500 14.500h.01"/></svg><span>IGeL-Leistungen</span></button>
  </div>
  <div id="free-patient" class="free-patient" hidden>
    <label for="free-name">Name für Beleg / Rechnung <span class="muted">optional</span></label>
    <input id="free-name" maxlength="80" autocomplete="off" placeholder="z. B. Erika Mustermann">
    <label for="free-birth">Geburtsdatum <span class="muted">optional</span></label>
    <input id="free-birth" type="date">
  </div>
</section>

<section id="selection" class="card">
  <div id="print-box" class="print-box" hidden>
    <div class="print-row">
      <label class="check"><input id="auto-print" type="checkbox"> Rechnung nach der Zahlung drucken</label>
      <button id="print-settings-toggle" type="button" class="text-button" aria-expanded="false">Druckeinstellungen</button>
    </div>
    <p id="print-targets" class="muted small"></p>
    <div id="print-settings" class="print-settings" hidden>
      <label class="check"><input id="print-default" type="checkbox"> Häkchen standardmäßig setzen (gilt für alle Arbeitsplätze)</label>
      <fieldset id="print-target-set">
        <legend>In der App erzeugte Rechnungen drucken auf</legend>
<?php foreach (['office', 'receipt'] as $ziel) { ?>
        <label class="check"><input id="target-<?= $ziel ?>" type="radio" name="print-target" value="<?= $ziel ?>"> <span id="target-<?= $ziel ?>-label"></span></label>
<?php } ?>
      </fieldset>
      <p class="muted small">T2med-Rechnungen werden immer auf dem Praxisdrucker gedruckt.</p>
      <button id="print-settings-save" type="button" class="secondary">Speichern</button>
    </div>
  </div>
  <div id="invoices-section" class="invoices" hidden>
    <h2>Offene T2med-Rechnung</h2>
    <div id="invoices"></div>
    <p class="muted">Rechnungsnummer und Betrag stammen aus der in T2med auf „vKasse“ gedruckten Rechnung. Nur Betrag und Rechnungsnummer gehen an SumUp.</p>
  </div>
  <div class="col-left">
    <div class="section-heading">
      <h2>Leistungen</h2>
      <a id="catalog-gear" class="gear" href="<?= $base ?>igel" target="_top" title="Leistungsliste bearbeiten" aria-label="Leistungsliste bearbeiten"><?= $sym('einstellungen') ?></a>
      <button id="manage-toggle" type="button" class="text-button" aria-expanded="false">Leistungen verwalten</button>
    </div>
    <input id="service-search" class="service-search" type="search" autocomplete="off" placeholder="Suchen: Ziffer oder Name" aria-label="Leistungen suchen">
    <p id="practice-hint" class="muted" hidden>Für eigene Leistungsbelege und GOÄ-Rechnungen bitte Praxisname und Anschrift in Praxisherz unter Einrichtung → Praxisdaten eintragen.</p>
    <div id="groups-section" hidden>
      <h3>Kombinationen</h3>
      <div id="groups"></div>
      <p class="muted">Gemeinsame Einzelleistungen werden nur einmal berechnet.</p>
      <h3>Einzelleistungen</h3>
    </div>
    <div id="services"></div>
    <p id="empty" class="muted" hidden>Noch keine Leistungen angelegt. Über „Leistungen verwalten“ können Sie beginnen.</p>
  </div>
  <div class="col-right">
    <div id="basket" class="basket" hidden>
      <h3>Ausgewählte Positionen</h3>
      <div id="basket-lines"></div>
    </div>
    <label class="date-label" for="service-date">Leistungsdatum</label>
    <input id="service-date" type="date" required>
    <div class="manual">
      <label for="manual">Sonstiger Betrag <span class="muted">optional</span></label>
      <div class="amount-input"><input id="manual" type="text" maxlength="12" inputmode="decimal" autocomplete="off" placeholder="0,00"><span>€</span></div>
    </div>
    <div class="total">
      <span>Gesamt</span><strong id="total">0,00 €</strong>
    </div>
    <button id="sign-send" type="button" class="secondary wide" hidden>✍ Zur Unterschrift (Signatur)</button>
    <p id="sign-note" class="muted small" hidden></p>
    <div class="reader-busy" id="reader-busy" hidden>
      <h2 id="reader-title">Terminal belegt</h2>
      <p id="reader-description" role="status"></p>
      <p class="reference muted" id="reader-reference"></p>
      <button class="secondary wide" id="reader-cancel">Anderen Vorgang abbrechen</button>
      <button class="text-button" id="reader-status">Status prüfen</button>
      <button class="text-button" id="reader-nicht-bezahlt" hidden>Am Terminal geprüft: nicht bezahlt</button>
    </div>
    <div id="pay-method" class="pay-method" role="radiogroup" aria-label="Zahlungsart">
<?php foreach ($zahlarten as [$wert, $symbol, $text, $labelId]) { ?>
      <label<?= $labelId !== '' ? ' id="' . $labelId . '" hidden' : '' ?>><input type="radio" name="pay-method" value="<?= $wert ?>"<?= $wert === 'card' ? ' checked' : '' ?>><span><?= $sym($symbol, 'pay-ico') ?> <?= $text ?></span></label>
<?php } ?>
    </div>
    <p id="pay-method-note" class="muted small" hidden></p>
    <button id="pay" class="primary wide" disabled>Karte</button>
  </div>
</section>

<section id="manager" class="card" hidden>
  <div class="section-heading"><h2>Leistungen verwalten</h2><button id="manage-close" class="text-button">Fertig</button></div>
  <div id="manage-list"></div>
  <form id="service-form">
    <input id="service-id" type="hidden">
    <label for="service-label">Bezeichnung</label>
    <input id="service-label" required maxlength="160" placeholder="z. B. Attest">
    <label for="service-category">Gruppe <span class="muted">optional</span></label>
    <input id="service-category" list="category-list" maxlength="40" autocomplete="off" placeholder="z. B. Blutwerte, Sonographie, Bescheinigungen">
    <datalist id="category-list"></datalist>
    <label for="service-price">Preis in Euro</label>
    <input id="service-price" required maxlength="12" inputmode="decimal" placeholder="10,00">
    <label id="service-vat-row" class="check-label"><input id="service-vat" type="checkbox"> <span id="service-vat-label">mit MwSt. (im Preis enthalten)</span></label>
    <p id="service-vat-note" class="muted small" hidden></p>
    <details id="goae-fields" class="catalog-details">
      <summary>GOÄ-Angaben ergänzen (optional)</summary>
      <label for="service-goae">GOÄ-Ziffer</label>
      <input id="service-goae" maxlength="60" placeholder="Ziffer oder Stichwort, z. B. 250 oder Blutentnahme">
      <div class="goae-calc">
        <div><label for="service-base">Einfachsatz (1,0-fach) in Euro</label><input id="service-base" maxlength="12" inputmode="decimal" placeholder="z. B. 10,72"></div>
        <div><label for="service-target">Gewünschter Endbetrag in Euro</label><input id="service-target" maxlength="12" inputmode="decimal" placeholder="z. B. 25,00"></div>
      </div>
      <p id="goae-result" class="goae-result" role="status" hidden></p>
      <label for="service-factor">Steigerungsfaktor</label>
      <input id="service-factor" maxlength="8" inputmode="decimal" value="2,3">
      <label for="service-fee-type">Gebührenrahmen</label>
      <select id="service-fee-type">
<?php foreach ($rahmenarten as $wert => $text) { ?>
        <option value="<?= $wert ?>"><?= $text ?></option>
<?php } ?>
      </select>
      <p class="muted">Rechner: Einfachsatz und gewünschten Endbetrag eintragen – Faktor und Preis werden automatisch berechnet
        (Gebühr = Einfachsatz × Faktor, auf Cent gerundet). Ins Feld GOÄ-Ziffer lässt sich auch ein Stichwort eingeben; mit einer Ziffer
        aus dem amtlichen Gebührenverzeichnis werden Einfachsatz und Rahmen vorgeschlagen und die Gebühr genau nach § 5 GOÄ gerechnet
        (Punktzahl × Punktwert × Faktor). Ohne Einfachsatz ergänzen GOÄ und Faktor nur den Beleg, der Preis bleibt wie eingetragen.
        Eine Begründung oberhalb der Schwelle wird bei der Abrechnung erfasst.</p>
      <label for="service-reason">Feste Begründung bei Faktor über dem Schwellenwert (optional)</label>
      <textarea id="service-reason" rows="2" maxlength="800" placeholder="z. B. überdurchschnittlicher Zeitaufwand wegen …"></textarea>
      <p class="muted small">Wird an der Kasse vorausgefüllt und lässt sich dort pro Abrechnung ändern.</p>
    </details>
    <div class="tip-row">
      <label class="check-label"><input type="checkbox" id="service-on-request"> Leistung auf Verlangen</label>
      <button type="button" class="tip" aria-label="Hilfe zu Leistung auf Verlangen">i<span class="tip-box" role="tooltip"><span class="tip-text">Für Leistungen,
        die der Patient ausdrücklich wünscht und die medizinisch nicht notwendig sind. Nach § 1 Abs. 2 GOÄ dürfen solche Leistungen nur auf
        Verlangen berechnet werden und müssen in der Rechnung entsprechend gekennzeichnet sein. Die App vermerkt „Auf Verlangen“ bei der
        Position im Beleg und im Akteneintrag in T2med; Preis, Faktor und Steuer ändern sich dadurch nicht. Bei medizinisch notwendigen
        Leistungen nicht ankreuzen.</span></span></button>
    </div>
    <div class="actions">
      <button id="service-save" type="submit" class="primary">Leistung hinzufügen</button>
      <button id="edit-reset" type="button" class="secondary" hidden>Abbrechen</button>
    </div>
  </form>
  <details id="group-editor" class="catalog-details">
    <summary>Kombinationen verwalten</summary>
    <div id="group-list"></div>
    <form id="group-form">
      <input id="group-id" type="hidden">
      <label for="group-label">Name der Kombination</label>
      <input id="group-label" required maxlength="160" placeholder="z. B. Laborprofil mit Blutentnahme">
      <p class="muted">Vorhandene Einzelleistungen auswählen. Dieselbe Blutentnahme in allen passenden Kombinationen verwenden.</p>
      <div id="group-members"></div>
      <div class="actions">
        <button id="group-save" type="submit" class="primary">Kombination hinzufügen</button>
        <button id="group-reset" type="button" class="secondary" hidden>Abbrechen</button>
      </div>
    </form>
  </details>
</section>

<section id="payment" class="card payment-card" aria-live="polite" hidden>
  <span id="status-symbol" class="status-symbol" aria-hidden="true">…</span>
  <h2 id="payment-title"></h2>
  <p id="payment-description"></p>
  <strong id="payment-amount" class="payment-amount"></strong>
  <p id="payment-reference" class="muted reference"></p>
  <p id="payment-error" class="inline-error" hidden></p>
  <div id="transfer-box" class="transfer-box" hidden>
    <div id="transfer-qr"></div>
    <dl id="transfer-data"></dl>
    <p class="muted small">Mit der Banking-App den QR-Code scannen: Betrag, Empfänger und Verwendungszweck sind schon eingetragen.</p>
  </div>
  <?= $knopf('receipt', 'secondary wide', 'Zahlungsbeleg / PDF') ?>

  <p class="muted" id="receipt-data-note" hidden>Dieser Beleg enthält Patientendaten und die abgerechneten Leistungen. Beim Mailversand wird dieses PDF angehängt.</p>
  <?= $knopf('receipt-mail', 'secondary wide', 'Beleg mailen') . $status('receipt-mail-status') ?>

  <?= $knopf('receipt-print', 'secondary wide', 'Beleg drucken') . $status('receipt-print-status') ?>

  <?= $status('invoice-print-status') . $knopf('invoice-print', 'text-button', 'Rechnung erneut drucken') ?>

  <?= $status('invoice-export-status') . $knopf('invoice-export', 'text-button', 'Rechnungs-PDF erneut ablegen') ?>

<?php
// Aktionen der Zahlungskarte ohne Zwischenraum hintereinander (sichtbar ist je Zustand nur ein Teil davon).
echo '  ', implode('', array_map(static fn(array $k): string => $knopf(...$k), [
    ['document', 'primary wide', 'Dokumentation in der Akte'],
    ['naechste', 'primary wide', 'Nächste offene Rechnung'],
    ['confirm-transfer', 'primary wide', 'Zahlungseingang bestätigt'],
    ['retry', 'primary wide', 'Erneut versuchen'],
    ['switch-cash', 'secondary wide', 'Stattdessen bar bezahlt'],
    ['switch-transfer', 'secondary wide', 'Patient zahlt später (Überweisung)'],
    ['switch-later', 'secondary wide', 'Patient zahlt später (Überweisung)'],
    ['discard', 'text-button', 'Verwerfen'],
    ['cancel', 'text-button', 'Zahlung abbrechen'],
    ['nicht-bezahlt', 'text-button', 'Am Terminal geprüft: nicht bezahlt'],
    ['receipt-share', 'text-button', 'Beleglink / E-Mail-Adresse ändern'],
])), "\n";
?>
  <div class="receipt-share" id="receipt-share-panel" hidden>
    <p class="muted" id="receipt-share-message" role="status"></p>
    <div id="receipt-share-details" hidden>
      <a id="receipt-pdf-download">PDF herunterladen</a>
      <div id="receipt-original-link">
        <label for="receipt-link">SumUp-Beleglink</label>
        <input id="receipt-link" type="text" readonly>
        <div class="actions">
          <a id="receipt-open" target="_blank" rel="noopener noreferrer">Originalbeleg öffnen</a>
          <button id="receipt-copy" type="button" class="text-button">Link kopieren</button>
        </div>
      </div>
      <form id="receipt-email-form">
        <label for="receipt-email">E-Mail-Adresse</label>
        <input id="receipt-email" type="email" required maxlength="254" autocomplete="off" placeholder="name@beispiel.de">
        <p class="muted">Adresse prüfen. Der Zahlungsbeleg wird als PDF-Anhang direkt an diese Adresse gesendet.</p>
        <button id="receipt-email-send" type="submit" class="secondary">PDF per E-Mail senden</button>
      </form>
      <p id="receipt-mail-unconfigured" class="muted" hidden>E-Mail-Versand ist noch nicht eingerichtet (Einrichtung → Verbindungen von Praxisherz und Einstellungen der Kasse).</p>
    </div>
  </div>
  <div id="mock-controls" class="mock-controls" hidden>
    <span class="eyebrow">TERMINAL SIMULIEREN</span>
    <div class="actions"><button id="mock-success" class="secondary">Zahlung erfolgreich</button><button id="mock-fail" class="secondary">Zahlung abgelehnt</button></div>
  </div>
  <label id="mock-fhir-label" class="mock-option" hidden><input id="mock-fhir-fail" type="checkbox"> t2med-Fehler simulieren</label>
</section>
</div>
<p class="message" id="message" role="alert" hidden></p>
<footer><a href="<?= $base ?>settings.php">Einstellungen</a> · <a href="/">Praxisherz</a></footer>
<?php
if ($rahmen) {
    $kopf = '<meta name="kienzle-csrf" content="' . $marke . '">'
        . '<link rel="stylesheet" href="' . $assets . 'style.css?v=' . $stand . '">'
        . '<link rel="stylesheet" href="' . $assets . 'rahmen.css?v=' . $stand . '">' . $skripte;
    echo $k->rahmen('Kasse', (string)ob_get_clean(), ['roh' => true, 'kopf' => $kopf, 'body' => $bodyDaten]);
} else {
    echo "</main></body></html>\n";
}
