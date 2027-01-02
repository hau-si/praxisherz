<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Mehrere Anhänge einer Nachricht (gleiche Spalte „nachricht“) gehören demselben Patienten: einmal zuordnen genügt (Wunsch des Nutzers 02.01.2027).
 * Hier steht als einziger Stelle, wann ein Dokument den Patienten eines anderen übernimmt:
 *  - Von Hand gewählt, bestätigt oder entfernt: gilt für alle, die noch keinen festen oder denselben Patienten haben.
 *  - Von selbst gefunden (KI, eArztbrief, T2med): nur für Dokumente ohne eigenen Patienten.
 *  - Nie, wenn der Text einen anderen Patienten oder irgendeine Person nennt, die nicht sicher dieser Patient ist (Röntgenbild und Wertetabelle nennen keine), und nie, was schon in der Akte, unterwegs, erledigt oder im Papierkorb ist.
 *
 * „p_bestaetigt“ trägt bei diesen Dokumenten außer der Marke des bestätigten Patienten (Akte::patientMarke) auch: „hand|Marke“ = hier von Hand gewählt,
 * „mit|Marke“ = vom anderen Dokument übernommen, wo ihn jemand von Hand gewählt hat, „ohne“ = von Hand entfernt. Nur die bloße Marke gilt als geprüft.
 */
final class Geschwister {
    /** Was zur Zuordnung gehört (auch für „Rückgängig“, Rueck). */
    public const SPALTEN = ['p_vorname', 'p_nachname', 'p_geb', 'p_nummer', 'p_pid', 'p_stand', 'p_treffer', 'p_bestaetigt', 'nachricht'];
    public const ANDERER = 'Im Text des Dokuments steht offenbar ein anderer Patient.';
    private const PERSON_UNKLAR = 'person';
    private const PATIENT = ['p_vorname', 'p_nachname', 'p_geb', 'p_nummer', 'p_pid', 'p_stand', 'p_treffer'];
    private const HAND = 'hand|';
    private const MIT = 'mit|';
    private const OHNE = 'ohne';

    /** Alle Dokumente der Nachricht außer dem Papierkorb, nach Nummer; leer = das Dokument kam allein. */
    public static function alle(array $d, bool $mitText = false): array {
        if ((string)($d['nachricht'] ?? '') === '') return [];
        $s = Speicher::pdo()->prepare('SELECT ' . ($mitText ? '*' : Dokumente::spalten()) . " FROM dokumente WHERE nachricht = ? AND status != 'papierkorb' ORDER BY id");
        $s->execute([$d['nachricht']]);
        $l = $s->fetchAll();
        return count($l) > 1 ? $l : [];
    }


    /** Für Listen, eine Abfrage für alle Zeilen. @return array<int,array{int,int}> Nummer des Dokuments => [Stelle, Anzahl] */
    public static function plaetze(array $liste): array {
        $n = array_values(array_unique(array_filter(array_column($liste, 'nachricht'), static fn($x): bool => (string)$x !== '')));
        $gruppen = $o = [];
        foreach (array_chunk($n, 400) as $teil) {
            $s = Speicher::pdo()->prepare("SELECT id, nachricht FROM dokumente WHERE status != 'papierkorb' AND nachricht IN (" . implode(',', array_fill(0, count($teil), '?')) . ') ORDER BY id');
            $s->execute($teil);
            foreach ($s->fetchAll() as $x) $gruppen[(string)$x['nachricht']][] = (int)$x['id'];
        }
        foreach ($gruppen as $ids) if (count($ids) > 1) foreach ($ids as $i => $id) $o[$id] = [$i + 1, count($ids)];
        return $o;
    }

    // ---- Patienten vergleichen ------------------------------------------------------------------------------------------
    private static function hat(array $d): bool { return $d && ($d['p_nachname'] !== '' || $d['p_vorname'] !== '' || $d['p_nummer'] !== '' || $d['p_geb'] !== ''); }

