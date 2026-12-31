<?php
/**
 * Plugin Name: Praxisherz-Hinweise
 * Description: Zeigt Mitteilungen aus Praxisherz (Vertretung, Impfstoff lieferbar, Sonderöffnungszeiten, freier Text) auf der Homepage an: als Leiste oben, Kasten auf der Startseite, Fenster beim Öffnen oder an der Stelle des Kurzcodes [praxisherz_hinweise].
 * Version: 0.27.0
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * Author: Praxisherz
 * License: MIT
 * Text Domain: praxisherz-hinweise
 *
 * Der Praxisserver schickt die Liste der Mitteilungen per POST an /?rest_route=/praxisherz/v1/hinweise, unterschrieben mit
 * HMAC-SHA256 über „Zeit\nKörper“ (Kopfzeilen X-Praxisherz-Zeit und X-Praxisherz-Signatur). Den Schlüssel erzeugt dieses Plugin;
 * er steht unter Einstellungen → Praxisherz-Hinweise und wird in Praxisherz unter Homepage → Einstellungen eingetragen.
 * Das Plugin speichert nur die Texte der Mitteilungen, keine Daten von Besuchern; es setzt keine Cookies.
 *
 * Online-Anfrage (ab 0.4.0; ab 0.8.0 mehrere Anliegen in einer Anfrage, mehrere Überweisungen und Kachel „Termin buchen“ = Link der Praxis in neuer Seite; ab 0.8.1 Kachel „Feedback“ zur anonymen Bewertung; Kurzcode [praxisherz_anfrage] und schwebender Knopf): Der Browser verschlüsselt das Formular mit dem
 * öffentlichen Schlüssel des Praxisservers (ECDH P-256, HKDF-SHA-256, AES-256-GCM). Das Plugin speichert nur diesen Geheimtext, bis der
 * Praxisserver ihn abholt (POST /?rest_route=/praxisherz/v1/anfragen, unterschrieben wie oben), höchstens 7 Tage. Jede Anfrage ist eine eigene Zeile der
 * Optionstabelle (ab 0.7.0; vorher eine gemeinsame Liste, in der sich gleichzeitige Absendungen überschreiben konnten). Spamschutz ohne
 * Fremddienst: Fangfeld, einmal gültiges Ticket mit Mindestzeit, Rechenaufgabe im Browser, Grenzen je Anschluss (nur als Prüfsumme).
 *
 * Stellen und Bewerbungen (ab 0.11.0, Kurzcode [praxisherz_stellen]): offene Stellen mit Angaben für die Jobsuche (schema.org JobPosting) und
 * Bewerbungsformular. Angaben und bis zu drei PDFs verschlüsselt der Browser; gespeichert wird nur Geheimtext, bis der Praxisserver abholt
 * (POST /?rest_route=/praxisherz/v1/bewerbungen, unterschrieben wie oben), höchstens 14 Tage.
 *
 * Urlaubshinweis in der Online-Anfrage (ab 0.14.0): Ist die Praxis mehrere Tage zu oder beginnt der Urlaub in höchstens drei Tagen, steht das
 * oben im Formular und in der Bestätigung, mit Vertretung und dem Tag, ab dem sich die Praxis meldet. Gerechnet wird im Browser (Seitencache).
 * Texte und Anzeige (ab 0.12.0): Überschriften, Beschriftungen, Einwilligungen und der Platz des Kastens kommen vom Praxisserver (Praxisherz →
 * Homepage → Einstellungen → Texte). Hier wird alles erneut geprüft (nur reiner Text, begrenzte Länge); was fehlt oder ungültig ist, steht im
 * Standardtext aus PRAXISHERZ_TEXTE. Angaben am Kurzcode gehen vor. In WordPress bleiben nur Schlüssel, Signaturschlüssel und der Schalter für die
 * automatische Aktualisierung: Ob die Homepage Programmcode annimmt, darf nie von außen eingestellt werden.
 *
 * Automatische Aktualisierung (ab 0.5.0, abschaltbar unter Einstellungen → Praxisherz-Hinweise): Der Praxisserver schickt eine neuere
 * Fassung dieses Plugins (POST /?rest_route=/praxisherz/v1/plugin, unterschrieben wie oben). Ersetzt werden nur die eigenen Dateien
 * aus PRAXISHERZ_HINWEISE_DATEIEN und nur durch eine höhere Version. Ab 0.7.0 muss das Paket zusätzlich mit dem Signaturschlüssel des
 * Praxisservers (Ed25519) unterschrieben sein. Dessen öffentlichen Teil merkt sich das Plugin bei der ersten Übertragung; der geheime Teil
 * verlässt den Praxisserver nie. Der Schlüssel oben allein genügt damit nicht mehr, um Programmcode einzuspielen.
 *
 * Akuttermin (ab 0.16.0, Kachel im Fenster und Kurzcode [praxisherz_termin], Absage-Seite /?pt): Patienten nehmen eine Zeit, die der Praxisserver vorher bei sich
 * gesperrt hat (POST /?rest_route=/praxisherz/v1/termine). Zwei eigene Tabellen (InnoDB) stellen sicher, dass jede Zeit genau einmal vergeben wird; Angaben zur
 * Person sind auch hier nur Geheimtext. Näheres im Abschnitt „Akuttermin online“ unten. Ab 0.17.0 geht das Absagen über den Link der SMS auch, wenn Akuttermin und
 * Online-Anfrage beide ausgeschaltet sind: Den Link bekommen auch Termine, die das Team vergibt.
 * Ab 0.18.0 zeigt die Seite /?pt Tag und Uhrzeit aus dem Link; Patienten können dort auch verschieben (wenn die Praxis es erlaubt), nach einer Absage der Praxis
 * eine neue Zeit wählen und den Termin in den Handykalender übernehmen. Für dieses Plugin ist beides eine gewöhnliche Buchung.
 * Ab 0.19.0 auch weitere Terminarten: Kachel „Termin buchen“ und Seite /?pb für den Terminlink, den die Praxis verschickt. Näheres im Abschnitt „Weitere Terminarten“.
 *
 * Unterschrift jeder Übertragung (ab 0.15.0): Sobald der Signaturschlüssel gemerkt ist, muss jede Anfrage des Praxisservers zusätzlich damit
 * unterschrieben sein (Kopfzeile X-Praxisherz-Unterschrift, Ed25519 über „praxisherz-uebertragung-v1\nRoute\nZeit\nKörper“). Beim Abholen steht in
 * der Antwort der Prüfwert des hier gespeicherten öffentlichen Schlüssels; passt er nicht, überträgt der Praxisserver neu und meldet es.
 */

if (!defined('ABSPATH')) exit;

define('PRAXISHERZ_HINWEISE_VERSION', '0.27.0');
/** Dateien des Plugins: nur diese ersetzt die automatische Aktualisierung (ab 0.5.0). */
define('PRAXISHERZ_HINWEISE_DATEIEN', ['praxisherz-hinweise.php', 'hinweise.css', 'hinweise.js', 'oeffnung.js', 'anfrage.js', 'anfrage.css', 'readme.txt']);
define('PRAXISHERZ_HINWEISE_ARTEN', ['vertretung', 'impfstoff', 'oeffnungszeiten', 'frei']);
define('PRAXISHERZ_HINWEISE_ORTE', ['leiste', 'kasten', 'fenster', 'kurzcode']);
define('PRAXISHERZ_HINWEISE_MAX_KOERPER', 262144);
define('PRAXISHERZ_HINWEISE_FARBEN', ['blau', 'gruen', 'petrol', 'ocker', 'rot', 'violett', 'grau']);
define('PRAXISHERZ_HINWEISE_FARBE_ZUR_ART', ['vertretung' => 'blau', 'impfstoff' => 'gruen', 'oeffnungszeiten' => 'ocker', 'frei' => 'grau']);
define('PRAXISHERZ_HINWEISE_SYMBOL_ZUR_ART', ['vertretung' => 'praxis', 'impfstoff' => 'spritze', 'oeffnungszeiten' => 'uhr', 'frei' => 'info']);
/** Symbole (gleiche Namen und Pfade wie im Modul Homepage von Praxisherz). */
define('PRAXISHERZ_HINWEISE_SYMBOLE', [
    'keins' => '',
    'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    'achtung' => '<path d="M12 3.5 21.5 20h-19z"/><path d="M12 9.5v5M12 17.2v.1"/>',
    'praxis' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M12 11v6M9 14h6"/>',
    'spritze' => '<path d="M18 2l4 4M20 4l-3 3"/><path d="M17 7l-9.5 9.5-3-3L14 4z"/><path d="M11 7l2 2M8 10l2 2M4.5 19.5l2-2"/>',
    'kalender' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    'uhr' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'telefon' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>',
    'urlaub' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    'herz' => '<path d="M12 20s-7-4.4-9-8.6A4.8 4.8 0 0112 7a4.8 4.8 0 019 4.4C19 15.6 12 20 12 20z"/>',
]);

// ---- Texte (ab 0.12.0) ----------------------------------------------------------------------------------------------------

/**
 * Standardtexte: Kennung => [Text, höchste Länge, Art]. Art 0 = nie leer (sonst Standard), 1 = darf leer sein, 2 = Einwilligung (nie leer,
 * mindestens PRAXISHERZ_TEXT_EINWILLIGUNG Zeichen). Gleiche Liste wie Texte::fuerPlugin im Modul Homepage (Test).
 */
define('PRAXISHERZ_TEXT_EINWILLIGUNG', 20);
// JSON in HTML-Attributen: & " ' < > als \u00XX, weil esc_attr() vorhandene Zeichencodes wie &quot; stehen lässt und der Browser sie sonst im JSON auflöst.
define('PRAXISHERZ_JSON_ATTRIBUT', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS);
define('PRAXISHERZ_TEXTE', [
    'af_knopf' => ['', 60, 1],
    'af_fenster' => ['Anfrage an die Praxis', 80, 0],
    'af_frage' => ['Wie können wir Ihnen helfen?', 100, 0],
    'af_frage_klein' => ['Mehreres möglich.', 60, 1],
    'af_termin' => ['Termin buchen', 40, 0],
    'af_termin_klein' => ['öffnet die Terminbuchung in neuer Seite', 80, 1],
    'af_neu' => ['Ich bin neu in der Praxis', 40, 0],
    'af_neu_klein' => ['Termin zur Erstvorstellung', 80, 1],
    'af_rezept' => ['Rezept', 40, 0],
    'af_rezept_klein' => ['Folgerezept anfragen', 80, 1],
    'af_ueberweisung' => ['Überweisung', 40, 0],
    'af_ueberweisung_klein' => ['zu einer oder mehreren Fachrichtungen', 80, 1],
    'af_sonstiges' => ['Sonstiges', 40, 0],
    'af_sonstiges_klein' => ['Nachricht an die Praxis', 80, 1],
    'af_rezept_frage' => ['Rezept – welche Medikamente?', 100, 0],
    'af_ueberweisung_frage' => ['Überweisung – zu welcher Fachrichtung?', 100, 0],
    'af_sonstiges_frage' => ['Ihr Anliegen', 100, 0],
    'af_abgabe' => ['Wie möchten Sie das Rezept?', 100, 0],
    'af_abgabe_karte' => ['E-Rezept auf die Versichertenkarte', 100, 0],
    'af_abgabe_abholen' => ['In der Praxis abholen', 100, 0],
    'af_ueberweisung_hinweis' => ['Die Überweisung liegt dann zur Abholung in der Praxis bereit.', 200, 1],
    'af_hinweis' => ['Kein Notfallkontakt: Im Notfall 112, außerhalb der Sprechzeiten 116 117. Wir melden uns in der Regel am nächsten Werktag.', 400, 0],
    'af_einwilligung' => ['Ich bin Patientin oder Patient der Praxis und willige ein, dass meine Angaben verschlüsselt an die Praxis übertragen und dort bearbeitet werden.', 800, 2],
    'af_einwilligung_termin' => ['Ich willige ein, dass diese Angaben verschlüsselt an die Praxis übertragen und dort bearbeitet werden.', 800, 2],
    'af_senden' => ['Anfrage senden', 40, 0],
    'af_senden_mehrere' => ['{n} Anliegen senden', 40, 0],
    'af_schloss' => ['verschlüsselt übertragen', 60, 1],
    'af_fertig' => ['Vielen Dank, Ihre Anfrage ist angekommen.', 150, 0],
    'af_nummer' => ['Ihre Vorgangsnummer:', 80, 0],
    'af_fertig_text' => ['Wir melden uns, wenn sie bearbeitet ist.', 300, 1],
    'af_weiter' => ['+ Weiteres Anliegen', 40, 0],
    'af_weiter_klein' => ['„Weiteres Anliegen“ behält Name, Geburtsdatum und Telefon – Sie füllen nur das neue Anliegen aus.', 200, 1],
    'af_wahl' => ['Bitte oben mindestens ein Anliegen ankreuzen.', 200, 0],
    'af_fehler' => ['Die Anfrage ließ sich nicht senden. Bitte erneut versuchen oder rufen Sie uns an.', 300, 0],
    'af_voll' => ['Zurzeit sind keine Online-Anfragen möglich. Bitte rufen Sie uns an.', 300, 0],
    'af_viele' => ['Von diesem Anschluss kamen heute schon viele Anfragen. Bitte rufen Sie uns an.', 300, 0],
    'af_ohne_skript' => ['Für die Online-Anfrage bitte JavaScript einschalten oder rufen Sie uns an.', 300, 0],
    'af_feedback' => ['Praxis bewerten', 40, 0],
    'af_feedback_klein' => ['Lob, Kritik, Anregungen – anonym, öffnet in neuer Seite', 100, 1],
    'oe_titel' => ['Öffnungszeiten', 80, 1],
    'oe_offen' => ['Jetzt geöffnet', 60, 0],
    'oe_pause' => ['Mittagspause', 60, 0],
    'oe_zu' => ['Gerade geschlossen', 60, 0],
    'oe_dienst' => ['Ärztlicher Bereitschaftsdienst', 80, 0],
    'ur_titel' => ['Praxisurlaub', 80, 1],
    'ur_vertretung' => ['Vertretung:', 60, 0],
    'ur_leer' => ['Derzeit ist kein Urlaub geplant.', 200, 0],
    'st_titel' => ['Offene Stellen', 80, 1],
    'st_leer' => ['Zurzeit sind keine Stellen ausgeschrieben. Initiativbewerbungen sind willkommen.', 300, 0],
    'le_titel' => ['Lehrpraxis', 80, 1],
    'le_text' => ['Studierende sind bei uns herzlich willkommen.', 300, 1],
    'le_leer' => ['Zurzeit bieten wir keine Lehrplätze an.', 300, 0],
    'le_woche' => ['nächste freie Woche ab {datum}', 80, 0],
    'le_anfrage' => ['auf Anfrage', 60, 0],
    'le_alle' => ['Zur Übersicht', 60, 0],
    'st_aufgaben' => ['Ihre Aufgaben', 60, 0],
    'st_profil' => ['Ihr Profil', 60, 0],
    'st_bieten' => ['Wir bieten', 60, 0],
    'st_kontakt' => ['Ihre Ansprechperson:', 60, 0],
    'st_alle' => ['Alle Stellen', 60, 0],
    'bw_titel' => ['Jetzt bewerben', 80, 0],
    'bw_senden' => ['Bewerbung senden', 40, 0],
    'bw_einwilligung' => ['Ich bin einverstanden, dass die Praxis meine Angaben und Unterlagen für dieses Bewerbungsverfahren verarbeitet. Bei einer Absage werden sie nach sechs Monaten gelöscht.', 800, 2],
    'bw_hinweis' => ['Ihre Bewerbung wird in Ihrem Browser verschlüsselt; nur die Praxis kann sie lesen.', 300, 1],
    'bw_fertig' => ['Vielen Dank!', 80, 0],
    'bw_fertig_text' => ['Ihre Bewerbung ist bei uns angekommen. Wir melden uns bei Ihnen.', 300, 1],
    'bw_vorname' => ['Vorname', 60, 0],
    'bw_nachname' => ['Nachname', 60, 0],
    'bw_email' => ['E-Mail', 60, 0],
    'bw_telefon' => ['Telefon', 60, 0],
    'bw_handy' => ['Handynummer', 60, 0],
    'bw_uni' => ['Universität', 60, 0],
    'bw_semester' => ['Semester', 60, 0],
    'bw_adresse' => ['Anschrift', 60, 0],
    'bw_famulatur' => ['Die wievielte Famulatur ist es?', 100, 0],
    'bw_wochen' => ['Wann möchten Sie kommen? (nur freie Wochen)', 100, 0],
    'bw_mehr' => ['Weitere Wochen', 60, 0],
    'bw_zeitraum' => ['Wann möchten Sie kommen?', 100, 0],
    'bw_fach' => ['Fachgebiet', 60, 0],
    'bw_monate' => ['Wie viele Monate Weiterbildung haben Sie schon?', 100, 0],
    'bw_ab' => ['Ab wann?', 60, 0],
    'bw_umfang' => ['Umfang', 60, 0],
    'bw_ziele' => ['Ihre persönlichen Ziele', 100, 0],
    'bw_nachricht' => ['Ihre Nachricht', 100, 0],
    'bw_dateien' => ['Lebenslauf und Zeugnisse', 100, 0],
    'bw_unterlagen' => ['Unterlagen', 100, 0],
    'bw_freiwillig' => ['(freiwillig)', 30, 1],
    'le_einwilligung' => ['Ich bin einverstanden, dass die Praxis meine Angaben und Unterlagen für diese Bewerbung und die Planung des Lehrplatzes verarbeitet.', 800, 2],
    'le_fertig_text' => ['Ihre Bewerbung ist bei uns angekommen. Wir prüfen den Zeitraum und melden uns bei Ihnen.', 300, 1],
    'bw_link' => ['Bitte ohne Internetadressen.', 150, 0],
    'bw_woche_fehlt' => ['Bitte mindestens eine Woche wählen.', 150, 0],
    'bw_woche_viele' => ['Bitte höchstens {zahl} Wochen wählen.', 150, 0],
    'bw_datei_link' => ['Bitte die Datei umbenennen, der Name sieht wie eine Internetadresse aus:', 150, 0],
    'bw_fehler' => ['Die Bewerbung ließ sich nicht senden. Bitte erneut versuchen.', 300, 0],
    'bw_voll' => ['Zurzeit sind keine Bewerbungen über die Homepage möglich. Bitte schicken Sie sie per E-Mail.', 300, 0],
    'bw_viele' => ['Von diesem Anschluss kamen heute schon mehrere Bewerbungen. Bitte schicken Sie weitere per E-Mail.', 300, 0],
]);

/** Text vom Praxisserver säubern: eine Zeile reiner Text, keine spitzen Klammern, Steuer- oder unsichtbaren Zeichen; null = Standard. */
function praxisherz_text_pruefen($w, int $max, int $art): ?string {
    if (!is_string($w)) return null;
    $w = wp_check_invalid_utf8($w);
    $w = preg_replace('/[\x00-\x1F\x7F<>\x{0080}-\x{009F}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]+/u', ' ', (string)$w);
    $w = trim(praxisherz_hinweise_text(trim((string)preg_replace('/\s+/u', ' ', (string)$w)), $max));
    if (!preg_match('/[\p{L}\p{N}]/u', $w)) return $art === 1 ? '' : null;
    return $art === 2 && strlen($w) < PRAXISHERZ_TEXT_EINWILLIGUNG ? null : $w;
}

/** Empfangene Texte säubern: nur bekannte Kennungen, nur Abweichungen vom Standard. */
function praxisherz_texte_bereinigen($d): array {
    $o = [];
    foreach (PRAXISHERZ_TEXTE as $k => $t) {
        if (!is_array($d) || !array_key_exists($k, $d)) continue;
        $w = praxisherz_text_pruefen($d[$k], $t[1], $t[2]);
        if ($w !== null && $w !== $t[0]) $o[$k] = $w;
    }
    return $o;
}

/** Text einer Kennung: aus Praxisherz, sonst der Standard. Reiner Text – bei der Ausgabe immer maskieren. */
function praxisherz_text(string $k): string {
    $t = get_option('praxisherz_texte', []);
    return is_array($t) && isset($t[$k]) && is_string($t[$k]) ? $t[$k] : PRAXISHERZ_TEXTE[$k][0];
}

/** Anzeige der Urlaubsliste: Monate im Voraus und Vertretungspraxen (Standard 12, ja). */
function praxisherz_urlaub_anzeige($d): array {
    $m = is_array($d) && is_int($d['monate'] ?? null) ? $d['monate'] : 12;
    return ['monate' => $m >= 1 && $m <= 24 ? $m : 12, 'vertretung' => !is_array($d) || ($d['vertretung'] ?? true) !== false];
}

// ---- Schlüssel ---------------------------------------------------------------------------------------------------------

/** Schlüssel (64 Hexzeichen); wird beim ersten Aufruf erzeugt. */
function praxisherz_hinweise_schluessel(): string {
    $s = (string)get_option('praxisherz_hinweise_schluessel', '');
    if (!preg_match('/^[0-9a-f]{64}$/D', $s)) {
        $s = bin2hex(random_bytes(32));
        update_option('praxisherz_hinweise_schluessel', $s, false);
    }
    return $s;
}

register_activation_hook(__FILE__, 'praxisherz_hinweise_schluessel');
register_uninstall_hook(__FILE__, 'praxisherz_hinweise_entfernen');

function praxisherz_hinweise_entfernen(): void {
    foreach (['praxisherz_hinweise_schluessel', 'praxisherz_hinweise_signaturschluessel', 'praxisherz_hinweise', 'praxisherz_hinweise_zuletzt', 'praxisherz_urlaube', 'praxisherz_hinweise_kasten_ziel', 'praxisherz_hinweise_kasten_lage', 'praxisherz_oeffnung',
        'praxisherz_anfrage', 'praxisherz_bewertung', 'praxisherz_anfrage_geheim', 'praxisherz_anfragen', 'praxisherz_hinweise_auto', 'praxisherz_hinweise_aktualisiert',
        'praxisherz_stellen', 'praxisherz_texte', 'praxisherz_urlaub_anzeige', 'praxisherz_termin'] as $o) delete_option($o);
    foreach ([PRAXISHERZ_ANFRAGE_EINTRAG, PRAXISHERZ_ANFRAGE_TICKET, PRAXISHERZ_ANFRAGE_ZAEHLER, PRAXISHERZ_BEWERBUNG_EINTRAG, PRAXISHERZ_BEWERBUNG_STUECK, PRAXISHERZ_BEWERBUNG_FERTIG] as $praefix) praxisherz_ablage_aelter($praefix, 9999999999);
    global $wpdb;
    foreach (praxisherz_termin_tabellen() as $t) $wpdb->query("DROP TABLE IF EXISTS {$t}");
}

// ---- Empfang ------------------------------------------------------------------------------------------------------------

