<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Zuordnungsdatei, die ein Admin selbst hochlädt, ohne Lizenzserver (docs/LIZENZ.md, „Von Hand hochgeladen“). Höchstens eine. Sie trägt keine Unterschrift des
 * Herstellers: Der Agent erkennt das selbst und fragt am T2med-Server ausdrücklich nach. Meldungen nennen nie etwas aus der Datei.
 */
final class ZuordnungDatei {
    public const MAX = 262144;                                   // wie zuordnungMax im Agent
    public const FORMAT = 'praxisherz-zuordnung-hand-1';         // wie sHandFormat im Agent
    private const STAND = 't2med.zuordnung.hand';
    /** Angaben unter „sicherung“, die nur zu einem Server passen. Der Agent nimmt sie aus einer hochgeladenen Datei nie an; sie werden unter „Datensicherung“ eingetragen. */
    private const JE_PRAXIS = ['ordner' => 'Ordner der Sicherungen', 'werkzeug' => 'Leseprogramm', 'zeiten' => 'Uhrzeiten'];

    public function __construct(private Database $db) {}

    private function datei(): string { return $this->db->directory . '/zuordnung-hand.json'; }

    /** Älteste Version des Agents, die eine Zuordnung mit diesen Teilen lesen kann; '' = jede, die Zuordnungen holt. Bekommt das Schema neue Teile, hier ergänzen: Der Agent lehnt Unbekanntes ab. */
    public static function brauchtAgent(string $roh): string {
        $d = json_decode($roh, true); $t = is_array($d) && is_array($d['tabellen'] ?? null) ? $d['tabellen'] : []; $s = $t['dmp']['spalten'] ?? null; $s = is_array($s) ? $s : [];
        if (isset($t['dmp_versand']) || isset($t['dmp_versand_dok']) || isset($d['werte']['dmp.intervall']) || isset($d['werte']['dmp_versand.status'])
            || array_intersect_key($s, ['id' => 1, 'arzt' => 1, 'intervall' => 1, 'geprueft' => 1, 'unterschrift' => 1, 'versandfehler' => 1])) return '2.36.0';
        return array_intersect_key($s, ['erst' => 1, 'quartal' => 1, 'versand' => 1]) ? '2.34.0' : '';
    }

    /** Prüfsumme zum Vergleichen, so wie im Fenster am T2med-Server (pruefKurz im Agent) */
    public static function kurz(string $pruef): string { return implode(' ', str_split(substr($pruef, 0, 16), 4)); }

