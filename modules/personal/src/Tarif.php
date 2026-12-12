<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Tarif (Vorgabe: Gehalts- und Manteltarifvertrag für Medizinische Fachangestellte) und alles, was daraus gerechnet wird:
 * Berufsjahr und Stufe, Monatsgehalt, Stundenlohn, Sonderzahlung, Kosten für die Praxis.
 * Die Tabellen liegen als Fassungen mit „gültig ab“ in der Datenbank und sind unter Einstellungen änderbar.
 */
final class Tarif {
    public const GRUPPEN = 6;
    public const ROEMISCH = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
    /**
     * Mitgelieferte Fassung (Beträge in Cent, Vollzeit). Gehaltstabelle und Ausbildungsvergütung: Gehaltstarifvertrag MFA, gültig ab 01.01.2026.
     * teiler: je Stunde 1/167 des Vollzeitgehalts; sonder: Sonderzahlung in Prozent eines Monatsgehalts im ersten Jahr der
     * Betriebszugehörigkeit und danach, fällig am 1. Dezember, nur nach mindestens sechs vollen Monaten (Manteltarifvertrag ab 01.01.2025).
     * Nicht am Vertragstext geprüft; vor der Nutzung mit dem Tarifvertrag der eigenen Ärztekammer vergleichen.
     */
    public const FASSUNGEN = ['2026-01-01' => [
        'name' => 'Tarifvertrag MFA', 'wochenstunden' => 38.5, 'teiler' => 167, 'stufen' => [1, 5, 9, 13, 17, 21, 25, 29, 33],
        'tabelle' => [
            '1' => [293959, 299256, 304553, 309849, 323588, 328884, 334181, 339476, 344773],
            '2' => [311597, 317211, 322826, 328440, 343003, 348617, 354232, 359845, 365459],
            '3' => [329234, 335167, 341099, 347031, 362419, 368350, 374283, 380213, 386146],
            '4' => [346872, 353122, 359373, 365622, 381834, 388083, 394334, 400582, 406832],
            '5' => [376268, 383048, 389828, 396607, 414193, 420972, 427752, 434529, 441309],
            '6' => [417422, 424944, 432465, 439986, 459495, 467015, 474537, 482056, 489578],
        ],
        'azubi' => [105000, 115000, 125000], 'sonder' => ['erstes' => 50, 'danach' => 70, 'monate' => 6], 'urlaub' => 29, 'urlaub55' => 31,
    ]];
    /** Bereiche: für wen eine Tariftabelle gilt. Jede Fassung gehört zu genau einem Bereich und hat „gültig ab“ und freiwillig „gültig bis“. */
    public const BEREICHE = ['mfa' => 'MFA (Gehaltstarifvertrag MFA)', 'aerzte' => 'Ärztinnen und Ärzte (TV-Ärzte/VKA)'];
    /**
     * Gerüst je Bereich ohne Beträge – Grundlage für den Import einer neuen Tabelle, wenn es im Bereich noch keine Fassung gibt.
     * TV-Ärzte/VKA: Entgeltgruppen I–IV mit eigenen Stufen (stufen_je = Jahr der Tätigkeit, mit dem die Stufe beginnt), 40 Wochenstunden,
     * keine Sonderzahlung. Beträge werden bewusst nicht mitgeliefert (nicht am Vertragstext prüfbar); sie kommen über den Import.
     */
    public const GERUEST = [
        'mfa' => ['name' => 'Tarifvertrag MFA', 'kurz' => 'TG', 'wochenstunden' => 38.5, 'teiler' => 167, 'stufen' => [1, 5, 9, 13, 17, 21, 25, 29, 33], 'gruppen' => 6,
            'azubi' => [0, 0, 0], 'sonder' => ['erstes' => 50, 'danach' => 70, 'monate' => 6], 'urlaub' => 29, 'urlaub55' => 31],
        'aerzte' => ['name' => 'TV-Ärzte/VKA', 'kurz' => 'EG', 'wochenstunden' => 40.0, 'teiler' => 174, 'stufen' => [1, 2, 3, 4, 5, 6], 'gruppen' => 4,
            'stufen_je' => ['1' => [1, 2, 3, 4, 5, 6], '2' => [1, 4, 7, 9, 11, 13], '3' => [1, 4, 7], '4' => [1, 4]],
            'gruppen_namen' => ['1' => 'Ärztin/Arzt', '2' => 'Fachärztin/Facharzt', '3' => 'Oberärztin/Oberarzt', '4' => 'Leitende Oberärztin/Leitender Oberarzt'],
            'azubi' => [0, 0, 0], 'sonder' => ['erstes' => 0, 'danach' => 0, 'monate' => 0], 'urlaub' => 30, 'urlaub55' => 30],
    ];

