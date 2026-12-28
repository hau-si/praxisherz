<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Welche Patienten der Abgleich mit der Datensicherung mitbringt (VerzeichnisAbgleich): alle oder nur mit mindestens einer Abrechnungsziffer, auf Wunsch seit einem Tag und nur von bestimmten
 * Ärzten. Ausgelassen wird schon auf dem T2med-Server; hier kommen nur Zahlen an. Wer deshalb nicht mehr mitkommt, bleibt im Verzeichnis, bis ihn jemand mit altEntfernen() entfernt.
 * Dafür liegt eine verschlüsselte Liste (Kennung => Patientennummer) im Ordner „abgleich“.
 */
final class Patientenauswahl {
    private const KEY = 'verzeichnis.sicherung.auswahl';
    private const KEY_LISTE = 'verzeichnis.sicherung.kuerzel';
    private const ZWECK = 'verzeichnis-altpatienten';
    /** Leistungen ohne Arzt oder mit einem Kürzel, das keines ist */
    public const OHNE = '-';
    /** Angaben, die der Abgleich selbst einträgt; daran hängt nichts von Hand. */
    private const AUS_T2MED = ['rid', 'hzv_stand', 'hzv_quartal', 'hzv_name', 'hzv_quelle', 'chronisch', 'wer', 'zeit'];

    public function __construct(private Database $db, private Secrets $geheim) {}

    private function lesen(string $k): array { $d = json_decode((string)$this->db->setting($k), true); return is_array($d) ? $d : []; }
    private function schreiben(string $k, array $w): void { $neu = $w === [] ? '' : (string)json_encode($w, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); if ((string)$this->db->setting($k) !== $neu) $this->db->store($k, $neu); }

    /** Ab Werk alle. holen = beim nächsten Lesen die Kürzel mitbringen; liste = zuletzt gezählte Kürzel. @return array{an:bool, seit:string, aerzte:list<string>, holen:bool, liste:list<array{a:string, n:int}>, zeit:int} */
    public function stand(): array {
        $w = $this->lesen(self::KEY); $l = $this->lesen(self::KEY_LISTE);
        return ['an' => ($w['an'] ?? false) === true, 'seit' => (string)($w['seit'] ?? ''), 'aerzte' => array_values((array)($w['aerzte'] ?? [])), 'holen' => ($w['holen'] ?? false) === true, 'liste' => array_values((array)($l['liste'] ?? [])), 'zeit' => (int)($l['zeit'] ?? 0)];
    }

    private function merken(bool $an, string $seit, array $aerzte, bool $holen): void {
        $this->schreiben(self::KEY, $an || $holen ? ['an' => $an, 'seit' => $seit, 'aerzte' => $aerzte, 'holen' => $holen] : []);
    }

    /** @param list<mixed> $aerzte Kürzel aus der Liste; leer = alle @return bool geändert */
    public function setzen(bool $an, string $seit, array $aerzte): bool {
        $alt = $this->stand();
        if (!$an) { $seit = ''; $aerzte = []; }
        if ($seit !== '') {
            if (!preg_match('/^(19|20)\d\d-\d\d-\d\d$/D', $seit) || !checkdate((int)substr($seit, 5, 2), (int)substr($seit, 8, 2), (int)substr($seit, 0, 4))) throw new \InvalidArgumentException('Bitte ein gültiges Datum eintragen oder das Feld leer lassen.');
            if ($seit > Zeiten::heute()) throw new \InvalidArgumentException('Das Datum liegt in der Zukunft. Dann bliebe fast niemand übrig.');
        }
        $bekannt = [...array_column($alt['liste'], 'a'), ...$alt['aerzte']];
        foreach ($aerzte as $k) if (!is_string($k) || !in_array($k, $bekannt, true)) throw new \InvalidArgumentException('Die Liste der Ärzte ist nicht mehr aktuell. Bitte noch einmal wählen.');
        $aerzte = array_values(array_unique($aerzte)); sort($aerzte, SORT_STRING);
        if (count($aerzte) > 100) throw new \InvalidArgumentException('Bitte höchstens 100 Ärzte wählen.');
        if ([$an, $seit, $aerzte] === [$alt['an'], $alt['seit'], $alt['aerzte']]) return false;
        $this->merken($an, $seit, $aerzte, $alt['holen']);
        self::altWeg();          // gehört zur früheren Wahl
        return true;
    }

