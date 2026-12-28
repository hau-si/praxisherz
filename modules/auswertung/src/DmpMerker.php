<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was die Praxis je Patient zu den Behandlungsprogrammen auf Dauer festgelegt hat. Liegt verschlüsselt, ein Eintrag je Patient, in auswertung.db (Tabelle dmp_vermerk) und damit in der Datensicherung, anders als patient.db: Die ist nach 30 Tagen ohne Lieferung,
 * beim Wechsel des Rechners und nach dem Zurückspielen leer. Bewusst ohne Feld für einen Grund. Ein Eintrag ist weg, wenn der Patient vier Quartale lang nicht mehr im DMP war; „will kein DMP“ bleibt, bis er verstorben ist oder nicht mehr im Verzeichnis steht (pflege).
 *
 * zwei: Programme mit „jedes 2. Quartal“ | eins: Programme, die von Hand „jedes Quartal“ haben, obwohl in T2med jedes 2. steht (beides nur, solange T2med etwas anderes sagt, siehe wieT2med) | raus: „nicht mehr im Programm“, Programm → {q, wer, zeit} | nein: „will kein DMP“, Programm oder ALLE → {wer, zeit, wieder: Tag, ab dem man wieder fragt, '' = nie}
 * gefragt: Programm → {art: moechte | ueberlegt, wer, zeit, wieder} | blut: {q, wer, zeit} = keine Blutabnahme nötig, nur in diesem Quartal
 */
final class DmpMerker {
    private const SCHLUESSEL = 'dmp.schluessel';
    private const ZWECK = 'auswertung-dmp';
    /** So hieß der eine Eintrag für alle, siehe umziehen() */
    private const ALT = 'dmp.merk';
    private const ALT_VORHER = 'dmp.vorher';
    /** Was vor den letzten Klicks galt, für „Rückgängig“ (Tabelle dmp_vorher): so viele, so lange (Sekunden) */
    private const VORHER_MAX = 20;
    private const VORHER_ZEIT = 7200;
    /** „Will kein DMP“ für alle Programme */
    public const ALLE = '*';
    public const LEER = ['zwei' => [], 'eins' => [], 'raus' => [], 'nein' => [], 'gefragt' => [], 'blut' => []];

    public static function da(): bool { return Einst::lesen(self::ALT) !== null || Merken::je('dmpvermerkda', static fn(): bool => Speicher::zahl('SELECT EXISTS(SELECT 1 FROM dmp_vermerk)') === 1); }
    /** @return array<string, array{geb:string, zwei:list<string>, eins:list<string>, raus:array<string,array{q:string, wer:string, zeit:int}>, nein:array<string,array{wer:string, zeit:int, wieder:string}>, gefragt:array<string,array{art:string, wer:string, zeit:int, wieder:string}>, blut:array{q?:string, wer?:string, zeit?:int}, da:string}> Patientennummer → …; da = letztes Quartal im DMP. Steht hinter der Nummer jetzt jemand anderes (Geburtsdatum), fehlt er hier. */
    public static function alle(\PraxisherzModul $k): array { return self::gueltig(self::roh($k)); }
    private static function gueltig(array $l): array {
        $p = $l ? Personen::namen(array_map('strval', array_keys($l))) : [];
        return array_map(static fn(array $x): array => $x + self::LEER, array_filter($l, static fn(array $x, int|string $nr): bool => $x['geb'] === '' || ($p[$nr]['geburt'] ?? '') === '' || $p[$nr]['geburt'] === $x['geb'], ARRAY_FILTER_USE_BOTH));
    }

