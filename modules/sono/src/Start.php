<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Start aus T2med (praxisherz://?aktion=sono…, zentraler Starter der Basis → POST /starter/sono): Patient aus T2med lesen, Patient und
 * Zugriffstoken (verschlüsselt) je Kontext 4 Stunden merken (für den Auftrag und zum Zurückschreiben des Befunds) und einen einmaligen
 * Startcode für die Weiterleitung liefern. T2med schickt von sich aus nichts; der Auftrag entsteht durch diesen Aufruf aus der Patientenakte.
 */
final class Start {
    public const GUELTIG = 300;

    /** So lange wartet das Einlösen höchstens auf den Patienten aus T2med (der Abruf läuft nach der Antwort an den Starter). */
    public const LADEN_SEKUNDEN = 25;

    /**
     * Schneller Start: Antwort an den Starter sofort, den Patienten lädt derselbe PHP-Prozess danach (fastcgi_finish_request), während der
     * Browser schon öffnet. Außerhalb von PHP-FPM (Tests, Kommandozeile) wird gleich geladen.
     */
    /** Patient sofort laden (Übernahme aus einem anderen Modul: dort wartet der Browser schon im selben Aufruf). */
    public static bool $sofort = false;

    private static function nachDerAntwort(\Closure $laden): void {
        if (self::$sofort || PHP_SAPI !== 'fpm-fcgi' || !function_exists('fastcgi_finish_request')) { $laden(); return; }
        register_shutdown_function(static function () use ($laden): void { fastcgi_finish_request(); $laden(); });
    }

    /** Fehler beim Laden am Startcode vermerken (Text ohne Token; erscheint beim Einlösen im Browser). */
    private static function ladefehler(string $hash, \Throwable $e): void {
        $text = $e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Der Patient ließ sich nicht aus T2med laden. Bitte erneut aus T2med öffnen.';
        if (!($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException)) error_log('starter: ' . get_class($e));
        Speicher::pdo()->prepare('UPDATE starts SET laedt = 0, fehler = ? WHERE hash = ?')->execute([mb_substr($text, 0, 1000), $hash]);
    }

    /** Wartet (ohne Sperre), bis der Patient zum Startcode geladen ist; höchstens LADEN_SEKUNDEN. */
    private static function warten(string $hash, int $jetzt): void {
        $frist = microtime(true) + self::LADEN_SEKUNDEN;
        $s = Speicher::pdo()->prepare('SELECT laedt FROM starts WHERE hash = ? AND bis >= ?');
        while (microtime(true) < $frist) {
            $s->execute([$hash, $jetzt]);
            $laedt = $s->fetchColumn();
            $s->closeCursor();
            if ($laedt === false || (int)$laedt === 0) return;
            usleep(100000);
        }
    }
    public const KONTEXT_DAUER = 4 * 3600;
    /** Aktionen aus T2med (praxisherz://?aktion=…, module.toml [[starters]]). */
    public const AKTION_ARCHIV = 'sono-archiv';
    /** Schnellstart-Knöpfe: Aktion → Vorgabe der Untersuchungsart (Einstellung „schnell_<n>“). */
    public const SCHNELL = ['sono-schnell-1' => [1, 'abdomen'], 'sono-schnell-2' => [2, 'echo'], 'sono-schnell-3' => [3, 'schilddruese']];

    public static function schnellArt(int $n): string {
        $vorgabe = 'abdomen';
        foreach (self::SCHNELL as [$nr, $art]) if ($nr === $n) $vorgabe = $art;
        $art = Speicher::wert('schnell_' . $n, $vorgabe);
        return isset(Bausteine::ARTEN[$art]) ? $art : $vorgabe;
    }

    /** Ziel des Aufrufs aus der Aktion des Starters: '' (Aktion „sono“), 'archiv' oder 'neu:<art>'. */
    public static function ziel(string $aktion): string {
        if ($aktion === self::AKTION_ARCHIV) return 'archiv';
        return isset(self::SCHNELL[$aktion]) ? 'neu:' . self::schnellArt(self::SCHNELL[$aktion][0]) : '';
    }

    public static function geschlecht(string $fhir): string { return match ($fhir) { 'male' => 'm', 'female' => 'w', 'other' => 'd', default => '' }; }

    public static function anlegen(\PraxisherzModul $k, array $eingabe, Fhir $fhir, string $host, ?int $jetzt = null): array {
        $jetzt ??= time();
        $kontext = (string)($eingabe['context_id'] ?? '');
        $token = (string)($eingabe['oauth_token'] ?? '');
        $url = (string)($eingabe['fhir_base_url'] ?? '');
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if ($token === '' || strlen($token) > 16000) throw new \InvalidArgumentException('T2med hat kein Zugriffstoken übergeben.');
        if (!$fhir->erlaubt($url)) throw new \InvalidArgumentException('Die von T2med übergebene FHIR-Adresse ist in Praxisherz nicht freigegeben (Einrichtung → T2med → FHIR-Adresse).');
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $code = bin2hex(random_bytes(32));
        $hash = hash('sha256', $code);
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('DELETE FROM kontexte WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('INSERT INTO starts (hash, kontext, bis, ziel, laedt) VALUES (?, ?, ?, ?, 1)')->execute([$hash, $kontext, $jetzt + self::GUELTIG + self::LADEN_SEKUNDEN, self::ziel(is_string($eingabe['aktion'] ?? null) ? $eingabe['aktion'] : '')]);
        self::nachDerAntwort(static function () use ($k, $fhir, $kontext, $token, $hash, $jetzt): void {
            try {
                $p = $fhir->patient($kontext, $token);
                \PraxisherzPatienten::neu($p, 'Aufruf aus T2med');      // neue Patientennummer: gleich ins Verzeichnis (Wunsch des Nutzers 23.12.2026)
                // Nur was für Warteliste, Befund und Ordner gebraucht wird (keine Kontaktdaten, keine Anschrift)
                $patient = ['pid' => $p['id'], 'nummer' => $p['nummer'], 'name' => $p['name'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'],
                    'geburtsdatum' => $p['geburtsdatum'], 'geschlecht' => self::geschlecht((string)$p['geschlecht'])];
                $pdo = Speicher::pdo();
                $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
                    ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), $k->verschluesseln($token, 't2med'), $jetzt + self::KONTEXT_DAUER]);
                Studien::kontextAnhaengen($patient, $kontext, $jetzt);
                $pdo->prepare('UPDATE starts SET laedt = 0 WHERE hash = ?')->execute([$hash]);
            } catch (\Throwable $e) {
                self::ladefehler($hash, $e);
            }
        });
        // Direkt ins Modul (spart die Startseite der Basis); „&m=…“ braucht die Anmeldeseite der Basis, falls erst angemeldet werden muss.
        return ['url' => 'https://' . $host . sono_basis() . '/#launch=' . $code . '&m=sono'];
    }

    /**
     * Aufruf aus T2med als GDT-Datei: Patient aus der Datei, Kontext „gdt-…“ ohne Token, 24 Stunden gültig
     * (so lange nimmt die Basis das Ergebnis für diesen Auftrag an). Ziel (Archiv, Schnellstart) wie beim Aufruf über FHIR.
     */
    public static function ausGdt(\PraxisherzModul $k, array $eingabe, string $host, ?int $jetzt = null, ?array $g = null): array {
        $jetzt ??= time();
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $g ??= \PraxisherzGdt::anlegen($k, Speicher::$data, $eingabe, $jetzt);
        $p = $g['patient'];
        $patient = ['pid' => '', 'nummer' => $p['nummer'], 'name' => $p['name'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'],
            'geburtsdatum' => $p['geburtsdatum'], 'geschlecht' => self::geschlecht((string)$p['geschlecht']), 'gdt' => true];
        $code = bin2hex(random_bytes(32));
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('DELETE FROM kontexte WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$g['kontext'], (string)json_encode($patient, JSON_UNESCAPED_UNICODE), '', $jetzt + \PraxisherzGdt::GUELTIG]);
        $pdo->prepare('INSERT INTO starts (hash, kontext, bis, ziel, laedt) VALUES (?, ?, ?, ?, 0)')
            ->execute([hash('sha256', $code), $g['kontext'], $jetzt + self::GUELTIG, self::ziel(is_string($eingabe['aktion'] ?? null) ? $eingabe['aktion'] : '')]);
        Studien::kontextAnhaengen($patient, $g['kontext'], $jetzt);
        return ['url' => 'https://' . $host . sono_basis() . '/#launch=' . $code . '&m=sono'];
    }

    /**
     * Kontext aus der Anmeldung ohne Aufruf aus der Akte merken (ohne Token: das kurzlebige Zugangstoken der Basis gilt nur Minuten
     * und wird bei jedem Senden frisch gelesen). Gilt wie ein Aufruf aus T2med höchstens 4 Stunden. Liefert die Kontext-ID.
     */
    public static function ohneAkte(string $kontext, array $p, ?int $jetzt = null): string {
        \PraxisherzFhir::kontextPruefen($kontext);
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
        self::warten($h, $jetzt);
        $s = $pdo->prepare('SELECT kontext, ziel, laedt, fehler FROM starts WHERE hash = ? AND bis >= ?');
        $s->execute([$h, $jetzt]);
        $z = $s->fetch();
        $pdo->prepare('DELETE FROM starts WHERE hash = ?')->execute([$h]);
        if ($z && (int)$z['laedt'] === 1) return ['fehler' => 'T2med hat den Patienten nicht rechtzeitig geliefert (über ' . self::LADEN_SEKUNDEN . ' Sekunden). Bitte erneut aus T2med öffnen.'];
        if ($z && (string)$z['fehler'] !== '') return ['fehler' => (string)$z['fehler']];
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

    public static function token(\PraxisherzModul $k, string $kontext, ?int $jetzt = null): ?string {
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

    /**
     * Patient dieses Tabs an ein anderes Modul weitergeben (PraxisherzUebergabe der Basis), mit dem T2med-Zugang dieses Kontexts.
     * Liefert den Code für /<ziel>/#uebergabe=<code>.
     */
    public static function uebergeben(\PraxisherzModul $k, string $ziel, string $kontext, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        \PraxisherzFhir::kontextPruefen($kontext);
        if (\PraxisherzGdt::istKontext($kontext)) return \PraxisherzUebergabe::schreiben('sono', $ziel, $kontext, '', 0, '', $jetzt, Speicher::$data);
        return \PraxisherzUebergabe::schreiben('sono', $ziel, $kontext, self::token($k, $kontext, $jetzt) ?? '', (int)(self::patient($kontext, $jetzt)['bis'] ?? 0), '', $jetzt, '', self::patient($kontext, $jetzt) ?? []);
    }

    /** Übergabe aus einem anderen Modul einlösen: wie ein Aufruf aus T2med (Patient sofort laden); liefert den Startcode für einloesen(). */
    public static function ausUebergabe(\PraxisherzModul $k, string $von, string $code, Fhir $fhir, string $host, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        $d = \PraxisherzUebergabe::lesen($von, 'sono', $code, $jetzt);
        // Patient kam über GDT in ein anderes Modul: hier als Kontext „gdt-…“ ohne Messauftrag übernehmen; eine FHIR-Übergabe bleibt FHIR.
        if (\PraxisherzGdt::alsGdt($k, $d)) {
            $a = self::ausGdt($k, [], $host, $jetzt, \PraxisherzGdt::uebernehmen($k, Speicher::$data, $d, $jetzt));
            if (!preg_match('/#launch=([0-9a-f]{64})/', (string)$a['url'], $m)) throw new \RuntimeException('Übernahme nicht möglich.');
            return $m[1];
        }
        $basis = $d['basis'] !== '' && $fhir->erlaubt($d['basis']) ? $d['basis'] : $fhir->basisUrl();
        self::$sofort = true;
        try {
            $a = self::anlegen($k, ['context_id' => $d['kontext'], 'oauth_token' => $d['token'], 'fhir_base_url' => $basis], $fhir, $host, $jetzt);
        } finally {
            self::$sofort = false;
        }
        // Der Zugang endet wie beim ursprünglichen Aufruf aus T2med, nicht später.
        Speicher::pdo()->prepare('UPDATE kontexte SET bis = ? WHERE kontext = ? AND bis > ?')->execute([$d['bis'], $d['kontext'], $d['bis']]);
        if (!preg_match('/#launch=([0-9a-f]{64})/', (string)$a['url'], $m)) throw new \RuntimeException('Übernahme nicht möglich.');
        return $m[1];
    }
}
