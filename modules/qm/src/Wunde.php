<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Wundauflagen nach dem Standard der Praxis: eine Nachschlagetabelle, die nach Wundgrund und Exsudat filtert. Ab Werk ausgeschaltet und leer; nichts davon stammt vom Programm.
 * Auch eingeschaltet gilt sie erst, wenn jemand mit dem Recht „vidieren“ den Inhalt freigegeben hat, und nur, solange er unverändert ist (Prüfsumme).
 * Die Auswahl läuft allein im Browser: Nichts davon wird gespeichert oder steht in einer Adresse.
 */
final class Wunde {
    use Helfer;

    private const FORMULAR = ['name', 'grund', 'exsudat', 'wechsel', 'produkt', 'pzn', 'hinweis', 'begruendung'];

    public const GRUND = ['schwarz' => 'schwarz, trocken oder abgestorben', 'gelb' => 'gelb, belegt', 'rot' => 'rot, körnig', 'rosa' => 'rosa, neue Haut'];
    public const EXSUDAT = ['wenig' => 'wenig', 'mittel' => 'mittel', 'viel' => 'viel'];
    public const MAX = 80;
    /** Lücken im Begründungstext. */
    public const LUECKEN = ['{grund}', '{exsudat}', '{auflage}', '{produkt}'];

    public static function an(): bool { return Kuehl::einst('wunde_an') === '1'; }
    public static function warnText(): string { return Kuehl::einst('wunde_warn'); }

    /** @return list<array> mit grund und exsudat als Listen */
    public static function liste(): array {
        $o = self::tun('SELECT * FROM wundauflagen ORDER BY name COLLATE NOCASE, id')->fetchAll();
        foreach ($o as &$z) foreach (['grund', 'exsudat'] as $f) $z[$f] = array_values(array_filter(explode(',', $z[$f])));
        return $o;
    }
    public static function eine(int $id): ?array { return array_values(array_filter(self::liste(), static fn(array $z): bool => (int)$z['id'] === $id))[0] ?? null; }

    public static function speichern(int $id, array $p): int {
        $wahl = static function (mixed $w, array $werte): string { $w = is_array($w) ? array_values(array_intersect(array_keys($werte), $w)) : []; return count($w) === count($werte) ? '' : implode(',', $w); };
        $pzn = str_replace([' ', '-'], '', Befragung::zeile($p['pzn'] ?? '', 12, 'PZN'));
        if ($pzn !== '' && !self::pzn($pzn)) throw new \InvalidArgumentException('Die PZN stimmt nicht (acht Ziffern, die letzte ist eine Prüfziffer).');
        $w = [Befragung::zeile($p['name'] ?? '', 120, 'Auflage', true), $wahl($p['grund'] ?? null, self::GRUND), $wahl($p['exsudat'] ?? null, self::EXSUDAT), Befragung::zeile($p['wechsel'] ?? '', 120, 'Wechsel'), Befragung::zeile($p['produkt'] ?? '', 120, 'Produkt'), $pzn,
            self::mehrzeilig($p['hinweis'] ?? '', 500, 'Hinweis'), self::mehrzeilig($p['begruendung'] ?? '', 1000, 'Begründungstext')];
        if (empty($p['grund']) || empty($p['exsudat'])) throw new \InvalidArgumentException('Bitte ankreuzen, wofür die Auflage passt.');
        return self::transaktion(static function () use ($id, $w, $p): int {
            if ($id > 0) {
                if (self::schonSo(self::eine($id) ?? throw new \InvalidArgumentException('Die Auflage ist nicht mehr da.'), $w, $p['vorher'] ?? null)) return $id;
                self::tun('UPDATE wundauflagen SET name = ?, grund = ?, exsudat = ?, wechsel = ?, produkt = ?, pzn = ?, hinweis = ?, begruendung = ? WHERE id = ?', [...$w, $id]);
                return $id;
            }
            foreach (self::liste() as $da) if (self::vorher($da) === self::summe($w)) return (int)$da['id'];      // Doppelklick; gleicher Name für andere Wunden ist erlaubt
            if (count(self::liste()) >= self::MAX) throw new \InvalidArgumentException('Höchstens ' . self::MAX . ' Auflagen.');
            self::tun('INSERT INTO wundauflagen (name, grund, exsudat, wechsel, produkt, pzn, hinweis, begruendung) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $w);
            return self::neueId();
        });
    }

    /** Pharmazentralnummer mit Prüfziffer: Stellen 1–7 mal 1–7, Summe modulo 11. */
    public static function pzn(string $p): bool {
        if (!preg_match('/^\d{8}$/D', $p)) return false;
        $s = 0;
        for ($i = 0; $i < 7; $i++) $s += (int)$p[$i] * ($i + 1);
        return $s % 11 === (int)$p[7];
    }

    public static function loeschen(int $id): void { self::tun('DELETE FROM wundauflagen WHERE id = ?', [$id]); }
    /** Von Hand gepflegt; ändert nichts an der Freigabe. */
    public static function lieferbar(int $id, bool $ja): void { self::tun('UPDATE wundauflagen SET lieferbar = ? WHERE id = ?', [$ja ? 1 : 0, $id]); }

    public static function warnSpeichern(mixed $text, mixed $vorher): void {
        $text = self::mehrzeilig($text, 1500, 'Warnzeichen', true);
        self::transaktion(static function () use ($text, $vorher): void { if (!self::schonSo(['text' => self::warnText()], [$text], $vorher, ['text'])) Kuehl::einstSetzen('wunde_warn', $text); });
    }

    /** Prüfsumme über alles, was freigegeben wird (ohne Lieferbarkeit). */
    public static function stand(): string { return substr(hash('sha256', (string)json_encode([self::warnText(), array_map(static function (array $z): array { unset($z['lieferbar']); return $z; }, self::liste())])), 0, 32); }

    /** @return ?array{name:string,am:int} gültige Freigabe des jetzigen Inhalts */
    public static function freigabe(): ?array {
        $f = json_decode(Kuehl::einst('wunde_frei'), true);
        return is_array($f) && is_string($f['stand'] ?? null) && hash_equals(self::stand(), $f['stand']) ? ['name' => (string)$f['name'], 'am' => (int)$f['am']] : null;
    }

    public static function freigeben(mixed $stand, array $wer): void {
        self::transaktion(static function () use ($stand, $wer): void {
            if (!is_string($stand) || !hash_equals(self::stand(), $stand)) throw new \InvalidArgumentException('Nicht freigegeben: Der Inhalt wurde inzwischen geändert. Bitte die jetzige Fassung lesen.');
            if (self::warnText() === '') throw new \InvalidArgumentException('Bitte zuerst eintragen, bei welchen Warnzeichen die Wunde ärztlich vorgestellt wird.');
            if (!self::liste()) throw new \InvalidArgumentException('Es ist noch keine Auflage eingetragen.');
            Kuehl::einstSetzen('wunde_frei', (string)json_encode(['name' => mb_substr($wer['name'], 0, 100), 'am' => time(), 'stand' => $stand], JSON_UNESCAPED_UNICODE));
        });
    }
}
