<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Verzeichnis der Basis (Praxis → Verzeichnis, Verbindung „patienten“): Nach der Unterschrift am Pad gehen die Wünsche des Patienten
 * (Rechnungen, Dokumente, Passwort), E-Mail-Adresse und Handynummer aus den Patientendaten und seine Einwilligung in den Versand per E-Mail
 * als Meldung an die Basis. Eine Einwilligung von hier gilt dort als schriftlich (der Patient hat am Pad selbst gewählt und unterschrieben).
 * Bedeutung je Möglichkeit einer Einzelauswahl: versand (Rechnungsversand::VERSAND), dokversand, einwilligung.
 */
final class Zentral {
    public const DOKVERSAND = ['mail' => 'Dokumente per E-Mail', 'nein' => 'Dokumente nur in der Praxis'];
    public const EINWILLIGUNG = ['ja' => 'Willigt ein', 'nein' => 'Willigt nicht ein'];

    /** Angaben für das Verzeichnis aus einem unterschriebenen Vorgang, leer ohne passende Bausteine. */
    public static function wahl(array $v): array {
        $bloecke = json_decode((string)($v['bloecke'] ?? ''), true);
        $antworten = json_decode((string)($v['antworten'] ?? ''), true);
        if (!is_array($bloecke) || !is_array($antworten)) return [];
        $m = [];
        $rv = Rechnungsversand::wahl($v);
        if ($rv !== null) {
            $m['rechnung'] = $rv['weg'] === 'mail' ? 'mail' : ($rv['duplikat'] ? 'postdup' : 'post');
            if (($rv['passwort'] ?? '') !== '') $m['passwort'] = $rv['passwort'] === 'sms' ? 'sms' : 'geb';
        }
        foreach ($bloecke as $b) {
            $w = is_array($b) ? ($antworten[(string)($b['id'] ?? '')] ?? null) : null;
            if (($b['typ'] ?? '') !== 'einzel' || !is_int($w)) continue;
            $d = (string)($b['dokversand'][$w] ?? '');
            if (isset(self::DOKVERSAND[$d]) && !isset($m['dokumente'])) $m['dokumente'] = $d;
            $x = (string)($b['einwilligung'][$w] ?? '');
            if (isset(self::EINWILLIGUNG[$x]) && !isset($m['einwilligung'])) $m['einwilligung'] = $x;
        }
        if (!$m) return [];
        // Kontakt: wie beim Rechnungsversand (Patientendaten am Pad, sonst die des Vorgangs)
        $kontakt = $rv ?? Rechnungsversand::kontakt($v);
        if ($kontakt['email'] !== '') $m['email'] = $kontakt['email'];
        if ($kontakt['handy'] !== '') $m['handy'] = $kontakt['handy'];
        return $m;
    }

    /** Nach der Unterschrift (Ablage::lauf) melden. false: nichts zu melden, Name/Geburtsdatum fehlen oder keine Verbindung. */
    public static function melden(array $v): bool {
        if (!class_exists('PraxisherzPatienten')) return false;
        $m = self::wahl($v);
        $geb = trim((string)($v['geburtsdatum'] ?? ''));
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D', $geb, $g)) $geb = "$g[3]-$g[2]-$g[1]";
        $nach = trim((string)($v['nachname'] ?? ''));
        $vor = trim((string)($v['vorname'] ?? ''));
        if ($nach === '') {                              // ohne Namensteile: „Vorname Nachname“ aus dem Vorgang, letztes Wort = Nachname
            $teile = preg_split('/\s+/u', trim((string)($v['patient'] ?? ''))) ?: [];
            $nach = (string)array_pop($teile);
            $vor = implode(' ', $teile);
        }
        if (!$m || $nach === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) return false;
        $patient = ['nummer' => (string)($v['nummer'] ?? ''), 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb];
        // Was T2med beim Aufruf schon so hatte, fragt die Patientenkarte nicht noch einmal
        $alt = (string)($v['patient_id'] ?? '') !== '' ? (array)json_decode((string)($v['kontakt_alt'] ?? ''), true) : [];
        $steht = array_filter(['handy' => array_filter([$alt['telefon'] ?? ''], 'is_string'), 'email' => array_filter([$alt['email'] ?? ''], 'is_string')], static fn(array $x): bool => array_filter($x) !== []);
        if ($steht) $m['t2med'] = ['steht' => $steht];
        if ((int)($v['unterschrieben'] ?? 0) > 0) $m['zeit'] = (int)$v['unterschrieben'];     // ein späterer Widerruf geht vor, auch wenn die Meldung erst danach ankommt
        try { return \PraxisherzPatienten::melden(['patient' => $patient, 'anlegen' => true, 'wer' => 'Patient (Unterschrift am Pad)'] + $m); }
        catch (\Throwable) { return false; }
    }

