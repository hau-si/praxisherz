<?php
declare(strict_types=1);

namespace PraxisherzFragebogen;

/** Antwort für die Patientenkarte der Basis (POST /fragebogen/patient-karte, PraxisherzKarte): ausgefüllte, noch nicht abgelegte und unterwegs befindliche Fragebögen. */
final class Karte {
    public static function zeilen(array $r, string $base, array $patient, string $vorgang): array {
        if (!$r['lesen'] && !$r['einladen']) return [];
        $out = [];
        // Über den festen Link ausgefüllt, gleicher Name und gleiches Geburtsdatum: Das Team entscheidet im Modul, ob der Bogen dazugehört
        if ($r['lesen']) foreach (FesteLinks::fuerPatient(['name' => trim(($patient['vorname'] ?? '') . ' ' . ($patient['nachname'] ?? '')), 'nummer' => (string)($patient['nummer'] ?? ''), 'geburtsdatum' => (string)($patient['geburtsdatum'] ?? '')]) as $e) {
            if ((string)$e['id'] === $vorgang) continue;
            $out[] = \PraxisherzKarte::zeile('Fragebogen wartet auf Zuordnung, ' . \PraxisherzKarte::wann((int)$e['ausgefuellt']), $base . '/?reiter=ohne&id=' . rawurlencode((string)$e['id']), 'checkliste', 'warn', 'Fragebogen zuordnen');
        }
        $s = Speicher::pdo()->query("SELECT id, titel, name, geburtsdatum, nummer, status, erstellt, ausgefuellt, geb_ok, warn FROM einladungen WHERE vertretung = '' AND (warn = 1 OR (archiviert = 0
            AND status IN ('neu', 'offen', 'ausgefuellt'))) ORDER BY (warn = 1) DESC, (status = 'ausgefuellt') DESC, erstellt DESC LIMIT 1000");
        foreach ($s as $e) {
            if ((string)$e['id'] === $vorgang || !\PraxisherzKarte::passt($patient, ['nummer' => $e['nummer'], 'nachname' => $e['name'], 'geburtsdatum' => $e['geburtsdatum']])) continue;
            $fertig = $e['status'] === 'ausgefuellt';
            if ((int)$e['warn'] === Warnzeichen::OFFEN) {
                if ($r['lesen']) $out[] = \PraxisherzKarte::zeile('Warnzeichen im Fragebogen, noch nicht gesehen, ' . \PraxisherzKarte::wann((int)$e['ausgefuellt']), $base . '/?id=' . rawurlencode((string)$e['id']), 'warnung', 'err', 'Warnzeichen');
                continue;
            }
            $out[] = \PraxisherzKarte::zeile($fertig ? 'Fragebogen ausgefüllt, ' . \PraxisherzKarte::wann((int)$e['ausgefuellt']) : 'Fragebogen verschickt, ' . \PraxisherzKarte::wann((int)$e['erstellt']),
                $base . '/?reiter=' . ($fertig ? 'ausgefuellt' : 'verschickt') . '&id=' . rawurlencode((string)$e['id']), 'checkliste', '', $fertig ? 'Fragebogen da' : 'Fragebogen unterwegs');
        }
        return $out;
    }
}
