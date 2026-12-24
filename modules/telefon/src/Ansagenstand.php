<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Stand der Telefonansage je Schließung (Wunsch des Nutzers 24.12.2026): Die Basis zeigt am Urlaub „Telefonansage fertig“ mit einem Knopf zum Anhören und erinnert,
 * wenn sie zwei Praxistage vorher noch fehlt. Erzeugt werden die Ansagen von lib/zeiten-abgleich und lib/einfach-erzeugen; hier wird nur nachgesehen.
 *
 * Ablage: Ordner der Verbindung „arbeitsplatz“, ansagen.json (docs/MODUL-SCHNITTSTELLE.md, „Stand der Schließungen“). Keine Texte, keine Patientendaten.
 */
final class Ansagenstand {
    private const QUELLE = 'praxisherz-zeiten';      // gleich QUELLE in lib/zeiten-abgleich
    /** gleich TAGE_VORAUS in lib/zeiten-abgleich bzw. lib/kzf_einfach.py (Test) */
    public const VORAUS = 400, VORAUS_EINFACH = 8;
    /** So lange darf das Erzeugen dauern, bevor es als „fehlt“ gilt (viele Ansagen auf einem kleinen Server). */
    public const DAUER = 7200;
    /** Auch ohne Änderung so oft neu schreiben: Daran sieht die Basis, dass der Stand frisch ist. */
    private const FRISCH = 900;

