<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Persönlicher Link zum Termin in SMS und E-Mail: https://www.example.org/?pt#<Code>[<Zusatz>]. Einzige Stelle, die diese Adresse baut; Bestätigung, Verlegen, Absage, Erinnerung
 * und alle Vorschauen holen sie hier. Der Code (22 Zeichen) gilt für genau einen Termin; in der Datenbank steht nur sein Prüfwert. Der Zusatz (Uhrzeit, Nummer der Terminart,
 * „n“ = die Praxis hat abgesagt, bitte neue Zeit wählen) sagt der Seite dahinter, was sie zeigt, ohne dass sie den Praxisserver fragt. Was hinter „#“ steht, schickt der Browser
 * nie an den Webserver. Auf Zetteln mit mehreren Terminen stehen ihre Codes mit Punkten dazwischen in einem Link (zettel()). Beispiele für beide Seiten: modules/homepage/tests/termin-link-beispiel.json.
 */
final class Aenderlink {
    /** Steht in jeder Vorschau für den Code, genauso lang. */
    public const PLATZ = '…………………………………………………………';
    /** Erst ab dieser Fassung liest das Plugin den Zusatz. Ältere zeigen damit eine gelungene Absage, die nie ankommt: Sie bekommen den Link mit 22 Zeichen. */
    private const PLUGIN = '0.18.0';
    /** Erst ab dieser Fassung zeigt das Plugin zu mehreren Codes in einem Link die Auswahl „Welchen Termin?“. */
    private const PLUGIN_ALLE = '0.26.0';
    /** So viele Termine passen in einen gemeinsamen Code, den Handys auch auf 58 mm sicher lesen (vier Druckpunkte je Kästchen); gleich in anfrage.js (LINK_ALLE). */
    public const ALLE_MAX = 8;
    /** Höchstens so lang ist ein Link auf einem Zettel (QR-Code Version 13); gleich in modules/terminzettel/lib/auftraege.py. */
    private const ALLE_LAENGE = 331;
    private const ZEICHEN = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
    /** 01.01.2025, 00:00 Uhr Weltzeit: Ab hier zählt die Zeit im Link in Schritten von fünf Minuten. */
    private const ANFANG = 1735689600;
    private const NR_MAX = 63;
    /** So viele Tage nach einem Termin, den die Praxis abgesagt hat, darf der Patient noch eine neue Zeit wählen. */
    private const NEU_TAGE = 7;

    /** Versteht das Plugin auf der Homepage den Zusatz? */
    public static function lang(): bool { return self::kann(self::PLUGIN); }
    private static function kann(string $ab): bool { $p = Online::ist()['plugin'] ?? ''; return $p !== '' && version_compare($p, $ab, '>='); }

    /** Vier Zeichen: Beginn und Nummer der Terminart; mit $neu ein „n“ dahinter. '' = geht nicht, dann bleibt es beim Code allein */
    public static function zusatz(int $beginn, int $nr, bool $neu = false): string {
        return $nr < 1 ? '' : self::zeichen($beginn, $nr, $neu);
    }
    /** Wie zusatz(), auch mit Nummer 0 = Terminart unbekannt: Dann zeigt die Seite Tag und Uhrzeit und lässt nur absagen. */
    private static function zeichen(int $beginn, int $nr, bool $neu = false): string {
        if ($beginn % 300 || $beginn < self::ANFANG || $nr < 0 || $nr > self::NR_MAX) return '';
        $w = intdiv($beginn - self::ANFANG, 300) % 262144;
        return self::ZEICHEN[$w >> 12] . self::ZEICHEN[($w >> 6) & 63] . self::ZEICHEN[$w & 63] . self::ZEICHEN[$nr] . ($neu ? 'n' : '');
    }

    /** Adresse zu diesem Code (samt Zusatz), '' = kein Code oder die Adresse der Homepage ist unbekannt. Dahinter nie ein Satzzeichen, am Handy gehörte es zur Adresse. */
    public static function mitCode(string $code): string { $a = Speicher::wert('online_adresse'); return $a !== '' && $code !== '' ? $a . '/?pt#' . $code : ''; }

    /** Code und Zusatz zu diesem Termin (Termine::eins); '' = der Termin hat keinen Link. */
    public static function code(\PraxisherzModul $k, array $t, bool $neu = false): string {
        return ($t['link'] ?? '') === '' ? '' : Termine::absageCode($k, (string)$t['link']) . (self::lang() ? self::zusatz((int)$t['beginn'], (int)(self::art($t)['nr'] ?? 0), $neu) : '');
    }

    /** Adresse zu diesem Termin; '' = der Termin hat keinen Link. */
    public static function adresse(\PraxisherzModul $k, array $t, bool $neu = false): string { return self::mitCode(self::code($k, $t, $neu)); }

