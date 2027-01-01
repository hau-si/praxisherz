<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Oberfläche der Arbeitsseite: links die Untersuchungen, daneben die Leiste mit den Knöpfen (haftet oben), die Bilder und der Befund als
 * kurze Übersicht (eine Zeile je Abschnitt, zum Aufklappen). Wenige Bilder stehen als Streifen über dem Befund, viele als Spalte daneben.
 * Der Befundtext entsteht nur hier auf dem Server (Bausteine::text); das Skript schickt die Auswahl und bekommt die Vorschau zurück.
 */
final class Ansicht {
    public const SEITEN = ['/' => ['Untersuchungen', 'start', 'start'], '/vorgaenge' => ['Vorgänge', 'liste', 'start'], '/bausteine' => ['Bausteine', 'checkliste', 'bausteine'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'admin']];
    public const FARBE = ['warteliste' => 'gelb', 'bilder' => 'blau', 'befund' => 'blau', 'uebertragen' => 'gruen', 'abgebrochen' => 'grau'];
    public const MARKE = ['warteliste' => ['Am Gerät', 'warn'], 'bilder' => ['Bilder da', 'ok'], 'befund' => ['Befund offen', ''], 'uebertragen' => ['Erledigt', 'ok'], 'abgebrochen' => ['Abgebrochen', '']];
    /** @var array<string,bool> */
    public static array $r = [];
    public static string $csrf = '';
    /** Suchtext aus der Adresse (?q=, Sprung aus der Suche der Seitenleiste). */
    public static string $suche = '';

