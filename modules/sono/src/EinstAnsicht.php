<?php
declare(strict_types=1);
namespace PraxisherzSono;

/** Oberfläche der Einstellungen nach Thema (Sonogerät, Bilder, Befund-PDF, TIRADS-Rechner, In die Akte, Aufbewahrung) und der Bausteine. */
final class EinstAnsicht {
    public const CLIPS = ['video' => 'Als Film (MP4) mit einem Standbild', 'einzel' => 'Als Einzelbilder (JPEG)', 'beides' => 'Film und Einzelbilder'];
    public const UMFANG = ['voll' => 'Messwerte, Befund und Beurteilung', 'kurz' => 'Nur die Beurteilung'];

    private static function h(string $s): string { return sono_h($s); }
    private static function form(string $aktion, string $anker = ''): string {
        return '<form method="post" action="' . self::h(Ansicht::u('/einstellungen')) . ($anker !== '' ? '#' . $anker : '') . '" class="stack">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '">';
    }

    // ---- Geräte -------------------------------------------------------------------------------------------------------
    private static function geraete(\PraxisherzModul $k, array $q, string $server): string {
        $liste = Geraete::liste();
        $dienst = Geraete::dienst();
        $platz = $k->arbeitsplatz();
        $o = '<section class="card" id="geraete" data-symbol="geraet"><div class="so-kartenkopf"><h2>Sonogeräte ' . Ansicht::hilfe('Jedes Gerät bekommt einen eigenen Namen (AE-Titel). Der Server gibt jedem Gerät einen eigenen Servernamen; so sieht jedes Gerät nur seine eigene Warteliste. Bilder nimmt der Server nur von hier eingetragenen Geräten an.') . '</h2>'
            . ($liste ? '<a class="ib haupt" href="' . self::h(Ansicht::u('/einstellungen', ['g' => 'neu'])) . '#geraete" title="Gerät hinzufügen" aria-label="Gerät hinzufügen">' . Ansicht::ico('plus') . '</a>' : '') . '</div>';
        if ($liste) {
            $o .= '<ul class="so-zeilen">';
            foreach ($liste as $g) {
                $plaetze = implode(', ', array_column($g['plaetze'], 'name'));
                $o .= '<li><span><strong>' . self::h($g['name']) . '</strong><small>Gerätename ' . self::h($g['ae']) . ' · Servername ' . self::h($g['server_ae']) . ($plaetze !== '' ? ' · vorgewählt an: ' . self::h($plaetze) : '')
                    . ($g['ip'] !== '' ? ' · nur von ' . self::h($g['ip']) : '') . '</small></span>' . ($g['aktiv'] && $g['ip'] === '' ? '<span class="tag warn">IP-Adresse fehlt</span>' : '') . ($g['aktiv'] && $g['gesehen'] ? '<small class="so-zuletzt">zuletzt ' . Ansicht::zeit($g['gesehen']) . '</small>' : '<span class="tag' . ($g['aktiv'] ? ' warn' : '') . '">' . ($g['aktiv'] ? 'Noch nichts empfangen' : 'Aus') . '</span>') . '<span class="so-zk">'
                    . '<a class="ib" href="' . self::h(Ansicht::u('/einstellungen', ['g' => $g['id']])) . '#geraete" title="Bearbeiten und Anleitung" aria-label="' . self::h($g['name']) . ' bearbeiten">' . Ansicht::ico('bearbeiten') . '</a>'
                    . '<form method="post" action="' . self::h(Ansicht::u('/einstellungen')) . '#geraete" class="inline">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="geraet-loeschen"><input type="hidden" name="g" value="' . $g['id'] . '">'
                    . '<button class="ib rot" type="submit" title="Entfernen" aria-label="' . self::h($g['name']) . ' entfernen" data-loeschen="Gerät entfernen?">' . Ansicht::ico('loeschen') . '</button></form></span></li>';
            }
            $o .= '</ul>';
        } else $o .= '<p class="leerstand">Noch kein Gerät eingerichtet.</p>';
        foreach ($liste as $g) if ($g['aktiv'] && $g['ip'] !== '' && $g['ip_fremd'] !== '' && $g['ip_fremd_zeit'] > time() - 7 * 86400)
            $o .= '<p class="error">„' . self::h($g['name']) . '“ hat sich von der Adresse ' . self::h($g['ip_fremd']) . ' gemeldet (' . Ansicht::zeit($g['ip_fremd_zeit']) . '), eingetragen ist ' . self::h($g['ip']) . '. Die Verbindung wurde nicht angenommen. '
                . 'Hat das Gerät eine neue Adresse bekommen, tragen Sie sie hier ein: <a href="' . self::h(Ansicht::u('/einstellungen', ['g' => $g['id']])) . '#geraete">Gerät bearbeiten</a></p>';
        if (count($liste) > 1) $o .= self::wahlPlaetze($platz);
        foreach (Geraete::unbekannte() as $u) {
            $o .= '<p class="error">Ein Gerät mit dem Namen „' . self::h($u['ae']) . '“ hat sich ' . (int)$u['zahl'] . '-mal gemeldet (zuletzt ' . Ansicht::zeit((int)$u['zeit']) . '), ist aber nicht eingerichtet. Warteliste und Bilder bleiben ihm verschlossen. '
                . ($liste ? 'Ist es eines der Geräte oben, tragen Sie diesen Namen dort ein (Stift). Sonst: ' : '')
                . (preg_match('/^[A-Za-z0-9_-]{1,16}$/D', $u['ae']) ? '<a href="' . self::h(Ansicht::u('/einstellungen', ['g' => 'neu', 'ae' => $u['ae']])) . '#geraete">Als Gerät einrichten</a>' : '') . '</p>';
        }
        $gid = (string)($q['g'] ?? '');
        $g = ctype_digit($gid) ? Geraete::eins((int)$gid) : null;
        if (!$g && $gid !== 'neu') return $o . ($liste ? '' : '<p><a class="button primary mit-icon" href="' . self::h(Ansicht::u('/einstellungen', ['g' => 'neu'])) . '#geraete">' . Ansicht::ico('plus') . 'Gerät hinzufügen</a></p>') . '</section>';
        $o .= '<div class="so-kasten"><h3>' . ($g ? self::h($g['name']) . ' bearbeiten' : 'Gerät hinzufügen') . '</h3>' . self::form('geraet', 'geraete') . '<input type="hidden" name="g" value="' . ($g['id'] ?? 0) . '"><div class="so-felder">'
            . '<label>Bezeichnung in Praxisherz<input name="name" required maxlength="40" value="' . self::h($g['name'] ?? '') . '" placeholder="z. B. Sono Zimmer 2"></label>'
            . '<label>Name des Geräts (AE-Titel) ' . Ansicht::hilfe('Diesen Namen tragen Sie auch am Gerät als dessen „AE Title“ ein. Großbuchstaben, Ziffern, „_“ und „-“, höchstens 16 Zeichen, z. B. HS40.') . '<input name="ae" required maxlength="16" pattern="[A-Za-z0-9_\-]{1,16}" value="' . self::h($g['ae'] ?? (preg_match('/^[A-Za-z0-9_-]{1,16}$/D', (string)($q['ae'] ?? '')) ? strtoupper((string)$q['ae']) : '')) . '" placeholder="HS40"></label>'
            . '<label>IP-Adresse des Geräts ' . Ansicht::hilfe('Nur von dieser Adresse nimmt der Server Bilder an und zeigt die Warteliste mit den Namen der Patienten. Ohne Adresse genügt jedem Gerät im Praxisnetz, das die Namen kennt. Das Gerät braucht dafür eine feste Adresse (am Gerät eingestellt oder im Router fest zugeteilt); sie steht am Gerät bei den Netzwerk-Einstellungen.')
            . '<input name="ip" maxlength="15" inputmode="decimal" value="' . self::h($g['ip'] ?? '') . '" placeholder="z. B. 192.0.2.50">' . ($g && $g['ip'] === '' && $g['ip_gesehen'] !== '' ? '<small>Zuletzt kam das Gerät von ' . self::h($g['ip_gesehen']) . '. Stimmt das mit der Anzeige am Gerät überein, tragen Sie diese Adresse ein.</small>' : '') . '</label>'
            . '<label class="so-lang">Umlaute in Patientennamen<select name="zeichensatz">';
        foreach (Geraete::ZEICHENSAETZE as $id => $t) $o .= '<option value="' . $id . '"' . (($g['zeichensatz'] ?? 'latin1') === $id ? ' selected' : '') . '>' . self::h($t) . '</option>';
        $o .= '</select></label></div>' . ($g ? '<label class="check"><input type="checkbox" name="aktiv" value="1"' . ($g['aktiv'] ? ' checked' : '') . '> Gerät ist in Betrieb</label>' : '')
            . '<p class="so-ed-fuss"><button class="primary" type="submit">' . ($g ? 'Speichern' : 'Hinzufügen') . '</button> <a class="button secondary" href="' . self::h(Ansicht::u('/einstellungen')) . '#geraete">Abbrechen</a></p></form>';
        if ($g) {
            // Arbeitsplatz
            $hier = $platz !== null && in_array($platz['id'], array_column($g['plaetze'], 'id'), true);
            $o .= '<h3>Arbeitsplatz ' . Ansicht::hilfe('An einem zugeordneten Arbeitsplatz ist dieses Gerät bei „Neue Untersuchung“ vorgewählt. Zuordnen geht nur an dem PC selbst (Praxisherz erkennt ihn, wenn der Agent die Seite öffnet: Mein Konto → Mein Arbeitsplatz).') . '</h3>';
            if ($platz === null) $o .= '<p class="hinweis">Dieser PC ist nicht als Arbeitsplatz erkannt (Mein Konto → Mein Arbeitsplatz). Öffnen Sie diese Seite an dem PC, der neben dem Gerät steht, über den Agent (Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste).</p>';
            else {
                $o .= '<form method="post" action="' . self::h(Ansicht::u('/einstellungen', ['g' => $g['id']])) . '#geraete" class="inline">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="' . ($hier ? 'platz-loesen' : 'platz') . '"><input type="hidden" name="g" value="' . $g['id'] . '">'
                    . '<button class="secondary mit-icon" type="submit">' . Ansicht::ico('bildschirm') . ($hier ? 'Zuordnung zu diesem Arbeitsplatz („' . self::h($platz['name']) . '“) lösen' : 'Diesem Arbeitsplatz („' . self::h($platz['name']) . '“) zuordnen') . '</button></form>';
            }
            // Werte und Anleitungen
            $o .= '<h3>Am Gerät einzutragen</h3><div class="so-tabelle"><table><thead><tr><th>Wofür</th><th>AE Title des Servers</th><th>IP-Adresse (Host)</th><th>Port</th></tr></thead><tbody>';
            foreach (Anleitungen::werte($g, $server, $dienst['ports']) as [$wofuer, $ae, $ip, $port]) $o .= '<tr><td>' . self::h($wofuer) . '</td><td><code>' . self::h($ae) . '</code></td><td><code>' . self::h($ip) . '</code></td><td><code>' . self::h($port) . '</code></td></tr>';
            $o .= '<tr><td>Das Gerät selbst (eigener AE Title)</td><td colspan="3"><code>' . self::h($g['ae']) . '</code></td></tr></tbody></table></div>'
                . '<p class="hinweis">Als IP-Adresse die Adresse des Praxisherz-Servers eintragen (nicht den Namen). Unter Einrichtung → Sicherheit → Firewall müssen die Ports ' . (int)$dienst['ports']['warteliste'] . ' und ' . (int)$dienst['ports']['bilder'] . ' für das Netz freigegeben sein, in dem das Gerät steht.</p>';
            foreach (Anleitungen::HERSTELLER as $hid => [$titel, $schritte]) {
                $o .= '<details class="how" id="anleitung-' . $hid . '"><summary>Anleitung: ' . self::h($titel) . '</summary><ol>';
                foreach ($schritte as $s) $o .= '<li>' . self::h($s) . '</li>';
                $o .= '</ol></details>';
            }
            $o .= '<p class="hinweis">' . self::h(Anleitungen::HINWEIS) . '</p>';
        }
        return $o . '</div></section>';
    }

