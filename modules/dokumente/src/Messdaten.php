<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Austausch mit dem Modul QM (Ordner dokumente_qm, docs/MODUL-SCHNITTSTELLE.md; seit 23.12.2026): QM nennt die Adressen, von denen das
 * Messgerät der Kühlschränke schickt (absender.json). CSV- und PDF-Anhänge genau dieser Absender gehen beim Postabruf dorthin statt in den
 * Posteingang oder als Anliegen ans Telefon. Alle anderen Nachrichten bleiben, wie sie sind; ohne das Modul QM fehlt der Ordner.
 */
final class Messdaten {
    public static string $austausch = '/var/spool/praxisherz/austausch/dokumente_qm';
    public const MAX = 7_000_000;            // je Anhang; größere nennt die Meldung nur mit Namen (gleich halten mit MESSDATEN_MAX in lib/postabruf.py)
    public const GILT = 60 * 86400;          // so alt darf die Liste sein: QM frischt sie bei jedem Aufruf auf, nur ein entferntes Modul nicht mehr
    public const WARTEN_MAX = 300;           // holt QM nichts ab, bleibt neue Post im Postfach liegen

    public static function da(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** @return list<string> Adressen der Messgeräte, klein geschrieben */
    public static function absender(): array {
        if (!self::da()) return [];
        $d = json_decode((string)@file_get_contents(self::$austausch . '/absender.json', false, null, 0, 20000), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_int($d['zeit'] ?? null) || time() - $d['zeit'] > self::GILT) return [];
        $aus = [];
        foreach ((array)($d['absender'] ?? []) as $a) if (is_string($a) && strlen($a) <= 200 && preg_match('/^[^\s@<>"]+@[^\s@<>"]+$/D', $a)) $aus[mb_strtolower($a)] = true;
        return array_slice(array_map('strval', array_keys($aus)), 0, 40);
    }

    /** QM sagt damit „Das Postfach wird abgerufen“; $zeit = gelungener Abruf eben, sonst bleibt der frühere Zeitpunkt. */
    public static function stand(?int $zeit = null): void {
        if (!self::da()) return;
        $postfach = (bool)array_filter(Post::alle(), static fn(array $p): bool => $p['art'] === 'email' && $p['an']);
        $alt = json_decode((string)@file_get_contents(self::$austausch . '/stand.json', false, null, 0, 5000), true);
        $neu = ['format' => 1, 'postfach' => $postfach, 'zeit' => $zeit ?? (int)($alt['zeit'] ?? 0)];
        if ($alt !== $neu) self::schreiben('stand.json', (string)json_encode($neu));
    }

    /**
     * Eine Nachricht des Abrufprogramms (Feld „messdaten“) an QM geben. Liefert den Stand für die Merkliste: ok | teil, oder null = hat nicht
     * geklappt, die Nachricht wird nicht gemerkt und kommt beim nächsten Abruf wieder.
     */
    public static function uebergeben(array $n, string $ziel): ?string {
        if (!self::da() || count(glob(self::$austausch . '/mail-*.json') ?: []) >= self::WARTEN_MAX) return null;
        $m = $n['messdaten'];
        $zeit = (int)($n['zeit'] ?? 0);
        $wort = static fn(mixed $x, int $l): string => is_string($x) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($x, 'UTF-8')) ?? ''), 0, $l) : '';
        $name = 'mail-' . date('Ymd_His') . '-' . bin2hex(random_bytes(6));
        $namen = static fn(mixed $l): array => array_values(array_filter(array_map(static fn($x): string => $wort($x, 120), array_slice(is_array($l) ? $l : [], 0, 5)), 'strlen'));
        $kopf = ['format' => 1, 'von' => $wort($n['von'] ?? '', 200), 'betreff' => $wort($n['betreff'] ?? '', 200), 'zeit' => $zeit > 0 && $zeit <= time() + 300 ? $zeit : time(),
            'bestaetigt' => in_array($m['echt'] ?? '', ['ja', 'nein'], true) ? $m['echt'] : '', 'dateien' => [], 'zu_gross' => $namen($m['zu_gross'] ?? null), 'andere' => $namen($m['andere'] ?? null)];
        $fertig = [];
        $virus = false;
        $weg = static function (array $fertig): void { foreach ($fertig as $f) @unlink(self::$austausch . '/' . $f); };
        $liste = array_slice((array)($m['dateien'] ?? []), 0, 10);
        $urteile = Virenscan::alle(array_map(static fn($d): string => is_array($d) && preg_match('/^[0-9a-f]{16}\.(csv|pdf)$/D', (string)($d['datei'] ?? '')) ? $ziel . '/' . $d['datei'] : '', $liste));
        if (in_array('spaeter', $urteile, true)) return null;     // Prüfung gelingt gerade nicht: beim nächsten Abruf noch einmal
        foreach ($liste as $i => $d) {
            if (!is_array($d) || !preg_match('/^[0-9a-f]{16}\.(csv|pdf)$/D', (string)($d['datei'] ?? ''), $art)) continue;
            $datei = $ziel . '/' . $d['datei'];
            if (!is_file($datei) || is_link($datei)) continue;
            if (($urteile[$datei] ?? '') === 'virus') { @unlink($datei); $virus = true; continue; }
            $hier = $name . '-' . $i . '.' . $art[1];
            if (!self::schreiben($hier, (string)file_get_contents($datei, false, null, 0, self::MAX + 1))) {
                $weg($fertig);
                return null;
            }
            $fertig[] = $hier;
            $kopf['dateien'][] = ['datei' => $hier, 'name' => $wort($d['name'] ?? '', 150), 'art' => $art[1]];
            @unlink($datei);
        }
        if (!$kopf['dateien'] && !$kopf['zu_gross'] && !$kopf['andere']) return 'teil';
        // Die Beschreibung zuletzt: Erst mit ihr sieht QM die Anhänge
        if (!self::schreiben($name . '.json', (string)json_encode($kopf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
            $weg($fertig);
            return null;
        }
        // Anhang, den QM nicht liest: Dort steht nur sein Name, die Nachricht bleibt deshalb im Postfach
        return $virus || $kopf['zu_gross'] ? 'teil' : ($kopf['andere'] ? 'gesehen' : 'ok');
    }

    private static function schreiben(string $name, string $inhalt): bool {
        $tmp = self::$austausch . '/.' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);   // der Dienst läuft mit umask 0077, lesen muss es das andere Modul
        if (@rename($tmp, self::$austausch . '/' . $name)) return true;
        @unlink($tmp);
        return false;
    }
}