    /** Einstellungen des Rechners mit Vorgabe: Feiertage auf Werktagen im Jahr, Arbeitgeberanteile pauschal in Prozent (sonst / Minijob). */
    public const VORGABEN = ['feiertage' => '10', 'ag_prozent' => '22', 'ag_minijob' => '31'];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    public static function einstellung(string $name): string { return Speicher::einstellung($name, self::VORGABEN[$name]); }

    public static function einstellungenSpeichern(array $d): void {
        $w = ['feiertage' => (string)(int)Personal::zahl($d['feiertage'] ?? '', 'Feiertage im Jahr', 0, 20), 'ag_prozent' => Personal::komma(Personal::zahl($d['ag_prozent'] ?? '', 'Arbeitgeberanteile', 0, 60)),
            'ag_minijob' => Personal::komma(Personal::zahl($d['ag_minijob'] ?? '', 'Arbeitgeberanteile Minijob', 0, 60))];
        foreach ($w as $k => $v) Speicher::einstellen($k, $v);
    }

    // ---- Fassungen -------------------------------------------------------------------------------------------------------

    /** @return list<array> alle Fassungen, jüngste zuerst: id, ab und die geprüften Daten */
    public static function fassungen(?string $bereich = null): array {
        $out = [];
        foreach (self::pdo()->query('SELECT id, bereich, ab, bis, daten FROM tarife ORDER BY bereich DESC, ab DESC')->fetchAll() as $z) {
            $d = json_decode((string)$z['daten'], true);
            if (is_array($d) && ($bereich === null || $z['bereich'] === $bereich)) $out[] = ['id' => (int)$z['id'], 'bereich' => (string)$z['bereich'], 'ab' => (string)$z['ab'], 'bis' => (string)$z['bis']] + $d;
        }
        return $out;
    }

    /** Gibt es im Bereich eine Fassung? (Ohne Fassung lässt sich der Tarif im Vertrag nicht wählen.) */
    public static function vorhanden(string $bereich): bool { return (bool)self::fassungen($bereich); }

    /**
     * Die am Stichtag gültige Fassung des Bereichs (gibt es keine so alte, die älteste). Ist ihr „gültig bis“ überschritten und gibt es keine
     * neuere, gilt sie weiter; „abgelaufen“ ist dann true (Hinweis: neue Tabelle importieren).
     */
    public static function gueltig(?string $tag = null, string $bereich = 'mfa'): array {
        $tag ??= date('Y-m-d');
        $alle = self::fassungen($bereich);
        if (!$alle) throw new \RuntimeException($bereich === 'mfa' ? 'Es ist kein Tarif hinterlegt.' : 'Für ' . (self::BEREICHE[$bereich] ?? 'diesen Bereich') . ' ist noch keine Tariftabelle hinterlegt (Einstellungen → Tarif).');
        $f = $alle[count($alle) - 1];
        foreach ($alle as $x) if ($x['ab'] <= $tag) { $f = $x; break; }
        return $f + ['abgelaufen' => $f['bis'] !== '' && $f['bis'] < $tag];
    }

    /** Die Tabelle, nach der eine Person heute gerechnet wird – mit den Stufen ihrer Gruppe; ohne Tarifvertrag im Vertragsstand der MFA-Tarif. */
    public static function fuerPerson(int $mitarbeiter, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $v = Personal::vertrag($mitarbeiter, $tag);
        if ($v && $v['modus'] === 'tarif' && isset(self::BEREICHE[(string)($v['tarif'] ?? '')]) && self::vorhanden((string)$v['tarif'])) return self::fuerGruppe(self::gueltig($tag, (string)$v['tarif']), (int)$v['gruppe']);
        return self::gueltig($tag);
    }

    /** Zahl der Gruppen einer Fassung. */
    public static function gruppen(array $t): int { return count($t['tabelle']); }

    /** Kurzname einer Gruppe: „TG IV“ (MFA) bzw. „EG II“ (Ärzte); $lang hängt die Bezeichnung an („EG II Fachärztin/Facharzt“). */
    public static function gruppeText(array $t, int $g, bool $lang = false): string {
        $name = (string)($t['gruppen_namen'][(string)$g] ?? '');
        return (string)($t['kurz'] ?? 'TG') . ' ' . (self::ROEMISCH[$g] ?? (string)$g) . ($lang && $name !== '' ? ' ' . $name : '');
    }

    /** Die Fassung mit den Stufen einer Gruppe in „stufen“ (TV-Ärzte: jede Entgeltgruppe hat eigene Stufen). */
    public static function fuerGruppe(array $t, int $g): array {
        if (isset($t['stufen_je'][(string)$g])) $t['stufen'] = $t['stufen_je'][(string)$g];
        return $t;
    }

