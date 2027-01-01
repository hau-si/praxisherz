<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Einstellungsseite des Moduls terminzettel: Prüfung, Layout für den Druckdienst, Ablage, Basisdaten, Vorschau, Rechte. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzTerminzettel\{Ansicht, Seite};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg): void { try { $f(); } catch (InvalidArgumentException) { return; } fwrite(STDERR, "FEHLER: $msg\n"); exit(1); }

$dir = sys_get_temp_dir() . '/tz-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
Seite::$data = $dir;
register_shutdown_function(fn() => array_map('unlink', glob("$dir/*") ?: []) && @rmdir($dir));

// Vorgaben und Eingabeprüfung
$defaults = Seite::werte();
check($defaults['qr_size'] === 'medium' && $defaults['enabled'] === true && $defaults['heading'] === 'IHRE TERMINE', 'Vorgaben');
$in = ['enabled' => '1', 'logo_enabled' => '1', 'logo_size' => 'large', 'logo_align' => 'right', 'cancel_enabled' => '1', 'cancel_to' => 'praxis@example.org', 'cancel_subject' => 'Terminabsage {{patient}}', 'cancel_body' => "Guten Tag\r\nich sage ab", 'cancel_caption' => 'Absagen', 'cancel_size' => 'small', 'name_text' => 'Praxis Beispiel', 'name_size' => '2x2', 'name_bold' => '1',
    'address_text' => "Musterweg 1\r\n12345 Beispielstadt", 'address_size' => '1x1',
    'heading' => 'TERMINE', 'heading_size' => '2x2', 'show_patient' => '1', 'appointment_size' => '1x2', 'footer_text' => '', 'footer_size' => '1x1',
    'qr_enabled' => '1', 'qr_position' => 'below', 'qr_size' => 'large', 'qr_summary' => 'Termin Praxis', 'qr_ab' => '0', 'link_enabled' => '', 'link_caption' => 'Termin ändern', 'link_size' => 'large', 'urlaub_enabled' => '1', 'urlaub_tage' => '180', 'urlaub_heading' => 'Urlaube', 'urlaub_size' => '1x1', 'cut' => ''];
$v = Seite::pruefen($in);
check($v['name_text'] === 'Praxis Beispiel' && $v['address_text'] === "Musterweg 1\n12345 Beispielstadt" && $v['address_bold'] === false && $v['name_bold'] === true && $v['cut'] === false && $v['show_patient'] === true, 'Eingabe falsch übernommen');
wirft(fn() => Seite::pruefen(['heading' => "A\x1bB"] + $in), 'Steuerzeichen in der Überschrift');
check($v['urlaub_enabled'] === true && $v['urlaub_tage'] === '180', 'Nächste Urlaube nicht übernommen');
wirft(fn() => Seite::pruefen(['urlaub_tage' => '7'] + $in), 'Unbekannter Zeitraum der Urlaube');
check(Seite::overlay($v + Seite::werte())['urlaub'] === ['enabled' => true, 'days' => 180, 'heading' => 'Urlaube', 'size' => '1x1'], 'Urlaub fehlt im Layout für den Druckdienst');
wirft(fn() => Seite::pruefen(['address_text' => str_repeat('a', 1001)] + $in), 'zu langer Text');
wirft(fn() => Seite::pruefen(['name_text' => str_repeat('a', 81)] + $in), 'zu langer Praxisname');
wirft(fn() => Seite::pruefen(['name_size' => 'same'] + $in), 'alte Auswahl „same“ beim Praxisnamen');
wirft(fn() => Seite::pruefen(['logo_size' => 'riesig'] + $in), 'ungültige Logobreite');
wirft(fn() => Seite::pruefen(['qr_size' => 'riesig'] + $in), 'ungültige QR-Größe');
wirft(fn() => Seite::pruefen(['logo_align' => 'oben'] + $in), 'ungültige Logo-Lage');
wirft(fn() => Seite::pruefen(['cancel_to' => 'keine Adresse'] + $in), 'ungültiger Empfänger beim Absage-QR');
wirft(fn() => Seite::pruefen(['cancel_body' => str_repeat('a', 401)] + $in), 'zu langer Absagetext');
check($v['cancel_body'] === "Guten Tag\nich sage ab" && $v['logo_align'] === 'right', 'Absage-QR und Logo-Lage übernommen');
$ov = Seite::overlay($v);
check($ov['logo']['align'] === 'right' && $ov['cancel']['enabled'] === true && $ov['cancel']['to'] === 'praxis@example.org' && $ov['cancel']['width_dots'] === Seite::QR_SIZES['small'], 'Absage-QR im Layout');
check($ov['qr']['omit_from'] === 0 && $ov['link'] === ['enabled' => false, 'caption' => 'Termin ändern', 'width_dots' => 384], 'Code zum Ändern oder Absagen und „Weglassen ab“ im Layout');
$o1 = Seite::overlay($defaults); check($o1['qr']['omit_from'] === 5 && $o1['link'] === ['enabled' => true, 'caption' => 'Ändern oder absagen', 'width_dots' => 292] && $o1['cancel']['enabled'] === false, 'Vorgaben: Code an, ab fünf Terminen kompakt');
foreach (['1', '11', ''] as $f) wirft(fn() => Seite::pruefen(['qr_ab' => $f] + $in), "„Weglassen ab“ $f");
$ein = []; Seite::beispiel($ov, 'png', static function (string $s, string $i) use (&$ein): array { $ein = json_decode($i, true); return ['code' => 0, 'out' => "{}\nPNG", 'stderr' => '']; }, 'kalender', 12);
check($ein['quelle'] === 'kalender' && $ein['zahl'] === 12, 'Vorschau: Zettel aus dem Kalender mit 12 Terminen');
check(Seite::pruefen(['cancel_enabled' => '', 'cancel_to' => ''] + $in)['cancel_enabled'] === false, 'ohne Absage-QR ist kein Empfänger nötig');

