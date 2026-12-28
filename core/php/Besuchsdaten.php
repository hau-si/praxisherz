<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Stammdaten für Hausbesuche: was am Patienten, am Heim, am Wohnbereich und am Benutzer steht (Wünsche des Nutzers 24.12.2026).
 *
 * Patient, Heim und Wohnbereich stehen in hausbesuche.sqlite (Hausbesuche, 0600), nie in patienten.sqlite: Die lesen alle Module. Palliativ, Pflegegrad, geriatrische
 * Diagnose und Assessment sind Gesundheitsangaben; sie gehen nie in Verlauf, Protokoll, Nachrichten, Austauschdateien, Startseite oder Fahrtliste.
 * Heim, Wohnbereich und Zimmer selbst bleiben im Verzeichnis: „Pflegeheim“ gilt, sobald dort ein Heim steht. Ein Stockwerk dient nur zum Finden und Sortieren.
 * Was am Benutzer hängt (Rolle bei Hausbesuchen, Genehmigungen), steht in den Einstellungen der Basis.
 */
final class Besuchsdaten {
    public const WOHNFORM = ['wohnung' => 'Eigene Wohnung', 'haushalt' => 'Gemeinsamer Haushalt', 'betreut' => 'Betreutes Wohnen', 'heim' => 'Pflegeheim', 'wg' => 'Wohngruppe'];
    public const HZV = ['' => 'Nicht festgelegt', 'aok' => 'AOK Bayern', 'bkk' => 'BKK', 'ek' => 'Ersatzkassen (ohne TK)', 'tk' => 'TK', 'bahn' => 'BAHN-BKK', 'bosch' => 'Bosch BKK', 'ikk' => 'IKK classic', 'svlfg' => 'SVLFG (LKK)'];
    public const PFLEGEGRAD = ['-1' => 'Unbekannt', '0' => 'Nein', '1' => 'Ja'];
    public const GERI = ['' => 'Unbekannt', 'nein' => 'Nein', 'syndrom' => 'Syndrom', 'demenz' => 'Demenz / Parkinson'];
    public const ROLLEN = ['arzt' => 'Arzt', 'naepa' => 'NäPa', 'verah' => 'VERAH', 'mfa' => 'MFA'];
    /** Häufige Stockwerke zum Auswählen; frei schreiben geht auch. */
    public const STOCKWERKE = ['UG', 'EG', '1. OG', '2. OG', '3. OG', '4. OG', '5. OG', 'DG'];
    public const KURZ_MAX = 20;         // Stockwerk, Tür
    public const KLINGEL_MAX = 40;
    public const WEG_MAX = 120;
    private const PATIENT = ['wohnform' => '', 'stock' => '', 'tuer' => '', 'klingel' => '', 'weg' => '', 'h_rid' => 0, 'h_stock' => '', 'hzv' => '', 'betreuarzt' => 1, 'pflegegrad' => -1, 'geri' => '',
        'palliativ' => '', 'sapv' => 0, 'anlage30' => 0, 'assess' => '', 'hzv_stand' => '', 'hzv_quartal' => '', 'hzv_name' => '', 'hzv_quelle' => '', 'chronisch' => 0, 'wer' => '', 'zeit' => 0];
    private const HEIM = ['koop' => 0, 'koop_ab' => '', 'koop_bis' => '', 'kvb' => '', 'koord' => 0, 'personal' => 1, 'stationen' => 0, 'auskunft' => '', 'wer' => '', 'zeit' => 0];
    public const PERSON = ['rolle' => '', 'naepa' => '', 'verah' => '', 'tele' => '', 'palli_zusatz' => false, 'palli_kvb' => '', 'kurs40' => false, 'geri' => false];

    public function __construct(private \PDO $pdo) {}

