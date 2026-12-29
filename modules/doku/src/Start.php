<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/**
 * Start aus T2med (zentraler Starter der Basis → POST /starter/doku). Zwei Wege, beide enden im selben einmaligen Startcode:
 *  - ausGdt(): Auftrag als GDT-Datei. Patient und PC stehen in der Datei, der Rückweg gilt 24 Stunden.
 *  - anlegen(): Link praxisherz://?aktion=doku mit FHIR-Kontext und Token (nur mit freigeschalteter T2med-API), 4 Stunden.
 * Patient und Token liegen nur verschlüsselt je Kontext.
 */
final class Start {
    public const GUELTIG = 300;
    /** So lange wartet das Einlösen höchstens auf den Patienten aus T2med (der Abruf läuft nach der Antwort an den Starter). */
    public const LADEN_SEKUNDEN = 25;
    public const KONTEXT_DAUER = 4 * 3600;

    /** Antwort an den Starter sofort, den Patienten lädt derselbe PHP-Prozess danach; außerhalb von PHP-FPM (Tests) gleich. */
    private static function nachDerAntwort(\Closure $laden): void {
        if (PHP_SAPI !== 'fpm-fcgi' || !function_exists('fastcgi_finish_request')) { $laden(); return; }
        register_shutdown_function(static function () use ($laden): void { fastcgi_finish_request(); $laden(); });
    }

    /** Fehler beim Laden am Startcode vermerken (Text ohne Token; erscheint beim Einlösen im Browser). */
    private static function ladefehler(string $hash, \Throwable $e): void {
        $fuerMenschen = $e instanceof \RuntimeException && !$e instanceof \PDOException || $e instanceof \InvalidArgumentException;
        if (!$fuerMenschen) error_log('doku starter: ' . get_class($e));
        Speicher::pdo()->prepare('UPDATE starts SET laedt = 0, fehler = ? WHERE hash = ?')
            ->execute([mb_substr($fuerMenschen ? $e->getMessage() : 'Der Patient ließ sich nicht aus T2med laden. Bitte erneut aus T2med öffnen.', 0, 1000), $hash]);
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

    private static function hostPruefen(string $host): void {
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
    }

    /** Nur was für Anzeige und Rückweg gebraucht wird (keine Kontaktdaten, keine Anschrift). */
    private static function patientKurz(array $p): array {
        return ['pid' => (string)$p['id'], 'nummer' => (string)$p['nummer'], 'name' => (string)$p['name'], 'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'],
            'geburtsdatum' => (string)$p['geburtsdatum'], 'geschlecht' => (string)$p['geschlecht']];
    }

    private static function code(string $kontext, int $bis, int $laedt): array {
        $code = bin2hex(random_bytes(32));
        $hash = hash('sha256', $code);
        Speicher::pdo()->prepare('INSERT INTO starts (hash, kontext, bis, laedt) VALUES (?, ?, ?, ?)')->execute([$hash, $kontext, $bis, $laedt]);
        return [$code, $hash];
    }

