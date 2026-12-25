<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Verpasste und kurzfristig abgesagte oder verschobene Termine zählen, nur als Anzeige für das Team; der Patient erfährt davon nichts. Ab wann das Team jemanden ansprechen soll, regelt Regeln. Vorgabe aus;
 * solange der Schalter aus ist, tut kein Aufruf etwas. „Kurzfristig“ heißt genau: Der Patient hat vorher die Warnung gesehen (terminarten.warn_minuten, 0 = nie). Nie gezählt wird,
 * was die Praxis absagt oder verlegt, und niemand, der nicht sicher feststeht. Eine Zeile hängt an der Person und an der Kennung des Termins; sie bleibt zwölf Monate, auch wenn
 * der Termin selbst schon gelöscht ist.
 */
final class Zaehler {
    /** Was angezeigt wird, in dieser Reihenfolge */
    public const WAS = ['nicht_erschienen' => 'nicht erschienen', 'abgesagt_kurz' => 'kurzfristig abgesagt', 'verschoben_kurz' => 'kurzfristig verschoben'];

    /** Schalter „Verpasste und kurzfristig abgesagte Termine zählen“; Vorgabe aus */
    public static function an(): bool { return Speicher::wert('zaehler_an') === '1'; }

    public static function einschalten(): void {
        if (self::an()) return;
        Speicher::setzen('zaehler_an', '1');
        Speicher::setzen('zaehler_seit', Zeit::heute());
    }

    /** Ausschalten löscht alles, was gezählt wurde. */
    public static function ausschalten(): void {
        Speicher::schreiben(static function (): void {
            Speicher::tun("DELETE FROM zaehler WHERE was <> 'termin'");                                  // „termin“ gehört zur Höchstzahl je Quartal (Regeln)
            Speicher::setzen('zaehler_an', '0');
            Speicher::setzen('zaehler_seit', '');
        });
    }

    /** @return array{seit:string, verpasst:int, kurz:int} für die Einstellungen */
    public static function zahlen(): array {
        return ['seit' => Speicher::wert('zaehler_seit'), 'verpasst' => Speicher::zahl("SELECT COUNT(*) FROM zaehler WHERE was = 'nicht_erschienen'"), 'kurz' => Speicher::zahl("SELECT COUNT(*) FROM zaehler WHERE was IN ('abgesagt_kurz', 'verschoben_kurz')")];
    }

    /** Hätte (oder hat) der Patient zu diesem Zeitpunkt die Warnung gesehen? $t = Zeile aus termine oder Termine::eins() */
    public static function kurzfristig(array $t, int $zeit): bool {
        $warn = (int)(Terminarten::eine((string)$t['terminart'])['warn_minuten'] ?? 0);
        return $warn > 0 && $zeit > (int)$t['beginn'] - $warn * 60 && $zeit <= (int)$t['beginn'];
    }

    /** Steht sicher fest, wer das ist? Hat er selbst gebucht, nur, wenn Name, Geburtsdatum und hinterlegte Nummer stimmten; sonst braucht es eine Patientennummer. */
    public static function sicher(array $t): bool {
        return $t['person'] !== null && (!Termine::selbstGebucht($t) || (int)$t['sicher'] === 1) && Speicher::zahl('SELECT COUNT(*) FROM personen WHERE id = ? AND nummer_hash IS NOT NULL', [$t['person']]) > 0;
    }

    /** Einmal je Termin und Anlass zählen. $t = Zeile aus termine; $zeit = wann der Patient absagte oder verschob (0 = zählt immer, „nicht erschienen“) */
    public static function eintragen(array $t, string $was, int $zeit = 0): void {
        if (!self::an() || !isset(self::WAS[$was]) || ($zeit && !self::kurzfristig($t, $zeit)) || !self::sicher($t)) return;
        if (!empty(Terminarten::eine((string)$t['terminart'])['anruf'])) return;                      // die Praxis ruft an: „nicht erreicht“ ist kein verpasster Termin
        Speicher::tun('INSERT OR IGNORE INTO zaehler(person, tag, was, terminart, termin_kennung) VALUES(?, ?, ?, ?, ?)', [$t['person'], $t['tag'], $was, $t['terminart'], $t['kennung']]);
    }

    /** „Nicht erschienen“ zurückgenommen oder Absage zurückgeholt: war nichts. */
    public static function weg(string $kennung, string $was): void { Speicher::tun('DELETE FROM zaehler WHERE termin_kennung = ? AND was = ?', [$kennung, $was]); }

