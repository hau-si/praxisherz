<?php
declare(strict_types=1);
namespace PraxisherzQm;

/** Wundbehandlung: links wählen, rechts die passenden Auflagen aus dem Standard der Praxis; dazu die Seite zum Pflegen und Freigeben. */
final class WundeAnsicht {
    private const HINWEIS = 'Nachschlagehilfe nach dem Standard Ihrer Praxis. Sie beurteilt keine Wunde und ersetzt keine ärztliche Entscheidung. Bitte keine Patientennamen, hier wird nichts gespeichert.';

    /** @param array<string,string> $werte */
    private static function chips(string $name, string $titel, array $werte): string {
        $o = '<fieldset class="qm-risiko"><legend>' . $titel . '</legend><div class="vg-chips fe-chips">';
        foreach ($werte as $k => $t) $o .= '<label class="vg-chip"><input type="radio" name="' . $name . '" value="' . $k . '" data-text="' . qm_h($t) . '">' . qm_h($t) . '</label>';
        return $o . '</div></fieldset>';
    }

    public static function seite(string $meldung): string {
        $r = Ansicht::$r;
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('wunde', 'QM', 'Wundbehandlung') . $meldung;
        $pflegen = !empty($r['schreiben']) || !empty($r['vidieren']) ? '<a class="button secondary mit-icon" href="' . qm_h(Ansicht::u('/wunde/bearbeiten')) . '">' . Ansicht::sym('bearbeiten') . 'Standard pflegen</a>' : '';
        if (!Wunde::an()) return $o . '<section class="card">' . \PraxisherzModul::leer('pflaster', 'Die Wundbehandlung ist ausgeschaltet. Ein Administrator schaltet sie auf der ersten Seite des QM unter „Einstellungen“ ein.', $pflegen) . '</section></div>';
        $f = Wunde::freigabe();
        if (!$f) return $o . '<section class="card">' . \PraxisherzModul::leer('pflaster', 'Der Wundstandard ist noch nicht ärztlich freigegeben oder wurde danach geändert. Bis dahin steht hier kein Vorschlag.', $pflegen) . '</section></div>';
        $links = '<section class="card qm-wunde-wahl">' . self::chips('warn', 'Warnzeichen', ['nein' => 'keine', 'ja' => 'vorhanden']) . '<details class="fold" open><summary><strong>Welche Warnzeichen?</strong></summary><p class="qm-frei">' . Bau::text(Wunde::warnText()) . '</p></details>'
            . self::chips('grund', 'Wundgrund', Wunde::GRUND) . self::chips('exsudat', 'Exsudat', Wunde::EXSUDAT) . '</section>';
        $rechts = '<div class="qm-wunde-warn" role="alert" hidden>' . Ansicht::sym('warnung') . '<strong>Ärztlich vorstellen, bevor eine Auflage gewählt wird.</strong></div><section class="card"><h2>Passende Auflagen</h2><p class="muted" data-qm-wunde-leer>Bitte links Warnzeichen, Wundgrund und Exsudat wählen.</p>'
            . '<table class="qm-tabelle" hidden><thead><tr><th>Auflage</th><th>Wechsel</th><th>Produkt der Praxis</th><th></th></tr></thead><tbody>';
        foreach (Wunde::liste() as $z) $rechts .= '<tr data-grund="' . implode(' ', $z['grund']) . '" data-exsudat="' . implode(' ', $z['exsudat']) . '" data-auflage="' . qm_h($z['name']) . '" data-produkt="' . qm_h($z['produkt']) . '"><td data-t="Auflage"><strong>' . qm_h($z['name']) . '</strong>' . ($z['hinweis'] !== '' ? '<br><small class="muted">' . Bau::text($z['hinweis']) . '</small>' : '') . '</td>'
            . '<td data-t="Wechsel">' . (qm_h($z['wechsel']) ?: '–') . '</td><td data-t="Produkt der Praxis">' . (qm_h($z['produkt']) ?: '–') . ($z['pzn'] !== '' ? '<br><small class="muted">PZN ' . $z['pzn'] . '</small>' : '') . ((int)$z['lieferbar'] === 0 ? '<br>' . Ansicht::tag('zurzeit nicht lieferbar', 'err') : '') . '</td>'
            . '<td>' . ($z['begruendung'] !== '' ? '<button type="button" class="secondary small mit-icon" data-copy="" data-vorlage="' . qm_h($z['begruendung']) . '">' . Ansicht::sym('kopieren') . '<span data-copy-text>Begründungstext kopieren</span></button>' : '') . '</td></tr>';
        $rechts .= '</tbody></table><noscript><p>Für die Auswahl braucht der Browser JavaScript.</p></noscript></section>';
        return $o . '<div class="qm-wunde" data-qm-wunde>' . Bau::raster($links, $rechts, false) . '</div><p class="muted">' . self::HINWEIS . ' Freigegeben am ' . Ansicht::d($f['am']) . ' von ' . qm_h($f['name']) . '.</p>' . ($pflegen !== '' ? '<p>' . $pflegen . '</p>' : '') . '</div>';
    }

