<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Einstellungen → Postfächer abrufen: Zustand der Postfächer und was mit ihren Nachrichten geschieht. Die Zugänge (Server, Passwort) stehen seit
 * 21.12.2026 in der Basis unter Einrichtung → Verbindungen; hier führen Links genau dorthin (Post::basisLink).
 */
final class PostAnsicht {
    public const MELDUNGEN = ['post-ok' => 'Gespeichert.', 'post-teil' => 'Als erledigt vermerkt. Die Nachrichten bleiben im Postfach (sie werden nie gelöscht).'];

    private static function zustand(array $p): string {
        if (!$p['an']) return '<span class="tag">aus</span>';
        $st = $p['stand'];
        if (!$st) return '<span class="tag warn">noch nicht abgerufen</span>';
        if (!empty($st['belegt'])) return '<span class="tag warn">gerade belegt</span>';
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
        $teil = Post::ansehenText(Post::ansehen()[$p['id']] ?? []);
        if ($teil) $stand .= ($stand !== '' ? '<br>' : '') . '<span class="dk-post-fehler">' . dk_h(implode('; ', $teil)) . '</span>. Bitte im Postfach' . ($p['art'] === 'kim' ? ' oder in T2med' : '') . ' von Hand ansehen; gelöscht wird davon nichts. '
            . Ansicht::form('post-teil', 0, '<input type="hidden" name="post" value="' . $p['id'] . '"><button class="link" type="submit">Erledigt</button>', 'inline');
        return '<li class="dk-post-zeile"><div><strong>' . dk_h($p['name']) . '</strong> <span class="tag">' . Post::ARTEN[$p['art']] . '</span> ' . self::zustand($p)
            . '<br><small class="dk-klein">' . dk_h($text) . ($p['loeschen'] ? ' · löscht Übernommenes' : '') . '</small>' . ($stand !== '' ? '<br><small class="dk-klein">' . $stand . '</small>' : '') . '</div>'
            . '<div class="dk-post-knoepfe"><a class="ib" href="' . dk_h(Ansicht::u('/einstellungen', ['post' => $p['id']])) . '#post" title="Was mit den Nachrichten geschieht" aria-label="Was mit den Nachrichten geschieht">' . Ansicht::ico('bearbeiten') . '</a>'
            . '<a class="ib" href="' . dk_h(Post::basisLink($p['art'], $p['id'])) . '" title="Zugang ändern (Einrichtung → Verbindungen)" aria-label="Zugang ändern (Einrichtung → Verbindungen)">' . Ansicht::ico('schluessel') . '</a></div></li>';
    }

