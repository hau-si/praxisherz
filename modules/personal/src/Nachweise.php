<?php
declare(strict_types=1);
namespace KienzlePersonal;

use InvalidArgumentException;

/** Fortbildungen, Unterweisungen und Pflichtnachweise: Arten mit Auffrischungs-Intervall und die Einträge je Person. */
final class Nachweise {
    public const BEREICHE = ['fortbildung' => 'Fortbildung', 'unterweisung' => 'Unterweisung', 'nachweis' => 'Pflichtnachweis'];
    /**
     * Arten beim ersten Start: [Name, Bereich, Auffrischung in Monaten (0 = einmalig), für alle Pflicht, Hinweis]. Die Intervalle sind
     * Vorschläge; maßgeblich sind die eigenen Verträge und Vorgaben (frei änderbar unter Einstellungen).
     */
    public const GRUNDAUSSTATTUNG = [
        ['NäPA (Nicht-ärztliche Praxisassistenz)', 'fortbildung', 36, 0, 'Alle 3 Jahre mindestens 16 Stunden (Delegations-Vereinbarung); ab wann die Frist läuft, bitte bei der eigenen KV erfragen.'],
        ['VERAH', 'fortbildung', 0, 0, 'Keine allgemeine Pflicht zur Auffrischung; je nach Hausarztvertrag ein Intervall eintragen.'],
        ['Notfalltraining', 'fortbildung', 12, 1, 'Notfallmanagement im Team.'],
        ['Erste Hilfe (Ersthelfer)', 'fortbildung', 24, 0, 'Fortbildung der Ersthelfer.'],
        ['Hygiene', 'unterweisung', 12, 1, 'Unterweisung nach Hygieneplan.'],
        ['Arbeitsschutz und Brandschutz', 'unterweisung', 12, 1, 'Unterweisung nach Arbeitsschutzgesetz.'],
        ['Biostoffe und Gefahrstoffe', 'unterweisung', 12, 1, 'Unterweisung nach Biostoff- und Gefahrstoffverordnung.'],
        ['Datenschutz und Schweigepflicht', 'unterweisung', 12, 1, 'Unterweisung; die unterschriebene Verpflichtung gehört zu den Dokumenten.'],
        ['Strahlenschutz (Aktualisierung)', 'fortbildung', 60, 0, 'Alle 5 Jahre; nur für Personen mit Kenntnissen oder Fachkunde im Strahlenschutz.'],
        ['Medizinprodukte: Einweisung', 'unterweisung', 0, 0, 'Einweisung in Geräte nach Betreiberverordnung.'],
        ['Masernschutz', 'nachweis', 0, 1, 'Nachweis nach Infektionsschutzgesetz (für ab 1971 Geborene).'],
        ['Hepatitis-B-Impfschutz', 'nachweis', 0, 0, 'Angebot und Ergebnis der arbeitsmedizinischen Vorsorge.'],
        ['Arbeitsmedizinische Vorsorge', 'nachweis', 36, 0, 'Frist nach Vorgabe der Betriebsärztin oder des Betriebsarztes.'],
    ];

    /** Einstellungen: `fortbildung_soll` = Fortbildungsstunden je Person und Kalenderjahr (0 = kein Soll). */
    public const VORGABEN = ['fortbildung_soll' => '0'];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    public static function einstellung(string $name): string { return Speicher::einstellung($name, self::VORGABEN[$name]); }

    /** Soll an Fortbildungsstunden je Jahr speichern (0 bis 1000, 0 = aus). */
    public static function sollSpeichern(mixed $w): void {
        $soll = trim((string)$w) === '' ? 0.0 : Personal::zahl($w, 'Fortbildungsstunden je Jahr', 0, 1000);
        Speicher::einstellen('fortbildung_soll', Personal::komma($soll));
    }

    public static function soll(): float { return (float)str_replace(',', '.', self::einstellung('fortbildung_soll')); }

