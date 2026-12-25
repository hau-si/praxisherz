<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Einstellungen des Moduls (Tabelle einstellungen, Werte als JSON). */
final class Einst {
    public const SCHWELLEN = [10, 15, 20, 25, 30, 40, 50];
    public const MINDEST = [10, 20, 30, 50, 100];
    public const AUFHEBEN = [0, 3, 5, 10];

    public static function lesen(string $name, mixed $sonst = null): mixed {
        $z = Speicher::zeile('SELECT wert FROM einstellungen WHERE name = ?', [$name]);
        return $z === null ? $sonst : json_decode((string)$z['wert'], true);
    }
    public static function setzen(string $name, mixed $wert): void {
        Speicher::tun('INSERT INTO einstellungen(name, wert) VALUES(?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert', [$name, (string)json_encode($wert, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }
    public static function weg(string $name): void { Speicher::tun('DELETE FROM einstellungen WHERE name = ?', [$name]); }

    /** Ab welcher Änderung in Prozent ein Hinweis kommt. */
    public static function schwelle(): int { return (int)self::lesen('schwelle', 20); }
    /** Darunter ist eine Änderung Zufall. */
    public static function mindest(): int { return (int)self::lesen('mindest', 20); }
    /** Zahlen je Benutzer (alle Beschäftigten): ab Werk aus. */
    public static function jeBenutzer(): bool { return self::lesen('je_benutzer', false) === true; }
    /** Jahre, nach denen eingelesene Quartale gelöscht werden; 0 = nie. */
    public static function aufheben(): int { return (int)self::lesen('aufheben', 0); }

    /** @return array<string, array{login:string, name:string}> Kürzel aus T2med → Person */
    public static function personen(): array { return (array)self::lesen('personen', []); }
    /** So steht ein Kürzel in den Auswertungen: Name der zugeordneten Person, sonst das Kürzel selbst. */
    public static function name(string $kuerzel): string {
        static $p = null;
        if ($p === null || PHP_SAPI !== 'fpm-fcgi') $p = self::personen();      // im Betrieb lebt eine Anfrage kurz, in Tests nicht
        return (string)($p[$kuerzel]['name'] ?? $kuerzel);
    }

    /** Zuordnung aus dem Formular: Kürzel → Name (leer = Kürzel zeigen). @param array<array-key,mixed> $namen @param list<array{login:string,name:string}> $konten */
    public static function personenSetzen(array $namen, array $konten): void {
        $aus = [];
        foreach ($namen as $kuerzel => $name) {
            $kuerzel = (string)$kuerzel; $name = is_string($name) ? trim((string)preg_replace('/\s+/u', ' ', $name)) : '';
            if ($name === '') continue;
            if (mb_strlen($name) > 60 || mb_strlen($kuerzel) > 40 || count($aus) >= 200) throw new \InvalidArgumentException('Ein Name darf höchstens 60 Zeichen haben.');
            $login = '';
            foreach ($konten as $k) if ($k['name'] === $name) $login = $k['login'];
            $aus[$kuerzel] = ['login' => $login, 'name' => $name];
        }
        self::setzen('personen', $aus);
    }

    /** Gewähltes Paket ('' = andere/keine); null = noch nie gefragt. */
    public static function fach(): ?string { $w = self::lesen('fach'); return is_string($w) ? $w : null; }
    public static function hzv(): ?string { $w = self::lesen('hzv'); return is_string($w) ? $w : null; }
    /** Land der KV; ohne eigene Angabe das der HZV, denn deren Verträge gibt es nur dort. '' = andere */
    public static function kv(): ?string { $w = self::lesen('kv'); return is_string($w) ? $w : (isset(Regelstand::laender()[(string)self::hzv()]) ? self::hzv() : null); }
    public static function gefragt(): bool { return self::fach() !== null && self::hzv() !== null; }

    public static function paketeSetzen(string $fach, string $hzv, ?string $kv = null): void {
        if ($fach !== '' && !isset(Pakete::liste('fach')[$fach])) throw new \InvalidArgumentException('Bitte eine Fachrichtung aus der Liste wählen.');
        if ($hzv !== '' && !isset(Pakete::liste('hzv')[$hzv])) throw new \InvalidArgumentException('Bitte ein Bundesland aus der Liste wählen.');
        if ($kv !== null && $kv !== '' && !isset(Regelstand::laender()[$kv])) throw new \InvalidArgumentException('Bitte eine KV aus der Liste wählen.');
        if ($kv !== null) self::setzen('kv', $kv);
        self::setzen('fach', $fach); self::setzen('hzv', $hzv);
    }

    /**
     * Bundesland für die HZV vorschlagen. Die Basis gibt an Module nur die Feiertage weiter, nicht das Land: Heilige Drei Könige und Mariä Himmelfahrt zusammen gibt es unter den
     * Ländern, für die es ein Paket gibt, nur in Bayern. Nur ein Vorschlag, bestätigt wird er in der Praxis.
     */
    public static function landVorschlag(\PraxisherzModul $k): string {
        $namen = array_column(array_filter((array)(((array)$k->verbindung('zeiten'))['feiertage']['tage'] ?? []), 'is_array'), 'name');
        return in_array('Heilige Drei Könige', $namen, true) && in_array('Mariä Himmelfahrt', $namen, true) && isset(Pakete::liste('hzv')['BY']) ? 'BY' : '';
    }
}