// Layout für den Druckdienst: ohne Drucker, mit abgeschaltetem Endtext; Papierbreite kommt zentral aus der Basis
file_put_contents("$dir/basis.json", '{"bonbreite":80}');
check(Seite::bonBreite() === 80 && Seite::modell() === 'tm-m30iii', 'Papierbreite aus basis.json');
$o = Seite::overlay($v);
check(!array_key_exists('queue', $o) && $o['model'] === 'tm-m30iii' && $o['cut'] === false, 'Overlay: Kopf');
check($o['header']['enabled'] === true && $o['header']['text'] === "Praxis Beispiel\nMusterweg 1\n12345 Beispielstadt" && $o['header']['first_size'] === '2x2' && $o['header']['first_bold'] === true
    && $o['header']['size'] === '1x1' && $o['header']['bold'] === false && $o['footer']['enabled'] === false, 'Overlay: Kopf und Fuß');
check($o['logo'] === ['enabled' => false, 'width_dots' => 384, 'align' => 'right'], 'Overlay: Logo ohne Datei ist aus, Breite folgt der Auswahl');
$nurAdresse = Seite::overlay(['name_text' => ''] + $v);
check($nurAdresse['header']['text'] === "Musterweg 1\n12345 Beispielstadt" && !isset($nurAdresse['header']['first_size']), 'Overlay: ohne Praxisname keine Sonderzeile');
$leer = Seite::overlay(['name_text' => '', 'address_text' => ''] + $v);
check($leer['header']['enabled'] === false, 'Overlay: leerer Kopf ist aus');
check($o['qr']['width_dots'] === 384 && $o['qr']['position'] === 'below' && $o['appointments']['size'] === '1x2', 'Overlay: QR');

