<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Merkmale eines Hausbesuchs für die Regeln der Ziffern (Ziffern): was sich aus Uhrzeit, Ort, Versicherung, Vertrag, Genehmigungen und den übrigen Besuchen der Fahrt ergibt.
 * rechnen() ist reine Rechnung; fuer() holt die Angaben dazu aus hausbesuche.sqlite, Verzeichnis und Einstellungen. null heißt immer „nicht bekannt“, nie „nein“.
 * Ein Stockwerk ist nirgends ein Merkmal: Es dient nur zum Finden und Sortieren.
 */
final class Ziffernlage {
    /** Alle Merkmale mit dem Wert, den sie ohne Angabe haben. Nur diese Namen darf eine Regel benutzen. */
    public const LEER = ['system' => '', 'tag' => '', 'uhr' => '', 'wann' => '', 'besuch_id' => 0, 'merker' => [], 'besuch' => null,
        // Wer und wo
        'von' => null, 'alter' => null, 'ort' => 'wohnung', 'personal' => null, 'kreis' => 'erster', 'weg' => 'neu', 'einzeln' => null, 'erster_station' => false, 'auskunft' => false, 'zweiter' => false, 'anteil_n' => 1,
        // Wann und wie dringend
        'dringend' => false, 'akut' => false, 'unverz' => null, 'unterbrochen' => false, 'dienst' => false, 'unzeit' => null, 'nacht_n' => false, 'samstag' => false, 'unzeit_aok' => null, 'ek_sperre' => null, 'kvdienst' => null,
        'goae_fenster' => null, 'goae_frei' => null, 'goae_nacht' => false,
        // Weg
        'km' => null, 'zone_kvb' => null, 'zone_hzv' => null, 'zone_goae' => null,
        // Patient, Heim, Genehmigungen
        'palliativ' => false, 'sapv' => false, 'anlage30' => false, 'geri' => null, 'assess_quartale' => null, 'chronisch' => null, 'betreuarzt' => null, 'koop' => false, 'koop_vertrag' => false, 'koord' => false, 'koop_hzv' => null,
        'genehm_naepa' => false, 'naepa_datum' => false, 'genehm_38' => null, 'genehm_anlage30' => false, 'quali_geri' => false, 'verah_ok' => false, 'verah_patient' => null, 'tele' => false,
        // Was die Person am Besuch angibt
        'minuten' => null, 'anlass' => '', 'transport' => 0, 'verweilen' => 0, 'einweisung' => false, 'sapv_verordnung' => '', 'anforderung' => null, 'fallkonferenz' => false, 'visite' => null, 'bezugsperson' => false, 'untersuchung' => '',
        'konsil' => false, 'telemedizin' => null, 'arztkontakt' => null, 'kontakt' => null, 'versorgung' => null, 'faktor' => 2.3, 'faktor_technik' => 1.8];

    /** Angaben am Besuch, die jemand anklickt (Ziffernmerker::angaben); alles andere rechnet diese Klasse selbst. */
    public const ANGABEN = ['unverz' => 'ja', 'unterbrochen' => 'ja', 'dienst' => 'ja', 'minuten' => 'zahl', 'anlass' => ['', 'gespraech'], 'transport' => 'zahl', 'verweilen' => 'zahl', 'einweisung' => 'ja', 'sapv_verordnung' => ['', 'erste', 'folge'],
        'anforderung' => 'ja', 'fallkonferenz' => 'ja', 'visite' => 'ja', 'bezugsperson' => 'ja', 'untersuchung' => ['', '6', '7', '8'], 'konsil' => 'ja', 'telemedizin' => 'ja', 'arztkontakt' => 'ja', 'kontakt' => ['', 'erster', 'weiterer', 'einziger'],
        'versorgung' => 'ja', 'chronisch' => 'ja', 'genehm_38' => 'ja', 'koop_hzv' => 'ja', 'personal' => 'ja', 'kreis' => ['', 'erster', 'haushalt', 'fremd', 'betreut', 'wg', 'heim'], 'faktor' => 'faktor', 'faktor_technik' => 'faktor'];

