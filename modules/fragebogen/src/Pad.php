<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * QR-Code auf dem Unterschriftenpad des Moduls Signatur zeigen (Austauschordner fragebogen_signatur, docs/MODUL-SCHNITTSTELLE.md).
 * Signatur meldet in pads.json, welche Pads eingerichtet sind (nur Namen); Fragebogen legt je Anzeige eine Datei
 * pad-qr/<kennung>.json ab (Praxis, Titel, Link, QR-Matrix, Frist). Der Pad-Dienst der Signatur zeigt sie auf dem ersten freien
 * Pad und löscht sie. Keine Patientendaten im Austauschordner – der Link selbst enthält keine.
 */
final class Pad {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_signatur';
    /** So lange darf ein Auftrag auf ein freies Pad warten (Sekunden). */
    public const FRIST = 300;

    /** @return list<string> Namen der eingerichteten Pads (leer = keine bzw. Signatur nicht installiert). */
    public static function pads(): array {
        $d = json_decode((string)@file_get_contents(self::$austausch . '/pads.json'), true);
        if (!is_array($d) || !is_array($d['pads'] ?? null) || time() - (int)($d['zeit'] ?? 0) > 86400) return [];
        return array_values(array_filter(array_map(static fn($p) => is_string($p) ? mb_substr($p, 0, 60) : '', $d['pads']), static fn($p) => $p !== ''));
    }

    public static function bereit(): bool { return self::pads() !== []; }

    /** Auftrag ablegen; liefert die Kennung. */
    public static function zeigen(\PraxisherzModul $k, array $e, string $praxis, ?int $jetzt = null): string {
        if (!self::bereit()) throw new \InvalidArgumentException('Kein Unterschriftenpad eingerichtet (Signatur → Einstellungen → Unterschriftenpads).');
        $ordner = self::$austausch . '/pad-qr';
        if (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner)) throw new \RuntimeException('Der Austauschordner mit der Signatur ist nicht beschreibbar.');
        $link = Einladungen::link($k, $e);
        $matrix = array_map(static fn(array $z) => implode('', array_map(static fn($b) => $b ? '1' : '0', $z)), Qr::matrix($link));
        $kennung = bin2hex(random_bytes(8));
        $auftrag = ['format' => 'praxisherz-pad-qr', 'version' => 1, 'praxis' => mb_substr($praxis, 0, 80), 'titel' => mb_substr((string)$e['titel'], 0, 80),
            'host' => (string)parse_url($link, PHP_URL_HOST), 'bis' => ($jetzt ?? time()) + self::FRIST, 'qr' => $matrix];
        $tmp = $ordner . '/.' . $kennung . '.neu';
        if (@file_put_contents($tmp, (string)json_encode($auftrag, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) throw new \RuntimeException('Der Auftrag für das Pad ließ sich nicht ablegen.');
        @chmod($tmp, 0660);
        rename($tmp, $ordner . '/' . $kennung . '.json');
        if (isset($e['id'])) Speicher::pdo()->prepare('UPDATE einladungen SET pad = ? WHERE id = ?')->execute([$kennung, $e['id']]);
        return $kennung;
    }

    /** Stand eines Auftrags: 'wartet' (noch kein Pad frei), 'angezeigt' (steht am Pad) oder '' (vorbei). */
    public static function stand(string $kennung): string {
        if (!preg_match('/^[0-9a-f]{16}$/D', $kennung)) return '';
        $o = self::$austausch . '/pad-qr/' . $kennung;
        if (is_file($o . '.weg')) return '';
        return is_file($o . '.json') ? 'wartet' : (is_file($o . '.laeuft') ? 'angezeigt' : '');
    }

    /** „Vom Pad nehmen“: wartender Auftrag wird gelöscht, ein angezeigter bekommt die Marke <kennung>.weg (der Pad-Dienst beendet die Anzeige). */
    public static function wegnehmen(string $kennung): void {
        if (!preg_match('/^[0-9a-f]{16}$/D', $kennung)) return;
        $o = self::$austausch . '/pad-qr/' . $kennung;
        if (is_file($o . '.json')) { @unlink($o . '.json'); return; }
        if (is_file($o . '.laeuft') && @file_put_contents($o . '.weg', '1') !== false) @chmod($o . '.weg', 0660);
    }
}
