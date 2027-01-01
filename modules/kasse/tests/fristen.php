<?php
declare(strict_types=1);
// Löschfristen der Kasse: je Löschstelle dieselben Fälle (kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht, alter Modulwert). Nur erfundene Daten.
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/kassen-hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__, 3) . '/tests/fristen_faelle.php';
use PraxisherzKasse\{App, Aufbewahrung, Auskunft, Buchhaltung, Config, InboxLog, Laborauftraege, Suite, Vertraege};

$ordner = testordner('fristen'); mkdir($ordner, 0700, true);
Suite::use(new PraxisherzModul('kasse', [], "$ordner/verbindungen")); $f = Suite::modul()->fristen();
$werte = testwerte("$ordner/daten"); $werte['invoice_inbox'] = ['enabled' => true, 'key' => str_repeat('c', 64), 'max_age_days' => 14];
$mit = static function (array $mehr) use (&$werte): App { $w = array_replace_recursive($werte, $mehr); return new App(new Config($w)); };
$app = $mit([]); $db = $app->db; $db->migrate();
$db->query("INSERT INTO browsers(hash,csrf,expires_at) VALUES('b','c',1)");
$jetzt = time(); $nr = 0;
$zahl = static fn(string $wo): Closure => static fn(): int => (int)$db->one("SELECT COUNT(*) AS n FROM $wo")['n'];
$leer = static fn(string ...$t): Closure => static function () use ($t, $db): void { foreach ($t as $x) $db->query("DELETE FROM $x"); };
$faelle = static fn(string $name, array $tun, mixed ...$mehr) => fristen_faelle($f, 'kasse', $name, $jetzt, $tun, 7200, ...$mehr);

// ---- Rechnungen im Eingang: ohne Wert der Basis gilt, wie lange sie angeboten werden (früher die einzige Einstellung) ----
$rechnung = static function (int $zeit, string $post = '', ?string $id = null) use ($db, &$nr): string {
    $id ??= bin2hex(random_bytes(16));
    PraxisherzKasse\RechnungPdf::speichern($db, $id, "%PDF-1.4\n" . str_repeat('x', 991), fn(?string $w) => $db->query("INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,lxp_status,pdf) VALUES(?,?,'2027-01-02',100,'Max Mustermann','1970-04-01',?,?,?)",
        [$id, 'R' . ++$nr, $zeit, $post, $w]));
    return $id;
};
$weg = $leer('payments', 'visits', 'invoice_inbox');
$putzt = static function (App $a): void { (new ReflectionMethod(App::class, 'purgeInbox'))->invoke($a); };
$angebot = 14;
$tun = ['neu' => $rechnung, 'zahl' => $zahl('invoice_inbox'), 'leeren' => $weg, 'loeschen' => function () use (&$angebot, $mit, $putzt): void { $putzt($mit(['invoice_inbox' => ['max_age_days' => $angebot]])); },
    'alt' => function (?int $w) use (&$angebot): void { $angebot = $w ?? 14; }];
