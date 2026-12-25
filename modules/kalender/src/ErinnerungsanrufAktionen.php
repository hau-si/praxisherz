<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für den automatischen Anruf vor dem Termin. Form und Regeln: Aktionen::EIGENE. */
final class ErinnerungsanrufAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['anrufe-speichern' => 'einstellen', 'anrufe-probe' => 'einstellen', 'anrufe-ja' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt */
    public const RUECK = [];
    private const SEITE = '/einstellungen#erinnerung';

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        switch ((string)$in['aktion']) {
            case 'anrufe-speichern':
                $neu = Erinnerungsanruf::speichern($k, $in);
                return [$neu ? 'Eingeschaltet. Angerufen wird nur, wer zugestimmt hat. Bitte hören Sie sich den Anruf einmal selbst an.' : (Erinnerungsanruf::eingeschaltet() ? 'Gespeichert.' : 'Es wird niemand mehr angerufen.'), self::SEITE];
            case 'anrufe-probe':
                return [Erinnerungsanruf::probieren($k, $in['nummer'] ?? ''), self::SEITE];
            default:
                $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
                $t = Termine::eins($k, $id) ?? throw new \InvalidArgumentException('Diesen Termin gibt es nicht mehr.');
                $ja = !empty($in['ja']);
                if (!Erinnerungsanruf::merken($k, $t['patient'], $ja, $wer)) throw new \InvalidArgumentException('Das geht nur bei Patienten mit Patientennummer.');
                return [$ja ? 'Vermerkt. Der Patient darf automatisch angerufen werden.' : 'Vermerkt. Der Patient wird nicht mehr automatisch angerufen.', '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id];
        }
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string { return in_array($in['aktion'] ?? '', ['anrufe-speichern', 'anrufe-probe'], true) ? self::SEITE : ''; }

    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Haken beim Vergeben. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        if (empty($in['anrufen_ja']) || !Erinnerungsanruf::an() || !($t = Termine::eins($k, $termin)) || !Erinnerungsanruf::merken($k, $t['patient'], true, $wer)) return '';
        return 'Der Patient darf automatisch angerufen werden.';
    }

    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
