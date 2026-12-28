<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Seite „E-Mails“ (Wahl des Nutzers 20.12.2026: Entwurf A – Ordner links, Liste, Nachricht – mit der Vorschlagszeile aus Entwurf B als Einstellung).
 * Die Nachricht selbst ist ein Dokument: Seitenbild, Knopfzeile (An Arzt, Erledigt, Später, Aufgabe …) und rechte Spalte kommen aus Ansicht.
 */
final class MailAnsicht extends Ansicht {
    public const MELDUNGEN = ['mail-ordner' => 'Ordner gespeichert.', 'mail-ordner-weg' => 'Ordner gelöscht. Seine E-Mails liegen wieder im Eingang.', 'mail-verschoben' => 'Verschoben.',
        'mail-sortiert' => 'Die Vorschläge der KI sind übernommen.', 'mail-vorschlag-weg' => 'Der Vorschlag ist verworfen. Die E-Mail bleibt im Eingang.', 'mail-beantwortet' => 'Die Antwort ist auf dem Weg.',
        'mail-ki' => 'Die KI hat die E-Mail eingeordnet.', 'mail-ki-spaeter' => 'Die KI ist noch nicht so weit. Das Ergebnis kommt von selbst nach.', 'mail-export' => 'In den Rechnungsausgang gelegt.', 'mail-exporte' => 'Die markierten E-Mails liegen im Rechnungsausgang.', 'mail-exporte-schon' => 'Die markierten E-Mails liegen im Rechnungsausgang. Was schon früher dort war, wurde nicht noch einmal abgelegt.', 'mail-telefon' => 'Die E-Mail ist jetzt ein Anliegen im Telefon.', 'mail-anhang' => 'Der Anhang liegt im Posteingang und wird dort aufbereitet.',
        'mail-regel' => 'Regel gespeichert. Sie gilt für E-Mails, die ab jetzt eingehen.', 'mail-regel-weg' => 'Regel gelöscht.', 'mail-zurueck' => 'Das Verschieben ist zurückgenommen.',
        'mail-antwort-zurueck' => 'Zurückgenommen: Es wurde nichts verschickt. Ihr Text steht wieder im Antwortfeld.'];
    private const FEST = ['eingang' => 'eingang', 'rechnungen' => 'rechnung', 'werbung' => 'ansage', 'spam' => 'schutz'];

    /** Leiste „n gewählt“: alle markierten E-Mails in den Rechnungsausgang; ohne Netzwerkordner ausgegraut mit Grund. In Spam und Papierkorb gibt es den Knopf nicht. */
    private static function exportKnopf(\PraxisherzModul $k, string $wo): string {
        if (in_array($wo, ['papierkorb', (string)Mailarchiv::fest('spam')], true)) return '';
        $h = Mailarchiv::exportHindernis($k);
        return '<button type="button" class="button secondary mit-icon" data-dk-mailexport="' . dk_h(self::u('/emails/export')) . '" disabled' . ($h !== '' ? ' data-dk-fehlt title="' . dk_h($h . ' (Einstellungen → E-Mails)') . '"' : ' title="Die PDF-Anhänge der markierten E-Mails in den Rechnungsausgang legen"') . '>'
            . self::ico('rechnung') . 'Rechnungsausgang</button>';
    }

    private static function tagsVon(array $d, array $m): string {
        $o = '';
        if ((int)$d['dringend'] === 1 && !in_array($d['status'], ['erledigt', 'papierkorb'], true)) $o .= '<span class="tag err">Dringend</span>';
        if ($m['art'] !== '') $o .= '<span class="tag' . ($m['art'] === 'rechnung' ? ' warn' : ($m['art'] === 'werbung' ? ' opt' : '')) . '">' . dk_h(Mailarchiv::ARTEN[$m['art']]) . '</span>';
        foreach ($m['tags'] as $t) $o .= '<span class="tag opt">' . dk_h($t) . '</span>';
        return $o;
    }

