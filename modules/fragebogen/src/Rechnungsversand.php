<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Rechnungsversand: Eine Auswahlfrage mit der Bedeutung „Rechnungsversand“ (Baustein-Feld versand: je Antwort post | postdup | emailsms | emailgeb | email)
 * lässt den Patienten wählen, wie er Privatrechnungen bekommt. Die Wahl geht an das Modul Kasse (Austauschordner fragebogen_kasse,
 * versand/<kennung>.json), das sie als Voreinstellung für diesen Patienten speichert. Gemeldet wird erst, wenn das Geburtsdatum stimmt
 * oder die Praxis den Bogen freigegeben hat. Format: docs/MODUL-SCHNITTSTELLE.md.
 */
final class Rechnungsversand {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_kasse';

    /** Deutsche Handynummer (für das Passwort per SMS)? */
    public static function mobil(string $nr): bool {
        $z = (string)preg_replace('/[^0-9+]/', '', $nr);
        return preg_match('/^(?:\+49|0049|0)1[5-7][0-9]{7,10}$/D', $z) === 1;
    }

    /**
     * Wahl des Patienten aus den Antworten, oder null (keine solche Frage, nicht beantwortet, Antwort ohne Bedeutung).
     * E-Mail-Adresse und Handynummer: zuerst die Fragen, die von der Versandfrage abhängen („wenn“), sonst die ersten beantworteten des Bogens,
     * sonst die Angaben der Einladung.
     * passwort (nur bei E-Mail, wenn der Patient es gewählt hat): sms = Passwort per SMS, birthdate = Geburtsdatum.
     * @return array{weg:string, duplikat:bool, email:string, handy:string, passwort?:string}|null
     */
    public static function wahl(array $e, array $inhalt): ?array {
        $antworten = is_array($inhalt['antworten'] ?? null) ? $inhalt['antworten'] : [];
        $bausteine = is_array($e['bogen']['bausteine'] ?? null) ? $e['bogen']['bausteine'] : [];
        $frage = null; $art = '';
        foreach (Bekannt::reihenfolge($bausteine, $inhalt) as $b) {
            if (($b['typ'] ?? '') !== 'auswahl' || !is_array($b['versand'] ?? null) || Bekannt::zaehltNicht($inhalt, (string)$b['id'])) continue;
            $w = $antworten[$b['id']] ?? null;
            if (is_int($w) && isset(Boegen::VERSAND[(string)($b['versand'][$w] ?? '')])) { $frage = (string)$b['id']; $art = (string)$b['versand'][$w]; break; }
        }
        if ($frage === null) return null;
        $gewaehlt = (string)$antworten[$frage];
        $email = ['', '']; $handy = ['', ''];   // [abhängig von der Versandfrage, sonst die erste]
        foreach ($bausteine as $b) {
            $w = $antworten[$b['id']] ?? null;
            if (!is_string($w) || $w === '' || Boegen::fremderKontakt($b)) continue;
            $i = (string)($b['wenn']['id'] ?? '') === $frage ? 0 : 1;
            if ($i === 0 && (string)($b['wenn']['wert'] ?? '') !== $gewaehlt) continue;   // gehört zu einer anderen Antwort der Versandfrage
            if ($b['typ'] === 'email' && $email[$i] === '') $email[$i] = $w;
            if ($b['typ'] === 'telefon' && $handy[$i] === '' && self::mobil($w)) $handy[$i] = $w;
        }
        $mail = $email[0] !== '' ? $email[0] : ($email[1] !== '' ? $email[1] : (string)($e['email'] ?? ''));
        $nr = $handy[0] !== '' ? $handy[0] : ($handy[1] !== '' ? $handy[1] : (self::mobil((string)($e['telefon'] ?? '')) ? (string)$e['telefon'] : ''));
        $mailWeg = str_starts_with($art, 'email');
        return ['weg' => $mailWeg ? 'mail' : 'post', 'duplikat' => $art === 'postdup', 'email' => $mail, 'handy' => $nr]
            + ($art === 'emailsms' ? ['passwort' => 'sms'] : ($art === 'emailgeb' ? ['passwort' => 'birthdate'] : []));
    }

    /**
     * Wahl an die Kasse melden. false: nichts zu melden (keine Wahl, kein Geburtsdatum, Kasse nicht installiert) oder Schreiben misslungen.
     * Die Datei enthält Name, Geburtsdatum, Weg und Kontakt; sie liegt nur im Austauschordner beider Module und wird von der Kasse gelöscht.
     */
    public static function melden(array $e, array $inhalt): bool {
        $w = self::wahl($e, $inhalt);
        $geb = (string)($e['geburtsdatum'] ?? '');
        if ($w === null || !FesteLinks::anKasse($e) || (string)($e['name'] ?? '') === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) || !is_dir(self::$austausch)) return false;
        $ordner = self::$austausch . '/versand';
        if (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner)) return false;
        @chmod($ordner, 0770);
        $datei = $ordner . '/' . substr(hash('sha256', (string)$e['id']), 0, 16) . '.json';
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $neu = (string)json_encode(['format' => 1, 'name' => (string)$e['name'], 'geburtsdatum' => $geb, 'zeit' => time()] + $w, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents($tmp, $neu) === false) return false;
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    /** Kurzer Satz für die Ansicht der Praxis, oder '' ohne Wahl. */
    public static function text(array $e, array $inhalt): string {
        $w = self::wahl($e, $inhalt);
        if ($w === null) return '';
        $pw = ['sms' => ', Passwort per SMS', 'birthdate' => ', Passwort ist das Geburtsdatum'][$w['passwort'] ?? ''] ?? '';
        if ($w['weg'] === 'mail' && ($w['passwort'] ?? '') === 'sms' && $w['handy'] === '') $pw .= ' (Handynummer fehlt)';
        return $w['weg'] === 'mail' ? 'per E-Mail' . $pw . ($w['email'] !== '' ? ' an ' . $w['email'] : ' (E-Mail-Adresse fehlt – die Kasse übernimmt die Wahl dann nicht)') : 'per Brief' . ($w['duplikat'] ? ' mit Duplikat' : '');
    }
}
