<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/** Seite „Telefonbuch“ des Moduls Telefon mit Eintrag und Einlesen der Liste (aus Ansicht.php herausgelöst). */
final class BuchAnsicht extends Ansicht {
    /**
     * Seite „Telefonbuch“ (Entwurf B, 03.12.2026): links Reiter „Feste Nummern“ | „Patienten“ mit Suche und Liste, rechts der gewählte
     * Eintrag zum Bearbeiten oder das Einlesen der Liste aus T2med. $d: art, q, gruppe, liste, gruppen, stand, eintrag (oder null), neu,
     * import (Vergleich oder null), darf (bearbeiten), csrf, waehlen.
     */
    public static function telefonbuch(array $d, ?string $meldung, ?string $fehler): string {
        $h = 'tf_h';
        $b = $h(tf_basis());
        $art = $d['art'] === 'fest' ? 'fest' : 'patient';
        $st = $d['stand'];
        $zahl = static fn(int $n): string => number_format($n, 0, ',', '.');
        $adresse = static fn(array $mehr = []) => $b . '/telefonbuch?' . $h(http_build_query(array_filter(['art' => $art, 'q' => $d['q'], 'gruppe' => $d['gruppe']] + $mehr, fn($v) => $v !== '' && $v !== null)));
        $o = '<div class="tf">' . self::kopfzeile('/telefonbuch') . self::meldungen($meldung, $fehler) . '<div class="tf-arbeit">';
        $o .= '<aside class="vg-spalte tf-spalte"><div class="vg-kopf"><h2>Telefonbuch</h2></div><nav class="vg-reiter" aria-label="Art">';
        foreach (['fest' => ['Feste Nummern', $st['fest']], 'patient' => ['Patienten', $st['patienten']]] as $k => [$titel, $n]) {
            $o .= '<a class="vg-tab' . ($art === $k ? ' on' : '') . '" href="' . $b . '/telefonbuch?art=' . $k . '"' . ($art === $k ? ' aria-current="page"' : '') . '>' . $titel . '<span class="n">' . $zahl((int)$n) . '</span></a>';
        }
        $o .= '</nav><form method="get" action="' . $b . '/telefonbuch" class="tf-buch-suche"><input type="hidden" name="art" value="' . $art . '">'
            . '<input type="search" name="q" maxlength="100" value="' . $h($d['q']) . '" placeholder="' . ($art === 'fest' ? 'Name oder Nummer suchen' : 'Name, Nummer oder Patientennummer suchen') . '" aria-label="Im Telefonbuch suchen"></form>';
        if ($art === 'fest' && count($d['gruppen']) > 1) {
            $o .= '<div class="vg-chips" role="group" aria-label="Gruppe"><a class="vg-chip' . ($d['gruppe'] === '' ? ' on' : '') . '" href="' . $b . '/telefonbuch?art=fest">Alle</a>';
            foreach ($d['gruppen'] as $g => $n) $o .= '<a class="vg-chip' . ($d['gruppe'] === (string)$g ? ' on' : '') . '" href="' . $b . '/telefonbuch?' . $h(http_build_query(['art' => 'fest', 'gruppe' => (string)$g])) . '">' . $h((string)$g) . '</a>';
            $o .= '</div>';
        }
        $o .= '<div class="vg-liste">';
        $gewaehlt = (int)($d['eintrag']['rid'] ?? 0);
        foreach ($d['liste'] as $z) {
            $aktiv = (int)$z['rid'] === $gewaehlt;
            $unter = $art === 'fest' ? implode(' · ', $z['telefone']) : trim(($z['geburt'] !== '' ? '* ' . date('d.m.Y', (int)strtotime($z['geburt'])) : '') . ($z['telefone'] ? ' · ' . implode(' · ', $z['telefone']) : ''), ' ·');
            $marke = $art === 'fest' ? ($z['gruppe'] !== '' ? self::tag('', $z['gruppe']) : '') : ((int)$z['hand'] === 1 ? self::tag('warn', 'geändert') : ($z['quelle'] === 'hand' ? self::tag('opt', 'von Hand') : ''));
            $o .= '<a class="vg-zeile ' . ($art === 'fest' ? 'gruen' : ((int)$z['hand'] === 1 ? 'gelb' : 'grau')) . ($aktiv ? ' aktiv' : '') . '" href="' . $adresse(['id' => (int)$z['rid']]) . '"' . ($aktiv ? ' aria-current="true"' : '') . '>'
                . '<span class="vg-zeile-kopf"><span><strong>' . $h(Verzeichnis::name($z)) . '</strong><small>' . $h($unter) . '</small></span>' . $marke . '</span></a>';
        }
        if (!$d['liste']) $o .= '<p class="vg-leer">' . ($d['q'] !== '' ? 'Nichts gefunden.' : ($art === 'fest' ? 'Noch keine festen Nummern.' : 'Noch keine Patienten. Rechts die Liste aus T2med einlesen.')) . '</p>';
        elseif ($art === 'patient' && $d['q'] === '' && $st['patienten'] > count($d['liste'])) $o .= '<p class="vg-leer">Die ersten ' . count($d['liste']) . ' von ' . $zahl($st['patienten']) . '. Bitte suchen.</p>';
        $o .= '</div>';
        if ($d['darf']) {
            $o .= '<div class="vg-fuss tf-buch-fuss"><a class="button primary mit-icon" href="' . $adresse(['neu' => 1]) . '">' . self::sym('plus') . ($art === 'fest' ? 'Feste Nummer' : 'Patient von Hand') . '</a>'
                . ($art === 'patient' ? '<a class="button secondary" href="' . $b . '/telefonbuch?art=patient&amp;einlesen=1">Liste aus T2med einlesen …</a>' : '') . '</div>';
        }
        $o .= '</aside><div class="tf-detail">';
        if ($d['import'] !== null) $o .= self::buchImport($d['import'], $d['csrf']);
        elseif ($d['eintrag'] !== null || $d['neu']) $o .= self::buchEintrag($d['eintrag'], $art, $d);
        elseif ($art === 'patient' && $d['darf'] && ($d['einlesen'] || $st['patienten'] === 0)) $o .= self::buchEinlesen($d['csrf'], $st);
        else $o .= '<section class="card"><p class="muted">' . ($d['liste'] ? 'Links einen Eintrag wählen.' : 'Hier erscheint der gewählte Eintrag.') . '</p>'
            . ($art === 'patient' && $st['zeit'] > 1 ? '<p class="muted">Liste aus T2med zuletzt eingelesen am ' . date('d.m.Y, H:i', $st['zeit']) . ' Uhr.</p>' : '') . '</section>';
        return $o . '</div></div></div>';
    }

