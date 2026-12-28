<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Personen, Räume und Geräte (Tabelle ressourcen) und wer davon für eine Terminart gebraucht wird (bedarf): Gruppe 1 = eine dieser Personen, jede weitere Gruppe = ein Raum oder Gerät, das dazu
 * frei sein muss. Ein Arbeitsplatz (bereich > 0, z. B. „Labor“) kommt aus der Basis; wie viele dort eingeteilt sind, sagt der Dienstplan. Nummer 1 gibt es immer; sie heißt anfangs „Praxis“ und zählt als Person. Solange es dabei bleibt, ist davon nirgends etwas zu sehen.
 */
final class Ressourcen {
    public const HOECHSTENS = 30;
    public const SPUREN_MAX = 6;
    private const NAME_MAX = 40;

    /** Alle Einträge: Personen, Arbeitsplätze, Räume und Geräte. bereich = Nummer in der Basis, 0 = kein Arbeitsplatz. @return list<array{id:int, person:bool, name:string, login:string, spuren:int, aktiv:bool, bereich:int}> */
    public static function liste(bool $nurAktive = false): array {
        // Heißt ein Gerät genauso wie ein Arbeitsplatz, steht am Arbeitsplatz dabei, dass er einer ist
        return array_map(static fn(array $z): array => ['id' => (int)$z['id'], 'person' => in_array($z['art'], ['praxis', 'person'], true), 'bereich' => (int)$z['bereich'], 'name' => $z['name'] . ((int)$z['doppelt'] ? ' (Arbeitsplatz)' : ''), 'login' => (string)$z['login'], 'spuren' => max(1, (int)$z['spuren']), 'aktiv' => (int)$z['aktiv'] === 1],
            Speicher::zeilen('SELECT r.*, r.bereich > 0 AND EXISTS (SELECT 1 FROM ressourcen x WHERE x.name = r.name AND x.bereich = 0) AS doppelt FROM ressourcen r' . ($nurAktive ? ' WHERE aktiv = 1' : '') . " ORDER BY art NOT IN ('praxis', 'person'), bereich = 0, id"));
    }

    /** Personen, die vergeben werden. @return array<int, string> Nummer → Name */
    public static function personen(): array { return array_column(array_filter(self::liste(true), static fn(array $r): bool => $r['person']), 'name', 'id'); }
    /** Gibt es mehr als eine Person? Erst dann nennen Tagesliste und „Termin vergeben“ Namen. */
    public static function mehrere(): bool { return count(self::personen()) > 1; }

    /** @param list<int> $ids @return list<string> */
    public static function namen(array $ids): array { return array_values(array_intersect_key(array_column(self::liste(), 'name', 'id'), array_flip($ids))); }

    /** Was braucht diese Terminart? Nur Eingeschaltetes, außer mit $alle. platz = ihr Arbeitsplatz, 0 = keiner. @return array{personen:list<int>, dazu:list<int>, platz:int} */
    public static function bedarf(string $art, bool $alle = false): array {
        $o = ['personen' => [], 'dazu' => [], 'platz' => 0];
        foreach (Speicher::zeilen('SELECT b.gruppe, r.id, r.bereich FROM bedarf b JOIN ressourcen r ON r.id = b.ressource WHERE b.terminart = ?' . ($alle ? '' : ' AND r.aktiv = 1') . ' ORDER BY b.gruppe, r.id', [$art]) as $z)
            if ((int)$z['bereich']) $o['platz'] = (int)$z['id']; else $o[(int)$z['gruppe'] === 1 ? 'personen' : 'dazu'][] = (int)$z['id'];
        return $o;
    }

    /** So viele Termine dieser Art können zur selben Zeit laufen, wenn alle da sind; an einem Arbeitsplatz zählen hier nur die Plätze. $personen = nur diese, null = alle */
    public static function gleichzeitig(string $art, ?array $personen = null): int {
        $spuren = array_column(self::liste(true), 'spuren', 'id'); $b = self::bedarf($art);
        $zahl = static fn(array $ids): array => array_map(static fn(int $id): int => $spuren[$id] ?? 0, $ids);
        $je = $zahl([...$b['dazu'], ...($b['platz'] ? [$b['platz']] : [])]);
        if ($b['personen'] || !$je) $je[] = array_sum($zahl($personen === null ? $b['personen'] : array_values(array_intersect($b['personen'], $personen))));
        return min($je);
    }

