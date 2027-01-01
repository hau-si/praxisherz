<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Seiten der Zeiterfassung: Stempeluhr und eigene Woche auf „Meine Zeit“ (Entwurf A, Wahl des Nutzers 02.12.2026), Monatsliste mit
 * Korrektur und Nachtrag (immer mit Grund), Übersicht für die Praxisleitung, Reiter „Zeiten“ der Akte, Terminal für den Chip-Leser.
 */
final class ZeitAnsicht {
    private static function r(string $recht): bool { return Ansicht::$r[$recht] ?? false; }

    private static function knopf(string $art, string $text, string $symbol, string $klasse, string $ziel): string {
        return Ansicht::form('stempeln', ['art' => $art], 'inline', $ziel) . '<button class="' . $klasse . ' mit-icon pe-stempel" type="submit">' . Ansicht::ico($symbol) . pe_h($text) . '</button></form>';
    }

    /** Die große Stempeluhr mit Stand, Knöpfen und den Warnungen des Tages. */
    public static function uhr(array $m): string {
        $jetzt = Zeiten::jetzt();
        $s = Zeiten::stand((int)$m['id'], $jetzt);
        $heute = Zeiten::tage($m, Zeiten::heute(), Zeiten::heute(), $jetzt)[Zeiten::heute()] ?? null;
        // Wer vor Mitternacht gekommen ist, arbeitet am Tag des Kommens weiter.
        if ($s['eintrag'] && $s['eintrag']['tag'] !== Zeiten::heute()) $heute = Zeiten::tage($m, $s['eintrag']['tag'], $s['eintrag']['tag'], $jetzt)[$s['eintrag']['tag']] ?? null;
        $ziel = Ansicht::u('/');
        $o = '<section class="card pe-uhr ' . $s['stand'] . '" id="uhr"><p class="pe-uhrzeit"' . (Zeiten::$jetzt === null ? ' data-pe-uhr' : '') . ' aria-label="Uhrzeit">' . date('H:i', $jetzt) . '</p><p class="pe-datum">' . Zeiten::wochentag(Zeiten::heute()) . ', ' . Personal::d(Zeiten::heute()) . '</p>';
        $o .= match ($s['stand']) {
            'an' => '<p class="pe-stand">' . Ansicht::tag('anwesend', 'ok') . ' seit ' . Zeiten::uhr($s['seit']) . ' Uhr</p><div class="pe-stempel-reihe">' . self::knopf('geht', 'Gehen', 'zurueck', 'button primary', $ziel) . self::knopf('pause', 'Pause', 'pause', 'button secondary', $ziel) . '</div>',
            'pause' => '<p class="pe-stand">' . Ansicht::tag('Pause', 'warn') . ' seit ' . Zeiten::uhr($s['seit']) . ' Uhr</p><div class="pe-stempel-reihe">' . self::knopf('weiter', 'Pause beenden', 'weiter', 'button primary', $ziel) . self::knopf('geht', 'Gehen', 'zurueck', 'button secondary', $ziel) . '</div>',
            default => '<p class="pe-stand">' . Ansicht::tag('nicht eingestempelt', 'opt') . '</p><div class="pe-stempel-reihe">' . self::knopf('kommt', 'Kommen', 'uhr', 'button primary', $ziel) . '</div>',
        };
        $um = [(int)Zeiten::einstellung('zeit_um_kommt'), (int)Zeiten::einstellung('zeit_um_geht')];
        if ($um[0] + $um[1] > 0) $o .= '<p class="pe-hin">Umkleidezeit wird dazugerechnet: ' . implode(', ', array_filter([$um[0] > 0 ? $um[0] . ' Min. beim Kommen' : '', $um[1] > 0 ? $um[1] . ' Min. beim Gehen' : ''])) . '.</p>';
        // Wer es selbst eintragen darf, bekommt darüber die Karte „Arbeitszeit bestätigen“ (luecken).
        if (($v = $s['vergessen']) && !Zeiten::selbstErlaubt($v['tag']) && !self::r('zeiten')) $o .= '<p class="notice warn">Am ' . Personal::d($v['tag']) . ' fehlt Ihre Abmeldung. Bitte der Praxisleitung Bescheid geben.</p>';
        if ($heute && $s['stand'] !== 'aus') {
            $arbeit = $heute['anwesend'] - $heute['pause'];
            $grenze = Zeiten::jugend($m, Zeiten::heute()) ? 480 : 600;
            if ($arbeit >= $grenze) $o .= '<p class="error" role="alert">Sie haben heute ' . Zeiten::hm($arbeit) . ' Std. gearbeitet. Mehr als ' . intdiv($grenze, 60) . ' Stunden am Tag sind nicht erlaubt. Bitte jetzt „Gehen“ stempeln.</p>';
            elseif ($arbeit >= $grenze - 30) $o .= '<p class="notice warn">Sie haben heute schon ' . Zeiten::hm($arbeit) . ' Std. gearbeitet. Nach ' . intdiv($grenze, 60) . ' Stunden ist Schluss.</p>';
            foreach (Zeiten::jugend($m, Zeiten::heute()) ? Zeiten::PFLICHT_JUGEND : Zeiten::PFLICHT as [$schwelle, $min]) {   // höchste Schwelle zuerst
                if ($s['stand'] === 'an' && $arbeit >= $schwelle - 30 && $heute['zaehlt'] < $min) {
                    $o .= '<p class="notice warn">' . ($arbeit > $schwelle ? 'Ihnen fehlt noch Pause: ' : 'Bald ist eine Pause fällig: ') . 'bei mehr als ' . Zeiten::hm($schwelle) . ' Std. Arbeit insgesamt ' . $min . ' Minuten (bisher ' . $heute['zaehlt'] . ').</p>';
                    break;
                }
            }
        }
        return $o . '</section>';
    }

    /** Karte „Arbeitszeit bestätigen“ auf „Mein Bereich“: „Gehen“ vergessen oder ein ganzer Tag ohne Zeit (Stempelluecken), mit einem Tipp erledigt. */
    public static function luecken(array $m): string {
        $alle = Stempelluecken::offene($m, self::r('zeiten'));
        if (!$alle) return '';
        $ziel = Ansicht::u('/');
        $o = '<section class="card pe-luecken" id="luecken"><h2>Arbeitszeit bestätigen</h2><ul class="pe-liste">';
        foreach (array_slice($alle, 0, 4) as $l) {
            $geht = $l['art'] === 'geht';
            $tipp = Stempelluecken::tippbar($l);
            // Pause ohne Ende: das Feld nennt den Anfang, das Ende trägt die Person ein
            $pausen = $geht && $l['offen'] !== '' ? ltrim($l['pausen'] . ', ', ', ') . preg_replace('/^.*?(\d\d:\d\d).*$/', '$1-', $l['offen']) : $l['pausen'];
            $o .= '<li><div><strong>' . pe_h(Stempelluecken::text($l)) . '</strong>' . (Zeiten::ohneAntrag($l['tag']) ? '' : '<small class="pe-klein">Für diesen Tag gibt die Praxisleitung Ihre Angabe noch frei.</small>') . '</div><div class="pe-luecke-wahl">'
                . ($tipp ? Ansicht::form('zeit-luecke', ['schluessel' => $l['schluessel']], 'inline', $ziel) . '<button class="secondary mit-icon" type="submit">' . Ansicht::ico('ok') . pe_h(Stempelluecken::knopf($l)) . '</button></form>' : '')
                . (!$geht && self::r('urlaub') ? '<a class="button secondary" href="' . pe_h(Ansicht::u('/urlaub', ['neu' => 1, 'von' => $l['tag'], 'bis' => $l['tag']])) . '">Ich war nicht da</a>' : '')
                . '<details class="pe-luecke-andere"' . (!$tipp && count($alle) === 1 ? ' open' : '') . '><summary class="button secondary">' . ($tipp ? 'Andere Zeit' : 'Zeit eintragen') . '</summary>'
                . Ansicht::form($geht ? 'zeit-aendern' : 'zeit-nachtragen', ['id' => $l['id'], 'ma' => $m['id'], 'tag' => $l['tag']] + ($geht ? ['kommt' => $l['kommt']] + ($l['offen'] === '' ? ['pausen' => $l['pausen']] : []) : []), 'pe-form', $ziel) . '<div class="pe-felder">'
                . ($geht ? '' : Ansicht::feld('Kommen', 'kommt', $l['kommt'], 'time', ' required')) . Ansicht::feld('Gehen', 'geht', $l['geht'], 'time', ' required')
                . ($geht && $l['offen'] === '' ? '' : Ansicht::feld('Pausen', 'pausen', $pausen, 'text', ' maxlength="200" placeholder="12:00-12:30"' . ($l['offen'] !== '' ? ' required' : '')))
                . Ansicht::feld('Grund', 'grund', $geht ? Stempelluecken::GRUND_GEHT : Stempelluecken::GRUND_TAG, 'text', ' required minlength="3" maxlength="' . Zeiten::GRUND_ANTRAG . '"') . '</div><button class="secondary" type="submit">Eintragen</button></form></details></div></li>';
        }
        return $o . '</ul>' . (count($alle) > 4 ? '<p class="pe-hin">Danach noch ' . (count($alle) - 4) . ' weitere.</p>' : '') . '<p class="pe-hin">Ohne Ihren Tipp wird nichts eingetragen. Ihre Angabe steht mit dem Grund im Protokoll.' . (in_array('tag', array_column($alle, 'art'), true) && !self::r('urlaub') ? ' Waren Sie an einem Tag nicht da, sagen Sie es bitte der Praxisleitung; sie trägt die Abwesenheit ein.' : '') . '</p></section>';
    }

    /** Heute in Zahlen und die eigene Woche mit Ist und Soll. */
    public static function woche(array $m): string {
        $jetzt = Zeiten::jetzt();
        $w = Zeiten::woche($m, Zeiten::montag(Zeiten::heute()), $jetzt);
        $h = $w['tage'][Zeiten::heute()] ?? null;
        $o = '<section class="card"><h2>Heute</h2><div class="pe-werte pe-drei">' . Ansicht::wert('Kommen', $h ? Zeiten::uhr($h['von']) : '–') . Ansicht::wert('Pause', $h ? $h['pause'] + $h['ergaenzt'] . ' Min.' : '–', $h && $h['ergaenzt'] > 0 ? 'davon ' . $h['ergaenzt'] . ' ergänzt' : '')
            . Ansicht::wert('Arbeitszeit', $h ? Zeiten::hm($h['netto']) . ' Std.' : '–', $h && $h['laeuft'] ? 'läuft' : '') . '</div><h2>Meine Woche</h2><ul class="pe-woche">';
        foreach ($w['tage'] as $tag => $t) {
            if (!$t && (int)date('N', strtotime($tag . ' 12:00:00')) > 5) continue;
            $o .= '<li' . ($tag === Zeiten::heute() ? ' class="heute"' : '') . '><span>' . Zeiten::wochentag($tag) . ' ' . substr(Personal::d($tag), 0, 6) . '</span><progress max="600" value="' . min(600, $t['netto'] ?? 0) . '" aria-hidden="true"></progress>'
                . '<strong>' . ($t ? Zeiten::hm($t['netto']) : '–') . '</strong></li>';
        }
        $o .= '</ul><p class="pe-summe"><strong>' . Zeiten::hm($w['ist']) . ' Std.</strong>' . ($w['soll'] > 0 ? ' von ' . Zeiten::hm($w['soll']) . ' Std. in dieser Woche' : ' in dieser Woche') . '</p>'
            . ($w['soll'] > 0 ? '<progress class="pe-soll" max="' . $w['soll'] . '" value="' . min($w['soll'], $w['ist']) . '" aria-label="Anteil der Wochenarbeitszeit"></progress>' : '');
        if ($w['ueber48']) $o .= '<p class="notice warn">Mehr als 48 Stunden in dieser Woche. Im Schnitt von sechs Monaten sind höchstens 48 Stunden je Woche erlaubt.</p>';
        return $o . '</section>';
    }

