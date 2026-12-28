<?php
declare(strict_types=1);

namespace PraxisherzFragebogen;

/**
 * Fragebögen und Scores von der KI entwerfen lassen (Assistent der Basis, PraxisherzKiEntwurf; Wahl des Nutzers 19.12.2026: Entwurf B).
 * An die KI geht nur die Beschreibung der Anwender. Was zurückkommt, läuft durch dieselbe Prüfung wie ein Import und wird ausgeschaltet
 * gespeichert; Scores tragen den Hinweis „ohne Gewähr“.
 */
final class KiEntwurf {
    public const BOGEN_TYPEN = ['info', 'janein', 'auswahl', 'mehrfach', 'skala', 'text', 'textlang', 'datum', 'zahl'];
    public const SCORE_HINWEIS = 'Von der KI entworfen – ohne Gewähr. Vor dem Einschalten Fragen, Punktwerte, Formeln und Grenzen mit der Originalarbeit bzw. der aktuellen Leitlinie vergleichen.';

    public const BOGEN = <<<'TXT'
Du entwirfst einen Fragebogen für Patienten einer Arztpraxis in Deutschland. Sprache: Deutsch, Sie-Form, kurze verständliche Fragen ohne Fachwörter.
Antworte nur mit einem JSON-Objekt, ohne Erklärung:
{"titel": "höchstens 60 Zeichen", "kurz": "ein Satz, wofür der Bogen ist, höchstens 100 Zeichen", "einleitung": "ein bis zwei Sätze an den Patienten",
 "bausteine": [ … ]}
Jeder Baustein ist ein Objekt mit "typ" und "frage" (höchstens 200 Zeichen), dazu freiwillig "hilfe" (kurzer Hinweis) und "pflicht" (true/false):
- "janein": Ja/Nein-Frage
- "auswahl": genau eine Antwort; "optionen": ["…", "…"] (2 bis 10)
- "mehrfach": mehrere Antworten; "optionen": ["…", …] (1 bis 12)
- "skala": Zahl auf einer Skala; "min", "max" (zwischen 0 und 10), "links", "rechts" (Beschriftung der Enden)
- "text": kurze freie Antwort; "textlang": längere freie Antwort
- "datum": ein Datum; "zahl": eine Zahl mit freiwillig "einheit", "min", "max"
- "info": nur ein Hinweistext für den Patienten, in "text"; "frage" ist dann die Überschrift
Regeln: höchstens 30 Bausteine. Frage nicht nach Name, Geburtsdatum, Anschrift oder Versichertennummer – die kennt die Praxis. Keine Diagnosen
stellen, keine Behandlungsempfehlungen. Keine geschützten Fragebögen im Wortlaut wiedergeben; formuliere eigene Fragen. Keine Unterschrift.
TXT;

