<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Rückgängig“ nach dem Vergeben, Verlegen, Absagen, dem Sperren einzelner Zeiten und der SMS „Wir liegen zurück“: so lange, wie unter Praxis → Texte und Signatur eingestellt. Die SMS wartet solange im Ausgang.
 * Zurückgenommen wird beides oder nichts: Ist die SMS schon hinaus, bleibt der Termin, wie er ist – sonst stimmte die SMS nicht mehr.
 */
final class Rueckgaengig {
    public const TEXT = ['vergeben' => 'Termin vergeben', 'verlegen' => 'Termin verlegt', 'absagen' => 'Termin abgesagt', 'alle' => 'Allen abgesagt', 'zeit-sperren' => 'Zeit gesperrt', 'zeit-freigeben' => 'Zeit freigegeben', 'verzug-sms' => 'Patienten informiert', 'mehrere' => 'Termine vergeben', 'link' => 'Terminlink wird gleich verschickt'];

    /** $gesperrt = Tag, den derselbe Klick für neue Termine gesperrt hat (bei $sperre: der Tag, an dem sie freigegeben wurde). $sperre = Nummer der Zeitsperre, $link = des Terminlinks. @param list<int> $termine @param list<int> $nachrichten */
    public static function merken(string $login, string $aktion, array $termine, array $nachrichten, string $gesperrt = '', int $sperre = 0, int $link = 0): void {
        Speicher::tun('DELETE FROM rueck WHERE login = ?', [$login]);
        if ($termine || $sperre || $link) Speicher::tun('INSERT INTO rueck(login, aktion, termine, nachrichten, zeit, gesperrt, sperre, link) VALUES(?, ?, ?, ?, ?, ?, ?, ?)', [$login, $aktion, json_encode($termine), json_encode($nachrichten), Zeit::jetzt(), $gesperrt, $sperre, $link]);
    }

    /** „Rückgängig“ für eine Aktion aus einer eigenen Klasse (Aktionen::EIGENE, dort unter RUECK). $daten = was sie zum Zurücknehmen braucht: Nummern und Tage, nie etwas zum Patienten. */
    public static function merkenEigen(string $login, string $aktion, string $daten): void {
        Speicher::tun('DELETE FROM rueck WHERE login = ?', [$login]);
        Speicher::tun("INSERT INTO rueck(login, aktion, termine, nachrichten, zeit, gesperrt, sperre) VALUES(?, ?, '[]', '[]', ?, ?, 0)", [$login, $aktion, Zeit::jetzt(), $daten]);
    }

    /** @return class-string|null */
    private static function eigene(string $aktion): ?string {
        foreach (Aktionen::EIGENE as $c) if (isset($c::RUECK[$aktion])) return $c;
        return null;
    }

    /** Alle Texte, mit denen eine Meldung beginnt, die „Rückgängig“ schon zeigt. @return list<string> */
    public static function texte(): array { return array_merge(array_values(self::TEXT), ...array_map(static fn(string $c): array => array_values($c::RUECK), Aktionen::EIGENE)); }

    /** Was diese Person gerade noch zurücknehmen kann. @return array{id:int, rest:int, text:string}|null für PraxisherzModul::rueckLeiste() */
    public static function offen(\PraxisherzModul $k, string $login): ?array {
        $z = Speicher::zeile('SELECT * FROM rueck WHERE login = ? ORDER BY id DESC LIMIT 1', [$login]);
        if ($z && !isset(self::TEXT[$z['aktion']]) && self::eigene((string)$z['aktion']) === null) return null;
        $rest = $z ? $k->rueckRest((int)$z['zeit'], Zeit::jetzt()) : 0;
        $sms = $z ? count((array)json_decode((string)$z['nachrichten'], true)) : 0;
        $mail = $sms === 1 && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE weg = 'mail' AND id IN (SELECT value FROM json_each(?))", [$z['nachrichten']]) > 0;
        return $rest > 0 ? ['id' => (int)$z['id'], 'rest' => $rest, 'text' => ((int)$z['sperre'] ? Zeitsperre::satz((int)$z['sperre'], $z['aktion'] === 'zeit-sperren', (string)$z['gesperrt']) : self::TEXT[$z['aktion']] ?? self::eigene((string)$z['aktion'])::RUECK[$z['aktion']]) . ['.', $mail ? '. Die E-Mail wird gleich verschickt.' : '. Die SMS wird gleich verschickt.', '. Die SMS werden gleich verschickt.'][min(2, $sms)]] : null;
    }

