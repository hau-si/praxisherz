<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Einstellungen → Postfächer abrufen: Zustand der Postfächer und was mit ihren Nachrichten geschieht. Die Zugänge (Server, Passwort) stehen seit
 * 21.12.2026 in der Basis unter Einrichtung → Verbindungen; hier führen Links genau dorthin (Post::basisLink).
 */
final class PostAnsicht {
    public const MELDUNGEN = ['post-ok' => 'Gespeichert.', 'post-teil' => 'Als erledigt vermerkt. Die Nachrichten bleiben im Postfach (sie werden nie gelöscht).',
        'filter-an' => 'KIM-Filter gespeichert. Tragen Sie jetzt in T2med die Angaben unter „Das tragen Sie in T2med ein“ ein, falls noch nicht geschehen.', 'filter-aus' => 'KIM-Filter ausgeschaltet. T2med bekommt KIM-Nachrichten nur noch, wenn dort wieder die Adresse des Clientmoduls steht.',
        'filter-raeumt' => 'Gespeichert. Praxisherz löscht jetzt, was es schon übernommen hat. Stellen Sie in T2med erst etwas um, wenn der Hinweis beim KIM-Filter weg ist.',
        'filter-rechner' => 'Rechner zugelassen. Rufen Sie KIM in T2med noch einmal ab.', 'filter-geben' => 'Freigegeben. T2med bekommt sie beim nächsten Abruf; in den Posteingang kommen sie nicht mehr.', 'filter-nichts' => 'Es war nichts mehr freizugeben.'];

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
        $gruende = Post::ansehen()[$p['id']] ?? [];
        // KIM-Filter: Was Praxisherz nicht lesen kann, sieht auch T2med nicht, bis es jemand freigibt
        $haengt = $p['art'] === 'kim' ? KimFilter::haengt($p['id']) : 0;
        if ($haengt > 0) {
            $rest = ($gruende['warten'] ?? 0) + ($gruende['defekt'] ?? 0) - $haengt;       // abrufbar, aber kaputt: wie bisher mit „Erledigt“
            unset($gruende['warten'], $gruende['defekt']);
            if ($rest > 0) $gruende['defekt'] = $rest;
            $stand .= ($stand !== '' ? '<br>' : '') . '<span class="dk-post-fehler">' . ($haengt === 1 ? '1 Nachricht kann Praxisherz nicht entschlüsseln oder lesen' : $haengt . ' Nachrichten kann Praxisherz nicht entschlüsseln oder lesen') . '</span>. Der KIM-Filter hält sie zurück, T2med sieht sie nicht. '
                . Ansicht::form('post-filter-geben', 0, '<input type="hidden" name="post" value="' . $p['id'] . '"><input type="hidden" name="zahl" value="' . $haengt . '"><button class="link" type="submit" data-frage="An T2med geben? Praxisherz übernimmt sie dann nicht mehr.">An T2med geben</button>', 'inline');
        }
        $teil = Post::ansehenText($gruende);
        if ($teil) $stand .= ($stand !== '' ? '<br>' : '') . '<span class="dk-post-fehler">' . dk_h(implode('; ', $teil)) . '</span>. Bitte im Postfach' . ($p['art'] === 'kim' && empty($gruende['virus']) ? ' oder in T2med' : '') . ' von Hand ansehen; gelöscht wird davon nichts. '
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
                ? 'KIM kennt keine Markierung „abgerufen“ – nur Löschen verhindert, dass T2med denselben Befund noch einmal holt. Gelöscht werden nur Arztbriefe und KIM-Mails, die vollständig im Posteingang oder als Anliegen im Telefon liegen, mit KIM-Filter erst nach ' . KimFilter::BEHALTEN . ' Tagen; so lange sieht T2med sie nicht. Jeder Anhang kommt mit, auch Word, TIFF und XML. Ist einer zu groß, mit Schadsoftware befallen oder nicht zu öffnen oder ist die Signatur nicht gültig, bleibt die Nachricht im Postfach. '
                    . 'Rückmeldungen (eAU, eEB, Abrechnung), DMP, Labordaten und alles mit anderer Dienstkennung bleiben unberührt für T2med liegen.'
                : 'Nur einschalten, wenn das Postfach allein für Praxisherz da ist. Gelöscht werden nur Nachrichten, die vollständig übernommen wurden; mit weiteren Anhängen (zum Beispiel Word) bleiben sie im Postfach.');
        if ($kim) $f .= Ansicht::haken('kimtext', 'Textnachrichten als Anliegen ins Telefon', !empty($p['kimtext']),
            'Eine KIM-Mail ohne Anhang erscheint mit ihrem Text bei den Anliegen im Modul Telefon und lässt sich dort per KIM beantworten. Ohne Haken bleibt sie im KIM-Postfach. Hängt eine Datei an, steht der Text am Dokument.')
            . (empty($p['kimtext']) || KimAustausch::bereit() ? '' : '<p class="dk-klein">Gerade bleiben Textnachrichten im KIM-Postfach: Das Modul Telefon fehlt oder nimmt noch keine an.</p>');
        else $f .= Ansicht::haken('anliegen', 'Nachrichten als Anliegen ins Telefon geben (E-Mails von Patienten)', !empty($p['anliegen']),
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

    /** Wann T2med da war und was es bekam, je Postfach eine Zeile; dazu, was jetzt zu tun ist. */
    private static function filterStand(array $e, array $s, array $kim): string {
        $o = '';
        if (KimFilter::fehltSeit() > 0) $o .= '<p class="error" role="alert">Der KIM-Filter läuft nicht. T2med bekommt gerade keine KIM-Nachrichten; sie bleiben beim Anbieter liegen.</p>';
        if (!$kim) $o .= '<p class="error" role="alert">Praxisherz ruft gerade kein KIM-Postfach ab. Solange bekommt T2med über den KIM-Filter keine Nachrichten.</p>';
        foreach ($kim as $p) {
            $z = $s['zuletzt'][$p['id']] ?? null;
            $t = KimFilter::zuletzt($p['id']);
            $o .= '<p>' . (count($kim) > 1 ? '<strong>' . dk_h($p['adresse']) . ':</strong> ' : '')
                . ($z !== null && !$z['ok'] ? 'T2med war zuletzt ' . dk_h(Ansicht::zeit($z['zeit'])) . ' da: <span class="kf-fehler">' . dk_h($z['meldung'] !== '' ? $z['meldung'] : 'Der Abruf ist gescheitert.') . '</span> '
                        . ($t > 0 ? 'Zuletzt gelungen: ' . dk_h(Ansicht::zeit($t)) . '.' : 'Gelungen ist noch kein Abruf.')
                    : ($t === 0 ? 'T2med war noch nie hier.' : 'T2med war zuletzt ' . dk_h(Ansicht::zeit($t)) . ' da'
                        . ($z === null ? '.' : ': ' . $z['gezeigt'] . ' durchgereicht, ' . $z['verborgen'] . ($z['probe'] ? ' wären zurückgehalten worden.' : ' zurückgehalten.')))) . '</p>';
        }
        // T2med kam an, aber vor der Anmeldung war Schluss: sonst stünde hier nur „noch nie hier“
        if ($h = $s['handschlag']) $o .= '<div class="kf-warn"><strong>T2med hat ' . dk_h(Ansicht::zeit($h['zeit'])) . ' eine Verbindung begonnen, aber nicht zu Ende gebracht.</strong> ' . dk_h(match ($h['grund']) {
            'zertifikat' => 'T2med lehnt das Zertifikat von Praxisherz ab. Meist hat es sich noch den Fingerprint des Clientmoduls gemerkt: In T2med unter „KIM-Schnittstelle konfigurieren“ die Verbindung löschen und mit den neuen Werten neu eintragen, dann den Fingerprint mit dem Wert unten vergleichen.',
            'ohne_tls' => 'T2med sprach unverschlüsselt oder mit STARTTLS. Schalten Sie in T2med bei POP3 „TLS“ (SSL/TLS) ein.',
            'version' => 'T2med und Praxisherz fanden keine gemeinsame Verschlüsselung. Praxisherz verlangt mindestens TLS 1.2.',
            default => 'T2med legte ohne Begründung auf. Firewall und IP-Adresse stimmen also. Häufig hat sich T2med noch den Fingerprint des Clientmoduls gemerkt: In T2med unter „KIM-Schnittstelle konfigurieren“ die Verbindung löschen und mit den neuen Werten neu eintragen.',
        }) . '</div>';
        if ($n = $s['dienst']) $o .= '<p>Zuletzt als Nachricht für T2med erkannt (' . dk_h(Ansicht::zeit($n['zeit'])) . '): ' . ($n['name'] !== '' ? 'KIM-Dienstkennung <code>' . dk_h($n['name']) . '</code>' : 'eine Meldung ohne KIM-Dienstkennung') . '.</p>';
        if ($s['smtp'] > 0) $o .= '<p>Gesendet hat T2med über Praxisherz zuletzt ' . dk_h(Ansicht::zeit($s['smtp'])) . '.</p>';
        $ab = $s['abgewiesen'];
        if ($ab && !in_array($ab['adresse'], $e['quellen'], true)) $o .= '<p>Abgewiesen ' . dk_h(Ansicht::zeit($ab['zeit'])) . ': Rechner <code>' . dk_h($ab['adresse']) . '</code>. T2med meldet dann „keine Verbindung“. Lassen Sie ihn nur zu, wenn es ein T2med-Rechner ist.</p>'
            . Ansicht::form('post-filter-rechner', 0, '<input type="hidden" name="adresse" value="' . dk_h($ab['adresse']) . '"><button class="button secondary" type="submit">Diesen Rechner zulassen</button>');
        elseif (!$e['quellen']) $o .= '<p>Noch kein Rechner zugelassen. Tragen Sie unten die IP-Adresse des T2med-Rechners ein, oder rufen Sie KIM dort einmal ab: Dann erscheint sie hier.</p>';
        if ($s['unbekanntes_konto'] > 0) $o .= '<p><span class="kf-fehler">T2med ruft ein KIM-Postfach ab, das Praxisherz nicht kennt</span> (zuletzt ' . dk_h(Ansicht::zeit($s['unbekanntes_konto'])) . '). Es läuft ungefiltert durch. Prüfen Sie, ob die KIM-Adresse in T2med und unter Einrichtung → Verbindungen gleich geschrieben ist.</p>';
        $f = KimFilter::frist();
        if ($f['zahl'] > 0) $o .= '<p>' . ($f['zahl'] === 1 ? '1 Nachricht ging' : $f['zahl'] . ' Nachrichten gingen') . ' an T2med, weil Praxisherz sie nicht innerhalb von zwei Stunden übernommen hat (zuletzt ' . dk_h(Ansicht::zeit($f['zeit'])) . ').</p>';
        return $o;
    }

    /** Steht bei den T2med-Rechnern die Adresse des Clientmoduls? Richtig ist das nur, wenn beides auf einem Rechner läuft. */
    private static function filterVerwechselt(array $e, array $kim): string {
        $gleich = array_intersect($e['quellen'], array_map(static fn(array $p): string => (string)$p['host'], $kim));
        return !$gleich ? '' : '<p class="kf-warn"><code>' . dk_h(reset($gleich)) . '</code> ist die Adresse des Clientmoduls. Das stimmt nur, wenn T2med auf demselben Rechner läuft. Sonst gehört hier die Adresse des T2med-Servers hin.</p>';
    }

    /** Was in T2med einzutragen ist, neben dem bisherigen Wert, und ob die Firewall T2med durchlässt. */
    private static function filterWerte(array $e, array $s, array $kim): string {
        $server = (string)($_SERVER['SERVER_ADDR'] ?? '');
        if (str_starts_with($server, '::ffff:')) $server = substr($server, 7);
        $server = $server === '' || $server === '::1' || str_starts_with($server, '127.') ? 'IP-Adresse des Praxisherz-Servers' : '<code>' . dk_h($server) . '</code>';
        // POP3 endet hier (eigenes Zertifikat), der Versand läuft nur durch: Dort gilt, was das Clientmodul verlangt
        $eins = count($kim) === 1 ? $kim[0] : null;
        $alt = static fn(mixed $w): string => (string)$w !== '' && (string)$w !== '0' ? '<code>' . dk_h((string)$w) . '</code>' : '–';
        $host = $alt($eins['host'] ?? '');
        $gleich = '<span class="muted">wie bisher</span>';
        $zeilen = [['POP3-IP-Adresse', $host, $server], ['POP3-Port', $alt($eins['port'] ?? ''), '<code>' . KimFilter::PORT . '</code>'], ['TLS (POP3)', '–', 'an'],
            ['SMTP-IP-Adresse', $host, $server], ['SMTP-Port', $alt($eins['smtp_port'] ?? ''), '<code>' . KimFilter::PORT_SMTP . '</code>'], ['TLS (SMTP)', '–', ($eins['sicher'] ?? '') === 'tls' ? 'an' : $gleich],
            ['Benutzer, Passwort', '–', $gleich]];
        $o = '';
        foreach ($zeilen as [$was, $bisher, $neu]) $o .= '<tr' . ($neu === $gleich ? '' : ' class="neu"') . '><th scope="row">' . dk_h($was) . '</th><td>' . $bisher . '</td><td>' . $neu . '</td></tr>';
        $fw = '';
        foreach ([KimFilter::PORT, KimFilter::PORT_SMTP] as $port) {
            $netz = '';
            $lage = \PraxisherzModul::firewallPort($port);
            if ($lage === 'offen') foreach ($e['quellen'] as $ip) if (\PraxisherzModul::firewallPort($port, $ip) === 'netz') { $lage = 'netz'; $netz = $ip; break; }
            [$marke, $satz] = match ($lage) {
                'offen' => ['ok">frei', 'T2med kommt durch.'],
                'aus' => ['warn">Firewall aus', 'Der Port ist nicht gesperrt. Einschalten empfohlen:'],
                'zu' => ['err">gesperrt', 'T2med kommt nicht durch. Haken bei Dokumente mit Port ' . $port . ' setzen, „Firewall laden“, dann bestätigen:'],
                'netz' => ['err">gesperrt', 'Der Rechner ' . $netz . ' liegt in keinem freigegebenen Netz. Netz dort freigeben:'],
                default => ['warn">unbekannt', 'Bitte selbst nachsehen:'],
            };
            $fw .= '<p class="kf-fw" data-fw="' . $lage . '"><strong>Firewall, Port ' . $port . ':</strong> <span class="tag ' . $marke . '</span> ' . dk_h($satz)
                . ($lage === 'offen' ? '' : ' <a href="/verwaltung/sicherheit?bereich=firewall">Einrichtung → Sicherheit → Firewall</a>') . '</p>';
        }
        return '<h4>Das tragen Sie in T2med ein</h4><p>In T2med „KIM-Schnittstelle konfigurieren“ öffnen, die Verbindung <strong>löschen und neu eintragen</strong>. Nur dann liest T2med den neuen Fingerprint. Vorher alle bisherigen Werte notieren, auch Benutzername und Passwort.</p>' . ($e['an'] ? '' : '<p>Erst eintragen, wenn der KIM-Filter eingeschaltet und gespeichert ist.</p>') . $fw
            . '<div class="tabelle-rahmen"><table class="kf-werte"><thead><tr><th scope="col">In T2med</th><th scope="col">Bisher</th><th scope="col">Neu</th></tr></thead><tbody>' . $o . '</tbody></table></div>'
            . ($e['an'] ? '<p class="muted">Zertifikat (Fingerprint in T2med): ' . ($s['abdruck'] !== '' ? 'SHA-256 <code>' . implode(':', str_split(strtoupper($s['abdruck']), 2)) . '</code>' . (($kurz = (string)@openssl_x509_fingerprint(KimFilter::zertifikat(), 'sha1')) !== '' ? ', kurz (SHA-1) <code>' . implode(':', str_split(strtoupper($kurz), 2)) . '</code>' : '') . '. <a href="' . dk_h(Ansicht::u('/einstellungen/kim-filter.crt')) . '" download>Zertifikat herunterladen</a>'
                : 'Der Prüfwert erscheint hier, sobald der KIM-Filter läuft. Laden Sie die Seite nach einer Minute neu.') . '</p>' : '');
    }

    /** „KIM-Filter für T2med“ für Einrichtung → Verbindungen → KIM; die Basis holt den Abschnitt (core.js). Ohne KIM-Postfach nur, solange er eingeschaltet ist. */
    public static function filter(string $meldung = ''): string {
        $alle = Post::alle();
        $e = KimFilter::laden();
        $kim = array_values(array_filter($alle, static fn(array $p): bool => $p['art'] === 'kim'));
        $raeumt = KimFilter::raeumt() ? KimFilter::rest() : 0;
        if (!$kim && !$e['an']) return '';
        $s = KimFilter::stand();
        $an = array_values(array_filter($kim, static fn(array $p): bool => (bool)$p['an']));
        $marke = !$e['an'] ? '<span class="tag">aus</span>' : (KimFilter::fehltSeit() > 0 || !$an ? '<span class="tag err">Fehler</span>' : ($e['modus'] === 'durchreichen' ? '<span class="tag warn">Test</span>' : '<span class="tag ok">an</span>'));
        if ($raeumt > 0) $marke = '<span class="tag warn">löscht noch</span>';
        $stufen = '';
        foreach (KimFilter::STUFEN as $id => $text) $stufen .= '<label class="check"><input type="radio" name="modus" value="' . $id . '"' . ($e['modus'] === $id ? ' checked' : '') . '> ' . dk_h($text) . '</label>';
        $haken = static fn(string $n, string $text, bool $ja): string => '<label class="check"><input type="checkbox" name="' . $n . '" value="1"' . ($ja ? ' checked' : '') . '> ' . dk_h($text) . '</label>';
        $form = Ansicht::einstForm('post-filter', '<input type="hidden" name="marke" value="' . KimFilter::marke() . '">'
            . $haken('an', 'KIM-Filter einschalten', $e['an'])
            . '<fieldset class="kf-stufen"><legend>Was geschieht mit den Nachrichten?</legend>' . $stufen . '</fieldset>'
            . Ansicht::feld('IP-Adresse der T2med-Rechner', 'quellen', implode(', ', $e['quellen']), 'maxlength="600" spellcheck="false" autocomplete="off" placeholder="z. B. 192.0.2.20, mehrere mit Komma"')
            . '<p class="muted">Der Rechner, auf dem T2med KIM abruft, meist der T2med-Server. Nicht das Clientmodul. Unbekannt? Dann leer lassen: Nach dem ersten Versuch von T2med erscheint die Adresse hier.</p>'
            . self::filterVerwechselt($e, $kim)
            . ($an && !KimFilter::sendet() ? '<p class="kf-warn"><strong>' . ($e['an'] ? 'T2med kann so nicht senden.' : 'Es fehlt noch der SMTP-Port.') . '</strong> ' . dk_h(KimFilter::OHNE_SENDEN) . '</p>'
                : '<p class="muted">T2med holt und sendet KIM dann beides über Praxisherz. Stellen Sie in T2med immer beides zusammen um.</p>')
            . '<button>KIM-Filter speichern</button>');
        $vorher = '<h4>' . ($e['an'] ? 'Gut zu wissen' : 'Vor dem Einschalten lesen') . '</h4><ul>'
            . '<li>Der KIM-Filter ist erst in einer Praxis mit echtem Clientmodul erprobt. Lassen Sie ihn zuerst einige Tage auf „Nur durchreichen zum Testen“.</li>'
            . '<li>Ist der Praxisherz-Server aus, bekommt T2med keine KIM-Nachrichten. Sie bleiben beim Anbieter liegen, nichts geht verloren.</li>'
            . '<li>Zurückgehaltene Arztbriefe stehen nicht in T2med, bis jemand sie aus Praxisherz in die Akte legt. T2med setzt die Ziffer für den Empfang (GOP 86901) dann womöglich nicht von selbst. Klären Sie das vorher.</li>'
            . '<li>Im Alltag müssen Sie nichts an T2med weitergeben. Übernommenes bleibt ' . KimFilter::BEHALTEN . ' Tage im KIM-Postfach, T2med sieht es nicht; danach löscht Praxisherz es dort.</li>'
            . '<li>Zurück geht es so: zuerst den KIM-Filter hier ausschalten und einige Minuten warten, bis Praxisherz das Übernommene im KIM-Postfach gelöscht hat. Erst dann in T2med die Verbindung löschen und mit den alten Werten neu eintragen, sonst kommen Arztbriefe der letzten ' . KimFilter::BEHALTEN . ' Tage doppelt an. Ebenso, bevor Sie das KIM-Postfach in Praxisherz ausschalten, entfernen oder seine Adresse ändern.</li></ul>';
        $warten = $raeumt === 0 ? '' : '<p class="error" role="alert">' . ($raeumt === 1 ? 'Eine Nachricht, die Praxisherz übernommen hat, liegt' : $raeumt . ' Nachrichten, die Praxisherz übernommen hat, liegen') . ' noch im KIM-Postfach und '
            . ($raeumt === 1 ? 'wird' : 'werden') . ' beim nächsten Abruf gelöscht. Stellen Sie T2med erst um, wenn dieser Hinweis weg ist, sonst kommt Übernommenes dort doppelt an.'
            . (array_filter($kim, static fn(array $p): bool => !$p['an'] && KimFilter::rest($p['id']) > 0) ? ' Dafür muss das KIM-Postfach eingeschaltet sein (Einrichtung → Verbindungen → KIM).' : '') . '</p>';
        return '<details class="fold" id="kim-filter"' . ($e['an'] || $raeumt > 0 || $meldung !== '' ? ' open' : '') . '><summary><h3>KIM-Filter für T2med ' . $marke . '</h3></summary>' . $meldung . '<div class="kf">'
            . '<p>T2med ruft KIM dann über Praxisherz ab. Arztbriefe, die Praxisherz übernimmt, kommen in T2med nicht noch einmal an; eAU, eEB, Abrechnung, DMP und Labordaten bekommt T2med unverändert. In der Stufe „' . dk_h(KimFilter::STUFEN['briefe']) . '“ können freie KIM-Mails mit Anhang weiter in beiden Programmen ankommen. <a href="/hilfe/kim-filter">Anleitung</a></p>'
            . $warten . ($e['an'] ? self::filterStand($e, $s, $an) : $vorher) . $form
            . self::filterWerte($e, $s, $kim)
            . ($e['an'] ? $vorher : '') . '</div></details>';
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
            . '<p>Praxisherz ruft Postfächer jede Minute ab und legt PDF- und Bildanhänge in den Posteingang, bei KIM jeden Anhang – wie Faxe und gescannte Post. Nachrichten ohne solchen Anhang bleiben unberührt. Die Zugänge richtet ein Admin unter <a href="/verwaltung/verbindungen">Einrichtung → Verbindungen</a> ein; hier steht, was mit den Nachrichten geschieht.</p>'
            . ($liste !== '' ? '<ul class="dk-post-liste">' . $liste . '</ul>' : '<p class="leerstand">Noch kein Postfach eingerichtet.</p>')
            . $form . '<p class="dk-zeile"><a class="button secondary mit-icon" href="' . dk_h(Post::basisLink()) . '">' . Ansicht::ico('plus') . 'E-Mail-Adresse hinzufügen</a> '
                . '<a class="button secondary mit-icon" href="' . dk_h(Post::basisLink('kim')) . '">' . Ansicht::ico('plus') . 'KIM hinzufügen</a></p>'
            . (KimFilter::an() || in_array('kim', array_column($alle, 'art'), true) ? '<p>KIM-Filter für T2med: <span class="tag' . (KimFilter::an() ? ' ok">an' : (KimFilter::raeumt() ? ' warn">löscht noch' : '">aus')) . '</span> <a href="' . dk_h(KimFilter::BASIS) . '">Einrichtung → Verbindungen → KIM</a></p>' : '')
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
            . 'Praxisherz muss vor T2med abrufen: Stellen Sie in T2med das Abrufintervall für KIM auf einige Minuten. Was T2med vorher abholt, kommt dort an und zusätzlich im Posteingang.'
            . (in_array('kim', array_column($alle, 'art'), true) ? ' Verhindern lässt sich das mit dem KIM-Filter für T2med (Einrichtung → Verbindungen → KIM).' : '') . '</p></div></details>'
            . '</div></details>';
    }
}
