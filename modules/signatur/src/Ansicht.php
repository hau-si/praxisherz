<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/** HTML der Seite „Signatur“ (Basis-Rahmen, Karten und Knöpfe kommen von core.css). */
final class Ansicht {
    public static function kopf(string $base, string $csrf, string $rel = ''): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . sg_h($csrf) . '"><link rel="stylesheet" href="' . sg_h($base) . '/assets/style.css' . $v('style.css') . '">'
            . '<script src="' . sg_h($base) . '/assets/app.js' . $v('app.js') . '" defer></script><script src="' . sg_h($base) . '/assets/editor.js' . $v('editor.js') . '" defer></script>'
            . ($rel === '/einstellungen' ? '<script src="' . sg_h($base) . '/assets/stiftdaten.js' . $v('stiftdaten.js') . '" defer></script>' : '');
    }

    private static function datum(int $t): string { return $t > 0 ? date('d.m.Y H:i', $t) : '–'; }
    /** Zeit in Listen wie in allen Modulen: „heute 14:30“, „gestern 14:30“, „03.12. 14:30“. */
    private static function wann(int $t): string { sg_modul(); return $t > 0 ? \PraxisherzModul::wann($t) : '–'; }

    /** Seitenkopf wie in der Kasse: Start, Vorgänge, Editor und zuletzt Einstellungen (Zahnrad mit Text). */
    private static function kopfzeile(string $route, bool $darfVorlage, bool $admin, bool $darfVorgang = true, string $titel = ''): string {
        $link = static fn(string $ziel, string $text, string $r, string $icon = ''): string => '<a class="button ' . ($route === $r ? 'primary' : 'secondary') . ' mit-icon" href="' . sg_h(sg_basis()) . $ziel . '"' . ($route === $r ? ' aria-current="page"' : '') . '>' . $icon . $text . '</a>';
        $titel = $titel !== '' ? sg_h($titel) : ['/' => 'Unterschriften', '/vorgaenge' => 'Vorgänge', '/editor' => 'Editor', '/einstellungen' => 'Einstellungen'][$route];
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Signatur</p><h1>' . $titel . '</h1></div><nav class="start-tools" aria-label="Signatur">';
        if ($darfVorgang) $o .= $link('/', 'Start', '/', self::sym('start')) . $link('/vorgaenge', 'Vorgänge', '/vorgaenge', self::sym('liste'));
        if ($darfVorlage) $o .= $link('/editor', 'Editor', '/editor', self::sym('bearbeiten'));
        if ($darfVorlage || $admin) $o .= $link('/einstellungen', 'Einstellungen', '/einstellungen', self::sym('einstellungen'));
        return $o . '</nav></header>';
    }

    /** „Nachname, Vorname“ wie in Kasse und Dokumente. Nur mit Patientennummer: Ohne sie sind die Teile oft aus dem getippten Namen geraten, dann bleibt er, wie er ist. */
    private static function name(array $v): string {
        [$vor, $nach] = [trim((string)($v['vorname'] ?? '')), trim((string)($v['nachname'] ?? ''))];
        return (string)($v['nummer'] ?? '') !== '' && $vor !== '' && $nach !== '' ? $nach . ', ' . $vor : (string)$v['patient'];
    }

    /** Eine Zeile der Vorgangsliste mit Daten für die Filter (Art, Status, Suchtext). */
    private static function zeile(array $v, array $padNamen, string $csrfFeld, bool $darfVorgang, bool $versteckt = false): string {
        $h = 'sg_h';
        $abbrechbar = !in_array($v['status'], ['uebertragen', 'abgebrochen'], true);
        $stat = '<span class="' . self::statusKlasse($v['status']) . '">' . $h($v['status'] === 'uebertragen' && ($v['ablage'] ?? '') === 'personal' ? Ablage::STATI['personal'] : (Seite::STATI[$v['status']] ?? $v['status'])) . '</span>';
        if ($fehlt = in_array((int)$v['id'], self::$fehlt ??= Ablage::fehlt(), true)) $stat .= ' <span class="tag us-status err">Nicht in der Akte</span>';
        if ($v['meldung'] !== '') $stat .= '<div class="muted klein-text">' . $h($v['meldung']) . '</div>';
        if ($v['status'] === 'unterschrieben' && isset(Ablage::STATI[$v['ablage'] ?? ''])) $stat .= '<div class="muted klein-text">' . self::ablageText($v) . '</div>';
        if (($grund = self::ohnePad($v, $darfVorgang)) !== '') $stat .= '<div class="muted klein-text">' . $grund . '</div>';
        if ($v['status'] === 'wartet' && $v['kontext'] !== '' && !Seite::kontextGueltig($v)) $stat .= '<div class="muted klein-text">T2med-Verbindung abgelaufen: Das Ablegen braucht einen neuen Aufruf aus T2med.</div>';
        if (($v['kontakt_status'] ?? '') !== '') {
            $k = json_decode((string)$v['kontakt_neu'], true) ?: [];
            $was = implode(' und ', array_filter([($k['telefon'] ?? '') !== '' ? 'Telefon ' . $k['telefon'] : '', ($k['email'] ?? '') !== '' ? 'E-Mail ' . $k['email'] : '']));
            $stat .= '<div class="muted klein-text">' . ($v['kontakt_status'] === 'geschrieben' ? 'In T2med übernommen: ' : 'Für T2med vorgemerkt: ') . $h($was) . ($v['kontakt_status'] === 'fehler' ? ' – ' . $h((string)$v['kontakt_meldung']) : ($v['kontakt_status'] === 'karte' ? ' – steht an der Patientenkarte, solange es dort fehlt' : '')) . '</div>';
        }
        if (in_array($v['status'], ['unterschrieben', 'uebertragen'], true) && ($rv = Rechnungsversand::text($v)) !== '') $stat .= '<div class="muted klein-text">Rechnungsversand laut Patient: ' . $h($rv) . '</div>';
        $suche = mb_strtolower($v['patient'] . ' ' . self::name($v) . ' ' . $v['titel'] . ' ' . (Seite::ARTEN[$v['art']] ?? $v['art']));
        return '<tr' . ($versteckt ? ' hidden' : '') . ($fehlt ? ' data-akte="offen"' : (($v['ablage'] ?? '') === 'hand' ? ' data-akte="hand"' : '')) . ' data-art="' . $h($v['art']) . '" data-status="' . $h($v['status']) . '" data-archiv="' . ((int)($v['archiviert'] ?? 0) ? '1' : '0') . '" data-suche="' . $h($suche) . '"><td>' . $h(self::wann((int)$v['erstellt'])) . '</td><td><strong>' . $h(self::name($v)) . '</strong></td><td>' . $h($v['titel']) . ((int)($v['vorlage_version'] ?? 0) > 0 ? '<div class="muted klein-text">Fassung ' . (int)$v['vorlage_version'] . '</div>' : '') . '</td><td>'
            . $h($padNamen[(int)($v['pad_id'] ?? 0)] ?? '–') . '</td><td>' . $stat . '</td><td class="us-aktionen"><div>' . self::aktionen($v, $csrfFeld, $darfVorgang) . '</div></td></tr>';
    }

    /** Name des PCs an diesem Browser (für das Pad seines Arbeitsplatzes) und der Zusatz hinter der Fehlermeldung (fertiges HTML); von seite() bzw. public/index.php gesetzt. */
    private static string $platz = '';
    /** Vorgänge, die nicht in der Akte angekommen sind (Ablage::fehlt), je Seitenaufbau einmal gelesen. @var list<int>|null */
    private static ?array $fehlt = null;
    /** Zeitraum und Filter der Seite „Vorgänge“ (Seite::listenFilter); von public/index.php gesetzt. */
    public static ?array $filter = null;
    public static string $fehlerZusatz = '';

    /** Knopf mit Weg für Berechtigte, sonst „Bitte den Admin fragen.“ */
    private static function weg(bool $darf, string $ziel, string $text): string {
        return $darf ? '<a href="' . sg_h(sg_basis() . $ziel) . '">' . $text . '</a>' : 'Bitte den Admin fragen.';
    }

    /** Stand der Ablage in Worten; ohne Weg in die Akte mit Grund und nächstem Schritt (HTML). */
    private static function ablageText(array $v): string {
        if (Ablage::haengt($v)) return 'Die Kasse hat das Dokument seit über einer Stunde nicht abgelegt.';
        if ($v['ablage'] !== 'manuell' || $v['quelle'] === 'kasse') return sg_h(Ablage::STATI[$v['ablage']]);
        if ((string)($v['nummer'] ?? '') === '' && $v['kontext'] === '') return 'Nicht in der Akte, weil die Patientennummer fehlt. Bitte das PDF ansehen und in T2med ablegen.';
        if ((string)($v['geburtsdatum'] ?? '') === '' && sg_modul()->ohneAufruf()) return 'Nicht in der Akte, weil das Geburtsdatum fehlt. Bitte das PDF ansehen und in T2med ablegen.';
        return 'Nicht in der Akte: Die Ablage ohne Aufruf aus T2med war nicht eingeschaltet. ' . sg_modul()->ziel('t2med-zugang', 'signatur');
    }

    /** Warum ein wartender Vorgang nicht ans Pad kann (HTML; '' = geht oder betrifft ihn nicht). */
    private static function ohnePad(array $v, bool $darfVorgang): string {
        if (!$darfVorgang || !in_array($v['status'], ['wartet', 'fehler'], true) || Seite::padWahl($v, self::$platz)) return '';
        if ($v['art'] === Daten::ART) return 'Das Pad dafür gibt es nicht mehr. Bitte „Daten prüfen“ an der Patientenkarte neu starten.';
        return 'Kein Pad eingerichtet. ' . self::weg(sg_modul()->istAdmin(), '/einstellungen#pads', 'Pad einrichten');
    }

    /** „Ans Pad schicken“ in der Liste: ein Klick; ist kein Pad zugeordnet und kommen mehrere infrage, mit kleiner Auswahl davor. */
    private static function padKnopf(array $v, string $csrfFeld): string {
        $pads = Seite::padWahl($v, self::$platz);
        if (!$pads) return '';
        if (count($pads) === 1) return self::symbolKnopf($csrfFeld, 'am-pad', (int)$v['id'], self::sym('senden'), 'Ans Pad schicken', '');
        $o = '<form method="post" class="inline us-padwahl">' . $csrfFeld . '<input type="hidden" name="aktion" value="am-pad"><input type="hidden" name="id" value="' . (int)$v['id'] . '"><select name="pad_id" required aria-label="Pad wählen"><option value="">Pad wählen</option>';
        foreach ($pads as $p) $o .= '<option value="' . (int)$p['id'] . '">' . sg_h($p['name']) . '</option>';
        return $o . '</select><button class="ib" type="submit" title="Ans Pad schicken" aria-label="Ans Pad schicken">' . self::sym('senden') . '</button></form> ';
    }

    /** Ansicht eines Vorgangs ohne PDF: eingesetzter Text, wie er am Pad erscheint. */
    public static function dokument(array $v, bool $darfVorlage = false, bool $admin = false): string {
        $h = 'sg_h';
        $hinweis = in_array($v['status'], ['unterschrieben', 'uebertragen'], true)
            ? 'Unterschrieben am ' . self::datum((int)$v['unterschrieben']) . '. Das PDF wird gerade erzeugt; bitte gleich erneut öffnen.'
            : 'Noch nicht unterschrieben (' . (Seite::STATI[$v['status']] ?? $v['status']) . ').';
        return '<div class="us">' . self::kopfzeile('/vorgaenge', $darfVorlage, $admin, true, (string)$v['titel'])
            . '<p class="muted"><strong>' . $h(self::name($v)) . '</strong> · ' . $h($hinweis) . '</p><div class="card us-dokument">' . $h($v['text']) . '</div></div>';
    }

    /** Knöpfe zu einer Rückfrage an diesem Vorgang (Wert → Text); $stand = Kennung dessen, was die Person gerade sieht. */
    private static function antworten(string $csrfFeld, string $aktion, array $v, array $wahl, string $stand): string {
        $o = '<form method="post" class="inline">' . $csrfFeld . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . (int)$v['id'] . '"><input type="hidden" name="stand" value="' . sg_h($stand) . '">';
        foreach ($wahl as $w => $text) $o .= '<button class="secondary small" type="submit" name="wahl" value="' . sg_h($w) . '">' . sg_h($text) . '</button> ';
        return $o . '</form>';
    }

    /** Knöpfe zu einem Vorgang je nach Status. */
    private static function aktionen(array $v, string $csrfFeld, bool $darfVorgang): string {
        if (!$darfVorgang) return '';
        // Ansehen: unterschrieben = das PDF, sonst der Dokumenttext (neues Fenster).
        $pdf = in_array($v['status'], ['unterschrieben', 'uebertragen'], true);
        // Startseite und „Vorgänge“: alle Aktionen als runde Symbolknöpfe (docs/MODUL-GESTALTUNG.md).
        $o = '<a class="ib" href="' . sg_h(sg_basis() . '/ansehen/' . (int)$v['id']) . '" target="_blank" rel="noopener" title="' . ($pdf ? 'PDF ansehen' : 'Ansehen') . '" aria-label="' . ($pdf ? 'PDF ansehen' : 'Ansehen') . '">' . self::sym('ansehen') . '</a> ';
        $o .= self::druckKnopf($v, $pdf);
        if (in_array($v['status'], ['wartet', 'fehler'], true)) $o .= self::padKnopf($v, $csrfFeld);
        if ($v['status'] === 'am_pad' && $v['art'] !== Daten::ART) $o .= self::symbolKnopf($csrfFeld, 'vom-pad', (int)$v['id'], self::sym('rueckgaengig'), 'Vom Pad nehmen (bleibt offen)', '');
        if (in_array($v['kontakt_status'] ?? '', ['offen', 'fehler'], true) && in_array($v['status'], ['unterschrieben', 'uebertragen'], true)) $o .= self::knopf($csrfFeld, 'kontakt-uebernehmen', (int)$v['id'], 'Kontaktdaten in T2med übernehmen', 'secondary small', 'Telefon und E-Mail dieses Patienten in T2med ändern? Alle anderen Angaben bleiben unverändert.');
        if (($v['kontakt_status'] ?? '') === 'frage' && in_array($v['status'], ['unterschrieben', 'uebertragen'], true))
            $o .= '<span class="us-frage" role="group" aria-label="Kontaktdaten in T2med">' . '<small>' . sg_h((string)$v['kontakt_meldung']) . '</small>'
                . self::antworten($csrfFeld, 'kontakt-uebernehmen', $v, \PraxisherzKontaktFrage::ANTWORTEN, substr(hash('sha256', (string)$v['kontakt_frage']), 0, 16)) . '</span>';
        if (($v['ablage'] ?? '') === 'unklar' && $v['status'] === 'unterschrieben')
            $o .= '<span class="us-frage" role="group" aria-label="' . \PraxisherzMarke::FRAGE . '"><small><strong>' . \PraxisherzMarke::FRAGE . '</strong></small>'
                . self::antworten($csrfFeld, 'ablage-nachgesehen', $v, ['ja' => \PraxisherzMarke::JA, 'nein' => \PraxisherzMarke::NEIN], Ablage::marke($v)->kennung()) . '</span>';
        if ($v['status'] === 'unterschrieben' && (Ablage::haengt($v) || ($v['ablage'] ?? '') === 'fehler' || (($v['ablage'] ?? '') === 'manuell' && ($v['quelle'] === 'kasse' || $v['kontext'] !== '' || (string)($v['nummer'] ?? '') !== ''))))
            $o .= self::knopf($csrfFeld, 'ablage-erneut', (int)$v['id'], $v['quelle'] === 'personal' ? 'Erneut an Personal geben' : ($v['ablage'] === 'manuell' ? 'In die Akte' : 'Erneut ablegen'), 'secondary small');
        if ($v['status'] === 'unterschrieben' && $v['quelle'] !== 'personal' && (Ablage::haengt($v) || in_array($v['ablage'] ?? '', ['fehler', 'manuell'], true)))
            $o .= self::symbolKnopf($csrfFeld, 'ablage-hand', (int)$v['id'], self::sym('haken'), 'Schon von Hand in T2med abgelegt (nicht mehr melden)', '');
        if ($v['status'] === 'unterschrieben' && ($v['ablage'] ?? '') === 'hand') $o .= self::symbolKnopf($csrfFeld, 'ablage-erneut', (int)$v['id'], self::sym('rueckgaengig'), 'Doch nicht von Hand abgelegt: Vermerk zurücknehmen und erneut ablegen', 'Vermerk zurücknehmen?');
        if ($v['status'] === 'abgebrochen') $o .= self::knopf($csrfFeld, 'wiederaufnehmen', (int)$v['id'], 'Wieder aufnehmen', 'secondary small');
        if ($v['status'] === 'am_pad') return $o . self::symbolKnopf($csrfFeld, 'abbrechen', (int)$v['id'], self::sym('schliessen'), 'Unterschrift abbrechen', '', true);
        // Archivieren bzw. Zurückholen und Löschen (rot, mit Rückfrage).
        return $o . ((int)($v['archiviert'] ?? 0) ? self::symbolKnopf($csrfFeld, 'zurueckholen', (int)$v['id'], self::sym('rueckgaengig'), 'Aus dem Archiv zurückholen', '')
                : self::symbolKnopf($csrfFeld, 'archivieren', (int)$v['id'], self::sym('archiv'), 'Archivieren (bleibt unter „Vorgänge“)', ''))
            . self::symbolKnopf($csrfFeld, 'vorgang-loeschen', (int)$v['id'], self::sym('loeschen'), 'Löschen', 'Diesen Vorgang endgültig löschen?', true);
    }

    public static function seite(string $route, string $csrf, array $vorgaenge, array $vorlagen, bool $darfVorgang, bool $darfVorlage, ?string $meldung, ?string $fehler, ?array $bearbeite = null, ?array $pad = null, array $pads = [], ?array $aktuell = null, string $platz = ''): string {
        $h = 'sg_h';
        $csrfFeld = '<input type="hidden" name="praxisherz-csrf" value="' . $h($csrf) . '">';
        $admin = $pad !== null;
        self::$platz = $platz;
        self::$fehlt = null;
        $o = '<div class="us">' . self::kopfzeile($route, $darfVorlage, $admin, $darfVorgang);
        if ($meldung) $o .= '<p class="notice" role="status">' . $h($meldung) . '</p>';
        if ($fehler) $o .= '<p class="error" role="alert">' . $h($fehler) . (self::$fehlerZusatz !== '' ? ' ' . self::$fehlerZusatz : '') . '</p>';
        $padNamen = [];
        foreach ($pads as $p) $padNamen[(int)$p['id']] = $p['name'];

        if ($route === '/vorgaenge') return $o . self::vorgangsliste($csrfFeld, $vorgaenge, $padNamen, $darfVorgang) . '</div>';
        if ($route === '/editor') return $o . ($darfVorlage ? self::editor($csrfFeld, $vorlagen) : '') . '</div>';
        if ($route === '/einstellungen') {
            // Einstellungen nach Thema: core.js macht daraus „Themen links, Inhalt rechts“.
            $o .= '<div data-einst>';
            if ($admin) $o .= '<section class="einst-thema" id="g-pad" data-titel="Unterschriftenpad" data-symbol="pad">' . self::pads($csrfFeld, $pads) . self::pad($csrfFeld, $pad) . '</section>';
            if ($darfVorlage || $admin) $o .= self::einwilligungsZeit($csrfFeld);
            if ($darfVorlage || $admin) $o .= self::druckVorwahl($csrfFeld);
            if ($admin) $o .= self::ohneAkte() . self::stiftdaten($csrfFeld);
            $o .= '</div>';
            if (!$admin) $o .= '<section class="card"><p class="muted">Vorlagen bearbeiten Sie unter „Editor“. Pads richtet ein Admin ein.</p></section>';
            return $o . '</div>';
        }

        // Patientenkarte (Bauteil der Basis, docs/MODUL-GESTALTUNG.md) über die ganze Breite direkt unter dem Seitenkopf, wie in jedem Modul: ohne Patient mit Namensfeld, sonst Name groß,
        // Etikett „T2med“ mit Herz (bei Patienten aus T2med) und die Knöpfe „Zur Kasse“ (Übergabe aus der Kasse) und „Entfernen“.
        $kasse = function_exists('sg_modulPfad') && Uebergabe::kasseBereit() ? sg_modulPfad('kasse') : null;
        // Ohne Patienten aus T2med oder der Kasse: Patientenwahl der Basis (Telefonbuch oder von Hand, Entwurf A; app.js schaltet um).
        if ($darfVorgang) $o .= '<div class="pk-platz"><div id="n-phwahl" hidden' . (sg_modul()->ohneAufrufBereit() ? ' data-ablage="Ablage in T2med ohne Aufruf aus der Akte möglich, wenn Name, Geburtsdatum und Patientennummer zu genau einem Patienten passen."' : '') . '></div>';
        if ($darfVorgang) $o .= '<section class="patient-karte us-gewaehlt us-wartet" id="n-gewaehlt"' . ($kasse !== null ? ' data-kasse="' . $h($kasse) . '"' : '') . '><div class="pk-marke neutral" id="n-gewaehlt-marke">' . \PraxisherzModul::symbol('herz-voll', 'ico pk-herz') . \PraxisherzModul::symbol('person', 'ico pk-person') . '<span id="n-gewaehlt-quelle">Patient</span><small id="n-gewaehlt-akte" class="pk-akte-text" hidden>Akte öffnen</small></div>'
            . '<div class="pk-text"><div id="n-gewaehlt-anzeige" class="us-pk-anzeige" hidden><strong id="n-gewaehlt-name"></strong><span id="n-gewaehlt-info"></span></div>'
            . '<div id="n-patient-feld"><label for="n-patient" class="sr-only">Patient</label><input id="n-patient" name="patient" form="n-form" maxlength="80" required placeholder="Name des Patienten, z. B. Max Mustermann"></div></div>'
            . '<div class="pk-knoepfe"><a class="button primary pk-knopf" id="n-zur-kasse" href="#" hidden>' . self::sym('weiter') . '<span>Zur Kasse</span></a>' . \PraxisherzModul::patientWeg('Patient entfernen', 'id="n-gewaehlt-weg" hidden') . '</div></section></div>';

        // Unterschrieben, aber nicht in der Akte angekommen: auch hier sagen, mit einem Klick zu Grund und „Erneut ablegen“.
        if ($darfVorgang && ($n = count(self::$fehlt = Ablage::fehlt())) > 0) $o .= '<div class="us-akte-fehlt" role="status">' . self::sym('warnung') . '<span>' . $h(Seite::fehltText($n)) . '.</span><a class="button secondary" href="' . $h(sg_basis()) . '/vorgaenge?stand=akte">Ansehen</a></div>';

        // Linke Spalte: offene Vorgänge (wie die Liste der Kasse), rechts groß Patient und Dokumentauswahl.
        // Wie in der Kasse: die letzten Tage (7), neuester oben, unabhängig vom Status.
        // Vorgangsspalte wie in der Kasse: Reiter Offen | Erledigt, Zeile „Ablage: Archiv · Alle“, Suche, Chips nach Dokumentart; Filter wirken im Browser (app.js).
        $grenze = time() - 7 * 86400;
        $offene = array_values(array_filter($vorgaenge, fn($v) => (int)$v['erstellt'] >= $grenze));
        usort($offene, fn($x, $y) => ((int)$y['erstellt'] <=> (int)$x['erstellt']) ?: ((int)$y['id'] <=> (int)$x['id']));
        $offene = array_slice($offene, 0, 60);
        $gruppe = static fn(array $v): string => (int)($v['archiviert'] ?? 0) ? 'archiv' : (in_array($v['status'], ['unterschrieben', 'uebertragen', 'abgebrochen'], true) ? 'erledigt' : 'offen');
        $farbe = ['wartet' => 'gelb', 'am_pad' => 'blau', 'unterschrieben' => 'gruen', 'uebertragen' => 'gruen', 'fehler' => 'rot', 'abgebrochen' => 'grau'];
        $zahl = ['offen' => 0, 'erledigt' => 0, 'archiv' => 0];
        foreach ($offene as $v) $zahl[$gruppe($v)]++;
        $links = '<aside class="vg-spalte us-links" id="vg-spalte"><div class="vg-kopf"><h2>Vorgänge</h2><span class="vg-kopf-knoepfe"><a class="ib haupt vg-plus" href="' . $h(sg_basis()) . '/#n-form" title="Neuer Vorgang" aria-label="Neuer Vorgang">' . self::sym('plus') . '</a>'
            . '<a class="ib" href="' . $h(sg_basis()) . '/" title="Liste aktualisieren" aria-label="Liste aktualisieren">' . self::sym('aktualisieren') . '</a></span></div>'
            . '<div class="vg-reiter" role="tablist">';
        foreach (['offen' => 'Offen', 'erledigt' => 'Erledigt'] as $id => $text) {
            $links .= '<button type="button" class="vg-tab' . ($id === 'offen' ? ' on' : '') . '" role="tab" aria-selected="' . ($id === 'offen' ? 'true' : 'false') . '" data-vg-reiter="' . $id . '">' . $text
                . '<span class="n">' . $zahl[$id] . '</span></button>';
        }
        $links .= '</div><p class="vg-ablage">Ablage: <button type="button" data-vg-reiter="archiv" aria-pressed="false">Archiv</button> · <button type="button" data-vg-reiter="alle" aria-pressed="false">Alle</button></p><input type="search" id="vg-links-suche" placeholder="Name oder Dokument suchen" autocomplete="off" aria-label="Vorgänge durchsuchen">'
            . '<div class="vg-chips" role="group" aria-label="Dokumentart"><button type="button" class="vg-chip on" data-vg-art="" aria-pressed="true">Alle</button>';
        foreach (Seite::ARTEN as $k => $l) $links .= '<button type="button" class="vg-chip" data-vg-art="' . $h($k) . '" aria-pressed="false">' . $h(strtok($l, ' -') ?: $l) . '</button>';
        $links .= '</div><div class="vg-liste">';
        foreach ($offene as $v) {
            $links .= '<div id="v-' . (int)$v['id'] . '" class="vg-zeile us-vz ' . (in_array((int)$v['id'], self::$fehlt ?? [], true) ? 'rot' : ($farbe[$v['status']] ?? 'grau')) . ($v['status'] === 'am_pad' ? ' am-pad aktiv' : '') . '" data-status="' . $h($v['status']) . '" data-gruppe="' . $gruppe($v) . '" data-art="' . $h($v['art']) . '"'
                . ' data-suche="' . $h(mb_strtolower($v['patient'] . ' ' . self::name($v) . ' ' . $v['titel'])) . '"' . ($gruppe($v) === 'offen' ? '' : ' hidden') . ($v['quelle'] === 'kasse' ? ' data-ref="' . $h((string)$v['quelle_ref']) . '"' : '') . '>'
                . '<div class="vg-zeile-kopf"><span><strong>' . $h(self::name($v)) . '</strong><small>' . $h($v['titel']) . ' · ' . $h(self::wann((int)$v['erstellt'])) . (in_array($v['status'], ['wartet', 'am_pad', 'fehler'], true) ? '' : ' · ' . $h(mb_strtolower(self::STATUS_KURZ[$v['status']] ?? $v['status']))) . '</small>' . (($v['kontext'] ?? '') !== '' ? ' ' . \PraxisherzModul::t2medMarke() : '') . '</span>'
                // Marke nur, wo etwas zu tun oder im Gang ist; „wartet“ sagt schon der Reiter „Offen“.
                . (in_array($v['status'], ['am_pad', 'fehler'], true) ? '<span class="' . self::statusKlasse($v['status']) . '">' . $h(self::STATUS_KURZ[$v['status']]) . '</span>' : '') . '</div>'
                . ($v['meldung'] !== '' ? '<small>' . $h($v['meldung']) . '</small>' : '')
                . ($v['status'] === 'unterschrieben' && ((($v['ablage'] ?? '') === 'manuell' && $v['quelle'] !== 'kasse') || in_array($v['ablage'] ?? '', ['fehler', 'hand', 'unklar'], true) || Ablage::haengt($v)) ? '<small>' . self::ablageText($v) . '</small>' : '')
                . (($grund = self::ohnePad($v, $darfVorgang)) !== '' ? '<small>' . $grund . '</small>' : '')
                // Live-Vorschau des Pads (Vorschlag A): app.js lädt Bild und Stand alle 2 s.
                . ($v['status'] === 'am_pad' ? '<div class="us-padvorschau" data-vorschau="' . $h(sg_basis() . '/pad-vorschau/' . (int)$v['id']) . '"><img alt="Was der Patient gerade am Pad sieht" hidden><div class="us-pv-stand muted klein-text"><span class="us-pv-punkt"></span><span class="us-pv-text">Pad wird verbunden …</span></div>'
                    . ($darfVorgang ? '<div class="us-pv-tasten" data-pad-tasten="' . (int)$v['id'] . '"><button type="button" class="button mit-icon" data-pad-taste="zurueck" title="Am Pad eine Seite zurück">' . self::sym('zurueck') . ' Zurück</button>'
                        . '<button type="button" class="button mit-icon" data-pad-taste="weiter" title="Am Pad eine Seite weiter – für den Patienten blättern">Weiter ' . self::sym('weiter') . '</button></div>' : '') . '</div>' : '')
                . '<div class="vg-fuss"><span class="vg-aktionen">' . self::aktionen($v, $csrfFeld, $darfVorgang) . '</span></div></div>';
        }
        $links .= '</div><p class="vg-leer" id="vg-links-leer"' . ($zahl['offen'] ? ' hidden' : '') . '>' . ($offene ? 'Keine Vorgänge in dieser Ansicht.' : 'Keine Vorgänge in den letzten Tagen. Rechts einen neuen anlegen.') . '</p>'
            . '<p class="muted klein-text">Letzte 7 Tage · <a href="' . $h(sg_basis()) . '/vorgaenge">Alle in „Vorgänge“</a></p></aside>';
        $rechts = '';
        // Erklärungen für Team und Praktikum kommen nur über das Modul Personal, Auskunft an Angehörige nur über das Verzeichnis: nicht in die Auswahl für Patienten.
        $aktive = array_values(array_filter($vorlagen, fn($v) => (int)$v['aktiv'] && !in_array($v['art'], Seite::NUR_AUFTRAG, true)));
        if ($darfVorgang) {
            // Dokumentliste (Wunsch des Nutzers, wie im Fax): Suche nach Namensteilen, Favoriten oben, zuletzt gewählte, Gruppen als Filter.
            usort($aktive, fn($x, $y) => ((int)$y['favorit'] <=> (int)$x['favorit']) ?: strcasecmp((string)$x['titel'], (string)$y['titel']));
            $zuletzt = Seite::zuletzt();
            $festId = Seite::festeVorlageId();
            $vorwahl = $zuletzt[0] ?? (int)($aktive[0]['id'] ?? 0);
            // Entwurf A (Wahl des Nutzers 19.12.2026, wie im Fragebogen): Abschnitte zum Aufklappen – Favoriten zuerst, dann je Gruppe –,
            // Symbol und Farbe je Vorlage; rechts die Spalte mit Pad, Druck und dem Knopf. Favoriten stehen nur im Abschnitt Favoriten (app.js verschiebt beim Stern).
            $fassungen = [];
            foreach ($aktive as $v) if ((string)$v['sprache'] !== 'de' && (int)$v['original'] > 0) $fassungen[(int)$v['original']][] = $v;
            $zeilen = [];
            $favoriten = false;
            foreach ($aktive as $v) {
                if ((string)$v['sprache'] !== 'de' && isset(array_flip(array_map('intval', array_column($aktive, 'id')))[(int)$v['original']])) continue;
                $gr = Seite::gruppenVon($v);
                $fav = (int)$v['favorit'] === 1;
                $favoriten = $favoriten || $fav;
                $heim = 'g:' . ($gr[0] ?? 'Ohne Gruppe');
                $zeilen[$fav ? 'fav' : $heim] ??= '';
                $zeilen[$fav ? 'fav' : $heim] .= '<div class="us-dokzeile" data-name="' . $h(mb_strtolower((string)$v['titel'])) . '" data-gruppen="' . $h(mb_strtolower(implode('|', $gr))) . '" data-heim="' . $h($heim) . '"' . ($fav ? ' data-fav="1"' : '') . '>'
                    . '<label class="us-dok"><input type="radio" name="vorlage_id" value="' . (int)$v['id'] . '" data-art="' . $h($v['art']) . '" data-titel="' . $h($v['titel']) . '"' . ((int)$v['id'] === $vorwahl ? ' checked' : '')
                    . (($ls = Seite::leistungsSchluessel($v)) !== '' ? ' data-leistungen="' . $h($ls) . '"' : '') . ((int)$v['id'] === $festId ? ' data-standard="1"' : '') . (Seite::fuerLabor($v) ? ' data-labor="1"' : '')
                    . ' data-original="' . ((int)$v['original'] ?: (int)$v['id']) . '"' . ((int)$v['ablauf'] ? ' data-ablauf="1"' : '') . '>' . self::vorlageSymbol(Seite::aussehen($v)) . '<span><strong>' . $h($v['titel']) . '</strong>'
                    // Die Gruppe steht schon über dem Abschnitt; nur bei den Favoriten (und bei mehreren Gruppen) steht sie an der Zeile (style.css).
                    . '<span class="muted klein-text' . (count($gr) < 2 ? ' us-gr' : '') . '">' . $h($gr ? implode(' · ', $gr) : (Seite::ARTEN[$v['art']] ?? $v['art'])) . '</span>'
                    . ((string)$v['sprache'] !== 'de' ? '<span class="muted klein-text">' . $h(Seite::SPRACHEN[$v['sprache']] ?? $v['sprache']) . '</span>' : '') . '<span class="us-gueltig" hidden></span></span></label>'
                    . (isset($fassungen[(int)$v['id']]) ? '<select class="us-sprache" data-fuer="' . (int)$v['id'] . '" aria-label="Sprache: ' . $h($v['titel']) . '"><option value="' . (int)$v['id'] . '">Deutsch</option>'
                        . implode('', array_map(fn($f) => '<option value="' . (int)$f['id'] . '">' . $h(Seite::SPRACHEN[$f['sprache']] ?? $f['sprache']) . '</option>', $fassungen[(int)$v['id']])) . '</select>' : '')
                    . '<button type="button" class="us-stern' . ($fav ? ' an' : '') . '" data-favorit="' . (int)$v['id'] . '" aria-pressed="' . ($fav ? 'true' : 'false') . '" title="' . ($fav ? 'Favorit entfernen' : 'Als Favorit oben anzeigen') . '" aria-label="Favorit: ' . $h($v['titel']) . '">' . self::sym('stern') . '</button></div>';
            }
            // Reihenfolge: Favoriten, die festen Gruppen, weitere Gruppen nach Namen, zuletzt „Ohne Gruppe“. Der Abschnitt Favoriten ist immer da (leer versteckt), damit der Stern verschieben kann.
            $namenAbschnitte = ['fav'];
            foreach (Seite::alleGruppen($aktive) as $g) $namenAbschnitte[] = 'g:' . $g;
            foreach (array_keys($zeilen) as $n) if (!in_array($n, $namenAbschnitte, true)) $namenAbschnitte[] = $n;
            $gewaehlt = '';
            foreach ($zeilen as $n => $inhalt) if (str_contains($inhalt, ' checked')) $gewaehlt = $n;
            $opt = '';
            foreach ($namenAbschnitte as $n) {
                $inhalt = $zeilen[$n] ?? '';
                if ($inhalt === '' && $n !== 'fav') continue;
                $fav = $n === 'fav';
                $auf = $fav || !$favoriten || $n === $gewaehlt;
                $opt .= '<details class="us-abschnitt' . ($fav ? ' fav' : '') . '" data-us-abschnitt="' . $h($n) . '"' . ($auf ? ' open' : '') . ($inhalt === '' ? ' hidden' : '') . '><summary>' . self::sym($fav ? 'stern-voll' : 'ordner')
                    . '<span>' . ($fav ? 'Favoriten' : $h(substr($n, 2))) . '</span><small data-us-zahl>' . substr_count($inhalt, 'class="us-dokzeile"') . '</small></summary><div class="us-abschnitt-liste" data-us-liste>' . $inhalt . '</div></details>';
            }
            $namen = array_column($aktive, 'titel', 'id');
            $zl = '';
            foreach ($zuletzt as $zid) if (isset($namen[$zid])) $zl .= '<button type="button" class="us-chip" data-waehle="' . $zid . '">' . $h($namen[$zid]) . '</button>';
            $werkzeug = '<div class="us-dokwerkzeug"><input type="search" id="dok-suche" placeholder="Vorlage suchen" aria-label="Vorlage suchen" autocomplete="off">'
                . ($zl !== '' ? '<div class="us-chips us-zuletzt"><span class="muted klein-text">Zuletzt:</span>' . $zl . '</div>' : '') . '</div>';
            $padOpt = '';
            $aktivePads = array_values(array_filter($pads, fn($p) => (int)$p['aktiv']));
            if (count($aktivePads) > 1) {
                // Vorwahl: das Pad, dessen Arbeitsplatz wie dieser PC heißt (Praxisherz-Agent), sonst im Browser das zuletzt gewählte (app.js).
                $hier = array_values(array_filter($aktivePads, fn($p) => $platz !== '' && mb_strtolower(trim((string)$p['arbeitsplatz'])) === mb_strtolower(trim($platz))));
                $padOpt = '<label for="n-pad">Pad (Arbeitsplatz)</label><select id="n-pad" name="pad_id" required><option value="">Bitte wählen</option>';
                foreach ($aktivePads as $p) $padOpt .= '<option value="' . (int)$p['id'] . '"' . (count($hier) === 1 && (int)$hier[0]['id'] === (int)$p['id'] ? ' selected' : '') . '>' . $h($p['name'] . ($p['arbeitsplatz'] !== '' ? ' (' . $p['arbeitsplatz'] . ')' : '')) . '</option>';
                $padOpt .= '</select>';
            }
            if (!$aktivePads) $padOpt = '<p class="notice warn">Es ist kein Unterschriftenpad eingerichtet; der Vorgang wartet dann nur in der Liste. ' . self::weg($admin, '/einstellungen#pads', 'Pad einrichten') . '</p>';
            elseif (!Pad::status()['installiert']) $padOpt .= '<p class="notice warn">Die Software für das Unterschriftenpad fehlt noch; das Pad zeigt deshalb nichts an. ' . self::weg($admin, '/einstellungen#pad', 'Pad-Software hochladen') . '</p>';
            $rechts .= '<section class="card"><h2>Dokument wählen</h2>';
            if (!$aktive) {
                $rechts .= \PraxisherzModul::leer('dokument', 'Es gibt noch keine eingeschaltete Vorlage.' . ($darfVorlage ? '' : ' Bitte den Admin fragen.'),
                    $darfVorlage ? '<a class="button primary" href="' . $h(sg_basis()) . '/editor">Vorlage anlegen</a>' : '');
            } else {
                $rechts .= '<form method="post" class="us-form" id="n-form" autocomplete="off">' . $csrfFeld . '<input type="hidden" name="aktion" value="neu"><input type="hidden" name="kontext" id="n-kontext" value=""><input type="hidden" name="leistungen_json" id="n-leistungen" value=""><input type="hidden" name="labor_json" id="n-labor" value=""><input type="hidden" name="quelle" id="n-quelle" value=""><input type="hidden" name="quelle_ref" id="n-quelle-ref" value="">'
                    . '<div id="n-wahl" class="us-wahl" hidden><p><strong>Für diese Leistungen sind mehrere Vorlagen hinterlegt.</strong> Welche soll ans Pad?</p><div class="us-wahl-knoepfe"></div></div>'
                    . '<div class="us-ws"><div class="us-ws-links">' . $werkzeug . '<div class="us-dokliste" role="radiogroup" aria-label="Dokument">' . $opt . '</div><p class="muted leerstand" id="dok-leer" hidden>Keine passende Vorlage.</p></div>'
                    . '<aside class="us-korb"><h3>Ans Pad schicken</h3><p class="us-korb-wahl" id="n-gewaehlt-dok" data-leer="Links ein Dokument wählen"></p>'
                    . $padOpt
                    . '<details id="n-liste" class="us-liste" hidden><summary><strong>Leistungen aus der Kasse</strong> <span class="muted" id="n-liste-summe"></span></summary><ul id="n-liste-eintraege"></ul></details>'
                    // Leistung und Betrag nur noch aus der Kasse (Übergabe); eigene Texte gehören in die Vorlage (Editor).
                    . '<input type="hidden" id="n-leistung" name="leistung" value=""><input type="hidden" id="n-betrag" name="betrag" value="">'
                    . self::druckWeg(Druck::vorwahl())
                    . '<button class="primary mit-icon us-korb-los" type="submit">' . self::sym('senden') . ' Ans Pad schicken</button>'
                    . '<details class="fold us-kontakt" id="n-kontakt"><summary><h3>Weitere Patientendaten' . self::hilfe('Für die Platzhalter im Dokument, z. B. Anschrift oder Geburtsdatum. Bei Patienten aus T2med oder dem Verzeichnis sind sie schon ausgefüllt.') . '</h3></summary><div class="us-body">'
                    . '<input type="hidden" name="patient_id" id="n-patient-id" value=""><input type="hidden" name="nummer" id="n-nummer" value="" data-wechselt><input type="hidden" name="telefon_alt" id="n-telefon-alt" value=""><input type="hidden" name="email_alt" id="n-email-alt" value="">'
                    . '<label for="n-vorname">Vorname</label><input id="n-vorname" name="vorname" maxlength="80">'
                    . '<label for="n-nachname">Nachname</label><input id="n-nachname" name="nachname" maxlength="80">'
                    . '<label for="n-geschlecht">Anrede (aus T2med oder dem Verzeichnis)</label><select id="n-geschlecht" name="geschlecht"><option value="">Keine Angabe (Guten Tag …)</option><option value="male">Herr</option><option value="female">Frau</option><option value="other">Divers oder unbestimmt (Guten Tag …)</option></select>'
                    . '<label for="n-geburtsdatum">Geburtsdatum</label><input id="n-geburtsdatum" name="geburtsdatum" maxlength="20" placeholder="TT.MM.JJJJ">'
                    . '<label for="n-telefon">Telefon</label><input id="n-telefon" name="telefon" maxlength="40" inputmode="tel">'
                    . '<label for="n-email">E-Mail</label><input id="n-email" name="email" type="email" maxlength="254">'
                    . '<label for="n-adresse">Anschrift</label><input id="n-adresse" name="adresse" maxlength="200">'
                    . '<label class="check" id="n-kontakt-box" hidden><input type="checkbox" name="kontakt_uebernehmen" value="1"> Geänderte Telefonnummer und E-Mail nach der Unterschrift in T2med übernehmen (geschieht mit der Ablage von selbst)</label>'
                    . '</div></details>'
                    . '</aside></div></form>';
            }
            $rechts .= '</section>';
        }
        return $o . '<div class="us-grid">' . $links . '<div class="us-rechts">' . $rechts . '</div></div></div>';
    }

    /** Passt der Vorgang zu den Filterblasen? Gleiche Regel wie filtern() in app.js; der Server blendet schon vor, damit beim Laden nichts springt. */
    private static function passt(array $v, array $f): bool {
        $hand = ($v['ablage'] ?? '') === 'hand';
        $stand = match ($f['stand']) {
            '' => true, 'offen' => in_array($v['status'], ['wartet', 'am_pad'], true), 'akte' => in_array((int)$v['id'], self::$fehlt ??= Ablage::fehlt(), true),
            'uebertragen' => $v['status'] === 'uebertragen' || $hand, default => $v['status'] === $f['stand'],
        };
        return $stand && ($f['art'] === '' || $v['art'] === $f['art']) && ($f['archiv'] === 'alle' || (int)($v['archiviert'] ?? 0) === (int)$f['archiv']);
    }

    /**
     * Seite „Vorgänge“, bedient wie in der Kasse: Tag/Woche/Monat/Jahr/Alle, Pfeile, Datum und „Heute“ (Server), Filterblasen und Suche beim Tippen
     * (app.js, nur im Browser). In der Adresse stehen Zeitraum und Filter, nie die Suche.
     */
    private static function vorgangsliste(string $csrfFeld, array $vorgaenge, array $padNamen, bool $darfVorgang): string {
        $h = 'sg_h';
        $f = self::$filter ?? Seite::listenFilter([]);
        $zeit = Seite::zeitraum($f['zeit'], $f['tag']);
        $ziel = static fn(array $neu): string => sg_h(sg_basis() . '/vorgaenge?' . http_build_query(array_filter($neu + $f, static fn(string $w): bool => $w !== '')));
        $o = '<section class="card" id="vorgaenge"><div class="us-vg-bar"><p class="zeitwahl" role="group" aria-label="Zeitraum">';
        foreach (Seite::ZEITEN as $w => $t) $o .= '<a data-vg-weg href="' . $ziel(['zeit' => $w]) . '"' . ($w === $f['zeit'] ? ' aria-current="true"' : '') . '>' . $t . '</a>';
        $pfeil = static fn(string $tag, string $titel, string $symbol): string => '<a class="ib" data-vg-weg href="' . $ziel(['tag' => $tag]) . '" title="' . $titel . '" aria-label="' . $titel . '">' . self::sym($symbol) . '</a>';
        $neueZeit = $zeit ? $f['zeit'] : 'tag';                    // aus „Alle“ führt das Datum zum Tag
        $o .= '</p><form method="get" action="' . $h(sg_basis()) . '/vorgaenge" class="us-vg-nav" id="vg-zeitform" data-nicht-merken><input type="hidden" name="zeit" value="' . $neueZeit . '">'
            . ($zeit ? $pfeil($zeit['zurueck'], 'Zurück', 'zurueck') : '') . '<input type="date" id="vg-date" name="tag" value="' . ($zeit ? $h($f['tag']) : '') . '" min="2000-01-01" max="2100-12-31" aria-label="Tag im Zeitraum">'
            . ($zeit ? $pfeil($zeit['weiter'], 'Weiter', 'weiter') : '') . '<a class="button secondary" data-vg-weg href="' . $ziel(['zeit' => $neueZeit, 'tag' => date('Y-m-d')]) . '">Heute</a></form></div>'
            . '<h2>' . $h($zeit ? $zeit['titel'] : 'Alle Vorgänge') . '</h2><div class="us-vg-filter">';
        $alle = count($vorgaenge);
        $n = count(array_filter($vorgaenge, static fn(array $v): bool => self::passt($v, $f)));
        $arten = ['' => 'Alle'];
        foreach (Seite::ARTEN as $k => $l) $arten[$k] = strtok($l, ' -') ?: $l;
        $staende = Seite::STAENDE;
        if ($f['stand'] === 'bestaetigt' || in_array('bestaetigt', array_column($vorgaenge, 'status'), true)) $staende['bestaetigt'] = Seite::STATI['bestaetigt'];
        foreach (['art' => ['Dokumentart', $arten], 'stand' => ['Status', $staende], 'archiv' => ['Archiv', Seite::ARCHIV]] as $name => [$titel, $werte]) {
            $o .= '<div class="vg-chips" id="vg-' . $name . '" data-vg-filter="' . $name . '" role="group" aria-label="' . $titel . '">';
            foreach ($werte as $w => $t) $o .= '<button type="button" class="vg-chip' . ((string)$w === $f[$name] ? ' on' : '') . '" data-wert="' . $h((string)$w) . '" aria-pressed="' . ((string)$w === $f[$name] ? 'true' : 'false') . '">' . $h($t) . '</button>';
            $o .= '</div>';
        }
        $o .= '<input type="search" id="vg-suche" placeholder="Name oder Dokument suchen" aria-label="Vorgänge durchsuchen" autocomplete="off"></div>'
            . '<p class="muted" id="vg-zahl" role="status" aria-live="polite"' . ($vorgaenge ? '' : ' hidden') . '>' . ($n === $alle ? '' : $n . ' von ') . $alle . ($alle === 1 ? ' Vorgang' : ' Vorgänge' . ($n === $alle ? '' : 'n')) . '</p>'
            . (count($vorgaenge) >= Seite::LISTE_MAX ? '<p class="muted klein-text">Hier stehen die neuesten ' . Seite::LISTE_MAX . ' Vorgänge. Ältere finden Sie mit einem kürzeren Zeitraum.</p>' : '');
        if (!$vorgaenge) return $o . '<p class="muted leerstand">' . ($zeit ? 'Keine Vorgänge in diesem Zeitraum.' : 'Noch keine Vorgänge.') . '</p></section>';
        $o .= '<table class="us-tabelle" id="vg-tabelle"' . ($n === 0 ? ' hidden' : '') . '><thead><tr><th>Angelegt</th><th>Patient</th><th>Dokument</th><th>Pad</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($vorgaenge as $v) $o .= self::zeile($v, $padNamen, $csrfFeld, $darfVorgang, !self::passt($v, $f));
        return $o . '</tbody></table><p class="muted leerstand" id="vg-leer"' . ($n === 0 ? '' : ' hidden') . '>Kein Vorgang passt zu Suche und Filtern.</p></section>';
    }

    /** Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3): gleiche Bedeutung = gleiches Symbol in allen Modulen. */
    private static function sym(string $name): string { sg_modul(); return \PraxisherzModul::symbol($name); }

    /** Symbol einer Vorlage in ihrer Farbe (wie im Fragebogen): Startseite und Editor. */
    public static function vorlageSymbol(array $aussehen, string $klasse = ''): string {
        return '<span class="us-sym' . ($aussehen['farbe'] > 0 ? ' pf-' . $aussehen['farbe'] : '') . ($klasse !== '' ? ' ' . $klasse : '') . '" aria-hidden="true">' . self::sym($aussehen['symbol']) . '</span>';
    }

    /** Symbol und Farbe im Editor wählen: Auswahlknöpfe nach Gruppen; editor.js belegt vor und schickt die Wahl mit. Erste Wahl '' = nach Dokumentart. */
    private static function symbolWahl(): string {
        $o = '<fieldset class="us-symwahl" id="ed-symwahl"><legend>Symbol und Farbe auf der Startseite</legend>'
            . '<div class="us-symraster"><label class="us-symknopf us-symauto" title="Nach Dokumentart"><input type="radio" name="ed-symbol" value="" checked><span>auto</span></label>';
        foreach (Seite::SYMBOLE as $liste) {
            foreach ($liste as $name) {
                $bild = self::sym($name);
                if (str_ends_with($bild, 'aria-hidden="true"></svg>')) continue;   // ältere Basis kennt das Symbol nicht
                $o .= '<label class="us-symknopf" title="' . sg_h($name) . '"><input type="radio" name="ed-symbol" value="' . sg_h($name) . '">' . $bild . '</label>';
            }
        }
        $o .= '</div><div class="us-farbraster"><label class="us-farbknopf" title="Vorgabe"><input type="radio" name="ed-farbe" value="0" checked><span class="us-sym"></span></label>';
        for ($n = 1; $n <= Seite::FARBEN; $n++) $o .= '<label class="us-farbknopf" title="Farbe ' . $n . '"><input type="radio" name="ed-farbe" value="' . $n . '"><span class="us-sym pf-' . $n . '"></span></label>';
        return $o . '</div></fieldset>';
    }

    /** Hilfe-Knopf „?“ der Basis (PraxisherzModul::hilfe, core_api 3): lange Erklärung erst auf Klick. */
    private static function hilfe(string $text): string { sg_modul(); return \PraxisherzModul::hilfe($text); }

    private static function symbolKnopf(string $csrfFeld, string $aktion, int $id, string $symbol, string $titel, string $frage, bool $rot = false): string {
        return '<form method="post" class="inline">' . $csrfFeld . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $id . '"><button class="ib' . ($rot ? ' rot' : '') . '" type="submit" title="' . sg_h($titel) . '" aria-label="' . sg_h($titel) . '"'
            . ($frage !== '' ? ($rot ? ' data-loeschen="' . sg_h($frage) . '"' : ' data-frage="' . sg_h($frage) . '"') : '') . '>' . $symbol . '</button></form> ';
    }

    private static function knopf(string $csrfFeld, string $aktion, int $id, string $text, string $klasse, string $frage = ''): string {
        return '<form method="post" class="inline">' . $csrfFeld . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $id . '"><button class="' . $klasse . '" type="submit"' . ($frage !== '' ? (str_contains($klasse, 'danger') ? ' data-loeschen="' : ' data-frage="') . sg_h($frage) . '"' : '') . '>' . $text . '</button></form> ';
    }

    /** Gewählte Vorlage im Editor (?vorlage=<id> oder „neu“); von public/index.php gesetzt. */
    public static string $editorVorlage = '';

    /**
     * Editor (Entwurf C): links Bausteine und Vorlagen, Mitte das Dokument als Zeilen, rechts Eigenschaften der gewählten
     * Zeile und Vorschau am Pad. Die Daten stehen als JSON in der Seite (kein ausführbares Skript); editor.js baut daraus die
     * Oberfläche und speichert per fetch an /editor/speichern.
     */
    private static function editor(string $csrfFeld, array $vorlagen): string {
        $h = 'sg_h';
        $neu = self::$editorVorlage === 'neu';
        $wahl = null;
        if (!$neu) {
            foreach ($vorlagen as $v) if ((string)$v['id'] === self::$editorVorlage) $wahl = $v;
            $wahl ??= $vorlagen[0] ?? null;
        }
        $fest = Seite::festeVorlageId();
        $daten = [
            'basis' => sg_basis(),
            'vorlage' => $wahl ? ['id' => (int)$wahl['id'], 'art' => $wahl['art'], 'titel' => $wahl['titel'], 'aktiv' => (bool)(int)$wahl['aktiv'], 'version' => (int)$wahl['version'], 'kuerzel' => (string)$wahl['kuerzel'],
                'geaendert' => (int)$wahl['geaendert'] > 0 ? date('d.m.Y', (int)$wahl['geaendert']) : '', 'fest' => (int)$wahl['id'] === $fest]
                : ['id' => 0, 'art' => 'aufklaerung', 'titel' => '', 'aktiv' => true, 'version' => 0, 'kuerzel' => '', 'geaendert' => '', 'fest' => false],
            'bloecke' => $wahl ? Seite::bloeckeVon($wahl) : [['id' => 'b1', 'typ' => 'text', 'text' => "# Titel\n\nText mit **fett** und *kursiv*."]],
            'arten' => Seite::ARTEN, 'typen' => Bausteine::TYPEN, 'felder' => Bausteine::FELDER, 'platzhalter' => Seite::PLATZHALTER,
        ];
        $daten['vorlage']['gruppen'] = $wahl ? (string)$wahl['gruppen'] : '';
        foreach (['leistungen' => '', 'zweite' => '', 'sprache' => 'de'] as $feld => $vorgabe) $daten['vorlage'][$feld] = $wahl ? (string)$wahl[$feld] : $vorgabe;
        // Leistungen aus der Liste der Kasse (Vertrag.php) und Betrag im Vertrag
        $daten['kasse'] = Vertrag::liste();
        $daten['vorlage']['kassenleistungen'] = $wahl ? (json_decode((string)$wahl['kassenleistungen'], true) ?: []) : [];
        $daten['vorlage']['preis'] = $wahl && (int)$wahl['preis'] > 0 ? number_format((int)$wahl['preis'] / 100, 2, ',', '') : '';
        $daten['vorlage']['gilt'] = $wahl ? (int)$wahl['gilt'] : 0;
        $daten['vorlage']['gilt_original'] = $wahl ? Vertrag::gilt($wahl) : 0;      // Vorschau einer Sprachfassung
        $daten['vorlage']['ablauf'] = $wahl ? (bool)(int)$wahl['ablauf'] : false;
        $daten['vorlage']['symbol'] = $wahl ? (string)($wahl['symbol'] ?? '') : '';
        $daten['vorlage']['farbe'] = $wahl ? (int)($wahl['farbe'] ?? 0) : 0;
        $daten['vorlage']['original'] = $wahl ? (int)$wahl['original'] : 0;
        $daten['sprachen'] = Seite::SPRACHEN;
        // Sprachfassungen der deutschen Vorlage (bzw. der Vorlage, zu der diese Fassung gehört)
        $orig = $wahl ? ((int)$wahl['original'] ?: (int)$wahl['id']) : 0;
        $daten['fassungen'] = [];
        foreach ($vorlagen as $v) if ($orig > 0 && ((int)$v['original'] === $orig || (int)$v['id'] === $orig))
            $daten['fassungen'][] = ['id' => (int)$v['id'], 'sprache' => (string)$v['sprache'], 'titel' => (string)$v['titel'], 'aktiv' => (bool)(int)$v['aktiv']];
        $daten['uebersetzung'] = function_exists('sg_uebersetzung') && sg_uebersetzung()->bereit();
        $daten['gruppen'] = Seite::alleGruppen($vorlagen);
        // Vorlagen nach der ersten Gruppe, Favoriten zuerst; Suche nach Namensteilen (editor.js).
        $nachGruppe = [];
        foreach ($vorlagen as $v) $nachGruppe[Seite::gruppenVon($v)[0] ?? 'Ohne Gruppe'][] = $v;
        uksort($nachGruppe, fn($a, $b) => $a === 'Ohne Gruppe' ? 1 : ($b === 'Ohne Gruppe' ? -1 : strcasecmp($a, $b)));
        $liste = '<input type="search" id="ed-vsuche" placeholder="Vorlage suchen" aria-label="Vorlage suchen" autocomplete="off">';
        foreach ($nachGruppe as $gruppe => $vs) {
            usort($vs, fn($x, $y) => ((int)$y['favorit'] <=> (int)$x['favorit']) ?: strcasecmp((string)$x['titel'], (string)$y['titel']));
            $liste .= '<div class="ed-vgruppe"><p class="ed-vgkopf">' . $h($gruppe) . '</p>';
            foreach ($vs as $v) {
                $an = $wahl && (int)$v['id'] === (int)$wahl['id'];
                $liste .= '<a class="ed-vorlage' . ($an ? ' an' : '') . ((int)$v['aktiv'] ? '' : ' aus') . '" data-name="' . $h(mb_strtolower((string)$v['titel'])) . '" href="' . $h(sg_basis() . '/editor?vorlage=' . (int)$v['id']) . '"' . ($an ? ' aria-current="page"' : '') . '>'
                    . '<span>' . ((int)$v['favorit'] ? '<span class="ed-fav" title="Favorit">' . self::sym('stern-voll') . '</span> ' : '') . $h($v['titel']) . '</span><small>' . $h(Seite::ARTEN[$v['art']] ?? $v['art']) . ((int)$v['aktiv'] ? '' : ' · aus') . '</small></a>';
            }
            $liste .= '</div>';
        }
        $neuKnoepfe = '<span class="vg-kopf-knoepfe"><button type="button" class="ib" title="Neue Vorlage mit KI erstellen" aria-label="Neue Vorlage mit KI erstellen" data-ki-entwurf="' . $h(sg_basis() . '/ki-entwurf') . '" data-ki-ziel=".ed-kopf" data-ki-titel="Vorlage" '
            . 'data-ki-platz="Welches Dokument? z. B. „Einwilligung in eine Reiseimpfberatung als Selbstzahlerleistung mit Hinweis auf die Kosten“">' . self::sym('ki') . '</button>'
            . '<a class="ib haupt" href="' . $h(sg_basis() . '/editor?vorlage=neu') . '" title="Neue Vorlage" aria-label="Neue Vorlage"' . ($neu ? ' aria-current="page"' : '') . '>' . self::sym('plus') . '</a></span>';
        // Export/Import (JSON-Datei, Bilder eingebettet; Import legt nur neue Vorlagen an).
        $liste .= '<div class="ed-austausch"><a class="button secondary small" href="' . $h(sg_basis() . '/editor/export') . '" download>Alle exportieren</a>'
            . '<label class="button secondary small" data-ablage title="Datei wählen oder hierher ziehen">Importieren …<input type="file" id="ed-import" accept=".json,application/json" hidden></label></div>'
            . '<p class="muted klein-text" id="ed-import-stand" role="status" aria-live="polite"></p>';
        $palette = '';
        foreach (Bausteine::TYPEN as $typ => $name) $palette .= '<button type="button" class="ed-baustein" data-typ="' . $h($typ) . '"><span class="zieh-griff" aria-hidden="true">' . self::sym('griff') . '</span>' . $h($name) . '</button>';
        $export = $wahl ? '<a class="ib" href="' . $h(sg_basis() . '/editor/export?id=' . (int)$wahl['id']) . '" download title="Diese Vorlage exportieren (Datei)" aria-label="Diese Vorlage exportieren">' . self::sym('export') . '</a>' : '';
        $loeschen = $wahl && (int)$wahl['id'] !== $fest
            ? '<form method="post" class="inline" action="' . $h(sg_basis() . '/editor') . '">' . $csrfFeld . '<input type="hidden" name="aktion" value="vorlage-loeschen"><input type="hidden" name="id" value="' . (int)$wahl['id'] . '">'
                . '<button type="submit" class="ib rot" title="Vorlage löschen (bestehende Vorgänge behalten ihren Text)" aria-label="Vorlage löschen" data-loeschen="Vorlage löschen?">' . self::sym('loeschen') . '</button></form>'
            : '';
        return '<script type="application/json" id="ed-daten">' . json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>'
            . '<div class="ed-grid">'
            . '<aside class="ed-links"><section class="card ed-baukasten"><h2>Bausteine</h2><p class="muted klein-text">Anklicken oder ins Dokument ziehen.</p><div class="ed-palette">' . $palette . '</div></section>'
            . '<section class="card ed-auswahl"><div class="vg-kopf"><h2>Vorlagen</h2>' . $neuKnoepfe . '</div><nav class="ed-vorlagen" aria-label="Vorlagen">' . $liste . '</nav></section></aside>'
            . '<section class="card ed-mitte"><div class="ed-kopf"><div class="ed-dok"><input id="ed-titel" maxlength="80" placeholder="Titel der Vorlage" aria-label="Titel der Vorlage"><div class="ed-felder">'
            . '<select id="ed-art" aria-label="Dokumentart"></select><label class="check"><input type="checkbox" id="ed-aktiv"> aktiv</label><input id="ed-kuerzel" maxlength="12" placeholder="Kürzel" title="Kürzel des Akteneintrags in T2med (z. B. EINW). Leer: kein Akteneintrag, nur das PDF." aria-label="Kürzel des Akteneintrags in T2med">'
            . '<input id="ed-gruppen" maxlength="200" list="ed-gruppenliste" placeholder="Gruppen, z. B. Aufklärungen" title="Gruppen (mit Komma trennen), z. B. Aufklärungen, Administratives, IGeL" aria-label="Gruppen der Vorlage">'
            . '<datalist id="ed-gruppenliste">' . implode('', array_map(fn($g) => '<option value="' . $h($g) . '">', Seite::alleGruppen($vorlagen))) . '</datalist>'
            . '</div></div>'
            . '<div class="ed-aktionen"><span class="muted klein-text" id="ed-fassung"></span>' . $export . $loeschen . '<button type="button" class="primary" id="ed-speichern">Speichern</button></div></div>'
            . '<div class="ed-leistung" id="ed-leistung" hidden><span class="ed-leistung-titel">Für Leistung' . self::hilfe('Aus der Leistungsliste der Kasse. Nach der Unterschrift zeigt die Kasse beim Patienten „Vertrag unterschrieben am …“, und die Leistung ist dort mit einem Klick gewählt. Als Unterschrift für die Zahlung zählt der Vertrag nur, wenn der Betrag im Text steht. Kommt der Patient aus der Kasse, wird diese Vorlage von selbst gewählt.') . '</span>'
            . '<div class="us-chips" id="ed-kl-chips"></div><input id="ed-kl-suche" list="ed-kl-liste" maxlength="200" placeholder="Leistung suchen" aria-label="Leistung aus der Kasse suchen" autocomplete="off"><datalist id="ed-kl-liste"></datalist>'
            . '<label class="ed-preis">Betrag im Vertrag <input id="ed-preis" maxlength="10" inputmode="decimal" placeholder="0,00" autocomplete="off"> €</label>'
            . '<div class="ed-gilt"><label>Gilt für <select id="ed-gilt"><option value="1">eine Behandlung</option><option value="alle">alle Behandlungen innerhalb von</option></select></label>'
            . '<select id="ed-gilt-monate" aria-label="Zeitraum ab der Unterschrift" hidden>' . implode('', array_map(static fn(int $m): string => '<option value="' . $m . '"' . ($m === 12 ? ' selected' : '') . '>' . ($m === 1 ? '1 Monat' : $m . ' Monaten') . '</option>', Vertrag::MONATE)) . '</select>'
            . self::hilfe('Für Serien, die einzeln bezahlt werden (z. B. Akupunktur): Der Zeitraum beginnt mit der Unterschrift, der Betrag gilt je Behandlung. Bis zum letzten Tag fragt die Kasse nicht noch einmal nach der Unterschrift. Er zählt nur, wenn er im Text steht; der Platzhalter {{gilt_bis}} setzt den letzten Tag ein.') . '</div>'
            . '<p class="ed-leistung-hinweis klein-text" id="ed-kl-hinweis" role="status" hidden><span></span> <button type="button" class="secondary small" id="ed-kl-text">Betrag in den Text einfügen</button></p>'
            . '<p class="ed-leistung-hinweis klein-text" id="ed-gilt-hinweis" role="status" hidden><span></span> <button type="button" class="secondary small" id="ed-gilt-text">Zeitraum in den Text einfügen</button></p></div>'
            . '<details class="fold ed-mehr" id="ed-mehr"><summary><h3>Weitere Einstellungen</h3></summary><div class="ed-mehr-felder">'
            . '<label class="ed-label">Weitere Namen oder GOÄ-Ziffern von Leistungen (mit Komma getrennt)<input id="ed-leistungen" maxlength="2000" placeholder="z. B. 5855, Reiseimpfung"></label>'
            . '<p class="muted klein-text">Kommt eine dieser Leistungen aus der Kasse, wird diese Vorlage gewählt; sonst der Standard-IGeL-Vertrag' . ($fest > 0 ? ' („' . $h((string)(Seite::vorlage($fest)['titel'] ?? '')) . '“)' : '') . '.</p>'
            . '<label class="check"><input type="checkbox" id="ed-ablauf"> Einwilligung mit Ablauf (gilt ' . Seite::einwilligungMonate() . ' Monate, siehe Einstellungen → Einwilligungen)</label>'
            . '<label class="ed-label">Zweite Unterschrift (Bezeichnung, z. B. „Ärztin/Arzt“; leer = keine)<input id="ed-zweite" maxlength="60" placeholder="Ärztin/Arzt"></label>'
            . self::symbolWahl()
            . '<div id="ed-sprachen"></div>'
            . '</div></details>'
            . '<p class="ed-meldung" id="ed-meldung" role="status" aria-live="polite" hidden></p>'
            . '<div class="ed-dokument" id="ed-dokument" aria-label="Dokument"></div></section>'
            . '<aside class="ed-rechts"><section class="card"><h2>Eigenschaften</h2><div id="ed-eigenschaften"><p class="muted">Eine Zeile im Dokument anklicken.</p></div></section>'
            . '<section class="card"><h2>Vorschau am Pad</h2><div class="ed-pad"><div class="ed-padscreen" id="ed-vorschau"></div></div>'
            . '<p class="muted klein-text">Beispielwerte für die Platzhalter. Tippt der Patient bei E-Mail oder Telefon auf „Ändern“, erscheint am Pad eine Tastatur.</p></section></aside>'
            . '</div>';
    }


    /** Ergebnis der Netzwerksuche (Adressen) und das Pad, das gerade bearbeitet wird (id); von public/index.php gesetzt. */
    public static ?array $padSuche = null;
    public static int $padBearbeiten = 0;

    /** Farbe = Zustand: grün am Pad, rot Fehler; alles andere ohne Farbe. */
    private static function statusKlasse(string $status): string {
        return 'us-status s-' . sg_h($status) . ' tag' . (['am_pad' => ' ok', 'fehler' => ' err'][$status] ?? '');
    }

    /** Kurze Statuswörter für die schmale Vorgangsspalte. */
    private const STATUS_KURZ = ['wartet' => 'Wartet', 'am_pad' => 'Am Pad', 'unterschrieben' => 'Unterschrieben', 'uebertragen' => 'Abgelegt', 'fehler' => 'Fehler', 'abgebrochen' => 'Abgebrochen', 'bestaetigt' => 'Bestätigt'];

    /** Bereich „Unterschriftenpads“ nur für Admins: eingerichtete Pads als feste Zeilen (Stift, Mülleimer), darunter Anlegen und Suche im Netz. */
    /** Zentrale Gültigkeit von Einwilligungen (für alle Vorlagen mit „Einwilligung mit Ablauf“). */
    private static function ohneAkte(): string {
        $k = sg_modul();
        return '<details class="fold" id="ohne-akte" data-symbol="herz"><summary><h2>In die Akte</h2>' . $k->ohneAufrufMarke() . '</summary><div class="us-body">'
            . '<p>Bis 4 Stunden nach dem Aufruf aus T2med kommt das unterschriebene Dokument von selbst in die Akte. Danach und bei Patienten aus dem Verzeichnis nur, wenn die Ablage ohne Aufruf eingeschaltet ist.</p>'
            . $k->ohneAufrufZeile('Ist der Aufruf aus der Akte älter als 4 Stunden oder kommt der Patient aus dem Verzeichnis, legt die Signatur das unterschriebene Dokument trotzdem in T2med ab. Ohne Device Flow geht es per GDT, wenn GDT für die Signatur eingeschaltet ist.') . '</div></details>';
    }

    /**
     * Drucken (ein Drucker-Knopf, gleich wie in der Kasse): Klick druckt das gewählte Dokument sofort zum Mitlesen; ohne Klick kommt das
     * unterschriebene PDF danach von selbst, wenn „danach drucken“ an ist (Vorwahl in den Einstellungen). app.js bedient beides.
     */
    private static function druckWeg(bool $danach): string {
        $titel = sg_h('Dokument jetzt' . sg_modul()->amDrucker('buero') . ' drucken (zum Mitlesen)');
        return '<div class="dw" role="group" aria-label="Drucken" data-dw>'
            . '<button type="button" class="dw-p" data-dw-vor title="' . $titel . '" aria-label="' . $titel . '">' . self::sym('drucken') . '</button>'
            . '<span class="dw-txt"><b data-dw-titel>Jetzt drucken</b><span data-dw-text></span></span>'
            . '<button type="button" class="dw-x" data-dw-nach aria-pressed="' . ($danach ? 'true' : 'false') . '"></button>'
            . '<input type="checkbox" name="druck_nachher" value="1" hidden' . ($danach ? ' checked' : '') . '></div>';
    }

    /** Drucker-Knopf an einem Vorgang: offen = Dokument zum Mitlesen, unterschrieben = PDF mit Unterschrift; schon gedruckt ⇒ app.js fragt nach. */
    private static function druckKnopf(array $v, bool $pdf): string {
        if ($v['status'] === 'abgebrochen' || ($v['art'] === Daten::ART && !$pdf)) return '';
        $zeit = (int)($v[$pdf ? 'gedruckt_nach' : 'gedruckt_vor'] ?? 0);
        $bald = $pdf && $zeit === 0 && (int)($v['druck_nachher'] ?? 0) === 1;
        $titel = $zeit > 0 ? 'Gedruckt um ' . date('H:i', $zeit) . ' – noch einmal drucken' : ($zeit < 0 ? 'Druck fehlgeschlagen – erneut drucken' : ($bald ? 'Wird gleich von selbst gedruckt' : ($pdf ? 'Unterschrieben drucken' : 'Zum Mitlesen drucken'))) . ($bald ? '' : sg_modul()->amDrucker('buero'));
        $frage = $zeit > 0 ? 'Schon gedruckt um ' . date('H:i', $zeit) . ' Uhr. Noch einmal drucken?' : ($bald ? 'Wird gleich von selbst gedruckt. Trotzdem jetzt drucken?' : '');
        return '<button type="button" class="ib' . ($zeit > 0 ? ' an' : ($zeit < 0 ? ' rot' : '')) . '" data-druck="' . (int)$v['id'] . '"' . ($frage !== '' ? ' data-druck-frage="' . sg_h($frage) . '"' : '')
            . ' title="' . sg_h($titel) . '" aria-label="' . sg_h($titel) . '">' . self::sym('drucken') . '</button> ';
    }

    private static function druckVorwahl(string $csrfFeld): string {
        $an = Druck::vorwahl();
        return '<details class="fold" id="drucken" data-symbol="drucken"><summary><h2>Drucken' . self::hilfe('Ist das an, kommt das unterschriebene Dokument von selbst aus dem Praxisdrucker; beim Schicken ans Pad lässt es sich für den einzelnen Vorgang ab- oder anwählen. '
            . 'Vor der Unterschrift druckt ein Klick auf das Drucker-Symbol sofort ein Exemplar zum Mitlesen; danach wird dann nicht von selbst noch einmal gedruckt. Gedruckt wird am Praxisdrucker (Einrichtung → Drucker); hat der PC einen eigenen, an diesem.') . '</h2><span class="tag ' . ($an ? 'ok">an' : '">aus') . '</span></summary><div class="us-body">'
            . (Druck::drucker(sg_modul()) === '' ? '<p class="' . ($an ? 'error' : 'muted') . '">Es ist kein Praxisdrucker zugeordnet (Einrichtung → Drucker → „Wofür welcher Drucker?“).</p>' : '')
            . '<form method="post" action="' . self::anker('drucken') . '" class="us-form us-reihe">' . $csrfFeld . '<input type="hidden" name="aktion" value="druck-vorwahl">'
            . '<label class="check"><input type="checkbox" name="druck_nachher" value="1"' . ($an ? ' checked' : '') . '> Unterschriebenes Dokument von selbst drucken (vorgewählt)</label>'
            . '<button type="submit" class="primary">Speichern</button></form></div></details>';
    }

    private static function einwilligungsZeit(string $csrfFeld): string {
        $m = Seite::einwilligungMonate();
        return '<details class="fold" id="einwilligungen" data-symbol="unterschrift"><summary><h2>Einwilligungen' . self::hilfe('Gilt für alle Vorlagen mit „Einwilligung mit Ablauf“ (im Editor unter „Weitere Einstellungen“, z. B. Datenschutz). Bei der Dokumentwahl steht dann je Patient „gültig bis …“ oder „abgelaufen“. '
            . 'Gemerkt werden nur ein Schlüssel des Patienten (T2med-Nummer oder Prüfsumme aus Name und Geburtsdatum), die Vorlage und der Zeitraum; ' . (($weg = sg_modul()->fristen()->text('einwilligungen')) === 'unbegrenzt' ? 'nach dem Ablauf bleibt der Eintrag stehen. ' : $weg . ' nach dem Ablauf wird der Eintrag gelöscht. ')
            . 'Eine neue Dauer gilt für künftige Unterschriften.') . '</h2><span class="tag ok">' . $m . ' Monate</span></summary><div class="us-body">'
            . '<form method="post" action="' . self::anker('einwilligungen') . '" class="us-form us-reihe">' . $csrfFeld . '<input type="hidden" name="aktion" value="einwilligung-zeit">'
            . '<label for="ew-monate">Einwilligungen gelten (Monate)</label><input id="ew-monate" name="monate" type="number" min="1" max="120" required value="' . $m . '">'
            . '<button type="submit" class="primary">Speichern</button></form></div></details>';
    }

    /** Stiftdaten verschlüsselt ins PDF (padnachweis.py) und das Werkzeug zum Öffnen; Schlüssel und PDF bleiben im Browser (stiftdaten.js). */
    private static function stiftdaten(string $csrfFeld): string {
        $an = Seite::stiftImPdf(); $kennung = Seite::stiftKennung();
        $wie = !$an ? '">aus' : ($kennung === '' ? ' warn">offen' : ' ok">an');
        return '<details class="fold" id="stiftdaten" data-symbol="schluessel"><summary><h2>Stiftdaten im PDF' . self::hilfe('Das Pad nimmt beim Unterschreiben auch auf, wie der Stift geführt wurde. Das hilft bei einem Schriftgutachten, falls jemand die Unterschrift bestreitet. '
            . 'Abgeschaltet liegen die Stiftdaten nur auf dem Server und werden mit dem Vorgang gelöscht, spätestens nach ' . Seite::STIFT_TAGE . ' Tagen.') . '</h2><span class="tag' . $wie . '</span></summary><div class="us-body">'
            . '<p>Die Stiftdaten liegen verschlüsselt im unterschriebenen PDF und bleiben so lange erhalten wie das Dokument. Auf dem Server gibt es sie danach nicht mehr lesbar. Öffnen lassen sie sich nur mit dem Schlüssel vom Schlüsselblatt der Sicherung.</p>'
            . ($kennung !== '' ? '<p class="muted">Kennung des Schlüssels: <code>' . sg_h($kennung) . '</code>. Steht sie noch nicht auf Ihrem Schlüsselblatt, erzeugen und drucken Sie es bei Gelegenheit neu (Einrichtung → Sicherung). Das alte Blatt genügt dafür als Reserve: Der Schlüssel wird aus dem Passwort darauf berechnet.</p>'
                : ($an ? '<p class="error">Es wird noch nichts eingebettet: Bitte zuerst die Datensicherung einrichten (Einrichtung → Sicherung). Dabei entsteht das Schlüsselblatt mit dem Schlüssel. Bis dahin werden die Stiftdaten spätestens nach ' . Seite::STIFT_TAGE . ' Tagen gelöscht.</p>' : ''))
            . '<form method="post" action="' . self::anker('stiftdaten') . '" class="us-form us-reihe">' . $csrfFeld . '<input type="hidden" name="aktion" value="stift-im-pdf">'
            . '<label class="check"><input type="checkbox" name="stift_im_pdf" value="1"' . ($an ? ' checked' : '') . '> Stiftdaten verschlüsselt ins PDF legen</label>'
            . '<button type="submit" class="primary">Speichern</button></form>'
            . '<p class="muted">Es sind biometrische Daten: Bitte klären Sie Rechtsgrundlage und Patienteninformation mit Ihrer Datenschutzberatung. Auch weitergegebene PDFs enthalten sie, verschlüsselt. Eine Änderung gilt für künftige Unterschriften.</p>'
            . '<h3>Stiftdaten aus einem PDF öffnen</h3><p>Ohne Schlüssel sehen Sie nur, ob Stiftdaten im PDF sind, zum Beispiel bei einem PDF aus T2med. PDF und Schlüssel bleiben in Ihrem Browser.</p>'
            . '<div class="us-upload" id="stift-oeffnen" data-nicht-merken><label for="stift-pdf">Unterschriebenes PDF</label><input type="file" id="stift-pdf" accept=".pdf,application/pdf">'
            . '<label for="stift-schluessel">Schlüssel vom Schlüsselblatt</label><input type="text" id="stift-schluessel" maxlength="100" autocomplete="off" autocapitalize="characters" spellcheck="false">'
            . '<div class="aktionen"><button class="secondary" type="button" id="stift-los">PDF prüfen</button></div>'
            . '<p id="stift-status" class="muted" role="status" aria-live="polite"></p><div id="stift-ergebnis"></div></div></div></details>';
    }

    /** Ziel eines Formulars der Einstellungen: dieselbe Seite am selben Teil. */
    private static function anker(string $teil): string { return sg_h(sg_basis() . '/einstellungen#' . $teil); }

    private static function pads(string $csrfFeld, array $pads): string {
        $h = 'sg_h';
        $o = '<details class="fold" id="pads" data-symbol="pad"' . ($pads || self::$padSuche !== null || self::$padBearbeiten ? ' open' : '') . '><summary><h2>Unterschriftenpads' . self::hilfe('Je Arbeitsplatz mit Pad einen Eintrag. Das Pad muss im Ethernet-Modus laufen (siehe „Pad ins Netzwerk bringen“); Adresse und Port stehen im Servicemenü. Bei mehreren aktiven Pads wählt man beim Anlegen eines Vorgangs, an welchem unterschrieben wird.') . '</h2>'
            . ($pads ? '<span class="tag ok">' . count($pads) . ' eingerichtet</span>' : '<span class="tag warn">noch keines</span>') . '</summary><div class="us-body">';
        $feld = static function (array $p, string $knopf) use ($h, $csrfFeld): string {
            $i = (int)($p['id'] ?? 0);
            return '<form method="post" action="' . self::anker('pads') . '" class="us-pad-zeile" autocomplete="off">' . $csrfFeld . '<input type="hidden" name="aktion" value="pad-speichern"><input type="hidden" name="id" value="' . $i . '">'
                . '<label>Name<input name="name" maxlength="40" required value="' . $h($p['name'] ?? '') . '" placeholder="z. B. Pad Empfang"></label>'
                . '<label>Arbeitsplatz<input name="arbeitsplatz" maxlength="60" value="' . $h($p['arbeitsplatz'] ?? '') . '" placeholder="z. B. Anmeldung"></label>'
                . '<label>Adresse<input name="adresse" maxlength="100" required value="' . $h($p['adresse'] ?? '') . '" placeholder="z. B. 192.0.2.10"></label>'
                . '<label>Port<input name="port" inputmode="numeric" maxlength="5" value="' . $h((string)($p['port'] ?? 1002)) . '"></label>'
                . '<label class="check"><input type="checkbox" name="aktiv" value="1"' . (!isset($p['aktiv']) || (int)$p['aktiv'] ? ' checked' : '') . '> aktiv</label>'
                . '<p class="us-pad-los"><button class="' . ($i > 0 || !self::$padBearbeiten ? 'primary' : 'secondary') . '" type="submit">' . $knopf . '</button>'
                . ($i > 0 ? ' <a class="button secondary" href="?#pads">Abbrechen</a>' : '') . '</p></form>';
        };
        foreach ($pads as $p) {
            $i = (int)$p['id'];
            if (self::$padBearbeiten === $i) { $o .= $feld($p, 'Speichern'); continue; }
            $o .= '<div class="us-pad-fest"><div><strong>' . $h($p['name']) . '</strong><div class="muted">' . ($p['arbeitsplatz'] !== '' ? $h($p['arbeitsplatz']) : 'kein Arbeitsplatz angegeben') . '</div></div>'
                . '<div><code>' . $h($p['adresse']) . ':' . (int)$p['port'] . '</code></div>'
                . '<div>' . ((int)$p['aktiv'] ? '<span class="muted">aktiv</span>' : '<span class="tag warn">pausiert</span>') . '</div>'
                . '<div class="us-pad-aktion"><a class="ib" href="?pad=' . $i . '#pads" title="Bearbeiten" aria-label="Pad ' . $h($p['name']) . ' bearbeiten">' . self::sym('bearbeiten') . '</a>'
                . '<form method="post" action="' . self::anker('pads') . '" class="inline">' . $csrfFeld . '<input type="hidden" name="aktion" value="pad-loeschen"><input type="hidden" name="id" value="' . $i . '">'
                . '<button class="ib rot" type="submit" title="Pad löschen" aria-label="Pad ' . $h($p['name']) . ' löschen" data-loeschen="Pad löschen?">' . self::sym('loeschen') . '</button></form></div></div>';
        }
        $o .= '<h3>Neues Pad</h3>' . $feld([], 'Pad hinzufügen');
        $o .= '<h3>Pad im Netzwerk suchen' . self::hilfe('Sucht in Ihrem Netz nach Geräten, die auf Port 1002 antworten (Ethernet-Modus von Delta und Alpha). Das gilt für feste Adressen und für DHCP. Gefunden wird, was gerade eingeschaltet ist; ob es ein Pad ist, zeigt erst der Verbindungstest.') . '</h3>';
        $netze = self::$padSuche['netze'] ?? Pad::eigeneNetze();
        $o .= '<form method="post" action="' . self::anker('pads') . '" class="us-suche" autocomplete="off">' . $csrfFeld . '<input type="hidden" name="aktion" value="pad-suchen">'
            . '<label>Netz (die ersten drei Zahlen)<input name="netz" maxlength="15" required pattern="\d{1,3}\.\d{1,3}\.\d{1,3}" value="' . $h((string)($netze[0] ?? '')) . '" placeholder="z. B. 192.168.1"></label>'
            . '<button class="secondary mit-icon" type="submit">' . self::sym('suche') . ' Suchen</button></form>';
        if (self::$padSuche !== null) {
            $bekannt = array_column($pads, 'adresse');
            $o .= '<div class="us-treffer" role="status">';
            if (!self::$padSuche['treffer']) $o .= '<p class="muted">Im Netz ' . $h(self::$padSuche['netz']) . ' wurde nichts auf Port 1002 gefunden. Läuft das Pad im Ethernet-Modus, ist es eingeschaltet und im selben Netz?</p>';
            foreach (self::$padSuche['treffer'] as $a) {
                if (in_array($a, $bekannt, true)) { $o .= '<div class="us-pad-fest"><code>' . $h($a) . '</code><span class="tag ok">schon eingerichtet</span></div>'; continue; }
                $o .= '<form method="post" action="' . self::anker('pads') . '" class="us-pad-zeile us-treffer-zeile" autocomplete="off">' . $csrfFeld . '<input type="hidden" name="aktion" value="pad-speichern"><input type="hidden" name="id" value="0">'
                    . '<input type="hidden" name="adresse" value="' . $h($a) . '"><input type="hidden" name="port" value="1002"><input type="hidden" name="aktiv" value="1">'
                    . '<div><code>' . $h($a) . ':1002</code><div class="muted">antwortet auf Port 1002</div></div>'
                    . '<label>Name<input name="name" maxlength="40" required placeholder="z. B. Pad Empfang"></label>'
                    . '<label>Arbeitsplatz<input name="arbeitsplatz" maxlength="60" placeholder="z. B. Anmeldung"></label>'
                    . '<p class="us-pad-los"><button class="secondary" type="submit">Anlegen</button></p></form>';
            }
            $o .= '</div>';
        }
        $o .= '<h3 id="netz">Pad ins Netzwerk bringen (Servicemenü)' . self::hilfe('Gilt für Delta und Alpha mit Netzwerkanschluss (nur diese beiden werden über die Adresse angesprochen). Angaben nach signotec; an diesem Pad nicht von uns geprüft.') . '</h3>'
            . '<ol class="us-schritte">'
            . '<li><strong>Pad ausschalten:</strong> das Pad vom Strom trennen, also Netzteil, USB-Kabel oder bei Power over Ethernet das Netzwerkkabel abziehen.</li>'
            . '<li><strong>Stift ansetzen:</strong> mit dem Stift die <strong>obere rechte Ecke des Displays</strong> berühren und den Stift dort gedrückt halten.</li>'
            . '<li><strong>Einschalten:</strong> bei gehaltenem Stift das Pad wieder mit Strom verbinden. Beim Hochfahren leuchtet die LED (Alpha: rot); sobald das <strong>Servicemenü</strong> auf dem Display erscheint, den Stift loslassen.</li>'
            . '<li><strong>Verbindungsart:</strong> im Menü <strong>Ethernet</strong> wählen (Voreinstellung ist USB).</li>'
            . '<li><strong>Adresse:</strong> unter „IP-Konfiguration“ entweder eine <strong>feste Adresse</strong> eintragen (weißes Feld antippen, Zahlen eingeben) oder den Haken bei <strong>DHCP</strong> setzen. Mit dem grünen Haken bestätigen; das Pad startet neu.</li>'
            . '<li><strong>DHCP:</strong> Beim Delta (ab Firmware 1.42) erscheint nach dem Neustart die vom Router vergebene Adresse auf dem Display und muss bestätigt werden. Sie ist später im Servicemenü wieder abrufbar. Damit sie sich nicht ändert, im Router für das Pad eine feste Zuordnung (Reservierung) einrichten.</li>'
            . '<li><strong>Hier eintragen:</strong> die Adresse oben bei „Neues Pad“ eingeben (Port <code>1002</code>) oder mit „Pad im Netzwerk suchen“ finden lassen.</li></ol>';
        return $o . '</div></details>';
    }

    /** Bereich „Pad-Software“ nur für Admins: Anleitung, Lizenzhinweis, Upload der ZIP-Datei von signotec. */
    private static function pad(string $csrfFeld, array $pad): string {
        $h = 'sg_h';
        $stand = $pad['installiert']
            ? '<p class="notice">Installiert' . ($pad['version'] !== '' ? ': signoPAD-API Linux ' . $h($pad['version']) : '') . ($pad['zeit'] > 0 ? ', hochgeladen am ' . $h(date('d.m.Y H:i', (int)$pad['zeit'])) : '') . ($pad['von'] !== '' ? ' von ' . $h($pad['von']) : '') . '.</p>'
            : '<p class="muted">Noch nicht hochgeladen. Ohne diese Software kann das Pad nicht angesprochen werden.</p>';
        $o = '<details class="fold" id="pad" data-symbol="import"' . ($pad['installiert'] ? '' : ' open') . '><summary><h2>Pad-Software von signotec</h2>'
            . ($pad['installiert'] ? '<span class="tag ok">erledigt</span>' : '<span class="tag warn">offen</span>') . '</summary><div class="us-body">' . $stand
            . '<p>Die Software zum Ansprechen des Unterschriftenpads liefern wir nicht mit. Sie laden sie bei signotec herunter und hier hoch. So geht es:</p>'
            . '<ol class="us-schritte">'
            . '<li><strong>Herunterladen:</strong> Auf Ihrem Computer bei signotec das Paket <strong>signoPAD-API Linux</strong> herunterladen, eine ZIP-Datei mit dem Namen <code>signoPAD-API_Linux_9.0.1.zip</code> (die Versionsnummer kann neuer sein, rund 7 MB). Direkt: <a href="https://backend.signotec.com/wp-content/uploads/2025/11/signoPAD-API_Linux_9.0.1.zip" target="_blank" rel="noopener noreferrer">Version 9.0.1</a>; neuere Versionen auf <a href="https://www.signotec.com/en/help-centre/signopad-api/" target="_blank" rel="noopener noreferrer">signotec: signoPAD-API</a> unter Download für Linux. Es muss die Linux-Fassung sein, nicht Windows, Java oder Web.</li>'
            . '<li><strong>Nicht entpacken:</strong> Die ZIP-Datei bleibt, wie sie ist. Das Modul sucht sich daraus selbst die zwei nötigen Bibliotheken <code>libSTPadLib.so</code> und <code>libSTCPImageEngine.so</code> (Linux, 64 Bit) und den Lizenztext des Herstellers; alles andere wird verworfen.</li>'
            . '<li><strong>Lizenz lesen:</strong> Laut signotec ist die Nutzung kostenlos, solange nicht mehr als 50 Unterschriftenpads eingesetzt werden. Den Lizenzvertrag finden Sie in der ZIP-Datei im Ordner <code>licenses</code> (<code>signotec endnutzer lizenzvertrag.txt</code>).</li>'
            . '<li><strong>Hochladen:</strong> Unten auf „Datei auswählen“ klicken, die ZIP-Datei wählen, den Haken zum Lizenzvertrag setzen und auf „Hochladen“ klicken. Die Datei darf höchstens 8 MB groß sein.</li>'
            . '<li><strong>Ergebnis:</strong> Unter dem Knopf erscheint „Wird hochgeladen und geprüft“, dann lädt sich die Seite neu und oben steht grün „Installiert: signoPAD-API Linux 9.0.1“ mit Datum und Ihrem Namen. Bei einem Fehler steht der Grund unter dem Knopf (z. B. „keine ZIP-Datei“ oder „In der ZIP-Datei fehlt …“); es wird dann nichts übernommen.</li>'
            . '<li><strong>Neue Version:</strong> Dieselben Schritte noch einmal; die alte Fassung wird ersetzt. „Pad-Software entfernen“ löscht die Bibliotheken wieder.</li>'
            . '</ol>'
            . '<div class="us-upload" data-ablage><label for="pad-datei">ZIP-Datei von signotec (wählen oder hierher ziehen)</label><input type="file" id="pad-datei" accept=".zip,application/zip">'
            . '<label class="check"><input type="checkbox" id="pad-lizenz"> Ich habe den Lizenzvertrag von signotec gelesen und akzeptiere ihn.</label>'
            . '<div class="aktionen"><button class="primary" type="button" id="pad-los" data-ziel="pad-hochladen">Hochladen</button></div>'
            . '<p id="pad-status" class="muted" role="status" aria-live="polite"></p></div>';
        if ($pad['installiert']) $o .= '<form method="post" action="' . self::anker('pad') . '" class="inline us-loeschen">' . $csrfFeld . '<input type="hidden" name="aktion" value="pad-entfernen"><button class="danger small" type="submit" title="Pad-Software entfernen? Das Pad lässt sich danach nicht mehr ansprechen." data-loeschen="Pad-Software entfernen?">Pad-Software entfernen</button></form>';
        return $o . '</div></details>';
    }

    private static function vorlagen(string $csrfFeld, array $vorlagen, ?array $bearbeite): string {
        $h = 'sg_h';
        $o = '<details class="fold" id="vorlagen"' . ($bearbeite ? ' open' : '') . '><summary><h2>Vorlagen und Vertragstexte' . self::hilfe('Platzhalter wie {{patient}} lassen sich unter dem Textfeld per Klick an der Cursorstelle einfügen. Sie werden beim Anlegen des Vorgangs eingesetzt; der Text bleibt danach unverändert. Die mitgelieferten Mustertexte sind nur Beispiele und müssen für Ihre Praxis geprüft werden.') . '</h2></summary><div class="us-body">'
            . '';
        foreach ($vorlagen as $v) {
            $offen = $bearbeite && (int)$bearbeite['id'] === (int)$v['id'];
            $o .= '<details class="fold us-vorlage"' . ($offen ? ' open' : '') . '><summary><strong>' . $h($v['titel']) . '</strong> <span class="muted">' . $h(Seite::ARTEN[$v['art']] ?? $v['art'])
                . ((int)$v['aktiv'] ? '' : ', abgeschaltet') . ((int)$v['muster'] ? ', Mustertext' : '') . '</span></summary>' . self::vorlagenForm($csrfFeld, $offen ? $bearbeite : $v) . '</details>';
        }
        $neu = $bearbeite && (int)$bearbeite['id'] === 0 ? $bearbeite : ['id' => 0, 'art' => 'igel', 'titel' => '', 'text' => '', 'aktiv' => 1];
        $o .= '<details class="fold us-vorlage"' . ($bearbeite && (int)$bearbeite['id'] === 0 ? ' open' : '') . '><summary><strong>Neue Vorlage</strong></summary>' . self::vorlagenForm($csrfFeld, $neu) . '</details>';
        return $o . '</div></details>';
    }

    /** Knöpfe, die einen Platzhalter an der Cursorstelle des Textfelds einfügen (app.js, data-platzhalter). */
    private static function platzhalterKnoepfe(string $ziel): string {
        $h = 'sg_h'; $o = '';
        foreach (Seite::PLATZHALTER as $k => $beschreibung) $o .= '<button type="button" class="small" data-platzhalter="{{' . $h($k) . '}}" data-ziel="' . $h($ziel) . '" title="' . $h($beschreibung) . '">' . $h($k) . '</button>';
        return $o;
    }

    private static function vorlagenForm(string $csrfFeld, array $v): string {
        $h = 'sg_h';
        $id = (int)$v['id'];
        $art = '';
        foreach (Seite::ARTEN as $k => $l) $art .= '<option value="' . $h($k) . '"' . ($k === $v['art'] ? ' selected' : '') . '>' . $h($l) . '</option>';
        $o = '<form method="post" class="us-form">' . $csrfFeld . '<input type="hidden" name="aktion" value="vorlage-speichern"><input type="hidden" name="id" value="' . $id . '">'
            . '<label for="v' . $id . '-art">Art</label><select id="v' . $id . '-art" name="art">' . $art . '</select>'
            . '<label for="v' . $id . '-titel">Titel</label><input id="v' . $id . '-titel" name="titel" maxlength="80" required value="' . $h((string)$v['titel']) . '">'
            . '<label for="v' . $id . '-text">Text</label><textarea id="v' . $id . '-text" name="text" rows="12" maxlength="' . Seite::MAX_TEXT . '" required>' . $h((string)$v['text']) . '</textarea>'
            . '<div class="us-platz" role="group" aria-label="Platzhalter einfügen"><span class="muted">Platzhalter einfügen:</span>' . self::platzhalterKnoepfe('v' . $id . '-text') . '</div>'
            . '<label class="check"><input type="checkbox" name="aktiv" value="1"' . ((int)$v['aktiv'] ? ' checked' : '') . '> Aktiv (in „Neuer Vorgang“ wählbar)</label>'
            . '<div class="aktionen"><button class="primary" type="submit">Speichern</button></div></form>';
        if ($id > 0 && $id === Seite::festeVorlageId()) $o .= '<p class="muted klein-text">Dies ist der IGeL-Vertrag der Kasse: Er bleibt immer erhalten (Art und „Aktiv“ sind fest), der Text ist frei änderbar.</p>';
        elseif ($id > 0) $o .= '<form method="post" class="inline us-loeschen">' . $csrfFeld . '<input type="hidden" name="aktion" value="vorlage-loeschen"><input type="hidden" name="id" value="' . $id . '"><button class="danger small" type="submit" data-loeschen="Vorlage löschen?">Vorlage löschen</button></form>';
        return $o;
    }
}

