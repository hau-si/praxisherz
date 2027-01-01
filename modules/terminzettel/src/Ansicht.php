<?php
declare(strict_types=1);
namespace PraxisherzTerminzettel;

/** HTML der Einstellungsseite (kein Inline-Skript, CSP script-src 'self'). */
final class Ansicht {
    /** Zusätzliche Tags im Kopf der Seite im Rahmen von Praxisherz: Stil, Skript und CSRF-Marke. Dateien tragen eine Versionskennung (sonst zeigt der Browser nach einem Update eine Stunde lang das alte Skript). */
    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . tz_h($csrf) . '"><link rel="stylesheet" href="' . tz_h($base) . '/assets/style.css' . $v('style.css') . '">'
            . '<script src="' . tz_h($base) . '/assets/app.js' . $v('app.js') . '" defer></script>';
    }

    public static function seite(string $base, array $values, string $csrf, string $queue, ?string $meldung, ?string $fehler, string $host): string {
        $h = 'tz_h';
        $tip = static fn(string $key): string => isset(Seite::HILFE[$key]) ? ' <span class="hilfe" tabindex="0" role="note" aria-label="' . tz_h(Seite::HILFE[$key]) . '" data-tip="' . tz_h(Seite::HILFE[$key]) . '">i</span>' : '';
        // Kommt der Kopf aus den Praxisdaten, sind seine beiden Felder gesperrt (app.js schaltet mit dem Haken um); sonst ginge ein eigener Text beim Speichern verloren.
        $kopf = Seite::praxisKopf();
        $fest = static fn(string $key): string => $kopf === null || !isset(['name_text' => 1, 'address_text' => 1][$key]) ? ''
            : ' data-praxis="' . tz_h($kopf[$key === 'name_text' ? 'name' : 'address']) . '"' . ($values['kopf_praxis'] ? ' readonly' : '');
        $text = fn(string $key, string $label, int $max = 80): string => '<label for="f-' . $key . '">' . $h($label) . $tip($key) . '</label><input id="f-' . $key . '" name="' . $key . '" value="' . $h((string)$values[$key]) . '" maxlength="' . $max . '"' . $fest($key) . '>';
        $area = fn(string $key, string $label, int $rows): string => '<label for="f-' . $key . '">' . $h($label) . '</label><textarea id="f-' . $key . '" name="' . $key . '" rows="' . $rows . '" maxlength="1000"' . $fest($key) . '>' . $h((string)$values[$key]) . '</textarea>';
        $check = fn(string $key, string $label): string => '<label class="check"><input type="checkbox" id="f-' . $key . '" name="' . $key . '" value="1"' . ($values[$key] ? ' checked' : '') . '> ' . $h($label) . '</label>';
        // Kleine Auswahlleiste statt Aufklappliste: ein Klick, alle Möglichkeiten sichtbar.
        $seg = function (string $key, array $options, string $name) use ($values, $h): string {
            $o = '';
            foreach ($options as $val => $label) {
                [$kurz, $lang] = is_array($label) ? $label : [$label, $label];
                $o .= '<label title="' . $h($lang) . '"><input type="radio" name="' . $key . '" value="' . $h((string)$val) . '"' . ((string)$val === (string)$values[$key] ? ' checked' : '') . '><span>' . $h($kurz) . '</span></label>';
            }
            return '<span class="seg" role="radiogroup" aria-label="' . $h($name) . '">' . $o . '</span>';
        };
        $groessen = [];
        foreach (Seite::SIZES as $val => $label) $groessen[$val] = [str_replace('x', '×', $val), $label];
        // Vier Stufen mit Namen statt sieben Kürzeln (Wahl des Nutzers 19.12.2026); ein früher gewählter anderer Wert bleibt als fünfte Möglichkeit stehen.
        $stufen = static function (string $key) use ($values, $groessen): array {
            $o = ['1x1' => ['Klein', 'Klein (1×1)'], '1x2' => ['Mittel', 'Mittel: doppelt hoch (1×2)'], '2x2' => ['Groß', 'Groß (2×2)'], '3x3' => ['Sehr groß', 'Sehr groß (3×3)']];
            $jetzt = (string)$values[$key];
            if (!isset($o[$jetzt]) && isset($groessen[$jetzt])) $o[$jetzt] = [$groessen[$jetzt][0], $groessen[$jetzt][1]];
            return $o;
        };
        // Ein/Aus im Kopf des Bausteins: Der Haken gehört zum Formular; ein Klick darauf klappt nicht auf.
        $schalter = fn(string $key, string $titel): string => '<label class="tz-schalter" title="' . $h($titel) . '"><input type="checkbox" id="f-' . $key . '" name="' . $key . '" value="1"' . ($values[$key] ? ' checked' : '') . ' aria-label="' . $h($titel) . '"><span></span></label>';
        $fett = fn(string $key): string => '<label class="tog" title="Fett drucken"><input type="checkbox" name="' . $key . '" value="1"' . ($values[$key] ? ' checked' : '') . '><span><b>F</b></span></label>';
        $format = fn(string $sizeKey, string $boldKey, string $name): string => '<div class="fmt"><span class="sm">Schrift</span>' . $seg($sizeKey, $stufen($sizeKey), $name . ': Schriftgröße') . $fett($boldKey) . '</div>';
        // Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3).
        tz_modul();
        $sym = static fn(string $name): string => '<span class="ico" aria-hidden="true">' . \PraxisherzModul::symbol($name, 'sym') . '</span>';
        $iKopf = $sym('kopfzeile');
        $iTermine = $sym('kalender');
        $iEnde = $sym('fusszeile');
        $iQr = $sym('qr');
        $iLog = $sym('liste');
        $iDrucker = $sym('drucken');
        $logo = Seite::logoDaten();
        $logoZeile = '<div class="logo" data-ablage><div class="logo-bild">' . ($logo !== '' ? '<img src="' . $h($logo) . '" alt="Aktuelles Logo">' : '<span class="muted">Kein Logo</span>') . '</div><div>'
            . '<input type="file" id="logo-datei" accept="image/png,image/jpeg,image/gif" aria-label="Logo-Datei">'
            . '<div class="aktionen"><button type="button" class="secondary klein" id="logo-los" data-ziel="' . $h($base) . '/logo">Hochladen</button>'
            . ($logo !== '' && !Seite::logoAusPraxis() ? '<button class="ib rot" name="aktion" value="logo-entfernen" form="logoform" title="Logo entfernen" aria-label="Logo entfernen" data-loeschen="Logo entfernen?">' . \PraxisherzModul::symbol('loeschen') . '</button>' : '') . '</div>'
            . (Seite::logoAusPraxis() ? '<p class="klein-text">Logo aus den <a href="/verwaltung/praxis#logo">Praxisdaten</a>. Ein eigenes hochladen, wenn auf dem Zettel ein anderes stehen soll.</p>' : '')
            . '<p class="muted klein-text" id="logo-status" role="status"></p><p class="muted klein-text">PNG, JPEG oder GIF bis 2 MB. Wird in Schwarz-Weiß umgerechnet; einfache, kontrastreiche Logos drucken am besten. Beim Hochladen wird die Seite neu geladen: ungespeicherte Änderungen vorher speichern.</p></div></div>';
        $form = '<details class="fold" id="kopf"><summary><h2>' . $iKopf . ' Kopf</h2></summary><div class="tz-body">'
            . '<div class="teil">' . $logoZeile . '<div class="fmt">' . $check('logo_enabled', 'Logo drucken') . '<span class="sm">Breite</span>' . $seg('logo_size', Seite::LOGO_SIZES, 'Logo: Breite') . '<span class="sm">Lage</span>' . $seg('logo_align', Seite::LOGO_ALIGNS, 'Logo: Ausrichtung') . '</div></div>'
            . '<div class="teil">' . $check('kopf_praxis', 'Name und Anschrift aus den Praxisdaten') . '<p class="muted klein-text">' . ($kopf === null ? 'Unter Einrichtung → Praxisdaten steht noch kein Name; bis dahin gilt der Text darunter.' : 'Für einen eigenen Text den Haken entfernen; dann lassen sich die beiden Felder darunter ändern.') . '</p></div>'
            . '<div class="teil">' . $text('name_text', 'Praxisname (erste Zeile)') . $format('name_size', 'name_bold', 'Praxisname') . '</div>'
            . '<div class="teil">' . $area('address_text', 'Adressblock (Straße, Ort, Kontakt, eine Angabe je Zeile)', 3) . $format('address_size', 'address_bold', 'Adressblock') . '</div></div></details>'
            . '<details class="fold" id="termine"><summary><h2>' . $iTermine . ' Termine</h2></summary><div class="tz-body">'
            . '<div class="teil">' . $text('heading', 'Überschrift') . '<div class="fmt"><span class="sm">Schrift</span>' . $seg('heading_size', $stufen('heading_size'), 'Überschrift: Schriftgröße') . '</div></div>'
            . '<div class="teil">' . $check('show_patient', 'Patientennamen drucken') . '<div class="fmt"><span class="sm">Terminliste</span>' . $seg('appointment_size', $stufen('appointment_size'), 'Termine: Schriftgröße') . '</div></div></div></details>'
            . '<details class="fold" id="endtext"><summary><h2>' . $iEnde . ' Endtext</h2></summary><div class="tz-body">' . $area('footer_text', 'Text unter den Terminen (leer = keiner)', 3)
            . '<div class="fmt"><span class="sm">Schrift</span>' . $seg('footer_size', $stufen('footer_size'), 'Endtext: Schriftgröße') . '</div><div class="teil">' . $check('cut', 'Zettel nach dem Druck abschneiden') . '</div></div></details>'
            . '<details class="fold" id="qr"><summary>' . $schalter('qr_enabled', 'Kalender-QR je Termin drucken') . '<h2>' . $iQr . ' Kalender-QR</h2></summary><div class="tz-body">'
            . '<div class="fmt"><span class="sm">Position</span>' . $seg('qr_position', ['below' => ['Unter', 'Unter dem Termin (mittig)'], 'right' => ['Rechts', 'Rechts neben dem Termin'], 'left' => ['Links', 'Links neben dem Termin']], 'Position des QR-Codes')
            . '<span class="sm">Größe</span>' . $seg('qr_size', ['small' => 'Klein', 'medium' => 'Mittel', 'large' => 'Groß'], 'Größe des QR-Codes') . '</div>'
            . $text('qr_summary', 'Text vor dem Termin im Handykalender')
            . '<div class="teil"><div class="fmt"><span class="sm">Weglassen ab</span>' . $seg('qr_ab', array_map(static fn(string $w): array => is_numeric($w) ? [$w, 'Ab ' . $w . ' Terminen ohne Kalender-QR'] : ['Nie', $w], Seite::QR_AB), 'Kalender-QR weglassen ab so vielen Terminen') . '<span class="sm">Terminen</span></div>'
            . '<p class="muted klein-text">Gilt nur für Zettel aus dem Kalender mit dem gemeinsamen Code „Ändern oder absagen“: Dort steht dann je Termin eine Zeile, und von der Seite hinter dem Code kommt jeder Termin in den Handykalender. Zettel aus T2med behalten ihre Codes.</p></div></div></details>'
            . '<details class="fold" id="aendern"><summary>' . $schalter('link_enabled', 'Code zum Ändern oder Absagen drucken') . '<h2>' . $iQr . ' Ändern oder absagen<small class="tz-quelle">Zettel aus dem Kalender</small>' . \PraxisherzModul::hilfe('Ein QR-Code unten auf dem Zettel, für alle Termine zusammen. Er öffnet die Seite Ihrer Homepage, auf der Patienten ihren Termin selbst ändern oder absagen, wie über den Link in der SMS. Er steht nur darauf, wenn dieser Link im Kalender eingeschaltet ist und die Homepage verbunden ist.') . '</h2></summary><div class="tz-body">'
            . $text('link_caption', 'Beschriftung über dem Code') . '<p class="muted klein-text">Lassen sich die Termine online nur absagen, steht dort „Absagen“.</p>'
            . '<div class="fmt"><span class="sm">Größe</span>' . $seg('link_size', ['small' => 'Klein', 'medium' => 'Mittel', 'large' => 'Groß'], 'Größe des Codes zum Ändern oder Absagen') . '</div></div></details>'
            . '<details class="fold" id="absage"><summary>' . $schalter('cancel_enabled', 'Absage-QR unten auf dem Zettel drucken') . '<h2>' . $iQr . ' Absage per E-Mail<small class="tz-quelle">Zettel aus T2med</small>' . \PraxisherzModul::hilfe('Unten auf dem Zettel steht ein QR-Code. Wer ihn mit dem Handy scannt, bekommt eine vorbereitete E-Mail an die Praxis (Empfänger, Betreff und Text wie unten) und kann den Termin damit absagen. Keine Patientendaten eintragen. Auf einem Zettel aus dem Kalender steht er nur, wenn dort der Code zum Ändern oder Absagen fehlt.') . '</h2></summary><div class="tz-body">'
            . $text('cancel_to', 'Empfänger (E-Mail-Adresse der Praxis)') . $text('cancel_subject', 'Betreff', 100)
            . $area('cancel_body', 'Nachrichtentext (höchstens 400 Zeichen)', 5)
            . '<div class="fmt vg-chips" role="group" aria-label="Platzhalter einfügen"><span class="sm">Einfügen</span>'
            . '<button type="button" class="vg-chip" data-platzhalter="{{patient}}" title="Name des Patienten">Patient</button>'
            . '<button type="button" class="vg-chip" data-platzhalter="{{termine}}" title="Alle Termine der Liste mit Art">Alle Termine</button>'
            . '<button type="button" class="vg-chip" data-platzhalter="{{termine_kurz}}" title="Alle Termine nur mit Tag und Uhrzeit">Termine kurz</button>'
            . '<button type="button" class="vg-chip" data-platzhalter="{{erster_termin}}" title="Nur der erste Termin">Erster Termin</button></div>'
            . '<p class="muted klein-text">Die Knöpfe fügen den Platzhalter in das zuletzt angeklickte Feld (Betreff oder Text) ein. Im Betreff ist nur der Patient sinnvoll. Passt die Terminliste nicht mehr in den QR-Code, wird sie automatisch gekürzt, zuletzt weggelassen.</p>' . $text('cancel_caption', 'Aufforderung im Balken über dem QR-Code')
            . '<div class="fmt"><span class="sm">Größe</span>' . $seg('cancel_size', ['small' => 'Klein', 'medium' => 'Mittel', 'large' => 'Groß'], 'Größe des Absage-QR-Codes') . '</div></div></details>'
            . '<details class="fold" id="urlaub"><summary>' . $schalter('urlaub_enabled', 'Nächste Urlaube mit Vertretung ganz unten drucken') . '<h2>' . $iEnde . ' Nächste Urlaube' . \PraxisherzModul::hilfe('Unten auf dem Zettel stehen die nächsten Schließzeiten der Praxis (Urlaub, Fortbildung) mit den Vertretungspraxen. Gepflegt wird das unter Praxis → Öffnungszeiten; hier stellen Sie nur ein, ob und wie weit voraus gedruckt wird.') . '</h2></summary><div class="tz-body">'
            . $text('urlaub_heading', 'Überschrift')
            . '<div class="fmt"><span class="sm">Zeitraum</span>' . $seg('urlaub_tage', Seite::URLAUB_TAGE, 'Zeitraum in die Zukunft') . '</div>'
            . '<div class="fmt"><span class="sm">Schrift</span>' . $seg('urlaub_size', $stufen('urlaub_size'), 'Urlaube: Schriftgröße') . '</div></div></details>';
        $printer = 'http://' . $host . ':631/printers/vTermine';
        // Einrichtung in drei Schritten (Wahl des Nutzers 19.12.2026: Entwurf B); ist alles eingerichtet, bleibt der Bereich zugeklappt.
        $auftraege = Seite::druckauftraege();
        $angekommen = $auftraege['letzter'] !== [];
        $fertig = $queue !== '' && $angekommen;
        $admin = tz_modul()->menue()['admin'];        // Drucker und Firewall öffnen nur Admins der Basis
        $am = tz_modul()->amDrucker('bon');           // Name des Druckers, sobald es mehrere Bondrucker gibt
        $schritt = static fn(int $nr, bool $ok, string $text, string $knopf = ''): string => '<li class="tz-schritt' . ($ok ? ' ok' : '') . '"><span class="tz-nr" aria-hidden="true">' . ($ok ? \PraxisherzModul::symbol('haken') : $nr) . '</span><span>' . $text . '</span>' . $knopf . '</li>';
        $probe = '<form method="post" action="' . $h($base) . '/"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="testdruck">'
            . '<button class="secondary klein"' . ($queue === '' ? ' disabled' : '') . ($am !== '' ? ' title="Druckt' . $h($am) . '"' : '') . '>Beispiel-Terminzettel drucken</button></form>';
        $hilfe = \PraxisherzModul::hilfe('In T2med wird die Terminliste (A6) an den virtuellen Drucker „vTermine“ geschickt. Das Ergebnis wird hier verarbeitet und über den Bondrucker gut lesbar ausgedruckt. Der Bondruck ist mit dem Modul automatisch aktiv.');
        $einrichtung = '<details class="card tz-einr" id="einrichtung"' . ($fertig ? '' : ' open') . '><summary><h2>Einrichtung' . $hilfe . '</h2>' . ($fertig ? '<span class="tag ok">eingerichtet</span>' : '<span class="tag err">noch offen</span>') . '</summary>' . \PraxisherzModul::quellen('datei', 'Terminliste') . '<ol class="tz-schritte">'
            . $schritt(1, $queue !== '', $queue !== '' ? 'Bondrucker' . ($am !== '' ? ' an diesem PC' : '') . ': <strong>' . $h($queue) . '</strong>, Papierbreite ' . ($am !== '' ? tz_modul()->bonBreite() : Seite::bonBreite()) . ' mm' . ($am !== '' ? '. Jeder PC druckt auf seinem Bondrucker.' : '') : 'Bondrucker zuordnen (Einrichtung → Drucker → „Wofür welcher Drucker?“)', $admin ? '<a class="button secondary small" href="/verwaltung/drucker?bereich=zuordnung">Zu den Druckern</a>' : ($queue === '' ? '<span class="muted">Bitte den Admin fragen</span>' : ''))
            . $schritt(2, $angekommen, $angekommen ? 'Terminliste aus T2med kommt an (Drucker „vTermine“)' : 'In T2med unter Einstellungen → Kalender → Terminliste (DIN A6) den Drucker „vTermine“ wählen und eine Terminliste drucken. Den Drucker richtet der Praxisherz-Agent am PC ein.', '<a class="button secondary small" href="/hilfe/arbeitsplatz">Arbeitsplätze</a>')
            . $schritt(3, false, 'Drucken ausprobieren (Beispieldaten)', $probe) . '</ol>';
        $html = '<header class="seitenkopf"><div><p class="eyebrow">Terminzettel</p><h1>Zettel gestalten</h1></div></header><div class="tz">'
            . ($meldung ? '<p class="notice" role="status">' . $h($meldung) . '</p>' : '') . ($fehler ? '<p class="error" role="alert">' . $h($fehler) . '</p>' : '');
        $gitter = '<div class="tz-gitter"><div class="tz-links"><form method="post" action="' . $h($base) . '/" class="stack" id="layout"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="speichern">'
            . $form . '<div class="tz-speichern"><button>Speichern</button><span class="muted">Gedruckt wird erst nach dem Speichern.</span></div></form>'
            . '<form method="post" action="' . $h($base) . '/" id="logoform"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"></form></div>'
            . '<aside class="tz-rechts"><h2>Vorschau (Beispieldaten)</h2>'
            . '<div class="tz-wahl"><span class="seg" role="radiogroup" aria-label="Vorschau: Zettel aus">' . implode('', array_map(static fn(string $w, string $t): string => '<label title="Zettel aus ' . ($w === 't2med' ? '' : 'dem ') . $t . '"><input type="radio" form="testdruck" name="vorschau_quelle" value="' . $w . '"' . ($w === 't2med' ? ' checked' : '') . '><span>' . $t . '</span></label>', ['t2med', 'kalender'], ['T2med', 'Kalender'])) . '</span>'
            . '<span class="seg" role="radiogroup" aria-label="Vorschau: Zahl der Termine">' . implode('', array_map(static fn(int $n): string => '<label title="' . ($n === 1 ? '1 Termin' : $n . ' Termine') . '"><input type="radio" form="testdruck" name="vorschau_zahl" value="' . $n . '"' . ($n === 4 ? ' checked' : '') . '><span>' . $n . '</span></label>', Seite::VORSCHAU)) . '</span><span class="sm">Termine</span></div><div id="vorschau" class="vorschau"><img id="bild" alt="Vorschau des Zettels" hidden><p id="hinweis" class="muted">Wird geladen …</p></div><p id="ungespeichert" class="error" role="alert" hidden>Ungespeicherte Änderungen: Die Vorschau zeigt den Stand des Formulars. Gedruckt wird erst nach „Speichern“.</p>'
            . '<form method="post" id="testdruck" action="' . $h($base) . '/"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="testdruck">'
            . '<button class="secondary"' . ($queue === '' ? ' disabled' : '') . ($am !== '' ? ' title="Druckt' . $h($am) . '"' : '') . '>Beispiel-Terminzettel drucken</button></form>' . ($queue === '' ? '<p class="muted">Kein Bondrucker zugeordnet. ' . tz_modul()->ziel('drucker-wahl') . '</p>' : '') . '</aside></div>';
        $einrichtung .= (static function () use ($h, $iLog, $auftraege): string {
                $p = $auftraege;
                $inhalt = ($p['letzter'] ? '<h3>Letzter Auftrag</h3><pre>' . $h(implode("\n", $p['letzter'])) . '</pre>' : '')
                    . ($p['frueher'] ? '<h3>' . ($p['letzter'] ? 'Davor' : 'Protokoll') . '</h3><pre>' . $h(implode("\n", $p['frueher'])) . '</pre>' : '')
                    ?: '<p class="muted leerstand">Noch kein Auftrag angekommen. Kommt nach dem Drucken aus T2med hier nichts an, erreicht der Auftrag den virtuellen Drucker „vTermine“ nicht (Arbeitsplatz, Treiber, Firewall). Am Windows-PC hilft im Praxisherz-Symbol der Taskleiste „Drucker prüfen“.</p>';
                return '<details class="fold" id="protokoll"><summary><h2>' . $iLog . ' Druckaufträge und Dauer der Schritte</h2></summary><div class="tz-body">' . $inhalt . '</div></details>';
            })()
            . '<details class="fold" id="drucker"><summary><h2>' . $iDrucker . ' Drucker „vTermine“ auf den Arbeitsplätzen einrichten</h2></summary><div class="tz-body">'
            . ''
            . '<details class="how"><summary>Von Hand einrichten (ohne Agent, Mac/Linux oder wenn etwas schiefgeht)</summary><ol>'
            . '<li>Windows: Drucker hinzufügen → „Freigegebenen Drucker über den Namen auswählen“: <code>' . $h($printer) . '</code> – Treiber „Microsoft IPP Class Driver“, Papier A6. Per IP-Adresse (z. B. aus dem VPN) statt des Namens: <code>http://&lt;IP-Adresse&gt;:631/printers/vTermine</code>.</li>'
            . '<li>Windows 11: Fehlt der Treiber „Microsoft IPP Class Driver“ oder akzeptiert Windows die Adresse nicht, PowerShell als Administrator öffnen und ausführen:<pre>' . $h("Enable-WindowsOptionalFeature -Online -FeatureName Printing-Foundation-InternetPrinting-Client -NoRestart | Out-Null\n# Druckspooler neu starten und auf den laufenden Dienst warten; alten Drucker entfernen (behebt „Das Handle ist ungültig“)\nRestart-Service Spooler -Force\n(Get-Service Spooler).WaitForStatus('Running', '00:00:30')\nStart-Sleep 3\nGet-Printer -Name \"Terminzettel\" -ErrorAction SilentlyContinue | Remove-Printer\nAdd-PrinterDriver -Name \"Microsoft IPP Class Driver\"\n\$url = \"" . $printer . "\"\n# Anschluss und Drucker anlegen, bis zu viermal (direkt nach dem Neustart des Spoolers ist der Anschluss manchmal noch nicht nutzbar)\nfor (\$i = 1; \$i -le 4 -and -not (Get-Printer -Name \"Terminzettel\" -ErrorAction SilentlyContinue); \$i++) {\n  Add-PrinterPort -Name \$url -ErrorAction SilentlyContinue\n  Start-Sleep 3\n  Add-Printer -Name \"Terminzettel\" -DriverName \"Microsoft IPP Class Driver\" -PortName \$url -ErrorAction SilentlyContinue\n}\nGet-Printer -Name \"Terminzettel\" | Select-Object Name, DriverName, PortName") . '</pre></li>'
            . '<li>Druckereigenschaften lassen sich nicht öffnen („Das Handle ist ungültig“) oder der Druck bleibt aus: Die Windows-Einrichtung ist veraltet, z. B. nach Neueinrichtung des Servers. Drucker entfernen und mit dem PowerShell-Skript oben neu einrichten (es startet den Druckspooler neu und entfernt den alten Drucker). Eine Meldung beim Löschen alter Anschlüsse („Anschluss unbekannt“) ist harmlos. Möglichst die IP-Adresse statt des Namens verwenden.</li>'
            . '<li>Mac: Drucker hinzufügen → <strong>vTermine</strong> wählen, als Treiber die Datei <a href="' . $h($base) . '/assets/vTermine-PDF.ppd" download>vTermine-PDF.ppd</a> verwenden.</li>'
            . '<li>In T2med unter Einstellungen → Kalender → Terminliste (DIN A6) den Drucker „vTermine“ wählen.</li>'
            . '<li>Voraussetzung: Die ' . ($admin ? '<a href="/verwaltung/sicherheit?bereich=firewall">Firewall</a>' : 'Firewall') . ' der Basis (Einrichtung → Sicherheit' . ($admin ? '' : ', bitte den Admin fragen') . ') lässt Drucken (IPP, Port 631) aus dem Praxisnetz zu; der virtuelle Drucker ist per IPP immer freigegeben (Samba ist nur optional unter Einrichtung → Drucker).</li></ol></details></div></details></details>';
        // Solange etwas fehlt, steht die Einrichtung oben und offen; danach zugeklappt unter dem Zettel.
        return $html . ($fertig ? $gitter . $einrichtung : $einrichtung . $gitter) . '</div>';
    }
}
