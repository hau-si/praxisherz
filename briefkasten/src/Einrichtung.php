<?php
declare(strict_types=1);
namespace Praxisherz\Briefkasten;

/**
 * Einrichtung im Browser (Webspace ohne SSH), wie beim Lizenzserver: Die Seite /einrichten gibt es nur, solange per FTP oder im
 * Dateimanager die Datei daten/einrichtung.txt mit einem selbst gewählten Code (mindestens 12 Zeichen) abgelegt ist.
 * Jede Einrichtung erzeugt einen neuen Verbindungsschlüssel (der alte gilt dann nicht mehr) und zeigt ihn einmal an; er wird in
 * Praxisherz unter Fragebogen → Einstellungen eingetragen. Danach wird die Datei gelöscht, nach 10 falschen Codes ebenfalls.
 */
final class Einrichtung {
    public const DATEI = 'einrichtung.txt';
    public const ERWEITERUNGEN = ['pdo_sqlite', 'mbstring'];

    public function __construct(private string $daten) {}

    public function code(): ?string {
        $datei = $this->daten . '/' . self::DATEI;
        if (!is_file($datei) || is_link($datei) || filesize($datei) > 1024) return null;
        $roh = (string)file_get_contents($datei);
        if (str_starts_with($roh, "\xFF\xFE") || str_starts_with($roh, "\xFE\xFF")) $roh = (string)mb_convert_encoding($roh, 'UTF-8', 'UTF-16');
        elseif (!mb_check_encoding($roh, 'UTF-8')) $roh = (string)mb_convert_encoding($roh, 'UTF-8', 'Windows-1252');
        return self::normal($roh);
    }

    /** Zeigt die Subdomain auf den falschen Ordner, stünden „daten“ und „src“ im Web: Dann steht „public“ in der Adresse. */
    public static function falscherOrdner(string $basisPfad): bool { return preg_match('#/public(/|$)#', $basisPfad) === 1; }

    /** Einrichtungscode prüfen und Fehlversuche zählen, beides unter einer Dateisperre: Gleichzeitige Versuche zählen einzeln. Nach dem zehnten falschen ist die Datei weg. */
    private function codePruefen(string $eingabe): void {
        $f = fopen($this->daten . '/einrichtung.versuche', 'c+');
        if ($f === false || !flock($f, LOCK_EX)) throw new Fehler('Der Versuch lässt sich nicht vermerken. Bitte die Schreibrechte im Ordner „daten“ prüfen.');
        try {
            $code = (string)$this->code();
            if ($code !== '' && hash_equals($code, self::normal($eingabe))) return;
            $n = (int)stream_get_contents($f) + 1;
            $voll = $n >= 10 || $code === '';
            ftruncate($f, 0);
            rewind($f);
            fwrite($f, $voll ? '0' : (string)$n);
            fflush($f);
            if ($voll) @unlink($this->daten . '/' . self::DATEI);
        } finally {
            fclose($f);
        }
        if ($voll) throw new Fehler('Zu viele falsche Codes. Die Datei mit dem Einrichtungscode wurde gelöscht; bitte mit einem neuen Code erneut hochladen.');
        throw new Fehler('Der Einrichtungscode stimmt nicht (Versuch ' . $n . ' von 10).');
    }

    public static function normal(string $s): string {
        return (string)preg_replace('/^[\s\x{FEFF}\x{200B}\x{00A0}]+|[\s\x{FEFF}\x{200B}\x{00A0}]+$/u', '', $s);
    }

