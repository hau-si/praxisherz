<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wie es um eine Einschreibung steht: reine Rechnung aus den Dokumentationen (Feld „dmp2“ der Lieferung, docs/MODUL-SCHNITTSTELLE.md), dem vereinbarten Abstand, dem heutigen Tag und dem Tag der Sicherung. Liest und speichert nichts.
 * Zwei fehlende Dokumentationen hintereinander beenden die Einschreibung. Praxisherz weiß das nie sicher, deshalb „wohl beendet“. Im Zweifel weder Entwarnung noch Alarm: Was die Lieferung nicht sagt, gilt als nicht bekannt.
 */
final class DmpStand {
    /** Tage nach dem Quartalsende: bis dahin soll die Dokumentation da sein, bis dahin lässt sich korrigieren und nachreichen. Nennt das Paket der KV andere, gelten die (Regelwerk::dmpTage). */
    public const FRIST = 10;
    public const KORREKTUR = 52;
    /** Programme ohne Frist: Welches es ist, ist nicht bekannt */
    public const ANDERE = 'andere';
    /** Was mit einer angelegten Dokumentation noch ist (versand): kurz für Marke und Merkmal, Satz */
    public const FEHLT = ['verloren' => DatenstelleRechnen::VERLOREN, 'fehler' => ['Versand gescheitert', 'ist beim Versand gescheitert'], 'nein' => ['von der Datenstelle abgelehnt', 'hat die Datenstelle nicht angenommen'], 'angefangen' => ['Dokumentation angefangen', 'ist angefangen, aber nicht fertig'], 'fertig' => ['noch nicht abgeschickt', 'ist noch nicht abgeschickt'], 'offen' => ['noch nicht abgeschickt', 'ist noch nicht abgeschickt'], 'wartet' => ['ohne Quittung', 'ist verschickt, aber ohne Quittung']];
    /** Zustände, in denen eine Dokumentation fehlt */
    public const OFFEN = ['dran', 'letzte'];

    /**
     * @param string $q laufendes (oder geplantes) Quartal @param string $letzte letzte zählende Dokumentation @param int $abstand 1 | 2 | 0 = nicht bekannt, gerechnet wie 1 @param string $stand Tag der Sicherung @param int $endet Abstand, nach dem die Einschreibung endet, 0 = derselbe: Die Datenstelle geht nach dem, was in T2med steht
     * @return array{art:string, vielleicht:bool, dringend:bool, dran:string, ende:string, nachsehen:bool} art = doku | ordnung | dran | letzte | beendet; dran = ab diesem Quartal wieder; ende = fehlt sie auch hier, endet die Einschreibung;
     *   nachsehen = die Sicherung stammt aus einem früheren Quartal, was danach dokumentiert wurde, fehlt
     */
    public static function lage(string $q, string $letzte, int $abstand, string $stand, int $endet = 0): array {
        $a = $abstand ?: 1; $dran = Quartal::minus($letzte, -$a); $ende = Quartal::minus($letzte, -2 * ($endet ?: $a)); $vor = Quartal::minus($q, 1); $voll = static fn(string $x): bool => $stand > Quartal::ende($x);
        $art = match (true) { $letzte >= $q => 'doku', $q < $dran => 'ordnung', $q > $ende && $voll($ende) => 'beendet', $q >= $ende && ($vor < $dran || $voll($vor)) => 'letzte', default => 'dran' };
        return ['art' => $art, 'vielleicht' => $art === 'beendet' && $abstand === 0, 'dringend' => $letzte < $vor && $voll($vor), 'dran' => $dran, 'ende' => $ende, 'nachsehen' => $stand < Quartal::beginn($q) && !in_array($art, ['doku', 'ordnung'], true)];
    }
    /** Verschickt, angenommen oder dazu nichts bekannt = zählt. Was noch zu Hause liegt oder zurückkam, zählt nur, solange es sich nachreichen lässt. @param list<string> $kann Wörter aus dem Kopf der Lieferung */
    public static function zaehlt(array $d, string $heute, array $kann): bool {
        $s = $d['stand'] ?? ''; $quittung = $d['quittung'] ?? '';
        $fest = !isset($d['fehler']) && $quittung !== 'nein' && $s !== 'angefangen' && (!in_array($s, ['fertig', 'offen'], true) || !in_array('versand', $kann, true));
        return $fest || $heute <= self::plus(Quartal::ende($d['q']), Regelwerk::dmpTage()[1]);
    }

