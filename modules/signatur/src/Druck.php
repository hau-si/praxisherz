<?php
declare(strict_types=1);

namespace PraxisherzSignatur;

/**
 * Drucken vor und nach der Unterschrift am Praxisdrucker (Einrichtung → Drucker, Zuordnung „Praxisdrucker“).
 * Vorher: das eingesetzte Dokument zum Mitlesen, sofort beim Klick. Danach: das unterschriebene PDF, von selbst
 * (Haken am Vorgang, Vorwahl in den Einstellungen) oder auf Knopfdruck. Titel der Druckaufträge ohne Patientendaten.
 */
final class Druck {
    /** Für Tests: fn(array $daten): string liefert das PDF des Entwurfs. */
    public static $pdfNachbau = null;

    /** Warteschlange des Praxisdruckers für diese Anfrage (die Basis nennt den des PCs); ohne Anfrage der gemerkte für alle. */
    public static function drucker(\PraxisherzModul $k): string {
        $q = (string)($k->druckerRollen()['buero'] ?? '');
        return $q !== '' ? $q : Seite::einstellung('drucker_buero');
    }

    /** Praxisdrucker für einen Vorgang: der des PCs, an dem er angelegt wurde – egal, wer den Druck anstößt (Pad-Dienst oder die Seite an einem anderen PC). */
    private static function druckerVorgang(\PraxisherzModul $k, string $platz): string {
        return $k->druckerFuer('buero', $platz) ?: Seite::einstellung('drucker_buero');
    }

    /** Bei Seitenaufrufen: Praxisdrucker für alle PCs merken, falls der Hintergrunddienst nichts anderes weiß. */
    public static function merken(\PraxisherzModul $k): void {
        $q = $k->druckerFuerAlle()['buero'];
        if ($q !== Seite::einstellung('drucker_buero')) Seite::einstellungSetzen('drucker_buero', $q);
    }

    /** Vorwahl „Danach drucken“ für neue Vorgänge (Einstellungen). */
    public static function vorwahl(): bool { return Seite::einstellung('druck_nachher') === '1'; }

    private static function senden(\PraxisherzModul $k, string $pdf, string $titel, ?string $drucker = null): string {
        $q = $drucker ?? self::drucker($k);
        if ($q === '') throw new \RuntimeException('Es ist kein Praxisdrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“).');
        if (!str_starts_with($pdf, '%PDF-')) throw new \RuntimeException('Das Dokument konnte nicht aufbereitet werden.');
        return $k->drucken($q, $pdf, $titel, ['media=A4']);
    }