    private static function zeileMail(array $d, bool $aktiv, string $ziel, bool $mitOrt, array $ordner): string {
        $m = Mailarchiv::mail($d);
        $dringend = (int)$d['dringend'] === 1 && !in_array($d['status'], ['erledigt', 'papierkorb'], true);
        $farbe = $dringend ? 'rot' : match ($d['status']) { 'arzt' => 'blau', 'erledigt', 'papierkorb' => 'grau', default => 'grau' };
        // Schilder nur für Dringendes; wer sich kümmert, Ordner, Aufgaben und Anhänge stehen in einer ruhigen grauen Zeile
        $l = [];
        if ($d['status'] === 'arzt') $l[] = $d['arzt_name'] !== '' ? 'bei ' . $d['arzt_name'] : 'bei den Ärzten';
        elseif ($m['verlauf']) $l[] = 'beantwortet';
        elseif ($m['telefon'] === 'offen' && $m['kennung'] !== '') $l[] = 'bei den Anliegen';
        if (($d['wieder'] ?? '') !== '' && in_array($d['status'], ['offen', 'vidiert'], true)) $l[] = 'ab ' . substr(Dokumente::datumText((string)$d['wieder']), 0, 6);
        if ($mitOrt) $l[] = $d['status'] === 'erledigt' ? 'Erledigt' : ($ordner[(int)$d['mail_ordner']] ?? 'Eingang');
        if ((int)($d['aufgaben_offen'] ?? 0) > 0) $l[] = (int)$d['aufgaben_offen'] . ((int)$d['aufgaben_offen'] === 1 ? ' Aufgabe' : ' Aufgaben');
        if ($m['export'] > 0) $l[] = 'exportiert';
        if ($m['anhaenge']) $l[] = count($m['anhaenge']) . (count($m['anhaenge']) === 1 ? ' Anhang' : ' Anhänge');
        return '<a class="vg-zeile dk-zeile dk-mzeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . dk_h($ziel) . '" draggable="true" data-dk-mail="' . (int)$d['id'] . '"' . ($aktiv ? ' aria-current="true"' : '') . '>'
            . '<span class="vg-zeile-kopf"><span><strong>' . dk_h($d['absender'] !== '' ? $d['absender'] : 'Unbekannter Absender') . '</strong><small>' . dk_h($d['betreff'] !== '' ? $d['betreff'] : '(ohne Betreff)') . '</small></span>'
            . '<small>' . dk_h(self::kurz((int)$d['eingang'])) . '</small></span>' . ($l || Liste::offen((int)$d['id']) ? '<small>' . dk_h(self::infozeile($l)) . self::aufListe((int)$d['id'], $l ? ' · ' : '') . '</small>' : '') . ($dringend ? '<span class="vg-marken"><span class="tag err">Dringend</span></span>' : '') . '</a>';
    }

    /** Ordnerbaum links: jeder Eintrag ist Ziel zum Ablegen (data-dk-ziel). */
    private static function baum(string $wo, array $z, array $alle): string {
        $punkt = static function (string $ziel, string $symbol, string $name, int $n, bool $an, int $tiefe = 0, bool $rot = false) : string {
            return '<li><a class="dk-o' . ($an ? ' on' : '') . ($tiefe ? ' unter' : '') . '" href="' . dk_h(self::u('/emails', ['o' => $ziel === (string)Mailarchiv::fest('eingang') ? '' : $ziel])) . '" data-dk-ziel="' . dk_h($ziel) . '"' . ($an ? ' aria-current="true"' : '') . '>'
                . self::ico($symbol) . '<span>' . dk_h($name) . '</span>' . ($n > 0 ? '<span class="zaehler' . ($rot ? '' : ' leise') . '">' . $n . '</span>' : '') . '</a></li>';
        };
        $o = '<aside class="card dk-ordner" data-dk-ordner data-dk-verschieben="' . dk_h(self::u('/emails/verschieben')) . '"><h2>Ordner' . (self::$r['eingang'] ? ' ' . self::hilfe('E-Mails aus der Liste auf einen Ordner ziehen. Mehrere wählen: Strg + Klick, eine Reihe mit Umschalt + Klick. Ohne Ziehen: an der geöffneten E-Mail unter „Mehr“ → „In Ordner legen“.') : '') . '</h2><ul>';
        $eigene = '';
        foreach ($alle as $x) {
            $zeile = $punkt((string)$x['id'], self::FEST[$x['fest']] ?? 'ordner', (string)$x['name'], (int)($z['ordner'][(int)$x['id']] ?? 0), $wo === (string)$x['id'], (int)$x['tiefe']);
            if ($x['fest'] === 'eingang') $o .= $zeile . ($z['dringend'] > 0 || $wo === 'dringend' ? '<li><a class="dk-o' . ($wo === 'dringend' ? ' on' : '') . '" href="' . dk_h(self::u('/emails', ['o' => 'dringend'])) . '">' . self::ico('warnung') . '<span>Dringend</span>'
                . ($z['dringend'] > 0 ? '<span class="zaehler">' . (int)$z['dringend'] . '</span>' : '') . '</a></li>' : '') . '<li class="dk-otrenn" role="separator"></li>';
            elseif ($x['fest'] !== '') $o .= $zeile;
            else $eigene .= $zeile;
        }
        $o .= ($eigene !== '' ? '<li class="dk-otrenn" role="separator"></li>' . $eigene : '') . '<li class="dk-otrenn" role="separator"></li>'
            . $punkt('erledigt', 'haken', 'Erledigt', 0, $wo === 'erledigt') . $punkt('papierkorb', 'loeschen', 'Papierkorb', (int)$z['papierkorb'], $wo === 'papierkorb') . '</ul>';
        if (self::$r['eingang']) {
            $eltern = '<option value="0">oberste Ebene</option>';
            foreach ($alle as $x) if ((int)$x['eltern'] === 0 && !in_array($x['fest'], ['eingang', 'spam'], true)) $eltern .= '<option value="' . (int)$x['id'] . '">in „' . dk_h((string)$x['name']) . '“</option>';
            $o .= '<details class="dk-oneu"><summary>' . self::ico('plus') . 'Ordner</summary>' . self::form('mail-ordner-neu', 0, '<label class="dk-feld"><span>Name</span><input name="name" maxlength="' . Mailarchiv::NAME_MAX . '" required></label>'
                . '<label class="dk-feld"><span>Wo</span><select name="eltern">' . $eltern . '</select></label><button class="button secondary">Anlegen</button>') . '</details>';
            $gewaehlt = ctype_digit($wo) ? Mailarchiv::ordnerEins((int)$wo) : null;
            if ($gewaehlt && $gewaehlt['fest'] === '') $o .= '<details class="dk-oneu"><summary>' . self::ico('bearbeiten') . '„' . dk_h((string)$gewaehlt['name']) . '“ ändern</summary>'
                . self::form('mail-ordner-name', (int)$gewaehlt['id'], '<label class="dk-feld"><span>Name</span><input name="name" maxlength="' . Mailarchiv::NAME_MAX . '" required value="' . dk_h((string)$gewaehlt['name']) . '"></label><button class="button secondary">Speichern</button>')
                . self::form('mail-ordner-weg', (int)$gewaehlt['id'], '<button class="button secondary" data-loeschen="Ordner löschen?" title="Die E-Mails dieses Ordners kommen zurück in den Eingang.">Ordner löschen</button>') . '</details>';
        }
        return $o . '</aside>';
    }

