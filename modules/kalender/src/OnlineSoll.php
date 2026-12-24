<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** soll.json: was auf der Homepage stehen soll (docs/MODUL-SCHNITTSTELLE.md, „Akuttermin online“). Ohne Patienten, ohne Gründe; geschrieben erst, wenn hier alles belegt und gespeichert ist. */
final class OnlineSoll {
    /** Lebenszeichen für das Modul Homepage (Sekunden). */
    private const LEBT = 20;

    /** Was auf der Homepage steht: ohne Patienten, ohne Gründe. */
    public static function inhalt(\PraxisherzModul $k): array {
        $arten = Online::arten();
        $o = [];
        foreach (Speicher::zeilen("SELECT * FROM online WHERE stand = 'angeboten' ORDER BY beginn, nr") as $z) $o[] = ['platz' => (string)$z['platz'], 'beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'bis' => (int)$z['bis'],
            'zellen' => array_map(static fn(array $c): string => $c[0] . '.' . $c[1] . '.' . $c[2], (array)json_decode((string)$z['zellen'], true))];
        return ['buchen' => $arten && !Online::halt() && $k->nachrichtenBereit()['sms'], 'zeigen' => (bool)$arten, 'angebot' => $o, 'texte' => Woerter::fuerHomepage($k, $arten[0] ?? null)];
    }

    /** Schlüsselpaar für die versiegelten Eingänge: Das Modul Homepage kann hineinlegen, aber nicht mehr lesen. */
    public static function paar(\PraxisherzModul $k): string { return (string)hex2bin(Speicher::geheim($k, 'dienst_schluessel', static fn(): string => bin2hex(sodium_crypto_box_keypair()))); }

    public static function schreiben(\PraxisherzModul $k): void {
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
