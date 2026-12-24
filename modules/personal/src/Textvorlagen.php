<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Vorlagen für Anzeigentexte und E-Mails der Stellen und Lehrplätze: mitgelieferte (fest im Programm) und eigene (Tabelle textvorlagen).
 * Gruppen: stelle | lehre | mail:<Art aus Bewerbungen::MAILS> | mail:lehr_eingang | mail:lehr_zusage.
 */
final class Textvorlagen {
    public const MAX = 30;
    public const MAILS = ['eingang' => 'Eingangsbestätigung', 'gespraech' => 'Einladung zum Gespräch', 'probe' => 'Einladung zum Probearbeiten', 'angebot' => 'Angebot', 'absage' => 'Absage'];
    public const LEHR_MAILS = ['lehr_eingang' => 'Eingangsbestätigung', 'lehr_zusage' => 'Zusage'];
    private const FELDER = ['stelle' => ['titel' => 100, 'art' => 10, 'umfang' => 12, 'text' => Bewerbungen::TEXT_MAX, 'aufgaben' => Bewerbungen::TEXT_MAX, 'profil' => Bewerbungen::TEXT_MAX, 'bieten' => Bewerbungen::TEXT_MAX, 'knopf' => Bewerbungen::KNOPF_MAX],
        'lehre' => ['text' => Bewerbungen::TEXT_MAX, 'knopf' => Bewerbungen::KNOPF_MAX], 'mail' => ['betreff' => 150, 'text' => 6000]];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** Nötiges Recht für die Gruppe ('' = unbekannte Gruppe). */
    public static function recht(string $gruppe): string {
        if ($gruppe === 'lehre' || (str_starts_with($gruppe, 'mail:') && isset(self::LEHR_MAILS[substr($gruppe, 5)]))) return 'akte';
        return $gruppe === 'stelle' || (str_starts_with($gruppe, 'mail:') && isset(self::MAILS[substr($gruppe, 5)])) ? 'bewerbungen' : '';
    }

    /** @return array<string, array{name:string, daten:array<string,string>}> mitgelieferte Vorlagen */
    public static function mitgeliefert(string $gruppe): array {
        $o = [];
        if ($gruppe === 'stelle') foreach (Bewerbungen::VORLAGEN as $k => $v) $o[$k] = ['name' => $v['titel'], 'daten' => $v + ['knopf' => Bewerbungen::KNOPF]];
        elseif ($gruppe === 'lehre') foreach (Lehrpraxis::PLATZ_TEXTE as $k => $t) $o[$k] = ['name' => Lehrpraxis::ARTEN[$k], 'daten' => ['text' => $t, 'knopf' => Bewerbungen::KNOPF]];
        elseif ($gruppe === 'mail:lehr_eingang') $o = ['standard' => ['name' => 'Mitgelieferter Text (Du)', 'daten' => ['betreff' => Lehrpraxis::EINGANG_BETREFF, 'text' => Lehrpraxis::EINGANG_TEXT]],
            'sie' => ['name' => 'Mitgelieferter Text (Sie)', 'daten' => ['betreff' => Lehrpraxis::EINGANG_BETREFF_SIE, 'text' => Lehrpraxis::EINGANG_TEXT_SIE]]];
        elseif ($gruppe === 'mail:lehr_zusage') $o = ['standard' => ['name' => 'Mitgelieferter Text (Du)', 'daten' => ['betreff' => Lehrpraxis::ZUSAGE_BETREFF, 'text' => Lehrpraxis::ZUSAGE_TEXT]],
            'sie' => ['name' => 'Mitgelieferter Text (Sie)', 'daten' => ['betreff' => Lehrpraxis::ZUSAGE_BETREFF, 'text' => Lehrpraxis::ZUSAGE_TEXT_SIE]]];
        elseif (self::recht($gruppe) !== '') $o['standard'] = ['name' => 'Mitgelieferter Text', 'daten' => array_combine(['betreff', 'text'], Bewerbungen::MAILS[substr($gruppe, 5)])];
        return $o;
    }

    /** @return array<int, array{name:string, daten:array<string,string>}> eigene Vorlagen nach Namen */
    public static function eigene(string $gruppe): array {
        $st = self::pdo()->prepare('SELECT id, name, daten FROM textvorlagen WHERE gruppe = ? ORDER BY name COLLATE NOCASE');
        $st->execute([$gruppe]);
        $o = [];
        foreach ($st->fetchAll() as $z) $o[(int)$z['id']] = ['name' => (string)$z['name'], 'daten' => array_map('strval', (array)json_decode((string)$z['daten'], true))];
        return $o;
    }

    /** Eigene Vorlage behalten; gleicher Name ersetzt die frühere. */
    public static function behalten(string $gruppe, mixed $name, array $d): string {
        if (self::recht($gruppe) === '') throw new InvalidArgumentException('Diese Vorlage gibt es nicht.');
        $name = Personal::zeile($name, 'Name der Vorlage', 60);
        $daten = [];
        foreach (self::FELDER[str_starts_with($gruppe, 'mail:') ? 'mail' : $gruppe] as $f => $max) $daten[$f] = Personal::text($d[$f] ?? '', 'Vorlage', $max);
        $da = array_column(self::eigene($gruppe), 'name');
        if (!in_array($name, $da, true) && count($da) >= self::MAX) throw new InvalidArgumentException('Höchstens ' . self::MAX . ' eigene Vorlagen. Bitte zuerst eine löschen.');
        self::pdo()->prepare('INSERT INTO textvorlagen (gruppe, name, daten, zeit) VALUES (?, ?, ?, ?) ON CONFLICT (gruppe, name) DO UPDATE SET daten = excluded.daten, zeit = excluded.zeit')
            ->execute([$gruppe, $name, json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), time()]);
        return $name;
    }

    public static function gruppe(int $id): string {
        $st = self::pdo()->prepare('SELECT gruppe FROM textvorlagen WHERE id = ?');
        $st->execute([$id]);
        return (string)$st->fetchColumn();
    }

    public static function umbenennen(int $id, mixed $name): void {
        $name = Personal::zeile($name, 'Name der Vorlage', 60);
        $gruppe = self::gruppe($id);
        if ($gruppe === '') throw new InvalidArgumentException('Diese Vorlage gibt es nicht mehr.');
        foreach (self::eigene($gruppe) as $i => $v) if ($i !== $id && $v['name'] === $name) throw new InvalidArgumentException('Eine Vorlage mit diesem Namen gibt es schon.');
        self::pdo()->prepare('UPDATE textvorlagen SET name = ? WHERE id = ?')->execute([$name, $id]);
    }

    public static function loeschen(int $id): void { self::pdo()->prepare('DELETE FROM textvorlagen WHERE id = ?')->execute([$id]); }
}
