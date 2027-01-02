<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Seite „Ausgang“ (Faxe senden): gleicher Aufbau wie der Posteingang – links die Liste (Entwürfe, unterwegs, Fehler | Gesendet | Verzeichnis),
 * in der Mitte das Dokument, rechts Empfänger, Stand und Versuche. Dazu der Bereich „Fax“ der Einstellungen.
 */
final class FaxAnsicht {
    public const BEREICHE = ['offen' => 'Offen', 'gesendet' => 'Gesendet', 'buch' => 'Verzeichnis'];
    /** Feste Nummern im zentralen Verzeichnis der Basis: dort werden die Empfänger gepflegt. */
    public const ZENTRAL = '/verwaltung/patienten';
    public const MELDUNGEN = ['fax-entwurf' => 'Als Entwurf im Ausgang abgelegt. Jetzt Empfänger wählen.', 'fax-gesendet' => 'Das Fax ist unterwegs.', 'fax-mehrere' => 'Die Faxe sind unterwegs.',
        'fax-erneut' => 'Das Fax wird erneut gesendet.', 'fax-abbruch' => 'Das Fax wird abgebrochen.', 'fax-weg' => 'Gelöscht.', 'fax-zurueck' => 'Das Fax liegt wieder bei den Entwürfen.',
        'kim-gesendet' => 'Per KIM gesendet: an das Clientmodul übergeben.', 'kim-gesendet-buch' => 'Per KIM gesendet. Der Empfänger steht in der nächsten Minute im Verzeichnis.', 'kim-gespeichert-buch' => 'Gespeichert. Der Empfänger steht in der nächsten Minute im Verzeichnis.', 'fax-hochgeladen' => 'Hochgeladen. Jetzt Empfänger wählen.',
        'pp-entwurf' => 'Im Ausgang abgelegt. Jetzt E-Mail und Passwortweg prüfen.', 'pp-gesendet' => 'Die E-Mail ist unterwegs; das Passwort folgt per SMS bzw. ist das Geburtsdatum.',
        'pp-nochmal' => 'Wieder ein Entwurf. Beim Senden gibt es ein neues Passwort.',
        'pp-einwilligung-zurueck' => 'Zurückgenommen: Es wurde nichts verschickt.', 'pp-senden-zurueck' => 'Zurückgenommen: Es wurde nichts verschickt. Der Entwurf ist wieder da.',
        'pp-einwilligung' => 'Angefordert. Das Modul Fragebogen schickt dem Patienten in der nächsten Minute den Fragebogen „Versand und Einwilligung“ (per E-Mail, sonst per SMS). Stimmt er zu, geht das Dokument danach von selbst hinaus.', 'pp-nicht-von-selbst' => 'Das Dokument geht nicht mehr von selbst hinaus. Der Fragebogen bleibt beim Patienten.'];
    public const STAND = ['kim' => 'Wird gesendet', 'mail' => 'E-Mail wird verschickt', 'sms' => 'Passwort per SMS unterwegs', 'queued' => 'Wartet auf die Leitung', 'preparing' => 'Wird vorbereitet', 'calling' => 'Wählt', 'sending' => 'Sendet', 'retry' => 'Wartet auf den nächsten Versuch', 'abbruch' => 'Wird abgebrochen'];

    private static function u(array $q = []): string { return Ansicht::u('/ausgang', $q); }
    private static function grund(string $g): string { return Faxen::GRUND[$g] ?? ($g !== '' ? $g : 'unbekannt'); }

    private static function zeile(array $f, bool $aktiv, string $ziel): string {
        $farbe = ['entwurf' => 'gelb', 'wartet' => 'blau', 'fehler' => 'rot', 'gesendet' => 'gruen', 'abgebrochen' => 'grau'][$f['status']] ?? 'grau';
        // Eine ruhige graue Zeile; ein Schild trägt nur, was nicht geklappt hat
        $n = count(Faxen::versuche($f));
        $wann = (int)($f['fertig'] ?: ($f['auftrag_zeit'] ?: $f['erstellt']));
        $info = [['mail' => 'E-Mail', 'kim' => 'KIM'][$f['weg']] ?? 'Fax', match ($f['status']) { 'entwurf' => Patientenpost::wartet($f) !== null ? 'Wartet auf Einwilligung' : 'Entwurf', 'wartet' => self::STAND[$f['stand']] ?? 'Unterwegs', default => '' }, Ansicht::kurz($wann),
            $n > 1 || ($n === 1 && $f['status'] === 'wartet' && $f['stand'] === 'retry') ? $n . ($n === 1 ? ' Versuch' : ' Versuche') : '', Kim::nurText($f) ? (($pdf = count(KimAnhang::liste('fax', (int)$f['id']))) > 0 ? $pdf . ' PDF' : 'Nur Text') : (int)$f['seiten'] . ((int)$f['seiten'] === 1 ? ' Seite' : ' Seiten')];
        $marke = ['fehler' => '<span class="tag err">' . self::kimGrund($f) . '</span>', 'abgebrochen' => '<span class="tag">Abgebrochen</span>'][$f['status']] ?? (Patientenpost::warteFehler($f) !== '' ? '<span class="tag err">Bitte ansehen</span>' : '');
        return '<a class="vg-zeile dk-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . dk_h($ziel) . '"' . ($aktiv ? ' aria-current="true"' : '') . '><strong>'
            . dk_h($f['name'] !== '' ? $f['name'] : ($f['weg'] === 'mail' ? 'Noch kein Patient' : 'Noch kein Empfänger')) . '</strong><span class="dk-ztext">' . dk_h($f['titel']) . '</span><small>' . dk_h(Ansicht::infozeile($info)) . '</small>'
            . ($marke !== '' ? '<span class="vg-marken">' . $marke . '</span>' : '') . '</a>';
    }

