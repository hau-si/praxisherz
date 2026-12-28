<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Akuttermin aus dem Telefonmenü (Akut, lib/kzf_akut.py): Baustein „Akuttermin buchen“ im Sprachablauf (Zustand, Texte, „Ablauf anhören“) und der Kasten am Anliegen:
 * welche Zeit der Anrufer gebucht hat, ob er sie weiß und wessen Termin es ist.
 */
final class AkutAnsicht extends Ansicht {
    private const FRAGE = 'Im Kalender steht noch kein Name. Trotzdem?';

    /** data-frage für „Erledigt“, data-loeschen für „In den Papierkorb“, solange der Termin im Kalender keinen Namen hat; sonst ''. */
    public static function frage(array $v, string $feld = 'frage'): string { return Akut::ohneNamen($v) ? ' data-' . $feld . '="' . tf_h(self::FRAGE) . '"' : ''; }

    /** „heute, 10:20 Uhr“ */
    public static function wann(int $beginn): string {
        $tag = match (date('Y-m-d', $beginn)) { date('Y-m-d') => 'heute', date('Y-m-d', strtotime('tomorrow')) => 'morgen', date('Y-m-d', strtotime('yesterday')) => 'gestern', default => '' };
        return $tag !== '' ? $tag . ', ' . date('H:i', $beginn) . ' Uhr' : Kalendertermin::wann($beginn);
    }

    // ---- Kasten am Anliegen -----------------------------------------------------------------------------------------

    /** Führt der Kasten die Knöpfe des Anliegens (es steht vielleicht ein selbst gebuchter Termin)? */
    public static function fuehrt(array $v): bool { return Akut::termin($v['stand']) !== null || Akut::ohneNamen($v); }

    /** Der Termin gilt, aber der Anrufer weiß es nicht: jetzt anrufen. */
    private static function anrufen(array $v): bool {
        $t = Akut::termin($v['stand']);
        return $t !== null ? $t['beginn'] > time() && !Kalendertermin::weiss($t) : Akut::dringend(Akut::marke($v['daten'] ?? null));
    }

    /**
     * Der Kasten; '' = kein Akutwunsch aus dem Telefonmenü oder das Team hat inzwischen selbst einen Termin vergeben bzw. abgesagt (dann steht der gewöhnliche da).
     * $pfad = Modul Kalender ('' = kein Zugang), $passt = der eine Patient, der in Frage kommt, $anrufKnopf|$schreibKnopf = fertige Knöpfe, null = nur lesen.
     */
    public static function kasten(array $v, string $pfad, ?array $passt = null, ?\Closure $formular = null, string $anrufKnopf = '', string $schreibKnopf = '', bool $akteGeht = false): string {
        $h = 'tf_h';
        $a = Akut::marke($v['daten'] ?? null);
        $t = Akut::termin($v['stand']);
        if ($t === null && ($a === null || ($v['stand']['termin'] ?? null) !== null)) return '';
        $offen = ($v['ort'] ?? '') === 'offen';
        $zeit = static fn(int $b): string => $b > 0 ? self::wann($b) : 'zu einer freien Zeit';
        $beginn = $t['beginn'] ?? $a['beginn'];
        $art = ($a['art'] ?? '') !== '' ? 'Termin „' . $a['art'] . '“' : 'Akuttermin';
        $saetze = [];
        $schlecht = false;
        if ($t !== null || $a['stand'] === 'gebucht') {
            $kopf = $art . ' ' . $zeit($beginn) . ($t !== null && $t['stand'] === 'verlegt' ? ' (verlegt)' : ' gebucht');
            $sms = match ($t['sms'] ?? '') { 'wartet' => 'SMS wird gleich verschickt', 'gesendet' => 'SMS verschickt', 'fehler' => 'SMS kam nicht an den Versand', 'keine' => 'keine SMS', default => '' };
            $neben = 'am Telefon selbst gewählt' . ($sms !== '' ? ' · ' . $sms : '');
            $gehoert = $a === null || $a['gesagt'];
            if ($beginn > time()) {
                if (self::anrufen($v)) { $schlecht = $offen; $saetze[] = $gehoert ? 'Bitte anrufen, der Patient weiß es noch nicht.' : 'Hat aufgelegt, bevor die Zeit angesagt war. Bitte anrufen.'; }
                elseif (!$gehoert) $saetze[] = 'Hat aufgelegt, bevor die Zeit angesagt war.';
                elseif (in_array($t['sms'] ?? '', ['keine', 'fehler'], true)) $saetze[] = 'Die Zeit wurde am Telefon angesagt.';
                if ($offen && $t === null) $saetze[] = 'Der Kalender hat den Termin noch nicht gemeldet. Bitte dort nachsehen.';
            }
            if ($offen && Akut::ohneNamen($v)) $saetze[] = 'Bitte Aufnahme anhören und ' . ($formular !== null && $passt === null ? 'oben den Patienten wählen' : 'den Patienten zuordnen') . ', dann steht der Name im Kalender.';
            elseif (Akut::zugeordnet($v['stand']) && Akut::wartet((string)$v['id'])) $saetze[] = 'Der Name wird noch an den Kalender übertragen.';
        } else {
            [$kopf, $neben] = ['Kein Termin gebucht', ''];
            if ($a['stand'] === 'unklar') { $kopf = $art . ' ' . $zeit($beginn) . ' gewünscht'; $schlecht = $offen; $saetze[] = 'Bitte im Kalender nachsehen, ob der Termin steht. Der Anrufer weiß nur, dass Sie sich melden.'; }
            else $saetze[] = match ($a['stand']) {
                'abgebrochen' => 'Wollte ' . $zeit($beginn) . ', hat vorher aufgelegt.',
                'weg' => 'Wollte ' . $zeit($beginn) . '. Die Zeit war nicht mehr frei.',
                default => 'Möchte einen ' . $art . '.',
            };
        }
        if ($a['krank'] ?? false) $saetze[] = 'Braucht nach eigener Angabe eine Krankschreibung.';
        $link = $t !== null ? Kalendertermin::link($pfad, $t) : $pfad . '?tag=' . date('Y-m-d', $beginn > 0 ? $beginn : time());
        $o = '<div class="tf-anruf-zeile tf-tz tf-akut' . ($schlecht ? ' schlecht' : (($t !== null || $a['stand'] === 'gebucht') ? ' gut' : '')) . '" id="tf-kalendertermin">' . self::sym('kalender') . '<span><strong>' . $h($kopf) . '</strong>' . ($neben !== '' ? ' · ' . $h($neben) : '')
            . ($pfad !== '' && ($t !== null || Akut::fest($a)) ? ' <a href="' . $h($link) . '">Im Kalender öffnen</a>' : '') . ($saetze ? '<small>' . $h(implode(' ', $saetze)) . '</small>' : '');
        if ($offen && $formular !== null && self::fuehrt($v)) $o .= self::knoepfe($v, $passt, $formular, $anrufKnopf, $schreibKnopf, $akteGeht);
        return $o . '</span></div>';
    }

