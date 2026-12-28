<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Ablauf der Kasse: Aufruf aus T2med, Besuche und Zugriff je Browser, Zahlungen
 * (Karte über SumUp, bar, Überweisung), Belege, Akteneinträge und Rechnungseingang.
 */
final class App {
    public readonly Database $db;
    /** Nur für Tests: Zugang und Kontext der Anmeldung ohne Aufruf aus der Akte (sonst aus der Basis). */
    public ?\Closure $zugangOhneAkte = null;
    public ?\Closure $kontextOhneAkte = null;
    /** Nur für Tests: feste Zeit für Ausstellung, Zahlung, Geldeingang und Storno (Abläufe über mehrere Tage und den Jahreswechsel). */
    public ?int $zeit = null;
    private SumUpClient $sumup;
    private FhirClient $fhir;
    private ReceiptMailer $mailer;
    private ReceiptPrinter $printer;
    private InvoiceExport $export;
    private OfficePrinter $office;
    private Letterxpress $letter;
    private RechnungMail $rechnungMail;
    private Versand $versand;
    private Briefe $briefe;
    private Vertraege $vertraege;
    private Laborauftraege $labor;
    private Bank $bank;

    /** Gültigkeit eines Startlinks in Sekunden (Zeit für die Anmeldung an Praxisherz). */
    private const STARTLINK_SEKUNDEN = 300;

    /** Zustände, in denen eine Zahlung läuft oder erfolgreich war (für SQL-Abfragen). */
    public const AKTIV_SQL = "'starting','pending','unknown','cancel_requested','successful'";

    /** Hinweis, solange SumUp einen angefragten Abbruch noch nicht bestätigt hat. */
    private const ABBRUCH_ANGEFRAGT = 'Abbruch angefragt; Ergebnis wird geprüft.';

    /** Zustände einer Kartenzahlung, die das Terminal belegen (für SQL-Abfragen). */
    private const LAEUFT_SQL = "'starting','pending','unknown','cancel_requested'";
    /**
     * Start ohne Antwort von SumUp (keine Checkout-Kennung): Kennt SumUp so lange durchgehend keinen Umsatz dazu,
     * gilt die Zahlung als nicht erfolgt und das Terminal ist wieder frei.
     */
    public const OHNE_UMSATZ_SEKUNDEN = 600;
    /** „Am Terminal geprüft: nicht bezahlt“ geht frühestens so lange nach dem Start (davor kann die Karte noch am Terminal sein). */
    public const HAND_FRUEHESTENS = 120;
    /** Der Zeitdienst gleicht Kartenzahlungen ab, die so lange ohne Ergebnis sind (davor fragt das offene Fenster selbst nach). */
    public const ABGLEICH_AB = 120;
    /** So lange nach dem Start fragt der Zeitdienst für „nicht erfolgt“ erklärte Zahlungen noch bei SumUp nach (alle NACHKONTROLLE_ABSTAND Sekunden). */
    public const NACHKONTROLLE_SEKUNDEN = 86400;
    public const NACHKONTROLLE_ABSTAND = 600;
    /** Hinweise zu Kartenzahlungen ohne Abschluss bleiben so lange stehen. */
    private const HINWEIS_SEKUNDEN = 3 * 86400;
    private const NICHT_ERFOLGT_ZEIT = 'SumUp kennt zu dieser Zahlung seit 10 Minuten keinen Umsatz. Sie gilt als nicht erfolgt.';
    private const NICHT_ERFOLGT_HAND = 'Am Terminal geprüft: nicht bezahlt.';
    private const DOCH_BEZAHLT = 'SumUp meldet diese Zahlung nachträglich als bezahlt, im Vorgang gibt es aber schon eine andere Zahlung. Bitte im SumUp-Konto prüfen.';

    public function __construct(public readonly Config $config, ?HttpClient $http = null, ?ReceiptMailer $mailer = null, ?ReceiptPrinter $printer = null, ?InvoiceExport $export = null, ?OfficePrinter $office = null,
        ?\Closure $sms = null, ?\Closure $smsBereit = null) {
        umask(0077); // alle Dateien der Kasse nur für den eigenen Benutzer
        $verbindung = $http ?? new HttpClient();
        $this->db = new Database($config->get('app', 'state_dir'));
        $this->sumup = new SumUpClient($config, $verbindung);
        $this->fhir = new FhirClient($config, $verbindung);
        $this->letter = new Letterxpress($config, $verbindung, $this->db);
        $this->bank = new Bank($config);
        $this->mailer = $mailer ?: new ReceiptMailer($config);
        $this->printer = $printer ?: new ReceiptPrinter($config);
        $this->export = $export ?: new InvoiceExport($config);
        $this->office = $office ?: new OfficePrinter($config);
        // SMS (Passwort der verschlüsselten Rechnung) geht über den Nachrichten-Ausgang von Praxisherz; Tests setzen eigene Funktionen ein.
        $this->rechnungMail = new RechnungMail($config, $this->db, $this->mailer,
            $sms ?? static function (string $an, string $text): void { Suite::modul()->smsSenden($an, $text); },
            $smsBereit ?? static fn(): bool => (bool)(Suite::modul()->nachrichtenBereit()['sms'] ?? false));
        $this->versand = new Versand($config, $this->db, $this->letter, $this->rechnungMail);
        $this->briefe = new Briefe($config, $this->db);
        $this->vertraege = new Vertraege($config, $this->db, $this->versand);
        $this->labor = new Laborauftraege($config, $this->db, $this->vertraege);
    }

    /** Zufällige Kennung aus 32 Hex-Zeichen. */
    public static function id(): string {
        return bin2hex(random_bytes(16));
    }

    /** Text aus einer Eingabe: höchstens $max Bytes, ohne Steuerzeichen, getrimmt; Pflichtfelder nicht leer. */
    public static function string(array $input, string $key, int $max = 200, bool $required = true): string {
        $wert = $input[$key] ?? '';
        $ok = is_string($wert) && strlen($wert) <= $max && !preg_match('/[\x00-\x1f\x7f]/', $wert);
        if ($ok && $required && trim($wert) === '') $ok = false;
        if (!$ok) throw new Problem('Ungültige Eingabe: ' . $key);
        return trim($wert);
    }

    private function schluessel(): string {
        return hex2bin($this->config->get('app', 'encryption_key'));
    }

