<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminart zur Blutabnahme. Was sie dazu macht, ist allein die Eigenschaft terminarten.labor, nie der Name. Angelegt wird sie mit einem Klick, aber ausgeschaltet und ohne Buchung durch Patienten; dazu gehört der Fragebogen
 * mit den Zusatzwerten, den das Modul Fragebogen als solchen meldet (Terminbogen::labor). Auf Wunsch bekommt der Patient ihn zwei Praxistage vorher noch einmal, um etwas zu ergänzen (erinnern, Vorgabe aus).
 */
final class Blutabnahme {
    private const NAME = 'Blutabnahme';
    public const DAUER = 5;
    /** Steht in der SMS und auf dem Zettel; Insulin, Tabletten und der Grund nie in der SMS */
    public const HINWEIS = 'Bitte 12 Stunden vorher nichts essen, Wasser ist erlaubt.';
    public const VORBEREITUNG = 'Bitte 12 Stunden vorher nichts essen, Wasser ist erlaubt. Bei Insulin oder Tabletten gegen Blutzucker bitte vorher anrufen.';
    /** „Rückgängig“ und Protokoll: So heißt der Absender eines Bogens, der zum Ergänzen hinausging */
    public const WER = 'Erinnerung Blutabnahme';
    public const PRAXISTAGE = 2;
    private const UHR = [9, 18];
    /** Wer so kurzfristig gebucht hat, bekam den Bogen gerade erst */
    private const KURZ = 86400;
    /** So kurz vor dem Termin geht keiner mehr hinaus */
    private const VORHER = 43200;
    private const JE_LAUF = 10;

    public static function fehlt(): bool { return !Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE labor = 1'); }

    public static function ist(string $terminart): bool { return (int)(Terminarten::eine($terminart)['labor'] ?? 0) === 1; }

    /** Fragebogen mit den Zusatzwerten, den es gerade gibt */
    public static function bogen(): ?array { return array_values(array_intersect_key(Terminbogen::liste(), array_flip(Terminbogen::labor())))[0] ?? null; }

    /** Anlegen; gibt es schon eine Terminart mit diesem Namen, bleibt sie, wie sie ist, und ist jetzt die zur Blutabnahme. @return array{0:string, 1:bool} Kennung, neu angelegt */
    public static function anlegen(\PraxisherzModul $k): array {
        if (!self::fehlt()) throw new \InvalidArgumentException('Eine Terminart zur Blutabnahme gibt es schon.');
        $da = Speicher::zeile('SELECT kennung, bogen FROM terminarten WHERE lower(name) = lower(?)', [self::NAME]);
        $art = $da ? (string)$da['kennung'] : Terminarten::speichern($k, '', ['name' => self::NAME, 'dauer' => (string)self::DAUER, 'farbe' => '7', 'symbol' => 'tropfen', 'hinweis' => self::HINWEIS, 'vorbereitung' => self::VORBEREITUNG, 'aktiv' => '']);
        if (!$da) Speicher::tun('UPDATE terminarten SET online = 0, telefon = 0 WHERE kennung = ?', [$art]);
        Speicher::tun('UPDATE terminarten SET labor = 1 WHERE kennung = ?', [$art]);
        if (($da['bogen'] ?? null) === null && ($b = self::bogen())) Erstvorstellung::bogenWaehlen($art, ['bogen' => (string)$b['id']]);
        return [$art, !$da];
    }

    // ---- Noch etwas ergänzen? ---------------------------------------------------------------------------------------

    public static function an(): bool { return Speicher::wert('labor_erinnern') === '1'; }

    /** Tag, der so viele Praxistage vor diesem liegt: an Wochenenden, Feiertagen und in Schließungen zählt keiner. '' = in den letzten vier Wochen gab es nicht so viele */
    public static function praxistageVorher(array $paket, string $tag, int $n): string {
        for ($i = 1; $i <= 28; $i++) if (self::praxistag($paket, $t = Zeit::plus($tag, -$i)) && --$n === 0) return $t;
        return '';
    }
    public static function praxistag(array $paket, string $tag): bool {
        $l = Oeffnung::tag($paket, $tag);
        return $l['zu'] === '' && ($l['nur'] !== null ? $l['nur'] !== [] : ($l['sprech'] !== null ? $l['sprech'] !== [] : Zeit::wochentag($tag) <= 5));
    }

    /** Fällige Nachrichten schicken (stündlich mit der Pflege), je Termin einmal: nur mit Zustimmung zu Erinnerungen, nie nach der Unterschrift, nach einer Sicherung nie gesammelt nachgeholt. @return int Zahl der verschickten */
    public static function erinnern(\PraxisherzModul $k): int {
        $jetzt = Zeit::jetzt(); $stunde = intdiv(Zeit::minuteVon($jetzt), 60);
        if (!self::an() || $stunde < self::UHR[0] || $stunde >= self::UHR[1] || !($b = self::bogen()) || !Terminbogen::kann('ergaenzen') || Absage::wartet()) return 0;
        $paket = Oeffnung::paket($k); $n = 0;
        foreach (Speicher::zeilen("SELECT t.id, t.tag, t.vereinbart, t.sicher FROM termine t JOIN terminarten a ON a.kennung = t.terminart AND a.labor = 1 LEFT JOIN laborwuensche w ON w.termin = t.id
            WHERE t.stand IN ('vorgemerkt', 'gebucht') AND t.beginn > CAST(? AS INTEGER) AND t.tag <= ? AND COALESCE(w.vertrag, '') = '' AND NOT EXISTS (SELECT 1 FROM terminboegen x WHERE x.termin = t.id AND x.wer = ?) ORDER BY t.beginn, t.id LIMIT 200", [$jetzt + self::VORHER, Zeit::plus(Zeit::heute(), 28), self::WER]) as $z) {
            $tag = self::praxistageVorher($paket, (string)$z['tag'], self::PRAXISTAGE); $ab = $tag === '' ? PHP_INT_MAX : (int)Zeit::punkt($tag, self::UHR[0] * 60);
            if ($ab > $jetzt || $ab <= Sicherungshalt::faellig() || $ab < (int)$z['vereinbart'] + self::KURZ) continue;
            $t = Termine::eins($k, (int)$z['id']);
            if (!$t || (Erinnerung::wohin($k, $t + ['sicher' => (int)$z['sicher']])['weg'] ?? '') === '') continue;
            try { Terminbogen::ergaenzen($k, (int)$z['id'], (int)$b['id'], self::WER); $n++; } catch (\InvalidArgumentException) { }        // keine Handynummer, zu jung: Dann bleibt es bei dem, was da ist
            if ($n >= self::JE_LAUF) break;
        }
        return $n;
    }
}