    /** Text der Einwilligung im Muster (Entwurf, nicht rechtlich geprüft; gleich dem Muster „Versand und Einwilligung“ im Modul Fragebogen). */
    public const EINW_TEXT = "Ich willige ein, dass mir die Praxis Rechnungen und – wenn ich es oben gewählt habe – medizinische Dokumente (z. B. Befunde, Arztbriefe, Atteste) "
        . "per E-Mail schickt. Die Dateien sind verschlüsselt (ZIP-Datei oder PDF mit Passwort); das Passwort kommt getrennt per SMS oder ist mein Geburtsdatum "
        . "(TTMMJJJJ), je nach meiner Wahl.\n\nMir ist bekannt, dass E-Mails über Server anderer Anbieter laufen und dass dabei erkennbar sein kann, dass ich "
        . "Patientin oder Patient dieser Praxis bin. Den Inhalt der Dateien kann ohne Passwort niemand lesen.\n\nDiese Einwilligung ist freiwillig. Ich kann sie "
        . "jederzeit ohne Angabe von Gründen für die Zukunft widerrufen, z. B. am Empfang, telefonisch oder per E-Mail. Dann bekomme ich Rechnungen per Brief und "
        . "Dokumente in der Praxis.";

    /** Bausteine des Musters „Versand und Einwilligung“ (für neue und vorhandene Installationen). */
    public static function musterBloecke(): array {
        return [
            ['id' => 'kopf', 'typ' => 'text', 'text' => "**Versand von Rechnungen und Dokumenten**\n\nPatient/in: {{patient}}, geb. {{geburtsdatum}}\nDatum: {{datum}}"],
            ['id' => 'kontakt', 'typ' => 'patientendaten', 'felder' => ['email', 'telefon'], 'aenderbar' => true],
            ['id' => 'rgversand', 'typ' => 'einzel', 'frage' => 'Wie möchten Sie Ihre Rechnungen erhalten?', 'pflicht' => true,
                'optionen' => ['E-Mail, Passwort per SMS', 'E-Mail, Passwort ist das Geburtsdatum', 'Brief', 'Brief mit Duplikat'], 'versand' => ['emailsms', 'emailgeb', 'post', 'postdup'], 'vorwahl' => 0],
            ['id' => 'dokversand', 'typ' => 'einzel', 'frage' => 'Wie möchten Sie Dokumente wie Befunde, Arztbriefe und Atteste erhalten?', 'pflicht' => true,
                'optionen' => ['Per E-Mail (verschlüsselt)', 'Nur in der Praxis'], 'dokversand' => ['mail', 'nein'], 'vorwahl' => 0],
            ['id' => 'einwtext', 'typ' => 'text', 'text' => "**Einwilligung in den Versand per E-Mail**\n\n" . self::EINW_TEXT],
            ['id' => 'einw', 'typ' => 'einzel', 'frage' => 'Willigen Sie in den Versand per E-Mail ein?', 'pflicht' => true,
                'optionen' => ['Ja, ich willige ein', 'Nein, bitte nichts per E-Mail'], 'einwilligung' => ['ja', 'nein']],
        ];
    }
}
