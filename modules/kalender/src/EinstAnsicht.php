<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Einstellungen: Terminarten mit Zeiten und Dauer, Anlässe, Aufbewahrung. */
final class EinstAnsicht extends Ansicht {
    private const SYMBOLE = ['kalender', 'thermometer', 'uhr', 'telefon', 'herz', 'puls', 'spritze', 'schutz', 'labor', 'lunge', 'reise', 'kind', 'schmerz', 'pflaster', 'waage', 'notiz'];
    private const ANLASS_SYMBOLE = ['notiz', 'thermometer', 'lunge', 'magen', 'schmerz', 'tropfen', 'puls', 'pflaster', 'tablette', 'spritze', 'virus', 'kind', 'info'];

    /** $wahl = Kennung der gezeigten Terminart, „neu“ = neue anlegen */
    public static function seite(\PraxisherzModul $k, string $wahl): string {
        $arten = Terminarten::liste(false);
        $art = null;
        foreach ($arten as $a) if ($a['kennung'] === $wahl) $art = $a;
        if ($wahl !== 'neu') $art ??= $arten[0] ?? null;
        $o = '<div data-einst><details class="fold" id="zeiten" data-symbol="kalender" open><summary><h2>Terminzeiten</h2></summary>';
        if (($t = Terminarten::t2medHinweis()) !== '') $o .= TagAnsicht::t2med($t);
        $o .= '<div class="vg-chips kal-arten">';
        foreach ($arten as $a) $o .= '<a class="vg-chip' . ($art && $a['kennung'] === $art['kennung'] ? ' on" aria-current="true' : '') . '" href="' . self::a('/einstellungen?art=' . $a['kennung']) . '#zeiten">' . self::ico((string)$a['symbol']) . self::h((string)$a['name']) . ((int)$a['aktiv'] ? '' : ' (aus)') . '</a>';
        $o .= '<a class="vg-chip' . ($art ? '' : ' on" aria-current="true') . '" href="' . self::a('/einstellungen?art=neu') . '#zeiten">' . self::ico('plus') . 'Neue Terminart</a></div>' . ($art ? self::art($k, $art) : self::neu()) . SperrAnsicht::liste() . '</details>';
        return $o . self::online($k) . self::anlaesse($arten) . self::woerter()
            . '<details class="fold" id="verzoegerung" data-symbol="uhr"><summary><h2>Wir liegen zurück</h2></summary>' . self::schalter('verzug', Verzug::an(), 'Knopf „Wir liegen zurück“', 'Steht an der Tagesliste von heute. Der Verzug ist für alle zu sehen. Wer noch kommt, bekommt auf Knopfdruck eine SMS, nie von selbst; wer keine bekommen kann, steht zum Anrufen da.',
                self::wortlaut($text = Nachricht::verzugText($k, 30), mb_strlen($text))) . '</details>'
            . '<details class="fold" id="aufbewahrung" data-symbol="archiv"><summary><h2>Aufbewahrung</h2></summary><p>Vergangene Termine werden mit Patient, Anlass und Verlauf von selbst gelöscht. In der Akte in T2med steht davon nichts.</p>'
            . self::form('aufbewahrung', [], '<label>Löschen nach Tagen<input type="number" name="tage" min="1" max="' . Pflege::TAGE_MAX . '" value="' . Pflege::tage() . '"></label><button>Speichern</button>', 'kal-schmal') . '</details></div>';
    }