    /** Was mit den Nachrichten eines Postfachs geschieht (nichts zum Zugang). */
    private static function formular(array $p): string {
        $kim = $p['art'] === 'kim';
        $f = '<input type="hidden" name="post" value="' . dk_h($p['id']) . '"><input type="hidden" name="wahl" value="' . dk_h($p['id']) . '">'
            . Ansicht::haken('loeschen', $kim ? 'Befunde nach der Übernahme im KIM-Postfach löschen (damit T2med sie nicht noch einmal abruft)' : 'Nachricht nach der Übernahme vom Server löschen', (bool)$p['loeschen'], $kim
                ? 'KIM kennt keine Markierung „abgerufen“ – nur Löschen verhindert, dass T2med denselben Befund noch einmal holt. Gelöscht werden nur Arztbriefe und KIM-Mails, die vollständig im Posteingang liegen. Hat eine Nachricht weitere Anhänge (zum Beispiel Word oder XML) oder ist ihre Signatur nicht gültig, bleibt sie im Postfach. '
                    . 'Rückmeldungen (eAU, eEB, Abrechnung), DMP, Labordaten und alles mit anderer Dienstkennung bleiben unberührt für T2med liegen.'
                : 'Nur einschalten, wenn das Postfach allein für Praxisherz da ist. Gelöscht werden nur Nachrichten, die vollständig übernommen wurden; mit weiteren Anhängen (zum Beispiel Word) bleiben sie im Postfach.');
        if (!$kim) $f .= Ansicht::haken('anliegen', 'Nachrichten als Anliegen ins Telefon geben (E-Mails von Patienten)', !empty($p['anliegen']),
            'Die Nachricht erscheint mit ihrem Text bei den Anliegen im Modul Telefon – dort wird sie dem Patienten zugeordnet und beantwortet. Anhänge (PDF, Bilder) kommen von dort mit einem Klick in den Posteingang. '
            . 'Ohne Haken kommen wie bisher nur die Anhänge in den Posteingang. Braucht das Modul Telefon.')
            . (Anliegen::moeglich() ? '' : '<p class="dk-klein">Dafür fehlt das Modul Telefon. Bis dahin kommen nur die Anhänge in den Posteingang. ' . dk_modul()->ziel('modul', 'telefon', 'Telefon installieren') . '</p>');
        if (!$kim && $p['protokoll'] === 'imap') {
            $gefunden = (string)$p['spam_ort'] !== '' && (string)$p['spam_ordner'] === '' ? ' Gefunden: „' . (string)$p['spam_ort'] . '“.' : '';
            $f .= '<h4 id="post-spam">Spamordner des Postfachs (mit Anliegen)</h4>'
                . Ansicht::haken('spam_abruf', 'Spamordner mit abrufen und im E-Mail-Archiv unter „Spam“ zeigen', !empty($p['spam_abruf']),
                    'Nur lesen: Praxisherz löscht dort nichts. Was der Spamfilter des Anbieters aussortiert hat, steht im E-Mail-Archiv im Ordner „Spam“ und im Telefon bei den Spam-Anliegen. '
                    . 'Mit „Kein Spam“ bzw. in einen anderen Ordner gelegt kommt eine E-Mail von dort zurück.')
                . Ansicht::haken('spam_lernen', 'Als Spam markierte E-Mails auch auf dem Server in den Spamordner legen', !empty($p['spam_lernen']),
                    'Damit lernt der Spamfilter des Anbieters mit. „Kein Spam“ legt die E-Mail dort zurück in den Ordner oben. Gilt für E-Mails, die ab dieser Version abgerufen wurden; '
                    . 'ausgeführt wird es beim nächsten Abruf, der Verlauf der E-Mail zeigt es.')
                . Ansicht::feld('Name des Spamordners', 'spam_ordner', (string)$p['spam_ordner'], 'maxlength="80" spellcheck="false" placeholder="leer = selbst suchen (Spam, Junk …)"')
                . ($gefunden !== '' || (string)$p['spam_meldung'] !== '' ? '<p class="dk-klein">' . dk_h(trim($gefunden . ((string)$p['spam_meldung'] !== '' ? ' Letzter Abruf des Spamordners: ' . (string)$p['spam_meldung'] : ''))) . '</p>' : '');
        }
        $f .= '<div class="dk-zeile"><button class="button primary">Speichern</button> <a class="button secondary" href="' . dk_h(Post::basisLink($p['art'], $p['id'])) . '">Zugang ändern</a> <a class="button secondary" href="' . dk_h(Ansicht::u('/einstellungen')) . '#post">Abbrechen</a></div>';
        return '<section class="card dk-post-form"><h3>' . dk_h($p['name']) . '</h3>' . Ansicht::einstForm('post-speichern', $f) . '</section>';
    }

    /** Schutz der abgerufenen Nachrichten: Virenprüfung (ClamAV, wenn installiert) und der lernende Spamfilter der E-Mail-Anliegen. */
    private static function schutz(): string {
        $art = Virenscan::art();
        $v = Virenscan::stand();
        $s = Spamfilter::stand();
        $viren = $art === '' ? '<span class="tag">nicht eingerichtet</span> Gefährliche Dateiarten werden trotzdem nie angenommen. Ein Admin richtet den Virenschutz mit einem Klick ein: <a href="/verwaltung/sicherheit?bereich=viren">Einrichtung → Sicherheit → Virenschutz</a>.'
            : (Virenscan::gestoertSeit() > 0 ? '<span class="tag err">antwortet nicht</span> Seit ' . dk_h(date('d.m.Y H:i', Virenscan::gestoertSeit()))
                . ' gelingt die Prüfung nicht. Anhänge warten bis zu ' . intdiv(Virenscan::WARTEN, 60) . ' Minuten im Postfach und kommen danach mit dem Hinweis „nicht auf Viren geprüft“. Prüfen unter <a href="/verwaltung/sicherheit?bereich=viren">Einrichtung → Sicherheit → Virenschutz</a>. '
                : '<span class="tag ok">aktiv</span> ') . ($art === 'dienst' ? 'ClamAV prüft jeden Anhang.' : 'ClamAV prüft jeden Anhang (ohne den Dienst dauert das je Datei bis zu einer halben Minute).')
                . ($v['zahl'] > 0 ? ' Bisher ' . $v['zahl'] . ($v['zahl'] === 1 ? ' Anhang' : ' Anhänge') . ' abgewiesen, zuletzt ' . dk_h(date('d.m.Y', $v['zeit'])) . '.' : '');
        $spam = ($s['aktiv'] ? '<span class="tag ok">lernt mit</span> ' : '<span class="tag">lernt noch</span> ')
            . 'Bisher ' . $s['spam'] . ' Spam und ' . $s['gut'] . ' erwünschte Nachrichten gelernt' . ($s['aktiv'] ? '.' : ' – er wirkt ab je ' . Spamfilter::MINDEST . '.');
        return '<div class="dk-post-schutz"><p><strong>Virenprüfung:</strong> ' . $viren
            . Ansicht::hilfe('Einrichten unter Einrichtung → Sicherheit → Virenschutz (ein Klick, ClamAV ist frei und kostet nichts). Danach prüft Praxisherz jeden Anhang von selbst, bevor er in den Posteingang oder ins Telefon kommt. Befallene Anhänge werden gelöscht; die Nachricht bleibt im Postfach.') . '</p>'
            . '<p><strong>Spamfilter der E-Mail-Anliegen:</strong> ' . $spam
            . Ansicht::hilfe('Der Filter lernt aus Ihren Entscheidungen im Telefon: „Als Spam einordnen“ und gelöschter Spam zählen als Spam; „Kein Spam“, beantwortete und erledigte Nachrichten als erwünscht. Gespeichert werden keine Texte, nur Prüfwerte.') . '</p></div>';
    }

