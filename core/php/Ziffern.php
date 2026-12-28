<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Vorschlag der Ziffern für einen Hausbesuch: EBM, HZV (je Vertrag) und GOÄ. Reine Rechnung ohne Datenbank und ohne Uhr.
 *
 * Die Regeln stehen in core/ziffern/<gültig ab>.json, jede mit Quelle; ein neuer Stand ist eine neue Datei, alte bleiben unverändert. Dort steht nur, was bundesweit gilt. Die Regeln der KV
 * und der Hausarztverträge liegen nie im Repository: Sie kommen als Zusatzinhalt (docs/LIZENZ.md) unter demselben Dateinamen dazu. Die Merkmale eines Besuchs liefert
 * Ziffernlage, was im Quartal schon eingetragen ist, Ziffernmerker. Es ist nur ein Vorschlag: Nichts geht an eine Abrechnung, der Arzt entscheidet.
 *
 * Grundsätze: Fehlt eine Angabe, wird gefragt und nichts vorgewählt. Was zwei Quellen verschieden sehen, heißt „strittig“, was keine regelt, „unklar“; beides trägt nie von
 * selbst einen Haken. Ausschlüsse gelten in beide Richtungen, auch wenn sie nur an einer der beiden Ziffern stehen.
 */
final class Ziffern {
    public const SYSTEME = ['ebm', 'goae', 'hzv-aok', 'hzv-bkk', 'hzv-ek', 'hzv-tk', 'hzv-bahn', 'hzv-bosch', 'hzv-ikk', 'hzv-svlfg'];
    public const ZEITRAUM = ['tag', 'monat', 'quartal', 'halbjahr', 'kalenderjahr', 'jahr4'];
    public const FAKTOREN = ['regel', 'einfach', 'zuschlag', 'technik'];
    private const SCHLUESSEL = ['system', 'land', 'ziffer', 'art', 'gruppe', 'rang', 'name', 'grund', 'wenn', 'punkte', 'cent', 'wert', 'faktor', 'anteil', 'mal', 'je', 'zaehlt', 'vor', 'nicht', 'nicht_tag', 'nicht_quartal', 'nicht_vorquartal',
        'nicht_jahr4', 'braucht', 'ersetzt', 'ersatz', 'wahlweg', 'wahl', 'offen', 'strittig', 'unklar', 'nacht', 'hinweis', 'warum', 'mit', 'ueber', 'knopf', 'quelle'];
    /** Punktwert der GOÄ in Zehntausendstel Cent (5,82873 Cent). */
    private const GOAE_PUNKT = 582873;
    /** Orientierungswert des EBM je Jahr in Zehntausendstel Cent (KBV); ab dem letzten Jahr gilt er weiter, bis ein neuer hier steht. */
    private const EBM_PUNKT = [2026 => 127404, 2027 => 130207];
    /** Was gefragt wird, wenn eine Angabe fehlt. */
    public const FRAGEN = ['alter' => 'Geburtsdatum', 'kreis' => 'Wohnform (gleicher Haushalt?)', 'unzeit' => 'Uhrzeit des Besuchs', 'unverz' => 'Unverzüglich gefahren?', 'unterbrochen' => 'Sprechstunde unterbrochen?', 'minuten' => 'Minuten',
        'von' => 'Besucht von', 'arztkontakt' => 'Arztkontakt im Quartal?', 'telemedizin' => 'Telemedizin genutzt?', 'personal' => 'Haus mit Pflegepersonal?', 'dringend' => 'Dringend bestellt?', 'akut' => 'Wann bestellt?'];

    /** Ohne Zusatzinhalte: was fehlt und wo man es holt */
    public const LADEN = 'Regeln Ihrer KV und der Hausarztverträge fehlen noch: Einrichtung → Verbindungen → „Freischaltung und Forum“ → Zusatzinhalte laden.';

    /** Die Praxis liegt in einem Land ohne solche Regeln */
    public const OHNE_KV = 'Für Ihr Bundesland gibt es noch keine Regeln der KV. Was sie abweichend regelt, bitte selbst prüfen.';

    // ---- Regeldatei -----------------------------------------------------------------------------------------------------------

    public static function ordner(): string { return dirname(__DIR__) . '/ziffern'; }

    /** Ordner mit den Zusatzinhalten: geladen vor aufgehoben (regelpakete.bestand_basis) */
    private const ZUSATZ = ['/var/lib/praxisherz/lizenz/zusatz/basis/ziffern', '/var/lib/praxisherz/lizenz/zusatz-bestand/basis/ziffern', '/var/lib/praxisherz/lizenz/zusatz-bestand/basis/ziffern-kv'];
    /** Länder, deren KV eigene Regeln als Zusatzinhalt haben kann (Feld „land“ an der Regel) */
    public const LAENDER = ['BY'];
    /** Bundesland der Praxis (Praxis → Öffnungszeiten, Feiertage; setzt Entfernung): Regeln und Zonen einer anderen KV gelten nicht. Leer = nicht eingestellt, dann gilt, was geladen ist. */
    public static string $land = '';
    /** @var list<string>|null andere Ordner als ZUSATZ (Tests) */
    public static ?array $zusatz = null;

    public static function meinLand(string $land): bool { return self::$land === '' || $land === self::$land; }
    /** Für das Bundesland der Praxis gibt es (noch) keine Regeln der KV: Laden hülfe nicht. */
    public static function ohneKv(): bool { return self::$land !== '' && !in_array(self::$land, self::LAENDER, true); }

