<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Einrichtung → Übersichten → Verarbeitungen: Verzeichnis nach Art. 30 DSGVO ansehen, prüfen, ergänzen und drucken. Auch ohne Basis-Admin mit dem Recht „verarbeitungen“. */
final class VerarbeitungenSeite {
    public const PFAD = '/verwaltung/verarbeitungen';
    private const STAND = ['vorschlag' => ['Vorschlag', 'warn'], 'geprueft' => ['geprüft', 'ok'], 'geaendert' => ['Angaben geändert, bitte prüfen', 'warn'], 'weg' => ['betrifft uns nicht', 'opt']];

    public function __construct(private Verarbeitungen $v, private string $csrf) {}

    private static function geprueft(array $z): string { return $z['zeit'] > 0 ? 'geprüft am ' . date('d.m.Y', $z['zeit']) . ($z['von'] !== '' ? ' von ' . $z['von'] : '') : 'noch nicht geprüft'; }

    private function form(string $aktion, string $id = ''): string { return '<form method="post" action="' . self::PFAD . '">' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . V::h($id) . '">'; }

    public function liste(?array $eingabe = null): string {
        [$gut, $alle] = $this->v->zahl();
        $offen = $weg = '';
        foreach ($this->v->alle() as $z) {
            $zeile = '<tr><td data-t="Tätigkeit">' . V::h($z['name']) . '<small class="ueb-grund">' . V::h($z['zweck']) . '</small></td><td data-t="Stand"><span class="tag ' . self::STAND[$z['stand']][1] . '">' . self::STAND[$z['stand']][0] . '</span>'
                . ($z['zeit'] > 0 ? '<small class="ueb-grund">' . V::h(self::geprueft($z)) . '</small>' : '') . '</td><td class="ende">'
                . ($z['stand'] === 'weg' ? $this->form('zeigen', $z['id']) . '<button class="secondary">Wieder aufnehmen</button></form>' : '<a class="button secondary mit-icon" href="' . self::PFAD . '?e=' . V::h($z['id']) . '">' . V::icon('bearbeiten') . ($z['stand'] === 'geprueft' ? 'Ändern' : 'Prüfen') . '</a>') . '</td></tr>';
            if ($z['stand'] === 'weg') $weg .= $zeile; else $offen .= $zeile;
        }
        $tab = static fn(string $z): string => '<table class="ueb-tab vvt-liste"><thead><tr><th>Tätigkeit</th><th>Stand</th><th><span class="sr-only">Ändern</span></th></tr></thead><tbody>' . $z . '</tbody></table>';
        $a = $this->v->allgemein();
        return '<section class="card"><div class="kartenkopf"><h2 class="ueb-kopf">' . V::icon('liste') . 'Tätigkeiten</h2>' . V::hilfe('Das Verzeichnis nach Artikel 30 DSGVO. Praxisherz schlägt vor, was es selbst verarbeitet; Löschfristen und Empfänger kommen aus Ihren Einstellungen. Ergänzen Sie, was außerhalb von Praxisherz geschieht, zum Beispiel das Lohnbüro.')
            . '<a class="ib" href="' . self::PFAD . '?ansicht=druck" title="Ansehen und drucken" aria-label="Ansehen und drucken">' . V::icon('drucken') . '</a><a class="ib haupt" href="' . self::PFAD . '?neu=1" title="Eigene Tätigkeit eintragen" aria-label="Eigene Tätigkeit eintragen">' . V::icon('plus') . '</a></div><p class="muted">' . $gut . ' von ' . $alle . ' geprüft. Die Vorschläge sind keine Rechtsberatung.</p>' . $tab($offen)
            . ($weg !== '' ? '<details class="how"><summary>Betrifft uns nicht</summary>' . $tab($weg) . '</details>' : '') . '</section>'
            . '<section class="card" id="allgemein"><h2>Angaben zur Praxis</h2><p class="muted">Name und Anschrift kommen aus den Praxisdaten.</p>' . $this->form('allgemein')
            . V::input('beauftragt', Verarbeitungen::ALLGEMEIN['beauftragt'][0], 'text', (string)($eingabe['beauftragt'] ?? $a['beauftragt']), 'maxlength="' . Verarbeitungen::ALLGEMEIN['beauftragt'][1] . '"')
            . $this->feld('schutz', Verarbeitungen::ALLGEMEIN['schutz'], (string)($eingabe['schutz'] ?? $a['schutz']), false, 6) . '<p class="actions"><button class="primary">Speichern</button></p></form></section>';
    }

    private function feld(string $name, array $def, string $wert, bool $pflicht, int $zeilen = 2): string {
        return '<label>' . V::h($def[0]) . '<textarea name="' . $name . '" rows="' . $zeilen . '" maxlength="' . $def[1] . '"' . ($pflicht ? ' required' : '') . '>' . V::h($wert) . '</textarea></label>';
    }

