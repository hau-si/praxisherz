<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Kurzlebige Stände im Arbeitsspeicher (/run/praxisherz/core/fluechtig, nur für ph-core): Lebenszeichen der Agents und Karten, Zwischenspeicher
 * von 30 Sekunden. Früher standen sie in der Datenbank – bei jeder Änderung mit mehreren erzwungenen Schreibvorgängen auf die Platte.
 *
 * Nur hinein, was nach einem Neustart des Servers fehlen darf. Geht das Schreiben nicht (Ordner fehlt), liefert schreiben() false: Der Aufrufer
 * nimmt dann wieder die Datenbank.
 */
final class Fluechtig {
    private const DATEN = '/var/lib/praxisherz/core';
    private const ORT = '/run/praxisherz/core/fluechtig';
    private string $ordner;

    /** $datenordner: Ordner der Datenbank; in Tests und Vorschau liegt „fluechtig“ darin. */
    public function __construct(string $datenordner) { $this->ordner = rtrim($datenordner, '/') === self::DATEN ? self::ORT : $datenordner . '/fluechtig'; }

    private function datei(string $name): ?string { return preg_match('/^[a-z0-9][a-z0-9._-]{0,80}$/D', $name) ? $this->ordner . '/' . $name : null; }

    public function lesen(string $name): ?string {
        $f = $this->datei($name);
        $t = $f === null ? false : @file_get_contents($f);      // kein is_file davor: Jeder Zugriff prüft alle erlaubten Ordner (open_basedir)
        return $t === false ? null : $t;
    }

    public function schreiben(string $name, string $wert): bool {
        $f = $this->datei($name);
        if ($f === null || (!is_dir($this->ordner) && !@mkdir($this->ordner, 0700) && !is_dir($this->ordner))) return false;
        $neu = $f . '.' . bin2hex(random_bytes(4)) . '.neu';
        if (@file_put_contents($neu, $wert) !== strlen($wert)) { @unlink($neu); return false; }
        @chmod($neu, 0600);
        if (@rename($neu, $f)) return true;
        @unlink($neu);
        return false;
    }

    /** Alle Einträge, deren Name so beginnt, verwerfen. */
    public function verwerfen(string $anfang): void { foreach (glob($this->ordner . '/' . $anfang . '*') ?: [] as $f) @unlink($f); }

    /**
     * Lebenszeichen: Zeitpunkt, der nur für genau diesen Stand der Datenbank gilt ($stand = dort gespeicherte Zeit). Schreibt jemand dort eine neue
     * Zeit (neu angemeldet, zurückgespielt), zählt wieder die Datenbank.
     */
    public function gesehen(string $name, int $stand): int {
        $t = explode(':', (string)$this->lesen($name));
        return count($t) === 2 && (int)$t[0] === $stand ? max($stand, (int)$t[1]) : $stand;
    }

    public function sehen(string $name, int $stand, int $jetzt): bool { return $this->schreiben($name, $stand . ':' . $jetzt); }
}
