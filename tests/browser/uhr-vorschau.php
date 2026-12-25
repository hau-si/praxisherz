<?php
declare(strict_types=1);
// Nur für Prüfungen: In der Basis ist es immer $HB_UHR am nächsten gewöhnlichen Arbeitstag (heute, wenn er einer ist). Nachts, am Wochenende, an Feiertagen, am 24. und 31.12. gelten andere
// Ziffern; davon soll keine Prüfung abhängen. Nach dem Autoloader der Basis laden; ohne Zeitpunkt aufgerufen gelten time() und date() der Basis dann für diesen Tag.
namespace Praxisherz\Core;

function time(): int {
    static $versatz = null;
    if ($versatz === null) {
        for ($t = new \DateTimeImmutable('today ' . getenv('HB_UHR'), new \DateTimeZone('Europe/Berlin')); ; $t = $t->modify('+1 day')) {
            $tag = $t->format('Y-m-d');
            $frei = (int)$t->format('N') > 5 || in_array($t->format('m-d'), ['12-24', '12-31'], true) || in_array($tag, array_column(Feiertage::liste('BY', (int)$t->format('Y')), 'datum'), true)
                || $tag === Zeiten::plus(Feiertage::ostern((int)$t->format('Y')), -47);          // Faschingsdienstag
            if (!$frei) break;
        }
        $versatz = $t->getTimestamp() - \time();
    }
    return \time() + $versatz;
}
function date(string $form, ?int $zeit = null): string { return \date($form, $zeit ?? time()); }

Zeiten::$heute = date('Y-m-d');