    /** Rechte Seite: ein Eintrag (feste Nummer oder Patient) ansehen, ändern, anrufen, löschen; ohne Recht nur lesen. */
    private static function buchEintrag(?array $e, string $art, array $d): string {
        $h = 'tf_h';
        $darf = (bool)$d['darf'];
        $aus = $darf ? '' : ' disabled';
        $titel = $e ? Verzeichnis::name($e) : ($art === 'fest' ? 'Neue feste Nummer' : 'Neuer Patient');
        $marke = '';
        if ($e && $art === 'patient') {
            tf_modul();
            $marke = $e['quelle'] === 't2med' ? ' ' . \PraxisherzModul::t2medMarke('Aus der Liste von T2med') . ((int)$e['hand'] === 1 ? ' ' . self::tag('warn', 'hier von Hand geändert') : '') : ' ' . self::tag('opt', 'von Hand angelegt');
        } elseif ($e && $e['gruppe'] !== '') $marke = ' ' . self::tag('', $e['gruppe']);
        $o = '<section class="card tf-buch"><h2>' . $h($titel) . $marke . '</h2>';
        $o .= '<form method="post" class="tf-form tf-buch-form"><input type="hidden" name="praxisherz-csrf" value="' . $h($d['csrf']) . '"><input type="hidden" name="aktion" value="buch-speichern">'
            . '<input type="hidden" name="art" value="' . $art . '"><input type="hidden" name="rid" value="' . (int)($e['rid'] ?? 0) . '">';
        if ($art === 'fest') {
            $o .= '<div class="tf-buch-zwei">' . self::feld('name', 'Name', (string)($e['nachname'] ?? ''), '', 'text', ' maxlength="80" required' . $aus)
                . '<label>Gruppe<input type="text" name="gruppe" maxlength="40" list="tf-gruppen" value="' . $h((string)($e['gruppe'] ?? '')) . '" placeholder="z. B. Apotheke"' . $aus . '></label></div><datalist id="tf-gruppen">';
            foreach (array_keys($d['gruppen']) as $g) $o .= '<option value="' . $h((string)$g) . '">';
            $o .= '</datalist>';
        } else {
            $ausT2 = $e && $e['quelle'] === 't2med';
            $o .= '<div class="tf-buch-zwei">' . self::feld('vorname', 'Vorname', (string)($e['vorname'] ?? ''), '', 'text', ' maxlength="80"' . $aus) . self::feld('nachname', 'Nachname', (string)($e['nachname'] ?? ''), '', 'text', ' maxlength="80" required' . $aus)
                . self::feld('geburt', 'Geburtsdatum', ($e['geburt'] ?? '') !== '' ? date('d.m.Y', (int)strtotime((string)$e['geburt'])) : '', '', 'text', ' maxlength="10" placeholder="TT.MM.JJJJ" inputmode="numeric"' . $aus)
                . self::feld('nummer', 'Patientennummer in T2med', (string)($e['nummer'] ?? ''), $ausT2 ? 'Kommt aus T2med und bleibt.' : 'Für „Akte“ und das Einlesen der Liste; darf leer bleiben.', 'text', ' maxlength="12" inputmode="numeric"' . ($ausT2 ? ' readonly' : '') . $aus) . '</div>'
                . self::feld('email', 'E-Mail-Adresse', (string)($e['email'] ?? ''), '', 'email', ' maxlength="' . Verzeichnis::EMAIL_MAX . '" autocomplete="off"' . $aus);
        }
        $nummern = $e['nummern'] ?? [];
        $zeilen = $darf ? min(Verzeichnis::MAX_TELEFONE, max(3, count($nummern) + 1)) : count($nummern);
        $o .= '<fieldset><legend>Telefonnummern</legend>';
        for ($i = 0; $i < $zeilen; $i++) {
            $n = $nummern[$i] ?? ['original' => '', 'art' => ''];
            $o .= '<div class="tf-buch-nr"><input type="tel" name="tel[]" maxlength="40" value="' . $h($n['original']) . '" placeholder="Nummer" aria-label="Telefonnummer ' . ($i + 1) . '"' . $aus . '>'
                . '<input type="text" name="tel_art[]" maxlength="30" value="' . $h($n['art']) . '" placeholder="' . ($art === 'fest' ? 'z. B. Fax, Durchwahl' : 'z. B. Mobil, Tochter') . '" aria-label="Art der Nummer ' . ($i + 1) . '"' . $aus . '>';
            if ($n['original'] !== '' && self::$waehlen && self::$patienten) $o .= '<button type="button" class="ib tf-tel-waehlen" data-nummer="' . $h($n['original']) . '" title="Anrufen (Ihr Telefon klingelt zuerst)" aria-label="' . $h($n['original']) . ' anrufen">' . self::sym('telefon') . '</button>';
            $o .= '</div>';
        }
        if (!$nummern && !$darf) $o .= '<p class="muted">Keine Nummer eingetragen.</p>';
        $o .= '</fieldset>' . self::feld('notiz', 'Bemerkung', (string)($e['notiz'] ?? ''), '', 'text', ' maxlength="200"' . $aus);
        if ($darf) $o .= '<button class="primary" type="submit">Speichern</button>';
        $o .= '</form>';
        if ($e && $art === 'patient' && $e['quelle'] === 't2med' && $darf) $o .= '<p class="muted">Änderungen hier bleiben beim nächsten Einlesen erhalten, solange der Patient in T2med unverändert ist. '
            . 'Ändert er sich dort ebenfalls, fragt das Einlesen: übernehmen, verwerfen oder zusammenführen. In T2med selbst ändert Praxisherz nichts.</p>';
        $o .= '<div class="tf-knoepfe">';
        if ($e && $art === 'patient' && $e['nummer'] !== '' && self::$patienten) $o .= '<button type="button" class="button secondary tf-akte" data-akte="' . $h((string)$e['nummer']) . '">Akte in T2med öffnen</button>';
        if ($e && $darf) $o .= '<form method="post" class="tf-inline"><input type="hidden" name="praxisherz-csrf" value="' . $h($d['csrf']) . '"><input type="hidden" name="aktion" value="buch-loeschen"><input type="hidden" name="art" value="' . $art . '">'
            . '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '">' . self::loeschKnopf('Eintrag löschen', 'Eintrag löschen?') . '</form>';
        return $o . '</div></section>';
    }

