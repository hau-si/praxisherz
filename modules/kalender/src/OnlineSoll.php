<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** soll.json: was auf der Homepage stehen soll (docs/MODUL-SCHNITTSTELLE.md, „Akuttermin online“). Ohne Patienten, ohne Gründe; geschrieben erst, wenn hier alles belegt und gespeichert ist. */
final class OnlineSoll {
    /** Lebenszeichen für das Modul Homepage (Sekunden). */
    private const LEBT = 45;
    /** Zeiten, die ein Patient über seinen Link getauscht hat, gibt die Homepage gesammelt zur nächsten Viertelstunde frei: Sonst sähe man ihr an, ob es geklappt hat. */
    private const GETAUSCHT = 900;
    private const SEIT = 'online_frei_seit';

    /** Zeit gehört wieder allen, die Homepage erfährt es erst mit den nächsten (online_eingang.frei: 0 = nein, 2 = wartet, 1 = steht in soll.json). */
    private static function getauscht(): void {
        $da = Speicher::zahl('SELECT COUNT(*) FROM online_eingang WHERE frei = 2') > 0;
        $seit = (int)Speicher::wert(self::SEIT);
        $jetzt = intdiv(Zeit::jetzt(), self::GETAUSCHT);
        if ($da && $seit && $seit !== $jetzt) {
            Speicher::tun("UPDATE online SET bleibt = 0 WHERE stand = 'gebucht' AND bleibt = 1 AND platz IN (SELECT platz FROM online_eingang WHERE frei = 2)");
            Speicher::tun('UPDATE online_eingang SET frei = 1 WHERE frei = 2');
            $da = false;
        }
        if (($neu = $da ? $seit ?: $jetzt : 0) !== $seit) Speicher::setzen(self::SEIT, $neu ? (string)$neu : '');
    }

    /** Was auf der Homepage steht: ohne Patienten, ohne Gründe. angebot, texte und zeigen gehören dem Akuttermin; weitere Terminarten und Terminlinks stehen in eigenen Feldern (OnlineArten::fuerHomepage). */
    public static function inhalt(\PraxisherzModul $k): array {
        $akut = array_values(array_filter(Online::arten(), static fn(array $a): bool => !OnlineArten::istWeitere($a)))[0] ?? null;
        $o = [];
        foreach (Speicher::zeilen("SELECT * FROM online WHERE stand = 'angeboten' ORDER BY beginn, nr") as $z) $o[(string)$z['terminart']][] = ['platz' => (string)$z['platz'], 'beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'bis' => (int)$z['bis'],
            'zellen' => array_map(static fn(array $c): string => $c[0] . '.' . $c[1] . '.' . $c[2], (array)json_decode((string)$z['zellen'], true))];
        $weitere = OnlineArten::fuerHomepage($o);
        $frage = $akut && OnlineArten::kann() ? Frage::fuerHomepage($akut) : [];
        return ['buchen' => ($akut || $weitere) && !Online::halt() && $k->nachrichtenBereit()['sms'], 'zeigen' => $akut !== null, 'angebot' => $o[Online::art()] ?? [], 'texte' => Woerter::fuerHomepage($k, $akut) + Aenderlink::fuerHomepage() + ($frage ? ['frage' => $frage] : []) + ($akut ? Erinnerung::fuerHomepage($akut) : []) + (Anmeldung::sprachen() && Anmeldung::kann() ? ['sprachen' => true] : [])] + $weitere;
    }

    /** Schlüsselpaar für die versiegelten Eingänge: Das Modul Homepage kann hineinlegen, aber nicht mehr lesen. */
    public static function paar(\PraxisherzModul $k): string { return (string)hex2bin(Speicher::geheim($k, 'dienst_schluessel', static fn(): string => bin2hex(sodium_crypto_box_keypair()))); }

    public static function schreiben(\PraxisherzModul $k): void {
        Speicher::schreiben(self::getauscht(...));
        $liste = static fn(string $wo, int $ab): array => array_column(Speicher::zeilen("SELECT buchung FROM online_eingang WHERE $wo > CAST(? AS INTEGER) ORDER BY zeit DESC LIMIT 500", [$ab]), 'buchung');
        // Freigegeben bleibt, solange das Plugin die Zeit belegt hält (bis einen Tag nach dem Termin), auch wenn die Buchung schon zwei Wochen alt ist
        $d = ['format' => 1, 'folge' => (int)Speicher::wert('online_folge')] + self::inhalt($k)
            + ['quittung' => $liste("ergebnis <> 'fehlt' AND zeit", Zeit::jetzt() - 8 * 86400), 'frei' => $liste('frei = 1 AND CAST(platz AS INTEGER)', Zeit::jetzt() - 2 * 86400), 'dienst' => base64_encode(sodium_crypto_box_publickey(self::paar($k)))];
        $ziel = Online::$austausch . '/soll.json';
        clearstatcache(true, $ziel);
        $alt = json_decode((string)@file_get_contents($ziel), true);
        if (is_array($alt) && array_diff_key($alt, ['zeit' => 1]) === $d && Zeit::jetzt() - (int)($alt['zeit'] ?? 0) < self::LEBT && Zeit::jetzt() >= (int)($alt['zeit'] ?? 0)) return;
        self::ablegen($ziel, (string)json_encode(['zeit' => Zeit::jetzt()] + $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function ablegen(string $ziel, string $inhalt): void {
        $neu = $ziel . '.neu';
        if (@file_put_contents($neu, $inhalt) !== strlen($inhalt)) { @unlink($neu); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        @chmod($neu, 0660);
        rename($neu, $ziel);
    }
}
