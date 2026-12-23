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
 * wird beim Einreihen und noch einmal beim Übergeben. Mehrere Anlässe eines Patienten = eine Nachricht. Der Text nennt nie den Anlass.
 */
final class Recall {
    private const FASSUNG = 1;
    public const ARTEN = ['monat' => 'Jedes Jahr in einem Monat', 'abstand' => 'Wiederkehrend nach Monaten', 'einmalig' => 'Einmalig', 'eintrag' => 'Termin je Patient'];
    public const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    public const SYMBOLE = ['glocke', 'spritze', 'checkliste', 'sono-abdomen', 'sono-aorta', 'herz', 'lunge', 'tropfen', 'kalender', 'person'];
    public const MAX_ANLAESSE = 40;
    public const KUERZLICH = 60;            // Tage: So lange wird dieselbe Person beim Einlesen nicht noch einmal für denselben Anlass vorgemerkt
    public const BK_FRISCH = 900;           // Sekunden: So alt darf die letzte Meldung des Briefkastens vor einem Versand sein
    public const FEHLER_HALT = 3;           // so viele Fehlschläge nacheinander halten die Warteliste an
    public const JE_STUNDE_MAX = 60;
    public const JE_TAG_MAX = 1500;
    public const VORGABE = ['je_stunde' => 20, 'je_tag' => 200, 'von' => 8, 'bis' => 19, 'termin' => '',
        'betreff' => 'Erinnerung von Ihrer Praxis',
        'mail' => "Guten Tag,\n\nwir möchten Sie an einen Termin in unserer Praxis erinnern. Bitte melden Sie sich bei uns.\n\nTelefon: {{praxis_telefon}}\nOnline buchen: {{termin}}\n\n{{signatur}}\n\nKeine Erinnerungen mehr? Ein Klick genügt:\n{{abbestellen}}",
        'sms' => "{{praxis}}: Wir möchten Sie an einen Termin in unserer Praxis erinnern.\nTel. {{praxis_telefon}}\nKeine Erinnerungen mehr: {{abbestellen}}"];
    public const PLATZHALTER = ['praxis', 'praxis_telefon', 'termin', 'signatur', 'abbestellen'];
    public const SMS_MAX = 320;
    private const MUSTER = [['Grippeimpfung', 'spritze', 'monat', 10, 0], ['Gesundheitsuntersuchung', 'checkliste', 'abstand', 0, 36], ['Sono-Kontrolle', 'sono-abdomen', 'eintrag', 0, 0],
        ['Aortenscreening', 'sono-aorta', 'einmalig', 0, 0], ['Impfung auffrischen', 'spritze', 'abstand', 0, 120]];

    /** Nur Tests: Ausgang der Nachrichten, Stand des Nachrichten-Dienstes, Meldungen des Fragebogens. */
    public static string $ausgang = '/var/spool/praxisherz/nachrichten/recall';
    public static string $tagesstand = '/var/lib/praxisherz/nachrichten/tag.json';
    public static string $meldungen = '/var/spool/praxisherz/arbeitsplatz/fragebogen';

    private \PDO $pdo;

