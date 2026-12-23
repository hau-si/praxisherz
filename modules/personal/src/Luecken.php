<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Lücken im Dienstplan und Vorschläge, wer sie füllt (Wahl des Nutzers 21.12.2026: Zeile „Lücken“ zum Anklicken, Ausfall mit „bis wann“, Vorschläge mit kurzem Grund).
 *   ausfall   Dienst, der mit einer ganztägigen Abwesenheit weggefallen ist (gemerkt in Dienst::gemerkt()); offen, solange dort weniger Personen sind als vorher
 *   platz     Arbeitsplatz, der an einem geplanten Tag gar nicht besetzt ist
 *   mindest   Mindestbesetzung (Einstellungen → Dienstplan) an einem geplanten Tag unterschritten
 * An geschlossenen und vergangenen Tagen gibt es keine Lücken. Vorschläge schreiben nichts; fuellen() rechnet sie neu und nimmt nur, was dann noch passt.
 * Nie steht hier, warum jemand fehlt: Nur wer das Recht „urlaub“ hat, sieht die Art der Abwesenheit – auf den Seiten für Urlaub, nicht hier.
 */
final class Luecken {
    /** Kleinere Reste einer Lücke (Minuten) zählen nicht mehr als Lücke. */
    public const REST = 30;
    /** Verlängern oder Umsetzen lohnt erst ab so vielen Minuten. */
    public const MINDESTENS = 60;

    // ---- Kopfzahl an einem Arbeitsplatz -----------------------------------------------------------------------------------------

    /** @return list<array> alle Dienste eines Tages */
    private static function amDatum(string $tag): array {
        $st = Speicher::pdo()->prepare('SELECT * FROM dienste WHERE datum = ? ORDER BY von, id');
        $st->execute([$tag]);
        return $st->fetchAll();
    }

    /**
     * Wie viele Personen sind in dieser Zeit an diesem Arbeitsplatz (0 = alle zusammen, gleich wo)? Pausen zählen mit.
     * @return list<array{0:int,1:int,2:int}> [von, bis, Personen]
     */
    private static function kopfzahl(array $dienste, int $platz, int $von, int $bis): array {
        $da = [];
        $grenzen = [$von, $bis];
        foreach ($dienste as $d) foreach (Dienst::platzSpannen($d) as $s) {
            if (($platz > 0 && $s['platz'] !== $platz) || $s['von'] >= $bis || $s['bis'] <= $von) continue;
            $da[] = $s;
            $grenzen[] = max($von, $s['von']);
            $grenzen[] = min($bis, $s['bis']);
        }
        $grenzen = array_values(array_unique($grenzen));
        sort($grenzen);
        $out = [];
        for ($i = 0; $i < count($grenzen) - 1; $i++) {
            $n = count(array_filter($da, static fn($s) => $s['von'] <= $grenzen[$i] && $s['bis'] >= $grenzen[$i + 1]));
            if ($out && end($out)[2] === $n) $out[count($out) - 1][1] = $grenzen[$i + 1];
            else $out[] = [$grenzen[$i], $grenzen[$i + 1], $n];
        }
        return $out;
    }

    /** Beim Wegfallen eines Dienstes (vor dem Löschen aufrufen): je Zeitstück und Arbeitsplatz die Zahl der Personen mit ihm. @return list<array{0:int,1:int,2:int,3:int}> */
    public static function sollMerken(array $d): array {
        $alle = self::amDatum((string)$d['datum']);
        $out = [];
        foreach (Dienst::platzSpannen($d) as $s) foreach (self::kopfzahl($alle, $s['platz'], $s['von'], $s['bis']) as [$a, $b, $n]) $out[] = [$a, $b, $s['platz'], $n];
        return $out;
    }