add_action('rest_api_init', function () {
    register_rest_route('praxisherz/v1', '/hinweise', [
        'methods' => 'POST',
        'callback' => 'praxisherz_hinweise_empfangen',
        // Geprüft wird die Unterschrift im Rückruf (der Praxisserver ist kein WordPress-Benutzer).
        'permission_callback' => '__return_true',
    ]);
    // Online-Anfrage: Ticket und Absenden sind öffentlich (Formular der Besucher), Abholen nur mit Unterschrift des Praxisservers.
    register_rest_route('praxisherz/v1', '/anfrage/ticket', ['methods' => 'GET', 'callback' => 'praxisherz_anfrage_ticket_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/anfrage', ['methods' => 'POST', 'callback' => 'praxisherz_anfrage_empfangen', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/anfragen', ['methods' => 'POST', 'callback' => 'praxisherz_anfragen_abgeben', 'permission_callback' => '__return_true']);
    // Bewerbungen (ab 0.11.0): Ticket, Angaben, Teile der Dateien, Abschluss öffentlich; Abholen nur mit Unterschrift.
    register_rest_route('praxisherz/v1', '/bewerbung/ticket', ['methods' => 'GET', 'callback' => 'praxisherz_bewerbung_ticket_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/bewerbung', ['methods' => 'POST', 'callback' => 'praxisherz_bewerbung_empfangen', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/bewerbung/teil', ['methods' => 'POST', 'callback' => 'praxisherz_bewerbung_teil_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/bewerbung/fertig', ['methods' => 'POST', 'callback' => 'praxisherz_bewerbung_fertig_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/bewerbungen', ['methods' => 'POST', 'callback' => 'praxisherz_bewerbungen_abgeben', 'permission_callback' => '__return_true']);
    // Akuttermin (ab 0.16.0): freie Zeiten und Buchen/Absagen öffentlich; Angebot ersetzen und Buchungen abholen nur mit Unterschrift.
    register_rest_route('praxisherz/v1', '/termin/frei', ['methods' => 'GET', 'callback' => 'praxisherz_termin_frei_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/termin', ['methods' => 'POST', 'callback' => 'praxisherz_termin_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/termin/link', ['methods' => 'POST', 'callback' => 'praxisherz_terminlink_route', 'permission_callback' => '__return_true']);   // ab 0.19.0
    register_rest_route('praxisherz/v1', '/termine', ['methods' => 'POST', 'callback' => 'praxisherz_termine_route', 'permission_callback' => '__return_true']);
    register_rest_route('praxisherz/v1', '/plugin', ['methods' => 'POST', 'callback' => 'praxisherz_hinweise_plugin_route', 'permission_callback' => '__return_true']);
});

/** Unterschrift und Zeit prüfen; liefert null oder den Grund der Ablehnung. */
function praxisherz_hinweise_pruefen(string $koerper, string $zeit, string $signatur, string $schluessel, int $zuletzt, int $jetzt): ?string {
    if (!preg_match('/^[0-9]{9,11}$/D', $zeit)) return 'Zeitangabe fehlt';
    if (abs($jetzt - (int)$zeit) > 300) return 'Uhrzeit von Praxisserver und Homepage weicht mehr als 5 Minuten ab';
    // Eine letzte Übertragung aus der Zukunft stammt von einer früher falsch gehenden Uhr der Homepage und zählt nicht.
    if ((int)$zeit < $zuletzt && $zuletzt <= $jetzt + 300) return 'veraltete Übertragung';
    if (!preg_match('/^[0-9a-f]{64}$/D', $signatur) || !hash_equals(hash_hmac('sha256', $zeit . "\n" . $koerper, $schluessel), $signatur)) return 'Schlüssel stimmt nicht';
    return null;
}

/**
 * Ist die Übertragung mit diesem Signaturschlüssel (64 Hex-Zeichen) unterschrieben? Die Route gehört zum unterschriebenen Text, damit eine
 * Unterschrift nur dort gilt. Kann diese Homepage Unterschriften gar nicht prüfen, bleibt es beim HMAC (sonst käme nichts mehr an).
 */
function praxisherz_hinweise_unterschrieben($anfrage, string $koerper, string $route, string $oeffentlich): bool {
    if (!function_exists('sodium_crypto_sign_verify_detached')) return true;
    $u = strtolower((string)$anfrage->get_header('x_praxisherz_unterschrift'));
    if (!preg_match('/^[0-9a-f]{128}$/D', $u) || !preg_match('/^[0-9a-f]{64}$/D', $oeffentlich)) return false;
    try {
        return sodium_crypto_sign_verify_detached(hex2bin($u), "praxisherz-uebertragung-v1\n" . $route . "\n" . $anfrage->get_header('x_praxisherz_zeit') . "\n" . $koerper, hex2bin($oeffentlich));
    } catch (Throwable $e) {
        return false;
    }
}

/** Anfrage des Praxisservers prüfen: Uhrzeit und HMAC, dazu die Unterschrift, sobald ein Signaturschlüssel gemerkt ist. null oder Grund der Ablehnung. */
function praxisherz_hinweise_ablehnen($anfrage, string $koerper, string $route, int $zuletzt = 0): ?string {
    $grund = praxisherz_hinweise_pruefen($koerper, (string)$anfrage->get_header('x_praxisherz_zeit'), strtolower((string)$anfrage->get_header('x_praxisherz_signatur')),
        praxisherz_hinweise_schluessel(), $zuletzt, time());
    $gemerkt = praxisherz_hinweise_signaturschluessel();
    if ($grund !== null || $gemerkt === '' || praxisherz_hinweise_unterschrieben($anfrage, $koerper, $route, $gemerkt)) return $grund;
    return 'anderer Signaturschlüssel. In WordPress: Einstellungen → Praxisherz-Hinweise → „Signaturschlüssel neu lernen“';
}

/** Prüfwert des gespeicherten öffentlichen Schlüssels (Online-Anfrage bzw. Bewerbungen) für den Vergleich im Praxisserver, '' = keiner. */
function praxisherz_hinweise_pruefwert(string $option): string {
    $d = get_option($option, null);
    return is_array($d) && is_string($d['schluessel'] ?? null) && $d['schluessel'] !== '' ? hash('sha256', $d['schluessel']) : '';
}

function praxisherz_hinweise_text($w, int $max): string {
    if (!is_string($w)) return '';
    $w = wp_check_invalid_utf8($w);
    $w = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $w);
    return function_exists('mb_substr') ? mb_substr((string)$w, 0, $max) : substr((string)$w, 0, $max);
}

function praxisherz_hinweise_datum($w): string {
    return is_string($w) && preg_match('/^20[0-9]{2}-[01][0-9]-[0-3][0-9]$/D', $w) ? $w : '';
}

/** Zeilen zum Bereitschaftsdienst (ab 0.13.0): höchstens 40 (ein Dienstplan nach Datum hat viele), je reiner Text einer Zeile. */
function praxisherz_hinweise_zeilen($l): array {
    $o = [];
    foreach (is_array($l) ? array_slice($l, 0, 40) : [] as $z) {
        $z = trim((string)preg_replace('/\s+/u', ' ', praxisherz_hinweise_text($z, 800)));
        if ($z !== '') $o[] = $z;
    }
    return $o;
}

/** Empfangene Liste säubern (nur bekannte Felder, Längen begrenzt); null bei falschem Aufbau. */
function praxisherz_hinweise_bereinigen($daten): ?array {
    if (!is_array($daten) || ($daten['format'] ?? null) !== 1 || !is_array($daten['hinweise'] ?? null)) return null;
    $out = [];
    foreach (array_slice($daten['hinweise'], 0, 50) as $h) {
        if (!is_array($h) || !is_string($h['id'] ?? null) || !preg_match('/^m[0-9]{1,9}$/D', $h['id'])) continue;
        if (!in_array($h['art'] ?? '', PRAXISHERZ_HINWEISE_ARTEN, true)) continue;
        $orte = array_values(array_intersect(PRAXISHERZ_HINWEISE_ORTE, is_array($h['orte'] ?? null) ? $h['orte'] : []));
        if (!$orte) continue;
        $punkte = [];
        foreach (array_slice(is_array($h['punkte'] ?? null) ? $h['punkte'] : [], 0, 31) as $p) {
            $p = praxisherz_hinweise_text($p, 300);
            if ($p !== '') $punkte[] = $p;
        }
        $out[] = ['id' => $h['id'], 'art' => $h['art'], 'titel' => praxisherz_hinweise_text($h['titel'] ?? '', 200), 'kurz' => praxisherz_hinweise_text($h['kurz'] ?? '', 600),
            'text' => praxisherz_hinweise_text($h['text'] ?? '', 1000), 'punkte' => $punkte, 'liste' => praxisherz_hinweise_text($h['liste'] ?? '', 60),
            'bereitschaft' => praxisherz_hinweise_zeilen($h['bereitschaft'] ?? null), 'von' => praxisherz_hinweise_datum($h['von'] ?? ''),
            'bis' => praxisherz_hinweise_datum($h['bis'] ?? ''), 'orte' => $orte,
            'farbe' => in_array($h['farbe'] ?? '', PRAXISHERZ_HINWEISE_FARBEN, true) ? $h['farbe'] : PRAXISHERZ_HINWEISE_FARBE_ZUR_ART[$h['art']],
            'symbol' => is_string($h['symbol'] ?? null) && array_key_exists($h['symbol'], PRAXISHERZ_HINWEISE_SYMBOLE) ? $h['symbol'] : PRAXISHERZ_HINWEISE_SYMBOL_ZUR_ART[$h['art']]];
    }
    return $out;
}

// ---- Öffnungszeiten-Karte ------------------------------------------------------------------------------------------------

define('PRAXISHERZ_OEFFNUNG_TAGE', ['mo' => 'Mo', 'di' => 'Di', 'mi' => 'Mi', 'do' => 'Do', 'fr' => 'Fr', 'sa' => 'Sa', 'so' => 'So']);

function praxisherz_oeffnung_uhr($w): bool { return is_string($w) && preg_match('/^([01]\d|2[0-4]):[0-5]\d$/D', $w) === 1; }

/** Liste von Zeitfenstern [[von, bis], …] säubern (höchstens vier). */
function praxisherz_oeffnung_fenster($l): array {
    $out = [];
    foreach (array_slice(is_array($l) ? $l : [], 0, 4) as $f) {
        if (is_array($f) && count($f) === 2 && praxisherz_oeffnung_uhr($f[0] ?? null) && praxisherz_oeffnung_uhr($f[1] ?? null) && $f[0] < $f[1]) $out[] = [$f[0], $f[1]];
    }
    return $out;
}

function praxisherz_oeffnung_praxis($p): ?array {
    if (!is_array($p)) return null;
    $out = [];
    foreach (['name' => 120, 'strasse' => 120, 'ort' => 80, 'telefon' => 40, 'zusatz' => 200] as $f => $max) $out[$f] = praxisherz_hinweise_text($p[$f] ?? '', $max);
    return $out['name'] !== '' ? $out : null;
}

function praxisherz_oeffnung_dienst($r, bool $mitTag): ?array {
    if (!is_array($r) || !praxisherz_oeffnung_uhr($r['von'] ?? null) || !praxisherz_oeffnung_uhr($r['bis'] ?? null)) return null;
    $p = praxisherz_oeffnung_praxis($r['praxis'] ?? null);
    if (!$p) return null;
    $out = ['von' => $r['von'], 'bis' => $r['bis'], 'praxis' => $p];
    if ($mitTag) {
        if (!isset(PRAXISHERZ_OEFFNUNG_TAGE[$r['tag'] ?? ''])) return null;
        $out = ['tag' => $r['tag']] + $out;
    }
    return $out;
}

/** Daten der Öffnungszeiten-Karte säubern; null = keine Karte. */
function praxisherz_oeffnung_bereinigen($d): ?array {
    if (!is_array($d)) return null;
    $woche = [];
    foreach (PRAXISHERZ_OEFFNUNG_TAGE as $t => $_) $woche[$t] = praxisherz_oeffnung_fenster($d['woche'][$t] ?? []);
    $tage = [];
    foreach (array_slice(is_array($d['tage'] ?? null) ? $d['tage'] : [], 0, 500, true) as $datum => $t) {
        if (!praxisherz_hinweise_datum((string)$datum) || !is_array($t)) continue;
        $vertretung = array_values(array_filter(array_map('praxisherz_oeffnung_praxis', array_slice(is_array($t['vertretung'] ?? null) ? $t['vertretung'] : [], 0, 10))));
        $tage[$datum] = ['zeiten' => praxisherz_oeffnung_fenster($t['zeiten'] ?? []), 'grund' => praxisherz_hinweise_text($t['grund'] ?? '', 80), 'feiertag' => ($t['feiertag'] ?? false) === true, 'vertretung' => $vertretung];
    }
    $dienste = ['woche' => [], 'feiertag' => [], 'tage' => []];
    $quelle = is_array($d['dienste'] ?? null) ? $d['dienste'] : [];
    foreach (array_slice(is_array($quelle['woche'] ?? null) ? $quelle['woche'] : [], 0, 100) as $r) if ($x = praxisherz_oeffnung_dienst($r, true)) $dienste['woche'][] = $x;
    foreach (array_slice(is_array($quelle['feiertag'] ?? null) ? $quelle['feiertag'] : [], 0, 20) as $r) if ($x = praxisherz_oeffnung_dienst($r, false)) $dienste['feiertag'][] = $x;
    foreach (array_slice(is_array($quelle['tage'] ?? null) ? $quelle['tage'] : [], 0, 200, true) as $datum => $l) {
        if (!praxisherz_hinweise_datum((string)$datum) || !is_array($l)) continue;
        foreach (array_slice($l, 0, 10) as $r) if ($x = praxisherz_oeffnung_dienst($r, false)) $dienste['tage'][$datum][] = $x;
    }
    return ['woche' => $woche, 'tage' => $tage, 'dienste' => $dienste, 'notdienst' => praxisherz_hinweise_text($d['notdienst'] ?? '', 160)];
}

/** Wochentabelle: gleiche Zeiten zusammengefasst („Mo, Di, Do“). */
function praxisherz_oeffnung_gruppen(array $woche): array {
    $gruppen = [];
    foreach (PRAXISHERZ_OEFFNUNG_TAGE as $t => $_) {
        $z = $woche[$t] ?? [];
        $text = $z ? implode(', ', array_map(function ($f) { return $f[0] . '–' . $f[1]; }, $z)) . ' Uhr' : 'geschlossen';
        $gruppen[$text][] = $t;
    }
    $out = [];
    foreach ($gruppen as $text => $tage) $out[] = ['tage' => $tage, 'label' => implode(', ', array_map(function ($t) { return PRAXISHERZ_OEFFNUNG_TAGE[$t]; }, $tage)), 'text' => $text];
    return $out;
}

/** Karte: Zustand und Bereitschaftsdienst füllt oeffnung.js, die Wochentabelle steht immer da (auch ohne Skript). */
function praxisherz_oeffnung_karte(?array $d, ?string $titel = null): string {
    if (!$d) return '';
    $titel = $titel ?? praxisherz_text('oe_titel');
    // Eigene Beschriftungen (offen, Pause, zu, Bereitschaftsdienst) setzt oeffnung.js als reinen Text ein.
    $d['texte'] = [];
    foreach (['offen', 'pause', 'zu', 'dienst'] as $k) $d['texte'][$k] = praxisherz_text('oe_' . $k);
    $o = '<div class="ph-oeffnung" data-oeffnung="' . esc_attr((string)json_encode($d, PRAXISHERZ_JSON_ATTRIBUT)) . '">'
        . ($titel !== '' ? '<h3 class="ph-oe-titel">' . esc_html($titel) . '</h3>' : '')
        . '<div class="ph-oe-status" hidden></div><div class="ph-oe-dienst" hidden></div><table class="ph-oe-woche"><tbody>';
    foreach (praxisherz_oeffnung_gruppen($d['woche']) as $g) {
        $o .= '<tr data-tage="' . esc_attr(implode(' ', $g['tage'])) . '"><th scope="row">' . esc_html($g['label']) . '</th><td>' . esc_html($g['text']) . '</td></tr>';
    }
    $o .= '</tbody></table>';
    if ($d['notdienst'] !== '') $o .= '<p class="ph-oe-notdienst">' . esc_html($d['notdienst']) . '</p>';
    return $o . '</div>';
}

add_shortcode('praxisherz_oeffnungszeiten', function ($attr = []) {
    $titel = is_array($attr) && isset($attr['titel']) ? praxisherz_hinweise_text((string)$attr['titel'], 80) : null;
    $d = get_option('praxisherz_oeffnung', null);
    return praxisherz_oeffnung_karte(is_array($d) ? $d : null, $titel);
});

/** Praxisurlaube (ab 0.10.0): Liste säubern; nur bekannte Felder, Längen begrenzt. */
function praxisherz_urlaube_bereinigen($d): array {
    $o = [];
    foreach (is_array($d) ? array_slice($d, 0, 40) : [] as $u) {
        if (!is_array($u)) continue;
        $von = praxisherz_hinweise_datum($u['von'] ?? null);
        $bis = praxisherz_hinweise_datum($u['bis'] ?? null);
        if ($von === '' || $bis === '' || $bis < $von) continue;
        $praxen = [];
        foreach (is_array($u['vertretung'] ?? null) ? array_slice($u['vertretung'], 0, 6) : [] as $p) {
            $name = is_array($p) ? praxisherz_hinweise_text($p['name'] ?? '', 120) : '';
            if ($name !== '') $praxen[] = ['name' => $name, 'telefon' => praxisherz_hinweise_text($p['telefon'] ?? '', 40)];
        }
        $o[] = ['von' => $von, 'bis' => $bis, 'titel' => praxisherz_hinweise_text($u['titel'] ?? '', 80), 'vertretung' => $praxen, 'bereitschaft' => praxisherz_hinweise_zeilen($u['bereitschaft'] ?? null)];
    }
    return $o;
}

/** Liste der Praxisurlaube von $heute an für $monate Monate; '' ohne Urlaub im Zeitraum und ohne Überschrift. */
function praxisherz_urlaube_liste(array $urlaube, int $monate, string $titel, bool $vertretung, string $heute): string {
    $monate = max(1, min(24, $monate));
    $ende = date('Y-m-d', (int)strtotime($heute . ' 12:00:00 +' . $monate . ' months'));
    $tag = static function (string $d): string { return substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.' . substr($d, 0, 4); };
    $zeilen = '';
    foreach ($urlaube as $u) {
        if ($u['bis'] < $heute || $u['von'] > $ende) continue;
        $zeilen .= '<li><strong>' . esc_html($u['von'] === $u['bis'] ? $tag($u['von']) : $tag($u['von']) . ' bis ' . $tag($u['bis'])) . '</strong>' . ($u['titel'] !== '' ? ' <span class="ph-ur-grund">' . esc_html($u['titel']) . '</span>' : '');
        if ($vertretung && $u['vertretung']) {
            $namen = [];
            foreach ($u['vertretung'] as $p) $namen[] = esc_html($p['name']) . ($p['telefon'] !== '' ? ', Tel. ' . esc_html($p['telefon']) : '');
            $zeilen .= '<br><span class="ph-ur-vertretung">' . esc_html(praxisherz_text('ur_vertretung')) . ' ' . implode('; ', $namen) . '</span>';
        }
        // Bereitschaftsdienst an Wochenenden und Feiertagen (fehlt in Daten, die vor 0.13.0 gespeichert wurden)
        if ($vertretung) foreach ($u['bereitschaft'] ?? [] as $z) $zeilen .= '<br><span class="ph-ur-vertretung">' . esc_html($z) . '</span>';
        $zeilen .= '</li>';
    }
    $kopf = $titel !== '' ? '<h3 class="ph-ur-titel">' . esc_html($titel) . '</h3>' : '';
    if ($zeilen === '') return $kopf === '' ? '' : '<div class="ph-urlaube">' . $kopf . '<p>' . esc_html(praxisherz_text('ur_leer')) . '</p></div>';
    return '<div class="ph-urlaube">' . $kopf . '<ul class="ph-ur-liste">' . $zeilen . '</ul></div>';
}

add_shortcode('praxisherz_urlaube', function ($attr = []) {
    $attr = is_array($attr) ? $attr : [];
    $titel = isset($attr['titel']) ? praxisherz_hinweise_text((string)$attr['titel'], 80) : praxisherz_text('ur_titel');
    $e = praxisherz_urlaub_anzeige(get_option('praxisherz_urlaub_anzeige', null));
    $d = get_option('praxisherz_urlaube', []);
    $heute = function_exists('wp_date') ? wp_date('Y-m-d') : date('Y-m-d');
    return praxisherz_urlaube_liste(is_array($d) ? $d : [], isset($attr['monate']) ? (int)$attr['monate'] : $e['monate'], $titel,
        isset($attr['vertretung']) ? strtolower((string)$attr['vertretung']) !== 'nein' : $e['vertretung'], (string)$heute);
});

function praxisherz_hinweise_empfangen($anfrage) {
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > PRAXISHERZ_HINWEISE_MAX_KOERPER) return new WP_REST_Response(['ok' => false, 'message' => 'zu groß'], 413);
    $grund = praxisherz_hinweise_ablehnen($anfrage, $koerper, 'hinweise', (int)get_option('praxisherz_hinweise_zuletzt', 0));
    if ($grund !== null) return new WP_REST_Response(['ok' => false, 'message' => $grund], 403);
    $daten = json_decode($koerper, true);
    $signatur = is_array($daten) && is_string($daten['signatur'] ?? null) && praxisherz_hinweise_unterschrieben($anfrage, $koerper, 'hinweise', $daten['signatur']) ? $daten['signatur'] : null;
    $hinweise = praxisherz_hinweise_bereinigen($daten);
    if ($hinweise === null) return new WP_REST_Response(['ok' => false, 'message' => 'unbekanntes Format'], 400);
    update_option('praxisherz_hinweise', ['empfangen' => time(), 'hinweise' => $hinweise], true);
    $oeffnung = praxisherz_oeffnung_bereinigen($daten['oeffnung'] ?? null);
    if ($oeffnung) update_option('praxisherz_oeffnung', $oeffnung, true); else delete_option('praxisherz_oeffnung');
    update_option('praxisherz_urlaube', praxisherz_urlaube_bereinigen($daten['urlaube'] ?? null), true);
    $anfrage = praxisherz_anfrage_bereinigen($daten['anfrage'] ?? null);
    if ($anfrage) update_option('praxisherz_anfrage', $anfrage, true); else delete_option('praxisherz_anfrage');
    $bewertung = praxisherz_bewertung_bereinigen($daten['bewertung'] ?? null);
    if ($bewertung) update_option('praxisherz_bewertung', $bewertung, true); else delete_option('praxisherz_bewertung');
    $stellen = praxisherz_stellen_bereinigen($daten['stellen'] ?? null);
    if ($stellen) update_option('praxisherz_stellen', $stellen, true); else delete_option('praxisherz_stellen');
    // Texte und Anzeige (ab 0.12.0): fehlen sie, gelten die Standardtexte. Der Platz des Kastens bleibt, bis der Praxisserver einen schickt.
    update_option('praxisherz_texte', praxisherz_texte_bereinigen($daten['texte'] ?? null), true);
    update_option('praxisherz_urlaub_anzeige', praxisherz_urlaub_anzeige($daten['urlaub_anzeige'] ?? null), true);
    $kasten = $daten['kasten'] ?? null;
    if (is_array($kasten) && is_string($kasten['ziel'] ?? null) && praxisherz_hinweise_ziel_gueltig($kasten['ziel']) && in_array($kasten['lage'] ?? null, PRAXISHERZ_HINWEISE_LAGEN, true)) {
        update_option('praxisherz_hinweise_kasten_ziel', $kasten['ziel'], true);
        update_option('praxisherz_hinweise_kasten_lage', $kasten['lage'], true);
    }
    [$ziel, $lage] = praxisherz_hinweise_kasten_stelle();
    update_option('praxisherz_hinweise_zuletzt', (int)$daten['zeit'], false);
    praxisherz_hinweise_cache_leeren();
    // Version und Schalter der automatischen Aktualisierung: danach schickt der Praxisserver bei Bedarf eine neuere Fassung.
    return new WP_REST_Response(['ok' => true, 'anzahl' => count($hinweise), 'plugin' => PRAXISHERZ_HINWEISE_VERSION, 'auto' => praxisherz_hinweise_auto(),
        'signatur' => praxisherz_hinweise_signatur_merken($signatur), 'kasten' => ['ziel' => $ziel, 'lage' => $lage],
        'schluessel' => ['anfrage' => praxisherz_hinweise_pruefwert('praxisherz_anfrage'), 'bewerbung' => praxisherz_hinweise_pruefwert('praxisherz_stellen')]], 200);
}

/** Seitencache gängiger Plugins leeren, damit die Änderung sofort sichtbar ist. */
function praxisherz_hinweise_cache_leeren(): void {
    if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();          // WP Super Cache
    if (function_exists('w3tc_flush_all')) w3tc_flush_all();                      // W3 Total Cache
    if (function_exists('rocket_clean_domain')) rocket_clean_domain();            // WP Rocket
    do_action('litespeed_purge_all');                                            // LiteSpeed Cache
    if (function_exists('wp_cache_flush')) wp_cache_flush();
}

// ---- Ausgabe ------------------------------------------------------------------------------------------------------------

function praxisherz_hinweise_heute(): string {
    return function_exists('wp_date') ? wp_date('Y-m-d') : current_time('Y-m-d');
}

/** Mitteilungen für einen Ort (auch solche außerhalb des Zeitraums; sie bekommen „hidden“, das Skript prüft im Browser erneut). */
function praxisherz_hinweise_fuer(string $ort): array {
    $d = get_option('praxisherz_hinweise', []);
    $out = [];
    foreach (is_array($d) && is_array($d['hinweise'] ?? null) ? $d['hinweise'] : [] as $h) if (in_array($ort, $h['orte'], true)) $out[] = $h;
    return $out;
}

function praxisherz_hinweise_sichtbar(array $h, string $heute): bool {
    return ($h['von'] === '' || $h['von'] <= $heute) && ($h['bis'] === '' || $h['bis'] >= $heute);
}

function praxisherz_hinweise_svg(string $symbol): string {
    $pfad = PRAXISHERZ_HINWEISE_SYMBOLE[$symbol] ?? '';
    return $pfad === '' ? '' : '<svg class="ph-symbol" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $pfad . '</svg>';
}

function praxisherz_hinweise_html(array $h, string $ort, ?string $heute = null): string {
    $heute = $heute ?? praxisherz_hinweise_heute();
    // Ältere Übertragungen (Plugin 0.1) ohne Farbe und Symbol: passend zur Art.
    $farbe = $h['farbe'] ?? (PRAXISHERZ_HINWEISE_FARBE_ZUR_ART[$h['art']] ?? 'grau');
    $svg = praxisherz_hinweise_svg($h['symbol'] ?? (PRAXISHERZ_HINWEISE_SYMBOL_ZUR_ART[$h['art']] ?? 'keins'));
    $attr = ' class="ph-hinweis ph-' . esc_attr($ort) . ' ph-art-' . esc_attr($h['art']) . ' ph-farbe-' . esc_attr($farbe) . '" data-id="' . esc_attr($h['id']) . '" data-von="' . esc_attr($h['von'])
        // Fenster erst durch das Skript (Schließen braucht es ohnehin).
        . '" data-bis="' . esc_attr($h['bis']) . '"' . ($ort !== 'fenster' && praxisherz_hinweise_sichtbar($h, $heute) ? '' : ' hidden');
    if ($ort === 'leiste') return '<div' . $attr . ' role="note">' . $svg . '<span class="ph-kurz">' . esc_html($h['kurz']) . '</span></div>';
    $inhalt = '';
    if ($h['titel'] !== '') $inhalt .= '<strong class="ph-titel" id="ph-titel-' . esc_attr($ort . '-' . $h['id']) . '">' . $svg . '<span>' . esc_html($h['titel']) . '</span></strong>';
    // Ab 0.9.1: mit Überschrift der Liste („Vertretungspraxen:“) erst der Text, dann Überschrift und Punkte.
    $titel = (string)($h['liste'] ?? '');
    $liste = $h['punkte'] ? ($titel !== '' ? '<p class="ph-liste">' . esc_html($titel) . '</p>' : '') . '<ul class="ph-punkte"><li>' . implode('</li><li>', array_map('esc_html', $h['punkte'])) . '</li></ul>' : '';
    $text = $h['text'] !== '' ? '<p class="ph-text">' . nl2br(esc_html($h['text'])) . '</p>' : '';
    $inhalt .= $titel !== '' ? $text . $liste : $liste . $text;
    // Ab 0.13.0: Bereitschaftsdienst an Wochenenden und Feiertagen als eigener Punkt (fehlt in älteren gespeicherten Daten).
    $dienst = is_array($h['bereitschaft'] ?? null) ? $h['bereitschaft'] : [];
    if ($dienst) $inhalt .= '<p class="ph-liste">' . esc_html(praxisherz_text('oe_dienst')) . ':</p><ul class="ph-punkte"><li>' . implode('</li><li>', array_map('esc_html', $dienst)) . '</li></ul>';
    if ($ort === 'fenster') {
        $stand = substr(md5($h['kurz'] . $h['text'] . $titel . implode('|', $h['punkte']) . implode('|', $dienst)), 0, 8);
        return '<div' . $attr . ' data-stand="' . $stand . '" role="dialog" aria-modal="true" aria-labelledby="ph-titel-fenster-' . esc_attr($h['id']) . '">'
            . '<div class="ph-fenster-box"><button type="button" class="ph-zu" aria-label="Schließen">&times;</button>' . $inhalt . '</div></div>';
    }
    return '<div' . $attr . '>' . $inhalt . '</div>';
}

function praxisherz_hinweise_block(string $ort, string $klasse = '', string $attribute = ''): string {
    $liste = praxisherz_hinweise_fuer($ort);
    if (!$liste) return '';
    $html = '';
    foreach ($liste as $h) $html .= praxisherz_hinweise_html($h, $ort);
    return '<div class="ph-block ph-block-' . esc_attr($ort) . ($klasse !== '' ? ' ' . esc_attr($klasse) : '') . '"' . $attribute . '>' . $html . '</div>';
}

define('PRAXISHERZ_HINWEISE_LAGEN', ['vor', 'anfang', 'ende', 'nach']);

/** Selektor für den Kasten: nur einfache Zeichen, höchstens 200 (gleiche Regel wie Texte::ZIEL im Modul). */
function praxisherz_hinweise_ziel_gueltig(string $ziel): bool { return preg_match('/^[A-Za-z0-9#.\-_ >:\[\]=",*]{0,200}$/D', $ziel) === 1; }

/** Stelle für den Kasten: CSS-Selektor (leer = automatisch) und Lage dazu; eingestellt in Praxisherz (bis 0.11.x hier in WordPress). */
function praxisherz_hinweise_kasten_stelle(): array {
    $ziel = (string)get_option('praxisherz_hinweise_kasten_ziel', '');
    $lage = (string)get_option('praxisherz_hinweise_kasten_lage', 'anfang');
    return [praxisherz_hinweise_ziel_gueltig($ziel) ? $ziel : '', in_array($lage, PRAXISHERZ_HINWEISE_LAGEN, true) ? $lage : 'anfang'];
}

add_action('wp_enqueue_scripts', function () {
    $d = get_option('praxisherz_hinweise', []);
    $oeffnung = get_option('praxisherz_oeffnung', null);
    if (praxisherz_anfrage_einstellungen() || praxisherz_stellen_einstellungen() || praxisherz_termin_einstellungen()) {   // alle drei nutzen dieselben Dateien
        wp_enqueue_style('praxisherz-anfrage', plugins_url('anfrage.css', __FILE__), [], PRAXISHERZ_HINWEISE_VERSION);
        wp_enqueue_script('praxisherz-anfrage', plugins_url('anfrage.js', __FILE__), [], PRAXISHERZ_HINWEISE_VERSION, true);
    }
    if (empty($d['hinweise']) && empty($oeffnung) && !praxisherz_bewertung_einstellungen() && !praxisherz_anfrage_knopf_teile()) return;   // die Lage der Knöpfe unten steht in hinweise.css
    wp_enqueue_style('praxisherz-hinweise', plugins_url('hinweise.css', __FILE__), [], PRAXISHERZ_HINWEISE_VERSION);
    if (!empty($d['hinweise'])) wp_enqueue_script('praxisherz-hinweise', plugins_url('hinweise.js', __FILE__), [], PRAXISHERZ_HINWEISE_VERSION, true);
    if (!empty($oeffnung)) wp_enqueue_script('praxisherz-oeffnung', plugins_url('oeffnung.js', __FILE__), [], PRAXISHERZ_HINWEISE_VERSION, true);
});

$GLOBALS['praxisherz_hinweise_leiste'] = false;
add_action('wp_body_open', function () {
    $GLOBALS['praxisherz_hinweise_leiste'] = true;
    echo praxisherz_hinweise_block('leiste'); // phpcs:ignore WordPress.Security.EscapeOutput -- in praxisherz_hinweise_html maskiert
});

add_action('wp_footer', function () {
    // Themes ohne wp_body_open: Leiste hier ausgeben, das Skript setzt sie an den Anfang der Seite.
    if (!$GLOBALS['praxisherz_hinweise_leiste']) echo praxisherz_hinweise_block('leiste', 'ph-nachreichen'); // phpcs:ignore WordPress.Security.EscapeOutput
    echo praxisherz_hinweise_block('fenster'); // phpcs:ignore WordPress.Security.EscapeOutput
    echo praxisherz_unten(); // phpcs:ignore WordPress.Security.EscapeOutput -- in praxisherz_anfrage_formular und praxisherz_bewertung_knopf maskiert
    // Startseiten, die das Theme selbst zusammenbaut (ohne den Inhalt einer Seite): Kasten hier ausgeben, das Skript setzt ihn an
    // die eingestellte Stelle bzw. automatisch nach den ersten Abschnitt.
    if (!$GLOBALS['praxisherz_hinweise_kasten'] && is_front_page()) {
        $GLOBALS['praxisherz_hinweise_kasten'] = true;
        [$ziel, $lage] = praxisherz_hinweise_kasten_stelle();
        echo praxisherz_hinweise_block('kasten', 'ph-nachreichen-kasten', ' hidden data-ziel="' . esc_attr($ziel) . '" data-lage="' . esc_attr($lage) . '"'); // phpcs:ignore WordPress.Security.EscapeOutput
    }
});

$GLOBALS['praxisherz_hinweise_kasten'] = false;
add_filter('the_content', function ($inhalt) {
    // Nur auf einer statischen Startseite (Seite) und ohne eingestellte Stelle; sonst setzt das Skript den Kasten.
    if ($GLOBALS['praxisherz_hinweise_kasten'] || !is_front_page() || !is_page() || !in_the_loop() || !is_main_query() || praxisherz_hinweise_kasten_stelle()[0] !== '') return $inhalt;
    $GLOBALS['praxisherz_hinweise_kasten'] = true;
    return praxisherz_hinweise_block('kasten') . $inhalt;
}, 5);

add_shortcode('praxisherz_hinweise', function () {
    return praxisherz_hinweise_block('kurzcode');
});

// ---- Einstellungsseite --------------------------------------------------------------------------------------------------

add_action('admin_menu', function () {
    add_options_page('Praxisherz-Hinweise', 'Praxisherz-Hinweise', 'manage_options', 'praxisherz-hinweise', 'praxisherz_hinweise_seite');
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=praxisherz-hinweise')) . '">Einstellungen</a>');
    return $links;
});

add_action('admin_post_praxisherz_hinweise_neuer_schluessel', function () {
    if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
    check_admin_referer('praxisherz_hinweise_neuer_schluessel');
    update_option('praxisherz_hinweise_schluessel', '', false);
    delete_option('praxisherz_hinweise_signaturschluessel');   // neuer Schlüssel = neue Verbindung: der Signaturschlüssel wird neu gelernt
    praxisherz_hinweise_schluessel();
    wp_safe_redirect(admin_url('options-general.php?page=praxisherz-hinweise&neu=1'));
    exit;
});

add_action('admin_post_praxisherz_hinweise_signatur', function () {
    if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
    check_admin_referer('praxisherz_hinweise_signatur');
    delete_option('praxisherz_hinweise_signaturschluessel');
    wp_safe_redirect(admin_url('options-general.php?page=praxisherz-hinweise&signatur=1'));
    exit;
});

add_action('admin_post_praxisherz_hinweise_auto', function () {
    if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.');
    check_admin_referer('praxisherz_hinweise_auto');
    update_option('praxisherz_hinweise_auto', empty($_POST['auto']) ? '0' : '1', false);
    wp_safe_redirect(admin_url('options-general.php?page=praxisherz-hinweise&auto=1'));
    exit;
});

function praxisherz_hinweise_seite(): void {
    if (!current_user_can('manage_options')) return;
    $d = get_option('praxisherz_hinweise', []);
    $liste = is_array($d['hinweise'] ?? null) ? $d['hinweise'] : [];
    $orte = ['leiste' => 'Leiste oben', 'kasten' => 'Kasten Startseite', 'fenster' => 'Fenster', 'kurzcode' => 'Kurzcode'];
    echo '<div class="wrap"><h1>Praxisherz-Hinweise</h1>';
    if (!empty($_GET['signatur'])) echo '<div class="notice notice-success"><p>Der Signaturschlüssel wird mit der nächsten Übertragung neu gelernt.</p></div>';
    if (!empty($_GET['auto'])) echo '<div class="notice notice-success"><p>Einstellung zur automatischen Aktualisierung gespeichert.</p></div>';
    if (!empty($_GET['neu'])) echo '<div class="notice notice-warning"><p>Neuer Schlüssel erzeugt. Bitte in Praxisherz unter Homepage → Einstellungen neu eintragen.</p></div>';
    echo '<h2>Schlüssel für Praxisherz</h2><p>In Praxisherz unter <strong>Homepage → Einstellungen</strong> zusammen mit der Adresse dieser Homepage eintragen.</p>'
        . '<p><input type="text" class="large-text code" readonly value="' . esc_attr(praxisherz_hinweise_schluessel()) . '" onfocus="this.select()"></p>'
        . '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="praxisherz_hinweise_neuer_schluessel">';
    wp_nonce_field('praxisherz_hinweise_neuer_schluessel');
    submit_button('Neuen Schlüssel erzeugen', 'secondary', 'submit', false, ['onclick' => "return confirm('Der alte Schlüssel gilt dann nicht mehr. Fortfahren?')"]);
    echo '</form><h2>Aktualisierung</h2><p>Version ' . esc_html(PRAXISHERZ_HINWEISE_VERSION) . '.';
    $zuletzt = get_option('praxisherz_hinweise_aktualisiert', []);
    if (is_array($zuletzt) && !empty($zuletzt['zeit'])) echo ' Zuletzt automatisch aktualisiert am ' . esc_html(wp_date('d.m.Y H:i', (int)$zuletzt['zeit'])) . ' (von ' . esc_html((string)$zuletzt['von']) . ').';
    echo '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="praxisherz_hinweise_auto">';
    wp_nonce_field('praxisherz_hinweise_auto');
    echo '<p><label><input type="checkbox" name="auto" value="1"' . (praxisherz_hinweise_auto() ? ' checked' : '') . '> Neue Versionen dieses Plugins von Praxisherz automatisch installieren</label></p>'
        . '<p class="description">Praxisherz schickt neue Versionen selbst (unterschrieben mit dem Schlüssel oben). Ersetzt werden nur die Dateien dieses Plugins. Ausgeschaltet: neue Versionen in Praxisherz unter Homepage → Einstellungen herunterladen und hier hochladen.</p>';
    submit_button('Speichern', 'secondary', 'submit', false);
    $sig = praxisherz_hinweise_signaturschluessel();
    echo '</form><p>' . ($sig !== '' ? 'Signaturschlüssel des Praxisservers: <code>' . esc_html(substr($sig, 0, 16)) . '…</code>. Nur damit unterschriebene Übertragungen und Versionen werden angenommen.'
        : 'Der Signaturschlüssel des Praxisservers ist noch nicht bekannt; er kommt mit der nächsten Übertragung von selbst. Bis dahin genügt der Schlüssel oben für Übertragungen, und nichts wird automatisch installiert.') . '</p>';
    if ($sig !== '') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="praxisherz_hinweise_signatur">';
        wp_nonce_field('praxisherz_hinweise_signatur');
        echo '<p class="description">Nur nötig, wenn der Praxisserver neu aufgesetzt wurde und Praxisherz „anderer Signaturschlüssel“ meldet: Bis dahin nimmt die Homepage nichts von ihm an.</p>';
        submit_button('Signaturschlüssel neu lernen', 'secondary', 'submit', false, ['onclick' => "return confirm('Der nächste Praxisserver, der mit dem Schlüssel oben überträgt, darf dann Mitteilungen schicken, Anfragen abholen und Versionen dieses Plugins installieren. Fortfahren?')"]);
        echo '</form>';
    }
    echo '<h2>Zuletzt empfangen</h2>';
    if (empty($d['empfangen'])) echo '<p>Noch nichts empfangen.</p>';
    else {
        echo '<p>' . esc_html(wp_date('d.m.Y H:i', (int)$d['empfangen'])) . ' – ' . count($liste) . ' Mitteilungen.</p>';
        if ($liste) {
            echo '<table class="widefat striped"><thead><tr><th>Mitteilung</th><th>Zeitraum</th><th>Ort</th></tr></thead><tbody>';
            foreach ($liste as $h) {
                $zr = trim(($h['von'] !== '' ? 'ab ' . $h['von'] : '') . ' ' . ($h['bis'] !== '' ? 'bis ' . $h['bis'] : '')) ?: 'ohne Ende';
                echo '<tr><td>' . esc_html($h['kurz']) . '</td><td>' . esc_html($zr) . '</td><td>' . esc_html(implode(', ', array_map(function ($o) use ($orte) { return $orte[$o]; }, $h['orte']))) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
    }
    $anfrage = praxisherz_anfrage_einstellungen();
    echo '<p>Online-Anfrage: ' . ($anfrage ? 'eingeschaltet, noch nicht abgeholt: ' . (int)praxisherz_anfragen_zahl() . ' (nur verschlüsselt gespeichert)' : 'ausgeschaltet') . '. Akuttermine: ' . (praxisherz_termin_einstellungen() ? 'eingeschaltet' : 'ausgeschaltet') . '.</p>'
        . '<h2>Texte und Einstellungen</h2><p>Mitteilungen, Texte, Knöpfe, Online-Anfrage und der Platz des Kastens auf der Startseite werden in Praxisherz eingestellt: <strong>Homepage → Einstellungen</strong>.</p>'
        . '<p>Kurzcodes für Seiten und Widgets: <code>' . implode('</code> <code>', ['[praxisherz_hinweise]', '[praxisherz_oeffnungszeiten]', '[praxisherz_urlaube]', '[praxisherz_anfrage]', '[praxisherz_termin]', '[praxisherz_bewertung]', '[praxisherz_stellen]', '[praxisherz_lehrpraxis]']) . '</code></p>';
    echo '</div>';
}

// ---- Online-Anfrage (Rezept, Überweisung, Sonstiges) ------------------------------------------------------------------------

define('PRAXISHERZ_ANFRAGE_ARTEN', ['rezept' => 'Rezept', 'ueberweisung' => 'Überweisung', 'sonstiges' => 'Sonstiges Anliegen']);
define('PRAXISHERZ_ANFRAGE_BITS', 16);            // Rechenaufgabe: so viele führende Null-Bits in SHA-256(Ticket:Zahl), im Mittel 65 536 Versuche
define('PRAXISHERZ_ANFRAGE_MAX', 300);            // höchstens so viele nicht abgeholte Anfragen
define('PRAXISHERZ_ANFRAGE_TAGE', 7);             // nicht abgeholte Anfragen danach löschen
define('PRAXISHERZ_ANFRAGE_MIN_SEKUNDEN', 4);     // so lange braucht ein Mensch mindestens zum Ausfüllen
define('PRAXISHERZ_ANFRAGE_UEBERWEISUNGEN', 5);   // höchstens so viele Überweisungen je Anfrage (gleich Anfragen::MAX_UEBERWEISUNGEN)
define('PRAXISHERZ_ANFRAGE_TERMIN_MAX', 500);     // Länge des Links zur Terminbuchung (gleich Anfragen::TERMIN_MAX)
define('PRAXISHERZ_ANFRAGE_SPKI', '3059301306072a8648ce3d020106082a8648ce3d030107034200');

/** Öffentlicher Schlüssel des Praxisservers: SPKI P-256 oder ab 0.9.0 hybrid „PHQ1“ + X25519 + ML-KEM-768 (1220 Byte); null = ungültig. */
function praxisherz_anfrage_schluessel($w): ?string {
    if (!is_string($w) || strlen($w) > 2200) return null;
    $der = base64_decode($w, true);
    $p256 = $der !== false && strlen($der) === 91 && strpos(bin2hex($der), PRAXISHERZ_ANFRAGE_SPKI) === 0;
    $hybrid = $der !== false && strlen($der) === 1220 && strncmp($der, 'PHQ1', 4) === 0;
    return $p256 || $hybrid ? base64_encode($der) : null;
}

/** Einstellungen vom Praxisserver säubern: öffentlicher Schlüssel, Arten, Knopf; null = aus. */
function praxisherz_anfrage_bereinigen($d): ?array {
    $schluessel = is_array($d) ? praxisherz_anfrage_schluessel($d['schluessel'] ?? null) : null;
    if ($schluessel === null) return null;
    $arten = array_values(array_intersect(array_keys(PRAXISHERZ_ANFRAGE_ARTEN), is_array($d['arten'] ?? null) ? $d['arten'] : []));
    $termin = is_string($d['termin'] ?? null) && praxisherz_anfrage_termin($d['termin']) ? $d['termin'] : '';
    if (!$arten && $termin === '') return null;
    return ['schluessel' => $schluessel, 'arten' => $arten, 'knopf' => ($d['knopf'] ?? false) === true, 'termin' => $termin];
}

/** Link zur Terminbuchung: nur https, ohne Leerzeichen und Anführungszeichen (gleiche Regel wie Anfragen::terminGueltig im Modul). */
function praxisherz_anfrage_termin(string $url): bool {
    return strlen($url) <= PRAXISHERZ_ANFRAGE_TERMIN_MAX && preg_match('~^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?([/?#][^\s"\'<>\\\\]*)?$~D', $url) === 1;
}

function praxisherz_anfrage_einstellungen(): ?array {
    $a = get_option('praxisherz_anfrage', null);
    return is_array($a) && !empty($a['schluessel']) ? $a : null;
}

/** Geheimnis für Tickets und (zusammen mit wp_salt) Prüfsummen der Anschlüsse; bleibt in WordPress. */
function praxisherz_anfrage_geheim(): string {
    $s = (string)get_option('praxisherz_anfrage_geheim', '');
    if (!preg_match('/^[0-9a-f]{64}$/D', $s)) {
        $s = bin2hex(random_bytes(32));
        update_option('praxisherz_anfrage_geheim', $s, false);
    }
    return $s;
}

function praxisherz_anfrage_ticket(int $jetzt): string {
    $t = $jetzt . '.' . bin2hex(random_bytes(8));
    return $t . '.' . hash_hmac('sha256', $t, praxisherz_anfrage_geheim());
}

/** Führende Null-Bits von SHA-256(Ticket:Zahl) – dieselbe Rechnung wie anfrage.js. */
function praxisherz_anfrage_pow_ok(string $ticket, string $zahl, int $bits): bool {
    if (!preg_match('/^[0-9]{1,12}$/D', $zahl)) return false;
    $h = hash('sha256', $ticket . ':' . $zahl, true);
    $voll = intdiv($bits, 8);
    for ($i = 0; $i < $voll; $i++) if (ord($h[$i]) !== 0) return false;
    $rest = $bits % 8;
    return $rest === 0 || (ord($h[$voll]) >> (8 - $rest)) === 0;
}

/** IPv6 auf das /64-Netz kürzen (so viel hat jeder Anschluss); in IPv6 verpackte IPv4-Adressen (::ffff:…) wie die IPv4-Adresse selbst. */
function praxisherz_anfrage_netz(string $ip): string {
    $b = strpos($ip, ':') !== false ? @inet_pton($ip) : false;
    if ($b === false || strlen($b) !== 16) return $ip;
    if (substr($b, 0, 12) === str_repeat("\0", 10) . "\xff\xff") return (string)inet_ntop(substr($b, 12));
    return bin2hex(substr($b, 0, 8)) . '::/64';
}

/**
 * Anschluss nur als Prüfsumme (wechselt täglich), für die Grenzen je Stunde und Tag. Im Schlüssel steckt auch wp_salt(): Es steht üblicherweise in
 * der wp-config.php und nicht in der Datenbank; aus der Datenbank allein lässt sich der Anschluss deshalb nicht zurückrechnen.
 */
function praxisherz_anfrage_anschluss(string $ip, int $jetzt): string {
    return substr(hash_hmac('sha256', praxisherz_anfrage_netz($ip) . '|' . gmdate('Y-m-d', $jetzt), praxisherz_anfrage_geheim() . wp_salt('auth')), 0, 24);
}

function praxisherz_anfrage_zaehlen(string $name, int $dauer, bool $erhoehen): int {
    $n = (int)get_transient($name);
    if ($erhoehen) set_transient($name, $n + 1, $dauer);
    return $n;
}

// ---- Ablage: eigene Zeilen in der Optionstabelle ------------------------------------------------------------------------
// Anfragen, eingelöste Tickets und die Zähler je Anschluss liegen je als eigene Zeile in der Optionstabelle (ohne eigene Tabelle).
// Angelegt wird mit INSERT IGNORE: Der Name ist dort eindeutig, die Datenbank lässt von zwei gleichzeitigen Versuchen genau einen
// gelingen. So sichert auch WordPress selbst seine Sperren. Bewusst nicht über add_option()/get_option(): die prüfen erst und schreiben
// dann, und ihr Zwischenspeicher kennt Zeilen anderer Aufrufe nicht. Jeder Wert beginnt mit zehn Ziffern (Zeit), damit sich Altes mit
// einem einzigen Vergleich löschen lässt.

define('PRAXISHERZ_ANFRAGE_EINTRAG', 'praxisherz_afe_');   // + 16–32 Hexzeichen; Wert: Eingangszeit, „:“, Paket als JSON
define('PRAXISHERZ_ANFRAGE_TICKET', 'praxisherz_aft_');    // + Zufallsteil des Tickets; Wert: Ablaufzeit
define('PRAXISHERZ_ANFRAGE_ZAEHLER', 'praxisherz_afz_');   // + Art, Anschluss-Prüfsumme, Platz; Wert: Ablaufzeit

/** Legt die Zeile an, wenn es den Namen noch nicht gibt. true nur für den einen Aufruf, der sie angelegt hat. */
function praxisherz_ablage_neu(string $name, string $wert): bool {
    global $wpdb;
    return $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $wert)) === 1;
}

/** Zeilen mit diesem Namensanfang in der Reihenfolge des Eingangs: Name => Wert. */
function praxisherz_ablage_liste(string $praefix, int $max): array {
    global $wpdb;
    $zeilen = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d", $wpdb->esc_like($praefix) . '%', $max), ARRAY_A);
    $out = [];
    foreach (is_array($zeilen) ? $zeilen : [] as $z) $out[(string)$z['option_name']] = (string)$z['option_value'];
    return $out;
}

function praxisherz_ablage_zahl(string $praefix): int {
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like($praefix) . '%'));
}

function praxisherz_ablage_weg(string $name): bool {
    global $wpdb;
    return $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $name)) === 1;
}

/** Löscht Zeilen mit diesem Namensanfang, deren Zeit (die ersten zehn Ziffern des Werts) vor $grenze liegt. */
function praxisherz_ablage_aelter(string $praefix, int $grenze): int {
    global $wpdb;
    return (int)$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %s", $wpdb->esc_like($praefix) . '%', sprintf('%010d', max(0, $grenze))));
}

/** Nimmt einen von $grenze Plätzen (gleichzeitige Aufrufe bekommen nie denselben). false: alle belegt. */
function praxisherz_anfrage_platz(string $name, int $grenze, int $bis): bool { return praxisherz_anfrage_platz_zeile($name, $grenze, $bis) !== ''; }

/** Wie oben, liefert den Namen der Zeile (zum Zurückgeben des Platzes) oder ''. */
function praxisherz_anfrage_platz_zeile(string $name, int $grenze, int $bis): string {
    for ($i = 0; $i < $grenze; $i++) if (praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_ZAEHLER . $name . '_' . $i, sprintf('%010d', $bis))) return PRAXISHERZ_ANFRAGE_ZAEHLER . $name . '_' . $i;
    return '';
}

/** Abgelaufenes entfernen: Anfragen nach PRAXISHERZ_ANFRAGE_TAGE, eingelöste Tickets und Zähler nach ihrer Ablaufzeit. */
function praxisherz_anfragen_aufraeumen(int $jetzt): void {
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_EINTRAG, $jetzt - PRAXISHERZ_ANFRAGE_TAGE * 86400 + 1);
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_TICKET, $jetzt);
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_ZAEHLER, $jetzt);
}

