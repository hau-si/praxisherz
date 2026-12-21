<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Textbausteine für Antworten auf Faxe (Wunsch des Nutzers 21.12.2026), änderbar unter Einstellungen → Antworten auf Faxe. Bewusst eine Klasse mit wenigen
 * Methoden (liste, speichern, vorgabe): Bekommt die Basis zentrale Texte, liest und schreibt nur diese Klasse dort; alles andere bleibt, wie es ist.
 * „…“ ist eine Lücke: Damit wird nie gesendet (Antwort::pruefen).
 */
final class Textbausteine {
    public const MAX = 20;
    public const TITEL_MAX = 40;
    public const TEXT_MAX = 600;
    private const SCHLUESSEL = 'antwort_bausteine';
    public const VORGABE = [
        ['titel' => 'Medikation wie bisher', 'text' => 'Bitte geben Sie die Medikation unverändert wie bisher.'],
        ['titel' => 'Wir kommen zum Hausbesuch', 'text' => 'Wir kommen am … zum Hausbesuch.'],
        ['titel' => 'Bitte anrufen', 'text' => 'Bitte rufen Sie uns dazu in der Praxis an.'],
        ['titel' => 'Medikation ändern', 'text' => 'Bitte ändern Sie die Medikation wie folgt: …'],
        ['titel' => 'Rezept ist ausgestellt', 'text' => 'Das Rezept ist ausgestellt.'],
        ['titel' => 'Erst Termin', 'text' => 'Dafür brauchen wir zuerst einen Termin in der Praxis. Bitte rufen Sie uns an.'],
    ];

    /** @return list<array{titel:string,text:string}> */
    public static function liste(): array {
        $roh = Speicher::wert(self::SCHLUESSEL, '');
        $l = $roh === '' ? null : json_decode($roh, true);
        if (!is_array($l)) return self::VORGABE;
        $o = [];
        foreach ($l as $b) if (is_array($b) && is_string($b['titel'] ?? null) && is_string($b['text'] ?? null)) $o[] = ['titel' => $b['titel'], 'text' => $b['text']];
        return array_slice($o, 0, self::MAX);
    }

    /** Formular speichern: Zeilen b[i][titel|text]; leere Zeilen entfallen, $vorgabe stellt die mitgelieferten wieder her. */
    public static function speichern(array $zeilen, bool $vorgabe = false): void {
        if ($vorgabe) { Speicher::setzen(self::SCHLUESSEL, ''); return; }
        $o = [];
        foreach (array_slice($zeilen, 0, self::MAX + 5) as $z) {
            if (!is_array($z)) continue;
            $titel = trim((string)preg_replace('/\s+/u', ' ', is_string($z['titel'] ?? null) ? $z['titel'] : ''));
            $text = Antwort::normal(trim(is_string($z['text'] ?? null) ? $z['text'] : ''));
            if ($titel === '' && $text === '') continue;
            if ($titel === '') $titel = mb_strimwidth(str_replace("\n", ' ', $text), 0, self::TITEL_MAX, '…');
            if ($text === '') throw new \InvalidArgumentException('Baustein „' . mb_substr($titel, 0, self::TITEL_MAX) . '“: Der Text fehlt.');
            if (mb_strlen($titel) > self::TITEL_MAX) throw new \InvalidArgumentException('Der Name eines Bausteins hat höchstens ' . self::TITEL_MAX . ' Zeichen.');
            if (mb_strlen($text) > self::TEXT_MAX) throw new \InvalidArgumentException('Baustein „' . $titel . '“: höchstens ' . self::TEXT_MAX . ' Zeichen.');
            $o[] = ['titel' => $titel, 'text' => $text];
        }
        if (count($o) > self::MAX) throw new \InvalidArgumentException('Höchstens ' . self::MAX . ' Bausteine.');
        Speicher::setzen(self::SCHLUESSEL, (string)json_encode($o, JSON_UNESCAPED_UNICODE));
    }
}
