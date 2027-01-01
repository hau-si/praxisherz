<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/** Urlaub → Weitere Anträge: Arbeitskleidung, Fahrtkosten, Arzttermin. Mit dem Recht „urlaub“ dazu die Anträge aller zum Entscheiden. */
final class AntragAnsicht {
    private static function u(array $q = []): string { return Ansicht::u('/urlaub', ['ansicht' => 'sonst'] + $q); }

    /** Worum es geht, eine Zeile. */
    private static function text(array $a): string {
        return match ($a['art']) {
            'kleidung' => (string)$a['was'],
            'fahrt' => Personal::d((string)$a['datum']) . ', ' . $a['was'] . ((int)$a['km'] > 0 ? ', ' . (int)$a['km'] . ' km' : '') . ((int)$a['cent'] > 0 ? ', ' . Personal::euro((int)$a['cent']) : ''),
            default => Personal::d((string)$a['datum']) . ', ' . $a['von'] . ' bis ' . $a['bis'] . ' Uhr',
        };
    }

    private static function status(array $a): string {
        return Ansicht::tag(Antraege::STATUS[$a['status']], ['offen' => 'warn', 'ja' => 'ok', 'nein' => 'err'][$a['status']])
            . ($a['status'] !== 'offen' ? ' <small class="muted">' . pe_h($a['e_name'] . ', ' . date('d.m.Y', (int)$a['e_zeit']) . ($a['antwort'] !== '' ? ': ' . $a['antwort'] : '')) . '</small>' : '');
    }

    public static function seite(?array $ich, array $get): string {
        $o = Ansicht::$r['urlaub'] ? self::entscheiden() : '';
        if (!$ich || !$ich['aktiv']) return $o;
        $art = isset(Antraege::ARTEN[$get['art'] ?? '']) ? (string)$get['art'] : 'kleidung';
        $o .= '<div class="pe-zwei-gleich"><section class="card" id="antrag"><h2>Neuer Antrag</h2><div class="vg-reiter">';
        foreach (Antraege::ARTEN as $k => $name) $o .= '<a class="vg-tab' . ($k === $art ? ' on" aria-current="true' : '') . '" href="' . pe_h(self::u(['art' => $k])) . '#antrag">' . $name . '</a>';
        $o .= '</div>' . Ansicht::form('antrag-stellen', ['art' => $art, 'marke' => bin2hex(random_bytes(16))], 'pe-form', self::u(['art' => $art])) . '<div class="pe-felder">';
        $heute = Zeiten::heute();
        $o .= match ($art) {
            'kleidung' => Ansicht::feld('Was brauchen Sie? Bitte mit Größe', 'was', '', 'text', ' maxlength="200" required'),
            'fahrt' => Ansicht::feld('Datum', 'datum', '', 'date', ' max="' . $heute . '" required') . Ansicht::feld('Anlass und Strecke', 'was', '', 'text', ' maxlength="200" required')
                . Ansicht::feld('Kilometer mit dem eigenen Auto', 'km', '', 'number', ' min="1" max="9999"') . Ansicht::feld('Oder Betrag in € (Fahrkarte)', 'betrag', '', 'text', ' inputmode="decimal" maxlength="10"'),
            default => Ansicht::feld('Datum', 'datum', '', 'date', ' min="' . $heute . '" required') . Ansicht::feld('Weg von', 'von', '', 'time', ' required') . Ansicht::feld('Bis', 'bis', '', 'time', ' required'),
        };
        $o .= '</div>' . ($art === 'arzt' ? '<p class="pe-hin">Den Grund müssen Sie nicht nennen. Im Dienstplan ändert der Antrag nichts von selbst.</p>' : ($art === 'fahrt' ? '<p class="pe-hin">Belege geben Sie wie gewohnt ab. Ausgezahlt wird nicht über Praxisherz.</p>' : ''))
            . '<p class="actions"><button class="primary">Beantragen</button></p></form></section><section class="card"><h2>Meine Anträge</h2>';
        $l = Antraege::eigene((int)$ich['id']);
        if (!$l) return $o . '<p class="muted leerstand">Noch kein Antrag.</p></section></div>';
        $o .= '<ul class="pe-liste">';
        foreach ($l as $a) $o .= '<li><span class="pe-was">' . Antraege::ARTEN[$a['art']] . '<small>' . pe_h(self::text($a)) . '</small></span><span>' . self::status($a) . '</span>'
            . ($a['status'] === 'offen' ? Ansicht::form('antrag-zurueck', ['id' => (int)$a['id']], 'inline', self::u()) . Ansicht::muell('Antrag zurückziehen', 'Antrag zurückziehen?') . '</form>' : '') . '</li>';
        return $o . '</ul></section></div>';
    }