/** Speichert eine Anfrage als eigene Zeile und liefert ihre Kennung (null: die Datenbank hat nicht gespeichert). */
function praxisherz_anfrage_speichern(array $paket, int $zeit, ?string $id = null): ?string {
    $wert = sprintf('%010d', max(0, $zeit)) . ':' . wp_json_encode($paket);
    for ($versuch = 0; $versuch < 3; $versuch++) {
        $k = $id !== null && $versuch === 0 ? $id : bin2hex(random_bytes(8));
        if (praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_EINTRAG . $k, $wert)) return $k;
    }
    return null;
}

/**
 * Frühere Ablage (bis 0.6.x: alle Anfragen in der einen Option „praxisherz_anfragen“) einmalig übernehmen. Mehrfach und gleichzeitig
 * aufrufbar: Jede Anfrage behält ihre Kennung, doppelt angelegt wird nichts; erst danach fällt die alte Option weg.
 */
function praxisherz_anfragen_uebernehmen(): void {
    $alt = get_option('praxisherz_anfragen', null);
    if ($alt === null || $alt === false) return;
    foreach (is_array($alt) ? $alt : [] as $id => $a) {
        if (!is_array($a) || !is_array($a['paket'] ?? null)) continue;
        $id = (string)$id;
        $id = preg_match('/^[0-9a-f]{16,32}$/D', $id) ? $id : null;
        // Gibt es die Kennung schon (zweiter Lauf zur selben Zeit), ist die Anfrage bereits übernommen.
        if ($id !== null) praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_EINTRAG . $id, sprintf('%010d', max(0, (int)($a['zeit'] ?? 0))) . ':' . wp_json_encode($a['paket']));
        else praxisherz_anfrage_speichern($a['paket'], (int)($a['zeit'] ?? 0));
    }
    delete_option('praxisherz_anfragen');
}

/** Nicht abgeholte Anfragen (nur Geheimtext) in der Reihenfolge des Eingangs: Kennung => [zeit, paket]. Ältere als PRAXISHERZ_ANFRAGE_TAGE fallen weg. */
function praxisherz_anfragen_liste(?int $jetzt = null, int $max = 1000): array {
    $jetzt = $jetzt ?? time();
    praxisherz_anfragen_uebernehmen();
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_EINTRAG, $jetzt - PRAXISHERZ_ANFRAGE_TAGE * 86400 + 1);
    $out = [];
    foreach (praxisherz_ablage_liste(PRAXISHERZ_ANFRAGE_EINTRAG, $max) as $name => $wert) {
        $paket = preg_match('/^[0-9]{10}:/', $wert) ? json_decode(substr($wert, 11), true) : null;
        if (!is_array($paket)) { praxisherz_ablage_weg($name); continue; }   // unlesbare Zeile: nie ausliefern, nicht ewig behalten
        $out[substr($name, strlen(PRAXISHERZ_ANFRAGE_EINTRAG))] = ['zeit' => (int)substr($wert, 0, 10), 'paket' => $paket];
    }
    return $out;
}

/** Zahl der nicht abgeholten Anfragen. */
function praxisherz_anfragen_zahl(?int $jetzt = null): int {
    $jetzt = $jetzt ?? time();
    praxisherz_anfragen_uebernehmen();
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_EINTRAG, $jetzt - PRAXISHERZ_ANFRAGE_TAGE * 86400 + 1);
    return praxisherz_ablage_zahl(PRAXISHERZ_ANFRAGE_EINTRAG);
}

/** Aufbau des verschlüsselten Pakets aus dem Browser prüfen (Inhalt kann WordPress nicht lesen). */
function praxisherz_anfrage_paket($p): ?array {
    if (!is_array($p) || !in_array($p['v'] ?? null, [1, 2], true)) return null;
    $epk = base64_decode((string)($p['epk'] ?? ''), true);
    $iv = base64_decode((string)($p['iv'] ?? ''), true);
    $ct = base64_decode((string)($p['ct'] ?? ''), true);
    if ($epk === false || $iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || strlen($ct) > 20000) return null;
    if ($p['v'] === 2) {
        // Fassung 2 (hybrid): epk = X25519 (32 Byte), kem = ML-KEM-768-Chiffrat (1088 Byte)
        $kem = base64_decode((string)($p['kem'] ?? ''), true);
        if (strlen($epk) !== 32 || $kem === false || strlen($kem) !== 1088) return null;
        return ['v' => 2, 'epk' => base64_encode($epk), 'kem' => base64_encode($kem), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct)];
    }
    if (strlen($epk) !== 65 || $epk[0] !== "\x04") return null;
    return ['v' => 1, 'epk' => base64_encode($epk), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct)];
}

/**
 * Prüfung einer abgeschickten Anfrage. Liefert ['ok', paket] zum Speichern, ['still'] (Fangfeld gefüllt: scheinbar angenommen, verworfen)
 * oder ['fehler', Meldung für den Besucher]. Ticket und Plätze je Anschluss werden erst nach allen anderen Prüfungen und jeweils in einem
 * Schritt belegt: Von mehreren gleichzeitigen Absendungen mit demselben Ticket kommt genau eine durch, und die Grenzen je Anschluss
 * (5 je Stunde, 10 je Tag) gelten auch für gleichzeitige Absendungen.
 */
function praxisherz_anfrage_pruefen($d, int $jetzt, string $ip): array {
    if (!is_array($d)) return ['fehler', 'Die Anfrage ist unvollständig. Bitte die Seite neu laden.'];
    if (trim((string)($d['webseite'] ?? '')) !== '') return ['still'];
    $ticket = (string)($d['ticket'] ?? '');
    if (!preg_match('/^([0-9]{9,11})\.([0-9a-f]{16})\.([0-9a-f]{64})$/D', $ticket, $m) || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], praxisherz_anfrage_geheim()), $m[3])) {
        return ['fehler', 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'];
    }
    $alter = $jetzt - (int)$m[1];
    if ($alter < PRAXISHERZ_ANFRAGE_MIN_SEKUNDEN) return ['fehler', 'Bitte einen Moment warten und erneut senden.'];
    if ($alter > 7200) return ['fehler', 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'];
    if (!praxisherz_anfrage_pow_ok($ticket, (string)($d['zahl'] ?? ''), PRAXISHERZ_ANFRAGE_BITS)) return ['fehler', 'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte erneut senden.'];
    $paket = praxisherz_anfrage_paket($d['paket'] ?? null);
    if ($paket === null) return ['fehler', 'Die Anfrage ließ sich nicht verschlüsseln. Bitte einen aktuellen Browser verwenden.'];
    praxisherz_anfragen_aufraeumen($jetzt);
    if (praxisherz_anfragen_zahl($jetzt) >= PRAXISHERZ_ANFRAGE_MAX) return ['fehler', praxisherz_text('af_voll')];
    $a = praxisherz_anfrage_anschluss($ip, $jetzt);   // wechselt täglich: die Plätze des Tages brauchen kein Datum im Namen
    $stunde = 'h_' . $a . '_' . intdiv($jetzt, HOUR_IN_SECONDS);
    $viele = ['fehler', praxisherz_text('af_viele')];
    // Vorab nur nachsehen, damit eine abgewiesene Absendung ihr Ticket behält; verbindlich sind die Plätze unten.
    if (praxisherz_ablage_zahl(PRAXISHERZ_ANFRAGE_ZAEHLER . $stunde . '_') >= 5 || praxisherz_ablage_zahl(PRAXISHERZ_ANFRAGE_ZAEHLER . 'd_' . $a . '_') >= 10) return $viele;
    // Ticket einlösen: Die Zeile lässt sich nur einmal anlegen (bleibt bis nach dem Ende der Gültigkeit des Tickets).
    if (!praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_TICKET . $m[2], sprintf('%010d', (int)$m[1] + 7300))) return ['fehler', 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'];
    if (!praxisherz_anfrage_platz($stunde, 5, (intdiv($jetzt, HOUR_IN_SECONDS) + 1) * HOUR_IN_SECONDS) || !praxisherz_anfrage_platz('d_' . $a, 10, $jetzt + DAY_IN_SECONDS)) return $viele;
    return ['ok', $paket];
}

function praxisherz_anfrage_antwort(array $daten, int $status = 200) {
    $r = new WP_REST_Response($daten, $status);
    $r->header('Cache-Control', 'no-store');
    return $r;
}

function praxisherz_anfrage_ticket_route($anfrage) {
    if (!praxisherz_anfrage_einstellungen() && get_option('praxisherz_termin', null) === null) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Online-Anfrage ist ausgeschaltet.'], 404);   // die Absage-Seite braucht das Ticket auch, wenn der Akuttermin aus ist
    $a = praxisherz_anfrage_anschluss((string)($_SERVER['REMOTE_ADDR'] ?? ''), time());
    if (praxisherz_anfrage_zaehlen('ph_af_k_' . $a, HOUR_IN_SECONDS, true) >= 60) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Zu viele Versuche. Bitte später erneut.'], 429);
    return praxisherz_anfrage_antwort(['ok' => true, 'ticket' => praxisherz_anfrage_ticket(time()), 'bits' => PRAXISHERZ_ANFRAGE_BITS]);
}

function praxisherz_anfrage_empfangen($anfrage) {
    if (!praxisherz_anfrage_einstellungen()) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Online-Anfrage ist ausgeschaltet.'], 404);
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > 32768) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Die Anfrage ist zu lang.'], 413);
    $e = praxisherz_anfrage_pruefen(json_decode($koerper, true), time(), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $nummer = strtoupper(bin2hex(random_bytes(3)));
    if ($e[0] === 'still') return praxisherz_anfrage_antwort(['ok' => true, 'nummer' => $nummer]);
    if ($e[0] !== 'ok') return praxisherz_anfrage_antwort(['ok' => false, 'message' => $e[1]], 400);
    // Erst bestätigen, wenn die Anfrage wirklich gespeichert ist (eigene Zeile, überschreibt nichts und wird von nichts überschrieben).
    if (praxisherz_anfrage_speichern($e[1], time()) === null) {
        return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Die Anfrage konnte nicht gespeichert werden. Bitte laden Sie die Seite neu oder rufen Sie uns an.'], 503);
    }
    return praxisherz_anfrage_antwort(['ok' => true, 'nummer' => $nummer]);
}

/**
 * Praxisserver holt ab: quittierte Anfragen löschen, die nächsten (höchstens 50) zurückgeben. Gelöscht wird nur, was der Praxisserver
 * mit seiner Kennung quittiert hat – jede Anfrage einzeln; was währenddessen neu eingeht, bleibt unberührt.
 */
function praxisherz_anfragen_abgeben($anfrage) {
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > 65536) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'zu groß'], 413);
    $grund = praxisherz_hinweise_ablehnen($anfrage, $koerper, 'anfragen');
    if ($grund !== null) return praxisherz_anfrage_antwort(['ok' => false, 'message' => $grund], 403);
    $d = json_decode($koerper, true);
    praxisherz_anfragen_uebernehmen();
    praxisherz_anfragen_aufraeumen(time());
    foreach (array_slice(is_array($d) && is_array($d['quittung'] ?? null) ? $d['quittung'] : [], 0, 500) as $id) {
        if (is_string($id) && preg_match('/^[0-9a-f]{16,32}$/D', $id)) praxisherz_ablage_weg(PRAXISHERZ_ANFRAGE_EINTRAG . $id);
    }
    $out = [];
    foreach (praxisherz_anfragen_liste(null, 50) as $id => $a) $out[] = ['id' => (string)$id, 'zeit' => (int)$a['zeit'], 'paket' => $a['paket']];
    return praxisherz_anfrage_antwort(['ok' => true, 'anfragen' => $out, 'offen' => praxisherz_anfragen_zahl(), 'schluessel' => praxisherz_hinweise_pruefwert('praxisherz_anfrage'),
        'signatur' => praxisherz_hinweise_signaturschluessel() !== '' ? 'bekannt' : 'fehlt']);
}

