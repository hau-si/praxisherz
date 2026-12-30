<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Mehrere Fragebögen in einer Einladung (ein Link, ein QR-Code): Der Praxisserver setzt die Bögen zu einem Sammelbogen zusammen, den der
 * Briefkasten wie einen gewöhnlichen Bogen behandelt (kein Update des Briefkastens nötig). Vor jedem Teil steht ein Hinweis mit dessen
 * Titel. Kennungen, die in mehreren Teilen vorkommen, bekommen im Sammelbogen eine neue; die Zuordnung steht in „teile“. Nach dem Eingang
 * teilt aufteilen() die Antworten wieder je Bogen auf – danach ist jeder Teil eine eigene ausgefüllte Einladung (Ansicht, PDF, Akte wie bisher).
 */
final class Sammelbogen {
    /**
     * @param list<array{bogen_id:int, titel:string, bogen:array}> $teile Bögen schon für den Patienten ausgewählt (Boegen::fuerPatient)
     * @return array{bogen:array, teile:list<array{bogen_id:int, titel:string, bogen:array, ids:array<string,string>}>}
     */
    public static function bauen(array $teile): array {
        $benutzt = [];
        $frei = static function (string $wunsch) use (&$benutzt): string {
            $id = $wunsch;
            while (isset($benutzt[$id]) || !preg_match('/^[a-z][a-z0-9]{0,11}$/D', $id)) $id = 's' . bin2hex(random_bytes(4));
            $benutzt[$id] = true;
            return $id;
        };
        // Sprachen: nur die, die jeder Teil hat (sonst stünde ein Teil auf Deutsch zwischen übersetzten).
        $sprachen = null;
        foreach ($teile as $t) {
            $hier = array_keys($t['bogen']['sprachen'] ?? []);
            $sprachen = $sprachen === null ? $hier : array_values(array_intersect($sprachen, $hier));
        }
        $bausteine = [];
        $sp = [];
        foreach ($sprachen ?? [] as $code) $sp[$code] = ['titel' => '', 'einleitung' => '', 'bausteine' => []];
        $aus = [];
        $versfrage = '';
        $kontakt = [];      // Telefonnummer und E-Mail: nur im ersten Bogen gefragt, die Antwort gilt für alle
        foreach ($teile as $n => $t) {
            $map = [];
            $doppelt = [];
            foreach ($t['bogen']['bausteine'] as $b) {
                // Frage nach der Versicherung (Wege): der Patient beantwortet sie nur einmal, die Antwort gilt für alle Bögen.
                if (($b['versfrage'] ?? false) && $versfrage !== '') { $map[$b['id']] = $versfrage; $doppelt[$b['id']] = true; continue; }
                $art = Kontaktseite::kontaktfrage($b);
                if ($art !== '' && isset($kontakt[$art])) {
                    $map[$b['id']] = $kontakt[$art];
                    $doppelt[$b['id']] = true;
                    if (!empty($b['pflicht'])) foreach ($bausteine as &$x) if ($x['id'] === $kontakt[$art]) $x['pflicht'] = true;
                    unset($x);
                    continue;
                }
                $map[$b['id']] = $frei($b['id']);
                if ($art !== '') $kontakt[$art] = $map[$b['id']];
                if ($b['versfrage'] ?? false) $versfrage = $map[$b['id']];
            }
            $trenner = $frei('teil' . ($n + 1));
            $bausteine[] = ['id' => $trenner, 'typ' => 'info', 'frage' => $t['titel'], 'text' => (string)($t['bogen']['einleitung'] ?? '')];
            foreach ($t['bogen']['bausteine'] as $b) {
                if (isset($doppelt[$b['id']])) continue;
                $b['id'] = $map[$b['id']];
                foreach (['wenn', 'und'] as $w) if (isset($b[$w]['id'])) $b[$w]['id'] = $map[$b[$w]['id']] ?? $b[$w]['id'];
                if (isset($b['zu'])) $b['zu'] = $map[$b['zu']] ?? $b['zu'];
                if (isset($b['felder'])) $b['felder'] = array_values(array_map(static fn($f) => $map[$f] ?? $f, $b['felder']));
                foreach (Boegen::RECHENFELDER as $felder) foreach ($felder as $f) if (isset($b[$f]) && is_string($b[$f])) $b[$f] = $map[$b[$f]] ?? $b[$f];
                $bausteine[] = $b;
            }
            foreach (array_keys($sp) as $code) {
                $s = $t['bogen']['sprachen'][$code];
                $sp[$code]['bausteine'][$trenner] = ['frage' => (string)(($s['titel'] ?? '') !== '' ? $s['titel'] : $t['titel'])] + (($s['einleitung'] ?? '') !== '' ? ['text' => (string)$s['einleitung']] : []);
                foreach ($s['bausteine'] ?? [] as $alt => $x) if (isset($map[$alt])) $sp[$code]['bausteine'][$map[$alt]] = $x;
                $titel = (string)(($s['titel'] ?? '') !== '' ? $s['titel'] : $t['titel']);
                $sp[$code]['titel'] .= ($sp[$code]['titel'] === '' ? '' : ' · ') . $titel;
            }
            $aus[] = ['bogen_id' => (int)$t['bogen_id'], 'titel' => (string)$t['titel'], 'bogen' => $t['bogen'], 'ids' => array_flip($map)];
        }
        foreach (array_keys($sp) as $code) $sp[$code]['titel'] = self::kurz($sp[$code]['titel'], count($teile));
        $du = $teile && !array_filter($teile, static fn($t) => ($t['bogen']['anrede'] ?? '') !== 'du');      // nur, wenn alle Teile duzen
        return ['bogen' => ($du ? ['anrede' => 'du'] : []) + ['einleitung' => '', 'bausteine' => $bausteine, 'wertung' => ['aktiv' => false, 'stufen' => []], 'kuerzel' => 'FB', 'akte' => false, 'sprachen' => $sp],
            'teile' => $aus];
    }