    /** Welche Zeit ist nach dem Wegfallen noch unbesetzt? null = keine mehr. @return array{0:int,1:int,2:int}|null von, bis, fehlende Personen */
    private static function offen(array $d, array $alle): ?array {
        $von = 1441; $bis = -1; $summe = 0; $fehlt = 0;
        $soll = is_array($d['soll'] ?? null) ? $d['soll'] : array_map(static fn($s) => [$s['von'], $s['bis'], $s['platz'], 1], Dienst::platzSpannen($d));
        foreach ($soll as $z) {
            if (!is_array($z) || count($z) !== 4) continue;
            foreach (self::kopfzahl($alle, (int)$z[2], (int)$z[0], (int)$z[1]) as [$a, $b, $n]) {
                if ($n >= (int)$z[3]) continue;
                $von = min($von, $a); $bis = max($bis, $b); $summe += $b - $a; $fehlt = max($fehlt, (int)$z[3] - $n);
            }
        }
        return $summe > self::REST ? [$von, $bis, $fehlt] : null;
    }

    // ---- Ausgeblendete Lücken und Bereiche ----------------------------------------------------------------------------------------

    /** @return array<string,string> Schlüssel → Tag („So lassen“) */
    public static function gelassen(): array {
        $d = json_decode(Speicher::einstellung('luecken_gelassen', '[]'), true);
        return is_array($d) ? array_filter($d, 'is_string') : [];
    }

    /** „So lassen“: die Lücke nicht mehr melden (nur diese, nur für diesen Tag). */
    public static function lassen(string $schluessel): array {
        return Speicher::gesperrt(static function () use ($schluessel): array {
            $l = self::eine($schluessel);
            if (!$l) throw new InvalidArgumentException('Diese Lücke gibt es nicht mehr.');
            // Fiel auch die Vertretung aus, stehen mehrere Ausfälle hinter derselben Lücke: alle zusammen lassen, sonst stünde sie gleich wieder da
            $alle = [$schluessel];
            foreach (self::ausfaelle() as $x) if (in_array($schluessel, [$x['key'], ...$x['mit']], true)) $alle = [$x['key'], ...$x['mit']];
            $heute = Zeiten::heute();
            $m = array_filter(self::gelassen(), static fn(string $tag) => $tag >= $heute) + array_fill_keys($alle, $l['tag']);
            Speicher::einstellen('luecken_gelassen', (string)json_encode(array_slice($m, -500, null, true)));
            return $l;
        });
    }

    /** „So lassen“ zurücknehmen: nur diese Lücken wieder melden. @param list<string> $schluessel */
    public static function nichtLassen(array $schluessel): void { Speicher::einstellen('luecken_gelassen', (string)json_encode(array_diff_key(self::gelassen(), array_flip($schluessel)))); }

    /** @return list<int> Arbeitsplätze, die nie als Lücke gemeldet werden */
    public static function ohneMeldung(): array { return array_values(array_filter(array_map('intval', explode(',', Speicher::einstellung('luecken_ohne', ''))))); }

    /** @param mixed $an Kennungen der Arbeitsplätze, die gemeldet werden sollen */
    public static function meldungSpeichern(mixed $an): void {
        $an = is_array($an) ? array_map('intval', array_filter($an, 'is_string')) : [];
        Speicher::einstellen('luecken_ohne', implode(',', array_diff(array_keys(Dienst::plaetze()), $an)));
    }

    // ---- Lücken finden --------------------------------------------------------------------------------------------------------------

    private static function name(int $platz): string { return Dienst::plaetze()[$platz] ?? ''; }