/** Symbole der Anliegen (Strichzeichnungen, Farbe aus dem Text). */
define('PRAXISHERZ_ANFRAGE_SYMBOLE', [
    'termin' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M8 14h3v3H8z"/>',
    'rezept' => '<rect x="3" y="9" width="18" height="7" rx="3.5" transform="rotate(-40 12 12.5)"/><path d="M9.5 9.2l5 5.2"/>',
    'ueberweisung' => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 15h7M13 12l3 3-3 3"/>',
    'sonstiges' => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>',
    'feedback' => '<path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6.1L12 16.8 6.6 19.7l1.1-6.1-4.5-4.2 6.1-.8z"/>',
    'neu' => '<path d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/>',
    // Akuttermin (ab 0.16.0): Pfade gleich core/php/Symbole.php (Test)
    'akut' => '<path d="M10 14V5a2 2 0 014 0v9a4 4 0 11-4 0z"/><path d="M12 9v7"/>',
    'anruf' => '<path d="M5 4h4l2 5-3 2a12 12 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>',
    'tablette' => '<path d="M10.5 3.5a5 5 0 017 7l-7 7a5 5 0 01-7-7z"/><path d="M9 9l6 6"/>',
    'au' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/>',
    'person' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/>',
    'zurueck' => '<path d="M15 5l-7 7 7 7"/>',
    'weiter' => '<path d="M9 5l7 7-7 7"/>',
]);

function praxisherz_anfrage_symbol(string $name, string $klasse = 'ph-af-sym'): string {
    return '<svg class="' . esc_attr($klasse) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . PRAXISHERZ_ANFRAGE_SYMBOLE[$name] . '</svg>';
}

/** Kleine Zeile unter einer Kachel (leer = keine). */
function praxisherz_anfrage_klein(string $k): string {
    $t = praxisherz_text($k);
    return $t !== '' ? '<small>' . esc_html($t) . '</small>' : '';
}

/** Texte für anfrage.js (Knopf und Meldungen, die erst im Browser entstehen) als Attribut; das Skript setzt sie nur als reinen Text ein. */
function praxisherz_anfrage_js_texte(array $namen): string {
    $t = [];
    foreach ($namen as $name => $k) $t[$name] = praxisherz_text($k);
    return ' data-texte="' . esc_attr((string)wp_json_encode($t, PRAXISHERZ_JSON_ATTRIBUT)) . '"';
}

/**
 * Kachel „Termin buchen“: Link zur Terminbuchung der Praxis, groß in einer neuen Seite. Neben dem Akuttermin (ab 0.16.0) und neben den weiteren Terminarten
 * (ab 0.19.0) heißt sie „Andere Termine“; ein von der Praxis geänderter Text gilt unverändert.
 */
function praxisherz_anfrage_termin_link(string $url, string $klasse): string {
    $text = static function (string $k, string $neben): string {
        $t = praxisherz_text($k);
        return $t === PRAXISHERZ_TEXTE[$k][0] && (praxisherz_termin_einstellungen() || praxisherz_terminarten()) ? $neben : $t;
    };
    $klein = $text('af_termin_klein', 'z. B. Vorsorge oder Impfung, öffnet neue Seite');
    return '<a class="' . esc_attr($klasse) . '" href="' . esc_url($url) . '" target="_blank" rel="noopener">' . praxisherz_anfrage_symbol('termin')
        . '<span><b>' . esc_html($text('af_termin', 'Andere Termine')) . ' ' . praxisherz_anfrage_symbol('neu', 'ph-af-neuseite') . '</b>' . ($klein !== '' ? '<small>' . esc_html($klein) . '</small>' : '') . '</span></a>';
}

/**
 * Mehrtägige Schließungen für die Online-Anfrage (ab 0.14.0), aus den Praxisurlauben und den Tagen der Öffnungszeiten, die der Praxisserver überträgt.
 * Welche gerade gilt, entscheidet anfrage.js mit dem heutigen Datum: Die Seite kann aus einem Zwischenspeicher kommen.
 * p: [{von, bis, u = Urlaub, v: [{von, bis, p: [[Name, Telefon], …]}]}]; offen: Wochentage mit Sprechzeit (1 = Montag … 7, '' = unbekannt);
 * zu und auf: einzelne Tage, die davon abweichen. Leer = nichts eingetragen.
 */
function praxisherz_anfrage_pausen(string $heute): array {
    $oe = get_option('praxisherz_oeffnung', null);
    $tage = is_array($oe) && is_array($oe['tage'] ?? null) ? $oe['tage'] : [];
    $offen = '';
    foreach (array_keys(PRAXISHERZ_OEFFNUNG_TAGE) as $i => $t) if (!empty($oe['woche'][$t])) $offen .= (string)($i + 1);
    $zu = $auf = [];
    foreach ($tage as $d => $t) {
        if ($d < $heute) continue;
        if (empty($t['zeiten'])) $zu[] = $d; elseif (strpos($offen, date('N', (int)strtotime($d . ' 12:00'))) === false) $auf[] = $d;
    }
    $plus = static function (string $d, int $n): string { return date('Y-m-d', (int)strtotime($d . ' 12:00 +' . $n . ' days')); };
    $l = [];
    $urlaube = get_option('praxisherz_urlaube', []);
    foreach (is_array($urlaube) ? $urlaube : [] as $u) if ($u['bis'] >= $heute) $l[] = ['von' => $u['von'], 'bis' => $u['bis'], 'u' => 1, 'praxen' => $u['vertretung']];
    // Andere ganztägige Schließungen (Fortbildung …): aufeinanderfolgende Tage mit demselben Grund; Feiertage allein sind keine.
    $lauf = null;
    foreach ($tage as $d => $t) {
        $gilt = empty($t['zeiten']) && empty($t['feiertag']);
        foreach ($l as $x) if (!empty($x['u']) && $d >= $x['von'] && $d <= $x['bis']) $gilt = false;
        if ($gilt && $lauf !== null && $l[$lauf]['grund'] === $t['grund'] && $plus($l[$lauf]['bis'], 1) === $d) { $l[$lauf]['bis'] = $d; continue; }
        $lauf = null;
        if ($gilt) { $l[] = ['von' => $d, 'bis' => $d, 'grund' => $t['grund'], 'praxen' => []]; $lauf = count($l) - 1; }
    }
    usort($l, static function ($a, $b) { return strcmp($a['von'] . $a['bis'], $b['von'] . $b['bis']); });
    $pausen = [];
    foreach ($l as $x) {
        $n = count($pausen) - 1;
        // Zwei Einträge ohne Praxistag dazwischen sind für Patienten eine Pause.
        $nah = false;
        if ($n >= 0) {
            $nah = true;
            for ($d = $plus($pausen[$n]['bis'], 1), $i = 0; $d < $x['von'] && $nah; $d = $plus($d, 1), $i++) $nah = $i < 14 && $offen !== '' && !in_array($d, $auf, true) && (in_array($d, $zu, true) || strpos($offen, date('N', (int)strtotime($d . ' 12:00'))) === false);
        }
        if ($nah) { $pausen[$n]['bis'] = max($pausen[$n]['bis'], $x['bis']); $pausen[$n]['u'] = max($pausen[$n]['u'], $x['u'] ?? 0); $pausen[$n]['praxen'] = array_merge($pausen[$n]['praxen'], $x['praxen']); }
        else $pausen[] = ['von' => $x['von'], 'bis' => $x['bis'], 'u' => $x['u'] ?? 0, 'praxen' => $x['praxen']];
    }
    $o = [];
    foreach ($pausen as $x) {
        if ($x['bis'] < $heute || $x['von'] === $x['bis'] || count($o) >= 12) continue;
        // Vertretung je Tag (kann im Urlaub wechseln); ohne Angabe je Tag gilt die Liste des Urlaubs für die ganze Zeit.
        $v = [];
        for ($d = max($x['von'], $heute), $i = 0; $d <= $x['bis'] && $i < 120; $d = $plus($d, 1), $i++) {
            $praxen = [];
            foreach ($tage[$d]['vertretung'] ?? [] as $w) $praxen[] = [$w['name'], (string)($w['telefon'] ?? '')];
            if (!$praxen) continue;
            $e = count($v) - 1;
            if ($e >= 0 && $v[$e]['p'] === $praxen) $v[$e]['bis'] = $d; else $v[] = ['von' => $d, 'bis' => $d, 'p' => $praxen];
        }
        if (!$v && $x['praxen']) $v[] = ['von' => $x['von'], 'bis' => $x['bis'], 'p' => array_map(static function ($w) { return [$w['name'], $w['telefon']]; }, array_slice($x['praxen'], 0, 6))];
        $o[] = ['von' => $x['von'], 'bis' => $x['bis'], 'u' => $x['u'], 'v' => $v];
    }
    return $o ? ['p' => $o, 'offen' => $offen, 'zu' => $zu, 'auf' => $auf] : [];
}

/** Kasten mit Urlaub und Vertretung (leer = nichts eingetragen); ob er gerade gilt, entscheidet anfrage.js. */
function praxisherz_anfrage_urlaub(): string {
    $pausen = praxisherz_anfrage_pausen((string)(function_exists('wp_date') ? wp_date('Y-m-d') : date('Y-m-d')));
    return $pausen ? '<div class="ph-af-urlaub" data-pausen="' . esc_attr((string)wp_json_encode($pausen, PRAXISHERZ_JSON_ATTRIBUT)) . '" hidden></div>' : '';
}

/**
 * Fenster aus bis zu drei Teilen: Kacheln der Online-Anfrage, Akuttermin (ab 0.16.0), weitere Terminarten (ab 0.19.0, für neue Patienten mit eigener Kachel ab 0.22.0); nur, was eingerichtet ist. $zuerst: mit
 * dem Akuttermin beginnen (Kurzcode [praxisherz_termin]), sonst mit den Kacheln. Ohne Termine genau das Formular der Online-Anfrage.
 */
function praxisherz_anfrage_formular(string $p, bool $zuerst = false): string {
    $akut = praxisherz_termin_einstellungen() !== null;
    $weitere = (bool)praxisherz_terminarten();
    $a = praxisherz_anfrage_einstellungen();
    if (!$akut && !$weitere) return praxisherz_anfrage_kacheln($p);
    $neu = praxisherz_terminarten_neu();
    if (!$a && !($akut && $weitere) && ($neu === 0 || $neu === count(praxisherz_terminarten()))) return $akut ? praxisherz_termin_formular($p, []) : praxisherz_terminart_formular($p, []);     // nur eins von beiden: gleich dort
    $wege = $a ? $a['arten'] : [];
    $link = $a ? (string)($a['termin'] ?? '') : '';
    $teil = static function (string $html, bool $da): string { return $da ? '<div>' . $html . '</div>' : '<div hidden>' . $html . '</div>'; };
    return '<div class="ph-af-huelle' . ($zuerst ? ' ph-t-zuerst' : '') . '">' . $teil(praxisherz_anfrage_kacheln($p), !$zuerst) . ($akut ? $teil(praxisherz_termin_formular($p, $wege, $zuerst ? $link : '', $zuerst), $zuerst) : '')
        . ($weitere ? $teil(praxisherz_terminart_formular($p, $wege, $link), false) : '') . '</div>';
}

/**
 * Formular der Online-Anfrage (ab 0.8.0: Kacheln zum Ankreuzen, mehrere Anliegen in einer Anfrage, mehrere Überweisungen).
 * Name, Geburtsdatum und Telefon stehen nur einmal da; „Weiteres Anliegen“ nach dem Absenden behält sie.
 */
function praxisherz_anfrage_kacheln(string $p): string {
    $a = praxisherz_anfrage_einstellungen();
    $akut = praxisherz_termin_kachel();
    $buchen = praxisherz_terminart_kachel();
    $neu = praxisherz_terminart_neukachel();
    if (!$a) { if ($akut === '' && $buchen === '' && $neu === '') return ''; $a = ['arten' => [], 'schluessel' => '']; }     // nur die Kacheln für Termine
    $arten = $a['arten'];
    $termin = (string)($a['termin'] ?? '');
    $route = home_url('/?rest_route=/praxisherz/v1');
    $datenschutz = function_exists('get_privacy_policy_url') ? (string)get_privacy_policy_url() : '';
    $f = function (string $name, string $label, string $attr = '') use ($p) {
        return '<label class="ph-af-feld" for="' . esc_attr($p . '-' . $name) . '">' . esc_html($label) . '</label><input id="' . esc_attr($p . '-' . $name) . '" name="' . esc_attr($name) . '" ' . $attr . '>';
    };
    $einzeln = count($arten) === 1 && $termin === '' && $akut === '' && $buchen === '' && $neu === '';
    $o = '<div class="ph-anfrage" data-route="' . esc_attr($route) . '" data-schluessel="' . esc_attr($a['schluessel']) . '"'
        . praxisherz_anfrage_js_texte(['senden' => 'af_senden', 'mehrere' => 'af_senden_mehrere', 'wahl' => 'af_wahl', 'fehler' => 'af_fehler']) . '>'
        . praxisherz_anfrage_urlaub() . ($arten ? '<noscript><p class="ph-af-ohne">' . esc_html(praxisherz_text('af_ohne_skript')) . '</p></noscript>' : '')
        . '<div class="ph-af-kacheln' . ($einzeln ? ' ph-af-einzeln' : '') . (count($arten) + ($termin !== '' ? 1 : 0) + ($akut !== '' ? 1 : 0) + ($buchen !== '' ? 1 : 0) + ($neu !== '' ? 1 : 0) === 1 ? ' ph-af-eine' : '') . '">'
        . ($arten && !$einzeln ? '<p class="ph-af-frage">' . esc_html(praxisherz_text('af_frage')) . ' <span>' . esc_html(praxisherz_text('af_frage_klein')) . '</span></p>' : '') . $akut . $buchen . $neu;
    if ($termin !== '') $o .= praxisherz_anfrage_termin_link($termin, 'ph-af-kachel ph-af-termin');
    // Feedback (ab 0.8.1): Kachel zur anonymen Praxisbewertung, wenn in Praxisherz „Praxis bewerten“ eingerichtet ist (neue Seite, WordPress speichert nichts).
    $bewertung = praxisherz_bewertung_einstellungen();
    foreach ($arten as $art) {
        $o .= '<label class="ph-af-kachel"><input type="checkbox" name="art" value="' . esc_attr($art) . '" form="' . esc_attr($p) . '-form"' . ($einzeln ? ' checked' : '') . ' disabled>'
            . praxisherz_anfrage_symbol($art) . '<span><b>' . esc_html(praxisherz_text('af_' . $art)) . '</b>' . praxisherz_anfrage_klein('af_' . $art . '_klein') . '</span><i class="ph-af-chk" aria-hidden="true"></i></label>';
    }
    if ($bewertung) {
        $o .= '<a class="ph-af-kachel ph-af-feedback" href="' . esc_url($bewertung['link']) . '" target="_blank" rel="noopener nofollow">' . praxisherz_anfrage_symbol('feedback')
            . '<span><b>' . esc_html(praxisherz_text('af_feedback')) . ' ' . praxisherz_anfrage_symbol('neu', 'ph-af-neuseite') . '</b>' . praxisherz_anfrage_klein('af_feedback_klein') . '</span></a>';
    }
    $o .= '</div>';
    if (!$arten) return $o . '</div>';
    // Gesperrt, bis anfrage.js das Absenden übernimmt (fieldset, Kacheln, Knopf): Ohne Skript ginge der Inhalt sonst unverschlüsselt an die Homepage.
    $o .= '<form class="ph-af" id="' . esc_attr($p) . '-form" method="post" autocomplete="off"><fieldset class="ph-af-sperre" disabled><div class="ph-af-stamm"><div class="ph-af-reihe"><div>' . $f('vorname', 'Vorname', 'required maxlength="60" autocomplete="given-name"') . '</div><div>' . $f('nachname', 'Nachname', 'required maxlength="60" autocomplete="family-name"') . '</div></div>'
        . '<div class="ph-af-reihe"><div>' . $f('geburtsdatum', 'Geburtsdatum', 'type="date" required min="1900-01-01" autocomplete="bday"') . '</div><div>'
        . $f('telefon', 'Telefon für Rückfragen', 'type="tel" required maxlength="30" autocomplete="tel"') . '</div></div></div>';
    if (in_array('rezept', $arten, true)) {
        $o .= '<fieldset class="ph-af-teil" data-art="rezept"><legend>' . praxisherz_anfrage_symbol('rezept') . esc_html(praxisherz_text('af_rezept_frage')) . '</legend><div class="ph-af-liste" data-max="10">'
            . '<div class="ph-af-med ph-af-zeile"><input name="med_name" required maxlength="80" placeholder="Name, z. B. Ramipril" aria-label="Medikament">'
            . '<input name="med_staerke" maxlength="30" placeholder="Stärke, z. B. 5 mg" aria-label="Stärke"><input name="med_menge" maxlength="30" placeholder="Packung, z. B. N3" aria-label="Packungsgröße">'
            . '<button type="button" class="ph-af-weg" aria-label="Medikament entfernen" hidden>&times;</button></div></div>'
            . '<button type="button" class="ph-af-plus">+ weiteres Medikament</button>'
            . '<div class="ph-af-wahl" role="radiogroup" aria-label="' . esc_attr(praxisherz_text('af_abgabe')) . '"><span>' . esc_html(praxisherz_text('af_abgabe')) . '</span>'
            . '<label><input type="radio" name="abgabe_rezept" value="karte" checked> ' . esc_html(praxisherz_text('af_abgabe_karte')) . '</label>'
            . '<label><input type="radio" name="abgabe_rezept" value="abholen"> ' . esc_html(praxisherz_text('af_abgabe_abholen')) . '</label></div></fieldset>';
    }
    if (in_array('ueberweisung', $arten, true)) {
        $o .= '<fieldset class="ph-af-teil" data-art="ueberweisung"><legend>' . praxisherz_anfrage_symbol('ueberweisung') . esc_html(praxisherz_text('af_ueberweisung_frage')) . '</legend>'
            . '<div class="ph-af-liste" data-max="' . (int)PRAXISHERZ_ANFRAGE_UEBERWEISUNGEN . '"><div class="ph-af-ueb ph-af-zeile"><input name="fachrichtung" required maxlength="80" placeholder="Fachrichtung, z. B. Kardiologie" aria-label="Fachrichtung">'
            . '<input name="grund" maxlength="500" placeholder="Grund (kurz, freiwillig)" aria-label="Grund"><button type="button" class="ph-af-weg" aria-label="Überweisung entfernen" hidden>&times;</button></div></div>'
            . '<button type="button" class="ph-af-plus">+ weitere Überweisung</button>'
            . (praxisherz_text('af_ueberweisung_hinweis') !== '' ? '<p class="ph-af-wahl"><span>' . esc_html(praxisherz_text('af_ueberweisung_hinweis')) . '</span></p>' : '') . '</fieldset>';
    }
    if (in_array('sonstiges', $arten, true)) {
        $o .= '<fieldset class="ph-af-teil" data-art="sonstiges"><legend>' . praxisherz_anfrage_symbol('sonstiges') . esc_html(praxisherz_text('af_sonstiges_frage')) . '</legend><label class="ph-af-feld" for="' . esc_attr($p) . '-nachricht">Ihre Nachricht</label>'
            . '<textarea id="' . esc_attr($p) . '-nachricht" name="nachricht" required maxlength="1500" rows="4"></textarea></fieldset>';
    }
    $o .= '<div class="ph-af-fang" aria-hidden="true"><label>Webseite <input name="webseite" tabindex="-1" autocomplete="off"></label></div>'
        . '<label class="ph-af-check"><input type="checkbox" name="einwilligung" required> <span>' . esc_html(praxisherz_text('af_einwilligung'))
        . ($datenschutz !== '' ? ' <a href="' . esc_url($datenschutz) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : '') . '</span></label>'
        . '<p class="ph-af-hinweis">' . esc_html(praxisherz_text('af_hinweis')) . '</p>'
        . '<div class="ph-af-fuss"><button type="submit" class="ph-af-senden" disabled>' . esc_html(praxisherz_text('af_senden')) . '</button>'
        . (praxisherz_text('af_schloss') !== '' ? '<span class="ph-af-schloss">' . esc_html(praxisherz_text('af_schloss')) . '</span>' : '') . '</div>'
        . '</fieldset><p class="ph-af-status" role="status" aria-live="polite"></p></form>'
        . '<div class="ph-af-fertig" hidden tabindex="-1"><strong>' . esc_html(praxisherz_text('af_fertig')) . '</strong><p>' . esc_html(praxisherz_text('af_nummer')) . ' <b class="ph-af-nummer"></b>. ' . esc_html(praxisherz_text('af_fertig_text')) . '</p>'
        . '<div class="ph-af-weiter"><button type="button" class="ph-af-neu">' . esc_html(praxisherz_text('af_weiter')) . '</button>' . ($termin !== '' ? praxisherz_anfrage_termin_link($termin, 'ph-af-zweit') : '') . '</div>'
        . (praxisherz_text('af_weiter_klein') !== '' ? '<p class="ph-af-klein">' . esc_html(praxisherz_text('af_weiter_klein')) . '</p>' : '') . '</div>'
        . '</div>';
    return $o;
}

$GLOBALS['praxisherz_anfrage_nr'] = 0;
add_shortcode('praxisherz_anfrage', function () {
    return praxisherz_anfrage_formular('ph-af' . (++$GLOBALS['praxisherz_anfrage_nr']));
});

/** Beschriftung des schwebenden Knopfs: [Symbol, Text, kurzer Text fürs Handy ('' = derselbe)]; null = kein Knopf. Ein eigener Text der Praxis gilt überall. */
function praxisherz_anfrage_knopf_teile(): ?array {
    $a = praxisherz_anfrage_einstellungen();
    $akut = praxisherz_termin_einstellungen() !== null;
    $weitere = (bool)praxisherz_terminarten();
    if ($a ? empty($a['knopf']) : !$akut && !$weitere) return null;
    if (!$a) $a = ['arten' => []];
    $kurz = ['rezept' => 'Rezept', 'ueberweisung' => 'Überweisung', 'sonstiges' => 'Anfrage'];
    $teile = array_map(function ($x) use ($kurz) { return $kurz[$x]; }, $a['arten']);
    if (!empty($a['termin']) || $weitere) array_unshift($teile, 'Termin'); elseif ($akut) array_unshift($teile, 'Akuttermin');   // mit Link gibt es beide Arten im Fenster
    $symbol = $akut || $weitere || !empty($a['termin']) ? 'termin' : 'sonstiges';
    if (praxisherz_text('af_knopf') !== '') return [$symbol, praxisherz_text('af_knopf'), ''];
    return [$symbol, implode(' · ', $teile), count($teile) < 3 ? '' : ($symbol === 'termin' ? 'Termin & Anfrage' : 'Anfrage')];
}

/** Nur der Knopf; am Handy mit kurzem Text. */
function praxisherz_anfrage_taste(): string {
    $t = praxisherz_anfrage_knopf_teile();
    if (!$t) return '';
    return '<button type="button" class="ph-af-knopf" aria-haspopup="dialog">' . praxisherz_anfrage_symbol($t[0])
        . ($t[2] === '' ? '<span>' . esc_html($t[1]) . '</span>' : '<span class="ph-lang">' . esc_html($t[1]) . '</span><span class="ph-kurz">' . esc_html($t[2]) . '</span>') . '</button>';
}

/** Fenster zum Knopf. */
function praxisherz_anfrage_fenster(): string {
    if (!praxisherz_anfrage_knopf_teile()) return '';
    return '<dialog class="ph-af-fenster" aria-labelledby="ph-af-fenster-titel"><div class="ph-af-kopf"><h2 id="ph-af-fenster-titel">' . esc_html(praxisherz_text('af_fenster')) . '</h2>'
        . '<button type="button" class="ph-af-zu" aria-label="Schließen">&times;</button></div>' . praxisherz_anfrage_formular('ph-af-f') . '</dialog>';
}

/** Schwebender Knopf mit Fenster (auf jeder Seite, wenn in Praxisherz eingeschaltet). */
function praxisherz_anfrage_knopf(): string { return praxisherz_anfrage_taste() . praxisherz_anfrage_fenster(); }

/**
 * Knöpfe unten auf jeder Seite (ab 0.22.0 in einem Behälter): am PC Anfrage rechts, Bewerten links. Am Handy schwebt nur einer; „Praxis bewerten“ steht dann ruhig
 * am Seitenende. data-platz = Beschriftung des schwebenden Knopfs: Damit hält hinweise.css am Seitenende genau seine Höhe frei, ganz ohne Skript.
 */
function praxisherz_unten(): string {
    $t = praxisherz_anfrage_knopf_teile();
    $bewerten = praxisherz_bewertung_knopf(true);
    if (!$t && $bewerten === '') return '';
    $platz = !$t ? praxisherz_bewertung_einstellungen()['text'] : ($t[2] !== '' ? $t[2] : $t[1]);
    return '<div class="ph-unten" data-platz="' . esc_attr($platz) . '">' . praxisherz_anfrage_taste() . $bewerten . '</div>' . praxisherz_anfrage_fenster();
}

// ---- Akuttermin online (ab 0.16.0) -----------------------------------------------------------------------------------------
// Freie Zeiten schickt der Praxisserver (POST termine, unterschrieben); wem die Zeit gehört, der vergibt sie: Was hier im Angebot steht, hat die Praxis
// vorher bei sich gesperrt. Dieses Plugin entscheidet nur „Zeit noch frei oder nicht“ und kennt keine Angaben zur Person (nur Geheimtext).
// Zwei eigene Tabellen, ausdrücklich InnoDB: „termin“ (je Buchung oder Absage eine Zeile, dazu eine feste Zeile mit dem Stand) und „termin_zelle“ (je belegtem
// Kästchen eine Zeile, der Name ist einmalig). Buchen ist ein Schritt der Datenbank: Zeile und alle Kästchen zusammen oder gar nichts.
// Buchen liest den Stand mit Lesesperre, der Praxisserver ändert ihn mit Schreibsperre. Deshalb entsteht nach seiner Antwort nie mehr eine Buchung auf einer
// Zeit, die er gerade weggelassen hat. Der Stand liegt bewusst nicht in den Optionen: Die können aus einem Zwischenspeicher alt gelesen werden.
// Antworten nach außen: nur „ok“, „weg“ (Zeit nicht mehr buchbar) oder „zu“ (Störung, angehalten, zu viele Versuche), nie abhängig von der Person.

define('PRAXISHERZ_TERMIN_STAND', '00000000000000000000000000000000');   // Kennung der Zeile mit dem Stand
define('PRAXISHERZ_TERMIN_CT', 8208);              // jedes Paket ist genau so lang: 8192 Byte Klartext + 16 Byte Etikett (gleich TERMIN_STUFE in anfrage.js)
define('PRAXISHERZ_TERMIN_ANGEBOT', 200);          // höchstens so viele Zeiten
define('PRAXISHERZ_TERMIN_GILT', 900);             // so lange gilt ein Angebot ohne neue Übertragung (Sekunden)
define('PRAXISHERZ_TERMIN_OFFEN', 500);            // höchstens so viele nicht abgeholte Zeilen
define('PRAXISHERZ_TERMIN_PAKETE', 20);            // so viele Pakete je Abholen
define('PRAXISHERZ_TERMIN_GRENZEN', ['stunde' => 5, 'tag' => 10, 'alle' => 120]);   // je Anschluss und Stunde bzw. Tag; alle zusammen je Stunde

/** Namen der beiden Tabellen: [Buchungen, belegte Kästchen]. */
function praxisherz_termin_tabellen(): array {
    global $wpdb;
    return [$wpdb->prefix . 'praxisherz_termin', $wpdb->prefix . 'praxisherz_termin_zelle'];
}

/** Kann diese Homepage die Unterschrift des Praxisservers prüfen? Für Termine genügt der HMAC allein nicht. */
function praxisherz_termin_signatur(): bool {
    return function_exists('sodium_crypto_sign_verify_detached') && praxisherz_hinweise_signaturschluessel() !== '';
}

/** Sind beide Tabellen da und wirklich InnoDB? Andere Arten nehmen eine halbe Buchung nicht zurück. */
function praxisherz_termin_innodb(): bool {
    global $wpdb;
    foreach (praxisherz_termin_tabellen() as $t) {
        $s = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($t)), ARRAY_A);
        if (!is_array($s) || strcasecmp((string)($s['Engine'] ?? ''), 'InnoDB') !== 0) return false;
    }
    return true;
}

/** Tabellen anlegen, falls sie fehlen (bei der ersten Übertragung: Nach einer automatischen Aktualisierung läuft kein Aktivierungshaken). */
function praxisherz_termin_anlegen(): bool {
    global $wpdb;
    if (praxisherz_termin_innodb()) return true;
    [$t, $z] = praxisherz_termin_tabellen();
    $art = 'ENGINE=InnoDB DEFAULT CHARACTER SET ascii COLLATE ascii_bin';
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$t} (buchung CHAR(32) NOT NULL PRIMARY KEY, platz VARCHAR(24) NOT NULL, paket MEDIUMTEXT NULL, eingang INT UNSIGNED NOT NULL, bis INT UNSIGNED NOT NULL) {$art}");
    $wpdb->query("CREATE TABLE IF NOT EXISTS {$z} (zelle VARCHAR(32) NOT NULL PRIMARY KEY, buchung CHAR(32) NOT NULL, bis INT UNSIGNED NOT NULL, KEY buchung (buchung)) {$art}");
    return praxisherz_termin_innodb();
}

/** Fehlernummer der letzten Anweisung (0 = keine); über SHOW ERRORS, weil Fehlertexte je Sprache der Datenbank anders lauten. */
function praxisherz_termin_fehler(): int {
    global $wpdb;
    return (int)$wpdb->get_var('SHOW ERRORS', 1);
}

