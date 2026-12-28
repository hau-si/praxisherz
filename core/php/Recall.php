<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Recall (Praxis → Recall): Patienten an einen Termin erinnern. Plan und Regeln: docs/PLAN-RECALL.md.
 *
 * Wer woran erinnert wird, sagt etwas über die Gesundheit aus: eigene Datei recall.sqlite im Ordner der Basis (0600), die kein Modul lesen kann.
 * Patienten stehen darin nur mit der Kennung (rid) aus dem Verzeichnis; Name, Kontakt und Einwilligung kommen immer frisch von dort.
 *
 * Ablauf: Eintrag „offen“ → Klick auf „schicken“ → „warte“ (Warteliste) → der Dienst praxisherz-recall gibt jede Minute so viele Nachrichten an den
 * Nachrichten-Ausgang, wie die Grenzen erlauben („unterwegs“) → „gesendet“ → „erledigt“. Ohne „ja“ bei „Erinnerungen“ geht nie etwas hinaus; geprüft
 * wird beim Einreihen und noch einmal beim Übergeben. Mehrere Anlässe eines Patienten = eine Nachricht.
 *
 * Der Text nennt den Anlass nur, wenn dort etwas unter „So steht es in der Nachricht“ steht ({{anlass}}, Wunsch des Nutzers 23.12.2026); der Name des
 * Patienten steht nie darin, und der Betreff bleibt neutral.
 *
 * „faellig“ ist der Termin; fällig wird der Eintrag um den Vorlauf seines Anlasses (Wochen) früher. „zusatz“ = Untersuchungsart aus Sono, damit Bauch
 * und Schilddrüse nebeneinander stehen; „quelle“ = Kennung der Untersuchung, „stichtag“ = ihr Tag (sonoMeldungen). Aus Dokumente kommen Kontrollen, die
 * jemand an einem Arztbrief selbst vorgemerkt hat (briefMeldungen): quelle und zusatz „brief:<Kennung>“, jede steht für sich.
 *
 * Eigener Abstand je Eintrag („abstand“): <n>j = jedes n-te Kalenderjahr, fällig am 1. Januar; <n>m = n Monate; einmal = kein nächster Termin; leer = wie der
 * Anlass. „abstand_von“: hzv | kv (Modul Auswertung) | hand; „letzte“ = letzte Untersuchung (JJJJ-MM-TT oder JJJJ-MM),
 * nach einem Termin aus dem Kalender dessen Tag. „untersucht“ am erledigten Eintrag: der Tag, ab dem der nächste zählt (Termin, sonst Tag des Abhakens). Welcher Vertrag gilt, weiß die Basis nicht.
 */
final class Recall {
    use RecallAblauf;          // von selbst, zweite Erinnerung, unzustellbar, Termin, Vorschläge

    private const FASSUNG = 7;
    public const ARTEN = ['monat' => 'Jedes Jahr in einem Monat', 'jahre' => 'Wiederkehrend nach Kalenderjahren', 'abstand' => 'Wiederkehrend nach Monaten', 'einmalig' => 'Einmalig', 'eintrag' => 'Termin je Patient'];
    public const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    public const SYMBOLE = ['glocke', 'spritze', 'checkliste', 'sono-abdomen', 'sono-aorta', 'herz', 'lunge', 'tropfen', 'kalender', 'person'];
    public const MAX_ANLAESSE = 40;
    public const KUERZLICH = 60;            // Tage: So lange wird dieselbe Person beim Einlesen nicht noch einmal für denselben Anlass vorgemerkt
    public const BK_FRISCH = 900;           // Sekunden: So alt darf die letzte Meldung des Briefkastens vor einem Versand sein
    public const FEHLER_HALT = 3;           // so viele Fehlschläge nacheinander halten die Warteliste an
    public const JE_STUNDE_MAX = 60;
    public const JE_TAG_MAX = 1500;
    public const VORGABE = ['je_stunde' => 20, 'je_tag' => 200, 'von' => 8, 'bis' => 19, 'stunden' => 3, 'termin' => '',
        'betreff' => 'Erinnerung von Ihrer Praxis',
        'mail' => "Guten Tag,\n\nwir möchten Sie an einen Termin in unserer Praxis erinnern.\nWorum es geht: {{anlass}}\nBitte melden Sie sich bei uns.\n\nTelefon: {{praxis_telefon}}\nOnline buchen: {{termin}}\nBitte vorher ausfüllen: {{fragebogen}}\n\n{{signatur}}\n\nKeine Erinnerungen mehr? Ein Klick genügt:\n{{abbestellen}}",
        'sms' => "{{praxis}}: Wir möchten Sie an einen Termin in unserer Praxis erinnern.\nWorum es geht: {{anlass}}\nTel. {{praxis_telefon}}\nOnline: {{termin}}\nBitte vorher ausfüllen: {{fragebogen}}\nKeine Erinnerungen mehr: {{abbestellen}}"];
    /** Mit dem Link zum Fragebogen ist die mitgelieferte SMS meist zu lang; dann geht dieser Text hinaus. Einen eigenen Text der Praxis ersetzt er nie. */
    public const SMS_BOGEN = "{{praxis}}: Es ist Zeit für Ihren Kontrolltermin.\nTermin wählen: {{termin}}\nBitte vorher ausfüllen: {{fragebogen}}\nKeine Erinnerungen mehr: {{abbestellen}}";
    public const PLATZHALTER = ['anlass', 'praxis', 'praxis_telefon', 'termin', 'fragebogen', 'signatur', 'abbestellen'];
    public const SMS_MAX = 320;
    private const LINK_PROBE = 'https://xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';          // so lang wird der Link höchstens
    private const MUSTER = [['Grippeimpfung', 'spritze', 'monat', 10, 0], ['Gesundheitsuntersuchung', 'checkliste', 'jahre', 0, 3], ['Sono-Kontrolle', 'sono-abdomen', 'eintrag', 0, 0],
        ['Aortenscreening', 'sono-aorta', 'einmalig', 0, 0], ['Impfung auffrischen', 'spritze', 'abstand', 0, 120]];

    public const JAHRE_MAX = 20;
    /** Reihenfolge der Warteliste je Patient (Tabelle posten x): Wer am längsten wartet, zuerst */
    private const DRAN_ZUERST = "MIN(x.faellig), MIN(CASE x.letzte WHEN '' THEN '9' ELSE x.letzte END), MIN(x.id)";
    public const ABSTAND = '/^(?:(?:[1-9]|1\d|20)j|(?:[1-9]\d?|1\d\d|2[0-3]\d|240)m|einmal)$/D';
    /** Von Hand am Eintrag wählbar; '' = wie am Anlass eingetragen */
    /** So viele Tage nach der Untersuchung gilt ein Abhaken noch als nachgetragen */
    private const NACHGETRAGEN = 90;
    public const ABSTAND_WAHL = ['1j', '2j', '3j', 'einmal'];
    /** Wofür das Modul Auswertung den Abstand je Patient liefert, und der Anlass dazu, wenn es ihn noch nicht gibt */
    public const FUER = ['gu' => ['name' => 'Gesundheitsuntersuchung', 'symbol' => 'checkliste', 'art' => 'jahre', 'abstand' => 3, 'ab_alter' => 35],
        'haut' => ['name' => 'Hautkrebs-Screening', 'symbol' => 'person', 'art' => 'abstand', 'abstand' => 24, 'ab_alter' => 35]];
    public const VORLAUF_MAX = 26;          // Wochen
    public const NACHFASSEN = 4;            // Wochen bis zur zweiten Erinnerung (Vorgabe)
    public const GESCHLECHT = ['' => 'alle', 'male' => 'Männer', 'female' => 'Frauen'];
    public const TEXT_MAX = 60;             // „So steht es in der Nachricht“
    /** Untersuchungsarten aus Sono und ihr Name für Patienten (gleich in modules/sono/src/Recall.php, Test). „frei“ = ohne Zusatz. */
    public const SONO_ARTEN = ['abdomen' => 'Bauch', 'urogenital' => 'Nieren und Blase', 'carotis' => 'Halsschlagader', 'echo' => 'Herz', 'venen' => 'Beinvenen', 'schilddruese' => 'Schilddrüse',
        'thorax' => 'Brustkorb', 'aorta' => 'Bauchschlagader', 'frei' => ''];
    private const SONO_ANLASS = ['name' => 'Sono-Kontrolle', 'symbol' => 'sono-abdomen', 'art' => 'eintrag', 'vorlauf' => 4, 'text' => 'Ultraschallkontrolle'];
    public const SONO_WARTEN = 7 * 86400;   // so lange wartet eine Meldung aus Sono auf einen Patienten, den das Verzeichnis noch nicht kennt
    private const SONO_JE_LAUF = 2000;
    /** Kontrollen aus Arztbriefen (Modul Dokumente): der Anlass, wenn die Person keinen anderen wählt; angelegt beim ersten Mal. */
    public const BRIEF_ANLASS = ['name' => 'Kontrolltermin', 'symbol' => 'kalender', 'art' => 'eintrag', 'vorlauf' => 2, 'text' => 'Kontrolltermin'];
    /** DMP-Patienten ohne Termin (Modul Auswertung): Der Name steht nur in Praxisherz, nach außen heißt es „Kontrolltermin“. Angelegt beim ersten Benutzen. */
    public const DMP_ANLASS = ['name' => 'DMP-Kontrolle', 'symbol' => 'checkliste', 'art' => 'eintrag', 'vorlauf' => 0, 'text' => 'Kontrolltermin'];
    /** Bei der DMP-Kontrolle zählt das Quartal: nach zwei Wochen noch einmal, danach „Bitte anrufen“ */
    public const DMP_NACHFASSEN = 2;
    private const BRIEF_WER = 'Dokumente';
    private const BRIEF_ZURUECK = 'Dokumente (zurückgenommen)';
    /** „wer“ an Einträgen, die eine spätere Untersuchung erledigt hat bzw. die Sono selbst zurückgezogen hat; nur solche kommen bei einer neuen Meldung wieder. */
    private const SONO_WER = 'Sono';
    private const SONO_ZURUECK = 'Sono (zurückgezogen)';

    /** Nur Tests: Ausgang der Nachrichten, Stand des Nachrichten-Dienstes, Meldungen des Fragebogens und von Sono. */
    public static string $ausgang = '/var/spool/praxisherz/nachrichten/recall';
    public static string $tagesstand = '/var/lib/praxisherz/nachrichten/tag.json';
    public static string $meldungen = '/var/spool/praxisherz/arbeitsplatz/fragebogen';

    public static string $sono = '/var/spool/praxisherz/arbeitsplatz/sono';
    public static string $dokumente = '/var/spool/praxisherz/arbeitsplatz/dokumente';
    public static string $auswertung = '/var/spool/praxisherz/arbeitsplatz/auswertung';
    public static string $kalender = '/var/spool/praxisherz/arbeitsplatz/kalender';

    private \PDO $pdo;

    /** @param array{name:string, telefon:string, signatur:string} $praxis */
    public function __construct(private Database $db, private Zeiten $zeiten, private string $ordner, private array $praxis = ['name' => '', 'telefon' => '', 'signatur' => '']) {
        $datei = $ordner . '/recall.sqlite';
        $neu = !is_file($datei);
        $this->pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod($datei, 0600);
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        if ((int)$this->pdo->query('PRAGMA user_version')->fetchColumn() < self::FASSUNG) $this->anlegen();
        Verzeichnis::stand();                  // nach einem Update stellt das Verzeichnis sich erst beim Öffnen um
        $this->pdo->exec('ATTACH DATABASE ' . $this->pdo->quote(is_file(Verzeichnis::datei()) ? Verzeichnis::datei() : ':memory:') . ' AS v');
    }

    /** Angaben der Praxis für den Text: Name, Telefonnummer aus den Praxisdaten, E-Mail-Signatur (Praxis → Texte und Signatur). */
    public static function praxis(Database $db, string $name): array {
        $a = json_decode((string)$db->setting('praxis.anschrift'), true);
        $tel = Texte::telefonAus(is_array($a) && is_string($a['contact'] ?? null) ? $a['contact'] : '');
        $sig = (string)((new Texte($db))->laden()['signatur'] ?? '');
        return ['name' => $name, 'telefon' => $tel, 'signatur' => $sig !== '' ? $sig : Texte::signaturVorgabe($name)];
    }

    private function verzeichnisDa(): bool { return (bool)$this->pdo->query("SELECT 1 FROM v.sqlite_master WHERE type = 'table' AND name = 'patienten'")->fetchColumn(); }