    /** Neuen Verbindungsschlüssel erzeugen und daten/config.php schreiben. Liefert die Einstellungen. */
    public function speichern(?array $alt): array {
        $fehlt = array_filter(self::ERWEITERUNGEN, static fn($e) => !extension_loaded($e));
        if ($fehlt) throw new Fehler('Diese PHP-Erweiterungen fehlen: ' . implode(', ', $fehlt) . '. Bitte im Kundenmenü des Webspace einschalten.');
        $config = ['geheim' => bin2hex(random_bytes(32)), 'ticket' => (string)($alt['ticket'] ?? bin2hex(random_bytes(32))), 'salz' => (string)($alt['salz'] ?? bin2hex(random_bytes(16)))];
        if (!is_dir($this->daten) && !mkdir($this->daten, 0700, true)) throw new Fehler('Der Ordner „daten“ lässt sich nicht anlegen.');
        $datei = $this->daten . '/config.php';
        foreach (glob($this->daten . '/config.*') ?: [] as $rest) if ($rest !== $datei) @unlink($rest);      // von einer abgebrochenen Einrichtung
        // Endung .php und gleich nur für den Eigentümer: Auch die Zwischendatei gibt der Webserver nie als Text heraus.
        $tmp = $this->daten . '/config.' . bin2hex(random_bytes(8)) . '.php';
        $maske = umask(0077);
        if (file_put_contents($tmp, "<?php\n// Praxisherz-Briefkasten: Einstellungen. GEHEIM – nie weitergeben, nie ins Repository.\nreturn " . var_export($config, true) . ";\n") === false
            || !chmod($tmp, 0600) || !rename($tmp, $datei)) {
            umask($maske);
            @unlink($tmp);
            throw new Fehler('Die Einstellungen lassen sich nicht speichern (Schreibrechte im Ordner „daten“ prüfen).');
        }
        umask($maske);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($datei, true);
        return $config;
    }

    private static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    public function ausgeben(?array $config, string $basisPfad, string $methode, string $adresse): void {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('Content-Type: text/html; charset=utf-8');
        $css = self::h(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad) . '/formular.css';
        $kopf = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Briefkasten einrichten</title><link rel="stylesheet" href="' . $css . '"></head><body class="verwaltung"><main><h1>Briefkasten für Fragebögen einrichten</h1>';
        if (self::falscherOrdner($basisPfad)) {
            echo $kopf . '<p class="fehler" role="alert">Die Subdomain zeigt auf den falschen Ordner. Bitte beim Webspace als Dokumentstamm den Ordner <b>briefkasten/public</b> eintragen und diese Seite danach ohne „/public“ in der Adresse öffnen. '
                . 'Vorher wird nichts eingerichtet, weil sonst Dateien des Briefkastens im Internet stehen könnten.</p></main></body></html>';
            return;
        }
        $code = (string)$this->code();
        if (mb_strlen($code) < 12) {
            echo $kopf . '<p class="fehler" role="alert">Der Einrichtungscode in der Datei daten/' . self::DATEI . ' ist zu kurz. Bitte mindestens 12 Zeichen in die Datei schreiben und neu hochladen.</p></main></body></html>';
            return;
        }
        $fehler = '';
        if ($methode === 'POST') {
            try {
                $this->codePruefen(is_string($_POST['code'] ?? null) ? $_POST['code'] : '');
                $neu = $this->speichern($config);
                @unlink($this->daten . '/' . self::DATEI);
                @unlink($this->daten . '/einrichtung.versuche');
                echo $kopf . '<p class="ok" role="status">Der Briefkasten ist eingerichtet. Die Datei mit dem Einrichtungscode wurde gelöscht.</p>'
                    . '<section class="karte"><h2>In Praxisherz eintragen</h2><p>Unter <b>Fragebogen → Einstellungen → Briefkasten</b> diese beiden Angaben eintragen. '
                    . 'Der Schlüssel ist geheim und wird nur jetzt angezeigt.</p><p>Adresse:</p><pre class="schluessel">' . self::h($adresse) . '</pre>'
                    . '<p>Verbindungsschlüssel:</p><pre class="schluessel">' . self::h($neu['geheim']) . '</pre></section></main></body></html>';
                return;
            } catch (Fehler $e) {
                $fehler = $e->getMessage();
            }
        }
        echo $kopf . ($fehler !== '' ? '<p class="fehler" role="alert">' . self::h($fehler) . '</p>' : '')
            . '<form method="post" action="' . self::h($basisPfad . '/einrichten') . '" class="karte" autocomplete="off">'
            . ($config !== null ? '<p>Der Briefkasten ist bereits eingerichtet. Eine neue Einrichtung erzeugt einen <b>neuen Verbindungsschlüssel</b>; '
                . 'er muss danach in Praxisherz neu eingetragen werden. Bereits verschickte Links bleiben gültig.</p>' : '')
            . '<label>Einrichtungscode <input type="password" name="code" required autocomplete="off"><small>Der Text aus der Datei daten/' . self::DATEI . '.</small></label>'
            . '<button>Einrichten</button></form></main></body></html>';
    }
}