    /** Lücken einer Abwesenheit: alle weggefallenen Dienste ab heute, auch die schon wieder besetzten (offen = false). @return list<array> */
    public static function ausfall(int $eintrag, ?array $g = null): array {
        $g ??= Dienst::weggefallen($eintrag);
        if (!$g) return [];
        $heute = Zeiten::heute();
        $weg = self::gelassen();
        $out = [];
        foreach ($g['dienste'] as $d) {
            $tag = (string)$d['datum'];
            if ($tag < $heute || Dienst::geschlossen($tag) !== '') continue;
            $m = Personal::mitarbeiter((int)$d['mitarbeiter'], $heute);
            if (!$m) continue;
            $key = 'a' . $eintrag . '-' . (int)$d['id'];
            $rest = isset($weg[$key]) ? null : self::offen($d, self::amDatum($tag));
            $muster = Dienst::platzUebernahme($d) + $d;
            unset($muster['soll'], $muster['tausch']);
            $ganz = $rest === null || ($rest[0] <= (int)$d['von'] + self::REST && $rest[1] >= (int)$d['bis'] - self::REST);
            if (!$ganz) $muster = self::ausschnitt($muster, $rest[0], $rest[1]);
            $plaetze = array_values(array_unique(array_filter(array_map(self::name(...), Dienst::platzFolge($muster)))));
            $out[] = ['key' => $key, 'art' => 'ausfall', 'tag' => $tag, 'platz' => (int)$muster['platz'], 'name' => $plaetze ? implode(' → ', $plaetze) : 'Dienst', 'muster' => $muster,
                'berufe' => [(string)$m['art']], 'eintrag' => $eintrag, 'person' => (string)$m['name'], 'fehlt' => $rest[2] ?? 0, 'offen' => $rest !== null, 'gelassen' => isset($weg[$key])];
        }
        return $out;
    }

    /**
     * Alle offenen Ausfälle ab heute. Fällt auch die Vertretung aus, sind zwei Dienste desselben Platzes zur selben Zeit weg, es fehlt dort aber nur eine Person:
     * dann nur so viele Zeilen, wie wirklich Personen fehlen (die neuesten); „mit“ nennt die Schlüssel der weggelassenen. @return list<array>
     */
    private static function ausfaelle(): array {
        $je = [];
        foreach (array_reverse(Dienst::gemerkt(), true) as $eintrag => $g) foreach (self::ausfall((int)$eintrag, $g) as $l) if ($l['offen']) $je[$l['tag'] . '|' . $l['platz']][] = $l;
        $out = [];
        foreach ($je as $liste) {
            $da = [];
            foreach ($liste as $l) {
                $gleich = array_filter($da, static fn($x) => (int)$x['muster']['von'] < (int)$l['muster']['bis'] && (int)$x['muster']['bis'] > (int)$l['muster']['von']);
                if (count($gleich) < max(1, $l['fehlt'])) $da[] = $l + ['mit' => []];
                else $da[array_key_last($gleich)]['mit'][] = $l['key'];
            }
            $out = array_merge($out, $da);
        }
        usort($out, static fn($a, $b) => [$a['tag'], (int)$a['muster']['von'], $a['key']] <=> [$b['tag'], (int)$b['muster']['von'], $b['key']]);
        return $out;
    }

    /** Teil eines Dienstes: Zeiten eingrenzen, Pausen und Wechsel dazu passend. */
    private static function ausschnitt(array $d, int $von, int $bis): array {
        $pausen = array_values(array_filter(Dienst::pausen($d), static fn($p) => $p[0] > $von && $p[1] < $bis));
        $platz = 0;
        foreach (Dienst::platzSpannen($d) as $s) if ($s['von'] <= $von) $platz = $s['platz'];
        $we = array_filter(Dienst::wechsel($d), static fn($w) => $w[0] > $von && $w[0] < $bis);
        return ['von' => $von, 'bis' => $bis, 'platz' => $platz, 'plaetze' => implode(',', array_map(static fn($w) => $w[0] . ':' . $w[1], $we)), 'pausen' => implode(',', array_map(static fn($p) => $p[0] . '-' . $p[1], $pausen)),
            'pause' => array_sum(array_map(static fn($p) => $p[1] - $p[0], $pausen)), 'schicht' => 0] + $d;
    }

