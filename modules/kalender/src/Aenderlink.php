<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Persönlicher Link zum Termin in der SMS: https://www.example.org/?pt#<Code>. Einzige Stelle, die diese Adresse baut; Bestätigung, Verlegen, Vorschauen und alles
 * Weitere holen sie hier. Nach außen heißt er „Absagen“. Der Code gilt für genau einen Termin; in der Datenbank steht nur sein Prüfwert.
 */
final class Aenderlink {
    /** Steht in jeder Vorschau für den Code, genauso lang. */
    public const PLATZ = '…………………………………………………………';

    /** Adresse zu diesem Code, '' = kein Code oder die Adresse der Homepage ist unbekannt. Dahinter nie ein Punkt, am Handy gehörte er zur Adresse. */
    public static function mitCode(string $code): string { $a = Speicher::wert('online_adresse'); return $a !== '' && $code !== '' ? $a . '/?pt#' . $code : ''; }

    /** Adresse zu diesem Termin (Termine::eins); '' = der Termin hat keinen Link. */
    public static function adresse(\PraxisherzModul $k, array $t): string { return ($t['link'] ?? '') !== '' ? self::mitCode(Termine::absageCode($k, (string)$t['link'])) : ''; }
}
