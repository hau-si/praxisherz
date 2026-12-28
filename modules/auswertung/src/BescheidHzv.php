<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Abrechnungsnachweis der HÄVG. Aufbau: Buchungen, Verwaltungskostenrechnung, Detailübersichten, Behandlungsfälle, Leistungsbegrenzungen, Hinweise, bis zu drei Listen mit Namen von Patienten, Stammdaten, Qualitätsmerkmale.
 * Aus den Listen wird gezählt: je bekannter Leistung und bekanntem Grund Anzahl und Summe. Name, Geburtsdatum, Versichertennummer und Tag der Leistung stehen nie in „daten“.
 * Nur für abgelehnte Leistungen mit Wert und fehlende Einschreibungen gehen Name und Geburtsdatum als „leute“ im Arbeitsspeicher an Nachmelden, das damit den Patienten im Verzeichnis sucht.
 */
final class BescheidHzv {
    private const M = Bescheid::GELD, N = Bescheid::GANZ;
    /** Gründe, bei denen es um die Einschreibung geht */
    private const EINSCHREIBUNG = ['nicht_dabei', 'ausgeschrieben'];
    /** Überschrift (eine ganze Zeile) → Abschnitt; was hier nicht steht, beendet keinen Abschnitt und wird nicht gelesen */
    private const TEILE = ['ABRECHNUNGSNACHWEIS' => 'kopf', 'VERWALTUNGSKOSTENRECHNUNG' => '', 'DETAILÜBERSICHT' => 'detail', 'ÜBERSICHT BEHANDLUNGSFÄLLE' => 'faelle', 'LEISTUNGSBEGRENZUNGEN' => 'grenzen', 'ABRECHNUNGSHINWEISE' => '', 'QUOTENBERECHNUNG' => '', 'Fehlerhafte Abrechnungspositionen' => 'liste:fehler',
        'Zurückgehaltene Abrechnungspositionen' => 'liste:zurueck', 'Korrigierte Abrechnungspositionen' => 'liste:korrektur', 'STAMMDATENBLATT' => '', 'QUALITÄTSMERKMALDATENBLATT' => 'merkmale'];

    /** @param list<string> $seiten @param array<string, array<string,mixed>> $vertraege Regelwerk::nachweise() @return array{art:string, vertrag:string, quartal:string, datum:string, stelle:string, lanr:string, arzt:string, daten:array<string,mixed>, leute:list<array<string,mixed>>} */
    public static function lesen(array $seiten, array $vertraege): array {
        $text = implode("\n", $seiten); [$q, $v] = [self::quartal($text), self::vertrag($text, $vertraege)]; $x = $vertraege[$v];
        $buch = Bescheid::buch(array_column($x['zeilen'], 'texte', 'id')); $gruende = Bescheid::buch(array_map(static fn(string $t): array => [$t], array_column($x['gruende'], 'text', 'id')));
        $teile = []; $wo = '';
        foreach ($seiten as $nr => $s) foreach (explode("\n", $s) as $z) {
            $t = trim((string)preg_replace('/\s+/u', ' ', $z)); if ($t === '') continue;
            if (isset(self::TEILE[$t])) { $wo = self::TEILE[$t]; continue; }
            if ($wo !== '') $teile[$wo][] = [$z, $nr + 1];
        }
        $d = self::detail($teile['detail'] ?? [], $buch, Regelwerk::ziffern()); $b = self::buchung($teile['kopf'] ?? [], $q); $fehler = [...$b['fehler'], ...$d['fehler']];
        if (!$d['summen']) throw new \InvalidArgumentException('Auf diesem Nachweis fehlt die Detailübersicht. Bitte das vollständige PDF nehmen. Es wurde nichts übernommen.');
        unset($b['fehler']); $faelle = self::faelle($teile['faelle'] ?? []);
        $hinweise = array_keys(array_filter(['seiten' => self::lueckenhaft($text), 'seite1' => $b['leistung'] !== ($d['summen']['leistung'] ?? 0) || $b['impfung'] !== ($d['summen']['impfung'] ?? 0), 'faelle' => !isset($faelle[$q])]));
        $listen = $leute = []; foreach (['fehler', 'zurueck', 'korrektur'] as $n) if (isset($teile["liste:$n"])) { $l = self::liste($teile["liste:$n"], $buch, $gruende); if ($n === 'fehler') $leute = self::leute($l['zeilen'], array_column($x['zeilen'], null, 'id'), $q); unset($l['zeilen']); $listen[$n] = $l; }
        return ['art' => 'hzv', 'vertrag' => $v, 'quartal' => $q, 'datum' => preg_match('/Rechnungs- und Leistungsdatum:\s*(\d\d\.\d\d\.20\d\d)/u', $text, $m) ? Bescheid::tag($m[1]) : '', ...BescheidTeile::ausHzv($text), 'arzt' => BescheidTeile::arztIm($text), 'daten' => ['fehler' => array_values(array_unique($fehler)), 'hinweise' => $hinweise, 'buchung' => $b,
            'obergrenze' => preg_match('/Versicherten\s+von\s+(' . self::M . ')\s*€\s+überschritten/u', $text, $m) ? Bescheid::cent($m[1]) : null, 'obergrenzen' => self::obergrenzen($text, $x['kassen']), 'zeilen' => $d['zeilen'], 'unbekannt' => $d['unbekannt'], 'summen' => $d['summen'],
            'faelle' => $faelle, 'verah' => self::verah($teile['grenzen'] ?? [], $q), 'listen' => $listen, 'qm' => self::qualitaet($teile['merkmale'] ?? [], $x['qm'] ?? [])], 'leute' => $leute];
    }

