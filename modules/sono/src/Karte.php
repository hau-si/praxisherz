<?php
declare(strict_types=1);

namespace PraxisherzSono;

/** Antwort für die Patientenkarte der Basis (POST /sono/patient-karte, PraxisherzKarte): Untersuchungen dieses Patienten, die noch nicht fertig sind. */
final class Karte {
    public static function zeilen(array $r, string $base, array $patient, string $vorgang): array {
        if (!$r['auftrag'] && !$r['befund']) return [];
        $out = [];
        foreach (Studien::liste('offen', 1000) as $s) {
            if ((string)$s['id'] === $vorgang) continue;
            $ganz = (string)($s['nachname'] ?? '') === '';
            if (!\PraxisherzKarte::passt($patient, ['nummer' => (string)$s['nummer'], 'vorname' => $ganz ? '' : (string)$s['vorname'], 'nachname' => $ganz ? (string)$s['name'] : (string)$s['nachname'], 'geburtsdatum' => (string)$s['geburtsdatum']])) continue;
            $art = Bausteine::ARTEN[$s['art']] ?? 'Untersuchung';
            $out[] = \PraxisherzKarte::zeile('Sono ' . $art . ': ' . ['warteliste' => 'auf der Warteliste', 'bilder' => 'Befund fehlt', 'befund' => 'Befund noch nicht übertragen'][$s['status']], $base . '/?id=' . (int)$s['id'], 'sono-abdomen', '',
                ['warteliste' => 'Sono Warteliste', 'bilder' => 'Sono-Befund fehlt', 'befund' => 'Sono-Befund offen'][$s['status']]);
        }
        return $out;
    }
}