    // ---- Messwerte -------------------------------------------------------------------------------------------------------
    private static function messwerte(array $q): string {
        $liste = Geraete::liste();
        $o = '<section class="card" id="messwerte" data-symbol="tabelle"><h2>Messwerte ' . Ansicht::hilfe('Schickt das Gerät Messungen mit (Messbericht, „Structured Report“), ordnen Sie hier einmal zu, welche Messung zu welchem Wert im Befund gehört. Die Zuordnung ist das Profil des Geräts; es lässt sich als Datei weitergeben und bei einem gleichen Gerät einlesen.') . '</h2>';
        if (!$liste) return $o . '<p class="leerstand"><a href="' . self::h(Ansicht::u('/einstellungen', ['g' => 'neu'])) . '#geraete">Zuerst ein Gerät einrichten.</a></p></section>';
        $mg = (int)($q['mg'] ?? $liste[0]['id']);
        $g = Geraete::eins($mg) ?? $liste[0];
        if (count($liste) > 1) {
            $o .= '<p class="chips">';
            foreach ($liste as $x) $o .= '<a class="chip' . ($x['id'] === $g['id'] ? ' an' : '') . '" href="' . self::h(Ansicht::u('/einstellungen', ['mg' => $x['id']])) . '#messwerte">' . self::h($x['name']) . '</a>';
            $o .= '</p>';
        }
        $zeilen = Messwerte::empfangen($g);
        $bekannt = array_flip(array_column($zeilen, 'kennung'));
        foreach ($g['profil']['zuordnung'] as $z) {   // im Profil, aber von diesem Gerät noch nicht empfangen (z. B. nach dem Einlesen einer Profildatei)
            $kn = Messwerte::kennung($z);
            if (!isset($bekannt[$kn])) $zeilen[] = ['kennung' => $kn, 'schema' => $z['schema'], 'code' => $z['code'], 'bedeutung' => $z['bedeutung'], 'pfad' => $z['pfad'], 'einheit' => '', 'beispiel' => '', 'ziel' => $z['ziel'], 'faktor' => (float)$z['faktor'], 'vorschlag' => false, 'genormt' => false, 'pruefen' => ''];
        }
        $o .= self::form('zuordnung', 'messwerte') . '<input type="hidden" name="g" value="' . $g['id'] . '"><div class="so-felder"><label>Name des Profils<input name="profil_name" maxlength="60" value="' . self::h($g['profil']['name']) . '" placeholder="z. B. HS40 Echo"></label>'
            . '<label>Hersteller und Modell<input name="profil_hersteller" maxlength="60" value="' . self::h($g['profil']['hersteller']) . '"></label></div>';
        if (!$zeilen) $o .= '<p class="leerstand">Von diesem Gerät sind noch keine Messwerte angekommen. Machen Sie eine Untersuchung mit Messungen (am Gerät muss „Structured Report“ bzw. „Storage SR“ eingeschaltet sein) – danach stehen die Messungen hier zur Zuordnung.</p>';
        else {
            $o .= '<div class="so-tabelle so-mess"><table><thead><tr><th>Messung des Geräts</th><th>Beispiel</th><th>gehört zu</th><th>mal</th></tr></thead><tbody>';
            foreach ($zeilen as $i => $z) {
                $o .= '<tr><td><strong>' . self::h($z['bedeutung'] !== '' ? $z['bedeutung'] : $z['code']) . '</strong>' . ($z['pfad'] !== '' ? '<br><small>' . self::h($z['pfad']) . '</small>' : '')
                    . '<input type="hidden" name="z[' . $i . '][schema]" value="' . self::h($z['schema']) . '"><input type="hidden" name="z[' . $i . '][code]" value="' . self::h($z['code']) . '"><input type="hidden" name="z[' . $i . '][bedeutung]" value="' . self::h($z['bedeutung']) . '"><input type="hidden" name="z[' . $i . '][pfad]" value="' . self::h($z['pfad']) . '">' . ($z['genormt'] ? '<input type="hidden" name="z[' . $i . '][norm]" value="' . self::h(Messwerte::normVorwahl($z)) . '">' : '') . '</td>'
                    . '<td>' . self::h(trim($z['beispiel'] . ' ' . $z['einheit'])) . '</td><td><select name="z[' . $i . '][ziel]" aria-label="Standardwert"><option value="">– nicht übernehmen –</option>';
                foreach (Messwerte::STANDARD as $key => [$name, $einheit]) $o .= '<option value="' . $key . '"' . ($z['ziel'] === $key ? ' selected' : '') . '>' . self::h($name . ($einheit !== '' ? ' (' . $einheit . ')' : '')) . '</option>';
                $o .= '</select>' . ($z['vorschlag'] || $z['genormt'] ? ' <small>' . ($z['genormt'] ? 'genormt' : 'Vorschlag') . '</small>' : '') . ($z['pruefen'] !== '' ? ' <small class="so-einheitfrage">' . self::h(Messwerte::name($z['pruefen'])) . '? Einheit prüfen</small>' : '') . '</td><td><input name="z[' . $i . '][faktor]" value="' . self::h(Messwerte::genau($z['faktor'])) . '" inputmode="decimal" size="5" maxlength="10" aria-label="Umrechnungsfaktor"></td></tr>';
            }
            $o .= '</tbody></table></div><p class="hinweis">„mal“ rechnet die Einheit um (z. B. cm → mm: 10). Vorschläge gelten erst nach dem Speichern. Mit „genormt“ gekennzeichnete Messungen der Echokardiographie tragen eine herstellerübergreifende Kennung und werden auch ohne Speichern übernommen; die Einheit rechnet Praxisherz dabei jedes Mal selbst um. Erst wenn Sie Ziel oder Faktor ändern, gilt Ihre Zuordnung fest. Fehlt die Einheit oder passt sie nicht, fragt der Befund nach. Schickt das Gerät den Wert immer so, ordnen Sie ihn hier mit dem richtigen Faktor zu.</p>';
        }
        $o .= '<p class="so-ed-fuss"><button class="primary" type="submit">Zuordnung speichern</button> <a class="button secondary mit-icon" href="' . self::h(Ansicht::u('/profil/' . $g['id'] . '.json')) . '">' . Ansicht::ico('export') . 'Profil als Datei</a> '
            . '<label class="button secondary mit-icon so-datei" data-ablage title="Datei wählen oder hierher ziehen">' . Ansicht::ico('import') . 'Profil einlesen<input type="file" accept=".json,application/json" data-profil="' . self::h(Ansicht::u('/profil/' . $g['id'])) . '" hidden></label></p></form>';
        return $o . '</section>';
    }