    public const SCORE = <<<'TXT'
Du entwirfst einen medizinischen Score (Rechner) für eine Arztpraxis in Deutschland. Sprache: Deutsch. Antworte nur mit einem JSON-Objekt, ohne Erklärung:
{"titel": "≤60 Zeichen", "kurz": "wofür, ≤100 Zeichen", "hinweis": "Grenzen und Einordnung, ≤600 Zeichen", "quelle": "Originalarbeit, wenn sicher bekannt, sonst leer",
 "kategorien": ["Fachgebiet"], "felder": [ … ], "ergebnisse": [ … ], "ausgabe": "{{titel}} vom {{datum}}: {{ergebnis}} – {{stufe}}\n{{angaben}}"}
Felder (1 bis 40), jedes mit "id" (Kleinbuchstaben, Ziffern, Unterstrich; beginnt mit Buchstabe; ≤20 Zeichen), "typ", "frage":
- "janein": "punkte" (bei Ja), "punkte_nein" (bei Nein, meist 0)
- "auswahl" oder "mehrfach": "optionen": [{"text": "…", "punkte": Zahl}, …] (mindestens 2)
- "zahl": "einheit", "min", "max"
Nicht als id erlaubt: alter, weiblich, maennlich, summe, wenn, min, max, runden, aufrunden, abrunden, abs, wurzel, ln, log10, exp, und, oder, nicht, titel,
datum, ergebnis, stufe, angaben, geschlecht, patient. Alter und Geschlecht nicht abfragen – sie stehen als alter, weiblich, maennlich bereit.
Ergebnisse (1 bis 4), jedes mit "id", "titel", "formel", "einheit", "stellen" (0 bis 3 Nachkommastellen) und
"stufen": [{"ab": Zahl, "text": "Bedeutung ab diesem Wert", "art": "ok"|"warn"|"err"|""}] aufsteigend nach "ab".
Formelsprache: Namen sind die ids der Felder (janein/auswahl/mehrfach = ihre Punkte, zahl = die Zahl), ids früherer Ergebnisse, alter, weiblich,
maennlich und summe (= Punkte aller Ja/Nein- und Auswahlfelder). Rechenzeichen + - * / ^ und Klammern. Vergleiche < <= > >= = <> ergeben 1 oder 0;
verknüpfen mit und, oder, nicht. Funktionen: wenn(bedingung; dann; sonst), min(a; b), max(a; b), runden(x; stellen), aufrunden(x), abrunden(x), abs(x),
wurzel(x), ln(x), log10(x), exp(x). Argumente IMMER mit Semikolon trennen, nie mit Komma. Dezimalzahlen mit Komma oder Punkt (0,5).
Beispiele: "summe"   "summe + wenn(alter >= 75; 2; wenn(alter >= 65; 1; 0)) + weiblich"   "gewicht / (groesse / 100) ^ 2"
Regeln: Nur Punktwerte und Grenzen verwenden, deren du dir sicher bist; sonst im "hinweis" sagen, was zu prüfen ist. Keine geschützten Fragebögen im
Wortlaut wiedergeben, Fragen in eigenen Stichworten. Kein Verfasser.
TXT;

