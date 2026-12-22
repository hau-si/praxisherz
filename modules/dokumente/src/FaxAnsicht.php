<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Seite „Ausgang“ (Faxe senden): gleicher Aufbau wie der Posteingang – links die Liste (Entwürfe, unterwegs, Fehler | Gesendet | Telefonbuch),
 * in der Mitte das Dokument, rechts Empfänger, Stand und Versuche. Dazu der Bereich „Fax“ der Einstellungen.
 */
final class FaxAnsicht {
    public const BEREICHE = ['offen' => 'Zu senden', 'gesendet' => 'Gesendet', 'buch' => 'Telefonbuch'];
    /** Feste Nummern im zentralen Verzeichnis der Basis: dort werden die Einträge des Telefonbuchs gepflegt. */
    public const ZENTRAL = '/verwaltung/patienten';
    public const MELDUNGEN = ['fax-entwurf' => 'Als Entwurf im Ausgang abgelegt. Jetzt Empfänger wählen.', 'fax-gesendet' => 'Das Fax ist unterwegs.', 'fax-mehrere' => 'Die Faxe sind unterwegs.',
        'fax-erneut' => 'Das Fax wird erneut gesendet.', 'fax-abbruch' => 'Das Fax wird abgebrochen.', 'fax-weg' => 'Gelöscht.', 'fax-zurueck' => 'Das Fax liegt wieder bei den Entwürfen.',
        'kim-gesendet' => 'Per KIM gesendet: an das Clientmodul übergeben.', 'kontakt' => 'Im Telefonbuch gespeichert.', 'kontakt-weg' => 'Aus dem Telefonbuch gelöscht.', 'fax-hochgeladen' => 'Hochgeladen. Jetzt Empfänger wählen.',
        'pp-entwurf' => 'Im Ausgang abgelegt. Jetzt E-Mail und Passwortweg prüfen.', 'pp-gesendet' => 'Die E-Mail ist unterwegs; das Passwort folgt per SMS bzw. ist das Geburtsdatum.',
        'pp-nochmal' => 'Wieder ein Entwurf. Beim Senden gibt es ein neues Passwort.',
        'pp-einwilligung' => 'Angefordert. Das Modul Fragebogen schickt dem Patienten in der nächsten Minute den Fragebogen „Versand und Einwilligung“ (per E-Mail, sonst per SMS).'];
    public const STAND = ['mail' => 'E-Mail wird verschickt', 'sms' => 'Passwort per SMS unterwegs', 'queued' => 'Wartet auf die Leitung', 'preparing' => 'Wird vorbereitet', 'calling' => 'Wählt', 'sending' => 'Sendet', 'retry' => 'Wartet auf den nächsten Versuch', 'abbruch' => 'Wird abgebrochen'];

    private static function u(array $q = []): string { return Ansicht::u('/ausgang', $q); }
    private static function grund(string $g): string { return Faxen::GRUND[$g] ?? ($g !== '' ? $g : 'unbekannt'); }

    private static function zeile(array $f, bool $aktiv, string $ziel): string {
        $farbe = ['entwurf' => 'gelb', 'wartet' => 'blau', 'fehler' => 'rot', 'gesendet' => 'gruen', 'abgebrochen' => 'grau'][$f['status']] ?? 'grau';
        $marke = match ($f['status']) {
            'entwurf' => '<span class="tag warn">Entwurf</span>',
            'wartet' => '<span class="tag opt">' . dk_h(self::STAND[$f['stand']] ?? 'Unterwegs') . '</span>',
            'fehler' => '<span class="tag err">Nicht gesendet</span>',
            'gesendet' => '<span class="tag ok">Gesendet</span>',
            default => '<span class="tag">Abgebrochen</span>',
        };
        $n = count(Faxen::versuche($f));
        if ($n > 1 || ($n === 1 && $f['status'] === 'wartet' && $f['stand'] === 'retry')) $marke .= '<span class="tag">' . $n . ($n === 1 ? ' Versuch' : ' Versuche') . '</span>';
        $marke .= '<span class="tag">' . (int)$f['seiten'] . ((int)$f['seiten'] === 1 ? ' Seite' : ' Seiten') . '</span>';
        $marke = ($f['weg'] === 'mail' ? '<span class="tag opt">' . Ansicht::ico('mail') . 'E-Mail</span>' : ($f['weg'] === 'kim' ? '<span class="tag opt">' . Ansicht::ico('schloss') . 'KIM</span>' : '<span class="tag">' . Ansicht::ico('fax') . 'Fax</span>')) . $marke;
        $wann = (int)($f['fertig'] ?: ($f['auftrag_zeit'] ?: $f['erstellt']));
        return '<a class="vg-zeile dk-zeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . dk_h($ziel) . '"' . ($aktiv ? ' aria-current="true"' : '') . '><span class="vg-zeile-kopf"><span><strong>'
            . dk_h($f['name'] !== '' ? $f['name'] : ($f['weg'] === 'mail' ? 'Noch kein Patient' : 'Noch kein Empfänger')) . '</strong><small>' . dk_h($f['titel']) . '</small></span><small>' . dk_h(Ansicht::kurz($wann)) . '</small></span>'
            . '<span class="vg-fuss"><span class="vg-marken">' . $marke . '</span></span></a>';
    }

