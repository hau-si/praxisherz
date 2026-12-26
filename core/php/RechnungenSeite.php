<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Einrichtung → T2med → Zahlen aus T2med, vierter Schalter: Zahlungsstand der Privatrechnungen für Kasse und Auswertung. Hier nur ein- und ausschalten und „Jetzt lesen“. Nur Admin. */
final class RechnungenSeite {
    public const PFAD = '/verwaltung/t2med/rechnungen';
    public const HIER = '/verwaltung/t2med?reiter=auswertung#rechnungen';

    /** @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) @param string $kasse Webpfad der Kasse, '' = gibt es nicht */
    public function __construct(private SicherungsWeg $w, private array $pcs, private \Closure $felder, private bool $modul, private string $kasse, private string $neu, private string $stand = '') {}

    private function knopf(string $aktion, string $text, string $attr = ''): string { return '<form method="post" action="' . self::PFAD . '" class="inline">' . ($this->felder)($aktion) . '<button class="secondary"' . $attr . '>' . $text . '</button></form>'; }

    public function html(): string {
        if (!$this->modul) return '';
        $c = $this->w->conf(); $pc = null;
        foreach ($this->pcs as $p) if ($p['id'] === $c['pc']) $pc = $p;
        V::$status['Bezahlte Rechnungen'] = [$c['an'] && $pc !== null, 'eingeschaltet', $c['an'] ? 'Rechner fehlt' : 'aus'];
        $o = '<h2>Bezahlte Rechnungen</h2><span id="rechnungen"></span>' . V::quellen('sicherung') . $this->stand;
        if (!$c['an']) {
            $o .= '<p>Praxisherz erfährt dann aus der nächtlichen Datensicherung, welche Privatrechnungen in T2med schon bezahlt sind.</p>';
            if (!$this->pcs) return $o . '<p>Zuerst den Agent auf dem T2med-Server installieren: <a href="/hilfe/arbeitsplatz#paket">Einrichtung → Arbeitsplätze</a>.</p>';
            $wahl = '<option value="">Bitte wählen</option>';
            foreach ($this->pcs as $p) $wahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $c['pc'] ? ' selected' : '') . '>' . V::h($p['name'] . ($p['online'] ? '' : ', nicht verbunden')) . '</option>';
            return $o . '<form method="post" action="' . self::PFAD . '" class="box">' . ($this->felder)('an') . '<label>T2med-Server<select name="pc" required>' . $wahl . '</select></label>'
                . '<div class="error" role="note"><p><strong>Bitte vor dem Einschalten lesen:</strong></p><ul>' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', $this->w->warnung())) . '</ul></div>'
                . '<label class="check"><input type="checkbox" name="gelesen" value="1" required> Ich habe das gelesen und will es einschalten.</label><button class="primary">Einschalten</button></form>'
                . '<p class="muted small">Auch die Zuordnungsdatei auf dem T2med-Server muss die Rechnungen erlauben.</p><p class="muted small">' . SicherungsWeg::HAFTUNG . '</p>';
        }
        if ($pc === null) $o .= '<p class="error">Der gewählte Rechner ist nicht mehr eingerichtet. Bitte ausschalten und den T2med-Server neu wählen.</p>';
        else $o .= '<p>Eingeschaltet für <strong>' . V::h($pc['name']) . '</strong> <span class="tag ' . ($pc['online'] ? 'ok">verbunden' : 'warn">nicht verbunden') . '</span></p><p class="muted small">Seit ' . V::h(V::date($c['zeit'])) . ', eingeschaltet von ' . V::h($c['wer']) . '.</p>'
            . (SicherungsWeg::alt((string)$pc['version'], $this->neu) ? '<p class="error">Der Agent auf dem T2med-Server ist älter (Version ' . V::h($pc['version']) . ', neu: ' . V::h($this->neu) . ').</p>' : '');
        return $o . '<p class="row-buttons">' . ($this->kasse !== '' ? '<a class="button primary" href="' . V::h($this->kasse) . '/einstellungen#s-invoice_inbox">In der Kasse einstellen</a>' : '') . $this->knopf('lesen', 'Jetzt lesen') . $this->knopf('aus', 'Ausschalten') . '</p>'
            . '<p class="muted small">Ausschalten löscht den gelieferten Stand. Was in der Kasse schon abgehakt ist, bleibt.</p>';
    }
}