    /** Steht der Patient fest (von Hand, aus dem Verzeichnis, in T2med gefunden) und ist nicht nur ein Vorschlag? */
    private static function fest(array $d): bool { return $d['p_nachname'] !== '' && in_array($d['p_stand'], ['hand', 'telefonbuch', 'gefunden'], true); }

    /** Derselbe Mensch? Zwillinge (nur der Vorname anders) sind zwei; ein verlesener Nachname bei gleichem Vornamen und Geburtsdatum ist einer. */
    public static function gleich(array $a, array $b): bool {
        foreach (['p_pid', 'p_nummer'] as $f) {
            [$x, $y] = [(string)($a[$f] ?? ''), (string)($b[$f] ?? '')];
            if ($x !== '' && $y !== '' && $x !== 'gdt' && $y !== 'gdt') return $x === $y;
        }
        [$ga, $gb] = [(string)($a['p_geb'] ?? ''), (string)($b['p_geb'] ?? '')];
        if ($ga !== '' && $gb !== '' && $ga !== $gb) return false;
        $n = static fn(array $p, string $f): string => Telefonbuch::norm((string)($p[$f] ?? ''));
        [$va, $vb] = [$n($a, 'p_vorname'), $n($b, 'p_vorname')];
        $vorname = $va !== '' && $vb !== '' ? str_starts_with($va, $vb) || str_starts_with($vb, $va) : null;      // „Max“ und „Max Peter“
        if ($vorname === false) return false;
        return $n($a, 'p_nachname') === $n($b, 'p_nachname') || ($vorname === true && $ga !== '' && $ga === $gb);
    }

    /** Name und Geburtsdatum stimmen, aber im Text steht nur der gelesene Vorname, nicht der des Patienten $p (Zwillinge)? */
    private static function zwilling(array $s, array $x, array $p): bool {
        $n = Telefonbuch::norm(...);
        [$da, $soll, $text] = [$n((string)$x['p_vorname']), $n((string)$p['p_vorname']), $n((string)($s['text'] ?? ''))];
        return $da !== '' && $soll !== '' && !self::gleich(array_diff_key($x, ['p_pid' => 1, 'p_nummer' => 1]), $p) && $n((string)$x['p_nachname']) === $n((string)$p['p_nachname']) && str_contains($text, $da) && !str_contains($text, $soll);
    }

    private const MONATE = ['jan' => 1, 'feb' => 2, 'mär' => 3, 'mae' => 3, 'mrz' => 3, 'apr' => 4, 'mai' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'dez' => 12];
    private const PERSON = '/\b(?i:Patient(?:en|in|enname)?|Pat\.(?:-?\s?Name)?|Versicherter?)\s*:|\b(?i:Patient(?:in|en)?)\s+(?:Herrn?\s+|Frau\s+)?\p{Lu}[\p{L}]|\b(?i:Name|Nachname|Familienname|Vorname)\b|\b(?i:geb(?:\.|oren\b|urtsdatum|urtstag|[\s-]?dat))'
        . '|\b(?:Herrn?|Frau|HERRN?|FRAU)\s+(?!Dr\b|Prof\b|Dipl\b|Doktor|Kolleg|Professor)\p{Lu}/u';