    /** Tabellen der Fassung 3 von hausbesuche.sqlite; läuft in deren Umstellung. */
    public static function anlegen(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE angaben (rid INTEGER PRIMARY KEY, wohnform TEXT NOT NULL DEFAULT '', stock TEXT NOT NULL DEFAULT '', tuer TEXT NOT NULL DEFAULT '', klingel TEXT NOT NULL DEFAULT '', weg TEXT NOT NULL DEFAULT '',
            h_rid INTEGER NOT NULL DEFAULT 0, h_stock TEXT NOT NULL DEFAULT '', hzv TEXT NOT NULL DEFAULT '', betreuarzt INTEGER NOT NULL DEFAULT 1, pflegegrad INTEGER NOT NULL DEFAULT -1, geri TEXT NOT NULL DEFAULT '',
            palliativ TEXT NOT NULL DEFAULT '', sapv INTEGER NOT NULL DEFAULT 0, anlage30 INTEGER NOT NULL DEFAULT 0, assess TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec("CREATE TABLE heime (rid INTEGER PRIMARY KEY, koop INTEGER NOT NULL DEFAULT 0, koop_ab TEXT NOT NULL DEFAULT '', koop_bis TEXT NOT NULL DEFAULT '', kvb TEXT NOT NULL DEFAULT '', koord INTEGER NOT NULL DEFAULT 0,
            personal INTEGER NOT NULL DEFAULT 1, stationen INTEGER NOT NULL DEFAULT 0, auskunft TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL DEFAULT 0)");
        $pdo->exec('CREATE TABLE stockwerke (bid INTEGER PRIMARY KEY, stock TEXT NOT NULL)');
    }

    /**
     * Fassung 6, gefüllt nur vom Abgleich mit der Datensicherung (VerzeichnisAbgleich): hzv_stand aktiv | bestaetigt | vertretung ('' = keine Teilnahme bekannt oder von Hand gewählt),
     * hzv_quartal J-Q, hzv_name = Kennung des Vertrags, hzv_quelle t2med = der Vertrag kam von dort; chronisch = Kennzeichen in der Akte.
     */
    public static function teilnahmeAnlegen(\PDO $pdo): void {
        foreach (['hzv_stand', 'hzv_quartal', 'hzv_name', 'hzv_quelle'] as $k) $pdo->exec("ALTER TABLE angaben ADD COLUMN $k TEXT NOT NULL DEFAULT ''");
        $pdo->exec('ALTER TABLE angaben ADD COLUMN chronisch INTEGER NOT NULL DEFAULT 0');
    }

    /** Kennung eines HZV-Vertrags aus der Datensicherung => Auswahl in HZV, '' = hier nicht vorgesehen (dann steht nur die Kennung da). */
    public static function vertragVon(string $v): string {
        return ['AOK_BY_HZV' => 'aok', 'BKK_BY_HZV' => 'bkk', 'EK_BY_HZV' => 'ek', 'TK_HZV' => 'tk', 'BKK_BAHN_HZV' => 'bahn', 'SI_IKK_HZV' => 'ikk'][$v] ?? (str_contains($v, 'BOSCH') ? 'bosch' : (preg_match('/SVLFG|LKK/', $v) ? 'svlfg' : ''));
    }

    /** „3/2026“ */
    public static function quartalText(string $q): string { return preg_match('/^(\d{4})-([1-4])$/D', $q, $m) ? "$m[2]/$m[1]" : ''; }

    /** Woran man an Karte und Eintrag erkennt, wie sicher die Teilnahme ist: [Stufe ok|warn, Text] oder null (nichts zu sagen). @param string $versicherung die im Verzeichnis gilt */
    public static function teilnahmeText(array $a, string $versicherung): ?array {
        $name = $a['hzv'] !== '' && isset(self::HZV[$a['hzv']]) ? self::HZV[$a['hzv']] : self::HZV[self::vertragVon($a['hzv_name'])] ?? '';
        if ($name === self::HZV[''] || $name === '') $name = $a['hzv_name'];
        $q = self::quartalText($a['hzv_quartal']);
        return match (true) {
            $a['hzv_stand'] === 'vertretung' && $versicherung !== 'privat' => ['warn', 'HZV bei einer anderen Praxis' . ($name !== '' ? " ($name)" : '') . ', hier nur Vertretung'],
            $versicherung !== 'hzv' => null,
            $a['hzv_stand'] === 'bestaetigt' => ['warn', 'HZV' . ($name !== '' ? " $name" : '') . ' zuletzt bestätigt ' . $q],
            $a['hzv_stand'] === 'aktiv' => ['ok', 'HZV' . ($name !== '' ? " $name" : '') . ' bestätigt für ' . $q],
            default => null,
        };
    }

    private static function text(mixed $v, int $max): string { return trim(mb_substr(trim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', is_scalar($v) ? (string)$v : '')), 0, $max)); }

    /** Datum oder ''; $spaeter = darf in der Zukunft liegen. */
    private static function datum(mixed $v, string $was, bool $spaeter = false): string {
        $t = self::text($v, 20);
        if ($t === '') return '';
        try { $d = Zeiten::datum($t, $was); } catch (Problem $e) { throw new \InvalidArgumentException($e->getMessage()); }
        if (!$spaeter && $d > Zeiten::heute()) throw new \InvalidArgumentException("$was: Das Datum liegt in der Zukunft.");
        return $d;
    }

    // ---- Stockwerk und Tür ----------------------------------------------------------------------------------------------------

    /** „2“, „2. Stock“, „2.OG“ → „2. OG“; „Erdgeschoss“ → „EG“; Unbekanntes bleibt, wie es dasteht. */
    public static function stockwerk(mixed $v): string {
        $t = self::text($v, self::KURZ_MAX);
        $k = mb_strtolower($t);
        return match (true) {
            preg_match('/^(eg|0|erdgescho(ss|ß)|parterre)\.?$/Du', $k) === 1 => 'EG',
            preg_match('/^(ug|-1|1\.? ?ug|keller|souterrain|untergescho(ss|ß))\.?$/Du', $k) === 1 => 'UG',
            preg_match('/^(dg|dachgescho(ss|ß)|dach)\.?$/Du', $k) === 1 => 'DG',
            preg_match('/^([2-9])\.? ?ug$|^-([2-9])$/Du', $k, $m) === 1 => ($m[1] ?: $m[2]) . '. UG',
            preg_match('/^([1-9]\d?) ?\.? ?(og|obergescho(ss|ß)|stock(werk)?|etage)?\.?$/Du', $k, $m) === 1 => $m[1] . '. OG',
            default => $t,
        };
    }

    /** Reihenfolge von unten nach oben; ohne Angabe zuletzt. */
    public static function stockRang(string $s): int {
        return match (true) { $s === '' => 999, $s === 'UG' => -1, $s === 'EG' => 0, $s === 'DG' => 200, preg_match('/^(\d+)\. (UG|OG)$/D', $s, $m) === 1 => $m[2] === 'UG' ? -(int)$m[1] : (int)$m[1], default => 100 };
    }

    /** „links“ → „Tür links“; „Whg. 3“ bleibt. */
    public static function tuerText(string $t): string { return $t === '' || preg_match('/^(tür|tuer|whg|wohnung|app|nr|zi|eingang|haus)/iu', $t) ? $t : 'Tür ' . $t; }

    /** Stockwerke der Wohnbereiche: eingetragen, sonst aus dem Stockwerk-Zeichen des Bereichs. @param list<array> $bereiche Zeilen aus dem Verzeichnis @return array<int,string> */
    public function stockwerke(array $bereiche): array {
        $da = array_column($this->pdo->query('SELECT bid, stock FROM stockwerke')->fetchAll(), 'stock', 'bid');
        $o = [];
        foreach ($bereiche as $b) $o[(int)$b['bid']] = (string)($da[(int)$b['bid']] ?? (in_array((string)($b['symbol'] ?? ''), Verzeichnis::ZIFFERN, true) ? self::stockwerk($b['symbol']) : ''));
        return array_filter($o, 'strlen');
    }

    public function stockwerkSetzen(int $bid, mixed $wert): void {
        $s = self::stockwerk($wert);
        if ($s === '') $this->pdo->prepare('DELETE FROM stockwerke WHERE bid = ?')->execute([$bid]);
        else $this->pdo->prepare('INSERT INTO stockwerke (bid, stock) VALUES (?, ?) ON CONFLICT (bid) DO UPDATE SET stock = excluded.stock')->execute([$bid, $s]);
    }

    /**
     * Wo genau: im Heim Stockwerk (eigenes, sonst das des Wohnbereichs), sonst Stockwerk, Tür, Klingel und Hinweis zur eigenen Anschrift.
     * @param array $e Patient aus dem Verzeichnis @param ?array $wohnt Verzeichnis::heimVon()
     * @return array{stock:string, tuer:string, klingel:string, weg:string, text:string} text = „2. OG, Tür links“
     */
    public function platz(array $e, ?array $wohnt): array {
        $a = $this->patient((int)$e['rid']);
        if (!$wohnt) return ['stock' => $a['stock'], 'tuer' => $a['tuer'], 'klingel' => $a['klingel'], 'weg' => $a['weg'], 'text' => implode(', ', array_filter([$a['stock'], self::tuerText($a['tuer'])], 'strlen'))];
        $s = $a['h_rid'] === (int)$wohnt['rid'] ? $a['h_stock'] : '';
        if ($s === '' && (int)$wohnt['bid'] > 0) {
            $alle = array_filter(Verzeichnis::bereicheVon([(int)$wohnt['rid']])[(int)$wohnt['rid']] ?? [], static fn(array $b): bool => (int)$b['bid'] === (int)$wohnt['bid']);
            $s = $this->stockwerke($alle)[(int)$wohnt['bid']] ?? '';
        }
        return ['stock' => $s, 'tuer' => '', 'klingel' => '', 'weg' => '', 'text' => $s];
    }

    /** Bewohner eines Heims nach Wohnbereich, Stockwerk, Zimmer; jede Zeile bekommt „stock“. @param list<array> $liste Verzeichnis::bewohner() */
    public function ordnen(int $heim, array $liste): array {
        $folge = array_flip(array_map('intval', array_column(Verzeichnis::bereicheVon([$heim])[$heim] ?? [], 'bid')));
        foreach ($liste as $i => $b) $liste[$i]['stock'] = $this->platz($b, ['rid' => $heim, 'bid' => (int)$b['bid']])['stock'];
        usort($liste, static fn(array $x, array $y): int => ($folge[(int)$x['bid']] ?? 999) <=> ($folge[(int)$y['bid']] ?? 999) ?: self::vergleich($x['stock'], $x['zimmer'], $y['stock'], $y['zimmer']));
        return $liste;
    }

    /** Erst das Stockwerk, dann Tür bzw. Zimmer (9 vor 10); ohne Angabe zuletzt. */
    public static function vergleich(string $stockA, string $tuerA, string $stockB, string $tuerB): int {
        return self::stockRang($stockA) <=> self::stockRang($stockB) ?: strnatcasecmp($stockA, $stockB) ?: ($tuerA === '') <=> ($tuerB === '') ?: strnatcasecmp($tuerA, $tuerB);
    }

    // ---- Patient --------------------------------------------------------------------------------------------------------------

    /** Angaben des Patienten; ohne Eintrag die Vorgaben. */
    public function patient(int $rid): array {
        $st = $this->pdo->prepare('SELECT * FROM angaben WHERE rid = ?');
        $st->execute([$rid]);
        return self::mitVorgabe($st->fetch(\PDO::FETCH_ASSOC) ?: [], self::PATIENT);
    }

    private static function mitVorgabe(array $z, array $vorgabe): array {
        foreach ($vorgabe as $k => $v) $vorgabe[$k] = is_int($v) ? (int)($z[$k] ?? $v) : (string)($z[$k] ?? $v);
        return $vorgabe;
    }

    /** Vorgaben für einen Patienten ohne Eintrag bzw. solange es die Datei noch nicht gibt. */
    public static function leer(): array { return self::PATIENT; }

    /** Wohnform, wie sie gilt: Ein Heim im Verzeichnis geht vor. */
    public static function wohnform(array $a, ?array $e): string { return (int)($e['heim'] ?? 0) > 0 ? 'heim' : $a['wohnform']; }

    /** Werte, mit denen die Seite geladen wurde (versteckte Felder ang_vorher[…]); was dort niemand geändert hat, bleibt beim Speichern unberührt. @return array<string,string> */
    public static function vorher(array $a, ?array $e, bool $besuch): array {
        $o = ['wohnform' => self::wohnform($a, $e), 'h_stock' => $a['h_rid'] === (int)($e['heim'] ?? 0) ? $a['h_stock'] : ''] + array_intersect_key($a, array_flip(['stock', 'tuer', 'klingel', 'weg', 'hzv', 'betreuarzt']));
        if ($besuch) $o += array_intersect_key($a, array_flip(['pflegegrad', 'geri', 'palliativ', 'sapv', 'anlage30', 'assess']));
        return array_map('strval', $o);
    }

    /**
     * Formular des Patienten prüfen: nur, was sich gegen ang_vorher[…] geändert hat. $besuch = Recht auf Patienten und Hausbesuche; sonst zählen Pflegegrad, Diagnose,
     * palliativ und Assessment nie, auch wenn jemand sie mitschickt.
     * @return array<string,string|int>
     */
    public static function pruefen(array $in, bool $besuch): array {
        $a = is_array($in['ang'] ?? null) ? $in['ang'] : [];
        $vor = is_array($in['ang_vorher'] ?? null) ? $in['ang_vorher'] : [];
        $w = is_string($in['wohnform'] ?? null) && isset(self::WOHNFORM[$in['wohnform']]) ? $in['wohnform'] : null;
        $wahl = static function (string $k, array $liste, string $was) use ($a): string { $v = is_string($a[$k] ?? null) ? $a[$k] : ''; return isset($liste[$v]) ? $v : throw new \InvalidArgumentException("$was: bitte neu wählen."); };
        $neu = $w !== null ? ['wohnform' => $w] : [];
        foreach (['stock' => self::stockwerk(...), 'tuer' => static fn($v) => self::text($v, self::KURZ_MAX), 'klingel' => static fn($v) => self::text($v, self::KLINGEL_MAX), 'weg' => static fn($v) => self::text($v, self::WEG_MAX)] as $k => $f)
            if (array_key_exists($k, $a)) $neu[$k] = $f($a[$k]);
        if (array_key_exists('hzv', $a)) {          // der Vertrag gilt nur bei HZV; sonst verschwindet er mit
            $hzv = ($in['versicherung'] ?? '') === 'hzv';
            $neu['hzv'] = $hzv ? $wahl('hzv', self::HZV, 'HZV-Vertrag') : '';
            $neu['betreuarzt'] = $hzv && empty($a['betreuarzt']) ? 0 : 1;
        }
        if ($besuch && !empty($a['besuch_da'])) {
            $neu += ['pflegegrad' => (int)$wahl('pflegegrad', self::PFLEGEGRAD, 'Pflegegrad'), 'geri' => $wahl('geri', self::GERI, 'Geriatrische Diagnose'), 'assess' => self::datum($a['assess'] ?? '', 'Letztes Assessment')];
            $an = !empty($a['pall']);
            $neu += ['palliativ' => $an ? (self::datum($a['palliativ'] ?? '', 'Palliativ seit') ?: Zeiten::heute()) : '', 'sapv' => $an && !empty($a['sapv']) ? 1 : 0, 'anlage30' => $an && !empty($a['anlage30']) ? 1 : 0];
        }
        $neu = array_filter($neu, static fn($v, $k): bool => !array_key_exists($k, $vor) || (string)$v !== (is_scalar($vor[$k]) ? (string)$vor[$k] : ''), ARRAY_FILTER_USE_BOTH);
        if (($neu['wohnform'] ?? '') === 'heim') $neu['wohnform'] = '';          // steht im Verzeichnis
        // Das Stockwerk im Heim gilt nur für dieses Heim: Zieht der Patient um, zählt es nicht weiter
        if ($w === 'heim' && array_key_exists('h_stock', $a) && is_scalar($in['heim'] ?? null)) {
            $s = self::stockwerk($a['h_stock']);
            if ($s !== (string)($vor['h_stock'] ?? '') || (int)$in['heim'] !== (int)($in['vorher_heim'] ?? 0)) $neu += ['h_rid' => (int)$in['heim'], 'h_stock' => $s];
        }
        return $neu;
    }

    /** Von Hand. Wer den Vertrag wählt, ersetzt damit den Stand aus der Datensicherung. @param array<string,string|int> $neu Ergebnis von pruefen() */
    public function speichern(int $rid, array $neu, string $wer): void {
        $neu = array_diff_key($neu, ['hzv_stand' => 1, 'hzv_quartal' => 1, 'hzv_name' => 1, 'hzv_quelle' => 1, 'chronisch' => 1]);
        if (array_key_exists('hzv', $neu)) $neu += ['hzv_stand' => '', 'hzv_quartal' => '', 'hzv_name' => '', 'hzv_quelle' => ''];
        $this->schreiben('angaben', $rid, array_intersect_key($neu, self::PATIENT), $wer);
    }

    /** Angaben mehrerer Patienten auf einmal; wer keinen Eintrag hat, fehlt. @param list<int> $rids @return array<int,array> */
    public function viele(array $rids): array {
        $o = [];
        foreach (array_chunk(array_map('intval', $rids), 400) as $teil) foreach ($this->pdo->query('SELECT * FROM angaben WHERE rid IN (' . implode(',', $teil) . ')')->fetchAll(\PDO::FETCH_ASSOC) as $z) $o[(int)$z['rid']] = self::mitVorgabe($z, self::PATIENT);
        return $o;
    }

    /** Aus der Datensicherung, alles in einem Zug. @param array<int,array<string,string|int>> $liste rid => geänderte Angaben */
    public function ausSicherung(array $liste, string $wer): void {
        if (!$liste) return;
        $this->pdo->beginTransaction();
        try { foreach ($liste as $rid => $neu) $this->schreiben('angaben', $rid, array_intersect_key($neu, self::PATIENT), $wer); $this->pdo->commit(); } catch (\Throwable $e) { $this->pdo->rollBack(); throw $e; }
    }

    /** Hat irgendein Patient das Kennzeichen? (Dann ist ein fehlendes eine Aussage, sonst kennt die Zuordnung es nicht.) */
    public function chronische(): int { return (int)$this->pdo->query('SELECT COUNT(*) FROM angaben WHERE chronisch = 1')->fetchColumn(); }

    private function schreiben(string $tabelle, int $rid, array $neu, string $wer): void {
        if (!$neu) return;
        $neu = array_diff_key($neu, ['wer' => 1, 'zeit' => 1]) + ['wer' => mb_substr($wer, 0, 80), 'zeit' => time()];
        $k = array_keys($neu);
        $this->pdo->prepare("INSERT INTO $tabelle (rid, " . implode(', ', $k) . ') VALUES (?' . str_repeat(', ?', count($k)) . ') ON CONFLICT (rid) DO UPDATE SET ' . implode(', ', array_map(static fn(string $s): string => "$s = excluded.$s", $k)))->execute([$rid, ...array_values($neu)]);
    }

    // ---- Heim -----------------------------------------------------------------------------------------------------------------

    public function heim(int $rid): array {
        $st = $this->pdo->prepare('SELECT * FROM heime WHERE rid = ?');
        $st->execute([$rid]);
        return self::mitVorgabe($st->fetch(\PDO::FETCH_ASSOC) ?: [], self::HEIM);
    }

    public static function heimLeer(): array { return self::HEIM; }

    /** Abgewähltes bleibt in der Datei stehen und gilt nur nicht: Ein versehentlich entfernter Haken kostet keine Daten. */
    public static function heimPruefen(array $in): array {
        $o = ['koop' => empty($in['koop']) ? 0 : 1, 'koop_ab' => self::datum($in['koop_ab'] ?? '', 'Vertrag gültig ab', true), 'koop_bis' => self::datum($in['koop_bis'] ?? '', 'Vertrag gültig bis', true),
            'kvb' => self::datum($in['kvb'] ?? '', 'Berechtigung der KVB'), 'koord' => empty($in['koord']) ? 0 : 1, 'personal' => empty($in['personal']) ? 0 : 1, 'stationen' => empty($in['stationen']) ? 0 : 1,
            'auskunft' => self::datum($in['auskunft'] ?? '', 'Auskunft der KVB')];
        if ($o['koop'] && $o['koop_ab'] === '') throw new \InvalidArgumentException('Bitte eintragen, ab wann der Kooperationsvertrag gilt.');
        if ($o['koop'] && $o['koop_bis'] !== '' && $o['koop_bis'] < $o['koop_ab']) throw new \InvalidArgumentException('Der Kooperationsvertrag endet vor seinem Beginn.');
        return $o;
    }

    public function heimSpeichern(int $rid, array $neu, string $wer): void { $this->schreiben('heime', $rid, array_intersect_key($neu, self::HEIM), $wer); }

    /** Stand des Kooperationsvertrags an einem Tag: '' = keiner | kuenftig | vorbei | ohne (Berechtigung der KVB fehlt noch) | gilt */
    public static function vertrag(array $h, string $tag): string {
        return match (true) { !$h['koop'] => '', $tag < $h['koop_ab'] => 'kuenftig', $h['koop_bis'] !== '' && $tag > $h['koop_bis'] => 'vorbei', $h['kvb'] === '' || $tag < $h['kvb'] => 'ohne', default => 'gilt' };
    }

    // ---- Aufräumen ------------------------------------------------------------------------------------------------------------

    /** Angaben zu Patienten, Heimen und Wohnbereichen, die es nicht mehr gibt. Nicht lesbares Verzeichnis: nichts löschen. */
    public function aufraeumen(): void {
        foreach (['angaben' => ['rid', 'patient'], 'heime' => ['rid', 'fest'], 'stockwerke' => ['bid', 'bereich']] as $t => [$k, $art]) {
            $alle = array_map('intval', array_column($this->pdo->query("SELECT $k AS k FROM $t")->fetchAll(), 'k'));
            foreach (array_chunk(array_diff($alle, Verzeichnis::nochDa($alle, $art)), 400) as $weg) $this->pdo->exec("DELETE FROM $t WHERE $k IN (" . implode(',', $weg) . ')');          // nach „Altpatienten entfernen“ Zehntausende
        }
    }

    /** Alle Patienten sind gelöscht; Heime und Wohnbereiche stehen weiter im Verzeichnis. */
    public function leeren(): void { $this->pdo->exec('DELETE FROM angaben'); }

    // ---- Benutzer -------------------------------------------------------------------------------------------------------------

    /** Rolle bei Hausbesuchen und Genehmigungen, wie sie gelten: aus der Personalakte, ohne das Modul Personal vom Benutzerkonto. */
    public static function person(Database $db, int $uid): array {
        $p = self::konto($db, $uid);
        return Qualifikationen::lesen() === null ? $p : Qualifikationen::anwenden($p, (string)($db->query('SELECT login FROM users WHERE id = ?', [$uid])->fetchColumn() ?: ''));
    }

    /** Was am Benutzerkonto eingetragen ist (Einrichtung → Benutzer und Gruppen, nur Admin). */
    public static function konto(Database $db, int $uid): array {
        $d = json_decode((string)$db->setting('ziffern.person.' . $uid), true);
        $o = self::PERSON;
        foreach ($o as $k => $v) if (is_array($d) && gettype($d[$k] ?? null) === gettype($v)) $o[$k] = $d[$k];
        return $o;
    }

    /** Formular prüfen; Angaben, die zur gewählten Rolle nicht gehören, fallen weg. Eine NäPa kann zugleich VERAH sein und umgekehrt. */
    public static function personPruefen(array $in): array {
        $rolle = is_string($in['rolle'] ?? null) && isset(self::ROLLEN[$in['rolle']]) ? $in['rolle'] : '';
        $o = ['rolle' => $rolle] + self::PERSON;
        if ($rolle === 'arzt') $o = ['palli_zusatz' => !empty($in['palli_zusatz']), 'palli_kvb' => self::datum($in['palli_kvb'] ?? '', 'Genehmigung nach Anlage 30'), 'kurs40' => !empty($in['kurs40']), 'geri' => !empty($in['geri'])] + $o;
        if (in_array($rolle, ['naepa', 'verah'], true)) $o = ['naepa' => self::datum($in['naepa'] ?? '', 'NäPa-Genehmigung der KVB'), 'verah' => self::datum($in['verah'] ?? '', 'VERAH seit'), 'tele' => self::datum($in['tele'] ?? '', 'Telemedizin gemeldet')] + $o;
        return $o;
    }

    /** Formular des Benutzers. Solange die Personalakten gelten, ist hier nur die Rolle zu wählen; die übrigen Angaben am Konto bleiben für den Fall, dass das Modul Personal entfernt wird. */
    public static function kontoPruefen(Database $db, int $uid, array $in): array {
        if (Qualifikationen::lesen() === null) return self::personPruefen($in);
        return ['rolle' => is_string($in['rolle'] ?? null) && isset(self::ROLLEN[$in['rolle']]) ? $in['rolle'] : ''] + self::konto($db, $uid);
    }

    public static function personSpeichern(Database $db, int $uid, array $p): void {
        if ($p == self::PERSON) $db->query('DELETE FROM settings WHERE key = ?', ['ziffern.person.' . $uid]);
        else $db->store('ziffern.person.' . $uid, (string)json_encode($p, JSON_THROW_ON_ERROR));
    }

    /** Benutzer gelöscht. */
    public static function kontoWeg(Database $db, int $uid): void { $db->query('DELETE FROM settings WHERE key IN (?, ?)', ['ziffern.person.' . $uid, 'ziffern.heute.' . $uid]); }

    /** „Besucht von“ zum Antippen: jede Person mit Rolle, dazu die Rollen, die noch niemand hat. @return array<string,string> „arzt:12“ | „mfa“ => Text */
    public static function besucher(Database $db): array {
        $o = [];
        $leute = $db->query('SELECT id, login, display FROM users WHERE active = 1 ORDER BY display COLLATE NOCASE, login')->fetchAll();
        foreach (self::ROLLEN as $rolle => $text) {
            $da = false;
            foreach ($leute as $u) if (self::person($db, (int)$u['id'])['rolle'] === $rolle) { $da = true; $o["$rolle:{$u['id']}"] = ((string)$u['display'] !== '' ? (string)$u['display'] : (string)$u['login']) . ($rolle === 'arzt' ? '' : " ($text)"); }
            if (!$da) $o[$rolle] = $text;
        }
        return $o;
    }

    /** Wer den Besuch gemacht hat, als Text; ein gelöschtes Konto behält seine Rolle. */
    public static function besucherText(Database $db, string $von): string { return $von === '' ? '' : (self::besucher($db)[$von] ?? self::ROLLEN[explode(':', $von)[0]] ?? ''); }

    /** Vorauswahl für die angemeldete Person: was sie heute zuletzt gewählt hat (z. B. für den Arzt mitschreiben), sonst sie selbst; ohne Rolle nichts. */
    public static function vorwahl(Database $db, int $uid): string {
        [$tag, $von] = explode('|', (string)$db->setting('ziffern.heute.' . $uid), 2) + ['', ''];
        return $tag === Zeiten::heute() && isset(self::besucher($db)[$von]) ? $von : self::selbst($db, $uid);
    }

    /** Die Person selbst als „Besucht von“ (am eigenen Handy); ohne Rolle ''. */
    public static function selbst(Database $db, int $uid): string { $rolle = self::person($db, $uid)['rolle']; return $rolle === '' ? '' : "$rolle:$uid"; }

    public static function vorwahlMerken(Database $db, int $uid, string $von): void { if ($von !== '' && $von !== self::vorwahl($db, $uid)) $db->store('ziffern.heute.' . $uid, Zeiten::heute() . '|' . $von); }
}
