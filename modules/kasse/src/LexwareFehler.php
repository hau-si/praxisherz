<?php
declare(strict_types=1);
namespace KienzleKasse;

/** Fehler bei Lexware Office; $wiederholen = später erneut versuchen (Netz, Last, Anmeldung), sonst endgültig (Inhalt abgelehnt). */
final class LexwareFehler extends \RuntimeException {
    public function __construct(string $message, public readonly bool $wiederholen) { parent::__construct($message); }
}
