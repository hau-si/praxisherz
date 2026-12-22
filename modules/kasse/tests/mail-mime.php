<?php
declare(strict_types=1);
// E-Mail mit Zahlungsbeleg nur als MIME-Text aufbauen (preSend), ohne Verbindung zu einem Mailserver.
require __DIR__ . '/kassen-hilfe.php';
use PraxisherzKasse\{Config, ReceiptMailer, ReceiptPdf, Suite};
Suite::$helper = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';   // Signatur der Praxis aus der Modulhilfe

$beleg = ReceiptPdf::convert('<svg xmlns="http://www.w3.org/2000/svg" width="320" height="90"><text x="10" y="50">BELEG 23,40 EUR</text></svg>');
pruefe(str_starts_with($beleg, '%PDF-'), 'Testbeleg ist kein PDF');

foreach (['starttls' => ['tls', 587], 'smtps' => ['ssl', 465]] as $verfahren => [$erwartet, $port]) {
    $werte = testwerte(testordner('mail'), ['mail' => ['enabled' => true, 'host' => 'mail.example.org', 'port' => $port, 'encryption' => $verfahren,
        'username' => 'kasse-konto', 'password' => 'geheim-7f3a', 'from_address' => 'empfang@example.org', 'from_name' => 'Praxis Dr. Beispiel']]);
    $nachricht = (new ReceiptMailer(new Config($werte)))->message('max.mustermann@example.org', $beleg, 'POS-4711/ä');
    pruefe($nachricht->preSend(), 'MIME konnte nicht erzeugt werden (' . $verfahren . ')');
    $mime = $nachricht->getSentMIMEMessage();
    pruefe((bool)preg_match('/^From: .*Praxis Dr\. Beispiel.*<empfang@example\.org>/m', $mime), "Absender fehlt ($verfahren)");
    foreach (['To: max.mustermann@example.org', 'Subject: Ihr Zahlungsbeleg',
        'Content-Type: application/pdf', 'Zahlungsbeleg-POS-4711.pdf'] as $teil) {
        pruefe(str_contains($mime, $teil), "Teil fehlt in der Nachricht ($verfahren): $teil");
    }
    // Der Anhang kommt Byte für Byte an; Zugangsdaten stehen nirgends in der Nachricht.
    pruefe(str_contains((string)preg_replace('/\s+/', '', $mime), base64_encode($beleg)), 'PDF-Anhang verändert');
    pruefe(!str_contains($mime, 'geheim-7f3a') && !str_contains($mime, 'kasse-konto'), 'SMTP-Zugangsdaten in der Nachricht');
    pruefe($nachricht->SMTPSecure === $erwartet, "Verschlüsselung $verfahren nicht als $erwartet gesetzt");
    $tls = $nachricht->SMTPOptions['ssl'] ?? [];
    pruefe(($tls['verify_peer'] ?? false) === true && ($tls['allow_self_signed'] ?? true) === false, 'Zertifikatsprüfung abgeschaltet');
}
echo "OK: Empfänger, Absender, Betreff, Dateiname, unveränderter PDF-Anhang, STARTTLS/SMTPS mit Zertifikatsprüfung; nichts versendet.\n";
