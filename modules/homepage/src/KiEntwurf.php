<?php
declare(strict_types=1);

namespace PraxisherzHomepage;

/**
 * Mitteilungen für die Homepage von der KI entwerfen lassen (Assistent der Basis, PraxisherzKiEntwurf; Wahl des Nutzers 19.12.2026:
 * Entwurf B). An die KI geht nur die Beschreibung der Praxis; gespeichert wird als ausgeschaltete freie Mitteilung.
 */
final class KiEntwurf {
    public const ANWEISUNG = <<<'TXT'
Du schreibst eine kurze Mitteilung einer Arztpraxis in Deutschland für ihre Internetseite (Hinweisleiste und Kasten auf der Startseite).
Sprache: Deutsch, freundlich, sachlich, Sie-Form. Antworte nur mit einem JSON-Objekt, ohne Erklärung:
{"titel": "Überschrift, höchstens 60 Zeichen", "text": "ein bis vier kurze Sätze, höchstens 500 Zeichen",
 "farbe": "standard" | "blau" | "gruen" | "petrol" | "ocker" | "rot" | "violett" | "grau",
 "symbol": "keins" | "info" | "achtung" | "praxis" | "spritze" | "kalender" | "uhr" | "telefon" | "urlaub" | "herz"}
Regeln: keine Heilversprechen, keine Werbung für bestimmte Arzneimittel, keine erfundenen Termine, Zeiten, Preise oder Telefonnummern –
wo die Praxis etwas eintragen muss, schreibe „[bitte ergänzen]“. Kein HTML, keine Emojis. „rot“ und „achtung“ nur für Dringendes.
TXT;

    /** Antwort der KI prüfen: ['titel', 'vorschau', 'entwurf' => Formularwerte einer freien Mitteilung]. */
    public static function pruefen(array $j): array {
        $e = Mitteilungen::ausFormular(['art' => 'frei', 'titel' => is_string($j['titel'] ?? null) ? $j['titel'] : '', 'text' => is_string($j['text'] ?? null) ? $j['text'] : '',
            'orte' => ['leiste', 'kasten'], 'farbe' => is_string($j['farbe'] ?? null) ? $j['farbe'] : 'standard', 'symbol' => is_string($j['symbol'] ?? null) ? $j['symbol'] : 'standard']);
        if ($e['titel'] === '' || $e['text'] === '') throw new \InvalidArgumentException('Titel oder Text fehlt.');
        return ['titel' => $e['titel'], 'vorschau' => [[$e['text'], ''], ['Farbe: ' . $e['farbe'] . ', Symbol: ' . $e['symbol'], 'Leiste und Kasten; Zeitraum und Ort stellen Sie danach ein']],
            'entwurf' => ['titel' => $e['titel'], 'text' => $e['text'], 'farbe' => $e['farbe'], 'symbol' => $e['symbol']]];
    }

    /** Als ausgeschaltete Mitteilung speichern; liefert die Nummer. */
    public static function speichern(array $e, string $wer): int {
        return Mitteilungen::speichern(0, ['art' => 'frei', 'orte' => ['leiste', 'kasten']] + $e, $wer, false);
    }
}