    /** Prüft eine Fassung aus dem Formular (Beträge als Text „2.939,59“) und liefert die Daten zum Speichern. */
    public static function pruefen(array $d, string $bereich = 'mfa'): array {
        if (!isset(self::BEREICHE[$bereich])) throw new InvalidArgumentException('Diesen Bereich gibt es nicht.');
        if (isset(self::GERUEST[$bereich]['stufen_je'])) return self::pruefenJe($d, $bereich);
        $stufen = array_map('intval', array_values(array_filter(array_map('trim', explode(',', is_string($d['stufen'] ?? null) ? $d['stufen'] : '')), fn($s) => $s !== '')));
        if (!$stufen || $stufen[0] !== 1 || count($stufen) > 15) throw new InvalidArgumentException('Stufen: bitte die ersten Berufsjahre der Stufen mit Komma getrennt eintragen, beginnend mit 1 (z. B. 1, 5, 9).');
        for ($i = 1; $i < count($stufen); $i++) if ($stufen[$i] <= $stufen[$i - 1] || $stufen[$i] > 60) throw new InvalidArgumentException('Stufen: die Berufsjahre müssen aufsteigen.');
        $tab = [];
        for ($g = 1; $g <= self::GRUPPEN; $g++) {
            $zeile = [];
            foreach ($stufen as $i => $_) {
                $c = Personal::cent($d['t'][$g][$i] ?? '', 'Gehalt Gruppe ' . self::ROEMISCH[$g], 2000000);
                if ($c <= 0) throw new InvalidArgumentException('In der Tabelle fehlt ein Betrag (Gruppe ' . self::ROEMISCH[$g] . ', Stufe ' . ($i + 1) . ').');
                $zeile[] = $c;
            }
            $tab[(string)$g] = $zeile;
        }
        $azubi = [];
        for ($j = 0; $j < 3; $j++) $azubi[] = Personal::cent($d['azubi'][$j] ?? '', 'Ausbildungsvergütung', 500000);
        return ['kurz' => self::GERUEST[$bereich]['kurz'], 'name' => Personal::zeile($d['name'] ?? '', 'Name des Tarifs', 60), 'wochenstunden' => Personal::zahl($d['wochenstunden'] ?? '', 'Wochenstunden Vollzeit', 20, 48),
            'teiler' => (int)Personal::zahl($d['teiler'] ?? '', 'Stunden je Monat (Teiler)', 80, 220), 'stufen' => $stufen, 'tabelle' => $tab, 'azubi' => $azubi,
            'sonder' => ['erstes' => (int)Personal::zahl($d['sonder_erstes'] ?? '', 'Sonderzahlung im ersten Jahr', 0, 200), 'danach' => (int)Personal::zahl($d['sonder_danach'] ?? '', 'Sonderzahlung danach', 0, 200),
                'monate' => (int)Personal::zahl($d['sonder_monate'] ?? '', 'Wartezeit in Monaten', 0, 12)],
            'urlaub' => (int)Personal::zahl($d['urlaub'] ?? '', 'Urlaubstage', 20, 45), 'urlaub55' => (int)Personal::zahl($d['urlaub55'] ?? '', 'Urlaubstage ab 55', 20, 45)];
    }

    /** Fassung mit eigenen Stufen je Gruppe (TV-Ärzte/VKA): die Stufen stehen im Gerüst fest, aus dem Formular kommen nur Beträge und Eckwerte. */
    private static function pruefenJe(array $d, string $bereich): array {
        $g0 = self::GERUEST[$bereich];
        $tab = [];
        foreach ($g0['stufen_je'] as $g => $stufen) {
            $zeile = [];
            foreach ($stufen as $i => $_) {
                $c = Personal::cent($d['t'][$g][$i] ?? '', 'Entgelt Gruppe ' . self::ROEMISCH[(int)$g], 5000000);
                if ($c <= 0) throw new InvalidArgumentException('In der Tabelle fehlt ein Betrag (Gruppe ' . self::ROEMISCH[(int)$g] . ', Stufe ' . ($i + 1) . ').');
                $zeile[] = $c;
            }
            $tab[(string)$g] = $zeile;
        }
        return ['kurz' => $g0['kurz'], 'name' => Personal::zeile($d['name'] ?? '', 'Name des Tarifs', 60), 'wochenstunden' => Personal::zahl($d['wochenstunden'] ?? '', 'Wochenstunden Vollzeit', 20, 48),
            'teiler' => (int)Personal::zahl($d['teiler'] ?? '', 'Stunden je Monat (Teiler)', 80, 220), 'stufen' => $g0['stufen'], 'stufen_je' => $g0['stufen_je'], 'gruppen_namen' => $g0['gruppen_namen'],
            'tabelle' => $tab, 'azubi' => [0, 0, 0],
            'sonder' => ['erstes' => (int)Personal::zahl($d['sonder_erstes'] ?? '0', 'Sonderzahlung im ersten Jahr', 0, 200), 'danach' => (int)Personal::zahl($d['sonder_danach'] ?? '0', 'Sonderzahlung danach', 0, 200),
                'monate' => (int)Personal::zahl($d['sonder_monate'] ?? '0', 'Wartezeit in Monaten', 0, 12)],
            'urlaub' => (int)Personal::zahl($d['urlaub'] ?? '', 'Urlaubstage', 20, 45), 'urlaub55' => (int)Personal::zahl($d['urlaub55'] ?? '', 'Urlaubstage ab 55', 20, 45)];
    }

