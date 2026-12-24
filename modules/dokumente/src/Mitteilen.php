<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * „Befund mitteilen“: eine feste, kurze Nachricht an den Patienten, ein Klick (24.12.2026).
 *
 * Es gibt nur die vier Texte aus Praxis → Texte und Signatur (Texte::FEST befund_…); sie kennen keinen Platzhalter für Name, Befund oder Werte, und am
 * Dokument lässt sich nichts dazuschreiben. SMS nur mit eingetragener Einwilligung in SMS, E-Mail nur mit der in E-Mails (Praxis → Verzeichnis); ist sie nur
 * mündlich vermerkt, fragt Praxisherz vor der E-Mail noch einmal – wie beim Versand von Dokumenten. Nie an Nummer oder Adresse eines Heims. Mitteilen darf die Anmeldung erst nach dem Vidieren,
 * Ärztin oder Arzt jederzeit. Gemerkt wird je Nachricht nur: welcher Text, welcher Weg, wann, wer und ob sie hinausging.
 */
final class Mitteilen {
    public const TEXTE = ['unauffaellig' => 'Unauffällig', 'termin' => 'Bitte Termin vereinbaren', 'anrufen' => 'Bitte anrufen', 'bereit' => 'Rezept oder Änderung liegt bereit'];
    public const WEGE = ['sms' => 'SMS', 'mail' => 'E-Mail'];
    public const BETREFF = 'Nachricht aus Ihrer Praxis';
    /** Dieselbe Nachricht zum selben Dokument innerhalb so vieler Sekunden ist ein doppelter Klick. */
    private const DOPPELT = 60;
    /** So lange (Sekunden) wartet der Stand einer Nachricht auf das Ergebnis des Ausgangs. */
    private const WARTEN = 2 * 86400;

    /** Der Text, wie er hinausgeht. */
    public static function text(\PraxisherzModul $k, string $id): string { return trim($k->festerText('befund_' . $id)['text']); }

    /** Lässt sich zu diesem Dokument überhaupt etwas mitteilen (Post über einen Patienten, keine Werbung, keine Anfrage einer Kasse, keine E-Mail)? */
    public static function passt(array $d): bool {
        return $d['quelle'] !== 'mail' && !in_array($d['art'], ['werbung', Frist::ART], true) && in_array($d['status'], ['offen', 'vidiert', 'arzt', 'erledigt'], true) && ($d['p_nachname'] !== '' || $d['p_nummer'] !== '');
    }

    /** '' = diese Person darf mitteilen; sonst der Grund. */
    public static function sperre(array $d, bool $vidieren): string {
        if ($vidieren || ((int)$d['vidiert_zeit'] > 0 && $d['status'] !== 'arzt')) return '';
        return 'Mitteilen geht, sobald eine Ärztin oder ein Arzt den Befund gesehen hat.';
    }

    /** Handynummer lesbar für Anzeige und Tooltip. */
    public static function nummer(string $n): string { return Faxen::anzeige(ltrim($n, '+')); }

    /** „Unauffällig“ zu einem dringenden Dokument: nur nach einer Rückfrage und nie als Knopf beim Vidieren. */
    public static function heikel(array $d, string $text): bool { return $text === 'unauffaellig' && (int)$d['dringend'] === 1; }

    /** Eintrag des sicher zugeordneten Patienten im Verzeichnis; null = nicht sicher derselbe. */
    private static function eintrag(array $d): ?array {
        if (Patientenpost::$verzeichnis === null) $e = Erinnern::patient($d);
        else $e = Faxen::patientSicher($d) && $d['p_geb'] !== '' ? Patientenpost::zentral(['nachname' => (string)$d['p_nachname'], 'vorname' => (string)$d['p_vorname'], 'geburtsdatum' => (string)$d['p_geb'], 'nummer' => (string)$d['p_nummer']]) : null;
        return $e === null ? null : Patientenpost::handyAusTelefonen($e);
    }

