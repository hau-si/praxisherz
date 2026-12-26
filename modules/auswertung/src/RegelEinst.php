<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Angaben der Praxis zu den Hinweisen je Patient: ausgeschaltete Regeln, Genehmigungen, eigene Ziffern, gemerkte Suchen. Keine Patientendaten. */
final class RegelEinst {
    /** Eigene Ziffern, die in keinem amtlichen Verzeichnis stehen: Gruppe → [Name, Erklärung] */
    public const EIGENE = ['dmp' => ['Ziffern der DMP-Dokumentation', 'zum Beispiel die Nummern, mit denen Sie Einschreibung und Folgedokumentation abrechnen'],
        'goae_blut' => ['Privatlabor mit Blutentnahme', 'GOÄ-Ziffern, zu denen immer Blut abgenommen wird'], 'goae_weg' => ['Wegegeld bei Privatpatienten', 'So heißt das Wegegeld in Ihren Rechnungen']];
    public const SUCHEN = 12;

    /** Für Patientenhinweise. @return array{aus:list<string>, qualifikationen:list<string>, gruppen:array<string,list<string>>} */
    public static function alle(): array { return ['aus' => (array)Einst::lesen('regeln.aus', []), 'qualifikationen' => (array)Einst::lesen('regeln.genehmigung', []), 'gruppen' => (array)Einst::lesen('regeln.eigene', [])]; }

    public static function schalten(string $regel, bool $an): void {
        if (!isset(array_column(array_filter(Patienten::paket()['regeln'] ?? [], static fn(array $r): bool => $r['an']), null, 'kennung')[$regel])) throw new \InvalidArgumentException('Diese Regel gibt es nicht.');
        $aus = array_values(array_diff(self::alle()['aus'], [$regel])); if (!$an) $aus[] = $regel;
        sort($aus); Einst::setzen('regeln.aus', $aus);
    }
    /** @param array<array-key,mixed> $genehmigung @param array<array-key,mixed> $eigene Gruppe → Text */
    public static function angaben(array $genehmigung, array $eigene): void {
        $q = array_values(array_intersect(array_map('strval', array_keys(Patienten::paket()['qualifikationen'] ?? [])), array_filter($genehmigung, 'is_string'))); $e = [];
        foreach (self::EIGENE as $g => [$name]) if ($l = self::ziffern(is_string($eigene[$g] ?? null) ? $eigene[$g] : '', $name)) $e[$g] = $l;
        Speicher::schreiben(static function () use ($q, $e): void { Einst::setzen('regeln.genehmigung', $q); Einst::setzen('regeln.eigene', $e); });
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
        $name = trim(mb_substr((string)preg_replace('/\s+/u', ' ', $name), 0, 40)); $l = self::suchen();
        if ($name === '') throw new \InvalidArgumentException('Bitte einen Namen für die Suche eingeben.');
        $l = array_values(array_filter($l, static fn(array $x): bool => $x['name'] !== $name));
        if (count($l) >= self::SUCHEN) throw new \InvalidArgumentException('Es gibt schon ' . self::SUCHEN . ' gemerkte Suchen. Bitte zuerst eine löschen.');
        Einst::setzen('regeln.suchen', [...$l, ['id' => bin2hex(random_bytes(4)), 'name' => $name] + $s]);
    }
    public static function vergessen(string $id): void { Einst::setzen('regeln.suchen', array_values(array_filter(self::suchen(), static fn(array $x): bool => $x['id'] !== $id))); }
}