    /** PDF des noch nicht unterschriebenen Dokuments (padpdf.py); $d: titel, text, patient, geburtsdatum, praxis, zweite. */
    public static function entwurfPdf(array $d): string {
        if (self::$pdfNachbau) return (string)(self::$pdfNachbau)($d);
        $ordner = Speicher::$data . '/druck';
        if (!is_dir($ordner)) @mkdir($ordner, 0700, true);
        $ziel = $ordner . '/' . bin2hex(random_bytes(8)) . '.pdf';
        $p = proc_open(['/usr/bin/python3', '-B', dirname(__DIR__) . '/lib/padpdf.py', $ziel], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) throw new \RuntimeException('Das Dokument konnte nicht aufbereitet werden.');
        fwrite($pipes[0], (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        fclose($pipes[0]); stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($p);
        $pdf = $code === 0 && is_file($ziel) ? (string)file_get_contents($ziel) : '';
        if (is_file($ziel)) @unlink($ziel);
        if ($pdf === '') throw new \RuntimeException('Das Dokument konnte nicht aufbereitet werden.');
        return $pdf;
    }

    /** Vorher, noch ohne Vorgang: das Dokument mit den Angaben des Formulars sofort drucken. */
    public static function vorher(\PraxisherzModul $k, array $in, string $kontext = ''): string {
        return self::senden($k, self::entwurfPdf(Seite::entwurf($in, $k->praxis(), $kontext)), 'Signatur Dokument');
    }

    /**
     * Knopf am Vorgang: unterschrieben = das PDF mit Unterschrift, sonst das Dokument zum Mitlesen. Ein zweiter Druck nur mit $nochmal
     * (die Seite fragt vorher nach). Liefert vor|nach.
     */
    public static function vorgang(\PraxisherzModul $k, int $id, bool $nochmal = false, ?int $jetzt = null): string {
        $v = Seite::vorgang($id);
        if (!$v) throw new \InvalidArgumentException('Vorgang nicht gefunden.');
        $nach = in_array($v['status'], ['unterschrieben', 'uebertragen'], true);
        $spalte = $nach ? 'gedruckt_nach' : 'gedruckt_vor';
        if ((int)$v[$spalte] > 0 && !$nochmal) throw new \InvalidArgumentException('Dieses Dokument wurde schon gedruckt.');
        if ($nach) {
            $pfad = Seite::pdfPfad($id);
            if ($pfad === null) throw new \InvalidArgumentException('Das unterschriebene PDF liegt nicht (mehr) vor.');
            self::senden($k, (string)file_get_contents($pfad), 'Signatur unterschrieben');
        } else {
            $praxis = json_decode((string)$v['praxis'], true);
            self::senden($k, self::entwurfPdf(['titel' => $v['titel'], 'text' => $v['text'], 'patient' => $v['patient'], 'geburtsdatum' => $v['geburtsdatum'],
                'praxis' => is_array($praxis) ? $praxis : [], 'zweite' => (string)($v['zweite'] ?? '')]), 'Signatur Dokument');
        }
        // Vorher gedruckt ⇒ danach nicht von selbst noch einmal (Wunsch des Nutzers); der Knopf am Vorgang druckt das unterschriebene Exemplar auf Wunsch.
        Speicher::pdo()->prepare("UPDATE vorgaenge SET $spalte=?" . ($nach ? '' : ', druck_nachher=0') . ' WHERE id=?')->execute([$jetzt ?? time(), $id]);
        return $nach ? 'nach' : 'vor';
    }

    /** Schalter „Danach drucken“ an einem offenen Vorgang umstellen. */
    public static function danachSetzen(int $id, bool $an): void {
        Speicher::pdo()->prepare("UPDATE vorgaenge SET druck_nachher=? WHERE id=? AND status IN ('wartet','am_pad','fehler')")->execute([$an ? 1 : 0, $id]);
    }

    /** Unterschriebene Vorgänge mit „Danach drucken“, die noch nicht gedruckt sind. */
    public static function offen(): int {
        return (int)Speicher::pdo()->query("SELECT COUNT(*) FROM vorgaenge WHERE druck_nachher=1 AND gedruckt_nach=0 AND status IN ('unterschrieben','uebertragen')")->fetchColumn();
    }

    /**
     * Druckt jedes fällige unterschriebene PDF genau einmal (Seitenaufruf und Pad-Dienst rufen das; wer zuerst kommt, druckt).
     * Gedruckt wird am Praxisdrucker des PCs, an dem der Vorgang angelegt wurde. Ein Fehlschlag steht am Vorgang (gedruckt_nach = −1, Meldung ohne Patientendaten); von selbst wird nicht wiederholt.
     */
    public static function lauf(\PraxisherzModul $k, ?int $jetzt = null): array {
        $jetzt ??= time();
        $pdo = Speicher::pdo();
        $aus = [];
        foreach ($pdo->query("SELECT id, unterschrieben, platz FROM vorgaenge WHERE druck_nachher=1 AND gedruckt_nach=0 AND status IN ('unterschrieben','uebertragen') ORDER BY id LIMIT 10")->fetchAll() as $z) {
            $id = (int)$z['id'];
            $pfad = Seite::pdfPfad($id);
            if ($pfad === null) {
                // Das PDF entsteht gleich nach der Unterschrift; fehlt es nach zehn Minuten noch, wird nicht weiter gewartet.
                if ((int)$z['unterschrieben'] < $jetzt - 600) $pdo->prepare("UPDATE vorgaenge SET gedruckt_nach=-1 WHERE id=? AND gedruckt_nach=0")->execute([$id]);
                continue;
            }
            $st = $pdo->prepare('UPDATE vorgaenge SET gedruckt_nach=? WHERE id=? AND gedruckt_nach=0');
            $st->execute([$jetzt, $id]);
            if ($st->rowCount() !== 1) continue;
            try {
                self::senden($k, (string)file_get_contents($pfad), 'Signatur unterschrieben', self::druckerVorgang($k, (string)$z['platz']));
                $aus[] = "Vorgang $id: gedruckt.";
            } catch (\Throwable $e) {
                $pdo->prepare('UPDATE vorgaenge SET gedruckt_nach=-1, meldung=? WHERE id=?')->execute([mb_substr('Druck nach der Unterschrift fehlgeschlagen: ' . $e->getMessage(), 0, 300), $id]);
                $aus[] = "Vorgang $id: Druck fehlgeschlagen.";
            }
        }
        return $aus;
    }
}
