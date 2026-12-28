<?php
declare(strict_types=1);
// Erfundene Dokumente für Tests und Vorschau: ein kleiner PDF-Schreiber (Text mit Helvetica) und „gescannte“ Seiten (Bild ohne Text).

/** PDF mit Text: je Seite eine Liste von Zeilen. */
function dk_text_pdf(array $seiten): string {
    $obj = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    $kids = [];
    $nr = 4;
    foreach ($seiten as $zeilen) {
        $strom = "BT /F1 12 Tf 60 780 Td 16 TL\n";
        foreach ($zeilen as $z) $strom .= '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string)mb_convert_encoding($z, 'Windows-1252', 'UTF-8')) . ") Tj T*\n";
        $strom .= 'ET';
        $obj[$nr] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents " . ($nr + 1) . ' 0 R >>';
        $obj[$nr + 1] = '<< /Length ' . strlen($strom) . " >>\nstream\n$strom\nendstream";
        $kids[] = "$nr 0 R";
        $nr += 2;
    }
    $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($obj);
    $pdf = "%PDF-1.4\n";
    $pos = [];
    foreach ($obj as $n => $inh) { $pos[$n] = strlen($pdf); $pdf .= "$n 0 obj\n$inh\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
    foreach ($pos as $p) $pdf .= sprintf("%010d 00000 n \n", $p);
    return $pdf . "trailer\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

function dk_lauf(array $befehl): int {
    $p = proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]); stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    return proc_close($p);
}

/** Eine Seite als Bild (PNG), wie ein Scanner sie liefert; $grad dreht sie (90 = liegt auf der Seite). $ordner: Arbeitsordner. */
function dk_scan_png(string $ordner, array $zeilen, int $grad = 0): string {
    $pdf = $ordner . '/quelle-' . bin2hex(random_bytes(4)) . '.pdf';
    $png = substr($pdf, 0, -4) . '.png';
    file_put_contents($pdf, dk_text_pdf([$zeilen]));
    if (dk_lauf(['/usr/bin/gs', '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pnggray', '-r150', '-o', $png, $pdf]) !== 0) throw new RuntimeException('gs fehlt.');
    $roh = (string)file_get_contents($png);
    unlink($pdf); unlink($png);
    if ($grad === 0) return $roh;
    $bild = imagecreatefromstring($roh);
    $gedreht = imagerotate($bild, $grad, 0xffffff);
    ob_start(); imagepng($gedreht);
    return (string)ob_get_clean();
}

function dk_leer_png(): string {
    $bild = imagecreatetruecolor(1240, 1754);
    imagefill($bild, 0, 0, 0xffffff);
    ob_start(); imagepng($bild);
    return (string)ob_get_clean();
}

/** Mehrere PDFs zu einem (qpdf). */
function dk_zusammen(string $ordner, array $pdfs): string {
    $namen = [];
    foreach ($pdfs as $i => $inhalt) { $namen[] = $n = "$ordner/teil-$i-" . bin2hex(random_bytes(3)) . '.pdf'; file_put_contents($n, $inhalt); }
    $ziel = "$ordner/ganz-" . bin2hex(random_bytes(3)) . '.pdf';
    if (dk_lauf(['/usr/bin/qpdf', '--empty', '--pages', ...$namen, '--', $ziel]) !== 0) throw new RuntimeException('qpdf fehlt.');
    $roh = (string)file_get_contents($ziel);
    foreach ([...$namen, $ziel] as $n) unlink($n);
    return $roh;
}

/** Erfundene Briefe (keine echten Personen, Praxen oder Kliniken). */
const DK_BRIEF_KLINIK = ['Klinikum Beispielstadt - Klinik fuer Innere Medizin', 'Musterweg 1, 12345 Beispielstadt', '', 'Praxis Dr. med. Erika Beispiel', '', 'Beispielstadt, 08.12.2026', '',
    'Entlassbrief', 'Patient: Mustermann, Max, geb. 01.04.1970', '', 'Sehr geehrte Frau Kollegin,', 'wir berichten ueber den oben genannten Patienten, der sich vom 01.12.2026',
    'bis 08.12.2026 in unserer stationaeren Behandlung befand.', '', 'Diagnosen: Neu diagnostiziertes Kolonkarzinom, Erstdiagnose 12/2026.', 'Therapie: Vorstellung im Tumorboard, Operation geplant.',
    'Medikation bei Entlassung: Pantoprazol 40 mg 1-0-0, Metamizol 500 mg bei Bedarf.', 'Wir bitten um zeitnahe Wiedervorstellung und Kontrolle des Blutbildes.', '', 'Mit freundlichen kollegialen Gruessen', 'Dr. med. Hans Muster, Oberarzt'];
const DK_BRIEF_FACHARZT = ['Kardiologische Praxis Dr. Muster', 'Beispielallee 5, 12345 Beispielstadt', '', 'Beispielstadt, 05.12.2026', '', 'Befundbericht', 'Patientin: Musterfrau, Erika, geb. 12.08.1955', '',
    'Echokardiographie: normale systolische Funktion, keine relevanten Klappenvitien.', 'Empfehlung: Kontrolle in einem Jahr.', '', 'Mit freundlichen Gruessen', 'Dr. Muster'];
