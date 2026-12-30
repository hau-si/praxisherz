<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Gefährdungsbeurteilung: je Arbeitsbereich oder Tätigkeit die Gefährdungen mit Risiko, dazu was schon getan ist und Maßnahmen mit Frist.
 * Maßnahmen stehen in derselben Tabelle wie die der Befragung und des Fehlerbuchs, mit eintrag = −Nummer des Punkts.
 * Beurteilungen zu einer bestimmten Person (z. B. Mutterschutz) sieht nur, wer das Recht „leitung“ hat; ihr Text liegt verschlüsselt in der Datenbank.
 * Jede Änderung hebt die Freigabe auf. Mitgeliefert sind nur Stichworte zum Auswählen, keine Beurteilung.
 */
final class Gefaehrdung {
    use Helfer;

    private const FORMULAR = ['gefaehrdung', 'risiko', 'getan'];

    public const RISIKO = [1 => ['gering', 'ok'], 2 => ['mittel', 'warn'], 3 => ['hoch', 'err']];
    public const MAX_PUNKTE = 60;
    public const MAX_TEXT = 1000;
    /** Vorschläge für die Felder, in eigenen Worten und bewusst kurz. */
    public const BEREICHE = ['Empfang und Bildschirmarbeit', 'Labor und Blutabnahme', 'Behandlungszimmer', 'Aufbereitung und Reinigung', 'Hausbesuche und Wege', 'Umgang mit Gefahrstoffen', 'Infektionsschutz', 'Psychische Belastung', 'Brandschutz und Notfall'];
    public const GEFAHREN = ['Stich oder Schnitt an benutzten Instrumenten', 'Kontakt mit Blut oder Sekreten', 'Ansteckung über die Luft', 'Reizung der Haut durch Desinfektion und Handschuhe', 'Verätzung durch Reinigungsmittel', 'Stolpern, Rutschen, Stürzen', 'Heben und Stützen von Patienten',
        'Langes Sitzen am Bildschirm', 'Zeitdruck und Unterbrechungen', 'Bedrohung oder Gewalt', 'Alleinarbeit', 'Strom und defekte Geräte', 'Unfall auf dem Weg zum Hausbesuch'];

    /** Verschlüsseln und Entschlüsseln; in Tests ersetzt, sonst der Schlüssel des Moduls. */
    public static ?\Closure $zu = null;
    public static ?\Closure $auf = null;

    private static function zu(string $t): string { return self::$zu ? (self::$zu)($t) : qm_modul()->verschluesseln($t, 'gefaehrdung'); }
    private static function auf(string $t): string { try { return self::$auf ? (self::$auf)($t) : qm_modul()->entschluesseln($t, 'gefaehrdung'); } catch (\RuntimeException) { return '(nicht lesbar)'; } }

    /** Darf die Person diese Beurteilung bearbeiten? */
    public static function darf(array $g, array $r): bool { return (int)$g['person'] === 1 ? !empty($r['leitung']) : !empty($r['gefaehrdung']); }
    public static function darfFreigeben(array $g, array $r): bool { return (int)$g['person'] === 1 ? !empty($r['leitung']) : !empty($r['vidieren']); }
    /** Was einmal freigegeben war, sehen alle, auch während einer Änderung (die Seite nennt den Stand); nie Freigegebenes nur, wer es bearbeitet oder freigibt, Personenbezogenes nur die Leitung. */
    public static function sichtbar(array $g, array $r): bool { return self::darf($g, $r) || self::darfFreigeben($g, $r) || ((int)$g['person'] === 0 && (int)$g['frei_am'] > 0); }

    private static function lesbar(array $g): array { if ((int)$g['person'] === 1) $g['titel'] = self::auf($g['titel']); return $g; }

    public static function eine(int $id): ?array { $g = self::tun('SELECT * FROM gefaehrdungen WHERE id = ?', [$id])->fetch(); return $g ? self::lesbar($g) : null; }

    private static function muss(int $id, array $r): array {
        $g = self::eine($id);
        if (!$g || ((int)$g['person'] === 1 && empty($r['leitung']))) throw new \InvalidArgumentException('Die Beurteilung ist nicht mehr da.');
        if (!self::darf($g, $r)) throw new \InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
        return $g;
    }