    private function anlegen(): void {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $v = (int)$this->pdo->query('PRAGMA user_version')->fetchColumn();
            if ($v < 1) {
                $this->pdo->exec("CREATE TABLE anlaesse (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, symbol TEXT NOT NULL, art TEXT NOT NULL, monat INTEGER NOT NULL DEFAULT 0, abstand INTEGER NOT NULL DEFAULT 0)");
                $this->pdo->exec("CREATE TABLE posten (id INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, anlass INTEGER NOT NULL, faellig TEXT NOT NULL, stand TEXT NOT NULL DEFAULT 'offen',
                    weg TEXT NOT NULL DEFAULT '', kennung TEXT NOT NULL DEFAULT '', uebergeben INTEGER NOT NULL DEFAULT 0, gesendet INTEGER NOT NULL DEFAULT 0, erledigt INTEGER NOT NULL DEFAULT 0,
                    fehler TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', erstellt INTEGER NOT NULL)");
                $this->pdo->exec('CREATE INDEX posten_stand ON posten (anlass, stand, faellig)');
                $this->pdo->exec('CREATE INDEX posten_kennung ON posten (kennung)');
                $this->pdo->exec('CREATE INDEX posten_zeit ON posten (uebergeben)');
                $this->pdo->exec("CREATE TABLE abbestellt (kennung TEXT PRIMARY KEY, rid INTEGER NOT NULL, zeit INTEGER NOT NULL, vorher TEXT NOT NULL)");
                $st = $this->pdo->prepare('INSERT INTO anlaesse (name, symbol, art, monat, abstand) VALUES (?, ?, ?, ?, ?)');
                foreach (self::MUSTER as $m) $st->execute($m);
            }
            if ($v < 2) {
                $this->pdo->exec('ALTER TABLE anlaesse ADD COLUMN vorlauf INTEGER NOT NULL DEFAULT 0');
                foreach (['text', 'quelle'] as $s) $this->pdo->exec("ALTER TABLE anlaesse ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                foreach (['zusatz', 'quelle', 'stichtag'] as $s) $this->pdo->exec("ALTER TABLE posten ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                // Je Patient, Anlass und Untersuchungsart höchstens ein offener Eintrag: dieselbe Liste zweimal einlesen schickt nichts doppelt.
                $this->pdo->exec('DROP INDEX IF EXISTS posten_offen');
                $this->pdo->exec("CREATE UNIQUE INDEX posten_offen ON posten (rid, anlass, zusatz) WHERE stand IN ('offen', 'warte', 'unterwegs')");
                $this->pdo->exec('CREATE INDEX posten_quelle ON posten (quelle)');
                // Kontrollen aus Sono, deren Patient nicht sicher im Verzeichnis steht: nur Nummer, damit die Praxis nachsehen kann
                $this->pdo->exec("CREATE TABLE sono_offen (kennung TEXT PRIMARY KEY, nummer TEXT NOT NULL, zusatz TEXT NOT NULL, termin TEXT NOT NULL, verfallen INTEGER NOT NULL DEFAULT 0)");
                // Der mitgelieferte Anlass „Sono-Kontrolle“, auch mit eigenem Rhythmus; umbenannt nur, wenn er weiter Ultraschall meint – sonst stünde ein falscher Grund in der Nachricht
                $this->tun("UPDATE anlaesse SET quelle = 'sono', vorlauf = CAST(? AS INTEGER), text = ? WHERE id = (SELECT id FROM anlaesse WHERE name = 'Sono-Kontrolle' COLLATE NOCASE
                    OR (id = 3 AND art = 'eintrag' AND symbol = 'sono-abdomen' AND (name LIKE '%sono%' OR name LIKE '%ultraschall%')) ORDER BY name = 'Sono-Kontrolle' COLLATE NOCASE DESC LIMIT 1)", [self::SONO_ANLASS['vorlauf'], self::SONO_ANLASS['text']]);
            }
            if ($v < 3) $this->pdo->exec("ALTER TABLE sono_offen ADD COLUMN woher TEXT NOT NULL DEFAULT 'sono'");          // sono | brief
            if ($v < 4) {
                foreach (['auto' => 0, 'nachfassen' => 0, 'ab_alter' => 0] as $s => $n) $this->pdo->exec("ALTER TABLE anlaesse ADD COLUMN $s INTEGER NOT NULL DEFAULT $n");
                foreach (['geschlecht', 'terminart'] as $s) $this->pdo->exec("ALTER TABLE anlaesse ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                foreach (['versuch', 'frei', 'hand', 'termin_zeit'] as $s) $this->pdo->exec("ALTER TABLE posten ADD COLUMN $s INTEGER NOT NULL DEFAULT 0");
                foreach (['nach', 'marke', 'an', 'termin_k', 'termin_url', 'vorher'] as $s) $this->pdo->exec("ALTER TABLE posten ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                $this->pdo->exec("CREATE INDEX posten_marke ON posten (marke) WHERE marke <> ''");
                $this->pdo->exec("CREATE INDEX posten_nach ON posten (nach) WHERE nach <> ''");
                $this->pdo->exec("CREATE INDEX posten_termin ON posten (termin_k) WHERE termin_k <> ''");
                // Kennung der ersten Nachricht, wenn eine zweite hinausging: Auch ihr Link zum Abbestellen gilt weiter
                $this->pdo->exec('CREATE TABLE fruehere (kennung TEXT PRIMARY KEY, rid INTEGER NOT NULL)');
                $this->pdo->exec('CREATE TABLE unzustellbar (rid INTEGER PRIMARY KEY, adresse TEXT NOT NULL, zeit INTEGER NOT NULL)');
                $this->pdo->exec('CREATE TABLE vorschlag_weg (anlass INTEGER NOT NULL, rid INTEGER NOT NULL, PRIMARY KEY (anlass, rid)) WITHOUT ROWID');
                // Nachfassen macht nur wieder fällig, verschickt nichts; gilt für alles, was ab jetzt hinausgeht
                $this->tun('UPDATE anlaesse SET nachfassen = CAST(? AS INTEGER)', [self::NACHFASSEN]);
                $this->tun("UPDATE anlaesse SET ab_alter = 65, geschlecht = 'male' WHERE name = 'Aortenscreening' COLLATE NOCASE");
                $this->tun("UPDATE anlaesse SET ab_alter = 35 WHERE name = 'Gesundheitsuntersuchung' COLLATE NOCASE");
            }
            if ($v < 5) {          // Termin über die Warteliste des Kalenders: Kennung der Meldung, Tag und ob die Erinnerung deswegen abgehakt ist
                foreach (['termin_m', 'termin_tag'] as $s) $this->pdo->exec("ALTER TABLE posten ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                $this->pdo->exec('ALTER TABLE posten ADD COLUMN termin_ab INTEGER NOT NULL DEFAULT 0');
                $this->pdo->exec("CREATE INDEX posten_meldung ON posten (termin_m) WHERE termin_m <> ''");
            }
            if ($v < 6) {          // Kalenderjahre und eigener Abstand je Eintrag
                $this->pdo->exec("ALTER TABLE anlaesse ADD COLUMN fuer TEXT NOT NULL DEFAULT ''");
                foreach (['abstand', 'abstand_von', 'letzte', 'untersucht'] as $s) $this->pdo->exec("ALTER TABLE posten ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                $this->tun("UPDATE anlaesse SET fuer = 'gu' WHERE id = (SELECT id FROM anlaesse WHERE name = 'Gesundheitsuntersuchung' COLLATE NOCASE
                    OR (id = 2 AND symbol = 'checkliste' AND (name LIKE '%gesundheit%' OR name LIKE '%check%')) ORDER BY name = 'Gesundheitsuntersuchung' COLLATE NOCASE DESC LIMIT 1)");
                $this->tun("UPDATE anlaesse SET art = 'jahre', abstand = 3 WHERE fuer = 'gu' AND art = 'abstand' AND abstand = 36");          // selbst geänderte Abstände bleiben
            }
            if ($v < 7) {          // Fragebogen in der Nachricht, Einladung für ein Quartal; auswahl = Kennung der Auswahl aus der Auswertung, '' = von Hand oder aus einer anderen Quelle
                foreach (['bogen_url', 'quartal', 'auswahl'] as $s) $this->pdo->exec("ALTER TABLE posten ADD COLUMN $s TEXT NOT NULL DEFAULT ''");
                $this->tun("UPDATE anlaesse SET nachfassen = CAST(? AS INTEGER) WHERE quelle = 'dmp' AND nachfassen IN (0, CAST(? AS INTEGER))", [self::DMP_NACHFASSEN, self::NACHFASSEN]);          // 0 = beim Anlegen vergessen, 4 = Vorgabe; selbst Eingestelltes bleibt
            }
            $this->pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function eins(string $sql, array $werte = []): mixed { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchColumn(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }

    /** Alles oder nichts; Schreibsperre von Anfang an, damit Seite und Dienst sich nicht überholen. */
    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    // ---- Einstellungen -------------------------------------------------------------------------------------------------------

    public function einstellungen(): array {
        $d = json_decode((string)$this->db->setting('recall.einst'), true);
        $o = self::VORGABE;
        foreach ($o as $k => $v) if (is_array($d) && gettype($d[$k] ?? null) === gettype($v)) $o[$k] = $d[$k];
        return $o;
    }

    public function einstellungenSpeichern(array $in): void {
        $t = static fn(string $k, int $max): string => mb_substr(trim(str_replace("\r", '', is_string($in[$k] ?? null) ? $in[$k] : '')), 0, $max);
        $zahl = static function (string $k, int $min, int $max, string $was) use ($t): int {
            $w = $t($k, 6);
            if (!ctype_digit($w) || (int)$w < $min || (int)$w > $max) throw new \InvalidArgumentException("$was: bitte eine Zahl von $min bis $max.");
            return (int)$w;
        };
        $o = ['je_stunde' => $zahl('je_stunde', 1, self::JE_STUNDE_MAX, 'Je Stunde'), 'je_tag' => $zahl('je_tag', 1, self::JE_TAG_MAX, 'Am Tag'),
            'von' => $zahl('von', 0, 22, 'Von'), 'bis' => $zahl('bis', 1, 23, 'Bis'), 'stunden' => $zahl('stunden', 1, 8, 'Bedenkzeit'), 'termin' => $t('termin', 300), 'betreff' => $t('betreff', 150), 'mail' => $t('mail', 4000), 'sms' => $t('sms', 1000)];
        if ($o['bis'] <= $o['von']) throw new \InvalidArgumentException('Uhrzeit: „bis“ muss nach „von“ liegen.');
        if ($o['termin'] !== '' && (!filter_var($o['termin'], FILTER_VALIDATE_URL) || !str_starts_with($o['termin'], 'https://'))) throw new \InvalidArgumentException('Terminbuchung: bitte eine Adresse, die mit https:// beginnt.');
        if ($o['betreff'] === '' || preg_match('/[\x00-\x1f\x7f]/', $o['betreff']) || str_contains($o['betreff'], '{{')) throw new \InvalidArgumentException('Bitte einen Betreff ohne Platzhalter eintragen.');
        foreach (['mail' => 'E-Mail', 'sms' => 'SMS'] as $k => $was) {
            if (preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $o[$k])) throw new \InvalidArgumentException("$was: Der Text enthält Steuerzeichen.");
            if (!preg_match('/\{\{\s*abbestellen\s*\}\}/', $o[$k])) throw new \InvalidArgumentException("$was: Der Platzhalter {{abbestellen}} muss im Text bleiben. Ohne ihn können sich Patienten nicht abmelden.");
            preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $o[$k], $m);
            if ($fremd = array_diff($m[1], self::PLATZHALTER)) throw new \InvalidArgumentException("$was: Den Platzhalter {{" . reset($fremd) . '}} gibt es nicht.');
        }
        // Eine Zeile entfällt, sobald eine ihrer Angaben fehlt: Der Link zum Abbestellen darf mit keiner anderen Angabe in einer Zeile stehen.
        foreach (['mail' => 'E-Mail', 'sms' => 'SMS'] as $k => $was) foreach (explode("\n", $o[$k]) as $z)
            if (preg_match('/\{\{\s*abbestellen\s*\}\}/', $z) && preg_match('/\{\{\s*(anlass|praxis_telefon|termin|fragebogen|signatur)\s*\}\}/', $z, $m))
                throw new \InvalidArgumentException("$was: Bitte {{abbestellen}} in eine eigene Zeile schreiben, getrennt von {{" . $m[1] . '}}. Fehlt diese Angabe, entfällt sonst auch der Link.');
        foreach (['mail' => 'E-Mail', 'sms' => 'SMS'] as $k => $was) foreach (explode("\n", $o[$k]) as $z)
            if (preg_match('/\{\{\s*fragebogen\s*\}\}/', $z) && preg_match('/\{\{\s*(termin|praxis|praxis_telefon|anlass|signatur)\s*\}\}/', $z, $m))
                throw new \InvalidArgumentException("$was: Bitte {{fragebogen}} in eine eigene Zeile schreiben, getrennt von {{" . $m[1] . '}}. Die Zeile entfällt, wenn kein Fragebogen dabei ist.');
        $lang = mb_strlen($this->text($o['sms'], self::LINK_PROBE, $o));
        if ($lang > self::SMS_MAX) throw new \InvalidArgumentException("SMS: Der Text ist mit Link $lang Zeichen lang, erlaubt sind " . self::SMS_MAX . '.');
        $this->db->store('recall.einst', (string)json_encode($o, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Text mit eingesetzten Angaben; eine Zeile, deren Platzhalter leer bleibt, entfällt ganz. $anlass: worum es geht ('' = steht nicht darin). $einst['fragebogen'] = Link zum Fragebogen, sonst ohne. */
    public function text(string $vorlage, string $link, ?array $einst = null, string $anlass = ''): string {
        $werte = ['anlass' => $anlass, 'praxis' => $this->praxis['name'] !== '' ? $this->praxis['name'] : 'Ihre Praxis', 'praxis_telefon' => $this->praxis['telefon'], 'termin' => ($einst ?? $this->einstellungen())['termin'], 'fragebogen' => (string)($einst['fragebogen'] ?? ''),
            'signatur' => $this->praxis['signatur'], 'abbestellen' => $link];
        $zeilen = array_filter(explode("\n", $vorlage), static function (string $z) use ($werte): bool {
            foreach ($werte as $k => $w) if ($w === '' && preg_match('/\{\{\s*' . $k . '\s*\}\}/', $z)) return false;
            return true;
        });
        return Texte::einsetzen(implode("\n", $zeilen), $werte);
    }

    /** Darf die Nachricht das Organ nennen (Praxis → Texte und Signatur, „Was Nachrichten nennen dürfen“)? Sonst steht dort nur „Ultraschallkontrolle“. */
    private function organ(): bool { return in_array('erinnerung', (new Texte($this->db))->nennen(), true); }

    /** Anlass für die Probe auf der Seite, so wie er gerade hinausginge. */
    public function beispiel(): string { return 'Ultraschallkontrolle' . ($this->organ() ? ' Schilddrüse' : ''); }

    /** Länge der SMS mit Link und dem längsten Anlass, den es gerade gibt. */
    public function smsLaenge(array $e): int {
        $lang = 0;
        $organ = $this->organ();
        foreach ($this->anlaesse() as $a) foreach ($a['quelle'] === 'sono' ? array_keys(self::SONO_ARTEN) : [''] as $z) $lang = max($lang, mb_strlen($this->text((string)$e['sms'], self::LINK_PROBE, $e, self::worum([['atext' => $a['text'], 'zusatz' => $z]], $organ))));
        return $lang;
    }

    /** Passt die SMS auch mit dem Link zum Fragebogen? Gerechnet mit der Adresse des Briefkastens und eigenem Terminlink ($termin = so lang ist er etwa). */
    public function smsMitBogen(array $e, int $termin = 60): bool {
        $url = self::briefkasten()['url'] ?: 'https://fragebogen.example.org';
        $bogen = $url . '/f/' . str_repeat('x', 45);
        return str_contains((string)$e['sms'], 'fragebogen') && str_contains($this->sms($url . '/a/' . str_repeat('x', 22), ['termin' => str_repeat('x', $termin), 'fragebogen' => $bogen] + $e, [['atext' => self::DMP_ANLASS['text'], 'zusatz' => '']]), $bogen);
    }

    /**
     * SMS mit dem Anlass; wird sie damit zu lang, fallen erst die letzten Anlässe weg („u. a.“), dann der Anlass ganz. Reicht das mit einem Fragebogen nicht, gilt statt des mitgelieferten Textes
     * SMS_BOGEN (nur mit Terminlink, weil dort keine Rufnummer steht); sonst bleibt die Zeile weg, und der Fragebogen geht nach der Buchung hinaus (Kalender). @param list<array> $posten
     */
    public function sms(string $link, array $e, array $posten): string {
        $organ = $this->organ();
        if (($e['fragebogen'] ?? '') !== '') {
            foreach ([$a = self::worum($posten, $organ), ''] as $x) if (mb_strlen($t = $this->text($e['sms'], $link, $e, $x)) <= self::SMS_MAX) return $t;
            if ($e['sms'] === self::VORGABE['sms'] && $e['termin'] !== '' && $a === self::DMP_ANLASS['text'] && mb_strlen($t = $this->text(self::SMS_BOGEN, $link, $e)) <= self::SMS_MAX) return $t;
            $e['fragebogen'] = '';
        }
        for ($n = count($posten); $n > 0; $n--) {
            $a = self::worum(array_slice($posten, 0, $n), $organ);
            if ($a === '') break;
            $t = $this->text($e['sms'], $link, $e, $a . ($n < count($posten) ? ' u. a.' : ''));
            if (mb_strlen($t) <= self::SMS_MAX) return $t;
        }
        $t = $this->text($e['sms'], $link, $e);
        return mb_strlen($t) > self::SMS_MAX && $e['termin'] !== '' ? $this->text($e['sms'], $link, ['termin' => ''] + $e) : $t;
    }

    /**
     * Worum es in der Nachricht geht, aus Einträgen mit atext (So steht es in der Nachricht) und zusatz: „Ultraschallkontrolle Schilddrüse“, bei mehreren
     * Untersuchungen „Ultraschallkontrolle (Bauch, Schilddrüse)“, weitere Anlässe mit Komma. Anlässe ohne Text kommen nicht vor; '' = keiner hat einen.
     * $organ = false: ohne das Untersuchte („Ultraschallkontrolle“).
     */
    public static function worum(array $posten, bool $organ = true): string {
        $je = [];
        foreach ($posten as $x) {
            if ((string)$x['atext'] === '') continue;
            $je[$x['atext']] ??= [];
            if ($organ && ($z = self::zusatz((string)$x['zusatz'])) !== '' && !in_array($z, $je[$x['atext']], true)) $je[$x['atext']][] = $z;
        }
        return implode(', ', array_map(static fn($t, $z) => $t . match (count($z)) { 0 => '', 1 => ' ' . $z[0], default => ' (' . implode(', ', $z) . ')' }, array_map('strval', array_keys($je)), $je));
    }

    /** Name der Untersuchungsart eines Eintrags („Schilddrüse“), '' = ohne. */
    public static function zusatz(string $z): string { return self::SONO_ARTEN[$z] ?? ''; }

    // ---- Anlässe -------------------------------------------------------------------------------------------------------------

    /** @return array<int, array> */
    public function anlaesse(): array { return array_column($this->alle('SELECT * FROM anlaesse ORDER BY id'), null, 'id'); }

    public static function rhythmus(array $a): string {
        return match ($a['art']) {
            'monat' => 'jedes Jahr im ' . self::MONATE[(int)$a['monat']],
            'abstand' => (int)$a['abstand'] % 12 === 0 ? ((int)$a['abstand'] === 12 ? 'jedes Jahr' : 'alle ' . intdiv((int)$a['abstand'], 12) . ' Jahre') : ((int)$a['abstand'] === 1 ? 'jeden Monat' : 'alle ' . (int)$a['abstand'] . ' Monate'),
            'jahre' => self::abstandText((int)$a['abstand'] . 'j'), 'einmalig' => 'einmalig', default => 'nach Eintrag',
        };
    }

    /** Eigener Abstand in Worten: „alle 2 Jahre (HZV)“ */
    public static function abstandText(string $abstand, string $von = ''): string {
        if ($abstand === '') return '';
        $n = (int)$abstand;
        $t = match (substr($abstand, -1)) { 'j' => $n === 1 ? 'jedes Jahr' : "alle $n Jahre", 'm' => self::rhythmus(['art' => 'abstand', 'abstand' => $n]), default => 'einmal' };
        return $t . ($von === 'hzv' ? ' (HZV)' : '');
    }

    /** Nächster Termin nach der letzten Untersuchung (JJJJ-MM-TT oder JJJJ-MM); '' = keiner. Bei Kalenderjahren zählt nur das Jahr: fällig am 1. Januar. */
    public static function naechster(string $abstand, string $letzte): string {
        if ($letzte === '' || !preg_match(self::ABSTAND, $abstand) || $abstand === 'einmal') return '';
        return self::termin(['art' => str_ends_with($abstand, 'j') ? 'jahre' : 'abstand', 'abstand' => (int)$abstand], strlen($letzte) === 7 ? $letzte . '-01' : $letzte, true);
    }

    /** Rhythmus mit Vorlauf für die Anzeige: „nach Eintrag, 4 Wochen vorher“. */
    public static function wann(array $a): string { return self::rhythmus($a) . ((int)$a['vorlauf'] > 0 ? ', ' . ((int)$a['vorlauf'] === 1 ? '1 Woche' : (int)$a['vorlauf'] . ' Wochen') . ' vorher' : ''); }

    /** Beschriftung des Datums beim Vormerken: Bei einem Anlass mit Vorlauf ist es der Termin selbst, erinnert wird vorher. */
    public static function datumTitel(?array $a): string {
        $w = (int)($a['vorlauf'] ?? 0);
        return $w > 0 ? 'Termin (Erinnerung ' . ($w === 1 ? '1 Woche' : $w . ' Wochen') . ' vorher)' : 'Fällig ab';
    }

    /** Ab wann erinnert wird: Termin minus Vorlauf des Anlasses. */
    public static function ab(string $termin, int $vorlauf): string { return $vorlauf > 0 ? Zeiten::plus($termin, -7 * $vorlauf) : $termin; }

    /** $admin = darf „von selbst verschicken“ ein- und ausschalten; fehlt ein Feld im Formular, bleibt sein Wert. */
    public function anlassSpeichern(int $id, array $in, bool $admin = false): int {
        $name = trim((string)preg_replace('/\s+/u', ' ', is_string($in['name'] ?? null) ? $in['name'] : ''));
        $art = is_string($in['art'] ?? null) ? $in['art'] : '';
        $symbol = in_array($in['symbol'] ?? '', self::SYMBOLE, true) ? $in['symbol'] : 'glocke';
        if ($name === '' || mb_strlen($name) > 40 || preg_match('/[\x00-\x1f\x7f<>]/u', $name)) throw new \InvalidArgumentException('Bitte einen Namen eintragen (höchstens 40 Zeichen).');
        if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Bitte wählen, wie oft erinnert wird.');
        $monat = $art === 'monat' ? (int)($in['monat'] ?? 0) : 0;
        $abstand = $art === 'abstand' ? (int)($in['abstand'] ?? 0) : ($art === 'jahre' ? (int)($in['jahre'] ?? $in['abstand'] ?? 0) : 0);
        if ($art === 'monat' && !isset(self::MONATE[$monat])) throw new \InvalidArgumentException('Bitte einen Monat wählen.');
        if ($art === 'abstand' && ($abstand < 1 || $abstand > 240)) throw new \InvalidArgumentException('Abstand: 1 bis 240 Monate.');
        if ($art === 'jahre' && ($abstand < 1 || $abstand > self::JAHRE_MAX)) throw new \InvalidArgumentException('Abstand: 1 bis ' . self::JAHRE_MAX . ' Kalenderjahre.');
        $alt = $this->anlaesse()[$id] ?? ['vorlauf' => 0, 'text' => '', 'auto' => 0, 'nachfassen' => self::NACHFASSEN, 'ab_alter' => 0, 'geschlecht' => '', 'terminart' => '', 'fuer' => ''];
        $vorlauf = trim((string)(is_scalar($in['vorlauf'] ?? null) ? $in['vorlauf'] : $alt['vorlauf']));
        if (!ctype_digit($vorlauf) || strlen($vorlauf) > 3 || (int)$vorlauf > self::VORLAUF_MAX) throw new \InvalidArgumentException('Vorlauf: bitte 0 bis ' . self::VORLAUF_MAX . ' Wochen.');
        $text = trim((string)preg_replace('/\s+/u', ' ', is_string($in['text'] ?? null) ? $in['text'] : (string)$alt['text']));
        if (mb_strlen($text) > self::TEXT_MAX || preg_match('/[\x00-\x1f\x7f<>{}]/u', $text)) throw new \InvalidArgumentException('So steht es in der Nachricht: höchstens ' . self::TEXT_MAX . ' Zeichen, ohne Klammern wie { oder <.');
        $zahl = static function (string $k, int $max, string $was) use ($in, $alt): int {
            $w = trim((string)(is_scalar($in[$k] ?? null) ? $in[$k] : $alt[$k]));
            if ($w === '') return 0;
            if (!ctype_digit($w) || strlen($w) > 3 || (int)$w > $max) throw new \InvalidArgumentException("$was: bitte 0 bis $max.");
            return (int)$w;
        };
        $nachfassen = $zahl('nachfassen', self::VORLAUF_MAX, 'Noch einmal erinnern (Wochen)');
        $alter = $zahl('ab_alter', 120, 'Vorschlagen ab (Jahre)');
        $g = is_string($in['geschlecht'] ?? null) ? $in['geschlecht'] : (string)$alt['geschlecht'];
        $termin = is_string($in['terminart'] ?? null) ? $in['terminart'] : (string)$alt['terminart'];
        $fuer = is_string($in['fuer'] ?? null) ? $in['fuer'] : (string)$alt['fuer'];
        if (!isset(self::GESCHLECHT[$g]) || ($fuer !== '' && !isset(self::FUER[$fuer])) || ($termin !== '' && !preg_match('/^[a-z0-9-]{1,40}$/D', $termin))) throw new \InvalidArgumentException('Bitte die Auswahl prüfen.');
        $auto = $admin && isset($in['auto_da']) ? (int)!empty($in['auto']) : (int)$alt['auto'];
        $mehr = [$auto, $nachfassen, $alter, $g, $termin, $fuer];
        $neu = $this->sperre(function () use ($id, $name, $symbol, $art, $monat, $abstand, $vorlauf, $text, $mehr): int {
            if ($this->eins('SELECT 1 FROM anlaesse WHERE name = ? COLLATE NOCASE AND id <> CAST(? AS INTEGER)', [$name, $id])) throw new \InvalidArgumentException('Diesen Anlass gibt es schon.');
            if ($id > 0) {
                if (!$this->eins('SELECT 1 FROM anlaesse WHERE id = CAST(? AS INTEGER)', [$id])) throw new \InvalidArgumentException('Diesen Anlass gibt es nicht mehr.');
                $this->tun('UPDATE anlaesse SET name = ?, symbol = ?, art = ?, monat = ?, abstand = ?, vorlauf = CAST(? AS INTEGER), text = ?, auto = CAST(? AS INTEGER), nachfassen = CAST(? AS INTEGER), ab_alter = CAST(? AS INTEGER), geschlecht = ?, terminart = ?, fuer = ? WHERE id = CAST(? AS INTEGER)', [$name, $symbol, $art, $monat, $abstand, $vorlauf, $text, ...$mehr, $id]);
                return $id;
            }
            if ((int)$this->eins('SELECT COUNT(*) FROM anlaesse') >= self::MAX_ANLAESSE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_ANLAESSE . ' Anlässe.');
            $this->tun('INSERT INTO anlaesse (name, symbol, art, monat, abstand, vorlauf, text, auto, nachfassen, ab_alter, geschlecht, terminart, fuer) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$name, $symbol, $art, $monat, $abstand, $vorlauf, $text, ...$mehr]);
            return (int)$this->pdo->lastInsertId();
        });
        $this->anlaesseMelden();
        return $neu;
    }

    /** Kommt der Abstand je Patient aus dem Modul Auswertung? */
    public static function mitAuswertung(): bool { return @is_dir(self::$auswertung); }
    /** Vorschläge für Anlässe, zu denen das Modul Auswertung den Abstand je Patient kennt und die es noch nicht gibt. @return array<string,string> */
    public function anlassVorschlaege(): array {
        if (!self::mitAuswertung()) return [];
        $da = $this->anlaesse(); $namen = array_map(mb_strtolower(...), array_column($da, 'name'));
        return array_map(static fn(array $x): string => $x['name'], array_filter(self::FUER, static fn(array $x, string $f): bool => !in_array($f, array_column($da, 'fuer'), true) && !in_array(mb_strtolower($x['name']), $namen, true), ARRAY_FILTER_USE_BOTH));
    }
    public function anlassAnlegen(string $fuer): int {
        if (!isset($this->anlassVorschlaege()[$fuer])) throw new \InvalidArgumentException('Diesen Anlass gibt es schon.');
        $x = self::FUER[$fuer];
        return $this->anlassSpeichern(0, ['fuer' => $fuer, 'jahre' => $x['abstand']] + $x);
    }

    /** Anlass mit allen Einträgen löschen; was gerade verschickt wird, muss erst fertig sein. */
    public function anlassLoeschen(int $id): void {
        $this->sperre(function () use ($id): void {
            if ($this->eins("SELECT 1 FROM posten WHERE anlass = CAST(? AS INTEGER) AND stand = 'unterwegs'", [$id])) throw new \InvalidArgumentException('Gerade werden noch Nachrichten verschickt. Bitte in ein paar Minuten noch einmal.');
            $this->tun('DELETE FROM posten WHERE anlass = CAST(? AS INTEGER)', [$id]);
            $this->tun('DELETE FROM vorschlag_weg WHERE anlass = CAST(? AS INTEGER)', [$id]);
            $this->tun('DELETE FROM anlaesse WHERE id = CAST(? AS INTEGER)', [$id]);
        });
        $this->anlaesseMelden();
    }

    /** Vorschlag für „fällig ab“ beim Vormerken bzw. nach „erledigt“ ($nach = Tag der Erledigung); '' = kein nächster Termin. */
    public static function termin(array $a, string $heute, bool $nach = false): string {
        if ($a['art'] === 'monat') {
            $jahr = (int)substr($heute, 0, 4);
            $m = (int)$a['monat'];
            $tag = sprintf('%04d-%02d-01', $jahr, $m);
            // Nach „erledigt“: frühestens in einem halben Jahr – wer im September oder erst im Januar geimpft wurde, ist im nächsten Herbst dran.
            if ($nach) { for ($halb = Zeiten::plus($heute, 182); $tag < $halb; ) $tag = sprintf('%04d-%02d-01', ++$jahr, $m); return $tag; }
            return max($tag, $heute);
        }
        if (!$nach) return $heute;
        if ($a['art'] === 'jahre') return sprintf('%04d-01-01', (int)substr($heute, 0, 4) + (int)$a['abstand']);          // immer Kalenderjahre, nie „auf den Tag genau“
        if ($a['art'] !== 'abstand') return '';
        $ziel = (int)substr($heute, 0, 4) * 12 + (int)substr($heute, 5, 2) - 1 + (int)$a['abstand'];
        $erster = sprintf('%04d-%02d-01', intdiv($ziel, 12), $ziel % 12 + 1);
        return substr($erster, 0, 8) . sprintf('%02d', min((int)substr($heute, 8, 2), (int)date('t', (int)strtotime($erster . ' 12:00:00'))));
    }

    // ---- Lage je Patient -----------------------------------------------------------------------------------------------------

    /** mail | sms | anrufen (kein Weg, nicht zustellbar oder auf die Anrufliste gesetzt) | ohne (nie gefragt) | nein (abgelehnt) | weg (nicht mehr im Verzeichnis, verstorben, „nicht mehr bei uns“ oder Vertretungspatient: Verzeichnis::OHNE_ANGEBOT; die Einträge ruhen). */
    private function lage(): string {
        if (!$this->verzeichnisDa()) return "'weg'";
        return "CASE WHEN p.rid IS NULL OR " . Verzeichnis::OHNE_ANGEBOT . " THEN 'weg' WHEN p.einw_erinnerung = 'nein' THEN 'nein' WHEN x.quelle LIKE 'anruf:%' THEN 'anrufen' WHEN p.einw_erinnerung <> 'ja' THEN 'ohne' WHEN x.fehler <> '' THEN 'anrufen' "
            . "WHEN p.email <> '' AND p.einw <> 'nein' AND NOT EXISTS (SELECT 1 FROM unzustellbar u WHERE u.rid = p.rid AND u.adresse = p.email) THEN 'mail' "
            . "WHEN p.einw_sms <> 'nein' AND (p.handy <> '' OR EXISTS (SELECT 1 FROM v.telefone t WHERE t.rid = p.rid AND t.schluessel GLOB '491[567]*')) THEN 'sms' ELSE 'anrufen' END";
    }

    private function von(): string { return 'FROM posten x ' . ($this->verzeichnisDa() ? "LEFT JOIN v.patienten p ON p.rid = x.rid AND p.art = 'patient'" : ''); }

    /** Tag, bis zu dem ein Termin schon dran ist: heute plus Vorlauf des Anlasses (Tabelle a); $heute als ein Wert. */
    private const DRAN = "date(?, '+' || (7 * a.vorlauf) || ' days')";

    /** Zahlen je Anlass: faellig (jetzt schickbar), spaeter, ohne, nein, anrufen, warte, geschickt, erledigt. @return array<int, array<string,int>> */
    public function zahlen(?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $leer = ['faellig' => 0, 'spaeter' => 0, 'ohne' => 0, 'nein' => 0, 'anrufen' => 0, 'warte' => 0, 'geschickt' => 0, 'erledigt' => 0];
        $o = array_map(static fn() => $leer, $this->anlaesse());
        foreach ($this->alle('SELECT x.anlass, x.stand, x.faellig <= ' . self::DRAN . ' AS dran, ' . $this->lage() . ' AS lage, COUNT(*) AS n ' . $this->von() . ' JOIN anlaesse a ON a.id = x.anlass GROUP BY 1, 2, 3, 4', [$heute]) as $z) {
            if (!isset($o[$z['anlass']])) continue;
            $k = match (true) {
                in_array($z['stand'], ['warte', 'unterwegs'], true) => 'warte',
                $z['stand'] === 'gesendet' => 'geschickt',
                $z['stand'] === 'erledigt' => 'erledigt',
                $z['stand'] !== 'offen' || $z['lage'] === 'weg' => '',
                in_array($z['lage'], ['ohne', 'nein'], true) => $z['lage'],
                !(int)$z['dran'] => 'spaeter',
                $z['lage'] === 'anrufen' => 'anrufen',
                default => 'faellig',
            };
            if ($k !== '') $o[$z['anlass']][$k] += (int)$z['n'];
        }
        return $o;
    }

    public const GRUPPEN = ['faellig' => 'Fällig', 'anrufen' => 'Bitte anrufen', 'spaeter' => 'Später', 'ohne' => 'Ohne Ja', 'nein' => 'Abgelehnt', 'warte' => 'Warteliste', 'geschickt' => 'Geschickt', 'erledigt' => 'Erledigt'];

    /** Einträge einer Gruppe mit Namen aus dem Verzeichnis; $anlass 0 = alle. */
    public function liste(int $anlass, string $gruppe, int $max = 200, ?string $heute = null): array {
        if (!$this->verzeichnisDa()) return [];
        $heute ??= Zeiten::heute();
        $wo = match ($gruppe) {
            'faellig' => "stand = 'offen' AND lage IN ('mail', 'sms') AND dran", 'anrufen' => "stand = 'offen' AND lage = 'anrufen' AND dran",
            'spaeter' => "stand = 'offen' AND lage IN ('mail', 'sms', 'anrufen') AND NOT dran", 'ohne' => "stand = 'offen' AND lage = 'ohne'", 'nein' => "stand = 'offen' AND lage = 'nein'",
            'warte' => "stand IN ('warte', 'unterwegs')", 'geschickt' => "stand = 'gesendet'", 'erledigt' => "stand = 'erledigt'", default => '0',
        };
        $ord = match ($gruppe) { 'geschickt' => 'gesendet DESC', 'erledigt' => 'erledigt DESC', 'warte' => "stand = 'warte', faellig, letzte = '', letzte, id", default => "faellig, letzte = '', letzte, nachname COLLATE NOCASE, vorname COLLATE NOCASE" };          // gleicher 1. Januar: Wer am längsten wartet, steht zuerst
        return $this->alle('SELECT * FROM (SELECT x.*, a.name AS anlassname, a.art AS anlassart, a.vorlauf, a.text AS atext, x.faellig <= ' . self::DRAN . ' AS dran, p.vorname, p.nachname, p.nummer, p.geburt, ' . $this->lage() . ' AS lage, ' . str_replace('x.fehler', "''", $this->lage()) . ' AS weg_sonst ' . $this->von()
            . " JOIN anlaesse a ON a.id = x.anlass WHERE p.rid IS NOT NULL) WHERE $wo" . ($anlass > 0 ? ' AND anlass = ' . $anlass : '') . " ORDER BY $ord, id LIMIT " . $max, [$heute]);
    }

    /** Zahl für die Seitenleiste merken (heute fällig, ohne die, denen das Ja fehlt): Jede Seite zeigt sie, zählen soll nicht jede. */
    public function merken(): void {
        $n = 0;
        foreach ($zahlen = $this->zahlen() as $z) $n += $z['faellig'] + $z['anrufen'];
        if ((string)$this->db->setting('recall.zahl') !== (string)$n) $this->db->store('recall.zahl', (string)$n);
        $this->gruppenMerken($zahlen);
    }

    /**
     * Zahlen je Anlass für die Karte der Zuständigen (Zustaendigkeiten): nur Zahlen, nie wer. DMP = der Anlass der DMP-Liste (an seiner Quelle erkannt, nicht am
     * Namen), Vorsorge = Anlässe mit Abstand aus der Auswertung und das Aortenscreening, Impfungen = Anlässe mit dem Symbol Spritze.
     */
    private function gruppenMerken(array $zahlen): void {
        $l = [];
        // „ohne“ = nach der letzten Nachricht kein Termin (nachfassen()); sie stehen unter „Bitte anrufen“ und werden dort mitgezählt, nicht extra
        $ohne = [];
        foreach ($this->alle('SELECT x.anlass, COUNT(*) AS n ' . $this->von() . " JOIN anlaesse a ON a.id = x.anlass WHERE x.stand = 'offen' AND x.fehler = '" . self::OHNE_ANTWORT . "' AND x.faellig <= " . self::DRAN . ' AND ' . $this->lage() . " = 'anrufen' GROUP BY 1", [Zeiten::heute()]) as $z) $ohne[(int)$z['anlass']] = (int)$z['n'];
        foreach ($this->anlaesse() as $id => $a) {
            $g = match (true) { $a['quelle'] === 'dmp' => 'dmp', $a['fuer'] !== '' || $a['symbol'] === 'sono-aorta' => 'vorsorge', $a['symbol'] === 'spritze' => 'impfung', default => '' };
            $z = $zahlen[$id] ?? null;
            // Was von selbst hinausgeht, muss niemand verschicken
            if ($g !== '' && $z !== null) $l[] = ['id' => (int)$id, 'name' => (string)$a['name'], 'gruppe' => $g, 'anrufen' => $z['anrufen'], 'faellig' => (int)$a['auto'] ? 0 : $z['faellig'], 'ohne' => $ohne[(int)$id] ?? 0];
        }
        $alt = json_decode((string)$this->db->setting('recall.gruppen'), true);
        if (is_array($alt) && ($alt['anlaesse'] ?? null) === $l && abs(time() - (int)($alt['zeit'] ?? 0)) < 6 * 3600) return;      // der Dienst läuft jede Minute
        $this->db->store('recall.gruppen', (string)json_encode(['zeit' => time(), 'anlaesse' => $l], JSON_UNESCAPED_UNICODE));
    }

    // ---- Vormerken -----------------------------------------------------------------------------------------------------------

    private static function datum(string $d): string {
        $iso = Verzeichnis::datum($d);
        if ($iso === '') throw new \InvalidArgumentException('Bitte ein Datum wie 01.10.2027 eintragen.');
        if ($iso > date('Y-m-d', time() + 25 * 366 * 86400) || $iso < '2020-01-01') throw new \InvalidArgumentException('Das Datum liegt zu weit weg.');
        return $iso;
    }

    /** Einen Patienten vormerken; gibt es schon einen offenen Eintrag für den Anlass, gilt das neue Datum. */
    public function vormerken(int $rid, int $anlass, string $faellig, string $wer): void {
        $faellig = self::datum($faellig);
        $e = Verzeichnis::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht mehr.');
        if ($e['gestorben'] !== '') throw new \InvalidArgumentException('Der Patient ist verstorben.');
        if (($e['weg'] ?? '') !== '') throw new \InvalidArgumentException('Der Patient ist als „nicht mehr bei uns“ gekennzeichnet (' . Verzeichnis::WEG[$e['weg']] . ').');
        if (Verzeichnis::vertretung($e)) throw new \InvalidArgumentException('Der Patient ist als Vertretungspatient markiert und bekommt keinen Recall.');
        if (!isset($this->anlaesse()[$anlass])) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        $this->sperre(function () use ($rid, $anlass, $faellig, $wer): void {
            if ($this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = '' AND stand IN ('warte', 'unterwegs')", [$rid, $anlass])) throw new \InvalidArgumentException('Die Erinnerung steht gerade in der Warteliste.');
            if ($this->tun("UPDATE posten SET faellig = ?, wer = ?, fehler = '', versuch = 0, hand = 0 WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = '' AND stand = 'offen'", [$faellig, $wer, $rid, $anlass]) === 0)
                $this->tun('INSERT INTO posten (rid, anlass, faellig, wer, erstellt) VALUES (?, ?, ?, ?, ?)', [$rid, $anlass, $faellig, $wer, time()]);
        });
    }

    /**
     * Eingelesene Liste aus T2med (Verzeichnis::importTeil, Art „recall“) für einen Anlass: Zahlen, mit $anwenden vormerken. Patienten legt sie nicht an.
     * zeilen, mail, sms, anrufen, ohne, nein (diese fünf werden vorgemerkt), schon, kuerzlich, andere (anderes Geburtsdatum), fehlen, verstorben, ohne_nummer.
     */
    public function ausListe(int $anlass, bool $anwenden = false, string $faellig = '', string $wer = ''): array {
        if (!Verzeichnis::importOffen() || Verzeichnis::importArt() !== 'recall') throw new \InvalidArgumentException('Es liegt keine Liste bereit. Bitte die Datei noch einmal einlesen.');
        if ($anlass > 0 && !isset($this->anlaesse()[$anlass])) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        if ($anwenden && $anlass < 1) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        $tag = $anwenden ? self::datum($faellig) : '';
        $o = ['zeilen' => 0, 'mail' => 0, 'sms' => 0, 'anrufen' => 0, 'ohne' => 0, 'nein' => 0, 'schon' => 0, 'kuerzlich' => 0, 'andere' => 0, 'fehlen' => 0] + Verzeichnis::importZahlen();
        // Zu einer Patientennummer gilt der älteste Eintrag, wie beim Einlesen des Verzeichnisses.
        $zeilen = $this->alle("SELECT p.rid, p.rid IS NOT NULL AND p.geburt <> '' AND i.geburt <> '' AND p.geburt <> i.geburt AS andere, " . str_replace(['x.fehler', 'x.quelle'], "''", $this->lage()) . " AS lage,
            EXISTS (SELECT 1 FROM posten a WHERE a.rid = p.rid AND a.anlass = CAST(? AS INTEGER) AND a.zusatz = '' AND a.stand IN ('offen', 'warte', 'unterwegs')) AS schon,
            EXISTS (SELECT 1 FROM posten a WHERE a.rid = p.rid AND a.anlass = CAST(? AS INTEGER) AND a.zusatz = '' AND a.stand = 'gesendet' AND a.gesendet > CAST(? AS INTEGER)) AS kuerzlich
            FROM v.imp i LEFT JOIN v.patienten p ON p.rid = (SELECT MIN(q.rid) FROM v.patienten q WHERE q.art = 'patient' AND q.nummer = i.nummer)", [$anlass, $anlass, time() - self::KUERZLICH * 86400]);
        $neu = [];
        foreach ($zeilen as $z) {
            $o['zeilen']++;
            $k = match (true) { $z['rid'] === null => 'fehlen', (bool)$z['andere'] => 'andere', $z['lage'] === 'weg' => 'verstorben', (bool)$z['schon'] => 'schon', (bool)$z['kuerzlich'] => 'kuerzlich', default => $z['lage'] };
            $o[$k]++;
            if (isset(['mail' => 1, 'sms' => 1, 'anrufen' => 1, 'ohne' => 1, 'nein' => 1][$k])) $neu[] = (int)$z['rid'];
        }
        if (!$anwenden) return $o;
        $this->sperre(function () use ($neu, $anlass, $tag, $wer): void {
            $st = $this->pdo->prepare('INSERT OR IGNORE INTO posten (rid, anlass, faellig, wer, erstellt) VALUES (?, ?, ?, ?, ?)');
            foreach ($neu as $rid) $st->execute([$rid, $anlass, $tag, $wer, time()]);
        });
        Verzeichnis::importAbbrechen();
        return $o;
    }

    // ---- Kontrollen aus Sono -------------------------------------------------------------------------------------------------

    /** Warten Meldungen aus Sono? (Der Dienst legt recall.sqlite dafür auch an, wenn die Seite noch nie geöffnet wurde.) */
    public static function sonoWartet(): bool { return self::meldungsDateien(self::$sono, 'json') !== [] || self::meldungsDateien(self::$sono, 'arbeit') !== []; }

    /** Meldungen im Ordner eines Moduls; der Ordner gehört ihm, deshalb nur gewöhnliche Dateien (und Verweise, die verworfen werden). */
    private static function meldungsDateien(string $ordner, string $endung): array {
        return array_slice(array_values(array_filter(@glob($ordner . '/recall-*.' . $endung) ?: [], static fn($f) => is_link($f) || is_file($f))), 0, self::SONO_JE_LAUF);
    }

    /**
     * Meldungen von Sono übernehmen (recall-<kennung>.json, Aufbau in docs/MODUL-SCHNITTSTELLE.md): Termin der vereinbarten Kontrolle, '' = keine, oder
     * „geloescht“ = die Untersuchung gibt es nicht mehr. Dieselbe Untersuchung ersetzt ihren eigenen Eintrag; eine spätere derselben Art erledigt den alten.
     * Zurückgezogen wird allein über die Kennung, auch wenn das Verzeichnis den Patienten inzwischen anders führt. Wer (noch) nicht mit Nummer und
     * Geburtsdatum im Verzeichnis steht, wartet SONO_WARTEN; danach verfällt die Meldung und wird gezählt. Angelegt wird hier nie ein Patient.
     * Liefert die Zahl der vorgemerkten Kontrollen.
     */
    public function sonoMeldungen(?int $jetzt = null): int {
        $sperre = @fopen($this->ordner . '/recall-sono.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return 0;                             // Seite und Dienst nie gleichzeitig
        try { return $this->sonoUebernehmen($jetzt ?? time()); } finally { fclose($sperre); }
    }

    private function sonoUebernehmen(int $jetzt): int {
        $n = 0;
        $offen = $alle = [];
        // Erst in Besitz nehmen, dann lesen: Was Sono inzwischen neu schreibt, liegt daneben und kommt beim nächsten Lauf dran.
        foreach (self::meldungsDateien(self::$sono, 'json') as $f) if (is_link($f)) { @unlink($f); $offen[] = self::meldungUngueltig($f); } else @rename($f, substr($f, 0, -4) . 'arbeit');
        foreach (self::meldungsDateien(self::$sono, 'arbeit') as $f) {
            $m = self::sonoLesen($f, $jetzt);
            if ($m === null) { @unlink($f); $offen[] = self::meldungUngueltig($f); } else $alle[] = ['datei' => $f] + $m;
        }
        // Zuerst alles zurückziehen, was für seine Untersuchung nicht mehr gilt (gelöscht, andere Art, anderer Termin); dann eintragen, älteste Untersuchung zuerst.
        $alle = array_values(array_filter($alle, function (array $m) use ($jetzt): bool {
            if (!$this->sperre(fn(): bool => $this->sonoZurueck($m['kennung'], $m['geloescht'] ? '' : 'zusatz <> ? OR faellig <> ?', $m['geloescht'] ? [] : [$m['zusatz'], $m['termin']], $jetzt))) return false;
            if ($m['geloescht']) @unlink($m['datei']);
            return !$m['geloescht'];
        }));
        usort($alle, static fn($a, $b) => [$a['untersucht'], $a['zeit']] <=> [$b['untersucht'], $b['zeit']]);
        foreach ($alle as $m) {
            $e = Verzeichnis::nachPatientennummer($m['nummer']);
            if ($e && (string)$e['geburt'] === $m['geburt']) {
                $was = $this->sonoEintragen((int)$e['rid'], $m, $jetzt);
                if ($was === 'warten') continue;                                                 // die alte Erinnerung ist gerade unterwegs: nächste Minute
                @unlink($m['datei']);
                if ($was === 'vor') $n++;
                continue;
            }
            // Solange die Zuordnung nicht stimmt, darf auch der frühere Eintrag dieser Untersuchung nicht hinaus.
            if (!$this->sperre(fn(): bool => $this->sonoZurueck($m['kennung'], '', [], $jetzt))) continue;
            $verfallen = $m['zeit'] < $jetzt - self::SONO_WARTEN;
            if ($m['termin'] === '' || $verfallen) @unlink($m['datei']);
            if ($m['termin'] !== '') $offen[] = [$m['kennung'], $m['nummer'], $m['zusatz'], $m['termin'], (int)$verfallen];
        }
        $this->offenMerken('sono', $offen, (bool)$alle);
        return $n;
    }

    /** Was eines Moduls gerade nicht zuzuordnen ist (für die Seite); $neu = es gab Meldungen. @param list<array{string,string,string,string,int}> $offen */
    private function offenMerken(string $woher, array $offen, bool $neu): void {
        if ($offen || $neu || $this->eins('SELECT 1 FROM sono_offen WHERE verfallen = 0 AND woher = ? LIMIT 1', [$woher])) $this->sperre(function () use ($woher, $offen): void {
            $this->tun('DELETE FROM sono_offen WHERE verfallen = 0 AND woher = ?', [$woher]);
            foreach ($offen as $o) $this->tun('INSERT OR REPLACE INTO sono_offen (kennung, nummer, zusatz, termin, verfallen, woher) VALUES (?, ?, ?, ?, ?, ?)', [...$o, $woher]);
        });
    }

    /** Zeile „nicht vorgemerkt“ für eine unbrauchbare Meldung; die Kennung hängt am Dateinamen, damit dieselbe Datei nie mehrfach zählt. */
    private static function meldungUngueltig(string $f): array { return [substr(hash('sha256', pathinfo($f, PATHINFO_FILENAME)), 0, 16), '', '', '', 1]; }

    /** Kontrollen, die nicht vorgemerkt sind, weil der Patient nicht sicher im Verzeichnis steht (verfallen = 1: es wird nicht mehr gewartet). @return list<array> */
    public function sonoOffen(string $woher = 'sono'): array { return $this->alle('SELECT * FROM sono_offen WHERE woher = ? ORDER BY verfallen DESC, termin', [$woher]); }
    public function sonoGesehen(string $woher = 'sono'): void { $this->tun('DELETE FROM sono_offen WHERE verfallen = 1 AND woher = ?', [$woher]); }

    /** Eine Meldung öffnen: Kennung aus dem Dateinamen und Inhalt; null = keine gewöhnliche Datei, falsches Format oder andere Kennung. @return array{string, array}|null */
    private static function meldungLesen(string $f): ?array {
        if (is_link($f) || !preg_match('/^recall-([0-9a-f]{16})\.(?:json|arbeit)$/D', basename($f), $k)) return null;
        $h = @fopen($f, 'rn');                        // n: eine untergeschobene Pipe hält den Dienst nicht an
        $d = $h && ((fstat($h)['mode'] ?? 0) & 0170000) === 0100000 ? json_decode((string)fread($h, 2048), true) : null;
        if ($h) fclose($h);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['kennung'] ?? '') !== $k[1]) return null;
        return [$k[1], $d];
    }

    private static function istTag(mixed $t): bool { return is_string($t) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $t, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }

    /** Eine Meldung aus Sono: jeder Wert geprüft; null = ungültig. */
    private static function sonoLesen(string $f, int $jetzt): ?array {
        [$k, $d] = self::meldungLesen($f) ?? ['', []];
        if ($k === '') return null;
        if (($d['geloescht'] ?? false) === true) return ['kennung' => $k, 'geloescht' => true];
        $tag = self::istTag(...);
        if (!is_string($d['nummer'] ?? null) || !preg_match('/^[0-9]{1,12}$/D', $d['nummer']) || !$tag($d['geburt'] ?? null) || !isset(self::SONO_ARTEN[is_string($d['art'] ?? null) ? $d['art'] : ''])) return null;
        if (!$tag($d['untersucht'] ?? null) || $d['untersucht'] > date('Y-m-d', $jetzt + 86400) || !is_string($d['termin'] ?? null) || !is_int($d['zeit'] ?? null)) return null;
        if ($d['termin'] !== '' && (!$tag($d['termin']) || $d['termin'] <= $d['untersucht'] || $d['termin'] > Zeiten::plus($d['untersucht'], 20 * 366))) return null;
        // Ein freier Befund kann jedes Organ sein: Er steht für sich, eine andere freie Untersuchung erledigt ihn nicht.
        return ['kennung' => $k, 'geloescht' => false, 'nummer' => $d['nummer'], 'geburt' => $d['geburt'], 'zusatz' => $d['art'] === 'frei' ? 'frei:' . $k : $d['art'], 'untersucht' => $d['untersucht'], 'termin' => $d['termin'], 'zeit' => min($d['zeit'], $jetzt)];
    }

    /** 'vor' = vorgemerkt, 'ok' = nichts (mehr) vorzumerken, 'warten' = später noch einmal. */
    private function sonoEintragen(int $rid, array $m, int $jetzt): string {
        return $this->sperre(function () use ($rid, $m, $jetzt): string {
            $anlass = $this->sonoAnlass($m['termin'] !== '');
            if ($anlass === 0) return 'ok';
            $wo = "rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = ?";
            $werte = [$rid, $anlass, $m['zusatz']];
            if ($this->eins("SELECT 1 FROM posten WHERE $wo AND stand = 'unterwegs'", $werte)) return 'warten';
            // Eintrag derselben Untersuchung bei einem anderen Patienten: Die Zuordnung wurde berichtigt.
            if (!$this->sonoZurueck($m['kennung'], 'rid <> CAST(? AS INTEGER)', [$rid], $jetzt)) return 'warten';
            $this->tun("UPDATE posten SET stand = 'erledigt', erledigt = CAST(? AS INTEGER), fehler = '', wer = ? WHERE $wo AND quelle <> ? AND stichtag <= ? AND stand IN ('offen', 'warte', 'gesendet')", [$jetzt, self::SONO_WER, ...$werte, $m['kennung'], $m['untersucht']]);
            if ($m['termin'] === '') return 'ok';
            if ($this->eins("SELECT 1 FROM posten WHERE $wo AND quelle <> ? AND stichtag > ? AND wer <> ?", [...$werte, $m['kennung'], $m['untersucht'], self::SONO_ZURUECK])) { $this->sonoZurueck($m['kennung'], '', [], $jetzt); return 'ok'; }
            // Für diese Untersuchung ist schon ein Termin vergeben, und nur das Datum der Kontrolle ändert sich: Der Eintrag zieht um und bleibt erledigt, statt noch einmal
            // zu erinnern. Wird der Termin abgesagt, ist er mit dem neuen Datum wieder offen. Liegt das alte Datum schon zurück, ist es eine neue Kontrolle.
            $this->tun("UPDATE posten SET faellig = ?, zusatz = ?, stichtag = ?, vorher = 'offen', versuch = 0 WHERE stand = 'erledigt' AND wer = ? AND quelle = ? AND rid = CAST(? AS INTEGER) AND (faellig <> ? OR zusatz <> ?) AND faellig >= ?",
                [$m['termin'], $m['zusatz'], $m['untersucht'], self::KALENDER, $m['kennung'], $rid, $m['termin'], $m['zusatz'], date('Y-m-d', $jetzt)]);
            // Steht der Termin schon da, bleibt er, wie er ist (offen, erinnert oder von der Praxis erledigt). Was Sono selbst erledigt oder zurückgezogen hatte, gilt wieder.
            $mit = [...$werte, $m['kennung'], $m['termin']];
            if ($this->eins("SELECT 1 FROM posten WHERE $wo AND quelle = ? AND faellig = ? AND (stand <> 'erledigt' OR wer NOT IN (?, ?))", [...$mit, self::SONO_WER, self::SONO_ZURUECK])) return 'ok';
            if ($alt = (int)$this->eins("SELECT MAX(id) FROM posten WHERE $wo AND quelle = ? AND faellig = ?", $mit)) {
                $this->tun("UPDATE posten SET stand = CASE WHEN gesendet > 0 THEN 'gesendet' ELSE 'offen' END, erledigt = 0, fehler = '', wer = ? WHERE id = CAST(? AS INTEGER)", [self::SONO_WER, $alt]);
                return $this->eins("SELECT 1 FROM posten WHERE id = CAST(? AS INTEGER) AND stand = 'offen'", [$alt]) ? 'vor' : 'ok';
            }
            $this->tun("INSERT INTO posten (rid, anlass, zusatz, quelle, faellig, stichtag, wer, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [...$mit, $m['untersucht'], self::SONO_WER, $jetzt]);
            return 'vor';
        });
    }

    /**
     * Einträge einer Untersuchung bzw. eines Briefs zurückziehen ($wo = welche davon, '' = alle). Ging dazu schon einmal eine Nachricht hinaus, bleiben sie als erledigt stehen:
     * Ihr Link zum Abbestellen muss weiter gelten. false = einer davon wird gerade verschickt, bitte später noch einmal.
     */
    private function sonoZurueck(string $kennung, string $wo, array $werte, int $jetzt, string $wer = self::SONO_ZURUECK): bool {
        $wo = 'quelle = ?' . ($wo !== '' ? " AND ($wo)" : '');
        $werte = [$kennung, ...$werte];
        if ($this->eins("SELECT 1 FROM posten WHERE $wo AND stand = 'unterwegs'", $werte)) return false;
        $this->tun("DELETE FROM posten WHERE $wo AND stand IN ('offen', 'warte') AND kennung = ''", $werte);
        $this->tun("UPDATE posten SET stand = 'erledigt', erledigt = CAST(? AS INTEGER), fehler = '', wer = ? WHERE $wo AND stand IN ('offen', 'warte', 'gesendet')", [$jetzt, $wer, ...$werte]);
        return true;
    }

    /** Der Anlass der Sono-Kontrollen (0 = keiner). Hat ihn die Praxis gelöscht und wird wieder eine Kontrolle vorgemerkt, kommt er zurück. */
    private function sonoAnlass(bool $anlegen): int {
        $id = (int)$this->eins("SELECT id FROM anlaesse WHERE quelle = 'sono' LIMIT 1");
        if ($id > 0 || !$anlegen) return $id;
        $a = self::SONO_ANLASS;
        if ($id = (int)$this->eins('SELECT id FROM anlaesse WHERE name = ? COLLATE NOCASE', [$a['name']])) {
            $this->tun("UPDATE anlaesse SET quelle = 'sono', vorlauf = CASE vorlauf WHEN 0 THEN CAST(? AS INTEGER) ELSE vorlauf END, text = CASE text WHEN '' THEN ? ELSE text END WHERE id = CAST(? AS INTEGER)", [$a['vorlauf'], $a['text'], $id]);
            return $id;
        }
        $this->tun("INSERT INTO anlaesse (name, symbol, art, vorlauf, text, quelle) VALUES (?, ?, ?, ?, ?, 'sono')", array_values($a));
        return (int)$this->pdo->lastInsertId();
    }

    // ---- Kontrollen aus Arztbriefen (Modul Dokumente) --------------------------------------------------------------------------

    /**
     * Kontrollen übernehmen, die jemand in Dokumente an einem Brief mit „Vormerken“ bestätigt hat (recall-<kennung>.json, docs/MODUL-SCHNITTSTELLE.md): Patientennummer,
     * Geburtsdatum, Anlass und Termin, nie etwas aus dem Brief. Jede Kontrolle steht für sich; „geloescht“ nimmt genau diese zurück. Der Patient muss mit
     * Nummer und Geburtsdatum im Verzeichnis stehen, sonst wartet die Meldung wie bei Sono. Von selbst schickt Dokumente nichts. Liefert die Zahl der neuen.
     */
    public function briefMeldungen(?int $jetzt = null): int {
        $jetzt ??= time();
        $sperre = @fopen($this->ordner . '/recall-brief.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return 0;
        try {
            $n = 0; $offen = []; $gab = false;
            foreach (self::meldungsDateien(self::$dokumente, 'json') as $f) if (is_link($f)) { @unlink($f); $offen[] = self::meldungUngueltig($f); } else @rename($f, substr($f, 0, -4) . 'arbeit');
            foreach (self::meldungsDateien(self::$dokumente, 'arbeit') as $f) {
                $gab = true;
                $m = self::briefLesen($f, $jetzt);
                if ($m === null) { @unlink($f); $offen[] = self::meldungUngueltig($f); continue; }
                if ($m['geloescht']) { if ($this->sperre(fn(): bool => $this->sonoZurueck('brief:' . $m['kennung'], '', [], $jetzt, self::BRIEF_ZURUECK))) @unlink($f); continue; }
                $e = Verzeichnis::nachPatientennummer($m['nummer']);
                if ($e && (string)$e['geburt'] === $m['geburt']) { $n += $this->briefEintragen((int)$e['rid'], $m, $jetzt); @unlink($f); continue; }
                if ($verfallen = $m['zeit'] < $jetzt - self::SONO_WARTEN) @unlink($f);
                $offen[] = [$m['kennung'], $m['nummer'], '', $m['termin'], (int)$verfallen];
            }
            $this->offenMerken('brief', $offen, $gab);
            return $n;
        } finally { fclose($sperre); }
    }

    private static function briefLesen(string $f, int $jetzt): ?array {
        [$k, $d] = self::meldungLesen($f) ?? ['', []];
        if ($k === '') return null;
        if (($d['geloescht'] ?? false) === true) return ['kennung' => $k, 'geloescht' => true];
        if (!is_string($d['nummer'] ?? null) || !preg_match('/^[0-9]{1,12}$/D', $d['nummer']) || !self::istTag($d['geburt'] ?? null) || !self::istTag($d['termin'] ?? null) || !is_int($d['zeit'] ?? null) || !is_int($d['anlass'] ?? null)) return null;
        $zeit = min($d['zeit'], $jetzt);
        if ($zeit < 1 || $d['termin'] < date('Y-m-d', $zeit - 86400) || $d['termin'] > Zeiten::plus(date('Y-m-d', $zeit), 20 * 366)) return null;
        return ['kennung' => $k, 'geloescht' => false, 'nummer' => $d['nummer'], 'geburt' => $d['geburt'], 'anlass' => $d['anlass'], 'termin' => $d['termin'], 'zeit' => $zeit];
    }

    /** 1 = neu vorgemerkt, 0 = diese Kontrolle steht schon da (gleich in welchem Stand). Andere Einträge des Patienten bleiben unberührt. */
    private function briefEintragen(int $rid, array $m, int $jetzt): int {
        return $this->sperre(function () use ($rid, $m, $jetzt): int {
            $q = 'brief:' . $m['kennung'];
            if ($this->eins('SELECT 1 FROM posten WHERE quelle = ?', [$q])) return 0;
            $anlass = $m['anlass'] > 0 ? (int)$this->eins('SELECT id FROM anlaesse WHERE id = CAST(? AS INTEGER)', [$m['anlass']]) : 0;
            if ($anlass === 0) $anlass = $this->briefAnlass();                  // keiner gewählt oder inzwischen gelöscht: der neutrale „Kontrolltermin“
            return $this->tun('INSERT INTO posten (rid, anlass, zusatz, quelle, faellig, wer, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?)', [$rid, $anlass, $q, $q, $m['termin'], self::BRIEF_WER, $jetzt]);
        });
    }

    private function briefAnlass(): int {
        if ($id = (int)$this->eins("SELECT id FROM anlaesse WHERE quelle = 'brief' LIMIT 1")) return $id;
        $a = self::BRIEF_ANLASS;
        if ($id = (int)$this->eins('SELECT id FROM anlaesse WHERE name = ? COLLATE NOCASE', [$a['name']])) { $this->tun("UPDATE anlaesse SET quelle = 'brief' WHERE id = CAST(? AS INTEGER) AND quelle = ''", [$id]); return $id; }
        $this->tun("INSERT INTO anlaesse (name, symbol, art, vorlauf, text, quelle) VALUES (?, ?, ?, ?, ?, 'brief')", array_values($a));
        return (int)$this->pdo->lastInsertId();
    }

    /** Anlässe zur Auswahl für das Modul Dokumente (erinnerung-anlaesse.json: Kennung, Name, Vorlauf in Wochen, Rhythmus; keine Patienten). „Kontrolltermin“ steht vorn, 0 = wird beim ersten Mal angelegt. */
    public function anlaesseMelden(): void {
        $ordner = array_filter([self::$dokumente, self::$auswertung], static fn(string $o): bool => @is_dir($o) && !is_link($o));
        if (!$ordner) return;
        $o = [];
        foreach ($this->anlaesse() as $id => $a) { $z = ['id' => $id, 'name' => (string)$a['name'], 'vorlauf' => (int)$a['vorlauf'], 'wann' => $a['art'] === 'eintrag' ? 'einmal' : self::rhythmus($a)] + ($a['fuer'] !== '' ? ['fuer' => (string)$a['fuer'], 'auto' => (bool)(int)$a['auto']] : []); if ($a['quelle'] === 'brief') array_unshift($o, $z); else $o[] = $z; }
        if (!in_array('brief', array_column($this->anlaesse(), 'quelle'), true)) array_unshift($o, ['id' => 0, 'name' => self::BRIEF_ANLASS['name'], 'vorlauf' => self::BRIEF_ANLASS['vorlauf'], 'wann' => 'einmal']);
        $json = static fn(array $l): string => (string)json_encode(['format' => 1, 'anlaesse' => $l], JSON_UNESCAPED_UNICODE);
        foreach ($ordner as $x) Bereiche::hinlegen($x . '/erinnerung-anlaesse.json', $json($x === self::$auswertung ? $this->mitDmp($o) : $o));   // das Modul liest sie (Gruppe des Ordners ist ph-core); keine Patienten
    }

    /** Für die Auswertung: Welcher Anlass ist der für DMP-Patienten ohne Termin („fuer“)? -1 = wird beim ersten Mal angelegt. */
    private function mitDmp(array $l): array {
        $id = (int)$this->eins("SELECT id FROM anlaesse WHERE quelle = 'dmp' LIMIT 1");
        foreach ($l as $i => $x) if ($id > 0 && $x['id'] === $id) $l[$i]['fuer'] = 'dmp';
        return $id > 0 ? $l : [...$l, ['id' => -1, 'name' => self::DMP_ANLASS['name'], 'vorlauf' => self::DMP_ANLASS['vorlauf'], 'wann' => 'einmal', 'fuer' => 'dmp']];
    }
    private function dmpAnlass(): int {
        if ($id = (int)$this->eins("SELECT id FROM anlaesse WHERE quelle = 'dmp' LIMIT 1")) return $id;
        $a = self::DMP_ANLASS;
        if ($id = (int)$this->eins("SELECT id FROM anlaesse WHERE name = ? COLLATE NOCASE AND quelle = ''", [$a['name']])) { $this->tun("UPDATE anlaesse SET quelle = 'dmp', text = ?, nachfassen = CASE nachfassen WHEN CAST(? AS INTEGER) THEN CAST(? AS INTEGER) ELSE nachfassen END WHERE id = CAST(? AS INTEGER)", [$a['text'], self::NACHFASSEN, self::DMP_NACHFASSEN, $id]); return $id; }      // schon von Hand angelegt: Name und Einstellungen bleiben, der Text nach außen nicht (er könnte die Krankheit nennen)
        $this->tun("INSERT INTO anlaesse (name, symbol, art, vorlauf, text, quelle, nachfassen) VALUES (?, ?, ?, ?, ?, 'dmp', CAST(? AS INTEGER))", [...array_values($a), self::DMP_NACHFASSEN]);
        return (int)$this->pdo->lastInsertId();
    }

    // ---- Auswahl aus dem Modul Auswertung („In den Recall“, „Anrufliste“) ---------------------------------------------------------

    /** Gründe, warum jemand aus einer Auswahl nicht vorgemerkt wurde; alles, was nicht hier steht, wurde vorgemerkt. */
    public const AUSWAHL_GRUND = ['schon' => 'schon vorgemerkt', 'verbraucht' => 'schon untersucht, steht nur einmal zu', 'kuerzlich' => 'vor Kurzem schon gefragt', 'nein' => 'möchten keine Erinnerungen', 'weg' => 'verstorben, nicht mehr bei uns oder zur Vertretung hier', 'fehlen' => 'nicht im Verzeichnis'];
    private const AUSWAHL_ZURUECK = 'Auswertung (zurückgenommen)';
    private const AUSWAHL_MERKEN = 5;
    private const AUSWAHL_MAX = 5000;       // Patienten je Auswahl („für alle eingeschriebenen vormerken“)
    private const AUSWAHL_ERGEBNISSE = 60;          // so viele stehen für die Auswertung bereit (recall-ergebnis.json): dort gibt es einen Klick je Zeile

    /**
     * Übernimmt jede Auswahl genau einmal. „recall“: wie von Hand vorgemerkt, die Nachricht geht nur mit Einwilligung, sonst steht der Eintrag unter „Ohne Ja“. „anruf“: Die Quelle anruf:<kennung>
     * hält den Eintrag unter „Bitte anrufen“, es geht keine Nachricht hinaus. „beide“: Wer Erinnerungen zugestimmt hat und E-Mail oder Handy hat, wie „recall“, sonst wie „anruf“. „weg“: Offene Einträge dieses Anlasses werden zurückgenommen (auswahlZurueck). Von selbst verschickt wird nur bei Anlässen mit dem Schalter „von selbst“, wie bei allen Vorgemerkten. @return int neu vorgemerkt
     */
    public function auswahlMeldungen(?int $jetzt = null): int {
        $jetzt ??= time(); $n = 0;
        if (!@is_dir(self::$auswertung) || !($alle = @glob(self::$auswertung . '/recall-auswahl-*.json') ?: [])) return 0;
        $sperre = @fopen($this->ordner . '/recall-auswahl.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return 0;
        try {
            // Der Name ist zufällig: Es zählt die Zeit im Inhalt, die älteste zuerst, bei gleicher „weg“ zuletzt. Sonst käme „Rückgängig“ vor der Auswahl an, die es zurücknimmt
            $folge = [];
            foreach ($alle as $f) if (($m = self::auswahlLesen($f, $jetzt)) === null) @unlink($f); else $folge[] = [$m['zeit'], $m['ziel'] === 'weg', $f];
            sort($folge);
            foreach (array_slice($folge, 0, 50) as [, , $f]) {
                $m = self::auswahlLesen($f, $jetzt);
                if ($m !== null && ($anlass = $this->auswahlAnlass($m['anlass'])) > 0) $n += $this->auswahlEintragen(['anlass' => $anlass] + $m, $jetzt);
                @unlink($f);
            }
        } finally { fclose($sperre); }
        return $n;
    }

    /** 0 = „Kontrolltermin“, -1 = „DMP-Kontrolle“, beide werden beim ersten Mal angelegt; Ergebnis 0 = diesen Anlass gibt es nicht. */
    private function auswahlAnlass(int $id): int { return $id === 0 ? $this->sperre(fn(): int => $this->briefAnlass()) : ($id === -1 ? $this->sperre(fn(): int => $this->dmpAnlass()) : (isset($this->anlaesse()[$id]) ? $id : 0)); }

    /** @return ?array{kennung:string, ziel:string, anlass:int, zeit:int, quartal:string, wer:string, nummern:list<string>, abstand:array<array-key, array{0:string,1:string,2:string}>, nur:array<array-key,true>} abstand: Nummer → [Abstand, letzte, hzv|kv]; nur: höchstens anpassen */
    private static function auswahlLesen(string $f, int $jetzt): ?array {
        if (is_link($f) || !preg_match('/^recall-auswahl-([0-9a-f]{16})\.json$/D', basename($f), $k)) return null;
        $h = @fopen($f, 'rn');
        $d = $h && ((fstat($h)['mode'] ?? 0) & 0170000) === 0100000 ? json_decode((string)stream_get_contents($h, 1 << 20), true) : null;
        if ($h) fclose($h);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['kennung'] ?? '') !== $k[1] || !in_array($d['ziel'] ?? '', ['recall', 'anruf', 'beide', 'weg'], true) || !is_int($d['anlass'] ?? null) || !is_string($d['wer'] ?? null)
            || !is_int($d['zeit'] ?? null) || $d['zeit'] < $jetzt - self::SONO_WARTEN || !is_array($d['nummern'] ?? null) || count($d['nummern']) > self::AUSWAHL_MAX || !is_array($d['abstand'] ?? []) || !is_array($d['nur'] ?? []) || !is_string($d['quartal'] ?? '') || !preg_match('/^(?:20\d\d-[1-4])?$/D', $d['quartal'] ?? '')) return null;
        foreach ($d['nummern'] as $x) if (!is_string($x) || !preg_match('/^[0-9]{1,12}$/D', $x)) return null;
        $da = array_fill_keys($d['nummern'], true);
        foreach ($d['abstand'] ?? [] as $nr => $x) if (!isset($da[$nr]) || !is_array($x) || !array_is_list($x) || count($x) !== 3 || !is_string($x[0]) || !preg_match(self::ABSTAND, $x[0])
            || !is_string($x[1]) || !preg_match('/^(?:(?:19|20)\d\d-(?:0[1-9]|1[0-2])(?:-(?:0[1-9]|[12]\d|3[01]))?)?$/D', $x[1]) || substr($x[1], 0, 7) > date('Y-m', $jetzt) || !in_array($x[2], ['hzv', 'kv'], true)) return null;
        foreach ($d['nur'] ?? [] as $x) if (!is_string($x) || !isset($da[$x])) return null;
        return ['quartal' => $d['quartal'] ?? '', 'abstand' => $d['abstand'] ?? [], 'nur' => array_fill_keys($d['nur'] ?? [], true), 'kennung' => $k[1], 'ziel' => $d['ziel'], 'anlass' => $d['anlass'], 'zeit' => $d['zeit'], 'wer' => mb_substr($d['wer'], 0, 80), 'nummern' => array_values(array_unique($d['nummern'], SORT_STRING))];
    }

    /**
     * „Will nicht mehr“, „ist schon da“: offene Einträge aus der Auswertung zurücknehmen. Verschicktes bleibt, fasst aber nicht mehr nach; was gerade hinausgeht, ebenso (hand = 2, siehe ergebnisse()).
     * Termine und von Hand Vorgemerktes bleiben. $quartal = nur dieses, '' = alle; $davor = alle früheren statt dieses. @return array{zurueck:int, bleibt:int, hand:int} hand = ein Eintrag von Hand steht noch da
     */
    private function auswahlZurueck(int $rid, int $anlass, int $jetzt, string $quartal, bool $davor = false): array {
        $wo = 'rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER)'; $w = [$rid, $anlass];
        $hand = (int)(bool)$this->eins("SELECT 1 FROM posten WHERE $wo AND auswahl = '' AND stand IN ('offen', 'warte', 'unterwegs')", $w);
        $wo .= " AND auswahl <> ''";
        if ($quartal !== '') { $wo .= $davor ? " AND quartal <> '' AND quartal < ?" : ' AND quartal = ?'; $w[] = $quartal; }
        $n = $this->tun("DELETE FROM posten WHERE $wo AND stand IN ('offen', 'warte') AND kennung = ''", $w);
        $n += $this->tun("UPDATE posten SET stand = 'erledigt', erledigt = CAST(? AS INTEGER), fehler = '', nach = '', wer = ? WHERE $wo AND stand IN ('offen', 'warte')", [$jetzt, self::AUSWAHL_ZURUECK, ...$w]);          // ihr Link zum Abbestellen gilt weiter
        $b = $this->tun("UPDATE posten SET hand = 2 WHERE $wo AND stand = 'unterwegs'", $w) + $this->tun("UPDATE posten SET nach = '' WHERE $wo AND stand = 'gesendet' AND nach <> ''", $w);
        return ['zurueck' => (int)($n > 0), 'bleibt' => (int)($n === 0 && $b > 0), 'hand' => $hand];
    }

    private function auswahlEintragen(array $m, int $jetzt): int {
        $quartal = ($this->anlaesse()[$m['anlass']]['quelle'] ?? '') === 'dmp' ? $m['quartal'] : '';          // nur dort zählt das Quartal
        $z = ['neu' => 0, 'anruf' => 0] + array_fill_keys(array_keys(self::AUSWAHL_GRUND), 0);          // „anruf“: so viele der neuen stehen auf der Anrufliste (nur bei „beide“)
        $rids = $platz = $nicht = [];         // nicht = Plätze in der Auswahl, die nirgends dazukamen, ohne Grund
        foreach ($m['nummern'] as $i => $nr) if (($e = Verzeichnis::nachPatientennummer($nr)) !== null) { $rids[(int)$e['rid']] = $e + ['auswahl' => $nr]; $platz[(int)$e['rid']] = $i; } elseif (!isset($m['nur'][$nr])) { $z['fehlen']++; $nicht[] = $i; }
        $heute = date('Y-m-d', $jetzt);
        $this->sperre(function () use ($m, $jetzt, $heute, $quartal, $rids, $platz, &$z, &$nicht): void {
            foreach ($rids as $rid => $e) {
                if ($m['ziel'] === 'weg') { foreach ($this->auswahlZurueck((int)$rid, $m['anlass'], $jetzt, $m['quartal']) as $was => $n) $z[$was] = ($z[$was] ?? 0) + $n; continue; }
                // Übrig aus einem früheren Quartal („zweimal erinnert“): Mit dem neuen fängt es von vorn an
                if ($quartal !== '' && $this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND stand = 'offen' AND quartal <> '' AND quartal < ?", [$rid, $m['anlass'], $quartal])) $this->auswahlZurueck((int)$rid, $m['anlass'], $jetzt, $quartal, true);
                // Eigener Abstand: Der Termin folgt aus der letzten Untersuchung; hat die Praxis seither etwas abgehakt oder einen Termin vergeben, zählt das
                [$abstand, $letzte, $von] = $m['ziel'] === 'recall' ? ($m['abstand'][$e['auswahl']] ?? ['', '', '']) : ['', '', ''];
                $statt = '';
                if ($abstand !== '' && ($x = $this->alle("SELECT erledigt, untersucht, letzte, wer, termin_ab FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = '' AND stand = 'erledigt' ORDER BY erledigt DESC, id DESC LIMIT 1", [$rid, $m['anlass']])[0] ?? null)) {
                    $am = self::untersucht($x);
                    // Untersucht im Dezember, abgehakt im Januar: Es zählt der Tag der Leistung, sonst ginge ein Kalenderjahr verloren. Nicht bei einem Termin (der Tag steht fest) und nicht, wenn die Leistung schon beim Vormerken bekannt war
                    if ($letzte !== '' && $letzte < $am && $letzte > $x['letzte'] && substr($letzte, 0, 7) >= substr(Zeiten::plus($am, -self::NACHGETRAGEN), 0, 7) && $x['wer'] !== self::KALENDER && !(int)$x['termin_ab']) $statt = $am;
                    else $letzte = max($letzte, $am);
                }
                $faellig = self::naechster($abstand, $letzte) ?: $heute;
                $grund = match (true) {
                    Verzeichnis::ohneAngebot($e) !== '' => 'weg',
                    (string)$this->eins('SELECT einw_erinnerung FROM v.patienten WHERE rid = CAST(? AS INTEGER)', [$rid]) === 'nein' => 'nein',
                    (bool)$this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND stand IN ('offen', 'warte', 'unterwegs')", [$rid, $m['anlass']]) => 'schon',
                    $abstand === 'einmal' && $letzte !== '' => 'verbraucht',
                    $quartal !== '' => $this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND stand = 'gesendet' AND quartal = ?", [$rid, $m['anlass'], $quartal]) ? 'kuerzlich' : 'neu',          // im Dezember für Januar gefragt: Das gilt für das erste Quartal, nicht für das vierte
                    (bool)$this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND stand = 'gesendet' AND gesendet > CAST(? AS INTEGER)", [$rid, $m['anlass'], $jetzt - self::KUERZLICH * 86400]) => 'kuerzlich',
                    default => 'neu',
                };
                if ($grund === 'schon' && $abstand !== '' && $this->anpassen($rid, $m['anlass'], $abstand, $letzte, $von, $heute, $m['wer'], $statt)) $z['angepasst'] = ($z['angepasst'] ?? 0) + 1;
                if (isset($m['nur'][$e['auswahl']])) continue;
                if ($grund === 'kuerzlich' && $faellig > $heute) $grund = 'neu';          // die Untersuchung war inzwischen, gemeint ist die nächste
                $z[$grund]++; if (!in_array($grund, ['neu', 'schon'], true)) $nicht[] = $platz[$rid];
                if ($grund === 'neu') $this->tun('INSERT INTO posten (rid, anlass, quelle, faellig, wer, erstellt, abstand, abstand_von, letzte, quartal, auswahl) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$rid, $m['anlass'], $m['ziel'] === 'anruf' ? 'anruf:' . $m['kennung'] : '', $faellig, $m['wer'], $jetzt, $abstand, $von, $letzte, $quartal, $m['kennung']]);
                if ($grund === 'neu' && $m['ziel'] === 'beide') $z['anruf'] += $this->sonstAnrufen((int)$this->pdo->lastInsertId(), $m['kennung']);
            }
        });
        $l = array_slice([['zeit' => $jetzt, 'ziel' => $m['ziel'], 'anlass' => $m['anlass'], 'wer' => $m['wer'], 'zahlen' => array_filter($z), 'kennung' => $m['kennung'], 'nicht' => count($m['nummern']) > 200 ? [] : $nicht], ...$this->auswahlAlle()], 0, self::AUSWAHL_ERGEBNISSE);
        $this->db->store('recall.auswahl', (string)json_encode($l, JSON_UNESCAPED_UNICODE));
        // Rückmeldung an die Auswertung: nur Zahlen, nie Nummern oder Namen
        Bereiche::hinlegen(self::$auswertung . '/recall-ergebnis.json', (string)json_encode(['format' => 1, 'ergebnisse' => array_map(static fn(array $x): array => ['kennung' => $x['kennung'] ?? '', 'zeit' => $x['zeit'], 'ziel' => $x['ziel'], 'zahlen' => (object)$x['zahlen'], 'nicht' => $x['nicht'] ?? []], $l)]));
        return $z['neu'];
    }
    /**
     * Schon vorgemerkt, und der Abstand ist jetzt ein anderer (in die HZV oder heraus) oder die Untersuchung war inzwischen. Verschoben wird nur, was erst später fällig ist und noch keinen Termin hat;
     * sonst gilt der neue Abstand für das nächste Mal. Von Hand gewählter Abstand und von Hand gesetztes Datum bleiben. $statt = Tag des Abhakens, für den $letzte die richtige Untersuchung nennt. @return bool etwas geändert
     */
    private function anpassen(int $rid, int $anlass, string $abstand, string $letzte, string $von, string $heute, string $wer, string $statt): bool {
        $x = $this->alle("SELECT * FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = '' AND stand = 'offen' AND quelle = ''", [$rid, $anlass])[0] ?? null;
        if (!$x || $x['abstand_von'] === 'hand') return false;
        if ($statt === '' || $x['letzte'] !== $statt) $letzte = max($letzte, (string)$x['letzte']);
        $neu = self::naechster($abstand, $letzte);
        $faellig = $neu !== '' && $x['faellig'] > $heute && $x['termin_tag'] === '' && $x['faellig'] === $this->berechnet($x) ? $neu : (string)$x['faellig'];
        if ($faellig === $x['faellig'] && $abstand === $x['abstand'] && $von === $x['abstand_von'] && $letzte === $x['letzte']) return false;
        $this->tun('UPDATE posten SET abstand = ?, abstand_von = ?, letzte = ?, faellig = ?, wer = ? WHERE id = CAST(? AS INTEGER)', [$abstand, $von, $letzte, $faellig, $wer, $x['id']]);
        return $faellig !== $x['faellig'] || ($x['abstand'] !== '' && $abstand !== $x['abstand']);
    }
    /** Termin, der sich aus der letzten Untersuchung ergibt; '' = keine bekannt. Steht etwas anderes im Eintrag, hat es jemand von Hand gesetzt. */
    private function berechnet(array $x): string {
        if ((string)$x['letzte'] === '') return '';
        if ((string)$x['abstand'] !== '') return self::naechster((string)$x['abstand'], (string)$x['letzte']);
        $a = $this->anlaesse()[$x['anlass']] ?? null;
        return $a ? self::termin($a, str_pad((string)$x['letzte'], 10, '-01'), true) : '';
    }
    /** Ab welchem Tag zählt bei diesem erledigten Eintrag der nächste? */
    private static function untersucht(array $x): string { return $x['untersucht'] !== '' ? (string)$x['untersucht'] : (new \DateTimeImmutable('@' . (int)$x['erledigt']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d'); }
    /** Ergebnis der letzten Übernahmen, nur Zahlen. @return list<array{zeit:int, ziel:string, anlass:int, wer:string, zahlen:array<string,int>}> */
    public function auswahlStand(): array { return array_slice($this->auswahlAlle(), 0, self::AUSWAHL_MERKEN); }
    private function auswahlAlle(): array { $w = json_decode((string)$this->db->setting('recall.auswahl'), true); return is_array($w) ? $w : []; }
    /** Neuer Eintrag ohne Weg für eine Nachricht (keine Zustimmung, weder E-Mail noch Handy): auf die Anrufliste. @return int 1 = ja */
    private function sonstAnrufen(int $id, string $kennung): int {
        if (in_array($this->eins('SELECT ' . $this->lage() . ' ' . $this->von() . ' WHERE x.id = CAST(? AS INTEGER)', [$id]), ['mail', 'sms'], true)) return 0;
        return $this->tun('UPDATE posten SET quelle = ? WHERE id = CAST(? AS INTEGER)', ['anruf:' . $kennung, $id]);
    }

    // ---- Schritte an einem Eintrag -------------------------------------------------------------------------------------------

    /** erledigt ($datum = Tag des Termins, sonst heute) | termin (erledigt, weil er dafür einen Termin hat: wird der abgesagt, ist sie wieder offen) | angerufen | spaeter ($datum, dazu $abstand: '' = wie der Anlass) | entfernen | nochmal (nach Fehler) | zurueck (aus der Warteliste) | offen (Erledigt zurücknehmen). Liefert die Meldung. */
    public function schritt(int $id, string $was, string $wer, string $datum = '', ?string $abstand = null): string {
        return $this->sperre(function () use ($id, $was, $wer, $datum, $abstand): string {
            $x = $this->alle('SELECT * FROM posten WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? null;
            if (!$x) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            if ($x['stand'] === 'unterwegs') throw new \InvalidArgumentException('Diese Nachricht wird gerade verschickt.');
            $setzen = fn(string $sql, array $w = []) => $this->tun("UPDATE posten SET $sql, wer = ? WHERE id = CAST(? AS INTEGER)", [...$w, $wer, $id]);
            $offen = $x['stand'] === 'offen';
            switch ($was) {
                case 'termin':
                    if ($x['termin_tag'] === '') throw new \InvalidArgumentException('Dazu gibt es keinen Termin mehr.');
                case 'erledigt':
                    if (!in_array($x['stand'], ['offen', 'gesendet', 'warte'], true)) throw new \InvalidArgumentException('Der Eintrag ist schon erledigt.');
                    $jetzt = time();
                    $tag = $was === 'termin' ? (string)$x['termin_tag'] : (self::istTag($datum) ? $datum : Zeiten::heute());          // Termin erst im Januar: Dann zählt das neue Jahr
                    $setzen("stand = 'erledigt', vorher = CASE stand WHEN 'gesendet' THEN 'gesendet' ELSE 'offen' END, erledigt = CAST(? AS INTEGER), termin_ab = CAST(? AS INTEGER), untersucht = ?", [$jetzt, $was === 'termin' ? 1 : 0, $tag]);          // „fehler“ bleibt: nach dem Zurücknehmen heißt es wieder „bitte anrufen“
                    [$a, $naechster, $zusatz] = $this->folge($x, $tag);
                    if ($naechster === '') return 'Erledigt.';
                    $this->tun('INSERT OR IGNORE INTO posten (rid, anlass, zusatz, faellig, wer, erstellt, abstand, abstand_von, letzte) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$x['rid'], $x['anlass'], $zusatz, $naechster, $wer, $jetzt, $x['abstand'], $x['abstand_von'], $tag]);
                    return 'Erledigt. Nächste Erinnerung ab ' . Zeiten::lang(self::ab($naechster, (int)$a['vorlauf'])) . '.';
                case 'offen':          // Erledigt zurücknehmen: wieder wie vorher, der dabei angelegte nächste Termin fällt weg, solange ihn niemand von Hand geändert hat; ein inzwischen angepasster Abstand bleibt
                    if ($x['stand'] !== 'erledigt') throw new \InvalidArgumentException('Der Eintrag ist nicht erledigt.');
                    if ($f = $this->folgeEintrag($x)) {
                        $this->tun('DELETE FROM posten WHERE id = CAST(? AS INTEGER)', [$f['id']]);
                        $setzen('abstand = ?, abstand_von = ?', [$f['abstand'], $f['abstand_von']]);
                    }
                    $neu = $x['vorher'] !== '' ? (string)$x['vorher'] : ((int)$x['gesendet'] > 0 ? 'gesendet' : 'offen');          // schon einmal erinnert und wieder fällig bleibt fällig
                    if ($neu === 'offen' && $this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = ? AND stand IN ('offen', 'warte', 'unterwegs')", [$x['rid'], $x['anlass'], $x['zusatz']]))
                        throw new \InvalidArgumentException('Für diesen Anlass ist schon wieder etwas vorgemerkt.');
                    $setzen("stand = ?, vorher = '', erledigt = 0, termin_ab = 0, untersucht = ''", [$neu]);
                    return 'Zurückgenommen: nicht erledigt.';
                case 'angerufen':
                    if (!$offen) throw new \InvalidArgumentException('Der Eintrag ist schon weiter.');
                    $setzen("stand = 'gesendet', weg = 'tel', gesendet = ?, nach = '', fehler = ''", [time()]);
                    return 'Vermerkt: angerufen.';
                case 'spaeter':
                    if (!$offen) throw new \InvalidArgumentException('Der Eintrag ist schon weiter.');
                    $d = self::datum($datum);
                    if ($abstand !== null && $abstand !== $x['abstand']) {
                        if ($abstand !== '' && !in_array($abstand, self::ABSTAND_WAHL, true)) throw new \InvalidArgumentException('Bitte die Auswahl prüfen.');
                        // Datum nicht angefasst: Es folgt dem neuen Abstand, wenn es erst später ist und die letzte Untersuchung bekannt. Auch „wie der Anlass“ ist eine Wahl von Hand
                        if ($d === $x['faellig'] && $d > Zeiten::heute()) $d = $this->berechnet(['abstand' => $abstand] + $x) ?: $d;
                        $setzen('abstand = ?, abstand_von = ?', [$abstand, 'hand']);
                        if ($d === $x['faellig']) return 'Gespeichert.';
                    }
                    $setzen("faellig = ?, versuch = 0, fehler = CASE fehler WHEN '" . self::OHNE_ANTWORT . "' THEN '' ELSE fehler END", [$d]);
                    return 'Verschoben auf ' . Zeiten::lang($d) . '.';
                case 'nochmal':
                    if (!$offen) throw new \InvalidArgumentException('Der Eintrag ist schon weiter.');
                    $setzen("fehler = ''");
                    return 'Wieder fällig.';
                case 'zurueck':
                    if ($x['stand'] !== 'warte') throw new \InvalidArgumentException('Zu spät: Diese Nachricht ist schon unterwegs.');
                    $setzen("stand = 'offen', frei = 0, hand = 1");          // nie mehr von selbst; mit einem Klick geht sie weiter hinaus
                    return 'Aus der Warteliste genommen.';
                case 'entfernen':
                    $this->tun('DELETE FROM posten WHERE id = CAST(? AS INTEGER)', [$id]);
                    return 'Entfernt.';
                default: throw new \InvalidArgumentException('Unbekannter Schritt.');
            }
        });
    }

    /** Der beim Abhaken angelegte nächste Eintrag, solange ihn niemand von Hand geändert hat; die Auswertung darf ihn angepasst haben. */
    private function folgeEintrag(array $x): ?array {
        $brief = str_starts_with((string)$x['quelle'], 'brief:');
        if ($x['quelle'] !== '' && !$brief) return null;
        $f = $this->alle("SELECT * FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND zusatz = ? AND quelle = '' AND erstellt = CAST(? AS INTEGER) AND stand = 'offen' AND kennung = '' AND id <> CAST(? AS INTEGER)",
            [$x['rid'], $x['anlass'], $brief ? '' : $x['zusatz'], $x['erledigt'], $x['id']])[0] ?? null;
        return $f && $f['faellig'] === $this->berechnet($f) && ($f['abstand_von'] !== 'hand' || [$f['abstand'], $f['abstand_von']] === [$x['abstand'], $x['abstand_von']]) ? $f : null;
    }

    /** Der Termin, wegen dem abgehakt ist, findet an einem anderen Tag statt: Der nächste Eintrag richtet sich danach. */
    private function terminVerlegt(int $id, string $tag): void {
        $this->sperre(function () use ($id, $tag): void {
            $x = $this->alle("SELECT * FROM posten WHERE id = CAST(? AS INTEGER) AND stand = 'erledigt'", [$id])[0] ?? null;
            if (!$x || ($alt = self::untersucht($x)) === $tag) return;
            $f = $this->folgeEintrag($x);
            if ($f && $f['letzte'] === $alt && ($neu = $this->berechnet(['letzte' => $tag] + $f)) !== '') $this->tun('UPDATE posten SET letzte = ?, faellig = ? WHERE id = CAST(? AS INTEGER)', [$tag, $neu, $f['id']]);
            $this->tun('UPDATE posten SET untersucht = ? WHERE id = CAST(? AS INTEGER)', [$tag, $id]);
        });
    }

    /** Nächster Termin, wenn der Eintrag am Tag $tag erledigt wurde: [Anlass, Termin ('' = keiner), zusatz]. */
    private function folge(array $x, string $tag): array {
        $a = $this->anlaesse()[$x['anlass']] ?? null;
        $brief = str_starts_with((string)$x['quelle'], 'brief:');
        // Den nächsten Termin einer Sono-Kontrolle bestimmt die nächste Untersuchung, nicht der Rhythmus des Anlasses.
        return [$a, $a && ($x['quelle'] === '' || $brief) ? ((string)$x['abstand'] !== '' ? self::naechster((string)$x['abstand'], $tag) : self::termin($a, $tag, true)) : '', $brief ? '' : (string)$x['zusatz']];
    }

    // ---- Ein Patient (Patientenkarte und Übersicht; nur mit dem Recht auf den Recall, nie an Module) ------------------------------

    /**
     * Was für diesen Patienten im Recall steht, Dringendes zuerst: [{id, text, art: faellig|erinnert|warte|spaeter, erledigt: darf abgehakt werden}].
     * „spaeter“ zeigt nur die Übersicht. Erinnertes bleibt stehen, bis es jemand abhakt, höchstens ein Jahr.
     */
    public function fuerPatient(int $rid, ?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $o = [];
        if (Verzeichnis::ohneAngebot(['rid' => $rid]) !== '') return $o;
        foreach ($this->alle('SELECT x.*, a.name AS anlassname, a.vorlauf, a.terminart, x.faellig <= ' . self::DRAN . " AS dran FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.rid = CAST(? AS INTEGER)
            AND (x.stand IN ('offen', 'warte', 'unterwegs') OR (x.stand = 'gesendet' AND x.gesendet > CAST(? AS INTEGER))) ORDER BY x.faellig, x.id", [$heute, $rid, (int)strtotime($heute . ' 12:00:00') - 366 * 86400]) as $x) {
            $z = self::zusatz((string)$x['zusatz']);
            $name = $x['anlassname'] . ($z !== '' ? ' ' . $z : '');
            $tag = static fn(int $t): string => date(date('Y', $t) === substr($heute, 0, 4) ? 'd.m.' : 'd.m.Y', $t);
            [$art, $text] = match (true) {
                $x['stand'] === 'gesendet' => ['erinnert', $name . ': ' . ($x['weg'] === 'tel' ? 'angerufen' : 'erinnert') . ' am ' . $tag((int)$x['gesendet'])],
                $x['stand'] !== 'offen' => ['warte', $name . ': Erinnerung wird verschickt'],
                (bool)$x['dran'] => ['faellig', $name . ' fällig' . ($x['faellig'] > $heute ? ' am ' . Zeiten::lang($x['faellig']) : '')],
                default => ['spaeter', $name . ' ab ' . Zeiten::lang(self::ab((string)$x['faellig'], (int)$x['vorlauf']))],
            };
            $o[] = ['id' => (int)$x['id'], 'name' => $name, 'text' => $text, 'art' => $art, 'erledigt' => $x['stand'] !== 'unterwegs', 'termin' => ['art' => (string)$x['terminart'], 'ab' => max($heute, (string)$x['faellig'])]];
        }
        $rang = ['faellig' => 0, 'erinnert' => 1, 'warte' => 2, 'spaeter' => 3];
        usort($o, static fn($a, $b) => $rang[$a['art']] <=> $rang[$b['art']]);
        return $o;
    }

    /** Fällige Anlässe dieser Patienten (Hausbesuche: Bewohner des Heims): rid => Namen. @param list<int> $rids @return array<int, list<string>> */
    public function faelligVon(array $rids, ?string $heute = null): array {
        $o = [];
        $rids = array_filter($rids, static fn($r): bool => Verzeichnis::ohneAngebot(['rid' => (int)$r]) === '');
        foreach (array_chunk(array_map('intval', $rids), 400) as $teil) foreach ($this->alle('SELECT x.rid, x.zusatz, a.name FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.rid IN (' . implode(',', $teil) . ")
            AND x.stand = 'offen' AND x.faellig <= " . self::DRAN . ' ORDER BY x.faellig, x.id', [$heute ?? Zeiten::heute()]) as $x) $o[(int)$x['rid']][] = trim($x['name'] . ' ' . self::zusatz((string)$x['zusatz']));
        return $o;
    }

    /**
     * Schritt an der Patientenkarte: erledigt | offen (zurücknehmen). Der Eintrag muss zu diesem Patienten gehören. War er schon so (doppelter Klick, zweiter PC,
     * Karte von vorhin), geschieht nichts, und es gibt nichts zurückzunehmen. @return array{string, bool} Meldung, hat dieser Klick etwas geändert?
     */
    public function schrittFuer(int $rid, int $id, string $was, string $wer): array {
        $x = $this->alle('SELECT rid, stand FROM posten WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? null;
        if (!in_array($was, ['erledigt', 'offen'], true) || !$x || $rid < 1 || (int)$x['rid'] !== $rid) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if ($was === 'erledigt' && $x['stand'] === 'erledigt') return ['Das war schon erledigt.', false];
        if ($was === 'offen' && $x['stand'] !== 'erledigt') return ['Das ist schon zurückgenommen.', false];
        $o = $this->schritt($id, $was, $wer);
        $this->merken();
        return [$o, true];
    }

    // ---- Warteliste ----------------------------------------------------------------------------------------------------------

    /** Beim letzten schicken() ausgelassen, weil Nummer oder Adresse einem Heim gehört (stehen mit Grund unter „Bitte anrufen“). */
    public int $uebersprungen = 0;

    /** Fällige eines Anlasses (oder nur einen Eintrag) in die Warteliste stellen; $frei > 0 = von selbst, frühestens dann, ohne die Abgewählten. Liefert die Zahl der Einträge. */
    public function schicken(int $anlass, string $wer, int $nur = 0, int $frei = 0): int {
        $ids = array_column($this->liste($nur > 0 ? 0 : $anlass, 'faellig', 100000), null, 'id');
        if ($nur > 0) $ids = array_intersect_key($ids, [$nur => 1]);
        if ($frei > 0) $ids = array_filter($ids, static fn($x) => (int)$x['hand'] === 0 && (int)$x['versuch'] < 2);          // eine dritte Nachricht nie von selbst
        $this->uebersprungen = 0;
        return $this->sperre(function () use ($ids, $wer, $frei): int {
            $n = 0;
            foreach ($ids as $id => $x) {
                $p = in_array($x['lage'], ['mail', 'sms'], true) ? Verzeichnis::eintrag((int)$x['rid']) : null;
                $fremd = $p ? self::fremd($p, $x['lage'] === 'mail' ? (string)$p['email'] : Verzeichnis::handyVon($p)) : '';
                $ok = $this->tun("UPDATE posten SET stand = ?, fehler = ?, wer = ?, frei = CAST(? AS INTEGER), termin_zeit = 0, termin_url = '', bogen_url = '' WHERE id = CAST(? AS INTEGER) AND stand = 'offen'",          // termin_k bleibt: Wählt er noch über den Link der ersten Nachricht, zählt es
                     [$fremd === '' ? 'warte' : 'offen', $fremd, $wer, $fremd === '' ? $frei : 0, $id]);
                if ($fremd === '') $n += $ok; else $this->uebersprungen += $ok;
            }
            return $n;
        });
    }

    public function allesZurueck(): int { return $this->tun("UPDATE posten SET stand = 'offen', frei = 0 WHERE stand = 'warte'"); }

    /**
     * Wurden die Daten aus einer Sicherung zurückgeholt? Dann legt die Wiederherstellung diese Datei dazu (sicherung.py, HALT_DATEI): Was seit der Sicherung schon hinausging,
     * steht hier nicht und ginge sonst ein zweites Mal hinaus. Es geht erst weiter, wenn ein Admin bestätigt.
     */
    public function zurueckgeholt(): bool { clearstatcache(true, $f = $this->ordner . '/wiederhergestellt'); return is_file($f); }
    public const ZURUECKGEHOLT = 'Angehalten: Die Daten kommen aus einer Sicherung. Was danach schon verschickt wurde, steht hier nicht und ginge sonst noch einmal hinaus. Bitte die Listen kurz durchsehen.';

    /** Wartet etwas darauf, von selbst hinauszugehen? (Hinweis auf der Startseite) */
    public function selbstOffen(): bool { return $this->wartend() > 0 || array_filter($this->anlaesse(), static fn($a) => (int)$a['auto'] === 1) !== []; }

    /** '' = läuft; sonst der Grund („Von Hand angehalten“ oder die Fehlermeldung). */
    public function angehalten(): string { return $this->zurueckgeholt() ? self::ZURUECKGEHOLT : (string)$this->db->setting('recall.halt'); }

    public function anhalten(bool $an, string $grund = 'Von Hand angehalten.'): void {
        $this->db->store('recall.halt', $an ? $grund : '');
        if (!$an && $this->zurueckgeholt() && !@unlink($this->ordner . '/wiederhergestellt')) throw new \RuntimeException('Die Bestätigung ließ sich nicht speichern.');
        if (!$an) $this->db->store('recall.fehler', '0');
    }

    /** Zugang zum Abbestellen: Adresse des Briefkastens ('' = fehlt), frisch = vor kurzem abgeglichen. @return array{url:string, frisch:bool} */
    public static function briefkasten(?int $jetzt = null): array {
        $d = json_decode((string)@file_get_contents(self::$meldungen . '/recall-briefkasten.json', false, null, 0, 4096), true);
        $url = is_array($d) && ($d['format'] ?? 0) === 1 && ($d['abbestellen'] ?? false) === true && is_string($d['url'] ?? null) && preg_match('#^https://[A-Za-z0-9.-]{3,200}(:\d{2,5})?(/[A-Za-z0-9/_.-]{0,100})?$#D', $d['url']) ? rtrim($d['url'], '/') : '';
        return ['url' => $url, 'frisch' => $url !== '' && (int)($d['zeit'] ?? 0) > ($jetzt ?? time()) - self::BK_FRISCH];
    }

    /** Wie viele Nachrichten heute schon hinaus sind: alle E-Mails der Module (Rechnungen, Dokumente …) und die SMS des Recalls. */
    private function heuteZahl(int $jetzt): int {
        $tag = (int)strtotime(date('Y-m-d', $jetzt) . ' 00:00:00');
        $d = json_decode((string)@file_get_contents(self::$tagesstand, false, null, 0, 4096), true);
        $mails = is_array($d) && ($d['tag'] ?? '') === date('Y-m-d', $jetzt) ? max(0, (int)($d['mail'] ?? 0)) : 0;
        $eigene = $this->alle("SELECT weg, COUNT(DISTINCT kennung) AS n, COUNT(DISTINCT CASE WHEN stand = 'unterwegs' THEN kennung END) AS u FROM posten WHERE uebergeben >= CAST(? AS INTEGER) AND weg IN ('mail', 'sms') GROUP BY weg", [$tag]);
        $e = array_column($eigene, null, 'weg');
        return max($mails + (int)($e['mail']['u'] ?? 0), (int)($e['mail']['n'] ?? 0)) + (int)($e['sms']['n'] ?? 0);
    }

    /** Darf an diesem Tag verschickt werden? Nur an Praxistagen, damit jemand ans Telefon geht; ohne eingetragene Sprechzeiten Montag bis Freitag. */
    private function versandtag(string $d): bool {
        return implode('', $this->zeiten->woche()['sprech']) === '' ? (int)date('N', (int)strtotime($d . ' 12:00:00')) <= 5 : $this->zeiten->offenAm($d) !== [];
    }

    private function imFenster(int $jetzt, array $e): bool { $h = (int)date('G', $jetzt); return $h >= $e['von'] && $h < $e['bis'] && $this->versandtag(date('Y-m-d', $jetzt)); }

    /** Zahl der wartenden Nachrichten (je Patient eine). */
    public function wartend(): int { return (int)$this->eins("SELECT COUNT(DISTINCT rid) FROM posten WHERE stand = 'warte'"); }

    /** Voraussichtliches Ende der Warteliste (0 = leer oder nicht absehbar). */
    public function fertig(?int $jetzt = null): int {
        $n = $this->wartend();
        if ($n === 0) return 0;
        $e = $this->einstellungen();
        $t = $jetzt ?? time();
        $heute = $this->heuteZahl($t);
        $t = max($t, (int)$this->eins("SELECT MIN(f) FROM (SELECT MAX(frei) AS f FROM posten WHERE stand = 'warte' GROUP BY rid)"));
        for ($tage = 0; $tage < 120; $tage++) {
            $d = date('Y-m-d', $t);
            $beginn = max($t, (int)strtotime("$d {$e['von']}:00:00"));
            $ende = (int)strtotime("$d {$e['bis']}:00:00");
            if ($beginn < $ende && $this->versandtag($d)) {
                $geht = min(max(0, $e['je_tag'] - $heute), (int)floor(($ende - $beginn) * $e['je_stunde'] / 3600));
                if ($geht >= $n) return $beginn + (int)ceil($n * 3600 / $e['je_stunde']);
                $n -= $geht;
            }
            $heute = 0;
            $t = (int)strtotime($d . ' 00:00:00 +1 day');
        }
        return 0;
    }

    /** Was die Warteliste gerade aufhält ('' = nichts). */
    public function hindernis(?int $jetzt = null): string {
        $jetzt ??= time();
        if (($h = $this->angehalten()) !== '') return $h;
        $bk = self::briefkasten($jetzt);
        if ($bk['url'] === '') return 'Es wird nichts verschickt: Zum Abbestellen fehlt der Briefkasten im Modul Fragebogen, oder er ist zu alt.';
        if (!$bk['frisch']) return 'Der Briefkasten ist gerade nicht erreichbar. Der Versand geht weiter, sobald er antwortet.';
        $e = $this->einstellungen();
        if ($this->heuteZahl($jetzt) >= $e['je_tag']) return 'Die Grenze für heute ist erreicht. Morgen geht es weiter.';
        if (!$this->imFenster($jetzt, $e)) return 'Verschickt wird an Praxistagen von ' . $e['von'] . ' bis ' . $e['bis'] . ' Uhr.';
        return '';
    }

    /** Ein Lauf des Dienstes (jede Minute). @return array<string,int> nur Zahlen, fürs Protokoll */
    public function lauf(?int $jetzt = null): array {
        $jetzt ??= time();
        $this->zurueckgeholteFreigeben($jetzt);
        $o = ['abbestellt' => $this->abbestellungen($jetzt), 'aus Sono vorgemerkt' => $this->sonoMeldungen($jetzt), 'aus Dokumente vorgemerkt' => $this->briefMeldungen($jetzt), 'aus der Auswertung vorgemerkt' => $this->auswahlMeldungen($jetzt), 'mit Termin erledigt' => $this->kalenderMeldungen($jetzt), 'gesendet' => 0, 'fehler' => 0, 'uebergeben' => 0];
        [$o['gesendet'], $o['fehler']] = $this->ergebnisse($jetzt);
        $o['unzustellbar'] = $this->unzustellbar($jetzt);
        $o['noch einmal fällig'] = $this->nachfassen($jetzt);
        $o['auf der Tagesliste'] = $this->tagesliste($jetzt);
        $this->ruhen();
        $this->merken();
        $this->anlaesseMelden();
        // Im Verzeichnis gelöschte Patienten und solche, deren Nummer beim Einlesen an jemand anderen ging (der hat eine neue Kennung): ihre Einträge gehen mit.
        if ($this->verzeichnisDa()) {
            $this->tun("DELETE FROM posten WHERE stand <> 'unterwegs' AND rid NOT IN (SELECT rid FROM v.patienten WHERE art = 'patient')");
            foreach (['abbestellt', 'fruehere', 'unzustellbar', 'vorschlag_weg'] as $t) $this->tun("DELETE FROM $t WHERE rid NOT IN (SELECT rid FROM v.patienten WHERE art = 'patient')");
        }
        if ($this->wartend() === 0 || $this->hindernis($jetzt) !== '') return $o;
        $e = $this->einstellungen();
        $abstand = 3600 / $e['je_stunde'];
        $letzte = (int)$this->eins('SELECT MAX(uebergeben) FROM posten');
        $stunde = (int)$this->eins('SELECT COUNT(DISTINCT kennung) FROM posten WHERE uebergeben > CAST(? AS INTEGER)', [$jetzt - 3600]);
        // Gleichmäßig verteilt statt alles zu Beginn der Stunde (20 s Spielraum, weil der Dienst nicht sekundengenau startet).
        $geht = min($jetzt - $letzte + 20 >= $abstand ? 1 : 0, $e['je_stunde'] - $stunde, $e['je_tag'] - $this->heuteZahl($jetzt));
        $url = self::briefkasten($jetzt)['url'];
        $this->linksAnfordern($jetzt);
        for ($i = 0; $i < $geht; $i++) {
            $was = $this->naechste($url, $e, $jetzt);
            if ($was === '') break;
            if ($was === 'uebergeben') $o['uebergeben']++; else $i--;          // zurückgestellt: der Nächste ist dran
        }
        return $o;
    }

    /**
     * Warum an diese Nummer oder Adresse nichts von selbst geht ('' = es darf): Sie gehört einem Heim oder jemandem, dem der Patient die Auskunft entzogen hat.
     * Teilt er sie mit einer Auskunftsperson, geht die Erinnerung hinaus. Ohne Namen von Personen.
     */
    private static function fremd(array $p, string $an): string { $f = Verzeichnis::fremderKontakt($p, $an); return $f && ($f['fest'] || $f['widerrufen']) ? $f['satz'] : ''; }

    /** Die nächste Nachricht übergeben. '' = keine mehr, 'zurueck' = Einwilligung oder Weg fehlt inzwischen. */
    private function naechste(string $url, array $e, int $jetzt): string {
        return $this->sperre(function () use ($url, $e, $jetzt): string {
            // Alle Einträge eines Patienten gehen zusammen: erst, wenn auch der letzte davon freigegeben ist und sein Terminlink da ist oder nicht mehr kommt
            $rid = $this->eins("SELECT x.rid FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.stand = 'warte' GROUP BY x.rid HAVING MAX(x.frei) <= CAST(? AS INTEGER)
                AND MAX(" . self::MIT_LINK . " AND x.termin_url = '' AND (x.termin_zeit = 0 OR x.termin_zeit > CAST(? AS INTEGER))) = 0 ORDER BY " . self::DRAN_ZUERST . " LIMIT 1", [$jetzt, $jetzt - self::LINK_WARTEN]);
            if ($rid === false) return '';
            $rid = (int)$rid;
            $weg = (string)$this->eins('SELECT ' . $this->lage() . ' ' . $this->von() . " WHERE x.rid = CAST(? AS INTEGER) AND x.stand = 'warte' ORDER BY x.id LIMIT 1", [$rid]);
            $p = in_array($weg, ['mail', 'sms'], true) ? Verzeichnis::eintrag($rid) : null;
            $an = $p ? ($weg === 'mail' ? (string)$p['email'] : Verzeichnis::handyVon($p)) : '';
            if ($an !== '' && ($fremd = self::fremd($p, $an)) !== '') {      // nie von selbst an ein Heim: steht mit Grund unter „Bitte anrufen“, zählt nicht als gescheiterter Versand
                $this->tun("UPDATE posten SET stand = 'offen', fehler = ? WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'", [$fremd, $rid]);
                return 'zurueck';
            }
            if ($an === '') { $this->tun("UPDATE posten SET stand = 'offen', frei = 0 WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'", [$rid]); return 'zurueck'; }
            $kennung = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
            $link = $url . '/a/' . $kennung;
            $posten = $this->alle("SELECT x.zusatz, x.termin_url, x.bogen_url, x.termin_k, x.kennung, a.text AS atext FROM posten x JOIN anlaesse a ON a.id = x.anlass WHERE x.rid = CAST(? AS INTEGER) AND x.stand = 'warte' ORDER BY x.id", [$rid]);
            foreach (array_filter(array_unique(array_column($posten, 'kennung'))) as $alt) $this->tun('INSERT OR IGNORE INTO fruehere (kennung, rid) VALUES (?, ?)', [$alt, $rid]);
            $eigen = array_values(array_filter(array_column($posten, 'termin_url')))[0] ?? '';
            // Kam die Nummer oder Adresse nur aus einem Anliegen oder Fragebogen und hat sie niemand bestätigt, bleibt offen, woran erinnert wird
            if (!($weg === 'mail' ? Verzeichnis::seineAdresse($p, $an) : Verzeichnis::seineNummer($p, $an))) { $posten = []; $eigen = ''; }          // auch der eigene Terminlink und der Fragebogen gehen nur an ihn
            if ($eigen !== '') $e['termin'] = $eigen;
            $mitBogen = array_values(array_filter($posten, static fn(array $x): bool => $x['bogen_url'] !== ''));
            if ($mitBogen) $e['fragebogen'] = $mitBogen[0]['bogen_url'];
            $job = $weg === 'mail' ? ['art' => 'mail', 'an' => [$an], 'betreff' => $e['betreff'], 'text' => $this->text($e['mail'], $link, $e, self::worum($posten, $this->organ())), 'abbestellen' => $link, 'marke' => self::marke($kennung)]
                : ['art' => 'sms', 'an' => $an, 'text' => $this->sms($link, $e, $posten)];
            if (!str_contains($job['text'], $link)) {            // ältere eigene Texte: nie ohne Abmeldelink, und schon gar nicht leer
                $this->anhalten(true, 'Angehalten: Im Text der ' . ($weg === 'mail' ? 'E-Mail' : 'SMS') . ' fehlt der Link zum Abbestellen. Bitte unter Einstellungen {{abbestellen}} in eine eigene Zeile schreiben.');
                return '';
            }
            $this->tun("UPDATE posten SET stand = 'unterwegs', weg = ?, kennung = ?, marke = ?, an = ?, uebergeben = ?, frei = 0 WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'",
                [$weg, $kennung, $weg === 'mail' ? self::marke($kennung) : '', $weg === 'mail' ? self::adressWert($an) : '', $jetzt, $rid]);
            self::ablegen(self::datei($kennung), $job);        // scheitert das, nimmt die Sperre alles zurück
            // Gleich melden, nicht erst mit dem Ergebnis: Bucht jemand sofort, gälte sonst der Link nicht mehr, den er gerade liest. Kommt sie nicht an, folgt „nicht dabei“ (bogenFehlt)
            foreach ($mitBogen as $i => $x) {
                $this->bogenMelden((string)$x['termin_k'], $mit = $i === 0 && str_contains($job['text'], (string)$x['bogen_url']), $jetzt);
                if (!$mit) $this->tun("UPDATE posten SET bogen_url = '' WHERE kennung = ? AND termin_k = ?", [$kennung, $x['termin_k']]);
            }
            return 'uebergeben';
        });
    }

    /** Dateiname des Auftrags: nicht die Kennung selbst – wer den Ordner sieht, soll niemanden abmelden können. */
    private static function datei(string $kennung): string { return substr(hash('sha256', 'recall|' . $kennung), 0, 32); }

    private static function ablegen(string $name, array $job): void {
        $tmp = self::$ausgang . '/.' . $name . '.neu';
        if (@file_put_contents($tmp, (string)json_encode($job, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false || !@chmod($tmp, 0660) || !@rename($tmp, self::$ausgang . '/' . $name . '.json')) {
            @unlink($tmp);
            throw new \RuntimeException('Nachrichten-Ausgang nicht beschreibbar.');
        }
    }

    /** Ergebnisse des Nachrichten-Dienstes übernehmen. @return array{int,int} gesendet, gescheitert */
    private function ergebnisse(int $jetzt): array {
        $gut = $schlecht = 0;
        foreach ($this->alle("SELECT kennung, MAX(uebergeben) AS zeit FROM posten WHERE stand = 'unterwegs' GROUP BY kennung") as $x) {
            $basis = self::$ausgang . '/' . self::datei((string)$x['kennung']);
            $d = json_decode((string)@file_get_contents($basis . '.ergebnis', false, null, 0, 4096), true);
            if (!is_array($d)) {
                if (is_file($basis . '.zurueck') || is_file($basis . '.json') || (int)$x['zeit'] > $jetzt - 7200) continue;
                $d = ['stand' => 'fehler', 'meldung' => 'Ob die Nachricht ankam, ist unklar.'];          // Auftrag weg, kein Ergebnis: nie von selbst noch einmal
            }
            if (($d['stand'] ?? '') === 'gesendet') {
                $this->tun("UPDATE posten SET stand = 'gesendet', gesendet = ?, versuch = versuch + 1, nach = COALESCE((SELECT CASE WHEN a.nachfassen > 0 AND posten.hand <> 2 THEN date(?, '+' || (7 * a.nachfassen) || ' days') ELSE '' END FROM anlaesse a WHERE a.id = posten.anlass), '')
                    WHERE kennung = ? AND stand = 'unterwegs'", [(int)($d['zeit'] ?? $jetzt), date('Y-m-d', $jetzt), $x['kennung']]);
                $this->tun("UPDATE posten SET bogen_url = ? WHERE kennung = ? AND bogen_url <> ''", [self::BOGEN_DABEI, $x['kennung']]);
                $gut++;
                $this->db->store('recall.fehler', '0');
            } else {
                $grund = mb_substr(is_string($d['meldung'] ?? null) && $d['meldung'] !== '' ? $d['meldung'] : 'Nicht verschickt.', 0, 200);
                $this->tun("UPDATE posten SET stand = CASE hand WHEN 2 THEN 'erledigt' ELSE 'offen' END, erledigt = CASE hand WHEN 2 THEN CAST(? AS INTEGER) ELSE erledigt END, fehler = ? WHERE kennung = ? AND stand = 'unterwegs'", [$jetzt, $grund, $x['kennung']]);          // hand 2 = inzwischen zurückgenommen
                $this->bogenFehlt('kennung', (string)$x['kennung'], $jetzt);
                $schlecht++;
                $n = (int)$this->db->setting('recall.fehler') + 1;
                $this->db->store('recall.fehler', (string)$n);
                if ($n >= self::FEHLER_HALT && $this->angehalten() === '') $this->anhalten(true, 'Angehalten: ' . $n . ' Nachrichten nacheinander wurden nicht verschickt. Letzte Meldung: ' . $grund);
            }
            @unlink($basis . '.ergebnis');
            @unlink($basis . '.zurueck');          // ging in demselben Augenblick doch noch hinaus
        }
        return [$gut, $schlecht];
    }

    /** Abbestellungen aus dem Briefkasten (Fragebogen legt je Kennung recall-abbestellt-<kennung>.json {format, kennung, stand weg|doch, zeit} ab). */
    private function abbestellungen(int $jetzt): int {
        $n = 0;
        foreach (@glob(self::$meldungen . '/recall-abbestellt-*.json') ?: [] as $f) {
            $d = json_decode((string)@file_get_contents($f, false, null, 0, 4096), true);
            $k = is_array($d) && ($d['format'] ?? 0) === 1 && is_string($d['kennung'] ?? null) && preg_match('/^[A-Za-z0-9_-]{22}$/D', $d['kennung']) ? $d['kennung'] : '';
            $rid = $k !== '' ? $this->eins('SELECT rid FROM posten WHERE kennung = ? LIMIT 1', [$k]) : false;
            foreach (['abbestellt', 'fruehere'] as $t) if ($rid === false && $k !== '') $rid = $this->eins("SELECT rid FROM $t WHERE kennung = ?", [$k]);
            if ($rid !== false && ($e = Verzeichnis::eintrag((int)$rid)) && $e['art'] === 'patient') {
                if (($d['stand'] ?? '') === 'doch') $this->dochNicht($k, $e);
                elseif ((string)$e['einw_erinnerung'] !== 'nein') { $this->abbestellen($k, $e, $jetzt); $n++; }
            }
            @unlink($f);
        }
        return $n;
    }

    private function abbestellen(string $kennung, array $e, int $jetzt): void {
        $rid = (int)$e['rid'];
        $vorher = ['stand' => (string)$e['einw_erinnerung'], 'quelle' => (string)$e['einw_erinnerung_quelle'], 'zeit' => (int)$e['einw_erinnerung_zeit'], 'wer' => (string)$e['einw_erinnerung_wer']];
        Verzeichnis::einwilligungSetzen($rid, 'nein', 'abbestellt', 'Patient', $jetzt, 'erinnerung');
        $this->tun('INSERT OR REPLACE INTO abbestellt (kennung, rid, zeit, vorher) VALUES (?, ?, ?, ?)', [$kennung, $rid, $jetzt, (string)json_encode($vorher)]);
        $this->tun("UPDATE posten SET stand = 'offen', frei = 0 WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'", [$rid]);
    }

    /** „War ein Versehen“: der frühere Stand kommt zurück – nur, wenn seitdem niemand etwas anderes eingetragen hat. */
    private function dochNicht(string $kennung, array $e): void {
        $a = $this->alle('SELECT * FROM abbestellt WHERE kennung = ?', [$kennung])[0] ?? null;
        $v = $a ? json_decode((string)$a['vorher'], true) : null;
        if (!is_array($v) || (string)$e['einw_erinnerung'] !== 'nein' || (string)$e['einw_erinnerung_quelle'] !== 'abbestellt' || (int)$e['einw_erinnerung_zeit'] !== (int)$a['zeit']) return;
        if ($v['stand'] === 'ja') Verzeichnis::einwilligungSetzen((int)$e['rid'], 'ja', (string)$v['quelle'], (string)$v['wer'], (int)$v['zeit'], 'erinnerung');
        $this->tun('DELETE FROM abbestellt WHERE kennung = ?', [$kennung]);
    }
}
