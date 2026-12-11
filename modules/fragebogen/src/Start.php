<?php
declare(strict_types=1);
namespace KienzleFragebogen;

/**
 * Start aus T2med (Schema praxisherz-fragebogen://, zentraler Starter der Basis → POST /starter/fragebogen): Patient aus T2med lesen,
 * Patient und Zugriffstoken (verschlüsselt) je Kontext 4 Stunden merken (zum Einladen und zum Ablegen des PDFs) und einen einmaligen
 * Startcode für die Weiterleitung liefern.
 */
final class Start {
    public const GUELTIG = 300;
    public const KONTEXT_DAUER = 4 * 3600;
    /** Zweiter Knopf in T2med: öffnet mit dem Patienten gleich die Score-Seite. */
    public const SCHEMA_SCORES = 'praxisherz-scores';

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
        $patient = ['pid' => $p['id'], 'nummer' => (string)($p['nummer'] ?? ''), 'name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'email' => $p['email'],
            'geschlecht' => Boegen::geschlecht((string)($p['geschlecht'] ?? ''))];
        $code = bin2hex(random_bytes(32));
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('DELETE FROM kontexte WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), $k->verschluesseln($token, 't2med'), $jetzt + self::KONTEXT_DAUER]);
        $pdo->prepare('INSERT INTO starts (hash, kontext, bis, ziel) VALUES (?, ?, ?, ?)')
            ->execute([hash('sha256', $code), $kontext, $jetzt + self::GUELTIG, ($eingabe['schema'] ?? '') === self::SCHEMA_SCORES ? 'scores' : '']);
        return ['url' => 'https://' . $host . '/#launch=' . $code . '&m=fragebogen'];
    }

    /**
     * Kontext aus der Anmeldung ohne Aufruf aus der Akte merken (ohne Token: das kurzlebige Zugangstoken der Basis wird bei jedem Lauf
     * frisch gelesen), höchstens 4 Stunden wie ein Aufruf aus T2med. Liefert den Patienten mit „kontext“ wie patient().
     */
    public static function ohneAkte(string $kontext, array $p, ?int $jetzt = null): array {
        \KienzleFhir::kontextPruefen($kontext);
        $jetzt ??= time();
        $patient = ['pid' => $p['id'], 'nummer' => (string)($p['nummer'] ?? ''), 'name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'email' => $p['email'],
            'geschlecht' => Boegen::geschlecht((string)($p['geschlecht'] ?? '')), 'ohne_akte' => true];
        Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), '', $jetzt + self::KONTEXT_DAUER]);
        return self::patient($kontext, $jetzt) ?? throw new \RuntimeException('Kontext ließ sich nicht merken.');
    }

    /** Startcode einmal einlösen: Patient mit Kontext und „ziel“ ('' oder 'scores'), oder null. */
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

    /** Gehört der ausgefüllte Bogen zu diesem T2med-Patienten? Mit T2med-Kennung genau, sonst Name und Geburtsdatum. */
    public static function passt(array $e, array $patient): bool {
        if ($e['pid'] !== '') return $e['pid'] === (string)($patient['pid'] ?? '');
        $norm = static fn(string $s): string => mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $s)));
        return $e['geburtsdatum'] !== '' && $e['geburtsdatum'] === ($patient['geburtsdatum'] ?? '') && $norm($e['name']) === $norm((string)($patient['name'] ?? ''));
    }
}