    /**
     * Alles zu einem Programm. @param string $p Programm @param list<array<string,mixed>> $dokus aus „dmp2“, neueste zuerst; leer = die Lieferung nennt nur das letzte Quartal @param string $letzte dieses Quartal @param bool|int $hand Abstand von Hand: 1 | 2 (true) | 0 (false) = keiner gewählt; geht der Angabe aus T2med vor. „Dran“ rechnet mit der Wahl, das Ende der Einschreibung mit dem kürzeren der beiden
     * @param int $takt Abstand, nach dem die Datenstelle offenbar geht, falls T2med keinen nennt; 0 = nicht bekannt
     * @param array{q:string, heute:string, stand:string, kann:list<string>, quittungen:bool, wartet:int, ziel:DmpZiel} $r wann gerechnet wird; quittungen = es kommen überhaupt welche an; quittung_bis = Tag der letzten, '' oder fehlt = nicht bekannt; wartet = Praxistage bis „ohne Quittung“
     * @return array{p:string, name:string, letzte:string, abstand:int, laut:int, hand:bool, am:string, fehlt:string, art:string, vielleicht:bool, dringend:bool, dran:string, ende:string, nachsehen:bool, text:string, dazu:string, leiste:list<array{q:string, art:string}>, doku:?array{q:string, erst:?bool, tag:string, stand:string, text:string}, versand:?array{art:string, q:string, seit:string, tage:int, text:string, frist:string, phase:string}, arzt:string}
     *   laut = Abstand laut T2med, 0 = steht nicht dabei; hand = der Abstand ist hier von Hand gewählt und ein anderer als in T2med; am = Tag der letzten zählenden Dokumentation, '' = nicht bekannt; fehlt = was an einer Dokumentation noch zu tun ist (FEHLT), '' = nichts: Nur dann ist sie wirklich da; art zusätzlich „frei“ = keine Frist (Programm nicht bekannt)
     */
    public static function programm(string $p, array $dokus, string $letzte, bool|int $hand, array $r, int $takt = 0): array {
        $q = $r['q']; $neu = $dokus[0] ?? null; $laut = (int)($neu['abstand'] ?? 0); $hand = $hand === true ? 2 : (int)$hand; $abstand = $hand ?: $laut; $l = $dokus ? '' : $letzte;
        $am = ''; foreach ($dokus as $d) if (self::zaehlt($d, $r['heute'], $r['kann'])) { $l = $d['q']; $am = (string)($d['tag'] ?? ''); break; }
        // Keine davon kam an: Ob die Einschreibung überhaupt begonnen hat, weiß nur die Datenstelle
        $x = $l === '' ? ['art' => 'beendet', 'vielleicht' => true, 'dringend' => true, 'dran' => $q, 'ende' => $q, 'nachsehen' => false] : self::lage($q, $l, $abstand, $r['stand'], $hand ? min($hand, $laut ?: ($takt ?: $hand)) : 0);
        if ($p === self::ANDERE) $x = ['art' => $l >= $q ? 'doku' : 'frei', 'vielleicht' => false, 'dringend' => false, 'nachsehen' => false] + $x;
        $versand = null; foreach (array_reverse($dokus) as $d) $versand = self::versand($d, $r) ?? $versand;      // die neueste zählt
        // Da ist sie erst, wenn nichts mehr zu tun ist: Sonst entwarnt die Seite, und die Einschreibung endet trotzdem
        $fehlt = $versand['art'] ?? (($neu['stand'] ?? '') === 'angefangen' && in_array($x['art'], ['doku', 'ordnung'], true) ? 'angefangen' : '');
        return ['p' => $p, 'name' => self::name($p), 'letzte' => $l, 'abstand' => $abstand, 'laut' => $laut, 'hand' => $hand !== 0 && $hand !== $laut, 'am' => $am, 'fehlt' => $fehlt] + $x + self::text($x, $l, $abstand, $q, $fehlt, $versand['q'] ?? $neu['q'] ?? '') + [
            'leiste' => self::leiste($q, $dokus, $l, $abstand, $r), 'doku' => $neu === null ? null : ['q' => $neu['q'], 'erst' => $neu['erst'] ?? null, 'tag' => $neu['tag'] ?? '', 'stand' => $neu['stand'] ?? '', 'text' => self::dokuText($neu), 'still' => ($neu['stand'] ?? '') === 'verschickt' && $r['quittungen'] && isset($neu['stand_tag']) && self::ohneVergleich($neu, $r) && $r['ziel']->seit($neu['stand_tag'], $r['heute']) >= $r['wartet']], 'versand' => $versand, 'arzt' => (string)($neu['arzt'] ?? '')];
    }
    public static function name(string $p): string { return $p === Dmp::OHNE || $p === self::ANDERE ? 'DMP' : (Ziffernsuche::DMP[$p] ?? 'DMP'); }