check($defaults['qr_position'] === 'below' && $defaults['name_size'] === '2x2' && $defaults['name_bold'] === true && $defaults['address_size'] === '1x1' && $defaults['logo_enabled'] === true && $defaults['appointment_size'] === '2x2', 'neue Vorgaben');
$html0 = Ansicht::seite('/terminzettel', $defaults, 'tok', 'Bon-1', null, null, 'server');
check(str_contains($html0, 'Weglassen ab') && str_contains($html0, 'title="Nie weglassen"><input type="radio" name="qr_ab" value="0"') && str_contains($html0, 'name="qr_ab" value="5" checked') && preg_match('~id="aendern".*Zettel aus dem Kalender.*id="absage".*Zettel aus T2med.*name="vorschau_quelle" value="kalender"~s', $html0) === 1, 'getrennte Bereiche je Herkunft, Wahl der Vorschau');
check(str_contains($html0, 'data-tip="Dieser Text steht im Kalendereintrag'), 'Tooltip Kalender-Titel fehlt');
check(!str_contains($html0, 'href="/verwaltung/') && str_contains(Ansicht::seite('/terminzettel', $defaults, 'tok', '', null, null, 'server'), 'Bitte den Admin fragen'), 'ohne Admin-Rechte keine Links, die in „Kein Zugriff“ enden');
$ohne = Ansicht::seite('/terminzettel', $defaults, 'tok', '', null, null, 'server');
check(substr_count($html0, '>Beispiel-Terminzettel drucken</button>') === 2 && !str_contains($html0, 'Probedruck') && str_contains($html0, '<h1>Zettel gestalten</h1>') && !str_contains($html0, 'auf dem Bon '), 'ein Name für den Probedruck, eine Hilfe am Titel, „Zettel“ statt „Bon“');
check(str_contains($ohne, 'Kein Bondrucker zugeordnet.') && !str_contains($html0, 'Kein Bondrucker zugeordnet.'), 'gesperrter Knopf unter der Vorschau nennt den Grund');
$punkte = array_column(Seite::ueberblick(), null, 'title');
check($punkte['Bondrucker für den Terminzettel zugeordnet']['link'] === '/terminzettel/#einrichtung' && str_contains($ohne, 'id="einrichtung"') && !str_contains(json_encode($punkte, JSON_UNESCAPED_UNICODE), 'Einstellungen → Kopf'), 'Einrichtungspunkte führen zur richtigen Stelle');

// Kopf aus den Praxisdaten der Basis vorbelegt (erfundene Daten), gespeicherter Kopf hat Vorrang
$praxis = ['name' => 'Praxis Beispiel', 'street' => 'Musterweg 1', 'city' => '12345 Beispielstadt', 'contact' => ''];
$vor = Seite::werte($praxis);
check($vor['name_text'] === 'Praxis Beispiel' && $vor['address_text'] === "Musterweg 1\n12345 Beispielstadt", 'Name und Adresse nicht aus Praxisdaten vorbelegt');
check(Seite::werte()['name_text'] === '' && Seite::werte()['address_text'] === '', 'ohne Praxisdaten bleibt der Kopf leer');

// Speichern und Zurücklesen
Seite::speichern($v);
check(Seite::werte() === $v, 'Werte nicht zurückgelesen');
check((fileperms("$dir/layout.json") & 0777) === 0600 && json_decode((string)file_get_contents("$dir/layout.json"), true) === $o, 'layout.json');
// Älteres Format (ein Kopf-Textfeld) wird in Name und Adressblock zerlegt
file_put_contents("$dir/werte.json", json_encode(['header_text' => "Praxis Alt\nAltweg 2\n01234 Altstadt", 'header_size' => '1x2', 'header_bold' => false, 'header_first_size' => 'same', 'header_first_bold' => 'yes', 'heading' => 'ALT']));
$alt = Seite::werte($praxis);
check($alt['name_text'] === 'Praxis Alt' && $alt['address_text'] === "Altweg 2\n01234 Altstadt" && $alt['address_size'] === '1x2' && $alt['name_size'] === '1x2'
    && $alt['address_bold'] === false && $alt['name_bold'] === true && $alt['heading'] === 'ALT', 'Alter Kopf nicht aufgeteilt');
file_put_contents("$dir/werte.json", json_encode(['header_text' => 'Nur Name', 'header_first_bold' => 'same', 'header_bold' => true]));
$alt2 = Seite::werte();
check($alt2['name_text'] === 'Nur Name' && $alt2['address_text'] === '' && $alt2['name_bold'] === true, 'Alter Kopf nur mit Name');
Seite::speichern($v);

