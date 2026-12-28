<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Angaben der Praxis zu den Hinweisen je Patient: ausgeschaltete Regeln, eigene Ziffern, gemerkte Suchen. Keine Patientendaten. */
final class RegelEinst {
    /** Eigene Ziffern, die in keinem amtlichen Verzeichnis stehen: Gruppe → [Name, Erklärung] */
    public const EIGENE = ['dmp' => ['Ziffern der DMP-Dokumentation', 'zum Beispiel die Nummern, mit denen Sie Einschreibung und Folgedokumentation abrechnen'],
        'goae_blut' => ['Privatlabor mit Blutentnahme', 'GOÄ-Ziffern, zu denen immer Blut abgenommen wird'], 'goae_weg' => ['Wegegeld bei Privatpatienten', 'So heißt das Wegegeld in Ihren Rechnungen']];
    public const SUCHEN = 12;

    /** Für Patientenhinweise; die Genehmigungen kommen aus „Ärzte und Qualifikationen“, so wie sie im Quartal gelten. @return array<string,mixed> aus, ziffern_aus, gruppen und die Listen von Qualifikationen::regeln() */
    public static function alle(string $q = ''): array { return ['aus' => (array)Einst::lesen('regeln.aus', []), 'ziffern_aus' => array_fill_keys(array_map('strval', array_keys(ZifferAus::alle())), true), 'gruppen' => (array)Einst::lesen('regeln.eigene', [])] + Qualifikationen::regeln($q); }

    public static function schalten(string $regel, bool $an): void {
        if (!isset(array_column(array_filter(Patienten::paket()['regeln'] ?? [], static fn(array $r): bool => $r['an']), null, 'kennung')[$regel])) throw new \InvalidArgumentException('Diese Regel gibt es nicht.');
        // Lesen und Schreiben unter einer Sperre: Zwei Klicks kurz hintereinander verlieren sonst einen, wenn dazwischen eine Lieferung läuft. Das gilt für alles, was eine Liste ergänzt.
        Speicher::schreiben(static function () use ($regel, $an): void {
            $aus = array_values(array_diff((array)Einst::lesen('regeln.aus', []), [$regel])); if (!$an) $aus[] = $regel;
            sort($aus); Einst::setzen('regeln.aus', $aus);
        });
    }
    /** @param array<array-key,mixed> $eigene Gruppe → Text */
    public static function angaben(array $eigene): void {
        $e = [];
        foreach (self::EIGENE as $g => [$name]) if ($l = self::ziffern(is_string($eigene[$g] ?? null) ? $eigene[$g] : '', $name)) $e[$g] = $l;
        Einst::setzen('regeln.eigene', $e);
    }
    /** „03360, 03362“ → Liste. @return list<string> */
    public static function ziffern(string $text, string $wo): array {
        $l = array_values(array_unique(array_filter(array_map('strtoupper', preg_split('/[\s,;]+/u', $text) ?: []))));
        if (count($l) > 30 || array_filter($l, static fn(string $z): bool => preg_match('/^[A-Z0-9._\/*-]{1,12}$/D', $z) !== 1)) throw new \InvalidArgumentException($wo . ': bitte nur Ziffern, mit Komma getrennt, höchstens 30.');
        return $l;
    }
    /** @return list<array{id:string, name:string, g:string, z:string, art:string, da:bool}> */
    public static function suchen(): array { return array_values((array)Einst::lesen('regeln.suchen', [])); }
    public static function merken(string $name, array $s): void {
        $name = trim(mb_substr((string)preg_replace('/\s+/u', ' ', $name), 0, 40));
        if ($name === '') throw new \InvalidArgumentException('Bitte einen Namen für die Suche eingeben.');
        Speicher::schreiben(static function () use ($name, $s): void {
            $l = array_values(array_filter(self::suchen(), static fn(array $x): bool => $x['name'] !== $name));
            if (count($l) >= self::SUCHEN) throw new \InvalidArgumentException('Es gibt schon ' . self::SUCHEN . ' gemerkte Suchen. Bitte zuerst eine löschen.');
            Einst::setzen('regeln.suchen', [...$l, ['id' => bin2hex(random_bytes(4)), 'name' => $name] + $s]);
        });
    }
    public static function vergessen(string $id): void { Speicher::schreiben(static function () use ($id): void { Einst::setzen('regeln.suchen', array_values(array_filter(self::suchen(), static fn(array $x): bool => $x['id'] !== $id))); }); }
}
