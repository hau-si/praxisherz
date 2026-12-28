<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Seite „Warteliste“: eine Zeile je Wartendem, wer am längsten wartet, steht oben; oben Blasen zum Filtern (warteliste.js). Ein Klick auf eine freie Zeit bietet sie an. Zeiten, die gerade online
 * angeboten sind, holt der Klick zuerst von der Homepage, wie beim Vergeben (kalender.js). Ohne SMS führt die Zeit zu „Termin vergeben“, mit dem Patienten schon im Kopf.
 */
final class WartelisteTabelle extends Ansicht {
    /** So viele freie Zeiten stehen in einer Zeile, möglichst an verschiedenen Tagen. */
    private const ZEITEN = 2;
    /** Ab so vielen Wartenden gibt es ein Suchfeld. */
    private const SUCHE_AB = 10;

    public static function seite(\PraxisherzModul $k): string {
        Warteliste::abgleichen($k);
        Nachricht::abgleichen($k);
        $modus = Warteliste::modus(); $liste = Warteliste::liste($k);
        if (!$liste) return '<section class="card">' . \PraxisherzModul::leer('uhr', $modus === '' ? 'Die Warteliste ist ausgeschaltet.' : 'Gerade wartet niemand. Vormerken geht unter „Termin vergeben“, wenn keine Zeit passt.', $modus === '' ? '' : self::vormerken()) . '</section>';
        usort($liste, static fn(array $a, array $b): int => [$a['zeit'], $a['id']] <=> [$b['zeit'], $b['id']]);
        $paket = Oeffnung::paket($k); $merk = $arten = $je = []; $frei = $laeuft = $fragen = 0; $zeilen = '';
        foreach ($liste as $w) {
            $frage = WartelisteFrist::frage($w);
            $p = $w['stand'] === 'wartet' && $modus !== '' ? self::zeiten($w, $paket, $merk) : [];
            $arten[$w['terminart']] = $w['art_name']; $je[$w['terminart']] = ($je[$w['terminart']] ?? 0) + 1;
            $was = array_keys(array_filter(['frei' => $p, 'angebot' => $w['stand'] === 'angeboten', 'frage' => $frage !== '']));
            $frei += (int)in_array('frei', $was, true); $laeuft += (int)in_array('angebot', $was, true); $fragen += (int)in_array('frage', $was, true);
            $zeilen .= self::zeile($k, $w, $p, $frage, implode(' ', ['art-' . $w['terminart'], ...$was]), $modus !== '');
        }
        arsort($je);
        $blasen = self::blase('', 'Alle', count($liste), true);
        if (count($je) > 1) foreach ($je as $a => $n) $blasen .= self::blase('art-' . $a, $arten[$a], $n);
        foreach (['frei' => ['Zeit frei', $frei], 'angebot' => ['Angebot läuft', $laeuft], 'frage' => ['Noch aktuell?', $fragen]] as $f => [$t, $n]) if ($n) $blasen .= self::blase($f, $t, $n);
        $stand = $modus === '' ? '' : ' data-kal-stand="' . self::a('/stand') . '" data-kal-jetzt="' . TagAnsicht::stand($k) . '"';
        return '<section class="card kal-wl"' . $stand . '><div class="kal-wl-kopf"><div class="vg-chips" role="group" aria-label="Anzeigen">' . $blasen . '</div>' . ($modus === '' ? '' : self::vormerken()) . '</div>'
            . (count($liste) >= self::SUCHE_AB ? '<input type="search" placeholder="Name suchen" aria-label="Name suchen" autocomplete="off" data-filtert="#kal-wl">' : '')
            . '<table class="kal-wl-tab"><thead><tr><th>Patient</th><th>Terminart</th><th aria-sort="descending">wartet seit ' . self::ico('runter') . '</th><th>gilt</th><th>Wunsch</th><th>Freie Zeit anbieten</th><th><span class="sr-only">Entfernen</span></th></tr></thead><tbody id="kal-wl">' . $zeilen . '</tbody></table>'
            . '<p class="muted kal-wl-fuss">' . match ($modus) { 'selbst' => 'Wird etwas frei, bekommt der am längsten Wartende von selbst eine SMS, dann der nächste. Das geschieht nur, solange die Praxis offen ist.', 'vorschlagen' => 'Ein Klick auf eine Zeit hält sie frei und schickt die SMS. Das Angebot gilt ' . Warteliste::FRISTEN[Warteliste::frist()] . '.', default => 'Die Warteliste ist ausgeschaltet. Laufende Angebote gelten weiter.' }
            . ($modus === '' ? '' : ' Gezeigt werden freie Zeiten der nächsten vier Wochen.') . '</p></section>';
    }

    private static function vormerken(): string { return '<a class="button secondary small mit-icon" href="' . self::a('/vergeben#warteliste') . '">' . self::ico('plus') . 'Vormerken</a>'; }
    private static function blase(string $f, string $text, int $n, bool $an = false): string { return '<button type="button" class="vg-chip' . ($an ? ' on' : '') . '" data-kal-wl="' . self::h($f) . '" aria-pressed="' . ($an ? 'true' : 'false') . '">' . self::h($text) . ' ' . $n . '</button>'; }