    /** Alle Daten im Text: [Anfang, Ende, [Tag, Monat, Jahr zweistellig], Jahr oder 0, als Geburtsdatum bezeichnet?] */
    private static function daten(string $text): array {
        preg_match_all('/(?<![\d.\/-])(?:(\d{1,2})\s?([.\/-])\s?(\d{1,2})\s?\2\s?(\d{4}|\d{2})|(\d{4})-(\d{2})-(\d{2})|(\d{1,2})\.?\s?(Jan|Feb|Mär|Mae|Mrz|Apr|Mai|Jun|Jul|Aug|Sep|Okt|Nov|Dez)\p{L}*\.?\s?(\d{4}))(?!\d)/iu', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $o = [];
        foreach (array_slice($m, 0, 300) as $x) {
            $w = static fn(int $i): string => (string)($x[$i][0] ?? '');
            [$t, $mo, $j] = $w(8) !== '' ? [(int)$w(8), self::MONATE[mb_strtolower($w(9))] ?? 0, $w(10)] : ($w(5) !== '' ? [(int)$w(7), (int)$w(6), $w(5)] : [(int)$w(1), (int)$w(3), $w(4)]);
            if ($t < 1 || $t > 31 || $mo < 1 || $mo > 12 || (strlen($j) === 2 && $w(2) !== '.')) continue;
            $ab = (int)$x[0][1];
            $davor = mb_strcut($text, max(0, $ab - 40), min(40, $ab), 'UTF-8');
            $o[] = [$ab, $ab + strlen($w(0)), [$t, $mo, (int)$j % 100], strlen($j) === 4 ? (int)$j : 0,
                preg_match('/(?:\bgeb(?:oren|urtsdatum|urtstag|\.?[\s-]?dat(?:um)?\.?|\.)?|\*)\s*(?:am\b)?\s*:?\s*$/iu', $davor) === 1];
        }
        return $o;
    }

    /** Großgeschriebene Wörter vor der nächsten Zahl oder Klammer, ohne Anrede und Titel: was hinter „Patient:“ der Name sein kann. */
    private static function namen(string $zeile): array {
        $zeile = (string)preg_replace('/\b(?:Herrn?|Frau|Dr|Prof|med|Dipl)\b\.?/u', ' ', (string)preg_split('/[\d(;|*]|\bgeb/iu', $zeile, 2)[0]);
        preg_match_all('/\p{Lu}[\p{L}\'’-]*/u', $zeile, $m);
        return array_values(array_filter(array_map(Telefonbuch::norm(...), array_slice($m[0], 0, 5)), 'strlen'));
    }

    /** „Patient: Nachname, Vorname, geb. …“ gegen $p: 'ja' = steht dort, 'nein' = dort steht jemand anderes, '' = nichts Eindeutiges. $passt = Name und Geburtsdatum stehen irgendwo im Text. */
    private static function genannt(string $text, array $daten, array $p, ?array $geb, bool $passt): string {
        preg_match_all('/\b(?:(Patient(?:in|en|enname)?|Pat\.(?:-?\s?Name)?|Versicherter?|Name\s+(?:des|der)\s+Patient(?:en|in))|(?:Nach|Familien)?name(?:\s*,\s*Vorname)?)(?:\s*:\s*|\s+(?=(?:Herrn?\s|Frau\s)?\s*\p{Lu}))([^\n]{2,100})/iu', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $nach = Telefonbuch::norm((string)$p['p_nachname']);
        $vor = array_values(array_filter(array_map(Telefonbuch::norm(...), preg_split('/[\s-]+/u', (string)$p['p_vorname']) ?: []), 'strlen'));
        $o = '';
        foreach (array_slice($m, 0, 50) as $i => $x) {
            $ende = min($x[2][1] + 160, $m[$i + 1][0][1] ?? PHP_INT_MAX);      // bis zum nächsten genannten Namen
            [$zeile, $ab] = $x[2];
            $woerter = self::namen($zeile);
            if (!$woerter) continue;
            // Geburtsdatum zu diesem Namen: das nächste bezeichnete, oder eines gleich hinter dem Namen
            $sein = null;
            foreach ($daten as [$da, , $tag, , $bezeichnet]) {
                if ($da < $ab || $da > $ende) continue;
                if ($bezeichnet || preg_match('/^[\p{L}\s,.(\'’-]*$/u', substr($text, $ab, $da - $ab)) === 1 && !str_contains(substr($text, $ab, $da - $ab), "\n")) { $sein = $tag; break; }
            }
            $gebGleich = $sein === null || $geb === null ? null : $sein === $geb;
            $rest = array_values(array_filter($woerter, static fn(string $w): bool => $w !== $nach && !str_contains($nach, $w)));
            $vorname = !$rest || !$vor ? null : (bool)array_filter($rest, static fn(string $w): bool => (bool)array_filter($vor, static fn(string $v): bool => str_starts_with($v, $w) || str_starts_with($w, $v)));
            if (str_contains(implode('', $woerter), $nach)) $u = $gebGleich === false || $vorname === false ? 'nein' : ($vorname || $gebGleich ? 'ja' : '');
            elseif ($gebGleich !== null) $u = !$gebGleich || $vorname === false ? 'nein' : 'ja';                   // Name verlesen oder nach einer Heirat anders
            else $u = !$passt && (string)$x[1][0] !== '' && preg_match('/^(?:(?:Herrn?|Frau)\s|\p{Lu}[\p{L}\'’-]+\s*,\s*\p{Lu})/u', $zeile) === 1 ? 'nein' : '';
            if ($u === 'ja') return 'ja';
            if ($u !== '') $o = $u;
        }
        return $o;
    }

    /** Steht neben einem Datum im Text der Name eines anderen Patienten aus dem Verzeichnis, der an diesem Tag geboren ist? */
    private static function imVerzeichnis(string $text, array $daten, array $p): bool {
        if (!Telefonbuch::bereit()) return false;
        $gesehen = [];
        foreach ($daten as [$ab, $bis, $tag, $jahr]) {
            if ($jahr === 0 || isset($gesehen["$jahr-$tag[1]-$tag[0]"])) continue;
            if (count($gesehen) >= 8) break;
            $gesehen["$jahr-$tag[1]-$tag[0]"] = true;
            preg_match_all('/\p{Lu}[\p{L}\'’-]+/u', mb_strcut($text, max(0, $ab - 80), min(80, $ab), 'UTF-8') . ' ' . mb_strcut($text, $bis, 60, 'UTF-8'), $m);
            for ($i = 0; $i + 1 < count($m[0]); $i++) {
                $e = \PraxisherzPatienten::finden('', $m[0][$i], $m[0][$i + 1], sprintf('%04d-%02d-%02d', $jahr, $tag[1], $tag[0]));
                if ($e && !self::gleich(['p_vorname' => $e['vorname'], 'p_nachname' => $e['nachname'], 'p_geb' => sprintf('%04d-%02d-%02d', $jahr, $tag[1], $tag[0]), 'p_nummer' => (string)$e['nummer']], $p)) return true;
            }
        }
        return false;
    }

    /**
     * Nennt der Text dieses Dokuments jemand anderen als $p? ANDERER = ja, erkennbar. PERSON_UNKLAR = er nennt eine Person, aber weder Name noch Geburtsdatum von $p.
     * '' = nein; auch, wenn gar niemand genannt ist (Röntgenbild, Wertetabelle).
     */
    private static function pruefen(array $s, array $p): string {
        if ($p['p_nachname'] === '') return '';
        // Was die Nachricht (eArztbrief) oder die KI für dieses Dokument gelesen hat
        $v = json_decode((string)($s['vorgabe'] ?? ''), true);
        $v = is_array($v) && is_array($v['patient'] ?? null) ? $v['patient'] : [];
        $gelesen = [['p_vorname' => (string)($v['vorname'] ?? ''), 'p_nachname' => (string)($v['nachname'] ?? ''), 'p_geb' => (string)($v['geburtsdatum'] ?? '')]];
        if (!self::fest($s)) $gelesen[] = $s;
        foreach ($gelesen as $x) if (self::zwilling($s, $x, $p)) return self::ANDERER;
        $text = mb_scrub((string)($s['text'] ?? ''), 'UTF-8');
        $geb = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string)$p['p_geb'], $g) ? [(int)$g[3], (int)$g[2], (int)$g[1] % 100] : null;
        $daten = self::daten($text);
        $passt = Wissen::patientPasst(array_intersect_key($p, array_flip(self::PATIENT)) + $s) === '';
        // Die ausdrückliche Angabe geht vor: Ein Zwilling oder Namensvetter trägt denselben Nachnamen und vielleicht dasselbe Geburtsdatum
        $genannt = self::genannt($text, $daten, $p, $geb, $passt);
        if ($genannt === 'nein') return self::ANDERER;
        if ($genannt === 'ja' || $passt) return '';
        $bezeichnet = array_column(array_filter($daten, static fn(array $x): bool => $x[4]), 2);
        if ($bezeichnet && $geb !== null) return in_array($geb, $bezeichnet, true) ? '' : self::ANDERER;
        foreach ($gelesen as $x) if ($x['p_nachname'] !== '' && !self::gleich($x, $p)) return self::ANDERER;
        if (self::imVerzeichnis($text, $daten, $p)) return self::ANDERER;
        if (str_contains(Telefonbuch::norm($text), Telefonbuch::norm((string)$p['p_nachname'])) || ($geb !== null && in_array($geb, array_column($daten, 2), true))) return '';
        if (preg_match(self::PERSON, $text) === 1) return self::PERSON_UNKLAR;
        // Zwei Namen gleich neben einem Datum, das ein Geburtsdatum sein kann
        $jahr = (int)date('Y', (int)($s['eingang'] ?? 0) ?: time());
        foreach ($daten as [$ab, $bis, , $j]) if ($j > 1900 && $j < $jahr
            && (preg_match('/\p{Lu}[\p{L}\'’-]+,?\s+\p{Lu}[\p{L}\'’-]+[\s,(|]*$/u', mb_strcut($text, max(0, $ab - 80), min(80, $ab), 'UTF-8')) || preg_match('/^[ \t,)|]*\p{Lu}[\p{L}\'’-]+,?[ \t]+\p{Lu}[\p{L}\'’-]+/u', mb_strcut($text, $bis, 80, 'UTF-8')))) return self::PERSON_UNKLAR;
        return '';
    }