    private static function zeitFormular(array $m, ?array $e, string $ziel, bool $leitung, string $tag): string {
        $pausen = $e ? implode(', ', array_map(fn($p) => Zeiten::uhr($p['von']) . '-' . Zeiten::uhr($p['bis']), array_filter($e['pausen'], fn($p) => $p['bis'] > 0))) : '';
        $o = '<div class="pe-kasten" id="zeit-form"><h3>' . ($e ? 'Eintrag vom ' . Personal::d($e['tag']) . ' ändern' : 'Arbeitszeit nachtragen') . '</h3>'
            . Ansicht::form($e ? 'zeit-aendern' : 'zeit-nachtragen', $e ? ['id' => $e['id'], 'ma' => $m['id']] : ['ma' => $m['id']], 'pe-form', $ziel) . '<div class="pe-felder">'
            . ($e ? '' : Ansicht::feld('Tag', 'tag', $tag, 'date', ' required max="' . Zeiten::heute() . '"'))
            . Ansicht::feld('Kommen', 'kommt', $e ? Zeiten::uhr($e['kommt']) : '', 'time', ' required')
            . Ansicht::feld('Gehen', 'geht', $e ? Zeiten::uhr($e['geht']) : '', 'time', $e && $e['geht'] === 0 && $e['kommt'] >= Zeiten::jetzt() - Zeiten::OFFEN_MAX ? '' : ' required')
            . Ansicht::feld('Pausen ' . Ansicht::hilfe('Von–bis, mehrere mit Komma, zum Beispiel: 12:00-12:30, 15:00-15:15. Leer = keine Pause gestempelt; eine fehlende Pflichtpause ergänzt Praxisherz dann von selbst.'), 'pausen', $pausen, 'text', ' maxlength="200" placeholder="12:00-12:30"')
            . Ansicht::feld('Grund (wird im Protokoll gespeichert)', 'grund', '', 'text', ' required minlength="3" maxlength="' . ($leitung ? 200 : Zeiten::GRUND_ANTRAG) . '"') . '</div>';
        $sofort = $leitung || ($e && Zeiten::ohneAntrag((string)$e['tag']));
        $regel = Zeiten::einstellung('zeit_frei');
        if (!$leitung && !$sofort) $o .= '<p class="pe-hin">' . ($e || $regel === 'nie' ? 'Ihre Korrektur gilt erst, wenn eine andere Person mit dem Recht dazu (Praxisleitung) sie freigegeben hat. Bis dahin bleibt die Zeit, wie sie ist.'
            : ($regel === 'immer' ? 'Der Nachtrag gilt sofort und steht mit Ihrem Grund im Protokoll.' : 'Ohne Freigabe gilt ein Nachtrag ' . pe_h(explode(' (', Zeiten::FREI[$regel])[0]) . '. Für frühere Tage wird er beantragt und gilt erst nach der Freigabe durch die Praxisleitung.')) . '</p>';
        if ($leitung) $o .= '<label class="check"><input type="checkbox" name="pause_frei" value="1"' . ($e && $e['pause_frei'] === 1 ? ' checked' : '') . '> Pflichtpause an diesem Tag nicht ergänzen (es wurde nachweislich durchgearbeitet) '
            . Ansicht::hilfe('Normalerweise zieht Praxisherz eine fehlende Pflichtpause ab und markiert den Tag. Mit diesem Haken zählt die ganze Zeit als Arbeitszeit. Der Tag bleibt als „ohne Pflichtpause“ markiert.') . '</label>';
        $o .= '<p class="actions"><button class="primary">' . ($sofort ? 'Speichern' : ($e ? 'Korrektur beantragen' : ($regel === 'nie' ? 'Nachtrag beantragen' : 'Nachtragen'))) . '</button> <a class="button secondary" href="' . pe_h($ziel) . '#zeiten">Abbrechen</a></p></form>';
        if ($e) {
            $o .= '<p class="pe-hin">Gestempelt: Kommen ' . ($e['kommt_roh'] > 0 ? Zeiten::uhr($e['kommt_roh']) . ' Uhr (' . pe_h(Zeiten::QUELLEN[$e['quelle']] ?? '') . ($e['um_kommt'] > 0 ? ', ' . $e['um_kommt'] . ' Min. Umkleidezeit' : '') . ')' : 'nachgetragen')
                . ($e['geht_roh'] > 0 ? ', Gehen ' . Zeiten::uhr($e['geht_roh']) . ' Uhr (' . pe_h(Zeiten::QUELLEN[$e['quelle_geht']] ?? '') . ($e['um_geht'] > 0 ? ', ' . $e['um_geht'] . ' Min. Umkleidezeit' : '') . ')' : '') . self::rohPausen((int)$e['id']) . '. Diese Angaben bleiben erhalten.</p>'
                . '<details class="how"><summary>Eintrag streichen</summary>' . Ansicht::form('zeit-loeschen', ['id' => $e['id'], 'ma' => $m['id']], 'pe-zeile', $ziel)
                . Ansicht::feld('Grund', 'grund', '', 'text', ' required minlength="3" maxlength="' . ($leitung ? 200 : Zeiten::GRUND_ANTRAG) . '"') . ($sofort ? '<button class="secondary" type="submit" data-loeschen="Eintrag streichen?">Streichen</button>' : '<button class="secondary" type="submit">Streichen beantragen</button>') . '</form>'
                . '<p class="pe-hin">Der Eintrag zählt dann nicht mehr, bleibt aber mit dem Grund im Protokoll.' . ($sofort ? '' : ' Auch das gilt erst nach der Freigabe.') . '</p></details>';
        }
        return $o . '</div>';
    }

    /** Eine beantragte Korrektur als Listenzeile. $entscheiden: Knöpfe „Freigeben“/„Ablehnen“; $zurueck: die Person darf zurückziehen. */
    private static function antragZeile(array $a, bool $entscheiden, bool $zurueck, string $ziel, bool $mitName): string {
        $was = ['aendern' => 'ändern', 'nachtragen' => 'nachtragen', 'loeschen' => 'streichen'][$a['art']] ?? '';
        $o = '<li><div>' . ($mitName ? '<strong>' . pe_h((string)$a['ma_name']) . '</strong> · ' : '') . '<strong>' . Zeiten::wochentag((string)$a['tag']) . ' ' . Personal::d((string)$a['tag']) . '</strong> ' . $was . ' '
            . ($a['status'] === 'offen' ? Ansicht::tag('wartet auf Freigabe', 'warn') : Ansicht::tag('abgelehnt', 'err'))
            . '<small class="pe-klein">' . ($a['vorher'] !== '' ? 'bisher ' . pe_h((string)$a['vorher']) : 'bisher kein Eintrag') . ($a['nachher'] !== '' ? ' → neu ' . pe_h((string)$a['nachher']) : ' → gestrichen')
            . ' · Grund: ' . pe_h((string)$a['grund']) . ' · beantragt am ' . date('d.m.Y H:i', (int)$a['erstellt'])
            . ($a['status'] === 'abgelehnt' ? ' · abgelehnt von ' . pe_h((string)$a['von_name']) . ($a['bemerkung'] !== '' ? ': ' . pe_h((string)$a['bemerkung']) : '') : '') . '</small></div>';
        if ($a['status'] === 'offen' && $entscheiden) {
            $o .= (string)$a['login'] === Ansicht::$login ? '<span class="muted">eigene Korrektur – gibt eine andere Person frei</span>'
                : Ansicht::form('zeit-antrag-entscheiden', ['id' => $a['id']], 'pe-zeile pe-antrag-form', $ziel) . '<input type="text" name="bemerkung" maxlength="200" placeholder="Bemerkung" aria-label="Bemerkung">'
                . '<button class="button primary mit-icon" type="submit" name="ja" value="1">' . Ansicht::ico('ok') . 'Freigeben</button> <button class="secondary" type="submit" name="ja" value="0">Ablehnen</button></form>';
        } elseif ($a['status'] === 'offen' && $zurueck) {
            $o .= Ansicht::form('zeit-antrag-zurueck', ['id' => $a['id']], 'inline', $ziel) . '<button class="secondary small" type="submit">Zurückziehen</button></form>';
        }
        return $o . '</li>';
    }

    /** Karte „Korrekturen zur Freigabe“ (Team → Zeiten). */
    private static function freigaben(): string {
        $offen = Zeiten::antraegeOffen();
        if (!$offen) return '';
        $o = '<section class="card" id="freigabe"><h2>Korrekturen zur Freigabe <span class="zaehler">' . count($offen) . '</span></h2><p class="muted">Mitarbeiter haben eine Korrektur ihrer Zeit beantragt. Erst mit „Freigeben“ wird sie eingetragen; im Protokoll stehen dann Grund, Antragsteller und Ihr Name.</p><ul class="pe-liste">';
        foreach ($offen as $a) $o .= self::antragZeile($a, true, false, Ansicht::u('/team', ['ansicht' => 'zeiten']) . '#freigabe', true);
        return $o . '</ul></section>';
    }

