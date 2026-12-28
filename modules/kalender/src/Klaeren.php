<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Bitte klären“ nach einer Buchung auf der Homepage oder am Telefonmenü: Dem Patienten sagt niemand, dass etwas auffiel (sonst ließe sich ausprobieren, wer hier Patient ist). Dafür steht
 * es hier, je Fall eine Zeile mit einem Knopf. „Erledigt“ merkt sich, wer und wann. In der Tabelle stehen nur Nummern, nie Angaben zum Patienten.
 */
final class Klaeren {
    /** Grund → [Text für die Liste, Text für Hinweise ohne Patient] */
    public const GRUENDE = [
        'unbekannt' => 'steht so nicht im Verzeichnis. Bitte Name und Geburtsdatum prüfen.',
        'doppelt' => 'hat schon einen Termin',
        'viele' => 'ist einer von mehreren Terminen mit derselben Handynummer. Bitte prüfen, ob das stimmt.',
        'angaben' => 'hat keinen Namen angegeben. Bitte anrufen.',
        'link' => 'hat über einen Terminlink gebucht, der für diese Zeit nicht galt. Bitte beim Patienten nachfragen.',
        'ohne_sms' => 'hat keine gültige Handynummer angegeben und deshalb keine Bestätigung.',
        'oft' => 'hat keine Bestätigung bekommen. An diese Handynummer gingen in den letzten 24 Stunden schon mehrere.',
        'platz' => 'hat online gebucht, die Zeit war aber schon vergeben. Der Termin ist eingeschoben.',
        'spaet' => 'hat online gebucht, die Buchung kam erst nach der Uhrzeit an.',
        'unlesbar' => 'Die Angaben dazu sind nicht lesbar. Die Zeit ist gesperrt.',
        'fehlt' => 'Der Termin dazu fehlt hier. Der Patient hat vielleicht schon eine SMS. Die Zeit ist gesperrt.',
        // Wollte über den Link der SMS verschieben (Klasse Verschieben); platz = die gewünschte Zeit. An der Tagesliste steht dafür der Knopf „Verlegen“
        'verschieben_oft' => 'Schon dreimal verschoben.',
        'verschieben_alt' => 'Die Praxis hatte ihn inzwischen verlegt.',
        'verschieben_spaet' => 'Zu kurz vorher.',
        'verschieben_weg' => 'Die Zeit war schon weg.',
        // Regeln je Patient (Regeln::gebucht); was genau nicht passt, steht in text()
        'regel' => 'Bitte prüfen, ob der Termin so bleiben kann.',
        'abstand' => 'hat online eine andere Zeit gewählt. Der Abstand zu einem anderen Termin passt nicht mehr.',
        // Am Telefonmenü gebucht (Termine::menue): Der Name steht nur auf Band; erledigt sich mit der Zuordnung
        'telefon' => 'hat am Telefon gebucht. Bitte Aufnahme anhören und Patient zuordnen.',
        // Automatischer Anruf vor dem Termin (Erinnerungsanruf)
        'anruf_verlegen' => 'möchte einen anderen Termin. Das hat der Patient beim automatischen Anruf gewählt. Bitte zurückrufen.',
        'anruf_offen' => 'hat den automatischen Anruf gehört, aber nichts gewählt. Bitte zurückrufen.',
        'anruf_nicht' => 'war beim automatischen Anruf nicht zu erreichen. Bitte selbst an den Termin erinnern.',
        'anruf_aus' => 'sollte heute automatisch angerufen werden, das ging nicht. Bitte selbst an den Termin erinnern.',
        'verschieben_nachher' => 'Der Wunsch kam erst nach der Uhrzeit des Termins hier an. Bitte anrufen.',
    ];
    private const OFFEN = "('halten', 'vorgemerkt', 'gebucht')";

    /** Satz für die Tagesliste, ohne Patient. $z = Zeile aus offen() */
    public static function text(array $z): string {
        $grund = self::GRUENDE[$z['grund']] ?? 'Bitte prüfen.';
        if ($z['grund'] === 'abstand' && ($wie = Mehrere::hinweise((int)$z['termin']))) return 'hat online eine andere Zeit gewählt. ' . implode(' ', $wie);
        if ($z['grund'] === 'regel' && ($t = Termine::eins(\kal_modul(), (int)$z['termin'])) && ($wie = Regeln::hinweise(\kal_modul(), $t['patient'], (string)$t['terminart'], (string)$t['tag'], $t['id'], $t['laut']))) return implode(' ', $wie) . ' Bitte prüfen, ob der Termin so bleiben kann.';
        if (!str_starts_with($z['grund'], 'verschieben')) return $grund;
        return 'wollte online auf ' . Zeit::kurz(Zeit::tagVon((int)$z['platz'])) . ', ' . Zeit::uhrVon((int)$z['platz']) . ' verschieben. ' . $grund . ($z['grund'] === 'verschieben_nachher' ? '' : ' Der Termin gilt weiter wie bisher.');
    }

