<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Wartende auf der Tagesseite, Aushang zum Selbst-Anmelden samt Einstellung, Zahlen je Woche. */
final class WartendeAnsicht extends Ansicht {
    /** Zeile über der Tagesliste, aufgeklappt mit Namen; '' = niemand wartet */
    public static function kasten(\PraxisherzModul $k): string {
        $w = Anmeldung::wartende($k);
        if (!$w) return '';
        $o = '';
        foreach ($w as $z) $o .= '<li><a href="' . self::a('/?id=' . $z['id']) . '#t' . $z['id'] . '"><strong>' . $z['uhr'] . '</strong> ' . self::name($z['name']) . '</a> <span class="muted" data-kal-p>' . self::geb((string)$z['patient']['geburtsdatum']) . '</span><span class="kal-wartet">da seit ' . Zeit::uhrVon($z['seit']) . ', ' . $z['minuten'] . ' Min.'
            . ($z['selbst'] ? ' <small class="muted">selbst angemeldet</small>' : '') . '</span></li>';
        $lang = max(array_column($w, 'minuten'));
        return '<details class="card kal-wartende" id="wartende"' . (count($w) <= 5 ? ' open' : '') . '><summary>' . self::ico('team') . '<strong>' . (count($w) === 1 ? '1 Patient wartet' : count($w) . ' Patienten warten') . '</strong><span class="muted">am längsten ' . $lang . ' Min.</span></summary><ul>' . $o . '</ul></details>';
    }

    /** Abschnitt unter „Online buchen“ */
    public static function einstellung(): string {
        $an = Anmeldung::an(); $fehlt = Anmeldung::fehlt();
        $o = '<h3 id="sprachen">Andere Sprachen</h3><p>Über den Terminformularen der Homepage wählt der Patient Deutsch, Englisch, Türkisch, Ukrainisch oder Russisch, auch für die Notfallhinweise. Ihre eigenen Texte und die SMS bleiben deutsch.</p>'
            . (Anmeldung::kann() || Anmeldung::sprachen() ? self::form('sprachen-an', ['an' => Anmeldung::sprachen() ? 0 : 1], '<button class="secondary">' . (Anmeldung::sprachen() ? 'Ausschalten' : 'Einschalten') . '</button>', 'inline') : '<p class="muted">Geht mit der neuen Fassung des Plugins auf Ihrer Homepage.</p>')
            . '<h3 id="anmelden">Selbst anmelden am Eingang</h3><p>Der Patient scannt Ihren Aushang und gibt Nachname und Geburtsdatum ein. Hier steht er dann als „ist da“. Wer nicht gefunden wird, geht wie immer zum Empfang.</p>';
        if ($fehlt !== '') $o .= '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . self::h($fehlt) . '</div></div>';
        if (!$an) return $o . ($fehlt === '' ? self::form('anmelden-an', ['an' => 1], '<button class="secondary">Einschalten</button>', 'inline') : '');
        return $o . '<div class="row-buttons">' . ($fehlt === '' ? '<a class="button primary mit-icon" href="' . self::a('/aushang') . '" target="_blank" rel="noopener">' . self::ico('drucken') . 'Aushang drucken</a>' : '')
            . self::form('anmelden-neu', [], '<button class="secondary" data-frage="Alter Aushang ungültig?" title="Der bisherige Aushang gilt danach nicht mehr">Neuer QR-Code</button>', 'inline') . self::form('anmelden-an', ['an' => 0], '<button class="secondary">Ausschalten</button>', 'inline') . '</div>';
    }

    /** Aushang als eigene Seite ohne Rahmen */
    public static function aushang(\PraxisherzModul $k): string {
        $a = Anmeldung::an() && Anmeldung::fehlt() === '' ? Anmeldung::adresse() : '';
        $kopf = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Aushang zum Anmelden</title><link rel="stylesheet" href="' . self::datei('druck.css') . '"><script src="' . self::datei('kalender.js') . '" defer></script></head><body class="kal-druck kal-aushang">'
            . '<p class="nicht-drucken">' . ($a !== '' ? '<button type="button" data-drucken>Drucken</button> ' : '') . '<a href="' . self::a('/einstellungen') . '#online">Zurück</a></p>';
        if ($a === '') return $kopf . '<p>Der Aushang ist noch nicht fertig. ' . self::h(Anmeldung::an() ? Anmeldung::fehlt() : 'Bitte zuerst das Anmelden einschalten.') . '</p></body></html>';
        return $kopf . '<main><p>' . self::h($k->praxis()['name']) . '</p><h1>Sie haben einen Termin?</h1><p class="gross">Hier anmelden und Platz nehmen.</p><div class="qr">' . Qr::svg($a, 'role="img" aria-label="QR-Code zum Anmelden"') . '</div>'
            . '<p>Code mit dem Handy scannen, Nachname und Geburtsdatum eingeben.</p><p>Ohne Handy, ohne Termin oder zum ersten Mal hier? Bitte kommen Sie zum Empfang.</p></main></body></html>';
    }

    /** Seite „Zahlen je Woche“ */
    public static function auswertung(string $art): string {
        $arten = Terminarten::liste();
        if (!in_array($art, array_column($arten, 'kennung'), true)) $art = '';
        $chips = '';
        if (count($arten) > 1) foreach ([['kennung' => '', 'name' => 'Alle'], ...$arten] as $a) $chips .= '<a class="vg-chip' . ($a['kennung'] === $art ? ' on' : '') . '"' . ($a['kennung'] === $art ? ' aria-current="true"' : '') . ' href="' . self::a('/zahlen' . ($a['kennung'] !== '' ? '?art=' . rawurlencode((string)$a['kennung']) : '')) . '">' . self::h((string)$a['name']) . '</a>';
        $wochen = Auswertung::wochen($art);
        while ($wochen && !array_filter(end($wochen))) array_pop($wochen);
        $o = '<section class="card">' . ($chips !== '' ? '<div class="vg-chips">' . $chips . '</div>' : '');
        if (!$wochen) return $o . \PraxisherzModul::leer('tabelle', 'Noch keine vergangenen Termine.') . '</section>';
        $o .= '<div class="kal-zahlen"><table><thead><tr><th>Woche ab</th>';
        foreach (Auswertung::WAS as $t) $o .= '<th>' . ucfirst($t) . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($wochen as $mo => $z) {
            $o .= '<tr><th scope="row">' . Zeit::kurz($mo) . ($mo === Zeit::montag(Zeit::heute()) ? ' <small class="muted">bis gestern</small>' : '') . '</th>';
            foreach ($z as $was => $n) $o .= '<td>' . $n . ($was === 'nicht_erschienen' && $n && $z['termine'] ? ' <small class="muted">(' . (int)round(100 * $n / $z['termine']) . ' %)</small>' : '') . '</td>';
            $o .= '</tr>';
        }
        return $o . '</tbody></table></div><p class="muted">Nur Summen, ohne Patienten. Homepage, Telefonmenü und Team sagen, wer den Termin eingetragen hat. Telefontermine, die niemand annahm, zählen als nicht erschienen. Aufgehoben zwei Jahre.</p></section>';
    }
}
