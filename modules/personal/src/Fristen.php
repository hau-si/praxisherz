<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Was steht an? Rechnet aus Stammdaten, Verträgen, Nachweisen und Gesprächen die Fristen aus und nimmt eigene Fristen dazu.
 * Jede Frist gehört zu einem Recht (akte, gehalt, fortbildungen, gespraeche); wer es nicht hat, sieht sie nicht.
 */
final class Fristen {
    public const JUBILAEEN = [5, 10, 15, 20, 25, 30, 35, 40, 45];
    /** Einstellungen mit Vorgabe: Vorschau in Tagen, E-Mail so viele Tage vorher, Jahresgespräch spätestens alle n Monate (0 = aus), Geburtstage zeigen. */
    public const VORGABEN = ['vorschau_tage' => '120', 'mail_tage' => '42', 'gespraech_monate' => '12', 'geburtstage' => '0', 'mail_an' => ''];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    public static function einstellung(string $name): string { return Speicher::einstellung($name, self::VORGABEN[$name]); }

    public static function einstellungenSpeichern(array $d): void {
        $adressen = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', is_string($d['mail_an'] ?? null) ? $d['mail_an'] : '') ?: []), fn($a) => $a !== ''));
        foreach ($adressen as $a) if (!filter_var($a, FILTER_VALIDATE_EMAIL) || strlen($a) > 120) throw new InvalidArgumentException('„' . mb_substr($a, 0, 40) . '“ ist keine gültige E-Mail-Adresse.');
        if (count($adressen) > 5) throw new InvalidArgumentException('Höchstens fünf E-Mail-Adressen.');
        $w = ['vorschau_tage' => (string)(int)Personal::zahl($d['vorschau_tage'] ?? '', 'Vorschau in Tagen', 14, 730), 'mail_tage' => (string)(int)Personal::zahl($d['mail_tage'] ?? '', 'E-Mail Tage vorher', 1, 365),
            'gespraech_monate' => (string)(int)Personal::zahl($d['gespraech_monate'] ?? '', 'Jahresgespräch alle n Monate', 0, 60), 'geburtstage' => ($d['geburtstage'] ?? '') === '1' ? '1' : '0', 'mail_an' => implode(', ', $adressen)];
        foreach ($w as $k => $v) Speicher::einstellen($k, $v);
    }

    /** @return list<string> */
    public static function mailAdressen(): array { return array_values(array_filter(array_map('trim', explode(',', self::einstellung('mail_an'))), fn($a) => $a !== '')); }

    private static function tage(string $von, string $bis): int { return (int)round((strtotime($bis . ' 12:00:00 UTC') - strtotime($von . ' 12:00:00 UTC')) / 86400); }

    /** Jahrestag eines Datums im Jahr (29.02. → 28.02. in Nicht-Schaltjahren). */
    private static function jahrestag(string $datum, int $jahr): string {
        [, $m, $t] = array_map('intval', explode('-', $datum));
        return sprintf('%04d-%02d-%02d', $jahr, $m, min($t, (int)date('t', mktime(12, 0, 0, $m, 1, $jahr))));
    }

