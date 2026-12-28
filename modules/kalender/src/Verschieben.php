<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Patienten verschieben ihren Termin selbst, über den Link der SMS. Für die Homepage ist das eine gewöhnliche Buchung: Welcher Termin gemeint ist, steht nur im verschlüsselten Paket.
 * Hier wird entschieden, in einem Schritt: Entweder gilt die neue Zeit, oder der Termin bleibt, wie er ist, und das Team sieht unter „Bitte klären“, was der Patient wollte. Nach
 * außen ist beides gleich; der Patient erfährt es aus der SMS. Hat die PRAXIS den Termin abgesagt, wählt der Patient über denselben Weg eine neue Zeit.
 */
final class Verschieben {
    /** So viel später darf ein Paket ankommen, als die Frist erlaubt (Sekunden). */
    private const SPIELRAUM = 300;
    public const TEXT_MAX = 300;
    public const VORBEREITUNG_MAX = 160;
    /** Längste Frist und längste Warnung, die das Plugin annimmt (Minuten). */
    public const BIS_MAX = 10080;
    public const WARN_MAX = 20160;

    /** Nimmt der Kalender Pakete der Art „verschieben“ überhaupt an? Erst dann stehen Regeln und Links dazu draußen. */
    public static function an(): bool { return true; }

    /** Ist die Terminart online für alle buchbar? Nur dann gibt es auf der Homepage Zeiten zur Wahl. */
    public static function buchbar(array $a): bool { return OnlineArten::oeffentlich($a); }

    /** Dürfen Patienten Termine dieser Terminart selbst verschieben? */
    public static function erlaubt(array $a): bool { return self::an() && (int)$a['verschieben'] === 1 && self::buchbar($a); }

    /**
     * Ein Paket „verschieben“ ausführen, in der Schreibsperre von OnlineEingang::annehmen und genau einmal. $d = entschlüsselter Inhalt, $z = Zeile aus online zur gewünschten Zeit
     * (null = gehört der Homepage nicht mehr), $platz = Beginn der gewünschten Zeit, $eingang = wann es auf dem Webspace ankam.
     * @return array{termin:?int, ergebnis:string} für online_eingang: der geltende Termin (null = keiner), ergebnis ok | nichts
     */
    public static function annehmen(\PraxisherzModul $k, array $d, string $buchung, ?array $z, int $platz, int $eingang): array {
        $platz = $z ? (int)$z['beginn'] : $platz;
        $t = Termine::zumLink(is_string($d['code'] ?? null) ? $d['code'] : '');
        $a = $t ? Terminarten::eine((string)$t['terminart']) : null;
        if ($t && $a && $t['stand'] === 'abgesagt') {                                                 // die Praxis hat abgesagt: neue Zeit für dieselbe Person, ohne Frist und Warnung
            if ($eingang > (int)$t['beginn'] + Aenderlink::neuTage() * 86400 + self::SPIELRAUM || ($z && $z['terminart'] !== $t['terminart']) || (!$z && $platz <= Zeit::jetzt())) return self::nein($buchung, $z, null);
            return self::ja(Termine::verschiebenPerLink($k, $t, $z, $platz, $buchung, true), $z);
        }
        if (!$t || !$a || (int)$t['beginn'] <= Zeit::jetzt()) {
            // Rechtzeitig gewünscht, aber der Praxisserver oder das Internet war aus: Das soll jemand wissen
            if ($t && $a && $eingang < (int)$t['beginn']) Klaeren::melden('verschieben_nachher', (int)$t['id'], (string)$platz, $buchung);
            return self::nein($buchung, $z, null);
        }
        $grund = match (true) {
            (int)$t['beginn'] === $platz => '',                                                       // liegt schon dort, zum Beispiel aus zwei Fenstern gewählt
            (int)$t['geaendert'] >= (int)$a['aendern_hoechstens'] => 'verschieben_oft',
            ($d['von'] ?? null) !== (int)$t['beginn'] => 'verschieben_alt',
            !self::erlaubt($a) || Terminarten::dauer($a, Termine::anliegenVon((int)$t['id'])) > (int)$a['dauer'] || $eingang > (int)$t['beginn'] - (int)$a['aendern_bis'] * 60 + self::SPIELRAUM => 'verschieben_spaet',
            !$z || $z['terminart'] !== $t['terminart'] || $platz <= Zeit::jetzt() || !self::gilt($k, $a, $z, (int)$t['id']) => 'verschieben_weg',
            default => null,
        };
        if ($grund === null) {
            Zaehler::eintragen($t, 'verschoben_kurz', $eingang);
            return self::ja(Termine::verschiebenPerLink($k, $t, $z, $platz, $buchung), $z);
        }
        // Der Termin bleibt. Der Patient bekommt noch einmal die Zeit, die gilt; das Team sieht seinen Wunsch
        if ($grund !== '') Klaeren::melden($grund, (int)$t['id'], (string)$platz, $buchung);
        Termine::bestaetigen($k, (int)$t['id'], 'neu');
        return self::nein($buchung, $z, (int)$t['id']);
    }

