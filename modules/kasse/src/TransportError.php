<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Fehler bei einer Anfrage nach außen (SumUp, T2med). $ambiguous = true heißt: Es ist unklar, ob die Gegenseite die Anfrage
 * noch verarbeitet hat; $http ist der Status der Antwort oder 0 ohne Antwort.
 */
final class TransportError extends \RuntimeException {
    public readonly bool $ambiguous;
    public readonly int $http;

    public function __construct(string $message, bool $ambiguous = true, int $http = 0) {
        parent::__construct($message);
        $this->ambiguous = $ambiguous;
        $this->http = $http;
    }
}
