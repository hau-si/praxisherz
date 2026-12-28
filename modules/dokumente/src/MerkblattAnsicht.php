<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Seite „Merkblätter“ (Reiter unter „Ausgang“): Liste mit Suche und Stern, Drucken mit einem Klick, oben der Patient für E-Mail und SMS, Pflegen für die Anmeldung. */
final class MerkblattAnsicht {
    /** Ändern und Hochladen: Posteingang (Anmeldung) oder Admin; ausgeben dürfen alle, die Dokumente nutzen. */
    public static function pflegen(): bool { return Ansicht::$r['eingang'] || Ansicht::$r['admin']; }

    private static function zeile(array $m, bool $druck, bool $bon, bool $offen, bool $qr, string $am = '', string $amBon = ''): string {
        $id = (int)$m['id'];
        $h = dk_h((string)$m['name']);
        $pdf = dk_h(Ansicht::u('/merkblaetter/datei/' . $id));
        $o = '<li class="dk-mb' . ($offen ? ' offen' : '') . '" id="m' . $id . '" data-suche="' . dk_h($m['name'] . ' ' . $m['stichwoerter']) . '">'
            . Ansicht::form('merkblatt-stern', $id, '<input type="hidden" name="art" value="' . ($m['stern'] ? '0' : '1') . '"><button class="ib dk-mbstern' . ($m['stern'] ? ' an' : '') . '" aria-pressed="' . ($m['stern'] ? 'true' : 'false') . '" title="' . ($m['stern'] ? 'Aus meinen Favoriten nehmen' : 'Zu meinen Favoriten') . '" aria-label="' . ($m['stern'] ? 'Aus meinen Favoriten nehmen: ' : 'Zu meinen Favoriten: ') . $h . '">' . Ansicht::ico($m['stern'] ? 'stern-voll' : 'stern') . '</button>', 'inline')
            . '<span class="dk-mbname"><a href="' . $pdf . '" target="_blank" rel="noopener" title="Ansehen">' . $h . '</a><small>' . ($m['stichwoerter'] !== '' ? dk_h((string)$m['stichwoerter']) . ' · ' : '') . (int)$m['seiten'] . ((int)$m['seiten'] === 1 ? ' Seite' : ' Seiten') . ($m['link'] !== '' ? ' · auch per SMS und QR-Code' : '') . '</small></span><span class="dk-mbknoepfe">'
            . ($druck ? Ansicht::form('merkblatt-drucken', $id, '<button class="button secondary small mit-icon"' . ($am !== '' ? ' title="Druckt' . dk_h($am) . '"' : '') . ' aria-label="Drucken: ' . $h . '">' . Ansicht::ico('drucken') . 'Drucken</button>', 'inline') : '')
            // QR-Code zum Scannen am Bildschirm, mit Bondrucker auch zum Mitgeben; dafür muss das Merkblatt eine Adresse im Internet haben
            . ($m['link'] === '' ? '<button class="button secondary small mit-icon" disabled title="Dafür braucht das Merkblatt einen Link (Ändern → Link)">' . Ansicht::ico('qr') . 'QR-Code</button>'
                : '<a class="button secondary small mit-icon" href="' . dk_h(Ansicht::u('/merkblaetter', ['qr' => $qr ? '' : $id])) . '#m' . $id . '" aria-label="' . ($qr ? 'QR-Code schließen: ' : 'QR-Code zeigen: ') . $h . '" aria-expanded="' . ($qr ? 'true' : 'false') . '">' . Ansicht::ico('qr') . 'QR-Code</a>');
        if (self::pflegen()) $o .= '<a class="ib" href="' . dk_h(Ansicht::u('/merkblaetter', ['m' => $offen ? '' : $id])) . '#m' . $id . '" title="' . ($offen ? 'Schließen' : 'Ändern') . '" aria-label="' . ($offen ? 'Schließen: ' : 'Ändern: ') . $h . '"' . ($offen ? ' aria-expanded="true"' : '') . '>' . Ansicht::ico($offen ? 'schliessen' : 'bearbeiten') . '</a>'
            . Ansicht::form('merkblatt-loeschen', $id, '<button class="ib rot" data-loeschen="Merkblatt löschen?" title="Löschen" aria-label="Löschen: ' . $h . '">' . Ansicht::ico('loeschen') . '</button>', 'inline');
        $o .= '</span>';
        if ($qr && $m['link'] !== '') $o .= '<div class="dk-mbqr"><img src="' . dk_h(Ansicht::u('/merkblaetter/qr/' . $id)) . '" width="260" height="260" alt="QR-Code zu ' . $h . '"><div><p>Mit der Kamera des Handys scannen.</p>'
            . ($bon ? Ansicht::form('merkblatt-bon', $id, '<button class="button secondary mit-icon"' . ($amBon !== '' ? ' title="Druckt' . dk_h($amBon) . '"' : '') . '>' . Ansicht::ico('drucken') . 'Auf Bon drucken</button>', 'inline') : '') . '</div></div>';
        if ($offen && self::pflegen()) $o .= '<div class="dk-mbform">' . Ansicht::form('merkblatt-speichern', $id, '<label>Name<input name="name" maxlength="80" required value="' . $h . '"></label>'
            . '<label>Stichwörter <small>zum Suchen, zum Beispiel: Rücken, Übungen</small><input name="stichwoerter" maxlength="200" value="' . dk_h((string)$m['stichwoerter']) . '"></label>'
            . '<label>Link <small>freiwillig: dann geht es auch per SMS und als QR-Code</small><input type="url" name="link" maxlength="200" placeholder="https://www.example.org/merkblatt" value="' . dk_h((string)$m['link']) . '" aria-describedby="dk-mblink' . $id . '"></label>'
            . '<p class="dk-klein" id="dk-mblink' . $id . '">Die Adresse steht lesbar in der SMS. Verrät sie das Thema, besser E-Mail oder Druck.</p>'
            . '<button class="button primary">Speichern</button>')
            . '<label class="button dk-mbneu">' . Ansicht::ico('plus') . 'Neue Fassung der Datei<input class="dk-datei" type="file" accept="application/pdf,.pdf" data-dk-hochladen="' . dk_h(Ansicht::u('/merkblaetter/hochladen', ['id' => $id])) . '" data-dk-danach="mb-ersetzt"></label></div>';
        return $o . '</li>';
    }

