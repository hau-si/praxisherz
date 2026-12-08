<?php
declare(strict_types=1);
namespace KienzleSono;

/**
 * Start aus T2med (Schema praxisherz-sono://, zentraler Starter der Basis → POST /starter/sono): Patient aus T2med lesen, Patient und
 * Zugriffstoken (verschlüsselt) je Kontext 4 Stunden merken (für den Auftrag und zum Zurückschreiben des Befunds) und einen einmaligen
 * Startcode für die Weiterleitung liefern. T2med schickt von sich aus nichts; der Auftrag entsteht durch diesen Aufruf aus der Patientenakte.
 */
final class Start {
    public const GUELTIG = 300;
    public const KONTEXT_DAUER = 4 * 3600;
    public const SCHEMA_ARCHIV = 'praxisherz-sono-archiv';
    /** Schnellstart-Knöpfe: Schema → Vorgabe der Untersuchungsart (Einstellung „schnell_<n>“). */
    public const SCHNELL = ['praxisherz-sono-1' => [1, 'abdomen'], 'praxisherz-sono-2' => [2, 'echo'], 'praxisherz-sono-3' => [3, 'schilddruese']];

    public static function schnellArt(int $n): string {
        $vorgabe = 'abdomen';
        foreach (self::SCHNELL as [$nr, $art]) if ($nr === $n) $vorgabe = $art;
        $art = Speicher::wert('schnell_' . $n, $vorgabe);
        return isset(Bausteine::ARTEN[$art]) ? $art : $vorgabe;
    }

    /** Ziel des Aufrufs aus dem Schema des Starters: '' (Sono wie bisher), 'archiv' oder 'neu:<art>'. */
    public static function ziel(string $schema): string {
        if ($schema === self::SCHEMA_ARCHIV) return 'archiv';
        return isset(self::SCHNELL[$schema]) ? 'neu:' . self::schnellArt(self::SCHNELL[$schema][0]) : '';
    }

    public static function geschlecht(string $fhir): string { return match ($fhir) { 'male' => 'm', 'female' => 'w', 'other' => 'd', default => '' }; }

    public static function anlegen(\KienzleModul $k, array $eingabe, Fhir $fhir, string $host, ?int $jetzt = null): array {
        $jetzt ??= time();
        $kontext = (string)($eingabe['context_id'] ?? '');
        $token = (string)($eingabe['oauth_token'] ?? '');
        $url = (string)($eingabe['fhir_base_url'] ?? '');
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if ($token === '' || strlen($token) > 16000) throw new \InvalidArgumentException('T2med hat kein Zugriffstoken übergeben.');
        if (!$fhir->erlaubt($url)) throw new \InvalidArgumentException('Die von T2med übergebene FHIR-Adresse ist in Praxisherz nicht freigegeben (Einrichtung → T2med).');
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $p = $fhir->patient($kontext, $token);
        // Nur was für Warteliste, Befund und Ordner gebraucht wird (keine Kontaktdaten, keine Anschrift)
        $patient = ['pid' => $p['id'], 'nummer' => $p['nummer'], 'name' => $p['name'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'],
            'geburtsdatum' => $p['geburtsdatum'], 'geschlecht' => self::geschlecht((string)$p['geschlecht'])];
        $code = bin2hex(random_bytes(32));
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('DELETE FROM kontexte WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), $k->verschluesseln($token, 't2med'), $jetzt + self::KONTEXT_DAUER]);
        $pdo->prepare('INSERT INTO starts (hash, kontext, bis, ziel) VALUES (?, ?, ?, ?)')->execute([hash('sha256', $code), $kontext, $jetzt + self::GUELTIG, self::ziel(is_string($eingabe['schema'] ?? null) ? $eingabe['schema'] : '')]);
        Studien::kontextAnhaengen($patient, $kontext, $jetzt);
        return ['url' => 'https://' . $host . '/#launch=' . $code . '&m=sono'];
    }

    /**
     * Kontext aus der Anmeldung ohne Aufruf aus der Akte merken (ohne Token: das kurzlebige Zugangstoken der Basis gilt nur Minuten
     * und wird bei jedem Senden frisch gelesen). Gilt wie ein Aufruf aus T2med höchstens 4 Stunden. Liefert die Kontext-ID.
     */
    public static function ohneAkte(string $kontext, array $p, ?int $jetzt = null): string {
        \KienzleFhir::kontextPruefen($kontext);
        $jetzt ??= time();
        $patient = ['pid' => $p['id'], 'nummer' => $p['nummer'], 'name' => $p['name'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'],
            'geburtsdatum' => $p['geburtsdatum'], 'geschlecht' => self::geschlecht((string)$p['geschlecht']), 'ohne_akte' => true];
        Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), '', $jetzt + self::KONTEXT_DAUER]);
        return $kontext;
    }

    /** Startcode einmal einlösen: Patient mit Kontext und „ziel“, oder null. */
    public static function einloesen(string $code, ?int $jetzt = null): ?array {
        if (!preg_match('/^[0-9a-f]{64}$/D', $code)) return null;
        $jetzt ??= time();
        $pdo = Speicher::pdo();
        $h = hash('sha256', $code);
        $s = $pdo->prepare('SELECT kontext, ziel FROM starts WHERE hash = ? AND bis >= ?');
        $s->execute([$h, $jetzt]);
        $z = $s->fetch();
        $pdo->prepare('DELETE FROM starts WHERE hash = ?')->execute([$h]);
        $p = $z ? self::patient((string)$z['kontext'], $jetzt) : null;
        return $p ? $p + ['ziel' => (string)$z['ziel']] : null;
    }

    /** Patient eines gültigen Kontexts (mit „kontext“ und „bis“), sonst null. */
    public static function patient(string $kontext, ?int $jetzt = null): ?array {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) return null;
        $s = Speicher::pdo()->prepare('SELECT patient, bis FROM kontexte WHERE kontext = ? AND bis >= ?');
        $s->execute([$kontext, $jetzt ?? time()]);
        $z = $s->fetch();
        $p = $z ? json_decode($z['patient'], true) : null;
        return is_array($p) ? $p + ['kontext' => $kontext, 'bis' => (int)$z['bis']] : null;
    }

    /** Neuester gültiger Kontext aus T2med für denselben Patienten wie $s (gleiche Patientennummer bzw. Name und Geburtsdatum), sonst ''. */
    public static function kontextFuer(array $s, ?int $jetzt = null): string {
        $q = Speicher::pdo()->prepare('SELECT kontext, patient FROM kontexte WHERE bis >= ? ORDER BY bis DESC LIMIT 200');
        $q->execute([$jetzt ?? time()]);
        foreach ($q->fetchAll() as $z) {
            $p = json_decode((string)$z['patient'], true);
            if (is_array($p) && Studien::gleicherPatient($s, $p + ['nummer' => '', 'name' => '', 'geburtsdatum' => ''])) return (string)$z['kontext'];
        }
        return '';
    }

    public static function token(\KienzleModul $k, string $kontext, ?int $jetzt = null): ?string {
        if (self::patient($kontext, $jetzt) === null) return null;
        $s = Speicher::pdo()->prepare('SELECT token FROM kontexte WHERE kontext = ?');
        $s->execute([$kontext]);
        $wert = (string)$s->fetchColumn();
        if ($wert === '') return null;                         // Kontext aus der Anmeldung ohne Aufruf aus der Akte: Token der Basis
        try {
            return $k->entschluesseln($wert, 't2med');
        } catch (\Throwable) {
            return null;
        }
    }
}
