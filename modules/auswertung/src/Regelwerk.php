<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Setzt die Schichten zusammen: Bund, darüber die KV des Landes, daneben je HZV-Vertrag ein eigenes Paket. Heraus kommt, womit die übrigen Klassen rechnen: Regeln je Patient (hinweise), Vergütung (kv, hzv) und Statistik.
 * Kein Vertrag kennt den anderen: Gruppen, Ziffern und Beträge eines Vertrags heißen intern „<Vertrag>.<Name>“ bzw. stehen unter dem Vertrag. Fehlt eine Schicht, fehlt ihr Teil; nichts springt dafür ein.
 */
final class Regelwerk {
    /** Darin müssen Regeln gleicher Kennung aus zwei Verträgen übereinstimmen: Es ist dieselbe Frage. Alles andere (Ziffern, Bedingung, Begründung, Quelle) darf je Vertrag anders sein. */
    private const GLEICH = ['art', 'wichtigkeit', 'rang', 'bereich', 'versorgung', 'frage', 'name', 'nein', 'an', 'qualifikation', 'quartale_min', 'form'];
    private const DIAGNOSE = ['diagnose', 'diagnose_auch', 'diagnose_nicht', 'diagnose_fehlt', 'diagnose_vorher'];

    // ---- Pakete dieser Praxis
    /** @return array{0:?array, 1:?array, 2:array<string,array>} Bund, KV und die benutzten HZV-Verträge, wie sie im Quartal gelten; ein beendeter Vertrag („bis“) fehlt danach */
    private static function schichten(string $q): array { return Merken::je("schichten:$q", static fn(): array => self::lesen($q)); }
    private static function lesen(string $q): array {
        $f = (string)Einst::fach(); $l = (string)Einst::land(); $hzv = [];
        foreach (Einst::geltend($q) as $v) if (($d = Pakete::zum(Pakete::reihe('hzv', $f, $l, $v), $q)) !== null) $hzv[$v] = ['kranz' => Pakete::kranz($l, $v, $q)] + $d;
        return [Pakete::zum(Pakete::reihe('bund', $f), $q), $l === '' ? null : Pakete::zum(Pakete::reihe('kv', $f, Einst::kvLand()), $q), $hzv];
    }
    private static function gemerkt(string $was, string $q, callable $bau): mixed {
        return Merken::je("$was:$q", static fn(): mixed => $bau(...self::schichten($q)));
    }
    /** Regeln je Patient; null = keine Fachrichtung mit Paket */
    public static function regeln(string $q): ?array { return self::gemerkt('regeln', $q, static fn(?array $b, ?array $kv, array $hzv): ?array => $b === null ? null : self::hinweise($b, $kv, $hzv)); }
    /** Rechnet die Praxis hier HZV-Regeln? Sonst bleiben alle HZV-Teile weg. */
    public static function mitHzv(): bool { return Einst::vertraege() !== []; }
    /** Prüfschwellen der KV; vor dem ersten Paket gelten die ältesten, denn sie bestehen länger als die Pakete. @return array<string,mixed>|null */
    public static function pruefung(string $q): ?array { $d = self::schichten($q)[1]; return isset($d['pruefung']) ? ['quelle' => $d['quellen'][$d['pruefung']['quelle']]] + $d['pruefung'] : null; }
    /** Bis wann eine DMP-Dokumentation verschickt sein muss, laut KV-Paket; leer = keine Frist bekannt. @return list<array{id:string, name:string, quelle:string, programme?:list<string>, tage?:int, monat?:int, tag?:int, hinweis?:string}> */
    public static function dmpFristen(string $q): array { return self::schichten($q)[1]['dmp']['fristen'] ?? []; }
    /** Tage nach Quartalsende: bis wann eine Dokumentation da sein soll, und bis wann sie sich nachreichen lässt. Nach dem KV-Paket, sonst die bekannten Fristen. @return array{0:int, 1:int} */
    public static function dmpTage(): array {
        return Merken::je('dmp-tage', static function (): array {
            $d = self::schichten(Quartal::laufend())[1]['dmp'] ?? []; $t = array_column($d['fristen'] ?? [], 'tage', 'id'); $bis = (int)($t[$d['bezahlt_bis'] ?? ''] ?? DmpStand::FRIST);
            return [$bis, max($bis, (int)($t[$d['verfallen']['folge'] ?? ''] ?? DmpStand::KORREKTUR))];
        });
    }
    /** Behandlungsprogramme mit ihren Diagnosen und Altersgrenzen, Bund und Land zusammen, ohne gesperrte; leer = nichts bekannt. @return array<string, array{icd:list<string>, aus?:list<string>, pruefen:string, alter_ab?:int, erwachsen_ab?:int, frauen_ab?:int, maenner_ab?:int}> */
    public static function dmpProgramme(string $q): array { return self::regeln($q)['dmp_programme'] ?? []; }
    /** Dasselbe für den Agent: nur, was er zum Zählen braucht. zaehlt = nach welcher Frist eine Dokumentation sicher fehlt */
    public static function dmpVorgaben(string $q): array {
        $v = self::schichten($q)[1]['dmp']['verfallen'] ?? [];
        return ['fristen' => array_map(static fn(array $f): array => array_intersect_key($f, ['id' => 1, 'tage' => 1, 'monat' => 1, 'tag' => 1]), self::dmpFristen($q))] + (isset($v['erst'], $v['folge']) ? ['zaehlt' => ['erst' => $v['erst'], 'folge' => $v['folge']]] : []);
    }
    /** Letzter Tag einer Frist für ein Dokumentationsquartal @param array{tage?:int, monat?:int, tag?:int} $f */
    public static function fristTag(array $f, string $q): string {
        return isset($f['tage']) ? (new \DateTimeImmutable(Quartal::ende($q)))->modify("+{$f['tage']} days")->format('Y-m-d') : (new \DateTimeImmutable(Quartal::beginn($q)))->modify('+' . ($f['monat'] - 1) . ' months')->format('Y-m-') . sprintf('%02d', $f['tag']);
    }
    /** Bis zum wievielten Tag nach dem Quartalsende die KV die Abrechnung haben will. @return ?array<string,mixed> */
    public static function abgabe(string $q): ?array { return self::schichten($q)[1]['abgabe'] ?? null; }
    /** HZV-Verträge, deren Chronikerpauschale mehrere Kontakte im Quartal braucht (Abschnitt „liste_kontakte“). @return array<string,array<string,mixed>> Vertrag → Abschnitt, Kurzname, Betrag */
    public static function mehrKontakte(string $q): array {
        $aus = []; foreach (self::schichten($q)[2] as $v => $d) if (isset($d['liste_kontakte'])) $aus[(string)$v] = $d['liste_kontakte'] + ['kurz' => $d['kurz'], 'preis' => $d['ziffern'][$d['liste_kontakte']['ziffer']]['betrag'] ?? null];
        return $aus;
    }
    /** Ältester Stand der KV */
    public static function erster(): ?array { $q = self::ab('kv')[0] ?? null; return $q === null ? null : self::kv($q); }
    /** Ein Abschnitt der benutzten Verträge. @return array<string,mixed> Kurzname des Vertrags → Inhalt */
    public static function texte(string $abschnitt): array { $aus = []; foreach (self::schichten(Quartal::laufend())[2] as $d) if (isset($d[$abschnitt])) $aus[$d['kurz']] = $d[$abschnitt]; return $aus; }
    /** Regel der KV bei nur einer Dauerkrankheit (Abschnitt „versorgungsregel“ im Paket Bund); betraege = Alter → Betrag in Milliardstel Euro, leer ohne Punktwert der KV. @return ?array<string,mixed> */
    public static function versorgung(): ?array {
        [$b, $kv] = self::schichten(Quartal::laufend()); $x = $b['versorgungsregel'] ?? null; if ($x === null) return null;
        $x['quellen'] = array_map(static fn(array $q): array => $b['quellen'][$q['quelle']] + $q, [$x, ...$x['dazu'] ?? []]); $pw = $kv['betraege']['punktwert']['wert'] ?? null;
        $x['betraege'] = $pw === null ? [] : array_map(static fn(int $n): int => (int)round($n * $pw * Zahl::EURO), $x['punkte']);
        return $x;
    }
    /** Voraussetzungen der Chronikerpauschalen: „“ = KV (EBM), dann je benutztem Vertrag. @return array<string, array<string,mixed>> Kurzname → Abschnitt „chronikerregel“, die Quellen ausgeschrieben */
    public static function chroniker(): array {
        $aus = []; [$b, $kv, $hzv] = self::schichten(Quartal::laufend());
        foreach (['' => $b] + array_column($hzv, null, 'kurz') as $n => $d) if (isset($d['chronikerregel'])) { $x = $d['chronikerregel']; $x['quellen'] = array_map(static fn(array $q): array => $d['quellen'][$q['quelle']] + $q, [$x, ...$x['dazu'] ?? []]); $aus[(string)$n] = $x; }
        // Was die KV des Landes dazu festlegt, zum Beispiel wie lange das H bleibt
        if (isset($aus[''], $kv['chronikerregel'])) { $x = $kv['chronikerregel']; $aus['']['besonderheit'] = trim(($aus['']['besonderheit'] ?? '') . ' ' . $x['besonderheit']); $aus['']['quellen'][] = $kv['quellen'][$x['quelle']] + $x; }
        return $aus;
    }
    /** Womit die benutzten Verträge Kontakte und Chroniker zählen. @return array{kontakt:list<string>, grund:list<string>, chroniker:list<string>} */
    public static function zaehlen(string $q): array {
        $aus = ['kontakt' => [], 'grund' => [], 'chroniker' => []];
        foreach (self::schichten($q)[2] as $d) { $auch = array_merge([], ...array_column($d['posten'] ?? [], 'auch')); foreach (['kontakt' => $d['kontakte'] ?? [], 'grund' => [...$d['kontakte'] ?? [], ...$auch], 'chroniker' => $d['chroniker'] ?? []] as $n => $l) $aus[$n] = array_values(array_unique([...$aus[$n], ...$l])); }
        return $aus;
    }
    /** Gesuchte Ziffern einer Leistung in einheitlicher Schreibweise; bei der HZV je Vertrag, unter „*“ alle zusammen (nur wo der Vertrag nicht bekannt ist). @return array{ebm:array<string,bool>, hzv:array<string,array<string,bool>>} */
    public static function suche(array $paket, string $id): array {
        $s = $paket['suche'][$id] ?? ['ebm' => [], 'hzv' => []]; $aus = ['ebm' => [], 'hzv' => ['*' => []]];
        foreach (Ziffernsuche::auf($paket, $s['ebm']) as $z) $aus['ebm'][Patientenhinweise::norm($z, 'ebm')] = true;
        foreach ($s['hzv'] as $v => $l) foreach (Ziffernsuche::auf($paket, $l) as $z) $aus['hzv'][$v][$n = Patientenhinweise::norm($z, 'hzv')] = $aus['hzv']['*'][$n] = true;
        return $aus;
    }
    /** Ab wann gelten die Stände? @return list<string> Quartale, das älteste zuerst */
    public static function ab(string $teil): array {
        $f = (string)Einst::fach(); $l = (string)Einst::land(); $r = [];
        if ($teil === 'hzv') { foreach (Einst::vertraege() as $v) $r[] = Pakete::reihe('hzv', $f, $l, $v); $r = array_values(array_filter($r)); $erst = $r ? min(array_map(self::beginn(...), $r)) : ''; if ($r && ($kv = array_values(array_filter(Pakete::reihe('kv', $f, Einst::kvLand()), static fn(array $d): bool => isset($d['posten']))))) { $r[] = $kv; $erst = max($erst, self::beginn($kv)); } }
        else { $r = [Pakete::reihe('bund', $f), $l === '' ? [] : array_values(array_filter(Pakete::reihe('kv', $f, Einst::kvLand()), static fn(array $d): bool => isset($d['posten'])))]; if (!$r[0] || !$r[1]) return []; $erst = max(self::beginn($r[0]), self::beginn($r[1])); }
        $aus = []; foreach ($r as $x) foreach ([...array_column($x[0]['frueher'] ?? [], 'ab'), ...array_column($x, 'von')] as $von) if ($von >= $erst) $aus[$von] = true;
        ksort($aus); return array_map('strval', array_keys($aus));
    }
    /** Erstes Quartal, das diese Reihe beschreibt */
    private static function beginn(array $reihe): string { return min([$reihe[0]['von'], ...array_column($reihe[0]['frueher'] ?? [], 'ab')]); }
    /** Das Paket, wie es im Quartal galt: ab „von“ unverändert, davor nach seinem Abschnitt „frueher“, sonst null. Nur für die Vergütung; Regeln je Patient bleiben, wie sie sind. */
    public static function damals(?array $d, string $q): ?array {
        if ($d === null || $d['von'] <= $q) return $d;
        foreach ($d['frueher'] ?? [] as $e) if ($e['ab'] <= $q && $q <= $e['bis']) return self::frueher($d, $e);
        return null;
    }
    /** Ein früherer Zeitraum: Der Eintrag nennt nur, was anders war (null = gab es nicht). Was unter „naeherung“ steht, ist für diese Zeit nicht belegt und sagt das überall. */
    private static function frueher(array $d, array $e): array {
        $alt = $d['quellen']; foreach ($e['quellen'] ?? [] as $k => $n) $d['quellen'][$k] = $alt[$n];
        $ab = static function (array $x, string $id, ?array $neu) use ($e, $alt, &$d): array {
            $x = array_replace($x, $neu ?? []);
            if (($q = $e['naeherung'][$id] ?? null) === null) return $x;
            if (isset($x['quelle'])) { if ($neu === null) { $d['quellen']['stand.' . $x['quelle']] = $alt[$x['quelle']]; $x['quelle'] = 'stand.' . $x['quelle']; } }
            elseif ($d['art'] === 'hzv') { $d['quellen']['stand.anlage'] = $alt['anlage']; $x['quelle'] = 'stand.anlage'; }
            return ['sicher' => ($x['sicher'] ?? '') === 'unsicher' ? 'unsicher' : 'naeherung', 'mit_stand' => $q, 'hinweis' => trim(($x['hinweis'] ?? '') . ' Näherung: gerechnet wie im ' . Quartal::name($q) . ', für dieses Quartal liegt kein Beleg vor.')] + $x;
        };
        foreach ($d['posten'] as $i => $p) if (array_key_exists($p['id'], $e['posten'] ?? []) && $e['posten'][$p['id']] === null) unset($d['posten'][$i]); else $d['posten'][$i] = $ab($p, $p['id'], $e['posten'][$p['id']] ?? null);
        // Was es nur damals gab, steht dort vollständig mit seiner Art
        foreach ($e['posten'] ?? [] as $id => $p) if (isset($p['art']) && !in_array((string)$id, array_column($d['posten'], 'id'), true)) $d['posten'][] = $ab(['id' => (string)$id], (string)$id, $p);
        $d['posten'] = array_values($d['posten']);
        foreach (['betraege', 'hzv_kosten'] as $n) foreach ($d[$n] ?? [] as $k => $x) $d[$n][$k] = $ab($x, (string)$k, $e['betraege'][$k] ?? null);
        foreach (['zuschlaege', 'sicherstellung'] as $n) if (isset($e[$n])) $d[$n] = array_replace($d[$n] ?? [], $e[$n]);
        return ['von' => $e['ab'], 'geprueft_bis' => $e['bis']] + (isset($e['stand']) ? ['stand' => $e['stand']] : []) + $d;
    }
    public static function kv(string $q): ?array { return (self::ab('kv')[0] ?? '9') > $q ? null : self::gemerkt('kv', $q, static function (?array $b, ?array $kv) use ($q): ?array { [$b, $kv] = [self::damals($b, $q), self::damals($kv, $q)]; return $b === null || !isset($kv['posten']) ? null : self::kvStand($b, $kv); }); }
    public static function hzv(string $q): ?array {
        return (self::ab('hzv')[0] ?? '9') > $q ? null : self::gemerkt('hzv', $q, static fn(?array $b, ?array $kv, array $hzv): ?array => ($hzv = array_filter(array_map(static fn(array $d): ?array => self::damals($d, $q), $hzv))) ? self::hzvStand(self::damals($kv, $q), $hzv) : null);
    }
    /** Grobe Leistungen, Namen und Bezugsziffern für die Statistik: Bund und alle Verträge des Landes, auch die nicht benutzten (mit unbelegter Kennung nur, wenn sie vorkommen). @return array{bund:?array, hzv:array<string,array>} */
    public static function statistik(?string $fach, ?string $land): array {
        $hzv = []; $q = Quartal::laufend(); $fach = (string)$fach; $land = (string)$land;
        $wohl = $land === (string)Einst::land() && $fach === (string)Einst::fach() ? array_diff_key(Pakete::zuordnung($land, $fach), array_flip([...Einst::vertraege(), ...Einst::vorkommen()])) : [];
        foreach (array_diff_key(Pakete::vertraege($land, $fach), $wohl) as $v => $_) {
            $d = Pakete::zum(Pakete::reihe('hzv', $fach, $land, $v), $q); $namen = [];
            foreach ($d['ziffern'] ?? [] as $z => $x) if (isset($x['name'])) foreach ([(string)$z, ...($x['auch'] ?? [])] as $s) $namen[Gruppen::schluessel('hzv', $s)] = $x['name'];
            $hzv[$v] = ['namen' => $namen] + $d;
        }
        return ['bund' => Pakete::zum(Pakete::reihe('bund', $fach), $q), 'hzv' => $hzv];
    }
    /** Vergleichswerte. @param string $was honorar | ziffern @return ?array mit „bund“ = true, wenn sie bundesweit gelten */
    public static function vergleich(string $was): ?array {
        [$b, $kv] = self::schichten(Quartal::laufend());
        foreach ([$kv, $b] as $i => $d) if (isset($d['vergleich'][$was])) return $d['vergleich'][$was] + ['bund' => $i === 1];
        return null;
    }
    /** Bundesweite Werte daneben, auch wenn es eigene der KV gibt */
    public static function vergleichBund(string $was): ?array { return self::schichten(Quartal::laufend())[0]['vergleich'][$was] ?? null; }
    /** Angaben der Prüfungsstelle dieses Landes; null = keine bekannt, dann auch keine Warnfarben. @return array{stelle:string, ziffern:string, gruppen:string}|null */
    public static function stelle(): ?array { return self::schichten(Quartal::laufend())[1]['pruefung']['statistik'] ?? null; }
    /** Was in den Abrechnungsnachweisen dieses Landes steht (Pakete, „nachweis“), auch für nicht gewählte Verträge. Die eigenen Bezeichnungen gehen vor; dazu kommen die der anderen Verträge, denn die HÄVG benutzt viele mehrfach, und eine, die nicht vorkommt, schadet nicht. Gleiche Kennung heißt gleiche Leistung. Eine fremde Bezeichnung mit eigener Kennung bringt höchstens Ziffern mit, nie einen Posten; nur wo ein Vertrag gar keine eigenen nennt, gelten P2 und P3 von anderen. @return array<string, array<string,mixed>> */
    public static function nachweise(): array { return Merken::je('nachweise', self::nachweisWorte(...)); }
    private static function nachweisWorte(): array {
        $aus = []; $land = (string)Einst::land(); $fach = (string)Einst::fach(); $fremd = [];
        foreach (Pakete::vertraege($land, $fach) as $v => $_) { $r = Pakete::reihe('hzv', $fach, $land, (string)$v); $d = end($r); foreach ($d['merkmale'] ?? [] as $m) if (!empty($m['fremd'])) $fremd[] = $m + ['vertrag' => (string)$v]; if (isset($d['nachweis'])) $aus[(string)$v] = ['name' => $d['name'], 'kurz' => $d['kurz'], 'qm' => $d['merkmale'] ?? []] + $d['nachweis'] + ['kassen' => [], 'zeilen' => [], 'gruende' => []]; }
        foreach ($aus as $v => $x) $aus[$v]['qm'] = [...$x['qm'], ...array_filter($fremd, static fn(array $m): bool => $m['vertrag'] !== (string)$v)];      // was im Nachweis eines anderen Vertrags steht
        return array_map(static function (array $x) use ($aus): array {
            $n = count($x['zeilen']); $wo = array_flip(array_column($x['zeilen'], 'id')); $buch = Bescheid::buch(array_column($x['zeilen'], 'texte', 'id')); $gruende = array_column($x['gruende'], null, 'id');
            foreach ($aus as $y) {
                foreach ($y['zeilen'] as $z) {
                    $neu = array_values(array_filter($z['texte'], static fn(string $t): bool => !isset($buch[Bescheid::norm($t)]))); foreach ($neu as $t) $buch[Bescheid::norm($t)] = $z['id'];
                    if (!isset($wo[$z['id']])) { if (!$neu) continue; $wo[$z['id']] = count($x['zeilen']); $x['zeilen'][] = ['id' => $z['id'], 'texte' => []] + ($n === 0 && in_array($z['posten'] ?? '', ['p2', 'p3'], true) ? ['posten' => $z['posten']] : []); }
                    $i = $wo[$z['id']]; $x['zeilen'][$i]['texte'] = [...$x['zeilen'][$i]['texte'], ...$neu]; if ($i >= $n && isset($z['ziffern']) && !isset($x['zeilen'][$i]['posten'])) $x['zeilen'][$i] += ['ziffern' => $z['ziffern']];
                }
                $gruende += array_column($y['gruende'], null, 'id');
            }
            return ['gruende' => array_values($gruende)] + $x;
        }, $aus);
    }
    /** Alle fünfstelligen Ziffern, die in den Paketen dieses Landes oder in den eigenen Statistiken stehen, ohne Buchstaben. Eine andere Zahl auf einem Bescheid gilt nicht als Ziffer. @return array<array-key, true> */
    public static function ziffern(): array {
        $aus = []; $f = (string)Einst::fach(); $l = (string)Einst::land(); $nimm = static function (mixed $x) use (&$aus): void { if (is_string($x) || is_int($x)) if (preg_match('/^(\d{5})[A-Z]*$/D', (string)$x, $m) === 1) $aus[$m[1]] = true; };
        $geh = static function (array $d) use (&$geh, $nimm): void { foreach ($d as $k => $x) { if (is_string($k) || $k >= 10000) $nimm($k); if (is_array($x)) $geh($x); elseif (is_string($x)) $nimm($x); } };
        $geh(Pakete::reihe('bund', $f)); $geh(Pakete::reihe('kv', $f, Einst::kvLand())); foreach (Pakete::vertraege($l, $f) as $v => $_) $geh(Pakete::reihe('hzv', $f, $l, (string)$v));
        foreach (Speicher::zeilen('SELECT DISTINCT ziffer FROM zeilen') as $z) $nimm($z['ziffer']);
        return $aus;
    }
    /** Aufbau des Honorarbescheids der KV (Paket, „bescheid“); null = nicht bekannt */
    public static function bescheid(): ?array { $r = Pakete::reihe('kv', (string)Einst::fach(), Einst::kvLand()); return $r ? end($r)['bescheid'] ?? null : null; }
    public static function pruefzeiten(): ?array { return self::schichten(Quartal::laufend())[0]['pruefzeiten'] ?? null; }
    /** Vertrag, der Gespräche auf einen Anteil der Patienten begrenzt. @return array{vertrag:string, kurz:string, name:string, prozent:?int, ziffern:list<string>, grund:list<string>, quelle:string}|null prozent null = für dieses Quartal nicht geprüft */
    public static function grenze(string $q): ?array {
        foreach (self::schichten($q)[2] as $v => $x) foreach ($x['posten'] ?? [] as $p) if (isset($p['anteil'])) return ['vertrag' => (string)$v, 'kurz' => $x['kurz'], 'name' => $x['name'], 'prozent' => min($x['von'], $p['anteil_ab'] ?? $x['von']) <= $q ? (int)$p['anteil'] : null, 'ziffern' => $p['zaehler'], 'satz' => (string)($p['satz'] ?? ''), 'grund' => [...$x['kontakte'] ?? [], ...$p['auch'] ?? []], 'quelle' => 'HZV-Vertrag ' . $x['name'] . (preg_match('/\bAnlage \d+[a-z]?\b/u', $x['quellen']['anlage']['name'], $m) === 1 ? ', ' . $m[0] : '') . ', Stand ' . $x['stand']];
        return null;
    }

