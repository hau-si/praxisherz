<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Einstellungen des Moduls (Tabelle einstellungen, Werte als JSON). */
final class Einst {
    public const SCHWELLEN = [10, 15, 20, 25, 30, 40, 50];
    public const MINDEST = [10, 20, 30, 50, 100];

    public static function lesen(string $name, mixed $sonst = null): mixed {
        // Eine Seite fragt dieselben Einstellungen tausendfach: alle auf einmal lesen, jede einmal auspacken
        $alle = Merken::je('einst', static fn(): array => array_column(Speicher::zeilen('SELECT name, wert FROM einstellungen'), 'wert', 'name'));
        return !isset($alle[$name]) ? $sonst : Merken::je("einst:$name", static fn(): mixed => json_decode((string)$alle[$name], true));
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
    /** Löschfrist der Quartale, wie sie früher hier eingestellt wurde: null = nie gewählt, 0 = nie löschen. Sie gilt weiter, bis die Praxis unter Einrichtung → Übersichten eine andere festlegt. */
    public static function fristBisher(): ?int { $w = self::lesen('aufheben'); return is_int($w) ? max(0, $w) : null; }

    /** @return array<string, array{login:string, name:string}> Kürzel aus T2med → Person */
    public static function personen(): array { return (array)self::lesen('personen', []); }
    /** So steht ein Kürzel in den Auswertungen: Name der zugeordneten Person, sonst das Kürzel selbst. */
    public static function name(string $kuerzel): string {
        return (string)(self::personen()[$kuerzel]['name'] ?? $kuerzel);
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

    // ---- Fachrichtung, Bundesland, Verträge
    /** Gewählte Fachrichtung ('' = andere); null = noch nie gefragt. */
    public static function fach(): ?string { $w = self::lesen('fach'); return is_string($w) ? $w : null; }
    public static function fachSetzen(string $fach): void {
        if ($fach !== '' && !isset(Pakete::faecher()[$fach])) throw new \InvalidArgumentException('Bitte eine Fachrichtung aus der Liste wählen.');
        self::setzen('fach', $fach);
    }
    public static function gefragt(): bool { return self::fach() !== null; }

    /** Bundesland der Praxis wie bei den Feiertagen (Praxis → Öffnungszeiten); null = noch nicht bekannt */
    public static function land(): ?string { $w = self::lesen('land'); return is_array($w) ? (string)$w['id'] : null; }
    public static function landName(): string { return (string)(self::lesen('land')['name'] ?? ''); }
    /** Kürzel für die Regeln der KV: meist das Land. Gibt es dort mehrere KVen, die gewählte; ohne Wahl das Land, dann gelten keine */
    public static function kvLand(): string { $l = (string)self::land(); $w = self::lesen('kv_bezirk'); return is_string($w) && isset(Pakete::bezirke($l, (string)self::fach())[$w]) ? $w : $l; }
    /** Gibt es mehrere KVen und ist noch keine gewählt? */
    public static function kvOffen(): bool { return self::kvLand() === (string)self::land() && Pakete::bezirke((string)self::land(), (string)self::fach()) !== []; }
    public static function kvSetzen(string $w): void {
        if ($w !== '' && !isset(Pakete::bezirke((string)self::land(), (string)self::fach())[$w])) throw new \InvalidArgumentException('Bitte eine Kassenärztliche Vereinigung aus der Liste wählen.');
        self::setzen('kv_bezirk', $w);
    }
    /** Was die Basis zurzeit meldet. @return array{id:string, name:string}|null */
    public static function landBasis(\PraxisherzModul $k): ?array {
        $f = ((array)$k->verbindung('zeiten'))['feiertage'] ?? null; $id = is_array($f) ? ($f['land'] ?? '') : '';
        return is_string($id) && preg_match('/^[A-Z]{2}$/D', $id) === 1 ? ['id' => $id, 'name' => is_string($f['land_name'] ?? null) ? mb_substr($f['land_name'], 0, 40) : $id] : null;
    }
    /** Beim ersten Mal übernehmen; ein anderes Land später erst nach Rückfrage (landSetzen). @return array{id:string, name:string}|null das abweichende Land */
    public static function landAbgleichen(\PraxisherzModul $k): ?array {
        $neu = self::landBasis($k); $alt = self::lesen('land');
        if ($neu === null || $neu === $alt) return null;
        if ($alt === null || $neu['id'] === $alt['id']) { self::setzen('land', $neu); return null; }
        return $neu;
    }
    /** Die Wahl der Verträge bleibt je Land gespeichert: Wer zurückwechselt, findet sie wieder. */
    public static function landSetzen(\PraxisherzModul $k): void { self::setzen('land', self::landBasis($k) ?? throw new \InvalidArgumentException('Unter Praxis → Öffnungszeiten ist noch kein Bundesland eingetragen.')); }

    /** Benutzte HZV-Verträge dieses Landes. Solange niemand gewählt hat, alle, die es gibt: Wo kein Patient eingeschrieben ist, ändert das nichts. Verträge mit unbelegter Kennung („zuordnung“) zählen dann erst, wenn sie in den Zahlen vorkommen. @return list<string> */
    public static function vertraege(): array { return Merken::je('vertraege', self::benutzte(...)); }
    private static function benutzte(): array {
        $da = array_map('strval', array_keys(Pakete::vertraege((string)self::land(), (string)self::fach()))); $w = $da ? self::lesen('vertraege', [])[(string)self::land()] ?? null : null;
        if (is_array($w)) return array_values(array_intersect($da, $w));
        $wohl = Pakete::zuordnung((string)self::land(), (string)self::fach()); return $wohl ? array_values(array_diff($da, array_diff(array_keys($wohl), self::vorkommen()))) : $da;
    }
    /** Davon die, die im Quartal noch gelten; ein beendeter Vertrag („bis“ im Paket) fehlt danach. @return list<string> */
    public static function geltend(string $q): array { return array_values(array_filter(self::vertraege(), static fn(string $v): bool => ($e = Pakete::ende((string)self::land(), (string)self::fach(), $v)) === '' || $q <= $e)); }
    /** Verträge, über die laut Statistik oder Sicherung abgerechnet wurde. @return list<string> Stämme */
    public static function vorkommen(): array {
        return Merken::je('vorkommen', static fn(): array => array_values(array_unique(array_map(static fn(array $z): string => Gruppen::stamm((string)$z['vertrag']), Speicher::zeilen("SELECT DISTINCT z.vertrag FROM zeilen z JOIN einlesungen e ON e.id = z.einlesung WHERE e.aktiv = 1 AND e.bereich = 'hzv'")))));
    }
    public static function vertraegeGewaehlt(): bool { return isset(self::lesen('vertraege', [])[(string)self::land()]); }
    /** @param array<mixed> $wahl */
    public static function vertraegeSetzen(array $wahl): void {
        $l = (string)self::land(); $da = Pakete::vertraege($l, (string)self::fach()); if (!$da) throw new \InvalidArgumentException(in_array('hzv', Pakete::fehlt($l, (string)self::fach()), true) ? 'Die HZV-Verträge sind noch nicht geladen. Sie gehören zu den Zusatzinhalten unter Einrichtung → Verbindungen → „Freischaltung und Forum“.' : 'Für dieses Bundesland gibt es noch kein HZV-Paket.');
        self::setzen('vertraege', [$l => array_values(array_filter(array_map('strval', array_keys($da)), static fn(string $v): bool => in_array($v, $wahl, true)))] + (array)self::lesen('vertraege', []));
    }
}
