<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Andere Zeiten und „Unterbesetzt“ an einem Tag, wie Tag und Woche sie zeigen; '' = dort steht nichts. $p = Tagesplan::tag() */
final class TagZeiten extends Ansicht {
    /** Steht „Andere Zeiten an diesem Tag“ offen da (nach einem Fehler, public/index.php)? */
    public static bool $offen = false;

    /** In der Kopfzeile des Tages gleich hinter den Uhrzeiten: „Nach dem Praxisurlaub“ (fertiges HTML) */
    public static function ausnahme(string $tag, array $p = []): string { return ($t = self::namen($p['plaene'] ?? [])) !== '' && ($p['zu'] ?? '') === '' ? '<strong class="kal-ausnahme">' . self::h($t) . '</strong>' : ''; }

    /** Dasselbe klein im Tageskopf der Woche; steht in einem Link, also ohne eigene Links. $plaene, $bleibt je Terminart wie in Tagesplan::tag() */
    public static function woche(string $tag, array $plaene = [], array $bleibt = []): string {
        $o = implode(', ', array_filter([self::namen($plaene), $bleibt && min($bleibt) < 100 ? 'unterbesetzt' : '']));
        return $o === '' ? '' : '<small class="kal-ausnahme">' . self::h($o) . '</small>';
    }

    /** Welche anderen Zeiten gelten? Jeder Name einmal. @param array<string, array{text:string}> $plaene */
    private static function namen(array $plaene): string { return implode(', ', array_unique(array_filter(array_column($plaene, 'text')))); }

    /** Streifen unter der Kopfzeile. satz = eine Zeile in Worten, falls schon zwei Streifen offen sind. @return list<array{satz:string, html:string}> */
    public static function streifen(\PraxisherzModul $k, array $p): array {
        if ($p['tag'] < Zeit::heute() || $p['zu'] !== '') return [];
        return array_values(array_filter([self::andere($k, $p), self::knapp($p)]));
    }

    private static function andere(\PraxisherzModul $k, array $p): ?array {
        $paket = Oeffnung::paket($k); $tag = $p['tag'];
        $teile = []; $wer = '';
        foreach (Terminarten::liste() as $a) {
            $art = (string)$a['kennung'];
            if (($p['plaene'][$art]['regel'] ?? '') !== 'tag') continue;
            $sonst = Zeit::zeitraeumeText(Zeitplaene::sonst($art, $tag, $paket));
            $teile[] = $a['name'] . ' ' . (($p['zeiten'][$art] ?? '') ?: 'keine') . ' (sonst ' . ($sonst ?: 'keine') . ')';
            $wer = (string)(Zeitplan::einer((int)$p['plaene'][$art]['plan'])['wer'] ?? '');
        }
        if (!$teile) return null;
        $kopf = $tag === Zeit::heute() ? 'Heute andere Zeiten' : 'Andere Zeiten an diesem Tag';
        return self::einer('uhr', $kopf, implode(', ', $teile), $wer, self::form('tag-wie-immer', ['tag' => $tag, 'von_tag' => $tag], '<button class="secondary small">Wieder wie immer</button>', 'inline'));
    }

    private static function knapp(array $p): ?array {
        $b = Besetzung::knapp($p['tag']);
        if ($b['quelle'] === '') return null;
        $form = static fn(string $wie, string $text): string => self::form('tag-besetzung', ['tag' => $p['tag'], 'von_tag' => $p['tag'], 'wie' => $wie], '<button class="secondary small">' . $text . '</button>', 'inline');
        if (!$b['knapp']) return self::einer('team', 'Trotz Unterbesetzung alle Zeiten', '', $b['wer'], $form('', 'Aufheben'));
        $teile = [];
        foreach (Terminarten::liste() as $a) if (($x = $p['bleibt'][(string)$a['kennung']] ?? 100) < 100) $teile[] = $a['name'] . ($x ? ' nur jede zweite Zeit' : ' entfällt');
        if (!$teile && $b['quelle'] === 'personal') return null;
        return self::einer('team', $b['quelle'] === 'hand' ? 'Unterbesetzt' : 'Unterbesetzt laut Personal', implode(', ', $teile) ?: 'An den Zeiten dieses Tages ändert sich nichts', $b['wer'], $b['quelle'] === 'hand' ? $form('', 'Aufheben') : $form('normal', 'Trotzdem alle Zeiten'));
    }

    /** @return array{satz:string, html:string} */
    private static function einer(string $symbol, string $kopf, string $text, string $wer, string $knopf): array {
        return ['satz' => $kopf . ($text !== '' ? ': ' . $text : ''), 'html' => '<div class="kal-sperre" role="note">' . self::ico($symbol) . '<span class="kal-streifentext"><strong>' . self::h($kopf) . '</strong>' . ($text !== '' ? ': ' . self::h($text) . '.' : '') . ($wer !== '' ? ' <small>' . self::h($wer) . '</small>' : '') . '</span>' . (empty(self::$r['kalender']) ? '' : $knopf) . '</div>'];
    }

