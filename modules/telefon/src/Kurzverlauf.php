<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Kurzer Verlauf, der bleibt (Übersicht des Patienten, Wahl des Nutzers 22.12.2026): Erledigte Anliegen löscht das Modul nach ihrer Frist, die Anrufer des
 * Tages am nächsten Praxistag. Hier bleibt je sicher zugeordnetem Patienten nur eine Zeile: Zeit, Art, Ergebnis und wer es erledigt hat – ohne Ton, Text,
 * Kommentar und Rufnummer. Der Patient steht nicht mit Namen oder Nummer da, sondern unter einem Prüfwert (HMAC, Schlüssel verschlüsselt abgelegt), die
 * Zeile selbst ist verschlüsselt. Hier lässt er sich nur ausschalten, das löscht alles; die Frist „kurzverlauf“ steht in der Basis. Wird ein Patient im Verzeichnis gelöscht, räumt die
 * tägliche Pflege seine Zeilen weg. Datei: <daten>/kurzverlauf.sqlite.
 */
final class Kurzverlauf {
    /** Früher hier gewählte Monate; 0 war und ist „aus“, nie „unbegrenzt“. */
    private const FRUEHER = [3, 6, 12, 24];
    /** Ab diesem Alter schreibt der Dienst die Zeile eines erledigten Anliegens – vor dem Löschen, das frühestens nach 7 Tagen kommt (fristen.json, „erledigt“). */
    private const AB = 5 * 86400;
    private const ZWECK = 'kurzverlauf';
    private static ?\PDO $db = null;
    private static string $dbDatei = '';

    private static function datei(): string { return Anlage::$data . '/kurzverlauf.sqlite'; }

    // ---- Einstellung ------------------------------------------------------------------------------------------------
    private static function einstellung(): array {
        $d = json_decode((string)@file_get_contents(Anlage::$data . '/kurzverlauf.json'), true);
        return is_array($d) ? $d : [];
    }

    public static function an(): bool { return (self::einstellung()['monate'] ?? null) !== 0; }

    /** Früher im Modul gewählte Monate, gilt weiter, bis die Basis einen Wert hat; null = nie gewählt. Auch nach Aus- und wieder Einschalten. */
    public static function bisher(): ?int {
        $d = self::einstellung();
        $m = ($d['monate'] ?? null) === 0 ? ($d['vorher'] ?? null) : ($d['monate'] ?? null);
        return in_array($m, self::FRUEHER, true) ? $m : null;
    }

    public static function schalten(bool $an): void {
        Anlage::gesperrt('kurzverlauf', static function () use ($an): void {
            if ($an === self::an()) return;
            $m = self::bisher();
            Anlage::atomar(Anlage::$data . '/kurzverlauf.json', (string)json_encode($an ? ($m === null ? (object)[] : ['monate' => $m]) : ['monate' => 0] + ($m === null ? [] : ['vorher' => $m])), 0600);
            if (!$an) self::alleLoeschen();
        });
    }

    private static function alleLoeschen(): void {
        self::$db = null;
        foreach ([self::datei(), self::datei() . '-journal'] as $f) if (is_file($f)) @unlink($f);
    }

    // ---- Schlüssel und Prüfwerte ------------------------------------------------------------------------------------
    /** @var array<string, string> Schlüssel je Datenordner (nur dieser Aufruf) */
    private static array $key = [];
    private static function key(\PraxisherzModul $k): string {
        $datei = Anlage::$data . '/kurzverlauf.key';
        return self::$key[$datei] ??= Anlage::gesperrt('kurzverlaufkey', static function () use ($k, $datei): string {
            if (is_file($datei)) try { return $k->entschluesseln(trim((string)file_get_contents($datei)), self::ZWECK); } catch (\RuntimeException) { /* anderer Schlüssel (Wiederherstellung): neu beginnen */ }
            $neu = random_bytes(32);
            Anlage::atomar($datei, $k->verschluesseln($neu, self::ZWECK), 0600);
            return $neu;
        });
    }

