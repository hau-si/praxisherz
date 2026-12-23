<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Team → Bewerbungen (Recht „bewerbungen“). Übersicht (Entwurf C): Stellen als Kacheln (Bearbeiten unter Team → Homepage), darunter
 * die laufenden Bewerbungen mit Fortschritt. Einzelne Bewerbung (Entwurf B): Schritte oben, Unterlagen, nächster Schritt mit E-Mail aus
 * der Vorlage (vor dem Senden änderbar), Notizen und Bewertung, Verlauf.
 * Adressen: `?stelle=<id>` (Filter), `?b=<id>[&schritt=<art>]`, `?bneu=1`, `?fertig=1`, `?archiv=1`.
 */
final class BewerbungAnsicht {
    public static bool $mailBereit = false;
    public static string $praxis = '';

    private static function h(string $s): string { return pe_h($s); }
    public static function u(array $q = []): string { return Ansicht::u('/team', ['ansicht' => 'bewerbungen'] + $q); }
    private static function tag(int $t): string { return date('d.m.', $t); }

    public static function seite(array $get): string {
        Bewerbungen::aufraeumen();
        Bewerbungen::stellenMelden();
        if (($b = (int)($get['b'] ?? 0)) > 0 && ($bw = Bewerbungen::bewerbung($b))) return self::bewerbung($bw, is_string($get['schritt'] ?? null) ? $get['schritt'] : '', ($get['kontakt'] ?? '') === '1');
        if (($get['bneu'] ?? '') === '1') return self::neueBewerbung((int)($get['stelle'] ?? 0));
        return self::uebersicht($get);
    }

    // ---- Übersicht ---------------------------------------------------------------------------------------------------------

