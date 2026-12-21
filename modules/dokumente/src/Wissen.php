<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Was der Posteingang ohne KI weiß und prüft:
 *  - Angaben aus einem eArztbrief (KIM), die das Dokument schon mitbringt (Spalte „vorgabe“),
 *  - Regeln der Praxis (Einstellungen → Regeln): „Fax von dieser Nummer ist immer …“,
 *  - gelernte Absender: Was die Anmeldung an einem Dokument korrigiert, gilt beim nächsten Dokument desselben Absenders,
 *  - vermutlich doppelte Dokumente (gleicher Text auf anderem Weg),
 *  - passt der gewählte Patient zum Text?
 *  - Auswertung (Eingänge, Liegezeiten).
 * Rang beim Anwenden: eArztbrief vor Regel vor Gelerntem vor KI. Nichts davon geht an einen KI-Dienst.
 */
final class Wissen {
    public const REGELN_MAX = 30;
    public const GLEICH_TAGE = 30;
    public const GLEICH_ANTEIL = 0.85;    // Anteil gemeinsamer Wörter, ab dem zwei Dokumente als gleich gelten
    public const GLEICH_WOERTER = 40;     // darunter ist ein Vergleich nicht verlässlich
    public const DRINGEND_STUNDEN = 4;

    private static function zeile(mixed $v, int $max): string {
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', is_scalar($v) ? (string)$v : ''))), 0, $max);
    }

    // ---- Gelernte Absender -----------------------------------------------------------------------------------------
    public static function lernenAn(): bool { return Speicher::wert('lernen', '1') === '1'; }

    /** Schlüssel des Absenders: Faxnummer bzw. E-Mail-/KIM-Adresse. Scans und Hochgeladenes haben keinen. */
    public static function schluessel(array $d): string {
        $h = mb_strtolower(trim((string)$d['herkunft']));
        if (!in_array($d['quelle'], ['fax', 'email', 'kim'], true) || $h === '' || str_starts_with($h, 'unbekannt')) return '';
        return $d['quelle'] . ':' . mb_substr($h, 0, 120);
    }

    /** Nach „Speichern“ unter „Erkannt“: Art, Kurzname und Absender für diesen Absender merken. */
    public static function lernen(array $d, array $angaben): void {
        $s = self::schluessel($d);
        if ($s === '' || !self::lernenAn() || ($angaben['absender'] === '' && $angaben['kurz'] === '')) return;
        Speicher::pdo()->prepare('INSERT INTO absender_wissen (schluessel, art, kurz, absender, zeit) VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (schluessel) DO UPDATE SET art = excluded.art, kurz = excluded.kurz, absender = excluded.absender, zeit = excluded.zeit')
            ->execute([$s, $angaben['art'], $angaben['kurz'], $angaben['absender'], time()]);
    }

    public static function gelernt(array $d): ?array {
        $s = self::schluessel($d);
        if ($s === '' || !self::lernenAn()) return null;
        $q = Speicher::pdo()->prepare('SELECT art, kurz, absender FROM absender_wissen WHERE schluessel = ?');
        $q->execute([$s]);
        return $q->fetch() ?: null;
    }

    public static function gelerntZahl(): int { return (int)Speicher::pdo()->query('SELECT COUNT(*) FROM absender_wissen')->fetchColumn(); }
    public static function vergessen(): void { Speicher::pdo()->exec('DELETE FROM absender_wissen'); }

    // ---- Regeln ----------------------------------------------------------------------------------------------------
    /** @return list<array> */
    public static function regeln(): array {
        $roh = json_decode(Speicher::wert('regeln', '[]'), true);
        return array_values(array_filter(is_array($roh) ? $roh : [], fn($r) => is_array($r) && preg_match('/^[0-9a-f]{8}$/D', (string)($r['id'] ?? ''))));
    }