    /** GOÄ-Stufen als Nummer 1–5 in der Reihenfolge von Entfernung::GOAE. */
    private static function stufe(array $stufen, float $m): int { foreach ($stufen as $i => [$bis]) if ($bis === null || $m <= $bis) return $i + 1; return count($stufen); }

    // ---- Uhrzeit --------------------------------------------------------------------------------------------------------------

    /**
     * Zeitfenster nach EBM, HZV, GOÄ und Bereitschaftsdienst. $feiertag = gesetzlicher Feiertag am angegebenen Tag (J-M-T).
     * @param callable(string):bool $feiertag
     */
    public static function zeiten(\DateTimeImmutable $t, callable $feiertag, int $minuten = 0): array {
        $tag = $t->format('Y-m-d'); $md = $t->format('m-d'); $w = (int)$t->format('N'); $h = (int)$t->format('G') + (int)$t->format('i') / 60;
        $f = $feiertag($tag);
        $fest = $md === '12-24' || $md === '12-31';                          // im EBM und in den HZV-Verträgen wie Feiertage, in der GOÄ nicht
        $frei = $w >= 6 || $f || $fest;
        $morgen = $t->modify('+1 day')->format('Y-m-d');
        $abendVorher = $h >= 18 && ($feiertag($morgen) || in_array($t->modify('+1 day')->format('m-d'), ['12-24', '12-31'], true));
        $fruehNachher = $h < 8 && (($g = $t->modify('-1 day')) && ($feiertag($g->format('Y-m-d')) || in_array($g->format('m-d'), ['12-24', '12-31'], true)));
        // Bereitschaftsdienst nach § 9 der Ordnung der KVB: Mo, Di, Do 18–8, Mi und Fr ab 13, Wochenende, Feiertage (ab 18 Uhr am Vortag), 24. und 31.12.
        $kvdienst = $frei || $h < 8 || $h >= 18 || ($h >= 13 && ($w === 3 || $w === 5));
        // Liste im Vertrag der Ersatzkassen: Fr 13 bis Mo 8, Mi 13 bis Do 8, Feiertage ab dem Vorabend, 24. und 31.12., Faschingsdienstag; Mo-, Di- und Donnerstagabend fehlen dort
        $ek = $frei || $abendVorher || $fruehNachher || ($w === 5 && $h >= 13) || ($w === 1 && $h < 8) || ($w === 3 && $h >= 13) || ($w === 4 && $h < 8) || $tag === Zeiten::plus(Feiertage::ostern((int)$t->format('Y')), -47);
        $fenster = static fn(float $x): string => $x >= 22 || $x < 6 ? 'G' : ($x >= 20 || $x < 8 ? 'F' : '');
        $ende = $t->modify('+' . max(0, $minuten - 1) . ' minutes');                 // Ragt der Besuch in ein höheres Fenster oder in einen Feiertag, zählt dieses
        $a = $fenster($h); $b = $fenster((int)$ende->format('G') + (int)$ende->format('i') / 60);
        return ['tag' => $tag, 'uhr' => $t->format('H:i'), 'wann' => ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'][$w] . ($f ? ' (Feiertag)' : '') . ', ' . $t->format('H:i') . ' Uhr',
            'unzeit' => $h >= 22 || $h < 7 ? 2 : ($frei ? ($h >= 19 ? 2 : 1) : ($h >= 19 ? 1 : 0)), 'nacht_n' => $h >= 19 || $h < 7, 'samstag' => $w === 6 && $h >= 7 && $h < 19,
            'unzeit_aok' => $w === 7 || $f || $fest || $h >= 19 || $h < 7 || ($w === 6 && $h >= 14), 'ek_sperre' => $ek, 'kvdienst' => $kvdienst || $abendVorher || $fruehNachher,
            'goae_fenster' => $a === 'G' || $b === 'G' ? 'G' : ($a ?: $b), 'goae_frei' => $w >= 6 || $f || (int)$ende->format('N') >= 6 || $feiertag($ende->format('Y-m-d')), 'goae_nacht' => $h >= 20 || $h < 8];
    }