// Logo: Upload prüfen, Umrechnung durch lib/logo.py (hier Ersatz), Ablage, Layout, Entfernen
wirft(fn() => Seite::rohBytes(''), 'Logo ohne Inhalt');
wirft(fn() => Seite::rohBytes(str_repeat('x', Seite::LOGO_MAX_BYTES + 1)), 'Logo über 2 MB');
check(Seite::rohBytes('BILD') === 'BILD', 'Logo roh lesen');
check(!Seite::logoVorhanden() && Seite::logoDaten() === '', 'Anfangs kein Logo');
wirft(fn() => Seite::logoSpeichern('BILD', fn() => ['code' => 2, 'out' => '', 'stderr' => 'Das Logo muss ein PNG-, JPEG- oder GIF-Bild sein.']), 'Ungültiges Bild akzeptiert');
check(!Seite::logoVorhanden(), 'Ungültiges Bild abgelegt');
$png = "\x89PNG\r\n\x1a\nDATEN";
$bekam = '';
Seite::logoSpeichern('BILD', function (string $script, string $input) use ($png, &$bekam) { $bekam = $input; return ['code' => 0, 'out' => $png, 'stderr' => '']; });
check($bekam === 'BILD' && Seite::logoVorhanden() && (fileperms("$dir/logo.png") & 0777) === 0600 && file_get_contents("$dir/logo.png") === $png, 'Logo nicht abgelegt');
check(str_starts_with(Seite::logoDaten(), 'data:image/png;base64,'), 'Logo-Anzeige');
$mitLogo = json_decode((string)file_get_contents("$dir/layout.json"), true);
check($mitLogo['logo'] === ['enabled' => true, 'width_dots' => 384, 'align' => 'right'], 'layout.json nach Logo-Upload nicht neu geschrieben');
$hLogo = Ansicht::seite('/terminzettel', Seite::werte(), 'tok', 'Bon-1', null, null, 'server');
check(str_contains($hLogo, 'alt="Aktuelles Logo"') && str_contains($hLogo, 'value="logo-entfernen"') && str_contains($hLogo, 'id="logo-los"') && str_contains($hLogo, 'data-ziel=') && !str_contains($hLogo, 'multipart'), 'Logo-Bereich der Ansicht');
wirft(fn() => Seite::rohBytes(''), 'Leeres Logo akzeptiert');
wirft(fn() => Seite::rohBytes(str_repeat('a', Seite::LOGO_MAX_BYTES + 1)), 'Zu großes Logo akzeptiert');
check(Seite::rohBytes('abc') === 'abc', 'Logo roh');
check(str_contains($hLogo, 'name="name_size" value="2x2" checked') && str_contains($hLogo, 'name="address_size" value="1x1" checked') && !str_contains($hLogo, '<select'), 'Auswahlleisten statt Aufklappliste');
Seite::logoEntfernen();
// Logo aus den Praxisdaten der Basis: nur ohne eigenes Logo, umgerechnet nur bei Änderung, ein eigenes geht vor
$n = 0;
$ersatz = function (string $script, string $input) use ($png, &$n) { $n++; return ['code' => 0, 'out' => $png . $input, 'stderr' => '']; };
Seite::logoPraxis('PRAXIS', $ersatz);
Seite::logoPraxis('PRAXIS', $ersatz);
check($n === 1 && Seite::logoAusPraxis() && file_get_contents("$dir/logo.png") === $png . 'PRAXIS', 'Logo aus den Praxisdaten, einmal umgerechnet');
check(!str_contains(Ansicht::seite('/terminzettel', Seite::werte(), 'tok', 'Bon-1', null, null, 'server'), 'value="logo-entfernen"'), 'Praxislogo lässt sich hier nicht löschen');
Seite::logoSpeichern('EIGEN', $ersatz);
Seite::logoPraxis('NEU', $ersatz);
check(!Seite::logoAusPraxis() && file_get_contents("$dir/logo.png") === $png . 'EIGEN', 'eigenes Logo geht vor');
Seite::logoEntfernen();
Seite::logoPraxis('NEU', $ersatz);
check(Seite::logoAusPraxis(), 'nach dem Entfernen wieder das Praxislogo');
Seite::logoPraxis('', $ersatz);
check(!Seite::logoVorhanden() && !is_file("$dir/logo-praxis.txt"), 'Praxislogo entfernt');