    /** Regel anlegen oder ändern. $personen: Liste der Basis (für „immer vorlegen“). */
    public static function regelSpeichern(array $f, array $personen): void {
        $regeln = self::regeln();
        $id = self::zeile($f['regel'] ?? '', 8);
        $r = ['id' => $id, 'name' => self::zeile($f['name'] ?? '', 60), 'quelle' => self::zeile($f['quelle'] ?? '', 10), 'herkunft' => mb_strtolower(self::zeile($f['herkunft'] ?? '', 80)), 'wort' => mb_strtolower(self::zeile($f['wort'] ?? '', 80)),
            'art' => self::zeile($f['art'] ?? '', 20), 'kurz' => self::zeile($f['kurz'] ?? '', 40), 'absender' => self::zeile($f['absender'] ?? '', 120), 'arzt' => self::zeile($f['arzt'] ?? '', 64), 'arzt_name' => '',
            'papierkorb' => (int)self::zeile($f['papierkorb'] ?? '0', 3)];
        if ($r['name'] === '') throw new \InvalidArgumentException('Bitte einen Namen für die Regel eintragen.');
        if ($r['quelle'] !== '' && !isset(Dokumente::QUELLEN[$r['quelle']])) throw new \InvalidArgumentException('Unbekannter Eingang.');
        if ($r['art'] !== '' && !isset(Dokumente::ARTEN[$r['art']])) throw new \InvalidArgumentException('Unbekannte Art.');
        if ($r['quelle'] === '' && $r['herkunft'] === '' && $r['wort'] === '') throw new \InvalidArgumentException('Die Regel braucht eine Bedingung (Eingang, Absender oder Wort im Text) – sonst gälte sie für alles.');
        if ($r['wort'] !== '' && mb_strlen($r['wort']) < 4) throw new \InvalidArgumentException('Das Wort im Text braucht mindestens vier Zeichen.');
        if ($r['papierkorb'] < 0 || $r['papierkorb'] > 365) throw new \InvalidArgumentException('Tage bis zum Papierkorb: 0 (nie) bis 365.');
        if ($r['arzt'] !== '' && $r['arzt'] !== '*') {
            $p = array_values(array_filter(Dokumente::aerzte($personen), fn($x) => $x['login'] === $r['arzt']));
            if (!$p) throw new \InvalidArgumentException('Diese Person kann nicht vidieren.');
            $r['arzt_name'] = (string)$p[0]['name'];
        }
        if ($r['art'] === '' && $r['kurz'] === '' && $r['absender'] === '' && $r['arzt'] === '' && $r['papierkorb'] === 0) throw new \InvalidArgumentException('Die Regel bewirkt nichts. Bitte mindestens eine Folge wählen.');
        if ($id === '') {
            if (count($regeln) >= self::REGELN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::REGELN_MAX . ' Regeln.');
            $r['id'] = bin2hex(random_bytes(4));
            $regeln[] = $r;
        } else {
            $da = false;
            foreach ($regeln as $i => $x) if ($x['id'] === $id) { $regeln[$i] = $r; $da = true; }
            if (!$da) throw new \InvalidArgumentException('Die Regel gibt es nicht mehr.');
        }
        Speicher::setzen('regeln', (string)json_encode($regeln, JSON_UNESCAPED_UNICODE));
    }

    public static function regelLoeschen(string $id): void {
        Speicher::setzen('regeln', (string)json_encode(array_values(array_filter(self::regeln(), fn($r) => $r['id'] !== $id)), JSON_UNESCAPED_UNICODE));
    }

    /** Erste Regel, die auf das Dokument passt (alle angegebenen Bedingungen müssen stimmen). */
    public static function regelFuer(array $d): ?array {
        $herkunft = mb_strtolower((string)$d['herkunft']);
        $text = null;
        foreach (self::regeln() as $r) {
            if (($r['quelle'] ?? '') !== '' && $r['quelle'] !== $d['quelle']) continue;
            if (($r['herkunft'] ?? '') !== '' && !str_contains($herkunft, $r['herkunft'])) continue;
            if (($r['wort'] ?? '') !== '') {
                $text ??= mb_strtolower((string)$d['text']);
                if (!str_contains($text, $r['wort'])) continue;
            }
            return $r;
        }
        return null;
    }

