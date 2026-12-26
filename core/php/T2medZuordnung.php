<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Zuordnungsdatei für „Zahlen aus T2med“ (docs/LIZENZ.md): Karte unter Einrichtung → T2med → Zahlen aus T2med und Weitergabe an den Agent auf dem T2med-Server.
 * Geholt und geprüft wird sie vom root-Dienst praxisherz-lizenz (core/lib/praxisherz/zuordnung.py). Hier wird das Paket nur unverändert weitergereicht: Der Agent
 * prüft die Unterschrift des Lizenzservers selbst, und eingespielt wird erst, wenn ein Administrator am T2med-Server zustimmt.
 */
final class T2medZuordnung {
    public const PFAD = '/verwaltung/t2med/zuordnung';
    /** So startet der Agent sein Fenster von Hand (Windows) bzw. die Einrichtung (Linux). */
    public const WINDOWS = '"C:\Program Files\Praxisherz\praxisherz-starter.exe" --sicherung-einrichten';
    public const LINUX = 'sudo /opt/praxisherz-agent/praxisherz-starter --sicherung-einrichten';
    private const ARTEN = ['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'];
    /** Meldungen zu den Gründen aus zuordnung.py */
    private const GRUND = [
        'lizenz' => 'Dafür braucht es eine gültige Lizenz. Den Stand sehen Sie unter <a href="/verwaltung/lizenz">Einrichtung → Updates → Lizenz</a>.',
        'server-alt' => 'Der Lizenzserver bietet die Zuordnung noch nicht an. Er muss zuerst vom Hersteller aktualisiert werden.',
        'keine' => 'Beim Hersteller liegt gerade keine Zuordnung bereit. Bitte später noch einmal versuchen.',
        'aelter' => 'Der Hersteller lässt gerade eine ältere Fassung gelten als die, die Sie schon haben. Geladen wurde nichts.',
        'netz' => 'Der Lizenzserver ist nicht erreichbar. Bitte die Internetverbindung prüfen und später noch einmal versuchen.',
        'zuviele' => 'Das war zu oft hintereinander. Bitte in einer Stunde noch einmal versuchen.',
        'unterschrift' => 'Die Unterschrift des Herstellers passt nicht. Geladen wurde nichts. Bitte wenden Sie sich an den Hersteller von Praxisherz.',
        'antwort' => 'Die Antwort des Lizenzservers passt nicht. Bitte noch einmal versuchen und die Uhrzeit des Servers prüfen.',
    ];
    /** Was der Agent zurückmeldet, wenn er ein Paket nicht annimmt */
    private const ABGELEHNT = ['unterschrift' => 'Die Unterschrift des Herstellers passt nicht.', 'aufbau' => 'Der Agent kann diese Zuordnung nicht lesen. Meist ist er zu alt.'];

    public function __construct(private Database $db, private Lizenz $lizenz) {}

    /** @return array{geladen: ?array, da: ?array, hoechste: int, fehler: string, geprueft: int, zurueckgezogen: bool} */
    public function stand(): array {
        $s = json_decode((string)@file_get_contents(Lizenz::$state . '/zuordnung-stand.json'), true);
        $s = is_array($s) ? $s : [];
        $form = static fn(mixed $x): ?array => is_array($x) && is_int($x['nummer'] ?? null) && $x['nummer'] > 0 && preg_match('/^\d{4}-\d\d-\d\d$/D', (string)($x['fassung'] ?? '')) && preg_match('/^[0-9a-f]{64}$/D', (string)($x['pruef'] ?? ''))
            ? ['nummer' => $x['nummer'], 'fassung' => $x['fassung'], 'pruef' => $x['pruef'], 'notiz' => mb_substr((string)($x['notiz'] ?? ''), 0, 120), 'zeit' => (int)($x['zeit'] ?? 0)] : null;
        $f = (string)($s['fehler'] ?? '');
        return ['geladen' => $form($s['geladen'] ?? null), 'da' => $form($s['da'] ?? null), 'hoechste' => (int)($s['hoechste'] ?? 0), 'fehler' => isset(self::GRUND[$f]) ? $f : ($f === '' ? '' : 'antwort'), 'geprueft' => (int)($s['geprueft'] ?? 0),
            'zurueckgezogen' => ($s['zurueckgezogen'] ?? false) === true];
    }

    /** Auftrag an den root-Dienst. Eine ältere Fassung nur mit $aelter (eigener Knopf mit Rückfrage). */
    public function auftrag(string $art, bool $aelter = false): void { $this->lizenz->zuordnung($art, $aelter); }

    // ---- Agent
    /** Ist dieser Rechner für eine der vier Lieferungen gewählt? */
    public function darf(string $platz): bool {
        foreach (self::ARTEN as $a) if ((new SicherungsWeg($this->db, $a))->darf($platz)) return true;
        return false;
    }

