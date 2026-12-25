<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Hilfeseiten aus core/hilfe/<name>.md – die eine Quelle für die Seite „Hilfe“ im Programm (HilfeSeite), die Internetseite und die Textfassung
 * für KI-Agenten (scripts/hilfe-seite.py liest dieselben Bausteine über seite()). Immer nur die aktuelle Fassung: keine Versionen, kein Archiv.
 *
 * Kopf der Datei zwischen zwei Zeilen „---“ (je Zeile „schlüssel: wert“):
 *   titel, kurz (ein Satz), gruppe (Überschrift in der Übersicht), reihe (Zahl, Reihenfolge), suche (Suchwörter), programm (zugehörige Seite im
 *   Programm, z. B. /verwaltung/assistent), symbol (Name aus Symbole::ALLE), stand (Datum), dazu auf Wunsch:
 *   seiten: Seiten des Programms, deren „?“ neben dem Titel hierher führt, mit Leerzeichen getrennt; hinter # der Abschnitt dieser Hilfeseite, z. B.
 *     /kalender/ /kalender/ausfall#arzt-faellt-aus /verwaltung/zeiten?ansicht=aushang#aushang (siehe zurSeite(); „programm“ gilt von selbst mit)
 *   aufgaben: nein – die Abschnitte sind Teile einer langen Anleitung und stehen nicht einzeln in der Übersicht
 * Danach nur diese Auszeichnung, sonst nichts (kein HTML, es würde als Text erscheinen):
 *   ## Abschnitt {#kennung}          neue Karte und Eintrag der Inhaltsliste
 *   ### Überschrift                  Zwischenüberschrift
 *   #### Titel                       ein Schritt; alles bis zur nächsten Überschrift gehört dazu, die Nummer zählt von selbst
 *   ::: Weg A – Titel {#kennung}     aufklappbarer Weg bis zur Zeile „:::“; Schritte darin heißen A1, A2 …
 *   - Punkt    1. Punkt    - [ ] Punkt zum Abhaken
 *   | Spalte | Spalte |              Tabelle; die zweite Zeile (|---|---|) trennt die Kopfzeile ab
 *   ```bash … ```                   Kasten mit einem Befehl und Knopf „Kopieren“ (genau so, wie er dasteht)
 *   > Danach: Text                   Kasten; Danach (= „Das sehen Sie danach“), Tipp, Achtung, Klappt nicht
 *   ![Beschreibung](bild.png)        Bild aus core/public/assets/hilfe/, darunter auf Wunsch „Bildunterschrift“ hinter dem Namen: (bild.png "Text")
 * Im Text: **fett**, [[Knopf]] (Beschriftung eines Knopfs oder Felds), `Eingabe`, [Text](/pfad oder https://…).
 */
final class Hilfe {
    public const KASTEN = ['Danach' => 'danach', 'Tipp' => 'tipp', 'Achtung' => 'achtung', 'Klappt nicht' => 'fehler'];
    /** Überschriften der Kästen; dieselben Worte nutzt scripts/hilfe-seite.py. */
    public const KASTEN_TITEL = ['danach' => 'Das sehen Sie danach', 'tipp' => 'Tipp', 'achtung' => 'Achtung', 'fehler' => 'Klappt es nicht?'];
    private const NAME = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** Ordner der Hilfedateien (Tests setzen einen eigenen). */
    public static string $ordner = '';

    private static function ordner(): string { return self::$ordner !== '' ? self::$ordner : dirname(__DIR__) . '/hilfe'; }

    /**
     * Alle Hilfeseiten, geordnet nach „reihe“, dann Titel. Liest nur den Kopf jeder Datei: Die Liste steht auch im Suchindex jeder Seite.
     * @return array<string,array{titel:string,kurz:string,gruppe:string,reihe:int,suche:string,programm:string,symbol:string,stand:string,seiten:string,aufgaben:bool}>
     */
    public static function liste(): array {
        static $merk = [];      // „?“ und Suchindex brauchen dieselbe Liste auf jeder Seite
        if (isset($merk[self::ordner()])) return $merk[self::ordner()];
        $out = [];
        foreach (glob(self::ordner() . '/*.md') ?: [] as $datei) {
            $name = basename($datei, '.md');
            if (!preg_match(self::NAME, $name) || $name === 'arbeitsplatz') continue;   // /hilfe/arbeitsplatz ist eine eigene Seite des Programms
            $kopf = self::kopf((string)@file_get_contents($datei, false, null, 0, 4096));
            if ($kopf !== null) $out[$name] = $kopf;
        }
        uasort($out, static fn(array $a, array $b): int => $a['reihe'] <=> $b['reihe'] ?: strcoll($a['titel'], $b['titel']));
        return $merk[self::ordner()] = $out;
    }

    /**
     * Hilfe zu einer Seite des Programms (Ziel des „?“ neben dem Titel): Es gilt der genaueste Eintrag aus „seiten“ und „programm“. Ein Eintrag passt
     * auch auf die Seiten darunter (/kalender/ → /kalender/woche); steht eine Abfrage dabei, muss sie vorkommen. '/' ist nur die Startseite.
     * Ohne passenden Eintrag die Übersicht.
     */
    public static function zurSeite(string $adresse): string {
        [$pfad, $frage] = self::adresse($adresse);
        $gut = [-1, '/hilfe'];
        foreach (self::liste() as $name => $k) {
            foreach (array_filter([...explode(' ', $k['seiten']), strtok($k['programm'], '#') ?: '']) as $eintrag) {
                [$seite, $anker] = explode('#', $eintrag, 2) + [1 => ''];
                [$p, $f] = self::adresse($seite);
                if ($pfad !== $p && ($p === '' || !str_starts_with($pfad, $p . '/'))) continue;
                if (array_diff_assoc($f, $frage) !== []) continue;
                $wert = 100 * strlen($p) + count($f);
                if ($wert > $gut[0]) $gut = [$wert, '/hilfe/' . $name . ($anker !== '' ? '#' . $anker : '')];
            }
        }
        return $gut[1];
    }

    /** @return array{0:string,1:array<string,string>} Pfad ohne Schrägstrich am Ende und die Abfrage */
    private static function adresse(string $a): array {
        [$pfad, $frage] = explode('?', $a, 2) + [1 => ''];
        parse_str($frage, $f);
        return [rtrim($pfad, '/'), array_filter($f, is_string(...))];
    }

    /** @return array<string,mixed>|null null = kein Kopf oder kein Titel */
    private static function kopf(string $text): ?array {
        if (!preg_match('/^---\n(.*?)\n---(?:\n|$)/s', str_replace("\r\n", "\n", $text), $m)) return null;
        $k = [];
        foreach (explode("\n", $m[1]) as $z) if (preg_match('/^([a-z]+): *(.*)$/D', $z, $f)) $k[$f[1]] = trim($f[2]);
        if (($k['titel'] ?? '') === '') return null;
        $programm = $k['programm'] ?? '';
        return ['titel' => $k['titel'], 'kurz' => $k['kurz'] ?? '', 'gruppe' => $k['gruppe'] ?? 'Weitere Themen', 'reihe' => (int)($k['reihe'] ?? 1000), 'suche' => $k['suche'] ?? '',
            'programm' => self::ziel($programm) !== '' && $programm[0] === '/' ? $programm : '', 'symbol' => isset(Symbole::ALLE[$k['symbol'] ?? '']) ? $k['symbol'] : 'hilfe', 'stand' => $k['stand'] ?? '',
            'seiten' => trim((string)preg_replace('/\s+/', ' ', $k['seiten'] ?? '')), 'aufgaben' => ($k['aufgaben'] ?? '') !== 'nein'];
    }

    /**
     * Eine Hilfeseite: Kopf wie liste(), dazu 'name' und 'abschnitte' => [['id', 'titel', 'bloecke' => […]], …]; Text vor der ersten „##“ steht in
     * einem Abschnitt ohne Titel. null = gibt es nicht.
     */
    public static function seite(string $name): ?array {
        if (!preg_match(self::NAME, $name)) return null;
        $datei = self::ordner() . '/' . $name . '.md';
        $text = is_file($datei) ? str_replace("\r\n", "\n", (string)file_get_contents($datei)) : '';
        $kopf = self::kopf($text);
        if ($kopf === null) return null;
        $zeilen = explode("\n", (string)preg_replace('/^---\n.*?\n---(?:\n|$)/s', '', $text));
        $ids = [];
        $kennung = static function (string $titel) use (&$ids): array {
            $id = '';
            if (preg_match('/^(.*?)\s*\{#([a-z][a-z0-9-]{0,40})\}$/Du', $titel, $m)) [$titel, $id] = [$m[1], $m[2]];
            if ($id === '') $id = self::kennung($titel);
            for ($n = 2, $grund = $id; isset($ids[$id]); $n++) $id = $grund . '-' . $n;
            $ids[$id] = true;
            return [$titel, $id];
        };
        $abschnitte = [];
        $teil = ['id' => '', 'titel' => '', 'zeilen' => []];
        foreach ($zeilen as $z) {
            if (preg_match('/^## +(.+)$/Du', $z, $m)) {
                $abschnitte[] = $teil;
                [$titel, $id] = $kennung(trim($m[1]));
                $teil = ['id' => $id, 'titel' => $titel, 'zeilen' => []];
            } else $teil['zeilen'][] = $z;
        }
        $abschnitte[] = $teil;
        $out = [];
        foreach ($abschnitte as $a) {
            $bloecke = self::bloecke($a['zeilen'], '', $kennung);
            if ($bloecke || $a['titel'] !== '') $out[] = ['id' => $a['id'], 'titel' => $a['titel'], 'bloecke' => $bloecke];
        }
        return ['name' => $name] + $kopf + ['abschnitte' => $out];
    }

    /** Kennung (Anker) aus einer Überschrift. */
    private static function kennung(string $titel): string {
        $t = trim((string)preg_replace('/[^a-z0-9]+/', '-', self::norm($titel)), '-');
        return preg_match('/^[a-z]/', $t) ? rtrim(substr($t, 0, 40), '-') : rtrim('t-' . substr($t, 0, 38), '-');
    }

    /** @param list<string> $zeilen @return list<array<string,mixed>> */
    private static function bloecke(array $zeilen, string $buchstabe, callable $kennung): array {
        $out = [];
        $schritt = null;    // Stelle des offenen Schritts in $out
        $nr = 0;
        $dazu = static function (array $b) use (&$out, &$schritt): void {
            if ($schritt === null) $out[] = $b; else $out[$schritt]['bloecke'][] = $b;
        };
        for ($i = 0, $n = count($zeilen); $i < $n; $i++) {
            $z = rtrim($zeilen[$i]);
            if ($z === '') continue;
            if (str_starts_with($z, '```')) {
                $innen = [];
                for ($i++; $i < $n && !str_starts_with($zeilen[$i], '```'); $i++) $innen[] = $zeilen[$i];
                $dazu(['art' => 'befehl', 'text' => [['text', implode("\n", $innen)]]]);
                continue;
            }
            if (str_starts_with($z, '::: ') && $buchstabe === '') {
                $innen = [];
                for ($i++; $i < $n && rtrim($zeilen[$i]) !== ':::'; $i++) $innen[] = $zeilen[$i];
                [$titel, $id] = $kennung(trim(substr($z, 4)));
                $schritt = null;
                $out[] = ['art' => 'weg', 'id' => $id, 'titel' => $titel, 'bloecke' => self::bloecke($innen, preg_match('/^Weg ([A-Z])\b/', $titel, $m) ? $m[1] : '-', $kennung)];
                continue;
            }
            if (preg_match('/^#### +(.+)$/Du', $z, $m)) {
                [$titel, $id] = $kennung(trim($m[1]));
                $nr++;
                $out[] = ['art' => 'schritt', 'id' => $id, 'nr' => ($buchstabe === '-' ? '' : $buchstabe) . $nr, 'titel' => $titel, 'bloecke' => []];
                $schritt = count($out) - 1;
                continue;
            }
            if (preg_match('/^### +(.+)$/Du', $z, $m)) {
                [$titel, $id] = $kennung(trim($m[1]));
                $schritt = null;
                $out[] = ['art' => 'ueberschrift', 'id' => $id, 'titel' => $titel];
                continue;
            }
            if (preg_match('/^!\[([^\]]*)\]\(([a-z0-9][a-z0-9-]{0,60}\.(?:png|webp))(?: +"([^"]*)")?\)$/Du', $z, $m)) {
                $dazu(['art' => 'bild', 'datei' => $m[2], 'alt' => $m[1], 'unterschrift' => $m[3] ?? '']);
                continue;
            }
            if ($z[0] === '>') {
                $text = '';
                for ($von = $i; $i < $n && str_starts_with($zeilen[$i], '>') && ($i === $von || !preg_match('/^> (' . implode('|', array_keys(self::KASTEN)) . '):/', $zeilen[$i])); $i++) {
                    $text .= ' ' . trim(substr(rtrim($zeilen[$i]), 1));   // ein neues Kennwort beginnt einen neuen Kasten
                }
                $i--;
                $text = trim($text);
                $art = 'tipp';
                foreach (self::KASTEN as $wort => $a) if (str_starts_with($text, $wort . ':')) { $art = $a; $text = ltrim(substr($text, strlen($wort) + 1)); break; }
                $dazu(['art' => 'kasten', 'kasten' => $art, 'text' => self::inline($text)]);
                continue;
            }
            if ($z[0] === '|') {
                $tab = [];
                for (; $i < $n && str_starts_with($zeilen[$i], '|'); $i++) $tab[] = array_map(static fn(string $f): string => trim($f), explode('|', trim(rtrim($zeilen[$i]), '|')));
                $i--;
                $kopf = isset($tab[1]) && preg_match('/^[-: ]+$/', implode('', $tab[1])) ? $tab[0] : [];
                if ($kopf) $tab = array_slice($tab, 2);
                $dazu(['art' => 'tabelle', 'kopf' => array_map(self::inline(...), $kopf), 'zeilen' => array_map(static fn(array $r): array => array_map(self::inline(...), $r), $tab)]);
                continue;
            }
            if (preg_match('/^(-|\d+\.) +/', $z)) {
                $art = $z[0] !== '-' ? 'nummern' : (str_starts_with($z, '- [ ] ') ? 'haken' : 'punkte');
                $muster = $art === 'nummern' ? '/^\d+\. +(.*)$/Du' : ($art === 'haken' ? '/^- \[ \] +(.*)$/Du' : '/^- +(.*)$/Du');
                $punkte = [];
                for (; $i < $n && rtrim($zeilen[$i]) !== ''; $i++) {
                    if (preg_match($muster, rtrim($zeilen[$i]), $m)) $punkte[] = $m[1];
                    elseif ($punkte && $zeilen[$i][0] === ' ') $punkte[count($punkte) - 1] .= ' ' . trim($zeilen[$i]);
                    else break;
                }
                $i--;
                $dazu(['art' => $art, 'punkte' => array_map(self::inline(...), $punkte)]);
                continue;
            }
            $text = $z;
            while ($i + 1 < $n && rtrim($zeilen[$i + 1]) !== '' && !preg_match('/^(#|>|\||:::|```|!\[|- |\d+\. )/', $zeilen[$i + 1])) $text .= ' ' . trim($zeilen[++$i]);
            $dazu(['art' => 'absatz', 'text' => self::inline($text)]);
        }
        return $out;
    }

    /**
     * Text in Teile zerlegen: ['text'|'fett'|'knopf'|'eingabe', Text] oder ['link', Text, Ziel]. Es gibt kein Ineinander und kein HTML.
     * @return list<array{0:string,1:string,2?:string}>
     */
    public static function inline(string $text): array {
        $out = [];
        foreach (preg_split('/(\[\[[^\]]+\]\]|\*\*[^*]+\*\*|`[^`]+`|\[[^\]\[]+\]\([^()\s]+\))/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $t) {
            if (preg_match('/^\[\[(.+)\]\]$/Dsu', $t, $m)) $out[] = ['knopf', $m[1]];
            elseif (preg_match('/^\*\*(.+)\*\*$/Dsu', $t, $m)) $out[] = ['fett', $m[1]];
            elseif (preg_match('/^`(.+)`$/Dsu', $t, $m)) $out[] = ['eingabe', $m[1]];
            elseif (preg_match('/^\[(.+)\]\((.+)\)$/Dsu', $t, $m)) $out[] = self::ziel($m[2]) !== '' ? ['link', $m[1], $m[2]] : ['text', $m[1]];
            else $out[] = ['text', $t];
        }
        return $out;
    }

    /** Erlaubtes Linkziel: Seite im Programm, Sprung auf der Seite oder https-Adresse; sonst ''. */
    private static function ziel(string $z): string {
        return preg_match('~^(/(?!/)[A-Za-z0-9/_?=&#.-]*|#[a-z][a-z0-9-]*|https://[a-z0-9.-]+\.[a-z]{2,}(/[A-Za-z0-9/_?=&#.%-]*)?)$~D', $z) && !str_contains($z, '..') ? $z : '';
    }

    /** Teile als reiner Text. @param list<array<int,string>> $teile */
    public static function text(array $teile): string { return implode('', array_column($teile, 1)); }

    /** Vergleichsform der Suche: klein, Umlaute ausgeschrieben. */
    public static function norm(string $t): string { return strtr(mb_strtolower($t), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']); }

    /** Ganzer Text eines Blocks (für die Suche). */
    private static function blockText(array $b): string {
        $t = [$b['titel'] ?? ''];
        if (isset($b['text'])) $t[] = self::text($b['text']);
        foreach ($b['punkte'] ?? [] as $p) $t[] = self::text($p);
        foreach ($b['zeilen'] ?? [] as $z) foreach ($z as $f) $t[] = self::text($f);
        foreach ($b['bloecke'] ?? [] as $k) $t[] = self::blockText($k);
        return implode(' ', array_filter($t, static fn(string $x): bool => $x !== ''));
    }

    /** Füllwörter: Sie grenzen nichts ein („wie kann ich ein Fax senden“). */
    private const FUELLWOERTER = ['ich', 'wie', 'kann', 'man', 'muss', 'der', 'die', 'das', 'den', 'dem', 'ein', 'eine', 'einen', 'und', 'oder', 'im', 'in', 'am', 'an', 'zu', 'was', 'wo', 'ist', 'mein', 'meine', 'meinen'];

    /** Kommt das Wort im Text (Vergleichsform) vor? Auch in anderer Endung, wie in der Suche des Menüs (formen in core.js): „Faxe“ findet „Fax“. */
    private static function enthaelt(string $text, string $wort): bool {
        if (str_contains($text, $wort)) return true;
        foreach (['en', 'er', 'es', 'e', 'n', 's'] as $e) if (strlen($wort) - strlen($e) >= 3 && str_ends_with($wort, $e) && str_contains($text, substr($wort, 0, -strlen($e)))) return true;
        return false;
    }

    /**
     * Suche über alle Seiten: jedes Wort muss in Titel, Suchwörtern und Überschriften der Seite oder in einem ihrer Abschnitte bzw. Schritte vorkommen. Zuerst steht, was die
     * Wörter im Titel oder in einer Überschrift hat. Passt nirgends alles zusammen, kommen die Seiten mit den meisten Wörtern (höchstens vier).
     * @return list<array{name:string,titel:string,kurz:string,symbol:string,stellen:list<array{id:string,titel:string}>}> beste Treffer zuerst
     */
    public static function suchen(string $was): array {
        $worte = array_values(array_unique(preg_split('/[^a-z0-9]+/', self::norm($was), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        $worte = array_slice(array_values(array_diff($worte, self::FUELLWOERTER)) ?: $worte, 0, 8);
        if (!$worte) return [];
        $zahl = static fn(string $text): int => count(array_filter($worte, static fn(string $w): bool => self::enthaelt($text, $w)));
        $n = count($worte);
        $treffer = $teils = [];
        foreach (self::liste() as $name => $k) {
            $s = self::seite($name);
            $stellen = [];
            $kopf = 0;   // meiste Wörter in einer Überschrift
            $ganz = self::norm($k['titel'] . ' ' . $k['suche']);
            foreach ($s['abschnitte'] ?? [] as $a) {
                $genau = [];
                $kopf = max($kopf, $zahl(self::norm($a['titel'])));
                foreach ($a['bloecke'] as $b) foreach ($b['art'] === 'weg' ? [$b, ...$b['bloecke']] : [$b] as $x) {
                    if ($x['art'] === 'schritt' && $zahl(self::norm($x['titel'] . ' ' . self::blockText($x))) === $n) $genau[] = ['id' => $x['id'], 'titel' => 'Schritt ' . $x['nr'] . ': ' . $x['titel']];
                }
                if (!$genau && $a['id'] !== '' && $zahl(self::norm($a['titel'] . ' ' . implode(' ', array_map(self::blockText(...), $a['bloecke'])))) === $n) $genau[] = ['id' => $a['id'], 'titel' => $a['titel']];
                array_push($stellen, ...$genau);
            }
            $eins = ['name' => $name, 'titel' => $k['titel'], 'kurz' => $k['kurz'], 'symbol' => $k['symbol'], 'stellen' => array_slice($stellen, 0, 6)];
            $rang = 2 * $zahl(self::norm($k['titel'])) + 2 * $kopf;
            if (($im = $zahl($ganz)) === $n) $treffer[] = [$rang + 3, $eins];
            elseif ($stellen) $treffer[] = [$rang, $eins];
            elseif ($im > 0) $teils[] = [$im * 10 + $rang, $eins];
        }
        $sortiert = static function (array $l): array { usort($l, static fn(array $a, array $b): int => $b[0] <=> $a[0]); return array_column($l, 1); };   // gleicher Rang: Reihenfolge der Übersicht
        return $treffer ? $sortiert($treffer) : array_slice($sortiert($teils), 0, 4);
    }
}
