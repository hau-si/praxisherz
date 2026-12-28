<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Einwilligung in die Abrechnung über die privatärztliche Verrechnungsstelle (PVS), Wunsch des Nutzers 22.12.2026: Der Privatpatient willigt in Datenweitergabe
 * und Abrechnung ein und entbindet von der Schweigepflicht. Der Text gehört der Verrechnungsstelle der Praxis; er steht in ihrem Fragebogen und wird hier nie
 * verändert oder gekürzt. Ein „Ja“ zählt nur mit Unterschrift: Hängt eine eigene Unterschrift an der Frage („wenn“ auf diese Frage), dann genau diese, sonst die
 * des Bogens. Der Stand geht als einwilligung_abrechnung ins Verzeichnis (Zentral::wahl). Den Text bekommt auch die Signatur („Daten prüfen“ am Pad) über den
 * Austauschordner fragebogen_signatur (docs/MODUL-SCHNITTSTELLE.md). Im mitgelieferten Bogen steht statt des Textes eine Lücke (luecke): Bis die Praxis ihn einträgt,
 * bekommt der Patient Hinweis, Frage und Unterschrift nicht (ohneText). Nie an KI-Dienste, nie ins Protokoll.
 */
final class Abrechnung {
    /** Bedeutung am Baustein: bei „auswahl“ eine Liste je Antwort (ja | nein | ''), bei „janein“ true | false; fehlt sie dort, entscheidet der Wortlaut. */
    public const FELD = 'einwilligung_abrechnung';
    public const DATEI = 'abrechnung-fragebogen.json';
    private const NAME = '/\bPVS\b|Verrechnungsstelle/iu';
    /** Wörter einer Einwilligungserklärung: Hinweise damit gehören zum Text, auch wenn erst ein späterer die Verrechnungsstelle nennt. */
    private const ERKLAERUNG = '/willig|entbind|schweigepflicht|abtret|abgetreten/iu';

    /** Lücke im mitgelieferten Muster (gleich in bausteine.js, luecke) */
    public const LUECKE = 'Text Ihrer Verrechnungsstelle hier eintragen';

    // ---- Am Bogen ------------------------------------------------------------------------------------------------------------

    /** Fragt dieser Baustein nach der Abrechnung über die Verrechnungsstelle? (gleich in bausteine.js, abrechnung) */
    public static function zaehlt(array $b): bool {
        if (($b['typ'] ?? '') === 'auswahl') return is_array($b[self::FELD] ?? null) && in_array('ja', $b[self::FELD], true);
        if (($b['typ'] ?? '') !== 'janein') return false;
        if (is_bool($b[self::FELD] ?? null)) return $b[self::FELD];
        $t = (string)($b['frage'] ?? '');
        return preg_match(self::NAME, $t) === 1 && preg_match('/willige/iu', $t) === 1;
    }

    /** Bedeutung der Antworten: Antwort (ja/nein bzw. Nummer) → ja | nein. */
    public static function werte(array $b): array {
        if (!self::zaehlt($b)) return [];
        return $b['typ'] === 'janein' ? ['ja' => 'ja', 'nein' => 'nein'] : array_filter($b[self::FELD], static fn($x) => in_array($x, ['ja', 'nein'], true));
    }

    /** ja | nein | '' (keine Antwort oder ohne Bedeutung). */
    public static function antwort(array $b, mixed $w): string {
        return ($b['typ'] ?? '') === 'auswahl' ? (is_int($w) ? (string)(self::werte($b)[$w] ?? '') : '') : (is_string($w) ? (string)(self::werte($b)[$w] ?? '') : '');
    }

    /** Eigene Unterschriften zu dieser Frage: Sie erscheinen nur bei einer bestimmten Antwort darauf. @return list<array> */
    public static function eigene(array $bausteine, string $id): array {
        return array_values(array_filter($bausteine, static fn($b) => ($b['typ'] ?? '') === 'unterschrift' && ($b['wenn']['id'] ?? '') === $id));
    }