    /** Zusatzinhalte zu einem Stand, der erste Ordner zuerst; nur Aufbau und Datum sind geprüft. @return array<string,array> Datei => Inhalt */
    public static function zusatzdateien(string $name): array {
        $o = [];
        foreach (self::$zusatz ?? self::ZUSATZ as $ordner) {
            $f = "$ordner/$name.json";
            if (!is_file($f)) continue;
            try {
                $z = json_decode((string)file_get_contents($f), true, 32, JSON_THROW_ON_ERROR);
                if (($z['format'] ?? '') !== 'praxisherz-ziffern' || ($z['gueltig_ab'] ?? '') !== $name || !is_array($z['regeln'] ?? null) || !is_array($z['quellen'] ?? null)) throw new \UnexpectedValueException('unbekannter Aufbau.');
                $o[$f] = $z;
            } catch (\Throwable $e) { error_log("Ziffern: $f übergangen: " . $e->getMessage()); }
        }
        return $o;
    }

    /**
     * Regeln der KV und der Hausarztverträge anhängen, jeden Teil aus dem ersten Ordner, der ihn hat. Fehlen sie oder stimmt etwas nicht, bleibt es bei EBM und GOÄ.
     * Eine Regel der KV mit derselben Ziffer, demselben Rang und derselben Bedingung tritt an die Stelle der bundesweiten.
     */
    private static function mitVertraegen(array $d, string $name): array {
        [$kv, $hzv] = [[], []];
        foreach (self::zusatzdateien($name) as $f => $z) {
            try {
                $nie = $z['nie'] ?? [];
                if (!is_array($nie) || array_filter($nie, static fn(mixed $t): bool => !is_string($t) || $t === '')) throw new \UnexpectedValueException('„nie“ ist keine Liste mit Gründen.');
                $voll = self::pruefen(['quellen' => $d['quellen'] + $z['quellen'], 'nie' => $d['nie'] + $nie, 'regeln' => array_values($z['regeln'])] + $d);
                [$k, $h] = [[], []];
                foreach ($voll['regeln'] as $r) {
                    if (isset($r['land']) ? $r['system'] !== ['ebm'] : array_filter($r['system'], static fn(string $s): bool => !str_starts_with($s, 'hzv-'))) throw new \UnexpectedValueException('nur Regeln der KV mit „land“ und der Hausarztverträge.');
                    if (!isset($r['land'])) $h[] = $r; elseif (self::meinLand($r['land'])) $k[] = $r;
                }
                if (!$kv && $k) [$kv, $d['nie']] = [$k, $voll['nie']];
                if (!$hzv) $hzv = $h;
                $d['quellen'] = $voll['quellen'];
            } catch (\Throwable $e) { error_log("Ziffern: $f übergangen: " . $e->getMessage()); }
        }
        $wo = static fn(array $r): string => json_encode([$r['system'], $r['ziffer'], $r['art'], $r['gruppe'], $r['rang'], $r['wenn']], JSON_THROW_ON_ERROR);
        $da = [];
        foreach ($d['regeln'] as $i => $r) $da[$wo($r)] = $i;
        foreach ($kv as $r) {
            $k = $wo($r);
            if (isset($da[$k])) { $d['regeln'][$da[$k]] = $r; unset($da[$k]); } else $d['regeln'][] = $r;
        }
        $d['regeln'] = [...$d['regeln'], ...$hzv];
        return $d;
    }

    /** Name des Standes, der an diesem Tag gilt: der jüngste bis dahin, sonst der erste. */
    public static function stand(string $tag, ?string $ordner = null): string {
        $alle = array_values(array_filter(array_map(static fn(string $f): string => basename($f, '.json'), glob(($ordner ?? self::ordner()) . '/*.json') ?: []), static fn(string $n): bool => preg_match('/^\d{4}-\d\d-\d\d$/D', $n) === 1));
        if (!$alle) throw new \RuntimeException('Keine Regeln für Ziffern vorhanden.');
        sort($alle);
        $da = array_filter($alle, static fn(string $n): bool => $n <= $tag);
        return $da ? end($da) : $alle[0];
    }

    /**
     * Regeln, die am Besuchstag gelten: die jüngste Datei mit gueltig_ab ≤ Tag. Davor gibt es nur die erste; „zu_alt“ sagt dann, dass ihre Werte für den Tag nicht geprüft sind.
     * @return array{gueltig_ab:string, stand:string, regeln:list<array>, zu_alt:bool}
     */
    public static function satz(string $tag, ?string $ordner = null): array {
        $name = self::stand($tag, $ordner);
        $datei = ($ordner ?? self::ordner()) . '/' . $name . '.json'; $k = $datei . '|' . self::$land;
        static $gelesen = [];          // je Anfrage einmal lesen und prüfen: Die Liste der Tour rechnet viele Besuche
        if (!isset($gelesen[$k])) {
            $satz = self::pruefen(json_decode((string)file_get_contents($datei), true, 32, JSON_THROW_ON_ERROR));
            if ($satz['gueltig_ab'] !== $name) throw new \UnexpectedValueException("Regeln $name: Dateiname und gueltig_ab passen nicht zusammen.");
            $gelesen[$k] = $ordner === null ? self::mitVertraegen($satz, $name) : $satz;
        }
        return $gelesen[$k] + ['zu_alt' => $name > $tag];
    }