    /** Obergrenze je Eingeschriebenem (Durchschnitt aller Ärzte) und Höchstanteile der gewählten HZV-Verträge. @return array<string, array{kurz:string, name:string, obergrenze:?array, quoten:list<array>}> Vertrag → Angaben, quelle schon als Text */
    public static function hzvGrenzen(string $q): array {
        $aus = [];
        foreach (self::schichten($q)[2] as $v => $x) { $mit = static fn(array $o): array => ['quelle' => $x['quellen'][$o['quelle']]['name']] + $o; $aus[(string)$v] = ['kurz' => $x['kurz'], 'name' => $x['name'], 'obergrenze' => isset($x['obergrenze']) ? $mit($x['obergrenze']) : null, 'quoten' => array_map($mit, $x['quoten'] ?? [])]; }
        return $aus;
    }

    /** Qualifikationen (Bund, KV und die Verträge) und wofür sie bei jedem Vertrag zählen; siehe Klasse Qualifikationen. @return array{liste:array<string,array>, hzv:array<string, array{kurz:string, eigene:list<string>, merkmale:list<array>}>} */
    public static function qualifikationen(string $q): array {
        return self::gemerkt('qualifikationen', $q, static function (?array $b, ?array $kv, array $hzv): array {
            $aus = ['liste' => [], 'hzv' => []];
            foreach ([$b, $kv, ...array_values($hzv)] as $d) foreach ($d['qualifikationen'] ?? [] as $n => $x) $aus['liste'][$n] = $x + (isset($x['quelle']) ? ['beleg' => $d['quellen'][$x['quelle']] ?? null] : []);
            foreach ($hzv as $v => $d) $aus['hzv'][(string)$v] = ['kurz' => $d['kurz'], 'eigene' => array_map('strval', array_keys($d['qualifikationen'] ?? [])), 'merkmale' => $d['merkmale'] ?? []];
            return $aus;
        });
    }
    /** Eigene Fragen der gewählten Verträge. @return array<string, array<string,mixed>> */
    public static function hzvAngaben(string $q): array { return array_merge([], ...array_values(array_map(static fn(array $d): array => $d['angaben'] ?? [], self::schichten($q)[2]))); }