    /**
     * Monatsliste einer Person. $pfad/$q: Adresse der Seite ohne Monat; $leitung: darf alles ändern, sonst nur im Rahmen der Selbstkorrektur.
     */
    public static function monat(array $m, array $get, string $pfad, array $q, bool $leitung): string {
        $monat = Zeiten::monat($get['monat'] ?? null);
        $von = $monat . '-01';
        $bis = date('Y-m-t', (int)strtotime($von . ' 12:00:00'));
        $u = static fn(array $mehr = []): string => Ansicht::u($pfad, $mehr + $q + ['monat' => $monat]);
        $vor = date('Y-m', (int)strtotime($von . ' 12:00:00 -1 month'));
        $nach = date('Y-m', (int)strtotime($von . ' 12:00:00 +1 month'));
        $tage = Zeiten::tage($m, $von, $bis);
        $stand = Abschluss::zeile((int)$m['id'], $monat);
        $zu = $stand['zu'] > 0;
        $eigen = Ansicht::$login !== '' && (string)($m['login'] ?? '') === Ansicht::$login;
        // Eigene Zeit mit dem Recht „zeiten“: gilt wie bei allen anderen, sonst als Antrag an eine zweite Person (Einstellung „zeit_zweite“).
        $vier = $leitung && $eigen && Zeiten::einstellung('zeit_zweite') === '1';
        if ($vier) $leitung = false;
        $selbst = !$leitung && !$zu && ($vier || Zeiten::einstellung('zeit_selbst') === '1');
        $darf = static fn(string $tag): bool => !$zu && ($leitung || $vier || Zeiten::selbstErlaubt($tag));
        $o = '<div class="pe-monatkopf" id="zeiten"><strong>' . pe_h(Zeiten::monatText($monat)) . '</strong><a class="ib" href="' . pe_h(Ansicht::u($pfad, $q + ['monat' => $vor])) . '#zeiten" title="Monat davor" aria-label="Monat davor">' . Ansicht::ico('zurueck') . '</a>'
            . ($nach <= substr(Zeiten::heute(), 0, 7) ? '<a class="ib" href="' . pe_h(Ansicht::u($pfad, $q + ['monat' => $nach])) . '#zeiten" title="Monat danach" aria-label="Monat danach">' . Ansicht::ico('weiter') . '</a>' : '')
            . '<span class="pe-rechts-auto">' . (($leitung && !$zu) || $selbst ? '<a class="button secondary small mit-icon" href="' . pe_h($u(['nachtrag' => 1])) . '#zeit-form">' . Ansicht::ico('plus') . 'Nachtragen</a> ' : '')
            . '<a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/nachweis', ['monat' => $monat, 'ma' => $m['id']])) . '" target="_blank" rel="noopener">' . Ansicht::ico('drucken') . 'Nachweis</a> '
            . '<a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/zeiten.csv', ['monat' => $monat, 'ma' => $m['id']])) . '">' . Ansicht::ico('export') . 'Als Tabelle</a></span></div>';
        $zid = (int)($get['z'] ?? 0);
        $e = $zid > 0 ? Zeiten::eintrag($zid) : null;
        if ($e && $e['mitarbeiter'] === (int)$m['id'] && $e['geloescht'] === 0 && $darf($e['tag'])) $o .= self::zeitFormular($m, $e, $u(), $leitung, '');
        elseif (($get['nachtrag'] ?? '') === '1' && (($leitung && !$zu) || $selbst)) $o .= self::zeitFormular($m, null, $u(), $leitung, is_string($get['tag'] ?? null) && isset($get['tag'][9]) && $get['tag'] >= $von && $get['tag'] <= $bis && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $get['tag']) ? $get['tag'] : ($monat === substr(Zeiten::heute(), 0, 7) ? Zeiten::heute() : $bis));
        $o .= self::abschlussZeile($m, $monat, $stand, $eigen, $u() . '#zeiten', $darf, $u);
        if ($antraege = Zeiten::antraegeVon((int)$m['id'], $von, $bis)) {
            $o .= '<div class="pe-kasten" id="korrekturen"><h3>Beantragte Korrekturen</h3><ul class="pe-liste">';
            foreach ($antraege as $a) $o .= self::antragZeile($a, self::r('zeiten'), $eigen, $u() . '#zeiten', false);
            $o .= '</ul></div>';
            if ($eigen) Zeiten::antraegeAbgelehnt((int)$m['id'], true);
        }
        $rahmen = Zeiten::rahmen($m);
        $o .= '<p class="pe-hin pe-rahmenzeile">' . ($rahmen ? 'Zeitmodell <strong>' . pe_h($rahmen['name']) . '</strong>: Arbeitszeit zählt ' . pe_h(Zeiten::rahmenText($rahmen)) . '. Zeit außerhalb zählt erst, wenn die Praxisleitung sie als Überstunden freigibt. Über jede solche Zeit wird bis zum Monatsabschluss entschieden – sie entfällt nie stillschweigend.'
            : 'Ohne Zeitmodell: Die ganze gestempelte Zeit zählt (abzüglich Pausen).') . ' Ein Klick auf die gewertete Zeit zeigt, wie gerechnet wurde.</p>';
        if (!$tage) return $o . '<p class="muted leerstand">In diesem Monat ist keine Arbeitszeit erfasst.</p>';
        $o .= '<div class="pe-breit"><table class="pe-zeiten pe-zeiten-c"><tr><th>Tag</th><th>Gestempelt</th><th>Gewertet</th><th>Hinweise</th></tr>';
        $summe = 0;
        $kw = '';
        $freigeben = self::r('zeiten') && !$eigen && !$zu;
        foreach ($tage as $tag => $t) {
            $summe += $t['netto'];
            $woche = date('W', strtotime($tag . ' 12:00:00'));
            $zeiten = '';
            foreach ($t['eintraege'] as $x) {
                $zeiten .= '<span class="pe-eintrag">' . Zeiten::uhr($x['kommt']) . ' – ' . ($x['geht'] > 0 ? Zeiten::uhr($x['geht']) : ($x['kommt'] >= Zeiten::jetzt() - Zeiten::OFFEN_MAX ? 'läuft' : '<em>fehlt</em>'))
                    . ($darf($tag) ? ' <a class="ib klein" href="' . pe_h($u(['z' => $x['id']])) . '#zeit-form" title="Ändern" aria-label="Eintrag vom ' . Personal::d($tag) . ', ' . Zeiten::uhr($x['kommt']) . ' Uhr ändern">' . Ansicht::ico('bearbeiten') . '</a>' : '') . '</span>';
            }
            $zeiten .= '<small class="pe-klein">anwesend ' . Zeiten::hm($t['anwesend']) . ' Std.</small>';
            $marken = '';
            foreach ($t['warn'] as [$stufe, $text]) $marken .= Ansicht::tag($text, $stufe) . ' ';
            $o .= '<tr' . ($woche !== $kw && $kw !== '' ? ' class="pe-neuewoche"' : '') . '><td><strong>' . Zeiten::wochentag($tag) . '</strong> ' . Personal::d($tag) . '</td><td>' . $zeiten . '</td>'
                . '<td>' . self::rechenweg($m, $tag, $t, $freigeben, $u() . '#zeiten') . '</td><td>' . $marken . '</td></tr>';
            $kw = $woche;
        }
        $o .= '<tr class="pe-summenzeile"><td colspan="2">Summe ' . pe_h(Zeiten::monatText($monat)) . '</td><td><strong>' . Zeiten::hm($summe) . '</strong></td><td>' . number_format($summe / 60, 2, ',', '.') . ' Stunden</td></tr></table></div>';
        $a = Zeiten::aenderungen((int)$m['id'], $von, $bis);
        if ($a) {
            $o .= '<details class="how"><summary>Änderungen in diesem Monat (' . count($a) . ')</summary><ul class="pe-protokoll">';
            foreach ($a as $x) {
                $was = ['aendern' => 'geändert', 'nachtrag' => 'nachgetragen', 'loeschen' => 'gestrichen'][$x['art']] ?? $x['art'];
                $o .= '<li><strong>' . Personal::d((string)$x['tag']) . ' ' . $was . '</strong>' . ($x['vorher'] !== '' ? ' · vorher ' . pe_h((string)$x['vorher']) : '') . ($x['nachher'] !== '' ? ' · jetzt ' . pe_h((string)$x['nachher']) : '')
                    . '<small>' . pe_h((string)$x['name']) . ' am ' . date('d.m.Y H:i', (int)$x['wann']) . ' · Grund: ' . pe_h((string)$x['grund']) . '</small></li>';
            }
            $o .= '</ul></details>';
        }
        return $o;
    }

    /** Gewertete Zeit eines Tages zum Aufklappen: der Rechenweg als Zettel, für die Leitung mit Freigabe der Zeit außerhalb des Rahmens. */
    private static function rechenweg(array $m, string $tag, array $t, bool $freigeben, string $ziel): string {
        $o = '<details class="pe-rw"><summary><strong>' . Zeiten::hm($t['netto']) . '</strong>' . ($t['netto'] !== $t['anwesend'] ? ' <span class="muted">von ' . Zeiten::hm($t['anwesend']) . '</span>' : '')
            . '<span class="pe-rw-auf">Rechenweg</span></summary><div class="pe-zettel-kasten"><h4>So wurde gerechnet</h4><table class="pe-zettel">';
        foreach ($t['weg'] as $z) {
            [$text, $min, $k] = $z;
            $wert = $k === 'hin' ? Zeiten::hm((int)$z[3]) : ($min < 0 ? '−' . Zeiten::hm(-$min) : ($k === 'frei' ? '+' : '') . Zeiten::hm($min));
            $o .= '<tr' . ($k !== '' ? ' class="' . $k . '"' : '') . '><td>' . pe_h($text) . '</td><td>' . $wert . '</td></tr>';
        }
        $o .= '</table>';
        if ($t['pflicht'] > 0 && $t['ergaenzt'] > 0) $o .= '<p class="pe-klein">Bei mehr als ' . ($t['pflicht'] >= 45 ? '9' : '6') . ' Stunden Arbeit sind ' . $t['pflicht'] . ' Minuten Pause vorgeschrieben; Pausen ab 15 Minuten zählen.</p>';
        if ($t['fehlt'] > 0) $o .= '<p class="pe-klein">Es fehlen ' . $t['fehlt'] . ' Minuten Pause. Die Praxis zieht fehlende Pausen nicht ab; bitte Pausen nehmen und stempeln oder nachtragen.</p>';
        if (isset($t['freigabe'])) $o .= '<p class="pe-klein">' . ($t['freigabe']['art'] === 'nicht' ? 'Nicht gewertet, entschieden von ' : 'Freigegeben von ') . pe_h($t['freigabe']['name']) . ' am ' . date('d.m.Y H:i', $t['freigabe']['zeit'])
            . ($t['freigabe']['grund'] !== '' ? ' · Grund: ' . pe_h($t['freigabe']['grund']) : '') . '.</p>';
        if ($freigeben && $t['offen'] > 0 && !$t['laeuft']) {
            $o .= Ansicht::form('ueberstunden', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel) . '<button class="button primary small mit-icon" type="submit">' . Ansicht::ico('ok') . Zeiten::hm($t['draussen']) . ' Std. als Überstunden freigeben</button></form>'
                . self::nichtWerten($m, $tag, $ziel);
        }
        if ($freigeben && ($t['frei'] > 0 || $t['nicht'] > 0)) {
            $o .= Ansicht::form('ueberstunden-weg', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel) . '<button class="secondary small" type="submit" data-frage="Entscheidung zurücknehmen?">Entscheidung zurücknehmen</button></form>';
        }
        return $o . '</div></details>';
    }

    /** Formular „nicht werten“ für die Zeit außerhalb des Rahmens: nur mit Grund, er steht im Rechenweg und im Verlauf. */
    private static function nichtWerten(array $m, string $tag, string $ziel): string {
        return '<details class="how pe-nicht"><summary>Nicht werten …</summary>' . Ansicht::form('ueberstunden-nicht', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel)
            . '<input type="text" name="grund" required minlength="3" maxlength="200" placeholder="Grund, z. B. nicht angeordnet, private Zeit" aria-label="Grund">'
            . '<button class="secondary small" type="submit">Nicht werten</button></form></details>';
    }

    /** Zeile unter dem Monatskopf: bestätigt, abgeschlossen, und die Knöpfe dazu. */
    private static function abschlussZeile(array $m, string $monat, array $stand, bool $eigen, string $ziel, callable $darf, callable $u): string {
        if (!Zeiten::an() || (int)$m['zeit'] !== 1) return '';
        $o = '<div class="pe-abschluss" id="abschluss">';
        if ($stand['zu'] > 0) {
            $marke = Ansicht::tag('abgeschlossen', 'ok');
            $o .= (self::r('zeiten') ? '<a href="' . pe_h(Ansicht::u('/team', ['ansicht' => 'zeiten', 'monat' => $monat])) . '#monatsabschluss" title="Zum Monatsabschluss">' . $marke . '</a>' : $marke) . ' <span>am ' . date('d.m.Y', $stand['zu']) . ' von ' . pe_h($stand['zu_name']) . ' · ' . Zeiten::hm($stand['ist']) . ' Std. Änderungen sind gesperrt.</span>';
            if (self::r('zeiten')) $o .= Ansicht::form('monat-oeffnen', ['ma' => $m['id'], 'monat' => $monat], 'inline', $ziel) . '<button class="secondary small" type="submit" data-frage="Monat wieder öffnen?">Wieder öffnen</button></form>';
            return $o . '</div>';
        }
        $o .= $stand['bestaetigt'] > 0 ? Ansicht::tag('bestätigt', 'ok') . ' <span>am ' . date('d.m.Y', $stand['bestaetigt']) . ' von ' . pe_h($stand['bestaetigt_name']) . '</span>'
            : (Abschluss::vorbei($monat) ? Ansicht::tag('noch nicht bestätigt', 'warn') : '<span class="muted">Der Monat läuft noch. Danach bestätigen Sie die Zeiten, und die Praxisleitung schließt den Monat ab.</span>');
        if (!Abschluss::vorbei($monat)) return $o . '</div>';
        $link = static fn(string $tag, int $id): string => $id > 0 && $darf($tag) ? $u(['z' => $id]) . '#zeit-form' : '';
        $fehlt = $eigen && $stand['bestaetigt'] === 0 ? Abschluss::ohneAbmeldung($m, $monat) : [];
        if ($fehlt) $o .= self::r('zeiten') ? '' : '<span class="pe-klein">' . self::abmeldungFehlt($fehlt, $link) . (array_filter($fehlt, static fn(int $id, string $tag): bool => $link($tag, $id) === '', ARRAY_FILTER_USE_BOTH) ? ' Bitte der Praxisleitung Bescheid geben.' : ' Danach bestätigen Sie den Monat.') . '</span>';
        elseif ($eigen && $stand['bestaetigt'] === 0) $o .= Ansicht::form('monat-bestaetigen', ['monat' => $monat], 'inline', $ziel) . '<button class="button primary small mit-icon" type="submit">' . Ansicht::ico('ok') . 'Meine Zeiten stimmen</button></form>';
        if (self::r('zeiten')) {
            $h = Abschluss::offenes($m, $monat);
            $o .= $h ? '<span class="pe-klein">Abschließen geht noch nicht: ' . self::hindernisse($h, $link) . '</span>'
                : Ansicht::form('monat-abschliessen', ['ma' => $m['id'], 'monat' => $monat], 'inline', $ziel) . '<button class="secondary small" type="submit"' . ($stand['bestaetigt'] === 0 ? ' data-frage="Ohne Bestätigung der Person abschließen?"' : '') . '>Monat abschließen</button></form>';
        }
        return $o . '</div>';
    }

    /** „Abmeldung fehlt am 03.12., 05.12.“ – jeder Tag als Link auf den Eintrag, wenn $link (Tag, Eintrag) einen liefert. @param array<string,int> $tage */
    private static function abmeldungFehlt(array $tage, callable $link): string {
        $o = [];
        foreach (array_slice($tage, 0, 6, true) as $tag => $id) {
            $h = $link((string)$tag, (int)$id);
            $d = substr(Personal::d((string)$tag), 0, 6);
            $o[] = $h !== '' ? '<a href="' . pe_h($h) . '" title="Abmeldung am ' . $d . ' nachtragen">' . $d . '</a>' : $d;
        }
        $mehr = count($tage) - count($o);   // das Datum endet schon mit einem Punkt
        return 'Abmeldung fehlt am ' . implode(', ', $o) . ($mehr > 0 ? ' und an ' . ($mehr === 1 ? 'einem weiteren Tag.' : $mehr . ' weiteren Tagen.') : '');
    }

    /** Was dem Abschluss im Weg steht (Abschluss::offenes), jeweils mit dem Weg dorthin. */
    private static function hindernisse(array $offenes, callable $link): string {
        $team = Ansicht::u('/team', ['ansicht' => 'zeiten']);
        // Die Karte „Zeit außerhalb des Rahmens“ reicht zwei Monate zurück; ältere Tage entscheidet man in der Monatsliste der Person.
        $ab = date('Y-m-d', (int)strtotime(Zeiten::heute() . ' 12:00:00 -62 days'));
        $o = [];
        foreach ($offenes as $x) {
            $o[] = match ($x['art']) {
                'abmeldung' => self::abmeldungFehlt($x['tage'], $link),
                'rahmen' => pe_h($x['text']) . (min(array_keys($x['tage'])) >= $ab ? ' <a href="' . pe_h($team) . '#ausserhalb">Entscheiden</a>' : ''),
                'korrektur' => pe_h($x['text']) . ' <a href="' . pe_h($team) . '#freigabe">Ansehen</a>',
                default => pe_h($x['text']),
            };
        }
        return implode(' ', $o);
    }

    /** Karte „Zeit außerhalb des Rahmens“ (Team → Zeiten): Tage der letzten zwei Monate, die noch niemand freigegeben hat. */
    private static function ausserhalb(): string {
        $liste = Zeiten::ausserhalbOffen(date('Y-m-d', strtotime(Zeiten::heute() . ' 12:00:00 -62 days')));
        if (!$liste) return '';
        $o = '<section class="card" id="ausserhalb"><h2>Zeit außerhalb des Rahmens <span class="zaehler">' . count($liste) . '</span></h2><p class="muted">Diese Zeit liegt vor Beginn oder nach Ende des Zeitmodells und zählt deshalb nicht. '
            . 'Bitte entscheiden Sie über jede: Angeordnete oder geduldete Überstunden geben Sie frei; sonst wählen Sie „Nicht werten“ mit einem Grund. Ohne Entscheidung lässt sich der Monat nicht abschließen. Über die eigene Zeit entscheidet eine andere Person.</p><ul class="pe-liste">';
        $ziel = Ansicht::u('/team', ['ansicht' => 'zeiten']) . '#ausserhalb';
        foreach (array_slice($liste, 0, 40) as ['m' => $m, 'tag' => $tag, 't' => $t]) {
            $eigen = Ansicht::$login !== '' && (string)($m['login'] ?? '') === Ansicht::$login;
            $o .= '<li><div><strong>' . pe_h($m['name']) . '</strong> · ' . Zeiten::wochentag($tag) . ' ' . Personal::d($tag) . ' · gestempelt ' . Zeiten::uhr($t['von']) . ' – ' . Zeiten::uhr($t['bis'])
                . '<small class="pe-klein">' . ($t['vor'] > 0 ? Zeiten::hm($t['vor']) . ' Std. vor ' . Zeiten::minText((int)$t['rahmen']['ab']) . ' Uhr' : '') . ($t['vor'] > 0 && $t['nach'] > 0 ? ' · ' : '')
                . ($t['nach'] > 0 ? Zeiten::hm($t['nach']) . ' Std. nach ' . Zeiten::minText((int)$t['rahmen']['bis']) . ' Uhr' : '') . ' · Zeitmodell ' . pe_h($t['rahmen']['name']) . '</small></div>'
                . ($eigen ? '<span class="muted">eigene Zeit</span>' : Ansicht::form('ueberstunden', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel) . '<button class="button primary small mit-icon" type="submit">' . Ansicht::ico('ok') . Zeiten::hm($t['draussen']) . ' Std. freigeben</button></form>' . self::nichtWerten($m, $tag, $ziel))
                . '</li>';
        }
        return $o . '</ul></section>';
    }

    /** Unter „Team“: zuerst wer heute da ist, dann was zu erledigen ist, Monatsabschluss, ganz unten Protokoll und Rohbuchungen. */
    public static function teamSeite(array $get): string {
        $monat = Zeiten::monat($get['monat'] ?? null);
        return self::heuteKarte($monat) . self::freigaben() . self::ausserhalb() . self::auffaelligKarte($monat) . self::krankKarte()
            . self::abschlussKarte(is_string($get['monat'] ?? null) ? $monat : date('Y-m', (int)strtotime($monat . '-15 12:00:00 -1 month'))) . self::protokollKarte($monat, ($get['protokoll'] ?? '') === '1');
    }

    /** Direkt zum Formular eines Eintrags in der Akte (Praxisleitung). */
    private static function eintragLink(int $ma, string $tag, int $eintrag): string {
        return Ansicht::u('/team', ['id' => $ma, 'reiter' => 'zeiten', 'monat' => substr($tag, 0, 7), 'z' => $eintrag]) . '#zeit-form';
    }

    /** Karte „Heute im Team“: wer ist da, Woche und Monat je Person; auch auf der Startseite der Leitung ohne eigene Akte. */
    public static function heuteKarte(string $monat = ''): string {
        $jetzt = Zeiten::jetzt();
        $heute = Zeiten::heute();
        if ($monat === '') $monat = substr($heute, 0, 7);
        $bis = date('Y-m-t', (int)strtotime($monat . '-01 12:00:00'));
        $o = '<section class="card" id="pe-heute"><div class="pe-monatkopf"><h2>Heute im Team</h2><span class="pe-rechts-auto"><a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/zeiten.csv', ['monat' => $monat])) . '">' . Ansicht::ico('export')
            . 'Monat ' . pe_h(Zeiten::monatText($monat)) . ' als Tabelle</a></span></div>';
        if (!Zeiten::an()) $o .= '<p class="notice warn">Die Zeiterfassung ist ausgeschaltet. <a href="' . pe_h(Ansicht::u('/einstellungen')) . '#zeit">Einschalten</a></p>';
        $leute = array_values(array_filter(Personal::liste(true, $heute), fn($m) => (int)$m['zeit'] === 1));
        if (!$leute) {
            $alle = Personal::liste(true, $heute);
            if (!$alle) return $o . Ansicht::ohneAkten() . '</section>';
            return $o . '<p>Noch niemand nimmt an der Zeiterfassung teil. Eingeschaltet wird sie je Person in der Akte unter „Zeiten“:</p><p class="vg-chips">'
                . implode('', array_map(static fn(array $m): string => '<a class="vg-chip" href="' . pe_h(Ansicht::u('/team', ['id' => $m['id'], 'reiter' => 'zeiten'])) . '#teilnahme">' . pe_h($m['name']) . '</a>', $alle)) . '</p></section>';
        }
        $o .= '<div class="pe-breit"><table class="pe-zeiten"><tr><th>Name</th><th>Jetzt</th><th>Heute</th><th>Diese Woche</th><th>' . pe_h(Zeiten::monatText($monat)) . '</th><th>Zu prüfen</th></tr>';
        foreach ($leute as $m) {
            $s = Zeiten::stand((int)$m['id'], $jetzt);
            $w = Zeiten::woche($m, Zeiten::montag($heute), $jetzt);
            $tage = Zeiten::tage($m, $monat . '-01', $bis, $jetzt);
            $n = Zeiten::auffaellig($tage);
            $h = $w['tage'][$heute] ?? null;
            $o .= '<tr><td><a href="' . pe_h(Ansicht::u('/team', ['id' => $m['id'], 'reiter' => 'zeiten', 'monat' => $monat])) . '"><strong>' . pe_h($m['name']) . '</strong></a></td><td>'
                . match ($s['stand']) { 'an' => Ansicht::tag('anwesend', 'ok') . ' seit ' . Zeiten::uhr($s['seit']), 'pause' => Ansicht::tag('Pause', 'warn') . ' seit ' . Zeiten::uhr($s['seit']), default => $s['vergessen'] ? '<a href="' . pe_h(self::eintragLink((int)$m['id'], (string)$s['vergessen']['tag'], (int)$s['vergessen']['id'])) . '" title="Abmeldung am ' . Personal::d((string)$s['vergessen']['tag']) . ' nachtragen">' . Ansicht::tag('Abmeldung fehlt', 'err') . '</a>' : '<span class="muted">–</span>' }
                . '</td><td>' . ($h ? Zeiten::hm($h['netto']) : '–') . '</td><td>' . Zeiten::hm($w['ist']) . ($w['soll'] > 0 ? ' <span class="muted">von ' . Zeiten::hm($w['soll']) . '</span>' : '') . ($w['ueber48'] ? ' ' . Ansicht::tag('über 48 Std.', 'warn') : '') . '</td>'
                . '<td>' . Zeiten::hm((int)array_sum(array_column($tage, 'netto'))) . '</td><td>' . ($n > 0 ? Ansicht::tag($n === 1 ? '1 Tag' : $n . ' Tage', 'warn') : '<span class="muted">–</span>') . '</td></tr>';
        }
        return $o . '</table></div><p class="pe-hin">„Zu prüfen“ zählt Tage mit fehlender Abmeldung, ergänzter oder fehlender Pause, zu kurzer Ruhezeit, mehr als 10 Stunden oder nicht entschiedener Zeit außerhalb des Zeitmodells. Ein Klick auf den Namen zeigt die Tage. '
            . 'Soll ist die Wochenarbeitszeit aus dem Vertragsstand; Urlaub und Feiertage berücksichtigt das Stundenkonto unter „Urlaub“.</p></section>';
    }

    /** Gestempelte Pausen eines Eintrags aus den Rohbuchungen: „, Pause 12:01–12:32“. */
    private static function rohPausen(int $eintrag): string {
        $o = '';
        $von = 0;
        foreach (Zeiten::rohZuEintrag($eintrag) as $z) {
            if ($z['art'] === 'pause') $von = (int)$z['zeit'];
            elseif ($von > 0 && in_array($z['art'], ['weiter', 'geht'], true)) { $o .= ', Pause ' . date('H:i', $von) . '–' . date('H:i', (int)$z['zeit']); $von = 0; }
        }
        return $o . ($von > 0 ? ', Pause ab ' . date('H:i', $von) : '');
    }

    /** Karte „Protokoll“ (Team → Zeiten): alle Änderungen aller Personen im Monat, Stand der Prüfsummenkette, Rohbuchungen und Protokoll als Tabelle. */
    private static function protokollKarte(string $monat, bool $auf = false): string {
        $bis = date('Y-m-t', (int)strtotime($monat . '-01 12:00:00'));
        $liste = Zeiten::aenderungenAlle($monat . '-01', $bis);
        $namen = Zeiten::personenNamen();
        $o = '<details class="card klappkarte" id="protokoll"' . ($auf ? ' open' : '') . '><summary><h2>Nachweise und Protokoll ' . ($liste ? '<span class="zaehler">' . count($liste) . '</span>' : '') . ' '
            . Ansicht::hilfe('Jede Korrektur, jeder Nachtrag und jede Streichung aller Personen im gewählten Monat. Rohbuchungen sind die Augenblicke des Stempelns (auch Pausen); sie werden nie geändert. '
                . 'Beide Listen tragen je Zeile einen Prüfwert, der auf der Zeile davor aufbaut: Wird eine Zeile nachträglich geändert oder entfernt, passt die Kette nicht mehr. Der letzte Prüfwert steht täglich im Systemprotokoll des Servers.')
            . '</h2></summary><div class="pe-monatkopf">' . self::monatWahl($monat, 'protokoll') . '<span class="pe-rechts-auto"><a class="button secondary" href="' . pe_h(Ansicht::u('/zeiten-roh.csv', ['monat' => $monat])) . '">Rohbuchungen als Tabelle</a> '
            . '<a class="button secondary" href="' . pe_h(Ansicht::u('/zeiten-protokoll.csv', ['monat' => $monat])) . '">Protokoll als Tabelle</a></span></div>';
        $titel = ['zeit_roh' => 'Rohbuchungen', 'zeit_aenderungen' => 'Änderungsprotokoll'];
        $o .= '<p class="pe-kette">';
        foreach (Kette::stand() as $t => $k) $o .= $k['ok'] ? Ansicht::tag($titel[$t] . ': unverändert', 'ok') . ' <small class="muted">' . $k['zahl'] . ($k['zahl'] === 1 ? ' Zeile' : ' Zeilen') . ($k['kopf'] !== '' ? ', Prüfwert ' . pe_h(substr($k['kopf'], 0, 12)) : '') . '</small> '
            : Ansicht::tag($titel[$t] . ': verändert ab Zeile ' . $k['fehler'], 'err') . ' ';
        $o .= '</p>';
        if (!$liste) return $o . '<p class="muted leerstand">In diesem Monat wurde nichts geändert, nachgetragen oder gestrichen.</p></details>';
        $o .= '<ul class="pe-protokoll">';
        foreach ($liste as $x) {
            $n = $namen[(int)$x['mitarbeiter']] ?? ['name' => 'Akte ' . (int)$x['mitarbeiter'], 'geloescht' => true];
            $wer = $n['geloescht'] ? pe_h($n['name']) . ' <span class="muted">(Akte gelöscht)</span>' : '<a href="' . pe_h(Ansicht::u('/team', ['id' => (int)$x['mitarbeiter'], 'reiter' => 'zeiten', 'monat' => $monat])) . '">' . pe_h($n['name']) . '</a>';
            $o .= '<li><strong>' . $wer . ' · ' . Personal::d((string)$x['tag']) . ' ' . (Zeiten::AENDERUNG_ARTEN[$x['art']] ?? pe_h((string)$x['art'])) . '</strong>' . ($x['vorher'] !== '' ? ' · vorher ' . pe_h((string)$x['vorher']) : '') . ($x['nachher'] !== '' ? ' · jetzt ' . pe_h((string)$x['nachher']) : '')
                . '<small>' . pe_h((string)$x['name']) . ' am ' . date('d.m.Y H:i', (int)$x['wann']) . ' · Grund: ' . pe_h((string)$x['grund']) . '</small></li>';
        }
        return $o . '</ul></details>';
    }

    private static function monatWahl(string $monat, string $anker): string {
        $vor = date('Y-m', (int)strtotime($monat . '-15 12:00:00 -1 month'));
        $nach = date('Y-m', (int)strtotime($monat . '-15 12:00:00 +1 month'));
        $u = static fn(string $mo): string => pe_h(Ansicht::u('/team', ['ansicht' => 'zeiten', 'monat' => $mo, 'protokoll' => $anker === 'protokoll' ? 1 : 0]) . '#' . $anker);
        return '<strong>' . pe_h(Zeiten::monatText($monat)) . '</strong><a class="ib" href="' . $u($vor) . '" title="Monat davor" aria-label="Monat davor">' . Ansicht::ico('zurueck') . '</a>'
            . ($nach <= substr(Zeiten::heute(), 0, 7) ? '<a class="ib" href="' . $u($nach) . '" title="Monat danach" aria-label="Monat danach">' . Ansicht::ico('weiter') . '</a>' : '');
    }

    /** Karte „Monatsabschluss“ (Team → Zeiten): Stand je Person, alle abschließen, Export fürs Lohnbüro. */
    private static function abschlussKarte(string $monat): string {
        if (!Zeiten::an()) return '';
        $liste = Abschluss::uebersicht($monat);
        $ziel = Ansicht::u('/team', ['ansicht' => 'zeiten', 'monat' => $monat]) . '#monatsabschluss';
        $o = '<section class="card" id="monatsabschluss"><div class="pe-monatkopf"><h2>Monatsabschluss</h2>' . self::monatWahl($monat, 'monatsabschluss') . '<span class="pe-rechts-auto">'
            . (self::r('gehalt') ? '<a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/lohn.csv', ['monat' => $monat])) . '">' . Ansicht::ico('export') . 'Fürs Lohnbüro</a>' : '') . '</span></div>'
            . '<p class="muted">Jede Person bestätigt nach dem Monatsende ihre Zeiten; danach schließen Sie den Monat ab. Abgeschlossene Zeiten lassen sich nicht mehr ändern. '
            . Ansicht::hilfe('Der Abschluss hält fest, welche Stunden für die Abrechnung gelten. Wieder öffnen kann ihn nur, wer das Recht „Arbeitszeiten aller sehen, korrigieren, Korrekturen freigeben“ hat; das steht dann im Verlauf der Akte. '
                . '„Fürs Lohnbüro“ lädt eine Tabelle mit Stunden, Urlaubs- und Krankheitstagen, Sonntags-, Feiertags- und Nachtstunden, ausgezahlten Überstunden und – bei Stundenlohn – dem Betrag. Sie enthält Beträge und ist deshalb nur mit dem Recht für Gehälter zu sehen.') . '</p>';
        if (!$liste) return $o . '<p class="muted leerstand">In diesem Monat nimmt niemand an der Zeiterfassung teil.</p></section>';
        $o .= '<div class="pe-breit"><table class="pe-zeiten"><tr><th>Name</th><th class="pe-zahl">Soll</th><th class="pe-zahl">Gearbeitet</th><th>Bestätigt</th><th>Abschluss</th><th><span class="pe-unsichtbar">Aktionen</span></th></tr>';
        $bereit = $unbest = 0;
        foreach ($liste as $x) {
            $m = $x['m'];
            if ($x['zu'] === 0 && !$x['hindernisse']) { $bereit++; if ($x['bestaetigt'] === 0) $unbest++; }
            $o .= '<tr><td><a href="' . pe_h(Ansicht::u('/team', ['id' => $m['id'], 'reiter' => 'zeiten', 'monat' => $monat])) . '#zeiten"><strong>' . pe_h($m['name']) . '</strong></a></td><td class="pe-zahl">' . Zeiten::hm($x['soll']) . '</td><td class="pe-zahl">' . Zeiten::hm($x['ist']) . '</td>'
                . '<td>' . ($x['bestaetigt'] > 0 ? Ansicht::tag('bestätigt', 'ok') . ' <small class="muted">' . date('d.m.', $x['bestaetigt']) . '</small>' : '<span class="muted">–</span>') . '</td>'
                . '<td>' . ($x['zu'] > 0 ? Ansicht::tag('abgeschlossen', 'ok') . ' <small class="muted">' . pe_h($x['zu_name']) . ', ' . date('d.m.', $x['zu']) . '</small>' : ($x['hindernisse'] ? '<small class="pe-klein">' . self::hindernisse($x['offenes'], static fn(string $tag, int $id): string => $id > 0 ? self::eintragLink((int)$m['id'], $tag, $id) : '') . '</small>' : ($x['bestaetigt'] > 0 ? Ansicht::tag('bereit', 'opt') : Ansicht::tag('noch nicht bestätigt', 'warn')))) . '</td><td class="pe-rechts">'
                . '<a class="ib" href="' . pe_h(Ansicht::u('/nachweis', ['monat' => $monat, 'ma' => $m['id']])) . '" target="_blank" rel="noopener" title="Arbeitszeitnachweis" aria-label="Arbeitszeitnachweis ' . pe_h($m['name']) . '">' . Ansicht::ico('drucken') . '</a> '
                . ($x['zu'] > 0 ? Ansicht::form('monat-oeffnen', ['ma' => $m['id'], 'monat' => $monat], 'inline', $ziel) . '<button class="secondary small" type="submit" data-frage="Monat wieder öffnen?">Öffnen</button></form>'
                    : ($x['hindernisse'] ? '' : Ansicht::form('monat-abschliessen', ['ma' => $m['id'], 'monat' => $monat], 'inline', $ziel) . '<button class="secondary small" type="submit">Abschließen</button></form>')) . '</td></tr>';
        }
        $o .= '</table></div>';
        if ($bereit > 1) $o .= Ansicht::form('monat-alle', ['monat' => $monat], 'pe-zeile', $ziel) . '<button class="button secondary mit-icon" type="submit" data-frage="Alle ' . $bereit . ' abschließen?' . ($unbest > 0 ? ' ' . $unbest . ' davon noch nicht bestätigt.' : '') . '">' . Ansicht::ico('ok') . 'Alle abschließen (' . $bereit . ')</button>' . ($unbest > 0 ? '<span class="muted pe-neben">' . $unbest . ' davon noch nicht bestätigt</span>' : '') . '</form>';
        return $o . '</section>';
    }

    /** Karte „Auffälligkeiten“ (Team → Zeiten): was nach Arbeitszeit-, Mindestlohn- und Mutterschutzgesetz jemand ansehen sollte. */
    private static function auffaelligKarte(string $monat): string {
        if (!Zeiten::an()) return '';
        [$von, $bis] = Abschluss::bereich($monat);
        $liste = Abschluss::auffaellig($von, $bis);
        $ernst = count(array_filter($liste, fn($x) => $x['stufe'] !== 'opt'));
        $o = '<section class="card" id="auffaellig"><h2>Auffälligkeiten ' . pe_h(Zeiten::monatText($monat)) . ($ernst > 0 ? ' <span class="zaehler">' . $ernst . '</span>' : '') . ' '
            . Ansicht::hilfe('Geprüft wird die gestempelte Zeit: mehr als 10 Stunden am Tag (unter 18: 8), fehlende oder zu späte Pause, weniger als 11 Stunden Ruhezeit, mehr als 48 Stunden in der Woche, fehlende Abmeldung, '
                . 'Arbeitstage ohne Zeit und ohne Abwesenheit, bei Minijob die Aufzeichnung innerhalb von sieben Tagen, Sonn- und Feiertagsarbeit ohne freien Werktag als Ersatz, und in einer eingetragenen Schutzzeit die Grenzen des Mutterschutzgesetzes. '
                . 'Praxisherz meldet nur; es sperrt nichts und ersetzt keine rechtliche Prüfung.') . '</h2>';
        if (!$liste) return $o . '<p class="muted leerstand">Nichts Auffälliges in diesem Monat.</p></section>';
        $o .= '<ul class="pe-liste pe-auff">';
        foreach (array_slice($liste, 0, 60) as $x) {
            $wann = Zeiten::wochentag($x['tag']) . ' ' . Personal::d($x['tag']);
            $ma = (int)$x['m']['id'];
            $ziel = Abschluss::zu($ma, substr($x['tag'], 0, 7)) ? '' : ($x['eintrag'] > 0 ? self::eintragLink($ma, $x['tag'], $x['eintrag'])
                : ($x['nachtrag'] ? Ansicht::u('/team', ['id' => $ma, 'reiter' => 'zeiten', 'monat' => substr($x['tag'], 0, 7), 'nachtrag' => 1, 'tag' => $x['tag']]) . '#zeit-form' : ''));
            $o .= '<li><div><a href="' . pe_h(Ansicht::u('/team', ['id' => $x['m']['id'], 'reiter' => 'zeiten', 'monat' => substr($x['tag'], 0, 7)])) . '#zeiten"><strong>' . pe_h($x['m']['name']) . '</strong></a> · ' . ($ziel !== '' ? '<a href="' . pe_h($ziel) . '" title="' . ($x['nachtrag'] ? 'Zeit nachtragen' : 'Eintrag ansehen und ändern') . '">' . $wann . '</a>' : $wann) . '</div>'
                . Ansicht::tag($x['text'], $x['stufe']) . '</li>';
        }
        return $o . '</ul>' . (count($liste) > 60 ? '<p class="pe-hin">Weitere ' . (count($liste) - 60) . ' Einträge stehen in den Monatslisten der Personen.</p>' : '') . '</section>';
    }

    /** Karte „Krankheit“ (Team → Zeiten, nur mit dem Recht für Urlaub und Abwesenheiten): Bescheinigung fehlt, länger als sechs Wochen. */
    private static function krankKarte(): string {
        if (!self::r('urlaub')) return '';
        $liste = Urlaub::krankHinweise(Personal::liste(true, Zeiten::heute()));
        if (!$liste) return '';
        $ziel = Ansicht::u('/team', ['ansicht' => 'zeiten']) . '#krank';
        $o = '<section class="card" id="krank"><h2>Krankheit <span class="zaehler">' . count($liste) . '</span></h2><ul class="pe-liste">';
        foreach ($liste as $x) {
            $wann = Urlaub::spanne($x['von'], $x['bis']);
            if ($x['art'] === 'au') {
                $o .= '<li><div><strong>' . pe_h($x['m']['name']) . '</strong> · krank ' . pe_h($wann) . ' (' . $x['tage'] . ' Kalendertage)<small class="pe-klein">Bescheinigung noch nicht vermerkt. Ab dem vierten Kalendertag ist sie nötig, wenn nichts anderes vereinbart ist.</small></div>'
                    . Ansicht::form('krank-au', ['id' => $x['id']], 'pe-zeile', $ziel) . '<select name="au" aria-label="Bescheinigung">';
                foreach (Urlaub::AU as $k => $t) if ($k !== '') $o .= '<option value="' . $k . '">' . pe_h($t) . '</option>';
                $o .= '</select><button class="secondary small" type="submit">Vermerken</button></form></li>';
            } else {
                $o .= '<li><div><strong>' . pe_h($x['m']['name']) . '</strong> · krank seit ' . Personal::d($x['von']) . ' (' . $x['tage'] . ' Kalendertage)<small class="pe-klein">Länger als sechs Wochen am Stück: Die Entgeltfortzahlung endet in der Regel nach sechs Wochen derselben Krankheit, '
                    . 'danach zahlt die Krankenkasse Krankengeld. Ob es dieselbe Krankheit ist, weiß Praxisherz nicht – bitte mit dem Lohnbüro klären.</small></div>' . Ansicht::tag('über 6 Wochen', 'warn') . '</li>';
            }
        }
        return $o . '</ul></section>';
    }

    /**
     * Arbeitszeitnachweis eines Monats zum Drucken (eigene Seite ohne Rahmen): jeder Tag mit Kommen, Gehen, Pausen und Arbeitszeit, die Summen,
     * die Änderungen mit Grund, Bestätigung und Abschluss, Unterschriftszeilen. $krank: darf „krank“ lesen (eigener Nachweis oder Recht „urlaub“).
     */
    public static function nachweis(array $m, string $monat, string $praxis, bool $krank): string {
        [$von, $bis] = Abschluss::bereich($monat);
        $s = Abschluss::summe($m, $monat);
        $stand = Abschluss::zeile((int)$m['id'], $monat);
        $abw = [];
        foreach (Urlaub::liste((int)$m['id'], $von, $bis, ['genehmigt']) as $a) {
            $text = ($krank || !in_array($a['art'], ['krank', 'mutterschutz'], true) ? Urlaub::ARTEN[$a['art']] : 'abwesend') . ($a['halb'] !== '' ? ' (halber Tag)' : '');
            for ($d = max((string)$a['von'], $von), $i = 0; $d <= min((string)$a['bis'], $bis) && $i < 40; $d = Zeiten::plus($d, 1), $i++) if (!isset($abw[$d]) || $a['art'] === 'krank') $abw[$d] = $text;
        }
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Arbeitszeitnachweis ' . pe_h(Zeiten::monatText($monat) . ' – ' . $m['name']) . '</title>'
            . '<link rel="stylesheet" href="' . pe_h(pe_basis()) . '/assets/nachweis.css' . $v('nachweis.css') . '"><script src="' . pe_h(pe_basis()) . '/assets/nachweis.js' . $v('nachweis.js') . '" defer></script></head><body>'
            . '<p class="nw-leiste"><button type="button" data-nw-drucken>Drucken oder als PDF speichern</button></p>'
            . '<header><p class="nw-praxis">' . pe_h($praxis) . '</p><h1>Arbeitszeitnachweis ' . pe_h(Zeiten::monatText($monat)) . '</h1>'
            . '<p><strong>' . pe_h($m['name']) . '</strong>' . ($m['personalnr'] !== '' ? ' · Personalnummer ' . pe_h((string)$m['personalnr']) : '') . '</p></header>'
            . '<table class="nw-tage"><thead><tr><th>Tag</th><th>Kommen – Gehen</th><th class="z">Pause</th><th class="z">Arbeitszeit</th><th>Bemerkung</th></tr></thead><tbody>';
        for ($d = $von, $i = 0; $d <= $bis && $i < 31; $d = Zeiten::plus($d, 1), $i++) {
            $t = $s['tage'][$d] ?? null;
            $bem = array_filter([Urlaub::feiertag($d) ? 'Feiertag' : '', $abw[$d] ?? '']);
            $zeiten = '';
            if ($t) {
                foreach ($t['eintraege'] as $e) $zeiten .= ($zeiten !== '' ? ', ' : '') . Zeiten::uhr($e['kommt']) . ' – ' . ($e['geht'] > 0 ? Zeiten::uhr($e['geht']) : 'offen');
                foreach ($t['warn'] as [, $text]) $bem[] = $text;
            }
            $we = (int)date('N', (int)strtotime($d . ' 12:00:00')) > 5;
            $o .= '<tr' . ($we ? ' class="we"' : '') . '><td>' . Zeiten::wochentag($d) . ' ' . substr(Personal::d($d), 0, 6) . '</td><td>' . $zeiten . '</td><td class="z">' . ($t && $t['pause'] + $t['unterbrechung'] + $t['ergaenzt'] > 0 ? ($t['pause'] + $t['unterbrechung'] + $t['ergaenzt']) . ' Min.' : '') . '</td>'
                . '<td class="z">' . ($t ? Zeiten::hm($t['netto']) : '') . '</td><td>' . pe_h(implode(', ', $bem)) . '</td></tr>';
        }
        $o .= '</tbody><tfoot><tr><td colspan="3">Arbeitszeit im Monat</td><td class="z">' . Zeiten::hm($s['ist']) . '</td><td>' . number_format($s['ist'] / 60, 2, ',', '.') . ' Stunden</td></tr>'
            . '<tr><td colspan="3">Soll laut Vertrag (ohne Feiertage und Abwesenheiten)</td><td class="z">' . Zeiten::hm($s['soll']) . '</td><td>Unterschied ' . Konto::text($s['ist'] - $s['soll']) . '</td></tr></tfoot></table>';
        $zeilen = [];
        foreach ($s['abw'] as $art => $tage) if ($tage > 0) { $k = $krank || !in_array($art, ['krank', 'mutterschutz'], true) ? Urlaub::ARTEN[$art] : 'abwesend'; $zeilen[$k] = ($zeilen[$k] ?? 0.0) + $tage; }
        if ($zeilen) $o .= '<p>Abwesenheit an Arbeitstagen: ' . pe_h(implode(' · ', array_map(fn($k, $t) => $k . ' ' . Urlaub::tageText($t), array_keys($zeilen), $zeilen))) . '</p>';
        if ($s['sonntag'] + $s['feiertag'] + $s['nacht'] > 0) $o .= '<p>Davon an Sonntagen ' . Zeiten::hm($s['sonntag']) . ' Std., an Feiertagen ' . Zeiten::hm($s['feiertag']) . ' Std., zwischen 20 und 6 Uhr ' . Zeiten::hm($s['nacht']) . ' Std. (gestempelte Zeit ohne Pausen).</p>';
        $o .= '<p class="nw-klein">Pause = gestempelte Pausen, Unterbrechungen zwischen zwei Anwesenheiten und eine abgezogene Pflichtpause. Arbeitszeit = gewertete Zeit nach den Regeln der Praxis (Zeitmodell, Umkleidezeit).</p>';
        if ($a = Zeiten::aenderungen((int)$m['id'], $von, $bis)) {
            $o .= '<h2>Änderungen und Nachträge</h2><ul class="nw-liste">';
            foreach (array_reverse($a) as $x) {
                $was = ['aendern' => 'geändert', 'nachtrag' => 'nachgetragen', 'loeschen' => 'gestrichen'][$x['art']] ?? (string)$x['art'];
                $o .= '<li>' . Personal::d((string)$x['tag']) . ' ' . $was . ($x['vorher'] !== '' ? ', vorher ' . pe_h((string)$x['vorher']) : '') . ($x['nachher'] !== '' ? ', jetzt ' . pe_h((string)$x['nachher']) : '') . ' – ' . pe_h((string)$x['name']) . ' am ' . date('d.m.Y H:i', (int)$x['wann'])
                    . ', Grund: ' . pe_h((string)$x['grund']) . '</li>';
            }
            $o .= '</ul>';
        }
        $o .= '<h2>Stand</h2><p>' . ($stand['bestaetigt'] > 0 ? 'Von ' . pe_h($stand['bestaetigt_name']) . ' am ' . date('d.m.Y H:i', $stand['bestaetigt']) . ' in Praxisherz bestätigt.' : 'Noch nicht bestätigt.') . ' '
            . ($stand['zu'] > 0 ? 'Abgeschlossen am ' . date('d.m.Y H:i', $stand['zu']) . ' von ' . pe_h($stand['zu_name']) . '.' : 'Noch nicht abgeschlossen – die Zeiten können sich noch ändern.') . '</p>'
            . '<div class="nw-unterschrift"><p>Datum, Unterschrift Mitarbeiterin / Mitarbeiter</p><p>Datum, Unterschrift Praxis</p></div>'
            . '<p class="nw-klein">Erstellt am ' . date('d.m.Y H:i', Zeiten::jetzt()) . ' mit Praxisherz.</p></body></html>';
        return $o;
    }

    /** Reiter „Zeiten“ der Akte. */
    public static function reiter(array $m, array $get): string {
        $o = self::monat($m, $get, '/team', ['id' => $m['id'], 'reiter' => 'zeiten'], true);
        $ziel = Ansicht::u('/team', ['id' => $m['id'], 'reiter' => 'zeiten']);
        $o .= '<h3 id="teilnahme">Zeiterfassung für diese Person</h3>' . Ansicht::form('zeit-akte', ['ma' => $m['id']], 'pe-form', $ziel)
            . '<label class="check"><input type="checkbox" name="zeit" value="1"' . ((int)$m['zeit'] === 1 ? ' checked' : '') . '> Nimmt an der Zeiterfassung teil</label><div class="pe-felder">'
            . Ansicht::wahl('Zeitmodell ' . Ansicht::hilfe('Legt fest, ab wann und bis wann gestempelte Zeit als Arbeitszeit zählt. Die Zeitmodelle legen Sie unter Einstellungen → Zeitmodelle an.'), 'zeitmodell', self::modellWahl(true), (string)(int)($m['zeitmodell'] ?? 0))
            . Ansicht::feld('Chip für das Terminal ' . Ansicht::hilfe('Feld anklicken und den Chip an das Lesegerät halten: Das Gerät tippt die Nummer selbst ein. Gespeichert wird nur ein Prüfwert, nicht die Nummer. Leer lassen = nichts ändern.'),
                'chip', '', 'password', ' maxlength="64" autocomplete="off" placeholder="' . ($m['chip'] !== '' ? 'zugeordnet' : 'kein Chip') . '"') . '</div>'
            . ($m['chip'] !== '' ? '<label class="check"><input type="checkbox" name="chip_weg" value="1"> Chip entfernen</label>' : '')
            . '<fieldset class="pe-schutz"><legend>Schutzzeit (Schwangerschaft, Stillzeit) ' . Ansicht::hilfe('In diesem Zeitraum meldet Praxisherz unter Team → Zeiten, wenn mehr als 8,5 Stunden am Tag, zwischen 20 und 6 Uhr oder an Sonn- und Feiertagen gearbeitet wurde (Mutterschutzgesetz). '
                . 'Gespeichert wird nur der Zeitraum, kein Grund; sichtbar ist er nur hier. Die Schutzfristen vor und nach der Geburt und ein Beschäftigungsverbot tragen Sie unter Urlaub → „Abwesenheit eintragen“ als „Mutterschutz / Beschäftigungsverbot“ ein. Leer = keine Prüfung.') . '</legend><div class="pe-felder">'
            . Ansicht::feld('von', 'schutz_von', (string)($m['schutz_von'] ?? ''), 'date') . Ansicht::feld('bis (leer = offen)', 'schutz_bis', (string)($m['schutz_bis'] ?? ''), 'date') . '</div></fieldset>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form>';
        return $o;
    }

    /** Auswahl der Zeitmodelle; $person: mit „Vorgabe der Praxis“. */
    private static function modellWahl(bool $person): array {
        $vorgabe = Zeiten::modell((int)Zeiten::einstellung('zeit_modell'));
        $w = $person ? ['0' => 'Vorgabe der Praxis (' . ($vorgabe ? $vorgabe['name'] : 'ohne Rahmen') . ')', '-1' => 'Ohne Rahmen – alles zählt'] : ['0' => 'Ohne Rahmen – alles zählt'];
        foreach (Zeiten::modelle() as $x) $w[(string)$x['id']] = $x['name'] . ' (' . Zeiten::rahmenText($x) . ')';
        return $w;
    }

    /** Einstellungen → Zeitmodelle: Wertungsrahmen als Vorlagen, Vorgabe für alle ohne eigenes. */
    private static function modelle(string $hier, array $get): string {
        $liste = Zeiten::modelle();
        $ed = isset($get['zm']) ? Zeiten::modell((int)$get['zm']) : null;
        $ziel = $hier . '#zeitmodelle';
        $o = '<details class="fold" id="zeitmodelle" data-symbol="wartet"' . ($ed || isset($get['zm']) ? ' open' : '') . '><summary><strong>Zeitmodelle</strong> ' . Ansicht::tag(count($liste) === 1 ? '1 Modell' : count($liste) . ' Modelle', 'opt') . '</summary>'
            . '<p>Ein Zeitmodell legt fest, ab wann und bis wann gestempelte Zeit als Arbeitszeit zählt, z. B. „frühestens ab 07:00 Uhr“. Wer früher kommt, sieht die Zeit in „Meine Zeit“, sie zählt aber nur, '
            . 'wenn die Praxisleitung sie als Überstunden freigibt (Team → Zeiten). Neue Mitarbeiter bekommen die Vorgabe; einzelnen Personen weisen Sie ein anderes Modell in der Akte im Reiter „Zeiten“ zu.</p>';
        if ($liste) {
            $o .= '<div class="pe-breit"><table class="pe-tarif-liste"><tr><th>Name</th><th>Zählt</th><th><span class="pe-unsichtbar">Aktionen</span></th></tr>';
            foreach ($liste as $x) {
                $o .= '<tr><td><strong>' . pe_h($x['name']) . '</strong></td><td>' . pe_h(Zeiten::rahmenText($x)) . '</td><td class="pe-rechts"><a class="ib" href="' . pe_h(Ansicht::u('/einstellungen', ['zm' => $x['id']])) . '#zeitmodelle" title="Ändern" aria-label="Zeitmodell ' . pe_h($x['name']) . ' ändern">' . Ansicht::ico('bearbeiten') . '</a> '
                    . Ansicht::form('zeitmodell-loeschen', ['id' => $x['id']], 'inline', $ziel) . Ansicht::muell('Löschen', 'Zeitmodell löschen?') . '</form></td></tr>';
            }
            $o .= '</table></div>';
            $o .= Ansicht::form('zeitmodell-vorgabe', [], 'pe-form', $ziel) . '<div class="pe-felder">' . Ansicht::wahl('Vorgabe für alle ohne eigenes Zeitmodell', 'zeit_modell', self::modellWahl(false), Zeiten::einstellung('zeit_modell'))
                . '</div><p class="actions"><button class="secondary">Vorgabe speichern</button></p></form>';
        }
        $o .= '<h4 id="zeitmodell-form">' . ($ed ? 'Zeitmodell „' . pe_h($ed['name']) . '“ ändern' : 'Neues Zeitmodell') . '</h4>' . Ansicht::form('zeitmodell', ['id' => $ed['id'] ?? 0], 'pe-form', $ziel) . '<div class="pe-felder">'
            . Ansicht::feld('Name', 'name', $ed['name'] ?? '', 'text', ' required maxlength="60" placeholder="z. B. Frühdienst"')
            . Ansicht::feld('Zählt frühestens ab ' . Ansicht::hilfe('Uhrzeit wie 07:00. Leer = ohne Grenze am Morgen.'), 'ab', Zeiten::minText($ed['ab'] ?? -1), 'time')
            . Ansicht::feld('Zählt höchstens bis ' . Ansicht::hilfe('Uhrzeit wie 19:00. Leer = ohne Grenze am Abend.'), 'bis', Zeiten::minText($ed['bis'] ?? -1), 'time') . '</div>'
            . '<p class="actions"><button class="primary">Speichern</button>' . ($ed ? ' <a class="button secondary" href="' . pe_h($hier) . '#zeitmodelle">Abbrechen</a>' : '') . '</p></form>';
        return $o . '</details>';
    }

    public static function einstellungen(string $hier, array $get = []): string {
        $haken = static fn(string $name, string $text): string => '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . (Zeiten::einstellung($name) === '1' ? ' checked' : '') . '> ' . $text . '</label>';
        return '<details class="fold" id="zeit" data-symbol="uhr"><summary><strong>Zeiterfassung</strong> ' . (Zeiten::an() ? Ansicht::tag('an', 'ok') : Ansicht::tag('aus', 'opt')) . '</summary>'
            . '<p>Kommen, Gehen und Pausen werden gestempelt. Fehlt die vorgeschriebene Pause, markiert Praxisherz den Tag und zieht sie – je nach Einstellung unten – ab. '
            . Ansicht::hilfe('Pflichtpausen: bei mehr als 6 Stunden Arbeit 30 Minuten, bei mehr als 9 Stunden 45 Minuten; unter 18 Jahren 30 Minuten nach 4,5 und 60 Minuten nach 6 Stunden. Als Pause zählen nur Abschnitte ab 15 Minuten. '
                . 'Gewarnt wird bei mehr als 10 Stunden am Tag, weniger als 11 Stunden Ruhezeit und mehr als 48 Stunden in der Woche. Die Zeiten bleiben gespeichert, solange keine Löschfrist eingetragen ist (Einstellungen → Aufbewahrung); das Gesetz verlangt mindestens zwei Jahre.') . '</p>'
            . Ansicht::form('zeit-speichern', [], 'pe-form', $hier . '#zeit') . $haken('zeit_an', 'Zeiterfassung eingeschaltet')
            . $haken('zeit_fragen_an', 'Nach der Anmeldung fragen: „Arbeitsbeginn jetzt stempeln?“') . $haken('zeit_fragen_ab', 'Beim Abmelden fragen: „Arbeitsende jetzt stempeln?“')
            . $haken('zeit_karte_kommt', 'Mitarbeiterkarte: Die erste Anmeldung mit der Karte am Tag stempelt den Arbeitsbeginn von selbst '
                . Ansicht::hilfe('Gilt am eigenen PC mit Kartenleser (Einrichtung → Sicherheit → Karten). Gestempelt wird nur, wenn es an dem Tag noch keinen Eintrag gibt; wer später am Tag wiederkommt, stempelt selbst. '
                    . 'Dazu passt in den Karten-Einstellungen „Auf dem Sichtschutz Ausstempeln und Pause beginnen anbieten“.'))
            . $haken('zeit_karte_weiter', 'Mitarbeiterkarte: Das Auflegen der Karte am eigenen PC beendet eine laufende Pause')
            . $haken('zeit_pause_auto', 'Fehlende Pflichtpause von der Arbeitszeit abziehen '
                . Ansicht::hilfe('An: Wer die vorgeschriebene Pause nicht stempelt, bekommt sie abgezogen; der Tag ist als „Pause ergänzt“ markiert und steht unter Team → Zeiten. Das setzt voraus, dass die Pause wirklich genommen werden konnte – '
                    . 'wurde nachweislich durchgearbeitet, nimmt die Praxisleitung den Abzug am einzelnen Tag zurück (Eintrag ändern → „Pflichtpause nicht ergänzen“). Aus: Es wird nichts abgezogen; der Tag ist als „Pause fehlt“ markiert, und die Praxisleitung klärt ihn. '
                    . 'Welche Regel in Ihrer Praxis gilt, sollte im Arbeitsvertrag oder in einer Anweisung stehen. Nicht rechtlich geprüft.'))
            . $haken('zeit_selbst', 'Mitarbeiter dürfen eigene Zeiten mit Grund korrigieren und nachtragen (laufender und voriger Monat)')
            . $haken('zeit_zweite', 'Eigene Zeiten ändert niemand allein: Auch wer die Zeiten aller korrigieren darf, braucht für die eigene Zeit die Freigabe einer zweiten Person '
                . Ansicht::hilfe('An: Für die eigene Zeit gilt bei allen dieselbe Regel – sofort nur im Rahmen von „Eigene Korrektur gilt ohne Freigabe“, sonst als Antrag, den eine andere Person mit dem Recht freigibt. '
                    . 'Aus: Wer das Recht „Arbeitszeiten aller sehen, korrigieren“ hat, ändert auch die eigene Zeit sofort (mit Grund im Protokoll). Schalten Sie das nur aus, wenn es in Ihrer Praxis keine zweite Person mit diesem Recht gibt.'))
            . '<div class="pe-felder">' . Ansicht::wahl('Eigene Korrektur gilt ohne Freigabe ' . Ansicht::hilfe('Bis hierhin trägt Praxisherz die eigene Korrektur sofort ein (mit Grund im Protokoll). Alles Ältere wird ein Antrag: Er gilt erst, wenn jemand mit dem Recht „Arbeitszeiten aller sehen, korrigieren, Korrekturen freigeben“ ihn freigibt. Niemand gibt die eigene Korrektur frei.'),
                'zeit_frei', Zeiten::FREI, Zeiten::einstellung('zeit_frei')) . '</div>'
            . '<div class="pe-felder">' . Ansicht::feld('Umkleidezeit beim Kommen in Minuten ' . Ansicht::hilfe('Pauschale: Die Arbeitszeit beginnt um so viele Minuten vor dem Stempeln. 0 = keine. Die gestempelte Uhrzeit bleibt zusätzlich gespeichert.'),
                'zeit_um_kommt', Zeiten::einstellung('zeit_um_kommt'), 'number', ' min="0" max="' . Zeiten::UMKLEIDE_MAX . '" required')
            . Ansicht::feld('Umkleidezeit beim Gehen in Minuten', 'zeit_um_geht', Zeiten::einstellung('zeit_um_geht'), 'number', ' min="0" max="' . Zeiten::UMKLEIDE_MAX . '" required')
            . '</div><p class="actions"><button class="primary">Speichern</button></p></form>'
            . '<h4>Chip-Leser</h4><p>Ein Lesegerät, das sich wie eine Tastatur verhält, an einen Rechner am Eingang anschließen und dort die Seite <a href="' . pe_h(Ansicht::u('/terminal')) . '">Terminal</a> offen lassen. '
            . 'Das Konto an diesem Rechner braucht das Recht „Stempel-Terminal bedienen“. Die Chips ordnen Sie in der Akte im Reiter „Zeiten“ zu. Noch nicht mit einem echten Lesegerät geprüft.</p></details>' . self::modelle($hier, $get);
    }

    /** Einstellungen → Aufbewahrung: Löschfrist der Arbeitszeiten, älteste Aufzeichnung, alte Akten. */
    public static function aufbewahrung(string $hier): string {
        $jahre = Zeiten::einstellung('zeit_aufbewahren');
        return '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><strong>Aufbewahrung</strong> ' . Ansicht::tag($jahre === '0' ? 'nie von selbst löschen' : 'nach ' . (int)$jahre . ' Jahren', 'opt') . '</summary>'
            . Ansicht::form('zeit-aufbewahren', [], 'pe-form', $hier . '#aufbewahrung') . '<div class="pe-felder">'
            . Ansicht::feld('Arbeitszeiten löschen nach Jahren ' . Ansicht::hilfe('Leer = nie von selbst löschen. Das Gesetz verlangt, Arbeitszeiten mindestens zwei Jahre aufzubewahren; für die Lohnabrechnung gelten oft längere Fristen (bitte mit dem Lohnbüro oder der Steuerberatung klären). '
                . 'Mit einer Zahl löscht Praxisherz einmal am Tag alle Zeiten, Pausen, Korrekturen und Monatsabschlüsse aus Kalenderjahren, die weiter zurückliegen. Das lässt sich nicht rückgängig machen (außer aus der Sicherung).'),
                'zeit_aufbewahren', $jahre === '0' ? '' : $jahre, 'number', ' min="' . Zeiten::AUFBEWAHREN_MIN . '" max="' . Zeiten::AUFBEWAHREN_MAX . '" placeholder="nie"') . '</div>'
            . self::aufbewahrungStand() . '<p class="actions"><button class="primary">Speichern</button></p></form></details>';
    }

    /** Was die Löschfrist bewirkt, älteste Aufzeichnung, alte Akten. */
    private static function aufbewahrungStand(): string {
        $alt = Abschluss::aeltester();
        $grenze = Abschluss::loeschGrenze();
        $o = '<p class="pe-hin">' . ($alt !== '' ? 'Älteste gespeicherte Arbeitszeit: ' . Personal::d($alt) . '. ' : 'Noch keine Arbeitszeit gespeichert. ')
            . ($grenze !== '' ? 'Gelöscht wird alles vor dem ' . Personal::d($grenze) . '.' : 'Arbeitszeiten werden nicht von selbst gelöscht.') . ' Abgesagte Bewerbungen mit Unterlagen löscht Praxisherz immer nach ' . intdiv(Bewerbungen::LOESCHEN_TAGE, 30)
            . ' Monaten, Angaben und Dokumente der Lehrpraxis nach einer Zusage immer ' . Lehrpraxis::LOESCHEN_JAHRE . ' Jahre nach dem Ende des Praktikums.</p>';
        if (self::r('akte') && ($akten = Abschluss::alteAkten())) {
            $o .= '<p class="notice warn">Seit mehr als drei Jahren ausgeschieden: ' . implode(', ', array_map(static fn($m) => '<a href="' . pe_h(Ansicht::u('/team', ['id' => $m['id'], 'zeige' => 'weg'])) . '">' . pe_h($m['name']) . '</a> (' . Personal::d((string)$m['austritt']) . ')', array_slice($akten, 0, 12)))
                . '. Bitte prüfen, ob diese Akten noch gebraucht werden (in der Akte unter „Stammdaten“ auf „Akte löschen“). Unterlagen der Lohnabrechnung bewahrt das Lohnbüro nach eigenen Fristen auf.</p>';
        }
        return $o;
    }

    /** Seite für den Rechner am Eingang: Chip an das Lesegerät halten. */
    public static function terminal(string $meldung): string {
        $o = '<div class="pe">' . Ansicht::kopfzeile('/terminal') . '<section class="card pe-uhr pe-terminal"><p class="pe-uhrzeit"' . (Zeiten::$jetzt === null ? ' data-pe-uhr' : '') . ' aria-label="Uhrzeit">' . date('H:i', Zeiten::jetzt()) . '</p>'
            . '<p class="pe-datum">' . Zeiten::wochentag(Zeiten::heute()) . ', ' . Personal::d(Zeiten::heute()) . '</p><div data-pe-chip-meldung>' . $meldung . '</div>';
        if (!Zeiten::an()) return $o . '<p class="notice warn">Die Zeiterfassung ist ausgeschaltet. ' . (self::r('zeiten') ? '<a href="' . pe_h(Ansicht::u('/einstellungen')) . '#zeit">Einschalten</a>' : 'Bitte die Praxisleitung fragen.') . '</p></section></div>';
        return $o . Ansicht::form('chip', [], 'pe-chip', Ansicht::u('/terminal')) . '<label>Chip an das Lesegerät halten<input type="password" name="chip" maxlength="64" autocomplete="off" autofocus required data-pe-chip></label>'
            . '<button class="primary">Stempeln</button></form><p class="pe-hin">Kommen, Gehen oder Pause beenden: Praxisherz erkennt selbst, was gerade dran ist.</p>'
            . '<p class="pe-hin pe-karte-hin" data-pe-karte="' . pe_h(Ansicht::u('/terminal/karte')) . '">Oder die Mitarbeiterkarte auf den Kartenleser dieses PCs legen. '
            . Ansicht::hilfe('Dafür muss an diesem PC der Praxisherz-Agent mit Kartenleser laufen, die Anmeldung mit Karte eingeschaltet und dieser Browser mit dem Leser verbunden sein (Einrichtung → Sicherheit → Karten). '
                . 'Jedes Auflegen stempelt einmal; die Karte danach wieder abnehmen. Für den Ton einmal auf diese Seite tippen. Soll der PC beim Abnehmen nicht sperren, dort für diesen PC „Rechner sperren: nein“ wählen.')
            . '</p><div class="pe-karte-bild" data-pe-karte-bild hidden role="status" aria-live="assertive"><strong></strong><span></span></div></section></div>';
    }

    /**
     * Für die Basis (Feld „stempel“ der Hinweis-Antwort): Stand der Person und ob nachgefragt werden soll. Die Marke gilt nur für
     * diese Sitzung und nur zum Stempeln.
     */
    public static function stempelInfo(?array $m, string $csrf, string $meldung = ''): ?array {
        if (!$m || !$m['aktiv'] || (int)$m['zeit'] !== 1 || !Zeiten::an()) return null;
        $s = Zeiten::stand((int)$m['id']);
        // „luecke“: gestern nicht ausgestempelt o. Ä.; die Basis fragt nach der Anmeldung einmal mit dem Vorschlag aus dem Dienstplan.
        $l = Stempelluecken::offene($m, self::r('zeiten'))[0] ?? null;
        $luecke = $l ? ['luecke' => ['schluessel' => $l['schluessel'], 'text' => Stempelluecken::text($l), 'ja' => Stempelluecken::tippbar($l) ? Stempelluecken::knopf($l) : '', 'link' => Ansicht::u('/') . '#luecken']] : [];
        // „meldung“: gerade eben von selbst gestempelt (Mitarbeiterkarte); die Basis zeigt den Satz einmal an.
        return $luecke + ($meldung !== '' ? ['meldung' => mb_substr($meldung, 0, 120)] : []) + ['stand' => $s['stand'], 'seit' => $s['seit'] > 0 ? Zeiten::uhr($s['seit']) : '', 'fragen_an' => Zeiten::einstellung('zeit_fragen_an') === '1', 'fragen_ab' => Zeiten::einstellung('zeit_fragen_ab') === '1',
            'ziel' => pe_basis() . '/stempeln', 'marke' => self::marke($csrf)];
    }

    public static function marke(string $csrf): string { return hash_hmac('sha256', 'praxisherz-personal-stempeln', $csrf); }

    /** Hinweise zur Zeiterfassung für „Mein Überblick“. */
    public static function hinweise(?array $m): array {
        if (!Zeiten::an()) return [];
        $out = [];
        $selbst = 0;                                  // Person, deren eigene fehlende Abmeldung schon dasteht: nicht noch einmal unter „Bei 1 Person …“
        if ($m && (int)$m['zeit'] === 1) {
            $s = Zeiten::stand((int)$m['id']);
            if ($l = Stempelluecken::offene($m, self::r('zeiten'))) {
                $geht = in_array('geht', array_column($l, 'art'), true);
                if ($geht) $selbst = (int)$m['id'];
                $out[] = ['titel' => $geht ? 'Abmeldung fehlt' : 'Arbeitszeit fehlt', 'text' => Stempelluecken::text($l[0]) . (count($l) > 1 ? ' Dazu ' . (count($l) - 1) . (count($l) === 2 ? ' weiterer Tag.' : ' weitere Tage.') : ''), 'marke' => 'bestätigen', 'stufe' => $geht ? 'err' : 'warn', 'zahl' => count($l),
                    'link' => Ansicht::u('/') . '#luecken'];
            } elseif (($v = $s['vergessen']) && !Zeiten::selbstErlaubt((string)$v['tag']) && !self::r('zeiten')) {
                $out[] = ['titel' => 'Abmeldung fehlt', 'text' => 'Am ' . Personal::d($v['tag']) . ' wurde „Gehen“ nicht gestempelt. Bitte der Praxisleitung Bescheid geben.', 'marke' => 'Zeiten', 'stufe' => 'err', 'zahl' => 1, 'link' => Ansicht::u('/')];
            }
            if ($ab = Zeiten::antraegeAbgelehnt((int)$m['id'])) $out[] = ['titel' => count($ab) === 1 ? 'Zeitkorrektur abgelehnt' : count($ab) . ' Zeitkorrekturen abgelehnt', 'text' => 'Betrifft den ' . Personal::d((string)$ab[0]['tag']) . '. Die Zeit bleibt, wie sie war.',
                'marke' => 'ansehen', 'stufe' => 'warn', 'zahl' => count($ab), 'link' => Ansicht::u('/', ['monat' => substr((string)$ab[0]['tag'], 0, 7)])];
            $vormonat = date('Y-m', (int)strtotime(substr(Zeiten::heute(), 0, 7) . '-15 12:00:00 -1 month'));
            $z = Abschluss::zeile((int)$m['id'], $vormonat);
            if ($z['zu'] === 0 && $z['bestaetigt'] === 0) {
                $st = Speicher::pdo()->prepare('SELECT COUNT(*) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0 AND tag >= ? AND tag <= ?');
                $st->execute([(int)$m['id'], ...Abschluss::bereich($vormonat)]);
                if ((int)$st->fetchColumn() > 0) $out[] = ['titel' => 'Zeiten ' . Zeiten::monatText($vormonat) . ' bestätigen', 'text' => 'Bitte ansehen und mit „Meine Zeiten stimmen“ bestätigen.', 'marke' => 'bestätigen', 'stufe' => 'opt', 'zahl' => 0,
                    'link' => Ansicht::u('/', ['monat' => $vormonat]) . '#zeiten'];
            }
            if ($s['eintrag']) {
                $t = Zeiten::tage($m, $s['eintrag']['tag'], $s['eintrag']['tag'])[$s['eintrag']['tag']] ?? null;
                $grenze = Zeiten::jugend($m, Zeiten::heute()) ? 480 : 600;
                if ($t && $t['anwesend'] - $t['pause'] >= $grenze - 30) $out[] = ['titel' => 'Lange Arbeitszeit heute', 'text' => Zeiten::hm($t['anwesend'] - $t['pause']) . ' Std. – nach ' . intdiv($grenze, 60) . ' Stunden ist Schluss.',
                    'marke' => 'Arbeitszeit', 'stufe' => $t['anwesend'] - $t['pause'] >= $grenze ? 'err' : 'warn', 'zahl' => 1, 'link' => Ansicht::u('/')];
            }
        }
        if (self::r('zeiten')) {
            if (($n = count(Zeiten::antraegeOffen())) > 0) $out[] = ['titel' => $n === 1 ? '1 Zeitkorrektur wartet auf Freigabe' : $n . ' Zeitkorrekturen warten auf Freigabe', 'text' => 'Beantragt von Mitarbeitern; bitte freigeben oder ablehnen.', 'marke' => 'Freigabe', 'stufe' => 'warn', 'zahl' => $n,
                'link' => Ansicht::u('/team', ['ansicht' => 'zeiten']) . '#freigabe'];
            $st = Speicher::pdo()->prepare('SELECT id, mitarbeiter, tag FROM zeiten WHERE geht = 0 AND geloescht = 0 AND kommt < CAST(? AS INTEGER) ORDER BY kommt DESC');
            $st->execute([Zeiten::jetzt() - Zeiten::OFFEN_MAX]);
            $offen = array_values(array_filter($st->fetchAll(), static fn(array $z): bool => (int)$z['mitarbeiter'] !== $selbst));
            $n = count(array_unique(array_column($offen, 'mitarbeiter')));
            if ($n > 0) $out[] = ['titel' => $n === 1 ? 'Bei 1 Person fehlt eine Abmeldung' : 'Bei ' . $n . ' Personen fehlt eine Abmeldung', 'text' => 'Zeiterfassung: bitte nachtragen lassen oder korrigieren.', 'marke' => 'Zeiten', 'stufe' => 'warn', 'zahl' => $n,
                'link' => count($offen) === 1 ? self::eintragLink((int)$offen[0]['mitarbeiter'], (string)$offen[0]['tag'], (int)$offen[0]['id']) : Ansicht::u('/team', ['ansicht' => 'zeiten'])];
        }
        return $out;
    }
}