    public static function ausgang(string $meldung, array $q, \PraxisherzModul $k): string {
        $bereich = isset(self::BEREICHE[(string)($q['bereich'] ?? '')]) ? (string)$q['bereich'] : 'offen';
        $suche = is_string($q['q'] ?? null) ? mb_substr(trim($q['q']), 0, 80) : '';
        $z = Faxen::zahlen();
        $z['fertig'] += KimAustausch::ausTelefonZahl();
        $kopf = Dokumente::zahlen(Ansicht::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(Ansicht::$login)), 'fax_fehler' => $z['fehler']];
        $param = fn(array $mehr) => array_filter(['bereich' => $bereich !== 'offen' ? $bereich : '', 'q' => $suche] + $mehr, fn($x) => $x !== '' && $x !== 0);
        $o = '<main class="modul dk">' . Ansicht::kopfzeile('/ausgang', $kopf) . $meldung;
        $vor = $o;                      // danach der Patient des gewählten Eintrags (steht erst mit der Liste fest)
        $o = Ansicht::ausgangReiter(false);
        if (!Faxen::bereit()) $o .= '<p class="error">Zum Faxen fehlt das Modul Telefon. Entwürfe können Sie schon vorbereiten. ' . $k->ziel('modul', 'telefon', 'Telefon installieren') . '</p>';
        $o .= '<div class="dk-raster dk-nur" data-dk-stand="' . dk_h(Faxen::stand()) . '" data-dk-standurl="' . dk_h(Ansicht::u('/ausgang/stand')) . '">';
        $o .= '<aside class="vg-spalte"><div class="vg-kopf"><h2>Ausgang</h2><span class="vg-kopf-knoepfe">';
        if ($bereich === 'buch') $o .= '<a class="ib haupt" href="' . dk_h(self::ZENTRAL . '?art=fest&neu=1') . '" title="Eintrag hinzufügen" aria-label="Eintrag hinzufügen">' . Ansicht::ico('plus') . '</a>';
        else $o .= '<label class="ib haupt" title="Dokument zum Faxen hochladen (PDF oder Bild)" aria-label="Dokument zum Faxen hochladen">' . Ansicht::ico('plus')
            . '<input type="file" class="dk-datei" accept="application/pdf,image/png,image/jpeg" multiple data-dk-hochladen="' . dk_h(Ansicht::u('/ausgang/hochladen')) . '" data-dk-danach="fax-hochgeladen"></label>';
        // Erst mit eingerichtetem KIM-Postfach: Praxen ohne KIM sehen den Knopf nicht
        $wahl = $bereich === 'buch' ? ['k' => (int)($q['k'] ?? 0)] : ['id' => Ansicht::auto($q) ? 0 : (int)($q['id'] ?? 0)];
        $o .= Ansicht::aktualisieren(self::u($param($wahl))) . '</span></div>'
            . ($bereich !== 'buch' && Kim::postfach() ? '<p class="dk-kimneuknopf"><a class="button secondary mit-icon" href="' . dk_h(self::u(['kim' => 'neu'])) . '" title="Neue Nachricht an eine Praxis, Klinik oder Einrichtung, auch mit PDF-Dateien">' . Ansicht::ico('schloss') . 'KIM-Nachricht</a></p>' : '') . '<nav class="vg-reiter" aria-label="Bereich">';
        foreach (self::BEREICHE as $b => $text) $o .= '<a class="vg-tab' . ($b === $bereich ? ' on' : '') . '" href="' . dk_h(self::u(['bereich' => $b === 'offen' ? '' : $b])) . '">' . $text
            . '<span class="n">' . (int)$z[['offen' => 'offen', 'gesendet' => 'fertig', 'buch' => 'buch'][$b]] . '</span></a>';
        $o .= '</nav><form method="get" action="' . dk_h(self::u()) . '" role="search">' . ($bereich !== 'offen' ? '<input type="hidden" name="bereich" value="' . dk_h($bereich) . '">' : '')
            . '<input type="search" name="q" value="' . dk_h($suche) . '" placeholder="' . ($bereich === 'buch' ? 'Name oder Nummer suchen' : 'Name oder Titel suchen') . '" title="' . ($bereich === 'buch' ? 'Sucht nach Name, Gruppe und Nummer' : 'Sucht nach Empfänger, Titel und Nummer') . '" aria-label="' . ($bereich === 'buch' ? 'Verzeichnis durchsuchen' : 'Ausgang durchsuchen') . '"></form>'
            . '<p class="dk-hochstand" data-dk-hochstand hidden></p><div class="vg-liste">';

        if ($bereich === 'buch') return $vor . (!empty($q['k']) ? str_replace('class="dk-raster dk-nur"', 'class="dk-raster dk-mit"', $o) : $o) . self::buch($q, $suche, $param);