    /**
     * Welche Angaben am Besuch (Ziffernlage::ANGABEN) hier überhaupt etwas ändern: jene, von denen eine Regel dieses Rechenwegs abhängt, deren übrige Bedingungen passen.
     * @param list<string> $besuch mögliche Besuchsziffern aus dem Vorschlag @return list<string>
     */
    public static function relevant(array $lage, array $satz, array $besuch): array {
        $lage += Ziffernlage::LEER; $o = [];
        foreach ($satz['regeln'] as $r) {
            if (!in_array($lage['system'], $r['system'], true) || $r['art'] === 'hinweis' || $r['art'] === 'warum') continue;
            foreach (array_intersect(array_unique([...array_keys($r['wenn']), ...(isset($r['mal']) ? [$r['mal']['aus']] : [])]), array_keys(Ziffernlage::ANGABEN)) as $k) {
                if (isset($o[$k])) continue;
                foreach ($r['wenn'] as $m => $soll) {
                    if ($m === $k || ($m === 'besuch' && !$besuch)) continue;
                    if ($m === 'besuch' ? !array_filter($besuch, static fn(string $z): bool => self::trifft($soll, $z) !== false) : self::trifft($soll, $lage[$m]) === false) continue 2;
                }
                $o[$k] = true;
            }
        }
        return array_keys($o);
    }

    /**
     * Angehakte Ziffern zum Übertragen, in der Reihenfolge der Karte; mehrfache stehen mehrfach da. Beim HZV-Patienten gehört ein Teil auf den Schein der KVB: Dann sind es
     * zwei Gruppen. Das Wegegeld der GOÄ hat keine Ziffer und steht unter „dazu“. @return array{gruppen:list<array{titel:string, ziffern:list<string>}>, dazu:string}
     */
    public static function uebertragen(array $v): array {
        $g = []; $dazu = '';
        foreach ($v['zeilen'] as $z) {
            if (!$z['an'] || $z['ziffer'] === '') continue;
            if ($z['ziffer'] === 'Wegegeld') { $dazu = 'Wegegeld ' . number_format($z['cent'] / 100, 2, ',', '.') . ' €'; continue; }
            $t = str_starts_with($v['system'], 'hzv-') ? ($z['kvb'] ? 'KVB' : 'HZV') : '';
            $g[$t] = [...($g[$t] ?? []), ...array_fill(0, max(1, (int)$z['mal']), $z['anzeige']), ...$z['mit']];
        }
        ksort($g); $o = [];          // zuerst der Vertrag, dann die KVB
        foreach ($g as $t => $l) $o[] = ['titel' => count($g) > 1 || $t === 'KVB' ? $t : '', 'ziffern' => $l];
        return ['gruppen' => $o, 'dazu' => $dazu];
    }

    /** Dasselbe als ein Text, z. B. „1410 4402 | KVB 37102H“: zum Anzeigen und um zu merken, was eingetragen wurde. */
    public static function text(array $v): string {
        $u = self::uebertragen($v);
        $t = array_map(static fn(array $g): string => trim(($g['titel'] === 'KVB' ? 'KVB ' : '') . implode(' ', $g['ziffern'])), $u['gruppen']);
        return implode(' | ', $u['dazu'] !== '' ? [...$t, $u['dazu']] : $t);
    }

