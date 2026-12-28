<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Macht aus dem, was T2med zu einem Programm weiß, und dem Eintrag der Datenstelle (DatenstelleStand::je) den maßgeblichen Zustand. Liest und speichert nichts.
 * Die Liste geht jeder eigenen Berechnung vor. Neuer als sie ist nur eine Dokumentation, die laut T2med nach dem Tag verschickt oder quittiert wurde, bis zu dem die Datenstelle etwas wissen konnte („eingangBis“).
 *
 * 1 eingegangen: erledigt, auch wenn in T2med die Quittung fehlt oder ein Fehler steht | 2 erwartet: dran; was T2med davor verschickt hat, ist nicht angekommen | 3 „Ausschr. droht!“ und nur das: letzte Gelegenheit
 * 4 weder erwartet noch eingegangen: bleibt stehen, nie rot, nie von selbst einladen | 5 Teilnahmeerklärung oder Erstdokumentation fehlt: nachreichen | 6 im Folgequartal ohne neue Liste: letzte Dokumentation laut Datenstelle; drohte die Ausschreibung und kam bis zum Ende der Korrekturzeit nichts, wohl beendet; stand er ohne „droht“ da, ist er bis dahin höchstens rot | 7 Herkunft und Stand stehen immer dabei
 */
final class DatenstelleRechnen {
    /** Was zu tun ist (versand.art), kommt zu DmpStand::FEHLT dazu: kurz für Marke und Merkmal, Satz */
    public const VERLOREN = ['nicht angekommen', 'ist bei der Datenstelle nicht angekommen'];
    /** Überschrift der Gruppe unter „Abschicken“ */
    public const GRUPPE = 'Nachreichen, sonst nicht bezahlt';
    /** Grund → kurz, Satz */
    public const GRUENDE = [
        'te' => ['Teilnahmeerklärung fehlt', 'Die Teilnahmeerklärung ist bei der Datenstelle nicht angekommen. Bitte noch einmal schicken.'],
        'ed' => ['Erstdokumentation fehlt', 'Zur Teilnahmeerklärung fehlt die Erstdokumentation. Bitte erstellen und verschicken.'],
        '3g' => ['Erstdokumentation fehlt', 'Zur Folgedokumentation fehlt die passende Erstdokumentation. Bitte erstellen und verschicken.'],
        '3f' => ['Erstdokumentation ungültig', 'Die Erstdokumentation zur Folgedokumentation ist ungültig. Bitte eine neue erstellen und verschicken.'],
    ];