    public function listeHolen(): void { $s = $this->stand(); $this->merken($s['an'], $s['seit'], $s['aerzte'], true); }
    public function listeWeg(): void { $s = $this->stand(); $this->merken($s['an'], $s['seit'], $s['aerzte'], false); $this->schreiben(self::KEY_LISTE, []); }

    /** Kürzel aus der Lieferung, nur wenn danach gefragt war. Ein gewähltes unter fünf Patienten bleibt mit n = 0 stehen, sonst könnte es niemand abwählen. @param list<array{a:string, n:int}> $neu */
    public function listeMerken(array $neu): void {
        $s = $this->stand(); if (!$s['holen']) return;
        $da = array_column($neu, 'a');
        foreach ($s['aerzte'] as $a) if (!in_array($a, $da, true)) $neu[] = ['a' => $a, 'n' => 0];
        $this->schreiben(self::KEY_LISTE, ['zeit' => time(), 'liste' => $neu]);
        $this->merken($s['an'], $s['seit'], $s['aerzte'], false);
    }

    /** Zusatz zum Weg des Agents; null = er liest wie bisher alle. */
    public function fuerAgent(): ?array {
        $s = $this->stand();
        return $s['an'] || $s['holen'] ? ['an' => $s['an'], 'seit' => $s['seit'], 'aerzte' => $s['aerzte'], 'liste' => $s['holen']] : null;
    }

    /** Ist die Lieferung nach genau der jetzigen Wahl entstanden? */
    public function passt(?array $lieferung): bool {
        $s = $this->stand();
        return $s['an'] ? $lieferung !== null && $lieferung['seit'] === $s['seit'] && $lieferung['aerzte'] === $s['aerzte'] : $lieferung === null;
    }

    /** Merkmal der Wahl, '' = alle */
    public function kennung(): string { $s = $this->stand(); return $s['an'] ? substr(hash('sha256', $s['seit'] . '|' . implode(',', $s['aerzte'])), 0, 16) : ''; }

    public static function arztText(string $k): string { return $k === self::OHNE ? 'ohne gültiges Kürzel' : $k; }

    /** „seit 01.01.2024 von AB, CD“ */
    public function text(): string {
        $s = $this->stand();
        return 'mit mindestens einer Abrechnungsziffer' . ($s['seit'] !== '' ? ' seit ' . Zeiten::lang($s['seit']) : '') . ($s['aerzte'] ? ' von ' . implode(', ', array_map(self::arztText(...), $s['aerzte'])) : '');
    }

    // ---- Altpatienten ----------------------------------------------------------------------------------------------------------

    private static function datei(): string { return Verzeichnis::$ordner . '/abgleich/altpatienten'; }
    public static function altWeg(): void { if (is_file(self::datei())) @unlink(self::datei()); }

    /** @return array<int,string> rid => Patientennummer */
    private function alt(): array {
        if (!is_file(self::datei())) return [];
        try { $d = json_decode($this->geheim->decrypt((string)@file_get_contents(self::datei()), self::ZWECK), true); } catch (\Throwable) { return []; }
        return is_array($d) && ($d['wahl'] ?? '') === $this->kennung() && $this->stand()['an'] ? array_map(strval(...), (array)$d['alt']) : [];
    }

    /** Nach jedem Übernehmen; geschrieben wird nur bei einer Änderung. @param array<int,string> $alt */
    public function altMerken(array $alt): void {
        if (!$this->stand()['an'] || $alt === []) { self::altWeg(); return; }
        ksort($alt);
        if ($alt === $this->alt()) return;
        $t = $this->geheim->encrypt((string)json_encode(['wahl' => $this->kennung(), 'alt' => (object)$alt], JSON_THROW_ON_ERROR), self::ZWECK);
        $f = self::datei(); $tmp = "$f.neu"; $u = umask(0077);
        try { if (@file_put_contents($tmp, $t) !== strlen($t) || !@rename($tmp, $f)) { @unlink($tmp); throw new \RuntimeException('Die Liste der Altpatienten lässt sich nicht speichern.'); } } finally { umask($u); }
    }