    public static function ausgang(string $meldung, array $q, \PraxisherzModul $k): string {
        $bereich = isset(self::BEREICHE[(string)($q['bereich'] ?? '')]) ? (string)$q['bereich'] : 'offen';
        $suche = is_string($q['q'] ?? null) ? mb_substr(trim($q['q']), 0, 80) : '';
        $z = Faxen::zahlen();
        $kopf = Dokumente::zahlen(Ansicht::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(Ansicht::$login)), 'fax_fehler' => $z['fehler']];
        $param = fn(array $mehr) => array_filter(['bereich' => $bereich !== 'offen' ? $bereich : '', 'q' => $suche] + $mehr, fn($x) => $x !== '' && $x !== 0);
        $o = '<main class="modul dk">' . Ansicht::kopfzeile('/ausgang', $kopf) . $meldung;
        if (!Faxen::bereit()) $o .= '<p class="error">' . Ansicht::fehlt('Zum Faxen fehlt das Modul Telefon. Entwürfe können Sie schon vorbereiten.', '/verwaltung/module', 'Jetzt installieren') . '</p>';
        $o .= '<div class="dk-raster dk-nur" data-dk-stand="' . dk_h(Faxen::stand()) . '" data-dk-standurl="' . dk_h(Ansicht::u('/ausgang/stand')) . '">';
        $o .= '<aside class="vg-spalte"><div class="vg-kopf"><strong>Ausgang</strong>';
        if ($bereich === 'buch') $o .= '<a class="ib haupt" href="' . dk_h(Faxen::zentralWege() !== null ? self::ZENTRAL . '?art=fest&neu=1' : self::u(['bereich' => 'buch', 'neu' => 1])) . '" title="Eintrag hinzufügen" aria-label="Eintrag hinzufügen">' . Ansicht::ico('plus') . '</a>';
        else $o .= '<label class="ib haupt" title="Dokument zum Faxen hochladen (PDF oder Bild)" aria-label="Dokument zum Faxen hochladen">' . Ansicht::ico('plus')
            . '<input type="file" class="dk-datei" accept="application/pdf,image/png,image/jpeg" multiple data-dk-hochladen="' . dk_h(Ansicht::u('/ausgang/hochladen')) . '" data-dk-danach="fax-hochgeladen"></label>';
        $o .= '</div><nav class="vg-reiter" aria-label="Bereich">';
        foreach (self::BEREICHE as $b => $text) $o .= '<a class="vg-tab' . ($b === $bereich ? ' on' : '') . '" href="' . dk_h(self::u(['bereich' => $b === 'offen' ? '' : $b])) . '">' . $text
            . '<span class="n">' . (int)$z[['offen' => 'offen', 'gesendet' => 'fertig', 'buch' => 'buch'][$b]] . '</span></a>';
        $o .= '</nav><form method="get" action="' . dk_h(self::u()) . '" role="search">' . ($bereich !== 'offen' ? '<input type="hidden" name="bereich" value="' . dk_h($bereich) . '">' : '')
            . '<input type="search" name="q" value="' . dk_h($suche) . '" placeholder="' . ($bereich === 'buch' ? 'Telefonbuch durchsuchen' : 'Ausgang durchsuchen') . '" aria-label="' . ($bereich === 'buch' ? 'Telefonbuch durchsuchen' : 'Ausgang durchsuchen') . '"></form>'
            . '<p class="dk-hochstand" data-dk-hochstand hidden></p><div class="vg-liste">';

        if ($bereich === 'buch') return (!empty($q['neu']) || !empty($q['k']) ? str_replace('class="dk-raster dk-nur"', 'class="dk-raster dk-mit"', $o) : $o) . self::buch($q, $suche, $param);

