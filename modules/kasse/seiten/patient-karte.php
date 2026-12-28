<?php
declare(strict_types=1);
// Antwort für die Patientenkarte und die Übersicht des Patienten der Basis (docs/MODUL-SCHNITTSTELLE.md „Patientenkarte“): Rechnungen genau dieses
// Patienten. Der Patient steht nur im Körper der Anfrage; ohne das Recht „kassieren“ (das auch die Beträge zeigt) leere Listen.
use PraxisherzKasse\{PatientUebersicht, Suite};

header('X-Content-Type-Options: nosniff');
$darf = Suite::can('kassieren');
\PraxisherzKarte::beantworten(...[Suite::modul(), static fn(array $patient, string $vorgang): array => $darf ? ks_app()->offenFuerPatient($patient, $vorgang, Suite::base()) : []]
    // Übersicht des Patienten: kennt erst die neuere Basis; Basis und Module werden getrennt aktualisiert
    + (defined('PraxisherzKarte::MAX_VERLAUF') ? ['uebersicht' => static fn(array $patient): array => $darf ? (new PatientUebersicht(ks_app()->db, ks_app()->config))->daten($patient, Suite::base()) : ['offen' => [], 'verlauf' => []]] : []));