    /**
     * Alle Fristen bis zum Ende der Vorschau, Überfälliges eingeschlossen, nach Datum.
     * @param array<string,bool> $r Rechte akte, gehalt, fortbildungen, gespraeche
     * @return list<array{schluessel:string,datum:string,titel:string,klein:string,mitarbeiter:int,name:string,art:string,recht:string,reiter:string,stufe:string,tage:int,id:int}>
     */
    public static function alle(array $r, ?string $heute = null, ?int $vorschau = null, ?int $nur = null): array {
        $heute ??= date('Y-m-d');
        $vorschau ??= (int)self::einstellung('vorschau_tage');
        $ende = date('Y-m-d', strtotime($heute . ' 12:00:00 UTC') + $vorschau * 86400);
        $jahr = (int)substr($heute, 0, 4);
        $out = [];
        $neu = static function (string $art, array $m, string $datum, string $titel, string $klein, string $recht, string $reiter, int $id = 0, string $gruppe = '', int $selbst = 0) use (&$out, $heute, $ende, $r): void {
            if (!($r[$recht] ?? false) || $datum === '' || $datum > $ende) return;
            $tage = self::tage($heute, $datum);
            // „fehlt“ hat kein eigenes Datum: der Schlüssel bleibt gleich, damit die E-Mail es nur einmal meldet.
            $out[] = ['schluessel' => $art . ':' . $m['id'] . ':' . ($art === 'fehlt' ? '' : $datum) . ($id > 0 ? ':' . $id : ''), 'datum' => $datum, 'titel' => $titel, 'klein' => $klein, 'mitarbeiter' => $m['id'], 'name' => $m['name'],
                'art' => $art, 'recht' => $recht, 'reiter' => $reiter, 'stufe' => $tage < 0 ? 'err' : ($tage <= 30 ? 'warn' : 'opt'), 'tage' => $tage, 'id' => $id, 'gruppe' => $gruppe, 'selbst' => $selbst];
        };
        $gMonate = (int)self::einstellung('gespraech_monate');
        $geburtstage = self::einstellung('geburtstage') === '1';
        foreach (Personal::liste(true, $heute) as $m) {
            if ($nur !== null && $m['id'] !== $nur) continue;
            // Stammdaten: nur Künftiges (ein abgelaufenes Probezeitende ist keine offene Aufgabe)
            if ($m['probezeit_bis'] >= $heute) $neu('probezeit', $m, $m['probezeit_bis'], 'Ende der Probezeit', '', 'akte', 'stamm');
            if ($m['befristet_bis'] >= $heute) $neu('befristung', $m, $m['befristet_bis'], 'Befristung endet', 'Verlängern oder beenden: rechtzeitig schriftlich klären.', 'akte', 'stamm');
            if ($m['austritt'] >= $heute) $neu('austritt', $m, $m['austritt'], 'Letzter Arbeitstag', 'Zeugnis, Resturlaub, Schlüssel, Konto in Praxisherz.', 'akte', 'stamm');
            if ($m['eintritt'] !== '') {
                foreach ([$jahr, $jahr + 1] as $j) {
                    $n = $j - (int)substr($m['eintritt'], 0, 4);
                    if (in_array($n, self::JUBILAEEN, true) && ($tag = self::jahrestag($m['eintritt'], $j)) >= $heute) $neu('jubilaeum', $m, $tag, 'Jubiläum: ' . $n . ' Jahre in der Praxis', '', 'akte', 'stamm');
                }
            }
            if ($geburtstage && $m['geburt'] !== '') {
                foreach ([$jahr, $jahr + 1] as $j) if (($tag = self::jahrestag($m['geburt'], $j)) >= $heute && self::tage($heute, $tag) <= 14) { $neu('geburtstag', $m, $tag, 'Geburtstag', '', 'akte', 'stamm'); break; }
            }
            // Vertrag und Tarifstufe
            if ($r['gehalt'] ?? false) {
                $v = Personal::vertrag($m['id'], $heute);
                if ($v && $v['modus'] !== 'frei' && $v['modus'] !== 'ohne') {
                    $n = Tarif::naechsteStufe($m, $v, $heute);
                    if ($n) $neu('stufe', $m, $n['datum'], $n['titel'], $n['mehr_cent'] > 0 ? '+' . Personal::euro($n['mehr_cent']) . ' im Monat' : '', 'gehalt', 'vertrag');
                }
                $k = Personal::vertragKuenftig($m['id'], $heute);
                if ($k) $neu('vertrag', $m, (string)$k['ab'], 'Neuer Vertragsstand: ' . Personal::komma((float)$k['stunden']) . ' Std./Woche', (string)$k['notiz'], 'gehalt', 'vertrag');
            }
            // Fortbildungen, Unterweisungen, Nachweise
            if ($r['fortbildungen'] ?? false) {
                foreach (Nachweise::stand($m['id']) as $s) {
                    if ($s['fehlt']) $neu('fehlt', $m, $heute, $s['name'] . ' fehlt', Nachweise::BEREICHE[$s['bereich']] . ' ohne Eintrag', 'fortbildungen', 'fortbildungen', $s['art']);
                    elseif ($s['bis'] !== '') $neu('nachweis', $m, $s['bis'], $s['name'] . ($s['bereich'] === 'fortbildung' ? ': Auffrischung' : ': erneuern'), 'zuletzt am ' . Personal::d($s['datum']), 'fortbildungen', 'fortbildungen', $s['art']);
                }
            }
            // Gespräche: das vereinbarte nächste Datum, sonst spätestens nach n Monaten
            if ($r['gespraeche'] ?? false) {
                $g = Gespraeche::stand($m['id']);
                if ($g['naechstes'] !== '') $neu('gespraech', $m, $g['naechstes'], 'Mitarbeitergespräch', $g['letztes'] !== '' ? 'letztes Gespräch am ' . Personal::d($g['letztes']) : '', 'gespraeche', 'gespraeche');
                elseif ($gMonate > 0 && ($basis = $g['letztes'] !== '' ? $g['letztes'] : $m['eintritt']) !== '') {
                    $faellig = Nachweise::plusMonate($basis, $gMonate);
                    // Noch nie ein Gespräch eingetragen: nicht rückwirkend „überfällig“, sondern zum nächsten Jahrestag des Eintritts.
                    for ($i = 2; $g['letztes'] === '' && $faellig < $heute && $i < 80; $i++) $faellig = Nachweise::plusMonate($basis, $gMonate * $i);
                    $neu('gespraech', $m, $faellig, 'Mitarbeitergespräch', $g['letztes'] !== '' ? 'letztes Gespräch am ' . Personal::d($g['letztes']) : 'noch kein Gespräch eingetragen', 'gespraeche', 'gespraeche');
                }
            }
        }
        if ($r['akte'] ?? false) {
            $st = self::pdo()->query('SELECT * FROM fristen WHERE erledigt = 0');
            foreach ($st->fetchAll() as $f) {
                if ($nur !== null && (int)$f['mitarbeiter'] !== $nur) continue;
                $m = Personal::mitarbeiter((int)$f['mitarbeiter'], $heute);
                if ($m) $neu('eigene', $m, (string)$f['datum'], (string)$f['titel'], (string)$f['gruppe'] !== '' ? 'Checkliste ' . (Checklisten::LISTEN[$f['gruppe']] ?? $f['gruppe']) : 'eingetragen von ' . $f['name'], 'akte', 'stamm', (int)$f['id'], (string)$f['gruppe'], (int)$f['selbst']);
            }
        }
        usort($out, fn($a, $b) => [$a['datum'], $a['name'], $a['titel']] <=> [$b['datum'], $b['name'], $b['titel']]);
        return $out;
    }