    /** Ein Hauptknopf: anrufen, wenn der Patient die Zeit nicht weiß; sonst „Zuordnen und erledigt“ bzw. „Erledigt“, sobald der Name im Kalender steht. */
    private static function knoepfe(array $v, ?array $passt, \Closure $formular, string $anrufKnopf, string $schreibKnopf, bool $akteGeht): string {
        $h = 'tf_h';
        $anrufen = self::anrufen($v) && $anrufKnopf !== '';
        $art = $anrufen ? 'secondary' : 'primary';
        $akte = $akteGeht ? self::haken('akte', 'Auch in die Akte', true) : '';
        $wer = '';
        $nr = ltrim((string)($passt['nummer'] ?? ''), '0');
        // Steht noch nicht fest, ob es den Termin gibt, ist erst nachzusehen und nicht zu erledigen
        $sicher = Akut::termin($v['stand']) !== null || (Akut::marke($v['daten'] ?? null)['stand'] ?? '') === 'gebucht';
        if (!Akut::ohneNamen($v)) $fertig = $formular('vorgang-erledigt', '<button class="' . $art . ' mit-icon" type="submit">' . self::symbol('haken') . 'Erledigt</button>' . $akte, 'tf-inline');
        elseif ($nr !== '' && $sicher) {
            $geb = (string)($passt['geburt'] ?? '');
            $wer = '<p class="tf-akut-wer">Passt: <strong>' . $h(trim($passt['vorname'] . ' ' . $passt['nachname']) . ($geb !== '' ? ', geb. ' . date('d.m.Y', (int)strtotime($geb)) : '')) . '</strong></p>';
            $fertig = $formular('vorgang-erledigt', '<button class="' . $art . ' mit-icon" type="submit">' . self::symbol('haken') . 'Zuordnen und erledigt</button>' . $akte, 'tf-inline', ['zuordnen' => $nr]);
        } else $fertig = $formular('vorgang-erledigt', '<button class="secondary mit-icon" type="submit"' . self::frage($v) . '>' . self::symbol('haken') . 'Erledigt</button>' . $akte, 'tf-inline');
        if ($anrufen) $anrufKnopf = str_replace('<button class="secondary ', '<button class="primary ', $anrufKnopf);
        return $wer . '<div class="tf-tz-knoepfe">' . ($anrufen ? $anrufKnopf . $fertig : $fertig . $anrufKnopf) . $schreibKnopf . '</div>';
    }

    // ---- Baustein im Sprachablauf -----------------------------------------------------------------------------------