    /** Zuerst an verschiedenen Tagen; ist nur an einem etwas frei, dort mehrere. @return list<array{beginn:int, tag:string, uhr:string, online:bool}> */
    private static function zeiten(array $w, array $paket, array &$merk): array {
        $p = Warteliste::passend($w, $paket, self::ZEITEN, $merk, true, 1);
        return $p && count($p) < self::ZEITEN ? Warteliste::passend($w, $paket, self::ZEITEN, $merk, true) : $p;
    }

    /** „19 Wochen“, „4 Tage“, „heute“ */
    public static function dauer(int $zeit): string {
        $d = Zeit::abstand(Zeit::tagVon($zeit), Zeit::heute());
        return $d < 1 ? 'heute' : ($d < 14 ? self::n($d, 'Tag', 'Tage') : ($d < 365 ? intdiv($d, 7) . ' Wochen' : intdiv($d * 12, 365) . ' Monate'));
    }

    /** „30.06.“, in einem anderen Jahr „30.06.2028“ */
    private static function am(string $tag): string { return Zeit::datum($tag) . (substr($tag, 0, 4) === substr(Zeit::heute(), 0, 4) ? '' : substr($tag, 0, 4)); }

    private static function wunsch(array $w): string {
        $tage = implode(', ', array_map(static fn(int $t): string => ucfirst((string)array_keys(Zeit::TAGE)[$t - 1]), $w['tage']));
        return implode(' ', array_filter([$tage, ['vm' => 'vormittags', 'nm' => 'nachmittags'][$w['haelfte']] ?? ''])) ?: 'jede Zeit';
    }

    /** @param list<array{beginn:int, tag:string, uhr:string, online:bool}> $frei */
    private static function zeile(\PraxisherzModul $k, array $w, array $frei, string $frage, string $was, bool $an): string {
        $p = $w['patient']; $n = count($w['abgelehnt']);
        $klein = static fn(string $t, string $klasse = 'muted'): string => $t === '' ? '' : '<small class="' . $klasse . '">' . $t . '</small>';
        $offer = $w['stand'] === 'angeboten' ? self::angebot($k, $w) : self::anbieten($k, $w, $frei, $an);
        $hinweise = implode(' ', Regeln::hinweise($k, $p, $w['terminart']));
        $hatte = WartelisteFrist::hatte($w); $genug = $n >= Warteliste::VERSUCHE && $w['stand'] === 'wartet' && Warteliste::modus() === 'selbst';      // von selbst kommt dann nichts mehr
        $gilt = ($w['bis'] === WartelisteFrist::OFFEN ? WartelisteFrist::BIS[0] : 'bis ' . self::am($w['bis'])) . ($w['von'] > Zeit::heute() ? $klein('ab ' . self::am($w['von'])) : '');
        if ($frage !== '') $gilt = '<span class="tag warn">' . ($frage === 'vorbei' ? 'Wartezeit vorbei' : 'Noch aktuell?') . '</span><div class="kal-wl-frage">' . self::form('warte-weiter', ['id' => $w['id']], '<button class="secondary small">' . ($frage === 'vorbei' ? 'Weiter bis ' . self::am(WartelisteFrist::weiterBis($w)) : 'Ja, wartet weiter') . '</button>', 'inline') . '</div>';
        $weg = $w['stand'] === 'angeboten' ? self::form('warte-nein', ['id' => $w['id']], self::kreuz('Braucht keinen Termin mehr'), 'inline') : self::form('warte-weg', ['id' => $w['id']], self::kreuz('Von der Warteliste nehmen'), 'inline');
        return '<tr data-kal-was="' . self::h($was) . '"><td>' . self::name($p['nachname'] . ($p['vorname'] !== '' ? ', ' . $p['vorname'] : '')) . '<small class="muted" data-kal-p>' . ($p['geburtsdatum'] !== '' ? Zeit::datum($p['geburtsdatum']) . substr($p['geburtsdatum'], 0, 4) : '') . '</small>'
            . ($w['notiz'] !== '' ? '<small class="kal-notiz" data-kal-p>' . self::ico('notiz') . self::h($w['notiz']) . '</small>' : '') . '</td>'
            . '<td>' . self::h($w['art_name']) . $klein(self::h($hinweise), 'kal-wl-regel') . $klein($hatte === '' ? '' : 'Hatte am ' . self::am($hatte) . ' einen Termin. Wartet er noch?', 'kal-wl-regel') . '</td>'
            . '<td data-t="wartet seit"><strong title="seit ' . self::am(Zeit::tagVon($w['zeit'])) . '">' . self::dauer($w['zeit']) . '</strong>' . $klein($n ? 'schon ' . $n . ' × angeboten' : '') . ($genug ? '<span class="tag warn">bitte anrufen</span>' : '') . '</td>'
            . '<td data-t="gilt">' . $gilt . '</td><td data-t="Wunsch">' . self::wunsch($w) . '</td><td class="kal-wl-zeit">' . $offer . '</td><td class="kal-wl-weg">' . $weg . '</td></tr>';
    }

