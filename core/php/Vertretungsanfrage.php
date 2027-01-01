<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Vertretungsanfrage für unsere Urlaube (Wunsch des Nutzers 17.12.2026, Übersicht als Matrix Urlaube × Praxen = Entwurf C):
 * Anschreiben je Praxis im gewählten Ton (Zeiten::STILE) als E-Mail oder als Fax-Bogen zum Ankreuzen. Freundlich und kollegial;
 * kein Stempel und keine Unterschrift – nur der Name der Person, die antwortet. Antworten trägt die Praxis von Hand ein
 * (Zeiten::antwortEintragen); eine automatische Erkennung des Fax-Bogens gibt es bewusst nicht. Keine Patientendaten.
 */
final class Vertretungsanfrage {
    public const MAX_TAGE_FRIST = 60;
    private const DUNKEL = [0.11, 0.17, 0.18];
    private const GRAU = [0.36, 0.43, 0.41];
    private const GRUEN = [0.12, 0.44, 0.36];
    private const LINIE = [0.55, 0.6, 0.59];

    public function __construct(private Zeiten $z, private Database $db) {}

    /** Gemerkte Angaben des Formulars: wer anfragt, Faxnummer für Antworten, Frist in Tagen. */
    public function einstellungen(): array {
        $d = json_decode((string)$this->db->setting('zeiten.anfrage'), true);
        return ['absender' => is_string($d['absender'] ?? null) ? $d['absender'] : '', 'fax' => is_string($d['fax'] ?? null) ? $d['fax'] : '',
            'tage' => is_int($d['tage'] ?? null) ? $d['tage'] : 14];
    }

    public function einstellungenSpeichern(string $absender, string $fax, int $tage): array {
        $absender = trim(preg_replace('/\s+/u', ' ', $absender) ?? '');
        $fax = trim($fax);
        if ($absender === '' || mb_strlen($absender) > 80 || preg_match('/[\x00-\x1f\x7f<>]/u', $absender)) throw new Problem('Absender: bitte Ihren Namen eintragen (höchstens 80 Zeichen).', 422);
        if ($fax !== '' && !preg_match('#^\+?[0-9 /()-]{5,40}$#D', $fax)) throw new Problem('Fax für Antworten: nur Ziffern, Leerzeichen, +, /, ( ) und -.', 422);
        if ($tage < 1 || $tage > self::MAX_TAGE_FRIST) throw new Problem('Antwort bis: 1 bis ' . self::MAX_TAGE_FRIST . ' Tage.', 422);
        $d = ['absender' => $absender, 'fax' => $fax, 'tage' => $tage];
        $this->db->store('zeiten.anfrage', json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $d;
    }

    /** Urlaube (Schließungen ab heute, ganztags), um die es in Anfragen geht, nach Beginn. */
    public function urlaube(): array {
        return array_values(array_filter($this->z->ereignisse(), fn($e) => in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) && $e['stunden'] === '' && $e['bis'] >= Zeiten::heute()));
    }

    /** Urlaube mit offener Anfrage an diese Praxis. */
    public function offeneFuer(string $praxis): array {
        return array_values(array_filter($this->urlaube(), function (array $e) use ($praxis): bool {
            foreach (Zeiten::anfragen($e) as $a) if ($a['praxis'] === $praxis && $a['stand'] === 'offen') return true;
            return false;
        }));
    }