    private static function art(\PraxisherzModul $k, array $a): string {
        $art = (string)$a['kennung'];
        $z = '<h3>Zeiten je Wochentag</h3><p class="muted">Uhrzeiten wie „8-9“ oder „10-11, 15-16:30“. Leer = an diesem Tag keine Termine.</p><div class="kal-wotage">';
        foreach (Terminarten::zeiten($art) as $tag => $zeit) $z .= '<label><span>' . Zeit::TAGE[$tag] . '</span><input name="zeit[' . $tag . ']" value="' . self::h(Zeit::zeitraeumeText($zeit)) . '" placeholder="keine Termine" autocomplete="off"></label>';
        $z .= '<label><span>Höchstens je Zeitraum</span><input name="hoechstens" inputmode="numeric" maxlength="3" value="' . Terminarten::hoechstens($art) . '" placeholder="so viele wie passen"></label></div><button class="primary">Zeiten speichern</button>';
        $aus = Terminarten::ausserhalb(Oeffnung::paket($k), $art);
        $n = 0;
        foreach (Terminarten::zeiten($art) as $zeit) foreach ($zeit as [$von, $bis]) if ($bis - $von >= (int)$a['dauer']) $n += intdiv($bis - $von - (int)$a['dauer'], max(5, (int)$a['takt'])) + 1;
        return ($aus ? '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>Außerhalb der Sprechzeiten: ' . self::h(implode(', ', $aus)) . '. Das ist erlaubt, bitte nur prüfen.</div></div>' : '')
            . '<div class="form-zwei kal-einst">' . self::form('zeiten-speichern', ['art' => $art], $z, 'box') . self::form('art-speichern', ['art' => $art], '<h3>' . self::h((string)$a['name']) . '</h3><p class="muted">' . ($n ? 'Zurzeit ' . self::n($n, 'Termin', 'Termine') . ' in der Woche möglich.' : 'Noch keine Zeiten eingetragen.') . '</p>'
                . self::felder($a) . self::luft($a) . '<label>Vergeben<select name="aktiv"><option value="1"' . ((int)$a['aktiv'] ? ' selected' : '') . '>ja, wird vergeben</option><option value=""' . ((int)$a['aktiv'] ? '' : ' selected') . '>nein, ausgeschaltet</option></select></label><button class="secondary">Speichern</button>', 'box') . '</div>'
            . '<p class="muted">Urlaub, Feiertage und geschlossene Stunden aus Praxis → Öffnungszeiten gelten von selbst. Schon vergebene Termine behalten Uhrzeit und Länge.</p>';
    }

    /** „Luft lassen“: Schalter mit Zahl, darunter gleich, welche Zeiten das wären. */
    private static function luft(array $a): string {
        $an = (int)$a['luft'];
        $raeume = [];
        foreach (Terminarten::zeiten((string)$a['kennung']) as $zeiten) foreach ($zeiten as [$von, $bis]) $raeume["$von-$bis"] = [$von, $bis];
        $texte = '';
        for ($n = Terminarten::LUFT_MIN; $n <= Terminarten::LUFT_MAX; $n++) {
            $satz = [];
            foreach (array_slice($raeume, 0, 4) as [$von, $bis]) {
                $l = Frei::luftZeiten(['luft' => $n] + $a, $von, $bis);
                $satz[] = Zeit::uhr($von) . '–' . Zeit::uhr($bis) . ' Uhr: ' . self::n($l['zahl'], 'Zeit', 'Zeiten') . ', ' . ($l['luft'] ? count($l['luft']) . ' davon Luft (' . implode(', ', $l['luft']) . ')' : 'keine Luft, dafür ist der Zeitraum zu kurz') . '.';
            }
            $texte .= '<span data-kal-luft-text="' . $n . '"' . ($n === ($an ?: 5) ? '' : ' hidden') . '>' . implode('<br>', $satz) . '</span>';
        }
        return '<div class="kal-luft" id="luft"><label class="check"><input type="checkbox" name="luft_an" value="1"' . ($an ? ' checked' : '') . '> Luft lassen</label><div class="kal-luft-innen"><label class="kal-luft-zahl">Nach je <input type="number" name="luft" min="' . Terminarten::LUFT_MIN . '" max="' . Terminarten::LUFT_MAX . '" value="' . ($an ?: 5) . '" aria-label="Zahl der Termine" data-kal-luft> Terminen eine Zeit frei lassen</label>'
            . ($raeume ? '<p>' . $texte . '</p>' : '') . '<p class="muted">Diese Zeiten schlägt der Kalender nie vor, und sie gehen nie online. Sie können sie jederzeit selbst vergeben.</p></div></div>';
    }