    /** Vergibt die Praxis diese Zeit noch? Ist der Tag oder die Zeit eben erst gesperrt, geschlossen oder gestrichen worden oder niemand mehr da, behält der Patient lieber seinen Termin. */
    private static function gilt(\PraxisherzModul $k, array $a, array $z, int $ohne): bool {
        return (bool)array_filter(Frei::tag((string)$a['kennung'], (string)$z['tag'], Oeffnung::paket($k), $ohne)['plaetze'], static fn(array $p): bool => $p['beginn'] === (int)$z['beginn'] && $p['offen']);
    }

    private static function ja(int $termin, ?array $z): array {
        if ($z) Speicher::tun("UPDATE online SET stand = 'gebucht', seit = ? WHERE nr = ?", [Zeit::jetzt(), $z['nr']]);
        return ['termin' => $termin, 'ergebnis' => 'ok'];
    }

    /** Die gewünschte Zeit geht zurück: Dem Team gehört sie sofort, der Homepage erst mit den nächsten (frei = 2, OnlineSoll); an diesem Tag geht sie nicht mehr hinaus, wie eine gebuchte. */
    private static function nein(string $buchung, ?array $z, ?int $termin): array {
        if ($z) {
            foreach ((array)json_decode((string)$z['zellen'], true) as [$r, $s, $nr]) Speicher::tun('DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ? AND termin IS NULL', [$r, $s, $nr]);
            if ((int)$z['kontingent']) Speicher::tun('DELETE FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ? AND nr = ? AND termin IS NULL', [$z['fenster'], $z['tag'], $z['terminart'], $z['kontingent']]);
            Speicher::tun("UPDATE online SET stand = 'geholt', bleibt = 1, seit = ? WHERE nr = ?", [Zeit::jetzt(), $z['nr']]);
        }
        return ['termin' => $termin, 'ergebnis' => $termin ? 'ok' : 'nichts', 'frei' => 2];
    }

    // ---- Einstellungen je Terminart -------------------------------------------------------------------------------------

    /** Eigene Felder der Terminart, die mit „art-speichern“ kommen (vorbereitung, vorbereitung_link), in der Schreibsperre von Terminarten::speichern; nur mitgegebene Felder ändern */
    public static function speichern(string $kennung, array $in): void {
        if (!array_key_exists('vorbereitung', $in)) return;
        $text = is_string($in['vorbereitung']) ? trim((string)preg_replace('/\s+/u', ' ', $in['vorbereitung'])) : '';
        if (mb_strlen($text) > self::VORBEREITUNG_MAX) throw new \InvalidArgumentException('Vorbereitung: bitte höchstens ' . self::VORBEREITUNG_MAX . ' Zeichen.');
        $name = (string)(Terminarten::eine($kennung)['name'] ?? '');
        if ($text !== '' && $name !== '' && mb_stripos($text, $name) !== false) throw new \InvalidArgumentException('Die Vorbereitung kann der Patient auf seinem Handy sehen. Bitte dort den Namen der Terminart weglassen.');
        Speicher::tun('UPDATE terminarten SET vorbereitung = ?, vorbereitung_link = ? WHERE kennung = ?', [$text, (int)($text !== '' && !empty($in['vorbereitung_link'])), $kennung]);
    }

    /** „Wenn Patienten absagen oder verschieben“: verschieben und aendern_bis (nur, wenn wahl mitkommt: Sonst standen sie nicht auf der Seite), warn (Stunden), warn_text. */
    public static function regeln(string $kennung, array $in): void {
        $a = Terminarten::eine($kennung) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $zahl = static function (string $f, string $was, int $max) use ($in): int {
            $w = is_scalar($in[$f] ?? null) ? trim((string)$in[$f]) : '';
            if (!ctype_digit($w) || strlen($w) > 6 || (int)$w > $max) throw new \InvalidArgumentException($was . ' 0 bis ' . $max . '.');
            return (int)$w;
        };
        $da = !empty($in['wahl']);
        $bis = $da ? $zahl('aendern_bis', 'Verschieben bis: bitte Minuten von', self::BIS_MAX) : (int)$a['aendern_bis'];
        $warn = $zahl('warn', 'Warnen: bitte Stunden von', intdiv(self::WARN_MAX, 60)) * 60;
        $text = is_string($in['warn_text'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $in['warn_text'])) : '';
        if (mb_strlen($text) > self::TEXT_MAX) throw new \InvalidArgumentException('Text der Warnung: bitte höchstens ' . self::TEXT_MAX . ' Zeichen.');
        Speicher::tun('UPDATE terminarten SET verschieben = ?, aendern_bis = ?, warn_minuten = ?, warn_text = ? WHERE kennung = ?', [$da ? (int)!empty($in['verschieben']) : (int)$a['verschieben'], $bis, $warn, $text, $kennung]);
    }
}