    /**
     * Offene Lücken einer Woche ab heute, nach Tag geordnet. Je Tag nur, was wirklich hilft: Ein weggefallener Dienst geht vor; der unbesetzte
     * Arbeitsplatz und die Mindestbesetzung desselben Tages erscheinen erst danach (sonst stünde dieselbe Lücke mehrfach da).
     * @return list<array>
     */
    public static function woche(string $montag): array {
        $heute = Zeiten::heute();
        $sonntag = Zeiten::plus($montag, 6);
        if ($sonntag < $heute) return [];
        $je = [];
        foreach (self::ausfaelle() as $l) if ($l['tag'] >= $montag && $l['tag'] <= $sonntag) $je[$l['tag']][] = $l;
        $weg = self::gelassen();
        $ohne = self::ohneMeldung();
        $mind = Urlaub::mindest();
        $team = null;
        // Tage, an denen Dienste durch eine Abwesenheit weggefallen sind, waren geplant – auch wenn dort jetzt niemand mehr steht
        $geplant = $so = [];
        foreach (Dienst::gemerkt() as $nr => $g) foreach ($g['dienste'] as $d) {
            $tag = (string)$d['datum'];
            $folge = array_filter(Dienst::platzFolge($d));
            $geplant[$tag] = ($geplant[$tag] ?? false) || $folge;
            // „So lassen“ am Ausfall heißt auch: Der Platz darf an dem Tag leer bleiben
            if (isset($weg['a' . $nr . '-' . (int)$d['id']])) $so[$tag] = array_merge($so[$tag] ?? [], $folge);
        }
        for ($i = 0; $i < 7; $i++) {
            $tag = Zeiten::plus($montag, $i);
            if ($tag < $heute || Dienst::geschlossen($tag) !== '') continue;
            $alle = self::amDatum($tag);
            if (!$alle && !isset($geplant[$tag])) continue;   // noch gar nicht geplant: keine Lücke, sondern ein leerer Tag
            $da = [];
            foreach ($alle as $d) foreach (Dienst::platzFolge($d) as $p) $da[$p] = true;
            $ausfall = $je[$tag] ?? [];
            if (array_filter(array_keys($da)) || ($geplant[$tag] ?? false)) foreach (Dienst::plaetze() as $pid => $name) {
                $key = 'p' . $pid . '-' . $tag;
                if (isset($da[$pid]) || isset($weg[$key]) || in_array($pid, $ohne, true) || in_array($pid, $so[$tag] ?? [], true)) continue;
                if (array_filter($ausfall, static fn($l) => in_array($pid, Dienst::platzFolge($l['muster']), true))) continue;
                $je[$tag][] = ['key' => $key, 'art' => 'platz', 'tag' => $tag, 'platz' => $pid, 'name' => $name, 'muster' => null, 'berufe' => [], 'eintrag' => 0, 'person' => '', 'offen' => true, 'gelassen' => false];
            }
            if ($mind && !isset($je[$tag])) {
                $team ??= array_column(Personal::liste(true, $heute), null, 'id');
                $leute = array_unique(array_map(static fn($d) => (int)$d['mitarbeiter'], $alle));
                foreach ($mind as $art => $n) {
                    $art = (string)$art;
                    $ist = count(array_filter($leute, static fn($id) => $art === '' || ($team[$id]['art'] ?? '') === $art));
                    $key = 'm' . $art . '-' . $tag;
                    if ($ist >= $n || isset($weg[$key])) continue;
                    $je[$tag][] = ['key' => $key, 'art' => 'mindest', 'tag' => $tag, 'platz' => 0, 'name' => ($art === '' ? 'Personen' : Personal::ARTEN[$art]) . ' ' . $ist . ' von ' . $n, 'muster' => null,
                        'berufe' => $art === '' ? [] : [$art], 'eintrag' => 0, 'person' => '', 'offen' => true, 'gelassen' => false];
                    break;   // eine Zeile je Tag genügt: die nächste Grenze erscheint, sobald diese erfüllt ist
                }
            }
        }
        ksort($je);
        return array_merge(...array_values($je));
    }

    /** Offene Lücken nach einem Ausfall in anderen Wochen ab heute. @return array<string,int> Montag → Zahl */
    public static function andereWochen(string $montag = ''): array {
        $out = [];
        foreach (self::ausfaelle() as $l) {
            $mo = Zeiten::montag($l['tag']);
            if ($mo !== $montag) $out[$mo] = ($out[$mo] ?? 0) + 1;
        }
        ksort($out);
        return $out;
    }

