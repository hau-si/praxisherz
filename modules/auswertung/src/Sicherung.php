<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Zahlen aus der T2med-Sicherung: zweite Quelle neben den Statistik-Dateien (docs/MODUL-SCHNITTSTELLE.md, „Summen aus der T2med-Sicherung“). Gespeichert wird nur, was sich geändert hat.
 * Einstellung „sicherung“ = letzte Lieferung {stand, zeit, zuordnung, vorgaben, kennung, marke, lauf, quartale, weg}; „sicherung.lauf“ und „sicherung.fehler“ gehören zu Empfang.
 */
final class Sicherung {
    /** Alles, was nicht wie eine Ziffer aussieht (freie Kürzel der Praxis), steht in den Summen zusammen hierunter */
    public const EIGENE = 'EIGENE';
    private const MUSTER = '~^(?=.{1,12}$)(?!.*(?:[0-9]{6}|[A-Za-z]{5}|[0-9][.][0-9]+[.][0-9]|[0-9]-[0-9]{2}-[0-9]))(?![A-Za-z][0-9]{2}[.])[A-Za-z0-9._/*-]*[0-9][A-Za-z0-9._/*-]*$~D';
    /** Was der Agent über die Ziffern hinaus zählt: Kennung → [Bereich, Ziffern] */
    private const GRUPPEN = ['chronisch_kv' => ['ebm', ['03220-03222']], 'impfung' => ['ebm', ['89*', '88349']], 'kontakt' => ['hzv', '@kontakt'], 'grund' => ['hzv', '@grund'], 'chronisch_hzv' => ['hzv', '@chroniker']];

    /** So steht eine Ziffer aus der Statistik-Datei in den Summen. */
    public static function ziffer(string $z): string { return preg_match(self::MUSTER, $z) === 1 ? $z : self::EIGENE; }

