<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Zuordnungsdatei für „Zahlen aus T2med“ (docs/LIZENZ.md): Karte unter Einrichtung → T2med → Zahlen aus T2med und Weitergabe an den Agent auf dem T2med-Server.
 * Geholt und geprüft wird sie vom root-Dienst praxisherz-lizenz (core/lib/praxisherz/zuordnung.py). Hier wird das Paket nur unverändert weitergereicht: Der Agent
 * prüft die Unterschrift des Lizenzservers selbst, und eingespielt wird erst, wenn ein Administrator am T2med-Server zustimmt oder dort eingeschaltet hat, dass es von selbst geht (sicherung_schalter.go). Der zweite Weg ist eine selbst
 * hochgeladene Datei (ZuordnungDatei), ohne Unterschrift. Es gilt immer nur eine: die zuletzt geladene oder hochgeladene.
 */
final class T2medZuordnung {
    public const PFAD = '/verwaltung/t2med/zuordnung';
    /** So startet der Agent sein Fenster von Hand (Windows) bzw. die Einrichtung (Linux). */
    public const WINDOWS = '"C:\Program Files\Praxisherz\praxisherz-starter.exe" --sicherung-einrichten';
    public const LINUX = 'sudo /opt/praxisherz-agent/praxisherz-starter --sicherung-einrichten';
    public const AUTOMATIK = 'sudo /opt/praxisherz-agent/praxisherz-starter --automatik';
    public const AUTOMATIK_MAC = "sudo '/Library/Application Support/Praxisherz/praxisherz-starter' --automatik";
    /** Ohne Klick höchstens so oft beim Hersteller holen */
    public const SELBST_PAUSE = 6 * 3600;
    private const ARTEN = ['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'];
    /** Meldungen zu den Gründen aus zuordnung.py */
    private const GRUND = [
        'lizenz' => 'Dafür braucht es eine aktive <a href="' . Freischaltung::HIER . '">Freischaltung</a>.',
        'server-alt' => 'Der Lizenzserver bietet die Zuordnung noch nicht an. Er muss zuerst vom Hersteller aktualisiert werden.',
        'keine' => 'Beim Hersteller liegt gerade keine Zuordnung bereit. Bitte später noch einmal versuchen.',
        'aelter' => 'Der Hersteller lässt gerade eine ältere Fassung gelten als die, die Sie schon haben. Geladen wurde nichts.',
        'netz' => 'Der Lizenzserver ist nicht erreichbar. Bitte die Internetverbindung prüfen und später noch einmal versuchen.',
        'zuviele' => 'Das war zu oft hintereinander. Bitte in einer Stunde noch einmal versuchen.',
        'unterschrift' => 'Die Unterschrift des Herstellers passt nicht. Geladen wurde nichts. Bitte wenden Sie sich an den Hersteller von Praxisherz.',
        'antwort' => 'Die Antwort des Lizenzservers passt nicht. Bitte noch einmal versuchen und die Uhrzeit des Servers prüfen.',
    ];
    /** Was der Agent zurückmeldet, wenn er ein Paket nicht annimmt */
    private const ABGELEHNT = ['unterschrift' => 'Die Unterschrift des Herstellers passt nicht.', 'aufbau' => 'Er kann sie nicht lesen. Eine neuere Fassung des Agents hat Ihr Praxisherz nicht. Bitte zuerst Praxisherz aktualisieren.',
        'abgelehnt' => 'Dort hat jemand diese Datei abgelehnt. Sie wird nicht noch einmal angeboten. War das ein Versehen? Dann wählen Sie die Datei direkt am T2med-Server aus, so wie unten unter „Datei von Hand einspielen“ beschrieben.',
        'pause' => 'Dort wurde gerade eine andere hochgeladene Datei abgelehnt. Er holt die nächste frühestens nach einer Stunde.',
        'gesperrt' => 'Dort wurden schon drei hochgeladene Dateien abgelehnt. Er nimmt erst wieder eine an, wenn jemand direkt am T2med-Server eine Datei auswählt, so wie unten unter „Datei von Hand einspielen“ beschrieben.'];