    // ---- Bilder, Ablage, Akte, Warteliste -------------------------------------------------------------------------------------------------------
    private static function bilder(\PraxisherzModul $k): string {
        $a = $k->verbindung('ablage');
        $ziel = Speicher::wert('ablage_ziel');
        $o = '<section class="card" id="bilder" data-symbol="bild"><h2>Bilder und Netzwerkordner</h2>' . self::form('bilder', 'bilder') . '<fieldset class="so-wahl"><legend>Clips vom Gerät speichern</legend>';
        foreach (self::CLIPS as $id => $t) $o .= '<label class="check"><input type="radio" name="clips" value="' . $id . '"' . (Speicher::wert('clips', 'video') === $id ? ' checked' : '') . '> ' . self::h($t) . '</label>';
        $o .= '</fieldset><p class="hinweis">Einzelne Bilder werden immer als JPEG gespeichert. Die Wahl gilt für neu empfangene Clips.</p>';
        if (!$a || !($a['ziele'] ?? [])) $o .= '<p class="error">Es ist noch kein Netzwerkspeicher für dieses Modul freigegeben (Einrichtung → Verbindungen → Netzwerkspeicher, dort „Sono“ ankreuzen). Bis dahin bleiben die Bilder nur auf dem Server.</p>';
        else {
            $o .= '<div class="so-felder"><label>Netzwerkordner für Bilder und Befunde<select name="ablage_ziel"><option value="">– nicht ablegen –</option>';
            foreach ($a['ziele'] as $z) $o .= '<option value="' . self::h((string)$z['id']) . '"' . ($ziel === (string)$z['id'] ? ' selected' : '') . '>' . self::h((string)$z['name']) . '</option>';
            $o .= '</select></label><label>Unterordner<input name="ablage_ordner" maxlength="80" value="' . self::h(Speicher::wert('ablage_ordner', 'Sono')) . '"></label></div>'
                . '<p class="hinweis">Darin entsteht je Patient ein Ordner mit der <strong>Patientennummer aus T2med</strong> und je Untersuchung ein Unterordner, z. B. <code>' . self::h(Uebertragung::unterordner(['nummer' => '4711', 'bilder_zeit' => time(), 'erstellt' => time(), 'art' => 'abdomen', 'nr' => 'PH00000123']))
                . '</code> mit <code>Bild-001.jpg</code>, <code>Clip-004.mp4</code> und <code>Befund.pdf</code>. Die Dateinamen enthalten keinen Patientennamen.</p>';
        }
        return $o . '<p class="so-ed-fuss"><button class="primary" type="submit">Speichern</button></p></form></section>';
    }

