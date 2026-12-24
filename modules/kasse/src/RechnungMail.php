<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Rechnung (Original-PDF aus T2med) als verschlüsseltes PDF per E-Mail (Einstellungen → Rechnungsversand).
 * Das Passwort geht auf einem zweiten Weg per SMS (zufällig, je Versand neu) oder ist das Geburtsdatum des Patienten (TTMMJJJJ).
 * Verschlüsselt wird mit qpdf (AES-256); das Passwort steht nie auf der Befehlszeile, in der Datenbank oder im Protokoll.
 */
final class RechnungMail {
    /** Zeichen des SMS-Passworts: ohne leicht verwechselbare (0/o, 1/l/i). */
    public const ZEICHEN = 'abcdefghjkmnpqrstuvwxyz23456789';
    public const LAENGE = 12;
    public const WEGE = ['sms' => 'Zufälliges Passwort per SMS (zweiter Weg, empfohlen)', 'birthdate' => 'Geburtsdatum des Patienten, TTMMJJJJ (schützt nicht vor Personen, die es kennen)'];
    public const FORMEN = ['pdf' => 'Verschlüsseltes PDF (Passwort bei jedem Öffnen)', 'zip' => 'Passwortgeschützte ZIP-Datei (das PDF darin ist frei und lässt sich weiterleiten)'];
    private const PAUSE = 60;

    /** @param \Closure(string,string):void $sms verschickt eine SMS (wirft bei Fehler) @param \Closure():bool $smsBereit */
    public function __construct(private Config $config, private Database $db, private ReceiptMailer $mailer, private \Closure $sms, private \Closure $smsBereit) {}

    public function enabled(): bool { return (bool)$this->config->get('mail', 'enabled', false) && (bool)$this->config->get('versand', 'email', false); }
    public function weg(): string { return $this->config->get('versand', 'passwort', 'sms') === 'birthdate' ? 'birthdate' : 'sms'; }
    /** Weg des Passworts für einen Patienten: sein eigener Wunsch (aus Fragebogen oder Unterschriftenpad), sonst die Einstellung. */
    public function wegFuer(string $wunsch): string { return isset(self::WEGE[$wunsch]) ? $wunsch : $this->weg(); }
    public function form(): string { return $this->config->get('versand', 'form', 'pdf') === 'zip' ? 'zip' : 'pdf'; }
    public function smsBereit(): bool {
        if ($this->smsMerken && $this->smsStand !== null) return $this->smsStand;
        try { $stand = (bool)($this->smsBereit)(); } catch (\Throwable) { $stand = false; }
        if ($this->smsMerken) $this->smsStand = $stand;
        return $stand;
    }
    private bool $smsMerken = false;
    private ?bool $smsStand = null;
    /** Für eine Liste: die Basis nur einmal fragen, ob SMS bereit ist (sonst je Rechnung); danach wieder jedes Mal. */
    public function mitSmsStand(callable $f): mixed {
        $this->smsMerken = true; $this->smsStand = null;
        try { return $f(); } finally { $this->smsMerken = false; $this->smsStand = null; }
    }
    private function live(): bool { return $this->config->get('sumup', 'mode') === 'live'; }

    public static function passwort(): string {
        $p = '';
        for ($i = 0; $i < self::LAENGE; $i++) $p .= self::ZEICHEN[random_int(0, strlen(self::ZEICHEN) - 1)];
        return $p;
    }