    private static function uebersicht(array $get): string {
        $archiv = ($get['archiv'] ?? '') === '1';
        $fertig = ($get['fertig'] ?? '') === '1';
        $filter = isset($get['stelle']) && preg_match('/^[0-9]{1,10}$/D', (string)$get['stelle']) ? (int)$get['stelle'] : null;
        $stellen = Bewerbungen::stellen($archiv);
        $o = '<section class="card"><div class="pe-plan-kopf"><h2>' . ($archiv ? 'Stellen im Archiv' : 'Stellen und Bewerbungen') . '</h2><span class="pe-fuell"></span>'
            . ($archiv ? '<a class="button secondary" href="' . self::h(self::u()) . '">Zurück</a>' : '<a class="button secondary" href="' . self::h(self::u(['archiv' => 1])) . '">Archiv</a>'
                . '<a class="ib haupt" href="' . self::h(HomepageAnsicht::u(['w' => 'neu'])) . '" title="Stelle ausschreiben" aria-label="Stelle ausschreiben">' . Ansicht::ico('plus') . '</a>') . '</div>';
        $o .= '<div class="pe-stellen">';
        foreach ($stellen as $s) {
            $an = $filter === $s['id'];
            $o .= '<div class="pe-stelle' . ($an ? ' an' : '') . '"><a class="pe-stelle-name" href="' . self::h(self::u($an ? [] : ['stelle' => $s['id']])) . '"' . ($an ? ' aria-current="true"' : '') . '><strong>' . self::h($s['titel']) . '</strong></a>'
                . '<small>' . self::h(Bewerbungen::UMFANG[$s['umfang']] . ($s['online'] && $s['online_seit'] ? ' · online seit ' . self::tag((int)$s['online_seit']) : '')) . '</small><span class="pe-stelle-marken">'
                . ($s['online'] ? '<span class="tag ok">auf der Homepage</span>' : '<span class="tag warn">nicht veröffentlicht</span>')
                . '<small>' . $s['laufend'] . ($s['laufend'] === 1 ? ' Bewerbung' : ' Bewerbungen') . '</small></span>'
                . '<a class="ib" href="' . self::h(HomepageAnsicht::u(['w' => 's' . $s['id']])) . '" title="Stelle bearbeiten" aria-label="Stelle „' . self::h($s['titel']) . '“ bearbeiten">' . Ansicht::ico('bearbeiten') . '</a></div>';
        }
        if (!$archiv) {
            $vl = [];
            foreach (Bewerbungen::VORLAGEN as $k => $v) $vl[] = '<a href="' . self::h(HomepageAnsicht::u(['w' => 'neu', 'vorlage' => $k])) . '">' . self::h(['mfa' => 'MFA', 'wba' => 'Weiterbildung', 'arzt' => 'Fachärztin/Facharzt', 'azubi' => 'Ausbildung', 'reinigung' => 'Reinigung'][$k]) . '</a>';
            $o .= '<div class="pe-stelle pe-stelle-vorlage"><span>Aus Vorlage:</span><span>' . implode(' · ', $vl) . '</span></div>';
        }
        $o .= '</div>';
        if (!$stellen && $archiv) $o .= '<p class="muted leerstand">Keine Stellen im Archiv.</p>';
        if ($archiv) return $o . '</section>';

        $liste = Bewerbungen::liste($filter, $fertig);
        $o .= '<div class="pe-plan-kopf"><nav class="vg-reiter" aria-label="Bewerbungen"><a class="vg-tab' . ($fertig ? '' : ' on') . '" href="' . self::h(self::u($filter ? ['stelle' => $filter] : [])) . '">Laufend</a>'
            . '<a class="vg-tab' . ($fertig ? ' on' : '') . '" href="' . self::h(self::u(['fertig' => 1] + ($filter ? ['stelle' => $filter] : []))) . '">Abgeschlossen</a>' . HomepageAnsicht::verdachtLink('bewerbungen') . '</nav><span class="pe-fuell"></span>'
            . '<a class="button secondary mit-icon" href="' . self::h(self::u(['bneu' => 1] + ($filter ? ['stelle' => $filter] : []))) . '" title="Eine Bewerbung eintragen, die per Post oder E-Mail kam">' . Ansicht::ico('plus') . 'Bewerbung eintragen</a></div>';
        if (!$liste) return $o . '<p class="muted leerstand">' . ($fertig ? 'Keine abgeschlossenen Bewerbungen.' : 'Noch keine Bewerbungen' . ($filter ? ' zu dieser Stelle' : '') . '.') . '</p></section>';
        $o .= '<div class="pe-breit"><table class="pe-tabelle pe-bwtab"><thead><tr><th>Name</th><th>Stelle</th><th>Eingang</th><th>Fortschritt</th><th>Nächster Schritt</th><th></th></tr></thead><tbody>';
        foreach ($liste as $b) {
            $o .= '<tr><td><a class="pe-bwname" href="' . self::h(self::u(['b' => $b['id']])) . '"><strong>' . self::h($b['name']) . '</strong></a>' . ($b['bewertung'] ? ' <span class="pe-sterne" title="' . $b['bewertung'] . ' von 5">' . str_repeat(Ansicht::ico('stern-voll'), $b['bewertung']) . '</span>' : '') . '<small class="pe-bwstelle">' . self::h($b['stelle_titel']) . '</small></td>'
                . '<td>' . self::h($b['stelle_titel']) . '</td><td>' . self::tag($b['eingang']) . ' ' . self::h(Bewerbungen::QUELLEN[$b['quelle']] ?? '') . '</td>'
                . '<td>' . self::fortschritt($b) . '</td><td>' . self::naechster($b) . '</td>'
                . '<td><a class="button secondary small" href="' . self::h(self::u(['b' => $b['id']])) . '">Öffnen</a></td></tr>';
        }
        return $o . '</tbody></table></div></section>';
    }

    /** Fünf Striche: erledigt grün, aktuell gelb, offen grau. */
    private static function fortschritt(array $b): string {
        $i = array_search($b['stand'], array_keys(Bewerbungen::SCHRITTE), true);
        $i = $b['stand'] === 'abgesagt' ? -1 : (int)$i;
        $o = '<span class="pe-fs" aria-label="' . self::h($b['stand'] === 'abgesagt' ? 'abgesagt' : 'Schritt ' . ($i + 1) . ' von 5: ' . Bewerbungen::SCHRITTE[$b['stand']]) . '">';
        foreach (array_keys(Bewerbungen::SCHRITTE) as $n => $_) $o .= '<i class="' . ($b['stand'] === 'abgesagt' ? 'ab' : ($n < $i || $b['stand'] === 'eingestellt' ? 'ok' : ($n === $i ? 'jetzt' : ''))) . '"></i>';
        return $o . '</span>';
    }

    private static function naechster(array $b): string {
        return match (true) {
            $b['stand'] === 'abgesagt' => 'abgesagt am ' . self::tag($b['abgesagt']),
            $b['stand'] === 'eingestellt' => 'eingestellt' . ($b['akte'] > 0 ? ' · <a href="' . self::h(Ansicht::u('/team', ['id' => $b['akte']])) . '">Akte</a>' : ''),
            $b['stand'] === 'eingang' && $b['bestaetigt'] === 0 => '<span class="tag warn">Eingang bestätigen</span>',
            $b['stand'] === 'eingang' => 'Zum Gespräch einladen',
            $b['stand'] === 'gespraech' => 'Gespräch' . ($b['termin'] !== '' ? ' ' . self::h(Bewerbungen::terminText($b['termin'])) : ''),
            $b['stand'] === 'probe' => 'Probearbeiten' . ($b['termin'] !== '' ? ' ' . self::h(Bewerbungen::terminText($b['termin'])) : ''),
            default => 'Antwort auf Angebot offen',
        };
    }

