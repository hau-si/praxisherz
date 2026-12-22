<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Öffnungszeiten-Karte für die Homepage (Kurzcode [praxisherz_oeffnungszeiten]): reguläre Sprechzeiten, Feiertage, Schließungen und
 * Sonderöffnungen und der ärztliche Bereitschaftsdienst (jede Woche gleich, an Feiertagen oder an einzelnen Tagen) kommen aus
 * Praxis → Öffnungszeiten der Basis (Verbindung „zeiten“); hier wird nichts davon gepflegt.
 * Ob gerade geöffnet ist, rechnet das Skript im Browser des Besuchers (oeffnung.js), damit es auch bei Seitencache stimmt.
 */
final class Oeffnung {
    public const TAGE = ['mo' => 'Montag', 'di' => 'Dienstag', 'mi' => 'Mittwoch', 'do' => 'Donnerstag', 'fr' => 'Freitag', 'sa' => 'Samstag', 'so' => 'Sonntag'];
    public const KURZ = ['mo' => 'Mo', 'di' => 'Di', 'mi' => 'Mi', 'do' => 'Do', 'fr' => 'Fr', 'sa' => 'Sa', 'so' => 'So'];
    public const NOTDIENST = 'Ärztlicher Bereitschaftsdienst: 116 117';
    /** So weit im Voraus gehen Schließungen, Feiertage und Dienste an einzelnen Tagen an die Homepage. */
    public const TAGE_VORAUS = 400;

    public static function wannText(string $wann, string $datum = ''): string {
        if (isset(self::TAGE[$wann])) return 'jeden ' . self::TAGE[$wann];
        if ($wann === 'feiertag') return 'an Feiertagen';
        return $datum !== '' ? Mitteilungen::datumDeutsch($datum, true) : 'an einem Datum';
    }

