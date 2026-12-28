<?php
declare(strict_types=1);
// Rechnungsvorlagen (Kasse beta.79): weitere Rechnungsformate über Merkmal und Beschriftungen; Anlegen aus einer nicht erkannten Rechnung
// mit Rechteck auf der Seitenvorschau, Probe, Speichern übernimmt passende Rechnungen, Löschen. Nur erfundene Daten.
require __DIR__ . '/lib.php';
use PraxisherzKasse\{App, InboxLog, Problem, Rechnungsvorlagen, Settings, SettingsPage, Suite, T2medInvoice};

function check(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
function problem(callable $fn, string $msg): Problem { try { $fn(); } catch (Problem $e) { return $e; } throw new RuntimeException($msg); }

$pdf = shell_exec('python3 ' . escapeshellarg(__DIR__ . '/make-vorlage-invoice.py') . ' 2>/dev/null');
if (!is_string($pdf) || !str_starts_with($pdf, '%PDF-') || !is_executable('/usr/bin/pdftotext')) { echo "Rechnungsvorlagen übersprungen (reportlab oder poppler fehlt).\n"; exit; }
$pdf2 = (string)shell_exec('python3 ' . escapeshellarg(__DIR__ . '/make-vorlage-invoice.py') . ' PR-2026-0816 2>/dev/null');

// --- Erkennung mit Vorlage (ohne Datenbank) ------------------------------------------------------------------------------------
$vorlage = ['id' => 'v1', 'name' => 'Privatrechnung', 'merkmal' => 'privatrechnung', 'labels' => ['number' => ['Beleg-Nr.'], 'date' => ['vom'], 'total' => ['Zu zahlen:'],
    'patient' => ['Behandelte Person:'], 'birth' => ['Geburtstag:']]];
problem(fn() => T2medInvoice::fromPdf($pdf, 100000), 'Fremdes Format ohne Vorlage erkannt');
$r = T2medInvoice::fromPdf($pdf, 100000, [], [$vorlage]);
check($r === ['number' => 'PR-2026-0815', 'invoice_date' => '2026-11-29', 'amount_cents' => 2144, 'patient_name' => 'Max Mustermann', 'patient_birthdate' => '1970-04-01']
    && T2medInvoice::$lastVorlage === 'v1', 'Mit Vorlage falsch gelesen: ' . json_encode($r));
// Merkmal fehlt: Vorlage gilt nicht. Beispielrechnung der T2med-Liquidation bleibt bei der eingebauten Vorlage.
problem(fn() => T2medInvoice::fromPdf($pdf, 100000, [], [['merkmal' => 'Kostenvoranschlag'] + $vorlage]), 'Vorlage ohne Merkmal angewandt');
$t2 = T2medInvoice::fromPdf((string)file_get_contents(__DIR__ . '/fixtures/t2med-beispielrechnung.pdf'), 1000000, [], [$vorlage]);
check($t2['number'] === 'IG2026-0001' && T2medInvoice::$lastVorlage === '', 'Eingebaute Vorlage');
// Eingebaute Beschriftungen gelten in einer Vorlage nicht mit (nur die eigenen).
$e = problem(fn() => T2medInvoice::fromPdf($pdf, 100000, [], [['labels' => ['number' => ['Re.-Nr.:']] + $vorlage['labels']] + $vorlage]), 'Falsche Beschriftung akzeptiert');
check(str_contains($e->getMessage(), 'Vorlage „Privatrechnung“') && str_contains($e->getMessage(), 'Rechnungsnummer'), 'Meldung nennt die Vorlage: ' . $e->getMessage());

// --- Prüfen der Eingaben -------------------------------------------------------------------------------------------------------
$gut = ['name' => 'Privatrechnung', 'merkmal' => 'Privatrechnung', 'labels' => ['number' => 'Beleg-Nr.', 'date' => ['vom'], 'total' => ['Zu zahlen:'], 'patient' => ['Behandelte Person:'], 'birth' => ['Geburtstag:']]];
check(Rechnungsvorlagen::pruefen($gut)['labels']['number'] === ['Beleg-Nr.'], 'Einzelne Beschriftung als Text');
foreach ([['name' => ''], ['merkmal' => 'ab'], ['labels' => ['date' => ['vom'], 'total' => ['x'], 'patient' => ['y']] + ['number' => []]], ['name' => 'a<b>']] as $schlecht) {
    problem(fn() => Rechnungsvorlagen::pruefen($schlecht + $gut), 'Ungültige Vorlage angenommen: ' . json_encode($schlecht));
}

// --- Rechteck auf der Seitenvorschau ---------------------------------------------------------------------------------------------
$dir = sys_get_temp_dir() . '/ks-vorlagen-' . bin2hex(random_bytes(5)); mkdir($dir, 0700);
file_put_contents("$dir/r.pdf", $pdf);
// Wert „PR-2026-0815“ steht bei x=420 pt, y=720 pt von unten (A4 842 pt hoch) → oben ≈ 112 pt; in Pixeln bei 100 dpi.
$px = fn(float $pt) => $pt * 100 / 72;
$a = Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(415), $px(842 - 734), $px(500), $px(842 - 714));
check($a['wert'] === 'PR-2026-0815' && $a['beschriftung'] === 'Beleg-Nr.' && $a['quelle'] === 'Textebene', 'Rechteck um die Nummer: ' . json_encode($a));
$b = Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(415), $px(842 - 554), $px(480), $px(842 - 534));
check($b['wert'] === '21,44 €' && $b['beschriftung'] === 'Zu zahlen:', 'Rechteck um den Betrag: ' . json_encode($b));
$d = Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(415), $px(842 - 714), $px(490), $px(842 - 698));
check($d['wert'] === '29.11.2026' && $d['beschriftung'] === 'vom', 'Beschriftung mit großem Abstand links: ' . json_encode($d));
$g = Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(175), $px(842 - 656), $px(250), $px(842 - 638));
check($g['wert'] === '01.04.1970' && $g['beschriftung'] === 'Geburtstag:', 'Geburtsdatum: ' . json_encode($g));
$m = Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(325), $px(842 - 754), $px(440), $px(842 - 734));
check($m['wert'] === 'Privatrechnung', 'Rechteck um das Merkmal');
problem(fn() => Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, 10, 10, 11, 11), 'Zu kleines Rechteck');
// Zwischenspeicher je Rechnung und Seite: zweites Rechteck liest nicht neu (Texterkennung dauert auf dem Server lange).
mkdir("$dir/cache", 0700);
$c1 = Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(415), $px(108), $px(500), $px(128), "$dir/cache");
$cdatei = "$dir/cache/cache-" . hash_file('sha256', "$dir/r.pdf") . '-w1.json';
check($c1['wert'] === 'PR-2026-0815' && is_file($cdatei) && (fileperms($cdatei) & 0777) === 0600, 'Zwischenspeicher angelegt');
$roh = json_decode((string)file_get_contents($cdatei), true);
foreach ($roh['woerter'] as &$w) if ($w['text'] === 'PR-2026-0815') $w['text'] = 'AUS-DEM-SPEICHER';
unset($w);
file_put_contents($cdatei, json_encode($roh));
check(Rechnungsvorlagen::auswahl("$dir/r.pdf", 1, $px(415), $px(108), $px(500), $px(128), "$dir/cache")['wert'] === 'AUS-DEM-SPEICHER', 'Zweites Rechteck aus dem Zwischenspeicher');
problem(fn() => Rechnungsvorlagen::auswahl("$dir/r.pdf", 9, 0, 0, 100, 100), 'Seite 9');

