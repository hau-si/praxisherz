<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Bescheide als PDF: Abrechnungsnachweis der HÄVG (je HZV-Vertrag und Quartal), Honorarzusammenstellung der KV mit der Bewertung des NäPa-Zuschlags, Statistiken der Prüfungsstelle.
 * Auf diesen Papieren stehen Name, Anschrift, Kontonummer, LANR und BSNR, beim Nachweis auch Namen, Geburtsdaten und Versichertennummern von Patienten. Deshalb gilt überall eine Positivliste:
 * Nur für die Richtigstellungsmitteilung und die abgelehnten Leistungen eines HZV-Nachweises wird ein Patient im Verzeichnis gesucht; gespeichert wird dann verschlüsselt seine Patientennummer (Nachmelden).
 * Übernommen wird nur, was in einem bekannten Abschnitt einem bekannten Muster folgt, und davon nur Zahlen, Quartal und Kennungen aus den Regelpaketen. Alles andere wird nie gespeichert, protokolliert, angezeigt
 * oder in einer Meldung genannt. Das PDF und sein Text werden nicht gespeichert; PHP selbst hält den Körper der Anfrage bis zu ihrem Ende in einer Zwischendatei im privaten /tmp des Dienstes. Welche Bezeichnung wofür steht, sagen die Pakete (Abschnitte „nachweis“ und „bescheid“).
 * Beträge als ganze Cent.
 */
final class Bescheid {
    public const MAX = 8_000_000;
    public const ARTEN = ['hzv' => 'Abrechnungsnachweis', 'honorar' => 'Honorarzusammenstellung', 'napa' => 'Bewertung des NäPa-Zuschlags', 'richtig' => 'Richtigstellungsmitteilung'];
    public const GELD = '-?\d{1,3}(?:\.\d{3})+,\d\d|-?\d+,\d\d';
    public const GANZ = '-?\d{1,3}(?:\.\d{3})+|-?\d+';
    private const SEITEN = 400;

    // ---- Lesen
    /**
     * Ein PDF lesen und speichern. @param ?callable(string):array $datenstelle übernimmt die Liste der DMP-Datenstelle aus dem Text @return list<array{art:string, vertrag:string, quartal:string, stand:string, stimmt:bool, ohne?:true}> stand: neu | dazu | ersetzt | da | aelter | anderer; ohne: Auch noch einmal einlesen hilft nicht, die Nummer fehlt
     */
    public static function einlesen(string $pdf, string $wer, ?callable $datenstelle = null): array {
        if (strlen($pdf) > self::MAX) throw new \InvalidArgumentException('Die Datei ist zu groß (höchstens 8 MB).');
        if (!str_starts_with($pdf, '%PDF-')) throw new \InvalidArgumentException('Das ist keine PDF-Datei.');
        return self::uebernehmen(Pruefstatistik::text($pdf, self::SEITEN, 'Bitte die Datei so nehmen, wie Sie sie herunterladen konnten, keinen Scan und kein Foto.'), $wer, $datenstelle);
    }
    /** @return list<array{art:string, vertrag:string, quartal:string, stand:string, stimmt:bool}> */
    public static function uebernehmen(string $text, string $wer, ?callable $datenstelle = null): array {
        if (Datenstelle::ist($text)) return $datenstelle !== null ? $datenstelle($text) : throw new \InvalidArgumentException('Das ist eine Liste der DMP-Datenstelle. Einlesen kann sie, wer das Recht für die DMP-Listen hat.');
        if (Regelwerk::stelle() !== null && preg_match('/\bHW002[14]\b/', $text) === 1 && !self::istNachweis($text)) {
            $x = Pruefstatistik::lesen($text); $da = Pruefstatistik::gleich($x);
            return [['art' => 'pruefstelle', 'vertrag' => '', 'quartal' => $x['quartal'], 'stand' => $da ? 'da' : (Pruefstatistik::speichern($x, $wer) ? 'ersetzt' : 'neu'), 'stimmt' => true]];
        }
        return Speicher::schreiben(static fn(): array => array_map(static function (array $x) use ($wer): array {
            [$s, $stelle, $ohne] = self::speichern($x, $wer) + [2 => false];
            return ['art' => $x['art'], 'vertrag' => $x['vertrag'], 'quartal' => $x['quartal'], 'stand' => $s, 'stimmt' => !BescheidWerte::unsicher($x['daten'])] + ($ohne ? ['ohne' => true] : []) + (isset($x['leute']) && !in_array($s, ['aelter', 'anderer'], true) ? ['zuordnung' => self::zuordnen($x, $stelle, $s === 'da')] : []);
        }, self::lesen($text)));
    }
    private static function istNachweis(string $text): bool { return preg_match('/Abrechnungsnachweis für das Quartal/iu', $text) === 1; }