    // ---- Andere Besuche derselben Fahrt ---------------------------------------------------------------------------------------

    /**
     * Wer ist dieser Patient auf der Fahrt: der erste im Haus oder ein weiterer, und wie wohnen beide zueinander?
     *   erster | haushalt | heim | heim_ohne (Heim ohne Pflegepersonal) | fremd (anderer Haushalt im selben Haus) | betreut (andere Wohnung im betreuten Wohnen) | wg |
     *   gemischt (EBM: vorher im Haushalt oder Heim nur Patienten, die nicht über die KVB laufen) | anderer (HZV, GOÄ: vorher nur Patienten mit anderer Versicherung) | station (HZV: erster dieses Vertrags auf der Station)
     * @param array{ort:string, tuer:string, stock:string, bereich:int} $ich
     * @param list<array{system:string, ort:string, tuer:string, stock:string, bereich:int}> $vorher Besuche derselben Person im selben Haus auf derselben Fahrt, der führende zuerst
     * @return array{kreis:?string, weg:string, erster_station:bool}
     */
    public static function kreis(string $system, array $ich, array $vorher, bool $personal, bool $stationen, bool $auskunft): array {
        $o = ['kreis' => 'erster', 'weg' => 'neu', 'erster_station' => false];
        if (!$vorher) return $o;
        $wie = static fn(array $v): ?string => match (true) {
            $ich['ort'] === 'heim' || $v['ort'] === 'heim' => $ich['ort'] === $v['ort'] ? ($personal ? 'heim' : 'heim_ohne') : 'betreut',
            $ich['ort'] === '' || $v['ort'] === '' => null,
            $ich['ort'] === 'betreut' || $v['ort'] === 'betreut' => $ich['tuer'] !== '' && $ich['tuer'] === $v['tuer'] && $ich['stock'] === $v['stock'] ? 'haushalt' : 'betreut',
            $ich['ort'] !== $v['ort'] => 'fremd',
            $ich['ort'] === 'wg' => 'wg',
            $ich['ort'] === 'haushalt' => ($ich['tuer'] !== '' && $v['tuer'] !== '' && $ich['tuer'] !== $v['tuer']) || ($ich['stock'] !== '' && $v['stock'] !== '' && $ich['stock'] !== $v['stock']) ? 'fremd' : 'haushalt',
            default => 'fremd',
        };
        $rang = ['haushalt' => 0, 'heim' => 1, 'heim_ohne' => 2, 'wg' => 3, 'betreut' => 4, 'fremd' => 5];
        $enger = static function (array $liste) use ($wie, $rang): ?string {
            $alle = array_map($wie, $liste);
            if (in_array(null, $alle, true)) return null;
            usort($alle, static fn(string $a, string $b): int => $rang[$a] <=> $rang[$b]);
            return $alle[0];
        };
        $gleiche = array_values(array_filter($vorher, static fn(array $v): bool => $v['system'] === $system));
        $o['weg'] = 'unklar';
        if ($system === 'ebm') {
            $k = $enger($gleiche ?: $vorher);
            if ($gleiche) $o['weg'] = 'mit';
            elseif (in_array($k, ['haushalt', 'heim', 'heim_ohne', 'wg'], true)) $k = 'gemischt';
            $o['kreis'] = $k;
            $o['erster_station'] = $k === 'heim' && $stationen && $ich['bereich'] > 0 && !in_array($ich['bereich'], array_column($gleiche, 'bereich'), true);
            return $o;
        }
        if ($system === 'goae') return ['kreis' => $gleiche ? $enger($gleiche) : (($k = $enger($vorher)) === 'haushalt' ? 'anderer' : ($k === 'heim_ohne' ? 'heim' : $k))] + $o;
        if ($gleiche) {
            $k = $enger($gleiche);
            if ($k === 'heim_ohne') $k = 'heim';
            if ($k === 'heim' && $stationen && $ich['bereich'] > 0 && !in_array($ich['bereich'], array_column($gleiche, 'bereich'), true)) $k = 'station';
            return ['kreis' => $k] + $o;
        }
        $k = $enger($vorher);
        return ['kreis' => $k === 'haushalt' ? 'anderer' : ($k === null ? null : 'erster')] + $o;
    }