    /** Alle Fristen an einer Stelle: einstellbare im Formular, feste als Satz (Werte wie in lib/sonodienst.py und Auskunft). */
    private static function aufbewahrung(): string {
        $m = (int)Speicher::wert('behalten_monate', '0');
        return '<section class="card" id="aufbewahrung" data-symbol="archiv"><h2>Aufbewahrung</h2>' . self::form('aufbewahrung', 'aufbewahrung') . '<div class="so-felder"><label>Bilder auf dem Server behalten (Monate) ' . Ansicht::hilfe('0 = unbegrenzt. Sonst werden Bilder, die schon im Netzwerkordner liegen, nach dieser Zeit ausgelagert: Die großen Dateien liegen dann nur noch im Netzwerkordner, auf dem Server bleibt eine kleine Vorschau. Die Untersuchung bleibt sichtbar; für den Vergleich holt der Knopf „Bilder holen“ die Bilder in voller Größe zurück (nach einer Woche liegen sie wieder nur im Netzwerkordner). Bitte die Ordner im Netzwerkordner dafür nicht umbenennen oder verschieben.')
            . '<input name="behalten_monate" inputmode="numeric" maxlength="3" value="' . $m . '"></label>'
            . '<label>Auftrag bleibt auf der Warteliste (Stunden)<input name="warteliste_stunden" inputmode="numeric" maxlength="2" value="' . (int)Speicher::wert('warteliste_stunden', '16') . '"></label></div>'
            . ($m > 0 && Speicher::wert('ablage_ziel') === '' ? '<p class="error">Ohne Netzwerkordner bleiben alle Bilder auf dem Server (Einstellungen → Bilder und Netzwerkordner).</p>' : '')
            . '<p class="hinweis">0 Monate = unbegrenzt. Ausgelagert wird nur, was schon im Netzwerkordner liegt. Untersuchungen und Befunde löscht Sono nie von selbst. Fest eingestellt: von der Warteliste genommene Aufträge 1 Tag, zurückgeholte Bilder 7 Tage, nicht lesbare Dateien vom Gerät 30 Tage.</p>'
            . '<p class="so-ed-fuss"><button class="primary" type="submit">Speichern</button></p></form></section>';
    }

    private static function pdf(\PraxisherzModul $k): string {
        $text = ['a' => 'Logo links, Anschrift rechts, Bilder am Ende zu zweit', 'b' => 'Farbiger Kopf, Befund links, Bilder in einer Spalte rechts', 'c' => 'Logo mittig, Beurteilung, Diagnose und Procedere oben im Kasten, Bilder zu dritt'];
        $o = '<section class="card" id="pdf" data-symbol="pdf"><h2>Befund-PDF ' . Ansicht::hilfe('Das Aussehen gilt für alle Untersuchungsarten und für neu erzeugte Befunde. Schon übertragene Befunde bleiben, wie sie sind.') . '</h2>' . self::form('pdf', 'pdf') . '<fieldset class="so-wahl"><legend>Aussehen</legend>';
        foreach (Pdf::LAYOUTS as $id => $name) $o .= '<label class="check"><input type="radio" name="pdf_layout" value="' . $id . '"' . (Uebertragung::layout() === $id ? ' checked' : '') . '> <b>' . self::h($name) . '</b> – ' . self::h($text[$id]) . '</label>';
        $l = Uebertragung::layout();
        $o .= '</fieldset><div class="so-pdfbsp" data-so-pdfbsp="' . self::h(Ansicht::u('/beispiel/')) . '"><h3>Beispiel: <span data-so-pdfbsp-name>' . self::h(Pdf::LAYOUTS[$l]) . '</span> '
            . Ansicht::hilfe('So sieht ein Befund im gewählten Aussehen aus – mit erfundenen Angaben, aber mit Ihrem Briefkopf und Logo. Beim Wechsel der Auswahl wechselt das Beispiel; gespeichert wird erst mit „Speichern“.') . '</h3>'
            . '<iframe title="Beispiel-Befund" src="' . self::h(Ansicht::u('/beispiel/' . $l . '.pdf')) . '#toolbar=0&amp;view=FitH"></iframe>'
            . '<p class="lead"><a data-so-pdfbsp-link href="' . self::h(Ansicht::u('/beispiel/' . $l . '.pdf')) . '" target="_blank" rel="noopener">Beispiel in neuem Fenster öffnen</a></p></div>';
        return $o . '<p class="lead">' . (Uebertragung::logo($k) !== '' ? 'Das Praxislogo ist hinterlegt und steht im Kopf des Befunds.' : 'Noch kein Praxislogo hinterlegt – der Kopf zeigt nur Name und Anschrift.')
            . ' Das Logo pflegt ein Admin an einer Stelle für alle Module: <a href="/verwaltung/praxis#logo">Einrichtung → Praxisdaten → Praxislogo für Briefkopf</a>.</p><p class="so-ed-fuss"><button class="primary">Speichern</button></p></form></section>';
    }