    // ---- Bewerbung von Hand ------------------------------------------------------------------------------------------------

    private static function neueBewerbung(int $stelle): string {
        $wahl = [0 => 'Initiativbewerbung'];
        foreach (Bewerbungen::stellen() as $s) $wahl[$s['id']] = $s['titel'];
        $quellen = Bewerbungen::QUELLEN;
        unset($quellen['homepage']);
        return '<section class="card"><h2>Bewerbung eintragen</h2><p class="muted">Für Bewerbungen per E-Mail, Post oder persönlich. Die Unterlagen legen Sie danach als PDF ab.</p>'
            . Ansicht::form('bewerbung-neu', [], 'pe-form', self::u()) . Ansicht::wahl('Stelle', 'stelle', $wahl, (string)$stelle)
            . '<div class="pe-zeile3">' . Ansicht::feld('Vorname', 'vorname', '', 'text', ' maxlength="60" required') . Ansicht::feld('Nachname', 'nachname', '', 'text', ' maxlength="60" required')
            . Ansicht::wahl('Eingegangen per', 'quelle', $quellen, 'email') . '</div>'
            . '<div class="pe-zeile3">' . Ansicht::feld('E-Mail', 'email', '', 'email', ' maxlength="254"') . Ansicht::feld('Telefon', 'telefon', '', 'tel', ' maxlength="40"') . '</div>'
            . '<label>Anschreiben oder Notiz<textarea name="nachricht" rows="4" maxlength="4000"></textarea></label>'
            . '<p class="actions"><button class="primary mit-icon">' . Ansicht::ico('plus') . 'Eintragen</button> <a class="button secondary" href="' . self::h(self::u()) . '">Abbrechen</a></p></form></section>';
    }

    // ---- Einzelne Bewerbung ------------------------------------------------------------------------------------------------

