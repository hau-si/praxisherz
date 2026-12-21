<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Zeitfenster und Wochenraster (Wunsch des Nutzers 16.12.2026, Entwurf B):
 * - Zeitfenster (z. B. Vormittag, Nachmittag) gelten für alle Arbeitsplätze, je mit Wochentagen.
 * - Einteilung: Aufgabe eines Arbeitsplatzes je Wochentag in einem Zeitfenster (0 = ganztags) mit Reihenfolge; höchstens einmal je Tag.
 *   Eine eingeteilte Aufgabe erscheint nur an den Tagen ihrer Zeilen (überfällige trotzdem); ohne Zeilen an allen Tagen wie bisher.
 *   Bei täglichen Aufgaben folgen die Wochentage der Aufgabe den Zeilen (sonst zählte ein Tag ohne Zeile als versäumt).
 * - Arbeitsplatz einer Person je Zeitfenster: eigene Wahl (Fenster, dann ganzer Tag) vor Dienstplan vor Wochenplan (Fenster, dann ganzer Tag).
 */
final class Einteilung {
    public const MAX_FENSTER = 6;
    /** Vorschlag zum Übernehmen, wenn noch keine Zeitfenster angelegt sind. */
    public const VORSCHLAG = [['Vormittag', 450, 750], ['Nachmittag', 840, 1080]];
    /** Minute des Tages für Tests; sonst die Uhrzeit. */
    public static ?int $minute = null;

    private static function pdo(): \PDO { return Speicher::pdo(); }
    private static function alle(string $sql, array $p = []): array { $st = self::pdo()->prepare($sql); $st->execute($p); return $st->fetchAll(); }

    // ---- Zeitfenster ------------------------------------------------------------------------------------------------

    /** @return list<array{id:int,name:string,von:int,bis:int,tage:string}> aktive Zeitfenster nach Beginn */
    public static function fenster(): array {
        return array_map(fn($f) => ['id' => (int)$f['id'], 'name' => (string)$f['name'], 'von' => (int)$f['von'], 'bis' => (int)$f['bis'], 'tage' => (string)$f['tage']],
            self::alle('SELECT id, name, von, bis, tage FROM zeitfenster WHERE aktiv = 1 ORDER BY von, id'));
    }

    /** @return list<array> Zeitfenster an einem Wochentag (1 = Montag) */
    public static function fensterAm(int $wochentag): array { return array_values(array_filter(self::fenster(), fn($f) => str_contains($f['tage'], (string)$wochentag))); }

    /** @return array<int,array> Kennung → Zeitfenster */
    public static function fensterNachId(): array { return array_column(self::fenster(), null, 'id'); }

    public static function uhr(int $min): string { return sprintf('%02d:%02d', intdiv($min, 60), $min % 60); }

    public static function fensterText(array $f): string { return $f['name'] . ' ' . self::uhr($f['von']) . '–' . self::uhr($f['bis']); }

    private static function minuten(mixed $wert, string $feld): int {
        $t = is_string($wert) ? trim($wert) : '';
        if (!preg_match('/^([01]?[0-9]|2[0-3])[:.]?([0-5][0-9])$/D', $t, $m)) throw new InvalidArgumentException('„' . $feld . '“: bitte eine Uhrzeit wie 07:30.');
        return (int)$m[1] * 60 + (int)$m[2];
    }