    // ---- Wer ist da? ----------------------------------------------------------------------------------------------------

    /** Wer von diesen Personen fehlt an dem Tag laut Modul Personal? @param list<int> $ids @return array<int, string> Nummer → ganz | vm | nm */
    public static function weg(array $ids, string $tag): array {
        $o = [];
        if ($ids && Besetzung::lesen()) foreach (self::liste() as $r) if ($r['login'] !== '' && in_array($r['id'], $ids, true) && ($w = Besetzung::weg($r['login'], $tag)) !== '') $o[$r['id']] = $w;
        return $o;
    }

    /** Fehlt jemand mit dieser Angabe zu dieser Zeit? vm = vor 12 Uhr, nm = ab 12 Uhr */
    public static function fehlt(string $weg, int $von, int $bis): bool { return match ($weg) { 'ganz' => true, 'vm' => $von < 720, 'nm' => $bis > 720, default => false }; }

    /** „Dr. Muster nicht da“ @param list<int> $ids */
    public static function nichtDa(array $ids): string { return self::und(self::namen($ids)) . ' nicht da'; }

    /** „A, B und C“ @param list<string> $namen */
    public static function und(array $namen): string { return implode(' und ', array_filter([implode(', ', array_slice($namen, 0, -1)), (string)end($namen)], static fn(string $x): bool => $x !== '')); }

    /**
     * Bedarf zum Einschieben: nur wer da, nicht gesperrt und nicht ausgefallen ist; ist das niemand, trotzdem alle. $person = nur sie (0 = egal).
     * @param array<int, list<array{0:int,1:int}>> $bedarf Frei::bedarf() @return array<int, list<array{0:int,1:int}>>
     */
    public static function einschieben(array $bedarf, string $tag, int $von, int $bis, int $person = 0): array {
        $alle = array_column($bedarf[1] ?? [], 0);
        if (count($alle) < 2) return $bedarf;
        $weg = self::weg($alle, $tag); $sperren = Zeitsperre::amTag($tag);
        $da = array_values(array_filter($alle, static fn(int $id): bool => !self::fehlt($weg[$id] ?? '', $von, $bis) && !Zeitsperre::trifft($sperren, $von, $bis, $id)));
        $da = Ausfall::da((int)Zeit::punkt($tag, $von), (int)Zeit::punkt($tag, $bis), $da);
        return Frei::nur($bedarf, in_array($person, $alle, true) ? [$person] : ($da ?: $alle));
    }

    /** Person je Termin eines Tages. @return array<int, array{id:int, name:string}> Termin → Person */
    public static function jeTermin(string $tag): array {
        $o = [];
        foreach (Speicher::zeilen("SELECT DISTINCT z.termin, r.id, r.name FROM termine t JOIN zellen z ON z.termin = t.id JOIN ressourcen r ON r.id = z.ressource WHERE t.tag = ? AND r.art IN ('praxis', 'person') ORDER BY r.id", [$tag]) as $z) $o[(int)$z['termin']] ??= ['id' => (int)$z['id'], 'name' => (string)$z['name']];
        return $o;
    }

    // ---- Einträge ändern ------------------------------------------------------------------------------------------------

