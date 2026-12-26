<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Einrichtung im Browser für Webspace ohne SSH (sonst: php einrichten.php).
 *
 * Die Seite /einrichten gibt es nur, solange per FTP die Datei daten/einrichtung.txt mit einem selbst gewählten Einrichtungscode
 * (mindestens 12 Zeichen) abgelegt ist. Damit kann nur einrichten, wer Dateien auf den Webspace legen darf. Nach der Einrichtung
 * wird die Datei gelöscht, nach 10 falschen Codes ebenfalls. Erneut einrichten (Passwort, Token ändern): Datei neu ablegen;
 * das Schlüsselpaar zum Signieren bleibt dabei immer erhalten.
 */
final class Einrichtung {
    public const DATEI = 'einrichtung.txt';
    public const ERWEITERUNGEN = ['sodium', 'pdo_sqlite', 'curl', 'mbstring'];

    public function __construct(private string $daten) {}

    /** Der abgelegte Einrichtungscode oder null (dann gibt es die Seite nicht). */
    public function code(): ?string {
        $datei = $this->daten . '/' . self::DATEI;
        if (!is_file($datei) || is_link($datei) || filesize($datei) > 1024) return null;
        $roh = (string)file_get_contents($datei);
        // Windows-Editoren speichern je nach Version mit unsichtbarer Kennung am Anfang (BOM) oder als UTF-16; beides würde nie zur Eingabe passen.
        if (str_starts_with($roh, "\xFF\xFE") || str_starts_with($roh, "\xFE\xFF")) $roh = (string)mb_convert_encoding($roh, 'UTF-8', 'UTF-16');
        elseif (!mb_check_encoding($roh, 'UTF-8')) $roh = (string)mb_convert_encoding($roh, 'UTF-8', 'Windows-1252');
        return self::normal($roh);
    }

    /** Code für den Vergleich: ohne BOM, ohne unsichtbare Zeichen und Leerraum am Rand (auch geschützte Leerzeichen). */
    public static function normal(string $s): string {
        return (string)preg_replace('/^[\s\x{FEFF}\x{200B}\x{00A0}]+|[\s\x{FEFF}\x{200B}\x{00A0}]+$/u', '', $s);
    }

    /**
     * Einstellungen prüfen und daten/config.php schreiben. $alt: bisherige Einstellungen (leer bei der ersten Einrichtung).
     * Leere Felder für Passwort und Token lassen den bisherigen Wert stehen. Liefert die neuen Einstellungen.
     */
    public function speichern(array $alt, string $passwort, string $repo, string $token, string $adresse, ?string $zahlung = null): array {
        $fehlt = array_filter(self::ERWEITERUNGEN, static fn($e) => !extension_loaded($e));
        if ($fehlt) throw new Fehler('Diese PHP-Erweiterungen fehlen: ' . implode(', ', $fehlt) . '. Bitte im Kundenmenü des Webspace einschalten.');
        $config = $alt;
        if (!isset($config['signierschluessel'])) {
            $config['signierschluessel'] = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
            $config['salz'] = bin2hex(random_bytes(16));
        }
        if ($passwort !== '' || !isset($config['passwort_hash'])) {
            if (mb_strlen($passwort) < 12) throw new Fehler('Das Passwort für die Verwaltung braucht mindestens 12 Zeichen.');
            $config['passwort_hash'] = password_hash($passwort, PASSWORD_DEFAULT);
        }
        // Leeres Feld: bisherige Quelle unverändert lassen (beim ersten Einrichten das Repository des Herausgebers).
        if ($repo !== '' || !isset($config['quelle'])) {
            if ($repo === '') $repo = 'hau-si/praxisherz';
            if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#D', $repo)) throw new Fehler('Repository ungültig (Form: besitzer/name).');
            $config['quelle'] = 'github:' . $repo;
        }
        if ($token !== '') {
            if (!preg_match('/^[A-Za-z0-9_]{20,255}$/D', $token)) throw new Fehler('Der GitHub-Token sieht nicht richtig aus (nur Buchstaben, Ziffern und Unterstrich).');
            $config['github_token'] = $token;
        }
        $config['github_token'] ??= '';
        if ($adresse !== '') {
            if (!preg_match('#^https://[A-Za-z0-9.-]+(/[A-Za-z0-9._/-]*)?$#D', $adresse)) throw new Fehler('Adresse ungültig (muss mit https:// beginnen).');
            $config['adresse'] = rtrim($adresse, '/');
        }
        // Bezahlung: '' = aus, 'test' = nachgestellter Zahlungsdienst zum Ausprobieren (bucht kein Geld). Ein echter Zahlungsdienst folgt (docs/ABO.md).
        if ($zahlung !== null) {
            if (!in_array($zahlung, ['', 'test', 'stripe'], true) || ($zahlung === 'stripe' && empty($config['stripe_geheim']))) throw new Fehler('Unbekannte Einstellung für die Bezahlung.');
            $config['zahlung'] = $zahlung;
        }
        return $this->schreiben($config);
    }

