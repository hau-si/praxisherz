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
    /**
     * Was jeder Klick braucht, in wenigen Paketen statt in tausend Zeilen, genauso verschlüsselt: „fragen:2026-4“ (falten), „alle:0001“ … (je JE_PAKET Patienten) und „termine“. Sie gelten nur, solange sich keine Zeile ändert:
     * Darauf achtet die Datenbank selbst, egal wer schreibt. Fehlen sie, wird aus den Zeilen gelesen; geschnürt werden sie beim nächsten Rechnen.
     * Nur eine Lieferung vergleicht stattdessen: Sie rechnet in derselben Transaktion alles aus den Zeilen neu und schreibt dann bloß Pakete, deren Inhalt anders ist (einpacken, ablegen). Haben sich darin wenige Patienten geändert, steht der
     * Unterschied als Nachtrag daneben („alle:0001+“). Zu welchem Paket er gehört, ist mitverschlüsselt: Passt beides nicht zusammen, gilt keins von beiden.
     */
    private const PAKET = 'CREATE TABLE paket(name TEXT PRIMARY KEY, pruef TEXT NOT NULL, inhalt BLOB NOT NULL) WITHOUT ROWID;
        ' . self::WACHEN . self::WACHE . '
        PRAGMA user_version=2';
    private const WACHEN = 'CREATE TRIGGER paket_neu AFTER INSERT ON patient BEGIN DELETE FROM paket; END;
        CREATE TRIGGER paket_anders AFTER UPDATE OF kennung, daten ON patient BEGIN DELETE FROM paket; END;
        CREATE TRIGGER paket_weg AFTER DELETE ON patient BEGIN DELETE FROM paket; END;
        ';
    private const WACHE = 'CREATE TRIGGER paket_fragen AFTER UPDATE OF treffer ON patient BEGIN DELETE FROM paket WHERE name >= \'fragen:\' AND name < \'fragen;\'; END;';
    private const JE_PAKET = 200;
    /** Wird der Nachtrag größer als dieser Teil des Pakets, wird das Paket neu geschrieben; größere Pakete (Byte) bekommen keinen, weil zum Vergleichen beide Fassungen im Arbeitsspeicher stehen */
    private const NACHTRAG = 0.2;
    private const NACHTRAG_BIS = 600000;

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
        $pdo->exec('PRAGMA busy_timeout=30000; PRAGMA secure_delete=ON; PRAGMA synchronous=FULL; PRAGMA cache_size=-32768');
        if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 2) {
            $pdo->exec('BEGIN IMMEDIATE');
            try { $v = (int)$pdo->query('PRAGMA user_version')->fetchColumn(); if ($v < 1) $pdo->exec(self::AUFBAU); if ($v < 2) $pdo->exec(self::PAKET); $pdo->exec('COMMIT'); }
            catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        }
        self::$pfad = $d;
        return self::$pdo = $pdo;
    }
    public static function zuruecksetzen(): void { Merken::verwerfen(); self::$pdo = null; self::$pfad = self::$schluessel = ''; self::$treffer = null; self::$fragen = self::$einer = self::$neu = []; Auslassen::zuruecksetzen(); Termine::zuruecksetzen(); Bogenangaben::zuruecksetzen(); }

    /** Nach jedem Schreiben an den Zeilen der Patienten: nichts Gemerktes gilt mehr */
    private static function geaendert(): void { self::$treffer = null; self::$fragen = self::$einer = []; Merken::vergessen('dmpzahl'); }
    /** Nach einem Vermerk („Geprüft“, „Ausblenden“, Liste): nur dieser Patient steht anders da */
    private static function vermerkt(string $kennung): void {
        Merken::vergessen('dmpzahl'); if (Merken::$aus) { self::geaendert(); return; }
        foreach (self::$treffer ?? [] as $q => $_) {
            $da = isset(self::$treffer[$q][$kennung]); $x = self::$einer[$q]($kennung);
            if ($x === null) unset(self::$treffer[$q][$kennung]); else { self::$treffer[$q][$kennung] = $x; if (!$da) ksort(self::$treffer[$q], SORT_STRING); }
        }
    }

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
        if (is_file(self::marke()) && !DmpMerker::da() && !Bogenangaben::da() && !DatenstelleStand::da()) unlink(self::marke());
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
            // Die Pakete bleiben zum Vergleichen liegen, gelten aber ab der ersten geänderten Zeile nicht mehr: „lauf“ geht weg, gerechnet wird aus den Zeilen. Bricht das ab, ist alles wie vorher, auch die Auslöser
            $anders = static function () use ($pdo): void { if (self::$lieferung) return; self::$lieferung = true; $pdo->exec("DROP TRIGGER IF EXISTS paket_neu; DROP TRIGGER IF EXISTS paket_anders; DROP TRIGGER IF EXISTS paket_weg; DELETE FROM paket WHERE name = 'lauf'"); };
            $s = self::schluessel($k); $da = $pdo->query('SELECT kennung, pruef FROM patient')->fetchAll(\PDO::FETCH_KEY_PAIR);
            $st = $pdo->prepare('INSERT INTO patient(kennung, pruef, daten) VALUES(?, ?, ?) ON CONFLICT(kennung) DO UPDATE SET pruef = excluded.pruef, daten = excluded.daten');
            $fremd = self::fremde($s); $jetzt = Quartal::laufend(); $merken = [];
            foreach ($patienten as $p) {
                $n = self::kennung((string)$p['nr'], $s);
                // HZV bei einer anderen Praxis nennt T2med nur im laufenden Quartal; bis zur Abgabe des vorigen merkt sie sich das Modul. Lässt sich der Stand heute nicht deuten (Angabe fehlt), gilt der gemerkte weiter; nur ein anderer ersetzt ihn
                $offen = !is_array($p['hzv'] ?? null); $f = array_values(array_filter($fremd[$n] ?? [], static fn(array $x): bool => $x[1] >= Quartal::minus($jetzt, 1) && ($offen ? $x[1] <= $jetzt : $x[1] < $jetzt))); foreach ($p['hzv'] ?? [] as [$v, $stand2, $q]) if ($stand2 === 'vertretung') { $f = array_values(array_filter($f, static fn(array $x): bool => $x !== [$v, $q])); $f[] = [$v, $q]; }
                if ($f) { $merken[$n] = $f; if ($f = array_values(array_filter($f, static fn(array $x): bool => $offen || $x[1] < $jetzt))) $p['fremd'] = $f; } $pruef = substr(hash_hmac('sha256', (string)json_encode($p), $s), 0, 32);
                if (($da[$n] ?? '') !== $pruef) { $anders(); $st->bindValue(1, $n); $st->bindValue(2, $pruef); $st->bindValue(3, self::zu($p, $s, $n), \PDO::PARAM_LOB); $st->execute(); $neu++; }
                unset($da[$n]);
            }
            if ($da) { $anders(); self::$jemandWeg = true; }
            self::block('fremd', $merken, $s);
            foreach (['patient', 'erledigt'] as $t) { $weg = $pdo->prepare("DELETE FROM $t WHERE kennung = ?"); foreach ($da as $n => $_) $weg->execute([$n]); }
            self::setzen('lieferung', (string)json_encode(['stand' => $d['stand'], 'zeit' => Quartal::jetzt(), 'patienten' => $zahl, 'ab' => $d['ab'], 'seit' => $d['seit'], 'termine' => isset($d['termine'])] + (isset($d['dmp2']) ? ['dmp2' => $d['dmp2']] : []) + ['zuordnung' => $d['zuordnung'], 'vorgaben' => $d['vorgaben'], 'letzte' => self::gefragt($d['vorgaben'])] + $dazu, JSON_THROW_ON_ERROR));
            self::nachrechnen($k); if (self::$lieferung) $pdo->exec(self::WACHEN);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } self::$schluessel = ''; throw $e; }
        finally { self::$lieferung = self::$jemandWeg = false; }
        if (!is_file(self::marke())) @touch(self::marke());
        self::geaendert();
        return $neu + count($da);
    }

    /** Wer zuletzt bei welcher anderen Praxis eingeschrieben war; beim ersten Mal aus den gespeicherten Angaben. @return array<string, list<array{0:string, 1:string}>> Kennung → [Vertrag, Quartal] */
    private static function fremde(string $s): array {
        if (($w = self::wert('fremd')) !== null) { try { return self::auf((string)base64_decode(explode(':', $w, 2)[1] ?? '', true), $s, 'fremd'); } catch (\RuntimeException) { /* unlesbar: neu anfangen */ } }
        $aus = []; foreach (self::pdo()->query('SELECT kennung, daten FROM patient') as $z) foreach (self::auf($z['daten'], $s, $z['kennung'])['hzv'] ?? [] as [$v, $stand, $q]) if ($stand === 'vertretung') $aus[$z['kennung']][] = [$v, $q];
        return $aus;
    }

    /** Mitten in einer Lieferung, die etwas geändert hat: Die Pakete passen nicht mehr zu den Zeilen */
    private static bool $lieferung = false;
    /** Diese Lieferung enthält jemanden nicht mehr: Dann bleibt auch in den Paketen nichts von ihm stehen, wo etwas geändert wird oder ein Nachtrag liegt */
    private static bool $jemandWeg = false;

    // ---- Rechnen
    /** Quartale, zu denen Fragen gestellt werden: das laufende, kurz nach dem Quartalsende auch das vorige. @return list<string> */
    public static function quartale(): array {
        $q = Quartal::laufend(); $tag = (new \DateTimeImmutable(Quartal::beginn($q)))->diff(new \DateTimeImmutable(Quartal::heute()))->days;
        return $tag < self::NACHLAUF ? [$q, Quartal::minus($q, 1)] : [$q];
    }
    /** Quartale zum Auswählen: ohne das alte, sobald „Abrechnung abgeschickt“ vermerkt ist (gerechnet wird es weiter, damit „Zurückholen“ sofort geht). @return list<string> */
    public static function wahl(): array { return array_values(array_filter(self::quartale(), static fn(string $q): bool => Abgabe::fertig($q) === null || !Abgabe::moeglich($q))); }
    /** Regeln für Fach, Land und Verträge der Praxis, wie sie im Quartal gelten (ohne Angabe: im laufenden); null = keine */
    public static function paket(?string $q = null): ?array { return Regelwerk::regeln($q ?? Quartal::laufend()); }
    /** Nach welchen Ziffern wurde für diese Lieferung weiter zurück gefragt? Nur, wenn sie zu den heutigen Vorgaben gehört; sonst hieße „fehlt in letzte“ fälschlich „nie abgerechnet“. @return list<string> */
    private static function gefragt(string $vorgaben): array {
        foreach ([[], ['termine'], ['dmp2'], ['termine', 'dmp2']] as $ohne) foreach ([$ohne, [...$ohne, 'vertretung']] as $kann) if (($v = HinweisEmpfang::vorgaben($kann)) !== '' && Sicherung::pruefwert($v) === $vorgaben) return self::paket()['letzte'];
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
        self::geaendert();
        return $n;
    }
    /**
     * Neben den Paketen aus schnueren() liegt, was jede Regel für sich zu jedem Patienten sagt (Patientenhinweise::roh), in Paketen „regel:…“ je Gruppe von Patienten mit Fällen in denselben HZV-Verträgen: Was dort ein Kontakt ist, bestimmt der
     * Vertrag. Darin stehen z (womit gerechnet ist: Person und Bogen), da (Prüfwert jeder gerechneten Regel → bei wem sie nicht mehr stimmt) und r (Treffer). „stamm:…“ hält je Patient, was die Zahlen der Praxis brauchen, dazu Prüfzeit und DMP, „lauf“, was zuletzt galt.
     * Gerechnet wird nur, was fehlt: eine Regel, die es so noch nicht gab, und ein Patient, bei dem sich etwas geändert hat. Daraus entsteht die Liste (Patientenhinweise::fertig) bei denen, wo etwas anders ist. Nach einer Lieferung, an einem
     * anderen Tag, nach einem Update und ohne diese Pakete wird alles gerechnet.
     */
    private static function nachrechnen(\PraxisherzModul $k): int {
        // Ist ein Paket beschädigt oder fehlt eins: alle verwerfen und aus den Zeilen rechnen
        try { return self::lauf($k); } catch (\PDOException $e) { throw $e; } catch (\RuntimeException) { self::pdo()->exec('DELETE FROM paket'); return self::lauf($k); }
    }
    private static function lauf(\PraxisherzModul $k): int {
        // Die Sperre ist da: Einstellungen und Bögen jetzt lesen, nicht von vorhin (der Dienst läuft neben den Klicks)
        Bogenangaben::holen($k); Merken::verwerfen(); Bogenangaben::zuruecksetzen(); Bogenangaben::$schritt = null; $marke = Bogenangaben::marke(); $heute = Quartal::heute(); $stempel = self::stempel();
        $pdo = self::pdo(); $s = self::schluessel($k); $stand = self::stand(); $qs = self::quartale(); $pruefer = $namen = $vorhalte = [];
        foreach ($qs as $q) { if (($paket = self::paket($q)) !== null) { $pruefer[$q] = self::pruefer($paket, $q, $stand, true); $namen[$q] = array_map(static fn(string $x): string => substr(hash_hmac('sha256', "$q|$x", $s), 0, 32), $pruefer[$q]->pruefwerte()); } if ($v = Voraussetzungen::fuer($q)) $vorhalte[$q] = $v; }
        $bogen = Bogenangaben::alle($k); $leute = Personen::alle(); $voll = self::voll($qs, $leute, $s) . ':' . $marke; $dz = Dmp::ziffern(); $progs = Regelwerk::dmpProgramme(Quartal::laufend());
        $basis = self::pruefwert([$heute, $qs, Pakete::fassung(), self::wert('lieferung')], $s); $zaehlt = self::pruefwert([$dz, $progs, Pruefzeit::paket(), array_map(static fn(Voraussetzungen $v): array => $v->liste, $vorhalte)], $s);
        $tp = $pdo->query('SELECT kennung, tpruef FROM patient ORDER BY kennung')->fetchAll(\PDO::FETCH_KEY_PAIR);

        // Was ist da? Je Gruppe das Paket, in dem mit denselben Kontakten gerechnet ist
        $lauf = self::paketInhalt('lauf', $s); $ganz = ($lauf['basis'] ?? '') !== $basis; if ($ganz) $lauf = ['zaehlt' => [], 'gruppen' => [], 'namen' => [], 'aus' => [], 'liegen' => []];
        $gezaehlt = in_array($zaehlt, $lauf['zaehlt'], true); [$stamm, $tage, $dmp, $kand] = $ganz ? [[], [], [], []] : (self::paketInhalt('stamm:' . ($gezaehlt ? $zaehlt : end($lauf['zaehlt'])), $s) ?? throw new \RuntimeException('Paket fehlt.')) + [3 => []];
        $gilt = array_fill_keys(array_merge([], ...array_values(array_map(array_values(...), $namen))), true); $spalten = $wo = $fehlt = $neu = $personen = $schreiben = [];
        $zeichen = static fn(string $nr): string => substr(md5(serialize([$leute[$nr] ?? null, $bogen[$nr] ?? null])), 0, 10);
        $gruppe = static function (string $g) use (&$spalten, &$wo, &$fehlt, $pruefer, $namen, $lauf, $s): void {
            $wo[$g] = substr(hash_hmac('sha256', $g . '|' . serialize(array_map(static fn(Patientenhinweise $x): array => array_map($x->ohneKontaktIn(...), explode(',', $g)), array_values($pruefer))), $s), 0, 32);
            $spalten[$g] = in_array($wo[$g], $lauf['liegen'], true) ? self::paketInhalt("regel:$wo[$g]", $s) ?? throw new \RuntimeException('Paket fehlt.') : ['z' => [], 'da' => [], 'r' => []];
            foreach ($namen as $q => $l) foreach ($l as $i => $name) if (!isset($spalten[$g]['da'][$name])) $fehlt[$g][$q][$i] = true;
        };
        $je = []; foreach ($stamm as $n => $x) $je[$x[3]][$n] = $x[0];
        foreach ($je as $g => $l) {
            $gruppe($g = (string)$g); $p = &$spalten[$g]; $wer = $offen = [];
            foreach ($l as $n => $nr) if (($p['z'][$n] ?? '') !== ($x = $zeichen((string)$nr))) { $p['z'][$n] = $x; $wer[$n] = true; }
            if ($wer) { $personen += $wer; $schreiben[$g] = true; }
            // Was gerade gilt, wird bei ihnen gleich gerechnet; bei den Regeln, die nur liegen, steht dabei, dass es dort nicht mehr stimmt
            foreach ($p['da'] as $name => $alt) { $weg = $wer + array_fill_keys($alt, true); if (!$weg) continue; if (isset($p['r'][$name])) $p['r'][$name] = array_diff_key($p['r'][$name], $weg); $p['da'][$name] = isset($gilt[$name]) ? [] : array_map(strval(...), array_keys($weg)); if (isset($gilt[$name])) { $schreiben[$g] = true; $offen[$name] = $weg; } }
            foreach ($namen as $q => $l2) foreach ($l2 as $i => $name) foreach ($offen[$name] ?? [] as $n => $_) $neu[$n][$q][$i] = true;
            unset($p);
        }

        // Rechnen, was fehlt
        $wohin = ''; $min = $teil = $pakete = $termine = $rechner = []; if (!$gezaehlt) $tage = $dmp = $kand = []; $schnueren = $ganz && (Merken::$aus || self::$lieferung || (int)$pdo->query("SELECT COUNT(*) FROM paket WHERE name >= 'alle:' AND name < 'alle;'")->fetchColumn() === 0);
        $einer = static function (string $n, string $g, array $p) use (&$spalten, &$rechner, &$fehlt, $namen, $pruefer, $neu, $leute, $bogen): void {
            if (isset($bogen[$p['nr']])) $p['bogen'] = $bogen[$p['nr']]; $p = array_diff_key($leute[$p['nr']] ?? [], ['tot' => 1]) + $p;
            foreach ($pruefer as $q => $x) if ($l = ($fehlt[$g][$q] ?? []) + ($neu[$n][$q] ?? [])) foreach (($rechner["$q:$g:" . (isset($neu[$n][$q]) ? implode(',', array_keys($l)) : '')] ??= $x->nur($l))->roh($p) as $i => $h) $spalten[$g]['r'][$namen[$q][$i]][$n] = $h;
        };
        $rechnen = $neu; foreach ($fehlt as $g => $_) $rechnen += $je[$g];
        if ($ganz || !$gezaehlt || count($rechnen) > count($tp) / 3) foreach (self::geliefert($s) as $n => $p) {
            if (isset($rechnen[$n])) $einer($n, $stamm[$n][3], $p);
            if ($gezaehlt) continue;
            if ($schnueren) { $x = self::paketName($n, count($tp)); if ($teil && $x !== $wohin) { $pakete[$wohin] = self::einpacken($wohin, $teil, $s, true); $teil = []; } $teil[$n] = $p; $wohin = $x; }
            if (isset($p['naechster_termin'])) $termine[$n] = (string)$p['naechster_termin'];
            if ($x = Dmp::kurz($p, $dz)) $dmp[$n] = $x;
            if ($x = DmpKandidaten::kurz($p, $progs)) $kand[$n] = $x;
            $letzter = ''; $quartale = $vertraege = $schon = [];
            foreach ($p['faelle'] as $f) {
                $kv = $f['b'] === 'ebm' && !isset($f['raus']) && ($f['schein'] ?? '') !== 'notfall'; if ($f['b'] === 'hzv') $vertraege[Gruppen::stamm((string)($f['v'] ?? ''))] = true;
                foreach ($f['l'] as $l) {
                    if ($l[0] > $letzter) $letzter = $l[0];
                    $quartale[$f['q']] = true;      // jeder Eintrag hat Ziffern; Kontaktart „termin“ heißt nur, dass sie nicht sicher bekannt ist
                    if ($kv) foreach ($l[2] as $x) if ($m = $min[$f['q']][$x] ??= Pruefzeit::amTag((string)$x, $f['q'])) $tage[$l[0]] = ($tage[$l[0]] ?? 0) + $m;
                }
            }
            foreach ($vorhalte as $q => $v) if (($x = $v->abgerechnet($p)) !== null) $schon[$q] = [array_map(strval(...), array_keys($x[0])), array_keys($x[1])];
            ksort($vertraege, SORT_STRING); $g = implode(',', array_keys($vertraege)); $stamm[$n] = [(string)$p['nr'], $letzter, self::vertrag($p), $g, array_map(strval(...), array_keys($quartale)), $schon];
            if ($ganz) { if (!isset($wo[$g])) $gruppe($g); $je[$g][$n] = $schreiben[$g] = true; $spalten[$g]['z'][$n] = $zeichen((string)$p['nr']); $einer($n, $g, $p); }
        } elseif ($rechnen) { $st = $pdo->prepare('SELECT daten FROM patient WHERE kennung = ?'); foreach ($rechnen as $n => $_) { $st->execute([$n]); $einer((string)$n, $stamm[$n][3], self::auf((string)$st->fetchColumn(), $s, (string)$n)); $st->closeCursor(); } }
        if ($teil) $pakete[$wohin] = self::einpacken($wohin, $teil, $s, true); unset($teil);
        foreach ($fehlt as $g => $l) foreach ($l as $q => $l2) foreach ($l2 as $i => $_) { $spalten[$g]['da'][$namen[$q][$i]] = []; $schreiben[$g] = true; }

        // Bei wem steht die Liste jetzt anders da? Wo eine Regel dazukam, wegfiel, aus- oder eingeschaltet wurde oder jemand neu gerechnet ist
        $aus = $fragen = []; foreach ($pruefer as $q => $x) { $aus[$q] = []; foreach ($x->erstZumSchluss() as $i => $y) $aus[$q][] = $namen[$q][$i] . $y; }
        foreach ($qs as $q) $fragen[$q] = $ganz ? null : self::paketInhalt("fragen:$q", $s);
        $alles = $ganz || in_array(null, $fragen, true); foreach ($namen as $q => $l) if (array_values(array_intersect($l, $lauf['namen'][$q] ?? [])) !== array_values(array_intersect($lauf['namen'][$q] ?? [], $l))) $alles = true;
        $anders = $neu + $personen; if (!$alles) foreach ($je as $g => $l) {
            if (($lauf['gruppen'][$g] ?? '') !== $wo[$g]) { $anders += $l; continue; }
            foreach ($qs as $q) { [$a, $b, $c, $d] = [$namen[$q] ?? [], $lauf['namen'][$q] ?? [], $aus[$q] ?? [], $lauf['aus'][$q] ?? []]; foreach ([...array_diff($a, $b), ...array_diff($b, $a), ...array_diff($c, $d), ...array_diff($d, $c)] as $name) $anders += $spalten[$g]['r'][substr($name, 0, 32)] ?? []; }
        }
        $roh = []; foreach ($namen as $q => $l) foreach ($l as $i => $name) foreach ($spalten as $x) foreach ($alles ? $x['r'][$name] ?? [] : array_intersect_key($x['r'][$name] ?? [], $anders) as $n => $h) $roh[$n][$q][$i] = $h;
        $felder = ['kennung' => 1, 'ziffern' => 1, 'daten' => 1, 'grund' => 1, 'warum' => 1, 'statt' => 1, 'neben' => 1, 'voll' => 1, 'fuer' => 1]; $sammel = $zeilen = [];
        foreach ($alles ? $tp : array_intersect_key($tp, $anders) as $n => $vorher) {
            $h = []; foreach ($roh[$n] ?? [] as $q => $l) if ($l = $pruefer[$q]->fertig($l)) $h[$q] = array_map(static fn(array $y): array => array_intersect_key($y, $felder), $l); unset($roh[$n]);
            $t = $h ? ['nr' => $stamm[$n][0], 'wer' => self::wer($stamm[$n][0], $leute[$stamm[$n][0]] ?? null, $s), 'tag' => $stamm[$n][1], 'hzv' => $stamm[$n][2], 'h' => $h] : null; $sammel[$n] = $t; $pruef = self::trefferPruef($t, $s);
            if ($pruef !== $vorher) $zeilen[$n] = $pruef;
        }
        self::zeilen($zeilen, $sammel, $s);
        foreach ($qs as $q) $fragen[$q] = self::falten($sammel, $q, $alles ? [[], []] : $fragen[$q]);
        unset($sammel, $anders); self::zahlen($stamm, $leute, $vorhalte, $fragen);
        if (!$gezaehlt) { ksort($tage); $pakete['termine'] = self::einpacken('termine', $termine, $s); $pakete["stamm:$zaehlt"] = self::einpacken("stamm:$zaehlt", [$stamm, $tage, $dmp, $kand], $s, $ganz); }
        foreach ($dmp as $n => $x) $dmp[$n]['w'] = self::wer((string)$x['nr'], $leute[$x['nr']] ?? null, $s);
        self::setzen('tage', (string)json_encode($tage, JSON_FORCE_OBJECT)); self::block('dmp', $dmp, $s); self::block('dmpkand', $kand, $s); $zuletzt = [...array_slice(array_values(array_diff($lauf['zaehlt'], [$zaehlt])), -self::LIEGEN_STAMM), $zaehlt]; foreach (array_diff($lauf['zaehlt'], $zuletzt) as $x) $pakete["stamm:$x"] = null;

        // Ablegen: Was zuletzt galt, steht hinten; von allem anderen bleibt das Jüngste liegen, damit auch das Zurückstellen schnell geht
        $bleiben = min(self::LIEGEN_REGELN, max(8, intdiv(self::LIEGEN_ZEILEN, count($tp) + 1)));
        foreach ($schreiben as $g => $_) {
            $x = $spalten[$g]; $da = array_diff_key($x['da'], $gilt); $da = array_slice($da, -$bleiben, null, true) + array_intersect_key($x['da'], $gilt); $x['r'] = array_filter(array_intersect_key($x['r'], $da));
            if ($ganz) { ksort($da); ksort($x['r']); foreach ($x['r'] as &$y) ksort($y, SORT_STRING); unset($y); }      // immer dieselbe Reihenfolge, damit sich vergleichen lässt, was gleich ist
            $pakete["regel:$wo[$g]"] = self::einpacken("regel:$wo[$g]", ['da' => $da] + $x, $s, $ganz); unset($spalten[$g]);
        }
        $liegen = array_values(array_diff($lauf['liegen'], $wo)); foreach (array_slice($liegen, 0, max(0, count($liegen) - self::LIEGEN_GRUPPEN)) as $x) $pakete["regel:$x"] = null; $liegen = [...array_slice($liegen, -self::LIEGEN_GRUPPEN), ...array_values($wo)];
        foreach ($qs as $q) $pakete["fragen:$q"] = self::einpacken("fragen:$q", $fragen[$q], $s);
        // Wurde es mittendrin Mitternacht, ist ein Teil für gestern gerechnet: Dann gilt nichts davon als fertig, und die nächste Anfrage rechnet alles
        $fertig = Quartal::heute() === $heute;
        $pakete['lauf'] = !$fertig ? null : self::einpacken('lauf', ['basis' => $basis, 'zaehlt' => $zuletzt, 'gruppen' => $wo, 'namen' => $namen, 'aus' => $aus, 'liegen' => $liegen], $s); self::ablegen($pakete, $ganz, $schnueren);
        self::setzen('voll', $fertig ? $voll : ''); self::setzen('quartale', implode(' ', $qs)); self::setzen('stempel', $fertig ? $stempel : '');
        return count($zeilen);
    }
    /** Die Zahlen der Praxis: gefunden, Voraussetzungen der Vorhaltepauschale, Alter. @param array<array-key, array{0:string, 1:string, 2:string, 3:string, 4:list<string>, 5:array<string, array{0:list<string>, 1:list<int>}>}> $stamm Kennung → Nummer, letzter Tag, Vertrag, Gruppe, Quartale mit Kontakt, je Quartal [Ziffern von früher, Voraussetzungen von jetzt] @param array<string, Voraussetzungen> $vorhalte */
    private static function zahlen(array $stamm, array $leute, array $vorhalte, array $fragen): void {
        $zahl = $alter = []; $gefunden = 0; $weg = Auslassen::alle();
        foreach ($stamm as $n => [$nr, , , , $quartale, $schon]) {
            $person = $leute[$nr] ?? null; if ($person === null) continue;
            $gefunden++;
            // Altersübersicht: jeder Patient mit Kontakt einmal je Quartal, nur mit Geburtsdatum und Geschlecht
            if (($g = ['female' => 'w', 'male' => 'm'][$person['geschlecht']] ?? '') !== '' && $person['geburt'] !== '') foreach ($quartale as $y) { $e = Quartal::ende($y); $j = (int)substr($e, 0, 4) - (int)substr($person['geburt'], 0, 4) - (substr($e, 5) < substr($person['geburt'], 5) ? 1 : 0); foreach (array_values(self::ALTER) as $i => $ab) if ($j >= $ab) { $alter[$y][$g][$i] = ($alter[$y][$g][$i] ?? 0) + 1; break; } }
        }
        foreach ($vorhalte as $q => $v) { $nummern = array_map(static fn(array $h): array => $v->moeglich([$h]), $fragen[$q][0]); foreach ($stamm as $n => $x) if (isset($x[5][$q]) && !($leute[$x[0]]['tot'] ?? false) && !isset($weg[$x[0]])) { $m = []; foreach ($fragen[$q][1][$n][4] ?? [] as $i) $m += $nummern[$i]; foreach (Voraussetzungen::offen($v->zu($x[5][$q][0]), array_flip($x[5][$q][1]), $m) as $nr => $_) $zahl[$q][$nr] = ($zahl[$q][$nr] ?? 0) + 1; } }
        ksort($alter); $klein = static fn(array $l): array => array_map(static fn(int $i): ?int => ($l[$i] ?? 0) >= self::KLEIN || !isset($l[$i]) ? $l[$i] ?? 0 : null, array_keys(array_values(self::ALTER)));
        self::setzen('gefunden', $gefunden . '/' . count($stamm)); self::setzen('vorhalte', (string)json_encode($zahl, JSON_FORCE_OBJECT)); self::setzen('alter', (string)json_encode((object)array_map(static fn(array $x): array => ['w' => $klein($x['w'] ?? []), 'm' => $klein($x['m'] ?? [])], $alter)));
    }
    /** Fragen je Patient ablegen; danach fehlen die Pakete „fragen:“. @param array<array-key,string> $l Kennung → Prüfwert @param array<array-key, ?array<string,mixed>> $treffer */
    private static function zeilen(array $l, array $treffer, string $s): void {
        if (!$l) return;
        // Der Auslöser sucht bei jeder Zeile von Neuem nach diesen Paketen. Sind es viele, gehen sie gleich weg, und er ruht so lange, in derselben Transaktion
        $pdo = self::pdo(); if ($viele = count($l) > self::JE_PAKET) $pdo->exec("DROP TRIGGER paket_fragen; DELETE FROM paket WHERE name >= 'fragen:' AND name < 'fragen;'");
        $st = $pdo->prepare('UPDATE patient SET tpruef = ?, treffer = ? WHERE kennung = ?');
        foreach ($l as $n => $pruef) { $t = $treffer[$n]; $st->bindValue(1, $pruef); $st->bindValue(2, $t === null ? null : self::zu($t, $s, $n . '|t'), $t === null ? \PDO::PARAM_NULL : \PDO::PARAM_LOB); $st->bindValue(3, (string)$n); $st->execute(); }
        if ($viele) $pdo->exec(self::WACHE);
    }
    /** So viel, was gerade nicht gilt, bleibt gerechnet liegen. Mehr kostet beim nächsten Speichern Arbeitsspeicher: Gelesen werden immer ganze Pakete. */
    private const LIEGEN_REGELN = 80;       // je Paket „regel:“, bei sehr vielen Patienten weniger:
    private const LIEGEN_ZEILEN = 480000;   // Regeln mal Patienten
    private const LIEGEN_GRUPPEN = 60;      // Pakete „regel:“
    private const LIEGEN_STAMM = 4;         // Pakete „stamm:“
    private static function pruefwert(array $x, string $s): string { return substr(hash_hmac('sha256', serialize($x), $s), 0, 32); }
    /** Auch bei Verstorbenen: Erbrachtes bleibt. Was noch zu tun wäre, lässt treffer() weg. Fragen und Quellen stehen im Regelpaket, hier nur, was zum Patienten gehört. @param array<string, Patientenhinweise> $pruefer @return array<string, list<array<string,mixed>>> */
    private static function fragenZu(array $pruefer, array $p, ?array $person): array {
        $h = []; $felder = ['kennung' => 1, 'ziffern' => 1, 'daten' => 1, 'grund' => 1, 'warum' => 1, 'statt' => 1, 'neben' => 1, 'voll' => 1, 'fuer' => 1];
        foreach ($pruefer as $q => $x) if ($l = $x->fuer(array_diff_key($person ?? [], ['tot' => 1]) + $p)) $h[$q] = array_map(static fn(array $y): array => array_intersect_key($y, $felder), $l);
        return $h;
    }
    /** Mehr Patienten auf einmal: dann lieber alle rechnen */
    private const EINIGE = 25;
    /**
     * Haben sich nur die Angaben einzelner Patienten geändert („Laut Patient“, neuer Bogen), genügen diese; die Zahlen der Praxis werden um den Unterschied berichtigt. Prüfzeit, Alter und DMP hängen nicht daran. Das geht nur, solange für alle
     * anderen noch derselbe Tag, dieselben Regeln, Einstellungen und Personen gelten wie beim letzten Rechnen und kein anderer Bogen dazukam (Merkmal „voll“). Sonst werden alle gerechnet, mit $kurz stattdessen nichts.
     * $nurDieser („Laut Patient“): Gilt für die anderen seit dem letzten Rechnen etwas anderes (erster Klick am Tag, nach einem Update), wird dieser eine gleich richtig gerechnet und die übrigen nach der Antwort; bis dahin steht bei ihnen, was
     * schon vor dem Klick dastand. Nur bei denselben Quartalen, sonst alle.
     * @return bool false = nur mit $kurz: Es müssten alle gerechnet werden
     */
    public static function aufholen(\PraxisherzModul $k, bool $kurz = false, bool $nurDieser = false): bool {
        if (!self::da()) return true;
        $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE'); $gut = true;
        try {
            Merken::verwerfen(); Bogenangaben::zuruecksetzen(); $s = self::schluessel($k); $qs = self::quartale(); $leute = Personen::alle(); $bogen = Bogenangaben::marke(); $spaeter = false; $stempel = self::stempel();
            [$rest, $da] = explode(':', (self::wert('voll') ?? '') . ':'); $schritt = Bogenangaben::$schritt; Bogenangaben::$schritt = null; $gleich = $rest !== '' && hash_equals($rest, self::voll($qs, $leute, $s));
            if (!$gleich && $nurDieser && $rest !== '' && self::wert('quartale') === implode(' ', $qs)) $gleich = $spaeter = true;
            if (!$gleich || ($da !== $bogen && ($schritt === null || $schritt['vor'] !== $da || $schritt['nach'] !== $bogen || count($schritt['nummern']) > self::EINIGE))) { if ($kurz) $gut = false; else { self::nachrechnen($k); $gleich = $spaeter = false; } }
            elseif ($da !== $bogen) { self::einige($k, $schritt['nummern'], $qs, $leute, $s); self::setzen('voll', "$rest:$bogen"); }
            // Galt doch noch alles (eine Einstellung hin und wieder zurück), ist damit auch der Stempel wieder richtig; fehlen noch die anderen, bleibt er offen
            if ($gleich && $gut) self::setzen('stempel', $spaeter ? '' : $stempel);
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        self::geaendert();
        if ($spaeter) self::nachDerAntwort($k);
        return $gut;
    }
    /** Im Verzeichnis steht zu diesem Patienten etwas anderes („HZV bei anderem Arzt“): ihn gleich richtig rechnen, damit die Seite danach stimmt; den Rest prüft die nächste Anfrage */
    public static function nurDiesen(\PraxisherzModul $k, string $nr): void {
        if (!self::da()) return;
        $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try { Merken::verwerfen(); Bogenangaben::zuruecksetzen(); self::einige($k, [$nr], self::quartale(), Personen::alle(), self::schluessel($k)); self::setzen('stempel', ''); $pdo->exec('COMMIT'); } catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
        self::geaendert(); self::nachDerAntwort($k);
    }
    /** Kam ein Bogen dazu, mit dem noch nicht gerechnet ist? */
    private static function bogenOffen(): bool { return self::da() && Bogenangaben::marke() !== (explode(':', self::wert('voll') ?? '')[1] ?? ''); }
    /** Wurde an einem anderen Tag, vor einem Update oder mit anderen Einstellungen gerechnet, oder zuletzt nur für einen? */
    private static function veraltet(): bool { return self::da() && self::wert('stempel') !== self::stempel(); }
    /**
     * Woran jede Anfrage merkt, dass alle zu rechnen sind: Tag, Fassung des Moduls und die Einstellungen, von denen die Fragen abhängen, wie sie dastehen. So wird auch nachgeholt, was nach dem Speichern abgebrochen ist oder ohne Rechnen
     * gespeichert wurde. Ohne Wahl der Verträge gehören die dazu, die in den Zahlen vorkommen (Einst::vertraege). Das genaue Merkmal ist voll(); das hier muss nur billig sein.
     */
    private static function stempel(): string {
        $l = [Quartal::heute(), Pakete::modul(), Merken::je('fremdhzv', Personen::fremdHzv(...)), Einst::vertraegeGewaehlt() ? [] : Einst::vorkommen()]; foreach (self::EINSTELLUNGEN as $n) $l[] = Einst::lesen($n);
        return substr(hash('sha256', serialize($l)), 0, 32);
    }
    /** Alles, was voll() aus den Einstellungen liest */
    private const EINSTELLUNGEN = ['fach', 'land', 'kv_bezirk', 'vertraege', 'regeln.aus', 'regeln.eigene', ZifferAus::NAME, Qualifikationen::NAME];
    /** Rechnet diese Anfrage gleich nach der Antwort alle neu? Dann sagt es die Seite. */
    public static function laeuft(): bool { return self::$bestellt; }
    /** Bei jeder Anfrage: neue Bögen gleich mitrechnen, wenn es wenige sind; sonst alle nach der Antwort. Das auch beim ersten Aufruf des Tages und nach einem Update, damit der nächste Klick nicht darauf wartet. */
    public static function neueBoegen(\PraxisherzModul $k): void {
        if (!self::bogenOffen()) { Bogenangaben::$schritt = null; if (self::veraltet()) self::nachDerAntwort($k); return; }
        try { if (Bogenangaben::$schritt !== null && self::aufholen($k, true)) return; } catch (\PDOException) { /* gerade belegt: nach der Antwort */ }
        self::nachDerAntwort($k);
    }
    /** Alle rechnen, wenn es nötig ist, sobald die Seite beim Benutzer ist, und immer nur einer. Bricht das ab, versucht es die nächste Anfrage wieder. */
    private static function nachDerAntwort(\PraxisherzModul $k): void {
        if (self::$bestellt) return;
        self::$bestellt = true;
        register_shutdown_function(static function () use ($k): void {
            self::$bestellt = false; if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            $h = @fopen(\PraxisherzModul::fluechtig(Speicher::$data) . '/nachrechnen.sperre', 'c'); if ($h !== false && !flock($h, LOCK_EX | LOCK_NB)) return;
            // Was die Seite gelesen hat, braucht niemand mehr: Platz für das Rechnen
            self::geaendert(); self::$neu = [];
            try { Merken::verwerfen(); if (self::bogenOffen() || self::veraltet()) self::aufholen($k); } catch (\Throwable $e) { error_log('Auswertung, Nachrechnen: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine()); }
        });
    }
    private static bool $bestellt = false;
    /** Alles außer den Bögen, wovon die Fragen und Zahlen abhängen, als Prüfwert. Vom Verzeichnis zählt nur, wer in der Lieferung steht: Ein neuer Eintrag für jemand anderen ändert nichts. */
    private static function voll(array $qs, array $leute, string $s): string {
        $da = array_flip(self::pdo()->query('SELECT kennung FROM patient')->fetchAll(\PDO::FETCH_COLUMN)); $dabei = []; $weg = Auslassen::alle();
        foreach ($leute as $nr => $p) if (isset($da[self::kennung((string)$nr, $s)])) $dabei[$nr] = [$p, isset($weg[$nr])];
        ksort($dabei); $einst = array_map(static fn(string $q): array => RegelEinst::alle($q), $qs);
        return substr(hash_hmac('sha256', serialize([Quartal::heute(), $qs, Pakete::fassung(), Einst::fach(), Einst::land(), Einst::kvLand(), Einst::vertraege(), $einst, self::wert('lieferung'), $dabei]), $s), 0, 32);
    }
    /** @param list<string> $nummern */
    private static function einige(\PraxisherzModul $k, array $nummern, array $qs, array $leute, string $s): void {
        $pdo = self::pdo(); $stand = self::stand(); $pruefer = $pakete = $neu = []; foreach ($qs as $q) if (($paket = self::paket($q)) !== null) $pruefer[$q] = self::pruefer($paket, $q, $stand, true);
        $lesen = $pdo->prepare('SELECT daten, treffer, tpruef FROM patient WHERE kennung = ?'); $zahl = (array)json_decode(self::wert('vorhalte') ?? '{}', true);
        foreach ($nummern as $nr) {
            $kennung = self::kennung($nr, $s); $lesen->execute([$kennung]); $z = $lesen->fetch(); $lesen->closeCursor(); if ($z === false) continue;
            $p = self::auf($z['daten'], $s, $kennung); $alt = $z['treffer'] === null ? null : self::auf($z['treffer'], $s, $kennung . '|t'); $person = $leute[$nr] ?? null;
            $h = self::fragenZu($pruefer, self::mitBogen($k, $p), $person); $letzter = ''; foreach ($p['faelle'] as $f) foreach ($f['l'] as $l) $letzter = max($letzter, (string)$l[0]);
            $t = $h ? ['nr' => $p['nr'], 'wer' => self::wer($nr, $person, $s), 'tag' => $letzter, 'hzv' => self::vertrag($p), 'h' => $h] : null; $pruef = self::trefferPruef($t, $s);
            if ($pruef === $z['tpruef']) continue;
            $neu[$kennung] = [$t, $pruef];
            if (($person['tot'] ?? false) || Auslassen::ist($nr)) continue;
            foreach ($qs as $q) if ($v = Voraussetzungen::fuer($q)) foreach ([[$alt['h'][$q] ?? [], -1], [$h[$q] ?? [], 1]] as [$l, $um]) foreach ($v->patient($p, $l) as $nummer => $_) if (($zahl[$q][$nummer] = ($zahl[$q][$nummer] ?? 0) + $um) <= 0) unset($zahl[$q][$nummer]);
        }
        if (!$neu) return;
        foreach ($qs as $q) $pakete[$q] = self::paketInhalt("fragen:$q", $s);      // vor dem Schreiben: Danach sind sie weg
        self::zeilen(array_map(static fn(array $x): string => $x[1], $neu), array_map(static fn(array $x): ?array => $x[0], $neu), $s);
        $st = $pdo->prepare('INSERT OR REPLACE INTO paket(name, pruef, inhalt) VALUES(?, ?, ?)');
        foreach ($pakete as $q => $x) if ($x !== null) {
            [$roh, $l] = $x; [$mehr, $er] = self::falten(array_filter(array_map(static fn(array $y): ?array => $y[0], $neu)), (string)$q); $n = count($roh); $l = array_diff_key($l, $neu);
            foreach ($er as $i => $y) { $y[4] = array_map(static fn(int $j): int => $n + $j, $y[4]); $l[$i] = $y; }
            ksort($l, SORT_STRING); [$a, $b] = self::einpacken("fragen:$q", [[...$roh, ...$mehr], $l], $s); $st->bindValue(1, "fragen:$q"); $st->bindValue(2, $a); $st->bindValue(3, $b, \PDO::PARAM_LOB); $st->execute();
        }
        self::setzen('vorhalte', (string)json_encode($zahl, JSON_FORCE_OBJECT));
    }
    /** Prüfwert der Person hinter der Nummer; '' = kein Geburtsdatum */
    private static function wer(string $nr, ?array $person, string $s): string { return ($person['geburt'] ?? '') === '' ? '' : substr(hash_hmac('sha256', 'wer:' . $nr . '|' . $person['geburt'], $s), 0, 8); }
    private static function trefferPruef(?array $t, string $s): string { return $t === null ? '' : substr(hash_hmac('sha256', (string)json_encode($t), $s), 0, 32); }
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
    /** Das aufgeschlossene Paket je Quartal, für diese Anfrage */
    private static array $fragen = [];
    /** @var array<string, \Closure(string): ?array<string,mixed>> Quartal → ein einzelner Patient, neu aus Paket und Vermerken */
    private static array $einer = [];
    /** @var array<string, array<string, array<string, array{0:string, 1:string, 2:list<string>}>>> Quartal → Kennung aus „neu“ → Kennung des Patienten → [Patientennummer, Vertrag, offene Ziffern] */
    private static array $neu = [];
    /**
     * Verstorbene fehlen bei allem, was noch zu tun wäre, und in Suchen und Listen, ohne Zahl und ohne „Ansehen“; bei schon Erbrachtem bleiben sie. Wer „nicht mehr bei uns“ ist, steht in Auslassen – dort mit Zahl und „Ansehen“.
     * @return array<string,true> Patientennummer ohne führende Nullen
     */
    private static function verstorben(): array { return Merken::je('verstorben', Personen::verstorben(...)); }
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
        $s = self::schluessel($k); $aus = $neu = []; $regeln = array_column(self::paket($q)['regeln'] ?? [], null, 'kennung'); $weg = self::verstorben();
        foreach ($regeln as &$r) $r['gruppe'] = Pruefliste::gruppe($r); unset($r);
        $vermerke = static function (?string $nur) use ($q): array {
            $l = []; $st = self::pdo()->prepare("SELECT * FROM erledigt WHERE ((quartal = ? AND art <> 'jahr') OR art = 'immer' OR (art = 'jahr' AND zeit > ?))" . ($nur === null ? '' : ' AND kennung = ?')); $st->bindValue(1, $q); $st->bindValue(2, self::vorJahr(), \PDO::PARAM_INT); if ($nur !== null) $st->bindValue(3, $nur); $st->execute();
            foreach ($st->fetchAll() as $z) $l[$z['kennung']][$z['regel']] = $z;
            return $l;
        };
        [$roh, $leute] = self::$fragen[$q] ??= self::fragen($q, $s); $reich = []; $dmpFrage = null;
        $einer = static function (string $n, array $fest) use (&$neu, &$reich, &$dmpFrage, $k, $roh, $leute, $regeln, $weg): ?array {
            if (!isset($leute[$n])) return null;
            [$nr, $werHier, $tag, $hzv, $l] = $leute[$n]; $nr = (string)$nr; $tot = isset($weg[$nr]); $offen = $fertig = $aus2 = []; $folgt = false;
            foreach ($l as $i) {
                // Dieselbe Frage steht bei vielen Patienten gleich da: nur einmal zusammensetzen
                $h = $reich[$hzv][$i] ??= self::frage($roh[$i], $regeln, $hzv);
                if ($h === null) continue;
                if (isset($h['noch_nie'])) { if (!$tot) $neu[$h['kennung']][$n] = [$nr, $hzv, $h['ziffern']]; continue; }
                if ($tot && in_array($h['art'], self::IMMER, true)) continue;
                if ($h['kennung'] === Dmp::FRAGE && !($dmpFrage ??= DmpKandidaten::frage($k))($nr)) continue;
                if (isset($h['nach']) || isset($h['neben'])) $folgt = true;
                $e = $fest === [] ? null : (isset($h['nein']) ? $fest[$h['nein']['kreis']] ?? null : null) ?? $fest[$h['kennung']] ?? null;
                if ($e === null) { $offen[] = $h; continue; }
                // „Geprüft“ gilt für genau diesen Stand: Kommt etwas dazu, steht die Frage wieder da. Steht hinter der Nummer jetzt jemand anderes (Geburtsdatum), gilt kein Vermerk mehr.
                [$inhalt, $wer] = explode(':', $e['inhalt'] ?? '') + ['', ''];
                if (($wer === '' || $werHier === '' || $wer === $werHier) && (!in_array($e['art'], ['geprueft', 'jahr'], true) || self::gleich($inhalt, $h, $e['art']))) $fertig[] = $h + ['erledigt' => ['art' => $e['art'], 'wer' => $e['wer'], 'zeit' => (int)$e['zeit']]]; else $offen[] = $h;
            }
            // „nach“ (Paket) und „neben“ (gerechnet): Schließen sich zwei Fragen aus, kommt die zweite erst, wenn die erste beantwortet ist; auf eine ausgelassene wartet sie nicht
            if ($folgt) { $da = array_column(array_filter($offen, static fn(array $h): bool => Auslassen::$auch || !Auslassen::frage($nr, $h)), 'kennung'); $offen = array_values(array_filter($offen, static fn(array $h): bool => !array_intersect([...$h['nach'] ?? [], ...$h['neben'] ?? []], $da))); }
            // Erst jetzt: Eine Frage, die auf die nach dem H gewartet hat, passt bei einem Vertretungspatienten auch nicht
            if ($offen && Auslassen::vertretung($nr)) $offen = array_values(array_filter($offen, static fn(array $h): bool => !Auslassen::sacheDerPraxis($h)));
            if (!$offen && !$fertig) return null;
            $alle = $offen; if ($offen && Auslassen::ist($nr)) { [$rest, $aus2] = Auslassen::fragen($nr, $offen); if (!Auslassen::$auch) $offen = $rest; }
            return ['nr' => $nr, 'wer' => $werHier, 'tag' => $tag, 'offen' => $offen, 'fertig' => $fertig, 'alle' => $alle, 'aus' => $aus2, 'hzv' => $hzv];
        };
        $erledigt = $vermerke(null); foreach ($leute as $n => $_) if (($x = $einer((string)$n, $erledigt[$n] ?? [])) !== null) $aus[$n] = $x;
        self::$neu[$q] = $neu; self::$einer[$q] = static fn(string $n): ?array => $einer($n, $vermerke($n)[$n] ?? []);
        return self::$treffer[$q] = $aus;
    }
    /** Was gerechnet ist, mit den Feldern aus dem Regelpaket; null = die Regel gibt es nicht mehr. @param array<string,mixed> $h @param array<string, array<string,mixed>> $regeln @return ?array<string,mixed> */
    private static function frage(array $h, array $regeln, string $hzv): ?array {
        if (str_starts_with($h['kennung'], 'neu-')) return ['noch_nie' => true] + $h;
        $regel = $regeln[$h['kennung']] ?? null; if ($regel === null) return null;
        $hzv = $h['fuer'] ?? $hzv; if (isset($regel['je_vertrag'][$hzv])) $regel = Regelwerk::fuerVertrag($regel, $hzv);
        $h['wo'] = Pruefliste::wo($regel['versorgung'], $hzv);
        return $h + array_intersect_key($regel, ['gruppe' => 1, 'art' => 1, 'bereich' => 1, 'wichtigkeit' => 1, 'frage' => 1, 'quelle' => 1, 'versorgung' => 1, 'nein' => 1, 'nach' => 1, 'tun' => 1]) + (Patientenhinweise::bietet($regel) && ($x = self::platz($regel, $hzv)) !== null ? ['platz' => $x] : []) + (isset($regel['teile']) ? ['teile' => true] : []);
    }
    /** Worüber die gefragte Ziffer liefe, für „bei uns nicht benutzt“; null = Vertrag nicht sicher bekannt. @return ?array{0:string, 1:string} Bereich, Vertrag */
    private static function platz(array $regel, string $hzv): ?array {
        if ($regel['versorgung'] !== 'hzv') return [$regel['versorgung'] === 'privat' ? 'goae' : 'ebm', ''];
        $v = $hzv !== '' ? $hzv : (count($regel['vertrag'] ?? []) === 1 ? (string)$regel['vertrag'][0] : ''); return $v === '' ? null : ['hzv', $v];
    }
    /**
     * Die Fragen eines Quartals zu allen Patienten in einem Paket, verschlüsselt neben dem Stand: Jeder Klick braucht sie, und viele einzeln aufzuschließen dauert. Gleiche Fragen stehen nur einmal da.
     * @param iterable<array-key, array<string,mixed>> $l Kennung → {nr, wer, tag, hzv, h} @return array{0:list<array<string,mixed>>, 1:array<array-key, array{0:string, 1:string, 2:string, 3:string, 4:list<int>}>} Fragen, Kennung → [Patientennummer, Prüfwert der Person, letzter Tag, Vertrag, Fragen]
     */
    private static function falten(iterable $l, string $q, array $alt = [[], []]): array {
        // $alt: das Paket von eben; darin sind nur die Patienten in $l neu (null = keine Fragen mehr). Heraus kommt dasselbe, als wären alle neu gefaltet
        $roh = $wo = $platz = $aus = []; $neu = is_array($l) ? $l : iterator_to_array($l); $da = []; foreach ($alt[0] as $i => $h) $da[$i] = (string)json_encode($h);
        $nimm = static function (string $x, array $h) use (&$roh, &$wo): int { if (!isset($wo[$x])) { $wo[$x] = count($roh); $roh[] = $h; } return $wo[$x]; };
        if ($alt[1]) { $alle = $neu + $alt[1]; ksort($alle, SORT_STRING); } else $alle = $neu;
        foreach ($alle as $n => $t) {
            if (!array_key_exists($n, $neu)) { $t[4] = array_map(static function (int $i) use (&$platz, $da, $alt, $nimm): int { return $platz[$i] ??= $nimm($da[$i], $alt[0][$i]); }, $t[4]); $aus[$n] = $t; continue; }
            if (!isset($t['h'][$q])) continue;
            $aus[$n] = [(string)$t['nr'], (string)($t['wer'] ?? ''), (string)$t['tag'], (string)($t['hzv'] ?? ''), array_map(static fn(array $h): int => $nimm((string)json_encode($h), $h), $t['h'][$q])];
        }
        return [$roh, $aus];
    }
    /** @param array<string, ?array{0:string, 1:?string, 2:string}> $pakete aus einpacken(), null = weg @param bool $ganz alle anderen löschen, außer $alle = false die „alle:“ */
    private static function ablegen(array $pakete, bool $ganz, bool $alle): void {
        $pdo = self::pdo(); $da = []; foreach ($pdo->query('SELECT name, pruef FROM paket ORDER BY name') as $z) $da[rtrim($z['name'], '+')] = $z['pruef'];      // der Nachtrag steht hinter seinem Paket: Es gilt sein Prüfwert
        $weg = $pdo->prepare("DELETE FROM paket WHERE name IN (?1, ?1 || '+')"); $rest = $pdo->prepare('DELETE FROM paket WHERE name = ?');
        foreach ($da as $n => $_) if (array_key_exists($n, $pakete) ? $pakete[$n] === null : $ganz && ($alle || !str_starts_with((string)$n, 'alle:'))) $weg->execute([$n]);
        $st = $pdo->prepare('INSERT OR REPLACE INTO paket(name, pruef, inhalt) VALUES(?, ?, ?)');
        foreach ($pakete as $n => $x) if ($x !== null && $x[1] !== null && ($x[2] !== '' || ($da[$n] ?? '') !== $x[0])) { if ($x[2] !== '+') $rest->execute([$n . '+']); $st->bindValue(1, $x[2] === '+' ? $n . '+' : $n); $st->bindValue(2, $x[0]); $st->bindValue(3, $x[1], \PDO::PARAM_LOB); $st->execute(); }
    }
    /** @param array<string, array<string,mixed>> $fragen Kennung → Inhalt von „treffer“ @param array<string, array<string,mixed>> $alle Paket → Kennung → gelieferte Angaben, schon verschlüsselt [Prüfwert, Inhalt] @param array<string,string> $termine */
    private static function schnueren(array $qs, array $fragen, array $alle, array $termine, string $s): void {
        foreach ($qs as $q) $alle["fragen:$q"] = self::einpacken("fragen:$q", self::falten($fragen, $q), $s);
        $alle['termine'] = self::einpacken('termine', $termine, $s);
        self::ablegen($alle, true, true);
    }
    private static function paketPruef(array $x, string $s): string { return substr(hash_hmac('sha256', (string)json_encode($x), $s), 0, 32); }
    /**
     * $vergleichen (alles ist neu gerechnet): mit dem, was noch daliegt. Ein Nachtrag gilt nur, wenn aus Paket und Nachtrag nachweislich genau $x herauskommt.
     * @return array{0:string, 1:?string, 2:string} Prüfwert, Inhalt (null = liegt genau so schon da), '' = ganzes Paket | '!' = ganzes Paket, auch wenn der Prüfwert stimmt | '+' = nur der Nachtrag
     */
    private static function einpacken(string $name, array $x, string $s, bool $vergleichen = false): array {
        $pruef = self::paketPruef($x, $s); $z = $vergleichen && !Merken::$aus ? self::paketZeilen($name) : []; $art = $z ? '!' : '';
        if (isset($z[$name])) try {
            $alt = $z[$name]; $nach = $z["$name+"] ?? null;
            if (($nach ?? $alt)['pruef'] === $pruef && !(self::$jemandWeg && $nach !== null)) { if (self::paketPruef(self::paketLesen($name, $z, $s), $s) === $pruef) return [$pruef, null, '']; }
            elseif (!self::$jemandWeg && strlen($alt['inhalt']) <= self::NACHTRAG_BIS) {
                $da = self::auf($alt['inhalt'], $s, "paket:$name"); $d = Unterschied::finden($da, $x); $b = self::zu([$d], $s, "paket:$name+$alt[pruef]");
                if (strlen($b) <= strlen($alt['inhalt']) * self::NACHTRAG && self::paketPruef(Unterschied::anwenden($da, (array)json_decode((string)json_encode($d), true)), $s) === $pruef) return [$pruef, $b, '+'];
            }
        } catch (\RuntimeException) { /* beschädigt: neu schreiben */ }
        return [$pruef, self::zu($x, $s, "paket:$name"), $art];
    }
    /** @return array<string, array{pruef:string, inhalt:string}> Paket und, wenn es ihn gibt, sein Nachtrag; eine Abfrage, damit beide zusammengehören */
    private static function paketZeilen(string $name): array { $st = self::pdo()->prepare("SELECT name, pruef, inhalt FROM paket WHERE name IN (?1, ?1 || '+') ORDER BY name"); $st->execute([$name]); return array_map(static fn(array $x): array => $x[0], $st->fetchAll(\PDO::FETCH_GROUP | \PDO::FETCH_ASSOC)); }
    /** Aufgeschlossen, mit Nachtrag. @param array<string, array{pruef:string, inhalt:string}> $z */
    private static function paketLesen(string $name, array $z, string $s): array {
        $x = self::auf($z[$name]['inhalt'] ?? throw new \RuntimeException('Paket fehlt.'), $s, "paket:$name"); $n = $z["$name+"] ?? null;
        return $n === null ? $x : Unterschied::anwenden($x, self::auf($n['inhalt'], $s, "paket:$name+" . $z[$name]['pruef'])[0]);
    }
    /** In welches Paket ein Patient gehört, hängt nur an seiner Kennung: Kommt jemand dazu, bleiben die anderen, wo sie sind. Im Mittel höchstens JE_PAKET, in der Reihenfolge der Kennungen */
    private static function paketName(string $kennung, int $zahl): string { $teile = 1; while ($zahl / $teile > self::JE_PAKET && $teile < 4096) $teile *= 2; return sprintf('alle:%04d', intdiv((int)hexdec(substr($kennung, 0, 4)) * $teile, 65536)); }
    /** @return \Generator<string, array<string,mixed>> Kennung → {nr, wer, tag, hzv, h: Quartal → Fragen} */
    private static function einzeln(string $s): \Generator { foreach (self::pdo()->query('SELECT kennung, treffer FROM patient WHERE treffer IS NOT NULL ORDER BY kennung') as $z) yield $z['kennung'] => self::auf($z['treffer'], $s, $z['kennung'] . '|t'); }
    /** Nach einem Update und nach dem Löschen der Termine: Pakete schnüren, ohne neu zu rechnen */
    public static function packen(\PraxisherzModul $k): void {
        if (!self::da()) return;
        $s = self::schluessel($k); $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try {
            $teil = $alle = $termine = [];
            $zahl = (int)$pdo->query('SELECT COUNT(*) FROM patient')->fetchColumn(); $wohin = '';
            foreach ($pdo->query('SELECT kennung, daten FROM patient ORDER BY kennung') as $z) {
                $p = self::auf($z['daten'], $s, $z['kennung']); $n = self::paketName($z['kennung'], $zahl); if ($teil && $n !== $wohin) { $alle[$wohin] = self::einpacken($wohin, $teil, $s); $teil = []; } $teil[$z['kennung']] = $p; $wohin = $n; if (isset($p['naechster_termin'])) $termine[$z['kennung']] = (string)$p['naechster_termin'];
            }
            if ($teil) $alle[$wohin] = self::einpacken($wohin, $teil, $s);
            self::schnueren(self::quartale(), iterator_to_array(self::einzeln($s)), $alle, $termine, $s); $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    /** Inhalt eines Pakets; null = zurzeit keins da */
    private static function paketInhalt(string $name, string $s): ?array {
        if (Merken::$aus) return null;
        $z = self::paketZeilen($name); return $z ? self::paketLesen($name, $z, $s) : null;
    }
    /** @return array{0:list<array<string,mixed>>, 1:array<array-key, array>} wie falten() */
    private static function fragen(string $q, string $s): array { return self::paketInhalt("fragen:$q", $s) ?? self::falten(self::einzeln($s), $q); }
    /** Gelieferter Tag des nächsten Termins. @return array<string,string> Kennung → Tag */
    public static function termine(\PraxisherzModul $k): array {
        $s = self::schluessel($k); $l = self::paketInhalt('termine', $s);
        if ($l === null) { $l = []; foreach (self::pdo()->query('SELECT kennung, daten FROM patient') as $z) if (($t = (string)(self::auf($z['daten'], $s, $z['kennung'])['naechster_termin'] ?? '')) !== '') $l[$z['kennung']] = $t; }
        return $l;
    }
    private static function vorJahr(): int { return (new \DateTimeImmutable('@' . Quartal::jetzt()))->modify(self::JAHR)->getTimestamp(); }
    /** „voll“ = auch die Ziffern, die hier nicht benutzt werden: Ein Vermerk gilt weiter, wenn jemand eine davon aus- oder einschaltet. Bei einer Frage mit mehreren Leistungen steht jede Ziffer für sich im Vermerk, damit er weiter gilt, wenn eine davon inzwischen eingetragen ist. */
    private static function inhalt(array $h, string $art = ''): string {
        if ($art === 'geprueft' && isset($h['teile'])) return 't' . implode('', array_map(self::kurz(...), [(string)json_encode($h['daten']), ...$h['ziffern']]));
        return substr(hash('sha256', (string)json_encode($art === 'jahr' ? [match ($h['nein']['nach']) { 'grund' => $h['grund'], 'vertrag' => $h['fuer'] ?? '', default => $h['voll'] ?? $h['ziffern'] }] : [$h['voll'] ?? $h['ziffern'], $h['daten']])), 0, 16);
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
    private static function block(string $name, array $l, string $s): void {
        $pruef = substr(hash_hmac('sha256', (string)json_encode($l), $s), 0, 32); if (str_starts_with(self::wert($name) ?? '', $pruef . ':')) return;
        self::setzen($name, $pruef . ':' . base64_encode(self::zu($l, $s, $name)));
    }
    /** @return array<string, array<string,mixed>> Kennung → Dmp::kurz mit w (Prüfwert der Person) */
    public static function dmp(\PraxisherzModul $k): array {
        if (!self::da()) return [];
        $s = self::schluessel($k); $w = explode(':', self::wert('dmp') ?? '', 2);
        if (isset($w[1])) return self::auf((string)base64_decode($w[1], true), $s, 'dmp');
        $aus = []; $ist = Dmp::ziffern(); foreach (self::jeder($k) as $n => $p) if ($x = Dmp::kurz($p, $ist)) $aus[$n] = $x;      // gleich nach einem Update, bis zum nächsten Rechnen
        return $aus;
    }
    /** Wer eine gesicherte Diagnose hat, die zu einem Behandlungsprogramm passt: nur Tatsachen, noch ohne Urteil. @return array<string, array<string,mixed>> Kennung → DmpKandidaten::kurz */
    public static function dmpKandidaten(\PraxisherzModul $k): array {
        if (!self::da()) return [];
        $s = self::schluessel($k); $w = explode(':', self::wert('dmpkand') ?? '', 2);
        if (isset($w[1])) return self::auf((string)base64_decode($w[1], true), $s, 'dmpkand');
        $aus = []; $progs = Regelwerk::dmpProgramme(Quartal::laufend()); foreach (self::jeder($k) as $n => $p) if ($x = DmpKandidaten::kurz($p, $progs)) $aus[$n] = $x;
        return $aus;
    }
    /** Kennungen, ohne nachzusehen, ob es sie gibt. @param list<string> $nummern @return array<string,string> Patientennummer → Kennung */
    public static function kennungen(\PraxisherzModul $k, array $nummern): array { if (!$nummern) return []; $s = self::da() ? self::schluessel($k) : DatenstelleStand::schluessel($k); $aus = []; foreach ($nummern as $n) $aus[$n] = self::kennung((string)$n, $s); return $aus; }
    /** Steht nur auf der Liste der Datenstelle: Kennung → Nummer. @return array<string,string> */
    private static function nurListe(\PraxisherzModul $k): array { return Merken::je('nurliste', static fn(): array => array_map(strval(...), array_flip(self::kennungen($k, array_map(strval(...), array_keys(DatenstelleStand::je($k))))))); }
    /** Für Einladen, Anrufen und Vermerke zum DMP: wie eins(), auch wer nur auf der Liste der Datenstelle steht. @return ?array<string,mixed> */
    public static function einsDmp(\PraxisherzModul $k, string $kennung): ?array { $p = self::da() ? self::eins($k, $kennung) : null; return $p ?? (isset(self::nurListe($k)[$kennung]) ? ['nr' => self::nurListe($k)[$kennung], 'faelle' => []] : null); }
    /** Wie zurNummer(), auch wer nur auf der Liste der Datenstelle steht */
    public static function zurNummerDmp(\PraxisherzModul $k, string $nummer): ?string { $n = self::da() ? self::zurNummer($k, $nummer) : null; $nummer = ltrim($nummer, '0'); return $n ?? (isset(DatenstelleStand::je($k)[$nummer]) ? self::kennungen($k, [$nummer])[$nummer] : null); }
    /** Ein Vermerk zum DMP hat sich geändert (DmpMerker): Die Frage danach kann jetzt wegfallen oder wiederkommen */
    public static function dmpGeaendert(): void { self::geaendert(); }
    /** Eigene Vermerke der Listen in derselben Tabelle wie „Geprüft“ und „Ausblenden“, Inhalt verschlüsselt. @param list<string> $regeln @return array<string, array<string, array<string,mixed>>> Kennung → Vermerk → Inhalt mit wer und zeit */
    public static function gemerkt(\PraxisherzModul $k, array $regeln, string $q): array {
        if (!self::da()) return [];
        $s = self::schluessel($k); $aus = []; $st = self::pdo()->prepare('SELECT * FROM erledigt WHERE regel IN (' . implode(',', array_fill(0, count($regeln), '?')) . ") AND (quartal = ? OR art = 'immer')"); $st->execute([...$regeln, $q]);
        foreach ($st as $z) $aus[$z['kennung']][$z['regel']] = ['wer' => $z['wer'], 'zeit' => (int)$z['zeit']] + self::auf((string)base64_decode($z['inhalt'], true), $s, $z['kennung'] . '|' . $z['regel']);
        return $aus;
    }
    public static function merken(\PraxisherzModul $k, string $kennung, string $regel, string $q, string $art, array $inhalt, string $wer): void {
        self::pdo()->prepare('INSERT INTO erledigt(kennung, regel, quartal, art, inhalt, wer, zeit) VALUES(?, ?, ?, ?, ?, ?, ?) ON CONFLICT(kennung, regel, quartal) DO UPDATE SET art = excluded.art, inhalt = excluded.inhalt, wer = excluded.wer, zeit = excluded.zeit')
            ->execute([$kennung, $regel, $q, $art, base64_encode(self::zu($inhalt, self::schluessel($k), $kennung . '|' . $regel)), $wer, Quartal::jetzt()]);
        self::vermerkt($kennung);
    }
    /** Derselbe Vermerk für viele auf einmal. @param array<string, array<string,mixed>> $inhalte Kennung → Inhalt */
    public static function alleMerken(\PraxisherzModul $k, array $inhalte, string $regel, string $q, string $art, string $wer): void {
        $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try { foreach ($inhalte as $n => $x) self::merken($k, (string)$n, $regel, $q, $art, $x, $wer); $pdo->exec('COMMIT'); } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }
    /** Einen Vermerk lesen und ändern, ohne dass ein anderer Klick dazwischenkommt */
    public static function gesperrt(callable $tun): mixed {
        $pdo = self::pdo(); $pdo->exec('BEGIN IMMEDIATE');
        try { $r = $tun(); $pdo->exec('COMMIT'); return $r; } catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\PDOException) { /* schon zurück */ } throw $e; }
    }
    public static function vergessen(string $kennung, string $regel): void { self::pdo()->prepare('DELETE FROM erledigt WHERE kennung = ? AND regel = ?')->execute([$kennung, $regel]); self::vermerkt($kennung); }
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
            $pdo->exec("DELETE FROM stand WHERE name IN ('dmp', 'dmpkand'); DELETE FROM paket");      // auch wenn zurzeit niemand einen Termin hat: Unter einem Nachtrag kann ein früherer stehen
            self::setzen('lieferung', (string)json_encode(['termine' => false] + (array)self::stand(), JSON_THROW_ON_ERROR));
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        self::packen($k);
    }
    /** Alle Patienten nacheinander (Suchen und Listen), ohne Verstorbene. @return \Generator<string, array<string,mixed>> */
    public static function jeder(\PraxisherzModul $k): \Generator {
        $s = self::schluessel($k); $weg = self::verstorben();
        foreach (self::geliefert($s) as $n => $p) if (!isset($weg[(string)$p['nr']])) yield $n => self::mitBogen($k, $p);
    }
    /** @return \Generator<string, array<string,mixed>> Kennung → gelieferte Angaben, nach Kennung geordnet */
    private static function geliefert(string $s): \Generator {
        $da = false;
        // Eine einzige Abfrage, ganz gelesen (noch verschlüsselt): So passen alle Pakete zusammen, auch wenn gerade eine Lieferung kommt, und eine lange Zählung hält kein „Geprüft“ auf
        if (!Merken::$aus && !self::$lieferung) {
            $l = []; foreach (self::pdo()->query("SELECT name, pruef, inhalt FROM paket WHERE name >= 'alle:' AND name < 'alle;' ORDER BY name")->fetchAll() as $z) $l[rtrim($z['name'], '+')][$z['name']] = $z;
            foreach ($l as $name => $z) { $da = true; foreach (self::paketLesen((string)$name, $z, $s) as $n => $p) yield (string)$n => $p; }
        }
        if (!$da) foreach (self::pdo()->query('SELECT kennung, daten FROM patient ORDER BY kennung') as $z) yield $z['kennung'] => self::auf($z['daten'], $s, $z['kennung']);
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
        if ($regel === Dmp::FRAGE && $art === 'immer') { DmpMerker::aendern($k, (string)$t['nr'], static fn(array $d): array => ['nein' => [DmpMerker::ALLE => ['wer' => mb_substr($wer, 0, 80), 'zeit' => Quartal::jetzt(), 'wieder' => '']] + $d['nein']] + $d); return; }      // gilt dann auch auf der Seite „DMP“ und bleibt beim Löschen der Hinweise
        self::pdo()->prepare('INSERT INTO erledigt(kennung, regel, quartal, art, inhalt, wer, zeit) VALUES(?, ?, ?, ?, ?, ?, ?) ON CONFLICT(kennung, regel, quartal) DO UPDATE SET art = excluded.art, inhalt = excluded.inhalt, wer = excluded.wer, zeit = excluded.zeit')
            ->execute([$kennung, $art === 'jahr' ? $h['nein']['kreis'] : $regel, $q, $art, self::inhalt($h, $art) . ':' . $t['wer'], $wer, Quartal::jetzt()]);
        self::vermerkt($kennung);
    }
    public static function wieder(string $kennung, string $regel, string $q): void {
        $kreis = array_column(self::paket($q)['regeln'] ?? [], null, 'kennung')[$regel]['nein']['kreis'] ?? $regel;
        self::pdo()->prepare("DELETE FROM erledigt WHERE kennung = ? AND ((regel = ? AND (quartal = ? OR art = 'immer')) OR (regel = ? AND art = 'jahr'))")->execute([$kennung, $regel, $q, $kreis]); self::vermerkt($kennung);
    }

    // ---- Pflege (einmal am Tag, systemd/praxisherz-auswertung-pflege.timer)
    /** @return string Was geschah, ohne Angaben zu Patienten; '' = nichts */
    public static function pflege(\PraxisherzModul $k): string {
        HinweisEmpfang::aufraeumen(); Bogenangaben::pflege($k); DatenstelleStand::pflege($k);
        $liste = array_map(strval(...), array_keys(DatenstelleStand::je($k)));
        if (!self::da()) { Bogenangaben::holen($k); DmpMerker::pflege($k, $liste); if (is_file(self::marke()) && !DmpMerker::da() && !Bogenangaben::da() && !DatenstelleStand::da()) unlink(self::marke()); return ''; }
        $s = self::stand();
        if ($s === null || self::tage($s) >= self::TAGE) { self::loeschen(); return 'Hinweise je Patient gelöscht: seit ' . self::TAGE . ' Tagen keine neue Lieferung.'; }
        self::pdo()->prepare("DELETE FROM erledigt WHERE art <> 'immer' AND quartal < CASE art WHEN 'jahr' THEN ? ELSE ? END")->execute([Quartal::minus(Quartal::laufend(), 5), Quartal::minus(Quartal::laufend(), 1)]);
        self::rechnen($k);
        DmpMerker::pflege($k, [...array_column(self::dmp($k), 'nr'), ...$liste]); DmpMerker::wieT2med($k);
        return '';
    }
}