    /** @return list<array> Arten, nach Bereich und Name; $alle = auch ausgeschaltete */
    public static function arten(bool $alle = false): array {
        $r = self::pdo()->query('SELECT * FROM arten' . ($alle ? '' : ' WHERE aktiv = 1') . ' ORDER BY CASE bereich WHEN \'fortbildung\' THEN 0 WHEN \'unterweisung\' THEN 1 ELSE 2 END, name COLLATE NOCASE')->fetchAll();
        foreach ($r as &$a) { $a['id'] = (int)$a['id']; $a['monate'] = (int)$a['monate']; $a['alle'] = (int)$a['alle']; }
        return $r;
    }

    public static function art(int $id): ?array {
        foreach (self::arten(true) as $a) if ($a['id'] === $id) return $a;
        return null;
    }

    public static function artSpeichern(int $id, array $d): int {
        $bereich = (string)($d['bereich'] ?? '');
        if (!isset(self::BEREICHE[$bereich])) throw new InvalidArgumentException('Bitte den Bereich wählen.');
        $w = [Personal::zeile($d['name'] ?? '', 'Name', 80), $bereich, (int)Personal::zahl($d['monate'] ?? '0', 'Auffrischung in Monaten', 0, 240), ($d['alle'] ?? '') === '1' ? 1 : 0,
            Personal::zeile($d['hinweis'] ?? '', 'Hinweis', 200, true), ($d['aktiv'] ?? '1') === '0' ? 0 : 1];
        if ($id > 0) {
            if (!self::art($id)) throw new InvalidArgumentException('Diese Art gibt es nicht mehr.');
            self::pdo()->prepare('UPDATE arten SET name = ?, bereich = ?, monate = ?, alle = ?, hinweis = ?, aktiv = ? WHERE id = ?')->execute([...$w, $id]);
            return $id;
        }
        self::pdo()->prepare('INSERT INTO arten (name, bereich, monate, alle, hinweis, aktiv) VALUES (?, ?, ?, ?, ?, ?)')->execute($w);
        return (int)self::pdo()->lastInsertId();
    }

    /** Löscht eine Art ohne Einträge; mit Einträgen wird sie nur ausgeschaltet. @return bool true = gelöscht */
    /** Art ein- oder ausschalten (Schalter in der Liste der Einstellungen); ausgeschaltete Arten fehlen beim Eintragen und unter Fristen. */
    public static function einschalten(int $id, bool $an): void {
        if (!self::art($id)) throw new \InvalidArgumentException('Diese Art gibt es nicht.');
        self::pdo()->prepare('UPDATE arten SET aktiv = ? WHERE id = ?')->execute([$an ? 1 : 0, $id]);
    }

    public static function artLoeschen(int $id): bool {
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM nachweise WHERE art = ?');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) { self::pdo()->prepare('UPDATE arten SET aktiv = 0 WHERE id = ?')->execute([$id]); return false; }
        self::pdo()->prepare('DELETE FROM arten WHERE id = ?')->execute([$id]);
        return true;
    }

    /** Datum plus Monate (Monatsende bleibt Monatsende: 31.01. + 1 Monat = 28./29.02.). */
    public static function plusMonate(string $datum, int $monate): string {
        $d = new \DateTimeImmutable($datum);
        $ziel = $d->modify('first day of this month')->modify(($monate < 0 ? '-' : '+') . abs($monate) . ' months');
        return $ziel->format('Y-m-') . sprintf('%02d', min((int)$d->format('d'), (int)$ziel->format('t')));
    }

    /** @return list<array> Einträge einer Person, jüngster zuerst, mit Name und Bereich der Art */
    public static function liste(int $mitarbeiter): array {
        $st = self::pdo()->prepare('SELECT n.*, a.name AS art_name, a.bereich, a.monate FROM nachweise n JOIN arten a ON a.id = n.art WHERE n.mitarbeiter = ? ORDER BY n.datum DESC, n.id DESC');
        $st->execute([$mitarbeiter]);
        return $st->fetchAll();
    }