/** Nummer der Verbindung: WordPress verbindet sich nach einem Abbruch still neu, dann gilt der angefangene Schritt nicht mehr. */
function praxisherz_termin_verbindung(): string {
    global $wpdb;
    return (string)$wpdb->get_var('SELECT CONNECTION_ID()');
}

/** Stand aus der Datenbank; null = keiner oder nicht lesbar. $sperre: ' LOCK IN SHARE MODE' beim Buchen, ' FOR UPDATE' beim Übertragen. */
function praxisherz_termin_stand(string $sperre = ''): ?array {
    global $wpdb;
    [$t] = praxisherz_termin_tabellen();
    $w = $wpdb->get_var($wpdb->prepare("SELECT paket FROM {$t} WHERE buchung = %s", PRAXISHERZ_TERMIN_STAND) . $sperre);
    $d = is_string($w) ? json_decode($w, true) : null;
    return is_array($d) ? $d : null;
}

/** Eingeschaltet laut Praxisserver? Nur für die Anzeige (Kachel, Kurzcode); buchbar ist, was im Stand steht. @return array|null ['an' => true, 'telefon' => …] */
function praxisherz_termin_einstellungen(): ?array {
    $o = get_option('praxisherz_termin', null);
    return is_array($o) && ($o['an'] ?? false) === true ? $o : null;
}

/** '' = Zeit ist nach dem Stand buchbar, sonst 'zu' oder 'weg'. $link: was der Browser zu einem Terminlink geschickt hat (ab 0.19.0), sonst ''. */
function praxisherz_termin_moeglich(array $stand, string $platz, int $jetzt, string $link = ''): string {
    if (!praxisherz_termin_offen_fuer($stand, $jetzt)) return 'zu';
    $l = $link !== '' ? praxisherz_terminlink($stand, $link, $jetzt) : null;
    if ($link !== '' && $l === null) return 'zu';
    $a = $stand['angebot'][$platz] ?? null;
    if (!is_array($a) || $a['bis'] <= $jetzt) return 'weg';
    if ($l !== null) return ($a['nr'] ?? 0) === $l['nr'] && $a['beginn'] >= $l['ab'] && $a['beginn'] < ($l['ende'] ?? PHP_INT_MAX) ? '' : 'zu';
    return isset($a['nr']) && !($stand['arten'][$a['nr']]['alle'] ?? false) ? 'weg' : '';     // Zeiten nur für Terminlinks nennt ohne Link niemand
}

/** Nimmt die Praxis gerade Buchungen an? */
function praxisherz_termin_offen_fuer(array $stand, int $jetzt): bool { return ($stand['buchen'] ?? false) === true && (int)($stand['gilt_bis'] ?? 0) > $jetzt && praxisherz_termin_signatur(); }

/** Alle freien Zeiten nach Beginn sortiert, mit nr bei weiteren Terminarten; belegte und zu knappe fehlen. $belegt = vergebene Kästchen als Schlüssel. */
function praxisherz_termin_zeiten(array $stand, array $belegt, int $jetzt): array {
    $zeiten = [];
    if (praxisherz_termin_offen_fuer($stand, $jetzt)) foreach ($stand['angebot'] as $platz => $a) {
        if ($a['bis'] > $jetzt && !array_intersect_key($belegt, array_flip($a['zellen']))) $zeiten[] = ['platz' => (string)$platz, 'beginn' => $a['beginn'], 'ende' => $a['ende'], 'nr' => $a['nr'] ?? 0];
    }
    usort($zeiten, static function ($a, $b) { return $a['beginn'] - $b['beginn']; });
    return $zeiten;
}

/** Vergebene Kästchen als Schlüssel. */
function praxisherz_termin_belegt(): array { global $wpdb; return array_flip($wpdb->get_col('SELECT zelle FROM ' . praxisherz_termin_tabellen()[1])); }

/** Freie Zeiten, Anlässe und Wörter für das Formular. Nie im HTML: Die Seite kann aus einem Zwischenspeicher kommen. */
function praxisherz_termin_frei_route($anfrage) {
    global $wpdb;
    $still = $wpdb->suppress_errors(true);
    $jetzt = time();
    $s = praxisherz_termin_stand() ?? [];
    // Meldet sich der Praxisserver seit einem Tag nicht mehr, räumt sonst niemand auf.
    if ($s && (int)($s['gilt_bis'] ?? 0) < $jetzt - DAY_IN_SECONDS) praxisherz_termin_aufraeumen($jetzt);
    // Zeiten weiterer Terminarten stehen nie in „zeiten“: Ein altes Skript aus einem Zwischenspeicher böte sie sonst als Akuttermin an
    $je = [];
    foreach (praxisherz_termin_offen_fuer($s, $jetzt) ? praxisherz_termin_zeiten($s, praxisherz_termin_belegt(), $jetzt) : [] as $z) $je[$z['nr']][] = array_diff_key($z, ['nr' => 1]);
    $zeiten = $je[0] ?? [];
    $wpdb->suppress_errors($still);
    $t = $s['texte'] ?? [];
    $o = ['ok' => true, 'buchen' => (bool)$zeiten, 'zeiten' => $zeiten, 'schluessel' => (string)($s['schluessel'] ?? '')];
    foreach (['anlaesse', 'notfall', 'krise', 'rezept', 'ueberweisung'] as $k) $o[$k] = $t[$k] ?? [];
    foreach (['hinweis', 'telefon'] as $k) $o[$k] = $t[$k] ?? '';
    $o += ['regeln' => (object)($t['regeln'] ?? []), 'nr' => $t['nr'] ?? 0, 'neu' => $t['neu'] ?? 0, 'vermerk' => $t['vermerk'] ?? false];   // ab 0.18.0, auch angehalten: Absagen geht immer
    // Ab 0.19.0: Terminarten „für alle“ mit ihren Zeiten (auch ohne freie) und die Frage vor dem Akuttermin. Was es nur mit Terminlink gibt, steht hier nie.
    $o += ['frage' => $t['frage'] ?? null, 'arten' => []];
    foreach ($s['arten'] ?? [] as $nr => $a) if ($a['alle']) $o['arten'][] = ['nr' => (int)$nr, 'name' => $a['name'], 'anruf' => $a['anruf'], 'hinweis' => $a['hinweis'], 'frage' => $a['frage']] + (array)($a['fuer'] ?? []) + (empty($a['neu']) ? [] : ['neu' => true]) + ['zeiten' => $je[$nr] ?? []];
    if (!empty($t['erinnern'])) $o['erinnern'] = $t['erinnern'];
    if (!empty($t['sprachen'])) $o['sprachen'] = true;
    return praxisherz_anfrage_antwort($o + ['jetzt' => $jetzt]);
}

/** Buchung oder Absage aus dem Browser. Status und Aufbau der Antwort sind immer gleich. */
function praxisherz_termin_route($anfrage) {
    global $wpdb;
    $still = $wpdb->suppress_errors(true);   // sonst stünde bei eingeschalteter Fehlersuche die ganze Anweisung im Protokoll
    $koerper = (string)$anfrage->get_body();
    $grund = strlen($koerper) > 32768 ? 'zu' : praxisherz_termin_annehmen(json_decode($koerper, true), time(), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $wpdb->suppress_errors($still);
    return praxisherz_anfrage_antwort($grund === '' ? ['ok' => true] : ['ok' => false, 'grund' => $grund]);
}

/** Prüfen und speichern; '' = angenommen, sonst 'weg' oder 'zu'. platz '' = Absage. */
function praxisherz_termin_annehmen($d, int $jetzt, string $ip): string {
    if (!is_array($d)) return 'zu';
    if (($d['webseite'] ?? '') !== '') return '';   // Fangfeld: scheinbar angenommen
    $id = $d['buchung'] ?? null;
    $platz = $d['platz'] ?? null;
    if (!is_string($id) || !preg_match('/^[0-9a-f]{32}$/D', $id) || $id === PRAXISHERZ_TERMIN_STAND || !is_string($platz) || ($platz !== '' && !praxisherz_termin_platz_gueltig($platz))) return 'zu';
    foreach (['epk', 'kem', 'iv', 'ct', 'ticket', 'zahl', 'link'] as $f) if (!is_string($d[$f] ?? '')) return 'zu';
    $link = $platz !== '' ? (string)($d['link'] ?? '') : '';
    $paket = praxisherz_anfrage_paket($d);
    if ($paket === null || strlen((string)base64_decode($paket['ct'], true)) !== PRAXISHERZ_TERMIN_CT) return 'zu';
    // Wiederholung nach verlorener Antwort: dieselbe Kennung bekommt dieselbe Antwort, ohne neues Ticket.
    $da = praxisherz_termin_gespeichert($id);
    if ($da !== null) return $da === $platz ? '' : 'zu';
    $stand = praxisherz_termin_stand();
    if ($stand === null || empty($stand['schluessel'])) return 'zu';
    if ($platz !== '' && ($g = praxisherz_termin_moeglich($stand, $platz, $jetzt, $link)) !== '') return $g;
    if (!preg_match('/^([0-9]{9,11})\.([0-9a-f]{16})\.([0-9a-f]{64})$/D', $d['ticket'] ?? '', $m) || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], praxisherz_anfrage_geheim()), $m[3])) return 'zu';
    $alter = $jetzt - (int)$m[1];
    if ($alter < PRAXISHERZ_ANFRAGE_MIN_SEKUNDEN || $alter > 7200 || !praxisherz_anfrage_pow_ok($d['ticket'], $d['zahl'] ?? '', PRAXISHERZ_ANFRAGE_BITS)) return 'zu';
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_TICKET, $jetzt);
    praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_ZAEHLER, $jetzt);
    if (praxisherz_termin_offen() >= PRAXISHERZ_TERMIN_OFFEN) return 'zu';
    if (!praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_TICKET . $m[2], sprintf('%010d', (int)$m[1] + 7300))) return 'zu';
    // Eigene Zähler, getrennt von Anfragen und Bewerbungen. Je Anschluss zählen Buchung und Absage zusammen, alle zusammen je für sich: Viele Absagen sperren das Buchen nicht und umgekehrt.
    $a = praxisherz_anfrage_anschluss($ip, $jetzt);
    $std = intdiv($jetzt, HOUR_IN_SECONDS);
    $g = '';
    $belegt = [];
    foreach ([['th_' . $a . '_' . $std, PRAXISHERZ_TERMIN_GRENZEN['stunde'], ($std + 1) * HOUR_IN_SECONDS], ['td_' . $a, PRAXISHERZ_TERMIN_GRENZEN['tag'], $jetzt + DAY_IN_SECONDS],
        [($platz === '' ? 'ta_' : 'tg_') . $std, PRAXISHERZ_TERMIN_GRENZEN['alle'], ($std + 1) * HOUR_IN_SECONDS]] as [$name, $grenze, $bis]) {
        $zeile = praxisherz_anfrage_platz_zeile($name, $grenze, $bis);
        if ($zeile === '') { $g = 'zu'; break; }
        $belegt[] = $zeile;
    }
    if ($g === '') $g = praxisherz_termin_speichern($id, $platz, $paket, $jetzt, $link);
    // Wer nichts bekommen hat, verbraucht auch nichts: Sonst sperrte eine beliebte Zeit den Nächsten im selben Haushalt aus.
    if ($g !== '') foreach ($belegt as $zeile) praxisherz_ablage_weg($zeile);
    return $g;
}

function praxisherz_termin_platz_gueltig(string $platz): bool { return strlen($platz) <= 24 && preg_match('/^[0-9]{9,11}\.[0-9]{1,12}$/D', $platz) === 1; }

/** Platz einer schon gespeicherten Buchung ('' = Absage) oder null. */
function praxisherz_termin_gespeichert(string $id): ?string {
    global $wpdb;
    [$t] = praxisherz_termin_tabellen();
    $z = $wpdb->get_row($wpdb->prepare("SELECT platz FROM {$t} WHERE buchung = %s", $id), ARRAY_A);
    return is_array($z) ? (string)$z['platz'] : null;
}

/** Zahl der nicht abgeholten Pakete. */
function praxisherz_termin_offen(): int {
    global $wpdb;
    [$t] = praxisherz_termin_tabellen();
    return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE paket IS NOT NULL AND buchung <> %s", PRAXISHERZ_TERMIN_STAND));
}

/** Buchung oder Absage speichern; bei gegenseitigem Warten der Datenbank bis zu dreimal wiederholen, zusammen höchstens so lange, wie der Browser wartet. */
function praxisherz_termin_speichern(string $id, string $platz, array $paket, int $jetzt, string $link = ''): string {
    global $wpdb;
    $wpdb->query('SET SESSION innodb_lock_wait_timeout = 4');   // üblich sind 50 Sekunden, so lange wartet kein Patient
    for ($versuch = 0, $ende = microtime(true) + 6; $versuch < 4 && microtime(true) < $ende; $versuch++) {
        $g = praxisherz_termin_versuch($id, $platz, $paket, $jetzt, $link);
        if ($g === 'doppelt') return praxisherz_termin_gespeichert($id) === $platz ? '' : 'zu';
        if ($g !== 'nochmal') return $g;
        usleep(random_int(20000, 120000));
    }
    return 'zu';
}

/** Ein Versuch: '' | 'weg' | 'zu' | 'doppelt' (dieselbe Buchung kam zugleich an) | 'nochmal'. */
function praxisherz_termin_versuch(string $id, string $platz, array $paket, int $jetzt, string $link = ''): string {
    global $wpdb;
    [$t, $z] = praxisherz_termin_tabellen();
    $verbindung = praxisherz_termin_verbindung();
    if ($wpdb->query('START TRANSACTION') === false) return 'zu';
    $zurueck = static function (string $g) use ($wpdb): string { $wpdb->query('ROLLBACK'); return $g; };
    // 1213 gegenseitiges Warten, 1205 zu lange gewartet, 1020 Zeile inzwischen geändert
    $grund = static function (string $doppelt): string { $f = praxisherz_termin_fehler(); return $f === 1062 ? $doppelt : (in_array($f, [1213, 1205, 1020], true) ? 'nochmal' : 'zu'); };
    $bis = $jetzt + 7 * DAY_IN_SECONDS;
    $zellen = [];
    if ($platz !== '') {
        $stand = praxisherz_termin_stand(' LOCK IN SHARE MODE');
        if ($stand === null) return $zurueck($grund('zu'));
        if (($g = praxisherz_termin_moeglich($stand, $platz, $jetzt, $link)) !== '') return $zurueck($g);
        $bis = $stand['angebot'][$platz]['ende'] + DAY_IN_SECONDS;
        $zellen = $stand['angebot'][$platz]['zellen'];
        if ($link !== '') {     // ein Kästchen für den Link: So bucht er genau einmal, auch bei zwei Klicks zugleich. Es bleibt, solange der Link gälte.
            $l = praxisherz_terminlink($stand, $link, $jetzt);
            $zellen[] = $l['zelle'];
            $bis = max($bis, $l['bis'] + DAY_IN_SECONDS);
        }
        sort($zellen, SORT_STRING);   // immer dieselbe Reihenfolge, damit zwei Buchungen nicht gegenseitig aufeinander warten
    }
    if ($wpdb->query($wpdb->prepare("INSERT INTO {$t} (buchung, platz, paket, eingang, bis) VALUES (%s, %s, %s, %d, %d)", $id, $platz, (string)wp_json_encode($paket), $jetzt, $bis)) !== 1) return $zurueck($grund('doppelt'));
    if ($zellen) {
        $werte = [];
        foreach ($zellen as $k) array_push($werte, $k, $id, $bis);
        // Ein einziger Befehl ohne IGNORE: Ist ein Kästchen vergeben, gilt keines.
        if ($wpdb->query($wpdb->prepare("INSERT INTO {$z} (zelle, buchung, bis) VALUES " . implode(', ', array_fill(0, count($zellen), '(%s, %s, %d)')), ...$werte)) !== count($zellen)) return $zurueck($grund('weg'));
    }
    $fertig = $wpdb->query('COMMIT') !== false;
    if ($fertig && praxisherz_termin_verbindung() === $verbindung) return '';
    // Verbindung zwischendurch abgerissen: nachsehen, was wirklich gespeichert ist. Halbes wird entfernt.
    $n = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$z} WHERE buchung = %s", $id));
    if (praxisherz_termin_gespeichert($id) === $platz && $n === count($zellen)) return '';
    $wpdb->query($wpdb->prepare("DELETE FROM {$z} WHERE buchung = %s", $id));
    $wpdb->query($wpdb->prepare("DELETE FROM {$t} WHERE buchung = %s", $id));
    return 'zu';
}

/** Löschen einen Tag nach dem Termin; nicht Abgeholtes bleibt bis zu sechs Tage länger verschlüsselt liegen (Praxisserver war aus). */
function praxisherz_termin_aufraeumen(int $jetzt): bool {
    global $wpdb;
    [$t, $z] = praxisherz_termin_tabellen();
    return $wpdb->query($wpdb->prepare("DELETE FROM {$t} WHERE buchung <> %s AND ((paket IS NULL AND bis < %d) OR bis < %d)", PRAXISHERZ_TERMIN_STAND, $jetzt, $jetzt - 6 * DAY_IN_SECONDS)) !== false
        && $wpdb->query($wpdb->prepare("DELETE FROM {$z} WHERE bis < %d", $jetzt)) !== false;
}

/** Texte zum Akuttermin säubern: Anlässe, Wörter, Hinweis, Telefon. */
function praxisherz_termin_texte($d): array {
    $d = is_array($d) ? $d : [];
    $worte = static function ($l, int $max): array {
        $o = [];
        foreach (array_slice(is_array($l) ? $l : [], 0, $max) as $w) if (($w = (string)praxisherz_text_pruefen($w, 60, 1)) !== '') $o[] = $w;
        return $o;
    };
    $anlaesse = [];
    foreach (array_slice(is_array($d['anlaesse'] ?? null) ? $d['anlaesse'] : [], 0, 40) as $a) {
        $name = is_array($a) ? (string)praxisherz_text_pruefen($a['name'] ?? null, 60, 1) : '';
        if ($name === '' || !is_int($a['id'] ?? null) || $a['id'] < 1) continue;
        $anlaesse[] = ['id' => $a['id'], 'name' => $name, 'symbol' => is_string($a['symbol'] ?? null) && preg_match('/^[a-z0-9-]{1,30}$/D', $a['symbol']) ? $a['symbol'] : '', 'woerter' => $worte($a['woerter'] ?? null, 40)];
    }
    $o = ['anlaesse' => $anlaesse];
    foreach (['notfall', 'krise', 'rezept', 'ueberweisung'] as $k) $o[$k] = $worte($d[$k] ?? null, 200);
    $o['hinweis'] = (string)praxisherz_text_pruefen($d['hinweis'] ?? null, 160, 1);
    $o['telefon'] = is_string($d['telefon'] ?? null) && preg_match('~^[0-9+][0-9 ()/-]{2,29}$~D', $d['telefon']) ? $d['telefon'] : '';
    if (is_array($d['frage'] ?? null)) $o['frage'] = $d['frage'];     // geprüft in praxisherz_termine_bereinigen
    if (praxisherz_termin_erinnern($d)) $o['erinnern'] = $d['erinnern'];
    if (($d['sprachen'] ?? null) === true) $o['sprachen'] = true;     // ab 0.20.0: Sprachwahl über den Terminformularen
    return $o + praxisherz_termin_regeln($d);
}

/**
 * Regeln je Terminart für die Seite hinter dem Link (ab 0.18.0). Schlüssel ist die öffentliche Nummer der Terminart, der Name steht nie dabei:
 * v = Patienten dürfen verschieben, bis = so viele Minuten vorher, warn = darunter erst nachfragen (0 = nie), text = eigener Text dazu, vor = Vorbereitung,
 * a = die Praxis ruft an. nr = Nummer des Akuttermins (nur zu ihm gehören die Zeiten im Angebot), neu = so viele Tage nach einem Termin, den die Praxis abgesagt hat,
 * darf eine neue Zeit gewählt werden, vermerk = die Praxis vermerkt kurzfristige Änderungen. Was fehlt, bleibt weg (älterer Praxisserver).
 */
function praxisherz_termin_regeln(array $d): array {
    $zahl = static function ($w, int $max): int { return is_int($w) ? max(0, min($max, $w)) : 0; };
    $o = [];
    if (is_array($d['regeln'] ?? null)) {
        $o['regeln'] = [];
        foreach ($d['regeln'] as $nr => $r) {
            if (!is_int($nr) || $nr < 1 || $nr > 63 || !is_array($r)) continue;
            // Ohne gültige Frist kein Verschieben: Sonst ginge es bis zur letzten Minute
            $o['regeln'][$nr] = ['v' => ($r['v'] ?? null) === true && is_int($r['bis'] ?? null), 'bis' => $zahl($r['bis'] ?? null, 10080), 'warn' => $zahl($r['warn'] ?? null, 20160),
                'text' => (string)praxisherz_text_pruefen($r['text'] ?? null, 300, 1), 'vor' => (string)praxisherz_text_pruefen($r['vor'] ?? null, 160, 1), 'a' => ($r['a'] ?? null) === true];
        }
    }
    if (is_int($d['nr'] ?? null)) $o['nr'] = $d['nr'] >= 1 && $d['nr'] <= 63 ? $d['nr'] : 0;
    if (is_int($d['neu'] ?? null)) $o['neu'] = $zahl($d['neu'], 14);
    if (is_bool($d['vermerk'] ?? null)) $o['vermerk'] = $d['vermerk'];
    return $o;
}

/** Eine Zeit prüfen und unter ihrem platz in $angebot legen; false = ungültig oder schon da. $spaetestens = letzter erlaubter Beginn, $nr = weitere Terminart (0 = Akuttermin). */
function praxisherz_termin_zeit($a, array &$angebot, int $spaetestens, int $nr = 0): bool {
    if (!is_array($a) || !is_string($a['platz'] ?? null) || !praxisherz_termin_platz_gueltig($a['platz']) || isset($angebot[$a['platz']])) return false;
    foreach (['beginn', 'ende', 'bis'] as $f) if (!is_int($a[$f] ?? null)) return false;
    if ($a['beginn'] >= $a['ende'] || $a['ende'] > $a['beginn'] + DAY_IN_SECONDS || $a['bis'] > $a['beginn'] || $a['beginn'] > $spaetestens) return false;
    $zellen = is_array($a['zellen'] ?? null) ? array_values($a['zellen']) : [];
    if (!$zellen || count($zellen) > 100) return false;
    foreach ($zellen as $z) if (!is_string($z) || !preg_match('/^[A-Za-z0-9._:-]{1,32}$/D', $z)) return false;
    if (count(array_unique($zellen)) !== count($zellen)) return false;
    $angebot[$a['platz']] = ['beginn' => $a['beginn'], 'ende' => $a['ende'], 'bis' => $a['bis'], 'zellen' => $zellen] + ($nr ? ['nr' => $nr] : []);
    return true;
}

/** Übertragung prüfen; null = falscher Aufbau (dann ändert sich nichts). Eine einzige ungültige Zeit lässt alles scheitern: Die Praxis soll es merken. */
function praxisherz_termine_bereinigen($d, int $jetzt): ?array {
    $zahl = static function ($w) use ($jetzt): bool { return is_int($w) && $w > 0 && $w < ($jetzt + DAY_IN_SECONDS) * 1000; };   // Millisekunden; aus der Zukunft bliebe die Homepage sonst für immer taub
    if (!is_array($d) || ($d['format'] ?? null) !== 1 || !$zahl($d['lauf'] ?? null) || !$zahl($d['folge'] ?? null) || !is_bool($d['buchen'] ?? null) || !is_array($d['angebot'] ?? null) || count($d['angebot']) > PRAXISHERZ_TERMIN_ANGEBOT) return null;
    $schluessel = is_string($d['schluessel'] ?? null) ? praxisherz_anfrage_schluessel($d['schluessel']) : null;
    if ($schluessel === null) return null;
    $angebot = [];
    foreach ($d['angebot'] as $a) if (!praxisherz_termin_zeit($a, $angebot, $jetzt + 15 * DAY_IN_SECONDS)) return null;
    $t = is_array($d['texte'] ?? null) ? $d['texte'] : [];
    $weitere = praxisherz_terminarten_bereinigen($d, $angebot, $jetzt);
    $frage = praxisherz_terminart_frage($t['frage'] ?? null);
    if ($weitere === null || $frage === false) return null;
    $t['frage'] = $frage;
    $kennungen = static function ($l): array {
        return array_values(array_filter(array_slice(is_array($l) ? $l : [], 0, 500), static function ($x) { return is_string($x) && preg_match('/^[0-9a-f]{32}$/D', $x) === 1 && $x !== PRAXISHERZ_TERMIN_STAND; }));
    };
    $gilt = is_int($d['gilt'] ?? null) ? max(60, min(PRAXISHERZ_TERMIN_GILT, $d['gilt'])) : PRAXISHERZ_TERMIN_GILT;
    return ['zeigen' => ($d['zeigen'] ?? true) !== false, 'quittung' => $kennungen($d['quittung'] ?? null), 'frei' => $kennungen($d['frei'] ?? null),
        'stand' => ['lauf' => $d['lauf'], 'folge' => $d['folge'], 'gilt_bis' => $jetzt + $gilt, 'buchen' => $d['buchen'], 'angebot' => $angebot, 'schluessel' => $schluessel, 'texte' => praxisherz_termin_texte($t)] + $weitere];
}

/** Abgleich mit dem Praxisserver: Angebot ersetzen, Abgeholtes quittieren, Kästchen freigeben, Buchungen und Pakete zurückgeben. */
function praxisherz_termine_route($anfrage) {
    global $wpdb;
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > PRAXISHERZ_HINWEISE_MAX_KOERPER) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'zu groß'], 413);
    $grund = praxisherz_hinweise_ablehnen($anfrage, $koerper, 'termine');
    if ($grund !== null) return praxisherz_anfrage_antwort(['ok' => false, 'message' => $grund], 403);
    $still = $wpdb->suppress_errors(true);
    [$antwort, $status] = praxisherz_termine_abgleichen(json_decode($koerper, true), time());
    $wpdb->suppress_errors($still);
    return praxisherz_anfrage_antwort($antwort + ['signatur' => praxisherz_termin_signatur() ? 'bekannt' : 'fehlt', 'plugin' => PRAXISHERZ_HINWEISE_VERSION, 'uhr' => time()], $status);
}

/** @return array [Antwort, HTTP-Status]; ok = false heißt immer: nichts geändert, keine Zeit gilt als geholt. */
function praxisherz_termine_abgleichen($d, int $jetzt): array {
    global $wpdb;
    $nein = static function (string $grund, string $text, array $mehr = [], int $status = 200): array { return [['ok' => false, 'grund' => $grund, 'message' => $text] + $mehr, $status]; };
    if (!praxisherz_termin_signatur()) return $nein('signatur', 'Unterschrift des Praxisservers hier nicht prüfbar');
    $d = praxisherz_termine_bereinigen($d, $jetzt);
    if ($d === null) return $nein('format', 'Aufbau der Termine ungültig', [], 422);
    [$t, $z] = praxisherz_termin_tabellen();
    $stand = PRAXISHERZ_TERMIN_STAND;
    if (!praxisherz_termin_anlegen()) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$t} WHERE buchung = %s", $stand));   // falls die Tabelle inzwischen eine andere Art hat: sofort kein Angebot mehr
        return $nein('tabellen', 'Der Webspace kann die Tabellen für Termine nicht anlegen (InnoDB)', ['tabellen' => false]);
    }
    $stoerung = $nein('stoerung', 'Die Datenbank der Homepage antwortet nicht', [], 503);
    $wpdb->query('SET SESSION innodb_lock_wait_timeout = 4');
    // Zeile mit dem Stand anlegen, damit die Sperre unten immer etwas zum Sperren hat
    $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t} (buchung, platz, paket, eingang, bis) VALUES (%s, '', '{}', 0, 4294967295)", $stand));
    $verbindung = praxisherz_termin_verbindung();
    if ($wpdb->query('START TRANSACTION') === false) return $stoerung;
    $alt = praxisherz_termin_stand(' FOR UPDATE');
    if ($alt === null) { $wpdb->query('ROLLBACK'); return $stoerung; }
    $lauf = (int)($alt['lauf'] ?? 0);
    $folge = (int)($alt['folge'] ?? 0);
    if ($d['stand']['lauf'] <= $lauf || $d['stand']['folge'] < $folge) {
        $wpdb->query('ROLLBACK');
        return $nein('alt', 'veraltete Übertragung', ['lauf' => $lauf, 'folge' => $folge, 'tabellen' => true]);
    }
    $ok = true;
    $tun = static function (string $sql, array $werte) use ($wpdb, &$ok): void { if ($ok) $ok = $wpdb->query($wpdb->prepare($sql, ...$werte)) !== false; };
    $in = static function (array $l): string { return '(' . implode(', ', array_fill(0, count($l), '%s')) . ')'; };
    if ($d['quittung']) $tun("UPDATE {$t} SET paket = NULL WHERE paket IS NOT NULL AND buchung IN " . $in($d['quittung']), $d['quittung']);
    if ($d['frei']) $tun("DELETE FROM {$z} WHERE buchung IN " . $in($d['frei']), $d['frei']);   // die Zeile der Buchung bleibt: Sonst buchte eine verspätete Wiederholung neu
    $tun("UPDATE {$t} SET paket = %s, eingang = %d WHERE buchung = %s", [(string)wp_json_encode($d['stand']), $jetzt, $stand]);
    $ok = $ok && praxisherz_termin_aufraeumen($jetzt);
    $holen = static function (string $sql, array $werte) use ($wpdb, &$ok): array { $l = $ok ? $wpdb->get_results($wpdb->prepare($sql, ...$werte), ARRAY_A) : null; if ($wpdb->last_error !== '' || !is_array($l)) { $ok = false; return []; } return $l; };
    $buchungen = $holen("SELECT buchung, platz FROM {$t} WHERE platz <> '' AND bis > %d AND EXISTS (SELECT 1 FROM {$z} WHERE {$z}.buchung = {$t}.buchung) ORDER BY platz", [$jetzt]);
    $zeilen = $holen("SELECT buchung, platz, paket, eingang FROM {$t} WHERE paket IS NOT NULL AND buchung <> %s ORDER BY eingang, buchung LIMIT %d", [$stand, PRAXISHERZ_TERMIN_PAKETE + 1]);
    if (!$ok) { $wpdb->query('ROLLBACK'); return $stoerung; }
    if ($wpdb->query('COMMIT') === false || praxisherz_termin_verbindung() !== $verbindung) return $stoerung;
    $pakete = [];
    foreach (array_slice($zeilen, 0, PRAXISHERZ_TERMIN_PAKETE) as $x) $pakete[] = ['buchung' => $x['buchung'], 'platz' => $x['platz'], 'eingang' => (int)$x['eingang']] + (array)json_decode((string)$x['paket'], true);
    // Für die Anzeige (Kachel, Kurzcode, Telefonnummer ohne Skript) genügt eine Option.
    $zeige = ['an' => $d['zeigen'], 'telefon' => $d['stand']['texte']['telefon']];
    $namen = [];
    foreach ($d['stand']['arten'] ?? [] as $a) if ($a['alle']) $namen[] = $a['name'];
    if ($namen) {
        $fuerNeue = array_column(array_filter($d['stand']['arten'], static function ($a) { return $a['alle'] && !empty($a['neu']); }), 'name');
        $zeige['arten'] = array_merge(array_values(array_diff($namen, $fuerNeue)), $fuerNeue);     // die für neue Patienten zuletzt, neu = wie viele
        if ($fuerNeue) $zeige['neu'] = count($fuerNeue);
    }
    if (get_option('praxisherz_termin', null) !== $zeige) { update_option('praxisherz_termin', $zeige, true); praxisherz_hinweise_cache_leeren(); }
    return [['ok' => true, 'lauf' => $d['stand']['lauf'], 'folge' => $d['stand']['folge'], 'vorher' => $folge, 'tabellen' => true, 'schluessel' => hash('sha256', $d['stand']['schluessel']),
        'buchungen' => $buchungen, 'pakete' => $pakete, 'mehr' => count($zeilen) > PRAXISHERZ_TERMIN_PAKETE], 200];
}

