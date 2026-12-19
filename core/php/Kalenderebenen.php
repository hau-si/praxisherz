<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Ebenen des Praxiskalenders aus Modulen (nur lesen): „Team“ (Urlaube und Abwesenheiten) und „Lehrpraxis“ aus dem Modul Personal.
 * Das Modul schreibt kalender.json in seinen Ordner der Verbindung „arbeitsplatz“; jede Angabe wird hier geprüft, nichts davon wird gespeichert
 * oder protokolliert. Format in docs/MODUL-SCHNITTSTELLE.md („Praxiskalender“).
 */
final class Kalenderebenen {
    /** Nur für Tests: anderer Ordner. */
    public static ?string $ordner = null;
    private const MAX_BYTES = 524288;
    private const MAX_ZEILEN = 3000;

    public static function datei(): string {
        return (self::$ordner ?? (((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz') . '/personal')) . '/kalender.json';
    }

    private static function tag(mixed $d): ?string {
        return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4)) ? $d : null;
    }

    private static function text(mixed $t, int $max): string {
        return is_string($t) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t)), 0, $max) : '';
    }

    /**
     * @return ?array{personen: list<array{name:string,login:string}>, team: list<array{name:string,login:string,art:string,halb:string,von:string,bis:string}>, lehr: list<array{name:string,art:string,von:string,bis:string}>}
     *         null = keine Datei (Modul Personal fehlt oder hat noch nichts gemeldet)
     */
    public static function lesen(): ?array {
        $datei = self::datei();
        if (!@is_file($datei) || (int)@filesize($datei) > self::MAX_BYTES) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1) return null;
        $o = ['team' => [], 'lehr' => [], 'personen' => []];
        foreach (array_slice(is_array($d['personen'] ?? null) ? $d['personen'] : [], 0, 300) as $z) {
            $name = is_array($z) ? self::text($z['name'] ?? null, 120) : '';
            if ($name !== '') $o['personen'][] = ['name' => $name, 'login' => is_string($z['login'] ?? null) && preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) ? $z['login'] : ''];
        }
        foreach (['team', 'lehr'] as $ebene) {
            foreach (array_slice(is_array($d[$ebene] ?? null) ? $d[$ebene] : [], 0, self::MAX_ZEILEN) as $z) {
                if (!is_array($z)) continue;
                $von = self::tag($z['von'] ?? null); $bis = self::tag($z['bis'] ?? null); $name = self::text($z['name'] ?? null, 120);
                if ($von === null || $bis === null || $bis < $von || $name === '') continue;
                if ($ebene === 'team') {
                    $login = is_string($z['login'] ?? null) && preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) ? $z['login'] : '';
                    $o['team'][] = ['name' => $name, 'login' => $login, 'art' => ($z['art'] ?? '') === 'urlaub' ? 'urlaub' : 'abwesend',
                        'halb' => in_array($z['halb'] ?? '', ['vm', 'nm'], true) ? $z['halb'] : '', 'von' => $von, 'bis' => $bis];
                } else {
                    $o['lehr'][] = ['name' => $name, 'art' => self::text($z['art'] ?? null, 60) ?: 'Lehrpraxis', 'von' => $von, 'bis' => $bis];
                }
            }
        }
        return $o;
    }

    /**
     * Einträge je Tag im Zeitraum.
     * @return array<string, array{team: list<array>, lehr: list<array>}>
     */
    public static function tage(array $ebenen, string $von, string $bis): array {
        $o = [];
        foreach (['team', 'lehr'] as $ebene) {
            foreach ($ebenen[$ebene] ?? [] as $z) {
                for ($d = max($z['von'], $von), $i = 0; $d <= min($z['bis'], $bis) && $i < 800; $d = Zeiten::plus($d, 1), $i++) {
                    $o[$d] ??= ['team' => [], 'lehr' => []];
                    $o[$d][$ebene][] = $z;
                }
            }
        }
        return $o;
    }

    /** Wortlaut für einen Tag oder Zeitraum, z. B. „Urlaub: Carla Beispiel · abwesend: Ben Beispiel · Lehrpraxis: Mia Beispiel (Famulatur)“. */
    public static function wortlaut(array $tag): string {
        $gruppen = ['Urlaub' => [], 'abwesend' => [], 'Lehrpraxis' => []];
        foreach ($tag['team'] ?? [] as $z) {
            $n = $z['name'] . ($z['halb'] !== '' ? ' (' . ($z['halb'] === 'vm' ? 'vormittags' : 'nachmittags') . ')' : '');
            $gruppen[$z['art'] === 'urlaub' ? 'Urlaub' : 'abwesend'][$n] = true;
        }
        foreach ($tag['lehr'] ?? [] as $z) $gruppen['Lehrpraxis'][$z['name'] . ' (' . $z['art'] . ')'] = true;
        $teile = [];
        foreach ($gruppen as $was => $namen) if ($namen) $teile[] = $was . ': ' . implode(', ', array_keys($namen));
        return implode(' · ', $teile);
    }
}
