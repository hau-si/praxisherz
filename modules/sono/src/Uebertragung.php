<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Fertiger Befund: PDF bauen, an T2med übertragen (Dokument und Akteneintrag) und alles im Netzwerkordner ablegen.
 * Ordner im Netzwerk: <Unterordner>/<Patientennummer>/<JJJJ-MM-TT>_<Art>_<Auftrag>; Dateinamen ohne Patientendaten.
 */
final class Uebertragung {
    public const ORDNER_ART = ['abdomen' => 'Abdomen', 'urogenital' => 'Urogenital', 'carotis' => 'Carotis', 'echo' => 'Echo', 'venen' => 'Beinvenen', 'schilddruese' => 'Schilddruese', 'thorax' => 'Thorax', 'aorta' => 'Aortenscreening', 'frei' => 'Sono'];
    public const JE_LAUF = 60;

    public static function untersucher(\PraxisherzModul $k, array $s): string {
        $wer = $s['uebertragen_von'] !== '' ? $s['uebertragen_von'] : ($s['befund_von'] !== '' ? $s['befund_von'] : $k->name());
        return $wer !== '' ? 'Untersucht und befundet von ' . $wer : '';
    }

    /** Gewähltes PDF-Layout (Einstellungen → Befund-PDF); Vorgabe „Ergebnis zuerst“. */
    public static function layout(): string {
        $l = Speicher::wert('pdf_layout', 'c');
        return isset(Pdf::LAYOUTS[$l]) ? $l : 'c';
    }

    /** Praxislogo für den Briefkopf aus der Basis (Einrichtung → Praxisdaten) als Bilddaten; '' = keines. */
    public static function logo(\PraxisherzModul $k): string {
        $l = $k->verbindung('briefkopf');
        $roh = is_string($l['daten'] ?? null) ? base64_decode($l['daten'], true) : false;
        return is_string($roh) ? $roh : '';
    }

