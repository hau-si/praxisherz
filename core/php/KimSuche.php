<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * KIM-Adressen im KIM-Verzeichnis der Telematikinfrastruktur suchen, über den Konnektor der Praxis (Einrichtung → Verbindungen → KIM →
 * Konnektor). Gesucht wird im root-Dienst (core/lib/praxisherz/kim_suche.py); das Webinterface hat kein Netz und sieht keinen Zugang.
 *
 * Auftrag und Ergebnis liegen nur im Arbeitsspeicher (nur für ph-core), höchstens 5 Minuten: nie in Datenbank, Sicherung oder Protokoll.
 * Die Kennung im Dateinamen kommt aus der Sitzung; ein Ergebnis sieht nur, wer gesucht hat. Nur auf Klick oder Eingabe eines Menschen
 * aufrufen, nie im Hintergrund (Regeln des Verzeichnisdienstes für Clients).
 */
final class KimSuche {
    public static string $ordner = '/run/praxisherz/kimsuche';
    /** Sekunden: höchstens auf den Dienst warten, auf ein laufendes Suchen warten, ein Ergebnis noch zeigen. */
    public const WARTEN = 90;
    public const LAEUFT = 90;
    public const LEBEN = 300;
    private const MAX_WARTEND = 20;
    private const INSTALLER = 'Der Dienst für das KIM-Verzeichnis ist nicht eingerichtet. Bitte den Installer ausführen (Einrichtung → Server → Installer ausführen).';

    private string $kennung;

    public function __construct(string $sitzung) { $this->kennung = substr(hash('sha256', 'kim-suche|' . $sitzung), 0, 32); }

    /** Ist die Suche eingerichtet? Liest nur den Stand des Dienstes für Verbindungen. */
    public static function an(): bool {
        $s = json_decode((string)@file_get_contents(Connections::$state . '/status.json'), true);
        return is_array($s) && ($s['kim_suche'] ?? false) === true;
    }

    private function datei(string $art, string $nummer): string { return self::$ordner . '/' . $art . '-' . $this->kennung . '-' . $nummer . '.json'; }