    /** Dort ist eingeschaltet, dass neue Zuordnungen von selbst kommen. Warum wartet diese trotzdem? (autoGruende in sicherung_schalter.go, Test) */
    private const WARUM = ['hand' => 'Sie wurde von Hand hochgeladen und ist nicht vom Hersteller unterschrieben.', 'erste' => 'Es ist die erste auf diesem Rechner.',
        'handalt' => 'Die bisherige wurde dort von Hand eingespielt.', 'aelter' => 'Sie ist nicht neuer als die eingespielte.', 'umfang' => 'Sie erlaubt mehr als die bisherige.',
        'ort' => 'Sie nennt einen anderen Ordner oder ein anderes Leseprogramm.', 'unlesbar' => 'Die bisherige ist dort nicht lesbar.', 'fehler' => 'Das Einspielen ist gescheitert. Der Agent versucht es alle zehn Minuten noch einmal. Der Grund steht dort im Protokoll.'];

    public function __construct(private Database $db, private Lizenz $lizenz, private string $neu = '') {}

    /** @return array{geladen: ?array, da: ?array, hoechste: int, zuletzt: int, fehler: string, geprueft: int, zurueckgezogen: bool} */
    public function stand(): array {
        $s = json_decode((string)@file_get_contents(Lizenz::$state . '/zuordnung-stand.json'), true);
        $s = is_array($s) ? $s : [];
        $form = static fn(mixed $x): ?array => is_array($x) && is_int($x['nummer'] ?? null) && $x['nummer'] > 0 && preg_match('/^\d{4}-\d\d-\d\d$/D', (string)($x['fassung'] ?? '')) && preg_match('/^[0-9a-f]{64}$/D', (string)($x['pruef'] ?? ''))
            ? ['nummer' => $x['nummer'], 'fassung' => $x['fassung'], 'pruef' => $x['pruef'], 'notiz' => mb_substr((string)($x['notiz'] ?? ''), 0, 120), 'zeit' => (int)($x['zeit'] ?? 0), 'selbst' => ($x['selbst'] ?? false) === true] : null;
        $f = (string)($s['fehler'] ?? '');
        return ['geladen' => $form($s['geladen'] ?? null), 'zuletzt' => (int)($s['zuletzt'] ?? $s['geladen']['zeit'] ?? 0), 'da' => $form($s['da'] ?? null), 'hoechste' => (int)($s['hoechste'] ?? 0), 'fehler' => isset(self::GRUND[$f]) ? $f : ($f === '' ? '' : 'antwort'), 'geprueft' => (int)($s['geprueft'] ?? 0),
            'zurueckgezogen' => ($s['zurueckgezogen'] ?? false) === true];
    }

    /** Auftrag an den root-Dienst. Eine ältere Fassung nur mit $aelter (eigener Knopf mit Rückfrage). */
    public function auftrag(string $art, bool $aelter = false): void { $this->lizenz->zuordnung($art, $aelter); }

    // ---- Selbst hochgeladen
    private function hand(): ZuordnungDatei { return new ZuordnungDatei($this->db); }

    /** Die hochgeladene Datei prüfen und ablegen. Liefert, was der Person noch zu sagen ist. @param list<array> $pcs Arbeitsplaetze::liste() @throws Problem */
    public function hochladen(string $roh, string $wer, array $pcs = []): string {
        $p = ZuordnungDatei::pruefen($roh); $s = $this->stand();
        if ($s['geladen'] !== null && hash('sha256', $p['roh']) === $s['geladen']['pruef'])
            throw new Problem('Diese Datei hat Praxisherz schon vom Hersteller geladen, mit Unterschrift. ' . ($this->hochgeladen()['gilt'] ?? false ? 'Entfernen Sie die andere hochgeladene Datei, dann gilt sie wieder.' : 'Sie brauchen nichts hochzuladen.'), 409);
        $this->hand()->speichern($p, $wer, $s['zuletzt']);
        return 'Hochgeladen.' . ($p['weg'] ? ' Weggelassen: ' . implode(', ', $p['weg']) . '. Das tragen Sie unter „Datensicherung“ ein.' : '')
            . ($this->lizenz->stand()['wartet'] ?? false ? ' Praxisherz fragt gerade noch beim Hersteller nach. Wird dabei eine Fassung geladen, gilt die.' : '') . $this->zuAlt($pcs);
    }

    public function entfernen(): void { $this->hand()->entfernen(); }

    /** Die hochgeladene Datei; „gilt“ ist sie, bis danach eine Fassung vom Lizenzserver geladen wurde. */
    public function hochgeladen(): ?array { $h = $this->hand()->stand(); return $h === null ? null : $h + ['gilt' => $h['vorher'] === $this->stand()['zuletzt']]; }