    // ---- Stand
    /** Letzte Lieferung; null = noch keine */
    public static function letzte(): ?array { $l = Einst::lesen('sicherung'); return is_array($l) ? $l : null; }
    /** Tag der Sicherung, aus der diese Einlesung stammt. Unverändertes wird nicht neu geschrieben, deshalb zählt für mitgelieferte Quartale der Stand der letzten Lieferung. */
    public static function mitStand(array $z): array {
        if (($z['quelle'] ?? '') !== 'sicherung') return $z;
        $l = self::letzte();
        if ($l !== null && in_array($z['quartal'], $l['quartale'], true)) $z['stand'] = max($z['stand'], self::tag($l['stand']));
        return $z;
    }
    public static function zeitpunkt(string $stand): int { return (int)(\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sp', $stand) ?: new \DateTimeImmutable('@0'))->getTimestamp(); }
    public static function tag(string $stand): string { return Quartal::tagVon(self::zeitpunkt($stand)); }
    /** @return array<string, array<string,mixed>> Quartal → was nur die Sicherung weiß, das neueste zuerst */
    public static function quartale(): array {
        $aus = [];
        foreach (Speicher::zeilen('SELECT * FROM sicherung ORDER BY quartal DESC') as $z) $aus[$z['quartal']] = (array)json_decode((string)$z['daten'], true);
        return $aus;
    }
    /** @return array<string,mixed> leer = für dieses Quartal kam nichts */
    public static function quartal(string $q): array { return (array)json_decode((string)(Speicher::zeile('SELECT daten FROM sicherung WHERE quartal = ?', [$q])['daten'] ?? '[]'), true); }

    /** Irgendein Quartal enthält Dokumentationen in Behandlungsprogrammen: Dann nimmt die Praxis teil, auch ohne Antwort. */
    public static function mitProgrammen(): bool { foreach (self::quartale() as $d) if (($d['dmp'] ?? []) !== []) return true; return false; }

    // ---- Vorgaben für den Agent
    /** Altersstufen der HZV-Verträge, bei denen sich die Pauschale danach richtet. @return list<array{0:int,1:int}> */
    private static function stufen(string $q): array {
        foreach (Regelstand::hzv($q)?->daten['vertraege'] ?? [] as $v) if (($s = self::stufenVon($v)) !== []) return $s;
        return [];
    }
    /** „0 bis 5 Jahre“, „ab 60 Jahre“ → [[0, 5], [60, 150]] */
    private static function stufenVon(array $vertrag): array {
        $aus = [];
        foreach (Rechnung::stufen($vertrag) as $t) {
            if (preg_match('/^(\d+) bis (\d+) /', $t, $m)) $aus[] = [(int)$m[1], (int)$m[2]];
            elseif (preg_match('/^ab (\d+) /', $t, $m)) $aus[] = [(int)$m[1], 150];
            else return [];
        }
        return $aus;
    }
    /** Als Text, damit der Prüfwert auf beiden Seiten über dieselben Zeichen geht. Ändert sich nur mit dem Quartal oder dem Regelstand. @param array<mixed> $kann was der Agent über das Übliche hinaus versteht; ein älterer lehnte „dmp“ ab */
    public static function vorgaben(array $kann = []): string {
        $q = Quartal::laufend(); $g = [];
        $hzv = Regelwerk::zaehlen($q);
        foreach (self::GRUPPEN as $id => [$b, $l]) if ($ziffern = is_array($l) ? $l : $hzv[substr($l, 1)]) $g[] = ['id' => $id, 'b' => $b, 'ziffern' => $ziffern];
        foreach (self::stufen($q) as $i => $a) $g[] = ['id' => 'kontakt_' . ($i + 1), 'b' => 'hzv', 'ziffern' => $hzv['kontakt'], 'alter' => $a];
        return (string)json_encode(['format' => 1, 'quartale' => array_map(static fn(int $n): string => Quartal::minus($q, $n), range(8, 0)), 'gruppen' => $g] + (Pruefzeit::jeArzt() ? ['zeit' => Pruefzeit::vorgabe()] : [])
            + (in_array('dmp', $kann, true) ? ['dmp' => Regelwerk::dmpVorgaben($q)] : []), JSON_THROW_ON_ERROR);
    }
    public static function pruefwert(string $text): string { return substr(hash('sha256', $text), 0, 16); }

    // ---- Übernehmen
    /**
     * Geprüfte Summen (Lieferung::lesen) speichern, alles oder nichts. @param array<string,string> $dazu kennung, marke, lauf (nur vom Agent)
     * @return array{neu:int, alt:bool} neu = geänderte Bereiche; alt = älter als das, was schon da ist, nichts übernommen
     */
    public static function uebernehmen(array $d, array $dazu = []): array {
        if (self::zeitpunkt($d['stand']) > Quartal::jetzt() + 86400) throw new \InvalidArgumentException('Der Stand der Summen liegt in der Zukunft. Bitte Datum und Uhrzeit am T2med-Server prüfen.');
        return Speicher::schreiben(static function () use ($d, $dazu): array {
            $l = self::letzte(); $dazu += ['kennung' => '', 'marke' => $l['marke'] ?? '', 'lauf' => ''];
            if ($l !== null && $d['stand'] < $l['stand']) {
                if ($dazu['lauf'] !== '') Einst::setzen('sicherung', $dazu + $l);
                return ['neu' => 0, 'alt' => true];
            }
            $gruppen = new Gruppen(); // Kennnummern (z. B. 88192, 32004) haben nie einen Betrag, dort fehlt nichts
            $namen = self::namen(); $tag = self::tag($d['stand']); $neu = 0; $quartale = array_column($d['quartale'], 'q');
            // Altersstufen gelten nur für die Vorgaben, die der Agent benutzt hat
            $stufen = in_array($d['vorgaben'], [self::pruefwert(self::vorgaben()), self::pruefwert(self::vorgaben(['dmp']))], true) ? self::stufen(Quartal::laufend()) : [];
            $da = array_column(Speicher::zeilen('SELECT quartal, daten FROM sicherung'), 'daten', 'quartal');
            sort($quartale);
            Einst::setzen('sicherung', ['stand' => $d['stand'], 'zeit' => Quartal::jetzt(), 'zuordnung' => $d['zuordnung'], 'vorgaben' => $d['vorgaben'], 'quartale' => $quartale] + $dazu);
            foreach ($d['quartale'] as $x) {
                $q = $x['q']; $s = [];
                // Ein Quartal, das plötzlich ganz leer ist, gibt es in T2med nicht mehr: die Zahlen von früher bleiben
                if ($x['zeilen'] === [] && isset($da[$q])) continue;
                foreach (Statistik::BEREICHE as $b => $_) $s[$b] = [new Statistik($b), [], 0];
                $bg = ['n' => 0, 's' => 0, 'o' => 0];
                foreach ($x['zeilen'] as $z) {
                    if ($z['b'] === 'bg') { foreach ($bg as $n => $_) $bg[$n] += $z[$n]; continue; }
                    $a = $namen['abr'][mb_strtoupper($z['a'])] ?? $z['a'];
                    $s[$z['b']][0]->dazu($z['v'], $z['z'], $a, $namen['text'][$z['b'] . "\t" . $z['z']] ?? '', $z['n'], $z['s'], array_diff_key($z['arzt'], ['-' => 1]), [], $z['p']);
                    if ($z['o'] > 0 && $gruppen->gruppe($z['b'], $z['v'], $z['z']) !== 'kennnummern') { $s[$z['b']][1][$z['v'] . "\t" . $z['z'] . "\t" . $a] = $z['o']; $s[$z['b']][2] += $z['o']; }
                }
                foreach ($s as $b => [$st, $offen, $summeOffen]) $neu += self::bereich($q, $st, $offen, $summeOffen, $tag, $d['zuordnung']) ? 1 : 0;
                $daten = (string)json_encode(array_intersect_key($x, ['faelle' => 1, 'kasse' => 1, 'hzv' => 1, 'gruppen' => 1, 'dmp' => 1, 'offen' => 1] + (Pruefzeit::jeArzt() ? ['zeit' => 1] : [])) + ['bg' => $bg, 'stufen' => $stufen] + (isset($x['dmp']) ? ['dmp_stand' => self::dmpStand($q, $x['dmp'], $tag, (array)json_decode($da[$q] ?? '[]', true))] : []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (($da[$q] ?? null) !== $daten) { Speicher::tun('INSERT INTO sicherung(quartal, daten) VALUES(?, ?) ON CONFLICT(quartal) DO UPDATE SET daten = excluded.daten', [$q, $daten]); $neu++; }
            }
            return ['neu' => $neu, 'alt' => false];
        });
    }

    /** Tag der Sicherung zu den Dokumentationen. Er rückt nur weiter, wenn sich die Zahlen ändern oder seitdem eine Frist abgelaufen ist; sonst schriebe jede Nacht. */
    private static function dmpStand(string $q, array $dmp, string $tag, array $alt): string {
        $war = (string)($alt['dmp_stand'] ?? '');
        if ($war === '' || ($alt['dmp'] ?? null) != $dmp) return $tag;
        foreach (Regelwerk::dmpFristen($q) as $f) if ($war <= ($ende = Regelwerk::fristTag($f, $q)) && $ende < $tag) return $tag;
        return $war;
    }

    /** Ein Bereich eines Quartals; schreibt nur bei einer Änderung. @param array<string,int> $offen Zeile → Leistungen ohne Betrag */
    private static function bereich(string $q, Statistik $s, array $offen, int $summeOffen, string $tag, string $zuordnung): bool {
        $b = $s->bereich; $voll = $tag > Quartal::ende($q) ? 1 : 0;
        $alt = Speicher::zeile("SELECT * FROM einlesungen WHERE quartal = ? AND bereich = ? AND quelle = 'sicherung'", [$q, $b]);
        if ($s->zeilen === []) {
            if ($alt === null) return false;
            Speicher::tun('DELETE FROM einlesungen WHERE id = ?', [$alt['id']]); Einlesen::ordnen($q, $b);
            return true;
        }
        $t = [];
        foreach ($s->zeilen as $k => $z) $t[] = implode("\t", [$k, $z['anzahl'], $z['summe'], $z['punkte'], $offen[$k] ?? 0]);
        foreach ($s->anteile['arzt'] as $wer => $liste) foreach ($liste as $k => $n) $t[] = "arzt\t$wer\t$k\t$n";
        sort($t, SORT_STRING); $inhalt = hash('sha256', implode("\n", $t));
        if ($alt !== null && $alt['inhalt'] === $inhalt) {
            // Gleiche Zahlen: höchstens gilt jetzt das ganze Quartal oder eine neue Zuordnung
            $anders = (int)$alt['voll'] !== $voll || $alt['zuordnung'] !== $zuordnung;
            if ($anders) Speicher::tun('UPDATE einlesungen SET voll = ?, stand = ?, zuordnung = ? WHERE id = ?', [$voll, $tag, $zuordnung, $alt['id']]);
            Einlesen::ordnen($q, $b);
            return $anders;
        }
        if ($alt !== null) Speicher::tun('DELETE FROM einlesungen WHERE id = ?', [$alt['id']]);
        Speicher::tun("INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv, quelle, inhalt, zuordnung, offen) VALUES(?,?,?,?,?,'Sicherung',?,?,?,'',0,'sicherung',?,?,?)",
            [$q, $b, Quartal::jetzt(), $tag, $voll, $s->pruefwert(), count($s->zeilen), $s->summe(), $inhalt, $zuordnung, $summeOffen]);
        $id = (int)Speicher::pdo()->lastInsertId();
        $zeile = Speicher::pdo()->prepare('INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte, offen) VALUES(?,?,?,?,?,?,?,?,?)');
        foreach ($s->zeilen as $k => $z) $zeile->execute([$id, $z['vertrag'], $z['ziffer'], $z['abr'], $z['text'], $z['anzahl'], $z['summe'], $z['punkte'], $offen[$k] ?? 0]);
        $anteil = Speicher::pdo()->prepare("INSERT INTO anteile(einlesung, art, kuerzel, vertrag, ziffer, abr, anzahl) VALUES(?,'arzt',?,?,?,?,?)");
        foreach ($s->anteile['arzt'] as $wer => $liste) foreach ($liste as $k => $n) $anteil->execute([$id, (string)$wer, ...explode("\t", (string)$k), $n]);
        Einlesen::ordnen($q, $b);
        return true;
    }

    /** Leistungstexte und die Schreibweise der Abrechnungsarten kennen nur die Statistik-Dateien. */
    private static function namen(): array {
        $aus = ['text' => [], 'abr' => []];
        foreach (Speicher::zeilen("SELECT e.bereich, z.ziffer, z.text, MAX(e.id) FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.quelle = 'datei' AND z.text <> '' GROUP BY e.bereich, z.ziffer") as $z) $aus['text'][$z['bereich'] . "\t" . $z['ziffer']] = $z['text'];
        foreach (Speicher::zeilen("SELECT DISTINCT z.abr FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.quelle = 'datei' AND z.abr <> ''") as $z) $aus['abr'][mb_strtoupper($z['abr'])] = $z['abr'];
        $aus['text']["goae\t" . self::EIGENE] = 'Eigene Kürzel der Praxis, zusammengezählt';
        return $aus;
    }
    /** Nach dem Einlesen einer Datei: fehlende Leistungstexte nachtragen */
    public static function texteErgaenzen(): void {
        $n = null;
        foreach (Speicher::zeilen("SELECT DISTINCT e.bereich, z.ziffer FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.quelle = 'sicherung' AND z.text = ''") as $z) {
            $t = ($n ??= self::namen())['text'][$z['bereich'] . "\t" . $z['ziffer']] ?? '';
            if ($t !== '') Speicher::tun("UPDATE zeilen SET text = ? WHERE text = '' AND ziffer = ? AND einlesung IN (SELECT id FROM einlesungen WHERE quelle = 'sicherung' AND bereich = ?)", [$t, $z['ziffer'], $z['bereich']]);
        }
    }

    /** Alles aus der Sicherung löschen; die Statistik-Dateien bleiben und gelten wieder. */
    public static function loeschen(): void {
        Speicher::schreiben(static function (): void {
            $weg = Speicher::zeilen("SELECT id, quartal, bereich FROM einlesungen WHERE quelle = 'sicherung'");
            foreach ($weg as $z) { Speicher::tun('DELETE FROM einlesungen WHERE id = ?', [$z['id']]); Einlesen::ordnen($z['quartal'], $z['bereich']); }
            Speicher::tun('DELETE FROM sicherung');
            foreach (['sicherung', 'sicherung.lauf', 'sicherung.fehler'] as $n) Einst::weg($n);
        });
    }

    // ---- Zahlen für „Dazu kommt voraussichtlich“
    /** Felder wie Angaben::jeQuartal; was die Sicherung nicht liefert, fehlt (nie 0). Eigene Eingaben gehen vor. @return array<string,int> */
    public static function angaben(string $q): array {
        $d = self::quartal($q); $g = []; $aus = [];
        foreach ($d['hzv'] ?? [] as $x) $aus[$v = 'e.' . Gruppen::stamm($x['v'])] = ($aus[$v] ?? 0) + $x['aktiv'];
        foreach ($d['gruppen'] ?? [] as $x) {
            $v = Gruppen::stamm($x['v']); $g[$v][$x['id']] = ($g[$v][$x['id']] ?? 0) + $x['patienten'];
            if ($x['id'] === 'impfung' && isset($x['n_hzv'])) $aus['impf_hzv'] = $x['n_hzv'];
        }
        $vertraege = Regelstand::hzv($q)?->daten['vertraege'] ?? [];
        foreach ($g as $v => $x) {
            if ($v === '') continue;
            $stufen = isset($vertraege[$v]) ? self::stufenVon($vertraege[$v]) : [];
            if ($stufen !== [] && $stufen === ($d['stufen'] ?? [])) { foreach ($stufen as $i => $_) if (isset($x['kontakt_' . ($i + 1)])) $aus['k' . ($i + 1) . ".$v"] = $x['kontakt_' . ($i + 1)]; }
            elseif ($stufen === [] && isset($x['kontakt'])) $aus["k.$v"] = $x['kontakt'];
            if (isset($x['chronisch_hzv'])) $aus["c.$v"] = $x['chronisch_hzv'];
            if (isset($x['grund'], $x['kontakt'])) $aus["g.$v"] = max(0, $x['grund'] - $x['kontakt']);
        }
        return $aus;
    }
}