    /** Nennt der Text dieses Dokuments jemand anderen als $p oder eine Person, die nicht sicher $p ist? */
    public static function anderer(array $s, array $p): bool { return self::pruefen($s, $p) !== ''; }

    // ---- Von Hand gewählt? ------------------------------------------------------------------------------------------------
    /** Hat ein Mensch diesen Patienten gewählt oder bestätigt, hier oder an einem anderen Dokument der Nachricht? */
    private static function vonHand(array $d): bool {
        $m = Akte::patientMarke($d);
        return self::hat($d) && (in_array($d['p_stand'], ['hand', 'telefonbuch'], true) || in_array($d['p_bestaetigt'], [$m, self::HAND . $m, self::MIT . $m], true));
    }

    /** Nach einer Wahl von Hand an diesem Dokument festhalten, dass ein Mensch gewählt hat (die Marke „geprüft“ bleibt). */
    public static function gewaehlt(array $vor, int $id, string $wer): void {
        $d = Dokumente::eins($id);
        if (!$d || $d['nachricht'] === '') return;
        $m = Akte::patientMarke($d);
        $soll = !self::hat($d) ? self::OHNE : ($d['p_bestaetigt'] === $m ? $m : self::HAND . $m);
        if ($d['p_bestaetigt'] !== $soll) Dokumente::setzen($id, ['p_bestaetigt' => $soll]);
        self::mitziehen($vor, $id, $wer);
    }