// Kopf aus den Praxisdaten: ohne den neuen Schalter gilt er nur, wenn der gespeicherte Text gleich ist
$ohne = $v; unset($ohne['kopf_praxis']);
file_put_contents("$dir/werte.json", json_encode($ohne));
check(Seite::werte($praxis)['kopf_praxis'] === true && Seite::werte(['name' => 'Praxis Neu'] + $praxis)['kopf_praxis'] === false, 'früherer Stand: gleicher Kopf = Praxisdaten, anderer bleibt');
Seite::speichern(['kopf_praxis' => true] + $v);
check(Seite::werte(['name' => 'Praxis Neu'] + $praxis)['name_text'] === 'Praxis Neu', 'neuer Praxisname wirkt sofort');
Seite::speichern(['kopf_praxis' => false, 'name_text' => 'Eigener Kopf'] + $v);
check(Seite::werte($praxis)['name_text'] === 'Eigener Kopf', 'eigener Kopf bleibt');
// Felder gesperrt, solange der Kopf aus den Praxisdaten kommt; ohne Praxisname in der Basis bleiben sie frei
file_put_contents("$dir/basis.json", json_encode(['praxis' => $praxis]));
$feld = static function (bool $an) use ($v): string { preg_match_all('/<(?:input|textarea) id="f-(?:name|address)_text"[^>]*>/', Ansicht::seite('/terminzettel', ['kopf_praxis' => $an] + $v, 'tok', 'Bon-1', null, null, 'server'), $m); return implode('', $m[0]); };
check(substr_count($feld(true), ' readonly') === 2 && !str_contains($feld(false), 'readonly') && substr_count($feld(false), 'data-praxis="') === 2, 'Felder gesperrt: ' . $feld(true));
file_put_contents("$dir/basis.json", '{}');
check(!str_contains($feld(true), 'readonly') && !str_contains($feld(true), 'data-praxis'), 'ohne Praxisname nichts gesperrt');
Seite::speichern($v);
check(!Seite::logoVorhanden() && json_decode((string)file_get_contents("$dir/layout.json"), true)['logo']['enabled'] === false, 'Logo entfernen');

file_put_contents("$dir/werte.json", '{"model":"boese","heading":5}');
$k = Seite::werte();
check(!array_key_exists('model', $k) && $k['heading'] === 'IHRE TERMINE', 'Ungültige gespeicherte Werte fallen auf Vorgaben');

// Basisdaten (Drucker, Praxis) aus den Kopfzeilen der Basis
$modul = new PraxisherzModul('terminzettel', ['PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'layout', 'PRAXISHERZ_CSRF' => str_repeat('a', 64),
    'PRAXISHERZ_DRUCKER' => rawurlencode('{"buero":"Praxis-A4","bon":"Bon-1","bonbreite":58}'), 'PRAXISHERZ_PRAXIS' => rawurlencode('{"name":"Praxis Beispiel","street":"Musterweg 1","city":"","contact":""}')]);
Seite::syncBasis($modul);
$b = json_decode((string)file_get_contents("$dir/basis.json"), true);
check(($b['drucker']['bon'] ?? '') === 'Bon-1' && ($b['praxis']['name'] ?? '') === 'Praxis Beispiel', 'basis.json');
check($modul->recht('layout') && !$modul->recht('anderes'), 'Rechte');
check(($b['bonbreite'] ?? 0) === 58 && $modul->bonBreite() === 58, 'Breite 58 aus der Basis');
check(json_decode((string)file_get_contents("$dir/layout.json"), true)['model'] === 'tm-m10', 'layout.json folgt der Papierbreite');