    /** Eine Lücke zu ihrem Schlüssel aus der Adresse; null = gibt es nicht (mehr). */
    public static function eine(string $key): ?array {
        if (preg_match('/^a(\d{1,9})-\d{1,9}$/D', $key, $m)) $liste = self::ausfall((int)$m[1]);
        elseif (preg_match('/^(?:p\d{1,9}|m[a-z]{0,10})-(20\d\d-[01]\d-[0-3]\d)$/D', $key, $m)) $liste = self::woche(Zeiten::montag($m[1]));
        else return null;
        foreach ($liste as $l) if ($l['key'] === $key && $l['offen']) return $l;
        return null;
    }

    /**
     * Zeit, für die jemand gesucht wird. Beim Ausfall steht sie fest; sonst gewählte Schicht > derselbe Platz eine Woche vorher > Schicht mit diesem Platz >
     * erste Schicht für alle > die Zeit, in der an dem Tag gearbeitet wird.
     */
    public static function mitZeit(array $l, int $schicht = 0): array {
        if ($l['muster'] !== null) return $l;
        $s = $schicht > 0 ? Dienst::schicht($schicht) : null;
        $q = $s && (int)$s['mitarbeiter'] === 0 ? $s : null;
        $sid = $q ? (int)$q['id'] : 0;
        if (!$q && $l['platz'] > 0) foreach (self::amDatum(Zeiten::plus($l['tag'], -7)) as $d) if (Dienst::platzFolge($d) === [$l['platz']]) { $q = $d; $sid = (int)$d['schicht']; break; }
        if (!$q) {
            $alle = Dienst::schichten(0);
            $q = array_values(array_filter($alle, static fn($x) => $l['platz'] > 0 && Dienst::platzFolge($x) === [$l['platz']]))[0] ?? $alle[0] ?? null;
            $sid = $q ? (int)$q['id'] : 0;
        }
        if (!$q) {
            $da = self::amDatum($l['tag']);
            $q = ['von' => $da ? min(array_column($da, 'von')) : 480, 'bis' => $da ? max(array_column($da, 'bis')) : 720, 'pause' => 0, 'pausen' => ''];
        }
        $l['muster'] = ['mitarbeiter' => 0, 'datum' => $l['tag'], 'von' => (int)$q['von'], 'bis' => (int)$q['bis'], 'pause' => (int)$q['pause'], 'pausen' => (string)$q['pausen'],
            'platz' => $l['platz'], 'plaetze' => $l['platz'] > 0 ? '' : (string)($q['plaetze'] ?? ''), 'schicht' => $sid, 'notiz' => ''];
        if ($l['platz'] === 0) $l['muster'] = Dienst::platzUebernahme($q) + $l['muster'];
        // Berufsgruppe: wer diesen Platz in den letzten vier Wochen hatte; ohne Vorbild alle außer Ärztinnen, Ärzten und Sonstigen
        if (!$l['berufe']) {
            $st = Speicher::pdo()->prepare('SELECT DISTINCT m.art FROM dienste d JOIN mitarbeiter m ON m.id = d.mitarbeiter WHERE d.datum >= ? AND d.datum <= ? AND (d.platz = ? OR instr(\',\' || d.plaetze || \',\', ?) > 0)');
            $st->execute([Zeiten::plus($l['tag'], -28), $l['tag'], $l['platz'], ':' . $l['platz'] . ',']);
            $l['berufe'] = $l['platz'] > 0 ? array_column($st->fetchAll(), 'art') : [];
            if (!$l['berufe']) $l['berufe'] = ['mfa', 'azubi'];
        }
        return $l;
    }

    // ---- Vorschläge -----------------------------------------------------------------------------------------------------------------

    private static function std(int $min): string { return $min % 60 === 0 ? (string)intdiv($min, 60) : Zeiten::hm($min); }

    /** Halber Tag Urlaub oder Ausgleich: liegt er in dieser Zeit? (vormittags bis 13 Uhr, nachmittags ab 12 Uhr) */
    private static function halbWeg(array $a, int $von, int $bis): bool { return ($a['halb'] === 'vm' && $von < 720) || ($a['halb'] === 'nm' && $bis > 780); }

