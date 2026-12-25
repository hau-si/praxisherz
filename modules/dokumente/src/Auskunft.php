<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $hier = '/dokumente/einstellungen';
        $tage = static fn(string $w): string => (int)$w > 0 ? ((int)$w === 1 ? '1 Tag' : (int)$w . ' Tagen') : '';
        $z = Ki::zustand();
        $a = $z['anbieter'];
        $x = $a ? Ki::ersatz(dk_modul()) : null;       // springt bei Ausfall ein; extern nur mit Zustimmung
        $ki = ['anbieter' => ($a['name'] ?? '') . (is_array($x) ? ' (Ersatz: ' . $a['ersatz']['name'] . ')' : ''), 'modell' => $a ? (Ki::modell($a, (string)Ki::laden()['modell']) ?: (string)($a['modell'] ?? '')) : '', 'extern' => $a ? $a['extern'] || ($x['extern'] ?? false) : null, 'an' => $z['an'], 'grund' => $z['grund']];
        $aus = Speicher::wert('mail_sortieren', 'vorschlag') === 'aus';
        return (($t = Textbausteine::uebergabe()) !== null ? ['texte' => $t] : []) + ['fristen' => [
            ...(Speicher::eigen('aufbewahren') ? [] : [['was' => 'Erledigte Dokumente, deren Annahme T2med bestätigt hat', 'nach' => $tage((string)Dokumente::AKTE_TAGE), 'link' => $hier . '#aufbewahrung']]),
            ['was' => Speicher::eigen('aufbewahren') ? 'Erledigte Dokumente' : 'Alle anderen erledigten Dokumente', 'nach' => $tage(Speicher::wert('aufbewahren')), 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Vorgemerkte Erinnerungen (Anlass und Termin; der Eintrag im Recall bleibt)', 'nach' => 'dem Löschen des Dokuments', 'link' => ''],
            ['was' => 'Papierkorb', 'nach' => $tage((string)Dokumente::PAPIERKORB_TAGE), 'link' => ''],
            ['was' => 'Gesendete und fehlgeschlagene Faxe', 'nach' => $tage(Speicher::wert('fax_tage')), 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Nie gesendete Entwürfe im Ausgang', 'nach' => $tage((string)Faxen::ENTWURF_TAGE), 'link' => ''],
            ['was' => 'E-Mails: Werbung und Spam (dann Papierkorb)', 'nach' => $tage(Speicher::wert('mail_werbung_tage', '30')), 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Anhänge von E-Mail-Anliegen, die niemand übernimmt', 'nach' => $tage((string)Anliegen::HALTEN_TAGE), 'link' => ''],
            ['was' => 'Merkmale für den Spamfilter (nur Prüfwerte)', 'nach' => $tage((string)Spamfilter::HALTEN_TAGE), 'link' => ''],
            ['was' => 'Gelernte Absender (Fax, E-Mail, KIM, Scans; nie Patienten)', 'nach' => $tage((string)Wissen::WISSEN_TAGE) . ' ohne neues Dokument', 'link' => $hier . '#regeln'],
            ['was' => 'Übrige E-Mails im Archiv', 'nach' => '', 'link' => '']],
            'ki' => [['aufgabe' => 'Briefe und Befunde erkennen und zusammenfassen', 'link' => $hier . '#ki'] + $ki,
                ['aufgabe' => 'E-Mails einsortieren', 'link' => $hier . '#emails'] + ($aus ? ['anbieter' => '', 'modell' => '', 'extern' => null, 'an' => false, 'grund' => ''] : $ki)],
            'mails' => [['was' => 'Neues Fax eingegangen', 'an' => Faxen::mailAdressen(), 'noetig' => false, 'link' => $hier . '#fax']]];
    }
}
