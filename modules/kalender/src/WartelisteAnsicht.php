<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Warteliste (Klasse Warteliste): eigene Seite, Zeile über der Tagesliste, Feld unter „Termin vergeben“, Einstellung. */
final class WartelisteAnsicht extends Ansicht {
    /** Unter „Termin vergeben“: vormerken, wenn keine Zeit passt. '' = ausgeschaltet */
    public static function vormerken(array $art): string {
        if (!Warteliste::an()) return '';
        $bis = $tage = '';
        foreach (Warteliste::BIS as $t => $text) $bis .= '<option value="' . $t . '"' . ($t === 28 ? ' selected' : '') . '>' . $text . '</option>';
        foreach (array_slice(array_keys(Zeit::TAGE), 0, 5) as $i => $t) $tage .= self::chip('checkbox', 'warte_tage[]', (string)($i + 1), ucfirst((string)$t), false, ' form="kal-form"');
        $h = '';
        foreach (['' => 'egal', 'vm' => 'vormittags', 'nm' => 'nachmittags'] as $w => $text) $h .= self::chip('radio', 'warte_haelfte', $w, $text, $w === '', ' form="kal-form"');
        return '<details class="kal-selbst kal-warte-neu" id="warteliste"><summary class="button secondary mit-icon">' . self::ico('uhr') . 'Auf die Warteliste</summary><div>'
            . '<p>' . self::h((string)$art['name']) . ', sobald etwas frei wird.</p><div class="vg-chips" role="group" aria-label="Tageszeit">' . $h . '</div><div class="vg-chips" role="group" aria-label="Wochentage">' . $tage . '</div><p class="muted">Kein Tag angetippt: alle Tage passen.</p>'
            . '<label>Wartet höchstens<select name="warte_bis" form="kal-form">' . $bis . '</select></label><label>Notiz <small class="muted">freiwillig</small><input name="warte_notiz" maxlength="200" autocomplete="off" form="kal-form"></label>'
            . '<button class="primary mit-icon" form="kal-form" name="aktion" value="warte-neu" formnovalidate>' . self::ico('uhr') . '<span>Vormerken</span></button></div></details>';
    }

    /** Zeile über der Tagesliste, nur wenn jemand wartet */
    public static function kasten(): string {
        if (!Warteliste::an()) return '';
        ['wartet' => $w, 'angeboten' => $a] = Warteliste::zahlen();
        return $w + $a === 0 ? '' : '<p class="kal-warte-zeile"><a class="button secondary small mit-icon" href="' . self::a('/warteliste') . '">' . self::ico('uhr') . 'Warteliste: ' . implode(', ', array_filter([$w ? $w . ' ' . ($w === 1 ? 'wartet' : 'warten') : '', $a ? self::n($a, 'Angebot läuft', 'Angebote laufen') : ''])) . '</a></p>';
    }

    /** Marke am Termin: „Angebot bis 12:00“ mit Weg zur Warteliste */
    public static function marke(int $termin): string { return ($bis = Warteliste::bisFuer($termin)) ? ' <a class="tag warn" href="' . self::a('/warteliste') . '">Angebot bis ' . Zeit::uhrVon($bis) . '</a>' : ''; }

