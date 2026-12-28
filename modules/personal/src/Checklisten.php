<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Checklisten für Einarbeitung (Onboarding) und Austritt: Punkte mit Abstand zum Eintritt bzw. Austritt in Tagen. „Anlegen“ macht aus
 * jedem Punkt eine eigene Frist der Akte (Tabelle `fristen`, Spalte `gruppe`); abgehakt wird dort. Punkte mit `selbst` darf die Person
 * selbst abhaken (Mein Bereich). Die Punkte sind unter Einstellungen → Checklisten frei änderbar.
 */
final class Checklisten {
    public const LISTEN = ['einarbeitung' => 'Einarbeitung', 'austritt' => 'Austritt'];
    /** Vorgabe beim ersten Start: [Titel, Tage zum Stichtag, selbst abhaken]. Nur Vorschläge für eine Arztpraxis. */
    public const GRUND = [
        'einarbeitung' => [
            ['Arbeitsvertrag unterschrieben, Unterlagen vollständig (Sozialversicherung, Steuer-ID, Bankverbindung ans Lohnbüro)', -7, 0],
            ['Konto in Praxisherz angelegt und mit der Akte verknüpft', -1, 0],
            ['Schlüssel, Namensschild, Arbeitskleidung ausgegeben', 0, 0],
            ['Rundgang durch die Praxis, Vorstellung im Team, Ansprechperson für die Einarbeitung benannt', 0, 0],
            ['Verpflichtung auf die Schweigepflicht und zum Datenschutz unterschrieben', 0, 0],
            ['Unterweisungen: Hygiene, Arbeitsschutz und Brandschutz, Biostoffe (eintragen unter Fortbildungen)', 7, 0],
            ['Masernschutz und Angebot der arbeitsmedizinischen Vorsorge geklärt', 14, 0],
            ['Hygieneplan, Notfallplan und QM-Handbuch gelesen', 14, 1],
            ['Einweisung in die Geräte des Arbeitsplatzes (Gerätebuch)', 14, 0],
            ['Einarbeitung in T2med, Telefon und Praxisabläufe abgeschlossen', 30, 1],
            ['Feedbackgespräch nach dem ersten Monat', 30, 0],
            ['Probezeitgespräch (sechs Wochen vor Ende der Probezeit)', 140, 0],
        ],
        'austritt' => [
            ['Kündigung oder Aufhebung schriftlich bestätigt, Austrittsdatum in der Akte', -60, 0],
            ['Resturlaub und Stundenkonto klären (nehmen oder auszahlen)', -30, 0],
            ['Übergabe der Aufgaben und Zuständigkeiten geplant', -21, 0],
            ['Arbeitszeugnis schreiben (Reiter Zeugnis)', -14, 0],
            ['Zugänge beenden: Konto in Praxisherz, T2med, Kartenzugang, E-Mail', 0, 0],
            ['Schlüssel, Namensschild, Arbeitskleidung, Geräte zurück', 0, 0],
            ['Arbeitspapiere und Meldungen ans Lohnbüro (Abmeldung Sozialversicherung, Lohnsteuerbescheinigung)', 7, 0],
            ['Zeugnis übergeben, Akte als ausgeschieden prüfen (Aufbewahrungsfristen)', 7, 0],
        ],
    ];
    public const MAX_PUNKTE = 40;

    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** @return list<array{id:int,liste:string,titel:string,tage:int,selbst:int}> Punkte einer Liste in Reihenfolge */
    public static function punkte(string $liste): array {
        $st = self::pdo()->prepare('SELECT * FROM checkpunkte WHERE liste = ? ORDER BY reihenfolge, id');
        $st->execute([$liste]);
        $r = $st->fetchAll();
        foreach ($r as &$p) { $p['id'] = (int)$p['id']; $p['tage'] = (int)$p['tage']; $p['selbst'] = (int)$p['selbst']; }
        return $r;
    }

