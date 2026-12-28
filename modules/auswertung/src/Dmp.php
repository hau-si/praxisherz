<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * DMP je Patient: Kurzfassung der Dokumentationen, Vermerke, Merkmal, was heute weitergegeben wurde. Gerechnet wird in DmpDaten, DmpStand, DmpZiel und DmpKandidaten. Vorgabe ist jedes Quartal; je Programm lässt sich „jedes 2. Quartal“ merken, nie von selbst: Die Lieferung nennt nur die
 * letzte Dokumentation, nicht den vereinbarten Abstand. Was nur für das Quartal gilt, steht verschlüsselt bei den Hinweisen (Patienten::merken), was dauerhaft gilt, in DmpMerker. An die Basis gehen nur Patientennummern (Uebergabe).
 */
final class Dmp {
    /** Ist die Sicherung älter, gelten Termine als nicht bekannt: Was seitdem vergeben wurde, fehlt */
    public const TERMINE_ALT = 7;
    /** Angaben ohne Programm (nur Ziffern) */
    public const OHNE = '-';
    /** Regel „Teilnahme besprochen?“ aus dem Regelpaket; ob sie gestellt wird, entscheidet DmpKandidaten */
    public const FRAGE = 'dmp-frage';
    /** Vermerke für das Quartal: erledigt, weitergegeben. Die Namen stehen im Klartext in der Datenbank und sagen deshalb nichts Medizinisches. */
    public const MERKER = ['fertig' => 'l-fertig', 'weiter' => 'l-weiter'];

    /** Kurzfassung eines gelieferten Patienten; null = kein DMP. Beim Rechnen gemerkt, damit die Liste nicht alle Patienten aufschließt. @param array<string,array<string,true>> $ist DMP-Ziffern je Bereich @return ?array<string,mixed> */
    public static function kurz(array $p, array $ist): ?array {
        $dok = $tag = $da = '';
        foreach ($p['faelle'] as $f) foreach ($f['l'] as $e) {
            $tag = max($tag, $e[0]); if (($e[3] ?? '') === 'persoenlich') $da = max($da, $e[0]);
            if (!isset($f['raus'])) foreach ($e[2] as $z) if (isset($ist[$f['b']][Patientenhinweise::norm((string)$z, $f['b'])])) $dok = max($dok, $f['q']);
        }
        $prog = []; foreach ($p['dmp'] ?? [] as [$n, $wann]) $prog[$n] = max($prog[$n] ?? '', $wann);
        $doku = []; foreach ($p['dmp2'] ?? [] as $x) { $doku[$x['p']][] = array_diff_key($x, ['p' => 1]); $prog[$x['p']] ??= $x['q']; }
        // Eine Ziffer nennt das Programm nicht sicher: Sie zählt für alle, wenn kein Programm so weit reicht
        if (!$prog) { if ($dok === '') return null; $prog = [self::OHNE => $dok]; } elseif ($dok > max($prog)) { $prog = array_fill_keys(array_keys($prog), $dok); $ziffer = $dok; }
        ksort($prog);
        return ['nr' => (string)$p['nr'], 'prog' => $prog, 'tag' => $tag, 'da' => $da] + array_filter(['ziffer' => $ziffer ?? '', 'naechster_termin' => (string)($p['naechster_termin'] ?? ''), 'doku' => $doku, 'k' => self::kontakte($p)]);
    }
    /** Kontakte je Quartal, die letzten fünf. @return array<string,int> */
    public static function kontakte(array $p): array {
        $da = []; foreach ($p['faelle'] as $f) foreach ($f['l'] as $e) $da[Quartal::vom($e[0])][$e[0] . '|' . $e[1]] = true;
        krsort($da); return array_slice(array_map(count(...), $da), 0, 5, true);
    }
    /** @return array<string,array<string,true>> */
    public static function ziffern(): array {
        $ist = []; foreach (Ziffernsuche::auf(Patienten::paket(), ['@dmp']) as $z) foreach (['ebm', 'hzv', 'goae'] as $b) $ist[$b][Patientenhinweise::norm($z, $b)] = true;
        return $ist;
    }