    /** Prüfwert eines Eintrags: Daran erkennt die Basis, ob der Stand zur jetzigen Fassung gehört (gleich Schliessungsstand::pruef der Basis, Test). */
    public static function pruef(array $e): string {
        $x = []; foreach (['id', 'von', 'bis', 'stunden', 'ansage', 'satz', 'hinweis', 'vertretung'] as $f) $x[] = $e[$f] ?? null;
        return substr(hash('sha256', (string)json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 0, 16);
    }

    private static function lesen(string $datei): array {
        $d = is_file($datei) && !is_link($datei) ? json_decode((string)@file_get_contents($datei), true) : null;
        return is_array($d) ? $d : [];
    }

    private static function kzf(): string { return Anlage::$data . '/kienzlefon'; }

    /** Erste Stelle des Eintrags, die noch kommt: [Kennung der Sonderansage, Zeitpunkt „JJJJ-MM-TTThh:mm“]. */
    private static function stelle(array $e, string $jetzt): array {
        $von = max((string)$e['von'], substr($jetzt, 0, 10));
        $kennung = static fn(string $s): string => substr(hash('sha256', self::QUELLE . ':' . $s), 0, 32);
        $stunden = array_values(array_filter((array)($e['stunden'] ?? []), static fn($x) => is_string($x) && preg_match('/^\d{2}:\d{2}-\d{2}:\d{2}$/D', $x)));
        if (!$stunden || ($e['art'] ?? '') === 'sonder') return [$kennung((string)$e['id']), max($von . 'T00:00', $jetzt)];
        foreach ([$von, date('Y-m-d', (int)strtotime($von . ' +1 day'))] as $tag) foreach ($stunden as $f) {
            if ($tag <= (string)$e['bis'] && $tag . 'T' . substr($f, 6) > $jetzt) return [$kennung($e['id'] . ':' . $tag . ':' . $f), max($tag . 'T' . substr($f, 0, 5), $jetzt)];
        }
        return [$kennung($e['id'] . ':' . $von . ':' . $stunden[0]), $jetzt];
    }

    /** Spielt am Telefon der einfache Ablauf seine eigene Ansage „geschlossen“ (statt der Sonderansage)? */
    private static function einfach(string $wann, string $jetzt): bool {
        return (self::lesen(self::kzf() . '/einfach.json')['an'] ?? false) === true && substr($wann, 0, 10) < date('Y-m-d', (int)strtotime(substr($jetzt, 0, 10) . ' +' . self::VORAUS_EINFACH . ' days'));
    }

    /** Datei der Ansage „geschlossen“ zum Zeitpunkt (ohne Endung) oder ''. */
    private static function abschnitt(string $wann): string {
        foreach ((array)(self::lesen(self::kzf() . '/einfach/zu.json')['abschnitte'] ?? []) as $x) {
            if (is_array($x) && (string)($x['von'] ?? '') <= $wann && $wann < (string)($x['bis'] ?? '') && preg_match('/^[0-9a-f]{16}$/D', (string)($x['datei'] ?? ''))) return self::kzf() . '/einfach/zu/' . $x['datei'];
        }
        return '';
    }

    private static function sonderansage(string $kennung): string { return self::kzf() . '/ansagen-master/sonderansagen/' . $kennung; }

    /** Ist die Ansage dieses Eintrags gesprochen und eingeschaltet, so wie er jetzt eingetragen ist? */
    private static function fertig(array $e, array $paket, string $jetzt): bool {
        [$kennung, $wann] = self::stelle($e, $jetzt);
        $m = self::lesen(self::sonderansage($kennung) . '/metadata.json');
        if (($m['active'] ?? false) !== true || ($m['announcement'] ?? '') !== mb_substr(trim((string)$e['ansage']), 0, 2000) || !is_file(self::sonderansage($kennung) . '/tts.wav')) return false;
        if (substr((string)($m['valid_from'] ?? ''), 0, 10) > substr($wann, 0, 10) || (string)($m['expires_at'] ?? '') <= $wann) return false;
        if (!self::einfach($wann, $jetzt)) return true;
        // Einfacher Ablauf: seine Ansage muss nach dem letzten Abgleich dieses Standes entstanden sein (Vertretung und Wiederöffnung stehen nur dort)
        $zs = self::lesen(self::kzf() . '/zeiten-stand.json');
        if (!str_starts_with((string)($zs['stand'] ?? ''), (string)($paket['stand'] ?? '-'))) return false;
        $d = self::abschnitt($wann);
        return $d !== '' && is_file($d . '.ulaw') && (int)@filemtime(self::kzf() . '/einfach/zu.json') >= (int)($zs['zeit'] ?? 0) - 1;
    }

    /** Stand eines Eintrags: [aus|spaeter|fertig|laeuft|fehlt, Grund menue|stimme|fehler|'']. */
    private static function einer(array $e, array $paket, string $jetzt): array {
        if (($e['telefon'] ?? false) !== true || trim((string)($e['ansage'] ?? '')) === '') return ['aus', ''];
        if ((Anlage::laden()['kienzlefon']['aktiv'] ?? false) !== true || !is_file(self::kzf() . '/kienzlefon.toml')) return ['aus', 'menue'];
        if ((string)$e['von'] > date('Y-m-d', (int)strtotime(substr($jetzt, 0, 10) . ' +' . self::VORAUS . ' days'))) return ['spaeter', ''];
        if (self::fertig($e, $paket, $jetzt)) return ['fertig', ''];
        if (!Anlage::ttsBereit()) return ['fehlt', 'stimme'];
        $f = self::lesen(self::kzf() . '/zeiten-stand.json')['fehler'] ?? null;
        return is_array($f) && str_starts_with((string)($f['stand'] ?? ''), (string)($paket['stand'] ?? '-')) ? ['fehlt', 'fehler'] : ['laeuft', ''];
    }

    /** Für die Basis schreiben (Minutendienst, Haken „anrufliste“). */
    public static function melden(?array $paket, string $ordner, ?string $jetzt = null): void {
        if ($paket === null || $ordner === '' || !@is_dir($ordner) || is_link($ordner)) return;
        $jetzt ??= date('Y-m-d\TH:i'); $t = (int)strtotime($jetzt);
        $datei = $ordner . '/ansagen.json';
        $alt = self::lesen($datei);
        $liste = [];
        foreach (array_slice((array)($paket['ereignisse'] ?? []), 0, 150) as $e) {
            if (!is_array($e) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string)($e['id'] ?? '')) || (string)($e['bis'] ?? '') < substr($jetzt, 0, 10)) continue;
            [$stand, $grund] = self::einer($e, $paket, $jetzt);
            $p = self::pruef($e);
            $x = ['pruef' => $p, 'stand' => $stand, 'grund' => $grund];
            if ($stand === 'laeuft') {
                $v = $alt['ereignisse'][$e['id']] ?? null;
                $x['seit'] = is_array($v) && ($v['pruef'] ?? '') === $p && is_int($v['seit'] ?? null) ? min($t, $v['seit']) : $t;
                if ($t - $x['seit'] > self::DAUER) $x = ['stand' => 'fehlt', 'grund' => 'fehler'] + $x;
            }
            $liste[$e['id']] = $x;
        }
        $neu = (string)json_encode(['format' => 1, 'ereignisse' => (object)$liste], JSON_UNESCAPED_UNICODE);
        if ((string)@file_get_contents($datei) === $neu) { if (time() - (int)@filemtime($datei) > self::FRISCH) @touch($datei); return; }
        if (@file_put_contents($datei . '.neu', $neu) === false) return;
        @chmod($datei . '.neu', 0640);
        @rename($datei . '.neu', $datei);
    }

    /** Ton zum Anhören: genau das, was Anrufer am ersten Tag der Schließung hören; null, wenn es ihn (noch) nicht gibt. */
    public static function ton(?array $paket, string $id, ?string $jetzt = null): ?string {
        $jetzt ??= date('Y-m-d\TH:i');
        foreach ((array)($paket['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || ($e['id'] ?? null) !== $id || !self::fertig($e, $paket, $jetzt)) continue;
            [$kennung, $wann] = self::stelle($e, $jetzt);
            foreach (self::einfach($wann, $jetzt) ? [self::abschnitt($wann) . '.wav', self::sonderansage($kennung) . '/tts.wav'] : [self::sonderansage($kennung) . '/tts.wav'] as $f) if (is_file($f) && !is_link($f)) return $f;
        }
        return null;
    }
}