    /** Nach der Suche in T2med: Nummer und Kennung sind neu, die Wahl von Hand gilt für denselben Menschen weiter. */
    public static function gesucht(array $vor, int $id, string $wer): void {
        $d = Dokumente::eins($id);
        if (!$d || $d['nachricht'] === '') return;
        if (self::vonHand($vor) && self::gleich($vor, $d)) {
            $alt = Akte::patientMarke($vor);
            $art = $vor['p_bestaetigt'] === $alt ? '' : ($vor['p_bestaetigt'] === self::MIT . $alt ? self::MIT : self::HAND);
            Dokumente::setzen($id, ['p_bestaetigt' => $art . Akte::patientMarke($d)]);
        }
        self::mitziehen($vor, $id, $wer);
    }

    // ---- Übernehmen -------------------------------------------------------------------------------------------------------
    /** Darf sich der Patient noch ändern (nicht in der Akte, nicht unterwegs, nicht fertig)? */
    public static function offen(array $d): bool {
        return in_array($d['status'], ['lesen', 'offen', 'arzt', 'vidiert'], true) && !(int)$d['dok_ok'] && !(int)$d['eintrag_ok'] && !(int)$d['abgelegt'] && $d['akte_unklar'] === '' && Uebergabe::laufend((int)$d['id']) === null;
    }