    private static function hmac(\PraxisherzModul $k, string $text): string { return substr(hash_hmac('sha256', $text, self::key($k)), 0, 32); }

    /** [Prüfwert der Patientennummer, Prüfwert aus Namensteilen und Geburtsdatum]; '' = nicht bekannt. $p wie PraxisherzKarte. @return array{0:string,1:string} */
    public static function pruefwerte(\PraxisherzModul $k, array $p): array {
        \PraxisherzPatienten::verzeichnis();
        $v = 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($v, false)) return ['', ''];
        $a = $v::angaben($p);
        $t = $v::namensTeile($a['vorname'], $a['nachname']);
        return [$a['nummer'] !== '' ? self::hmac($k, 'n:' . $a['nummer']) : '',
            $a['geburtsdatum'] !== '' && count($t) > 1 && !($p['nur_nummer'] ?? false) ? self::hmac($k, 'g:' . $a['geburtsdatum'] . '|' . implode('|', $t)) : ''];
    }

    /**
     * Prüfwerte „Geburtsdatum|Name“ zu einer Zeile. Patientennummern werden berichtigt und dann anders vergeben; die Zeile gilt dann nicht mehr. Eine
     * Heirat oder ein berichtigtes Geburtsdatum ändert nur einen der beiden Werte – dann bleibt es derselbe Patient.
     */
    private static function person(\PraxisherzModul $k, array $p): string {
        \PraxisherzPatienten::verzeichnis();
        $v = 'Praxisherz\\Core\\Verzeichnis';
        if (!class_exists($v, false)) return '|';
        $a = $v::angaben($p);
        $t = $v::namensTeile($a['vorname'], $a['nachname']);
        return ($a['geburtsdatum'] !== '' ? self::hmac($k, 'd:' . $a['geburtsdatum']) : '') . '|' . ($t ? self::hmac($k, 'w:' . implode('|', $t)) : '');
    }

    /** Andere Person hinter derselben Nummer? Nur, wenn sich etwas vergleichen lässt und nichts davon gleich ist. */
    private static function anders(string $a, string $b): bool {
        $gleich = $verglichen = 0;
        foreach (array_map(null, explode('|', $a), explode('|', $b)) as [$x, $y]) if ((string)$x !== '' && (string)$y !== '') { $verglichen++; if ($x === $y) $gleich++; }
        return $verglichen > 0 && $gleich === 0;
    }

    // ---- Schreiben und lesen ----------------------------------------------------------------------------------------
    private static function db(bool $anlegen): ?\PDO {
        if (self::$db !== null && self::$dbDatei === self::datei() && is_file(self::datei())) return self::$db;
        if (!$anlegen && !is_file(self::datei())) return null;
        $neu = !is_file(self::datei());
        $db = new \PDO('sqlite:' . self::datei(), null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        if ($neu) @chmod(self::datei(), 0600);
        $db->exec('PRAGMA busy_timeout = 5000; PRAGMA secure_delete = ON');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 1) {
            // patient '' = gesehen, aber keinem Patienten sicher zuzuordnen (wird erst nach einer Stunde wieder gelesen); person = person(); von = wem das
            // Anliegen beim Schreiben gehörte (PatientIndex) – ändert sich das, wird die Zeile neu geschrieben
            // Schreibsperre zuerst: Legen zwei Anfragen die Datei zugleich an, wartet die zweite (ohne die Sperre bricht SQLite sofort ab)
            $db->exec('BEGIN IMMEDIATE; CREATE TABLE IF NOT EXISTS kurz (quelle TEXT PRIMARY KEY, patient TEXT NOT NULL, zeit INTEGER NOT NULL, daten TEXT NOT NULL, person TEXT NOT NULL, von TEXT NOT NULL) WITHOUT ROWID;
                CREATE INDEX IF NOT EXISTS kurz_patient ON kurz(patient, zeit); CREATE INDEX IF NOT EXISTS kurz_zeit ON kurz(zeit);
                CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL); PRAGMA user_version = 1; COMMIT');
        }
        self::$dbDatei = self::datei();
        return self::$db = $db;
    }

    /**
     * Eine Zeile merken; dieselbe Quelle („v:<Anliegen>“, „a:<Anruf>“, „s:<Auftrag>“) steht nur einmal. $wer = Angaben zur Person: gemerkt wird nur bei
     * sicherer Zuordnung (PraxisherzKarte::patient – nie, wenn es zwei Patienten mit diesen Angaben gibt) und nur zu jemandem, der im Verzeichnis steht.
     * $daten: art und je nach Art titel, stand, wer. $von = Kennzeichen der Zuordnung (lauf).
     */
    public static function merken(\PraxisherzModul $k, string $quelle, array $wer, int $zeit, array $daten, string $von = ''): void {
        if (!self::an()) return;
        $p = $wer ? \PraxisherzKarte::patient($wer) : null;
        if ($p !== null && self::bereit() && !self::imVerzeichnis($p)) $p = null;       // gelöscht: Die Pflege hätte die Zeile sonst jede Nacht wieder
        [$n, $g] = $p !== null ? self::pruefwerte($k, $p) : ['', ''];
        $person = $p !== null ? self::person($k, $p) : '|';
        Anlage::gesperrt('kurzverlauf', static function () use ($k, $quelle, $n, $g, $zeit, $daten, $person, $von): void {
            if (!self::an()) return;           // inzwischen ausgeschaltet
            $patient = $n !== '' ? $n : $g;
            self::db(true)?->prepare('INSERT OR REPLACE INTO kurz (quelle, patient, zeit, daten, person, von) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([self::hmac($k, $quelle), $patient, $zeit, $patient === '' ? '' : $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), self::ZWECK), $person, $von]);
        });
    }

    /** Lässt sich das Verzeichnis gerade lesen? Kurz nach einem Update der Basis noch nicht – dann wird nichts zugeordnet. */
    private static function bereit(): bool {
        $v = \PraxisherzPatienten::verzeichnis();
        try { return $v !== null && $v::allePatienten() !== null; } catch (\PDOException) { return false; }
    }

    private static function imVerzeichnis(array $p): bool {
        $v = \PraxisherzPatienten::verzeichnis();
        return $v !== null && $v::sicher($p) !== null;
    }

    /** SMS ohne Anliegen (Patientenkarte, Seite „SMS“): nur dass und wann. Scheitert das Merken, ist die SMS trotzdem unterwegs. */
    public static function sms(\PraxisherzModul $k, string $job, array $wer, int $zeit): void {
        try { self::merken($k, 's:' . $job, $wer, $zeit, ['art' => 'sms']); } catch (\Throwable $x) { error_log('telefon: Kurzverlauf: ' . get_class($x)); }
    }

    /** Zeilen zu diesen Quellen wieder vergessen (zurückgenommene SMS, wieder geöffnetes Anliegen). @param list<string> $quellen */
    public static function vergessen(\PraxisherzModul $k, array $quellen): void {
        if (!$quellen || !is_file(self::datei())) return;
        Anlage::gesperrt('kurzverlauf', static function () use ($k, $quellen): void {
            $st = self::db(false)?->prepare('DELETE FROM kurz WHERE quelle = ?');
            foreach ($quellen as $q) $st?->execute([self::hmac($k, $q)]);
        });
    }

    /** Gemerkte Zeilen eines Patienten, neueste zuerst; $ohne = Quellen, die die Übersicht schon mit Link nennt. @return list<array{zeit:int, daten:array}> */
    public static function liste(\PraxisherzModul $k, array $patient, array $ohne = [], int $max = 60, ?int $jetzt = null): array {
        if (!self::an() || !is_file(self::datei())) return [];
        $w = array_values(array_filter(self::pruefwerte($k, $patient)));
        if (!$w) return [];
        $ohne = array_flip(array_map(static fn($q) => self::hmac($k, $q), $ohne));
        $st = self::db(false)->prepare('SELECT quelle, zeit, daten, person FROM kurz WHERE patient IN (' . implode(',', array_fill(0, count($w), '?')) . ') AND zeit >= CAST(? AS INTEGER) ORDER BY zeit DESC');
        $st->execute([...$w, self::grenze($jetzt ?? time()) ?? 0]);
        $ich = self::person($k, $patient);
        $out = [];
        foreach ($st as $z) {
            if (count($out) >= $max) break;
            if (isset($ohne[$z['quelle']]) || self::anders((string)$z['person'], $ich)) continue;
            try { $d = json_decode($k->entschluesseln((string)$z['daten'], self::ZWECK), true); } catch (\RuntimeException) { continue; }
            if (is_array($d)) $out[] = ['zeit' => (int)$z['zeit'], 'daten' => $d];
        }
        return $out;
    }

    // ---- Dienst und Pflege ------------------------------------------------------------------------------------------
    /** Zeitpunkt, vor dem gelöscht wird; null = nichts löschen (unbegrenzt, oder die Fristen der Basis fehlen oder ruhen). */
    private static function grenze(int $jetzt): ?int {
        if (!self::einstellung() && trim((string)@file_get_contents(Anlage::$data . '/kurzverlauf.json')) !== '{}' && is_file(Anlage::$data . '/kurzverlauf.json')) return null;       // die frühere Wahl ist unlesbar: nichts löschen
        return tf_modul()->fristen()->grenze('kurzverlauf', self::bisher(), $jetzt);
    }

    /** Was der Frist unterliegt, je Tag [früheste Zeit, Bytes, Anzahl]. */
    public static function posten(): iterable {
        return self::db(false)?->query("SELECT MIN(zeit), SUM(150 + LENGTH(daten) + LENGTH(person) + LENGTH(von)), COUNT(*) FROM kurz WHERE patient <> '' GROUP BY zeit / 86400", \PDO::FETCH_NUM) ?? [];
    }

    private static function kuerzen(int $jetzt): void {
        $db = self::db(false);
        $db?->prepare("DELETE FROM kurz WHERE patient = '' AND zeit < CAST(? AS INTEGER)")->execute([$jetzt - 30 * 86400]);      // nur der Vermerk „niemand gefunden“, ohne Angaben
        if (($g = self::grenze($jetzt)) !== null) $db?->prepare('DELETE FROM kurz WHERE zeit < CAST(? AS INTEGER)')->execute([$g]);
    }

    /** Jede Minute (Dienst praxisherz-telefon-anrufliste): erledigte Anliegen vor dem Löschen festhalten, einmal am Tag aufräumen. Wirft nie. */
    public static function lauf(\PraxisherzModul $k, ?int $jetzt = null): void {
        $jetzt ??= time();
        try {
            $index = PatientIndex::pflegen($k);
            if (!self::an()) { if (is_file(self::datei())) Anlage::gesperrt('kurzverlauf', static fn() => self::alleLoeschen()); return; }
            $da = [];
            if (($db = self::db(false)) !== null) {
                $da = $db->query('SELECT quelle, patient, zeit, von FROM kurz')->fetchAll(\PDO::FETCH_UNIQUE);      // alle: Erledigtes kann beliebig lange liegen
                // Wieder geöffnet oder gelöscht: Die Zeile gilt nicht mehr
                self::vergessen($k, $da ? array_values(array_filter(array_map(static fn($id) => 'v:' . $id, [...array_keys(Vorgaenge::dateien('offen')), ...array_keys(Vorgaenge::dateien('papierkorb'))]), static fn($q) => isset($da[self::hmac($k, $q)]))) : []);
            }
            // Ohne lesbares Verzeichnis lässt sich niemand zuordnen: in der nächsten Minute wieder
            $grenze = self::grenze($jetzt);
            if (self::bereit()) foreach (array_keys(Vorgaenge::dateien('erledigt')) as $id) {
                $id = (string)$id;
                $seit = Vorgaenge::seitErledigt($id);
                if ($seit > $jetzt - self::AB || ($grenze !== null && $seit < $grenze)) continue;       // älter als der Verlauf selbst: Die Zeile fiele gleich wieder weg
                // Schon geschrieben und noch derselbe Patient? Nach einer berichtigten Wahl neu, bei „niemand gefunden“ nach einer Stunde noch einmal, je älter, desto seltener
                $pause = min(20 * 86400, max(3600, intdiv($jetzt - $seit - self::AB, 10)));
                $von = ($index[$id][1] ?? '') ?: ($index[$id][2] ?? '');
                $z = $da[self::hmac($k, 'v:' . $id)] ?? null;
                if ($z !== null && $z['von'] === $von && ($z['patient'] !== '' || (int)$z['zeit'] > $jetzt - $pause)) continue;
                $v = Vorgaenge::eins($k, $id);
                if ($v === null) continue;
                $sms = array_filter((array)(Vorgaenge::smsListe()[$id] ?? []), static fn($s): bool => is_array($s) && is_string($s['job'] ?? null));
                $wer = isset($v['fehler']) || $v['typ'] === 'aufgelegt' ? [] : PatientIndex::wer($k, $v);
                $p = $wer ? \PraxisherzKarte::patient($wer) : null;
                if ($p === null || !self::imVerzeichnis($p)) {           // Zeit = jetzt, damit es nicht jede Minute neu gelesen wird
                    self::merken($k, 'v:' . $id, [], $jetzt, [], $von);
                    self::vergessen($k, array_map(static fn($s) => 's:' . $s['job'], $sms));
                    continue;
                }
                self::merken($k, 'v:' . $id, $wer, Uebersicht::erledigtZeit($v), Uebersicht::kurz($v), $von);
                foreach ($sms as $s) self::merken($k, 's:' . $s['job'], $wer, (int)($s['zeit'] ?? 0), ['art' => 'sms']);
            }
            $db = self::db(false);
            if ($db !== null && $db->query("SELECT v FROM meta WHERE k = 'pflege'")->fetchColumn() !== date('Y-m-d', $jetzt)) self::pflege($k, $jetzt);
        } catch (\Throwable $e) {
            error_log('telefon: Kurzverlauf: ' . get_class($e));
        }
    }

    /** Abgelaufenes und Zeilen von Patienten löschen, die es im Verzeichnis nicht mehr gibt. Ist das Verzeichnis gerade nicht lesbar, bleibt alles stehen. */
    public static function pflege(\PraxisherzModul $k, ?int $jetzt = null): void {
        $jetzt ??= time();
        if (!is_file(self::datei())) return;
        $da = [];                                       // Prüfwert → person() → true: was am Ende übrig ist, gehört niemandem mehr
        foreach (self::db(false)->query("SELECT DISTINCT patient, person FROM kurz WHERE patient <> ''") as $z) $da[$z['patient']][$z['person']] = true;
        $v = \PraxisherzPatienten::verzeichnis();
        $alle = $da && $v ? $v::allePatienten() : null;
        if ($alle !== null) foreach ($alle as $p) {
            $p = ['nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburtsdatum' => $p['geburt']];
            foreach (self::pruefwerte($k, $p) as $w) if (isset($da[$w])) {
                $ich = self::person($k, $p);
                $da[$w] = array_filter($da[$w], static fn($x) => self::anders((string)$x, $ich), ARRAY_FILTER_USE_KEY);
                if (!$da[$w]) unset($da[$w]);
            }
            if (!$da) break;
        }
        Anlage::gesperrt('kurzverlauf', static function () use ($jetzt, $da, $alle): void {
            $db = self::db(false);
            if ($db === null) return;
            $db->beginTransaction();
            self::kuerzen($jetzt);
            if ($alle !== null) { $st = $db->prepare('DELETE FROM kurz WHERE patient = ? AND person = ?'); foreach ($da as $w => $l) foreach (array_keys($l) as $x) $st->execute([(string)$w, (string)$x]); }
            $db->prepare("INSERT OR REPLACE INTO meta (k, v) VALUES ('pflege', ?)")->execute([date('Y-m-d', $jetzt)]);
            $db->commit();
        });
    }
}