    /** Der längste Treffer gilt: „BAHN-BKK“ geht vor „BKK“ */
    private static function vertrag(string $text, array $vertraege): string {
        preg_match_all('/^\s*Hausarztzentrierte Versorgung\s+(\S.*)$|^\s*(?:Vertragsleistung|Impfung)\s+HZV\s+(\S.*)$/mu', $text, $m); $l = array_map(static fn(string $a, string $b): string => ' ' . trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($a . ' ' . $b))) . ' ', $m[1], $m[2]);
        $best = []; $lang = 0;
        foreach ($vertraege as $v => $x) foreach ($x['erkennung'] as $t) {
            $t = ' ' . trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($t))) . ' ';
            foreach ($l as $z) if (str_contains($z, $t) && strlen($t) >= $lang) { if (strlen($t) > $lang) $best = []; $lang = strlen($t); $best[(string)$v] = true; }
        }
        if (count($best) !== 1) throw new \InvalidArgumentException('Diesen HZV-Vertrag kennt Praxisherz noch nicht. Es wurde nichts übernommen.');
        return (string)array_key_first($best);
    }
    /** „Seite 3 von 14“ am Fuß jeder Seite: Fehlt eine? */
    private static function lueckenhaft(string $text): bool {
        preg_match_all('/\bSeite\s+(\d{1,3})\s+von\s+(\d{1,3})\s*$/mu', $text, $m); if (!$m[1]) return false;
        return count(array_unique(array_map('intval', $m[1]))) < max(array_map('intval', $m[2]));
    }
    private static function quartal(string $text): string {
        preg_match_all('/Abrechnungsnachweis für das Quartal\s+([1-4])\/(20\d\d)|QUARTAL:\s+([1-4])\/(20\d\d)/iu', $text, $m, PREG_SET_ORDER); $l = [];
        foreach ($m as $x) $l[isset($x[4]) ? "$x[4]-$x[3]" : "$x[2]-$x[1]"] = true;
        if (count($l) !== 1) throw new \InvalidArgumentException(count($l) > 1 ? 'In der Datei stehen Nachweise für mehrere Quartale. Bitte jeden Nachweis als eigene Datei nehmen.' : 'Auf dem Nachweis ist kein Quartal zu erkennen.');
        return (string)array_key_first($l);
    }

    /** „Die Obergrenzen betragen 80,00 € bei der A, 81,00 € bei der B und C“: je Kasse eine, nur für Kassen aus dem Paket. @param list<string> $kassen @return array<string,int> Kasse → Cent */
    private static function obergrenzen(string $text, array $kassen): array {
        if (!preg_match('/Obergrenzen\s+betragen\s(.{1,600}?)\.\s/su', $text . "\n", $m) || !preg_match_all('/(?<![\d.,])(' . self::M . ')\s*€(.*?)(?=(?<![\d.,])(?:' . self::M . ')\s*€|$)/su', $m[1], $l, PREG_SET_ORDER)) return [];
        $aus = []; foreach ($l as $x) foreach ($kassen as $k) if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($k, '/') . '(?![\p{L}\p{N}])/iu', $x[2])) $aus[$k] = Bescheid::cent($x[1]);
        return $aus;
    }

    // ---- Seite 1
    /** @param list<array{0:string, 1:int}> $zeilen @return array<string,mixed> */
    private static function buchung(array $zeilen, string $q): array {
        $b = ['leistung' => 0, 'impfung' => 0, 'vk' => 0, 'satz' => null, 'abschlag' => 0, 'kuerzung' => 0, 'kuerzung_frueher' => [], 'offen' => 0, 'schluss' => 0, 'gesamt' => null, 'unbekannt' => 0, 'fehler' => []]; $an = false; $rest = ''; $soll = $haben = 0; $allein = null;
        foreach ($zeilen as [$z]) {
            if (!$an) { $an = preg_match('/^\s*Buchungstext\b/u', $z) === 1; continue; }
            preg_match_all('/(?<![\d.,])(' . self::M . ')\s*€/u', $z, $m); $g = array_map(Bescheid::cent(...), $m[1]); $t = trim($rest . ' ' . trim($z)); if (!$g) { $rest = mb_substr($t, 0, 300); continue; }
            $rest = ''; $c = end($g);
            if ($b['gesamt'] === null && preg_match('/^Gesamtsumme\b/u', $t) && count($g) === 2) { $b['gesamt'] = $g; $an = false; }
            elseif (preg_match('/^Vertragsleistung\s+HZV\b/u', $t)) { $b['leistung'] += $c; $haben += $c; }
            elseif (preg_match('/^Impfung\s+HZV\b/u', $t)) { $b['impfung'] += $c; $haben += $c; }
            elseif (preg_match('/^Verwaltungskosten\s+(\d{1,2},\d\d)\s*%\s+auf\b/u', $t, $x) && count($g) === 2) { $b['satz'] = Bescheid::cent($x[1]); $b['vk'] += $c; $soll += $c; }
            elseif (preg_match('/^\d{1,2}\.\s*Abschlag für Quartal\b/u', $t)) { $b['abschlag'] += $c; $soll += $c; }
            elseif (preg_match('/^Kürzung aufgrund vertraglicher Obergrenze\b(?:.*?\bQ([1-4])\/(20\d\d))?/u', $t, $x)) { $soll += $c; $von = isset($x[2]) ? "$x[2]-$x[1]" : $q; if ($von === $q) $b['kuerzung'] += $c; else $b['kuerzung_frueher'][$von] = ($b['kuerzung_frueher'][$von] ?? 0) + $c; }      // Nachträge gelten ihrem eigenen Quartal
            elseif (preg_match('/^Offener Zahlungsbetrag aus früheren Abrechnungen\b/u', $t)) { $b['offen'] += $c; $soll += $c; }
            elseif (preg_match('/^Schlusszahlung\b/u', $t)) { $b['schluss'] = $c; $soll += $c; }
            elseif (preg_match('/^Schlussforderung\b/u', $t)) { $b['schluss'] = -$c; $haben += $c; }
            elseif (preg_match('/^' . '(?:' . self::M . ')\s*€$/u', $t)) $allein = $c;      // der Betrag der Schlusszahlung kann in einer eigenen Zeile stehen
            else $b['unbekannt']++;
        }
        if ($b['schluss'] === 0 && $allein !== null) { $b['schluss'] = $allein; $soll += $allein; }
        if ($b['gesamt'] === null || $b['unbekannt'] > 0 || $soll !== $b['gesamt'][0] || $haben !== $b['gesamt'][1]) $b['fehler'][] = 'buchung';
        $b['gesamt'] = $b['gesamt'][1] ?? null;
        return $b;
    }

    // ---- Detailübersicht
    /** @param list<array{0:string, 1:int}> $zeilen @param array<string,string> $buch @param array<array-key, true> $ziffern @return array{zeilen:list<array<string,mixed>>, unbekannt:list<array<string,mixed>>, summen:array<string,int>, fehler:list<string>} */
    private static function detail(array $zeilen, array $buch, array $ziffern): array {
        $aus = ['zeilen' => [], 'unbekannt' => [], 'summen' => [], 'fehler' => []]; $art = $q = ''; $l = []; $zwischen = 0;
        $fertig = static function (?int $soll) use (&$l, &$aus, &$art, &$q, &$zwischen, $buch, $ziffern): void {
            $summe = 0; $u = [0, 0];
            foreach (Bescheid::verbinden($l, $buch, $ziffern) as [$id, [$n, $vers, $einzel, $betrag, $korr]]) {
                $summe += $betrag;
                if ($id === '') { $u[0]++; $u[1] += $betrag; } else $aus['zeilen'][] = ['art' => $art, 'q' => $q, 'id' => $id, 'n' => $n, 'vers' => $vers, 'einzel' => $einzel, 'betrag' => $betrag] + ($korr ? ['korr' => true] : []);
            }
            if ($u[0] > 0) $aus['unbekannt'][] = ['art' => $art, 'q' => $q, 'n' => $u[0], 'betrag' => $u[1]];
            if ($soll === null ? $l !== [] && array_filter(array_column($l, 1)) : $summe !== $soll) $aus['fehler'][] = 'zwischensumme';
            $zwischen += $soll ?? $summe; $l = [];
        };
        foreach ($zeilen as [$z]) {
            if (preg_match('/^\s*Detailübersicht\s+(\S.*?)\s*$/u', $z, $m)) { $neu = ['vertragsleistung' => 'leistung', 'impfung' => 'impfung'][Bescheid::norm($m[1])] ?? 'sonst'; if ($neu === $art && $q !== '') continue; if ($l && $art !== '') $fertig(null); $art = $neu; $q = ''; $l = []; continue; }      // auf der Folgeseite kann der Titel noch einmal stehen, auch mit dem Quartal
            if (preg_match('/^\s*Leistungsquartal\s+([1-4])\/(20\d\d)\s*$/u', $z, $m)) { if ($q === "$m[2]-$m[1]") continue; if ($q !== '' && array_filter(array_column($l, 1))) $fertig(null); $q = "$m[2]-$m[1]"; $l = []; continue; }
            if ($art === '' || $q === '') continue;
            if (preg_match('/^\s*(Zwischensumme|Gesamtsumme)\s+(' . self::M . ')\s*€\s*$/u', $z, $m)) {
                if ($m[1] === 'Zwischensumme') { $fertig(Bescheid::cent($m[2])); continue; }
                if (array_filter(array_column($l, 1))) $fertig(null);
                if ($zwischen !== ($s = Bescheid::cent($m[2]))) $aus['fehler'][] = 'gesamtsumme';
                $aus['summen'][$art] = ($aus['summen'][$art] ?? 0) + $s; $zwischen = 0; $q = ''; $l = []; continue;
            }
            if (preg_match('/^\s*(.*?)\s*(?<!\S)(' . self::N . ')\s+(' . self::N . ')\s+(' . self::M . ')\s*€\s+(' . self::M . ')\s*€\s*$/u', $z, $m)) {
                $korr = 0; $t = (string)preg_replace('/^(?:Korr:|Storno)\s*/u', '', $m[1], 1, $korr);
                $l[] = [$t, [Bescheid::ganz($m[2]), Bescheid::ganz($m[3]), Bescheid::cent($m[4]), Bescheid::cent($m[5]), $korr > 0]];
            } elseif (str_contains($z, '€')) $aus['fehler'][] = 'unlesbar';
            elseif (!preg_match('/^\s*(?:Dokumentnummer|HÄVG-ID|LANR|QUARTAL|Seite)\b/u', $z)) $l[] = [(string)preg_replace('/^(?:Korr:|Storno)\s*/u', '', trim($z)), null];
        }
        if ($q !== '') $aus['fehler'][] = 'gesamtsumme';
        return $aus;
    }

    // ---- Fälle, Begrenzungen, Merkmale
    /** @return array<string, array{0:int,1:int,2:int,3:int}> Quartal → Fälle Eingeschriebener, Vertretung und Zielauftrag, gesamt, Eingeschriebene */
    private static function faelle(array $zeilen): array {
        $aus = [];
        foreach ($zeilen as [$z]) if (preg_match('/^\s*([1-4])\/(20\d\d)\s+(' . self::N . ')\s+(' . self::N . ')\s+(' . self::N . ')\s+(' . self::N . ')\s*$/u', $z, $m)) $aus["$m[2]-$m[1]"] = array_map(Bescheid::ganz(...), array_slice($m, 3));
        return $aus;
    }
    /** Gemeldete VERAH-Stellen im Quartal des Nachweises */
    private static function verah(array $zeilen, string $q): ?int {
        $hier = false;
        foreach ($zeilen as [$z]) if (preg_match('/^\s*Leistungsquartal\s+([1-4])\/(20\d\d)\s*$/u', $z, $m)) $hier = "$m[2]-$m[1]" === $q; elseif ($hier && preg_match('/Anzahl der VERAH-Stellen \(in BSNR\)\s+(\d{1,2})\s*$/u', $z, $m)) return (int)$m[1];
        return null;
    }
    /**
     * Alle bekannten Qualitätsmerkmale mit ihrem Zeitraum, auch die nicht gemeldeten (ab = ''); ein leeres bis heißt offen. Gelesen wird nur, was wörtlich im Paket des Vertrags steht.
     * @param list<array<string,mixed>> $bekannt „merkmale“ des Vertrags @return list<array{0:string, 1:string, 2:string, 3:string, 4:string}> [Qualifikation, arzt|partner|geraet, ab, bis, anderer Vertrag oder '']
     */
    private static function qualitaet(array $zeilen, array $bekannt): array {
        $je = $aus = []; foreach ($bekannt as $m) foreach ($m['texte'] ?? [] as $t) $je[Bescheid::norm($t)] = [$m['ist'], $m['vertrag'] ?? ''];
        foreach ($zeilen as [$z]) {
            if (!preg_match('/^\s*\d{1,2}\s+(\S.*?)\s+(\d\d\.\d\d\.\d{4}|-{3,})\s+(offen|\d\d\.\d\d\.\d{4}|-{3,})\s*$/u', $z, $m)) continue;
            $wer = preg_match('/\((persönlich|Praxispartner|Gerätegemeinschaft)\)\s*$/u', $m[1], $w) ? ['persönlich' => 'arzt', 'Praxispartner' => 'partner', 'Gerätegemeinschaft' => 'geraet'][$w[1]] : 'arzt';
            $id = $je[Bescheid::norm((string)preg_replace('/\s*\((?:persönlich|Praxispartner|Gerätegemeinschaft)\)\s*$/u', '', $m[1]))] ?? null; if ($id === null) continue;
            $ab = Bescheid::tag($m[2]); $bis = Bescheid::tag($m[3]); $aus[] = [$id[0], $wer, $ab, $ab === '' ? '' : $bis, $id[1]];
        }
        return $aus;
    }

    // ---- Listen mit Namen
    /** Eine Position ist eine Zeile mit zwei Tagen (Geburtsdatum, Leistung). Gezählt wird nur, was hinter dem zweiten steht, und der Grund darunter; zeilen: dazu Name und Geburtsdatum, nur für leute(). Eine Ziffer allein genügt hier nie, dahinter könnte ein Name stehen: Die ganze Bezeichnung gehört ins Paket. @return array{zeilen:list<array<string,mixed>>, n:int, betrag:int, seiten:list<int>, sicher:bool, gruppen:list<array{l:string, g:string, n:int, betrag:int}>} */
    private static function liste(array $zeilen, array $buch, array $gruende): array {
        $l = []; $seiten = []; $nr = 0;
        foreach ($zeilen as [$z, $seite]) {
            if (preg_match('/^(\s*\d{1,4}(?=\s))?(.*?)(\d\d\.\d\d\.\d{4}).*(\d\d\.\d\d\.\d{4})\s*(.*?)\s*$/u', $z, $m)) {
                $nr = max($nr, (int)$m[1]); $betrag = 0; $t = (string)preg_replace('/^(?:Korr:|Storno)\s*/u', '', $m[5]);
                if (preg_match('/^(.*?)\s*(?<!\S)(' . self::M . ')(?:\s*€)?$/u', $t, $x)) { $t = $x[1]; $betrag = Bescheid::cent($x[2]); }
                $l[] = [Bescheid::kennung($t, $buch, true), '', $betrag, ['n' => (string)preg_replace('/\s+/u', ' ', trim($m[2])), 'd' => preg_match('/^(\d\d)\.(\d\d)\.((?:19|20)\d\d)$/D', $m[3], $x) && checkdate((int)$x[2], (int)$x[1], (int)$x[3]) ? "$x[3]-$x[2]-$x[1]" : '', 'voll' => preg_match('/\s{3,}$/u', $m[2]) !== 1, 'tag' => Bescheid::tag($m[4]), 'seite' => $seite]]; $seiten[$seite] = true;
            } elseif ($l && !preg_match('/^\s*(?:Dokumentnummer|HÄVG-ID|LANR|QUARTAL|Seite|Nr\.|Hausarztzentrierte)\b/u', $z)) $l[count($l) - 1][1] = mb_substr($l[count($l) - 1][1] . ' ' . trim($z), 0, 600);
        }
        $aus = ['n' => count($l), 'betrag' => array_sum(array_column($l, 2)), 'seiten' => array_keys($seiten), 'sicher' => $nr === count($l), 'gruppen' => [], 'zeilen' => []]; $je = [];
        foreach ($l as [$id, $grund, $betrag, $wer]) {
            $g = ''; $n = Bescheid::norm($grund); foreach ($gruende as $t => $x) if (str_contains($n, (string)$t)) { $g = $x; break; }
            $je["$id|$g"] ??= ['l' => $id, 'g' => $g, 'n' => 0, 'betrag' => 0]; $je["$id|$g"]['n']++; $je["$id|$g"]['betrag'] += $betrag; $aus['zeilen'][] = ['l' => $id, 'g' => $g, 'betrag' => $betrag] + $wer;
        }
        usort($je, static fn(array $a, array $b): int => $b['n'] <=> $a['n']); $aus['gruppen'] = $je;
        return $aus;
    }
    /**
     * Wer eine Aufgabe braucht: bekannte Leistungen mit Wert, die nicht bezahlt wurden, und jeder, der am Tag der Leistung nicht im Vertrag war. Alles andere wird nur gezählt. @param list<array<string,mixed>> $zeilen @param array<string, array<string,mixed>> $bekannt nachweis.zeilen
     * @return list<array<string,mixed>> gop: „Leistung|Grund“ => [Anzahl, null]
     */
    private static function leute(array $zeilen, array $bekannt, string $q): array {
        $aus = [];
        foreach ($zeilen as $z) {
            $ein = in_array($z['g'], self::EINSCHREIBUNG, true); if ($z['g'] === 'pruefung' || (!$ein && ($z['l'] === '' || !Nachmelden::mitWert($bekannt[$z['l']], $z['betrag'])))) continue;
            $tag = $z['tag'] === '' ? $q : Quartal::vom($z['tag']); $aus[] = ['art' => $ein ? 'einschreibung' : 'abgelehnt', 'q' => $tag > $q ? $q : $tag, 'gop' => [$z['l'] . '|' . $z['g'] => [1, null]], 'betrag' => 0, 'n' => $z['n'], 'd' => $z['d'], 'voll' => $z['voll'], 'seite' => $z['seite'], 'kasse' => '', 'regel' => '', 'ganz' => false, 'vq' => false];
        }
        return $aus;
    }
}