    /** Vorschlagszeile über dem Eingang (Einstellung „Vorschlagen – ich bestätige“). */
    private static function vorschlagZeile(): string {
        $v = Mailarchiv::vorschlaege();
        if (!$v || !self::$r['eingang']) return '';
        $je = [];
        foreach ($v as [, $o]) $je[(string)$o['name']] = ($je[(string)$o['name']] ?? 0) + 1;
        $teile = [];
        foreach ($je as $name => $n) $teile[] = $n . ' → ' . dk_h($name);
        return '<div class="dk-ki dk-kizeile"><p><strong>' . self::ico('ki') . 'Vorschlag der KI:</strong> ' . implode(' · ', $teile) . '</p>'
            . self::form('mail-sortieren', 0, '<button class="button secondary">Alle so einsortieren</button>', 'inline') . '</div>';
    }

    /** Post, die in keine Patientenakte gehört: Patientenkarte und „In die Akte“ erscheinen dort erst, wenn schon ein Patient eingetragen ist. */
    public const OHNE_PATIENT = ['rechnung', 'werbung', 'lieferant', 'behoerde'];

    /** Eine E-Mail: Betreff, Knopfzeile, Hinweise; darunter links Text, Anhänge und Antwort, rechts Zusammenfassung und Angaben. */
    private static function mailKarte(array $d, array $m, array $personen, \PraxisherzModul $k): string {
        $id = (int)$d['id'];
        $mfa = self::$r['eingang'];
        $aktiv = in_array($d['status'], ['offen', 'vidiert'], true);
        $telefon = Mailarchiv::imTelefon($k, $m);
        $adresse = (bool)filter_var($m['von'], FILTER_VALIDATE_EMAIL);
        $kann = $mfa && $aktiv && $adresse && $telefon === '' && $k->nachrichtenBereit()['mail'];
        // Erster Knopf: Anliegen von Patienten werden im Telefon beantwortet (dort stehen Signatur, Antworttexte und wer sich kümmert), alles andere hier.
        $gruen = self::vidierbar($d) ? 'secondary' : 'primary';                 // ein grüner Knopf je Karte: für Ärztin oder Arzt ist es „Gesehen“
        $vorn = $telefon === 'link' && $mfa && $aktiv ? '<a class="button ' . $gruen . ' mit-icon" href="/telefon/?id=' . dk_h($m['kennung']) . '">' . self::ico('telefon') . 'Im Telefon beantworten</a>'
            : ($kann ? '<a class="button ' . $gruen . ' mit-icon" href="#dk-antwort" data-dk-antworten>' . self::ico('mail') . 'Antworten</a>' : '');
        // Seltenes für „Mehr“: Ordner ohne Ziehen (Tastatur, Handy), Regel aus dieser E-Mail
        $extra = [];
        if ($mfa && Mailarchiv::ansTelefonMoeglich($d, $m)) $extra[] = self::form('mail-telefon', $id, '<button title="Macht daraus ein Anliegen im Telefon: Dort wird es bearbeitet und beantwortet. Die E-Mail bleibt auch hier.">'
            . self::ico('telefon') . 'Als Anliegen ins Telefon geben</button>', 'inline');
        if ($mfa && $d['status'] !== 'arzt') {
            $ziele = '<option value="">– Ordner wählen –</option>';
            foreach (Mailarchiv::ordner() as $x) if ((int)$x['id'] !== (int)$d['mail_ordner'] || !$aktiv) $ziele .= '<option value="' . (int)$x['id'] . '">' . ((int)$x['tiefe'] ? '– ' : '') . dk_h((string)$x['name']) . '</option>';
            $extra[] = '<details class="dk-unter"><summary>' . self::ico('ordner') . 'In Ordner legen</summary><div>' . self::form('mail-verschieben', $id, '<label class="dk-feld"><span>Verschieben nach</span><select name="ziel" id="dk-mziel" required>' . $ziele . '</select></label>'
                . ($telefon !== '' ? '<p class="dk-klein">Solange niemand das Anliegen im Telefon bearbeitet hat, verschwindet es dort.</p>' : '') . '<button class="button secondary">Verschieben</button>') . '</div></details>';
        }
        $hier = Mailarchiv::ordnerEins((int)$d['mail_ordner']);
        if ($mfa && $aktiv && $hier && !in_array($hier['fest'], ['eingang', 'spam'], true) && $adresse && Mailarchiv::regelFuer($m['von'], $m['name'], (string)$d['betreff']) === null)
            $extra[] = self::form('mail-regel-neu', $id, '<button title="E-Mails von ' . dk_h($m['von']) . ' kommen ab jetzt gleich in den Ordner „' . dk_h((string)$hier['name']) . '“. Ändern: Einstellungen → Regeln für E-Mails.">'
                . self::ico('filter') . 'Absender immer nach „' . dk_h((string)$hier['name']) . '“</button>', 'inline');

        $o = '<section class="card dk-dok dk-mailkarte"><header class="dk-dokkopf"><div class="dk-dokname"><h2>' . dk_h($d['betreff'] !== '' ? (string)$d['betreff'] : '(ohne Betreff)') . '</h2><p class="muted">von ' . dk_h(trim($m['name'] . ($m['von'] !== '' ? ' <' . $m['von'] . '>' : '')) ?: 'unbekannt')
            . ' · ' . dk_h(self::zeit((int)$d['eingang'])) . '</p><p class="vg-marken">' . self::tagsVon($d, $m) . '</p></div></header>'
            . self::gesehenZeile($d) . self::aktionen($d, $personen, $k, false, $vorn, $extra) . self::hinweise($d, $personen);
        if ($telefon === 'ohne' && $mfa && $aktiv) $o .= '<p class="dk-grund">' . self::ico('telefon') . '<span>Diese E-Mail ist ein Anliegen im Telefon und wird dort beantwortet. '
            . self::fehlt('Dafür brauchen Sie im Telefon das Recht, Anliegen zu lesen.', '/verwaltung/gruppen', 'Recht vergeben') . '</span></p>';
        if ($mfa && $aktiv && $adresse && $telefon === '' && !$kann) $o .= '<p class="dk-grund">' . self::ico('info') . '<span>' . self::fehlt('Zum Antworten fehlt noch der E-Mail-Versand der Praxis.', '/verwaltung/verbindungen?v=mail') . '</span></p>';
        // Vorschlag der KI für diese E-Mail
        $vor = $aktiv ? Mailarchiv::ordnerEins($m['vorschlag']) : null;
        if ($vor && $mfa) $o .= '<div class="dk-ki"><p><strong>' . self::ico('ki') . 'Vorschlag der KI:</strong> Ordner „' . dk_h((string)$vor['name']) . '“</p>'
            . self::form('mail-vorschlag', $id, '<button class="button secondary">Übernehmen</button>', 'inline') . self::form('mail-vorschlag-weg', $id, '<button class="dk-link">Nein, hier lassen</button>', 'inline') . '</div>';
        if ($aktiv && $d['ki_stand'] === 'wartet' && Ki::an($k)) $o .= self::kiFolgt();
        elseif ($mfa && $aktiv && $d['ki_stand'] !== 'ok' && Ki::an($k)) $o .= self::form('mail-ki', $id, '<button class="button secondary mit-icon" data-wartet="KI liest …" title="Art, Schlagworte, Dringlichkeit, Zusammenfassung und Antwortvorschläge von der KI holen">' . self::ico('ki') . 'Von der KI einordnen lassen</button>'
            . ($d['ki_fehler'] !== '' ? '<span class="dk-klein"> Letzter Versuch: ' . dk_h((string)$d['ki_fehler']) . '</span>' : ''), 'dk-mki');

        $o .= '<div class="dk-innen"><div class="dk-mailinhalt">';
        if ($m['inhalt'] !== '') $o .= '<div class="dk-mailtext">' . nl2br(dk_h($m['inhalt'])) . '</div>';
        if ($m['anhaenge']) {
            $o .= '<ul class="dk-anhaenge">';
            foreach ($m['anhaenge'] as $a) {
                $nr = (int)($a['nr'] ?? 0);
                if (Mailarchiv::anhangPfad($id, $nr) === null) continue;
                $o .= '<li>' . self::ico('pdf') . '<a href="' . dk_h(self::u('/emails/anhang/' . $id . '/' . $nr . '.pdf')) . '" target="_blank" rel="noopener">' . dk_h((string)($a['name'] ?? "Anhang $nr")) . '</a> <small class="muted">'
                    . (int)($a['seiten'] ?? 0) . ' S., ' . dk_h(self::groesse((int)($a['groesse'] ?? 0))) . '</small>'
                    . (($a['rechnung'] ?? false) === true ? ' <span class="tag" title="Mit Rechnungsdaten für die Buchhaltung. In den Rechnungsausgang geht das Original.">E-Rechnung</span>' : '')
                    . (($a['ungeprueft'] ?? false) === true ? ' <span class="tag err" title="Der Virenschutz des Servers antwortete nicht, als diese E-Mail kam. Bitte nur öffnen, wenn Sie den Absender kennen.">Nicht auf Viren geprüft</span>' : '')
                    . (($a['sauber'] ?? true) === false ? ' <span class="tag warn" title="Praxisherz konnte diese PDF nicht neu schreiben (zum Beispiel mit Kennwort geschützt). Bitte nur öffnen, wenn Sie den Absender kennen.">Nicht bereinigt</span>' : '')
                    . ($mfa && $d['status'] !== 'papierkorb' ? self::form('mail-anhang', $id, '<input type="hidden" name="nr" value="' . $nr . '"><button class="dk-link" title="Legt den Anhang als eigenes Dokument in den Posteingang (Aufbereitung, KI, In die Akte).">in den Posteingang</button>', 'inline') : '') . '</li>';
            }
            $o .= '</ul>';
        }
        // Rechnungsausgang
        if ($mfa && $d['status'] !== 'papierkorb' && ($m['art'] === 'rechnung' || (int)$d['mail_ordner'] === Mailarchiv::fest('rechnungen') || $m['export'] > 0)) {
            $h = Mailarchiv::exportHindernis($k);
            $o .= '<div class="dk-export">' . ($h === '' ? self::form('mail-export', $id, '<button class="button secondary mit-icon"' . ($m['export'] > 0 ? ' data-frage="Noch einmal exportieren?"' : '') . '>' . self::ico('rechnung') . 'In den Rechnungsausgang</button>', 'inline')
                : '<span class="dk-klein">' . self::fehlt($h, Mailarchiv::rechnungsZiel()[0] !== '' ? '/verwaltung/verbindungen?v=ablage' : self::u('/einstellungen') . '#rechnungen', 'Rechnungsausgang einrichten') . '</span>')
                . ($m['export'] > 0 ? '<span class="tag ok">exportiert ' . dk_h(self::zeit($m['export'])) . '</span>' : '') . '</div>';
        }
        foreach ($m['verlauf'] as $x) $o .= '<div class="dk-mantwort"><p class="dk-klein"><strong>Antwort der Praxis</strong> · ' . dk_h((string)($x['name'] ?? '')) . ', ' . dk_h(self::zeit((int)($x['zeit'] ?? 0)))
            . (($x['wo'] ?? '') === 'telefon' ? ' · im Telefon' : '') . '</p><p>' . nl2br(dk_h((string)($x['text'] ?? ''))) . '</p></div>';
        if ($kann) {
            $chips = '';
            foreach ($m['antworten'] as $t) $chips .= '<button type="button" class="vg-chip" data-dk-antwort="' . dk_h($t) . '" title="' . dk_h($t) . '">' . self::ico('ki') . ' ' . dk_h(mb_strlen($t) > 60 ? mb_substr($t, 0, 58) . '…' : $t) . '</button>';
            $vorlagen = '';
            // Anrede und Namen aus dem Verzeichnis nur an eine Adresse, die dort beim Patienten steht (die Regel der Basis); der angezeigte Absendername beweist nichts
            $wer = ['vorname' => $d['p_vorname'], 'nachname' => $d['p_nachname'], 'geburtsdatum' => $d['p_geb'], 'nummer' => $d['p_nummer']];
            $seine = !method_exists('PraxisherzPatienten', 'seine') || \PraxisherzPatienten::seine(Patientenpost::zentral($wer), (string)$m['von']);
            foreach (Textbausteine::liste('mail', ($seine ? $wer : []) + [
                'sicher' => in_array($d['p_stand'], ['telefonbuch', 'gefunden'], true), 'absender' => $m['name']]) as $t) $vorlagen .= '<button type="button" class="vg-chip" data-dk-antwort="' . dk_h($t['text']) . '" title="' . dk_h($t['text']) . '">' . dk_h($t['titel']) . '</button>';
            $o .= '<details class="dk-mantworten" id="dk-antwort"' . ($m['entwurf'] !== '' || ($m['antworten'] && !$m['verlauf']) ? ' open' : '') . '><summary>' . self::ico('mail') . 'Antwort schreiben</summary>'
                . self::form('mail-antwort', $id, '<p class="dk-klein">an <strong>' . dk_h($m['von']) . '</strong></p>'
                    . (($wem = Patientenpost::fremdeZiele(null, $m['von'], '', 'geb')) ? '<div class="ph-fremd" role="note">' . self::ico('info') . '<p>' . dk_h(implode(' ', array_column($wem, 'satz'))) . '</p></div>' : '')      // Absender ist ein Heim: Er bekommt die Antwort, nicht der Patient
                    . ($chips !== '' ? '<p class="dk-klein">Vorschläge der KI – bitte vor dem Senden prüfen:</p><div class="vg-chips">' . $chips . '</div>' : '')
                    . ($vorlagen !== '' ? '<div class="vg-chips" role="group" aria-label="Texte der Praxis">' . $vorlagen . '</div>' : '')
                    . '<textarea name="text" rows="9" maxlength="' . Mailarchiv::ANTWORT_MAX . '" required aria-label="Text der Antwort" data-dk-antworttext>' . dk_h($m['entwurf'] !== '' ? $m['entwurf'] : "Guten Tag,\n\nvielen Dank für Ihre Nachricht. ") . '</textarea>'
                    . '<div class="dk-klein">' . nl2br(dk_h($k->signatur())) . '<br>' . Textbausteine::link('Signatur ändern', 'signatur') . ($k->darfTexte() ? ' · ' : '') . Textbausteine::link('Texte ändern', '', 'mail') . '</div>'
                    . '<label class="dk-haken"><input type="checkbox" name="erledigt" value="1" checked> Danach als erledigt ablegen</label>'
                    . '<button class="button primary mit-icon"' . (!$seine && !$wem && ($d['p_nachname'] !== '' || $d['p_nummer'] !== '') ? ' data-frage="Adresse nicht hinterlegt – senden?"' : '') . '>' . self::ico('senden') . 'Senden</button><small class="muted">Nicht verschlüsselt: keine Befunde oder Diagnosen.</small>', '', 'data-nicht-merken') . '</details>';
        }
        if ($d['status'] !== 'neu') $o .= '<details class="dk-alspdf"><summary>' . self::ico('pdf') . 'So kommt die E-Mail als PDF in die Akte</summary>' . self::seiten($d) . '</details>';
        return $o . '</div>' . self::seitenleiste($d, $personen, $k, 'eingang') . '</div></section>';
    }

