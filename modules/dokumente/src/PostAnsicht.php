<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/** Einstellungen → E-Mail und KIM: Liste der Postfächer mit Zustand, Formular zum Anlegen und Ändern. Passwörter werden nie angezeigt. */
final class PostAnsicht {
    public const MELDUNGEN = ['post-ok' => 'Postfach gespeichert. Die Verbindung ist in Ordnung.', 'post-aus' => 'Postfach gespeichert (ausgeschaltet, nicht geprüft).',
        'post-geprueft' => 'Die Verbindung ist in Ordnung.', 'post-weg' => 'Postfach entfernt. Schon übernommene Dokumente bleiben.',
        'post-teil' => 'Als erledigt vermerkt. Die Nachrichten bleiben im Postfach (sie werden nie gelöscht).'];

    private static function wahl(string $text, string $name, array $werte, string $gewaehlt): string {
        $o = '';
        foreach ($werte as $w => $t) $o .= '<option value="' . dk_h((string)$w) . '"' . ((string)$w === $gewaehlt ? ' selected' : '') . '>' . dk_h($t) . '</option>';
        return '<label class="dk-feld"><span>' . dk_h($text) . '</span><select name="' . $name . '">' . $o . '</select></label>';
    }

    private static function zustand(array $p): string {
        if (!$p['an']) return '<span class="tag">aus</span>';
        $st = $p['stand'];
        if (!$st) return '<span class="tag warn">noch nicht abgerufen</span>';
        if (empty($st['ok'])) return '<span class="tag err">Fehler</span>';
        return '<span class="tag ok">an</span>';
    }

    private static function zeile(array $p): string {
        $st = $p['stand'];
        $text = $p['art'] === 'kim' ? $p['adresse'] : $p['nutzer'] . ' · ' . $p['host'];
        $stand = '';
        if ($st) {
            $stand = empty($st['ok']) ? '<span class="dk-post-fehler">' . dk_h((string)($st['meldung'] ?? 'Fehler')) . '</span> (' . dk_h(Ansicht::zeit((int)($st['zeit'] ?? 0))) . ')'
                : 'Zuletzt abgerufen ' . dk_h(Ansicht::zeit((int)($st['zeit'] ?? 0))) . ((int)($st['zuletzt'] ?? 0) > 0 ? ' · letztes Dokument ' . dk_h(Ansicht::zeit((int)$st['zuletzt'])) : ' · noch kein Dokument');
        }
        $teil = Post::unvollstaendig()[$p['id']] ?? 0;
        if ($teil > 0) $stand .= ($stand !== '' ? '<br>' : '') . '<span class="dk-post-fehler">' . ($teil === 1 ? '1 Nachricht' : $teil . ' Nachrichten')
            . ' nicht vollständig übernommen</span> (zu viele oder zu große Anhänge) – bitte im Postfach von Hand ansehen; sie werden nicht gelöscht. '
            . Ansicht::form('post-teil', 0, '<input type="hidden" name="post" value="' . $p['id'] . '"><button class="link" type="submit">Erledigt</button>', 'inline');
        return '<li class="dk-post-zeile"><div><strong>' . dk_h($p['name']) . '</strong> <span class="tag">' . Post::ARTEN[$p['art']] . '</span> ' . self::zustand($p)
            . '<br><small class="dk-klein">' . dk_h($text) . ($p['loeschen'] ? ' · löscht Übernommenes' : '') . '</small>' . ($stand !== '' ? '<br><small class="dk-klein">' . $stand . '</small>' : '') . '</div>'
            . '<div class="dk-post-knoepfe">' . Ansicht::form('post-pruefen', 0, '<input type="hidden" name="post" value="' . $p['id'] . '"><button class="ib" title="Verbindung prüfen" aria-label="Verbindung prüfen">' . Ansicht::ico('aktualisieren') . '</button>', 'inline')
            . '<a class="ib" href="' . dk_h(Ansicht::u('/einstellungen', ['post' => $p['id']])) . '#post" title="Bearbeiten" aria-label="Bearbeiten">' . Ansicht::ico('bearbeiten') . '</a>'
            . Ansicht::form('post-entfernen', 0, '<input type="hidden" name="post" value="' . $p['id'] . '"><button class="ib rot" data-loeschen="Postfach entfernen?" title="Postfach entfernen" aria-label="Postfach entfernen">' . Ansicht::ico('loeschen') . '</button>', 'inline')
            . '</div></li>';
    }