    /** @return list<array> was diese Person sehen darf, mit punkte, hoch, offen und spaet (Maßnahmen) */
    public static function liste(array $r, ?string $heute = null): array {
        $o = [];
        foreach (self::tun("SELECT g.*, (SELECT COUNT(*) FROM gefaehrdung_punkte p WHERE p.beurteilung = g.id) AS punkte,
            (SELECT COUNT(*) FROM massnahmen m JOIN gefaehrdung_punkte p ON m.eintrag = -p.id WHERE p.beurteilung = g.id AND m.status = 'offen') AS offen,
            (SELECT COUNT(*) FROM massnahmen m JOIN gefaehrdung_punkte p ON m.eintrag = -p.id WHERE p.beurteilung = g.id AND m.status = 'offen' AND m.pruefung <> '' AND m.pruefung < ?) AS spaet FROM gefaehrdungen g", [$heute ?? date('Y-m-d')])->fetchAll() as $g)
            if (self::sichtbar($g, $r)) $o[] = self::lesbar($g);
        usort($o, static fn(array $a, array $b): int => [(int)$a['person'], mb_strtolower($a['titel'])] <=> [(int)$b['person'], mb_strtolower($b['titel'])]);
        return $o;
    }

    /** @return list<array> Hohes Risiko zuerst */
    public static function punkte(array $g): array {
        $o = self::tun('SELECT * FROM gefaehrdung_punkte WHERE beurteilung = ? ORDER BY risiko DESC, id', [$g['id']])->fetchAll();
        if ((int)$g['person'] === 1) foreach ($o as &$p) { $p['gefaehrdung'] = self::auf($p['gefaehrdung']); $p['getan'] = $p['getan'] === '' ? '' : self::auf($p['getan']); }
        return $o;
    }

    /** Prüfsumme des Inhalts: Freigegeben wird nur, was die Person vor sich hatte. */
    public static function stand(array $g): string { return substr(hash('sha256', (string)json_encode([$g['titel'], array_map(static fn(array $p): array => [(int)$p['id'], $p['gefaehrdung'], (int)$p['risiko'], $p['getan']], self::punkte($g))])), 0, 16); }

    private static function geaendert(int $id, array $wer): void { self::tun("UPDATE gefaehrdungen SET stand = 'entwurf', geaendert = ?, geaendert_von = ? WHERE id = ?", [time(), mb_substr($wer['name'], 0, 100), $id]); }

    /** Anlegen ($id = 0) oder umbenennen. Ob sie eine Person betrifft, steht ab dem Anlegen fest. */
    public static function speichern(int $id, array $p, array $wer, array $r): int {
        $titel = Befragung::zeile($p['titel'] ?? '', 150, 'Arbeitsbereich oder Tätigkeit', true);
        $person = ($p['person'] ?? '') === '1' ? 1 : 0;
        return self::transaktion(static function () use ($id, $titel, $person, $wer, $r): int {
            if ($id > 0) {
                $g = self::muss($id, $r);
                if ($titel === $g['titel']) return $id;
                self::tun('UPDATE gefaehrdungen SET titel = ? WHERE id = ?', [(int)$g['person'] === 1 ? self::zu($titel) : $titel, $id]);
                self::geaendert($id, $wer);
                return $id;
            }
            if (!self::darf(['person' => $person], $r)) throw new \InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
            foreach (self::liste($r) as $g) if ($g['titel'] === $titel && (int)$g['person'] === $person && (int)$g['geaendert'] > time() - 60) return (int)$g['id'];      // Doppelklick
            self::tun('INSERT INTO gefaehrdungen (titel, person, geaendert, geaendert_von) VALUES (?, ?, ?, ?)', [$person ? self::zu($titel) : $titel, $person, time(), mb_substr($wer['name'], 0, 100)]);
            return self::neueId();
        });
    }

    public static function punktSpeichern(int $id, int $punkt, array $p, array $wer, array $r): void {
        $w = [Befragung::zeile($p['gefaehrdung'] ?? '', 200, 'Gefährdung', true), (int)($p['risiko'] ?? 0), self::mehrzeilig($p['getan'] ?? '', self::MAX_TEXT, 'Was ist schon getan?')];
        if (!isset(self::RISIKO[$w[1]])) throw new \InvalidArgumentException('Bitte das Risiko wählen.');
        self::transaktion(static function () use ($id, $punkt, $w, $p, $wer, $r): void {
            $g = self::muss($id, $r);
            $da = self::punkte($g);
            if ($punkt > 0) {
                $alt = array_values(array_filter($da, static fn(array $x): bool => (int)$x['id'] === $punkt))[0] ?? throw new \InvalidArgumentException('Der Punkt ist nicht mehr da.');
                if (self::schonSo($alt, $w, $p['vorher'] ?? null)) return;
            }
            if ($punkt === 0) {
                foreach ($da as $x) if ($x['gefaehrdung'] === $w[0]) throw new \InvalidArgumentException('Diese Gefährdung steht schon da.');
                if (count($da) >= self::MAX_PUNKTE) throw new \InvalidArgumentException('Höchstens ' . self::MAX_PUNKTE . ' Gefährdungen je Beurteilung.');
            }
            if ((int)$g['person'] === 1) { $w[0] = self::zu($w[0]); $w[2] = $w[2] === '' ? '' : self::zu($w[2]); }
            if ($punkt > 0) self::tun('UPDATE gefaehrdung_punkte SET gefaehrdung = ?, risiko = ?, getan = ? WHERE id = ?', [...$w, $punkt]);
            else self::tun('INSERT INTO gefaehrdung_punkte (gefaehrdung, risiko, getan, beurteilung) VALUES (?, ?, ?, ?)', [...$w, $id]);
            self::geaendert($id, $wer);
        });
    }

    /** Der Punkt mit seiner Beurteilung, wenn die Person ihn bearbeiten darf. */
    private static function punkt(int $punkt, array $r): array {
        $p = self::tun('SELECT * FROM gefaehrdung_punkte WHERE id = ?', [$punkt])->fetch() ?: throw new \InvalidArgumentException('Der Punkt ist nicht mehr da.');
        return $p + ['g' => self::muss((int)$p['beurteilung'], $r)];
    }

    public static function punktLoeschen(int $punkt, array $wer, array $r): int {
        return self::transaktion(static function () use ($punkt, $wer, $r): int {
            $p = self::punkt($punkt, $r);
            self::tun('DELETE FROM massnahmen WHERE eintrag = ?', [-$punkt]);
            self::tun('DELETE FROM gefaehrdung_punkte WHERE id = ?', [$punkt]);
            self::geaendert((int)$p['beurteilung'], $wer);
            return (int)$p['beurteilung'];
        });
    }

    /** Maßnahme zu einem Punkt festlegen ($mid = 0) oder ändern. Die Freigabe bleibt: Maßnahmen laufen auch danach weiter. */
    public static function massnahme(int $punkt, int $mid, array $p, array $wer, array $r, ?string $heute = null): int {
        $heute ??= date('Y-m-d');
        return self::transaktion(static function () use ($punkt, $mid, $p, $wer, $r, $heute): int {
            $x = self::punkt($punkt, $r);
            $alt = $mid > 0 ? (Befragung::massnahme($mid, -$punkt) ?? throw new \InvalidArgumentException('Maßnahme nicht gefunden.')) : [];
            $bis = Befragung::datum($p['pruefung'] ?? '', 'Bis wann?', true);
            if ($bis < ($alt['beschlossen'] ?? $heute)) throw new \InvalidArgumentException('„Bis wann?“ liegt vor dem Beschluss.');
            if (!$alt) foreach (Befragung::massnahmen(-$punkt) as $m) if ($m['titel'] === Befragung::zeile($p['titel'] ?? '', 200, 'Maßnahme') && $m['status'] === 'offen') return (int)$x['beurteilung'];      // Doppelklick
            Befragung::massnahmeSpeichern($mid, ['titel' => $p['titel'] ?? '', 'zustaendig' => $p['zustaendig'] ?? '', 'pruefung' => $bis] + $alt + ['beschlossen' => $heute], $wer, $heute, -$punkt);
            return (int)$x['beurteilung'];
        });
    }

    public static function massnahmeStatus(int $punkt, int $mid, bool $erledigt, array $r): int { $p = self::punkt($punkt, $r); Befragung::massnahmeStatus($mid, $erledigt, null, -$punkt); return (int)$p['beurteilung']; }
    public static function massnahmeLoeschen(int $punkt, int $mid, array $r): int { $p = self::punkt($punkt, $r); Befragung::massnahmeLoeschen($mid, -$punkt); return (int)$p['beurteilung']; }

    /** Freigeben: Es gibt mindestens eine Gefährdung, und zu jedem hohen Risiko ist eine Maßnahme festgelegt. */
    public static function freigeben(int $id, mixed $pruefen, mixed $stand, array $wer, array $r, ?string $heute = null): void {
        $heute ??= date('Y-m-d');
        $pruefen = Befragung::datum($pruefen, 'Nächste Prüfung', true);
        if ($pruefen <= $heute) throw new \InvalidArgumentException('Die nächste Prüfung liegt nicht in der Zukunft.');
        self::transaktion(static function () use ($id, $pruefen, $stand, $wer, $r): void {
            $g = self::eine($id);
            if (!$g || !self::sichtbar($g, $r)) throw new \InvalidArgumentException('Die Beurteilung ist nicht mehr da.');
            if (!self::darfFreigeben($g, $r)) throw new \InvalidArgumentException('Dafür fehlt Ihnen das Recht (Einrichtung → Benutzer und Gruppen).');
            if (!is_string($stand) || !hash_equals(self::stand($g), $stand)) throw new \InvalidArgumentException('Nicht freigegeben: Die Beurteilung wurde inzwischen geändert. Bitte die jetzige Fassung lesen.');
            $punkte = self::punkte($g);
            if (!$punkte) throw new \InvalidArgumentException('Bitte zuerst eine Gefährdung eintragen.');
            foreach ($punkte as $p) if ((int)$p['risiko'] === 3 && !Befragung::massnahmen(-(int)$p['id'])) throw new \InvalidArgumentException('Bei hohem Risiko fehlt noch eine Maßnahme.');
            self::tun("UPDATE gefaehrdungen SET stand = 'frei', frei_am = ?, frei_name = ?, pruefen = ? WHERE id = ?", [time(), mb_substr($wer['name'], 0, 100), $pruefen, $id]);
        });
    }

    public static function loeschen(int $id, array $r): void {
        self::transaktion(static function () use ($id, $r): void {
            if (!self::eine($id)) return;
            self::muss($id, $r);
            self::tun('DELETE FROM massnahmen WHERE eintrag IN (SELECT -id FROM gefaehrdung_punkte WHERE beurteilung = ?)', [$id]);
            self::tun('DELETE FROM gefaehrdung_punkte WHERE beurteilung = ?', [$id]);
            self::tun('DELETE FROM gefaehrdungen WHERE id = ?', [$id]);
        });
    }

    /** Was für diese Person ansteht, nur Zahlen. @return array{spaet:int,pruefen:int,frei:int} überfällige Maßnahmen, fällige Prüfungen, noch freizugeben */
    public static function zahlen(array $r, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $o = ['spaet' => 0, 'pruefen' => 0, 'frei' => 0];
        foreach (self::liste($r, $heute) as $g) {
            if (self::darf($g, $r)) $o['spaet'] += (int)$g['spaet'];
            if (self::darf($g, $r) && $g['stand'] === 'frei' && $g['pruefen'] !== '' && $g['pruefen'] <= $heute) $o['pruefen']++;
            if (self::darfFreigeben($g, $r) && $g['stand'] !== 'frei' && (int)$g['punkte'] > 0) $o['frei']++;
        }
        return $o;
    }

    /** @return list<array> */
    public static function hinweise(array $r, string $base, ?string $heute = null): array {
        $z = self::zahlen($r, $heute);
        $o = [];
        if ($z['spaet'] > 0) $o[] = ['titel' => $z['spaet'] === 1 ? '1 Maßnahme überfällig' : $z['spaet'] . ' Maßnahmen überfällig', 'text' => 'Gefährdungsbeurteilung', 'marke' => 'überfällig', 'stufe' => 'err', 'zahl' => $z['spaet'], 'link' => $base . '/gefaehrdung'];
        if ($z['pruefen'] > 0) $o[] = ['titel' => $z['pruefen'] === 1 ? '1 Gefährdungsbeurteilung zu prüfen' : $z['pruefen'] . ' Gefährdungsbeurteilungen zu prüfen', 'text' => 'Regelmäßige Prüfung fällig', 'marke' => 'prüfen', 'stufe' => 'warn', 'zahl' => $z['pruefen'], 'link' => $base . '/gefaehrdung'];
        return $o;
    }
}
