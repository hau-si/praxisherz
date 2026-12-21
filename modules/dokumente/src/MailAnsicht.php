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
        'mail-ki' => 'Die KI hat die E-Mail eingeordnet.', 'mail-einst' => 'Gespeichert.', 'mail-export' => 'In den Rechnungsausgang gelegt.', 'mail-anhang' => 'Der Anhang liegt im Posteingang und wird dort aufbereitet.',
        'mail-regel' => 'Regel gespeichert. Sie gilt für E-Mails, die ab jetzt eingehen.', 'mail-regel-weg' => 'Regel gelöscht.', 'mail-zurueck' => 'Das Verschieben ist zurückgenommen.'];
    private const FEST = ['eingang' => 'eingang', 'rechnungen' => 'rechnung', 'werbung' => 'ansage', 'spam' => 'schutz'];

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
        $farbe = $dringend ? 'rot' : match ($d['status']) { 'arzt' => 'blau', 'erledigt', 'papierkorb' => 'grau', default => ($m['art'] === 'werbung' ? 'grau' : 'gelb') };
        $marken = self::tagsVon($d, $m);
        if ($m['telefon'] === 'offen' && $m['kennung'] !== '') $marken .= '<span class="tag" title="Diese E-Mail steht auch im Telefon bei den Anliegen.">im Telefon</span>';
        if ($d['status'] === 'arzt') $marken .= '<span class="tag opt">' . dk_h($d['arzt_name'] !== '' ? 'Bei ' . $d['arzt_name'] : 'Bei den Ärzten') . '</span>';
        if ($m['verlauf']) $marken .= '<span class="tag ok">beantwortet</span>';
        if ($m['export'] > 0) $marken .= '<span class="tag ok">exportiert</span>';
        if ($m['anhaenge']) $marken .= '<span class="tag opt">' . count($m['anhaenge']) . (count($m['anhaenge']) === 1 ? ' Anhang' : ' Anhänge') . '</span>';
        if ((int)($d['aufgaben_offen'] ?? 0) > 0) $marken .= '<span class="tag warn">' . (int)$d['aufgaben_offen'] . ' Aufg.</span>';
        if (($d['wieder'] ?? '') !== '' && in_array($d['status'], ['offen', 'vidiert'], true)) $marken .= '<span class="tag opt">ab ' . dk_h(substr(Dokumente::datumText((string)$d['wieder']), 0, 6)) . '</span>';
        if ($mitOrt) $marken .= '<span class="tag opt">' . dk_h($d['status'] === 'erledigt' ? 'Erledigt' : ($ordner[(int)$d['mail_ordner']] ?? 'Eingang')) . '</span>';
        return '<a class="vg-zeile dk-zeile dk-mzeile ' . $farbe . ($aktiv ? ' aktiv' : '') . '" href="' . dk_h($ziel) . '" draggable="true" data-dk-mail="' . (int)$d['id'] . '"' . ($aktiv ? ' aria-current="true"' : '') . '>'
            . '<span class="vg-zeile-kopf"><span><strong>' . dk_h($d['absender'] !== '' ? $d['absender'] : 'Unbekannter Absender') . '</strong><small>' . dk_h($d['betreff'] !== '' ? $d['betreff'] : '(ohne Betreff)') . '</small></span>'
            . '<small>' . dk_h(self::kurz((int)$d['eingang'])) . '</small></span><span class="vg-fuss"><span class="vg-marken">' . $marken . '</span></span></a>';
    }

    /** Ordnerbaum links: jeder Eintrag ist Ziel zum Ablegen (data-dk-ziel). */
    private static function baum(string $wo, array $z, array $alle): string {
        $punkt = static function (string $ziel, string $symbol, string $name, int $n, bool $an, int $tiefe = 0, bool $rot = false) : string {
            return '<li><a class="dk-o' . ($an ? ' on' : '') . ($tiefe ? ' unter' : '') . '" href="' . dk_h(self::u('/emails', ['o' => $ziel === (string)Mailarchiv::fest('eingang') ? '' : $ziel])) . '" data-dk-ziel="' . dk_h($ziel) . '"' . ($an ? ' aria-current="true"' : '') . '>'
                . self::ico($symbol) . '<span>' . dk_h($name) . '</span>' . ($n > 0 ? '<span class="zaehler' . ($rot ? '' : ' leise') . '">' . $n . '</span>' : '') . '</a></li>';
        };
        $o = '<aside class="card dk-ordner" data-dk-ordner data-dk-verschieben="' . dk_h(self::u('/emails/verschieben')) . '"><h2>Ordner</h2><ul>';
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
            $o .= '<p class="dk-klein dk-ohilfe">E-Mails aus der Liste auf einen Ordner ziehen. Mehrere wählen: Strg + Klick, eine Reihe mit Umschalt + Klick.</p>';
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
        return '<div class="dk-ki dk-kizeile"><p><strong>' . self::ico('stern') . 'Vorschlag der KI:</strong> ' . implode(' · ', $teile) . '</p>'
            . self::form('mail-sortieren', 0, '<button class="button primary">Alle so einsortieren</button>', 'inline') . '</div>';
    }

    /** Karte über dem Seitenbild: Absender, Tags, Vorschlag, Rechnungsausgang, Anhänge, Verlauf der Antworten, Antwortfeld. */
    private static function mailKarte(array $d, array $m, \PraxisherzModul $k): string {
        $id = (int)$d['id'];
        $mfa = self::$r['eingang'];
        $aktiv = in_array($d['status'], ['offen', 'vidiert'], true);
        $o = '<section class="card dk-mailkarte"><header><h2>' . dk_h($d['betreff'] !== '' ? (string)$d['betreff'] : '(ohne Betreff)') . '</h2><p class="muted">von ' . dk_h(trim($m['name'] . ($m['von'] !== '' ? ' <' . $m['von'] . '>' : '')) ?: 'unbekannt')
            . ' · ' . dk_h(self::zeit((int)$d['eingang'])) . '</p><p class="vg-marken">' . self::tagsVon($d, $m) . '</p></header>';
        if ($m['telefon'] === 'offen' && $m['kennung'] !== '' && isset($k->menue()['apps']['/telefon/'])) $o .= '<p class="dk-klein">Diese E-Mail steht auch im Telefon bei den Anliegen: <a href="/telefon/?id=' . dk_h($m['kennung']) . '">dort öffnen</a>. '
            . 'Legen Sie sie hier in einen Ordner, verschwindet sie dort, solange sie noch niemand bearbeitet hat.</p>';
        // Der Text zum Lesen (das Seitenbild darunter ist dieselbe Nachricht als PDF für Akte und Vorlage)
        if ($m['inhalt'] !== '') $o .= '<div class="dk-mailtext">' . nl2br(dk_h($m['inhalt'])) . '</div>';
        // Vorschlag der KI für diese E-Mail
        $vor = $aktiv ? Mailarchiv::ordnerEins($m['vorschlag']) : null;
        if ($vor && $mfa) $o .= '<div class="dk-ki"><p><strong>' . self::ico('stern') . 'Vorschlag der KI:</strong> Ordner „' . dk_h((string)$vor['name']) . '“</p>'
            . self::form('mail-vorschlag', $id, '<button class="button secondary">Übernehmen</button>', 'inline') . self::form('mail-vorschlag-weg', $id, '<button class="dk-link">Nein, hier lassen</button>', 'inline') . '</div>';
        if ($mfa && $aktiv && $d['ki_stand'] !== 'ok' && Ki::an($k)) $o .= self::form('mail-ki', $id, '<button class="button secondary mit-icon" data-wartet="KI liest …" title="Art, Tags, Dringlichkeit, Zusammenfassung und Antwortvorschläge von der KI holen">' . self::ico('stern') . 'Von der KI einordnen lassen</button>'
            . ($d['ki_fehler'] !== '' ? '<span class="dk-klein"> Letzter Versuch: ' . dk_h((string)$d['ki_fehler']) . '</span>' : ''), 'inline');
        // Verschieben ohne Ziehen (Tastatur, Handy)
        if ($mfa && $d['status'] !== 'arzt') {
            $ziele = '';
            foreach (Mailarchiv::ordner() as $x) if ((int)$x['id'] !== (int)$d['mail_ordner'] || !$aktiv) $ziele .= '<option value="' . (int)$x['id'] . '">' . ((int)$x['tiefe'] ? '– ' : '') . dk_h((string)$x['name']) . '</option>';
            $o .= self::form('mail-verschieben', $id, '<label class="dk-klein" for="dk-mziel">Verschieben nach</label> <select name="ziel" id="dk-mziel">' . $ziele . '</select> <button class="button secondary">Verschieben</button>', 'inline dk-mverschieben');
        }
        // Regel aus dieser E-Mail: künftige E-Mails desselben Absenders kommen gleich in diesen Ordner
        $hier = Mailarchiv::ordnerEins((int)$d['mail_ordner']);
        if ($mfa && $aktiv && $hier && !in_array($hier['fest'], ['eingang', 'spam'], true) && filter_var($m['von'], FILTER_VALIDATE_EMAIL) && Mailarchiv::regelFuer($m['von'], $m['name'], (string)$d['betreff']) === null)
            $o .= self::form('mail-regel-neu', $id, '<button class="dk-link" title="Legt eine Regel an: E-Mails von ' . dk_h($m['von']) . ' kommen ab jetzt gleich in den Ordner „' . dk_h((string)$hier['name']) . '“. Regeln ändern Sie unter Einstellungen → E-Mails.">'
                . 'E-Mails von ' . dk_h($m['von']) . ' immer nach „' . dk_h((string)$hier['name']) . '“</button>', 'inline');
        // Rechnungsausgang
        if ($mfa && $d['status'] !== 'papierkorb' && ($m['art'] === 'rechnung' || (int)$d['mail_ordner'] === Mailarchiv::fest('rechnungen') || $m['export'] > 0)) {
            $h = Mailarchiv::exportHindernis($k);
            $o .= '<div class="dk-export">' . self::form('mail-export', $id, '<button class="button ' . ($m['export'] > 0 ? 'secondary' : 'primary') . ' mit-icon"' . ($h !== '' ? ' disabled' : '') . ($m['export'] > 0 ? ' data-frage="Noch einmal exportieren?"' : '') . '>'
                . self::ico('rechnung') . 'In den Rechnungsausgang</button>', 'inline')
                . ($m['export'] > 0 ? '<span class="tag ok">exportiert ' . dk_h(self::zeit($m['export'])) . '</span>' : '') . ($h !== '' ? '<span class="dk-klein">' . dk_h($h) . '</span>' : '') . '</div>';
        }
        // Anhänge
        if ($m['anhaenge']) {
            $o .= '<ul class="dk-anhaenge">';
            foreach ($m['anhaenge'] as $a) {
                $nr = (int)($a['nr'] ?? 0);
                if (Mailarchiv::anhangPfad($id, $nr) === null) continue;
                $o .= '<li>' . self::ico('pdf') . '<a href="' . dk_h(self::u('/emails/anhang/' . $id . '/' . $nr . '.pdf')) . '" target="_blank" rel="noopener">' . dk_h((string)($a['name'] ?? "Anhang $nr")) . '</a> <small class="muted">'
                    . (int)($a['seiten'] ?? 0) . ' S., ' . dk_h(self::groesse((int)($a['groesse'] ?? 0))) . '</small>'
                    . ($mfa && $d['status'] !== 'papierkorb' ? self::form('mail-anhang', $id, '<input type="hidden" name="nr" value="' . $nr . '"><button class="dk-link" title="Legt den Anhang als eigenes Dokument in den Posteingang (Aufbereitung, KI, In die Akte).">in den Posteingang</button>', 'inline') : '') . '</li>';
            }
            $o .= '</ul>';
        }
        foreach ($m['verlauf'] as $x) $o .= '<div class="dk-mantwort"><p class="dk-klein"><strong>Antwort der Praxis</strong> · ' . dk_h((string)($x['name'] ?? '')) . ', ' . dk_h(self::zeit((int)($x['zeit'] ?? 0)))
            . (($x['wo'] ?? '') === 'telefon' ? ' · im Telefon' : '') . '</p><p>' . nl2br(dk_h((string)($x['text'] ?? ''))) . '</p></div>';
        // Antworten
        if ($mfa && $aktiv && filter_var($m['von'], FILTER_VALIDATE_EMAIL)) {
            if (!$k->nachrichtenBereit()['mail']) $o .= '<p class="dk-klein">Zum Antworten fehlt eine E-Mail-Adresse zum Senden. <a href="/verwaltung/verbindungen?v=mail">Jetzt einrichten</a> (nur Admin)</p>';
            else {
                $chips = '';
                foreach ($m['antworten'] as $t) $chips .= '<button type="button" class="vg-chip" data-dk-antwort="' . dk_h($t) . '" title="' . dk_h($t) . '">' . self::ico('stern') . ' ' . dk_h(mb_strlen($t) > 60 ? mb_substr($t, 0, 58) . '…' : $t) . '</button>';
                $o .= '<details class="dk-mantworten"' . ($m['antworten'] && !$m['verlauf'] && $m['telefon'] !== 'offen' ? ' open' : '') . '><summary class="button secondary mit-icon">' . self::ico('mail') . 'Antworten</summary>'
                    . self::form('mail-antwort', $id, '<p class="dk-klein">an <strong>' . dk_h($m['von']) . '</strong></p>'
                        . ($chips !== '' ? '<p class="dk-klein">Vorschläge der KI – bitte vor dem Senden prüfen:</p><div class="vg-chips">' . $chips . '</div>' : '')
                        . '<textarea name="text" rows="9" maxlength="' . Mailarchiv::ANTWORT_MAX . '" required aria-label="Text der Antwort" data-dk-antworttext>' . dk_h("Guten Tag,\n\nvielen Dank für Ihre Nachricht. ") . '</textarea>'
                        . '<label class="dk-haken"><input type="checkbox" name="erledigt" value="1" checked> Danach als erledigt ablegen</label>'
                        . '<button class="button primary mit-icon">' . self::ico('senden') . 'Senden</button><small class="muted"> Nicht verschlüsselt: keine Befunde oder Diagnosen. Darunter steht „Mit freundlichen Grüßen“ und der Name der Praxis.</small>', '', 'data-nicht-merken') . '</details>';
            }
        }
        return $o . '</section>';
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
        $id = (int)($q['id'] ?? 0);
        $d = $id > 0 ? Dokumente::eins($id) : null;
        if ($d !== null && (int)$d['mail_ordner'] <= 0) $d = null;
        if ($d === null && $liste) $d = $liste[0];
        $param = fn(array $mehr) => array_filter(['o' => $wo !== (string)$eingang ? $wo : '', 'q' => $suche] + $mehr, fn($x) => $x !== '' && $x !== 0);
        self::$zurueck = self::u('/emails', $param(['id' => $d ? (int)$d['id'] : 0]));
        $stelle = -1;
        foreach ($liste as $i => $zeile) if ($d !== null && (int)$zeile['id'] === (int)$d['id']) $stelle = $i;
        $nach = fn(int $i) => isset($liste[$i]) && $stelle >= 0 ? self::u('/emails', $param(['id' => (int)$liste[$i]['id']])) : '';
        self::$nachbarn = ['davor' => $nach($stelle - 1), 'danach' => $nach($stelle + 1), 'stelle' => $stelle + 1, 'zahl' => count($liste), 'ohne' => self::u('/emails', $param([]))];

        $titel = match ($wo) { 'dringend' => 'Dringend', 'erledigt' => 'Erledigt', 'papierkorb' => 'Papierkorb', default => $namen[(int)$wo] ?? 'Eingang' };
        $o = '<main class="modul dk dk-weit">' . self::kopfzeile('/emails', $z) . $meldung . '<div class="dk-raster dk-mail" data-dk-stand="' . dk_h(Dokumente::stand()) . '" data-dk-standurl="' . dk_h(self::u('/stand')) . '">';
        $o .= self::baum($suche !== '' ? '' : $wo, $mz, $alle);
        $o .= '<aside class="vg-spalte"><div class="vg-kopf"><strong>' . dk_h($suche !== '' ? 'Suche' : $titel) . '</strong></div>'
            . '<form method="get" action="' . dk_h(self::u('/emails')) . '" role="search"><input type="search" name="q" value="' . dk_h($suche) . '" placeholder="E-Mails suchen" title="Sucht in allen Ordnern nach Absender, Betreff, Text, Patient und Tags" aria-label="E-Mails durchsuchen"></form>';
        if ($suche !== '') $o .= '<p class="dk-klein dk-ueberall">' . count($liste) . (count($liste) === 1 ? ' Treffer' : ' Treffer') . ' in allen Ordnern · <a href="' . dk_h(self::u('/emails', ['o' => $wo !== (string)$eingang ? $wo : ''])) . '">Suche beenden</a></p>';
        if ($suche === '' && $wo === (string)$eingang) $o .= self::vorschlagZeile();
        $o .= '<div class="vg-liste">';
        foreach ($liste as $zeile) {
            $zeile['aufgaben_offen'] = $offeneAufgaben[(int)$zeile['id']] ?? 0;
            $o .= self::zeileMail($zeile, $d !== null && (int)$zeile['id'] === (int)$d['id'], self::u('/emails', $param(['id' => (int)$zeile['id']])), $suche !== '' || $wo === 'dringend', $namen);
        }
        if (!$liste) $o .= '<p class="leerstand">' . self::ico($suche !== '' ? 'suche' : 'haken') . dk_h($suche !== '' ? 'Nichts gefunden.' : ($wo === (string)$eingang ? 'Der Eingang ist leer.' : 'Hier liegt nichts.')) . '</p>';
        $o .= '</div></aside>';
        if ($d === null) {
            return $o . '<section class="card dk-leer dk-arbeit"><h2>Keine E-Mail gewählt</h2><p class="muted">Hier erscheinen die E-Mails aus Postfächern mit dem Haken „als Anliegen“ (Einstellungen → Postfächer). '
                . 'Anliegen von Patienten stehen zugleich im Telefon; alles andere sortieren Sie hier in Ordner.</p></section></div></main>';
        }
        $m = Mailarchiv::mail($d);
        return $o . '<div class="dk-arbeit">' . self::lesekopf($d) . self::mailKarte($d, $m, $k)
            // Rechnungen, Werbung und Post von Lieferanten oder Behörden brauchen keinen Patienten – die Karte erscheint dort nur, wenn schon einer eingetragen ist
            . (in_array($m['art'], ['rechnung', 'werbung', 'lieferant', 'behoerde'], true) && Dokumente::patientName($d) === '' ? '' : '<div class="dk-pk">' . self::patientBereich($d, $k) . '</div>') . '<div class="dk-flaeche">'
            . self::dokument($d, $personen, $k, 'eingang') . self::seitenleiste($d, $personen, $k, 'eingang') . '</div></div></div></main>';
    }

    /** Einstellungen → E-Mails: Sortieren durch die KI, Rechnungsausgang, Werbung aufräumen. */
    public static function einstFold(\PraxisherzModul $k): string {
        $a = $k->verbindung('ablage');
        $alleOrdner = Mailarchiv::ordner();
        [$ziel, $ordner] = Mailarchiv::rechnungsZiel();
        $ziele = '<option value="">– nicht eingerichtet –</option>';
        foreach ((array)($a['ziele'] ?? []) as $x) $ziele .= '<option value="' . dk_h((string)$x['id']) . '"' . ($ziel === (string)$x['id'] ? ' selected' : '') . '>' . dk_h((string)$x['name']) . '</option>';
        $wahl = '';
        foreach (Mailarchiv::SORTIEREN as $w => $text) $wahl .= '<label class="dk-haken"><input type="radio" name="sortieren" value="' . $w . '"' . (Mailarchiv::sortieren() === $w ? ' checked' : '') . '> ' . dk_h($text) . '</label>';
        return '<details class="fold" id="emails"><summary><h2>E-Mails</h2></summary><div class="fold-body">'
            . '<p class="hilfe-zeile">E-Mails aus Postfächern mit dem Haken „als Anliegen“ stehen unter „E-Mails“.' . self::hilfe('Jede dieser E-Mails geht sofort ans Telefon zu den Anliegen und zusätzlich ins Archiv unter „E-Mails“. Die KI (Einstellung „KI“ weiter oben) vergibt Art, Tags und Dringlichkeit, fasst zusammen und schlägt Antworten vor. Legen Sie eine E-Mail in einen Ordner, verschwindet sie im Telefon, solange sie dort noch niemand bearbeitet hat. Ohne KI sortieren Sie von Hand.') . '</p>'
            . self::einstForm('mail-einst', '<fieldset class="dk-feldgruppe"><legend>Sortieren durch die KI</legend>' . $wahl . '</fieldset>'
                . '<div class="dk-zwei"><label class="dk-feld"><span>Rechnungsausgang: Netzwerkspeicher</span><select name="ziel">' . $ziele . '</select></label>'
                . self::feld('Unterordner dort', 'ordner', $ordner, 'maxlength="80" placeholder="Rechnungen"') . '</div>'
                . (!$a || !($a['ziele'] ?? []) ? '<p class="dk-klein">Noch kein Netzwerkspeicher für dieses Modul freigegeben (Einrichtung → Verbindungen → Netzwerkspeicher, dort „Dokumente“ ankreuzen).</p>' : '')
                . self::haken('auto', 'Rechnungen von selbst exportieren, sobald sie im Ordner „Rechnungen“ liegen', Speicher::wert('mail_rechnung_auto', '') === '1', 'Gilt für jede E-Mail einmal – egal, ob die KI, eine Regel oder Sie sie in den Ordner legen. Mit „Vorschlagen – ich bestätige“ also erst nach Ihrer Bestätigung.')
                . self::feld('Werbung und Spam nach so vielen Tagen in den Papierkorb (0 = nie)', 'werbung_tage', Speicher::wert('mail_werbung_tage', '30'), 'type="number" min="0" max="3650"')
                . '<button class="button primary">Speichern</button>') . self::regelnTeil($alleOrdner) . '</div></details>';
    }

    /** Regeln nach Absender: Liste mit Löschen und ein Formular für eine neue Regel. */
    private static function regelnTeil(array $alle): string {
        $namen = [];
        $wahl = '';
        foreach ($alle as $x) {
            $namen[(int)$x['id']] = (string)$x['name'];
            if (!in_array($x['fest'], ['eingang', 'spam'], true)) $wahl .= '<option value="' . (int)$x['id'] . '">' . ((int)$x['tiefe'] ? '– ' : '') . dk_h((string)$x['name']) . '</option>';
        }
        $o = '<h3>Regeln nach Absender</h3><p class="hilfe-zeile">E-Mails bestimmter Absender kommen gleich in einen Ordner.' . self::hilfe('Eine Regel gilt für neu eingehende E-Mails und geht der KI vor. Absender = Adresse, der Teil hinter dem @ oder ein Teil des Namens; zusätzlich oder stattdessen ein Wort im Betreff. Achtung: Was eine Regel einsortiert, verschwindet im Telefon bei den Anliegen. Schneller geht es an einer einsortierten E-Mail mit „E-Mails von … immer nach …“.') . '</p>';
        $regeln = Mailarchiv::regeln();
        if ($regeln) {
            $o .= '<ul class="dk-mregeln">';
            foreach ($regeln as $r) $o .= '<li><span>' . ($r['absender'] !== '' ? 'Absender enthält „' . dk_h($r['absender']) . '“' : '') . ($r['absender'] !== '' && $r['betreff'] !== '' ? ' und ' : '') . ($r['betreff'] !== '' ? 'Betreff enthält „' . dk_h($r['betreff']) . '“' : '')
                . ' → <strong>' . dk_h($namen[$r['ordner']] ?? 'Ordner fehlt') . '</strong></span>'
                . self::einstForm('mail-regel-weg', '<input type="hidden" name="regel" value="' . dk_h($r['id']) . '"><button class="ib rot" title="Regel löschen" aria-label="Regel löschen" data-loeschen="Regel löschen?">' . self::ico('loeschen') . '</button>') . '</li>';
            $o .= '</ul>';
        } else $o .= '<p class="leerstand">' . self::ico('filter') . 'Noch keine Regel.</p>';
        return $o . self::einstForm('mail-regel', '<div class="dk-zwei">' . self::feld('Absender enthält', 'absender', '', 'maxlength="80" placeholder="z. B. labor.example.org"') . self::feld('Betreff enthält (freiwillig)', 'betreff', '', 'maxlength="80" placeholder="z. B. Rechnung"') . '</div>'
            . '<label class="dk-feld"><span>In den Ordner</span><select name="ordner">' . $wahl . '</select></label><button class="button secondary">Regel hinzufügen</button>');
    }
}
