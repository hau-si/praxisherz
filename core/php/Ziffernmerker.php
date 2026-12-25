<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Was zu den Ziffern der Hausbesuche in hausbesuche.sqlite steht: die Angaben am einzelnen Besuch (Tabelle ziffern) und je Patient, welche Ziffern an welchem Tag schon
 * eingetragen sind (Tabelle merker). Nur daran lassen sich Grenzen im Quartal und im Krankheitsfall erkennen; die echte Abrechnung kennt Praxisherz nicht.
 *
 * Ziffern verraten Gesundheitsangaben (03372 heißt palliativ). Deshalb stehen sie nur hier, nie in patienten.sqlite, Verlauf, Protokoll, Nachrichten oder Austauschdateien.
 */
final class Ziffernmerker {
    /** Der längste Blick zurück sind acht Quartale (HZV der TK) vor dem laufenden. */
    public const QUARTALE = 9;
    /** Ein Assessment nach EBM oder HZV: Ab dem letzten zählt die geriatrische Betreuung. */
    private const ASSESSMENT = ['03360', '03240'];

    public function __construct(private \PDO $pdo) {}

    /** Tabellen der Fassung 4 von hausbesuche.sqlite. */
    public static function anlegen(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE ziffern (besuch INTEGER PRIMARY KEY, angaben TEXT NOT NULL DEFAULT '{}', wahl TEXT NOT NULL DEFAULT '{}', regeln TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL DEFAULT 0,
            ein_text TEXT NOT NULL DEFAULT '', ein_wer TEXT NOT NULL DEFAULT '', ein_zeit INTEGER NOT NULL DEFAULT 0)");          // ein_… = „in T2med eingetragen“: was, von wem, wann
        // besuch 0 = von Hand als „schon abgerechnet“ eingetragen
        $pdo->exec('CREATE TABLE merker (rid INTEGER NOT NULL, system TEXT NOT NULL, ziffer TEXT NOT NULL, tag TEXT NOT NULL, besuch INTEGER NOT NULL DEFAULT 0, anzahl INTEGER NOT NULL DEFAULT 1, PRIMARY KEY (rid, system, ziffer, tag, besuch))');
        $pdo->exec('CREATE INDEX merker_besuch ON merker (besuch)');
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(\PDO::FETCH_ASSOC); }
    private function tun(string $sql, array $werte = []): void { $this->pdo->prepare($sql)->execute($werte); }

    // ---- Angaben am Besuch ----------------------------------------------------------------------------------------------------

    /** @return array{angaben:array<string,bool|int|float|string>, wahl:array{an:array<string,int>, weg:string}, regeln:string, ein_text:string, ein_wer:string, ein_zeit:int} */
    public function besuch(int $id): array {
        $z = $this->alle('SELECT angaben, wahl, regeln, ein_text, ein_wer, ein_zeit FROM ziffern WHERE besuch = CAST(? AS INTEGER)', [$id])[0] ?? [];
        $w = json_decode((string)($z['wahl'] ?? ''), true);
        return ['angaben' => self::angabenPruefen((array)json_decode((string)($z['angaben'] ?? ''), true)), 'wahl' => self::wahlPruefen(is_array($w) ? $w : []), 'regeln' => (string)($z['regeln'] ?? ''),
            'ein_text' => (string)($z['ein_text'] ?? ''), 'ein_wer' => (string)($z['ein_wer'] ?? ''), 'ein_zeit' => (int)($z['ein_zeit'] ?? 0)];
    }

    /** Nur bekannte Angaben mit erlaubten Werten; was fehlt oder leer ist, bleibt „nicht bekannt“. „ja“ nimmt 1/0 und true/false. */
    public static function angabenPruefen(array $in): array {
        $o = [];
        foreach (Ziffernlage::ANGABEN as $k => $art) {
            $v = $in[$k] ?? '';
            if (!is_scalar($v) || $v === '') continue;
            if ($art === 'ja') { if (in_array($v, [true, false, 1, 0, '1', '0'], true)) $o[$k] = (bool)$v; }
            elseif ($art === 'zahl') { if (ctype_digit((string)$v) && (int)$v <= 1440) $o[$k] = (int)$v; }
            elseif ($art === 'faktor') { $f = (float)str_replace(',', '.', (string)$v); if ($f >= 0.5 && $f <= 10) $o[$k] = round($f, 4); }
            elseif (in_array((string)$v, $art, true)) $o[$k] = (string)$v;
        }
        return $o;
    }

