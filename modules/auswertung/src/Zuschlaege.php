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
    /** Zahlen, die auf eine Antwort schließen lassen: Frage → [Teil, Ziffern, Satz]. Nur ein Vorschlag, gerechnet wird damit nie. */
    private const TIPPS = [
        'verah_std' => ['hzv', ['1417'], 'Besuche durch die VERAH (1417) sind %s abgerechnet. Wahrscheinlich ist eine VERAH gemeldet.'],
        'napa' => ['ebm', ['03062', '03063'], 'Besuche durch die NäPa (03062, 03063) sind %s abgerechnet. Wahrscheinlich ist die NäPa genehmigt.'],
        'psycho' => ['hzv', ['35100', '35110'], 'Psychosomatik (35100, 35110) ist in der HZV %s abgerechnet. Wahrscheinlich ist sie auch gemeldet.'],
    ];
    /** Womit der ungefähre Betrag einer offenen Angabe gerechnet wird */
    private const PROBE = ['verah_std' => '19', 'pcm_std' => '19', 'ti_fehlt' => '0', 'randzeiten' => 'ja', 'zirkel' => 'ja', 'krit_vor' => 10, 'labor_fallwert' => 0.0];
    /** Eingang der Rechnung, für die Proben */
    private array $eingang = [];
    /** @var array<string, array{summe:int, t2:int}> je Bereich die Summe, die gilt, und die aus T2med */
    private array $summen = [];

    /** Ein Quartal nur einmal je Anfrage rechnen: Übersicht, Verlauf und Vergleich brauchen dieselben. */
    public static function zu(string $q, bool $vorquartal = true): self { return Merken::je("zuschlaege:$q:" . (int)$vorquartal, static fn(): self => new self($q, $vorquartal)); }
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
        $a = Angaben::quartal($quartal) + Sicherung::angaben($quartal) + Angaben::dauerhaft($quartal) + (Sicherung::mitProgrammen() ? ['programme' => true] : []);
        $ebm = isset($alle['ebm']) ? $kurz($alle['ebm']) : null; if ($vorquartal && !isset($a['krit_vor']) && $ebm !== null && $this->kv !== null && (new Zaehler($ebm))->n($this->kv->daten['faelle']['VF']) > 0 && ($n = self::zu(Quartal::minus($quartal, 1), false)->voraussetzungen()) !== null) $a['krit_vor'] = $n;
        $kurzung = []; foreach ($this->hzv?->daten['vertraege'] ?? [] as $v => $x) if (($x['deckel'] ?? false) && ($y = Angaben::kuerzung((string)$v, $quartal)) !== null) $kurzung[$v] = $y;
        $this->eingang = ['quartal' => $quartal, 'kv' => $this->kv?->daten, 'hzv' => $this->hzv?->daten, 'ebm' => $ebm, 'ebm_vor' => $vor === null ? null : $kurz(Preisliste::zeilen($vor)), 'hzv_zeilen' => isset($alle['hzv']) ? $kurz($alle['hzv']) : null,
            'a' => $a, 'eigene' => Angaben::eigene(), 'dmp' => self::dmp($quartal), 'kuerzung' => $kurzung];
        $this->ergebnis = Rechnung::rechnen($this->eingang);
    }

    /** Dokumentationen in Behandlungsprogrammen aus der T2med-Sicherung; satz = was zu tun ist, wenn sie oder ihr Exportdatum fehlen; weg = dieses Quartal liest der Agent nicht mehr. @return array{liste:?list<array>, stand:string, heute:string, weg:bool, satz:string} */
    private static function dmp(string $q): array {
        $l = Sicherung::letzte(); $d = Sicherung::quartal($q); $da = $l !== null && in_array($q, $l['quartale'], true);
        return ['liste' => $d['dmp'] ?? null, 'stand' => $da ? Sicherung::tag($l['stand']) : (string)($d['dmp_stand'] ?? ''), 'heute' => Quartal::heute(), 'weg' => $l !== null && !$da,
            'satz' => match (true) {
                $l === null => 'Sie stehen in keiner Datei. Zählen kann sie der Agent am T2med-Server aus der Datensicherung (Einrichtung → T2med → Zahlen aus T2med).',
                isset($d['dmp']) => 'Es fehlt, wann sie verschickt wurden. Bitte eine neue Fassung der Zuordnung einspielen (Einrichtung → T2med → Zahlen aus T2med) und dann neu lesen lassen.',
                default => 'Bitte am T2med-Server den Agent aktualisieren und eine neue Fassung der Zuordnung einspielen (Einrichtung → T2med → Zahlen aus T2med).',
            }];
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
    public static function ohneKv(): string {
        if (Einst::land() === null) return 'Das Bundesland der Praxis fehlt noch. Es kommt aus Praxis → Öffnungszeiten.';
        if (Einst::kvOffen()) return 'Für ' . Einst::landName() . ' ist noch keine KV gewählt. Ein Admin wählt sie unter Einstellungen → „Regelpakete“.';
        $name = Einst::landName() ?: 'dieses Bundesland'; $r = Pakete::reihe('kv', (string)Einst::fach(), Einst::kvLand());
        return $r ? 'Im Regelpaket „' . explode(',', end($r)['name'])[0] . '“ stehen noch keine Zuschläge und Prüfschwellen. Deshalb fehlen sie hier, auch die Warnfarben.' : "Für $name fehlen die Regeln der KV. Deshalb gibt es hier keine Zuschläge, Prüfschwellen und Warnfarben.";
    }
    /** Wie viele Angaben fehlen noch? */
    public function fehlen(): int {
        $n = count($this->ergebnis['kv']['fehlt'] ?? []) + (($this->ergebnis['kv']['ti']['feld'] ?? '') !== '' ? 1 : 0);
        $fragen = $this->ergebnis['kv']['fragen'] ?? [];
        foreach ($this->ergebnis['hzv']['vertraege'] ?? [] as $v) { $n += count($v['fehlt']); $fragen += $v['fragen']; }
        return $n + count($fragen);      // eine Frage zählt einmal, auch wenn mehrere Verträge sie stellen
    }
    /** Früheres ganzes Quartal mit eigenem Regelstand: Vorjahr, sonst Vorquartal */
    public function vergleich(): ?self {
        if ($this->laufend() || $this->kv === null) return null;
        foreach ([4, 1] as $n) { $z = self::zu(Quartal::minus($this->quartal, $n)); if ($z->kv !== null && $z->ergebnis['kv'] !== null && !$z->laufend()) return $z; }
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
     * Für den Vergleich zweier Quartale (Kennzahlen::draussen): werte = je Posten [Zuschlag, schon in der Datei], luecken = Posten, für die eine Angabe fehlt, ziffern = je Vertrag und Ziffer [Summe, Leistungen ohne Betrag, Name, Leistungen], gross = mindestens 1 % der Leistungen ohne Betrag.
     * fehlt = Zahlen, die fehlen; fragen = Ja/Nein-Fragen, die nie beantwortet wurden; aus = mit nein beantwortet.
     * @return array<string, array<string,mixed>>
     */
    public function umsatz(): array { return $this->umsatz ??= $this->umsatzRechnen(); }
    private ?array $umsatz = null; private ?array $luecken = null;
    private function umsatzRechnen(): array {
        $aus = []; $dauer = Angaben::dauerhaft($this->quartal);
        foreach (['ebm' => 'kv', 'hzv' => 'hzv'] as $b => $t) {
            if (!isset($this->bereiche[$b])) continue;
            $e = $this->ergebnis[$t]; $s = $this->$t?->daten; $posten = $fehlt = $fragen = $weg = $werte = $luecken = $namen = $gedeckt = [];
            foreach ($t === 'kv' ? ['' => $e] : ($e['vertraege'] ?? []) as $v => $x) {
                if ($x === null) continue;
                $v = (string)$v; $wo = $v === '' ? '' : $s['vertraege'][$v]['kurz']; $vor = $v === '' ? '' : $v . '.';
                foreach ($s['posten'] ?? $s['vertraege'][$v]['posten'] as $p) $namen[$vor . $p['id']] = $wo === '' ? trim(($p['ziffer'] ?? '') . ' ' . $p['name']) : $wo . ': ' . $p['name'];
                foreach ($x['posten'] as $p) { $posten[] = ['name' => $wo === '' ? trim($p['ziffer'] . ' ' . $p['name']) : $wo . ': ' . $p['name'], 'quelle' => $s['quellen'][$p['quelle']]] + $p; $werte[$vor . $p['id']] = [$p['betrag'], 0]; }
                foreach ($x['da'] as $id => $n) $werte[$vor . $id] = [$werte[$vor . $id][0] ?? 0, $n];
                foreach ($x['fehlt'] as $f) { $fehlt[] = ['feld' => $f['feld'], 'was' => $f['was'] . ($wo === '' ? '' : ' (' . $wo . ')'), 'fuer' => $f['fuer'], 'satz' => $f['satz']]; foreach ($f['ids'] as $id) $luecken[$vor . $id] = $f['was']; }
                foreach ($x['fragen'] as $feld => $f) { $was = Angaben::frage($feld, $s['vertraege'][$v]['angaben'] ?? []); $fragen[] = ['feld' => $feld, 'v' => $v, 'wo' => $wo === '' ? 'KV' : $wo, 'was' => $was, 'fuer' => $f['fuer']]; foreach ($f['ids'] as $id) $luecken[$vor . $id] = $was; }
                foreach ($x['aus'] as $a) $weg[] = ($wo === '' ? '' : $wo . ': ') . $a;
                foreach ($s['posten'] ?? $s['vertraege'][$v]['posten'] as $p) {
                    // Freiwillige Zahl: fehlt nur, wenn das andere Quartal eine hat; steht deshalb nicht unter „fehlt“
                    if ($p['art'] === 'angabe' && !isset($werte[$vor . $p['id']]) && !isset($this->eingang['a']["{$p['feld']}.$v"])) $luecken[$vor . $p['id']] = 'Zahl zum Quartal';
                    // Ziffern, die ihren Betrag hier bekommen oder als Lücke zählen, sind nicht noch einmal „ohne Betrag“
                    if (isset($werte[$vor . $p['id']]) || isset($luecken[$vor . $p['id']])) foreach ([$p['ziffer'] ?? '', ...($p['ziffern'] ?? [])] as $n) if ($n !== '') $gedeckt[self::kennung($v, (string)$n)] = true;
                }
            }
            $dmp = [0, 0];       // Dokumentationen (DMP): Zuschlag und Betrag in der Datei. Sie gelten auch für HZV-Patienten, je KV-Fall zählen sie deshalb nicht
            if ($t === 'kv' && $e !== null) {
                // Solange noch verschickt werden darf oder die Zahlen fehlen, ist der Posten nicht mit einem fertigen Quartal vergleichbar
                foreach ($e['dmp']['warten'] as $id => $was) $luecken[$id] ??= $was;
                foreach ($s['posten'] as $p) if ($p['art'] === 'dmp') { $dmp[0] += $werte[$p['id']][0] ?? 0; $dmp[1] += $werte[$p['id']][1] ?? 0; }
                $namen['ti'] = 'TI-Pauschale';
                if ($e['ti']['feld'] !== '') { $fehlt[] = ['feld' => 'ti_fehlt', 'was' => 'Fehlende TI-Anwendungen', 'fuer' => ['TI-Pauschale']]; $luecken['ti'] = 'Fehlende TI-Anwendungen'; }
                if ($e['ti']['betrag'] > 0) { $posten[] = ['name' => 'TI-Pauschale', 'betrag' => $e['ti']['betrag'], 'weg' => [$e['ti']['weg']], 'hinweis' => '', 'sicher' => $s['betraege']['ti']['sicher'], 'quelle' => $s['quellen'][$s['betraege']['ti']['quelle']], 'mit_stand' => '']; $werte['ti'] = [$e['ti']['betrag'], 0]; }
                $such = array_filter($e['kriterien'], static fn(array $k): bool => $k['stand'] === 'offen' && $k['feld'] !== '');
                if ($e['stufe'] < 1) foreach ($such as $k) $fehlt[] = ['feld' => $k['feld'], 'was' => $k['kurz'], 'fuer' => ['Zuschlag zur Vorhaltepauschale']];
                // Reichen die offenen Voraussetzungen für den nächsten Zuschlag, ist sein Betrag noch unsicher
                if ($such && $e['stufe'] < 1 && $e['erfuellt'] + $e['offen'] >= $s['stufen'][$e['stufe'] + 1]) foreach ($s['posten'] as $p) if ($p['art'] === 'zuschlag' && !($p['vorquartal'] ?? false)) $luecken[$p['id']] = implode(', ', array_column($such, 'kurz'));
                if (!isset($dauer['aerzte'])) $fehlt[] = ['feld' => 'aerzte', 'was' => 'Zahl der Ärzte', 'fuer' => ['gerechnet ist mit einem Arzt']];
            }
            $ti = $t === 'kv' ? (int)($e['ti']['betrag'] ?? 0) : 0; $dazu = $e === null ? 0 : ($t === 'kv' ? $e['zwischensumme'] : $e['summe']); $z = self::ziffern($this->zeilen[$b], $e !== null, $gedeckt);
            $aus[$t] = ['t2' => $this->summen[$b]['t2'], 'ergaenzt' => $this->summen[$b]['summe'] - $this->summen[$b]['t2'], 'dazu' => $dazu, 'ti' => $ti, 'summe' => $this->summen[$b]['summe'] + $dazu + $ti, 'gerechnet' => $e !== null,
                'posten' => $posten, 'zeilen' => self::geaendert($this->zeilen[$b]), 'fehlt' => $fehlt, 'fragen' => $fragen, 'aus' => array_values(array_unique($weg)), 'ohne' => $e['ohne'] ?? [], 'naeherung' => array_values(array_unique(array_filter(array_column($posten, 'mit_stand')))),
                'werte' => $werte, 'luecken' => $luecken, 'namen' => $namen, 'dmp' => $e['dmp']['kurz'] ?? '', 'programme' => $dmp] + $z;
        }
        return $aus;
    }
    /** Eine Angabe, wie sie hier wirklich gerechnet ist: von Hand, aus der Datensicherung oder dauerhaft; null = fehlt */
    public function angabe(string $feld): mixed { return $this->eingang['a'][$feld] ?? null; }
    /**
     * Vergütung eines HZV-Vertrags je Eingeschriebenem, brutto, mit Zuschlägen. null = kein Umsatz aus diesem Vertrag.
     * @param array{posten?:list<string>, ziffern?:list<string>} $ohne was der Vertrag nicht mitzählt
     * @return array{summe:int, eingeschrieben:?int, je:?int, unvollstaendig:bool}|null
     */
    public function jeEingeschriebenem(string $v, array $ohne = []): ?array {
        $summe = 0; $da = $offen = false;
        foreach ($this->zeilen['hzv'] ?? [] as $z) if (Gruppen::stamm((string)$z['vertrag']) === $v) { $da = true; if (in_array(Gruppen::schluessel('hzv', (string)$z['ziffer']), array_map(static fn(string $n): string => Gruppen::schluessel('hzv', $n), $ohne['ziffern'] ?? []), true)) continue; $summe += (int)$z['summe']; $offen = $offen || ((int)$z['offen'] > 0 && !($z['dazu'] ?? false)); }
        if (!$da) return null;
        $e = $this->ergebnis['hzv']['vertraege'][$v] ?? null; foreach ($e['posten'] ?? [] as $p) if (!in_array($p['id'], ['kuerzung', ...$ohne['posten'] ?? []], true)) $summe += (int)$p['betrag'];
        $n = isset($this->eingang['a']["e.$v"]) ? (int)$this->eingang['a']["e.$v"] : null;
        return ['summe' => $summe, 'eingeschrieben' => $n, 'je' => $n > 0 ? intdiv($summe, $n) : null, 'unvollstaendig' => $offen || $e === null || $e['fehlt'] !== [] || $e['fragen'] !== []];
    }
    /**
     * Summen je Vertrag und Ziffer und wie viel ohne Betrag bleibt; gross = mindestens 1 % der Leistungen.
     * @param list<array<string,mixed>> $zeilen @param bool $mit Zuschläge sind gerechnet: Ziffern, die dort ihren Betrag bekommen, sind keine Lücke @param array<string,bool> $gedeckt dasselbe je kennung()
     * @return array{offen:int, gross:bool, ziffern:array<string, array{0:int,1:int,2:string,3:int}>}
     */
    public static function ziffern(array $zeilen, bool $mit = false, array $gedeckt = []): array {
        $aus = []; $n = $offen = 0; $g = new Gruppen();
        foreach ($zeilen as $z) {
            $k = self::kennung((string)$z['vertrag'], (string)$z['ziffer']); $o = ($mit && ($z['dazu'] ?? false)) || isset($gedeckt[$k]) ? 0 : (int)$z['offen'];
            $aus[$k] ??= [0, 0, ($z['vertrag'] === '' ? '' : $g->vertrag($z['vertrag']) . ': ') . $z['ziffer'], 0]; $aus[$k][0] += (int)$z['summe']; $aus[$k][3] += (int)$z['anzahl']; $aus[$k][1] += $o; $offen += $o;
            if ((int)$z['summe'] !== 0) $n += max(0, (int)$z['anzahl'] - $o);
        }
        return ['offen' => $offen, 'gross' => $offen > 0 && $offen * 100 >= $offen + $n, 'ziffern' => $aus];
    }

    private static function kennung(string $v, string $z): string { return Gruppen::stamm($v) . '|' . Gruppen::schluessel($v === '' ? 'ebm' : 'hzv', $z); }

    /**
     * Was mangels Angabe noch nicht drin ist, je Vertrag zusammengefasst, mit dem ungefähren Betrag, das Größte zuerst. betrag null = lässt sich nicht rechnen; hoechstens = Obergrenze statt „etwa“.
     * @return list<array{name:string, v:string, teil:string, betrag:int, offen:list<array{feld:string, was:string, fuer:list<string>, frage:bool, betrag:?int, hoechstens:bool, tipp:string}>}>
     */
    public function luecken(): array { return $this->luecken ??= $this->lueckenRechnen(); }
    private function lueckenRechnen(): array {
        $aus = $alle = []; $basis = self::summen($this->ergebnis);
        $probe = function (string $feld, mixed $wert) use ($basis): array {
            $e = $this->eingang; $e['a'] = (is_array($wert) ? $wert : [$feld => $wert]) + $e['a']; $n = self::summen(Rechnung::rechnen($e));
            foreach ($n as $v => $x) $n[$v] = $x - ($basis[$v] ?? 0);
            return $n;
        };
        $fest = [];
        foreach ($this->umsatz() as $t => $u) {
            foreach ($u['fragen'] as $f) {
                $ja = $this->ja($f['feld'], $f['v']); $alle[$t . $f['v']][$f['feld']] = $ja; $fest[$f['feld']] ??= $probe($f['feld'], $ja); $n = $fest[$f['feld']][$f['v']] ?? 0;
                $aus[$t . $f['v']] ??= ['name' => $f['wo'], 'v' => $f['v'], 'teil' => $t, 'betrag' => 0, 'offen' => []]; $aus[$t . $f['v']]['offen'][] = ['feld' => $f['feld'], 'was' => $f['was'], 'fuer' => $f['fuer'], 'frage' => true, 'betrag' => $n > 0 ? $n : null, 'hoechstens' => is_float($ja) || $f['feld'] === 'ti_fehlt', 'tipp' => $this->tipp($f['feld'])];
            }
            $je = $t === 'kv' ? ['' => $u['fehlt']] : array_map(static fn(array $v): array => $v['fehlt'], $this->ergebnis['hzv']['vertraege'] ?? []);
            foreach ($je as $v => $l) foreach ($l as $f) {
                $v = (string)$v; $h = (int)($f['hoechstens'] ?? 0); $n = 0;
                $w = isset(self::PROBE[$f['feld']]) ? [$f['feld'] => self::PROBE[$f['feld']]] : [];
                if ($h > 0) { $stufen = Rechnung::stufen($this->hzv->daten['vertraege'][$v]); $w = $stufen ? array_combine(array_map(static fn(int $i): string => "k$i.$v", range(1, count($stufen))), [...array_fill(0, count($stufen) - 1, 0), $h]) : [$f['feld'] => $h]; }
                if ($w) { $n = $probe('', $w)[$v] ?? 0; $alle[$t . $v] = $w + ($alle[$t . $v] ?? []); }
                $aus[$t . $v] ??= ['name' => $v === '' ? 'KV' : $this->hzv->daten['vertraege'][$v]['kurz'], 'v' => $v, 'teil' => $t, 'betrag' => 0, 'offen' => []];
                $aus[$t . $v]['offen'][] = ['feld' => $f['feld'], 'was' => $f['was'], 'fuer' => $f['fuer'], 'frage' => false, 'betrag' => $n > 0 ? $n : null, 'hoechstens' => $h > 0 || in_array($f['feld'], ['krit_vor', 'labor_fallwert', 'ti_fehlt'], true), 'tipp' => $f['satz'] ?? ''];
            }
        }
        // Zwei Angaben können denselben Zuschlag bringen (Randzeiten oder Qualitätszirkel): zusammen nie mehr, als alle Antworten auf einmal ergeben
        foreach ($aus as $s => &$g) {
            usort($g['offen'], static fn(array $a, array $b): int => (int)$b['betrag'] <=> (int)$a['betrag']); $summe = array_sum($l = array_filter(array_column($g['offen'], 'betrag')));
            $g['betrag'] = count($l) > 1 ? max(max($l), min($summe, $probe('', $alle[$s])[$g['v']] ?? 0)) : $summe;
        }
        unset($g); usort($aus, static fn(array $a, array $b): int => $b['betrag'] <=> $a['betrag']);
        return $aus;
    }
    /** Antwort „ja“ für die Probe; eigene Angaben eines Vertrags kennen ihre Schwelle selbst */
    private function ja(string $feld, string $v): mixed {
        $x = $this->hzv?->daten['vertraege'][$v]['angaben'][$feld] ?? null;
        return self::PROBE[$feld] ?? match ($x['art'] ?? 'ja') { 'wahl' => (string)$x['mindestens'], 'komma' => (float)$x['hoechstens'], default => true };
    }
    /** @return array<string,int> „“ = KV, sonst je Vertrag */
    private static function summen(array $e): array { return ($e['kv'] === null ? [] : ['' => $e['kv']['zwischensumme'] + (int)$e['kv']['ti']['betrag']]) + array_map(static fn(array $v): int => $v['summe'], $e['hzv']['vertraege'] ?? []); }
    /** Vorschlag aus den eigenen Zahlen; '' = keiner */
    public function tipp(string $feld): string {
        if (!isset(self::TIPPS[$feld])) return '';
        // Bei der HZV zählt nur ein Vertrag, der danach fragt (mancher zahlt Psychosomatik jeder Praxis) und dessen Paket die Ziffer kennt: Anderswo kann dieselbe Nummer etwas anderes heißen
        [$b, $ziffern, $satz] = self::TIPPS[$feld]; $wer = $b === 'hzv' ? array_filter(Angaben::wer(Angaben::vertraege())[$feld] ?? [], static fn(int|string $v): bool => self::kennt((string)$v, $ziffern), ARRAY_FILTER_USE_KEY) : null;
        $n = array_sum(array_map(static fn(array $z): int => in_array($z['ziffer'], $ziffern, true) && ($wer === null || isset($wer[Gruppen::stamm((string)$z['vertrag'])])) ? (int)$z['anzahl'] : 0, $this->zeilen[$b] ?? []));
        return $n > 0 ? sprintf($satz, Zahl::mal($n)) : '';
    }
    /** Steht eine dieser Ziffern im Paket des Vertrags, einzeln oder in einer Suche? @param list<string> $ziffern */
    private static function kennt(string $v, array $ziffern): bool {
        $r = Pakete::reihe('hzv', (string)Einst::fach(), (string)Einst::land(), $v); $d = $r ? end($r) : []; $da = array_map('strval', [...array_keys($d['ziffern'] ?? []), ...array_keys($d['preise'] ?? [])]);
        array_walk_recursive($d, static function (mixed $x) use (&$da): void { if (is_string($x) && preg_match('/^\d{1,6}$/D', $x)) $da[] = $x; });
        return array_intersect(array_map(static fn(string $z): string => ltrim($z, '0'), $ziffern), array_map(static fn(string $z): string => ltrim($z, '0'), $da)) !== [];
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