    /**
     * Einzelne Einstellungen der Verwaltung setzen (Bezahlung, Stripe-Schlüssel, Webhook-Geheimnis, Umsatzsteuer, Zwei-Faktor-Geheimnis,
     * SMS-Zugang und Handynummer für Anmeldecodes, Prüfwerte der Wiederherstellungscodes).
     * null als Wert entfernt den Eintrag. Andere Schlüssel sind nicht erlaubt.
     */
    public function setzen(array $config, array $werte): array {
        foreach ($werte as $k => $v) {
            if (!in_array($k, ['zahlung', 'stripe_geheim', 'stripe_webhook', 'steuer', 'totp', 'sms_schluessel', 'sms_absender', 'sms_nummer', 'wiederherstellung'], true)) throw new Fehler('Unbekannte Einstellung.');
            if ($k === 'zahlung' && !in_array($v, ['', 'test', 'stripe'], true)) throw new Fehler('Unbekannte Einstellung für die Bezahlung.');
            if ($k === 'sms_nummer' && $v !== null && !preg_match('/^\+[1-9][0-9]{7,14}$/D', (string)$v)) throw new Fehler('Handynummer ungültig.');
            if ($k === 'wiederherstellung' && $v !== null && (!is_array($v) || count($v) > 20 || array_filter($v, fn($w) => !is_string($w) || !preg_match('/^[0-9a-f]{64}$/D', $w)))) throw new Fehler('Wiederherstellungscodes ungültig.');
            if ($v === null) unset($config[$k]);
            else $config[$k] = $v;
        }
        return $this->schreiben($config);
    }

    private function schreiben(array $config): array {
        if (!is_dir($this->daten) && !mkdir($this->daten, 0700, true)) throw new Fehler('Der Ordner „daten“ lässt sich nicht anlegen.');
        $datei = $this->daten . '/config.php';
        $tmp = $datei . '.neu';
        if (file_put_contents($tmp, "<?php\n// Praxisherz-Lizenzserver: Einstellungen. GEHEIM – nie weitergeben, nie ins Repository.\nreturn " . var_export($config, true) . ";\n") === false
            || !chmod($tmp, 0600) || !rename($tmp, $datei)) {
            @unlink($tmp);
            throw new Fehler('Die Einstellungen lassen sich nicht speichern (Schreibrechte im Ordner „daten“ prüfen).');
        }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($datei, true);
        new Lizenzen($this->daten . '/lizenzen.sqlite', base64_decode($config['signierschluessel']));
        return $config;
    }

    public static function oeffentlich(array $config): string {
        return Lizenzen::pem(sodium_crypto_sign_publickey_from_secretkey(base64_decode((string)$config['signierschluessel'])));
    }