    public static function seite(\PraxisherzModul $k): string {
        Warteliste::abgleichen($k);
        Nachricht::abgleichen($k);
        $zurueck = '<p><a href="' . self::a('/') . '">Zurück zur Tagesliste</a></p>';
        $liste = Warteliste::liste($k);
        $modus = Warteliste::modus();
        if (!$liste) return '<section class="card">' . \PraxisherzModul::leer('uhr', $modus === '' ? 'Die Warteliste ist ausgeschaltet.' : 'Gerade wartet niemand. Vormerken geht unter „Termin vergeben“, wenn keine Zeit passt.') . '</section>' . $zurueck;
        $paket = Oeffnung::paket($k); $merk = []; $o = ['angeboten' => '', 'passt' => '', 'wartet' => ''];
        foreach ($liste as $w) {
            $p = $w['stand'] === 'wartet' && $modus !== '' ? Warteliste::passend($w, $paket, 3, $merk) : [];
            $o[$w['stand'] === 'angeboten' ? 'angeboten' : ($p ? 'passt' : 'wartet')] .= self::zeile($k, $w, $p);
        }
        $aus = '<p class="muted">' . match ($modus) { 'selbst' => 'Wird etwas frei, bekommt der am längsten Wartende von selbst eine SMS, dann der nächste. Das geschieht nur, solange die Praxis offen ist.', 'vorschlagen' => 'Ein Klick auf eine Zeit hält sie frei und schickt die SMS. Das Angebot gilt ' . Warteliste::FRISTEN[Warteliste::frist()] . '.', default => 'Die Warteliste ist ausgeschaltet. Laufende Angebote gelten weiter.' } . '</p>';
        foreach (['angeboten' => 'Angebot läuft', 'passt' => 'Passende Zeit frei', 'wartet' => 'Wartet noch'] as $s => $titel) if ($o[$s] !== '') $aus .= '<section class="card kal-links-liste kal-warte"><h2>' . $titel . '</h2><ul>' . $o[$s] . '</ul></section>';
        return $aus . $zurueck;
    }

    private static function wunsch(array $w): string {
        $tage = implode(', ', array_map(static fn(int $t): string => ucfirst((string)array_keys(Zeit::TAGE)[$t - 1]), $w['tage']));
        return implode(', ', array_filter([$tage, ['vm' => 'vormittags', 'nm' => 'nachmittags'][$w['haelfte']] ?? ''])) ?: 'jede Zeit';
    }

