<?php
declare(strict_types=1);
namespace KienzleSono;

/**
 * Fertiger Befund: PDF bauen, an T2med übertragen (Dokument und Akteneintrag) und alles im Netzwerkordner ablegen.
 * Ordner im Netzwerk: <Unterordner>/<Patientennummer>/<JJJJ-MM-TT>_<Art>_<Auftrag>; Dateinamen ohne Patientendaten.
 */
final class Uebertragung {
    public const ORDNER_ART = ['abdomen' => 'Abdomen', 'urogenital' => 'Urogenital', 'carotis' => 'Carotis', 'echo' => 'Echo', 'venen' => 'Beinvenen', 'schilddruese' => 'Schilddruese', 'frei' => 'Sono'];
    public const JE_LAUF = 60;

    public static function untersucher(\KienzleModul $k, array $s): string {
        $wer = $s['uebertragen_von'] !== '' ? $s['uebertragen_von'] : ($s['befund_von'] !== '' ? $s['befund_von'] : $k->name());
        return $wer !== '' ? 'Untersucht und befundet von ' . $wer : '';
    }

    /** Gewähltes PDF-Layout (Einstellungen → Befund-PDF); Vorgabe „Ergebnis zuerst“. */
    public static function layout(): string {
        $l = Speicher::wert('pdf_layout', 'c');
        return isset(Pdf::LAYOUTS[$l]) ? $l : 'c';
    }

    /** Praxislogo für den Briefkopf aus der Basis (Einrichtung → Praxisdaten) als Bilddaten; '' = keines. */
    public static function logo(\KienzleModul $k): string {
        $l = $k->verbindung('briefkopf');
        $roh = is_string($l['daten'] ?? null) ? base64_decode($l['daten'], true) : false;
        return is_string($roh) ? $roh : '';
    }

    /** Befund-PDF der Untersuchung mit den gewählten Bildern. */
    public static function pdf(\KienzleModul $k, array $s, ?array $befund = null): string {
        $befund ??= Studien::befund($k, $s);
        $bilder = [];
        foreach (Studien::bilder((int)$s['id']) as $b) {
            if (!(int)$b['pdf']) continue;
            $p = Studien::datei($b);
            if ($p !== null) $bilder[] = ['pfad' => $p, 'titel' => 'Bild ' . (int)$b['nr']];
        }
        $praxis = $k->praxis();
        $g = (int)$s['geraet'] ? Geraete::eins((int)$s['geraet']) : null;
        return Pdf::befund($s, Bausteine::text($s['art'], $befund), $bilder, ['praxis' => $praxis['name'], 'zeilen' => [trim($praxis['street'] . ($praxis['city'] !== '' ? ', ' . $praxis['city'] : ''), ', '), $praxis['contact']],
            'logo' => self::logo($k), 'layout' => self::layout()],
            self::untersucher($k, $s), $g['name'] ?? '');
    }

    /** Die fürs PDF gewählten Bilder als mehrseitige TIFF-Datei (eine Seite je Bild); null, wenn keines gewählt oder lesbar ist. */
    public static function tiff(array $s): ?string {
        $pfade = [];
        foreach (Studien::bilder((int)$s['id']) as $b) {
            if (!(int)$b['pdf']) continue;
            $p = Studien::datei($b);
            if ($p !== null) $pfade[] = $p;
        }
        return Tiff::ausDateien($pfade);
    }

    private static function pdfMerken(int $id, string $pdf): void {
        $o = Studien::ordner($id);
        if (!is_dir($o)) mkdir($o, 0700, true);
        file_put_contents($o . '/befund.pdf', $pdf);
        @chmod($o . '/befund.pdf', 0600);
    }

    public static function pdfDatei(int $id): ?string {
        $p = Studien::ordner($id) . '/befund.pdf';
        return is_file($p) ? $p : null;
    }

