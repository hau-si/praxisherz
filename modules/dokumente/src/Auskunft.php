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
        $f = dk_modul()->fristen();
        $bisher = Speicher::fristBisher('aufbewahren');       // galt für alles Erledigte
        $z = Ki::zustand();
        $a = $z['anbieter'];
        $x = $a ? Ki::ersatz(dk_modul()) : null;       // springt bei Ausfall ein; extern nur mit Zustimmung
        $ki = ['anbieter' => ($a['name'] ?? '') . (is_array($x) ? ' (Ersatz: ' . $a['ersatz']['name'] . ')' : ''), 'modell' => $a ? (Ki::modell($a, (string)Ki::laden()['modell']) ?: (string)($a['modell'] ?? '')) : '', 'extern' => $a ? $a['extern'] || ($x['extern'] ?? false) : null, 'an' => $z['an'], 'grund' => $z['grund']];
        $aus = Speicher::wert('mail_sortieren', 'vorschlag') === 'aus';
        return (($t = Textbausteine::uebergabe()) !== null ? ['texte' => $t] : []) + ['fristen' => [
            $f->auskunft('akte', $bisher, static fn() => Dokumente::posten('akte')),
            $f->auskunft('erledigt', $bisher, static fn() => Dokumente::posten('erledigt')),
            ['was' => 'Vorgemerkte Erinnerungen (Anlass und Termin; der Eintrag im Recall bleibt)', 'nach' => 'dem Löschen des Dokuments', 'link' => ''],
            ['was' => 'Originale der KIM-Anhänge (Word, XML, Signatur …)', 'nach' => 'dem Löschen des Dokuments', 'link' => ''],
            $f->auskunft('papierkorb', null, static fn() => Dokumente::posten('papierkorb')),
            $f->auskunft('faxe', Speicher::fristBisher('fax_tage'), static fn() => Faxen::posten('faxe')),
            $f->auskunft('entwuerfe', null, static fn() => Faxen::posten('entwuerfe')),
            $f->auskunft('werbung', Speicher::fristBisher('mail_werbung_tage'), static fn() => Mailarchiv::posten()),
            $f->auskunft('mailanhaenge', null, static fn() => Anliegen::posten()),
            $f->auskunft('merkmale'),
            $f->auskunft('absender', null, static fn() => Speicher::pdo()->query('SELECT MIN(zeit), 300 * COUNT(*), COUNT(*) FROM absender_wissen GROUP BY zeit / 86400', \PDO::FETCH_NUM)),
            ['was' => 'Absender und Betreff der KIM-Nachrichten hinter Anliegen im Telefon (für eine Antwort)', 'nach' => KimAustausch::BEZUG_TAGE . ' Tagen', 'link' => ''],
            ['was' => 'Aufträge des Telefons zu KIM (Antworten und neue Nachrichten, ohne ihren Text und ihre Anhänge)', 'nach' => Kim::RUECK_TAGE . ' Tagen', 'link' => ''],
            ['was' => 'Antworten an den Absender per KIM und E-Mail mit Text und Anhängen', 'nach' => 'dem Löschen des Dokuments', 'link' => ''],
            ['was' => 'Angehängte PDF-Dateien, deren Nachricht nicht gesendet oder gespeichert wurde', 'nach' => 'einem Tag', 'link' => ''],
            ['was' => 'Übernommene KIM-Nachrichten im KIM-Postfach, nur mit KIM-Filter; sonst sofort gelöscht', 'nach' => KimFilter::BEHALTEN . ' Tagen', 'link' => ''],
            ['was' => 'Merker zum Abruf von E-Mail und KIM und zum KIM-Filter (nur Kennungen der Nachrichten)', 'nach' => 'dem Verschwinden der Nachricht aus dem Postfach', 'link' => ''],
            ['was' => 'Übrige E-Mails im Archiv', 'nach' => '', 'link' => '']],
            'ki' => [['aufgabe' => 'Briefe und Befunde erkennen und zusammenfassen', 'link' => $hier . '#ki'] + $ki,
                ['aufgabe' => 'E-Mails einsortieren', 'link' => $hier . '#emails'] + ($aus ? ['anbieter' => '', 'modell' => '', 'extern' => null, 'an' => false, 'grund' => ''] : $ki)],
            'mails' => [['was' => 'Neues Fax eingegangen', 'an' => Faxen::mailAdressen(), 'noetig' => false, 'link' => $hier . '#fax']]];
    }
}