    private static function akte(): string {
        $leistung = '<label>Kürzel der Zeile „Leistung“ ' . Ansicht::hilfe('Die Leistungsziffern gehen als eigene Freitextzeile mit diesem Kürzel an T2med (Vorgabe „Leistung“). Die Zeilenart muss es in T2med geben, sonst lehnt T2med die Übertragung ab. Ohne Kürzel stehen sie abgesetzt am Ende des Sono-Eintrags.') . '<input name="leistung_kuerzel" maxlength="12" pattern="[A-Za-z0-9ÄÖÜäöü]{0,12}" value="' . self::h(Speicher::wert('leistung_kuerzel', Bausteine::LEISTUNG_KUERZEL)) . '" placeholder="leer = im Sono-Eintrag"></label>';
        $o = '<section class="card" id="akte" data-symbol="herz"><h2>In die Akte ' . Ansicht::hilfe('Beim Übertragen entsteht in der Patientenakte ein Texteintrag mit diesem Kürzel und das PDF als Dokument. Das Kürzel muss es in T2med als Karteikartentyp geben (Vorgabe „s“ = Sono), sonst steht der Eintrag dort unter „Sonstige“. T2med nimmt Einträge nur an, solange die Akte aus T2med heraus geöffnet wurde (höchstens 4 Stunden).') . '</h2>' . self::form('akte', 'akte')
            . '<div class="so-felder"><label>Kürzel des Eintrags<input name="akte_kuerzel" maxlength="12" pattern="[A-Za-z0-9ÄÖÜäöü]{1,12}" value="' . self::h(Speicher::wert('akte_kuerzel', 's')) . '"></label>' . $leistung . '<label class="so-lang">Inhalt des Eintrags<select name="akte_umfang">';
        foreach (self::UMFANG as $id => $t) $o .= '<option value="' . $id . '"' . (Speicher::wert('akte_umfang', 'voll') === $id ? ' selected' : '') . '>' . self::h($t) . '</option>';
        $o .= '</select></label><label class="so-lang">Bilder in der Akte ' . Ansicht::hilfe('Die für das PDF gewählten Bilder stehen immer im Befund-PDF. Auf Wunsch kommen sie zusätzlich als eigene Datei in die Akte, eine Seite je Bild und so groß wie möglich. „Eigenes PDF“ nutzt den von T2med dokumentierten Weg. „TIFF-Datei“ ist bei T2med nicht dokumentiert: erst nutzen, wenn T2med es bestätigt hat, und zuerst an einem Testpatienten ausprobieren.') . '<select name="akte_bilder">';
        foreach (Uebertragung::BILDER as $id => $t) $o .= '<option value="' . $id . '"' . (Uebertragung::bilderArt() === $id ? ' selected' : '') . '>' . self::h($t . ($id === 'tiff' ? ' – nicht von T2med dokumentiert' : '')) . '</option>';
        $o .= '</select></label>'
            . '</div>' . sono_modul()->ohneAufrufZeile('Ist der Patient nicht (mehr) aus T2med geöffnet, z. B. bei einem neuen Befund zu übernommenen Bildern oder nach mehr als 4 Stunden, überträgt Sono den Befund trotzdem. Ohne Device Flow geht er per GDT, wenn GDT für Sono eingeschaltet ist.')
            . '<h3>Schnellstart aus T2med ' . Ansicht::hilfe('Neben „Sono“ gibt es in T2med (Einrichtung → T2med → Drittanbieter) drei Schnellstart-Knöpfe und „Archiv“. Ein Schnellstart setzt den geöffneten Patienten mit einem Klick auf die Warteliste des Geräts an diesem Arbeitsplatz. „Archiv“ zeigt die bisherigen Untersuchungen des Patienten.') . '</h3>' . \PraxisherzModul::quellen(array_keys(array_filter(\PraxisherzGdt::haken(sono_modul()))) ?: ['fhir'], 'Patient kommt') . '<div class="so-felder">';
        foreach ([1, 2, 3] as $n) {
            $o .= '<label>Schnellstart ' . $n . '<select name="schnell_' . $n . '">';
            foreach (Bausteine::ARTEN as $id => $t) $o .= '<option value="' . $id . '"' . (Start::schnellArt($n) === $id ? ' selected' : '') . '>' . self::h($t) . '</option>';
            $o .= '</select></label>';
        }
        return $o . '</div><p><button class="primary" type="submit">Speichern</button></p></form></section>';
    }

    /** Arbeitsplätze ohne Vorwahl (z. B. Anmeldung): dort wählt man bei jeder neuen Untersuchung das Gerät. */
    private static function wahlPlaetze(?array $platz): string {
        $liste = Geraete::wahlPlaetze();
        $o = '<div class="so-wahlplaetze"><h3>Arbeitsplätze ohne festes Gerät ' . Ansicht::hilfe('Für Plätze wie die Anmeldung, an denen Untersuchungen für verschiedene Geräte angelegt werden: Dort ist kein Gerät vorgewählt, und es muss bei jeder neuen Untersuchung gewählt werden. Einstellen geht nur an dem PC selbst.') . '</h3>';
        if ($liste) {
            $o .= '<ul class="so-zeilen">';
            foreach ($liste as $p) {
                $o .= '<li><span><strong>' . self::h($p['name'] !== '' ? $p['name'] : 'Arbeitsplatz') . '</strong><small>Gerät wird bei jeder Untersuchung gewählt</small></span><form method="post" action="' . self::h(Ansicht::u('/einstellungen')) . '#geraete" class="inline">' . Ansicht::csrfFeld()
                    . '<input type="hidden" name="aktion" value="platz-wahl-loesen"><input type="hidden" name="platz" value="' . self::h($p['id']) . '"><button class="ib rot" type="submit" title="Entfernen" aria-label="Entfernen" data-loeschen="Entfernen?">' . Ansicht::ico('loeschen') . '</button></form></li>';
            }
            $o .= '</ul>';
        }
        if ($platz === null) $o .= '<p class="hinweis">Dieser PC ist nicht als Arbeitsplatz erkannt (Mein Konto → Mein Arbeitsplatz). Bitte Praxisherz einmal über den Agent öffnen: Aufruf aus T2med oder „Praxisherz öffnen“ am Symbol in der Taskleiste.</p>';
        elseif (!Geraete::istWahlPlatz($platz)) {
            $o .= '<form method="post" action="' . self::h(Ansicht::u('/einstellungen')) . '#geraete" class="inline">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="platz-wahl">'
                . '<button class="secondary mit-icon" type="submit">' . Ansicht::ico('bildschirm') . 'An diesem Arbeitsplatz („' . self::h($platz['name']) . '“) das Gerät immer wählen lassen</button></form>';
        }
        return $o . '</div>';
    }