    /** Punkte, die von selbst dazukommen und hier nicht geändert werden. */
    private static function punkte(array $l): string { return '<ul>' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', $l)) . '</ul>'; }

    public function formular(?array $z, ?array $eingabe = null): string {
        $id = $z['id'] ?? '';
        $w = static fn(string $f): string => is_string($eingabe[$f] ?? null) ? $eingabe[$f] : (string)($z[$f] ?? '');
        $o = '<p><a class="button secondary mit-icon" href="' . self::PFAD . '">' . V::icon('zurueck') . 'Alle Tätigkeiten</a></p><section class="card"><div class="kartenkopf"><h2>' . ($z ? V::h($z['name']) : 'Eigene Tätigkeit eintragen') . '</h2></div>' . ($z ? '<p class="muted">' . V::h(self::geprueft($z)) . '</p>' : '')
            . $this->form('speichern', $id) . V::input('name', 'Bezeichnung', 'text', $w('name'), 'maxlength="120" required');
        foreach (Verarbeitungen::FELDER as $f => $def) {
            if ($f === 'empfaenger' && ($z['auto_empfaenger'] ?? [])) $o .= '<h3>Empfänger laut Ihren Verbindungen</h3>' . self::punkte($z['auto_empfaenger']);
            if ($f === 'loeschen' && ($z['auto_fristen'] ?? [])) $o .= '<h3>Löschfristen in Praxisherz</h3>' . self::punkte($z['auto_fristen']);
            $o .= $this->feld($f, $def, $w($f), in_array($f, Verarbeitungen::PFLICHT, true));
        }
        $o .= '<p class="actions"><button class="primary mit-icon">' . V::icon('haken') . ($z && $z['stand'] !== 'geprueft' ? 'Geprüft und übernehmen' : 'Speichern') . '</button></p></form>';
        if ($z && $z['eigen']) $o .= $this->form('loeschen', $id) . '<button class="ib rot" title="Tätigkeit löschen" aria-label="Tätigkeit löschen" data-loeschen="Tätigkeit löschen?">' . V::icon('loeschen') . '</button></form>';
        elseif ($z) $o .= $this->form('weg', $id) . '<button class="secondary">Betrifft uns nicht</button></form>';
        return $o . '</section>';
    }

    /** Ganzes Verzeichnis zum Drucken; ungeprüfte Vorschläge sind als solche gekennzeichnet. @param array{street:string,city:string,contact:string} $anschrift */
    public function druck(string $praxis, array $anschrift): string {
        $a = $this->v->allgemein();
        $zeile = static fn(string $k, string $w): string => $w === '' ? '' : '<tr><th scope="row">' . V::h($k) . '</th><td>' . nl2br(V::h($w)) . '</td></tr>';
        $o = '<p class="vvt-leiste"><button type="button" class="primary" data-print>Drucken</button> <a class="button secondary" href="' . self::PFAD . '">Zurück</a></p>'
            . '<section class="card vvt"><p>Verzeichnis der Verarbeitungstätigkeiten nach Artikel 30 Absatz 1 DSGVO, Stand ' . date('d.m.Y') . '</p><table>' . $zeile('Verantwortlich', implode("\n", array_filter([$praxis, $anschrift['street'], $anschrift['city'], $anschrift['contact']], 'strlen')))
            . $zeile('Datenschutzbeauftragte Person', $a['beauftragt']) . $zeile('Schutzmaßnahmen', $a['schutz']) . '</table></section>';
        foreach ($this->v->alle() as $z) {
            if ($z['stand'] === 'weg') continue;
            $o .= '<section class="card vvt"><h2>' . V::h($z['name']) . '</h2><p class="muted">' . V::h(self::geprueft($z)) . ($z['stand'] === 'geaendert' ? ', Fristen oder Empfänger seitdem geändert' : '') . '</p><table>';
            foreach (Verarbeitungen::FELDER as $f => $def) $o .= match ($f) {
                'empfaenger' => $zeile('Empfänger', implode("\n", array_filter([...$z['auto_empfaenger'], $z[$f]], 'strlen')) ?: 'keine Angabe'),
                'loeschen' => $zeile('Löschfristen', implode("\n", array_filter([...$z['auto_fristen'], $z[$f]], 'strlen')) ?: 'keine Angabe'),
                'drittland' => $zeile($def[0], $z[$f] !== '' ? $z[$f] : 'keine Angabe'),
                'grundlage' => $zeile('Rechtsgrundlage', $z[$f]),
                default => $zeile(rtrim($def[0], '?'), $z[$f]),
            };
            $o .= '</table></section>';
        }
        return $o;
    }
}