    public static function seite(string $meldung, array $q, array $personen, \PraxisherzModul $k): string {
        $alle = Mailarchiv::ordner();
        $namen = [];
        foreach ($alle as $x) $namen[(int)$x['id']] = (string)$x['name'];
        $eingang = Mailarchiv::fest('eingang');
        $wo = is_string($q['o'] ?? null) && (in_array($q['o'], ['dringend', 'erledigt', 'papierkorb'], true) || (ctype_digit($q['o']) && isset($namen[(int)$q['o']]))) ? $q['o'] : (string)$eingang;
        $suche = is_string($q['q'] ?? null) ? mb_substr(trim($q['q']), 0, 80) : '';
        $z = Dokumente::zahlen(self::$login) + ['aufgaben' => count(Dokumente::aufgabenOffen(self::$login))];
        $mz = Mailarchiv::zahlen();
        $liste = Mailarchiv::liste($wo, $suche);
        $offeneAufgaben = [];
        foreach (Speicher::pdo()->query('SELECT dokument, COUNT(*) n FROM aufgaben WHERE erledigt = 0 GROUP BY dokument') as $a) $offeneAufgaben[(int)$a['dokument']] = (int)$a['n'];
        $id = self::ausWahl($q, $liste);
        $d = $id > 0 ? Dokumente::eins($id) : null;
        if ($d !== null && (int)$d['mail_ordner'] <= 0) $d = null;
        $gewaehlt = $d !== null && !self::auto($q);
        if ($d === null && $liste) $d = Dokumente::eins((int)$liste[0]['id']);
        $param = fn(array $mehr) => array_filter(['o' => $wo !== (string)$eingang ? $wo : '', 'q' => $suche] + $mehr, fn($x) => $x !== '' && $x !== 0);
        self::$zurueck = self::u('/emails', $param(['id' => $d ? (int)$d['id'] : 0]));
        $stelle = -1;
        foreach ($liste as $i => $zeile) if ($d !== null && (int)$zeile['id'] === (int)$d['id']) $stelle = $i;
        $nach = fn(int $i) => isset($liste[$i]) && $stelle >= 0 ? self::u('/emails', $param(['id' => (int)$liste[$i]['id']])) : '';
        self::$nachbarn = ['davor' => $nach($stelle - 1), 'danach' => $nach($stelle + 1), 'stelle' => $stelle + 1, 'zahl' => count($liste), 'ohne' => self::u('/emails', $param([]))];

        $titel = match ($wo) { 'dringend' => 'Dringend', 'erledigt' => 'Erledigt', 'papierkorb' => 'Papierkorb', default => $namen[(int)$wo] ?? 'Eingang' };
        $o = '<main class="modul dk dk-weit">' . self::kopfzeile('/emails', $z) . $meldung
            . ($d === null ? self::leereKarte('Keine E-Mail gewählt', $liste ? 'Links eine E-Mail wählen.' : '') : '<div class="pk-platz dk-pk"' . ($gewaehlt ? self::tabPatient($d) : '') . '>' . self::patientBereich($d, $k) . '</div>')
            . '<div class="dk-raster dk-mail ' . ($gewaehlt ? 'dk-mit' : 'dk-nur') . '" data-dk-stand="' . dk_h(Dokumente::stand()) . '" data-dk-standurl="' . dk_h(self::u('/stand')) . '">';
        $o .= self::baum($suche !== '' ? '' : $wo, $mz, $alle);
        $o .= '<aside class="vg-spalte"><div class="vg-kopf"><h2>' . dk_h($suche !== '' ? 'Suche' : $titel) . '</h2><span class="vg-kopf-knoepfe">'
            . (self::$r['eingang'] && $liste ? '<button type="button" class="ib" data-dk-mailwahl title="Mehrere E-Mails wählen und in einen Ordner legen" aria-label="Mehrere E-Mails wählen" aria-pressed="false">' . self::ico('checkliste') . '</button>' : '') . self::aktualisieren(self::u('/emails', $param(['id' => $gewaehlt ? (int)$d['id'] : 0]))) . '</span></div>'
            . '<form method="get" action="' . dk_h(self::u('/emails')) . '" role="search"><input type="search" name="q" value="' . dk_h($suche) . '" placeholder="E-Mails suchen" title="Sucht in allen Ordnern nach Absender, Betreff, Text, Patient und Tags" aria-label="E-Mails durchsuchen"></form>';
        if ($suche !== '') $o .= '<p class="dk-klein dk-ueberall">' . count($liste) . (count($liste) === 1 ? ' Treffer' : ' Treffer') . ' in allen Ordnern · <a href="' . dk_h(self::u('/emails', ['o' => $wo !== (string)$eingang ? $wo : ''])) . '">Suche beenden</a></p>';
        if ($suche === '' && $wo === (string)$eingang) $o .= self::vorschlagZeile();
        if (self::$r['eingang'] && $liste) {
            $ziele = '<option value="">– Ordner wählen –</option>';
            foreach ($alle as $x) $ziele .= '<option value="' . (int)$x['id'] . '">' . ((int)$x['tiefe'] ? '– ' : '') . dk_h((string)$x['name']) . '</option>';
            $o .= '<div class="dk-stapel" data-dk-mailstapel hidden><strong data-dk-stapelzahl>0 gewählt</strong><button type="button" class="dk-link" data-dk-mailalle>Alle</button><select data-dk-mailziel aria-label="Verschieben nach">' . $ziele
                . '<option value="erledigt">Erledigt</option><option value="papierkorb">Papierkorb</option></select><button type="button" class="button primary" data-dk-mailschieben disabled>Verschieben</button>' . self::exportKnopf($k, $wo) . '<button type="button" class="dk-link" data-dk-mailaus>Abbrechen</button></div>';
        }
        $o .= '<div class="vg-liste">';
        foreach ($liste as $zeile) {
            $zeile['aufgaben_offen'] = $offeneAufgaben[(int)$zeile['id']] ?? 0;
            $o .= self::zeileMail($zeile, $d !== null && (int)$zeile['id'] === (int)$d['id'], self::u('/emails', $param(['id' => (int)$zeile['id']])), $suche !== '' || $wo === 'dringend', $namen);
        }
        if (!$liste) $o .= '<p class="leerstand">' . self::ico($suche !== '' ? 'suche' : 'haken') . dk_h($suche !== '' ? 'Nichts gefunden.' : ($wo === (string)$eingang ? 'Der Eingang ist leer.' : 'Hier liegt nichts.')) . '</p>';
        $o .= '</div></aside>';
        if ($d === null) {
            return $o . '<section class="card dk-leer dk-arbeit"><h2>So kommen E-Mails hierher</h2><p class="muted">Hier erscheinen die E-Mails aus Postfächern mit dem Haken „als Anliegen“. '
                . 'Anliegen von Patienten stehen zugleich im Telefon und werden dort beantwortet; alles andere sortieren Sie hier in Ordner.' . (self::$r['admin'] ? ' <a href="' . dk_h(self::u('/einstellungen')) . '#post">Postfächer einstellen</a>' : '') . '</p></section></div></main>';
        }
        $m = Mailarchiv::mail($d);
        return $o . '<div class="dk-arbeit">' . self::zurListe()
            . self::mailKarte($d, $m, $personen, $k) . '</div></div></main>';
    }