    public static function fensterSpeichern(int $id, array $d): int {
        $name = Aufgaben::zeile($d['name'] ?? '', 'Name des Zeitfensters', 30);
        $von = self::minuten($d['von'] ?? '', 'von');
        $bis = self::minuten($d['bis'] ?? '', 'bis');
        if ($bis <= $von) throw new InvalidArgumentException('„bis“ muss nach „von“ liegen.');
        $tage = '';
        $gew = array_map('strval', is_array($d['tage'] ?? null) ? $d['tage'] : []);
        foreach (array_keys(Aufgaben::TAGE) as $t) if (in_array((string)$t, $gew, true)) $tage .= $t;
        if ($tage === '') throw new InvalidArgumentException('Zeitfenster: bitte mindestens einen Wochentag wählen.');
        foreach (self::fenster() as $f) {
            if ($f['id'] === $id) continue;
            if (mb_strtolower($f['name']) === mb_strtolower($name)) throw new InvalidArgumentException('Dieses Zeitfenster gibt es schon.');
            // Überschneidung nur an gemeinsamen Tagen verboten: sonst wäre unklar, welches Fenster gerade gilt.
            if ($von < $f['bis'] && $f['von'] < $bis && array_intersect(str_split($tage), str_split($f['tage']))) throw new InvalidArgumentException('„' . $name . '“ überschneidet sich mit „' . $f['name'] . '“.');
        }
        $p = self::pdo();
        if ($id > 0) {
            if (!isset(self::fensterNachId()[$id])) throw new InvalidArgumentException('Dieses Zeitfenster gibt es nicht mehr.');
            $p->prepare('UPDATE zeitfenster SET name = ?, von = ?, bis = ?, tage = ? WHERE id = ?')->execute([$name, $von, $bis, $tage, $id]);
            return $id;
        }
        if (count(self::fenster()) >= self::MAX_FENSTER) throw new InvalidArgumentException('Höchstens ' . self::MAX_FENSTER . ' Zeitfenster.');
        $p->prepare('INSERT INTO zeitfenster (name, von, bis, tage) VALUES (?, ?, ?, ?)')->execute([$name, $von, $bis, $tage]);
        return (int)$p->lastInsertId();
    }

    /** Zeitfenster entfernen: Aufgaben darin stehen danach ganztags, Einteilungen der Personen für dieses Fenster entfallen. */
    public static function fensterLoeschen(int $id): void {
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('UPDATE zeitfenster SET aktiv = 0 WHERE id = ?')->execute([$id]);
        $p->prepare('UPDATE einteilung SET fenster = 0 WHERE fenster = ?')->execute([$id]);
        $p->prepare('DELETE FROM plan WHERE fenster = ?')->execute([$id]);
        $p->prepare('DELETE FROM wahl WHERE fenster = ?')->execute([$id]);
        $p->commit();
    }

    /** Vormittag und Nachmittag (Mo–Fr) anlegen, wenn es noch keine Zeitfenster gibt. */
    public static function vorschlag(): void {
        if (self::fenster()) throw new InvalidArgumentException('Es gibt schon Zeitfenster.');
        foreach (self::VORSCHLAG as [$n, $v, $b]) self::fensterSpeichern(0, ['name' => $n, 'von' => self::uhr($v), 'bis' => self::uhr($b), 'tage' => ['1', '2', '3', '4', '5']]);
    }

    /**
     * Zeitfenster, das an diesem Tag „jetzt“ gilt: heute das laufende, sonst das nächste, sonst das letzte; an anderen Tagen das erste.
     * 0 = an diesem Tag gibt es keine Zeitfenster.
     */
    public static function aktuell(?string $tag = null): int {
        $tag ??= date('Y-m-d');
        $liste = self::fensterAm((int)date('N', (int)strtotime($tag)));
        if (!$liste) return 0;
        if ($tag !== date('Y-m-d')) return $liste[0]['id'];
        $jetzt = self::$minute ?? (int)date('G') * 60 + (int)date('i');
        foreach ($liste as $f) if ($jetzt < $f['bis']) return $f['id'];
        return $liste[count($liste) - 1]['id'];
    }

    // ---- Einteilung der Aufgaben (Wochenraster) ---------------------------------------------------------------------

    /** @return array<int,array<int,array{fenster:int,pos:int}>> Aufgabe → Wochentag → Zeitfenster und Reihenfolge */
    public static function zeilen(): array {
        $out = [];
        foreach (self::alle('SELECT aufgabe, wochentag, fenster, pos FROM einteilung') as $z) $out[(int)$z['aufgabe']][(int)$z['wochentag']] = ['fenster' => (int)$z['fenster'], 'pos' => (int)$z['pos']];
        return $out;
    }

