<?php
declare(strict_types=1);
namespace PraxisherzKasse;

use PHPMailer\PHPMailer\Exception as MailFehler;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Verschickt den Zahlungsbeleg als PDF – über SMTP oder über die Gmail-Schnittstelle.
 * Meldungen nennen nie Rohfehler des Mailservers (die könnten Adressen oder Zugangsdaten enthalten).
 */
class ReceiptMailer {
    private const BIBLIOTHEKEN = ['/usr/share/php/libphp-phpmailer/autoload.php', __DIR__ . '/vendor/phpmailer/autoload.php'];

    public function __construct(private Config $config) {}

    /** Bevorzugt das per apt gepflegte Paket, sonst die Kopie unter src/vendor/phpmailer. */
    public static function loadLibrary(): void {
        if (class_exists(PHPMailer::class, false)) return;
        foreach (self::BIBLIOTHEKEN as $datei) {
            if (!is_file($datei)) continue;
            require_once $datei;
            if (class_exists(PHPMailer::class)) return;
        }
        throw new Problem('PHPMailer ist nicht vorhanden (src/vendor/phpmailer). Bitte das Modul neu installieren oder aktualisieren.', 503);
    }

    private function wert(string $schluessel, mixed $vorgabe = null): mixed {
        return $this->config->get('mail', $schluessel, $vorgabe);
    }

    private function ueberGmail(): bool {
        return $this->wert('art', 'smtp') === 'gmail';
    }

    public function message(string $email, string $pdf, string $reference): PHPMailer {
        return $this->aufbauen($email, 'Ihr Zahlungsbeleg', "Guten Tag,\n\nim Anhang finden Sie Ihren Zahlungsbeleg als PDF-Datei.", $pdf, 'Zahlungsbeleg-' . preg_replace('/[^A-Za-z0-9_-]/', '', $reference) . '.pdf');
    }

    public static function rechnungsDatei(string $nummer, string $endung): string {
        return 'Rechnung-' . preg_replace('/[^A-Za-z0-9_-]/', '', $nummer) . '.' . $endung;
    }

    /** Rechnung als verschlüsseltes PDF oder als ZIP-Datei mit Passwort, Text aus Praxis → Texte und Signatur; $hinweis sagt, wie der Patient zum Passwort kommt (nie das Passwort selbst). */
    public function invoiceMessage(string $email, string $anhang, string $nummer, string $hinweis, bool $zip = false): PHPMailer {
        $t = Suite::modul()->festerText('rechnung_mail', ['passwort' => $hinweis, 'anhang' => $zip
            ? 'Sie steckt in einer ZIP-Datei mit Passwort. Nach dem Entpacken können Sie die Rechnung (PDF) wie gewohnt öffnen, speichern und weitergeben. Öffnet Ihr Gerät die ZIP-Datei nicht, hilft ein Entpackprogramm, das ZIP-Dateien mit AES-Verschlüsselung unterstützt.'
            : 'Zum Schutz Ihrer Daten ist die PDF-Datei mit einem Passwort verschlüsselt.']);
        return $this->aufbauen($email, $t['betreff'], $t['text'], $anhang, self::rechnungsDatei($nummer, $zip ? 'zip' : 'pdf'), $zip ? 'application/zip' : 'application/pdf');
    }

    /** Unter jedem Text steht die Signatur der Praxis (Praxis → Texte und Signatur). */
    private function aufbauen(string $email, string $betreff, string $text, string $pdf, string $dateiname, string $art = 'application/pdf'): PHPMailer {
        if (!$this->wert('enabled', false)) throw new Problem('Der E-Mail-Versand ist noch nicht eingerichtet (Einstellungen → E-Mail-Versand).', 409);
        self::loadLibrary();
        $gueltig = filter_var($email, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $email);
        if (!$gueltig) throw new Problem('Diese E-Mail-Adresse ist ungültig.');

        $nachricht = new PHPMailer(true);
        if (!$this->ueberGmail()) $this->smtpEinstellen($nachricht);
        $absender = (string)$this->wert('from_name', '');
        $nachricht->CharSet = 'UTF-8';
        $nachricht->setFrom($this->wert('from_address'), $absender);
        $nachricht->addAddress($email);
        $nachricht->Subject = $betreff;
        $nachricht->Body = str_replace("\n", "\r\n", $text . "\n\n" . Suite::modul()->signatur());
        $nachricht->addStringAttachment($pdf, $dateiname, 'base64', $art);
        return $nachricht;
    }

