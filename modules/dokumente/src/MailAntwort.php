<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Antwort per E-Mail an den Absender eines Dokuments („Antworten“, Weg E-Mail): an die Adresse, von der es kam, sonst an die aus dem Verzeichnis. Nur getippter Text
 * mit Signatur, nie das Dokument oder ein Anhang, denn E-Mails sind nicht verschlüsselt; der Betreff ist immer neutral. Gesendet wird über den Nachrichten-Ausgang
 * der Basis, mit „Rückgängig“ und Stand. Nachrichten auf der Seite „E-Mails“ haben ihr eigenes Antwortfeld (Mailarchiv::antworten).
 */
final class MailAntwort {
    public const TEXT_MAX = 5000;
    private const WARTEN = 86400;                 // ohne Rückmeldung des Ausgangs gilt der Stand danach als unklar

    /** Empfänger: adresse, name ('' = unbekannt), hinterlegt (steht im Verzeichnis, bei einer Einrichtung oder beim Patienten des Dokuments). null = dieser Weg geht nicht. */
    public static function an(array $d, ?array $kontakt): ?array {
        if (in_array($d['quelle'], ['mail', 'scan', 'foto', 'upload'], true)) return null;
        $adresse = '';
        if ($d['quelle'] === 'email') {
            $adresse = Faxen::adresse((string)$d['herkunft']);
            if ($adresse !== '' && Wissen::sammelt($d, '', $adresse)) $adresse = '';          // Scanner, Faxdienst, „noreply“, eigenes Postfach
        }
        $fest = Faxen::adresse((string)($kontakt['email'] ?? ''));
        if ($adresse === '') $adresse = $fest;
        if ($adresse === '' || str_ends_with($adresse, '.kim.telematik') || !filter_var($adresse, FILTER_VALIDATE_EMAIL)) return null;
        $hinterlegt = $kontakt !== null;
        if (!$hinterlegt && $d['p_nachname'] !== '') {
            $e = Patientenpost::zentral(['nachname' => (string)$d['p_nachname'], 'vorname' => (string)$d['p_vorname'], 'geburtsdatum' => (string)$d['p_geb'], 'nummer' => (string)$d['p_nummer']]);
            $hinterlegt = $e !== null && !Patientenpost::ungeprueft($e, $adresse) && mb_strtolower((string)($e['email'] ?? '')) === $adresse;
        }
        return ['adresse' => $adresse, 'name' => (string)($kontakt['name'] ?? ''), 'hinterlegt' => $hinterlegt];
    }

    public static function betreff(string $praxis): string { return mb_substr('Ihre Nachricht' . ($praxis !== '' ? ' an ' . $praxis : ''), 0, 150); }

    /** Senden. $gesehen = Adresse, die das Formular gezeigt hat; $schluessel: ein doppelter Klick ist einer. Liefert die Nummer der Antwort. */
    public static function senden(\PraxisherzModul $k, array $d, ?array $kontakt, string $text, string $gesehen, string $schluessel, array $wer, int $warten, bool $erledigt): int {
        $e = self::an($d, $kontakt) ?? throw new \InvalidArgumentException('Zu diesem Absender gibt es keine E-Mail-Adresse.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $schluessel)) throw new \InvalidArgumentException('Bitte die Seite neu laden und noch einmal senden.');
        $id = (int)$d['id'];
        $pdo = Speicher::pdo();
        $da = $pdo->prepare('SELECT id FROM mail_antworten WHERE schluessel = ? AND dokument = ?');
        $da->execute([$schluessel, $id]);
        if (($schon = $da->fetchColumn()) !== false) return (int)$schon;
        if ($gesehen !== $e['adresse']) throw new \InvalidArgumentException('Nicht gesendet: Beim Absender steht inzwischen eine andere E-Mail-Adresse. Bitte den Empfänger prüfen.');
        $text = trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', str_replace("\r", '', mb_scrub($text, 'UTF-8'))));
        if ($text === '' || mb_strlen($text) > self::TEXT_MAX) throw new \InvalidArgumentException('Der Text fehlt oder ist länger als ' . self::TEXT_MAX . ' Zeichen.');
        if (empty($k->nachrichtenBereit()['mail'])) throw new \InvalidArgumentException('E-Mail ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).');
        // Erst speichern, dann senden
        $s = $pdo->prepare('INSERT OR IGNORE INTO mail_antworten (schluessel, dokument, wer, login, text, an, zeit) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $s->execute([$schluessel, $id, mb_substr((string)$wer['name'], 0, 80), (string)$wer['login'], $text, $e['adresse'], time()]);
        $neu = $s->rowCount() === 1;
        $da->execute([$schluessel, $id]);
        $nr = (int)$da->fetchColumn();
        if (!$neu) return $nr;
        $signatur = trim($k->signatur());
        try {
            $job = $k->mailSenden($e['adresse'], self::betreff(trim((string)($k->praxis()['name'] ?? ''))), $text . ($signatur !== '' ? "\n\n" . $signatur : ''), null, '', [], $warten);
        } catch (\Throwable $x) {
            $pdo->prepare('DELETE FROM mail_antworten WHERE id = ?')->execute([$nr]);
            throw $x;
        }
        $pdo->prepare('UPDATE mail_antworten SET job = ? WHERE id = ?')->execute([$job, $nr]);
        Dokumente::vermerken($id, (string)$wer['name'], 'Per E-Mail geantwortet');
        Dokumente::setzen($id, ['geaendert' => time()]);
        if ($erledigt && KimAustausch::erledigen($id, $wer)) $pdo->prepare("UPDATE mail_antworten SET danach = 'erledigt' WHERE id = ?")->execute([$nr]);
        return $nr;
    }

    public static function eine(int $nr): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM mail_antworten WHERE id = ?');
        $s->execute([$nr]);
        return $s->fetch() ?: null;
    }

    /** @return list<array> */
    public static function liste(int $dok): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM mail_antworten WHERE dokument = ? ORDER BY id DESC LIMIT 20');
        $s->execute([$dok]);
        return $s->fetchAll();
    }