    /** @return list<int> aktive Aufgaben eines Arbeitsplatzes */
    private static function aufgabenVon(int $platz): array {
        return array_map('intval', array_column(self::alle("SELECT id FROM aufgaben WHERE aktiv = 1 AND art = 'platz' AND ziel = ?", [$platz]), 'id'));
    }

    /**
     * Wochenraster eines Arbeitsplatzes ganz ersetzen (Ziehen im Browser schickt alles auf einmal).
     * @param list<mixed> $zeilen [Aufgabe, Wochentag, Zeitfenster] in der Reihenfolge der Zellen
     */
    public static function speichern(int $platz, array $zeilen): void {
        $erlaubt = self::aufgabenVon($platz);
        $fenster = self::fensterNachId();
        $sauber = [];
        $pos = [];
        foreach ($zeilen as $z) {
            if (!is_array($z) || count($z) !== 3) throw new InvalidArgumentException('Ungültige Einteilung.');
            [$a, $t, $f] = array_map(fn($x) => is_int($x) || (is_string($x) && ctype_digit($x)) ? (int)$x : -1, array_values($z));
            if (!in_array($a, $erlaubt, true)) throw new InvalidArgumentException('Diese Aufgabe gehört nicht zu diesem Arbeitsplatz. Bitte die Seite neu laden.');
            if (!isset(Aufgaben::TAGE[$t])) throw new InvalidArgumentException('Ungültiger Wochentag.');
            if ($f !== 0 && (!isset($fenster[$f]) || !str_contains($fenster[$f]['tage'], (string)$t))) throw new InvalidArgumentException('Dieses Zeitfenster gibt es an diesem Tag nicht.');
            if (isset($sauber[$a . ':' . $t])) throw new InvalidArgumentException('Eine Aufgabe steht höchstens einmal je Tag im Raster.');
            $k = $t . ':' . $f;
            $pos[$k] = ($pos[$k] ?? 0) + 1;
            $sauber[$a . ':' . $t] = [$a, $t, $f, $pos[$k]];
        }
        $p = self::pdo();
        $p->beginTransaction();
        if ($erlaubt) $p->exec('DELETE FROM einteilung WHERE aufgabe IN (' . implode(',', $erlaubt) . ')');
        $st = $p->prepare('INSERT INTO einteilung (aufgabe, wochentag, fenster, pos) VALUES (?, ?, ?, ?)');
        foreach ($sauber as $z) $st->execute($z);
        foreach ($erlaubt as $a) self::tageAngleichen($a);
        $p->commit();
    }