    /** @return string Meldung */
    public static function ausfuehren(\PraxisherzModul $k, int $id, string $login, string $wer): string {
        $z = Speicher::zeile('SELECT * FROM rueck WHERE id = ? AND login = ?', [$id, $login]);
        if (!$z || !Speicher::tun('DELETE FROM rueck WHERE id = ?', [$id])) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        if ((int)$z['sperre']) {
            Zeitsperre::zurueck((int)$z['sperre'], $z['aktion'] === 'zeit-sperren', (string)$z['gesperrt']);
            return $z['aktion'] === 'zeit-sperren' ? 'Zurückgenommen. Die Zeit ist wieder frei.' : 'Zurückgenommen. Die Zeit ist wieder gesperrt.';
        }
        if (($c = self::eigene((string)$z['aktion'])) !== null) return $c::rueckgaengig($k, (string)$z['aktion'], (string)$z['gesperrt'], $wer);
        $termine = array_map('intval', (array)json_decode((string)$z['termine'], true));
        $sms = array_map('intval', (array)json_decode((string)$z['nachrichten'], true));
        if ($z['aktion'] === 'link') return Terminlink::rueckgaengig($k, (int)$z['link'], $wer);
        if ($z['aktion'] === 'mehrere') return Mehrere::rueckgaengig($k, $termine, $sms, $wer);
        if ($z['aktion'] === 'verzug-sms') {                                                          // die Termine bleiben, zurück kommen nur die SMS
            $weg = count(array_filter($sms, static fn(int $n): bool => Nachricht::zurueck($k, $n)));
            if (!$weg) throw new \InvalidArgumentException('Die SMS ' . (count($sms) === 1 ? 'ist' : 'sind') . ' schon verschickt.');
            return $weg === count($sms) ? 'Zurückgenommen. Es ging keine SMS hinaus.' : $weg . ' von ' . count($sms) . ' SMS zurückgenommen. Die anderen waren schon verschickt.';
        }
        $gut = $ohne = 0; $fehler = '';
        $zettel = array_filter($termine, Bon::gedruckt(...)) ? ' Bitte den Zettel wegwerfen.' : '';
        foreach ($termine as $t) {
            // Je Termin Zeit und SMS zusammen: erst die Zeit prüfen, dann die SMS zurückholen; scheitert eines, bleibt beides
            try {
                $gilt = Speicher::schreiben(static function () use ($k, $z, $t, $sms, $wer): int {
                    $weg = array_map('intval', array_column(Speicher::zeilen('SELECT id FROM nachrichten WHERE termin = ?', [$t]), 'id'));
                    $gilt = match ($z['aktion']) {
                        'vergeben' => Termine::absagen($k, $t, $wer, null, 'zurückgenommen'),
                        'verlegen' => Termine::verlegenZurueck($k, $t, $wer),
                        default => Termine::zurueckholen($k, $t, $wer, false, false),
                    };
                    foreach (array_intersect($sms, $weg) as $n) if (!Nachricht::zurueck($k, $n)) throw new \InvalidArgumentException('Die SMS ist schon verschickt. Der Termin bleibt deshalb unverändert.');
                    return (int)($gilt ?? $t);
                });
                $gut++;
                // Beim Verlegen oder Absagen wurde eine wartende SMS angehalten: Der Termin gilt wieder, der Patient weiß aber noch nichts
                if ($z['aktion'] !== 'vergeben' && Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND art NOT IN ('absage', 'verzug') AND stand = 'zurueck' AND id NOT IN (SELECT value FROM json_each(?))", [$gilt, json_encode($sms)])
                    && !Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE termin = ? AND art <> 'verzug' AND stand IN ('wartet', 'gesendet')", [$gilt])) $ohne++;
            } catch (\InvalidArgumentException | Belegt $e) { $fehler = $e->getMessage(); }
        }
        // Gilt wenigstens ein Termin wieder, ist der Tag auch wieder offen
        $offen = $gut && $z['gesperrt'] !== '' && Tagessperre::setzen((string)$z['gesperrt'], false, $wer) ? ' Der Tag ist wieder offen für neue Termine.' : '';
        if ($gut === count($termine)) return ($gut === 1 ? 'Zurückgenommen.' : $gut . ' Termine wieder eingetragen.') . ($ohne ? ' Die SMS zum Termin ging noch nicht hinaus. Bitte neu schicken.' : '') . $offen . $zettel;
        if ($gut === 0 && count($termine) === 1) throw new \InvalidArgumentException($fehler);
        return $gut . ' von ' . count($termine) . ' Terminen wieder eingetragen. ' . $fehler . $offen;
    }
}