        $liste = Faxen::liste($bereich, $suche);
        $schreiben = ($q['kim'] ?? '') === 'neu' && Kim::postfach();
        // Neue KIM-Nachrichten aus einem Anliegen im Telefon: nur Empfänger, Betreff und Stand, der Text steht dort
        $telefon = $bereich === 'gesendet' ? KimAustausch::ausTelefon($suche) : [];
        $kn = $bereich === 'gesendet' && is_string($q['kn'] ?? null) && ctype_digit($q['kn']) ? (KimAustausch::ausTelefon('', (int)$q['kn'])[0] ?? null) : null;
        $id = $schreiben || $kn ? 0 : Ansicht::ausWahl($q, $liste);
        $f = $id > 0 ? Faxen::eins($id) : null;
        if ($schreiben) $o = str_replace('class="dk-raster dk-nur"', 'class="dk-raster dk-mit"', str_replace(' data-dk-stand=', ' data-dk-ruhe=', $o));      // die Liste lädt nie neu, solange jemand schreibt
        if ($kn || ($f !== null && !Ansicht::auto($q))) $o = str_replace('class="dk-raster dk-nur"', 'class="dk-raster dk-mit"', $o);
        if ($f === null && $liste && !$schreiben && !$kn) $f = $liste[0];
        Ansicht::$zurueck = self::u($param(['id' => $f ? (int)$f['id'] : 0]));
        $zeilen = [];
        foreach ($liste as $zeile) $zeilen[] = [(int)$zeile['fertig'], self::zeile($zeile, $f !== null && (int)$zeile['id'] === (int)$f['id'], self::u($param(['id' => (int)$zeile['id']])))];
        foreach ($telefon as $x) $zeilen[] = [(int)$x['zeit'], self::telefonZeile($x, $kn !== null && (int)$x['id'] === (int)$kn['id'], self::u($param(['kn' => (int)$x['id']])))];
        if ($telefon) usort($zeilen, static fn(array $x, array $y): int => $y[0] <=> $x[0]);
        $o .= implode('', array_column($zeilen, 1));
        if (!$liste && !$telefon) $o .= '<p class="leerstand">' . Ansicht::ico($suche !== '' ? 'suche' : 'fax') . ($suche !== '' ? 'Nichts gefunden.' : ($bereich === 'gesendet' ? 'Noch nichts gesendet.' : 'Nichts zu senden.')) . '</p>';
        $o .= '</div></aside>';
        if ($kn) return $vor . $o . '<div class="dk-arbeit">' . Ansicht::zurListe(self::u($param([]))) . self::telefonNachricht($kn) . '</div></div></main>';
        if ($schreiben) return $vor . $o . '<div class="dk-arbeit">' . Ansicht::zurListe(self::u($param([]))) . self::kimNeu(is_string($q['an'] ?? null) ? $q['an'] : '', $k) . '</div></div></main>';
        if ($f !== null && Kim::nurText($f)) return $vor . $o . '<div class="dk-arbeit">' . Ansicht::zurListe(self::u($param([]))) . self::kimNachricht($f, $k) . '</div></div></main>';
        $o = $vor . ($f === null ? Ansicht::leereKarte('Nichts gewählt', $liste ? 'Links einen Eintrag wählen.' : '') : '<div class="pk-platz dk-pk">' . PatientenpostAnsicht::oben($f) . '</div>') . $o;
        if ($f === null) {
            $drucker = implode(', ', array_map(fn($d) => '„' . $d['name'] . '“', Faxen::drucker()));
            return $o . '<section class="card dk-leer dk-arbeit"><h2>Dokument senden</h2><p class="muted">So kommt ein Dokument hierher: am PC auf den Faxdrucker ' . dk_h($drucker) . ' bzw. für Patienten auf „' . Patientenpost::DRUCKER . '“ drucken, '
                . 'mit dem „+“ über der Liste hochladen, in den Netzwerkordner „Fax-Ausgang“ bzw. „Patienten-Ausgang“ legen oder im Posteingang am Dokument unter „Mehr“ → „In den Ausgang legen“ bzw. „An den Patienten schicken“ wählen. '
                . 'Der Weg (Fax oder E-Mail an Patienten) folgt dem Drucker bzw. Ordner und lässt sich je Entwurf umschalten.</p></section></div></main>';
        }
        return $o . '<div class="dk-arbeit">' . Ansicht::zurListe(self::u($param([]))) . '<div class="dk-flaeche dk-ausgang">' . self::dokument($f) . self::rechts($f, $k) . '</div></div></div></main>';
    }

    /** Stand einer KIM-Nachricht aus dem Telefon: [Farbe, Text, Schild]. @return array{string,string,string} */
    private static function telefonStand(array $a): array {
        return match ((string)$a['stand']) { 'wartet', 'sendet' => ['blau', 'Wird gesendet', ''], 'fehler' => ['rot', '', 'Nicht gesendet'], 'zurueck' => ['rot', '', 'Nicht zugestellt'], 'ungeklaert' => ['rot', '', 'Ausgang ungeklärt'], default => ['gruen', '', ''] };
    }

    private static function telefonZeile(array $a, bool $aktiv, string $ziel): string {
        [$farbe, $text, $schild] = self::telefonStand($a);
        return '<a class="vg-zeile dk-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . dk_h($ziel) . '"' . ($aktiv ? ' aria-current="true"' : '') . '><strong>' . dk_h($a['name'] !== '' ? $a['name'] : $a['an']) . '</strong><span class="dk-ztext">' . dk_h($a['betreff']) . '</span><small>'
            . dk_h(Ansicht::infozeile(['KIM', 'aus dem Telefon', $text, Ansicht::kurz((int)$a['zeit'])])) . '</small>' . ($schild !== '' ? '<span class="vg-marken"><span class="tag err">' . $schild . '</span></span>' : '') . '</a>';
    }

    private static function telefonNachricht(array $a): string {
        [, $text, $schild] = self::telefonStand($a);
        return '<div class="dk-kimneu"><section class="card"><h2>' . dk_h($a['betreff']) . '</h2><p class="muted">KIM-Nachricht aus einem Anliegen im Telefon · ' . dk_h(Ansicht::zeit((int)$a['zeit'])) . ($a['wer'] !== '' ? ' · ' . dk_h($a['wer']) : '') . '</p>'
            . '<dl class="dk-dl"><dt>Empfänger</dt><dd>' . dk_h($a['name'] !== '' ? $a['name'] : '–') . '</dd><dt>KIM-Adresse</dt><dd>' . dk_h($a['an']) . '</dd></dl>'
            . ($schild !== '' ? '<div class="dk-dringend" role="alert"><strong>' . Ansicht::ico('warnung') . $schild . '</strong><p>' . dk_h((string)$a['grund']) . '</p></div>' : '<p>' . ($text !== '' ? $text . '.' : 'An das KIM-Clientmodul übergeben.') . '</p>')
            . '<p class="dk-klein">Text und Anhänge stehen am Anliegen im Telefon, dort lässt sich die Nachricht auch noch einmal senden.</p></section></div>';
    }

    private static function dokument(array $f): string {
        $id = (int)$f['id'];
        $pdf = Faxen::pfad($f);
        $o = '<section class="card dk-dok"><header class="dk-dokkopf"><div><h2>' . dk_h($f['titel']) . '</h2><p class="muted">' . dk_h(Faxen::QUELLEN[$f['quelle']] ?? '') . ($f['quelle'] === 'drucker' && $f['herkunft'] !== '' ? ' (' . dk_h($f['herkunft']) . ')' : '')
            . ' · ' . dk_h(Ansicht::zeit((int)$f['erstellt'])) . ($f['von'] !== '' ? ' · ' . dk_h($f['von']) : '') . ' · ' . (int)$f['seiten'] . ((int)$f['seiten'] === 1 ? ' Seite' : ' Seiten') . ' · ' . dk_h(Ansicht::groesse((int)$f['groesse'])) . '</p></div>';
        if (is_file($pdf)) $o .= '<a class="ib" href="' . dk_h(Ansicht::u('/ausgang/datei/' . $id)) . '" title="Als PDF herunterladen" aria-label="Als PDF herunterladen">' . Ansicht::ico('herunter') . '</a>';
        $o .= '</header>';
        if (!is_file($pdf)) return $o . '<p class="leerstand">' . Ansicht::ico('dokument') . 'Das Dokument ist nicht mehr gespeichert.</p></section>';
        $v = substr(sha1(filemtime($pdf) . '|' . filesize($pdf)), 0, 8);
        $o .= '<div class="dk-seiten">';
        for ($s = 1; $s <= max(1, min(60, (int)$f['seiten'])); $s++) $o .= '<figure class="dk-seite"><img src="' . dk_h(Ansicht::u('/ausgang/seite/' . $id . '/' . $s . '.png', ['v' => $v])) . '" alt="Seite ' . $s . '" loading="lazy"><figcaption><span>Seite ' . $s . '</span></figcaption></figure>';
        return $o . '</div></section>';
    }

    /** $vor: nur vorgewählt (Heim des Patienten) – der nächste Klick auf einen Empfänger ersetzt die Zeile, statt einen zweiten hinzuzufügen. */
    private static function empfZeile(int $i, string $name = '', string $nummer = '', bool $vor = false): string {
        return '<div class="dk-zwei dk-empf" data-fx-empf' . ($vor ? ' data-fx-vor' : '') . '><label class="dk-feld"><span>' . ($i === 0 ? 'Empfänger' : 'Empfänger ' . ($i + 1)) . '</span><input name="empf[' . $i . '][name]" value="' . dk_h($name) . '" maxlength="80" list="fx-buch" autocomplete="off" placeholder="Name"' . ($i === 0 ? ' autofocus' : '') . '></label>'
            . '<label class="dk-feld"><span>Faxnummer</span><input name="empf[' . $i . '][nummer]" value="' . dk_h($nummer) . '" maxlength="40" inputmode="tel" autocomplete="off" placeholder="030 1234567"></label></div>';
    }

    private static function versuche(array $f): string {
        $v = Faxen::versuche($f);
        if (!$v) return '';
        $o = '<table class="dk-versuche"><thead><tr><th>Nr.</th><th>Uhrzeit</th><th>Ergebnis</th><th>Einstellung</th></tr></thead><tbody>';
        foreach ($v as $x) {
            $zeit = strtotime((string)$x['zeit']) ?: 0;
            $o .= '<tr><td>' . (int)$x['nr'] . '</td><td>' . dk_h($zeit ? date('H:i', $zeit) : '–') . '</td><td>' . dk_h(self::grund((string)$x['grund'])) . ($x['faxerror'] !== '' && $x['grund'] !== 'OK' ? '<small>' . dk_h((string)$x['faxerror']) . '</small>' : '') . '</td>'
                . '<td>' . ($x['rate'] ? (int)$x['rate'] . ' bit/s' . ($x['ecm'] === 'no' ? ', ohne Fehlerkorrektur' : '') : '–') . '</td></tr>';
        }
        return $o . '</tbody></table>';
    }

    /** Umschalter Fax | E-Mail an Patienten über der rechten Spalte: der gewählte Weg grün mit Haken, der andere ein normaler Knopf. */
    private static function umschalter(array $f): string {
        $o = '<div class="dk-weg" role="group" aria-label="Weg">';
        $wege = ['fax' => ['fax', 'Per Fax', 'Als Fax senden'], 'mail' => ['mail', 'Per E-Mail', 'Als E-Mail an den Patienten senden']];
        if ($f['weg'] === 'kim' || Kim::bereit()) $wege['kim'] = ['schloss', 'Per KIM', 'Verschlüsselt per KIM an eine Praxis, Klinik oder Einrichtung senden'];
        foreach ($wege as $weg => [$ico, $text, $titel]) {
            $o .= $f['weg'] === $weg
                ? '<span class="dk-weg-an" aria-current="true">' . Ansicht::ico('haken') . dk_h($text) . '</span>'
                : Ansicht::form('pp-weg', (int)$f['id'], '<input type="hidden" name="weg" value="' . $weg . '"><button title="' . dk_h($titel) . '">' . Ansicht::ico($ico) . dk_h($text) . '</button>', 'dk-weg-form');
        }
        return $o . '</div>';
    }

    /** Symbol eines Empfängers, mit Stockwerk (UG, EG, 1–9) als kleine runde Marke; hat der Bereich ein eigenes Symbol, gilt dieses ('' = keins). */
    public static function kontaktSymbol(array $c): string {
        $z = (string)($c['zeichen'] ?? $c['bereich_symbol'] ?? '');
        $stock = in_array($z, ['UG', 'EG', '1', '2', '3', '4', '5', '6', '7', '8', '9'], true);
        $s = $z !== '' && !$stock ? $z : (string)($c['symbol'] ?? '');
        return ($s !== '' && isset(Faxen::SYMBOLE[$s]) ? '<span class="dk-ksym" title="' . dk_h(Faxen::SYMBOLE[$s]) . '">' . Ansicht::ico($s) . '</span>' : '') . ($stock ? '<span class="vz-ziffer" title="Stockwerk ' . $z . '">' . $z . '</span>' : '');
    }

    private static function rechts(array $f, \PraxisherzModul $k): string {
        $id = (int)$f['id'];
        $status = (string)$f['status'];
        $o = '<aside class="dk-rechts">' . ($status === 'entwurf' ? self::umschalter($f) : '');
        if ($f['weg'] === 'mail') return $o . PatientenpostAnsicht::rechts($f, $k) . self::verlaufKarte($f) . '</aside>';
        if ($f['weg'] === 'kim') return $o . self::kim($f, $k) . self::verlaufKarte($f) . '</aside>';
        if ($status === 'entwurf') {
            $buch = '';
            $kontakte = Faxen::kontakte();
            $symbolZu = array_column($kontakte, null, 'nummer');
            foreach ($kontakte as $c) $buch .= '<option value="' . dk_h($c['name']) . '" data-nummer="' . dk_h(Faxen::anzeige($c['nummer'])) . '">' . dk_h(Faxen::anzeige($c['nummer'])) . '</option>';
            // Heim des Patienten: vorgewählt, solange am Entwurf noch kein anderer Empfänger steht; erst beim Anzeigen bestimmt, wechselt also mit dem Patienten
            $heim = Faxen::heim(Patientenpost::patient($f));
            $vor = $heim && $heim['nummer'] !== '' && $f['nummer'] === '' && $f['name'] === '';
            $chips = '';
            $schon = [];
            if ($heim && $heim['nummer'] !== '') {
                $schon[$heim['nummer']] = true;
                $chips .= '<button type="button" class="vg-chip" data-fx-wahl data-name="' . dk_h($heim['name']) . '" data-nummer="' . dk_h(Faxen::anzeige($heim['nummer'])) . '" title="' . dk_h(Faxen::anzeige($heim['nummer'])) . '">'
                    . self::kontaktSymbol(['symbol' => 'pflegeheim']) . dk_h($heim['name']) . ' (Heim des Patienten)</button>';
            }
            foreach ([...array_filter($kontakte, fn($c) => (int)$c['favorit'] === 1), ...Faxen::zuletzt()] as $c) {
                if (isset($schon[$c['nummer']]) || count($schon) >= 10) continue;
                $schon[$c['nummer']] = true;
                $chips .= '<button type="button" class="vg-chip" data-fx-wahl data-name="' . dk_h($c['name']) . '" data-nummer="' . dk_h(Faxen::anzeige($c['nummer'])) . '" title="' . dk_h(Faxen::anzeige($c['nummer'])) . '">'
                    . self::kontaktSymbol($symbolZu[$c['nummer']] ?? []) . dk_h($c['name']) . '</button>';
            }
            $weitere = '';
            for ($i = 1; $i < Faxen::MAX_EMPFAENGER; $i++) $weitere .= self::empfZeile($i);
            $andere = '';
            foreach (Faxen::liste('offen') as $x) {
                if ($x['status'] !== 'entwurf' || (int)$x['id'] === $id || Kim::nurText($x)) continue;
                $andere .= '<label class="dk-haken"><input type="checkbox" name="anhang[]" value="' . (int)$x['id'] . '"> ' . dk_h($x['titel']) . ' <small class="dk-klein">' . (int)$x['seiten'] . ' S., ' . dk_h(Ansicht::kurz((int)$x['erstellt'])) . '</small></label>';
            }
            $o .= '<section class="card dk-karte"><h3>Senden an</h3>' . Ansicht::form('fax-senden', $id, '<datalist id="fx-buch">' . $buch . '</datalist>'
                . ($chips !== '' ? '<div class="vg-chips dk-fxchips" aria-label="Favoriten und zuletzt gewählt">' . $chips . '</div>' : '')
                . ($heim && $heim['nummer'] === '' ? AntwortAnsicht::heimOhneFax($heim) : '') . ($heim ? '<input type="hidden" name="fuer" value="' . Faxen::markeEntwurf($f) . '">' : '')
                . ($vor ? self::empfZeile(0, $heim['name'], Faxen::anzeige($heim['nummer']), true) : self::empfZeile(0, (string)$f['name'], Faxen::anzeige((string)$f['nummer'])))
                . '<details class="dk-auf"><summary>' . Ansicht::ico('plus') . 'Weitere Empfänger (jeder bekommt ein eigenes Fax)</summary>' . $weitere . '</details>'
                . ($andere !== '' ? '<details class="dk-auf"><summary>' . Ansicht::ico('dokument') . 'Weitere Entwürfe anhängen</summary><p class="dk-klein">Angehakte Entwürfe werden hinten angefügt und als ein Fax gesendet.</p>' . $andere . '</details>' : '')
                . '<label class="dk-haken"><input type="checkbox" name="merken" value="1"> Neue Empfänger ins Verzeichnis aufnehmen</label>'
                . '<button class="button primary mit-icon"' . (Faxen::bereit() ? '' : ' disabled') . '>' . Ansicht::ico('senden') . 'Fax senden</button>', 'dk-faxform')
                . '<div class="dk-reihe">' . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Entwurf löschen" aria-label="Entwurf löschen" data-loeschen="Entwurf löschen?">' . Ansicht::ico('loeschen') . '</button>')
                . '<span class="dk-klein">' . Faxen::entwurfSatz() . '</span></div></section>';
        } else {
            $o .= '<!--stand--><section class="card dk-karte"><h3>Empfänger</h3><dl class="dk-dl"><dt>Name</dt><dd>' . dk_h($f['name']) . '</dd><dt>Faxnummer</dt><dd>' . dk_h(Faxen::anzeige((string)$f['nummer'])) . '</dd></dl></section>';
        }
        if ($status === 'wartet') {
            $text = self::STAND[$f['stand']] ?? 'Unterwegs';
            if ($f['stand'] === 'retry' && (int)$f['naechster'] > 0) $text .= ' (' . date('H:i', (int)$f['naechster']) . ' Uhr)';
            $o .= '<div class="dk-vorlage" role="status"><strong>' . dk_h($text) . '</strong><p class="dk-klein">Auftrag seit ' . dk_h(Ansicht::zeit((int)$f['auftrag_zeit'])) . '. Die Seite aktualisiert sich von selbst.</p></div>'
                . '<section class="card dk-karte"><h3>Versuche</h3>' . (self::versuche($f) ?: '<p class="muted">Noch kein Versuch.</p>')
                . ($f['stand'] !== 'abbruch' ? Ansicht::form('fax-abbrechen', $id, '<button class="button secondary" data-frage="Fax abbrechen?">Abbrechen</button>') : '') . '</section>';
        }
        if (in_array($status, ['gesendet', 'fehler', 'abgebrochen'], true)) {
            $da = is_file(Faxen::pfad($f));
            $knoepfe = '';
            if ($da && !Faxen::akteOffen($f)) $knoepfe .= Ansicht::form('fax-erneut', $id, '<button class="button ' . ($status === 'gesendet' ? 'secondary' : 'primary') . ' mit-icon"' . (Faxen::bereit() ? '' : ' disabled') . ($status === 'gesendet' ? ' data-frage="Noch einmal senden?"' : '') . '>' . Ansicht::ico('senden') . 'Erneut senden</button>');
            if ($da && $status !== 'gesendet') $knoepfe .= Ansicht::form('fax-entwurf-zurueck', $id, '<button class="button secondary mit-icon" title="Zurück zu den Entwürfen, um die Nummer zu ändern">' . Ansicht::ico('bearbeiten') . 'Empfänger ändern</button>');
            $n = count(Faxen::versuche($f));
            if ($status === 'gesendet') $kasten = '<div class="dk-vidiert"><strong>' . Ansicht::ico('haken') . 'Gesendet</strong><p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig'])) . ((int)$f['gesendet_seiten'] > 0 ? ' · ' . (int)$f['gesendet_seiten'] . ((int)$f['gesendet_seiten'] === 1 ? ' Seite' : ' Seiten') . ' übertragen' : '') . '</p></div>';
            elseif ($status === 'fehler') $kasten = '<div class="dk-dringend" role="alert"><strong>' . Ansicht::ico('warnung') . 'Das Fax kam nicht an</strong><p>' . dk_h(ucfirst(self::grund((string)$f['grund']))) . ($n > 1 ? ' (nach ' . $n . ' Versuchen)' : '') . ' · ' . dk_h(Ansicht::zeit((int)$f['fertig'])) . '</p><div class="dk-knopfzeile">' . $knoepfe . '</div></div>';
            else $kasten = '<div class="dk-vorlage"><strong>Abgebrochen</strong><p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig'])) . '</p><div class="dk-knopfzeile">' . $knoepfe . '</div></div>';
            $o = str_replace('<!--stand-->', $kasten, $o) . '<div class="dk-reihe dk-ohnestrich">' . ($status === 'gesendet' ? $knoepfe : '');
            if (is_file(Faxen::berichtPfad($f))) $o .= '<a class="button secondary mit-icon" href="' . dk_h(Ansicht::u('/ausgang/bericht/' . $id)) . '">' . Ansicht::ico('pdf') . ($status === 'gesendet' ? 'Sendebericht' : 'Fehlerbericht') . '</a>';
            if (Faxen::akteOffen($f)) $o .= '<a class="button secondary mit-icon" href="' . dk_h(Ansicht::u('/', ['id' => (int)$f['dokument']])) . '" title="Die angekommene Antwort gehört noch in die Akte. Erst danach lässt sich das Fax löschen.">' . Ansicht::ico('ordner') . 'Zum Dokument (noch nicht in der Akte)</a></div>';
            else $o .= Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Fax löschen" aria-label="Fax löschen" data-loeschen="Fax und Bericht löschen?">' . Ansicht::ico('loeschen') . '</button>') . '</div>';
            $o .= '<details class="dk-fold"><summary><h3>Technische Einzelheiten</h3><span class="dk-foldinfo">' . $n . ($n === 1 ? ' Versuch' : ' Versuche') . '</span></summary>' . (self::versuche($f) ?: '<p class="muted">Kein Versuch aufgezeichnet.</p>')
                . ($status === 'fehler' && $f['fehlertext'] !== '' ? '<p class="dk-klein">Meldung der Gegenstelle: ' . dk_h((string)$f['fehlertext']) . '</p>' : '') . '</details>';
        }
        return str_replace('<!--stand-->', '', $o) . self::verlaufKarte($f) . '</aside>';
    }

    /** Weg „Per KIM“ am Dokument: Empfänger, Betreff und Text, Senden über das KIM-Clientmodul; danach Stand und Fehler. */
    private static function kim(array $f, \PraxisherzModul $k): string {
        $id = (int)$f['id'];
        $d = Kim::daten($f);
        $loeschen = static fn(string $was): string => Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="' . $was . ' löschen" aria-label="' . $was . ' löschen" data-loeschen="' . $was . ' löschen?">' . Ansicht::ico('loeschen') . '</button>');
        if ($f['status'] === 'entwurf') return (Kim::nurText($f) ? '<section>' : '<section class="card dk-karte"><h3>Senden an</h3>') . self::kimFormular('kim-senden', $f, $d, $k)
            . '<div class="dk-reihe">' . $loeschen('Entwurf') . '<span class="dk-klein">' . Faxen::entwurfSatz() . '</span></div></section>' . self::kimFehlt();
        $o = (Kim::nurText($f) ? '<section>' : '<section class="card dk-karte">') . '<h3>Empfänger</h3><dl class="dk-dl"><dt>Name</dt><dd>' . dk_h($d['name'] !== '' ? $d['name'] : '–') . '</dd><dt>KIM-Adresse</dt><dd>' . dk_h($d['an']) . '</dd></dl></section>';
        if ($mit = KimAnhang::liste('fax', $id)) $o .= '<p class="dk-klein">Anhang: ' . dk_h(implode(', ', array_column($mit, 'name'))) . '</p>';
        if ($f['status'] === 'wartet') return $o . '<div class="dk-vorlage" role="status"><strong>Wird gesendet</strong><p class="dk-klein">Die Seite aktualisiert sich von selbst.</p></div>';
        if ($f['status'] === 'gesendet') return $o . '<div class="dk-vidiert"><strong>' . Ansicht::ico('haken') . 'An das KIM-Clientmodul übergeben</strong><p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig']))
            . '. Kommt sie als unzustellbar zurück, steht dieser Eintrag wieder rot unter „Offen“.</p></div><div class="dk-reihe">' . $loeschen('Eintrag') . '</div>';
        $unklar = $f['grund'] === 'KIMUNKLAR';
        return $o . '<div class="dk-dringend" role="alert"><strong>' . Ansicht::ico('warnung') . self::kimGrund($f) . '</strong>' . ($f['fehlertext'] !== '' ? '<p>' . dk_h((string)$f['fehlertext']) . '</p>' : '')
            . '<p class="dk-klein">' . ($f['grund'] === 'KIMZURUECK' ? 'Gesendet ' . dk_h(Ansicht::zeit((int)$f['auftrag_zeit'])) . ', zurückgekommen ' : '') . dk_h(Ansicht::zeit((int)$f['fertig'])) . '</p></div><div class="dk-reihe">'
            . (Kim::nurText($f) || is_file(Faxen::pfad($f)) ? Ansicht::form('kim-nochmal', $id, '<button class="button primary mit-icon"' . ($unklar ? ' data-frage="Beim Empfänger nachgefragt? Sonst kommt die Nachricht vielleicht doppelt an."' : '') . '>' . Ansicht::ico('bearbeiten') . 'Ändern und erneut senden</button>') : '')
            . $loeschen('Eintrag') . '</div>';
    }

    private static function kimGrund(array $f): string { return ['KIMZURUECK' => 'Nicht zugestellt', 'KIMUNKLAR' => 'Ausgang ungeklärt'][$f['grund']] ?? 'Nicht gesendet'; }

    /** Hinweis mit Weg dorthin, solange am KIM-Postfach die Angaben zum Senden fehlen. */
    private static function kimFehlt(): string {
        return Kim::bereit() ? '' : '<p class="error dk-kasten">' . Ansicht::fehlt('Zum Senden per KIM fehlen noch zwei Angaben (SMTP-Port und Mailserver für den Versand).',
            Post::basisLink('kim', (string)(current(array_filter(Post::alle(), fn($f) => $f['art'] === 'kim'))['id'] ?? '')), 'Jetzt eintragen') . '</p>';
    }

    /** Empfänger aus dem Verzeichnis oder von Hand (dann auf Wunsch ins Verzeichnis), Betreff und Text. $f = null: neue Nachricht. */
    private static function kimFormular(string $aktion, ?array $f, array $d, \PraxisherzModul $k): string {
        $praxis = (string)($k->praxis()['name'] ?? '');
        $nurText = $f === null || Kim::nurText($f);
        $buch = Kim::empfaenger();
        $gross = !$nurText && is_file(Faxen::pfad($f)) && (int)filesize(Faxen::pfad($f)) > Kim::PDF_MAX;
        $bekannt = in_array($d['an'], array_column($buch, 'kim'), true);
        $signatur = $f === null ? trim($k->signatur()) : '';
        $text = $d['text'] !== '' ? $d['text'] : ($nurText ? ($signatur !== '' ? "\n\n" . $signatur : '') : Kim::vorgabeText($praxis));
        return Ansicht::form($aktion, (int)($f['id'] ?? 0), ($f === null ? '<input type="hidden" name="schluessel" value="' . Faxen::neuerSchluessel() . '">' : '') . self::kimEmpfaenger(array_keys(array_column($buch, 'name'), $d['name'], true) === array_keys(array_column($buch, 'kim'), $d['an'], true) && $d['name'] !== '' || ($d['name'] !== '' && !$bekannt) ? $d['name'] : $d['an'], 'kim-buch', $d['an'], $f === null && $d['an'] === '')
            . ($bekannt ? '' : '<details class="dk-auf"><summary>' . Ansicht::ico('plus') . 'Neue KIM-Adresse ins Verzeichnis aufnehmen</summary><label class="dk-feld"><span>Name der Praxis oder Einrichtung</span><input name="buchname" maxlength="80" autocomplete="off" value="' . dk_h($d['name']) . '"></label>'
                . '<p class="dk-klein">Steht danach bei den festen Nummern und lässt sich hier mit dem Namen wählen. Leer = nicht aufnehmen.</p></details>')
            . Ansicht::feld('Betreff', 'betreff', $d['betreff'] !== '' ? $d['betreff'] : Kim::vorgabeBetreff($praxis, $nurText), 'maxlength="120"')
            . '<label class="dk-feld"><span>Text</span><textarea name="text" rows="' . ($nurText ? 14 : 5) . '" maxlength="' . ($nurText ? Kim::NACHRICHT_MAX . '" required' : Kim::TEXT_MAX . '"') . '>' . "\n" . dk_h($text) . '</textarea></label>'
            . AntwortFeld::anhaenge($f !== null ? KimAnhang::liste('fax', (int)$f['id']) : [], $nurText ? null : ['name' => 'Dokument.pdf', 'groesse' => (int)@filesize(Faxen::pfad($f)), 'feld' => ''])
            . ($gross ? '<p class="error">Das Dokument ist für KIM zu groß (höchstens 10 MB).</p>' : '')
            . '<p class="dk-klein">Das KIM-Clientmodul signiert und verschlüsselt die Nachricht; lesen kann sie nur der Empfänger.</p>'
            . '<div class="dk-reihe"><button class="button primary mit-icon"' . ($gross || !Kim::bereit() ? ' disabled' : '') . ' data-frage="Per KIM senden?">' . Ansicht::ico('senden') . 'Per KIM senden</button>'
            . '<button class="button secondary" name="nur" value="speichern" formnovalidate>Nur speichern</button></div>', 'dk-faxform', 'data-nicht-merken');
    }

    /**
     * Feld „Empfänger“ für KIM: Name aus dem Verzeichnis oder eine Adresse. Findet sich nichts, bietet schreiben.js die Suche im KIM-Verzeichnis an. $adresse = was
     * gerade gewählt ist, $liste = Kennung der Auswahlliste auf der Seite.
     */
    public static function kimEmpfaenger(string $wert, string $liste, string $adresse = '', bool $vorn = false): string {
        $o = '';
        foreach (Kim::empfaenger() as $e) $o .= '<option value="' . dk_h($e['name']) . '">' . dk_h($e['kim']) . '</option>';
        return '<datalist id="' . $liste . '">' . $o . '</datalist><div data-dk-kimempf><label class="dk-feld"><span>Empfänger oder KIM-Adresse</span><input name="an" list="' . $liste . '" maxlength="160" required spellcheck="false" autocomplete="off" value="' . dk_h($wert)
            . '" placeholder="Name aus dem Verzeichnis oder …@….kim.telematik"' . ($vorn ? ' autofocus' : '') . '></label><p class="dk-klein" data-dk-kimadresse' . ($adresse === '' ? ' hidden' : '') . '>' . dk_h($adresse) . '</p>'
            . ($o === '' ? '<p class="dk-klein">Noch kein Eintrag im Verzeichnis hat eine KIM-Adresse. <a href="' . self::ZENTRAL . '?art=fest">Feste Nummern öffnen</a></p>' : '')
            . '<div class="dk-kimsuche" data-dk-kimleer' . ($o === '' ? '' : ' hidden') . '><span class="dk-klein">Nicht im Verzeichnis der Praxis?</span>' . AntwortFeld::sucheKnopf('Im KIM-Verzeichnis suchen', []) . '</div></div>';
    }

    /** Neue KIM-Nachricht (?kim=neu); $an: schon gewählter Empfänger, als <rid>-<bid> aus dem Verzeichnis (bid 0 = Einrichtung) oder als KIM-Adresse. */
    private static function kimNeu(string $an, \PraxisherzModul $k): string {
        $ohne = '';
        if (preg_match('/^([1-9][0-9]{0,8})-([0-9]{1,9})$/D', $an, $m)) {
            $an = (string)(Kim::zumEintrag((int)$m[1], (int)$m[2])['kim'] ?? '');
            if ($an === '') $ohne = '<p class="error">Im Verzeichnis steht dort keine KIM-Adresse. Bitte den Empfänger wählen.</p>';
        } else $an = Kim::adresse($an);
        $name = (string)(array_column(Kim::empfaenger(), 'name', 'kim')[$an] ?? '');
        return '<section class="card dk-kimneu"><h2>KIM-Nachricht</h2>' . $ohne . self::kimFehlt() . self::kimFormular('kim-neu', null, ['an' => $an, 'name' => $name, 'betreff' => '', 'text' => ''], $k) . '</section>';
    }

    /** Eintrag einer neuen KIM-Nachricht: als Entwurf das Formular, sonst Stand und Text. */
    private static function kimNachricht(array $f, \PraxisherzModul $k): string {
        $d = Kim::daten($f);
        return '<div class="dk-kimneu"><section class="card"><h2>' . dk_h($d['betreff'] !== '' ? $d['betreff'] : 'KIM-Nachricht') . '</h2><p class="muted">KIM-Nachricht · ' . dk_h(Ansicht::zeit((int)$f['erstellt'])) . ($f['von'] !== '' ? ' · ' . dk_h($f['von']) : '') . '</p>'
            . ($f['status'] !== 'entwurf' ? '<p>' . nl2br(dk_h($d['text'])) . '</p>' : '') . self::kim($f, $k) . self::verlaufKarte($f) . '</section></div>';
    }

    public static function verlaufKarte(array $f): string {
        $verlauf = Faxen::verlauf($f);
        if (!$verlauf) return '';
        $o = '<details class="dk-fold dk-verlauf"><summary><h3>Verlauf</h3><span class="dk-foldinfo">' . count($verlauf) . (count($verlauf) === 1 ? ' Eintrag' : ' Einträge') . '</span></summary><ul>';
        foreach ($verlauf as $v) $o .= '<li><span>' . dk_h(Ansicht::zeit((int)($v['z'] ?? 0))) . '</span> ' . dk_h((string)($v['t'] ?? '')) . (($v['w'] ?? '') !== '' ? ' <small>(' . dk_h((string)$v['w']) . ')</small>' : '') . '</li>';
        return $o . '</ul></details>';
    }

    /** Reiter „Verzeichnis“: Empfänger mit Faxnummer aus dem Verzeichnis der Praxis; hier nur ansehen und als Favorit merken. */
    private static function buch(array $q, string $suche, callable $param): string {
        $liste = Faxen::kontakte($suche);
        $c = (int)($q['k'] ?? 0) !== 0 ? Faxen::kontakt((int)$q['k']) : null;
        $c ??= $liste[0] ?? null;
        $o = '';
        foreach ($liste as $x) $o .= '<a class="vg-zeile dk-zeile ' . ($x['favorit'] ? 'gelb' : 'grau') . ($c && $c['id'] === $x['id'] ? ' aktiv' : '') . '" href="' . dk_h(self::u($param(['k' => $x['id']]))) . '"><span class="vg-zeile-kopf"><span><strong>' . self::kontaktSymbol($x) . dk_h($x['name'])
            . '</strong><small>' . dk_h(Faxen::anzeige($x['nummer'])) . ($x['notiz'] !== '' ? ' · ' . dk_h($x['notiz']) : '') . '</small></span>' . ($x['favorit'] ? '<small title="Favorit">' . Ansicht::ico('stern-voll') . '</small>' : '') . '</span></a>';
        if (!$liste) $o .= '<p class="leerstand">' . Ansicht::ico($suche !== '' ? 'suche' : 'adressbuch') . ($suche !== '' ? 'Nichts gefunden.' : 'Noch keine Einträge mit Faxnummer.') . '</p>';
        $wartet = $suche === '' ? Faxen::wartend() : [];
        if ($wartet) $o .= '<p class="dk-klein dk-buchwartet">Kommt gleich ins Verzeichnis: ' . dk_h(implode(', ', array_slice($wartet, 0, 5))) . (count($wartet) > 5 ? ' und ' . (count($wartet) - 5) . ' weitere' : '') . '.</p>';
        Ansicht::$zurueck = self::u($param([]));
        $frueher = $suche === '' ? Faxen::entfallen() : [];
        if ($frueher) {
            $o .= '<details class="dk-frueher"><summary>Früheres Fax-Telefonbuch: ' . count($frueher) . ' nicht im Verzeichnis</summary><p class="dk-klein">Diese Empfänger wurden dort gelöscht oder haben jetzt eine andere Nummer.</p>';
            foreach ($frueher as $x) {
                $nr = '<input type="hidden" name="nummer" value="' . dk_h($x['nummer']) . '">';
                $o .= '<div class="dk-knopfzeile"><span>' . dk_h($x['name']) . ' <small>' . dk_h(Faxen::anzeige($x['nummer'])) . '</small></span>'
                    . Ansicht::form('fax-frueher', 0, $nr . '<button class="ib" name="an" value="1" title="Wieder ins Verzeichnis" aria-label="' . dk_h($x['name']) . ' wieder ins Verzeichnis">' . Ansicht::ico('plus') . '</button>'
                        . '<button class="ib rot" name="an" value="0" title="Endgültig entfernen" aria-label="' . dk_h($x['name']) . ' endgültig entfernen" data-loeschen="Endgültig entfernen?">' . Ansicht::ico('loeschen') . '</button>', 'inline') . '</div>';
            }
            $o .= '</details>';
        }
        $o .= '</div></aside><section class="card dk-arbeit dk-buch">' . Ansicht::zurListe(self::u(['bereich' => 'buch']));
        Ansicht::$zurueck = self::u($param($c ? ['k' => $c['id']] : []));
        if (!$c) return $o . '<p class="leerstand">' . Ansicht::ico('adressbuch') . 'Noch keine Einträge mit Faxnummer.</p>'
            . '<p class="dk-klein">Neue Empfänger tragen Sie bei den <a href="' . self::ZENTRAL . '?art=fest&amp;neu=1">festen Nummern</a> der Praxis ein.</p></section></div></main>';
        $zeile = fn(string $was, string $wert) => $wert === '' ? '' : '<p class="dk-buchzeile"><span>' . $was . '</span><strong>' . dk_h($wert) . '</strong></p>';
        $ziel = self::ZENTRAL . '?' . http_build_query(['art' => 'fest', 'id' => $c['rid']] + ($c['pos'] > 0 ? ['b' => $c['bid']] : []));
        return $o . '<h2>' . self::kontaktSymbol($c) . dk_h($c['name']) . '</h2>'
            . $zeile('Fax', Faxen::anzeige($c['nummer'])) . $zeile('Telefon', Faxen::anzeige($c['telefon'])) . $zeile('E-Mail', $c['email']) . $zeile('KIM', $c['kim'])
            . $zeile('Benennung', $c['benennung']) . $zeile('Bemerkung', $c['notiz'])
            . '<div class="dk-knopfzeile">' . Ansicht::form('kontakt-favorit', 0, '<input type="hidden" name="nummer" value="' . dk_h($c['nummer']) . '"><input type="hidden" name="an" value="' . ($c['favorit'] ? '0' : '1') . '">'
                . '<button class="button secondary mit-icon">' . Ansicht::ico($c['favorit'] ? 'stern-voll' : 'stern') . ($c['favorit'] ? 'Kein Favorit mehr' : 'Als Favorit merken') . '</button>', 'inline')
            . ' <a class="button secondary mit-icon" href="' . dk_h($ziel) . '">' . Ansicht::ico('bearbeiten') . 'Im Verzeichnis ändern</a>'
            . (Kim::postfach() && Kim::adresse((string)$c['kim']) !== '' ? ' <a class="button secondary mit-icon" href="' . dk_h(self::u(['kim' => 'neu', 'an' => $c['rid'] . '-' . ($c['pos'] > 0 ? $c['bid'] : 0)])) . '">' . Ansicht::ico('schloss') . 'KIM-Nachricht</a>' : '') . '</div>'
            . '<p class="dk-klein">Hier stehen alle Einträge aus dem Verzeichnis der Praxis (<a href="' . self::ZENTRAL . '?art=fest">Feste Nummern</a>), die eine Faxnummer haben. Favoriten stehen beim Senden als Knopf über dem Empfängerfeld.</p></section></div></main>';
    }

    /** Einstellungen → Fax (nur Admin). */
    public static function einstellungen(\PraxisherzModul $k): string {
        $mail = Faxen::mailStand($k);
        $o = '<details class="fold" id="fax" data-symbol="fax"><summary><h2>Fax</h2>' . (Faxen::bereit() ? '<span class="tag ok">Telefonanlage verbunden</span>' : '<span class="tag warn">Modul Telefon fehlt</span>') . '</summary><div class="fold-body">'
            . (Faxen::bereit() ? '<p>Gefaxt wird über die Telefonanlage des Moduls Telefon (<a href="/telefon/einstellungen?b=rufnummern">Faxleitung wählen</a>). Empfangene Faxe erscheinen im Posteingang, gesendet wird unter „Ausgang“.</p>'
                : '<p class="notice warn">Zum Faxen fehlt das Modul Telefon. ' . $k->ziel('modul', 'telefon', 'Telefon installieren') . '</p>')
            . Ansicht::einstForm('fax-einst', Ansicht::haken('fax_ausland', 'Faxe ins Ausland erlauben', Speicher::wert('fax_ausland') === '1', 'Sonderrufnummern (0900, 0137, 0138, 019, 118) bleiben immer gesperrt.')
                . Ansicht::feld('E-Mail bei neuem Fax an (mehrere mit Komma; leer = keine)', 'fax_mail', implode(', ', Faxen::mailAdressen()), 'maxlength="400" placeholder="anmeldung@example.org"')
                . '<p class="dk-klein">Die E-Mail nennt nur die Anzahl, nie Absender oder Inhalt.' . ($mail && $mail['stand'] === 'fehler' ? ' <span class="tag err">Letzte E-Mail nicht verschickt: ' . dk_h((string)$mail['meldung']) . '</span> <a href="/verwaltung/verbindungen?v=mail">E-Mail-Versand prüfen</a>' : '') . '</p>'
                . '<button class="button secondary">Speichern</button>');
        return $o . '</div></details>';
    }

    /** Einstellungen → Faxdrucker und Ordner: wie ein Dokument vom PC in den Ausgang kommt. */
    public static function druckerFold(): string {
        $zeilen = '';
        $drucker = Faxen::drucker();
        for ($i = 0; $i < min(Faxen::MAX_DRUCKER, count($drucker) + 2); $i++) {
            $d = $drucker[$i] ?? ['name' => '', 'bezeichnung' => '', 'nummer' => '', 'sofort' => false];
            $zeilen .= '<tr><td><input name="drucker[' . $i . '][name]" value="' . dk_h($d['name']) . '" maxlength="39" placeholder="' . ($i === 0 ? 'vFax' : 'vFaxLabor') . '" aria-label="Druckername"></td>'
                . '<td><input name="drucker[' . $i . '][bezeichnung]" value="' . dk_h($d['bezeichnung']) . '" maxlength="60" aria-label="Bezeichnung"></td>'
                . '<td><input name="drucker[' . $i . '][nummer]" value="' . dk_h(Faxen::anzeige($d['nummer'])) . '" maxlength="40" inputmode="tel" aria-label="Feste Faxnummer"></td>'
                . '<td><input type="checkbox" name="drucker[' . $i . '][sofort]" value="1"' . ($d['sofort'] ? ' checked' : '') . ' aria-label="Sofort senden"></td></tr>';
        }
        return '<details class="fold" id="faxdrucker" data-symbol="drucken"><summary><h2>Faxdrucker und Ordner</h2></summary><div class="fold-body"><p class="hilfe-zeile">Zum Faxen aus jedem Programm am PC.' . Ansicht::hilfe('Was am PC auf einen Faxdrucker gedruckt wird, erscheint als Entwurf im Ausgang. Ein Drucker mit fester Faxnummer belegt den Empfänger vor; mit „sofort“ wird ohne weiteren Klick gesendet (z. B. „vFaxLabor“).') . '</p>'
            . Ansicht::einstForm('fax-drucker', '<div class="dk-tabelle"><table class="dk-drucker"><thead><tr><th>Name (beginnt mit ' . Faxen::VORSATZ . ')</th><th>Bezeichnung</th><th>Feste Faxnummer</th><th>Sofort</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
                . '<p class="dk-klein">Nach dem Speichern gleichen Sie die Drucker einmal ab: <a href="/verwaltung/drucker?bereich=virtuell">Virtuelle Drucker öffnen</a>. Leere Zeilen entfallen.</p><button class="button secondary">Speichern</button>')
            . '<h3>Ordner „Fax-Ausgang“</h3><p>Dateien (PDF, PNG, JPEG) im Netzwerkordner <strong>„Fax-Ausgang“</strong> dieses Servers werden zu Entwürfen (einschalten: <a href="/verwaltung/drucker#ablage">Einrichtung → Drucker → Ordner zum Ablegen</a>).</p>'
            . '</div></details>';
    }
}