    private static function merken(\PraxisherzModul $k, string $kontext, array $patient, string $token, int $bis): void {
        Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$kontext, $k->verschluesseln((string)json_encode($patient, JSON_UNESCAPED_UNICODE), 'patient'), $token === '' ? '' : $k->verschluesseln($token, 't2med'), $bis]);
    }

    private static function altesWeg(int $jetzt): void {
        foreach (['starts', 'kontexte'] as $t) Speicher::pdo()->prepare("DELETE FROM $t WHERE bis < ?")->execute([$jetzt]);
    }

    /** Aufruf aus T2med als GDT-Datei: Kontext „gdt-…“ ohne Token, gültig so lange, wie die Basis das Ergebnis für diesen Auftrag annimmt. */
    public static function ausGdt(\PraxisherzModul $k, array $eingabe, string $host, ?int $jetzt = null): array {
        $jetzt ??= time();
        self::hostPruefen($host);
        $g = \PraxisherzGdt::anlegen($k, Speicher::$data, $eingabe, $jetzt);
        self::altesWeg($jetzt);
        self::merken($k, $g['kontext'], self::patientKurz($g['patient']), '', $jetzt + \PraxisherzGdt::GUELTIG);
        [$code] = self::code($g['kontext'], $jetzt + self::GUELTIG, 0);
        return self::ziel($host, $code);
    }

    /** Aufruf mit FHIR-Kontext (Link aus T2med): Patient laden, während der Browser schon öffnet. */
    public static function anlegen(\PraxisherzModul $k, array $eingabe, \PraxisherzFhir $fhir, string $host, ?int $jetzt = null): array {
        $jetzt ??= time();
        $text = static fn(string $n): string => is_string($eingabe[$n] ?? null) ? $eingabe[$n] : '';
        $kontext = $text('context_id');
        $token = $text('oauth_token');
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext) || str_starts_with($kontext, \PraxisherzGdt::PRAEFIX)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if ($token === '' || strlen($token) > 16000) throw new \InvalidArgumentException('T2med hat kein Zugriffstoken übergeben.');
        if (!$fhir->erlaubt($text('fhir_base_url'))) throw new \InvalidArgumentException('Die von T2med übergebene FHIR-Adresse ist in Praxisherz nicht freigegeben (Einrichtung → T2med → FHIR-Adresse).');
        self::hostPruefen($host);
        self::altesWeg($jetzt);
        [$code, $hash] = self::code($kontext, $jetzt + self::GUELTIG + self::LADEN_SEKUNDEN, 1);
        self::nachDerAntwort(static function () use ($k, $fhir, $kontext, $token, $hash, $jetzt): void {
            try {
                $p = $fhir->patient($kontext, $token);
                \PraxisherzPatienten::neu($p, 'Aufruf aus T2med');
                self::merken($k, $kontext, self::patientKurz($p), $token, $jetzt + self::KONTEXT_DAUER);
                Speicher::pdo()->prepare('UPDATE starts SET laedt = 0 WHERE hash = ?')->execute([$hash]);
            } catch (\Throwable $e) {
                self::ladefehler($hash, $e);
            }
        });
        return self::ziel($host, $code);
    }

    /** Direkt ins Modul; „&m=…“ braucht die Anmeldeseite der Basis, falls erst angemeldet werden muss. */
    private static function ziel(string $host, string $code): array { return ['url' => 'https://' . $host . doku_basis() . '/#launch=' . $code . '&m=doku']; }

    /** Startcode einmal einlösen: Patient mit „kontext“ und „bis“, ['fehler' => …] oder null (abgelaufen, schon benutzt). */
    public static function einloesen(\PraxisherzModul $k, string $code, ?int $jetzt = null): ?array {
        if (!preg_match('/^[0-9a-f]{64}$/D', $code)) return null;
        $jetzt ??= time();
        $h = hash('sha256', $code);
        self::warten($h, $jetzt);
        $z = Speicher::ganz(static function (\PDO $pdo) use ($h, $jetzt): array|false {
            $s = $pdo->prepare('SELECT kontext, laedt, fehler FROM starts WHERE hash = ? AND bis >= ?');
            $s->execute([$h, $jetzt]);
            $z = $s->fetch();
            $s->closeCursor();
            $pdo->prepare('DELETE FROM starts WHERE hash = ?')->execute([$h]);
            return $z;
        });
        if (!$z) return null;
        if ((int)$z['laedt'] === 1) return ['fehler' => 'T2med hat den Patienten nicht rechtzeitig geliefert (über ' . self::LADEN_SEKUNDEN . ' Sekunden). Bitte erneut aus T2med öffnen.'];
        if ((string)$z['fehler'] !== '') return ['fehler' => (string)$z['fehler']];
        return self::patient($k, (string)$z['kontext'], $jetzt);
    }

    /** Patient dieses Tabs an ein anderes Modul weitergeben, mit dem Zugang dieses Kontexts; liefert den Code der Übergabe (PraxisherzUebergabe der Basis). */
    public static function uebergeben(\PraxisherzModul $k, string $ziel, string $kontext, ?int $jetzt = null): string {
        $jetzt ??= time();
        \PraxisherzFhir::kontextPruefen($kontext);
        if (\PraxisherzGdt::istKontext($kontext)) return \PraxisherzUebergabe::schreiben('doku', $ziel, $kontext, '', 0, '', $jetzt, Speicher::$data);
        $p = self::patient($k, $kontext, $jetzt) ?? [];
        return \PraxisherzUebergabe::schreiben('doku', $ziel, $kontext, self::token($k, $kontext, $jetzt), (int)($p['bis'] ?? 0), '', $jetzt, '', $p);
    }

    /**
     * Patient aus einem anderen Modul dieses Tabs übernehmen (Patient mit „kontext“ und „bis“). Legt kein Gespräch an: Das entsteht erst mit der Aufnahme.
     * Der Zugang endet wie beim ursprünglichen Aufruf aus T2med, nicht später.
     */
    public static function ausUebergabe(\PraxisherzModul $k, string $von, string $code, \Closure $fhir, ?int $jetzt = null): array {
        $jetzt ??= time();
        $d = \PraxisherzUebergabe::lesen($von, 'doku', $code, $jetzt);
        self::altesWeg($jetzt);
        if (\PraxisherzGdt::alsGdt($k, $d)) {
            $g = \PraxisherzGdt::uebernehmen($k, Speicher::$data, $d, $jetzt);
            self::merken($k, $g['kontext'], self::patientKurz($g['patient']), '', min($jetzt + \PraxisherzGdt::GUELTIG, (int)$d['bis']));
            return self::patient($k, $g['kontext'], $jetzt) ?? throw new \RuntimeException('Übernahme nicht möglich.');
        }
        $p = $fhir()->patient((string)$d['kontext'], (string)$d['token']);
        self::merken($k, (string)$d['kontext'], self::patientKurz($p), (string)$d['token'], min((int)$d['bis'], $jetzt + self::KONTEXT_DAUER));
        return self::patient($k, (string)$d['kontext'], $jetzt) ?? throw new \RuntimeException('Übernahme nicht möglich.');
    }

    /** Was der Browser vom Patienten dieses Tabs merkt (Praxisherz.patient), nie ein Token. */
    public static function fuersTab(array $p): array {
        return array_intersect_key($p, array_flip(['kontext', 'name', 'vorname', 'nachname', 'geburtsdatum', 'nummer', 'geschlecht'])) + ['gdt' => \PraxisherzGdt::istKontext((string)$p['kontext'])];
    }

    /** Patient eines gültigen Kontexts (mit „kontext“ und „bis“), sonst null. */
    public static function patient(\PraxisherzModul $k, string $kontext, ?int $jetzt = null): ?array {
        $z = self::zeile($kontext, $jetzt);
        if (!$z) return null;
        try { $p = json_decode($k->entschluesseln((string)$z['patient'], 'patient'), true); } catch (\Throwable) { return null; }
        return is_array($p) ? $p + ['kontext' => $kontext, 'bis' => (int)$z['bis']] : null;
    }

    /** FHIR-Token des Kontexts; '' bei GDT, abgelaufen oder nicht lesbar. */
    public static function token(\PraxisherzModul $k, string $kontext, ?int $jetzt = null): string {
        $wert = (string)(self::zeile($kontext, $jetzt)['token'] ?? '');
        if ($wert === '') return '';
        try { return $k->entschluesseln($wert, 't2med'); } catch (\Throwable) { return ''; }
    }

    private static function zeile(string $kontext, ?int $jetzt): ?array {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) return null;
        $s = Speicher::pdo()->prepare('SELECT patient, token, bis FROM kontexte WHERE kontext = ? AND bis >= ?');
        $s->execute([$kontext, $jetzt ?? time()]);
        return $s->fetch() ?: null;
    }
}