    // ---- Zusammensetzen (reine Rechnung)
    /** @param array<string,array> $hzv Vertrag → Paket @param list<string> $fehler */
    public static function hinweise(array $b, ?array $kv, array $hzv, array &$fehler = []): array {
        $kv ??= []; [$b, $abstaende] = self::abstaende($b, $fehler); $je = []; foreach ($hzv as $v => $d) [$hzv[$v], $je[$v]] = self::abstaende($d, $fehler);
        $liste = static fn(string $n): array => array_values(array_unique(array_merge($b[$n] ?? [], $kv[$n] ?? [], ...array_values(array_map(static fn(array $d): array => $d[$n] ?? [], $hzv)))));
        $p = ['format' => 1, 'art' => 'hinweise', 'geprueft_bis' => array_fill_keys(['ebm', 'hzv', 'kasse', 'privat'], $b['geprueft_bis']), 'geprueft_am' => min(array_column([$b, ...($kv ? [$kv] : []), ...array_values($hzv)], 'geprueft_am')), 'gruppen' => ['dmp' => [], 'goae_blut' => [], 'goae_weg' => []] + array_replace($b['gruppen'] ?? [], $kv['gruppen'] ?? []),
            'diagnosegruppen' => array_replace($b['diagnosegruppen'] ?? [], $kv['diagnosegruppen'] ?? []), 'gesperrt' => $b['gesperrt'] ?? null, 'qualifikationen' => isset($b['qualifikationen']) ? array_replace($b['qualifikationen'], $kv['qualifikationen'] ?? []) : null, 'nie' => $liste('nie'), 'letzte' => $liste('letzte'),
            'kein_kontakt' => ['ebm' => $b['kein_kontakt'] ?? [], 'hzv' => array_map(static fn(array $d): array => $d['kein_kontakt'] ?? [], $hzv)], 'zuschlag' => array_filter(array_map(static fn(array $d): array => $d['grundkrankheit'] ?? [], $hzv)), 'woerter' => $b['woerter'] ?? [], 'abstaende' => ['kv' => $abstaende, 'hzv' => array_filter($je)]];
        foreach ($b['kontaktart'] ?? [] as $n => $x) $p['kontaktart'][$n] = ['ebm' => $x['ebm'], 'hzv' => array_values(array_unique(array_merge([], ...array_values(array_map(static fn(array $d): array => $d['kontaktart'][$n] ?? [], $hzv))))), 'goae' => $x['goae']];
        $p['suche'] = array_map(static fn(array $s): array => ['name' => $s['name'], 'ebm' => $s['ebm'], 'hzv' => [], 'bereich' => $s['bereich']], $b['suche'] ?? []);
        foreach ($b['dmp_programme'] ?? [] as $n => $x) { $x = array_replace($x, $kv['dmp_programme'][$n] ?? []); if (!isset($x['gesperrt'])) $p['dmp_programme'][$n] = array_diff_key($x, ['quelle' => 1]); }
        $p['impfungen'] = array_replace($b['impfungen'] ?? [], $kv['impfungen'] ?? []);
        foreach ($hzv as $v => $d) if (isset($d['kranz'])) { [$hzv[$v]['gruppen'], $p['kranz'][$v]] = self::kranz($d, $p['nie'], $b['gestrichen'] ?? []); if (isset($d['gruppen']['kranz']) || isset($d['gruppen']['kranz_kv'])) $fehler[] = 'gruppen: „kranz“ und „kranz_kv“ kommen aus dem Ziffernkranz.'; }
        foreach ($hzv as $v => $d) {
            foreach ($d['ergaenzt'] ?? [] as $n => $l) if (isset($p['gruppen'][$n])) $p['gruppen'][$n] = array_values(array_unique([...$p['gruppen'][$n], ...$l])); else $fehler[] = "ergaenzt: Gruppe $n unbekannt.";
            foreach (['gruppen', 'diagnosegruppen'] as $n) foreach ($d[$n] ?? [] as $g => $l) $p[$n]["$v.$g"] = $l;
            // Module und Geräte, die nur dieser Vertrag kennt; steht dasselbe in zwei Verträgen, muss es gleich heißen
            foreach ($d['qualifikationen'] ?? [] as $n => $x) if (($p['qualifikationen'][$n] ?? $x) === $x) $p['qualifikationen'][$n] = $x; else $fehler[] = "qualifikationen: $n gibt es schon mit anderem Inhalt.";
            foreach ($d['suche'] ?? [] as $n => $l) if (isset($p['suche'][$n])) $p['suche'][$n]['hzv'][$v] = self::eigen($l, (string)$v, $d); else $fehler[] = "suche: $n unbekannt.";
        }
        foreach (['regeln', 'neu'] as $n) {
            $aus = array_column($b[$n] ?? [], null, 'kennung');
            foreach ($kv[$n] ?? [] as $r) $aus[$r['kennung'] ?? ''] = $r + ($kv['geprueft_bis'] !== $b['geprueft_bis'] ? ['geprueft_bis' => $kv['geprueft_bis']] : []);      // ersetzt eine Bundesregel gleicher Kennung
            foreach ($kv['dazu'] ?? [] as $k => $satz) if (isset($aus[$k])) $aus[$k]['warum'] .= ' ' . $satz;
            foreach ($hzv as $v => $d) foreach ($d[$n] ?? [] as $r) {
                $k = $r['kennung'] ?? ''; $r = self::eigen($r, (string)$v, $d); $r['vertrag'] = [(string)$v]; if (isset($r['statt'])) $r['statt'] = [$v => $r['statt']];
                // Was sich auf den Ziffernkranz stützt, gilt nur, solange auch er geprüft ist
                $bis = isset($d['kranz']) && str_contains((string)json_encode($r['wenn'] ?? []), "@$v.kranz") ? min($d['geprueft_bis'], $d['kranz']['geprueft_bis']) : $d['geprueft_bis']; if ($bis !== $b['geprueft_bis']) $r['geprueft_bis'] = $bis;
                if (!isset($aus[$k])) { $aus[$k] = $r; continue; }
                $x = $aus[$k];
                if (!isset($x['vertrag']) || in_array($v, $x['vertrag'], true) || array_filter(self::GLEICH, static fn(string $f): bool => ($x[$f] ?? null) !== ($r[$f] ?? null))) { $fehler[] = "$k ($v): Diese Kennung gibt es schon mit anderem Inhalt."; continue; }
                $anders = []; foreach (array_keys($x + $r) as $f) if (!in_array($f, ['vertrag', 'je_vertrag'], true) && ($x[$f] ?? null) !== ($r[$f] ?? null)) $anders[$f] = $r[$f] ?? null;
                $aus[$k]['vertrag'][] = (string)$v; $aus[$k]['je_vertrag'][$v] = $anders;
            }
            $p[$n] = array_values($aus);
        }
        return $p;
    }
    /**
     * Wie oft eine Untersuchung zusteht („abstaende“), einmal je Paket: Regeln nennen nur „abstand:<Name>“ und bekommen daraus Zeitraum und Alter, der Recall denselben Wert (Klasse Abstand).
     * @param list<string> $fehler @return array{0:array<string,mixed>, 1:array<string,array<string,mixed>>} Paket mit eingesetzten Zeiträumen, Name → Abstand
     */
    private static function abstaende(array $d, array &$fehler): array {
        $l = $d['abstaende'] ?? []; $text = static fn(mixed $x): bool => is_string($x) && trim($x) !== ''; $gut = [];
        foreach ($l as $n => $x) {
            $ok = preg_match('/^[a-z][a-z0-9_]{1,19}$/D', (string)$n) === 1 && !array_diff(array_keys($x), ['fuer', 'ziffern', 'alter_ab', 'alter_bis', 'zeitraum', 'quelle', 'stelle']) && in_array($x['fuer'] ?? '', Abstand::FUER, true) && isset(Abstand::ZEITRAUM[$x['zeitraum'] ?? ''])
                && is_array($x['ziffern'] ?? null) && array_is_list($x['ziffern']) && $x['ziffern'] !== [] && !array_filter($x['ziffern'], static fn(mixed $z): bool => !$text($z)) && is_int($x['alter_ab'] ?? null) && is_int($x['alter_bis'] ?? 0) && $x['alter_ab'] <= ($x['alter_bis'] ?? 199)
                && isset($d['quellen'][$x['quelle'] ?? '']) && $text($x['stelle'] ?? null);
            if ($ok) $gut[$n] = $x; else $fehler[] = "abstaende: $n ist unvollständig.";
        }
        foreach (['regeln', 'neu'] as $k) foreach ($d[$k] ?? [] as $i => $r) if (is_string($z = $r['wenn']['zeitraum'] ?? null) && str_starts_with($z, 'abstand:')) {
            $x = $gut[substr($z, 8)] ?? null; if ($x === null) { $fehler[] = ($r['kennung'] ?? '') . ": $z gibt es unter abstaende nicht."; $x = ['zeitraum' => 'jemals']; }
            $d[$k][$i]['wenn'] = ['zeitraum' => $x['zeitraum']] + $r['wenn'] + array_intersect_key($x, ['alter_ab' => 1, 'alter_bis' => 1]);
        }
        return [$d, $gut];
    }
    /**
     * Aus dem Ziffernkranz zwei Gruppen des Vertrags: „kranz“ = Ziffern der KV, die zum Vertrag gehören, ohne die, die die KV selbst zusetzt, ohne die, bei denen sich die Quellen widersprechen, und ohne die, die nur mit einem Zusatzbuchstaben im Kranz stehen; „kranz_kv“ = Ziffern, die nicht zum Vertrag gehören. Was es im EBM nicht mehr gibt ($gestrichen), steht in keiner von beiden: Weder KV noch HZV wäre die richtige Antwort.
     * @param list<string> $nie @param list<string> $gestrichen @return array{0:array<string,list<string>>, 1:array<string,array<string,mixed>>} Gruppen, Ziffer → wohin sie gehört
     */
    private static function kranz(array $d, array $nie, array $gestrichen): array {
        $nie = array_flip([...$nie, ...$gestrichen]); $wohin = array_filter($d['kranz']['ziffern'], static fn(array $x, int|string $z): bool => !isset($x['unklar']) && !isset($nie[$n = Patientenhinweise::norm((string)$z, 'ebm')]) && isset($d['kranz']['ziffern'][$n]), ARRAY_FILTER_USE_BOTH);
        return [['kranz' => array_map('strval', array_keys($wohin)), 'kranz_kv' => array_values(array_diff($d['kranz']['kv'], $gestrichen))] + ($d['gruppen'] ?? []), $wohin];
    }
    /** Gruppen, die der Vertrag selbst mitbringt, unter seinem Namen ansprechen: „@palliativ“ → „@VERTRAG.palliativ“ */
    private static function eigen(array $x, string $v, array $d): array {
        $z = $d['gruppen'] ?? []; $g = $d['diagnosegruppen'] ?? [];
        array_walk_recursive($x, static function (mixed &$w) use ($z, $v): void { if (is_string($w) && str_contains($w, '@')) $w = (string)preg_replace_callback('/(^|\|)@([a-z0-9_]+)/', static fn(array $m): string => isset($z[$m[2]]) ? "$m[1]@$v.$m[2]" : $m[0], $w); });
        foreach (self::DIAGNOSE as $k) if (isset($x['wenn'][$k]) && isset($g[$x['wenn'][$k]])) $x['wenn'][$k] = "$v.{$x['wenn'][$k]}";
        if (isset($x['wenn']['diagnose_arten'])) $x['wenn']['diagnose_arten']['gruppen'] = array_map(static fn(string $n): string => isset($g[$n]) ? "$v.$n" : $n, $x['wenn']['diagnose_arten']['gruppen']);
        foreach ($x['teile'] ?? [] as $i => $t) foreach (self::DIAGNOSE as $k) if (isset($t['wenn'][$k], $g[$t['wenn'][$k]])) $x['teile'][$i]['wenn'][$k] = "$v.{$t['wenn'][$k]}";
        foreach ($x['um_diagnose'] ?? [] as $n => $l) $x['um_diagnose'][$n] = array_map(static fn(string $w): string => isset($g[$w]) ? "$v.$w" : $w, (array)$l);
        return $x;
    }
    /** Die Regel, wie sie in diesem Vertrag gilt */
    public static function fuerVertrag(array $r, string $v): array {
        $x = array_filter(array_replace($r, $r['je_vertrag'][$v] ?? []), static fn(mixed $w): bool => $w !== null); unset($x['je_vertrag']);
        return $x;
    }
    /** Jede Regel einmal je Vertrag, in dem sie anders ist. @return list<array<string,mixed>> */
    public static function einzeln(array $regeln): array {
        $aus = [];
        foreach ($regeln as $r) {
            if (!isset($r['je_vertrag'])) { $aus[] = $r; continue; }
            foreach ($r['vertrag'] as $v) $aus[] = ['vertrag' => [$v]] + self::fuerVertrag($r, $v);
        }
        return $aus;
    }

