<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Holt für ein Quartal Regelstand, Statistik und Angaben und lässt Rechnung rechnen. Das Quartal der Datei bestimmt den Stand, nie das heutige Datum. */
final class Zuschlaege {
    public readonly ?Regelstand $kv; public readonly ?Regelstand $hzv;
    /** @var array{kv:?array, hzv:?array} */
    public readonly array $ergebnis;
    /** @var array<string, array<string,mixed>> eingelesene Bereiche dieses Quartals */
    public readonly array $bereiche;
    /** @var array<string, array{summe:int, t2:int}> je Bereich die Summe, die gilt, und die aus T2med */
    private array $summen = [];

    public function __construct(public readonly string $quartal) {
        $da = [];
        foreach (['ebm', 'hzv'] as $b) if (($e = Einlesen::aktiv($quartal, $b)) !== null) $da[$b] = $e;
        $this->bereiche = $da;
        $this->kv = Regelstand::kv($quartal);
        $this->hzv = Regelstand::hzv($quartal);
        // Mit den Beträgen der Preisliste: Was dort steht, kommt unten nicht noch einmal als Zuschlag dazu
        $z = static fn(?array $e): ?array => $e === null ? null : array_map(static fn(array $x): array => ['vertrag' => $x['vertrag'], 'ziffer' => $x['ziffer'], 'anzahl' => (int)$x['anzahl'], 'summe' => (int)$x['summe'], 'punkte' => (int)$x['punkte']], Preisliste::zeilen($e));
        foreach ($da as $b => $e) $this->summen[$b] = Preisliste::einlesung($e);
        $this->ergebnis = Rechnung::rechnen(['quartal' => $quartal, 'kv' => $this->kv?->daten, 'hzv' => $this->hzv?->daten, 'ebm' => $z($da['ebm'] ?? null), 'ebm_vor' => $z(Einlesen::aktiv(Quartal::minus($quartal, 1), 'ebm')), 'hzv_zeilen' => $z($da['hzv'] ?? null),
            'a' => Angaben::quartal($quartal) + Sicherung::angaben($quartal) + Angaben::dauerhaft(), 'eigene' => Angaben::eigene()]);
    }

    public function laufend(): bool { foreach ($this->bereiche as $e) if ((int)$e['voll'] !== 1) return true; return false; }
    /** Warum nichts gerechnet wird; '' = es wird gerechnet */
    public function grund(): string {
        if ($this->kv !== null) return '';
        if (!isset(Pakete::faecher()[(string)Einst::fach()])) return 'Für Ihre Fachrichtung gibt es noch keine Regeln.';
        $erster = Regelwerk::ab('kv')[0] ?? null; if ($erster === null) return self::ohneKv();
        return 'Für das ' . Quartal::name($this->quartal) . ' sind die Abrechnungsregeln nicht geprüft. Deshalb rechnet Praxisherz hier nichts dazu. Geprüft sind sie ab dem ' . Quartal::name($erster) . '.';
    }
    public static function ohneKv(): string { return Einst::land() === null ? 'Das Bundesland der Praxis fehlt noch. Es kommt aus Praxis → Öffnungszeiten.' : 'Für ' . (Einst::landName() ?: 'dieses Bundesland') . ' fehlen die Regeln der KV. Deshalb gibt es hier keine Zuschläge, Prüfschwellen und Warnfarben.'; }
    /** Wie viele Angaben fehlen noch? */
    public function fehlen(): int {
        $n = count($this->ergebnis['kv']['fehlt'] ?? []) + (($this->ergebnis['kv']['ti']['feld'] ?? '') !== '' ? 1 : 0);
        foreach ($this->ergebnis['hzv']['vertraege'] ?? [] as $v) $n += count($v['fehlt']);
        return $n;
    }
    /** Früheres ganzes Quartal mit eigenem Regelstand: Vorjahr, sonst Vorquartal */
    public function vergleich(): ?self {
        if ($this->laufend() || $this->kv === null) return null;
        foreach ([4, 1] as $n) { $z = new self(Quartal::minus($this->quartal, $n)); if ($z->kv !== null && $z->ergebnis['kv'] !== null && !$z->laufend()) return $z; }
        return null;
    }
    /** Schätzung für EBM und HZV zusammen: Statistik, dazu und Abzüge. ergaenzt = was Praxisherz an der Statistik geändert hat, schon in datei. @return array<string, array{datei:int, ergaenzt:int, dazu:int, abzug:int, summe:int}> */
    public function gesamt(): array {
        $aus = [];
        foreach (['ebm' => 'kv', 'hzv' => 'hzv'] as $b => $t) {
            if (!isset($this->bereiche[$b]) || ($e = $this->ergebnis[$t]) === null) continue;
            $datei = $this->summen[$b]['summe'];
            [$dazu, $satz] = $t === 'kv' ? [$e['zwischensumme'], $e['vk_satz']] : [$e['summe'], $e['satz']];
            $abzug = $e['abzug_alles'] ?? -(int)round(($datei + $dazu) * $satz / 100); $ti = $t === 'kv' ? (int)$e['ti']['betrag'] : 0;
            $aus[$b] = ['datei' => $datei, 'ergaenzt' => $datei - $this->summen[$b]['t2'], 'dazu' => $dazu, 'abzug' => $abzug, 'ti' => $ti, 'summe' => $datei + $dazu + $abzug + $ti];
        }
        return $aus;
    }
}