    private static function eine(int $id): array { foreach (self::liste() as $r) if ($r['id'] === $id) return $r; throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.'); }

    /** Anlegen ($id = 0) oder ändern: name, art (person | geraet, nur beim Anlegen), spuren, login (Konto oder ''). $konten = wählbare Anmeldenamen. @return int Nummer */
    public static function speichern(int $id, array $in, array $konten = []): int {
        return Speicher::schreiben(static function () use ($id, $in, $konten): int {
            $alt = $id ? self::eine($id) : null;
            if ($alt && $alt['bereich']) {                                                             // Name und Bereich gehören der Basis
                Speicher::tun('UPDATE ressourcen SET spuren = CAST(? AS INTEGER) WHERE id = ?', [self::spuren($in, 'Plätze'), $id]);
                return $id;
            }
            $name = self::name($in['name'] ?? null);
            if ($name === '') throw new \InvalidArgumentException('Bitte einen Namen eintragen.');
            if (Speicher::zahl('SELECT COUNT(*) FROM ressourcen WHERE name = ? AND bereich = 0 AND id <> CAST(? AS INTEGER)', [$name, $id])) throw new \InvalidArgumentException('Diesen Namen gibt es schon.');
            $spuren = self::spuren($in, 'Gleichzeitig');
            $person = $alt ? $alt['person'] : ($in['art'] ?? '') === 'person';
            if (!$alt && !in_array($in['art'] ?? '', ['person', 'geraet'], true)) throw new \InvalidArgumentException('Bitte wählen: Person oder Raum oder Gerät.');
            $login = $alt['login'] ?? '';
            if (!$person) $login = '';
            elseif (is_string($in['login'] ?? null) && $in['login'] !== $login) {
                $login = $in['login'];
                if ($login !== '' && !in_array($login, $konten, true)) throw new \InvalidArgumentException('Dieses Konto gibt es nicht mehr.');
            }
            if ($login !== '' && Speicher::zahl('SELECT COUNT(*) FROM ressourcen WHERE login = ? AND id <> CAST(? AS INTEGER)', [$login, $id])) throw new \InvalidArgumentException('Dieses Konto ist schon einer anderen Person zugeordnet.');
            if ($alt) { Speicher::tun('UPDATE ressourcen SET name = ?, spuren = CAST(? AS INTEGER), login = ? WHERE id = ?', [$name, $spuren, $login, $id]); return $id; }
            if (self::voll()) throw new \InvalidArgumentException('Höchstens ' . self::HOECHSTENS . ' Einträge.');
            return self::neu($person ? 'person' : 'geraet', $name, $login, $spuren);
        });
    }

    private static function spuren(array $in, string $feld): int {
        $n = is_scalar($in['spuren'] ?? null) && ctype_digit((string)$in['spuren']) ? (int)$in['spuren'] : 0;
        if ($n < 1 || $n > self::SPUREN_MAX) throw new \InvalidArgumentException($feld . ': bitte 1 bis ' . self::SPUREN_MAX . '.');
        return $n;
    }

    /** Passt keine Person und kein Gerät mehr dazu? Arbeitsplätze zählen nicht mit: Sie entstehen von selbst. */
    public static function voll(): bool { return Speicher::zahl('SELECT COUNT(*) FROM ressourcen WHERE bereich = 0') >= self::HOECHSTENS; }

    /** Neue Zeile (in der Schreibsperre). Nummern nie zweimal: An früheren Terminen steht, bei wem sie waren */
    private static function neu(string $art, string $name, string $login = '', int $spuren = 1, int $bereich = 0): int {
        $neu = max((int)Speicher::wert('ressource_nr'), Speicher::zahl('SELECT MAX(id) FROM ressourcen')) + 1;
        Speicher::setzen('ressource_nr', (string)$neu);
        Speicher::tun('INSERT INTO ressourcen(id, art, name, login, spuren, aktiv, bereich) VALUES(CAST(? AS INTEGER), ?, ?, ?, CAST(? AS INTEGER), 1, CAST(? AS INTEGER))', [$neu, $art, $name, $login, $spuren, $bereich]);
        return $neu;
    }

    /** Eintrag zu einem Bereich der Basis; fehlt er noch, entsteht er mit einem Platz. @return int Nummer des Eintrags */
    public static function arbeitsplatz(int $bereich, string $name): int {
        return Speicher::schreiben(static fn(): int => (int)(Speicher::zeile('SELECT id FROM ressourcen WHERE bereich = CAST(? AS INTEGER) AND bereich > 0', [$bereich])['id'] ?? 0) ?: self::neu('raum', $name, bereich: $bereich));
    }

    /**
     * Personen aus den Konten der Basis anlegen. Gibt es eine Person mit diesem Namen noch ohne Konto, bekommt sie es; mit einem anderen Konto bleibt sie, wie sie ist.
     * @param list<string> $logins @param list<array<string,mixed>> $personen PraxisherzModul::personen() @return array{neu:list<string>, nicht:list<string>} Namen: angelegt oder verknüpft, ausgelassen
     */
    public static function ausKonten(array $logins, array $personen): array {
        return Speicher::schreiben(static function () use ($logins, $personen): array {
            $namen = array_column($personen, 'name', 'login'); $o = ['neu' => [], 'nicht' => []];
            foreach (array_unique($logins) as $login) {
                if (!isset($namen[$login])) throw new \InvalidArgumentException('Dieses Konto gibt es nicht mehr.');
                $name = self::name($namen[$login]) ?: $login;
                if (Speicher::zahl('SELECT COUNT(*) FROM ressourcen WHERE login = ?', [$login])) continue;                 // schon da
                $da = Speicher::zeile('SELECT id, art, login FROM ressourcen WHERE name = ? AND bereich = 0', [$name]);
                if ($da && ($da['login'] !== '' || $da['art'] === 'geraet')) { $o['nicht'][] = $name; continue; }
                if ($da) Speicher::tun('UPDATE ressourcen SET login = ? WHERE id = ?', [$login, $da['id']]);
                elseif (self::voll()) throw new \InvalidArgumentException('Höchstens ' . self::HOECHSTENS . ' Einträge.');
                else self::neu('person', $name, $login);
                $o['neu'][] = $name;
            }
            return $o;
        });
    }

    private static function name(mixed $t): string { return is_string($t) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t)), 0, self::NAME_MAX) : ''; }

    /** Terminarten, denen ohne diesen Eintrag etwas fehlte. */
    private static function noetig(array $r): void {
        foreach (Terminarten::liste(false) as $a) {
            $b = self::bedarf((string)$a['kennung']);
            if (in_array($r['id'], $b['dazu'], true) || $b['platz'] === $r['id'] || ($b['personen'] === [$r['id']] && !$b['platz'])) throw new \InvalidArgumentException($a['name'] . ' braucht ' . $r['name'] . '. Bitte zuerst dort ändern.');
        }
    }

    private static function vergeben(int $id): int { return Speicher::zahl("SELECT COUNT(DISTINCT t.id) FROM zellen z JOIN termine t ON t.id = z.termin WHERE z.ressource = ? AND t.ende > CAST(? AS INTEGER)", [$id, Zeit::jetzt()]); }

    /** Ein- oder ausschalten; vergebene Termine bleiben. @return int Zahl der kommenden Termine dort */
    public static function schalten(int $id, bool $an): int {
        return Speicher::schreiben(static function () use ($id, $an): int {
            $r = self::eine($id);
            if ($r['bereich']) throw new \InvalidArgumentException('Einen Arbeitsplatz wählen Sie an der Terminart aus oder ab.');
            if (!$an) self::noetig($r);
            Speicher::tun('UPDATE ressourcen SET aktiv = CAST(? AS INTEGER) WHERE id = ?', [(int)$an, $id]);
            return $an ? 0 : self::vergeben($id);
        });
    }

    public static function loeschen(int $id): void {
        Speicher::schreiben(static function () use ($id): void {
            $r = self::eine($id);
            if ($id === 1) throw new \InvalidArgumentException('Dieser Eintrag bleibt. Sie können ihn umbenennen.');
            self::noetig($r);
            if (Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE ressource = ?', [$id])) throw new \InvalidArgumentException('Dort gibt es noch Termine. Bitte nur ausschalten.');
            foreach (Speicher::zeilen('SELECT DISTINCT terminart FROM bedarf WHERE ressource = ?', [$id]) as $z) {
                Speicher::tun('DELETE FROM bedarf WHERE terminart = ? AND ressource = ?', [$z['terminart'], $id]);
                Zeitplaene::jePerson((string)$z['terminart'], Zeitplan::jePerson((string)$z['terminart']));
            }
            Speicher::tun('UPDATE zeitsperren SET weg = ? WHERE ressource = ? AND weg = 0', [Zeit::jetzt(), $id]);
            Speicher::tun('DELETE FROM ressourcen WHERE id = ?', [$id]);
        });
    }

    /** Fehlt die Wahl unter „Wer oder was gebraucht wird“ */
    public const OHNE_WAHL = 'Bitte mindestens eine Person oder einen Arbeitsplatz wählen.';

    /**
     * Wer oder was wird für eine Terminart gebraucht? $platz = Nummer ihres Arbeitsplatzes (arbeitsplatz()), 0 = keiner; damit geht es auch ohne Person. $eigene = jede Person hat eigene Zeiten (nur mit mehreren Personen).
     * Vergebene Termine bleiben. @param list<int> $personen @param list<int> $dazu
     */
    public static function bedarfSpeichern(\PraxisherzModul $k, string $art, array $personen, array $dazu, bool $eigene = false, int $platz = 0): void {
        Speicher::schreiben(static function () use ($art, $personen, $dazu, $eigene, $platz): void {
            if (!Terminarten::eine($art)) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
            $alle = array_map(static fn(array $r): string => $r['person'] ? 'person' : ($r['bereich'] ? 'platz' : 'dazu'), array_column(self::liste(true), null, 'id'));
            foreach ([[$personen, 'person'], [$dazu, 'dazu'], [$platz ? [$platz] : [], 'platz']] as [$ids, $soll]) foreach ($ids as $id) if (($alle[$id] ?? '') !== $soll) throw new \InvalidArgumentException('Diese Auswahl gibt es nicht mehr. Bitte die Seite neu laden.');
            if (!$personen && !$platz) throw new \InvalidArgumentException(self::OHNE_WAHL);
            $vorher = self::bedarf($art, true)['platz'];
            Speicher::tun('DELETE FROM bedarf WHERE terminart = ?', [$art]);
            foreach (array_unique($personen) as $id) Speicher::tun('INSERT INTO bedarf(terminart, gruppe, ressource) VALUES(?, 1, CAST(? AS INTEGER))', [$art, $id]);
            foreach ([...($platz ? [$platz] : []), ...array_values(array_unique($dazu))] as $i => $id) Speicher::tun('INSERT INTO bedarf(terminart, gruppe, ressource) VALUES(?, CAST(? AS INTEGER), CAST(? AS INTEGER))', [$art, $i + 2, $id]);
            Zeitplaene::jePerson($art, $eigene);
            if ($vorher !== $platz) self::umlegen($art);
        });
        Terminzeiten::schreiben($k);
    }

    /**
     * Der Arbeitsplatz einer Terminart hat gewechselt (in der Schreibsperre): Ihre kommenden Termine belegen ab jetzt Kästchen dort, sonst zählte der neue Arbeitsplatz sie nicht. Zeit, Stand und Nachrichten bleiben.
     * Der Reihe nach, wie sie vereinbart wurden; wer keinen Platz mehr findet, bleibt trotzdem, zählt weiter mit und steht unter „Termine klären“. Angebotene Zeiten holt der nächste Schritt zurück (OnlineAngebot::lage).
     */
    private static function umlegen(string $art): void {
        $a = (array)Terminarten::eine($art); $bedarf = Frei::bedarf($art);
        $termine = Speicher::zeilen("SELECT id, tag, beginn, ende, eingeschoben FROM termine WHERE terminart = ? AND stand NOT IN ('abgesagt', 'verlegt') AND ende > CAST(? AS INTEGER) ORDER BY vereinbart, id", [$art, Zeit::jetzt()]);
        $bei = [];
        foreach ($termine as $t) $bei[$t['id']] = self::jeTermin((string)$t['tag'])[(int)$t['id']]['id'] ?? 0;
        foreach ($termine as $t) Speicher::tun('DELETE FROM zellen WHERE termin = ?', [$t['id']]);
        $belegt = [];
        foreach ($termine as $t) {
            [$beginn, $ende, $tag] = [(int)$t['beginn'], (int)$t['ende'], (string)$t['tag']];
            $belegt[$tag] ??= Frei::belegt($tag);
            $gut = in_array($bei[$t['id']], array_column($bedarf[1] ?? [], 0), true) ? Frei::nur($bedarf, [$bei[$t['id']]]) : $bedarf;
            $wo = [];
            foreach ($gut as $g => $wahl) $wo[] = Frei::ressourcen([$g => $wahl], $belegt[$tag], $beginn, $ende, $a)[0] ?? [$wahl[0][0], (int)$t['eingeschoben'] ? 0 : self::ueberzaehlig($wahl[0][0], $belegt[$tag], Frei::kaestchen($beginn, $ende, $a))];
            foreach ($wo as [$r, $s]) foreach (Frei::kaestchen($beginn, $ende, $a) as [$z, $was]) {
                Speicher::tun('INSERT OR IGNORE INTO zellen(ressource, spur, zelle, art, termin) VALUES(?, ?, ?, ?, ?)', [$r, $s, $z, $was, $t['id']]);
                $belegt[$tag]["$r.$s.$z"] ??= $was;
            }
        }
        Speicher::setzen('online_sammel', '0');
    }

    /** Erste ganz freie Spur für einen Termin, für den es keinen Platz mehr gibt, auch über die Plätze hinaus: So zählt er mit und behält seinen Platz, wenn später einer dazukommt. */
    private static function ueberzaehlig(int $r, array $belegt, array $kaestchen): int {
        for ($s = 0; $s < self::SPUREN_MAX; $s++) if (!array_filter($kaestchen, static fn(array $x): bool => isset($belegt["$r.$s.$x[0]"]))) return $s;
        return 0;
    }
}
