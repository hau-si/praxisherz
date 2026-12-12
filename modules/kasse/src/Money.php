<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/** Geldbeträge: Eingaben wie „12“, „12,5“ oder „12.50“ in Cent umrechnen und Cent als Euro-Text ausgeben. */
final class Money {
    /** Höchstens sieben Stellen vor und zwei nach dem Komma (oder Punkt), ohne führende Nullen. */
    private const EINGABE = '/^(?<euro>0|[1-9][0-9]{0,6})(?:[,.](?<rest>[0-9]{1,2}))?$/D';

    public static function cents(mixed $input, int $max): int {
        $treffer = [];
        if (!is_string($input) || preg_match(self::EINGABE, trim($input), $treffer) !== 1) {
            throw new Problem('Bitte einen Betrag mit höchstens zwei Nachkommastellen eingeben.');
        }
        $rest = $treffer['rest'] ?? '';
        if (strlen($rest) === 1) $rest .= '0'; // „12,5“ sind 50 Cent
        $betrag = 100 * (int)$treffer['euro'] + (int)$rest;
        if ($betrag <= 0 || $betrag > $max) throw new Problem('Der Betrag liegt außerhalb des erlaubten Bereichs.');
        return $betrag;
    }

    public static function format(int $cents): string {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }
}
