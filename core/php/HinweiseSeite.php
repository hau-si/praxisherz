<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Einrichtung → T2med → Zahlen aus T2med, dritter Schalter: Hinweise je Patient für das Modul Auswertung. Hier nur ein- und ausschalten; gespeichert, gezeigt und gelöscht werden sie im Modul. Nur Admin. */
final class HinweiseSeite {
    public const PFAD = '/verwaltung/t2med/hinweise';
    public const HIER = '/verwaltung/t2med?reiter=auswertung#hinweise';

    /** @param array{t2med:bool, kalender:bool, da:bool} $fenster Fenster „Offene Ziffern“ ohne Klick (OffeneZiffern::wahl), da = Modul Kalender vorhanden @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) @param string $seite Webpfad des Moduls, '' = Modul fehlt */
    public function __construct(private SicherungsWeg $w, private array $pcs, private \Closure $felder, private string $seite, private string $neu, private array $fenster = ['t2med' => false, 'kalender' => false, 'da' => false], private string $stand = '') {}

    private function knopf(string $aktion, string $text, string $attr = ''): string { return '<form method="post" action="' . self::PFAD . '" class="inline">' . ($this->felder)($aktion) . '<button class="secondary"' . $attr . '>' . $text . '</button></form>'; }

    /** Fenster am PC: der Klick in T2med geht immer, hier nur „ohne Klick“ */
    private function fenster(): string {
        $h = fn(string $n, string $t): string => '<label class="check"><input type="checkbox" name="' . $n . '" value="1"' . ($this->fenster[$n] ? ' checked' : '') . '> ' . $t . '</label>';
        return '<details class="fold" id="fenster"' . ($this->fenster['t2med'] || $this->fenster['kalender'] ? ' open' : '') . '><summary><strong>Fenster „Offene Ziffern“ am PC</strong></summary><div class="fold-body"><p>Ein Klick auf „Offene Ziffern“ in T2med zeigt rechts unten am PC die Fragen zu diesem Patienten, ohne Browser. '
            . 'Dafür <a href="/verwaltung/t2med?reiter=zugang">GDT für die Auswertung einschalten</a> und die Gerätedatei „Offene Ziffern“ in T2med importieren.</p><p>Es zeigt nur etwas, wenn an diesem PC jemand mit dem Recht „Hinweise je Patient“ in Praxisherz angemeldet ist. Nach 60 Sekunden geht es zu.</p>'
            . '<form method="post" action="' . self::PFAD . '">' . ($this->felder)('fenster') . '<p>Auch ohne Klick zeigen, wenn es Fragen gibt:</p>' . $h('t2med', 'wenn ein Patient aus T2med in Praxisherz geöffnet wird') . ($this->fenster['da'] ? $h('kalender', 'am PC, an dem im Kalender „Ist da“ geklickt wird') : '')
            . '<button class="secondary">Speichern</button></form></div></details>';
    }

