<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Patientenkarte und Übersicht des Patienten (POST /kalender/patient-karte, PraxisherzKarte): Tag, Uhrzeit, Terminart und Stand – nie der Anlass. */
final class Karte {
    /** Kommende Termine. */
    public static function zeilen(\PraxisherzModul $k, string $base, array $patient, string $vorgang): array {
        $o = [];
        foreach (Termine::fuerPatient($k, $patient, true) as $t) if ((string)$t['id'] !== $vorgang) $o[] = \PraxisherzKarte::zeile($t['art_name'] . ' ' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr' . ($t['stand'] === 'da' ? ' (ist da)' : ''),
            $base . '/?tag=' . $t['tag'] . '&id=' . $t['id'], 'kalender', $t['tag'] === Zeit::heute() ? 'warn' : '', 'Termin ' . Zeit::kurz($t['tag']) . ' ' . $t['uhr']);
        return $o;
    }

    /** @return array{offen:list<array>, verlauf:list<array>} */
    public static function uebersicht(\PraxisherzModul $k, string $base, array $patient): array {
        $offen = $verlauf = [];
        foreach (Termine::fuerPatient($k, $patient) as $t) {
            $kommt = in_array($t['stand'], Termine::OFFEN, true) && $t['tag'] >= Zeit::heute();
            $z = \PraxisherzKarte::eintrag($t['beginn'], $t['art_name'], ['text' => Zeit::kurz($t['tag']) . (Anruf::istAnruf($t) ? ', Anruf ab ' : ', ') . $t['uhr'] . ' Uhr', 'stand' => Anruf::istAnruf($t) ? Anruf::stand($t['stand']) : Termine::STAENDE[$t['stand']], 'stufe' => ['fertig' => 'ok', 'da' => 'info', 'nicht_erschienen' => 'warn'][$t['stand']] ?? '',
                'symbol' => 'kalender', 'link' => $base . '/?tag=' . $t['tag'] . '&id=' . $t['id'], 'bereich' => 'Termine']);
            if ($kommt) $offen[] = $z; else array_unshift($verlauf, $z);
        }
        return ['offen' => $offen, 'verlauf' => $verlauf];
    }
}