const DK_BRIEF_HEIM = ['Seniorenheim Am Beispielpark', 'Parkstrasse 2, 12345 Beispielstadt', '', 'Fax an Praxis Dr. Beispiel', 'Beispielstadt, 10.12.2026', '', 'EILT - Bitte um Rueckruf heute',
    'Bewohnerin: Beispiel, Berta, geb. 03.03.1938', '', 'Frau Beispiel ist seit heute Morgen verwirrt und trinkt kaum.', 'Wir bitten um einen Hausbesuch oder Rueckruf noch heute.', '', 'Wohnbereich 2, Pflegefachkraft M. Muster'];
const DK_BRIEF_WERBUNG = ['Musterversand Praxisbedarf', '', 'Nur diese Woche: 20 Prozent auf Untersuchungsliegen', 'Bestellen Sie jetzt unter www.example.org', '', 'Dieses Angebot richtet sich an Fachkreise.'];

/** Postfächer so eintragen, wie die Basis sie verteilt (Verbindung „postfaecher“). $datei = <verbindungen>/dokumente.json */
function dk_postfaecher(string $datei, array $faecher): void {
    $d = json_decode((string)@file_get_contents($datei), true) ?: [];
    $d['postfaecher'] = ['faecher' => array_map(fn($f) => $f + ['name' => $f['art'] === 'kim' ? 'KIM' : 'E-Mail', 'an' => true, 'alles' => false, 'protokoll' => $f['art'] === 'kim' ? 'pop3' : 'imap', 'port' => 993,
        'sicher' => 'tls', 'abdruck' => '', 'nutzer' => $f['adresse'] ?? '', 'ordner' => 'INBOX', 'passwort' => ''], $faecher)];
    file_put_contents($datei, json_encode($d));
}

/**
 * Feste Nummern im Verzeichnis der Praxis anlegen, wie die Basis es tut (Tests und Vorschau); danach liest das Modul sie nur. $eintraege: Felder von
 * Verzeichnis::speichern (name, fax, telefon, symbol, notiz …), ein vorhandener Name wird geändert.
 */
function dk_verzeichnis(string $ordner, array $eintraege): void {
    require_once dirname(__DIR__, 3) . '/core/php/Verzeichnis.php';
    $v = Praxisherz\Core\Verzeichnis::class;
    if (!is_dir($ordner)) mkdir($ordner, 0755, true);
    $v::$ordner = $ordner;
    $v::$nurLesen = false;
    $v::zuruecksetzen();
    $da = array_column($v::festWege(), 'rid', 'name');
    foreach ($eintraege as $e) $v::speichern((int)($da[$e['name']] ?? 0), $e + ['telefon' => '', 'fax' => '', 'email' => '', 'kim' => ''], 'fest', 'Test');
    $v::zuruecksetzen();
    putenv("PRAXISHERZ_PATIENTEN_ORDNER=$ordner");
}

/** PDF, wie sie nicht ungeprüft geöffnet werden soll: Skript beim Öffnen, eingebettete Datei $datei, Startbefehl, Formularfeld; $skript = false: nur die eingebettete Datei. */
function dk_boese_pdf(string $datei = 'daten.exe', bool $skript = true, string $text = 'Rechnung 2026-1187'): string {
    $strom = static fn(string $kopf, string $s): string => '<< ' . $kopf . ' /Length ' . strlen($s) . " >>\nstream\n$s\nendstream";
    $o = ['<< /Type /Catalog /Pages 2 0 R ' . ($skript ? '/OpenAction << /S /Java#53cript /JS (app.alert\(1\)) >> ' : '') . "/Names << /EmbeddedFiles << /Names [($datei) 6 0 R] >> >> /AcroForm << /Fields [8 0 R] >> >>",
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> /Annots [8 0 R' . ($skript ? ' 9 0 R' : '') . '] >>',
        $strom('', "BT /F1 18 Tf 60 760 Td ($text) Tj ET"), '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        "<< /Type /Filespec /F ($datei) /EF << /F 7 0 R >> >>", $strom('/Type /EmbeddedFile', '<x>eingebettet</x>'),
        '<< /Type /Annot /Subtype /Widget /FT /Tx /T (n) /V (Feldinhalt) /Rect [60 600 300 620] /DA (/F1 12 Tf 0 g) /P 3 0 R /AP << /N 10 0 R >> >>',
        $skript ? '<< /Type /Annot /Subtype /Link /Rect [60 750 300 780] /A << /S /Launch /F (cmd.exe) >> >>' : '<< >>',
        $strom('/Type /XObject /Subtype /Form /BBox [0 0 240 20] /Resources << /Font << /F1 5 0 R >> >>', 'BT /F1 12 Tf 2 5 Td (Feldinhalt) Tj ET')];
    $pdf = "%PDF-1.7\n"; $wo = [];
    foreach ($o as $i => $x) { $wo[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$x\nendobj\n"; }
    $start = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";
    foreach ($wo as $w) $pdf .= sprintf("%010d 00000 n \n", $w);
    return $pdf . 'trailer << /Size ' . (count($o) + 1) . " /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
}
