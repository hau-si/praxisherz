<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Hinweise je Patient: eigene Datenbank patient/patient.db, nur der letzte Stand. Sie entsteht mit der ersten Lieferung „hinweise“ und ist nicht in der Datensicherung (module.toml, [backup] exclude).
 * Eine Zeile je Patient unter einer Kennung (Prüfwert der Patientennummer mit eigenem Schlüssel), der Inhalt gepackt und verschlüsselt. Namen stehen hier nie, sie kommen bei der Anzeige aus dem Patientenverzeichnis.
 * Weg ist alles nach TAGE Tagen ohne neue Lieferung und sofort, wenn der Schalter aus ist oder ein anderer Rechner gewählt wurde. Geschrieben wird nur, was sich geändert hat.
 */
final class Patienten {
    public const TAGE = 30;
    /** Ab so vielen Tagen ohne neue Lieferung steht ein Satz auf der Seite. */
    public const ALT = 14;
    /** Kommen plötzlich weniger als dieser Anteil der Patienten, wird nachgefragt statt gelöscht. */
    private const WENIG = 0.8;
    private const ZWECK = 'auswertung-patient';
    /** So lange nach dem Quartalsende stehen auch die Fragen zum vorigen Quartal da: Bis zur Abgabe lässt sich noch etwas ändern. */
    private const NACHLAUF = 20;
    /** Diese Fragen darf man für immer ausblenden, sonst gilt es bis zum Ende des Quartals. */
    public const IMMER = ['moeglich', 'hzv', 'chroniker'];
    /** Gruppen mit weniger Patienten zeigt die Altersübersicht nicht als Zahl; so stehen sie auch gar nicht erst da. */
    public const KLEIN = 5;
    /** Altersgruppe → ab diesem Alter */
    public const ALTER = ['ab 75' => 75, '60–74' => 60, '45–59' => 45, '18–44' => 18, 'unter 18' => 0];
    /** „Nein, nicht palliativ“ (Regeln mit „nein“): So lange bleibt die Frage weg, außer die Akte ändert sich. */
    private const JAHR = '-12 months';
    private const AUFBAU = 'CREATE TABLE stand(name TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID;
        CREATE TABLE patient(kennung TEXT PRIMARY KEY, pruef TEXT NOT NULL, daten BLOB NOT NULL, tpruef TEXT NOT NULL DEFAULT \'\', treffer BLOB) WITHOUT ROWID;
        CREATE TABLE erledigt(kennung TEXT NOT NULL, regel TEXT NOT NULL, quartal TEXT NOT NULL, art TEXT NOT NULL, inhalt TEXT NOT NULL, wer TEXT NOT NULL, zeit INTEGER NOT NULL, PRIMARY KEY(kennung, regel, quartal)) WITHOUT ROWID;
        PRAGMA user_version=1';

    private static ?\PDO $pdo = null;
    private static string $pfad = '';
    private static string $schluessel = '';

    // ---- Datei
    private static function ordner(): string { return Speicher::$data . '/patient'; }
    private static function datei(): string { return self::ordner() . '/patient.db'; }
    public static function da(): bool { return is_file(self::datei()); }
    /** Steht dort eine Datei, solange der Pflegedienst etwas zu tun hat. */
    public static function marke(): string { return Speicher::$data . '/pflege.an'; }

    private static function pdo(bool $neu = false): \PDO {
        $d = self::datei();
        if (self::$pdo && self::$pfad === $d && is_file($d)) return self::$pdo;
        self::zuruecksetzen();
        if (!$neu && !is_file($d)) throw new \RuntimeException('Keine Hinweise da.');
        if (!is_dir(self::ordner()) && !mkdir(self::ordner(), 0700, true) && !is_dir(self::ordner())) throw new \RuntimeException('Datenordner nicht anlegbar.');
        $pdo = new \PDO('sqlite:' . $d, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        @chmod($d, 0600);
        $pdo->exec('PRAGMA busy_timeout=30000; PRAGMA secure_delete=ON; PRAGMA synchronous=FULL');
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 1) {
            $pdo->exec('BEGIN IMMEDIATE');
            try { if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 1) $pdo->exec(self::AUFBAU); $pdo->exec('COMMIT'); }
            catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        }
        self::$pfad = $d;
        return self::$pdo = $pdo;
    }
    public static function zuruecksetzen(): void { self::$pdo = null; self::$pfad = self::$schluessel = ''; self::$treffer = null; self::$neu = []; Auslassen::zuruecksetzen(); Termine::zuruecksetzen(); Bogenangaben::zuruecksetzen(); }