    /** „Rückgängig“: nur die eigene, und nur, solange sie noch im Ausgang wartet. Liefert das Dokument. */
    public static function zurueck(\PraxisherzModul $k, int $nr, array $wer): int {
        $a = self::eine($nr);
        if (!$a || $a['login'] !== ($wer['login'] ?? '')) throw new \InvalidArgumentException('Das lässt sich nicht rückgängig machen.');
        if ($a['stand'] !== 'wartet' || $a['job'] === '' || !$k->nachrichtZurueck((string)$a['job'])) throw new \InvalidArgumentException('Zu spät: Die E-Mail ist schon unterwegs.');
        Speicher::pdo()->prepare('DELETE FROM mail_antworten WHERE id = ?')->execute([$nr]);
        $dok = (int)$a['dokument'];
        if ($a['danach'] === 'erledigt' && (Dokumente::eins($dok)['status'] ?? '') === 'erledigt') Dokumente::oeffnen($dok, (string)$wer['name']);
        Dokumente::vermerken($dok, (string)$wer['name'], 'Antwort per E-Mail zurückgenommen');
        return $dok;
    }

    /** Ergebnisse des Nachrichten-Ausgangs holen (Dienst verarbeiten und beim Öffnen). Scheitert eine, ist ein erledigtes Dokument wieder offen. */
    public static function abgleichen(\PraxisherzModul $k, int $dokument = 0): void {
        $pdo = Speicher::pdo();
        foreach ($pdo->query("SELECT * FROM mail_antworten WHERE stand = 'wartet'" . ($dokument > 0 ? ' AND dokument = ' . $dokument : '') . ' ORDER BY id LIMIT 200')->fetchAll() as $a) {
            $e = $a['job'] !== '' ? $k->nachricht((string)$a['job']) : ['stand' => '', 'meldung' => ''];
            $stand = in_array($e['stand'], ['gesendet', 'fehler'], true) ? $e['stand'] : ((int)$a['zeit'] < time() - ($a['job'] !== '' ? self::WARTEN : 600) ? 'unklar' : '');
            if ($stand === '') continue;
            $s = $pdo->prepare("UPDATE mail_antworten SET stand = ?, meldung = ? WHERE id = ? AND stand = 'wartet'");
            $s->execute([$stand, $stand === 'fehler' ? mb_substr((string)$e['meldung'], 0, 200) : '', (int)$a['id']]);
            if ($s->rowCount() !== 1 || $stand === 'gesendet' || !($d = Dokumente::eins((int)$a['dokument']))) continue;
            Dokumente::vermerken((int)$d['id'], '', $stand === 'fehler' ? 'Antwort per E-Mail nicht verschickt' : 'Antwort per E-Mail: Ausgang ungeklärt');
            if ($d['status'] === 'erledigt') Dokumente::oeffnen((int)$d['id'], '');
        }
    }

    /** Meldung zu einer gescheiterten Antwort abhaken. */
    public static function abhaken(int $nr, int $dok, array $wer): void {
        $s = Speicher::pdo()->prepare("UPDATE mail_antworten SET stand = 'geklaert' WHERE id = ? AND dokument = ? AND stand IN ('fehler', 'unklar')");
        $s->execute([$nr, $dok]);
        if ($s->rowCount() === 1) Dokumente::vermerken($dok, (string)$wer['name'], 'Meldung zur Antwort per E-Mail abgehakt');
    }
}