    /**
     * Statt DmpStand::programm aufzurufen, mit denselben ersten Angaben. @param list<array<string,mixed>> $dokus aus „dmp2“, neueste zuerst; leer mit $letzte '' = in T2med steht keine Teilnahme @param ?array<string,mixed> $e DatenstelleStand::zu()[$p], null = steht auf keiner Liste
     * @param ?array{tag:string, bis:string} $liste DatenstelleStand::liste() des Arztes dieses Patienten für das laufende Quartal @param array<string,mixed> $r Rahmen wie bei DmpStand::programm
     * @return array<string,mixed> wie DmpStand::programm; versand.art auch „verloren“; dazu ds = null (keine Liste sagt etwas) oder {lage: eingegangen | erwartet | neuer | unklar | nicht | nachreichen | frueher, tag, bis, text, erwartet: bool, droht: bool, ankommen: bool, einladen: bool, nachreichen: null | {gruende, kurz, saetze, tag, von, q}, nachgereicht: null | {wer, zeit}}
     *   lage: neuer = nach der Liste verschickt; unklar = es gibt eine, der Tag des Versands ist nicht bekannt; nicht = steht nicht darauf; nachreichen = nur wegen fehlender Erklärung oder Erstdokumentation darauf; frueher = nur aus einer Liste eines früheren Quartals bekannt; text = „laut Datenstelle, 24.11.2026“; zuletzt = Tag der letzten Dokumentation laut Datenstelle, '' = nicht bekannt; eingang = die steht dort als eingegangen; bis = was die Datenstelle wissen konnte (Posteingang, sonst Listentag); droht = „Ausschr. droht!“ steht auf der Liste und gilt noch;
     *   ankommen = für dieses Quartal ist sie geschrieben und muss nur noch ankommen: gar nicht einladen; einladen = false: nie von selbst einladen
     */
    public static function programm(string $p, array $dokus, string $letzte, bool|int $hand, ?array $e, ?array $liste, array $r): array {
        $q = $r['q']; if ($p === DmpStand::ANDERE || $p === Dmp::OHNE) $e = $liste = null;      // welches Programm es ist, ist nicht bekannt: kein Vergleich
        if ($e === null && $liste === null) return DmpStand::programm($p, $dokus, $letzte, $hand, $r) + ['ds' => null];
        $teil = $dokus !== [] || $letzte !== ''; if (!$dokus && $letzte !== '') $dokus = [['p' => $p, 'q' => $letzte]];      // älterer Agent: nur das Quartal, ohne Tag und Versand
        $grenze = $e['eingangBis'] ?? ($liste['bis'] ?: $liste['tag']); $ein = $e['eingegangen'] ?? []; $wann = $e['erwartet'] ?? ''; $ds = $e['letzte'] ?? ''; $offenbar = array_filter($dokus, static fn(array $d): bool => self::ohneTag($d, $grenze)); $neuer = array_filter($dokus, static fn(array $d): bool => self::neuer($d, $grenze)) + $offenbar;      // ohne Tag: nie „nicht angekommen“ behaupten
        $erwartet = $wann !== '' && array_filter($neuer, static fn(array $d): bool => $d['q'] >= $wann) === [];      // eine neuere Dokumentation erledigt es

        // Welche Dokumentationen gelten? Eingegangenes immer; bei „erwartet“ nichts, was jünger ist als die letzte laut Datenstelle und schon da sein müsste
        $gilt = $weg = []; $muster = array_intersect_key($dokus[0] ?? [], ['abstand' => 1, 'arzt' => 1]);
        foreach ($dokus as $i => $d) if (isset($ein[$d['q']])) $gilt[$d['q']] ??= self::da($p, $d['q'], $ein[$d['q']], $d); elseif ($erwartet && $d['q'] > ($ds === '' ? '' : Quartal::vom($ds)) && $d['q'] <= $wann && !isset($neuer[$i])) $weg[] = $d; else $gilt[$d['q']] ??= $d;
        foreach ($ein as $w => $tag) $gilt[$w] ??= self::da($p, (string)$w, $tag, $muster);
        if ($ds !== '' && ($erwartet || !$teil)) $gilt[Quartal::vom($ds)] = self::da($p, Quartal::vom($ds), $ds, $gilt[Quartal::vom($ds)] ?? $muster);
        krsort($gilt); $gilt = array_values($gilt); if ($gilt && !isset($gilt[0]['abstand']) && isset($muster['abstand'])) $gilt[0]['abstand'] = $muster['abstand']; $takt = $wann !== '' && $ds !== '' && $wann === Quartal::minus(Quartal::vom($ds), -1) ? 1 : 0; $x = DmpStand::programm($p, $gilt, '', $hand, $r, $takt); if (!$gilt && $teil) $x['laut'] = (int)($muster['abstand'] ?? 0);

        // Was zurückblieb, gehört unter „Abschicken“; das Neueste zuerst
        foreach (array_reverse($weg) as $d) $x['versand'] = self::versand($d, $r) ?? $x['versand'];
        if ($weg) { $n = $weg[0]; $x['doku'] = ['q' => $n['q'], 'erst' => $n['erst'] ?? null, 'tag' => $n['tag'] ?? '', 'stand' => $n['stand'] ?? '', 'text' => ($x['versand']['art'] ?? '') === 'verloren' ? $x['versand']['text'] : DmpStand::dokuText($n)]; $x['fehlt'] = $x['versand']['art'] ?? $x['fehlt']; $je = array_column($weg, 'q'); foreach ($x['leiste'] as $i => $y) if (in_array($y['q'], $je, true)) $x['leiste'][$i]['art'] = 'offen'; }

        $kurz = static fn(string $w): string => $w[5] . '. Quartal' . (substr($w, 0, 4) === substr($q, 0, 4) ? '' : ' ' . substr($w, 0, 4)); $setzen = static function (string $art, string $text, bool $dringend = false) use (&$x): void { $x = ['art' => $art, 'text' => $text, 'dringend' => $dringend, 'vielleicht' => false, 'nachsehen' => false, 'dazu' => ''] + $x; };
        $einladen = true; $ankommen = $droht = false; $nach = self::nachreichen($e, $dokus, $grenze, $r['heute']); $stand = $e['stand'] ?? $liste['tag']; $jetzt = ($e['quartal'] ?? '') >= $q;
        if (isset($ein[$q])) { $lage = 'eingegangen'; $setzen('doku', 'Dokumentation für das ' . $kurz($q) . ' ist bei der Datenstelle eingegangen.'); $x['fehlt'] = $x['versand']['art'] ?? ''; }
        // Von Hand „jedes 2. Quartal“, und im letzten kam eine an: erst im nächsten wieder dran, außer es droht schon die Ausschreibung
        elseif ($erwartet && $wann >= $q && !$e['droht'] && ($hand === true || $hand === 2) && $x['art'] === 'ordnung') { $lage = 'frueher'; $x['dazu'] = 'Die Datenstelle erwartet schon in diesem Quartal eine Dokumentation.'; }
        elseif ($erwartet && $wann >= $q) {
            $lage = 'erwartet'; $droht = $e['droht']; $x['dran'] = $q; $x['ende'] = $e['droht'] ? $q : max($x['ende'], Quartal::minus($q, -1));
            $e['droht'] ? $setzen('letzte', 'Letzte Gelegenheit: Laut Datenstelle droht die Ausschreibung, wenn auch in diesem Quartal eine Dokumentation fehlt.', true) : $setzen('dran', 'In diesem Quartal dran.');
            // Sie ist geschrieben und muss nur noch ankommen: dafür braucht niemand einen Termin
            if (($x['versand']['q'] ?? '') === $q) { $einladen = false; $ankommen = true; $x['dazu'] = 'Eine Dokumentation für dieses Quartal gibt es schon, sie muss noch ankommen.'; }
        } elseif ($wann !== '' && $wann >= $q) $lage = 'neuer';
        elseif ($erwartet && $e['droht'] && ($liste === null || $jetzt)) {      // drohte in einem früheren Quartal, seitdem nichts Neues
            $lage = 'frueher'; $droht = true; $bis = DmpStand::plus(Quartal::ende($wann), Regelwerk::dmpTage()[1]);
            $r['heute'] > $bis ? $setzen('beendet', 'Laut Datenstelle drohte im ' . $kurz($wann) . ' die Ausschreibung, danach kam nichts mehr. Einschreibung wohl beendet. Bitte bei der Datenstelle nachfragen, dann neu einschreiben.', true)
                : $setzen('letzte', 'Laut Datenstelle drohte im ' . $kurz($wann) . ' die Ausschreibung. Gibt es aus diesem Quartal eine Dokumentation, bitte bis ' . Quartal::tag($bis) . ' abschicken.', true);
        } elseif ($erwartet && $x['art'] === 'beendet' && ($liste === null || $jetzt) && $r['heute'] <= ($bis = DmpStand::plus(Quartal::ende($wann), Regelwerk::dmpTage()[1]))) {      // stand ohne „droht“ da: Er kann nicht schlechter dastehen als einer, dem sie drohte
            $lage = 'frueher'; $setzen('letzte', 'Laut Datenstelle fehlte im ' . $kurz($wann) . ' noch eine Dokumentation. Gibt es eine, bitte bis ' . Quartal::tag($bis) . ' abschicken. Fehlt auch in diesem Quartal eine, endet die Einschreibung.', true);
        } elseif ($liste !== null || ($jetzt && $nach !== null)) {      // die Liste gibt es, dieses Programm wird darauf nicht erwartet
            $fest = array_filter($dokus, static fn(array $d): bool => $d['q'] >= $q && ($d['quittung'] ?? '') === 'ok') !== []; $frisch = array_filter($neuer, static fn(array $d): bool => $d['q'] >= $q) !== [];
            if ($nach !== null) { $lage = 'nachreichen'; $einladen = $teil; if (in_array($x['art'], ['letzte', 'beendet'], true)) $setzen('dran', 'In diesem Quartal dran.'); }
            elseif ($frisch) $lage = 'neuer';
            elseif ($fest || $x['art'] === 'ordnung') $lage = $e === null ? 'nicht' : 'frueher';
            else {
                $lage = 'nicht'; $einladen = false; $x['dringend'] = false; $stand = $liste['tag'] ?? $stand; if ($x['art'] === 'letzte') $setzen('dran', 'Laut T2med in diesem Quartal dran.');
                if ($x['art'] !== 'doku' || $x['versand'] !== null) $x['dazu'] = 'Steht nicht auf der Liste der Datenstelle vom ' . Quartal::tag($stand) . ', bitte nachsehen.';
            }
        } else $lage = $neuer ? 'neuer' : 'frueher';
        // Nur eine ohne Tag spricht gegen die Liste: Das ist weder Entwarnung noch „nicht angekommen“
        if ($lage === 'neuer' && array_filter(array_diff_key($neuer, $offenbar), static fn(array $d): bool => $d['q'] >= max(array_column($offenbar, 'q') ?: [''])) === []) {
            $lage = 'unklar'; $w = $kurz(max(array_column($offenbar, 'q'))); $x['dazu'] = 'Laut T2med gibt es eine Dokumentation für das ' . $w . '. Ob sie nach dem ' . Quartal::tag($grenze) . ' verschickt wurde, ist nicht bekannt. Bitte in T2med nachsehen.'; if ($x['art'] === 'doku' && $x['fehlt'] === '') $x['text'] = 'Für das ' . $w . ' dokumentiert, Versand nicht bekannt.';
        }
        if (!$teil && $e !== null && $x['dazu'] === '') $x['dazu'] = 'In T2med steht dazu keine Dokumentation.';
        return $x + ['ds' => ['lage' => $lage, 'tag' => $stand, 'bis' => $grenze, 'text' => self::herkunft($stand), 'zuletzt' => $ds, 'eingang' => isset($ein[$ds === '' ? '' : Quartal::vom($ds)]), 'erwartet' => $lage === 'erwartet', 'droht' => $droht, 'ankommen' => $ankommen, 'einladen' => $einladen, 'nachreichen' => $nach, 'nachgereicht' => $e['nachgereicht'] ?? null]];
    }
    /** „laut Datenstelle, 24.11.2026“ */
    public static function herkunft(string $tag): string { return 'laut Datenstelle, ' . Quartal::tag($tag); }

