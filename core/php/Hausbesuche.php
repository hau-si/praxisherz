<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Hausbesuche (Praxis → Hausbesuche; Wahl des Nutzers 24.12.2026: Entwurf A, dazu aus B die Gruppen nach Heim und Ort).
 *
 * Eigene Datei hausbesuche.sqlite im Ordner der Basis (0600), die kein Modul lesen kann. Patienten stehen darin nur mit der Kennung (rid) aus dem Verzeichnis; Name,
 * Anschrift, Heim, Zimmer und Nummern kommen immer frisch von dort. Je Patient gibt es höchstens einen offenen Besuch: Wer noch einmal vormerkt, ergänzt ihn.
 *
 * Ein Besuch hat einen Tag, noch keinen („ohne Tag“) oder steht als Routine an (faellig, tag leer). Nach „erledigt“ entsteht bei Routine der nächste von selbst
 * (folge), auf einem Praxistag. „danach“ ist die Aufgabe für die Anmeldung; offen wird sie mit „erledigt“ und bleibt stehen, bis jemand sie abhakt.
 * Jeder Schritt merkt den Stand davor (davor) und zählt die Fassung hoch: „Rückgängig“ gilt nur für genau diesen Schritt.
 * Protokolle, Hinweise der Startseite und die Datei für das Modul Aufgaben enthalten nur Zahlen.
 */
final class Hausbesuche {
    private const FASSUNG = 8;         // 2 = Orte (Entfernung), 3 = Angaben zum Wohnen, 4 = Ziffern, 5 = Berichte vom Handy (Handyberichte), 6 = Dokumentation des Besuchs, 7 = HZV-Teilnahme und Chronisch aus der Datensicherung
    public const GRUND_MAX = 300;
    public const DANACH_MAX = 300;
    public const MITNEHMEN_MAX = 40;        // Zeichen je Eintrag
    public const LISTE_MAX = 20;            // Einträge je Auswahlliste
    public const ROUTINE = [4, 6, 8, 12];   // Wochen, zum Antippen; frei bis ROUTINE_MAX
    public const ROUTINE_MAX = 104;
    public const VORGABE = ['mitnehmen' => ['Blutabnahme', 'EKG-Gerät', 'Blutzuckergerät', 'Impfstoff', 'Verbandmaterial', 'Formulare'],
        'danach' => ['Rezept', 'Überweisung', 'Labor', 'Verordnung', 'Heim zurückrufen'], 'behalten' => 90, 'doku' => 30, 'ausdruck' => 12,
        // Textbausteine der Dokumentation: „Kurz | Text“; stehen nur zum Antippen da, nie vorausgewählt
        'anamnese' => ['Beschwerdefrei | Keine neuen Beschwerden.', 'Schmerzen | Schmerzen: ', 'Luftnot | Luftnot bei Belastung.', 'Sturz | Sturz am ', 'Trinkt wenig | Trinkt wenig.', 'Appetit | Appetit vermindert.', 'Schläft schlecht | Schläft schlecht.'],
        'befund' => ['AZ gut | Allgemeinzustand gut.', 'AZ reduziert | Allgemeinzustand reduziert.', 'Orientiert | Wach und voll orientiert.', 'Herz | Herz: rhythmisch, keine Geräusche.', 'Lunge | Lunge: seitengleich belüftet, keine Nebengeräusche.', 'Bauch | Bauch: weich, kein Druckschmerz.', 'Keine Ödeme | Keine Beinödeme.', 'Ödeme | Beinödeme beidseits.', 'Wunde | Wunde: '],
        'therapie' => ['Unverändert | Medikation unverändert.', 'Neu | Neu: ', 'Abgesetzt | Abgesetzt: ', 'Verband | Verbandwechsel.', 'Blutabnahme | Blut abgenommen.', 'Kontrolle | Kontrolle in 4 Wochen.', 'Bei Verschlechterung | Bei Verschlechterung wieder melden.']];
    /** Abschnitte der Liste in der Reihenfolge der Anzeige. */
    public const ABSCHNITTE = ['heute' => 'Heute', 'woche' => 'Diese Woche', 'ohne' => 'Noch ohne Tag', 'routine' => 'Routine fällig', 'spaeter' => 'Später'];
    /** Modul => [„aus …“, Adresse mit %s]: Woher ein Besuch kommt. Die Module nennen nur eine Kennung, den Weg dorthin kennt die Basis. */
    public const QUELLEN = ['telefon' => ['Anliegen im Telefon', '/telefon/?id=%s'], 'dokumente' => ['Dokument', '/dokumente/?id=%s']];
    private const STAND = ['tag', 'faellig', 'dringend', 'grund', 'mitnehmen', 'danach', 'danach_stand', 'danach_wer', 'danach_zeit', 'routine', 'stand', 'erledigt', 'erledigt_wer', 'folge', 'bestellt', 'besucht', 'von'];
    private const TAGE = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    private \PDO $pdo;

    public function __construct(private Database $db, private Zeiten $zeiten, private string $ordner) {
        $datei = $ordner . '/hausbesuche.sqlite';
        $neu = !is_file($datei);
        $this->pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod($datei, 0600);
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        if ((int)$this->pdo->query('PRAGMA user_version')->fetchColumn() < self::FASSUNG) $this->anlegenDb();
        Verzeichnis::stand();                  // nach einem Update stellt das Verzeichnis sich erst beim Öffnen um
    }

    private function anlegenDb(): void {
        $this->sperre(function (): void {
            $da = (int)$this->eins('PRAGMA user_version');
            if ($da < 1) $this->fassung1();
            // Lage der Anschriften für Luftlinie und Wegegeldzone (Entfernung): Prüfwert statt Anschrift; „adresse“ nur, solange der Dienst sie noch fragen muss
            if ($da < 2) $this->pdo->exec("CREATE TABLE orte (schluessel TEXT PRIMARY KEY, stand TEXT NOT NULL, adresse TEXT NOT NULL DEFAULT '', breite REAL, laenge REAL, gefunden TEXT NOT NULL DEFAULT '',
                seit INTEGER NOT NULL DEFAULT 0, gefragt INTEGER NOT NULL DEFAULT 0, versuche INTEGER NOT NULL DEFAULT 0, hand TEXT NOT NULL DEFAULT '', hand_wer TEXT NOT NULL DEFAULT '', hand_praxis TEXT NOT NULL DEFAULT '')");
            // Stammdaten für Hausbesuche (Besuchsdaten); am Besuch, wann bestellt, wann besucht und von wem (0 bzw. '' = gilt der Zeitpunkt des Hakens, noch niemand gewählt)
            if ($da < 3) {
                Besuchsdaten::anlegen($this->pdo);
                foreach (['bestellt INTEGER NOT NULL DEFAULT 0', 'besucht INTEGER NOT NULL DEFAULT 0', "von TEXT NOT NULL DEFAULT ''"] as $spalte) $this->pdo->exec("ALTER TABLE besuche ADD COLUMN $spalte");
            }
            // Ziffern: Angaben am Besuch und was im Quartal schon eingetragen ist (Ziffernmerker)
            if ($da < 4) Ziffernmerker::anlegen($this->pdo);
            // „Unterwegs“: was vom Handy zurückkommt
            if ($da < 5) Handyberichte::anlegen($this->pdo);
            // Dokumentation des Besuchs für die Akte
            if ($da < 6) Besuchsdoku::anlegen($this->pdo);
            if ($da < 7) Besuchsdaten::teilnahmeAnlegen($this->pdo);
            // Ausdrucke aus T2med (Drucker „Hausbesuch“)
            if ($da < 8) Besuchsdruck::anlegen($this->pdo);
            if ($da < self::FASSUNG) $this->pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
        });
    }

    private function fassung1(): void {
        $this->pdo->exec("CREATE TABLE besuche (id INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, tag TEXT NOT NULL DEFAULT '', faellig TEXT NOT NULL DEFAULT '', dringend INTEGER NOT NULL DEFAULT 0,
            grund TEXT NOT NULL DEFAULT '', mitnehmen TEXT NOT NULL DEFAULT '[]', danach TEXT NOT NULL DEFAULT '', danach_stand TEXT NOT NULL DEFAULT '', danach_wer TEXT NOT NULL DEFAULT '', danach_zeit INTEGER NOT NULL DEFAULT 0,
            routine INTEGER NOT NULL DEFAULT 0, heim INTEGER NOT NULL DEFAULT 0, bereich INTEGER NOT NULL DEFAULT 0, stand TEXT NOT NULL DEFAULT 'offen', erledigt INTEGER NOT NULL DEFAULT 0, erledigt_wer TEXT NOT NULL DEFAULT '',
            folge INTEGER NOT NULL DEFAULT 0, davor TEXT NOT NULL DEFAULT '', fassung INTEGER NOT NULL DEFAULT 1, wer TEXT NOT NULL DEFAULT '', erstellt INTEGER NOT NULL, geaendert INTEGER NOT NULL)");
        $this->pdo->exec("CREATE UNIQUE INDEX besuche_offen ON besuche (rid) WHERE stand = 'offen'");
        $this->pdo->exec('CREATE INDEX besuche_stand ON besuche (stand, erledigt)');
        $this->pdo->exec('CREATE TABLE quellen (besuch INTEGER NOT NULL, modul TEXT NOT NULL, kennung TEXT NOT NULL, zeit INTEGER NOT NULL, PRIMARY KEY (besuch, modul, kennung))');
        $this->pdo->exec('CREATE TABLE reihenfolge (ort TEXT PRIMARY KEY, pos INTEGER NOT NULL, zeit INTEGER NOT NULL)');
    }