    /**
     * Einteilung eines Tages auf andere Tage übernehmen. $fenster -1 = ganzer Tag (der Zieltag wird gleich), sonst nur dieses Zeitfenster.
     * Zeilen in Zeitfenstern, die es am Zieltag nicht gibt, bleiben weg (gezählt in „ausgelassen“).
     * @param list<mixed> $nach Wochentage @return array{tage:int,ausgelassen:int}
     */
    public static function kopieren(int $platz, int $von, int $fenster, array $nach): array {
        if (!isset(Aufgaben::TAGE[$von])) throw new InvalidArgumentException('Ungültiger Wochentag.');
        $ziele = array_values(array_unique(array_filter(array_map('intval', array_filter($nach, fn($x) => is_string($x) || is_int($x))), fn($t) => isset(Aufgaben::TAGE[$t]) && $t !== $von)));
        if (!$ziele) throw new InvalidArgumentException('Bitte mindestens einen anderen Tag wählen.');
        $fl = self::fensterNachId();
        if ($fenster > 0 && !isset($fl[$fenster])) throw new InvalidArgumentException('Dieses Zeitfenster gibt es nicht mehr.');
        $aufgaben = self::aufgabenVon($platz);
        $alle = self::zeilen();
        $liste = [];
        foreach ($aufgaben as $a) foreach ($alle[$a] ?? [] as $t => $z) $liste[] = [$a, $t, $z['fenster'], $z['pos']];
        usort($liste, fn($x, $y) => [$x[1], $x[3]] <=> [$y[1], $y[3]]);
        $quelle = array_values(array_filter($liste, fn($z) => $z[1] === $von && ($fenster < 0 || $z[2] === $fenster)));
        $aus = 0;
        foreach ($ziele as $ziel) {
            // ganzer Tag: alles am Zieltag weg; ein Fenster: was dort stand und was neu hinkommt, aus dem Zieltag nehmen
            $neu = array_values(array_filter($quelle, function ($z) use ($ziel, $fl, &$aus) {
                if ($z[2] > 0 && !str_contains($fl[$z[2]]['tage'], (string)$ziel)) { $aus++; return false; }
                return true;
            }));
            $ids = array_column($neu, 0);
            $liste = array_values(array_filter($liste, fn($z) => $z[1] !== $ziel || ($fenster >= 0 && $z[2] !== $fenster && !in_array($z[0], $ids, true))));
            foreach ($neu as $z) $liste[] = [$z[0], $ziel, $z[2], $z[3]];
        }
        usort($liste, fn($x, $y) => [$x[1], $x[2], $x[3]] <=> [$y[1], $y[2], $y[3]]);
        self::speichern($platz, array_map(fn($z) => [$z[0], $z[1], $z[2]], $liste));
        return ['tage' => count($ziele), 'ausgelassen' => $aus];
    }

    /** Neue Aufgabe aus einer Zelle des Rasters („+“): ans Ende dieser Zelle. */
    public static function anhaengen(int $aufgabe, int $tag, int $fenster): void {
        $a = Aufgaben::aufgabe($aufgabe);
        if (!$a || $a['art'] !== 'platz' || !isset(Aufgaben::TAGE[$tag])) return;
        $fl = self::fensterNachId();
        if ($fenster !== 0 && (!isset($fl[$fenster]) || !str_contains($fl[$fenster]['tage'], (string)$tag))) $fenster = 0;
        $p = self::pdo();
        $st = $p->prepare('SELECT COALESCE(MAX(e.pos), 0) + 1 FROM einteilung e JOIN aufgaben a ON a.id = e.aufgabe WHERE a.aktiv = 1 AND a.art = \'platz\' AND a.ziel = ? AND e.wochentag = ? AND e.fenster = ?');
        $st->execute([(int)$a['ziel'], $tag, $fenster]);
        $p->prepare('INSERT OR REPLACE INTO einteilung (aufgabe, wochentag, fenster, pos) VALUES (?, ?, ?, ?)')->execute([$aufgabe, $tag, $fenster, (int)$st->fetchColumn()]);
        self::tageAngleichen($aufgabe);
    }

    /**
     * Nach dem Speichern einer Aufgabe: Zeilen passend halten. Nicht mehr an einem Arbeitsplatz (oder an einem anderen) ⇒ Zeilen weg.
     * Täglich: Tage, die in der Aufgabe abgewählt wurden, verlieren ihre Zeile; neu gewählte bekommen eine (Zeitfenster der ersten Zeile, ans Ende).
     */
    public static function nachAufgabe(int $id, ?int $alterPlatz): void {
        $a = Aufgaben::aufgabe($id);
        $p = self::pdo();
        $zeilen = self::zeilen()[$id] ?? [];
        if (!$a || !$zeilen) return;
        if ($a['art'] !== 'platz' || ($alterPlatz !== null && (int)$a['ziel'] !== $alterPlatz)) { $p->prepare('DELETE FROM einteilung WHERE aufgabe = ?')->execute([$id]); return; }
        if ($a['intervall'] !== 'tag') return;
        $tage = array_map('intval', str_split((string)$a['wochentage']));
        foreach (array_keys($zeilen) as $t) if (!in_array($t, $tage, true)) $p->prepare('DELETE FROM einteilung WHERE aufgabe = ? AND wochentag = ?')->execute([$id, $t]);
        $erste = $zeilen[array_key_first($zeilen)]['fenster'];
        foreach ($tage as $t) if (!isset($zeilen[$t])) self::anhaengen($id, $t, $erste);
    }