    /** Patienten des Dokuments $id an die anderen der Nachricht weitergeben; $vor = Stand davor, $wer = '' heißt von selbst. Liefert, wie viele ihn übernommen haben. */
    private static function mitziehen(array $vor, int $id, string $wer): int {
        $d = Dokumente::eins($id);
        if (!$d || $d['nachricht'] === '') return 0;
        $leer = !self::hat($d);
        $hand = $wer !== '';
        if ($leer ? !$hand : !self::fest($d) && $d['p_stand'] !== 'ki') return 0;        // mehrere oder kein Treffer: erst entscheiden lassen
        $n = 0;
        foreach (self::alle($d, true) as $s) {
            if ((int)$s['id'] === $id || !self::offen($s)) continue;
            $wieVor = self::hat($vor) && self::hat($s) && self::gleich($s, $vor);
            if ($leer) { if (!$wieVor) continue; }
            elseif (!self::fest($d)) { if (self::hat($s) || $s['p_bestaetigt'] === self::OHNE) continue; }
            elseif ($hand ? self::fest($s) && !$wieVor && !self::gleich($s, $d) : (self::fest($s) && !self::gleich($s, $d)) || $s['p_bestaetigt'] === self::OHNE) continue;
            if (!$leer && self::anderer($s, $d)) continue;
            if ($hand) Ki::vorHand($s);
            if (self::schreiben($s, $d, self::vonHand($d), $wer)) $n++;
        }
        return $n;
    }

    /** Nur, wenn sich am Dokument seit dem Lesen nichts getan hat (Prüfen und Schreiben in einem Schritt). */
    private static function schreiben(array $s, array $d, bool $vonHand, string $wer): bool {
        $neu = array_intersect_key($d, array_flip(self::PATIENT));
        $marke = Akte::patientMarke($d);
        $geprueft = $s['p_bestaetigt'] !== '' && $s['p_bestaetigt'] === Akte::patientMarke($s) && self::gleich($s, $d);
        $neu['p_bestaetigt'] = !self::hat($d) ? self::OHNE : ($geprueft ? $marke : ($vonHand ? self::MIT . $marke : ''));
        if ($neu == array_intersect_key($s, $neu)) return false;
        $f = array_keys($neu);
        $q = Speicher::pdo()->prepare('UPDATE dokumente SET ' . implode(', ', array_map(static fn(string $x): string => "$x = ?", $f)) . ', geaendert = ? WHERE id = ? AND nachricht = ? AND status = ? AND dok_ok = 0 AND eintrag_ok = 0 AND abgelegt = 0 AND akte_unklar = \'\' AND '
            . implode(' AND ', array_map(static fn(string $x): string => "$x = ?", $f)));
        $q->execute([...array_values($neu), time(), (int)$s['id'], $s['nachricht'], $s['status'], ...array_map(static fn(string $x) => $s[$x], $f)]);
        if ($q->rowCount() !== 1) return false;
        if (!self::hat($d)) Dokumente::vermerken((int)$s['id'], $wer, 'Patient entfernt, wie am anderen Dokument derselben Nachricht');
        elseif (!self::hat($s) || !self::gleich($s, $d) || $s['p_stand'] !== $d['p_stand']) Dokumente::vermerken((int)$s['id'], $wer, 'Patient vom anderen Dokument derselben Nachricht übernommen');
        return true;
    }