    /** Text eines PDFs in Zahlen. @return list<array{art:string, vertrag:string, quartal:string, datum:string, stelle:string, haevg?:string, lanr?:string, arzt?:string, daten:array<string,mixed>, leute?:list<array<string,mixed>>}> leute nur im Arbeitsspeicher (BescheidRichtig, BescheidHzv) */
    public static function lesen(string $text): array {
        $seiten = explode("\f", str_replace(["\r", "\t", "\u{A0}", "\u{AD}", '−'], ['', '    ', ' ', '', '-'], $text)); $nachweise = Regelwerk::nachweise(); $kv = Regelwerk::bescheid();
        if (self::istNachweis($text)) {
            if (!$nachweise) throw new \InvalidArgumentException('Das ist ein Abrechnungsnachweis der HZV. Für Ihr Bundesland oder Ihre Fachrichtung kennt Praxisherz noch keinen HZV-Vertrag.');
            $aus = [BescheidHzv::lesen($seiten, $nachweise)];
        } else $aus = $kv === null ? [] : BescheidKv::lesen($seiten, $kv);
        if (!$aus) throw new \InvalidArgumentException('Diesen Bescheid kennt Praxisherz nicht. Gelesen werden ' . self::namen() . '. Bitte das vollständige PDF nehmen.');
        foreach ($aus as $x) if ($x['quartal'] > Quartal::abgeschlossen()) throw new \InvalidArgumentException('Das Quartal auf dem Bescheid ist noch nicht zu Ende. Es wurde nichts übernommen.');
        return $aus;
    }
    /** Was hier gelesen wird, als Aufzählung */
    public static function namen(): string {
        $l = []; if (Regelwerk::nachweise()) $l[] = 'der Abrechnungsnachweis der HÄVG'; if (($b = Regelwerk::bescheid()) !== null) $l[] = 'die ' . $b['honorar']['titel'] . ' der KV'; if (isset($b['napa'])) $l[] = 'die Bewertung des Zuschlags 03060'; if (isset($b['richtig'])) $l[] = 'die ' . $b['richtig']['titel']; if (Regelwerk::stelle() !== null) $l[] = 'die beiden Statistiken der Prüfungsstelle';
        return count($l) > 1 ? implode(', ', array_slice($l, 0, -1)) . ' und ' . end($l) : ($l[0] ?? '');
    }