    /** Rechte Seite: Datei aus T2med auswählen (wird roh hochgeladen, assets/app.js). */
    private static function buchEinlesen(string $csrf, array $st): string {
        $b = tf_h(tf_basis());
        return '<section class="card tf-buch"><h2>Liste aus T2med einlesen</h2>'
            . '<ol class="tf-schritte"><li>In T2med die Patientensuche so einstellen, dass sie alle Patienten zeigt, die das Telefon kennen soll, und das Ergebnis als Liste (CSV) ausgeben.</li>'
            . '<li>Die Datei hier auswählen oder auf die Fläche ziehen. Praxisherz zeigt zuerst, was sich ändern würde – eingelesen wird erst nach Ihrer Bestätigung.</li></ol>'
            . '<div class="tf-buch-ablage" id="tb-ablage" data-ziel="' . $b . '/telefonbuch/einlesen" data-weiter="' . $b . '/telefonbuch?art=patient&amp;pruefen=1" data-csrf="' . tf_h($csrf) . '" '
            . 'data-max="' . Verzeichnis::IMPORT_MAX . '" data-teil="' . Verzeichnis::TEIL_MAX . '"><p><strong>Datei hierher ziehen</strong> oder</p>'
            . '<p><button type="button" class="primary" id="tb-wahl">Datei auswählen</button><input type="file" id="tb-datei" accept=".csv,.txt,text/csv,text/plain" hidden></p>'
            . '<p class="muted">Auch große Listen (80 000 Patienten und mehr, bis ' . intdiv(Verzeichnis::IMPORT_MAX, 1_000_000) . ' MB).</p></div>'
            . '<div class="tf-buch-lauf" id="tb-lauf" hidden><progress class="progress" id="tb-balken" max="100" value="0"></progress><p id="tb-status" role="status" aria-live="polite"></p></div>'
            . '<p id="tb-fehler" class="error" role="alert" hidden></p>'
            . '<p class="muted">Gebraucht werden die Spalten Patientennummer, Vorname, Nachname, Geburtsdatum und „Telefon (…)“. Alles andere in der Datei (Anschrift, E-Mail, Hausarzt …) wird nicht gespeichert; '
            . 'die Datei selbst wird nach dem Einlesen gelöscht. Die Nummern bleiben, wie sie in T2med stehen.'
            . ($st['zeit'] > 1 ? ' Zuletzt eingelesen am ' . date('d.m.Y, H:i', $st['zeit']) . ' Uhr.' : '') . '</p></section>';
    }