    private static function formular(array $p): string {
        $neu = $p['id'] === '';
        $kim = $p['art'] === 'kim';
        $pw = '<label class="dk-feld"><span>' . ($kim ? 'Passwort des KIM-Kontos' : 'Passwort (bei manchen Anbietern ein App-Passwort)') . '</span><input type="password" name="passwort" autocomplete="new-password" maxlength="300"'
            . ($neu ? ($kim ? ' placeholder="leer lassen, wenn es keins gibt"' : ' required') : ' placeholder="unverändert"') . '></label>'
            . ($kim ? '<p class="dk-klein">Bei kv.dox ist das Passwort freiwillig. Gibt es keins, das Feld leer lassen.</p>' : '')
            . ($kim && !$neu && $p['passwort'] !== '' ? Ansicht::haken('ohne_passwort', 'Ohne Passwort abrufen (gespeichertes Passwort löschen)', false) : '');
        $f = '<input type="hidden" name="post" value="' . dk_h($p['id']) . '"><input type="hidden" name="art" value="' . $p['art'] . '"><input type="hidden" name="wahl" value="' . ($neu ? 'neu-' . $p['art'] : dk_h($p['id'])) . '">'
            . Ansicht::feld('Name in Praxisherz', 'name', $neu ? '' : (string)$p['name'], 'maxlength="40" placeholder="' . ($kim ? 'KIM' : 'E-Mail / eFax') . '"');
        if ($kim) {
            $f .= Ansicht::feld('KIM-Adresse der Praxis', 'adresse', (string)$p['adresse'], 'maxlength="120" required spellcheck="false" placeholder="praxis.beispiel@kv.dox.kim.telematik"')
                . Ansicht::feld('Mailserver des KIM-Anbieters mit Port', 'fachdienst', (string)$p['fachdienst'], 'maxlength="120" required spellcheck="false" placeholder="' . Post::KVDOX_POP3 . '"')
                . '<p class="dk-klein">Der Server des Anbieters in der TI, nicht das Clientmodul (bei kv.dox: ' . Post::KVDOX_POP3 . '). In T2med steht er im POP3-Benutzernamen zwischen dem ersten und dem zweiten „#“.</p>'
                . '<div class="dk-drei">' . Ansicht::feld('Mandant', 'mandant', (string)$p['mandant'], 'maxlength="64" required spellcheck="false"')
                . Ansicht::feld('Client-System', 'client', (string)$p['client'], 'maxlength="64" required spellcheck="false"')
                . Ansicht::feld('Arbeitsplatz', 'platz', (string)$p['platz'], 'maxlength="64" required spellcheck="false"') . '</div>'
                . '<p class="dk-klein">Mandant, Client-System und Arbeitsplatz sind der Aufrufkontext des Konnektors: genau so eintragen wie dort (Groß- und Kleinschreibung). Sie können die Angaben verwenden, mit denen T2med KIM abruft; sonst nennt sie Ihr IT-Dienstleister.</p>'
                . $pw
                . '<div class="dk-zwei">' . Ansicht::feld('Adresse des KIM-Clientmoduls im Praxisnetz', 'host', (string)$p['host'], 'maxlength="120" required spellcheck="false" placeholder="192.0.2.10"')
                . Ansicht::feld('POP3-Port des Clientmoduls', 'port', (string)$p['port'], 'inputmode="numeric" maxlength="5" required') . '</div>'
                . '<h4 id="kim-senden">Senden per KIM (freiwillig)</h4><div class="dk-zwei">'
                . Ansicht::feld('SMTP-Port des Clientmoduls', 'smtp_port', (int)$p['smtp_port'] > 0 ? (string)$p['smtp_port'] : '', 'inputmode="numeric" maxlength="5" placeholder="leer = nicht senden"')
                . Ansicht::feld('Mailserver des Anbieters für den Versand mit Port', 'smtp_fachdienst', (string)$p['smtp_fachdienst'], 'maxlength="120" spellcheck="false" placeholder="Server:Port"') . '</div>'
                . '<p class="dk-klein">Mit beiden Angaben gibt es im Ausgang den Weg „Per KIM“. Beides steht in T2med in den KIM-Einstellungen: der SMTP-Port beim Clientmodul, der Mailserver im SMTP-Benutzernamen zwischen dem ersten und dem zweiten „#“. '
                . 'Der Versand ist noch nicht an einem echten Clientmodul geprüft – bitte zuerst an die eigene KIM-Adresse senden.</p>';
        } else {
            $f .= '<div class="dk-zwei">' . self::wahl('Protokoll', 'protokoll', ['imap' => 'IMAP (empfohlen)', 'pop3' => 'POP3'], (string)$p['protokoll'])
                . Ansicht::feld('Ordner (nur IMAP)', 'ordner', (string)$p['ordner'], 'maxlength="80"') . '</div>'
                . '<div class="dk-zwei">' . Ansicht::feld('Server', 'host', (string)$p['host'], 'maxlength="120" required spellcheck="false" placeholder="imap.example.org"')
                . Ansicht::feld('Port (IMAP 993, POP3 995)', 'port', (string)$p['port'], 'inputmode="numeric" maxlength="5" required') . '</div>'
                . Ansicht::feld('Benutzername (meist die vollständige E-Mail-Adresse)', 'nutzer', (string)$p['nutzer'], 'maxlength="120" required spellcheck="false" autocomplete="off" placeholder="eingang@example.org"')
                . $pw;
        }
        $f .= self::wahl('Verschlüsselung', 'sicher', Post::SICHER, (string)$p['sicher']);
        if ($p['gesehen'] !== '') $f .= '<div class="dk-post-zert"><p>Der Server zeigt ein Zertifikat, das nicht öffentlich beglaubigt ist' . ($kim ? ' (beim KIM-Clientmodul üblich)' : '') . '. Abdruck (SHA-256):</p><code>' . dk_h(Post::abdruckText((string)$p['gesehen'])) . '</code>'
            . Ansicht::haken('vertrauen', 'Diesem Zertifikat vertrauen', false, 'Vergleichen Sie den Abdruck mit der Anzeige am Clientmodul bzw. mit den Angaben Ihres IT-Dienstleisters. Praxisherz verbindet sich danach nur noch mit genau diesem Zertifikat.') . '</div>';
        elseif ($p['abdruck'] !== '') $f .= '<div class="dk-post-zert"><p>Gemerktes Zertifikat des Servers (SHA-256):</p><code>' . dk_h(Post::abdruckText((string)$p['abdruck'])) . '</code>' . Ansicht::haken('misstrauen', 'Gemerktes Zertifikat vergessen', false) . '</div>';
        $f .= Ansicht::haken('an', 'Dieses Postfach abrufen (jede Minute)', $neu ? true : (bool)$p['an'])
            . Ansicht::haken('loeschen', $kim ? 'Befunde nach der Übernahme im KIM-Postfach löschen (damit T2med sie nicht noch einmal abruft)' : 'Nachricht nach der Übernahme vom Server löschen', (bool)$p['loeschen'], $kim
                ? 'KIM kennt keine Markierung „abgerufen“ – nur Löschen verhindert, dass T2med denselben Befund noch einmal holt. Gelöscht werden nur Arztbriefe und KIM-Mails, aus denen ein Dokument im Posteingang entstanden ist. '
                    . 'Rückmeldungen (eAU, eEB, Abrechnung), DMP, Labordaten und alles mit anderer Dienstkennung bleiben unberührt für T2med liegen.'
                : 'Nur einschalten, wenn das Postfach allein für Praxisherz da ist. Gelöscht werden nur Nachrichten, aus denen ein Dokument übernommen wurde.');
        if (!$kim) $f .= Ansicht::haken('anliegen', 'Nachrichten als Anliegen ins Telefon geben (E-Mails von Patienten)', !empty($p['anliegen']),
            'Die Nachricht erscheint mit ihrem Text bei den Anliegen im Modul Telefon – dort wird sie dem Patienten zugeordnet und beantwortet. Anhänge (PDF, Bilder) kommen von dort mit einem Klick in den Posteingang. '
            . 'Ohne Haken kommen wie bisher nur die Anhänge in den Posteingang. Braucht das Modul Telefon.' . (Anliegen::moeglich() ? '' : ' Das Telefon ist noch nicht bereit: Solange landet alles im Posteingang.'));
        if (!$kim) {
            $gefunden = (string)$p['spam_ort'] !== '' && (string)$p['spam_ordner'] === '' ? ' Gefunden: „' . (string)$p['spam_ort'] . '“.' : '';
            $f .= '<h4 id="post-spam">Spamordner des Postfachs (nur IMAP, mit Anliegen)</h4>'
                . Ansicht::haken('spam_abruf', 'Spamordner mit abrufen und im E-Mail-Archiv unter „Spam“ zeigen', !empty($p['spam_abruf']),
                    'Nur lesen: Praxisherz löscht dort nichts. Was der Spamfilter des Anbieters aussortiert hat, steht im E-Mail-Archiv im Ordner „Spam“ und im Telefon bei den Spam-Anliegen. '
                    . 'Mit „Kein Spam“ bzw. in einen anderen Ordner gelegt kommt eine E-Mail von dort zurück.')
                . Ansicht::haken('spam_lernen', 'Als Spam markierte E-Mails auch auf dem Server in den Spamordner legen', !empty($p['spam_lernen']),
                    'Damit lernt der Spamfilter des Anbieters mit. „Kein Spam“ legt die E-Mail dort zurück in den Ordner oben. Gilt für E-Mails, die ab dieser Version abgerufen wurden; '
                    . 'ausgeführt wird es beim nächsten Abruf, der Verlauf der E-Mail zeigt es.')
                . Ansicht::feld('Name des Spamordners', 'spam_ordner', (string)$p['spam_ordner'], 'maxlength="80" spellcheck="false" placeholder="leer = selbst suchen (Spam, Junk …)"')
                . ($gefunden !== '' || (string)$p['spam_meldung'] !== '' ? '<p class="dk-klein">' . dk_h(trim($gefunden . ((string)$p['spam_meldung'] !== '' ? ' Letzter Abruf des Spamordners: ' . (string)$p['spam_meldung'] : ''))) . '</p>' : '');
        }
        if ($neu) $f .= Ansicht::haken('alles', 'Auch Nachrichten übernehmen, die jetzt schon im Postfach liegen', false, 'Ohne Haken kommt nur, was ab jetzt eingeht.');
        $f .= '<div class="dk-zeile"><button class="button primary">Speichern und prüfen</button> <a class="button secondary" href="' . dk_h(Ansicht::u('/einstellungen')) . '#post">Abbrechen</a></div>';
        return '<section class="card dk-post-form"><h3>' . ($neu ? ($kim ? 'KIM hinzufügen' : 'E-Mail-Postfach hinzufügen') : dk_h($p['name']) . ' bearbeiten') . '</h3>' . Ansicht::einstForm('post-speichern', $f) . '</section>';
    }