    /** Tägliche Aufgabe mit Zeilen: Wochentage der Aufgabe = Tage der Zeilen. */
    private static function tageAngleichen(int $aufgabe): void {
        $tage = array_column(self::alle('SELECT wochentag FROM einteilung WHERE aufgabe = ? ORDER BY wochentag', [$aufgabe]), 'wochentag');
        if ($tage) self::pdo()->prepare("UPDATE aufgaben SET wochentage = ? WHERE id = ? AND intervall = 'tag'")->execute([implode('', $tage), $aufgabe]);
    }

    // ---- Arbeitsplatz der Personen je Zeitfenster -------------------------------------------------------------------

    // ---- Bereich je PC -------------------------------------------------------------------------------------------------

    /** PC des Browsers der angemeldeten Person (Arbeitsplatz der Basis: id, name) – gilt nur für diesen Login; null = unbekannt. */
    public static ?array $pc = null;

    /**
     * Bereich des PCs laut Basis (Einrichtung → Arbeitsplätze, Reiter „PCs“): dann schlägt die Startseite ihn nur vor (Wahl des Nutzers
     * 21.12.2026: ein Plan, eine Ausnahme). null = die Basis führt noch keine Bereiche; dann gilt die frühere Zuordnung pc_bereich wie bisher.
     */
    public static ?int $pcBasis = null;

    /** Merkt den PC dieses Aufrufs ($k->arbeitsplatz()) für die angemeldete Person; $basis = die Basis führt die Bereiche. */
    public static function pcSetzen(string $login, ?array $platz, bool $basis = false): void {
        self::$pc = $platz !== null && preg_match('/^[0-9a-f]{16}$/D', (string)($platz['id'] ?? '')) ? ['login' => $login, 'id' => (string)$platz['id'], 'name' => mb_substr((string)($platz['name'] ?? ''), 0, 40)] : null;
        self::$pcBasis = $basis ? (self::$pc !== null ? max(0, (int)($platz['bereich'] ?? 0)) : 0) : null;
    }

    /** Bereich, den die Startseite für heute vorschlägt (PC laut Basis); 0 = keiner. */
    public static function pcVorschlag(string $login): int {
        return self::$pcBasis !== null && self::$pc !== null && self::$pc['login'] === $login ? self::$pcBasis : 0;
    }

    /** Bereich (Arbeitsplatz in Aufgaben) eines PCs; 0 = keiner. */
    public static function pcBereich(string $pc): int {
        $z = self::alle('SELECT pc_bereich.platz FROM pc_bereich JOIN plaetze ON plaetze.id = pc_bereich.platz AND plaetze.aktiv = 1 WHERE pc = ?', [$pc]);
        return $z ? (int)$z[0]['platz'] : 0;
    }

    /** @return list<array{pc:string,name:string,platz:int,geaendert:int}> zugeordnete PCs */
    public static function pcListe(): array {
        return array_map(fn($z) => ['pc' => (string)$z['pc'], 'name' => (string)$z['name'], 'platz' => (int)$z['platz'], 'geaendert' => (int)$z['geaendert']],
            self::alle('SELECT pc_bereich.* FROM pc_bereich JOIN plaetze ON plaetze.id = pc_bereich.platz ORDER BY pc_bereich.name'));
    }