// --- Ganzer Weg über die Einstellungen ------------------------------------------------------------------------------------------
$root = suite(admin_server());
$page = new SettingsPage(Suite::baseConfig());
$page->handle('save', ['section' => 'invoice_inbox', 'values' => ['enabled' => true, 'max_age_days' => 14]], TEST_CSRF);
$app = new App(Settings::effective(Suite::baseConfig()));
problem(fn() => $app->inboxReceive($pdf), 'Unbekanntes Format angenommen');
problem(fn() => $app->inboxReceive($pdf2), 'Zweite Rechnung angenommen');
$ov = $page->handle('inbox_overview', [], TEST_CSRF);
check(count($ov['rejected']) === 2 && $ov['vorlagen'] === [] && isset($ov['vorlage_felder']['birth']), 'Übersicht mit nicht erkannten Rechnungen');
$rid = $ov['rejected'][1]['id'];   // ältere = PR-2026-0815
$probe = $page->handle('vorlage_probe', ['id' => $rid, 'vorlage' => $gut], TEST_CSRF)['probe'];
check($probe['ok'] && $probe['werte']['number'] === 'PR-2026-0815' && $probe['werte']['total'] === '21,44 €' && $probe['werte']['patient'] === 'Max Mustermann, 01.04.1970'
    && $probe['weitere'] === 1 && $probe['passend'] === 1, 'Probe: ' . json_encode($probe));
