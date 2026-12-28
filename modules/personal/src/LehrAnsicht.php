<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

/**
 * Seite Team → Lehrpraxis (`/team?ansicht=lehrpraxis`): Jahreskalender mit Praxisurlaub, Belegung und Sperren, rechts Anfragen und Personen,
 * darunter die gewählte Person (Kontakt, Zeiträume, Zusage, Dokumente). `?jahr=`, `?p=<id>`, `?neu=1`, `?archiv=1&q=`, `?zusage=<id>`.
 */
final class LehrAnsicht {
    public static bool $mailBereit = false;
    public static string $praxis = '';

    private static function h(string $s): string { return pe_h($s); }
    public static function u(array $q = []): string { return Ansicht::u('/team', ['ansicht' => 'lehrpraxis'] + $q); }
    private static function klasse(string $art, string $status = ''): string { return $status === 'anfrage' ? 'la' : ['block' => 'lb', 'famulatur' => 'lf', 'pj' => 'lp'][$art] ?? 'lb'; }

    public static function seite(array $get): string {
        $neuDa = Lehrpraxis::anmeldungenUebernehmen();
        try { Unterschrift::einsammeln(); } catch (\Throwable) { /* Austauschordner nicht lesbar: beim nächsten Mal */ }
        Lehrpraxis::wochenMelden();
        $archiv = ($get['archiv'] ?? '') === '1';
        $heute = Lehrpraxis::heute();
        // Zwölf Monate ab dem laufenden Monat (oder ab `?ab=JJJJ-MM`), damit die nächsten Zeiträume ohne Blättern zu sehen sind
        $ab = is_string($get['ab'] ?? null) && preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $get['ab']) ? $get['ab'] : substr($heute, 0, 7);
        $versetzt = static fn(int $monate): string => date('Y-m', (int)strtotime($ab . '-15 12:00:00 ' . ($monate >= 0 ? '+' : '') . $monate . ' months'));
        $q = is_string($get['q'] ?? null) ? mb_substr(trim($get['q']), 0, 60) : '';
        $liste = Lehrpraxis::liste($archiv, $archiv ? $q : '');
        $pid = (int)($get['p'] ?? ($get['zusage'] ?? 0));
        $p = $pid > 0 ? Lehrpraxis::person($pid) : null;
        $neu = ($get['neu'] ?? '') === '1';
        $q0 = ['ab' => $ab === substr($heute, 0, 7) ? '' : $ab];
        $nAkt = count($archiv ? Lehrpraxis::liste(false) : $liste);
        $nArch = count($archiv ? Lehrpraxis::liste(true) : Lehrpraxis::liste(true));

        $plus = '<a class="ib haupt" href="' . self::h(self::u($q0 + ['neu' => 1]) . '#lp-person') . '" title="Person eintragen" aria-label="Person eintragen">' . Ansicht::ico('plus') . '</a>';
        $o = '<div class="pe-lehrkopf"><nav class="vg-reiter" aria-label="Bereich"><a class="vg-tab' . ($archiv ? '' : ' on') . '" href="' . self::h(self::u($q0)) . '">Aktuell <span class="n">' . $nAkt . '</span></a>'
            . '<a class="vg-tab' . ($archiv ? ' on' : '') . '" href="' . self::h(self::u(['archiv' => 1])) . '">Archiv <span class="n">' . $nArch . '</span></a>' . HomepageAnsicht::verdachtLink('akte') . '</nav>'
            . '<p class="actions">' . (Lehrpraxis::fragebogenDa() ? '<a class="button secondary" href="/fragebogen/" title="Im Modul Fragebogen den Bogen „Anmeldung Lehrpraxis“ einschalten und an die Bewerberin oder den Bewerber schicken. Die Antwort erscheint hier als Anfrage.">Fragebogen schicken</a> ' : '') . '<a class="button secondary" href="' . self::h(HomepageAnsicht::u(['w' => 'famulatur'])) . '" title="Texte, E-Mails und freie Wochen für die Bewerbung über die Homepage">Homepage</a> '
            . '<a class="button secondary" href="' . self::h(self::u($q0 + ['sperre' => 1]) . '#lp-sperren') . '">Zeitraum sperren</a>' . ($archiv ? ' ' . $plus : '') . '</p></div>';
        if ($neuDa > 0) $o .= '<p class="notice" role="status">' . ($neuDa === 1 ? 'Eine neue Anmeldung' : $neuDa . ' neue Anmeldungen') . ' aus dem Fragebogen übernommen. Bitte prüfen und bestätigen.</p>';
        if ($archiv) return $o . self::archiv($liste, $q) . ($p ? self::person($p, ['archiv' => 1]) : '');

