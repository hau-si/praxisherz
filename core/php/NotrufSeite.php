<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/** Einrichtung → Arbeitsplätze → Notfallruf: einrichten, Probealarm mit Ergebnis je Gerät, Räume, Protokoll (nur Basis-Admins). */
final class NotrufSeite {
    private const AUSGANG = ['beendet' => 'beendet', 'fehlalarm' => 'Fehlalarm', 'zeit' => 'nach 15 Minuten von selbst', 'laut' => 'als Notfall weiter', 'aus' => 'ausgeschaltet', '' => 'läuft'];

    /** @param list<array> $pcs Arbeitsplaetze::liste() @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) */
    public function __construct(private Notruf $n, private array $pcs, private \Closure $felder) {}

    private function knopf(string $aktion, string $text, string $klasse = 'secondary', string $attr = ''): string {
        return '<form method="post" action="/verwaltung/arbeitsplaetze" class="inline">' . ($this->felder)($aktion) . '<button class="' . $klasse . '"' . $attr . '>' . V::h($text) . '</button></form>';
    }

    public function html(): string {
        $c = $this->n->conf();
        if ($c['stufe'] === 'aus') {
            return '<section class="card" id="notruf"><div class="kartenkopf"><h2>Notfallruf an alle PCs</h2></div>'
                . '<p><strong>Notfall</strong>: großes Fenster mit Ton an allen anderen PCs, mit Raum und Namen. <strong>Leise</strong>: kleines Fenster ohne Ton, z. B. bei einer Bedrohung.</p>'
                . '<ol class="steps"><li>„Einrichten“ wählen.</li><li>Räume prüfen.</li><li>Probealarm starten und einschalten.</li></ol>'
                . $this->grenzen() . '<p>' . $this->knopf('notruf-einrichten', 'Einrichten', 'primary') . '</p></section>';
        }
        $an = $c['stufe'] === 'an';
        $e = $this->n->probeErgebnis();
        return '<div class="nf-seite">' . $this->probe($an, $c['probe'], $e) . $this->raeume($c) . '</div>' . $this->protokoll();
    }

    private function grenzen(): string {
        return '<p class="nf-112">' . V::icon('info') . '<span><strong>Ersetzt nicht den Notruf 112.</strong> Der Ruf erreicht nur PCs, an denen Praxisherz läuft und jemand angemeldet ist, und Handys nur, solange die Seite dort offen, angemeldet und der Bildschirm an ist.</span></p>';
    }

    private function probe(bool $an, int $probe, ?array $e): string {
        $o = '<section class="card" id="probe"' . ($e && $e['laeuft'] ? ' data-notruf-probe' : '') . '><div class="kartenkopf"><h2>Notfallruf</h2>'
            . V::hilfe('Der Probealarm zeigt an jedem Gerät ein gelbes Fenster und spielt einen kurzen Ton. So sehen Sie, welche PCs ein Notfall erreichen würde. Offene Seiten machen erst mit, nachdem sie nach dem Einrichten einmal neu geladen wurden.')
            . '<span class="tag ' . ($an ? 'ok' : 'warn') . '">' . ($an ? 'eingeschaltet' : 'noch aus') . '</span></div>';
        if ($e) {
            $gesamt = count($e['geraete']);
            $o .= '<div class="nf-probe"><p class="nf-probe-kopf">' . V::icon('warnung') . '<span><strong>' . ($e['laeuft'] && !$e['fertig'] ? 'Probealarm läuft …' : $e['erreicht'] . ' von ' . $gesamt . ' Geräten erreicht') . '</strong>'
                . '<small>' . V::h(date('d.m.Y H:i', $e['zeit']) . ($e['name'] !== '' ? ' · ' . $e['name'] : '')) . '</small></span></p><ul>';
            foreach ($e['geraete'] as $g) {
                $o .= '<li class="' . ($g['ok'] ? 'ok' : ($e['fertig'] ? 'fehlt' : '')) . '"><strong>' . V::h($g['name']) . '</strong><span>'
                    . ($g['ok'] ? V::icon('haken') . 'erreicht in ' . number_format(max(0.1, $g['s']), 1, ',', '') . ' s' : ($e['fertig'] ? V::icon('schliessen') . 'nicht erreicht' : '…')) . '</span>'
                    . ($g['text'] !== '' ? '<small>' . V::h($g['text']) . '</small>' : '') . '</li>';
            }
            $o .= '</ul></div>';
        }
        $fertig = $probe > 0 && !$an;
        $o .= '<p class="row-buttons nf-tun">' . $this->knopf('notruf-probe', $e ? 'Probealarm wiederholen' : 'Probealarm starten', $e ? 'secondary' : 'primary')
            . ($fertig ? $this->knopf('notruf-an', 'Notfallruf einschalten', 'primary') : '')
            . ($an ? $this->knopf('notruf-aus', 'Ausschalten', 'secondary', ' data-frage="Notfallruf ausschalten?"') : '') . '</p>';
        if ($an) $o .= '<p>Rufen ohne offene Seite: Rechtsklick auf das Praxisherz-Symbol am PC, unter Windows auch <kbd>Strg</kbd>+<kbd>Alt</kbd>+<kbd>N</kbd> (Notfall) oder <kbd>Strg</kbd>+<kbd>Alt</kbd>+<kbd>L</kbd> (leise), 1 Sekunde halten.</p>'
            . '<p>Liegt der Sichtschutz von Praxisherz auf dem Bildschirm, stehen „Notfall“ und „Leise“ oben rechts: 1 Sekunde halten, ohne Karte und ohne Anmeldung. Rufe erscheinen auch dort. Ist Windows selbst gesperrt (<kbd>Win</kbd>+<kbd>L</kbd>), kommt nur der Ton an, und Sie können von diesem PC nicht rufen.</p>';
        return $o . $this->grenzen() . '</section>';
    }