    private static function entscheiden(): string {
        $namen = array_column(Personal::liste(null, Zeiten::heute()), 'name', 'id');
        $o = '<section class="card" id="offen"><h2>Offene Anträge</h2>';
        $l = Antraege::alle(true);
        if (!$l) $o .= '<p class="muted leerstand">Kein Antrag offen.</p>';
        foreach ($l as $a) {
            $name = $namen[$a['mitarbeiter']] ?? '';
            $o .= '<div class="pe-antrag"><p><strong>' . pe_h($name) . '</strong> · ' . Antraege::ARTEN[$a['art']] . '</p><p>' . pe_h(self::text($a)) . '</p>'
                // Zwei Formulare: Enter im Grundfeld darf nie genehmigen
                . '<div class="pe-antrag-form">' . Ansicht::form('antrag-entscheiden', ['id' => (int)$a['id'], 'ja' => 1], 'inline', self::u()) . '<button class="button secondary mit-icon" type="submit">' . Ansicht::ico('haken') . 'Genehmigen</button></form>'
                . '<details class="pe-nein"><summary class="button secondary">Ablehnen</summary>' . Ansicht::form('antrag-entscheiden', ['id' => (int)$a['id'], 'ja' => 0], 'pe-zeile', self::u()) . '<input type="text" name="antwort" maxlength="200" placeholder="Antwort (freiwillig)" aria-label="Antwort an ' . pe_h($name) . '">'
                . '<button class="secondary" type="submit">Ablehnen</button></form></details></div></div>';
        }
        $alt = Antraege::alle(false);
        if ($alt) {
            $frist = pe_modul()->fristen()->wert('antraege');
            $o .= '<details class="how"><summary>Entschiedene Anträge</summary><ul class="pe-liste">';
            foreach ($alt as $a) $o .= '<li><span class="pe-was">' . pe_h($namen[$a['mitarbeiter']] ?? '') . ' · ' . Antraege::ARTEN[$a['art']] . '<small>' . pe_h(self::text($a)) . '</small></span><span>' . self::status($a) . '</span></li>';
            $o .= '</ul><p class="pe-hin">' . ($frist === null ? 'Entschiedene Anträge werden nicht von selbst gelöscht.' : ($frist === 1 ? 'Ein Jahr' : $frist . ' Jahre') . ' nach der Entscheidung werden Anträge von selbst gelöscht.') . '</p></details>';
        }
        return $o . '</section>';
    }

    /** Für „Mein Überblick“ der Basis: nie die Art des Antrags und nie ein Name. */
    public static function hinweise(?array $ich): array {
        $out = [];
        if (Ansicht::$r['urlaub'] && ($n = Antraege::offene()) > 0) $out[] = ['titel' => $n === 1 ? '1 weiterer Antrag offen' : $n . ' weitere Anträge offen', 'text' => 'Bitte genehmigen oder ablehnen.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n, 'link' => self::u()];
        if ($ich && ($n = Antraege::neuEntschieden((int)$ich['id'])) > 0) $out[] = ['titel' => $n === 1 ? 'Ihr Antrag ist entschieden' : $n . ' Ihrer Anträge sind entschieden', 'text' => 'Unter Urlaub → Weitere Anträge ansehen.', 'marke' => 'neu', 'stufe' => 'ok', 'zahl' => $n, 'link' => self::u()];
        return $out;
    }
}
