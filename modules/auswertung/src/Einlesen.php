<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Prüfen, übernehmen, zurücknehmen. Kennt nur Statistik (Schnittstelle Quelle), nicht das Format der Datei. */
final class Einlesen {
    public const FRIST = 3600;
    public const MAX_DATEIEN = 12;

    /** Stand der Zahlen: Tag, an dem die Datei entstand, höchstens heute. $geaendert = Zeitstempel des Browsers (Sekunden, 0 = unbekannt). */
    private static function stand(int $geaendert): string {
        $jetzt = Quartal::jetzt();
        return Quartal::tagVon($geaendert > 946684800 && $geaendert < $jetzt ? $geaendert : $jetzt);
    }

    /** Datei prüfen und für die Vorschau merken; gespeichert werden nur die Summen. @return array<string,mixed> */
    public static function pruefen(Quelle $q, string $login, int $geaendert = 0): array {
        $s = $q->statistik();
        $jetzt = Quartal::jetzt();
        $id = bin2hex(random_bytes(16));
        $stand = self::stand($geaendert); $pruef = $s->pruefwert();
        $daten = ['zeilen' => array_values($s->zeilen), 'anteile' => ['arzt' => $s->anteile['arzt'], 'benutzer' => Einst::jeBenutzer() ? $s->anteile['benutzer'] : []]];
        Speicher::schreiben(static function () use ($id, $login, $jetzt, $s, $stand, $pruef, $daten): void {
            Speicher::tun('DELETE FROM vorschau WHERE zeit < ?', [$jetzt - self::FRIST]);
            if (Speicher::zahl('SELECT COUNT(*) FROM vorschau WHERE login = ?', [$login]) >= 40) throw new \InvalidArgumentException('Das sind zu viele Dateien auf einmal. Bitte erst die geprüften übernehmen.');
            Speicher::tun('INSERT INTO vorschau(id, login, zeit, bereich, stand, pruef, daten) VALUES(?,?,?,?,?,?,?)', [$id, $login, $jetzt, $s->bereich, $stand, $pruef, json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        });
        $lagen = [];
        foreach (Quartal::wahl() as $quartal) $lagen[$quartal] = self::lage($s->bereich, $pruef, $stand, $quartal, $daten['anteile']);
        return ['id' => $id, 'bereich' => $s->bereich, 'art' => Statistik::BEREICHE[$s->bereich] . ($s->bereich === 'goae' ? ' (GOÄ)' : ''), 'zeilen' => $s->gelesen, 'summe' => Zahl::euro($s->summe()), 'uebergangen' => $s->uebergangen, 'gleich' => substr($pruef, 0, 16), 'lagen' => $lagen];
    }

    /** Anzahl je Kürzel: Dieselbe Datei bringt mehr mit, wenn z. B. die Zahlen je Benutzer erst später eingeschaltet wurden. */
    private static function personenGleich(int $id, array $anteile): bool {
        $da = []; $neu = [];
        foreach (Speicher::zeilen('SELECT art, kuerzel, SUM(anzahl) AS n FROM anteile WHERE einlesung = ? GROUP BY art, kuerzel', [$id]) as $z) $da[$z['art'] . "\t" . $z['kuerzel']] = (int)$z['n'];
        foreach ($anteile as $art => $leute) foreach ($leute as $wer => $liste) $neu[$art . "\t" . $wer] = array_sum($liste);
        ksort($da); ksort($neu);
        return $da === $neu;
    }

    /** Was beim Übernehmen in dieses Quartal zu sagen ist. @param array<string,array<array-key,array<string,int>>> $anteile @return array{sperre:string, ersetzt:bool, texte:list<string>} */
    public static function lage(string $bereich, string $pruef, string $stand, string $q, array $anteile): array {
        $name = Statistik::BEREICHE[$bereich]; $texte = []; $ersetzt = false; $sperre = '';
        if ($stand < Quartal::beginn($q)) $sperre = 'Die Datei ist vom ' . Quartal::tag($stand) . ', also von vor dem ' . Quartal::name($q) . '. Bitte das Quartal prüfen.';
        elseif ($stand <= Quartal::ende($q)) $texte[] = Quartal::name($q) . ' lief am ' . Quartal::tag($stand) . ' noch. Die Zahlen gelten als Zwischenstand.';
        $da = self::datei($q, $bereich);
        // Gleiche Zahlen, aber jetzt nach dem Ende des Quartals ausgegeben: dann wird aus dem Zwischenstand das ganze Quartal
        if ($da !== null && $da['pruef'] === $pruef && $sperre === '' && ((int)$da['voll'] === 1 || $stand <= Quartal::ende($q)) && self::personenGleich((int)$da['id'], $anteile)) $sperre = 'Genau diese Zahlen sind für ' . Quartal::name($q) . ' schon eingelesen.';
        elseif ($da !== null) { $ersetzt = true; $texte[] = $name . ' für ' . Quartal::name($q) . ' gibt es schon (' . Quartal::tag(Quartal::tagVon((int)$da['zeit'])) . ', ' . $da['wer'] . ', ' . Zahl::euro((int)$da['summe']) . ') und wird ersetzt. Das lässt sich rückgängig machen.'; }
        if ($sperre === '' && Speicher::zahl("SELECT COUNT(*) FROM einlesungen WHERE quartal = ? AND bereich = ? AND quelle = 'sicherung'", [$q, $bereich]) > 0)
            $texte[] = $name . ' für ' . Quartal::name($q) . ' gibt es auch aus der Sicherung. Praxisherz vergleicht beide und zählt nichts doppelt.';
        foreach (Speicher::zeilen("SELECT quartal FROM einlesungen WHERE quelle = 'datei' AND aktiv = 1 AND pruef = ? AND quartal <> ? ORDER BY quartal DESC LIMIT 1", [$pruef, $q]) as $z) $texte[] = 'Dieselben Zahlen stehen schon unter ' . Quartal::name($z['quartal']) . '. War in T2med der richtige Zeitraum gewählt?';
        return ['sperre' => $sperre, 'ersetzt' => $ersetzt, 'texte' => $texte];
    }
    /** Was für dieses Quartal und diesen Bereich gilt: Datei oder Sicherung, nie beides. */
    public static function aktiv(string $q, string $bereich): ?array { $z = Speicher::zeile('SELECT * FROM einlesungen WHERE quartal = ? AND bereich = ? AND aktiv = 1', [$q, $bereich]); return $z === null ? null : Sicherung::mitStand($z); }
    /** Zuletzt eingelesene Statistik-Datei, auch wenn gerade die Sicherung gilt. */
    public static function datei(string $q, string $bereich): ?array { return Speicher::zeile("SELECT * FROM einlesungen WHERE quartal = ? AND bereich = ? AND quelle = 'datei' ORDER BY id DESC LIMIT 1", [$q, $bereich]); }
    /** nur die jüngste Datei je Quartal und Bereich (Tabelle e) */
    private const JUENGSTE = "e.quelle = 'datei' AND NOT EXISTS(SELECT 1 FROM einlesungen n WHERE n.quartal = e.quartal AND n.bereich = e.bereich AND n.quelle = 'datei' AND n.id > e.id)";

    /**
     * Welche Einlesung gilt? Die Datei geht vor. Nur ein Zwischenstand aus einer Datei weicht einer jüngeren Sicherung, sonst blieben mitten im Quartal alte Zahlen stehen.
     * Aufruf in einer Transaktion; schreibt nur, wenn sich etwas ändert.
     */
    public static function ordnen(string $q, string $bereich): void {
        $d = self::datei($q, $bereich); $s = Speicher::zeile("SELECT * FROM einlesungen WHERE quartal = ? AND bereich = ? AND quelle = 'sicherung'", [$q, $bereich]);
        $gilt = $d !== null && ((int)$d['voll'] === 1 || $s === null || Sicherung::mitStand($s)['stand'] <= $d['stand']) ? $d : $s;
        if ($gilt === null || ((int)$gilt['aktiv'] === 1 && Speicher::zahl('SELECT COUNT(*) FROM einlesungen WHERE quartal = ? AND bereich = ? AND aktiv = 1', [$q, $bereich]) === 1)) return;
        Speicher::tun('UPDATE einlesungen SET aktiv = 0 WHERE quartal = ? AND bereich = ? AND aktiv = 1', [$q, $bereich]);
        Speicher::tun('UPDATE einlesungen SET aktiv = 1 WHERE id = ?', [$gilt['id']]);
    }

    /**
     * Alles oder nichts. @param list<array{id:mixed, quartal:mixed, ersetzen?:mixed}> $dateien
     * @return array{lauf:string, zahl:int, quartal:string}
     */
    public static function uebernehmen(array $dateien, string $login, string $wer): array {
        if ($dateien === [] || count($dateien) > self::MAX_DATEIEN) throw new \InvalidArgumentException($dateien === [] ? 'Bitte zuerst eine Datei wählen.' : 'Höchstens ' . self::MAX_DATEIEN . ' Dateien auf einmal.');
        return Speicher::schreiben(static function () use ($dateien, $login, $wer): array {
            $jetzt = Quartal::jetzt(); $lauf = bin2hex(random_bytes(8)); $schon = []; $neueste = ''; $zeilen = Speicher::pdo()->prepare('INSERT INTO zeilen(einlesung, vertrag, ziffer, abr, text, anzahl, summe, punkte) VALUES(?,?,?,?,?,?,?,?)');
            $anteile = Speicher::pdo()->prepare('INSERT INTO anteile(einlesung, art, kuerzel, vertrag, ziffer, abr, anzahl) VALUES(?,?,?,?,?,?,?)');
            foreach ($dateien as $d) {
                $q = $d['quartal'] ?? null;
                if (!Quartal::gueltig($q) || !in_array($q, Quartal::wahl(), true)) throw new \InvalidArgumentException('Bitte für jede Datei ein Quartal wählen.');
                $v = is_string($d['id'] ?? null) ? Speicher::zeile('SELECT * FROM vorschau WHERE id = ? AND login = ? AND zeit >= ?', [$d['id'], $login, $jetzt - self::FRIST]) : null;
                if ($v === null) throw new \InvalidArgumentException('Die Vorschau ist abgelaufen. Bitte die Dateien noch einmal wählen.');
                $b = (string)$v['bereich'];
                if (isset($schon["$q $b"])) throw new \InvalidArgumentException('Für ' . Quartal::name($q) . ' sind zwei Dateien mit ' . Statistik::BEREICHE[$b] . ' dabei. Bitte eine entfernen oder das Quartal ändern.');
                $schon["$q $b"] = true;
                $daten = (array)json_decode((string)$v['daten'], true, 512, JSON_THROW_ON_ERROR);
                if (!Einst::jeBenutzer()) $daten['anteile']['benutzer'] = [];      // inzwischen ausgeschaltet
                $lage = self::lage($b, (string)$v['pruef'], (string)$v['stand'], $q, $daten['anteile']);
                if ($lage['sperre'] !== '') throw new \InvalidArgumentException(Statistik::BEREICHE[$b] . ': ' . $lage['sperre']);
                if ($lage['ersetzt'] && ($d['ersetzen'] ?? false) !== true) throw new Konflikt(Statistik::BEREICHE[$b] . ' für ' . Quartal::name($q) . ' wurde inzwischen schon eingelesen. Bitte die Datei noch einmal wählen und ansehen.');
                // Nur eine Fassung davor bleibt
                Speicher::tun("DELETE FROM einlesungen WHERE quartal = ? AND bereich = ? AND quelle = 'datei' AND id < ?", [$q, $b, (int)(self::datei($q, $b)['id'] ?? 0)]);
                Speicher::tun('INSERT INTO einlesungen(quartal, bereich, zeit, stand, voll, wer, pruef, zeilen, summe, lauf, aktiv) VALUES(?,?,?,?,?,?,?,?,?,?,0)', [$q, $b, $jetzt, $v['stand'], $v['stand'] > Quartal::ende($q) ? 1 : 0, mb_substr($wer, 0, 100), $v['pruef'], count($daten['zeilen']), array_sum(array_column($daten['zeilen'], 'summe')), $lauf]);
                $id = (int)Speicher::pdo()->lastInsertId();
                foreach ($daten['zeilen'] as $z) $zeilen->execute([$id, $z['vertrag'], $z['ziffer'], $z['abr'], $z['text'], $z['anzahl'], $z['summe'], $z['punkte'] ?? 0]);
                foreach ($daten['anteile'] as $art => $leute) {
                    foreach ($leute as $kuerzel => $liste) foreach ($liste as $s => $n) $anteile->execute([$id, $art, (string)$kuerzel, ...explode("\t", (string)$s), $n]);
                }
                self::ordnen($q, $b);
                Speicher::tun('DELETE FROM vorschau WHERE id = ?', [$v['id']]);
                $neueste = max($neueste, $q);
            }
            Sicherung::texteErgaenzen();
            return ['lauf' => $lauf, 'zahl' => count($dateien), 'quartal' => $neueste];
        });
    }

    /** Rückgängig: die Einlesungen dieses Laufs weg, die davor gelten wieder. @return int wie viele */
    public static function zuruecknehmen(string $lauf): int {
        return Speicher::schreiben(static function () use ($lauf): int {
            $n = 0;
            foreach (Speicher::zeilen('SELECT e.id FROM einlesungen e WHERE e.lauf = ? AND ' . self::JUENGSTE, [$lauf]) as $z) { self::entfernen((int)$z['id']); $n++; }
            if ($n === 0) throw new \InvalidArgumentException('Das ist schon rückgängig gemacht oder inzwischen ersetzt.');
            return $n;
        });
    }
    /** Eine Statistik-Datei entfernen. @return string was danach gilt: datei (die davor), sicherung oder '' */
    public static function entfernen(int $id): string {
        return Speicher::schreiben(static function () use ($id): string {
            $z = Speicher::zeile('SELECT e.* FROM einlesungen e WHERE e.id = ? AND ' . self::JUENGSTE, [$id]);
            if ($z === null) throw new \InvalidArgumentException('Diese Einlesung gibt es nicht mehr.');
            Speicher::tun('DELETE FROM einlesungen WHERE id = ?', [$id]);
            self::ordnen($z['quartal'], $z['bereich']);
            return (string)(self::aktiv($z['quartal'], $z['bereich'])['quelle'] ?? '');
        });
    }
    /** Lässt sich dieser Lauf noch zurücknehmen? */
    public static function lauf(string $lauf): bool { return preg_match('/^[0-9a-f]{16}$/D', $lauf) === 1 && Speicher::zahl('SELECT COUNT(*) FROM einlesungen e WHERE e.lauf = ? AND ' . self::JUENGSTE, [$lauf]) > 0; }

    /** Alte Quartale nach der Löschfrist „quartale“ löschen (ab Werk unbegrenzt) und abgelaufene Vorschauen. */
    public static function aufraeumen(): void {
        Speicher::tun('DELETE FROM vorschau WHERE zeit < ?', [Quartal::jetzt() - self::FRIST]);
        if (($tag = aw_modul()->fristen()->tag('quartale', Einst::fristBisher(), Quartal::jetzt())) !== null) {
            $grenze = Quartal::vom($tag);      // nur ganze Quartale davor
            foreach (['einlesungen', 'geprueft', 'sicherung', 'pruefstatistik', 'bescheide', 'nachmelden'] as $t) Speicher::tun("DELETE FROM $t WHERE quartal < ?", [$grenze]);
            Speicher::tun("DELETE FROM einstellungen WHERE name LIKE 'quartal:%' AND substr(name, 9) < ?", [$grenze]); BescheidTeile::aufraeumen();
        }
    }
    /** Quartale mit Zahlen, das neueste zuerst. @return array<string, array<string, array<string,mixed>>> Quartal → Bereich → was gilt */
    public static function bestand(): array {
        $aus = [];
        foreach (Speicher::zeilen('SELECT * FROM einlesungen WHERE aktiv = 1 ORDER BY quartal DESC') as $z) $aus[$z['quartal']][$z['bereich']] = Sicherung::mitStand($z);
        return $aus;
    }
    /** Eingelesene Statistik-Dateien, das neueste Quartal zuerst; frueher = es gibt eine davor. @return array<string, array<string, array<string,mixed>>> */
    public static function dateien(): array {
        $aus = [];
        foreach (Speicher::zeilen("SELECT e.*, EXISTS(SELECT 1 FROM einlesungen v WHERE v.quartal = e.quartal AND v.bereich = e.bereich AND v.quelle = 'datei' AND v.id < e.id) AS frueher FROM einlesungen e WHERE " . self::JUENGSTE . ' ORDER BY e.quartal DESC') as $z) $aus[$z['quartal']][$z['bereich']] = $z;
        return $aus;
    }
}
