<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Kacheln auf der ersten Seite des QM: ein Klick zu den Bereichen, die nicht in der Knopfleiste stehen. Ein Zustand steht nur da, wenn etwas zu tun oder neu ist. */
final class Kacheln {
    /** @return list<array{ziel:string,symbol:string,titel:string,text:string,tag:string}> */
    private static function alle(): array {
        $w = Wissen::zahlen();
        return [
            ['ziel' => '/wissen', 'symbol' => 'info', 'titel' => 'Wissen', 'text' => 'Was heißt das für uns?', 'tag' => $w['faellig'] > 0 && !empty(Ansicht::$r['schreiben']) ? Ansicht::tag($w['faellig'] . ' zu prüfen', 'warn') : ($w['neu'] > 0 ? Ansicht::tag($w['neu'] . ' neu', 'warn') : '')],
        ];
    }

    public static function zeigen(): string {
        $o = '<nav class="qm-kacheln" aria-label="Bereiche">';
        foreach (self::alle() as $k) $o .= '<a class="card qm-kachel" href="' . qm_h(Ansicht::u($k['ziel'])) . '">' . Ansicht::sym($k['symbol']) . '<span><strong>' . qm_h($k['titel']) . '</strong><small>' . qm_h($k['text']) . '</small>' . $k['tag'] . '</span></a>';
        return $o . '</nav>';
    }
}