file_put_contents("$dir/druckprotokoll.txt", "a\nb\nc\n");
check(Seite::protokoll(2) === ['b', 'c'], 'Druckprotokoll');
file_put_contents("$dir/druckprotokoll.txt", "25.11.2026 11:00:00  Auftrag erhalten: PDF, 100 Bytes\n25.11.2026 11:00:01  Bon übergeben\n25.11.2026 11:05:00  Auftrag erhalten: PostScript, 5000 Bytes\n25.11.2026 11:05:01  Bon an die Warteschlange „bon“ übergeben\n25.11.2026 11:05:01  Zeiten: Umwandlung 0,8 s · Texterkennung 6,2 s · gesamt 7,5 s\n");
$letzter = Seite::letzterAuftrag();
check(count($letzter) === 6 && str_contains($letzter[0], 'PostScript') && str_ends_with($letzter[2], 'Zeiten:') && $letzter[3] === '    Umwandlung 0,8 s' && $letzter[5] === '    gesamt 7,5 s', 'Letzter Auftrag mit Zeiten je Zeile');
$p = Seite::druckauftraege();
check($p['letzter'] === $letzter && $p['frueher'] === ['25.11.2026 11:00:00  Auftrag erhalten: PDF, 100 Bytes', '25.11.2026 11:00:01  Bon übergeben'], 'Ein Block: letzter Auftrag und frühere Zeilen ohne Doppelung');
check(count(Seite::druckauftraege(1)['frueher']) === 1, 'Frühere Zeilen begrenzt');
file_put_contents("$dir/druckprotokoll.txt", "kein Auftrag\n");
check(Seite::letzterAuftrag() === [], 'Ohne Auftrag keine Anzeige');
check(Seite::druckauftraege() === ['letzter' => [], 'frueher' => ['kein Auftrag']], 'Ohne erkannten Auftrag bleibt das Protokoll sichtbar');
file_put_contents("$dir/druckprotokoll.txt", "a\nb\nc\n");

// Vorschau und Testdruck mit Ersatz für Python und lp
$gelaufen = [];
$r = Seite::beispiel($o, 'png', function (string $script, string $input) use (&$gelaufen) {
    $gelaufen = json_decode($input, true);
    return ['code' => 0, 'out' => json_encode(['notes' => ['Hinweis']]) . "\nPNGDATEN", 'stderr' => ''];
});
check($r['data'] === 'PNGDATEN' && $r['notes'] === ['Hinweis'] && $gelaufen['overlay']['model'] === 'tm-m30iii', 'Vorschau');
try { Seite::beispiel($o, 'png', fn() => ['code' => 1, 'out' => '', 'stderr' => 'ImportError: No module named PIL']); check(false, 'Fehler der Vorschau verschluckt'); }
catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'python3-pil'), 'Hinweis auf fehlende Pakete'); }
check(Seite::wahl('kalender', '12') === ['kalender', 12] && Seite::wahl(['x'], ['5']) === ['t2med', 3] && Seite::wahl('', 7) === ['t2med', 3], 'Wahl der Vorschau geprüft');
wirft(fn() => Seite::testdruck(new PraxisherzModul('terminzettel', ['PRAXISHERZ_DRUCKER' => rawurlencode('{"bon":""}')]), Seite::werte()), 'Testdruck ohne Bondrucker');

// Zwei Anmeldeplätze: Gespeichert wird der Bondrucker für alle, Probedruck und Anzeige richten sich nach dem PC
$zwei = new PraxisherzModul('terminzettel', ['PRAXISHERZ_DRUCKER' => rawurlencode((string)json_encode(['buero' => '', 'bon' => 'Bon-2', 'etikett' => '', 'bonbreite' => 58, 'mehrere' => ['bon'],
    'alle' => ['buero' => '', 'bon' => 'Bon-1', 'etikett' => '', 'bonbreite' => 80]]))]);
Seite::syncBasis($zwei);
$b = json_decode((string)file_get_contents("$dir/basis.json"), true);
check($b['drucker']['bon'] === 'Bon-1' && $b['bonbreite'] === 80, 'basis.json hält den Drucker eines einzelnen PCs fest: ' . json_encode($b));