    private static function bewerbung(array $b, string $schritt, bool $kontakt = false): string {
        Bewerbungen::gesehen($b['id']);
        $hier = self::u(['b' => $b['id']]);
        $o = '<p><a href="' . self::h(self::u($b['stelle'] > 0 ? ['stelle' => $b['stelle']] : [])) . '">' . Ansicht::ico('zurueck') . ' Alle Bewerbungen</a></p>'
            . '<section class="card"><div class="pe-bw-kopf"><h2>' . self::h($b['name']) . '</h2><span class="tag">' . self::h($b['stelle_titel']) . '</span><span class="tag">'
            . self::h((Bewerbungen::QUELLEN[$b['quelle']] ?? '') . ', ' . date('d.m.Y', $b['eingang'])) . '</span></div>';
        // Schritte
        $o .= '<ol class="pe-schritte">';
        $i = (int)array_search($b['stand'], array_keys(Bewerbungen::SCHRITTE), true);
        foreach (array_keys(Bewerbungen::SCHRITTE) as $n => $k) {
            $kl = $b['stand'] === 'abgesagt' ? '' : ($n < $i || $b['stand'] === 'eingestellt' ? 'ok' : ($n === $i ? 'jetzt' : ''));
            $o .= '<li class="' . $kl . '">' . self::h(Bewerbungen::SCHRITTE[$k]) . ($n === $i && in_array($k, ['gespraech', 'probe'], true) && $b['termin'] !== '' ? ' ' . self::h(Bewerbungen::terminText($b['termin'])) : '') . '</li>';
        }
        $o .= '</ol>' . ($b['stand'] === 'abgesagt' ? '<p class="notice">Abgesagt am ' . date('d.m.Y', $b['abgesagt']) . '. Die Bewerbung wird ' . intdiv(Bewerbungen::LOESCHEN_TAGE, 30) . ' Monate nach der Absage gelöscht.</p>' : '');
        $o .= '<div class="pe-bw">';
        // Kontakt und Unterlagen
        $aendern = self::u(['b' => $b['id'], 'schritt' => $schritt, 'kontakt' => 1]) . '#bw-kontakt';
        $offen = $b['stand'] !== 'eingestellt';
        $o .= '<div class="card" id="bw-kontakt"><div class="pe-lehrtitel"><h3>Kontakt und Unterlagen</h3>' . ($offen ? '<a class="ib" href="' . self::h($aendern) . '" title="E-Mail und Telefon ändern" aria-label="E-Mail und Telefon ändern">' . Ansicht::ico('bearbeiten') . '</a>' : '') . '</div>';
        if ($kontakt && $offen) {
            $o .= Ansicht::form('bewerbung-kontakt', ['id' => $b['id'], 'schritt' => $schritt], 'pe-form', $aendern) . '<div class="pe-felder">' . Ansicht::feld('E-Mail', 'email', $b['email'], 'email', ' maxlength="254" autofocus') . Ansicht::feld('Telefon', 'telefon', $b['telefon'], 'tel', ' maxlength="40"') . '</div>'
                . '<p class="actions"><button class="primary">Speichern</button> <a class="button secondary" href="' . self::h($hier) . '">Abbrechen</a></p></form>';
        } else $o .= '<p>' . ($b['email'] !== '' ? '<a href="mailto:' . self::h($b['email']) . '">' . self::h($b['email']) . '</a>' : '<span class="muted">keine E-Mail</span>')
            . ($b['telefon'] !== '' ? ' · ' . self::h($b['telefon']) : '') . '</p>';
        $o .= ($b['nachricht'] !== '' ? '<blockquote class="pe-bw-text">' . nl2br(self::h($b['nachricht'])) . '</blockquote>' : '');
        if ($ang = Bewerbungen::angabenText($b['angaben'])) {
            $o .= '<dl class="pe-bw-angaben">';
            foreach ($ang as $t => $w) $o .= '<dt>' . self::h($t) . '</dt><dd>' . nl2br(self::h($w)) . '</dd>';
            $o .= '</dl>';
        }
        $dateien = Bewerbungen::dateien($b['id']);
        if ($dateien) {
            $o .= '<ul class="pe-lehrzeiten">';
            foreach ($dateien as $f) $o .= '<li><span><a href="' . self::h(pe_basis() . '/bewerbung-dokument/' . $f['id']) . '" target="_blank" rel="noopener">' . Ansicht::ico('pdf') . ' ' . self::h($f['titel']) . '</a></span>'
                . Ansicht::form('bewerbung-dok-loeschen', ['id' => $f['id'], 'b' => $b['id']], 'inline', $hier) . Ansicht::muell('Dokument löschen', 'Dokument löschen?') . '</form></li>';
            $o .= '</ul>';
        }
        if ($b['stand'] !== 'eingestellt') {
            $o .= '<div class="pe-ablage" data-hochladen="' . self::h(pe_basis() . '/hochladen?bewerbung=' . $b['id']) . '" data-weiter="' . self::h($hier) . '" tabindex="0" role="button">' . Ansicht::ico('pdf')
                . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB)</small><input type="file" accept="application/pdf,.pdf" multiple hidden><p class="pe-ablage-stand" role="status" hidden></p></div>';
        }
        $o .= '</div>';
        // Nächster Schritt
        $o .= '<div class="card" id="bw-schritt"><h3>Nächster Schritt</h3>' . self::schrittForm($b, $schritt, $hier) . '</div>';
        // Notizen
        $o .= '<div class="card"><h3>Notizen und Bewertung</h3>' . Ansicht::form('bewerbung-notiz', ['id' => $b['id']], 'pe-form', $hier)
            . '<fieldset class="pe-sternwahl"><legend>Bewertung</legend>';
        for ($n = 0; $n <= 5; $n++) $o .= '<label><input type="radio" name="bewertung" value="' . $n . '"' . ($b['bewertung'] === $n ? ' checked' : '') . '> ' . ($n === 0 ? 'keine' : str_repeat(Ansicht::ico('stern-voll'), $n)) . '</label>';
        $o .= '</fieldset><label>Notiz <small class="muted">(nur für das Recht „Bewerbungen“)</small><textarea name="notiz" rows="4" maxlength="4000">' . self::h($b['notiz']) . '</textarea></label>'
            . '<p class="actions"><button class="secondary mit-icon">' . Ansicht::ico('haken') . 'Speichern</button></p></form></div>';
        // Verlauf
        $o .= '<div class="card"><h3>Verlauf</h3><ul class="pe-verlauf">';
        foreach (Bewerbungen::verlaufListe($b['id']) as $v) $o .= '<li><span class="muted">' . date('d.m.Y H:i', $v['zeit']) . '</span> ' . self::h($v['text']) . ($v['name'] !== '' ? ' <small class="muted">(' . self::h($v['name']) . ')</small>' : '') . '</li>';
        $o .= '</ul><p class="actions">' . Ansicht::form('bewerbung-loeschen', ['id' => $b['id']], 'inline', self::u()) . Ansicht::muell('Bewerbung löschen', 'Bewerbung mit Unterlagen löschen?') . '</form></p></div>';
        return $o . '</div></section>';
    }

    /** Formular für den nächsten Schritt; vorgeschlagen ist der logisch nächste, andere über die Leiste darüber. */
    private static function schrittForm(array $b, string $schritt, string $hier): string {
        if ($b['stand'] === 'eingestellt') return '<p>Eingestellt. ' . ($b['akte'] > 0 ? '<a href="' . self::h(Ansicht::u('/team', ['id' => $b['akte']])) . '">Zur Personalakte</a>' : '') . '</p>';
        if ($b['stand'] === 'abgesagt') return '<p class="muted">Abgeschlossen.</p>';
        $vorschlag = match ($b['stand']) { 'eingang' => $b['bestaetigt'] === 0 ? 'eingang' : 'gespraech', 'gespraech' => 'probe', 'probe' => 'angebot', default => 'einstellen' };
        $wahl = in_array($schritt, ['eingang', 'gespraech', 'probe', 'angebot', 'einstellen', 'absage'], true) ? $schritt : $vorschlag;
        $namen = ['eingang' => 'Eingang bestätigen', 'gespraech' => 'Zum Gespräch einladen', 'probe' => 'Zum Probearbeiten einladen', 'angebot' => 'Angebot machen', 'einstellen' => 'Einstellen', 'absage' => 'Absagen'];
        $o = '<nav class="vg-reiter" aria-label="Schritt wählen">';
        foreach ($namen as $k => $t) $o .= '<a class="vg-tab' . ($k === $wahl ? ' on' : '') . '" href="' . self::h($hier . '&schritt=' . $k) . '#bw-schritt">' . $t . '</a>';
        $o .= '</nav>';
        if ($wahl === 'einstellen') {
            return $o . Ansicht::form('bewerbung-einstellen', ['id' => $b['id']], 'pe-form', $hier)
                . '<p>Legt eine Personalakte mit Name, Kontakt und Art der Stelle an. Die Unterlagen wandern in die Akte (Zeugnisse und Abschlüsse).</p>'
                . Ansicht::feld('Eintritt', 'eintritt', Bewerbungen::eintrittVorschlag($b['angaben']), 'date') . '<p class="actions"><button class="primary mit-icon">' . Ansicht::ico('team') . 'Einstellen und Akte anlegen</button></p></form>';
        }
        [$betreff, $text] = Bewerbungen::mail($wahl, $b, self::$praxis, $b['termin']);
        $mailMoeglich = self::$mailBereit && $b['email'] !== '';
        $o .= Ansicht::form('bewerbung-schritt', ['id' => $b['id'], 'ziel' => $wahl], 'pe-form', $hier)
            . (in_array($wahl, ['gespraech', 'probe'], true) ? Ansicht::feld('Termin', 'termin', $b['termin'], 'datetime-local', ' required') : '')
            . '<label class="pe-haken"><input type="checkbox" name="mail" value="1"' . ($mailMoeglich ? ' checked' : ' disabled') . '> E-Mail an die Bewerberin bzw. den Bewerber</label>'
            . (!$mailMoeglich ? '<p class="muted">' . ($b['email'] === '' ? 'Für diese Bewerbung ist keine E-Mail-Adresse eingetragen. <a href="' . self::h(self::u(['b' => $b['id'], 'schritt' => $wahl, 'kontakt' => 1])) . '#bw-kontakt">E-Mail-Adresse eintragen</a>.' : 'Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).') . ' Der Text lässt sich kopieren.</p>' : '')
            . HomepageAnsicht::vorlagenWahl('mail:' . $wahl, static fn(array $v): array => array_combine(['betreff', 'text'], Bewerbungen::mail($wahl, $b, self::$praxis, $b['termin'], [$v['betreff'], $v['text']])))
            . Ansicht::feld('Betreff', 'betreff', $betreff, 'text', ' maxlength="150"') . '<label>Text<textarea name="text" rows="8" maxlength="6000">' . self::h($text) . '</textarea></label>'
            . '<p class="actions"><button class="' . ($wahl === 'absage' ? 'secondary rot' : 'primary') . ' mit-icon"' . ($wahl === 'absage' ? ' data-frage="Wirklich absagen?"' : '') . '>' . Ansicht::ico($wahl === 'absage' ? 'schliessen' : 'haken') . $namen[$wahl] . '</button></p></form>';
        return $o;
    }
}