    /** Titel der Einladung aus den Titeln der Teile (höchstens 120 Zeichen, so viel nimmt der Briefkasten). */
    public static function titel(array $titel): string {
        return self::kurz(implode(' · ', $titel), count($titel));
    }

    private static function kurz(string $t, int $anzahl): string {
        return mb_strlen($t) <= 120 ? $t : $anzahl . ' Fragebögen';
    }

    /**
     * Antworten (schon gegen den Sammelbogen geprüft) je Teil mit den ursprünglichen Kennungen.
     * @return list<array{bogen_id:int, titel:string, bogen:array, inhalt:array}>
     */
    public static function aufteilen(array $teile, array $inhalt): array {
        $o = [];
        foreach ($teile as $t) {
            $hier = ['antworten' => []] + $inhalt;
            $hier['antworten'] = [];
            unset($hier['unklar'], $hier['bestaetigt'], $hier['ueberholt'], $hier['ungeprueft'], $hier['stift']);
            foreach ($t['ids'] as $neu => $alt) {
                if (array_key_exists($neu, $inhalt['antworten'] ?? [])) $hier['antworten'][$alt] = $inhalt['antworten'][$neu];
                if (isset($inhalt['stift'][$neu])) $hier['stift'][$alt] = $inhalt['stift'][$neu];
                if (isset($inhalt['unklar'][$neu])) $hier['unklar'][$alt] = $inhalt['unklar'][$neu];
                if (in_array($neu, $inhalt['bestaetigt'] ?? [], true)) $hier['bestaetigt'][] = $alt;
                if (isset($inhalt['ueberholt'][$neu])) $hier['ueberholt'][$alt] = $inhalt['ueberholt'][$neu];
                if (in_array($neu, $inhalt['ungeprueft'] ?? [], true)) $hier['ungeprueft'][] = $alt;
            }
            $hier['sprache'] = isset($t['bogen']['sprachen'][$inhalt['sprache'] ?? 'de']) ? $inhalt['sprache'] : 'de';
            $o[] = ['bogen_id' => (int)$t['bogen_id'], 'titel' => (string)$t['titel'], 'bogen' => $t['bogen'], 'inhalt' => $hier];
        }
        return $o;
    }
}
