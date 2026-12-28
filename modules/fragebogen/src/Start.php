<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Start aus T2med (praxisherz://?aktion=fragebogen…, zentraler Starter der Basis → POST /starter/fragebogen): Patient aus T2med lesen,
 * Patient und Zugriffstoken (verschlüsselt) je Kontext 4 Stunden merken (zum Einladen und zum Ablegen des PDFs) und einen einmaligen
 * Startcode für die Weiterleitung liefern.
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
    /** Zweiter Einstieg aus T2med (praxisherz://?aktion=fragebogen-scores): öffnet mit dem Patienten gleich die Score-Seite. */
    public const AKTION_SCORES = 'fragebogen-scores';
    /** Dritter Einstieg (praxisherz://?aktion=fragebogen-geri): öffnet mit dem Patienten gleich das Geri-Assessment. */
    public const AKTION_GERI = 'fragebogen-geri';

    /** Wohin der Startcode führt: '' = Startseite, 'scores' oder 'geri' (fragebogen.js). */
    private static function ziel(array $eingabe): string { return [self::AKTION_SCORES => 'scores', self::AKTION_GERI => 'geri'][(string)($eingabe['aktion'] ?? '')] ?? ''; }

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
        self::aufraeumen($pdo, $jetzt);
        $pdo->prepare('INSERT INTO starts (hash, kontext, bis, ziel, laedt) VALUES (?, ?, ?, ?, 1)')->execute([$hash, $kontext, $jetzt + self::GUELTIG + self::LADEN_SEKUNDEN, self::ziel($eingabe)]);
        self::nachDerAntwort(static function () use ($k, $fhir, $kontext, $token, $hash, $jetzt): void {
            try {
                $p = $fhir->patient($kontext, $token);
                \PraxisherzPatienten::neu($p, 'Aufruf aus T2med');      // neue Patientennummer: gleich ins Verzeichnis (Wunsch des Nutzers 23.12.2026)
                $patient = ['pid' => $p['id'], 'nummer' => (string)($p['nummer'] ?? ''), 'name' => $p['name'], 'nachname' => (string)($p['nachname'] ?? ''), 'vorname' => (string)($p['vorname'] ?? ''), 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'email' => $p['email'], 'telefone' => $p['telefone'] ?? [], 'emails' => $p['emails'] ?? [],
                    'geschlecht' => Boegen::geschlecht((string)($p['geschlecht'] ?? ''))];
                $pdo = Speicher::pdo();
                $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
                    ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), $k->verschluesseln($token, 't2med'), $jetzt + self::KONTEXT_DAUER]);
                $pdo->prepare('UPDATE starts SET laedt = 0 WHERE hash = ?')->execute([$hash]);
            } catch (\Throwable $e) {
                self::ladefehler($hash, $e);
            }
        });
        // Direkt ins Modul (spart die Startseite der Basis); „&m=…“ braucht die Anmeldeseite der Basis, falls erst angemeldet werden muss.
        return ['url' => 'https://' . $host . fb_basis() . '/#launch=' . $code . '&m=fragebogen'];
    }

    /**
     * Aufruf aus T2med als GDT-Datei: Patient aus der Datei, Kontext „gdt-…“ ohne Token, 24 Stunden gültig
     * (so lange nimmt die Basis das Ergebnis für diesen Auftrag an). Keine Kontaktdaten (GDT liefert sie nicht mit).
     */
    public static function ausGdt(\PraxisherzModul $k, array $eingabe, string $host, ?int $jetzt = null, ?array $g = null): array {
        $jetzt ??= time();
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $g ??= \PraxisherzGdt::anlegen($k, Speicher::$data, $eingabe, $jetzt);
        $p = $g['patient'];
        $patient = ['pid' => '', 'nummer' => $p['nummer'], 'name' => $p['name'], 'nachname' => (string)($p['nachname'] ?? ''), 'vorname' => (string)($p['vorname'] ?? ''), 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'email' => $p['email'], 'telefone' => $p['telefone'] ?? [], 'emails' => $p['emails'] ?? [],
            'geschlecht' => Boegen::geschlecht((string)$p['geschlecht']), 'gdt' => true];
        $code = bin2hex(random_bytes(32));
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        self::aufraeumen($pdo, $jetzt);
        $pdo->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$g['kontext'], (string)json_encode($patient, JSON_UNESCAPED_UNICODE), '', $jetzt + \PraxisherzGdt::GUELTIG]);
        $pdo->prepare('INSERT INTO starts (hash, kontext, bis, ziel, laedt) VALUES (?, ?, ?, ?, 0)')
            ->execute([hash('sha256', $code), $g['kontext'], $jetzt + self::GUELTIG, self::ziel($eingabe)]);
        return ['url' => 'https://' . $host . fb_basis() . '/#launch=' . $code . '&m=fragebogen'];
    }

    /**
     * Kontext aus der Anmeldung ohne Aufruf aus der Akte merken (ohne Token: das kurzlebige Zugangstoken der Basis wird bei jedem Lauf
     * frisch gelesen), höchstens 4 Stunden wie ein Aufruf aus T2med. Liefert den Patienten mit „kontext“ wie patient().
     */
    public static function ohneAkte(string $kontext, array $p, ?int $jetzt = null): array {
        \PraxisherzFhir::kontextPruefen($kontext);
        $jetzt ??= time();
        $patient = ['pid' => $p['id'], 'nummer' => (string)($p['nummer'] ?? ''), 'name' => $p['name'], 'nachname' => (string)($p['nachname'] ?? ''), 'vorname' => (string)($p['vorname'] ?? ''), 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'email' => $p['email'], 'telefone' => $p['telefone'] ?? [], 'emails' => $p['emails'] ?? [],
            'geschlecht' => Boegen::geschlecht((string)($p['geschlecht'] ?? '')), 'ohne_akte' => true];
        Speicher::pdo()->prepare('INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES (?, ?, ?, ?)')
            ->execute([$kontext, (string)json_encode($patient, JSON_UNESCAPED_UNICODE), '', $jetzt + self::KONTEXT_DAUER]);
        return self::patient($kontext, $jetzt) ?? throw new \RuntimeException('Kontext ließ sich nicht merken.');
    }

    /** Startcode einmal einlösen: Patient mit Kontext und „ziel“ ('', 'scores' oder 'geri'), oder null. */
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

    /** So lange bleibt der Patient eines abgelaufenen Aufrufs bekannt (ohne Token), damit Scores noch per Device Flow oder GDT abgelegt werden können. */
    public const NACHLAUF = 8 * 3600;

    public static function aufraeumen(\PDO $pdo, int $jetzt): void {
        $pdo->prepare("UPDATE kontexte SET token = '' WHERE bis < ? AND token <> ''")->execute([$jetzt]);
        $pdo->prepare('DELETE FROM kontexte WHERE bis < ?')->execute([$jetzt - self::NACHLAUF]);
    }

    /** Patient eines gültigen Kontexts (mit „kontext“ und „bis“), sonst null. $nachlauf = Sekunden, die der Aufruf schon abgelaufen sein darf. */
    public static function patient(string $kontext, ?int $jetzt = null, int $nachlauf = 0): ?array {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) return null;
        $s = Speicher::pdo()->prepare('SELECT patient, bis FROM kontexte WHERE kontext = ? AND bis >= ?');
        $s->execute([$kontext, ($jetzt ?? time()) - $nachlauf]);
        $z = $s->fetch();
        $p = $z ? json_decode($z['patient'], true) : null;
        return is_array($p) ? $p + ['kontext' => $kontext, 'bis' => (int)$z['bis']] : null;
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

    /** Gehört der ausgefüllte Bogen zu diesem T2med-Patienten? Mit T2med-Kennung genau, sonst Name und Geburtsdatum. */
    public static function passt(array $e, array $patient): bool {
        if ($e['pid'] !== '') return $e['pid'] === (string)($patient['pid'] ?? '');
        $norm = static fn(string $s): string => mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $s)));
        return $e['geburtsdatum'] !== '' && $e['geburtsdatum'] === ($patient['geburtsdatum'] ?? '') && $norm($e['name']) === $norm((string)($patient['name'] ?? ''));
    }

    /**
     * Patient dieses Tabs an ein anderes Modul weitergeben (PraxisherzUebergabe der Basis), mit dem T2med-Zugang dieses Kontexts.
     * Liefert den Code für /<ziel>/#uebergabe=<code>.
     */
    public static function uebergeben(\PraxisherzModul $k, string $ziel, string $kontext, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        \PraxisherzFhir::kontextPruefen($kontext);
        if (\PraxisherzGdt::istKontext($kontext)) return \PraxisherzUebergabe::schreiben('fragebogen', $ziel, $kontext, '', 0, '', $jetzt, Speicher::$data);
        return \PraxisherzUebergabe::schreiben('fragebogen', $ziel, $kontext, self::token($k, $kontext, $jetzt) ?? '', (int)(self::patient($kontext, $jetzt)['bis'] ?? 0), '', $jetzt, '', self::patient($kontext, $jetzt) ?? []);
    }

    /** Übergabe aus einem anderen Modul einlösen: wie ein Aufruf aus T2med (Patient sofort laden); liefert den Startcode für einloesen(). */
    public static function ausUebergabe(\PraxisherzModul $k, string $von, string $code, Fhir $fhir, string $host, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        $d = \PraxisherzUebergabe::lesen($von, 'fragebogen', $code, $jetzt);
        // Patient kam über GDT in ein anderes Modul: hier als Kontext „gdt-…“ ohne Messauftrag übernehmen.
        if (($d['art'] ?? '') === 'gdt' || \PraxisherzGdt::alsGdt($k, $d)) {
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