    /** Kennung des Patienten für „schon gesendet“ (ohne Namen). */
    public static function patientKennung(array $s): string {
        if ((string)$s['nummer'] !== '') return 'n:' . $s['nummer'];
        return (string)$s['pid'] !== '' ? 'p:' . $s['pid'] : 'h:' . hash('sha256', mb_strtolower((string)$s['name']) . '|' . $s['geburtsdatum']);
    }

    /** Wann ging diese Dauerdiagnose für den Patienten schon an T2med? 0 = noch nie. */
    public static function dauerSeit(array $s, string $icd): int {
        $q = Speicher::pdo()->prepare("SELECT MIN(zeit) FROM gesendet WHERE patient = ? AND art = 'dx' AND schluessel = ? AND rel = 'dauerhaft'");
        $q->execute([self::patientKennung($s), $icd]);
        return (int)$q->fetchColumn();
    }

    /**
     * Was mit dem Akteneintrag noch an T2med geht: gewählte Diagnosen (Dauerdiagnosen nur beim ersten Mal je Patient, keine doppelt je Untersuchung)
     * und das Procedere (nicht derselbe Text zweimal je Untersuchung). @return array{diagnosen:list<array>,procedere:string}
     */
    public static function offen(array $s, array $befund): array {
        $pdo = Speicher::pdo();
        $war = $pdo->prepare('SELECT 1 FROM gesendet WHERE studie = ? AND art = ? AND schluessel = ?');
        $dx = [];
        foreach (Bausteine::diagnosen($s['art'], $befund) as $d) {
            if (!$d['an']) continue;
            $war->execute([$s['id'], 'dx', $d['icd']]);
            if ($war->fetchColumn() || ($d['rel'] === 'dauerhaft' && self::dauerSeit($s, $d['icd']))) continue;
            $dx[] = $d;
        }
        $proc = trim((string)($befund['procedere'] ?? ''));
        if ($proc !== '') {
            $war->execute([$s['id'], 'proc', sha1($proc)]);
            if ($war->fetchColumn()) $proc = '';
        }
        return ['diagnosen' => $dx, 'procedere' => $proc];
    }

    /** Kann diese Untersuchung jetzt an T2med gehen? '' = ja, sonst der Grund in Worten. */
    public static function hindernis(\KienzleModul $k, array $s, ?int $jetzt = null): string {
        if ($s['kontext'] === '') return 'Diese Untersuchung wurde nicht aus T2med gestartet. Bitte den Patienten in T2med öffnen und dort „Sono“ anklicken – die Untersuchung wird dann zugeordnet.';
        $p = Start::patient($s['kontext'], $jetzt);
        if ($p === null) return 'Die Verbindung zur Patientenakte ist abgelaufen (nach 4 Stunden). Bitte den Patienten in T2med öffnen und dort erneut „Sono“ anklicken.';
        if (($s['pid'] !== '' && (string)$p['pid'] !== $s['pid']) || ($s['nummer'] !== '' && (string)$p['nummer'] !== $s['nummer'])) return 'Die geöffnete Patientenakte gehört zu einem anderen Patienten.';
        return '';
    }