    private function smtpEinstellen(PHPMailer $m): void {
        $benutzer = (string)$this->wert('username', '');
        $m->isSMTP();
        $m->Host = $this->wert('host');
        $m->Port = $this->wert('port');
        $m->SMTPAuth = $benutzer !== '';
        $m->Username = $benutzer;
        $m->Password = $this->wert('password', '');
        // smtps = TLS ab dem ersten Byte, sonst STARTTLS
        $m->SMTPSecure = $this->wert('encryption') === 'smtps' ? 'ssl' : 'tls';
        $m->SMTPOptions = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]];
        $m->SMTPDebug = 0;
        $m->Timeout = 15;
        $m->getSMTPInstance()->Timelimit = 20;
    }

    /** Gmail: PHPMailer baut nur die MIME-Nachricht, gesendet wird über die Gmail-API mit frischem Zugriffstoken. */
    private function sendGmail(PHPMailer $mail): void {
        $mail->preSend();
        $roh = rtrim(strtr(base64_encode($mail->getSentMIMEMessage()), '+/', '-_'), '=');
        $anmeldung = http_build_query([
            'client_id' => $this->wert('client_id'),
            'client_secret' => $this->wert('client_secret'),
            'refresh_token' => $this->wert('refresh_token'),
            'grant_type' => 'refresh_token',
        ]);
        $antwort = $this->googlePost('https://oauth2.googleapis.com/token', $anmeldung, ['Content-Type: application/x-www-form-urlencoded']);
        $zugriff = $antwort['access_token'] ?? null;
        if (!is_string($zugriff) || $zugriff === '') {
            throw new Problem('Google hat die Anmeldung der Gmail-Verbindung abgelehnt. Bitte neu anmelden (Einrichtung → Verbindungen → E-Mail).', 502);
        }
        $this->googlePost('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', json_encode(['raw' => $roh], JSON_THROW_ON_ERROR),
            ['Authorization: Bearer ' . $zugriff, 'Content-Type: application/json']);
    }

    protected function googlePost(string $url, string $body, array $headers): array {
        $verbindung = curl_init($url);
        curl_setopt_array($verbindung, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ]);
        $inhalt = curl_exec($verbindung);
        $status = (int)curl_getinfo($verbindung, CURLINFO_RESPONSE_CODE);
        unset($verbindung);
        if ($inhalt === false || $status < 200 || $status > 299) {
            throw new Problem("Gmail hat den Versand nicht bestätigt (HTTP $status). Bitte die Verbindung prüfen (Einrichtung → Verbindungen → E-Mail), bevor Sie erneut senden.", 502);
        }
        $daten = json_decode((string)$inhalt, true);
        return is_array($daten) ? $daten : [];
    }

    public function send(string $email, string $pdf, string $reference): void {
        $this->abschicken(fn(): PHPMailer => $this->message($email, $pdf, $reference));
    }

    public function sendInvoice(string $email, string $anhang, string $nummer, string $hinweis, bool $zip = false): void {
        $this->abschicken(fn(): PHPMailer => $this->invoiceMessage($email, $anhang, $nummer, $hinweis, $zip));
    }

    private function abschicken(\Closure $bauen): void {
        try {
            $nachricht = $bauen();
            if ($this->ueberGmail()) {
                $this->sendGmail($nachricht);
            } else {
                $nachricht->send();
            }
        } catch (MailFehler) {
            throw new Problem('Der Mailserver hat den Versand nicht bestätigt. Bitte SMTP-Einstellungen und Empfängeradresse prüfen, bevor Sie erneut senden.', 502);
        }
    }
}
