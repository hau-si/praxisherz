<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Zusatzinhalte: Scores und Bögen, deren Wortlaut anderen gehört. Sie liegen nicht im Repository, sondern kommen nach der Freischaltung vom Lizenzserver (docs/LIZENZ.md).
 * Die Basis legt sie nur lesbar unter $ordner ab: scores/<name>.json und muster/<name>.json, je mit Unterschrift (<datei>.sig, Ed25519). Ohne gültige Unterschrift gilt keine Datei.
 */
final class Zusatz {
    public static string $ordner = '/var/lib/praxisherz/lizenz/zusatz/fragebogen';
    /** Scores aus einer früheren Modulversion, die sie noch mitbrachte: legt die Basis beim Update ab (module.bestand_sichern), ohne Unterschrift */
    public static string $bestand = '/var/lib/praxisherz/lizenz/zusatz-bestand/fragebogen';
    /** Öffentliche Schlüssel (Base64), gleich Pakete::$schluessel im Modul Auswertung und installer/lizenz/keys (Test). @var list<string> */
    public static array $schluessel = ['nz+VX9FDVY/W9lRBosiFEICTpytlOzVgYFwkA8zBlk0='];
    private const MAX = 512 * 1024;

    /** Geladene Scores; gelesen und geprüft wird erst beim Anlegen (lesen). @return array<string, string> Name => Datei */
    public static function scores(): array { return self::liste(self::$ordner); }

    /** Aufgehobene Scores der früheren Version. @return array<string, string> Name => Datei */
    public static function bestand(): array { return self::liste(self::$bestand); }

    /** @return array<string, string> */
    private static function liste(string $ordner): array {
        $aus = [];
        foreach (@glob($ordner . '/scores/*.json') ?: [] as $f) if (preg_match('~/([a-z0-9-]{1,60})\.json$~D', $f, $m)) $aus[$m[1]] = $f;
        return $aus;
    }

    /** Inhalt einer geladenen Datei mit gültiger Unterschrift und dem erwarteten Format, sonst null. */
    public static function lesen(string $datei, string $format): ?array {
        if (!@is_file($datei) || (int)@filesize($datei) > self::MAX) return null;
        $t = (string)@file_get_contents($datei);
        $d = self::signiert($t, $datei) ? json_decode($t, true) : null;
        return is_array($d) && ($d['format'] ?? '') === $format ? $d : null;
    }

    /** Geladene Fassung eines Musters (Muster::ausDateien): nur, wenn sie der heutigen Prüfung der Bögen standhält. */
    public static function muster(string $name): ?array {
        static $gemerkt = [];
        $d = self::lesen(self::$ordner . '/muster/' . $name . '.json', 'praxisherz-fragebogen');
        if ($d === null || !is_string($d['titel'] ?? null) || trim($d['titel']) === '' || !is_array($d['daten'] ?? null)) return null;
        $s = md5(serialize($d));
        if (!isset($gemerkt[$s])) try { $gemerkt[$s] = Boegen::pruefen($d['daten'])['bausteine'] !== []; } catch (\Throwable) { $gemerkt[$s] = false; }
        return $gemerkt[$s] ? $d : null;
    }

    private static function signiert(string $inhalt, string $datei): bool {
        $s = base64_decode(trim((string)@file_get_contents($datei . '.sig')), true);
        if ($s === false || strlen($s) !== SODIUM_CRYPTO_SIGN_BYTES) return false;
        foreach (self::$schluessel as $k) if (strlen($k = (string)base64_decode($k, true)) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && sodium_crypto_sign_verify_detached($s, $inhalt, $k)) return true;
        return false;
    }
}
