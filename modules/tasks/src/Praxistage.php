<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Tage, an denen die Praxis zu ist (Feld `zu` im Paket „zeiten“ der Basis: Feiertag, ganztägige Schließung, Wochentag ohne Sprechzeit; eine Sonderöffnung
 * heißt offen). Wunsch des Nutzers 23.12.2026: „wenn zu dann zu, keine aufgaben“ – an diesen Tagen ist nichts fällig und nichts versäumt; was länger als einen
 * Tag Zeit hat, ist am nächsten Praxistag fällig. Ohne Sprechzeiten oder ohne das Paket ist nichts bekannt, und alles bleibt wie ohne diese Klasse.
 */
final class Praxistage {
    /** So weit zurück übernimmt ein neues Paket Änderungen; ältere Tage bleiben, wie sie waren (geänderte Sprechzeiten schreiben die Vergangenheit nicht um). */
    public const ZURUECK = 14;
    private const BEHALTEN = 400;
    private const MAX = 120;            // längste Schließung am Stück, über die gesucht wird
    /** @var array{pfad:string,bis:string,tage:array<string,true>}|null */
    private static ?array $stand = null;

    public static function vergessen(): void { self::$stand = null; }

    /** Paket der Basis übernehmen (bei jedem Aufruf; schreibt nur, wenn sich etwas geändert hat). null, ohne `zu` oder `zu` = null: nicht bekannt. */
    public static function abgleich(?array $paket, ?string $heute = null): void {
        $heute ??= date('Y-m-d');
        $dat = static fn(mixed $d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) === 1;
        $zu = ($paket['format'] ?? 0) === 1 && is_array($paket['zu'] ?? null) ? $paket['zu'] : null;
        $alt = Aufgaben::einstellung('praxis_zu');
        if (!$zu || !$dat($zu['von'] ?? null) || !$dat($zu['bis'] ?? null) || !is_array($zu['tage'] ?? null) || count($zu['tage']) > 2000) {
            if ($alt !== '') { self::merken(''); self::vergessen(); }
            return;
        }
        $tage = array_values(array_unique(array_filter($zu['tage'], $dat)));
        $neu = $heute . '|' . $zu['bis'] . '|' . sha1(implode(',', $tage));
        if ($neu === $alt) return;
        $p = Speicher::pdo();
        $ab = $alt === '' ? '' : self::plus($heute, -self::ZURUECK);        // beim ersten Mal auch die Vergangenheit
        $p->beginTransaction();
        $p->prepare('DELETE FROM praxis_zu WHERE datum >= ? OR datum < ?')->execute([$ab, self::plus($heute, -self::BEHALTEN)]);
        $st = $p->prepare('INSERT OR IGNORE INTO praxis_zu (datum) VALUES (?)');
        foreach ($tage as $d) if ($d >= $ab) $st->execute([$d]);
        $p->commit();
        self::merken($neu);
        self::vergessen();
    }

    private static function merken(string $wert): void {
        Speicher::pdo()->prepare("INSERT INTO einstellungen (name, wert) VALUES ('praxis_zu', ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert")->execute([$wert]);
    }

    private static function stand(): array {
        $pfad = Speicher::$data;
        if (self::$stand && self::$stand['pfad'] === $pfad) return self::$stand;
        $s = explode('|', Aufgaben::einstellung('praxis_zu'));
        $bis = $s[1] ?? '';
        return self::$stand = ['pfad' => $pfad, 'bis' => $bis, 'tage' => $bis === '' ? [] : array_fill_keys(Speicher::pdo()->query('SELECT datum FROM praxis_zu')->fetchAll(\PDO::FETCH_COLUMN), true)];
    }

    private static function plus(string $d, int $n): string { return (new \DateTimeImmutable($d))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d'); }

    /** Sind Sprechzeiten bekannt? Sonst gilt jeder Tag als Praxistag. */
    public static function bekannt(): bool { return self::stand()['bis'] !== ''; }

    public static function zu(?string $tag = null): bool { return isset(self::stand()['tage'][$tag ?? date('Y-m-d')]); }

    /** Erster Praxistag ab $tag (offen: $tag selbst). */
    public static function naechster(string $tag): string {
        $tage = self::stand()['tage'];
        $d = $tag;
        for ($i = 0; $i < self::MAX && isset($tage[$d]); $i++) $d = self::plus($d, 1);
        return isset($tage[$d]) ? $tag : $d;
    }

    /** Schließtage unmittelbar vor $tag, der letzte zuerst; leer, wenn $tag selbst zu ist oder am Vortag offen war. @return list<string> */
    public static function davor(string $tag): array {
        $tage = self::stand()['tage'];
        if (!$tage || isset($tage[$tag])) return [];
        $out = [];
        for ($d = self::plus($tag, -1); isset($tage[$d]) && count($out) < self::MAX; $d = self::plus($d, -1)) $out[] = $d;
        return $out;
    }

    /** Wochentage, an denen die Praxis für gewöhnlich zu ist (in mindestens sechs der nächsten acht Wochen; eine Sonderöffnung ändert daran nichts). @return list<int> 1 = Montag … 7 */
    public static function sonstZu(?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $tage = self::stand()['tage'];
        $out = [];
        for ($i = 0; $tage && $i < 7; $i++) {
            $zu = 0;
            for ($w = 0; $w < 8; $w++) $zu += (int)isset($tage[self::plus($heute, $i + 7 * $w)]);
            if ($zu >= 6) $out[] = (int)date('N', (int)strtotime(self::plus($heute, $i)));
        }
        sort($out);
        return $out;
    }

    /** „am Montag, 04.01.“ – der nächste Praxistag nach $tag, '' = nicht absehbar. */
    public static function wieder(?string $tag = null): string {
        $d = self::naechster($tag ?? date('Y-m-d'));
        if (self::zu($d) || $d > self::stand()['bis']) return '';
        return 'am ' . ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'][(int)date('N', (int)strtotime($d))] . ', ' . date('d.m.', (int)strtotime($d));
    }
}
