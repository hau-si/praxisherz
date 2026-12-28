<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Nächster Termin je Patient, nur der Tag: aus der T2med-Sicherung (Lieferung „hinweise“, freiwilliges Feld, ab Werk aus) und aus dem Praxisherz-Kalender (termine.json im Austauschordner
 * auswertung_kalender). Vergangene Termine zählen nie, auch nicht als „nicht erschienen“.
 */
final class Termine {
    /** Nur Tests: Austauschordner mit dem Kalender */
    public static string $austausch = '/var/spool/praxisherz/austausch/auswertung_kalender';
    /** Der Kalender schreibt stündlich, wenn sich etwas ändert, und mindestens einmal am Tag. Älteres zählt nicht mehr. */
    private const ALT = 3 * 86400;
    /** @var ?array{zeit:int, tage:array<string,string>} */
    private static ?array $kalender = null;

    public static function an(): bool { return Einst::lesen('termine.an') === true; }
    /** @return list<string> abgewählte Terminarten (Kennungen des Agents) */
    public static function aus(): array { return array_values(array_filter((array)Einst::lesen('termine.aus', []), static fn(mixed $x): bool => is_string($x) && preg_match('/^[0-9a-f]{16}$/D', $x) === 1)); }
    /** @return list<array{k:string, name:string, n:int}> Terminarten aus der letzten Lieferung, nur für die Auswahl */
    public static function arten(): array { return array_values((array)Einst::lesen('termine.arten', [])); }
    public static function artenMerken(array $l): void { if ($l !== self::arten()) Einst::setzen('termine.arten', $l); }

    /** Der Kalender schreibt termine.json nur, solange hier „gewuenscht“ liegt; ohne Wunsch ist beides weg. Gesetzt erst mit einer Lieferung, die Termine enthält. */
    public static function wunsch(bool $an): void {
        $o = self::$austausch; $m = "$o/gewuenscht"; if (!@is_dir($o) || is_link($o)) return;
        if ($an) { if (!is_file($m) && @file_put_contents($m, '') !== false) @chmod($m, 0660); return; }
        foreach ([$m, "$o/termine.json"] as $f) if (is_file($f)) @unlink($f);
        self::$kalender = null;
    }
    /** Lesen ausgeschaltet oder Hinweise gelöscht: Namen der Terminarten und Datei des Kalenders weg; was abgewählt war, bleibt gemerkt */
    public static function weg(): void { if (Einst::lesen('termine.arten') !== null) Einst::weg('termine.arten'); self::wunsch(false); }
    /** Einstellungen (Admin): $an = lesen, $mit = angekreuzte Terminarten. Ausschalten löscht auch die schon gelieferten Tage. */
    public static function speichern(\PraxisherzModul $k, bool $an, array $mit): void {
        Speicher::schreiben(static function () use ($an, $mit): void {
            Einst::setzen('termine.an', $an);
            // Wer noch keine Liste gesehen hat, wählt nichts ab
            $alle = array_column(self::arten(), 'k'); $sichtbar = array_diff($alle, $mit); $aus = array_values(array_unique([...array_diff(self::aus(), $alle), ...$sichtbar])); sort($aus);
            if ($an) Einst::setzen('termine.aus', array_slice($aus, 0, 60));
        });
        if (!$an) { self::weg(); Patienten::ohneTermine($k); }
    }
    /** Zusatz zu den Vorgaben für den Agent; null = nicht fragen (aus, oder ein älterer Agent kann es nicht) */
    public static function frage(array $kann): ?array { return self::an() && in_array('termine', $kann, true) ? ['aus' => self::aus()] : null; }

    /** Kennt Praxisherz die Termine aus T2med? */
    public static function t2med(): bool { return self::an() && (Patienten::stand()['termine'] ?? false) === true; }
    private static function kalender(): array {
        if (self::$kalender !== null) return self::$kalender;
        $leer = ['zeit' => 0, 'tage' => []]; $f = self::$austausch . '/termine.json';
        $d = @is_file($f) && !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 8_000_000), true) : null;
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_int($d['zeit'] ?? null) || !is_array($d['termine'] ?? null) || $d['zeit'] < Quartal::jetzt() - self::ALT) return self::$kalender = $leer;
        $tage = [];
        foreach ($d['termine'] as $nr => $t) if (preg_match('/^[1-9]\d{0,11}$/D', (string)$nr) && is_string($t) && preg_match('/^\d{4}-\d\d-\d\d$/D', $t)) $tage[(string)$nr] = $t;
        return self::$kalender = ['zeit' => $d['zeit'], 'tage' => $tage];
    }
    public static function zuruecksetzen(): void { self::$kalender = null; }

    /** Tag des nächsten Termins ab heute, '' = keiner bekannt. @param array<string,mixed> $p Angaben aus Patienten::eins */
    public static function tag(array $p): string {
        $l = array_filter([(string)($p['naechster_termin'] ?? ''), self::kalender()['tage'][(string)$p['nr']] ?? ''], static fn(string $t): bool => $t !== '' && $t >= Quartal::heute());
        return $l ? min($l) : '';
    }
    /** Zeilen einer Liste um „termin“ ergänzen. @param list<array<string,mixed>> $l jede mit „kennung“ @return list<array<string,mixed>> */
    public static function dazu(\PraxisherzModul $k, array $l): array {
        if (!self::t2med()) return $l;
        $t = $l && Patienten::da() ? Patienten::termine($k) : [];
        foreach ($l as $i => $x) $l[$i]['termin'] = self::tag(['nr' => $x['nr'], 'naechster_termin' => $t[$x['kennung']] ?? '']);
        return $l;
    }
    /** Woher und wie alt, für die Zeile unter der Liste */
    public static function satz(): string {
        $z = self::kalender()['zeit'];
        return 'Termine aus T2med: Stand der Sicherung vom ' . Quartal::tag(Sicherung::tag((string)Patienten::stand()['stand'])) . ($z > 0 ? ', Praxisherz-Kalender: ' . \PraxisherzModul::wann($z, true, Quartal::jetzt()) : '') . '. Was seitdem vergeben wurde, fehlt hier noch.';
    }
}
