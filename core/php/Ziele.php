<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Wege zu Einstellungen der Basis: die eine Tabelle für Hinweise wie „fehlt noch, bitte unter … eintragen“ (Wunsch des Nutzers 21.12.2026:
 * jeder Hinweis führt mit einem Klick genau zum Feld).
 *
 * Zwei Arten, sie zu benutzen:
 *  - Seite baut den Link selbst: View::ziel('sms') bzw. PraxisherzModul::ziel('sms').
 *  - Meldung ist nur Text (Ausnahme, Dienst in Python, JSON-Antwort): den Weg genau so schreiben wie hier in der Spalte „weg“; core.js
 *    (Praxisherz.verlinken) macht daraus überall einen Link – nur für Personen, die dort ein Recht haben. Alle anderen lesen „Bitte den Admin fragen“.
 *
 * Neuer Hinweis auf eine Einstellung ⇒ hier eintragen (Test tests/php/ziele.php prüft, dass es jedes Ziel samt Anker gibt).
 */
final class Ziele {
    /**
     * Kennung => [Weg in Worten, Adresse, Recht ('admin' | Recht der Basis | '' = jede angemeldete Person), Knopftext].
     * „%s“ in Weg/Adresse = Zusatz (z. B. Modul-ID); solche Wege ohne Zusatz führen zur Seite.
     */
    public const ALLE = [
        'einrichtung' => ['Startseite → Einrichtung', '/verwaltung/einrichtung', 'admin', 'Offene Punkte ansehen'],
        // Praxis
        'zeiten' => ['Praxis → Öffnungszeiten', '/verwaltung/zeiten', 'zeiten', 'Öffnungszeiten öffnen'],
        'zeiten-woche' => ['Praxis → Öffnungszeiten → Zeiten', '/verwaltung/zeiten?ansicht=woche', 'zeiten', 'Öffnungszeiten eintragen'],
        'zeiten-praxen' => ['Praxis → Öffnungszeiten → Vertretungspraxen', '/verwaltung/zeiten?ansicht=praxen', 'zeiten', 'Vertretungspraxen öffnen'],
        'zeiten-dienst' => ['Praxis → Öffnungszeiten → Bereitschaftsdienst', '/verwaltung/zeiten?ansicht=dienst', 'zeiten', 'Bereitschaftsdienst öffnen'],
        'zeiten-feiertage' => ['Praxis → Öffnungszeiten → Feiertage', '/verwaltung/zeiten?ansicht=feiertage', 'zeiten', 'Bundesland wählen'],
        'verzeichnis' => ['Praxis → Verzeichnis', '/verwaltung/patienten', 'patienten', 'Verzeichnis öffnen'],
        'verzeichnis-einlesen' => ['Praxis → Verzeichnis → Liste einlesen', '/verwaltung/patienten?ansicht=einlesen', 'patienten', 'Patienten einlesen'],
        'recall' => ['Praxis → Recall', '/verwaltung/recall', 'recall', 'Recall öffnen'],
        'recall-einst' => ['Praxis → Recall → Einstellungen', '/verwaltung/recall?ansicht=einstellungen', 'recall', 'Recall einstellen'],
        'hausbesuche' => ['Praxis → Hausbesuche', '/verwaltung/hausbesuche', 'hausbesuche', 'Hausbesuche öffnen'],
        'hausbesuche-handy' => ['Praxis → Hausbesuche → Handy', '/verwaltung/hausbesuche?ansicht=handy', 'hausbesuche', 'Handy koppeln oder sperren'],
        'hausbesuche-einst' => ['Praxis → Hausbesuche → Einstellungen', '/verwaltung/hausbesuche?ansicht=einstellungen', 'hausbesuche', 'Hausbesuche einstellen'],
        'texte' => ['Praxis → Texte und Signatur', '/verwaltung/texte', 'texte', 'Texte und Signatur öffnen'],
        'uebersichten' => ['Einrichtung → Übersichten', '/verwaltung/uebersichten', 'admin', 'Löschfristen ansehen'],
        'verarbeitungen' => ['Einrichtung → Übersichten → Verarbeitungen', '/verwaltung/verarbeitungen', 'verarbeitungen', 'Verzeichnis öffnen'],
        'signatur-mail' => ['Praxis → Texte und Signatur → E-Mail-Signatur', '/verwaltung/texte#signatur', 'texte', 'Signatur ändern'],
        'ortsvorwahl' => ['Praxis → Verzeichnis → Ortsvorwahl', '/verwaltung/patienten?ansicht=einstellungen#ortsvorwahl', 'patienten', 'Ortsvorwahl eintragen'],
        'antwortvorgabe' => ['Praxis → Verzeichnis → Antworten an Patienten', '/verwaltung/patienten?ansicht=einstellungen#antworten', 'patienten', 'Weg festlegen'],
        'kontaktliste' => ['Praxis → Verzeichnis → Überfällig', '/verwaltung/patienten?ansicht=ueberfaellig', 'patienten', 'Überfälliges ansehen'],
        'kontaktliste-einst' => ['Praxis → Verzeichnis → Einstellungen → Für den nächsten Kontakt', '/verwaltung/patienten?ansicht=einstellungen#kontaktliste', 'patienten', 'Frist ändern'],
        'benutzer' => ['Einrichtung → Benutzer und Gruppen', '/verwaltung/benutzer', 'admin', 'Rechte vergeben'],
        'zustaendigkeiten' => ['Einrichtung → Benutzer und Gruppen → Zuständigkeiten', '/verwaltung/zustaendigkeiten', 'admin', 'Zuständigkeiten öffnen'],
        'vertretung' => ['Einrichtung → Benutzer und Gruppen → Vertretung', '/verwaltung/vertretung', 'admin', 'Vertretung eintragen'],
        'drucker' => ['Einrichtung → Drucker', '/verwaltung/drucker', 'admin', 'Drucker öffnen'],
        'drucker-neu' => ['Einrichtung → Drucker → Drucker hinzufügen', '/verwaltung/drucker?neu=1#neu', 'admin', 'Drucker hinzufügen'],
        'drucker-wahl' => ['Einrichtung → Drucker → „Wofür welcher Drucker?“', '/verwaltung/drucker?bereich=zuordnung', 'admin', 'Drucker auswählen'],
        'drucker-virtuell' => ['Einrichtung → Drucker → Virtuelle Drucker', '/verwaltung/drucker?bereich=virtuell', 'admin', 'Virtuelle Drucker ansehen'],
        'drucker-ordner' => ['Einrichtung → Drucker → Ordner zum Ablegen', '/verwaltung/drucker#ablage', 'admin', 'Ordner einschalten'],
        'drucker-etikett' => ['Einrichtung → Drucker → Etikettendrucker', '/verwaltung/drucker?bereich=zuordnung#rolle-etikett', 'admin', 'Etikettendrucker auswählen'],
        // Praxis und Geräte
        'praxis' => ['Einrichtung → Praxisdaten', '/verwaltung/praxis', 'admin', 'Praxisdaten öffnen'],
        'praxis-internet' => ['Einrichtung → Praxisdaten → Internet', '/verwaltung/praxis?bereich=internet', 'admin', 'Internetadressen eintragen'],
        'praxis-konto' => ['Einrichtung → Praxisdaten → Konto', '/verwaltung/praxis?bereich=konto', 'admin', 'Kontodaten eintragen'],
        'praxis-steuer' => ['Einrichtung → Praxisdaten → Steuer', '/verwaltung/praxis?bereich=steuer', 'admin', 'Steuerangaben eintragen'],
        'praxis-logo' => ['Einrichtung → Praxisdaten → Praxislogo', '/verwaltung/praxis#logo', 'admin', 'Logo hochladen'],
        'plaetze' => ['Einrichtung → Arbeitsplätze', '/hilfe/arbeitsplatz#plaetze', 'admin', 'Arbeitsplätze öffnen'],
        'bereiche' => ['Einrichtung → Arbeitsplätze → Bereiche', '/hilfe/arbeitsplatz?ansicht=bereiche', 'admin', 'Bereiche öffnen'],
        'paket' => ['Einrichtung → Arbeitsplätze → PC einrichten', '/hilfe/arbeitsplatz?einrichten=1#paket', '', 'Diesen PC einrichten'],
        'pcs' => ['Einrichtung → Arbeitsplätze → PCs', '/hilfe/arbeitsplatz#plaetze', 'admin', 'PCs öffnen'],
        'handy-verbinden' => ['Einrichtung → Arbeitsplätze → Handy oder Tablet verbinden', '/hilfe/arbeitsplatz#handy', 'admin', 'QR-Code fürs Handy öffnen'],
        'pc-telefon' => ['Einrichtung → Arbeitsplätze → Bereich und Telefon', '/hilfe/arbeitsplatz#zuordnung', 'admin', 'Telefon zuordnen'],
        'server' => ['Einrichtung → Server', '/verwaltung/server', 'admin', 'Server öffnen'],
        'server-uhr' => ['Einrichtung → Server → Uhrzeit', '/verwaltung/server?bereich=zustand#server-uhr', 'admin', 'Uhrzeit prüfen'],
        'server-neustart' => ['Einrichtung → Server → Neustart', '/verwaltung/server?bereich=neustart', 'admin', 'Server neu starten'],
        'installer' => ['Einrichtung → Server → Installer ausführen', '/verwaltung/server?bereich=neustart#installer', 'admin', 'Befehl ansehen'],
        // Anbindungen
        't2med' => ['Einrichtung → T2med', '/verwaltung/t2med', 'admin', 'T2med einrichten'],
        't2med-adresse' => ['Einrichtung → T2med → FHIR-Adresse', '/verwaltung/t2med#t2-adresse', 'admin', 'Adresse eintragen'],
        't2med-schluessel' => ['Einrichtung → T2med → API-Schlüssel', '/verwaltung/t2med#t2-schluessel', 'admin', 'Schlüssel eintragen'],
        't2med-zertifikat' => ['Einrichtung → T2med → Zertifikat', '/verwaltung/t2med#t2-zertifikat', 'admin', 'Zertifikat prüfen'],
        't2med-geraet' => ['Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte', '/verwaltung/t2med#t2med-geraet', 'admin', 'Jetzt anmelden'],
        't2med-lanr' => ['Einrichtung → T2med → LANR und BSNR', '/verwaltung/t2med#t2-lanr', 'admin', 'LANR eintragen'],
        't2med-zugang' => ['Einrichtung → T2med → Zugang je Modul', '/verwaltung/t2med?reiter=zugang#zugang-%s', 'admin', 'Zugang je Modul öffnen'],
        't2med-aufrufe' => ['Einrichtung → T2med → Drittanbieter', '/verwaltung/t2med?reiter=drittanbieter', 'admin', 'Aufrufadressen ansehen'],
        'verbindungen' => ['Einrichtung → Verbindungen', '/verwaltung/verbindungen', 'admin', 'Verbindungen öffnen'],
        'mail' => ['Einrichtung → Verbindungen → E-Mail', '/verwaltung/verbindungen?v=mail', 'admin', 'E-Mail einrichten'],
        'kim' => ['Einrichtung → Verbindungen → KIM', '/verwaltung/verbindungen?v=kim', 'admin', 'KIM einrichten'],
        'sms' => ['Einrichtung → Verbindungen → SMS', '/verwaltung/verbindungen?v=sms', 'admin', 'SMS einrichten'],
        'letterxpress' => ['Einrichtung → Verbindungen → Letterxpress', '/verwaltung/verbindungen?v=letterxpress', 'admin', 'Briefversand einrichten'],
        'uebersetzung' => ['Einrichtung → Verbindungen → Übersetzung', '/verwaltung/verbindungen?v=uebersetzung', 'admin', 'Übersetzung einrichten'],
        'google' => ['Einrichtung → Verbindungen → Google', '/verwaltung/verbindungen?v=google', 'admin', 'Google verbinden'],
        'ablage' => ['Einrichtung → Verbindungen → Netzwerkspeicher', '/verwaltung/verbindungen?v=ablage', 'admin', 'Netzwerkspeicher eintragen'],
        'ki' => ['Einrichtung → Verbindungen → KI', '/verwaltung/verbindungen?v=ki', 'admin', 'KI einrichten'],
        'grenzen' => ['Einrichtung → Verbindungen → Monatsgrenzen', '/verwaltung/verbindungen?v=grenzen', 'admin', 'Monatsgrenzen öffnen'],
        'guthaben' => ['Einrichtung → Verbindungen → Guthaben-Warnung', '/verwaltung/verbindungen?v=grenzen#guthaben', 'admin', 'Schwelle ändern'],
        'dienste' => ['Einrichtung → Dienste', '/verwaltung/sso', 'admin', 'Dienste öffnen'],
        // System
        'sicherung' => ['Einrichtung → Sicherung', '/verwaltung/sicherung', 'admin', 'Sicherung öffnen'],
        'sicherung-ziel' => ['Einrichtung → Sicherung → Ziel der Sicherung', '/verwaltung/sicherung#ziel', 'admin', 'Ziel wählen'],
        'sicherung-online' => ['Einrichtung → Sicherung → Onlinespeicher', '/verwaltung/sicherung#online', 'admin', 'Onlinespeicher einrichten'],
        'updates' => ['Einrichtung → Updates', '/verwaltung/updates', 'admin', 'Updates öffnen'],
        'signatur' => ['Einrichtung → Updates → Signaturprüfung', '/verwaltung/updates#signatur', 'admin', 'Signaturprüfung öffnen'],
        'lizenz' => ['Einrichtung → Updates → Lizenz', '/verwaltung/lizenz#schluessel', 'admin', 'Schlüssel für die Zuordnungsdatei eintragen'],
        'module' => ['Einrichtung → Module', '/verwaltung/module', 'admin', 'Module öffnen'],
        'modul' => ['Einrichtung → Module → %s', '/verwaltung/module#m-%s', 'admin', 'Modul installieren'],
        'sicherheit' => ['Einrichtung → Sicherheit', '/verwaltung/sicherheit', 'admin', 'Sicherheit öffnen'],
        'schutz' => ['Einrichtung → Sicherheit → Schutz prüfen', '/verwaltung/sicherheit?bereich=schutz', 'admin', 'Schutz prüfen'],
        'virenschutz' => ['Einrichtung → Sicherheit → Virenschutz', '/verwaltung/sicherheit?bereich=viren', 'admin', 'Virenschutz einrichten'],
        'firewall' => ['Einrichtung → Sicherheit → Firewall', '/verwaltung/sicherheit?bereich=firewall', 'admin', 'Firewall öffnen'],
        'karten-t2med' => ['Einrichtung → Sicherheit → Karten → Anmeldung in T2med', '/verwaltung/sicherheit?bereich=karte#karten-t2med', 'admin', 'Anmeldung in T2med einschalten'],
        'karten' => ['Einrichtung → Sicherheit → Karten', '/verwaltung/sicherheit?bereich=karte#karten-an', 'admin', 'Karte einschalten'],
        // Einstellungen der Module, die auch andere Module nennen (Anker stehen in den Modulen)
        'einw-bogen' => ['Fragebogen → Einstellungen → Einwilligung', '/fragebogen/einstellungen#einwilligung', 'admin', 'Bogen einstellen'],
        'fb-briefkasten' => ['Fragebogen → Einstellungen → Briefkasten', '/fragebogen/einstellungen#briefkasten', 'admin', 'Briefkasten verbinden'],
        'fb-bewertung' => ['Fragebogen → Bewertung → Fragen', '/fragebogen/bewertung?ansicht=fragen', 'admin', 'Bewertung einschalten'],
        'signatur-pads' => ['Signatur → Einstellungen → Unterschriftenpads', '/signatur/einstellungen#pads', 'admin', 'Pad einrichten'],
        'signatur-software' => ['Signatur → Einstellungen → Pad-Software', '/signatur/einstellungen#pad', 'admin', 'Pad-Software hochladen'],
        'lehrpraxis' => ['Personal → Team → Lehrpraxis', '/personal/team?ansicht=lehrpraxis', 'admin', 'Lehrpraxis öffnen'],
        'modul-telefon' => ['Einrichtung → Module → Telefon', '/verwaltung/module#m-telefon', 'admin', 'Telefon installieren'],
        // eigenes Konto (alle)
        'handy' => ['Mein Konto → Handynummer', '/konto#k-handy', '', 'Handynummer eintragen'],
        'email' => ['Mein Konto → E-Mail', '/konto#k-email', '', 'E-Mail-Adresse eintragen'],
        'passwort' => ['Mein Konto → Passwort', '/konto#k-passwort', '', 'Passwort ändern'],
        'otp' => ['Mein Konto → Authenticator-App', '/konto#k-otp', '', 'Authenticator-App einrichten'],
        'mein-pc' => ['Mein Konto → Mein Arbeitsplatz', '/konto#arbeitsplatz', '', 'Diesen PC auswählen'],
        'am-handy' => ['Mein Konto → Praxisherz am Handy', '/konto#k-am-handy', '', 'QR-Code fürs Handy öffnen'],
        'konto-t2med' => ['Mein Konto → T2med-Anmeldung', '/konto#k-t2med', '', 'Zugangsdaten hinterlegen'],
    ];