    /** Gehört diese Unterschrift allein zu einer solchen Frage? Dann belegt sie keine andere Einwilligung. */
    public static function nurDafuer(array $bausteine, array $unterschrift): bool {
        $id = (string)($unterschrift['wenn']['id'] ?? '');
        foreach ($id !== '' ? $bausteine : [] as $b) if (($b['id'] ?? '') === $id) return self::zaehlt($b);
        return false;
    }

    /**
     * Unterschrift des Bogens, die auch diese Frage deckt (ohne eigene Unterschrift dazu): nennt sie die Verrechnungsstelle, immer; sonst weder eine zum Datenschutz
     * noch eine, die an einer anderen Frage hängt (z. B. „Rechnung per E-Mail“). Dieselbe Bedingung wie die Frage selbst schadet nicht.
     */
    private static function deckt(array $bausteine, array $frage, array $u): bool {
        if (($u['typ'] ?? '') !== 'unterschrift' || self::nurDafuer($bausteine, $u)) return false;
        if (preg_match(self::NAME, (string)($u['frage'] ?? '')) === 1) return true;
        if (Boegen::zaehltDatenschutz($u)) return false;
        foreach (['wenn', 'und'] as $f) if (isset($u[$f]) && $u[$f] != ($frage['wenn'] ?? null) && $u[$f] != ($frage['und'] ?? null)) return false;
        return true;
    }

    /** Ist das „Ja“ auf diese Frage unterschrieben? */
    public static function unterschrieben(array $bausteine, array $antworten, string $id): bool {
        $frage = array_values(array_filter($bausteine, static fn($b) => ($b['id'] ?? '') === $id))[0] ?? [];
        foreach (self::eigene($bausteine, $id) ?: array_filter($bausteine, static fn($b) => self::deckt($bausteine, $frage, $b)) as $u) {
            $w = $antworten[$u['id'] ?? ''] ?? null;
            if (is_string($w) && Boegen::png($w) !== null) return true;
        }
        return false;
    }

    /** Steht hier noch die Lücke statt des Textes? */
    public static function luecke(string $t): bool { return mb_stripos((string)preg_replace('/\s+/u', ' ', $t), self::LUECKE) !== false; }

    /** Kein Einwilligungstext: leer, nur ein paar Zeichen oder ein abgewandelter Platzhalter („Text der PVS folgt“). Gleich in bausteine.js (leer). */
    public static function leer(string $t): bool {
        $t = trim((string)preg_replace(['/\[[^\[\]]{0,160}\]/u', '/\s+/u'], ['', ' '], $t));      // kurze Zeilen in eckigen Klammern sind Platzhalter
        if (preg_match_all('/\p{L}/u', $t) < 20) return true;
        return mb_strlen($t) <= 160 && (preg_match('/text/iu', $t) === 1 && preg_match('/eintragen|einf(ü|ue)g|einsetzen|erg(ä|ae)nz|folgt|fehlt/iu', $t) === 1
            || preg_match('/^\W*((der|den|ihr|hier|bitte) )*(einwilligungs)?text .{0,60}(PVS|Verrechnungsstelle)\W*$/iu', $t) === 1);
    }

