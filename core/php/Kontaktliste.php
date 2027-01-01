<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * „Für den nächsten Kontakt“: eine kleine Liste je Patient (Knopf „Auf die Liste“ an der Patientenkarte). Was nicht eilt, wird hier gesammelt und beim nächsten Termin,
 * Anruf oder Hausbesuch in einem Zug abgehakt.
 *
 * Eigene Datei kontaktliste.sqlite im Ordner der Basis (0600), die kein Modul lesen kann. Der Patient steht darin nur mit seiner Kennung (rid) aus dem Verzeichnis.
 * Ein Punkt weiß, woher er kommt (Modul und Kennung). Ein Anliegen im Telefon steht höchstens einmal offen; aus einem Dokument dürfen mehrere kommen, jeder Text einmal.
 *
 * Nichts bleibt liegen: Ein Punkt ist überfällig, sobald sein Datum erreicht ist, ohne Datum nach der eingestellten Zahl von Wochen (0 = nie). „Weiter warten“ schiebt ihn
 * um vier Wochen. Jeder Schritt merkt den Stand davor (davor) und zählt die Fassung hoch: „Rückgängig“ gilt nur für genau diesen Schritt.
 *
 * Die Module Telefon und Dokumente bekommen nur Kennung und Stand ihrer Vorgänge (kontaktliste.json, docs/MODUL-SCHNITTSTELLE.md), nie Text oder Patient.
 * Protokolle und Startseite enthalten nur Zahlen.
 */
final class Kontaktliste {
    private const FASSUNG = 1;
    public const TEXT_MAX = 200;
    public const WOHER_MAX = 60;
    public const OFFEN_MAX = 60;            // offene Punkte je Patient
    public const WARTEN_TAGE = 28;          // „Weiter warten“
    public const MELDEN_TAGE = 30;          // so lange nennt kontaktliste.json einen abgehakten Vorgang noch
    public const VORGABE = ['wochen' => 4, 'behalten' => 90];
    /** Modul => [Herkunft, Adresse mit %s, je Vorgang nur ein Punkt]. Die Module nennen nur eine Kennung, den Weg dorthin kennt die Basis. */
    public const QUELLEN = ['telefon' => ['Anliegen', '/telefon/?id=%s', true], 'dokumente' => ['Dokument', '/dokumente/?id=%s', false], 'recall' => ['Recall', '', true]];
    private const STAND = ['text', 'faellig', 'warten', 'stand', 'erledigt', 'erledigt_wer'];

    private \PDO $pdo;
    /** Nach dazu(): neue Punkte auf dieser Liste und davon die weiteren, die vom früheren Patienten mitkamen. */
    public int $neu = 0;
    public int $umgezogen = 0;