    /**
     * Von selbst, nach der Aufbereitung und nach der KI: Ein Dokument ohne festen Patienten übernimmt den der Nachricht, sonst bekommen die anderen ohne
     * Patienten den hier gelesenen. Nennt die Nachricht schon zwei Patienten, entscheidet ein Mensch.
     */
    public static function abgleichen(int $id): void {
        $d = Dokumente::eins($id);
        if (!$d || $d['nachricht'] === '') return;
        if (!self::fest($d) && $d['p_bestaetigt'] !== self::OHNE && self::offen($d)) {
            $da = array_values(array_filter(self::alle($d), static fn(array $s): bool => (int)$s['id'] !== $id && self::hat($s)));
            $feste = array_values(array_filter($da, self::fest(...)));
            $da = $feste ?: (self::hat($d) ? [] : array_values(array_filter($da, static fn(array $s): bool => $s['p_stand'] === 'ki')));
            usort($da, static fn(array $a, array $b): int => (int)($b['p_pid'] !== '') <=> (int)($a['p_pid'] !== ''));
            foreach ($da as $s) if (!self::gleich($s, $da[0])) return;
            if ($da && !self::anderer($d, $da[0])) { self::schreiben($d, $da[0], (bool)array_filter($da, self::vonHand(...)), ''); return; }
        }
        self::mitziehen($d, $id, '');
    }

    /** Die KI liest in diesem Dokument sicher jemand anderen, und der Patient kam nur von einem anderen Dokument der Nachricht: dann gilt das Gelesene. */
    public static function kiAnders(array $d, array $p): bool {
        $m = Akte::patientMarke($d);
        if ($d['nachricht'] === '' || !self::fest($d) || (int)$d['dok_ok'] || $p['nachname'] === '' || $p['geburtsdatum'] === '') return false;
        if (self::vonHand($d) && $d['p_bestaetigt'] !== self::MIT . $m) return false;
        $x = ['p_vorname' => $p['vorname'], 'p_nachname' => $p['nachname'], 'p_geb' => $p['geburtsdatum']];
        return !self::gleich($x, $d) && (Wissen::patientPasst($d) !== '' || self::zwilling($d, $x, $d)) && Wissen::patientPasst($x + $d) === '';
    }

    // ---- Nachfragen, Anzeige ----------------------------------------------------------------------------------------------
    /**
     * Passt der Patient nicht zum Text ($grund, Wissen::patientPasst), genügt bei mehreren Anhängen eine Bestätigung: Ein Mensch hat ihn an einem
     * Dokument der Nachricht gewählt, und dort ist er geprüft oder steht im Text. Nennt dieses Dokument jemand anderen oder eine unbekannte Person, bleibt die Frage.
     */
    public static function zweifel(array $d, string $grund): string {
        if ((string)($d['nachricht'] ?? '') === '' || !self::hat($d)) return $grund;
        $person = self::pruefen($d, $d);
        if ($grund === '' && $person !== self::ANDERER) return '';
        $alle = self::alle($d, true);
        if (!$alle) return $grund;
        if ($person !== '') return $person === self::ANDERER ? $person : $grund;
        $hand = $belegt = false;
        foreach ($alle as $s) {
            if (!self::hat($s) || !self::gleich($s, $d)) continue;
            $hand = $hand || self::vonHand($s);
            $belegt = $belegt || $s['p_bestaetigt'] === Akte::patientMarke($s) || ($s['status'] !== 'neu' && Wissen::patientPasst($s) === '');
        }
        return $hand && $belegt ? '' : $grund;
    }

    /** Stand vor einer Aktion am Patienten, für Rueck; leer = das Dokument kam allein. */
    public static function stand(int $id): array {
        $d = Dokumente::eins($id);
        return $d ? Rueck::stand(array_column(self::alle($d), 'id'), 'patient') : [];
    }