    // ---- Anwenden --------------------------------------------------------------------------------------------------
    /**
     * Vorgaben auf ein Dokument anwenden: nach der Aufbereitung ($nachKi = false) und noch einmal, nachdem die KI gelesen hat (sie
     * überschreibt sonst, was die Praxis schon besser weiß). Vorlegen und Papierkorb-Frist einer Regel gelten nur beim ersten Mal.
     */
    public static function anwenden(int $id, bool $nachKi = false): void {
        $d = Dokumente::eins($id);
        if (!$d) return;
        $felder = [];
        $woher = [];
        $g = self::gelernt($d);
        if ($g) {
            foreach (['art', 'kurz', 'absender'] as $f) if ($g[$f] !== '') $felder[$f] = $g[$f];
            $woher[] = 'bekannter Absender';
        }
        // Absender eines Faxes steht im Verzeichnis der Praxis (feste Nummern): Name und Benennung von dort, z. B. „APH Kirchberg WB Zwiesel“
        // (Kurzname der Einrichtung + Kurzname des Bereichs; Wunsch des Nutzers 19.12.2026). Geht vor Gelerntem und KI, hinter Regel und eArztbrief.
        $c = $d['quelle'] === 'fax' ? Faxen::zurFaxnummer((string)$d['herkunft']) : null;
        if ($c && !empty($c['zentral'])) {
            $felder['absender'] = mb_substr((string)$c['name'], 0, 120);
            if ((string)$c['benennung'] !== '') $felder['kurz'] = mb_substr((string)$c['benennung'], 0, 60);
            $woher[] = 'Verzeichnis der Praxis';
        }
        $r = self::regelFuer($d);
        if ($r) {
            foreach (['art', 'kurz', 'absender'] as $f) if (($r[$f] ?? '') !== '') $felder[$f] = $r[$f];
            $woher[] = 'Regel „' . $r['name'] . '“';
        }
        $v = json_decode((string)$d['vorgabe'], true);
        if (is_array($v)) {
            // Ohne Betreff: der Titel eines eArztbriefs ist meist „E-Arztbrief zu <Name> <Geburtsdatum>“ – den Betreff schreibt die KI (Wunsch des Nutzers 16.12.2026).
            foreach (['absender', 'kurz', 'datum'] as $f) if (is_string($v[$f] ?? null) && $v[$f] !== '') $felder[$f] = $v[$f];
            if (!isset($felder['art']) && is_string($v['art'] ?? null) && isset(Dokumente::ARTEN[$v['art']])) $felder['art'] = $v['art'];
            $p = is_array($v['patient'] ?? null) ? $v['patient'] : [];
            if (($p['nachname'] ?? '') !== '' && !in_array($d['p_stand'], ['hand', 'telefonbuch', 'gefunden', 'mehrdeutig'], true)) {
                $felder += ['p_nachname' => (string)$p['nachname'], 'p_vorname' => (string)($p['vorname'] ?? ''), 'p_geb' => (string)($p['geburtsdatum'] ?? ''), 'p_stand' => 'ki'];
            }
            $woher[] = 'eArztbrief';
        }
        if (!$nachKi && $r) {
            if ((int)($r['papierkorb'] ?? 0) > 0) $felder['weg_ab'] = (int)$d['eingang'] + (int)$r['papierkorb'] * 86400;
            if (($r['arzt'] ?? '') !== '' && in_array($d['status'], ['neu', 'lesen', 'offen'], true)) $felder['regel_arzt'] = $r['id'];
        }
        if (!$felder) return;
        Dokumente::setzen($id, $felder);
        if (!$nachKi) Dokumente::vermerken($id, '', 'Angaben übernommen: ' . implode(', ', $woher));
    }

    /** Regel „immer vorlegen“: sobald das Dokument an der Anmeldung liegt (also nach der KI), geht es zur Ansicht an Ärztin oder Arzt. Liefert die Anzahl. */
    public static function vorlegen(): int {
        $n = 0;
        $regeln = array_column(self::regeln(), null, 'id');
        foreach (Speicher::pdo()->query("SELECT id, regel_arzt FROM dokumente WHERE regel_arzt != '' AND status = 'offen'")->fetchAll() as $d) {
            $r = $regeln[$d['regel_arzt']] ?? null;
            $felder = ['regel_arzt' => ''];
            if ($r && ($r['arzt'] ?? '') !== '') {
                $felder += ['status' => 'arzt', 'arzt' => $r['arzt'] === '*' ? '' : $r['arzt'], 'arzt_name' => $r['arzt'] === '*' ? '' : (string)$r['arzt_name'], 'arzt_von' => 'Regel „' . $r['name'] . '“', 'arzt_frage' => '', 'arzt_zeit' => time()];
                Dokumente::vermerken((int)$d['id'], '', 'Nach Regel „' . $r['name'] . '“ vorgelegt' . ($r['arzt'] === '*' ? '' : ' an ' . $r['arzt_name']));
                $n++;
            }
            Dokumente::setzen((int)$d['id'], $felder);
        }
        return $n;
    }