    /**
     * Wer kann einspringen? Geprüft: Beschäftigung, Abwesenheit, schon eingeteilt, Berufsgruppe, Ruhezeit, Höchstarbeitszeit, Pausen, Jugendschutz; geordnet nach
     * Arbeitstag und freien Stunden laut Vertrag. „andere“: Dienst verlängern oder von einem Platz holen, an dem noch jemand bleibt.
     * @return array{frei:list<array>, andere:list<array>, nicht:list<array{name:string,grund:string}>} Vorschlag: weg (neu|laenger|platz), ma, dienst, name, grund, werte (Spalten)
     */
    public static function vorschlaege(array $l, ?array $team = null): array {
        $l = self::mitZeit($l);
        $d = $l['muster'];
        $tag = $l['tag'];
        $montag = Zeiten::montag($tag);
        $team ??= Personal::liste(true, Zeiten::heute());
        $bel = Urlaub::belegung($montag, Zeiten::plus($montag, 6));
        $woche = Dienst::wochenDienste($montag);
        $von = (int)$d['von']; $bis = (int)$d['bis'];
        $out = ['frei' => [], 'andere' => [], 'nicht' => []];
        $alle = self::amDatum($tag);
        foreach ($team as $m) {
            $id = (int)$m['id'];
            $passt = in_array((string)$m['art'], $l['berufe'], true);
            if ($id === (int)$d['mitarbeiter'] || (!$passt && !in_array((string)$m['art'], ['mfa', 'azubi'], true))) continue;
            if (($m['eintritt'] !== '' && $tag < $m['eintritt']) || ($m['austritt'] !== '' && $tag > $m['austritt'])) continue;
            $nein = static function (string $grund) use (&$out, $m): void { $out['nicht'][] = ['name' => (string)$m['name'], 'grund' => $grund]; };
            $a = $bel[$id][$tag] ?? null;
            if (Dienst::abwesend($id, $tag) || ($a && $a['status'] === 'genehmigt' && $a['halb'] !== '' && self::halbWeg($a, $von, $bis))) { $nein('abwesend'); continue; }
            if (!$passt) { $nein('andere Berufsgruppe: ' . Personal::ARTEN[(string)$m['art']]); continue; }
            $eigene = $woche[$id][$tag] ?? [];
            $std = Dienst::stunden($m, $montag, $woche[$id] ?? [], $bel);
            $rest = $std['soll'] - $std['plan'] - $std['frei'];
            if (Dienst::belegt($id, $tag, $von, $bis)) {
                $weg = self::andereWege($l, $m, $eigene, $alle, $montag);
                if ($weg) $out['andere'] = array_merge($out['andere'], $weg);
                else $nein('hat schon ' . implode(' und ', array_map(static fn($x) => Dienst::spanne($x) . (self::name((int)$x['platz']) !== '' ? ' ' . self::name((int)$x['platz']) : ''), $eigene)));
                continue;
            }
            if (count($eigene) >= Dienst::MAX_JE_TAG) { $nein('hat schon ' . count($eigene) . ' Dienste'); continue; }
            // Reicht die Pause für die Arbeit des ganzen Tages nicht, gehört die fehlende gleich zum Vorschlag
            $meins = Dienst::mitPause($m, $tag, ['mitarbeiter' => $id, 'datum' => $tag, 'schicht' => Dienst::schichtFuer((int)$d['schicht'], $id)] + $d, $eigene);
            if (!$meins) { $nein('die nötige Pause passt nicht hinein'); continue; }
            $dauer = Dienst::dauer($meins);
            $w = Dienst::neueHinweise($montag, $m, [-1 => $meins]);
            if ($w) { $nein($w[0]['kurz']); continue; }
            $arbeitstag = Urlaub::arbeitstag($m, $tag);
            $grund = $eigene ? 'schon ' . implode(' und ', array_map(Dienst::spanne(...), $eigene)) . ' im Dienst' : ($arbeitstag ? 'frei' : 'arbeitet ' . Zeiten::wochentag($tag) . ' sonst nicht');
            if ($std['soll'] > 0) $grund .= $rest >= $dauer ? ', noch ' . self::std($rest) . ' Std.' : ', dann ' . self::std($dauer - $rest) . ' Std. über Vertrag';
            if ((int)$meins['pause'] !== (int)$d['pause']) $grund .= ', mit ' . (int)$meins['pause'] . ' Min. Pause';
            if ($a && $a['status'] === 'beantragt') $grund .= ', Antrag auf Abwesenheit offen';
            $out['frei'][] = ['weg' => 'neu', 'ma' => $id, 'dienst' => 0, 'name' => (string)$m['name'], 'grund' => $grund, 'gut' => $rest >= $dauer && $arbeitstag, 'rang' => ($a ? 4 : 0) + ($arbeitstag ? 0 : 2) + ($rest >= $dauer || $std['soll'] === 0 ? 0 : 1), 'rest' => $rest,
                'werte' => array_intersect_key($meins, array_flip(['von', 'bis', 'pause', 'pausen', 'platz', 'plaetze', 'schicht']))];
        }
        usort($out['frei'], static fn($x, $y) => [$x['rang'], -$x['rest'], $x['name']] <=> [$y['rang'], -$y['rest'], $y['name']]);
        usort($out['andere'], static fn($x, $y) => [$x['rang'], -$x['deckt'], $x['name']] <=> [$y['rang'], -$y['deckt'], $y['name']]);
        return $out;
    }

