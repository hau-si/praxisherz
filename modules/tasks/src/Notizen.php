<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Pinnwand im Team (Entwurf C, Wahl des Nutzers 29.11.2026): kurze Notizen je Arbeitsplatz für die Übergabe. Eine Notiz bleibt, bis
 * jemand sie abhakt; Abgehaktes wird nach der Löschfrist „notizen“ gelöscht. Keine Patientennamen (Hinweis an der Eingabe).
 */
final class Notizen {
    public const MAX_JE_PLATZ = 20;

    /** @return array<int,list<array>> offene Notizen je Arbeitsplatz, älteste zuerst */
    public static function offen(): array {
        $out = [];
        foreach (Speicher::pdo()->query('SELECT n.* FROM notizen n JOIN plaetze p ON p.id = n.platz AND p.aktiv = 1 WHERE n.erledigt = 0 ORDER BY n.zeit, n.id')->fetchAll() as $n) $out[(int)$n['platz']][] = $n;
        return $out;
    }

    public static function anzahl(): int { return array_sum(array_map('count', self::offen())); }

    public static function anlegen(int $platz, mixed $text, array $wer, ?int $zeit = null): int {
        if (!in_array($platz, array_map('intval', array_column(Aufgaben::plaetze(), 'id')), true)) throw new InvalidArgumentException('Diesen Arbeitsplatz gibt es nicht.');
        $text = Aufgaben::zeile($text, 'Notiz', 300);
        if (count(self::offen()[$platz] ?? []) >= self::MAX_JE_PLATZ) throw new InvalidArgumentException('An diesem Arbeitsplatz hängen schon ' . self::MAX_JE_PLATZ . ' Notizen. Bitte zuerst Erledigtes abhaken.');
        $p = Speicher::pdo();
        self::aufraeumen($zeit);
        $p->prepare('INSERT INTO notizen (platz, text, login, name, zeit) VALUES (?, ?, ?, ?, ?)')->execute([$platz, $text, $wer['login'], $wer['name'], $zeit ?? time()]);
        return (int)$p->lastInsertId();
    }

    public static function aufraeumen(?int $jetzt = null): void {
        $grenze = tk_modul()->fristen()->grenze('notizen', null, $jetzt);
        if ($grenze !== null) Speicher::pdo()->prepare('DELETE FROM notizen WHERE erledigt > 0 AND erledigt < ?')->execute([$grenze]);
    }

    /** Abhaken darf jede Person mit Zugang (die Notiz ist für die Nächste gedacht, nicht für die Schreiberin). */
    public static function erledigen(int $id, array $wer, ?int $zeit = null): void {
        $st = Speicher::pdo()->prepare('UPDATE notizen SET erledigt = ?, erledigt_name = ? WHERE id = ? AND erledigt = 0');
        $st->execute([$zeit ?? time(), $wer['name'], $id]);
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Diese Notiz ist schon abgehakt.');
    }

    /** @return list<array> zuletzt Abgehaktes (für den Verlauf) */
    public static function erledigt(int $tage = 30): array {
        $st = Speicher::pdo()->prepare('SELECT n.*, p.name AS platz_name FROM notizen n JOIN plaetze p ON p.id = n.platz WHERE n.erledigt >= ? ORDER BY n.erledigt DESC LIMIT 100');
        $st->execute([time() - max(1, $tage) * 86400]);
        return $st->fetchAll();
    }
}