    public function entfernung(): Entfernung { return new Entfernung($this->db, $this->pdo, $this->ordner); }
    public function daten(): Besuchsdaten { return new Besuchsdaten($this->pdo); }
    public function merker(): Ziffernmerker { return new Ziffernmerker($this->pdo); }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function eins(string $sql, array $werte = []): mixed { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchColumn(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }

    /** Alles oder nichts; Schreibsperre von Anfang an, damit zwei Klicks sich nicht überholen. */
    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Berichte vom Handy („Unterwegs“); sie liegen in derselben Datei. */
    public function berichte(Secrets $geheim, ?Kontaktliste $liste = null): Handyberichte { return new Handyberichte($this->pdo, $this, $geheim, $liste); }

    /** Dokumentation der Besuche; dieselbe Datei. */
    public function dokus(Secrets $geheim): Besuchsdoku { return new Besuchsdoku($this->pdo, $this, $geheim); }

    /** Ausdrucke aus T2med; dieselbe Datei, Seitenbilder im Ordner besuchsdruck. */
    public function drucke(Secrets $geheim): Besuchsdruck { return new Besuchsdruck($this->pdo, $this, $geheim, $this->db, $this->ordner); }

    /** Frist für Ausdrucke ohne Hausbesuch. */
    public function ausdruckEinstellen(string $monate): void {
        if (!ctype_digit(trim($monate)) || (int)$monate < 1 || (int)$monate > 60) throw new \InvalidArgumentException('Ausdrucke löschen nach: bitte eine Zahl von 1 bis 60 Monaten.');
        $this->db->store('hausbesuche.einst', (string)json_encode(['ausdruck' => (int)$monate] + $this->einstellungen(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Patienten zu Besuchen. @return array<int, int> Besuch => rid */
    public function ridsVon(array $ids): array {
        $o = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) if (($rid = (int)$this->eins('SELECT rid FROM besuche WHERE id = CAST(? AS INTEGER)', [$id])) > 0) $o[$id] = $rid;
        return $o;
    }

    /** Steht am Besuch etwas, das noch nicht in der Akte ist? */
    private function dokuOffen(int $id): bool { return (int)$this->eins("SELECT COUNT(*) FROM dokus WHERE besuch = CAST(? AS INTEGER) AND stand <> 'fertig' AND leer = 0", [$id]) > 0; }

    // ---- Einstellungen und Zahlen für Menü und Startseite ---------------------------------------------------------------------

    public function einstellungen(): array {
        $d = json_decode((string)$this->db->setting('hausbesuche.einst'), true);
        $o = self::VORGABE;
        foreach ($o as $k => $v) if (is_array($d) && gettype($d[$k] ?? null) === gettype($v)) $o[$k] = $d[$k];
        return $o;
    }

    public function einstellungenSpeichern(array $in): void {
        $da = $this->einstellungen();
        $liste = static function (string $k, string $was, int $lang = self::MITNEHMEN_MAX, int $viele = self::LISTE_MAX) use ($in): array {
            $z = array_values(array_unique(array_filter(array_map(self::zeile(...), preg_split('/\R/u', is_string($in[$k] ?? null) ? $in[$k] : '') ?: []), 'strlen')));
            if (count($z) > $viele) throw new \InvalidArgumentException("$was: höchstens $viele Zeilen.");
            foreach ($z as $x) if (mb_strlen($x) > $lang) throw new \InvalidArgumentException("$was: je Zeile höchstens $lang Zeichen.");
            return $z;
        };
        $tage = is_string($in['behalten'] ?? null) ? trim($in['behalten']) : '';
        if (!ctype_digit($tage) || (int)$tage < 7 || (int)$tage > 3650) throw new \InvalidArgumentException('Löschen nach: bitte eine Zahl von 7 bis 3650 Tagen.');
        // Was hier nicht im Formular steht (Dokumentation), bleibt
        $this->db->store('hausbesuche.einst', (string)json_encode(['mitnehmen' => $liste('mitnehmen', 'Zum Mitnehmen'), 'danach' => $liste('danach', 'Danach'), 'behalten' => (int)$tage] + $da, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Textbausteine je Feld zum Antippen. @return array<string, list<array{0:string, 1:string}>> */
    public function bausteine(): array { $e = $this->einstellungen(); return array_combine(Besuchsdoku::BAUSTEINE, array_map(static fn(string $k): array => Besuchsdoku::bausteine($e[$k]), Besuchsdoku::BAUSTEINE)); }

    /** Textbausteine und Löschfrist der Dokumentation. */
    public function dokuEinstellen(array $in): void {
        $neu = [];
        foreach (Besuchsdoku::BAUSTEINE as $k) {
            $was = Besuchsdoku::FELDER[$k];
            // Das Leerzeichen am Ende („Wunde: “) gehört dazu: Dort schreibt man weiter
            $z = array_values(array_unique(array_filter(array_map(static fn(string $x): string => ltrim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $x)), preg_split('/\R/u', is_string($in[$k] ?? null) ? $in[$k] : '') ?: []), 'strlen')));
            if (count($z) > Besuchsdoku::BAUSTEINE_MAX) throw new \InvalidArgumentException("$was: höchstens " . Besuchsdoku::BAUSTEINE_MAX . ' Textbausteine.');
            foreach ($z as $x) if (mb_strlen($x) > Besuchsdoku::BAUSTEIN_MAX) throw new \InvalidArgumentException("$was: je Textbaustein höchstens " . Besuchsdoku::BAUSTEIN_MAX . ' Zeichen.');
            $neu[$k] = $z;
        }
        $tage = is_string($in['doku'] ?? null) ? trim($in['doku']) : '';
        if (!ctype_digit($tage) || (int)$tage < 14 || (int)$tage > 365) throw new \InvalidArgumentException('Dokumentation löschen nach: bitte eine Zahl von 14 bis 365 Tagen.');
        $this->db->store('hausbesuche.einst', (string)json_encode($neu + ['doku' => (int)$tage] + $this->einstellungen(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Zahlen für Menü, Startseite und das Modul Aufgaben merken; je Tag, damit sie über Mitternacht stimmen. */
    public function merken(): void {
        $tage = [];
        foreach ($this->alle("SELECT rid, tag, dringend > 0 AS d FROM besuche WHERE stand = 'offen' AND tag <> ''") as $b) {
            if (!isset($tage[$b['tag']])) $tage[$b['tag']] = [0, 0];
            $tage[$b['tag']][0]++; $tage[$b['tag']][1] += (int)$b['d'];
        }
        ksort($tage);
        $danach = (int)$this->eins("SELECT (SELECT COUNT(*) FROM besuche WHERE danach_stand = 'offen') + (SELECT COUNT(*) FROM berichte WHERE wunsch = 'offen')");          // Wünsche vom Handy sind auch Aufgaben für die Anmeldung
        $handy = (int)$this->eins("SELECT COUNT(*) FROM berichte WHERE stand = 'offen'");
        $akte = (int)$this->eins('SELECT COUNT(*) FROM dokus WHERE ' . Besuchsdoku::LIEGT);
        $druck = (int)$this->eins('SELECT COUNT(*) FROM drucke WHERE rid = 0');
        $bald = $druck > 0 ? (int)$this->eins('SELECT COUNT(*) FROM drucke WHERE rid = 0 AND zeit < CAST(? AS INTEGER)', [time() - Besuchsdruck::BALD_TAGE * 86400]) : 0;
        $neu = (string)json_encode(['tage' => (object)$tage, 'danach' => $danach] + ($handy > 0 ? ['handy' => $handy] : []) + ($akte > 0 ? ['akte' => $akte] : []) + ($druck > 0 ? ['druck' => $druck] : []) + ($bald > 0 ? ['druck_bald' => $bald] : []), JSON_THROW_ON_ERROR);
        if ($neu !== $this->db->setting('hausbesuche.stand')) $this->db->store('hausbesuche.stand', $neu);
        self::anAufgaben($danach);
    }

    /** Offene Aufgaben „nach dem Hausbesuch“ als Zahl an das Modul Aufgaben („Aus anderen Modulen“ in „Mein Tag“); ohne das Modul gibt es den Ordner nicht. */
    private static function anAufgaben(int $danach): void {
        $ordner = Bereiche::ordner('tasks');
        if (!@is_dir($ordner) || is_link($ordner)) return;
        Bereiche::hinlegen($ordner . '/hausbesuche.json', (string)json_encode(['format' => 1, 'danach' => $danach]));
    }

    /** @return array{heute:int, dringend:int, danach:int, handy:int, akte:int, druck:int, druck_bald:int} heutige (und liegen gebliebene) Besuche, handy = Berichte vom Handy zum Ansehen, akte = Dokumentationen, die noch nicht in der Akte stehen, druck = Ausdrucke ohne Patienten (druck_bald davon bald gelöscht); ohne die Datei zu öffnen */
    public static function stand(Database $db, ?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $d = json_decode((string)$db->setting('hausbesuche.stand'), true);
        $o = ['heute' => 0, 'dringend' => 0];
        foreach (['danach', 'handy', 'akte', 'druck', 'druck_bald'] as $k) $o[$k] = is_array($d) && is_int($d[$k] ?? null) ? $d[$k] : 0;
        foreach (is_array($d) && is_array($d['tage'] ?? null) ? $d['tage'] : [] as $tag => $n) if ((string)$tag <= $heute && is_array($n)) { $o['heute'] += (int)($n[0] ?? 0); $o['dringend'] += (int)($n[1] ?? 0); }
        return $o;
    }

    // ---- Eingaben prüfen ------------------------------------------------------------------------------------------------------

    private static function zeile(mixed $v): string { return trim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', is_scalar($v) ? (string)$v : '')); }

    private static function text(mixed $v, int $max, string $was): string {
        $t = trim((string)preg_replace(['/\R/u', '/[^\P{C}\n]+/u', '/\n{3,}/'], ["\n", ' ', "\n\n"], is_scalar($v) ? (string)$v : ''));
        if (mb_strlen($t) > $max) throw new \InvalidArgumentException("$was: höchstens $max Zeichen.");
        return $t;
    }

    /** @return list<string> */
    private static function mitnehmen(mixed $v): array {
        $o = [];
        foreach (is_array($v) ? $v : [$v] as $x) foreach (preg_split('/[,;\n]/u', is_scalar($x) ? (string)$x : '') ?: [] as $t) if (($t = mb_substr(self::zeile($t), 0, self::MITNEHMEN_MAX)) !== '' && !in_array($t, $o, true)) $o[] = $t;
        return array_slice($o, 0, self::LISTE_MAX);
    }

    private static function wochen(mixed $v): int {
        $t = self::zeile($v);
        if ($t === '' || $t === '0') return 0;
        if (!ctype_digit($t) || (int)$t > self::ROUTINE_MAX) throw new \InvalidArgumentException('Routine: bitte eine Zahl von 1 bis ' . self::ROUTINE_MAX . ' Wochen.');
        return (int)$t;
    }

    /** „2026-12-25T08:20“ → Zeit; '' = 0. Nie in der Zukunft, höchstens ein Jahr her. */
    private static function zeitpunkt(mixed $v, string $was): int {
        $t = str_replace('T', ' ', self::zeile($v));
        if ($t === '') return 0;
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr($t, 0, 16));
        if (!$d || $d->format('Y-m-d H:i') !== substr($t, 0, 16)) throw new \InvalidArgumentException("$was: bitte Tag und Uhrzeit eintragen.");
        if ($d->getTimestamp() > time() + 60) throw new \InvalidArgumentException("$was: Die Uhrzeit liegt in der Zukunft.");
        if ($d->getTimestamp() < time() - 366 * 86400) throw new \InvalidArgumentException("$was: Der Tag liegt mehr als ein Jahr zurück.");
        return $d->getTimestamp();
    }

    /** „Besucht von“: Rolle oder Rolle:Konto; Konten ohne diese Rolle zählen nur mit der Rolle. */
    private function von(mixed $v): string {
        if (!is_string($v) || !preg_match('/^(' . implode('|', array_keys(Besuchsdaten::ROLLEN)) . ')(:\d{1,9})?$/D', $v, $m)) return '';
        return isset($m[2]) && Besuchsdaten::person($this->db, (int)substr($m[2], 1))['rolle'] === $m[1] ? $v : $m[1];
    }

    /** Wann der dringende Besuch bestellt wurde (0 = nicht dringend) und wann der Besuch war (0 = noch nicht). */
    public static function bestelltAm(array $b): int { return (int)$b['dringend'] > 0 ? ((int)$b['bestellt'] ?: (int)$b['dringend']) : 0; }
    public static function besuchtAm(array $b): int { return $b['stand'] === 'erledigt' ? ((int)$b['besucht'] ?: (int)$b['erledigt']) : 0; }

    /** Anliegen im Telefon tragen ihren Eingang in der Kennung (JJJJMMTT_HHMMSS_…): Dann wurde der Besuch bestellt, nicht erst beim Klick auf „Hausbesuch“. */
    private static function eingang(string $modul, string $kennung): int {
        if ($modul !== 'telefon' || !preg_match('/^(\d{8}_\d{6})_/', $kennung, $m) || !($d = \DateTimeImmutable::createFromFormat('!Ymd_His', $m[1]))) return 0;
        $z = $d->getTimestamp();
        return $z <= time() && $z > time() - 14 * 86400 ? $z : 0;
    }

    /** heute | morgen (nächster Praxistag) | Datum | '' = ohne Tag → JJJJ-MM-TT */
    public function tag(mixed $v): string {
        $t = self::zeile($v);
        $heute = Zeiten::heute();
        if ($t === '') return '';
        if ($t === 'heute') return $heute;
        if ($t === 'morgen') return $this->praxistag(Zeiten::plus($heute, 1));
        try { $d = Zeiten::datum($t, 'Tag'); } catch (Problem $e) { throw new \InvalidArgumentException($e->getMessage()); }
        if ($d < $heute) throw new \InvalidArgumentException('Der Tag liegt in der Vergangenheit.');
        if ($d > Zeiten::plus($heute, 731)) throw new \InvalidArgumentException('Der Tag liegt mehr als zwei Jahre voraus.');
        return $d;
    }

    /** Erster Praxistag ab $d; ohne eingetragene Sprechzeiten Montag bis Freitag, nie an Feiertagen und ganzen Schließtagen. */
    public function praxistag(string $d): string {
        $ohne = implode('', $this->zeiten->woche()['sprech']) === '';
        $zu = fn(string $t): bool => array_filter($this->zeiten->ereignisse(), static fn(array $e): bool => $e['art'] !== 'sonder' && $e['stunden'] === '' && $t >= $e['von'] && $t <= $e['bis']) !== [];
        return $this->zeiten->amStueck(function () use ($d, $ohne, $zu): string {
            for ($i = 0, $t = $d; $i < 60; $i++, $t = Zeiten::plus($t, 1)) if ($ohne ? $this->zeiten->werktag($t) && !$zu($t) : $this->zeiten->offenAm($t) !== []) return $t;
            return $d;
        });
    }

    /** „heute“, „morgen“, „Mo, 28.12.“ */
    public static function tagText(string $tag, ?string $heute = null): string {
        $heute ??= Zeiten::heute();
        if ($tag === '') return 'ohne Tag';
        if ($tag === $heute) return 'heute';
        if ($tag === Zeiten::plus($heute, 1)) return 'morgen';
        return self::TAGE[(int)date('N', (int)strtotime($tag . ' 12:00:00'))] . ', ' . (substr($tag, 0, 4) === substr($heute, 0, 4) ? Zeiten::kurz($tag) : Zeiten::lang($tag));
    }

    // ---- Vormerken und ändern -------------------------------------------------------------------------------------------------

    /** Formular und Tag gelten nur für offene Besuche. */
    private static function mussOffenSein(array $b): void {
        if ($b['stand'] === 'weg') throw new \InvalidArgumentException('Dieser Besuch wurde inzwischen gestrichen. Bitte bei Bedarf neu vormerken.');
        if ($b['stand'] !== 'offen') throw new \InvalidArgumentException('Dieser Besuch ist schon erledigt.');
    }

    private function zeileVon(int $id): array {
        $b = $this->alle('SELECT * FROM besuche WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? null;
        if (!$b) throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.');
        return $b;
    }

    /** Offener Besuch des Patienten oder null. */
    public function offenFuer(int $rid): ?array {
        $b = $this->alle("SELECT * FROM besuche WHERE rid = CAST(? AS INTEGER) AND stand = 'offen'", [$rid])[0] ?? null;
        return $b ? $b + ['quellen' => $this->quellen((int)$b['id'])] : null;
    }

    /** @return list<array{modul:string, kennung:string}> */
    private function quellen(int $id): array { return $this->alle('SELECT modul, kennung FROM quellen WHERE besuch = CAST(? AS INTEGER) ORDER BY zeit, rowid', [$id]); }

    /** Stand schreiben; davor = Stand vor dem Schritt für „Rückgängig“ (ohne $merken bleibt der frühere, bzw. $neu['davor']); $quelle = [Modul, Kennung], die dieser Schritt dazugebracht hat. */
    private function schreiben(array $b, array $neu, bool $merken = true, array $quelle = []): int {
        $davor = $merken ? (string)json_encode(array_intersect_key($b, array_flip(self::STAND)) + ($quelle ? ['quelle' => $quelle] : []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : (string)$b['davor'];
        $neu += ['davor' => $davor, 'fassung' => (int)$b['fassung'] + 1, 'geaendert' => time()];
        $this->tun('UPDATE besuche SET ' . implode(', ', array_map(static fn(string $k): string => "$k = ?", array_keys($neu))) . ' WHERE id = CAST(? AS INTEGER)', [...array_values($neu), (int)$b['id']]);
        return (int)$neu['fassung'];
    }

    /** @return bool neu dazugekommen */
    private function quelle(int $id, string $modul, string $kennung): bool {
        return isset(self::QUELLEN[$modul]) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $kennung) && $this->tun('INSERT OR IGNORE INTO quellen (besuch, modul, kennung, zeit) VALUES (?, ?, ?, ?)', [$id, $modul, $kennung, time()]) > 0;
    }

    /** Zweiten Grund unter den ersten schreiben; was schon dasteht, nicht noch einmal. */
    private static function dazu(string $alt, string $neu): string {
        if ($neu === '' || mb_stripos($alt, $neu) !== false) return $alt;
        return mb_substr($alt === '' ? $neu : $alt . "\n" . $neu, 0, self::GRUND_MAX);
    }

    /**
     * Besuch vormerken. Hat der Patient schon einen offenen, wird dieser ergänzt: Grund dazu, dringend, Quelle; der Tag nur mit $in['tag_vor'] (früher legen).
     * $in: tag (heute | morgen | Datum | ''), grund, dringend, mitnehmen, danach, routine, heim, bereich (Heim aus dem Fax, solange im Verzeichnis keines steht), modul, kennung.
     * @return array{id:int, neu:bool, fassung:int}
     */
    public function vormerken(int $rid, array $in, string $wer): array {
        $e = Verzeichnis::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Bitte den Patienten aus der Liste wählen.');
        $tag = $this->tag($in['tag'] ?? '');
        $grund = self::text($in['grund'] ?? '', 100000, 'Grund');
        $kurz = mb_strlen($grund) > self::GRUND_MAX ? mb_substr($grund, 0, self::GRUND_MAX - 1) . '…' : $grund;
        $dringend = !empty($in['dringend']) ? time() : 0;
        $bestellt = $dringend ? self::eingang((string)($in['modul'] ?? ''), (string)($in['kennung'] ?? '')) : 0;
        $danach = self::text($in['danach'] ?? '', self::DANACH_MAX, 'Danach');
        $routine = self::wochen($in['routine'] ?? '');
        $mit = self::mitnehmen($in['mitnehmen'] ?? []);
        $heim = Verzeichnis::heimVon($e) ? null : Verzeichnis::heimVon(['heim' => (int)($in['heim'] ?? 0), 'heim_bereich' => (int)($in['bereich'] ?? 0), 'zimmer' => '']);
        $o = $this->sperre(function () use ($rid, $in, $wer, $tag, $kurz, $dringend, $bestellt, $danach, $routine, $mit, $heim): array {
            $b = $this->offenFuer($rid);
            if (!$b) {
                $jetzt = time();
                $this->tun('INSERT INTO besuche (rid, tag, dringend, bestellt, grund, mitnehmen, danach, routine, heim, bereich, davor, wer, erstellt, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$rid, $tag, $dringend, $bestellt, $kurz, json_encode($mit, JSON_UNESCAPED_UNICODE), $danach, $routine, $heim['rid'] ?? 0, $heim['bid'] ?? 0, 'neu', mb_substr($wer, 0, 80), $jetzt, $jetzt]);
                $id = (int)$this->pdo->lastInsertId();
                $this->quelle($id, (string)($in['modul'] ?? ''), (string)($in['kennung'] ?? ''));
                return ['id' => $id, 'neu' => true, 'fassung' => 1];
            }
            $neu = array_filter(['grund' => self::dazu((string)$b['grund'], $kurz), 'dringend' => (int)$b['dringend'] ?: $dringend, 'bestellt' => (int)$b['dringend'] ? (int)$b['bestellt'] : $bestellt, 'danach' => self::dazu((string)$b['danach'], $danach), 'routine' => (int)$b['routine'] ?: $routine,
                'mitnehmen' => (string)json_encode(array_slice(array_values(array_unique([...self::liste($b['mitnehmen']), ...$mit])), 0, self::LISTE_MAX), JSON_UNESCAPED_UNICODE),
                'tag' => $tag !== '' && !empty($in['tag_vor']) && ((string)$b['tag'] === '' || $tag < $b['tag']) ? $tag : (string)$b['tag']], static fn($w, $k): bool => (string)$w !== (string)$b[$k], ARRAY_FILTER_USE_BOTH);
            if ($heim && !(int)$b['heim']) $neu += ['heim' => $heim['rid'], 'bereich' => $heim['bid']];
            $q = [(string)($in['modul'] ?? ''), (string)($in['kennung'] ?? '')];
            $dazu = $this->quelle((int)$b['id'], ...$q);
            return ['id' => (int)$b['id'], 'neu' => false, 'fassung' => $neu ? $this->schreiben($b, $neu, true, $dazu ? $q : []) : 0];
        });
        $this->merken();
        return $o;
    }

    /** Eingaben des Formulars geprüft, wie sie gespeichert werden; nur Felder, die mitkamen. */
    private static function formular(array $in, array $b): array {
        $o = [];
        if (array_key_exists('grund', $in)) $o['grund'] = self::text($in['grund'], self::GRUND_MAX, 'Grund');
        if (array_key_exists('danach', $in)) $o['danach'] = self::text($in['danach'], self::DANACH_MAX, 'Danach');
        if (array_key_exists('mitnehmen_da', $in)) $o['mitnehmen'] = (string)json_encode(self::mitnehmen([...(array)($in['mitnehmen'] ?? []), $in['mitnehmen_frei'] ?? '']), JSON_UNESCAPED_UNICODE);
        if (array_key_exists('routine', $in)) $o['routine'] = self::wochen(($in['routine'] ?? '') === 'frei' ? ($in['routine_frei'] ?? '') : $in['routine']);
        if (array_key_exists('dringend_da', $in)) $o['dringend'] = empty($in['dringend']) ? 0 : ((int)$b['dringend'] ?: time());
        if (array_key_exists('bestellt', $in)) $o['bestellt'] = isset($o['dringend']) && !$o['dringend'] ? 0 : self::zeitpunkt($in['bestellt'], 'Bestellt');
        if (array_key_exists('von', $in)) $o['von'] = is_scalar($in['von']) ? (string)$in['von'] : '';
        return $o;
    }

    /** Zeit für <input type="datetime-local">; 0 = leer. */
    public static function eingabeZeit(int $z): string { return $z > 0 ? date('Y-m-d\TH:i', $z) : ''; }

    /** Zum Vergleichen: dieselbe Angabe immer gleich geschrieben, so wie im Formular unter vorher[…]. */
    private static function gleich(string $k, mixed $w): string {
        return match ($k) { 'dringend' => $w ? '1' : '', 'bestellt' => self::eingabeZeit((int)$w), 'mitnehmen' => (string)json_encode(self::liste($w), JSON_UNESCAPED_UNICODE), default => trim(str_replace("\r", '', is_scalar($w) ? (string)$w : '')) };
    }

    /** vorher[…] für die Seite, nachdem sie diese Eingaben von selbst gespeichert hat: Ab jetzt zählt gegen sie, sonst ließe sich nichts zurückändern. @return array<string,string> */
    public static function vorher(array $in): array {
        $o = [];
        foreach (self::formular($in, ['dringend' => 0]) as $k => $w) $o[$k] = self::gleich($k, $w);
        return $o;
    }

    /**
     * Formular des Besuchs speichern. $vorher = Werte, mit denen die Seite geladen wurde: Was hier niemand geändert hat, bleibt, wie es inzwischen ist (zwei Geräte).
     * Fehlt ein Feld ganz, bleibt es ebenso.
     */
    public function speichern(int $id, array $in, array $vorher = []): int {
        $b = $this->zeileVon($id);
        self::mussOffenSein($b);
        $werte = self::formular($in, $b);
        if (isset($werte['von'])) $werte['von'] = $this->von($werte['von']);
        foreach ($werte as $k => $w) if (self::gleich($k, $w) === self::gleich($k, $b[$k]) || (array_key_exists($k, $vorher) && self::gleich($k, $w) === self::gleich($k, $vorher[$k]))) unset($werte[$k]);
        if (!$werte) return (int)$b['fassung'];
        $f = $this->sperre(function () use ($id, $werte): int { $b = $this->zeileVon($id); self::mussOffenSein($b); return $this->schreiben($b, $werte); });
        $this->merken();
        return $f;
    }

    /** @return list<string> */
    public static function liste(mixed $json): array { $d = json_decode(is_string($json) ? $json : '', true); return is_array($d) ? array_values(array_filter($d, 'is_string')) : []; }

    /** Tag ändern ('' = ohne Tag). @return array{int, string} Fassung für „Rückgängig“ (0 = war schon so), Tag */
    public function tagSetzen(int $id, string $wert): array {
        $tag = $this->tag($wert);
        $f = $this->sperre(function () use ($id, $tag): int {
            $b = $this->zeileVon($id);
            self::mussOffenSein($b);
            return $tag === $b['tag'] ? 0 : $this->schreiben($b, ['tag' => $tag]);
        });
        $this->merken();
        return [$f, $tag];
    }

    /** Alle Besuche eines Orts aus einem Abschnitt auf einen Tag legen (Routine im Heim: „alle heute“). @param list<int> $ids */
    public function tagAlle(array $ids, string $wert): int {
        $n = 0;
        foreach (array_slice($ids, 0, 200) as $id) try { if ($this->tagSetzen((int)$id, $wert)[0] > 0) $n++; } catch (\InvalidArgumentException) { /* inzwischen erledigt */ }
        return $n;
    }

    /**
     * Besuch erledigt: Danach-Aufgabe wird offen, bei Routine entsteht der nächste. War er es schon (Doppelklick, zweites Gerät), geschieht nichts.
     * $von = wer besucht hat, solange am Besuch noch niemand steht (Vorauswahl der angemeldeten Person bzw. die Person des Handys).
     * $zeit = wann der Besuch war, wenn er erst später gemeldet wird (Handy ohne Netz); 0 = jetzt. „erledigt“ bleibt der Zeitpunkt der Meldung.
     * @return array{fassung:int, naechster:string} fassung 0 = war schon erledigt
     */
    public function erledigen(int $id, string $wer, string $von = '', int $zeit = 0): array {
        $von = $this->von($von);
        $o = $this->sperre(function () use ($id, $wer, $von, $zeit): array {
            $b = $this->zeileVon($id);
            if ($b['stand'] === 'weg') self::mussOffenSein($b);
            if ($b['stand'] !== 'offen') return ['fassung' => 0, 'naechster' => ''];
            $jetzt = time(); $wann = '';
            $f = $this->schreiben($b, ['stand' => 'erledigt', 'erledigt' => $jetzt, 'erledigt_wer' => mb_substr($wer, 0, 80), 'besucht' => $zeit > 0 && $zeit < $jetzt && self::eingabeZeit($zeit) !== self::eingabeZeit($jetzt) ? $zeit : 0, 'von' => $b['von'] !== '' ? $b['von'] : $von, 'danach_stand' => $b['danach'] !== '' ? 'offen' : '']);
            if ((int)$b['routine'] > 0) {
                $wann = $this->praxistag(Zeiten::plus(Zeiten::heute(), 7 * (int)$b['routine']));
                $this->tun('INSERT INTO besuche (rid, faellig, grund, mitnehmen, routine, heim, bereich, wer, erstellt, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [(int)$b['rid'], $wann, $b['grund'], $b['mitnehmen'], (int)$b['routine'], (int)$b['heim'], (int)$b['bereich'], mb_substr($wer, 0, 80), $jetzt, $jetzt]);
                $this->tun('UPDATE besuche SET folge = CAST(? AS INTEGER) WHERE id = CAST(? AS INTEGER)', [(int)$this->pdo->lastInsertId(), $id]);
            }
            return ['fassung' => $f, 'naechster' => $wann];
        });
        $this->merken();
        if ($o['fassung'] > 0) $this->ziffernTour($this->zeileVon($id));
        return $o;
    }

    /** Was sich an einem erledigten Besuch ohne neue Fassung berichtigen lässt, auf die Minute: wer, wann, wann bestellt, schon in T2med. */
    public function erledigtLage(int $id): string {
        $b = $this->zeileVon($id);
        return implode('|', [$b['von'], self::eingabeZeit(self::besuchtAm($b)), self::eingabeZeit(self::bestelltAm($b)), $this->merker()->besuch($id)['ein_zeit'] > 0 ? 'ein' : '']);
    }

    /** „Rückgängig“: genau der Schritt mit dieser Fassung; ein neu angelegter Besuch verschwindet, ein erledigter ist wieder offen (der nächste Routinebesuch weg).
     * $lage = erledigtLage() nach dem Schritt: Hat die Praxis seither „Besucht von“, eine Uhrzeit oder „In T2med eingetragen“ gesetzt (ohne neue Fassung), bleibt es dabei. */
    public function zurueck(int $id, int $fassung, ?string $lage = null): string {
        $war = $this->alle('SELECT * FROM besuche WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? [];
        $text = $this->sperre(function () use ($id, $fassung, $lage): string {
            $b = $this->zeileVon($id);
            if ((int)$b['fassung'] !== $fassung || $b['davor'] === '' || ($lage !== null && $lage !== $this->erledigtLage($id))) throw new \InvalidArgumentException('Zu spät: Der Besuch wurde inzwischen geändert.');
            if ($b['davor'] === 'neu') { $this->loeschenGanz($id); return 'Zurückgenommen. Es ist kein Besuch vorgemerkt.'; }
            $davor = (array)json_decode((string)$b['davor'], true);
            $alt = array_intersect_key($davor, array_flip(self::STAND));
            if (is_array($davor['quelle'] ?? null)) $this->tun('DELETE FROM quellen WHERE besuch = CAST(? AS INTEGER) AND modul = ? AND kennung = ?', [$id, ...array_map('strval', array_values($davor['quelle']))]);
            if ($b['stand'] !== 'offen' && ($alt['stand'] ?? '') === 'offen') $this->wiederOffen($b);
            $this->schreiben($b, ['folge' => 0] + $alt + ['davor' => ''], false);
            return $b['stand'] !== 'offen' && ($alt['stand'] ?? '') === 'offen' ? 'Zurückgenommen. Der Besuch steht wieder in der Liste.' : 'Zurückgenommen.';
        });
        $this->merken();
        if ($war) $this->ziffernTour($war);
        return $text;
    }

    /**
     * Leiste nach einem Schritt: Satz und Restsekunden für „Rückgängig“ (0 = nur der Satz); leer, sobald der Besuch danach geändert wurde oder die Zeit um ist.
     * @return array{id:int, fassung:int, sekunden:int, art:string, text:string, danach:string}|array{}
     */
    public function rueckLeiste(int $id, int $fassung, ?int $jetzt = null): array {
        $b = $this->alle('SELECT * FROM besuche WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? null;
        $alter = ($jetzt ?? time()) - (int)($b['geaendert'] ?? 0);
        if (!$b || (int)$b['fassung'] !== $fassung || $b['davor'] === '' || $alter > 120) return [];
        $alt = (array)json_decode((string)$b['davor'], true);
        $s = Verzeichnis::rueckSekunden();
        $folge = (int)$b['folge'] > 0 ? (string)$this->eins('SELECT faellig FROM besuche WHERE id = CAST(? AS INTEGER)', [(int)$b['folge']]) : '';
        [$art, $text] = match (true) {
            $b['stand'] === 'weg' => ['weg', 'Der Besuch entfällt.'],
            $b['stand'] === 'erledigt' && $b['danach_stand'] === 'erledigt' && ($alt['danach_stand'] ?? '') === 'offen' => ['danach', 'Aufgabe erledigt.'],
            $b['stand'] === 'erledigt' => ['erledigt', 'Besuch erledigt.' . ($folge !== '' ? ' Der nächste ist am ' . Zeiten::lang($folge) . ' fällig.' : '')],
            $b['davor'] === 'neu' => ['neu', 'Hausbesuch ' . self::tagText((string)$b['tag']) . ' vorgemerkt.'],
            default => ['tag', $b['tag'] === '' ? 'Der Besuch hat jetzt keinen Tag mehr.' : 'Der Besuch steht jetzt bei ' . self::tagText((string)$b['tag']) . '.'],
        };
        $rest = $s > 0 ? max(0, $s + 5 - $alter) : 0;
        if ($rest === 0 && $art !== 'erledigt') return [];
        return ['id' => $id, 'fassung' => $fassung, 'sekunden' => min(30, $rest), 'art' => $art, 'text' => $text, 'danach' => (string)$b['danach']];
    }

    /** Vor dem Wiederöffnen: den von selbst entstandenen nächsten Besuch entfernen, solange ihn niemand angefasst hat. */
    private function wiederOffen(array $b): void {
        if ((int)$b['folge'] > 0) $this->tun("DELETE FROM besuche WHERE id = CAST(? AS INTEGER) AND stand = 'offen' AND fassung = 1 AND tag = ''", [(int)$b['folge']]);
        if ($this->offenFuer((int)$b['rid'])) throw new \InvalidArgumentException('Für diesen Patienten ist schon ein neuer Besuch vorgemerkt.');
        $this->merker()->weg((int)$b['id']);
        $this->merker()->eingetragen((int)$b['id'], false, null);          // was schon in T2med steht, bleibt zum Vergleichen vermerkt
    }

    /** Aus der Liste „Erledigt“ wieder öffnen: heute. */
    public function oeffnen(int $id): void {
        $war = $this->zeileVon($id);
        $this->sperre(function () use ($id): void {
            $b = $this->zeileVon($id);
            if ($b['stand'] === 'offen') return;
            $this->wiederOffen($b);
            $this->schreiben($b, ['stand' => 'offen', 'tag' => Zeiten::heute(), 'erledigt' => 0, 'erledigt_wer' => '', 'danach_stand' => '', 'folge' => 0, 'besucht' => 0]);
        });
        $this->merken();
        $this->ziffernTour($war);
    }

    /** Besuch entfällt (stand „weg“, mit Rückgängig; endgültig gelöscht am nächsten Tag). @return int Fassung */
    public function loeschen(int $id): int {
        $f = $this->sperre(function () use ($id): int { $b = $this->zeileVon($id); if ($b['stand'] === 'offen' && $this->dokuOffen($id)) throw new \InvalidArgumentException('Zu diesem Besuch gibt es eine Dokumentation, die noch nicht in der Akte steht. Bitte zuerst in die Akte schreiben oder verwerfen.'); return $b['stand'] === 'offen' ? $this->schreiben($b, ['stand' => 'weg', 'erledigt' => time()]) : 0; });
        $this->merken();
        return $f;
    }

    /** Alle Patienten sind aus dem Verzeichnis gelöscht (Praxis → Verzeichnis → Einstellungen): Besuche gibt es dann auch keine mehr. */
    public function leeren(): void {
        $this->sperre(function (): void { foreach (['besuche', 'quellen', 'reihenfolge', 'berichte'] as $t) $this->tun("DELETE FROM $t"); $this->dokuWeg('1 = 1'); $this->tun("DELETE FROM orte WHERE schluessel <> 'praxis'"); $this->daten()->leeren(); $this->merker()->leeren(); Besuchsdruck::leeren($this->pdo, $this->ordner); });
        $this->merken();
    }

    /** Dokumentationen zu gelöschten Besuchen: Was noch nicht in der Akte steht, bleibt „ohne Besuch“ stehen, bis es jemand übernommen oder verworfen hat. */
    private function dokuWeg(string $wo, array $werte = []): void {
        $this->tun("UPDATE dokus SET besuch = 0 WHERE $wo AND stand <> 'fertig' AND leer = 0", $werte);
        $this->tun("DELETE FROM dokus WHERE $wo AND (stand = 'fertig' OR leer = 1)", $werte);
    }

    private function loeschenGanz(int $id): void {
        Besuchsdruck::besuchtNachtragen($this->pdo, $id);
        $this->dokuWeg('besuch = CAST(? AS INTEGER)', [$id]);
        $this->tun('DELETE FROM besuche WHERE id = CAST(? AS INTEGER)', [$id]);
        $this->tun('DELETE FROM quellen WHERE besuch = CAST(? AS INTEGER)', [$id]);
        $this->merker()->angabenWeg($id);
        // Was vom Handy kam und noch niemand angesehen hat, bleibt „ohne Besuch“ stehen
        $this->tun("UPDATE berichte SET besuch = 0 WHERE besuch = CAST(? AS INTEGER) AND (stand = 'offen' OR wunsch = 'offen')", [$id]);
        $this->tun('DELETE FROM berichte WHERE besuch = CAST(? AS INTEGER)', [$id]);
    }

    /** Nach dem Besuch berichtigt: von wem, wann, und bei einem dringenden, wann er bestellt war. Kein eigener Schritt für „Rückgängig“ („Besuch erledigt“ bleibt zurücknehmbar). */
    public function besuchtSetzen(int $id, array $in): void {
        $besucht = self::zeitpunkt($in['besucht'] ?? '', 'Besucht um');
        $bestellt = self::zeitpunkt($in['bestellt'] ?? '', 'Bestellt');
        $von = isset($in['von']) ? $this->von($in['von']) : null;          // steht „Besucht von“ in der Karte „Ziffern“, fehlt es hier und bleibt
        $war = $this->zeileVon($id);
        $this->sperre(function () use ($id, $besucht, $bestellt, $von): void {
            $b = $this->zeileVon($id);
            if ($b['stand'] !== 'erledigt') throw new \InvalidArgumentException('Dieser Besuch ist noch nicht erledigt.');
            if ($bestellt > 0 && (int)$b['dringend'] > 0 && $bestellt > ($besucht ?: (int)$b['erledigt'])) throw new \InvalidArgumentException('Der Besuch war vor der Bestellung. Bitte die Uhrzeiten prüfen.');
            // Dieselbe Minute wie zuvor ist keine Änderung: Der genaue Zeitpunkt bleibt
            $this->tun('UPDATE besuche SET von = ?, besucht = CAST(? AS INTEGER), bestellt = CAST(? AS INTEGER) WHERE id = CAST(? AS INTEGER)', [$von ?? $b['von'], self::eingabeZeit($besucht) === self::eingabeZeit((int)$b['erledigt']) ? 0 : $besucht,
                (int)$b['dringend'] === 0 ? 0 : (self::eingabeZeit($bestellt) === self::eingabeZeit((int)$b['dringend']) ? 0 : $bestellt), $id]);
            $this->merker()->tagSetzen($id, date('Y-m-d', $besucht ?: (int)$b['erledigt']));
        });
        $this->ziffernTour($war, $this->zeileVon($id));
    }

    /** Aufgabe für die Anmeldung, nach dem Besuch eingetragen oder geändert ('' = keine). */
    public function danachSetzen(int $id, string $text): int {
        $t = self::text($text, self::DANACH_MAX, 'Danach');
        $f = $this->sperre(function () use ($id, $t): int { $b = $this->zeileVon($id); return $this->schreiben($b, ['danach' => $t, 'danach_stand' => $b['stand'] === 'erledigt' && $t !== '' ? 'offen' : '', 'danach_wer' => '', 'danach_zeit' => 0]); });
        $this->merken();
        return $f;
    }

    /** Die Anmeldung hakt die Aufgabe ab. @return int Fassung für „Rückgängig“, 0 = war schon erledigt */
    public function danachErledigt(int $id, string $wer): int {
        $f = $this->sperre(function () use ($id, $wer): int { $b = $this->zeileVon($id); return $b['danach_stand'] === 'offen' ? $this->schreiben($b, ['danach_stand' => 'erledigt', 'danach_wer' => mb_substr($wer, 0, 80), 'danach_zeit' => time()]) : 0; });
        $this->merken();
        return $f;
    }

    // ---- Reihenfolge der Fahrt ------------------------------------------------------------------------------------------------

    /** @param list<string> $orte Schlüssel der Orte eines Abschnitts in der neuen Reihenfolge; Orte aus anderen Abschnitten behalten ihren Platz. */
    public function reihenfolge(array $orte): void {
        $orte = array_values(array_unique(array_filter($orte, static fn($o): bool => is_string($o) && preg_match('/^[ho]:.{0,120}$/Dus', $o) === 1)));
        if (!$orte || count($orte) > 200) return;
        $this->sperre(function () use ($orte): void {
            $alt = array_column($this->alle('SELECT ort FROM reihenfolge ORDER BY pos, ort'), 'ort');
            $stelle = count($alt);
            foreach ($alt as $i => $o) if (in_array($o, $orte, true)) { $stelle = $i; break; }
            $neu = array_values(array_diff($alt, $orte));
            array_splice($neu, min($stelle, count($neu)), 0, $orte);
            $zeiten = array_column($this->alle('SELECT ort, zeit FROM reihenfolge'), 'zeit', 'ort');
            $this->tun('DELETE FROM reihenfolge');
            foreach (array_slice($neu, 0, 1000) as $i => $o) $this->tun('INSERT INTO reihenfolge (ort, pos, zeit) VALUES (?, ?, ?)', [$o, $i, in_array($o, $orte, true) ? time() : (int)($zeiten[$o] ?? 0)]);
        });
    }

    // ---- Lesen ----------------------------------------------------------------------------------------------------------------

    /** Zeilen der Anschrift, die ein Kartendienst braucht: Straße und Ort, nie ein Name („c/o …“, Name des Heims). '' = daraus lässt sich nichts bestimmen. */
    public static function kartenAdresse(string $anschrift): string {
        $z = array_values(array_filter(array_map('trim', preg_split('/\R|,/u', $anschrift) ?: []), 'strlen'));
        foreach (array_reverse($z, true) as $i => $t) if (preg_match('/^(D-)?\d{5}\s+\pL/u', $t)) {
            for ($j = $i - 1; $j >= 0; $j--) if (preg_match('/\pL.*\s\d+\s*[a-z]?([-\/]\d+\s*[a-z]?)?$/iu', $z[$j])) return $z[$j] . ', ' . $t;
            return $t;
        }
        return '';
    }

    /** „12345 Beispielstadt“ → „Beispielstadt“; '' = keine Postleitzahl in der Anschrift. */
    private static function ortsname(string $anschrift): string { return preg_match('/(?:^|[\s,])(?:D-)?\d{5}\s+(\pL[^\n,]*)/u', $anschrift, $m) ? trim($m[1]) : ''; }

    /** Besuch mit allem, was die Seite braucht; null, wenn es den Patienten im Verzeichnis nicht mehr gibt. */
    private function mitPatient(array $b): ?array {
        $e = Verzeichnis::eintrag((int)$b['rid']);
        if (!$e || $e['art'] !== 'patient') return null;
        $heim = Verzeichnis::heimVon($e);
        $ausFax = !$heim && (int)$b['heim'] > 0;
        if ($ausFax) $heim = Verzeichnis::heimVon(['heim' => (int)$b['heim'], 'heim_bereich' => (int)$b['bereich'], 'zimmer' => '']);
        $anschrift = (string)($heim['anschrift'] ?? $e['anschrift']);
        $rufe = [];
        foreach ($heim['rufe'] ?? [] as $r) $rufe[] = ['nummer' => $r['nummer'], 'art' => $r['art'] === 'Wohnbereich' ? 'Station' : 'Heim'];
        $handy = (string)$e['handy'];
        foreach ([...($handy !== '' ? [['original' => $handy, 'art' => 'Handy']] : []), ...$e['nummern']] as $n) if (!in_array(Verzeichnis::schluessel((string)$n['original']), array_map(static fn($r) => Verzeichnis::schluessel($r['nummer']), $rufe), true))
            $rufe[] = ['nummer' => (string)$n['original'], 'art' => 'Patient' . ($n['art'] !== '' ? ' (' . $n['art'] . ')' : '')];
        $ort = $heim ? $heim['heim'] : self::ortsname($anschrift);
        return ['id' => (int)$b['id'], 'mitnehmen' => self::liste($b['mitnehmen'])] + $b + ['e' => $e, 'name' => Verzeichnis::name($e), 'wohnt' => $heim, 'aus_fax' => $ausFax && $heim !== null, 'platz' => $this->daten()->platz($e, $heim), 'anschrift' => $anschrift, 'karte' => self::kartenAdresse($anschrift), 'rufe' => $rufe,
            'ort' => $heim ? 'h:' . $heim['rid'] : 'o:' . mb_strtolower($ort), 'ortsname' => $ort !== '' ? $ort : 'Anschrift fehlt'];
    }

    public function besuch(int $id): ?array {
        $b = $this->alle("SELECT * FROM besuche WHERE id = CAST(? AS INTEGER) AND stand <> 'weg'", [$id])[0] ?? null;
        $o = $b ? $this->mitPatient($b) : null;
        if (!$o) return null;
        $q = [];
        foreach ($this->quellen($id) as $x) if ($m = self::QUELLEN[$x['modul']] ?? null) $q[] = ['modul' => $x['modul'], 'text' => $m[0], 'link' => sprintf($m[1], rawurlencode($x['kennung']))];
        $zuletzt = (int)$this->eins("SELECT MAX(erledigt) FROM besuche WHERE rid = CAST(? AS INTEGER) AND stand = 'erledigt' AND id <> CAST(? AS INTEGER)", [(int)$b['rid'], $id]);
        return $o + ['quellen' => $q, 'zuletzt' => $zuletzt];
    }

    /**
     * Offene Besuche: Abschnitt → Orte in Reihenfolge der Fahrt → Besuche (Dringendes zuerst). Ein Ort mit Dringendem rückt nach vorn, bis jemand danach selbst sortiert.
     * @return array<string, list<array{ort:string, name:string, heim:?array, anschrift:string, karte:string, rufe:list<array>, besuche:list<array>}>>
     */
    public function uebersicht(?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $sonntag = Zeiten::plus($heute, 7 - (int)date('N', (int)strtotime($heute . ' 12:00:00')));
        $folge = [];
        foreach ($this->alle('SELECT * FROM reihenfolge') as $r) $folge[$r['ort']] = [(int)$r['pos'], (int)$r['zeit']];
        $zuletzt = array_column($this->alle("SELECT rid, MAX(erledigt) AS z FROM besuche WHERE stand = 'erledigt' GROUP BY rid"), 'z', 'rid');
        $o = array_fill_keys(array_keys(self::ABSCHNITTE), []);
        foreach ($this->alle("SELECT * FROM besuche WHERE stand = 'offen'") as $b) {
            if (!($x = $this->mitPatient($b))) continue;
            $x['zuletzt'] = (int)($zuletzt[$b['rid']] ?? 0);
            $a = match (true) {
                $b['tag'] !== '' => $b['tag'] <= $heute ? 'heute' : ($b['tag'] <= $sonntag ? 'woche' : 'spaeter'),
                $b['faellig'] !== '' => $b['faellig'] <= $sonntag ? 'routine' : 'spaeter',
                default => 'ohne',
            };
            $o[$a][$x['ort']] ??= ['ort' => $x['ort'], 'name' => $x['ortsname'], 'heim' => $x['wohnt'], 'anschrift' => $x['wohnt'] ? $x['anschrift'] : '', 'karte' => $x['wohnt'] ? $x['karte'] : '',
                'rufe' => $x['wohnt'] ? (Verzeichnis::heimVon(['heim' => $x['wohnt']['rid'], 'heim_bereich' => 0, 'zimmer' => ''])['rufe'] ?? []) : [], 'besuche' => []];
            $o[$a][$x['ort']]['besuche'][] = $x;
        }
        foreach ($o as $a => $orte) {
            foreach ($orte as $k => $g) {
                // Im Heim nach Wohnbereich, Stockwerk, Zimmer; sonst nach Anschrift, Stockwerk, Tür: So liegen Nachbarn beieinander. Der Tag trennt nur, wo der Abschnitt mehrere hat.
                $station = $g['heim'] ? array_flip(array_map('intval', array_column(Verzeichnis::bereicheVon([$g['heim']['rid']])[$g['heim']['rid']] ?? [], 'bid'))) : [];
                usort($orte[$k]['besuche'], static fn(array $x, array $y): int => ($y['dringend'] > 0) <=> ($x['dringend'] > 0) ?: ($a === 'heute' ? 0 : strcmp($x['tag'] ?: $x['faellig'], $y['tag'] ?: $y['faellig']))
                    ?: ($g['heim'] ? ($station[$x['wohnt']['bid']] ?? 999) <=> ($station[$y['wohnt']['bid']] ?? 999) : strnatcasecmp($x['karte'], $y['karte']))
                    ?: Besuchsdaten::vergleich($x['platz']['stock'], $x['wohnt']['zimmer'] ?? $x['platz']['tuer'], $y['platz']['stock'], $y['wohnt']['zimmer'] ?? $y['platz']['tuer']) ?: strcasecmp($x['name'], $y['name']));
            }
            $vorn = static function (array $g) use ($folge): int { foreach ($g['besuche'] as $b) if ((int)$b['dringend'] > ($folge[$g['ort']][1] ?? 0)) return 0; return 1; };
            uasort($orte, static fn(array $x, array $y): int => $vorn($x) <=> $vorn($y) ?: ($folge[$x['ort']][0] ?? 9999) <=> ($folge[$y['ort']][0] ?? 9999) ?: ($x['heim'] === null) <=> ($y['heim'] === null) ?: strcasecmp($x['name'], $y['name']));
            $o[$a] = array_values($orte);
        }
        return $o;
    }

    /** Offene Aufgaben für die Anmeldung, älteste zuerst. */
    public function danach(): array { return array_values(array_filter(array_map($this->mitPatient(...), $this->alle("SELECT * FROM besuche WHERE danach_stand = 'offen' ORDER BY erledigt, id LIMIT 200")))); }

    /** Zuletzt erledigte Besuche. */
    public function erledigte(int $max = 200): array { return array_values(array_filter(array_map($this->mitPatient(...), $this->alle("SELECT * FROM besuche WHERE stand = 'erledigt' ORDER BY CASE WHEN besucht > 0 THEN besucht ELSE erledigt END DESC, id DESC LIMIT " . max(1, $max))))); }

    public function zahlen(): array {
        return ['offen' => (int)$this->eins("SELECT COUNT(*) FROM besuche WHERE stand = 'offen'"), 'erledigt' => (int)$this->eins("SELECT COUNT(*) FROM besuche WHERE stand = 'erledigt'")];
    }

    // ---- Patientenkarte -------------------------------------------------------------------------------------------------------

    /** Stand für die Patientenkarte (core.js): offener Besuch oder ['offen' => false]. */
    public function fuerKarte(int $rid): array {
        $b = $this->offenFuer($rid);
        if (!$b) return ['offen' => false];
        $heute = Zeiten::heute();
        $tag = (string)$b['tag'];
        return ['offen' => true, 'id' => (int)$b['id'], 'heute' => $tag !== '' && $tag <= $heute, 'link' => HausbesuchSeite::PFAD . '?id=' . (int)$b['id'], 'quellen' => array_map(static fn(array $q): string => $q['modul'] . ':' . $q['kennung'], $b['quellen']),
            'text' => 'Hausbesuch ' . ($tag !== '' ? ($tag < $heute ? 'heute' : self::tagText($tag, $heute)) . ' vorgemerkt' : ($b['faellig'] !== '' ? 'fällig ab ' . Zeiten::kurz((string)$b['faellig']) : 'vorgemerkt, noch ohne Tag'))];
    }

    // ---- Ziffern --------------------------------------------------------------------------------------------------------------

    /**
     * Besuche derselben Person im selben Haus auf derselben Fahrt: gleicher Tag und dazwischen kein anderes Haus. Voran steht der führende: der erste, den man dort besucht hat,
     * oder einer, der schon vor der Ankunft dringend bestellt war. Offene Besuche zählen nicht. @param array $b Zeile aus besuch()
     * @return array{vorher:list<array>, haus:int, zweiter:bool} vorher = leer, wenn dieser selbst führt; haus = alle dort; zweiter = derselbe Patient heute schon einmal
     */
    public function fahrt(array $b, int $jetzt): array {
        $o = ['vorher' => [], 'haus' => 1, 'zweiter' => false];
        $zeit = static fn(array $x): int => self::besuchtAm($x) ?: $jetzt;
        $tag = date('Y-m-d', $zeit($b));
        if ($b['von'] === '') return $o;
        $andere = array_filter($this->alle("SELECT * FROM besuche WHERE stand = 'erledigt' AND von = ? AND id <> CAST(? AS INTEGER)", [$b['von'], (int)$b['id']]), static fn(array $x): bool => date('Y-m-d', $zeit($x)) === $tag);
        $alle = array_filter(array_map($this->mitPatient(...), $andere));
        foreach ($alle as $x) if ((int)$x['rid'] === (int)$b['rid']) $o['zweiter'] = true;
        $alle[] = $b;
        usort($alle, static fn(array $x, array $y): int => $zeit($x) <=> $zeit($y) ?: (int)$x['id'] <=> (int)$y['id']);
        $haus = static fn(array $x): string => $x['wohnt'] ? 'h:' . $x['wohnt']['rid'] : 'a:' . mb_strtolower((string)preg_replace('/[\s,]+/u', ' ', trim((string)$x['anschrift'])));
        $ich = (int)array_search((int)$b['id'], array_map('intval', array_column($alle, 'id')), true);
        if ($haus($b) === 'a:') return $o;
        for ($von = $ich; $von > 0 && $haus($alle[$von - 1]) === $haus($b); $von--);
        for ($bis = $ich; $bis < count($alle) - 1 && $haus($alle[$bis + 1]) === $haus($b); $bis++);
        $gruppe = array_values(array_filter(array_slice($alle, $von, $bis - $von + 1), static fn(array $x): bool => (int)$x['id'] === (int)$b['id'] || (int)$x['rid'] !== (int)$b['rid']));
        $o['haus'] = count($gruppe);
        $an = $zeit($gruppe[0]);
        usort($gruppe, static fn(array $x, array $y): int => (self::bestelltAm($y) > 0 && self::bestelltAm($y) <= $an) <=> (self::bestelltAm($x) > 0 && self::bestelltAm($x) <= $an) ?: $zeit($x) <=> $zeit($y) ?: (int)$x['id'] <=> (int)$y['id']);
        foreach ($gruppe as $x) {
            if ((int)$x['id'] === (int)$b['id']) break;
            $a = $this->daten()->patient((int)$x['rid']);
            $o['vorher'][] = ['system' => Ziffernlage::system((string)$x['e']['versicherung'], $a['hzv']), 'ort' => Besuchsdaten::wohnform($a, $x['e']), 'tuer' => $x['platz']['tuer'], 'stock' => $x['platz']['stock'], 'bereich' => (int)($x['wohnt']['bid'] ?? 0),
                'zeit' => new \DateTimeImmutable('@' . $an)];
        }
        return $o;
    }

    /** Merkmale eines Besuchs für Ziffern::vorschlag(); vor „Besuch erledigt“ mit der Uhrzeit von jetzt und mit $von als der angemeldeten Person. @return array{lage:array, merker:list<array>, wahl:array}|array{} */
    public function ziffernLage(int $id, string $von = '', ?int $jetzt = null): array {
        $b = $this->besuch($id);
        if (!$b) return [];
        $jetzt ??= time();
        if ($b['von'] === '') $b['von'] = $this->von($von);
        $zone = new \DateTimeZone('Europe/Berlin');
        $zeit = static fn(int $z): \DateTimeImmutable => (new \DateTimeImmutable('@' . $z))->setTimezone($zone);
        $t = $zeit(self::besuchtAm($b) ?: $jetzt); $tag = $t->format('Y-m-d');
        $a = $this->daten()->patient((int)$b['rid']);
        $m = $this->merker()->besuch($id); $merker = $this->merker()->fuer((int)$b['rid']);
        $ort = $this->entfernung()->fuer((string)$b['anschrift']);
        [$rolle, $konto] = explode(':', $b['von'], 2) + ['', ''];
        $frei = [];          // gesetzliche Feiertage; ohne gewähltes Land die in Bayern (KVB und HZV Bayern)
        foreach ([(int)substr($tag, 0, 4) - 1, (int)substr($tag, 0, 4), (int)substr($tag, 0, 4) + 1] as $jahr) foreach ($this->zeiten->feiertagsliste($jahr) ?: Feiertage::liste('BY', $jahr) as $f) if ($f['art'] === 'gesetzlich' || ($f['art'] === 'regional' && ($f['aktiv'] ?? false))) $frei[$f['datum']] = true;
        $uhr = $t->format('H:i');
        $sprech = array_filter($this->zeiten->offenAm($tag), static fn(string $f): bool => $uhr >= substr($f, 0, 5) && $uhr < substr($f, 6));
        $lage = Ziffernlage::rechnen(['system' => Ziffernlage::system((string)$b['e']['versicherung'], $a['hzv']), 'id' => $id, 'von' => $rolle, 'zeit' => $t, 'bestellt' => self::bestelltAm($b) > 0 ? $zeit(self::bestelltAm($b)) : null, 'dringend' => (int)$b['dringend'] > 0,
            'alter' => Ziffernlage::alter((string)$b['e']['geburt'], $tag), 'ort' => $b['wohnt'] ? 'heim' : Besuchsdaten::wohnform($a, $b['e']), 'tuer' => $b['platz']['tuer'], 'stock' => $b['platz']['stock'], 'bereich' => (int)($b['wohnt']['bid'] ?? 0),
            'meter' => $ort['umzug'] ? null : $ort['m'], 'zone' => $ort['umzug'] ? '' : $ort['zone'], 'patient' => $a, 'heim' => $b['wohnt'] ? $this->daten()->heim((int)$b['wohnt']['rid']) : null, 'person' => ctype_digit($konto) ? Besuchsdaten::person($this->db, (int)$konto) : [],
            'sprechzeit' => (bool)$sprech, 'assess' => Ziffernmerker::assessment($merker, $a['assess'], $tag, $id), 'angaben' => $m['angaben']] + $this->fahrt($b, $jetzt), static fn(string $d): bool => isset($frei[$d]));
        return ['lage' => $lage, 'merker' => $merker, 'wahl' => $m['wahl']];
    }

    /** Vorschlag der Ziffern zu einem Besuch. @return array Ziffern::vorschlag(), leer ohne Besuch */
    public function ziffern(int $id, string $von = '', ?int $jetzt = null): array {
        $l = $this->ziffernLage($id, $von, $jetzt);
        return $l ? Ziffern::vorschlag($l['lage'], $l['merker'], Ziffern::satz($l['lage']['tag']), $l['wahl']) : [];
    }

    /** Angaben und Haken zu einem Besuch speichern. Ist er schon erledigt, gelten die angehakten Ziffern gleich als eingetragen, sonst erst mit ziffernMerken() nach „Besuch erledigt“. */
    public function ziffernSpeichern(int $id, array $angaben, array $wahl, string $wer): void {
        $this->sperre(function () use ($id, $angaben, $wahl, $wer): void {
            $b = $this->zeileVon($id);
            if ($b['stand'] === 'weg') self::mussOffenSein($b);
            $this->merker()->speichern($id, $angaben, $wahl, Ziffern::satz(date('Y-m-d', self::besuchtAm($b) ?: time()))['gueltig_ab'], $wer);
            if ($b['stand'] === 'erledigt') $this->merkerNeu($id);
        });
    }

    /** Die angehakten Ziffern eines erledigten Besuchs als eingetragen merken; ohne „Besucht von“ nichts. */
    public function ziffernMerken(int $id): void { $this->sperre(fn() => $this->merkerNeu($id)); }

    private function merkerNeu(int $id): void {
        $b = $this->zeileVon($id);
        if ($b['stand'] !== 'erledigt') return;
        $l = $b['von'] !== '' ? $this->ziffernLage($id) : [];
        $v = $l ? Ziffern::vorschlag($l['lage'], $l['merker'], Ziffern::satz($l['lage']['tag']), $l['wahl']) : null;
        if ($v) $this->merker()->setzen($id, (int)$b['rid'], $l['lage']['tag'], $v); else $this->merker()->weg($id);
        // Schon in T2med eingetragen und jetzt anders: Der Haken geht weg, der alte Wortlaut bleibt zum Vergleichen
        $m = $this->merker()->besuch($id);
        if ($m['ein_zeit'] > 0 && $m['ein_text'] !== ($v ? Ziffern::text($v) : '')) $this->merker()->eingetragen($id, false, null);
    }

    // ---- Ziffern: Einstellung, Karte und Tour ---------------------------------------------------------------------------------

    /** Zwischen den Ziffern beim Kopieren; welche Schreibweise T2med annimmt, ist nicht geprüft. */
    public const TRENNER = ['leer' => [' ', 'Leerzeichen: 01410 Z2'], 'strich' => ['-', 'Bindestrich: 01410-Z2'], 'komma' => [', ', 'Komma: 01410, Z2']];

    /** Ab Werk aus. seit = Tag des Einschaltens: Frühere Besuche stehen nicht als „noch offen“ da. @return array{an:bool, seit:int, trenner:string} */
    public static function ziffernEinst(Database $db): array {
        $d = json_decode((string)$db->setting('ziffern.einst'), true);
        return ['an' => is_array($d) && ($d['an'] ?? false) === true, 'seit' => is_int($d['seit'] ?? null) ? $d['seit'] : 0, 'trenner' => is_string($d['trenner'] ?? null) && isset(self::TRENNER[$d['trenner']]) ? $d['trenner'] : 'leer'];
    }

    public function ziffernEinstellen(bool $an, string $trenner): void {
        $war = self::ziffernEinst($this->db);
        $this->db->store('ziffern.einst', (string)json_encode(['an' => $an, 'seit' => $an && !$war['an'] ? (int)strtotime(Zeiten::heute()) : $war['seit'], 'trenner' => isset(self::TRENNER[$trenner]) ? $trenner : 'leer'], JSON_THROW_ON_ERROR));
        if ($an && !$war['an']) foreach ($this->alle("SELECT * FROM besuche WHERE stand = 'erledigt' AND erledigt >= CAST(? AS INTEGER) GROUP BY von", [(int)strtotime(Zeiten::heute())]) as $b) $this->ziffernTour($b);
    }

    /**
     * Nach „Besuch erledigt“, „Rückgängig“ oder einer Berichtigung: die Ziffern aller Besuche dieser Person an diesem Tag neu merken, denn wer im selben Haus führt, kann sich
     * geändert haben. Ein Fehler hier darf nie den Besuch aufhalten; ins Protokoll kommt nur seine Art. @param array ...$besuche Zeilen aus besuche
     */
    private function ziffernTour(array ...$besuche): void {
        if (!self::ziffernEinst($this->db)['an']) return;
        $touren = []; $ids = [];
        foreach ($besuche as $b) { if ($b['stand'] === 'erledigt') $touren[$b['von'] . '|' . date('Y-m-d', self::besuchtAm($b))] = true; $ids[] = (int)$b['id']; }
        try {
            $this->sperre(function () use ($touren, $ids): void {
                foreach ($this->alle("SELECT * FROM besuche WHERE stand = 'erledigt' ORDER BY CASE WHEN besucht > 0 THEN besucht ELSE erledigt END, id") as $b)
                    if (in_array((int)$b['id'], $ids, true) || isset($touren[$b['von'] . '|' . date('Y-m-d', self::besuchtAm($b))])) $this->merkerNeu((int)$b['id']);
            });
        } catch (\Throwable $e) { error_log('Ziffern zum Hausbesuch nicht gemerkt: ' . $e::class); }
    }

    /** Alles für die Karte „Ziffern“ bzw. eine Zeile der Tour; $von = Vorauswahl der angemeldeten Person. @return array{b:array, lage:array, merker:list<array>, wahl:array, satz:array, v:array, m:array}|array{} */
    public function ziffernStand(int $id, string $von = ''): array {
        $b = $this->besuch($id);
        $l = $b ? $this->ziffernLage($id, $von) : [];
        if (!$l) return [];
        $satz = Ziffern::satz($l['lage']['tag']);
        return ['b' => $b, 'satz' => $satz, 'v' => Ziffern::vorschlag($l['lage'], $l['merker'], $satz, $l['wahl']), 'm' => $this->merker()->besuch($id)] + $l;
    }

    /**
     * Wie ziffernStand(), für die Anzeige: Kam nach „Besuch erledigt“ etwas dazu (Entfernung gefunden, Versicherung oder Vertrag im Verzeichnis eingetragen), wird die Tour neu
     * gemerkt; ein Haken „In T2med eingetragen“ zu einem anderen Wortlaut geht dabei weg. Abgehaktes von früheren Tagen bleibt, wie es eingetragen wurde.
     */
    public function ziffernFrisch(int $id, string $von = ''): array {
        $s = $this->ziffernStand($id, $von);
        if (!$s || $s['b']['stand'] !== 'erledigt' || $s['b']['von'] === '' || ($s['m']['ein_zeit'] > 0 && $s['lage']['tag'] !== Zeiten::heute())) return $s;
        if (Ziffernmerker::aktuell($id, $s['merker'], $s['v']) && ($s['m']['ein_zeit'] === 0 || $s['m']['ein_text'] === Ziffern::text($s['v']))) return $s;
        if ($s['lage']['tag'] === Zeiten::heute()) $this->ziffernTour($this->zeileVon($id));
        else $this->sperre(fn() => $this->merkerNeu($id));          // früherer Tag: nur dieser Besuch, sonst verlöre ein Nachbar beim bloßen Ansehen seinen Haken
        return $this->ziffernStand($id, $von);
    }

    /** Am Patienten hat sich etwas geändert, das den Vorschlag betrifft (z. B. die Versicherung): die ganze Tour, denn auch der Nachbar kann davon abhängen. */
    public function ziffernNeu(int $id): void { $this->ziffernTour($this->zeileVon($id)); }

    /** Kurzer Prüfwert des Wortlauts: „In T2med eingetragen“ gilt nur für das, was die Seite gezeigt hat. */
    public static function ziffernMarke(array $v): string { return substr(hash('sha256', Ziffern::text($v)), 0, 12); }

    /** Erledigte Besuche seit dem Einschalten, deren Ziffern noch niemand als eingetragen abgehakt hat. */
    public function ziffernOffen(): int {
        $e = self::ziffernEinst($this->db);
        return $e['an'] ? (int)$this->eins("SELECT COUNT(*) FROM besuche b LEFT JOIN ziffern z ON z.besuch = b.id WHERE b.stand = 'erledigt' AND b.erledigt >= CAST(? AS INTEGER) AND COALESCE(z.ein_zeit, 0) = 0", [$e['seit']]) : 0;
    }

    /** Liste für die Anmeldung: die Besuche von heute und was von früher noch offen ist, jeweils in der Reihenfolge der Fahrt. @return array{heute:list<array>, frueher:list<array>} */
    public function ziffernListe(): array {
        $o = ['heute' => [], 'frueher' => []]; $heute = Zeiten::heute();
        foreach ($this->alle("SELECT b.id, b.erledigt, b.besucht, b.stand, COALESCE(z.ein_zeit, 0) AS ein FROM besuche b LEFT JOIN ziffern z ON z.besuch = b.id WHERE b.stand = 'erledigt' AND b.erledigt >= CAST(? AS INTEGER) ORDER BY CASE WHEN b.besucht > 0 THEN b.besucht ELSE b.erledigt END, b.id", [self::ziffernEinst($this->db)['seit']]) as $z) {
            $da = date('Y-m-d', self::besuchtAm($z)) === $heute;
            if (($da || (int)$z['ein'] === 0) && ($s = $this->ziffernFrisch((int)$z['id']))) $o[$da ? 'heute' : 'frueher'][] = $s;
        }
        return $o;
    }

    /**
     * Ein Klick in der Karte „Ziffern“, je für sich gespeichert (zwei Geräte überschreiben sich nicht):
     *   an:<Ziffer>:1|0 · ang:<Angabe>:<Wert> ('' = wieder von selbst) · weg:koop|palliativ|'' · von:<wer> · hand:<Ziffer> (schon abgerechnet) · handweg:<System>:<Ziffer>:<Tag> · ein:1:<Marke>|0
     */
    public function ziffernKlick(int $id, string $befehl, string $wer, string $vorwahl = ''): void {
        [$was, $k, $w, $x] = explode(':', $befehl, 4) + ['', '', '', ''];
        $b = $this->zeileVon($id);
        if ($b['stand'] === 'weg') self::mussOffenSein($b);
        if ($was === 'von') {
            if (($von = $this->von(substr($befehl, 4))) === '') throw new \InvalidArgumentException('Bitte wählen, wer besucht hat.');
            if ($b['stand'] === 'offen') $this->speichern($id, ['von' => $von]);
            else { $this->sperre(fn() => $this->tun('UPDATE besuche SET von = ? WHERE id = CAST(? AS INTEGER)', [$von, $id])); $this->ziffernTour($b, $this->zeileVon($id)); }
            return;
        }
        $this->sperre(function () use ($id, $was, $k, $w, $x, $wer, $vorwahl): void {
            $s = $this->ziffernStand($id, $vorwahl);
            if (!$s) throw new \InvalidArgumentException('Diesen Besuch gibt es nicht mehr.');
            [$angaben, $wahl] = [$s['m']['angaben'], $s['wahl']];
            $zeile = static function (string $k) use ($s): array { foreach ([...$s['v']['zeilen'], ...array_merge(...array_column($s['v']['wege'], 'zeilen'))] as $z) if ($z['ziffer'] === $k && $k !== '') return $z; throw new \InvalidArgumentException('Der Vorschlag hat sich inzwischen geändert. Bitte noch einmal ansehen.'); };
            switch ($was) {
                case 'an':
                    $zeile($k);
                    unset($wahl['an'][$k]);          // der jüngste Klick steht hinten
                    $wahl['an'][$k] = $w === '1' ? 1 : 0;
                    break;
                case 'ang':
                    if (!isset(Ziffernlage::ANGABEN[$k])) throw new \InvalidArgumentException('Ungültige Angabe.');
                    unset($angaben[$k]);
                    if (trim($w) !== '' && !($neu = Ziffernmerker::angabenPruefen([$k => trim($w)]))) throw new \InvalidArgumentException('Bitte eine Zahl von 0 bis 1440 eintragen.');
                    $angaben += $neu ?? [];
                    break;
                case 'weg': $wahl['weg'] = $k; break;
                case 'hand':
                    $z = $zeile($k); $q = Ziffern::quartal($s['lage']['tag']);
                    $this->merker()->vonHand((int)$s['b']['rid'], $z['kvb'] ? 'ebm' : $s['v']['system'], $k, sprintf('%04d-%02d-01', intdiv($q, 4), $q % 4 * 3 + 1), true);
                    break;
                case 'handweg': $this->merker()->vonHand((int)$s['b']['rid'], $k, $w, $x, false); break;
                case 'ein':
                    if ($s['b']['stand'] !== 'erledigt') throw new \InvalidArgumentException('Dieser Besuch ist noch nicht erledigt.');
                    if ($k === '1' && $w !== self::ziffernMarke($s['v'])) throw new \InvalidArgumentException('Der Vorschlag hat sich inzwischen geändert. Bitte noch einmal ansehen.');
                    if ($k === '1') $this->merkerNeu($id);
                    $this->merker()->eingetragen($id, $k === '1', Ziffern::text($s['v']), $wer);
                    return;
                default: throw new \InvalidArgumentException('Unbekannte Aktion.');
            }
            if (in_array($was, ['an', 'ang', 'weg'], true)) $this->merker()->speichern($id, $angaben, $wahl, $s['satz']['gueltig_ab'], $wer);
            if ($s['b']['stand'] === 'erledigt') $this->merkerNeu($id);
        });
    }

    // ---- Aufräumen ------------------------------------------------------------------------------------------------------------

    /** Erledigtes nach der eingestellten Frist, Entfallenes am nächsten Tag, Besuche gelöschter Patienten sofort. Eine offene Aufgabe für die Anmeldung und ein nicht übernommener Bericht vom Handy und eine Dokumentation, die noch nicht in der Akte steht, halten ihren Besuch. @return int Anzahl */
    public function aufraeumen(?int $jetzt = null, bool $orte = true): int {
        $jetzt ??= time();
        $weg = array_column($this->alle("SELECT id FROM besuche WHERE (stand = 'erledigt' AND danach_stand <> 'offen' AND erledigt < CAST(? AS INTEGER) AND NOT EXISTS (SELECT 1 FROM berichte r WHERE r.besuch = besuche.id AND (r.stand = 'offen' OR r.wunsch = 'offen')) AND NOT EXISTS (SELECT 1 FROM dokus d WHERE d.besuch = besuche.id AND d.stand <> 'fertig' AND d.leer = 0)) OR (stand = 'weg' AND erledigt < CAST(? AS INTEGER))",
            [$jetzt - $this->einstellungen()['behalten'] * 86400, $jetzt - 86400]), 'id');
        // Leeres oder nicht lesbares Verzeichnis (Wiederherstellung, Einlesen): dann nichts löschen
        if ((Verzeichnis::stand()['patienten'] ?? 0) > 0) foreach ($this->alle('SELECT id, rid FROM besuche') as $b) if ((Verzeichnis::eintrag((int)$b['rid'])['art'] ?? '') !== 'patient') $weg[] = $b['id'];
        foreach ($weg = array_unique(array_map('intval', $weg)) as $id) $this->loeschenGanz($id);
        Besuchsdoku::aufraeumen($this->pdo, $this->einstellungen()['doku'], $jetzt);
        Besuchsdruck::besuchtNachtragen($this->pdo);
        Besuchsdruck::aufraeumen($this->pdo, $this->ordner, $this->einstellungen()['ausdruck'], $jetzt);
        $this->daten()->aufraeumen();
        $this->merker()->aufraeumen($jetzt);
        if ($orte) $this->entfernung()->aufraeumen();          // sieht alle Anschriften durch, deshalb nicht bei jedem Öffnen der Seite
        $this->tun("DELETE FROM berichte WHERE besuch = 0 AND wirkung = 1 AND stand <> 'offen' AND wunsch <> 'offen' AND MAX(geprueft_zeit, angekommen) < CAST(? AS INTEGER)", [$jetzt - $this->einstellungen()['behalten'] * 86400]);
        $this->merken();
        return count($weg);
    }
}