    /** @return ?array{0:string, 1:string, 2:string} Titel, Kurztext, Bereich; null = kein Kalender da */
    public static function baustein(string $csrf): ?array {
        $k = tf_modul();
        $pfad = Kalendertermin::pfad($k);
        if ($pfad === '' && !Akut::da()) return null;
        $h = 'tf_h';
        $cfg = Anlage::laden();
        $akut = Akut::an();
        $weitere = Akut::weitere();
        $an = $akut || $weitere;
        $z = Akut::da() ? Akut::zustand($cfg) : 'ok';
        $gut = in_array($z, ['ok', 'ki'], true);
        [$satz, $ziel] = Akut::ZUSTAND[$z];
        $marke = !$an ? self::tag('opt', 'aus') : ($gut ? self::tag('ok', 'an') : ($z === 'ansagen' ? self::tag('warn', 'Ansagen fehlen noch') : self::tag('err', 'geht nicht')));
        $weg = $ziel === '' ? '' : (str_starts_with($ziel, '/sprachmenue') ? ' <a href="' . $h(tf_basis() . $ziel) . '">Ändern</a>' : ' ' . self::einstLink($ziel, 'Beheben'));
        $namen = $h('„' . implode('“, „', [...($akut ? ['akut krank'] : []), ...$weitere]) . '“');
        $o = '<p class="muted">' . ($weitere ? 'Nach „Termin“ fragt das Telefon, welcher es sein soll: ' . $namen . '. Danach wählt der Anrufer' : 'Wer nach „Termin“ die 1 drückt, wählt')
            . ' eine von bis zu drei freien Zeiten aus dem Kalender. Name und ' . ($weitere ? 'Anliegen' : 'Beschwerden') . ' stehen als Aufnahme unter „Anliegen“. '
            . 'Alle anderen Terminwünsche nimmt das Telefon wie bisher auf.</p>'
            . '<p class="tf-akut-stand">' . $h($an ? $satz : 'Zurzeit ausgeschaltet oder angehalten.' . ($gut || $z === 'ansagen' ? '' : ' Vor dem Einschalten: ' . $satz)) . ($gut ? '' : $weg) . '</p>'
            . ($pfad !== '' ? '<p><a class="button secondary mit-icon" href="' . $h(rtrim($pfad, '/') . '/einstellungen#telefonmenue') . '">' . self::sym('kalender') . ($an ? 'Zeiten und Ausschalten im Kalender' : 'Einschalten und Zeiten im Kalender') . '</a></p>' : '');
        $da = static fn(string $n): bool => Akut::tondatei($n) !== null;
        $e = Akut::einstellungen($cfg);
        $probe = Akut::probe($e);
        $alle = !array_filter($probe, static fn(string $n): bool => !$da($n));
        $o .= '<div data-tf-akut="' . $h(tf_basis()) . '/akut-ansage/"><p class="tf-akut-probe"><button type="button" class="secondary mit-icon" data-tf-akut-ton="' . $h(implode(' ', $probe)) . '"' . ($alle ? '' : ' disabled') . '>' . self::sym('abspielen')
            . 'Ablauf anhören</button> <span class="muted" data-tf-akut-meldung role="status">' . ($alle ? 'mit zwei Beispielzeiten' : 'Die Ansagen gibt es noch nicht. Sie entstehen, sobald eine Stimme eingerichtet ist.') . '</span></p>';
        $felder = '';
        foreach (Akut::alleTexte() as $n => [$titel, $vorgabe]) {
            $wert = Akut::text($e, $n);
            if ($n === 'akut_krank') $felder .= '<input type="hidden" name="krank_wahl" value="1">' . self::haken('krank', 'Nach der Buchung fragen, ob eine Krankschreibung gebraucht wird', Akut::fragtKrank($e),
                'Drückt der Anrufer die 1, steht der Wunsch am Termin und am Anliegen. Ohne Antwort geht der Anruf weiter. Bitte im Text nichts versprechen: Der Arzt entscheidet.')
                . (Akut::fragtKrank($e) && !$da($n) ? '<p class="muted">Diese Ansage gibt es noch nicht. Bis dahin bucht das Telefon ohne die Frage.</p>' : '');
            $felder .= '<div class="tf-ansage"><label for="a-' . $n . '">' . $h($titel) . '</label><div class="tf-akut-text"><textarea id="a-' . $n . '" name="text[' . $n . ']" rows="' . min(5, max(1, (int)ceil(mb_strlen($wert) / 34))) . '" maxlength="' . Akut::MAX_TEXT . '" placeholder="' . $h($vorgabe) . '">' . $h($wert) . '</textarea>'
                . '<button type="button" class="ib" data-tf-akut-ton="' . $n . '" title="Anhören" aria-label="' . $h('„' . $titel . '“ anhören') . '"' . ($da($n) ? '' : ' disabled') . '>' . self::sym('abspielen') . '</button></div>'
                . ($wert !== $vorgabe ? '<small class="muted">Leer = Vorgabe: „' . $h($vorgabe) . '“</small>' : '') . '</div>';
        }
        $o .= '<form method="post" class="tf-form tf-breit"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="akut-speichern">'
            . '<details class="how"><summary>Texte ändern</summary><p class="muted">Die Uhrzeiten spricht das Telefon selbst. Nach dem Speichern werden geänderte Ansagen neu gesprochen.</p>' . $felder . '<button class="primary" type="submit">Speichern</button></details></form></div>';
        $titel = $weitere ? 'Termine buchen' : 'Akuttermin buchen';
        return [$titel, $an ? ($gut ? 'freie Zeiten aus dem Kalender' : 'geht gerade nicht') : 'ausgeschaltet', self::karte('e-akut', $titel, $marke, $o)];
    }
}