    /** '' = Termine sind bekannt, sonst der Grund */
    public static function ohneTermine(): string {
        if (!Termine::t2med()) return Termine::an() ? 'neu' : 'aus';
        return Sicherung::tag((string)Patienten::stand()['stand']) < (new \DateTimeImmutable(Quartal::heute()))->modify('-' . self::TERMINE_ALT . ' days')->format('Y-m-d') ? 'alt' : '';
    }

    // ---- Merken
    /** Ziel → was an der Zeile steht. Ob eine Nachricht hinausgeht, entscheidet der Recall, deshalb steht hier nie „eingeladen“. */
    public const ZIELE = ['beide' => 'an den Recall gegeben', 'anruf' => 'für die Anrufliste weitergegeben'];
    /** „Rückgängig“ holt nur den Vermerk zurück, nicht die Einladung: Deshalb steht es dabei */
    private const EINLADUNG_WEG = 'Die offene Einladung ist zurückgenommen.';
    /** Alle Vermerke der Seite „DMP“ und ihr Gegenteil */
    public const VERMERKE = ['fertig', 'wieder', 'zwei', 'eins', 'raus', 'drin', 'nein', 'nein-jahr', 'nein-raus', 'nein-raus-jahr', 'ja', 'moechte', 'ueberlegt', 'gefragt-weg', 'blut', 'blut-doch', 'weiter-weg', 'zurueck', 'nachgereicht', 'nachgereicht-doch'];
    /**
     * Ein Klick auf einen Vermerk, auch bei Kandidaten. @param string $was VERMERKE: nein = will kein DMP ($prog = Programm oder '*' für alle), nein-jahr = in einem Jahr wieder fragen, nein-raus = dazu „Teilnahme beendet“ (auch mit -jahr), ja = zurücknehmen; ueberlegt = wieder in drei Monaten; blut = keine Blutabnahme nötig, in diesem Quartal; weiter-weg = Einladung zurücknehmen; fertig = in diesem Quartal erledigt ($prog = nur dieses Programm, '' = alle, die gerade offen sind), wieder = zurücknehmen; zwei, eins = Abstand von Hand, wie in T2med = die Wahl fällt weg; zurueck = genau der Stand vor dem Klick mit dieser Kennung ($id)
     * @return array{text:string, zurueck:?array{was:string, prog:string, id?:string}} text steht kurz in der Adresse, deshalb nie Programm oder Behandlung; zurueck = der Klick auf „Rückgängig“
     */
    public static function vermerken(\PraxisherzModul $k, string $kennung, string $was, string $prog, string $wer, string $id = ''): array {
        $x = Patienten::dmp($k)[$kennung] ?? null; $nr = (string)($x['nr'] ?? Patienten::dmpKandidaten($k)[$kennung]['nr'] ?? Patienten::einsDmp($k, $kennung)['nr'] ?? ''); $liste = DatenstelleStand::zu($k, $nr); if ($nr === '' || !in_array($was, self::VERMERKE, true)) throw new \InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        $q = Quartal::laufend(); $wer = mb_substr($wer, 0, 80); $jetzt = ['wer' => $wer, 'zeit' => Quartal::jetzt()]; $heute = Quartal::heute(); if ($x === null && $liste) $x = ['nr' => $nr, 'prog' => []]; if ($x !== null) $x['prog'] += array_map(static fn(array $e): string => $e['letzte'] === '' ? '' : Quartal::vom($e['letzte']), $liste);      // wer oder was nur auf der Liste der Datenstelle steht
        $gut = in_array($prog, Pakete::PROGRAMME, true) || isset($x['prog'][$prog]);
        if (!Patienten::da() && in_array($was, ['fertig', 'wieder', 'weiter-weg'], true)) throw new \InvalidArgumentException('Das geht erst nach der ersten Sicherung aus T2med.');
        if (in_array($was, ['zwei', 'eins', 'raus', 'drin', 'moechte', 'ueberlegt', 'gefragt-weg'], true) && !$gut || in_array($was, ['fertig', 'wieder'], true) && $prog !== '' && !isset($x['prog'][$prog]) || in_array($was, ['nein', 'nein-jahr', 'nein-raus', 'nein-raus-jahr', 'ja'], true) && $prog !== DmpMerker::ALLE && !$gut) throw new \InvalidArgumentException('Dieses Programm steht nicht mehr beim Patienten.');
        $zurueck = static fn(string $w): array => ['was' => $w, 'prog' => $prog]; $vor = ''; $setzen = static function (callable $neu) use ($k, $nr, &$vor): void { $vor = DmpMerker::aendern($k, $nr, $neu); }; $genau = static function () use (&$vor): array { return ['was' => 'zurueck', 'prog' => '', 'id' => $vor]; };
        $letzte = static function (string $p) use ($x, $q): string { $l = array_column($x['doku'][$p] ?? [], 'q'); return max([($x['prog'][$p] ?? '') ?: Quartal::minus($q, 1), ...$l]); };      // „nicht mehr im Programm“ endet mit der nächsten Dokumentation
        switch ($was) {
            case 'fertig': case 'wieder': return self::erledigt($k, $kennung, $was, $prog, $x ?? [], $q, $wer, $id);
            case 'zwei': case 'eins': // Wie in T2med: Dann braucht es keine Wahl von Hand
                $laut = array_column(DmpDaten::eine($k, $kennung)['programme'] ?? [], 'laut', 'p')[$prog] ?? 0; $hand = $was === 'zwei' ? 2 : 1; $anders = $hand !== ($laut ?: 1); $setzen(static function (array $d) use ($was, $prog, $anders): array { foreach (['zwei', 'eins'] as $n) { $l = array_diff($d[$n], [$prog]); if ($anders && $n === $was) $l[] = $prog; sort($l); $d[$n] = array_values($l); } return $d; });
                return ['text' => ($was === 'zwei' ? 'Gemerkt: jedes 2. Quartal.' : 'Gemerkt: jedes Quartal.') . ($laut !== 0 && $anders ? ' Bitte auch in T2med ändern.' : ''), 'zurueck' => $genau()];
            case 'raus':
                if (!isset($x['prog'][$prog])) throw new \InvalidArgumentException('Dieses Programm steht nicht mehr beim Patienten.');
                $setzen(static fn(array $d): array => ['raus' => [$prog => ['q' => $letzte($prog)] + $jetzt] + $d['raus']] + $d); $ein = DmpEinladung::zuruecknehmen($k, $kennung, $nr, $wer); return ['text' => 'Vermerkt. ' . ($ein ? self::EINLADUNG_WEG . ' ' : '') . 'Das gilt bis zu einer neuen Dokumentation in diesem Programm.', 'zurueck' => $genau()];
            case 'drin': $setzen(static fn(array $d): array => ['raus' => array_diff_key($d['raus'], [$prog => 1])] + $d); return ['text' => 'Wieder im Programm.', 'zurueck' => $genau()];
            case 'nein': case 'nein-jahr': case 'nein-raus': case 'nein-raus-jahr':
                $bis = str_ends_with($was, '-jahr') ? (new \DateTimeImmutable($heute))->modify('+1 year')->format('Y-m-d') : ''; $weg = !str_starts_with($was, 'nein-raus') ? [] : ($prog === DmpMerker::ALLE ? array_map('strval', array_keys($x['prog'] ?? [])) : array_intersect([$prog], array_map('strval', array_keys($x['prog'] ?? []))));
                $setzen(static function (array $d) use ($prog, $bis, $jetzt, $weg, $letzte): array {
                    foreach ($weg as $p) $d['raus'][$p] = ['q' => $letzte($p)] + $jetzt;
                    return ['nein' => [$prog => $jetzt + ['wieder' => $bis]] + ($prog === DmpMerker::ALLE ? [] : $d['nein']), 'gefragt' => $prog === DmpMerker::ALLE ? [] : array_diff_key($d['gefragt'], [$prog => 1])] + $d;
                });
                $ein = DmpEinladung::zuruecknehmen($k, $kennung, $nr, $wer); return ['text' => 'Vermerkt. ' . ($ein ? self::EINLADUNG_WEG . ' ' : '') . ($bis === '' ? 'Praxisherz fragt ' . ($prog === DmpMerker::ALLE ? '' : 'danach ') . 'nicht mehr.' : 'Praxisherz fragt ab dem ' . Quartal::tag($bis) . ' wieder.'), 'zurueck' => $genau()];
            case 'ja': $setzen(static function (array $d) use ($prog): array { $z = $d['nein'][$prog]['zeit'] ?? 0; return ['nein' => array_diff_key($d['nein'], [$prog => 1]), 'raus' => array_filter($d['raus'], static fn(array $r): bool => $r['zeit'] !== $z)] + $d; }); return ['text' => 'Zurückgenommen.', 'zurueck' => $genau()];      // was derselbe Klick gesetzt hat, geht mit zurück
            case 'moechte': case 'ueberlegt':
                $bis = $was === 'ueberlegt' ? (new \DateTimeImmutable($heute))->modify('+3 months')->format('Y-m-d') : ''; $setzen(static fn(array $d): array => ['gefragt' => [$prog => ['art' => $was, 'wieder' => $bis] + $jetzt] + $d['gefragt'], 'nein' => array_diff_key($d['nein'], [$prog => 1])] + $d);
                return ['text' => $was === 'moechte' ? 'Vermerkt: möchte teilnehmen.' : 'Vermerkt: überlegt noch. Steht ab dem ' . Quartal::tag($bis) . ' wieder hier.', 'zurueck' => $genau()];
            case 'gefragt-weg': $setzen(static fn(array $d): array => ['gefragt' => array_diff_key($d['gefragt'], [$prog => 1])] + $d); return ['text' => 'Zurückgenommen.', 'zurueck' => $genau()];
            case 'zurueck': DmpMerker::zurueck($k, $nr, $id); return ['text' => 'Zurückgenommen.', 'zurueck' => null];
            case 'nachgereicht': case 'nachgereicht-doch': $doch = $was !== 'nachgereicht'; DatenstelleStand::nachgereicht($k, $nr, $prog, $wer, $doch); return ['text' => $doch ? 'Steht wieder unter „Abschicken“.' : 'Vermerkt. Das gilt bis zur nächsten Liste der Datenstelle.', 'zurueck' => $zurueck($doch ? 'nachgereicht' : 'nachgereicht-doch')];
            case 'blut': $setzen(static fn(array $d): array => ['blut' => ['q' => $q] + $jetzt] + $d); return ['text' => 'Für dieses Quartal vermerkt.', 'zurueck' => $genau()];
            case 'blut-doch': $setzen(static fn(array $d): array => ['blut' => []] + $d); return ['text' => 'Gehört wieder dazu.', 'zurueck' => $genau()];
            default: return ['text' => DmpEinladung::zuruecknehmen($k, $kennung, $nr, $wer) ? 'Einladung zurückgenommen. Was schon verschickt ist, bleibt.' : 'Hier gab es keine offene Einladung.', 'zurueck' => null];
        }
    }