    /** Adresse zu einer Kennung; $zusatz füllt „%s“ (nur Kleinbuchstaben, Ziffern, „-“ und „_“), ohne Zusatz fällt der Anker weg. */
    public static function adresse(string $ziel, string $zusatz = ''): string {
        $a = self::ALLE[$ziel][1] ?? '/';
        if (!str_contains($a, '%s')) return $a;
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,40}$/D', $zusatz) ? sprintf($a, $zusatz) : (string)strtok($a, '#');
    }

    /** @param list<string> $basis Rechte der Basis dieser Person (zeiten, patienten, texte, recall, hausbesuche) */
    public static function darf(string $ziel, bool $admin, array $basis = []): bool {
        $recht = self::ALLE[$ziel][2] ?? 'admin';
        return $admin || $recht === '' || in_array($recht, $basis, true);
    }

    /** Link mit Knopftext; ohne Recht der Satz „Bitte den Admin fragen.“ */
    public static function link(string $ziel, bool $admin, array $basis = [], string $zusatz = '', ?string $text = null): string {
        if (!isset(self::ALLE[$ziel])) return '';
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if (!self::darf($ziel, $admin, $basis)) return '<span class="ziel-fragen">Bitte den Admin fragen.</span>';
        return '<a class="ziel" href="' . $h(self::adresse($ziel, $zusatz)) . '">' . $h($text ?? self::ALLE[$ziel][3]) . '</a>';
    }

    /**
     * Für core.js: Weg in Worten => Adresse (leer = kein Recht). Längere Wege zuerst, damit „… → Verbindungen → KI“ vor „… → Verbindungen“ greift.
     * @param array<string,string> $module Modul-ID => Name (für „Einrichtung → Module → <Name>“)
     * @return array<string,string>
     */
    public static function wege(bool $admin, array $basis = [], array $module = []): array {
        $out = [];
        foreach (self::ALLE as $k => [$weg]) {
            if (str_contains($weg, '%s')) {
                foreach ($module as $id => $name) $out[sprintf($weg, $name)] = self::darf($k, $admin, $basis) ? self::adresse($k, (string)$id) : '';
                continue;
            }
            $out[$weg] = self::darf($k, $admin, $basis) ? self::adresse($k) : '';
        }
        uksort($out, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a) ?: strcmp($a, $b));
        return $out;
    }
}
