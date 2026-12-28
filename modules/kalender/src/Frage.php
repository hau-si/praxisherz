<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Eine Ja/Nein-Frage vor der Online-Buchung (terminarten.frage, frage_richtig, frage_hinweis). Die Antwort bleibt im Browser des Patienten: Sie kommt nie hier an und wird nirgends gespeichert. Mit Terminlink wird nicht gefragt. */
final class Frage {
    public const MAX = 120;
    public const HINWEIS_MAX = 160;
    public const HINWEIS = 'Bitte rufen Sie uns an, dann finden wir den richtigen Termin.';
    public const ANTWORT = ['ja' => 'Ja', 'nein' => 'Nein'];
    /** Zum Antippen: Frage, richtige Antwort, Hinweis bei der anderen */
    public const VORSCHLAEGE = [
        ['Haben wir die Blutabnahme mit Ihnen vereinbart?', 'ja', 'Bitte rufen Sie uns vorher an oder schicken Sie uns eine Anfrage.'],
        ['Waren Sie schon einmal bei uns in der Praxis?', 'ja', 'Bitte rufen Sie uns für den ersten Termin an.'],
        ['Liegt Ihre letzte Vorsorge mindestens drei Jahre zurück?', 'ja', 'Bitte rufen Sie uns an, dann klären wir, ab wann es wieder geht.'],
    ];

    /** Frage für die Homepage, [] = keine. @param array<string,mixed> $a Terminart @return array<string,string> */
    public static function fuerHomepage(array $a): array { return (string)$a['frage'] === '' ? [] : ['text' => (string)$a['frage'], 'richtig' => (string)$a['frage_richtig'], 'hinweis' => self::hinweis($a)]; }

    public static function hinweis(array $a): string { return $a['frage_hinweis'] !== '' ? (string)$a['frage_hinweis'] : self::HINWEIS; }

    /** Speichern: frage_an, frage, richtig (ja | nein), hinweis. Nach Beschwerden wird nie gefragt: Dafür sind die Notfallwörter auf der Homepage da. @return string Meldung */
    public static function speichern(string $kennung, array $in): string {
        if (!Terminarten::eine($kennung)) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $text = static fn(string $f, int $max, string $was): string => mb_strlen($t = trim((string)preg_replace('/[\x00-\x1f\x7f<>\s]+/u', ' ', is_string($in[$f] ?? null) ? $in[$f] : ''))) > $max ? throw new \InvalidArgumentException("$was: bitte höchstens $max Zeichen.") : $t;
        if (empty($in['frage_an'])) {
            Speicher::tun("UPDATE terminarten SET frage = '' WHERE kennung = ?", [$kennung]);
            return 'Gespeichert. Vor der Buchung wird nichts gefragt.';
        }
        $frage = $text('frage', self::MAX, 'Frage'); $hinweis = $text('hinweis', self::HINWEIS_MAX, 'Hinweis');
        $richtig = is_string($in['richtig'] ?? null) ? $in['richtig'] : '';
        if ($frage === '') throw new \InvalidArgumentException('Bitte eine Frage eintragen.');
        if (!isset(self::ANTWORT[$richtig])) throw new \InvalidArgumentException('Bitte wählen, mit welcher Antwort es weitergeht.');
        if (self::beschwerden($frage)) throw new \InvalidArgumentException('Bitte nicht nach Beschwerden fragen.');
        if (!str_ends_with($frage, '?')) $frage = mb_substr($frage, 0, self::MAX - 1) . '?';
        Speicher::tun('UPDATE terminarten SET frage = ?, frage_richtig = ?, frage_hinweis = ? WHERE kennung = ?', [$frage, $richtig, $hinweis === self::HINWEIS ? '' : $hinweis, $kennung]);
        return 'Frage gespeichert.';
    }

    /** Steht eines der Notfall- oder Krisenwörter darin? */
    private static function beschwerden(string $frage): bool {
        $f = ' ' . Woerter::norm($frage) . ' ';
        foreach (array_keys(Woerter::LISTEN) as $l) foreach (Woerter::liste($l)['woerter'] as $w) if (str_contains($f, ' ' . Woerter::norm($w))) return true;
        return false;
    }
}