    public static function bearbeiten(array $q, string $meldung): string {
        $darf = !empty(Ansicht::$r['schreiben']);
        $hier = Ansicht::u('/wunde/bearbeiten');
        $z = $darf && is_string($q['a'] ?? null) && ctype_digit($q['a']) ? Wunde::eine((int)$q['a']) : null;
        $neu = $darf && ($q['neu'] ?? '') === '1';
        $liste = Wunde::liste();
        $f = Wunde::freigabe();
        $o = '<div class="qm fe">' . Ansicht::seitenkopf('wunde', 'QM', 'Wundstandard pflegen') . $meldung;
        $o .= '<section class="card"><div class="qm-bf-kopf"><h2>Freigabe</h2>' . Ansicht::tag($f ? 'freigegeben' : 'nicht freigegeben', $f ? 'ok' : 'warn') . '</div><p>' . ($f ? 'Am ' . Ansicht::d($f['am']) . ' von ' . qm_h($f['name']) . '. Jede Änderung hebt die Freigabe auf.' : 'Vorschläge erscheinen erst, wenn jemand mit dem Recht zum Vidieren den Inhalt freigegeben hat.') . (Wunde::an() ? '' : ' Die Wundbehandlung ist zurzeit ausgeschaltet.') . '</p>'
            . (!$f && !empty(Ansicht::$r['vidieren']) ? Bau::form($hier, 'wunde-frei', ['stand' => Wunde::stand()], '<label class="check"><input type="checkbox" required> Ich habe Warnzeichen und alle Auflagen ärztlich geprüft.</label><button class="primary mit-icon">' . Ansicht::sym('haken') . 'Freigeben</button>') : '') . '<p><a href="' . qm_h(Ansicht::u('/wunde')) . '">Zur Wundbehandlung</a></p></section>';
        if ($neu || $z) $o .= self::formular($z);
        $o .= '<section class="card"><h2>Warnzeichen</h2>' . ($darf ? Bau::form($hier, 'wunde-warn', ['vorher' => Wunde::vorher(['text' => Wunde::warnText()], ['text'])], '<label>Wann wird die Wunde immer ärztlich vorgestellt?<textarea name="text" rows="4" maxlength="1500" required>' . qm_h(Wunde::warnText()) . '</textarea></label><button class="secondary">Speichern</button>') : '<p class="qm-frei">' . (Bau::text(Wunde::warnText()) ?: '–') . '</p>') . '</section>'
            . '<section class="card"><div class="qm-bf-kopf"><h2>Auflagen</h2>' . ($darf && !$neu ? Bau::ib(Ansicht::u('/wunde/bearbeiten', ['neu' => '1']), 'plus', 'Neue Auflage', 'haupt') : '') . '</div>';
        if (!$liste) return $o . '<p class="muted leerstand">Noch keine Auflage eingetragen.</p></section></div>';
        $o .= '<table class="qm-tabelle"><thead><tr><th>Auflage</th><th>Wundgrund</th><th>Exsudat</th><th>Wechsel</th><th>Produkt</th><th>Lieferbar</th><th></th></tr></thead><tbody>';
        foreach ($liste as $x) {
            $an = (int)$x['lieferbar'] === 1;
            $o .= '<tr><td data-t="Auflage"><strong>' . qm_h($x['name']) . '</strong></td><td data-t="Wundgrund">' . (implode(', ', $x['grund']) ?: 'alle') . '</td><td data-t="Exsudat">' . (implode(', ', $x['exsudat']) ?: 'alle') . '</td><td data-t="Wechsel">' . (qm_h($x['wechsel']) ?: '–') . '</td><td data-t="Produkt">' . (qm_h($x['produkt']) ?: '–') . ($x['pzn'] !== '' ? '<br><small class="muted">PZN ' . $x['pzn'] . '</small>' : '') . '</td><td data-t="Lieferbar">'
                . ($darf ? Bau::form($hier, 'wunde-lieferbar', ['a' => $x['id'], 'an' => $an ? '0' : '1'], '<button class="schalter' . ($an ? ' an' : '') . '" role="switch" aria-checked="' . ($an ? 'true' : 'false') . '" aria-label="' . qm_h($x['name']) . ' lieferbar"></button>', 'inline', ' data-nicht-merken') : ($an ? 'ja' : 'nein')) . '</td><td>'
                . ($darf ? '<span class="qm-bf-aktionen">' . Bau::ib(Ansicht::u('/wunde/bearbeiten', ['a' => $x['id']]), 'bearbeiten', 'Bearbeiten') . Bau::loeschen($hier, 'wunde-loeschen', ['a' => $x['id']], 'Auflage löschen?') . '</span>' : '') . '</td></tr>';
        }
        return $o . '</tbody></table></section></div>';
    }