    /**
     * Was ohne den Text der Verrechnungsstelle nicht gelten kann: Hinweise mit der Lücke, die Fragen dazu und ihre eigenen Unterschriften. Als Lücke zählt auch ein
     * gelöschter, leerer oder nur abgewandelter Platzhalter – ein „Ja“ zu einem Text, den niemand lesen konnte, ist keine Einwilligung. Gleich in bausteine.js.
     * @return array<string, true> Kennungen
     */
    public static function ohneText(array $bausteine): array {
        $weg = [];
        foreach ($bausteine as $b) if (($b['typ'] ?? '') === 'info' && self::luecke(($b['frage'] ?? '') . ' ' . ($b['text'] ?? ''))) $weg[(string)$b['id']] = true;
        $markiert = $weg;
        foreach ($bausteine as $b) {
            if (!self::zaehlt($b)) continue;
            $id = (string)$b['id'];
            $davor = self::davor($bausteine, $id); $texte = self::texte($bausteine, $id);
            if (!array_intersect_key($markiert, array_flip(array_column([...$davor, ...$texte], 'id'))) && self::textDa($bausteine, $b, $texte)) continue;
            foreach ([...($texte ?: $davor)] as $x) if (self::leer((string)($x['text'] ?? ''))) $weg[(string)$x['id']] = true;
            foreach ([$b, ...self::eigene($bausteine, $id)] as $x) $weg[(string)$x['id']] = true;
        }
        return $weg;
    }

    /** Kann der Patient zu dieser Frage einen Text lesen? $texte = texte() */
    private static function textDa(array $bausteine, array $frage, array $texte): bool {
        $wort = static fn(array $b): string => ($b['frage'] ?? '') . ' ' . ($b['text'] ?? '');
        if ($texte) {
            // Ein Hinweis mit Inhalt, der die Verrechnungsstelle nennt oder unter einer Überschrift steht, die sie nennt
            $genannt = ($texte[0]['zu'] ?? '') === $frage['id'];
            foreach ($texte as $b) {
                $genannt = $genannt || preg_match(self::NAME, $wort($b)) === 1;
                if ($genannt && !self::leer((string)($b['text'] ?? ''))) return true;
            }
            return false;
        }
        // Ohne erkennbaren Hinweis zählt die Frage für sich – es sei denn, sie verweist auf einen Text „oben“, den es nicht gibt
        if (preg_match('/\boben\b/iu', (string)($frage['frage'] ?? '')) !== 1) return true;
        $davor = array_column(self::davor($bausteine, (string)$frage['id']), 'id');
        foreach ($bausteine as $b) {
            if (($b['id'] ?? '') === $frage['id']) return false;
            if (($b['typ'] ?? '') === 'info' && !self::leer((string)($b['text'] ?? '')) && (preg_match(self::NAME, $wort($b)) === 1 || in_array($b['id'], $davor, true) && preg_match(self::ERKLAERUNG, $wort($b)) === 1)) return true;
        }
        return false;
    }

    /** Hinweise, die zu einer solchen Frage gehören (für Übersetzungen: ein Platzhalter dort ist keine Fassung des Textes). @return array<string, true> */
    public static function hinweise(array $bausteine): array {
        $o = [];
        foreach ($bausteine as $b) if (self::zaehlt($b)) $o += array_fill_keys(array_column(self::texte($bausteine, (string)$b['id']), 'id'), true);
        return $o;
    }

    /** Alle Hinweise unmittelbar vor der Frage. @return list<array> */
    private static function davor(array $bausteine, string $id): array {
        $o = [];
        foreach ($bausteine as $b) {
            if (($b['id'] ?? '') === $id) break;
            if (($b['typ'] ?? '') === 'info') $o[] = $b; else $o = [];
        }
        return $o;
    }

    /**
     * Hinweise mit dem Einwilligungstext: die Info-Bausteine direkt vor der Frage, ab dem ersten, der die Verrechnungsstelle nennt oder schon zur Erklärung gehört
     * (Einwilligung, Entbindung, Abtretung); dahinter fällt nie einer weg. Nennt keiner die Verrechnungsstelle, ist es kein Einwilligungstext: leer. Trägt ein
     * Hinweis „zu“ = Kennung der Frage („Daten prüfen“), gelten genau diese. @return list<array>
     */
    public static function texte(array $bausteine, string $id): array {
        if ($zu = array_values(array_filter($bausteine, static fn($b) => ($b['typ'] ?? '') === 'info' && ($b['zu'] ?? '') === $id))) return $zu;
        $davor = self::davor($bausteine, $id);
        $wort = static fn(array $b): string => ($b['frage'] ?? '') . ' ' . ($b['text'] ?? '');
        if (!array_filter($davor, static fn($b) => preg_match(self::NAME, $wort($b)) === 1)) return [];
        foreach ($davor as $n => $b) if (preg_match(self::NAME, $wort($b)) === 1 || preg_match(self::ERKLAERUNG, $wort($b)) === 1) return array_slice($davor, $n);
        return [];
    }

