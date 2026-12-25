<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe für Terminlink, mehrere Termine, Anruftermin. Form und Regeln: Aktionen::EIGENE. */
final class BuchungAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['onlineart-speichern' => 'einstellen', 'frage-speichern' => 'einstellen', 'link-schicken' => 'kalender', 'link-nochmal' => 'kalender', 'link-zurueckziehen' => 'kalender', 'link-erledigt' => 'kalender', 'link-termin' => 'kalender',
        'nicht-erreicht' => 'kalender', 'folge-speichern' => 'einstellen', 'mehrere-absagen' => 'kalender', 'mehrere-verlegen' => 'kalender'];
    /** Aktion → Text für „Rückgängig“ ohne Punkt, mit ihm beginnt die Meldung (Rueckgaengig::merkenEigen) */
    public const RUECK = ['mehrere-absagen' => 'Termine abgesagt', 'mehrere-verlegen' => 'Termine verlegt'];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
        $art = is_string($in['art'] ?? null) ? $in['art'] : '';
        $heim = ($in['seite'] ?? '') === 'links' ? '/links' : '/';
        switch ($in['aktion'] ?? '') {
            case 'onlineart-speichern': $text = OnlineArten::speichern($k, $art, $in, $wer); return [$text, self::zeile($art)];
            case 'frage-speichern': return [Frage::speichern($art, $in), self::zeile($art)];
            case 'link-schicken': Terminlink::ausFormular($k, $in, $login, $wer); return [self::GLEICH, '/'];
            case 'link-nochmal': Terminlink::nochmal($k, $id, $login, $wer); return [self::GLEICH, '/'];
            case 'link-zurueckziehen': return [Terminlink::zurueckziehen($k, $id, $wer), $heim];
            case 'link-erledigt': Terminlink::wegraeumen($id); return ['Erledigt.', $heim];
            case 'link-termin': return ['', Terminlink::selbstVergeben($k, $id, $login)];
            case 'nicht-erreicht':
                Anruf::nichtErreicht($k, $id, is_scalar($in['fassung'] ?? null) && $in['fassung'] !== '' ? (int)$in['fassung'] : null, $wer);
                return ['', '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id];
            case 'mehrere-absagen': return Mehrere::absagen($k, $id, $in, $login, $wer);
            case 'mehrere-verlegen': return Mehrere::verlegen($k, $id, $in, $login, $wer);
            case 'folge-speichern': Mehrere::folgeSpeichern($art, $in); return ['Zweiter Termin danach gespeichert.', Aktionen::artSeite($art, ['mehr' => 'zweiter'])];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    private const GLEICH = 'Terminlink wird gleich verschickt.';

    /** Aufgeklappte Zeile, in der Online-Einstellung und Frage dieser Terminart stehen */
    private static function zeile(string $art): string { return $art === Online::art() ? '/einstellungen?mehr=frage#frage' : Aktionen::artSeite($art, ['mehr' => 'absagen']); }

    /** Wohin nach einem Fehler, '' = Tagesliste oder Einstellungen */
    public static function zurueck(array $in, \Throwable $e): string {
        $f = static fn(string $n, string $muster): string => is_string($in[$n] ?? null) && preg_match($muster, $in[$n]) ? $in[$n] : '';
        $art = $f('art', '/^[a-z0-9]{1,30}$/D'); $vorgang = $f('vorgang', '/^[0-9a-f]{32}$/D');
        return match ($in['aktion'] ?? '') {
            'onlineart-speichern', 'frage-speichern' => $art !== '' ? self::zeile($art) : '/einstellungen',
            'folge-speichern' => $art !== '' ? Aktionen::artSeite($art, ['mehr' => 'zweiter']) : '',
            'link-schicken' => '/vergeben?art=' . $f('terminart', '/^[a-z0-9]{1,30}$/D') . ($vorgang !== '' ? '&vorgang=' . $vorgang : '') . '#selbst',
            default => ($in['seite'] ?? '') === 'links' ? '/links' : '',
        };
    }

    /** „Rückgängig“ für eine Aktion aus RUECK. @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string {
        return match ($aktion) { 'mehrere-absagen' => Mehrere::absagenZurueck($k, $daten, $wer), 'mehrere-verlegen' => Mehrere::verlegenZurueck($k, $daten, $wer), default => throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.') };
    }

    /** Nach „Termin vergeben“ (nur, wenn wirklich ein neuer entstand): Felder des Formulars auswerten. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }

    /** Nach „Absagen“ am einzelnen Termin. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
