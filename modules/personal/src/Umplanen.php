<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Dienste umlegen (Ziehen auf einen anderen Tag oder eine andere Person) und jede Änderung am Dienstplan genau zurücknehmen.
 * Regel für ein belegtes Feld: „tauschen“ – der gezogene Dienst und alle Dienste des Zielfelds wechseln die Plätze – oder „dazulegen“, wenn die Zeiten
 * sich nicht überschneiden und dort noch Platz ist (Dienst::MAX_JE_TAG). Geschlossene und vergangene Tage und ganztägige Abwesenheit sind gesperrt;
 * alles andere (Ruhezeit, Höchstarbeitszeit, Stunden laut Vertrag, halber Tag, offener Antrag) wird vorher als Warnung gezeigt.
 */
final class Umplanen {
    /** Rückgängig: so lange (Sekunden) und so viele Schritte. */
    public const FRIST = 1800;
    public const SCHRITTE = 12;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    // ---- Umlegen --------------------------------------------------------------------------------------------------------------------

    /** Warum an diesem Tag für diese Person nichts eingetragen werden kann; '' = es geht. $abw = genehmigte ganztägige Abwesenheit, wenn schon bekannt. */
    public static function sperre(array $m, string $tag): string {
        if ($tag < Zeiten::heute()) return 'Dieser Tag ist vorbei.';
        if (($zu = Dienst::geschlossen($tag)) !== '') return $zu === 'Praxis geschlossen' ? 'Die Praxis ist an diesem Tag geschlossen.' : 'Feiertag: ' . $zu . '.';
        if (($m['eintritt'] !== '' && $tag < $m['eintritt']) || ($m['austritt'] !== '' && $tag > $m['austritt'])) return $m['name'] . ' ist an diesem Tag nicht beschäftigt.';
        if (Dienst::abwesend((int)$m['id'], $tag)) return $m['name'] . ' ist an diesem Tag abwesend.';
        return '';
    }

    /** @param list<array> $liste Überschneiden sich zwei dieser Dienste? */
    private static function ueberschneidung(array $liste): bool {
        usort($liste, static fn($a, $b) => (int)$a['von'] <=> (int)$b['von']);
        foreach ($liste as $i => $d) if ($i > 0 && (int)$d['von'] < (int)$liste[$i - 1]['bis']) return true;
        return false;
    }

