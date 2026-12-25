<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für Fragebogen am Termin und KI-Suche. Form und Regeln: Aktionen::EIGENE. */
final class RegelnAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['bogen-schicken' => 'kalender', 'bogen-gesehen' => 'kalender', 'anlass-ki' => 'einstellen'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['bogen-schicken' => 'Fragebogen wird gleich verschickt'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $id = ctype_digit($f('id')) ? (int)$f('id') : (is_int($in['id'] ?? null) ? $in['id'] : 0);
        $heim = '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id;
        switch ($f('aktion')) {
            case 'bogen-schicken':
                Terminbogen::schicken($k, $id, $k->rueckWarten(), $wer);
                if ($k->rueckSekunden() > 0) Rueckgaengig::merkenEigen($login, 'bogen-schicken', (string)$id);
                return ['Fragebogen wird gleich verschickt.', $heim];
            case 'bogen-gesehen': Terminbogen::gesehen($f('auftrag')); return ['', $heim];
            case 'anlass-ki': return [AnlassKi::speichern($k, $f('anbieter'), !empty($in['ja']), $wer), '/einstellungen#anlaesse'];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string { return ($in['aktion'] ?? '') === 'anlass-ki' ? '/einstellungen#anlaesse' : ''; }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string {
        $vor = Speicher::zahl("SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND stand = 'unterwegs'", [(int)$daten]);
        Terminbogen::anhalten((int)$daten);
        if ($vor && $vor === Speicher::zahl("SELECT COUNT(*) FROM terminboegen WHERE termin = ? AND stand = 'unterwegs'", [(int)$daten])) throw new \InvalidArgumentException('Zu spät: Die SMS mit dem Fragebogen ist schon unterwegs.');
        return 'Zurückgenommen. Es ging kein Fragebogen hinaus.';
    }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        if (empty($in['bogen'])) return '';
        try { Terminbogen::schicken($k, $termin, $k->rueckWarten(), $wer); return 'Der Fragebogen wird gleich verschickt.'; }
        catch (\InvalidArgumentException $e) { return 'Kein Fragebogen: ' . $e->getMessage(); }
    }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
