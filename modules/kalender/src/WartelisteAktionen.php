<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe der Warteliste. Form und Regeln: Aktionen::EIGENE. */
final class WartelisteAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['warte-neu' => 'kalender', 'warte-anbieten' => 'kalender', 'warte-ja' => 'kalender', 'warte-nein' => 'kalender', 'warte-weg' => 'kalender', 'warte-weiter' => 'kalender', 'warte-einstellen' => 'einstellen'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['warte-anbieten' => 'Zeit angeboten'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $z = static fn(string $n): int => is_scalar($in[$n] ?? null) && ctype_digit((string)$in[$n]) ? (int)$in[$n] : 0;
        switch ($in['aktion'] ?? '') {
            case 'warte-neu': return [Warteliste::vormerken($k, $in, $wer)['neu'] ? 'Auf der Warteliste.' : 'Stand schon auf der Warteliste. Die neuen Wünsche gelten.', '/warteliste'];
            case 'warte-anbieten':
                Warteliste::anbieten($k, $z('id'), $z('beginn'), $wer);
                if ($k->rueckSekunden() > 0) Rueckgaengig::merkenEigen($login, 'warte-anbieten', (string)$z('id'));
                return ['Zeit angeboten.', '/warteliste'];
            case 'warte-ja': $t = Warteliste::annehmen($z('id')); return ['Der Termin steht.', '/?tag=' . (Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$t])['tag'] ?? Zeit::heute()) . '&id=' . $t];
            case 'warte-nein': Warteliste::ablehnen($k, $z('id'), !empty($in['weiter']), $wer); return [empty($in['weiter']) ? 'Von der Warteliste genommen. Die Zeit ist wieder frei.' : 'Die Zeit ist wieder frei. Der Patient wartet weiter.', '/warteliste'];
            case 'warte-weg': Warteliste::streichen($z('id')); return ['Von der Warteliste genommen.', '/warteliste'];
            case 'warte-weiter': WartelisteFrist::weiter($k, $z('id')); return ['Wartet weiter.', '/warteliste'];
            case 'warte-einstellen': Warteliste::einstellen($in['modus'] ?? null, $in['frist'] ?? null); return ['Gespeichert.', '/einstellungen#warteliste'];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string {
        return match ($in['aktion'] ?? '') { 'warte-einstellen' => '/einstellungen#warteliste', 'warte-neu' => '/vergeben?art=' . rawurlencode(is_string($in['terminart'] ?? null) ? mb_substr($in['terminart'], 0, 30) : '') . '#warteliste', default => '/warteliste' };
    }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { return Warteliste::rueckgaengig($k, (int)$daten, $wer); }

    /** Nach „Termin vergeben“: Stand er auf der Warteliste, erfährt es der Recall, außer jemand hat die Erinnerung selbst gewählt (RecallAktionen). @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        $satz = Warteliste::erledigt($k, $termin);
        if ($satz !== '' && ($in['recall'] ?? '') === '') RecallTermin::warteliste($termin);
        return $satz;
    }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return Warteliste::frei($k, $termin); }
}