// Ansicht: Eingaben werden maskiert, kein Inline-Skript
$html = Ansicht::seite('/terminzettel', ['heading' => '<script>x</script>'] + Seite::werte(), 'tok', 'Bon-1', null, '<b>Fehler</b>', 'server');
check(!str_contains($html, '<script>x') && !str_contains($html, '<b>Fehler') && str_contains($html, 'Bon-1') && !str_contains($html, '<script') && !str_contains($html, '<html'), 'Ansicht maskiert nicht oder enthält ein Skript/ein eigenes Dokument');
$kopf = Ansicht::kopf('/terminzettel', 'tok"x');
check(substr_count($kopf, '<script') === 1 && str_contains($kopf, 'src="/terminzettel/assets/app.js?v=') && str_contains($kopf, 'assets/style.css?v=') && str_contains($kopf, 'content="tok&quot;x"'), 'Kopf: Stil, Skript, CSRF-Marke');
check(str_contains($html, '<details class="fold" id="termine">') && !str_contains($html, 'class="fold" open>') && !str_contains($html, 'id="termine" open>') && str_contains($html, 'class="tz-rechts"') && str_contains($html, 'class="tz-speichern"') && !str_contains($html, 'name="enabled"') && str_contains($html, '<svg'), 'Ansicht: zugeklappte Zeilen, Vorschau rechts, Speichern unten, kein Aktiv-Haken, Symbole');
check(Seite::pruefen(array_map(static fn($f) => $f[0] === 'choice' ? (string)array_key_first($f[3]) : '', Seite::schema()))['enabled'] === true, 'Bondruck immer aktiv');
$k = new PraxisherzModul('terminzettel', ['PRAXISHERZ_MENUE' => rawurlencode('{"apps":{"/terminzettel/":"Terminzettel"},"ids":{"/terminzettel/":"terminzettel"},"admin":true,"login":"anna"}'), 'REQUEST_URI' => '/terminzettel/']);
$seite = $k->rahmen('Terminzettel', $html, ['roh' => true, 'kopf' => $kopf]);
check(str_contains($seite, '<aside class="side">') && str_contains($seite, 'href="/terminzettel/"') && str_contains($seite, 'assets/app.js?v=') && str_contains($seite, 'Bon-1'), 'Seite im Rahmen von Praxisherz mit Seitenleiste');
check(preg_match('#assets/style\.css\?v=[0-9a-f]{8}"#', $kopf) === 1 && preg_match('#assets/app\.js\?v=[0-9a-f]{8}"#', $kopf) === 1, 'Skript und Stil ohne Versionsanhang: Zwischenspeicher zeigt nach einem Update alte Dateien');
// Neuer Standardtext der Absage-Mail; alte Standardtexte werden ersetzt.
$alt = ['cancel_body' => "Guten Tag,\n\nich kann meinen Termin leider nicht wahrnehmen und sage ihn hiermit ab:\n{{termine}}\n\nMit freundlichen Grüßen\n{{patient}}", 'cancel_subject' => 'Terminabsage'];
file_put_contents(Seite::$data . '/werte.json', json_encode($alt));
$neu = Seite::werte();
check(str_contains($neu['cancel_body'], "leider muss ich meinen Termin am\n\n{{termine}}\n\nabsagen.") && str_ends_with($neu['cancel_body'], "Viele Grüße,\n{{patient}}") && $neu['cancel_subject'] === 'Terminabsage {{patient}}', 'Neuer Standardtext der Absage-Mail');

// Hinweis für Seitenleiste und Startseite der Basis: nur, wenn der letzte Auftrag gescheitert ist und nicht älter als drei Tage
$t = strtotime('2026-11-28 12:00:00');
file_put_contents(Seite::$data . '/druckprotokoll.txt', "28.11.2026 10:00:00  Auftrag erhalten: PDF, 100 Bytes\n28.11.2026 10:00:02  Fehler: Bondrucker nicht erreichbar (nach 2,0 s)\n");
$h = Seite::hinweise('/terminzettel', $t);
check($h === [['titel' => 'Letzter Terminzettel nicht gedruckt', 'text' => 'Am 28.11. um 10:00 Uhr; Ursache im Auftragsprotokoll', 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => '/terminzettel/']], 'Hinweis bei gescheitertem Druck: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check(Seite::hinweise('/terminzettel', $t + 4 * 86400) === [], 'nach drei Tagen kein Hinweis mehr');
file_put_contents(Seite::$data . '/druckprotokoll.txt', "28.11.2026 10:00:00  Auftrag erhalten: PDF, 100 Bytes\n28.11.2026 10:00:02  Fehler: Bondrucker nicht erreichbar\n28.11.2026 10:05:00  Auftrag erhalten: PDF, 100 Bytes\n28.11.2026 10:05:01  Bon übergeben\n", LOCK_EX);
check(Seite::hinweise('/terminzettel', $t) === [], 'der nächste gelungene Druck räumt den Hinweis weg');
check(str_contains((string)file_get_contents(dirname(__DIR__) . '/public/index.php'), "\$rel === '/hinweise'"), 'Adresse /terminzettel/hinweise');

echo "OK: Terminzettel-Einstellungen, Layout, Ablage und Vorschau.\n";
