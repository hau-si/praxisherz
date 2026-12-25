<?php
declare(strict_types=1);
// Nur für Prüfungen: In der Basis ist es immer 12 Uhr von heute. Abends und nachts gelten andere Ziffern (Unzeit), davon soll keine Prüfung abhängen.
namespace Praxisherz\Core;

function time(): int {
    static $versatz = null;
    $versatz ??= (new \DateTimeImmutable('today 12:00', new \DateTimeZone('Europe/Berlin')))->getTimestamp() - \time();
    return \time() + $versatz;
}