    /** Alles weg: Datei, Journal, Zwischenpakete und Marke. true = es gab etwas zu löschen */
    public static function loeschen(): bool {
        $da = self::da(); self::zuruecksetzen();
        foreach (['', '-journal', '-wal', '-shm'] as $x) if (is_file(self::datei() . $x)) {
            // Überschreiben, bevor der Name verschwindet; auf SSD ist das keine Garantie, deshalb ist der Inhalt ohnehin verschlüsselt
            if ($x === '' && ($f = @fopen(self::datei(), 'r+b'))) { fwrite($f, str_repeat("\0", min(65536, (int)filesize(self::datei())))); fflush($f); fclose($f); }
            unlink(self::datei() . $x);
        }
        @rmdir(self::ordner());
        HinweisEmpfang::verwerfen();
        if (is_file(self::marke()) && !DmpMerker::da() && !Bogenangaben::da()) unlink(self::marke());
        return $da;
    }

    // ---- Schlüssel und Inhalt
    /** Eigener Schlüssel dieser Datei, eingepackt mit dem Schlüssel des Moduls. */
    private static function schluessel(\PraxisherzModul $k): string {
        if (self::$schluessel !== '') return self::$schluessel;
        $w = self::wert('schluessel');
        if ($w === null) { $s = random_bytes(32); self::setzen('schluessel', $k->verschluesseln(base64_encode($s), self::ZWECK)); return self::$schluessel = $s; }
        $s = (string)base64_decode($k->entschluesseln($w, self::ZWECK), true);
        if (strlen($s) !== 32) throw new \RuntimeException('Schlüssel unlesbar.');
        return self::$schluessel = $s;
    }
    private static function kennung(string $nummer, string $s): string { return substr(hash_hmac('sha256', 'nr:' . $nummer, $s), 0, 20); }
    /** Kurzes Zeichen für Aufgaben und Rückfragen: sagt ohne Praxisherz nichts über den Patienten. */
    public static function zeichen(string $kennung): string { return strtoupper(substr($kennung, 0, 6)); }
    private static function zu(array $d, string $s, string $zusatz): string {
        $iv = random_bytes(12); $marke = '';
        $c = openssl_encrypt((string)gzencode((string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 6), 'aes-256-gcm', $s, OPENSSL_RAW_DATA, $iv, $marke, $zusatz);
        if ($c === false) throw new \RuntimeException('Verschlüsseln fehlgeschlagen.');
        return $iv . $marke . $c;
    }
    private static function auf(string $b, string $s, string $zusatz): array {
        $k = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $s, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16), $zusatz);
        if ($k === false) throw new \RuntimeException('Hinweise unlesbar.');
        return (array)json_decode((string)gzdecode($k), true);
    }
    private static function wert(string $n): ?string { $st = self::pdo()->prepare('SELECT wert FROM stand WHERE name = ?'); $st->execute([$n]); $w = $st->fetchColumn(); return is_string($w) ? $w : null; }
    private static function setzen(string $n, string $w): void { self::pdo()->prepare('INSERT INTO stand(name, wert) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert WHERE wert <> excluded.wert')->execute([$n, $w]); }

    /** Letzte Lieferung {stand, zeit, platz, lauf, kennung, marke, zuordnung, vorgaben, ab, seit, letzte, patienten, gefunden, regeln}; keine Angaben zu Patienten. null = keine da */
    public static function stand(): ?array { if (!self::da()) return null; $w = self::wert('lieferung'); return $w === null ? null : (array)json_decode($w, true); }
    public static function tage(array $stand): int { return max(0, intdiv(Quartal::jetzt() - (int)$stand['zeit'], 86400)); }

    /** Vor jeder Anzeige: Passt der Stand noch zum Schalter der Basis? $platz = gewählter Rechner, '' = ausgeschaltet. true = es gibt Hinweise zu zeigen */
    public static function gilt(string $platz): bool {
        if (!self::da()) return false;
        $s = self::stand();
        if ($s !== null && $platz !== '' && hash_equals((string)$s['platz'], $platz) && self::tage($s) < self::TAGE) return true;
        self::loeschen();
        return false;
    }

    // ---- Übernehmen
    /**
     * Ganze, schon geprüfte Lieferung, alles oder nichts. @param array<string,mixed> $d Kopf @param int $zahl Patienten darin @param iterable<array<string,mixed>> $patienten einer nach dem anderen, damit nie alle im Speicher stehen @param array{platz:string, lauf:string, kennung:string, marke:string, ausgelassen?:int} $dazu
     * @return int geänderte Patienten; -1 = deutlich weniger Patienten als bisher, nichts übernommen
     */
    public static function uebernehmen(\PraxisherzModul $k, array $d, int $zahl, iterable $patienten, array $dazu, bool $wenigOk = false): int {
        if (Sicherung::zeitpunkt($d['stand']) > Quartal::jetzt() + 86400) throw new \InvalidArgumentException('Stand');
        $alt = self::stand();
        if ($alt !== null && $alt['platz'] !== $dazu['platz']) { self::loeschen(); $alt = null; }
        if ($alt !== null && !$wenigOk && $zahl < (int)$alt['patienten'] * self::WENIG) return -1;
        $pdo = self::pdo(true); $neu = 0;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $s = self::schluessel($k); $da = $pdo->query('SELECT kennung, pruef FROM patient')->fetchAll(\PDO::FETCH_KEY_PAIR);
            $st = $pdo->prepare('INSERT INTO patient(kennung, pruef, daten) VALUES(?, ?, ?) ON CONFLICT(kennung) DO UPDATE SET pruef = excluded.pruef, daten = excluded.daten');
            foreach ($patienten as $p) {
                $n = self::kennung((string)$p['nr'], $s); $pruef = substr(hash_hmac('sha256', (string)json_encode($p), $s), 0, 32);
                if (($da[$n] ?? '') !== $pruef) { $st->bindValue(1, $n); $st->bindValue(2, $pruef); $st->bindValue(3, self::zu($p, $s, $n), \PDO::PARAM_LOB); $st->execute(); $neu++; }
                unset($da[$n]);
            }
            foreach (['patient', 'erledigt'] as $t) { $weg = $pdo->prepare("DELETE FROM $t WHERE kennung = ?"); foreach ($da as $n => $_) $weg->execute([$n]); }
            self::setzen('lieferung', (string)json_encode(['stand' => $d['stand'], 'zeit' => Quartal::jetzt(), 'patienten' => $zahl, 'ab' => $d['ab'], 'seit' => $d['seit'], 'termine' => isset($d['termine']), 'zuordnung' => $d['zuordnung'], 'vorgaben' => $d['vorgaben'], 'letzte' => self::gefragt($d['vorgaben'])] + $dazu, JSON_THROW_ON_ERROR));
            self::nachrechnen($k);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } self::$schluessel = ''; throw $e; }
        if (!is_file(self::marke())) @touch(self::marke());
        self::$treffer = null;
        return $neu + count($da);
    }

    // ---- Rechnen
    /** Quartale, zu denen Fragen gestellt werden: das laufende, kurz nach dem Quartalsende auch das vorige. @return list<string> */
    public static function quartale(): array {
        $q = Quartal::laufend(); $tag = (new \DateTimeImmutable(Quartal::beginn($q)))->diff(new \DateTimeImmutable(Quartal::heute()))->days;
        return $tag < self::NACHLAUF ? [$q, Quartal::minus($q, 1)] : [$q];
    }
    /** Regeln für Fach, Land und Verträge der Praxis, wie sie im Quartal gelten (ohne Angabe: im laufenden); null = keine */
    public static function paket(?string $q = null): ?array { return Regelwerk::regeln($q ?? Quartal::laufend()); }
    /** Nach welchen Ziffern wurde für diese Lieferung weiter zurück gefragt? Nur, wenn sie zu den heutigen Vorgaben gehört; sonst hieße „fehlt in letzte“ fälschlich „nie abgerechnet“. @return list<string> */
    private static function gefragt(string $vorgaben): array {
        foreach ([[], ['termine']] as $kann) if (($v = HinweisEmpfang::vorgaben($kann)) !== '' && Sicherung::pruefwert($v) === $vorgaben) return self::paket()['letzte'];
        return [];
    }
    /** $neu: auch die Einträge der noch nie abgerechneten Ziffern, die sich an Patienten festmachen lassen */
    private static function pruefer(array $paket, string $q, array $stand, bool $neu = false): Patientenhinweise {
        return new Patientenhinweise(['letzte' => $stand['letzte'] ?? []] + ($neu ? ['regeln' => [...$paket['regeln'], ...Patientenhinweise::neue($paket)]] : []) + $paket, ['ab_quartal' => $stand['ab'], 'seit' => $stand['seit'], 'icd' => Patientenhinweise::diagnoseAnfaenge($paket)] + RegelEinst::alle($q), $q, Quartal::heute());
    }
    /** Regel → Grund, warum sie still ist ('' = arbeitet), für dieses Quartal. @return array<string,string> */
    public static function lage(string $q): array {
        $p = self::paket($q); $s = self::stand();
        return $p === null ? [] : self::pruefer($p, $q, $s ?? ['ab' => Quartal::minus(Quartal::laufend(), 4), 'seit' => '2000-01'])->lage();
    }
    /** Alle Patienten neu prüfen (neuer Tag, neue Regeln, neue Einstellung); gespeichert wird nur, was sich ändert. @return int geänderte Patienten */
    public static function rechnen(\PraxisherzModul $k): int {
        if (!self::da()) return 0;
        $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try { $n = self::nachrechnen($k); $pdo->exec('COMMIT'); } catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        self::$treffer = null;
        return $n;
    }
    private static function nachrechnen(\PraxisherzModul $k): int {
        $pdo = self::pdo(); $s = self::schluessel($k); $stand = self::stand(); $qs = self::quartale(); $neu = 0;
        $pruefer = []; foreach ($qs as $q) if (($paket = self::paket($q)) !== null) $pruefer[$q] = self::pruefer($paket, $q, $stand, true);
        $vorhalte = $zahl = []; foreach ($qs as $q) if ($v = Voraussetzungen::fuer($q)) $vorhalte[$q] = $v;
        Bogenangaben::holen($k); $bogen = Bogenangaben::alle($k); $leute = Personen::alle(); $gefunden = 0; $n = 0; $tage = $alter = $min = $dmp = []; $dz = Dmp::ziffern();
        $st = $pdo->prepare('UPDATE patient SET tpruef = ?, treffer = ? WHERE kennung = ?');
        $alle = $pdo->query('SELECT kennung, daten, tpruef FROM patient')->fetchAll();
        foreach ($alle as $i => $z) {
            unset($alle[$i]); $n++;
            $p = self::auf($z['daten'], $s, $z['kennung']); if (isset($bogen[$p['nr']])) $p['bogen'] = $bogen[$p['nr']]; $person = $leute[$p['nr']] ?? null; if ($person !== null) $gefunden++;
            $h = []; $letzter = ''; $wer = ($person['geburt'] ?? '') === '' ? '' : substr(hash_hmac('sha256', 'wer:' . $p['nr'] . '|' . $person['geburt'], $s), 0, 8);
            if ($x = Dmp::kurz($p, $dz)) $dmp[$z['kennung']] = $x + ['w' => $wer];
            // Auch bei Verstorbenen: Erbrachtes bleibt. Was noch zu tun wäre, lässt treffer() weg
            foreach ($pruefer as $q => $x) if ($l = $x->fuer(array_diff_key($person ?? [], ['tot' => 1]) + $p)) $h[$q] = $l;
            $da = [];
            foreach ($p['faelle'] as $f) {
                $kv = $f['b'] === 'ebm' && !isset($f['raus']) && ($f['schein'] ?? '') !== 'notfall';
                foreach ($f['l'] as $l) {
                    if ($l[0] > $letzter) $letzter = $l[0];
                    $da[$f['q']] = true;      // jeder Eintrag hat Ziffern; Kontaktart „termin“ heißt nur, dass sie nicht sicher bekannt ist
                    if ($kv) foreach ($l[2] as $x) if ($m = $min[$f['q']][$x] ??= Pruefzeit::amTag((string)$x, $f['q'])) $tage[$l[0]] = ($tage[$l[0]] ?? 0) + $m;
                }
            }
            // Altersübersicht: jeder Patient mit Kontakt einmal je Quartal, nur mit Geburtsdatum und Geschlecht
            if (($g = ['female' => 'w', 'male' => 'm'][$person['geschlecht'] ?? ''] ?? '') !== '' && $person['geburt'] !== '') foreach ($da as $y => $_) { $e = Quartal::ende((string)$y); $j = (int)substr($e, 0, 4) - (int)substr($person['geburt'], 0, 4) - (substr($e, 5) < substr($person['geburt'], 5) ? 1 : 0); foreach (array_values(self::ALTER) as $i => $ab) if ($j >= $ab) { $alter[$y][$g][$i] = ($alter[$y][$g][$i] ?? 0) + 1; break; } }
            if (!($person['tot'] ?? false) && !Auslassen::ist((string)$p['nr'])) foreach ($vorhalte as $q => $v) foreach ($v->patient($p, $h[$q] ?? []) as $nr => $_) $zahl[$q][$nr] = ($zahl[$q][$nr] ?? 0) + 1;
            // Fragen und Quellen stehen im Regelpaket, hier nur, was zum Patienten gehört
            foreach ($h as $q => $l) $h[$q] = array_map(static fn(array $x): array => array_intersect_key($x, ['kennung' => 1, 'ziffern' => 1, 'daten' => 1, 'grund' => 1, 'warum' => 1, 'statt' => 1, 'neben' => 1]), $l);
            $t = $h ? ['nr' => $p['nr'], 'wer' => $wer, 'tag' => $letzter, 'hzv' => self::vertrag($p), 'h' => $h] : null;
            $pruef = $t === null ? '' : substr(hash_hmac('sha256', (string)json_encode($t), $s), 0, 32);
            if ($pruef === $z['tpruef']) continue;
            $st->bindValue(1, $pruef); $st->bindValue(2, $t === null ? null : self::zu($t, $s, $z['kennung'] . '|t'), $t === null ? \PDO::PARAM_NULL : \PDO::PARAM_LOB); $st->bindValue(3, $z['kennung']); $st->execute(); $neu++;
        }
        self::dmpSetzen($dmp, $s);
        self::setzen('gefunden', $gefunden . '/' . $n); self::setzen('vorhalte', (string)json_encode($zahl, JSON_FORCE_OBJECT));
        ksort($tage); ksort($alter); $klein = static fn(array $l): array => array_map(static fn(int $i): ?int => ($l[$i] ?? 0) >= self::KLEIN || !isset($l[$i]) ? $l[$i] ?? 0 : null, array_keys(array_values(self::ALTER)));
        self::setzen('tage', (string)json_encode($tage, JSON_FORCE_OBJECT)); self::setzen('alter', (string)json_encode((object)array_map(static fn(array $x): array => ['w' => $klein($x['w'] ?? []), 'm' => $klein($x['m'] ?? [])], $alter)));
        return $neu;
    }
    /** Vertrag, in den der Patient zurzeit eingeschrieben ist (ohne Fassung), sonst '' */
    public static function vertrag(array $p): string { foreach ($p['hzv'] ?? [] as $x) if ($x[1] === 'aktiv') return Gruppen::stamm((string)$x[0]); return ''; }
    /** Wie viele Patienten stehen in der Suche zu den Voraussetzungen der Vorhaltepauschale? Beim Rechnen gezählt, damit die Seite schnell bleibt. @return array<int,int> Nummer der Voraussetzung → Zahl */
    public static function vorhalte(string $q): array { return (array)(json_decode(self::wert('vorhalte') ?? '{}', true)[$q] ?? []); }
    /** Prüfzeit der ganzen Praxis je Tag aus den KV-Leistungen, ohne Notdienst. @return array<string,int> Tag → Minuten */
    public static function pruefminuten(): array { return array_map('intval', (array)json_decode((self::da() ? self::wert('tage') : null) ?? '{}', true)); }
    /** Alter der Patienten mit Kontakt; null = weniger als KLEIN. @return array<string, array{w:list<?int>, m:list<?int>}> Quartal → Zahlen in der Reihenfolge von ALTER */
    public static function alter(): array { return (array)json_decode((self::da() ? self::wert('alter') : null) ?? '{}', true); }
    /** Wie viele der gelieferten Nummern stehen im Patientenverzeichnis? @return array{0:int, 1:int} gefunden, geliefert */
    public static function gefunden(): array { return array_map('intval', explode('/', self::wert('gefunden') ?? '0/0')) + [0, 0]; }

    // ---- Ansehen
    /** @var ?array<string, array<string,mixed>> */
    private static ?array $treffer = null;
    /** @var array<string, array<string, array<string, array{0:string, 1:string, 2:list<string>}>>> Quartal → Kennung aus „neu“ → Kennung des Patienten → [Patientennummer, Vertrag, offene Ziffern] */
    private static array $neu = [];
    /**
     * Verstorbene fehlen bei allem, was noch zu tun wäre, und in Suchen und Listen, ohne Zahl und ohne „Ansehen“; bei schon Erbrachtem bleiben sie. Wer „nicht mehr bei uns“ ist, steht in Auslassen – dort mit Zahl und „Ansehen“.
     * @return array<string,true> Patientennummer ohne führende Nullen
     */
    private static function verstorben(): array { return Personen::verstorben(); }
    /** Für wen eine noch nie abgerechnete Ziffer infrage käme. $alle: auch, wer nicht mehr bei der Praxis ist. @return array<string,string> Kennung → Patientennummer */
    public static function neu(\PraxisherzModul $k, string $q, string $kennung, bool $alle = false): array {
        self::treffer($k, $q); $offen = NochNie::offen($q, $kennung); $l = [];
        // Nur wer zu dem passt, was in seinem Vertrag wirklich noch nie dabei war
        foreach (self::$neu[$q][$kennung] ?? [] as $n => [$nr, $hzv, $ziffern]) if ($offen === null || array_intersect($ziffern, $offen[$hzv] ?? [])) $l[$n] = $nr;
        return $alle ? $l : array_filter($l, static fn(string $nr): bool => !Auslassen::ist($nr));
    }
    /**
     * Patienten mit Fragen in diesem Quartal. @return array<string, array{nr:string, wer:string, tag:string, offen:list<array<string,mixed>>, fertig:list<array<string,mixed>>, aus:list<array<string,mixed>>, alle:list<array<string,mixed>>}> Kennung → …; jede Frage mit den Feldern aus dem
     * Regelpaket, dazu gruppe (Pruefliste::GRUPPEN, '' = gehört nur in eine Liste) und wo (kv | hzv | privat), fertig zusätzlich mit erledigt {art, wer, zeit}; aus = ausgelassen (Auslassen), alle = offen mit den ausgelassenen
     */
    public static function treffer(\PraxisherzModul $k, string $q): array {
        if (isset(self::$treffer[$q])) return self::$treffer[$q];
        $s = self::schluessel($k); $aus = $erledigt = $neu = []; $regeln = array_column(self::paket($q)['regeln'] ?? [], null, 'kennung'); $weg = self::verstorben();
        foreach ($regeln as &$r) $r['gruppe'] = Pruefliste::gruppe($r); unset($r);
        $st = self::pdo()->prepare("SELECT * FROM erledigt WHERE (quartal = ? AND art <> 'jahr') OR art = 'immer' OR (art = 'jahr' AND zeit > ?)"); $st->bindValue(1, $q); $st->bindValue(2, self::vorJahr(), \PDO::PARAM_INT); $st->execute();
        foreach ($st->fetchAll() as $z) $erledigt[$z['kennung'] . '|' . $z['regel']] = $z;
        foreach (self::pdo()->query('SELECT kennung, treffer FROM patient WHERE treffer IS NOT NULL') as $z) {
            $t = self::auf($z['treffer'], $s, $z['kennung'] . '|t'); if (!isset($t['h'][$q])) continue;
            $x = ['nr' => (string)$t['nr'], 'wer' => (string)($t['wer'] ?? ''), 'tag' => $t['tag'], 'offen' => [], 'fertig' => []];
            foreach ($t['h'][$q] as $h) {
                if (str_starts_with($h['kennung'], 'neu-')) { if (!isset($weg[$x['nr']])) $neu[$h['kennung']][$z['kennung']] = [$x['nr'], (string)($t['hzv'] ?? ''), $h['ziffern']]; continue; }
                if (!isset($regeln[$h['kennung']]) || (isset($weg[$x['nr']]) && in_array($regeln[$h['kennung']]['art'], self::IMMER, true))) continue;
                $regel = isset($regeln[$h['kennung']]['je_vertrag'][$t['hzv'] ?? '']) ? Regelwerk::fuerVertrag($regeln[$h['kennung']], (string)$t['hzv']) : $regeln[$h['kennung']];
                $h['wo'] = Pruefliste::wo($regel['versorgung'], (string)($t['hzv'] ?? ''));
                $h += array_intersect_key($regel, ['gruppe' => 1, 'art' => 1, 'bereich' => 1, 'wichtigkeit' => 1, 'frage' => 1, 'quelle' => 1, 'versorgung' => 1, 'nein' => 1, 'nach' => 1]) + (isset($regel['teile']) ? ['teile' => true] : []); $e = $erledigt[$z['kennung'] . '|' . $h['kennung']] ?? null;
                if (isset($h['nein']) && ($j = $erledigt[$z['kennung'] . '|' . $h['nein']['kreis']] ?? null) !== null) $e = $j;
                // „Geprüft“ gilt für genau diesen Stand: Kommt etwas dazu, steht die Frage wieder da. Steht hinter der Nummer jetzt jemand anderes (Geburtsdatum), gilt kein Vermerk mehr.
                [$inhalt, $wer] = explode(':', $e['inhalt'] ?? '') + ['', ''];
                if ($e !== null && ($wer === '' || $x['wer'] === '' || $wer === $x['wer']) && (!in_array($e['art'], ['geprueft', 'jahr'], true) || self::gleich($inhalt, $h, $e['art']))) $x['fertig'][] = $h + ['erledigt' => ['art' => $e['art'], 'wer' => $e['wer'], 'zeit' => (int)$e['zeit']]]; else $x['offen'][] = $h;
            }
            // „nach“ (Paket) und „neben“ (gerechnet): Schließen sich zwei Fragen aus, kommt die zweite erst, wenn die erste beantwortet ist; auf eine ausgelassene wartet sie nicht
            $da = array_column(array_filter($x['offen'], static fn(array $h): bool => Auslassen::$auch || !Auslassen::frage($x['nr'], $h)), 'kennung'); $x['offen'] = array_values(array_filter($x['offen'], static fn(array $h): bool => !array_intersect([...$h['nach'] ?? [], ...$h['neben'] ?? []], $da)));
            $x['alle'] = $x['offen']; [$rest, $x['aus']] = Auslassen::fragen($x['nr'], $x['offen']); if (!Auslassen::$auch) $x['offen'] = $rest;
            if ($x['alle'] || $x['fertig']) $aus[$z['kennung']] = $x + ['hzv' => (string)($t['hzv'] ?? '')];
        }
        self::$neu[$q] = $neu;
        return self::$treffer[$q] = $aus;
    }
    private static function vorJahr(): int { return (new \DateTimeImmutable('@' . Quartal::jetzt()))->modify(self::JAHR)->getTimestamp(); }
    /** Bei einer Frage mit mehreren Leistungen steht jede Ziffer für sich im Vermerk, damit er weiter gilt, wenn eine davon inzwischen eingetragen ist. */
    private static function inhalt(array $h, string $art = ''): string {
        if ($art === 'geprueft' && isset($h['teile'])) return 't' . implode('', array_map(self::kurz(...), [(string)json_encode($h['daten']), ...$h['ziffern']]));
        return substr(hash('sha256', (string)json_encode($art === 'jahr' ? [$h['nein']['nach'] === 'grund' ? $h['grund'] : $h['ziffern']] : [$h['ziffern'], $h['daten']])), 0, 16);
    }
    private static function kurz(string $x): string { return substr(hash('sha256', $x), 0, 8); }
    /** Gilt der Vermerk noch? Weniger offene Ziffern sind in Ordnung, eine neue nicht. */
    private static function gleich(string $alt, array $h, string $art): bool {
        $neu = self::inhalt($h, $art); if ($neu === $alt || $neu[0] !== 't' || ($alt[0] ?? '') !== 't') return $neu === $alt;
        [$a, $b] = [str_split(substr($alt, 1), 8), str_split(substr($neu, 1), 8)];
        return $a[0] === $b[0] && !array_diff(array_slice($b, 1), array_slice($a, 1));
    }
    /** Gelieferte Angaben zu einem Patienten; null = nicht (mehr) da */
    public static function eins(\PraxisherzModul $k, string $kennung): ?array {
        $st = self::pdo()->prepare('SELECT daten FROM patient WHERE kennung = ?'); $st->execute([$kennung]); $b = $st->fetchColumn();
        return is_string($b) ? self::mitBogen($k, self::auf($b, self::schluessel($k), $kennung)) : null;
    }
    /** Dazu, was der Patient im Aufnahmebogen angegeben hat */
    private static function mitBogen(\PraxisherzModul $k, array $p): array { $x = Bogenangaben::alle($k)[$p['nr']] ?? null; return $x === null ? $p : ['bogen' => $x] + $p; }
    /** Kurzfassung aller im DMP (Dmp::kurz), verschlüsselt neben dem Stand, damit Liste und Zähler schnell sind */
    private static function dmpSetzen(array $l, string $s): void {
        $pruef = substr(hash_hmac('sha256', (string)json_encode($l), $s), 0, 32); if (str_starts_with(self::wert('dmp') ?? '', $pruef . ':')) return;
        self::setzen('dmp', $pruef . ':' . base64_encode(self::zu($l, $s, 'dmp')));
    }
    /** @return array<string, array<string,mixed>> Kennung → Dmp::kurz mit w (Prüfwert der Person) */
    public static function dmp(\PraxisherzModul $k): array {
        $s = self::schluessel($k); $w = explode(':', self::wert('dmp') ?? '', 2);
        if (isset($w[1])) return self::auf((string)base64_decode($w[1], true), $s, 'dmp');
        $aus = []; $ist = Dmp::ziffern(); foreach (self::jeder($k) as $n => $p) if ($x = Dmp::kurz($p, $ist)) $aus[$n] = $x;      // gleich nach einem Update, bis zum nächsten Rechnen
        return $aus;
    }
    /** Eigene Vermerke der Listen in derselben Tabelle wie „Geprüft“ und „Ausblenden“, Inhalt verschlüsselt. @param list<string> $regeln @return array<string, array<string, array<string,mixed>>> Kennung → Vermerk → Inhalt mit wer und zeit */
    public static function gemerkt(\PraxisherzModul $k, array $regeln, string $q): array {
        $s = self::schluessel($k); $aus = []; $st = self::pdo()->prepare('SELECT * FROM erledigt WHERE regel IN (' . implode(',', array_fill(0, count($regeln), '?')) . ") AND (quartal = ? OR art = 'immer')"); $st->execute([...$regeln, $q]);
        foreach ($st as $z) $aus[$z['kennung']][$z['regel']] = ['wer' => $z['wer'], 'zeit' => (int)$z['zeit']] + self::auf((string)base64_decode($z['inhalt'], true), $s, $z['kennung'] . '|' . $z['regel']);
        return $aus;
    }
    public static function merken(\PraxisherzModul $k, string $kennung, string $regel, string $q, string $art, array $inhalt, string $wer): void {
        self::pdo()->prepare('INSERT INTO erledigt(kennung, regel, quartal, art, inhalt, wer, zeit) VALUES(?, ?, ?, ?, ?, ?, ?) ON CONFLICT(kennung, regel, quartal) DO UPDATE SET art = excluded.art, inhalt = excluded.inhalt, wer = excluded.wer, zeit = excluded.zeit')
            ->execute([$kennung, $regel, $q, $art, base64_encode(self::zu($inhalt, self::schluessel($k), $kennung . '|' . $regel)), $wer, Quartal::jetzt()]);
    }
    /** Derselbe Vermerk für viele auf einmal. @param array<string, array<string,mixed>> $inhalte Kennung → Inhalt */
    public static function alleMerken(\PraxisherzModul $k, array $inhalte, string $regel, string $q, string $art, string $wer): void {
        $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try { foreach ($inhalte as $n => $x) self::merken($k, (string)$n, $regel, $q, $art, $x, $wer); $pdo->exec('COMMIT'); } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    public static function vergessen(string $kennung, string $regel): void { self::pdo()->prepare('DELETE FROM erledigt WHERE kennung = ? AND regel = ?')->execute([$kennung, $regel]); }
    /** Gelieferte Tage nächster Termine löschen (Termine::speichern) */
    public static function ohneTermine(\PraxisherzModul $k): void {
        if (!self::da() || !(self::stand()['termine'] ?? false)) return;
        $s = self::schluessel($k); $pdo = self::pdo(); $st = $pdo->prepare('UPDATE patient SET pruef = ?, daten = ? WHERE kennung = ?');
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            foreach ($pdo->query('SELECT kennung, daten FROM patient')->fetchAll() as $z) {
                $p = self::auf($z['daten'], $s, $z['kennung']); if (!isset($p['naechster_termin'])) continue;
                unset($p['naechster_termin']);
                $st->bindValue(1, substr(hash_hmac('sha256', (string)json_encode($p), $s), 0, 32)); $st->bindValue(2, self::zu($p, $s, $z['kennung']), \PDO::PARAM_LOB); $st->bindValue(3, $z['kennung']); $st->execute();
            }
            $pdo->exec("DELETE FROM stand WHERE name = 'dmp'");
            self::setzen('lieferung', (string)json_encode(['termine' => false] + (array)self::stand(), JSON_THROW_ON_ERROR));
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    /** Alle Patienten nacheinander (Suchen und Listen), ohne Verstorbene. @return \Generator<string, array<string,mixed>> */
    public static function jeder(\PraxisherzModul $k): \Generator {
        $s = self::schluessel($k); $weg = self::verstorben();
        foreach (self::pdo()->query('SELECT kennung, daten FROM patient') as $z) { $p = self::auf($z['daten'], $s, $z['kennung']); if (!isset($weg[(string)$p['nr']])) yield $z['kennung'] => self::mitBogen($k, $p); }
    }
    /** Kennung zur Patientennummer, wenn der Patient geliefert wurde (Patientenkarte in den anderen Modulen) */
    public static function zurNummer(\PraxisherzModul $k, string $nummer): ?string {
        $nummer = ltrim($nummer, '0'); if ($nummer === '') return null;
        $n = self::kennung($nummer, self::schluessel($k)); $st = self::pdo()->prepare('SELECT 1 FROM patient WHERE kennung = ?'); $st->execute([$n]);
        return $st->fetchColumn() ? $n : null;
    }

    // ---- Erledigen
    /** @param string $art geprueft | quartal (bis zum Ende des Quartals ausgeblendet) | immer | jahr (zwölf Monate, für alle Fragen dieses Kreises) */
    public static function erledigen(\PraxisherzModul $k, string $kennung, string $regel, string $q, string $art, string $wer): void {
        $h = null; $t = self::treffer($k, $q)[$kennung] ?? []; foreach ($t['offen'] ?? [] as $x) if ($x['kennung'] === $regel) $h = $x;
        if ($h === null) throw new \InvalidArgumentException('Dieser Hinweis ist schon erledigt.');
        if (!in_array($art, ['geprueft', 'quartal', 'immer', 'jahr'], true) || ($art === 'jahr') !== (isset($h['nein']) && $art !== 'geprueft') || ($art === 'immer' && !in_array($h['art'], self::IMMER, true))) throw new \InvalidArgumentException('Das geht hier nicht.');
        self::pdo()->prepare('INSERT INTO erledigt(kennung, regel, quartal, art, inhalt, wer, zeit) VALUES(?, ?, ?, ?, ?, ?, ?) ON CONFLICT(kennung, regel, quartal) DO UPDATE SET art = excluded.art, inhalt = excluded.inhalt, wer = excluded.wer, zeit = excluded.zeit')
            ->execute([$kennung, $art === 'jahr' ? $h['nein']['kreis'] : $regel, $q, $art, self::inhalt($h, $art) . ':' . $t['wer'], $wer, Quartal::jetzt()]);
        self::$treffer = null;
    }
    public static function wieder(string $kennung, string $regel, string $q): void {
        $kreis = array_column(self::paket($q)['regeln'] ?? [], null, 'kennung')[$regel]['nein']['kreis'] ?? $regel;
        self::pdo()->prepare("DELETE FROM erledigt WHERE kennung = ? AND ((regel = ? AND (quartal = ? OR art = 'immer')) OR (regel = ? AND art = 'jahr'))")->execute([$kennung, $regel, $q, $kreis]); self::$treffer = null;
    }

    // ---- Pflege (einmal am Tag, systemd/praxisherz-auswertung-pflege.timer)
    /** @return string Was geschah, ohne Angaben zu Patienten; '' = nichts */
    public static function pflege(\PraxisherzModul $k): string {
        HinweisEmpfang::aufraeumen(); Bogenangaben::pflege($k);
        if (!self::da()) { Bogenangaben::holen($k); DmpMerker::pflege($k, []); if (is_file(self::marke()) && !DmpMerker::da() && !Bogenangaben::da()) unlink(self::marke()); return ''; }
        $s = self::stand();
        if ($s === null || self::tage($s) >= self::TAGE) { self::loeschen(); return 'Hinweise je Patient gelöscht: seit ' . self::TAGE . ' Tagen keine neue Lieferung.'; }
        self::pdo()->prepare("DELETE FROM erledigt WHERE art <> 'immer' AND quartal < CASE art WHEN 'jahr' THEN ? ELSE ? END")->execute([Quartal::minus(Quartal::laufend(), 5), Quartal::minus(Quartal::laufend(), 1)]);
        self::rechnen($k);
        DmpMerker::pflege($k, array_column(self::dmp($k), 'nr'));
        return '';
    }
}