    // ---- Ablage: eine Zeile je Patient, damit ein Klick nur diese schreibt
    /** Schlüssel für die Kennungen, mit dem Schlüssel des Moduls eingepackt; '' = keiner da oder nicht zu lesen. $neu: dann einen anlegen; mit dem alten ist auch alles andere nicht mehr zu lesen */
    private static function schluessel(\PraxisherzModul $k, bool $neu = false): string {
        $w = Einst::lesen(self::SCHLUESSEL); if (is_string($w)) try { return $k->entschluesseln($w, self::ZWECK); } catch (\RuntimeException) { /* gehört zu einem anderen Schlüssel */ }
        if (!$neu) return '';
        // Verschlüsseln geht, aufschließen noch immer nicht: dann war es nicht nur ein kurzer Lesefehler
        $s = bin2hex(random_bytes(32)); $alt = $w; $w = $k->verschluesseln($s, self::ZWECK); if (is_string($alt)) try { return $k->entschluesseln($alt, self::ZWECK); } catch (\RuntimeException) { /* wirklich ein anderer */ }
        Speicher::tun('DELETE FROM dmp_vermerk'); Speicher::tun('DELETE FROM dmp_vorher'); Einst::setzen(self::SCHLUESSEL, $w); return $s;
    }
    /** Aus der Datenbank allein lässt sich nicht nachrechnen, zu welcher Patientennummer eine Zeile gehört */
    private static function kennung(string $nr, string $s): string { return substr(hash_hmac('sha256', 'dmp:' . $nr, $s), 0, 32); }
    private static function roh(\PraxisherzModul $k): array {
        $alt = []; try { self::umziehen($k); } catch (\PDOException) { $alt = self::alterEintrag($k, self::ALT) ?? []; }      // Schreiben geht gerade nicht (Platz, Sperre): Ansehen geht trotzdem
        return Merken::je('dmpvermerke', static function () use ($k): array {
            $aus = []; $z = Speicher::zeilen('SELECT kennung, inhalt FROM dmp_vermerk'); $s = $z ? self::schluessel($k) : '';
            if ($s !== '') foreach ($z as $x) if (($y = self::lesen($k, $x, $s)) !== null) $aus[$y[0]] = $y[1];
            return $aus;
        }) + $alt;
    }
    /** @return ?array{0:string, 1:array<string,mixed>} Nummer, Eintrag; null = Schlüssel passt nicht mehr oder gehört nicht in diese Zeile: wie nie gemerkt */
    private static function lesen(\PraxisherzModul $k, array $z, string $s): ?array {
        try { $x = (array)json_decode($k->entschluesseln($z['inhalt'], self::ZWECK), true); } catch (\RuntimeException) { return null; }
        $nr = (string)($x['nr'] ?? ''); unset($x['nr']); return hash_equals($z['kennung'], self::kennung($nr, $s)) ? [$nr, $x] : null;
    }
    private static function einer(\PraxisherzModul $k, string $nr, string $s): ?array { $n = self::kennung($nr, $s); $z = Speicher::zeile('SELECT kennung, inhalt FROM dmp_vermerk WHERE kennung = ?', [$n]); return $z === null ? null : self::lesen($k, $z, $s)[1] ?? null; }
    private static function ablegen(\PraxisherzModul $k, string $nr, ?array $x, string $s, bool $nurNeu = false): void {
        $n = self::kennung($nr, $s); if ($x === null) { Speicher::tun('DELETE FROM dmp_vermerk WHERE kennung = ?', [$n]); return; }
        Speicher::tun('INSERT INTO dmp_vermerk(kennung, inhalt) VALUES(?, ?) ON CONFLICT(kennung) DO ' . ($nurNeu ? 'NOTHING' : 'UPDATE SET inhalt = excluded.inhalt'), [$n, $k->verschluesseln((string)json_encode(['nr' => $nr] + $x, JSON_THROW_ON_ERROR), self::ZWECK)]);
    }
    /**
     * Bis 0.1.0-beta.11 lagen alle Vermerke in einem einzigen Eintrag. Der erste Zugriff verteilt sie, alles oder nichts: Bricht das ab, steht der alte Eintrag noch ganz da, und der nächste Zugriff macht es. Lässt er sich nicht lesen, bleibt er liegen.
     * Was schon in einer Zeile steht, ist neuer und gilt. „Rückgängig“ für die letzten Klicks zieht mit um.
     */
    private static function umziehen(\PraxisherzModul $k): void {
        if (Einst::lesen(self::ALT) === null && Einst::lesen(self::ALT_VORHER) === null) return;
        if (self::alterEintrag($k, self::ALT) === null) return;
        Speicher::schreiben(static function () use ($k): void {
            $l = self::alterEintrag($k, self::ALT); if ($l === null) return; $s = self::schluessel($k, true);      // jetzt, unter der Sperre: Ein anderer kann schneller gewesen sein
            foreach ($l as $nr => $x) if (is_array($x)) self::ablegen($k, (string)$nr, $x, $s, true);
            foreach (self::alterEintrag($k, self::ALT_VORHER) ?? [] as $id => $x) if (is_array($x)) self::vorherAblegen($k, (string)$id, $x);
            Einst::weg(self::ALT); Einst::weg(self::ALT_VORHER);
        });
    }
    /** @return ?array<array-key,mixed> [] = nicht (mehr) da, null = nicht zu lesen */
    private static function alterEintrag(\PraxisherzModul $k, string $name): ?array { $w = Einst::lesen($name); if (!is_string($w)) return []; try { return (array)json_decode($k->entschluesseln($w, self::ZWECK), true); } catch (\RuntimeException) { return null; } }
    private static function vorherAblegen(\PraxisherzModul $k, string $id, array $x): void {
        Speicher::tun('INSERT INTO dmp_vorher(id, zeit, inhalt) VALUES(?, ?, ?)', [$id, (int)($x['zeit'] ?? 0), $k->verschluesseln((string)json_encode($x, JSON_THROW_ON_ERROR), self::ZWECK)]);
        Speicher::tun('DELETE FROM dmp_vorher WHERE zeit <= ? OR folge NOT IN (SELECT folge FROM dmp_vorher ORDER BY folge DESC LIMIT ' . self::VORHER_MAX . ')', [Quartal::jetzt() - self::VORHER_ZEIT]);
    }
    private static function leer(array $x): bool { foreach (self::LEER as $n => $_) if (($x[$n] ?? []) !== []) return false; return true; }

