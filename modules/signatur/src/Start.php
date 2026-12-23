<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Start aus T2med (praxisherz://?aktion=signatur, zentraler Starter der Basis → POST /starter/signatur):
 * holt den Patienten aus T2med, legt einen einmaligen Startcode an und liefert den Startlink. Nach der Anmeldung
 * löst die Startseite den Code ein und füllt den Patienten in „Neuer Vorgang“.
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

    /** @param array<string,mixed> $eingabe context_id, fhir_base_url, oauth_token (JSON des Starters) */
    public static function anlegen(array $eingabe, Fhir $fhir, string $host, ?int $jetzt = null): array {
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
        $pdo->prepare("INSERT INTO starts (hash, patient, geburtsdatum, kontext, bis, laedt) VALUES (?, '', '', ?, ?, 1)")->execute([$hash, $kontext, $jetzt + self::GUELTIG + self::LADEN_SEKUNDEN]);
        self::nachDerAntwort(static function () use ($fhir, $kontext, $token, $hash, $jetzt): void {
            try {
                $patient = $fhir->patient($kontext, $token);
                \PraxisherzPatienten::neu($patient, 'Aufruf aus T2med');      // neue Patientennummer: gleich ins Verzeichnis (Wunsch des Nutzers 23.12.2026)
                Speicher::pdo()->prepare('UPDATE starts SET patient = ?, geburtsdatum = ?, telefon = ?, email = ?, adresse = ?, vorname = ?, nachname = ?, geschlecht = ?, pid = ?, nummer = ?, laedt = 0 WHERE hash = ?')
                    ->execute([$patient['name'], $patient['geburtsdatum'], (string)($patient['telefon'] ?? ''), (string)($patient['email'] ?? ''), (string)($patient['adresse'] ?? ''),
                        (string)($patient['vorname'] ?? ''), (string)($patient['nachname'] ?? ''), (string)($patient['geschlecht'] ?? 'unknown'), (string)($patient['id'] ?? ''), ltrim((string)($patient['nummer'] ?? ''), '0'), $hash]);
                // Für „In T2med übernehmen“: das Token bleibt verschlüsselt auf dem Server, so lange der Kontext gilt (4 Stunden wie bei T2med).
                Speicher::tokenMerken($kontext, $token, $jetzt + 4 * 3600, $patient);
            } catch (\Throwable $e) {
                self::ladefehler($hash, $e);
            }
        });
        // Direkt ins Modul (spart die Startseite der Basis); „&m=signatur“ braucht die Anmeldeseite der Basis, falls erst angemeldet werden muss.
        return ['url' => 'https://' . $host . sg_basis() . '/#launch=' . $code . '&m=signatur'];
    }

    /**
     * Aufruf aus T2med als GDT-Datei: Patient steht in der Datei, kein Abruf aus T2med. Der Kontext „gdt-…“ führt das
     * Ergebnis später an denselben Auftrag zurück (Ablage::lauf).
     */
    public static function ausGdt(\PraxisherzModul $k, array $eingabe, string $host, ?int $jetzt = null, ?array $g = null): array {
        $jetzt ??= time();
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $g ??= \PraxisherzGdt::anlegen($k, Speicher::$data, $eingabe, $jetzt);
        $p = $g['patient'];
        $code = bin2hex(random_bytes(32));
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM starts WHERE bis < ?')->execute([$jetzt]);
        $pdo->prepare("INSERT INTO starts (hash, patient, geburtsdatum, kontext, bis, laedt, telefon, email, adresse, vorname, nachname, geschlecht, pid, nummer) VALUES (?, ?, ?, ?, ?, 0, ?, ?, '', ?, ?, ?, '', ?)")
            ->execute([hash('sha256', $code), $p['name'], $p['geburtsdatum'], $g['kontext'], $jetzt + self::GUELTIG, $p['telefon'], $p['email'], $p['vorname'], $p['nachname'], $p['geschlecht'], $p['nummer']]);
        return ['url' => 'https://' . $host . sg_basis() . '/#launch=' . $code . '&m=signatur'];
    }

    /** Einmal einlösen (löscht den Code); null, wenn unbekannt, abgelaufen oder schon benutzt. */
    public static function einloesen(string $code, ?int $jetzt = null): ?array {
        if (!preg_match('/^[0-9a-f]{64}$/D', $code)) return null;
        $jetzt ??= time();
        $pdo = Speicher::pdo();
        $h = hash('sha256', $code);
        self::warten($h, $jetzt);
        $st = $pdo->prepare('SELECT patient, geburtsdatum, kontext, telefon, email, adresse, vorname, nachname, geschlecht, pid AS patient_id, nummer, laedt, fehler FROM starts WHERE hash = ? AND bis >= ?');
        $st->execute([$h, $jetzt]);
        $z = $st->fetch(\PDO::FETCH_ASSOC);
        $pdo->prepare('DELETE FROM starts WHERE hash = ?')->execute([$h]);
        if ($z && (int)$z['laedt'] === 1) return ['fehler' => 'T2med hat den Patienten nicht rechtzeitig geliefert (über ' . self::LADEN_SEKUNDEN . ' Sekunden). Bitte erneut aus T2med öffnen.'];
        if ($z && (string)$z['fehler'] !== '') return ['fehler' => (string)$z['fehler']];
        if (!$z) return null;
        unset($z['laedt'], $z['fehler']);
        // Kennt T2med das Geschlecht nicht: aus dem Verzeichnis (Anrede), nur bei sicherem Treffer
        if (!in_array($z['geschlecht'], ['male', 'female', 'other'], true) && class_exists('PraxisherzPatienten') && method_exists('PraxisherzPatienten', 'geschlecht'))
            $z['geschlecht'] = \PraxisherzPatienten::geschlecht(['nummer' => (string)$z['nummer'], 'vorname' => (string)$z['vorname'], 'nachname' => (string)$z['nachname'], 'geburtsdatum' => (string)$z['geburtsdatum']]) ?: (string)$z['geschlecht'];
        return $z;
    }

    /**
     * Patient dieses Tabs an ein anderes Modul weitergeben (PraxisherzUebergabe der Basis), mit dem T2med-Zugang dieses Kontexts.
     * Liefert den Code für /<ziel>/#uebergabe=<code>.
     */
    public static function uebergeben(string $ziel, string $kontext, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        \PraxisherzFhir::kontextPruefen($kontext);
        if (\PraxisherzGdt::istKontext($kontext)) return \PraxisherzUebergabe::schreiben('signatur', $ziel, $kontext, '', 0, '', $jetzt, Speicher::$data);
        return \PraxisherzUebergabe::schreiben('signatur', $ziel, $kontext, Speicher::tokenHolen($kontext, $jetzt) ?? '', Speicher::tokenBis($kontext), '', $jetzt);
    }

    /** Übergabe aus einem anderen Modul einlösen: wie ein Aufruf aus T2med (Patient sofort laden); liefert den Startcode für einloesen(). */
    public static function ausUebergabe(string $von, string $code, Fhir $fhir, string $host, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        $d = \PraxisherzUebergabe::lesen($von, 'signatur', $code, $jetzt);
        // Patient kam über GDT in ein anderes Modul: hier als Kontext „gdt-…“ ohne Messauftrag übernehmen; eine FHIR-Übergabe bleibt FHIR.
        $k = sg_modul();
        if (\PraxisherzGdt::alsGdt($k, $d)) {
            $a = self::ausGdt($k, [], $host, $jetzt, \PraxisherzGdt::uebernehmen($k, Speicher::$data, $d, $jetzt));
            if (!preg_match('/#launch=([0-9a-f]{64})/', (string)$a['url'], $m)) throw new \RuntimeException('Übernahme nicht möglich.');
            return $m[1];
        }
        $basis = $d['basis'] !== '' && $fhir->erlaubt($d['basis']) ? $d['basis'] : $fhir->basisUrl();
        self::$sofort = true;
        try {
            $a = self::anlegen(['context_id' => $d['kontext'], 'oauth_token' => $d['token'], 'fhir_base_url' => $basis], $fhir, $host, $jetzt);
        } finally {
            self::$sofort = false;
        }
        // Der Zugang endet wie beim ursprünglichen Aufruf aus T2med, nicht später.
        Speicher::pdo()->prepare('UPDATE tokens SET bis = ? WHERE kontext = ? AND bis > ?')->execute([$d['bis'], $d['kontext'], $d['bis']]);
        if (!preg_match('/#launch=([0-9a-f]{64})/', (string)$a['url'], $m)) throw new \RuntimeException('Übernahme nicht möglich.');
        return $m[1];
    }
}