    /**
     * „Erledigt“ für dieses Quartal, für alle offenen Programme oder nur für eines: ein Vermerk je Patient, p = die Programme, die beim Klick offen waren (wird später ein anderes fällig, steht der Patient wieder da); fehlt p, gilt er für alle; vor = was vorher einzeln erledigt war, für „Rückgängig“. Eine Dokumentation behauptet er nicht: Kommt eine, zählt die (DmpDaten::zeilen).
     * @param array<string,mixed> $x Patienten::dmp @param string $id 'vor' = zurück zu dem, was vorher einzeln erledigt war @return array{text:string, zurueck:array{was:string, prog:string, id?:string}}
     */
    private static function erledigt(\PraxisherzModul $k, string $kennung, string $was, string $prog, array $x, string $q, string $wer, string $id): array {
        $n = self::MERKER['fertig']; $ab = $was === 'fertig'; $alle = array_map(strval(...), array_keys($x['prog'] ?? [])); $offen = !$ab ? [] : array_column(array_filter(DmpDaten::eine($k, $kennung)['programme'] ?? [], DmpDaten::vermerkbar(...)), 'p');
        if ($ab && ($prog === '' ? !$offen : !in_array($prog, $offen, true))) return ['text' => $prog === '' ? 'Hier ist nichts mehr offen.' : 'Dieses Programm ist nicht mehr offen.', 'zurueck' => null];
        return Patienten::gesperrt(static function () use ($k, $kennung, $prog, $x, $q, $wer, $id, $n, $ab, $alle, $offen): array {
            $m = Patienten::gemerkt($k, [$n], $q)[$kennung][$n] ?? null; if ($m !== null && ($m['w'] ?? '') !== '' && ($x['w'] ?? '') !== '' && $m['w'] !== $x['w']) $m = null; $zurueck = ['was' => $ab ? 'wieder' : 'fertig', 'prog' => $prog]; $schon = $m === null ? [] : ($m['p'] ?? $alle);
            $legen = static function (array $p, string $wer, array $mehr = []) use ($k, $kennung, $n, $q, $x): void { sort($p); Patienten::merken($k, $kennung, $n, $q, 'quartal', ['w' => $x['w'] ?? '', 'p' => array_values(array_unique($p))] + $mehr, $wer); };
            if ($prog === '' && $ab) { $vor = $schon ? ['p' => $schon, 'wer' => $m['wer']] : null; $legen([...$schon, ...$offen], $wer, $vor === null ? [] : ['vor' => $vor]); return ['text' => count($offen) === 1 ? 'Für dieses Quartal erledigt.' : 'Alle offenen Programme sind für dieses Quartal erledigt.', 'zurueck' => $zurueck + ($vor === null ? [] : ['id' => 'vor'])]; }
            if ($prog === '') { if ($id === 'vor' && isset($m['vor'])) $legen($m['vor']['p'], (string)$m['vor']['wer']); else Patienten::vergessen($kennung, $n); return ['text' => 'Steht wieder in der Liste.', 'zurueck' => $zurueck]; }
            $l = array_values(array_diff($schon, [$prog])); if ($ab) $legen([...$l, $prog], $wer); elseif ($l) $legen($l, (string)$m['wer']); else Patienten::vergessen($kennung, $n);
            return ['text' => $ab ? (count($offen) === 1 ? 'Für dieses Quartal erledigt.' : 'Dieses eine Programm ist für dieses Quartal erledigt.') : 'Wieder offen.', 'zurueck' => $zurueck];
        });
    }