// Kürzer als angeboten geht nicht; deshalb laufen die Fälle mit einem Tag Angebot, der alte Wert mit 30
$angebot = 1; $fall = $tun; unset($fall['alt']);
$eigene = new PraxisherzFristen('kasse', ['rechnungen' => ['vorgabe' => 1] + $f->regel('rechnungen')], null);
foreach (['' => 'invoice_inbox', 'sent' => 'invoice_inbox WHERE pdf IS NOT NULL'] as $post => $wo) fristen_faelle($eigene, 'kasse', 'rechnungen', $jetzt, ['neu' => fn(int $z) => $rechnung($z, $post), 'zahl' => $zahl($wo)] + $fall, 7200);
$angebot = 14; fristen_attrappe();
foreach ([[14, [], 13, 1], [14, [], 15, 0], [30, [], 20, 1], [30, [], 31, 0], [30, ['kasse.rechnungen' => 5], 20, 1], [30, ['kasse.rechnungen' => 5], 31, 0], [5, ['kasse.rechnungen' => 60], 50, 1], [5, ['kasse.rechnungen' => 60], 61, 0]] as [$angebot, $w, $tage, $soll]) {
    $weg(); fristen_attrappe($w); $rechnung($jetzt - $tage * 86400); $tun['loeschen'](); pruefe($tun['zahl']() === $soll, "angeboten $angebot, eingestellt " . json_encode($w) . ", $tage Tage alt");
}
// Bezahlt: Nur die PDF geht, nie die Zuordnung; die Buchhaltung hält sie bis zu ihrer eigenen Frist
$zahlung = static function (int $zeit) use ($db, $rechnung, &$nr): void {
    $id = $rechnung($zeit); $n = ++$nr;
    $db->query("INSERT INTO visits(id,context_id,patient_id,patient_name,oauth_cipher,created_at,expires_at) VALUES(?,?,'p','Max Mustermann','',?,?)", ["v$n", "k$n", $zeit, $zeit]);
    $db->query("INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at,paid_at,inbox_id) VALUES(?,?,?,'h',?,'r',100,'[]','successful',?,?,?)", ["z$n", "v$n", "q$n", "ref$n", $zeit, $zeit, $id]);
};
$buch = $mit(['buchhaltung' => ['datev' => true, 'pdf' => true]]); pruefe(Buchhaltung::pdfHalten($buch->config), 'Buchhaltung mit PDF');
$faelle('buchhaltung_pdf', ['neu' => $zahlung, 'zahl' => $zahl('invoice_inbox WHERE pdf IS NOT NULL'), 'leeren' => $weg, 'loeschen' => fn() => $putzt($buch)]);
$zahlung($jetzt - 40 * 86400); $putzt($app); pruefe($zahl('invoice_inbox')() === 1 && $zahl('invoice_inbox WHERE pdf IS NOT NULL')() === 0 && $zahl('payments')() === 1, 'ohne Buchhaltung geht nur die PDF');
$weg();
// Nach der Zahlung: PDF sofort weg, aber erst, wenn die Frist um ist; ohne Frist nie
$frei = new ReflectionMethod(App::class, 'releaseInboxPdf');
foreach ([[[], 20, 0], [[], 10, 1], [['kasse.rechnungen' => 0], 20, 1], [null, 20, 1]] as [$w, $tage, $soll]) { $weg(); $zahlung($jetzt - $tage * 86400); $db->query('UPDATE visits SET completed_at=1'); fristen_attrappe($w); $frei->invoke($app, $db->one('SELECT id FROM invoice_inbox')['id']); pruefe($zahl('invoice_inbox WHERE pdf IS NOT NULL')() === $soll, 'nach der Zahlung: ' . json_encode($w)); }
$weg();

// ---- Nicht erkannte Rechnungen ----
$log = new InboxLog("$ordner/daten");
$faelle('nicht_erkannt', ['neu' => function (int $z) use ($log): void {
    $id = $log->add('nicht gefunden', 'x', [], "%PDF-1.4\n"); $d = json_decode((string)file_get_contents($log->path()), true); $d[0]['at'] = $z; file_put_contents($log->path(), json_encode($d)); touch((string)$log->pdfPath($id), $z);
}, 'zahl' => fn(): int => count(glob($log->ordner() . '/*.pdf')), 'leeren' => function () use ($log): void { fristen_attrappe(['kasse.nicht_erkannt' => 0]); $log->clear(); }, 'loeschen' => fn() => $log->recent()]);

// ---- Aufrufe ohne Zahlung, Verträge, Zusatzwerte ----
$tagelauf = static function () use ($app, $db, $jetzt): void { $db->query("DELETE FROM settings WHERE key='besuche_aufgeraeumt'"); $app->besucheAufraeumen($jetzt); };
$faelle('besuche', ['neu' => function (int $z) use ($db, &$nr): void { $n = ++$nr; $db->query("INSERT INTO visits(id,context_id,patient_id,patient_name,oauth_cipher,created_at,expires_at) VALUES(?,?,'p','Max Mustermann','',?,?)", ["b$n", "k$n", $z, $z]); },
    'zahl' => $zahl('visits'), 'leeren' => $weg, 'loeschen' => $tagelauf]);
