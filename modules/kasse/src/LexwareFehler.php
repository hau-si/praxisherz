<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Fehler bei Lexware Office; $wiederholen = später erneut versuchen (Netz, Last, Anmeldung), sonst endgültig (Inhalt abgelehnt).
 * $unklar = die Anfrage kann trotzdem angekommen sein (Antwort verloren, Zeitüberschreitung, Serverfehler): Ein Beleg wird dann
 * nicht von selbst erneut gesendet, sondern zum Nachsehen vorgelegt (sonst entstünde er womöglich doppelt).
 */
final class LexwareFehler extends \RuntimeException {
    public function __construct(string $message, public readonly bool $wiederholen, public readonly bool $unklar = false) { parent::__construct($message); }
}