    private static function wort(mixed $w, int $max): string {
        return is_string($w) || is_int($w) || is_float($w) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$w)), 0, $max) : '';
    }

    /** Antwort der KI für einen Fragebogen prüfen: ['titel', 'vorschau', 'entwurf' => ['titel', 'kurz', 'daten']]. */
    public static function bogen(array $j): array {
        // Schon geprüfter Entwurf (Übernehmen, Nachbessern): daten liegt vor.
        if (is_array($j['daten'] ?? null)) { $daten = $j['daten']; }
        else {
            $bausteine = [];
            foreach (array_slice(array_values(array_filter((array)($j['bausteine'] ?? []), 'is_array')), 0, 40) as $b) {
                $typ = (string)($b['typ'] ?? '');
                if (!in_array($typ, self::BOGEN_TYPEN, true)) continue;
                $n = ['typ' => $typ, 'frage' => self::wort($b['frage'] ?? '', 300), 'hilfe' => self::wort($b['hilfe'] ?? '', 300), 'pflicht' => !empty($b['pflicht'])];
                if ($typ === 'info') $n['text'] = is_string($b['text'] ?? null) ? mb_substr(trim($b['text']), 0, 6000) : '';
                if ($typ === 'auswahl' || $typ === 'mehrfach') {
                    $n['optionen'] = [];
                    foreach (array_slice(array_values((array)($b['optionen'] ?? [])), 0, 30) as $o) {
                        $t = self::wort(is_array($o) ? ($o['text'] ?? '') : $o, 120);
                        if ($t !== '') $n['optionen'][] = ['text' => $t, 'punkte' => is_array($o) && is_numeric($o['punkte'] ?? null) ? max(-99, min(99, (int)$o['punkte'])) : 0];
                    }
                }
                if ($typ === 'skala') { $n += ['min' => (int)($b['min'] ?? 0), 'max' => (int)($b['max'] ?? 5), 'links' => self::wort($b['links'] ?? '', 80), 'rechts' => self::wort($b['rechts'] ?? '', 80)]; }
                if ($typ === 'zahl') {
                    $n['einheit'] = self::wort($b['einheit'] ?? '', 20);
                    foreach (['min', 'max'] as $g) if (is_numeric($b[$g] ?? null)) $n[$g] = $b[$g] + 0;
                }
                $bausteine[] = $n;
            }
            $daten = ['einleitung' => is_string($j['einleitung'] ?? null) ? mb_substr(trim($j['einleitung']), 0, 3000) : '', 'bausteine' => $bausteine];
        }
        $titel = self::wort($j['titel'] ?? '', 80); $kurz = self::wort($j['kurz'] ?? '', 120);
        if ($titel === '') throw new \InvalidArgumentException('Der Titel fehlt.');
        $daten = Boegen::pruefen($daten);
        $namen = Boegen::TYPEN;
        $vorschau = [];
        foreach ($daten['bausteine'] as $b) {
            $klein = (string)($namen[$b['typ']] ?? $b['typ']);
            if (!empty($b['optionen'])) $klein .= ': ' . implode(' / ', array_map(static fn(array $o): string => (string)$o['text'], $b['optionen']));
            if ($b['typ'] === 'skala') $klein .= ' ' . $b['min'] . '–' . $b['max'];
            $vorschau[] = [(string)($b['frage'] !== '' ? $b['frage'] : mb_substr((string)($b['text'] ?? ''), 0, 120)), $klein . (!empty($b['pflicht']) ? ' · Pflicht' : '')];
        }
        return ['titel' => $titel, 'vorschau' => $vorschau, 'entwurf' => ['titel' => $titel, 'kurz' => $kurz, 'daten' => $daten]];
    }

    public static function bogenSpeichern(array $e, string $wer): int {
        return Boegen::speichern(0, (string)$e['titel'], (string)$e['kurz'], false, (array)$e['daten'], $wer);
    }

    /** Antwort der KI für einen Score prüfen: ['titel', 'vorschau', 'entwurf' => ['titel', 'kurz', 'daten']]. */
    public static function score(array $j): array {
        $d = is_array($j['daten'] ?? null) ? $j['daten'] : $j;
        $titel = self::wort($j['titel'] ?? '', 80); $kurz = self::wort($j['kurz'] ?? '', 120);
        if ($titel === '') throw new \InvalidArgumentException('Der Titel fehlt.');
        $d['verfasser'] = '';
        $hinweis = is_string($d['hinweis'] ?? null) ? trim($d['hinweis']) : '';
        if (!str_contains($hinweis, self::SCORE_HINWEIS)) $hinweis = mb_substr($hinweis, 0, 1400 - mb_strlen(self::SCORE_HINWEIS)) . ($hinweis !== '' ? "\n" : '') . self::SCORE_HINWEIS;
        $d['hinweis'] = $hinweis;
        unset($d['titel'], $d['kurz']);
        $daten = Scores::pruefen($d);
        $vorschau = [];
        foreach ($daten['felder'] as $f) {
            $klein = match ($f['typ']) {
                'janein' => 'Ja = ' . self::zahl($f['punkte'] ?? 1) . ', Nein = ' . self::zahl($f['punkte_nein'] ?? 0),
                'zahl' => 'Zahl' . (($f['einheit'] ?? '') !== '' ? ' in ' . $f['einheit'] : ''),
                default => implode(' / ', array_map(static fn(array $o): string => $o['text'] . ' = ' . self::zahl($o['punkte']), (array)($f['optionen'] ?? []))),
            };
            $vorschau[] = [(string)$f['frage'], $klein];
        }
        foreach ($daten['ergebnisse'] as $r) {
            $stufen = implode(' · ', array_map(static fn(array $s): string => 'ab ' . self::zahl($s['ab']) . ': ' . $s['text'], (array)($r['stufen'] ?? [])));
            $vorschau[] = ['Ergebnis „' . $r['titel'] . '“ = ' . $r['formel'], $stufen];
        }
        return ['titel' => $titel, 'vorschau' => $vorschau, 'entwurf' => ['titel' => $titel, 'kurz' => $kurz, 'daten' => $daten]];
    }

    private static function zahl(mixed $z): string { return str_replace('.', ',', (string)(is_numeric($z) ? $z + 0 : 0)); }

    public static function scoreSpeichern(array $e, string $wer): int {
        return Scores::speichern(0, (string)$e['titel'], (string)$e['kurz'], false, (array)$e['daten'], $wer);
    }
}