    /** PC einem Bereich zuordnen ($platz 0 = Zuordnung entfernen). Zuordnen nur am PC selbst (Kennung aus der Basis), entfernen auch aus der Liste. */
    public static function pcZuordnen(string $pc, string $name, int $platz): void {
        if (!preg_match('/^[0-9a-f]{16}$/D', $pc)) throw new \InvalidArgumentException('Dieser Browser ist keinem PC zugeordnet.');
        if ($platz === 0) { self::pdo()->prepare('DELETE FROM pc_bereich WHERE pc = ?')->execute([$pc]); return; }
        if (!in_array($platz, array_map('intval', array_column(Aufgaben::plaetze(), 'id')), true)) throw new \InvalidArgumentException('Arbeitsplatz nicht gefunden.');
        $name = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name));
        self::pdo()->prepare('INSERT INTO pc_bereich (pc, name, platz, geaendert) VALUES (?, ?, ?, ?) ON CONFLICT(pc) DO UPDATE SET name = excluded.name, platz = excluded.platz, geaendert = excluded.geaendert')
            ->execute([$pc, mb_substr($name !== '' ? $name : $pc, 0, 40), $platz, time()]);
    }

    /**
     * Arbeitsplatz einer Person im Zeitfenster $fenster (0 = ganzer Tag) an $tag. Reihenfolge (Wahl des Nutzers 21.12.2026, „ein Plan, eine
     * Ausnahme“): Dienstplan, eigene Wahl für den Tag, Wochenplan (nur ohne das Modul Personal). Den Bereich des PCs schlägt die Startseite nur vor;
     * solange die Basis keine Bereiche führt, gilt er wie früher zwischen Wahl und Wochenplan.
     * @return array{platz:int,quelle:string}
     */
    public static function platzIm(string $login, string $tag, int $fenster): array {
        $aktiv = array_map('intval', array_column(Aufgaben::plaetze(), 'id'));
        $gilt = static fn(array $z): bool => $z && in_array((int)$z[0]['platz'], $aktiv, true);
        $fl = self::fensterNachId();
        $d = $fenster > 0 && isset($fl[$fenster]) ? Dienstplan::platzIm($login, $tag, $fl[$fenster]['von'], $fl[$fenster]['bis']) : Dienstplan::platz($login, $tag);
        if ($d > 0 && in_array($d, $aktiv, true)) return ['platz' => $d, 'quelle' => 'dienst'];
        foreach (array_unique([$fenster, 0]) as $f) {
            $w = self::alle('SELECT platz FROM wahl WHERE login = ? AND datum = ? AND fenster = ?', [$login, $tag, $f]);
            if ($gilt($w)) return ['platz' => (int)$w[0]['platz'], 'quelle' => 'wahl'];
        }
        if (self::$pcBasis === null && self::$pc !== null && self::$pc['login'] === $login && $tag === date('Y-m-d') && ($b = self::pcBereich(self::$pc['id'])) > 0) return ['platz' => $b, 'quelle' => 'pc'];
        // Genau ein Plan: führt das Modul Personal den Dienstplan, gilt der Wochenplan hier nicht (er wird dann auch nicht angezeigt).
        if (Dienstplan::aktiv()) return ['platz' => 0, 'quelle' => ''];
        $wt = (int)date('N', (int)strtotime($tag));
        foreach (array_unique([$fenster, 0]) as $f) {
            $z = self::alle('SELECT platz FROM plan WHERE login = ? AND wochentag = ? AND fenster = ?', [$login, $wt, $f]);
            if ($gilt($z)) return ['platz' => (int)$z[0]['platz'], 'quelle' => 'plan'];
        }
        return ['platz' => 0, 'quelle' => ''];
    }

    /**
     * Arbeitsplatz je Zeitfenster des Tages; Schlüssel 0 = ganzer Tag (gilt, wenn es keine Zeitfenster gibt).
     * @return array<int,array{platz:int,quelle:string}>
     */
    public static function plaetzeVon(string $login, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $out = [0 => self::platzIm($login, $tag, 0)];
        foreach (self::fensterAm((int)date('N', (int)strtotime($tag))) as $f) $out[$f['id']] = self::platzIm($login, $tag, $f['id']);
        return $out;
    }
}