    private static function zeile(\PraxisherzModul $k, array $w, array $frei): string {
        $name = trim($w['patient']['vorname'] . ' ' . $w['patient']['nachname']);
        $n = count($w['abgelehnt']);
        $o = '<li><div>' . self::ico($w['symbol']) . '<span>' . self::name($name) . ' <span class="muted" data-kal-p>' . self::geb((string)$w['patient']['geburtsdatum']) . '</span> <span class="muted">' . self::h($w['art_name']) . '</span><small class="muted kal-klein">' . self::wunsch($w) . ', wartet seit ' . Zeit::kurz(Zeit::tagVon($w['zeit']))
            . ' bis ' . Zeit::kurz($w['bis']) . ($n ? ', schon ' . $n . ' × angeboten' : '') . '</small>' . ($w['notiz'] !== '' ? '<small class="kal-notiz" data-kal-p>' . self::ico('notiz') . self::h($w['notiz']) . '</small>' : '') . '</span></div>';
        if ($w['stand'] === 'angeboten') {
            $t = Termine::eins($k, $w['angebot']);
            $andere = $t ? array_values(array_filter(Termine::fuerPatient($k, $w['patient'], true), static fn(array $x): bool => $x['id'] !== $w['angebot'] && $x['terminart'] === $w['terminart'])) : [];
            return $o . '<div><strong>' . ($t ? '<a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '">' . Zeit::kurz($t['tag']) . ', ' . $t['uhr'] . ' Uhr</a>' : '') . '</strong> <span class="tag warn">bis ' . Zeit::uhrVon($w['angebot_bis']) . ' Uhr</span>'
                . ($t && ($t['sms']['stand'] ?? '') === 'fehler' ? ' <small class="kal-fehler">SMS nicht verschickt, bitte anrufen</small>' : '') . ($andere ? '<small class="muted kal-klein">Hat schon einen Termin am ' . Zeit::kurz($andere[0]['tag']) . '. Nimmt er an, diesen bitte absagen.</small>' : '') . '</div><div class="kal-knoepfe">'
                . self::form('warte-ja', ['id' => $w['id']], '<button class="primary small">Nimmt an</button>', 'inline') . self::form('warte-nein', ['id' => $w['id'], 'weiter' => 1], '<button class="secondary small">Passt nicht</button>', 'inline')
                . self::form('warte-nein', ['id' => $w['id']], '<button class="ib rot" title="Braucht keinen Termin mehr" aria-label="Braucht keinen Termin mehr" data-loeschen="Von der Liste nehmen?">' . self::ico('loeschen') . '</button>', 'inline') . '</div></li>';
        }
        $ohne = $frei ? Warteliste::ohneSms($w) : ''; $knoepfe = '';
        foreach ($frei as $p) $knoepfe .= $ohne === '' ? self::form('warte-anbieten', ['id' => $w['id'], 'beginn' => $p['beginn']], '<button class="secondary small" title="Zeit halten und SMS schicken" aria-label="' . Zeit::nah($p['tag']) . ' ' . $p['uhr'] . ' anbieten">' . Zeit::nah($p['tag']) . ' ' . $p['uhr'] . '</button>', 'inline') : '<a class="button secondary small" href="' . self::a('/vergeben?art=' . $w['terminart'] . '&beginn=' . $p['beginn']) . '">' . Zeit::nah($p['tag']) . ' ' . $p['uhr'] . '</a>';
        return $o . '<div>' . ($ohne !== '' ? '<small class="muted kal-klein">' . self::h($ohne) . ' Bitte anrufen' . (($nr = self::nummer($w)) !== '' ? ': <span data-kal-p>' . self::h($nr) . '</span>' : '') . '.</small>' : '') . '</div><div class="kal-knoepfe">' . ($knoepfe !== '' && $ohne === '' ? '<span class="muted">Anbieten:</span>' : '') . $knoepfe
            . self::form('warte-weg', ['id' => $w['id']], '<button class="ib rot" title="Von der Warteliste nehmen" aria-label="Von der Warteliste nehmen" data-loeschen="Von der Liste nehmen?">' . self::ico('loeschen') . '</button>', 'inline') . '</div></li>';
    }

    private static function nummer(array $w): string { $n = Telefonliste::nummern(['patient' => $w['patient'], 'rueckruf' => '', 'handy' => $w['handy'], 'handy_von' => $w['handy_von'], 'quelle' => 'team', 'menue' => 0])['liste'][0]['nummer'] ?? ''; return $n === '' ? '' : self::nr((string)$n); }

    /** Abschnitt unter „Erinnerung und SMS“ */
    public static function einstellung(\PraxisherzModul $k): string {
        $modus = Warteliste::modus(); $w = $f = '';
        foreach (Warteliste::MODI as $m => $text) $w .= self::chip('radio', 'modus', $m, $text, $m === $modus);
        foreach (Warteliste::FRISTEN as $m => $text) $f .= '<option value="' . $m . '"' . ($m === Warteliste::frist() ? ' selected' : '') . '>' . $text . '</option>';
        $morgen = (int)Zeit::punkt(Zeit::plus(Zeit::heute(), 1), 630);
        $text = Warteliste::text($k, $morgen, (int)Zeit::punkt(Zeit::heute(), 720));
        return self::form('warte-einstellen', [], '<h3>Warteliste ' . \PraxisherzModul::hilfe('Wer gern früher käme, wird unter „Termin vergeben“ mit seinen Wunschzeiten vorgemerkt. Ein Angebot hält die Zeit bis zur Frist frei. Meldet sich der Patient nicht, wird sie wieder frei und der nächste ist dran.') . '</h3>'
            . '<div class="vg-chips" role="group" aria-label="Warteliste">' . $w . '</div>' . ($modus === '' ? '<input type="hidden" name="frist" value="' . Warteliste::frist() . '">' : '<label>Ein Angebot gilt<select name="frist">' . $f . '</select></label>' . self::wortlaut($text, mb_strlen($text))
            . ($modus === 'selbst' ? '<p class="muted">Verschickt wird nur, solange die Praxis bis zum Ende der Frist offen ist, und höchstens ' . Warteliste::VERSUCHE . ' Angebote je Patient.</p>' : '')) . '<button>Speichern</button>', 'kal-einst', ' id="warteliste"');
    }
}
