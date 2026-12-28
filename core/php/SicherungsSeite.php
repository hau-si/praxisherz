<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Einrichtung → T2med → Zahlen aus T2med: einschalten (Rechner, Warnung), ausschalten, Agent auf dem T2med-Server aktualisieren. Alles Tägliche steht im Modul. */
final class SicherungsSeite {
    public const PFAD = '/verwaltung/t2med/auswertung';

    /** @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) @param string $seite Seite des Moduls, '' = Modul fehlt */
    public function __construct(private SicherungsWeg $w, private array $pcs, private \Closure $felder, private string $seite, private string $neu, private string $stand = '') {}

    public function html(): string {
        if ($this->seite === '') return '<h2>Zahlen aus T2med</h2><span id="zahlen"></span><p>Dafür braucht es das Modul „Auswertung“. Installieren: <a href="/verwaltung/module">Einrichtung → Module</a>.</p>';
        $c = $this->w->conf(); $pc = null;
        foreach ($this->pcs as $p) if ($p['id'] === $c['pc']) $pc = $p;
        V::$status['Zahlen aus T2med'] = [$c['an'] && $pc !== null, 'eingeschaltet', $c['an'] ? 'Rechner fehlt' : 'aus'];
        return $c['an'] ? $this->an($c, $pc) : $this->aus($c['pc']);
    }

