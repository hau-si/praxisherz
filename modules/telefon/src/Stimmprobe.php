<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Google-Stimmen (Chirp3-HD, Deutsch) zur Auswahl und eine kurze Hörprobe (Wunsch des Nutzers 10.12.2026). An Google geht nur der feste
 * Beispielsatz – keine Anrufer- oder Patientendaten. Proben liegen zwischengespeichert in <daten>/stimmproben/ (je Stimme und Tempo einmal).
 */
final class Stimmprobe {
    /** Name → w|m (laut Stimmenliste von Google; Reihenfolge wie im Installer von Kienzlefon). */
    public const STIMMEN = ['Achernar' => 'w', 'Achird' => 'm', 'Algenib' => 'm', 'Algieba' => 'm', 'Alnilam' => 'm', 'Aoede' => 'w', 'Autonoe' => 'w', 'Callirrhoe' => 'w',
        'Charon' => 'm', 'Despina' => 'w', 'Enceladus' => 'm', 'Erinome' => 'w', 'Fenrir' => 'm', 'Gacrux' => 'w', 'Iapetus' => 'm', 'Kore' => 'w', 'Laomedeia' => 'w',
        'Leda' => 'w', 'Orus' => 'm', 'Puck' => 'm', 'Pulcherrima' => 'w', 'Rasalgethi' => 'm', 'Sadachbia' => 'm', 'Sadaltager' => 'm', 'Schedar' => 'm', 'Sulafat' => 'w',
        'Umbriel' => 'm', 'Vindemiatrix' => 'w', 'Zephyr' => 'w', 'Zubenelgenubi' => 'm'];
    public const VORGABE = 'de-DE-Chirp3-HD-Enceladus';
    public const PREFIX = 'de-DE-Chirp3-HD-';
    public const SATZ = 'Guten Tag, Sie sind mit unserer Praxis verbunden. Für ein Rezept oder eine Überweisung drücken Sie die 1.';
    public const URL = 'https://texttospeech.googleapis.com/v1/text:synthesize';
    /** @var callable|null Nur Tests: fn(string $url, array $kopf, string $koerper): array{0:int,1:string} */
    public static $http = null;

    /** Auswahlliste für das Formular: voller Name → Anzeige. Eine gespeicherte fremde Stimme bleibt wählbar. */
    public static function auswahl(string $aktuell): array {
        $out = [];
        foreach (self::STIMMEN as $n => $g) $out[self::PREFIX . $n] = $n . ' (' . ($g === 'w' ? 'weiblich' : 'männlich') . ')' . (self::PREFIX . $n === self::VORGABE ? ' – Vorgabe' : '');
        if ($aktuell !== '' && !isset($out[$aktuell])) $out = [$aktuell => $aktuell . ' (eigene Angabe)'] + $out;
        return $out;
    }

    public static function gueltig(string $stimme): bool { return (bool)preg_match('/^[a-z]{2}-[A-Z]{2}-[A-Za-z0-9-]{1,50}$/D', $stimme); }

    /** Hörprobe als MP3 (zwischengespeichert). Schlüssel: der gespeicherte der Anlage. */
    public static function mp3(\PraxisherzModul $k, string $stimme, string $tempo): string {
        if (!self::gueltig($stimme)) throw new \InvalidArgumentException('Unbekannte Stimme.');
        $t = round((float)str_replace(',', '.', $tempo !== '' ? $tempo : '0.93'), 2);
        if ($t < 0.25 || $t > 2.0) throw new \InvalidArgumentException('Sprechtempo von 0,25 bis 2.');
        $ordner = Anlage::$data . '/stimmproben';
        $datei = $ordner . '/' . $stimme . '-' . sprintf('%.2f', $t) . '.mp3';
        if (is_file($datei) && filesize($datei) > 100) return (string)file_get_contents($datei);
        $g = Anlage::laden()['kienzlefon']['google'] ?? [];
        $schluessel = (string)($g['schluessel'] ?? '') !== '' ? $k->entschluesseln((string)$g['schluessel'], 'google') : '';
        if ($schluessel === '') throw new \InvalidArgumentException('Erst den Google-API-Schlüssel eintragen und speichern.');
        $koerper = (string)json_encode(['input' => ['text' => self::SATZ], 'voice' => ['languageCode' => substr($stimme, 0, 5), 'name' => $stimme],
            'audioConfig' => ['audioEncoding' => 'MP3', 'speakingRate' => $t]], JSON_UNESCAPED_UNICODE);
        $kopf = ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $schluessel];
        [$code, $roh] = self::$http !== null ? (self::$http)(self::URL, $kopf, $koerper) : self::senden($kopf, $koerper);
        $d = json_decode($roh, true);
        $mp3 = is_string($d['audioContent'] ?? null) ? base64_decode($d['audioContent'], true) : false;
        if ($code !== 200 || !is_string($mp3) || strlen($mp3) < 100) {
            $m = is_array($d) && is_string($d['error']['message'] ?? null) ? ': ' . mb_substr($d['error']['message'], 0, 200) : '.';
            throw new \RuntimeException('Google hat keine Hörprobe geliefert (HTTP ' . $code . ')' . $m);
        }
        if (!is_dir($ordner)) mkdir($ordner, 0700, true);
        foreach (array_slice(glob($ordner . '/*.mp3') ?: [], 0, max(0, count(glob($ordner . '/*.mp3') ?: []) - 99)) as $alt) @unlink($alt);   // höchstens 100 Proben
        Anlage::atomar($datei, $mp3, 0600);
        return $mp3;
    }

    /** @return array{0:int,1:string} */
    private static function senden(array $kopf, string $koerper): array {
        $c = curl_init(self::URL);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_HTTPHEADER => $kopf, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Praxisherz-Telefon/1']);
        $roh = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $fehler = curl_error($c);
        curl_close($c);
        if ($roh === false) throw new \RuntimeException('Google nicht erreichbar: ' . mb_substr($fehler, 0, 150));
        return [$code, (string)$roh];
    }
}