    private static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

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
        throw new Fehler('Der Einrichtungscode stimmt nicht (Versuch ' . $n . ' von 10; danach wird die Datei gelöscht). Tipp: einen Code nur aus Buchstaben ohne Umlaute und Ziffern verwenden.');
    }

    /** Seite /einrichten ausgeben. $config: bisherige Einstellungen oder null. */
    public function ausgeben(?array $config, string $basisPfad, string $methode, string $vorschlag): void {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Frame-Options: DENY');
        header('Content-Type: text/html; charset=utf-8');
        $css = self::h(str_ends_with($basisPfad, '.php') ? rtrim(dirname($basisPfad), '/') : $basisPfad) . '/verwaltung.css';
        $kopf = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Praxisherz – Lizenzserver einrichten</title><link rel="stylesheet" href="' . $css . '"></head><body><main><h1>Lizenzserver einrichten</h1>';
        $code = (string)$this->code();
        $fehler = '';
        if (mb_strlen($code) < 12) {
            echo $kopf . '<p class="fehler" role="alert">Der Einrichtungscode in der Datei daten/' . self::DATEI . ' ist zu kurz. Bitte mindestens 12 Zeichen in die Datei schreiben und neu hochladen.</p></main></body></html>';
            return;
        }
        if ($methode === 'POST') {
            try {
                $this->codePruefen((string)($_POST['code'] ?? ''));
                if ((string)($_POST['passwort'] ?? '') !== (string)($_POST['passwort2'] ?? '')) throw new Fehler('Die beiden Passwörter stimmen nicht überein.');
                $neu = $this->speichern($config ?? [], (string)($_POST['passwort'] ?? ''), trim((string)($_POST['repo'] ?? '')), trim((string)($_POST['token'] ?? '')), trim((string)($_POST['adresse'] ?? '')),
                    isset($_POST['zahlung']) ? (string)$_POST['zahlung'] : null);
                @unlink($this->daten . '/' . self::DATEI);
                @unlink($this->daten . '/einrichtung.versuche');
                echo $kopf . '<p class="ok" role="status">Der Lizenzserver ist eingerichtet. Die Datei mit dem Einrichtungscode wurde gelöscht.</p>'
                    . '<section class="karte"><h2>Öffentlicher Schlüssel</h2><p>Diesen Text bitte vollständig kopieren und an den Entwickler geben. Er ist nicht geheim. '
                    . 'Er steht später auch in der Verwaltung unter „Verbindung“.</p><pre class="schluessel klein">' . self::h(self::oeffentlich($neu)) . '</pre>'
                    . '<p><a href="' . self::h($basisPfad . '/verwaltung') . '">Weiter zur Verwaltung</a></p></section></main></body></html>';
                return;
            } catch (Fehler $e) {
                $fehler = $e->getMessage();
            }
        }
        $erst = !isset($config['passwort_hash']);
        $wert = static fn(string $name, string $vorgabe): string => self::h(isset($_POST[$name]) ? (string)$_POST[$name] : $vorgabe);
        echo $kopf . ($fehler !== '' ? '<p class="fehler" role="alert">' . self::h($fehler) . '</p>' : '')
            . '<form method="post" action="' . self::h($basisPfad . '/einrichten') . '" class="karte schmal" autocomplete="off">'
            . ($erst ? '' : '<p>Der Lizenzserver ist bereits eingerichtet. Leere Felder bleiben unverändert; das Schlüsselpaar zum Signieren bleibt erhalten.</p>')
            . '<label>Einrichtungscode <input type="password" name="code" required autocomplete="off"><small>Der Text aus der Datei daten/' . self::DATEI . ', die Sie hochgeladen haben.</small></label>'
            . '<label>' . ($erst ? 'Passwort für die Verwaltung' : 'Neues Passwort für die Verwaltung') . ' <input type="password" name="passwort" autocomplete="new-password"' . ($erst ? ' required minlength="12"' : '') . '><small>Mindestens 12 Zeichen.</small></label>'
            . '<label>Passwort wiederholen <input type="password" name="passwort2" autocomplete="new-password"' . ($erst ? ' required' : '') . '></label>'
            . '<label>GitHub-Repository <input name="repo" value="' . $wert('repo', isset($config['quelle']) ? substr((string)$config['quelle'], 7) : 'hau-si/praxisherz') . '"></label>'
            . '<label>GitHub-Zugang (Token) <input type="password" name="token" autocomplete="off"><small>Nur Lesen. Leer lassen, solange das Repository öffentlich ist' . ($erst ? '' : ' oder der Token bleiben soll') . '.</small></label>'
            . '<label>Adresse dieses Lizenzservers <input name="adresse" value="' . $wert('adresse', (string)($config['adresse'] ?? $vorschlag)) . '"></label>'
            . '<label>Bezahlung (Abonnement) <select name="zahlung"><option value=""' . (($config['zahlung'] ?? '') === '' ? ' selected' : '') . '>aus – Schlüssel nur von Hand ausstellen</option>'
            . '<option value="test"' . (($config['zahlung'] ?? '') === 'test' ? ' selected' : '') . '>Testmodus – nachgestellte Bezahlseite, es wird kein Geld abgebucht</option>'
            . (!empty($config['stripe_geheim']) ? '<option value="stripe"' . (($config['zahlung'] ?? '') === 'stripe' ? ' selected' : '') . '>Stripe (eingerichtet in der Verwaltung)</option>' : '') . '</select>'
            . '<small>Ein echter Zahlungsdienst wird später angebunden.</small></label>'
            . '<button>Einrichten</button></form></main></body></html>';
    }
}