    /**
     * Eingabe prüfen (dieselben Regeln wie frage_pruefen in kim_suche.py).
     * @return array{kim: string}|array{name: string, ort: string, plz: string}
     */
    private static function frage(array $in): array {
        $w = static fn(string $k): string => is_string($in[$k] ?? null) ? trim((string)preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $in[$k])) : '';
        if (($kim = mb_strtolower($w('kim'))) !== '') {
            if (strlen($kim) > 200 || !preg_match('/^[a-z0-9._+-]{1,64}@[a-z0-9.-]{3,60}\.kim\.telematik$/D', $kim)) throw new \InvalidArgumentException('Das ist keine vollständige KIM-Adresse.');
            return ['kim' => $kim];
        }
        $d = ['name' => mb_substr($w('name'), 0, 100), 'ort' => mb_substr($w('ort'), 0, 100), 'plz' => $w('plz')];
        if ($d['plz'] !== '' && !preg_match('/^[0-9]{2,5}$/D', $d['plz'])) throw new \InvalidArgumentException('Die Postleitzahl besteht aus 2 bis 5 Ziffern.');
        if (max(mb_strlen($d['name']), mb_strlen($d['ort'])) < 3 && strlen($d['plz']) < 5) throw new \InvalidArgumentException('Bitte mindestens 3 Zeichen eingeben.');
        return $d;
    }

    /**
     * Suche in Auftrag geben: ['name' => …, 'ort' => …, 'plz' => …] oder ['kim' => Adresse]. Liefert die Nummer für stand().
     * @throws \InvalidArgumentException Eingabe unbrauchbar (Satz für die Oberfläche)
     * @throws Problem Dienst fehlt oder ist überlastet
     */
    public function starten(array $frage): string {
        $d = self::frage($frage);
        if (!self::an()) throw new \InvalidArgumentException('Die Suche im KIM-Verzeichnis ist nicht eingerichtet (Einrichtung → Verbindungen → KIM → Konnektor).');
        if (!is_dir(self::$ordner)) throw new Problem(self::INSTALLER, 503);
        if (count(glob(self::$ordner . '/auftrag-*.json') ?: []) >= self::MAX_WARTEND) throw new Problem('Es warten noch zu viele Suchen. Bitte kurz warten und erneut versuchen.', 503);
        $nummer = bin2hex(random_bytes(16));
        $tmp = self::$ordner . '/.neu-' . bin2hex(random_bytes(8));
        $fh = @fopen($tmp, 'x');
        if (!$fh) throw new Problem(self::INSTALLER, 503);
        chmod($tmp, 0600);
        $ok = fwrite($fh, json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) !== false;
        if (!(fclose($fh) && $ok && rename($tmp, $this->datei('auftrag', $nummer)))) { @unlink($tmp); throw new Problem('Die Suche konnte nicht gestartet werden.', 500); }
        return $nummer;
    }

    /**
     * Stand einer eigenen Suche; schreibt nichts außer dem Löschen Abgelaufener.
     * @return array{stand: string, treffer: list<array{name: string, strasse: string, plz: string, ort: string, art: string, fach: string, beruf: string, kim: list<array{adresse: string, zusatz: string}>}>, mehr: bool, satz: string}
     */
    public function stand(string $nummer): array {
        $aus = static fn(string $stand, string $satz = '', array $treffer = [], bool $mehr = false): array => ['stand' => $stand, 'treffer' => $treffer, 'mehr' => $mehr, 'satz' => $satz];
        $weg = $aus('fehler', 'Das Ergebnis ist nicht mehr da. Bitte noch einmal suchen.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $nummer)) return $weg;
        $auftrag = $this->datei('auftrag', $nummer);
        $ergebnis = $this->datei('ergebnis', $nummer);
        clearstatcache();
        // Der Dienst legt die Marke „läuft“ an, bevor er den Auftrag löscht: eins von beiden ist immer da
        if (is_file($auftrag)) {
            if ((int)@filemtime($auftrag) >= time() - self::WARTEN) return $aus('wartet');
            @unlink($auftrag);
            @unlink($ergebnis);
            return $aus('fehler', self::INSTALLER);
        }
        $d = json_decode((string)@file_get_contents($ergebnis), true);
        if (!is_array($d)) return $weg;
        $alter = time() - (int)($d['zeit'] ?? 0);
        $stand = $d['stand'] ?? '';
        if ($stand === 'laeuft' && $alter < self::LAEUFT) return $aus('wartet');
        if ($alter >= self::LEBEN) { @unlink($ergebnis); return $weg; }
        if ($stand === 'laeuft') return $aus('fehler', 'Die Suche wurde unterbrochen. Bitte noch einmal suchen.');
        $satz = is_string($d['satz'] ?? null) ? $d['satz'] : '';
        if ($stand !== 'fertig') return $aus('fehler', $satz !== '' ? $satz : 'Die Suche im KIM-Verzeichnis ging nicht.');
        $treffer = [];
        foreach (is_array($d['treffer'] ?? null) ? $d['treffer'] : [] as $t) if (is_array($t) && ($t = self::treffer($t))) $treffer[] = $t;
        return $aus('fertig', $satz, $treffer, ($d['mehr'] ?? false) === true);
    }

    private static function treffer(array $t): ?array {
        $w = static fn(array $a, string $k): string => is_string($a[$k] ?? null) ? $a[$k] : '';
        $kim = [];
        foreach (is_array($t['kim'] ?? null) ? $t['kim'] : [] as $k) if (is_array($k) && $w($k, 'adresse') !== '') $kim[] = ['adresse' => $w($k, 'adresse'), 'zusatz' => $w($k, 'zusatz')];
        if (!$kim || $w($t, 'name') === '') return null;
        return ['name' => $w($t, 'name'), 'strasse' => $w($t, 'strasse'), 'plz' => $w($t, 'plz'), 'ort' => $w($t, 'ort'), 'art' => $w($t, 'art') === 'person' ? 'person' : 'einrichtung', 'fach' => $w($t, 'fach'), 'beruf' => $w($t, 'beruf'), 'kim' => $kim];
    }
}