    /** @return array{text:string, dazu:string} */
    private static function text(array $x, string $l, int $abstand, string $q, string $fehlt, string $wann): array {
        $kurz = static fn(string $w): string => $w[5] . '. Quartal' . (substr($w, 0, 4) === substr($q, 0, 4) ? '' : ' ' . substr($w, 0, 4));
        $text = match ($x['art']) {
            'doku', 'ordnung' => $fehlt !== '' ? 'Dokumentation für das ' . $kurz($wann) . ' ' . self::FEHLT[$fehlt][1] . '.' : ($x['art'] === 'doku' ? 'Dokumentation für das ' . $kurz($q) . ' ist da.' : 'In Ordnung. Wieder dran im ' . Quartal::name($x['dran']) . '.'), 'frei' => 'Welches Programm es ist, steht nicht dabei. Bitte in der Akte nachsehen.',
            'letzte' => 'Letzte Gelegenheit: Fehlt auch in diesem Quartal eine Dokumentation, endet die Einschreibung.',
            'beendet' => $l === '' ? 'Bisher ist keine Dokumentation angekommen. Bitte bei der Datenstelle nachfragen.' : ($x['vielleicht'] ? 'Einschreibung vielleicht beendet. Ist jedes 2. Quartal vereinbart?' : 'Einschreibung wohl beendet. Bitte bei der Datenstelle nachfragen, dann neu einschreiben.'),
            default => $abstand === 2 && $q > $x['dran'] && !$x['nachsehen'] ? 'Für das ' . $kurz(Quartal::minus($q, 1)) . ' fehlt eine Dokumentation.' : 'In diesem Quartal dran.',
        };
        return ['text' => $text, 'dazu' => $x['nachsehen'] ? 'Die Sicherung ist aus einem früheren Quartal. Bitte in der Akte nachsehen.' : ''];
    }