    /** Haken der Person in der Reihenfolge der Klicks und der gewählte Weg. */
    public static function wahlPruefen(array $in): array {
        $an = [];
        foreach (is_array($in['an'] ?? null) ? array_slice($in['an'], 0, 60, true) : [] as $z => $w) if (preg_match('/^[0-9A-Za-z]{1,10}$/D', (string)$z) === 1 && in_array($w, [0, 1, '0', '1', true, false], true)) $an[(string)$z] = (int)$w;
        return ['an' => $an, 'weg' => in_array($in['weg'] ?? '', ['koop', 'palliativ'], true) ? $in['weg'] : ''];
    }

    public function speichern(int $besuch, array $angaben, array $wahl, string $regeln, string $wer): void {
        $this->tun('INSERT INTO ziffern (besuch, angaben, wahl, regeln, wer, zeit) VALUES (CAST(? AS INTEGER), ?, ?, ?, ?, CAST(? AS INTEGER)) ON CONFLICT (besuch) DO UPDATE SET angaben = excluded.angaben, wahl = excluded.wahl, regeln = excluded.regeln, wer = excluded.wer, zeit = excluded.zeit',
            [$besuch, json_encode((object)self::angabenPruefen($angaben), JSON_THROW_ON_ERROR), json_encode((object)self::wahlPruefen($wahl), JSON_THROW_ON_ERROR), $regeln, mb_substr($wer, 0, 80), time()]);
    }

    /** „In T2med eingetragen“ mit dem Wortlaut der Ziffern merken; $an = false nimmt den Haken weg, der Wortlaut bleibt nur, wenn sich der Vorschlag danach geändert hat ($text = null). */
    public function eingetragen(int $besuch, bool $an, ?string $text = '', string $wer = ''): void {
        if ($an) $this->tun('INSERT INTO ziffern (besuch, ein_text, ein_wer, ein_zeit) VALUES (CAST(? AS INTEGER), ?, ?, CAST(? AS INTEGER)) ON CONFLICT (besuch) DO UPDATE SET ein_text = excluded.ein_text, ein_wer = excluded.ein_wer, ein_zeit = excluded.ein_zeit', [$besuch, (string)$text, mb_substr($wer, 0, 80), time()]);
        else $this->tun('UPDATE ziffern SET ein_zeit = 0' . ($text === null ? '' : ", ein_text = '', ein_wer = ''") . ' WHERE besuch = CAST(? AS INTEGER)', [$besuch]);
    }

    // ---- Merker ---------------------------------------------------------------------------------------------------------------

    /** @return list<array{system:string, ziffer:string, tag:string, besuch:int, anzahl:int}> älteste zuerst */
    public function fuer(int $rid): array {
        return array_map(static fn(array $m): array => ['besuch' => (int)$m['besuch'], 'anzahl' => (int)$m['anzahl']] + $m, $this->alle('SELECT system, ziffer, tag, besuch, anzahl FROM merker WHERE rid = CAST(? AS INTEGER) ORDER BY tag, ziffer', [$rid]));
    }

    /** Die angehakten Ziffern eines erledigten Besuchs merken; was vorher zu ihm gemerkt war, wird ersetzt. @param array $vorschlag Ergebnis von Ziffern::vorschlag() */
    public function setzen(int $besuch, int $rid, string $tag, array $vorschlag): void {
        $this->weg($besuch);
        foreach (self::eintraege($vorschlag) as [$system, $ziffer, $anzahl]) $this->tun('INSERT INTO merker (rid, system, ziffer, tag, besuch, anzahl) VALUES (CAST(? AS INTEGER), ?, ?, ?, CAST(? AS INTEGER), CAST(? AS INTEGER)) ON CONFLICT DO NOTHING',
            [$rid, $system, $ziffer, $tag, $besuch, $anzahl]);
    }

    /** Was ein Vorschlag an Merkern ergibt. @return array<string, array{string, string, int}> „System|Ziffer“ => [System, Ziffer, Anzahl] */
    private static function eintraege(array $vorschlag): array {
        $o = [];
        foreach ($vorschlag['zeilen'] as $z) {
            if (!$z['an'] || $z['ziffer'] === '') continue;
            // Was beim HZV-Patienten über die KVB geht (37102H), zählt dort im selben Quartal wie die Ziffer ohne H; 99039 gehört zur gewählten Besuchsziffer
            foreach ([$z['ziffer'], ...$z['mit']] as $ziffer) {
                $e = [$z['kvb'] ? 'ebm' : $vorschlag['system'], Ziffern::kern($ziffer, $z['kvb']), $ziffer === $z['ziffer'] ? (int)$z['haeufig'] : 1];
                $o["$e[0]|$e[1]"] ??= $e;
            }
        }
        return $o;
    }

