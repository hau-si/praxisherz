<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Erklärung zu Schweigepflicht und Datenschutz am Unterschriftenpad (Modul Signatur), für Personalakten und Personen der Lehrpraxis.
 * Austauschordner personal_signatur (Format in docs/MODUL-SCHNITTSTELLE.md): Personal legt auftrag/<kennung>.json ab und öffnet
 * /signatur/?personal=<kennung>; Signatur legt fertig/<kennung>.pdf + .json zurück. Wohin das PDF gehört, merkt sich nur Personal
 * (Einstellung sig_auftraege) – die Angabe kommt nie aus dem Austauschordner.
 */
final class Unterschrift {
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_signatur';
    /** So lange wartet ein Auftrag auf das unterschriebene PDF (Tage). */
    public const TAGE = 14;
    public const MAX = 50;

    public static function da(): bool { return @is_dir(self::$austausch); }

    /** @return array<string, array{ziel: string, zeit: int}> */
    private static function offene(): array {
        $d = json_decode(Speicher::einstellung('sig_auftraege', ''), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $k => $x) {
            $k = (string)$k;   // PHP macht aus einer Kennung nur aus Ziffern einen Zahlenschlüssel
            if (preg_match('/^[0-9a-f]{16}$/D', $k) && is_array($x) && is_string($x['ziel'] ?? null) && is_int($x['zeit'] ?? null)
                && preg_match('/^(ma|lehr):[1-9][0-9]{0,9}$/D', $x['ziel'])) $out[$k] = ['ziel' => $x['ziel'], 'zeit' => $x['zeit']];
        }
        return $out;
    }

    private static function merken(array $offene): void {
        Speicher::einstellen('sig_auftraege', json_encode($offene, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Auftrag anlegen. $ziel = „ma:<id>“ (Personalakte) oder „lehr:<id>“ (Lehrpraxis).
     * @return string Kennung (für den Link /signatur/?personal=<kennung>)
     */
    public static function auftrag(string $ziel, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!self::da()) throw new InvalidArgumentException('Das Modul Signatur ist nicht installiert oder noch nicht verbunden.');
        if (!preg_match('/^(ma|lehr):([1-9][0-9]{0,9})$/D', $ziel, $z)) throw new InvalidArgumentException('Unbekanntes Ziel.');
        if ($z[1] === 'ma') {
            $m = Personal::mitarbeiter((int)$z[2]);
            if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
            [$vorname, $nachname] = [(string)$m['vorname'], (string)$m['nachname']];
        } else {
            $p = Lehrpraxis::person((int)$z[2]);
            if (!$p) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            [$vorname, $nachname] = [(string)$p['vorname'], (string)$p['nachname']];
        }
        $offene = array_filter(self::offene(), static fn(array $x): bool => $x['zeit'] > $jetzt - self::TAGE * 86400);
        if (count($offene) >= self::MAX) throw new InvalidArgumentException('Zu viele offene Unterschriften. Bitte später erneut versuchen.');
        $ordner = self::$austausch . '/auftrag';
        if (!@is_dir($ordner) && !@mkdir($ordner, 0770) && !@is_dir($ordner)) throw new \RuntimeException('Austauschordner nicht beschreibbar.');
        @chmod($ordner, 0770);
        $k = bin2hex(random_bytes(8));
        $inhalt = json_encode(['format' => 1, 'kennung' => $k, 'name' => trim($vorname . ' ' . $nachname), 'vorname' => $vorname, 'nachname' => $nachname, 'zeit' => $jetzt],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $tmp = "$ordner/.$k." . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        chmod($tmp, 0660);
        if (!rename($tmp, "$ordner/$k.json")) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        $offene[$k] = ['ziel' => $ziel, 'zeit' => $jetzt];
        self::merken($offene);
        return $k;
    }

    /** Wartet für dieses Ziel eine Unterschrift? */
    public static function wartet(string $ziel): bool {
        foreach (self::offene() as $x) if ($x['ziel'] === $ziel && $x['zeit'] > time() - self::TAGE * 86400) return true;
        return false;
    }

    /**
     * Unterschriebene PDFs übernehmen (Seitenaufruf, Haken „erinnern“). Unbekannte Kennungen werden verworfen.
     * @return int Zahl der abgelegten Dokumente
     */
    public static function einsammeln(?int $jetzt = null): int {
        $jetzt ??= time();
        if (!self::da()) return 0;
        $offene = self::offene();
        $n = 0;
        foreach (glob(self::$austausch . '/fertig/*.json') ?: [] as $datei) {
            $k = basename($datei, '.json');
            $pdfDatei = dirname($datei) . '/' . $k . '.pdf';
            $ok = preg_match('/^[0-9a-f]{16}$/D', $k) && !is_link($datei) && filesize($datei) <= 4096 && isset($offene[$k]);
            $d = $ok ? json_decode((string)file_get_contents($datei), true) : null;
            $pdf = $ok && @is_file($pdfDatei) && !is_link($pdfDatei) && filesize($pdfDatei) <= Dokumente::MAX ? (string)file_get_contents($pdfDatei) : '';
            @unlink($datei);
            @unlink($pdfDatei);
            if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['kennung'] ?? '') !== $k || $pdf === '') continue;
            $titel = is_string($d['titel'] ?? null) && trim($d['titel']) !== '' ? mb_substr(trim($d['titel']), 0, 80) : 'Erklärung';
            $titel .= ' (unterschrieben ' . date('d.m.Y', is_int($d['zeit'] ?? null) ? $d['zeit'] : $jetzt) . ')';
            $wer = ['login' => 'signatur', 'name' => 'Unterschriftenpad'];
            [$art, $id] = explode(':', $offene[$k]['ziel']);
            try {
                if ($art === 'ma') Dokumente::speichern((int)$id, 'erklaerung', $titel, $pdf, $wer);
                else Lehrpraxis::dokumentSpeichern((int)$id, 'datenschutz', $titel, $pdf, $wer);
                $n++;
            } catch (InvalidArgumentException) {
                // Akte gelöscht oder voll: das PDF bleibt in der Signatur abrufbar.
            }
            unset($offene[$k]);
        }
        $offene = array_filter($offene, static fn(array $x): bool => $x['zeit'] > $jetzt - self::TAGE * 86400);
        if ($offene !== self::offene()) self::merken($offene);
        return $n;
    }
}