    /** Feld „zuordnung“ in der Antwort auf /agent/abholen; $gemeldet = Feld „zuordnung“ in seiner Anfrage (fehlt bei älteren Agents). */
    public function fuerAgent(string $platz, mixed $gemeldet): ?array {
        $m = null;
        if (is_array($gemeldet)) {
            $pruef = (string)($gemeldet['pruef'] ?? ''); $f = (string)($gemeldet['fehler'] ?? '');
            $m = ['pruef' => preg_match('/^[0-9a-f]{64}$/D', $pruef) ? $pruef : '', 'nummer' => max(0, (int)($gemeldet['nummer'] ?? 0)), 'bereit' => max(0, (int)($gemeldet['bereit'] ?? 0)), 'fehler' => isset(self::ABGELEHNT[$f]) ? $f : ''];
        }
        $neu = (string)json_encode($m); $fl = new Fluechtig($this->db->directory);
        if ($fl->lesen('zuordnung-' . $platz) !== $neu) $fl->schreiben('zuordnung-' . $platz, $neu);      // nur bei Änderung
        $g = $this->stand()['geladen'];
        return $g === null || $m === null ? null : ['pfad' => '/agent/zuordnung', 'nummer' => $g['nummer'], 'pruef' => $g['pruef']];
    }

    /** @return array{pruef: string, nummer: int, bereit: int, fehler: string}|false|null false = Agent kennt den Weg nicht, null = hat sich noch nicht gemeldet */
    private function gemeldet(string $platz): array|false|null {
        $t = (new Fluechtig($this->db->directory))->lesen('zuordnung-' . $platz);
        if ($t === null) return null;
        $m = json_decode($t, true);
        return is_array($m) ? $m : false;
    }

    /** Das Paket, wie der Lizenzserver es unterschrieben hat. @return array{daten: string, signatur: string}|null */
    public function paket(): ?array {
        if ($this->stand()['geladen'] === null) return null;
        $p = json_decode((string)@file_get_contents(Lizenz::$state . '/zuordnung.json'), true);
        return is_array($p) && is_string($p['daten'] ?? null) && is_string($p['signatur'] ?? null) ? ['daten' => $p['daten'], 'signatur' => $p['signatur']] : null;
    }

    // ---- Seite
    private static function tag(string $fassung): string { return implode('.', array_reverse(explode('-', $fassung))); }

    /** @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) @param string $lesen Seite mit „Jetzt lesen“ */
    public function html(array $pcs, \Closure $felder, string $lesen = ''): string {
        $s = $this->stand(); $g = $s['geladen']; $da = $s['da'];
        $gewaehlt = array_values(array_filter($pcs, fn(array $p): bool => $this->darf((string)$p['id'])));
        if (!$gewaehlt && $g === null) return '';      // erst nach dem Einschalten gebraucht
        $wartet = (bool)($this->lizenz->stand()['wartet'] ?? false);
        // Wie der Dienst: verglichen wird mit der zuletzt geladenen, auch wenn sie inzwischen zurückgezogen ist
        $alt = $da !== null && $da['nummer'] < ($g['nummer'] ?? $s['hoechste']); $neu = $da !== null && !$alt && ($g === null || $da['nummer'] > $g['nummer']);
        // ohne geladene zählt auch eine von Hand eingespielte
        $fertig = $gewaehlt && !array_filter($gewaehlt, function (array $p) use ($g): bool { $m = $this->gemeldet((string)$p['id']); return !is_array($m) || $m['pruef'] === '' || ($g !== null && $m['pruef'] !== $g['pruef']); });
        $ds = new T2medDatensicherung($this->db); $offen = (bool)array_filter($gewaehlt, static fn(array $p): bool => $ds->offen((string)$p['id']));
        V::$status['Zuordnung'] = [$fertig && !$neu && !$offen, 'eingespielt', $g === null && !$fertig ? 'noch laden' : ($neu ? 'neue Fassung' : ($fertig ? 'Datensicherung prüfen' : 'noch einspielen'))];
        $o = '<h2>Zuordnung</h2><span id="zuordnung"></span><p>Die Zuordnungsdatei sagt dem Agent, wo in der Datensicherung was steht. Ohne sie liest er nichts. Praxisherz lädt sie vom Hersteller, mit gültiger Lizenz.</p>';
        if ($g !== null) $o .= '<p>Geladen: <strong>Fassung ' . V::h(self::tag($g['fassung'])) . '</strong> (Nr. ' . $g['nummer'] . ') am ' . V::h(V::date($g['zeit'])) . '.' . ($da !== null && $da['nummer'] === $g['nummer'] && $s['fehler'] === '' && $s['geprueft'] > 0 ? ' Sie ist aktuell, nachgesehen am ' . V::h(V::date($s['geprueft'])) . '.' : '') . '</p>'
            . ($da !== null && $da['nummer'] === $g['nummer'] && $da['notiz'] !== '' ? '<p class="muted">Vom Hersteller: ' . V::h($da['notiz']) . '</p>' : '');
        if ($s['zurueckgezogen'] && $g === null && $da === null) $o .= '<div class="notice warn" role="note">Der Hersteller hat die Zuordnung zurückgezogen. Was am T2med-Server schon eingespielt ist, läuft weiter.</div>';
        if ($neu && $g !== null) $o .= '<p><span class="tag warn">Neue Fassung verfügbar</span> ' . V::h(self::tag($da['fassung'])) . ' (Nr. ' . $da['nummer'] . '). Bis sie eingespielt ist, liest der Agent mit der bisherigen weiter.</p>' . ($da['notiz'] !== '' ? '<p class="muted">Vom Hersteller: ' . V::h($da['notiz']) . '</p>' : '');
        if ($s['fehler'] !== '' && !$wartet && !($s['fehler'] === 'aelter' && $alt) && !($s['fehler'] === 'keine' && $s['zurueckgezogen'])) $o .= '<p class="error" role="alert">' . self::GRUND[$s['fehler']] . '</p>';
        if ($alt) $o .= '<div class="notice warn" role="note">Der Hersteller lässt wieder eine ältere Fassung gelten: ' . V::h(self::tag($da['fassung'])) . ' (Nr. ' . $da['nummer'] . '). Laden Sie sie nur, wenn der Hersteller es Ihnen gesagt hat.</div>';
        $form = static fn(string $aktion, string $knopf): string => '<form method="post" action="' . self::PFAD . '" class="inline">' . $felder($aktion) . $knopf . '</form>';
        $o .= '<div class="row-buttons">' . match (true) {
            $wartet => '<button class="primary" disabled>Wird geladen …</button>',
            $g === null && !$alt => $form('laden', '<button class="primary">Zuordnung laden</button>'),
            $neu => $form('laden', '<button class="primary">Neue Fassung laden</button>'),
            default => $form('stand', '<button class="secondary">Nach neuer Fassung sehen</button>'),
        } . ($alt && !$wartet ? $form('aelter', '<button class="secondary" data-frage="Ältere Fassung laden?">Ältere Fassung laden</button>') : '') . '</div>';
        foreach ($gewaehlt as $p) $o .= ($x = $this->amServer($p, $g)) . $ds->html($p, $felder, $lesen, str_contains($x, self::schritte()));
        return $o . '<details class="how"><summary>Ohne Internet: Datei von Hand einspielen</summary><p>Nur als Ersatz. Lassen Sie sich die Zuordnungsdatei (Endung .json) vom Hersteller von Praxisherz geben und speichern Sie sie am T2med-Server.</p><ol class="steps">'
            . '<li><strong>Windows:</strong> Windows-Taste und R zusammen drücken, das hier einfügen und Enter drücken: <code>' . V::h(self::WINDOWS) . '</code>. Dann die Datei auswählen.</li>'
            . '<li><strong>Linux:</strong> <code>' . V::h(self::LINUX) . ' &lt;Datei&gt;</code></li></ol></details>';
    }

