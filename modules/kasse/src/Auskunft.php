<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(Config $config): array {
        $tage = (int)$config->get('invoice_inbox', 'max_age_days', 14);
        $buch = Buchhaltung::pdfHalten($config);
        return ['fristen' => [
            ...($buch ? [['was' => 'Bezahlte Rechnungen (PDF), solange die Buchhaltung sie braucht', 'nach' => 'höchstens ' . Buchhaltung::PDF_TAGE . ' Tagen ab der Zahlung', 'link' => Suite::base() . '/settings.php#s-buchhaltung']] : []),
            ['was' => $buch ? 'Übrige Rechnungen im Eingang (PDF)' : 'Rechnungen im Eingang (PDF)', 'nach' => $tage . ' Tagen', 'link' => Suite::base() . '/settings.php#s-invoice_inbox'],
            ['was' => 'Nicht erkannte Rechnungen (PDF)', 'nach' => InboxLog::KEEP_DAYS . ' Tagen', 'link' => ''],
            ['was' => 'Aufrufe der Kasse ohne jede Zahlung (Name, Geburtsdatum, Anschrift)', 'nach' => App::BESUCH_TAGE . ' Tagen', 'link' => ''],
            ['was' => 'Zahlungen, Belege und Stornos', 'nach' => '', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
