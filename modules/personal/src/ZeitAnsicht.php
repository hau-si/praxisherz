<?php
declare(strict_types=1);
namespace KienzlePersonal;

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
        if ($s['vergessen']) {
            $v = $s['vergessen'];
            $o .= '<p class="notice warn">Am ' . Personal::d($v['tag']) . ' fehlt Ihre Abmeldung. '
                . (Zeiten::selbstErlaubt($v['tag']) ? '<a href="' . pe_h(Ansicht::u('/', ['monat' => substr($v['tag'], 0, 7), 'z' => $v['id']])) . '#zeiten">Jetzt nachtragen</a>' : 'Bitte der Praxisleitung Bescheid geben.') . '</p>';
        }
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
        if (!$leitung && !$sofort) $o .= '<p class="pe-hin">' . ($e || $regel === 'nie' ? 'Ihre Korrektur gilt erst, wenn die Praxisleitung sie freigegeben hat. Bis dahin bleibt die Zeit, wie sie ist.'
            : ($regel === 'immer' ? 'Der Nachtrag gilt sofort und steht mit Ihrem Grund im Protokoll.' : 'Ohne Freigabe gilt ein Nachtrag ' . pe_h(explode(' (', Zeiten::FREI[$regel])[0]) . '. Für frühere Tage wird er beantragt und gilt erst nach der Freigabe durch die Praxisleitung.')) . '</p>';
        if ($leitung) $o .= '<label class="check"><input type="checkbox" name="pause_frei" value="1"' . ($e && $e['pause_frei'] === 1 ? ' checked' : '') . '> Pflichtpause an diesem Tag nicht ergänzen (es wurde nachweislich durchgearbeitet) '
            . Ansicht::hilfe('Normalerweise zieht Praxisherz eine fehlende Pflichtpause ab und markiert den Tag. Mit diesem Haken zählt die ganze Zeit als Arbeitszeit. Der Tag bleibt als „ohne Pflichtpause“ markiert.') . '</label>';
        $o .= '<p class="actions"><button class="primary">' . ($sofort ? 'Speichern' : ($e ? 'Korrektur beantragen' : ($regel === 'nie' ? 'Nachtrag beantragen' : 'Nachtragen'))) . '</button> <a class="button secondary" href="' . pe_h($ziel) . '#zeiten">Abbrechen</a></p></form>';
        if ($e) {
            $o .= '<p class="pe-hin">Gestempelt: Kommen ' . ($e['kommt_roh'] > 0 ? Zeiten::uhr($e['kommt_roh']) . ' Uhr (' . pe_h(Zeiten::QUELLEN[$e['quelle']] ?? '') . ($e['um_kommt'] > 0 ? ', ' . $e['um_kommt'] . ' Min. Umkleidezeit' : '') . ')' : 'nachgetragen')
                . ($e['geht_roh'] > 0 ? ', Gehen ' . Zeiten::uhr($e['geht_roh']) . ' Uhr (' . pe_h(Zeiten::QUELLEN[$e['quelle_geht']] ?? '') . ($e['um_geht'] > 0 ? ', ' . $e['um_geht'] . ' Min. Umkleidezeit' : '') . ')' : '') . '. Diese Angaben bleiben erhalten.</p>'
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
        $selbst = !$leitung && Zeiten::einstellung('zeit_selbst') === '1';
        $darf = static fn(string $tag): bool => $leitung || Zeiten::selbstErlaubt($tag);
        $o = '<div class="pe-monatkopf" id="zeiten"><a class="ib" href="' . pe_h(Ansicht::u($pfad, $q + ['monat' => $vor])) . '#zeiten" title="Monat davor" aria-label="Monat davor">' . Ansicht::ico('zurueck') . '</a><strong>' . pe_h(Zeiten::monatText($monat)) . '</strong>'
            . ($nach <= substr(Zeiten::heute(), 0, 7) ? '<a class="ib" href="' . pe_h(Ansicht::u($pfad, $q + ['monat' => $nach])) . '#zeiten" title="Monat danach" aria-label="Monat danach">' . Ansicht::ico('weiter') . '</a>' : '')
            . '<span class="pe-rechts-auto">' . ($leitung || $selbst ? '<a class="button secondary small mit-icon" href="' . pe_h($u(['nachtrag' => 1])) . '#zeit-form">' . Ansicht::ico('plus') . 'Nachtragen</a> ' : '')
            . '<a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/zeiten.csv', ['monat' => $monat, 'ma' => $m['id']])) . '">' . Ansicht::ico('export') . 'Als Tabelle</a></span></div>';
        $zid = (int)($get['z'] ?? 0);
        $e = $zid > 0 ? Zeiten::eintrag($zid) : null;
        if ($e && $e['mitarbeiter'] === (int)$m['id'] && $e['geloescht'] === 0 && $darf($e['tag'])) $o .= self::zeitFormular($m, $e, $u(), $leitung, '');
        elseif (($get['nachtrag'] ?? '') === '1' && ($leitung || $selbst)) $o .= self::zeitFormular($m, null, $u(), $leitung, $monat === substr(Zeiten::heute(), 0, 7) ? Zeiten::heute() : $bis);
        $eigen = Ansicht::$login !== '' && (string)($m['login'] ?? '') === Ansicht::$login;
        if ($antraege = Zeiten::antraegeVon((int)$m['id'], $von, $bis)) {
            $o .= '<div class="pe-kasten" id="korrekturen"><h3>Beantragte Korrekturen</h3><ul class="pe-liste">';
            foreach ($antraege as $a) $o .= self::antragZeile($a, self::r('zeiten'), $eigen, $u() . '#zeiten', false);
            $o .= '</ul></div>';
            if ($eigen) Zeiten::antraegeAbgelehnt((int)$m['id'], true);
        }
        $rahmen = Zeiten::rahmen($m);
        $o .= '<p class="pe-hin pe-rahmenzeile">' . ($rahmen ? 'Zeitmodell <strong>' . pe_h($rahmen['name']) . '</strong>: Arbeitszeit zählt ' . pe_h(Zeiten::rahmenText($rahmen)) . '. Zeit außerhalb zählt erst, wenn die Praxisleitung sie als Überstunden freigibt.'
            : 'Ohne Zeitmodell: Die ganze gestempelte Zeit zählt (abzüglich Pausen).') . ' Ein Klick auf die gewertete Zeit zeigt, wie gerechnet wurde.</p>';
        if (!$tage) return $o . '<p class="muted leerstand">In diesem Monat ist keine Arbeitszeit erfasst.</p>';
        $o .= '<div class="pe-breit"><table class="pe-zeiten pe-zeiten-c"><tr><th>Tag</th><th>Gestempelt</th><th>Gewertet</th><th>Hinweise</th></tr>';
        $summe = 0;
        $kw = '';
        $freigeben = self::r('zeiten') && !$eigen;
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
        if (isset($t['freigabe'])) $o .= '<p class="pe-klein">Freigegeben von ' . pe_h($t['freigabe']['name']) . ' am ' . date('d.m.Y H:i', $t['freigabe']['zeit']) . '.</p>';
        if ($freigeben && $t['offen'] > 0 && !$t['laeuft']) {
            $o .= Ansicht::form('ueberstunden', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel) . '<button class="button primary small mit-icon" type="submit">' . Ansicht::ico('ok') . Zeiten::hm($t['draussen']) . ' Std. als Überstunden freigeben</button></form>';
        }
        if ($freigeben && $t['frei'] > 0) {
            $o .= Ansicht::form('ueberstunden-weg', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel) . '<button class="secondary small" type="submit" data-frage="Freigabe zurücknehmen?">Freigabe zurücknehmen</button></form>';
        }
        return $o . '</div></details>';
    }

    /** Karte „Zeit außerhalb des Rahmens“ (Team → Zeiten): Tage der letzten zwei Monate, die noch niemand freigegeben hat. */
    private static function ausserhalb(): string {
        $liste = Zeiten::ausserhalbOffen(date('Y-m-d', strtotime(Zeiten::heute() . ' 12:00:00 -62 days')));
        if (!$liste) return '';
        $o = '<section class="card" id="ausserhalb"><h2>Zeit außerhalb des Rahmens <span class="zaehler">' . count($liste) . '</span></h2><p class="muted">Diese Zeit liegt vor Beginn oder nach Ende des Zeitmodells und zählt deshalb nicht. '
            . 'Waren es angeordnete Überstunden, geben Sie sie frei; sonst bleibt sie ungewertet. Eigene Zeit gibt eine andere Person frei.</p><ul class="pe-liste">';
        $ziel = Ansicht::u('/team', ['ansicht' => 'zeiten']) . '#ausserhalb';
        foreach (array_slice($liste, 0, 40) as ['m' => $m, 'tag' => $tag, 't' => $t]) {
            $eigen = Ansicht::$login !== '' && (string)($m['login'] ?? '') === Ansicht::$login;
            $o .= '<li><div><strong>' . pe_h($m['name']) . '</strong> · ' . Zeiten::wochentag($tag) . ' ' . Personal::d($tag) . ' · gestempelt ' . Zeiten::uhr($t['von']) . ' – ' . Zeiten::uhr($t['bis'])
                . '<small class="pe-klein">' . ($t['vor'] > 0 ? Zeiten::hm($t['vor']) . ' Std. vor ' . Zeiten::minText((int)$t['rahmen']['ab']) . ' Uhr' : '') . ($t['vor'] > 0 && $t['nach'] > 0 ? ' · ' : '')
                . ($t['nach'] > 0 ? Zeiten::hm($t['nach']) . ' Std. nach ' . Zeiten::minText((int)$t['rahmen']['bis']) . ' Uhr' : '') . ' · Zeitmodell ' . pe_h($t['rahmen']['name']) . '</small></div>'
                . ($eigen ? '<span class="muted">eigene Zeit</span>' : Ansicht::form('ueberstunden', ['ma' => $m['id'], 'tag' => $tag], 'pe-zeile', $ziel) . '<button class="button primary small mit-icon" type="submit">' . Ansicht::ico('ok') . Zeiten::hm($t['draussen']) . ' Std. freigeben</button></form>')
                . '</li>';
        }
        return $o . '</ul></section>';
    }

    /** Unter „Team“: wer ist da, Woche je Person, Auffälliges im Monat. */
    public static function teamSeite(array $get): string {
        $jetzt = Zeiten::jetzt();
        $heute = Zeiten::heute();
        $monat = Zeiten::monat($get['monat'] ?? null);
        $bis = date('Y-m-t', (int)strtotime($monat . '-01 12:00:00'));
        $o = self::freigaben() . self::ausserhalb() . '<section class="card"><div class="pe-monatkopf"><h2>Zeiten</h2><span class="pe-rechts-auto"><a class="button secondary small mit-icon" href="' . pe_h(Ansicht::u('/zeiten.csv', ['monat' => $monat])) . '">' . Ansicht::ico('export')
            . 'Monat ' . pe_h(Zeiten::monatText($monat)) . ' als Tabelle</a></span></div>';
        if (!Zeiten::an()) $o .= '<p class="notice warn">Die Zeiterfassung ist ausgeschaltet (Einstellungen → Zeiterfassung).</p>';
        $leute = array_values(array_filter(Personal::liste(true, $heute), fn($m) => (int)$m['zeit'] === 1));
        if (!$leute) return $o . '<p class="muted leerstand">Noch niemand nimmt an der Zeiterfassung teil.</p></section>';
        $o .= '<div class="pe-breit"><table class="pe-zeiten"><tr><th>Name</th><th>Jetzt</th><th>Heute</th><th>Diese Woche</th><th>' . pe_h(Zeiten::monatText($monat)) . '</th><th>Zu prüfen</th></tr>';
        foreach ($leute as $m) {
            $s = Zeiten::stand((int)$m['id'], $jetzt);
            $w = Zeiten::woche($m, Zeiten::montag($heute), $jetzt);
            $tage = Zeiten::tage($m, $monat . '-01', $bis, $jetzt);
            $n = Zeiten::auffaellig($tage);
            $h = $w['tage'][$heute] ?? null;
            $o .= '<tr><td><a href="' . pe_h(Ansicht::u('/team', ['id' => $m['id'], 'reiter' => 'zeiten', 'monat' => $monat])) . '"><strong>' . pe_h($m['name']) . '</strong></a></td><td>'
                . match ($s['stand']) { 'an' => Ansicht::tag('anwesend', 'ok') . ' seit ' . Zeiten::uhr($s['seit']), 'pause' => Ansicht::tag('Pause', 'warn') . ' seit ' . Zeiten::uhr($s['seit']), default => $s['vergessen'] ? Ansicht::tag('Abmeldung fehlt', 'err') : '<span class="muted">–</span>' }
                . '</td><td>' . ($h ? Zeiten::hm($h['netto']) : '–') . '</td><td>' . Zeiten::hm($w['ist']) . ($w['soll'] > 0 ? ' <span class="muted">von ' . Zeiten::hm($w['soll']) . '</span>' : '') . ($w['ueber48'] ? ' ' . Ansicht::tag('über 48 Std.', 'warn') : '') . '</td>'
                . '<td>' . Zeiten::hm((int)array_sum(array_column($tage, 'netto'))) . '</td><td>' . ($n > 0 ? Ansicht::tag($n === 1 ? '1 Tag' : $n . ' Tage', 'warn') : '<span class="muted">–</span>') . '</td></tr>';
        }
        return $o . '</table></div><p class="pe-hin">„Zu prüfen“ zählt Tage mit fehlender Abmeldung, ergänzter Pause, zu kurzer Ruhezeit oder mehr als 10 Stunden. Ein Klick auf den Namen zeigt die Tage. '
            . 'Soll ist die Wochenarbeitszeit aus dem Vertragsstand; Urlaub und Feiertage berücksichtigt das Stundenkonto unter „Urlaub“.</p></section>';
    }

    /** Reiter „Zeiten“ der Akte. */
    public static function reiter(array $m, array $get): string {
        $o = self::monat($m, $get, '/team', ['id' => $m['id'], 'reiter' => 'zeiten'], true);
        $ziel = Ansicht::u('/team', ['id' => $m['id'], 'reiter' => 'zeiten']);
        $o .= '<h3>Zeiterfassung für diese Person</h3>' . Ansicht::form('zeit-akte', ['ma' => $m['id']], 'pe-form', $ziel)
            . '<label class="check"><input type="checkbox" name="zeit" value="1"' . ((int)$m['zeit'] === 1 ? ' checked' : '') . '> Nimmt an der Zeiterfassung teil</label><div class="pe-felder">'
            . Ansicht::wahl('Zeitmodell ' . Ansicht::hilfe('Legt fest, ab wann und bis wann gestempelte Zeit als Arbeitszeit zählt. Die Zeitmodelle legen Sie unter Einstellungen → Zeitmodelle an.'), 'zeitmodell', self::modellWahl(true), (string)(int)($m['zeitmodell'] ?? 0))
            . Ansicht::feld('Chip für das Terminal ' . Ansicht::hilfe('Feld anklicken und den Chip an das Lesegerät halten: Das Gerät tippt die Nummer selbst ein. Gespeichert wird nur ein Prüfwert, nicht die Nummer. Leer lassen = nichts ändern.'),
                'chip', '', 'password', ' maxlength="64" autocomplete="off" placeholder="' . ($m['chip'] !== '' ? 'zugeordnet' : 'kein Chip') . '"') . '</div>'
            . ($m['chip'] !== '' ? '<label class="check"><input type="checkbox" name="chip_weg" value="1"> Chip entfernen</label>' : '')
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
        $o = '<details class="fold" id="zeitmodelle"' . ($ed || isset($get['zm']) ? ' open' : '') . '><summary><strong>Zeitmodelle</strong> ' . Ansicht::tag(count($liste) === 1 ? '1 Modell' : count($liste) . ' Modelle', 'opt') . '</summary>'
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
        return '<details class="fold" id="zeit"><summary><strong>Zeiterfassung</strong> ' . (Zeiten::an() ? Ansicht::tag('an', 'ok') : Ansicht::tag('aus', 'opt')) . '</summary>'
            . '<p>Kommen, Gehen und Pausen werden gestempelt. Fehlt die vorgeschriebene Pause, ergänzt Praxisherz sie und markiert den Tag. '
            . Ansicht::hilfe('Pflichtpausen: bei mehr als 6 Stunden Arbeit 30 Minuten, bei mehr als 9 Stunden 45 Minuten; unter 18 Jahren 30 Minuten nach 4,5 und 60 Minuten nach 6 Stunden. Als Pause zählen nur Abschnitte ab 15 Minuten. '
                . 'Gewarnt wird bei mehr als 10 Stunden am Tag, weniger als 11 Stunden Ruhezeit und mehr als 48 Stunden in der Woche. Die Zeiten bleiben gespeichert; das Gesetz verlangt mindestens zwei Jahre.') . '</p>'
            . Ansicht::form('zeit-speichern', [], 'pe-form', $hier . '#zeit') . $haken('zeit_an', 'Zeiterfassung eingeschaltet')
            . $haken('zeit_fragen_an', 'Nach der Anmeldung fragen: „Arbeitsbeginn jetzt stempeln?“') . $haken('zeit_fragen_ab', 'Beim Abmelden fragen: „Arbeitsende jetzt stempeln?“')
            . $haken('zeit_karte_kommt', 'Mitarbeiterkarte: Die erste Anmeldung mit der Karte am Tag stempelt den Arbeitsbeginn von selbst '
                . Ansicht::hilfe('Gilt am eigenen PC mit Kartenleser (Einrichtung → Sicherheit → Karten). Gestempelt wird nur, wenn es an dem Tag noch keinen Eintrag gibt; wer später am Tag wiederkommt, stempelt selbst. '
                    . 'Dazu passt in den Karten-Einstellungen „Auf dem Sichtschutz Ausstempeln und Pause beginnen anbieten“.'))
            . $haken('zeit_karte_weiter', 'Mitarbeiterkarte: Das Auflegen der Karte am eigenen PC beendet eine laufende Pause')
            . $haken('zeit_selbst', 'Mitarbeiter dürfen eigene Zeiten mit Grund korrigieren und nachtragen (laufender und voriger Monat)')
            . '<div class="pe-felder">' . Ansicht::wahl('Eigene Korrektur gilt ohne Freigabe ' . Ansicht::hilfe('Bis hierhin trägt Praxisherz die eigene Korrektur sofort ein (mit Grund im Protokoll). Alles Ältere wird ein Antrag: Er gilt erst, wenn jemand mit dem Recht „Arbeitszeiten aller sehen, korrigieren, Korrekturen freigeben“ ihn freigibt. Niemand gibt die eigene Korrektur frei.'),
                'zeit_frei', Zeiten::FREI, Zeiten::einstellung('zeit_frei')) . '</div>'
            . '<div class="pe-felder">' . Ansicht::feld('Umkleidezeit beim Kommen in Minuten ' . Ansicht::hilfe('Pauschale: Die Arbeitszeit beginnt um so viele Minuten vor dem Stempeln. 0 = keine. Die gestempelte Uhrzeit bleibt zusätzlich gespeichert.'),
                'zeit_um_kommt', Zeiten::einstellung('zeit_um_kommt'), 'number', ' min="0" max="' . Zeiten::UMKLEIDE_MAX . '" required')
            . Ansicht::feld('Umkleidezeit beim Gehen in Minuten', 'zeit_um_geht', Zeiten::einstellung('zeit_um_geht'), 'number', ' min="0" max="' . Zeiten::UMKLEIDE_MAX . '" required') . '</div>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form>'
            . '<h4>Chip-Leser</h4><p>Ein Lesegerät, das sich wie eine Tastatur verhält, an einen Rechner am Eingang anschließen und dort die Seite <a href="' . pe_h(Ansicht::u('/terminal')) . '">Terminal</a> offen lassen. '
            . 'Das Konto an diesem Rechner braucht das Recht „Stempel-Terminal bedienen“. Die Chips ordnen Sie in der Akte im Reiter „Zeiten“ zu. Noch nicht mit einem echten Lesegerät geprüft.</p></details>' . self::modelle($hier, $get);
    }

    /** Seite für den Rechner am Eingang: Chip an das Lesegerät halten. */
    public static function terminal(string $meldung): string {
        $o = '<div class="pe">' . Ansicht::kopfzeile('/terminal') . '<section class="card pe-uhr pe-terminal"><p class="pe-uhrzeit"' . (Zeiten::$jetzt === null ? ' data-pe-uhr' : '') . ' aria-label="Uhrzeit">' . date('H:i', Zeiten::jetzt()) . '</p>'
            . '<p class="pe-datum">' . Zeiten::wochentag(Zeiten::heute()) . ', ' . Personal::d(Zeiten::heute()) . '</p><div data-pe-chip-meldung>' . $meldung . '</div>';
        if (!Zeiten::an()) return $o . '<p class="notice warn">Die Zeiterfassung ist ausgeschaltet.</p></section></div>';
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
        // „meldung“: gerade eben von selbst gestempelt (Mitarbeiterkarte); die Basis zeigt den Satz einmal an.
        return ($meldung !== '' ? ['meldung' => mb_substr($meldung, 0, 120)] : []) + ['stand' => $s['stand'], 'seit' => $s['seit'] > 0 ? Zeiten::uhr($s['seit']) : '', 'fragen_an' => Zeiten::einstellung('zeit_fragen_an') === '1', 'fragen_ab' => Zeiten::einstellung('zeit_fragen_ab') === '1',
            'ziel' => pe_basis() . '/stempeln', 'marke' => self::marke($csrf)];
    }

    public static function marke(string $csrf): string { return hash_hmac('sha256', 'praxisherz-personal-stempeln', $csrf); }

    /** Hinweise zur Zeiterfassung für „Mein Überblick“. */
    public static function hinweise(?array $m): array {
        if (!Zeiten::an()) return [];
        $out = [];
        if ($m && (int)$m['zeit'] === 1) {
            $s = Zeiten::stand((int)$m['id']);
            if ($s['vergessen']) $out[] = ['titel' => 'Abmeldung fehlt', 'text' => 'Am ' . Personal::d($s['vergessen']['tag']) . ' wurde „Gehen“ nicht gestempelt.', 'marke' => 'nachtragen', 'stufe' => 'err', 'zahl' => 1, 'link' => Ansicht::u('/')];
            if ($ab = Zeiten::antraegeAbgelehnt((int)$m['id'])) $out[] = ['titel' => count($ab) === 1 ? 'Zeitkorrektur abgelehnt' : count($ab) . ' Zeitkorrekturen abgelehnt', 'text' => 'Betrifft den ' . Personal::d((string)$ab[0]['tag']) . '. Die Zeit bleibt, wie sie war.',
                'marke' => 'ansehen', 'stufe' => 'warn', 'zahl' => count($ab), 'link' => Ansicht::u('/', ['monat' => substr((string)$ab[0]['tag'], 0, 7)])];
            if ($s['eintrag']) {
                $t = Zeiten::tage($m, $s['eintrag']['tag'], $s['eintrag']['tag'])[$s['eintrag']['tag']] ?? null;
                $grenze = Zeiten::jugend($m, Zeiten::heute()) ? 480 : 600;
                if ($t && $t['anwesend'] - $t['pause'] >= $grenze - 30) $out[] = ['titel' => 'Lange Arbeitszeit heute', 'text' => Zeiten::hm($t['anwesend'] - $t['pause']) . ' Std. – nach ' . intdiv($grenze, 60) . ' Stunden ist Schluss.',
                    'marke' => 'Arbeitszeit', 'stufe' => $t['anwesend'] - $t['pause'] >= $grenze ? 'err' : 'warn', 'zahl' => 1, 'link' => Ansicht::u('/')];
            }
        }
        if (self::r('zeiten')) {
            if (($n = count(Zeiten::antraegeOffen())) > 0) $out[] = ['titel' => $n === 1 ? '1 Zeitkorrektur wartet auf Freigabe' : $n . ' Zeitkorrekturen warten auf Freigabe', 'text' => 'Beantragt von Mitarbeitern; bitte freigeben oder ablehnen.', 'marke' => 'Freigabe', 'stufe' => 'warn', 'zahl' => $n,
                'link' => Ansicht::u('/team', ['ansicht' => 'zeiten'])];
            $st = Speicher::pdo()->prepare('SELECT COUNT(DISTINCT mitarbeiter) FROM zeiten WHERE geht = 0 AND geloescht = 0 AND kommt < CAST(? AS INTEGER)');
            $st->execute([Zeiten::jetzt() - Zeiten::OFFEN_MAX]);
            $n = (int)$st->fetchColumn();
            if ($n > 0) $out[] = ['titel' => $n === 1 ? 'Bei 1 Person fehlt eine Abmeldung' : 'Bei ' . $n . ' Personen fehlt eine Abmeldung', 'text' => 'Zeiterfassung: bitte nachtragen lassen oder korrigieren.', 'marke' => 'Zeiten', 'stufe' => 'warn', 'zahl' => $n,
                'link' => Ansicht::u('/team', ['ansicht' => 'zeiten'])];
        }
        return $out;
    }
}