    private static function felder(array $a): string {
        $sym = '';
        foreach (array_unique([(string)$a['symbol'], ...self::SYMBOLE]) as $s) $sym .= '<label title="' . $s . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $a['symbol'] ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
        $farben = '';
        for ($i = 1; $i <= 20; $i++) $farben .= '<label class="pf-' . $i . '"><input type="radio" name="farbe" value="' . $i . '"' . ($i === (int)$a['farbe'] ? ' checked' : '') . ' aria-label="Farbe ' . $i . '"></label>';
        return '<label>Name<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required></label><label>Dauer in Minuten<input type="number" name="dauer" min="' . Terminarten::DAUER_MIN . '" max="' . Terminarten::DAUER_MAX . '" step="5" value="' . (int)$a['dauer'] . '" required></label>'
            . '<label>Hinweis in der SMS <small class="muted">freiwillig, ohne den Grund des Termins</small><input name="hinweis" maxlength="120" value="' . self::h((string)$a['hinweis']) . '"></label>'
            . '<details class="kal-aussehen"><summary>Farbe und Symbol</summary><div class="kal-farben" role="group" aria-label="Farbe">' . $farben . '</div><div class="kal-symbole" role="group" aria-label="Symbol">' . $sym . '</div></details>';
    }

    private static function neu(): string {
        return self::form('art-speichern', ['art' => ''], '<h3>Neue Terminart</h3><p class="muted">Die Zeiten tragen Sie im nächsten Schritt ein.</p>' . self::felder(['name' => '', 'dauer' => 15, 'hinweis' => '', 'farbe' => 2, 'symbol' => 'kalender']) . '<button class="primary">Anlegen</button>', 'kal-schmal kal-einst');
    }

    // ---- Online buchen ----------------------------------------------------------------------------------------------

    private static function gesetzt(?array $h): string { return $h ? '<small class="muted">Bestätigt am ' . Zeit::datum(Zeit::tagVon($h['zeit'])) . substr(Zeit::tagVon($h['zeit']), 0, 4) . ', ' . Zeit::uhrVon($h['zeit']) . ' von ' . self::h($h['name']) . '</small>' : ''; }