    // ---- Ändern
    /** @param callable(array):array $neu bekommt den Eintrag und gibt ihn geändert zurück @return string Kennung für zurueck() */
    public static function aendern(\PraxisherzModul $k, string $nr, callable $neu): string {
        self::umziehen($k);
        $id = Speicher::schreiben(static function () use ($k, $nr, $neu): string {
            $s = self::schluessel($k, true); $alt = self::einer($k, $nr, $s); $x = array_filter(array_intersect_key($neu(($alt === null ? [] : self::gueltig([$nr => $alt]))[$nr] ?? self::LEER), self::LEER));
            $jetzt = self::leer($x) ? null : ['geb' => Personen::namen([$nr])[$nr]['geburt'] ?? '', 'da' => Quartal::laufend()] + $x + ['zwei' => [], 'raus' => []];
            if ($jetzt !== $alt) self::ablegen($k, $nr, $jetzt, $s);
            $id = bin2hex(random_bytes(8)); self::vorherAblegen($k, $id, ['nr' => $nr, 'alt' => $alt, 'neu' => $jetzt, 'zeit' => Quartal::jetzt()]); return $id;
        });
        Patienten::dmpGeaendert(); return $id;
    }
    /** @return ?array{nr:string, alt:?array, neu:?array, zeit:int} */
    private static function vorher(\PraxisherzModul $k, string $id): ?array {
        self::umziehen($k); $z = Speicher::zeile('SELECT inhalt FROM dmp_vorher WHERE id = ? AND zeit > ?', [$id, Quartal::jetzt() - self::VORHER_ZEIT]); if ($z === null) return null;
        try { return (array)json_decode($k->entschluesseln($z['inhalt'], self::ZWECK), true); } catch (\RuntimeException) { return null; }
    }
    /** „Rückgängig“: genau der Stand vor dem Klick. Hat inzwischen jemand etwas anderes vermerkt, bleibt das. */
    public static function zurueck(\PraxisherzModul $k, string $nr, string $id): void {
        $x = self::vorher($k, $id); if ($x === null || (string)$x['nr'] !== $nr) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen. Bitte den Vermerk selbst ändern.');
        Speicher::schreiben(static function () use ($k, $nr, $x): void {
            $s = self::schluessel($k, true); if (self::einer($k, $nr, $s) != $x['neu']) throw new \InvalidArgumentException('Inzwischen wurde hier etwas anderes vermerkt. Das bleibt.');
            self::ablegen($k, $nr, is_array($x['alt']) ? $x['alt'] : null, $s);
        });
        Patienten::dmpGeaendert();
    }