    /** @return array{roh: string, fassung: string, weg: list<string>} geprüft, ohne Angaben einer einzelnen Praxis @throws Problem */
    public static function pruefen(string $roh): array {
        if (str_starts_with($roh, "\xEF\xBB\xBF")) $roh = substr($roh, 3);      // stellt der Windows-Editor voran
        if ($roh === '') throw new Problem('Die Datei ist leer.');
        $zuGross = static fn(): never => throw new Problem('Die Datei ist zu groß. Eine Zuordnungsdatei hat höchstens 256 KB. Bitte prüfen Sie, ob es die richtige ist.');
        if (str_contains(substr($roh, 0, 4096), '"praxisherz-auswertung-summen"')) throw new Problem('Das ist die Datei mit den Summen. Bitte ziehen Sie sie unter Auswertung → Übersicht → Einlesen hinein.');
        if (strlen($roh) > self::MAX) $zuGross();
        try { $d = json_decode($roh, false, 32, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new Problem('Das ist keine Zuordnungsdatei. Sie bekommen sie vom Hersteller von Praxisherz (Endung .json).'); }
        $art = $d instanceof \stdClass ? ($d->art ?? null) : null;
        if ($art === 'praxisherz-auswertung-summen') throw new Problem('Das ist die Datei mit den Summen. Bitte ziehen Sie sie unter Auswertung → Übersicht → Einlesen hinein.');
        if ($art !== 'praxisherz-sicherung-zuordnung') throw new Problem('Das ist keine Zuordnungsdatei. Sie bekommen sie vom Hersteller von Praxisherz, nicht aus T2med.');
        if (($d->format ?? null) !== 1) throw new Problem('Dieses Format der Zuordnungsdatei kennt Ihr Praxisherz noch nicht. Bitte zuerst Praxisherz aktualisieren.');
        try { Schema::pruefen(dirname(__DIR__) . '/t2med/zuordnung.schema.json', $d); } catch (\InvalidArgumentException $e) {
            throw new Problem('Die Zuordnungsdatei ist unvollständig oder beschädigt. ' . $e->getMessage() . ' Bitte lassen Sie sich die Datei noch einmal geben.');
        }
        $fassung = (string)$d->fassung;
        [$j, $m, $t] = array_map(intval(...), explode('-', $fassung));
        if (!checkdate($m, $t, $j) || $fassung > date('Y-m-d', time() + 86400)) throw new Problem('Das Datum der Fassung in der Datei stimmt nicht. Bitte lassen Sie sich die Datei noch einmal geben.');
        $weg = array_values(array_intersect_key(self::JE_PRAXIS, (array)$d->sicherung));
        if ($weg) {      // gleich geschrieben wie Zuordnung::ohneJePraxis im Lizenzserver: dieselbe Datei hat dann dieselbe Prüfsumme
            foreach (array_keys(self::JE_PRAXIS) as $f) unset($d->sicherung->$f);
            $roh = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n";
            if (strlen($roh) > self::MAX) $zuGross();
        }
        return ['roh' => $roh, 'fassung' => $fassung, 'weg' => $weg];
    }

    /** @param array{roh: string, fassung: string, weg: list<string>} $p aus pruefen() @param int $vorher Zeit der letzten Fassung vom Lizenzserver: Kommt danach eine neue, gilt die */
    public function speichern(array $p, string $wer, int $vorher): void {
        $this->db->transaction(fn() => $this->ablegen($p, $wer, $vorher));      // Datei und Angaben gehören zusammen, auch wenn zwei gleichzeitig hochladen
    }

    private function ablegen(array $p, string $wer, int $vorher): void {
        $neu = $this->datei() . '.neu'; @unlink($neu); $um = umask(0077);
        try {
            if (@file_put_contents($neu, $p['roh']) !== strlen($p['roh']) || !@rename($neu, $this->datei())) { @unlink($neu); throw new Problem('Die Datei ließ sich nicht speichern. Bitte noch einmal versuchen.', 500); }
        } finally { umask($um); }
        $this->db->store(self::STAND, (string)json_encode(['fassung' => $p['fassung'], 'pruef' => hash('sha256', $p['roh']), 'zeit' => time(), 'wer' => $wer, 'vorher' => $vorher, 'weg' => $p['weg']], JSON_UNESCAPED_UNICODE));
    }

    public function entfernen(): void {
        $this->db->transaction(function (): void {
            $this->db->query('DELETE FROM settings WHERE key=?', [self::STAND]);
            @unlink($this->datei());
        });
    }

    /** @return array{fassung: string, pruef: string, zeit: int, wer: string, vorher: int, weg: list<string>}|null */
    public function stand(): ?array {
        $s = json_decode((string)$this->db->setting(self::STAND), true);
        return is_array($s) && preg_match('/^[0-9a-f]{64}$/D', (string)($s['pruef'] ?? '')) && is_file($this->datei()) ? $s : null;
    }

    /** Für den Agent, ohne Unterschrift. null, wenn die Datei nicht mehr die ist, die hochgeladen wurde. */
    public function paket(): ?array {
        $s = $this->stand(); $roh = $s === null ? false : @file_get_contents($this->datei());
        return $roh !== false && hash('sha256', $roh) === $s['pruef'] ? ['format' => self::FORMAT, 'inhalt' => base64_encode($roh)] : null;
    }
}
