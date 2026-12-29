<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Fehler;

/**
 * Dateien an Beiträgen: Vorlagen (JSON) und, wenn der Herausgeber es einschaltet, Bilder und PDF.
 * Bis zum Senden ist nichts gespeichert: Muss die Seite noch einmal fragen, trägt sie die Dateien wie den Text im Formular mit.
 * Danach liegen sie in forum.sqlite; Löschen, Sicherung und Fristen gelten damit wie für die Texte.
 */
final class Dateien {
    /** Was in Beiträgen erlaubt ist (Verwaltung → Forum) */
    public const ERLAUBT = ['aus' => 'keine', 'vorlagen' => 'Vorlagen (JSON)', 'alle' => 'Vorlagen, Bilder und PDF'];
    public const VORGABE = 'vorlagen';
    /** Passt zu den üblichen Grenzen eines Webspace (Datei 2 MB, Formular 8 MB), auch wenn die Dateien nach einer Rückfrage als Text zurückkommen */
    public const JE_BEITRAG = 3, MAX = 2_000_000, ZUSAMMEN = 4_500_000, GESAMT = 150_000_000, PIXEL = 12_500_000;
    /** Endung => [Art der Ausgabe, Anzeige] */
    private const ARTEN = ['json' => ['application/json', 'JSON'], 'png' => ['image/png', 'Bild'], 'jpg' => ['image/jpeg', 'Bild'], 'pdf' => ['application/pdf', 'PDF']];
    private const VORLAGEN = ['praxisherz-fragebogen' => 'Fragebogen', 'praxisherz-score' => 'Score', 'praxisherz-signatur-vorlagen' => 'Signatur-Vorlage', 'praxisherz-sono-profil' => 'Sono-Geräteprofil'];
    /** Beispielnummer in den mitgelieferten Bögen */
    private const BEISPIEL = '0160123456789';

    public function __construct(private Daten $d) {}

    /** Einstellung des Herausgebers; Unbekanntes gilt als Vorgabe */
    public static function erlaubt(array $forum): string { return isset(self::ERLAUBT[$x = $forum['dateien'] ?? self::VORGABE]) ? $x : self::VORGABE; }

    /** @return list<string> */
    public static function endungen(string $erlaubt): array { return ['aus' => [], 'vorlagen' => ['json'], 'alle' => ['json', 'png', 'jpg', 'jpeg', 'pdf']][$erlaubt]; }

    // ---- Aus der Anfrage

    /** @var ?array{0:list<array{name:string,inhalt:string}>,1:string} */
    private static ?array $anfrage = null;

    /**
     * Neue und mitgetragene Dateien dieser Anfrage, noch ungeprüft, und die Meldung zu Dateien, die nicht angekommen sind.
     * @return array{0:list<array{name:string,inhalt:string}>,1:string}
     */
    public static function anfrage(): array { return self::$anfrage ??= self::lesen(); }

    private static function lesen(): array {
        $da = [];
        $fehler = [];
        $namen = is_array($_POST['mitname'] ?? null) ? $_POST['mitname'] : [];
        foreach ($namen as $i => $name) {
            $roh = $_POST['mitinhalt'][$i] ?? null;
            if (!is_string($name) || !is_string($roh) || ($_POST['mitan'][$i] ?? '') !== '1') continue;
            $inhalt = base64_decode($roh, true);
            if ($inhalt === false || $inhalt === '') $fehler[] = 'Eine Datei ist nicht vollständig angekommen. Bitte wählen Sie sie noch einmal aus.';
            else $da[] = ['name' => self::name($name), 'inhalt' => $inhalt];
        }
        $f = $_FILES['dateien'] ?? null;
        foreach (is_array($f['error'] ?? null) ? $f['error'] : [] as $i => $e) {
            if ($e === UPLOAD_ERR_NO_FILE) continue;
            $name = self::name(is_string($f['name'][$i] ?? null) ? $f['name'][$i] : '');
            $pfad = $f['tmp_name'][$i] ?? '';
            if ($e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE || ($e === UPLOAD_ERR_OK && $f['size'][$i] > self::MAX)) $fehler[] = '„' . $name . '“ ist zu groß. Erlaubt sind 2 MB je Datei.';
            elseif ($e !== UPLOAD_ERR_OK || !is_string($pfad) || !is_uploaded_file($pfad)) $fehler[] = '„' . $name . '“ ist nicht angekommen. Bitte wählen Sie die Datei noch einmal aus.';
            else $da[] = ['name' => $name, 'inhalt' => (string)file_get_contents($pfad)];
        }
        // Zweimal dieselbe Datei gewählt ist einmal gemeint
        $einmal = [];
        foreach ($da as $x) $einmal[$x['name'] . "\0" . hash('sha256', $x['inhalt'])] = $x;
        return [array_values($einmal), implode(' ', array_unique($fehler))];
    }

