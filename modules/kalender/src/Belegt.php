<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Die gewünschte Zeit ist nicht (mehr) zu haben; die Meldung ist für das Team. einschieben = das Team darf es mit Rückfrage trotzdem, mehr = nur die Höchstzahl ist erreicht. */
final class Belegt extends \RuntimeException {
    public function __construct(string $meldung, public readonly bool $einschieben = true, public readonly bool $mehr = false) { parent::__construct($meldung); }
}