    /** $wahl: '' (Liste), „neu-email“, „neu-kim“ oder die Kennung eines Postfachs. */
    /** Schutz der abgerufenen Nachrichten: Virenprüfung (ClamAV, wenn installiert) und der lernende Spamfilter der E-Mail-Anliegen. */
    private static function schutz(): string {
        $art = Virenscan::art();
        $v = Virenscan::stand();
        $s = Spamfilter::stand();
        $viren = $art === '' ? '<span class="tag">nicht eingerichtet</span> Gefährliche Dateiarten werden trotzdem nie angenommen. Ein Admin richtet den Virenschutz mit einem Klick ein: <a href="/verwaltung/sicherheit?bereich=viren">Einrichtung → Sicherheit → Virenschutz</a>.'
            : '<span class="tag ok">aktiv</span> ' . ($art === 'dienst' ? 'ClamAV prüft jeden Anhang.' : 'ClamAV prüft jeden Anhang (ohne den Dienst dauert das je Datei bis zu einer halben Minute).')
                . ($v['zahl'] > 0 ? ' Bisher ' . $v['zahl'] . ($v['zahl'] === 1 ? ' Anhang' : ' Anhänge') . ' abgewiesen, zuletzt ' . dk_h(date('d.m.Y', $v['zeit'])) . '.' : '');
        $spam = ($s['aktiv'] ? '<span class="tag ok">lernt mit</span> ' : '<span class="tag">lernt noch</span> ')
            . 'Bisher ' . $s['spam'] . ' Spam und ' . $s['gut'] . ' erwünschte Nachrichten gelernt' . ($s['aktiv'] ? '.' : ' – er wirkt ab je ' . Spamfilter::MINDEST . '.');
        return '<div class="dk-post-schutz"><p><strong>Virenprüfung:</strong> ' . $viren
            . Ansicht::hilfe('Einrichten unter Einrichtung → Sicherheit → Virenschutz (ein Klick, ClamAV ist frei und kostet nichts). Danach prüft Praxisherz jeden Anhang von selbst, bevor er in den Posteingang oder ins Telefon kommt. Befallene Anhänge werden gelöscht; die Nachricht bleibt im Postfach.') . '</p>'
            . '<p><strong>Spamfilter der E-Mail-Anliegen:</strong> ' . $spam
            . Ansicht::hilfe('Der Filter lernt aus Ihren Entscheidungen im Telefon: „Als Spam einordnen“ und gelöschter Spam zählen als Spam; „Kein Spam“, beantwortete und erledigte Nachrichten als erwünscht. Gespeichert werden keine Texte, nur Prüfwerte.') . '</p></div>';
    }