    /**
     * Der eine Link für einen gedruckten Zettel: alle Termine, höchstens die nächsten ALLE_MAX. Kennt das Plugin die Auswahl noch nicht, nur der nächste. Verschieben lässt sich nur, was auch in der
     * SMS so heißt; geht keine Antwort an den Patienten, steht der Termin mit Nummer 0 darin (nur absagen). Einen fehlenden Code bekommt der Termin hier. @param list<array<string,mixed>> $termine
     * Termine::eins(), frühester zuerst @return array{adresse:string, art:string, termine:int}|null art = aendern | absagen, termine = für so viele gilt er; null = kein Code auf den Zettel
     */
    public static function zettel(\PraxisherzModul $k, array $termine): ?array {
        if (!Absagelink::gilt($k)) return null;
        $termine = array_values(array_filter($termine, static fn(array $t): bool => in_array($t['stand'], ['vorgemerkt', 'gebucht'], true) && $t['beginn'] > Zeit::jetzt()));
        $codes = $aendern = [];
        foreach (array_slice($termine, 0, self::kann(self::PLUGIN_ALLE) ? self::ALLE_MAX : 1) as $t) {
            if ($t['link'] === '') { Speicher::schreiben(static fn() => Termine::linkGeben($k, $t['id'])); $t = Termine::eins($k, $t['id']) ?? $t; }
            if ($t['link'] === '') continue;
            $antwort = Kontakt::antwort($t) !== ''; $kann = $antwort && self::verschieben($t);
            $z = self::lang() ? self::zeichen((int)$t['beginn'], $antwort ? self::nummer(self::art($t)) : 0) : '';
            if ($codes && ($z === '' || strlen(self::mitCode(implode('.', $codes))) + 27 > self::ALLE_LAENGE)) break;
            $codes[] = Termine::absageCode($k, $t['link']) . $z;
            $aendern[] = $kann && $z !== '';
            if ($z === '') break;
        }
        $a = self::mitCode(implode('.', $codes));
        return $a === '' || strlen($a) > self::ALLE_LAENGE ? null : ['adresse' => $a, 'art' => in_array(true, $aendern, true) ? 'aendern' : 'absagen', 'termine' => count($codes)];
    }

    /** Platzhalter für Vorschauen, so lang wie Code und Zusatz zu diesem Termin (oder dieser Terminart: art_name). */
    public static function platz(array $t, bool $neu = false): string { return self::PLATZ . str_repeat('…', self::lang() && self::nummer(self::art($t)) > 0 ? ($neu ? 5 : 4) : 0); }

    /** Führt der Link zu einer Seite, auf der sich der Termin auch verschieben lässt? */
    public static function verschieben(array $t): bool { $a = self::art($t); return $a !== null && self::lang() && self::nummer($a) > 0 && Verschieben::erlaubt($a); }

    /** Vorschauen kennen vom Termin nur den Namen der Terminart; er ist eindeutig. */
    private static function art(array $t): ?array {
        return is_string($t['terminart'] ?? null) ? Terminarten::eine($t['terminart']) : (($t['art_name'] ?? '') !== '' ? Speicher::zeile('SELECT * FROM terminarten WHERE name = ?', [$t['art_name']]) : null);
    }

    /** Nummer der Terminart im Link und auf der Homepage, 0 = sie passt nicht hinein. */
    public static function nummer(?array $a): int { $nr = (int)($a['nr'] ?? 0); return $nr <= self::NR_MAX ? $nr : 0; }

    /** So viele Tage nach dem abgesagten Termin gilt der Link mit „n“; länger, als der Termin aufgehoben wird, geht es nicht. */
    public static function neuTage(): int { return min(self::NEU_TAGE, kal_modul()->fristen()->wert('termine', Pflege::bisher(), Zeit::jetzt()) ?? self::NEU_TAGE); }

    /**
     * Regeln für die Seite hinter dem Link (Feld „texte“ in soll.json). Öffentlich lesbar: nur Nummern und Einstellungen, nie der Name einer Terminart. a = die Praxis ruft an.
     * @return array{nr:int, neu:int, vermerk:bool, regeln:array<int, array{v:bool, bis:int, warn:int, text:string, vor:string, a:bool}>}
     */
    public static function fuerHomepage(): array {
        $regeln = [];
        foreach (Speicher::zeilen('SELECT * FROM terminarten ORDER BY nr') as $a) if (($nr = self::nummer($a)) > 0) $regeln[$nr] = ['v' => Verschieben::erlaubt($a), 'bis' => (int)$a['aendern_bis'], 'warn' => (int)$a['warn_minuten'], 'text' => (string)$a['warn_text'],
            'vor' => (int)$a['vorbereitung_link'] === 1 ? (string)$a['vorbereitung'] : '', 'a' => Anruf::istAnruf($a)];
        return ['nr' => self::nummer(Terminarten::eine(Online::art())), 'neu' => self::neuTage(), 'vermerk' => Zaehler::an(), 'regeln' => $regeln];
    }
}