    private static function online(\PraxisherzModul $k): string {
        $a = Terminarten::eine(Online::art());
        if (!$a) return '';
        $art = (string)$a['kennung']; $an = (int)$a['online'] === 1;
        $o = '<details class="fold" id="online" data-symbol="bildschirm" open><summary><h2>Online buchen</h2></summary>' . TagAnsicht::online($k)
            . '<p>Patienten buchen ' . self::h((string)$a['name']) . 'e selbst auf Ihrer Homepage. Bestätigt wird per SMS, mit Link zum Absagen. Andere Terminarten kommen später.</p>';
        $h = Online::halt();
        $weg = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND ende > ?", [Zeit::jetzt()]);
        if ($weg && ($h || in_array(Online::zustand($k)['art'], ['gelb', 'rot'], true))) $o .= '<div class="kal-hinweis" role="note">' . self::ico('uhr') . '<div>' . self::n($weg, 'Zeit gehört', 'Zeiten gehören') . ' noch der Homepage. Sobald sie antwortet, kommen sie von selbst zurück. Antwortet sie lange nicht, können Sie sie zurücknehmen. Kommt danach doch noch eine Buchung an, steht sie unter „Bitte klären“.</div>'
            . self::form('online-zuruecknehmen', [], '<button class="secondary small" data-frage="Zeiten zurücknehmen?">Zeiten zurücknehmen</button>', 'inline') . '</div>';
        if (!$an && ($grund = Online::geht($k, $art)) !== '') return $o . '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>' . self::h($grund) . '</div></div>' . self::absagelink($k) . '</details>';
        $tage = '<option value="0"' . ((int)$a['vorlauf_tage'] === 0 ? ' selected' : '') . '>heute und am nächsten Termintag</option>';
        for ($i = 1; $i <= Online::TAGE_MAX; $i++) $tage .= '<option value="' . $i . '"' . ((int)$a['vorlauf_tage'] === $i ? ' selected' : '') . '>' . ($i === 1 ? 'heute und morgen' : 'heute und die nächsten ' . $i . ' Tage') . '</option>';
        $b = Online::beispiel($a, Oeffnung::paket($k));
        $chips = $satz = '';
        foreach (Online::ANTEILE as $n => $text) {
            $da = (int)$a['homepage_anteil'] === $n;
            $chips .= self::chip('radio', 'homepage_anteil', (string)$n, $text, $da, ' data-kal-anteil');
            if ($b) $satz .= '<span data-kal-anteil-text="' . $n . '"' . ($da ? '' : ' hidden') . '>' . Zeit::nah($b['tag']) . ' ' . $b['zahl'] . ' Zeiten: <strong>' . $b['online'][$n] . ' online, ' . ($b['zahl'] - $b['online'][$n] - $b['luft']) . ' sofort für Sie' . ($b['luft'] ? ', ' . $b['luft'] . ' Luft' : '') . '.</strong></span>';
        }
        $neu = Online::unbestaetigt($art);
        $haken = Online::haken($art);
        $zeiten = implode(', ', array_filter(array_map(static fn(string $t, array $z): string => $z ? ucfirst($t) . ' ' . Zeit::zeitraeumeText($z) : '', array_keys(Terminarten::zeiten($art)), Terminarten::zeiten($art))));
        $w = Online::woerterHaken();
        return $o . self::form('online-speichern', ['art' => $art], '<div class="form-zwei"><label>Buchbar<select name="vorlauf_tage">' . $tage . '</select></label><label>Spätestens so viele Minuten vorher<input type="number" name="vorlauf_min" min="5" max="240" value="' . (int)$a['vorlauf_min'] . '" required></label></div>'
            . '<h3>Wie viele Zeiten gehen online?</h3><div class="vg-chips" role="group" aria-label="Anteil">' . $chips . '</div>' . ($satz !== '' ? '<p class="kal-anteil">' . $satz . '</p>' : '')
            . '<h3 id="freigabe">Zeiten für den nächsten Termintag gehen online</h3>' . self::freigabe($a)
            . '<h3>Bitte bestätigen</h3><label class="check"><input type="checkbox" name="gesperrt" value="1"' . ($haken && $neu === '' ? ' checked' : '') . '><span>Diese Zeiten sind in T2med gesperrt: <strong>' . self::h($zeiten) . '</strong>. Sonst gibt es Termine doppelt.' . self::gesetzt($haken) . '</span></label>'
            . ($an && $neu !== '' ? '<p class="error">Noch nicht online, bitte bestätigen: ' . self::h($neu) . '</p>' : '')
            . '<label class="check"><input type="checkbox" name="woerter" value="1"' . ($w ? ' checked' : '') . '><span>Die <a href="#woerter">Notfall- und Krisenwörter</a> sind ärztlich geprüft.' . self::gesetzt($w) . '</span></label>'
            . '<div class="row-buttons"><button class="primary" name="online" value="1">' . ($an ? 'Speichern' : 'Online-Buchung einschalten') . '</button>' . ($an ? '<button class="secondary" name="online" value="0">Ausschalten</button>' : '') . '</div>', 'kal-online-form') . self::absagelink($k) . '</details>';
    }