    /** Rechte Seite: Vergleich der hochgeladenen Liste mit dem Telefonbuch und die Entscheidung für alle abweichenden Einträge. */
    private static function buchImport(array $v, string $csrf): string {
        $h = 'tf_h';
        $zahl = static fn(int $n): string => number_format($n, 0, ',', '.');
        $o = '<section class="card tf-buch"><h2>Liste aus T2med einlesen ' . self::tag('warn', 'Prüfen') . '</h2><p class="muted">' . $zahl($v['zeilen']) . ' Patienten in der Datei. Noch ist nichts geändert.</p>'
            . '<form method="post" class="tf-form tf-buch-import"><input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '"><input type="hidden" name="art" value="patient"><table class="tf-buch-tab"><tbody>';
        $zeile = static fn(string $marke, int $n, string $text, string $rechts = '') => '<tr><td><span class="tag ' . $marke . '">' . $zahl($n) . '</span></td><td>' . $text . '</td><td>' . $rechts . '</td></tr>';
        $o .= $zeile('ok', $v['neu'], 'neue Patienten', 'werden ergänzt') . $zeile('', $v['gleich'], 'unverändert') . $zeile('opt', $v['geaendert'], 'in T2med geändert', 'werden übernommen');
        if ($v['abweichend'] > 0) {
            $o .= $zeile('warn', $v['abweichend'], 'hier von Hand geändert und in T2med anders', '<span class="tf-buch-wahl">'
                . '<label class="check"><input type="radio" name="wahl" value="t2med" required> T2med übernehmen</label><label class="check"><input type="radio" name="wahl" value="hand"> verwerfen (meine Fassung bleibt)</label>'
                . '<label class="check"><input type="radio" name="wahl" value="beide"> zusammenführen ' . self::hilfe('Name und Geburtsdatum kommen aus T2med, die Telefonnummern beider Seiten bleiben.') . '</label></span>');
        }
        if ($v['fehlen'] > 0) $o .= $zeile('err', $v['fehlen'], 'stehen im Telefonbuch, fehlen in der Datei', '<label class="check"><input type="checkbox" name="fehlende" value="1"> aus dem Telefonbuch entfernen</label>');
        $o .= '</tbody></table>';
        $neben = [];
        if ($v['verstorben'] > 0) $neben[] = $zahl($v['verstorben']) . ' Verstorbene werden ausgelassen';
        if ($v['ohne_nummer'] > 0) $neben[] = $zahl($v['ohne_nummer']) . ' Zeilen ohne Patientennummer werden ausgelassen';
        if ($v['doppelt'] > 0) $neben[] = $zahl($v['doppelt']) . ' Patientennummern stehen doppelt in der Datei (die letzte Zeile gilt)';
        if ($v['ohne_telefon'] > 0) $neben[] = $zahl($v['ohne_telefon']) . ' Patienten haben keine Telefonnummer (bleiben für Suche und „Akte“)';
        if ($v['unklar'] > 0) $neben[] = 'Nummern ohne Vorwahl oder ohne 0 am Anfang: ' . $zahl($v['unklar']) . ' – sie werden eingelesen, lassen sich aber keinem Anrufer zuordnen (berichtigen in T2med oder hier am Eintrag)';
        if ($neben) $o .= '<p class="muted">' . $h(implode('. ', $neben)) . '.</p>';
        if ($v['beispiele']) {
            $o .= '<details class="how"' . (count($v['beispiele']) <= 5 ? ' open' : '') . '><summary>Abweichende Einträge ansehen' . ($v['abweichend'] > count($v['beispiele']) ? ' (die ersten ' . count($v['beispiele']) . ')' : '') . '</summary><table class="tf-buch-tab"><thead><tr><th>Patient</th><th>Hier im Telefonbuch</th><th>In der Liste aus T2med</th></tr></thead><tbody>';
            $fassung = static fn(array $f) => $h(trim($f['nachname'] . ', ' . $f['vorname'], ', ')) . ($f['geburt'] !== '' ? ' · * ' . date('d.m.Y', (int)strtotime($f['geburt'])) : '') . '<br><span class="muted">' . $h(implode(' · ', [...$f['telefone'], ...(($f['email'] ?? '') !== '' ? [$f['email']] : [])]) ?: 'keine Nummer') . '</span>';
            foreach ($v['beispiele'] as $x) $o .= '<tr><td>Nr. ' . $h($x['nummer']) . '</td><td>' . $fassung($x['hier']) . '</td><td>' . $fassung($x['t2med']) . '</td></tr>';
            $o .= '</tbody></table></details>';
        }
        if ($v['fehlende']) {
            $o .= '<details class="how"><summary>Fehlende ansehen' . ($v['fehlen'] > count($v['fehlende']) ? ' (die ersten ' . count($v['fehlende']) . ')' : '') . '</summary><p>'
                . $h(implode(' · ', array_map(fn($x) => trim($x['nachname'] . ', ' . $x['vorname'], ', ') . ' (Nr. ' . $x['nummer'] . ')', $v['fehlende']))) . '</p></details>';
        }
        return $o . '<div class="tf-knoepfe"><button class="primary" type="submit" name="aktion" value="import-anwenden" data-wartet>Einlesen</button> '
            . '<button class="secondary" type="submit" name="aktion" value="import-abbrechen" formnovalidate>Abbrechen</button></div></form></section>';
    }
}
