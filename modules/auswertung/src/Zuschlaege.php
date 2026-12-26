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
    /** @var array<string, list<array<string,mixed>>> ebm und hzv: Zeilen mit dem Betrag, der gilt */
    public readonly array $zeilen;
    /** @var array<string, array{summe:int, t2:int}> je Bereich die Summe, die gilt, und die aus T2med */
    private array $summen = [];

    /** @param bool $vorquartal erfüllte Voraussetzungen des Vorquartals selbst ausrechnen (nur eine Stufe zurück) */
    public function __construct(public readonly string $quartal, bool $vorquartal = true) {
        $da = [];
        foreach (['ebm', 'hzv'] as $b) if (($e = Einlesen::aktiv($quartal, $b)) !== null) $da[$b] = $e;
        $this->bereiche = $da;
        $this->kv = Regelstand::kv($quartal);
        $this->hzv = Regelstand::hzv($quartal);
        // Mit den Beträgen der Preisliste: Was dort steht, kommt unten nicht noch einmal als Zuschlag dazu
        $kurz = static fn(array $l): array => array_map(static fn(array $x): array => ['vertrag' => $x['vertrag'], 'ziffer' => $x['ziffer'], 'anzahl' => (int)$x['anzahl'], 'summe' => (int)$x['summe'], 'punkte' => (int)$x['punkte']], $l);
        $alle = array_map(Preisliste::zeilen(...), $da); $this->zeilen = $alle; $vor = Einlesen::aktiv(Quartal::minus($quartal, 1), 'ebm');
        foreach ($da as $b => $e) $this->summen[$b] = Preisliste::einlesung($e, $alle[$b]);
        $a = Angaben::quartal($quartal) + Sicherung::angaben($quartal) + Angaben::dauerhaft();
        $ebm = isset($alle['ebm']) ? $kurz($alle['ebm']) : null; if ($vorquartal && !isset($a['krit_vor']) && $ebm !== null && $this->kv !== null && (new Zaehler($ebm))->n($this->kv->daten['faelle']['VF']) > 0 && ($n = (new self(Quartal::minus($quartal, 1), false))->voraussetzungen()) !== null) $a['krit_vor'] = $n;
        $this->ergebnis = Rechnung::rechnen(['quartal' => $quartal, 'kv' => $this->kv?->daten, 'hzv' => $this->hzv?->daten, 'ebm' => $ebm, 'ebm_vor' => $vor === null ? null : $kurz(Preisliste::zeilen($vor)), 'hzv_zeilen' => isset($alle['hzv']) ? $kurz($alle['hzv']) : null,
            'a' => $a, 'eigene' => Angaben::eigene()]);
    }

    /** Erfüllte Voraussetzungen; null, solange eine offene noch etwas ändern würde oder das Quartal läuft */
    private function voraussetzungen(): ?int { $e = $this->ergebnis['kv']; return $e === null || $e['kriterien'] === [] || $this->laufend() || ($e['offen'] > 0 && $e['stufe'] < 1) ? null : $e['erfuellt']; }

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

    /**
     * Der Umsatz, der überall als Hauptzahl steht: Zahlen aus T2med, ergänzte Beträge und Zuschläge, brutto. Verwaltungskosten sind nicht abgezogen; sie stehen nur auf der Seite „Zuschläge“.
     * art = womit gerechnet wurde (Angaben, die fehlen); nur bei gleicher Art darf man zwei Quartale vergleichen. offen = Leistungen, für die weiter ein Betrag fehlt.
     * @return array<string, array{t2:int, ergaenzt:int, dazu:int, ti:int, summe:int, offen:int, gerechnet:bool, art:string, posten:list<array<string,mixed>>, zeilen:list<array{name:string, weg:string, betrag:int}>, fehlt:list<array{feld:string, was:string, fuer:list<string>}>, aus:list<string>, ohne:list<string>, naeherung:list<string>}>
     */
    public function umsatz(): array {
        $aus = []; $dauer = Angaben::dauerhaft();
        foreach (['ebm' => 'kv', 'hzv' => 'hzv'] as $b => $t) {
            if (!isset($this->bereiche[$b])) continue;
            $e = $this->ergebnis[$t]; $s = $this->$t?->daten; $posten = $fehlt = $weg = []; $felder = null;
            foreach ($t === 'kv' ? ['' => $e] : ($e['vertraege'] ?? []) as $v => $x) {
                if ($x === null) continue;
                $wo = $v === '' ? '' : $s['vertraege'][$v]['kurz'];
                foreach ($x['posten'] as $p) $posten[] = ['name' => $wo === '' ? trim($p['ziffer'] . ' ' . $p['name']) : $wo . ': ' . $p['name'], 'quelle' => $s['quellen'][$p['quelle']]] + $p;
                foreach ($x['fehlt'] as $f) $fehlt[] = ['feld' => $f['feld'], 'was' => $f['was'] . ($wo === '' ? '' : ' (' . $wo . ')'), 'fuer' => $f['fuer']];
                foreach ($x['aus'] as $a) $weg[] = ($wo === '' ? '' : $wo . ': ') . $a;
            }
            if ($t === 'kv' && $e !== null) {
                if ($e['ti']['feld'] !== '') $fehlt[] = ['feld' => 'ti_fehlt', 'was' => 'Fehlende TI-Anwendungen', 'fuer' => ['TI-Pauschale']];
                if ($e['ti']['betrag'] > 0) $posten[] = ['name' => 'TI-Pauschale', 'betrag' => $e['ti']['betrag'], 'weg' => [$e['ti']['weg']], 'hinweis' => '', 'sicher' => $s['betraege']['ti']['sicher'], 'quelle' => $s['quellen'][$s['betraege']['ti']['quelle']], 'mit_stand' => ''];
                $felder = array_column($fehlt, 'feld');      // Was jetzt noch kommt, steht nur als „noch nicht drin“ da und macht die Zahl nicht unvergleichbar: Es ist höchstens eine Stufe eines Zuschlags
                $such = array_filter($e['kriterien'], static fn(array $k): bool => $k['stand'] === 'offen' && $k['feld'] !== '');
                if ($e['stufe'] < 1) foreach ($such as $k) $fehlt[] = ['feld' => $k['feld'], 'was' => $k['kurz'], 'fuer' => ['Zuschlag zur Vorhaltepauschale']];
                if (!isset($dauer['aerzte'])) $fehlt[] = ['feld' => 'aerzte', 'was' => 'Zahl der Ärzte', 'fuer' => ['gerechnet ist mit einem Arzt']];
            }
            $ti = $t === 'kv' ? (int)($e['ti']['betrag'] ?? 0) : 0; $dazu = $e === null ? 0 : ($t === 'kv' ? $e['zwischensumme'] : $e['summe']); $felder = array_values(array_unique($felder ?? array_column($fehlt, 'feld'))); sort($felder);
            $aus[$t] = ['t2' => $this->summen[$b]['t2'], 'ergaenzt' => $this->summen[$b]['summe'] - $this->summen[$b]['t2'], 'dazu' => $dazu, 'ti' => $ti, 'summe' => $this->summen[$b]['summe'] + $dazu + $ti,
                'offen' => array_sum(array_map(static fn(array $z): int => $e !== null && $z['dazu'] ? 0 : (int)$z['offen'], $this->zeilen[$b])), 'gerechnet' => $e !== null, 'art' => $e === null ? 'ohne' : 'mit:' . implode(',', [...$felder, ...$e['ohne'] ?? []]),
                'posten' => $posten, 'zeilen' => self::geaendert($this->zeilen[$b]), 'fehlt' => $fehlt, 'aus' => array_values(array_unique($weg)), 'ohne' => $e['ohne'] ?? [], 'naeherung' => array_values(array_unique(array_filter(array_column($posten, 'mit_stand'))))];
        }
        return $aus;
    }
    /** Was die Preisliste an den Zahlen aus T2med ändert, je Vertrag und Ziffer, das Größte zuerst */
    private static function geaendert(array $zeilen): array {
        $aus = [];
        foreach ($zeilen as $z) if (($u = $z['summe'] - $z['t2']) !== 0) {
            $s = $z['vertrag'] . '|' . $z['ziffer']; $aus[$s] ??= ['name' => trim(($z['vertrag'] === '' ? '' : (new Gruppen())->vertrag($z['vertrag']) . ': ') . $z['ziffer'] . ' ' . $z['text']), 'n' => 0, 'betrag' => 0, 'summe' => 0];
            $aus[$s]['n'] += $z['anzahl']; $aus[$s]['betrag'] += $u; $aus[$s]['summe'] += $z['summe'];
        }
        usort($aus, static fn(array $a, array $b): int => abs($b['betrag']) <=> abs($a['betrag']));
        return array_map(static fn(array $x): array => ['name' => $x['name'], 'betrag' => $x['betrag'], 'weg' => Zahl::mal($x['n']) . ', zusammen ' . Zahl::euro($x['summe']) . ($x['betrag'] === $x['summe'] ? '. In T2med ohne Betrag.' : ', in T2med ' . Zahl::euro($x['summe'] - $x['betrag']) . '.')], $aus);
    }
}