    /** Warnungen für beide Personen, wenn diese Dienste so umgehängt würden. @param array<int,array{mitarbeiter:int,datum:string}> $neu @return list<string> */
    private static function warnungen(array $neu, array $leute, string $montag): array {
        $out = [];
        $bel = Urlaub::belegung($montag, Zeiten::plus($montag, 6));
        $woche = Dienst::wochenDienste($montag);
        foreach ($leute as $m) {
            $id = (int)$m['id'];
            $vor = Dienst::stunden($m, $montag, $woche[$id] ?? [], $bel);
            $danach = [];
            foreach ($woche as $ma => $tage) foreach ($tage as $tag => $liste) foreach ($liste as $d) {
                $ziel = $neu[(int)$d['id']] ?? ['mitarbeiter' => $ma, 'datum' => $tag];
                if ($ziel['mitarbeiter'] === $id) $danach[$ziel['datum']][] = $d;
            }
            foreach (Dienst::neueHinweise($montag, $m, $neu) as $w) $out[] = $m['name'] . ': ' . ($w['tag'] !== '' ? Zeiten::wochentag($w['tag']) . ' ' : '') . $w['text'];
            $nach = Dienst::stunden($m, $montag, $danach, $bel);
            $ueber = $nach['plan'] + $nach['frei'] - $nach['soll'];
            if ($nach['soll'] > 0 && $nach['plan'] > $vor['plan'] && $ueber >= 30) $out[] = $m['name'] . ': ' . Zeiten::hm($nach['plan'] + $nach['frei']) . ' Std. in dieser Woche, laut Vertrag ' . Zeiten::hm($nach['soll']);
            foreach ($neu as $z) if ($z['mitarbeiter'] === $id && ($a = $bel[$id][$z['datum']] ?? null)) {
                $t = $a['status'] === 'beantragt' ? 'hat für ' . Zeiten::wochentag($z['datum']) . ' eine Abwesenheit beantragt' : ($a['halb'] !== '' ? 'ist ' . Zeiten::wochentag($z['datum']) . ' ' . ($a['halb'] === 'vm' ? 'vormittags' : 'nachmittags') . ' abwesend' : '');
                if ($t !== '') $out[] = $m['name'] . ' ' . $t;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Was geschähe, wenn dieser Dienst auf dieses Feld kommt? Wirft, wenn es gar nicht geht.
     * wege: '' (Feld frei), 'dazu', 'tauschen' → [neu => Dienst → Person und Tag, warn => Texte, nein => Grund, warum dieser Weg nicht geht]
     * @return array{dienst:array, von:array, an:array, tag:string, belegt:list<array>, wege:array<string,array{neu:array,warn:list<string>,nein:string}>}
     */
    public static function plan(int $dienst, int $ma, string $tag): array {
        $heute = Zeiten::heute();
        $d = Dienst::dienst($dienst);
        $von = $d ? Personal::mitarbeiter((int)$d['mitarbeiter'], $heute) : null;
        if (!$d || !$von) throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
        $an = Personal::mitarbeiter($ma, $heute);
        if (!$an || !$an['aktiv']) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        if (!preg_match('/^20\d\d-[01]\d-[0-3]\d$/D', $tag) || Zeiten::plus($tag, 0) !== $tag || Zeiten::montag($tag) !== Zeiten::montag((string)$d['datum'])) throw new InvalidArgumentException('Umlegen geht innerhalb einer Woche.');
        if ($d['datum'] < $heute) throw new InvalidArgumentException('Vergangene Dienste lassen sich nicht umlegen.');
        if ((int)$d['mitarbeiter'] === $ma && $d['datum'] === $tag) throw new InvalidArgumentException('Der Dienst steht schon dort.');
        if (($s = self::sperre($an, $tag)) !== '') throw new InvalidArgumentException($s);
        $montag = Zeiten::montag($tag);
        $leute = $von['id'] === $an['id'] ? [$an] : [$an, $von];
        $da = Dienst::amTag($ma, $tag);
        $hin = [$dienst => ['mitarbeiter' => $ma, 'datum' => $tag]];
        $e = ['dienst' => $d, 'von' => $von, 'an' => $an, 'tag' => $tag, 'belegt' => $da, 'wege' => []];
        if (!$da) {
            $e['wege'][''] = ['neu' => $hin, 'warn' => self::warnungen($hin, $leute, $montag), 'nein' => ''];
            return $e;
        }
        $nein = self::ueberschneidung([...$da, $d]) ? 'die Zeiten überschneiden sich' : (count($da) >= Dienst::MAX_JE_TAG ? 'höchstens ' . Dienst::MAX_JE_TAG . ' Dienste am Tag' : '');
        $e['wege']['dazu'] = ['neu' => $hin, 'warn' => $nein === '' ? self::warnungen($hin, $leute, $montag) : [], 'nein' => $nein];
        $tausch = $hin;
        foreach ($da as $x) $tausch[(int)$x['id']] = ['mitarbeiter' => (int)$von['id'], 'datum' => (string)$d['datum']];
        $rest = array_filter(Dienst::amTag((int)$von['id'], (string)$d['datum']), static fn($x) => (int)$x['id'] !== $dienst);
        $nein = self::sperre($von, (string)$d['datum']);
        if ($nein === '' && self::ueberschneidung([...$rest, ...$da])) $nein = $von['name'] . ' hat ' . Zeiten::wochentag((string)$d['datum']) . ' zu dieser Zeit noch einen Dienst';
        if ($nein === '' && count($rest) + count($da) > Dienst::MAX_JE_TAG) $nein = 'höchstens ' . Dienst::MAX_JE_TAG . ' Dienste am Tag';
        $e['wege']['tauschen'] = ['neu' => $tausch, 'warn' => $nein === '' ? self::warnungen($tausch, $leute, $montag) : [], 'nein' => $nein];
        return $e;
    }

    /** Kennung der gezeigten Warnungen: Nur wer genau diese gesehen hat, setzt sich darüber hinweg. */
    public static function marke(array $warn): string { return $warn ? substr(hash('sha256', implode("\n", $warn)), 0, 16) : ''; }

    /**
     * Umlegen. Gibt es etwas zu entscheiden (Feld belegt) oder zu warnen, geschieht nichts: Rückgabe null, die Seite zeigt dann plan().
     * @return array{plan:array, felder:list<array{0:int,1:string}>}|null
     */
    public static function bewegen(int $dienst, int $ma, string $tag, string $weg, string $gesehen): ?array {
        return Speicher::gesperrt(static fn(): ?array => self::umhaengen($dienst, $ma, $tag, $weg, $gesehen));
    }

    private static function umhaengen(int $dienst, int $ma, string $tag, string $weg, string $gesehen): ?array {
        $e = self::plan($dienst, $ma, $tag);
        $w = $e['wege'][$weg] ?? null;
        if (!$w || ($w['warn'] && !hash_equals(self::marke($w['warn']), $gesehen))) return null;
        if ($w['nein'] !== '') throw new InvalidArgumentException('Das geht nicht: ' . $w['nein'] . '.');
        $p = self::pdo();
        $um = $p->prepare('UPDATE dienste SET mitarbeiter = ?, datum = ?, schicht = ? WHERE id = ?');
        $aus = $p->prepare('UPDATE tausch SET status = \'zurueck\' WHERE dienst = ? AND status IN (\'offen\', \'angenommen\')');
        foreach ($w['neu'] as $id => $z) { $um->execute([$z['mitarbeiter'], $z['datum'], Dienst::schichtFuer((int)Dienst::dienst($id)['schicht'], $z['mitarbeiter']), $id]); $aus->execute([$id]); }
        Dienst::geaendert($ma, $tag);
        Dienst::geaendert((int)$e['von']['id'], (string)$e['dienst']['datum']);
        return ['plan' => $e, 'felder' => [[$ma, $tag], [(int)$e['von']['id'], (string)$e['dienst']['datum']]]];
    }

    // ---- Rückgängig -----------------------------------------------------------------------------------------------------------------

    /** Zustand einiger Felder (Person, Tag): Dienste mit allen Spalten, Tauschwünsche dazu, je Person und Woche Hinweis und Prüfwert aller Dienste. @param list<array{0:int,1:string}> $felder */
    private static function bild(array $felder): array {
        $b = ['dienste' => [], 'tausch' => [], 'neu' => [], 'woche' => []];
        $neu = self::pdo()->prepare('SELECT * FROM dienst_neu WHERE mitarbeiter = ? AND montag = ?');
        $tausch = self::pdo()->prepare('SELECT * FROM tausch WHERE dienst = ? ORDER BY id');
        foreach ($felder as [$ma, $tag]) {
            foreach (Dienst::amTag($ma, $tag) as $d) {
                $b['dienste'][(int)$d['id']] = $d;
                $tausch->execute([(int)$d['id']]);
                foreach ($tausch->fetchAll() as $t) $b['tausch'][(int)$t['id']] = $t;
            }
            $mo = Zeiten::montag($tag);
            $wo = $ma . '|' . $mo;
            if (array_key_exists($wo, $b['neu'])) continue;
            $neu->execute([$ma, $mo]);
            $b['neu'][$wo] = $neu->fetch() ?: null;
            $b['woche'][$wo] = hash('sha256', (string)json_encode(Dienst::wochenDienste($mo)[$ma] ?? []));
        }
        ksort($b['dienste']);
        return $b;
    }

    /** Tauschwünsche ohne „gesehen“: Ein angesehener Hinweis ist keine Änderung. */
    private static function ohneGesehen(array $tausch): array { return array_map(static fn($t) => array_diff_key($t, ['gesehen' => 1]), $tausch); }

    /** @return array<string,array> Kennung → gemerkter Schritt */
    private static function schritte(): array {
        $d = json_decode(Speicher::einstellung('dienst_rueck', '[]'), true);
        return is_array($d) ? array_filter($d, static fn($x) => is_array($x) && ($x['zeit'] ?? 0) > time() - self::FRIST) : [];
    }

    /**
     * Änderung ausführen und merken, wie die betroffenen Felder vorher aussahen – alles unter einer Schreibsperre: Eine zweite Anfrage zur selben Zeit
     * wartet und sieht dann den neuen Stand (die Prüfungen gehören deshalb in $f).
     * @param list<array{0:int,1:string}> $felder alle Felder, die $f ändern kann @param callable():string $f ändert und liefert den Text der Meldung ('' = nichts geschehen)
     * @return string Kennung für „Rückgängig“; '' = nichts geändert
     */
    public static function merken(array $felder, string $login, callable $f): string {
        return Speicher::gesperrt(static function () use ($felder, $login, $f): string {
            $vorher = self::bild($felder);
            $lassen = Luecken::gelassen();
            $text = $f();
            $nachher = self::bild($felder);
            // „So lassen“: nur die Lücken dieses Schritts merken, nicht die ganze Liste – andere Personen ändern sie auch
            $lassen = array_keys(array_diff_key(Luecken::gelassen(), $lassen));
            if ($text === '' || ($vorher == $nachher && !$lassen)) return '';
            $k = bin2hex(random_bytes(8));
            $alle = self::schritte() + [$k => ['zeit' => time(), 'login' => $login, 'text' => $text, 'felder' => $felder, 'vorher' => $vorher, 'nachher' => $nachher, 'gelassen' => $lassen]];
            Speicher::einstellen('dienst_rueck', (string)json_encode(array_slice($alle, -self::SCHRITTE, null, true), JSON_UNESCAPED_UNICODE));
            return $k;
        });
    }

    /** Akte gelöscht: Schritte mit Diensten dieser Person nicht länger aufheben. */
    public static function personVergessen(int $ma): void {
        $neu = array_filter(self::schritte(), static fn($x) => !in_array($ma, array_map('intval', array_column($x['felder'], 0)), true));
        Speicher::einstellen('dienst_rueck', (string)json_encode($neu, JSON_UNESCAPED_UNICODE));
    }

    /** Gemerkter Schritt dieser Person (für die Meldung mit „Rückgängig“). */
    public static function schritt(string $k, string $login): ?array {
        $s = self::schritte()[$k] ?? null;
        return $s && $s['login'] === $login ? $s : null;
    }

    private static function schreiben(string $tabelle, array $zeile): void {
        $sp = array_values(array_filter(array_keys($zeile), static fn($s) => preg_match('/^[a-z_]{1,30}$/D', (string)$s) === 1));
        self::pdo()->prepare('INSERT INTO ' . $tabelle . ' (' . implode(', ', $sp) . ') VALUES (' . implode(', ', array_fill(0, count($sp), '?')) . ')')->execute(array_map(static fn($s) => $zeile[$s], $sp));
    }

    /** Genau den Zustand vor diesem Schritt herstellen – nur, wenn an den Feldern seitdem niemand etwas geändert hat (auch kein Tauschangebot). */
    public static function zurueck(string $k, string $login): void {
        Speicher::gesperrt(static function () use ($k, $login): void {
            $s = self::schritt($k, $login);
            if (!$s) throw new InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
            $jetzt = self::bild($s['felder']);
            if ($jetzt['dienste'] != $s['nachher']['dienste'] || self::ohneGesehen($jetzt['tausch']) != self::ohneGesehen($s['nachher']['tausch'])) throw new InvalidArgumentException('Dort wurde inzwischen etwas anderes geändert. Rückgängig geht nicht mehr.');
            $heute = Zeiten::heute();
            foreach ($s['vorher']['dienste'] as $id => $d) {
                $da = $s['nachher']['dienste'][$id] ?? null;
                if ((!$da || $da['mitarbeiter'] !== $d['mitarbeiter'] || $da['datum'] !== $d['datum']) && (!Personal::mitarbeiter((int)$d['mitarbeiter'], $heute) || Dienst::abwesend((int)$d['mitarbeiter'], (string)$d['datum']))) throw new InvalidArgumentException('Die Person ist an diesem Tag inzwischen abwesend. Rückgängig geht nicht mehr.');
            }
            $p = self::pdo();
            foreach (array_keys($s['nachher']['dienste'] + $s['vorher']['dienste']) as $id) $p->prepare('DELETE FROM dienste WHERE id = ?')->execute([$id]);   // die Tauschwünsche gehen mit
            foreach ($s['vorher']['dienste'] as $d) self::schreiben('dienste', $d);
            foreach ($s['vorher']['tausch'] as $id => $t) self::schreiben('tausch', array_intersect_key($jetzt['tausch'][$id] ?? [], ['gesehen' => 1]) + $t);
            foreach ($s['vorher']['neu'] as $wo => $alt) {
                [$ma, $mo] = explode('|', (string)$wo);
                // Der Hinweis an die Person geht nur mit, wenn er von diesem Schritt stammt und in ihrer Woche seitdem sonst nichts anders ist …
                if ($alt === null && $s['nachher']['neu'][$wo] && $jetzt['neu'][$wo] == $s['nachher']['neu'][$wo] && $jetzt['woche'][$wo] === $s['nachher']['woche'][$wo]) {
                    $p->prepare('DELETE FROM dienst_neu WHERE mitarbeiter = ? AND montag = ?')->execute([$ma, $mo]);
                    continue;
                }
                // … sonst bleibt er stehen; hat sie den Plan schon angesehen, erfährt sie auch, dass es wieder anders ist.
                foreach ($s['felder'] as [$wen, $tag]) if ((int)$wen === (int)$ma && Zeiten::montag($tag) === $mo) Dienst::geaendert((int)$ma, $tag);
            }
            if ($s['gelassen'] ?? []) Luecken::nichtLassen($s['gelassen']);
            $alle = self::schritte();
            unset($alle[$k]);
            Speicher::einstellen('dienst_rueck', (string)json_encode($alle, JSON_UNESCAPED_UNICODE));
            Dienst::melden();
        });
    }
}