    private static function import(): string {
        $st = Import::stand();
        return '<section class="card" id="uebernahme" data-symbol="import"><h2>Bilder übernehmen ' . Ansicht::hilfe('Für Bilder aus einem früheren Programm, das sie je Patient in Ordnern abgelegt hat. Sie erscheinen danach als Voruntersuchungen beim Patienten. Die Dateien im alten Ordner bleiben unverändert.') . '</h2>' . \PraxisherzModul::quellen('datei')
            . '<p class="lead">Wählen Sie den Ordner, in dem die bisherigen Sonobilder liegen. Praxisherz liest JPEG, PNG, MP4 und DICOM (.dcm); GDT-Dateien liefern Name und Geburtsdatum.</p>'
            . '<p class="hinweis">Beispiel: Die Bilder liegen unter <code>SonoGDT\\35\\20261015\\35_20261015-172937_1.jpg</code> (Patientennummer, Datum, Uhrzeit, laufende Nummer). Dann den Ordner <code>SonoGDT</code> wählen. Bei solchen Dateinamen liest Praxisherz Nummer, Datum, Uhrzeit und Reihenfolge direkt aus dem Namen.</p>'
            . '<div id="so-import" data-ziel="' . self::h(Ansicht::u('/import')) . '" data-vorschau="' . self::h(Ansicht::u('/import/vorschau')) . '" data-teil="' . Import::TEIL . '"><div class="so-felder"><label class="so-lang">Welcher Ordner trägt die Patientennummer? <select id="so-ebene">'
            . '<option value="1">Der oberste Ordner im gewählten Ordner</option><option value="2">Die zweite Ebene</option><option value="3">Die dritte Ebene</option></select></label>'
            . '<label class="button secondary mit-icon so-datei">' . Ansicht::ico('ordner') . 'Ordner wählen<input type="file" id="so-ordner" webkitdirectory multiple hidden></label></div>'
            . '<div id="so-imp-vorschau" hidden></div><p id="so-imp-start" hidden><button type="button" class="primary mit-icon" id="so-imp-los">' . Ansicht::ico('import') . 'Jetzt übernehmen</button></p>'
            . '<progress id="so-imp-balken" max="100" value="0" hidden></progress><p class="hinweis" id="so-imp-stand" role="status"></p></div>'
            . '<p class="hinweis">Bisher übernommen: ' . $st['studien'] . ' Untersuchungen mit ' . $st['bilder'] . ' Bildern' . ($st['wartend'] ? ' · ' . $st['wartend'] . ' DICOM-Dateien werden noch gewandelt' : '') . '. Doppelte Dateien werden übersprungen; die Übernahme lässt sich beliebig oft wiederholen. Die Seite muss dabei geöffnet bleiben.</p></section>';
    }

    private static function zustand(): string {
        $d = Geraete::dienst();
        $zeile = static fn(string $t, bool $ok, string $gut, string $schlecht): string => '<li><span><strong>' . sono_h($t) . '</strong></span><span class="tag ' . ($ok ? 'ok' : 'err') . '">' . sono_h($ok ? $gut : $schlecht) . '</span></li>';
        $fehler = (int)Speicher::wert('empfang_fehler', '0');
        $aus = array_keys(array_filter(['die Warteliste' => !$d['warteliste'], 'der Bildempfang' => !$d['bilder']]));
        return '<section class="card" id="zustand" data-symbol="verlauf"><h2>Zustand</h2><ul class="so-zeilen">' . $zeile('Warteliste für die Geräte (Port ' . $d['ports']['warteliste'] . ')', $d['warteliste'], 'läuft', 'läuft nicht')
            . $zeile('Bildempfang (Port ' . $d['ports']['bilder'] . ')', $d['bilder'], 'läuft', 'läuft nicht') . '</ul>'
            . ($aus ? '<p class="error">Gerade ' . (count($aus) > 1 ? 'laufen ' : 'läuft ') . implode(' und ', $aus) . ' nicht. Bitte Sono neu starten: unter Einrichtung → Module → Sono auf „Mehr“, dann auf „Neu starten“.</p>' : '')
            . ($d['stau'] ? '<p class="error">Empfangene Bilder warten: Der Server kann gerade nicht speichern (Festplatte voll?). Es geht nichts verloren, Praxisherz versucht es von selbst weiter.</p>' : '')
            . ($fehler > time() - 7 * 86400 ? '<p class="error">Am ' . date('d.m.Y \u\m H:i', $fehler) . ' Uhr kam eine Datei an, die nicht gewandelt werden konnte (z. B. ein nicht unterstütztes Bildformat). Am Gerät als Bildformat „JPEG“ oder „unkomprimiert“ wählen. Die Datei bleibt 30 Tage im Datenordner des Moduls (fehler).</p>' : '')
            . '<p class="hinweis">Die Verbindung der Geräte ist nicht verschlüsselt und kennt keine Anmeldung (so arbeitet DICOM in der Praxis üblicherweise). Geschützt wird über die Firewall (nur das Netz der Geräte freigeben) und die Liste der eingetragenen Geräte.</p></section>';
    }

    public static function einstellungen(\PraxisherzModul $k, array $q, string $server): string {
        $thema = static fn(string $id, string $titel, string $symbol, string $teile): string => '<section class="einst-thema" id="' . $id . '" data-titel="' . $titel . '" data-symbol="' . $symbol . '">' . $teile . '</section>';
        return '<div data-einst>' . $thema('g-geraet', 'Sonogerät', 'geraet', self::geraete($k, $q, $server) . self::zustand() . self::messwerte($q)) . $thema('g-bilder', 'Bilder', 'bild', self::bilder($k) . self::import())
            . self::pdf($k) . self::tirads() . self::akte() . self::recall() . self::aufbewahrung() . '</div>';
    }