    /**
     * Niemand frei: einen Dienst an diesem Tag verlängern oder die Person an den Platz der Lücke holen, wenn an ihrem Platz mindestens eine weitere bleibt.
     * @return list<array> höchstens zwei Vorschläge je Person
     */
    private static function andereWege(array $l, array $m, array $eigene, array $alle, string $montag): array {
        if ($l['art'] === 'mindest') return [];   // die Person zählt an diesem Tag schon mit
        $id = (int)$m['id'];
        $von = (int)$l['muster']['von']; $bis = (int)$l['muster']['bis'];
        $zielPlatz = static function (int $um) use ($l): int { $p = 0; foreach (Dienst::platzSpannen($l['muster']) as $s) if ($s['von'] <= $um) $p = $s['platz']; return $p; };
        $out = [];
        foreach ($eigene as $d) {
            $dv = (int)$d['von']; $db = (int)$d['bis'];
            $basis = ['ma' => $id, 'dienst' => (int)$d['id'], 'name' => (string)$m['name']];
            // Umsetzen: nur in der gemeinsamen Zeit, nur von einem Platz, an dem jemand bleibt (oder wenn die Person noch keinen Platz hat)
            $a = max($von, $dv); $b = min($bis, $db);
            $neu = $zielPlatz($a);
            if ($neu > 0 && $b - $a >= self::MINDESTENS) {
                $jetzt = array_values(array_filter(Dienst::platzSpannen($d), static fn($s) => $s['von'] <= $a && $s['bis'] >= $b))[0]['platz'] ?? -1;
                $bleibt = $jetzt > 0 ? min(array_column(self::kopfzahl($alle, $jetzt, $a, $b), 2)) - 1 : 0;
                if ($jetzt >= 0 && $jetzt !== $neu && ($jetzt === 0 || $bleibt >= 1)) {
                    try {
                        $werte = Dienst::platzErsetzen($d, $a, $b, $neu);
                        $out[] = $basis + ['weg' => 'platz', 'deckt' => $b - $a, 'rang' => $jetzt === 0 ? 0 : 1, 'werte' => $werte, 'grund' => ($jetzt === 0 ? 'da, noch ohne Arbeitsplatz' : 'von ' . self::name($jetzt) . ' holen, dort ' . ($bleibt === 1 ? 'bleibt 1 Person' : 'bleiben ' . $bleibt))
                            . ($a > $von || $b < $bis ? ' (' . Dienst::uhrText($a) . '–' . Dienst::uhrText($b) . ')' : '')];
                    } catch (InvalidArgumentException) { /* zu viele Wechsel */ }
                }
            }
            // Verlängern: nach hinten oder nach vorn, je nachdem, was mehr abdeckt
            $hinten = $db < $bis && $db >= $von - 60 ? $bis - max($von, $db) : 0;
            $vorn = $dv > $von && $dv <= $bis + 60 ? min($bis, $dv) - $von : 0;
            if (max($hinten, $vorn) < self::MINDESTENS) continue;
            $nv = $hinten >= $vorn ? $dv : $von; $nb = $hinten >= $vorn ? $bis : $db;
            if (array_filter($eigene, static fn($x) => (int)$x['id'] !== (int)$d['id'] && $nv < (int)$x['bis'] && $nb > (int)$x['von'])) continue;
            $lang = ['von' => $nv, 'bis' => $nb] + $d;
            $ab = $hinten >= $vorn ? $db : $von; $ende = $hinten >= $vorn ? $bis : $dv;
            try { $lang = Dienst::platzErsetzen($lang, $ab, $ende, $zielPlatz(max($von, $ab))) + $lang; } catch (InvalidArgumentException) { continue; }
            // Die Pause, die der längere Tag verlangt, gleich mit eintragen
            $lang = Dienst::mitPause($m, $l['tag'], $lang, array_values(array_filter($eigene, static fn($x) => (int)$x['id'] !== (int)$d['id'])));
            if (!$lang) continue;
            if (Dienst::neueHinweise($montag, $m, [(int)$d['id'] => $lang])) continue;
            $out[] = $basis + ['weg' => 'laenger', 'deckt' => max($hinten, $vorn), 'rang' => 2, 'werte' => array_intersect_key($lang, array_flip(['von', 'bis', 'pause', 'pausen', 'platz', 'plaetze'])) + ['schicht' => 0],
                'grund' => ($hinten >= $vorn ? 'bis ' . Dienst::uhrText($nb) . ' statt ' . Dienst::uhrText($db) : 'ab ' . Dienst::uhrText($nv) . ' statt ' . Dienst::uhrText($dv)) . ' verlängern' . ((int)$lang['pause'] !== (int)$d['pause'] ? ', mit ' . (int)$lang['pause'] . ' Min. Pause' : '')];
        }
        return array_slice($out, 0, 2);
    }