        $liste = Faxen::liste($bereich, $suche);
        $id = (int)($q['id'] ?? 0);
        $f = $id > 0 ? Faxen::eins($id) : null;
        if ($f !== null) $o = str_replace('class="dk-raster dk-nur"', 'class="dk-raster dk-mit"', $o);
        if ($f === null && $liste) $f = $liste[0];
        Ansicht::$zurueck = self::u($param(['id' => $f ? (int)$f['id'] : 0]));
        foreach ($liste as $zeile) $o .= self::zeile($zeile, $f !== null && (int)$zeile['id'] === (int)$f['id'], self::u($param(['id' => (int)$zeile['id']])));
        if (!$liste) $o .= '<p class="leerstand">' . Ansicht::ico($suche !== '' ? 'suche' : 'fax') . ($suche !== '' ? 'Nichts gefunden.' : ($bereich === 'gesendet' ? 'Noch nichts gesendet.' : 'Nichts zu senden.')) . '</p>';
        $o .= '</div></aside>';
        if ($f === null) {
            $drucker = implode(', ', array_map(fn($d) => '„' . $d['name'] . '“', Faxen::drucker()));
            return $o . '<section class="card dk-leer dk-arbeit"><h2>Nichts gewählt</h2><p class="muted">So kommt ein Dokument hierher: am PC auf den Faxdrucker ' . dk_h($drucker) . ' bzw. für Patienten auf „' . Patientenpost::DRUCKER . '“ drucken, '
                . 'mit dem „+“ über der Liste hochladen, in den Netzwerkordner „Fax-Ausgang“ bzw. „Patienten-Ausgang“ legen oder im Posteingang am Dokument unter „Mehr“ → „Als Fax weiterleiten“ bzw. „An den Patienten schicken“ wählen. '
                . 'Der Weg (Fax oder E-Mail an Patienten) folgt dem Drucker bzw. Ordner und lässt sich je Entwurf umschalten.</p></section></div></main>';
        }
        $oben = $f['weg'] === 'mail' ? '<div class="dk-pk">' . PatientenpostAnsicht::oben($f) . '</div>' : '';
        return $o . '<div class="dk-arbeit">' . Ansicht::zurListe(self::u($param([]))) . $oben . '<div class="dk-flaeche dk-ausgang">' . self::dokument($f) . self::rechts($f, $k) . '</div></div></div></main>';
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