    /** Knöpfe der ersten Reihe der Fußzeile hinter „Zeit sperren“: „Andere Zeiten an diesem Tag“, „Unterbesetzt“ */
    public static function fuss(\PraxisherzModul $k, array $p): string {
        $tag = $p['tag'];
        if (empty(self::$r['kalender']) || $tag < Zeit::heute() || $tag > Zeit::plus(Zeit::heute(), Zeitplaene::VORAUS) || $p['zu'] !== '') return '';
        $paket = Oeffnung::paket($k);
        $felder = '';
        foreach (Terminarten::liste() as $a) if (Zeitplan::hatEigene($art = (string)$a['kennung'])) {
            $texte = array_map(Zeit::zeitraeumeText(...), Zeitplaene::amTag($art, $tag, $paket));
            $text = $texte[0] ?? $texte;
            foreach (array_intersect_key([0 => ''] + Ressourcen::personen(), $texte) as $person => $wer)
                $felder .= '<label><span>' . self::h($a['name'] . ($wer === '' ? '' : ', ' . $wer)) . '</span><input name="zeiten[' . $art . ']' . ($person ? '[' . $person . ']' : '') . '" value="' . self::h($texte[$person]) . '" placeholder="keine Termine" autocomplete="off"></label>';
            $felder .= ZeitenAnsicht::probeText($art, Zeitplaene::probe($art, 'tag', ['ab' => $tag, 'zeiten' => $text], $paket));
        }
        if ($felder === '') return '';
        return '<details class="kal-tagzeiten" id="andere"' . (self::$offen ? ' open' : '') . '><summary class="button secondary small mit-icon">' . self::ico('uhr') . 'Andere Zeiten an diesem Tag</summary><div>'
            . self::form('tag-zeiten', ['tag' => $tag, 'von_tag' => $tag, 'regel' => 'tag', 'ab' => $tag], '<p class="muted">Zusätzliche Zeiten dahinter schreiben, z. B. 10-11, 16-17. Leer = an diesem Tag keine.</p>' . $felder . '<button class="primary small">Speichern</button>', 'kal-andereform', ZeitenAnsicht::probeAttr()) . '</div></details>'
            . (Besetzung::wirkt() && Besetzung::knapp($tag)['quelle'] === '' ? self::form('tag-besetzung', ['tag' => $tag, 'von_tag' => $tag, 'wie' => 'knapp'], '<button class="secondary small mit-icon" title="Es fehlt jemand: weniger Zeiten anbieten, wie bei den Terminarten eingestellt. Vergebene Termine bleiben.">' . self::ico('team') . 'Unterbesetzt</button>', 'inline') : '');
    }

    /** Graue Zeile für Zeiten, die wegen Unterbesetzung wegfallen oder über die Höchstzahl gehen. $z aus Tagesplan::gebuendelt(), $ziel = Seite zum Vergeben */
    public static function entfaellt(array $z, string $ziel): string {
        $n = $z['zahl'] ?? 1;
        return '<li class="kal-z frei"><span class="kal-uhr">' . $z['uhr'] . '</span><div class="kal-wer muted">' . ($n > 1 ? 'bis ' . Zeit::uhrVon($z['ende']) . ' ' : '') . ($z['knapp'] ? 'unterbesetzt' : Frei::VOLL) . ($n > 1 ? ' <small>' . $n . ' Zeiten</small>' : '') . '</div><div class="kal-knoepfe"><a class="button secondary small" href="' . self::a($ziel) . '">Trotzdem<span class="kal-breit"> eintragen</span></a></div></li>';
    }

    /** Ändert sich, wenn die Liste neu geladen werden soll (TagAnsicht::stand); '' = nichts */
    public static function pruefwert(): string {
        $z = Speicher::zeile('SELECT COUNT(*) AS n, MAX(id) AS id, MAX(zeit) AS zeit FROM zeitplaene') ?? [];
        // Auch wer gebraucht wird und was abgegeben wird, ändert die freien Zeiten
        $wer = array_map(static fn(string $sql): array => Speicher::zeilen($sql), ['SELECT * FROM ressourcen ORDER BY id', 'SELECT * FROM bedarf ORDER BY 1, 2, 3', 'SELECT terminart, an FROM reserve_fuer ORDER BY 1, 2', 'SELECT kennung, reserve_tage FROM terminarten ORDER BY kennung']);
        return implode('.', [$z['n'] ?? 0, $z['id'] ?? 0, $z['zeit'] ?? 0]) . '|' . Besetzung::stand() . '|' . hash('sha256', (string)json_encode($wer));
    }
}