    // ---- EU-TIRADS -------------------------------------------------------------------------------------------------------
    private static function tirads(): string {
        $e = Tirads::einstellung();
        $zahl = static fn(string $name, int $wert, string $was): string => '<input name="' . $name . '" value="' . $wert . '" inputmode="numeric" maxlength="2" required aria-label="' . self::h($was) . '">';
        $o = '<section class="card" id="tirads" data-symbol="sono-schilddruese"><div class="so-kartenkopf"><h2>TIRADS-Rechner</h2><span class="tag' . ($e['an'] ? ' ok' : '') . '">' . ($e['an'] ? 'Eingeschaltet' : 'Aus') . '</span></div>'
            . '<p class="hinweis">Errechnet bei Schilddrüsenknoten aus Ihren Angaben die EU-TIRADS-Stufe und schlägt Kontrolle oder Überweisung vor. Beides kommt erst mit Ihrem Klick auf „Übernehmen“ in den Befund. Ausgeschaltet bleiben Maße, Volumen und Vergleich; die Stufe wählen Sie dann von Hand.</p>'
            . '<p class="so-pruefen">' . Ansicht::ico('warnung') . '<span><strong>Nur zum Testen.</strong> ' . self::h(Tirads::TEST) . '</span></p>'
            . '<form method="post" action="' . self::h(Ansicht::u('/einstellungen')) . '" class="stack">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="tirads">'
            . ($e['test'] ? '<p class="hinweis">Zugestimmt für die Praxis: ' . self::h($e['test']['wer']) . ' am ' . date('d.m.Y', $e['test']['zeit']) . '.</p>'
                : '<label class="check"><input type="checkbox" name="test" value="1"> Ich habe das gelesen und stimme für die Praxis zu: kein geprüftes Medizinprodukt, nur zu Testzwecken (einmal nötig, mit Name und Tag vermerkt)</label>')
            . '<label class="check"><input type="checkbox" name="an" value="1"' . ($e['an'] ? ' checked' : '') . '> TIRADS-Rechner einschalten</label>'
            . '<h3>Größen und Abstände ' . ($e['eigen'] ? '<span class="tag warn">Werte der Praxis</span>' : '<span class="tag">Vorgabe</span>') . '</h3><div class="so-tirads-werte">';
        foreach (Tirads::VORGABE as $n => $vorgabe) {
            $w = $e['werte'][$n];
            $titel = Tirads::NAMEN[$n];
            $o .= '<div><span>' . self::h($titel) . '</span><span>';
            if (is_int($vorgabe)) $o .= $zahl($n, $w, $titel . ' (mm)') . ' mm';
            else $o .= $zahl($n . '[0]', $w[0], $titel . ', von') . ' bis ' . $zahl($n . '[1]', $w[1], $titel . ', bis') . ' <select name="' . $n . '[2]" aria-label="' . self::h($titel) . ', Einheit"><option value="J"' . ($w[2] === 'J' ? ' selected' : '') . '>Jahre</option><option value="M"' . ($w[2] === 'M' ? ' selected' : '') . '>Monate</option></select>';
            $o .= '</span><small>Vorgabe ' . (is_int($vorgabe) ? $vorgabe . ' mm' : self::h(Tirads::abstand($vorgabe))) . '</small></div>';
        }
        return $o . '</div><p class="hinweis">Quelle der Vorgabe: EU-TIRADS 2017 und Leitlinie der European Thyroid Association 2023 (ETA). Die Werte sind vor dem Einschalten fachlich zu prüfen; die Entscheidung über Kontrolle, Überweisung oder Punktion liegt immer bei der Ärztin oder dem Arzt. '
            . 'Mit eigenen Werten steht am Ergebnis „Werte der Praxis“ statt der Leitlinie.</p>'
            . '<label class="check"><input type="checkbox" name="geprueft" value="1"> Regeln und Werte sind fachlich geprüft (nötig beim Einschalten und nach jeder Änderung der Werte)</label>'
            . ($e['frei'] ? '<p class="hinweis">Zuletzt fachlich geprüft: ' . self::h($e['frei']['wer']) . ' am ' . date('d.m.Y', $e['frei']['zeit']) . '.</p>' : '')
            . '<p class="so-ed-fuss"><button class="primary" type="submit">Speichern</button>' . ($e['eigen'] ? ' <button class="secondary" type="submit" name="zuruecksetzen" value="1" formnovalidate>Auf Vorgabe zurücksetzen</button>' : '') . '</p></form></section>';
    }

    // ---- Recall ----------------------------------------------------------------------------------------------------------
    /** Vereinbarte Kontrollen von selbst für den Recall vormerken (Wunsch des Nutzers 23.12.2026: abstellbar). Eigene Aktion, ändert nur dieses Feld. */
    private static function recall(): string {
        $an = Recall::an();
        return '<details class="fold" id="recall" data-symbol="glocke"><summary><h2>Kontrolle vormerken</h2><span class="tag' . ($an ? ' ok">Eingeschaltet' : '">Aus') . '</span></summary><div class="fold-body">'
            . '<p>Steht im Procedere eine Kontrolle mit Abstand, z. B. „Kontrolle Sono Schilddrüse in 6 Monaten“, steht darunter eine Zeile für den Recall mit Termin und Haken. Beim Abschluss kommt die Kontrolle auf die Liste unter Praxis → Recall; verschickt wird dort erst nach einem Klick und nur mit Einwilligung des Patienten.</p>'
            . self::form('recall', 'recall') . '<label class="check"><input type="checkbox" name="recall" value="1"' . ($an ? ' checked' : '') . '> Kontrollen automatisch vormerken</label>'
            . '<p class="hinweis">Ausgeschaltet ist der Haken leer; ein Klick darauf genügt, um eine einzelne Kontrolle vorzumerken. In der Nachricht steht z. B. „Ultraschallkontrolle Schilddrüse“.</p>'
            . '<p class="so-ed-fuss"><button class="primary" type="submit">Speichern</button></p></form></div></details>';
    }