    private function raeume(array $c): string {
        $z = '';
        foreach ($this->pcs as $p) {
            $z .= '<tr><td><strong>' . V::h($p['name']) . '</strong></td><td data-t="Raum"><input name="raum[' . V::h($p['id']) . ']" value="' . V::h($c['raeume'][$p['id']] ?? '') . '" maxlength="40" placeholder="' . V::h($p['name'])
                . '" aria-label="Raum von ' . V::h($p['name']) . '" autocomplete="off"></td></tr>';
        }
        return '<section class="card" id="raeume"><div class="kartenkopf"><h2>Räume</h2>'
            . V::hilfe('Der Raum steht groß im Fenster der anderen. Ohne Angabe gilt der Name des PCs. Stehen zwei PCs im selben Raum, bei beiden denselben Raum eintragen: Bei „Leise“ zeigt der zweite dann nichts. Handys und PCs ohne Agent kennen ihren Raum nicht und zeigen auch einen leisen Ruf aus demselben Raum. Weitere Räume ohne PC lassen sich beim Rufen auswählen.') . '</div>'
            . '<form method="post" action="/verwaltung/arbeitsplaetze">' . ($this->felder)('notruf-raeume')
            . ($z !== '' ? '<table class="pc-tabelle"><thead><tr><th>PC</th><th>Raum</th></tr></thead><tbody>' . $z . '</tbody></table>' : '<p class="muted leerstand">Noch kein PC mit Praxisherz-Agent. Ohne ihn erreicht der Ruf nur offene Seiten.</p>')
            . '<p><label>Weitere Räume ohne PC <input name="weitere" value="' . V::h(implode(', ', $c['weitere'])) . '" maxlength="1500" placeholder="Wartezimmer, Flur" autocomplete="off"></label></p>'
            . '<p><button class="secondary">Räume speichern</button></p></form></section>';
    }

    private function protokoll(): string {
        $o = '<section class="card" id="protokoll"><h2>Protokoll</h2><p class="muted">' . (($t = $this->n->aufbewahrt()) === 'unbegrenzt' ? 'Wird nicht von selbst gelöscht.' : 'Aufbewahrt: ' . $t . '.') . '</p>';
        $p = $this->n->protokoll();
        if (!$p) return $o . '<p class="muted leerstand">Noch kein Notfallruf.</p></section>';
        $o .= '<div class="tabelle-rollen"><table class="pc-tabelle"><thead><tr><th>Wann</th><th>Art</th><th>Raum</th><th>Gerufen</th><th>Gekommen</th><th>Ende</th></tr></thead><tbody>';
        foreach ($p as $r) {
            $dauer = $r['dauer'] >= 60 ? intdiv($r['dauer'], 60) . ' min' : $r['dauer'] . ' s';
            $o .= '<tr><td><strong>' . V::h(date('d.m.Y H:i', intdiv((int)$r['beginn'], 1000))) . '</strong></td><td data-t="Art">' . ($r['art'] === 'laut' ? 'Notfall' : 'Leise') . '</td><td data-t="Raum">' . V::h($r['raum'])
                . '</td><td data-t="Gerufen">' . V::h($r['name'] !== '' ? $r['name'] : 'am PC ausgelöst') . '</td><td data-t="Gekommen">' . V::h($r['kommt'] ? implode(', ', $r['kommt']) : 'niemand gemeldet')
                . '</td><td data-t="Ende">' . V::h((self::AUSGANG[$r['ausgang']] ?? $r['ausgang']) . ((int)$r['ende'] > 0 && $r['ausgang'] !== 'zeit' ? ' nach ' . $dauer : '') . ($r['ende_name'] !== '' ? ' (' . $r['ende_name'] . ')' : '')) . '</td></tr>';
        }
        return $o . '</tbody></table></div></section>';
    }
}
