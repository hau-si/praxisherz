<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Löschfristen des Moduls (fristen.json, eingestellt nur unter Einrichtung → Übersichten). grenze() null heißt überall: nichts löschen.
 * Früher standen fünf davon in den Einstellungen des Moduls. Diese Werte gelten weiter, bis ein Admin dort etwas anderes einträgt.
 */
final class Aufbewahrung {
    /** Frist => [Einstellungen, Feld, kleinster, größter Wert] aus der Zeit vor den zentralen Fristen */
    private const FRUEHER = ['abgelegt' => ['einstellungen', 'behalten_tage', 1, 365], 'abgelaufen' => ['einstellungen', 'abgelaufen_tage', 1, 365], 'ohne_patient' => ['einstellungen', 'ohne_tage', 7, 365],
        'scores_verlauf' => ['score_einstellungen', 'verlauf_tage', 1, 3650], 'scores_angaben' => ['score_einstellungen', 'angaben_tage', 1, 3650]];

    private static function frueher(string $name): ?int {
        [$wo, $feld, $min, $max] = self::FRUEHER[$name];
        $d = json_decode(Speicher::wert($wo), true);
        return is_int($d[$feld] ?? null) ? max($min, min($max, $d[$feld])) : null;
    }

    /** Was die Praxis früher im Modul eingestellt hat; null = nie etwas */
    public static function bisher(string $name): ?int {
        if ($name === 'zurueckgezogen') {       // früher 7 Tage, aber nie länger als abgelaufene Einladungen
            $a = self::frueher('abgelaufen');
            return $a !== null && $a < 7 ? $a : null;
        }
        if ($name === 'scores_angaben') {       // früher mindestens so lange wie der Verlauf und wie das Vorbelegen
            [$v, $a] = [self::frueher('scores_verlauf'), self::frueher('scores_angaben')];
            return $v === null && $a === null ? null : max($v ?? 730, $a ?? 180);
        }
        return isset(self::FRUEHER[$name]) ? self::frueher($name) : null;
    }

    /** Diese Angaben der alten Einstellungen beim Speichern der übrigen behalten. @return array<string,int> */
    public static function behalten(string $wo): array {
        $o = [];
        foreach (self::FRUEHER as $name => [$w, $feld]) if ($w === $wo && ($x = self::frueher($name)) !== null) $o[$feld] = $x;
        return $o;
    }

    /** Was davor liegt, darf weg; null = nichts löschen */
    public static function grenze(string $name, int $jetzt): ?int {
        $g = fb_modul()->fristen()->grenze($name, self::bisher($name), $jetzt);
        if ($name !== 'scores_angaben' || $g === null) return $g;
        $v = self::grenze('scores_verlauf', $jetzt);      // gemerkte Angaben bleiben mindestens so lange wie der Verlauf
        return $v === null ? null : min($g, $v);
    }

    /** Wann verschwindet, was seit $seit zählt? null = nie oder unbekannt */
    public static function endet(string $name, int $seit): ?int { return fb_modul()->fristen()->endet($name, $seit, self::bisher($name)); }

    public static function text(string $name, bool $nach = false): string { return fb_modul()->fristen()->text($name, self::bisher($name), $nach); }

    // ---- Zeilen für die Übersicht der Basis ---------------------------------------------------------------------------

    /** @return list<array<string,mixed>> */
    public static function auskunft(): array {
        $f = fb_modul()->fristen();
        $zeile = static fn(string $name, string $sql): array => $f->auskunft($name, self::bisher($name), static fn(): array => Speicher::pdo()->query($sql)->fetchAll(\PDO::FETCH_NUM));
        $fest = "vertretung = '" . FesteLinks::MARKE . "'";
        // Bytes: Bogen, Antworten und die Dokumente des Patienten dazu
        $bogen = static fn(string $zeit, string $wo): string => "SELECT $zeit, 800 + LENGTH(bogen) + LENGTH(antworten) + LENGTH(teile) + LENGTH(daten)
            + COALESCE((SELECT SUM(groesse) FROM anlagen a WHERE a.einladung = einladungen.id AND a.pdf = 1), 0) FROM einladungen WHERE $wo";
        $monate = (int)Speicher::wert('ds_monate') ?: Datenschutz::MONATE_MAX;
        return [
            $zeile('abgelegt', $bogen('abgelegt', "status = 'abgelegt' AND NOT $fest")),
            $zeile('abgelaufen', $bogen('geaendert', "status = 'abgelaufen'")),
            $zeile('zurueckgezogen', $bogen('geaendert', "status = 'zurueckgezogen'")),
            $zeile('ohne_patient', $bogen('ausgefuellt', "$fest AND status = 'ausgefuellt'")),
            $zeile('scores_verlauf', 'SELECT zeit, 120 + LENGTH(daten) FROM score_ergebnisse'),
            $zeile('scores_angaben', 'SELECT geaendert, 100 + LENGTH(daten) FROM score_angaben'),
            $zeile('datenschutz', "SELECT CAST(strftime('%s', unterschrieben, 'unixepoch', '+$monate months') AS INTEGER) AS ende, 250 FROM datenschutz WHERE ende < " . time()),
            ...(Lehranmeldung::personalDa() ? [$f->auskunft('lehranmeldung')] : []),
        ];
    }
}