    public static function tag(string $d, bool $jahr = true): string {
        return ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)(new \DateTimeImmutable($d))->format('N') - 1] . ' ' . ($jahr ? Zeiten::lang($d) : Zeiten::kurz($d));
    }

    public static function zeitraum(array $e): string {
        return $e['von'] === $e['bis'] ? self::tag($e['von']) : self::tag($e['von']) . ' – ' . self::tag($e['bis']);
    }

    private static function name(array $e): string {
        return $e['titel'] !== '' ? $e['titel'] : (Zeiten::ARTEN[$e['art']] ?? 'Schließung');
    }

    /** Sätze je Ton; „ihr“ beim persönlichen Ton (Anrede „Liebe Erika“ meint die Praxis), sonst „Sie“. */
    private static function saetze(array $p): array {
        $du = $p['stil'] === 'persoenlich';
        return match ($p['stil']) {
            'persoenlich' => [
                'anrede' => $p['anrede'] . ',',
                'bitte' => 'wir planen gerade unsere Urlaube und würden uns riesig freuen, wenn ihr uns wieder vertreten könntet – gern auch nur an einzelnen Tagen:',
                'dank' => 'Und wie immer: Wenn ihr einmal jemanden braucht, springen wir gern für euch ein.',
                'gruss' => 'Viele liebe Grüße',
            ],
            'foermlich' => [
                'anrede' => 'Sehr geehrte Damen und Herren,',
                'bitte' => 'unsere Praxis ist in den folgenden Zeiten geschlossen. Wir möchten Sie fragen, ob Sie die Vertretung übernehmen können – ganz oder an einzelnen Tagen:',
                'dank' => 'Für Ihre Unterstützung danken wir Ihnen herzlich.',
                'gruss' => 'Mit freundlichen kollegialen Grüßen',
            ],
            default => [
                'anrede' => 'Liebe Kolleginnen und Kollegen,',
                'bitte' => 'für die folgenden Zeiten ist unsere Praxis geschlossen. Wir würden uns sehr freuen, wenn Sie uns vertreten könnten – gern auch nur an einzelnen Tagen:',
                'dank' => 'Umgekehrt springen wir natürlich ebenso gern für Sie ein.',
                'gruss' => 'Herzliche kollegiale Grüße',
            ],
        } + [
            'hzv' => 'Wie bisher geht es dabei auch um unsere HZV-Patientinnen und -Patienten.',
            'mail' => $du ? 'Eine kurze Antwort auf diese Mail reicht: ganz, an welchen Tagen oder leider nicht.' : 'Eine kurze Antwort auf diese E-Mail genügt: ganz, an welchen Tagen oder leider nicht.',
            'online' => ($du ? "Am einfachsten antwortet ihr online – ein Klick je Zeitraum, ohne Anmeldung:\n{{link}}\nOder antwortet einfach auf diese Mail."
                : "Am einfachsten antworten Sie online – ein Klick je Zeitraum, ohne Anmeldung:\n{{link}}\nOder antworten Sie einfach auf diese E-Mail."),
            'fax' => $du ? 'Kreuzt auf dem Bogen einfach an, was passt, und schickt ihn per Fax zurück%s. Ein Stempel ist nicht nötig, euer Name reicht.'
                : 'Kreuzen Sie auf dem Bogen einfach an, was passt, und schicken Sie ihn per Fax zurück%s. Ein Stempel ist nicht nötig, Ihr Name genügt.',
            'frist' => $du ? 'Schön wäre eine Rückmeldung bis %s.' : 'Über eine Rückmeldung bis %s freuen wir uns.',
        ];
    }

    /** Betreff: „Vertretung gesucht: 23.12. – 03.01. und 15.03. – 16.03.“ */
    public static function betreff(array $urlaube): string {
        $z = array_map(fn($e) => Zeiten::spanne($e['von'], $e['bis']), array_slice($urlaube, 0, 3));
        return 'Vertretung gesucht: ' . (count($z) > 1 ? implode(', ', array_slice($z, 0, -1)) . ' und ' . end($z) : ($z[0] ?? '')) . (count($urlaube) > 3 ? ' (und weitere)' : '');
    }

    /**
     * Anschreiben als Text (E-Mail, und die Sätze für den Fax-Bogen). $weg = mail|fax.
     * @return array{betreff:string, text:string}
     */
    public function brief(array $p, array $urlaube, string $weg, string $absender, string $frist, string $praxisName, string $antwortFax = ''): array {
        $s = self::saetze($p);
        $liste = [];
        foreach ($urlaube as $e) {
            $tage = count($this->z->praxistageIn($e));
            $liste[] = '• ' . self::name($e) . ': ' . self::zeitraum($e) . ' (' . $tage . ' ' . ($tage === 1 ? 'Praxistag' : 'Praxistage') . ')'
                . (trim((string)($e['vnotiz'] ?? '')) !== '' ? "\n  Hinweis: " . trim((string)$e['vnotiz']) : '');
        }
        $schluss = [];
        if ($p['hzv']) $schluss[] = $s['hzv'];
        $schluss[] = match ($weg) { 'mail' => $s['mail'], 'online' => "\n\n" . $s['online'] . "\n\n", default => sprintf($s['fax'], $antwortFax !== '' ? ' an ' . $antwortFax : '') };
        if ($frist !== '') $schluss[] = sprintf($s['frist'], self::tag($frist));
        $text = $s['anrede'] . "\n\n" . $s['bitte'] . "\n\n" . implode("\n", $liste) . "\n\n" . trim((string)preg_replace('/ ?\n\n ?/', "\n\n", implode(' ', $schluss))) . "\n\n" . $s['dank'] . "\n\n"
            . $s['gruss'] . "\n" . $absender . "\n" . $praxisName;
        return ['betreff' => self::betreff($urlaube), 'text' => $text];
    }

    /**
     * Fax-Bogen zum Ankreuzen (A4): Kopf mit unserer Praxis, kurzer Brief, je Urlaub „ganz“, „leider nicht“ oder einzelne Praxistage,
     * Notiz und Name der Person, die ausfüllt. Mehrere Urlaube gehen auf weitere Seiten über.
     */
    public function pdf(array $p, array $urlaube, string $absender, string $frist, array $praxis, string $antwortFax = ''): string {
        $pdf = new Pdf();
        $rand = 52.0;
        $breite = Pdf::BREITE - 2 * $rand;
        $s = self::saetze($p);
        $y = Pdf::HOEHE - 60;
        $pdf->text($rand, $y, (string)($praxis['name'] ?? ''), 15, true, self::DUNKEL);
        $adr = trim(implode(' · ', array_filter([(string)($praxis['street'] ?? ''), (string)($praxis['city'] ?? '')])));
        if ($adr !== '') $pdf->text($rand, $y - 16, $adr, 10, false, self::GRAU);
        $y -= 26;
        $pdf->linie($rand, $y, Pdf::BREITE - $rand, $y, 2, self::GRUEN);
        $y -= 30;
        $pdf->text($rand, $y, 'Vertretungsanfrage', 20, true, self::DUNKEL);
        $y -= 20;
        $pdf->text($rand, $y, 'An: ' . $p['name'], 11, false, self::DUNKEL);
        $y -= 15;
        $zurueck = 'Antwort bitte per Fax' . ($antwortFax !== '' ? ' an ' . $antwortFax : '') . ($frist !== '' ? ' bis ' . self::tag($frist) : '');
        $pdf->text($rand, $y, $zurueck, 11, true, self::GRUEN);
        $y -= 26;
        foreach ([$s['anrede'], '', $s['bitte']] as $absatz) {
            if ($absatz === '') { $y -= 4; continue; }
            foreach (Pdf::umbrechen([[$absatz, false]], 11, $breite) as $zeile) { $pdf->zeile($rand, $y, $zeile, 11); $y -= 15; }
        }
        $y -= 10;
        $kreuz = function (float $x, float $yy) use ($pdf): void { $pdf->rechteck($x, $yy - 2, 11, 11, null, self::DUNKEL, 1); };
        foreach ($urlaube as $e) {
            $tage = $this->z->praxistageIn($e);
            $reihen = (int)ceil(max(1, count($tage)) / 6);
            $hoehe = 70 + 18 * $reihen + (trim((string)($e['vnotiz'] ?? '')) !== '' ? 14 : 0);
            if ($y - $hoehe < 150) { $pdf->neueSeite(); $y = Pdf::HOEHE - 60; }
            $pdf->rechteck($rand, $y - $hoehe, $breite, $hoehe, null, self::LINIE, 1);
            $yy = $y - 18;
            $pdf->text($rand + 10, $yy, self::name($e) . ': ' . self::zeitraum($e), 12, true, self::DUNKEL);
            $yy -= 15;
            if (trim((string)($e['vnotiz'] ?? '')) !== '') { $pdf->text($rand + 10, $yy, 'Hinweis: ' . trim((string)$e['vnotiz']), 10, false, self::GRAU); $yy -= 14; }
            $yy -= 6;
            $kreuz($rand + 10, $yy); $pdf->text($rand + 26, $yy, 'Ja, den ganzen Zeitraum', 11);
            $kreuz($rand + 200, $yy); $pdf->text($rand + 216, $yy, 'Leider nicht möglich', 11);
            $yy -= 20;
            $pdf->text($rand + 10, $yy, 'Nur an diesen Tagen:', 11, true, self::DUNKEL);
            $yy -= 18;
            foreach ($tage as $i => $d) {
                $x = $rand + 10 + ($i % 6) * 80;
                if ($i > 0 && $i % 6 === 0) $yy -= 18;
                $kreuz($x, $yy);
                $pdf->text($x + 16, $yy, self::tag($d, false), 10.5);
            }
            $y -= $hoehe + 12;
        }
        if ($y < 150) { $pdf->neueSeite(); $y = Pdf::HOEHE - 60; }
        if ($p['hzv']) { foreach (Pdf::umbrechen([[$s['hzv'], true]], 11, $breite) as $zeile) { $pdf->zeile($rand, $y, $zeile, 11); $y -= 15; } $y -= 8; }
        $y -= 6;
        $pdf->text($rand, $y, 'Notiz für uns (z. B. Sprechzeiten):', 11, true, self::DUNKEL);
        $y -= 26; $pdf->linie($rand, $y, Pdf::BREITE - $rand, $y, 0.8, self::LINIE);
        $y -= 24; $pdf->linie($rand, $y, Pdf::BREITE - $rand, $y, 0.8, self::LINIE);
        $y -= 30;
        $pdf->text($rand, $y, 'Ausgefüllt von (Name):', 11, true, self::DUNKEL);
        $pdf->linie($rand + 140, $y - 3, Pdf::BREITE - $rand, $y - 3, 0.8, self::LINIE);
        $y -= 34;
        foreach (Pdf::umbrechen([[$s['dank'], false]], 11, $breite) as $zeile) { $pdf->zeile($rand, $y, $zeile, 11); $y -= 15; }
        $y -= 8;
        $pdf->text($rand, $y, $s['gruss'], 11);
        $pdf->text($rand, $y - 15, $absender, 11, true, self::DUNKEL);
        return $pdf->ausgabe('Vertretungsanfrage');
    }
    // ---- Online-Antwort über den Fragebogen (Briefkasten): Aufträge im Paket „zeiten“, Stand und Antworten aus dessen Ordner ----

    /** Ordner, in den der Fragebogen Stand und Antworten legt (seine Verbindung „arbeitsplatz“; Gruppe ph-core darf lesen und löschen). */
    public static ?string $ordner = null;
    /** So lange bleibt ein Auftrag im Paket, wenn der Fragebogen nicht antwortet (dann gilt er als gescheitert). */
    public const AUFTRAG_TAGE = 3;

    public static function ordner(): string {
        return self::$ordner ?? (((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz') . '/fragebogen');
    }

    /** Kann der Fragebogen die E-Mail mit Antwortseite übernehmen? (Modul installiert, mit den Verbindungen „zeiten“ und „arbeitsplatz“) */
    public static function fragebogenDa(Modules $m): bool {
        $f = $m->all()['fragebogen'] ?? null;
        if (!is_array($f)) return false;
        $ids = array_column(is_array($f['connections'] ?? null) ? $f['connections'] : [], 'id');
        return in_array('zeiten', $ids, true) && in_array('arbeitsplatz', $ids, true);
    }

    /** @return array<string,array> Aufträge an den Fragebogen (Kennung → Auftrag mit stand wartet|verschickt|fehler) */
    public function auftraege(): array {
        $d = json_decode((string)$this->db->setting('zeiten.mailauftraege'), true);
        return is_array($d) ? array_filter($d, fn($a) => is_array($a) && is_string($a['kennung'] ?? null)) : [];
    }

    private function auftraegeSpeichern(array $a): void {
        // Erledigte nach der Löschfrist weg (null = nichts löschen)
        if (($grenze = (new Fristen($this->db))->grenze('vertretungsanfragen')) !== null) $a = array_filter($a, fn($x) => (int)($x['seit'] ?? 0) > $grenze);
        $this->db->store('zeiten.mailauftraege', json_encode($a, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Auftrag anlegen: Anschreiben mit und ohne Link, Urlaube mit Praxistagen. @return string Kennung */
    public function auftrag(array $p, array $urlaube, string $absender, string $frist, string $praxisName, string $antwortFax): string {
        $kennung = bin2hex(random_bytes(8));
        $mit = $this->brief($p, $urlaube, 'online', $absender, $frist, $praxisName, $antwortFax);
        $ohne = $this->brief($p, $urlaube, 'mail', $absender, $frist, $praxisName, $antwortFax);
        $a = $this->auftraege();
        $a[$kennung] = ['kennung' => $kennung, 'praxis' => $p['id'], 'email' => $p['email'], 'name' => $p['name'], 'von' => $praxisName, 'betreff' => $ohne['betreff'],
            'text' => $ohne['text'], 'text_online' => $mit['text'], 'urlaube' => array_map(fn($e) => ['id' => $e['id'], 'titel' => $e['titel'] !== '' ? $e['titel'] : (Zeiten::ARTEN[$e['art']] ?? ''),
                'zeitraum' => self::zeitraum($e), 'notiz' => trim((string)($e['vnotiz'] ?? '')), 'tage' => $this->z->praxistageIn($e)], $urlaube),
            'seit' => time(), 'stand' => 'wartet', 'online' => false, 'meldung' => ''];
        $this->auftraegeSpeichern($a);
        return $kennung;
    }

    /** Für das Paket „zeiten“: wartende Aufträge (höchstens AUFTRAG_TAGE alt), ohne die Kennung der Praxis. */
    public function fuerPaket(): array {
        $out = [];
        foreach ($this->auftraege() as $a) {
            if ($a['stand'] !== 'wartet' || (int)$a['seit'] < time() - self::AUFTRAG_TAGE * 86400) continue;
            $out[] = array_intersect_key($a, array_flip(['kennung', 'email', 'name', 'von', 'betreff', 'text', 'text_online', 'urlaube'])) + ['praxis' => $a['name']];
        }
        return array_slice($out, 0, 8);   // das Paket ist auf 450 000 Zeichen begrenzt
    }

    /**
     * Stand und Antworten aus dem Ordner des Fragebogens übernehmen (beim Öffnen der Öffnungszeiten und der Startseite):
     * `vertretung-<kennung>.stand.json` = verschickt (online ja/nein) oder Fehler; `vertretung-<kennung>.json` = Antwort der Praxis → in den Urlaub.
     * Liefert true, wenn sich etwas geändert hat (dann neu verteilen). Ungültiges wird gelöscht.
     */
    public function einsammeln(): bool {
        $ordner = self::ordner();
        $dateien = @glob($ordner . '/vertretung-*.json') ?: [];
        if (!$dateien) return false;
        $a = $this->auftraege();
        $geaendert = false;
        foreach ($dateien as $f) {
            $name = basename($f);
            $d = json_decode((string)@file_get_contents($f, false, null, 0, 65536), true);
            @unlink($f);
            if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !isset($a[$d['kennung'] ?? ''])) continue;
            $auftrag = &$a[$d['kennung']];
            if (preg_match('/^vertretung-[0-9a-f]{16}\.stand\.json$/D', $name)) {
                $auftrag['stand'] = ($d['ok'] ?? false) === true ? 'verschickt' : 'fehler';
                $auftrag['online'] = ($d['online'] ?? false) === true;
                $auftrag['meldung'] = is_string($d['meldung'] ?? null) ? mb_substr($d['meldung'], 0, 200) : '';
                $geaendert = true;
            } elseif (preg_match('/^vertretung-[0-9a-f]{16}\.json$/D', $name)) {
                $notiz = trim((is_string($d['notiz'] ?? null) ? mb_substr($d['notiz'], 0, 240) : '') . (is_string($d['name'] ?? null) && trim($d['name']) !== '' ? ' (' . mb_substr(trim($d['name']), 0, 50) . ')' : ''));
                foreach (array_slice(is_array($d['antworten'] ?? null) ? $d['antworten'] : [], 0, 12) as $x) {
                    if (!is_array($x) || !in_array($x['urlaub'] ?? '', array_column($auftrag['urlaube'], 'id'), true)) continue;
                    // Nur Tage, die heute noch Praxistage des Urlaubs sind (der Urlaub kann sich seit der Anfrage geändert haben).
                    $e = $this->z->ereignis((string)$x['urlaub']);
                    $tage = $e ? array_values(array_intersect(array_filter((array)($x['tage'] ?? []), 'is_string'), $this->z->praxistageIn($e))) : [];
                    try {
                        $this->z->antwortEintragen((string)$x['urlaub'], $auftrag['praxis'], (string)($x['stand'] ?? ''), $tage, $notiz, 'mail', true);
                    } catch (Problem) { /* Urlaub inzwischen geändert oder gelöscht: diese Antwort bleibt offen, die Praxis trägt sie von Hand ein */ }
                }
                $auftrag['stand'] = 'beantwortet';
                $geaendert = true;
            }
            unset($auftrag);
        }
        if ($geaendert) $this->auftraegeSpeichern($a);
        return $geaendert;
    }

    /** Neue Antworten (noch nicht in der Übersicht angesehen). */
    public function neueAntworten(): int {
        $n = 0;
        foreach ($this->urlaube() as $e) foreach (Zeiten::anfragen($e) as $x) if (($x['neu'] ?? false) === true) $n++;
        return $n;
    }
}