    /** @param array{name:string, telefon:string, signatur:string} $praxis */
    public function __construct(private Database $db, private Zeiten $zeiten, string $ordner, private array $praxis = ['name' => '', 'telefon' => '', 'signatur' => '']) {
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
            if ((int)$this->pdo->query('PRAGMA user_version')->fetchColumn() < 1) {
                $this->pdo->exec("CREATE TABLE anlaesse (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, symbol TEXT NOT NULL, art TEXT NOT NULL, monat INTEGER NOT NULL DEFAULT 0, abstand INTEGER NOT NULL DEFAULT 0)");
                $this->pdo->exec("CREATE TABLE posten (id INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, anlass INTEGER NOT NULL, faellig TEXT NOT NULL, stand TEXT NOT NULL DEFAULT 'offen',
                    weg TEXT NOT NULL DEFAULT '', kennung TEXT NOT NULL DEFAULT '', uebergeben INTEGER NOT NULL DEFAULT 0, gesendet INTEGER NOT NULL DEFAULT 0, erledigt INTEGER NOT NULL DEFAULT 0,
                    fehler TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', erstellt INTEGER NOT NULL)");
                // Je Patient und Anlass höchstens ein offener Eintrag: dieselbe Liste zweimal einlesen schickt nichts doppelt.
                $this->pdo->exec("CREATE UNIQUE INDEX posten_offen ON posten (rid, anlass) WHERE stand IN ('offen', 'warte', 'unterwegs')");
                $this->pdo->exec('CREATE INDEX posten_stand ON posten (anlass, stand, faellig)');
                $this->pdo->exec('CREATE INDEX posten_kennung ON posten (kennung)');
                $this->pdo->exec('CREATE INDEX posten_zeit ON posten (uebergeben)');
                $this->pdo->exec("CREATE TABLE abbestellt (kennung TEXT PRIMARY KEY, rid INTEGER NOT NULL, zeit INTEGER NOT NULL, vorher TEXT NOT NULL)");
                $st = $this->pdo->prepare('INSERT INTO anlaesse (name, symbol, art, monat, abstand) VALUES (?, ?, ?, ?, ?)');
                foreach (self::MUSTER as $m) $st->execute($m);
                $this->pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
            }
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
            'von' => $zahl('von', 0, 22, 'Von'), 'bis' => $zahl('bis', 1, 23, 'Bis'), 'termin' => $t('termin', 300), 'betreff' => $t('betreff', 150), 'mail' => $t('mail', 4000), 'sms' => $t('sms', 1000)];
        if ($o['bis'] <= $o['von']) throw new \InvalidArgumentException('Uhrzeit: „bis“ muss nach „von“ liegen.');
        if ($o['termin'] !== '' && (!filter_var($o['termin'], FILTER_VALIDATE_URL) || !str_starts_with($o['termin'], 'https://'))) throw new \InvalidArgumentException('Terminbuchung: bitte eine Adresse, die mit https:// beginnt.');
        if ($o['betreff'] === '' || preg_match('/[\x00-\x1f\x7f]/', $o['betreff']) || str_contains($o['betreff'], '{{')) throw new \InvalidArgumentException('Bitte einen Betreff ohne Platzhalter eintragen.');
        foreach (['mail' => 'E-Mail', 'sms' => 'SMS'] as $k => $was) {
            if (preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $o[$k])) throw new \InvalidArgumentException("$was: Der Text enthält Steuerzeichen.");
            if (!preg_match('/\{\{\s*abbestellen\s*\}\}/', $o[$k])) throw new \InvalidArgumentException("$was: Der Platzhalter {{abbestellen}} muss im Text bleiben. Ohne ihn können sich Patienten nicht abmelden.");
            preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $o[$k], $m);
            if ($fremd = array_diff($m[1], self::PLATZHALTER)) throw new \InvalidArgumentException("$was: Den Platzhalter {{" . reset($fremd) . '}} gibt es nicht.');
        }
        $lang = mb_strlen($this->text($o['sms'], 'https://' . str_repeat('x', 65), $o));
        if ($lang > self::SMS_MAX) throw new \InvalidArgumentException("SMS: Der Text ist mit Link $lang Zeichen lang, erlaubt sind " . self::SMS_MAX . '.');
        $this->db->store('recall.einst', (string)json_encode($o, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Text mit eingesetzten Angaben; eine Zeile, deren Platzhalter leer bleibt, entfällt ganz. */
    public function text(string $vorlage, string $link, ?array $einst = null): string {
        $werte = ['praxis' => $this->praxis['name'] !== '' ? $this->praxis['name'] : 'Ihre Praxis', 'praxis_telefon' => $this->praxis['telefon'], 'termin' => ($einst ?? $this->einstellungen())['termin'],
            'signatur' => $this->praxis['signatur'], 'abbestellen' => $link];
        $zeilen = array_filter(explode("\n", $vorlage), static function (string $z) use ($werte): bool {
            foreach ($werte as $k => $w) if ($w === '' && preg_match('/\{\{\s*' . $k . '\s*\}\}/', $z)) return false;
            return true;
        });
        return Texte::einsetzen(implode("\n", $zeilen), $werte);
    }

    // ---- Anlässe -------------------------------------------------------------------------------------------------------------

    /** @return array<int, array> */
    public function anlaesse(): array { return array_column($this->alle('SELECT * FROM anlaesse ORDER BY id'), null, 'id'); }

    public static function rhythmus(array $a): string {
        return match ($a['art']) {
            'monat' => 'jedes Jahr im ' . self::MONATE[(int)$a['monat']],
            'abstand' => (int)$a['abstand'] % 12 === 0 ? ((int)$a['abstand'] === 12 ? 'jedes Jahr' : 'alle ' . intdiv((int)$a['abstand'], 12) . ' Jahre') : ((int)$a['abstand'] === 1 ? 'jeden Monat' : 'alle ' . (int)$a['abstand'] . ' Monate'),
            'einmalig' => 'einmalig', default => 'nach Eintrag',
        };
    }

    public function anlassSpeichern(int $id, array $in): int {
        $name = trim((string)preg_replace('/\s+/u', ' ', is_string($in['name'] ?? null) ? $in['name'] : ''));
        $art = is_string($in['art'] ?? null) ? $in['art'] : '';
        $symbol = in_array($in['symbol'] ?? '', self::SYMBOLE, true) ? $in['symbol'] : 'glocke';
        if ($name === '' || mb_strlen($name) > 40 || preg_match('/[\x00-\x1f\x7f<>]/u', $name)) throw new \InvalidArgumentException('Bitte einen Namen eintragen (höchstens 40 Zeichen).');
        if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Bitte wählen, wie oft erinnert wird.');
        $monat = $art === 'monat' ? (int)($in['monat'] ?? 0) : 0;
        $abstand = $art === 'abstand' ? (int)($in['abstand'] ?? 0) : 0;
        if ($art === 'monat' && !isset(self::MONATE[$monat])) throw new \InvalidArgumentException('Bitte einen Monat wählen.');
        if ($art === 'abstand' && ($abstand < 1 || $abstand > 240)) throw new \InvalidArgumentException('Abstand: 1 bis 240 Monate.');
        return $this->sperre(function () use ($id, $name, $symbol, $art, $monat, $abstand): int {
            if ($this->eins('SELECT 1 FROM anlaesse WHERE name = ? COLLATE NOCASE AND id <> CAST(? AS INTEGER)', [$name, $id])) throw new \InvalidArgumentException('Diesen Anlass gibt es schon.');
            if ($id > 0) {
                if (!$this->eins('SELECT 1 FROM anlaesse WHERE id = CAST(? AS INTEGER)', [$id])) throw new \InvalidArgumentException('Diesen Anlass gibt es nicht mehr.');
                $this->tun('UPDATE anlaesse SET name = ?, symbol = ?, art = ?, monat = ?, abstand = ? WHERE id = CAST(? AS INTEGER)', [$name, $symbol, $art, $monat, $abstand, $id]);
                return $id;
            }
            if ((int)$this->eins('SELECT COUNT(*) FROM anlaesse') >= self::MAX_ANLAESSE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_ANLAESSE . ' Anlässe.');
            $this->tun('INSERT INTO anlaesse (name, symbol, art, monat, abstand) VALUES (?, ?, ?, ?, ?)', [$name, $symbol, $art, $monat, $abstand]);
            return (int)$this->pdo->lastInsertId();
        });
    }

    /** Anlass mit allen Einträgen löschen; was gerade verschickt wird, muss erst fertig sein. */
    public function anlassLoeschen(int $id): void {
        $this->sperre(function () use ($id): void {
            if ($this->eins("SELECT 1 FROM posten WHERE anlass = CAST(? AS INTEGER) AND stand = 'unterwegs'", [$id])) throw new \InvalidArgumentException('Gerade werden noch Nachrichten verschickt. Bitte in ein paar Minuten noch einmal.');
            $this->tun('DELETE FROM posten WHERE anlass = CAST(? AS INTEGER)', [$id]);
            $this->tun('DELETE FROM anlaesse WHERE id = CAST(? AS INTEGER)', [$id]);
        });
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
        if ($a['art'] !== 'abstand') return '';
        $ziel = (int)substr($heute, 0, 4) * 12 + (int)substr($heute, 5, 2) - 1 + (int)$a['abstand'];
        $erster = sprintf('%04d-%02d-01', intdiv($ziel, 12), $ziel % 12 + 1);
        return substr($erster, 0, 8) . sprintf('%02d', min((int)substr($heute, 8, 2), (int)date('t', (int)strtotime($erster . ' 12:00:00'))));
    }

    // ---- Lage je Patient -----------------------------------------------------------------------------------------------------

    /** mail | sms | anrufen (kein Weg oder nicht zustellbar) | ohne (nie gefragt) | nein (abgelehnt) | weg (nicht mehr im Verzeichnis). */
    private function lage(): string {
        if (!$this->verzeichnisDa()) return "'weg'";
        return "CASE WHEN p.rid IS NULL THEN 'weg' WHEN p.einw_erinnerung = 'nein' THEN 'nein' WHEN p.einw_erinnerung <> 'ja' THEN 'ohne' WHEN x.fehler <> '' THEN 'anrufen' "
            . "WHEN p.email <> '' AND p.einw <> 'nein' THEN 'mail' "
            . "WHEN p.einw_sms <> 'nein' AND (p.handy <> '' OR EXISTS (SELECT 1 FROM v.telefone t WHERE t.rid = p.rid AND t.schluessel GLOB '491[567]*')) THEN 'sms' ELSE 'anrufen' END";
    }

    private function von(): string { return 'FROM posten x ' . ($this->verzeichnisDa() ? "LEFT JOIN v.patienten p ON p.rid = x.rid AND p.art = 'patient'" : ''); }

    /** Zahlen je Anlass: faellig (jetzt schickbar), spaeter, ohne, nein, anrufen, warte, geschickt, erledigt. @return array<int, array<string,int>> */
    public function zahlen(?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $leer = ['faellig' => 0, 'spaeter' => 0, 'ohne' => 0, 'nein' => 0, 'anrufen' => 0, 'warte' => 0, 'geschickt' => 0, 'erledigt' => 0];
        $o = array_map(static fn() => $leer, $this->anlaesse());
        foreach ($this->alle('SELECT x.anlass, x.stand, x.faellig <= ? AS dran, ' . $this->lage() . ' AS lage, COUNT(*) AS n ' . $this->von() . ' GROUP BY 1, 2, 3, 4', [$heute]) as $z) {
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
            'faellig' => "stand = 'offen' AND lage IN ('mail', 'sms') AND faellig <= ?", 'anrufen' => "stand = 'offen' AND lage = 'anrufen' AND faellig <= ?",
            'spaeter' => "stand = 'offen' AND lage IN ('mail', 'sms', 'anrufen') AND faellig > ?", 'ohne' => "stand = 'offen' AND lage = 'ohne' AND ? <> ''", 'nein' => "stand = 'offen' AND lage = 'nein' AND ? <> ''",
            'warte' => "stand IN ('warte', 'unterwegs') AND ? <> ''", 'geschickt' => "stand = 'gesendet' AND ? <> ''", 'erledigt' => "stand = 'erledigt' AND ? <> ''", default => '? IS NULL',
        };
        $ord = match ($gruppe) { 'geschickt' => 'gesendet DESC', 'erledigt' => 'erledigt DESC', 'warte' => "stand = 'warte', id", default => 'faellig, nachname COLLATE NOCASE, vorname COLLATE NOCASE' };
        return $this->alle('SELECT * FROM (SELECT x.*, a.name AS anlassname, p.vorname, p.nachname, p.nummer, p.geburt, ' . $this->lage() . ' AS lage ' . $this->von()
            . " JOIN anlaesse a ON a.id = x.anlass WHERE p.rid IS NOT NULL) WHERE $wo" . ($anlass > 0 ? ' AND anlass = ' . $anlass : '') . " ORDER BY $ord, id LIMIT " . $max, [$heute]);
    }

    /** Zahl für die Seitenleiste merken (heute fällig, ohne die, denen das Ja fehlt): Jede Seite zeigt sie, zählen soll nicht jede. */
    public function merken(): void {
        $n = 0;
        foreach ($this->zahlen() as $z) $n += $z['faellig'] + $z['anrufen'];
        if ((string)$this->db->setting('recall.zahl') !== (string)$n) $this->db->store('recall.zahl', (string)$n);
    }

    // ---- Vormerken -----------------------------------------------------------------------------------------------------------

    private static function datum(string $d): string {
        $iso = Verzeichnis::datum($d);
        if ($iso === '') throw new \InvalidArgumentException('Fällig ab: bitte ein Datum wie 01.10.2027.');
        if ($iso > date('Y-m-d', time() + 25 * 366 * 86400) || $iso < '2020-01-01') throw new \InvalidArgumentException('Fällig ab: Das Datum liegt zu weit weg.');
        return $iso;
    }

    /** Einen Patienten vormerken; gibt es schon einen offenen Eintrag für den Anlass, gilt das neue Datum. */
    public function vormerken(int $rid, int $anlass, string $faellig, string $wer): void {
        $faellig = self::datum($faellig);
        $e = Verzeichnis::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Diesen Patienten gibt es im Verzeichnis nicht mehr.');
        if (!isset($this->anlaesse()[$anlass])) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        $this->sperre(function () use ($rid, $anlass, $faellig, $wer): void {
            if ($this->eins("SELECT 1 FROM posten WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND stand IN ('warte', 'unterwegs')", [$rid, $anlass])) throw new \InvalidArgumentException('Die Erinnerung steht gerade in der Warteliste.');
            if ($this->tun("UPDATE posten SET faellig = ?, wer = ?, fehler = '' WHERE rid = CAST(? AS INTEGER) AND anlass = CAST(? AS INTEGER) AND stand = 'offen'", [$faellig, $wer, $rid, $anlass]) === 0)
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
        $zeilen = $this->alle("SELECT p.rid, p.rid IS NOT NULL AND p.geburt <> '' AND i.geburt <> '' AND p.geburt <> i.geburt AS andere, " . str_replace('x.fehler', "''", $this->lage()) . " AS lage,
            EXISTS (SELECT 1 FROM posten a WHERE a.rid = p.rid AND a.anlass = CAST(? AS INTEGER) AND a.stand IN ('offen', 'warte', 'unterwegs')) AS schon,
            EXISTS (SELECT 1 FROM posten a WHERE a.rid = p.rid AND a.anlass = CAST(? AS INTEGER) AND a.stand = 'gesendet' AND a.gesendet > CAST(? AS INTEGER)) AS kuerzlich
            FROM v.imp i LEFT JOIN v.patienten p ON p.rid = (SELECT MIN(q.rid) FROM v.patienten q WHERE q.art = 'patient' AND q.nummer = i.nummer)", [$anlass, $anlass, time() - self::KUERZLICH * 86400]);
        $neu = [];
        foreach ($zeilen as $z) {
            $o['zeilen']++;
            $k = match (true) { $z['rid'] === null => 'fehlen', (bool)$z['andere'] => 'andere', (bool)$z['schon'] => 'schon', (bool)$z['kuerzlich'] => 'kuerzlich', default => $z['lage'] };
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

    // ---- Schritte an einem Eintrag -------------------------------------------------------------------------------------------

    /** erledigt | angerufen | spaeter ($datum) | entfernen | nochmal (nach Fehler) | zurueck (aus der Warteliste) | offen (Erledigt zurücknehmen). Liefert die Meldung. */
    public function schritt(int $id, string $was, string $wer, string $datum = ''): string {
        return $this->sperre(function () use ($id, $was, $wer, $datum): string {
            $x = $this->alle('SELECT * FROM posten WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? null;
            if (!$x) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            if ($x['stand'] === 'unterwegs') throw new \InvalidArgumentException('Diese Nachricht wird gerade verschickt.');
            $setzen = fn(string $sql, array $w = []) => $this->tun("UPDATE posten SET $sql, wer = ? WHERE id = CAST(? AS INTEGER)", [...$w, $wer, $id]);
            $offen = $x['stand'] === 'offen';
            switch ($was) {
                case 'erledigt':
                    if (!in_array($x['stand'], ['offen', 'gesendet', 'warte'], true)) throw new \InvalidArgumentException('Der Eintrag ist schon erledigt.');
                    $setzen("stand = 'erledigt', erledigt = ?, fehler = ''", [time()]);
                    $a = $this->anlaesse()[$x['anlass']] ?? null;
                    $naechster = $a ? self::termin($a, Zeiten::heute(), true) : '';
                    if ($naechster === '') return 'Erledigt.';
                    $this->tun('INSERT OR IGNORE INTO posten (rid, anlass, faellig, wer, erstellt) VALUES (?, ?, ?, ?, ?)', [$x['rid'], $x['anlass'], $naechster, $wer, time()]);
                    return 'Erledigt. Nächste Erinnerung ab ' . Zeiten::lang($naechster) . '.';
                case 'angerufen':
                    if (!$offen) throw new \InvalidArgumentException('Der Eintrag ist schon weiter.');
                    $setzen("stand = 'gesendet', weg = 'tel', gesendet = ?, fehler = ''", [time()]);
                    return 'Vermerkt: angerufen.';
                case 'spaeter':
                    if (!$offen) throw new \InvalidArgumentException('Der Eintrag ist schon weiter.');
                    $d = self::datum($datum);
                    $setzen('faellig = ?', [$d]);
                    return 'Verschoben auf ' . Zeiten::lang($d) . '.';
                case 'nochmal':
                    if (!$offen) throw new \InvalidArgumentException('Der Eintrag ist schon weiter.');
                    $setzen("fehler = ''");
                    return 'Wieder fällig.';
                case 'zurueck':
                    if ($x['stand'] !== 'warte') throw new \InvalidArgumentException('Zu spät: Diese Nachricht ist schon unterwegs.');
                    $setzen("stand = 'offen'");
                    return 'Aus der Warteliste genommen.';
                case 'entfernen':
                    $this->tun('DELETE FROM posten WHERE id = CAST(? AS INTEGER)', [$id]);
                    return 'Entfernt.';
                default: throw new \InvalidArgumentException('Unbekannter Schritt.');
            }
        });
    }

    // ---- Warteliste ----------------------------------------------------------------------------------------------------------

    /** Fällige eines Anlasses (oder nur einen Eintrag) in die Warteliste stellen. Liefert die Zahl der Einträge. */
    public function schicken(int $anlass, string $wer, int $nur = 0): int {
        $ids = array_column($this->liste($nur > 0 ? 0 : $anlass, 'faellig', 100000), 'id');
        if ($nur > 0) $ids = array_values(array_intersect($ids, [$nur]));
        return $this->sperre(function () use ($ids, $wer): int {
            $n = 0;
            foreach ($ids as $id) $n += $this->tun("UPDATE posten SET stand = 'warte', fehler = '', wer = ? WHERE id = CAST(? AS INTEGER) AND stand = 'offen'", [$wer, $id]);
            return $n;
        });
    }

    public function allesZurueck(): int { return $this->tun("UPDATE posten SET stand = 'offen' WHERE stand = 'warte'"); }

    /** '' = läuft; sonst der Grund („Von Hand angehalten“ oder die Fehlermeldung). */
    public function angehalten(): string { return (string)$this->db->setting('recall.halt'); }

    public function anhalten(bool $an, string $grund = 'Von Hand angehalten.'): void {
        $this->db->store('recall.halt', $an ? $grund : '');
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
        if ($bk['url'] === '') return 'Zum Abbestellen fehlt der Briefkasten des Fragebogens (oder er ist zu alt). Ohne ihn wird nichts verschickt.';
        if (!$bk['frisch']) return 'Der Briefkasten ist gerade nicht erreichbar. Der Versand geht weiter, sobald er antwortet.';
        $e = $this->einstellungen();
        if ($this->heuteZahl($jetzt) >= $e['je_tag']) return 'Die Grenze für heute ist erreicht. Morgen geht es weiter.';
        if (!$this->imFenster($jetzt, $e)) return 'Verschickt wird an Praxistagen von ' . $e['von'] . ' bis ' . $e['bis'] . ' Uhr.';
        return '';
    }

    /** Ein Lauf des Dienstes (jede Minute). @return array<string,int> nur Zahlen, fürs Protokoll */
    public function lauf(?int $jetzt = null): array {
        $jetzt ??= time();
        $o = ['abbestellt' => $this->abbestellungen($jetzt), 'gesendet' => 0, 'fehler' => 0, 'uebergeben' => 0];
        $this->merken();
        [$o['gesendet'], $o['fehler']] = $this->ergebnisse($jetzt);
        // Im Verzeichnis gelöschte Patienten: ihre Einträge gehen mit.
        if ($this->verzeichnisDa()) $this->tun("DELETE FROM posten WHERE stand <> 'unterwegs' AND rid NOT IN (SELECT rid FROM v.patienten WHERE art = 'patient')");
        if ($this->wartend() === 0 || $this->hindernis($jetzt) !== '') return $o;
        $e = $this->einstellungen();
        $abstand = 3600 / $e['je_stunde'];
        $letzte = (int)$this->eins('SELECT MAX(uebergeben) FROM posten');
        $stunde = (int)$this->eins('SELECT COUNT(DISTINCT kennung) FROM posten WHERE uebergeben > CAST(? AS INTEGER)', [$jetzt - 3600]);
        // Gleichmäßig verteilt statt alles zu Beginn der Stunde (20 s Spielraum, weil der Dienst nicht sekundengenau startet).
        $geht = min($jetzt - $letzte + 20 >= $abstand ? 1 : 0, $e['je_stunde'] - $stunde, $e['je_tag'] - $this->heuteZahl($jetzt));
        $url = self::briefkasten($jetzt)['url'];
        for ($i = 0; $i < $geht; $i++) {
            $was = $this->naechste($url, $e, $jetzt);
            if ($was === '') break;
            if ($was === 'uebergeben') $o['uebergeben']++; else $i--;          // zurückgestellt: der Nächste ist dran
        }
        return $o;
    }

    /** Die nächste Nachricht übergeben. '' = keine mehr, 'zurueck' = Einwilligung oder Weg fehlt inzwischen. */
    private function naechste(string $url, array $e, int $jetzt): string {
        return $this->sperre(function () use ($url, $e, $jetzt): string {
            $rid = $this->eins("SELECT rid FROM posten WHERE stand = 'warte' ORDER BY id LIMIT 1");
            if ($rid === false) return '';
            $rid = (int)$rid;
            $weg = (string)$this->eins('SELECT ' . $this->lage() . ' ' . $this->von() . " WHERE x.rid = CAST(? AS INTEGER) AND x.stand = 'warte' ORDER BY x.id LIMIT 1", [$rid]);
            $p = in_array($weg, ['mail', 'sms'], true) ? Verzeichnis::eintrag($rid) : null;
            $an = $p ? ($weg === 'mail' ? (string)$p['email'] : Verzeichnis::handyVon($p)) : '';
            if ($an === '') { $this->tun("UPDATE posten SET stand = 'offen' WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'", [$rid]); return 'zurueck'; }
            $kennung = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
            $link = $url . '/a/' . $kennung;
            $job = $weg === 'mail' ? ['art' => 'mail', 'an' => [$an], 'betreff' => $e['betreff'], 'text' => $this->text($e['mail'], $link, $e), 'abbestellen' => $link]
                : ['art' => 'sms', 'an' => $an, 'text' => $this->text($e['sms'], $link, $e)];
            $this->tun("UPDATE posten SET stand = 'unterwegs', weg = ?, kennung = ?, uebergeben = ? WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'", [$weg, $kennung, $jetzt, $rid]);
            self::ablegen(self::datei($kennung), $job);        // scheitert das, nimmt die Sperre alles zurück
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
                if (is_file($basis . '.json') || (int)$x['zeit'] > $jetzt - 7200) continue;
                $d = ['stand' => 'fehler', 'meldung' => 'Ob die Nachricht ankam, ist unklar.'];          // Auftrag weg, kein Ergebnis: nie von selbst noch einmal
            }
            if (($d['stand'] ?? '') === 'gesendet') {
                $this->tun("UPDATE posten SET stand = 'gesendet', gesendet = ? WHERE kennung = ? AND stand = 'unterwegs'", [(int)($d['zeit'] ?? $jetzt), $x['kennung']]);
                $gut++;
                $this->db->store('recall.fehler', '0');
            } else {
                $grund = mb_substr(is_string($d['meldung'] ?? null) && $d['meldung'] !== '' ? $d['meldung'] : 'Nicht verschickt.', 0, 200);
                $this->tun("UPDATE posten SET stand = 'offen', fehler = ? WHERE kennung = ? AND stand = 'unterwegs'", [$grund, $x['kennung']]);
                $schlecht++;
                $n = (int)$this->db->setting('recall.fehler') + 1;
                $this->db->store('recall.fehler', (string)$n);
                if ($n >= self::FEHLER_HALT && $this->angehalten() === '') $this->anhalten(true, 'Angehalten: ' . $n . ' Nachrichten nacheinander wurden nicht verschickt. Letzte Meldung: ' . $grund);
            }
            @unlink($basis . '.ergebnis');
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
            if ($rid === false && $k !== '') $rid = $this->eins('SELECT rid FROM abbestellt WHERE kennung = ?', [$k]);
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
        $this->tun("UPDATE posten SET stand = 'offen' WHERE rid = CAST(? AS INTEGER) AND stand = 'warte'", [$rid]);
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