    /**
     * Zu „Rückgängig“ (in dessen Schreibsperre): Ein Anhang, der beim Klick noch aufbereitet wurde, hat den Patienten erst danach mitbekommen und steht nicht im
     * gemerkten Stand. $weg = zurückgenommener Patient, $da = Dokumente im gemerkten Stand. @return array{int,int} zurückgenommen, schon abgelegt oder erledigt (bleibt)
     */
    public static function nachzuegler(string $nachricht, array $weg, array $da): array {
        $n = $fertig = 0;
        foreach (self::alle(['nachricht' => $nachricht]) as $s) {
            if (in_array((int)$s['id'], $da, true) || !self::hat($s) || !self::gleich($s, $weg) || $s['p_bestaetigt'] !== self::MIT . Akte::patientMarke($s)) continue;
            if (!self::offen($s)) { $fertig++; continue; }
            Dokumente::setzen((int)$s['id'], array_fill_keys(self::PATIENT, '') + ['p_bestaetigt' => '']);
            self::abgleichen((int)$s['id']);               // hatten die anderen vorher einen Patienten, gilt wieder der
            if (!self::hat(Dokumente::eins((int)$s['id']) ?? [])) Dokumente::setzen((int)$s['id'], ['p_bestaetigt' => self::OHNE]);
            $n++;
        }
        return [$n, $fertig];
    }

    /** Stand, den „Rückgängig“ herstellt: ohne Patient so gesperrt wie von Hand entfernt, sonst käme der zurückgenommene von einem anderen Dokument wieder. */
    public static function zurueckgenommen(array $v): array { return !self::hat($v) && ($v['nachricht'] ?? '') !== '' ? ['p_bestaetigt' => self::OHNE] + $v : $v; }

    /** „Gilt für alle 3 Dokumente dieser Nachricht.“ – oder, für wie viele und was mit den übrigen ist. */
    public static function satz(int $id): string {
        $d = Dokumente::eins($id);
        $alle = $d ? self::alle($d) : [];
        if (!$alle) return '';
        $gilt = $neu = $fertig = $anders = 0;
        foreach ($alle as $s) {
            if (self::hat($d) ? self::hat($s) && self::gleich($s, $d) : !self::hat($s)) $gilt++;
            elseif ($s['status'] === 'neu') $neu++;
            elseif (!self::offen($s)) $fertig++;
            else $anders++;
        }
        $n = count($alle);
        if ($gilt === $n) return $n === 2 ? 'Gilt für beide Dokumente dieser Nachricht.' : 'Gilt für alle ' . $n . ' Dokumente dieser Nachricht.';
        return 'Gilt für ' . $gilt . ' von ' . $n . ' Dokumenten dieser Nachricht.' . ($neu ? ' Was noch aufbereitet wird, folgt.' : '') . ($fertig ? ' Was abgelegt oder erledigt ist, bleibt.' : '')
            . ($anders ? ' Bitte ' . ($anders === 1 ? 'das andere' : 'die anderen ' . $anders) . ' ansehen: Dort steht vielleicht ein anderer Patient.' : '');
    }

    /** Hat das andere Dokument einen anderen Patienten? */
    public static function verschieden(array $s, array $d): bool { return self::hat($s) && self::hat($d) && !self::gleich($s, $d); }

    /** „Nur dieses Dokument“: gehört ab jetzt nicht mehr dazu. Der Patient bleibt stehen, bis jemand ihn ändert; geprüft werden muss er hier neu. */
    public static function loesen(int $id, string $wer): void {
        $d = Dokumente::eins($id) ?? throw new \InvalidArgumentException('Dokument nicht gefunden.');
        if ($d['nachricht'] === '') throw new \InvalidArgumentException('Dieses Dokument steht schon für sich.');
        if ($d['status'] !== 'neu' && !self::offen($d)) throw new \InvalidArgumentException('Dieses Dokument lässt sich gerade nicht ändern.');
        Dokumente::setzen($id, ['nachricht' => ''] + ($d['p_bestaetigt'] === Akte::patientMarke($d) ? [] : ['p_bestaetigt' => '']));
        Dokumente::vermerken($id, $wer, 'Von den anderen Dokumenten der Nachricht getrennt');
    }
}