    public static function seite(string $meldung, array $q, \PraxisherzModul $k): string {
        try { Merkblatt::abgleichen($k); } catch (\Throwable) { /* kommt mit dem Dienst */ }
        Ansicht::$zurueck = Ansicht::u('/merkblaetter');
        $liste = Merkblatt::alle(Ansicht::$login);
        $offen = is_string($q['m'] ?? null) && ctype_digit($q['m']) ? (int)$q['m'] : 0;
        $druck = Merkblatt::drucker($k) !== '';
        $bon = Merkblatt::bondrucker($k) !== '';
        $qr = is_string($q['qr'] ?? null) && ctype_digit($q['qr']) ? (int)$q['qr'] : 0;
        $o = Ansicht::kopfzeile('/merkblaetter', Dokumente::zahlen(Ansicht::$login)) . $meldung;
        // Kopf der Seite: der Patient dieses Tabs oder die Suche (dokumente.js); ohne Merkblätter gibt es nichts auszugeben
        if ($liste) $o .= '<div class="pk-platz dk-pk" data-dk-mbpatient></div>';
        $o .= Ansicht::ausgangReiter(true) . ($liste ? '<p class="dk-klein" data-dk-mbhinweis>Per E-Mail oder SMS: oben den Patienten wählen, dann ' . Ansicht::ico('dokument') . ' „Merkblatt geben“ in seiner Karte. Drucken geht auch ohne.</p>' : '');
        foreach (Merkblatt::gescheitert() as $v) $o .= '<div class="error dk-mbfehler" role="alert"><span><strong>„' . dk_h((string)$v['name']) . '“ ging nicht hinaus</strong> (' . Merkblatt::WEGE[$v['weg']] . ', ' . dk_h(Ansicht::zeit((int)$v['zeit'])) . ', ' . dk_h((string)$v['wer_name']) . '). ' . dk_h((string)$v['meldung']) . '</span>'
            . Ansicht::form('merkblatt-geklaert', (int)$v['id'], '<button class="button secondary small">Erledigt</button>', 'inline') . '</div>';
        $o .= '<section class="card dk-mbliste"><div class="kartenkopf"><h2>Merkblätter Ihrer Praxis</h2>' . (self::pflegen() ? '<label class="ib haupt" title="Merkblatt hochladen (PDF)" aria-label="Merkblatt hochladen">' . Ansicht::ico('plus') . '<input class="dk-datei" type="file" accept="application/pdf,.pdf" multiple data-dk-hochladen="' . dk_h(Ansicht::u('/merkblaetter/hochladen')) . '" data-dk-danach="mb-neu"></label>' : '') . '</div><p class="dk-klein" data-dk-hochstand role="status" hidden></p>';
        if (!$druck && $liste) $o .= '<p class="dk-klein">Zum Drucken mit einem Klick fehlt der Bürodrucker' . (Ansicht::$r['admin'] ? ' (<a href="/verwaltung/drucker">Einrichtung → Drucker</a>)' : ' (Einrichtung → Drucker, bitte den Admin fragen)') . '. Bis dahin: Namen antippen und im Browser drucken.</p>';
        if (!$liste) return $o . '<p class="leerstand">' . (self::pflegen() ? 'Noch keine Merkblätter. Mit dem Plus laden Sie Ihre eigenen PDF-Dateien hoch, zum Beispiel eine Übungsanleitung.' : 'Noch keine Merkblätter. Die Anmeldung kann welche hochladen.') . '</p></section>';
        if (count($liste) > 6) $o .= '<input type="search" class="dk-mbsuche" data-filtert="#dk-mbs" placeholder="Merkblatt suchen" aria-label="Merkblatt suchen">';
        $o .= '<ul id="dk-mbs" class="dk-mbs">';
        foreach ($liste as $m) $o .= self::zeile($m, $druck, $bon, (int)$m['id'] === $offen, (int)$m['id'] === $qr, $k->amDrucker('buero'), $k->amDrucker('bon'));
        return $o . '</ul></section>';
    }
}