    private static function empfZeile(int $i, string $name = '', string $nummer = ''): string {
        return '<div class="dk-zwei dk-empf" data-fx-empf><label class="dk-feld"><span>' . ($i === 0 ? 'Empfänger' : 'Empfänger ' . ($i + 1)) . '</span><input name="empf[' . $i . '][name]" value="' . dk_h($name) . '" maxlength="80" list="fx-buch" autocomplete="off" placeholder="Name"' . ($i === 0 ? ' autofocus' : '') . '></label>'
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

    /** Symbol eines Empfängers ('' = keins). */
    public static function kontaktSymbol(array $c): string {
        $s = (string)($c['symbol'] ?? '');
        return $s !== '' && isset(Faxen::SYMBOLE[$s]) ? '<span class="dk-ksym" title="' . dk_h(Faxen::SYMBOLE[$s]) . '">' . Ansicht::ico($s) . '</span>' : '';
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
            $symbolZu = array_column($kontakte, 'symbol', 'nummer');
            foreach ($kontakte as $c) $buch .= '<option value="' . dk_h($c['name']) . '" data-nummer="' . dk_h(Faxen::anzeige($c['nummer'])) . '">' . dk_h(Faxen::anzeige($c['nummer'])) . '</option>';
            $chips = '';
            $schon = [];
            foreach ([...array_filter($kontakte, fn($c) => (int)$c['favorit'] === 1), ...Faxen::zuletzt()] as $c) {
                if (isset($schon[$c['nummer']]) || count($schon) >= 10) continue;
                $schon[$c['nummer']] = true;
                $chips .= '<button type="button" class="vg-chip" data-fx-wahl data-name="' . dk_h($c['name']) . '" data-nummer="' . dk_h(Faxen::anzeige($c['nummer'])) . '" title="' . dk_h(Faxen::anzeige($c['nummer'])) . '">'
                    . self::kontaktSymbol(['symbol' => $symbolZu[$c['nummer']] ?? '']) . dk_h($c['name']) . '</button>';
            }
            $weitere = '';
            for ($i = 1; $i < Faxen::MAX_EMPFAENGER; $i++) $weitere .= self::empfZeile($i);
            $andere = '';
            foreach (Faxen::liste('offen') as $x) {
                if ($x['status'] !== 'entwurf' || (int)$x['id'] === $id) continue;
                $andere .= '<label class="dk-haken"><input type="checkbox" name="anhang[]" value="' . (int)$x['id'] . '"> ' . dk_h($x['titel']) . ' <small class="dk-klein">' . (int)$x['seiten'] . ' S., ' . dk_h(Ansicht::kurz((int)$x['erstellt'])) . '</small></label>';
            }
            $o .= '<section class="card dk-karte"><h3>Senden an</h3>' . Ansicht::form('fax-senden', $id, '<datalist id="fx-buch">' . $buch . '</datalist>'
                . ($chips !== '' ? '<div class="vg-chips dk-fxchips" aria-label="Favoriten und zuletzt gewählt">' . $chips . '</div>' : '')
                . self::empfZeile(0, (string)$f['name'], Faxen::anzeige((string)$f['nummer']))
                . '<details class="dk-auf"><summary>' . Ansicht::ico('plus') . 'Weitere Empfänger (jeder bekommt ein eigenes Fax)</summary>' . $weitere . '</details>'
                . ($andere !== '' ? '<details class="dk-auf"><summary>' . Ansicht::ico('dokument') . 'Weitere Entwürfe anhängen</summary><p class="dk-klein">Angehakte Entwürfe werden hinten angefügt und als ein Fax gesendet.</p>' . $andere . '</details>' : '')
                . '<label class="dk-haken"><input type="checkbox" name="merken" value="1"> Neue Empfänger ins Telefonbuch aufnehmen</label>'
                . '<button class="button primary mit-icon"' . (Faxen::bereit() ? '' : ' disabled') . '>' . Ansicht::ico('senden') . 'Fax senden</button>', 'dk-faxform')
                . '<div class="dk-reihe">' . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Entwurf löschen" aria-label="Entwurf löschen" data-loeschen="Entwurf löschen?">' . Ansicht::ico('loeschen') . '</button>')
                . '<span class="dk-klein">Entwürfe verschwinden nach ' . Faxen::ENTWURF_TAGE . ' Tagen.</span></div></section>';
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
            $o .= '<details class="card dk-karte dk-fold"><summary><h3>Technische Einzelheiten</h3><span class="dk-foldinfo">' . $n . ($n === 1 ? ' Versuch' : ' Versuche') . '</span></summary>' . (self::versuche($f) ?: '<p class="muted">Kein Versuch aufgezeichnet.</p>')
                . ($status === 'fehler' && $f['fehlertext'] !== '' ? '<p class="dk-klein">Meldung der Gegenstelle: ' . dk_h((string)$f['fehlertext']) . '</p>' : '') . '</details>';
        }
        return str_replace('<!--stand-->', '', $o) . self::verlaufKarte($f) . '</aside>';
    }

