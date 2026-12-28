<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Kasten „Lesen“: ein Knopf für alle eingeschalteten Lieferungen aus der T2med-Sicherung, je Lieferung eine Zeile mit ihrem Stand (T2medLieferstand). Er steht oben unter Einrichtung → T2med → Zahlen aus T2med
 * und im Modul Auswertung; core.js (data-t2-lesen) hält ihn aktuell. Ob gelesen wird, entscheidet allein bitte(): Solange eine Lieferung wartet oder gelesen wird, gibt es keine neue Marke, gleich wer klickt.
 */
final class T2medLesen {
    public const PFAD = '/verwaltung/t2med/lesen';
    public const HIER = '/verwaltung/t2med?reiter=auswertung#lesen';
    /** Nachts von selbst zwischen diesen Uhrzeiten (sFensterVon, sFensterBis im Agent; Test) */
    public const VON = 21;
    public const BIS = 5;
    private const SPERRE = ['liest' => 'liest gerade …', 'haelt' => 'T2med sichert gerade …'];

    /** @param array<string, SicherungsWeg> $wege Lieferung → Schalter @param array<string, array> $pcs Kennung → Arbeitsplaetze::liste() @param \Closure(string):(array|false|null) $bericht T2medDatensicherung::bericht */
    public function __construct(private Database $db, private T2medLieferstand $ls, private array $wege, private array $pcs, private \Closure $bericht) {}

    /** @return array<string, array> Lieferung → T2medLieferstand::lage(), nur eingeschaltete mit vorhandenem Rechner */
    public function lagen(): array {
        $aus = [];
        foreach ($this->wege as $art => $w) {
            $c = $w->conf(); $pc = $this->pcs[$c['pc']] ?? null;
            if ($pc !== null && ($l = $this->ls->lage($art, $c, $pc, ($this->bericht)($c['pc']))) !== null) $aus[$art] = $l;
        }
        return $aus;
    }

    /** Warum ein Knopf gerade gesperrt ist, '' = frei; „alles“ ist gesperrt, solange irgendeine Lieferung läuft. @param array<string, array> $lagen @return array<string,string> */
    private static function sperren(array $lagen): array {
        $je = array_map(static fn(array $l): string => $l['gesperrt'] ? self::SPERRE[$l['art']] ?? 'wartet auf den Server …' : '', $lagen);
        return ['alles' => in_array(self::SPERRE['liest'], $je, true) ? self::SPERRE['liest'] : (array_values(array_filter($je))[0] ?? '')] + $je;
    }

    /** Um eine Lieferung bitten ('' = alle). Prüfen und merken geschieht unter einer Schreibsperre: Von zwei gleichzeitigen Klicks zählt einer. @return array{neu:list<string>, text:string} */
    public function bitte(string $art, ?int $jetzt = null): array {
        return $this->db->transaction(function () use ($art, $jetzt): array {
            $lagen = $this->lagen();
            if ($lagen === [] || ($art !== '' && !isset($lagen[$art]))) throw new Problem('Das Lesen aus der Sicherung ist ausgeschaltet, oder der gewählte Rechner fehlt.', 409);
            if (self::sperren($lagen)[$art === '' ? 'alles' : $art] !== '') return ['neu' => [], 'text' => 'Es läuft schon. Der Stand hier erneuert sich von selbst.'];
            $neu = [];
            foreach ($art === '' ? array_keys($lagen) : [$art] as $a) if ($this->wege[$a]->lesen($jetzt)) $neu[] = $a;
            if ($neu === []) return ['neu' => [], 'text' => 'Gerade eben wurde schon gelesen. Bitte einen Moment warten.'];
            $getrennt = array_filter($neu, static fn(string $a): bool => $lagen[$a]['art'] === 'getrennt') !== [];
            return ['neu' => $neu, 'text' => $getrennt ? 'Gemerkt. Gelesen wird, sobald der T2med-Server wieder verbunden ist.' : 'Der T2med-Server liest gleich. Der Stand hier erneuert sich von selbst.'];
        });
    }

    /** Was core.js beim Nachfragen tauscht. @return array{stand:array<string,string>, knopf:array<string,string>, marke:array<string,array{string,string}>} */
    public function daten(bool $admin = true): array {
        $l = $this->lagen();
        return ['stand' => array_map(fn(string $a): string => $this->ls->block($a, $l[$a], $admin), array_combine(array_keys($l), array_keys($l))), 'knopf' => self::sperren($l), 'marke' => array_map(static fn(array $x): array => [$x['klasse'], $x['tag']], $l)];
    }

    /** Kleine Marke auf der Karte einer Lieferung; Einzelheiten und Knopf stehen oben im Kasten. @return array<string,string> */
    public function marken(): array {
        $aus = array_fill_keys(array_keys($this->wege), '');
        foreach ($this->lagen() as $a => $l) $aus[$a] = '<p><span class="tag ' . $l['klasse'] . '" data-t2-marke="' . $a . '">' . V::h($l['tag']) . '</span> <a href="#lesen">Stand und Lesen</a></p>';
        return $aus;
    }

    /** @param string $felder versteckte Felder (Marke), '' = nur ansehen @param string $frage Adresse für den Stand @param bool $haupt der Knopf ist der Hauptknopf der Seite */
    public function html(string $felder, string $ziel, string $frage, bool $admin = true, bool $haupt = true): string {
        $d = $this->daten($admin); if ($d['stand'] === []) return '';
        $eins = count($d['stand']) === 1; $z = '';
        $knopf = static function (string $art, string $text, string $klasse, string $bild = '') use ($felder, $ziel, $d): string {
            $s = $d['knopf'][$art === '' ? 'alles' : $art];
            return $felder === '' ? '' : '<form method="post" action="' . V::h($ziel) . '">' . $felder . '<input type="hidden" name="art" value="' . $art . '"><button class="' . $klasse . '" data-t2-knopf="' . ($art === '' ? 'alles' : $art) . '"' . ($s !== '' ? ' disabled' : '') . '>' . $bild . '<span data-frei="' . V::h($text) . '">' . V::h($s !== '' ? $s : $text) . '</span></button></form>';
        };
        foreach ($d['stand'] as $a => $h) $z .= '<li><strong>' . V::h(T2medLieferstand::NAMEN[$a]) . '</strong>' . $h . ($eins ? '' : $knopf($a, 'nur diesen Bereich', 'secondary t2-klein')) . '</li>';
        $nachts = 'Von selbst wird jede Nacht zwischen ' . self::VON . ' und ' . self::BIS . ' Uhr gelesen, sobald T2med eine neue Datensicherung gemacht hat.';
        return '<div class="t2-lesen" data-t2-lesen="' . V::h($frage) . '">' . $knopf('', $eins ? 'Jetzt lesen' : 'Alles jetzt lesen', ($haupt ? 'primary' : 'secondary') . ' mit-icon', V::icon('aktualisieren')) . '<ul>' . $z . '</ul><p class="muted small">' . $nachts . '</p></div>';
    }
}
