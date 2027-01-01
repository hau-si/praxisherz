<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Änderungsprotokoll: wer wann von wo welchen sicherheitsrelevanten Vorgang ausgelöst hat (Anmeldung, Benutzer,
 * Rechte, Einstellungen). Enthält nie Passwörter, Codes, Schlüssel, Werte von Einstellungen oder Patientendaten.
 *
 * Der Alltag der Mitarbeiterkarten (aufgelegt, angemeldet, abgenommen, Sichtschutz aufgehoben, am Sichtschutz gestempelt) steht getrennt davon in
 * einer Datei je Tag (Ordner karten-protokoll) und ist nach der Löschfrist „kartenprotokoll“ weg (Einrichtung → Übersichten). Der Ordner kommt weder in die Datensicherung noch in die Kopie vor
 * Updates (core/lib/praxisherz: sicherung.prepare, update._nicht_sichern). Niemand liest ihn außer der Seite „Protokoll“; insbesondere stempelt die
 * Zeiterfassung nie daraus. Abgelehnte, angelernte und entfernte Karten bleiben im Änderungsprotokoll.
 * Grundlage: kienzle-suite-beta (src/AuditLog.php), erweitert um den Benutzer.
 */
final class AuditLog {
    private const MAX_BYTES = 1048576;
    /** Ordner des Kartenprotokolls (gleicher Name in sicherung.py und update.py). */
    public const KARTEN_ORDNER = 'karten-protokoll';
    /** Ereignisse, die nur ins Kartenprotokoll gehören. */
    public const KARTEN_ALLTAG = ['karte-aufgelegt', 'karte-ok', 'karte-abgenommen', 'karte-stempel', 'karte-gesperrt', 'sichtschutz-auf'];

    public function __construct(private string $directory) {}

    public function path(): string { return rtrim($this->directory, '/') . '/audit.log'; }

    private function kartenOrdner(): string { return rtrim($this->directory, '/') . '/' . self::KARTEN_ORDNER; }

    /** $user = Anmeldename (oder '-'), $event = kurzer Vorgang, $detail = z. B. betroffener Benutzer oder Name der Einstellung. */
    public function write(string $user, string $event, string $detail = ''): void {
        $clean = static fn(string $s, int $n): string => (string)preg_replace('/[^A-Za-z0-9_.:,@\/ -]/', '', mb_substr($s, 0, $n));
        $line = date('Y-m-d H:i:s') . ' ' . Throttle::clientAddress() . ' ' . ($clean($user, 32) ?: '-') . ' '
            . $clean(str_replace(' ', '-', $event), 40) . ($detail === '' ? '' : ' ' . $clean($detail, 100)) . "\n";
        $path = $this->path();
        if (in_array($event, self::KARTEN_ALLTAG, true)) {
            $ordner = $this->kartenOrdner();
            if (!is_dir($ordner) && !@mkdir($ordner, 0700) && !is_dir($ordner)) return;
            $path = $ordner . '/' . date('Y-m-d') . '.log';
            if (!is_file($path)) $this->kartenAufraeumen();                      // erste Zeile des Tages
        }
        if (is_file($path) && (int)@filesize($path) > self::MAX_BYTES) {   // ältere Hälfte abschneiden
            $tail = (string)@file_get_contents($path, false, null, (int)(self::MAX_BYTES / 2));
            @file_put_contents($path, substr($tail, (int)strpos($tail, "\n") + 1), LOCK_EX);
        }
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        @chmod($path, 0600);
    }

    /** Die letzten Einträge, neueste zuerst. */
    public function recent(int $count = 50): array {
        $lines = is_file($this->path()) ? (array)@file($this->path(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        return array_reverse(array_slice($lines, -$count));
    }

    /** @return array<string,string> Tag (JJJJ-MM-TT) → Datei des Kartenprotokolls, neuester Tag zuerst */
    private function kartenDateien(): array {
        $out = [];
        foreach (glob($this->kartenOrdner() . '/*.log') ?: [] as $f) if (preg_match('/^(\d{4}-\d{2}-\d{2})\.log$/D', basename($f), $m)) $out[$m[1]] = $f;
        krsort($out);
        return $out;
    }

    /** Löschfristen der Basis; null, wenn ihre Datenbank fehlt oder nicht lesbar ist. */
    private function fristen(): ?Fristen {
        try { return is_file($this->directory . '/core.sqlite') ? new Fristen(new Database($this->directory)) : null; } catch (\Throwable) { return null; }
    }

    /** Erster Tag, der bleibt: So viele Kalendertage stehen im Kartenprotokoll, der heutige mitgezählt. null = nichts löschen. */
    private function kartenAb(): ?string {
        try { $tag = $this->fristen()?->tag('kartenprotokoll'); } catch (\Throwable) { return null; }
        return $tag === null ? null : Zeiten::plus($tag, 1);
    }

    /** „7 Tage“, zum Anzeigen. */
    public function kartenFrist(): string { try { return $this->fristen()?->text('kartenprotokoll') ?? ''; } catch (\Throwable) { return ''; } }

    /** Platz des Kartenprotokolls je Tag für die Übersicht der Löschfristen. @return list<array{0:int,1:int}> */
    public function kartenPosten(): array { return array_map(static fn(string $tag, string $f): array => [(int)strtotime($tag), (int)@filesize($f)], array_keys($d = $this->kartenDateien()), $d); }

    /** Einträge der Mitarbeiterkarten innerhalb der Frist, neueste zuerst. */
    public function karten(int $count = 200): array {
        $out = [];
        $ab = $this->kartenAb();
        foreach ($this->kartenDateien() as $tag => $f) {
            if (($ab !== null && $tag < $ab) || count($out) >= $count) break;
            $out = [...$out, ...array_reverse((array)@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))];
        }
        return array_slice($out, 0, $count);
    }

    /** Tagesdateien, die älter sind, löschen: mit der ersten Zeile eines Tages und jeden Morgen (core/bin/praxisherz-aushang). */
    public function kartenAufraeumen(): void {
        if (($ab = $this->kartenAb()) === null) return;
        foreach ($this->kartenDateien() as $tag => $f) if ($tag < $ab) @unlink($f);
    }
}