    public static function kvStand(array $b, array $kv): array {
        $z = array_replace($b['zuschlaege'] ?? [], $kv['zuschlaege'] ?? []); $folge = array_flip($z['reihenfolge'] ?? []); unset($z['reihenfolge']); $posten = [];
        foreach ([...$b['posten'] ?? [], ...$kv['posten'] ?? []] as $p) {
            $i = isset($p['nach']) ? array_search($p['nach'], array_column($posten, 'id'), true) : false; unset($p['nach']);
            array_splice($posten, $i === false ? count($posten) : $i + 1, 0, [$p]);
        }
        usort($posten, static fn(array $x, array $y): int => ($folge[$x['gruppe'] ?? ''] ?? 99) <=> ($folge[$y['gruppe'] ?? ''] ?? 99));
        return ['format' => 1, 'art' => 'regeln', 'teil' => 'kv'] + self::kopf($kv, $b) + ['quellen' => $kv['quellen'] + $b['quellen']] + $z + array_intersect_key($kv, ['pruefung' => 1, 'sicherstellung' => 1, 'ti' => 1, 'dmp' => 1])
            + ['betraege' => ($kv['betraege'] ?? []) + ($b['betraege'] ?? []), 'posten' => $posten, 'nicht' => [...$kv['nicht'] ?? [], ...$b['nicht'] ?? []]];
    }
    /** @param array<string,array> $hzv */
    public static function hzvStand(?array $kv, array $hzv): array {
        $quellen = $kv['quellen'] ?? []; $betraege = $kv['hzv_kosten'] ?? []; $nicht = $vertraege = [];
        foreach ($hzv as $v => $d) {
            foreach ($d['quellen'] as $k => $x) $quellen["$v.$k"] = $x;
            // Ziffern mit Buchstabe, die der Vertrag für sich bezahlt (0000V): Ihr Betrag gehört nicht zur Pauschale ohne den Buchstaben
            $eigen = array_values(array_filter(array_map(strval(...), array_keys($d['preise'] ?? [])), static fn(string $z): bool => !ctype_digit($z)));
            foreach ($d['betraege'] ?? [] as $k => $x) $betraege["$v.$k"] = ['quelle' => "$v." . ($x['quelle'] ?? '')] + $x;
            foreach ($d['nicht'] ?? [] as $x) $nicht[implode("\n", $x)][] = $d['kurz'];
            $posten = array_map(static fn(array $p): array => (is_string($p['betrag'] ?? null) ? ['betrag' => $d['ziffern'][$p['betrag']]['betrag'] ?? null] : []) + (isset($p['quelle']) ? ['quelle' => "$v.{$p['quelle']}"] : []) + $p, $d['posten'] ?? []);
            $vertraege[$v] = ['name' => $d['name'], 'kurz' => $d['kurz'], 'stand' => $d['stand'], 'quelle' => "$v.anlage", 'kontakte' => $d['kontakte'] ?? [], 'chroniker' => $d['chroniker'] ?? [], 'posten' => $posten, 'angaben' => $d['angaben'] ?? []] + ($eigen ? ['eigen' => $eigen] : []) + (isset($d['obergrenze']) ? ['deckel' => true, 'voll' => $d['obergrenze']['voll'] ?? []] : []) + (isset($d['warnung']) ? ['warnung' => $d['warnung']] : []);
        }
        $nicht = array_map(static fn(string $t, array $l): array => count($l) === count($hzv) ? explode("\n", $t) : [strstr($t, "\n", true) . ' bei ' . implode(', ', $l), substr((string)strstr($t, "\n"), 1)], array_keys($nicht), $nicht);
        return ['format' => 1, 'art' => 'regeln', 'teil' => 'hzv', 'name' => count($hzv) === 1 ? 'HZV ' . reset($hzv)['name'] : 'HZV-Verträge'] + self::kopf(...array_values($hzv)) + ['quellen' => $quellen, 'betraege' => $betraege, 'vertraege' => $vertraege, 'nicht' => $nicht];
    }
    private static function kopf(array ...$d): array {
        return ['land' => $d[0]['land'], 'fach' => $d[0]['fach'][0], 'name' => $d[0]['name'], 'von' => max(array_column($d, 'von')), 'geprueft_bis' => min(array_column($d, 'geprueft_bis')), 'geprueft_am' => min(array_column($d, 'geprueft_am'))];
    }

