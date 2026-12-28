<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Merkblätter der Praxis (24.12.2026): eigene PDF-Dateien mit Name, Stichwörtern und freiwillig einem öffentlichen Link. Mitgeliefert wird keines.
 *
 * Ausgegeben wird mit einem Klick aus der Patientenkarte (überall, wo sie steht: Übersicht des Patienten, Anliegen im Telefon, Dokumente …) oder auf der Seite
 * „Merkblätter“: drucken, per E-Mail als Anhang (ohne Passwort – ein Merkblatt nennt keinen Patienten), per SMS und als QR-Code (Bildschirm, Bon) nur mit Link. In E-Mail und SMS steht nie, um
 * welches Merkblatt es geht; auch die Datei heißt nur „Merkblatt.pdf“. Wer E-Mail oder SMS abgelehnt hat, bekommt sie nicht; ohne Antwort fragt die Karte nach.
 */
final class Merkblatt {
    public const MAX = 200;
    public const WEGE = ['druck' => 'gedruckt', 'mail' => 'E-Mail', 'sms' => 'SMS', 'bon' => 'QR-Bon'];
    private const DOPPELT = 60;
    private const DOPPELT_DRUCK = 5;
    /** So lange bleibt gemerkt, was hinausging (nur für „Rückgängig“, doppelte Klicks und Fehlschläge). */
    private const MERKEN = 7 * 86400;

    /** Alle Merkblätter, die Favoriten dieser Person zuerst. @return list<array> */
    public static function alle(string $login): array {
        $s = Speicher::pdo()->prepare('SELECT m.*, f.login IS NOT NULL AS stern FROM merkblaetter m LEFT JOIN merkblatt_favoriten f ON f.merkblatt = m.id AND f.login = ? ORDER BY stern DESC, m.name COLLATE NOCASE, m.id');
        $s->execute([$login]);
        return $s->fetchAll();
    }

    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM merkblaetter WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function pfad(array $m): string { return Speicher::ordner('merkblaetter') . '/' . basename((string)$m['datei']); }