    /**
     * Befund abschließen. $t2med = an T2med senden ($teile: 'pdf', 'eintrag'); sonst nur abschließen (PDF bleibt im Modul und im Netzwerkordner).
     * Das Dokument wird nie doppelt geschickt (dok_ok, ebenso die Bilder-TIFF: tiff_ok, nur mit Einstellung „akte_tiff“); scheitert der Akteneintrag, bleibt die Untersuchung offen und der Knopf schickt nur ihn erneut.
     */
    public static function abschliessen(\KienzleModul $k, Fhir $fhir, int $id, string $wer, bool $t2med, array $teile = ['pdf', 'eintrag'], ?int $jetzt = null): void {
        $jetzt ??= time();
        $s = Studien::eins($id);
        if (!$s || !in_array($s['status'], ['bilder', 'befund', 'warteliste'], true)) throw new \InvalidArgumentException('Diese Untersuchung lässt sich nicht (mehr) abschließen.');
        $befund = Studien::befund($k, $s);
        Studien::befundSpeichern($k, $id, $befund, $s['befund_von'] !== '' ? $s['befund_von'] : $wer, $jetzt);
        $s = Studien::eins($id);
        $s['uebertragen_von'] = $wer;
        $pdf = self::pdf($k, $s, $befund);
        $pdo = Speicher::pdo();
        if ($t2med) {
            $grund = self::hindernis($k, $s, $jetzt);
            if ($grund !== '') throw new \RuntimeException($grund);
            $token = Start::token($k, $s['kontext'], $jetzt);
            if ($token === null) throw new \RuntimeException('Die Verbindung zur Patientenakte ist abgelaufen. Bitte in T2med erneut „Sono“ anklicken.');
            $zeit = (int)($s['bilder_zeit'] ?: $s['erstellt']);
            $titel = Bausteine::text($s['art'], $befund)['titel'];
            try {
                if (in_array('pdf', $teile, true) && !(int)$s['dok_ok']) {
                    $fhir->dokumentAblegen($s['kontext'], $token, $pdf, $titel . ' ' . date('d.m.Y', $zeit), $jetzt);
                    $pdo->prepare('UPDATE studien SET dok_ok = 1 WHERE id = ?')->execute([$id]);
                }
                if (in_array('pdf', $teile, true) && !(int)$s['tiff_ok'] && Speicher::wert('akte_tiff') === '1' && ($tiff = self::tiff($s)) !== null) {
                    $fhir->bilderAblegen($s['kontext'], $token, $tiff, $titel . ' Bilder ' . date('d.m.Y', $zeit), $jetzt);
                    $pdo->prepare('UPDATE studien SET tiff_ok = 1 WHERE id = ?')->execute([$id]);
                }
                if (in_array('eintrag', $teile, true)) {
                    $kuerzel = Speicher::wert('akte_kuerzel', 'SONO');
                    $mehr = self::offen($s, $befund);
                    $fhir->eintragAblegen($s['kontext'], $token, $kuerzel, Bausteine::akte($s['art'], $befund, Speicher::wert('akte_umfang', 'voll'), date('d.m.Y', $zeit)), $jetzt, $mehr['diagnosen'], $mehr['procedere']);
                    $merken = $pdo->prepare('INSERT INTO gesendet (studie, patient, art, schluessel, rel, zeit) VALUES (?, ?, ?, ?, ?, ?)');
                    foreach ($mehr['diagnosen'] as $d) $merken->execute([$id, self::patientKennung($s), 'dx', $d['icd'], $d['rel'], $jetzt]);
                    if ($mehr['procedere'] !== '') $merken->execute([$id, self::patientKennung($s), 'proc', sha1($mehr['procedere']), '', $jetzt]);
                }
            } catch (\Throwable $e) {
                $pdo->prepare('UPDATE studien SET fehler = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 300), $id]);
                throw new \RuntimeException($e->getMessage());
            }
        }
        self::pdfMerken($id, $pdf);
        $pdo->prepare("UPDATE studien SET status = 'uebertragen', uebertragen = ?, uebertragen_von = ?, fehler = '', kontext = ?, pdf_abgelegt = 0 WHERE id = ?")
            ->execute([$jetzt, mb_substr($wer, 0, 80), $t2med ? $s['kontext'] : '', $id]);
    }

    /** Abgeschlossene Untersuchung wieder öffnen (z. B. Tippfehler). In T2med bleibt, was schon dort ist; beim erneuten Senden kommt ein weiteres Dokument dazu. */
    public static function oeffnen(int $id): void {
        $s = Studien::eins($id);
        if (!$s || $s['status'] !== 'uebertragen' || $s['quelle'] === 'import') throw new \InvalidArgumentException('Diese Untersuchung lässt sich nicht wieder öffnen.');
        Speicher::pdo()->prepare("UPDATE studien SET status = 'befund', dok_ok = 0, tiff_ok = 0, uebertragen = 0 WHERE id = ?")->execute([$id]);
    }

    public static function unterordner(array $s): string {
        $praefix = trim((string)preg_replace('~[^A-Za-z0-9ÄÖÜäöüß _./-]+~u', '', Speicher::wert('ablage_ordner', 'Sono')), '/ ');
        $praefix = implode('/', array_filter(explode('/', $praefix), static fn($t) => $t !== '' && $t !== '.' && $t !== '..'));
        $nummer = preg_match('/^[A-Za-z0-9]{1,32}$/D', (string)$s['nummer']) ? $s['nummer'] : 'ohne-Nummer';
        $zeit = (int)($s['bilder_zeit'] ?: $s['erstellt']);
        return ($praefix !== '' ? $praefix . '/' : '') . $nummer . '/' . date('Y-m-d', $zeit) . '_' . (self::ORDNER_ART[$s['art']] ?? 'Sono') . '_' . preg_replace('/[^A-Za-z0-9]/', '', (string)$s['nr']);
    }

    /**
     * Neue Bilder, Filme und Befund-PDFs an den Netzwerkordner geben (Verbindung „ablage“ der Basis). Läuft im Hintergrund (lib/haken.php ablage).
     * Untersuchungen ohne Patientennummer warten, bis sie zugeordnet oder abgeschlossen sind. @return int Zahl der übergebenen Dateien
     */
    public static function ablage(\KienzleModul $k, ?int $jetzt = null): int {
        $ziel = Speicher::wert('ablage_ziel');
        $a = $k->verbindung('ablage');
        if ($ziel === '' || !$a || !in_array($ziel, array_column((array)($a['ziele'] ?? []), 'id'), true)) return 0;
        $jetzt ??= time();
        $pdo = Speicher::pdo();
        $n = 0;
        $q = $pdo->query("SELECT b.* FROM bilder b JOIN studien s ON s.id = b.studie WHERE b.abgelegt = 0 AND s.quelle != 'import' AND s.status != 'abgebrochen' AND (s.nummer != '' OR s.status = 'uebertragen' OR s.bilder_zeit < " . ($jetzt - 86400) . ') ORDER BY b.id LIMIT ' . self::JE_LAUF);
        foreach ($q->fetchAll() as $b) {
            $s = Studien::eins((int)$b['studie']);
            $datum = (new \DateTimeImmutable())->setTimestamp((int)($s['bilder_zeit'] ?: $s['erstellt']));
            $voll = Studien::datei($b);
            $film = $b['film'] !== '' ? Studien::datei($b, 'film') : null;
            if ($voll !== null && ($b['art'] !== 'clip' || $film === null)) $k->ablegen($ziel, (string)file_get_contents($voll), sprintf('Bild-%03d%s.jpg', (int)$b['nr'], self::teil($b)), self::unterordner($s), $datum);
            if ($film !== null) $k->ablegen($ziel, (string)file_get_contents($film), sprintf('Clip-%03d.mp4', (int)$b['nr']), self::unterordner($s), $datum);
            $pdo->prepare('UPDATE bilder SET abgelegt = ? WHERE id = ?')->execute([$jetzt, $b['id']]);
            $n++;
        }
        foreach ($pdo->query("SELECT * FROM studien WHERE status = 'uebertragen' AND pdf_abgelegt = 0 AND quelle != 'import' LIMIT 20")->fetchAll() as $s) {
            $p = self::pdfDatei((int)$s['id']);
            if ($p !== null) {
                $k->ablegen($ziel, (string)file_get_contents($p), 'Befund.pdf', self::unterordner($s), (new \DateTimeImmutable())->setTimestamp((int)($s['bilder_zeit'] ?: $s['erstellt'])));
                $n++;
            }
            $pdo->prepare('UPDATE studien SET pdf_abgelegt = ? WHERE id = ?')->execute([$jetzt, $s['id']]);
        }
        return $n;
    }

    /** Einzelbilder aus einem Clip heißen „Bild-003-02.jpg“. */
    private static function teil(array $b): string { return preg_match('/^\d+-(\d+)\.jpg$/D', (string)$b['datei'], $m) ? '-' . sprintf('%02d', (int)$m[1]) : ''; }
}