    /** Was an den T2med-Server geht. @return array{hand: bool, nummer: int, fassung: string, pruef: string}|null */
    private function gilt(): ?array {
        $h = $this->hochgeladen();
        if ($h !== null && $h['gilt']) return ['hand' => true, 'nummer' => 0, 'fassung' => $h['fassung'], 'pruef' => $h['pruef']];
        $g = $this->stand()['geladen'];
        return $g === null ? null : ['hand' => false] + $g;
    }

    // ---- Passt der Agent dort dazu?
    /** Version, die der Agent für die geltende Datei mindestens braucht. */
    private function braucht(): string {
        $g = $this->gilt(); if ($g === null) return '';
        $p = $this->paket();
        $roh = $g['hand'] ? base64_decode((string)($p['inhalt'] ?? ''), true) : base64_decode((string)(json_decode((string)base64_decode((string)($p['daten'] ?? '')), true)['inhalt'] ?? ''), true);
        $v = ZuordnungDatei::brauchtAgent((string)$roh);
        return $g['hand'] && SicherungsWeg::alt($v ?: '0.0.0', '2.33.0') ? '2.33.0' : $v;      // Hochgeladenes nimmt der Agent erst ab 2.33.0
    }

    /** Gleich nach dem Hochladen: welcher Agent die geltende Datei nicht lesen kann. @param list<array> $pcs */
    private function zuAlt(array $pcs): string {
        $v = $this->braucht(); $o = '';
        foreach ($pcs as $p) if ($this->darf((string)$p['id']) && SicherungsWeg::alt((string)$p['version'], $v)) $o .= ' Der Agent auf ' . $p['name'] . ' kann diese Datei noch nicht lesen: Dort läuft Version ' . $p['version'] . ', nötig ist mindestens ' . $v . '. '
            . ($this->vonSelbst((string)$p['id']) ? 'Er aktualisiert sich gleich von selbst.' . ($p['online'] ? '' : ' Bitte den Rechner einschalten.') : 'Bitte zuerst dort aktualisieren, so wie unter „Zuordnung“ beschrieben.');
        return $o;
    }

    /** Vor dem Laden vom Hersteller: Ist ein Agent älter als der in Praxisherz? Was die neue Datei braucht, weiß Praxisherz da noch nicht. Wer sich von selbst aktualisiert, zählt nicht. @param list<array> $pcs */
    public function vorDemLaden(array $pcs): string {
        $o = '';
        foreach ($pcs as $p) if ($this->darf((string)$p['id']) && SicherungsWeg::alt((string)$p['version'], $this->neu) && !$this->vonSelbst((string)$p['id'])) $o .= ' Der Agent auf ' . $p['name'] . ' ist älter: Dort läuft Version ' . $p['version'] . ', neu ist ' . $this->neu . '. Oft kann nur der neue eine neue Zuordnung lesen.';
        return $o === '' ? '' : 'Die Zuordnung wird geladen.' . $o . ' Bitte zuerst dort aktualisieren.';
    }

    // ---- Agent
    /** Ist dieser Rechner für eine der vier Lieferungen gewählt? */
    public function darf(string $platz): bool {
        foreach (self::ARTEN as $a) if ((new SicherungsWeg($this->db, $a))->darf($platz)) return true;
        return false;
    }

    /** Feld „zuordnung“ in der Antwort auf /agent/abholen; $gemeldet = Feld „zuordnung“ in seiner Anfrage (fehlt bei älteren Agents). $zert = meldet sich mit eingetragenem Zertifikat */
    public function fuerAgent(string $platz, mixed $gemeldet, bool $zert = false): ?array {
        $m = null;
        if (is_array($gemeldet)) {
            $pruef = (string)($gemeldet['pruef'] ?? ''); $f = (string)($gemeldet['fehler'] ?? '');
            $m = ['pruef' => preg_match('/^[0-9a-f]{64}$/D', $pruef) ? $pruef : '', 'nummer' => max(0, (int)($gemeldet['nummer'] ?? 0)), 'bereit' => max(0, (int)($gemeldet['bereit'] ?? 0)), 'fehler' => isset(self::ABGELEHNT[$f]) ? $f : '',
                'hand' => ($gemeldet['hand'] ?? false) === true, 'bereit_pruef' => preg_match('/^[0-9a-f]{64}$/D', $b = (string)($gemeldet['bereit_pruef'] ?? '')) ? $b : ''];
            // Schalter dort, ab Agent 2.39.0. Praxisherz zeigt sie nur; ändern lassen sie sich nur an dem Rechner selbst.
            if (is_array($a = $gemeldet['auto'] ?? null)) $m['auto'] = ['agent' => ($a['agent'] ?? false) === true, 'zuordnung' => ($a['zuordnung'] ?? false) === true];
            if (is_string($w = $gemeldet['auto_grund'] ?? null) && isset(self::WARUM[$w])) $m['warum'] = $w;
        }
        $neu = (string)json_encode($m); $fl = new Fluechtig($this->db->directory);
        if ($fl->lesen('zuordnung-' . $platz) !== $neu) $fl->schreiben('zuordnung-' . $platz, $neu);      // nur bei Änderung
        if ($zert && $m !== null) $this->nachladen($m);
        $g = $this->gilt();
        if ($g === null || $m === null || ($g['hand'] && !$m['hand'])) return null;      // Agents bis 2.32.0 nehmen nur Unterschriebenes
        return ['pfad' => '/agent/zuordnung', 'nummer' => $g['nummer'], 'pruef' => $g['pruef']] + ($g['hand'] ? ['hand' => true] : []);
    }