    /** Befund-PDF der Untersuchung mit den gewählten Bildern. */
    public static function pdf(\PraxisherzModul $k, array $s, ?array $befund = null): string {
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

    /**
     * Beispiel-Befund in einem der drei Aussehen (Einstellungen → Befund-PDF): erfundener Patient, gezeichnete Bilder,
     * Briefkopf und Logo der Praxis. Liest und schreibt keine Untersuchung.
     */
    public static function beispielPdf(\PraxisherzModul $k, string $layout): string {
        $ordner = Speicher::$data . '/beispiel';
        if (!is_dir($ordner)) @mkdir($ordner, 0700, true);
        $bilder = [];
        for ($n = 1; $n <= 3; $n++) {
            $pfad = $ordner . '/b' . $n . '.jpg';
            if (!is_file($pfad) && function_exists('imagecreatetruecolor')) {
                $i = imagecreatetruecolor(640, 480);
                imagefilledrectangle($i, 0, 0, 639, 479, imagecolorallocate($i, 12, 14, 16));
                for ($r = 420; $r > 40; $r -= 6) {
                    $g = 40 + (($r * 7 + $n * 53) % 90);
                    imagefilledarc($i, 320, 30, $r * 2, $r * 2, 50, 130, imagecolorallocate($i, $g, $g, $g), IMG_ARC_PIE);
                }
                imagefilledellipse($i, 250 + $n * 40, 250, 150 - $n * 20, 100, imagecolorallocate($i, 22, 24, 26));
                imagestring($i, 3, 12, 10, 'Beispiel ' . $n, imagecolorallocate($i, 200, 200, 200));
                imagejpeg($i, $pfad, 80);
            }
            if (is_file($pfad)) $bilder[] = ['pfad' => $pfad, 'titel' => 'Bild ' . $n];
        }
        $s = ['name' => 'Max Mustermann', 'geburtsdatum' => '1970-04-01', 'nummer' => '12345', 'nr' => 'S-BEISPIEL', 'bilder_zeit' => 0, 'erstellt' => time()];
        $text = ['titel' => Bausteine::vorlage('abdomen')['titel'], 'werte' => [['Leber (MCL)', '13,5 cm'], ['Milz Länge', '10,2 cm'], ['Niere rechts Länge', '10,8 cm'], ['Niere links Länge', '11,1 cm'], ['Aorta Durchmesser', '1,8 cm']],
            'zeilen' => [['Leber', 'Normal groß, glatt begrenzt, Echomuster homogen verdichtet.'], ['Gallenblase', 'Zartwandig, steinfrei.'], ['Pankreas', 'Soweit einsehbar unauffällig.'],
                ['Milz', 'Normal groß, homogen.'], ['Nieren', 'Beidseits normal groß, kein Harnstau, keine Konkremente.'], ['Aorta', 'Normal weit.']],
            'beurteilung' => 'Steatosis hepatis. Sonst unauffälliger Befund der Oberbauchorgane.', 'diagnosen' => ['Fettleber (K76.0 G, Dauerdiagnose)'], 'procedere' => 'Kontrolle in 12 Monaten.'];
        $praxis = $k->praxis();
        return Pdf::befund($s, $text, $bilder, ['praxis' => $praxis['name'], 'zeilen' => [trim($praxis['street'] . ($praxis['city'] !== '' ? ', ' . $praxis['city'] : ''), ', '), $praxis['contact']],
            'logo' => self::logo($k), 'layout' => isset(Pdf::LAYOUTS[$layout]) ? $layout : 'c'], 'Untersucht und befundet von Dr. med. Erika Beispiel', 'Beispielgerät');
    }

    /** Die fürs PDF gewählten Bilder als mehrseitige TIFF-Datei (eine Seite je Bild); null, wenn keines gewählt oder lesbar ist. */
    public static function tiff(array $s): ?string {
        return Tiff::ausDateien(array_column(self::gewaehlt($s), 'pfad'));
    }

    /** Die fürs PDF gewählten Bilder als eigenes PDF (eine Seite je Bild, dokumentierter Weg über DocumentReference); null ohne Bild. */
    public static function bilderPdf(array $s, string $titel): ?string {
        $geb = Studien::datumText((string)$s['geburtsdatum']);
        return Pdf::bilderSeiten(self::gewaehlt($s), $titel, $s['name'] . ($geb !== '' ? ', geb. ' . $geb : '') . ' · Auftrag ' . $s['nr']);
    }

    /** @return list<array{pfad:string,titel:string}> die fürs PDF gewählten, lesbaren Bilder */
    private static function gewaehlt(array $s): array {
        $aus = [];
        foreach (Studien::bilder((int)$s['id']) as $b) {
            if (!(int)$b['pdf']) continue;
            $p = Studien::datei($b);
            if ($p !== null) $aus[] = ['pfad' => $p, 'titel' => 'Bild ' . (int)$b['nr']];
        }
        return $aus;
    }

    /** Wie die gewählten Bilder zusätzlich in die Akte gehen: '' = nur im Befund-PDF, pdf = eigenes Bilder-PDF, tiff = mehrseitiges TIFF. */
    public const BILDER = ['' => 'Nur im Befund-PDF', 'pdf' => 'Zusätzlich als eigenes PDF (eine Seite je Bild)', 'tiff' => 'Zusätzlich als TIFF-Datei (eine Seite je Bild)'];

    public static function bilderArt(): string {
        $w = Speicher::wert('akte_bilder', '');
        return isset(self::BILDER[$w]) ? $w : '';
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
        $q = Speicher::pdo()->prepare("SELECT MIN(zeit) FROM gesendet WHERE patient = ? AND art = 'dx' AND schluessel = ? AND rel = 'dauerhaft' AND zeit >= CAST(? AS INTEGER)");
        // Davor gehörte die Patientennummer jemand anderem (method_exists: ältere Basis)
        $q->execute([self::patientKennung($s), $icd, method_exists('PraxisherzPatienten', 'nummerSeit') ? \PraxisherzPatienten::nummerSeit((string)$s['nummer']) : 0]);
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

    /**
     * Ablegen ohne Aufruf aus der Akte (Device Flow, geschaltet in der Basis: Einrichtung → T2med → Zugang je Modul): Zugang der
     * Basis, wenn sie einen gibt und die Untersuchung Patientennummer, Nachname und Geburtsdatum hat; sonst null.
     */
    public static function ohneAkte(\PraxisherzModul $k, array $s): ?array {
        if (!method_exists(Fhir::class, 'kontextOhneAkte')) return null;
        if (trim((string)$s['nummer']) === '' || trim((string)$s['nachname']) === '' || Studien::datum((string)$s['geburtsdatum']) === null) return null;
        return $k->t2medZugang(60);
    }

    /** Kann diese Untersuchung jetzt an T2med gehen (Aufruf aus der Akte, Device Flow oder GDT)? '' = ja, sonst der Grund in Worten. */
    public static function hindernis(\PraxisherzModul $k, array $s, ?int $jetzt = null): string {
        $grund = self::hindernisAkte($s, $jetzt);
        if ($grund === '' || str_contains($grund, 'anderen Patienten')) return $grund;
        // fehlt nur der (gültige) Aufruf aus der Akte, geht es auch über den Device Flow oder per GDT nach Patientennummer
        if (trim((string)$s['nachname']) !== '' && \PraxisherzRueckweg::moeglich($k, ['patient' => self::patientFuerT2med($s)]) !== []) return '';
        return \PraxisherzGdt::an($k) ? 'Ohne Patientennummer geht der Befund nicht per GDT an T2med. Bitte den Patienten in T2med öffnen und dort „Sono“ aufrufen.' : $grund;
    }

    /** Patient der Untersuchung für die Kette der Basis: Nummer und T2med-ID aus dem Aufruf bzw. Verzeichnis, Geburtsdatum als JJJJ-MM-TT. */
    private static function patientFuerT2med(array $s): array {
        return ['pid' => (string)$s['pid'], 'nummer' => trim((string)$s['nummer']), 'nachname' => (string)$s['nachname'], 'vorname' => (string)$s['vorname'],
            'geburtsdatum' => (string)(Studien::datum((string)$s['geburtsdatum']) ?? ''), 'geschlecht' => ['m' => 'male', 'w' => 'female', 'd' => 'other'][(string)($s['geschlecht'] ?? '')] ?? 'unknown'];
    }

    /** Hindernis allein nach dem Aufruf aus der Akte (Kontext). */
    private static function hindernisAkte(array $s, ?int $jetzt = null): string {
        if ($s['kontext'] === '') return 'Diese Untersuchung wurde nicht aus T2med gestartet. Bitte den Patienten in T2med öffnen und dort „Sono“ anklicken – die Untersuchung wird dann zugeordnet.';
        $p = Start::patient($s['kontext'], $jetzt);
        if ($p === null) return 'Die Verbindung zur Patientenakte ist abgelaufen (nach 4 Stunden). Bitte den Patienten in T2med öffnen und dort erneut „Sono“ anklicken.';
        if (($s['pid'] !== '' && (string)$p['pid'] !== $s['pid']) || ($s['nummer'] !== '' && (string)$p['nummer'] !== $s['nummer'])) return 'Die geöffnete Patientenakte gehört zu einem anderen Patienten.';
        return '';
    }

    /**
     * Befund abschließen. $t2med = an T2med senden ($teile: 'pdf', 'eintrag'); sonst nur abschließen (PDF bleibt im Modul und im Netzwerkordner).
     * Das Dokument wird nie doppelt geschickt (dok_ok, ebenso die zusätzlichen Bilder als PDF oder TIFF: tiff_ok, nur mit Einstellung „akte_bilder“); scheitert der Akteneintrag, bleibt die
     * Untersuchung offen und der Knopf schickt nur ihn erneut. Bricht der Vorgang mittendrin ab oder antwortet T2med nicht, hält die Spalte „marke“ (\PraxisherzMarke) fest, was offen ist:
     * Dann geht nichts hinaus, bis jemand in T2med nachgesehen hat (nachgesehen()). Wege: PraxisherzRueckweg (Aufruf, Device Flow, GDT); „akte_weg“ sagt, wie es hineinkam.
     */
    public static function abschliessen(\PraxisherzModul $k, Fhir $fhir, int $id, string $wer, bool $t2med, array $teile = ['pdf', 'eintrag'], ?int $jetzt = null): void {
        $jetzt ??= time();
        $s = Studien::eins($id);
        if (!$s || !in_array($s['status'], ['bilder', 'befund', 'warteliste'], true)) throw new \InvalidArgumentException('Diese Untersuchung lässt sich nicht (mehr) abschließen.');
        $befund = Studien::befund($k, $s);
        Studien::befundSpeichern($k, $id, $befund, $s['befund_von'] !== '' ? $s['befund_von'] : $wer, $jetzt, ['fenster' => $befund['fenster'] ?? '']);
        $s = Studien::eins($id);
        $s['uebertragen_von'] = $wer;
        $pdf = self::pdf($k, $s, $befund);
        $pdo = Speicher::pdo();
        $weg = '';
        if ($t2med) {
            // Steht nach „Ja“ schon alles in der Akte, braucht es keinen Zugang mehr
            $marke = self::marke($s);
            $da = $teile && !array_filter($teile, static fn(string $t): bool => !$marke->steht($t === 'pdf' ? 'Befund-PDF' : 'Akteneintrag') && !($t === 'pdf' && (int)$s['dok_ok']));
            $grund = $da ? '' : self::hindernis($k, $s, $jetzt);
            if ($grund !== '') throw new \RuntimeException($grund);
            try {
                $r = self::inDieAkte($k, $fhir, $s, $befund, $pdf, $teile, $jetzt, $marke);
                if ($r !== null) {
                    $weg = $r['text'];
                    if ($r['weg'] === 'geraet') $s['kontext'] = Start::ohneAkte($r['kontext'], $r['patient'], $jetzt);
                }
            } catch (\Throwable $e) {
                if ($e->getMessage() !== \PraxisherzMarke::LAEUFT && $marke->abgebrochen($jetzt) && !$e instanceof \RuntimeException) $e = new \RuntimeException(\PraxisherzMarke::HINWEIS);
                $pdo->prepare('UPDATE studien SET fehler = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 300), $id]);
                throw new \RuntimeException($e->getMessage());
            }
        }
        self::pdfMerken($id, $pdf);
        $pdo->prepare("UPDATE studien SET status = 'uebertragen', uebertragen = ?, uebertragen_von = ?, fehler = '', kontext = ?, akte_weg = ?, pdf_abgelegt = 0, marke = '' WHERE id = ?")
            ->execute([$jetzt, mb_substr($wer, 0, 80), $t2med ? $s['kontext'] : '', mb_substr($weg, 0, 600), $id]);
    }

    /** Was von dieser Untersuchung sicher in der Akte steht und was offen ist; gespeichert wird nur, wenn niemand anders dazwischenkam. */
    public static function marke(array $s): \PraxisherzMarke {
        $id = (int)$s['id'];
        return new \PraxisherzMarke((string)($s['marke'] ?? ''), static function (string $neu, string $alt) use ($id): bool {
            $q = Speicher::pdo()->prepare('UPDATE studien SET marke = ? WHERE id = ? AND marke = ?');
            $q->execute([$neu, $id, $alt]);
            return $q->rowCount() === 1;
        });
    }

    /** Jemand hat in T2med nachgesehen („Steht der Eintrag in T2med?“): Ja = gilt als geschrieben, Nein = genau dieser Teil geht noch einmal hinaus. Danach wird wie gewählt abgeschlossen. */
    public static function nachgesehen(\PraxisherzModul $k, Fhir $fhir, int $id, string $wer, bool $steht, string $kennung, ?int $jetzt = null): void {
        $s = Studien::eins($id);
        if (!$s || !in_array($s['status'], ['bilder', 'befund', 'warteliste'], true)) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
        $marke = self::marke($s);
        $marke->beantworten($steht, $kennung, $jetzt);
        Speicher::pdo()->prepare("UPDATE studien SET fehler = '' WHERE id = ?")->execute([$id]);
        self::abschliessen($k, $fhir, $id, $wer, true, array_keys(array_filter(['pdf' => $marke->kennt('Befund-PDF') || (int)$s['dok_ok'], 'eintrag' => $marke->kennt('Akteneintrag')])), $jetzt);
    }

    /**
     * Befund in die Akte über die gemeinsame Kette der Basis (PraxisherzRueckweg): Aufruf aus T2med, sonst Device Flow, sonst GDT. Jeder Teil wird für
     * sich gemerkt (dok_ok, tiff_ok, gesendet). Per GDT gehen PDF und Text (mit Diagnosen und Procedere im Text); kodierte Diagnosen und die
     * zusätzlichen Bilder kann GDT nicht. Lehnt T2med die zusätzlichen Bilder ab, bleibt es beim Hinweis (sie sind auch im Befund-PDF). null = nichts zu senden.
     */
    private static function inDieAkte(\PraxisherzModul $k, Fhir $fhir, array $s, array $befund, string $pdf, array $teile, int $jetzt, \PraxisherzMarke $marke): ?array {
        $pdo = Speicher::pdo();
        $id = (int)$s['id'];
        $zeit = (int)($s['bilder_zeit'] ?: $s['erstellt']);
        $text = Bausteine::text($s['art'], $befund);
        $titel = $text['titel'];
        $a = [];
        if (in_array('pdf', $teile, true)) {
            $a[] = ['name' => 'Befund-PDF', 'haupt' => true, 'steht' => (bool)(int)$s['dok_ok'], 'gdt' => ['pdf' => $pdf],
                'fhir' => static fn(Fhir $f, string $x, string $t) => $f->dokumentAblegen($x, $t, $pdf, $titel . ' ' . date('d.m.Y', $zeit), $jetzt),
                'gesichert' => static fn() => $pdo->prepare('UPDATE studien SET dok_ok = 1 WHERE id = ?')->execute([$id])];
            // Bilder zusätzlich (Einstellung „akte_bilder“); tiff_ok merkt beide Arten, damit nichts doppelt kommt
            $art = !(int)$s['tiff_ok'] ? self::bilderArt() : '';
            $bildTitel = $titel . ' Bilder ' . date('d.m.Y', $zeit);
            $bilder = $art === 'pdf' ? self::bilderPdf($s, $bildTitel) : ($art === 'tiff' ? self::tiff($s) : null);
            if ($bilder !== null) $a[] = ['name' => 'Bilder als eigenes Dokument', 'zusatz' => true, 'gdt' => null,
                'fhir' => static fn(Fhir $f, string $x, string $t) => $art === 'pdf' ? $f->dokumentAblegen($x, $t, $bilder, $bildTitel, $jetzt) : $f->bilderAblegen($x, $t, $bilder, $bildTitel, $jetzt),
                'gesichert' => static fn() => $pdo->prepare('UPDATE studien SET tiff_ok = 1 WHERE id = ?')->execute([$id])];
        }
        if (in_array('eintrag', $teile, true)) {
            $kuerzel = Speicher::wert('akte_kuerzel', 's');
            $umfang = Speicher::wert('akte_umfang', 'voll');
            $mehr = self::offen($s, $befund);
            // Leistung: mit eigenem Kürzel als eigene Freitextzeile, sonst als abgesetzte Zeile im Sono-Eintrag
            $lk = Speicher::wert('leistung_kuerzel', Bausteine::LEISTUNG_KUERZEL);
            $leistung = $text['leistung'];
            $weitere = $text['anamnese'] !== '' ? [['art' => 'anamnese', 'kuerzel' => '', 'text' => $text['anamnese']]] : [];   // Anamnese immer als eigene Zeile
            if ($lk !== '' && $leistung) $weitere[] = ['kuerzel' => $lk, 'text' => $leistung['text']];
            $akte = Bausteine::akte($s['art'], $befund, $umfang, date('d.m.Y', $zeit), $lk === '', false);
            $gdt = Bausteine::akte($s['art'], $befund, $umfang, date('d.m.Y', $zeit), true, true);
            foreach ($mehr['diagnosen'] as $d) $gdt .= "\nDiagnose: " . $d['icd'] . ' ' . ($d['text'] ?? '');
            if ($mehr['procedere'] !== '') $gdt .= "\nProcedere: " . $mehr['procedere'];
            $a[] = ['name' => 'Akteneintrag', 'gdt' => ['text' => $gdt], 'nicht' => $mehr['diagnosen'] ? 'kodierte Diagnosen (stehen nur im Text)' : '',
                'fhir' => static fn(Fhir $f, string $x, string $t) => $f->eintragAblegen($x, $t, $kuerzel, $akte, $jetzt, $mehr['diagnosen'], $mehr['procedere'], $weitere),
                'gesichert' => static function (string $weg) use ($pdo, $id, $s, $mehr, $jetzt): void {
                    if ($weg === 'gdt') return;      // stehen nur im Text: nicht als kodiert gesendet merken, die nächste Ablage über FHIR holt sie nach
                    // auch nach „Ja“ auf die Rückfrage: höchstens einmal je Untersuchung
                    $merken = $pdo->prepare('INSERT INTO gesendet (studie, patient, art, schluessel, rel, zeit) SELECT ?1, ?2, ?3, ?4, ?5, ?6 WHERE NOT EXISTS (SELECT 1 FROM gesendet WHERE studie = CAST(?1 AS INTEGER) AND art = ?3 AND schluessel = ?4)');
                    foreach ($mehr['diagnosen'] as $d) $merken->execute([$id, self::patientKennung($s), 'dx', $d['icd'], $d['rel'], $jetzt]);
                    if ($mehr['procedere'] !== '') $merken->execute([$id, self::patientKennung($s), 'proc', sha1($mehr['procedere']), '', $jetzt]);
                }];
        }
        if (!array_filter($a, static fn($t) => empty($t['steht']))) return null;
        $p = Start::patient((string)$s['kontext'], $jetzt);
        // Kontext aus einem früheren Device Flow gilt nicht als Aufruf: die Kette legt dafür einen neuen an.
        return \PraxisherzRueckweg::ablegen($k, ['kontext' => !empty($p['ohne_akte']) ? '' : (string)$s['kontext'], 'token' => (string)(Start::token($k, (string)$s['kontext'], $jetzt) ?? ''), 'bis' => $p['bis'] ?? null,
            'platz' => static fn(): string => \PraxisherzGdt::platzHier($k), 'patient' => self::patientFuerT2med($s), 'daten' => Speicher::$data, 'aktion' => 'sono', 'titel' => $titel . ' ' . date('d.m.Y', $zeit), 'fhir' => $fhir, 'teile' => $a, 'marke' => $marke, 'jetzt' => $jetzt,
            'abgelaufen' => 'Die Verbindung zur Patientenakte ist abgelaufen. Bitte in T2med erneut „Sono“ anklicken.']);
    }

    /** Abgeschlossene Untersuchung wieder öffnen (z. B. Tippfehler). In T2med bleibt, was schon dort ist; beim erneuten Senden kommt ein weiteres Dokument dazu. */
    public static function oeffnen(int $id): void {
        $s = Studien::eins($id);
        if (!$s || $s['status'] !== 'uebertragen' || $s['quelle'] === 'import') throw new \InvalidArgumentException('Diese Untersuchung lässt sich nicht wieder öffnen.');
        Speicher::pdo()->prepare("UPDATE studien SET status = 'befund', dok_ok = 0, tiff_ok = 0, uebertragen = 0, marke = '' WHERE id = ?")->execute([$id]);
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
    public static function ablage(\PraxisherzModul $k, ?int $jetzt = null): int {
        $ziel = Speicher::wert('ablage_ziel');
        $a = $k->verbindung('ablage');
        if ($ziel === '' || !$a || !in_array($ziel, array_column((array)($a['ziele'] ?? []), 'id'), true)) return 0;
        $jetzt ??= time();
        $pdo = Speicher::pdo();
        $n = 0;
        // Bilder aus früheren Versionen: den Ort im Netzwerkordner nachtragen (so, wie er heute gebildet würde), damit sie auslagerbar und rückholbar sind
        foreach ($pdo->query("SELECT b.* FROM bilder b JOIN studien s ON s.id = b.studie WHERE b.abgelegt != 0 AND b.nas = '' AND b.ausgelagert = 0 AND s.quelle != 'import' LIMIT 500")->fetchAll() as $b) {
            $s = Studien::eins((int)$b['studie']);
            $film = $b['film'] !== '' && Studien::datei($b, 'film') !== null;
            if ($s && ($film || Studien::datei($b) !== null)) $pdo->prepare('UPDATE bilder SET nas = ? WHERE id = ?')->execute([self::nasOrt($ziel, $s, $b, $film), $b['id']]);
        }
        $q = $pdo->query("SELECT b.* FROM bilder b JOIN studien s ON s.id = b.studie WHERE b.abgelegt = 0 AND s.quelle != 'import' AND s.status != 'abgebrochen' AND (s.nummer != '' OR s.status = 'uebertragen' OR s.bilder_zeit < " . ($jetzt - 86400) . ') ORDER BY b.id LIMIT ' . self::JE_LAUF);
        foreach ($q->fetchAll() as $b) {
            $s = Studien::eins((int)$b['studie']);
            $datum = (new \DateTimeImmutable())->setTimestamp((int)($s['bilder_zeit'] ?: $s['erstellt']));
            $voll = Studien::datei($b);
            $film = $b['film'] !== '' ? Studien::datei($b, 'film') : null;
            if ($voll !== null && ($b['art'] !== 'clip' || $film === null)) $k->ablegen($ziel, (string)file_get_contents($voll), self::nasName($b, false), self::unterordner($s), $datum);
            if ($film !== null) $k->ablegen($ziel, (string)file_get_contents($film), self::nasName($b, true), self::unterordner($s), $datum);
            $nas = $voll !== null || $film !== null ? self::nasOrt($ziel, $s, $b, $film !== null) : '';
            $pdo->prepare('UPDATE bilder SET abgelegt = ?, nas = ? WHERE id = ?')->execute([$jetzt, $nas, $b['id']]);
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

    /** Dateiname im Netzwerkordner: „Bild-003.jpg“, Einzelbild aus einem Clip „Bild-003-02.jpg“, Film „Clip-003.mp4“. */
    public static function nasName(array $b, bool $film): string {
        return $film ? sprintf('Clip-%03d.mp4', (int)$b['nr']) : sprintf('Bild-%03d%s.jpg', (int)$b['nr'], self::teil($b));
    }

    /** Ort der großen Datei im Netzwerkordner (bei Clips der Film, sonst das Bild) als JSON für die Spalte bilder.nas. */
    private static function nasOrt(string $ziel, array $s, array $b, bool $film): string {
        return (string)json_encode(['z' => $ziel, 'o' => self::unterordner($s), 'n' => self::nasName($b, $film)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Wie lange eine Anfrage an die Basis unbeantwortet bleiben darf (Sekunden). */
    public const HOLEN_FRIST = 600;

    /** Zahl der Bilder einer Untersuchung, deren große Datei nur noch im Netzwerkordner liegt, und der gerade laufenden Anfragen. */
    public static function ausgelagert(int $studie): array {
        $q = Speicher::pdo()->prepare("SELECT COUNT(*) AS fern, COALESCE(SUM(hol_job != ''), 0) AS unterwegs FROM bilder WHERE studie = ? AND ausgelagert != 0");
        $q->execute([$studie]);
        $z = $q->fetch();
        return ['fern' => (int)$z['fern'], 'unterwegs' => (int)$z['unterwegs']];
    }

    /**
     * Ausgelagerte Bilder einer Untersuchung aus dem Netzwerkordner zurückholen lassen (Lesezugriff der Basis; dort bleiben sie liegen).
     * @return int Zahl der neuen Anfragen
     */
    public static function holenStarten(\PraxisherzModul $k, int $studie, ?int $jetzt = null): int {
        $pdo = Speicher::pdo();
        $q = $pdo->prepare("SELECT * FROM bilder WHERE studie = ? AND ausgelagert != 0 AND hol_job = '' AND nas != ''");
        $q->execute([$studie]);
        $offen = $q->fetchAll();
        if (!$offen) return 0;
        if (!method_exists($k, 'holenMoeglich') || !$k->holenMoeglich()) throw new \InvalidArgumentException('Die Bilder liegen im Netzwerkordner. Zum Zurückholen bitte zuerst die Basis aktualisieren (Einrichtung → Updates) und den Netzwerkordner prüfen (Einrichtung → Verbindungen → Netzwerkspeicher).');
        $n = 0;
        foreach ($offen as $b) {
            $ort = json_decode((string)$b['nas'], true);
            if (!is_array($ort) || !is_string($ort['z'] ?? null) || !is_string($ort['o'] ?? null) || !is_string($ort['n'] ?? null)) continue;
            try {
                $job = $k->holen($ort['z'], $ort['o'], $ort['n']);
            } catch (\RuntimeException $e) {
                throw new \InvalidArgumentException('Die Bilder lassen sich nicht holen: ' . $e->getMessage());
            }
            $pdo->prepare('UPDATE bilder SET hol_job = ?, hol_zeit = ? WHERE id = ?')->execute([$job, $jetzt ?? time(), $b['id']]);
            $n++;
        }
        return $n;
    }

    /**
     * Antworten der Basis auf holenStarten() einsammeln: geholte Dateien an ihren Platz legen. Bleiben nach einigen Tagen von selbst
     * wieder nur im Netzwerkordner (Dienst). @return array{offen: int, geholt: int, fehler: string}
     */
    public static function holenEinsammeln(\PraxisherzModul $k, int $studie, ?int $jetzt = null): array {
        $jetzt ??= time();
        $pdo = Speicher::pdo();
        $q = $pdo->prepare("SELECT * FROM bilder WHERE studie = ? AND hol_job != ''");
        $q->execute([$studie]);
        $aus = ['offen' => 0, 'geholt' => 0, 'fehler' => ''];
        foreach ($q->fetchAll() as $b) {
            $e = method_exists($k, 'geholt') ? $k->geholt((string)$b['hol_job']) : ['ok' => false, 'meldung' => 'Die Basis ist zu alt.'];
            if ($e === null && $jetzt - (int)$b['hol_zeit'] < self::HOLEN_FRIST) { $aus['offen']++; continue; }
            $name = $b['art'] === 'clip' && $b['film'] !== '' ? (string)$b['film'] : (string)$b['datei'];
            $ok = false;
            if ($e !== null && $e['ok'] && preg_match('/^\d{1,6}(-\d{1,4})?\.(jpg|mp4)$/D', $name)) {
                $ordner = Studien::ordner((int)$b['studie']);
                if (!is_dir($ordner)) @mkdir($ordner, 0700, true);
                $roh = @file_get_contents($e['pfad']);
                $art = is_string($roh) && $roh !== '' ? (str_ends_with($name, '.mp4') ? (substr($roh, 4, 4) === 'ftyp') : (substr($roh, 0, 2) === "\xFF\xD8")) : false;
                if ($art && file_put_contents($ordner . '/.' . $name . '.neu', $roh) === strlen($roh)) $ok = rename($ordner . '/.' . $name . '.neu', $ordner . '/' . $name);
            }
            if ($ok) {
                $pdo->prepare("UPDATE bilder SET ausgelagert = 0, geholt = ?, hol_job = '', hol_zeit = 0 WHERE id = ?")->execute([$jetzt, $b['id']]);
                $aus['geholt']++;
            } else {
                $pdo->prepare("UPDATE bilder SET hol_job = '', hol_zeit = 0 WHERE id = ?")->execute([$b['id']]);
                $aus['fehler'] = $e === null ? 'Der Netzwerkordner hat nicht geantwortet.' : ($e['ok'] ? 'Eine geholte Datei war kein Bild.' : (string)$e['meldung']);
            }
            if (method_exists($k, 'geholtLoeschen')) $k->geholtLoeschen((string)$b['hol_job']);
        }
        return $aus;
    }

    /** Einzelbilder aus einem Clip heißen „Bild-003-02.jpg“. */
    private static function teil(array $b): string { return preg_match('/^\d+-(\d+)\.jpg$/D', (string)$b['datei'], $m) ? '-' . sprintf('%02d', (int)$m[1]) : ''; }
}
