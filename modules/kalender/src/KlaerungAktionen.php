<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe unter „Termine klären“. Form und Regeln: Aktionen::EIGENE. Zurückgenommen wird mit dem eigenen Knopf im Kasten oben (klaerung-zurueck), nicht über Rueckgaengig: Mehrere Schritte stehen dort nebeneinander. */
final class KlaerungAktionen {
    /** Ein Termin: jeder, der den Kalender benutzt. Viele auf einmal: wer „Arzt fällt aus“ darf. */
    public const RECHTE = ['klaerung-verlegen' => 'kalender', 'klaerung-absagen' => 'kalender', 'klaerung-lassen' => 'kalender', 'klaerung-zurueck' => 'kalender', 'klaerung-alle' => 'absagen_alle', 'klaerung-waehlen' => 'absagen_alle', 'klaerung-alle-absagen' => 'absagen_alle'];
    /** @var array<string,string> */
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string, 2?:bool} Meldung, Ziel innerhalb des Moduls, true = nicht alles hat geklappt */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $aktion = (string)$in['aktion'];
        $marke = is_string($in['marke'] ?? null) ? $in['marke'] : '';
        $ziel = self::seite($in);
        if ($aktion === 'klaerung-zurueck') {
            $nr = self::zahl($in['nr'] ?? null);
            if (($in['was'] ?? '') === 'ausfall') return [Ausfall::rueckgaengig($k, $nr, $wer, true), $ziel];
            $text = Klaerung::zurueck($k, $nr, $wer);
            return str_starts_with($text, 'Zurückgenommen.') ? [$text, $ziel] : [$text, $ziel, true];
        }
        if ($aktion === 'klaerung-verlegen' && ($in['von_seite'] ?? '') === 'verlegen') {               // Seite „Andere Zeit“
            $id = self::zahl($in['id'] ?? null);
            $e = Klaerung::verlegen($k, $marke, [$id => [self::zahl($in['fassung'] ?? null), 0, 0]], $login, $wer, array_intersect_key($in, ['beginn' => 1, 'tag' => 1, 'uhr' => 1, 'einschieben' => 1, 'mehr' => 1, 'bei' => 1]));
            if ($e['nr']) Rueckgaengig::merken($login, '', [], []);
            return [implode(' ', $e['hinweise']), $ziel];
        }
        if ($aktion === 'klaerung-verlegen' || $aktion === 'klaerung-alle') {
            $wahl = [];
            foreach (is_array($in['zeilen'] ?? null) ? $in['zeilen'] : [] as $id => $z) if (is_int($id) && is_string($z) && preg_match('/^(\d{1,9})\.(\d{1,11})\.(\d{1,8})$/D', $z, $m)) $wahl[$id] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            if (!$wahl) throw new \InvalidArgumentException('Bitte die Seite neu laden.');
            if ($aktion === 'klaerung-verlegen' && count($wahl) > 1) throw new \InvalidArgumentException('Dafür fehlt das Recht.');
            $e = Klaerung::verlegen($k, $marke, $wahl, $login, $wer);
            if ($e['nr']) Rueckgaengig::merken($login, '', [], []);                                      // die Leiste gehört zu etwas Früherem; hier gilt der eigene Knopf
            if (!$e['gut'] && $e['offen']) throw new \InvalidArgumentException(self::meldung($e));
            return $e['offen'] ? [self::meldung($e), $ziel, true] : [self::meldung($e), $ziel];
        }
        if ($aktion === 'klaerung-lassen') {
            $wahl = [];
            foreach (is_array($in['zeilen'] ?? null) ? $in['zeilen'] : [] as $z) if (is_string($z) && preg_match('/^(\d{1,11})\.(zu|zeiten|weg|platz)\.([12])$/D', $z, $m)) $wahl[] = [(int)$m[1], $m[2], (int)$m[3]];
            $n = Klaerung::lassen($k, $marke, $wahl, $login, $wer);
            if (!$n) throw new \InvalidArgumentException('Hier hat sich etwas geändert. Bitte noch einmal ansehen.');
            Rueckgaengig::merken($login, '', [], []);
            return $n === count($wahl) ? ['', $ziel] : [($n === 1 ? '1 Termin bleibt' : $n . ' Termine bleiben') . '. Beim Rest hat sich etwas geändert. Bitte noch einmal ansehen.', $ziel, true];
        }
        $ids = array_values(array_unique(array_filter(array_map(self::zahl(...), is_string($in['ids'] ?? null) ? explode(',', $in['ids']) : []))));
        if ($aktion === 'klaerung-absagen' && count($ids) > 1) throw new \InvalidArgumentException('Dafür fehlt das Recht.');
        $e = Klaerung::absagen($k, $marke, $ids, $aktion === 'klaerung-waehlen', $wer);
        if ($e['neu']) Rueckgaengig::merken($login, '', [], []);
        if ($aktion !== 'klaerung-waehlen' || !$e['neu']) return ['', $ziel];
        $n = $e['abgesagt']; $b = count($e['bleibt']); $grund = array_unique($e['bleibt']);
        return [($n === 1 ? '1 Patient bekommt' : $n . ' Patienten bekommen') . ' einen Link.' . ($b ? ' ' . ($b === 1 ? '1 bleibt' : $b . ' bleiben') . ' hier' . (count($grund) === 1 ? ': ' . reset($grund) : '') . '.' : ''), $ziel];
    }

    /** Was der Kasten „Rückgängig“ nicht sagt: nur, was nicht ging, und Hinweise */
    private static function meldung(array $e): string {
        $weg = count(array_keys($e['offen'], 'vergeben', true)); $anders = count($e['offen']) - $weg;
        $o = [];
        if ($e['offen'] && $e['gut']) $o[] = $e['gut'] === 1 ? '1 Termin verlegt.' : $e['gut'] . ' Termine verlegt.';
        if ($weg) $o[] = $e['gut'] || $anders ? 'Bei ' . $weg . ' ist die Zeit inzwischen vergeben, bitte den neuen Vorschlag ansehen.' : 'Diese Zeit ist inzwischen vergeben. Es wurde nichts verlegt, bitte den neuen Vorschlag ansehen.';
        if ($anders) $o[] = $e['gut'] || $weg ? $anders . ($anders === 1 ? ' wurde' : ' wurden') . ' inzwischen geändert und nicht verlegt.' : 'Der Termin wurde inzwischen geändert. Es wurde nichts verlegt.';
        return implode(' ', [...$o, ...$e['hinweise']]);
    }

    private static function zahl(mixed $z): int { return is_scalar($z) && ctype_digit((string)$z) && strlen((string)$z) < 12 ? (int)$z : 0; }
    /** Seite, auf der der Knopf stand */
    private static function seite(array $in): string { return match ($in['seite'] ?? '') { 'klaeren' => '/klaeren', 'woche' => '/woche', 'telefonliste' => '/telefonliste', default => '/' . (($tag = Zeit::tag($in['von_tag'] ?? null)) !== null ? '?tag=' . $tag : '') }; }

    /** Wohin nach einem Fehler: von „Andere Zeit“ zurück dorthin, mit derselben Zeit und der Frage, ob es trotzdem gehen soll */
    public static function zurueck(array $in, \Throwable $e): string {
        $id = self::zahl($in['id'] ?? null);
        if (($in['von_seite'] ?? '') !== 'verlegen' || !$id) return self::seite($in);
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $beginn = self::zahl($f('beginn'));
        if (!$beginn && ($tag = Zeit::tag($f('tag'))) !== null && preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/D', trim($f('uhr')), $m)) $beginn = (int)Zeit::punkt($tag, (int)$m[1] * 60 + (int)$m[2]);
        return '/verlegen?id=' . $id . '&klaerung=1' . (in_array($f('seite'), ['klaeren', 'telefonliste'], true) ? '&seite=' . $f('seite') : '') . ($beginn ? '&beginn=' . $beginn : '') . ($e instanceof Belegt && ($e->mehr || $e->einschieben) ? '&trotz=' . ($e->mehr ? 'mehr' : 'einschieben') : '') . (self::zahl($f('bei')) ? '&bei=' . self::zahl($f('bei')) : '');
    }

    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