    /**
     * Was am Patienten steht, für Patientenübersicht, Patientenkarte und das Fenster „Offene Ziffern“; beim Anzeigen gerechnet, nirgends gespeichert. null = nichts zu sagen.
     * @return ?array{kennung:string, titel:string, stand:string, stufe:string, text:string, dazu:string, marken:list<array{0:string,1:string}>, karte:string, einladen:bool, fenster:string, art:string, quelle:string, fremd:bool}
     *   titel = „DMP Asthma“; stand höchstens 40 Zeichen; stufe = '' | ok | info | warn | err; karte = nur bei Handlungsbedarf und ohne Programm; einladen = jetzt einladen ist möglich; fenster = noch neutraler, weil der Patient oft mitliest; art = programm | kandidat | nein; fremd = steht nicht in der Lieferung, nur auf der Liste der Datenstelle
     */
    public static function merkmal(\PraxisherzModul $k, string $nummer): ?array {
        if (($n = Patienten::zurNummerDmp($k, $nummer)) === null || Auslassen::vertretung(ltrim($nummer, '0'))) return null;      // Vertretungspatient: Das DMP führt seine Praxis
        $z = DmpDaten::eine($k, $n); $nr = ltrim($nummer, '0'); $basis = ['kennung' => $n, 'marken' => [], 'karte' => '', 'einladen' => false, 'fenster' => '', 'dazu' => '', 'quelle' => '', 'fremd' => $z['fremd'] ?? false];
        $nein = $z['nein'] ?? DmpMerker::nein(DmpMerker::alle($k)[$nr] ?? DmpMerker::LEER, DmpMerker::ALLE, DmpMerker::dok($z['programme'] ?? []), Quartal::heute());
        if ($nein !== null && ($z === null || $z['nein'] !== null || $z['art'] === '')) return $basis + ['titel' => 'DMP', 'stand' => 'Möchte kein DMP', 'stufe' => '', 'text' => 'Möchte kein DMP (' . Quartal::tag(Quartal::tagVon((int)$nein['zeit'])) . ')', 'art' => 'nein'];
        $l = $z === null ? [] : array_values(array_filter($z['programme'], static fn(array $p): bool => !$p['raus'] && !$p['frueher'] && $p['nein'] === null));
        if ($l) {
            $offen = in_array($z['art'], DmpStand::OFFEN, true); $nach = $quelle = ''; $t = $z['termin']['art'] === 'mit' ? ' · Termin ' . Quartal::tag($z['termin']['tag'], false) : ($offen && !$z['ankommen'] && $z['termin']['art'] === 'kein' ? ' · kein Termin' : ''); $saetze = $marken = [];
            // Angelegt, aber nicht angekommen: nie grün, sonst denkt niemand mehr daran
            $rang = array_flip(array_keys(DmpStand::FEHLT)); $hin = array_filter(array_column($l, 'fehlt')); usort($hin, static fn(string $a, string $b): int => $rang[$a] <=> $rang[$b]); $hin = $hin[0] ?? '';
            foreach ($l as $p) {
                $w = $p['erledigt'] !== null ? 'für dieses Quartal erledigt' : match ($p['art']) { 'letzte' => 'letzte Gelegenheit' . (($p['ds']['ankommen'] ?? false) ? '' : ', Dokumentation fehlt'), 'beendet' => $p['vielleicht'] ? 'Einschreibung vielleicht beendet' : 'Einschreibung wohl beendet', default => $p['letzte'] === '' ? '' : 'zuletzt ' . Quartal::name($p['letzte']) };
                if ($p['fehlt'] !== '') $w .= ($w === '' ? '' : ', ') . DmpStand::FEHLT[$p['fehlt']][0]; if (in_array($p['p'], $z['nachreichen'], true)) { $nach = $p['ds']['nachreichen']['kurz']; $w .= ($w === '' ? '' : ', ') . $nach; } if (in_array($p['ds']['lage'] ?? '', ['eingegangen', 'erwartet', 'nachreichen', 'frueher'], true)) $quelle = $p['ds']['text'];
                $saetze[] = 'DMP' . ($p['name'] === 'DMP' ? '' : ' ' . $p['name']) . ($w === '' ? '' : ' · ' . $w); if (count($l) > 1 && count($marken) < 4) $marken[] = [$p['name'], $p['erledigt'] !== null ? '' : (['letzte' => 'err', 'beendet' => 'warn', 'dran' => 'warn'][$p['art']] ?? ($p['fehlt'] === '' ? 'ok' : 'warn'))];
            }
            $fehlt = $offen && $z['fertig'] === null && !$z['ankommen']; $fertig = $z['fertig'] !== null; $gut = !$fertig && (in_array($z['art'], ['doku', 'ordnung'], true) || $z['ankommen']); $ab = $gut && $hin !== ''; $tun = $ab && array_filter(array_column($l, 'versand')) !== []; $stand = $nach !== '' && !$fehlt ? $nach : ($ab ? DmpStand::FEHLT[$hin][0] : match ($fertig ? 'fertig' : $z['art']) { 'fertig' => 'für dieses Quartal erledigt', 'letzte' => 'letzte Gelegenheit', 'dran' => 'Dokumentation fehlt', 'beendet' => 'Einschreibung wohl beendet', 'doku' => 'Dokumentation ist da', 'ordnung' => 'in Ordnung', default => 'im Programm' });
            return ['quelle' => $quelle, 'marken' => $marken, 'karte' => $fehlt ? 'DMP: Dokumentation fehlt' : ($nach !== '' ? 'DMP: ' . $nach : ($tun ? 'DMP: ' . DmpStand::FEHLT[$hin][0] : '')), 'einladen' => DmpDaten::einzuladen([$z], Quartal::laufend()) !== [], 'fenster' => $fehlt ? 'DMP: Dokumentation in diesem Quartal fehlt' : ($tun || $nach !== '' ? 'DMP: Dokumentation bitte prüfen' : '')] + $basis + ['titel' => 'DMP' . (count($l) === 1 && $l[0]['name'] !== 'DMP' ? ' ' . $l[0]['name'] : ''), 'stand' => $stand, 'stufe' => $fertig ? ($nach !== '' ? 'warn' : 'info') : ($z['art'] === 'letzte' ? 'err' : ($ab || $nach !== '' && !$fehlt ? 'warn' : ['letzte' => 'err', 'beendet' => 'warn', 'dran' => $z['termin']['art'] === 'mit' ? 'info' : 'warn', 'doku' => 'ok', 'ordnung' => 'ok'][$z['art']] ?? 'info')),
                'text' => implode('; ', $saetze) . $t, 'art' => 'programm'];
        }
        $x = DmpKandidaten::liste($k, $z === null ? [] : DmpDaten::je($k, null, $n), $n)[0] ?? null; if ($x === null || $x['versteckt'] !== '') return null;
        return ['fenster' => 'DMP möglich? Bitte besprechen.', 'dazu' => DmpKandidaten::DAZU] + $basis + ['titel' => 'DMP', 'stand' => ['moechte' => 'möchte teilnehmen', 'abgelehnt' => 'vor einem Jahr abgelehnt'][$x['stand']] ?? 'möglich?', 'stufe' => 'info', 'text' => implode(' ', array_column($x['fragen'], 'text')), 'art' => 'kandidat'];
    }

