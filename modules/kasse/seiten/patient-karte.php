<?php
declare(strict_types=1);
// Antwort für die Patientenkarte der Basis (docs/MODUL-SCHNITTSTELLE.md „Patientenkarte“): offene Rechnungen genau dieses Patienten.
// Der Patient steht nur im Körper der Anfrage; ohne das Recht „kassieren“ eine leere Liste.
use PraxisherzKasse\Suite;

header('X-Content-Type-Options: nosniff');
\PraxisherzKarte::beantworten(Suite::modul(), static fn(array $patient, string $vorgang): array => Suite::can('kassieren') ? ks_app()->offenFuerPatient($patient, $vorgang, Suite::base()) : []);