    /** Nach dem Stand der Liste verschickt, angenommen oder, wenn zum Versand nichts bekannt ist, dokumentiert? Am selben Tag zählt die Liste. */
    private static function neuer(array $d, string $grenze): bool {
        $s = $d['stand'] ?? ''; if (isset($d['fehler']) || ($d['quittung'] ?? '') === 'nein' || in_array($s, ['angefangen', 'fertig', 'offen'], true)) return false;
        return ($d['stand_tag'] ?? $d['tag'] ?? '') > $grenze;
    }
    /** Verschickt oder dokumentiert, der Tag ist nicht bekannt (älterer Agent, neue Zuordnung noch nicht bestätigt), und das Quartal lief nach dem Stand der Liste noch: Sie kann danach verschickt sein. */
    private static function ohneTag(array $d, string $grenze): bool {
        $s = $d['stand'] ?? ''; if (isset($d['fehler']) || isset($d['stand_tag']) || !in_array($s, ['', 'verschickt'], true) || ($s === '' && isset($d['tag'])) || ($d['tag'] ?? '') > $grenze) return false;
        return $d['q'] >= Quartal::vom($grenze) && $grenze < Quartal::ende($d['q']);
    }
    /** Bei der Datenstelle angekommen. @param array<string,mixed> $d was T2med dazu weiß */
    private static function da(string $p, string $q, string $tag, array $d): array { return ['p' => $p, 'q' => $q, 'tag' => $tag, 'stand' => 'quittiert', 'quittung' => 'ok'] + array_intersect_key($d, ['erst' => 1, 'abstand' => 1, 'arzt' => 1]); }
    /** Was mit einer Dokumentation ist, die laut Liste fehlt: Fehler, nicht verschickt … wie sonst; verschickt heißt hier: nicht angekommen */
    private static function versand(array $d, array $r): ?array {
        $x = DmpStand::versand($d, ['quittungen' => false] + $r); $s = $d['stand'] ?? ''; if ($x !== null || in_array($s, ['angefangen', 'fertig', 'offen'], true)) return $x;
        $x = DmpStand::versand(['stand' => 'verschickt', 'fehler' => 'unklar'] + $d, $r); if ($x === null) return null;      // liefert nur die Fristen; null = lässt sich nicht mehr nachreichen
        $am = $d['stand_tag'] ?? ''; $text = match (true) { $s === 'quittiert' => 'Laut T2med angenommen', $s === 'verschickt' => 'Laut T2med verschickt', default => 'Laut T2med dokumentiert' }; if ($s === '') $am = $d['tag'] ?? '';
        return ['art' => 'verloren', 'seit' => $am, 'text' => $text . ($am === '' ? '' : ' am ' . Quartal::tag($am)) . ', bei der Datenstelle nicht angekommen. Bitte noch einmal verschicken.'] + $x;
    }
    /** Festlegung 5, bis zum Ende der Korrekturzeit des Quartals der Liste. Eine nach der Liste verschickte Erstdokumentation erledigt alles außer der Teilnahmeerklärung. @return ?array{gruende:list<string>, kurz:string, saetze:list<string>, tag:string, von:string, q:string} von = wessen Datum tag ist; q = Quartal der Erstdokumentation, die in T2med liegt, '' = keine */
    private static function nachreichen(?array $e, array $dokus, string $grenze, string $heute): ?array {
        $l = $e['gruende'] ?? []; if ($l && $heute > DmpStand::plus(Quartal::ende($e['quartal']), Regelwerk::dmpTage()[1])) return null; if (array_filter($dokus, static fn(array $d): bool => ($d['erst'] ?? false) === true && ($d['stand'] ?? '') !== '' && self::neuer($d, $grenze))) $l = array_values(array_intersect($l, ['te']));
        if ($l === []) return null; $tag = $e['fehltTag']; $da = self::erstdoku($dokus, $l, $tag, $heute);
        $text = static fn(string $g): array => $g !== 'te' && $da !== null ? $da : self::GRUENDE[$g];
        // Das Datum auf der Liste: Fehlt die Erstdokumentation zu einer Teilnahmeerklärung, ist es der Tag der Erklärung
        return ['gruende' => $l, 'kurz' => $text($l[0])[0], 'saetze' => array_values(array_unique(array_map(static fn(string $g): string => $text($g)[1], $l))), 'tag' => $tag, 'von' => $l === ['ed'] ? 'Teilnahmeerklärung' : 'Dokumentation', 'q' => $da[2] ?? ''];
    }
    /**
     * Fehlt sie der Datenstelle, liegt in T2med aber oft schon eine: Dann heißt es nicht „fehlt, bitte erstellen“, sondern was mit ihr noch zu tun ist. Nur eine Erstdokumentation ab dem Quartal des Datums auf der Liste, nie die aus einer früheren Einschreibung.
     * Weiß Praxisherz nur, dass es eine Dokumentation gibt (älterer Agent), fragt es. @param list<string> $gruende @return ?array{0:string, 1:string, 2:string} kurz, Satz, Quartal; null = keine gefunden
     */
    private static function erstdoku(array $dokus, array $gruende, string $tag, string $heute): ?array {
        $ab = $tag === '' ? Quartal::minus(Quartal::vom($heute), 1) : Quartal::vom($tag); $l = array_values(array_filter($dokus, static fn(array $d): bool => $d['q'] >= $ab && ($d['erst'] ?? null) === true)); $d = $l[0] ?? null;
        if ($d === null) {
            if ($gruende !== ['ed'] || !($l = array_values(array_filter($dokus, static fn(array $d): bool => $d['q'] >= $ab && !isset($d['erst']))))) return null; $d = end($l);
            return ['Erstdokumentation prüfen', 'In T2med gibt es für das ' . Quartal::name($d['q']) . ' eine Dokumentation, bei der Datenstelle fehlte sie noch. Bitte nachsehen, ob sie fertig und verschickt ist.' . self::zuSpaet($d['q'], $heute), $d['q']];
        }
        $s = $d['stand'] ?? ''; $am = static fn(string $t): string => preg_match('/^\d{4}-/', $t) === 1 ? ' am ' . Quartal::tag($t) : '';
        [$kurz, $satz] = match (true) {
            isset($d['fehler']) => ['Erstdoku: Versand gescheitert', 'Die Erstdokumentation ist beim Versand gescheitert. Bitte noch einmal verschicken.'],
            ($d['quittung'] ?? '') === 'nein' => ['Erstdoku abgelehnt', 'Die Datenstelle hat die Erstdokumentation nicht angenommen. Bitte korrigieren und neu verschicken.'],
            $s === 'angefangen' => ['Erstdoku angelegt, nicht fertig', 'Die Erstdokumentation ist' . $am($d['tag'] ?? '') . ' angelegt. Bitte noch ausfüllen und abschicken.'],
            in_array($s, ['fertig', 'offen'], true) => ['Erstdoku angelegt, nicht verschickt', 'Die Erstdokumentation ist' . $am($d['tag'] ?? '') . ' angelegt, aber noch nicht verschickt. Bitte prüfen und abschicken.'],
            $s === '' => ['Erstdoku angelegt, Versand prüfen', 'Die Erstdokumentation ist' . $am($d['tag'] ?? '') . ' angelegt. Ob sie verschickt ist, weiß Praxisherz nicht. Bitte nachsehen.'],
            default => ['Erstdoku nicht angekommen', 'Die Erstdokumentation ist laut T2med' . $am($d['stand_tag'] ?? '') . ' verschickt, bei der Datenstelle aber nicht angekommen. Bitte noch einmal verschicken.'],
        };
        return [$kurz, $satz . self::zuSpaet($d['q'], $heute), $d['q']];
    }
    /** Nach dem Ende der Korrekturzeit nimmt die Datenstelle sie womöglich nicht mehr an: erst fragen */
    private static function zuSpaet(string $q, string $heute): string { $bis = DmpStand::plus(Quartal::ende($q), Regelwerk::dmpTage()[1]); return $heute <= $bis ? '' : ' Die Frist für das ' . Quartal::name($q) . ' war der ' . Quartal::tag($bis) . ': Bitte vorher bei der Datenstelle nachfragen, ob sie noch gilt.'; }
}