    /** „in 3 Wochen“, „heute“, „seit 12 Tagen“. */
    public static function wann(int $tage): string {
        if ($tage === 0) return 'heute';
        $n = abs($tage);
        $t = $n < 14 ? $n . ($n === 1 ? ' Tag' : ' Tage') : ($n < 70 ? (int)round($n / 7) . ' Wo.' : (int)round($n / 30.4) . ' Mon.');
        return $tage < 0 ? 'seit ' . str_replace(['Tage', 'Tag'], ['Tagen', 'Tag'], $t) : 'in ' . str_replace('Tage', 'Tagen', $t);
    }

    // ---- Eigene Fristen --------------------------------------------------------------------------------------------------

    public static function anlegen(int $mitarbeiter, array $d, array $wer): int {
        if (!Personal::mitarbeiter($mitarbeiter)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        self::pdo()->prepare('INSERT INTO fristen (mitarbeiter, titel, datum, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$mitarbeiter, Personal::zeile($d['titel'] ?? '', 'Was steht an', 120), Personal::datum($d['datum'] ?? '', 'Datum', false), (string)$wer['login'], (string)$wer['name'], time()]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Eine eigene Frist (auch erledigte), oder null. */
    public static function frist(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM fristen WHERE id = ?');
        $st->execute([$id]);
        $f = $st->fetch();
        if (!$f) return null;
        $f['id'] = (int)$f['id']; $f['mitarbeiter'] = (int)$f['mitarbeiter']; $f['erledigt'] = (int)$f['erledigt']; $f['selbst'] = (int)$f['selbst'];
        return $f;
    }

    /** Text oder Datum einer offenen eigenen Frist ändern (auch Punkte einer Checkliste). @return int Mitarbeiter */
    public static function aendern(int $id, array $d, array $wer): int {
        $f = self::frist($id);
        if (!$f || $f['erledigt'] > 0) throw new InvalidArgumentException('Diese Frist gibt es nicht mehr oder sie ist schon erledigt.');
        $titel = Personal::zeile($d['titel'] ?? '', 'Was steht an', 160);
        $datum = Personal::datum($d['datum'] ?? '', 'Datum', false);
        self::pdo()->prepare('UPDATE fristen SET titel = ?, datum = ? WHERE id = ?')->execute([$titel, $datum, $id]);
        if ($titel !== (string)$f['titel'] || $datum !== (string)$f['datum']) Personal::merken($f['mitarbeiter'], $wer, 'Frist „' . mb_substr((string)$f['titel'], 0, 60) . '“ geändert (jetzt „' . mb_substr($titel, 0, 60) . '“ bis ' . Personal::d($datum) . ')');
        return $f['mitarbeiter'];
    }

    /**
     * Frist abhaken. $eigene = Akte der handelnden Person ohne das Recht „akte“: dann nur eigene Punkte einer Checkliste, die zum Selbst-Abhaken
     * freigegeben sind. @return int Mitarbeiter (0 = nichts geändert)
     */
    public static function erledigen(int $id, array $wer, ?int $eigene = null): int {
        $f = self::frist($id);
        if (!$f || $f['erledigt'] > 0) return 0;
        if ($eigene !== null && ($f['mitarbeiter'] !== $eigene || $f['selbst'] !== 1)) throw new InvalidArgumentException('Diesen Punkt hakt die Praxisleitung ab.');
        self::pdo()->prepare('UPDATE fristen SET erledigt = ?, erledigt_name = ? WHERE id = ? AND erledigt = 0')->execute([time(), (string)$wer['name'], $id]);
        if ((string)$f['gruppe'] !== '') Personal::merken($f['mitarbeiter'], $wer, 'Checkliste: „' . mb_substr((string)$f['titel'], 0, 60) . '“ erledigt');
        return $f['mitarbeiter'];
    }

    // ---- E-Mail an die Praxisleitung -------------------------------------------------------------------------------------

    /**
     * Fristen, die jetzt in den Vorlauf der E-Mail fallen und noch nicht gemeldet wurden; merkt sie als gemeldet.
     * Die E-Mail nennt Name, Datum und Art der Frist, nie Gehalt oder Gesprächsinhalt.
     * @return array{betreff:string,text:string}|null
     */
    public static function mail(string $praxis, ?string $heute = null): ?array {
        $heute ??= date('Y-m-d');
        $tage = (int)self::einstellung('mail_tage');
        $alle = ['akte' => true, 'gehalt' => true, 'fortbildungen' => true, 'gespraeche' => true];
        $p = self::pdo();
        $schon = array_flip($p->query('SELECT schluessel FROM gemeldet')->fetchAll(\PDO::FETCH_COLUMN));
        $neu = array_values(array_filter(self::alle($alle, $heute, $tage), fn($f) => !isset($schon[$f['schluessel']]) && $f['art'] !== 'geburtstag'));
        if (!$neu) return null;
        $st = $p->prepare('INSERT OR IGNORE INTO gemeldet (schluessel, zeit) VALUES (?, ?)');
        $zeilen = [];
        foreach ($neu as $f) {
            $st->execute([$f['schluessel'], time()]);
            $zeilen[] = ($f['art'] === 'fehlt' ? 'offen     ' : Personal::d($f['datum'])) . '  ' . $f['name'] . ': ' . preg_replace('/\s+/', ' ', $f['titel']);
        }
        // Alte Merker aufräumen (Fristen, die länger als zwei Jahre zurückliegen)
        $p->prepare('DELETE FROM gemeldet WHERE zeit < ?')->execute([time() - 800 * 86400]);
        $n = count($neu);
        return ['betreff' => 'Personal: ' . ($n === 1 ? 'eine Frist steht an' : $n . ' Fristen stehen an'),
            'text' => "Guten Tag,\n\nim Modul Personal von Praxisherz " . ($n === 1 ? 'steht eine Frist an' : 'stehen diese Fristen an') . ":\n\n" . implode("\n", $zeilen)
                . "\n\nEinzelheiten stehen in Praxisherz unter Personal → Team → Fristen.\n\n" . ($praxis !== '' ? $praxis . "\n" : '') . '(Diese E-Mail wurde automatisch verschickt. Jede Frist wird nur einmal gemeldet.)'];
    }
}