    public static function fold(string $wahl): string {
        $alle = Post::alle();
        $an = count(array_filter($alle, fn($p) => $p['an']));
        $fehler = count(array_filter($alle, fn($p) => $p['an'] && $p['stand'] && empty($p['stand']['ok'])));
        $marke = $fehler ? '<span class="tag err">Fehler</span>' : ($an ? '<span class="tag ok">' . $an . ' an</span>' : '<span class="tag">aus</span>');
        $form = '';
        if ($wahl === 'neu-email' || $wahl === 'neu-kim') $form = count($alle) < Post::MAX ? self::formular(Post::leer(substr($wahl, 4))) : '';
        elseif ($wahl !== '' && ($p = Post::eins($wahl))) $form = self::formular($p);
        $liste = '';
        foreach ($alle as $p) $liste .= self::zeile($p);
        return '<details class="fold" id="post"' . ($wahl !== '' ? ' open' : '') . '><summary><h2>E-Mail und KIM</h2>' . $marke . '</summary><div class="fold-body">'
            . '<p>Praxisherz ruft Postfächer jede Minute ab und legt PDF- und Bildanhänge in den Posteingang – wie Faxe und gescannte Post. Nachrichten ohne solchen Anhang bleiben unberührt. Es wird nur empfangen, nichts gesendet.</p>'
            . ($liste !== '' ? '<ul class="dk-post-liste">' . $liste . '</ul>' : '<p class="leerstand">Noch kein Postfach eingerichtet.</p>')
            . ($form !== '' ? $form : (count($alle) < Post::MAX ? '<p class="dk-zeile"><a class="button secondary mit-icon" href="' . dk_h(Ansicht::u('/einstellungen', ['post' => 'neu-email'])) . '#post">' . Ansicht::ico('plus') . 'E-Mail-Postfach hinzufügen</a> '
                . '<a class="button secondary mit-icon" href="' . dk_h(Ansicht::u('/einstellungen', ['post' => 'neu-kim'])) . '#post">' . Ansicht::ico('plus') . 'KIM hinzufügen</a></p>' : ''))
            . self::schutz()
            . '<details class="dk-auf"><summary>Was Sie dafür brauchen</summary><div class="dk-post-hilfe">'
            . '<h4>E-Mail und eFax</h4><p>Am besten ein Postfach nur für diesen Zweck (z. B. eingang@…). Server, Port und Zugangsdaten nennt Ihr E-Mail-Anbieter. '
            . 'Für eFax stellen Sie im Kundenportal des Faxanbieters die Weiterleitung eingehender Faxe als PDF an dieses Postfach ein. '
            . 'Postfächer bei Microsoft 365 gehen so nicht (Microsoft erlaubt dort keine Anmeldung mit Passwort mehr).</p>'
            . '<h4>KIM</h4><p>Praxisherz holt die Nachrichten beim KIM-Clientmodul im Praxisnetz ab (z. B. von kv.dox); das Clientmodul entschlüsselt sie über Konnektor und Praxisausweis. '
            . 'Nötig sind: KIM-Adresse und Passwort, der Mailserver des Anbieters mit Port, die Adresse und der POP3-Port des Clientmoduls und der Aufrufkontext des Konnektors.</p>'
            . '<p><strong>Ruft auch T2med dieses KIM-Postfach ab:</strong> Praxisherz übernimmt nur Befunde (Arztbriefe und KIM-Mails mit PDF oder Bild) und löscht sie danach im Postfach, '
            . 'damit sie in T2med nicht doppelt ankommen (Haken „Befunde … löschen“). Rückmeldungen zur eAU und eEB, Abrechnung, DMP, Labordaten (LDT) und Nachrichten mit anderer Dienstkennung lässt Praxisherz liegen; die holt T2med wie bisher. '
            . 'Praxisherz muss vor T2med abrufen: Stellen Sie in T2med das Abrufintervall für KIM auf einige Minuten. Was T2med vorher abholt, kommt dort an und zusätzlich im Posteingang.</p></div></details>'
            . '</div></details>';
    }
}
