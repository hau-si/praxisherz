<?php
declare(strict_types=1);

namespace PraxisherzSignatur;

/**
 * Vorlagen von der KI entwerfen lassen (Assistent der Basis, PraxisherzKiEntwurf; Wahl des Nutzers 19.12.2026: Entwurf B). An die KI geht
 * nur die Beschreibung der Praxis. Die Antwort läuft durch Bausteine::pruefen und wird als ausgeschaltete Vorlage gespeichert.
 */
final class KiEntwurf {
    public const ARTEN = ['igel', 'aufklaerung', 'datenschutz', 'sonstige'];
    public const TYPEN = ['text', 'ankreuz', 'einzel', 'mehrfach', 'liste', 'trenner', 'seite'];
    public const HINWEIS = 'Von der KI entworfen – bitte Inhalt und Rechtliches prüfen, bevor die Vorlage eingeschaltet wird.';

    public const ANWEISUNG = <<<'TXT'
Du entwirfst ein Dokument, das Patienten einer Arztpraxis in Deutschland am Unterschriftenpad lesen und unterschreiben (z. B. IGeL-Vertrag,
Aufklärung, Einwilligung, Datenschutzerklärung). Sprache: Deutsch, Sie-Form, klar und knapp. Antworte nur mit einem JSON-Objekt, ohne Erklärung:
{"titel": "höchstens 60 Zeichen", "art": "igel" | "aufklaerung" | "datenschutz" | "sonstige", "bloecke": [ … ]}
Jeder Block ist ein Objekt mit "typ":
- "text": {"typ": "text", "text": "…"} – Fließtext. Auszeichnung: **fett**, Zeilen mit "# " = Überschrift, "- " = Aufzählung, "1. " = nummeriert.
- "ankreuz": {"typ": "ankreuz", "text": "Ich bin einverstanden, dass …", "pflicht": true} – ein Kästchen zum Ankreuzen (eine Zeile).
- "einzel": {"typ": "einzel", "frage": "…", "optionen": ["Ja", "Nein"], "pflicht": true} – genau eine Antwort.
- "mehrfach": {"typ": "mehrfach", "frage": "…", "optionen": ["…", "…"]} – mehrere Antworten.
- "liste": {"typ": "liste", "eintraege": ["…", "…"], "nummeriert": false}
- "trenner": Linie; "seite": Seitenumbruch.
Platzhalter, die die Praxis beim Schicken einsetzt (genau so schreiben): {{patient}}, {{geburtsdatum}}, {{datum}}, {{praxis}}, {{leistung}},
{{leistungen}}, {{betrag}}, {{laborwerte}}, {{briefanrede}}. Keine anderen Platzhalter und sonst keine doppelten geschweiften Klammern.
Regeln: höchstens 25 Blöcke, Texte am Pad lesbar halten (kurze Absätze). Kein Feld für die Unterschrift – sie kommt am Ende von selbst.
Keine erfundenen Preise, Paragrafen oder Risiken: wo die Praxis etwas eintragen muss, schreibe „[bitte ergänzen: …]“.
TXT;

    private static function wort(mixed $w, int $max): string {
        return is_string($w) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', $w)), 0, $max) : '';
    }

    /** Antwort der KI prüfen: ['titel', 'vorschau', 'entwurf' => ['titel', 'art', 'bloecke']]. */
    public static function pruefen(array $j): array {
        $titel = self::wort($j['titel'] ?? '', 80);
        if ($titel === '') throw new \InvalidArgumentException('Der Titel fehlt.');
        $art = in_array($j['art'] ?? '', self::ARTEN, true) ? (string)$j['art'] : 'sonstige';
        $roh = [];
        foreach (array_slice(array_values(array_filter((array)($j['bloecke'] ?? []), 'is_array')), 0, 60) as $b) {
            // Nur die Bausteine, die die KI anlegen darf: keine Bilder, keine Patientendaten-Felder, keine Angaben zu Versand oder Einwilligung.
            if (!in_array($b['typ'] ?? '', self::TYPEN, true)) continue;
            $roh[] = array_intersect_key($b, array_flip(['typ', 'text', 'frage', 'optionen', 'pflicht', 'eintraege', 'nummeriert']));
        }
        $bloecke = Bausteine::pruefen($roh);
        $vorschau = [];
        foreach ($bloecke as $b) {
            $vorschau[] = match ($b['typ']) {
                'text' => [mb_substr((string)preg_replace('/\s+/u', ' ', $b['text']), 0, 160), 'Text'],
                'ankreuz' => [$b['text'], 'Ankreuzfeld' . (!empty($b['pflicht']) ? ' · Pflicht' : '')],
                'einzel', 'mehrfach' => [$b['frage'], ($b['typ'] === 'einzel' ? 'Auswahl: ' : 'Mehrfachauswahl: ') . implode(' / ', $b['optionen'])],
                'liste' => [implode(' · ', array_slice($b['eintraege'], 0, 4)), 'Liste'],
                default => [$b['typ'] === 'seite' ? 'Seitenumbruch' : 'Trennlinie', ''],
            };
        }
        return ['titel' => $titel, 'vorschau' => $vorschau, 'entwurf' => ['titel' => $titel, 'art' => $art, 'bloecke' => $bloecke]];
    }

    /** Als ausgeschaltete Vorlage speichern; liefert die Nummer. */
    public static function speichern(array $e): int {
        return Seite::vorlageSpeichern(['id' => 0, 'art' => (string)$e['art'], 'titel' => (string)$e['titel'], 'aktiv' => false, 'bloecke' => (array)$e['bloecke']]);
    }
}
