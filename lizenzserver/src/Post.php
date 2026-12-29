<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * E-Mails des Lizenzservers: über ein eigenes Postfach (SMTP mit PHP-cURL, Zertifikat wird geprüft) oder über mail() des Webspace.
 * Der Betreff ist immer ein fester Text, der Empfänger genau eine geprüfte Adresse, der Text Base64. So lässt sich keine Kopfzeile einschleusen.
 * Fehlermeldungen nennen nie Adresse, Benutzername oder Passwort.
 */
final class Post {
    public function __construct(private array $post) {}

    /** Eine einzelne, einfache Adresse */
    public static function adresse(string $a): bool {
        return strlen($a) <= 200 && preg_match('/^[A-Za-z0-9._+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/D', $a) === 1 && filter_var($a, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function smtpGeht(): bool { return in_array('smtps', curl_version()['protocols'], true); }

    /** Einstellungen aus der Verwaltung prüfen. @throws Fehler */
    public static function pruefen(mixed $p): array {
        if (!is_array($p) || array_diff_key($p, array_flip(['herausgeber', 'absender', 'antwort', 'weg', 'host', 'port', 'nutzer', 'passwort']))) throw new Fehler('Unbekannte Einstellung für E-Mails.');
        foreach (['herausgeber' => 'Ihre Adresse', 'absender' => 'Absender'] as $k => $titel) if (!self::adresse((string)($p[$k] ?? ''))) throw new Fehler("„{$titel}“ ist keine gültige E-Mail-Adresse.");
        if (($p['antwort'] ?? '') !== '' && !self::adresse((string)$p['antwort'])) throw new Fehler('„Antworten an“ ist keine gültige E-Mail-Adresse.');
        if (!in_array($p['weg'] ?? '', ['smtp', 'mail'], true)) throw new Fehler('Bitte wählen, wie E-Mails verschickt werden.');
        if ($p['weg'] === 'smtp') {
            if (!preg_match('/^[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/D', (string)($p['host'] ?? ''))) throw new Fehler('Bitte den Postausgangsserver eintragen, zum Beispiel smtp.example.org.');
            if (!in_array($p['port'] ?? 0, [465, 587], true)) throw new Fehler('Bitte Port 465 oder 587 wählen.');
            foreach (['nutzer' => 'den Benutzernamen', 'passwort' => 'das Passwort'] as $k => $was) if (!is_string($p[$k] ?? null) || $p[$k] === '' || strlen($p[$k]) > 200 || preg_match('/[\x00-\x1f\x7f]/', $p[$k])) throw new Fehler("Bitte $was des Postfachs eintragen.");
        }
        return $p;
    }

    public function bereit(): bool { return !empty($this->post['herausgeber']) && !empty($this->post['weg']); }

    public function anHerausgeber(string $betreff, string $text): void { $this->senden((string)($this->post['herausgeber'] ?? ''), $betreff, $text, false); }

    public function anPraxis(string $an, string $betreff, string $text): void { $this->senden($an, $betreff, $text, true); }

    /** @throws Fehler */
    private function senden(string $an, string $betreff, string $text, bool $praxis): void {
        if (!$this->bereit()) throw new Fehler('E-Mails sind noch nicht eingerichtet. Bitte zuerst unter Einstellungen → E-Mail eintragen.');
        if (!self::adresse($an)) throw new Fehler('Die E-Mail-Adresse des Empfängers ist ungültig.');
        $von = (string)$this->post['absender'];
        $kopf = ['Date' => date('r'), 'From' => 'Praxisherz <' . $von . '>', 'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . substr($von, strrpos($von, '@') + 1) . '>', 'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=utf-8', 'Content-Transfer-Encoding' => 'base64', 'Auto-Submitted' => 'auto-generated'];
        if ($praxis && !empty($this->post['antwort'])) $kopf['Reply-To'] = (string)$this->post['antwort'];
        $betreff = '=?UTF-8?B?' . base64_encode($betreff) . '?=';
        $inhalt = chunk_split(base64_encode(str_replace("\n", "\r\n", $text)), 76, "\r\n");
        if ($this->post['weg'] === 'mail') {
            if (!@mail($an, $betreff, $inhalt, $kopf, '-f' . $von)) throw new Fehler('Der Webspace hat die E-Mail nicht angenommen. Bitte unter Einstellungen → E-Mail ein Postfach (SMTP) eintragen.');
            return;
        }
        $roh = 'To: <' . $an . ">\r\nSubject: " . $betreff . "\r\n";
        foreach ($kopf as $k => $w) $roh .= $k . ': ' . $w . "\r\n";
        $this->smtp($von, $an, $roh . "\r\n" . $inhalt);
    }

    private function smtp(string $von, string $an, string $roh): void {
        $port = (int)$this->post['port'];
        // Anderer Server ohne TLS nur in Tests
        $test = getenv('LIZENZSERVER_TEST') ? (string)getenv('LIZENZSERVER_SMTP') : '';
        $strom = fopen('php://temp', 'r+');
        fwrite($strom, $roh);
        rewind($strom);
        $c = curl_init();
        curl_setopt_array($c, [CURLOPT_URL => $test !== '' ? $test : ($port === 465 ? 'smtps' : 'smtp') . '://' . $this->post['host'] . ':' . $port, CURLOPT_USE_SSL => $test !== '' ? CURLUSESSL_NONE : CURLUSESSL_ALL,
            CURLOPT_USERNAME => (string)$this->post['nutzer'], CURLOPT_PASSWORD => (string)$this->post['passwort'], CURLOPT_MAIL_FROM => '<' . $von . '>', CURLOPT_MAIL_RCPT => ['<' . $an . '>'],
            CURLOPT_UPLOAD => true, CURLOPT_INFILE => $strom, CURLOPT_INFILESIZE => strlen($roh), CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15, CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        $ok = curl_exec($c) !== false;
        $nr = curl_errno($c);
        fclose($strom);
        if ($ok) return;
        throw new Fehler('Die E-Mail ging nicht heraus: ' . match ($nr) {       // Nummern von cURL; PHP kennt nicht für jede einen Namen
            67 => 'Benutzername oder Passwort des Postfachs stimmen nicht.',
            6, 7 => 'Der Postausgangsserver ist nicht erreichbar. Bitte Name und Port prüfen.',
            28 => 'Der Postausgangsserver antwortet nicht.',
            35, 60, 64 => 'Die verschlüsselte Verbindung kam nicht zustande. Bitte Name und Port prüfen.',
            1 => 'Der Webspace kann kein SMTP. Bitte „Über den Webspace“ wählen.',
            default => 'Der Postausgangsserver hat sie abgelehnt (Fehler ' . $nr . ').',
        });
    }

    // ---- Texte

    private static function tag(int $t): string { return (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y'); }

    /** $adresse: nur aus der Einrichtung, nie aus der Anfrage */
    public function neueAnfrage(array $z, string $adresse): void {
        $this->anHerausgeber('Praxisherz: neue Anfrage (Nr. ' . $z['nr'] . ')', "Eine Praxis bittet um Freischaltung.\n\n"
            . ($adresse !== '' ? "Anfrage ansehen: $adresse/verwaltung/freischaltungen\nDer Link schaltet nichts frei. Das geht nur nach der Anmeldung.\n"
                : "Bitte in der Verwaltung des Lizenzservers unter „Freischaltungen“ ansehen. (Ein Link fehlt, weil die Adresse des Lizenzservers nicht eingerichtet ist.)\n")
            . "\nWas die Praxis angegeben hat, noch nicht geprüft. Bitte öffnen Sie keine Links darin:\n\n"
            . "Praxis: {$z['praxis']}\nAnschrift: {$z['anschrift']}\nName: {$z['name']}\nAufgabe: {$z['aufgabe']}\n"
            . "Bestätigt: Die Praxis gehört Ärztinnen und Ärzten, die dort selbst arbeiten, oder einer Kommune. Kein Investor ist beteiligt.\n");
    }

    public function code(string $an, string $code, int $bis): void {
        $this->anPraxis($an, 'Praxisherz: Ihr Freischaltcode', "Guten Tag,\n\nIhre Praxis ist freigeschaltet. Ihr Code:\n\n$code\n\nSo geht es weiter:\n1. Praxisherz öffnen, an demselben Server, von dem die Anfrage kam.\n"
            . "2. Einrichtung → Verbindungen → Freischaltung und Forum.\n3. Den Code eintragen und auf „Laden“ klicken.\n\nDer Code gilt bis " . self::tag($bis) . " und nur einmal. Bitte geben Sie ihn nicht weiter.\nSie haben nichts angefragt? Dann löschen Sie diese E-Mail bitte.\n");
    }

    public function ablehnung(string $an, string $grund): void {
        $this->anPraxis($an, 'Praxisherz: Ihre Anfrage', "Guten Tag,\n\nwir können Ihre Praxis nicht freischalten.\nBegründung: $grund\n\nHaben sich Ihre Angaben geändert, können Sie in Praxisherz neu anfragen. Ihre Angaben löschen wir nach "
            . Freischaltungen::LOESCHEN['abgelehnt'] . " Tagen.\n");
    }

    public function beendet(string $an): void {
        $this->anPraxis($an, 'Praxisherz: Ihre Freischaltung endet', "Guten Tag,\n\nIhre Freischaltung ist beendet. Was Sie schon geladen haben, bleibt und läuft weiter. Über die Freischaltung bekommen Sie keine neuen Fassungen mehr.\n\nIhre Angaben löschen wir nach "
            . Freischaltungen::LOESCHEN['beendet'] . " Tagen.\n");
    }

    /** @param int $bis Ende der Frist @param string $abstand „einmal im Jahr“, „alle 3 Jahre“ */
    public function erinnerung(array $z, int $bis, string $abstand): void {
        $this->anPraxis($z['email'], 'Praxisherz: Bitte Ihre Angaben bestätigen', "Guten Tag,\n\n$abstand bitten wir Sie zu bestätigen, dass Ihre Angaben noch stimmen. Das ist ein Klick:\nEinrichtung → Verbindungen → Freischaltung und Forum → „Alles stimmt noch“.\n\n"
            . ($bis > time() ? 'Ohne Bestätigung bekommen Sie nach dem ' . self::tag($bis) . ' keine neuen Fassungen.' : 'Bis dahin bekommen Sie keine neuen Fassungen.') . " Was Sie geladen haben, läuft weiter.\nBleibt die Bestätigung danach ein Jahr aus, endet Ihre Freischaltung.\n");
    }
}
