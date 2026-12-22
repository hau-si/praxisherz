<?php
declare(strict_types=1);

namespace PraxisherzFragebogen;

/** Antwort für die Patientenkarte der Basis (POST /fragebogen/patient-karte, PraxisherzKarte): ausgefüllte, noch nicht abgelegte und unterwegs befindliche Fragebögen. */
final class Karte {
    public static function zeilen(array $r, string $base, array $patient, string $vorgang): array {
        if (!$r['lesen'] && !$r['einladen']) return [];
        $s = Speicher::pdo()->query("SELECT id, titel, name, geburtsdatum, nummer, status, erstellt, ausgefuellt, geb_ok FROM einladungen WHERE vertretung = '' AND archiviert = 0
            AND status IN ('neu', 'offen', 'ausgefuellt') ORDER BY (status = 'ausgefuellt') DESC, erstellt DESC LIMIT 1000");
        $out = [];
        foreach ($s as $e) {
            if ((string)$e['id'] === $vorgang || !\PraxisherzKarte::passt($patient, ['nummer' => $e['nummer'], 'nachname' => $e['name'], 'geburtsdatum' => $e['geburtsdatum']])) continue;
            $fertig = $e['status'] === 'ausgefuellt';
            $out[] = \PraxisherzKarte::zeile($fertig ? 'Fragebogen ausgefüllt, ' . \PraxisherzKarte::wann((int)$e['ausgefuellt']) : 'Fragebogen verschickt, ' . \PraxisherzKarte::wann((int)$e['erstellt']),
                $base . '/?reiter=' . ($fertig ? 'ausgefuellt' : 'verschickt') . '&id=' . rawurlencode((string)$e['id']), 'checkliste', '', $fertig ? 'Fragebogen da' : 'Fragebogen unterwegs');
        }
        return $out;
    }
}