    private static function formular(?array $z): string {
        $haken = static function (string $name, string $titel, array $werte) use ($z): string {
            $o = '<fieldset class="qm-einordnen"><legend>' . $titel . '</legend>';
            foreach ($werte as $k => $t) $o .= '<label class="check"><input type="checkbox" name="' . $name . '[]" value="' . $k . '"' . ($z && (!$z[$name] || in_array($k, $z[$name], true)) ? ' checked' : '') . '> ' . qm_h($t) . '</label>';
            return $o . '</fieldset>';
        };
        $feld = static fn(string $name, string $titel, int $max, string $extra = ''): string => '<label>' . $titel . '<input name="' . $name . '" maxlength="' . $max . '"' . $extra . ' value="' . qm_h((string)($z[$name] ?? '')) . '"></label>';
        $o = '<h2>' . ($z ? 'Auflage ändern' : 'Neue Auflage') . '</h2>' . $feld('name', 'Auflage', 120, ' required') . $haken('grund', 'Passt bei Wundgrund', Wunde::GRUND) . $haken('exsudat', 'Passt bei Exsudat', Wunde::EXSUDAT)
            . '<div class="qm-felder">' . $feld('wechsel', 'Wechsel', 120) . $feld('produkt', 'Produkt der Praxis', 120) . $feld('pzn', 'PZN', 12, ' inputmode="numeric"') . '</div><label>Hinweis<textarea name="hinweis" rows="2" maxlength="500">' . qm_h($z['hinweis'] ?? '') . '</textarea></label>'
            . '<label>Begründungstext zum Kopieren<textarea name="begruendung" rows="3" maxlength="1000">' . qm_h($z['begruendung'] ?? '') . '</textarea></label><p class="muted fe-klein">Diese Lücken füllt die Seite beim Kopieren: ' . implode(', ', Wunde::LUECKEN) . '.</p>'
            . '<div class="actions"><button>Speichern</button><a class="button secondary" href="' . qm_h(Ansicht::u('/wunde/bearbeiten')) . '">Abbrechen</a></div>';
        return '<section class="card fe-formular">' . Bau::form(Ansicht::u('/wunde/bearbeiten', $z ? ['a' => $z['id']] : ['neu' => '1']), 'wunde-speichern', ['a' => $z['id'] ?? 0, 'vorher' => $z ? Wunde::vorher($z) : ''], $o) . '</section>';
    }
}