    /** Stand aus einem ausgefüllten Bogen: ja (unterschrieben) | nein | ''. Nur Bestätigtes („Bekannt“) ist keine neue Erklärung. */
    public static function ausBogen(array $bogen, array $inhalt): string {
        $bausteine = is_array($bogen['bausteine'] ?? null) ? $bogen['bausteine'] : [];
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        $leer = self::ohneText($bausteine);
        foreach ($bausteine as $b) {
            if (isset($leer[$b['id'] ?? ''])) continue;
            if (($x = self::antwort($b, $antworten[$b['id'] ?? ''] ?? null)) === '' || in_array($b['id'], is_array($inhalt['bestaetigt'] ?? null) ? $inhalt['bestaetigt'] : [], true)) continue;
            if ($x === 'nein' || self::unterschrieben($bausteine, $antworten, (string)$b['id'])) return $x;
        }
        return '';
    }

    /** Kennungen der Hinweise, die in den Nachweis (PDF) gehören: Text zu jeder Frage, die der Patient hier selbst mit „ja“ beantwortet hat. @return list<string> */
    public static function imNachweis(array $bogen, array $inhalt): array {
        $o = [];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            if (self::antwort($b, $inhalt['antworten'][$b['id'] ?? ''] ?? null) !== 'ja' || in_array($b['id'], $inhalt['bestaetigt'] ?? [], true)) continue;
            // Ohne erkennbaren Einwilligungstext steht lieber alles im Nachweis, was unmittelbar vor der Frage stand
            foreach (self::texte($bogen['bausteine'], (string)$b['id']) ?: self::davor($bogen['bausteine'], (string)$b['id']) as $t) $o[] = (string)$t['id'];
        }
        return $o;
    }

    // ---- Text der Praxis für „Daten prüfen“ ------------------------------------------------------------------------------------

    /** Wozu der Patient bei „Daten prüfen“ Ja oder Nein sagt: die Frage; bei einer Auswahlfrage samt Wortlaut der zustimmenden Antwort. '' = nicht eindeutig (mehrere). */
    private static function jaSatz(array $b): string {
        $frage = trim((string)($b['frage'] ?? ''));
        if ($b['typ'] !== 'auswahl') return $frage;
        $ja = array_keys(self::werte($b), 'ja', true);
        if (count($ja) !== 1) return '';
        $t = trim((string)($b['optionen'][$ja[0]]['text'] ?? ''));
        if (preg_match('/^ja[.!]?$/iu', $t) === 1) return $frage;
        return $frage === '' ? $t : $frage . (preg_match('/[.:?!]$/u', $frage) === 1 ? ' ' : ': ') . $t;
    }

    /** Einwilligungstext eines Bogens (Zeile aus Boegen::alle|eins): titel, text, frage – wörtlich; null = keiner. */
    public static function text(?array $bogen): ?array {
        $alle = is_array($bogen['daten']['bausteine'] ?? null) ? $bogen['daten']['bausteine'] : [];
        $leer = self::ohneText($alle);
        foreach ($alle as $b) {
            if (isset($leer[$b['id'] ?? '']) || !self::zaehlt($b) || !($t = self::texte($alle, (string)$b['id']))) continue;
            $text = [];
            foreach ($t as $n => $i) $text[] = ($n > 0 && trim((string)($i['frage'] ?? '')) !== '' ? trim((string)$i['frage']) . "\n\n" : '') . trim((string)($i['text'] ?? ''));
            $roh = ['titel' => trim((string)($t[0]['frage'] ?? '')) ?: 'Einwilligung', 'text' => trim(implode("\n\n", $text)), 'frage' => self::jaSatz($b)];
            if (class_exists('PraxisherzDaten') && method_exists('PraxisherzDaten', 'abrechnungText') && ($gut = \PraxisherzDaten::abrechnungText($roh))) return $gut;
        }
        return null;
    }

    private static function fehltIn(array $b): string { return 'Im Fragebogen „' . $b['titel'] . '“ fehlt noch der Text Ihrer Verrechnungsstelle. Bitte dort eintragen.'; }

    /** Eingestellter Bogen: 0 = automatisch. */
    public static function wahl(): int { return max(0, (int)Speicher::wert('pvs_bogen', '0')); }

    public static function wahlSetzen(int $id): void {
        if ($id !== 0 && self::text(Boegen::eins($id)) === null) throw new \InvalidArgumentException('Dieser Fragebogen hat keinen Einwilligungstext für die Verrechnungsstelle.');
        Speicher::setzen('pvs_bogen', (string)max(0, $id));
    }

    /**
     * Bogen, aus dem der Text kommt, und der Text; ohne Text steht in „grund“, was fehlt. Automatisch: ein eingeschalteter Aufnahmebogen vor den anderen.
     * @return array{bogen:?array, text:?array, grund:string}
     */
    public static function quelle(): array {
        if (($id = self::wahl()) > 0) {
            $b = Boegen::eins($id);
            $grund = match (true) { !$b => 'Der gewählte Fragebogen ist gelöscht.', !$b['aktiv'] => 'Der gewählte Fragebogen „' . $b['titel'] . '“ ist ausgeschaltet.',
                self::ohneText($b['daten']['bausteine'] ?? []) !== [] => self::fehltIn($b),
                default => 'Im gewählten Fragebogen „' . $b['titel'] . '“ fehlt der Einwilligungstext: ein Hinweis direkt vor der Frage, der die PVS oder Verrechnungsstelle nennt.' };
            $t = $b && $b['aktiv'] ? self::text($b) : null;
            return ['bogen' => $b, 'text' => $t, 'grund' => $t ? '' : $grund];
        }
        $beste = null; $aus = $leer = '';
        foreach (Boegen::alle() as $b) {
            if (($t = self::text($b)) === null) { if ($leer === '' && self::ohneText($b['daten']['bausteine'] ?? [])) $leer = self::fehltIn($b); continue; }
            if (!$b['aktiv']) { $aus = (string)$b['titel']; continue; }
            $rang = (preg_match('/aufnahme/iu', (string)$b['titel']) === 1 ? 2 : 0) + (Boegen::versicherung($b) === 'privat' ? 1 : 0);
            if ($beste === null || $rang > $beste[0]) $beste = [$rang, $b, $t];
        }
        if ($beste) return ['bogen' => $beste[1], 'text' => $beste[2], 'grund' => ''];
        return ['bogen' => null, 'text' => null, 'grund' => $aus !== '' ? 'Der Fragebogen „' . $aus . '“ hat einen passenden Text, ist aber ausgeschaltet.'
            : ($leer ?: 'Kein Fragebogen hat eine Ja/Nein-Frage zur Verrechnungsstelle mit dem Einwilligungstext als Hinweis direkt davor, der die PVS oder Verrechnungsstelle nennt.')];
    }

    /** Text für die Signatur bereitstellen; schreibt nur bei einer Änderung, ohne Text verschwindet die Datei. */
    public static function bereitstellen(): void {
        if (!@is_dir(Pad::$austausch)) return;
        $datei = Pad::$austausch . '/' . self::DATEI;
        $t = self::quelle()['text'];
        if ($t === null) { if (@is_file($datei)) @unlink($datei); return; }
        $neu = (string)json_encode(['format' => 1] + $t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $neu) !== strlen($neu)) { @unlink($tmp); return; }
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }
}