    /** Der nächste Schritt an diesem T2med-Server. */
    private function amServer(array $p, ?array $g): string {
        $name = V::h((string)$p['name']); $m = $this->gemeldet((string)$p['id']);
        if ($g === null) return is_array($m) && $m['pruef'] !== '' ? '<p><span class="tag ok">eingespielt</span> auf ' . $name . (($m['nummer'] ?? 0) > 0 ? ' (Nr. ' . $m['nummer'] . ').' : ', von Hand. Wenn Sie hier laden, sehen Sie künftig auch neue Fassungen.') . '</p>' : '';
        if (is_array($m) && $m['pruef'] === $g['pruef']) return '<p><span class="tag ok">eingespielt</span> auf ' . $name . '.</p>';
        if ($m === false) return '<div class="error" role="note"><p><strong>Der Agent auf ' . $name . ' ist zu alt dafür.</strong> Bitte zuerst dort aktualisieren:</p>' . SicherungsSeite::anleitung() . '</div>';
        if (!$p['online']) return '<div class="notice warn" role="note">' . $name . ' ist nicht verbunden. Bitte den Rechner einschalten. Danach holt der Agent die Zuordnung von selbst.</div>';
        if ($m === null) return '<p>' . $name . ' hat sich noch nicht gemeldet. Bitte die Seite gleich noch einmal öffnen.</p>';
        if ($m['fehler'] !== '') return '<p class="error" role="alert">Der Agent auf ' . $name . ' nimmt die Zuordnung nicht an. ' . self::ABGELEHNT[$m['fehler']] . '</p>';
        if ($m['bereit'] !== $g['nummer']) return '<p>' . $name . ' holt die Zuordnung gerade. Das dauert meist unter einer Minute.</p>';
        return '<p><strong>Nächster Schritt am T2med-Server ' . $name . ':</strong></p>' . self::schritte();
    }

    public static function schritte(): string {
        return '<ol class="steps"><li>Dort als Administrator anmelden.</li>'
            . '<li><strong>Windows:</strong> Auf das Symbol von Praxisherz neben der Uhr klicken, dann auf „Zuordnung bereit – hier klicken“. <strong>Linux:</strong> Im Terminal eingeben: <code>' . V::h(self::LINUX) . '</code></li>'
            . '<li>Lesen, was dort steht, und mit „Ja“ zustimmen.</li></ol>';
    }
}
