<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * SMS über seven.io (gleicher Anbieter wie die SMS-Verbindung der Basis) – nur für Anmeldecodes der Verwaltung.
 * Schlüssel, Absender und Handynummer stehen in daten/config.php (`sms_schluessel`, `sms_absender`, `sms_nummer`).
 */
final class Sms {
    public const NUMMER = '/^\+[1-9][0-9]{7,14}$/D';
    public const ABSENDER = '/^[A-Za-z0-9]{1,11}$/D';

    public function __construct(private string $schluessel, private string $absender = '', private string $api = 'https://gateway.seven.io/api/') {
        if (!preg_match('/^[A-Za-z0-9]{20,100}$/D', $schluessel)) throw new Fehler('Der Schlüssel von seven.io hat nicht die richtige Form.');
        if ($absender !== '' && !preg_match(self::ABSENDER, $absender)) throw new Fehler('Absender: höchstens 11 Buchstaben oder Ziffern, ohne Leerzeichen.');
    }

    /** Handynummer in die Form +491701234567 bringen (Leerzeichen, Striche, 0049 und führende 0 werden umgestellt). */
    public static function nummer(string $eingabe): string {
        $n = preg_replace('/[\s\/()-]+/', '', $eingabe) ?? '';
        if (str_starts_with($n, '00')) $n = '+' . substr($n, 2);
        elseif (str_starts_with($n, '0')) $n = '+49' . substr($n, 1);
        if (!preg_match(self::NUMMER, $n)) throw new Fehler('Handynummer bitte im Format +49 170 1234567 angeben.');
        return $n;
    }

    /** Nummer für die Anzeige: nur Landesvorwahl und die letzten zwei Ziffern. */
    public static function maskiert(string $nummer): string {
        return strlen($nummer) < 6 ? '…' : substr($nummer, 0, 3) . ' … ' . substr($nummer, -2);
    }

    public function senden(string $an, string $text): void {
        if (!preg_match(self::NUMMER, $an)) throw new Fehler('Handynummer ungültig.');
        $daten = ['to' => $an, 'text' => $text] + ($this->absender !== '' ? ['from' => $this->absender] : []);
        $c = curl_init($this->api . 'sms');
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($daten), CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HTTPHEADER => ['X-Api-Key: ' . $this->schluessel, 'Accept: application/json', 'Content-Type: application/json', 'SentWith: Praxisherz']]);
        $roh = curl_exec($c);
        $status = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);
        if ($roh === false || $status >= 400) throw new Fehler('seven.io ist nicht erreichbar oder hat den Schlüssel abgelehnt' . ($status ? ' (HTTP ' . $status . ')' : '') . '.');
        $j = json_decode((string)$roh, true);
        $erfolg = is_array($j) ? (string)($j['success'] ?? '') : trim((string)$roh);
        if ($erfolg !== '100') throw new Fehler('seven.io hat die SMS nicht angenommen (Antwort ' . mb_substr(preg_replace('/[^0-9A-Za-z ]/', '', $erfolg) ?? '', 0, 20) . ').');
    }
}

/**
 * Wiederherstellungscodes für die Zwei-Faktor-Anmeldung: zehn Codes je Satz (40 Bit Zufall, Form ABCD-EFGH), jeder gilt einmal.
 * Gespeichert werden nur SHA-256-Prüfwerte (`wiederherstellung` in daten/config.php); die Codes selbst sieht man nur einmal beim Erzeugen.
 */
final class Wiederherstellung {
    public const ANZAHL = 10;
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @return array{0: list<string>, 1: list<string>} [Codes zum Zeigen, Prüfwerte zum Speichern] */
    public static function erzeugen(): array {
        $codes = [];
        $werte = [];
        for ($i = 0; $i < self::ANZAHL; $i++) {
            $c = '';
            for ($j = 0; $j < 8; $j++) $c .= self::ALPHABET[random_int(0, 31)];
            $codes[] = substr($c, 0, 4) . '-' . substr($c, 4);
            $werte[] = self::wert($c);
        }
        return [$codes, $werte];
    }

    private static function wert(string $code): string { return hash('sha256', 'praxisherz-wiederherstellung|' . $code); }

    /** Liefert die verbleibenden Prüfwerte ohne den benutzten oder null, wenn der Code nicht passt. */
    public static function einloesen(array $werte, string $eingabe): ?array {
        $c = strtoupper(preg_replace('/[\s-]+/', '', $eingabe) ?? '');
        if (!preg_match('/^[A-Z2-9]{8}$/D', $c)) return null;
        $w = self::wert($c);
        $treffer = null;
        foreach ($werte as $i => $v) if (is_string($v) && hash_equals($v, $w)) $treffer = $i;
        if ($treffer === null) return null;
        unset($werte[$treffer]);
        return array_values($werte);
    }
}