/** Taste zum Anrufen; ohne Nummer nichts. */
function praxisherz_termin_anruf(string $nummer, string $klasse, string $text = ''): string {
    if ($nummer === '') return '';
    return '<a class="' . esc_attr($klasse) . '" href="tel:' . esc_attr((string)preg_replace('/[^0-9+]/', '', $nummer)) . '">' . praxisherz_anfrage_symbol('anruf') . '<span>' . esc_html($text !== '' ? $text : $nummer) . '</span></a>';
}

/** Kachel im Fenster der Online-Anfrage; '' = Akuttermin nicht eingerichtet. Ohne Skript bleibt sie gesperrt und nennt die Telefonnummer. */
function praxisherz_termin_kachel(): string {
    $e = praxisherz_termin_einstellungen();
    if (!$e) return '';
    return '<button type="button" class="ph-af-kachel ph-t-kachel" disabled>' . praxisherz_anfrage_symbol('akut') . '<span><b>Ich bin akut krank</b><small>Bitte rufen Sie uns an' . ($e['telefon'] !== '' ? ': ' . esc_html($e['telefon']) : '') . '</small></span></button>';
}

/** Notfallzeile; steht in jedem Schritt oben. Text und Nummern sind fest: Sie dürfen nicht von einer Einstellung abhängen. */
function praxisherz_termin_notfall(): string {
    return '<div class="ph-t-notfall"><p><b>Notfall?</b> <span>Brustschmerz oder plötzliche starke Atemnot</span></p>' . praxisherz_termin_anruf('112', 'ph-t-112') . praxisherz_termin_anruf('116117', 'ph-t-116', '116 117') . '</div>';
}

/**
 * Akuttermin buchen in drei Schritten. Ohne Skript (oder mit einem alten Skript aus dem Zwischenspeicher) steht nur da, wie man anruft; alles andere schaltet
 * anfrage.js frei. $wege: Arten der Online-Anfrage, zu denen es von hier aus weitergeht. $termin: Adresse für alle anderen Termine (nur beim Kurzcode: Dort
 * sieht man die Kacheln nicht, und der schwebende Knopf ist auf dieser Seite weg); $allein: aus demselben Grund steht dort auch der Weg zu den weiteren Terminarten.
 */
function praxisherz_termin_formular(string $p, array $wege, string $termin = '', bool $allein = false): string {
    $e = praxisherz_termin_einstellungen();
    if (!$e) return '';
    $weg = static function (string $art, string $titel, string $klein): string {
        return '<button type="button" class="ph-t-weg" data-weg="' . esc_attr($art) . '" hidden><span><b>' . esc_html($titel) . '</b><small>' . esc_html($klein) . '</small></span>' . praxisherz_anfrage_symbol('weiter') . '</button>';
    };
    $melden = in_array('sonstiges', $wege, true) ? $weg('sonstiges', 'Praxis soll sich melden', 'per Anruf oder SMS') : '';
    $ohne = implode(' ', array_intersect(['rezept', 'ueberweisung'], $wege));
    $namen = ['rezept' => 'Nur ein Rezept?', 'ueberweisung' => 'Nur eine Überweisung?', 'rezept ueberweisung' => 'Nur Rezept oder Überweisung?'];
    $rezept = $ohne !== '' ? $weg($ohne, $namen[$ohne], 'Dafür brauchen Sie keinen Termin.') : '';
    $andere = ($allein && praxisherz_terminarten() ? '<button type="button" class="ph-t-weg ph-a-hin" hidden><span><b>Termin buchen</b><small>' . esc_html(praxisherz_terminarten_kurz()) . '</small></span>' . praxisherz_anfrage_symbol('weiter') . '</button>' : '')
        . ($termin !== '' ? praxisherz_anfrage_termin_link($termin, 'ph-t-weg ph-t-andere') : '');
    $bedarf = '';
    foreach ([['rezept', 'tablette', 'Rezept', 'nur für die akuten Beschwerden'], ['au', 'au', 'Krankschreibung', 'AU für die Arbeit']] as [$wert, $symbol, $titel, $klein]) {
        $bedarf .= '<label class="ph-t-wahl ph-t-breit"><input type="checkbox" name="bedarf" value="' . $wert . '">' . praxisherz_anfrage_symbol($symbol) . '<span><b>' . $titel . '</b><small>' . $klein . '</small></span><i aria-hidden="true"></i></label>';
    }
    return '<div class="ph-anfrage ph-termin" data-route="' . esc_attr(home_url('/?rest_route=/praxisherz/v1')) . '" data-telefon="' . esc_attr($e['telefon']) . '">'
        . '<div class="ph-t-kopf"><button type="button" class="ph-t-zurueck" aria-label="Zurück" hidden>' . praxisherz_anfrage_symbol('zurueck') . '</button><div><h3 class="ph-t-titel" tabindex="-1">Akuttermin</h3><p class="ph-t-schritt" hidden></p></div></div>'
        . praxisherz_termin_notfall() . praxisherz_anfrage_urlaub()
        // Bitte anrufen: steht ohne Skript da und wenn gerade nichts buchbar ist. Immer derselbe Satz, gleich aus welchem Grund.
        . '<div class="ph-t-seite" data-seite="anruf"><p class="ph-t-gross">Bitte rufen Sie uns an</p><p class="ph-t-satz">Online gerade nicht möglich, bitte rufen Sie uns an.</p>'
        . praxisherz_termin_anruf($e['telefon'], 'ph-t-haupt') . '<p class="ph-t-klein">Praxis geschlossen? Ärztlicher Bereitschaftsdienst: <a href="tel:116117">116&nbsp;117</a></p><button type="button" class="ph-t-zweit ph-t-nochmal" hidden>Noch einmal versuchen</button>' . $melden . $andere . '</div>'
        . '<div class="ph-t-seite ph-t-laden" data-seite="laden" role="status" hidden>Freie Zeiten werden geladen …</div>'
        . '<form class="ph-t-form" method="post" autocomplete="off" novalidate hidden><fieldset class="ph-af-sperre" disabled><p class="ph-t-nur">Nur für akute Beschwerden, keine anderen Anliegen.</p>'
        // Schritt 1: Worum geht es?
        . '<div class="ph-t-seite" data-seite="1" hidden><p class="ph-t-frage">Worum geht es? <small>Mehreres möglich</small></p><div class="ph-t-anlaesse" role="group" aria-label="Worum geht es?"></div>'
        . '<label class="ph-af-feld" for="' . esc_attr($p) . '-t-text">Oder schreiben Sie es kurz:</label><input id="' . esc_attr($p) . '-t-text" name="text" maxlength="120" autocomplete="off" placeholder="zum Beispiel: Ohr tut weh"><p class="ph-t-klein">Bitte ohne Namen.</p>'
        . '<div class="ph-t-vorschlag" aria-live="polite"></div>'
        . '<p class="ph-t-frage">Brauchen Sie zusätzlich etwas? <small>Freiwillig</small></p><div class="ph-t-bedarf" role="group" aria-label="Brauchen Sie zusätzlich etwas?">' . $bedarf . '</div><div class="ph-t-au" hidden></div>'
        . '<div class="ph-t-fuss"><p class="ph-t-fehlt" role="status"></p><button type="button" class="ph-t-haupt ph-t-weiter"><span>Weiter</span>' . praxisherz_anfrage_symbol('weiter') . '</button></div>'
        . '<div class="ph-t-wege">' . $rezept . $melden . $andere . '</div></div>'
        // Schritt 2: Zeit wählen
        . '<div class="ph-t-seite" data-seite="2" hidden><p class="ph-t-meldung" role="status"></p><div class="ph-t-naechster"></div><div class="ph-t-zeiten"></div></div>'
        // Krankschreibung noch einmal fragen, wenn der gewählte Termin an einem anderen Tag liegt
        . '<div class="ph-t-seite" data-seite="au" hidden><p class="ph-t-meldung">Ihr Termin ist an einem anderen Tag. Bitte prüfen Sie die Tage der Krankschreibung.</p><div class="ph-t-auplatz"></div><div class="ph-t-fuss"><p class="ph-t-fehlt" role="status"></p><button type="button" class="ph-t-haupt ph-t-auweiter"><span>Weiter</span>' . praxisherz_anfrage_symbol('weiter') . '</button></div></div>'
        // Schritt 3: Für wen?
        . '<div class="ph-t-seite" data-seite="3" hidden><p class="ph-t-gewaehlt">' . praxisherz_anfrage_symbol('termin') . '<b></b><button type="button" class="ph-t-aendern">ändern</button></p>'
        . praxisherz_termin_person($p . '-t') . '</div>'
        . '</fieldset></form>'
        . '<div class="ph-t-seite ph-t-fertig" data-seite="fertig" tabindex="-1" hidden></div></div>';
}

/** „Für wen?“ mit Einwilligung und Taste „Termin buchen“, gleich für Akuttermin und weitere Terminarten. $k = Anfang der Kennungen, $dazu = weiteres Feld nach der Handynummer. */
function praxisherz_termin_person(string $k, string $dazu = ''): string {
    $datenschutz = function_exists('get_privacy_policy_url') ? (string)get_privacy_policy_url() : '';
    $feld = static function (string $name, string $label, string $attr) use ($k): string {
        return '<label class="ph-af-feld" for="' . esc_attr($k . '-' . $name) . '">' . esc_html($label) . '</label><input id="' . esc_attr($k . '-' . $name) . '" name="' . esc_attr($name) . '" ' . $attr . '><p class="ph-t-fehler" data-zu="' . esc_attr($name) . '" hidden></p>';
    };
    $wer = '';
    foreach (['selbst' => 'Für mich', 'kind' => 'Für mein Kind', 'andere' => 'Für jemand anderen'] as $wert => $text) {
        $wer .= '<label class="ph-t-wahl"><input type="radio" name="fuer" value="' . $wert . '"' . ($wert === 'selbst' ? ' checked' : '') . '><span>' . $text . '</span></label>';
    }
    $tmj = '';
    foreach ([['tag', 'Tag', 'TT', 2, 'bday-day'], ['monat', 'Monat', 'MM', 2, 'bday-month'], ['jahr', 'Jahr', 'JJJJ', 4, 'bday-year']] as [$name, $titel, $platz, $n, $auto]) {
        $tmj .= '<input name="' . $name . '" inputmode="numeric" maxlength="' . $n . '" placeholder="' . $platz . '" aria-label="' . $titel . '" autocomplete="' . $auto . '">';
    }
    return '<p class="ph-t-frage">Für wen?</p><div class="ph-t-wer" role="radiogroup" aria-label="Für wen?">' . $wer . '</div>'
        . '<div class="ph-af-reihe"><div>' . $feld('vorname', 'Vorname', 'maxlength="60" autocomplete="given-name"') . '</div><div>' . $feld('nachname', 'Nachname', 'maxlength="60" autocomplete="family-name"') . '</div></div>'
        . '<div class="ph-af-reihe"><div role="group" aria-label="Geburtsdatum"><span class="ph-af-feld ph-t-gebtext">Geburtsdatum</span><div class="ph-t-geb">' . $tmj . '</div><p class="ph-t-fehler" data-zu="geburtsdatum" hidden></p></div>'
        . '<div>' . $feld('handy', 'Handynummer für die SMS', 'type="tel" maxlength="30" autocomplete="tel" placeholder="0170 …"') . '</div></div>'
        . '<div class="ph-t-erinnern" role="radiogroup" aria-labelledby="' . esc_attr($k) . '-erinnern" hidden><p class="ph-af-feld" id="' . esc_attr($k) . '-erinnern">Möchten Sie per SMS an den Termin erinnert werden?</p><div>'
        . '<label class="ph-t-wahl"><input type="radio" name="erinnern" value="ja"><span>Ja</span></label><label class="ph-t-wahl"><input type="radio" name="erinnern" value="nein"><span>Nein</span></label></div></div>' . $dazu
        . '<div class="ph-af-fang" aria-hidden="true"><label>Webseite <input name="webseite" tabindex="-1" autocomplete="off"></label></div>'
        . '<label class="ph-af-check"><input type="checkbox" name="einwilligung"> <span>' . esc_html(praxisherz_text('af_einwilligung_termin'))
        . ($datenschutz !== '' ? ' <a href="' . esc_url($datenschutz) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : '') . '</span></label><p class="ph-t-fehler" data-zu="einwilligung" hidden></p>'
        . '<div class="ph-t-fuss"><p class="ph-t-fehlt" role="status"></p><button type="submit" class="ph-t-haupt ph-t-buchen">Termin buchen</button></div>';
}

/** Kurzcode [praxisherz_termin]: Akuttermin zuerst, die Online-Anfrage (falls eingeschaltet) wartet dahinter. */
add_shortcode('praxisherz_termin', function () {
    return praxisherz_termin_einstellungen() ? praxisherz_anfrage_formular('ph-af' . (++$GLOBALS['praxisherz_anfrage_nr']), true) : '';
});

/**
 * Seite hinter dem Link aus der SMS: www.example.org/?pt#<Code>, ab 0.18.0 mit Zeit und Nummer der Terminart dahinter, ab 0.26.0 auch mehrere davon mit Punkten dazwischen (Zettel mit allen Terminen). Alles hinter „#“ bleibt im Browser. Tag,
 * Uhrzeit und Knöpfe setzt anfrage.js ein; hier steht für jeden Link dasselbe. Ohne Skript bleibt die Telefonnummer.
 */
function praxisherz_termin_absageseite(): string {
    $e = get_option('praxisherz_termin', null);
    $telefon = is_array($e) && is_string($e['telefon'] ?? null) ? $e['telefon'] : '';
    $a = praxisherz_anfrage_einstellungen();
    $kontakt = $a && !empty($a['knopf']) && in_array('sonstiges', $a['arten'], true) ? home_url('/?anfrage=kontakt') : '';     // Direktlink; braucht den schwebenden Knopf
    return '<main class="ph-anfrage ph-absage" data-route="' . esc_attr(home_url('/?rest_route=/praxisherz/v1')) . '" data-telefon="' . esc_attr($telefon) . '" data-kontakt="' . esc_attr($kontakt) . '">'
        . '<p class="ph-t-praxis">' . esc_html(get_bloginfo('name')) . '</p><div class="ph-ab-frage"><h1>Möchten Sie den Termin aus unserer SMS absagen?</h1>'
        . '<noscript><p>Bitte JavaScript einschalten oder rufen Sie uns an.</p></noscript><button type="button" class="ph-t-haupt ph-ab-ja" disabled>Ja, absagen</button></div>'
        . '<div class="ph-l-ansicht" hidden></div>'
        . '<p class="ph-ab-status" role="status" tabindex="-1"></p><div class="ph-l-fuss">' . ($telefon !== '' ? '<p class="ph-t-klein">Fragen? Rufen Sie uns an:</p>' . praxisherz_termin_anruf($telefon, 'ph-t-zweit') : '') . '</div></main>';
}

/** Ganze HTML-Seite um $inhalt, ohne Theme: nur eigenes CSS und Skript, nichts von fremden Servern. */
function praxisherz_termin_huelle(string $inhalt, string $titel = 'Ihr Termin'): string {
    return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer"><title>' . esc_html($titel) . '</title>'
        . '<link rel="stylesheet" href="' . esc_url(plugins_url('anfrage.css', __FILE__) . '?ver=' . PRAXISHERZ_HINWEISE_VERSION) . '"></head><body class="ph-t-allein">' . $inhalt
        . '<script src="' . esc_url(plugins_url('anfrage.js', __FILE__) . '?ver=' . PRAXISHERZ_HINWEISE_VERSION) . '"></script></body></html>';
}

/**
 * Nackte Seite ausgeben und enden (ab 0.18.0 für jede Seite, die man nur über einen Link aus einer SMS erreicht): kein Theme, kein Zählen, keine fremden Dienste,
 * kein Zwischenspeicher, nur eigene Dateien. $inhalt muss schon maskiert sein.
 */