    // ---- Weitergeben
    /** Merken, was heute hinausging, für ergebnis() */
    public static function gesendet(string $kennung, int $n): void {
        Speicher::schreiben(static function () use ($kennung, $n): void {
            $l = array_filter((array)Einst::lesen('dmp.gesendet', []), static fn(mixed $y): bool => is_array($y) && Quartal::tagVon((int)$y['zeit']) === Quartal::heute());
            Einst::setzen('dmp.gesendet', array_slice([...$l, ['kennung' => $kennung, 'zeit' => Quartal::jetzt(), 'n' => $n]], -Uebergabe::ERGEBNISSE));
        });
    }
    /** Was die Basis heute daraus gemacht hat, nur Zahlen; zurueck = zurückgenommen, bleibt = schon verschickt, hand = von Hand eingetragen, steht noch da. @return ?array{warten:int, alt:bool, vorgemerkt:int, anruf:int, zurueck:int, bleibt:int, hand:int, grund:array<string,int>} null = heute nichts weitergegeben */
    public static function ergebnis(\PraxisherzModul $k): ?array {
        $l = array_filter((array)Einst::lesen('dmp.gesendet', []), static fn(mixed $y): bool => is_array($y) && Quartal::tagVon((int)$y['zeit']) === Quartal::heute()); if (!$l) return null;
        $da = Uebergabe::ergebnisse($k); $o = ['warten' => 0, 'alt' => false, 'vorgemerkt' => 0, 'anruf' => 0, 'zurueck' => 0, 'bleibt' => 0, 'hand' => 0, 'grund' => []];
        foreach ($l as $y) {
            $e = $da[$y['kennung']] ?? null; if ($e === null) { $o['warten'] += (int)$y['n']; $o['alt'] = $o['alt'] || $y['zeit'] < Quartal::jetzt() - 600; continue; }
            $z = $e['zahlen']; foreach (['zurueck', 'bleibt', 'hand'] as $n) $o[$n] += $z[$n] ?? 0; if ($e['ziel'] === 'weg') continue;
            $neu = $z['neu'] ?? 0; $ruf = $e['ziel'] === 'anruf' ? $neu : ($z['anruf'] ?? 0);
            $o['vorgemerkt'] += $neu - $ruf; $o['anruf'] += $ruf; foreach (Uebergabe::GRUND as $g => $_) if (($z[$g] ?? 0) > 0) $o['grund'][$g] = ($o['grund'][$g] ?? 0) + $z[$g];
        }
        return $o;
    }

    // ---- Zähler
    public static function mitZaehler(): bool { return Einst::lesen('dmp.zaehler', true) !== false; }
}