    /** $wahl: '' (Liste) oder die Kennung eines Postfachs. */
    public static function fold(string $wahl): string {
        $alle = Post::alle();
        $an = count(array_filter($alle, fn($p) => $p['an']));
        $fehler = count(array_filter($alle, fn($p) => $p['an'] && $p['stand'] && empty($p['stand']['ok']) && empty($p['stand']['belegt'])));
        $marke = $fehler ? '<span class="tag err">Fehler</span>' : ($an ? '<span class="tag ok">' . $an . ' an</span>' : '<span class="tag">aus</span>');
        $form = $wahl !== '' && ($p = Post::eins($wahl)) ? self::formular($p) : '';
        $liste = '';
        foreach ($alle as $p) $liste .= self::zeile($p);
        return '<details class="fold" id="post" data-symbol="mail"' . ($wahl !== '' ? ' open' : '') . '><summary><h2>Postfächer abrufen</h2>' . $marke . '</summary><div class="fold-body">'
            . '<p>Praxisherz ruft Postfächer jede Minute ab und legt PDF- und Bildanhänge in den Posteingang – wie Faxe und gescannte Post. Nachrichten ohne solchen Anhang bleiben unberührt. Die Zugänge richtet ein Admin unter <a href="/verwaltung/verbindungen">Einrichtung → Verbindungen</a> ein; hier steht, was mit den Nachrichten geschieht.</p>'
            . ($liste !== '' ? '<ul class="dk-post-liste">' . $liste . '</ul>' : '<p class="leerstand">Noch kein Postfach eingerichtet.</p>')
            . $form . '<p class="dk-zeile"><a class="button secondary mit-icon" href="' . dk_h(Post::basisLink()) . '">' . Ansicht::ico('plus') . 'E-Mail-Adresse hinzufügen</a> '
                . '<a class="button secondary mit-icon" href="' . dk_h(Post::basisLink('kim')) . '">' . Ansicht::ico('plus') . 'KIM hinzufügen</a></p>'
            . (($mess = Messdaten::absender()) ? '<p id="post-messgeraete"><strong>Kühlschränke:</strong> CSV und PDF von ' . dk_h(implode(', ', $mess)) . ' gehen an QM statt in den Posteingang. <a href="/qm/kuehlschrank/einstellungen">Absender ändern</a></p>' : '')
            . self::schutz()
            . '<details class="dk-auf"><summary>Was Sie dafür brauchen</summary><div class="dk-post-hilfe">'
            . '<h4>E-Mail und eFax</h4><p>Am besten ein Postfach nur für diesen Zweck (z. B. eingang@…). Server, Port und Zugangsdaten nennt Ihr E-Mail-Anbieter. '
            . 'Für eFax stellen Sie im Kundenportal des Faxanbieters die Weiterleitung eingehender Faxe als PDF an dieses Postfach ein. '
            . 'Postfächer bei Microsoft 365 gehen so nicht (Microsoft erlaubt dort keine Anmeldung mit Passwort mehr).</p>'
            . '<h4>KIM</h4><p>Praxisherz holt die Nachrichten beim KIM-Clientmodul im Praxisnetz ab (z. B. von kv.dox); das Clientmodul entschlüsselt sie über Konnektor und Praxisausweis. '
            . '</p>'
            . '<p><strong>Ruft auch T2med dieses KIM-Postfach ab:</strong> Praxisherz übernimmt nur Befunde (Arztbriefe und KIM-Mails mit PDF oder Bild) und löscht sie danach im Postfach, '
            . 'damit sie in T2med nicht doppelt ankommen (Haken „Befunde … löschen“). Rückmeldungen zur eAU und eEB, Abrechnung, DMP, Labordaten (LDT) und Nachrichten mit anderer Dienstkennung lässt Praxisherz liegen; die holt T2med wie bisher. '
            . 'Praxisherz muss vor T2med abrufen: Stellen Sie in T2med das Abrufintervall für KIM auf einige Minuten. Was T2med vorher abholt, kommt dort an und zusätzlich im Posteingang.</p></div></details>'
            . '</div></details>';
    }
}