    /** „Gültig bis“ aus dem Formular: leer = offen (gilt, bis die nächste Fassung beginnt). */
    private static function bis(mixed $bis, string $ab): string {
        if (!is_string($bis) || trim($bis) === '') return '';
        $bis = Personal::datum($bis, 'Gültig bis', false);
        if ($bis < $ab) throw new InvalidArgumentException('„Gültig bis“ liegt vor „Gültig ab“.');
        return $bis;
    }

    /** Speichert eine Fassung zum Bereich und Datum (eine schon vorhandene mit gleichem Bereich und Datum wird ersetzt). */
    public static function speichern(mixed $ab, array $d, string $bereich = 'mfa', mixed $bis = ''): void {
        $ab = Personal::datum($ab, 'Gültig ab', false);
        self::schreiben($bereich, $ab, self::bis($bis, $ab), self::pruefen($d, $bereich));
    }

    private static function schreiben(string $bereich, string $ab, string $bis, array $daten): void {
        self::pdo()->prepare('INSERT INTO tarife (bereich, ab, bis, daten, zeit) VALUES (?, ?, ?, ?, ?) ON CONFLICT(bereich, ab) DO UPDATE SET bis = excluded.bis, daten = excluded.daten, zeit = excluded.zeit')
            ->execute([$bereich, $ab, $bis, json_encode($daten, JSON_UNESCAPED_UNICODE), time()]);
    }

    public static function loeschen(int $id): void {
        $st = self::pdo()->prepare('SELECT bereich FROM tarife WHERE id = ?');
        $st->execute([$id]);
        $bereich = $st->fetchColumn();
        if ($bereich === false) return;
        $n = self::pdo()->prepare('SELECT COUNT(*) FROM tarife WHERE bereich = ?');
        $n->execute([$bereich]);
        if ($bereich === 'mfa' && (int)$n->fetchColumn() <= 1) throw new InvalidArgumentException('Die letzte Fassung lässt sich nicht löschen.');
        if ($bereich !== 'mfa' && (int)$n->fetchColumn() <= 1) {
            $v = self::pdo()->prepare('SELECT COUNT(*) FROM vertraege WHERE tarif = ? AND modus = \'tarif\'');
            $v->execute([$bereich]);
            if ((int)$v->fetchColumn() > 0) throw new InvalidArgumentException('Nach dieser Tabelle werden noch Verträge gerechnet. Bitte zuerst eine neue Fassung importieren.');
        }
        self::pdo()->prepare('DELETE FROM tarife WHERE id = ?')->execute([$id]);
    }

    // ---- Import: Tabelle aus dem Tarifvertrag einfügen -------------------------------------------------------------------------