    // ---- Bausteine -------------------------------------------------------------------------------------------------------
    /** Bausteine einer Untersuchungsart (Entwurf C): links die Gliederung (baut sono.js), rechts der gewählte Teil; ohne Skript stehen alle Teile untereinander. */
    public static function bausteine(string $art): string {
        $v = Bausteine::vorlage($art);
        $o = '<nav class="unter-reiter" aria-label="Untersuchungsart">';
        foreach (Bausteine::ARTEN as $id => $name) $o .= '<a href="' . self::h(Ansicht::u('/bausteine', ['art' => $id])) . '"' . ($id === $art ? ' aria-current="page"' : '') . '>' . self::h($name) . '</a>';
        $schreibweise = 'Je Zeile ein Baustein. + davor: gehört zum Normalbefund und ist vorgewählt. ! davor: auffällig, erscheint in der Beurteilung. Ohne Zeichen: neutral. '
            . 'Diagnose: hinter dem Text mit senkrechten Strichen ICD-Code, Klartext, dauer oder akut und – wenn gewünscht – die Seite R, L oder B anhängen, z. B. „!Harnstau | N13.3 | Harnstauungsniere | akut | R“.';
        $o .= '</nav><section class="card" id="so-bausteine"><div class="so-kartenkopf"><h2>' . self::h(Bausteine::ARTEN[$art]) . ' ' . Ansicht::hilfe('„Normal“ gehört zum Normalbefund und ist beim Befunden vorgewählt, „Auffällig“ erscheint in der Beurteilung. '
            . 'Eine Diagnose (ICD-Code) geht als gesichert an T2med; eine Dauerdiagnose je Patient nur beim ersten Mal. Seite: R = rechts, L = links, B = beidseits. Die mitgelieferten Codes sind Vorschläge – bitte prüfen. Schon geschriebene Befunde ändern sich nicht.')
            . '</h2><small>' . ($v['eigen'] ? 'Eigene Fassung' : 'Mitgelieferte Fassung') . '</small></div>'
            . '<form method="post" action="' . self::h(Ansicht::u('/bausteine', ['art' => $art])) . '" class="stack" data-so-bsed="' . $art . '">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="bausteine"><input type="hidden" name="art" value="' . $art . '">'
            . '<div class="so-ed"><nav class="so-ed-gl" data-so-gl aria-label="Gliederung" hidden></nav><div class="so-ed-inhalt">';
        $i = 0;
        $o .= '<div data-so-organe>';
        foreach (array_merge($v['organe'], [['id' => '', 'name' => '', 'bausteine' => []], ['id' => '', 'name' => '', 'bausteine' => []]]) as $org) {
            $o .= '<div class="so-bs" data-so-organ><input type="hidden" name="organ[' . $i . '][id]" value="' . self::h($org['id']) . '"><label>' . ($org['name'] === '' ? 'Neuer Abschnitt' : 'Abschnitt') . '<input name="organ[' . $i . '][name]" maxlength="60" value="' . self::h($org['name']) . '"' . ($org['name'] === '' ? ' placeholder="z. B. Schilddrüse (leer lassen = keiner)"' : '') . '></label>'
                . '<label class="so-bs-nur">Gilt für<select name="organ[' . $i . '][nur]">' . implode('', array_map(static fn($w, $t) => '<option value="' . $w . '"' . ($w === ($org['nur'] ?? '') ? ' selected' : '') . '>' . self::h($t) . '</option>', array_keys(Bausteine::NUR), Bausteine::NUR)) . '</select></label>'
                . '<textarea name="organ[' . $i . '][text]" rows="' . max(4, min(14, count($org['bausteine']) + 1)) . '" aria-label="Bausteine" spellcheck="true">' . self::h(Bausteine::alsText($org)) . '</textarea>'
                . '<p class="hinweis so-bs-schreib">' . self::h($schreibweise) . '</p></div>';
            $i++;
        }
        $o .= '</div><div class="so-ed-teil" data-so-teil="Überschrift und Beurteilung"><label>Überschrift des Befunds<input name="titel" required maxlength="80" value="' . self::h($v['titel']) . '"></label>'
            . '<label>Beurteilung, wenn nichts Auffälliges gewählt ist<textarea name="normal" rows="2" maxlength="400">' . self::h($v['normal']) . '</textarea></label></div>'
            . '<div class="so-ed-teil" data-so-teil="Indikation-Vorschläge"><label>Vorschläge für die Indikation (je Zeile einer)<textarea name="indikation" rows="6" maxlength="2400">' . self::h(implode("\n", $v['indikation'])) . '</textarea></label></div>'
            . '<div class="so-ed-teil" data-so-teil="Procedere-Vorschläge"><label>Vorschläge für das Procedere (je Zeile einer)<textarea name="procedere" rows="6" maxlength="2400">' . self::h(implode("\n", $v['procedere'])) . '</textarea></label><p class="hinweis">Kontrollen mit Abstand („Kontrolle … in 6 Monaten“) stehen im Befund als Blasen zum Umschalten, die übrigen Vorschläge daneben.</p></div>'
            . '<div class="so-ed-teil" data-so-teil="Leistungsziffern"><div class="so-felder"><label>Leistungsziffern Kasse (Vorbelegung)<textarea name="leistung_kasse" rows="2" maxlength="' . Bausteine::LEISTUNG_MAX . '">' . self::h($v['leistung']['kasse']) . '</textarea></label>'
            . '<label>Leistungsziffern Privat (Vorbelegung)<textarea name="leistung_privat" rows="2" maxlength="' . Bausteine::LEISTUNG_MAX . '">' . self::h($v['leistung']['privat']) . '</textarea></label></div>'
            . '<p class="hinweis">Im Befund wählt man Kasse oder Privat, die Ziffern stehen dann dort und lassen sich ändern. Mit <code>{seite}</code> im Text erscheint zusätzlich die Wahl rechts/links (eingesetzt wird „re“ bzw. „li“). Bitte die Ziffern selbst prüfen.</p>' . Weiter::auswahl($v['selbst']) . '</div>'
            . '<div class="so-ed-teil" data-so-teil="Messwerte"><fieldset class="so-wahl"><legend>Messwerte in diesem Befund</legend><div class="so-haken">';
        foreach (Messwerte::STANDARD as $key => [$name, $einheit]) $o .= '<label class="check"><input type="checkbox" name="werte[]" value="' . $key . '"' . (in_array($key, $v['werte'], true) ? ' checked' : '') . '> ' . self::h($name) . '</label>';
        $o .= '</div></fieldset></div></div></div><p class="so-ed-fuss"><button class="primary" type="submit">Speichern</button> <span class="hinweis so-ed-ohne">Einen Abschnitt entfernen: seinen Namen leeren.</span><span class="hinweis" data-so-ungespeichert hidden>Noch nicht gespeichert.</span></p></form>';
        if ($v['eigen']) {
            $o .= '<form method="post" action="' . self::h(Ansicht::u('/bausteine', ['art' => $art])) . '" class="inline">' . Ansicht::csrfFeld() . '<input type="hidden" name="aktion" value="bausteine-zurueck"><input type="hidden" name="art" value="' . $art . '">'
                . '<button class="secondary" type="submit" data-frage="Eigene Fassung verwerfen und die mitgelieferte nehmen?">Zurück zur mitgelieferten Fassung</button></form>';
        }
        return $o . '</section>';
    }
}