$vertrag = static function (int $z, string $bis = '') use ($db, &$nr): void { $db->query("INSERT INTO vertraege(kennung,quelle,leistungen,am,bis) VALUES(?,'signatur','[]',?,?)", ['v' . ++$nr, $z, $bis]); };
$vertraege = (new ReflectionProperty(App::class, 'vertraege'))->getValue($app);
$faelle('vertraege', ['neu' => $vertrag, 'zahl' => $zahl('vertraege'), 'leeren' => $leer('vertraege'), 'loeschen' => fn() => $vertraege->uebernehmen()]);
$vertrag($jetzt - 900 * 86400, date('Y-m-d', $jetzt + 86400)); $vertraege->uebernehmen(); pruefe($zahl('vertraege')() === 1, 'der Zeitraum läuft noch'); $leer('vertraege')();
$labor = (new ReflectionProperty(App::class, 'labor'))->getValue($app);
$tag = static fn(int $z): string => date('Y-m-d', strtotime(date('Y-m-d 12:00', $z) . ' +' . Laborauftraege::BEHALTEN_TAGE . ' days'));
$faelleLabor = ['neu' => function (int $z) use ($db, $tag): void { $db->query("INSERT INTO laborauftraege(kennung,fassung,pruef,daten,bis) VALUES(?,1,'x','geheim',?)", [bin2hex(random_bytes(16)), $tag($z)]); }, 'zahl' => $zahl('laborauftraege'), 'leeren' => $leer('laborauftraege'),
    'loeschen' => fn() => (new ReflectionMethod(Laborauftraege::class, 'loeschen'))->invoke($labor)];
fristen_faelle($f, 'kasse', 'laborauftraege', $jetzt, $faelleLabor);

// ---- Übersicht der Basis ----
fristen_attrappe(); $z = Auskunft::sammeln($app->config)['fristen'];
pruefe(array_slice(array_column($z, 'nach'), 0, 3) === ['14 Tagen', '7 Tagen', '90 Tagen'] && array_column($z, 'kennung') === ['kasse.rechnungen', 'kasse.nicht_erkannt', 'kasse.besuche', 'kasse.laborauftraege', 'kasse.vertraege'] && array_filter(array_column($z, 'zahlen')) === [], json_encode($z, JSON_UNESCAPED_UNICODE));
$z = Auskunft::sammeln($buch->config)['fristen']; pruefe($z[0]['nach'] === 'höchstens 100 Tagen ab der Zahlung' && $z[1]['was'] === 'Übrige Rechnungen im Eingang (PDF)', 'mit Buchhaltung');
fristen_attrappe(['kasse.rechnungen' => 5]); pruefe(Auskunft::sammeln($app->config)['fristen'][0]['nach'] === '14 Tagen' && Aufbewahrung::rechnungenText($app->config) === '14 Tage', 'nie kürzer als angeboten');
fristen_attrappe(['kasse.rechnungen' => 0]); pruefe(Auskunft::sammeln($app->config)['fristen'][0]['nach'] === '' && Aufbewahrung::rechnungenText($app->config) === 'unbegrenzt', 'unbegrenzt');
fristen_attrappe(); $weg(); $rechnung($jetzt - 3 * 86400); $rechnung($jetzt - 9 * 86400); $zahlung($jetzt - 20 * 86400);
putenv('PRAXISHERZ_ZAHLEN=1'); $mitZ = static fn(App $a): array => array_column(Auskunft::sammeln($a->config)['fristen'], 'zahlen', 'kennung'); $ohne = $mitZ($app); $z = $mitZ($buch); putenv('PRAXISHERZ_ZAHLEN');
pruefe($z['kasse.rechnungen']['anzahl'] === 2 && $z['kasse.rechnungen']['bytes'] === 3000 && ((array)$z['kasse.rechnungen']['weg'])[7] === 1 && $z['kasse.buchhaltung_pdf']['anzahl'] === 1 && $ohne['kasse.rechnungen']['anzahl'] === 3, json_encode([$z, $ohne]));
foreach ($z as $name => $x) pruefe($x !== null, "$name: nicht gezählt");
echo "Kasse: Löschfristen in Ordnung.\n";