    /** Token verschlüsselt ablegen: base64(Nonce ‖ secretbox). */
    private function encrypt(string $token): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $kiste = sodium_crypto_secretbox($token, $nonce, $this->schluessel());
        return base64_encode($nonce . $kiste);
    }

    private function decrypt(string $cipher): string {
        $daten = base64_decode($cipher, true);
        $laenge = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($daten === false || strlen($daten) < $laenge + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new Problem('Die Sitzung ist abgelaufen. Bitte erneut aus T2med öffnen.', 401);
        }
        $klar = sodium_crypto_secretbox_open(substr($daten, $laenge), substr($daten, 0, $laenge), $this->schluessel());
        if ($klar === false) throw new Problem('Die Sitzung ließ sich nicht lesen. Bitte erneut aus T2med öffnen.', 401);
        return $klar;
    }

    private function sitzungsende(): int {
        return time() + $this->config->get('app', 'session_hours') * 3600;
    }

    private function basisadresse(): string {
        return rtrim($this->config->get('app', 'base_url'), '/');
    }

    /** Legt einen einmaligen Startlink an; in der Datenbank steht nur dessen SHA-256. */
    private function startlink(string $besuch): string {
        $ticket = bin2hex(random_bytes(32));
        $this->db->query('INSERT INTO launch_tickets(hash,visit_id,expires_at) VALUES(?,?,?)', [hash('sha256', $ticket), $besuch, time() + self::STARTLINK_SEKUNDEN]);
        // Das Fragment (#…) erreicht weder nginx noch dessen Zugriffsprotokoll.
        return $this->basisadresse() . '/#launch=' . $ticket;
    }

    /** So lange wartet das Einlösen des Startlinks höchstens auf den Patienten aus T2med (Abruf läuft schon im Hintergrund). */
    public const LADEN_SEKUNDEN = 25;
    /** So lange gelten die beim Start mitgelesenen Kontaktdaten (Telefon, E-Mail) als frisch; danach wird neu aus T2med gelesen. */
    public const KONTAKT_FRISCH = 600;

    /** Eingaben eines Aufrufs aus T2med prüfen: [Kontext, Token]. */
    private function aufrufPruefen(array $input): array {
        $live = $this->config->get('fhir', 'mode') === 'live';
        $kontext = self::string($input, 'context_id', 128);
        if (!preg_match('/^[A-Za-z0-9._-]+$/D', $kontext)) throw new Problem('Der T2med-Kontext ist ungültig.');
        $token = self::string($input, 'oauth_token', 16000, $live);
        $adresse = self::string($input, 'fhir_base_url', 1000, false);
        if ($live) $this->aufrufadressePruefen($adresse);
        return [$kontext, $token];
    }

    /** Patient zum Kontext aus T2med lesen und die Dauer (ohne Patientendaten) in aufrufzeiten.json merken. */
    private function patientLaden(string $kontext, string $token, string $weg): array {
        $echt = $this->config->get('fhir', 'mode') !== 'mock';
        $beginn = hrtime(true);
        $ok = false;
        try {
            $patient = $this->fhir->patient($kontext, $token);
            $ok = true;
            return $patient;
        } finally {
            if ($echt) (new Aufrufzeiten($this->config->get('app', 'state_dir')))->merken((int)((hrtime(true) - $beginn) / 1e6), $this->fhir->zeiten(), $ok, $weg);
        }
    }

    /** Start aus T2med in einem Schritt (Übergabe aus anderen Modulen, Testpatient): Patient laden, Besuch anlegen, Startlink. */
    public function launch(array $input, string $weg = 'direkt'): array {
        [$kontext, $token] = $this->aufrufPruefen($input);
        $patient = $this->patientLaden($kontext, $token, $weg);
        return $this->db->transaction(fn(): array => ['url' => $this->startlink($this->besuchFuerPatient($kontext, $token, $patient, null))]);
    }

    /**
     * Schneller Start für den Arbeitsplatz-Starter: legt sofort einen Platzhalter-Besuch (laedt = 1) mit Startlink an, damit der Browser
     * schon öffnet, während T2med noch antwortet. Rückgabe [Antwort, Fortsetzung]; die Fortsetzung lädt den Patienten (nach der Antwort an den
     * Starter, siehe seiten/starter.php). Das Einlösen des Startlinks wartet darauf (exchange()).
     */
    public function launchVorbereiten(array $input): array {
        [$kontext, $token] = $this->aufrufPruefen($input);
        $besuch = self::id();
        $jetzt = time();
        $url = $this->db->transaction(function () use ($besuch, $kontext, $jetzt): string {
            $this->aufraeumen($jetzt);
            // Ohne Token (oauth_cipher leer) und ohne Patient erscheint der Platzhalter in keiner Liste.
            $this->db->query("INSERT INTO visits(id,context_id,patient_id,patient_name,patient_birthdate,patient_address,oauth_cipher,created_at,expires_at,laedt) VALUES(?,?,'','Patient wird geladen','','[]','',?,?,1)",
                [$besuch, $kontext, $jetzt, $jetzt + self::STARTLINK_SEKUNDEN + self::LADEN_SEKUNDEN]);
            return $this->startlink($besuch);
        });
        return [['url' => $url], fn() => $this->launchAbschliessen($besuch, $kontext, $token)];
    }

    /**
     * Start aus T2med über das GDT-Gerät (Einrichtung → T2med → Zugang je Modul): Patient aus der GDT-Datei, Kontext „gdt-…“. Ohne FHIR-Token;
     * die Zahlung geht als GDT-Ergebnis an den Auftrag zurück (document()). Rückgabe wie launch().
     */
    public function launchGdt(\PraxisherzModul $k, array $input, ?array $g = null): array {
        $g ??= \PraxisherzGdt::anlegen($k, $this->config->get('app', 'state_dir'), $input);
        $p = $g['patient'];
        $patient = ['id' => 'gdt-' . $p['nummer'], 'name' => $p['name'], 'birthdate' => $p['geburtsdatum'], 'address' => [], 'nummer' => $p['nummer'],
            'given' => $p['vorname'], 'family' => $p['nachname'], 'gender' => $p['geschlecht'], 'phone' => $p['telefon'] ?: null, 'email' => $p['email'] ?: null];
        // Als „Token“ steht nur die Marke gdt am Besuch (der Besuch gilt so als aus der Akte geöffnet); FHIR wird damit nie aufgerufen.
        return $this->db->transaction(fn(): array => ['url' => $this->startlink($this->besuchFuerPatient($g['kontext'], 'gdt', $patient, null))]);
    }

    /** GDT eingeschaltet und freie Eingabe mit Patient aus dem Telefonbuch (Patientennummer): geht notfalls ohne Auftrag nach Patientennummer an T2med. */
    private function gdtOhneAuftrag(array $visit): bool {
        return self::isManual($visit) && (string)($visit['patient_nummer'] ?? '') !== '' && class_exists('PraxisherzGdt') && \PraxisherzGdt::aktiv(Suite::modul());
    }

    private static function istGdt(array $visit): bool { return (bool)preg_match('/^gdt-[0-9a-f]{32}$/D', (string)($visit['context_id'] ?? '')); }

    /** Lädt den Patienten zum Platzhalter-Besuch; Fehler landen als Text am Besuch und erscheinen beim Einlösen im Browser. */
    public function launchAbschliessen(string $besuch, string $kontext, string $token): void {
        try {
            $patient = $this->patientLaden($kontext, $token, 'starter');
        } catch (Problem $p) {
            $this->db->query('UPDATE visits SET laedt=0, ladefehler=? WHERE id=?', [mb_substr($p->getMessage(), 0, 1000), $besuch]);
            return;
        } catch (\Throwable $t) {
            error_log('praxisherz-kasse launch: ' . get_class($t));
            $this->db->query('UPDATE visits SET laedt=0, ladefehler=? WHERE id=?', ['Der Patient ließ sich nicht aus T2med laden. Bitte erneut aus T2med öffnen.', $besuch]);
            return;
        }
        $this->db->transaction(fn() => $this->besuchFuerPatient($kontext, $token, $patient, $besuch));
        // neue Patientennummer: gleich ins Verzeichnis (Wunsch des Nutzers 23.12.2026); nie der erfundene Patient des Testmodus
        if ($this->config->get('fhir', 'mode') !== 'mock') \PraxisherzPatienten::neu($patient, 'Aufruf aus T2med');
    }

    /** Abgelaufenes entfernen (in einer Transaktion aufrufen). */
    private function aufraeumen(int $jetzt): void {
        $this->db->query('DELETE FROM launch_tickets WHERE expires_at < ?', [$jetzt]);
        $this->db->query('DELETE FROM browsers WHERE expires_at < ?', [$jetzt - self::NACHLAUF]);
        $this->db->query("UPDATE visits SET oauth_cipher='', kontakt_cipher='' WHERE expires_at < ? AND (oauth_cipher<>'' OR kontakt_cipher<>'')", [$jetzt]);
        // Platzhalter, deren Startlink nie eingelöst wurde (Tab geschlossen, Fehler)
        $this->db->query("DELETE FROM visits WHERE patient_id='' AND expires_at < ? AND id NOT IN (SELECT visit_id FROM launch_tickets) AND id NOT IN (SELECT visit_id FROM visit_access)", [$jetzt]);
    }

    /** So lange nach dem Ende der Sitzung bleiben Aufrufe der Kasse ohne jede Zahlung stehen (Name, Geburtsdatum, Anschrift). */
    public const BESUCH_TAGE = 90;
    private const BESUCHE_JE_LAUF = 2000;

    /**
     * Aufrufe, zu denen nie eine Zahlung begann, nach BESUCH_TAGE löschen (Zeitdienst, einmal am Tag). Jede Zeile in payments zählt, auch gescheitert,
     * abgebrochen oder storniert. Liegt zu einem Aufruf noch ein Dokument bei Signatur (signatur_offen), bleibt er: Seine Ablage verweist darauf.
     * Auch ein Aufruf mit vermerkter Unterschrift (signiert_at) bleibt: Der Vermerk ist ein Nachweis.
     */
    public function besucheAufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $tag = date('Y-m-d', $jetzt);
        if (($this->db->one("SELECT value FROM settings WHERE key='besuche_aufgeraeumt'")['value'] ?? '') === $tag) return 0;
        return $this->db->transaction(function () use ($jetzt, $tag): int {
            $weg = array_column($this->db->query('SELECT id FROM visits WHERE expires_at < ? AND signatur_offen = 0 AND signiert_at = 0
                AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.visit_id = visits.id) LIMIT ' . self::BESUCHE_JE_LAUF,
                [$jetzt - self::BESUCH_TAGE * 86400])->fetchAll(), 'id');
            foreach (array_chunk($weg, 500) as $ids) {
                $platz = implode(',', array_fill(0, count($ids), '?'));
                foreach (['launch_tickets WHERE visit_id', 'visit_access WHERE visit_id', 'visits WHERE id'] as $wo) $this->db->query("DELETE FROM $wo IN ($platz)", $ids);
            }
            // Mehr als ein Lauf auf einmal löscht: Der nächste macht in einer Minute weiter
            if (count($weg) < self::BESUCHE_JE_LAUF) $this->db->query("INSERT INTO settings(key,value,updated_at) VALUES('besuche_aufgeraeumt',?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at", [$tag, $jetzt]);
            return count($weg);
        });
    }

    /**
     * Besuch zum geladenen Patienten (in einer Transaktion aufrufen): Ein offener Besuch desselben Patienten im selben Kontext wird fortgesetzt
     * (z. B. nach erneutem Aufruf), sonst ein neuer angelegt bzw. der Platzhalter $platzhalter gefüllt. Gibt die Kennung des Besuchs zurück.
     */
    private function besuchFuerPatient(string $kontext, string $token, array $patient, ?string $platzhalter): string {
        $jetzt = time();
        $bis = $this->sitzungsende();
        $this->aufraeumen($jetzt);
        $anschrift = json_encode($patient['address'] ?? [], JSON_THROW_ON_ERROR);
        $nummer = (string)($patient['nummer'] ?? '');
        $kontakt = $this->encrypt(json_encode(array_intersect_key($patient, array_flip(['id', 'given', 'family', 'gender', 'phone', 'email', 'telefone', 'emails', 'address', 'birthdate'])), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $werte = [$this->encrypt($token), $bis, $patient['name'], $patient['birthdate'], $anschrift, $nummer, $kontakt, $jetzt];
        $offen = $this->db->one('SELECT id FROM visits WHERE context_id=? AND patient_id=? AND completed_at IS NULL AND id NOT IN (SELECT visit_id FROM laborauftraege) ORDER BY created_at DESC LIMIT 1', [$kontext, $patient['id']]);
        if ($offen !== null) {
            $this->db->query('UPDATE visits SET oauth_cipher=?, expires_at=?, patient_name=?, patient_birthdate=?, patient_address=?, patient_nummer=?, kontakt_cipher=?, kontakt_at=? WHERE id=?',
                array_merge($werte, [$offen['id']]));
            if ($platzhalter !== null) {
                $this->db->query('UPDATE launch_tickets SET visit_id=? WHERE visit_id=?', [$offen['id'], $platzhalter]);
                $this->db->query("DELETE FROM visits WHERE id=? AND patient_id=''", [$platzhalter]);
            }
            return $offen['id'];
        }
        if ($platzhalter !== null) {
            $this->db->query("UPDATE visits SET oauth_cipher=?, expires_at=?, patient_name=?, patient_birthdate=?, patient_address=?, patient_nummer=?, kontakt_cipher=?, kontakt_at=?, patient_id=?, laedt=0, created_at=? WHERE id=? AND patient_id=''",
                array_merge($werte, [$patient['id'], $jetzt, $platzhalter]));
            return $platzhalter;
        }
        $besuch = self::id();
        $this->db->query('INSERT INTO visits(oauth_cipher,expires_at,patient_name,patient_birthdate,patient_address,patient_nummer,kontakt_cipher,kontakt_at,id,context_id,patient_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
            array_merge($werte, [$besuch, $kontext, $patient['id'], $jetzt]));
        return $besuch;
    }

    /** Die von T2med mitgeschickte FHIR-Adresse muss in launch_urls stehen; sonst eine Meldung zum Vergleichen. */
    private function aufrufadressePruefen(string $adresse): void {
        $erlaubt = [];
        foreach ($this->config->get('fhir', 'launch_urls', []) as $eintrag) $erlaubt[] = rtrim($eintrag, '/');
        if (in_array(rtrim($adresse, '/'), $erlaubt, true)) return;
        $gezeigt = array_map([self::class, 'diagnosticAddress'], array_slice($erlaubt, 0, 5));
        throw new Problem(implode("\n", [
            'T2med hat eine FHIR-Adresse übergeben, die hier nicht freigegeben ist.',
            'Von t2med (fhirBasisUrl): ' . self::diagnosticAddress($adresse),
            'Im Server erlaubt (launch_urls): ' . implode(', ', $gezeigt),
            'Bitte unter Einrichtung → T2med → FHIR-Adresse bei „Erlaubte fhirBasisUrl aus T2med“ nachsehen. Gemeint ist die FHIR-Adresse, nicht die Adresse der Kasse.',
        ]));
    }

    /** Zeigt eine Adresse nur, wenn sie eine schlichte HTTP(S)-Basisadresse ist – ohne Zugangsdaten, Abfrage oder Anker. */
    private static function diagnosticAddress(string $url): string {
        $verdeckt = '[keine reine HTTP(S)-Basisadresse; Inhalt ausgeblendet]';
        if (strlen($url) > 240 || !preg_match('~^[A-Za-z0-9.\[\]:/_-]+$~D', $url)) return $verdeckt;
        $teile = parse_url($url);
        if (!is_array($teile) || empty($teile['host'])) return $verdeckt;
        if (!in_array(strtolower($teile['scheme'] ?? ''), ['http', 'https'], true)) return $verdeckt;
        foreach (['user', 'pass', 'query', 'fragment'] as $teil) {
            if (isset($teile[$teil])) return $verdeckt;
        }
        return $url;
    }

    /** Löst einen Startlink ein (einmalig) und gibt dem Browser Zugriff auf den Besuch; legt bei Bedarf einen Browser-Schlüssel an. */
    public function exchange(string $ticket, ?string $cookie): array {
        if (!preg_match('/^[a-f0-9]{64}$/D', $ticket)) throw new Problem('Der Startlink ist ungültig.', 401);
        $hash = hash('sha256', $ticket);
        // Start über den Arbeitsplatz-Starter: T2med antwortet vielleicht noch; höchstens LADEN_SEKUNDEN warten (ohne Schreibsperre).
        $frist = microtime(true) + self::LADEN_SEKUNDEN;
        while (true) {
            $stand = $this->db->one('SELECT v.laedt FROM launch_tickets t JOIN visits v ON v.id = t.visit_id WHERE t.hash=? AND t.expires_at>=?', [$hash, time()]);
            if ($stand === null || (int)$stand['laedt'] === 0 || microtime(true) >= $frist) break;
            usleep(100000);
        }
        $pc = Suite::platz();
        $ergebnis = $this->db->transaction(function () use ($hash, $cookie, $pc): array {
            $jetzt = time();
            $eintrag = $this->db->one('SELECT t.hash, t.visit_id, v.laedt, v.ladefehler FROM launch_tickets t JOIN visits v ON v.id = t.visit_id WHERE t.hash=? AND t.expires_at>=?', [$hash, $jetzt]);
            if ($eintrag === null) return ['fehler' => 'Der Startlink ist abgelaufen oder wurde schon benutzt. Bitte erneut aus T2med öffnen.', 'http' => 401];
            if ((int)$eintrag['laedt'] === 1) {
                return ['fehler' => 'T2med hat den Patienten nicht rechtzeitig geliefert (über ' . self::LADEN_SEKUNDEN . ' Sekunden). Bitte erneut aus T2med öffnen.', 'http' => 504];
            }
            $this->db->query('DELETE FROM launch_tickets WHERE hash=?', [$eintrag['hash']]);
            if ($eintrag['ladefehler'] !== '') {
                $this->db->query("DELETE FROM visits WHERE id=? AND patient_id=''", [$eintrag['visit_id']]);
                return ['fehler' => $eintrag['ladefehler'], 'http' => 502];
            }

            $browser = null;
            if ($cookie) $browser = $this->db->one('SELECT hash, csrf FROM browsers WHERE hash=? AND expires_at>=?', [hash('sha256', $cookie), $jetzt]);
            if ($browser === null) {
                $cookie = bin2hex(random_bytes(32));
                $browser = ['hash' => hash('sha256', $cookie), 'csrf' => bin2hex(random_bytes(32))];
                $this->db->query('INSERT INTO browsers(hash,csrf,expires_at) VALUES(?,?,?)', [$browser['hash'], $browser['csrf'], $this->sitzungsende()]);
            }
            $this->db->query('INSERT OR IGNORE INTO visit_access(browser_hash,visit_id) VALUES(?,?)', [$browser['hash'], $eintrag['visit_id']]);
            if ($pc !== '') $this->db->query('UPDATE visits SET platz=? WHERE id=?', [$pc, $eintrag['visit_id']]);
            return ['cookie' => $cookie, 'csrf' => $browser['csrf'], 'visit_id' => $eintrag['visit_id']];
        });
        if (isset($ergebnis['fehler'])) throw new Problem($ergebnis['fehler'], $ergebnis['http']);
        return $ergebnis;
    }

    /** So lange nach dem Ende der Sitzung lässt sich eine bezahlte, noch nicht dokumentierte Rechnung abschließen (visit()). */
    public const NACHLAUF = 8 * 3600;

    public function browser(?string $cookie): array {
        if ($cookie === null || !preg_match('/^[a-f0-9]{64}$/D', $cookie)) throw new Problem('Bitte die Kasse aus T2med öffnen.', 401);
        $gefunden = $this->db->one('SELECT * FROM browsers WHERE hash=? AND expires_at>=?', [hash('sha256', $cookie), time() - self::NACHLAUF]);
        return $gefunden ?? throw new Problem('Die Sitzung ist abgelaufen. Bitte erneut aus T2med öffnen.', 401);
    }

    /**
     * Besuch nur, wenn dieser Browser Zugriff hat und der Besuch noch gilt. Ist eine bezahlte Rechnung noch nicht in der Akte, bleibt er NACHLAUF
     * länger erreichbar: Der Eintrag geht dann über den Device Flow oder per GDT (der FHIR-Zugang ist nach 4 Stunden vorbei).
     */
    public function visit(array $browser, string $id): array {
        $sql = 'SELECT v.* FROM visit_access a JOIN visits v ON v.id = a.visit_id WHERE a.browser_hash = ? AND v.id = ? AND (v.expires_at >= ? OR (v.expires_at >= ? AND v.completed_at IS NULL'
            . " AND EXISTS (SELECT 1 FROM payments p WHERE p.visit_id = v.id AND p.payment_status = 'successful' AND p.storno_at IS NULL AND p.doc_status <> 'written')))";
        $gefunden = $this->db->one($sql, [$browser['hash'], $id, time(), time() - self::NACHLAUF]);
        return $gefunden ?? throw new Problem('Dieser Vorgang ist nicht mehr verfügbar. Bitte erneut aus T2med öffnen.', 401);
    }

    public function state(array $visit, array $browser): array {
        $zahlung = $this->db->one("SELECT * FROM payments WHERE visit_id=? AND payment_status<>'discarded' ORDER BY rowid DESC LIMIT 1", [$visit['id']]);
        // Zusatzwerte: Passt ein gescheiterter Versuch nicht mehr zum heutigen Auftrag, steht dieser wieder da, nicht der alte Betrag
        if (($zahlung['labor'] ?? '') !== '' && $zahlung['storno_at'] === null && in_array($zahlung['payment_status'], ['failed', 'cancelled'], true)) try { $this->labor->nochGueltig($zahlung); } catch (Problem) { $zahlung = null; }
        $katalog = (new Catalog($this->db, $this->config))->overview();
        $leistungen = [];
        $signiert = $this->signiert($visit);
        $signiertFuer = $this->signiertFuer($visit);
        $this->vertraege->uebernehmen();      // unterschriebene Verträge aus Signatur und Fragebogen
        Vertraege::listeSchreiben($this->db, $katalog['services']);
        foreach ($katalog['services'] as $s) {
            // Wie bisher: nur vat und signature als Wahrheitswert, on_request bleibt die Zahl aus der Datenbank.
            $s['on_request'] = (int)$s['on_request'];
            $s['hgruppe'] = Hoechstwert::gruppe((string)$s['goae_code']);
            $s['unterschrieben'] = $signiert && ($signiertFuer === null || in_array($s['id'], $signiertFuer, true));
            $leistungen[] = $s;
        }
        $manuell = self::isManual($visit);
        $labor = $this->labor->zumBesuch($visit['id']);
        $zone = new \DateTimeZone($this->config->get('app', 'timezone'));
        return [
            'visit_id' => $visit['id'],
            'csrf' => $browser['csrf'],
            'manual' => $manuell,
            'ohne_akte' => self::ohneAkte($visit),
            // gedruckte Rechnung: Zahlung geht über die Anmeldung ohne Aufruf aus der Akte in T2med (Zugang der Basis)
            'akte_ohne_aufruf' => (($visit['patient_id'] === 'inbox' || (self::isManual($visit) && (string)($visit['patient_nummer'] ?? '') !== '')) && $this->ohneAkteZugang() !== null)
                || ($this->gdtOhneAuftrag($visit)),
            'akte_hinweis' => $this->akteHinweis($visit),
            // Einstellung: nach erfolgreicher Zahlung ohne Klick in T2med eintragen (app.js autoDokument)
            'auto_dokument' => $this->config->get('fhir', 'auto_document', false) === true,
            'patient' => ['name' => $visit['patient_name'], 'birthdate' => $visit['patient_birthdate'], 'nummer' => (string)($visit['patient_nummer'] ?? '')],
            'completed' => $visit['completed_at'] !== null,
            'signiert' => $signiert,
            // Unterschriebene Verträge dieses Patienten; bei freier Eingabe fragt die Seite nach, sobald der Patient feststeht (vertraegeFuer)
            // Zusatzwerte zur Blutabnahme (Aufruf aus dem Kalender): Die Ansicht zeigt dann Vertrag und Zahlung dieses Auftrags statt des Katalogs
            'labor' => $labor === null ? null : $this->labor->karte($labor),
            'vertraege' => $manuell || $labor !== null ? [] : $this->vertraege->fuerBesuch($visit),
            't2med' => !$manuell && $visit['patient_id'] !== 'inbox' && $visit['oauth_cipher'] !== '',
            'gdt' => self::istGdt($visit),
            'services' => $leistungen,
            'hoechstwerte' => Hoechstwert::ZIFFERN,
            'tax' => $katalog['tax'],
            'groups' => $katalog['groups'],
            'local_receipts' => $this->config->practiceReady(),
            'bank_ready' => $this->bank->ready(),
            'fee_types' => ServiceCatalog::FEES,
            'today' => (new \DateTimeImmutable('now', $zone))->format('Y-m-d'),
            'payment' => $zahlung === null ? null : $this->publicPayment($zahlung),
            'reader_payment' => $this->readerPayment($visit),
            'mock' => $this->config->get('sumup', 'mode') === 'mock',
            'fhir_mock' => $this->config->get('fhir', 'mode') === 'mock',
            'mail_enabled' => $this->config->get('mail', 'enabled', false),
            'printing_enabled' => $this->config->get('printing', 'enabled', false),
            'mock_document_fail' => (bool)$visit['mock_document_fail'],
            'invoices' => $this->openInvoices($visit),
            'letter' => ['enabled' => $this->letter->enabled(), 'mode' => $this->letter->mode()],
            'versand' => $this->versandStand(),
            'print' => $this->printSettings(),
            'ablauf' => $this->ablauf(),
            'max_amount_cents' => $this->config->get('app', 'max_amount_cents'),
        ];
    }

    /** Einmaliger Startlink (5 Minuten) für einen Vorgang, wie beim Start aus T2med. */
    private function ticketUrl(string $visitId): string {
        return $this->startlink($visitId);
    }
    /**
     * Leerer Vorgang ohne Patientenakte für die Startseite der Kasse: Leistungen (GOÄ/IGeL) oder ein freier Betrag, Karte, Bar oder Überweisung.
     * Name und Geburtsdatum des Patienten sind beim Bezahlen optional (siehe start()).
     */
    /**
     * Patientenübergabe aus einem anderen Modul (zuerst Signatur, docs/MODUL-SCHNITTSTELLE.md): Dort liegt im gemeinsamen Austauschordner
     * uebergabe-kasse/<name>.json mit T2med-Kontext und Zugriffstoken. Einmalig einlösen (Datei wird sofort gelöscht) und damit einen
     * Besuch anlegen wie beim Aufruf aus T2med; der Zugang endet spätestens mit dem ursprünglichen Aufruf (4 Stunden).
     * Fassung 2: Dateiname = Prüfwert des Codes, Inhalt mit einem Schlüssel aus dem Code verschlüsselt (secretbox), höchstens 2 Minuten alt.
     * Abgelaufene Dateien im Ordner werden bei jedem Einlösen entfernt.
     */
    public function uebergabeEinloesen(string $code, string $ordner, ?int $jetzt = null): array {
        $jetzt ??= time();
        if (!preg_match('/^[0-9a-f]{32}$/D', $code)) throw new Problem('Ungültige Übergabe.');
        $abgelaufen = static fn() => new Problem('Die Übergabe ist abgelaufen oder schon verwendet. Bitte im anderen Modul erneut „Zur Kasse“ wählen.', 410);
        $basisOrdner = $ordner . '/uebergabe-kasse';
        $lesen = static function (string $datei): string {
            $roh = is_file($datei) && !is_link($datei) && filesize($datei) <= 20000 ? (string)file_get_contents($datei) : '';
            @unlink($datei);
            return $roh;
        };
        $bin = (string)hex2bin($code);
        $roh = $lesen($basisOrdner . '/' . bin2hex(sodium_crypto_generichash('praxisherz-uebergabe-v2|datei', $bin, 16)) . '.json');
        // Liegengebliebenes (Tab geschlossen, nie eingelöst) entfernen: nichts mit einem Zugang darf länger als die Frist liegen.
        foreach (array_merge(glob($basisOrdner . '/*.json') ?: [], glob($basisOrdner . '/.*.tmp') ?: []) as $rest) {
            if (is_link($rest) || !is_file($rest)) continue;
            $zeit = @filemtime($rest);
            if ($zeit === false || $zeit < $jetzt - 300 || $zeit > $jetzt + 300) @unlink($rest);
        }
        if ($roh === '') throw $abgelaufen();
        $huelle = json_decode($roh, true);
        $kiste = is_array($huelle) && ($huelle['v'] ?? null) === 2 && is_string($huelle['daten'] ?? null) ? base64_decode($huelle['daten'], true) : false;
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $klar = is_string($kiste) && strlen($kiste) > $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES
            ? sodium_crypto_secretbox_open(substr($kiste, $n), substr($kiste, 0, $n), sodium_crypto_generichash('praxisherz-uebergabe-v2|schluessel', $bin, SODIUM_CRYPTO_SECRETBOX_KEYBYTES))
            : false;
        if ($klar === false) throw $abgelaufen();   // unbekannte (neuere) Fassung oder veränderte Datei: nie raten
        $d = json_decode($klar, true);
        $frist = 120;
        if (!is_array($d) || !is_string($d['kontext'] ?? null) || !is_string($d['token'] ?? null) || (int)($d['zeit'] ?? 0) < $jetzt - $frist || (int)($d['zeit'] ?? 0) > $jetzt + 60) {
            throw $abgelaufen();
        }
        // Patient kam über GDT in ein anderes Modul: hier als Kontext „gdt-…“ ohne Messauftrag übernehmen.
        $gdt = ($d['art'] ?? '') === 'gdt';
        if (!$gdt && is_array($d['patient'] ?? null) && class_exists('PraxisherzGdt')) {
            try { $gdt = \PraxisherzGdt::alsGdt(Suite::modul(), $d); } catch (\RuntimeException) { $gdt = false; }
        }
        if ($gdt) {
            if ((int)($d['bis'] ?? 0) <= $jetzt || !class_exists('PraxisherzGdt')) throw $abgelaufen();
            $k = Suite::modul();
            try { return $this->launchGdt($k, [], \PraxisherzGdt::uebernehmen($k, $this->config->get('app', 'state_dir'), $d, $jetzt)); }
            catch (\InvalidArgumentException $e) { throw new Problem($e->getMessage(), 409); }
        }
        if ($d['kontext'] === '' || $d['token'] === '') throw $abgelaufen();
        $basis = $this->config->get('fhir', 'launch_urls', [])[0] ?? $this->config->get('fhir', 'base_url', '');
        $result = $this->launch(['context_id' => $d['kontext'], 'oauth_token' => $d['token'], 'fhir_base_url' => (string)$basis], 'uebergabe');
        $bis = (int)($d['bis'] ?? 0);
        // Gebundene Werte sind Text: deshalb kein MIN(), sondern Vergleich mit der Spalte (INTEGER-Affinität).
        if ($bis > $jetzt) $this->db->query('UPDATE visits SET expires_at=? WHERE context_id=? AND expires_at>?', [$bis, $d['kontext'], $bis]);
        return $result;
    }
    /** Übergabe des Patienten eines Besuchs an ein anderes Modul (PraxisherzUebergabe der Basis); liefert den Code für #uebergabe=. */
    public function uebergabeAn(array $visit, string $ziel, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new Problem('Dafür muss Praxisherz (Basis) aktualisiert werden.', 409);
        if (self::isManual($visit) || in_array($visit['patient_id'], ['', 'inbox'], true) || $visit['oauth_cipher'] === '' || (int)($visit['laedt'] ?? 0) === 1) {
            throw new Problem('Dieser Patient kam nicht aus T2med; er lässt sich nicht weitergeben.', 409);
        }
        try {
            return \PraxisherzUebergabe::schreiben('kasse', $ziel, (string)$visit['context_id'], $this->decrypt((string)$visit['oauth_cipher']), (int)$visit['expires_at'],
                (string)($this->config->get('fhir', 'launch_urls', [])[0] ?? $this->config->get('fhir', 'base_url', '')), $jetzt, $this->config->get('app', 'state_dir'),
                ['nummer' => (string)($visit['patient_nummer'] ?? ''), 'name' => (string)$visit['patient_name'], 'geburtsdatum' => (string)$visit['patient_birthdate']]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            throw new Problem($e->getMessage(), 409);
        }
    }

    public function manualOpen(): array {
        $id = self::id();
        $this->db->query('INSERT INTO visits(id,context_id,patient_id,patient_name,patient_birthdate,patient_address,oauth_cipher,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?)',
            [$id, 'manual-' . $id, 'manual', 'Manuelle Zahlung', '', '[]', $this->encrypt(''), time(), time() + $this->config->get('app', 'session_hours') * 3600]);
        return ['url' => $this->ticketUrl($id)];
    }
    /**
     * Vorgang für den Patienten einer offenen T2med-Rechnung aus dem Eingang, damit Karte, Bar und
     * „Patient zahlt später“ wie beim Aufruf aus T2med funktionieren. Nur für nicht ersetzte Rechnungen in der Frist.
     */
    public function inboxVisit(string $invoiceId): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $invoiceId)) throw new Problem('Ungültige Rechnung.');
        $rechnung = $this->db->one('SELECT * FROM invoice_inbox WHERE id=? AND superseded_at IS NULL', [$invoiceId]);
        $frist = time() - 86400 * $this->config->get('invoice_inbox', 'max_age_days', 14);
        if ($rechnung === null || (int)$rechnung['received_at'] < $frist) throw new Problem('Diese Rechnung ist nicht mehr offen.', 409);
        if ($this->zahlungLaeuftFuer((string)$rechnung['invoice_number'])) throw new Problem('Diese Rechnung ist schon bezahlt oder wird gerade kassiert.', 409);

        // Kam derselbe Patient kurz vorher per FHIR aus T2med, wird über jenen Vorgang kassiert (mit Eintrag in die Akte).
        $ausT2med = $this->linkedVisit((string)$rechnung['patient_name'], (string)$rechnung['patient_birthdate']);
        if ($ausT2med !== null) {
            $this->db->query('UPDATE visits SET expires_at=? WHERE id=?', [$this->sitzungsende(), $ausT2med['id']]);
            return ['url' => $this->startlink($ausT2med['id'])];
        }
        $kontext = 'inbox-' . $invoiceId;
        $bisher = $this->db->one('SELECT id FROM visits WHERE context_id=? AND completed_at IS NULL ORDER BY created_at DESC LIMIT 1', [$kontext]);
        if ($bisher !== null) {
            $this->db->query('UPDATE visits SET expires_at=? WHERE id=?', [$this->sitzungsende(), $bisher['id']]);
            return ['url' => $this->startlink($bisher['id'])];
        }
        $neu = $this->besuchOhneAkte($kontext, 'inbox', (string)$rechnung['patient_name'], (string)$rechnung['patient_birthdate']);
        return ['url' => $this->startlink($neu)];
    }

    /**
     * Zusatzwerte zu einem Termin öffnen (Knopf im Kalender, ?labor=<Kennung>): eigener Vorgang des Patienten, damit seine übrige Rechnung davon frei bleibt.
     * Ist er gerade aus T2med geöffnet, geht die Zahlung mit diesem Zugang in die Akte, sonst wie bei freier Eingabe mit Patientennummer.
     */
    public function laborVisit(string $kennung): array {
        if (preg_match('/^[a-f0-9]{32}$/D', $kennung) !== 1) throw new Problem('Ungültiger Auftrag.');
        $this->vertraege->uebernehmen();
        $this->labor->abgleichen();
        $a = $this->labor->eins($kennung) ?? throw new Problem('Zu diesem Termin ist an der Kasse noch nichts angekommen. Bitte am Termin „Werte ändern“ öffnen und speichern.', 404);
        if (Laborauftraege::leer($a)) throw new Problem('Der Termin ist abgesagt oder gehört jetzt jemand anderem. Es ist nichts zu bezahlen.', 409);
        $id = $this->db->transaction(function () use ($a): string {
            $alt = $a['visit_id'] === '' ? null : $this->db->one('SELECT * FROM visits WHERE id=?', [$a['visit_id']]);
            $alt = $alt === null ? null : $this->laborPatient($alt, $a);      // null = gehört jemand anderem
            $p = $a['w']['patient']; $name = Laborauftraege::name($a);
            $offen = $this->linkedVisit($name, $p['geburtsdatum'], array_values(array_filter($this->t2medBesuche(), static fn(array $v): bool => $p['nummer'] === '' || in_array(ltrim((string)$v['patient_nummer'], '0'), ['', $p['nummer']], true))));
            // Abgeschlossen und danach storniert: Neu kassiert wird in einem neuen Vorgang
            if ($alt !== null && ($alt['completed_at'] === null || $this->labor->zahlung($a['kennung']) !== 'offen')) {
                $ausT2med = !self::ohneAkte($alt) && !self::istGdt($alt) && $alt['completed_at'] === null;
                if ($ausT2med && (int)$alt['expires_at'] > time()) return $alt['id'];
                if (!$ausT2med || $offen === null) {
                    // Der Zugang aus T2med ist abgelaufen: ohne ihn weiter, die Zahlung geht dann ohne Aufruf in die Akte
                    $this->db->query('UPDATE visits SET expires_at=?' . ($ausT2med ? ", oauth_cipher=''" : '') . ' WHERE id=?', [$this->sitzungsende(), $alt['id']]);
                    return $alt['id'];
                }
            }
            if ($offen !== null) $neu = $this->besuchAbspalten($offen['id']);
            else {
                $neu = $this->besuchOhneAkte(null, 'manual', $name, $p['geburtsdatum']);
                if ($p['geburtsdatum'] !== '') $this->db->query('UPDATE visits SET patient_nummer=? WHERE id=?', [$p['nummer'], $neu]);
            }
            // Zahlung und offene Rechnung ziehen mit um: Sie gehören zum Auftrag, nicht zum alten Fenster
            if ($alt !== null) $this->db->query('UPDATE payments SET visit_id=? WHERE labor=? AND visit_id=? AND storno_at IS NULL', [$neu, $a['kennung'], $alt['id']]);
            $this->labor->besuchMerken($a['kennung'], $neu);
            return $neu;
        });
        return ['url' => $this->startlink($id)];
    }

    /**
     * Vorgang und Auftrag nennen denselben Patienten. Bei einem Vorgang ohne Akte kommen nachgetragene oder berichtigte Angaben vom Termin an, sonst zählt, wen T2med geöffnet hat:
     * null = jemand anderes, dann braucht der Auftrag einen neuen Vorgang. Ist schon bezahlt oder berechnet, bleibt alles, wie es ist.
     */
    private function laborPatient(array $visit, array $a): ?array {
        if (!$a['gilt'] || $this->labor->zahlung($a['kennung']) !== 'offen') return $visit;
        $p = $a['w']['patient']; $soll = [Laborauftraege::name($a), $p['geburtsdatum'], $p['geburtsdatum'] === '' ? '' : $p['nummer']]; $nummer = ltrim((string)($visit['patient_nummer'] ?? ''), '0');
        if ([(string)$visit['patient_name'], (string)$visit['patient_birthdate'], $nummer] === $soll) return $visit;
        if (self::isManual($visit)) {
            if ($visit['completed_at'] === null) $this->db->query('UPDATE visits SET patient_name=?, patient_birthdate=?, patient_nummer=? WHERE id=?', [...$soll, $visit['id']]);
            return $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
        }
        return in_array($nummer, ['', $p['nummer']], true) || $p['nummer'] === '' ? $this->linkedVisit($soll[0], $soll[1], [$visit]) : null;
    }
    /** Auftrag dieses Besuchs mit dem, was der Kalender gerade gemeldet hat; null = der Besuch gehört zu keinem Termin mit Zusatzwerten. Nie in einer Transaktion. */
    private function laborFrisch(array $visit): ?array {
        $a = $this->labor->zumBesuch($visit['id']);
        if ($a === null) return null;
        $this->labor->auffrischen($a['kennung']);
        $a = $this->labor->eins($a['kennung']) ?? throw new Problem('Dieser Auftrag ist nicht mehr da. Bitte die Seite neu laden.', 409);
        if ($this->laborPatient($visit, $a) === null) throw new Problem('Am Termin steht inzwischen ein anderer Patient. Bitte den Auftrag vom Termin aus neu öffnen.', 409);
        return $a;
    }

    /** Auftrag dieses Besuchs; sonst gehört der Knopf nicht hierher. */
    private function laborAuftrag(array $visit): array {
        $this->vertraege->uebernehmen();
        return $this->laborFrisch($visit) ?? throw new Problem('Dieser Vorgang gehört zu keinem Termin mit Zusatzwerten. Bitte neu laden.', 409);
    }
    /** Vertrag zusammenstellen und mit den heutigen Preisen festhalten; Signatur bekommt ihn im selben Fenster (laborauftrag.js). */
    public function laborVertrag(array $visit, array $input): array {
        $a = $this->laborAuftrag($visit);
        return $this->labor->zurUnterschrift($a['kennung'], $input['fassung'] ?? null) + ['nummer' => (string)($visit['patient_nummer'] ?? '') ?: $a['w']['patient']['nummer']];
    }
    /** „Auf Papier unterschrieben“ vermerken oder zurücknehmen. */
    public function laborPapier(array $visit, array $input): array {
        $a = $this->laborAuftrag($visit);
        if (($input['weg'] ?? false) === true) $this->labor->papierWeg($a['kennung'], $input['fassung'] ?? null);
        else $this->labor->papier($a['kennung'], $input['fassung'] ?? null, $input['angebot'] ?? null, self::bestaetigtVon());
        (new AuditLog((string)$this->config->get('app', 'state_dir')))->write(($input['weg'] ?? false) === true ? 'labor_papier_weg' : 'labor_papier', Suite::modul()->benutzer() . ' ' . $a['kennung']);
        $this->labor->melden($a['kennung']);
        return ['ok' => true];
    }

    /** Legt einen Besuch ohne T2med-Zugriff an (leerer verschlüsselter Token) und gibt seine Kennung zurück. */
    private function besuchOhneAkte(?string $kontext, string $art, string $name, string $geburt): string {
        $neu = self::id();
        $jetzt = time();
        $this->db->query(
            'INSERT INTO visits(id, context_id, patient_id, patient_name, patient_birthdate, patient_address, oauth_cipher, created_at, expires_at) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$neu, $kontext ?? 'manual-' . $neu, $art, $name, $geburt, '[]', $this->encrypt(''), $jetzt, $this->sitzungsende()]
        );
        return $neu;
    }

    /** Gibt es zu dieser T2med-Rechnungsnummer eine laufende oder erfolgreiche, nicht stornierte Zahlung? */
    private function zahlungLaeuftFuer(string $nummer): bool {
        $sql = 'SELECT 1 AS x FROM payments WHERE t2med_invoice = ? AND storno_at IS NULL AND payment_status IN (' . self::AKTIV_SQL . ') LIMIT 1';
        return $this->db->one($sql, [$nummer]) !== null;
    }
    /** Einnahmen von heute (bezahlte Zahlungen, ohne stornierte): Summe und Anzahl je Zahlart. */
    public function dayStats(): array {
        $tz = new \DateTimeZone($this->config->get('app', 'timezone'));
        $from = (new \DateTimeImmutable('today', $tz))->getTimestamp();
        $out = ['total_cents' => 0, 'card' => 0, 'cash' => 0, 'transfer' => 0];
        foreach ($this->db->query("SELECT amount_cents, corrected_cents, payment_method FROM payments WHERE payment_status='successful' AND voided_at IS NULL AND paid_at>=?", [$from])->fetchAll() as $p) {
            $out['total_cents'] += (int)($p['corrected_cents'] ?? $p['amount_cents']);
            $out[in_array($p['payment_method'], ['cash', 'transfer'], true) ? $p['payment_method'] : 'card']++;
        }
        return $out;
    }
    /** Alle offenen eingegangenen T2med-Rechnungen für die Startseite (mit Patientenname; nur für Benutzer mit Recht „inbox“ oder „letter“). */
    /** Marke an einer Rechnung im Eingang setzen oder löschen: „parked“ (zurückgestellt, ohne Drucken) oder „transfer“ (überwiesen). */
    public function inboxTag(string $invoiceId, string $tag, bool $on): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $invoiceId)) throw new Problem('Ungültige Rechnung.', 422);
        $column = ['parked' => 'parked_at', 'transfer' => 'transfer_at'][$tag] ?? throw new Problem('Ungültige Marke.', 422);
        if (!$this->db->one('SELECT 1 AS x FROM invoice_inbox WHERE id=?', [$invoiceId])) throw new Problem('Diese Rechnung gibt es nicht (mehr).', 404);
        $this->db->query("UPDATE invoice_inbox SET $column=? WHERE id=?", [$on ? time() : null, $invoiceId]);
        return ['id' => $invoiceId, 'tag' => $tag, 'on' => $on];
    }
    public function letterEnabled(): bool { return $this->letter->enabled(); }
    /** Was der Rechnungsversand kann (für die Oberfläche): E-Mail eingeschaltet, Weg des Passworts, SMS eingerichtet. */
    public function versandStand(): array {
        $an = $this->rechnungMail->enabled();
        return ['email' => $an, 'passwort' => $this->rechnungMail->weg(), 'sms' => $an ? $this->rechnungMail->smsBereit() : true,
            'live' => $this->config->get('sumup', 'mode') === 'live'];
    }
    public function versandWahl(string $id): array { return $this->versand->wahlZurRechnung($id); }
    public function versandMerken(string $id, array $eingabe): array {
        return !empty($eingabe['vergessen']) ? $this->versand->vergessen($id) : $this->versand->merken($id, ['wer' => self::wer(), 't2mails' => []] + $eingabe);
    }
    /** Sammelversand markierter Rechnungen nach dem Versandweg je Patient bzw. der Regel der Einstellungen. */
    public function versandSenden(array $ids, bool $muendlich = false, int $wartete = 0): array { $this->versand->uebernehmen(); return $this->versand->sammel($ids, $muendlich, self::wer(), self::seit($wartete)); }
    /**
     * Zeitpunkt des Klicks bei einem Versand, der erst nach „Rückgängig“ hinausgeht (rueckfrage.js schickt mit, wie lange er wartete; 0 = sofort).
     * In dieser Zeit wurde weitergearbeitet: Was erst danach geschah, zählt, als käme es nach dem Versand – außer einem Storno (Versand::geschuetzt).
     */
    private static function seit(mixed $wartete): int { return is_int($wartete) && $wartete > 0 ? time() - min(120, $wartete) : 0; }
    /** Offene T2med-Rechnung des Patienten an der Kasse verschlüsselt per E-Mail schicken; auf Wunsch den Weg für den Patienten merken. */
    public function invoiceEmail(array $visit, array $input): array {
        $seit = self::seit($input['wartete'] ?? 0);
        return $this->versand->geschuetzt(self::rechnungsKennung($input), $seit, fn(): array => $this->rechnungMailen($visit, $input, $seit));
    }
    /**
     * Vor dem Versand an der Kasse: Gehören diese Adresse und Handynummer einem Heim oder einer Auskunftsperson? Mit invoice_id zum Patienten der Rechnung, sonst zu dem
     * des Besuchs. Die Kasse zeigt satz, fragt bei frage nach und schickt die marke als „fremd“ mit. Leer = nichts zu sagen.
     */
    public function kontaktFremd(array $visit, array $input): array {
        $wert = static fn(string $f, int $max): string => is_string($input[$f] ?? null) ? trim(mb_substr($input[$f], 0, $max)) : '';
        $rid = isset($input['invoice_id']) ? $this->versand->wahlZurRechnung(self::rechnungsKennung($input))['rid'] : (int)($this->verzeichnisEintrag($visit)['rid'] ?? 0);
        $fremd = Versand::fremd($rid, $wert('email', 254), $wert('handy', 40));
        return ['fremd' => array_map(static fn(array $f): array => ['satz' => $f['satz'], 'marke' => $f['marke'], 'frage' => $f['fest'] || $f['widerrufen']], $fremd),
            'aendern' => $fremd && $rid > 0 && Suite::modul()->darfPatienten() ? '/verwaltung/patienten?id=' . $rid . '#fremd' : ''];
    }
    private function rechnungMailen(array $visit, array $input, int $seit): array {
        $rechnungId = $this->rechnungFuerBesuch($visit, $input, $seit);
        $email = self::string($input, 'email', 254);
        $handy = trim((string)($input['handy'] ?? ''));
        if (strlen($handy) > 40) throw new Problem('Ungültige Handynummer.', 422);
        $bisher = $this->versand->wahlZurRechnung($rechnungId);
        // Ohne schriftliche Einwilligung (Fragebogen, Unterschrift am Pad) nur nach der Warnung an der Kasse; das gilt dann als mündliche Einwilligung.
        if (!$bisher['schriftlich'] && empty($input['muendlich'])) throw new Problem('Der Patient hat nicht schriftlich in den Versand per E-Mail eingewilligt. Bitte bestätigen, dass er mündlich zugestimmt hat.', 409);
        $wunsch = $bisher['weg'] === 'mail' ? $bisher['passwort'] : '';   // vom Patienten gewählter Weg des Passworts geht der Einstellung vor
        Versand::fremdPruefen(Versand::fremd($bisher['rid'], $email, $this->rechnungMail->wegFuer($wunsch) === 'sms' ? $handy : ''), $input['fremd'] ?? '');
        if (!empty($input['merken'])) $this->versand->merken($rechnungId, ['weg' => 'mail', 'email' => $email, 'handy' => $handy, 'duplikat' => $bisher['duplikat'], 'wer' => self::wer(), 't2mails' => $this->t2medMails($visit)]);
        $ergebnis = $this->rechnungMail->send($rechnungId, $email, $handy, $wunsch, !empty($input['nochmal']), $seit);
        if (!$bisher['schriftlich'] && ($ergebnis['status'] ?? '') !== 'unknown') $this->versand->muendlich($this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$rechnungId]) ?? [], self::wer());
        return $ergebnis;
    }
    /** Was ansteht, für Seitenleiste und Startseite der Basis: offene Rechnungen im Eingang (ohne zurückgestellte und überwiesene). Nur Zahlen. */
    public function hinweise(string $base): array {
        $offen = array_filter($this->config->get('invoice_inbox', 'enabled', false) ? $this->offenerEingang(false) : [], static fn($i) => empty($i['parked']) && empty($i['transfer']) && empty($i['printed']) && !$i['brief'] && ($i['letter']['status'] ?? '') !== 'sent' && !in_array($i['mail']['status'] ?? '', ['sent', 'simulated'], true));
        $n = count($offen);
        // Die Zahl am Menüeintrag zählt nur offene Rechnungen (Wunsch des Nutzers): übrige Hinweise mit zahl 0 (stehen weiter im Überblick).
        $liste = array_map(static fn(array $h): array => ['zahl' => 0] + $h, $this->kartenHinweise($base));
        if ($n > 0) $liste[] = ['titel' => $n === 1 ? '1 offene Rechnung' : $n . ' offene Rechnungen', 'text' => 'Im Rechnungseingang aus T2med', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n, 'ton' => true, 'link' => $base . '/'];
        return $liste;
    }
    /** Briefe, die auf „Verschicken“ warten (nur für Personen mit dem Recht „letter“). Nur die Zahl. */
    public function briefHinweise(string $base): array {
        $n = $this->briefe->zahl();
        return $n === 0 ? [] : [['titel' => $n === 1 ? '1 Brief wartet auf Ihre Bestätigung' : $n . ' Briefe warten auf Ihre Bestätigung', 'text' => 'Erst nach „Verschicken“ gehen sie in die Post.',
            'marke' => 'Briefe', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/briefe']];
    }
    /** Hinweise zu Kartenzahlungen: Terminal durch eine ungeklärte Zahlung belegt, Zahlung ohne Abschluss, nachträglich doch bezahlt. Nur Zahlen. */
    private function kartenHinweise(string $base): array {
        $jetzt = time();
        $zahl = fn(string $sql, array $werte): int => (int)($this->db->one('SELECT COUNT(*) AS n FROM payments WHERE ' . $sql, $werte)['n'] ?? 0);
        $liste = [];
        $n = $zahl("payment_method='card' AND payment_status IN (" . self::LAEUFT_SQL . ') AND created_at <= ?', [$jetzt - 300]);
        if ($n > 0) $liste[] = ['titel' => $n === 1 ? 'Kartenzahlung ungeklärt' : $n . ' Kartenzahlungen ungeklärt', 'text' => 'Das Kartenterminal bleibt belegt, bis der Stand geklärt ist.',
            'marke' => 'Terminal', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/'];
        $n = $zahl("payment_method='card' AND payment_status='successful' AND geklaert IN ('dienst','doch') AND doc_status<>'written' AND storno_at IS NULL AND created_at > ?", [$jetzt - self::HINWEIS_SEKUNDEN]);
        if ($n > 0) $liste[] = ['titel' => $n === 1 ? '1 Kartenzahlung ohne Abschluss' : $n . ' Kartenzahlungen ohne Abschluss', 'text' => 'Am Terminal bezahlt, der Vorgang wurde aber nicht abgeschlossen. Bitte in den Vorgängen prüfen.',
            'marke' => 'Karte', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/vorgaenge'];
        $n = $zahl("geklaert='doppelt' AND created_at > ?", [$jetzt - self::HINWEIS_SEKUNDEN]);
        if ($n > 0) $liste[] = ['titel' => 'Kartenzahlung nachträglich eingegangen', 'text' => 'Eine als nicht erfolgt vermerkte Kartenzahlung ist bei SumUp doch bezahlt. Bitte im SumUp-Konto und in den Vorgängen prüfen.',
            'marke' => 'Karte', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/vorgaenge'];
        return $liste;
    }

    public function openInbox(): array {
        if (!$this->config->get('invoice_inbox', 'enabled', false)) return [];
        return $this->rechnungMail->mitSmsStand(fn(): array => $this->offenerEingang());
    }
    /** $anzeige = false: nur für die Zahl der offenen Rechnungen (Hinweise jede Minute in jedem Tab) – ohne Versandplan und T2med-Besuch je Patient. */
    private function offenerEingang(bool $anzeige = true): array {
        $this->versand->uebernehmen();   // Versandwahl der Patienten aus dem Fragebogen
        // Eigene Abfrage ohne Obergrenze: alle offenen Rechnungen innerhalb der Frist. (Die Übersicht der Einstellungen
        // zeigt nur die letzten 30 Zeilen samt bezahlter; darüber verschwanden ältere offene Rechnungen von der Startseite.)
        // Das PDF selbst wird nicht geladen, nur „vorhanden“.
        // Gespeichert werden nur PDFs, die mit „%PDF-“ beginnen (fromPdf, PdfText::ensure).
        $frist = time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400;
        $zeilen = $this->db->query("SELECT i.id, i.invoice_number, i.invoice_date, i.amount_cents, i.patient_name, i.patient_birthdate, i.received_at,
                i.parked_at, i.transfer_at, i.printed_at, i.lxp_status, i.lxp_job_id, i.lxp_sent_at, i.lxp_mode, i.lxp_error, i.lxp_duplikat,
                i.mail_status, i.mail_sent_at, i.mail_weg, i.brief_wartet, CASE WHEN i.pdf IS NULL THEN NULL ELSE '%PDF-' END AS pdf
            FROM invoice_inbox i
            WHERE i.superseded_at IS NULL AND i.received_at >= CAST(? AS INTEGER)
              AND i.t2med_bezahlt IS NULL
              AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice = i.invoice_number AND p.storno_at IS NULL AND p.payment_status IN (" . self::AKTIV_SQL . "))
            ORDER BY i.received_at DESC", [$frist])->fetchAll();
        $out = [];
        $ausT2med = $wahl = [];
        $offeneBesuche = $zeilen && $anzeige ? $this->t2medBesuche() : [];   // einmal je Abfrage statt je Patient
        foreach ($zeilen as $row) {
            $person = $row['patient_name'] . "\n" . $row['patient_birthdate'];
            if ($anzeige) {
                $ausT2med[$person] ??= $this->linkedVisit((string)$row['patient_name'], (string)$row['patient_birthdate'], $offeneBesuche) !== null;
                $wahl[$person] ??= $this->versand->wahl($row);   // hängt nur an Name und Geburtsdatum: einmal je Patient
            }
            $out[] = ['id' => $row['id'], 'number' => $row['invoice_number'], 'invoice_date' => $row['invoice_date'], 'amount_cents' => (int)$row['amount_cents'],
                'patient' => $row['patient_name'], 'birthdate' => $row['patient_birthdate'],
                'postable' => $row['pdf'] !== null, 'letter' => Letterxpress::state($row), 'mail' => RechnungMail::state($row), 'versand' => $anzeige ? $this->versand->planKurz($row, $wahl[$person]) : [],
                'received_at' => (int)$row['received_at'], 'parked' => $row['parked_at'] !== null, 'transfer' => $row['transfer_at'] !== null, 'printed' => $row['printed_at'] !== null, 'brief' => $row['brief_wartet'] !== null,
                't2med' => $ausT2med[$person] ?? false];
        }
        return $out;
    }
    /**
     * Patientenkarte der Basis: offene Rechnungen dieses Patienten (Gruppen „Offen“ und „Zurückgestellt“ der Startseite; Verschicktes wartet auf Geld
     * und steht hier nicht). Auf der Rechnung stehen nur Name und Geburtsdatum – beide müssen passen. $vorgang = gerade geöffnete Rechnung.
     */
    public function offenFuerPatient(array $patient, string $vorgang, string $base): array {
        if (!$this->config->get('invoice_inbox', 'enabled', false) || $patient['geburtsdatum'] === '') return [];
        $frist = time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400;
        $zeilen = $this->db->query("SELECT i.id, i.amount_cents, i.patient_name, i.patient_birthdate FROM invoice_inbox i
            WHERE i.superseded_at IS NULL AND i.received_at >= CAST(? AS INTEGER) AND i.patient_birthdate = ? AND i.transfer_at IS NULL AND i.printed_at IS NULL
              AND COALESCE(i.lxp_status, '') != 'sent' AND COALESCE(i.mail_status, '') NOT IN ('sent', 'simulated')
              AND i.t2med_bezahlt IS NULL
              AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice = i.invoice_number AND p.storno_at IS NULL AND p.payment_status IN (" . self::AKTIV_SQL . "))
            ORDER BY i.received_at DESC", [$frist, $patient['geburtsdatum']])->fetchAll();
        $offen = array_values(array_filter($zeilen, static fn(array $r): bool => $r['id'] !== $vorgang
            && \PraxisherzKarte::passt(['nummer' => ''] + $patient, ['nachname' => $r['patient_name'], 'geburtsdatum' => $r['patient_birthdate']])));
        if (!$offen) return [];
        $summe = number_format(array_sum(array_column($offen, 'amount_cents')) / 100, 2, ',', '.') . ' €';
        $n = count($offen);
        // An der Kasse selbst ist schon eine Rechnung offen: deutlich als weitere benennen, sonst liest sich die Summe wie der Betrag zum Bezahlen.
        $text = $vorgang !== '' ? 'Noch ' . $n . ' weitere Rechnung' . ($n === 1 ? '' : 'en') . ' offen, ' . $summe : ($n === 1 ? '1 offene Rechnung' : $n . ' offene Rechnungen') . ', ' . $summe;
        return [\PraxisherzKarte::zeile($text, $base . '/?rechnung=' . $offen[0]['id'], 'rechnung', '', ($vorgang !== '' ? 'Noch ' : '') . ($n === 1 ? '1 Rechnung' : $n . ' Rechnungen'))];
    }

    /** Jüngster noch gültiger, aus t2med per FHIR gestarteter Vorgang (mit Zugriff auf die Akte), der zu Name und Geburtsdatum passt. */
    private function linkedVisit(string $name, string $birthdate, ?array $besuche = null): ?array {
        if ($birthdate === '' || $name === '') return null;
        foreach ($besuche ?? $this->t2medBesuche() as $v) {
            if (T2medInvoice::matches(['patient_name' => $name, 'patient_birthdate' => $birthdate], (string)$v['patient_name'], (string)$v['patient_birthdate'])) return $v;
        }
        return null;
    }
    /** Noch gültige, aus T2med gestartete Vorgänge mit Zugriff auf die Akte (jüngste zuerst, höchstens 50). */
    private function t2medBesuche(): array {
        return $this->db->query("SELECT * FROM visits WHERE completed_at IS NULL AND expires_at>? AND oauth_cipher<>'' AND patient_id NOT IN ('manual','inbox') AND context_id NOT LIKE 'manual-%' AND context_id NOT LIKE 'inbox-%' AND id NOT IN (SELECT visit_id FROM laborauftraege) ORDER BY created_at DESC LIMIT 50", [time()])->fetchAll();
    }
    // --- Fortlaufende Nummern, Verarbeitete Rechnungen, Storno ---------------------------------
    private function zone(): \DateTimeZone { return new \DateTimeZone($this->config->get('app', 'timezone')); }
    private function jetzt(): int { return $this->zeit ?? time(); }
    private function jetztDatum(): \DateTimeImmutable { return (new \DateTimeImmutable('@' . $this->jetzt()))->setTimezone($this->zone()); }
    /** Testmodus? Es zählt, womit die Rechnung entstand: Eine Testrechnung bekommt nie eine echte Nummer und umgekehrt. */
    private function testrechnung(array $p): bool {
        $rechnung = $p['invoice_json'] ? json_decode((string)$p['invoice_json'], true) : null;
        return is_array($rechnung) && array_key_exists('mock', $rechnung) ? !empty($rechnung['mock']) : $this->config->get('sumup', 'mode') === 'mock';
    }
    /** Eine echte Rechnung wird im Testmodus nicht bezahlt und umgekehrt; sonst trüge eine Testzahlung eine echte Nummer. */
    private function modusPruefen(array $p): void {
        $test = $this->testrechnung($p);
        if ($test !== ($this->config->get('sumup', 'mode') === 'mock')) throw new Problem('Diese Rechnung stammt aus dem ' . ($test ? 'Testmodus.' : 'echten Betrieb; die Kasse läuft gerade im Testmodus.'), 409);
    }
    /**
     * Eigene Rechnung (IGeL/GOÄ, nicht T2med) ausstellen: Karte und Bar beim Bezahlen, Überweisung ($open) schon beim Anlegen. Nummer und Rechnungsdatum
     * (issued_at) stehen danach fest. Hat der Vorgang schon eine ausgestellte, noch offene Rechnung (Überweisung), dann gilt: gleicher Inhalt ⇒ ihre
     * Nummer, ihr Datum und ihr Wortlaut wandern auf diese Zahlung; anderer Inhalt ⇒ sie bekommt einen Storno mit eigener Nummer. Eine erfolglose
     * Kartenzahlung ändert an der offenen Rechnung nichts und verbraucht keine Nummer. Offene Überweisungen früherer Stände ohne Nummer enden wie bisher still.
     */
    private function numberIssued(string $id, bool $open = false): void {
        $fehlt = static fn(?array $p): bool => $p !== null && ($p['payment_status'] === 'successful' || ($open && $p['payment_status'] === 'transfer_open')) && $p['invoice_json'] && $p['t2med_invoice'] === null && ($p['doc_number'] ?? '') === '';
        if (!$fehlt($this->db->one('SELECT * FROM payments WHERE id=?', [$id]))) return;
        $run = function () use ($id, $fehlt): void {
            $p = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]);
            if (!$fehlt($p)) return;
            $nummer = ''; $ersetzt = [];
            foreach ($this->offeneRechnungen($p['visit_id'], $id) as $alt) {
                if ($this->testrechnung($alt) !== $this->testrechnung($p)) continue;   // eine Testzahlung berührt nie eine echte Rechnung (und umgekehrt)
                if ($alt['doc_number'] !== '' && ($nummer !== '' || !self::gleicheRechnung($alt, $p))) { $ersetzt[] = $alt; continue; }
                $this->db->query("UPDATE payments SET payment_status='cancelled', doc_number='', issued_at=NULL WHERE id=?", [$alt['id']]);
                if ($alt['doc_number'] === '') continue;
                $nummer = $alt['doc_number'];
                $this->db->query('UPDATE payments SET doc_number=?, issued_at=?, invoice_json=? WHERE id=?', [$nummer, $alt['issued_at'], $alt['invoice_json'], $id]);
                $this->db->query('UPDATE doc_numbers SET payment_id=? WHERE number=?', [$id, $nummer]);
            }
            if ($nummer === '') {
                // Der Nummernkreis folgt dem Rechnungsdatum: Eine Kartenzahlung vom 31.12., die erst am 1.1. bestätigt wird, gehört ins alte Jahr.
                $am = $p['paid_at'] !== null && !self::nurTag($p, $this->zone()) ? (int)$p['paid_at'] : $this->jetzt();
                $nummer = DocNumbers::issue($this->db, 'igel', (string)$this->config->get('numbers', 'igel_format', DocNumbers::DEFAULT_IGEL), (new \DateTimeImmutable('@' . $am))->setTimezone($this->zone()), $this->testrechnung($p), $id);
                $this->db->query('UPDATE payments SET doc_number=?, issued_at=? WHERE id=?', [$nummer, $am, $id]);
            }
            foreach ($ersetzt as $alt) $this->stornoBuchen($alt, 'Ersetzt durch Rechnung ' . $nummer);
        };
        if ($this->db->inTransaction) $run(); else $this->db->transaction($run);
    }
    /** Offene Überweisungen eigener Rechnungen in diesem Besuch, neueste zuerst. */
    private function offeneRechnungen(string $visitId, string $ausser = ''): array {
        return $this->db->query("SELECT * FROM payments WHERE visit_id=? AND id<>? AND payment_status='transfer_open' AND t2med_invoice IS NULL AND storno_at IS NULL ORDER BY rowid DESC", [$visitId, $ausser])->fetchAll();
    }
    /** Dieselbe Rechnung? Gleicher Patient, gleiche Leistungen, Beträge und gleiches Leistungsdatum. */
    private static function gleicheRechnung(array $a, array $b): bool {
        $kern = static function (array $p): array {
            $r = json_decode((string)$p['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
            return [(int)$p['amount_cents'], $r['items'], $r['total_cents'], $r['service_date'], $r['patient']['name'], $r['patient']['birthdate'], !empty($r['mock'])];
        };
        return $kern($a) === $kern($b);
    }
    /** Anzeigenummer einer Zahlung: T2med-Nummer, eigene Rechnungsnummer oder (ältere Einträge) Transaktionsnummer. */
    private static function displayNumber(array $p): string { return (string)($p['t2med_invoice'] ?: ($p['doc_number'] ?: ($p['transaction_id'] ?: $p['reference']))); }
    /** Verarbeitete Zahlungen für die Startseite: offene Überweisungen, solange sie offen sind; bezahlte und stornierte der letzten Tage. */
    public function processed(int $days = 7): array {
        $rows = $this->db->query("SELECT p.*, v.patient_name AS pname, s.id AS sid, s.number AS snumber, s.created_at AS sat FROM payments p JOIN visits v ON v.id=p.visit_id LEFT JOIN stornos s ON s.payment_id=p.id
            WHERE p.payment_status='transfer_open' OR ((p.payment_status='successful' OR p.storno_at IS NOT NULL) AND MAX(COALESCE(p.paid_at,p.issued_at,p.created_at),COALESCE(p.storno_at,0)) >= CAST(? AS INTEGER))
            ORDER BY p.payment_status='transfer_open' DESC, COALESCE(p.paid_at,p.issued_at,p.created_at) DESC LIMIT 500", [$this->jetzt() - $days * 86400])->fetchAll();
        usort($rows, static fn(array $a, array $b): int => (int)($b['paid_at'] ?? $b['issued_at'] ?? $b['created_at']) <=> (int)($a['paid_at'] ?? $a['issued_at'] ?? $a['created_at']));
        $out = [];
        foreach ($rows as $p) {
            $out[] = ['id' => $p['id'], 'number' => self::displayNumber($p), 'patient' => (string)$p['pname'], 'amount_cents' => (int)($p['corrected_cents'] ?? $p['amount_cents']),
                'method' => (string)($p['payment_method'] ?: 'card'), 'at' => (int)($p['paid_at'] ?? $p['issued_at'] ?? $p['created_at']), 'open_transfer' => $p['payment_status'] === 'transfer_open' && $p['storno_at'] === null,
                'nur_tag' => self::nurTag($p, $this->zone()), 'rechnungstag' => $this->rechnungstag($p), 'bezahlt' => $p['payment_status'] === 'successful',
                't2med' => $p['t2med_invoice'] !== null, 'storno' => $p['sid'] ? ['id' => $p['sid'], 'number' => $p['snumber'], 'at' => (int)$p['sat']] : null];
        }
        return [...$out, ...(new T2medBezahlt($this->db, $this->config))->zuletzt($this->jetzt() - $days * 86400)];
    }
    /** Tag der Rechnung (JJJJ-MM-TT): Ausstellung der eigenen Rechnung, sonst Beginn der Zahlung. */
    private function rechnungstag(array $p): string { return (new \DateTimeImmutable('@' . (int)($p['issued_at'] ?? $p['created_at'])))->setTimezone($this->zone())->format('Y-m-d'); }
    /**
     * Zahlung stornieren (Karte, Bar, Überweisung; IGeL und T2med-Rechnungen): Es entsteht ein eigener Stornobeleg mit neuer Nummer.
     * Die ursprüngliche Zahlung bleibt für die Buchhaltung unverändert erhalten, zählt aber nicht mehr in Tageswerten und Steuerliste;
     * eine T2med-Rechnung wird wieder offen. Eine Rückzahlung an den Patienten (Karte: Terminal/SumUp) erfolgt nicht automatisch.
     * $auchBezahlte = Recht „Rechnungen stornieren“; ohne es geht nur eine noch offene, unbezahlte Überweisung. Ob sie das ist, zählt erst hier
     * in der Transaktion: Ging das Geld gerade ein, wird nichts storniert. $alsOffen = Die Rückfrage nannte sie noch offen („bezahlt ist noch nichts“):
     * Dann gilt das auch mit dem Recht, damit niemand Geld zurückzuzahlen hat, ohne es zu wissen.
     */
    public function storno(string $paymentId, string $note, string $wer = '', bool $auchBezahlte = true, bool $alsOffen = false): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $paymentId)) throw new Problem('Ungültige Zahlung.', 422);
        $note = self::stornoGrund($note);
        // Dieselbe Sperre wie Geldeingang, Akteneintrag und Zahlartwechsel: Nichts davon läuft gleichzeitig mit dem Storno.
        return $this->db->locked('payment-' . $paymentId, function () use ($paymentId, $note, $wer, $auchBezahlte, $alsOffen): array {
            [$p, $s] = $this->db->transaction(function () use ($paymentId, $note, $auchBezahlte, $alsOffen): array {
                $this->numberIssued($paymentId, true);   // offene Überweisung aus früheren Ständen: bekommt für das Storno erst jetzt ihre Nummer
                $p = $this->db->one('SELECT * FROM payments WHERE id=?', [$paymentId]);
                if (!$p || ($p['storno_at'] === null && !in_array($p['payment_status'], ['successful', 'transfer_open'], true))) throw new Problem('Nur bezahlte oder offene Rechnungen lassen sich stornieren.', 409);
                if ((!$auchBezahlte || $alsOffen) && $p['storno_at'] === null && $p['payment_status'] !== 'transfer_open') throw self::istBezahlt($p, $auchBezahlte);
                return [$p, $this->stornoBuchen($p, $note)];
            });
            if ($wer !== '') (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('storno', $wer . ' ' . $paymentId);
            if (($p['labor'] ?? '') !== '') $this->labor->melden((string)$p['labor']);
            [$akte, $text] = $this->stornoInDieAkte($p, $s);
            return $s + ['akte' => $akte, 'message' => trim('Rechnung ' . $s['original_number'] . ' storniert, Stornorechnung ' . $s['number'] . '. ' . $text), 'hinweis' => $akte === 'hand'];
        });
    }
    /** Ablehnung, wenn die Rechnung (inzwischen) bezahlt ist: ohne das Recht „Rechnungen stornieren“ (403) oder obwohl die Rückfrage sie offen nannte (409). */
    private static function istBezahlt(array $p, bool $mitRecht): Problem {
        $text = ($p['payment_method'] === 'transfer' ? 'Zur Rechnung ' . self::displayNumber($p) . ' ist das Geld eingegangen, sie ist jetzt bezahlt.' : 'Die Rechnung ' . self::displayNumber($p) . ' ist bezahlt.') . ' Es wurde nichts storniert. ';
        return $mitRecht ? new Problem($text . 'Soll sie trotzdem storniert werden, bitte noch einmal stornieren und das Geld zurückzahlen.', 409)
            : new Problem($text . 'Bezahlte Rechnungen storniert nur, wer das Recht „Rechnungen stornieren“ hat. Bitte den Admin fragen (Einrichtung → Benutzer und Gruppen).', 403);
    }
    private static function stornoGrund(string $note): string {
        $note = trim((string)preg_replace('/\s+/u', ' ', $note));
        if (mb_strlen($note) > 200 || preg_match('/[\x00-\x1f]/', $note)) throw new Problem('Der Grund darf höchstens 200 Zeichen lang sein.', 422);
        return $note;
    }
    /** Storno mit eigener Nummer festhalten (nur in einer Transaktion): für das Stornieren von Hand, abgebrochene und durch eine andere ersetzte Rechnungen. */
    private function stornoBuchen(array $p, string $note): array {
        if ($p['storno_at'] !== null) throw new Problem('Diese Rechnung ist schon storniert.', 409);
        $zeit = $this->jetzt();
        $number = DocNumbers::issue($this->db, 'storno', (string)$this->config->get('numbers', 'storno_format', DocNumbers::DEFAULT_STORNO), $this->jetztDatum(), $this->testrechnung($p), $p['id']);
        $sid = self::id(); $amount = (int)($p['corrected_cents'] ?? $p['amount_cents']); $name = (string)($this->db->one('SELECT patient_name FROM visits WHERE id=?', [$p['visit_id']])['patient_name'] ?? '');
        $this->db->query('INSERT INTO stornos(id,payment_id,number,original_number,amount_cents,method,note,created_at,patient_name) VALUES(?,?,?,?,?,?,?,?,?)',
            [$sid, $p['id'], $number, self::displayNumber($p), $amount, $p['payment_method'] ?: 'card', $note, $zeit, $name]);
        // Eine offene Überweisung ist damit erledigt (keine Zahlung mehr zu erwarten); bezahlte Zahlungen behalten ihren Status.
        $n = $this->db->query("UPDATE payments SET payment_status=CASE WHEN payment_status='transfer_open' THEN 'cancelled' ELSE payment_status END, storno_at=?, voided_at=COALESCE(voided_at,?), correction_note=?
            WHERE id=? AND storno_at IS NULL AND payment_status IN ('successful','transfer_open')", [$zeit, $zeit, mb_substr('Storniert mit ' . $number . ($note !== '' ? ': ' . $note : ''), 0, 200), $p['id']])->rowCount();
        if ($n !== 1) throw new Problem('Diese Rechnung wurde inzwischen geändert. Bitte die Liste neu laden.', 409);
        return ['id' => $sid, 'number' => $number, 'original_number' => self::displayNumber($p), 'amount_cents' => $amount, 'method' => $p['payment_method'] ?: 'card', 'note' => $note, 'zeit' => $zeit];
    }
    /**
     * Steht die Zahlung in der T2med-Akte, kommt ein eigener Eintrag „storniert“ dazu (Freitext mit demselben Kürzel, gleiche Wege wie der Zahlungseintrag;
     * ändern oder löschen lässt sich der alte Eintrag über die Schnittstelle nicht). Klappt es nicht, bleibt das Storno gültig und die Meldung bittet um
     * den Eintrag von Hand. Liefert ['' | ok | hand | test, Satz für die Meldung]; der Stand steht auch in stornos.akte (Vorgänge).
     */
    private function stornoInDieAkte(array $p, array $s): array {
        $ziel = (string)($p['fhir_resource_id'] ?? '');
        $merken = function (string $stand, string $text) use ($s): array {
            $this->db->query('UPDATE stornos SET akte=? WHERE id=?', [$stand, $s['id']]);
            return [$stand, $text];
        };
        if (in_array($p['doc_status'], ['writing', 'unknown'], true)) return $merken('hand', 'Ob die Zahlung in der T2med-Akte steht, ist ungeklärt. Bitte dort nachsehen und das Storno bei Bedarf von Hand eintragen.');
        if ($p['doc_status'] !== 'written') return ['', ''];
        // Ohne Eintrag abgeschlossen: Nur wenn die Kasse um einen Eintrag von Hand gebeten hatte, gehört auch das Storno dazu.
        if ($ziel === 'manuell') return $p['error_message'] === '' ? ['', ''] : $merken('hand', 'Steht die Zahlung von Hand in der T2med-Akte, bitte dort auch das Storno eintragen.');
        if (str_starts_with($ziel, 'MockObservation/')) return $merken('test', 'Testmodus: Der Eintrag „storniert“ wurde nur nachgestellt.');
        $merken('hand', '');   // bis zur Bestätigung; bricht hier etwas ab, steht in den Vorgängen „von Hand“
        $text = implode("\n", array_filter(['Storno – ' . Money::format($s['amount_cents']), 'Rechnung ' . $s['original_number'] . ' ist storniert.', 'Stornorechnung: ' . $s['number'],
            'Storniert am ' . (new \DateTimeImmutable('@' . $s['zeit']))->setTimezone($this->zone())->format('d.m.Y \u\m H:i \U\h\r'), $s['note'] !== '' ? 'Grund: ' . $s['note'] : '']));
        $kuerzel = (string)$this->config->get('fhir', 'entry_code', 'ZAHLUNG');
        try {
            $besuch = $this->db->one('SELECT * FROM visits WHERE id=?', [$p['visit_id']]);
            $weg = $this->inDieAkte($besuch, [['name' => 'Storno', 'gdt' => ['text' => $text],
                'fhir' => self::teil(fn($f, string $kontext, string $token) => $this->fhir->eintrag($kontext, $token, $kuerzel, $text, $s['zeit']))]],
                'Storno', fn(): string => \PraxisherzGdt::platzHier(Suite::modul()));
            return $merken('ok', $weg['text'] ?: 'Das Storno steht in der T2med-Akte.');
        } catch (\PraxisherzUnklar $fehler) {
            return $merken('hand', 'Eintrag „storniert“ in T2med ungeklärt: ' . $fehler->getMessage() . ' Bitte in der Akte nachsehen.');
        } catch (\Throwable $fehler) {
            if (!$fehler instanceof \RuntimeException && !$fehler instanceof \InvalidArgumentException) error_log('praxisherz-kasse: Storno ' . $p['id'] . ': ' . get_class($fehler) . ': ' . $fehler->getMessage());
            return $merken('hand', 'Das Storno steht nicht in der T2med-Akte: ' . $fehler->getMessage() . ' Bitte dort von Hand eintragen.');
        }
    }
    /** PDF zu einer verarbeiteten Zahlung (Rechnung oder Beleg) für die Startseite. */
    public function processedPdf(string $paymentId): string {
        if (!preg_match('/^[a-f0-9]{32}$/D', $paymentId)) throw new Problem('Ungültige Zahlung.', 422);
        $this->numberIssued($paymentId);
        $zeile = $this->db->one('SELECT * FROM payments WHERE id=?', [$paymentId]) ?? throw new Problem('Zahlung nicht gefunden.', 404);
        if (!self::hatBeleg($zeile)) throw new Problem('Für diese Zahlung gibt es keinen Beleg.', 409);
        $quelle = $this->receiptSource($zeile);
        return ReceiptPdf::convert($quelle);
    }
    /** Beleg vorhanden: bezahlt, offene Überweisung oder ausgestellte, dann stornierte Rechnung (sie bleibt mit dem Vermerk „storniert“ abrufbar). */
    private static function hatBeleg(array $p): bool {
        return in_array($p['payment_status'], ['successful', 'transfer_open'], true) || ($p['payment_status'] === 'cancelled' && $p['storno_at'] !== null && $p['invoice_json'] && $p['doc_number'] !== '');
    }
    /** PDF zu einem Buchhaltungsposten ('z:<Zahlung>' Rechnung, 's:<Storno>' Stornobeleg); null, wenn keines (mehr) vorliegt. */
    public function buchhaltungPdf(string $posten): ?string {
        if (!preg_match('/^([zs]):([a-f0-9]{32})$/D', $posten, $m)) return null;
        try {
            if ($m[1] === 's') return $this->stornoPdf($m[2]);
            $p = $this->db->one('SELECT inbox_id, invoice_json FROM payments WHERE id=?', [$m[2]]);
            if (!$p) return null;
            if ($p['inbox_id'] !== null) {
                return RechnungPdf::lesen($this->db, (string)$p['inbox_id']);
            }
            return $p['invoice_json'] ? $this->processedPdf($m[2]) : null;
        } catch (\Throwable $e) {
            error_log('praxisherz-kasse: Beleg für die Buchhaltung: ' . get_class($e) . ': ' . $e->getMessage());
            return null;
        }
    }
    /**
     * PDF für „Drucken“ in den Vorgängen: $art 'p' = Zahlung (T2med: Original aus dem Eingang, solange vorhanden; IGeL: Rechnung der Kasse),
     * 'e' = noch nicht bezahlte Rechnung aus dem Eingang.
     */
    public function rechnungPdf(string $art, string $id): string {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        $tage = (int)$this->config->get('invoice_inbox', 'max_age_days', 14);
        $weg = new Problem('Die T2med-Rechnung liegt nicht mehr vor (sie bleibt ' . $tage . ' Tage gespeichert). Bitte in T2med erneut drucken.', 404);
        if ($art === 'e') {
            return RechnungPdf::lesen($this->db, $id) ?? throw $weg;
        }
        $p = $this->db->one('SELECT inbox_id, invoice_json, t2med_invoice FROM payments WHERE id=?', [$id]) ?? throw new Problem('Zahlung nicht gefunden.', 404);
        if ($p['inbox_id'] !== null || $p['t2med_invoice'] !== null) {
            return ($p['inbox_id'] !== null ? RechnungPdf::lesen($this->db, (string)$p['inbox_id']) : null) ?? throw $weg;
        }
        return $this->processedPdf($id);
    }
    public function buchhaltung(): Buchhaltung { return new Buchhaltung($this->db, $this->config, fn(string $k): ?string => $this->buchhaltungPdf($k)); }
    public function stornoPdf(string $stornoId): string { return ReceiptPdf::convert($this->stornoQuelle($stornoId)); }
    /** Stornorechnung auf dem Bondrucker; derselbe Druckschlüssel druckt nie zweimal. */
    public function stornoPrint(string $stornoId, array $input): array {
        $quelle = $this->stornoQuelle($stornoId);
        $zahlung = $this->db->one('SELECT payment_id FROM stornos WHERE id=?', [$stornoId])['payment_id'];
        return $this->bonDrucken($zahlung, self::anfrageSchluessel($input, 'Ungültiger Druckschlüssel.'), static fn(): string => $quelle);
    }
    private function stornoQuelle(string $stornoId): string {
        if (!preg_match('/^[a-f0-9]{32}$/D', $stornoId)) throw new Problem('Ungültiger Stornobeleg.', 422);
        $s = $this->db->one('SELECT * FROM stornos WHERE id=?', [$stornoId]) ?? throw new Problem('Stornobeleg nicht gefunden.', 404);
        $p = $this->db->one('SELECT * FROM payments WHERE id=?', [$s['payment_id']]);
        $vom = $p['issued_at'] !== null ? implode('.', array_reverse(explode('-', $this->rechnungstag($p)))) : '';
        return InvoiceReceipt::storno(['mock' => $this->testrechnung($p), 'practice' => $this->praxisFuerBeleg(), 'number' => $s['number'], 'original_number' => $s['original_number'], 'original_date' => $vom,
            'date' => (new \DateTimeImmutable('@' . $s['created_at']))->setTimezone($this->zone())->format('d.m.Y H:i'), 'patient' => $s['patient_name'], 'note' => $s['note'], 'amount_cents' => (int)$s['amount_cents']]);
    }
    private static function isManual(array $visit): bool { return str_starts_with((string)$visit['context_id'], 'manual-'); }
    /** Vorgang ohne Zugang zur Patientenakte: freie Eingabe oder Rechnung aus dem Eingang ohne Aufruf aus T2med. */
    private static function ohneAkte(array $visit): bool { return self::isManual($visit) || $visit['patient_id'] === 'inbox'; }
    /**
     * Kartenzahlung ohne Patientenakte: Betreff und Betrag eingeben, das Terminal startet sofort.
     * Ergebnis ist wie beim Aufruf aus T2med ein einmaliger Startlink zum neuen Vorgang.
     */
    public function manualStart(array $input): array {
        $betreff = trim(self::string($input, 'label', 80));
        if (preg_match('/[\x00-\x1f\x7f]/', $betreff)) throw new Problem('Der Betreff enthält ungültige Zeichen.');
        $betrag = self::string($input, 'amount', 16);
        $schluessel = self::vorgangsschluessel($input);
        $neu = $this->besuchOhneAkte(null, 'manual', 'Manuelle Zahlung', '');
        $besuch = $this->db->one('SELECT * FROM visits WHERE id=?', [$neu]);
        $auftrag = ['services' => [], 'manual_amount' => $betrag, 'manual_label' => $betreff, 'request_id' => $schluessel, 'method' => 'card'];
        try {
            $this->start($besuch, $auftrag);
        } catch (\Throwable $fehler) {
            // Ohne angelegte Zahlung bleibt kein leerer Vorgang zurück.
            $this->db->query('DELETE FROM visits WHERE id=? AND NOT EXISTS (SELECT 1 FROM payments WHERE visit_id=visits.id)', [$neu]);
            throw $fehler;
        }
        return ['url' => $this->startlink($neu)];
    }

    /** Schlüssel „request_id“ des Browsers, über den eine wiederholte Anfrage dieselbe Zahlung findet. */
    private static function vorgangsschluessel(array $input): string {
        $wert = self::string($input, 'request_id', 64);
        if (preg_match('/^[A-Za-z0-9-]{16,64}$/D', $wert) !== 1) throw new Problem('Ungültiger Vorgangsschlüssel.');
        return $wert;
    }
    private function editable(array $besuch): void {
        if (isset($besuch['completed_at'])) throw new Problem('Dieser Vorgang ist bereits abgeschlossen.', 409);
    }
    public function saveService(array $visit, array $input): void { $this->editable($visit); (new Catalog($this->db, $this->config))->saveService($input); Vertraege::listeSchreiben($this->db); }
    public function deleteService(array $visit, string $id): void { $this->editable($visit); (new Catalog($this->db, $this->config))->deleteService($id); Vertraege::listeSchreiben($this->db); }
    public function saveGroup(array $visit, array $input): void { $this->editable($visit); (new Catalog($this->db, $this->config))->saveGroup($input); }
    public function deleteGroup(array $visit, string $id): void { $this->editable($visit); (new Catalog($this->db, $this->config))->deleteGroup($id); }
    /**
     * Startet eine Zahlung (Karte, Bar oder Überweisung) für die gewählten Leistungen, Kombinationen und einen freien Betrag.
     * Wiederholte Anfragen mit gleichem Vorgangsschlüssel liefern dieselbe Zahlung zurück.
     */
    public function start(array $visit, array $input): array {
        $schluessel = self::vorgangsschluessel($input);
        $einzeln = ServiceCatalog::ids($input['services'] ?? []);
        $kombis = ServiceCatalog::ids($input['groups'] ?? []);
        $gruende = self::begruendungen($input['reasons'] ?? []);
        $datumEingabe = self::string($input, 'service_date', 10, false);
        $datum = $this->leistungsdatum($datumEingabe);
        $frei = self::string($input, 'manual_amount', 16, false);
        $art = self::string($input, 'method', 8, false);
        if ($art === '') $art = 'card';
        if (!in_array($art, ['card', 'cash', 'transfer'], true)) throw new Problem('Ungültige Zahlungsart.');

        // Prüfsumme der Anfrage. Ältere Anfragen ohne Kombinationen/Gründe/Datum behalten ihre bisherige Form.
        $teile = [$einzeln, $frei];
        foreach (['groups', 'reasons', 'service_date'] as $feld) {
            if (!array_key_exists($feld, $input)) continue;
            array_push($teile, $kombis, $gruende, $datumEingabe);
            break;
        }
        if (($input['manual_label'] ?? '') !== '') $teile[] = 'label:' . self::string($input, 'manual_label', 80, false);
        if ($art !== 'card') $teile[] = $art;
        // Zusatzwerte zur Blutabnahme: Posten kommen allein aus dem unterschriebenen Angebot, nie aus dem Browser; „ohne Unterschrift“ gibt es hier nicht.
        $labor = $this->laborFrisch($visit);
        if ($labor === null && array_key_exists('labor', $input)) throw new Problem('Dieser Vorgang gehört zu keinem Termin mit Zusatzwerten. Bitte neu laden.', 409);
        if ($labor !== null && ($einzeln || $kombis || $frei !== '')) throw new Problem('In diesem Vorgang werden nur die Zusatzwerte zum Termin kassiert.', 409);
        if ($labor !== null) $teile[] = 'labor:' . $labor['kennung'];
        $pruefsumme = hash('sha256', json_encode($teile, JSON_THROW_ON_ERROR));

        if (self::isManual($visit) && $labor === null) $this->freienPatientenSetzen($visit, $input);
        $this->vertraege->uebernehmen();

        $ergebnis = $this->db->locked('reader', function () use ($visit, $schluessel, $pruefsumme, $einzeln, $frei, $kombis, $gruende, $datum, $input, $art, $labor): array {
            $frueher = $this->db->one('SELECT * FROM payments WHERE request_id=?', [$schluessel]);
            if ($frueher !== null) {
                $passt = $frueher['visit_id'] === $visit['id'] && $frueher['request_hash'] === $pruefsumme;
                if (!$passt) throw new Problem('Der Vorgangsschlüssel gehört zu einer anderen Zahlung.', 409);
                return $this->publicPayment($frueher);
            }
            $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
            $this->editable($aktuell);
            $laufend = $this->aktiveZahlung($visit['id']);
            if ($laufend !== null) return $this->publicPayment($laufend);
            // Nur die Karte braucht das Terminal.
            if ($art === 'card' && $this->readerPayment($visit) !== null) {
                throw new Problem('Das Terminal ist belegt. Sie können den anderen Vorgang unten prüfen oder abbrechen.', 409);
            }
            $neu = $this->db->transaction(function () use ($aktuell, $schluessel, $pruefsumme, $einzeln, $frei, $kombis, $gruende, $datum, $input, $art, $labor): array {
                $steuer = Tax::settings($this->config);
                $gewaehlt = [];
                if ($labor !== null) ['posten' => $posten, 'summe' => $summe, 'tag' => $datum] = $this->labor->zurZahlung($labor['kennung'], $input['labor'] ?? null);
                else [$posten, $summe, $gewaehlt] = $this->positionen($einzeln, $kombis, $gruende, $steuer);
                // Leistungen mit „Unterschrift erforderlich“: ohne eingegangene Unterschrift nur nach Rückfrage und Bestätigung.
                // Wer ohne Unterschrift kassiert, wird mit Namen und Zeit an der Zahlung vermerkt (Vorgänge) und im Protokoll festgehalten.
                $ohneVon = '';
                if ($gewaehlt) {
                    $fehlt = $this->unterschriftFehlt($aktuell, $gewaehlt);
                    if ($fehlt && !empty($input['ohne_unterschrift'])) $ohneVon = self::bestaetigtVon();
                    elseif ($fehlt) throw new Problem('Für „' . implode('“, „', array_slice($fehlt, 0, 3)) . '“ ist eine Unterschrift erforderlich, sie liegt noch nicht vor. Bitte zuerst unterschreiben lassen oder die Zahlung ohne Unterschrift ausdrücklich bestätigen.', 409);
                }
                if ($frei !== '') {
                    $cent = Money::cents($frei, $this->config->get('app', 'max_amount_cents'));
                    $summe += $cent;
                    $posten[] = [
                        'id' => null,
                        'label' => self::string($input, 'manual_label', 80, false) ?: 'Sonstiger Betrag',
                        'price_cents' => $cent,
                        'vat_rate' => Tax::rateFor($steuer, $steuer['manual_vat']),
                    ];
                }
                if ($summe <= 0 || $summe > $this->config->get('app', 'max_amount_cents')) throw new Problem('Bitte Leistungen oder einen zulässigen Betrag auswählen.');
                $praxisOk = $this->config->practiceReady();
                $mitZiffer = 0;
                foreach ($posten as $p) if (($p['goae_code'] ?? '') !== '') $mitZiffer++;
                if ($mitZiffer > 0 && !$praxisOk) throw new Problem('Für GOÄ-Belege bitte zuerst Praxisname und Anschrift unter Einrichtung → Praxisdaten eintragen.');
                if ($art === 'cash' && !$praxisOk) throw new Problem('Für Barzahlungen wird eine Rechnung erstellt. Bitte zuerst Praxisname und Anschrift unter Einrichtung → Praxisdaten eintragen.', 409);
                $rechnung = $praxisOk ? $this->rechnungsdaten($aktuell, $posten, $summe, $datum, $steuer, $mitZiffer === count($posten)) : null;
                $neu = self::id();
                if ($art === 'transfer') {
                    if (!$this->bank->ready()) throw new Problem('Für Überweisungen fehlen die Kontodaten (Einrichtung → Praxisdaten → Konto).', 409);
                    if ($rechnung === null) throw new Problem('Für Überweisungen wird eine Rechnung erstellt. Bitte zuerst Praxisname und Anschrift unter Einrichtung → Praxisdaten eintragen.', 409);
                }
                $werte = [
                    'id' => $neu, 'visit_id' => $aktuell['id'], 'request_id' => $schluessel, 'request_hash' => $pruefsumme,
                    'amount_cents' => $summe, 'services_json' => json_encode($posten, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => $this->jetzt(), 'invoice_json' => $rechnung, 'labor' => $labor['kennung'] ?? '',
                ];
                $gross = strtoupper($neu);
                if ($art === 'card') {
                    $werte += ['reference' => 'POS-' . $gross, 'reader_id' => $this->terminalKennung(), 'payment_status' => 'starting'];
                } elseif ($art === 'cash') {
                    // Bar ist sofort bezahlt; die Nummer zählt je Jahr (Testmodus getrennt).
                    $werte += ['reference' => 'BAR-' . $gross, 'reader_id' => 'cash', 'payment_status' => 'successful', 'paid_at' => $this->jetzt(),
                        'transaction_id' => $this->cashNumber(), 'payment_method' => 'cash'];
                } else {
                    $werte += ['reference' => 'UEB-' . $gross, 'reader_id' => 'transfer', 'payment_status' => 'transfer_open', 'payment_method' => 'transfer'];
                }
                $this->zahlungSpeichern($werte);
                if ($gewaehlt) $this->vertraege->vermerken($aktuell, $gewaehlt, $neu);
                if ($art !== 'card') $this->numberIssued($neu, true);   // Karte erst nach der Zahlung: Ein abgelehnter Versuch verbraucht keine Nummer
                if ($ohneVon !== '') {
                    $this->db->query('UPDATE payments SET ohne_unterschrift_von=?, ohne_unterschrift_at=? WHERE id=?', [$ohneVon, time(), $neu]);
                    (new AuditLog($this->config->get('app', 'state_dir')))->write('ohne_unterschrift', Suite::modul()->benutzer() . ' ' . strtoupper($neu));
                }
                $this->markAutoPrint($neu, $input);
                return $this->db->one('SELECT * FROM payments WHERE id=?', [$neu]);
            });
            if ($neu['payment_method'] === 'card') return $this->begin($neu);
            // „Rechnung drucken“ statt sofort zu bezahlen: Die Rechnung kommt gleich aus dem Drucker
            if ($labor !== null && $art === 'transfer') { $this->autoPrint($neu['id']); $neu = $this->db->one('SELECT * FROM payments WHERE id=?', [$neu['id']]); }
            return $this->publicPayment($neu);
        });
        if ($labor !== null) $this->labor->melden($labor['kennung']);
        return $ergebnis;
    }

    /** Laufende oder erfolgreiche, nicht stornierte Zahlung eines Besuchs. */
    private function aktiveZahlung(string $besuch): ?array {
        return $this->db->one('SELECT * FROM payments WHERE visit_id = ? AND storno_at IS NULL AND payment_status IN (' . self::AKTIV_SQL . ')', [$besuch]);
    }

    /** Kennung des Kartenterminals (im Testbetrieb ohne eingetragenes Terminal ein Platzhalter). */
    private function terminalKennung(): string {
        $kennung = $this->config->get('sumup', 'reader_id');
        return $kennung ?: 'mock-reader';
    }

    /** Fügt eine Zahlung mit den angegebenen Spalten ein (in der Transaktion noch einmal geprüft: höchstens eine laufende oder erfolgreiche je Besuch). */
    private function zahlungSpeichern(array $werte): void {
        if ($this->aktiveZahlung($werte['visit_id']) !== null) throw new Problem('Für diesen Vorgang gibt es schon eine andere Zahlung. Bitte die Seite neu laden.', 409);
        // Was später von selbst druckt (Quittung nach der Karte, Rechnung nach dem Abschluss), druckt am PC, an dem die Zahlung begann.
        $werte['druck_platz'] = Suite::platz();
        $spalten = array_keys($werte);
        $platzhalter = implode(',', array_fill(0, count($spalten), '?'));
        $this->db->query('INSERT INTO payments(' . implode(',', $spalten) . ') VALUES(' . $platzhalter . ')', array_values($werte));
    }

    /** Begründungen je Leistung (Schlüssel = Leistungskennung), sortiert nach Schlüssel. */
    private static function begruendungen(mixed $roh): array {
        if (!is_array($roh) || count($roh) > 100) throw new Problem('Ungültige Begründungen.');
        $gruende = [];
        foreach ($roh as $leistung => $text) {
            if (!is_string($leistung) || preg_match('/^[a-f0-9]{32}$/D', $leistung) !== 1) throw new Problem('Ungültige Begründungszuordnung.');
            $gruende[$leistung] = self::string(['reason' => $text], 'reason', 800, false);
        }
        ksort($gruende);
        return $gruende;
    }

    /** Leistungsdatum: leer = heute; sonst ein echtes Datum, das nicht in der Zukunft liegt. */
    private function leistungsdatum(string $eingabe): string {
        $heute = $this->jetztDatum()->format('Y-m-d');
        if ($eingabe === '') return $heute;
        $gelesen = \DateTimeImmutable::createFromFormat('!Y-m-d', $eingabe);
        if ($gelesen === false || $gelesen->format('Y-m-d') !== $eingabe || $eingabe > $heute) {
            throw new Problem('Bitte ein gültiges Leistungsdatum bis einschließlich heute angeben.');
        }
        return $eingabe;
    }

    /** Freie Eingabe ohne Akte: Name (und Geburtsdatum) für Beleg oder Rechnung, solange keine Zahlung läuft oder offen ist. */
    private function freienPatientenSetzen(array $visit, array $input): void {
        $name = trim(self::string($input, 'patient_name', 80, false));
        if ($name === '') return;
        if (preg_match('/[\x00-\x1f\x7f<>]/', $name)) throw new Problem('Der Name enthält ungültige Zeichen.');
        $geburt = trim(self::string($input, 'patient_birthdate', 10, false));
        if ($geburt !== '') {
            $tag = \DateTimeImmutable::createFromFormat('!Y-m-d', $geburt);
            $gueltig = $tag !== false && $tag->format('Y-m-d') === $geburt && $geburt <= date('Y-m-d');
            if (!$gueltig) throw new Problem('Bitte ein gültiges Geburtsdatum angeben.');
        }
        // Patientennummer nur mit Patient aus dem Telefonbuch (Patientenwahl der Basis): dann geht die Zahlung über den automatischen Abgleich in die Akte.
        $nummer = ltrim(trim(self::string($input, 'patient_nummer', 12, false)), '0');
        if ($nummer !== '' && (!preg_match('/^[1-9][0-9]{0,11}$/D', $nummer) || $geburt === '')) $nummer = '';
        $this->db->transaction(function () use ($visit, $name, $geburt, $nummer): void {
            $alt = $this->db->one('SELECT * FROM visits WHERE id=? AND completed_at IS NULL', [$visit['id']]);
            if ($alt === null || [$alt['patient_name'], $alt['patient_birthdate'], (string)$alt['patient_nummer']] === [$name, $geburt, $nummer]) return;
            // Läuft oder steht noch eine Zahlung bzw. offene Rechnung, gehört der Vorgang weiter dem bisherigen Patienten.
            if ($this->aktiveZahlung($alt['id']) !== null) return;
            if ($this->offeneRechnungen($alt['id'])) throw new Problem('In diesem Vorgang ist noch eine Rechnung auf „' . $alt['patient_name'] . '“ offen. Bitte zuerst stornieren oder auf der Startseite mit „+“ einen eigenen Vorgang beginnen.', 409);
            // Falscher Name war der Grund des Stornos: Die stornierten Rechnungen behalten ihren Patienten in einem eigenen Vorgang, neu kassiert wird auf den richtigen.
            if ($this->db->one('SELECT 1 FROM payments WHERE visit_id=? AND storno_at IS NOT NULL', [$alt['id']]) !== null) {
                $this->db->query('UPDATE payments SET visit_id=? WHERE visit_id=?', [$this->besuchAbspalten($alt['id']), $alt['id']]);
            }
            $this->db->query('UPDATE visits SET patient_name=?, patient_birthdate=?, patient_nummer=? WHERE id=?', [$name, $geburt, $nummer, $alt['id']]);
        });
    }

    /**
     * Einzelleistungen und Kombinationen zu Rechnungsposten auflösen.
     * Gibt [Posten, Summe in Cent] zurück; der Steuersatz wird zum Zeitpunkt der Zahlung festgehalten.
     */
    private function positionen(array $einzeln, array $kombis, array $gruende, array $steuer): array {
        $alle = $einzeln;
        foreach ($kombis as $kombi) {
            $eintrag = $this->db->one('SELECT service_ids_json FROM service_groups WHERE active = 1 AND id = ?', [$kombi]);
            if ($eintrag === null) throw new Problem('Eine ausgewählte Kombination wurde gelöscht. Bitte Auswahl aktualisieren.');
            foreach (json_decode($eintrag['service_ids_json'], true, 32, JSON_THROW_ON_ERROR) as $teil) $alle[] = $teil;
        }
        $alle = array_values(array_unique($alle));
        sort($alle);
        if (count($alle) > 100) throw new Problem('Bitte höchstens 100 Einzelleistungen auswählen.');
        if (array_diff(array_keys($gruende), $alle) !== []) throw new Problem('Eine Begründung gehört nicht zur Auswahl.');

        $posten = [];
        $summe = 0;
        foreach ($alle as $kennung) {
            $l = $this->db->one('SELECT id, label, price_cents, goae_code, factor, fee_type, on_request, vat, default_reason FROM services WHERE active = 1 AND id = ?', [$kennung]);
            if ($l === null) throw new Problem('Eine ausgewählte Leistung wurde gelöscht. Bitte Auswahl aktualisieren.');
            $vorgabe = (string)($l['default_reason'] ?? '');
            $mitMwst = (bool)$l['vat'];
            unset($l['default_reason'], $l['vat']);
            $l['vat_rate'] = Tax::rateFor($steuer, $mitMwst);
            $l['reason'] = $gruende[$kennung] ?? '';
            if (ServiceCatalog::needsReason($l)) {
                // Ohne eigene Begründung gilt die fest hinterlegte der Leistung.
                if ($l['reason'] === '') $l['reason'] = $vorgabe;
                if ($l['reason'] === '') throw new Problem('Bitte die Faktorsteigerung für „' . $l['label'] . '“ begründen.');
            }
            $posten[] = $l;
            $summe += $l['price_cents'];
        }
        usort($posten, static fn(array $x, array $y): int => strnatcasecmp($x['goae_code'] ?: $x['label'], $y['goae_code'] ?: $y['label']));
        // Höchstwerte der Laborziffern (H1–H4): Einzelleistungen bleiben aufgeführt, berechnet wird höchstens der Höchstwert.
        $posten = Hoechstwert::anwenden($posten);
        return [$posten, Hoechstwert::summe($posten), $alle];
    }

    /** Daten der in der Kasse erzeugten Rechnung (JSON), unveränderlich ab der Zahlung. */
    private function rechnungsdaten(array $besuch, array $posten, int $summe, string $datum, array $steuer, bool $nurGoae): string {
        $praxis = [];
        foreach (['name', 'street', 'city', 'contact'] as $feld) $praxis[$feld] = $this->config->get('practice', $feld, '');
        $daten = [
            'title' => $nurGoae ? 'PRIVATÄRZTLICHE RECHNUNG' : 'LEISTUNGSBELEG',
            'timezone' => $this->config->get('app', 'timezone'),
            'mock' => $this->config->get('sumup', 'mode') === 'mock',
            'practice' => $praxis,
            'patient' => [
                'id' => $besuch['patient_id'],
                'name' => $besuch['patient_name'],
                'birthdate' => $besuch['patient_birthdate'],
                'address' => json_decode($besuch['patient_address'], true, 32, JSON_THROW_ON_ERROR),
            ],
            'service_date' => $datum,
            'items' => $posten,
            'total_cents' => $summe,
            'tax' => array_intersect_key($steuer, array_flip(['small_business', 'tax_id', 'exempt_note', 'small_business_note'])),
        ];
        return json_encode($daten, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
    /** Fortlaufende Nummer für Bar (BAR-2026-0001) bzw. Überweisung (UEB-…), im Testmodus mit „TEST-“. Nur in der Transaktion aufrufen. */
    private function cashNumber(string $method = 'cash'): string {
        $jahr = $this->jetztDatum()->format('Y');
        $vorsatz = $this->config->get('sumup', 'mode') === 'mock' ? 'TEST-' : '';
        $vorsatz .= ($method === 'transfer' ? 'UEB' : 'BAR') . '-' . $jahr . '-';
        $hoechste = 0;
        $nummern = $this->db->query('SELECT transaction_id FROM payments WHERE payment_method = ? AND transaction_id LIKE ?', [$method, $vorsatz . '%'])->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($nummern as $nummer) $hoechste = max($hoechste, (int)substr((string)$nummer, strlen($vorsatz)));
        return $vorsatz . sprintf('%04d', $hoechste + 1);
    }
    /**
     * Zahlung einer T2med-Rechnung beginnt: offene Überweisungen zu T2med-Rechnungen (frühere Stände) enden. Eine ausgestellte eigene Rechnung ist etwas
     * anderes und bleibt offen; je Besuch gibt es aber nur eine Zahlung, deshalb zieht sie in einen eigenen Besuch desselben Patienten um.
     */
    private function platzFuerT2medRechnung(string $visitId): void {
        $this->db->query("UPDATE payments SET payment_status='cancelled' WHERE visit_id=? AND payment_status='transfer_open' AND t2med_invoice IS NOT NULL", [$visitId]);
        $offen = $this->offeneRechnungen($visitId);
        if (!$offen) return;
        $eigener = $this->besuchAbspalten($visitId);
        foreach ($offen as $p) $this->db->query('UPDATE payments SET visit_id=? WHERE id=?', [$eigener, $p['id']]);
    }
    /** Zweiter Besuch desselben Patienten für Zahlungen, die nicht im bisherigen bleiben können; gibt dessen Kennung zurück. Nur in der Transaktion aufrufen. */
    private function besuchAbspalten(string $visitId): string {
        $besuch = $this->db->one('SELECT * FROM visits WHERE id=?', [$visitId]);
        $besuch = ['id' => self::id(), 'created_at' => (int)$besuch['created_at'] - 1, 'completed_at' => null, 'signatur_offen' => 0] + $besuch;
        $this->db->query('INSERT INTO visits(' . implode(',', array_keys($besuch)) . ') VALUES(' . implode(',', array_fill(0, count($besuch), '?')) . ')', array_values($besuch));
        return $besuch['id'];
    }
    /**
     * Wechsel auf Karte (nur eigene Rechnungen), Bar oder Überweisung nach nicht erfolgter, abgebrochener oder offener Zahlung.
     * Posten (Leistungen bzw. T2med-Rechnung) und Betrag kommen aus der bisherigen Zahlung; eine schon ausgestellte Rechnung behält ihre Nummer (numberIssued).
     */
    public function switchMethod(array $visit, array $input): array {
        $id = self::string($input, 'payment_id', 32);
        $schluessel = self::vorgangsschluessel($input);
        $art = self::string($input, 'method', 8);
        if (!in_array($art, ['card', 'cash', 'transfer'], true)) throw new Problem('Ungültige Zahlungsart.');
        $this->vertraege->uebernehmen();
        $labor = $this->laborFrisch($visit);
        $ablauf = function () use ($visit, $id, $schluessel, $art): array {
            $frueher = $this->db->one('SELECT * FROM payments WHERE request_id=?', [$schluessel]);
            if ($frueher !== null) {
                if ($frueher['visit_id'] !== $visit['id']) throw new Problem('Der Vorgangsschlüssel gehört zu einer anderen Zahlung.', 409);
                return $this->publicPayment($frueher);
            }
            $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
            $this->editable($aktuell);
            $alt = $this->payment($visit, $id);
            if (!in_array($alt['payment_status'], ['failed', 'cancelled', 'transfer_open'], true)) {
                throw new Problem('Die Zahlungsart kann nur nach einer nicht erfolgten oder abgebrochenen Zahlung gewechselt werden. Bitte den laufenden Vorgang zuerst abbrechen.', 409);
            }
            if ($this->aktiveZahlung($visit['id']) !== null) throw new Problem('Für diesen Vorgang läuft bereits eine andere Zahlung.', 409);
            $this->modusPruefen($alt);
            // Zusatzwerte zur Blutabnahme: Der alte Betrag gilt nur, solange genau diese Auswahl unterschrieben ist
            if (($alt['labor'] ?? '') !== '' && $alt['payment_status'] !== 'transfer_open') $this->labor->nochGueltig($alt);
            $ausEingang = !empty($alt['inbox_id']);
            if ($ausEingang) {
                $offen = array_column($this->openInvoices($aktuell), 'id');
                if (!in_array($alt['inbox_id'], $offen, true)) throw new Problem('Diese Rechnung ist nicht mehr offen. Bitte Seite neu laden.', 409);
                if ($art === 'card') throw new Problem('Bitte die Kartenzahlung an der T2med-Rechnung starten.', 409);
                if ($art === 'transfer') throw new Problem('Bei T2med-Rechnungen steht der Überweisungs-QR-Code bereits auf der Rechnung. Hier gibt es nur Karte oder Bar.', 409);
            }
            if ($art === 'transfer' && !$this->bank->ready()) throw new Problem('Für Überweisungen fehlen die Kontodaten (Einrichtung → Praxisdaten → Konto).', 409);
            if ($art === 'card' && $this->readerPayment($visit) !== null) throw new Problem('Das Terminal ist belegt. Bitte den anderen Vorgang zuerst abschließen oder abbrechen.', 409);
            if (!$ausEingang && !$alt['invoice_json']) throw new Problem('Für Bar und Überweisung wird eine Rechnung erstellt. Bitte zuerst Praxisname und Anschrift unter Einrichtung → Praxisdaten eintragen.', 409);
            $neu = $this->db->transaction(function () use ($alt, $aktuell, $schluessel, $art): array {
                if ($alt['t2med_invoice'] !== null) $this->platzFuerT2medRechnung($aktuell['id']);
                $kennung = self::id();
                $ueberweisung = $art === 'transfer';
                $werte = [
                    'id' => $kennung,
                    'visit_id' => $aktuell['id'],
                    'request_id' => $schluessel,
                    'request_hash' => hash('sha256', json_encode(['switch', $alt['id'], $art], JSON_THROW_ON_ERROR)),
                    'amount_cents' => $alt['amount_cents'],
                    'services_json' => $alt['services_json'],
                    'created_at' => $this->jetzt(),
                    'invoice_json' => $alt['invoice_json'],
                    'inbox_id' => $alt['inbox_id'],
                    't2med_invoice' => $alt['t2med_invoice'],
                    'labor' => (string)($alt['labor'] ?? ''),
                    'payment_method' => $art,
                    'auto_print' => (int)$alt['auto_print'],
                ];
                if ($ueberweisung) {
                    $werte += ['reference' => 'UEB-' . strtoupper($kennung), 'reader_id' => 'transfer', 'payment_status' => 'transfer_open', 'paid_at' => null, 'transaction_id' => null];
                } elseif ($art === 'card') {
                    $werte += ['reference' => 'POS-' . strtoupper($kennung), 'reader_id' => $this->terminalKennung(), 'payment_status' => 'starting'];
                } else {
                    $leser = $this->config->get('sumup', 'mode') === 'mock' ? 'mock-reader' : 'cash';
                    $werte += ['reference' => 'BAR-' . strtoupper($kennung), 'reader_id' => $leser, 'payment_status' => 'successful', 'paid_at' => $this->jetzt(), 'transaction_id' => $this->cashNumber('cash')];
                }
                $this->zahlungSpeichern($werte);
                $this->vertraege->umhaengen((string)$alt['id'], $kennung);
                if ($art !== 'card') $this->numberIssued($kennung, true);
                if ($werte['labor'] !== '' && $ueberweisung) $this->markAutoPrint($kennung, []);
                return $this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]);
            });
            if ($neu['labor'] !== '' && $art === 'transfer') { $this->autoPrint($neu['id']); $neu = $this->db->one('SELECT * FROM payments WHERE id=?', [$neu['id']]); }
            return $art === 'card' ? $this->begin($neu) : $this->publicPayment($neu);
        };
        $ergebnis = $this->db->locked('reader', fn() => $this->db->locked('payment-' . $id, $ablauf));
        if ($labor !== null) $this->labor->melden($labor['kennung']);
        return $ergebnis;
    }
    /** Geldeingang einer Überweisung bestätigen; danach gilt sie wie eine erfolgreiche Zahlung (Nummer, Dokumentation). */
    public function confirmTransfer(array $visit, string $id): array {
        return $this->db->locked('payment-' . $id, function () use ($visit, $id): array {
            $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
            $this->editable($aktuell);
            $zahlung = $this->payment($visit, $id);
            $offen = ($zahlung['payment_method'] ?? '') === 'transfer' && $zahlung['payment_status'] === 'transfer_open';
            if (!$offen) throw new Problem('Dieser Vorgang ist keine offene Überweisung.', 409);
            $this->modusPruefen($zahlung);
            $this->db->transaction(fn() => $this->eingangBuchen($id, $this->jetzt()));
            $neu = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]);
            return $this->publicPayment($neu);
        });
    }
    /** Offene Überweisung als bezahlt buchen; Rechnungsnummer und -datum stehen seit dem Ausstellen fest (nur frühere Stände bekommen sie erst jetzt). Nur in der Transaktion aufrufen. */
    private function eingangBuchen(string $id, int $zeit): void {
        $andere = $this->db->one('SELECT 1 FROM payments WHERE visit_id=(SELECT visit_id FROM payments WHERE id=?) AND id<>? AND storno_at IS NULL AND payment_status IN (' . self::AKTIV_SQL . ')', [$id, $id]);
        if ($andere !== null) throw new Problem('Zu diesem Vorgang läuft gerade eine andere Zahlung, oder er wurde anders bezahlt. Bitte neu laden und prüfen.', 409);
        $n = $this->db->query("UPDATE payments SET payment_status = 'successful', paid_at = ?, transaction_id = ?, error_message = '' WHERE payment_status = 'transfer_open' AND storno_at IS NULL AND id = ?",
            [$zeit, $this->cashNumber('transfer'), $id])->rowCount();
        if ($n !== 1) throw new Problem('Dieser Vorgang ist keine offene Überweisung mehr. Bitte die Liste neu laden.', 409);
        $this->numberIssued($id);
    }
    /**
     * „Geld ist da“ (Vorgänge und Startseite): Geldeingang einer offenen Überweisung ohne eigenen Besuch bestätigen, auch Tage später. $datum = Tag des
     * Eingangs (JJJJ-MM-TT, '' = heute), nicht vor der Rechnung und nicht in der Zukunft. Danach läuft alles wie am selben Tag: Nummern, Buchhaltung,
     * Akteneintrag über den Weg, der noch geht (sonst Abschluss mit Hinweis), Ablage und Druck. $wer (Anmeldename) kommt ins Protokoll.
     */
    public function geldeingang(string $id, string $datum, string $wer): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Zahlung.', 422);
        $heute = $this->jetztDatum()->setTime(0, 0);
        $tag = $datum === '' ? $heute : \DateTimeImmutable::createFromFormat('!Y-m-d', $datum, $this->zone());
        if (!$tag || ($datum !== '' && $tag->format('Y-m-d') !== $datum)) throw new Problem('Bitte das Datum des Geldeingangs prüfen.', 422);
        if ($tag > $heute) throw new Problem('Der Geldeingang kann nicht in der Zukunft liegen.', 422);
        // Buchen und Akteneintrag unter einer Sperre: Ein zweiter Klick dazwischen ließe die Zahlung sonst ohne Eintrag zurück, und niemand käme mehr an den Besuch.
        return $this->db->locked('payment-' . $id, function () use ($id, $tag, $heute, $wer): array {
            $z = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]) ?? throw new Problem('Zahlung nicht gefunden.', 404);
            if ($z['storno_at'] !== null) throw new Problem('Diese Rechnung ist storniert.', 409);
            if ($z['payment_method'] === 'transfer' && $z['payment_status'] === 'successful') {
                throw new Problem('Der Geldeingang ist schon vermerkt (' . (new \DateTimeImmutable('@' . (int)$z['paid_at']))->setTimezone($this->zone())->format('d.m.Y') . ').', 409);
            }
            if ($z['payment_method'] !== 'transfer' || $z['payment_status'] !== 'transfer_open') throw new Problem('Dieser Vorgang ist keine offene Überweisung (mehr).', 409);
            $this->modusPruefen($z);
            $vom = $this->rechnungstag($z);
            if ($tag->format('Y-m-d') < $vom) throw new Problem('Der Geldeingang kann nicht vor der Rechnung liegen (' . implode('.', array_reverse(explode('-', $vom))) . ').', 422);
            // T2med-Rechnung (offene Überweisung aus früheren Ständen): kann in einem anderen Vorgang schon bezahlt sein.
            $anders = $z['t2med_invoice'] !== null && $this->db->one('SELECT 1 FROM payments WHERE t2med_invoice=? AND storno_at IS NULL AND payment_status IN (' . self::AKTIV_SQL . ')', [$z['t2med_invoice']]) !== null;
            if ($anders || $this->aktiveZahlung($z['visit_id']) !== null) throw new Problem('Diese Rechnung wurde inzwischen anders bezahlt. Bitte die offene Überweisung stornieren.', 409);
            // Früherer Tag: Mitternacht = nur der Tag ist bekannt (nurTag), Belege und Akte nennen dann keine Uhrzeit.
            $zeit = $tag == $heute ? $this->jetzt() : $tag->getTimestamp();
            $this->db->transaction(function () use ($id, $zeit): void {
                $this->eingangBuchen($id, $zeit);
                $this->buchhaltung()->einreihen($id);
            });
            (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('ueberweisung_eingang', $wer . ' ' . $id . ' ' . $tag->format('Y-m-d'));
            // Ab hier ist das Geld verbucht: Was danach nicht klappt, wird nur noch gemeldet.
            $hinweise = [];
            try {
                $besuch = $this->db->one('SELECT v.* FROM visits v JOIN payments p ON p.visit_id = v.id WHERE p.id = ?', [$id]);
                $this->document($besuch, $id, false, true);
            } catch (Problem $e) {
                $hinweise[] = 'Akteneintrag: ' . $e->getMessage();
            } catch (\Throwable $e) {
                error_log('praxisherz-kasse: Geldeingang ' . $id . ': ' . get_class($e) . ': ' . $e->getMessage());
                $stand = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]);
                $hinweis = 'Bitte in der Akte nachsehen, ob die Zahlung eingetragen ist.';
                if ($stand['doc_status'] === 'writing') $this->manuellMitHinweis($stand, $hinweis); else $hinweise[] = $hinweis;
            }
            $neu = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]);
            $text = 'Geldeingang vom ' . $tag->format('d.m.Y') . ' vermerkt, Rechnung ' . self::displayNumber($neu) . '.';
            if ($neu['error_message'] !== '') $hinweise[] = $neu['error_message'];
            elseif ($neu['doc_status'] === 'written') $text .= $neu['fhir_resource_id'] === 'manuell' ? ' In T2med wird nichts eingetragen.' : ' ' . ($neu['akte_weg'] ?: 'In die Akte eingetragen.');
            $druck = $this->printState($neu);
            if (($druck['status'] ?? '') === 'done') $text .= ' Rechnung gedruckt (' . $druck['label'] . ').';
            if (($druck['status'] ?? '') === 'failed') $hinweise[] = 'Rechnung nicht gedruckt: ' . $druck['error'];
            $ablage = $this->exportState($neu);
            if (($ablage['status'] ?? '') === 'failed') $hinweise[] = 'Rechnung nicht abgelegt: ' . $ablage['error'];
            if (($nachtrag = $this->buchhaltung()->nachtragText($tag->format('Y-m'), time())) !== '') $text .= ' ' . $nachtrag;
            return ['payment' => $this->publicPayment($neu), 'datum' => $tag->format('Y-m-d'), 'message' => trim($text . ' ' . implode(' ', $hinweise)), 'hinweis' => $hinweise !== []];
        });
    }
    /** Überweisung mit nachgetragenem Eingangstag: Nur der Tag ist bekannt, gespeichert als Mitternacht (geldeingang). */
    public static function nurTag(array $zahlung, \DateTimeZone $zone): bool {
        return ($zahlung['payment_method'] ?? '') === 'transfer' && !empty($zahlung['paid_at']) && (new \DateTimeImmutable('@' . (int)$zahlung['paid_at']))->setTimezone($zone)->format('H:i:s') === '00:00:00';
    }
    /** Bezahlt am, für Belege: mit Uhrzeit, außer wenn nur der Tag bekannt ist. */
    private static function bezahltText(array $zahlung, \DateTimeImmutable $bezahlt): string { return $bezahlt->format(self::nurTag($zahlung, $bezahlt->getTimezone()) ? 'd.m.Y' : 'd.m.Y H:i'); }
    /** Datum der eigenen Rechnung: Tag der Ausstellung (issued_at, ändert sich nie). Rechnungen früherer Stände: Tag der Zahlung bzw. bei nachgetragenem Geldeingang der Nummernvergabe. */
    private function ausgestellt(array $zahlung, \DateTimeImmutable $bezahlt): string {
        if (($zahlung['issued_at'] ?? null) !== null) return (new \DateTimeImmutable('@' . (int)$zahlung['issued_at']))->setTimezone($bezahlt->getTimezone())->format('Y-m-d');
        $vergeben = self::nurTag($zahlung, $bezahlt->getTimezone()) ? $this->db->one('SELECT created_at FROM doc_numbers WHERE number=?', [(string)($zahlung['doc_number'] ?? '')]) : null;
        return ($vergeben ? (new \DateTimeImmutable('@' . (int)$vergeben['created_at']))->setTimezone($bezahlt->getTimezone()) : $bezahlt)->format('Y-m-d');
    }
    /** Schickt eine als „starting“ gespeicherte Kartenzahlung an das Terminal. Der Aufrufer hält die Terminalsperre. */
    private function begin(array $payment): array {
        try {
            $antwort = $this->sumup->start($payment);
            // Ein anderes Fenster kann inzwischen schon ein Endergebnis gespeichert haben; das bleibt dann stehen.
            $this->db->query(
                "UPDATE payments SET checkout_id = ?, client_transaction_id = ?, error_message = '', payment_status = CASE WHEN payment_status IN ('successful', 'failed', 'cancelled') THEN payment_status ELSE 'pending' END WHERE id = ?",
                [$antwort['checkout_id'], $antwort['client_transaction_id'], $payment['id']]
            );
        } catch (TransportError $fehler) {
            $stand = $fehler->ambiguous ? 'unknown' : 'failed';
            $this->db->query("UPDATE payments SET payment_status = ?, error_message = ? WHERE id = ? AND payment_status NOT IN ('successful', 'failed', 'cancelled')", [$stand, $fehler->getMessage(), $payment['id']]);
        }
        return $this->publicPayment($this->db->one('SELECT * FROM payments WHERE id=?', [$payment['id']]));
    }

    /** Vom Druckserver: T2med-Rechnung (PDF) als offene Rechnung ablegen. */
    public function inboxReceive(string $pdf): array {
        if (!$this->config->get('invoice_inbox', 'enabled', false)) throw new Problem('Rechnungseingang ist deaktiviert.', 404);
        // Texterkennung merken, falls die Rechnung nicht erkannt wird: Vorlage anlegen und „Testen“ brauchen sie dann nicht erneut.
        $log = new InboxLog($this->config->get('app', 'state_dir'));
        if (is_dir($log->ordner()) || @mkdir($log->ordner(), 0700, true)) T2medInvoice::$ocrCacheOrdner = $log->ordner();
        try {
            $invoice = $this->rechnungLesen($pdf);
        } catch (Problem $e) {
            // Grund und maskierte Beschriftungszeilen merken (ohne Namen, Daten, PDF), damit neue Vorlagen einstellbar sind.
            (new InboxLog($this->config->get('app', 'state_dir')))->add($e->getMessage(), T2medInvoice::$lastSource, T2medInvoice::overview(T2medInvoice::$lastText), $pdf);
            T2medInvoice::$lastText = '';
            throw $e;
        }
        T2medInvoice::$lastText = '';
        @unlink($log->ordner() . '/cache-' . hash('sha256', $pdf) . '-ocr.txt');   // erkannt: nichts aufheben
        try {
            return $this->storeInvoice($invoice, $pdf);
        } catch (Problem $e) {
            (new InboxLog($this->config->get('app', 'state_dir')))->add($e->getMessage(), 'Rechnung ' . $invoice['number'], []);
            throw $e;
        }
    }

    /**
     * Klingel für offene Kassenfenster: Nach jeder neuen Rechnung im Eingang steht hier ein neuer Wert. Die Seiten fragen ihn
     * alle 2 s ab (GET /kasse/eingang-stand, ohne Datenbank) und laden die Rechnungen nur bei einer Änderung neu.
     */
    public static function eingangMelden(string $stateDir): void {
        $datei = rtrim($stateDir, '/') . '/eingang.stand';
        $tmp = $datei . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, sprintf('%.6f-%s', microtime(true), bin2hex(random_bytes(4)))) !== false && @rename($tmp, $datei)) return;
        @unlink($tmp);
    }
    public static function eingangStand(string $stateDir): string {
        $wert = @file_get_contents(rtrim($stateDir, '/') . '/eingang.stand', false, null, 0, 64);
        return is_string($wert) && preg_match('/^[0-9.]{1,24}-[0-9a-f]{8}$/D', $wert) ? $wert : '';
    }

    /** T2med-Rechnung lesen: eigene Rechnungsvorlagen (Merkmal passt) zuerst, dann die eingebaute; zählt die Treffer der Vorlage. */
    public function rechnungLesen(string $pdf): array {
        $vorlagen = new Rechnungsvorlagen($this->db);
        $invoice = T2medInvoice::fromPdf($pdf, $this->config->get('app', 'max_amount_cents'), $this->inboxLabels(), $vorlagen->fuerErkennung());
        $vorlagen->treffer(T2medInvoice::$lastVorlage);
        return $invoice;
    }

    /** Eigene Textschnipsel für die Rechnungserkennung. */
    public function inboxLabels(): array {
        $labels = [];
        foreach (T2medInvoice::LABEL_KEYS as $key) $labels[$key] = (array)$this->config->get('invoice_inbox', $key, []);
        return $labels;
    }

    /** Gelesene Rechnung speichern (getrennt vom PDF-Lesen, damit testbar). */
    public function storeInvoice(array $invoice, ?string $pdf = null, bool $viaLetter = false): array {
        if (!$viaLetter && !$this->config->get('invoice_inbox', 'enabled', false)) throw new Problem('Rechnungseingang ist deaktiviert.', 404);
        // Die Original-PDF bleibt höchstens so lange wie der Eingang (invoice_inbox.max_age_days, Vorgabe 14 Tage) – zum Nachdruck aus den Vorgängen
        // (Wunsch des Nutzers 11.12.2026), für Ablage, Praxisdrucker, Post und E-Mail. Danach löscht purgeInbox() sie.
        $keep = $pdf;
        $id = self::id();
        $result = RechnungPdf::speichern($this->db, $id, $keep, fn(?string $wert): array => $this->db->transaction(function () use ($invoice, $id, $wert, $viaLetter): array {
            $this->purgeInbox();
            $number = $invoice['number'];
            // Eine bereits bezahlte oder gerade laufende Rechnung nie erneut anbieten.
            $paid = $this->db->one("SELECT payment_status FROM payments WHERE t2med_invoice=? AND payment_status IN ('starting','pending','unknown','cancel_requested','successful') AND storno_at IS NULL LIMIT 1", [$number]);
            if ($paid) throw new Problem($paid['payment_status'] === 'successful' ? 'Rechnung ' . $number . ' ist bereits per Karte bezahlt.' : 'Rechnung ' . $number . ' wird gerade am Terminal kassiert.', 409);
            // Erneuter Druck derselben Rechnungsnummer ersetzt die ältere Fassung. „Doch offen“ (T2medBezahlt) gilt weiter.
            $nein = $this->db->one('SELECT 1 FROM invoice_inbox WHERE invoice_number=? AND t2med_bezahlt_nein=1 LIMIT 1', [$number]) !== null;
            // Wartet zu dieser Rechnung ein Brief auf die Bestätigung, wartet nach einem Druck auf „vKasse“ die neue Fassung weiter.
            $brief = $this->db->one('SELECT 1 AS x FROM invoice_inbox WHERE invoice_number=? AND brief_wartet IS NOT NULL AND superseded_at IS NULL', [$number]) !== null;
            $this->db->query("UPDATE invoice_inbox SET superseded_at=?, brief_wartet=NULL, brief_info='' WHERE invoice_number=? AND superseded_at IS NULL", [time(), $number]);
            $stmt = $this->db->pdo->prepare('INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,pdf) VALUES(?,?,?,?,?,?,?,?)');
            foreach ([$id, $number, $invoice['invoice_date'], $invoice['amount_cents'], $invoice['patient_name'], $invoice['patient_birthdate'], time(), $wert] as $i => $value) $stmt->bindValue($i + 1, $value);
            $stmt->execute();
            if ($nein) $this->db->query('UPDATE invoice_inbox SET t2med_bezahlt_nein=1 WHERE id=?', [$id]);
            // Gleich hier und nicht erst nach dem Lesen der Anschrift: Bricht etwas ab, geht der Brief nicht still verloren.
            if ($viaLetter ? $this->briefe->bestaetigen() : $brief) $this->briefe->merken($id);
            // Antwort an den Druckserver ohne Patientendaten.
            return ['ok' => true, 'id' => $id, 'number' => $number, 'amount_cents' => $invoice['amount_cents'], 'brief' => $brief,
                'message' => 'Rechnung ' . $number . ' über ' . Money::format($invoice['amount_cents']) . ' liegt zum Kassieren bereit.'];
        }));
        RechnungPdf::aufraeumen($this->db);      // Dateien der eben gelöschten alten Rechnungen
        if ($result['brief'] && !$viaLetter && $keep !== null) $this->briefe->lesbar($result['id'], $keep);
        unset($result['brief']);
        self::eingangMelden((string)$this->config->get('app', 'state_dir'));   // offene Kassenfenster holen die Rechnung sofort
        if ($keep !== null && $this->export->enabled() && $this->export->when() === 'received') {
            $status = $this->exportRow($result['id']);
            $result['export'] = $status['status'];
            $result['message'] .= $status['status'] === 'done' ? ' PDF im Netzwerkordner abgelegt.' : ' PDF NICHT im Netzwerkordner abgelegt: ' . $status['error'];
        }
        if (!$viaLetter) unset($result['id']);
        return $result;
    }

    /**
     * Virtueller Drucker „vBriefversand“: Die Rechnung wird wie im Rechnungseingang gelesen (gleiche Rechnungen aus T2med), erscheint unter Vorgänge
     * und wartet dort auf „Verschicken“ (Briefe); mit ausgeschalteter Bestätigung geht sie sofort an Letterxpress. Letterxpress nimmt nur PDFs mit lesbarem Text an: fehlt er, ergänzt die Texterkennung ihn vorher.
     */
    public function letterPrint(string $pdf): array {
        if (!$this->letter->enabled()) throw new Problem('Der Versand per Post ist nicht eingeschaltet (Einstellungen → Letterxpress).', 409);
        [$pdf, $ocr] = PdfText::ensure($pdf);
        try {
            $invoice = $this->rechnungLesen($pdf);
        } catch (Problem $e) {
            (new InboxLog($this->config->get('app', 'state_dir')))->add($e->getMessage(), 'Drucker vBriefversand', T2medInvoice::overview(T2medInvoice::$lastText));
            T2medInvoice::$lastText = '';
            throw $e;
        }
        T2medInvoice::$lastText = '';
        // Ein zweiter Druck derselben Rechnung darf keinen zweiten Brief auslösen (die ältere Fassung wird beim Speichern ersetzt, der Versandstatus gehört zur Nummer).
        if ($this->db->one("SELECT 1 AS x FROM invoice_inbox WHERE invoice_number=? AND lxp_status<>'' AND lxp_mode='live' LIMIT 1", [$invoice['number']])) {
            throw new Problem('Rechnung ' . $invoice['number'] . ' wurde bereits per Post gesendet und wird nicht noch einmal verschickt.', 409);
        }
        $stored = $this->storeInvoice($invoice, $pdf, true);
        if ($this->briefe->bestaetigen()) {
            $this->briefe->lesbar($stored['id'], $pdf);
            return ['ok' => true, 'number' => $invoice['number'], 'ocr' => $ocr, 'filed' => null, 'wartet' => true,
                'message' => 'Rechnung ' . $invoice['number'] . ' wartet in der Kasse unter „Briefe“ auf die Bestätigung. Verschickt wird sie erst danach.' . ($ocr ? ' (Text per Texterkennung ergänzt)' : '')];
        }
        try {
            $sent = $this->letter->send($stored['id']);
        } catch (Problem $e) {
            $this->db->query('UPDATE invoice_inbox SET lxp_error=? WHERE id=? AND lxp_status=\'\'', [mb_substr($e->getMessage(), 0, 300), $stored['id']]);
            throw new Problem('Rechnung ' . $invoice['number'] . ' liegt im Rechnungseingang, der Postversand schlug aber fehl: ' . $e->getMessage(), $e->getCode() ?: 502);
        }
        $message = $sent['message'] . ($ocr ? ' (Text per Texterkennung ergänzt)' : '');
        // Für die Steuerberatung: Kopie in der Ablage (Dateiname mit _Post); ein Fehler dort stoppt den Versand nicht, er steht im Protokoll.
        $filed = null;
        if ($this->export->letterInvoices()) {
            $status = $this->exportRow($stored['id'], 'Post');
            $filed = $status['status'] === 'done';
            $message .= $filed ? ' PDF in der Ablage gespeichert.' : ' PDF NICHT in der Ablage gespeichert: ' . $status['error'];
        }
        return ['ok' => true, 'number' => $invoice['number'], 'ocr' => $ocr, 'filed' => $filed, 'message' => $message];
    }

    /** Original-PDF einer Rechnung ablegen; idempotent, Fehler werden gespeichert statt geworfen. */
    private function exportRow(string $inboxId, string|bool|null $name = null): array {
        return $this->db->locked('invoice-export-' . $inboxId, function () use ($inboxId, $name): array {
            $row = $this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$inboxId]);
            if (!$row) return ['status' => 'failed', 'error' => 'Rechnung nicht mehr vorhanden.', 'path' => ''];
            if ($row['export_status'] === 'done') return ['status' => 'done', 'error' => '', 'path' => $row['export_path']];
            $pdf = RechnungPdf::lesen($this->db, $inboxId);
            if ($pdf === null) return ['status' => 'failed', 'error' => 'Original-PDF liegt nicht mehr vor. Bitte die Rechnung in T2med erneut drucken.', 'path' => ''];
            try {
                // Bei „nach Zahlung“ trägt der Dateiname die Zahlungsart (Karte oder Bar).
                $method = $this->db->one("SELECT payment_method FROM payments WHERE inbox_id=? AND payment_status='successful' ORDER BY paid_at DESC LIMIT 1", [$inboxId])['payment_method'] ?? 'card';
                $path = $this->export->export($row, $pdf, $name ?? ($this->export->when() === 'paid' ? ($method === 'cash' ? 'Bar' : true) : false));
                // Nach erfolgreicher Ablage keine Kopie der PDF auf dem Anwendungsserver behalten.
                $this->db->query("UPDATE invoice_inbox SET export_status='done',export_error='',export_path=? WHERE id=?", [$path, $inboxId]);
                $this->releaseInboxPdf($inboxId);
                return ['status' => 'done', 'error' => '', 'path' => $path];
            } catch (Problem $e) {
                error_log('praxisherz-kasse: Rechnungsablage: ' . $e->getMessage());
                $this->db->query("UPDATE invoice_inbox SET export_status='failed',export_error=? WHERE id=?", [$e->getMessage(), $inboxId]);
                return ['status' => 'failed', 'error' => $e->getMessage(), 'path' => ''];
            }
        });
    }
    /** Legt nach erfolgreicher Zahlung die zugehörige Rechnung (PDF) im Netzwerkordner ab. */
    public function invoiceExport(array $visit, string $id): array {
        if (!$this->export->enabled()) throw new Problem('Ablage im Netzwerkordner ist deaktiviert.', 409);
        $zahlung = $this->payment($visit, $id);
        if ($zahlung['payment_status'] !== 'successful') throw new Problem('Ablage erst nach erfolgreicher Zahlung.', 409);
        $vorgesehen = $this->exportPayment($zahlung, true);
        if (!$vorgesehen) throw new Problem('Für diese Zahlung ist keine Ablage vorgesehen.', 409);
        $neu = $this->payment($visit, $id);
        return $this->publicPayment($neu);
    }
    /** Legt die zur Zahlung gehörende Rechnung ab; false, wenn für diese Zahlung keine Ablage vorgesehen ist. */
    private function exportPayment(array $payment, bool $manual = false): bool {
        if (!$this->export->enabled() || $payment['payment_status'] !== 'successful') return false;
        if (!empty($payment['inbox_id'])) {
            // Im Modus received wird beim Eingang abgelegt. Hat das nicht geklappt (NAS nicht erreichbar, Auftrag nicht abgegeben),
            // holt die Zahlung es nach; bereits Abgelegtes legt exportRow nie ein zweites Mal ab.
            $this->exportRow($payment['inbox_id']); return true;
        }
        if (empty($payment['invoice_json']) || !$this->export->appInvoices()) return false;
        $this->exportAppInvoice($payment['id']); return true;
    }
    /** Rechnung bzw. Leistungsbeleg aus der Kasse selbst ablegen. Mehrfacher Aufruf schadet nicht; Fehler landen in der Zahlung. */
    private function exportAppInvoice(string $paymentId): void {
        $this->db->locked('payment-export-' . $paymentId, function () use ($paymentId): void {
            $zeile = $this->db->one('SELECT * FROM payments WHERE id=?', [$paymentId]);
            if ($zeile === null || $zeile['payment_status'] !== 'successful' || $zeile['export_status'] === 'done') return;
            try {
                $daten = json_decode($zeile['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
                $bezahlt = (new \DateTimeImmutable('@' . $zeile['paid_at']))->setTimezone(new \DateTimeZone($daten['timezone']));
                // Gleiche Fassung wie beim Herunterladen, Mailen und Drucken.
                $dokument = ReceiptPdf::convert($this->receiptSource($zeile));
                $kopf = ['invoice_number' => (string)$zeile['transaction_id'], 'invoice_date' => $this->ausgestellt($zeile, $bezahlt), 'amount_cents' => $zeile['amount_cents']];
                $zusatz = ($zeile['payment_method'] ?? 'card') === 'cash' ? 'Bar' : true;
                $ziel = $this->export->export($kopf, $dokument, $zusatz);
                $this->db->query("UPDATE payments SET export_status = 'done', export_error = '', export_path = ? WHERE id = ?", [$ziel, $paymentId]);
            } catch (Problem $fehler) {
                error_log('praxisherz-kasse: Rechnungsablage: ' . $fehler->getMessage());
                $this->db->query("UPDATE payments SET export_status = 'failed', export_error = ? WHERE id = ?", [$fehler->getMessage(), $paymentId]);
            }
        });
    }
    /** Für die Kommandozeile: alle noch nicht abgelegten bezahlten Rechnungen nachholen. */
    public function exportPending(): array {
        if (!$this->export->enabled()) throw new Problem('Ablage im Netzwerkordner ist deaktiviert.', 409);
        $rows = $this->db->query("SELECT p.* FROM payments p LEFT JOIN invoice_inbox i ON i.id=p.inbox_id WHERE p.payment_status='successful'
            AND ((p.inbox_id IS NOT NULL AND i.export_status<>'done' AND i.pdf IS NOT NULL) OR (p.inbox_id IS NULL AND p.invoice_json IS NOT NULL AND p.export_status<>'done'))
            ORDER BY p.paid_at")->fetchAll();
        $result = ['done' => 0, 'failed' => 0, 'errors' => []];
        foreach ($rows as $payment) {
            if (!$this->exportPayment($payment, true)) continue;
            $state = $this->exportState($this->db->one('SELECT * FROM payments WHERE id=?', [$payment['id']]));
            if (($state['status'] ?? '') === 'done') $result['done']++;
            else { $result['failed']++; $result['errors'][] = ($payment['t2med_invoice'] ?: $payment['transaction_id']) . ': ' . ($state['error'] ?? ''); }
        }
        return $result;
    }
    /** Räumt alte Rechnungen auf; Briefe, die noch auf ihre Bestätigung warten, bleiben samt PDF, bis jemand entscheidet. */
    private function purgeInbox(): void {
        $limit = time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400;
        // Nur nie kassierte Einträge löschen; Zahlungen behalten ihre Zuordnung.
        // Per Post (Letterxpress) versandte Rechnungen bleiben für die Vorgänge und die Buchhaltung stehen.
        $this->db->query("DELETE FROM invoice_inbox WHERE (received_at < ? OR superseded_at < ?) AND lxp_status='' AND brief_wartet IS NULL AND id NOT IN (SELECT inbox_id FROM payments WHERE inbox_id IS NOT NULL)", [$limit, $limit]);
        $this->db->query("UPDATE invoice_inbox SET pdf=NULL WHERE pdf IS NOT NULL AND received_at < ? AND lxp_status<>''", [$limit]);
        // Bezahlte, aber nie abgeschlossene Vorgänge: Original-PDF nach Ablauf der Frist ebenfalls löschen.
        // Ausnahme: Die Buchhaltung braucht die PDF noch (DATEV bzw. Lexware Office mit PDF, höchstens 100 Tage).
        $buch = $this->buchhaltung();
        foreach ($this->db->query("SELECT id FROM invoice_inbox WHERE pdf IS NOT NULL AND received_at < ? AND id IN (SELECT inbox_id FROM payments WHERE inbox_id IS NOT NULL AND payment_status='successful')", [$limit])->fetchAll() as $r) {
            if (!$buch->pdfGebraucht($r['id'], time()) && !$this->briefe->wartet($r['id'])) $this->db->query('UPDATE invoice_inbox SET pdf=NULL WHERE id=?', [$r['id']]);
        }
    }
    /** Offene Rechnungen genau dieses Patienten (Name und Geburtsdatum aus dem T2med-Kontext); $seit > 0: Eine Zahlung, die erst danach begann, zählt noch nicht. */
    private function openInvoices(array $visit, int $seit = 0): array {
        if (!$this->config->get('invoice_inbox', 'enabled', false) || $visit['patient_birthdate'] === '') return [];
        $this->versand->uebernehmen();   // Versandwahl aus Fragebogen/Signatur, auch wenn der Rechnungseingang nicht geöffnet wurde
        $limit = time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400;
        $rows = $this->db->query("SELECT i.id,i.invoice_number,i.invoice_date,i.amount_cents,i.patient_name,i.patient_birthdate,i.lxp_status,i.lxp_sent_at,i.lxp_mode,i.lxp_job_id,i.lxp_error,i.lxp_duplikat,i.mail_status,i.mail_sent_at,i.mail_weg,i.printed_at,(i.pdf IS NOT NULL) AS has_pdf FROM invoice_inbox i WHERE i.superseded_at IS NULL AND i.received_at >= ? AND i.patient_birthdate=? AND (i.t2med_bezahlt IS NULL OR 'inbox-' || i.id = ?)
            AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice=i.invoice_number AND p.payment_status IN ('starting','pending','unknown','cancel_requested','successful') AND p.storno_at IS NULL AND p.created_at < CAST(? AS INTEGER))
            ORDER BY i.received_at DESC", [$limit, $visit['patient_birthdate'], (string)($visit['context_id'] ?? ''), Versand::zahlungVor($seit)])->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            if (!T2medInvoice::matches($row, $visit['patient_name'], $visit['patient_birthdate'])) continue;
            $result[] = ['id' => $row['id'], 'number' => $row['invoice_number'], 'invoice_date' => $row['invoice_date'], 'amount_cents' => $row['amount_cents'], 'printed_at' => $row['printed_at'] !== null ? (int)$row['printed_at'] : null, 'letter' => Letterxpress::state($row) + ['postable' => (bool)$row['has_pdf']],
                'mail' => RechnungMail::state($row), 'versand' => $this->versand->wahl($row)];
        }
        return $result;
    }
    /** Zahlung für eine T2med-Rechnung aus dem Eingang starten: Karte über das Terminal oder bar. */
    public function startInvoice(array $visit, array $input): array {
        if (!$this->config->get('invoice_inbox', 'enabled', false)) throw new Problem('Rechnungseingang ist deaktiviert.', 409);
        $schluessel = self::vorgangsschluessel($input);
        $rechnungId = self::rechnungsKennung($input);
        $art = self::string($input, 'method', 8, false);
        if ($art === '') $art = 'card';
        // Überweisung nicht: der QR-Code steht schon auf der T2med-Rechnung.
        if ($art !== 'card' && $art !== 'cash') throw new Problem('Ungültige Zahlungsart.');
        $merkmal = ['t2med_invoice', $rechnungId];
        if ($art !== 'card') $merkmal[] = $art;
        $pruefsumme = hash('sha256', json_encode($merkmal, JSON_THROW_ON_ERROR));

        return $this->db->locked('reader', function () use ($visit, $schluessel, $pruefsumme, $rechnungId, $input, $art): array {
            $frueher = $this->db->one('SELECT * FROM payments WHERE request_id=?', [$schluessel]);
            if ($frueher !== null) {
                if ($frueher['visit_id'] !== $visit['id'] || $frueher['request_hash'] !== $pruefsumme) throw new Problem('Der Vorgangsschlüssel gehört zu einer anderen Zahlung.', 409);
                return $this->publicPayment($frueher);
            }
            $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
            $this->editable($aktuell);
            $laufend = $this->aktiveZahlung($visit['id']);
            if ($laufend !== null) return $this->publicPayment($laufend);
            if ($art === 'card' && $this->readerPayment($visit) !== null) {
                throw new Problem('Das Terminal ist belegt. Sie können den anderen Vorgang unten prüfen oder abbrechen.', 409);
            }
            $neu = $this->db->transaction(function () use ($aktuell, $schluessel, $pruefsumme, $rechnungId, $input, $art): array {
                // In der Transaktion noch einmal: offen, aktuell, passt zum Patienten.
                $this->rechnungOffenPruefen($aktuell, $rechnungId);
                $r = $this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$rechnungId]);
                $vom = \DateTimeImmutable::createFromFormat('!Y-m-d', $r['invoice_date'])->format('d.m.Y');
                $posten = [['id' => null, 'label' => 'T2med-Rechnung ' . $r['invoice_number'] . ' vom ' . $vom, 'price_cents' => $r['amount_cents']]];
                $kennung = self::id();
                $this->platzFuerT2medRechnung($aktuell['id']);
                $werte = [
                    'id' => $kennung, 'visit_id' => $aktuell['id'], 'request_id' => $schluessel, 'request_hash' => $pruefsumme,
                    'amount_cents' => $r['amount_cents'], 'services_json' => json_encode($posten, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => time(), 'invoice_json' => null, 'inbox_id' => $r['id'], 't2med_invoice' => $r['invoice_number'],
                ];
                if ($art === 'cash') {
                    // Bar: sofort erfasst. Rechnung bleibt die aus T2med, die Kasse erstellt keinen eigenen Beleg.
                    $werte['reference'] = 'BAR-' . strtoupper($kennung);
                    $werte['reader_id'] = $this->config->get('sumup', 'mode') === 'mock' ? 'mock-reader' : 'cash';
                    $werte['payment_status'] = 'successful';
                    $werte['paid_at'] = time();
                    $werte['transaction_id'] = $this->cashNumber();
                    $werte['payment_method'] = 'cash';
                } else {
                    $werte['reference'] = 'POS-' . strtoupper($kennung);
                    $werte['reader_id'] = $this->terminalKennung();
                    $werte['payment_status'] = 'starting';
                }
                $this->zahlungSpeichern($werte);
                $this->markAutoPrint($kennung, $input);
                return $this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]);
            });
            if ($art === 'card') return $this->begin($neu);
            $antwort = $this->publicPayment($neu);
            $drucken = $this->config->get('printing', 'enabled', false) && $this->config->get('printing', 'cash_receipt_auto', false);
            if ($drucken) {
                // Die Quittung kommt von selbst; scheitert der Druck, bleibt die Barzahlung trotzdem gültig.
                try {
                    $druck = $this->receiptPrint($aktuell, ['payment_id' => $neu['id'], 'request_id' => 'quittung-' . $neu['id']]);
                    $antwort['quittung'] = $druck['status'];
                    $antwort['quittung_message'] = $druck['message'];
                } catch (\Throwable $fehler) {
                    $antwort['quittung'] = 'failed';
                    $antwort['quittung_message'] = $fehler instanceof Problem ? $fehler->getMessage() : 'Quittung konnte nicht gedruckt werden.';
                }
            }
            return $antwort;
        });
    }

    /** Kennung einer Rechnung im Eingang aus der Eingabe (32 Hex-Zeichen). */
    private static function rechnungsKennung(array $input): string {
        $kennung = self::string($input, 'invoice_id', 32);
        if (preg_match('/^[a-f0-9]{32}$/D', $kennung) !== 1) throw new Problem('Ungültige Rechnung.');
        return $kennung;
    }

    /** Wirft 409, wenn die Rechnung nicht (mehr) offen ist oder nicht zu diesem Patienten gehört. */
    private function rechnungOffenPruefen(array $besuch, string $rechnungId, int $seit = 0): void {
        foreach ($this->openInvoices($besuch, $seit) as $offen) {
            if ($offen['id'] === $rechnungId) return;
        }
        throw new Problem('Diese Rechnung ist nicht mehr offen oder gehört nicht zu diesem Patienten. Bitte Seite neu laden.', 409);
    }

    /** Aktueller, noch offener Besuch und geprüfte Rechnung für Aktionen an einer T2med-Rechnung ($seit = Klick eines Versands, siehe seit()). */
    private function rechnungFuerBesuch(array $visit, array $input, int $seit = 0): string {
        $rechnungId = self::rechnungsKennung($input);
        $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
        if ($seit === 0 || (int)($aktuell['completed_at'] ?? 0) < $seit - Versand::SPIELRAUM) $this->editable($aktuell);
        $this->rechnungOffenPruefen($aktuell, $rechnungId, $seit);
        return $rechnungId;
    }
    /** Aus der Vorgänge-Liste: eine Rechnung des Rechnungseingangs einmalig per Post senden. */
    public function vorgangPost(string $inboxId, int $wartete = 0): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $inboxId)) throw new Problem('Ungültige Rechnung.', 422);
        $seit = self::seit($wartete);
        return $this->versand->geschuetzt($inboxId, $seit, fn(): array => (new Vorgaenge($this->db, $this->config))->post($inboxId, $this->letter, $this->export, fn(string $id): array => $this->exportRow($id, 'Post'), $seit));
    }
    public function briefe(): Briefe { return $this->briefe; }
    /** „Verschicken“: ein wartender Brief geht genau einmal hinaus (Sperre je Rechnung, danach wartet er nicht mehr). */
    public function briefSenden(string $id): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        return $this->versand->geschuetzt($id, 0, function () use ($id): array {
            if (!$this->briefe->wartet($id)) throw Briefe::weg();
            // Eine frühere Fassung derselben Rechnung kann schon hinausgegangen sein.
            if ($this->db->one("SELECT 1 AS x FROM invoice_inbox a JOIN invoice_inbox b ON b.invoice_number=a.invoice_number WHERE a.id=? AND b.id<>a.id AND b.lxp_status<>'' AND b.lxp_mode='live' LIMIT 1", [$id]))
                throw new Problem('Diese Rechnung wurde bereits per Post gesendet und wird nicht noch einmal verschickt. Bitte den Brief verwerfen.', 409);
            try {
                $ergebnis = $this->letter->send($id);
            } catch (Problem $e) {
                $this->db->query("UPDATE invoice_inbox SET lxp_error=? WHERE id=? AND lxp_status=''", [mb_substr($e->getMessage(), 0, 300), $id]);
                throw $e;
            }
            if (!$this->export->letterInvoices()) return $ergebnis;
            $ablage = $this->exportRow($id, 'Post');
            $ergebnis['message'] .= $ablage['status'] === 'done' ? ' PDF in der Ablage gespeichert.' : ' PDF NICHT in der Ablage gespeichert: ' . $ablage['error'];
            return $ergebnis;
        });
    }
    /** „Verwerfen“: der Brief geht nicht hinaus, die Rechnung bleibt offen. */
    public function briefVerwerfen(string $id): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        return $this->versand->geschuetzt($id, 0, fn(): array => ['message' => $this->briefe->verwerfen($id)]);
    }
    /** Offene T2med-Rechnung des Patienten nach Bestätigung an der Kasse per Post (Letterxpress) schicken. */
    public function invoiceLetter(array $visit, array $input): array {
        if (!$this->letter->enabled()) throw new Problem('Der Versand per Post ist nicht eingeschaltet (Einstellungen → Letterxpress).', 409);
        $seit = self::seit($input['wartete'] ?? 0);
        return $this->versand->geschuetzt(self::rechnungsKennung($input), $seit, fn(): array => $this->rechnungPosten($visit, $input, $seit));
    }
    private function rechnungPosten(array $visit, array $input, int $seit): array {
        $rechnungId = $this->rechnungFuerBesuch($visit, $input, $seit);
        $wahl = $this->versand->wahlZurRechnung($rechnungId);
        $duplikat = array_key_exists('duplikat', $input) ? !empty($input['duplikat']) : $wahl['duplikat'];
        if (!empty($input['merken'])) $this->versand->merken($rechnungId, ['weg' => 'post', 'duplikat' => $duplikat, 'email' => $wahl['email'], 'handy' => $wahl['handy']]);
        $ergebnis = $this->letter->send($rechnungId, $duplikat, !empty($input['nochmal']), $seit);
        if (!$this->export->letterInvoices()) return $ergebnis;
        $ablage = $this->exportRow($rechnungId, 'Post');
        $ergebnis['message'] .= $ablage['status'] === 'done' ? ' PDF in der Ablage gespeichert.' : ' PDF NICHT in der Ablage gespeichert: ' . $ablage['error'];
        return $ergebnis;
    }
    /** „Später (Überweisung)“: Rechnung als überwiesen markieren und das Original höchstens einmal am Praxisdrucker ausgeben. */
    public function invoiceLater(array $visit, array $input): array {
        $rechnungId = $this->rechnungFuerBesuch($visit, $input);
        $this->db->query('UPDATE invoice_inbox SET transfer_at = COALESCE(transfer_at, ?) WHERE id = ?', [time(), $rechnungId]);
        $wunsch = self::druckWunsch($input);
        if ($wunsch === 'nein' || ($wunsch === '' && !$this->printSettings()['t2med_spaeter']) || !$this->printSettings()['office']) return ['printed' => false, 'printed_at' => null, 'message' => ''];
        return $this->rechnungAusdrucken($rechnungId, false);
    }
    /** „Rechnung drucken“ an der Rechnung: Original sofort am Praxisdrucker; nach der Zahlung wird sie dann nicht noch einmal gedruckt. */
    public function rechnungVorab(array $visit, array $input): array {
        $rechnungId = $this->rechnungFuerBesuch($visit, $input);
        if (!$this->printSettings()['office']) throw new Problem('Der Praxisdrucker ist nicht eingeschaltet (Einstellungen → Praxisdrucker).', 409);
        return $this->rechnungAusdrucken($rechnungId, ($input['nochmal'] ?? false) === true);
    }
    /** Original der T2med-Rechnung am Praxisdrucker; ohne $nochmal höchstens einmal. */
    private function rechnungAusdrucken(string $rechnungId, bool $nochmal): array {
        $druck = $this->printSettings();
        return $this->db->locked('invoice-later-' . $rechnungId, function () use ($rechnungId, $druck, $nochmal): array {
            $r = $this->db->one('SELECT invoice_number, printed_at FROM invoice_inbox WHERE id = ?', [$rechnungId]);
            if ($r === null) throw new Problem('Diese Rechnung gibt es nicht (mehr).', 404);
            if ($r['printed_at'] !== null && !$nochmal) return ['printed' => true, 'printed_at' => (int)$r['printed_at'], 'message' => 'Diese Rechnung wurde schon gedruckt.'];
            $pdf = RechnungPdf::lesen($this->db, $rechnungId);
            if ($pdf === null) throw new Problem('Original-PDF liegt nicht mehr vor. Bitte die Rechnung in T2med erneut auf „vKasse“ drucken.', 409);
            $ziel = $druck['office_label'];
            if ($this->config->get('sumup', 'mode') === 'live') {
                $hinweis = $ziel . ', Auftrag ' . $this->office->send($pdf, 'Rechnung ' . $r['invoice_number']);
            } else {
                $hinweis = 'Test: ' . $ziel . ' (nichts gesendet)';
            }
            $zeit = time();
            $this->db->query('UPDATE invoice_inbox SET printed_at = ? WHERE id = ?', [$zeit, $rechnungId]);
            return ['printed' => true, 'printed_at' => $zeit, 'message' => 'Rechnung ' . $r['invoice_number'] . ' gedruckt: ' . $hinweis . '.'];
        });
    }
    private function payment(array $besuch, string $kennung): array {
        $zeile = $this->db->one('SELECT * FROM payments WHERE visit_id = ? AND id = ?', [$besuch['id'], $kennung]);
        return $zeile ?? throw new Problem('Zahlung nicht gefunden.', 404);
    }
    public function receipt(array $visit, string $id): string {
        $zeile = $this->payment($visit, $id);
        if (!self::hatBeleg($zeile)) throw new Problem('Ein Beleg ist erst nach bestätigter erfolgreicher Zahlung verfügbar.', 409);
        return ReceiptPdf::convert($this->receiptSource($zeile));
    }
    /** SVG-Quelle des passenden Belegs: Überweisungshinweis, Quittung, SumUp-Beleg oder Rechnung der Kasse. */
    private function receiptSource(array $zeile): string {
        $art = $zeile['payment_method'] ?? 'card';
        if ($zeile['payment_status'] !== 'successful') return $this->offeneRechnung($zeile);
        if (!$zeile['invoice_json']) {
            return $art === 'cash' || $art === 'transfer' ? $this->cashQuittung($zeile) : $this->sumup->receiptSource($zeile);
        }
        $rechnung = json_decode($zeile['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
        $nummer = (string)($zeile['doc_number'] ?? '');
        if ($nummer === '') $nummer = $zeile['transaction_id'] ?? '';
        if ($nummer === '') throw new Problem('Die SumUp-Transaktions-ID für die Rechnungsnummer fehlt. Bitte den Zahlungsstatus prüfen.', 409);
        $bezahlt = (new \DateTimeImmutable('@' . $zeile['paid_at']))->setTimezone(new \DateTimeZone($rechnung['timezone']));
        $rechnung['number'] = $nummer;
        $rechnung['issued_date'] = $this->ausgestellt($zeile, $bezahlt);
        $angaben = [
            'status' => $zeile['payment_status'],
            'paid_date' => self::bezahltText($zeile, $bezahlt),
            'reference' => $zeile['reference'],
            'transaction_id' => (string)$zeile['transaction_id'],
            'mock' => $rechnung['mock'],
            'method' => $art,
        ];
        $anhang = null;
        if ($art === 'card' && $this->config->get('practice', 'append_sumup_receipt', false)) $anhang = $this->sumup->receiptSource($zeile);
        return InvoiceReceipt::source($rechnung, $angaben, $anhang);
    }

    /** Praxisdaten für Belege; leer, solange Name und Anschrift fehlen. */
    private function praxisFuerBeleg(): array {
        if (!$this->config->practiceReady()) return [];
        $praxis = [];
        foreach (['name', 'street', 'city', 'contact'] as $feld) $praxis[$feld] = $this->config->get('practice', $feld, '');
        return $praxis;
    }
    /** Nummer für den Verwendungszweck: Rechnungsnummer; nur Überweisungen früherer Stände ohne Nummer nennen ihre Referenz. */
    private static function zweckNummer(array $p): string { return (string)($p['t2med_invoice'] ?: ($p['doc_number'] ?: $p['reference'])); }
    /** Ausgestellte, noch nicht bezahlte Rechnung mit Kontodaten und QR-Code; storniert mit Vermerk und ohne Kontodaten. */
    private function offeneRechnung(array $zeile): string {
        if (!$zeile['invoice_json'] || $zeile['doc_number'] === '') return $this->transferNote($zeile);
        $rechnung = json_decode($zeile['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
        $rechnung['number'] = $zeile['doc_number'];
        $rechnung['issued_date'] = $this->rechnungstag($zeile);
        if ($zeile['storno_at'] !== null) return InvoiceReceipt::offen($rechnung, null, '', (string)($this->db->one('SELECT number FROM stornos WHERE payment_id=?', [$zeile['id']])['number'] ?? ''));
        if (!$this->bank->ready()) throw new Problem('Für Überweisungen fehlen die Kontodaten (Einrichtung → Praxisdaten → Konto).', 409);
        $konto = $this->bank->info((int)$zeile['amount_cents'], self::zweckNummer($zeile));
        return InvoiceReceipt::offen($rechnung, $konto, $this->bank->epc((int)$zeile['amount_cents'], $konto['purpose']));
    }
    /** Bon mit Kontodaten und QR-Code für eine noch offene Überweisung ohne Rechnungsnummer (frühere Stände). */
    private function transferNote(array $payment): string {
        if (!$this->bank->ready()) throw new Problem('Für Überweisungen fehlen die Kontodaten (Einrichtung → Praxisdaten → Konto).', 409);
        $info = $this->bank->info((int)$payment['amount_cents'], self::zweckNummer($payment));
        $practice = [];
        if ($this->config->practiceReady()) foreach (['name', 'street', 'city', 'contact'] as $key) $practice[$key] = $this->config->get('practice', $key, '');
        return InvoiceReceipt::transferNote(['mock' => $this->config->get('sumup', 'mode') === 'mock', 'practice' => $practice, 'amount_cents' => (int)$payment['amount_cents'],
            'bank' => $info, 'epc' => $this->bank->epc((int)$payment['amount_cents'], $info['purpose'])]);
    }
    /** Quittung über eine bar (oder per Überweisung) bezahlte T2med-Rechnung. */
    private function cashQuittung(array $zeile): string {
        $besuch = $this->db->one('SELECT patient_name FROM visits WHERE id=?', [$zeile['visit_id']]);
        $rechnungsdatum = '';
        if (!empty($zeile['inbox_id'])) {
            $eingang = $this->db->one('SELECT invoice_date FROM invoice_inbox WHERE id=?', [$zeile['inbox_id']]);
            $roh = (string)($eingang['invoice_date'] ?? '');
            // Nur die Schreibweise umstellen (JJJJ-MM-TT → TT.MM.JJJJ), wie sie im Eingang steht.
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $roh) === 1) $rechnungsdatum = implode('.', array_reverse(explode('-', $roh)));
        }
        $bezahlt = (new \DateTimeImmutable('@' . $zeile['paid_at']))->setTimezone($this->zone());
        return InvoiceReceipt::quittung([
            'mock' => $this->config->get('sumup', 'mode') === 'mock',
            'practice' => $this->praxisFuerBeleg(),
            'number' => (string)$zeile['t2med_invoice'],
            'invoice_date' => $rechnungsdatum,
            'patient' => (string)($besuch['patient_name'] ?? ''),
            'amount_cents' => (int)$zeile['amount_cents'],
            'paid_date' => self::bezahltText($zeile, $bezahlt),
            'method' => $zeile['payment_method'] ?? 'cash',
        ]);
    }
    /** Link zum Originalbeleg von SumUp und die E-Mail-Adresse des Patienten für „Beleg teilen“. */
    public function receiptShare(array $visit, string $id): array {
        $zeile = $this->payment($visit, $id);
        $art = $zeile['payment_method'] ?? 'card';
        if (!$zeile['invoice_json'] && ($art === 'cash' || $art === 'transfer')) throw new Problem('Für die Quittung gibt es keinen SumUp-Link.', 409);
        if ($zeile['payment_status'] !== 'successful') throw new Problem('Ein Beleg ist erst nach bestätigter erfolgreicher Zahlung verfügbar.', 409);
        $link = $this->sumup->receiptLink($zeile);
        $hinweis = '';
        if ($link === '') {
            $hinweis = $this->config->get('sumup', 'mode') === 'mock'
                ? 'Im Testmodus werden Beleg und E-Mail-Versand nur simuliert.'
                : 'SumUp liefert für diese Zahlung keinen Originalbeleg-Link.';
        }
        $empfaenger = $this->receiptRecipient($visit, $id);
        $meldung = $empfaenger['message'] !== '' ? $empfaenger['message'] : $hinweis;
        return ['url' => $link, 'email' => $empfaenger['email'], 'message' => $meldung];
    }

    /** Schlüssel aus „request_id“ (16–64 Zeichen), mit eigener Fehlermeldung je Zweck. */
    private static function anfrageSchluessel(array $input, string $fehler): string {
        $wert = self::string($input, 'request_id', 64);
        if (preg_match('/^[A-Za-z0-9-]{16,64}$/D', $wert) !== 1) throw new Problem($fehler);
        return $wert;
    }
    /** Beleg auf dem Bondrucker; derselbe Druckschlüssel druckt nie zweimal. */
    public function receiptPrint(array $visit, array $input): array {
        if (!$this->config->get('printing', 'enabled', false)) throw new Problem('Direktdruck ist deaktiviert.', 409);
        $id = self::string($input, 'payment_id', 32);
        $druckId = self::anfrageSchluessel($input, 'Ungültiger Druckschlüssel.');
        $zeile = $this->payment($visit, $id);
        if ($zeile['payment_status'] !== 'successful' && $zeile['payment_status'] !== 'transfer_open') throw new Problem('Drucken erst nach erfolgreicher Zahlung möglich.', 409);
        return $this->bonDrucken($id, $druckId, fn(): string => $this->receiptSource($zeile));
    }
    /** Beleg zur Zahlung $id auf den Bondrucker geben; $quelle liefert das SVG. Aufträge dieses Servers gehen einzeln nacheinander an den Drucker. */
    private function bonDrucken(string $id, string $druckId, \Closure $quelle): array {
        if (!$this->config->get('printing', 'enabled', false)) throw new Problem('Direktdruck ist deaktiviert.', 409);
        return $this->db->locked('receipt-print', function () use ($id, $druckId, $quelle): array {
            $bisher = $this->db->one('SELECT payment_id, status FROM receipt_prints WHERE request_id = ?', [$druckId]);
            if ($bisher !== null) {
                if ($bisher['payment_id'] !== $id) throw new Problem('Druckschlüssel gehört zu einer anderen Zahlung.', 409);
                return $this->printResult($bisher['status']);
            }
            $bytes = $this->printer->prepare($quelle());
            $this->db->query("INSERT INTO receipt_prints(request_id, payment_id, status, created_at) VALUES(?, ?, 'submitting', ?)", [$druckId, $id, time()]);
            $ende = 'simulated';
            if ($this->config->get('sumup', 'mode') === 'live') {
                try {
                    $this->printer->send($bytes);
                } catch (Problem $fehler) {
                    $this->db->query("UPDATE receipt_prints SET status = 'unknown' WHERE request_id = ?", [$druckId]);
                    return ['status' => 'unknown', 'message' => $fehler->getMessage()];
                }
                $ende = 'submitted';
            }
            $this->db->query('UPDATE receipt_prints SET status = ? WHERE request_id = ?', [$ende, $druckId]);
            return $this->printResult($ende);
        });
    }
    private function printResult(string $status): array {
        $text = 'Druckübergabe nicht bestätigt. Drucker und Warteschlange prüfen, bevor erneut gedruckt wird.';
        if ($status === 'submitted') $text = 'Druckauftrag an die Druckerfreigabe übergeben.';
        if ($status === 'simulated') $text = 'Testdruck erfolgreich simuliert. Es wurde nichts an den Drucker gesendet.';
        return ['status' => $status, 'message' => $text];
    }
    /** Wer gerade arbeitet, für Vermerke im Verzeichnis ('' ohne Anmeldung, z. B. im Hintergrund). */
    private static function wer(): string { try { return self::bestaetigtVon(); } catch (\Throwable) { return ''; } }
    /** Name und Anmeldename der angemeldeten Person für den Vermerk „ohne Unterschrift bestätigt“. */
    public static function bestaetigtVon(): string {
        $k = Suite::modul(); $login = $k->benutzer(); $name = trim($k->name());
        $text = $name !== '' && $name !== $login ? $name . ' (' . $login . ')' : $login;
        return mb_substr($text !== '' ? $text : 'unbekannt', 0, 120);
    }
    /**
     * Angaben der eingegangenen Unterschriften (Spalte signiert_fuer) für diesen Besuch. Bei Patienten aus T2med zählt auch eine Unterschrift
     * desselben Patienten aus einem anderen Aufruf der letzten 12 Stunden (T2med öffnet die Kasse nach der Unterschrift oft neu).
     * @return list<string>
     */
    private function unterschriften(array $visit, ?int $jetzt = null): array {
        $eigene = (int)($visit['signiert_at'] ?? 0) > 0 ? [(string)($visit['signiert_fuer'] ?? '')] : [];
        if (self::isManual($visit) || $visit['patient_id'] === 'inbox') return $eigene;
        $andere = $this->db->query("SELECT signiert_fuer FROM visits WHERE patient_id=? AND id<>? AND signiert_at>CAST(? AS INTEGER) AND patient_id NOT IN ('manual','inbox') AND context_id NOT LIKE 'manual-%' AND context_id NOT LIKE 'inbox-%'",
            [$visit['patient_id'], (string)($visit['id'] ?? ''), ($jetzt ?? time()) - 12 * 3600])->fetchAll();
        return [...$eigene, ...array_map('strval', array_column($andere, 'signiert_fuer'))];
    }

    /** Liegt überhaupt ein unterschriebenes Dokument aus Signatur vor? (Für welche Leistungen: signiertFuer.) */
    public function signiert(array $visit, ?int $jetzt = null): bool { return $this->unterschriften($visit, $jetzt) !== []; }

    /**
     * Leistungen (IDs), die unterschrieben sind. null = alle: Eine Unterschrift ohne Angabe der Leistungen (ältere Signatur) gilt wie früher für alles.
     * @return list<string>|null
     */
    public function signiertFuer(array $visit, ?int $jetzt = null): ?array {
        $ids = [];
        foreach ($this->unterschriften($visit, $jetzt) as $fuer) {
            if ($fuer === '') return null;
            foreach ((array)json_decode($fuer, true) as $id) if (is_string($id)) $ids[$id] = true;
        }
        return array_map('strval', array_keys($ids));
    }

    /** Freie Eingabe: unterschriebene Verträge zum eingetragenen Patienten (die Seite fragt, sobald Name und Geburtsdatum dastehen). */
    public function vertraegeFuer(array $input): array {
        $this->vertraege->uebernehmen();
        return ['vertraege' => $this->vertraege->fuer(...[...self::vertragPatient($input), self::string($input, 'visit_id', 32, false)])];
    }
    /** @return array{0:string, 1:string, 2:string} Patientennummer, Name, Geburtsdatum aus dem Körper der Anfrage */
    private static function vertragPatient(array $input): array {
        return [self::string($input, 'patient_nummer', 12, false), self::string($input, 'patient_name', 200, false), self::string($input, 'patient_birthdate', 10, false)];
    }
    /**
     * „Vertrag gilt nicht mehr“ an der Kasse (z. B. widerrufen): zählt nicht mehr als Unterschrift und wird nicht mehr angezeigt. Kam die Unterschrift über
     * „Zur Unterschrift“ aus der Kasse, gilt sie auch an den Besuchen dieses Patienten nicht mehr. Der Patient kommt vom Besuch, nur bei freier Eingabe aus der Anfrage.
     */
    public function vertragUngueltig(array $visit, array $input): array {
        $kennung = self::string($input, 'kennung', 40);
        $patient = self::isManual($visit) ? self::vertragPatient($input) : [(string)($visit['patient_nummer'] ?? ''), (string)$visit['patient_name'], (string)$visit['patient_birthdate']];
        $ids = $this->db->transaction(function () use ($visit, $patient, $kennung): ?array {
            if (($ids = $this->vertraege->ungueltig(...[...$patient, $kennung])) === null) return null;
            $besuche = $this->db->query("SELECT id, signiert_fuer FROM visits WHERE signiert_at>0 AND signiert_fuer NOT IN ('', '[]') AND (id=? OR (patient_id=? AND patient_id NOT IN ('manual','inbox')))", [$visit['id'], $visit['patient_id']])->fetchAll();
            foreach ($besuche as $b) $this->db->query('UPDATE visits SET signiert_fuer=? WHERE id=?', [json_encode(array_values(array_diff((array)json_decode($b['signiert_fuer'], true), $ids)), JSON_THROW_ON_ERROR), $b['id']]);
            return $ids;
        });
        if ($ids === null) throw new Problem('Dieser Vertrag ist nicht mehr da. Bitte die Seite neu laden.', 409);
        (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('vertrag_ungueltig', Suite::modul()->benutzer() . ' ' . $kennung);
        return ['ok' => true];
    }

    /** Austausch mit Signatur und Fragebogen im Hintergrund (jede Minute): Leistungsliste schreiben, Verträge einlesen. */
    public function vertraegeAbgleichen(): void {
        Vertraege::listeSchreiben($this->db);
        Laboranlaesse::listeSchreiben($this->db);
        $this->vertraege->uebernehmen();
        $this->labor->abgleichen();      // Zusatzwerte zu Terminen aus dem Kalender
    }

    /** Namen der gewählten Leistungen mit „Unterschrift erforderlich“, für die noch kein unterschriebenes Dokument da ist. @param list<string> $gewaehlt @return list<string> */
    private function unterschriftFehlt(array $visit, array $gewaehlt): array {
        $fertig = $this->signiert($visit) ? $this->signiertFuer($visit) : [];
        if ($fertig === null) return [];
        $fertig = [...$fertig, ...$this->vertraege->gedeckt($visit, $gewaehlt)];      // Vertrag mit Betrag aus Signatur oder Fragebogen
        $platz = implode(',', array_fill(0, count($gewaehlt), '?'));
        $noetig = $this->db->query("SELECT id, label FROM services WHERE signature=1 AND id IN ($platz) ORDER BY label COLLATE NOCASE", $gewaehlt)->fetchAll();
        return array_column(array_filter($noetig, static fn(array $s): bool => !in_array($s['id'], $fertig, true)), 'label');
    }

    /**
     * Eingegangene Unterschrift am Besuch merken. $deckt = Leistungen, für die das Dokument gilt ([{id, code, label}], aus Signatur); fehlt die Angabe,
     * gilt es für alle. Mehrere Dokumente eines Besuchs ergänzen sich. Ohne ID (Übergabe aus einer älteren Kassenseite) zählen Name und Ziffer.
     */
    private function unterschriftMerken(array $besuch, mixed $deckt, int $jetzt): void {
        $fuer = '';
        $bisher = (int)$besuch['signiert_at'] > 0 ? (string)$besuch['signiert_fuer'] : '[]';
        if (is_array($deckt) && $bisher !== '') {
            $kurz = static fn(string $label, string $code): string => mb_strtolower(trim(mb_substr($label, 0, 120)) . '|' . trim(mb_substr($code, 0, 12)));
            $ids = array_fill_keys(array_filter((array)json_decode($bisher, true), 'is_string'), true);
            $katalog = [];
            foreach ($this->db->query('SELECT id, label, goae_code FROM services')->fetchAll() as $s) $katalog[$kurz((string)$s['label'], (string)$s['goae_code'])][] = (string)$s['id'];
            foreach (array_slice($deckt, 0, 60) as $d) {
                if (!is_array($d)) continue;
                $id = $d['id'] ?? null;
                if (is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) === 1) $ids[$id] = true;
                elseif (is_string($d['label'] ?? null)) foreach ($katalog[$kurz($d['label'], is_string($d['code'] ?? null) ? $d['code'] : '')] ?? [] as $treffer) $ids[$treffer] = true;
            }
            $fuer = json_encode(array_map('strval', array_keys($ids)), JSON_THROW_ON_ERROR);
        }
        $this->db->query('UPDATE visits SET signiert_at=?, signiert_fuer=? WHERE id=?', [$jetzt, $fuer, $besuch['id']]);
    }

    /** Übergabe an Signatur: T2med-Zugang dieses Besuchs für die Ablage des unterschriebenen PDFs vormerken. */
    public function signaturOffen(array $visit): array {
        if (self::isManual($visit) || $visit['patient_id'] === 'inbox' || $visit['oauth_cipher'] === '') return ['ablage' => false];
        $this->db->query('UPDATE visits SET signatur_offen=1 WHERE id=?', [$visit['id']]);
        return ['ablage' => true];
    }

    /**
     * Legt von Signatur übergebene, unterschriebene PDFs (Austauschordner, an-kasse/<vorgang>.json|pdf) in der T2med-Akte ab
     * und meldet das Ergebnis in von-kasse/<vorgang>.json zurück. Zugang: der Besuch der Übergabe oder, falls dessen Token
     * nicht mehr gilt, der jüngste noch gültige Besuch desselben Patienten.
     * @return list<string> Protokollzeilen ohne Patientendaten
     */
    public function signaturAblage(string $ordner, ?int $jetzt = null): array {
        $jetzt ??= time();
        $protokoll = [];
        $rueck = $ordner . '/von-kasse';
        if (!is_dir($rueck)) {
            @mkdir($rueck, 0770);
            @chmod($rueck, 0770);
        }
        // Immer nur ein Lauf: Steht in der Marke eines Auftrags noch „wird geschrieben“, stammt das damit sicher von einem abgebrochenen.
        $sperre = @fopen($this->config->get('app', 'state_dir') . '/signatur-ablage.lock', 'c');
        if ($sperre === false || !flock($sperre, LOCK_EX | LOCK_NB)) return [];
        $auftraege = glob($ordner . '/an-kasse/*.json') ?: [];
        foreach (array_slice($auftraege, 0, 20) as $json) {
            if (preg_match('#/([1-9][0-9]{0,9})\.json$#D', $json, $treffer) !== 1) {
                @unlink($json);
                continue;
            }
            $nr = (int)$treffer[1];
            $pdfPfad = $ordner . '/an-kasse/' . $nr . '.pdf';
            $markePfad = $ordner . '/an-kasse/' . $nr . '.marke';
            $weg = [$json, $pdfPfad, $markePfad];
            try {
                $hinweis = $this->signaturEinzeln($json, $pdfPfad, $markePfad, $nr, $jetzt);
                $this->signaturMelden($rueck, $nr, true, $hinweis, $weg);
                $protokoll[] = 'Vorgang ' . $nr . ': in T2med abgelegt';
            } catch (Problem | TransportError $fehler) {
                $this->signaturMelden($rueck, $nr, false, $fehler->getMessage(), $weg, self::markeLesen($markePfad));
                $protokoll[] = 'Vorgang ' . $nr . ': nicht abgelegt';
            } catch (\Throwable $fehler) {
                $this->signaturMelden($rueck, $nr, false, 'Interner Fehler der Kasse (' . get_class($fehler) . ').', $weg, self::markeLesen($markePfad));
                $protokoll[] = 'Vorgang ' . $nr . ': interner Fehler';
            }
        }
        flock($sperre, LOCK_UN); fclose($sperre);
        return $protokoll;
    }

    /** Was von diesem Auftrag schon in der Akte steht oder offen ist (\PraxisherzMarke); '' = noch nichts versucht. */
    private static function markeLesen(string $pfad): string {
        return !is_link($pfad) && is_file($pfad) && filesize($pfad) <= 4096 ? (string)file_get_contents($pfad) : '';
    }

    /** Ein Auftrag der Signatur; gibt einen Hinweis zurück (leer = alles abgelegt). */
    private function signaturEinzeln(string $json, string $pdfPfad, string $markePfad, int $nr, int $jetzt): string {
        $auftrag = null;
        if (!is_link($json) && filesize($json) <= 65536) $auftrag = json_decode((string)file_get_contents($json), true);
        $gueltig = is_array($auftrag) && (int)($auftrag['vorgang'] ?? 0) === $nr && is_string($auftrag['ref'] ?? null)
            && preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $auftrag['ref']) === 1;
        if (!$gueltig) throw new Problem('Auftrag der Signatur ist ungültig.');
        $pdf = '';
        if (!is_link($pdfPfad) && is_file($pdfPfad) && filesize($pdfPfad) <= 10485760) $pdf = (string)file_get_contents($pdfPfad);
        if (!str_starts_with($pdf, '%PDF-')) throw new Problem('Das PDF fehlt oder ist zu groß.');

        $besuch = $this->db->one('SELECT * FROM visits WHERE id=?', [$auftrag['ref']]);
        if ($besuch === null) throw new Problem('Der Kassenvorgang ist nicht mehr vorhanden.');
        // Unterschrift liegt vor (auch wenn die Ablage in T2med gleich scheitert): Die Kasse fragt für diese Leistungen vor der Zahlung nicht mehr nach.
        $this->unterschriftMerken($besuch, $auftrag['deckt'] ?? null, $jetzt);
        $zugang = $besuch;
        if (!self::istGdt($besuch) && ($besuch['oauth_cipher'] === '' || (int)$besuch['expires_at'] <= $jetzt)) {
            // Neuerer Aufruf desselben Patienten; gibt es keinen, geht der abgelaufene Besuch in die Kette (Device Flow bzw. GDT nach Patientennummer).
            $zugang = $this->db->one(
                "SELECT * FROM visits WHERE patient_id = ? AND expires_at > ? AND oauth_cipher <> ''"
                . " AND patient_id NOT IN ('manual', 'inbox') AND context_id NOT LIKE 'manual-%' AND context_id NOT LIKE 'inbox-%'"
                . ' ORDER BY created_at DESC LIMIT 1',
                [$besuch['patient_id'], $jetzt]
            ) ?? $besuch;
        }
        $titel = is_string($auftrag['titel'] ?? null) ? $auftrag['titel'] : 'Unterschriebenes Dokument';
        $zeit = (int)($auftrag['zeit'] ?? $jetzt);
        $text = is_string($auftrag['akte'] ?? null) ? mb_substr(trim($auftrag['akte']), 0, 4000) : '';
        $kuerzel = 'SIGN';
        if (is_string($auftrag['kuerzel'] ?? null) && preg_match('/^[A-Za-z0-9ÄÖÜäöüß_-]{1,12}$/uD', $auftrag['kuerzel']) === 1) $kuerzel = $auftrag['kuerzel'];
        $hinweis = '';
        if ($this->config->get('fhir', 'mode') !== 'mock' || self::istGdt($zugang)) {
            // Vor jedem Schreiben vermerkt: Bricht der Dienst ab, bleibt der Auftrag liegen – der nächste Lauf fragt dann in Signatur nach, statt noch einmal zu schreiben.
            $roh = self::markeLesen($markePfad) ?: (is_string($auftrag['marke'] ?? null) && strlen($auftrag['marke']) <= 4096 ? $auftrag['marke'] : '');
            $marke = new \PraxisherzMarke($roh, static function (string $neu) use ($markePfad): bool {
                $zwischen = dirname($markePfad) . '/.' . basename($markePfad) . '.' . bin2hex(random_bytes(4));
                if (@file_put_contents($zwischen, $neu) !== strlen($neu)) return false;
                @chmod($zwischen, 0660);
                return rename($zwischen, $markePfad);
            });
            if ($marke->unklar()) throw new Problem('Das Ablegen wurde unterbrochen. ' . \PraxisherzMarke::HINWEIS);
            $teile = [['name' => 'PDF', 'key' => 'Dokument', 'haupt' => true, 'gdt' => ['pdf' => $pdf],
                'fhir' => self::teil(fn($f, string $kontext, string $token) => $this->fhir->dokument($kontext, $token, $pdf, $titel, $zeit))]];
            if ($text !== '') $teile[] = ['name' => 'Akteneintrag', 'gdt' => ['text' => $text],
                'fhir' => self::teil(fn($f, string $kontext, string $token) => $this->fhir->eintrag($kontext, $token, $kuerzel, $text, $zeit))];
            // Hintergrunddienst: die GDT-Datei geht an den PC, an dem der Besuch in der Kasse geöffnet wurde.
            $pc = (string)($besuch['platz'] ?? '');
            $platz = static fn(): string => $pc !== '' ? $pc : throw new \RuntimeException('Per GDT geht es nicht: Der PC dieses Vorgangs ist nicht bekannt.');
            try {
                $hinweis = $this->inDieAkte($zugang, $teile, $titel, $platz, $marke)['text'];
            } catch (\RuntimeException | \InvalidArgumentException $fehler) {
                // Was schon steht, nennt die Marke in der Antwort: „Erneut ablegen“ schreibt nur, was fehlt.
                throw new Problem($fehler->getMessage() . ($fehler instanceof \PraxisherzUnklar ? '' : ' Bitte den Patienten frisch aus T2med in der Kasse öffnen und in Signatur „Erneut ablegen“ wählen.'));
            }
        }
        $this->db->query("UPDATE visits SET signatur_offen = 0, oauth_cipher = CASE WHEN completed_at IS NULL THEN oauth_cipher ELSE '' END WHERE id = ?", [$besuch['id']]);
        return $hinweis;
    }

    /** Antwort für Signatur schreiben (erst unter Hilfsnamen, dann umbenennen) und den Auftrag entfernen. */
    private function signaturMelden(string $rueck, int $nr, bool $ok, string $meldung, array $wegraeumen, string $marke = ''): void {
        $zwischen = $rueck . '/.' . $nr . '.' . bin2hex(random_bytes(4));
        $inhalt = ['vorgang' => $nr, 'ok' => $ok, 'meldung' => mb_substr($meldung, 0, 250)] + ($marke !== '' ? ['marke' => $marke] : []);
        $text = (string)json_encode($inhalt, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        // Antwort nicht geschrieben (Platte voll): Auftrag und Marke bleiben liegen, sonst wüsste niemand mehr, was schon in der Akte steht
        if (@file_put_contents($zwischen, $text) !== strlen($text) || !@chmod($zwischen, 0660) || !@rename($zwischen, $rueck . '/' . $nr . '.json')) {
            @unlink($zwischen);
            error_log('kasse signatur-ablage: Antwort zu Vorgang ' . $nr . ' nicht geschrieben');
            return;
        }
        foreach ($wegraeumen as $datei) @unlink($datei);
    }

    /**
     * Patientendaten zum Besuch: die beim Start mitgelesenen, solange sie höchstens KONTAKT_FRISCH Sekunden alt sind (spart einen zweiten
     * Abruf bei T2med direkt nach dem Öffnen), sonst frisch aus T2med.
     */
    private function patientAusAkte(array $visit): array {
        $cipher = (string)($visit['kontakt_cipher'] ?? '');
        if (self::istGdt($visit)) {
            // GDT: nur die Angaben aus der Datei von T2med; ein Nachladen gibt es nicht.
            $daten = $cipher !== '' ? json_decode($this->decrypt($cipher), true) : null;
            if (is_array($daten) && isset($daten['id'])) return $daten;
            throw new Problem('Die Angaben aus T2med (GDT) sind nicht mehr vorhanden. Bitte das Gerät in T2med erneut aufrufen.');
        }
        if ($cipher !== '' && (int)($visit['kontakt_at'] ?? 0) >= time() - self::KONTAKT_FRISCH) {
            $daten = json_decode($this->decrypt($cipher), true);
            if (is_array($daten) && isset($daten['id'])) return $daten;
        }
        return $this->fhir->patient($visit['context_id'], $this->decrypt($visit['oauth_cipher']));
    }

    /** Telefon, E-Mail, Anschrift und Namen frisch aus T2med für die Übergabe an Signatur; ohne T2med-Zugang leer. */
    public function patientKontakt(array $visit): array {
        $k = $this->patientKontaktT2med($visit);
        // Kennt T2med das Geschlecht nicht oder kam der Patient nicht von dort: aus dem Verzeichnis (für die Anrede in Signatur), nur bei sicherem Treffer
        if (!in_array($k['geschlecht'], ['male', 'female', 'other'], true) && class_exists('PraxisherzPatienten') && method_exists('PraxisherzPatienten', 'geschlecht'))
            $k['geschlecht'] = \PraxisherzPatienten::geschlecht(['nummer' => (string)($visit['patient_nummer'] ?? ''), 'nachname' => (string)$visit['patient_name'], 'geburtsdatum' => (string)$visit['patient_birthdate']]) ?: 'unknown';
        return $k;
    }

    private function patientKontaktT2med(array $visit): array {
        $ergebnis = [
            'vorname' => '', 'nachname' => '', 'geschlecht' => 'unknown', 'telefon' => '', 'email' => '', 'adresse' => '',
            'geburtsdatum' => (string)$visit['patient_birthdate'], 'hinweis' => '',
        ];
        if ($visit['oauth_cipher'] === '') return $ergebnis;
        try {
            $daten = $this->patientAusAkte($visit);
        } catch (Problem) {
            return ['hinweis' => 'Telefon und E-Mail konnten nicht aus T2med geladen werden.'] + $ergebnis;
        }
        if ($daten['id'] !== $visit['patient_id']) {
            return ['hinweis' => 'Die Kontaktdaten konnten nicht eindeutig dem Patienten zugeordnet werden.'] + $ergebnis;
        }
        $ergebnis['vorname'] = (string)($daten['given'] ?? '');
        $ergebnis['nachname'] = (string)($daten['family'] ?? '');
        $ergebnis['geschlecht'] = (string)($daten['gender'] ?? 'unknown');
        $ergebnis['telefon'] = (string)($daten['phone'] ?? '');
        $ergebnis['email'] = (string)($daten['email'] ?? '');
        $ergebnis['adresse'] = implode(', ', array_map('strval', $daten['address'] ?? []));
        $ergebnis['geburtsdatum'] = (string)($daten['birthdate'] ?? $visit['patient_birthdate']);
        return $ergebnis;
    }
    /** Patient dieses Besuchs im Verzeichnis (Praxis → Verzeichnis), nur sicher: Patientennummer bzw. ganzer Name und Geburtsdatum. Mit $darf nur, wenn die Person es bearbeiten darf. */
    private function verzeichnisEintrag(array $visit, bool $darf = false): ?array {
        try {
            if ($darf && !Suite::modul()->darfPatienten()) return null;
            $v = \PraxisherzPatienten::verzeichnis();
            $patient = ['nummer' => (string)($visit['patient_nummer'] ?? ''), 'nachname' => (string)$visit['patient_name'], 'geburtsdatum' => (string)$visit['patient_birthdate']];
            $wartend = \PraxisherzPatienten::wartend($patient);
            $e = $v ? $v::sicher($patient) : null;
            // eben gespeichert, die Basis trägt es gerade ein
            if ($e) foreach ($wartend as $m) if (is_string($m['email'] ?? null) && ($x = $v::email($m['email'])) !== '') $e['email'] = $x;
            return $e;
        } catch (\Throwable) { return null; }
    }
    /** E-Mail-Adressen, die für diesen Besuch schon aus T2med bekannt sind (ohne neue Anfrage dort): Was dort steht, fragt die Patientenkarte nicht zum Übernehmen ab. */
    private function t2medMails(array $visit): array {
        try {
            if ((string)($visit['kontakt_cipher'] ?? '') === '') return [];
            $d = json_decode($this->decrypt((string)$visit['kontakt_cipher']), true);
            if (!is_array($d) || ($d['id'] ?? null) !== $visit['patient_id']) return [];
            return array_values(array_unique(array_filter([$d['email'] ?? '', ...(array)($d['emails'] ?? [])], static fn($x): bool => is_string($x) && $x !== '')));
        } catch (\Throwable) { return []; }
    }
    /**
     * E-Mail-Adresse des Patienten als Vorschlag für den Belegversand: aus dem Verzeichnis, sonst aus T2med. merkbar = eine andere Adresse lässt sich mit einem
     * Klick beim Patienten speichern (receiptEmailMerken), gespeichert = die Adresse, die dort jetzt steht.
     */
    public function receiptRecipient(array $visit, string $id): array {
        $zeile = $this->payment($visit, $id);
        if ($zeile['payment_status'] !== 'successful') throw new Problem('E-Mail-Adresse erst nach erfolgreicher Zahlung verfügbar.', 409);
        $e = $this->verzeichnisEintrag($visit);
        $gespeichert = (string)($e['email'] ?? '');
        $antwort = ['email' => $gespeichert, 'message' => '', 'gespeichert' => $gespeichert, 'merkbar' => $e !== null && $this->verzeichnisEintrag($visit, true) !== null];
        if ($gespeichert !== '') return $antwort;
        if ($visit['oauth_cipher'] === '') return $antwort;
        try {
            $daten = $this->patientAusAkte($visit);
        } catch (Problem) {
            $antwort['message'] = 'Die E-Mail-Adresse konnte nicht aus t2med geladen werden. Bitte selbst eintragen.';
            return $antwort;
        }
        if ($daten['id'] === $visit['patient_id']) {
            $antwort['email'] = $daten['email'] ?? '';
        } else {
            $antwort['message'] = $e !== null ? 'Beim Patienten ist noch keine E-Mail-Adresse gespeichert. Bitte selbst eintragen.' : 'Die E-Mail-Adresse konnte nicht eindeutig dem Patienten zugeordnet werden. Bitte selbst eintragen.';
        }
        return $antwort;
    }
    /**
     * Adresse vom Beleg beim Patienten speichern (Verzeichnis), nur auf Klick. Steht dort schon eine andere, nur mit der Adresse, die die Person dabei gesehen und
     * bestätigt hat (Feld bisher). Eine Einwilligung in den Versand per E-Mail entsteht daraus nie.
     */
    public function receiptEmailMerken(array $visit, array $input): array {
        if ($this->payment($visit, self::string($input, 'payment_id', 32))['payment_status'] !== 'successful') throw new Problem('E-Mail-Adresse erst nach erfolgreicher Zahlung verfügbar.', 409);
        $adresse = mb_strtolower(self::string($input, 'email', 254));
        if (filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) throw new Problem('Bitte eine gültige E-Mail-Adresse eingeben.');
        if (Versand::fremd(0, $adresse)) throw new Problem(implode(' ', array_column(Versand::fremd(0, $adresse), 'satz')) . ' Sie wird nicht beim Patienten gespeichert.', 409);
        $e = $this->verzeichnisEintrag($visit, true);
        if ($e === null) throw new Problem('Der Patient steht nicht eindeutig im Verzeichnis, oder Ihnen fehlt das Recht dafür.', 409);
        $da = (string)$e['email'];
        if ($da === $adresse) return ['gespeichert' => $da, 'message' => 'Diese Adresse steht schon beim Patienten.'];
        if ($da !== '' && $da !== mb_strtolower(trim((string)($input['bisher'] ?? '')))) throw new Problem('Beim Patienten steht inzwischen eine andere Adresse: ' . $da . '. Bitte erneut speichern.', 409);
        $ok = \PraxisherzPatienten::melden(['patient' => ['nummer' => (string)$e['nummer'], 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => (string)$e['geburt']],
            'email' => $adresse, 'wer' => self::wer()] + (($t2 = $this->t2medMails($visit)) ? ['t2med' => ['steht' => ['email' => $t2]]] : []));
        if (!$ok) throw new Problem('Das Verzeichnis ist gerade nicht erreichbar. Bitte später noch einmal versuchen.', 503);
        return ['gespeichert' => $adresse, 'message' => 'Adresse beim Patienten gespeichert.'];
    }
    /** Beleg als PDF per E-Mail; derselbe Versandschlüssel verschickt nie zweimal. */
    public function receiptEmail(array $visit, array $input): array {
        if (!$this->config->get('mail', 'enabled', false)) throw new Problem('E-Mail-Versand ist noch nicht eingerichtet (Einstellungen → Versand).', 409);
        $id = self::string($input, 'payment_id', 32);
        $adresse = self::string($input, 'email', 254);
        if (filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) throw new Problem('Bitte eine gültige E-Mail-Adresse eingeben.');
        $versandId = self::anfrageSchluessel($input, 'Ungültiger Versandschlüssel.');
        $seit = self::seit($input['wartete'] ?? 0);
        Versand::fremdPruefen(Versand::fremd((int)($this->verzeichnisEintrag($visit)['rid'] ?? 0), $adresse), $input['fremd'] ?? '');
        return $this->db->locked('receipt-email-' . $id, function () use ($visit, $id, $adresse, $versandId, $seit): array {
            $zeile = $this->payment($visit, $id);
            if ($zeile['payment_status'] !== 'successful') throw new Problem('E-Mail erst nach erfolgreicher Zahlung möglich.', 409);
            if ($zeile['storno_at'] !== null) throw new Problem('Rechnung ' . self::displayNumber($zeile) . ' ist storniert. Der Zahlungsbeleg wurde nicht verschickt.', 409);
            $bisher = $this->db->one('SELECT payment_id, recipient, status FROM receipt_emails WHERE request_id = ?', [$versandId]);
            if ($bisher === null && $seit > 0 && $this->db->one('SELECT 1 AS x FROM receipt_emails WHERE payment_id = ? AND created_at >= CAST(? AS INTEGER) LIMIT 1', [$id, $seit]))
                throw new Problem('Der Zahlungsbeleg zu Rechnung ' . self::displayNumber($zeile) . ' wurde inzwischen schon per E-Mail verschickt und geht deshalb nicht noch einmal hinaus.', 409);
            if ($bisher !== null) {
                $gleich = $bisher['payment_id'] === $id && $bisher['recipient'] === $adresse;
                if (!$gleich) throw new Problem('Versandschlüssel gehört zu einer anderen Nachricht.', 409);
                return $this->mailResult($bisher['status']);
            }
            $anhang = $this->receipt($visit, $id);
            $this->db->query("INSERT INTO receipt_emails(request_id, payment_id, recipient, status, created_at) VALUES(?, ?, ?, 'sending', ?)", [$versandId, $id, $adresse, time()]);
            $ende = 'simulated';
            if ($this->config->get('sumup', 'mode') === 'live') {
                try {
                    $this->mailer->send($adresse, $anhang, $zeile['reference']);
                } catch (Problem $fehler) {
                    $this->db->query("UPDATE receipt_emails SET status = 'unknown' WHERE request_id = ?", [$versandId]);
                    return ['status' => 'unknown', 'message' => $fehler->getMessage()];
                }
                $ende = 'sent';
            }
            $this->db->query('UPDATE receipt_emails SET status = ? WHERE request_id = ?', [$ende, $versandId]);
            return $this->mailResult($ende);
        });
    }
    private function mailResult(string $status): array {
        $text = 'Der Versand wurde noch nicht bestätigt. Empfängerpostfach prüfen, bevor erneut gesendet wird.';
        if ($status === 'sent') $text = 'E-Mail mit PDF-Anhang wurde an den Mailserver übergeben.';
        if ($status === 'simulated') $text = 'Testversand erfolgreich simuliert. Es wurde keine E-Mail versendet.';
        return ['status' => $status, 'message' => $text];
    }
    /** Stand einer Zahlung abfragen (bei Bedarf bei SumUp nachfragen). */
    public function poll(array $visit, string $id): array {
        return $this->db->locked('payment-' . $id, function () use ($visit, $id): array {
            try {
                $this->refreshPayment($this->payment($visit, $id));
            } catch (TransportError) {
                // Verbindungsfehler steht in error_message; die Anzeige zeigt den gespeicherten Stand.
            }
            $p = $this->payment($visit, $id);
            if (($p['labor'] ?? '') !== '') $this->labor->melden((string)$p['labor']);
            return $this->publicPayment($p);
        });
    }
    /** Fragt SumUp nach dem Stand (höchstens alle 2 Sekunden, außer $force). Der Aufrufer hält die Zahlungssperre. */
    private function refreshPayment(array $payment, bool $force = false, bool $quittung = true): array {
        $fertig = ['successful', 'failed', 'cancelled', 'transfer_open'];
        if (in_array($payment['payment_status'], $fertig, true)) return $payment;
        if (!$force && time() - (int)$payment['checked_at'] < 2) return $payment;
        $kennung = $payment['id'];
        $this->db->query('UPDATE payments SET checked_at = ? WHERE id = ?', [time(), $kennung]);
        try {
            $antwort = $this->sumup->status($payment);
        } catch (TransportError $fehler) {
            $this->db->query('UPDATE payments SET error_message = ? WHERE id = ?', [$fehler->getMessage(), $kennung]);
            throw $fehler;
        }
        $neu = $antwort['status'];
        // Während ein Abbruch läuft, bleibt „pending“ als „Abbruch angefragt“ stehen.
        if ($neu === 'pending' && $payment['payment_status'] === 'cancel_requested') $neu = 'cancel_requested';
        $hinweis = '';
        if ($neu === 'unknown') $hinweis = 'Zahlungsausgang noch ungeklärt. Bitte am Terminal prüfen; keinen neuen Vorgang starten.';
        if ($neu === 'cancel_requested') $hinweis = self::ABBRUCH_ANGEFRAGT;
        // Seit wann kennt SumUp durchgehend keinen Umsatz? Jede andere Antwort setzt den Merker zurück.
        $jetzt = time();
        $ohneSeit = empty($antwort['ohne_umsatz']) ? null : ((int)($payment['ohne_umsatz_seit'] ?? 0) ?: $jetzt);
        $geklaert = '';
        // Start ohne Antwort (keine Checkout-Kennung, das Terminal lässt sich nicht fragen): nach 10 Minuten ohne Umsatz nicht erfolgt.
        if ($ohneSeit !== null && !$payment['checkout_id'] && in_array($neu, ['unknown', 'cancel_requested'], true) && $jetzt - $ohneSeit >= self::OHNE_UMSATZ_SEKUNDEN) {
            $neu = 'failed';
            $hinweis = self::NICHT_ERFOLGT_ZEIT;
            $geklaert = 'zeit';
        }
        $bezahltAm = $neu === 'successful' ? ($antwort['paid_at'] ?? time()) : null;
        // Stand und Rechnungsnummer in einem Schritt: Bricht der Server dazwischen ab, fehlt nie nur die Nummer.
        $this->db->transaction(function () use ($neu, $hinweis, $bezahltAm, $antwort, $ohneSeit, $geklaert, $kennung): void {
            $this->db->query(
                "UPDATE payments SET payment_status = ?, error_message = ?, paid_at = COALESCE(paid_at, ?), transaction_id = COALESCE(?, transaction_id),
                    ohne_umsatz_seit = ?, geklaert = CASE WHEN ? <> '' THEN ? ELSE geklaert END WHERE id = ?",
                [$neu, $hinweis, $bezahltAm, $antwort['transaction_id'] ?? null, $ohneSeit, $geklaert, $geklaert, $kennung]
            );
            if ($neu === 'successful') $this->numberIssued($kennung);
        });
        if ($geklaert !== '') error_log('praxisherz-kasse: Kartenzahlung ' . $kennung . ' ohne Umsatz bei SumUp, gilt als nicht erfolgt.');
        if ($neu === 'successful' && $quittung) $this->kartenQuittung($kennung);
        return $this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]);
    }
    /**
     * „Am Terminal geprüft: nicht bezahlt“: beendet eine ungeklärte Kartenzahlung von Hand, damit das Terminal wieder frei wird.
     * Nur wenn SumUp gerade erreichbar ist und zu der Zahlung keinen Umsatz kennt. $wer (Anmeldename) kommt ins Protokoll;
     * das Recht prüft der Aufrufer (seiten/api.php). Gilt für die eigene Zahlung und für den fremden Vorgang der Terminalanzeige.
     */
    public function nichtBezahlt(array $visit, string $id, string $wer): array {
        $ablauf = function () use ($visit, $id, $wer): array {
            $zeile = $this->db->one("SELECT * FROM payments WHERE id = ? AND payment_method = 'card' AND (visit_id = ? OR reader_id = ?)", [$id, $visit['id'], $this->terminalKennung()]);
            if ($zeile === null) throw new Problem('Diese Zahlung ist nicht verfügbar.', 404);
            $this->editable($this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]));
            $eigene = $zeile['visit_id'] === $visit['id'];
            $ergebnis = fn(string $text): array => ['payment' => $eigene ? $this->publicPayment($this->db->one('SELECT * FROM payments WHERE id=?', [$id])) : null,
                'reader_payment' => $this->readerPayment($visit), 'message' => $text];
            if (in_array($zeile['payment_status'], ['starting', 'pending', 'unknown', 'cancel_requested'], true)) {
                if (time() - (int)$zeile['created_at'] < self::HAND_FRUEHESTENS) throw new Problem('Die Zahlung wurde eben erst gestartet. Bitte zwei Minuten warten und am Terminal nachsehen.', 409);
                try {
                    $zeile = $this->refreshPayment($zeile, true);
                } catch (TransportError) {
                    throw new Problem('SumUp ist gerade nicht erreichbar. Ohne Abgleich lässt sich die Zahlung nicht als nicht bezahlt vermerken. Bitte später erneut versuchen.', 502);
                }
            }
            $stand = $zeile['payment_status'];
            if ($stand === 'successful') return $ergebnis('SumUp meldet diese Zahlung als bezahlt. Sie bleibt als bezahlt erfasst.');
            if (in_array($stand, ['failed', 'cancelled', 'discarded'], true)) return $ergebnis('Die Zahlung ist bereits als nicht erfolgt vermerkt.');
            if (!in_array($stand, ['unknown', 'cancel_requested'], true)) throw new Problem('Die Zahlung läuft noch am Terminal. Bitte zuerst abbrechen.', 409);
            if ($zeile['ohne_umsatz_seit'] === null) throw new Problem('SumUp kennt zu dieser Zahlung einen Umsatz mit unklarem Stand. Bitte im SumUp-Konto prüfen.', 409);
            $this->db->query("UPDATE payments SET payment_status = 'failed', error_message = ?, geklaert = 'hand' WHERE id = ? AND payment_status IN ('unknown', 'cancel_requested')", [self::NICHT_ERFOLGT_HAND, $id]);
            // Protokoll ohne Patientendaten: nur Anmeldename und Kennung der Zahlung.
            (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('karte_nicht_bezahlt', $wer . ' ' . $id);
            return $ergebnis('Als nicht bezahlt vermerkt. Das Terminal ist wieder frei.');
        };
        return $this->db->locked('reader', fn() => $this->db->locked('payment-' . $id, $ablauf));
    }
    /**
     * Zeitdienst (praxisherz-kasse-zahlungen, jede Minute): gleicht Kartenzahlungen ohne Ergebnis mit SumUp ab, auch wenn das Fenster
     * geschlossen wurde oder der Besuch abgelaufen ist. Für „nicht erfolgt“ erklärte Zahlungen (nach Zeit oder von Hand) fragt er
     * einen Tag lang nach, ob SumUp sie doch als bezahlt meldet. Liefert Zeilen fürs Protokoll (nur Referenz und Stand).
     */
    public function zahlungenAbgleichen(): array {
        if ($this->config->get('sumup', 'mode') === 'mock') return [];
        $jetzt = time();
        $zeilen = [];
        $gestoert = 0;
        $laufend = $this->db->query("SELECT id FROM payments WHERE payment_method='card' AND payment_status IN (" . self::LAEUFT_SQL . ') AND created_at <= ? ORDER BY created_at LIMIT 20', [$jetzt - self::ABGLEICH_AB])->fetchAll();
        $erklaert = $this->db->query("SELECT id FROM payments WHERE payment_method='card' AND payment_status IN ('failed','discarded') AND geklaert IN ('zeit','hand') AND created_at > ? AND checked_at <= ? ORDER BY checked_at LIMIT 20",
            [$jetzt - self::NACHKONTROLLE_SEKUNDEN, $jetzt - self::NACHKONTROLLE_ABSTAND])->fetchAll();
        foreach ([...$laufend, ...$erklaert] as $r) {
            $id = $r['id'];
            try {
                $text = $this->db->locked('payment-' . $id, function () use ($id, $jetzt): string {
                    $zeile = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]);
                    if ($zeile === null) return '';
                    return in_array($zeile['payment_status'], ['failed', 'discarded'], true) ? $this->nachkontrolle($zeile) : $this->abgleichEinzeln($zeile, $jetzt);
                });
            } catch (Problem) {
                continue;   // wird gerade in einem Fenster bearbeitet
            } catch (TransportError) {
                // Nicht erreichbar oder nicht sicher zuzuordnen: beim nächsten Lauf erneut. Nach drei Fehlschlägen ist für diesen Lauf Schluss.
                if (++$gestoert >= 3) { $zeilen[] = 'SumUp nicht erreichbar; Abgleich beim nächsten Lauf.'; break; }
                continue;
            }
            if ($text !== '') $zeilen[] = $text;
        }
        return $zeilen;
    }
    /** Laufende Kartenzahlung im Zeitdienst abgleichen. Der Aufrufer hält die Zahlungssperre. */
    private function abgleichEinzeln(array $zeile, int $jetzt): string {
        $vorher = $zeile['payment_status'];
        if (!in_array($vorher, ['starting', 'pending', 'unknown', 'cancel_requested'], true)) return '';
        $neu = $this->refreshPayment($zeile, true, false);
        if ($neu['payment_status'] === $vorher) return '';
        if ($neu['payment_status'] === 'successful') {
            $this->db->query("UPDATE payments SET geklaert = 'dienst' WHERE id = ? AND geklaert = ''", [$zeile['id']]);
            // Quittung nur, wenn die Zahlung eben erst war (sonst käme der Bon, wenn niemand mehr am Empfang steht).
            if ((int)$neu['paid_at'] >= $jetzt - 300) $this->kartenQuittung($zeile['id']);
        }
        return 'Zahlung ' . $zeile['reference'] . ': ' . $neu['payment_status'];
    }
    /** Für „nicht erfolgt“ erklärte Zahlung: Meldet SumUp sie doch als bezahlt, wird sie bezahlt (oder, wenn im Vorgang schon anders kassiert wurde, gemeldet). */
    private function nachkontrolle(array $zeile): string {
        $id = $zeile['id'];
        $this->db->query('UPDATE payments SET checked_at = ? WHERE id = ?', [time(), $id]);
        $antwort = $this->sumup->status(['payment_status' => 'unknown'] + $zeile);
        if (($antwort['status'] ?? '') !== 'successful') return '';
        $bezahlt = $this->db->transaction(function () use ($zeile, $id, $antwort): bool {
            if ($this->aktiveZahlung($zeile['visit_id']) !== null) {
                $this->db->query("UPDATE payments SET geklaert = 'doppelt', error_message = ?, transaction_id = COALESCE(?, transaction_id) WHERE id = ?", [self::DOCH_BEZAHLT, $antwort['transaction_id'] ?? null, $id]);
                return false;
            }
            $this->db->query("UPDATE payments SET payment_status = 'successful', geklaert = 'doch', error_message = '', paid_at = COALESCE(paid_at, ?), transaction_id = COALESCE(?, transaction_id) WHERE id = ?",
                [$antwort['paid_at'] ?? time(), $antwort['transaction_id'] ?? null, $id]);
            $this->numberIssued($id);
            return true;
        });
        error_log('praxisherz-kasse: Kartenzahlung ' . $id . ' nachträglich von SumUp als bezahlt gemeldet.');
        return 'Zahlung ' . $zeile['reference'] . ': nachträglich bezahlt' . ($bezahlt ? '' : ' (im Vorgang gibt es schon eine andere Zahlung)');
    }
    /**
     * Einstellung „Quittung automatisch drucken bei Kartenzahlung“: Beleg sofort nach der erfolgreichen Kartenzahlung auf den Bondrucker,
     * je Zahlung höchstens einmal (fester Druckschlüssel). Scheitert der Druck, bleibt die Zahlung gültig; „Beleg drucken“ druckt erneut.
     */
    private function kartenQuittung(string $kennung): void {
        if (!$this->config->get('printing', 'enabled', false) || !$this->config->get('printing', 'card_receipt_auto', false)) return;
        try {
            $zeile = $this->db->one('SELECT visit_id, payment_method, payment_status FROM payments WHERE id=?', [$kennung]);
            if ($zeile === null || ($zeile['payment_method'] ?? 'card') !== 'card' || $zeile['payment_status'] !== 'successful') return;
            $this->amPlatz($kennung, fn() => $this->receiptPrint(['id' => $zeile['visit_id']], ['payment_id' => $kennung, 'request_id' => 'quittung-' . $kennung]));
        } catch (\Throwable $fehler) {
            error_log('praxisherz-kasse: Quittung nach Kartenzahlung: ' . ($fehler instanceof Problem ? $fehler->getMessage() : get_class($fehler)));
        }
    }
    /** Bricht eine laufende Kartenzahlung ab bzw. beendet eine offene Überweisung; Verbindungsfehler landen in error_message. */
    private function cancelPayment(array $payment, string $grund = ''): array {
        $kennung = $payment['id'];
        if ($payment['payment_status'] === 'transfer_open') {
            // Am Terminal gibt es nichts abzubrechen. Eine ausgestellte Rechnung verschwindet nie still: Sie bekommt einen Storno mit eigener Nummer.
            // Der Stand zählt erst in der Transaktion (Geld gerade eingegangen ⇒ bezahlt ⇒ hier nichts mehr zu stornieren).
            return $this->db->transaction(function () use ($kennung, $grund): array {
                $p = $this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]);
                if ($p['payment_status'] !== 'transfer_open') return $p;
                if ($p['doc_number'] !== '') $this->stornoBuchen($p, $grund !== '' ? $grund : 'Überweisung abgebrochen');
                $this->db->query("UPDATE payments SET payment_status = 'cancelled', error_message = '' WHERE payment_status = 'transfer_open' AND id = ?", [$kennung]);
                return $this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]);
            });
        }
        try {
            $frisch = $this->refreshPayment($payment, true);
            if (in_array($frisch['payment_status'], ['starting', 'pending', 'unknown', 'cancel_requested'], true)) {
                $this->sumup->cancel($frisch);
                $test = $this->config->get('sumup', 'mode') === 'mock';
                $this->db->query('UPDATE payments SET payment_status = ?, error_message = ? WHERE id = ?', [
                    $test ? 'cancelled' : 'cancel_requested',
                    $test ? '' : self::ABBRUCH_ANGEFRAGT,
                    $kennung,
                ]);
            }
        } catch (TransportError $fehler) {
            $this->db->query('UPDATE payments SET error_message = ? WHERE id = ?', [$fehler->getMessage(), $kennung]);
        }
        return $this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]);
    }
    /** Nicht erfolgte oder abgebrochene Zahlung einer selbst erzeugten Rechnung, für die noch keine Rechnungsnummer vergeben wurde (Karte/Bar ohne Erfolg). */
    private static function discardable(array $p): bool {
        return in_array($p['payment_status'], ['failed', 'cancelled'], true) && ($p['doc_number'] ?? '') === '' && ($p['t2med_invoice'] ?? null) === null && ($p['storno_at'] ?? null) === null;
    }
    /** Erfolglose Versuche ausblenden (Status „discarded“); die Datensätze bleiben zur Nachvollziehbarkeit erhalten. */
    public function discard(array $visit, string $id): array {
        return $this->db->locked('payment-' . $id, function () use ($visit, $id): array {
            $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
            $this->editable($aktuell);
            $zeile = $this->payment($visit, $id);
            if (!self::discardable($zeile)) throw new Problem('Diese Zahlung kann nicht verworfen werden (Rechnungsnummer vergeben oder noch aktiv).', 409);
            $this->db->query(
                "UPDATE payments SET payment_status = 'discarded' WHERE visit_id = ? AND t2med_invoice IS NULL AND storno_at IS NULL"
                . " AND COALESCE(doc_number, '') = '' AND payment_status IN ('failed', 'cancelled')",
                [$visit['id']]
            );
            return ['discarded' => true];
        });
    }
    public function cancel(array $visit, string $id, string $grund = '', string $wer = '', bool $mitRecht = false): array {
        $grund = self::stornoGrund($grund);
        $abbrechen = function () use ($visit, $id, $grund, $wer, $mitRecht): array {
            $vorher = $this->payment($visit, $id);
            $zeile = $this->cancelPayment($vorher, $grund);
            // Überweisung, deren Geld inzwischen da ist: deutlich ablehnen statt still „bezahlt“ zu zeigen (Karte: Der Stand am Terminal entscheidet, wie bisher).
            if ($zeile['payment_method'] === 'transfer' && $zeile['payment_status'] === 'successful' && $zeile['storno_at'] === null) throw self::istBezahlt($zeile, $mitRecht);
            if ($wer !== '' && $vorher['storno_at'] === null && $zeile['storno_at'] !== null) (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('storno', $wer . ' ' . $id);
            if (($zeile['labor'] ?? '') !== '') $this->labor->melden((string)$zeile['labor']);
            return $this->publicPayment($zeile);
        };
        return $this->db->locked('reader', fn() => $this->db->locked('payment-' . $id, $abbrechen));
    }
    /** Laufende Kartenzahlung eines anderen Besuchs am selben Terminal; nur neutrale Angaben, keine Patientendaten. */
    private function readerPayment(array $visit): ?array {
        $sql = 'SELECT id, amount_cents, reference, payment_status, error_message FROM payments'
            . " WHERE reader_id = ? AND visit_id <> ? AND payment_status IN ('starting', 'pending', 'unknown', 'cancel_requested')";
        return $this->db->one($sql, [$this->terminalKennung(), $visit['id']]);
    }
    /** Fremden Terminalvorgang prüfen oder abbrechen, der die neue Zahlung blockiert. */
    public function readerAction(array $visit, string $id, bool $cancel = false): array {
        $ablauf = function () use ($visit, $id, $cancel): array {
            $aktuell = $this->db->one('SELECT * FROM visits WHERE id=?', [$visit['id']]);
            $this->editable($aktuell);
            $fremd = $this->db->one('SELECT * FROM payments WHERE reader_id = ? AND visit_id <> ? AND id = ?', [$this->terminalKennung(), $visit['id'], $id]);
            if ($fremd === null) throw new Problem('Dieser Terminalvorgang ist nicht verfügbar.', 404);
            // Nur genau den angezeigten Vorgang behandeln, nie einen inzwischen neueren.
            if ($cancel) {
                $fremd = $this->cancelPayment($fremd);
            } else {
                try {
                    $fremd = $this->refreshPayment($fremd);
                } catch (TransportError) {
                    $fremd = $this->db->one('SELECT * FROM payments WHERE id=?', [$id]);
                }
            }
            $stand = $fremd['payment_status'];
            if ($stand === 'successful') {
                $text = 'Die andere Zahlung war bereits erfolgreich. Bitte im zugehörigen Vorgang in der Akte dokumentieren.';
            } elseif ($stand === 'cancelled') {
                $text = 'Der andere Vorgang wurde abgebrochen.';
            } elseif ($stand === 'failed') {
                $text = 'Die andere Zahlung ist nicht erfolgt.';
            } else {
                $text = $fremd['error_message'] ?: 'Am Terminal läuft noch der andere Vorgang.';
            }
            $jetzt = $this->readerPayment($visit);
            if ($jetzt === null) {
                $text .= ' Sie können jetzt die neue Zahlung starten.';
            } elseif ($jetzt['id'] !== $id) {
                $text .= ' Inzwischen ist ein weiterer Vorgang am Terminal aktiv.';
            }
            return ['reader_payment' => $jetzt, 'message' => $text];
        };
        return $this->db->locked('reader', fn() => $this->db->locked('payment-' . $id, $ablauf));
    }
    /**
     * Schreibt die Zahlung in die Akte. War ein früherer Versuch ungeklärt (writing/unknown), wird erst nach Bestätigung
     * ($bestaetigt, „Nein, erneut schreiben“) erneut geschrieben, mit $steht („Ja“) nur abgeschlossen: T2med lässt keine Suche nach vorhandenen Einträgen zu, die Mitarbeiterin sieht selbst nach.
     * $ohneFenster (geldeingang): Der Besuch ist meist längst abgelaufen, niemand könnte den Eintrag wiederholen – scheitert er, gleich mit Hinweis abschließen. Die Sperre der Zahlung hält dann schon der Aufrufer.
     */
    public function document(array $visit, string $id, bool $bestaetigt = false, bool $ohneFenster = false, bool $steht = false): array {
        $schreiben = function () use ($visit, $id, $bestaetigt, $ohneFenster, $steht): array {
            $zeile = $this->payment($visit, $id);
            if ($zeile['doc_status'] === 'written') return $this->publicPayment($zeile);
            if ($zeile['storno_at'] !== null) throw new Problem('Diese Rechnung ist storniert; die Zahlung wird nicht mehr in die Akte geschrieben.', 409);
            if ($zeile['payment_status'] !== 'successful') throw new Problem('Die Zahlung ist noch nicht als erfolgreich bestätigt.', 409);
            // Ohne Aufruf aus T2med (freie Eingabe, gedruckte Rechnung aus dem Eingang) geht es nur über den Device Flow oder – mit Patientennummer –
            // per GDT; ist beides aus oder der Patient unbekannt, gibt es nichts zu schreiben, nur abzuschließen.
            $ohneAkte = self::ohneAkte($visit);
            $ausBuch = self::isManual($visit) && (string)($visit['patient_nummer'] ?? '') !== '' && (string)$visit['patient_birthdate'] !== '';
            if ($ohneAkte && !$this->gdtOhneAuftrag($visit) && !(($visit['patient_id'] === 'inbox' || $ausBuch) && $this->ohneAkteZugang() !== null)) return $this->finish($zeile, 'manuell');
            $ohneFhir = $ohneAkte || self::istGdt($visit);
            $sofort = $ohneFhir || $ohneFenster;      // scheitert der Eintrag, gleich mit Hinweis abschließen statt über die Kasse zu wiederholen
            $echt = $this->config->get('fhir', 'mode') === 'live';
            if ($echt && $zeile['invoice_json']) {
                $rechnung = json_decode($zeile['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
                if ($rechnung['mock']) throw new Problem('Ein Testbeleg darf nicht in eine echte Patientenakte geschrieben werden.', 409);
            }
            $ungeklaert = $zeile['doc_status'] === 'writing' || $zeile['doc_status'] === 'unknown';
            if ($steht) {
                if (!$ungeklaert) throw new Problem('Hier ist nichts mehr zu entscheiden.', 409);
                $this->db->query('UPDATE payments SET akte_weg = ? WHERE id = ?', ['In T2med nachgesehen.', $id]);
                return $this->finish($zeile, 'nachgesehen');
            }
            if ($echt && $ungeklaert && !$bestaetigt) {
                $bitte = \PraxisherzMarke::HINWEIS;
                $this->db->query("UPDATE payments SET doc_status = 'unknown', error_message = ? WHERE id = ?", [$bitte, $id]);
                return $this->publicPayment($this->payment($visit, $id));
            }
            $this->db->query("UPDATE payments SET doc_status = 'writing', error_message = '' WHERE id = ?", [$id]);
            if (!$echt && !$ohneFhir) {
                if ($visit['mock_document_fail']) {
                    if ($sofort) return $this->manuellMitHinweis($zeile, 'Nicht in T2med eingetragen: simulierter Fehler.');
                    $this->db->query("UPDATE payments SET doc_status = 'failed', error_message = 'Simulierter t2med-Fehler. Testfehler ausschalten und erneut klicken.' WHERE id = ?", [$id]);
                    return $this->publicPayment($this->payment($visit, $id));
                }
                $eintrag = json_encode($this->fhir->resource($visit, $zeile), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $this->db->query('INSERT OR IGNORE INTO mock_records(payment_id, resource_json, created_at) VALUES(?, ?, ?)', [$id, $eintrag, time()]);
                return $this->finish($zeile, 'MockObservation/' . $id);
            }
            $ziel = '';
            try {
                $weg = $this->inDieAkte($visit, [['name' => 'Zahlung', 'gdt' => ['text' => (string)($this->fhir->resource($visit, $zeile)['valueString'] ?? '')],
                    'fhir' => self::teil(function ($f, string $kontext, string $token) use ($visit, $zeile, &$ziel): void { $ziel = $this->fhir->write(['context_id' => $kontext] + $visit, $zeile, $token); })]],
                    'Zahlung', fn(): string => \PraxisherzGdt::platzHier(Suite::modul()));
            } catch (\PraxisherzUnklar $fehler) {
                if ($sofort) return $this->manuellMitHinweis($zeile, 'Eintrag in T2med ungeklärt: ' . $fehler->getMessage() . ' Bitte in der Akte nachsehen und nur wenn nötig von Hand dokumentieren.');
                $this->db->query("UPDATE payments SET doc_status = 'unknown', error_message = ? WHERE id = ?", [$fehler->getMessage(), $id]);
                return $this->publicPayment($this->payment($visit, $id));
            } catch (\RuntimeException | \InvalidArgumentException $fehler) {
                if ($sofort) return $this->manuellMitHinweis($zeile, 'Nicht in T2med eingetragen: ' . $fehler->getMessage() . ' Bitte die Zahlung in der Akte von Hand dokumentieren.');
                $this->db->query("UPDATE payments SET doc_status = 'failed', error_message = ? WHERE id = ?", [$fehler->getMessage(), $id]);
                return $this->publicPayment($this->payment($visit, $id));
            }
            $this->db->query('UPDATE payments SET akte_weg = ? WHERE id = ?', [mb_substr($weg['text'], 0, 400), $id]);
            return $this->finish($zeile, $weg['weg'] === 'gdt' ? 'gdt' : $ziel);
        };
        return $ohneFenster ? $schreiben() : $this->db->locked('payment-' . $id, $schreiben);
    }

    /**
     * In die Akte dieses Besuchs über die Kette der Basis (\PraxisherzRueckweg): Aufruf aus T2med, sonst Device Flow, sonst GDT. $visit darf
     * abgelaufen sein. $platz liefert den PC für die GDT-Datei oder wirft (nie an einen beliebigen Agent, Wunsch des Nutzers 16.12.2026).
     * $marke hält fest, was schon steht (Dokumente aus Signatur; die Zahlung selbst merkt es in doc_status).
     */
    private function inDieAkte(array $visit, array $teile, string $titel, \Closure $platz, ?\PraxisherzMarke $marke = null): array {
        $ohne = self::ohneAkte($visit);
        $gdt = self::istGdt($visit);
        [$vor, $nach] = self::namensTeile((string)$visit['patient_name'])[0] ?? ['', (string)$visit['patient_name']];
        $token = $ohne || $gdt || (string)$visit['oauth_cipher'] === '' ? '' : $this->decrypt((string)$visit['oauth_cipher']);
        // Patient für den Device Flow: gedruckte Rechnung nach Name und Geburtsdatum (mit eigener Prüfung), Aufruf aus T2med über die T2med-ID, sonst Patientennummer.
        $suche = function (array $zugang, array $patient) use ($visit, $ohne, $gdt): array {
            return ['kontext' => match (true) {
                $visit['patient_id'] === 'inbox' => $this->inboxKontext($visit, $zugang),
                $ohne || $gdt => $this->buchKontext($visit, $zugang),
                default => $this->kontextHolen($zugang, ['pid' => $patient['pid'], 'nummer' => $patient['nummer'], 'geburtsdatum' => $patient['geburtsdatum']]),
            }, 'patient' => []];
        };
        return \PraxisherzRueckweg::ablegen(Suite::modul(), [
            'kontext' => $ohne ? '' : (string)$visit['context_id'], 'token' => $token, 'bis' => (int)$visit['expires_at'],
            'patient' => ['pid' => $ohne || $gdt ? '' : (string)$visit['patient_id'], 'nummer' => (string)($visit['patient_nummer'] ?? ''), 'nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => (string)$visit['patient_birthdate']],
            'fhir' => new class($suche) {
                public function __construct(private \Closure $suche) {}
                public function kontextOhneAkte(array $zugang, array $patient): array { return ($this->suche)($zugang, $patient); }
            },
            'teile' => $teile, 'daten' => $this->config->get('app', 'state_dir'), 'aktion' => 'kasse', 'titel' => $titel, 'platz' => $platz,
            'abgelaufen' => 'Der Zugang aus T2med ist abgelaufen (höchstens 4 Stunden).',
        ] + ($marke !== null ? ['marke' => $marke] : []) + ($this->zugangOhneAkte !== null ? ['zugang' => fn() => $this->ohneAkteZugang()] : []));
    }

    /** Schreibvorgang des FHIR-Clients der Kasse für die Kette: „ungeklärt“ und „sicher nicht geschrieben“ in den Ausnahmen der Basis. */
    private static function teil(\Closure $schreiben): \Closure {
        return static function ($f, string $kontext, string $token) use ($schreiben): void {
            try { $schreiben($f, $kontext, $token); }
            catch (TransportError $e) {
                if ($e->ambiguous) throw new \PraxisherzUnklar($e->getMessage(), $e->http);
                throw new \RuntimeException($e->getMessage(), $e->http ?: (str_contains($e->getMessage(), '(cURL') ? \PraxisherzFhir::KEINE_VERBINDUNG : 0));
            }
        };
    }

    /** Abschluss ohne Akteneintrag mit Hinweis an die Mitarbeiterin (Zahlung selbst ist erfolgt). */
    private function manuellMitHinweis(array $zeile, string $hinweis): array {
        $this->finish($zeile, 'manuell');
        $this->db->query('UPDATE payments SET error_message = ? WHERE id = ?', [mb_substr($hinweis, 0, 400), $zeile['id']]);
        return $this->publicPayment($this->db->one('SELECT * FROM payments WHERE id=?', [$zeile['id']]));
    }

    /**
     * Anmeldung ohne Aufruf aus der Akte (Device Flow der Basis) für gedruckte Rechnungen und Patienten aus dem Verzeichnis: nur im
     * Live-Betrieb und wenn die Basis der Kasse einen gültigen Zugang gibt (Einrichtung → T2med → Zugang je Modul); sonst null.
     */
    private function ohneAkteZugang(): ?array {
        if ($this->config->get('fhir', 'mode') !== 'live') return null;
        if ($this->zugangOhneAkte !== null) return ($this->zugangOhneAkte)();
        try {
            return Suite::modul()->t2medZugang(60);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Warum eine Zahlung ohne Aufruf aus T2med nicht in die Akte kommt: '' (kommt hinein oder gibt es nicht) | anmeldung (eingeschaltet, Anmeldung bei
     * T2med fehlt; für alle) | zugang (nicht eingeschaltet; nur Admins, die es ändern können). app.js zeigt dazu den Link zur Einstellung.
     */
    private function akteHinweis(array $visit): string {
        if ($this->config->get('fhir', 'mode') !== 'live' || self::istGdt($visit) || $this->gdtOhneAuftrag($visit)) return '';
        if ($visit['patient_id'] !== 'inbox' && !(self::isManual($visit) && (string)($visit['patient_nummer'] ?? '') !== '')) return '';
        if ($this->ohneAkteZugang() !== null) return '';
        if (Suite::ohneAufruf() !== 'aus') return 'anmeldung';
        try { return !Suite::gdt() && Suite::isAdmin() ? 'zugang' : ''; } catch (\RuntimeException) { return ''; }
    }

    /**
     * Kontext für den Patienten einer gedruckten Rechnung: kennt die Kasse ihn aus einem früheren Aufruf aus T2med (gleicher Name und
     * Geburtsdatum, genau eine T2med-ID), wird er über diese ID gelesen; sonst Suche nach Name und Geburtsdatum. In beiden Fällen muss
     * der Name in T2med zum Namen auf der Rechnung passen (T2medInvoice::matches) und genau ein Patient übrig bleiben.
     */
    private function inboxKontext(array $visit, array $zugang): string {
        $name = (string)$visit['patient_name'];
        $geb = (string)$visit['patient_birthdate'];
        if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) throw new \RuntimeException('Auf der Rechnung fehlen Name oder Geburtsdatum.');
        $pruefen = static fn(array $p): bool => T2medInvoice::matches(['patient_name' => $name, 'patient_birthdate' => $geb], (string)$p['name'], (string)$p['geburtsdatum']);
        $pid = $this->bekanntePid($name, $geb);
        $versuche = $pid !== '' ? [['pid' => $pid]] : array_map(static fn(array $t): array => ['vorname' => $t[0], 'nachname' => $t[1]], self::namensTeile($name));
        if (!$versuche) throw new \RuntimeException('Der Name auf der Rechnung lässt sich nicht in Vor- und Nachname teilen.');
        $letzter = null;
        foreach ($versuche as $v) {
            try {
                return $this->kontextHolen($zugang, $v + ['geburtsdatum' => $geb, 'pruefen' => $pruefen]);
            } catch (\RuntimeException $e) {
                $letzter = $e;
                if (!str_contains($e->getMessage(), 'keinen Patienten')) throw $e;   // nur bei „nicht gefunden“ die andere Namensteilung versuchen
            }
        }
        throw $letzter;
    }

    /**
     * Kontext für die freie Eingabe mit Patient aus dem Telefonbuch: Suche nach Name und Geburtsdatum, es zählt nur der eine Treffer
     * mit derselben Patientennummer (PraxisherzFhir::kontextOhneAkte prüft beides).
     */
    private function buchKontext(array $visit, array $zugang): string {
        $versuche = self::namensTeile((string)$visit['patient_name']);
        if (!$versuche) throw new \RuntimeException('Der Name lässt sich nicht in Vor- und Nachname teilen.');
        $letzter = null;
        foreach ($versuche as [$vor, $nach]) {
            try {
                return $this->kontextHolen($zugang, ['vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => (string)$visit['patient_birthdate'], 'nummer' => (string)$visit['patient_nummer']]);
            } catch (\RuntimeException $e) {
                $letzter = $e;
                if (!str_contains($e->getMessage(), 'keinen Patienten')) throw $e;
            }
        }
        throw $letzter;
    }

    private function kontextHolen(array $zugang, array $patient): string {
        if ($this->kontextOhneAkte !== null) return ($this->kontextOhneAkte)($zugang, $patient);
        $v = ['base_url' => (string)$this->config->get('fhir', 'base_url'), 'api_key' => (string)$this->config->get('fhir', 'api_key', ''),
            'launch_urls' => (array)$this->config->get('fhir', 'launch_urls', []), 'pin' => (bool)$this->config->get('fhir', 'pin_certificate', false)];
        return (new \PraxisherzFhir($v, (string)$this->config->get('fhir', 'ca_file', '')))->kontextOhneAkte($zugang, $patient)['kontext'];
    }

    /** T2med-ID aus früheren Aufrufen aus T2med mit demselben Namen und Geburtsdatum, nur wenn es genau eine gibt; sonst ''. */
    private function bekanntePid(string $name, string $geb): string {
        $ids = [];
        $zeilen = $this->db->query("SELECT patient_id, patient_name, patient_birthdate FROM visits WHERE patient_birthdate=? AND patient_id NOT IN ('manual','inbox') AND context_id NOT LIKE 'manual-%' AND context_id NOT LIKE 'inbox-%' ORDER BY created_at DESC LIMIT 200", [$geb])->fetchAll();
        foreach ($zeilen as $z) {
            if (T2medInvoice::matches(['patient_name' => $name, 'patient_birthdate' => $geb], (string)$z['patient_name'], (string)$z['patient_birthdate'])
                && preg_match('/^[A-Za-z0-9._-]{1,64}$/D', (string)$z['patient_id'])) $ids[$z['patient_id']] = true;
        }
        return count($ids) === 1 ? (string)array_key_first($ids) : '';
    }

    /** Mögliche Teilungen „Vorname Nachname“ eines Rechnungsnamens (Titel wie „Dr.“ entfallen): letzter Teil als Nachname, sonst erster als Vorname. */
    public static function namensTeile(string $name): array {
        $w = array_values(array_filter(preg_split('/[\s,]+/u', trim($name)) ?: [], static fn(string $t): bool => $t !== '' && !str_ends_with($t, '.')));
        if (count($w) < 2) return [];
        $out = [[implode(' ', array_slice($w, 0, -1)), $w[count($w) - 1]]];
        if (count($w) > 2) $out[] = [$w[0], implode(' ', array_slice($w, 1))];
        return $out;
    }

    /** Abschluss nach dem Akteneintrag: Vorgang schließen, Rechnung ablegen und drucken, Original-PDF freigeben. */
    private function finish(array $payment, string $resource): array {
        $kennung = $payment['id'];
        $this->db->transaction(function () use ($payment, $resource, $kennung): void {
            $jetzt = time();
            $this->db->query("UPDATE payments SET doc_status = 'written', fhir_written_at = ?, fhir_resource_id = ?, error_message = '' WHERE id = ?", [$jetzt, $resource, $kennung]);
            // Wartet noch ein Dokument in Signatur, bleibt der T2med-Zugang bis zu seinem Ablauf (4 Stunden) erhalten,
            // damit das unterschriebene PDF danach noch in die Akte kommt.
            $this->db->query("UPDATE visits SET completed_at = ?, oauth_cipher = CASE WHEN signatur_offen = 1 THEN oauth_cipher ELSE '' END WHERE id = ?", [$jetzt, $payment['visit_id']]);
        });
        // Ablage spätestens jetzt; Fehler dabei halten den Abschluss nicht auf.
        $this->exportPayment($this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]));
        $this->amPlatz($kennung, fn() => $this->autoPrint($kennung));
        if (!empty($payment['inbox_id'])) $this->releaseInboxPdf($payment['inbox_id']);
        return $this->publicPayment($this->db->one('SELECT * FROM payments WHERE id=?', [$kennung]));
    }
    /** Nur im Testmodus: Zahlungsergebnis oder einen Fehler beim Akteneintrag nachstellen. */
    public function mock(array $visit, array $input): void {
        if ($this->config->get('sumup', 'mode') !== 'mock') throw new Problem('Testmodus ist deaktiviert.', 403);
        $this->editable($visit);
        if (array_key_exists('document_fail', $input)) {
            $schalter = $input['document_fail'];
            if (!is_bool($schalter)) throw new Problem('Ungültige Testoption.');
            $this->db->query('UPDATE visits SET mock_document_fail = ? WHERE id = ?', [$schalter ? 1 : 0, $visit['id']]);
            return;
        }
        $id = self::string($input, 'payment_id', 32);
        $ergebnis = self::string($input, 'status', 20);
        if (!in_array($ergebnis, ['successful', 'failed', 'cancelled'], true)) throw new Problem('Ungültiger Teststatus.');
        $this->db->locked('payment-' . $id, function () use ($visit, $id, $ergebnis): void {
            $zeile = $this->payment($visit, $id);
            if (!in_array($zeile['payment_status'], ['starting', 'pending', 'unknown', 'cancel_requested'], true)) throw new Problem('Testzahlung ist bereits abgeschlossen.', 409);
            $erfolg = $ergebnis === 'successful';
            $this->db->transaction(function () use ($ergebnis, $erfolg, $id): void {
                $this->db->query(
                    "UPDATE payments SET payment_status = ?, paid_at = ?, transaction_id = ?, error_message = '' WHERE id = ?",
                    [$ergebnis, $erfolg ? $this->jetzt() : null, $erfolg ? 'TEST-' . $id : null, $id]
                );
                if ($erfolg) $this->numberIssued($id);
            });
            if ($erfolg) $this->kartenQuittung($id);
        });
    }
    // --- Rechnung automatisch drucken ----------------------------------------------------
    /**
     * Ablauf an der Kasse (Einstellungen → Zahlungsart und Ablauf, Was gedruckt wird): T2med-Rechnung drucken (immer|bezahlt|nie), eigene Rechnungen
     * (nie|office|receipt), vorgewählte Zahlungsart (card|cash), nach der Zahlung (stehen|15|sofort).
     */
    public function ablauf(): array {
        $c = $this->config;
        return ['rechnung' => (string)$c->get('ablauf', 'rechnung', 'immer'), 'eigene' => (string)$c->get('ablauf', 'eigene', 'nie'),
            'zahlart' => (string)$c->get('ablauf', 'zahlart', 'card'), 'weiter' => (string)$c->get('ablauf', 'weiter', '15')];
    }
    /**
     * Druck, der von selbst kommt, an den Druckern des PCs, an dem diese Zahlung begonnen hat – egal, welcher PC oder Dienst ihn anstößt.
     * Ein Klick auf „drucken“ läuft nicht hierüber: Er druckt an dem PC, an dem geklickt wird.
     */
    private function amPlatz(string $paymentId, \Closure $drucken): mixed {
        $d = Suite::druckerAn((string)($this->db->one('SELECT druck_platz FROM payments WHERE id=?', [$paymentId])['druck_platz'] ?? ''));
        [$bon, $a4] = [$this->printer, $this->office];
        if ($d['bon'] !== '') $this->printer = $bon->an($d['bon'], $d['breite']);
        if ($d['buero'] !== '') $this->office = $a4->an($d['buero']);
        try { return $drucken(); } finally { [$this->printer, $this->office] = [$bon, $a4]; }
    }

    /** Verfügbare Drucker und was davon nach der Zahlung gedruckt wird. */
    public function printSettings(): array {
        $office = $this->office->enabled(); $receipt = (bool)$this->config->get('printing', 'enabled', false);
        $ablauf = $this->ablauf();
        $target = $ablauf['eigene'] === 'nie' ? ($receipt ? 'receipt' : 'office') : $ablauf['eigene'];
        $model = $this->config->get('printing', 'model', 'tm-m10');
        return ['office' => $office, 'receipt' => $receipt, 'auto_print' => $ablauf['eigene'] !== 'nie' && ($target === 'office' ? $office : $receipt),
            'app_target' => $target, 'office_label' => $office ? 'Praxisdrucker „' . $this->office->label() . '“' : '',
            'receipt_label' => $receipt ? (Suite::amDrucker('bon') !== '' ? 'Bondrucker „' . $this->printer->label() . '“' : (Config::PRINTER_MODELS[$model]['label'] ?? 'Bondrucker')) : '',
            // Zusatz für die Titel der Knöpfe an diesem PC (nur bei mehreren Druckern)
            'office_am' => $office ? Suite::amDrucker('buero') : '', 'receipt_am' => $receipt ? Suite::amDrucker('bon') : '',
            't2med_possible' => $office, 't2med_auto' => $office && $ablauf['rechnung'] !== 'nie', 't2med_spaeter' => $office && $ablauf['rechnung'] === 'immer',
            'app_possible' => $this->config->practiceReady() && ($target === 'office' ? $office : $receipt)];
    }
    /** Ziel für diese Zahlung: T2med-Rechnung immer Praxisdrucker, App-Rechnung laut Einstellung. */
    private function printTarget(array $payment): ?string {
        $settings = $this->printSettings();
        if (!empty($payment['inbox_id'])) return $settings['office'] ? 'office' : null;
        if (empty($payment['invoice_json'])) return null;   // ohne lokale Rechnung nur der SumUp-Beleg
        return $settings[$settings['app_target']] ? $settings['app_target'] : null;
    }
    /** Warum printTarget keinen Drucker kennt: keine eigene Rechnung, oder der Schalter in den Einstellungen der Kasse ist aus. */
    private function druckerAus(array $payment): string {
        if (empty($payment['inbox_id']) && empty($payment['invoice_json'])) return 'Zu dieser Zahlung gibt es keine Rechnung, nur den Beleg.';
        $drucker = empty($payment['inbox_id']) && $this->printSettings()['app_target'] === 'receipt' ? 'Bondrucker' : 'Praxisdrucker';
        return "Kein passender Drucker eingeschaltet (Einstellungen → $drucker).";
    }
    /** Schalter „Danach drucken“ der Kassenansicht: '' = nach Einstellung, sonst ja | nein. */
    private static function druckWunsch(array $input): string {
        $w = $input['druck_danach'] ?? '';
        return is_string($w) && in_array($w, ['ja', 'nein'], true) ? $w : '';
    }
    /** Rechnungsdruck dieser Zahlung nach der Einstellung der Praxis merken. */
    private function markAutoPrint(string $paymentId, array $input): void {
        $payment = $this->db->one('SELECT * FROM payments WHERE id=?', [$paymentId]);
        // Nur die Einstellung der Praxis (Einstellungen → Was gedruckt wird); die Kasse fragt bei der Zahlung nicht mehr.
        $druck = $this->printSettings();
        $wanted = !empty($payment['inbox_id']) ? $druck['t2med_auto'] : $druck['auto_print'];
        // T2med-Rechnung: Der Schalter „Danach“ an der Rechnung geht vor (ja | nein). Schon vorher gedruckt ⇒ autoPrint druckt nie erneut.
        $wunsch = !empty($payment['inbox_id']) ? self::druckWunsch($input) : '';
        if ($wunsch !== '') $wanted = $wunsch === 'ja';
        if (($payment['labor'] ?? '') !== '' && $payment['payment_status'] === 'transfer_open') $wanted = true;
        $this->db->query('UPDATE payments SET auto_print=? WHERE id=?', [$wanted && $this->printTarget($payment) ? 1 : 0, $paymentId]);
    }
    /** Druckt die Rechnung höchstens einmal von selbst (oder erneut mit $again); Fehler werden gespeichert, nicht geworfen. */
    private function autoPrint(string $paymentId, bool $again = false): void {
        $this->db->locked('invoice-print-' . $paymentId, function () use ($paymentId, $again): void {
            $zeile = $this->db->one('SELECT * FROM payments WHERE id=?', [$paymentId]);
            if ($zeile === null || !$zeile['auto_print'] || !self::druckbar($zeile)) return;
            $eingang = empty($zeile['inbox_id']) ? null : $zeile['inbox_id'];
            if (!$again) {
                if ($zeile['print_status'] === 'done' || $zeile['print_status'] === 'simulated') return;
                // Unter „Später (Überweisung)“ schon ausgedruckte T2med-Rechnung nicht doppelt drucken.
                $vorher = $eingang !== null ? $this->db->one('SELECT printed_at FROM invoice_inbox WHERE id=?', [$eingang]) : null;
                if (($vorher['printed_at'] ?? null) !== null) {
                    $um = (new \DateTimeImmutable('@' . (int)$vorher['printed_at']))->setTimezone(new \DateTimeZone($this->config->get('app', 'timezone')))->format('H:i');
                    $this->druckStand($paymentId, 'done', self::VORHER . ' ' . $um . ' Uhr');
                    return;
                }
            }
            try {
                $ziel = $this->printTarget($zeile);
                if ($ziel === null) throw new Problem($this->druckerAus($zeile), 409);
                $einstellung = $this->printSettings();
                $name = $einstellung[$ziel . '_label'];
                $dokument = null;
                $bon = null;
                if ($ziel !== 'office') {
                    $bon = $this->printer->prepare($this->receiptSource($zeile));
                } elseif ($eingang !== null) {
                    $dokument = RechnungPdf::lesen($this->db, (string)$eingang) ?? throw new Problem('Original-PDF liegt nicht mehr vor. Bitte die Rechnung in T2med drucken.', 409);
                } else {
                    $dokument = ReceiptPdf::convert(InvoiceReceipt::a4($this->receiptSource($zeile)));
                }
                if ($this->config->get('sumup', 'mode') === 'live') {
                    $info = $name;
                    if ($ziel === 'office') $info .= ', Auftrag ' . $this->office->send($dokument, 'Rechnung ' . ($zeile['t2med_invoice'] ?: $zeile['transaction_id']));
                    // Bondrucker: wie beim Knopf „Beleg drucken“ einer nach dem anderen.
                    if ($bon !== null) $this->db->locked('receipt-print', fn() => $this->printer->send($bon));
                    $this->druckStand($paymentId, 'done', $info);
                } else {
                    // Testmodus: alles vorbereiten, aber nichts senden.
                    $this->druckStand($paymentId, 'simulated', 'Test: ' . $name);
                }
            } catch (Problem $fehler) {
                error_log('praxisherz-kasse: Rechnungsdruck: ' . $fehler->getMessage());
                $this->db->query("UPDATE payments SET print_status = 'failed', print_error = ? WHERE id = ?", [$fehler->getMessage(), $paymentId]);
            }
            if ($eingang !== null) $this->releaseInboxPdf($eingang);
        });
    }

    /** Gedruckt wird nach der Zahlung; die Rechnung über Zusatzwerte zur Blutabnahme auch, solange die Überweisung aussteht. */
    private static function druckbar(array $p): bool { return $p['payment_status'] === 'successful' || ($p['payment_status'] === 'transfer_open' && ($p['labor'] ?? '') !== ''); }
    /** Anfang des Druckvermerks, wenn die Rechnung schon vor der Zahlung gedruckt wurde (app.js erkennt ihn an `vorher`). */
    private const VORHER = 'Schon vor der Zahlung gedruckt um';
    private function druckStand(string $paymentId, string $stand, string $info): void {
        $this->db->query("UPDATE payments SET print_status = ?, print_error = '', print_info = ? WHERE id = ?", [$stand, $info, $paymentId]);
    }
    /** Nach erfolgreicher Zahlung: automatisch bzw. auf Wunsch erneut drucken. */
    public function invoicePrint(array $visit, array $input): array {
        $payment = $this->payment($visit, self::string($input, 'payment_id', 32));
        if (!self::druckbar($payment)) throw new Problem('Drucken erst nach erfolgreicher Zahlung.', 409);
        if (!$this->printTarget($payment)) throw new Problem($this->druckerAus($payment), 409);
        $again = ($input['again'] ?? false) === true;
        if (!$payment['auto_print']) { $this->db->query('UPDATE payments SET auto_print=1 WHERE id=?', [$payment['id']]); $again = true; }
        $this->autoPrint($payment['id'], $again);
        return $this->publicPayment($this->payment($visit, $payment['id']));
    }
    private function printState(array $p): ?array {
        $target = $this->printTarget($p);
        // „Rechnung drucken“ bei Zusatzwerten: Ohne Drucker steht das da, statt still nichts zu tun
        if (empty($p['auto_print']) && ($p['labor'] ?? '') !== '' && $p['payment_status'] === 'transfer_open' && $target === null) return ['status' => 'aus', 'error' => $this->druckerAus($p), 'info' => '', 'vorher' => false, 'target' => null, 'label' => ''];
        if (empty($p['auto_print'])) return null;
        return ['status' => ($p['print_status'] ?? '') ?: 'pending', 'error' => $p['print_error'] ?? '', 'info' => $p['print_info'] ?? '',
            'vorher' => str_starts_with((string)($p['print_info'] ?? ''), self::VORHER),
            'target' => $target, 'label' => $target ? $this->printSettings()[$target . '_label'] : ''];
    }
    /** Original-PDF löschen, sobald Ablage und Druck erledigt sind (bzw. nicht vorgesehen). */
    private function releaseInboxPdf(string $inboxId): void {
        $row = $this->db->one('SELECT export_status, received_at FROM invoice_inbox WHERE id=?', [$inboxId]);
        // Zum Nachdruck bleibt die PDF bis zum Ende der Frist des Eingangs; danach räumt purgeInbox() auf.
        if ($row && (int)$row['received_at'] >= time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400) return;
        // Bis zum Abschluss (Akteneintrag) bleibt die PDF für Nachdrucke erhalten.
        $paid = $this->db->one("SELECT p.auto_print,p.print_status FROM payments p JOIN visits v ON v.id=p.visit_id WHERE p.inbox_id=? AND p.payment_status='successful' AND v.completed_at IS NOT NULL LIMIT 1", [$inboxId]);
        if (!$row || !$paid) return;
        $exportDone = !$this->export->enabled() || $row['export_status'] === 'done';
        $printDone = !$paid['auto_print'] || in_array($paid['print_status'], ['done', 'simulated'], true);
        // Für DATEV bzw. Lexware Office mit PDF bleibt die Rechnung bis zur Übertragung (höchstens 100 Tage).
        if ($exportDone && $printDone && !$this->buchhaltung()->pdfGebraucht($inboxId, time())) {
            $this->db->query('UPDATE invoice_inbox SET pdf=NULL WHERE id=?', [$inboxId]);
            RechnungPdf::weg($this->db, $inboxId);
        }
    }
    /** Felder einer Zahlung, die der Browser sehen darf (keine Patientendaten außer dem Nötigsten). */
    private function publicPayment(array $p): array {
        $sichtbar = ['id', 'amount_cents', 'currency', 'reference', 'payment_status', 'doc_status', 'paid_at', 'error_message', 'akte_weg'];
        $ergebnis = array_intersect_key($p, array_flip($sichtbar));
        $art = $p['payment_method'] ?? 'card';
        $eigene = !empty($p['invoice_json']);
        // Eigene Rechnung: Nummer, sobald sie ausgestellt ist (Überweisung schon vor der Zahlung).
        $nummer = $eigene && ($p['doc_number'] ?? '') !== '' ? $p['doc_number'] : ($eigene && $p['payment_status'] === 'successful' ? $p['transaction_id'] : null);
        $storno = $p['storno_at'] !== null ? $this->db->one('SELECT id, number FROM stornos WHERE payment_id=? ORDER BY created_at DESC LIMIT 1', [$p['id']]) : null;
        // Erfolglose oder laufende Zahlung, während die Rechnung schon als Überweisung beim Patienten ist: Sie bleibt offen, bis anders bezahlt ist.
        $offen = $eigene && in_array($p['payment_status'], ['starting', 'pending', 'unknown', 'cancel_requested', 'failed', 'cancelled'], true) ? ($this->offeneRechnungen($p['visit_id'], $p['id'])[0]['doc_number'] ?? '') : '';
        $ueberweisung = null;
        if ($art === 'transfer' && $p['payment_status'] === 'transfer_open' && $this->bank->ready()) {
            $ueberweisung = $this->bank->info((int)$p['amount_cents'], self::zweckNummer($p));
        }
        $ergebnis['method'] = $art;
        $ergebnis['local_receipt'] = $eigene;
        $ergebnis['invoice_number'] = $nummer;
        $ergebnis['invoice_date'] = $eigene && ($p['issued_at'] ?? null) !== null ? $this->rechnungstag($p) : null;
        $ergebnis['storno'] = $storno;
        $ergebnis['offene_rechnung'] = $offen !== '' ? $offen : null;
        $ergebnis['transfer'] = $ueberweisung;
        $ergebnis['invoice_id'] = $p['inbox_id'] ?? null;
        $ergebnis['t2med_invoice'] = $p['t2med_invoice'] ?? null;
        $ergebnis['discardable'] = self::discardable($p);
        $ergebnis['invoice_export'] = $this->exportState($p);
        $ergebnis['invoice_print'] = $this->printState($p);
        // Von selbst gedruckter Beleg (Quittung nach Karte bzw. Bar), für die Liste nach der Zahlung.
        $ergebnis['beleg_auto'] = $this->db->one('SELECT status FROM receipt_prints WHERE request_id = ?', ['quittung-' . $p['id']])['status'] ?? null;
        // Bei mehreren Bondruckern: der des PCs, an dem die Zahlung begann – dort liegt der Beleg, auch wenn ein anderer PC die Zahlung ansieht.
        $ergebnis['beleg_am'] = $ergebnis['beleg_auto'] !== null && Suite::amDrucker('bon') !== '' ? 'Bondrucker „' . Suite::druckerAn((string)($p['druck_platz'] ?? ''))['bon'] . '“' : '';
        return $ergebnis;
    }
    private function exportState(array $p): ?array {
        if (!$this->export->enabled()) return null;
        if (!empty($p['inbox_id'])) $row = $this->db->one('SELECT export_status,export_error,export_path FROM invoice_inbox WHERE id=?', [$p['inbox_id']]);
        elseif (!empty($p['invoice_json']) && $this->export->appInvoices()) $row = $p;
        else return null;
        return $row ? ['status' => ($row['export_status'] ?? '') ?: 'pending', 'error' => $row['export_error'] ?? '', 'path' => $row['export_path'] ?? ''] : null;
    }
}
