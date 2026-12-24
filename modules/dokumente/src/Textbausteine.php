<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Textbausteine für Antworten auf Faxe: stehen zentral in der Basis (Praxis → Texte und Signatur, Weg „Fax“, zeigen in „Dokumente“). „…“ ist eine Lücke:
 * Damit wird nie gesendet (Antwort::pruefen). Bis die Basis die früheren Bausteine dieses Moduls übernommen hat (Auskunft, Schlüssel „texte“), gelten
 * diese weiter; danach legt aufraeumen() sie beiseite (AUFHEBEN Tage): Springt die Basis auf einen Stand vor der Übernahme zurück, werden sie noch einmal angeboten.
 */
final class Textbausteine {
    private const SCHLUESSEL = 'antwort_bausteine';
    private const BEISEITE = 'antwort_bausteine_alt';      // „Zeit|JSON“
    private const AUFHEBEN = 90;

    /** Frühere Bausteine in der Form der Basis; null = nie geändert oder schon übernommen. */
    private static function alt(): ?array {
        if (dk_modul()->texteUebernommen()) return null;
        $l = json_decode(Speicher::wert(self::SCHLUESSEL, '') ?: (explode('|', Speicher::wert(self::BEISEITE, ''), 2)[1] ?? ''), true);
        if (!is_array($l)) return null;
        $o = [];
        foreach ($l as $b) if (is_array($b) && is_string($b['titel'] ?? null) && is_string($b['text'] ?? null)) $o[] = ['id' => '', 'titel' => $b['titel'], 'text' => $b['text'], 'art' => 'alle', 'wege' => ['fax'], 'orte' => ['dokumente']];
        return $o;
    }

    /** Für die einmalige Übernahme in die Basis (Auskunft); null = schon übernommen. @return ?array{liste:?array,signatur:string} */
    public static function uebergabe(): ?array { return dk_modul()->texteUebernommen() ? null : ['liste' => self::alt(), 'signatur' => '']; }

    /** Alte Ablage beiseitelegen, sobald die Basis sie übernommen hat, und nach AUFHEBEN Tagen löschen (Haken verarbeiten). */
    public static function aufraeumen(): void {
        $w = Speicher::wert(self::SCHLUESSEL, '');
        if ($w === '') {
            $b = Speicher::wert(self::BEISEITE, '');
            if ($b !== '' && (int)$b < time() - self::AUFHEBEN * 86400) Speicher::setzen(self::BEISEITE, '');
            return;
        }
        if (!dk_modul()->texteUebernommen()) return;
        Speicher::setzen(self::BEISEITE, time() . '|' . $w);
        Speicher::setzen(self::SCHLUESSEL, '');
    }

    /** Texte für einen Weg (fax|mail), Platzhalter eingesetzt. $patient = vorname, nachname, geburtsdatum, nummer; sicher = von der Praxis zugeordnet, absender = Name des Absenders (nur E-Mail). @return list<array{id:string,titel:string,text:string}> */
    public static function liste(string $weg = 'fax', array $patient = []): array {
        $k = dk_modul();
        // „Frau/Herr“ nur, wenn der zugeordnete Patient selbst geschrieben hat; schreibt jemand anderes, bleibt es bei „Guten Tag“
        $neu = method_exists(\PraxisherzModul::class, 'anrede');      // ältere Basis: neutral
        $von = trim((string)($patient['absender'] ?? ''));
        $selbst = $von !== '' && $neu && \PraxisherzModul::selbst($von, $patient);
        $anrede = $von !== '' && $neu && !$selbst ? 'Guten Tag' : ($neu ? \PraxisherzModul::anrede($patient, $selbst && ($patient['sicher'] ?? false)) : trim('Guten Tag ' . trim(($patient['vorname'] ?? '') . ' ' . ($patient['nachname'] ?? ''))));
        $werte = ['vorname' => (string)($patient['vorname'] ?? ''), 'nachname' => (string)($patient['nachname'] ?? ''), 'anrede' => $anrede];
        return array_map(static fn(array $t): array => ['id' => $t['id'], 'titel' => $t['titel'], 'text' => $k->textEinsetzen($t['text'], $weg === 'fax' ? [] : $werte, $weg)], ($weg === 'fax' ? self::alt() : null) ?? $k->texte($weg));
    }

    /** Link nach Praxis → Texte und Signatur; ohne das Recht dafür nichts. */
    public static function link(string $text, string $id = '', string $weg = ''): string {
        return dk_modul()->darfTexte() ? '<a class="dk-klein" href="' . dk_h(\PraxisherzModul::texteAdresse($id, $weg)) . '">' . dk_h($text) . '</a>' : '';
    }
}