    /** Regel „nach n Tagen in den Papierkorb“: nur Unberührtes an der Anmeldung, nie Dringendes, nie mit offener Aufgabe. Liefert die Anzahl. */
    public static function ablaufen(?int $jetzt = null): int {
        $jetzt ??= time();
        $s = Speicher::pdo()->prepare("SELECT id, status FROM dokumente WHERE weg_ab > 0 AND weg_ab < ? AND status = 'offen' AND dringend = 0 AND vidiert_zeit = 0
            AND NOT EXISTS (SELECT 1 FROM aufgaben a WHERE a.dokument = dokumente.id AND a.erledigt = 0)");
        $s->execute([$jetzt]);
        $n = 0;
        foreach ($s->fetchAll() as $d) {
            Dokumente::setzen((int)$d['id'], ['status' => 'papierkorb', 'vor_papierkorb' => $d['status'], 'weg_ab' => 0]);
            Dokumente::vermerken((int)$d['id'], '', 'Nach Regel in den Papierkorb gelegt');
            $n++;
        }
        return $n;
    }

    // ---- Doppelte --------------------------------------------------------------------------------------------------
    /** Wörter eines Textes für den Vergleich (ab vier Zeichen, klein, ohne Ziffernfolgen wie Faxkopfzeilen). @return array<string,true> */
    public static function woerter(string $text): array {
        preg_match_all('/[\p{L}]{4,}/u', mb_strtolower(mb_substr($text, 0, 60000)), $m);
        return array_fill_keys(array_slice(array_unique($m[0]), 0, 4000), true);
    }

    /** Anteil gemeinsamer Wörter (0 bis 1). */
    public static function aehnlich(array $a, array $b): float {
        if (!$a || !$b) return 0.0;
        $gemeinsam = count(array_intersect_key($a, $b));
        return $gemeinsam / (count($a) + count($b) - $gemeinsam);
    }

    /** Nach der Aufbereitung: Gibt es dasselbe Dokument schon (z. B. per Fax und per KIM)? Merkt die Nummer des älteren in „gleich“. */
    public static function doppeltSuchen(int $id): int {
        $d = Dokumente::eins($id);
        if (!$d) return 0;
        $w = self::woerter((string)$d['text']);
        if (count($w) < self::GLEICH_WOERTER) return 0;
        $s = Speicher::pdo()->prepare("SELECT id, text FROM dokumente WHERE id != ? AND status != 'papierkorb' AND eingang > ? AND seiten BETWEEN ? AND ? AND length(text) BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER) ORDER BY id DESC LIMIT 300");
        $l = strlen((string)$d['text']);
        $s->execute([$id, (int)$d['eingang'] - self::GLEICH_TAGE * 86400, max(1, (int)$d['seiten'] - 1), (int)$d['seiten'] + 1, (int)($l * 0.6), (int)($l * 1.6) + 200]);
        foreach ($s->fetchAll() as $x) {
            if (self::aehnlich($w, self::woerter((string)$x['text'])) >= self::GLEICH_ANTEIL) {
                Dokumente::setzen($id, ['gleich' => (int)$x['id']]);
                return (int)$x['id'];
            }
        }
        return 0;
    }

    // ---- Passt der Patient zum Text? -------------------------------------------------------------------------------
    /**
     * '' = passt oder nicht prüfbar (kein Text, kein Patient); sonst der Hinweis, was im Text fehlt. Geprüft werden Nachname und
     * Geburtsdatum (übliche Schreibweisen); fehlt eines von beiden, verlangt die Ablage eine Bestätigung.
     */
    public static function patientPasst(array $d): string {
        $text = mb_strtolower((string)$d['text']);
        $nach = mb_strtolower(trim((string)$d['p_nachname']));
        if (mb_strlen(preg_replace('/\s+/u', '', $text) ?? '') < 40 || mb_strlen($nach) < 2) return '';
        $klar = static fn(string $s): string => strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '-' => ' ']);
        $nameDa = str_contains($klar($text), $klar($nach));
        $gebDa = true;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string)$d['p_geb'], $m)) {
            [$j, $mo, $t] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            $ziffern = preg_replace('/\s+/', '', $text) ?? '';
            $gebDa = false;
            foreach ([sprintf('%02d.%02d.%04d', $t, $mo, $j), sprintf('%d.%d.%04d', $t, $mo, $j), sprintf('%02d.%02d.%02d', $t, $mo, $j % 100), sprintf('%04d-%02d-%02d', $j, $mo, $t), sprintf('%02d/%02d/%04d', $t, $mo, $j)] as $form) {
                if (str_contains($ziffern, $form)) { $gebDa = true; break; }
            }
        }
        if ($nameDa && $gebDa) return '';
        if (!$nameDa && !$gebDa) return 'Im Text des Dokuments stehen weder der Nachname noch das Geburtsdatum dieses Patienten.';
        return $nameDa ? 'Im Text des Dokuments steht das Geburtsdatum dieses Patienten nicht.' : 'Im Text des Dokuments steht der Nachname dieses Patienten nicht.';
    }

    // ---- Liegezeiten und Auswertung --------------------------------------------------------------------------------
    public static function dringendStunden(): int { return max(0, min(72, (int)Speicher::wert('dringend_stunden', (string)self::DRINGEND_STUNDEN))); }

    /** Dringende Dokumente, die länger als eingestellt unvidiert liegen. */
    public static function dringendUeberfaellig(?int $jetzt = null): int {
        $h = self::dringendStunden();
        if ($h < 1) return 0;
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FROM dokumente WHERE " . Dokumente::dringendSql() . " AND (status != 'erledigt' OR ? = '1') AND eingang < ?");
        $s->execute([Speicher::wert('dringend_arzt'), ($jetzt ?? time()) - $h * 3600]);
        return (int)$s->fetchColumn();
    }

    /** Zahlen der letzten $tage Tage, soweit die Dokumente noch aufbewahrt sind. Nie Namen oder Inhalte. */
    public static function auswertung(int $tage = 30, ?int $jetzt = null): array {
        $jetzt ??= time();
        $s = Speicher::pdo()->prepare("SELECT quelle, status, eingang, erledigt, abgelegt, dringend, vidiert_zeit FROM dokumente WHERE eingang > ? AND status != 'papierkorb'");
        $s->execute([$jetzt - $tage * 86400]);
        $a = ['tage' => $tage, 'gesamt' => 0, 'quellen' => [], 'erledigt' => 0, 'abgelegt' => 0, 'offen' => 0, 'offen_alt' => 0, 'dauer' => null, 'dringend' => 0, 'dringend_dauer' => null];
        $dauern = $dd = [];
        foreach ($s->fetchAll() as $d) {
            $a['gesamt']++;
            $a['quellen'][$d['quelle']] = ($a['quellen'][$d['quelle']] ?? 0) + 1;
            if ($d['status'] === 'erledigt' && (int)$d['erledigt'] > 0) { $a['erledigt']++; $dauern[] = (int)$d['erledigt'] - (int)$d['eingang']; }
            elseif ($d['status'] !== 'erledigt') { $a['offen']++; if ((int)$d['eingang'] < $jetzt - 3 * 86400) $a['offen_alt']++; }
            if ((int)$d['abgelegt'] > 0) $a['abgelegt']++;
            if ((int)$d['dringend']) { $a['dringend']++; if ((int)$d['vidiert_zeit'] > 0) $dd[] = (int)$d['vidiert_zeit'] - (int)$d['eingang']; }
        }
        $mitte = static function (array $x): ?int { if (!$x) return null; sort($x); return (int)$x[intdiv(count($x), 2)]; };
        $a['dauer'] = $mitte($dauern);
        $a['dringend_dauer'] = $mitte($dd);
        arsort($a['quellen']);
        return $a;
    }

    public static function dauerText(?int $sekunden): string {
        if ($sekunden === null) return '–';
        if ($sekunden < 3600) return max(1, (int)round($sekunden / 60)) . ' Min.';
        if ($sekunden < 48 * 3600) return number_format($sekunden / 3600, 1, ',', '') . ' Std.';
        return number_format($sekunden / 86400, 1, ',', '') . ' Tage';
    }
}