        $o .= '<div class="pe-lehr"><section class="card"><div class="pe-plan-kopf"><h2>' . self::h(Zeiten::MONATE[(int)substr($ab, 5, 2)] . ' ' . substr($ab, 0, 4) . ' – ' . Zeiten::MONATE[(int)substr($versetzt(11), 5, 2)] . ' ' . substr($versetzt(11), 0, 4)) . '</h2><span class="pe-fuell"></span>'
            . '<a class="ib" href="' . self::h(self::u(['ab' => $versetzt(-12)])) . '" title="Zwölf Monate zurück" aria-label="Zwölf Monate zurück">' . Ansicht::ico('zurueck') . '</a>'
            . '<a class="ib" href="' . self::h(self::u(['ab' => $versetzt(12)])) . '" title="Zwölf Monate weiter" aria-label="Zwölf Monate weiter">' . Ansicht::ico('weiter') . '</a>'
            . '</div><p class="muted pe-lehr-hinweis">Höchstens ' . Lehrpraxis::max() . ' gleichzeitig · buchbar ' . Lehrpraxis::voraus() . ' Monate im Voraus '
            . Ansicht::hilfe('Der Kalender zeigt den Praxisurlaub aus Praxis → Öffnungszeiten, die belegten Zeiträume und gesperrte Zeiten. Praktikantinnen und Praktikanten stehen nicht im Team, im Dienstplan oder in der Zeiterfassung.') . '</p>'
            . self::kalender($ab, $q0)
            . '<p class="pe-legende"><span><i class="zu"></i>Praxis geschlossen</span><span><i class="ft"></i>Feiertag</span><span><i class="lb"></i>Blockpraktikum</span><span><i class="lf"></i>Famulatur</span><span><i class="lp"></i>PJ</span>'
            . '<span><i class="la"></i>Anfrage</span><span><i class="ls"></i>gesperrt</span></p></section>';
        $o .= '<aside class="card pe-lehrliste"><div class="pe-plan-kopf"><h2>Anfragen und Personen</h2><span class="pe-fuell"></span>' . $plus . '</div>';
        if (!$liste) $o .= '<p class="muted leerstand">Noch niemand eingetragen. Mit dem Plus legen Sie die erste Person an.</p>';
        else {
            $o .= '<ul class="pe-lehrpersonen">';
            foreach ($liste as $x) {
                $zeit = Lehrpraxis::zeitraumText(array_values(array_filter($x['zeiten'], static fn($t) => $t['status'] !== 'abgesagt')));
                $o .= '<li class="' . self::klasse($x['art'], $x['anfrage'] ? 'anfrage' : '') . ($p && $p['id'] === $x['id'] ? ' aktiv' : '') . '"><a href="' . self::h(self::u($q0 + ['p' => $x['id']]) . '#lp-person') . '"><strong>' . self::h($x['vorname'] . ' ' . $x['nachname']) . '</strong> '
                    . ($x['anfrage'] ? '<span class="tag warn">Anfrage</span>' : '<span class="tag">' . self::h(Lehrpraxis::KURZ[$x['art']]) . '</span>')
                    . '<small>' . self::h($zeit !== '' ? $zeit : 'noch kein Zeitraum') . ($x['uni'] !== '' ? ' · ' . self::h($x['uni']) : '') . '</small></a></li>';
            }
            $o .= '</ul>';
        }
        $o .= '</aside></div>';
        if ($neu) $o .= self::personFormular(null, $q0);
        elseif ($p) $o .= self::person($p, $q0, (int)($get['zusage'] ?? 0) === $p['id'], (int)($get['zeit'] ?? 0), ($get['aendern'] ?? '') === '1');
        return $o . '<section class="card pe-lehrmehr">' . self::sperren($q0, ($get['sperre'] ?? '') === '1') . self::einstellungen($q0) . '</section>';
    }

    private static function kalender(string $ab, array $q0): string {
        $heute = Lehrpraxis::heute();
        $letzter = date('Y-m-t', (int)strtotime($ab . '-15 12:00:00 +11 months'));
        $bel = Lehrpraxis::belegung($ab . '-01', $letzter);
        $ft = Urlaub::praxistage()['feiertag'] ?? [];
        $personen = [];
        $o = '<div class="pe-jahr pe-lehrjahr">';
        for ($i = 0; $i < 12; $i++) {
            $erster = date('Y-m-01', (int)strtotime($ab . '-15 12:00:00 +' . $i . ' months'));
            $o .= '<div class="pe-monat"><h3>' . self::h(Zeiten::MONATE[(int)substr($erster, 5, 2)] . ' ' . substr($erster, 0, 4)) . '</h3><div class="pe-tage">' . str_repeat('<span></span>', (int)date('N', (int)strtotime($erster . ' 12:00:00')) - 1);
            $ende = date('Y-m-t', (int)strtotime($erster . ' 12:00:00'));
            for ($d = $erster; $d <= $ende; $d = Lehrpraxis::plus($d, 1)) {
                $nr = (int)substr($d, 8, 2);
                $e = $bel[$d] ?? null;
                $kl = '';
                $text = '';
                $ziel = 0;
                if ($e === null) $kl = 'we';
                elseif (isset($ft[$d])) { $kl = 'ft'; $text = $ft[$d] !== '' ? $ft[$d] : 'Feiertag'; }
                elseif ($e['zu'] !== null) { $kl = 'zu'; $text = 'Praxis geschlossen'; }
                if ($e !== null && ($e['fest'] || $e['anfrage'])) {
                    $ziel = $e['fest'][0] ?? $e['anfrage'][0];
                    $personen[$ziel] ??= Lehrpraxis::person($ziel);
                    $x = $personen[$ziel];
                    if ($kl === '') $kl = self::klasse((string)($x['art'] ?? ''), $e['fest'] ? '' : 'anfrage');
                    $namen = [];
                    foreach (array_merge($e['fest'], $e['anfrage']) as $id) { $personen[$id] ??= Lehrpraxis::person($id); $namen[] = trim(($personen[$id]['vorname'] ?? '') . ' ' . ($personen[$id]['nachname'] ?? '')); }
                    $text = trim($text . ' · ' . implode(', ', $namen) . ($e['fest'] ? '' : ' (Anfrage)'), ' ·');
                } elseif ($e !== null && $e['sperre'] !== null && $kl === '') { $kl = 'ls'; $text = 'Gesperrt: ' . $e['sperre']; }
                if ($d === $heute) $kl .= ' heute';
                $attr = (trim($kl) !== '' ? ' class="' . trim($kl) . '"' : '') . ($text !== '' ? ' title="' . self::h($text) . '"' : '');
                $o .= $ziel > 0 ? '<a' . $attr . ' href="' . self::h(self::u($q0 + ['p' => $ziel]) . '#lp-person') . '">' . $nr . '</a>' : '<span' . $attr . '>' . $nr . '</span>';
            }
            $o .= '</div></div>';
        }
        return $o . '</div>';
    }

    private static function personFormular(?array $p, array $q0): string {
        $w = static fn(string $f): string => pe_h((string)($p[$f] ?? ''));
        $o = '<section class="card" id="lp-person"><h2>' . ($p ? 'Angaben ändern' : 'Person eintragen') . '</h2>' . Ansicht::form('lehr-person', ['id' => $p['id'] ?? 0] + $q0) . '<div class="pe-felder">'
            . '<label>Vorname<input name="vorname" required maxlength="60" value="' . $w('vorname') . '"></label><label>Nachname<input name="nachname" required maxlength="60" value="' . $w('nachname') . '"></label>'
            . '<label>Art<select name="art" data-pe-modus>';
        foreach (Lehrpraxis::ARTEN as $k => $t) $o .= '<option value="' . $k . '"' . (($p['art'] ?? 'block') === $k ? ' selected' : '') . '>' . self::h($t) . '</option>';
        $o .= '</select></label><label>Universität<input name="uni" maxlength="120" value="' . $w('uni') . '"></label>'
            . '<label>Telefon<input name="telefon" type="tel" maxlength="40" value="' . $w('telefon') . '"></label><label>E-Mail<input name="email" type="email" maxlength="120" value="' . $w('email') . '"></label>'
            . '<label data-pe-nur="famulatur">Die wievielte Famulatur<select name="famulatur">' . implode('', array_map(static fn($k, $t) => '<option value="' . $k . '"' . ((int)($p['famulatur'] ?? 0) === $k ? ' selected' : '') . '>' . self::h($t) . '</option>', array_keys(Lehrpraxis::FAMULATUR), Lehrpraxis::FAMULATUR)) . '</select></label></div>'
            . '<label>Anschrift<textarea name="adresse" rows="2" maxlength="' . Lehrpraxis::ADRESSE_MAX . '">' . $w('adresse') . '</textarea></label>'
            . '<label>Persönliche Ziele<textarea name="ziele" rows="3" maxlength="' . Lehrpraxis::ZIELE_MAX . '">' . $w('ziele') . '</textarea></label>'
            . '<label>Notiz<textarea name="notiz" rows="2" maxlength="1000">' . $w('notiz') . '</textarea></label>';
        if (!$p) $o .= '<div class="pe-felder"><label>Erster Zeitraum von<input type="date" name="von"></label><label>bis<input type="date" name="bis" data-pe-bis></label></div><p class="muted">Der Zeitraum kann auch später eingetragen werden. Weitere Zeiträume (z. B. die zweite Woche) fügen Sie danach hinzu.</p>';
        return $o . '<p class="actions"><button class="primary">' . ($p ? 'Speichern' : 'Eintragen') . '</button> <a class="button secondary" href="' . self::h(self::u($q0 + ['p' => $p['id'] ?? ''])) . '">Abbrechen</a></p></form></section>';
    }

    private static function person(array $p, array $q0, bool $zusage = false, int $zeitId = 0, bool $aendern = false): string {
        if ($aendern) return self::personFormular($p, $q0);
        $hier = self::u($q0 + ['p' => $p['id']]);
        $kontakt = array_filter([self::h((string)$p['uni']), str_replace("\n", ', ', self::h((string)($p['adresse'] ?? ''))), self::h((string)$p['telefon']), $p['email'] !== '' ? '<a href="mailto:' . self::h((string)$p['email']) . '">' . self::h((string)$p['email']) . '</a>' : '']);
        $o = '<section class="card pe-lehrperson" id="lp-person"><div class="pe-lehrtitel"><h2>' . self::h($p['vorname'] . ' ' . $p['nachname']) . ' <span class="tag">' . self::h(Lehrpraxis::ARTEN[$p['art']]) . '</span>' . ($p['famulatur'] > 0 ? ' <span class="tag">' . self::h(Lehrpraxis::FAMULATUR[$p['famulatur']]) . '</span>' : '')
            . (($h = Lehrpraxis::herkunft($p)) !== '' ? ' <span class="tag">' . ($h === 'homepage' ? 'über die Homepage' : 'über den Fragebogen') . '</span>' : '') . ($p['archiv'] ? ' <span class="tag">Archiv</span>' : '') . '</h2>'
            . '<span class="pe-lehrknoepfe"><a class="ib" href="' . self::h($hier . '&aendern=1#lp-person') . '" title="Angaben ändern" aria-label="Angaben ändern">' . Ansicht::ico('bearbeiten') . '</a>'
            . Ansicht::form('lehr-archiv', ['id' => $p['id'], 'an' => $p['archiv'] ? '0' : '1'] + $q0, 'inline') . '<button class="ib" title="' . ($p['archiv'] ? 'Aus dem Archiv holen' : 'Ins Archiv') . '" aria-label="' . ($p['archiv'] ? 'Aus dem Archiv holen' : 'Ins Archiv') . '">' . Ansicht::ico('archiv') . '</button></form>'
            . Ansicht::form('lehr-person-loeschen', ['id' => $p['id']] + $q0, 'inline') . Ansicht::muell('Person löschen', 'Mit allen Dokumenten löschen?') . '</form></span></div>'
            . '<p>' . ($kontakt ? implode(' · ', $kontakt) : '<span class="muted">Keine Kontaktdaten eingetragen.</span>') . '</p>' . ($p['notiz'] !== '' ? '<p class="muted">' . nl2br(self::h((string)$p['notiz'])) . '</p>' : '')
            . ($p['ziele'] !== '' ? '<h3>Persönliche Ziele</h3><blockquote class="pe-bw-text">' . nl2br(self::h((string)$p['ziele'])) . '</blockquote>' : '')
            . ($p['nachricht'] !== '' ? '<h3>Nachricht</h3><blockquote class="pe-bw-text">' . nl2br(self::h((string)$p['nachricht'])) . '</blockquote>' : '')
            . ($p['quelle'] === 'homepage' && $p['email'] !== '' ? '<p class="muted">' . ($p['bestaetigt'] > 0 ? 'Eingang am ' . date('d.m.Y', $p['bestaetigt']) . ' per E-Mail bestätigt.' : 'Eingang nicht von selbst bestätigt.') . '</p>' : '')
            . '<p class="muted" id="lp-frist">' . self::h(Lehrpraxis::loeschStand($p)['text']) . '</p>';

        // Zeiträume
        $o .= '<div class="pe-zwei-gleich"><div class="card"><h3>Zeiträume</h3>';
        if (!$p['zeiten']) $o .= '<p class="muted leerstand">Noch kein Zeitraum.</p>';
        else {
            $o .= '<ul class="pe-lehrzeiten">';
            foreach ($p['zeiten'] as $z) {
                $o .= '<li><span><strong>' . self::h(Urlaub::spanne($z['von'], $z['bis'])) . '</strong> <span class="tag' . ($z['status'] === 'anfrage' ? ' warn' : ($z['status'] === 'geleistet' ? ' ok' : '')) . '">' . self::h(Lehrpraxis::STATUS[$z['status']]) . '</span>';
                if ($z['status'] === 'anfrage') { $w = Lehrpraxis::pruefen($z['von'], $z['bis'], $z['id']); foreach (array_merge($w['sperrt'], $w['hinweise']) as $h) $o .= '<small class="pe-lehrhin">' . self::h($h) . '</small>'; }
                $o .= '</span><span class="pe-lehrknoepfe">';
                if ($z['status'] === 'anfrage') $o .= Ansicht::form('lehr-zeit-status', ['id' => $z['id'], 'p' => $p['id'], 'status' => 'geplant'] + $q0, 'inline') . '<button class="ib haupt" title="Bestätigen" aria-label="Bestätigen">' . Ansicht::ico('haken') . '</button></form>';
                if ($z['status'] === 'anfrage' || $z['status'] === 'geplant') $o .= Ansicht::form('lehr-zeit-status', ['id' => $z['id'], 'p' => $p['id'], 'status' => 'abgesagt'] + $q0, 'inline') . '<button class="ib" title="Absagen" aria-label="Absagen" data-frage="Zeitraum absagen?">' . Ansicht::ico('schliessen') . '</button></form>';
                $o .= Ansicht::form('lehr-zeit-loeschen', ['id' => $z['id'], 'p' => $p['id']] + $q0, 'inline') . Ansicht::muell('Zeitraum löschen', 'Zeitraum löschen?') . '</form></span></li>';
            }
            $o .= '</ul>';
        }
        $wochen = Lehrpraxis::WOCHEN[$p['art']];
        $o .= Ansicht::form('lehr-zeit', ['p' => $p['id']] + $q0, 'pe-lehrneu') . '<label>Von<input type="date" name="von" required></label><label>Bis<input type="date" name="bis" required data-pe-bis></label>'
            . '<button class="secondary">Zeitraum hinzufügen</button></form><p class="muted">Üblich: ' . ($wochen === 1 ? '2 × 1 Woche, auch getrennt' : $wochen . ' Wochen') . '. Zeiten, in denen schon jemand da ist oder die gesperrt sind, lehnt Praxisherz ab.</p>';
        // Zusage
        $z = Lehrpraxis::zusage($p, self::$praxis);
        $o .= '<h3>Zusage mit Praxisinfos</h3>' . ((int)$p['zusage'] > 0 ? '<p class="muted">Verschickt am ' . date('d.m.Y', (int)$p['zusage']) . ' von ' . self::h((string)$p['zusage_name']) . '.</p>' : '');
        if (!$zusage) $o .= '<p class="actions"><a class="button secondary" href="' . self::h($hier . '&zusage=' . $p['id'] . '#lp-zusage') . '">Antwortschreiben öffnen</a></p>';
        else {
            $geht = self::$mailBereit && $p['email'] !== '';
            $o .= Ansicht::form('lehr-zusage', ['id' => $p['id']] + $q0, 'pe-lehrzusage') . '<div id="lp-zusage">' . HomepageAnsicht::vorlagenWahl('mail:lehr_zusage', static fn(array $v): array => Lehrpraxis::ausfuellen(['betreff' => $v['betreff'], 'text' => $v['text']], $p, self::$praxis, Lehrpraxis::ZEITRAUM_FEHLT)) . '<label>Betreff<input name="betreff" maxlength="150" required value="' . self::h($z['betreff']) . '"></label>'
                . '<label>Text<textarea name="text" rows="14" maxlength="' . Lehrpraxis::ZUSAGE_MAX . '" required>' . self::h($z['text']) . '</textarea></label>'
                . (str_contains($z['text'] . $z['betreff'], Lehrpraxis::ZEITRAUM_FEHLT) ? '<p class="pe-hin">Es ist noch kein Zeitraum eingetragen. Bitte oben einen Zeitraum hinzufügen oder ihn hier im Text einsetzen.</p>' : '')
                . (!$geht ? '<p class="pe-hin">' . ($p['email'] === '' ? 'Für diese Person ist keine E-Mail-Adresse eingetragen. <a href="' . self::h($hier . '&aendern=1#lp-person') . '">E-Mail-Adresse eintragen</a>.' : 'Der E-Mail-Versand ist nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).') . ' Sie können den Text auch kopieren oder drucken.</p>' : '')
                . '<p class="actions"><button class="primary"' . ($geht ? '' : ' disabled') . '>Per E-Mail schicken</button> <button class="secondary" name="vorlage" value="1" title="Betreff und Text als Vorlage für alle speichern (Platzhalter wieder einsetzen)">Als Vorlage speichern</button> '
                . '<a class="button secondary" href="' . self::h($hier . '#lp-person') . '">Abbrechen</a></p><p class="muted">Platzhalter für die Vorlage: {vorname} {nachname} {art} {zeitraum} {praxis}.</p></div></form>';
        }
        $o .= '</div>';

        // Dokumente
        $o .= '<div class="card"><h3>Dokumente</h3>' . Ansicht::padKnopf('lehr:' . $p['id']);
        $doks = Lehrpraxis::dokumente($p['id']);
        if (!$doks) $o .= '<p class="muted leerstand">Noch keine Dokumente.</p>';
        else {
            $o .= '<ul class="pe-lehrzeiten">';
            foreach ($doks as $d) {
                $o .= '<li><span><a href="' . self::h(pe_basis() . '/lehr-dokument/' . $d['id']) . '" target="_blank" rel="noopener">' . Ansicht::ico('pdf') . ' ' . self::h($d['titel']) . '</a> <span class="tag">' . self::h(Lehrpraxis::KATEGORIEN[$d['kategorie']] ?? '') . '</span>'
                    . '<small class="muted"> ' . date('d.m.Y', $d['zeit']) . '</small></span>' . Ansicht::form('lehr-dok-loeschen', ['id' => $d['id'], 'p' => $p['id']] + $q0, 'inline') . Ansicht::muell('Dokument löschen', 'Dokument löschen?') . '</form></li>';
            }
            $o .= '</ul>';
        }
        $o .= '<label>Art des Dokuments<select id="pe-kat-lehr">';
        foreach (Lehrpraxis::KATEGORIEN as $k => $t) $o .= '<option value="' . $k . '"' . ($k === 'bewertung' ? ' selected' : '') . '>' . self::h($t) . '</option>';
        $o .= '</select></label><div class="pe-ablage" data-hochladen="' . self::h(pe_basis() . '/hochladen?lehr=' . $p['id']) . '" data-weiter="' . self::h($hier) . '#lp-person" data-kategorie="pe-kat-lehr" tabindex="0" role="button">' . Ansicht::ico('pdf')
            . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(eingescannter Bewertungsbogen, Rechnung, unterschriebene Erklärung; höchstens 7 MB)</small><input type="file" accept="application/pdf,.pdf" multiple hidden><p class="pe-ablage-stand" role="status" hidden></p></div>'
            . '</div></div></section>';
        return $o;
    }

    private static function archiv(array $liste, string $q): string {
        $o = '<section class="card"><form method="get" action="' . self::h(Ansicht::u('/team')) . '" class="pe-lehrsuche"><input type="hidden" name="ansicht" value="lehrpraxis"><input type="hidden" name="archiv" value="1">'
            . '<input type="search" name="q" value="' . self::h($q) . '" placeholder="Name oder Universität suchen" aria-label="Archiv durchsuchen"><button class="secondary">Suchen</button></form>';
        if (!$liste) return $o . '<p class="muted leerstand">' . ($q !== '' ? 'Nichts gefunden.' : 'Das Archiv ist noch leer. Wer seine Zeit geleistet hat, steht von selbst hier.') . '</p></section>';
        $o .= '<div class="pe-breit"><table class="pe-tabelle"><thead><tr><th>Name</th><th>Art</th><th>Geleisteter Zeitraum</th><th>Universität</th><th>Telefon</th><th>E-Mail</th><th>Dokumente</th></tr></thead><tbody>';
        foreach ($liste as $x) {
            $o .= '<tr><td><a href="' . self::h(self::u(['archiv' => 1, 'q' => $q, 'p' => $x['id']]) . '#lp-person') . '"><strong>' . self::h($x['vorname'] . ' ' . $x['nachname']) . '</strong></a></td><td>' . self::h(Lehrpraxis::KURZ[$x['art']]) . '</td><td>' . self::h(Lehrpraxis::zeitraumText($x['zeiten'])) . '</td>'
                . '<td>' . self::h((string)$x['uni']) . '</td><td>' . self::h((string)$x['telefon']) . '</td><td>' . self::h((string)$x['email']) . '</td><td>' . count(Lehrpraxis::dokumente($x['id'])) . '</td></tr>';
        }
        return $o . '</tbody></table></div></section>';
    }

    public static function sperren(array $q0, bool $auf): string {
        $s = Lehrpraxis::sperren();
        $o = '<details class="fold" id="lp-sperren"' . ($auf ? ' open' : '') . '><summary>Gesperrte Zeiträume <span class="muted">(' . count($s) . ')</span></summary><p class="muted">In gesperrten Zeiten kann niemand eingetragen werden, und Homepage und Fragebogen bieten sie nicht an.</p>';
        if ($s) {
            $o .= '<ul class="pe-lehrzeiten">';
            foreach ($s as $x) $o .= '<li><span><strong>' . self::h(Urlaub::spanne($x['von'], $x['bis'])) . '</strong> ' . self::h($x['grund']) . '</span>' . Ansicht::form('lehr-sperre-loeschen', ['id' => $x['id']] + $q0, 'inline') . Ansicht::muell('Sperre aufheben', 'Sperre aufheben?') . '</form></li>';
            $o .= '</ul>';
        }
        return $o . Ansicht::form('lehr-sperre', $q0, 'pe-lehrneu') . '<label>Von<input type="date" name="von" required></label><label>Bis<input type="date" name="bis" required data-pe-bis></label><label>Grund<input name="grund" maxlength="80" placeholder="z. B. Umbau"></label><button class="secondary">Sperren</button></form></details>';
    }

    public static function einstellungen(array $q0, bool $auf = false): string {
        return '<details class="fold" id="lp-einst"' . ($auf ? ' open' : '') . '><summary>Einstellungen der Lehrpraxis</summary>' . Ansicht::form('lehr-einst', $q0) . '<div class="pe-felder">'
            . '<label>Höchstens gleichzeitig<input type="number" name="lehr_max" min="1" max="5" required value="' . Lehrpraxis::max() . '"></label>'
            . '<label>Buchbar im Voraus (Monate)<input type="number" name="lehr_voraus" min="1" max="36" required value="' . Lehrpraxis::voraus() . '"></label></div>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form></details>';
    }
}