    /** @return array{alle:int, frei:list<int>} frei = ohne etwas, das jemand in Praxisherz eingetragen hat oder das hier an ihnen hängt */
    private function pruefen(): array {
        $alt = $this->alt();
        if (!$alt) return ['alle' => 0, 'frei' => []];
        $da = Verzeichnis::altDa($alt);
        return ['alle' => count($da['alle']), 'frei' => array_values(array_diff($da['frei'], $this->gebraucht($alt)))];
    }

    /** Zahlen für die Seite; null = eine Datei war nicht lesbar, dann wird auch nichts entfernt. @return array{alle:int, frei:int}|null */
    public function altZahlen(): ?array { try { $p = $this->pruefen(); return ['alle' => $p['alle'], 'frei' => count($p['frei'])]; } catch (\PDOException) { return null; } }

    /**
     * Kennungen, an denen in den Datenbanken der Basis etwas hängt: Recall, Hausbesuche, Rückrufliste und was künftig dazukommt. Gesucht wird in jeder Tabelle mit einer Spalte „rid“, damit eine neue nicht vergessen wird.
     * @param array<int,string> $alt @return list<int>
     */
    private function gebraucht(array $alt): array {
        $o = []; $nummern = array_flip(array_map(static fn(string $n): string => ltrim($n, '0'), $alt));
        foreach (glob($this->db->directory . '/*.sqlite') ?: [] as $f) {
            $pdo = new \PDO('sqlite:' . $f, null, null, [\PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 10, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
            foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN) as $t) {
                $t = '"' . str_replace('"', '""', (string)$t) . '"'; $spalten = array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(), 'name');
                if ($t === '"angaben"') { foreach ($pdo->query("SELECT * FROM $t") as $z) if (self::vonHand($z)) $o[(int)$z['rid']] = true; }
                elseif (in_array('rid', $spalten, true)) foreach ($pdo->query("SELECT DISTINCT rid FROM $t")->fetchAll(\PDO::FETCH_COLUMN) as $rid) $o[(int)$rid] = true;
                elseif ($t === '"sono_offen"') foreach ($pdo->query("SELECT nummer FROM $t")->fetchAll(\PDO::FETCH_COLUMN) as $n) if (isset($nummern[ltrim((string)$n, '0')])) $o[$nummern[ltrim((string)$n, '0')]] = true;
            }
        }
        return array_keys($o);
    }

    /** Steht in den Angaben zum Hausbesuch etwas, das nicht aus der Datensicherung kommt? Der Pflegegrad 1 heißt dort nur „eingetragen“. */
    private static function vonHand(array $z): bool {
        if (!in_array((string)($z['wer'] ?? ''), ['', VerzeichnisAbgleich::WER], true)) return true;          // zuletzt hat es jemand gespeichert
        foreach (Besuchsdaten::leer() as $k => $leer) {
            if (in_array($k, self::AUS_T2MED, true) || !array_key_exists($k, $z) || (string)$z[$k] === (string)$leer) continue;
            if (($k === 'hzv' && ($z['hzv_quelle'] ?? '') === 't2med') || ($k === 'pflegegrad' && (int)$z[$k] === 1)) continue;
            return true;
        }
        return false;
    }

    /** Knopf auf der Seite; geprüft wird im Augenblick des Entfernens noch einmal. @return array{weg:int, bleibt:int} */
    public function altEntfernen(): array {
        try { $p = $this->pruefen(); $alt = $this->alt(); $weg = Verzeichnis::altEntfernen(array_intersect_key($alt, array_flip($p['frei']))); }
        catch (\PDOException) { throw new \InvalidArgumentException('Praxisherz kann gerade nicht prüfen, was an den Patienten hängt. Es wurde niemand entfernt. Bitte später noch einmal.'); }
        $this->altMerken(array_diff_key($alt, array_flip($weg)));
        return ['weg' => count($weg), 'bleibt' => $p['alle'] - count($weg)];
    }
}