function praxisherz_termin_nackt(string $inhalt): void {
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    status_header(200);
    foreach (['Content-Type: text/html; charset=utf-8', 'Cache-Control: no-store, private', 'Referrer-Policy: no-referrer', 'X-Robots-Tag: noindex, nofollow', 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff'] as $zeile) header($zeile);
    $eigen = [];
    foreach ([home_url('/'), plugins_url('anfrage.js', __FILE__)] as $u) {
        $x = parse_url($u);
        if (!empty($x['host'])) $eigen[] = ($x['scheme'] ?? 'https') . '://' . $x['host'] . (isset($x['port']) ? ':' . $x['port'] : '');
    }
    $eigen = implode(' ', array_unique($eigen));
    header("Content-Security-Policy: default-src 'none'; script-src {$eigen}; style-src {$eigen}; connect-src {$eigen}; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    echo praxisherz_termin_huelle($inhalt); // phpcs:ignore WordPress.Security.EscapeOutput -- oben maskiert
    exit;
}

add_action('template_redirect', function () {
    if (($_GET['pt'] ?? null) !== '' || get_option('praxisherz_termin', null) === null) return;   // auch bei ausgeschaltetem Akuttermin: Frühere SMS gelten weiter
    praxisherz_termin_nackt(praxisherz_termin_absageseite());
}, 0);

// ---- Weitere Terminarten und Terminlinks (ab 0.19.0) ------------------------------------------------------------------------
// Neben dem Akuttermin kann die Praxis weitere Terminarten anbieten: „für alle“ (Kachel „Termin buchen“, Seite /?anfrage=termin) oder „nur mit Terminlink“ (Seite
// /?pb#<Code>, den Link verschickt die Praxis je Patient). Zeiten, Buchen und Abholen laufen über denselben Weg wie oben; eine Zeit einer weiteren Terminart
// trägt im Stand zusätzlich ihre Nummer. Hier liegt vom Link nur ein Prüfwert, nie Patient, Terminart im Klartext oder der Code selbst: Der steht hinter „#“ und
// bleibt im Browser, an die Praxis geht er im verschlüsselten Paket. Ein unbekannter, abgelaufener oder benutzter Link bekommt immer genau dieselbe Antwort.

define('PRAXISHERZ_TERMINARTEN', 20);              // höchstens so viele weitere Terminarten
define('PRAXISHERZ_TERMINARTEN_ZEITEN', 300);      // zusammen höchstens so viele Zeiten
define('PRAXISHERZ_TERMINARTEN_TAGE', 100);        // so weit im Voraus
define('PRAXISHERZ_TERMINLINKS', 300);             // höchstens so viele offene Terminlinks

/** Namen der Terminarten „für alle“, für Kachel und Knopf; [] = keine. */
function praxisherz_terminarten(): array {
    $o = get_option('praxisherz_termin', null);
    return is_array($o) && is_array($o['arten'] ?? null) ? array_values(array_filter($o['arten'], 'is_string')) : [];
}

/** Wie viele davon sind für neue Patienten? Sie stehen am Ende der Liste. */
function praxisherz_terminarten_neu(): int { $o = get_option('praxisherz_termin', null); return is_array($o) && is_int($o['neu'] ?? null) ? max(0, min(count(praxisherz_terminarten()), $o['neu'])) : 0; }

/** „Blutabnahme, Impfung, Vorsorge und mehr“, ohne die für neue Patienten. */
function praxisherz_terminarten_kurz(): string { $n = array_slice(praxisherz_terminarten(), 0, count(praxisherz_terminarten()) - praxisherz_terminarten_neu()); return implode(', ', array_slice($n, 0, 3)) . (count($n) > 3 ? ' und mehr' : ''); }

/** Frage vor dem Buchen: null = keine, false = ungültig. */
function praxisherz_terminart_frage($d) {
    if ($d === null) return null;
    $text = is_array($d) ? praxisherz_text_pruefen($d['text'] ?? null, 160, 0) : null;
    $hinweis = is_array($d) ? praxisherz_text_pruefen($d['hinweis'] ?? '', 200, 1) : null;
    return $text === null || $hinweis === null || !in_array($d['richtig'] ?? null, ['ja', 'nein'], true) ? false : ['text' => $text, 'richtig' => $d['richtig'], 'hinweis' => $hinweis];
}

/** Erinnert die Praxis an solche Termine (ab 0.25.0)? Tage vorher; dann fragt das Formular, ob der Patient das möchte. */
function praxisherz_termin_erinnern(array $a): bool { return is_int($a['erinnern'] ?? null) && $a['erinnern'] >= 1 && $a['erinnern'] < 30; }

/**
 * Für wen ist eine Terminart (ab 0.22.0)? Freiwillige Angaben der Praxis: besuch (erst|zweit = nur für den ersten bzw. weitere Besuche im Quartal), zweit_ab (Tage bis zum nächsten
 * Besuch, -1 = erst im nächsten Quartal), zweit_wen und versicherung (gesetzlich|privat), bogen (danach kann ein Fragebogen kommen). Danach fragt anfrage.js, das Plugin merkt sich
 * keine Antwort. null = ungültig.
 */
function praxisherz_terminart_fuer(array $a): ?array {
    $o = [];
    foreach (['besuch' => ['erst', 'zweit'], 'zweit_wen' => ['gesetzlich', 'privat'], 'versicherung' => ['gesetzlich', 'privat']] as $k => $werte) {
        if (($a[$k] ?? '') === '') continue;
        if (!in_array($a[$k], $werte, true)) return null;
        $o[$k] = $a[$k];
    }
    if (($a['zweit_ab'] ?? 0) !== 0) { if (!is_int($a['zweit_ab']) || $a['zweit_ab'] < -1 || $a['zweit_ab'] > 90) return null; $o['zweit_ab'] = $a['zweit_ab']; }
    foreach (['neu', 'bogen'] as $k) if (!is_bool($a[$k] ?? false)) return null;
    if (!empty($a['bogen'])) $o['bogen'] = true;
    if (praxisherz_termin_erinnern($a)) $o['erinnern'] = $a['erinnern'];
    return $o;
}

/**
 * Weitere Terminarten und Terminlinks der Übertragung prüfen; ihre Zeiten kommen mit nr zu $angebot. null = falscher Aufbau, dann ändert sich nichts.
 * @return array|null [] ohne beides, sonst ['arten' => [nr => {alle, name, anruf, hinweis, frage, neu?, fuer?}], 'links' => [Prüfwert => {nr, ab, bis}]]
 */
function praxisherz_terminarten_bereinigen(array $d, array &$angebot, int $jetzt): ?array {
    $arten = $links = [];
    $vorher = count($angebot);
    foreach (['arten' => PRAXISHERZ_TERMINARTEN, 'links' => PRAXISHERZ_TERMINLINKS] as $k => $max) if (!is_array($d[$k] ?? []) || count($d[$k] ?? []) > $max) return null;
    foreach ($d['arten'] ?? [] as $a) {
        $nr = is_array($a) ? $a['nr'] ?? null : null;
        if (!is_int($nr) || $nr < 1 || $nr > 63 || isset($arten[$nr]) || $nr === ($d['texte']['nr'] ?? null) || !is_bool($a['alle'] ?? null) || !is_bool($a['anruf'] ?? null) || !is_array($a['angebot'] ?? null)) return null;
        $art = ['alle' => $a['alle'], 'name' => '', 'anruf' => $a['anruf'], 'hinweis' => '', 'frage' => null];
        if ($a['alle']) {
            $art = ['name' => praxisherz_text_pruefen($a['name'] ?? null, 60, 0), 'hinweis' => praxisherz_text_pruefen($a['hinweis'] ?? '', 160, 1), 'frage' => praxisherz_terminart_frage($a['frage'] ?? null)] + $art;
            $fuer = praxisherz_terminart_fuer($a);
            if ($art['name'] === null || $art['hinweis'] === null || $art['frage'] === false || $fuer === null) return null;
            if ($fuer) $art['fuer'] = $fuer;
            if (!empty($a['neu'])) $art['neu'] = true;
        }
        $arten[$nr] = $art;     // nur mit Terminlink: Name, Hinweis und Frage bleiben weg, selbst wenn sie mitkämen
        foreach ($a['angebot'] as $z) if (!praxisherz_termin_zeit($z, $angebot, $jetzt + PRAXISHERZ_TERMINARTEN_TAGE * DAY_IN_SECONDS, $nr)) return null;
        if (count($angebot) - $vorher > PRAXISHERZ_TERMINARTEN_ZEITEN) return null;
    }
    foreach ($d['links'] ?? [] as $l) {
        if (!is_array($l) || !is_string($l['h'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D', $l['h']) || isset($links[$l['h']]) || !is_int($l['nr'] ?? null) || $l['nr'] < 1 || $l['nr'] > 63 || !is_int($l['ab'] ?? null) || !is_int($l['bis'] ?? null)
            || $l['ab'] < 0 || (isset($l['ende']) && (!is_int($l['ende']) || $l['ende'] <= $l['ab'])) || $l['bis'] < 1 || $l['bis'] > $jetzt + 400 * DAY_IN_SECONDS) return null;
        $links[$l['h']] = ['nr' => $l['nr'], 'ab' => $l['ab'], 'bis' => $l['bis']] + (isset($l['ende']) ? ['ende' => $l['ende']] : []);      // ende = ab dann ist über diesen Link keine Zeit mehr wählbar
    }
    return $arten || $links ? ['arten' => $arten, 'links' => $links] : [];
}

/** Terminlink zu dem Wert, den der Browser schickt (64 Zeichen, nicht der Code): {nr, ab, bis, zelle}; null = unbekannt, abgelaufen oder schon benutzt. */
function praxisherz_terminlink(array $stand, string $wert, int $jetzt): ?array {
    global $wpdb;
    $h = hash('sha256', $wert);
    $l = $stand['links'][$h] ?? null;
    $zelle = 'l.' . substr($h, 0, 30);
    $benutzt = $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . praxisherz_termin_tabellen()[1] . ' WHERE zelle = %s', $zelle)) !== null;
    return is_array($l) && $l['bis'] > $jetzt && !$benutzt ? $l + ['zelle' => $zelle] : null;
}

/** Zeiten zu einem Terminlink. Immer Status 200 und dieselben Felder; bis = so lange gilt der Link (0 = über ihn geht nichts mehr, gleich aus welchem Grund). */
function praxisherz_terminlink_route($anfrage) {
    global $wpdb;
    $still = $wpdb->suppress_errors(true);
    $koerper = (string)$anfrage->get_body();
    $d = strlen($koerper) <= 1024 ? json_decode($koerper, true) : null;
    $wert = is_array($d) && is_string($d['link'] ?? null) && preg_match('/^[0-9a-f]{64}$/D', $d['link']) ? $d['link'] : '';
    $jetzt = time();
    $s = praxisherz_termin_stand() ?? [];
    $l = praxisherz_terminlink($s, $wert, $jetzt);
    $zeiten = [];
    foreach (praxisherz_termin_zeiten($s, praxisherz_termin_belegt(), $jetzt) as $z) if ($l !== null && $z['nr'] === $l['nr'] && $z['beginn'] >= $l['ab'] && $z['beginn'] < ($l['ende'] ?? PHP_INT_MAX)) $zeiten[] = array_diff_key($z, ['nr' => 1]);
    $wpdb->suppress_errors($still);
    return praxisherz_anfrage_antwort(['ok' => true, 'zeiten' => $zeiten, 'anruf' => $l !== null && ($s['arten'][$l['nr']]['anruf'] ?? false), 'bis' => $l['bis'] ?? 0,
        'schluessel' => (string)($s['schluessel'] ?? ''), 'telefon' => $s['texte']['telefon'] ?? '', 'jetzt' => $jetzt]);
}

/** Kachel „Termin buchen“; '' = keine Terminart „für alle“. Ohne Skript bleibt sie gesperrt und nennt die Telefonnummer. */
function praxisherz_terminart_kachel(): string {
    if (count(praxisherz_terminarten()) === praxisherz_terminarten_neu()) return '';
    $telefon = (string)(get_option('praxisherz_termin')['telefon'] ?? '');
    return '<button type="button" class="ph-af-kachel ph-a-kachel" disabled>' . praxisherz_anfrage_symbol('termin') . '<span><b>Termin buchen</b><small data-namen="' . esc_attr(praxisherz_terminarten_kurz()) . '">Bitte rufen Sie uns an' . ($telefon !== '' ? ': ' . esc_html($telefon) : '') . '</small></span></button>';
}

/** Kachel „Ich bin neu in der Praxis“ (ab 0.22.0), gleich zur Terminart für neue Patienten; '' = es gibt keine. */
function praxisherz_terminart_neukachel(): string {
    if (!praxisherz_terminarten_neu()) return '';
    $telefon = (string)(get_option('praxisherz_termin')['telefon'] ?? '');
    return '<button type="button" class="ph-af-kachel ph-n-kachel" disabled>' . praxisherz_anfrage_symbol('person') . '<span><b>' . esc_html(praxisherz_text('af_neu')) . '</b><small data-text="' . esc_attr(praxisherz_text('af_neu_klein')) . '">Bitte rufen Sie uns an' . ($telefon !== '' ? ': ' . esc_html($telefon) : '') . '</small></span></button>';
}

/**
 * Termin einer weiteren Terminart buchen, in drei Schritten: Was für ein Termin? – Zeit wählen – Für wen? Ohne Skript steht nur da, wie man anruft. $wege und
 * $termin wie beim Akuttermin.
 */
function praxisherz_terminart_formular(string $p, array $wege, string $termin = ''): string {
    if (!praxisherz_terminarten()) return '';
    $telefon = (string)(get_option('praxisherz_termin')['telefon'] ?? '');
    $k = esc_attr($p . '-a');
    $melden = in_array('sonstiges', $wege, true) ? '<button type="button" class="ph-t-weg ph-a-melden" hidden><span><b>Praxis soll sich melden</b><small>per Anruf oder SMS</small></span>' . praxisherz_anfrage_symbol('weiter') . '</button>' : '';
    $text = '<label class="ph-af-feld" for="' . $k . '-text">Möchten Sie uns etwas dazu sagen? <small>freiwillig</small></label><input id="' . $k . '-text" name="text" maxlength="120" autocomplete="off"><p class="ph-t-klein">Bitte ohne Namen.</p><div class="ph-t-vorschlag" aria-live="polite"></div>';
    return '<div class="ph-anfrage ph-termin ph-arten" data-route="' . esc_attr(home_url('/?rest_route=/praxisherz/v1')) . '" data-telefon="' . esc_attr($telefon) . '">'
        . '<div class="ph-t-kopf"><button type="button" class="ph-t-zurueck" aria-label="Zurück" hidden>' . praxisherz_anfrage_symbol('zurueck') . '</button><div><h3 class="ph-t-titel" tabindex="-1">Termin buchen</h3><p class="ph-t-schritt" hidden></p></div></div>'
        . praxisherz_termin_notfall() . praxisherz_anfrage_urlaub()
        . '<div class="ph-t-seite" data-seite="anruf"><p class="ph-t-gross">Bitte rufen Sie uns an</p><p class="ph-t-satz">Online gerade nicht möglich, bitte rufen Sie uns an.</p>'
        . praxisherz_termin_anruf($telefon, 'ph-t-haupt') . '<button type="button" class="ph-t-zweit ph-t-nochmal" hidden>Noch einmal versuchen</button>' . $melden . ($termin !== '' ? praxisherz_anfrage_termin_link($termin, 'ph-t-weg ph-t-andere') : '') . '</div>'
        . '<div class="ph-t-seite ph-t-laden" data-seite="laden" role="status" hidden>Freie Zeiten werden geladen …</div>'
        . '<form class="ph-a-form" method="post" autocomplete="off" novalidate hidden><fieldset class="ph-af-sperre" disabled>'
        . '<div class="ph-t-seite" data-seite="vorab" hidden></div>'
        . '<div class="ph-t-seite" data-seite="1" hidden><p class="ph-t-frage">Was für ein Termin?</p><div class="ph-a-liste"></div></div>'
        . '<div class="ph-t-seite" data-seite="frage" hidden></div>'
        . '<div class="ph-t-seite" data-seite="2" hidden><p class="ph-t-meldung" role="status"></p><div class="ph-a-wahl"></div></div>'
        . '<div class="ph-t-seite" data-seite="3" hidden><p class="ph-t-gewaehlt">' . praxisherz_anfrage_symbol('termin') . '<b></b><button type="button" class="ph-t-aendern">ändern</button></p>' . praxisherz_termin_person($p . '-a', $text) . '</div>'
        . '</fieldset></form>'
        . '<div class="ph-t-seite ph-t-fertig" data-seite="fertig" tabindex="-1" hidden></div></div>';
}

/** Seite hinter dem Terminlink: www.example.org/?pb#<Code>. Hier steht für jeden Link dasselbe, ohne Skript bleibt es dabei; Zeiten setzt anfrage.js ein. */
function praxisherz_terminlink_seite(): string {
    $e = get_option('praxisherz_termin', null);
    $telefon = is_array($e) && is_string($e['telefon'] ?? null) ? $e['telefon'] : '';
    $a = praxisherz_anfrage_einstellungen();
    $kontakt = $a && !empty($a['knopf']) && in_array('sonstiges', $a['arten'], true) ? home_url('/?anfrage=kontakt') : '';
    return '<main class="ph-anfrage ph-absage ph-buchlink" data-route="' . esc_attr(home_url('/?rest_route=/praxisherz/v1')) . '" data-telefon="' . esc_attr($telefon) . '" data-kontakt="' . esc_attr($kontakt) . '">'
        . '<p class="ph-t-praxis">' . esc_html(get_bloginfo('name')) . '</p>' . praxisherz_termin_notfall()
        . '<div class="ph-l-ansicht"><h1>Ihr Termin</h1><noscript><p class="ph-l-satz">Zum Wählen braucht diese Seite JavaScript. Bitte schalten Sie es ein oder rufen Sie uns an.</p></noscript><p class="ph-l-satz ph-l-neutral">Über diesen Link geht gerade nichts mehr. Haben Sie schon gebucht, steht alles in Ihrer SMS. Sonst rufen Sie uns bitte an.</p>' . praxisherz_termin_anruf($telefon, 'ph-t-haupt') . '</div></main>';
}

/** Seite hinter dem Aushang am Eingang: www.example.org/?pa#<Code> (ab 0.20.0). Für jeden dieselbe; Nachname und Geburtsdatum gehen verschlüsselt an die Praxis. */
function praxisherz_termin_daseite(): string {
    $tmj = '';
    foreach ([['tag', 'Tag', 'TT', 2], ['monat', 'Monat', 'MM', 2], ['jahr', 'Jahr', 'JJJJ', 4]] as [$name, $titel, $platz, $n]) $tmj .= '<input name="' . $name . '" inputmode="numeric" maxlength="' . $n . '" placeholder="' . $platz . '" aria-label="' . $titel . '" autocomplete="off">';
    return '<main class="ph-anfrage ph-termin ph-absage ph-da" data-route="' . esc_attr(home_url('/?rest_route=/praxisherz/v1')) . '"><p class="ph-t-praxis">' . esc_html(get_bloginfo('name')) . '</p><h1>Sie haben einen Termin?</h1>'
        . '<noscript><p>Bitte kommen Sie zum Empfang.</p></noscript><form method="post" autocomplete="off" novalidate><fieldset class="ph-af-sperre" disabled>'
        . '<label class="ph-af-feld" for="ph-da-name">Nachname</label><input id="ph-da-name" name="nachname" maxlength="60" autocomplete="off">'
        . '<div role="group" aria-label="Geburtsdatum"><span class="ph-af-feld">Geburtsdatum</span><div class="ph-t-geb">' . $tmj . '</div></div>'
        . '<div class="ph-af-fang" aria-hidden="true"><label>Webseite <input name="webseite" tabindex="-1" autocomplete="off"></label></div>'
        . '<button type="submit" class="ph-t-haupt">Ich bin da</button></fieldset><p class="ph-t-fehlt" role="status"></p></form>'
        . '<div class="ph-da-fertig" tabindex="-1" hidden><p class="ph-t-gross">Danke. Bitte nehmen Sie Platz.</p></div>'
        . '<p class="ph-t-klein">Neues Quartal, keinen Termin oder neu hier? Bitte kommen Sie mit Ihrer Versichertenkarte zum Empfang.</p></main>';
}

add_action('template_redirect', function () {
    if (($_GET['pa'] ?? null) !== '' || get_option('praxisherz_termin', null) === null) return;
    praxisherz_termin_nackt(praxisherz_termin_daseite());
}, 0);

add_action('template_redirect', function () {
    if (($_GET['pb'] ?? null) !== '' || get_option('praxisherz_termin', null) === null) return;
    praxisherz_termin_nackt(praxisherz_terminlink_seite());
}, 0);


// ---- Stellen und Bewerbungen (ab 0.11.0) ----------------------------------------------------------------------------------
// Offene Stellen schickt der Praxisserver mit (Schlüssel „stellen“); Kurzcode [praxisherz_stellen] zeigt die Liste, je Stelle eine
// Ansicht (?ph_stelle=<Nummer>) mit maschinenlesbaren Angaben für die Jobsuche (schema.org JobPosting) und ein Bewerbungsformular; darunter
// die Lehrpraxis (Blockpraktikum, Famulatur, PJ; ?ph_platz=<Art>, ohne Jobsuche), auch allein mit [praxisherz_lehrpraxis]. Der
// Browser verschlüsselt die PDFs mit einem zufälligen Schlüssel, Angaben und diesen Schlüssel mit dem öffentlichen Schlüssel des
// Praxisservers; hochgeladen wird in Teilen zu höchstens 1 MB. Das Plugin speichert nur Geheimtext (eigene Zeilen der Optionstabelle),
// bis der Praxisserver abholt: unvollständige nach einer Stunde, alles nach 14 Tagen gelöscht.

define('PRAXISHERZ_BEWERBUNG_DATEIEN', 3);           // höchstens so viele PDFs (gleich Bewerbungen::MAX_DATEIEN im Modul)
define('PRAXISHERZ_BEWERBUNG_DATEI', 5242880);       // je höchstens 5 MB
define('PRAXISHERZ_BEWERBUNG_TEIL', 1048576);        // Teile zu höchstens 1 MB (verschlüsselt)
define('PRAXISHERZ_BEWERBUNG_MAX', 30);              // höchstens so viele nicht abgeholte Bewerbungen
define('PRAXISHERZ_BEWERBUNG_TAGE', 14);
define('PRAXISHERZ_BEWERBUNG_UNFERTIG', 30);         // höchstens so viele angefangene, noch ohne alle Dateien; eigene Grenze, damit sie keine fertige aussperren
define('PRAXISHERZ_BEWERBUNG_EINTRAG', 'praxisherz_bwe_');   // + 16 Hex; Wert: Zeit, „:“, JSON {paket, teile, token}
define('PRAXISHERZ_BEWERBUNG_STUECK', 'praxisherz_bwt_');    // + Kennung _ Datei _ Teil; Wert: Zeit, „:“, Base64
define('PRAXISHERZ_BEWERBUNG_FERTIG', 'praxisherz_bwf_');    // + Kennung; Wert: Zeit
define('PRAXISHERZ_STELLEN_ZEIT', ['FULL_TIME', 'PART_TIME']);
define('PRAXISHERZ_STELLEN_ARTEN', ['mfa', 'wba', 'arzt', 'azubi', 'sonst']);
define('PRAXISHERZ_LEHRE_ARTEN', ['block', 'famulatur', 'pj']);
define('PRAXISHERZ_LEHRE_WAHL', ['block' => 2, 'famulatur' => 6]);   // höchstens so viele Wochen je Bewerbung (gleich Lehrpraxis::MAX_WUNSCH)
define('PRAXISHERZ_LEHRE_WOCHEN', 60);               // höchstens so viele freie Wochen (gleich Bewerbungen::MAX_WOCHEN)

function praxisherz_stellen_bereinigen($d): ?array {
    if (!is_array($d) || !is_string($d['schluessel'] ?? null) || strlen($d['schluessel']) > 2200 || !is_array($d['stellen'] ?? null)) return null;
    $knopf = function ($s) { $k = trim(praxisherz_hinweise_text($s['knopf'] ?? '', 40)); return $k !== '' ? $k : 'Bewerbung schicken'; };
    $schluessel = praxisherz_anfrage_schluessel($d['schluessel']);
    if ($schluessel === null) return null;
    $punkte = function ($l) {
        $o = [];
        foreach (array_slice(is_array($l) ? $l : [], 0, 20) as $p) { $p = praxisherz_hinweise_text($p, 300); if (trim($p) !== '') $o[] = trim($p); }
        return $o;
    };
    $stellen = [];
    foreach (array_slice($d['stellen'], 0, 20) as $s) {
        if (!is_array($s) || !is_int($s['id'] ?? null) || $s['id'] < 1) continue;
        $titel = trim(praxisherz_hinweise_text($s['titel'] ?? '', 100));
        if ($titel === '') continue;
        $zeit = array_values(array_intersect(PRAXISHERZ_STELLEN_ZEIT, is_array($s['arbeitszeit'] ?? null) ? $s['arbeitszeit'] : []));
        $art = in_array($s['art'] ?? '', PRAXISHERZ_STELLEN_ARTEN, true) ? $s['art'] : 'sonst';
        $stellen[] = ['id' => $s['id'], 'titel' => $titel, 'art' => $art, 'knopf' => $knopf($s), 'umfang' => praxisherz_hinweise_text($s['umfang'] ?? '', 30), 'arbeitszeit' => $zeit ?: ['FULL_TIME'],
            'stunden' => praxisherz_hinweise_text($s['stunden'] ?? '', 40), 'beginn' => praxisherz_hinweise_datum($s['beginn'] ?? ''), 'bis' => praxisherz_hinweise_datum($s['bis'] ?? ''),
            'seit' => praxisherz_hinweise_datum($s['seit'] ?? ''), 'text' => praxisherz_hinweise_text($s['text'] ?? '', 3000), 'aufgaben' => $punkte($s['aufgaben'] ?? null),
            'profil' => $punkte($s['profil'] ?? null), 'bieten' => $punkte($s['bieten'] ?? null), 'kontakt' => praxisherz_hinweise_text($s['kontakt'] ?? '', 150)];
    }
    // Lehrplätze (ohne Angaben für die Jobsuche) und freie Wochen: nur Montage, nie belegte Zeiten
    $l = is_array($d['lehre'] ?? null) ? $d['lehre'] : [];
    $plaetze = [];
    foreach (array_slice(is_array($l['plaetze'] ?? null) ? $l['plaetze'] : [], 0, 3) as $x) {
        $titel = is_array($x) ? trim(praxisherz_hinweise_text($x['titel'] ?? '', 60)) : '';
        if ($titel === '' || !in_array($x['art'] ?? '', PRAXISHERZ_LEHRE_ARTEN, true) || isset($plaetze[$x['art']])) continue;
        $plaetze[$x['art']] = ['art' => $x['art'], 'titel' => $titel, 'text' => praxisherz_hinweise_text($x['text'] ?? '', 3000), 'knopf' => $knopf($x), 'zeitraum' => ($x['zeitraum'] ?? '') === 'wochen' ? 'wochen' : 'text'];
    }
    $wochen = [];
    foreach (array_slice(is_array($l['wochen'] ?? null) ? $l['wochen'] : [], 0, PRAXISHERZ_LEHRE_WOCHEN) as $w) {
        if (($w = praxisherz_hinweise_datum($w)) !== '' && gmdate('N Y-m-d', (int)strtotime($w . ' 12:00:00 UTC')) === '1 ' . $w) $wochen[$w] = $w;
    }
    sort($wochen);
    if (!$stellen && !$plaetze) return null;
    $p = is_array($d['praxis'] ?? null) ? $d['praxis'] : [];
    $praxis = [];
    foreach (['name' => 150, 'strasse' => 150, 'plz' => 5, 'ort' => 120] as $k => $max) $praxis[$k] = trim(praxisherz_hinweise_text($p[$k] ?? '', $max));
    if (!preg_match('/^[0-9]{5}$/D', $praxis['plz'])) $praxis['plz'] = '';
    return ['schluessel' => $schluessel, 'stellen' => $stellen, 'lehre' => ['plaetze' => array_values($plaetze), 'wochen' => $wochen], 'praxis' => $praxis];
}

function praxisherz_stellen_einstellungen(): ?array {
    $s = get_option('praxisherz_stellen', null);
    if (!is_array($s) || empty($s['schluessel']) || (empty($s['stellen']) && empty($s['lehre']['plaetze']))) return null;
    // Die gespeicherten Stellen können von einem Plugin stammen, das Art und Knopf noch nicht kannte (bis zur nächsten Übertragung).
    foreach ($s['stellen'] as &$x) $x += ['art' => 'sonst', 'knopf' => 'Bewerbung schicken'];
    return $s;
}

/** Offen = nicht über das Datum „ausgeschrieben bis“ hinaus (geprüft beim Anzeigen, die Liste kann älter sein). */
function praxisherz_stellen_offen(?string $heute = null): array {
    $s = praxisherz_stellen_einstellungen();
    $heute = $heute ?? praxisherz_hinweise_heute();
    return $s ? array_values(array_filter($s['stellen'], function ($x) use ($heute) { return $x['bis'] === '' || $x['bis'] >= $heute; })) : [];
}

/** Freie Wochen (Montage), die noch bevorstehen; geprüft beim Anzeigen, die Liste kann älter sein. */
function praxisherz_lehre_wochen(?string $heute = null): array {
    $s = praxisherz_stellen_einstellungen();
    $heute = $heute ?? praxisherz_hinweise_heute();
    return $s ? array_values(array_filter($s['lehre']['wochen'] ?? [], function ($w) use ($heute) { return $w > $heute; })) : [];
}

/** Zeile unter einem Lehrplatz: nächste freie Woche oder „auf Anfrage“. */
function praxisherz_lehre_kurz(array $x, array $wochen): string {
    if ($x['zeitraum'] !== 'wochen' || !$wochen) return praxisherz_text('le_anfrage');
    return str_replace('{datum}', wp_date('d.m.Y', strtotime($wochen[0] . ' 12:00:00')), praxisherz_text('le_woche'));
}

/** Text der Stelle als HTML (Einleitung, Listen). */
function praxisherz_stelle_inhalt(array $s): string {
    $o = $s['text'] !== '' ? '<p>' . nl2br(esc_html($s['text'])) . '</p>' : '';
    foreach (['aufgaben', 'profil', 'bieten'] as $k) {
        if (!$s[$k]) continue;
        $o .= '<h3>' . esc_html(praxisherz_text('st_' . $k)) . '</h3><ul>';
        foreach ($s[$k] as $p) $o .= '<li>' . esc_html($p) . '</li>';
        $o .= '</ul>';
    }
    return $o;
}

function praxisherz_stelle_kurz(array $s): string {
    $t = implode(', ', array_filter([$s['umfang'], $s['stunden']], 'strlen'));
    return ($t !== '' ? $t . ' · ' : '') . ($s['beginn'] !== '' ? 'ab ' . wp_date('d.m.Y', strtotime($s['beginn'] . ' 12:00:00')) : 'ab sofort');
}

/** Maschinenlesbare Angaben für die Jobsuche (schema.org JobPosting) als JSON-LD; ohne </script> im Text. */
function praxisherz_stelle_jobposting(array $s, array $praxis): string {
    $j = ['@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => $s['titel'], 'description' => praxisherz_stelle_inhalt($s),
        'datePosted' => $s['seit'] !== '' ? $s['seit'] : praxisherz_hinweise_heute(), 'employmentType' => count($s['arbeitszeit']) === 1 ? $s['arbeitszeit'][0] : $s['arbeitszeit'],
        'hiringOrganization' => ['@type' => 'Organization', 'name' => $praxis['name'] !== '' ? $praxis['name'] : get_bloginfo('name'), 'sameAs' => home_url('/')], 'directApply' => true];
    if ($s['bis'] !== '') $j['validThrough'] = $s['bis'] . 'T23:59:59';
    if ($praxis['ort'] !== '') {
        $j['jobLocation'] = ['@type' => 'Place', 'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $praxis['strasse'], 'postalCode' => $praxis['plz'],
            'addressLocality' => $praxis['ort'], 'addressCountry' => 'DE'], function ($w) { return $w !== ''; })];
    }
    return '<script type="application/ld+json">' . wp_json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}

/** Wochen zum Ankreuzen („01.–05.03.2027“); die ersten acht offen, der Rest aufklappbar. */
function praxisherz_bewerbung_wochen(array $wochen, int $hoechstens): string {
    $o = '';
    foreach ($wochen as $i => $w) {
        $von = strtotime($w . ' 12:00:00');
        $bis = strtotime($w . ' 12:00:00 +4 days');
        $text = wp_date(wp_date('m', $von) === wp_date('m', $bis) ? 'd.' : 'd.m.', $von) . '–' . wp_date('d.m.Y', $bis);
        if ($i === 8) $o .= '</div><details class="ph-bw-mehr"><summary>' . esc_html(praxisherz_text('bw_mehr')) . ' (' . (count($wochen) - 8) . ')</summary><div class="ph-bw-wochen">';
        $o .= '<label class="ph-bw-woche"><input type="checkbox" name="wochen" value="' . esc_attr($w) . '"><span>' . esc_html($text) . '</span></label>';
    }
    return '<fieldset class="ph-bw-gruppe" data-pflicht data-hoechstens="' . $hoechstens . '"><legend class="ph-af-feld">' . esc_html(praxisherz_text('bw_wochen')) . '</legend><div class="ph-bw-wochen">' . $o . '</div>' . (count($wochen) > 8 ? '</details>' : '') . '</fieldset>';
}

/**
 * Bewerbungsformular für eine Stelle oder einen Lehrplatz ($lehre). Alle Textfelder außer E-Mail lehnen Internetadressen ab (anfrage.js); weil
 * WordPress den Inhalt nicht lesen kann, prüft der Praxisserver nach dem Entschlüsseln noch einmal. Gesperrt, bis anfrage.js das Absenden übernimmt.
 */
function praxisherz_bewerbung_formular(array $s, string $schluessel, string $p, bool $lehre = false): string {
    $route = home_url('/?rest_route=/praxisherz/v1');
    $datenschutz = function_exists('get_privacy_policy_url') ? (string)get_privacy_policy_url() : '';
    $art = $s['art'];
    $frei = praxisherz_text('bw_freiwillig') !== '' ? ' <small>' . esc_html(praxisherz_text('bw_freiwillig')) . '</small>' : '';
    $marke = function (string $name, bool $pflicht, string $text = '') use ($p, $frei) {
        return '<label class="ph-af-feld" for="' . esc_attr($p . '-' . $name) . '">' . esc_html(praxisherz_text($text !== '' ? $text : 'bw_' . $name)) . ($pflicht ? '' : $frei) . '</label>';
    };
    $f = function (string $name, bool $pflicht, string $attr, string $text = '') use ($p, $marke) {
        return $marke($name, $pflicht, $text) . '<input id="' . esc_attr($p . '-' . $name) . '" name="' . esc_attr($name) . '" ' . $attr . ($pflicht ? ' required' : '') . '>';
    };
    $lang = function (string $name, int $zeilen, int $max) use ($p, $marke) {
        return $marke($name, false) . '<textarea id="' . esc_attr($p . '-' . $name) . '" name="' . esc_attr($name) . '" rows="' . $zeilen . '" maxlength="' . $max . '"></textarea>';
    };
    $wahl = function (string $name, bool $pflicht, array $werte) use ($p, $marke) {
        $o = $marke($name, $pflicht) . '<select id="' . esc_attr($p . '-' . $name) . '" name="' . esc_attr($name) . '"' . ($pflicht ? ' required' : '') . '><option value="">' . ($pflicht ? 'Bitte wählen' : 'keine Angabe') . '</option>';
        foreach ($werte as $w => $t) $o .= '<option value="' . esc_attr((string)$w) . '">' . esc_html($t) . '</option>';
        return $o . '</select>';
    };
    $reihe = function (string $a, string $b) { return '<div class="ph-af-reihe"><div>' . $a . '</div><div>' . $b . '</div></div>'; };
    $tel = 'type="tel" autocomplete="tel" maxlength="40" pattern="\+?[0-9 \(\)\/\-]{4,40}" title="Nur Ziffern, Leerzeichen und + ( ) / -"';
    $o = $reihe($f('vorname', true, 'autocomplete="given-name" maxlength="60"'), $f('nachname', true, 'autocomplete="family-name" maxlength="60"'))
        . $reihe($f('email', true, 'type="email" autocomplete="email" maxlength="' . ($lehre ? 120 : 254) . '"'), $f('telefon', $lehre, $tel, $lehre ? 'bw_handy' : ''));
    if ($lehre) {
        $wochen = $s['zeitraum'] === 'wochen' ? praxisherz_lehre_wochen() : [];
        $o .= $reihe($f('uni', true, 'maxlength="120"'), $f('semester', false, 'maxlength="40"')) . $f('adresse', false, 'autocomplete="street-address" maxlength="200"')
            . ($art === 'famulatur' ? $wahl('famulatur', true, [1 => '1. Famulatur', 2 => '2. Famulatur', 3 => '3. Famulatur', 4 => '4. Famulatur', 5 => 'weitere Famulatur']) : '')
            . ($wochen ? praxisherz_bewerbung_wochen($wochen, PRAXISHERZ_LEHRE_WAHL[$art] ?? 6) : $f('zeitraum', true, 'maxlength="200"')) . ($art !== 'pj' ? $lang('ziele', 4, 1000) : '');
    } elseif ($art === 'wba' || $art === 'arzt') {
        $fach = $f('fach', false, 'maxlength="80"');
        $ab = $f('ab', false, 'maxlength="60" placeholder="z. B. 01.04.' . (int)wp_date('Y', strtotime('+1 year')) . '"');
        $umfang = $wahl('umfang', false, ['voll' => 'Vollzeit', 'teil' => 'Teilzeit']);
        $o .= $art === 'wba' ? $reihe($fach, $umfang) . $reihe($f('monate', false, 'type="number" min="0" max="240" step="1" inputmode="numeric"'), $ab) . $lang('ziele', 4, 1000)
            : $fach . $reihe($ab, $umfang);
    }
    return '<div class="ph-anfrage ph-bewerbung" id="ph-bewerben" data-route="' . esc_attr($route) . '" data-schluessel="' . esc_attr($schluessel) . '" data-stelle="' . ($lehre ? 0 : (int)$s['id']) . '" data-platz="' . ($lehre ? esc_attr($art) : '') . '"'
        . praxisherz_anfrage_js_texte(['fehler' => 'bw_fehler', 'link' => 'bw_link', 'woche' => 'bw_woche_fehlt', 'wochenviele' => 'bw_woche_viele', 'dateilink' => 'bw_datei_link']) . '>'
        . '<form class="ph-bw" method="post" autocomplete="off" novalidate><h3>' . esc_html(praxisherz_text('bw_titel')) . '</h3>'
        . '<noscript><p class="ph-af-ohne">Für das Bewerbungsformular bitte JavaScript einschalten.</p></noscript><fieldset class="ph-af-sperre" disabled>' . $o . $lang('nachricht', 5, 4000)
        . '<label class="ph-af-feld" for="' . esc_attr($p) . '-dateien">' . esc_html(praxisherz_text($lehre ? 'bw_unterlagen' : 'bw_dateien')) . $frei . ' <small>bis zu ' . PRAXISHERZ_BEWERBUNG_DATEIEN . ' PDF-Dateien, je höchstens 5 MB</small></label>'
        . '<input id="' . esc_attr($p) . '-dateien" name="dateien" type="file" accept="application/pdf,.pdf" multiple>'
        . '<ul class="ph-bw-liste" hidden></ul>'
        . '<div class="ph-af-fang" aria-hidden="true"><label>Webseite <input name="webseite" tabindex="-1" autocomplete="off"></label></div>'
        . '<label class="ph-af-check"><input type="checkbox" name="einwilligung" required> <span>' . esc_html(praxisherz_text($lehre ? 'le_einwilligung' : 'bw_einwilligung'))
        . ($datenschutz !== '' ? ' <a href="' . esc_url($datenschutz) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>' : '') . '</span></label>'
        . (praxisherz_text('bw_hinweis') !== '' ? '<p class="ph-af-hinweis">' . esc_html(praxisherz_text('bw_hinweis')) . '</p>' : '')
        . '<button type="submit" class="ph-af-senden" disabled>' . esc_html(praxisherz_text('bw_senden')) . '</button></fieldset><progress class="ph-bw-fort" max="100" value="0" hidden></progress><p class="ph-af-status" role="status" aria-live="polite"></p></form>'
        . '<div class="ph-af-fertig" tabindex="-1" hidden><p><b>' . esc_html(praxisherz_text('bw_fertig')) . '</b> ' . esc_html(praxisherz_text($lehre ? 'le_fertig_text' : 'bw_fertig_text')) . '</p></div></div>';
}

/** Adresse der Ansicht einer Stelle (ph_stelle) oder eines Lehrplatzes (ph_platz) bzw. zurück zur Liste ('' = Liste). */
function praxisherz_stellen_adresse(string $name, string $wert = ''): string {
    $u = remove_query_arg('ph_platz', remove_query_arg('ph_stelle'));
    return $name === '' ? $u : add_query_arg($name, $wert, $u);
}

/** Zeile der Liste: Titel mit kleiner Zeile (öffnet die Ansicht) und Knopf „Bewerbung schicken“ (springt gleich zum Formular). */
function praxisherz_stellen_zeile(string $adresse, string $titel, string $klein, string $knopf): string {
    return '<li><a class="ph-stellen-titel" href="' . esc_url($adresse) . '"><b>' . esc_html($titel) . '</b><small>' . esc_html($klein) . '</small></a>'
        . '<a class="ph-bw-knopf" href="' . esc_url($adresse . '#ph-bewerben') . '" aria-label="' . esc_attr($knopf . ': ' . $titel) . '">' . esc_html($knopf) . '</a></li>';
}

function praxisherz_stellen_knopf(string $knopf): string { return '<p><a class="ph-bw-knopf" href="#ph-bewerben">' . esc_html($knopf) . '</a></p>'; }

/** Liste der Lehrplätze; ohne Lehrplätze '' bzw. der Text $leer. */
function praxisherz_lehre_liste(string $titel, string $leer = ''): string {
    $s = praxisherz_stellen_einstellungen();
    $plaetze = $s['lehre']['plaetze'] ?? [];
    if (!$plaetze && $leer === '') return '';
    $o = '<div class="ph-stellen ph-lehre">' . ($titel !== '' ? '<h2>' . esc_html($titel) . '</h2>' : '');
    if (!$plaetze) return $o . '<p>' . esc_html($leer) . '</p></div>';
    $o .= (praxisherz_text('le_text') !== '' ? '<p>' . esc_html(praxisherz_text('le_text')) . '</p>' : '') . '<ul class="ph-stellen-liste">';
    $wochen = praxisherz_lehre_wochen();
    foreach ($plaetze as $x) $o .= praxisherz_stellen_zeile(praxisherz_stellen_adresse('ph_platz', $x['art']), $x['titel'], praxisherz_lehre_kurz($x, $wochen), $x['knopf']);
    return $o . '</ul></div>';
}

/** Ansicht eines Lehrplatzes (?ph_platz=famulatur) mit Formular; '' = keiner gewählt. */
function praxisherz_lehre_ansicht(string $p): string {
    $s = praxisherz_stellen_einstellungen();
    $wahl = isset($_GET['ph_platz']) && is_string($_GET['ph_platz']) ? $_GET['ph_platz'] : '';
    foreach ($s['lehre']['plaetze'] ?? [] as $x) {
        if ($x['art'] !== $wahl) continue;
        return '<div class="ph-stelle"><p><a href="' . esc_url(praxisherz_stellen_adresse('')) . '">&larr; ' . esc_html(praxisherz_text('le_alle')) . '</a></p><h2>' . esc_html($x['titel']) . '</h2><p class="ph-stelle-kurz">'
            . esc_html(praxisherz_lehre_kurz($x, praxisherz_lehre_wochen())) . '</p>' . ($x['text'] !== '' ? '<p>' . nl2br(esc_html($x['text'])) . '</p>' : '') . praxisherz_stellen_knopf($x['knopf'])
            . praxisherz_bewerbung_formular($x, $s['schluessel'], $p, true) . '</div>';
    }
    return '';
}

$GLOBALS['praxisherz_stellen_nr'] = 0;
// Offene Stellen, darunter die Lehrpraxis (lehrpraxis="nein" lässt sie weg, wenn sie mit [praxisherz_lehrpraxis] auf einer eigenen Seite steht).
add_shortcode('praxisherz_stellen', function ($atts = []) {
    $a = shortcode_atts(['titel' => praxisherz_text('st_titel'), 'leer' => praxisherz_text('st_leer'), 'lehrpraxis' => 'ja'], $atts);
    $lehre = $a['lehrpraxis'] !== 'nein';
    $s = praxisherz_stellen_einstellungen();
    $offen = praxisherz_stellen_offen();
    $wahl = isset($_GET['ph_stelle']) && is_string($_GET['ph_stelle']) && preg_match('/^[0-9]{1,9}$/D', $_GET['ph_stelle']) ? (int)$_GET['ph_stelle'] : 0;
    $nr = ++$GLOBALS['praxisherz_stellen_nr'];
    if ($wahl > 0 && $s) {
        foreach ($offen as $x) {
            if ($x['id'] !== $wahl) continue;
            return '<div class="ph-stelle">' . praxisherz_stelle_jobposting($x, $s['praxis']) . '<p><a href="' . esc_url(praxisherz_stellen_adresse('')) . '">&larr; ' . esc_html(praxisherz_text('st_alle')) . '</a></p>'
                . '<h2>' . esc_html($x['titel']) . '</h2><p class="ph-stelle-kurz">' . esc_html(praxisherz_stelle_kurz($x)) . '</p>' . praxisherz_stelle_inhalt($x)
                . ($x['kontakt'] !== '' ? '<p>' . esc_html(praxisherz_text('st_kontakt')) . ' ' . esc_html($x['kontakt']) . '</p>' : '') . praxisherz_stellen_knopf($x['knopf'])
                . praxisherz_bewerbung_formular($x, $s['schluessel'], 'ph-bw' . $nr) . '</div>';
        }
    }
    if ($lehre && ($o = praxisherz_lehre_ansicht('ph-bw' . $nr)) !== '') return $o;
    $o = '<div class="ph-stellen">' . ($a['titel'] !== '' ? '<h2>' . esc_html($a['titel']) . '</h2>' : '');
    if (!$offen) $o .= '<p>' . esc_html($a['leer']) . '</p></div>';
    else {
        $o .= '<ul class="ph-stellen-liste">';
        foreach ($offen as $x) $o .= praxisherz_stellen_zeile(praxisherz_stellen_adresse('ph_stelle', (string)$x['id']), $x['titel'], praxisherz_stelle_kurz($x), $x['knopf']);
        $o .= '</ul></div>';
    }
    return $o . ($lehre ? praxisherz_lehre_liste(praxisherz_text('le_titel')) : '');
});
add_shortcode('praxisherz_lehrpraxis', function ($atts = []) {
    $a = shortcode_atts(['titel' => praxisherz_text('le_titel'), 'leer' => praxisherz_text('le_leer')], $atts);
    $o = praxisherz_lehre_ansicht('ph-bw' . ++$GLOBALS['praxisherz_stellen_nr']);
    return $o !== '' ? $o : praxisherz_lehre_liste($a['titel'], $a['leer']);
});

/** Bewerbungen der Optionstabelle: Kennung => [zeit, paket, teile, token]. */
function praxisherz_bewerbungen_liste(int $max = 100): array {
    $out = [];
    foreach (praxisherz_ablage_liste(PRAXISHERZ_BEWERBUNG_EINTRAG, $max) as $name => $wert) {
        $d = preg_match('/^[0-9]{10}:/', $wert) ? json_decode(substr($wert, 11), true) : null;
        $id = substr($name, strlen(PRAXISHERZ_BEWERBUNG_EINTRAG));
        if (!is_array($d) || !preg_match('/^[0-9a-f]{16}$/D', $id)) { praxisherz_ablage_weg($name); continue; }
        $out[$id] = ['zeit' => (int)substr($wert, 0, 10), 'paket' => $d['paket'] ?? null, 'teile' => $d['teile'] ?? [], 'token' => (string)($d['token'] ?? '')];
    }
    return $out;
}

function praxisherz_bewerbung_fertig(string $id): bool {
    return count(praxisherz_ablage_liste(PRAXISHERZ_BEWERBUNG_FERTIG . $id, 1)) === 1;
}

function praxisherz_bewerbung_weg(string $id): void {
    praxisherz_ablage_weg(PRAXISHERZ_BEWERBUNG_EINTRAG . $id);
    praxisherz_ablage_weg(PRAXISHERZ_BEWERBUNG_FERTIG . $id);
    praxisherz_ablage_aelter(PRAXISHERZ_BEWERBUNG_STUECK . $id . '_', 9999999999);
}

/** Unvollständige nach einer halben Stunde, alle nach PRAXISHERZ_BEWERBUNG_TAGE löschen. */
function praxisherz_bewerbungen_aufraeumen(int $jetzt): void {
    foreach (praxisherz_bewerbungen_liste() as $id => $b) {
        if ($b['zeit'] < $jetzt - PRAXISHERZ_BEWERBUNG_TAGE * 86400 || ($b['zeit'] < $jetzt - 1800 && !praxisherz_bewerbung_fertig($id))) praxisherz_bewerbung_weg($id);
    }
    praxisherz_ablage_aelter(PRAXISHERZ_BEWERBUNG_STUECK, $jetzt - PRAXISHERZ_BEWERBUNG_TAGE * 86400);
}

/** Bewerbung anlegen: gleicher Spamschutz wie die Online-Anfrage, höchstens 3 je Anschluss und Tag. @return array ['ok', id, token] | ['still'] | ['fehler', Meldung] */
function praxisherz_bewerbung_pruefen($d, int $jetzt, string $ip): array {
    if (!is_array($d)) return ['fehler', 'Die Bewerbung ist unvollständig. Bitte die Seite neu laden.'];
    if (trim((string)($d['webseite'] ?? '')) !== '') return ['still'];
    $ticket = (string)($d['ticket'] ?? '');
    if (!preg_match('/^([0-9]{9,11})\.([0-9a-f]{16})\.([0-9a-f]{64})$/D', $ticket, $m) || !hash_equals(hash_hmac('sha256', $m[1] . '.' . $m[2], praxisherz_anfrage_geheim()), $m[3])) {
        return ['fehler', 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'];
    }
    $alter = $jetzt - (int)$m[1];
    if ($alter < PRAXISHERZ_ANFRAGE_MIN_SEKUNDEN) return ['fehler', 'Bitte einen Moment warten und erneut senden.'];
    if ($alter > 7200) return ['fehler', 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'];
    if (!praxisherz_anfrage_pow_ok($ticket, (string)($d['zahl'] ?? ''), PRAXISHERZ_ANFRAGE_BITS)) return ['fehler', 'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte erneut senden.'];
    $paket = praxisherz_anfrage_paket($d['paket'] ?? null);
    if ($paket === null) return ['fehler', 'Die Bewerbung ließ sich nicht verschlüsseln. Bitte einen aktuellen Browser verwenden.'];
    $teile = [];
    foreach (is_array($d['teile'] ?? null) ? $d['teile'] : [] as $n) {
        if (!is_int($n) || $n < 1 || $n > (int)ceil((PRAXISHERZ_BEWERBUNG_DATEI + 16) / PRAXISHERZ_BEWERBUNG_TEIL)) return ['fehler', 'Eine Datei ist zu groß (höchstens 5 MB).'];
        $teile[] = $n;
    }
    if (count($teile) > PRAXISHERZ_BEWERBUNG_DATEIEN) return ['fehler', 'Höchstens ' . PRAXISHERZ_BEWERBUNG_DATEIEN . ' Dateien.'];
    praxisherz_bewerbungen_aufraeumen($jetzt);
    praxisherz_anfragen_aufraeumen($jetzt);
    $fertig = praxisherz_ablage_zahl(PRAXISHERZ_BEWERBUNG_FERTIG);
    if ($fertig >= PRAXISHERZ_BEWERBUNG_MAX || praxisherz_ablage_zahl(PRAXISHERZ_BEWERBUNG_EINTRAG) - $fertig >= PRAXISHERZ_BEWERBUNG_UNFERTIG) return ['fehler', praxisherz_text('bw_voll')];
    $a = praxisherz_anfrage_anschluss($ip, $jetzt);
    $viele = ['fehler', praxisherz_text('bw_viele')];
    if (praxisherz_ablage_zahl(PRAXISHERZ_ANFRAGE_ZAEHLER . 'b_' . $a . '_') >= 3) return $viele;
    if (!praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_TICKET . $m[2], sprintf('%010d', (int)$m[1] + 7300))) return ['fehler', 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'];
    if (!praxisherz_anfrage_platz('b_' . $a, 3, $jetzt + DAY_IN_SECONDS)) return $viele;
    $token = bin2hex(random_bytes(16));
    $wert = sprintf('%010d', $jetzt) . ':' . wp_json_encode(['paket' => $paket, 'teile' => $teile, 'token' => hash('sha256', $token)]);
    for ($i = 0; $i < 3; $i++) {
        $id = bin2hex(random_bytes(8));
        if (praxisherz_ablage_neu(PRAXISHERZ_BEWERBUNG_EINTRAG . $id, $wert)) return ['ok', $id, $token];
    }
    return ['fehler', 'Die Bewerbung konnte nicht gespeichert werden. Bitte später erneut versuchen.'];
}

/** Kennung und Token einer laufenden Bewerbung prüfen; liefert sie oder null. */
function praxisherz_bewerbung_zugang($d): ?array {
    if (!is_array($d) || !is_string($d['id'] ?? null) || !preg_match('/^[0-9a-f]{16}$/D', $d['id']) || !is_string($d['token'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $d['token'])) return null;
    $l = praxisherz_ablage_liste(PRAXISHERZ_BEWERBUNG_EINTRAG . $d['id'], 1);
    $wert = (string)reset($l);
    $b = preg_match('/^[0-9]{10}:/', $wert) ? json_decode(substr($wert, 11), true) : null;
    if (!is_array($b) || !hash_equals((string)($b['token'] ?? ''), hash('sha256', $d['token'])) || praxisherz_bewerbung_fertig($d['id'])) return null;
    return ['id' => $d['id'], 'teile' => is_array($b['teile'] ?? null) ? $b['teile'] : []];
}

function praxisherz_bewerbung_ticket_route($anfrage) {
    if (!praxisherz_stellen_einstellungen()) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Zurzeit sind keine Bewerbungen über die Homepage möglich.'], 404);
    $a = praxisherz_anfrage_anschluss((string)($_SERVER['REMOTE_ADDR'] ?? ''), time());
    if (praxisherz_anfrage_zaehlen('ph_af_k_' . $a, HOUR_IN_SECONDS, true) >= 60) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Zu viele Versuche. Bitte später erneut.'], 429);
    return praxisherz_anfrage_antwort(['ok' => true, 'ticket' => praxisherz_anfrage_ticket(time()), 'bits' => PRAXISHERZ_ANFRAGE_BITS]);
}

function praxisherz_bewerbung_empfangen($anfrage) {
    if (!praxisherz_stellen_einstellungen()) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Zurzeit sind keine Bewerbungen über die Homepage möglich.'], 404);
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > 32768) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Die Angaben sind zu lang.'], 413);
    $e = praxisherz_bewerbung_pruefen(json_decode($koerper, true), time(), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($e[0] === 'still') return praxisherz_anfrage_antwort(['ok' => true, 'id' => bin2hex(random_bytes(8)), 'token' => bin2hex(random_bytes(16))]);
    if ($e[0] !== 'ok') return praxisherz_anfrage_antwort(['ok' => false, 'message' => $e[1]], 400);
    return praxisherz_anfrage_antwort(['ok' => true, 'id' => $e[1], 'token' => $e[2]]);
}

function praxisherz_bewerbung_teil_route($anfrage) {
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > 1500000) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Teil zu groß.'], 413);
    $d = json_decode($koerper, true);
    $b = praxisherz_bewerbung_zugang($d);
    if ($b === null) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Die Bewerbung ist abgelaufen. Bitte die Seite neu laden.'], 400);
    $i = $d['datei'] ?? null;
    $j = $d['teil'] ?? null;
    $daten = base64_decode((string)($d['daten'] ?? ''), true);
    if (!is_int($i) || !is_int($j) || !isset($b['teile'][$i]) || $j < 0 || $j >= (int)$b['teile'][$i] || $daten === false || $daten === '' || strlen($daten) > PRAXISHERZ_BEWERBUNG_TEIL) {
        return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Teil der Datei ungültig.'], 400);
    }
    praxisherz_ablage_neu(PRAXISHERZ_BEWERBUNG_STUECK . $b['id'] . '_' . $i . '_' . $j, sprintf('%010d', time()) . ':' . base64_encode($daten));
    return praxisherz_anfrage_antwort(['ok' => true]);
}

function praxisherz_bewerbung_fertig_route($anfrage) {
    $d = json_decode((string)$anfrage->get_body(), true);
    $b = praxisherz_bewerbung_zugang($d);
    if ($b === null) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Die Bewerbung ist abgelaufen. Bitte die Seite neu laden.'], 400);
    foreach ($b['teile'] as $i => $n) {
        for ($j = 0; $j < (int)$n; $j++) {
            if (!praxisherz_ablage_liste(PRAXISHERZ_BEWERBUNG_STUECK . $b['id'] . '_' . $i . '_' . $j, 1)) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Eine Datei ist nicht vollständig angekommen. Bitte erneut senden.'], 400);
        }
    }
    praxisherz_ablage_neu(PRAXISHERZ_BEWERBUNG_FERTIG . $b['id'], sprintf('%010d', time()));
    return praxisherz_anfrage_antwort(['ok' => true]);
}

/** Praxisserver: quittierte löschen, fertige auflisten (höchstens 10) oder einen Teil einer Datei holen. Unterschrieben wie die Mitteilungen. */
function praxisherz_bewerbungen_abgeben($anfrage) {
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > 65536) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'zu groß'], 413);
    $grund = praxisherz_hinweise_ablehnen($anfrage, $koerper, 'bewerbungen');
    if ($grund !== null) return praxisherz_anfrage_antwort(['ok' => false, 'message' => $grund], 403);
    $d = json_decode($koerper, true);
    $h = is_array($d) && is_array($d['holen'] ?? null) ? $d['holen'] : null;
    if ($h !== null) {
        $id = is_string($h['id'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $h['id']) ? $h['id'] : '';
        $l = $id !== '' && is_int($h['datei'] ?? null) && is_int($h['teil'] ?? null) ? praxisherz_ablage_liste(PRAXISHERZ_BEWERBUNG_STUECK . $id . '_' . $h['datei'] . '_' . $h['teil'], 1) : [];
        $wert = (string)reset($l);
        if ($wert === '' || !praxisherz_bewerbung_fertig($id)) return praxisherz_anfrage_antwort(['ok' => false, 'message' => 'Teil fehlt'], 404);
        return praxisherz_anfrage_antwort(['ok' => true, 'daten' => substr($wert, 11)]);
    }
    foreach (array_slice(is_array($d) && is_array($d['quittung'] ?? null) ? $d['quittung'] : [], 0, 100) as $id) {
        if (is_string($id) && preg_match('/^[0-9a-f]{16}$/D', $id)) praxisherz_bewerbung_weg($id);
    }
    praxisherz_bewerbungen_aufraeumen(time());
    $out = [];
    foreach (praxisherz_bewerbungen_liste() as $id => $b) {
        if (count($out) >= 10) break;
        if (!praxisherz_bewerbung_fertig($id)) continue;
        $out[] = ['id' => (string)$id, 'zeit' => $b['zeit'], 'paket' => $b['paket'], 'teile' => array_values(array_map('intval', is_array($b['teile']) ? $b['teile'] : []))];
    }
    return praxisherz_anfrage_antwort(['ok' => true, 'bewerbungen' => $out, 'schluessel' => praxisherz_hinweise_pruefwert('praxisherz_stellen'),
        'signatur' => praxisherz_hinweise_signaturschluessel() !== '' ? 'bekannt' : 'fehlt']);
}

// ---- Praxis bewerten (ab 0.6.0) ----------------------------------------------------------------------------------------
// Der Knopf führt auf die anonyme Bewertungsseite der Praxis (eigene Subdomain); WordPress speichert und sieht dabei nichts.

/** Einstellungen vom Praxisserver säubern: https-Link auf die Seite /b mit Schlüsselabdruck, Beschriftung, Knopf; null = aus. */
function praxisherz_bewertung_bereinigen($d): ?array {
    if (!is_array($d) || !is_string($d['link'] ?? null) || strlen($d['link']) > 300) return null;
    if (!preg_match('~^(https://[a-z0-9.-]{1,200}|http://127\.0\.0\.1(:[0-9]{1,5})?)(/[A-Za-z0-9._/-]{0,100})?/b#[A-Za-z0-9_-]{22}\.h$~D', $d['link'])) return null;
    $text = is_string($d['text'] ?? null) ? trim(preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', $d['text'])) : '';
    if ($text === '' || strlen($text) > 160) $text = 'Praxis bewerten';
    return ['link' => $d['link'], 'text' => $text, 'knopf' => ($d['knopf'] ?? false) === true];
}

function praxisherz_bewertung_einstellungen(): ?array {
    $b = get_option('praxisherz_bewertung', null);
    return is_array($b) && !empty($b['link']) ? $b : null;
}

/** Knopf als Link in neuem Tab. $schwebend = fest unten links (nur wenn in Praxisherz eingeschaltet), sonst an Ort und Stelle (Kurzcode). */
function praxisherz_bewertung_knopf(bool $schwebend, string $text = ''): string {
    $b = praxisherz_bewertung_einstellungen();
    if (!$b || ($schwebend && empty($b['knopf']))) return '';
    return '<a class="ph-bw-knopf' . ($schwebend ? ' ph-bw-schwebend' : '') . '" href="' . esc_url($b['link']) . '" target="_blank" rel="noopener nofollow">'
        . '<span class="ph-bw-stern" aria-hidden="true"></span>' . esc_html($text !== '' ? $text : $b['text']) . '</a>';
}

add_shortcode('praxisherz_bewertung', function ($atts) {
    $a = shortcode_atts(['text' => ''], is_array($atts) ? $atts : []);
    return praxisherz_bewertung_knopf(false, substr(trim((string)$a['text']), 0, 160));
});

// ---- Automatische Aktualisierung (ab 0.5.0) -----------------------------------------------------------------------------

function praxisherz_hinweise_auto(): bool { return get_option('praxisherz_hinweise_auto', '1') !== '0'; }

/** Öffentlicher Signaturschlüssel des Praxisservers (64 Hex-Zeichen) oder ''. */
function praxisherz_hinweise_signaturschluessel(): string {
    $s = get_option('praxisherz_hinweise_signaturschluessel', '');
    return is_string($s) && preg_match('/^[0-9a-f]{64}$/D', $s) ? $s : '';
}

/**
 * Signaturschlüssel aus einer damit unterschriebenen Übertragung: Der erste wird gemerkt, ein anderer nie übernommen (nur ein WordPress-Admin setzt ihn zurück).
 * Liefert 'neu', 'bekannt', 'anders' oder 'fehlt'.
 */
function praxisherz_hinweise_signatur_merken($w): string {
    if (!is_string($w) || !preg_match('/^[0-9a-f]{64}$/D', $w)) return 'fehlt';
    $alt = praxisherz_hinweise_signaturschluessel();
    if ($alt === '') { update_option('praxisherz_hinweise_signaturschluessel', $w, false); return 'neu'; }
    return hash_equals($alt, $w) ? 'bekannt' : 'anders';
}

/** Text, den der Praxisserver unterschreibt: Version und Prüfsumme jeder Datei, nach Namen sortiert (gleich Homepage::signaturText). */
function praxisherz_hinweise_signatur_text(string $version, array $inhalt): string {
    ksort($inhalt, SORT_STRING);
    $t = "praxisherz-plugin-v1\n" . $version . "\n";
    foreach ($inhalt as $name => $roh) $t .= $name . ':' . hash('sha256', (string)$roh) . "\n";
    return $t;
}

/**
 * Neue Fassung prüfen und einspielen. $d = ['version' => '0.5.1', 'dateien' => [Name => Base64]]. Liefert null oder den Grund der Ablehnung.
 * Nur bekannte Dateinamen, nur eine höhere Version, Kopf der Hauptdatei muss passen; erst alle neben die alten schreiben, dann umbenennen.
 * $oeffentlich: gemerkter Signaturschlüssel des Praxisservers; ohne gültige Unterschrift ($d['signatur'], Ed25519 über Version und Prüfsummen) wird nichts geschrieben.
 */
function praxisherz_hinweise_plugin_einspielen($d, string $ordner, string $jetzig, string $oeffentlich): ?string {
    if (!is_array($d) || !is_string($d['version'] ?? null) || !preg_match('/^[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}$/D', $d['version'])) return 'Version fehlt';
    if (version_compare($d['version'], $jetzig, '<=')) return 'nicht neuer';
    $dateien = is_array($d['dateien'] ?? null) ? $d['dateien'] : [];
    if (array_diff(array_keys($dateien), PRAXISHERZ_HINWEISE_DATEIEN) || !isset($dateien['praxisherz-hinweise.php'])) return 'unbekannte Dateien';
    $inhalt = [];
    foreach ($dateien as $name => $b64) {
        $roh = is_string($b64) ? base64_decode($b64, true) : false;
        if ($roh === false || strlen($roh) > 524288) return 'Datei ' . $name . ' ungültig';
        $inhalt[$name] = $roh;
    }
    $kopf = substr($inhalt['praxisherz-hinweise.php'], 0, 2000);
    if (strpos($kopf, '<?php') !== 0 || !preg_match('/Plugin Name: Praxisherz-Hinweise/', $kopf) || !preg_match('/\*\s*Version:\s*' . preg_quote($d['version'], '/') . '\s*$/m', $kopf)) return 'Kopf der Hauptdatei passt nicht';
    if (!preg_match('/^[0-9a-f]{64}$/D', $oeffentlich)) return 'Signaturschlüssel des Praxisservers noch nicht bekannt (er kommt mit der nächsten Übertragung)';
    if (!function_exists('sodium_crypto_sign_verify_detached')) return 'Signaturprüfung auf dieser Homepage nicht möglich (bitte von Hand aktualisieren)';
    $sig = is_string($d['signatur'] ?? null) && preg_match('/^[0-9a-f]{128}$/D', $d['signatur']) ? hex2bin($d['signatur']) : '';
    try {
        $echt = $sig !== '' && sodium_crypto_sign_verify_detached($sig, praxisherz_hinweise_signatur_text($d['version'], $inhalt), hex2bin($oeffentlich));
    } catch (Throwable $e) {
        $echt = false;
    }
    if (!$echt) return 'Unterschrift des Pakets stimmt nicht';
    if (!is_dir($ordner) || !is_writable($ordner)) return 'Plugin-Ordner nicht beschreibbar (bitte von Hand aktualisieren)';
    $neu = [];
    foreach ($inhalt as $name => $roh) {
        $tmp = $ordner . '/.' . $name . '.neu';
        if (file_put_contents($tmp, $roh) !== strlen($roh)) { foreach ($neu as $t) @unlink($t); @unlink($tmp); return 'Schreiben fehlgeschlagen'; }
        $neu[$name] = $tmp;
    }
    $fehler = null;
    foreach ($neu as $name => $tmp) {
        if (!@rename($tmp, $ordner . '/' . $name)) { @unlink($tmp); $fehler = 'Ersetzen von ' . $name . ' fehlgeschlagen (bitte von Hand aktualisieren)'; continue; }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($ordner . '/' . $name, true);
    }
    return $fehler;
}

function praxisherz_hinweise_plugin_route($anfrage) {
    $koerper = (string)$anfrage->get_body();
    if (strlen($koerper) > 4194304) return new WP_REST_Response(['ok' => false, 'message' => 'zu groß'], 413);
    $grund = praxisherz_hinweise_ablehnen($anfrage, $koerper, 'plugin');
    if ($grund !== null) return new WP_REST_Response(['ok' => false, 'message' => $grund], 403);
    if (!praxisherz_hinweise_auto()) return new WP_REST_Response(['ok' => false, 'message' => 'Automatische Aktualisierung ist in WordPress ausgeschaltet.'], 409);
    $d = json_decode($koerper, true);
    $grund = praxisherz_hinweise_plugin_einspielen($d, __DIR__, PRAXISHERZ_HINWEISE_VERSION, praxisherz_hinweise_signaturschluessel());
    if ($grund === 'nicht neuer') return new WP_REST_Response(['ok' => true, 'plugin' => PRAXISHERZ_HINWEISE_VERSION, 'unveraendert' => true], 200);
    if ($grund !== null) return new WP_REST_Response(['ok' => false, 'message' => $grund], 422);
    update_option('praxisherz_hinweise_aktualisiert', ['zeit' => time(), 'von' => PRAXISHERZ_HINWEISE_VERSION, 'nach' => $d['version']], false);
    praxisherz_hinweise_cache_leeren();
    return new WP_REST_Response(['ok' => true, 'plugin' => $d['version']], 200);
}