    /**
     * Spielt der T2med-Server neue Zuordnungen von selbst ein, holt Praxisherz sie auch von selbst, sobald die tägliche Nachfrage eine neuere genannt hat.
     * Nicht, solange eine hochgeladene Datei gilt oder der Agent sie ohnehin nicht ohne Zustimmung nähme. Fehler stehen auf der Seite, der nächste Versuch kommt nach der Pause.
     */
    private function nachladen(array $m): void {
        if (!($m['auto']['zuordnung'] ?? false) || $m['pruef'] === '' || $m['nummer'] < 1) return;
        $s = $this->stand();
        if ($s['da'] === null || $s['hoechste'] < 1 || $s['da']['nummer'] <= $s['hoechste'] || ($this->hochgeladen()['gilt'] ?? false)) return;
        if (abs(time() - (int)$this->db->setting('zuordnung.selbst')) < self::SELBST_PAUSE || ($this->lizenz->stand()['wartet'] ?? false)) return;
        $this->db->store('zuordnung.selbst', (string)time());
        try { $this->auftrag('nachladen'); } catch (Problem) { /* Lizenz-Dienst fehlt oder ist beschäftigt: nach der Pause wieder */ }
    }

    /** @return array{pruef: string, nummer: int, bereit: int, fehler: string, hand?: bool, bereit_pruef?: string, auto?: array{agent: bool, zuordnung: bool}, warum?: string}|false|null false = Agent kennt den Weg nicht, null = hat sich noch nicht gemeldet */
    private function gemeldet(string $platz): array|false|null {
        $t = (new Fluechtig($this->db->directory))->lesen('zuordnung-' . $platz);
        if ($t === null) return null;
        $m = json_decode($t, true);
        return is_array($m) ? $m : false;
    }

    /** Ist dort noch keine Zuordnung eingespielt oder hat es dort ein Administrator eingeschaltet, aktualisiert sich der Agent wie auf jedem anderen PC von selbst. false auch, wenn Praxisherz es nicht weiß. */
    public function vonSelbst(string $platz): bool { $m = $this->gemeldet($platz); return is_array($m) && ($m['pruef'] === '' || ($m['auto']['agent'] ?? false)); }

    /** Das Paket, wie der Lizenzserver es unterschrieben hat, oder die hochgeladene Datei (ZuordnungDatei::paket). @return array<string, string>|null */
    public function paket(): ?array {
        if ($this->gilt()['hand'] ?? false) return $this->hand()->paket();
        if ($this->stand()['geladen'] === null) return null;
        $p = json_decode((string)@file_get_contents(Lizenz::$state . '/zuordnung.json'), true);
        return is_array($p) && is_string($p['daten'] ?? null) && is_string($p['signatur'] ?? null) ? ['daten' => $p['daten'], 'signatur' => $p['signatur']] : null;
    }

    // ---- Seite
    private static function tag(string $fassung): string { return implode('.', array_reverse(explode('-', $fassung))); }