    private static function kreuz(string $titel): string { return '<button class="ib rot" title="' . $titel . '" aria-label="' . $titel . '" data-loeschen="Von der Liste nehmen?">' . self::ico('loeschen') . '</button>'; }

    private static function angebot(\PraxisherzModul $k, array $w): string {
        $t = Termine::eins($k, $w['angebot']);
        $andere = $t ? array_values(array_filter(Termine::fuerPatient($k, $w['patient'], true), static fn(array $x): bool => $x['id'] !== $w['angebot'] && $x['terminart'] === $w['terminart'])) : [];
        return '<div>' . ($t ? '<strong><a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '">' . Zeit::nah($t['tag']) . ' ' . $t['uhr'] . '</a></strong> ' : '') . '<span class="tag warn">Angebot bis ' . Zeit::uhrVon($w['angebot_bis']) . ' Uhr</span></div>'
            . ($t && ($t['sms']['stand'] ?? '') === 'fehler' ? '<small class="kal-fehler">SMS nicht verschickt, bitte anrufen</small>' : '') . ($andere ? '<small class="muted">Hat schon einen Termin am ' . Zeit::kurz($andere[0]['tag']) . '. Nimmt er an, diesen bitte absagen.</small>' : '')
            . '<div class="kal-knoepfe">' . self::form('warte-ja', ['id' => $w['id']], '<button class="primary small">Nimmt an</button>', 'inline') . self::form('warte-nein', ['id' => $w['id'], 'weiter' => 1], '<button class="secondary small">Passt nicht</button>', 'inline') . '</div>';
    }

    /** @param list<array{beginn:int, tag:string, uhr:string, online:bool}> $frei */
    private static function anbieten(\PraxisherzModul $k, array $w, array $frei, bool $an): string {
        if (!$frei) return !$an || WartelisteFrist::frage($w) === 'vorbei' ? '' : '<span class="muted">' . ((int)(Terminarten::eine($w['terminart'])['aktiv'] ?? 0) ? 'noch nichts frei' : 'Terminart ist ausgeschaltet') . '</span>';
        $ohne = Warteliste::ohneSms($w); $o = '';
        foreach ($frei as $p) {
            $text = Zeit::nah($p['tag']) . ' ' . $p['uhr']; $seite = '/vergeben?art=' . $w['terminart'] . '&beginn=' . $p['beginn'];
            // Holen wie beim Vergeben; danach geht das Formular ab, ohne SMS weiter zu „Termin vergeben“
            $online = static fn(string $ziel, string $tut): string => str_replace('type="button"', 'type="button"' . ($ziel === '' ? ' data-kal-abschicken' : '') . ' title="Gerade online angeboten, wird erst geholt" aria-label="' . $text . ' online angeboten, holen und ' . $tut . '"', TagAnsicht::holen($w['terminart'], $p['beginn'], $text, $ziel, 'secondary small online'));
            $o .= $ohne !== '' ? ($p['online'] ? $online($seite, 'vergeben') : '<a class="button secondary small" href="' . self::a($seite) . '" aria-label="' . $text . ' vergeben">' . $text . '</a>')
                : self::form('warte-anbieten', ['id' => $w['id'], 'beginn' => $p['beginn']], $p['online'] ? $online('', 'anbieten') : '<button class="secondary small" title="Zeit halten und SMS schicken" aria-label="' . $text . ' anbieten">' . $text . '</button>', 'inline');
        }
        if ($ohne === '') return '<div class="kal-knoepfe">' . $o . '</div>';
        $p = $w['patient']; $nr = self::nummer($w);
        $tab = json_encode(['quelle' => $p['nummer'] !== '' ? 'telefonbuch' : 'hand'] + array_intersect_key($p, ['vorname' => 1, 'nachname' => 1, 'geburtsdatum' => 1, 'nummer' => 1]), JSON_UNESCAPED_UNICODE);
        return '<div class="kal-knoepfe" data-kal-wl-patient="' . self::h((string)$tab) . '">' . $o . '</div><small class="muted">' . ($ohne === 'Keine Handynummer eingetragen.' ? 'anrufen, keine Handynummer' : self::h($ohne) . ' Bitte anrufen') . ($nr !== '' ? ': <span data-kal-p>' . self::h($nr) . '</span>' : '') . '</small>';
    }

    private static function nummer(array $w): string { $n = Telefonliste::nummern(['patient' => $w['patient'], 'rueckruf' => '', 'handy' => $w['handy'], 'handy_von' => $w['handy_von'], 'quelle' => 'team', 'menue' => 0])['liste'][0]['nummer'] ?? ''; return $n === '' ? '' : self::nr((string)$n); }
}
