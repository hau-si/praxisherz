<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Rechnungsversand: Eine Einzelauswahl mit der Bedeutung „Rechnungsversand“ (Baustein-Feld versand: je Möglichkeit post | postdup | emailsms | emailgeb | email)
 * lässt den Patienten am Pad wählen, wie er Privatrechnungen bekommt – wie im Modul Fragebogen. Nach der Unterschrift geht die Wahl an die
 * Kasse (Austauschordner kasse_signatur, versand/<kennung>.json), die sie als Voreinstellung für diesen Patienten speichert.
 * Format: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Rechnungsversand {
    public const VERSAND = ['post' => 'Brief', 'postdup' => 'Brief mit Duplikat', 'emailsms' => 'E-Mail, Passwort per SMS', 'emailgeb' => 'E-Mail, Passwort ist das Geburtsdatum (schützt nicht vor Personen, die es kennen)',
        'email' => 'E-Mail, Passwort wie in der Kasse eingestellt'];

    /** Deutsche Handynummer (für das Passwort per SMS)? */
    public static function mobil(string $nr): bool {
        return preg_match('/^(?:\+49|0049|0)1[5-7][0-9]{7,10}$/D', (string)preg_replace('/[^0-9+]/', '', $nr)) === 1;
    }

    /**
     * Wahl des Patienten aus den Antworten am Pad, oder null. E-Mail-Adresse und Handynummer: zuerst die am Pad bestätigten oder geänderten
     * Patientendaten, sonst die Angaben des Vorgangs.
     * passwort (nur bei E-Mail, wenn der Patient es gewählt hat): sms = Passwort per SMS, birthdate = Geburtsdatum.
     * @return array{weg:string, duplikat:bool, email:string, handy:string, passwort?:string}|null
     */
    public static function wahl(array $v): ?array {
        $bloecke = json_decode((string)($v['bloecke'] ?? ''), true);
        $antworten = json_decode((string)($v['antworten'] ?? ''), true);
        if (!is_array($bloecke) || !is_array($antworten)) return null;
        $art = '';
        foreach ($bloecke as $b) {
            if (!is_array($b)) continue;
            $w = $antworten[(string)($b['id'] ?? '')] ?? null;
            if (($b['typ'] ?? '') === 'einzel' && $art === '' && is_array($b['versand'] ?? null) && is_int($w) && isset(self::VERSAND[(string)($b['versand'][$w] ?? '')])) $art = (string)$b['versand'][$w];
        }
        if ($art === '') return null;
        ['email' => $email, 'handy' => $handy] = self::kontakt($v);
        return ['weg' => str_starts_with($art, 'email') ? 'mail' : 'post', 'duplikat' => $art === 'postdup', 'email' => $email, 'handy' => $handy]
            + ($art === 'emailsms' ? ['passwort' => 'sms'] : ($art === 'emailgeb' ? ['passwort' => 'birthdate'] : []));
    }

    /** E-Mail-Adresse und Handynummer: zuerst die am Pad bestätigten oder geänderten Patientendaten, sonst die Angaben des Vorgangs. @return array{email:string, handy:string} */
    public static function kontakt(array $v): array {
        $bloecke = json_decode((string)($v['bloecke'] ?? ''), true);
        $antworten = json_decode((string)($v['antworten'] ?? ''), true);
        $email = ''; $handy = '';
        foreach (is_array($bloecke) ? $bloecke : [] as $b) {
            if (!is_array($b) || ($b['typ'] ?? '') !== 'patientendaten') continue;
            $w = is_array($antworten) ? ($antworten[(string)($b['id'] ?? '')] ?? null) : null;
            $werte = (is_array($w) ? $w : []) + (is_array($b['werte'] ?? null) ? $b['werte'] : []);
            if ($email === '' && is_string($werte['email'] ?? null)) $email = trim($werte['email']);
            if ($handy === '' && is_string($werte['telefon'] ?? null) && self::mobil($werte['telefon'])) $handy = trim($werte['telefon']);
        }
        if ($email === '') $email = trim((string)($v['email'] ?? ''));
        if ($handy === '' && self::mobil((string)($v['telefon'] ?? ''))) $handy = trim((string)$v['telefon']);
        return ['email' => $email, 'handy' => $handy];
    }

    /** Wahl an die Kasse melden. false: nichts zu melden (keine Wahl, kein Geburtsdatum, Kasse nicht installiert) oder Schreiben misslungen. */
    public static function melden(array $v): bool {
        $w = self::wahl($v);
        $geb = trim((string)($v['geburtsdatum'] ?? ''));
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/D', $geb, $g)) $geb = "$g[3]-$g[2]-$g[1]";   // der Vorgang speichert TT.MM.JJJJ
        $name = trim((string)($v['patient'] ?? ''));
        if ($w === null || $name === '' || mb_strlen($name) > 80 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) || !is_dir(Ablage::$austausch)) return false;
        $ordner = Ablage::$austausch . '/versand';
        if (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner)) return false;
        @chmod($ordner, 0770);
        $datei = $ordner . '/' . substr(hash('sha256', 'signatur-vorgang-' . (int)$v['id']), 0, 16) . '.json';
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $neu = (string)json_encode(['format' => 1, 'name' => $name, 'geburtsdatum' => $geb, 'zeit' => time()] + $w, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents($tmp, $neu) === false) return false;
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    /** Kurzer Satz für die Ansicht der Praxis, oder '' ohne Wahl. */
    public static function text(array $v): string {
        $w = self::wahl($v);
        if ($w === null) return '';
        $pw = ['sms' => ', Passwort per SMS', 'birthdate' => ', Passwort ist das Geburtsdatum'][$w['passwort'] ?? ''] ?? '';
        if ($w['weg'] === 'mail' && ($w['passwort'] ?? '') === 'sms' && $w['handy'] === '') $pw .= ' (Handynummer fehlt)';
        return $w['weg'] === 'mail' ? 'per E-Mail' . $pw . ($w['email'] !== '' ? ' an ' . $w['email'] : ' (E-Mail-Adresse fehlt – die Kasse übernimmt die Wahl dann nicht)') : 'per Brief' . ($w['duplikat'] ? ' mit Duplikat' : '');
    }
}