    /** @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) @param string $lesen Weg zum Kasten „Lesen“ */
    public function html(array $pcs, \Closure $felder, string $lesen = ''): string {
        $s = $this->stand(); $g = $s['geladen']; $da = $s['da']; $hoch = $this->hochgeladen(); $h = $hoch !== null && $hoch['gilt'] ? $hoch : null; $gilt = $this->gilt();
        $gewaehlt = array_values(array_filter($pcs, fn(array $p): bool => $this->darf((string)$p['id'])));
        if (!$gewaehlt && $g === null && $hoch === null) return '';      // erst nach dem Einschalten gebraucht
        $wartet = (bool)($this->lizenz->stand()['wartet'] ?? false);
        // Wie der Dienst: verglichen wird mit der zuletzt geladenen, auch wenn sie inzwischen zurückgezogen ist
        $alt = $da !== null && $da['nummer'] < ($g['nummer'] ?? $s['hoechste']); $neu = $da !== null && !$alt && ($g === null || $da['nummer'] > $g['nummer']);
        // ohne geladene zählt auch eine von Hand eingespielte
        $fertig = $gewaehlt && !array_filter($gewaehlt, function (array $p) use ($gilt): bool { $m = $this->gemeldet((string)$p['id']); return !is_array($m) || $m['pruef'] === '' || ($gilt !== null && $m['pruef'] !== $gilt['pruef']); });
        $ds = new T2medDatensicherung($this->db); $offen = (bool)array_filter($gewaehlt, static fn(array $p): bool => $ds->offen((string)$p['id']));
        V::$status['Zuordnung'] = [$fertig && !$neu && !$offen, 'eingespielt', $gilt === null && !$fertig ? 'noch laden' : ($neu ? 'neue Fassung' : ($fertig ? 'Datensicherung prüfen' : 'noch einspielen'))];
        $o = '<h2>Zuordnung</h2><span id="zuordnung"></span>' . V::quellen('sicherung') . '<p>Die Zuordnungsdatei sagt dem Agent, wo in der Datensicherung was steht. Ohne sie liest er nichts. Praxisherz lädt sie vom Hersteller, sobald Sie <a href="' . Freischaltung::HIER . '">freigeschaltet</a> sind. Oder Sie laden sie selbst hoch.</p>';
        $genannt = [];      // PCs, bei denen die Anleitung schon steht
        foreach ($gewaehlt as $p) if (SicherungsWeg::alt((string)$p['version'], $this->neu)) {
            $x = $this->veraltet($p, $gilt); $genannt[$p['id']] = $x[1];
            $o .= $x[0]; if ($x[1]) V::$status['Zuordnung'] = [false, 'eingespielt', 'Agent zu alt'];
        }
        if ($hoch !== null) $o .= self::hochHtml($hoch, $g);
        if ($g !== null && $h === null) $o .= '<p>' . ($hoch === null ? 'Geladen' : '<span class="tag ok">Es gilt</span> Vom Hersteller geladen') . ': <strong>Fassung ' . V::h(self::tag($g['fassung'])) . '</strong> (Nr. ' . $g['nummer'] . ') am ' . V::h(V::date($g['zeit'])) . ($g['selbst'] ? ', von selbst' : '') . '.' . ($da !== null && $da['nummer'] === $g['nummer'] && $s['fehler'] === '' && $s['geprueft'] > 0 ? ' Sie ist aktuell, nachgesehen am ' . V::h(V::date($s['geprueft'])) . '.' : '') . '</p>'
            . ($da !== null && $da['nummer'] === $g['nummer'] && $da['notiz'] !== '' ? '<p class="muted">Vom Hersteller: ' . V::h($da['notiz']) . '</p>' : '');
        if ($s['zurueckgezogen'] && $g === null && $da === null && $h === null) $o .= '<div class="notice warn" role="note">Der Hersteller hat die Zuordnung zurückgezogen. Was am T2med-Server schon eingespielt ist, läuft weiter.</div>';
        if ($neu && $g !== null) $o .= '<p><span class="tag warn">Neue Fassung verfügbar</span> ' . V::h(self::tag($da['fassung'])) . ' (Nr. ' . $da['nummer'] . '). Bis sie eingespielt ist, liest der Agent mit der bisherigen weiter.</p>' . ($da['notiz'] !== '' ? '<p class="muted">Vom Hersteller: ' . V::h($da['notiz']) . '</p>' : '');
        if ($s['fehler'] !== '' && !$wartet && !($s['fehler'] === 'aelter' && $alt) && !($s['fehler'] === 'keine' && $s['zurueckgezogen'])) $o .= $s['fehler'] === 'lizenz' && $g !== null ? '<p class="muted">' . Freischaltung::NUR_MIT . '</p>' : '<p class="error" role="alert">' . self::GRUND[$s['fehler']] . '</p>';
        if ($alt) $o .= '<div class="notice warn" role="note">Der Hersteller lässt wieder eine ältere Fassung gelten: ' . V::h(self::tag($da['fassung'])) . ' (Nr. ' . $da['nummer'] . '). Laden Sie sie nur, wenn der Hersteller es Ihnen gesagt hat.</div>';
        $form = static fn(string $aktion, string $knopf): string => '<form method="post" action="' . self::PFAD . '" class="inline">' . $felder($aktion) . $knopf . '</form>';
        $o .= '<div class="row-buttons">' . match (true) {
            $wartet => '<button class="primary" disabled>Wird geladen …</button>',
            $h !== null && ($neu || $g === null) && !$alt => $form('laden', '<button class="secondary" data-frage="Vom Hersteller laden?" title="Danach gilt die Fassung vom Hersteller.">Vom Hersteller laden</button>'),
            $g === null && !$alt => $form('laden', '<button class="primary">Zuordnung laden</button>'),
            $neu => $form('laden', '<button class="primary">Neue Fassung laden</button>'),
            default => $form('stand', '<button class="secondary">Nach neuer Fassung sehen</button>'),
        } . ($alt && !$wartet ? $form('aelter', '<button class="secondary" data-frage="Ältere Fassung laden?">Ältere Fassung laden</button>') : '')
            . ($hoch !== null ? $form('entfernen', '<button class="secondary" data-loeschen="Datei entfernen?" title="Was am T2med-Server schon eingespielt ist, läuft weiter.">Hochgeladene Datei entfernen</button>') : '') . '</div>';
        $ablage = '<form class="vz-ablage" data-zu-ablage method="post" action="' . self::PFAD . '" data-max="' . ZuordnungDatei::MAX . '">' . $felder('hochladen') . '<p><strong>Zuordnungsdatei hierher ziehen</strong> oder</p>'
            . '<p><button type="button" class="secondary" data-zu-wahl>Datei auswählen</button><input type="file" accept=".json,application/json" data-zu-datei hidden></p><p class="muted">Endung .json, vom Hersteller von Praxisherz. Es ist keine Datei aus T2med.</p>'
            . '<p class="muted" data-zu-meldung role="status" hidden></p></form>';
        if ($gilt === null) $o .= '<h3>Oder die Datei selbst hochladen</h3>' . $ablage;
        foreach ($gewaehlt as $p) $o .= ($x = $this->amServer($p, $gilt, $genannt[$p['id']] ?? null)) . $this->schalter($p) . $ds->html($p + ['selbst' => $this->vonSelbst((string)$p['id'])], $felder, $lesen, str_contains($x, self::schritte()));
        if ($gilt !== null) $o .= '<details class="how"><summary>' . ($hoch === null ? 'Datei selbst hochladen, ohne Lizenzserver' : 'Andere Datei hochladen') . '</summary>' . $ablage . '</details>';
        return $o . '<details class="how"><summary>Ohne Internet: Datei von Hand einspielen</summary><p>Nur als Ersatz, wenn das Hochladen nicht geht. Lassen Sie sich die Zuordnungsdatei (Endung .json) vom Hersteller von Praxisherz geben und speichern Sie sie am T2med-Server.</p><ol class="steps">'
            . '<li><strong>Windows:</strong> Windows-Taste und R zusammen drücken, das hier einfügen und Enter drücken: <code>' . V::h(self::WINDOWS) . '</code>. Dann die Datei auswählen.</li>'
            . '<li><strong>Linux:</strong> <code>' . V::h(self::LINUX) . ' &lt;Datei&gt;</code></li></ol></details>';
    }