    public function __construct(private Database $db, string $ordner) {
        $datei = $ordner . '/kontaktliste.sqlite';
        $neu = !is_file($datei);
        $this->pdo = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod($datei, 0600);
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        if ((int)$this->pdo->query('PRAGMA user_version')->fetchColumn() < self::FASSUNG) $this->sperre(function (): void {
            if ((int)$this->eins('PRAGMA user_version') >= 1) return;
            $this->pdo->exec("CREATE TABLE punkte (id INTEGER PRIMARY KEY AUTOINCREMENT, rid INTEGER NOT NULL, text TEXT NOT NULL, modul TEXT NOT NULL DEFAULT '', kennung TEXT NOT NULL DEFAULT '', woher TEXT NOT NULL DEFAULT '',
                faellig TEXT NOT NULL DEFAULT '', warten TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL DEFAULT 'offen', erledigt INTEGER NOT NULL DEFAULT 0, erledigt_wer TEXT NOT NULL DEFAULT '',
                davor TEXT NOT NULL DEFAULT '', fassung INTEGER NOT NULL DEFAULT 1, wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL, geaendert INTEGER NOT NULL)");
            $this->pdo->exec('CREATE INDEX punkte_rid ON punkte (rid, stand)');
            $this->pdo->exec('CREATE INDEX punkte_stand ON punkte (stand, erledigt)');
            $this->pdo->exec('CREATE INDEX punkte_quelle ON punkte (modul, kennung)');
            $this->pdo->exec('PRAGMA user_version = ' . self::FASSUNG);
        });
        Verzeichnis::stand();                  // nach einem Update stellt das Verzeichnis sich erst beim Öffnen um
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function eins(string $sql, array $werte = []): mixed { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchColumn(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }

    /** Alles oder nichts; Schreibsperre von Anfang an, damit zwei Klicks sich nicht überholen. */
    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    // ---- Einstellungen, Zahl für die Startseite, Meldung an die Module ----------------------------------------------------------

    /** @return array{wochen:int, behalten:int} */
    public static function einstellungen(Database $db): array {
        $d = json_decode((string)$db->setting('kontaktliste.einst'), true);
        $o = self::VORGABE;
        foreach ($o as $k => $v) if (is_array($d) && is_int($d[$k] ?? null)) $o[$k] = $d[$k];
        return $o;
    }

    public static function einstellungenSpeichern(Database $db, array $in): void {
        $zahl = static function (string $k, int $von, int $bis, string $was) use ($in): int {
            $t = is_string($in[$k] ?? null) ? trim($in[$k]) : '';
            if (!ctype_digit($t) || (int)$t < $von || (int)$t > $bis) throw new \InvalidArgumentException("$was: bitte eine Zahl von $von bis $bis.");
            return (int)$t;
        };
        $db->store('kontaktliste.einst', (string)json_encode(['wochen' => $zahl('wochen', 0, 52, 'Überfällig nach Wochen')] + self::einstellungen($db)));
    }

    /** Aus dem Recall übernommen, und der Patient bekommt inzwischen keinen mehr (Vertretung, nicht mehr bei uns, verstorben): Der offene Punkt ruht wie die Erinnerung selbst und ist nach dem Zurücknehmen wieder da. */
    private static function ruht(array $p): bool { return $p['modul'] === 'recall' && $p['stand'] === 'offen' && Verzeichnis::ohneAngebot(['rid' => (int)$p['rid']]) !== ''; }

    /** Tag, ab dem ein offener Punkt überfällig ist; '' = nie. */
    private static function ab(array $p, int $wochen): string {
        if ($p['faellig'] !== '') return $p['faellig'];
        if ($wochen === 0) return '';
        return $p['warten'] !== '' ? $p['warten'] : Zeiten::plus(date('Y-m-d', (int)$p['zeit']), 7 * $wochen);
    }

    /** Zahl je Tag für die Startseite merken (stimmt so auch über Mitternacht) und den Modulen den Stand ihrer Vorgänge geben. Unter der Sperre: Der letzte Schritt schreibt zuletzt. */
    public function merken(): void {
        $this->sperre(function (): void {
            $wochen = self::einstellungen($this->db)['wochen'];
            $tage = [];
            foreach ($this->alle("SELECT rid, modul, stand, faellig, warten, zeit FROM punkte WHERE stand = 'offen'") as $p) if (!self::ruht($p) && ($t = self::ab($p, $wochen)) !== '') $tage[$t] = ($tage[$t] ?? 0) + 1;
            ksort($tage);
            $neu = (string)json_encode(['tage' => (object)$tage], JSON_THROW_ON_ERROR);
            if ($neu !== $this->db->setting('kontaktliste.stand')) $this->db->store('kontaktliste.stand', $neu);
            foreach (['telefon', 'dokumente'] as $modul) $this->melden($modul);
        });
    }

    /**
     * Stand der Vorgänge an ihr Modul: arbeitsplatz/<modul>/kontaktliste.json {format, vorgaenge: {Kennung: {stand offen|erledigt, marke, zeit, wer}}}. Was nicht (mehr) dasteht, ist nicht auf der
     * Liste – das Modul holt es dann nach vorn, damit nichts verschwindet. marke ändert sich mit jedem Schritt; wer = Person der Praxis, die abgehakt hat.
     */
    private function melden(string $modul): void {
        $ordner = Bereiche::ordner($modul);
        if (!@is_dir($ordner) || is_link($ordner)) return;
        $o = [];
        foreach ($this->alle("SELECT id, kennung, stand, fassung, geaendert, erledigt_wer FROM punkte WHERE modul = ? AND (stand = 'offen' OR erledigt > CAST(? AS INTEGER)) ORDER BY geaendert, id",
            [$modul, time() - self::MELDEN_TAGE * 86400]) as $p) {
            $k = (string)$p['kennung'];
            if (($o[$k]['stand'] ?? '') === 'offen' && $p['stand'] !== 'offen') continue;          // mehrere Punkte aus einem Dokument: offen geht vor
            if ($p['stand'] === 'weg') { unset($o[$k]); continue; }                                 // zuletzt zurückgeholt: ein früher abgehakter Punkt gilt nicht wieder
            $o[$k] = ['stand' => $p['stand'], 'marke' => $p['id'] . '.' . $p['fassung'], 'zeit' => (int)$p['geaendert'], 'wer' => $p['stand'] === 'erledigt' ? (string)$p['erledigt_wer'] : ''];
        }
        ksort($o, SORT_STRING);
        $neu = (string)json_encode(['format' => 1, 'vorgaenge' => (object)$o], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        Bereiche::hinlegen($ordner . '/kontaktliste.json', $neu);         // das Modul liest sie (Gruppe des Ordners ist ph-core); weder Text noch Patient
    }

    /** Überfällige Punkte heute, ohne die Datei zu öffnen. */
    public static function stand(Database $db, ?string $heute = null): int {
        $heute ??= Zeiten::heute();
        $d = json_decode((string)$db->setting('kontaktliste.stand'), true);
        $n = 0;
        foreach (is_array($d) && is_array($d['tage'] ?? null) ? $d['tage'] : [] as $tag => $z) if ((string)$tag <= $heute) $n += (int)$z;
        return $n;
    }

    // ---- Eingaben prüfen --------------------------------------------------------------------------------------------------------

    private static function zeile(mixed $v): string { return trim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', is_string($v) ? $v : '')); }

    private static function text(mixed $v): string {
        $t = self::zeile($v);
        if ($t === '') throw new \InvalidArgumentException('Bitte eintragen, was beim nächsten Kontakt zu tun ist.');
        if (mb_strlen($t) > self::TEXT_MAX) throw new \InvalidArgumentException('Höchstens ' . self::TEXT_MAX . ' Zeichen je Punkt.');
        return $t;
    }

    /** '' = kein Datum; sonst heute oder später. */
    private static function tag(mixed $v): string {
        $t = self::zeile($v);
        if ($t === '') return '';
        try { $d = Zeiten::datum($t, 'Datum'); } catch (Problem $e) { throw new \InvalidArgumentException($e->getMessage()); }
        $heute = Zeiten::heute();
        if ($d < $heute) throw new \InvalidArgumentException('Das Datum liegt in der Vergangenheit.');
        if ($d > Zeiten::plus($heute, 731)) throw new \InvalidArgumentException('Das Datum liegt mehr als zwei Jahre voraus.');
        return $d;
    }

    // ---- Schritte ---------------------------------------------------------------------------------------------------------------

    /** Punkt dieses Patienten; $rid 0 = gleich welcher (Seite „Überfällig“). */
    private function punkt(int $id, int $rid): array {
        $p = $this->alle("SELECT * FROM punkte WHERE id = CAST(? AS INTEGER) AND stand <> 'weg'", [$id])[0] ?? null;
        if (!$p || ($rid > 0 && (int)$p['rid'] !== $rid)) throw new \InvalidArgumentException('Diesen Punkt gibt es nicht mehr.');
        return $p;
    }

    /** Stand schreiben; davor = Stand vor dem Schritt für „Rückgängig“. @return array{int, int} [id, Fassung] */
    private function schreiben(array $p, array $neu, bool $merken = true): array {
        $neu += ['davor' => $merken ? (string)json_encode(array_intersect_key($p, array_flip(self::STAND)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : '', 'fassung' => (int)$p['fassung'] + 1, 'geaendert' => time()];
        $this->tun('UPDATE punkte SET ' . implode(', ', array_map(static fn(string $k): string => "$k = ?", array_keys($neu))) . ' WHERE id = CAST(? AS INTEGER)', [...array_values($neu), (int)$p['id']]);
        return [(int)$p['id'], (int)$neu['fassung']];
    }

    /** Steht dasselbe schon offen? Je Anliegen bzw. Recall nur einmal, sonst derselbe Text. */
    private function offenGleich(int $rid, string $modul, string $kennung, string $text, int $ausser = 0): bool {
        $einmal = $modul !== '' && self::QUELLEN[$modul][2];
        foreach ($this->alle("SELECT id, modul, kennung, text FROM punkte WHERE rid = CAST(? AS INTEGER) AND stand = 'offen'", [$rid]) as $p) {
            if ((int)$p['id'] === $ausser) continue;
            if ($einmal ? $p['modul'] === $modul && $p['kennung'] === $kennung : ($p['modul'] === $modul && $p['kennung'] === $kennung || $modul === '') && mb_strtolower($p['text']) === mb_strtolower($text)) return true;
        }
        return false;
    }

    /**
     * Auf die Liste setzen. $in: texte (oder text), faellig, modul, kennung, woher („Brief der Kardiologie“). Ein Text aus einem Modul darf zu lang sein, er wird gekürzt.
     * Ein Anliegen oder Dokument gehört einem Patienten: Stand es bei einem anderen, ziehen dessen offene Punkte mit Text und Datum um ($umgezogen = Zahl derer, die nicht in texte stehen).
     * @return list<array{int, int}> Schritte [id, Fassung], neue Punkte zuerst; leer = stand alles schon da
     */
    public function dazu(int $rid, array $in, string $wer): array {
        $e = Verzeichnis::eintrag($rid);
        if (!$e || $e['art'] !== 'patient') throw new \InvalidArgumentException('Der Patient steht nicht im Verzeichnis.');
        $texte = [];
        foreach (array_slice(is_array($in['texte'] ?? null) ? array_values($in['texte']) : [$in['text'] ?? ''], 0, 20) as $t) if (!in_array($t = self::text($t), $texte, true)) $texte[] = $t;
        if (!$texte) throw new \InvalidArgumentException('Bitte mindestens einen Punkt wählen.');
        $tag = self::tag($in['faellig'] ?? '');
        $modul = is_string($in['modul'] ?? null) ? $in['modul'] : '';
        $kennung = is_string($in['kennung'] ?? null) ? $in['kennung'] : '';
        if (!isset(self::QUELLEN[$modul]) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $kennung)) $modul = $kennung = '';
        $woher = $modul !== '' ? mb_substr(self::zeile($in['woher'] ?? ''), 0, self::WOHER_MAX) : '';
        if ($modul !== '' && self::QUELLEN[$modul][2]) $texte = array_slice($texte, 0, 1);
        $this->neu = $this->umgezogen = 0;
        $neu = $this->sperre(function () use ($rid, $texte, $tag, $modul, $kennung, $woher, $wer): array {
            $o = $weg = [];
            foreach ($modul === '' ? [] : $this->alle("SELECT * FROM punkte WHERE modul = ? AND kennung = ? AND rid <> CAST(? AS INTEGER) AND stand = 'offen' ORDER BY id", [$modul, $kennung, $rid]) as $p) {
                $weg[] = $this->schreiben($p, ['stand' => 'weg', 'erledigt' => time()]);
                if ($this->offenGleich($rid, $modul, $kennung, $p['text'])) continue;
                $o[] = $this->anlegen(['rid' => $rid] + $p);
                if (!self::QUELLEN[$modul][2] && !in_array(mb_strtolower($p['text']), array_map(mb_strtolower(...), $texte), true)) $this->umgezogen++;
            }
            foreach ($texte as $t) {
                if ($this->offenGleich($rid, $modul, $kennung, $t)) continue;
                if ((int)$this->eins("SELECT COUNT(*) FROM punkte WHERE rid = CAST(? AS INTEGER) AND stand = 'offen'", [$rid]) >= self::OFFEN_MAX) throw new \InvalidArgumentException('Auf dieser Liste stehen schon ' . self::OFFEN_MAX . ' Punkte.');
                $o[] = $this->anlegen(['rid' => $rid, 'text' => $t, 'modul' => $modul, 'kennung' => $kennung, 'woher' => $woher, 'faellig' => $tag, 'warten' => '', 'wer' => mb_substr($wer, 0, 80), 'zeit' => time()]);
            }
            $this->neu = count($o);
            return [...$o, ...$weg];
        });
        $this->merken();
        return $neu;
    }

    /** Neue Zeile; „Rückgängig“ nimmt sie wieder weg. @return array{int, int} */
    private function anlegen(array $p): array {
        $felder = ['rid', 'text', 'modul', 'kennung', 'woher', 'faellig', 'warten', 'wer', 'zeit'];
        $this->tun('INSERT INTO punkte (' . implode(', ', $felder) . ", davor, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'neu', ?)", [...array_map(static fn(string $f): mixed => $p[$f], $felder), time()]);
        return [(int)$this->pdo->lastInsertId(), 1];
    }

    /** Ein Schritt an einem Punkt. $f bekommt den Punkt und nennt die neuen Werte; leer = nichts zu tun. @return list<array{int, int}> */
    private function schritt(int $id, int $rid, callable $f): array {
        $o = $this->sperre(function () use ($id, $rid, $f): array { $p = $this->punkt($id, $rid); $neu = $f($p); return $neu ? [$this->schreiben($p, $neu)] : []; });
        $this->merken();
        return $o;
    }

    /** Abhaken. War er es schon (Doppelklick, zweites Gerät), geschieht nichts. */
    public function erledigen(int $id, string $wer, int $rid = 0): array {
        return $this->schritt($id, $rid, static fn(array $p): array => $p['stand'] === 'offen' ? ['stand' => 'erledigt', 'erledigt' => time(), 'erledigt_wer' => mb_substr($wer, 0, 80)] : []);
    }

    /** Haken wieder weg. */
    public function oeffnen(int $id, int $rid = 0): array {
        return $this->schritt($id, $rid, function (array $p): array {
            if ($p['stand'] === 'offen') return [];
            $this->mussFrei($p, $p['text']);
            return ['stand' => 'offen', 'erledigt' => 0, 'erledigt_wer' => ''];
        });
    }

    private function mussFrei(array $p, string $text): void {
        if ($this->offenGleich((int)$p['rid'], (string)$p['modul'], (string)$p['kennung'], $text, (int)$p['id'])) throw new \InvalidArgumentException('Das steht schon auf der Liste.');
    }

    /**
     * Text oder Datum ändern; nur was mitkommt. $vorher = Stand, mit dem die Seite das Feld gezeigt hat: Was hier niemand geändert hat, bleibt, wie es inzwischen ist (zwei Geräte);
     * haben beide dasselbe geändert, gibt es eine Meldung statt eines stillen Verlusts.
     */
    public function aendern(int $id, array $in, int $rid = 0, array $vorher = []): array {
        return $this->schritt($id, $rid, function (array $p) use ($in, $vorher): array {
            if ($p['stand'] !== 'offen') throw new \InvalidArgumentException('Dieser Punkt ist schon erledigt.');
            $neu = [];
            foreach (['text', 'faellig'] as $k) if (array_key_exists($k, $in) && array_key_exists($k, $vorher)) {
                $w = self::zeile($in[$k]); $v = self::zeile($vorher[$k]);
                if ($w === $v) unset($in[$k]);
                elseif ($p[$k] !== $v && $p[$k] !== $w) throw new \InvalidArgumentException('Jemand hat diesen Punkt inzwischen geändert. „Speichern“ ersetzt das durch Ihre Angabe.');
            }
            if (array_key_exists('text', $in) && ($t = self::text($in['text'])) !== $p['text']) { $this->mussFrei($p, $t); $neu['text'] = $t; }
            // Ein schon erreichtes Datum darf stehen bleiben, wenn nur der Text geändert wird
            if (array_key_exists('faellig', $in) && self::zeile($in['faellig']) !== $p['faellig']) $neu += ['faellig' => self::tag($in['faellig']), 'warten' => ''];
            return $neu;
        });
    }

    /** „Weiter warten“: vier Wochen ab heute. */
    public function warten(int $id, int $rid = 0): array {
        $bis = Zeiten::plus(Zeiten::heute(), self::WARTEN_TAGE);
        return $this->schritt($id, $rid, static fn(array $p): array => $p['stand'] !== 'offen' ? [] : ($p['faellig'] !== '' ? ['faellig' => $bis] : ['warten' => $bis]));
    }

    /** Punkt entfernen (mit Rückgängig; endgültig gelöscht am nächsten Tag). */
    public function loeschen(int $id, int $rid = 0): array { return $this->schritt($id, $rid, static fn(array $p): array => ['stand' => 'weg', 'erledigt' => time()]); }

    /** Alle offenen Punkte dieses Vorgangs entfernen („Zurückholen“ im Modul), gleich bei welchem Patienten: Ein Vorgang gehört nur einem. @return list<array{int, int}> */
    public function vorgangWeg(string $modul, string $kennung): array {
        $o = $this->sperre(function () use ($modul, $kennung): array {
            $o = [];
            if ($modul !== '' && $kennung !== '') foreach ($this->alle("SELECT * FROM punkte WHERE modul = ? AND kennung = ? AND stand = 'offen'", [$modul, $kennung]) as $p) $o[] = $this->schreiben($p, ['stand' => 'weg', 'erledigt' => time()]);
            return $o;
        });
        $this->merken();
        return $o;
    }

    /**
     * „Rückgängig“ für genau diese Schritte [id, Fassung]; alles oder nichts. $modul und $kennung = Vorgang der Karte: Seine Punkte dürfen auch bei einem anderen Patienten stehen (dazu, vorgangWeg).
     * @param list<mixed> $schritte
     */
    public function zurueck(array $schritte, int $rid = 0, string $modul = '', string $kennung = ''): string {
        if (!$schritte || count($schritte) > 2 * self::OFFEN_MAX + 20) throw new \InvalidArgumentException('Hier gibt es nichts zurückzunehmen.');
        $this->sperre(function () use ($schritte, $rid, $modul, $kennung): void {
            foreach ($schritte as $s) {
                [$id, $fassung] = is_array($s) ? array_values($s) + [0, 0] : [0, 0];
                $p = $this->alle('SELECT * FROM punkte WHERE id = CAST(? AS INTEGER)', [is_int($id) ? $id : 0])[0] ?? null;
                if (!$p || ($rid > 0 && (int)$p['rid'] !== $rid && ($modul === '' || $p['modul'] !== $modul || $p['kennung'] !== $kennung)) || (int)$p['fassung'] !== $fassung || $p['davor'] === '') throw new \InvalidArgumentException('Zu spät: Die Liste wurde inzwischen geändert.');
                // Neu angelegt: weg, aber wie beim Löschen noch einen Tag in der Datei – sonst gälte ein früher abgehakter Punkt desselben Vorgangs wieder (melden)
                if ($p['davor'] === 'neu') { $this->schreiben($p, ['stand' => 'weg', 'erledigt' => time()], false); continue; }
                $alt = array_intersect_key((array)json_decode((string)$p['davor'], true), array_flip(self::STAND));
                if (($alt['stand'] ?? '') === 'offen' && $p['stand'] !== 'offen') $this->mussFrei($p, (string)$alt['text']);
                $this->schreiben($p, $alt, false);
            }
        });
        $this->merken();
        return 'Zurückgenommen.';
    }

    /** Leiste nach einem Schritt auf der Seite „Überfällig“; leer, sobald der Punkt danach geändert wurde oder die Zeit um ist. @return array{id:int, fassung:int, sekunden:int, erledigt:bool, text:string}|array{} */
    public function rueckLeiste(int $id, int $fassung, ?int $jetzt = null): array {
        $p = $this->alle('SELECT * FROM punkte WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? null;
        $s = Verzeichnis::rueckSekunden();
        $rest = $s + 5 - (($jetzt ?? time()) - (int)($p['geaendert'] ?? 0));
        if (!$p || (int)$p['fassung'] !== $fassung || $p['davor'] === '' || $s === 0 || $rest <= 0) return [];
        return ['id' => $id, 'fassung' => $fassung, 'sekunden' => min(30, $rest), 'erledigt' => $p['stand'] === 'erledigt', 'text' => $p['stand'] === 'erledigt' ? 'Erledigt.' : 'Wartet bis ' . Zeiten::lang((string)($p['faellig'] ?: $p['warten'] ?: Zeiten::heute())) . '.'];
    }

    // ---- Lesen ------------------------------------------------------------------------------------------------------------------

    /** Woher der Punkt kommt. @return array{modul:string, kennung:string, rid:int} */
    public function quelle(int $id): array {
        $p = $this->alle('SELECT modul, kennung, rid FROM punkte WHERE id = CAST(? AS INTEGER)', [$id])[0] ?? [];
        return ['modul' => (string)($p['modul'] ?? ''), 'kennung' => (string)($p['kennung'] ?? ''), 'rid' => (int)($p['rid'] ?? 0)];
    }

    public function offen(int $rid): int { return count(array_filter($this->alle("SELECT rid, modul, stand FROM punkte WHERE rid = CAST(? AS INTEGER) AND stand = 'offen'", [$rid]), static fn(array $p): bool => !self::ruht($p))); }

    /** „Anliegen, 18.12.“, „Brief der Kardiologie, 18.12.“, „von Carla, 18.12.“ */
    private static function herkunft(array $p): string {
        $was = $p['modul'] !== '' ? ($p['woher'] !== '' ? $p['woher'] : self::QUELLEN[$p['modul']][0]) : ($p['wer'] !== '' ? 'von ' . $p['wer'] : 'eingetragen');
        return $was . ', ' . self::tagKurz(date('Y-m-d', (int)$p['zeit']));
    }

    private static function tagKurz(string $tag): string { return substr($tag, 0, 4) === substr(Zeiten::heute(), 0, 4) ? Zeiten::kurz($tag) : Zeiten::lang($tag); }

    /** @param list<string>|null $module Module, die diese Person öffnen darf (Links); null = alle */
    private static function zeigen(array $p, int $wochen, ?array $module): array {
        $offen = $p['stand'] === 'offen';
        $ab = $offen ? self::ab($p, $wochen) : '';
        $ziel = $p['modul'] !== '' ? self::QUELLEN[$p['modul']][1] : '';
        return ['id' => (int)$p['id'], 'text' => (string)$p['text'], 'woher' => self::herkunft($p), 'link' => $ziel !== '' && ($module === null || in_array($p['modul'], $module, true)) ? sprintf($ziel, rawurlencode((string)$p['kennung'])) : '',
            'quelle' => $p['modul'] !== '' ? $p['modul'] . ':' . $p['kennung'] : '', 'faellig' => (string)$p['faellig'], 'bis' => $p['faellig'] !== '' ? 'bis ' . self::tagKurz((string)$p['faellig']) : '',
            'ueber' => $ab !== '' && $ab <= Zeiten::heute(), 'zu' => !$offen];
    }

    /**
     * Liste eines Patienten für Karte, Übersicht und Hausbesuch: Offenes (mit Datum zuerst), darunter was heute abgehakt wurde.
     * @return list<array{id:int, text:string, woher:string, link:string, quelle:string, faellig:string, bis:string, ueber:bool, zu:bool}>
     */
    public function punkte(int $rid, ?array $module = null, bool $nurOffen = false): array {
        $w = self::einstellungen($this->db)['wochen'];
        return array_map(static fn(array $p): array => self::zeigen($p, $w, $module), array_values(array_filter($this->alle("SELECT * FROM punkte WHERE rid = CAST(? AS INTEGER) AND (stand = 'offen'" . ($nurOffen ? '' : " OR (stand = 'erledigt' AND erledigt >= CAST(? AS INTEGER))")
            . ") ORDER BY stand = 'offen' DESC, CASE WHEN stand = 'offen' THEN 0 ELSE -erledigt END, faellig = '', faellig, id", $nurOffen ? [$rid] : [$rid, (int)strtotime(Zeiten::heute())]), static fn(array $p): bool => !self::ruht($p))));
    }

    /** Überfällige Punkte aller Patienten, am längsten wartende zuerst. @return list<array> wie punkte(), dazu rid, name, geburt */
    public function ueberfaellig(?array $module = null): array {
        $w = self::einstellungen($this->db)['wochen'];
        $heute = Zeiten::heute();
        $o = $namen = [];
        foreach ($this->alle("SELECT * FROM punkte WHERE stand = 'offen'") as $p) {
            $ab = self::ab($p, $w);
            if ($ab === '' || $ab > $heute || self::ruht($p)) continue;
            $rid = (int)$p['rid'];
            $e = $namen[$rid] ??= Verzeichnis::eintrag($rid) ?? [];
            if (($e['art'] ?? '') !== 'patient') continue;
            $o[] = ['rid' => $rid, 'name' => Verzeichnis::name($e), 'geburt' => (string)$e['geburt'], 'ab' => $ab] + self::zeigen($p, $w, $module);
        }
        usort($o, static fn(array $x, array $y): int => strcmp($x['ab'], $y['ab']) ?: strcasecmp($x['name'], $y['name']) ?: $x['id'] <=> $y['id']);
        return $o;
    }

    // ---- Aufräumen --------------------------------------------------------------------------------------------------------------

    /** Alle Patienten sind aus dem Verzeichnis gelöscht: Dann gibt es auch keine Punkte mehr (Anliegen im Telefon kommen dort zurück nach „Offen“). */
    public function leeren(): void {
        $this->tun('DELETE FROM punkte');
        $this->merken();
    }

    /** Abgehaktes nach der eingestellten Frist, Entferntes am nächsten Tag, Punkte gelöschter Patienten sofort. Offenes bleibt immer. @return int Anzahl */
    public function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        // Gelöschtes geht nach einem Tag; ein früher abgehakter Punkt desselben Vorgangs darf ihn danach nicht als erledigt melden
        $this->tun("UPDATE punkte SET modul = '', kennung = '' WHERE stand = 'erledigt' AND modul <> '' AND EXISTS (SELECT 1 FROM punkte w WHERE w.stand = 'weg' AND w.modul = punkte.modul"
            . ' AND w.kennung = punkte.kennung AND w.geaendert >= punkte.geaendert AND w.id > punkte.id AND w.erledigt < CAST(? AS INTEGER))', [$jetzt - 86400]);
        $weg = array_column($this->alle("SELECT id FROM punkte WHERE stand = 'weg' AND erledigt < CAST(? AS INTEGER)", [$jetzt - 86400]), 'id');
        if (($grenze = (new Fristen($this->db))->grenze('kontaktliste', $jetzt)) !== null)
            array_push($weg, ...array_column($this->alle("SELECT id FROM punkte WHERE stand = 'erledigt' AND erledigt < CAST(? AS INTEGER)", [$grenze]), 'id'));
        // Leeres oder nicht lesbares Verzeichnis (Wiederherstellung, Einlesen): dann nichts löschen
        if ((Verzeichnis::stand()['patienten'] ?? 0) > 0) {
            $rids = array_map('intval', array_column($this->alle('SELECT DISTINCT rid FROM punkte'), 'rid'));
            foreach (array_diff($rids, Verzeichnis::nochDa($rids, 'patient')) as $rid) array_push($weg, ...array_column($this->alle('SELECT id FROM punkte WHERE rid = CAST(? AS INTEGER)', [$rid]), 'id'));
        }
        foreach ($weg = array_unique(array_map('intval', $weg)) as $id) $this->tun('DELETE FROM punkte WHERE id = CAST(? AS INTEGER)', [$id]);
        $this->merken();
        return count($weg);
    }
}