    // ---- Prüfen
    /** Jedes Paket nur mit dem, was es kennen darf. @param array<string,mixed> $d @param string $f Fach @param callable(string):?array $hole Reihe → geltendes Paket @return list<string> */
    public static function pruefen(array $d, string $f, callable $hole): array {
        $m = []; $art = $d['art'];
        foreach ([...$d['regeln'] ?? [], ...$d['neu'] ?? []] as $r) {
            if (!is_array($r) || !is_string($r['kennung'] ?? null)) return ['Regel ohne kennung.'];
            if (isset($r['je_vertrag']) || isset($r['geprueft_bis'])) $m[] = "{$r['kennung']}: je_vertrag und geprueft_bis gehören nicht in eine Regel.";
            if (isset($r['vertrag']) && $art === 'hzv' && $r['vertrag'] !== [$d['vertrag']]) $m[] = "{$r['kennung']}: Eine Regel gilt nur in ihrem Vertrag.";
            if (isset($r['vertrag']) && $art !== 'hzv') $m[] = "{$r['kennung']}: Regeln eines Vertrags gehören in dessen Paket.";
            if ($art !== 'hzv' && ($r['versorgung'] ?? '') === 'hzv') $m[] = "{$r['kennung']}: HZV-Regeln gehören in das Paket ihres Vertrags.";
        }
        foreach (['regeln', 'neu'] as $n) if (count($x = array_column($d[$n] ?? [], 'kennung')) !== count(array_unique($x))) $m[] = "$n: Kennung doppelt.";
        if ($m) return $m;
        $b = $art === 'bund' ? $d : $hole("bund/$f"); if ($b === null) return ['Zum Fach fehlt das Bundespaket.'];
        if ($art === 'hzv') $d['kranz'] = Pakete::kranzIm($hole("kranz/{$d['land']}/{$d['vertrag']}"), $d['von']);
        $kv = $art === 'kv' ? $d : ($art === 'hzv' && isset($d['braucht'][$r = "kv/{$d['land']}/$f"]) ? $hole($r) : null);
        $m = self::qualifikationenPruefen($d, $b); if ($m) return $m;
        try {
            $x = []; $h = self::hinweise($b, $kv, $art === 'hzv' ? [$d['vertrag'] => $d] : [], $x); $m = [...$x, ...Patientenhinweise::pruefen($h)];
            if ($art === 'kv') $m = [...$m, ...isset($d['posten']) ? Regelstand::pruefen(self::kvStand($b, $d)) : Regelstand::pruefung($d)];
            if ($art === 'hzv' && ($d['posten'] ?? []) !== []) $m = [...$m, ...Regelstand::pruefen(self::hzvStand($kv, [$d['vertrag'] => $d]))];
            foreach ($d['frueher'] ?? [] as $e) foreach (self::frueherPruefen($d, $e) ?: ($art === 'bund' ? [] : self::zeitraeume($d, $e, $b, $kv)) as $x) $m[] = "frueher ab {$e['ab']}: $x";
        } catch (\Throwable $e) { $m[] = 'Der Aufbau stimmt nicht: ' . $e->getMessage(); }
        return array_values(array_unique($m));
    }
    /** @return list<string> */
    private static function qualifikationenPruefen(array $d, array $b): array {
        $m = []; $text = static fn(mixed $x): bool => is_string($x) && trim($x) !== ''; $zahl = static fn(mixed $x): bool => is_int($x) || is_float($x); $texte = static fn(mixed $l): bool => is_array($l) && array_is_list($l) && !array_filter($l, static fn(mixed $x): bool => !$text($x));
        foreach ($d['qualifikationen'] ?? [] as $n => $x) if (preg_match('/^[a-z][a-z0-9_]{1,29}$/D', (string)$n) !== 1 || array_diff(array_keys($x), ['name', 'ziffern', 'erst_ja', 'ebene', 'geraet', 'hinweis', 'angabe', 'quelle', 'stelle', 'programme', 'kinder']) || !$text($x['name'] ?? null) || !$texte($x['ziffern'] ?? null) || !in_array($x['ebene'] ?? 'arzt', ['arzt', 'praxis'], true)
            || (isset($x['programme']) && ($d['art'] === 'hzv' || !is_array($x['programme']) || $x['programme'] === [] || array_diff($x['programme'], Pakete::PROGRAMME) || $x['ziffern'] !== [])) || (isset($x['kinder']) && ($x['kinder'] !== true || !isset($x['programme'])))
            || (isset($x['quelle']) && (!isset($d['quellen'][$x['quelle']]) || !$text($x['stelle'] ?? null))) || (isset($x['angabe']) && !isset(Angaben::FELDER[$x['angabe']]))) $m[] = "qualifikationen: $n ist unvollständig.";
        $da = ($d['qualifikationen'] ?? []) + ($b['qualifikationen'] ?? []); $schon = [];
        foreach ($d['merkmale'] ?? [] as $x) {
            $n = is_string($x['ist'] ?? null) ? $x['ist'] : ''; $a = $x['angabe'] ?? null;
            if (!isset($da[$n]) || isset($schon[$n]) || array_diff(array_keys($x), ['ist', 'texte', 'angabe', 'zaehlt', 'ab', 'je_arzt', 'partner', 'fremd']) || !$texte($x['texte'] ?? []) || ($x['ab'] ?? 'folge') !== 'folge' || ($a !== null && $a !== 'psycho' && !isset($d['angaben'][$a]))
                || (($x['zaehlt'] ?? null) !== null) !== ($a !== null && in_array($d['angaben'][$a]['art'] ?? 'ja', ['wahl', 'komma'], true)) || (isset($x['zaehlt']) && (!$zahl($x['zaehlt']) || $x['zaehlt'] <= 0))) $m[] = 'merkmale: ' . ($n === '' ? 'Ein Eintrag' : $n) . ' ist unvollständig, doppelt oder verweist ins Leere.';
            $schon[$n] = true;
        }
        return $m;
    }
    /** Ein Eintrag unter „frueher“ darf nur ändern, was es im Paket gibt; ein Posten, den es nur damals gab, nennt seine Art. @return list<string> */
    private static function frueherPruefen(array $d, array $e): array {
        $m = []; $posten = array_column($d['posten'] ?? [], 'id'); $betraege = array_map('strval', array_keys(($d['betraege'] ?? []) + ($d['hzv_kosten'] ?? [])));
        if ($x = array_diff(array_keys($e), ['ab', 'bis', 'stelle', 'stand', 'quellen', 'posten', 'betraege', 'zuschlaege', 'sicherstellung', 'naeherung'])) $m[] = 'Unbekannte Angabe: ' . implode(', ', $x) . '.';
        if (!Quartal::gueltig($e['ab'] ?? null) || !Quartal::gueltig($e['bis'] ?? null) || $e['ab'] > $e['bis'] || $e['bis'] >= $d['von']) return [...$m, 'ab und bis müssen Quartale vor „von“ sein.'];
        foreach ($d['frueher'] as $x) if ($x !== $e && $x['ab'] <= $e['bis'] && $e['ab'] <= $x['bis']) $m[] = 'Zwei Zeiträume überschneiden sich.';
        if (!is_string($e['stelle'] ?? null) || $e['stelle'] === '') $m[] = 'stelle fehlt.';
        foreach ($e['quellen'] ?? [] as $k => $n) if (!isset($d['quellen'][$k], $d['quellen'][$n])) $m[] = "Quelle $k oder $n fehlt.";
        foreach ($e['posten'] ?? [] as $k => $p) if (!in_array((string)$k, $posten, true) && !isset($p['art'])) $m[] = "Posten $k gibt es nicht.";
        foreach (array_keys($e['betraege'] ?? []) as $k) if (!in_array((string)$k, $betraege, true)) $m[] = "Betrag $k gibt es nicht.";
        foreach ($e['naeherung'] ?? [] as $k => $q) if (!in_array((string)$k, [...$posten, ...$betraege], true) || !Quartal::gueltig($q)) $m[] = "naeherung: $k stimmt nicht.";
        return $m;
    }
    /** Der frühere Stand muss dieselbe Prüfung bestehen wie jeder andere, in jedem Quartal, für das auch die Pakete darunter etwas sagen. @return list<string> */
    private static function zeitraeume(array $d, array $e, array $b, ?array $kv): array {
        $m = [];
        for ($q = $e['ab']; $q <= $e['bis']; $q = Quartal::minus($q, -1)) {
            if ($d['art'] === 'kv') $m = [...$m, ...($x = self::damals($b, $q)) === null || !isset($d['posten']) ? [] : Regelstand::pruefen(self::kvStand($x, self::damals($d, $q)))];
            elseif (($d['posten'] ?? []) !== []) $m = [...$m, ...Regelstand::pruefen(self::hzvStand(self::damals($kv, $q), [$d['vertrag'] => self::damals($d, $q)]))];
        }
        return array_values(array_unique($m));
    }
}