    private static function kurz(string $pruef): string { return str_replace(' ', '&nbsp;', ZuordnungDatei::kurz($pruef)); }

    /** Die hochgeladene Datei und ob sie gilt. */
    private static function hochHtml(array $hoch, ?array $g): string {
        $o = '<p><span class="tag ' . ($hoch['gilt'] ? 'ok">Es gilt' : 'warn">Gilt nicht mehr') . '</span> Von Hand hochgeladen: <strong>Fassung ' . V::h(self::tag($hoch['fassung'])) . '</strong> am ' . V::h(V::date($hoch['zeit'])) . ' von ' . V::h($hoch['wer']) . '.</p>';
        if ($hoch['gilt']) $o .= '<p>Prüfsumme: <strong><code>' . self::kurz($hoch['pruef']) . '</code></strong>' . ($hoch['weg'] ? ' <span class="muted">(ohne ' . V::h(implode(', ', $hoch['weg'])) . ')</span>' : '') . '. Die Datei ist nicht vom Hersteller unterschrieben.</p>'
            . '<p class="muted">' . ($g !== null ? 'Vom Hersteller ist auch Fassung ' . V::h(self::tag($g['fassung'])) . ' (Nr. ' . $g['nummer'] . ') geladen. Sie gilt wieder, wenn Sie Ihre Datei entfernen.' : 'Laden Sie später eine Fassung vom Hersteller, gilt diese.') . '</p>';
        else $o .= '<p class="muted">Danach wurde eine Fassung vom Hersteller geladen.</p>';
        return $o;
    }

