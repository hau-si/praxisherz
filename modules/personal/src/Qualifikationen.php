<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Qualifikationen für Hausbesuche und Ziffernvorschläge der Basis: Genehmigung als NäPa, VERAH, Palliativmedizin, Geriatrie. Maßgeblicher Ort ist die Akte
 * (Stammdaten, Recht „akte“); die Basis liest nur die Datei, die melden() in den Ordner der Verbindung „arbeitsplatz“ legt. Dort stehen nur
 * Anmeldename, Beschäftigung und diese Angaben, nie Name, Personalnummer oder Fortbildungen. Feldnamen und Bedeutung wie Besuchsdaten::PERSON der Basis,
 * Format in docs/MODUL-SCHNITTSTELLE.md.
 */
final class Qualifikationen {
    /** Angabe => [Beschriftung, Datum statt Haken]; die Reihenfolge ist die im Formular. */
    public const FELDER = [
        'naepa' => ['NäPa: Genehmigung der KVB vom', true], 'verah' => ['VERAH seit', true], 'tele' => ['VERAH: Telemedizin gemeldet am', true],
        'geri' => ['Qualifikation Geriatrie gemeldet (HZV)', false], 'palli_zusatz' => ['Zusatzbezeichnung Palliativmedizin', false], 'kurs40' => ['40-Stunden-Kurs Palliativmedizin (HZV)', false],
        'palli_kvb' => ['Palliativmedizin: Genehmigung der KVB nach Anlage 30 vom', true],
    ];
    private const TEAM = ['naepa', 'verah', 'tele'];
    private const ARZT = ['geri', 'palli_zusatz', 'kurs40', 'palli_kvb'];

    /** Angaben, die zur Beschäftigung passen. „Sonstige“ kann eine Pflegefachkraft sein, auch sie kann NäPa oder VERAH werden. @return list<string> */
    public static function felder(string $art): array { return ['mfa' => self::TEAM, 'sonst' => self::TEAM, 'arzt' => self::ARZT][$art] ?? []; }

    /** Alle Angaben der Akte; was nicht (mehr) zur Beschäftigung passt, gilt nicht und ist leer. @return array<string,string|bool> */
    public static function lesen(int $ma, string $art): array {
        $st = Speicher::pdo()->prepare('SELECT * FROM qualifikationen WHERE mitarbeiter = ?');
        $st->execute([$ma]);
        return self::werte($st->fetch() ?: [], $art);
    }

    private static function werte(array $z, string $art): array {
        $passt = self::felder($art);
        $o = [];
        foreach (self::FELDER as $f => [, $datum]) $o[$f] = $datum ? (in_array($f, $passt, true) ? (string)($z[$f] ?? '') : '') : in_array($f, $passt, true) && (int)($z[$f] ?? 0) === 1;
        return $o;
    }

    /** Nur die eingetragenen Angaben als Text („VERAH seit 01.03.2023“). @return list<string> */
    public static function texte(int $ma, string $art): array {
        $o = [];
        foreach (self::lesen($ma, $art) as $f => $w) if ($w !== '' && $w !== false) $o[] = self::FELDER[$f][0] . (is_string($w) ? ' ' . Personal::d($w) : '');
        return $o;
    }