    public static function u(string $pfad, array $q = []): string { return sono_basis() . $pfad . ($q ? '?' . http_build_query($q) : ''); }
    public static function ico(string $name, string $klasse = 'ico'): string { return \PraxisherzModul::symbol($name, $klasse); }
    /** Symbol der Untersuchungsart (leer, wenn die Basis es noch nicht kennt). */
    public static function artIco(string $art, string $klasse = 'ico so-art'): string {
        $n = Bausteine::SYMBOLE[$art] ?? '';
        $svg = $n !== '' ? self::ico($n, $klasse) : '';
        return str_contains($svg, '<path') ? $svg : '';
    }
    public static function csrfFeld(): string { return '<input type="hidden" name="praxisherz-csrf" value="' . sono_h(self::$csrf) . '">'; }
    public static function hilfe(string $text): string { return \PraxisherzModul::hilfe($text); }

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . sono_h($csrf) . '"><link rel="stylesheet" href="' . sono_h($base) . '/assets/sono.css' . $v('sono.css') . '">'
            . '<script src="' . sono_h($base) . '/assets/sono.js' . $v('sono.js') . '" defer></script>';
    }

    public static function kopfzeile(string $route, int $zahl = 0, string $titel = ''): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Sono</p><h1>' . sono_h($titel !== '' ? $titel : (self::SEITEN[$route][0] ?? 'Sono')) . '</h1></div><nav class="start-tools" aria-label="Sono">';
        foreach (self::SEITEN as $pfad => [$text, $symbol, $recht]) {
            if (empty(self::$r[$recht])) continue;
            $o .= '<a class="button ' . ($pfad === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . sono_h(self::u($pfad)) . '"' . ($pfad === $route ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . sono_h($text)
                . ($pfad === '/' && $zahl > 0 ? '<span class="zaehler">' . $zahl . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    // ---- Vorgänge: alle Untersuchungen als Tabelle, bedient wie die Vorgänge der Kasse ------------------------------------------
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /** Adresse mit geänderter Auswahl. Der Suchtext steht nie darin (Name eines Patienten); sono.js schickt ihn im Körper der Anfrage. */
    private static function vgZiel(array $f, array $neu): string {
        $q = $neu + $f + ['seite' => 1];
        if ($q['zeit'] === 'alle') unset($q['tag']);
        return self::u('/vorgaenge', array_filter(array_diff_key($q, ['q' => 1]), static fn($w) => $w !== '' && $w !== 'alle' && $w !== 1 && $w !== '1'));
    }

    /** Zeitraum und Filter der Vorgänge; jede Auswahl ist ein Link (geht auch ohne Skript). */
    public static function vorgaengeOben(array $f): string {
        $link = static fn(array $neu, string $innen, bool $an, string $klasse = ''): string => '<a' . ($klasse !== '' ? ' class="' . $klasse . ($an ? ' on' : '') . '"' : '') . ' href="' . sono_h(self::vgZiel($f, $neu + ['seite' => 1])) . '" data-so-vg="' . sono_h(key($neu) . ':' . current($neu)) . '"' . ($an ? ' aria-current="true"' : '') . '>' . $innen . '</a>';
        $o = '<div class="so-vg-bar"><p class="zeitwahl" role="group" aria-label="Zeitraum">';
        foreach (Studien::ZEITEN as $w => $t) $o .= $link(['zeit' => $w], $t, $w === $f['zeit']);
        $r = Studien::zeitraum($f['zeit'], $f['tag']);
        $titel = 'Alle Untersuchungen';
        $o .= '</p><span class="so-vg-nav">';
        $pfeil = static fn(string $vz, string $ico, string $name): string => $r === null ? '' : '<a class="ib" href="' . sono_h(self::vgZiel($f, ['tag' => $r[2]->modify($vz . ['jahr' => '1 year', 'monat' => '1 month', 'woche' => '7 days', 'tag' => '1 day'][$f['zeit']])->format('Y-m-d'), 'seite' => 1]))
            . '" data-so-vg="' . $ico . '" title="' . $name . '" aria-label="' . $name . '">' . self::ico($ico) . '</a>';
        if ($r !== null) {
            $titel = match ($f['zeit']) { 'jahr' => $r[2]->format('Y'), 'monat' => self::MONATE[(int)$r[2]->format('n')] . ' ' . $r[2]->format('Y'),
                'woche' => 'Woche ' . $r[2]->format('W/o') . ' (' . $r[2]->format('d.m.') . ' – ' . $r[2]->modify('+6 days')->format('d.m.Y') . ')', default => $r[2]->format('d.m.Y') };
        }
        // Bei „Alle“ führen Datum und „Heute“ zu diesem Tag
        $zeit = $r === null ? 'tag' : $f['zeit'];
        $o .= $pfeil('-', 'zurueck', 'Zurück') . '<form method="get" action="' . sono_h(self::u('/vorgaenge')) . '" class="so-vg-tag">';
        foreach (['zeit' => $zeit, 'stand' => $f['stand'], 'art' => $f['art']] as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . sono_h($w) . '">';
        $o .= '<input type="date" name="tag" value="' . ($r === null ? '' : sono_h($f['tag'])) . '" aria-label="Tag im Zeitraum"></form>' . $pfeil('+', 'weiter', 'Weiter')
            . '<a class="button secondary" href="' . sono_h(self::vgZiel($f, ['zeit' => $zeit, 'tag' => date('Y-m-d'), 'seite' => 1])) . '" data-so-vg="heute">Heute</a></span></div><h2>' . sono_h($titel) . '</h2>';
        $o .= '<div class="so-vg-filter"><div class="vg-chips" role="group" aria-label="Status">';
        foreach (Studien::STAENDE as $w => $t) $o .= $link(['stand' => $w], $w === 'alle' ? 'Alle Status' : $t, $w === $f['stand'], 'vg-chip');
        $o .= '</div><div class="vg-chips" role="group" aria-label="Untersuchung">' . $link(['art' => ''], 'Alle Arten', $f['art'] === '', 'vg-chip');
        foreach (Bausteine::ARTEN as $w => $t) $o .= $link(['art' => $w], self::artIco($w, 'ico') . sono_h($t), $w === $f['art'], 'vg-chip');
        return $o . '</div></div>';
    }

    /** $f: zeit, tag, stand, art, q, seite (geprüft); $erg aus Studien::vorgaenge. Das Suchfeld bleibt beim Nachladen stehen (sono.js). */
    public static function vorgaenge(array $f, array $erg): string {
        $o = '<section class="card so-vorgaenge" id="so-vg"><div id="so-vg-oben">' . self::vorgaengeOben($f) . '</div>'
            . '<form method="post" action="' . sono_h(self::u('/vorgaenge')) . '" class="so-vg-suche" role="search" data-nicht-merken>' . self::csrfFeld();
        foreach (['zeit', 'tag', 'stand', 'art'] as $n) $o .= '<input type="hidden" name="' . $n . '" value="' . sono_h($f[$n]) . '">';
        return $o . '<input type="search" id="so-vg-q" name="q" value="' . sono_h($f['q']) . '" placeholder="Name oder Nummer suchen" title="Name, Patientennummer oder Geburtsdatum" aria-label="Untersuchungen suchen" maxlength="60" autocomplete="off"></form>'
            . '<p class="sr-only" role="status" id="so-vg-sagen"></p><div id="so-vg-liste">' . self::vorgaengeListe($f, $erg) . '</div></section>';
    }

    /** Zahl, Tabelle und Seitenwahl der Vorgänge. */
    public static function vorgaengeListe(array $f, array $erg): string {
        $n = (int)$erg['gesamt'];
        $o = '<p class="muted">' . ($n === 1 ? '1 Untersuchung' : $n . ' Untersuchungen') . ($f['q'] !== '' ? ' zu „' . sono_h($f['q']) . '“' : '') . '</p>';
        if (!$erg['zeilen']) return $o . \PraxisherzModul::leer('bild', 'Keine Untersuchung für diese Auswahl.', $f['q'] !== '' && $f['zeit'] !== 'alle' ? '<a class="button secondary" href="' . sono_h(self::vgZiel($f, ['zeit' => 'alle', 'seite' => 1])) . '" data-so-vg="ueberall">In allen Zeiträumen suchen</a>' : '');
        $o .= '<div class="so-vg-scroll"><table class="so-vg-tabelle"><thead><tr><th>Datum</th><th>Patient</th><th>Geburtsdatum</th><th>Nr.</th><th>Untersuchung</th><th class="so-zahl">Bilder</th><th>Status</th></tr></thead><tbody>';
        foreach ($erg['zeilen'] as $s) {
            [$marke, $klasse] = self::MARKE[$s['status']] ?? ['', ''];
            if ($s['quelle'] === 'import') [$marke, $klasse] = ['Importiert', ''];
            elseif ($s['fehler'] !== '' && $s['status'] !== 'uebertragen') [$marke, $klasse] = ['Fehler', 'err'];
            $link = sono_h(self::u('/', ['id' => $s['id'], 'bereich' => 'alle']));
            $zeit = (int)max((int)$s['bilder_zeit'], (int)$s['erstellt']);
            $o .= '<tr><td class="so-vg-datum">' . date('d.m.Y', $zeit) . '</td><td class="so-vg-name"><a href="' . $link . '">' . sono_h($s['name'] !== '' ? $s['name'] : 'ohne Namen') . '</a></td><td data-t="geb. ">' . sono_h($s['geburtsdatum'] !== '' ? Studien::datumText($s['geburtsdatum']) : '')
                . '</td><td data-t="Nr. ">' . sono_h($s['nummer']) . '</td><td class="so-vg-art">' . self::artIco((string)$s['art']) . sono_h(Bausteine::ARTEN[$s['art']] ?? 'Sono') . '</td><td class="so-zahl" data-t="Bilder ">' . ((int)$s['bilder'] ?: '') . '</td><td>' . ($klasse === 'err' ? '<span class="tag err">' . sono_h($marke) . '</span>' : sono_h($marke)) . '</td></tr>';
        }
        $o .= '</tbody></table></div>';
        $seiten = (int)ceil($n / Studien::VORGAENGE_JE_SEITE);
        if ($seiten > 1) {
            $o .= '<nav class="so-vg-seiten" aria-label="Seiten">' . ($f['seite'] > 1 ? '<a class="button secondary" href="' . sono_h(self::vgZiel($f, ['seite' => $f['seite'] - 1])) . '" data-so-vg="neuere">Neuere</a>' : '')
                . '<span>Seite ' . (int)$f['seite'] . ' von ' . $seiten . '</span>' . ($f['seite'] < $seiten ? '<a class="button secondary" href="' . sono_h(self::vgZiel($f, ['seite' => $f['seite'] + 1])) . '" data-so-vg="aeltere">Ältere</a>' : '') . '</nav>';
        }
        return $o;
    }

    /** $oben: Die Meldung bleibt oben auf der Seite (als div rückt die Basis sie nicht in die Karte des abgeschickten Formulars). */
    public static function meldung(string $ok, string $fehler, bool $oben = false): string {
        return ($ok !== '' ? ($oben ? '<div class="notice" role="status">' . sono_h($ok) . '</div>' : '<p class="notice" role="status">' . sono_h($ok) . '</p>') : '') . ($fehler !== '' ? '<p class="error" role="alert">' . sono_h($fehler) . '</p>' : '');
    }

    /** Zeitangabe wie in allen Modulen (PraxisherzModul::wann): „heute 14:30“, „gestern 14:30“, „03.12. 14:30“, anderes Jahr „03.12.2025 14:30“. */
    public static function zeit(int $t, ?int $jetzt = null): string {
        $jetzt ??= time();
        $tag = date('Y-m-d', $t);
        return ($tag === date('Y-m-d', $jetzt) ? 'heute' : ($tag === date('Y-m-d', $jetzt - 86400) ? 'gestern' : date(date('Y', $t) === date('Y', $jetzt) ? 'd.m.' : 'd.m.Y', $t))) . ' ' . date('H:i', $t);
    }

    // ---- linke Spalte -------------------------------------------------------------------------------------------------------
    public static function spalte(string $bereich, array $liste, int $aktiv, array $zaehler, array $dienst, array $geraete): string {
        $o = '<aside class="vg-spalte" id="so-spalte"><div class="vg-kopf"><h2>Untersuchungen</h2><span class="vg-kopf-knoepfe">'
            . (!empty(self::$r['auftrag']) ? '<a class="ib haupt" id="so-plus" href="' . sono_h(self::u('/', ['neu' => 1])) . '" title="Neue Untersuchung" aria-label="Neue Untersuchung">' . self::ico('plus') . '</a>' : '')
            . '<a class="ib" href="' . sono_h(self::u('/', ['bereich' => $bereich])) . '" title="Liste aktualisieren" aria-label="Liste aktualisieren">' . self::ico('aktualisieren') . '</a></span></div>';
        $o .= '<div class="vg-reiter">';
        foreach (['offen' => 'Offen', 'fertig' => 'Erledigt'] as $b => $t) {
            $o .= '<a class="vg-tab' . ($b === $bereich ? ' on' : '') . '" href="' . sono_h(self::u('/', ['bereich' => $b])) . '"' . ($b === $bereich ? ' aria-current="page"' : '') . ($b === 'fertig' ? ' title="Erledigt in den letzten ' . Studien::LISTE_TAGE . ' Tagen"' : '') . '>' . $t . '<span class="n">' . (int)$zaehler[$b] . '</span></a>';
        }
        // Tippen filtert die Liste; Enter sucht auf dem Server in allen Untersuchungen (die Liste zeigt ohne Suche nur die letzten Tage).
        $o .= '</div><p class="vg-ablage">Ablage: <a href="' . sono_h(self::u('/', ['bereich' => 'alle'])) . '"' . ($bereich === 'alle' ? ' aria-current="page"' : '') . '>Letzte ' . Studien::LISTE_TAGE . ' Tage</a> · <a href="' . sono_h(self::u('/vorgaenge')) . '">Vorgänge</a></p>'
            . '<form method="get" action="' . sono_h(self::u('/')) . '" class="so-suchform" role="search"><input type="hidden" name="bereich" value="alle"><input type="search" name="q" id="so-suche" value="' . sono_h(self::$suche)
            . '" placeholder="Name oder Nummer suchen" title="Mit der Eingabetaste in allen Untersuchungen suchen" aria-label="Untersuchungen durchsuchen" maxlength="60"></form>'
            . ($geraete && !($dienst['laeuft'] && $dienst['bilder']) ? '<p class="error" role="alert">Der Empfang für die Sonogeräte läuft nicht, neue Bilder kommen nicht an (Einrichtung → Module → Sono).</p>' : '')
            . (self::$suche === '' ? '' : '<p class="so-tage">Suche in allen Untersuchungen · <a href="' . sono_h(self::u('/', ['bereich' => $bereich])) . '">Suche aufheben</a></p>') . '<div class="vg-liste" id="so-liste">';
        foreach ($liste as $s) {
            // Marke nur bei Fehlern; den normalen Stand sagen Farbstreifen und Untertext.
            $err = $s['fehler'] !== '' && $s['status'] !== 'uebertragen';
            $stand = $s['quelle'] === 'import' ? 'übernommen' : (['warteliste' => 'am Gerät', 'bilder' => (int)$s['bilder'] ? '' : 'Bilder da', 'befund' => 'Befund offen', 'uebertragen' => $bereich === 'fertig' ? '' : 'erledigt', 'abgebrochen' => 'abgebrochen'][$s['status']] ?? '');
            $text = (Bausteine::ARTEN[$s['art']] ?? 'Sono') . ' · ' . self::zeit((int)($s['bilder_zeit'] ?: $s['erstellt'])) . ((int)$s['bilder'] ? ' · ' . (int)$s['bilder'] . ((int)$s['bilder'] === 1 ? ' Bild' : ' Bilder') : '') . ($stand !== '' && !$err ? ' · ' . $stand : '');
            $o .= '<a class="vg-zeile ' . ($err ? 'rot' : (self::FARBE[$s['status']] ?? 'grau')) . ((int)$s['id'] === $aktiv ? ' aktiv' : '') . '" href="' . sono_h(self::u('/', ['id' => $s['id'], 'bereich' => $bereich])) . '" data-suche="'
                . sono_h(mb_strtolower($s['name'] . ' ' . $s['nummer'] . ' ' . ltrim((string)$s['nummer'], '0') . ' ' . ($s['geburtsdatum'] !== '' ? Studien::datumText($s['geburtsdatum']) : ''))) . '"><div class="vg-zeile-kopf"><span><strong>' . sono_h($s['name']) . '</strong><small>' . self::artIco((string)$s['art']) . sono_h($text) . '</small></span>' . ($err ? '<span class="tag err">Fehler</span>' : '') . '</div></a>';
        }
        if (!$liste) $o .= '<p class="vg-leer">' . (self::$suche !== '' ? 'Keine Untersuchung gefunden.' : ($bereich === 'offen' ? 'Keine offene Untersuchung.' : 'Keine Untersuchung in den letzten ' . Studien::LISTE_TAGE . ' Tagen.')) . '</p>';
        $o .= '<p class="vg-leer so-keintreffer" hidden>Hier nichts gefunden. Enter sucht in allen Untersuchungen.</p>';
        $o .= '</div>';
        if (!$geraete) $stand = 'Noch kein Sonogerät eingerichtet' . (self::$r['admin'] ?? false ? ' (Einstellungen → Sonogerät).' : '. Bitte den Admin fragen.');
        elseif (!($dienst['laeuft'] && $dienst['bilder'])) $stand = '';
        else $stand = count($geraete) === 1 ? 'Gerät „' . $geraete[0]['name'] . '“ · Empfang läuft' : count($geraete) . ' Geräte · Empfang läuft';
        return $o . ($stand !== '' ? '<p class="vg-leer">' . sono_h($stand) . '</p>' : '') . '</aside>';
    }

    /** Nachname und Vorname für die Karte „Mustermann, Max“: aus T2med, sonst aus „Nachname, Vorname“ oder das letzte Wort als Nachname. */
    public static function namensteile(array $s): array {
        if (trim((string)($s['nachname'] ?? '')) !== '') return [(string)$s['nachname'], (string)($s['vorname'] ?? '')];
        $name = trim(preg_replace('/\s+/u', ' ', (string)($s['name'] ?? '')) ?? '');
        if (str_contains($name, ',')) return array_map('trim', explode(',', $name, 2));
        // Namenszusätze gehören zum Nachnamen („Erika von der Beispiel“ → „von der Beispiel, Erika“).
        if (preg_match('/^(\S.*?) ((?:(?:von|vom|zu|zum|zur|van|der|den|de|di|da|del|la|le|ten|ter|el|al) )*\S+)$/iu', $name, $m) !== 1) return [$name, ''];
        return [$m[2], $m[1]];
    }

    // ---- Patientenkarte -------------------------------------------------------------------------------------------------------
    public static function patientKarte(array $s, string $knoepfe = ''): string {
        [$nach, $vor] = self::namensteile($s);
        $t2 = ($s['quelle'] ?? '') === 't2med' || ($s['kontext'] ?? '') !== '';
        $teile = array_filter([$s['geburtsdatum'] !== '' ? 'geb. ' . Studien::datumText($s['geburtsdatum']) : '', $s['nummer'] !== '' ? 'Nr. ' . $s['nummer'] : 'ohne Patientennummer']);
        // Bauteil der Basis (core_api 5): rot mit großem Herz bei Patienten aus T2med, Klick auf Herz oder Name öffnet die Akte
        // Entwurf A (14.12.2026): Farbe nach Quelle; mit Patientennummer öffnet ein Klick die Akte auch ohne Aufruf aus T2med.
        $quelle = $t2 ? 't2med' : (($s['quelle'] ?? '') === 'telefonbuch' ? 'telefonbuch' : '');
        $etikett = ['geraet' => 'Vom Gerät', 'import' => 'Übernommen', 'hand' => 'Von Hand'][$s['quelle'] ?? ''] ?? null;
        return \PraxisherzModul::patientKarte(['id' => 'patient-karte', 'name' => $s['name'], 'nachname' => $nach, 'vorname' => $vor, 'info' => implode(' · ', $teile), 't2med' => $t2, 'quelle' => $quelle,
            'akte' => (string)$s['nummer'] !== '', 'nummer' => (string)$s['nummer'], 'modul' => 'sono', 'csrf' => self::$csrf, 'geburtsdatum' => (string)$s['geburtsdatum'], 'vorgang' => (string)($s['id'] ?? '')] + ($t2 || $quelle !== '' || $etikett === null ? [] : ['etikett' => $etikett]), $knoepfe);
    }

    /**
     * Patientenwahl der Basis (Telefonbuch oder von Hand, Entwurf A; sono.js): auf der Startseite führt die Wahl zu „Neue Untersuchung“,
     * dort füllt sie Name, Geburtsdatum und Patientennummer.
     */
    public static function patientWahl(bool $imFormular): string {
        $ablage = sono_modul()->ohneAufrufBereit() ? 'Übertragung in T2med ohne Aufruf aus der Akte möglich, wenn Name, Geburtsdatum und Patientennummer zu genau einem Patienten passen.' : '';
        return '<div id="so-phwahl" class="pk-gleich" data-formular="' . ($imFormular ? '1' : '0') . '" data-neu="' . sono_h(self::u('/', ['neu' => 1])) . '"' . ($ablage !== '' ? ' data-ablage="' . sono_h($ablage) . '"' : '') . '></div>';
    }

    /** Adresse „Archiv des Patienten“: neueste Untersuchung, links alle seine Untersuchungen (auch ohne Untersuchung die leere Liste). */
    public static function archivZiel(array $p): string {
        $p += ['nummer' => '', 'name' => '', 'geburtsdatum' => '', 'id' => 0];
        $alle = array_values(array_filter(Studien::liste('alle', 1000), static fn(array $x): bool => Studien::gleicherPatient($x, $p)));
        $q = (string)($p['nummer'] !== '' ? $p['nummer'] : $p['name']);
        return $alle ? self::u('/', ['id' => $alle[0]['id'], 'bereich' => 'alle', 'q' => $q]) : self::u('/', ['bereich' => 'alle', 'q' => $q, 'liste' => 1, 'leer' => 1]);
    }

    /** Patientenkopf der Seite „Neue Untersuchung“ nach einem Aufruf aus T2med. */
    public static function neuKarte(array $patient): string {
        return self::patientKarte($patient + ['quelle' => 't2med'], '<a class="button pk-knopf pk-weg pk-symbol" href="' . sono_h(self::u('/', ['neu' => 1])) . '" title="Patient entfernen" aria-label="Patient entfernen">' . self::ico('loeschen') . '</a>');
    }

    // ---- neue Untersuchung -------------------------------------------------------------------------------------------------------
    public static function neu(?array $patient, array $geraete, int $vorwahl, string $art = ''): string {
        $o = '<section class="card" id="so-neu"><div class="so-kartenkopf"><h2>Neue Untersuchung</h2>'
            . ($patient ? '<a class="button secondary small mit-icon" id="so-archiv" href="' . sono_h(self::archivZiel($patient)) . '">' . self::ico('archiv') . 'Archiv des Patienten</a>' : '') . '</div><form method="post" action="' . sono_h(self::u('/')) . '" class="stack">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="anlegen">';
        if ($patient) $o .= '<input type="hidden" name="kontext" value="' . sono_h((string)$patient['kontext']) . '">';
        else {
            $o .= '<p class="hinweis" data-so-handtext>Am schnellsten: in T2med beim Patienten „Sono“ anklicken. Sonst oben suchen oder hier eintragen.</p>'
                . '<div class="so-felder" data-so-handfelder><label>Name<input name="name" required maxlength="160" placeholder="Vorname Nachname" autocomplete="off"></label><label>Geburtsdatum<input name="geburtsdatum" inputmode="numeric" placeholder="TT.MM.JJJJ" maxlength="10" autocomplete="off"></label>'
                . '<label for="so-neu-nummer">Patientennummer ' . self::hilfe('Die Nummer aus T2med. Nach der Patientennummer heißt der Ordner im Netzwerk, und über sie finden sich die Voruntersuchungen. Ohne Nummer landet die Untersuchung unter „ohne-Nummer“.') . '<input id="so-neu-nummer" name="nummer" inputmode="numeric" maxlength="32" autocomplete="off"></label></div>';
        }
        $o .= '<fieldset class="so-wahl"><legend>Untersuchung</legend><div class="chips">';
        foreach (Bausteine::ARTEN as $id => $name) $o .= '<label class="chip so-artchip"><input type="radio" name="art" value="' . $id . '" required' . ($id === $art ? ' checked' : '') . '>' . self::artIco($id) . sono_h($name) . '</label>';
        $o .= '</div></fieldset>';
        if (count($geraete) > 1) {
            $o .= '<fieldset class="so-wahl"><legend>Gerät</legend><div class="chips">';
            // $vorwahl -1: Arbeitsplatz ohne Vorwahl (z. B. Anmeldung) – das Gerät muss gewählt werden
            foreach ($geraete as $g) $o .= '<label class="chip"><input type="radio" name="geraet" value="' . (int)$g['id'] . '" required' . ((int)$g['id'] === $vorwahl ? ' checked' : '') . '>' . sono_h($g['name']) . '</label>';
            $o .= ($vorwahl === -1 ? '' : '<label class="chip"><input type="radio" name="geraet" value="0"' . ($vorwahl === 0 ? ' checked' : '') . '>Alle Geräte</label>') . '</div>'
                . ($vorwahl === -1 ? '<p class="hinweis">Bitte das Gerät wählen, an dem untersucht wird.</p>' : '') . '</fieldset>';
        } elseif ($geraete) $o .= '<input type="hidden" name="geraet" value="' . (int)$geraete[0]['id'] . '">';
        else $o .= '<p class="error" role="alert">Es ist noch kein Sonogerät eingerichtet. Der Auftrag wird angelegt, erscheint aber auf keinem Gerät.' . (self::$r['admin'] ?? false ? ' <a href="' . sono_h(self::u('/einstellungen', ['g' => 'neu'])) . '#geraete">Sonogerät einrichten</a>' : ' Bitte den Admin fragen.') . '</p>';
        return $o . '<p class="so-ed-fuss"><button class="primary mit-icon" type="submit">' . self::ico('senden') . 'Auf die Warteliste des Geräts</button></p></form></section>';
    }

    // ---- Befund -------------------------------------------------------------------------------------------------------
    private static function chip(string $organ, array $b, bool $an): string {
        return '<label class="chip' . ($b['a'] ? ' auff' : '') . '"><input type="checkbox" name="c[' . sono_h($organ) . '][]" value="' . sono_h($b['t']) . '"' . ($an ? ' checked' : '') . ($b['n'] ? ' data-n' : '') . ($b['a'] ? ' data-a' : '') . '>' . sono_h($b['t']) . '</label>';
    }

    /** Auswahl als Reihe runder Knöpfe (Radio); $leer = Beschriftung für „keine Angabe“ oder null. Klick auf den gewählten nimmt ihn zurück (sono.js). */
    private static function reihe(string $name, array $werte, string $ist, string $titel, ?string $leer = null, string $mehr = ''): string {
        $o = '<div class="so-reihe"><span>' . sono_h($titel) . '</span><div class="chips" role="radiogroup" aria-label="' . sono_h($titel) . '">';
        foreach (($leer !== null ? ['' => $leer] : []) + $werte as $w => $n) $o .= '<label class="chip"><input type="radio" name="' . sono_h($name) . '" value="' . sono_h((string)$w) . '"' . ((string)$w === $ist && ($leer !== null || $ist !== '') ? ' checked' : '') . ($leer === null ? ' data-frei' : '') . $mehr . '>' . sono_h($n) . '</label>';
        return $o . '</div></div>';
    }

    /** Messwert zum Eintragen; der Wert des Geräts steht zusätzlich in wg[…] („vom Gerät“ gilt, solange beide gleich sind). */
    private static function wertFeld(string $k, array $befund, array $vorwerte, string $organ = ''): string {
        // neben dem Namen des Abschnitts genügt der Rest („Niere rechts“ → „Länge“)
        $kurz = $organ === '' ? Messwerte::name($k) : trim((string)preg_replace(['/' . implode('|', array_map(static fn($w) => preg_quote($w, '/'), preg_split('/\s+/u', $organ) ?: ['-'])) . '|schilddrüse|rechts|links|abdominalis/iu', '/\(\s*\)/u', '/\s+/u', '/^\s*\((.*)\)\s*$/u'], ['', '', ' ', '$1'], Messwerte::name($k)));
        $zuletzt = isset($vorwerte[$k]) ? explode(' (', rtrim($vorwerte[$k], ')')) : null;
        $w = $befund['werte'][$k] ?? null;
        $g = $w && $w['g'];
        return '<label class="so-wert' . ($g ? ' geraet' : '') . '"><span class="so-eingabe"><input name="w[' . sono_h($k) . ']" value="' . sono_h($w['w'] ?? '') . '" inputmode="decimal" maxlength="12" autocomplete="off" aria-label="' . sono_h(Messwerte::name($k) . ' in ' . Messwerte::einheit($k)) . '">'
            . '<em>' . sono_h(Messwerte::einheit($k)) . '</em></span><small>' . sono_h($kurz) . ($g ? ' <span class="so-g" title="Vom Gerät übernommen">Gerät</span>' : '') . ($zuletzt ? ' <span title="Letzte Untersuchung ' . sono_h($zuletzt[1] ?? '') . '">zuletzt ' . sono_h($zuletzt[0]) . '</span>' : '') . '</small>'
            . ($g ? '<input type="hidden" name="wg[' . sono_h($k) . ']" value="' . sono_h($w['w']) . '">' : '') . '</label>';
    }

    /** Messwerte des Geräts mit unklarer Einheit: Rohwert zeigen; ein Klick auf die richtige Einheit trägt ihn unten ein (sono.js). */
    public static function einheitenFrage(array $befund, int $geraet): string {
        if (empty($befund['werte_offen'])) return '';
        $o = '';
        foreach ($befund['werte_offen'] as $k => $m) {
            $soll = Messwerte::einheit($k);
            $name = Messwerte::name($k);
            $o .= '<li><span><strong>' . sono_h($name) . '</strong> Gerät: ' . sono_h($m['wert']) . ($m['einheit'] === '' ? ' ohne Einheit' : ' „' . sono_h($m['einheit']) . '“') . '</span>';
            $frueher = $m['frueher'] === '' ? '' : '<button type="button" class="chip" data-einheit-ziel="' . sono_h($k) . '" data-einheit-wert="' . sono_h($m['frueher']) . '" title="' . sono_h($name . ' ' . trim($m['frueher'] . ' ' . $soll) . ' übernehmen') . '">frühere Messung: ' . sono_h(trim($m['frueher'] . ' ' . $soll)) . '</button>';
            if ($m['wahl']) {
                $o .= '<span class="chips">';
                foreach ($m['wahl'] as $w) {
                    $gemeint = $w['einheit'] !== '' ? $m['wert'] . ' ' . $w['einheit'] : 'Wert stimmt';
                    $wert = trim($w['wert'] . ' ' . $soll);
                    $text = $w['einheit'] === '' && $soll !== '' ? $wert : $gemeint . ($gemeint !== $wert && $w['einheit'] !== '' ? ' = ' . $wert : '');
                    $o .= '<button type="button" class="chip" data-einheit-ziel="' . sono_h($k) . '" data-einheit-wert="' . sono_h($w['wert']) . '" title="' . sono_h($name . ' ' . $wert . ' übernehmen') . '">' . sono_h($text) . '</button>';
                }
                $o .= $frueher . '</span>';
            } else $o .= '<span>Diese Einheit passt nicht. Bitte am Gerät nachsehen und selbst eintragen.</span>' . ($frueher !== '' ? '<span class="chips">' . $frueher . '</span>' : '');
            $o .= '</li>';
        }
        return '<section class="card so-einheiten" role="group" aria-label="Messwerte bestätigen"><h2>' . self::ico('warnung') . 'Messwerte bestätigen</h2><p>Die Einheit ist unklar. Diese Werte stehen noch nicht im Befund. Bitte die richtige anklicken.</p><ul>' . $o . '</ul>'
            . (self::$r['admin'] ?? false ? '<p class="hinweis">Kommt das immer wieder vor: <a href="' . sono_h(self::u('/einstellungen', ['mg' => $geraet])) . '#messwerte">Messwert fest zuordnen</a></p>' : '') . '</section>';
    }

    /** Kurztext eines Abschnitts in der Übersicht: grün „unauffällig“ oder Auffälliges und Herde als gelbe Marken. */
    public static function kurz(array $s, array $org, array $befund): string {
        $b = $befund['organe'][$org['id']] ?? ['c' => [], 't' => ''];
        $herde = Herde::amOrgan($befund, $org['id']);
        $c = Herde::ohneDoppelte($b['c'], $herde);
        $auff = Bausteine::auffaellig($org, $c);
        $normal = array_column(array_filter($org['bausteine'], static fn($x) => $x['n']), 't');
        if ($befund['lk'] === 'auff' && !$auff && preg_match('/lymphknoten/iu', $org['name'])) $auff[] = 'auffällig';
        $o = '';
        foreach ($auff as $t) $o .= '<span class="so-k auff">' . sono_h($t) . '</span>';
        foreach ($herde as $h) {
            $m = Herde::masseText($h);
            $st = Tirads::stufe($h);
            $o .= '<span class="so-k auff">' . sono_h(Herde::titel($h, $befund['herde']) . ' ' . ($m !== '' ? $m : '· heute ohne Maße') . ($st ? ' · EU-TIRADS ' . $st : '')) . '</span>';
        }
        $andere = array_values(array_diff($c, $auff, $normal));
        foreach ($andere as $t) $o .= '<span class="so-k">' . sono_h($t) . '</span>';
        if ($o === '' && $c) $o = '<span class="so-ok">' . sono_h(!array_diff($normal, $c) ? 'unauffällig' : implode(', ', $c)) . '</span>';
        $frei = trim((string)preg_replace('/\s+/u', ' ', $b['t']));
        if ($frei !== '') $o .= '<span class="so-frei">' . sono_h(mb_strlen($frei) > 70 ? mb_substr($frei, 0, 68) . ' …' : $frei) . '</span>';
        return $o !== '' ? $o : '<span class="so-leer">ohne Angabe</span>';
    }

    /** Organauswahl über der Übersicht: je Abschnitt ein Symbol, ein Klick öffnet seine Bausteine (Auffälliges zuerst). Nur, wenn mindestens drei Abschnitte ein eigenes Symbol haben. */
    private static function organwahl(array $s, array $vorlage, array $befund, string $auf): string {
        $symbole = array_map(static fn($o) => Bausteine::organSymbol($o['name']), $vorlage['organe']);
        if (count(array_filter($symbole)) < 3) return '';
        $o = '<div class="so-organwahl" role="group" aria-label="Organ wählen">';
        foreach ($vorlage['organe'] as $i => $org) {
            $kurz = self::kurz($s, $org, $befund);
            $stand = str_contains($kurz, 'so-k auff') ? ' auff' : (str_contains($kurz, 'so-leer') ? ' leer' : '');
            // Bild wie von vorn gesehen: die linke Niere ist gespiegelt
            $svg = $symbole[$i] === '' ? self::artIco($s['art'], 'ico') : self::ico($symbole[$i], 'ico' . ($symbole[$i] === 'niere' && preg_match('/links/iu', $org['name']) ? ' so-spiegel' : ''));
            $o .= '<button type="button" class="so-organ' . $stand . '" data-so-organwahl="' . sono_h($org['id']) . '" aria-expanded="' . ($auf === $org['id'] ? 'true' : 'false') . '" aria-controls="feld-' . sono_h($org['id']) . '" title="' . sono_h($org['name']) . ': Befund öffnen">' . $svg . '<span>' . sono_h(str_replace([' rechts', ' links'], [' re', ' li'], $org['name'])) . '</span></button>';
        }
        return $o . '</div>';
    }

    /** Ergebnis eines Herds: Volumen, Wachstum, Rückfragen und – für Schilddrüsenknoten bei eingeschaltetem Rechner – EU-TIRADS mit Vorschlag. Kommt nach jedem Speichern neu. */
    public static function herdErgebnis(array $s, array $vorlage, array $befund, array $h, ?array $einst = null): string {
        $einst ??= Tirads::einstellung();
        $name = array_column($vorlage['organe'], 'name', 'id')[$h['organ']] ?? '';
        $o = '';
        $v = Herde::volumen($h);
        $w = Herde::wachstum($h);
        if ($v !== null) $o .= '<p class="so-wuchs"><strong>' . sono_h(Herde::ml($v)) . '</strong>' . ($w ? ' <span class="tag ' . ($w['relevant'] ? 'warn' : 'ok') . '">' . sono_h($w['text']) . '</span>' : (is_array($h['vor']) ? ' <span class="hinweis">Vergleich nicht möglich (damals ohne alle drei Maße)</span>' : '')) . '</p>';
        $roh = Herde::unlesbar($h);
        if ($roh !== '') $o .= '<p class="so-pruefen">' . self::ico('warnung') . '<span>' . sono_h($roh) . '</span></p>';
        $frage = Herde::ungewoehnlich($s['art'], $h);
        if ($frage !== '') $o .= '<p class="so-pruefen">' . self::ico('warnung') . '<span>' . sono_h($frage) . '</span> <button type="submit" class="secondary small" name="best" value="' . $h['id'] . '">Stimmt so</button></p>';
        if (!Herde::schilddruese($s['art'], $h, $name)) return $o;
        $wann = static fn(?array $x): string => $x ? sono_h((string)$x['wer']) . ', ' . date('d.m.Y H:i', (int)$x['zeit']) : '';
        if (!$einst['an']) {
            if (is_array($h['tirads']) && empty($h['tirads']['gueltig']) && $h['hand'] === '') $o .= '<p class="so-pruefen">' . self::ico('warnung') . '<span>Der TIRADS-Rechner ist ausgeschaltet; die frühere Übernahme gilt nicht mehr. Bitte die Stufe von Hand wählen.</span></p>';
            return $o . ($h['hand'] !== '' ? '<p class="hinweis">Stufe ' . $h['hand'] . ' von Hand gewählt (' . $wann($h['hand_von']) . ').</p>' : '');
        }
        $e = Tirads::imBefund($vorlage, $befund, $h, $einst);
        $t = $h['tirads'];
        $gilt = is_array($t) && !empty($t['gueltig']);
        $o .= '<div class="so-tirads' . ($gilt ? ' gilt' : '') . '">';
        if (is_array($t) && !$gilt) $o .= '<p class="so-pruefen">' . self::ico('warnung') . '<span><strong>Geändert, bitte neu übernehmen.</strong> Die frühere Übernahme (EU-TIRADS ' . (int)$t['stufe'] . ', ' . sono_h($t['text']) . ') steht nicht mehr im Befund.</span></p>';
        if ($e['stufe']) {
            $o .= '<div class="so-stufe"><b class="s' . $e['stufe'] . '" aria-hidden="true">' . $e['stufe'] . '</b><div><strong>EU-TIRADS ' . $e['stufe'] . ($e['hand'] ? ' <span class="tag">von Hand gewählt</span>' : '') . '</strong>';
            if ($e['hand']) $o .= '<small>' . $wann($h['hand_von']) . ($e['errechnet'] ? ' · errechnet: ' . $e['errechnet'] . ' (' . sono_h(implode(', ', $e['gruende'])) . ')' : '') . '</small>';
            else $o .= '<small>weil ' . sono_h(implode(', ', $e['gruende'])) . '</small>';
            if ($e['vorschlag']) $o .= '<span>Vorschlag: <strong>' . sono_h($e['vorschlag']['text']) . '</strong></span><small>weil ' . sono_h($e['vorschlag']['grund']) . '</small>';
            $o .= '</div>';
            if ($gilt) $o .= '<span class="tag ok">übernommen von ' . $wann($t) . '</span>';
            elseif ($e['vorschlag']) $o .= '<button type="submit" class="primary mit-icon" name="tirads" value="' . $h['id'] . ':' . $e['kennung'] . '">' . self::ico('haken') . 'Übernehmen</button>';
            $o .= '</div>';
            // Der übernommene Vorschlag wurde im Procedere gelöscht oder geändert: hier sichtbar, mit einem Klick wieder da
            if ($gilt && $e['vorschlag'] && ($befund['proc_auto'] ?? '') === $t['text'] && !str_contains($befund['procedere'], $t['text'])) $o .= '<p class="so-pruefen">' . self::ico('warnung') . '<span>Der übernommene Vorschlag steht nicht mehr im Procedere.</span> <button type="submit" class="secondary small" name="tirads" value="' . $h['id'] . ':' . $e['kennung'] . '">Wieder eintragen</button></p>';
            // Mehrere Knoten: der dringlichste Vorschlag zählt; ist er noch nicht übernommen, steht es dabei
            foreach ($befund['herde'] as $x) {
                if ($x['id'] === $h['id'] || !$e['vorschlag'] || !empty($x['tirads']['gueltig']) || !Herde::schilddruese($s['art'], $x, array_column($vorlage['organe'], 'name', 'id')[$x['organ']] ?? '')) continue;
                $y = Tirads::imBefund($vorlage, $befund, $x, $einst);
                if ($y['vorschlag'] && $y['vorschlag']['rang'] > $e['vorschlag']['rang']) { $o .= '<p class="hinweis">Dringlicher ist ein anderer Herd: ' . sono_h(Herde::titel($x, $befund['herde']) . ' (' . ($x['organ'] === $h['organ'] ? 'hier' : (array_column($vorlage['organe'], 'name', 'id')[$x['organ']] ?? '')) . '): ' . $y['vorschlag']['text']) . '.</p>'; break; }
            }
        }
        $fehlt = $e['hand'] ? array_values(array_intersect($e['fehlt'], ['alle drei Maße', 'Lymphknoten'])) : $e['fehlt'];
        if ($e['widerspruch'] !== '') $o .= '<p class="so-pruefen">' . self::ico('warnung') . '<span>' . sono_h($e['widerspruch']) . '</span></p>';
        elseif ($fehlt) $o .= '<p class="hinweis">' . ($e['hand'] ? 'Für einen Vorschlag' : 'Für die Stufe') . ' fehlt noch: ' . sono_h(implode(', ', $fehlt)) . '.</p>';
        return $o . '<p class="hinweis so-quelle">' . ($einst['eigen'] ? '<strong>Werte der Praxis</strong> (Größen und Abstände weichen von der Leitlinie ab)' : 'Quelle: ' . Tirads::QUELLE) . '. <strong>Nur zum Testen, kein geprüftes Medizinprodukt.</strong> Die Entscheidung liegt bei Ihnen.</p></div>';
    }

    /** Ein Herd zum Ausfüllen: drei Maße, Lage, Vergleich mit der letzten Untersuchung, bei Schilddrüsenknoten die Merkmale. */
    private static function herdFeld(array $s, array $vorlage, array $org, array $befund, array $h, ?array $zuletzt, array $einst): string {
        $n = 'h[' . $h['id'] . ']';
        $o = '<div class="so-herd" data-herd="' . $h['id'] . '"><input type="hidden" name="' . $n . '[organ]" value="' . sono_h($h['organ']) . '"><input type="hidden" name="' . $n . '[art]" value="' . $h['art'] . '"><input type="hidden" name="' . $n . '[best]" value="' . sono_h($h['best']) . '">';
        $o .= '<div class="so-herdkopf"><strong>' . sono_h(Herde::titel($h, $befund['herde'])) . '</strong><span class="so-masse">';
        foreach (['a' => 'Erstes', 'b' => 'Zweites', 'c' => 'Drittes'] as $k => $wort) $o .= ($k !== 'a' ? '<i>×</i>' : '') . '<input name="' . $n . '[' . $k . ']" value="' . sono_h(Herde::feld($h, $k)) . '" inputmode="decimal" maxlength="10" autocomplete="off" aria-label="' . $wort . ' Maß in mm"' . '>';
        $o .= '<em>mm</em></span><button type="submit" class="ib" name="weg" value="' . $h['id'] . '" title="' . sono_h(Herde::name($h)) . ' entfernen" aria-label="' . sono_h(Herde::name($h)) . ' entfernen">' . self::ico('schliessen') . '</button></div>';
        // Vergleich: verknüpfter Herd der letzten Untersuchung
        $dort = array_values(array_filter($zuletzt['befund']['herde'] ?? [], static fn($x) => Herde::vergleichbar($x, $h)));
        $link = is_array($h['vor']) ? (string)$h['vor']['id'] : '';
        $fremd = $link !== '' && !in_array($link, array_column($dort, 'id'), true);   // verknüpft mit einer älteren Untersuchung („Befund übernehmen“)
        if (is_array($h['vor'])) {
            $v = Herde::volumen($h['vor']);
            $m = Herde::merkmale($h['vor'] + ['fnp' => '']);
            $o .= '<p class="hinweis so-damals">zuletzt ' . date('d.m.Y', (int)$h['vor']['zeit']) . ': <strong>' . sono_h(Herde::masseText($h['vor']) ?: 'ohne Maße') . '</strong>' . ($v !== null ? ' · ' . Herde::ml($v) : '') . ($m ? ' · ' . sono_h(implode(', ', $m)) : '') . (($h['vor']['stufe'] ?? 0) ? ' · EU-TIRADS ' . (int)$h['vor']['stufe'] : '') . '</p>';
        }
        if ($dort && ($link === '' || $fremd || count($dort) > 1)) {
            $o .= '<label class="so-verknuepft">Vergleichen mit <select name="' . $n . '[vor]"><option value="">neu, kein Vergleich</option>' . ($fremd ? '<option value="' . sono_h($link) . '" selected>' . sono_h(Herde::masseText($h['vor']) ?: 'ohne Maße') . ' (' . date('d.m.Y', (int)$h['vor']['zeit']) . ')</option>' : '');
            foreach ($dort as $x) $o .= '<option value="' . $x['id'] . '"' . ($x['id'] === $link ? ' selected' : '') . '>' . sono_h(trim(Herde::titel($x, $dort) . ' ' . $x['lage'] . ' ' . Herde::masseText($x)) . ' (' . date('d.m.Y', (int)$zuletzt['zeit']) . ')') . '</option>';
            $o .= '</select></label>';
        } else $o .= '<input type="hidden" name="' . $n . '[vor]" value="' . sono_h($link) . '">';
        $lagen = Herde::lagen($org['name']);
        if ($lagen) {
            if ($h['lage'] !== '' && !in_array($h['lage'], $lagen, true)) $lagen[] = $h['lage'];
            $o .= self::reihe($n . '[lage]', array_combine($lagen, $lagen), $h['lage'], 'Lage');
        } else $o .= '<div class="so-reihe"><span>Lage</span><input name="' . $n . '[lage]" value="' . sono_h($h['lage']) . '" maxlength="60" autocomplete="off" placeholder="z. B. Segment VI" aria-label="Lage"></div>';
        if (Herde::schilddruese($s['art'], $h, $org['name'])) {
            foreach (Herde::MERKMAL_NAMEN as $k => $titel) $o .= self::reihe($n . '[' . $k . ']', $k === 'kalk' ? ['nein' => 'nein', 'ja' => 'ja'] : Herde::MERKMALE[$k], $h[$k], $titel);
            // Rechner aus: Eine schon gesetzte Angabe bleibt sichtbar und änderbar
            if ($einst['an'] || $befund['lk'] !== '') $o .= self::reihe('lkh[' . $h['id'] . ']', Herde::LYMPH, $befund['lk'], 'Lymphknoten');
            if ($einst['an'] || $h['fnp'] !== '') $o .= '<div class="so-reihe"><span>Punktion</span><div class="chips"><input type="hidden" name="' . $n . '[fnp_da]" value="1"><label class="chip"><input type="checkbox" name="' . $n . '[fnp]" value="gutartig"' . ($h['fnp'] !== '' ? ' checked' : '') . '>früher gutartig</label></div></div>';
            $o .= self::reihe($n . '[hand]', ['2' => '2', '3' => '3', '4' => '4', '5' => '5'], $h['hand'], $einst['an'] ? 'Stufe von Hand' : 'EU-TIRADS');
        }
        return $o . '<div data-ergebnis="' . $h['id'] . '" aria-live="polite">' . self::herdErgebnis($s, $vorlage, $befund, $h, $einst) . '</div></div>';
    }

    /** Aufgeklappter Teil eines Abschnitts: Bausteine, freier Text, Herde. */
    public static function organFeld(array $s, array $vorlage, array $org, array $befund, ?array $zuletzt = null): string {
        $b = $befund['organe'][$org['id']] ?? ['c' => [], 't' => ''];
        $o = '<div class="chips">';
        $bekannt = [];
        foreach ($org['bausteine'] as $bs) { $o .= self::chip($org['id'], $bs, in_array($bs['t'], $b['c'], true)); $bekannt[] = $bs['t']; }
        foreach (array_diff($b['c'], $bekannt) as $alt) $o .= self::chip($org['id'], ['t' => $alt, 'n' => false, 'a' => false], true);   // Baustein aus einer früheren Fassung der Vorlage
        $o .= '</div><textarea name="t[' . sono_h($org['id']) . ']"' . (count($vorlage['organe']) === 1 ? ' data-zeilen="5"' : '') . ' rows="' . max(count($vorlage['organe']) === 1 ? 5 : 1, min(8, substr_count($b['t'], "\n") + 1)) . '" maxlength="1500" placeholder="Freier Text" aria-label="Freier Text zu ' . sono_h($org['name']) . '">' . sono_h($b['t']) . '</textarea>';
        $einst = Tirads::einstellung();
        foreach (Herde::amOrgan($befund, $org['id']) as $h) $o .= self::herdFeld($s, $vorlage, $org, $befund, $h, $zuletzt, $einst);
        $arten = Herde::arten($s['art'], $org['name']);
        if ($arten) {
            $o .= '<p class="so-dazu">';
            foreach ($arten as $i => $a) $o .= '<button type="submit" class="secondary small mit-icon" name="neu" value="' . sono_h($org['id'] . ':' . $a) . '" title="' . Herde::ARTEN[$a][0] . ' mit drei Maßen anlegen">' . self::ico('plus') . Herde::ARTEN[$a][0] . '</button>';
            $o .= '<span class="hinweis">mit drei Maßen, Volumen und Vergleich</span></p>';
        }
        return $o;
    }

    /** Leiste oben (haftet beim Rollen): Art, „Alles normal“, PDF, In die Akte, Akte und nächste. */
    private static function leiste(array $s, array $befund, string $hindernis): string {
        $frage = Studien::frage($s, $befund);
        $f = ' form="so-befund"';
        $o = '<div class="so-bar" id="so-bar"><input type="hidden"' . $f . ' name="aktion" value="befund"><button type="submit"' . $f . ' class="secondary so-nojs" name="aktion" value="befund">Speichern</button>'
            . '<details class="so-artwahl"><summary title="Untersuchungsart wechseln">' . self::artIco($s['art']) . '<span>' . sono_h(Bausteine::ARTEN[$s['art']] ?? 'Sono') . '</span></summary><form method="post" action="' . sono_h(self::u('/')) . '" class="so-arten">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="art"><input type="hidden" name="id" value="' . (int)$s['id'] . '">';
        foreach (Bausteine::ARTEN as $id => $name) $o .= '<button type="submit" name="art" value="' . $id . '"' . ($id === $s['art'] ? ' aria-pressed="true" disabled' : '') . '>' . self::artIco($id) . sono_h($name) . '</button>';
        $o .= '</form></details><button type="submit"' . $f . ' class="secondary mit-icon" id="so-normal" name="normal" value="1" title="Alle Abschnitte auf den Normalbefund setzen">' . self::ico('haken') . '<span>Alles normal</span></button>'
            . '<span class="so-stand" id="so-stand" role="status"></span><span class="so-bar-rechts"><a class="button secondary mit-icon" href="' . sono_h(self::u('/pdf/' . (int)$s['id'])) . '" target="_blank" rel="noopener" id="so-pdf" title="PDF ansehen">' . self::ico('pdf') . '<span>PDF</span></a>';
        $grund = $hindernis === '' ? '' : 'Ohne Übertragung an T2med abschließen? Das PDF bleibt hier und im Netzwerkordner.';
        $alles = trim($frage . ($frage !== '' && $grund === '' ? ' Trotzdem in die Akte?' : '') . ' ' . $grund);
        $mehr = ' data-so-senden data-grund="' . sono_h($grund) . '"' . ($alles !== '' ? ' data-frage="' . sono_h($alles) . '"' : '') . $f . ' type="submit" name="aktion"';
        if (Uebertragung::marke($s)->unklar(time())) return $o . '</span></div>';
        return $o . '<input type="hidden"' . $f . ' name="gesehen" id="so-gesehen" value="' . Studien::frageKennung($frage) . '">'
            . '<button class="secondary mit-icon"' . $mehr . ' value="' . ($grund === '' ? 'senden' : 'abschliessen') . '">' . self::ico($grund === '' ? 'senden' : 'haken') . '<span>' . ($grund === '' ? 'In die Akte' : 'Abschließen') . '</span></button>'
            . '<button class="primary mit-icon"' . $mehr . ' value="' . ($grund === '' ? 'senden' : 'abschliessen') . '-weiter">' . self::ico('weiter') . '<span>' . ($grund === '' ? 'Akte und nächste' : 'Abschließen und nächste') . '</span></button></span></div>';
    }

    /** Indikation und Schallbedingungen in einer Zeile (gehören über form= zum Befund). */
    public static function kopfFelder(array $vorlage, array $befund): string {
        $f = ' form="so-befund"';
        $schall = isset(Bausteine::SCHALL[$befund['schall'] ?? '']) ? $befund['schall'] : 'gut';
        $o = '<div id="so-indikation"><label for="so-indikation-text">Indikation</label><input' . $f . ' name="indikation" id="so-indikation-text" maxlength="' . Bausteine::INDIKATION_MAX . '" value="' . sono_h((string)($befund['indikation'] ?? '')) . '" placeholder="Warum wird untersucht?" autocomplete="off"><div class="chips">';
        foreach ($vorlage['indikation'] ?? [] as $iv) $o .= '<button type="button" class="chip" data-ind="' . sono_h($iv) . '">' . sono_h($iv) . '</button>';
        $o .= '</div></div><div id="so-schall"><span>Schall</span><div class="chips" role="radiogroup" aria-label="Schallbedingungen">';
        foreach (Bausteine::SCHALL as $wert => $name) $o .= '<label class="chip' . ($wert === 'gut' ? '' : ' auff') . '" title="Schallbedingungen: ' . sono_h($name) . '"><input' . $f . ' type="radio" name="schall" value="' . $wert . '"' . ($wert === $schall ? ' checked' : '') . '>' . ($wert === 'gut' ? 'gut' : 'eingeschränkt') . '</label>';
        return $o . '</div></div>';
    }

    /** Kennung dieser geöffneten Seite: Was sie zuletzt selbst gespeichert hat, gilt nicht als Änderung aus einem anderen Fenster (Studien::standPasst). */
    public static string $fenster = '';

    /** Hinweis an der Beurteilung: alte Stufe oder alte Maße im eigenen Text. */
    public static function beurteilungHinweis(array $befund): string {
        $t = Studien::veraltetText($befund);
        return $t === '' ? '' : '<p class="so-pruefen">' . self::ico('warnung') . '<span>' . sono_h($t) . '</span></p>';
    }

    /** Inhalt des Befund-Formulars: kurze Übersicht (eine Zeile je Abschnitt), Beurteilung, Procedere, Diagnosen, Leistung, Abschluss. */
    public static function befundFelder(array $s, array $vorlage, array $befund, array $vorwerte, string $hindernis, ?array $zuletzt = null, string $auf = ''): string {
        if (self::$fenster === '') self::$fenster = bin2hex(random_bytes(6));
        $o = self::csrfFeld() . '<input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="stand" id="so-befundstand" value="' . Studien::standKennung($s) . '"><input type="hidden" name="fenster" value="' . self::$fenster . '"><input type="hidden" name="mit_befund" value="1"><input type="hidden" name="fuer_art" value="' . $s['art'] . '"><input type="hidden" name="lk" id="so-lk" value="' . sono_h($befund['lk']) . '">';
        $wo = Bausteine::werteJeOrgan($vorlage, $befund);
        $o .= '<div id="so-einheiten">' . self::einheitenFrage($befund, (int)$s['geraet']) . '</div>';
        $o .= '<section class="card so-uebersicht" id="so-uebersicht"><div class="so-kartenkopf"><h2>Befund</h2><span class="hinweis">Organ oder Zeile anklicken, um etwas zu ändern</span></div>' . self::organwahl($s, $vorlage, $befund, $auf) . '<div class="so-zeilenraster">';
        foreach ($vorlage['organe'] as $org) {
            $id = sono_h($org['id']);
            $offen = $auf === $org['id'] || count($vorlage['organe']) === 1;   // ein einziger Abschnitt (freier Befund): das Textfeld steht gleich da
            $o .= '<div class="so-org' . ($offen ? ' auf' : '') . '" data-organ="' . $id . '"><div class="so-ozeile" id="organ-' . $id . '"><button type="button" class="so-okopf" aria-expanded="' . ($offen ? 'true' : 'false') . '" aria-controls="feld-' . $id . '"><b>' . sono_h($org['name']) . '</b><span class="so-okurz" data-kurz>' . self::kurz($s, $org, $befund) . '</span></button>';
            if (isset($wo[$org['id']])) {
                $o .= '<div class="so-werte">';
                foreach ($wo[$org['id']] as $k) $o .= self::wertFeld($k, $befund, $vorwerte, $org['name']);
                $o .= '</div>';
            }
            $o .= '</div><div class="so-feld" id="feld-' . $id . '" role="group" aria-label="' . sono_h($org['name']) . '">' . self::organFeld($s, $vorlage, $org, $befund, $zuletzt) . '</div></div>';
        }
        $o .= '</div>';
        if (isset($wo[''])) {
            $o .= '<div class="so-werte so-rest" aria-label="Weitere Messwerte">';
            foreach ($wo[''] as $k) $o .= self::wertFeld($k, $befund, $vorwerte);
            $o .= '</div>';
        }
        $o .= '</section><section class="card so-ende"><div class="so-kartenkopf"><h2><label for="so-beurteilung">Beurteilung</label></h2><p class="hinweis so-auto"><span id="so-autotext">' . ($befund['hand'] ? 'Ihr eigener Text bleibt stehen.' : 'Vorschlag aus dem Befund, frei änderbar.') . '</span> <button type="submit" class="secondary small mit-icon" id="so-auto" name="beu_neu" value="1"' . ($befund['hand'] ? '' : ' hidden') . '>' . self::ico('aktualisieren') . 'Wieder vorschlagen lassen</button></p></div>'
            . '<textarea name="beurteilung" id="so-beurteilung" rows="' . max(4, min(12, substr_count($befund['beurteilung'], "\n") + 3)) . '" maxlength="2000">' . sono_h($befund['beurteilung']) . '</textarea><textarea name="beu_auto" id="so-beu-auto" hidden aria-hidden="true" tabindex="-1">' . sono_h($befund['hand'] ? Bausteine::beurteilung($vorlage, $befund) : $befund['beurteilung']) . '</textarea><div id="so-beu-hinweis" aria-live="polite">' . self::beurteilungHinweis($befund) . '</div>';
        $damals = static fn(string $name, string $text): string => '<p class="so-damals" data-damals="' . $name . '"><span>zuletzt ' . date('d.m.Y', (int)$zuletzt['zeit']) . ': <q>' . nl2br(sono_h($text)) . '</q></span> <button type="submit" class="secondary small" name="' . $name . '" value="1">Übernehmen</button></p>';
        if ($zuletzt && !empty($zuletzt['befund']['hand']) && $zuletzt['befund']['beurteilung'] !== '' && $zuletzt['befund']['beurteilung'] !== $befund['beurteilung']) $o .= $damals('vor_beu', $zuletzt['befund']['beurteilung']);
        // Procedere: nie vorbelegt, Vorschläge nur zum Anklicken
        $o .= '<div class="organ"><strong><label for="so-procedere">Procedere</label></strong><div><input name="procedere" id="so-procedere" maxlength="' . Bausteine::PROCEDERE_MAX . '" value="' . sono_h((string)($befund['procedere'] ?? '')) . '" placeholder="leer = kein Procedere" autocomplete="off">';
        // Kontrollen mit Abstand stehen als Blasen an der Recall-Zeile, hier nur die übrigen Vorschläge
        $rest = Recall::vorschlaege($s['art'], $vorlage['procedere'])['rest'];
        if ($rest) $o .= '<div class="chips so-proc">';
        foreach ($rest as $pv) $o .= '<button type="button" class="chip" data-proc="' . sono_h($pv) . '">' . sono_h($pv) . '</button>';
        $o .= ($rest ? '</div>' : '') . ($zuletzt && $zuletzt['befund']['procedere'] !== '' && $zuletzt['befund']['procedere'] !== $befund['procedere'] ? $damals('vor_proc', $zuletzt['befund']['procedere']) : '') . self::recallZeile($s, $befund) . '</div></div>'
            . '<div class="organ"><strong>Diagnosen ' . self::hilfe('Diagnosen stehen an den Bausteinen (Seite „Bausteine“). Ist ein solcher Baustein gewählt oder ein Herd dieser Art angelegt, erscheint die Diagnose hier und geht mit dem Sono-Eintrag als gesicherte Diagnose an T2med. Eine Dauerdiagnose wird je Patient nur beim ersten Mal geschickt.') . '</strong><div id="so-dx">' . self::diagnosen($s, $befund) . '</div></div>';
        // Leistung: Kasse oder Privat, Ziffern vorbelegt und änderbar
        $l = ($befund['leistung'] ?? []) + ['art' => '', 'seite' => 're', 'text' => ''];
        $o .= '<div class="organ" id="so-leistung" data-kasse="' . sono_h($vorlage['leistung']['kasse']) . '" data-privat="' . sono_h($vorlage['leistung']['privat']) . '"><strong>Leistung '
            . self::hilfe('Kasse oder Privat wählen: Die Ziffern dieser Untersuchung werden vorbelegt und lassen sich hier ändern. Beim Übertragen gehen sie als Zeile „Leistung“ an T2med. Ohne Auswahl wird keine Leistung übertragen. Steht im Patientenverzeichnis, wie der Patient versichert ist, ist Kasse (auch HZV) oder Privat schon gewählt; ein Klick ändert es. Die Vorbelegung je Untersuchung steht unter „Bausteine“.') . '</strong><div>' . (!empty($befund['leistung_vor']) ? '<p class="hinweis" id="so-leistung-vor"><span class="tag warn">Wie zuletzt</span> Vorbelegt wie bei der letzten Untersuchung (' . sono_h(Bausteine::LEISTUNG_ARTEN[$l['art']] ?? '') . '). Bitte prüfen.</p>' : '') . self::leistungVerzeichnis((string)($befund['leistung_verz'] ?? ''), $l['art']) . '<input type="hidden" name="leistung_alt" value="' . sono_h($l['art']) . '"><div class="chips">';
        foreach (['' => 'keine'] + Bausteine::LEISTUNG_ARTEN as $wert => $name) $o .= '<label class="chip"><input type="radio" name="leistung_art" value="' . $wert . '"' . ($wert === $l['art'] ? ' checked' : '') . '>' . sono_h($name) . '</label>';
        $o .= '</div><div id="so-leistung-seite"' . ($l['art'] !== '' && str_contains((string)$vorlage['leistung'][$l['art']], '{seite}') ? '' : ' hidden') . '><div class="chips so-seite">';
        foreach (Bausteine::SEITEN as $wert => $name) $o .= '<label class="chip"><input type="radio" name="leistung_seite" value="' . $wert . '"' . ($wert === $l['seite'] ? ' checked' : '') . '>' . ($wert === 're' ? 'rechts' : 'links') . '</label>';
        $o .= (!empty($befund['leistung_seite_pruefen']) ? '<span class="tag warn" data-seite-pruefen>Seite bitte prüfen</span>' : '') . '</div></div><textarea name="leistung" id="so-leistung-text" rows="2" maxlength="' . Bausteine::LEISTUNG_MAX . '" placeholder="Leistungsziffern (erst Kasse oder Privat wählen)" aria-label="Leistungsziffern"' . ($l['art'] === '' ? ' hidden' : '') . '>' . sono_h($l['text']) . '</textarea>' . (($kasse = Weiter::kasse(sono_modul(), $s)) !== '' ? '<div class="so-weiter">' . $kasse . '</div>' : '') . '</div></div>';
        // Was in die Akte geht; Löschen bewusst hier unten, weit weg von den Knöpfen oben
        $o .= '<div class="so-abschluss" id="so-abschluss">';
        if ($hindernis === '') {
            $o .= '<span class="so-teile"><label><input type="checkbox" name="teile[]" value="pdf" checked' . ((int)$s['dok_ok'] ? ' disabled' : '') . '> PDF in die Akte' . ((int)$s['dok_ok'] ? ' (schon übertragen)' : '') . '</label><label><input type="checkbox" name="teile[]" value="eintrag" checked> Sono-Eintrag, Diagnosen und Procedere in die Akte</label></span>';
        }
        return $o . '<span class="so-knoepfe">' . self::untersuchungKnoepfe($s, true) . '</span></div></section>';
    }

    /**
     * Arbeitsfläche des Befunds. $mehr: 'zuletzt' => Studien::vorbefund(), 'mitte' => Voruntersuchungen und Vergleich (HTML), 'bilder' => Bilder,
     * 'vorschau' => HTML der Vorschau, 'auf' => aufgeklappter Abschnitt (ohne Skript nach „+ Knoten“).
     */
    public static function befundKarte(array $s, array $vorlage, array $befund, array $vorwerte, string $hindernis, array $mehr = []): string {
        $zuletzt = $mehr['zuletzt'] ?? null;
        $marke = Uebertragung::marke($s);
        $o = self::leiste($s, $befund, $hindernis);
        // Abgebrochen oder ohne Antwort von T2med: erst nachsehen; bis dahin gibt es „In die Akte“ nicht
        if ($marke->unklar(time())) $o .= '<section class="card so-nachsehen" role="group" aria-label="' . \PraxisherzMarke::FRAGE . '"><h2>' . \PraxisherzMarke::FRAGE . '</h2><p>' . sono_h(\PraxisherzMarke::HINWEIS) . ' Gemeint ist: ' . sono_h(implode(', ', $marke->unklar())) . '.</p>'
            . '<form method="post" action="' . sono_h(self::u('/')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="nachgesehen"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="stand" value="' . $marke->kennung() . '">'
            . '<button class="secondary" type="submit" name="wahl" value="ja">' . \PraxisherzMarke::JA . '</button> <button class="secondary" type="submit" name="wahl" value="nein">' . \PraxisherzMarke::NEIN . '</button></form></section>';
        elseif ($s['fehler'] !== '') $o .= '<p class="error">Letzter Versuch: ' . sono_h($s['fehler']) . '</p>';
        if ($hindernis !== '') $o .= '<p class="hinweis so-hindernis">' . self::ico('info') . sono_h($hindernis) . '</p>';
        $o .= '<div class="so-arbeit"><div class="card so-kopf" id="so-kopf">' . self::kopfFelder($vorlage, $befund) . '</div>';
        if (!empty($befund['vor'])) $o .= '<p class="hinweis so-vorbefund" id="so-vorbefund"><span class="tag warn">Vorbefund</span> Vorbelegt mit dem Befund vom <strong>' . date('d.m.Y', (int)$befund['vor']['zeit'])
            . '</strong>, bitte durchsehen. <a href="' . sono_h(self::u('/', ['id' => (int)$s['id'], 'vgl' => (int)$befund['vor']['id']])) . '#so-vergleich">Ansehen</a></p>';
        $o .= ($mehr['mitte'] ?? '') . self::bilderStreifen($s, $mehr['bilder'] ?? [], true);
        $o .= '<form method="post" action="' . sono_h(self::u('/')) . '" id="so-befund" data-id="' . (int)$s['id'] . '" data-ziel="' . sono_h(self::u('/befund')) . '" data-nicht-merken autocomplete="off">' . self::befundFelder($s, $vorlage, $befund, $vorwerte, $hindernis, $zuletzt, (string)($mehr['auf'] ?? '')) . '</form>' . self::untersuchungFormulare($s);
        if (isset($mehr['vorschau'])) $o .= '<details class="card so-vorschaukarte"><summary>Vorschau des PDF</summary><div id="so-vorschau">' . $mehr['vorschau'] . '</div></details>';
        return $o . '</div>';
    }

    /** Kasse oder Privat laut Verzeichnis: steht immer da, auch wenn anders gewählt ist (sono.js schaltet mit der Wahl um). */
    private static function leistungVerzeichnis(string $vers, string $art): string {
        if (!isset(Studien::VERSICHERUNG[$vers])) return '';
        [$soll, $name] = Studien::VERSICHERUNG[$vers];
        return '<p class="hinweis" id="so-leistung-verz" data-soll="' . $soll . '"><span class="tag ok" data-passt' . ($art === $soll ? '' : ' hidden') . '>laut Verzeichnis: ' . $name . '</span><span class="tag warn" data-anders' . ($art === $soll ? ' hidden' : '')
            . '>Im Verzeichnis steht: ' . $name . '</span></p>';
    }

    /** Vereinbarte Kontrolle für den Recall der Basis; folgt dem Procedere (nach jedem Speichern neu vom Server). */
    private static function recallZeile(array $s, array $befund): string {
        $z = Recall::feld(sono_modul(), $s, $befund);
        return '<div id="so-recall" data-stand="' . Recall::stand($z) . '">' . $z . '</div>';
    }

    /** Diagnosen des Befunds zum An- und Abwählen (wird nach jedem Speichern neu vom Server geholt). */
    public static function diagnosen(array $s, array $befund): string {
        $liste = Bausteine::diagnosen($s['art'], $befund);
        if (!$liste) return '<p class="hinweis">Keine – zu den gewählten Bausteinen ist keine Diagnose hinterlegt.</p>';
        $o = '';
        foreach ($liste as $d) {
            $seit = $d['rel'] === 'dauerhaft' ? Uebertragung::dauerSeit($s, $d['icd']) : 0;
            $o .= '<label class="check so-dx"><input type="hidden" name="dx_da[]" value="' . sono_h($d['icd']) . '"><input type="checkbox" name="dx[]" value="' . sono_h($d['icd']) . '" data-dx="' . sono_h($d['icd']) . '"' . ($d['an'] ? ' checked' : '') . '> ' . sono_h($d['text']) . ' <span class="tag">' . sono_h($d['icd']) . ' G' . (isset($d['seite']) ? ' ' . sono_h($d['seite']) : '') . '</span> <span class="tag' . ($d['rel'] === 'dauerhaft' ? ' ok' : '') . '">'
                . Bausteine::RELEVANZ[$d['rel']] . '</span>' . ($seit ? ' <small>seit ' . date('d.m.Y', $seit) . ' in T2med, wird nicht erneut geschickt</small>' : '') . '</label>';
        }
        return $o;
    }

    /** Fertiger Befund als Text (Vorschau des PDF, abgeschlossene Untersuchung, Voruntersuchung). */
    public static function befundText(array $text, bool $mitTitel = true): string {
        $o = $mitTitel ? '<h3>' . sono_h($text['titel']) . '</h3>' : '';
        if ($text['werte']) {
            $o .= '<dl class="so-wl">';
            foreach ($text['werte'] as [$n, $w]) $o .= '<div><dt>' . sono_h($n) . '</dt><dd>' . sono_h($w) . '</dd></div>';
            $o .= '</dl>';
        }
        foreach ($text['zeilen'] as [$n, $t]) $o .= '<p><b>' . sono_h($n) . ':</b> ' . sono_h($t) . '</p>';
        if ($text['beurteilung'] !== '') $o .= '<p class="so-beu"><b>Beurteilung:</b> ' . nl2br(sono_h($text['beurteilung'])) . '</p>';
        if (!empty($text['diagnosen'])) $o .= '<p><b>Diagnose:</b> ' . sono_h(implode('; ', $text['diagnosen'])) . '</p>';
        if (($text['procedere'] ?? '') !== '') $o .= '<p><b>Procedere:</b> ' . sono_h($text['procedere']) . '</p>';
        if (!empty($text['leistung'])) $o .= '<p><b>Leistung (' . sono_h($text['leistung']['art']) . '):</b> ' . sono_h($text['leistung']['text']) . '</p>';
        return $o;
    }

    /** Vorschau des PDF (Blatt) mit den gewählten Bildern. */
    public static function vorschau(\PraxisherzModul $k, array $s, array $befund, array $bilder): string {
        $p = $k->praxis();
        $o = '<div class="so-blatt"><b>' . sono_h($p['name'] !== '' ? $p['name'] : 'Praxis') . '</b>' . ($p['street'] . $p['city'] !== '' ? '<br><small>' . sono_h(trim($p['street'] . ' · ' . $p['city'], ' ·')) . '</small>' : '') . '<hr>';
        $o .= self::befundText(Bausteine::text($s['art'], $befund));
        $o = str_replace('</h3>', '</h3><p class="so-pat">' . sono_h($s['name'] . ($s['geburtsdatum'] !== '' ? ', geb. ' . Studien::datumText($s['geburtsdatum']) : '')) . ' · ' . date('d.m.Y', (int)($s['bilder_zeit'] ?: $s['erstellt'])) . '</p>', $o);
        $gewaehlt = array_filter($bilder, static fn($b) => (int)$b['pdf'] === 1);
        if ($gewaehlt) {
            $o .= '<div class="so-mini">';
            foreach ($gewaehlt as $b) $o .= '<img src="' . sono_h(self::u('/bild/' . (int)$b['id'], ['g' => 'k'])) . '" alt="Bild ' . (int)$b['nr'] . '" loading="lazy">';
            $o .= '</div>';
        }
        return $o . '</div>';
    }

    // ---- Bilder -------------------------------------------------------------------------------------------------------
    /** Ab dieser Zahl stehen die Bilder (auf breiten Fenstern) als Spalte neben dem Befund, darunter als Streifen darüber (Wunsch des Nutzers 22.12.2026). */
    public const VIELE_BILDER = 7;

    /** Bilder über bzw. neben dem Befund; die Klasse entscheidet nur über den Platz, das Formular daneben bleibt unberührt. */
    public static function bilderStreifen(array $s, array $bilder, bool $waehlbar): string {
        return str_replace('<section class="card so-seitenkarte"', '<section class="card so-bilder ' . (count($bilder) >= self::VIELE_BILDER ? 'viele' : ($bilder ? 'wenige' : 'keine')) . '" aria-label="Bilder"', self::bilderKarte($s, $bilder, $waehlbar));
    }

    public static function bilderKarte(array $s, array $bilder, bool $waehlbar, string $titel = 'Bilder', string $gruppe = 'a'): string {
        $n = count(array_filter($bilder, static fn($b) => (int)$b['pdf'] === 1));
        $warten = $gruppe === 'a' ? ' data-so-zahl="' . count($bilder) . '" data-so-quelle="' . sono_h(self::u('/bilder-zahl', ['id' => (int)$s['id']])) . '"' : '';
        $o = '<section class="card so-seitenkarte" id="so-bilder-' . $gruppe . '"' . $warten . '><div class="so-kartenkopf"><h2>' . sono_h($titel) . '</h2>' . ($waehlbar && $bilder ? '<span class="tag ok" id="so-zahl">' . $n . ' von ' . count($bilder) . ' im PDF</span><span class="hinweis">Klick = groß, Haken = im PDF (höchstens ' . Studien::MAX_PDF_BILDER . ')</span>' : '') . '</div>';
        if (!$bilder) return $o . '<p class="leerstand">' . ($s['status'] === 'warteliste' ? 'Noch keine Bilder. Der Patient steht auf der Warteliste des Geräts; die Bilder erscheinen hier von selbst.' : 'Keine Bilder.') . '</p></section>';
        $o .= self::fernHinweis($s, $bilder, self::u('/', ['id' => (int)$s['id']]));
        $o .= '<div class="so-raster" data-gruppe="' . $gruppe . '">';
        foreach ($bilder as $b) {
            $klein = self::u('/bild/' . (int)$b['id'], ['g' => 'k']);
            $o .= '<figure class="so-bild' . ((int)$b['pdf'] && $waehlbar ? ' an' : '') . ((int)($b['ausgelagert'] ?? 0) ? ' so-fern' : '') . '" data-bild="' . (int)$b['id'] . '" data-voll="' . sono_h(self::u('/bild/' . (int)$b['id'])) . '"' . ($b['film'] !== '' && !(int)($b['ausgelagert'] ?? 0) ? ' data-film="' . sono_h(self::u('/clip/' . (int)$b['id'] . '.mp4')) . '"' : '') . ' data-nr="' . (int)$b['nr'] . '">'
                . '<button type="button" class="so-gross" title="Bild ' . (int)$b['nr'] . ' groß ansehen" aria-label="Bild ' . (int)$b['nr'] . ' groß ansehen"><img src="' . sono_h($klein) . '" alt="" loading="lazy" width="' . max(1, (int)$b['breite']) . '" height="' . max(1, (int)$b['hoehe']) . '"></button>'
                . ($b['film'] !== '' ? '<span class="so-film" aria-hidden="true">' . self::ico('weiter') . '</span>' : '')
                . ($waehlbar ? '<button type="button" class="so-hk" role="checkbox" aria-checked="' . ((int)$b['pdf'] ? 'true' : 'false') . '" title="Ins PDF" aria-label="Bild ' . (int)$b['nr'] . ' ins PDF">' . self::ico('haken') . '</button>' : '')
                . '<figcaption>' . (int)$b['nr'] . ($b['film'] !== '' ? ' · Clip' : '') . '</figcaption></figure>';
        }
        return $o . '</div></section>';
    }

    /**
     * Hinweis über den Bildern, wenn große Dateien nur noch im Netzwerkordner liegen (hier dann nur die Vorschau): Knopf „Bilder holen“
     * bzw. – solange die Basis sie holt – eine Wartezeile, die sich selbst erneuert (sono.js).
     */
    public static function fernHinweis(array $s, array $bilder, string $zurueck): string {
        $fern = count(array_filter($bilder, static fn($b) => (int)($b['ausgelagert'] ?? 0) !== 0));
        if (!$fern) return '';
        $unterwegs = count(array_filter($bilder, static fn($b) => (int)($b['ausgelagert'] ?? 0) !== 0 && ($b['hol_job'] ?? '') !== ''));
        if ($unterwegs) return '<p class="hinweis so-fernzeile" data-so-holen="' . (int)$s['id'] . '" aria-busy="true">' . self::ico('aktualisieren') . ' ' . ($unterwegs === 1 ? 'Ein Bild wird' : $unterwegs . ' Bilder werden') . ' aus dem Netzwerkordner geholt …</p>';
        return '<form method="post" action="' . sono_h(self::u('/')) . '" class="so-fernzeile">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="holen"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="zurueck" value="' . sono_h($zurueck) . '">'
            . '<p class="hinweis">' . ($fern === 1 ? 'Ein Bild liegt' : $fern . ' Bilder liegen') . ' nur noch im Netzwerkordner – hier ist die kleine Vorschau zu sehen. '
            . self::hilfe('Ältere Bilder werden nach der eingestellten Zeit ausgelagert (Einrichtung → Übersichten), damit der Server nicht vollläuft. Mit „Bilder holen“ kommen sie in voller Größe zurück, zum Beispiel für den Vergleich.'
                . (($t = sono_modul()->fristen()->text('geholt', null, true)) === 'unbegrenzt' ? '' : ' Nach ' . $t . ' liegen sie von selbst wieder nur im Netzwerkordner.')) . '</p>'
            . '<button class="secondary mit-icon" type="submit">' . self::ico('herunter') . 'Bilder holen</button></form>';
    }

    // ---- Voruntersuchungen -------------------------------------------------------------------------------------------------------
    /** Voruntersuchungen als eine Zeile: jedes Datum öffnet mit einem Klick den Vergleich. */
    public static function vorher(array $s, array $vorher, int $vgl, string $bereich): string {
        if (!$vorher) return '';
        $o = '<nav class="so-vorher" id="so-vorher" aria-label="Voruntersuchungen"><span>Voruntersuchungen</span><ul class="so-vorliste">';
        foreach ($vorher as $v) {
            $o .= '<li' . ((int)$v['id'] === $vgl ? ' class="an"' : '') . '><a class="chip' . ((int)$v['id'] === $vgl ? ' an' : '') . '" title="Ansehen und vergleichen" href="' . sono_h(self::u('/', ['id' => $s['id'], 'vgl' => $v['id'], 'bereich' => $bereich])) . '#so-vergleich"><strong>' . date('d.m.Y', (int)($v['bilder_zeit'] ?: $v['erstellt'])) . '</strong> '
                . sono_h(Bausteine::ARTEN[$v['art']] ?? 'Sono') . ($v['quelle'] === 'import' ? ' (übernommen)' : '') . ' · ' . (int)$v['bilder'] . ' Bilder</a></li>';
        }
        $ohne = !array_filter($vorher, static fn($v) => $v['quelle'] !== 'import');
        return $o . '</ul>' . ($ohne ? '<span class="hinweis">Übernommene Bilder haben keinen Befundtext.</span>' : '') . '</nav>';
    }

    public static function vergleich(array $s, array $v, array $text, array $bilder, bool $uebernehmbar, string $bereich): string {
        $o = '<section class="card so-vergleich" id="so-vergleich"><div class="so-kartenkopf"><h2>Voruntersuchung vom ' . date('d.m.Y', (int)($v['bilder_zeit'] ?: $v['erstellt'])) . '</h2>'
            . '<a class="ib" href="' . sono_h(self::u('/', ['id' => $s['id'], 'bereich' => $bereich])) . '" title="Vergleich schließen" aria-label="Vergleich schließen">' . self::ico('schliessen') . '</a></div>';
        $leer = !$text['zeilen'] && !$text['werte'] && $text['beurteilung'] === '';
        $o .= '<div class="so-vgl-text">' . ($v['quelle'] === 'import' && $leer ? '<p class="hinweis">Übernommene Bilder ohne Befundtext.</p>' : self::befundText($text)) . '</div>';
        if ($bilder) {
            $o .= self::fernHinweis($v, $bilder, self::u('/', ['id' => (int)$s['id'], 'vgl' => (int)$v['id'], 'bereich' => $bereich]));
            $o .= '<div class="so-raster so-vgl-bilder" data-gruppe="b">';
            foreach ($bilder as $b) {
                $o .= '<figure class="so-bild' . ((int)($b['ausgelagert'] ?? 0) ? ' so-fern' : '') . '" data-bild="' . (int)$b['id'] . '" data-voll="' . sono_h(self::u('/bild/' . (int)$b['id'])) . '"' . ($b['film'] !== '' && !(int)($b['ausgelagert'] ?? 0) ? ' data-film="' . sono_h(self::u('/clip/' . (int)$b['id'] . '.mp4')) . '"' : '') . ' data-nr="' . (int)$b['nr'] . '">'
                    . '<button type="button" class="so-gross" title="Mit heute vergleichen" aria-label="Bild ' . (int)$b['nr'] . ' der Voruntersuchung groß ansehen"><img src="' . sono_h(self::u('/bild/' . (int)$b['id'], ['g' => 'k'])) . '" alt="" loading="lazy"></button>'
                    . ($b['film'] !== '' ? '<span class="so-film" aria-hidden="true">' . self::ico('weiter') . '</span>' : '') . '<figcaption>' . (int)$b['nr'] . '</figcaption></figure>';
            }
            $o .= '</div><p class="hinweis">Ein Bild anklicken: Es erscheint groß neben dem heutigen Bild.</p>';
        }
        if ($uebernehmbar) {
            $o .= '<form method="post" action="' . sono_h(self::u('/')) . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="uebernehmen"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="von" value="' . (int)$v['id'] . '">'
                . '<button class="secondary mit-icon" type="submit" data-frage="Den Befund der Voruntersuchung als Ausgangspunkt übernehmen? Die heutige Auswahl an den Abschnitten wird ersetzt; Messwerte, eigene Beurteilung und Procedere von heute bleiben.">' . self::ico('kopieren') . 'Befund als Ausgangspunkt übernehmen</button></form>';
        }
        return $o . '</section>';
    }

    // ---- abgeschlossene Untersuchung -------------------------------------------------------------------------------------------------------
    public static function fertig(array $s, array $text, bool $befundRecht, string $recall = ''): string {
        $o = '<section class="card" id="so-fertig"><div class="so-kartenkopf"><h2>Befund</h2><span class="tag ok">' . ($s['quelle'] === 'import' ? 'Übernommen' : 'Abgeschlossen am ' . date('d.m.Y', (int)$s['uebertragen'])) . '</span></div>';
        if ($s['quelle'] === 'import') {
            $o .= '<p class="hinweis">Diese Bilder stammen aus einem früheren Bilderordner und dienen dem Vergleich. Einen Befundtext gibt es dazu hier nicht.</p>';
            if ($s['vorname'] === '' && $s['nachname'] === '' || $s['geburtsdatum'] === '')
                return $o . '<p class="hinweis">Name oder Geburtsdatum fehlen. Sie werden ergänzt, sobald der Patient einmal aus T2med in Sono geöffnet wird (über die Patientennummer).</p></section>';
            if (!$befundRecht) return $o . '</section>';
            $arten = '';
            foreach (Bausteine::ARTEN as $a => $t) $arten .= '<option value="' . sono_h($a) . '">' . sono_h($t) . '</option>';
            return $o . '<form method="post" action="' . sono_h(self::u('/')) . '" class="so-abschluss">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="befund-uebernahme"><input type="hidden" name="id" value="' . (int)$s['id'] . '">'
                . '<label>Neuer Befund zu diesen Bildern <select name="art" required>' . $arten . '</select></label> <button class="mit-icon" type="submit">' . self::ico('bearbeiten') . 'Befund anlegen</button>'
                . '<p class="hinweis">Legt eine neue Untersuchung mit Kopien der Bilder an. Den Befund schreiben Sie dort wie gewohnt und übertragen ihn bei Bedarf an T2med (dafür den Patienten aus T2med in Sono öffnen).</p></form></section>';
        }
        $o .= '<div class="so-lesen">' . self::befundText($text) . '</div><p class="hinweis">' . sono_h(($s['kontext'] !== '' || $s['akte_weg'] !== '' ? 'An T2med übertragen' : 'Ohne T2med abgeschlossen') . ($s['uebertragen_von'] !== '' ? ' von ' . $s['uebertragen_von'] : '') . '.' . ($s['akte_weg'] !== '' ? ' ' . $s['akte_weg'] : '')) . '</p>' . $recall
            . '<div class="so-abschluss">' . self::untersuchungKnoepfe($s) . '<span class="so-knoepfe"><a class="button secondary mit-icon" href="' . sono_h(self::u('/pdf/' . (int)$s['id'])) . '" target="_blank" rel="noopener">' . self::ico('pdf') . 'PDF ansehen</a>';
        if ($befundRecht) {
            $o .= '<form method="post" action="' . sono_h(self::u('/')) . '" class="inline">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="oeffnen"><input type="hidden" name="id" value="' . (int)$s['id'] . '">'
                . '<button class="secondary mit-icon" type="submit" data-frage="Befund wieder öffnen? In T2med bleibt das bisherige Dokument stehen; beim erneuten Übertragen kommt ein weiteres dazu.">' . self::ico('rueckgaengig') . 'Wieder öffnen</button></form>';
        }
        return $o . '</span></div></section>';
    }

    /**
     * Knopf in der Patientenkarte einer Untersuchung: nur „Patient entfernen“ (Wunsch des Nutzers 11.12.2026, wie in den anderen Modulen:
     * der Patient verschwindet aus der Ansicht und aus dem Tab, die Untersuchung bleibt). Löschen und „Von der Warteliste nehmen“
     * stehen am Ende des Befunds.
     */
    public static function knoepfe(array $s, array $geraete, bool $befundRecht, string $bereich = 'offen'): string {
        return '<a class="button pk-knopf pk-weg pk-symbol" href="' . sono_h(self::u('/', ['bereich' => $bereich, 'liste' => 1])) . '" title="Patient entfernen (Untersuchung bleibt)" aria-label="Patient entfernen" data-so-weg>' . self::ico('loeschen') . '</a>';
    }

    /** Löschen (rot, mit Rückfrage) bzw. „Von der Warteliste nehmen“ als eigene Formulare am Ende des Befunds; $extern = Knopf steht in einem anderen Formular (form=). */
    public static function untersuchungKnoepfe(array $s, bool $extern = false): string {
        $form = static fn(string $aktion, string $inhalt): string => '<form method="post" action="' . sono_h(self::u('/')) . '" class="inline" id="so-' . $aktion . '">' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . (int)$s['id'] . '">' . $inhalt . '</form>';
        $o = '';
        if ($s['status'] === 'warteliste' && !empty(self::$r['auftrag'])) {
            $knopf = '<button class="secondary mit-icon" type="submit"' . ($extern ? ' form="so-abbrechen"' : '') . ' data-frage="Auftrag von der Warteliste nehmen?">' . self::ico('schliessen') . 'Von der Warteliste nehmen</button>';
            $o .= $extern ? $knopf : $form('abbrechen', $knopf);
        } elseif ($s['status'] !== 'warteliste' && !empty(self::$r['befund'])) {
            $knopf = '<button class="ib rot" type="submit"' . ($extern ? ' form="so-loeschen"' : '') . ' title="Untersuchung löschen" aria-label="Untersuchung löschen" data-loeschen="Untersuchung mit Bildern löschen?">' . self::ico('loeschen') . '</button>';
            $o .= $extern ? $knopf : $form('loeschen', $knopf);
        }
        return $o;
    }

    /** Die leeren Formulare zu untersuchungKnoepfe(…, true) – außerhalb des Abschluss-Formulars. */
    public static function untersuchungFormulare(array $s): string {
        $form = static fn(string $aktion): string => '<form method="post" action="' . sono_h(self::u('/')) . '" class="inline" id="so-' . $aktion . '" hidden>' . self::csrfFeld() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . (int)$s['id'] . '"></form>';
        if ($s['status'] === 'warteliste' && !empty(self::$r['auftrag'])) return $form('abbrechen');
        if ($s['status'] !== 'warteliste' && !empty(self::$r['befund'])) return $form('loeschen');
        return '';
    }

    /** Großansicht (ein Bild oder zwei nebeneinander); gefüllt vom Skript. */
    public static function dialog(): string {
        return '<dialog id="so-dialog" class="so-dialog" aria-label="Bild groß"><div class="so-dkopf"><span id="so-dtitel"></span><button type="button" class="ib" id="so-dzu" title="Schließen" aria-label="Schließen">' . self::ico('schliessen') . '</button></div>'
            . '<div class="so-dinhalt"><div class="so-dseite" data-seite="a"><p class="so-dname">Heute</p><div class="so-dbild"></div><p class="so-dnav"><button type="button" class="ib" data-schritt="-1" title="Vorheriges Bild" aria-label="Vorheriges Bild">' . self::ico('zurueck') . '</button><span></span><button type="button" class="ib" data-schritt="1" title="Nächstes Bild" aria-label="Nächstes Bild">' . self::ico('weiter') . '</button></p></div>'
            . '<div class="so-dseite" data-seite="b" hidden><p class="so-dname">Voruntersuchung</p><div class="so-dbild"></div><p class="so-dnav"><button type="button" class="ib" data-schritt="-1" title="Vorheriges Bild" aria-label="Vorheriges Bild">' . self::ico('zurueck') . '</button><span></span><button type="button" class="ib" data-schritt="1" title="Nächstes Bild" aria-label="Nächstes Bild">' . self::ico('weiter') . '</button></p></div></div></dialog>';
    }
}