    // ---- Speichern
    private const WO = 'quartal = ? AND art = ? AND vertrag = ? AND stelle = ?';
    /** Patienten eines Bescheids im Verzeichnis suchen und Aufgaben anlegen. Auch wenn derselbe noch einmal kommt: Vielleicht steht inzwischen jemand mehr im Verzeichnis. Gemerkt wird, wie viele fehlen und auf welchen Seiten. */
    private static function zuordnen(array $x, string $stelle, bool $nochmal): array {
        $wo = [$x['quartal'], $x['art'], $x['vertrag'], $stelle]; $z = Nachmelden::uebernehmen(aw_modul(), $x['quartal'], $x['leute'], self::quelle($x['art'], $x['vertrag'], $x['quartal'], $stelle), $nochmal);
        $da = (array)json_decode((string)(Speicher::zeile('SELECT daten FROM bescheide WHERE ' . self::WO, $wo)['daten'] ?? '{}'), true);
        Speicher::tun('UPDATE bescheide SET daten = ? WHERE ' . self::WO, [(string)json_encode(['zuordnung' => $z] + $da, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ...$wo]);
        return $z;
    }
    /** Aufgaben hängen an ihrem Bescheid: „Vertrag.2026-3“, bei bekanntem Arzt oder bekannter Betriebsstätte mit dem Prüfwert dahinter */
    public static function quelle(string $art, string $vertrag, string $q, string $stelle = ''): string { return ($art === 'richtig' ? 'kv' : $vertrag) . '.' . $q . ($stelle === '' ? '' : '.' . $stelle); }
    private static function packen(array $d): string { return (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); }
    /**
     * Berichtigt derselbe Arzt (dieselbe Betriebsstätte), ersetzt der neuere den älteren; der eines anderen kommt dazu. Fehlt die Nummer auf einem von beiden, entscheiden die Zahlen: Im Zweifel zählt nur der vorhandene, nie beide.
     * Ein Bescheid ohne Prüfwert steht deshalb immer allein. Genauso, wenn ein Nachweis nur die HÄVG-ID nennt und der andere nur die LANR. @return array{0:'neu'|'dazu'|'ersetzt'|'da'|'aelter'|'anderer', 1:string, 2?:bool} Ergebnis, Stelle, unter der er jetzt steht, und ob er sich mangels Nummer gar nicht dazuzählen lässt
     */
    private static function speichern(array $x, string $wer): array {
        $stelle = (string)($x['stelle'] ?? ''); $hzv = $x['art'] === 'hzv'; [$haevg, $lanr] = [$x['haevg'] ?? '', $x['lanr'] ?? '']; if ($hzv && $stelle !== '') $stelle = BescheidTeile::finden($haevg, $lanr); $wo = [$x['quartal'], $x['art'], $x['vertrag']]; $daten = self::packen($x['daten']); $alle = array_column(Speicher::zeilen('SELECT * FROM bescheide WHERE quartal = ? AND art = ? AND vertrag = ?', $wo), null, 'stelle');
        $lesen = static function (array $da): array { $alt = (array)json_decode($da['daten'], true); $m = current(array_intersect($alt['hinweise'] ?? [], ['mehrere', 'ohne'])); if ($m !== false) $alt['hinweise'] = array_values(array_diff($alt['hinweise'], ['mehrere', 'ohne'])); $zu = array_intersect_key($alt, ['zuordnung' => 1]); unset($alt['zuordnung']); return [$alt, $m, $zu]; };
        $gleich = static fn(array $da): bool => json_encode($lesen($da)[0], JSON_UNESCAPED_UNICODE) === $daten; $sicher = $stelle !== '' && isset($alle[$stelle]);
        // Am selben Tag zwei Mitteilungen der KV mit verschiedenen Summen: ebenfalls vermutlich zwei Betriebsstätten
        $fremd = static fn(array $da): bool => match ($x['art']) { 'hzv' => self::anderer($lesen($da)[0], $x['daten'], $x['quartal'], $x['datum'] !== '' && $x['datum'] === $da['datum']), 'richtig' => $x['datum'] !== '' && $x['datum'] === $da['datum'] && ($a = $lesen($da)[0]['gesamt'] ?? null) !== null && isset($x['daten']['gesamt']) && $a !== $x['daten']['gesamt'], default => count($alle) > 1 };
        // Mit wem könnte er derselbe sein? Genau dieselben Zahlen zählen nie zweimal, außer es sind sicher zwei Ärzte
        $da = $alle[$stelle] ?? null; $merken = static fn(string $s, bool $nr): mixed => BescheidTeile::merken(BescheidTeile::seite($x['art']), $s, $x['arzt'] ?? '', $nr ? $haevg : '', $nr ? $lanr : '');
        if (!$sicher) {
            $m = array_filter($alle, static fn(array $y): bool => $hzv ? BescheidTeile::unklar($y['stelle'], $haevg, $lanr) || (!BescheidTeile::andereLanr($y['stelle'], $lanr) && $gleich($y)) : $stelle === '' || $y['stelle'] === '');
            $l = array_filter($m, $gleich) ?: (count($m) > 1 ? array_filter($m, static fn(array $y): bool => !$fremd($y)) : $m); if ($m && count($l) !== 1) return ['anderer', '', true]; $da = $l ? reset($l) : null;
        }
        if ($da === null) {
            $merken($stelle, true);
            // Jetzt stehen beide da: Der Hinweis auf einen zweiten hat sich erledigt
            foreach ($alle as $y) { [$alt, $m, $zu] = $lesen($y); if ($m !== false) Speicher::tun('UPDATE bescheide SET daten = ? WHERE ' . self::WO, [self::packen($zu + $alt), ...$wo, $y['stelle']]); }
            self::ablegen($x, $stelle, $daten, $wer); return [$alle ? 'dazu' : 'neu', $stelle];
        }
        [$alt, $mehrere, $zu] = $lesen($da); $selber = $gleich($da);
        if (!$selber && !$sicher && $fremd($da)) {
            // Fehlt die Nummer nur beim vorhandenen, kann ein neues Einlesen sie ergänzen; sonst hilft es nicht
            $ohne = $stelle === '' || $da['stelle'] !== ''; if ($hzv) { $alt['hinweise'][] = $ohne ? 'ohne' : 'mehrere'; Speicher::tun('UPDATE bescheide SET daten = ? WHERE ' . self::WO, [self::packen($zu + $alt), ...$wo, $da['stelle']]); }
            return ['anderer', $da['stelle'], $ohne];
        }
        $merken($da['stelle'] === '' ? $stelle : $da['stelle'], $selber || $sicher || $da['stelle'] === '');
        if ($da['stelle'] === '' && $stelle !== '') { Speicher::tun('UPDATE bescheide SET stelle = ? WHERE ' . self::WO, [$stelle, ...$wo, '']); Nachmelden::umziehen(self::quelle($x['art'], $x['vertrag'], $x['quartal']), self::quelle($x['art'], $x['vertrag'], $x['quartal'], $stelle)); $da['stelle'] = $stelle; }
        if ($selber) { if ($x['datum'] > $da['datum']) Speicher::tun('UPDATE bescheide SET datum = ? WHERE ' . self::WO, [$x['datum'], ...$wo, $da['stelle']]); return ['da', $da['stelle']]; }
        if ($x['datum'] !== '' && $da['datum'] !== '' && $x['datum'] < $da['datum']) return ['aelter', $da['stelle']];
        if ($mehrere !== false) { $x['daten']['hinweise'][] = $mehrere; $daten = self::packen($x['daten']); }
        self::ablegen($x, $da['stelle'], $daten, $wer); return ['ersetzt', $da['stelle']];
    }
    private static function ablegen(array $x, string $stelle, string $daten, string $wer): void { Speicher::tun('INSERT OR REPLACE INTO bescheide(quartal, art, vertrag, stelle, datum, zeit, wer, daten) VALUES(?, ?, ?, ?, ?, ?, ?, ?)', [$x['quartal'], $x['art'], $x['vertrag'], $stelle, $x['datum'], Quartal::jetzt(), $wer, $daten]); }
    /** Gehört der Nachweis vermutlich zu einem anderen Arzt? Am selben Tag genügt jede andere Summe; sonst müssen Leistungen oder Eingeschriebene um mehr als ein Zwanzigstel abweichen, eine Berichtigung ändert weniger. Nur gefragt, wenn auf einem der beiden die Nummer des Arztes fehlt. */
    private static function anderer(array $alt, array $neu, string $q, bool $tag): bool {
        [$a, $b] = [$alt['buchung']['leistung'], $neu['buchung']['leistung']]; if ($tag) return $a !== $b;
        $weit = static fn(int $a, int $b, int $mind): bool => abs($a - $b) > max($mind, intdiv(max(abs($a), abs($b)), 20));
        return $weit($a, $b, 10000) || (isset($alt['faelle'][$q][3], $neu['faelle'][$q][3]) && $weit($alt['faelle'][$q][3], $neu['faelle'][$q][3], 3));
    }
    /** Alles Gelesene, das neueste Quartal zuerst. Je Vertrag bzw. Art der KV steht genau ein Eintrag da; haben mehrere Ärzte oder Betriebsstätten einen eigenen Bescheid, sind sie zusammengezählt und einzeln unter „teile“. @return array<string, list<array<string,mixed>>> Quartal → Bescheide mit daten als Liste */
    public static function bestand(): array {
        $je = $aus = []; foreach (Speicher::zeilen("SELECT * FROM bescheide ORDER BY quartal DESC, art = 'hzv' DESC, art, vertrag, stelle") as $z) $je[$z['quartal']][$z['art'] . '|' . $z['vertrag']][] = ['daten' => (array)json_decode($z['daten'], true)] + $z;
        foreach ($je as $q => $l) $aus[$q] = array_map(static fn(array $t): array => count($t) === 1 ? $t[0] : BescheidTeile::zusammen($t), array_values($l));
        return $aus;
    }
    /** Die einzelnen Bescheide eines Eintrags aus bestand(). @return list<array<string,mixed>> */
    public static function teile(array $b): array { return $b['teile'] ?? [$b]; }
    /** @return list<array<string,mixed>> */
    public static function zum(string $q): array { return self::bestand()[$q] ?? []; }
    /** @param ?string $stelle nur den dieses Arztes oder dieser Betriebsstätte; null = alle dieser Art */
    public static function entfernen(string $q, string $art, string $vertrag, ?string $stelle = null): bool {
        return Speicher::schreiben(static function () use ($q, $art, $vertrag, $stelle): bool {
            $l = array_column(Speicher::zeilen('SELECT stelle FROM bescheide WHERE quartal = ? AND art = ? AND vertrag = ?' . ($stelle === null ? '' : ' AND stelle = ?'), $stelle === null ? [$q, $art, $vertrag] : [$q, $art, $vertrag, $stelle]), 'stelle'); if (!$l) return false;
            if ($art === 'hzv') BescheidWerte::kuerzungMerken($q, $vertrag);
            foreach ($l as $s) { Speicher::tun('DELETE FROM bescheide WHERE ' . self::WO, [$q, $art, $vertrag, $s]); Nachmelden::entfernen(self::quelle($art, $vertrag, $q, $s)); }
            BescheidTeile::aufraeumen(); return true;
        });
    }

    // ---- Werkzeug der beiden Leser
    /** „1.234,50“ → Cent */
    public static function cent(string $t): int {
        $t = str_replace('.', '', trim($t)); $minus = str_starts_with($t, '-'); [$a, $b] = array_pad(explode(',', ltrim($t, '-')), 2, '00');
        if (strlen($a) > 10) throw new \InvalidArgumentException('Eine Zahl auf dem Bescheid ist unlesbar. Es wurde nichts übernommen.');
        return ((int)$a * 100 + (int)substr(str_pad($b, 2, '0'), 0, 2)) * ($minus ? -1 : 1);
    }
    public static function ganz(string $t): int { return intdiv(self::cent($t), 100); }
    /** „14.12.2026“ → „2026-12-14“; '' = kein Tag */
    public static function tag(string $t): string { return preg_match('/^(\d\d)\.(\d\d)\.(20\d\d)$/D', $t, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? "$m[3]-$m[2]-$m[1]" : ''; }
    /** Zum Vergleichen: nur Buchstaben und Ziffern */
    public static function norm(string $t): string { static $m = []; if (isset($m[$t])) return $m[$t]; if (count($m) > 20000) $m = []; return $m[$t] = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($t)); }
    /** @param array<array-key, list<string>> $texte Kennung → Schreibweisen @return array<string,string> Text → Kennung */
    public static function buch(array $texte): array { $aus = []; foreach ($texte as $id => $l) foreach ($l as $t) $aus[self::norm($t)] ??= (string)$id; return $aus; }
    /** Bezeichnung → Kennung; '' = unbekannt. Beginnt sie mit einer bekannten fünfstelligen Ziffer, ist diese die Kennung („ziffer:89140“); jede andere Zahl könnte eine Patientennummer oder Postleitzahl sein. @param array<array-key, true> $ziffern Regelwerk::ziffern() */
    public static function kennung(string $t, array $buch, bool $anfang = false, array $ziffern = []): string {
        $n = self::norm($t); if ($n === '') return '';
        if (isset($buch[$n])) return $buch[$n];
        if ($ziffern && preg_match('/^((\d{5})[A-Z]?)\s+\p{L}/u', trim($t), $m) === 1 && isset($ziffern[$m[2]])) return 'ziffer:' . $m[1];
        if (!$anfang || mb_strlen($n) < 12) return '';
        $l = []; foreach ($buch as $x => $id) if (str_starts_with((string)$x, $n)) $l[$id] = true;      // in den Listen ist die Bezeichnung oft abgeschnitten
        return count($l) === 1 ? (string)array_key_first($l) : '';
    }
    /**
     * Bezeichnungen brechen um, die Zahlen stehen dann in der ersten oder der letzten Zeile: Probiert wird die Zeile allein, mit der Zeile davor, mit der danach und mit beiden.
     * @param list<array{0:string, 1:mixed}> $zeilen Text und Werte, null = Zeile ohne Zahlen @param array<string,string> $buch @param array<array-key, true> $ziffern @return list<array{0:string, 1:mixed}> Kennung ('' = unbekannt) und Werte
     */
    public static function verbinden(array $zeilen, array $buch, array $ziffern = []): array {
        $aus = []; $weg = [];
        foreach ($zeilen as $i => [$t, $w]) {
            if ($w === null) continue;
            $vor = []; for ($j = $i - 1; $j >= 0 && $j >= $i - 3 && $zeilen[$j][1] === null && !isset($weg[$j]); $j--) $vor[] = $j;
            $nach = []; for ($j = $i + 1; $j <= $i + 3 && isset($zeilen[$j]) && $zeilen[$j][1] === null; $j++) $nach[] = $j;
            $id = '';
            // Zuerst jede bekannte Bezeichnung, danach nur die Ziffer am Anfang: Sonst gälte eine umgebrochene Zeile schon als „Ziffer 01624“
            foreach ($ziffern ? [[], $ziffern] : [[]] as $zi) for ($a = 0; $a <= count($vor) && $id === ''; $a++) for ($b = 0; $b <= count($nach) && $id === ''; $b++) {
                $l = [...array_reverse(array_slice($vor, 0, $a)), $i, ...array_slice($nach, 0, $b)];
                if (($id = self::kennung(implode(' ', array_map(static fn(int $j): string => $zeilen[$j][0], $l)), $buch, false, $a === 0 ? $zi : [])) !== '') foreach ($l as $j) $weg[$j] = true;
            }
            $aus[] = [$id, $w];
        }
        return $aus;
    }
}