    public static function melden(string $grund, ?int $termin, string $platz = '', string $buchung = ''): void {
        // Wer es mehrmals versucht, steht einmal da, mit seinem letzten Wunsch
        if ($termin !== null && str_starts_with($grund, 'verschieben')) Speicher::tun("DELETE FROM klaeren WHERE termin = ? AND erledigt = 0 AND grund LIKE 'verschieben%'", [$termin]);
        Speicher::tun('INSERT INTO klaeren(termin, platz, buchung, grund, zeit) VALUES(?, ?, ?, ?, ?)', [$termin, $platz, $buchung, $grund, Zeit::jetzt()]);
    }

    /**
     * Offene Fälle, frühester zuerst. Ist der Termin abgesagt, verlegt oder vorbei, hat er sich erledigt. Ohne Angaben zum Patienten.
     * @return list<array{id:int, grund:string, termin:int, tag:string, uhr:string, platz:string}>
     */
    public static function offen(): array {
        $liste = Ausfall::inListe();
        $o = array_map(static function (array $z): array {
            $beginn = $z['termin'] !== null ? (int)$z['beginn'] : (int)$z['platz'];
            return ['id' => (int)$z['id'], 'grund' => (string)$z['grund'], 'termin' => (int)$z['termin'], 'tag' => Zeit::tagVon($beginn), 'uhr' => Zeit::uhrVon($beginn), 'platz' => (string)$z['platz']];
        }, Speicher::zeilen('SELECT k.*, t.beginn FROM klaeren k LEFT JOIN termine t ON t.id = k.termin WHERE k.erledigt = 0 AND (k.termin IS NULL OR t.stand IN ' . self::OFFEN . ') AND COALESCE(t.tag, ?) >= ? AND (k.termin IS NOT NULL OR CAST(k.platz AS INTEGER) > CAST(? AS INTEGER))
            ORDER BY COALESCE(t.beginn, CAST(k.platz AS INTEGER)), k.id', [Zeit::heute(), Zeit::heute(), (int)Zeit::punkt(Zeit::heute(), 0)]));
        return $liste ? array_values(array_filter($o, static fn(array $z): bool => !in_array($z['termin'], $liste, true))) : $o;
    }

    /** Kommt dieser Fall vom automatischen Anruf vor dem Termin? */
    public static function vomAnruf(array $z): bool { return str_starts_with($z['grund'], 'anruf_'); }

    /** Vermerk „wer“ an einem Wunsch zu verschieben, den das Verlegen erledigt hat. */
    private const VERLEGT = 'verlegt';

    /** Nach dem Verlegen gilt der Fall für den neuen Termin; ein Wunsch zu verschieben ist damit erledigt. Wird das Verlegen zurückgenommen ($zurueck), steht er wieder da, und was inzwischen dazukam, bleibt offen. */
    public static function umziehen(int $von, int $nach, bool $zurueck = false): void {
        Speicher::tun("UPDATE klaeren SET erledigt = 0, wer = '' WHERE termin = ? AND wer = ? AND (grund LIKE 'verschieben%' OR grund LIKE 'anruf%')", [$nach, self::VERLEGT]);
        if (!$zurueck) Speicher::tun("UPDATE klaeren SET erledigt = ?, wer = ? WHERE termin = ? AND erledigt = 0 AND (grund LIKE 'verschieben%' OR grund LIKE 'anruf%')", [Zeit::jetzt(), self::VERLEGT, $von]);
        Speicher::tun('UPDATE klaeren SET termin = ? WHERE termin = ? AND erledigt = 0', [$nach, $von]);
    }

    public static function erledigt(int $id, string $wer): void { Speicher::tun('UPDATE klaeren SET erledigt = ?, wer = ? WHERE id = ? AND erledigt = 0', [Zeit::jetzt(), mb_substr($wer, 0, 120), $id]); }

    /** Diese Fälle eines Termins haben sich erledigt. @param list<string> $gruende */
    public static function erledigtZu(int $termin, array $gruende, string $wer): void { foreach ($gruende as $g) Speicher::tun('UPDATE klaeren SET erledigt = ?, wer = ? WHERE termin = ? AND grund = ? AND erledigt = 0', [Zeit::jetzt(), mb_substr($wer, 0, 120), $termin, $g]); }

    /** „Zeit freigeben“ nach einer unlesbaren oder fehlenden Buchung. */
    public static function freigeben(\PraxisherzModul $k, int $id, string $wer): void {
        $z = Speicher::zeile("SELECT * FROM klaeren WHERE id = ? AND erledigt = 0 AND grund IN ('unlesbar', 'fehlt')", [$id]);
        if (!$z) return;                                                                             // zwei klicken dasselbe
        self::erledigt($id, $wer);
        Online::freigeben($k, (string)$z['platz'], (string)$z['buchung']);
    }
}