    /** Einstellungen → E-Mail-Ordner: Sortieren durch die KI. */
    public static function einstFold(\PraxisherzModul $k): string {
        $wahl = '';
        foreach (Mailarchiv::SORTIEREN as $w => $text) $wahl .= '<label class="dk-haken"><input type="radio" name="sortieren" value="' . $w . '"' . (Mailarchiv::sortieren() === $w ? ' checked' : '') . '> ' . dk_h($text) . '</label>';
        return '<details class="fold" id="emails" data-symbol="ordner"><summary><h2>E-Mail-Ordner</h2></summary><div class="fold-body">'
            . '<p class="hilfe-zeile">E-Mails aus Postfächern mit dem Haken <a href="#post">„als Anliegen“</a> stehen unter „E-Mails“.' . self::hilfe('Jede dieser E-Mails geht sofort ans Telefon zu den Anliegen und zusätzlich ins Archiv unter „E-Mails“. Die KI (Einstellung „KI“) vergibt Art, Tags und Dringlichkeit, fasst zusammen und schlägt Antworten vor. Legen Sie eine E-Mail in einen Ordner, verschwindet sie im Telefon, solange sie dort noch niemand bearbeitet hat. Ohne KI sortieren Sie von Hand.') . '</p>'
            . (Ki::an($k) || Mailarchiv::sortieren() === 'aus' ? '' : '<p class="dk-klein">Die KI ist noch nicht eingeschaltet, bis dahin sortieren Sie von Hand. <a href="#ki">KI einschalten</a></p>')
            . self::einstForm('mail-einst', '<fieldset class="dk-feldgruppe"><legend>Sortieren durch die KI</legend>' . $wahl . '</fieldset><button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → Rechnungen aus E-Mails: Ordner im Netzwerkspeicher (Rechnungsausgang) und ob von selbst exportiert wird. */
    public static function rechnungenFold(\PraxisherzModul $k): string {
        $a = $k->verbindung('ablage');
        [$ziel, $ordner] = Mailarchiv::rechnungsZiel();
        $ziele = '<option value="">– nicht eingerichtet –</option>';
        foreach ((array)($a['ziele'] ?? []) as $x) $ziele .= '<option value="' . dk_h((string)$x['id']) . '"' . ($ziel === (string)$x['id'] ? ' selected' : '') . '>' . dk_h((string)$x['name']) . '</option>';
        return '<details class="fold" id="rechnungen" data-symbol="rechnung"><summary><h2>Rechnungen aus E-Mails</h2></summary><div class="fold-body">'
            . '<p>Rechnungen legt Praxisherz als PDF in einen Ordner im Netzwerkspeicher, zum Beispiel für die Buchhaltung (Rechnungsausgang).</p>'
            . (!$a || !($a['ziele'] ?? []) ? '<p class="dk-klein">Legen Sie zuerst einen Netzwerkspeicher an und setzen Sie dort den Haken bei „Dokumente“. <a href="/verwaltung/verbindungen?v=ablage#ziel-neu">Jetzt einrichten</a></p>' : '')
            . self::einstForm('mail-rechnung', '<div class="dk-zwei"><label class="dk-feld"><span>Netzwerkspeicher</span><select name="ziel">' . $ziele . '</select></label>'
                . self::feld('Unterordner dort', 'ordner', $ordner, 'maxlength="80" placeholder="Rechnungen"') . '</div>'
                . self::haken('auto', 'Rechnungen von selbst exportieren, sobald sie im Ordner „Rechnungen“ liegen', Speicher::wert('mail_rechnung_auto', '') === '1', 'Gilt für jede E-Mail einmal – egal, ob die KI, eine Regel oder Sie sie in den Ordner legen. Mit „Vorschlagen – ich bestätige“ also erst nach Ihrer Bestätigung.')
                . '<button class="button secondary">Speichern</button>') . '</div></details>';
    }

    /** Einstellungen → Regeln für E-Mails (nach Absender): Liste mit Löschen und ein Formular für eine neue Regel. */
    public static function regelnFold(): string {
        $alle = Mailarchiv::ordner();
        $regeln = Mailarchiv::regeln();
        $namen = [];
        $wahl = '';
        foreach ($alle as $x) {
            $namen[(int)$x['id']] = (string)$x['name'];
            if (!in_array($x['fest'], ['eingang', 'spam'], true)) $wahl .= '<option value="' . (int)$x['id'] . '">' . ((int)$x['tiefe'] ? '– ' : '') . dk_h((string)$x['name']) . '</option>';
        }
        $o = '<details class="fold" id="mail-regeln" data-symbol="mail"><summary><h2>Regeln für E-Mails</h2>' . ($regeln ? '<span class="tag ok">' . count($regeln) . '</span>' : '') . '</summary><div class="fold-body"><p class="hilfe-zeile">E-Mails bestimmter Absender kommen gleich in einen Ordner.' . self::hilfe('Eine Regel gilt für neu eingehende E-Mails und geht der KI vor. Absender = Adresse, der Teil hinter dem @ oder ein Teil des Namens; zusätzlich oder stattdessen ein Wort im Betreff. Achtung: Was eine Regel einsortiert, verschwindet im Telefon bei den Anliegen. Schneller geht es an einer einsortierten E-Mail mit „Mehr“ → „Absender immer nach …“.') . '</p>';
        if ($regeln) {
            $o .= '<ul class="dk-mregeln">';
            foreach ($regeln as $r) $o .= '<li><span>' . ($r['absender'] !== '' ? 'Absender enthält „' . dk_h($r['absender']) . '“' : '') . ($r['absender'] !== '' && $r['betreff'] !== '' ? ' und ' : '') . ($r['betreff'] !== '' ? 'Betreff enthält „' . dk_h($r['betreff']) . '“' : '')
                . ' → <strong>' . dk_h($namen[$r['ordner']] ?? 'Ordner fehlt') . '</strong></span>'
                . self::einstForm('mail-regel-weg', '<input type="hidden" name="regel" value="' . dk_h($r['id']) . '"><button class="ib rot" title="Regel löschen" aria-label="Regel löschen" data-loeschen="Regel löschen?">' . self::ico('loeschen') . '</button>') . '</li>';
            $o .= '</ul>';
        } else $o .= '<p class="leerstand">' . self::ico('filter') . 'Noch keine Regel.</p>';
        return $o . self::einstForm('mail-regel', '<div class="dk-zwei">' . self::feld('Absender enthält', 'absender', '', 'maxlength="80" placeholder="z. B. labor.example.org"') . self::feld('Betreff enthält (freiwillig)', 'betreff', '', 'maxlength="80" placeholder="z. B. Rechnung"') . '</div>'
            . '<label class="dk-feld"><span>In den Ordner</span><select name="ordner">' . $wahl . '</select></label><button class="button secondary">Regel hinzufügen</button>') . '</div></details>';
    }
}