    /** Oben auf der Karte, vor den Knöpfen: Der Agent dort ist älter als der in Praxisherz. @return array{0: string, 1: bool} HTML; kann er die geltende Datei deshalb nicht lesen? */
    private function veraltet(array $p, ?array $g): array {
        $m = $this->gemeldet((string)$p['id']); $da = $g !== null && is_array($m) && $m['pruef'] === $g['pruef'];
        $noetig = $g !== null && !$da && ($m === false || SicherungsWeg::alt((string)$p['version'], $this->braucht()) || (is_array($m) && $m['fehler'] === 'aufbau'));
        $name = V::h((string)$p['name']);
        if ($this->vonSelbst((string)$p['id'])) return ['<div class="notice warn" role="note"><p><strong>Agent auf ' . $name . ': dort ' . V::h((string)$p['version']) . ', neu ist ' . V::h($this->neu) . '.</strong> Er aktualisiert sich gleich von selbst.'
            . ($p['online'] ? '' : ' Bitte den Rechner einschalten.') . ($noetig ? ' Danach holt er die ' . ($g['hand'] ? 'hochgeladene Datei' : 'geladene Zuordnung') . ' von selbst.' : '')
            . '</p><p class="muted">Steht das nach einer Viertelstunde noch hier, <a href="#agent-neu">aktualisieren Sie ihn mit der Setup-Datei</a>.</p></div>', $noetig];
        return ['<div class="' . ($noetig ? 'error' : 'notice warn') . '" role="note"><p><strong>Agent auf ' . $name . ': dort ' . V::h((string)$p['version']) . ', neu ist ' . V::h($this->neu) . '.</strong> '
            . ($noetig ? ($m === false ? 'Er ist zu alt dafür' : ($g['hand'] && !($m['hand'] ?? false) ? 'Er ist zu alt für hochgeladene Dateien' : 'Er kann die ' . ($g['hand'] ? 'hochgeladene Datei' : 'geladene Zuordnung') . ' nicht lesen')) . '. Bitte zuerst dort aktualisieren. Danach holt er sie von selbst.' : 'Bitte zuerst dort aktualisieren, bevor Sie eine neue Zuordnung laden. Oft kann nur der neue Agent sie lesen.')
            . '</p>' . ($noetig ? SicherungsSeite::anleitung((string)$p['version']) : '<p><a href="#agent-neu">So aktualisieren Sie ihn</a></p>') . '</div>', $noetig];
    }