    /** Schalter an oder aus mit einem Klick, daneben, was er tut. $dazu = fertiges HTML darunter */
    private static function schalter(string $was, bool $an, string $titel, string $text, string $dazu = ''): string {
        return '<div class="kal-schalter" id="' . $was . '"><div><h3>' . $titel . '</h3><p>' . $text . '</p></div>' . self::form('schalter', ['was' => $was, 'an' => $an ? 0 : 1], '<button class="schalter' . ($an ? ' an' : '') . '" title="' . ($an ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . $titel . ($an ? ' ausschalten' : ' einschalten') . '"></button>', 'kal-schaltform') . $dazu . '</div>';
    }

    /** So lautet die SMS, mit Zahl der Zeichen */
    private static function wortlaut(string $text, int $zeichen): string { return '<blockquote class="kal-wortlaut">' . self::h($text) . '<small class="muted">' . ($zeichen > Nachricht::EINE ? 'Das sind zwei SMS' : 'Passt in eine SMS') . ' (' . $zeichen . ' Zeichen).</small></blockquote>'; }

    /** Link zum Absagen auch in der SMS zu Terminen, die das Team vergibt; geht auch ohne Online-Buchung. */
    private static function absagelink(\PraxisherzModul $k): string {
        if (!Online::ordnerDa()) return '';                                                              // dass das Modul Homepage fehlt, steht schon da
        $an = Absagelink::an(); $fehlt = Absagelink::fehlt($k);
        $dazu = '';
        if ($an && $fehlt !== '') $dazu = '<div class="kal-hinweis" role="note">' . self::ico('info') . '<div>Zurzeit geht die SMS ohne Link hinaus. ' . self::h($fehlt) . '</div></div>';
        elseif ($an) {
            $a = Terminarten::liste()[0] ?? null;
            $text = Nachricht::text($k, ['tag' => $tag = Zeit::plus(Zeit::heute(), 1), 'uhr' => '10:30', 'hinweis' => (string)($a['hinweis'] ?? ''), 'art_name' => (string)($a['name'] ?? ''), 'patient' => ['nachname' => 'Mustermann', 'vorname' => 'Max']], 'neu', true);
            $dazu = self::wortlaut($text, mb_strlen($text));
        }
        return self::schalter('absagelink', $an, 'Link zum Absagen auch in Ihrer SMS', 'Die SMS zu Terminen, die Sie selbst vergeben oder verlegen, enthält dann den Link „Absagen“. Sagt der Patient dort ab, ist die Zeit sofort wieder frei. Das geht auch, wenn die Online-Buchung aus ist.', $dazu);
    }

    private static function freigabe(array $a): string {
        $o = '<div class="kal-freigabe" role="radiogroup" aria-labelledby="freigabe">';
        foreach (Online::FREIGABE as $wie => [$text, $uhr]) {
            $an = $a['freigabe'] === $wie;
            $o .= '<div><label class="check"><input type="radio" name="freigabe" value="' . $wie . '"' . ($an ? ' checked' : '') . '> ' . $text . '</label>'
                . ($uhr === null ? '' : '<input type="time" name="freigabe_' . $wie . '" step="300" required value="' . Zeit::uhr($an ? (int)$a['freigabe_uhr'] : $uhr) . '" aria-label="' . $text . '"> Uhr') . '</div>';
        }
        return $o . '</div><p class="muted">Neue Zeiten kommen damit immer zur selben Uhrzeit auf die Homepage, auch vor einem Wochenende oder Feiertag am Kalendertag davor. Was heute noch frei ist, bleibt online.' . ((int)$a['vorlauf_tage'] > 1 && $a['freigabe'] !== 'sofort' ? ' Weiter als bis zum nächsten Tag kann dann niemand online buchen.' : '') . '</p>';
    }

    /** Notfall- und Krisenwörter: ergänzen frei, entfernen mit Rückfrage. */
    private static function woerter(): string {
        $o = '<details class="fold" id="woerter" data-symbol="warnung"><summary><h2>Notfall- und Krisenwörter</h2></summary><p>Tippt ein Patient online eines dieser Wörter, steht sofort groß die 112 da, bei einer seelischen Krise auch die Telefonseelsorge. Bitte ärztlich prüfen.</p><div class="form-zwei">';
        foreach (Woerter::LISTEN as $was => $name) {
            $l = Woerter::liste($was);
            $o .= '<div class="kal-woerter"><h3>' . $name . '</h3><ul>';
            foreach ($l['woerter'] as $w) $o .= '<li>' . self::h((string)$w) . self::form('woerter-entfernen', ['liste' => $was, 'wort' => (string)$w], '<button class="ib rot" title="Entfernen" aria-label="' . self::h((string)$w) . ' entfernen" data-loeschen="Wirklich entfernen?">' . self::ico('schliessen') . '</button>', 'inline') . '</li>';
            $o .= '</ul>' . self::form('woerter-ergaenzen', ['liste' => $was], '<input name="woerter" maxlength="400" required autocomplete="off" placeholder="Wort oder mehrere mit Komma" aria-label="Wörter ergänzen"><button class="secondary">Ergänzen</button>', 'kal-wort-neu')
                . '<p class="muted">' . ($l['name'] !== '' ? 'Zuletzt geändert am ' . Zeit::datum(Zeit::tagVon((int)$l['zeit'])) . ', ' . Zeit::uhrVon((int)$l['zeit']) . ' von ' . self::h((string)$l['name']) : 'Wie mitgeliefert.') . '</p></div>';
        }
        return $o . '</div><p class="muted">Mehrere Wörter wie „schwanger und blutung“ zählen nur zusammen. Kleine Tippfehler erkennt die Seite von selbst.</p></details>';
    }

    /** @param list<array<string,mixed>> $arten */
    private static function anlaesse(array $arten): string {
        $wahl = static function (?string $da) use ($arten): string {
            if (count($arten) < 2 && $da === null) return '';
            $o = '<select name="terminart" aria-label="Gilt für"><option value="">alle Terminarten</option>';
            foreach ($arten as $a) $o .= '<option value="' . $a['kennung'] . '"' . ($a['kennung'] === $da ? ' selected' : '') . '>' . self::h((string)$a['name']) . '</option>';
            return $o . '</select>';
        };
        $symbol = static function (string $da): string {
            $o = '<span class="kal-symbole klein" role="group" aria-label="Symbol">';
            foreach (array_unique([$da, ...self::ANLASS_SYMBOLE]) as $s) $o .= '<label title="' . self::h($s) . '"><input type="radio" name="symbol" value="' . self::h($s) . '"' . ($s === $da ? ' checked' : '') . ' aria-label="' . self::h($s) . '">' . self::ico($s) . '</label>';
            return $o . '</span>';
        };
        $woerter = Woerter::anlaesse();
        $o = '<details class="fold" id="anlaesse" data-symbol="liste"><summary><h2>Anlässe</h2></summary><p>Gründe zum Antippen beim Vergeben. Sie stehen nie in der SMS. Online sucht der Patient sie über den Namen oder die Schlagwörter.</p><ul class="kal-anlaesse">';
        foreach (Terminarten::anliegen('', false) as $a) {
            $id = (int)$a['id'];
            $werte = ['id' => $id, 'name' => (string)$a['name'], 'symbol' => (string)$a['symbol'], 'terminart' => (string)$a['terminart'], 'pos' => (int)$a['pos']];
            $o .= '<li>' . self::ico((string)$a['symbol']) . '<details class="kal-anlass"><summary>' . self::h((string)$a['name']) . '</summary>' . self::form('anlass-speichern', ['id' => $id, 'aktiv' => (int)$a['aktiv']], '<input name="name" value="' . self::h((string)$a['name']) . '" maxlength="60" required aria-label="Anlass">' . $wahl($a['terminart'] === null ? null : (string)$a['terminart'])
                . '<label>Reihenfolge<input type="number" name="pos" min="0" max="999" value="' . (int)$a['pos'] . '"></label><label class="kal-schlagwoerter">Schlagwörter <small class="muted">wie Patienten es nennen, mit Komma</small><textarea name="woerter" rows="2" maxlength="2000">' . self::h(implode(', ', $woerter[$id] ?? [])) . '</textarea></label>' . $symbol((string)$a['symbol']) . '<button>Speichern</button>') . '</details>'
                . self::form('anlass-speichern', $werte + ['aktiv' => (int)$a['aktiv'] ? 0 : 1], '<button class="schalter' . ((int)$a['aktiv'] ? ' an' : '') . '" title="' . ((int)$a['aktiv'] ? 'Ausschalten' : 'Einschalten') . '" aria-label="' . self::h((string)$a['name']) . ((int)$a['aktiv'] ? ' ausschalten' : ' einschalten') . '"></button>')
                . self::form('anlass-loeschen', ['id' => $id], '<button class="ib rot" title="Anlass löschen" aria-label="Anlass löschen" data-loeschen="Anlass löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</li>';
        }
        return $o . '</ul>' . self::form('anlass-speichern', ['id' => 0, 'pos' => 99], '<h3>Neuer Anlass</h3><input name="name" maxlength="60" required aria-label="Neuer Anlass">' . (count($arten) > 1 ? $wahl('') : '') . $symbol('notiz') . '<button>Hinzufügen</button>', 'kal-anlass-neu') . '</details>';
    }
}
