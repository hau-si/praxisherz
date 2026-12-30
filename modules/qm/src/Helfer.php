<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Gemeinsame Kleinigkeiten der Klassen, die Tabellen des QM pflegen: Abfrage, Transaktion mit Schreibsperre, mehrzeiliger Text, Schutz vor Doppelklick. */
trait Helfer {
    private static function tun(string $sql, array $werte = []): \PDOStatement {
        $s = Speicher::pdo()->prepare($sql);
        $s->execute($werte);
        return $s;
    }

    private static function transaktion(callable $f): mixed {
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try { $e = $f(); $pdo->exec('COMMIT'); return $e; } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    /** Prüfsumme der Felder, die ein Formular zum Ändern zeigt; es schickt sie als „vorher“ mit ({@see schonSo}). */
    public static function vorher(array $z, array $felder = self::FORMULAR): string { return self::summe(array_map(static fn(string $f): mixed => $z[$f], $felder)); }

    private static function summe(array $werte): string { return substr(hash('sha256', (string)json_encode(array_map(static fn(mixed $w): string => is_array($w) ? implode(',', $w) : (string)$w, array_values($werte)))), 0, 32); }

    /** Zwei Geräte: true = steht schon genau so da. Hat inzwischen jemand anderes geändert, was das Formular gezeigt hat, wird nichts überschrieben. */
    private static function schonSo(array $da, array $neu, mixed $vorher, array $felder = self::FORMULAR): bool {
        $jetzt = self::vorher($da, $felder);
        if (self::summe($neu) === $jetzt) return true;
        if (!is_string($vorher) || !hash_equals($jetzt, $vorher)) throw new \InvalidArgumentException('Nicht gespeichert: Das hat inzwischen jemand anderes geändert. Ihre Eingaben stehen noch hier. Bitte kopieren, was Sie brauchen, die Seite neu öffnen und dort ergänzen.');
        return false;
    }

    private static function neueId(): int { return (int)Speicher::pdo()->lastInsertId(); }

    /** Mehrzeiliger Text: einheitliche Zeilenenden, keine Steuerzeichen, höchstens eine Leerzeile am Stück. */
    private static function mehrzeilig(mixed $s, int $max, string $was, bool $pflicht = false): string {
        $s = is_string($s) ? str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $s) : '';
        if (!mb_check_encoding($s, 'UTF-8')) throw new \InvalidArgumentException($was . ': Der Text ist nicht lesbar.');
        $s = trim((string)preg_replace(['/[\x00-\x09\x0B-\x1F\x7F]/u', '/\n{3,}/'], ['', "\n\n"], $s));
        if ($pflicht && $s === '') throw new \InvalidArgumentException($was . ' fehlt.');
        if (mb_strlen($s) > $max) throw new \InvalidArgumentException($was . ': höchstens ' . $max . ' Zeichen.');
        return $s;
    }

    /** Internetadresse mit https:// oder http://, sonst '' bei leerer Eingabe. */
    private static function adresse(mixed $s, string $was = 'Link'): string {
        $s = Befragung::zeile($s, 500, $was);
        if ($s !== '' && (!preg_match('#^https?://[^\s"<>]+$#iD', $s) || filter_var($s, FILTER_VALIDATE_URL) === false)) throw new \InvalidArgumentException($was . ': bitte mit https:// beginnen.');
        return $s;
    }

    /** Doppelklick oder zweimal abgeschickt: derselbe Eintrag derselben Person in der letzten Minute. @param array<string,string> $gleich Spalte → Wert (Spaltennamen nur aus dem Programm) */
    private static function gerade(string $tabelle, array $gleich, string $zeitSpalte = 'angelegt'): int {
        $wo = implode(' AND ', array_map(static fn(string $s): string => $s . ' = ?', array_keys($gleich)));
        return (int)self::tun("SELECT id FROM $tabelle WHERE $wo AND $zeitSpalte > ? ORDER BY id DESC LIMIT 1", [...array_values($gleich), time() - 60])->fetchColumn();
    }
}
