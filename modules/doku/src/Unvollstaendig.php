<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** Beim Beenden fehlt noch ein Stück der Aufnahme: $da Bytes sind angekommen, der Browser schickt ab dort weiter. */
final class Unvollstaendig extends \RuntimeException {
    public function __construct(public readonly int $da) { parent::__construct('Ein Teil der Aufnahme fehlt noch auf dem Server.'); }
}