    /** Ein Eintrag mit Name der Art (`art_name`), oder null. */
    public static function eintrag(int $id): ?array {
        $st = self::pdo()->prepare('SELECT n.*, a.name AS art_name, a.bereich FROM nachweise n JOIN arten a ON a.id = n.art WHERE n.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Trägt eine Teilnahme oder einen Nachweis ein. „Gültig bis“ leer = aus dem Intervall der Art berechnet. */
    /** Prüft die Felder eines Eintrags und liefert die Werte in Spaltenreihenfolge (art, datum, bis, stunden, anbieter, kosten_cent, notiz). */
    private static function werte(array $d): array {
        $art = self::art((int)($d['art'] ?? 0));
        if (!$art) throw new InvalidArgumentException('Bitte die Art wählen.');
        $datum = Personal::datum($d['datum'] ?? '', 'Datum', false);
        $bis = Personal::datum($d['bis'] ?? '', 'Gültig bis');
        if ($bis === '' && $art['monate'] > 0) $bis = self::plusMonate($datum, $art['monate']);
        if ($bis !== '' && $bis < $datum) throw new InvalidArgumentException('„Gültig bis“ liegt vor dem Datum.');
        $stunden = trim((string)($d['stunden'] ?? '')) === '' ? 0.0 : Personal::zahl($d['stunden'], 'Stunden', 0, 2000);
        return [$art['id'], $datum, $bis, $stunden, Personal::zeile($d['anbieter'] ?? '', 'Anbieter', 100, true), Personal::cent($d['kosten'] ?? '', 'Kosten', 2000000), Personal::zeile($d['notiz'] ?? '', 'Notiz', 300, true), $art];
    }

    /** Trägt eine Teilnahme oder einen Nachweis ein. „Gültig bis“ leer = aus dem Intervall der Art berechnet. */
    public static function eintragen(int $mitarbeiter, array $d, array $wer): int {
        if (!Personal::mitarbeiter($mitarbeiter)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        [$artId, $datum, $bis, $stunden, $anbieter, $kosten, $notiz, $art] = self::werte($d);
        self::pdo()->prepare('INSERT INTO nachweise (mitarbeiter, art, datum, bis, stunden, anbieter, kosten_cent, notiz, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$mitarbeiter, $artId, $datum, $bis, $stunden, $anbieter, $kosten, $notiz, (string)$wer['login'], (string)$wer['name'], time()]);
        $neu = (int)self::pdo()->lastInsertId();
        Personal::merken($mitarbeiter, $wer, $art['name'] . ' vom ' . Personal::d($datum) . ' eingetragen');
        return $neu;
    }

    /** Ändert einen Eintrag (Datum, Stunden, Kosten …) an Ort und Stelle; die PDFs bleiben verbunden. @return int Mitarbeiter */
    public static function aendern(int $id, array $d, array $wer): int {
        $alt = self::eintrag($id);
        if (!$alt) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        [$artId, $datum, $bis, $stunden, $anbieter, $kosten, $notiz, $art] = self::werte($d);
        self::pdo()->prepare('UPDATE nachweise SET art = ?, datum = ?, bis = ?, stunden = ?, anbieter = ?, kosten_cent = ?, notiz = ? WHERE id = ?')
            ->execute([$artId, $datum, $bis, $stunden, $anbieter, $kosten, $notiz, $id]);
        Personal::merken((int)$alt['mitarbeiter'], $wer, $alt['art_name'] . ' vom ' . Personal::d((string)$alt['datum']) . ' geändert'
            . ($artId !== (int)$alt['art'] || $datum !== (string)$alt['datum'] ? ' (jetzt ' . $art['name'] . ' vom ' . Personal::d($datum) . ')' : ''));
        return (int)$alt['mitarbeiter'];
    }

    /** Fortbildungsstunden einer Person im Kalenderjahr (nur Bereich Fortbildung). */
    public static function stundenJahr(int $mitarbeiter, int $jahr): float {
        $st = self::pdo()->prepare("SELECT COALESCE(SUM(n.stunden), 0) FROM nachweise n JOIN arten a ON a.id = n.art WHERE n.mitarbeiter = ? AND a.bereich = 'fortbildung' AND n.datum >= ? AND n.datum <= ?");
        $st->execute([$mitarbeiter, $jahr . '-01-01', $jahr . '-12-31']);
        return (float)$st->fetchColumn();
    }

    /** Kosten aller Einträge einer Person im Kalenderjahr in Cent (alle Bereiche). */
    public static function kostenJahr(int $mitarbeiter, int $jahr): int {
        $st = self::pdo()->prepare('SELECT COALESCE(SUM(kosten_cent), 0) FROM nachweise WHERE mitarbeiter = ? AND datum >= ? AND datum <= ?');
        $st->execute([$mitarbeiter, $jahr . '-01-01', $jahr . '-12-31']);
        return (int)$st->fetchColumn();
    }

    /**
     * Genehmigte Fortbildungen aus dem Urlaubsplan, die vorbei sind und zu denen noch kein Eintrag (Bereich Fortbildung) im Zeitraum steht.
     * @return list<array{id:int,von:string,bis:string,stunden:float,notiz:string}> stunden = Soll der Arbeitstage laut Vertrag
     */
    public static function ohneEintrag(array $m, string $heute): array {
        $von = date('Y-m-d', strtotime($heute . ' -12 months'));
        $eintraege = array_filter(self::liste((int)$m['id']), fn($n) => $n['bereich'] === 'fortbildung');
        $out = [];
        foreach (Urlaub::liste((int)$m['id'], $von, $heute, ['genehmigt']) as $a) {
            if ($a['art'] !== 'fortbildung' || (string)$a['bis'] > $heute) continue;
            foreach ($eintraege as $n) if ((string)$n['datum'] >= (string)$a['von'] && (string)$n['datum'] <= (string)$a['bis']) continue 2;
            $min = 0;
            for ($t = (string)$a['von']; $t <= (string)$a['bis']; $t = date('Y-m-d', strtotime($t . ' +1 day'))) $min += Urlaub::soll($m, $t);
            if ((string)$a['halb'] !== '') $min = intdiv($min, 2);
            $out[] = ['id' => (int)$a['id'], 'von' => (string)$a['von'], 'bis' => (string)$a['bis'], 'stunden' => round($min / 60, 2), 'notiz' => (string)$a['notiz']];
        }
        return $out;
    }

    public static function loeschen(int $id, array $wer): int {
        $st = self::pdo()->prepare('SELECT n.mitarbeiter, n.datum, a.name FROM nachweise n JOIN arten a ON a.id = n.art WHERE n.id = ?');
        $st->execute([$id]);
        $n = $st->fetch();
        if (!$n) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        self::pdo()->prepare('DELETE FROM nachweise WHERE id = ?')->execute([$id]);
        Dokumente::loesen($id);   // Zertifikate und Rechnungen bleiben unter „Dokumente“, nur ohne Bezug
        Personal::merken((int)$n['mitarbeiter'], $wer, $n['name'] . ' vom ' . Personal::d((string)$n['datum']) . ' gelöscht');
        return (int)$n['mitarbeiter'];
    }

    /**
     * Stand je Art für eine Person: der jüngste Eintrag jeder Art, dazu Pflicht-Arten ohne Eintrag.
     * @return list<array{art:int,name:string,bereich:string,datum:string,bis:string,fehlt:bool,monate:int}>
     */
    public static function stand(int $mitarbeiter): array {
        $neu = [];
        foreach (self::liste($mitarbeiter) as $n) $neu[(int)$n['art']] ??= $n;   // Liste ist absteigend: erster Treffer = jüngster
        $out = [];
        foreach (self::arten() as $a) {
            $n = $neu[$a['id']] ?? null;
            if (!$n && !$a['alle']) continue;
            $out[] = ['art' => $a['id'], 'name' => $a['name'], 'bereich' => $a['bereich'], 'datum' => $n ? (string)$n['datum'] : '', 'bis' => $n ? (string)$n['bis'] : '', 'fehlt' => !$n, 'monate' => $a['monate']];
        }
        return $out;
    }
}