    /**
     * Welche Wege offen sind: sms und mail je ['an' => Adresse oder '', 'grund' => warum nicht, 'frage' => Rückfrage vor dem Senden]; weg = bevorzugter Weg
     * ('' = keiner), sicher = Patient eindeutig, bogen = Fragebogen zur Einwilligung könnte helfen.
     * @return array{sicher:bool,weg:string,sms:array,mail:array,bogen:bool,telefon:string}
     */
    public static function lage(\PraxisherzModul $k, array $d): array {
        $zu = static fn(string $grund): array => ['an' => '', 'grund' => $grund, 'frage' => ''];
        $e = self::eintrag($d);
        if ($e === null) return ['sicher' => false, 'weg' => '', 'sms' => $zu(''), 'mail' => $zu(''), 'bogen' => false, 'telefon' => ''];
        $bereit = $k->nachrichtenBereit();
        $handy = \PraxisherzModul::handy((string)($e['handy'] ?? ''));
        $email = filter_var(trim((string)($e['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: '';
        [$fs, $fm] = [Patientenpost::fremd($e, $handy), Patientenpost::fremd($e, $email)];
        $sms = match (true) {
            !$bereit['sms'] => $zu('SMS ist nicht eingerichtet.'),
            $handy === '' => $zu('Keine Handynummer im Verzeichnis.'),
            $fs['fest'] ?? false => $zu('Die Handynummer gehört ' . $fs['wem'] . '.'),
            ($e['einw_sms'] ?? '') === 'nein' => $zu('Der Patient möchte keine SMS.'),
            ($e['einw_sms'] ?? '') !== 'ja' => $zu('Einwilligung für SMS fehlt.'),
            default => ['an' => $handy, 'grund' => '', 'frage' => $fs ? 'Nummer gehört auch ' . $fs['wem'] . '. Senden?' : (Patientenpost::ungeprueft($e, $handy) ? 'Nummer noch nicht bestätigt. Senden?' : '')],
        };
        $mail = match (true) {
            !$bereit['mail'] => $zu('E-Mail ist nicht eingerichtet.'),
            $email === '' => $zu('Keine E-Mail-Adresse im Verzeichnis.'),
            $fm['fest'] ?? false => $zu('Die E-Mail-Adresse gehört ' . $fm['wem'] . '.'),
            ($e['einw'] ?? '') === 'nein' => $zu('Der Patient möchte keine E-Mails.'),
            ($e['einw'] ?? '') !== 'ja' => $zu('Einwilligung für E-Mail fehlt.'),
            default => ['an' => $email, 'grund' => '', 'frage' => Patientenpost::ungeprueft($e, $email) ? 'Adresse noch nicht bestätigt. Senden?' : (Patientenpost::ohneRueckfrage($e) ? '' : 'Nur mündlich zugestimmt. Senden?')],
        };
        $telefon = '';
        foreach ([...(array)($e['telefone'] ?? []), (string)($e['handy'] ?? '')] as $t) if ($telefon === '' && preg_match('/^\+?[0-9]{5,20}$/D', $n = (string)preg_replace('/[^0-9+]/', '', is_array($t) ? (string)($t['nummer'] ?? '') : (string)$t))) $telefon = $n;
        return ['sicher' => true, 'weg' => $sms['an'] !== '' ? 'sms' : ($mail['an'] !== '' ? 'mail' : ''), 'sms' => $sms, 'mail' => $mail, 'telefon' => $telefon,
            'bogen' => isset($k->menue()['apps']['/fragebogen/']) && (($handy !== '' && !($fs['fest'] ?? false)) || ($email !== '' && !($fm['fest'] ?? false))) && ($e['einw_sms'] ?? '') !== 'nein' && ($e['einw'] ?? '') !== 'nein'];
    }

    /**
     * Nachricht verschicken; liefert ihre Nummer (ein doppelter Klick die der ersten). $gesehen = Marke des angezeigten Patienten, $gezeigt = was die Seite
     * davor gefragt und gezeigt hat (gezeigt()): Fehlt eine Rückfrage oder kam inzwischen eine Nachricht dazu (zweiter PC), geht nichts hinaus.
     */
    public static function senden(\PraxisherzModul $k, int $id, string $text, string $weg, array $wer, bool $vidieren, string $gesehen, array $gezeigt, int $warten): int {
        return Rueck::gesperrt(static fn(): array => [self::inSperre($k, $id, $text, $weg, $wer, $vidieren, $gesehen, $gezeigt, $warten)])[0];
    }

    /** Dasselbe innerhalb einer schon begonnenen Schreibsperre (Knopf beim Vidieren). */
    public static function inSperre(\PraxisherzModul $k, int $id, string $text, string $weg, array $wer, bool $vidieren, string $gesehen, array $gezeigt, int $warten): int {
        if (!isset(self::TEXTE[$text], self::WEGE[$weg])) throw new \InvalidArgumentException('Bitte eine der Nachrichten wählen.');
        $d = Dokumente::eins($id);
        if (!$d || !self::passt($d)) throw new \InvalidArgumentException('Zu diesem Dokument lässt sich nichts mitteilen.');
        if (($grund = self::sperre($d, $vidieren)) !== '') throw new \InvalidArgumentException($grund);
        if ($gesehen !== Akte::patientMarke($d)) throw new \InvalidArgumentException('Der Patient wurde inzwischen geändert. Bitte noch einmal prüfen. Es wurde nichts verschickt.');
        $s = Speicher::pdo()->prepare("SELECT id FROM mitteilungen WHERE dokument = ? AND text = ? AND zeit >= ? AND stand IN ('wartet','gesendet') ORDER BY id DESC LIMIT 1");
        $s->execute([$id, $text, time() - self::DOPPELT]);
        if (($schon = $s->fetchColumn()) !== false) return (int)$schon;
        if (!in_array('n' . self::letzte($id), $gezeigt, true)) throw new \InvalidArgumentException('Der Patient hat inzwischen schon eine Nachricht bekommen. Bitte erst ansehen. Es wurde nichts verschickt.');
        $l = self::lage($k, $d);
        if (!$l['sicher']) throw new \InvalidArgumentException('Der Patient ist nicht sicher zugeordnet. Es wurde nichts verschickt.');
        if ($l[$weg]['an'] === '') throw new \InvalidArgumentException($l[$weg]['grund'] . ' Es wurde nichts verschickt.');
        if ($l[$weg]['frage'] !== '' && !in_array('gefragt', $gezeigt, true)) throw new \InvalidArgumentException('Bitte erst die Rückfrage bestätigen: ' . $l[$weg]['frage']);
        if (self::heikel($d, $text) && !in_array('dringend', $gezeigt, true)) throw new \InvalidArgumentException('Das Dokument ist als dringend markiert. Bitte die Rückfrage bestätigen.');
        $satz = self::text($k, $text);
        $job = $weg === 'sms' ? $k->smsSenden($l['sms']['an'], $satz, $warten) : $k->mailSenden($l['mail']['an'], self::BETREFF, $satz . "\n\n" . $k->signatur(), null, '', [], $warten);
        try {
            return self::merken($d, $weg, $text, $job, $wer);
        } catch (\Throwable $e) { $k->nachrichtZurueck($job); throw $e; }
    }

    /** Nummer der jüngsten Nachricht zu diesem Dokument (0 = keine; Zurückgenommenes und der Fragebogen zählen nicht). */
    public static function letzte(int $id): int {
        $s = Speicher::pdo()->prepare("SELECT COALESCE(MAX(id), 0) FROM mitteilungen WHERE dokument = ? AND stand != 'zurueck' AND weg != 'bogen'");
        $s->execute([$id]);
        return (int)$s->fetchColumn();
    }

    /** Was die Seite zeigt und vor dem Senden fragt; das Formular schickt es mit. @return list<string> */
    public static function gezeigt(array $d, array $weg): array {
        return ['n' . self::letzte((int)$d['id']), ...($weg['frage'] !== '' ? ['gefragt'] : []), ...((int)$d['dringend'] === 1 ? ['dringend'] : [])];
    }

    /** Hat dieser Patient diese Nachricht zu diesem Dokument schon bekommen (oder ist sie unterwegs)? */
    public static function schon(array $d, string $text): bool {
        foreach (self::liste($d) as $m) if ($m['weg'] !== 'bogen' && $m['text'] === $text && !$m['fremd'] && in_array($m['stand'], ['wartet', 'gesendet'], true)) return true;
        return false;
    }

    private static function merken(array $d, string $weg, string $text, string $job, array $wer): int {
        Speicher::pdo()->prepare('INSERT INTO mitteilungen (dokument, weg, text, job, patient, wer, wer_name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$d['id'], $weg, $text, $job, self::pruefwert($d), $wer['login'], mb_substr((string)$wer['name'], 0, 80), time()]);
        $nr = (int)Speicher::pdo()->lastInsertId();
        Dokumente::vermerken((int)$d['id'], (string)$wer['name'], $weg === 'bogen' ? 'Fragebogen zur Einwilligung angefordert' : 'Patient informiert per ' . self::WEGE[$weg] . ': ' . self::TEXTE[$text]);
        Dokumente::setzen((int)$d['id'], ['geaendert' => time()]);          // andere offene Fenster merken, dass sich etwas geändert hat
        return $nr;
    }

    private static function pruefwert(array $d): string { return hash('sha256', 'mitteilen|' . Akte::patientMarke($d)); }

    /** Kurze Marke im Knopf beim Vidieren: gezeigter Patient und die bis dahin jüngste Nachricht. */
    public static function marke(array $d): string { return substr(hash('sha256', self::pruefwert($d) . '|' . self::letzte((int)$d['id'])), 0, 16); }

    /**
     * Gedrückter Knopf „Patient informieren …“ ($wert = Kennung|gezeigter Weg|Marke des Patienten): Text und Weg zum Verschicken, null = kein solcher Knopf oder
     * er war als Aufgabe beschriftet. Verschickt wird nur, was der Knopf auch gezeigt hat; geht der Weg inzwischen nicht mehr, wird es eine Aufgabe.
     */
    public static function gedrueckt(\PraxisherzModul $k, array $d, string $wert): ?array {
        [$id, $weg, $marke] = array_pad(explode('|', $wert, 3), 3, '');
        $b = $id !== '' ? Vidierknoepfe::eins($id) : null;
        $text = $b ? Vidierknoepfe::nachricht($b['art']) : '';
        if ($text === '') return null;
        if ($marke !== self::marke($d)) throw new \InvalidArgumentException('Patient oder Nachricht haben sich inzwischen geändert. Bitte noch einmal prüfen. Es wurde nichts verschickt.');
        if (self::heikel($d, $text)) throw new \InvalidArgumentException('Das Dokument ist als dringend markiert. „Unauffällig“ bitte über „Mitteilen“ schicken.');
        $m = self::beimVidieren($k, $d, $b['art']);
        return $m !== null && $m['weg'] === $weg ? $m : null;
    }

    /**
     * Knopf beim Vidieren (Vidierknoepfe, Art m_…): Text und Weg, wenn die Nachricht ohne Rückfrage hinausgehen darf; sonst null – dann wird daraus die
     * Aufgabe „Patient anrufen“ für die Anmeldung. @return array{text:string,weg:string}|null
     */
    public static function beimVidieren(\PraxisherzModul $k, array $d, string $art): ?array {
        $text = Vidierknoepfe::nachricht($art);
        if ($text === '' || !self::passt($d) || self::heikel($d, $text)) return null;
        $l = self::lage($k, $d);
        return $l['weg'] !== '' && $l[$l['weg']]['frage'] === '' ? ['text' => $text, 'weg' => $l['weg']] : null;
    }

    /** Warum beim Vidieren keine Nachricht hinausgeht, sondern eine Aufgabe wird: ein kurzer Satz für den Knopf. */
    public static function hindernis(\PraxisherzModul $k, array $d): string {
        $l = self::lage($k, $d);
        if (!$l['sicher']) return 'Patient ist nicht sicher zugeordnet.';
        return $l['weg'] !== '' ? str_replace(' Senden?', '', $l[$l['weg']]['frage']) : $l['sms']['grund'];
    }

    /** Einwilligung fehlt: Das Modul Fragebogen schickt den Bogen „Versand und Einwilligung“ (die Basis verteilt den Auftrag). */
    public static function bogen(\PraxisherzModul $k, int $id, array $wer, string $gesehen): int {
        $d = Dokumente::eins($id);
        if (!$d || !self::passt($d) || $gesehen !== Akte::patientMarke($d)) throw new \InvalidArgumentException('Der Patient wurde inzwischen geändert. Bitte noch einmal prüfen.');
        if (!self::lage($k, $d)['bogen']) throw new \InvalidArgumentException('Der Fragebogen lässt sich für diesen Patienten nicht schicken.');
        return Rueck::gesperrt(static function (\PDO $pdo) use ($d, $wer): array {
            $s = $pdo->prepare("SELECT id FROM mitteilungen WHERE dokument = ? AND weg = 'bogen' AND zeit >= ? AND stand != 'zurueck' ORDER BY id DESC LIMIT 1");
            $s->execute([(int)$d['id'], time() - self::DOPPELT]);
            if (($schon = $s->fetchColumn()) !== false) return [(int)$schon];
            self::anfordern($d, true, $wer);
            $nr = self::merken($d, 'bogen', '', '', $wer);
            $pdo->prepare("UPDATE mitteilungen SET stand = 'gesendet' WHERE id = ?")->execute([$nr]);
            return [$nr];
        })[0];
    }

    private static function anfordern(array $d, bool $an, array $wer): void {
        $gut = false;
        try { $gut = \PraxisherzPatienten::melden(['patient' => ['nummer' => (string)$d['p_nummer'], 'vorname' => (string)$d['p_vorname'], 'nachname' => (string)$d['p_nachname'], 'geburtsdatum' => (string)$d['p_geb']], 'anfordern' => $an, 'wer' => (string)$wer['name']]); } catch (\Throwable) { /* unten */ }
        if (!$gut) throw new \RuntimeException('Das Verzeichnis der Praxis ist nicht erreichbar. Bitte gleich noch einmal versuchen.');
    }

    /** „Rückgängig“: nur die eigene Nachricht und nur, solange sie noch nicht hinausgegangen ist. */
    public static function zurueck(\PraxisherzModul $k, int $nr, array $wer): void {
        Rueck::gesperrt(static function () use ($k, $nr, $wer): array { self::zurueckInSperre($k, $nr, $wer); return []; });
    }

    public static function zurueckInSperre(\PraxisherzModul $k, int $nr, array $wer): void {
        $pdo = Speicher::pdo();
        $s = $pdo->prepare('SELECT * FROM mitteilungen WHERE id = ? AND wer = ?');
        $s->execute([$nr, $wer['login']]);
        $m = $s->fetch() ?: throw new \InvalidArgumentException('Das lässt sich nicht rückgängig machen.');
        if ($m['stand'] === 'zurueck') throw new \InvalidArgumentException('Das ist schon zurückgenommen.');
        if ($m['weg'] === 'bogen') {
            $sek = $k->rueckSekunden();
            if ($sek === 0 || time() > (int)$m['zeit'] + $sek + 3) throw new \InvalidArgumentException('Zu spät: Der Fragebogen ist schon unterwegs.');
            self::anfordern(Dokumente::eins((int)$m['dokument']) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.'), false, $wer);
        } elseif ($m['stand'] !== 'wartet' || !$k->nachrichtZurueck((string)$m['job'])) throw new \InvalidArgumentException('Zu spät: Die ' . (self::WEGE[$m['weg']] ?? 'Nachricht') . ' ist schon unterwegs.');
        $pdo->prepare("UPDATE mitteilungen SET stand = 'zurueck' WHERE id = ?")->execute([$nr]);
        Dokumente::vermerken((int)$m['dokument'], (string)$wer['name'], $m['weg'] === 'bogen' ? 'Fragebogen zur Einwilligung zurückgenommen' : 'Nachricht an den Patienten zurückgenommen');
    }

    /** Eine eigene, noch nicht zurückgenommene Nachricht (Leiste „Rückgängig“). */
    public static function eigene(int $nr, string $login): ?array {
        $s = Speicher::pdo()->prepare("SELECT * FROM mitteilungen WHERE id = ? AND wer = ? AND (stand = 'wartet' OR (weg = 'bogen' AND stand != 'zurueck'))");
        $s->execute([$nr, $login]);
        return $s->fetch() ?: null;
    }

    /** Nachrichten zu einem Dokument, die jüngste zuerst; Zurückgenommenes fehlt. fremd = der Patient wurde danach geändert. @return list<array> */
    public static function liste(array $d): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM mitteilungen WHERE dokument = ? AND stand != 'zurueck' ORDER BY id DESC LIMIT 20");
        $s->execute([(int)$d['id']]);
        return array_map(static fn(array $m): array => $m + ['fremd' => $m['patient'] !== self::pruefwert($d)], $s->fetchAll());
    }

    /** Ergebnisse des Nachrichten-Ausgangs holen (Dienst verarbeiten und beim Öffnen). Scheitert eine, ist ein erledigtes Dokument wieder offen. */
    public static function abgleichen(\PraxisherzModul $k, int $dokument = 0): int {
        $pdo = Speicher::pdo();
        $n = 0;
        foreach ($pdo->query("SELECT * FROM mitteilungen WHERE stand = 'wartet'" . ($dokument > 0 ? ' AND dokument = ' . $dokument : '') . ' ORDER BY id LIMIT 200')->fetchAll() as $m) {
            $e = $k->nachricht((string)$m['job']);
            $stand = in_array($e['stand'], ['gesendet', 'fehler'], true) ? $e['stand'] : ((int)$m['zeit'] < time() - self::WARTEN ? 'unklar' : '');
            if ($stand === '') continue;
            $s = $pdo->prepare("UPDATE mitteilungen SET stand = ?, meldung = ? WHERE id = ? AND stand = 'wartet'");
            $s->execute([$stand, $stand === 'fehler' ? mb_substr($e['meldung'], 0, 200) : '', (int)$m['id']]);
            if ($s->rowCount() !== 1) continue;
            $n++;
            if ($stand !== 'fehler') continue;
            $d = Dokumente::eins((int)$m['dokument']);
            if ($d) Dokumente::setzen((int)$d['id'], ['geaendert' => time()]);
            if ($d && $d['status'] === 'erledigt') Dokumente::setzen((int)$d['id'], ['status' => (int)$d['vidiert_zeit'] ? 'vidiert' : 'offen', 'erledigt' => 0, 'erledigt_von' => '']);
            Dokumente::vermerken((int)$m['dokument'], '', 'Nachricht an den Patienten nicht verschickt' . ($d && $d['status'] === 'erledigt' ? ', deshalb wieder offen' : ''));
        }
        return $n;
    }

    /** Dokumente, deren jüngste Nachricht nicht hinausging. @return list<int> */
    public static function gescheitert(): array {
        return array_map('intval', Speicher::pdo()->query("SELECT m.dokument FROM mitteilungen m JOIN dokumente d ON d.id = m.dokument WHERE d.status != 'papierkorb' AND m.stand = 'fehler'
            AND NOT EXISTS (SELECT 1 FROM mitteilungen x WHERE x.dokument = m.dokument AND x.id > m.id AND x.stand NOT IN ('zurueck','fehler') AND x.weg != 'bogen') GROUP BY m.dokument ORDER BY m.dokument DESC LIMIT 100")->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Fehler abhaken („Ich habe angerufen“). */
    public static function abhaken(int $id, array $wer): void {
        $s = Speicher::pdo()->prepare("UPDATE mitteilungen SET stand = 'geklaert' WHERE dokument = ? AND stand = 'fehler'");
        $s->execute([$id]);
        if ($s->rowCount() > 0) Dokumente::vermerken($id, (string)$wer['name'], 'Patient anders erreicht');
    }

    /**
     * Zeilen für den Karteieintrag: „Patient informiert am 24.12.2026 per SMS: Unauffällig“. Solange sie nicht sicher hinausging (gleich nach dem Vidieren, „Rückgängig“
     * geht noch), steht dort nur, dass sie angeordnet ist. @return list<string>
     */
    public static function akteZeilen(array $d): array {
        $o = [];
        foreach (array_reverse(self::liste($d)) as $m) if ($m['weg'] !== 'bogen' && !$m['fremd'] && in_array($m['stand'], ['wartet', 'gesendet'], true)) $o[] = ($m['stand'] === 'gesendet' ? 'Patient informiert am ' : 'Nachricht an den Patienten angeordnet am ') . date('d.m.Y', (int)$m['zeit']) . ' per ' . self::WEGE[$m['weg']] . ': ' . self::TEXTE[$m['text']];
        return $o;
    }
}
