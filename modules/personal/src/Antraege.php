<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Weitere Anträge neben dem Urlaub: Arbeitskleidung, Fahrtkosten, Arzttermin. Es entscheidet das Recht „urlaub“; sehen können einen Antrag nur dieses Recht und die Person selbst.
 * Beim Arzttermin gibt es kein Textfeld und nichts davon steht in Verlauf, Hinweis oder Austausch: Der Grund geht niemanden etwas an.
 */
final class Antraege {
    public const ARTEN = ['kleidung' => 'Arbeitskleidung', 'fahrt' => 'Fahrtkosten', 'arzt' => 'Arzttermin'];
    public const STATUS = ['offen' => 'beantragt', 'ja' => 'genehmigt', 'nein' => 'abgelehnt'];
    /** So lange weist die Startseite auf eine Entscheidung hin. */
    public const NEU_TAGE = 7;
    private const MAX_OFFEN = 30;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** $marke = Zufall aus dem Formular: Ein Doppelklick stellt keinen zweiten Antrag. */
    public static function stellen(array $m, array $d): void {
        $art = is_string($d['art'] ?? null) ? $d['art'] : '';
        if (!isset(self::ARTEN[$art])) throw new InvalidArgumentException('Bitte die Art des Antrags wählen.');
        $marke = is_string($d['marke'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['marke']) ? $d['marke'] : throw new InvalidArgumentException('Bitte die Seite neu laden.');
        $w = ['datum' => '', 'von' => '', 'bis' => '', 'was' => '', 'km' => 0, 'cent' => 0];
        if ($art === 'kleidung') $w['was'] = Personal::zeile($d['was'] ?? '', 'Was Sie brauchen', 200);
        if ($art === 'fahrt') {
            $w['datum'] = Personal::datum($d['datum'] ?? '', 'Datum', false);
            if ($w['datum'] > Zeiten::heute()) throw new InvalidArgumentException('Das Datum liegt in der Zukunft.');
            $w['was'] = Personal::zeile($d['was'] ?? '', 'Anlass und Strecke', 200);
            $km = is_string($d['km'] ?? null) ? trim($d['km']) : '';
            if ($km !== '' && (!preg_match('/^\d{1,4}$/D', $km) || (int)$km < 1)) throw new InvalidArgumentException('Kilometer: bitte eine ganze Zahl.');
            $w['km'] = (int)$km;
            $w['cent'] = trim(is_string($d['betrag'] ?? null) ? $d['betrag'] : '') === '' ? 0 : Personal::cent($d['betrag'], 'Betrag');
            if ($w['km'] === 0 && $w['cent'] === 0) throw new InvalidArgumentException('Bitte Kilometer oder Betrag eintragen.');
        }
        if ($art === 'arzt') {
            $w['datum'] = Personal::datum($d['datum'] ?? '', 'Datum', false);
            if ($w['datum'] < Zeiten::heute()) throw new InvalidArgumentException('Das Datum liegt in der Vergangenheit.');
            foreach (['von' => 'Von', 'bis' => 'Bis'] as $f => $text) $w[$f] = is_string($d[$f] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $d[$f]) ? $d[$f] : throw new InvalidArgumentException($text . ': bitte eine Uhrzeit.');
            if ($w['bis'] <= $w['von']) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        }
        Speicher::gesperrt(static function () use ($m, $art, $w, $marke): void {
            $st = self::pdo()->prepare('SELECT COUNT(*) FROM antraege WHERE mitarbeiter = ? AND status = \'offen\'');
            $st->execute([(int)$m['id']]);
            if ((int)$st->fetchColumn() >= self::MAX_OFFEN) throw new InvalidArgumentException('Es sind schon ' . self::MAX_OFFEN . ' Anträge offen.');
            self::pdo()->prepare('INSERT OR IGNORE INTO antraege (mitarbeiter, art, datum, von, bis, was, km, cent, marke, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([(int)$m['id'], $art, $w['datum'], $w['von'], $w['bis'], $w['was'], $w['km'], $w['cent'], $marke, Zeiten::jetzt()]);
        });
    }

    /** @return list<array> eigene Anträge, jüngster zuerst */
    public static function eigene(int $ma): array {
        $st = self::pdo()->prepare('SELECT * FROM antraege WHERE mitarbeiter = ? ORDER BY id DESC');
        $st->execute([$ma]);
        return $st->fetchAll();
    }

    /** @return list<array> Anträge aller: offene (ältester zuerst) oder entschiedene (jüngster zuerst) */
    public static function alle(bool $offen): array {
        return self::pdo()->query('SELECT * FROM antraege WHERE status ' . ($offen ? '= \'offen\' ORDER BY id' : '<> \'offen\' ORDER BY e_zeit DESC, id DESC LIMIT 100'))->fetchAll();
    }

    public static function offene(): int { return (int)self::pdo()->query('SELECT COUNT(*) FROM antraege WHERE status = \'offen\'')->fetchColumn(); }

    public static function entscheiden(int $id, bool $ja, mixed $antwort, array $wer): void {
        $antwort = Personal::zeile($antwort, 'Antwort', 200, true);
        $st = self::pdo()->prepare('UPDATE antraege SET status = ?, antwort = ?, e_name = ?, e_zeit = ? WHERE id = ? AND status = \'offen\'');
        $st->execute([$ja ? 'ja' : 'nein', $antwort, (string)$wer['name'], Zeiten::jetzt(), $id]);
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Diesen Antrag gibt es nicht mehr, oder er ist schon entschieden.');
    }

    public static function zurueckziehen(int $id, int $ma): void {
        $st = self::pdo()->prepare('DELETE FROM antraege WHERE id = ? AND mitarbeiter = ? AND status = \'offen\'');
        $st->execute([$id, $ma]);
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Diesen Antrag gibt es nicht mehr, oder er ist schon entschieden.');
    }

    /** Zahl der eigenen Anträge, die in den letzten Tagen entschieden wurden (für die Startseite, ohne Art). */
    public static function neuEntschieden(int $ma): int {
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM antraege WHERE mitarbeiter = ? AND e_zeit >= ?');
        $st->execute([$ma, Zeiten::jetzt() - self::NEU_TAGE * 86400]);
        return (int)$st->fetchColumn();
    }

    /** Nach Ablauf der Löschfrist ab der Entscheidung; Offenes bleibt, bis jemand entscheidet. */
    public static function aufraeumen(): int {
        $grenze = pe_modul()->fristen()->grenze('antraege', null, Zeiten::jetzt());
        if ($grenze === null) return 0;
        $st = self::pdo()->prepare('DELETE FROM antraege WHERE status <> \'offen\' AND e_zeit < ?');
        $st->execute([$grenze]);
        return $st->rowCount();
    }
}