check(!str_contains(json_encode($probe), '0816'), 'Probe zeigt keine Werte anderer Rechnungen');
$schlecht = $page->handle('vorlage_probe', ['id' => $rid, 'vorlage' => ['labels' => ['total' => ['Summe:']] + $gut['labels']] + $gut], TEST_CSRF)['probe'];
check(!$schlecht['ok'] && str_contains($schlecht['fehler'], 'Gesamtsumme') && $schlecht['passend'] === 0, 'Probe mit falscher Beschriftung: ' . json_encode($schlecht));
check($page->handle('vorlage_bereich', ['id' => $rid, 'page' => 1, 'x0' => $px(415), 'y0' => $px(108), 'x1' => $px(500), 'y1' => $px(128)], TEST_CSRF)['auswahl']['beschriftung'] === 'Beleg-Nr.', 'Rechteck über die Einstellungen');
// Löschen einer Rechnung entfernt auch ihren Zwischenspeicher.
$ordner = (new InboxLog(Settings::effective(Suite::baseConfig())->get('app', 'state_dir')))->ordner();
check(glob("$ordner/cache-*-w1.json") !== [], 'Zwischenspeicher der Rechnung im Ordner der nicht erkannten Rechnungen');
$gespeichert = $page->handle('vorlage_speichern', ['vorlage' => $gut], TEST_CSRF);
check(str_contains($gespeichert['message'], '2 nicht erkannte Rechnungen damit übernommen') && $gespeichert['rejected'] === [] && count($gespeichert['vorlagen']) === 1, 'Speichern übernimmt passende: ' . $gespeichert['message']);
$v = $gespeichert['vorlagen'][0];
check($v['treffer'] === 2 && $v['zuletzt'] !== null && $v['labels']['birth'] === ['Geburtstag:'], 'Treffer gezählt');
check(glob("$ordner/cache-*") === [], 'Zwischenspeicher nach der Übernahme gelöscht');
$db = new PraxisherzKasse\Database(Settings::effective(Suite::baseConfig())->get('app', 'state_dir'));
check(!str_contains((string)json_encode($db->query('SELECT * FROM invoice_templates')->fetchAll()), 'Mustermann'), 'Keine Patientendaten in der Vorlage');
// Neue Rechnung derselben Art wird jetzt direkt erkannt.
$neu = $app->inboxReceive((string)shell_exec('python3 ' . escapeshellarg(__DIR__ . '/make-vorlage-invoice.py') . ' PR-2026-0817 2>/dev/null'));
check($neu['ok'] === true && $neu['number'] === 'PR-2026-0817', 'Neue Rechnung mit Vorlage erkannt: ' . json_encode($neu));
// Ändern und löschen.
$geaendert = $page->handle('vorlage_speichern', ['vorlage' => ['id' => $v['id'], 'name' => 'Privatrechnung neu'] + $gut], TEST_CSRF);
check($geaendert['vorlagen'][0]['name'] === 'Privatrechnung neu' && count($geaendert['vorlagen']) === 1, 'Ändern');
problem(fn() => $page->handle('vorlage_speichern', ['vorlage' => ['id' => 'ffffffffffffffff'] + $gut], TEST_CSRF), 'Unbekannte Vorlage geändert');
$weg = $page->handle('vorlage_loeschen', ['id' => $v['id']], TEST_CSRF);
check($weg['vorlagen'] === [] && $weg['message'] === 'Rechnungsvorlage gelöscht.', 'Löschen');
// Rechte: Mitarbeiter mit „Rechnungseingang“ darf, ohne nicht.
suite(staff_server(['catalog']));
problem(fn() => (new SettingsPage(Suite::baseConfig()))->handle('vorlage_loeschen', ['id' => $v['id']], TEST_CSRF), 'Ohne Recht gelöscht');
rmtree($dir); rmtree($root);
echo "OK: Rechnungsvorlagen (Erkennung, Rechteck, Probe, Speichern übernimmt passende Rechnungen, Ändern, Löschen, Rechte).\n";