    /** Stehen zu diesem Besuch noch genau die Merker, die der Vorschlag von jetzt ergibt? @param list<array> $merker fuer() */
    public static function aktuell(int $besuch, array $merker, array $vorschlag): bool {
        $da = [];
        foreach ($merker as $m) if ($m['besuch'] === $besuch) $da["$m[system]|$m[ziffer]"] = [$m['system'], $m['ziffer'], $m['anzahl']];
        return $da == self::eintraege($vorschlag);
    }

    /** „Schon abgerechnet“ (von der Praxis, nicht aus einem Hausbesuch) an einem Tag eintragen oder wieder entfernen. */
    public function vonHand(int $rid, string $system, string $ziffer, string $tag, bool $an): void {
        if (!in_array($system, Ziffern::SYSTEME, true) || preg_match('/^[0-9A-Z]{1,8}$/D', $ziffer) !== 1) throw new \InvalidArgumentException('Diese Ziffer gibt es hier nicht.');
        $tag = Zeiten::datum($tag, 'Abgerechnet am');
        if ($tag > Zeiten::heute()) throw new \InvalidArgumentException('Abgerechnet am: Das Datum liegt in der Zukunft.');
        $w = [$rid, $system, Ziffern::kern($ziffer, $system === 'ebm'), $tag];
        $this->tun($an ? 'INSERT INTO merker (rid, system, ziffer, tag) VALUES (CAST(? AS INTEGER), ?, ?, ?) ON CONFLICT DO NOTHING' : 'DELETE FROM merker WHERE rid = CAST(? AS INTEGER) AND system = ? AND ziffer = ? AND tag = ? AND besuch = 0', $w);
    }

    /** Besuch zurückgenommen oder wieder geöffnet: Seine Ziffern gelten nicht mehr. */
    public function weg(int $besuch): void { if ($besuch > 0) $this->tun('DELETE FROM merker WHERE besuch = CAST(? AS INTEGER)', [$besuch]); }

    /** „Besucht um“ auf einen anderen Tag berichtigt. */
    public function tagSetzen(int $besuch, string $tag): void { $this->tun('UPDATE merker SET tag = ? WHERE besuch = CAST(? AS INTEGER) AND besuch > 0', [$tag, $besuch]); }

    /** Angaben zum Besuch löschen; die Merker bleiben bis zu ihrer eigenen Frist, sonst wären die Grenzen im Krankheitsfall nach 90 Tagen vergessen. */
    public function angabenWeg(int $besuch): void { $this->tun('DELETE FROM ziffern WHERE besuch = CAST(? AS INTEGER)', [$besuch]); }

    /** Letztes geriatrisches Assessment bis zu einem Tag: von Hand eingetragen oder aus einem Besuch, das jüngere gilt. */
    public static function assessment(array $merker, string $hand, string $tag, int $ohne = 0): string {
        $o = $hand !== '' && $hand <= $tag ? $hand : '';
        foreach ($merker as $m) if (in_array($m['ziffer'], self::ASSESSMENT, true) && $m['tag'] <= $tag && $m['tag'] > $o && ($ohne === 0 || $m['besuch'] !== $ohne)) $o = $m['tag'];
        return $o;
    }

    // ---- Aufräumen ------------------------------------------------------------------------------------------------------------

    public function aufraeumen(int $jetzt): void {
        $q = Ziffern::quartal(date('Y-m-d', $jetzt)) - self::QUARTALE + 1;          // erstes Quartal, das bleibt
        $this->tun('DELETE FROM merker WHERE tag < ?', [sprintf('%04d-%02d-01', intdiv($q, 4), $q % 4 * 3 + 1)]);
        $rids = array_map('intval', array_column($this->alle('SELECT DISTINCT rid FROM merker'), 'rid'));
        foreach (array_diff($rids, Verzeichnis::nochDa($rids, 'patient')) as $rid) $this->tun('DELETE FROM merker WHERE rid = CAST(? AS INTEGER)', [$rid]);
    }

    public function leeren(): void { $this->tun('DELETE FROM merker'); $this->tun('DELETE FROM ziffern'); }
}