    /** Einträge zu diesem Patienten, neueste zuerst. @return list<array{id:int, tag:string, was:string}> */
    public static function fuer(\PraxisherzModul $k, array $patient): array {
        if (!self::an()) return [];
        $o = [];
        foreach (Termine::personenVon($k, $patient) as $p) foreach (Speicher::zeilen('SELECT id, tag, was FROM zaehler WHERE person = ? ORDER BY tag DESC, id DESC', [$p]) as $z) if (isset(self::WAS[$z['was']])) $o[] = ['id' => (int)$z['id'], 'tag' => (string)$z['tag'], 'was' => (string)$z['was']];
        return $o;
    }

    /** „In 12 Monaten: 2 × nicht erschienen, 1 × kurzfristig abgesagt“, '' = nichts */
    public static function satz(array $eintraege): string {
        $n = array_count_values(array_column($eintraege, 'was'));
        $t = [];
        foreach (self::WAS as $was => $text) if (!empty($n[$was])) $t[] = $n[$was] . ' × ' . $text;
        return $t ? 'In 12 Monaten: ' . implode(', ', $t) : '';
    }

    /** Graue Zeile am offenen Termin; mit data-kal-p, damit „Namen ausblenden“ sie mit ausblendet */
    public static function zeile(\PraxisherzModul $k, array $patient): string { return ($e = self::fuer($k, $patient)) ? ErinnerungAnsicht::zaehler($e) : ''; }

    /** Knopf „Entschuldigt“: Der Eintrag verschwindet; im Verlauf des Termins steht, wer das war. @return array<string,mixed> der gelöschte Eintrag für „Rückgängig“, [] = gab es nicht mehr */
    public static function entschuldigt(\PraxisherzModul $k, int $id, string $wer): array {
        return Speicher::schreiben(static function () use ($k, $id, $wer): array {
            $z = Speicher::zeile('SELECT * FROM zaehler WHERE id = ?', [$id]);
            if (!$z) return [];                                                                       // zwei klicken dasselbe
            Speicher::tun('DELETE FROM zaehler WHERE id = ?', [$id]);
            $t = Speicher::zeile('SELECT id FROM termine WHERE kennung = ?', [$z['termin_kennung']]);
            if ($t) Speicher::verlauf($k, (int)$t['id'], (int)$z['person'], 'entschuldigt', $wer);
            return array_intersect_key($z, ['person' => 1, 'tag' => 1, 'was' => 1, 'terminart' => 1, 'termin_kennung' => 1]);
        });
    }

    /** „Entschuldigt“ zurücknehmen. @param array<string,mixed> $z was entschuldigt() lieferte */
    public static function zurueck(\PraxisherzModul $k, array $z, string $wer): bool {
        return self::an() && Speicher::schreiben(static function () use ($k, $z, $wer): bool {
            if (!isset(self::WAS[$z['was'] ?? '']) || !Speicher::zeile('SELECT id FROM personen WHERE id = ?', [$z['person'] ?? 0])) return false;
            Speicher::tun('INSERT OR IGNORE INTO zaehler(person, tag, was, terminart, termin_kennung) VALUES(?, ?, ?, ?, ?)', [$z['person'], $z['tag'], $z['was'], $z['terminart'], $z['termin_kennung']]);
            if ($t = Speicher::zeile('SELECT id FROM termine WHERE kennung = ?', [$z['termin_kennung']])) Speicher::verlauf($k, (int)$t['id'], (int)$z['person'], 'doch nicht entschuldigt', $wer);
            return true;
        });
    }

    /** Stündliche Pflege, vor dem Löschen von Personen ohne Termin: nach zwölf Monaten weg */
    public static function loeschen(): void { Speicher::tun('DELETE FROM zaehler WHERE tag < ?', [((int)substr(Zeit::heute(), 0, 4) - 1) . substr(Zeit::heute(), 4)]); }

    /** Löschfristen für „Einrichtung → Übersichten“. @return list<array{was:string, nach:string, link:string}> */
    public static function fristen(): array { return self::an() ? [['was' => 'Verpasste und kurzfristig geänderte Termine (Zähler je Patient)', 'nach' => '12 Monaten', 'link' => '/kalender/einstellungen#zaehler']] : []; }
}