    /** PDF aufnehmen ($ersetzen > 0: neue Fassung eines Merkblatts, Name und Stichwörter bleiben). Liefert die Nummer. */
    public static function hochladen(string $roh, string $datei, int $ersetzen, array $wer): int {
        if (!str_starts_with($roh, '%PDF-') || strlen($roh) < 100) throw new \InvalidArgumentException('Ein Merkblatt muss eine PDF-Datei sein.');
        $pdo = Speicher::pdo();
        $name = hash('sha256', $roh) . '.pdf';
        $s = $pdo->prepare('SELECT * FROM merkblaetter WHERE datei = ? AND id != ?');
        $s->execute([$name, $ersetzen]);
        if ($schon = $s->fetch()) throw new \InvalidArgumentException('Diese Datei gibt es schon: „' . $schon['name'] . '“.');
        $alt = $ersetzen > 0 ? (self::eins($ersetzen) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.')) : null;
        if (!$alt && (int)$pdo->query('SELECT COUNT(*) FROM merkblaetter')->fetchColumn() >= self::MAX) throw new \InvalidArgumentException('Es gibt schon ' . self::MAX . ' Merkblätter. Bitte zuerst eines löschen.');
        $ziel = Speicher::ordner('merkblaetter') . '/' . $name;
        if (file_put_contents($ziel . '.neu', $roh) !== strlen($roh)) throw new \RuntimeException('Die Datei ließ sich nicht speichern.');
        chmod($ziel . '.neu', 0600);
        rename($ziel . '.neu', $ziel);
        $seiten = Verarbeitung::seitenZahl($ziel);
        if ($seiten < 1) { if (!$alt || $alt['datei'] !== $name) @unlink($ziel); throw new \InvalidArgumentException('Die PDF-Datei ist nicht lesbar.'); }
        if ($alt) {
            $pdo->prepare('UPDATE merkblaetter SET datei = ?, seiten = ?, groesse = ?, geaendert = ?, wer = ? WHERE id = ?')->execute([$name, $seiten, strlen($roh), time(), $wer['name'], $ersetzen]);
            if ($alt['datei'] !== $name) @unlink(self::pfad($alt));
            return $ersetzen;
        }
        $titel = trim((string)preg_replace(['/\.pdf$/iu', '/[_\s]+/u', '/[^\P{C}]/u'], ['', ' ', ''], $datei));
        $pdo->prepare('INSERT INTO merkblaetter (name, stichwoerter, link, datei, seiten, groesse, geaendert, wer) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([mb_substr($titel, 0, 80) ?: 'Merkblatt', '', '', $name, $seiten, strlen($roh), time(), $wer['name']]);
        return (int)$pdo->lastInsertId();
    }

    public static function speichern(int $id, string $name, string $stichwoerter, string $link, array $wer): void {
        self::eins($id) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.');
        $glatt = static fn(string $t): string => trim((string)preg_replace('/[\s\p{C}]+/u', ' ', mb_scrub($t, 'UTF-8')));
        $name = $glatt($name);
        $link = trim($link);
        if ($name === '' || mb_strlen($name) > 80) throw new \InvalidArgumentException('Bitte einen Namen mit höchstens 80 Zeichen eintragen.');
        if ($link !== '' && !(strlen($link) <= 200 && preg_match('#^https://[A-Za-z0-9.-]+\.[A-Za-z]{2,}(:\d{1,5})?(/[A-Za-z0-9._~:/?\#\[\]@!$&()*+,;=%-]*)?$#D', $link)))
            throw new \InvalidArgumentException('Der Link muss mit https:// beginnen und darf höchstens 200 Zeichen haben.');
        Speicher::pdo()->prepare('UPDATE merkblaetter SET name = ?, stichwoerter = ?, link = ?, geaendert = ?, wer = ? WHERE id = ?')->execute([$name, mb_substr($glatt($stichwoerter), 0, 200), $link, time(), $wer['name'], $id]);
    }

    public static function loeschen(int $id): void {
        $m = self::eins($id) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.');
        Speicher::pdo()->prepare('DELETE FROM merkblaetter WHERE id = ?')->execute([$id]);
        @unlink(self::pfad($m));
    }

    public static function favorit(int $id, string $login, bool $an): void {
        self::eins($id) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.');
        Speicher::pdo()->prepare($an ? 'INSERT OR IGNORE INTO merkblatt_favoriten (login, merkblatt) VALUES (?, ?)' : 'DELETE FROM merkblatt_favoriten WHERE login = ? AND merkblatt = ?')->execute([$login, $id]);
    }

    // ---- Ausgeben ----------------------------------------------------------------------------------------------------------

    /**
     * Drucker für Merkblätter = Praxisdrucker des PCs ('' = nicht zugeordnet, dann nur ansehen). Gibt es den zugeordneten Drucker nicht mehr, bleibt der
     * Knopf stehen und drucken() sagt, was zu tun ist – besser als ein Knopf, der über Nacht verschwindet.
     */
    public static function drucker(\PraxisherzModul $k): string {
        return $k->druckerRollen()['buero'];
    }

    /** Drucken; ein doppelter Klick druckt nur einmal. */
    public static function drucken(\PraxisherzModul $k, int $id, array $wer): string {
        $m = self::eins($id) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.');
        $drucker = self::drucker($k);
        if ($drucker === '') throw new \InvalidArgumentException('Es ist kein Bürodrucker zugeordnet (Einrichtung → Drucker).');
        if (!self::schon($id, 'druck', '', $wer, self::DOPPELT_DRUCK)) {
            $nr = self::merken($m, 'druck', '', '', $wer, 'gesendet');
            try { $k->drucken($drucker, (string)file_get_contents(self::pfad($m)), 'Merkblatt', ['media=A4']); }
            catch (\Throwable $e) { Speicher::pdo()->prepare('DELETE FROM merkblatt_versand WHERE id = ?')->execute([$nr]); throw $e; }
        }
        return '„' . $m['name'] . '“ wird' . $k->amDrucker('buero') . ' gedruckt.';
    }

    public static function bondrucker(\PraxisherzModul $k): string { return $k->druckerRollen()['bon']; }

    /** QR-Code mit dem Link auf den Bondrucker; ein doppelter Klick druckt nur einmal. */
    public static function bon(\PraxisherzModul $k, int $id, array $wer): string {
        $m = self::eins($id) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.');
        if ($m['link'] === '') throw new \InvalidArgumentException('Dieses Merkblatt hat keinen Link. Einen QR-Code gibt es nur mit Link.');
        $drucker = self::bondrucker($k);
        if ($drucker === '') throw new \InvalidArgumentException('Es ist kein Bondrucker zugeordnet (Einrichtung → Drucker).');
        if (!self::schon($id, 'bon', '', $wer, self::DOPPELT_DRUCK)) {
            $nr = self::merken($m, 'bon', '', '', $wer, 'gesendet');
            try { $k->drucken($drucker, Bon::daten((string)$m['name'], (string)$m['link'], (string)($k->praxis()['name'] ?? ''), $k->bonBreite($drucker)), 'Merkblatt QR', ['raw']); }
            catch (\Throwable $e) { Speicher::pdo()->prepare('DELETE FROM merkblatt_versand WHERE id = ?')->execute([$nr]); throw $e; }
        }
        return 'QR-Code zu „' . $m['name'] . '“ wird' . $k->amDrucker('bon') . ' gedruckt.';
    }

    /** Eintrag im Verzeichnis zu den Angaben der Patientenkarte; null = nicht sicher. */
    private static function eintrag(array $patient): ?array {
        try {
            if (Patientenpost::$verzeichnis) $e = (Patientenpost::$verzeichnis)($patient);
            else { $v = \PraxisherzPatienten::verzeichnis(); $e = $v ? $v::sicher($patient) : null; }
        } catch (\PDOException) { return null; }
        return $e ? Patientenpost::handyAusTelefonen($e) : null;
    }

    /** E-Mail und SMS für diesen Patienten: an = Adresse, frage = Rückfrage vor dem Senden, grund = warum der Weg fehlt. @return array{mail:array,sms:array} */
    public static function wege(\PraxisherzModul $k, array $patient): array {
        $zu = static fn(string $grund): array => ['an' => '', 'frage' => '', 'grund' => $grund];
        $e = self::eintrag($patient);
        if (!$e) return ['mail' => $zu('Patient steht nicht im Verzeichnis.'), 'sms' => $zu('Patient steht nicht im Verzeichnis.')];
        $bereit = $k->nachrichtenBereit();
        $email = filter_var(trim((string)($e['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: '';
        $handy = \PraxisherzModul::handy((string)($e['handy'] ?? ''));
        [$fs, $fm] = [Patientenpost::fremd($e, $handy), Patientenpost::fremd($e, $email)];
        return ['mail' => match (true) {
            !$bereit['mail'] => $zu('E-Mail ist nicht eingerichtet.'), $email === '' => $zu('Keine E-Mail-Adresse im Verzeichnis.'), $fm['fest'] ?? false => $zu('Die E-Mail-Adresse gehört ' . $fm['wem'] . '.'), ($e['einw'] ?? '') === 'nein' => $zu('Patient möchte keine E-Mails.'),
            default => ['an' => $email, 'frage' => ($e['einw'] ?? '') === 'ja' ? (Patientenpost::ungeprueft($e, $email) ? 'Adresse noch nicht bestätigt. Senden?' : '') : 'Ist E-Mail für ihn in Ordnung?', 'grund' => ''] },
            'sms' => match (true) {
                !$bereit['sms'] => $zu('SMS ist nicht eingerichtet.'), $handy === '' => $zu('Keine Handynummer im Verzeichnis.'), $fs['fest'] ?? false => $zu('Die Handynummer gehört ' . $fs['wem'] . '.'), ($e['einw_sms'] ?? '') === 'nein' => $zu('Patient möchte keine SMS.'),
                default => ['an' => $handy, 'frage' => ($fs ? 'Nummer gehört auch ' . $fs['wem'] . '. ' : '') . (($e['einw_sms'] ?? '') !== 'ja' ? 'Ist SMS für ihn in Ordnung?' : ($fs ? 'Senden?' : (Patientenpost::ungeprueft($e, $handy) ? 'Nummer noch nicht bestätigt. Senden?' : ''))), 'grund' => ''] }];
    }

    /** Feld „merkblaetter“ der Patientenkarte; leer = die Praxis hat keine. */
    public static function karte(\PraxisherzModul $k, string $login, array $patient): array {
        $liste = self::alle($login);
        if (!$liste) return [];
        $w = self::wege($k, $patient);
        $mail = $w['mail'];
        $sms = $w['sms'];
        if ($sms['an'] !== '') $sms['an'] = Mitteilen::nummer($sms['an']);
        return ['merkblaetter' => ['druck' => self::drucker($k) !== '', 'druck_am' => trim($k->amDrucker('buero')), 'mail' => $mail, 'sms' => $sms, 'bon' => self::bondrucker($k) !== '', 'bon_am' => trim($k->amDrucker('bon')), 'alle' => dk_basis() . '/merkblaetter',
            'liste' => array_map(static fn(array $m): array => ['id' => (int)$m['id'], 'name' => (string)$m['name'], 'suche' => (string)$m['stichwoerter'], 'stern' => (bool)$m['stern'], 'link' => $m['link'] !== '', 'qr' => $m['link'] !== '' ? dk_basis() . '/merkblaetter/qr/' . (int)$m['id'] : '', 'pdf' => dk_basis() . '/merkblaetter/datei/' . (int)$m['id']], $liste)]];
    }

    /** Aus der Patientenkarte ausgeben. $ein: merkblatt, weg, gefragt. Liefert die Meldung, solange „Rückgängig“ geht mit dem Feld dafür. */
    public static function ausgeben(\PraxisherzModul $k, array $patient, array $ein, array $wer): string|array {
        $id = is_scalar($ein['merkblatt'] ?? null) ? (int)$ein['merkblatt'] : 0;
        $weg = is_string($ein['weg'] ?? null) ? $ein['weg'] : '';
        if ($weg === 'druck') return self::drucken($k, $id, $wer);
        if ($weg === 'bon') return self::bon($k, $id, $wer);
        $m = self::eins($id) ?? throw new \InvalidArgumentException('Merkblatt nicht gefunden.');
        if (!in_array($weg, ['mail', 'sms'], true)) throw new \InvalidArgumentException('Bitte Drucken, E-Mail oder SMS wählen.');
        if ($weg === 'sms' && $m['link'] === '') throw new \InvalidArgumentException('Dieses Merkblatt hat keinen Link. Per SMS geht es nur mit Link.');
        $z = self::wege($k, $patient)[$weg];
        if ($z['an'] === '') throw new \InvalidArgumentException($z['grund']);
        if ($z['frage'] !== '' && empty($ein['gefragt'])) throw new \InvalidArgumentException('Bitte die Rückfrage bestätigen.');
        $warten = $k->rueckWarten();
        $marke = hash('sha256', 'merkblatt|' . $weg . '|' . $z['an']);
        [$v] = Rueck::gesperrt(static function () use ($k, $m, $id, $weg, $z, $warten, $marke, $wer): array {
            if ($schon = self::schon($id, $weg, $marke, $wer, self::DOPPELT)) return [$schon];
            if ($weg === 'sms') $job = $k->smsSenden($z['an'], $k->festerText('merkblatt_sms', ['link' => $m['link']])['text'], $warten);
            else {
                $t = $k->festerText('merkblatt_mail');
                $pdf = @file_get_contents(self::pfad($m));
                if ($pdf === false || $pdf === '') throw new \RuntimeException('Die Datei des Merkblatts fehlt. Bitte neu hochladen.');
                $job = $k->mailSenden($z['an'], $t['betreff'], $t['text'] . "\n\n" . $k->signatur(), ['name' => 'Merkblatt.pdf', 'typ' => 'application/pdf', 'daten' => $pdf], '', [], $warten);
            }
            try { return [['id' => self::merken($m, $weg, $job, $marke, $wer, 'wartet'), 'zeit' => time()]]; } catch (\Throwable $e) { $k->nachrichtZurueck($job); throw $e; }
        });
        $text = self::WEGE[$weg] . ' mit „' . $m['name'] . '“ wird verschickt.';
        return ($s = $k->rueckRest((int)$v['zeit'])) > 0 ? ['meldung' => $text, 'rueckgaengig' => ['aktion' => 'merkblatt-zurueck', 'kennung' => (string)$v['id'], 'sekunden' => $s]] : $text;
    }

    public static function zurueck(\PraxisherzModul $k, array $ein, array $wer): string {
        $s = Speicher::pdo()->prepare("SELECT * FROM merkblatt_versand WHERE id = ? AND wer = ? AND weg NOT IN ('druck', 'bon')");
        $s->execute([is_scalar($ein['kennung'] ?? null) ? (int)$ein['kennung'] : 0, $wer['login']]);
        $v = $s->fetch() ?: throw new \InvalidArgumentException('Das lässt sich nicht rückgängig machen.');
        if ($v['stand'] === 'zurueck') return 'Zurückgenommen: Es wurde nichts verschickt.';
        if ($v['stand'] !== 'wartet' || !$k->nachrichtZurueck((string)$v['job'])) throw new \InvalidArgumentException('Zu spät: Die ' . self::WEGE[$v['weg']] . ' ist schon unterwegs.');
        Speicher::pdo()->prepare("UPDATE merkblatt_versand SET stand = 'zurueck' WHERE id = ?")->execute([(int)$v['id']]);
        return 'Zurückgenommen: Es wurde nichts verschickt.';
    }

    private static function schon(int $id, string $weg, string $marke, array $wer, int $sekunden): ?array {
        $s = Speicher::pdo()->prepare("SELECT * FROM merkblatt_versand WHERE merkblatt = ? AND weg = ? AND patient = ? AND wer = ? AND zeit >= ? AND stand IN ('wartet','gesendet') ORDER BY id DESC LIMIT 1");
        $s->execute([$id, $weg, $marke, $wer['login'], time() - $sekunden]);
        return $s->fetch() ?: null;
    }

    private static function merken(array $m, string $weg, string $job, string $marke, array $wer, string $stand): int {
        Speicher::pdo()->prepare('INSERT INTO merkblatt_versand (merkblatt, name, weg, job, patient, wer, wer_name, zeit, stand) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$m['id'], $m['name'], $weg, $job, $marke, $wer['login'], mb_substr((string)$wer['name'], 0, 80), time(), $stand]);
        return (int)Speicher::pdo()->lastInsertId();
    }

    /** Ergebnisse des Ausgangs holen und Altes vergessen (Dienst verarbeiten, beim Öffnen der Seite). */
    public static function abgleichen(\PraxisherzModul $k): void {
        $pdo = Speicher::pdo();
        foreach ($pdo->query("SELECT id, job FROM merkblatt_versand WHERE stand = 'wartet' ORDER BY id LIMIT 200")->fetchAll() as $v) {
            $e = $k->nachricht((string)$v['job']);
            if (in_array($e['stand'], ['gesendet', 'fehler'], true)) $pdo->prepare("UPDATE merkblatt_versand SET stand = ?, meldung = ? WHERE id = ? AND stand = 'wartet'")->execute([$e['stand'], $e['stand'] === 'fehler' ? mb_substr($e['meldung'], 0, 200) : '', (int)$v['id']]);
        }
        $pdo->prepare('DELETE FROM merkblatt_versand WHERE zeit < ?')->execute([time() - self::MERKEN]);
    }

    /** Nicht hinausgegangen: für alle sichtbar, bis jemand es abhakt. @return list<array> */
    public static function gescheitert(): array { return Speicher::pdo()->query("SELECT * FROM merkblatt_versand WHERE stand = 'fehler' ORDER BY id DESC LIMIT 50")->fetchAll(); }

    public static function abhaken(int $id): void { Speicher::pdo()->prepare("UPDATE merkblatt_versand SET stand = 'geklaert' WHERE id = ? AND stand = 'fehler'")->execute([$id]); }
}