    /** Formular der Akte speichern; Angaben für eine andere Beschäftigung bleiben unberührt. Der Verlauf nennt nur, was sich geändert hat, nicht die Werte. */
    public static function speichern(int $ma, array $d, array $wer): void {
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $passt = self::felder((string)$m['art']);
        if (!$passt) throw new InvalidArgumentException('Für diese Beschäftigung gibt es keine Qualifikationen einzutragen.');
        // Formular noch von vor einer geänderten Beschäftigung: Es kennt die jetzigen Angaben nicht und würde sie leeren
        if (isset($d['art']) && $d['art'] !== $m['art']) throw new InvalidArgumentException('Die Beschäftigung wurde inzwischen geändert. Bitte die Angaben prüfen und noch einmal speichern.');
        $neu = [];
        foreach ($passt as $f) {
            [$name, $datum] = self::FELDER[$f];
            $was = rtrim(preg_replace('/ (vom|seit|am)$/', '', $name) ?? $name);
            $neu[$f] = $datum ? Personal::datum($d[$f] ?? '', $was) : ($d[$f] ?? '') === '1';
            if ($datum && $neu[$f] > Zeiten::heute()) throw new InvalidArgumentException($was . ': Das Datum liegt in der Zukunft.');
        }
        $alt = self::lesen($ma, (string)$m['art']);
        $geaendert = array_filter($passt, static fn(string $f): bool => $alt[$f] !== $neu[$f]);
        if (!$geaendert) return;
        $p = Speicher::pdo();
        $p->prepare('INSERT INTO qualifikationen (mitarbeiter, ' . implode(', ', $passt) . ') VALUES (?' . str_repeat(', ?', count($passt)) . ') ON CONFLICT(mitarbeiter) DO UPDATE SET '
            . implode(', ', array_map(static fn(string $f): string => "$f = excluded.$f", $passt)))->execute([$ma, ...array_map(static fn(string|bool $w): string|int => is_bool($w) ? (int)$w : $w, array_values($neu))]);
        $kurz = ['naepa' => 'NäPa', 'verah' => 'VERAH', 'tele' => 'Telemedizin', 'geri' => 'Geriatrie', 'palli_zusatz' => 'Zusatzbezeichnung Palliativmedizin', 'kurs40' => 'Kurs Palliativmedizin', 'palli_kvb' => 'Genehmigung Palliativmedizin'];
        Personal::merken($ma, $wer, 'Qualifikationen geändert (' . implode(', ', array_map(static fn(string $f): string => $kurz[$f], $geaendert)) . ')');
        self::melden();
    }

    // ---- Datei für die Basis ---------------------------------------------------------------------------------------------

    private static function datei(): string { return Kalender::$ordner . '/qualifikationen.json'; }

    /** Aktive Akten mit Konto und mindestens einer Angabe. @return list<array> */
    public static function daten(): array {
        $alle = [];
        foreach (Speicher::pdo()->query('SELECT * FROM qualifikationen')->fetchAll() as $z) $alle[(int)$z['mitarbeiter']] = $z;
        $o = [];
        foreach (Personal::liste(true, Urlaub::heute()) as $m) {
            if ((string)$m['login'] === '' || !isset($alle[$m['id']])) continue;
            $w = self::werte($alle[$m['id']], (string)$m['art']);
            if (array_filter($w)) $o[] = ['login' => (string)$m['login'], 'art' => (string)$m['art']] + $w;
        }
        usort($o, static fn(array $a, array $b): int => strcmp($a['login'], $b['login']));
        return $o;
    }

    /** Datei schreiben, wenn sich eine Angabe geändert hat (auch leer: Dann weiß die Basis, dass die Akten gelten). Ohne den Ordner geschieht nichts. Wirft nie. */
    public static function melden(): void {
        if (Speicher::nachher('qualifikationen', self::melden(...)) || !@is_dir(Kalender::$ordner)) return;
        $sperre = null;
        try {
            // Zwei Anfragen zugleich: der Reihe nach, damit die letzte auch den neuesten Stand schreibt
            $sperre = @fopen(Speicher::$data . '/qualifikationen.lock', 'c');
            if ($sperre) flock($sperre, LOCK_EX);
            $personen = self::daten();
            $alt = json_decode((string)@file_get_contents(self::datei()), true);
            if (is_array($alt) && ($alt['format'] ?? 0) === 1 && ($alt['personen'] ?? null) === $personen) { @touch(self::datei(), Zeiten::jetzt()); return; }   // geprüft, für nachziehen()
            $tmp = self::datei() . '.neu';
            if (@file_put_contents($tmp, json_encode(['format' => 1, 'stand' => date('Y-m-d\TH:i:s', Zeiten::jetzt()), 'personen' => $personen], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) return;
            @chmod($tmp, 0660);
            @rename($tmp, self::datei());
            @touch(self::datei(), Zeiten::jetzt());
        } catch (\Throwable) { /* die Basis liest dann den letzten Stand */
        } finally { if ($sperre) fclose($sperre); }
    }

    /** Beim Öffnen einer Seite: einmal am Tag (Austritt erreicht) und solange es noch keine Datei gibt. */
    public static function nachziehen(): void {
        clearstatcache(true, self::datei());
        if (date('Y-m-d', (int)@filemtime(self::datei())) !== date('Y-m-d', Zeiten::jetzt())) self::melden();
    }

    /** Das Modul wird entfernt: Danach gelten wieder die Angaben am Benutzerkonto der Basis. */
    public static function entfernen(): void { @unlink(self::datei()); }
}