    /**
     * Vorschlag übernehmen: wird neu gerechnet und muss dann noch gelten. @return array{0:array,1:array} Lücke, Vorschlag
     */
    public static function fuellen(string $key, int $schicht, string $weg, int $ma, int $dienst): array {
        return Speicher::gesperrt(static fn(): array => self::einteilen($key, $schicht, $weg, $ma, $dienst));
    }

    private static function einteilen(string $key, int $schicht, string $weg, int $ma, int $dienst): array {
        $l = self::eine($key);
        if (!$l) throw new InvalidArgumentException('Diese Lücke ist schon besetzt oder gibt es nicht mehr.');
        $l = self::mitZeit($l, $schicht);
        $v = self::vorschlaege($l);
        foreach (array_merge($v['frei'], $v['andere']) as $x) {
            if ($x['weg'] !== $weg || $x['ma'] !== $ma || $x['dienst'] !== $dienst) continue;
            $p = Speicher::pdo();
            $w = $x['werte'];
            if ($weg === 'neu') {
                $p->prepare('INSERT INTO dienste (mitarbeiter, datum, von, bis, pause, pausen, platz, plaetze, schicht, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'\')')
                    ->execute([$ma, $l['tag'], (int)$w['von'], (int)$w['bis'], (int)$w['pause'], (string)$w['pausen'], (int)$w['platz'], (string)$w['plaetze'], (int)$w['schicht']]);
            } else {
                $p->prepare('UPDATE dienste SET ' . implode(', ', array_map(static fn($f) => $f . ' = ?', array_keys($w))) . ' WHERE id = ?')->execute([...array_values($w), $dienst]);
                $p->prepare('UPDATE tausch SET status = \'zurueck\' WHERE dienst = ? AND status IN (\'offen\', \'angenommen\')')->execute([$dienst]);
            }
            Dienst::geaendert($ma, $l['tag']);
            return [$l, $x];
        }
        throw new InvalidArgumentException('Das passt inzwischen nicht mehr. Bitte neu wählen.');
    }
}