    /** mit dem Wortlaut als Feld: Zugestimmt ist nur dem Text, der hier steht */
    private function warnung(string $titel): string { return '<input type="hidden" name="wortlaut" value="' . $this->w->wortlaut() . '">' . '<div class="error" role="note"><p><strong>' . $titel . '</strong></p><ul>' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', $this->w->warnung())) . '</ul></div>'; }

    /** Der Wortlaut hat sich seit dem Einschalten geändert: einmal neu bestätigen. Bis dahin läuft alles weiter wie vorher. */
    private function neuerWortlaut(string $pc): string {
        return '<details class="fold" id="hinweise-neu" open><summary><strong>Neu: Stand der DMP-Dokumentation</strong> <span class="tag warn">bitte bestätigen</span></summary><div class="fold-body"><p>Praxisherz kann jetzt zeigen, welche DMP-Dokumentation fehlt, noch nicht verschickt ist oder abgelehnt wurde. Dafür gehen je Patient mehr Angaben mit. Ohne Ihre Bestätigung bleibt alles wie bisher.</p>'
            . '<form method="post" action="' . self::PFAD . '">' . ($this->felder)('an') . '<input type="hidden" name="pc" value="' . V::h($pc) . '">' . $this->warnung('Dieser Wortlaut gilt jetzt:')
            . '<label class="check"><input type="checkbox" name="gelesen" value="1" required data-nicht-merken> Ich habe das gelesen und bin einverstanden.</label><button class="primary">Bestätigen</button></form>'
            . '<p class="muted small">Auch auf dem T2med-Server muss die neue Zuordnungsdatei bestätigt sein.</p></div></details>';
    }

    public function html(): string {
        if ($this->seite === '') return '';
        $c = $this->w->conf(); $pc = null;
        foreach ($this->pcs as $p) if ($p['id'] === $c['pc']) $pc = $p;
        V::$status['Hinweise je Patient'] = [$c['an'] && $pc !== null, 'eingeschaltet', $c['an'] ? 'Rechner fehlt' : 'aus'];
        $o = '<h2>Hinweise je Patient</h2><span id="hinweise"></span>' . V::quellen('sicherung') . $this->stand;
        if (!$c['an']) {
            $o .= '<p>Die Auswertung zeigt dann, bei welchen Patienten etwas in der Abrechnung fehlt oder nicht zusammengeht. Jeder Hinweis ist nur eine Frage.</p>';
            if (!$this->pcs) return $o . '<p>Zuerst den Agent auf dem T2med-Server installieren: <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a>.</p>';
            $wahl = '<option value="">Bitte wählen</option>';
            foreach ($this->pcs as $p) $wahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $c['pc'] ? ' selected' : '') . '>' . V::h($p['name'] . ($p['online'] ? '' : ', nicht verbunden')) . '</option>';
            return $o . '<form method="post" action="' . self::PFAD . '" class="box">' . ($this->felder)('an') . '<label>T2med-Server<select name="pc" required>' . $wahl . '</select></label>'
                . $this->warnung('Bitte vor dem Einschalten lesen:')
                . '<label class="check"><input type="checkbox" name="gelesen" value="1" required data-nicht-merken> Ich habe das gelesen und will es einschalten.</label><button class="primary">Einschalten</button></form>'
                . '<p class="muted small">Auch die Zuordnungsdatei auf dem T2med-Server muss die Hinweise erlauben. Sehen kann sie nur, wer in der Auswertung das Recht „Hinweise je Patient“ hat (<a href="/verwaltung/gruppen">Benutzer und Gruppen</a>).</p><p class="muted small">' . SicherungsWeg::HAFTUNG . '</p>';
        }
        if ($pc === null) $o .= '<p class="error">Der gewählte Rechner ist nicht mehr eingerichtet. Bitte ausschalten und den T2med-Server neu wählen.</p>';
        else $o .= '<p>Eingeschaltet für <strong>' . V::h($pc['name']) . '</strong> <span class="tag ' . ($pc['online'] ? 'ok">verbunden' : 'warn">nicht verbunden') . '</span></p><p class="muted small">Seit ' . V::h(V::date($c['zeit'])) . ', eingeschaltet von ' . V::h($c['wer']) . '.</p>'
            . (SicherungsWeg::alt((string)$pc['version'], $this->neu) && empty($pc['selbst']) ? '<p class="error">Der Agent auf dem T2med-Server ist älter (Version ' . V::h($pc['version']) . ', neu: ' . V::h($this->neu) . ').</p>' : '');
        if ($pc !== null && !$this->w->bestaetigt()) $o .= $this->neuerWortlaut((string)$pc['id']);
        return $o . '<p class="row-buttons"><a class="button primary" href="' . V::h($this->seite) . '/patienten">Patienten ansehen</a>' . $this->knopf('aus', 'Ausschalten', ' data-frage="Ausschalten und löschen?"') . '</p>'
            . $this->fenster()
            . '<p class="muted small">Ausschalten löscht alle Hinweise sofort, auch was schon geprüft ist.</p>';
    }
}
