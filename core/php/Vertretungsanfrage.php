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
        $schluss[] = $weg === 'mail' ? $s['mail'] : sprintf($s['fax'], $antwortFax !== '' ? ' an ' . $antwortFax : '');
        if ($frist !== '') $schluss[] = sprintf($s['frist'], self::tag($frist));
        $text = $s['anrede'] . "\n\n" . $s['bitte'] . "\n\n" . implode("\n", $liste) . "\n\n" . implode(' ', $schluss) . "\n\n" . $s['dank'] . "\n\n"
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
}