    public static function punktSpeichern(int $id, array $d): int {
        $liste = (string)($d['liste'] ?? '');
        if (!isset(self::LISTEN[$liste])) throw new InvalidArgumentException('Bitte die Liste wählen.');
        $titel = Personal::zeile($d['titel'] ?? '', 'Punkt', 160);
        $tage = is_string($d['tage'] ?? null) && preg_match('/^-?\d{1,3}$/D', trim($d['tage'])) ? (int)trim($d['tage']) : null;
        if ($tage === null || $tage < -365 || $tage > 365) throw new InvalidArgumentException('Tage: eine Zahl zwischen -365 und 365.');
        $selbst = ($d['selbst'] ?? '') === '1' ? 1 : 0;
        if ($id > 0) {
            $st = self::pdo()->prepare('UPDATE checkpunkte SET titel = ?, tage = ?, selbst = ? WHERE id = ? AND liste = ?');
            $st->execute([$titel, $tage, $selbst, $id, $liste]);
            if ($st->rowCount() === 0) throw new InvalidArgumentException('Diesen Punkt gibt es nicht mehr.');
            return $id;
        }
        if (count(self::punkte($liste)) >= self::MAX_PUNKTE) throw new InvalidArgumentException('Höchstens ' . self::MAX_PUNKTE . ' Punkte je Liste.');
        $st = self::pdo()->prepare('SELECT COALESCE(MAX(reihenfolge), 0) + 1 FROM checkpunkte WHERE liste = ?');
        $st->execute([$liste]);
        self::pdo()->prepare('INSERT INTO checkpunkte (liste, titel, tage, selbst, reihenfolge) VALUES (?, ?, ?, ?, ?)')->execute([$liste, $titel, $tage, $selbst, (int)$st->fetchColumn()]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function punktLoeschen(int $id): void {
        self::pdo()->prepare('DELETE FROM checkpunkte WHERE id = ?')->execute([$id]);
    }

    /** Stichtag der Liste in der Akte: Eintritt bzw. Austritt, '' wenn nicht eingetragen. */
    public static function stichtag(array $m, string $liste): string { return (string)($m[$liste === 'austritt' ? 'austritt' : 'eintritt'] ?? ''); }

    /**
     * Legt die Punkte der Liste als eigene Fristen der Akte an (Datum = Stichtag + Tage). Punkte, die schon als Frist stehen (gleicher Titel,
     * gleiche Gruppe), werden nicht doppelt angelegt; so lässt sich eine ergänzte Liste nachziehen. @return int Zahl der neuen Fristen
     */
    public static function anlegen(array $m, string $liste, array $wer): int {
        if (!isset(self::LISTEN[$liste])) throw new InvalidArgumentException('Unbekannte Liste.');
        $tag = self::stichtag($m, $liste);
        if ($tag === '') throw new InvalidArgumentException($liste === 'austritt' ? 'Zuerst den Austritt (letzten Arbeitstag) in den Stammdaten eintragen.' : 'Zuerst den Eintritt in den Stammdaten eintragen.');
        $punkte = self::punkte($liste);
        if (!$punkte) throw new InvalidArgumentException('Die Liste hat keine Punkte (Einstellungen → Checklisten).');
        $schon = array_column(self::fristen((int)$m['id'], $liste), 'titel');
        $st = self::pdo()->prepare('INSERT INTO fristen (mitarbeiter, titel, datum, login, name, zeit, gruppe, selbst) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $n = 0;
        foreach ($punkte as $p) {
            if (in_array($p['titel'], $schon, true)) continue;
            $st->execute([(int)$m['id'], $p['titel'], date('Y-m-d', strtotime($tag . ' 12:00:00 UTC') + $p['tage'] * 86400), (string)$wer['login'], (string)$wer['name'], time(), $liste, $p['selbst']]);
            $n++;
        }
        if ($n > 0) Personal::merken((int)$m['id'], $wer, 'Checkliste „' . self::LISTEN[$liste] . '“ angelegt (' . $n . ' Punkte)');
        return $n;
    }

    /** @return list<array> alle Fristen der Gruppe (offen und erledigt), nach Datum */
    public static function fristen(int $mitarbeiter, string $liste): array {
        $st = self::pdo()->prepare('SELECT * FROM fristen WHERE mitarbeiter = ? AND gruppe = ? ORDER BY datum, id');
        $st->execute([$mitarbeiter, $liste]);
        $r = $st->fetchAll();
        foreach ($r as &$f) { $f['id'] = (int)$f['id']; $f['erledigt'] = (int)$f['erledigt']; $f['selbst'] = (int)$f['selbst']; }
        return $r;
    }

    /** Stand einer Liste: ['punkte' => Fristen, 'gesamt' => n, 'erledigt' => n, 'offen' => n]; gesamt 0 = nicht angelegt. */
    public static function stand(int $mitarbeiter, string $liste): array {
        $f = self::fristen($mitarbeiter, $liste);
        $erledigt = count(array_filter($f, fn($x) => $x['erledigt'] > 0));
        return ['punkte' => $f, 'gesamt' => count($f), 'erledigt' => $erledigt, 'offen' => count($f) - $erledigt];
    }
}