    private function aus(string $zuletzt): string {
        $o = '<h2>Zahlen aus T2med</h2><span id="zahlen"></span>' . V::quellen('sicherung') . '<p>Der Praxisherz-Agent auf dem T2med-Server zählt die Leistungen in der nächtlichen Datensicherung. Die Auswertung füllt sich dann ohne Statistik-Dateien.</p>';
        if (!$this->pcs) return $o . '<p>Zuerst den Agent auf dem T2med-Server installieren: <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a>.</p>';
        $wahl = '<option value="">Bitte wählen</option>';
        foreach ($this->pcs as $p) $wahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $zuletzt ? ' selected' : '') . '>' . V::h($p['name'] . ($p['rechner'] !== $p['name'] ? ' (' . $p['rechner'] . ')' : '') . ($p['online'] ? '' : ', nicht verbunden')) . '</option>';
        return $o . '<form method="post" action="' . self::PFAD . '" class="box">' . ($this->felder)('an')
            . '<label>T2med-Server<select name="pc" required>' . $wahl . '</select></label>'
            . '<p class="muted small">Er fehlt in der Liste? Erst dort den Agent installieren: <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a>.</p>'
            . '<div class="error" role="note"><p><strong>Bitte vor dem Einschalten lesen:</strong></p><ul>' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', SicherungsWeg::WARNUNG)) . '</ul></div>'
            . '<label class="check"><input type="checkbox" name="gelesen" value="1" required> Ich habe das gelesen und will es einschalten.</label>'
            . '<button class="primary">Einschalten</button></form>'
            . '<p class="muted small">Danach fehlt noch ein Schritt am T2med-Server selbst. Ausschalten geht jederzeit.</p><p class="muted small">' . SicherungsWeg::HAFTUNG . '</p>';
    }

    private function an(array $c, ?array $pc): string {
        $o = '<h2>Zahlen aus T2med</h2><span id="zahlen"></span>' . V::quellen('sicherung') . $this->stand;
        if ($pc === null) $o .= '<p class="error">Der gewählte Rechner ist nicht mehr eingerichtet. Bitte ausschalten und den T2med-Server neu wählen.</p>';
        else {
            $o .= '<p>Eingeschaltet für <strong>' . V::h($pc['name']) . '</strong> <span class="tag ' . ($pc['online'] ? 'ok">verbunden' : 'warn">nicht verbunden') . '</span></p>'
                . '<p class="muted small">Seit ' . V::h(V::date($c['zeit'])) . ', eingeschaltet von ' . V::h($c['wer']) . '.</p>';
            if (SicherungsWeg::alt((string)$pc['version'], $this->neu) && empty($pc['selbst'])) $o .= '<div class="error" role="note"><p><strong>Agent auf dem T2med-Server ist älter</strong> (Version ' . V::h($pc['version']) . ', neu: ' . V::h($this->neu) . ').</p></div>';
        }
        $o .= '<p class="row-buttons"><a class="button primary" href="' . V::h($this->seite) . '">Weiter in der Auswertung</a></p>'
            . '<form method="post" action="' . self::PFAD . '" class="inline">' . ($this->felder)('aus') . '<button class="secondary">Ausschalten</button></form>'
            . '<p class="muted small">Ausschalten wirkt sofort. Schon gelesene Summen bleiben in der Auswertung, bis Sie sie dort löschen.</p>';
        return $o . self::aktualisieren($pc !== null && empty($pc['selbst']) && SicherungsWeg::alt((string)$pc['version'], $this->neu), (string)($pc['version'] ?? ''), !empty($pc['selbst']));
    }

    /** Ziel der Links „Agent am T2med-Server aktualisieren“ (T2medLieferstand); $selbst = der Agent dort aktualisiert sich ohne Bestätigung; steht auf der Seite genau einmal, auch wenn nur ein anderer der vier Schalter an ist (Web::t2medPage) */
    public static function aktualisieren(bool $offen, string $ist = '', bool $selbst = false): string {
        return '<details class="how" id="agent-neu"' . ($offen ? ' open' : '') . '><summary>Agent auf dem T2med-Server aktualisieren</summary>'
            . ($selbst ? '<p>Dieser Agent aktualisiert sich selbst. Klappt das nicht, geht es mit der Setup-Datei:</p>' . self::setup()
                : '<p>Sobald dort eine Zuordnung eingespielt ist, aktualisiert sich der Agent auf diesem Rechner ab Werk nicht mehr von selbst, damit sich dort nichts ohne Sie ändert. Ein Administrator kann das dort umschalten (siehe „Zuordnung“).</p>' . self::anleitung($ist)) . '</details>';
    }

    /** Ab dieser Version bestätigt ein Administrator die neue Fassung direkt am T2med-Server (agent_neu.go) */
    public const KLICK_AB = '2.35.0';
    public const LINUX = 'sudo /opt/praxisherz-agent/praxisherz-starter --agent-aktualisieren';

    private static function setup(): string {
        return '<ol class="steps"><li>Am T2med-Server im Browser Praxisherz öffnen und <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a> wählen.</li>'
            . '<li><strong>Windows:</strong> „' . Web::SETUP_DATEI . '“ laden und doppelklicken. <strong>Linux:</strong> das ZIP laden, entpacken und im Ordner <code>sudo bash install-linux.sh</code> ausführen.</li>'
            . '<li>Die Datei danach löschen.</li></ol>';
    }

    /** Neue Fassung am T2med-Server einspielen: zuerst der Klick am Symbol, die Setup-Datei für ältere Agents. $ist = Version dort, '' = unbekannt; danach steht nur da, was dort geht. */
    public static function anleitung(string $ist = ''): string {
        $klick = '<ol class="steps"><li>Dort als Administrator anmelden.</li>'
            . '<li><strong>Windows:</strong> Auf das Symbol von Praxisherz neben der Uhr klicken, dann auf „Neue Agent-Version … bereit – hier klicken“. <strong>Linux:</strong> Im Terminal eingeben: <code>' . V::h(self::LINUX) . '</code></li>'
            . '<li>Lesen, was dort steht, und mit „Ja“ zustimmen.</li></ol>';
        $datei = self::setup();
        if ($ist !== '' && SicherungsWeg::alt($ist, self::KLICK_AB)) return '<p>Version ' . V::h($ist) . ' braucht dafür noch einmal die Setup-Datei. Ab Version ' . self::KLICK_AB . ' genügt ein Klick am T2med-Server.</p>' . $datei;
        return $klick . '<p>' . ($ist === '' ? 'Ist der Agent dort älter als Version ' . self::KLICK_AB . ', gibt es diesen Klick noch nicht. Dann geht es so:' : 'Steht dort nichts zum Anklicken, geht es auch mit der Setup-Datei:') . '</p>' . $datei;
    }
}
