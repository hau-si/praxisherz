<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Kacheln auf der ersten Seite des QM: ein Klick zu den Bereichen, die nicht in der Knopfleiste stehen. Ein Zustand steht nur da, wenn etwas zu tun oder neu ist. */
final class Kacheln {
    /** @return list<array{ziel:string,symbol:string,titel:string,text:string,tag:string,klasse?:string}> */
    private static function alle(): array {
        $w = Wissen::zahlen();
        $r = Ansicht::$r;
        $o = Dokumente::notfall() || !empty($r['schreiben']) ? [['ziel' => '/notfall', 'symbol' => 'warnung', 'titel' => 'Notfall', 'text' => 'Abläufe auf einen Blick', 'tag' => '', 'klasse' => 'notfall']] : [];
        $g = Gefaehrdung::zahlen($r);
        return array_merge($o, [
            ['ziel' => '/gefaehrdung', 'symbol' => 'schutz', 'titel' => "Gefährdungs\u{AD}beurteilung", 'text' => 'Risiken und Maßnahmen', 'tag' => $g['spaet'] > 0 ? Ansicht::tag($g['spaet'] . ' überfällig', 'err') : ($g['pruefen'] > 0 ? Ansicht::tag($g['pruefen'] . ' zu prüfen', 'warn') : ($g['frei'] > 0 ? Ansicht::tag($g['frei'] . ' freizugeben', 'warn') : ''))],
            ['ziel' => '/fortbildung', 'symbol' => 'haken', 'titel' => 'Interne Fortbildung', 'text' => 'Lektionen und Einarbeitung', 'tag' => ($n = count(Lektionen::offen(Ansicht::$login))) > 0 ? Ansicht::tag($n . ' offen', 'warn') : ''],
            ...(Wunde::an() ? [['ziel' => '/wunde', 'symbol' => 'pflaster', 'titel' => 'Wundbehandlung', 'text' => 'Welche Auflage?', 'tag' => '']] : []),
            ['ziel' => '/wissen', 'symbol' => 'info', 'titel' => 'Wissen', 'text' => 'Was heißt das für uns?', 'tag' => $w['faellig'] > 0 && !empty(Ansicht::$r['schreiben']) ? Ansicht::tag($w['faellig'] . ' zu prüfen', 'warn') : ($w['neu'] > 0 ? Ansicht::tag($w['neu'] . ' neu', 'warn') : '')],
            ['ziel' => '/vorlagen', 'symbol' => 'dokument', 'titel' => 'T2med-Vorlagen', 'text' => 'Platzhalter und Briefe', 'tag' => ''],
        ]);
    }

    public static function zeigen(): string {
        $o = '<nav class="qm-kacheln" aria-label="Bereiche">';
        foreach (self::alle() as $k) $o .= '<a class="card qm-kachel' . (isset($k['klasse']) ? ' ' . $k['klasse'] : '') . '" href="' . qm_h(Ansicht::u($k['ziel'])) . '">' . Ansicht::sym($k['symbol']) . '<span><strong>' . qm_h($k['titel']) . '</strong><small>' . qm_h($k['text']) . '</small>' . $k['tag'] . '</span></a>';
        return $o . '</nav>';
    }
}