    /** Weg „Per KIM“: Empfänger aus dem Verzeichnis der Praxis oder von Hand, Betreff und Text, Senden über das KIM-Clientmodul. */
    private static function kim(array $f, \PraxisherzModul $k): string {
        $id = (int)$f['id'];
        $d = Kim::daten($f);
        $praxis = (string)($k->praxis()['name'] ?? '');
        if ($f['status'] === 'entwurf') {
            $liste = '';
            foreach (Kim::empfaenger() as $e) $liste .= '<option value="' . dk_h($e['name']) . '">' . dk_h($e['kim']) . '</option>';
            $gross = is_file(Faxen::pfad($f)) && (int)filesize(Faxen::pfad($f)) > Kim::PDF_MAX;
            $o = '<section class="card dk-karte"><h3>Senden an</h3>' . Ansicht::form('kim-senden', $id, '<datalist id="kim-buch">' . $liste . '</datalist>'
                . '<label class="dk-feld"><span>Empfänger oder KIM-Adresse</span><input name="an" list="kim-buch" maxlength="160" required spellcheck="false" autocomplete="off" value="' . dk_h($d['name'] !== '' ? $d['name'] : $d['an']) . '" placeholder="Name aus dem Verzeichnis oder …@….kim.telematik"></label>'
                . ($d['an'] !== '' ? '<p class="dk-klein">' . dk_h($d['an']) . '</p>' : ($liste === '' ? '<p class="dk-klein">Noch kein Eintrag im Verzeichnis hat eine KIM-Adresse. <a href="' . self::ZENTRAL . '?art=fest">Feste Nummern öffnen</a></p>' : ''))
                . Ansicht::feld('Betreff', 'betreff', $d['betreff'] !== '' ? $d['betreff'] : Kim::vorgabeBetreff($praxis), 'maxlength="120"')
                . '<label class="dk-feld"><span>Text</span><textarea name="text" rows="5" maxlength="' . Kim::TEXT_MAX . '">' . dk_h($d['text'] !== '' ? $d['text'] : Kim::vorgabeText($praxis)) . '</textarea></label>'
                . ($gross ? '<p class="error">Das Dokument ist für KIM zu groß (höchstens 10 MB).</p>' : '')
                . '<p class="dk-klein">Das Dokument geht als PDF mit. Das KIM-Clientmodul signiert und verschlüsselt die Nachricht; lesen kann sie nur der Empfänger.</p>'
                . '<div class="dk-reihe"><button class="button primary mit-icon"' . ($gross || !Kim::bereit() ? ' disabled' : '') . ' data-frage="Per KIM senden?">' . Ansicht::ico('senden') . 'Per KIM senden</button>'
                . '<button class="button secondary" name="nur" value="speichern" formnovalidate>Nur speichern</button></div>', 'dk-faxform')
                . '<div class="dk-reihe">' . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Entwurf löschen" aria-label="Entwurf löschen" data-loeschen="Entwurf löschen?">' . Ansicht::ico('loeschen') . '</button>')
                . '<span class="dk-klein">Entwürfe verschwinden nach ' . Faxen::ENTWURF_TAGE . ' Tagen.</span></div></section>';
            return $o . (Kim::bereit() ? '' : '<p class="error dk-kasten">Zum Senden per KIM fehlen noch zwei Angaben (SMTP-Port und Mailserver für den Versand). <a href="' . dk_h(Post::basisLink('kim', (string)(current(array_filter(Post::alle(), fn($f) => $f['art'] === 'kim'))['id'] ?? ''))) . '">Jetzt eintragen</a> (nur Admin)</p>');
        }
        $o = '<section class="card dk-karte"><h3>Empfänger</h3><dl class="dk-dl"><dt>Name</dt><dd>' . dk_h($d['name'] !== '' ? $d['name'] : '–') . '</dd><dt>KIM-Adresse</dt><dd>' . dk_h($d['an']) . '</dd></dl></section>';
        if ($f['status'] === 'gesendet') return $o . '<div class="dk-vidiert"><strong>' . Ansicht::ico('haken') . 'An das KIM-Clientmodul übergeben</strong><p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig']))
            . '. Kann der Empfänger nicht erreicht werden, kommt eine Fehlermeldung in das KIM-Postfach.</p></div>'
            . '<div class="dk-reihe">' . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Eintrag löschen" aria-label="Eintrag löschen" data-loeschen="Eintrag löschen?">' . Ansicht::ico('loeschen') . '</button>') . '</div>';
        return $o . '<div class="dk-dringend" role="alert"><strong>' . Ansicht::ico('warnung') . 'Nicht gesendet</strong>' . ($f['fehlertext'] !== '' ? '<p>' . dk_h((string)$f['fehlertext']) . '</p>' : '')
            . '<p class="dk-klein">' . dk_h(Ansicht::zeit((int)$f['fertig'])) . '</p></div><div class="dk-reihe">'
            . (is_file(Faxen::pfad($f)) ? Ansicht::form('kim-nochmal', $id, '<button class="button primary mit-icon">' . Ansicht::ico('bearbeiten') . 'Ändern und erneut senden</button>') : '')
            . Ansicht::form('fax-loeschen', $id, '<button class="ib rot" title="Eintrag löschen" aria-label="Eintrag löschen" data-loeschen="Eintrag löschen?">' . Ansicht::ico('loeschen') . '</button>') . '</div>';
    }

    public static function verlaufKarte(array $f): string {
        $verlauf = Faxen::verlauf($f);
        if (!$verlauf) return '';
        $o = '<details class="card dk-karte dk-verlauf"><summary><h3>Verlauf</h3></summary><ul>';
        foreach ($verlauf as $v) $o .= '<li><span>' . dk_h(Ansicht::zeit((int)($v['z'] ?? 0))) . '</span> ' . dk_h((string)($v['t'] ?? '')) . (($v['w'] ?? '') !== '' ? ' <small>(' . dk_h((string)$v['w']) . ')</small>' : '') . '</li>';
        return $o . '</ul></details>';
    }

    /** Reiter „Telefonbuch“: links die Einträge, rechts der gewählte oder ein neuer Eintrag. */
    private static function buch(array $q, string $suche, callable $param): string {
        $liste = Faxen::kontakte($suche);
        $neu = !empty($q['neu']);
        $zentral = Faxen::zentralWege() !== null;
        if ($zentral) $neu = false;                                   // neue Einträge legt man im zentralen Verzeichnis an
        $c = !$neu && (int)($q['k'] ?? 0) !== 0 ? Faxen::kontakt((int)$q['k']) : null;
        if ($c === null && !$neu && $liste) $c = $liste[0];
        $o = '';
        foreach ($liste as $x) $o .= '<a class="vg-zeile dk-zeile ' . ((int)$x['favorit'] ? 'gelb' : 'grau') . ($c && (int)$c['id'] === (int)$x['id'] ? ' aktiv' : '') . '" href="' . dk_h(self::u($param(['k' => (int)$x['id']]))) . '"><span class="vg-zeile-kopf"><span><strong>' . self::kontaktSymbol($x) . dk_h($x['name'])
            . '</strong><small>' . dk_h(Faxen::anzeige($x['nummer'])) . ($x['notiz'] !== '' ? ' · ' . dk_h($x['notiz']) : '') . '</small></span>' . ((int)$x['favorit'] ? '<small title="Favorit">' . Ansicht::ico('stern-voll') . '</small>' : '') . '</span></a>';
        if (!$liste) $o .= '<p class="leerstand">' . Ansicht::ico($suche !== '' ? 'suche' : 'adressbuch') . ($suche !== '' ? 'Nichts gefunden.' : 'Das Telefonbuch ist leer.') . '</p>';
        $o .= '</div></aside>';
        $id = $c ? (int)$c['id'] : 0;
        Ansicht::$zurueck = self::u($param($id ? ['k' => $id] : []));
        // Eintrag aus dem zentralen Verzeichnis: hier nur ansehen und als Favorit merken, geändert wird er unter Praxis → Patienten → Feste Nummern.
        if ($c && !empty($c['zentral'])) {
            $zeile = fn(string $was, string $wert) => $wert === '' ? '' : '<p class="dk-buchzeile"><span>' . $was . '</span><strong>' . dk_h($wert) . '</strong></p>';
            $ziel = self::ZENTRAL . '?' . http_build_query(['art' => 'fest', 'id' => (int)$c['rid']] + ((int)$c['pos'] > 0 ? ['b' => (int)$c['bid']] : []));
            return $o . '<section class="card dk-arbeit dk-buch">' . Ansicht::zurListe(self::u(['bereich' => 'buch'])) . '<h2>' . self::kontaktSymbol($c) . dk_h($c['name']) . '</h2>'
                . $zeile('Fax', Faxen::anzeige((string)$c['nummer'])) . $zeile('Telefon', Faxen::anzeige((string)$c['telefon'])) . $zeile('E-Mail', (string)$c['email']) . $zeile('KIM', (string)$c['kim'])
                . $zeile('Benennung', (string)$c['benennung']) . $zeile('Bemerkung', (string)$c['notiz'])
                . '<div class="dk-knopfzeile">' . Ansicht::form('kontakt-favorit', 0, '<input type="hidden" name="nummer" value="' . dk_h((string)$c['nummer']) . '"><input type="hidden" name="an" value="' . ((int)$c['favorit'] ? '0' : '1') . '">'
                    . '<button class="button secondary mit-icon">' . Ansicht::ico((int)$c['favorit'] ? 'stern-voll' : 'stern') . ((int)$c['favorit'] ? 'Kein Favorit mehr' : 'Als Favorit merken') . '</button>', 'inline')
                . ' <a class="button secondary mit-icon" href="' . dk_h($ziel) . '">' . Ansicht::ico('bearbeiten') . 'Im Verzeichnis ändern</a></div>'
                . '<p class="dk-klein">Die Einträge stehen im Verzeichnis der Praxis (<a href="' . self::ZENTRAL . '?art=fest">Feste Nummern</a>). Favoriten stehen beim Senden als Knopf über dem Empfängerfeld.</p></section></div></main>';
        }
        if ($zentral && !$c) return $o . '<section class="card dk-arbeit dk-buch">' . Ansicht::zurListe(self::u(['bereich' => 'buch'])) . '<p class="leerstand">' . Ansicht::ico('adressbuch') . ($liste ? 'Links einen Eintrag wählen.' : 'Noch keine Einträge mit Faxnummer.') . '</p>'
            . '<p class="dk-klein">Neue Empfänger tragen Sie bei den <a href="' . self::ZENTRAL . '?art=fest&amp;neu=1">festen Nummern</a> der Praxis ein.</p></section></div></main>';
        // Neuer Eintrag aus einem empfangenen Fax („Telefonnummer hinterlegen“): Name und Faxnummer kommen vorbelegt aus der Adresse.
        $vor = $neu ? ['name' => mb_substr(trim((string)($q['name'] ?? '')), 0, 80), 'nummer' => Faxen::nummer((string)($q['nummer'] ?? ''))] : [];
        $o .= '<section class="card dk-arbeit dk-buch">' . Ansicht::zurListe(self::u(['bereich' => 'buch'])) . '<h2>' . ($c ? dk_h($c['name']) : 'Neuer Eintrag') . '</h2>' . Ansicht::form('kontakt', $id,
            Ansicht::feld('Name', 'name', (string)($c['name'] ?? $vor['name'] ?? ''), 'maxlength="80" required') . Ansicht::feld('Faxnummer', 'nummer', Faxen::anzeige((string)($c['nummer'] ?? $vor['nummer'] ?? '')), 'maxlength="40" inputmode="tel" required placeholder="030 1234567"')
            . Ansicht::feld('Telefonnummer zum Anrufen (freiwillig)', 'telefon', Faxen::anzeige((string)($c['telefon'] ?? '')), 'maxlength="40" inputmode="tel" placeholder="030 1234560" title="„Absender anrufen“ an einem empfangenen Fax wählt diese Nummer, nie die Faxnummer."')
            . Ansicht::feld('Notiz (freiwillig)', 'notiz', (string)($c['notiz'] ?? ''), 'maxlength="200"')
            . self::symbolWahl((string)($c['symbol'] ?? ''))
            . '<label class="dk-haken"><input type="checkbox" name="favorit" value="1"' . ($c && (int)$c['favorit'] ? ' checked' : '') . '> Favorit ' . Ansicht::hilfe('Favoriten stehen beim Senden als Knopf über dem Empfängerfeld.') . '</label>'
            . '<button class="button primary">' . ($c ? 'Speichern' : 'Hinzufügen') . '</button>', 'dk-einstform');
        if ($c && $zentral) $o .= '<p class="dk-klein">Dieser Eintrag stammt aus dem früheren Fax-Telefonbuch und wird in das Verzeichnis der Praxis übernommen (dauert höchstens einige Minuten).</p>';
        if ($c) $o .= Ansicht::form('kontakt-loeschen', $id, '<button class="ib rot" title="Eintrag löschen" aria-label="Eintrag löschen" data-loeschen="Eintrag löschen?">' . Ansicht::ico('loeschen') . '</button>');
        return $o . '</section></div></main>';
    }

    /** Auswahl des Symbols im Telefonbuch: kleine Knöpfe mit Bild und Namen. */
    private static function symbolWahl(string $an): string {
        $o = '<fieldset class="dk-fs dk-symwahl"><legend>Symbol (freiwillig)</legend><div class="dk-symwahl-reihe">';
        foreach (Faxen::SYMBOLE as $s => $text) $o .= '<label><input type="radio" name="symbol" value="' . dk_h($s) . '"' . ($s === $an ? ' checked' : '') . '><span>' . ($s !== '' ? Ansicht::ico($s) : '') . dk_h($text) . '</span></label>';
        return $o . '</div></fieldset>';
    }

    /** Bereich „Fax“ der Einstellungen (nur Admin). */
    public static function einstellungen(\PraxisherzModul $k): string {
        $mail = Faxen::mailStand($k);
        $o = '<details class="fold" id="fax" data-symbol="fax"><summary><h2>Fax</h2>' . (Faxen::bereit() ? '<span class="tag ok">Telefonanlage verbunden</span>' : '<span class="tag warn">Modul Telefon fehlt</span>') . '</summary><div class="fold-body">'
            . '<p>Gefaxt wird über die Telefonanlage des Moduls Telefon (<a href="/telefon/einstellungen?b=rufnummern">Faxleitung wählen</a>). Empfangene Faxe erscheinen im Posteingang, gesendet wird unter „Ausgang“.</p>'
            . Ansicht::einstForm('fax-einst', Ansicht::haken('fax_ausland', 'Faxe ins Ausland erlauben', Speicher::wert('fax_ausland') === '1', 'Sonderrufnummern (0900, 0137, 0138, 019, 118) bleiben immer gesperrt.')
                . Ansicht::feld('Gesendete und fehlgeschlagene Faxe löschen nach Tagen (0 = nie)', 'fax_tage', Speicher::wert('fax_tage'), 'inputmode="numeric" maxlength="4"')
                . Ansicht::feld('E-Mail bei neuem Fax an (mehrere mit Komma; leer = keine)', 'fax_mail', implode(', ', Faxen::mailAdressen()), 'maxlength="400" placeholder="anmeldung@example.org"')
                . '<p class="dk-klein">Die E-Mail nennt nur die Anzahl, nie Absender oder Inhalt.' . ($mail && $mail['stand'] === 'fehler' ? ' <span class="tag err">Letzte E-Mail nicht verschickt: ' . dk_h((string)$mail['meldung']) . '</span> <a href="/verwaltung/verbindungen?v=mail">E-Mail-Versand prüfen</a>' : '') . '</p>'
                . '<button class="button secondary">Speichern</button>');
        $zeilen = '';
        $drucker = Faxen::drucker();
        for ($i = 0; $i < min(Faxen::MAX_DRUCKER, count($drucker) + 2); $i++) {
            $d = $drucker[$i] ?? ['name' => '', 'bezeichnung' => '', 'nummer' => '', 'sofort' => false];
            $zeilen .= '<tr><td><input name="drucker[' . $i . '][name]" value="' . dk_h($d['name']) . '" maxlength="39" placeholder="' . ($i === 0 ? 'vFax' : 'vFaxLabor') . '" aria-label="Druckername"></td>'
                . '<td><input name="drucker[' . $i . '][bezeichnung]" value="' . dk_h($d['bezeichnung']) . '" maxlength="60" aria-label="Bezeichnung"></td>'
                . '<td><input name="drucker[' . $i . '][nummer]" value="' . dk_h(Faxen::anzeige($d['nummer'])) . '" maxlength="40" inputmode="tel" aria-label="Feste Faxnummer"></td>'
                . '<td><input type="checkbox" name="drucker[' . $i . '][sofort]" value="1"' . ($d['sofort'] ? ' checked' : '') . ' aria-label="Sofort senden"></td></tr>';
        }
        return $o . '<h3>Faxdrucker ' . Ansicht::hilfe('Was am PC auf einen Faxdrucker gedruckt wird, erscheint als Entwurf im Ausgang. Ein Drucker mit fester Faxnummer belegt den Empfänger vor; mit „sofort“ wird ohne weiteren Klick gesendet (z. B. „vFaxLabor“).') . '</h3>'
            . Ansicht::einstForm('fax-drucker', '<div class="dk-tabelle"><table class="dk-drucker"><thead><tr><th>Name (beginnt mit ' . Faxen::VORSATZ . ')</th><th>Bezeichnung</th><th>Feste Faxnummer</th><th>Sofort</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
                . '<p class="dk-klein">Nach dem Speichern gleichen Sie die Drucker einmal ab: <a href="/verwaltung/drucker?bereich=virtuell">Virtuelle Drucker öffnen</a>. Leere Zeilen entfallen.</p><button class="button secondary">Speichern</button>')
            . '<h3>Ordner „Fax-Ausgang“</h3><p>Dateien (PDF, PNG, JPEG) im Netzwerkordner <strong>„Fax-Ausgang“</strong> dieses Servers werden zu Entwürfen (einschalten: <a href="/verwaltung/drucker#ablage">Praxis → Drucker → Ordner zum Ablegen</a>).</p>'
            . '<h3>E-Mail an Patienten</h3><p>Was am PC auf den Drucker <strong>„' . Patientenpost::DRUCKER . '“</strong> gedruckt oder in den Netzwerkordner <strong>„Patienten-Ausgang“</strong> gelegt wird, erscheint im Ausgang mit dem Weg „E-Mail an Patienten“. '
            . 'Verschickt wird verschlüsselt (ZIP oder PDF mit Passwort) über die E-Mail der Basis, das Passwort per SMS oder als Geburtsdatum (<a href="/verwaltung/verbindungen?v=mail">E-Mail einrichten</a>, <a href="/verwaltung/verbindungen?v=sms">SMS einrichten</a>).</p></div></details>';
    }
}