    /** Von Hand gewählter Abstand: 1 | 2 | 0 = keiner */
    public static function abstand(array $d, string $prog): int { return in_array($prog, $d['zwei'], true) ? 2 : (in_array($prog, $d['eins'], true) ? 1 : 0); }
    /** Gilt „will kein DMP“ für dieses Programm noch? Eine spätere Dokumentation oder der Tag zum erneuten Fragen beendet es. @param array<string,array{0:string, 1:string}> $dok self::dok() @return ?array{wer:string, zeit:int, wieder:string, fuer:string} */
    public static function nein(array $d, string $prog, array $dok, string $heute): ?array {
        foreach ([$prog, self::ALLE] as $n) if (($x = $d['nein'][$n] ?? null) !== null && ($x['wieder'] === '' || $heute < $x['wieder']) && !self::spaeter($x, $n === self::ALLE ? $dok : array_intersect_key($dok, [$prog => 1]))) return $x + ['fuer' => $n];
        return null;
    }
    /** Früher einmal abgelehnt, und jetzt ist die Zeit um: „Vor einem Jahr abgelehnt“ */
    public static function abgelehnt(array $d, string $prog, string $heute): bool { foreach ([$prog, self::ALLE] as $n) if (($w = $d['nein'][$n]['wieder'] ?? '') !== '' && $w <= $heute) return true; return false; }
    /** Letzte zählende Dokumentation je Programm. @param list<array<string,mixed>> $programme aus DmpStand::programm @return array<string,array{0:string, 1:string}> Programm → [Quartal, Tag oder ''] */
    public static function dok(array $programme): array { $aus = []; foreach ($programme as $p) $aus[$p['p']] = [$p['letzte'], $p['am'] ?? '']; return $aus; }
    /** Wurde nach dem Vermerk dokumentiert? Im selben Quartal entscheidet der Tag; ist er nicht bekannt, bleibt der Vermerk. @param array{zeit:int} $x @param array<string,array{0:string, 1:string}> $dok */
    public static function spaeter(array $x, array $dok): bool { $tag = Quartal::tagVon((int)$x['zeit']); $q = Quartal::vom($tag); foreach ($dok as [$w, $t]) if ($w > $q || ($w === $q && $t > $tag)) return true; return false; }
    /** Alle Nummern, bei denen für alle Programme „will kein DMP“ gilt. @return array<string,true> */
    public static function keine(\PraxisherzModul $k): array { $h = Quartal::heute(); $aus = []; if (self::da()) foreach (self::alle($k) as $nr => $d) if (self::nein($d, self::ALLE, [], $h) !== null) $aus[$nr] = true; return $aus; }

    /** Steht in T2med inzwischen dasselbe wie von Hand gewählt, fällt die Wahl weg: Ändert die Praxis es dort später wieder, gilt sonst unbemerkt die alte. */
    public static function wieT2med(\PraxisherzModul $k): void {
        if (!array_filter(self::da() ? self::alle($k) : [], static fn(array $d): bool => $d['zwei'] !== [] || $d['eins'] !== [])) return; $weg = [];
        foreach (DmpDaten::je($k) as $x) foreach ($x['programme'] as $p) if ($p['laut'] !== 0 && !$p['hand'] && self::abstand(self::alle($k)[$x['nr']] ?? self::LEER, $p['p']) === $p['laut']) $weg[$x['nr']][$p['laut']][] = $p['p'];
        foreach ($weg as $nr => $l) self::aendern($k, (string)$nr, static fn(array $d): array => ['zwei' => array_values(array_diff($d['zwei'], $l[2] ?? [])), 'eins' => array_values(array_diff($d['eins'], $l[1] ?? []))] + $d);
    }
    /** Einmal am Tag. @param list<string> $nummern wer laut letzter Lieferung im DMP ist */
    public static function pflege(\PraxisherzModul $k, array $nummern): void {
        Speicher::tun('DELETE FROM dmp_vorher WHERE zeit <= ?', [Quartal::jetzt() - self::VORHER_ZEIT]);
        if (!self::da()) return;
        $roh = self::roh($k); $da2 = Personen::vorhanden(array_map('strval', array_keys($roh)));      // null = das Verzeichnis ist gerade nicht da: dann nichts daraus schließen
        Speicher::schreiben(static function () use ($k, $nummern, $da2): void {
            self::umziehen($k);      // geht das nicht, geschieht hier nichts: sonst bliebe die Übernahme halb liegen
            $l = self::roh($k); if (!$l) return; $s = self::schluessel($k); $da = array_flip($nummern); $q = Quartal::laufend(); $tot = Personen::verstorben();
            foreach ($l as $nr => $alt) {
                $x = $alt; if (isset($da[$nr])) $x['da'] = $q;
                if (($x['blut']['q'] ?? $q) < $q) unset($x['blut']);
                if ($x['da'] < Quartal::minus($q, 4)) $x = ['zwei' => [], 'raus' => []] + array_diff_key($x, ['eins' => 1, 'gefragt' => 1, 'blut' => 1]);
                if (isset($tot[$nr]) || self::leer($x) || ($da2 !== null && !isset($da2[$nr]) && $x['da'] < Quartal::minus($q, 1))) $x = null;
                if ($x !== $alt) self::ablegen($k, (string)$nr, $x, $s);
            }
        });
    }
}