    /** Aufbau prüfen: Ein unbekannter Schlüssel oder ein unbekanntes Merkmal ist ein Fehler, damit ein Tippfehler nie eine Bedingung verschluckt. */
    public static function pruefen(mixed $d): array {
        $fehler = static fn(string $t): \UnexpectedValueException => new \UnexpectedValueException('Regeln für Ziffern: ' . $t);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_array($d['regeln'] ?? null) || !is_array($d['quellen'] ?? null) || !is_array($d['nie'] ?? null) || !is_array($d['wege'] ?? null)) throw $fehler('unbekannter Aufbau.');
        $text = static fn(array $r, string $k): bool => !array_key_exists($k, $r) || (is_string($r[$k]) && $r[$k] !== '');
        foreach ($d['regeln'] as $i => &$r) {
            $wo = 'Regel ' . ($i + 1) . ' (' . (is_array($r) ? json_encode($r['system'] ?? '') . ' ' . ($r['ziffer'] ?? '') : '?') . '): ';
            if (!is_array($r) || array_diff(array_keys($r), self::SCHLUESSEL)) throw $fehler($wo . 'unbekannter Schlüssel ' . implode(', ', array_diff(array_keys((array)$r), self::SCHLUESSEL)));
            $r['system'] = ($r['system'] ?? '') === 'alle' ? self::SYSTEME : (array)($r['system'] ?? []);
            if (!$r['system'] || array_diff($r['system'], self::SYSTEME)) throw $fehler($wo . 'unbekanntes System');
            if (array_key_exists('land', $r) && !in_array($r['land'], self::LAENDER, true)) throw $fehler($wo . 'unbekanntes Land');
            $r += ['ziffer' => '', 'art' => '', 'gruppe' => '', 'rang' => 50, 'vor' => false, 'grund' => ''];
            if (!in_array($r['art'], ['', 'quartal', 'hinweis', 'warum'], true)) throw $fehler($wo . 'unbekannte Art');
            foreach (['name', 'quelle', 'strittig', 'unklar', 'warum', 'hinweis', 'nacht', 'wahlweg', 'ueber', 'knopf'] as $k) if (!$text($r, $k)) throw $fehler($wo . "$k ist leer");
            if (($r['name'] ?? '') === '' || ($r['quelle'] ?? '') === '' || !is_array($r['wenn'] ?? null)) throw $fehler($wo . 'Name, Bedingung oder Quelle fehlt');
            foreach (explode(';', $r['quelle']) as $q) if (!isset($d['quellen'][explode(' ', trim($q))[0]])) throw $fehler($wo . 'unbekannte Quelle ' . $q);
            foreach ($r['wenn'] as $k => $v) {
                if (!array_key_exists($k, Ziffernlage::LEER)) throw $fehler($wo . "unbekanntes Merkmal $k");
                if (is_array($v) && !array_is_list($v) && (array_diff(array_keys($v), ['min', 'max', 'nicht', 'fehlt']) || (isset($v['nicht']) || isset($v['fehlt'])) && count($v) > 1)) throw $fehler($wo . "unbekannte Bedingung bei $k");
            }
            foreach (['je', 'mal', 'braucht'] as $k) if (isset($r[$k]) && (!is_array($r[$k]) || array_diff(array_keys($r[$k]), ['je' => self::ZEITRAUM, 'mal' => ['aus', 'je', 'max', 'angefangen'], 'braucht' => ['ziffern', 'von', 'bis']][$k]))) throw $fehler($wo . "unbekannte Angabe in $k");
            foreach (['nicht', 'nicht_tag', 'nicht_quartal', 'nicht_vorquartal', 'nicht_jahr4', 'zaehlt', 'mit', 'ersetzt', 'ersatz'] as $k) if (isset($r[$k]) && (!is_array($r[$k]) || array_filter($r[$k], static fn($z): bool => !is_string($z)))) throw $fehler($wo . "$k ist keine Liste von Ziffern");
            if (isset($r['faktor']) && !in_array($r['faktor'], self::FAKTOREN, true)) throw $fehler($wo . 'unbekannter Faktor');
            if (isset($r['wahlweg']) && !isset($d['wege'][$r['wahlweg']])) throw $fehler($wo . 'unbekannter Weg');
            if (is_array($r['cent'] ?? null) && !isset($r['cent']['tag']) && array_diff($r['system'], array_keys($r['cent']))) throw $fehler($wo . 'Betrag fehlt für ein System');
            if ($r['vor'] && (isset($r['strittig']) || isset($r['unklar']))) throw $fehler($wo . 'Strittiges ist nie vorgewählt');
            if (isset($d['nie'][self::kern($r['ziffer'], true)]) && in_array('ebm', $r['system'], true) && $r['art'] !== 'warum') throw $fehler($wo . 'steht auf der Liste „nie“');
        }
        unset($r);
        return $d;
    }

    /** Ziffer ohne den Buchstaben, den nur die Uhrzeit (N) oder die KVB bei HZV-Patienten (H) anhängt: So gelten Ausschlüsse für 37102 und 37102H gleich. */
    public static function kern(string $z, bool $kvb): string { return $kvb ? (string)preg_replace('/^(\d{5})[HN]$/D', '$1', $z) : $z; }

    // ---- Bedingungen ----------------------------------------------------------------------------------------------------------

    /** Gilt die Bedingung? null = die Angabe fehlt. */
    private static function trifft(mixed $soll, mixed $ist): ?bool {
        $regel = is_array($soll) && !array_is_list($soll) ? $soll : null;
        if (isset($regel['fehlt'])) return $ist === null;
        if (isset($regel['nicht'])) return $ist === null || !self::trifft($regel['nicht'], $ist);
        if ($ist === null) return null;
        if ($regel !== null) return is_numeric($ist) && (!isset($regel['min']) || $ist >= $regel['min']) && (!isset($regel['max']) || $ist <= $regel['max']);
        return is_array($soll) ? in_array($ist, $soll, true) : $ist === $soll;
    }

    /** @param ?list<string> $besuch mögliche Besuchsziffern; [] = keine, null = noch offen @return array{?bool, list<string>} Ergebnis und fehlende Angaben */
    private static function passt(array $r, array $lage, ?array $besuch): array {
        $offen = [];
        foreach ($r['wenn'] as $k => $soll) {
            if ($k === 'besuch') {
                $je = $besuch === null ? [null] : ($besuch === [] ? [false] : array_map(static fn(string $z): ?bool => self::trifft($soll, $z), $besuch));
                $ja = array_filter($je, static fn(?bool $x): bool => $x !== $je[0]) ? null : $je[0];
            } else $ja = self::trifft($soll, $lage[$k]);
            if ($ja === false) return [false, []];
            if ($ja === null) $offen[] = $k;
        }
        return [$offen ? null : true, $offen];
    }

    // ---- Zeiträume ------------------------------------------------------------------------------------------------------------

    /** Fortlaufende Nummer des Quartals. */
    public static function quartal(string $tag): int { return (int)substr($tag, 0, 4) * 4 + intdiv((int)substr($tag, 5, 2) - 1, 3); }

    /** Liegt der Tag eines Merkers im Zeitraum um den Besuchstag? jahr4 = Krankheitsfall: dieses und die drei vorigen Quartale; halbjahr = die letzten sechs Monate; monat = der letzte Monat
     * (Behandlungsfall der GOÄ: ein Monat ab der ersten Inanspruchnahme, nicht der Kalendermonat). */
    private static function imZeitraum(string $art, string $tag, string $merker): bool {
        return match ($art) {
            'tag' => $merker === $tag, 'monat' => $merker <= $tag && $merker > (new \DateTimeImmutable($tag))->modify('-1 month')->format('Y-m-d'), 'kalenderjahr' => substr($merker, 0, 4) === substr($tag, 0, 4),
            'quartal' => self::quartal($merker) === self::quartal($tag), 'vorquartal' => self::quartal($merker) === self::quartal($tag) - 1,
            'jahr4' => ($n = self::quartal($tag) - self::quartal($merker)) >= 0 && $n <= 3,
            'halbjahr' => $merker <= $tag && $merker > (new \DateTimeImmutable($tag))->modify('-6 months')->format('Y-m-d'),
            default => false,
        };
    }

    // ---- Vorschlag ------------------------------------------------------------------------------------------------------------

    /**
     * @param array $lage Ziffernlage::rechnen() @param list<array{system:string, ziffer:string, tag:string, besuch:int, anzahl:int}> $merker was für den Patienten schon eingetragen ist
     * @param array{an?:array<string,int>, weg?:string} $wahl Haken der Person in der Reihenfolge der Klicks (Ziffer => 1|0) und gewählter Weg (koop|palliativ)
     * @return array{system:string, fehlt:array<string,string>, zeilen:list<array>, wege:list<array>, hinweise:list<string>, warum:list<array{ziffer:string, text:string}>, summe:array{punkte:int, cent:int}}
     */
    public static function vorschlag(array $lage, array $merker, array $satz, array $wahl = []): array {
        $lage += Ziffernlage::LEER;
        $o = ['system' => $lage['system'], 'fehlt' => [], 'zeilen' => [], 'wege' => [], 'hinweise' => [], 'warum' => [], 'summe' => ['punkte' => 0, 'cent' => 0]];
        if (!empty($satz['zu_alt'])) $o['hinweise'][] = 'Werte ab ' . Zeiten::lang($satz['gueltig_ab']) . '. Für diesen Tag sind sie nicht geprüft.';
        if ($lage['system'] === '') { $o['fehlt']['system'] = 'Versicherung und bei HZV der Vertrag'; return $o; }
        if (str_starts_with($lage['system'], 'hzv-') && !array_filter($satz['regeln'], static fn(array $r): bool => in_array($lage['system'], $r['system'], true) && !in_array('ebm', $r['system'], true))) {
            $o['hinweise'][] = self::LADEN;
            return $o;
        }
        if ($lage['system'] === 'ebm' && !array_filter($satz['regeln'], static fn(array $r): bool => isset($r['land']))) $o['hinweise'][] = self::ohneKv() ? self::OHNE_KV : self::LADEN;
        if ($lage['von'] === null) { $o['fehlt']['von'] = self::FRAGEN['von']; return $o; }
        $klicks = array_map('intval', $wahl['an'] ?? []);
        $regeln = array_values(array_filter($satz['regeln'], static fn(array $r): bool => in_array($lage['system'], $r['system'], true)));
        $vorn = static fn(array $r): int => ['besuch' => 0, 'weg' => 1][$r['gruppe']] ?? 2;
        usort($regeln, static fn(array $a, array $b): int => $vorn($a) <=> $vorn($b) ?: $a['rang'] <=> $b['rang']);
        $merker = array_values(array_filter($merker, static fn(array $m): bool => (int)$m['besuch'] === 0 || (int)$m['besuch'] !== (int)$lage['besuch_id']));
        $lage['merker'] = array_values(array_filter($merker, static fn(array $m): bool => $m['system'] === $lage['system']));
        $sperren = self::sperren($satz);

        // 1. Besuchsziffer
        $besuch = self::gruppe(array_filter($regeln, static fn(array $r): bool => $r['gruppe'] === 'besuch'), $lage, null, $o, $klicks);
        $da = array_filter($besuch['zeilen'], static fn(array $z): bool => $z['ziffer'] !== '');
        $sicher = array_values(array_filter($da, static fn(array $z): bool => $z['an']));
        $moeglich = $besuch['offen'] ? null : array_values(array_unique(array_column($sicher ?: $da, 'ziffer')));
        $lage['halb'] = $moeglich === ['51'];
        // 2. alles Übrige, Gruppe für Gruppe
        $rest = [];
        foreach ($regeln as $i => $r) if ($r['gruppe'] !== 'besuch') $rest[$r['gruppe'] === '' ? "#$i" : $r['gruppe']][] = $r;
        $zeilen = $besuch['zeilen'];
        foreach ($rest as $g) $zeilen = array_merge($zeilen, self::gruppe($g, $lage, $moeglich, $o, [])['zeilen']);
        // 3. was schon eingetragen ist
        $rest = $zeilen; $zeilen = [];
        foreach ($rest as $z) if (($z = self::mitMerkern($z, $merker, $lage, $sperren, $o)) !== null) $zeilen[] = $z;
        // 4. Ausschlüsse im selben Besuch und die beiden Wege im Quartal
        $wege = array_values(array_unique(array_filter(array_map(static fn(array $z): string => $z['stand'] === 'belegt' && !$z['gesperrt'] ? $z['wahlweg'] : '', $zeilen), 'strlen')));
        $weg = in_array($wahl['weg'] ?? '', $wege, true) ? $wahl['weg'] : '';
        if (count($wege) > 1 && $weg === '') {
            $je = [];
            foreach ($wege as $w) $je[$w] = self::ausschliessen(self::nurWeg($zeilen, $w), $sperren)[0];
            $gleich = array_values(array_filter($je[$wege[0]], static fn(array $z): bool => $z['wahlweg'] === '' && in_array($z['ziffer'], array_column($je[$wege[1]], 'ziffer'), true)));
            foreach ($wege as $w) {
                $eigen = array_values(array_filter($je[$w], static fn(array $z): bool => $z['stand'] === 'belegt' && $z['art'] === '' && !$z['gesperrt'] && !in_array($z['ziffer'], array_column($gleich, 'ziffer'), true) && ($z['an'] || $z['wahlweg'] === $w)));
                $o['wege'][] = ['id' => $w, 'zeilen' => $eigen, 'punkte' => array_sum(array_column($eigen, 'punkte')), 'sicher' => array_sum(array_column(array_filter($eigen, static fn(array $z): bool => $z['an']), 'punkte'))] + $satz['wege'][$w];
            }
            [$zeilen, $weg2] = self::ausschliessen($gleich, $sperren);
        } else {
            if ($weg !== '') {
                foreach ($zeilen as $z) if ($z['wahlweg'] !== '' && $z['wahlweg'] !== $weg) $o['warum'][] = ['ziffer' => $z['anzeige'], 'text' => 'Sie haben den anderen Weg gewählt: ' . $satz['wege'][$weg]['titel'] . '.'];
                $zeilen = self::nurWeg($zeilen, $weg);
                $o['hinweise'][] = $satz['wege'][$weg]['folge'];
            }
            [$zeilen, $weg2] = self::ausschliessen($zeilen, $sperren);
        }
        $o['warum'] = array_merge($o['warum'], $weg2);
        $beide = array_column(array_filter($zeilen, static fn(array $z): bool => $z['wahlweg'] !== '' && !$z['gesperrt']), 'anzeige', 'wahlweg');
        if (count($beide) > 1) $o['hinweise'][] = implode(' und ', $beide) . ' schließen sich im Quartal aus.';
        // 5. Haken der Person: Der jüngste Klick gewinnt, und es steht da, was dafür herausfiel
        foreach ($klicks as $ziffer => $an) foreach ($zeilen as $i => $z) if ($z['ziffer'] === (string)$ziffer) {
            if ($an) foreach ($zeilen as $j => $x) if ($i !== $j && $x['an'] && (($z['gruppe'] !== '' && $z['gruppe'] === $x['gruppe']) || self::schliesstAus($z, $x, $sperren, 'besuch'))) { $zeilen[$j]['an'] = false; $o['hinweise'][] = "{$x['anzeige']} entfernt: geht nicht neben {$z['anzeige']}."; }
            $zeilen[$i]['an'] = $an === 1;
        }
        foreach ($zeilen as $i => $z) $zeilen[$i]['mit'] = array_values(array_diff($z['mit'], $z['an'] ? array_column($zeilen, 'ziffer') : []));          // steht schon als eigene Zeile da
        foreach ($zeilen as $z) {
            if ($z['an']) { $o['summe']['punkte'] += $z['punkte']; $o['summe']['cent'] += $z['cent']; }
            if ($z['an'] && $z['hinweis'] !== '') $o['hinweise'][] = $z['anzeige'] . ': ' . $z['hinweis'];
        }
        $o['zeilen'] = $zeilen;
        $o['hinweise'] = array_values(array_unique($o['hinweise']));
        $o['warum'] = array_values(array_unique($o['warum'], SORT_REGULAR));
        return $o;
    }

    /**
     * Regeln einer Gruppe nach Rang: Die erste belegte gilt. Fehlt für eine höhere eine Angabe, wird gefragt und keine niedrigere vorgeschlagen. Strittiges und Unklares steht
     * ohne Haken daneben. @return array{zeilen:list<array>, offen:bool}
     */
    private static function gruppe(array $regeln, array $lage, ?array $besuch, array &$o, array $klicks): array {
        [$zeilen, $sieger, $offen] = [[], null, false];
        foreach ($regeln as $r) {
            [$ja, $fehlt] = self::passt($r, $lage, $besuch);
            $belegt = !isset($r['strittig']) && !isset($r['unklar']);
            if ($ja === false || isset($r['braucht']) && !self::vorhanden($r, $lage)) continue;
            if ($ja === null) {
                if (!$belegt || !$r['vor'] || !empty($r['offen']) || $sieger || in_array('besuch', $fehlt, true)) continue;
                foreach ($fehlt as $k) $o['fehlt'][$k] = self::FRAGEN[$k] ?? $k;
                $offen = true;
                if ($r['gruppe'] !== '') break;
                continue;
            }
            $grund = self::fuellen($r['grund'], $lage);
            if ($r['art'] === 'hinweis') { $o['hinweise'][] = $grund; continue; }
            if ($r['art'] === 'warum') { $o['warum'][] = ['ziffer' => $r['ziffer'], 'text' => $grund]; continue; }
            if (isset($r['ersatz']) && array_filter($zeilen, static fn(array $z): bool => $z['stand'] !== 'unklar' && in_array($z['ziffer'], $r['ersatz'], true))) continue;
            $n = 1;
            if (isset($r['mal'])) {
                $wert = $lage[$r['mal']['aus']];
                if ($wert === null) { $o['fehlt'][$r['mal']['aus']] = self::FRAGEN[$r['mal']['aus']] ?? $r['mal']['aus']; continue; }
                $n = min($r['mal']['max'], empty($r['mal']['angefangen']) ? intdiv((int)$wert, $r['mal']['je']) : (int)ceil($wert / $r['mal']['je']));
                if ($n < 1) { $o['warum'][] = ['ziffer' => $r['ziffer'], 'text' => "Erst ab vollen {$r['mal']['je']} Minuten."]; continue; }
            }
            $z = self::zeile($r, $lage, $n, $grund);
            if ($r['gruppe'] !== '' && $belegt && $sieger) {
                if (empty($r['wahl'])) { if ($r['ziffer'] !== $sieger) $o['warum'][] = ['ziffer' => $z['anzeige'], 'text' => $r['warum'] ?? "$sieger geht vor. Es gilt nur eine."]; continue; }
                $z['an'] = false;
            }
            if ($belegt && !$sieger && $r['gruppe'] !== '' && $r['ziffer'] !== '') $sieger = $r['ziffer'];
            $zeilen[] = $z;
        }
        // Hat jemand eine andere Ziffer dieser Gruppe angehakt, richtet sich alles Weitere danach
        foreach ($klicks as $ziffer => $an) if ($an && in_array((string)$ziffer, array_column($zeilen, 'ziffer'), true)) { $offen = false; foreach ($zeilen as $i => $z) $zeilen[$i]['an'] = $z['ziffer'] === (string)$ziffer; }
        return ['zeilen' => $zeilen, 'offen' => $offen];
    }

    private static function vorhanden(array $r, array $lage): bool {
        foreach ($lage['merker'] as $m) if (in_array($m['ziffer'], $r['braucht']['ziffern'], true) && ($n = self::quartal($lage['tag']) - self::quartal($m['tag'])) >= $r['braucht']['von'] && $n <= $r['braucht']['bis']) return true;
        return false;
    }

    private static function fuellen(string $t, array $lage): string {
        return strtr($t, ['{uhr}' => $lage['uhr'], '{wann}' => $lage['wann'], '{km}' => $lage['km'] === null ? 'Zone von Hand' : Entfernung::km($lage['km'] * 1000), '{anteil}' => $lage['anteil_n'] > 1 ? ', Anteil 1/' . $lage['anteil_n'] : '']);
    }

    private static function zeile(array $r, array $lage, int $n, string $grund): array {
        $kvb = $lage['system'] === 'ebm' || ($r['ueber'] ?? '') === 'kvb';
        $nachts = $lage['system'] === 'goae' ? $lage['goae_nacht'] : $lage['nacht_n'];
        $punkte = $r['punkte'] ?? 0;
        if (is_array($punkte)) { $p = 0; foreach ($punkte as [$bis, $wert]) if ($bis === null || ($lage['alter'] !== null && $lage['alter'] < $bis)) { $p = $wert; break; } $punkte = $lage['alter'] === null ? 0 : $p; }
        $cent = $r['cent'] ?? 0;
        if (is_array($cent)) $cent = isset($cent['tag']) ? $cent[$nachts ? 'nacht' : 'tag'] : $cent[$lage['system']];
        if (!empty($r['anteil']) && $lage['anteil_n'] > 1) $cent = (int)round($cent / $lage['anteil_n']);
        if ($lage['system'] === 'goae' && $punkte > 0) {
            $faktor = match ($r['faktor'] ?? 'einfach') { 'regel' => $lage['faktor'], 'technik' => $lage['faktor_technik'], 'zuschlag' => $lage['halb'] ?? false ? 0.5 : 1.0, default => 1.0 };
            $cent = self::gebuehr($punkte, $faktor);
        }
        return ['ziffer' => $r['ziffer'], 'anzeige' => $r['ziffer'] . ($nachts && isset($r['nacht']) ? $r['nacht'] : ''), 'mal' => $n, 'haeufig' => isset($r['mal']) ? $n : 1, 'name' => $r['name'], 'grund' => $grund, 'punkte' => $lage['system'] === 'goae' ? 0 : $punkte * $n, 'cent' => $cent * $n,
            'wert' => is_array($r['wert'] ?? null) ? $r['wert'][$nachts ? 'nacht' : 'tag'] : ($r['wert'] ?? ''), 'an' => $r['vor'] && $r['ziffer'] !== '', 'stand' => isset($r['strittig']) ? 'strittig' : (isset($r['unklar']) ? 'unklar' : 'belegt'),
            'frage' => $r['strittig'] ?? $r['unklar'] ?? '', 'gesperrt' => '', 'art' => $r['art'], 'gruppe' => $r['gruppe'], 'wahlweg' => $r['wahlweg'] ?? '', 'kvb' => $kvb, 'ueber' => $r['ueber'] ?? '', 'mit' => $r['mit'] ?? [], 'knopf' => $r['knopf'] ?? '',
            'hinweis' => $r['hinweis'] ?? '', 'quelle' => $r['quelle'], 'je' => $r['je'] ?? [], 'zaehlt' => $r['zaehlt'] ?? [], 'ersetzt' => $r['ersetzt'] ?? []];
    }

    /** Gebühr nach § 5 GOÄ in Cent: Punkte × Punktwert × Faktor, erst am Ende gerundet (wie in der Kasse). */
    public static function gebuehr(int $punkte, float $faktor): int { return intdiv($punkte * self::GOAE_PUNKT * (int)round($faktor * 10000) + 500000000, 1000000000); }

    private static function ebmPunkt(string $tag): int { $w = 0; foreach (self::EBM_PUNKT as $jahr => $p) if (!$w || $jahr <= (int)substr($tag, 0, 4)) $w = $p; return $w; }

    /** EBM-Punkte in Cent, am Besuchstag gerechnet; ein Richtwert, denn die KV rechnet mit ihrem Punktwert ab. */
    public static function ebmCent(int $punkte, string $tag): int { return intdiv($punkte * self::ebmPunkt($tag) + 5000, 10000); }

    /** „12,74 Cent“ */
    public static function ebmWert(string $tag): string { return number_format(self::ebmPunkt($tag) / 10000, 2, ',', '.') . ' Cent'; }

    // ---- Ausschlüsse ----------------------------------------------------------------------------------------------------------

    /** Alle Ausschlüsse in beide Richtungen: „kvb“ bzw. System → Ziffer → andere Ziffer → weitester Zeitraum. @return array<string,array<string,array<string,array<string,bool>>>> */
    private static function sperren(array $satz): array {
        $o = [];
        foreach ($satz['regeln'] as $r) foreach (['nicht' => 'besuch', 'nicht_tag' => 'tag', 'nicht_quartal' => 'quartal', 'nicht_vorquartal' => 'vorquartal', 'nicht_jahr4' => 'jahr4'] as $k => $zeit) foreach ($r[$k] ?? [] as $x) foreach ($r['system'] as $s) {
            $kvb = $s === 'ebm' || ($r['ueber'] ?? '') === 'kvb';
            [$a, $b] = [self::kern($r['ziffer'], $kvb), self::kern($x, $kvb)];
            $o[$kvb ? 'kvb' : $s][$a][$b][$zeit] = true;
            if ($zeit !== 'vorquartal') $o[$kvb ? 'kvb' : $s][$b][$a][$zeit] = true;
        }
        return $o;
    }

    private static function schliesstAus(array $z, array $x, array $sperren, string $wie): bool {
        if ($z['ziffer'] === '' || $x['ziffer'] === '') return false;
        // Auch die KVB-Ziffern eines HZV-Patienten stehen neben Ziffern seines Vertrags: Ein Ausschluss gilt nur innerhalb desselben Weges
        if ($z['kvb'] !== $x['kvb']) return false;
        $zeiten = $sperren[$z['kvb'] ? 'kvb' : $z['system'] ?? ''][self::kern($z['ziffer'], $z['kvb'])][self::kern($x['ziffer'], $x['kvb'])] ?? [];
        return $wie === 'besuch' ? (bool)array_diff_key($zeiten, ['vorquartal' => true]) : isset($zeiten[$wie]);
    }

    /** Was für den Patienten schon eingetragen ist: Häufigkeit und Ausschlüsse am Tag, im Quartal und im Krankheitsfall. Weich: Praxisherz kennt die echte Abrechnung nicht. */
    private static function mitMerkern(array $z, array $merker, array $lage, array $sperren, array &$o): ?array {
        $z['system'] = $lage['system'];
        if ($z['ziffer'] === '') return $z;
        $meins = static fn(array $m): bool => $z['kvb'] ? $m['system'] === 'ebm' : $m['system'] === $lage['system'];
        $merker = array_values(array_filter($merker, $meins));
        $k = self::kern($z['ziffer'], $z['kvb']);
        $text = '';
        foreach ($z['je'] as $zeit => $max) {
            $da = array_filter($merker, static fn(array $m): bool => in_array(self::kern($m['ziffer'], $z['kvb']), [$k, ...$z['zaehlt']], true) && self::imZeitraum($zeit, $lage['tag'], $m['tag']));
            if (array_sum(array_column($da, 'anzahl')) < $max) continue;
            $tage = array_column($da, 'tag'); sort($tage);
            $im = ['tag' => 'am Tag', 'monat' => 'in einem Monat', 'quartal' => 'im Quartal', 'halbjahr' => 'in sechs Monaten', 'kalenderjahr' => 'im Jahr', 'jahr4' => 'in vier Quartalen'][$zeit];
            $text = !array_filter($da, static fn(array $m): bool => $m['besuch'] > 0) ? 'Schon abgerechnet, von Hand vermerkt.' : ($max > 1 ? "Höchstzahl erreicht: $max-mal $im" : 'Schon eingetragen') . ', zuletzt am ' . Zeiten::lang(end($tage)) . '.';
            break;
        }
        if ($text === '') foreach ($merker as $m) {
            $x = self::kern($m['ziffer'], $z['kvb']);
            if (in_array($x, $z['ersetzt'], true)) { if (self::imZeitraum('quartal', $lage['tag'], $m['tag'])) $z['hinweis'] = trim("Ersetzt $x vom " . Zeiten::kurz($m['tag']) . ' ' . $z['hinweis']); continue; }
            $zeiten = array_keys($sperren[$z['kvb'] ? 'kvb' : $lage['system']][$k][$x] ?? []);
            // Ein zweiter Besuch am selben Tag ist erlaubt; was sonst nur in derselben Sitzung ausschließt, bleibt am selben Tag ohne Haken
            foreach ($zeiten as $zeit) if ($zeit === 'besuch' ? $m['tag'] === $lage['tag'] && !in_array($z['gruppe'], ['besuch', 'weg', 'unzeit', 'zuschlag'], true) : self::imZeitraum($zeit, $lage['tag'], $m['tag'])) { $text = "Geht nicht neben $x, " . ($m['besuch'] > 0 ? 'eingetragen am ' . Zeiten::lang($m['tag']) : 'von Hand vermerkt') . '.'; break 2; }
        }
        if ($text === '') return $z;
        if ($z['wahlweg'] !== '' || $z['art'] === 'quartal') { $o['warum'][] = ['ziffer' => $z['anzeige'], 'text' => $text]; return null; }
        return ['gesperrt' => $text, 'an' => false] + $z;
    }

    /** Zeilen eines Weges und alle, die zu keinem gehören. */
    private static function nurWeg(array $zeilen, string $weg): array { return array_values(array_filter($zeilen, static fn(array $z): bool => $z['wahlweg'] === '' || $z['wahlweg'] === $weg)); }

    /** Im selben Besuch hart: Was neben einer angehakten Ziffer nicht geht, fällt heraus und steht mit dem Grund unter „Warum nicht?“. @return array{list<array>, list<array>} */
    private static function ausschliessen(array $zeilen, array $sperren): array {
        [$fest, $warum] = [[], []];
        foreach ($zeilen as $z) if ($z['an']) {
            foreach ($fest as $x) if (self::schliesstAus($z, $x, $sperren, 'besuch')) { $warum[] = ['ziffer' => $z['anzeige'], 'text' => "Geht nicht neben {$x['anzeige']}."]; continue 2; }
            $fest[] = $z;
        }
        $o = [];
        foreach ($zeilen as $z) {
            if ($z['an']) { if (in_array($z, $fest, true)) $o[] = $z; continue; }
            if ($z['gruppe'] !== 'besuch') foreach ($fest as $x) if (($z['gruppe'] === '' || $z['gruppe'] !== $x['gruppe']) && self::schliesstAus($z, $x, $sperren, 'besuch')) { $warum[] = ['ziffer' => $z['anzeige'], 'text' => "Geht nicht neben {$x['anzeige']}."]; continue 2; }
            $o[] = $z;
        }
        return [$o, $warum];
    }

    /** Warum eine Ziffer grundsätzlich nie vorgeschlagen wird; '' = steht nicht auf der Liste. */
    public static function nie(string $ziffer, array $satz): string { return $satz['nie'][self::kern($ziffer, true)] ?? ''; }
}