    /** Der nächste Schritt an diesem T2med-Server. $g = was gilt (gilt()); $zuAlt = steht oben schon, dass er dafür zu alt ist? null = er ist nicht älter */
    private function amServer(array $p, ?array $g, ?bool $zuAlt = null): string {
        $name = V::h((string)$p['name']); $m = $this->gemeldet((string)$p['id']);
        if ($g === null) return is_array($m) && $m['pruef'] !== '' ? '<p><span class="tag ok">eingespielt</span> auf ' . $name . (($m['nummer'] ?? 0) > 0 ? ' (Nr. ' . $m['nummer'] . ').' : ', von Hand. Wenn Sie hier laden, sehen Sie künftig auch neue Fassungen.') . '</p>' : '';
        if (is_array($m) && $m['pruef'] === $g['pruef']) return '<p><span class="tag ok">eingespielt</span> auf ' . $name . '.</p>';
        if ($zuAlt === true) return '<p><span class="tag warn">wartet</span> auf den neuen Agent auf ' . $name . '.</p>';
        if ($g['hand'] && is_array($m) && !($m['hand'] ?? false)) return '<div class="error" role="note"><p><strong>Der Agent auf ' . $name . ' ist zu alt für hochgeladene Dateien.</strong> Er nimmt nur an, was der Hersteller unterschrieben hat. Bitte zuerst dort aktualisieren:</p>' . SicherungsSeite::anleitung((string)$p['version']) . '</div>';
        if ($m === false) return '<div class="error" role="note"><p><strong>Der Agent auf ' . $name . ' ist zu alt dafür.</strong> Bitte zuerst dort aktualisieren:</p>' . SicherungsSeite::anleitung((string)$p['version']) . '</div>';
        if (!$p['online']) return '<div class="notice warn" role="note">' . $name . ' ist nicht verbunden. Bitte den Rechner einschalten. Danach holt der Agent die Zuordnung von selbst.</div>';
        if ($m === null) return '<p>' . $name . ' hat sich noch nicht gemeldet. Bitte die Seite gleich noch einmal öffnen.</p>';
        if ($m['fehler'] !== '') return '<p class="error" role="alert">Der Agent auf ' . $name . ' nimmt die Zuordnung nicht an. ' . ($g['hand'] && $m['fehler'] === 'aufbau' ? 'Er kann diese Datei nicht lesen. Entweder fehlt etwas darin oder der Agent ist zu alt. Bitte lassen Sie sich die Datei noch einmal geben.' : self::ABGELEHNT[$m['fehler']]) . '</p>';
        if ($g['hand'] ? ($m['bereit_pruef'] ?? '') !== $g['pruef'] : $m['bereit'] !== $g['nummer']) return '<p>' . $name . ' holt die Zuordnung gerade. Das dauert meist unter einer Minute.</p>';
        if (($m['auto']['zuordnung'] ?? false) && !isset($m['warum'])) return '<p>' . $name . ' spielt die Zuordnung gleich von selbst ein.</p>';
        return '<p><strong>Nächster Schritt am T2med-Server ' . $name . ':</strong></p>' . (isset($m['warum']) ? '<p>Neue Zuordnungen kommen dort sonst von selbst. Diese braucht Ihre Zustimmung: ' . self::WARUM[$m['warum']] . '</p>' : '') . self::schritte()
            . ($g['hand'] ? '<p>Im Fenster steht, dass die Datei von Hand hochgeladen und nicht vom Hersteller unterschrieben ist. Vergleichen Sie dort die Prüfsumme: <code>' . self::kurz($g['pruef']) . '</code></p>' : '');
    }

    /** Was der Agent dort von selbst einspielt. Nur Anzeige: Praxisherz kann es nicht umschalten. */
    private function schalter(array $p): string {
        $m = $this->gemeldet((string)$p['id']);
        if (!is_array($m) || $m['pruef'] === '' || !isset($m['auto'])) return '';
        // An, und trotzdem holt Praxisherz nichts von selbst (nachladen). Wartet dort schon eine, nennt amServer den Grund.
        $warum = match (true) {
            !$m['auto']['zuordnung'] || isset($m['warum']) => '',
            $this->hochgeladen()['gilt'] ?? false => '<p>Solange Ihre hochgeladene Datei gilt, holt Praxisherz keine neue Zuordnung.</p>',
            $m['nummer'] < 1 => '<p>Die jetzige Zuordnung wurde dort von Hand eingespielt. Die nächste laden Sie einmal selbst und stimmen dort zu. Danach geht es von selbst.</p>',
            default => '',
        };
        $an = static fn(bool $x): string => '<span class="tag' . ($x ? ' ok">an' : '">aus') . '</span>';
        return '<p>Ohne Bestätigung auf ' . V::h((string)$p['name']) . ': neue Agent-Versionen ' . $an($m['auto']['agent']) . ' neue Zuordnungen ' . $an($m['auto']['zuordnung']) . '</p>' . $warum
            . '<p class="muted">Umschalten kann das nur ein Administrator direkt an diesem Rechner. Windows: Symbol neben der Uhr, „Details“, „Von selbst einspielen …“. Linux: <code>' . V::h(self::AUTOMATIK) . '</code>. Mac: <code>' . V::h(self::AUTOMATIK_MAC) . '</code></p>';
    }

    public static function schritte(): string {
        return '<ol class="steps"><li>Dort als Administrator anmelden.</li>'
            . '<li><strong>Windows:</strong> Auf das Symbol von Praxisherz neben der Uhr klicken, dann auf „Zuordnung bereit – hier klicken“. <strong>Linux:</strong> Im Terminal eingeben: <code>' . V::h(self::LINUX) . '</code></li>'
            . '<li>Lesen, was dort steht, und mit „Ja“ zustimmen.</li></ol>';
    }
}
