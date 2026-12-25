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
     * @return ?array{personen: list<array{name:string,login:string}>, team: list<array{name:string,login:string,art:string,halb:string,von:string,bis:string}>, lehr: list<array{name:string,art:string,von:string,bis:string}>,
     *         offen: list<array> (beantragt, wie team), knapp: array<string,string> (Tag → „MFA 1 von 2“)}
     *         null = keine Datei (Modul Personal fehlt oder hat noch nichts gemeldet)
     * Mit $nur (JJJJ-MM-TT) kommen bei team, lehr und dienste nur die Einträge dieses Tages (Startseite, Personenlisten); geprüft wird dann auch nur, was gebraucht wird.
     */
    public static function lesen(string $nur = ''): ?array {
        $datei = self::datei();
        if (!@is_file($datei) || (int)@filesize($datei) > self::MAX_BYTES) return null;
        $roh = (string)@file_get_contents($datei);
        // Dieselbe Seite fragt mehrmals (wer fehlt, eigener Platz): gleicher Inhalt und gleicher Tag ⇒ dasselbe Ergebnis, ohne noch einmal zu prüfen.
        if (self::$zuletzt === null || self::$zuletzt[0] !== $nur || self::$zuletzt[1] !== $roh) self::$zuletzt = [$nur, $roh, self::auswerten($roh, $nur)];
        return self::$zuletzt[2];
    }

    /** @var array{0:string,1:string,2:?array}|null */
    private static ?array $zuletzt = null;

    private static function auswerten(string $roh, string $nur): ?array {
        $d = json_decode($roh, true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1) return null;
        $o = ['team' => [], 'lehr' => [], 'personen' => [], 'dienste' => [], 'mindest' => [], 'offen' => [], 'knapp' => []];
        foreach (array_slice(is_array($d['dienste'] ?? null) ? $d['dienste'] : [], 0, 6000) as $z) {
            if (!is_array($z) || ($nur !== '' && ($z['tag'] ?? null) !== $nur)) continue;
            $tag = self::tag($z['tag'] ?? null); $name = self::text($z['name'] ?? null, 120);
            $von = $z['von'] ?? null; $bis = $z['bis'] ?? null;
            if ($tag === null || $name === '' || !is_int($von) || !is_int($bis) || $von < 0 || $bis > 1440 || $von >= $bis) continue;
            $o['dienste'][] = ['name' => $name, 'login' => is_string($z['login'] ?? null) && preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) ? $z['login'] : '',
                'art' => is_string($z['art'] ?? null) && preg_match('/^[a-z]{1,12}$/D', $z['art']) ? $z['art'] : '', 'tag' => $tag, 'von' => $von, 'bis' => $bis, 'platz' => self::text($z['platz'] ?? null, 40)];
        }
        foreach (array_slice(is_array($d['mindest'] ?? null) ? $d['mindest'] : [], 0, 10) as $z) {
            if (!is_array($z) || !is_int($z['zahl'] ?? null) || $z['zahl'] < 1 || $z['zahl'] > 50) continue;
            $o['mindest'][] = ['art' => is_string($z['art'] ?? null) && preg_match('/^[a-z]{0,12}$/D', $z['art']) ? $z['art'] : '', 'name' => self::text($z['name'] ?? null, 40) ?: 'Personen', 'zahl' => $z['zahl']];
        }
        foreach (array_slice(is_array($d['personen'] ?? null) ? $d['personen'] : [], 0, 300) as $z) {
            $name = is_array($z) ? self::text($z['name'] ?? null, 120) : '';
            if ($name !== '') $o['personen'][] = ['name' => $name, 'login' => is_string($z['login'] ?? null) && preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) ? $z['login'] : ''];
        }
        foreach (array_slice(is_array($d['knapp'] ?? null) ? $d['knapp'] : [], 0, 800) as $z) {
            $tag = is_array($z) ? self::tag($z['tag'] ?? null) : null;
            if ($tag !== null && ($nur === '' || $tag === $nur)) $o['knapp'][$tag] = self::text($z['text'] ?? null, 120);
        }
        foreach (['team', 'offen', 'lehr'] as $ebene) {
            foreach (array_slice(is_array($d[$ebene] ?? null) ? $d[$ebene] : [], 0, self::MAX_ZEILEN) as $z) {
                if (!is_array($z) || ($nur !== '' && (!is_string($z['von'] ?? null) || !is_string($z['bis'] ?? null) || $z['von'] > $nur || $z['bis'] < $nur))) continue;
                $von = self::tag($z['von'] ?? null); $bis = self::tag($z['bis'] ?? null); $name = self::text($z['name'] ?? null, 120);
                if ($von === null || $bis === null || $bis < $von || $name === '') continue;
                if ($ebene !== 'lehr') {
                    $login = is_string($z['login'] ?? null) && preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) ? $z['login'] : '';
                    $o[$ebene][] = ['name' => $name, 'login' => $login, 'art' => ($z['art'] ?? '') === 'urlaub' ? 'urlaub' : 'abwesend',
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
     * @return array<string, array{team: list<array>, offen: list<array>, lehr: list<array>}>
     */
    public static function tage(array $ebenen, string $von, string $bis): array {
        $o = [];
        foreach (['team', 'offen', 'lehr'] as $ebene) {
            foreach ($ebenen[$ebene] ?? [] as $z) {
                for ($d = max($z['von'], $von), $i = 0; $d <= min($z['bis'], $bis) && $i < 800; $d = Zeiten::plus($d, 1), $i++) {
                    $o[$d] ??= ['team' => [], 'offen' => [], 'lehr' => []];
                    $o[$d][$ebene][] = $z;
                }
            }
        }
        return $o;
    }

    /** „7:30“ aus Minuten seit Mitternacht. */
    public static function uhr(int $m): string { return intdiv($m, 60) . ':' . sprintf('%02d', $m % 60); }

    /**
     * Zeiten eines Tages, in denen während der Sprechzeit weniger Personen im Dienst sind als die Mindestbesetzung verlangt.
     * @param list<array> $dienste Dienste dieses Tages  @param list<array{0:int,1:int}> $offen Sprechzeiten in Minuten  @param list<array> $mindest
     * @return list<string> z. B. „15:00–18:00 nur 1 MFA“
     */
    public static function knapp(array $dienste, array $offen, array $mindest): array {
        $out = [];
        foreach ($mindest as $mi) {
            $lauf = null;
            $fertig = function () use (&$lauf, &$out, $mi): void {
                if ($lauf !== null) $out[] = self::uhr($lauf[0]) . '–' . self::uhr($lauf[1]) . ($lauf[2] === 0 ? ($mi['art'] === '' ? ' niemand im Dienst' : ' ohne ' . $mi['name']) : ' nur ' . $lauf[2] . ' ' . $mi['name']);
                $lauf = null;
            };
            foreach ($offen as [$a, $b]) {
                for ($m = intdiv($a, 30) * 30; $m < $b; $m += 30) {
                    $mitte = max($a, $m) + 10;
                    $namen = [];
                    foreach ($dienste as $z) if (($mi['art'] === '' || $z['art'] === $mi['art']) && $z['von'] <= $mitte && $mitte < $z['bis']) $namen[$z['name']] = true;
                    $n = count($namen);
                    if ($n >= $mi['zahl']) { $fertig(); continue; }
                    if ($lauf !== null && $lauf[2] === $n && $lauf[1] >= max($a, $m)) $lauf[1] = min($b, $m + 30);
                    else { $fertig(); $lauf = [max($a, $m), min($b, $m + 30), $n]; }
                }
                $fertig();
            }
        }
        return $out;
    }

    /** Wortlaut für einen Tag oder Zeitraum, z. B. „Urlaub: Carla Beispiel · abwesend: Ben Beispiel · Lehrpraxis: Mia Beispiel (Famulatur)“. */
    public static function wortlaut(array $tag): string {
        $gruppen = ['Urlaub' => [], 'abwesend' => [], 'beantragt' => [], 'Lehrpraxis' => []];
        foreach (['team', 'offen'] as $ebene) foreach ($tag[$ebene] ?? [] as $z) {
            $n = $z['name'] . ($z['halb'] !== '' ? ' (' . ($z['halb'] === 'vm' ? 'vormittags' : 'nachmittags') . ')' : '');
            $gruppen[$ebene === 'offen' ? 'beantragt' : ($z['art'] === 'urlaub' ? 'Urlaub' : 'abwesend')][$n] = true;
        }
        foreach ($tag['lehr'] ?? [] as $z) $gruppen['Lehrpraxis'][$z['name'] . ' (' . $z['art'] . ')'] = true;
        $teile = [];
        foreach ($gruppen as $was => $namen) if ($namen) $teile[] = $was . ': ' . implode(', ', array_keys($namen));
        return implode(' · ', $teile);
    }
}