    /**
     * Was mit einer Dokumentation noch zu tun ist; null = nichts, oder es lässt sich nicht mehr nachreichen. art = angefangen (Prüfung oder Unterschrift fehlt) | fertig | offen (ob fertig, ist nicht bekannt) | fehler | nein (nicht angenommen) | wartet (ohne Quittung);
     * phase = frist | korrektur; frist = letzter Tag dieser Phase; tage = Praxistage seit dem Versand, nur bei „wartet“
     */
    public static function versand(array $d, array $r): ?array {
        $ende = Quartal::ende($d['q']); [$frist, $korrektur] = Regelwerk::dmpTage(); $bis = self::plus($ende, $frist); $phase = 'frist'; if ($r['heute'] > $bis) { $bis = self::plus($ende, $korrektur); $phase = 'korrektur'; } if ($r['heute'] > $bis) return null;
        $s = $d['stand'] ?? ''; $seit = $d['stand_tag'] ?? $d['tag'] ?? ''; $tage = 0; $am = static fn(string $t): string => preg_match('/^\d{4}-/', $t) === 1 ? ' am ' . Quartal::tag($t) : '';
        if (isset($d['fehler'])) { $art = 'fehler'; $seit = $d['fehler'] === 'unklar' ? '' : $d['fehler']; $text = 'Fehler beim Versand' . $am($seit) . '. Bitte noch einmal verschicken.'; }
        elseif (($d['quittung'] ?? '') === 'nein') { $art = 'nein'; $text = 'Von der Datenstelle nicht angenommen' . ($am($seit) !== '' ? ', Rückmeldung' . $am($seit) : '') . '. Bitte korrigieren und neu verschicken.'; }
        elseif ($s === 'angefangen') { if (($d['tag'] ?? '') >= $r['heute']) return null; $art = 'angefangen'; $seit = $d['tag'] ?? ''; $text = 'Angefangen' . $am($seit) . '. Prüfung oder Unterschrift fehlt noch.'; }
        elseif (in_array($s, ['fertig', 'offen'], true) && in_array('versand', $r['kann'], true)) { $art = $s; $text = $s === 'fertig' ? 'Fertig, aber noch nicht verschickt.' : 'Noch nicht verschickt.'; }
        elseif ($s === 'verschickt' && $r['quittungen'] && isset($d['stand_tag']) && !self::ohneVergleich($d, $r) && ($tage = $r['ziel']->seit($d['stand_tag'], $r['heute'])) >= $r['wartet']) { $art = 'wartet'; $text = 'Laut T2med verschickt' . $am($seit) . ', seit ' . $tage . ' Praxistagen ohne Quittung.'; }
        else return null;
        return ['art' => $art, 'q' => $d['q'], 'seit' => $seit, 'tage' => $tage, 'text' => $text, 'frist' => $bis, 'phase' => $phase];
    }
    /** Seit diesem Versand kam überhaupt keine Quittung mehr, zum Beispiel weil T2med jetzt einzeln verschickt: Dann sagt eine fehlende nichts. */
    public static function ohneVergleich(array $d, array $r): bool { return ($r['quittung_bis'] ?? '') !== '' && ($d['stand_tag'] ?? '') > $r['quittung_bis']; }
    /** „Laut T2med verschickt“, nie „angekommen“: Das sagt nur eine Quittung. */
    public static function dokuText(array $d): string {
        $am = isset($d['stand_tag']) ? ' am ' . Quartal::tag($d['stand_tag']) : '';
        if (isset($d['fehler'])) return 'Fehler beim Versand' . ($d['fehler'] === 'unklar' ? '' : ' am ' . Quartal::tag($d['fehler']));
        return match ($d['stand'] ?? '') {
            'angefangen' => 'angefangen' . (isset($d['tag']) ? ' am ' . Quartal::tag($d['tag']) : ''), 'fertig' => 'fertig' . $am . ', nicht verschickt', 'offen' => 'nicht verschickt', 'verschickt' => 'laut T2med verschickt' . $am,
            'quittiert' => match ($d['quittung'] ?? '') { 'ok' => 'bei der Datenstelle eingegangen' . $am, 'nein' => 'von der Datenstelle nicht angenommen' . $am, default => 'Rückmeldung der Datenstelle' . $am . ', Inhalt nicht bekannt' },
            default => 'Versand nicht bekannt',
        };
    }
    /**
     * Die vier Quartale davor und das laufende. art = da (Dokumentation) | unterwegs (verschickt, noch keine Quittung) | offen (noch nicht verschickt oder zurück) | fehlt | pause (war nicht dran) | jetzt (dran, noch nichts da) | unbekannt
     * @return list<array{q:string, art:string}>
     */
    private static function leiste(string $q, array $dokus, string $l, int $abstand, array $r): array {
        $je = []; foreach ($dokus as $d) $je[$d['q']] ??= self::versand($d, ['quittungen' => false] + $r) !== null || !self::zaehlt($d, $r['heute'], $r['kann']) || ($d['stand'] ?? '') === 'angefangen' ? 'offen' : (($d['stand'] ?? '') === 'verschickt' && in_array('quittung', $r['kann'], true) ? 'unterwegs' : 'da');
        if (!$dokus && $l !== '') $je[$l] = 'da';
        $aus = []; $alle = array_keys($je); $erste = $alle ? min($alle) : $q; $vorher = '';
        for ($i = 4; $i >= 0; $i--) {
            $w = Quartal::minus($q, $i); foreach ($alle as $y) if ($y < $w && $y > $vorher) $vorher = $y;
            $aus[] = ['q' => $w, 'art' => $je[$w] ?? match (true) {
                $w < $erste || $r['stand'] < Quartal::beginn($w) || ($i > 0 && $r['stand'] <= Quartal::ende($w)) => $i === 0 ? 'jetzt' : 'unbekannt',
                $abstand === 2 && $vorher !== '' && $w === Quartal::minus($vorher, -1) => 'pause', $i === 0 => 'jetzt', $abstand === 0 && $w === Quartal::minus($vorher, -1) => 'unbekannt', default => 'fehlt' }];
        }
        return $aus;
    }
    public static function plus(string $tag, int $n): string { static $m = []; return $m[$tag . '|' . $n] ??= (new \DateTimeImmutable($tag))->modify(sprintf('%+d days', $n))->format('Y-m-d'); }
}