    /** Dateiname ohne Pfad und ohne Zeichen, die in Kopfzeilen oder auf dem PC stören */
    public static function name(string $s): string {
        $s = Text::zeile((string)preg_replace('~^.*[/\\\\]~su', '', mb_scrub($s, 'UTF-8')));
        $s = trim((string)preg_replace(['/[^\p{L}\p{N} ._()+-]+/u', '/\.{2,}/', '/ {2,}/'], ['-', '.', ' '], $s), ' .-');
        $punkt = strrpos($s, '.');
        [$vorn, $endung] = $punkt === false ? [$s, ''] : [substr($s, 0, $punkt), strtolower(substr($s, $punkt + 1))];
        return (rtrim(mb_substr($vorn, 0, 80), ' .') ?: 'Datei') . ($endung !== '' ? '.' . mb_substr($endung, 0, 10) : '');
    }

    // ---- Prüfen

    /**
     * Prüfen und fürs Speichern vorbereiten. Bilder werden neu gezeichnet: So bleiben weder Aufnahmeort noch versteckte Inhalte darin.
     * @param list<array{name:string,inhalt:string}> $dateien
     * @return list<array{name:string,art:string,inhalt:string,pruef:string,texte:list<string>}>
     */
    public static function pruefen(array $dateien, string $erlaubt, int $schon = 0): array {
        if (!$dateien) return [];
        if ($erlaubt === 'aus') throw new Fehler('Dateien sind im Forum ausgeschaltet.');
        if (count($dateien) + $schon > self::JE_BEITRAG) throw new Fehler('Höchstens ' . self::JE_BEITRAG . ' Dateien je Beitrag.');
        if (array_sum(array_map(static fn(array $x): int => strlen($x['inhalt']), $dateien)) > self::ZUSAMMEN) throw new Fehler('Die Dateien sind zusammen zu groß. Erlaubt sind 4,5 MB.');
        $aus = [];
        foreach ($dateien as ['name' => $name, 'inhalt' => $roh]) {
            $endung = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($endung, self::endungen($erlaubt), true)) throw new Fehler('„' . $name . '“ geht nicht. Erlaubt ' . ($erlaubt === 'alle' ? 'sind JSON, PNG, JPG und PDF.' : 'sind Vorlagen mit der Endung .json.'));
            if (strlen($roh) > self::MAX) throw new Fehler('„' . $name . '“ ist zu groß. Erlaubt sind 2 MB je Datei.');
            $art = $endung === 'jpeg' ? 'jpg' : $endung;
            $texte = [];
            $inhalt = match ($art) { 'json' => self::json($name, $roh, $texte), 'pdf' => self::pdf($name, $roh), default => self::bild($name, $roh, $art) };
            $aus[] = ['name' => pathinfo($name, PATHINFO_FILENAME) . '.' . $art, 'art' => $art, 'inhalt' => $inhalt, 'pruef' => hash('sha256', $roh), 'texte' => $texte];
        }
        return $aus;
    }

    /** @param list<string> $texte alle Texte darin, für die Suche nach Patientendaten */
    private static function json(string $name, string $roh, array &$texte): string {
        if (str_starts_with($roh, "\xEF\xBB\xBF")) $roh = substr($roh, 3);
        $d = json_decode($roh, true, 64);
        if (!is_array($d) || $d === []) throw new Fehler('„' . $name . '“ ist keine gültige JSON-Datei. Bitte die Vorlage in Praxisherz neu herunterladen.');
        $sammeln = static function (array $x) use (&$sammeln, &$texte): void {
            // Getrennte Namensfelder sucht Text::funde nicht zusammen
            $namen = array_change_key_case(array_filter($x, 'is_string'));
            if (trim($namen['nachname'] ?? '') !== '' && trim($namen['vorname'] ?? '') !== '') $texte[] = 'Patient ' . trim($namen['nachname']);
            // Schlüssel und Wert in einer Zeile: „geburtsdatum: 03.04.1951“ erkennt die Suche nur zusammen
            foreach ($x as $k => $v) {
                $vor = is_string($k) ? $k . ': ' : '';
                if (is_array($v)) { if ($vor !== '') $texte[] = $vor; $sammeln($v); }
                elseif (is_string($v) || is_int($v)) $texte[] = $vor . $v;
            }
        };
        $sammeln($d);
        return $roh;
    }

    private static function pdf(string $name, string $roh): string {
        if (!str_starts_with($roh, '%PDF-') || !str_contains(substr($roh, -2048), '%%EOF')) throw new Fehler('„' . $name . '“ ist keine gültige PDF-Datei.');
        return $roh;
    }

    private static function bild(string $name, string $roh, string $art): string {
        if (!function_exists('imagecreatefromstring')) throw new Fehler('Bilder kann das Forum gerade nicht annehmen. Bitte beschreiben Sie, was zu sehen ist.');
        $m = @getimagesizefromstring($roh);
        if (!$m || $m[2] !== ($art === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG)) throw new Fehler('„' . $name . '“ ist kein gültiges Bild (PNG oder JPG).');
        if ($m[0] * $m[1] > self::PIXEL) throw new Fehler('„' . $name . '“ hat zu viele Bildpunkte. Bitte verkleinern oder nur den Ausschnitt schicken.');
        $b = @imagecreatefromstring($roh);
        if (!$b) throw new Fehler('„' . $name . '“ ist kein gültiges Bild (PNG oder JPG).');
        $lage = $art === 'jpg' ? self::ausrichtung($roh) : 1;
        if ($art === 'png') { imagealphablending($b, false); imagesavealpha($b, true); }
        ob_start();
        $ok = $art === 'png' ? imagepng($b, null, 6) : imagejpeg($b, null, 88);
        $neu = (string)ob_get_clean();
        if (!$ok || $neu === '' || strlen($neu) > 2 * self::MAX) throw new Fehler('„' . $name . '“ ließ sich nicht verarbeiten. Bitte verkleinern oder nur den Ausschnitt schicken.');
        // Einzige Angabe, die bleibt: wie herum das Handy gehalten wurde (EXIF, nur „Orientation“)
        if ($lage > 1) $neu = "\xFF\xD8\xFF\xE1\x00\x22Exif\0\0II*\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0" . chr($lage) . "\0\0\0\0\0\0\0" . substr($neu, 2);
        return $neu;
    }

    private static function ausrichtung(string $jpg): int {
        if (!function_exists('exif_read_data')) return 1;
        $h = fopen('php://memory', 'w+b');
        fwrite($h, $jpg);
        rewind($h);
        $x = @exif_read_data($h);
        fclose($h);
        $o = (int)($x['Orientation'] ?? 1);
        return $o >= 1 && $o <= 8 ? $o : 1;
    }

    /** Lassen sich diese Dateien im Formular mittragen, ohne dass es für den Webspace zu groß wird? */
    public static function tragbar(array $dateien): bool {
        return count($dateien) <= self::JE_BEITRAG && array_sum(array_map(static fn(array $x): int => strlen($x['inhalt']), $dateien)) <= self::ZUSAMMEN;
    }

    /** Was in Dateien und Dateinamen nach Patientendaten aussieht, je Datei ein Satz. In Bilder und PDF sieht das Forum nicht hinein. @return list<string> */
    public static function funde(array $geprueft): array {
        $aus = [];
        foreach ($geprueft as $x) {
            $funde = Text::funde(strtr(pathinfo($x['name'], PATHINFO_FILENAME), ['_' => ' ', '-' => ' ']));
            $stueck = '';
            // In Stücken: Ein einziger sehr langer Text brächte die Suche an ihre Grenze, und sie fände still nichts
            foreach ([...$x['texte'], null] as $t) {
                if ($t !== null && strlen($stueck) + strlen($t) < 20000) { $stueck .= $t . "\n"; continue; }
                foreach (strlen($stueck) > 40000 ? mb_str_split($stueck, 10000) : [$stueck] as $teil) array_push($funde, ...Text::funde(str_replace(self::BEISPIEL, ' ', $teil)));
                $stueck = $t . "\n";
            }
            if (count($funde = array_values(array_unique($funde))) > 0) $aus[] = '„' . $x['name'] . '“ sieht nach ' . Text::reihe($funde) . ' aus.';
        }
        return $aus;
    }

    /** Dateien, in die das Forum nicht hineinsehen kann */
    public static function ungesehen(array $geprueft): bool { return (bool)array_filter($geprueft, static fn(array $x): bool => $x['art'] !== 'json'); }

    // ---- Speichern und Lesen

    /** Aufruf in der Transaktion des Beitrags. */
    public function anhaengen(array $wer, int $beitrag, array $geprueft): void {
        if (!$geprueft) return;
        if ($this->d->zahl('SELECT COUNT(*) FROM dateien WHERE beitrag=?', $beitrag) + count($geprueft) > self::JE_BEITRAG) throw new Fehler('Höchstens ' . self::JE_BEITRAG . ' Dateien je Beitrag.');
        if ($this->d->zahl('SELECT COALESCE(SUM(groesse),0) FROM dateien') + array_sum(array_map(static fn(array $x): int => strlen($x['inhalt']), $geprueft)) > self::GESAMT)
            throw new Fehler('Der Platz für Dateien ist voll. Bitte senden Sie den Beitrag ohne Datei und sagen Sie dem Herausgeber Bescheid.');
        foreach ($geprueft as $x) {
            if (!$this->d->versuch('datei:' . $wer['id'], 20, 86400) || !$this->d->versuch('datei:p' . $wer['praxis'], 40, 86400)) throw new Fehler('Heute sind keine weiteren Dateien möglich. Bitte morgen wieder oder ohne Datei senden.');
            $this->d->dateiAnlegen($beitrag, $x['name'], $x['art'], $x['art'] === 'json' ? self::vorlage($x['inhalt']) : '', $x['pruef'], $x['inhalt']);
        }
    }

    private static function vorlage(string $json): string {
        $f = json_decode($json, true, 64)['format'] ?? '';
        return is_string($f) ? self::VORLAGEN[$f] ?? '' : '';
    }

    /** Hängen an diesem Beitrag genau diese Dateien? (Doppelt gesendet) */
    public function gleich(int $beitrag, array $geprueft): bool {
        $da = array_column($this->d->alle('SELECT pruef FROM dateien WHERE beitrag=?', $beitrag), 'pruef');
        $neu = array_column($geprueft, 'pruef');
        sort($da);
        sort($neu);
        return $da === $neu;
    }

    /** Dateien ohne Inhalt, je Beitrag. @param list<int> $beitraege @return array<int,list<array>> */
    public function zu(array $beitraege): array {
        $aus = [];
        if ($beitraege) foreach ($this->d->alle('SELECT id, beitrag, name, art, vorlage, groesse FROM dateien WHERE beitrag IN (' . implode(',', array_fill(0, count($beitraege), '?')) . ') ORDER BY id', ...$beitraege) as $x) $aus[(int)$x['beitrag']][] = $x;
        return $aus;
    }

    /** Eine Datei samt Inhalt, solange ihr Beitrag sichtbar ist */
    public function eins(int $id): ?array { return $this->d->eins("SELECT d.* FROM dateien d JOIN beitraege b ON b.id=d.beitrag WHERE d.id=? AND b.weg=''", $id); }

    /** @param list<int> $ids nur solche, die wirklich an diesem Beitrag hängen */
    public function weg(int $beitrag, array $ids): int {
        $n = 0;
        foreach ($ids as $id) $n += $this->d->tun('DELETE FROM dateien WHERE id=? AND beitrag=?', $id, $beitrag);
        return $n;
    }

    /** Fertige Antwort: Bilder öffnen sich im Browser, alles andere wird nur heruntergeladen. */
    public static function ausgeben(array $x): void {
        [$art] = self::ARTEN[$x['art']];
        header('Content-Type: ' . $art);
        header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox");
        $ascii = (string)preg_replace('/[^A-Za-z0-9 ._()+-]/', '_', strtr($x['name'], ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']));
        header('Content-Disposition: ' . (self::istBild($x) ? 'inline' : 'attachment') . '; filename="' . $ascii . "\"; filename*=UTF-8''" . rawurlencode($x['name']));
        header('Content-Length: ' . strlen($x['inhalt']));
        echo $x['inhalt'];
    }

    public static function istBild(array $x): bool { return $x['art'] === 'png' || $x['art'] === 'jpg'; }

    /** „Fragebogen, 12 KB“ */
    public static function anzeige(array $x): string {
        $g = (int)$x['groesse'];
        return ($x['vorlage'] !== '' ? $x['vorlage'] : self::ARTEN[$x['art']][1]) . ', ' . ($g < 1_000_000 ? max(1, (int)round($g / 1000)) . ' KB' : number_format($g / 1_000_000, 1, ',', '') . ' MB');
    }
}