    /**
     * Liest die Gehaltstabelle aus eingefügtem Text (aus dem PDF des Tarifvertrags kopiert): je Zeile die Beträge in der Form „2.939,59“.
     * Erkannt wird die Lage von selbst: eine Zeile je Gruppe oder – wie im Gehaltstarifvertrag MFA – eine Zeile je Stufe mit einer Spalte je Gruppe.
     * @return array<string,list<int>> Gruppe → Beträge in Cent je Stufe
     */
    public static function tabelleLesen(string $text, string $bereich): array {
        if (!isset(self::GERUEST[$bereich])) throw new InvalidArgumentException('Diesen Bereich gibt es nicht.');
        if (strlen($text) > 20000) throw new InvalidArgumentException('Der eingefügte Text ist zu lang. Bitte nur die Gehaltstabelle einfügen.');
        $g0 = self::GERUEST[$bereich];
        $je = [];
        for ($g = 1; $g <= $g0['gruppen']; $g++) $je[(string)$g] = count($g0['stufen_je'][(string)$g] ?? $g0['stufen']);
        $zeilen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $z) {
            if (!preg_match_all('/(?<![\d.,])\d{1,2}(?:[.\x{00A0}\x{202F} ]?\d{3}),\d{2}(?!\d)/u', $z, $m)) continue;
            $werte = array_map(fn($b) => (int)preg_replace('/\D/u', '', $b), $m[0]);
            if (count($werte) >= 2) $zeilen[] = $werte;
        }
        if (!$zeilen) throw new InvalidArgumentException('Im eingefügten Text wurden keine Beträge gefunden. Erwartet werden Zeilen mit Beträgen wie 2.939,59.');
        $form = array_map('count', $zeilen);
        if ($form === array_values($je)) return array_combine(array_keys($je), $zeilen);
        // Zeilen = Stufen, Spalten = Gruppen (nur bei gleichen Stufen für alle Gruppen)
        $stufen = count($g0['stufen']);
        if (!isset($g0['stufen_je']) && $form === array_fill(0, $stufen, $g0['gruppen'])) {
            $out = [];
            for ($g = 1; $g <= $g0['gruppen']; $g++) $out[(string)$g] = array_column($zeilen, $g - 1);
            return $out;
        }
        throw new InvalidArgumentException('Die Tabelle passt nicht zum Aufbau von ' . $g0['name'] . ': gefunden ' . count($zeilen) . ' Zeilen mit ' . implode(', ', $form) . ' Beträgen, erwartet '
            . (isset($g0['stufen_je']) ? count($je) . ' Zeilen (Gruppen) mit ' . implode(', ', $je) . ' Beträgen' : $g0['gruppen'] . ' Zeilen mit je ' . $stufen . ' Beträgen oder ' . $stufen . ' Zeilen mit je ' . $g0['gruppen'] . ' Beträgen')
            . '. Bitte nur die Zeilen der Gehaltstabelle einfügen.');
    }

    /**
     * Import vorbereiten: prüft Bereich, Zeitraum und Tabelle und legt das Ergebnis zur Ansicht bereit (noch nichts gespeichert).
     * Eckwerte (Wochenstunden, Sonderzahlung, Urlaub, Ausbildungsvergütung) kommen aus der jüngsten Fassung des Bereichs, sonst aus dem Gerüst.
     */
    public static function importVorbereiten(array $d): array {
        $bereich = is_string($d['bereich'] ?? null) && isset(self::BEREICHE[$d['bereich']]) ? $d['bereich'] : throw new InvalidArgumentException('Bitte wählen, für wen die Tabelle gilt.');
        $ab = Personal::datum($d['ab'] ?? '', 'Gültig ab', false);
        $bis = self::bis($d['bis'] ?? '', $ab);
        $tab = self::tabelleLesen(is_string($d['text'] ?? null) ? $d['text'] : '', $bereich);
        $alt = self::fassungen($bereich)[0] ?? null;
        $g0 = self::GERUEST[$bereich];
        $daten = ['kurz' => $g0['kurz'], 'name' => $alt['name'] ?? $g0['name'], 'wochenstunden' => $alt['wochenstunden'] ?? $g0['wochenstunden'], 'teiler' => $alt['teiler'] ?? $g0['teiler'],
            'stufen' => $alt['stufen'] ?? $g0['stufen']] + (isset($g0['stufen_je']) ? ['stufen_je' => $g0['stufen_je'], 'gruppen_namen' => $g0['gruppen_namen']] : [])
            + ['tabelle' => $tab, 'azubi' => $alt['azubi'] ?? $g0['azubi'], 'sonder' => $alt['sonder'] ?? $g0['sonder'], 'urlaub' => $alt['urlaub'] ?? $g0['urlaub'], 'urlaub55' => $alt['urlaub55'] ?? $g0['urlaub55']];
        if (!isset($g0['stufen_je']) && count($daten['stufen']) !== count($tab['1'])) $daten['stufen'] = $g0['stufen'];
        $paket = ['bereich' => $bereich, 'ab' => $ab, 'bis' => $bis, 'daten' => $daten, 'zeit' => time()];
        Speicher::einstellen('tarif_import', (string)json_encode($paket, JSON_UNESCAPED_UNICODE));
        return $paket;
    }

    /** Der vorbereitete Import (höchstens eine Stunde alt) oder null. */
    public static function importOffen(): ?array {
        $p = json_decode(Speicher::einstellung('tarif_import', ''), true);
        return is_array($p) && isset(self::BEREICHE[$p['bereich'] ?? '']) && is_array($p['daten'] ?? null) && (int)($p['zeit'] ?? 0) > time() - 3600 ? $p : null;
    }

    public static function importVerwerfen(): void { Speicher::einstellen('tarif_import', ''); }

    /** Den vorbereiteten Import als Fassung speichern. Eine offene frühere Fassung des Bereichs endet am Tag davor. */
    public static function importUebernehmen(): array {
        $p = self::importOffen() ?? throw new InvalidArgumentException('Es liegt kein Import bereit. Bitte die Tabelle erneut einfügen.');
        $vor = self::pdo()->prepare('UPDATE tarife SET bis = ? WHERE bereich = ? AND ab < ? AND (bis = \'\' OR bis >= ?)');
        $vor->execute([Zeiten::plus($p['ab'], -1), $p['bereich'], $p['ab'], $p['ab']]);
        self::schreiben($p['bereich'], (string)$p['ab'], (string)$p['bis'], $p['daten']);
        self::importVerwerfen();
        return $p;
    }

    // ---- Berufsjahr und Stufe --------------------------------------------------------------------------------------------

    /** Volle Jahre zwischen zwei Daten. */
    public static function jahre(string $von, string $bis): int {
        if ($von === '' || $bis < $von) return -1;
        return (int)(new \DateTimeImmutable($von))->diff(new \DateTimeImmutable($bis))->y;
    }

    /** Laufendes Berufsjahr am Stichtag (1 = erstes); 0, wenn der Beginn fehlt oder noch nicht erreicht ist. */
    public static function berufsjahr(string $ab, string $tag): int { return self::jahre($ab, $tag) + 1; }

    /** Index der Stufe zum Berufsjahr. */
    public static function stufe(array $t, int $berufsjahr): int {
        $i = 0;
        foreach ($t['stufen'] as $n => $ab) if ($berufsjahr >= $ab) $i = $n;
        return $i;
    }

    public static function stufeText(array $t, int $i): string {
        $ab = $t['stufen'][$i];
        if (!isset($t['stufen'][$i + 1])) return 'ab ' . $ab . '. Berufsjahr';
        $bis = $t['stufen'][$i + 1] - 1;
        return ($bis > $ab ? $ab . '.–' . $bis : (string)$ab) . '. Berufsjahr';
    }

    /** Beginn der Berufsjahre, wenn jemand seit einem Datum in der Stufe ist (Index wie in „stufen“): das Datum minus die Berufsjahre vor dieser Stufe. */
    public static function beginnAusStufe(array $t, int $stufe, string $seit): string {
        if (!isset($t['stufen'][$stufe])) throw new \InvalidArgumentException('Diese Stufe gibt es nicht.');
        return self::plusJahre($seit, 1 - (int)$t['stufen'][$stufe]);
    }

    /** Gesetzlicher Mindestlohn in Cent je Stunde ab dem Datum (Mindestlohngesetz; neue Stufen hier ergänzen). */
    public const MINDESTLOHN = ['2025-01-01' => 1282, '2026-01-01' => 1390, '2027-01-01' => 1460];

    public static function mindestlohn(string $tag): int {
        $c = 0;
        foreach (self::MINDESTLOHN as $ab => $cent) if ($ab <= $tag) $c = $cent;
        return $c;
    }

    private static function plusJahre(string $datum, int $jahre): string { return Nachweise::plusMonate($datum, $jahre * 12); }

    /**
     * Gehalt nach dem Vertragsstand am Stichtag.
     * @return array{modus:string,gruppe:int,berufsjahr:int,stufe:int,stufe_text:string,voll_cent:int,tarif_cent:int,zulage_cent:int,monat_cent:int,stunden:float,anteil:float,stunde_cent:int,tarif:array}
     */
    public static function gehalt(array $m, array $v, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $bereich = $v['modus'] === 'tarif' && isset(self::BEREICHE[(string)($v['tarif'] ?? '')]) ? (string)$v['tarif'] : 'mfa';
        $t = self::fuerGruppe(self::gueltig($tag, $bereich), (int)$v['gruppe']);
        $stunden = (float)$v['stunden'];
        $anteil = min(1.0, $stunden / (float)$t['wochenstunden']);
        $o = ['modus' => (string)$v['modus'], 'gruppe' => (int)$v['gruppe'], 'berufsjahr' => 0, 'stufe' => 0, 'stufe_text' => '', 'voll_cent' => 0, 'tarif_cent' => 0, 'zulage_cent' => (int)$v['zulage_cent'],
            'stunden' => $stunden, 'anteil' => $stunden / (float)$t['wochenstunden'], 'tarif' => $t];
        if ($o['modus'] === 'tarif') {
            $o['berufsjahr'] = max(1, self::berufsjahr((string)$m['berufsjahre_ab'], $tag));
            $o['stufe'] = self::stufe($t, $o['berufsjahr']);
            $o['stufe_text'] = self::stufeText($t, $o['stufe']);
            $o['voll_cent'] = (int)($t['tabelle'][(string)$o['gruppe']][$o['stufe']] ?? 0);
            $o['tarif_cent'] = (int)round($o['voll_cent'] * $stunden / (float)$t['wochenstunden']);
        } elseif ($o['modus'] === 'azubi') {
            $o['berufsjahr'] = min(3, max(1, self::jahre((string)$m['eintritt'], $tag) + 1));
            $o['stufe_text'] = $o['berufsjahr'] . '. Ausbildungsjahr';
            $o['voll_cent'] = (int)$t['azubi'][$o['berufsjahr'] - 1];
            $o['tarif_cent'] = (int)round($o['voll_cent'] * $anteil);
        } elseif ($o['modus'] === 'stunde') {
            // Stundenlohn: Bezahlt werden die gearbeiteten Stunden (Export fürs Lohnbüro). Der Monatsbetrag hier ist eine Schätzung aus den vereinbarten Wochenstunden.
            $o['tarif_cent'] = (int)round((int)($v['lohn_cent'] ?? 0) * $t['teiler'] * $stunden / (float)$t['wochenstunden']);
        } elseif ($o['modus'] === 'ohne') {
            $o['zulage_cent'] = 0;                                                       // ohne Gehalt: alle Beträge 0, Stunden bleiben
        } else {
            $o['tarif_cent'] = (int)$v['gehalt_cent'];
        }
        $o['monat_cent'] = $o['tarif_cent'] + $o['zulage_cent'];
        // Bezahlte Stunden im Monat: Teiler des Tarifs (167 bei 38,5 Wochenstunden), anteilig nach den vereinbarten Wochenstunden.
        $o['stunde_cent'] = (int)round($o['monat_cent'] / ($t['teiler'] * $stunden / (float)$t['wochenstunden']));
        return $o;
    }

    /** Nächste Stufe (Tarif) bzw. nächstes Ausbildungsjahr nach dem Stichtag: ['datum','titel','mehr_cent'] oder null. */
    public static function naechsteStufe(array $m, array $v, ?string $tag = null): ?array {
        $tag ??= date('Y-m-d');
        $jetzt = self::gehalt($m, $v, $tag);
        if ($v['modus'] === 'tarif' && $m['berufsjahre_ab'] !== '') {
            $t = $jetzt['tarif'];
            $n = $t['stufen'][$jetzt['stufe'] + 1] ?? null;
            if ($n === null) return null;
            $datum = self::plusJahre((string)$m['berufsjahre_ab'], $n - 1);
            $titel = 'Nächste Stufe: ' . self::stufeText($t, $jetzt['stufe'] + 1);
        } elseif ($v['modus'] === 'azubi' && $m['eintritt'] !== '' && $jetzt['berufsjahr'] < 3) {
            $datum = self::plusJahre((string)$m['eintritt'], $jetzt['berufsjahr']);
            $titel = ($jetzt['berufsjahr'] + 1) . '. Ausbildungsjahr beginnt';
        } else return null;
        if ($datum <= $tag) return null;
        return ['datum' => $datum, 'titel' => $titel, 'mehr_cent' => max(0, self::gehalt($m, $v, $datum)['monat_cent'] - $jetzt['monat_cent'])];
    }

    /**
     * Sonderzahlung („Weihnachtsgeld“) für ein Kalenderjahr nach dem Vertragsstand am 1. Dezember.
     * Tarif: Prozentsatz nach Betriebszugehörigkeit vom Durchschnitt der Monatsgehälter des Jahres, je Monat der Beschäftigung ein Zwölftel,
     * nur wenn das Arbeitsverhältnis am 1. Dezember besteht und die Wartezeit erfüllt ist. Elternzeit und andere Ruhenszeiten kennt der Rechner nicht.
     * @return array{cent:int,prozent:int,monate:int,basis_cent:int,grund:string}
     */
    public static function sonderzahlung(array $m, int $jahr): array {
        $stichtag = sprintf('%04d-12-01', $jahr);
        $leer = ['cent' => 0, 'prozent' => 0, 'monate' => 0, 'basis_cent' => 0, 'grund' => ''];
        $v = Personal::vertrag((int)$m['id'], $stichtag);
        if (!$v) return ['grund' => 'Am 1. Dezember gibt es keinen Vertragsstand.'] + $leer;
        if ($v['modus'] === 'ohne') return ['grund' => 'Stand ohne Gehalt.'] + $leer;
        if ($v['sonder'] === 'keine') return ['grund' => 'Laut Vertrag keine Sonderzahlung.'] + $leer;
        if (($m['eintritt'] !== '' && $m['eintritt'] > $stichtag) || ($m['austritt'] !== '' && $m['austritt'] < $stichtag)) return ['grund' => 'Am 1. Dezember nicht beschäftigt.'] + $leer;
        if ($v['sonder'] === 'betrag') return ['cent' => (int)$v['sonder_cent'], 'grund' => 'Fester Betrag laut Vertrag.'] + $leer;
        $t = self::gueltig($stichtag, $v['modus'] === 'tarif' && isset(self::BEREICHE[(string)($v['tarif'] ?? '')]) ? (string)$v['tarif'] : 'mfa');
        $s = $t['sonder'];
        // Volle Kalendermonate der Beschäftigung bis zum Stichtag (Wartezeit) und Monate im Jahr (Zwölftel)
        $summe = 0;
        $monate = 0;
        for ($mo = 1; $mo <= 12; $mo++) {
            $erster = sprintf('%04d-%02d-01', $jahr, $mo);
            $letzter = date('Y-m-t', strtotime($erster . ' 12:00:00 UTC'));
            if (($m['eintritt'] !== '' && $m['eintritt'] > $erster) || ($m['austritt'] !== '' && $m['austritt'] < $letzter)) continue;
            $vm = Personal::vertrag((int)$m['id'], $erster);
            if (!$vm) continue;
            $summe += self::gehalt($m, $vm, $erster)['monat_cent'];
            $monate++;
        }
        if ($monate === 0) return ['grund' => 'In diesem Jahr kein voller Monat mit Vertragsstand.'] + $leer;
        if ($m['eintritt'] !== '' && Nachweise::plusMonate((string)$m['eintritt'], (int)$s['monate']) > $stichtag) return ['grund' => 'Wartezeit von ' . (int)$s['monate'] . ' Monaten am 1. Dezember noch nicht erfüllt.'] + $leer;
        $erstesJahr = $m['eintritt'] !== '' && self::plusJahre((string)$m['eintritt'], 1) > $stichtag;
        $prozent = (int)($erstesJahr ? $s['erstes'] : $s['danach']);
        $basis = (int)round($summe / $monate);
        return ['cent' => (int)round($basis * $prozent / 100 * $monate / 12), 'prozent' => $prozent, 'monate' => $monate, 'basis_cent' => $basis,
            'grund' => $prozent . ' % von ' . Personal::euro($basis) . ($monate < 12 ? ', ' . $monate . ' von 12 Monaten' : '') . ($erstesJahr ? ' (erstes Jahr in der Praxis)' : '')];
    }

    /**
     * Rechner zum Vertragsstand: Stundenlöhne und Kosten für die Praxis.
     * stunde = Gehalt je bezahlter Stunde; ohne_urlaub = je Arbeitsstunde ohne Urlaub; anwesend = je anwesender Stunde ohne Urlaub und Feiertage,
     * mit Sonderzahlung; kosten = wie anwesend, zusätzlich mit den pauschalen Arbeitgeberanteilen.
     */
    public static function rechner(array $m, array $v, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $l = self::gehalt($m, $v, $tag);
        $t = $l['tarif'];
        $jahr = (int)substr($tag, 0, 4);
        $sonder = self::sonderzahlung($m, $jahr);
        $stunden = (float)$v['stunden'];
        $tage = max(1, (int)$v['tage']);
        $bezahlt = $t['teiler'] * 12 * $stunden / (float)$t['wochenstunden'];          // bezahlte Stunden im Jahr
        $urlaubStd = Urlaub::jahresurlaub($m, $v, $jahr)['tage'] * $stunden / $tage;
        // Feiertage auf Montag bis Freitag: aus Praxis → Öffnungszeiten, wenn die Liste das Jahr abdeckt; sonst die Zahl aus den Einstellungen.
        $feiertage = Urlaub::feiertageWerktags($jahr) ?? (int)self::einstellung('feiertage');
        $feiertagStd = $feiertage * $stunden / 5;                                        // Feiertage treffen Teilzeit anteilig
        $jahrCent = $l['monat_cent'] * 12;
        $ag = (float)str_replace(',', '.', self::einstellung((int)$v['minijob'] === 1 ? 'ag_minijob' : 'ag_prozent'));
        $anwesend = max(1.0, $bezahlt - $urlaubStd - $feiertagStd);
        $kostenJahr = (int)round(($jahrCent + $sonder['cent']) * (1 + $ag / 100));
        // Fiktiver Stundenlohn mit den eingetragenen Krankheitstagen der letzten zwölf Monate (nur Arbeitstage)
        $krankTage = isset($m['id']) ? Urlaub::krankTage($m, Zeiten::plus($tag, -364), $tag) : 0.0;
        $mitKrank = max(1.0, $anwesend - $krankTage * $stunden / $tage);
        return ['krank_tage' => $krankTage, 'krank_cent' => (int)round(($jahrCent + $sonder['cent']) / $mitKrank), 'krank_kosten_cent' => (int)round($kostenJahr / $mitKrank),
            'gehalt' => $l, 'sonder' => $sonder, 'jahr' => $jahr, 'feiertage' => $feiertage, 'ag_prozent' => $ag,
            'stunde_cent' => (int)round($jahrCent / $bezahlt), 'ohne_urlaub_cent' => (int)round($jahrCent / max(1.0, $bezahlt - $urlaubStd)),
            'anwesend_cent' => (int)round(($jahrCent + $sonder['cent']) / $anwesend), 'kosten_stunde_cent' => (int)round($kostenJahr / $anwesend),
            'jahr_cent' => $jahrCent + $sonder['cent'], 'kosten_monat_cent' => (int)round($l['monat_cent'] * (1 + $ag / 100)), 'kosten_jahr_cent' => $kostenJahr,
            'bezahlt_std' => $bezahlt, 'anwesend_std' => $anwesend];
    }
}