    /** Geburtsdatum (JJJJ-MM-TT) als Passwort TTMMJJJJ. */
    public static function geburtPasswort(string $iso): string {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m)) throw new Problem('Das Geburtsdatum des Patienten fehlt auf der Rechnung; es kann nicht als Passwort dienen.', 409);
        return $m[3] . $m[2] . $m[1];
    }

    /** Handynummer in der Form +491701234567 (deutsche Nummern mit 0 am Anfang werden ergänzt); '' wenn unbrauchbar. */
    public static function handy(string $roh): string {
        $n = preg_replace('/[\s\/().-]/', '', trim($roh)) ?? '';
        if (str_starts_with($n, '00')) $n = '+' . substr($n, 2);
        elseif (str_starts_with($n, '0')) $n = '+49' . substr($n, 1);
        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $n) ? $n : '';
    }

    /** Sieht die Nummer nach einem Handy aus (deutsche Mobilvorwahlen 015x/016x/017x; Ausland wird nicht beurteilt)? */
    public static function mobil(string $nummer): bool {
        $n = self::handy($nummer);
        return $n !== '' && (!str_starts_with($n, '+49') || preg_match('/^\+491[567]/', $n) === 1);
    }

    /** PDF mit Passwort verschlüsseln (AES-256). Ein vorhandener Rechteschutz ohne Kennwort (T2med) wird dabei ersetzt. */
    public static function verschluesseln(string $pdf, string $passwort): string {
        if (!str_starts_with($pdf, '%PDF-')) throw new Problem('Die Rechnung liegt nicht als PDF vor.', 409);
        if ($passwort === '' || preg_match('/[\x00-\x1f\x7f]/', $passwort)) throw new Problem('Ungültiges Passwort für das PDF.', 500);
        $qpdf = null;
        foreach (['/usr/bin/qpdf', '/usr/local/bin/qpdf', '/opt/homebrew/bin/qpdf'] as $pfad) if (is_executable($pfad)) { $qpdf = $pfad; break; }
        if ($qpdf === null) throw new Problem('qpdf für die Verschlüsselung fehlt. Bitte das Modul unter Einrichtung → Module neu installieren.', 503);
        // Beide Dateien mit der Endung .pdf: Etwas anderes darf qpdf unter Ubuntu 26.04 (AppArmor) nicht anfassen.
        $ein = Command::pdfDatei('ks-rm-');
        $aus = substr($ein, 0, -4) . '-aus.pdf';
        try {
            if (file_put_contents($ein, $pdf) !== strlen($pdf)) throw new Problem('Die Rechnung ließ sich nicht vorbereiten.', 500);
            // Argumente über die Standardeingabe (qpdf @-): Das Passwort erscheint so nicht in der Prozessliste.
            $argumente = implode("\n", ['--warning-exit-0', '--encrypt', '--user-password=' . $passwort, '--owner-password=' . bin2hex(random_bytes(16)), '--bits=256', '--', $ein, $aus]) . "\n";
            $ergebnis = Command::run([$qpdf, '@-'], $argumente, 30, 8388608, true);
            $fertig = in_array($ergebnis['code'], [0, 3], true) ? (string)@file_get_contents($aus) : '';
            if (!str_starts_with($fertig, '%PDF-') || !str_contains($fertig, '/Encrypt')) throw new Problem('Die Rechnung ließ sich nicht verschlüsseln. Es wurde nichts verschickt.', 502);
            return $fertig;
        } finally {
            @unlink($ein);
            @unlink($aus);
        }
    }

    /**
     * PDF in eine ZIP-Datei mit Passwort legen (AES-256). Das PDF darin trägt kein Passwort (ein Rechteschutz aus T2med wird entfernt),
     * damit der Patient es nach dem Entpacken weitergeben kann, z. B. an seine Versicherung.
     */
    public static function zip(string $pdf, string $dateiname, string $passwort): string {
        if (!str_starts_with($pdf, '%PDF-')) throw new Problem('Die Rechnung liegt nicht als PDF vor.', 409);
        if ($passwort === '' || preg_match('/[\x00-\x1f\x7f]/', $passwort)) throw new Problem('Ungültiges Passwort für die ZIP-Datei.', 500);
        if (!class_exists(\ZipArchive::class) || !defined('ZipArchive::EM_AES_256')) throw new Problem('Für ZIP-Dateien mit Passwort fehlt die PHP-Erweiterung zip. Bitte das Modul unter Einrichtung → Module neu installieren.', 503);
        $datei = tempnam(sys_get_temp_dir(), 'ks-rz-');
        if ($datei === false) throw new Problem('Die Rechnung ließ sich nicht vorbereiten.', 500);
        try {
            chmod($datei, 0600);
            $zip = new \ZipArchive();
            if ($zip->open($datei, \ZipArchive::OVERWRITE) !== true) throw new Problem('Die ZIP-Datei ließ sich nicht anlegen. Es wurde nichts verschickt.', 502);
            $ok = $zip->addFromString($dateiname, self::ohneSchutz($pdf)) && $zip->setEncryptionName($dateiname, \ZipArchive::EM_AES_256, $passwort);
            $ok = $zip->close() && $ok;
            $fertig = $ok ? (string)@file_get_contents($datei) : '';
            if (!str_starts_with($fertig, "PK")) throw new Problem('Die ZIP-Datei ließ sich nicht verschlüsseln. Es wurde nichts verschickt.', 502);
            return $fertig;
        } finally {
            @unlink($datei);
        }
    }

    /** Rechteschutz ohne Kennwort (T2med) entfernen; gelingt das nicht, bleibt das PDF, wie es ist. */
    private static function ohneSchutz(string $pdf): string {
        $qpdf = null;
        foreach (['/usr/bin/qpdf', '/usr/local/bin/qpdf', '/opt/homebrew/bin/qpdf'] as $pfad) if (is_executable($pfad)) { $qpdf = $pfad; break; }
        if ($qpdf === null) return $pdf;
        $ein = $ziel = '';
        try {
            $ein = Command::pdfDatei('ks-rm-');
            $ziel = substr($ein, 0, -4) . '-aus.pdf';
            file_put_contents($ein, $pdf);
            $e = Command::run([$qpdf, '--decrypt', '--warning-exit-0', $ein, $ziel], '', 30);
            $aus = in_array($e['code'], [0, 3], true) ? (string)@file_get_contents($ziel) : '';
            return str_starts_with($aus, '%PDF-') ? $aus : $pdf;
        } catch (\Throwable) {
            return $pdf;
        } finally {
            if ($ein !== '') { @unlink($ein); @unlink($ziel); }
        }
    }

    public static function state(array $row): array {
        return ['status' => (string)($row['mail_status'] ?? ''), 'sent_at' => isset($row['mail_sent_at']) ? (int)$row['mail_sent_at'] : null, 'weg' => (string)($row['mail_weg'] ?? '')];
    }

    private function praxis(): string {
        $name = trim((string)$this->config->get('mail', 'from_name', ''));
        return $name !== '' ? $name : (trim((string)$this->config->get('practice', 'name', '')) ?: 'Ihre Praxis');
    }

    /** Vor dem Versand prüfen, ob Adresse und (bei SMS) Handynummer reichen; liefert den Grund oder ''. */
    public function hindernis(array $row, string $email, string $handy, string $wunsch = ''): string {
        if (!$this->enabled()) return 'Der Versand per E-Mail ist nicht eingeschaltet (Einstellungen → Rechnungsversand).';
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n]/', $email)) return 'E-Mail-Adresse fehlt oder ist ungültig.';
        if ($row['pdf'] === null || !str_starts_with((string)$row['pdf'], '%PDF-')) return 'Original-PDF liegt nicht mehr vor (in T2med erneut auf „vKasse“ drucken).';
        if ($this->wegFuer($wunsch) === 'birthdate') return preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$row['patient_birthdate']) ? '' : 'Geburtsdatum fehlt auf der Rechnung.';
        if (!self::mobil($handy)) return 'Handynummer für das Passwort per SMS fehlt oder ist ungültig.';
        if ($this->live() && !$this->smsBereit()) return 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).';
        return '';
    }

    /**
     * Rechnung verschlüsselt mailen. Reihenfolge: verschlüsseln, E-Mail übergeben, dann das Passwort per SMS.
     * Im Testmodus der Kasse wird verschlüsselt, aber nichts verschickt.
     */
    public function send(string $inboxId, string $email, string $handy = '', string $wunsch = '', bool $nochmal = false, int $seit = 0): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $inboxId)) throw new Problem('Ungültige Rechnung.', 422);
        $email = trim($email);
        return $this->db->locked('rechnung-mail-' . $inboxId, function () use ($inboxId, $email, $handy, $wunsch, $nochmal, $seit): array {
            $row = $this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$inboxId]);
            if (!$row) throw new Problem('Diese Rechnung gibt es nicht (mehr).', 404);
            if ($this->db->one("SELECT 1 AS x FROM payments WHERE (inbox_id=? OR t2med_invoice=?) AND payment_status IN ('starting','pending','unknown','cancel_requested','successful') AND storno_at IS NULL AND created_at < CAST(? AS INTEGER) LIMIT 1", [$inboxId, $row['invoice_number'], Versand::zahlungVor($seit)]))
                throw new Problem('Diese Rechnung ist bezahlt oder wird gerade kassiert und wird nicht mehr verschickt.', 409);
            if (($row['mail_status'] ?? '') === 'sent' && !$nochmal) throw new Problem('Diese Rechnung wurde bereits per E-Mail gesendet. Ein zweiter Versand geht nur nach Rückfrage.', 409);
            $grund = $this->hindernis($row, $email, $handy, $wunsch);
            if ($grund !== '') throw new Problem($grund, 422);
            if ($row['mail_sent_at'] !== null && (int)$row['mail_sent_at'] > time() - self::PAUSE) throw new Problem('Diese Rechnung wurde gerade eben per E-Mail verschickt. Bitte eine Minute warten, bevor Sie erneut senden.', 409);
            $weg = $this->wegFuer($wunsch);
            $passwort = $weg === 'birthdate' ? self::geburtPasswort((string)$row['patient_birthdate']) : self::passwort();
            $nummer = (string)$row['invoice_number'];
            $alsZip = $this->form() === 'zip';
            $anhang = $alsZip ? self::zip((string)$row['pdf'], ReceiptMailer::rechnungsDatei($nummer, 'pdf'), $passwort) : self::verschluesseln((string)$row['pdf'], $passwort);
            if (!$this->live()) {
                $this->db->query("UPDATE invoice_inbox SET mail_status='simulated',mail_sent_at=?,mail_weg=? WHERE id=?", [time(), $weg, $inboxId]);
                return ['status' => 'simulated', 'weg' => $weg, 'message' => 'Testmodus: Rechnung ' . $nummer . ' wurde verschlüsselt, aber nicht verschickt (keine E-Mail, keine SMS).'];
            }
            $hinweis = $weg === 'birthdate'
                ? 'Das Passwort ist Ihr Geburtsdatum mit acht Ziffern ohne Punkte (TTMMJJJJ; Beispiel: 5. März 1970 = 05031970).'
                : 'Das Passwort erhalten Sie getrennt per SMS auf Ihr Handy.';
            try {
                $this->mailer->sendInvoice($email, $anhang, $nummer, $hinweis, $alsZip);
            } catch (Problem $fehler) {
                $this->db->query("UPDATE invoice_inbox SET mail_status='unknown',mail_sent_at=?,mail_weg=? WHERE id=?", [time(), $weg, $inboxId]);
                throw new Problem('Rechnung ' . $nummer . ': ' . $fehler->getMessage(), 502);
            }
            $this->db->query("UPDATE invoice_inbox SET mail_status='sent',mail_sent_at=?,mail_weg=? WHERE id=?", [time(), $weg, $inboxId]);
            $text = 'Rechnung ' . $nummer . ' wurde verschlüsselt per E-Mail verschickt.';
            if ($weg === 'birthdate') return ['status' => 'sent', 'weg' => $weg, 'message' => $text . ' Passwort: Geburtsdatum des Patienten (TTMMJJJJ).'];
            try {
                ($this->sms)(self::handy($handy), $this->praxis() . ': Das Passwort für Ihre Rechnung per E-Mail lautet ' . $passwort);
            } catch (\Throwable $fehler) {
                $this->db->query("UPDATE invoice_inbox SET mail_status='unknown' WHERE id=?", [$inboxId]);
                $warum = $fehler instanceof Problem || $fehler instanceof \InvalidArgumentException || $fehler instanceof \RuntimeException ? ' (' . mb_substr($fehler->getMessage(), 0, 160) . ')' : '';
                return ['status' => 'unknown', 'weg' => $weg, 'message' => 'Rechnung ' . $nummer . ': Die E-Mail ist verschickt, aber die SMS mit dem Passwort nicht' . $warum
                    . '. Bitte in einer Minute erneut senden; der Patient bekommt dann eine neue E-Mail mit neuem Passwort.'];
            }
            return ['status' => 'sent', 'weg' => $weg, 'message' => $text . ' Das Passwort geht per SMS an den Patienten.'];
        });
    }
}