    /**
     * Bereitschaftsdienste aus Praxis → Öffnungszeiten der Basis (Paket „zeiten“, Feld dienste): wann (mo…so, feiertag, datum), datum, von, bis,
     * praxis (Kennung aus praxen). Gepflegt wird nur in der Basis.
     * @return list<array{wann:string,datum:string,von:string,bis:string,praxis:string}>
     */
    public static function dienste(?\PraxisherzModul $k): array {
        $out = [];
        foreach ((Zeiten::paket($k)['dienste'] ?? []) as $d) {
            if (!is_array($d)) continue;
            $wann = (string)($d['wann'] ?? '');
            if (!isset(self::TAGE[$wann]) && !in_array($wann, ['feiertag', 'datum'], true)) continue;
            $datum = (string)($d['datum'] ?? '');
            if ($wann === 'datum' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $datum)) continue;
            $von = (string)($d['von'] ?? ''); $bis = (string)($d['bis'] ?? '');
            if (!preg_match('/^\d{2}:\d{2}$/D', $von) || !preg_match('/^\d{2}:\d{2}$/D', $bis)) continue;
            $out[] = ['wann' => $wann, 'datum' => $wann === 'datum' ? $datum : '', 'von' => $von, 'bis' => $bis, 'praxis' => (string)($d['praxis'] ?? '')];
        }
        return $out;
    }

    /** Hinweis unter der Karte aus der Basis (leer = keiner); ohne Basis die Vorgabe. */
    public static function notdienst(?\PraxisherzModul $k): string {
        $p = Zeiten::paket($k);
        return is_string($p['notdienst'] ?? null) ? mb_substr($p['notdienst'], 0, 160) : self::NOTDIENST;
    }

    public static function plus(string $datum, int $tage): string {
        return (new \DateTimeImmutable($datum . ' 12:00'))->modify(($tage >= 0 ? '+' : '') . $tage . ' days')->format('Y-m-d');
    }

    /** „08:00-12:00“ → ['08:00', '12:00'] (ungültige Angaben fallen weg). */
    private static function fenster(array $liste): array {
        $out = [];
        foreach ($liste as $f) if (is_string($f) && preg_match('/^(\d{2}:\d{2})-(\d{2}:\d{2})$/D', $f, $m)) $out[] = [$m[1], $m[2]];
        return $out;
    }

    /** Wochenzeiten aus der Basis (Montag … Sonntag) oder null, wenn die Basis keine Öffnungszeiten liefert. */
    public static function woche(?\PraxisherzModul $k): ?array {
        $p = Zeiten::paket($k);
        if (!$p || !is_array($p['woche']['sprech'] ?? null)) return null;
        $w = [];
        foreach (self::TAGE as $t => $_) $w[$t] = self::fenster(is_array($p['woche']['sprech'][$t] ?? null) ? $p['woche']['sprech'][$t] : []);
        return $w;
    }

    /**
     * Wochentabelle: gleiche Zeiten zusammengefasst („Mo, Di, Do“), in der Reihenfolge des ersten Tages.
     * @return list<array{tage:list<string>, label:string, text:string}>
     */
    public static function gruppen(array $woche): array {
        $gruppen = [];
        foreach (self::TAGE as $t => $_) {
            $z = $woche[$t] ?? [];
            $text = $z ? implode(', ', array_map(fn($f) => $f[0] . '–' . $f[1], $z)) . ' Uhr' : 'geschlossen';
            $gruppen[$text][] = $t;
        }
        $out = [];
        foreach ($gruppen as $text => $tage) $out[] = ['tage' => $tage, 'label' => implode(', ', array_map(fn($t) => self::KURZ[$t], $tage)), 'text' => $text];
        return $out;
    }

    private static function praxisDaten(?array $p): ?array {
        return $p ? ['name' => $p['name'], 'strasse' => $p['strasse'], 'ort' => $p['ort'], 'telefon' => $p['telefon'], 'zusatz' => $p['zusatz']] : null;
    }

    /**
     * Alles für die Karte auf der Homepage; null ohne Sprechzeiten aus der Basis und ohne Dienste.
     * tage: Abweichungen je Datum (Schließung, Feiertag, Sonderöffnung) mit Grund und Vertretung; dienste: Regeln und einzelne Tage.
     */
    public const URLAUBE_MONATE = 24;   // so weit voraus gehen Praxisurlaube an die Homepage (der Kurzcode zeigt davon 12 Monate, einstellbar)
    public const URLAUBE_MAX = 40;

    /**
     * Praxisurlaube für die Liste auf der Homepage (Kurzcode [praxisherz_urlaube], Plugin ab 0.10.0): ganztägige Schließungen der Art „Urlaub“,
     * die heute oder später enden, mit den Vertretungspraxen. @return list<array{von:string,bis:string,titel:string,vertretung:list<array{name:string,telefon:string}>,bereitschaft:list<string>}>
     */
    public static function urlaubeFuerHomepage(?\PraxisherzModul $k): array {
        $heute = Mitteilungen::heute();
        $ende = self::plus($heute, self::URLAUBE_MONATE * 31);
        $o = [];
        foreach ((Zeiten::paket($k)['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || ($e['art'] ?? '') !== 'urlaub' || !empty($e['stunden']) || !is_string($e['von'] ?? null) || !is_string($e['bis'] ?? null)) continue;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['von']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['bis']) || $e['bis'] < $heute || $e['von'] > $ende || $e['bis'] < $e['von']) continue;
            $praxen = [];
            foreach (is_array($e['vertretung'] ?? null) ? $e['vertretung'] : [] as $v) foreach (is_array($v['praxen'] ?? null) ? $v['praxen'] : [] as $p) {
                if (is_array($p) && ($p['name'] ?? '') !== '') $praxen[(string)$p['name']] = ['name' => (string)$p['name'], 'telefon' => (string)($p['telefon'] ?? '')];
            }
            $o[] = ['von' => $e['von'], 'bis' => $e['bis'], 'titel' => mb_substr((string)($e['titel'] ?? ''), 0, 80), 'vertretung' => array_slice(array_values($praxen), 0, 6), 'bereitschaft' => Zeiten::bereitschaft($e)];
        }
        usort($o, static fn($a, $b) => [$a['von'], $a['bis']] <=> [$b['von'], $b['bis']]);
        return array_slice($o, 0, self::URLAUBE_MAX);
    }

    public static function fuerHomepage(?\PraxisherzModul $k): ?array {
        $woche = self::woche($k);
        $dienste = self::dienste($k);
        if ($woche === null && !$dienste) return null;
        $heute = Mitteilungen::heute();
        $ende = self::plus($heute, self::TAGE_VORAUS);
        $tage = [];
        $teilweise = [];   // Tage, die nur stundenweise geschlossen sind (eine ganze Schließung ersetzt sie)
        foreach ((Zeiten::paket($k)['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || !is_string($e['von'] ?? null) || !is_string($e['bis'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['von']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $e['bis'])) continue;
            $sonder = ($e['art'] ?? '') === 'sonder';
            $zeiten = $sonder ? self::fenster(is_array($e['zeiten'] ?? null) ? $e['zeiten'] : []) : [];
            $grund = (string)($e['titel'] ?? '');
            // Stundenweise Schließung (Basis ab 0.22.0-beta.101): je Tag die verbleibenden Sprechzeiten wie bei einer Sonderöffnung.
            $offen = !empty($e['stunden']) && is_array($e['offen'] ?? null) ? $e['offen'] : null;
            for ($d = max($e['von'], self::plus($heute, -1)); $d <= $e['bis'] && $d <= $ende; $d = self::plus($d, 1)) {
                if ($offen !== null) {
                    if (!isset($offen[$d])) continue;
                    if (isset($tage[$d]) && $tage[$d]['zeiten'] === [] && !$tage[$d]['feiertag']) continue;   // ganztags geschlossen geht vor
                    $tage[$d] = ['zeiten' => self::fenster(is_array($offen[$d]) ? $offen[$d] : []), 'grund' => $grund, 'feiertag' => false, 'vertretung' => []];
                    $teilweise[$d] = true;
                    continue;
                }
                if (isset($tage[$d]) && !$sonder && !isset($teilweise[$d])) continue;   // Schließung zuerst; ein Feiertag darin ändert nichts
                if (isset($teilweise[$d]) && $sonder) continue;
                unset($teilweise[$d]);
                $vertretung = [];
                foreach (is_array($e['vertretung'] ?? null) ? $e['vertretung'] : [] as $v) {
                    if (!is_array($v) || ($v['von'] ?? '') > $d || ($v['bis'] ?? '') < $d) continue;
                    foreach (is_array($v['praxen'] ?? null) ? $v['praxen'] : [] as $p) {
                        if (is_array($p)) $vertretung[] = ['name' => (string)($p['name'] ?? ''), 'strasse' => (string)($p['strasse'] ?? ''), 'ort' => (string)($p['ort'] ?? ''),
                            'telefon' => (string)($p['telefon'] ?? ''), 'zusatz' => (string)($p['zusatz'] ?? '')];
                    }
                }
                $tage[$d] = ['zeiten' => $zeiten, 'grund' => $grund, 'feiertag' => ($e['art'] ?? '') === 'feiertag', 'vertretung' => $vertretung];
            }
        }
        // „feiertag“ entscheidet im Browser nur, welcher Bereitschaftsdienst gilt: auch Feiertage innerhalb eines Urlaubs. Der 24.12. und der 31.12.
        // zählen hier nie dazu: Gilt dort der Feiertagsdienst (Bayern), stehen sie als fertiger Dienst mit Datum im Paket der Basis.
        $ft = is_array(Zeiten::paket($k)['feiertage']['tage'] ?? null) ? Zeiten::paket($k)['feiertage']['tage'] : [];
        $frei = array_column($ft, 'name', 'datum');
        $ohne = array_column(array_filter($ft, fn($t) => ($t['dienst'] ?? true) === false), 'name', 'datum');   // Rosenmontag, Brückentage
        foreach ($tage as $d => $_) $tage[$d]['feiertag'] = ($tage[$d]['feiertag'] || isset($frei[$d])) && !isset($ohne[$d]) && !in_array(substr($d, 5), ['12-24', '12-31'], true);
        ksort($tage);
        $praxen = Praxen::nachId();
        $regeln = ['woche' => [], 'feiertag' => [], 'tage' => []];
        foreach ($dienste as $d) {
            $p = self::praxisDaten($praxen[$d['praxis']] ?? null);
            if (!$p) continue;
            $eintrag = ['von' => $d['von'], 'bis' => $d['bis'], 'praxis' => $p];
            if (isset(self::TAGE[$d['wann']])) $regeln['woche'][] = ['tag' => $d['wann']] + $eintrag;
            elseif ($d['wann'] === 'feiertag') $regeln['feiertag'][] = $eintrag;
            elseif ($d['datum'] >= self::plus($heute, -1) && $d['datum'] <= $ende) $regeln['tage'][$d['datum']][] = $eintrag;
        }
        ksort($regeln['tage']);
        return ['woche' => $woche ?? array_fill_keys(array_keys(self::TAGE), []), 'tage' => (object)$tage, 'dienste' => ['woche' => $regeln['woche'], 'feiertag' => $regeln['feiertag'],
            'tage' => (object)$regeln['tage']], 'notdienst' => self::notdienst($k)];
    }
}