    // ---- Zusammensetzen -------------------------------------------------------------------------------------------------------

    /**
     * @param array{system:string, id?:int, von:string, zeit:?\DateTimeImmutable, bestellt?:?\DateTimeImmutable, dringend?:bool, alter?:?int, ort?:string, tuer?:string, stock?:string, bereich?:int, meter?:?float, zone?:string,
     *   patient?:array, heim?:?array, person?:array, vorher?:list<array>, haus?:int, sprechzeit?:bool, zweiter?:bool, assess?:string, angaben?:array} $r
     * @param callable(string):bool $feiertag
     */
    public static function rechnen(array $r, callable $feiertag): array {
        $a = $r['angaben'] ?? []; $p = ($r['patient'] ?? []) + Besuchsdaten::leer(); $w = ($r['person'] ?? []) + Besuchsdaten::PERSON; $h = $r['heim'] ?? null;
        $t = $r['zeit'] ?? null;
        $l = ['system' => $r['system'], 'besuch_id' => (int)($r['id'] ?? 0), 'von' => $r['von'] !== '' ? $r['von'] : null, 'alter' => $r['alter'] ?? null] + ($t ? self::zeiten($t, $feiertag, (int)($a['minuten'] ?? 0)) : []) + self::LEER;
        $tag = $l['tag'];
        $ab = static fn(string $d): bool => $d !== '' && $tag !== '' && $d <= $tag;
        // Ort und Fahrt
        $l['ort'] = ($r['ort'] ?? '') !== '' ? $r['ort'] : 'wohnung';
        $l['personal'] = $l['ort'] === 'heim' ? ($h === null || $h['personal'] > 0) : ($l['ort'] === 'betreut' ? ($a['personal'] ?? null) : false);
        $l['auskunft'] = $h !== null && $ab($h['auskunft']);
        $vorher = $r['vorher'] ?? [];
        $l = self::kreis($r['system'], ['ort' => $r['ort'] ?? '', 'tuer' => $r['tuer'] ?? '', 'stock' => $r['stock'] ?? '', 'bereich' => $r['bereich'] ?? 0], $vorher, $l['personal'] === true, $h !== null && $h['stationen'] > 0, $l['auskunft']) + $l;
        if (($a['kreis'] ?? '') !== '') { $l['kreis'] = $a['kreis']; if ($a['kreis'] === 'erster') { $l['weg'] = 'neu'; $l['erster_station'] = false; } elseif (!$vorher) $l['weg'] = $r['system'] === 'ebm' ? 'mit' : 'unklar'; }
        $l['anteil_n'] = max(1, (int)($r['haus'] ?? 1));
        $l['zweiter'] = !empty($r['zweiter']);
        // Dringlichkeit: Die Uhrzeit allein begründet sie nie
        $best = $r['bestellt'] ?? null;
        $l['dringend'] = !empty($r['dringend']);
        $l['akut'] = $l['dringend'] ? ($best && $t ? $best->format('Y-m-d') === $tag : null) : false;
        $l['einzeln'] = $l['dringend'] && $vorher && isset($vorher[0]['zeit']) && $best ? $best < $vorher[0]['zeit'] : ($l['dringend'] ? null : false);
        $l['unverz'] = $l['dringend'] ? ($a['unverz'] ?? null) : false;
        $l['dienst'] = !empty($a['dienst']);
        $l['unterbrochen'] = $l['dringend'] ? ($a['unterbrochen'] ?? (!empty($r['sprechzeit']) ? null : false)) : false;
        // Weg
        if (($r['meter'] ?? null) !== null) {
            $l['km'] = $r['meter'] / 1000;
            $zonen = Entfernung::zonen($tag);
            $l['zone_kvb'] = Entfernung::stufe($zonen['kvb'], $r['meter']) ?: null;
            $l['zone_hzv'] = substr(Entfernung::stufe($zonen['hzv'], $r['meter']), 0, 1) ?: null;
            $l['zone_goae'] = self::stufe(Entfernung::GOAE, $r['meter']);
        } elseif (($r['zone'] ?? '') !== '') $l['zone_kvb'] = $r['zone'];
        // Patient
        $l['palliativ'] = $ab($p['palliativ']);
        $l['sapv'] = $l['palliativ'] && $p['sapv'] > 0;
        $l['anlage30'] = $l['palliativ'] && $p['anlage30'] > 0;
        $l['betreuarzt'] = $p['betreuarzt'] > 0;
        $l['geri'] = match (true) {
            $p['geri'] === 'demenz' => true, $l['alter'] === null => null, $l['alter'] < 70 => false, $p['geri'] === 'syndrom' || $p['pflegegrad'] === 1 => true, $p['geri'] === 'nein' && $p['pflegegrad'] === 0 => false, default => null,
        };
        $l['chronisch'] = $a['chronisch'] ?? (($p['chronisch'] ?? 0) > 0 ? true : null);          // Kennzeichen aus der Akte; eine Angabe am Besuch geht vor
        if (($r['assess'] ?? '') !== '' && $tag !== '') $l['assess_quartale'] = max(0, Ziffern::quartal($tag) - Ziffern::quartal($r['assess']));
        // Heim mit Kooperationsvertrag
        if ($h !== null && $tag !== '') {
            $v = Besuchsdaten::vertrag($h, $tag);
            [$l['koop'], $l['koop_vertrag'], $l['koord']] = [$v === 'gilt', $v === 'gilt' || $v === 'ohne', $h['koord'] > 0];
        }
        $l['koop_hzv'] = $a['koop_hzv'] ?? null;
        // Genehmigungen der besuchenden Person
        [$l['genehm_naepa'], $l['naepa_datum']] = [$ab($w['naepa']), $w['naepa'] !== ''];
        $l['genehm_38'] = $a['genehm_38'] ?? null;
        $l['genehm_anlage30'] = $ab($w['palli_kvb']);
        $l['quali_geri'] = $w['geri'];
        $l['verah_ok'] = $ab($w['verah']) && Ziffern::quartal($w['verah']) < Ziffern::quartal($tag);          // „erst ab dem Quartal nach der Meldung“
        $l['tele'] = $ab($w['tele']);
        $l['verah_patient'] = $l['palliativ'] || $l['geri'] === true || $l['chronisch'] === true ? true : ($l['chronisch'] === false && $l['geri'] === false ? false : null);
        // Angaben am Besuch
        foreach (['minuten', 'anlass', 'transport', 'verweilen', 'einweisung', 'sapv_verordnung', 'anforderung', 'fallkonferenz', 'visite', 'bezugsperson', 'untersuchung', 'konsil', 'telemedizin', 'arztkontakt', 'kontakt', 'versorgung', 'faktor', 'faktor_technik'] as $k)
            if (isset($a[$k]) && ($a[$k] !== '' || self::LEER[$k] === '')) $l[$k] = $a[$k];
        return $l;
    }

    /** Alter in vollendeten Jahren am Besuchstag; null = Geburtsdatum fehlt. */
    public static function alter(string $geburt, string $tag): ?int {
        if (preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $geburt, $g) !== 1 || $tag === '' || $geburt > $tag) return null;
        return (int)substr($tag, 0, 4) - (int)$g[1] - (substr($tag, 5) < "$g[2]-$g[3]" ? 1 : 0);
    }

    /** Rechenweg der Versicherung: '' = nicht eingetragen (HZV ohne Vertrag zählt dazu). */
    public static function system(string $versicherung, string $hzv): string {
        return match ($versicherung) { 'gesetzlich' => 'ebm', 'privat' => 'goae', 'hzv' => $hzv !== '' ? "hzv-$hzv" : '', default => '' };
    }
}
