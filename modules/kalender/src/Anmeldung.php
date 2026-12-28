<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Selbst anmelden am Eingang: Ein Aushang mit QR-Code führt auf die Homepage (/?pa#<Code des Aushangs>). Dort gibt der Patient Nachname und Geburtsdatum ein; beides kommt versiegelt
 * wie eine Absage hierher. Passt genau ein Patient mit einem Termin in der Nähe, gilt er als „ist da“. Die Homepage antwortet immer gleich und schickt jeden, der nicht sicher ist, zum
 * Empfang. Vorgabe aus.
 */
final class Anmeldung {
    /** Erst ab dieser Fassung zeigt das Plugin die Seite. */
    public const PLUGIN = '0.20.0';
    /** So viele Minuten vor und nach der Uhrzeit des Termins zählt die Anmeldung. */
    private const VOR = 120;
    private const NACH = 60;

    public static function an(): bool { return Speicher::wert('anmeldung') === '1'; }
    /** Sprachwahl über den Terminformularen der Homepage (feste Übersetzungen im Plugin); Vorgabe aus */
    public static function sprachen(): bool { return Speicher::wert('sprachen') === '1'; }
    private static function code(): string { return Speicher::wert('anmeldung_code'); }

    public static function setzen(bool $an): void {
        Speicher::setzen('anmeldung', $an ? '1' : '');
        if ($an && self::code() === '') self::neuerCode();
    }

    /** Neuer Code: Der bisherige Aushang gilt nicht mehr. */
    public static function neuerCode(): void { Speicher::setzen('anmeldung_code', rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')); }

    /** Adresse auf dem Aushang, '' = geht noch nicht */
    public static function adresse(): string { $a = Speicher::wert('online_adresse'); return $a !== '' && self::code() !== '' ? $a . '/?pa#' . self::code() : ''; }

    /** Zeigt das Plugin die Seite schon? */
    public static function kann(): bool { return Online::ordnerDa() && version_compare((Online::ist()['plugin'] ?? '') ?: '0', self::PLUGIN, '>='); }

    /** Was noch fehlt, '' = alles da */
    public static function fehlt(): string {
        if (!Online::ordnerDa()) return 'Dazu braucht es das Modul Homepage mit dem WordPress-Plugin.';
        $p = Online::ist()['plugin'] ?? '';
        if ($p === '') return 'Die Homepage hat sich noch nicht gemeldet. Das dauert etwa eine Minute.';
        if (version_compare($p, self::PLUGIN, '<')) return 'Bitte zuerst das Plugin auf der Homepage aktualisieren.';
        return self::an() && self::adresse() === '' ? 'Die Adresse der Homepage fehlt noch.' : '';
    }

    private static function wort(string $s): string { return (string)preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a', 'ç' => 'c'])); }

    /** Anmeldung von der Homepage übernehmen. @param array<string,mixed> $d Inhalt des Pakets @return bool angemeldet? Nach außen erfährt das niemand. */
    public static function annehmen(\PraxisherzModul $k, array $d, int $eingang): bool {
        $t = static fn(string $f): string => is_string($d[$f] ?? null) && strlen($d[$f]) <= 200 ? $d[$f] : '';
        $name = self::wort($t('nachname')); $geb = $t('geburtsdatum');
        if (!self::an() || self::code() === '' || !hash_equals(self::code(), $t('code')) || $name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) return false;
        $gefunden = [];
        foreach (Speicher::zeilen("SELECT id, person FROM termine WHERE tag = ? AND stand IN ('gebucht', 'da') AND person IS NOT NULL AND beginn BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER) ORDER BY beginn, id", [Zeit::tagVon($eingang), $eingang - self::NACH * 60, $eingang + self::VOR * 60]) as $z) {
            $x = Termine::eins($k, (int)$z['id']);
            if ($x && !Anruf::istAnruf($x) && $x['patient']['geburtsdatum'] === $geb && self::wort((string)$x['patient']['nachname']) === $name) $gefunden[] = $x + ['person' => (int)$z['person']];
        }
        // Zwei verschiedene Patienten mit gleichem Nachnamen und Geburtsdatum (Zwillinge): lieber keiner, der Empfang klärt es
        if (!$gefunden || count(array_unique(array_map(static fn(array $x): string => self::wort((string)$x['patient']['vorname']), $gefunden))) > 1) return false;
        if ($gefunden[0]['stand'] === 'da') return true;
        Termine::stand($k, $gefunden[0]['id'], 'da', 'Eingang');
        Speicher::tun('UPDATE termine SET angemeldet = CAST(? AS INTEGER) WHERE id = ?', [$eingang, $gefunden[0]['id']]);
        return true;
    }

    /** Wer heute da ist und wartet, in der Reihenfolge der Termine. @return list<array{id:int, uhr:string, name:string, patient:array, art_name:string, seit:int, minuten:int, selbst:bool}> */
    public static function wartende(\PraxisherzModul $k): array {
        $o = [];
        foreach (Speicher::zeilen("SELECT id, angemeldet FROM termine WHERE tag = ? AND stand = 'da' ORDER BY beginn, id", [Zeit::heute()]) as $z) {
            $t = Termine::eins($k, (int)$z['id']);
            if (!$t || Anruf::istAnruf($t)) continue;
            $seit = (int)$t['da'] ?: Zeit::jetzt();
            $o[] = ['id' => $t['id'], 'uhr' => $t['uhr'], 'name' => $t['name'], 'patient' => $t['patient'], 'art_name' => $t['art_name'], 'seit' => $seit, 'minuten' => max(0, intdiv(Zeit::jetzt() - $seit, 60)), 'selbst' => (int)$z['angemeldet'] > 0];
        }
        return $o;
    }
}
