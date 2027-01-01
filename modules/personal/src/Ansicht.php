<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * HTML des Moduls im Rahmen von Praxisherz (Karten, Knöpfe, Tags aus core.css; docs/MODUL-GESTALTUNG.md).
 * Start = „Mein Bereich“ (eigene Daten), Team = Liste links und Personalakte mit Reitern rechts (Wahl des Nutzers 02.12.2026),
 * dazu Fristen und die Übersicht „Gehalt und Kosten“; Einstellungen zuletzt.
 */
final class Ansicht {
    public const MELDUNGEN = [
        'verband-neu' => 'Eingetragen.', 'verband-fremd' => 'Eingetragen. Sehen können den Eintrag nur die betroffene Person und wer das Recht „Verbandbuch“ hat.', 'verband-nachtrag' => 'Nachtrag gespeichert.', 'verband-schritte' => 'Schritte gespeichert.',
        'lehr' => 'Gespeichert.', 'lehr-neu' => 'Eingetragen.', 'lehr-weg' => 'Gelöscht.', 'lehr-zeit' => 'Zeitraum eingetragen.', 'lehr-bestaetigt' => 'Zeitraum bestätigt.', 'lehr-abgesagt' => 'Zeitraum abgesagt.',
        'lehr-sperre' => 'Zeitraum gesperrt.', 'lehr-sperre-weg' => 'Sperre aufgehoben.', 'lehr-zusage' => 'Die Zusage wird verschickt.', 'lehr-vorlage' => 'Als Vorlage gespeichert.', 'lehr-archiv' => 'Ins Archiv verschoben.', 'lehr-aktuell' => 'Aus dem Archiv geholt.',
        'akte' => 'Akte gespeichert.', 'akte-neu' => 'Akte angelegt. Als Nächstes den Vertragsstand eintragen.', 'akte-weg' => 'Akte gelöscht.', 'qualifikation' => 'Qualifikationen gespeichert.',
        'vertrag' => 'Vertragsstand gespeichert.', 'vertrag-weg' => 'Vertragsstand gelöscht.', 'gespraech' => 'Gespräch gespeichert.', 'gespraech-weg' => 'Gespräch gelöscht.',
        'nachweis' => 'Eingetragen. Die nächste Fälligkeit ist berechnet. Zertifikat oder Rechnung können Sie gleich als PDF dazulegen.', 'nachweis-weg' => 'Eintrag gelöscht.', 'nachweis-geaendert' => 'Eintrag geändert.', 'fortbildung-soll' => 'Soll gespeichert.', 'dok' => 'Dokument gespeichert.', 'dok-geaendert' => 'Dokument geändert.', 'dok-weg' => 'Dokument gelöscht.',
        'abschnitt' => 'Abschnitt eingetragen.', 'abschnitt-weg' => 'Abschnitt gelöscht.', 'frist' => 'Frist eingetragen.', 'frist-weg' => 'Frist erledigt.', 'tarif' => 'Tarif gespeichert.', 'tarif-import' => 'Tabelle gelesen – bitte die Vorschau prüfen.', 'tarif-import-ok' => 'Tabelle übernommen.', 'tarif-import-weg' => 'Import verworfen.', 'tarif-weg' => 'Fassung gelöscht.', 'rechner' => 'Rechner gespeichert.',
        'art' => 'Gespeichert.', 'art-weg' => 'Gelöscht.', 'art-an' => 'Eingeschaltet.', 'art-ab' => 'Ausgeschaltet. Die Art fehlt jetzt beim Eintragen und unter Fristen; vorhandene Einträge bleiben.', 'art-aus' => 'Es gibt schon Einträge dazu; die Art ist deshalb nur ausgeschaltet.', 'erinnerung' => 'Erinnerungen gespeichert.',
        'zeit' => 'Zeit gespeichert. Die Änderung steht mit Ihrem Grund im Protokoll.', 'zeit-neu' => 'Nachgetragen.', 'zeit-weg' => 'Eintrag gestrichen.', 'zeit-antrag' => 'Korrektur beantragt. Sie gilt, sobald die Praxisleitung sie freigegeben hat.', 'zeit-antrag-zurueck' => 'Korrektur zurückgezogen.', 'zeit-antrag-ja' => 'Freigegeben und eingetragen.', 'zeit-antrag-nein' => 'Abgelehnt. Die Zeit bleibt, wie sie war.', 'urlaub-antrag' => 'Antrag gestellt. Die Praxisleitung entscheidet.', 'urlaub-ein' => 'Eingetragen.', 'urlaub-ja' => 'Genehmigt.', 'urlaub-nein' => 'Abgelehnt.', 'urlaub-zurueck' => 'Antrag zurückgezogen.',
        'urlaub-weg' => 'Eintrag gestrichen.', 'urlaub-jahr' => 'Urlaubskonto gespeichert.', 'konto' => 'Gebucht.', 'konto-weg' => 'Buchung gelöscht.', 'urlaub-einst' => 'Gespeichert.', 'sperre-neu' => 'Urlaubssperre eingetragen.', 'sperre-weg' => 'Urlaubssperre gelöscht.', 'urlaub-kenntnis' => 'Danke. Ihre Bestätigung ist in Ihrer Personalakte festgehalten.', 'urlaub-kenntnis-l' => 'Vermerkt. Der Hinweis steht als übergeben in der Akte.',
        'dienst' => 'Dienst gespeichert.', 'dienst-weg' => 'Dienst gelöscht.', 'dienst-offen' => 'Veröffentlicht. Alle mit Diensten in dieser Woche sehen einen Hinweis.', 'dienst-entwurf' => 'Die Woche ist wieder ein Entwurf.',
        'dienst-muster' => 'Als Musterwoche gespeichert.', 'dienst-muster-weg' => 'Musterwoche gelöscht.', 'dienst-muster-kurz' => 'Letzte Woche aus dem Muster entfernt.', 'dienst-standard' => 'Standard gespeichert.', 'dienst-standard-aus' => 'Es gibt keinen Standard mehr.', 'schicht' => 'Schicht gespeichert.', 'schicht-weg' => 'Schicht gelöscht.', 'tausch-an' => 'Zum Tausch angeboten.', 'tausch-nimmt' => 'Übernommen. Die Praxisleitung bestätigt noch.',
        'tausch-zurueck' => 'Zurückgenommen.', 'tausch-ja' => 'Tausch bestätigt. Der Dienst ist umgetragen.', 'tausch-nein' => 'Tausch abgelehnt.',
        'zeit-akte' => 'Gespeichert.', 'zeit-einst' => 'Zeiterfassung gespeichert.',
        'zeitmodell' => 'Zeitmodell gespeichert.', 'zeitmodell-weg' => 'Zeitmodell gelöscht. Wer es hatte, bekommt jetzt die Vorgabe der Praxis.', 'zeitmodell-vorgabe' => 'Vorgabe gespeichert.',
        'ueberstunden' => 'Als Überstunden freigegeben. Die Zeit zählt jetzt mit.', 'ueberstunden-weg' => 'Entscheidung zurückgenommen.', 'ueberstunden-nicht' => 'Entschieden: Die Zeit wird nicht gewertet. Grund und Name stehen im Rechenweg des Tages.',
        'monat-bestaetigt' => 'Danke – Ihre Zeiten sind bestätigt. Ändert sich danach noch etwas, bestätigen Sie erneut.', 'monat-zu' => 'Monat abgeschlossen. Die Zeiten sind jetzt gesperrt.', 'monat-offen' => 'Monat wieder geöffnet.', 'krank-au' => 'Vermerkt.',
        'meldung' => 'Gemeldet. Die Praxisleitung bestätigt den Eintrag; das Zertifikat können Sie gleich als PDF dazulegen.', 'meldung-zurueck' => 'Meldung zurückgezogen.', 'meldung-ja' => 'Bestätigt und eingetragen.', 'meldung-nein' => 'Nicht bestätigt. Die Person sieht Ihre Antwort in ihrem Bereich.',
        'ausb-stufe' => 'Abgezeichnet.', 'ausb-zurueck' => 'Letzte Stufe zurückgenommen.', 'ausb-schon' => 'Der Stand hatte sich schon geändert. Bitte noch einmal ansehen.', 'ausb-plan' => 'Plan übernommen.', 'ausb-bereich' => 'Bereich gespeichert.', 'ausb-bereich-weg' => 'Bereich gelöscht.', 'ausb-beginn' => 'Beginn gespeichert.',
        'antrag' => 'Antrag gestellt. Die Praxisleitung entscheidet.', 'antrag-ja' => 'Genehmigt.', 'antrag-nein' => 'Abgelehnt.', 'antrag-zurueck' => 'Antrag zurückgezogen.',
        'frist-geaendert' => 'Frist geändert.', 'checkpunkt' => 'Punkt gespeichert.', 'checkpunkt-weg' => 'Punkt gelöscht.', 'zeugnis' => 'Entwurf gespeichert.', 'zeugnis-weg' => 'Entwurf gelöscht.',
    ];
    /** Pfad → [Knopftext, Seitentitel, Symbol, nötiges Recht]; Einstellungen zuletzt. */
    public const SEITEN = ['/' => ['Meine Zeit', 'Meine Zeit', 'start', 'eigenes'], '/dienstplan' => ['Dienstplan', 'Dienstplan', 'kalender', 'eigenes'], '/urlaub' => ['Urlaub', 'Urlaub', 'reise', 'eigenes'], '/verbandbuch' => ['Verbandbuch', 'Verbandbuch', 'pflaster', 'eigenes'], '/team' => ['Team', 'Team', 'team', 'leitung'], '/terminal' => ['Terminal', 'Stempel-Terminal', 'bildschirm', 'terminal'],
        '/einstellungen' => ['Einstellungen', 'Einstellungen', 'einstellungen', 'einst']];
    /** Ohne Zeiterfassung heißt die erste Seite wie bisher. */
    public const START_OHNE_ZEIT = ['Start', 'Mein Bereich', 'start', 'eigenes'];
    /** Reiter der Akte → [Text, nötiges Recht] */
    public const REITER = ['stamm' => ['Stammdaten', 'akte'], 'vertrag' => ['Vertrag und Gehalt', 'gehalt'], 'zeiten' => ['Zeiten', 'zeiten'], 'gespraeche' => ['Gespräche', 'gespraeche'], 'fortbildungen' => ['Fortbildungen', 'fortbildungen'],
        'dokumente' => ['Dokumente', 'akte'], 'zeugnis' => ['Zeugnis', 'akte'], 'verlauf' => ['Verlauf', 'akte']];

    /** @var array<string,bool> eigenes, akte, gehalt, gespraeche, fortbildungen, zeiten, terminal, urlaub, dienstplan, leitung (eines der fünf Leitungsrechte), einst */
    public static array $r = ['eigenes' => true, 'akte' => false, 'gehalt' => false, 'gespraeche' => false, 'fortbildungen' => false, 'zeiten' => false, 'terminal' => false, 'urlaub' => false, 'dienstplan' => false, 'bewerbungen' => false, 'verbandbuch' => false, 'ausbildung' => false, 'leitung' => false, 'einst' => false];
    public static string $csrf = '';
    public static string $login = '';
    public static string $heute = '';
    /** Kann die Basis E-Mails für dieses Modul verschicken, und der Stand der letzten Erinnerung (PraxisherzModul::nachrichtGemerkt). */
    public static bool $mailBereit = false;
    public static ?array $melden = null;

    public static function kopf(string $base, string $csrf): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<meta name="praxisherz-csrf" content="' . pe_h($csrf) . '"><link rel="stylesheet" href="' . pe_h($base) . '/assets/personal.css' . $v('personal.css') . '">'
            . '<script src="' . pe_h($base) . '/assets/personal.js' . $v('personal.js') . '" defer></script><script src="' . pe_h($base) . '/assets/dienstplan.js' . $v('dienstplan.js') . '" defer></script>';
    }

    public static function heute(): string { return self::$heute !== '' ? self::$heute : Zeiten::heute(); }

    public static function u(string $pfad, array $q = []): string {
        $q = array_filter($q, fn($w) => $w !== '' && $w !== null && $w !== 0 && $w !== false);
        return pe_basis() . $pfad . ($q ? '?' . http_build_query($q) : '');
    }

    public static function ico(string $name): string {
        pe_modul();
        return \PraxisherzModul::symbol($name);
    }

    public static function hilfe(string $text): string {
        pe_modul();
        return \PraxisherzModul::hilfe($text);
    }

    /** Schiebeschalter „an/aus“ für eine Listenzeile; schaltet sofort um (wie im Fragebogen, Klasse `schalter` der Basis). */
    public static function schalter(string $aktion, int|string $id, bool $an, string $titel, string $ziel = ''): string {
        $was = '„' . $titel . '“ ' . ($an ? 'ausschalten' : 'einschalten');
        return self::form($aktion, ['id' => $id, 'an' => $an ? '0' : '1'], 'pe-schaltform', $ziel) . '<button class="schalter' . ($an ? ' an' : '') . '" role="switch" aria-checked="' . ($an ? 'true' : 'false')
            . '" title="' . pe_h($was) . '" aria-label="' . pe_h($was) . '"></button><span class="pe-schaltwort" aria-hidden="true">' . ($an ? 'an' : 'aus') . '</span></form>';
    }

    public static function form(string $aktion, array $felder = [], string $klasse = '', string $ziel = ''): string {
        $o = '<form method="post"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($ziel !== '' ? ' action="' . pe_h($ziel) . '"' : '') . '><input type="hidden" name="praxisherz-csrf" value="' . pe_h(self::$csrf) . '">'
            . '<input type="hidden" name="aktion" value="' . pe_h($aktion) . '">';
        foreach ($felder as $k => $w) $o .= '<input type="hidden" name="' . pe_h((string)$k) . '" value="' . pe_h((string)$w) . '">';
        return $o;
    }

    /** Runder roter Mülleimer; core.js fragt an der Stelle nach („Frage ✓ ✕“). */
    public static function muell(string $titel, string $frage): string {
        return '<button class="ib rot" type="submit" title="' . pe_h($titel) . '" aria-label="' . pe_h($titel) . '" data-loeschen="' . pe_h($frage) . '">' . self::ico('loeschen') . '</button>';
    }

    /** Hinweis an jedem Gehaltsrechner: nur eine Hilfe, keine verbindliche Auskunft. */
    public const OHNE_GEWAEHR = '<p class="pe-hin pe-gewaehr"><strong>Ohne Gewähr.</strong> Der Rechner ist nur eine Hilfe zur Orientierung. Er ersetzt weder die Abrechnung Ihres Lohnbüros noch eine steuerliche oder rechtliche Beratung; '
        . 'aus den Zahlen lässt sich kein Anspruch ableiten. Bitte prüfen Sie die Werte selbst.</p>';

    /** Mit „?“ im Text gälte die Beschriftung dem Hilfeknopf (erstes Bedienelement im label): dann über for und aria-label an das Feld binden. @return array{0:string,1:string} */
    private static function beschriften(string $text, string $mehr): array {
        static $n = 0;
        $vor = strstr($text, '<button', true);
        if ($vor === false) return ['<label>' . $text, $mehr];
        $id = 'pe-feld-' . ++$n;
        return ['<label for="' . $id . '">' . $text, $mehr . ' id="' . $id . '" aria-label="' . pe_h(trim(strip_tags($vor))) . '"'];
    }

    public static function feld(string $text, string $name, string $wert, string $typ = 'text', string $mehr = ''): string {
        [$label, $mehr] = self::beschriften($text, $mehr);
        return $label . '<input type="' . $typ . '" name="' . pe_h($name) . '" value="' . pe_h($wert) . '"' . $mehr . '></label>';
    }

    /** @param array<string|int,string> $werte */
    public static function wahl(string $text, string $name, array $werte, string $ist, string $mehr = ''): string {
        [$label, $mehr] = self::beschriften($text, $mehr);
        $o = $label . '<select name="' . pe_h($name) . '"' . $mehr . '>';
        foreach ($werte as $k => $v) $o .= '<option value="' . pe_h((string)$k) . '"' . ((string)$k === $ist ? ' selected' : '') . '>' . pe_h($v) . '</option>';
        return $o . '</select></label>';
    }

    public static function tag(string $text, string $stufe): string { return $text === '' ? '' : '<span class="tag ' . pe_h($stufe) . '">' . pe_h($text) . '</span>'; }

    public static function avatar(array $m, string $klasse = ''): string { return '<span class="pe-av' . ($klasse !== '' ? ' ' . $klasse : '') . (isset(Personal::$farben[(string)($m['login'] ?? '')]) ? ' pf-' . Personal::$farben[(string)$m['login']] : '') . '" aria-hidden="true">' . pe_h(Personal::kuerzel($m)) . '</span>'; }

    public static function meldung(?string $ok, ?string $fehler, ?string $info = null): string {
        if ($fehler !== null && $fehler !== '') return '<p class="error" role="alert">' . pe_h($fehler) . '</p>';
        if ($info !== null && $info !== '') return '<p class="notice" role="status">' . pe_h($info) . '</p>';
        return $ok !== null && isset(self::MELDUNGEN[$ok]) ? '<p class="notice" role="status">' . pe_h(self::MELDUNGEN[$ok]) . '</p>' : '';
    }

    /** Rechte, mit denen Fristen gerechnet werden. */
    private static function fristRechte(): array { return ['akte' => self::$r['akte'], 'gehalt' => self::$r['gehalt'], 'fortbildungen' => self::$r['fortbildungen'], 'gespraeche' => self::$r['gespraeche']]; }

    /** Fristen, die Handeln verlangen: überfällig oder in den nächsten 30 Tagen. */
    /** Überfälliges und alles in den nächsten 30 Tagen; fehlende Nachweise zählen nicht mit (sie stehen in der Liste, sind aber kein Termin). */
    private static function dringend(array $fristen): int { return count(array_filter($fristen, fn($f) => $f['stufe'] !== 'opt' && $f['art'] !== 'fehlt')); }

    /** Knöpfe der Leiste für diese Person, höchstens fünf (Gestaltungsregel). @return array<string,array> */
    private static function leiste(string $route = ''): array {
        $seiten = array_filter(self::SEITEN, static fn(array $s): bool => self::$r[$s[3]]);
        if (!Zeiten::an()) { $seiten['/'] = self::START_OHNE_ZEIT; unset($seiten['/terminal']); }
        // Mit Team-Recht steht das Stempel-Terminal nur unter Einstellungen → Zeiterfassung.
        if (self::$r['leitung'] && $route !== '/terminal') unset($seiten['/terminal']);
        // Wird es mehr, steht das Verbandbuch nicht in der Leiste, sondern unter „Team“ (Leitung) und als Zeile auf der ersten Seite.
        if (count($seiten) > 5) unset($seiten['/verbandbuch']);
        return $seiten;
    }

    /** Hat das Verbandbuch keinen eigenen Knopf in der Leiste? */
    private static function verbandOhneKnopf(): bool { return !isset(self::leiste()['/verbandbuch']); }

    /** Unterzeile „Team“ auch im Verbandbuch, wenn es für diese Person dort steht. */
    public static function verbandReiter(): string { return self::$r['leitung'] && self::verbandOhneKnopf() ? self::teamReiter('verbandbuch', self::dringend(Fristen::alle(self::fristRechte(), self::heute()))) : ''; }

    /** Erste Seite: der Weg zum Verbandbuch, wenn der Knopf fehlt. */
    private static function verbandZeile(): string {
        return self::verbandOhneKnopf() ? '<p class="vb-weg">' . self::ico('pflaster') . '<span>Unfall passiert?</span><a href="' . pe_h(self::u('/verbandbuch')) . '">Ins Verbandbuch eintragen</a></p>' : '';
    }

    /** Seitenkopf: links Modulname und Seitentitel, rechts auf jeder Seite dieselbe Knopfleiste. */
    public static function kopfzeile(string $route, string $titel = ''): string {
        $zaehler = self::$r['leitung'] ? ['/team' => self::dringend(Fristen::alle(self::fristRechte(), self::heute()))] : [];
        if (self::$r['zeiten']) $zaehler['/team'] += count(Zeiten::antraegeOffen());
        if (self::$r['akte']) $zaehler['/team'] += Lehrpraxis::anfragen();
        if (self::$r['bewerbungen']) $zaehler['/team'] = ($zaehler['/team'] ?? 0) + Bewerbungen::neue();
        if (self::$r['urlaub']) $zaehler['/urlaub'] = count(Urlaub::offene()) + Antraege::offene();
        if (self::$r['dienstplan']) $zaehler['/dienstplan'] = count(Dienst::tauschListe(['angenommen']));
        $seiten = self::leiste($route);
        // Verbandbuch als Ansicht unter „Team“: dieser Knopf ist dann der aktuelle
        if (!isset($seiten[$route]) && self::$r['leitung']) $aktuell = '/team';
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Personal</p><h1>' . pe_h($titel !== '' ? $titel : ($seiten[$route] ?? self::SEITEN[$route])[1]) . '</h1></div><nav class="start-tools" aria-label="Personal">';
        foreach ($seiten as $pfad => [$text, , $symbol]) {
            $n = (int)($zaehler[$pfad] ?? 0);
            $o .= '<a class="button ' . ($pfad === ($aktuell ?? $route) ? 'primary' : 'secondary') . ' mit-icon" href="' . pe_h(self::u($pfad)) . '"' . ($pfad === ($aktuell ?? $route) ? ' aria-current="page"' : '') . '>' . self::ico($symbol) . pe_h($text)
                . ($n > 0 ? '<span class="zaehler">' . $n . '</span>' : '') . '</a>';
        }
        return $o . '</nav></header>';
    }

    public static function wert(string $klein, string $gross, string $unten = ''): string {
        return '<div class="pe-wert"><small>' . pe_h($klein) . '</small><strong>' . pe_h($gross) . '</strong>' . ($unten !== '' ? '<em>' . pe_h($unten) . '</em>' : '') . '</div>';
    }

    /** Eine Zeile der Fristenliste. $mitName: Name der Person als Link in die Akte. */
    public static function fristZeile(array $f, bool $mitName, string $zurueck = ''): string {
        $wann = $f['art'] === 'fehlt' ? '' : Personal::d($f['datum']);   // „fehlt“ steht als Marke in der Zeile
        $klein = array_filter([$mitName ? '<a href="' . pe_h(self::u('/team', ['id' => $f['mitarbeiter'], 'reiter' => $f['reiter']])) . '">' . pe_h($f['name']) . '</a>' : '', pe_h($f['klein'])], fn($t) => $t !== '');
        $o = '<li class="pe-frist ' . pe_h($f['stufe']) . '"><span class="pe-wann">' . pe_h($wann) . '</span><span class="pe-was">' . pe_h($f['titel']) . ($klein ? '<small>' . implode(' · ', $klein) . '</small>' : '') . '</span>'
            . self::tag($f['art'] === 'fehlt' ? 'fehlt' : Fristen::wann($f['tage']), $f['stufe']);
        if ($f['art'] === 'eigene' && self::$r['akte'] && $zurueck !== '') {
            $o .= self::form('frist-erledigt', ['id' => $f['id']], 'inline', $zurueck) . '<button class="ib" type="submit" title="Als erledigt abhaken" aria-label="Als erledigt abhaken">' . self::ico('haken') . '</button></form>'
                . self::sprung(self::u('/team', ['id' => $f['mitarbeiter'], 'reiter' => 'stamm', 'frist' => $f['id']]) . '#frist', 'Frist ändern', 'bearbeiten', 'Frist „' . $f['titel'] . '“ ändern');
        } elseif (in_array($f['art'], ['fehlt', 'nachweis'], true) && self::$r['fortbildungen'] && (int)$f['id'] > 0) {
            // direkt zum Formular „Eintragen“ der Akte, Art vorgewählt
            $o .= self::eintragenLink((int)$f['mitarbeiter'], (int)$f['id'], $f['titel']);
        } elseif ($f['art'] === 'gespraech' && self::$r['gespraeche']) {
            $o .= self::sprung(self::u('/team', ['id' => $f['mitarbeiter'], 'reiter' => 'gespraeche', 'vorlage' => 'wahl']), 'Gespräch eintragen', 'plus', '', 'Gespräch');
        } elseif ($f['art'] === 'stufe' && self::$r['gehalt']) {
            $o .= self::sprung(self::u('/team', ['id' => $f['mitarbeiter'], 'reiter' => 'vertrag', 'neu' => 1]) . '#stand', 'Neuen Vertragsstand eintragen', 'plus', '', 'Vertrag ändern');
        } elseif ($f['art'] === 'vertrag' && self::$r['gehalt']) {
            $o .= self::sprung(self::u('/team', ['id' => $f['mitarbeiter'], 'reiter' => 'vertrag']), 'Vertragsstände ansehen', 'ansehen');
        } elseif (in_array($f['art'], ['probezeit', 'befristung'], true) && self::$r['akte']) {
            $o .= self::sprung(self::u('/team', ['id' => $f['mitarbeiter'], 'reiter' => 'stamm']) . '#stammdaten', 'Stammdaten ändern', 'bearbeiten');
        }
        return $o . '</li>';
    }

    /** Runder Knopf in einer Liste, der direkt zur passenden Stelle führt (Formular, Reiter). */
    private static function sprung(string $href, string $titel, string $symbol, string $aria = '', string $wort = ''): string {
        if ($wort !== '') return '<a class="button secondary small mit-icon pe-sprung" href="' . pe_h($href) . '" title="' . pe_h($titel) . '" aria-label="' . pe_h($aria !== '' ? $aria : $titel) . '">' . self::ico($symbol) . pe_h($wort) . '</a>';
        return '<a class="ib" href="' . pe_h($href) . '" title="' . pe_h($titel) . '" aria-label="' . pe_h($aria !== '' ? $aria : $titel) . '">' . self::ico($symbol) . '</a>';
    }

    /** Runder Knopf zum Formular „Eintragen“ im Reiter Fortbildungen, Art vorgewählt. */
    private static function eintragenLink(int $ma, int $art, string $was): string {
        return self::sprung(self::u('/team', ['id' => $ma, 'reiter' => 'fortbildungen', 'art' => $art]) . '#eintragen', 'Eintragen', 'plus', $was . ' eintragen', 'Eintragen');
    }

    /** Zeile „Fortbildungsstunden <Jahr>: Ist von Soll“ mit Marke; leer, wenn weder Stunden noch Soll. */
    public static function stundenZeile(int $ma, string $heute): string {
        $jahr = (int)substr($heute, 0, 4);
        $ist = Nachweise::stundenJahr($ma, $jahr);
        $soll = Nachweise::soll();
        if ($ist <= 0 && $soll <= 0) return '';
        $text = Personal::komma($ist, 1) . ($soll > 0 ? ' von ' . Personal::komma($soll, 1) : '') . ' Std.';
        return '<p class="pe-hin pe-stunden">Fortbildungsstunden ' . $jahr . ': ' . ($soll > 0 ? self::tag($text, $ist >= $soll ? 'ok' : 'warn') : '<strong>' . pe_h($text) . '</strong>')
            . ($soll > 0 && $ist < $soll ? ' <small class="muted">noch ' . Personal::komma($soll - $ist, 1) . ' Std. bis zum Soll</small>' : '') . '</p>';
    }

    // ---- Start: Mein Bereich ---------------------------------------------------------------------------------------------

    public static function start(string $meldung, array $get = []): string {
        $o = '<div class="pe">' . self::kopfzeile('/') . $meldung . self::verbandZeile();
        $m = Personal::zumLogin(self::$login, self::heute());
        if (!$m) {
            pe_modul();
            if (self::$r['leitung'] || self::$r['urlaub'] || self::$r['dienstplan']) return $o . self::leitungsStart() . '</div>';
            return $o . '<section class="card">' . \PraxisherzModul::leer('person', 'Mit Ihrem Konto ist noch keine Personalakte verknüpft. Die Praxisleitung trägt das in der Akte unter „Konto in Praxisherz“ ein.') . '</section></div>';
        }
        $o .= DienstAnsicht::einspringenKarten((int)$m['id'], self::u('/')) . UrlaubAnsicht::restKarte($m, self::u('/'));
        $v = Personal::vertrag($m['id'], self::heute());
        if (Zeiten::an() && (int)$m['zeit'] === 1) {
            $o .= ZeitAnsicht::luecken($m) . '<div class="pe-zeit-oben">' . ZeitAnsicht::uhr($m) . ZeitAnsicht::woche($m) . '</div>' . self::meineKacheln($m) . '<section class="card"><h2>Meine Zeiten</h2>' . ZeitAnsicht::monat($m, $get, '/', [], false) . '</section>';
        } else $o .= self::meineKacheln($m);
        $o .= '<div class="pe-zwei-gleich"><section class="card"><h2>Mein Vertrag</h2>';
        if ($v) {
            $g = Tarif::gehalt($m, $v, self::heute());
            $o .= '<div class="pe-werte">' . self::wert('Arbeitszeit', Personal::komma((float)$v['stunden']) . ' Std. / Woche', (int)$v['tage'] . ' Tage · ' . Urlaub::jahrText($m, $v) . ' Urlaubstage im Jahr')
                . self::wert('In der Praxis seit', $m['eintritt'] !== '' ? Personal::d($m['eintritt']) : '–', '') . '</div>';
            $o .= self::urlaubZettel($m, $v, (int)substr(self::heute(), 0, 4), true, true);
            // Gehalt nicht offen auf der Startseite (Wunsch des Nutzers): erst nach dem Aufklappen sichtbar, damit niemand am Bildschirm mitliest
            $n = Tarif::naechsteStufe($m, $v, self::heute());
            if ($v['modus'] !== 'ohne') $o .= '<details class="how pe-mein-gehalt" id="mein-gehalt"><summary>Mein Gehalt anzeigen</summary><div class="pe-werte">'
                . self::wert($v['modus'] === 'tarif' ? (($g['tarif']['kurz'] ?? 'TG') === 'EG' ? 'Entgeltgruppe · Stufe' : 'Tätigkeitsgruppe · Berufsjahre') : 'Vergütung', $v['modus'] === 'tarif' ? Tarif::gruppeText($g['tarif'], $g['gruppe']) . ' · ' . $g['stufe_text'] : ($v['modus'] === 'azubi' ? $g['stufe_text'] : ($v['modus'] === 'stunde' ? 'Stundenlohn ' . Personal::euro((int)$v['lohn_cent']) : 'frei vereinbart')),
                    in_array($v['modus'], ['frei', 'stunde'], true) ? '' : (string)$g['tarif']['name'])
                . self::wert($v['modus'] === 'stunde' ? 'Im Monat etwa (brutto)' : 'Monatsgehalt brutto', Personal::euro($g['monat_cent']), $v['modus'] === 'stunde' ? 'bei den vereinbarten Stunden; bezahlt werden die gearbeiteten' : '') . '</div>'
                . ($v['modus'] === 'tarif' ? self::stufenLeiste($g) : '')
                . ($n ? '<p class="pe-hin">' . pe_h($n['titel']) . ' am <strong>' . Personal::d($n['datum']) . '</strong></p>' : '') . '</details>';
            $k = Personal::vertragKuenftig($m['id'], self::heute());
            if ($k) $o .= '<p class="pe-hin">Ab ' . Personal::d((string)$k['ab']) . ' gilt: ' . pe_h(Personal::komma((float)$k['stunden'])) . ' Std. / Woche.</p>';
        } else $o .= '<p class="muted leerstand">Noch kein Vertragsstand eingetragen.</p>';
        $o .= '</section><section class="card"><h2>Für mich</h2>';
        $eigene = array_values(array_filter(Fristen::alle(['akte' => true, 'gehalt' => true, 'fortbildungen' => true, 'gespraeche' => true], self::heute(), null, $m['id']),
            fn($f) => in_array($f['art'], ['nachweis', 'fehlt', 'gespraech', 'stufe', 'probezeit', 'befristung', 'vertrag'], true)));
        if ($eigene) {
            $o .= '<ul class="pe-fristen">';
            foreach ($eigene as $f) $o .= self::fristZeile(['klein' => in_array($f['art'], ['stufe', 'befristung'], true) ? '' : $f['klein']] + $f, false);
            $o .= '</ul>';
        } else $o .= '<p class="muted leerstand">Für Sie steht nichts an.</p>';
        $o .= '</section></div>' . self::meineEinarbeitung($m) . AusbildungAnsicht::meine($m) . '<section class="card"><h2>Meine Fortbildungen und Nachweise</h2>' . self::stundenZeile((int)$m['id'], self::heute())
            . '<p class="pe-knoepfe">' . self::nachweisDruck((int)$m['id'], (int)substr(self::heute(), 0, 4)) . '</p>' . self::nachweisTabelle(Nachweise::liste($m['id']), false, $m['id']) . self::meineQualifikationen($m) . self::melden($m, $get)
            . '</section>';
        return $o . '</div>';
    }

    /** Meine Zeit: nächster Dienst und Resturlaub als Kacheln mit direktem Weg. */
    private static function meineKacheln(array $m): string {
        $heute = self::heute();
        $jetzt = (int)date('G', Zeiten::jetzt()) * 60 + (int)date('i', Zeiten::jetzt());
        $d = Dienst::naechster((int)$m['id'], $heute, $jetzt);
        if ($d) {
            $tag = (string)$d['datum'];
            $wann = ($tag === $heute ? 'Heute, ' : ($tag === Zeiten::plus($heute, 1) ? 'Morgen, ' : '')) . Zeiten::wochentag($tag) . ' ' . substr($tag, 8, 2) . '.' . substr($tag, 5, 2) . '.';
            $platz = DienstAnsicht::platzText($d);
            $dienst = '<strong>' . pe_h($wann . ' ' . Dienst::spanne($d)) . '</strong><em>' . pe_h($platz !== '' ? $platz : 'ohne Arbeitsplatz') . '</em>';
        } else $dienst = '<strong>keiner eingetragen</strong><em>im veröffentlichten Dienstplan</em>';
        $jahr = (int)substr($heute, 0, 4);
        $frei = Personal::vertrag((int)$m['id'], $heute) ? Personal::komma(Urlaub::konto($m, $jahr)['frei'], 1) . ' Tage' : '–';
        return '<div class="pe-kacheln"><a class="card pe-kachel" href="' . pe_h(Ansicht::u('/dienstplan', $d ? ['woche' => Zeiten::montag((string)$d['datum'])] : [])) . '">' . self::ico('kalender') . '<span><small>Nächster Dienst</small>' . $dienst . '</span></a>'
            . '<div class="card pe-kachel">' . self::ico('reise') . '<span><small>Noch frei ' . $jahr . '</small><strong>' . pe_h($frei) . '</strong><em><a href="' . pe_h(self::u('/urlaub')) . '">Mein Urlaub</a></em></span>'
            . '<a class="button secondary mit-icon" href="' . pe_h(self::u('/urlaub', ['neu' => 1])) . '">' . self::ico('plus') . 'Urlaub beantragen</a></div></div>';
    }

    /** Startseite der Leitung ohne eigene Akte: was wartet, wer da ist; darunter der Weg zur eigenen Akte. */
    private static function leitungsStart(): string {
        $punkte = [];
        if (self::$r['urlaub'] && ($n = count(Urlaub::offene()))) $punkte[] = [$n === 1 ? '1 Urlaubsantrag' : $n . ' Urlaubsanträge', self::u('/urlaub', ['ansicht' => 'antraege']), 'Entscheiden'];
        if (self::$r['urlaub'] && ($n = Antraege::offene())) $punkte[] = [$n === 1 ? '1 weiterer Antrag' : $n . ' weitere Anträge', self::u('/urlaub', ['ansicht' => 'sonst']), 'Entscheiden'];
        if (self::$r['dienstplan'] && ($n = count(Dienst::tauschListe(['angenommen'])))) $punkte[] = [$n === 1 ? '1 Diensttausch' : $n . ' Tauschwünsche', self::u('/dienstplan', ['ansicht' => 'tausch']), 'Bestätigen'];
        if (self::$r['zeiten'] && ($n = count(Zeiten::antraegeOffen()))) $punkte[] = [$n === 1 ? '1 Zeitkorrektur' : $n . ' Zeitkorrekturen', self::u('/team', ['ansicht' => 'zeiten']), 'Freigeben'];
        if (self::$r['leitung'] && ($n = self::dringend(Fristen::alle(self::fristRechte(), self::heute())))) $punkte[] = [$n === 1 ? '1 dringende Frist' : $n . ' dringende Fristen', self::u('/team', ['ansicht' => 'fristen']), 'Ansehen'];
        if (self::$r['bewerbungen'] && ($n = Bewerbungen::neue())) $punkte[] = [$n === 1 ? '1 neue Bewerbung' : $n . ' neue Bewerbungen', self::u('/team', ['ansicht' => 'bewerbungen']), 'Ansehen'];
        if (self::$r['verbandbuch'] && Verbandbuch::faellig(VerbandbuchAnsicht::$wer, true)) $punkte[] = ['Schritte im Verbandbuch', self::u('/verbandbuch'), 'Ansehen'];
        $o = '<section class="card"><h2>Zu erledigen</h2>';
        if ($punkte) {
            $o .= '<ul class="pe-liste">';
            foreach ($punkte as [$text, $ziel, $wort]) $o .= '<li><strong>' . pe_h($text) . '</strong><a class="button secondary small" href="' . pe_h($ziel) . '">' . $wort . '</a></li>';
            $o .= '</ul>';
        } else $o .= '<p class="muted leerstand">Nichts offen.</p>';
        $o .= '</section>' . (self::$r['zeiten'] ? ZeitAnsicht::heuteKarte() : '');
        return $o . '<p class="pe-hin">Mit Ihrem Konto ist keine Personalakte verknüpft; Stempeluhr, eigene Dienste und Urlaub gibt es erst damit. '
            . (self::$r['akte'] ? '<a href="' . pe_h(self::u('/team', ['neu' => 1])) . '">Eigene Akte anlegen</a> oder in einer <a href="' . pe_h(self::u('/team')) . '">vorhandenen Akte</a> unter „Konto in Praxisherz“ Ihr Konto wählen.' : 'Bitte die Praxisleitung fragen.') . '</p>';
    }

    /** Mein Bereich: der eigene Einarbeitungsplan mit Stand; freigegebene Punkte hakt die Person selbst ab. */
    private static function meineEinarbeitung(array $m): string {
        $st = Checklisten::stand((int)$m['id'], 'einarbeitung');
        if ($st['gesamt'] === 0 || ($st['offen'] === 0 && $m['eintritt'] !== '' && $m['eintritt'] < date('Y-m-d', strtotime(self::heute() . ' -1 year')))) return '';
        $hier = self::u('/') . '#einarbeitung';
        $o = '<section class="card" id="einarbeitung"><h2>Meine Einarbeitung ' . self::tag($st['erledigt'] . ' von ' . $st['gesamt'] . ' erledigt', $st['offen'] === 0 ? 'ok' : 'warn') . '</h2><ul class="pe-fristen pe-punkte">';
        foreach ($st['punkte'] as $f) {
            $tage = (int)round((strtotime($f['datum'] . ' 12:00:00 UTC') - strtotime(self::heute() . ' 12:00:00 UTC')) / 86400);
            $o .= '<li class="pe-frist' . ($f['erledigt'] > 0 ? ' pe-erledigt' : ($tage < 0 ? ' err' : '')) . '"><span class="pe-wann">' . Personal::d((string)$f['datum']) . '</span><span class="pe-was">' . pe_h((string)$f['titel'])
                . ($f['erledigt'] > 0 ? '<small>erledigt am ' . date('d.m.Y', $f['erledigt']) . '</small>' : '') . '</span>'
                . ($f['erledigt'] > 0 ? self::tag('erledigt', 'ok') : ($f['selbst'] ? self::form('frist-erledigt', ['id' => $f['id']], 'inline', $hier) . '<button class="button secondary small mit-icon" type="submit">' . self::ico('haken') . 'Erledigt</button></form>' : self::tag('Praxisleitung', 'opt'))) . '</li>';
        }
        return $o . '</ul><p class="pe-hin">Punkte mit „Erledigt“ haken Sie selbst ab, sobald sie geschafft sind; die übrigen hakt die Praxisleitung ab.</p></section>';
    }

    /** Mein Bereich: eine besuchte Fortbildung selbst melden (gilt nach Bestätigung); eigene offene und abgelehnte Meldungen mit PDF-Ablage. */
    private static function melden(array $m, array $get): string {
        $hier = self::u('/') . '#melden';
        $arten = [];
        foreach (Nachweise::arten() as $a) if ($a['bereich'] === 'fortbildung') $arten[$a['id']] = $a['name'];
        foreach (Nachweise::arten() as $a) if ($a['bereich'] !== 'fortbildung') $arten[$a['id']] = $a['name'] . ' (' . Nachweise::BEREICHE[$a['bereich']] . ')';
        $o = '<h3 id="melden">Fortbildung melden ' . self::hilfe('Sie waren auf einer Fortbildung? Melden Sie sie hier mit Datum und Stunden und legen Sie das Zertifikat als PDF dazu. Die Praxisleitung bestätigt den Eintrag; erst dann zählt er. Bei Rückfragen sehen Sie hier die Antwort.') . '</h3>';
        $meld = Nachweise::meldungen($m['id'], null);
        $o .= self::meldungen($meld, $hier, false, false);
        // PDF zur gerade gemeldeten (oder gewählten) Meldung
        $mid = (int)($get['meldung'] ?? 0);
        $g = $mid > 0 ? Nachweise::meldung($mid) : null;
        if ($g && $g['mitarbeiter'] === (int)$m['id'] && $g['status'] === 'offen') {
            $o .= '<div class="pe-nw-neu" id="meldung-pdf"><h4>Zertifikat zu „' . pe_h((string)$g['art_name']) . ' vom ' . Personal::d((string)$g['datum']) . '“ dazulegen</h4>'
                . '<div class="pe-form">' . self::wahl('Art des Dokuments', 'kategorie', ['zertifikat' => Dokumente::KATEGORIEN['zertifikat'], 'rechnung' => Dokumente::KATEGORIEN['rechnung']], 'zertifikat', ' id="pe-kat-meldung"') . '</div>'
                . '<div class="pe-ablage" data-hochladen="' . pe_h(pe_basis() . '/hochladen?ma=' . $m['id'] . '&meldung=' . $mid) . '" data-weiter="' . pe_h(self::u('/') . '?meldung=' . $mid) . '#meldung-pdf" data-kategorie="pe-kat-meldung" tabindex="0" role="button">' . self::ico('pdf')
                . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB je Datei)</small><input type="file" accept="application/pdf,.pdf" multiple hidden><p class="pe-ablage-stand" role="status" hidden></p></div>'
                . '<p class="actions"><a class="button secondary" href="' . pe_h($hier) . '">Fertig</a></p></div>';
        }
        if (!$arten) return $o;
        return $o . self::form('nachweis-melden', [], 'pe-form', $hier) . '<div class="pe-felder">' . self::wahl('Was', 'art', $arten, (string)array_key_first($arten)) . self::feld('Datum', 'datum', self::heute(), 'date', ' required')
            . self::feld('Stunden', 'stunden', '', 'text', ' inputmode="decimal" maxlength="6"') . self::feld('Anbieter', 'anbieter', '', 'text', ' maxlength="100"') . self::feld('Notiz', 'notiz', '', 'text', ' maxlength="300"') . '</div>'
            . '<p class="actions"><button class="secondary mit-icon">' . self::ico('plus') . 'Melden</button></p></form>';
    }

    public static function stufenLeiste(array $g): string {
        $t = $g['tarif'];
        $o = '<div class="pe-stufen" role="img" aria-label="Stufe ' . ($g['stufe'] + 1) . ' von ' . count($t['stufen']) . '">';
        foreach ($t['stufen'] as $i => $ab) {
            $o .= '<span class="' . ($i < $g['stufe'] ? 'war' : ($i === $g['stufe'] ? 'ist' : '')) . '">' . (isset($t['stufen'][$i + 1]) ? $ab . '.–' . ($t['stufen'][$i + 1] - 1) . '.' : 'ab ' . $ab . '.') . '</span>';
        }
        return $o . '</div>';
    }

    /** Alle Einträge einer Person mit ihren PDFs (Zertifikat, Rechnung). $darf = Kosten, Löschen und „PDF dazulegen“ (Recht fortbildungen). */
    public static function nachweisTabelle(array $liste, bool $darf, int $ma): string {
        if (!$liste) return '<p class="muted leerstand">Noch keine Einträge.</p>';
        $hier = self::u('/team', ['id' => $ma, 'reiter' => 'fortbildungen']);
        $doks = Dokumente::fuerNachweise($ma);
        $o = '<div class="pe-breit"><table><tr><th>Datum</th><th>Was</th><th>Gültig bis</th><th>Stunden</th><th>Anbieter, Notiz</th><th>PDF</th>' . ($darf ? '<th>Kosten</th><th><span class="pe-unsichtbar">Aktionen</span></th>' : '') . '</tr>';
        foreach ($liste as $n) {
            $o .= '<tr><td>' . Personal::d((string)$n['datum']) . '</td><td><strong>' . pe_h((string)$n['art_name']) . '</strong><br><small>' . Nachweise::BEREICHE[$n['bereich']] . '</small></td>'
                . '<td>' . ($n['bis'] !== '' ? Personal::d((string)$n['bis']) : '–') . '</td><td>' . ((float)$n['stunden'] > 0 ? Personal::komma((float)$n['stunden']) : '–') . '</td>'
                . '<td>' . pe_h(implode(' · ', array_filter([(string)$n['anbieter'], (string)$n['notiz']], fn($t) => $t !== ''))) . '</td><td>' . self::nachweisDoks($doks[(int)$n['id']] ?? []) . '</td>';
            if ($darf) $o .= '<td>' . ((int)$n['kosten_cent'] > 0 ? Personal::euro((int)$n['kosten_cent']) : '–') . '</td><td class="pe-rechts">'
                . '<a class="ib" href="' . pe_h($hier . '&neu=' . (int)$n['id'] . '#neu') . '" title="PDF dazulegen" aria-label="PDF zu ' . pe_h((string)$n['art_name']) . ' vom ' . Personal::d((string)$n['datum']) . ' dazulegen">' . self::ico('pdf') . '</a>'
                . '<a class="ib" href="' . pe_h($hier . '&nw=' . (int)$n['id'] . '#nw') . '" title="Eintrag ändern" aria-label="' . pe_h((string)$n['art_name']) . ' vom ' . Personal::d((string)$n['datum']) . ' ändern">' . self::ico('bearbeiten') . '</a>'
                . self::form('nachweis-loeschen', ['id' => (int)$n['id']], 'inline', $hier) . self::muell('Eintrag löschen', 'Eintrag löschen? Die PDFs bleiben unter „Dokumente“.') . '</form></td>';
            $o .= '</tr>';
        }
        return $o . '</table></div>';
    }

    /** Verweise auf die PDFs eines Eintrags (öffnen im neuen Tab), sonst „–“. */
    private static function nachweisDoks(array $doks): string {
        if (!$doks) return '<span class="muted">–</span>';
        $o = [];
        foreach ($doks as $d) $o[] = '<a class="pe-dok" href="' . pe_h(pe_basis() . '/dokument/' . (int)$d['id']) . '" target="_blank" rel="noopener" title="' . pe_h((Dokumente::KATEGORIEN[$d['kategorie']] ?? 'Dokument') . ', ' . self::groesse((int)$d['groesse'])) . '">'
            . self::ico('pdf') . ' ' . pe_h((string)$d['titel']) . '</a>';
        return implode('<br>', $o);
    }

    // ---- Team ------------------------------------------------------------------------------------------------------------

    /** Reiter der Seite Team = große Überschrift der geöffneten Ansicht */
    private const TEAM = ['' => 'Akten', 'fristen' => 'Fristen', 'zeiten' => 'Zeiten', 'fortbildungen' => 'Fortbildungen', 'ausbildung' => 'Ausbildung', 'gehalt' => 'Gehalt und Kosten', 'lehrpraxis' => 'Lehrpraxis', 'bewerbungen' => 'Bewerbungen', 'homepage' => 'Stellen und Lehrplätze', 'verbandbuch' => 'Verbandbuch'];

    /** Eines der Rechte, mit denen man Akten und Fristen des Teams sieht (nur „Bewerbungen“ oder „Ausbildung“ genügt nicht). */
    private static function aktenRecht(): bool { return self::$r['akte'] || self::$r['gehalt'] || self::$r['gespraeche'] || self::$r['fortbildungen'] || self::$r['zeiten']; }

    /** Unterzeile der Seite Team: Akten | Fristen | Gehalt und Kosten. */
    private static function teamReiter(string $ansicht, int $dringend): string {
        $o = '<nav class="unter-reiter" aria-label="Ansichten">';
        foreach (['' => self::aktenRecht(), 'fristen' => self::aktenRecht(), 'zeiten' => self::$r['zeiten'], 'fortbildungen' => self::$r['fortbildungen'], 'ausbildung' => self::$r['ausbildung'] && ($ansicht === 'ausbildung' || Ausbildung::azubis()), 'gehalt' => self::$r['gehalt'], 'lehrpraxis' => self::$r['akte'], 'bewerbungen' => self::$r['bewerbungen'],
            'homepage' => self::$r['akte'] || self::$r['bewerbungen'], 'verbandbuch' => self::verbandOhneKnopf()] as $k => $darf) {
            if (!$darf) continue;
            $text = ['gehalt' => 'Gehalt', 'homepage' => 'Stellen'][$k] ?? self::TEAM[$k];   // kurz, damit alle Ansichten auch in schmalen Fenstern in eine Zeile passen
            $o .= '<a href="' . pe_h($k === 'verbandbuch' ? self::u('/verbandbuch') : self::u('/team', ['ansicht' => $k])) . '"' . ($k === $ansicht ? ' class="on" aria-current="page"' : '') . (in_array($k, ['gehalt', 'homepage'], true) ? ' title="' . self::TEAM[$k] . '"' : '') . '>' . $text . ($k === 'fristen' && $dringend > 0 ? ' <span class="zaehler">' . $dringend . '</span>' : '') . ($k === 'zeiten' && ($offen = count(Zeiten::antraegeOffen())) > 0 ? ' <span class="zaehler">' . $offen . '</span>' : '')
                . ($k === 'fortbildungen' && ($offen = count(Nachweise::meldungen())) > 0 ? ' <span class="zaehler">' . $offen . '</span>' : '')
                . ($k === 'lehrpraxis' && ($offen = Lehrpraxis::anfragen()) > 0 ? ' <span class="zaehler">' . $offen . '</span>' : '')
                . ($k === 'bewerbungen' && ($offen = Bewerbungen::neue()) > 0 ? ' <span class="zaehler">' . $offen . '</span>' : '') . '</a>';
        }
        return $o . '</nav>';
    }

    /** @param list<array{login:string,name:string}> $personen Konten der Basis */
    public static function team(string $meldung, array $get, array $personen): string {
        $ansicht = in_array($get['ansicht'] ?? '', ['fristen', 'gehalt', 'zeiten', 'fortbildungen', 'ausbildung', 'lehrpraxis', 'bewerbungen', 'homepage'], true) ? (string)$get['ansicht'] : '';
        if ($ansicht !== '' && $ansicht !== 'fristen' && !($ansicht === 'homepage' ? self::$r['akte'] || self::$r['bewerbungen'] : self::$r[$ansicht === 'lehrpraxis' ? 'akte' : $ansicht])) $ansicht = '';
        // Nur das Recht „Bewerbungen“ oder „Ausbildung“: gleich dorthin (Akten und Fristen sieht diese Person nicht).
        if (in_array($ansicht, ['', 'fristen'], true) && !self::aktenRecht()) $ansicht = self::$r['bewerbungen'] ? 'bewerbungen' : 'ausbildung';
        $fristen = Fristen::alle(self::fristRechte(), self::heute());
        $o = '<div class="pe">' . self::kopfzeile('/team', self::TEAM[$ansicht]) . self::teamReiter($ansicht, self::dringend($fristen)) . $meldung;
        if ($ansicht === 'fristen') return $o . self::fristenSeite($fristen) . '</div>';
        if ($ansicht === 'fortbildungen') return $o . self::fortbildungenSeite($get) . '</div>';
        if ($ansicht === 'ausbildung') return $o . AusbildungAnsicht::seite($get) . '</div>';
        if ($ansicht === 'gehalt') return $o . self::gehaltSeite($get) . '</div>';
        if ($ansicht === 'zeiten') return $o . ZeitAnsicht::teamSeite($get) . '</div>';
        if ($ansicht === 'lehrpraxis') return $o . LehrAnsicht::seite($get) . '</div>';
        if ($ansicht === 'homepage') return $o . HomepageAnsicht::seite($get) . '</div>';
        if ($ansicht === 'bewerbungen') return $o . BewerbungAnsicht::seite($get) . '</div>';

        $zeige = in_array($get['zeige'] ?? '', ['weg', 'alle'], true) ? (string)$get['zeige'] : '';
        $alle = Personal::liste(null, self::heute());
        $aktiv = array_values(array_filter($alle, fn($m) => $m['aktiv']));
        $weg = array_values(array_filter($alle, fn($m) => !$m['aktiv']));
        $liste = $zeige === 'weg' ? $weg : ($zeige === 'alle' ? $alle : $aktiv);
        $id = (int)($get['id'] ?? 0);
        $neu = $id === 0 && ($get['neu'] ?? '') === '1' && self::$r['akte'];
        $m = $neu ? null : ($id > 0 ? Personal::mitarbeiter($id, self::heute()) : ($liste[0] ?? null));
        // Je Person die dringendste Frist für Streifen und Marke
        $je = [];
        foreach ($fristen as $f) $je[$f['mitarbeiter']] ??= $f;   // nach Datum sortiert: Überfälliges steht vorn

        // Am Handy entweder die Liste oder die Akte (pe-offen), am PC beides nebeneinander
        $o .= '<div class="pe-zwei' . ($id > 0 || $neu ? ' pe-offen' : ' pe-uebersicht') . '"><aside class="vg-spalte"><div class="vg-kopf"><h2>Team</h2>' . (self::$r['akte'] ? '<a class="ib haupt" href="' . pe_h(self::u('/team', ['neu' => 1])) . '" title="Neue Akte anlegen" aria-label="Neue Akte anlegen">' . self::ico('plus') . '</a>' : '') . '</div>'
            . '<div class="vg-reiter">';
        foreach (['' => ['Aktiv', count($aktiv)], 'weg' => ['Ausgeschieden', count($weg)], 'alle' => ['Alle', count($alle)]] as $k => [$text, $n]) {
            $o .= '<a class="vg-tab' . ($k === $zeige ? ' on' : '') . '" href="' . pe_h(self::u('/team', ['zeige' => $k])) . '">' . $text . '<span class="n">' . $n . '</span></a>';
        }
        $o .= '</div><input type="search" placeholder="Name suchen" aria-label="Name suchen" data-pe-suche><div class="vg-liste">';
        foreach ($liste as $x) {
            $f = $je[$x['id']] ?? null;
            $v = self::$r['gehalt'] || self::$r['akte'] ? Personal::vertrag($x['id'], self::heute()) : null;
            $klein = array_filter([$x['beruf'] !== '' ? $x['beruf'] : Personal::ARTEN[$x['art']], $v ? Personal::komma((float)$v['stunden']) . ' Std.' : ''], fn($t) => $t !== '');
            $farbe = !$x['aktiv'] ? 'grau' : ($f ? ($f['stufe'] === 'err' ? 'rot' : ($f['stufe'] === 'warn' ? 'gelb' : 'gruen')) : 'gruen');
            $o .= '<a class="vg-zeile ' . $farbe . ($m && $m['id'] === $x['id'] ? ' aktiv' : '') . '" href="' . pe_h(self::u('/team', ['id' => $x['id'], 'reiter' => isset(self::REITER[$get['reiter'] ?? '']) ? (string)$get['reiter'] : '', 'zeige' => $zeige])) . '" data-name="' . pe_h(mb_strtolower($x['name'])) . '">'
                . '<span class="vg-zeile-kopf"><span class="pe-wer">' . self::avatar($x) . '<span><strong>' . pe_h($x['name']) . '</strong><small>' . pe_h(implode(' · ', $klein)) . '</small></span></span>'
                . ($f && $f['stufe'] !== 'opt' && $x['aktiv'] ? self::tag($f['stufe'] === 'err' ? ($f['art'] === 'fehlt' ? 'Nachweis fehlt' : 'überfällig') : str_replace('Tagen', 'Tage', (string)preg_replace('/^in /', '', Fristen::wann($f['tage']))), $f['stufe']) : '') . '</span></a>';
        }
        if (!$liste) $o .= '<p class="muted leerstand">' . ($zeige === 'weg' ? 'Niemand ausgeschieden.' : 'Noch keine Akten.') . '</p>';
        $o .= '</div></aside><div class="pe-akte"><a class="pe-zurueck" href="' . pe_h(self::u('/team', ['zeige' => $zeige])) . '">' . self::ico('zurueck') . 'Alle Mitarbeiter</a>';
        if ($neu) $o .= '<section class="card"><h2>Neue Akte</h2>' . self::stammFormular(null, $personen) . '</section>';
        elseif ($m) $o .= self::akte($m, (string)($get['reiter'] ?? ''), $get, $personen, $fristen);
        else {
            pe_modul();
            $o .= '<section class="card">' . ($id > 0 ? \PraxisherzModul::leer('team', 'Diese Akte gibt es nicht mehr.') : self::ohneAkten()) . '</section>';
        }
        return $o . '</div></div></div>';
    }

    /** Leerzustand, solange es keine Personalakten gibt; auf jeder Seite gleich, mit dem Weg zur ersten Akte. */
    public static function ohneAkten(): string {
        pe_modul();
        return \PraxisherzModul::leer('team', 'Noch keine Personalakten angelegt.' . (self::$r['akte'] ? '' : ' Bitte die Praxisleitung fragen.'),
            self::$r['akte'] ? '<a class="button primary mit-icon" href="' . pe_h(self::u('/team', ['neu' => 1])) . '">' . self::ico('plus') . 'Erste Akte anlegen</a>' : '');
    }

    /** „Zuständig für Impfmanagement, DMP“ aus den Zuständigkeiten der Basis, mit Weg zum Ändern für Admins. Nur mit verknüpftem Konto. */
    private static function zustaendigZeile(array $m, array $personen): string {
        $k = pe_modul();
        if ($m['login'] === '' || !method_exists($k, 'zustaendigFuer')) return '';
        $gruppen = [];
        foreach ($personen as $p) if ($p['login'] === $m['login']) $gruppen = $p['gruppen'];
        $z = $k->zustaendigFuer($m['login'], $gruppen);
        $admin = ($k->menue()['admin'] ?? false) === true;
        if (!$z && (!$admin || $k->zustaendigkeiten() === null)) return '';
        return '<span class="pe-zust muted">' . ($z ? 'Zuständig für ' . pe_h(implode(', ', $z)) : 'Noch keine Zuständigkeit') . ($admin ? ' ' . $k->ziel('zustaendigkeiten', '', 'Ändern') : '') . '</span>';
    }

    private static function akte(array $m, string $reiter, array $get, array $personen, array $fristen): string {
        $erlaubt = array_filter(self::REITER, fn($x) => self::$r[$x[1]]);
        if (!isset($erlaubt[$reiter])) $reiter = (string)array_key_first($erlaubt);
        $unter = array_filter([$m['beruf'] !== '' ? $m['beruf'] : Personal::ARTEN[$m['art']], $m['eintritt'] !== '' ? 'seit ' . Personal::d($m['eintritt']) . ' in der Praxis' : '',
            $m['austritt'] !== '' ? ($m['aktiv'] ? 'bis ' : 'ausgeschieden am ') . Personal::d($m['austritt']) : ($m['befristet_bis'] !== '' ? 'befristet bis ' . Personal::d($m['befristet_bis']) : '')], fn($t) => $t !== '');
        $o = '<section class="card"><div class="pe-aktekopf">' . self::avatar($m, 'gross') . '<div><h2>' . pe_h($m['name']) . '</h2><span class="muted">' . pe_h(implode(' · ', $unter)) . '</span>' . self::kontaktZeile($m) . self::zustaendigZeile($m, $personen) . '</div></div>'
            . '<nav class="vg-reiter pe-reiter" aria-label="Bereiche der Akte">';
        foreach ($erlaubt as $k => [$text]) $o .= '<a class="vg-tab' . ($k === $reiter ? ' on' : '') . '" href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => $k, 'zeige' => in_array($get['zeige'] ?? '', ['weg', 'alle'], true) ? $get['zeige'] : ''])) . '"' . ($k === $reiter ? ' aria-current="page"' : '') . '>' . $text . '</a>';
        $o .= '</nav>';
        $o .= match ($reiter) {
            'stamm' => self::reiterStamm($m, $personen, $fristen),
            'vertrag' => self::reiterVertrag($m, $get),
            'zeiten' => ZeitAnsicht::reiter($m, $get),
            'gespraeche' => self::reiterGespraeche($m, $get),
            'fortbildungen' => self::reiterFortbildungen($m),
            'dokumente' => self::reiterDokumente($m),
            'zeugnis' => self::reiterZeugnis($m, $get),
            default => self::reiterVerlauf($m),
        };
        return $o . '</section>';
    }

    /** Im Kopf der Akte: anrufen, schreiben, Notfallkontakt – ohne erst zum Formular zu rollen (nur mit dem Recht für Akten). */
    private static function kontaktZeile(array $m): string {
        if (!self::$r['akte']) return '';
        $o = '';
        $tel = preg_replace('/(?!^\+)[^0-9]/', '', (string)($m['telefon'] ?? ''));
        if ($tel !== '' && $tel !== null) $o .= '<a href="tel:' . pe_h($tel) . '" title="Anrufen">' . self::ico('telefon') . pe_h((string)$m['telefon']) . '</a>';
        if (filter_var((string)($m['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $o .= '<a href="mailto:' . pe_h((string)$m['email']) . '" title="E-Mail schreiben">' . self::ico('mail') . pe_h((string)$m['email']) . '</a>';
        if ((string)($m['notfall'] ?? '') !== '') $o .= '<span title="Im Notfall benachrichtigen">' . self::ico('warnung') . 'Notfall: ' . pe_h((string)$m['notfall']) . '</span>';
        return $o === '' ? '' : '<div class="pe-kontakt">' . $o . '</div>';
    }

    private static function stammFormular(?array $m, array $personen): string {
        $w = static fn(string $k): string => (string)($m[$k] ?? '');
        $konto = Personal::ausKonto($w('login'));
        $konten = ['' => '– kein Konto –'];
        // Die Basis liefert alle aktiven Konten; wer noch kein Recht in diesem Modul hat, ist so gekennzeichnet.
        foreach ($personen as $p) $konten[$p['login']] = $p['name'] . ' (' . $p['login'] . ')' . (!$p['admin'] && !$p['rechte'] ? ' – noch ohne Recht für Personal' : '');
        if ($m && $m['login'] !== '' && !isset($konten[$m['login']])) $konten[$m['login']] = $m['login'];
        return self::form('ma-speichern', ['id' => $m['id'] ?? 0], 'pe-form', self::u('/team', $m ? ['id' => $m['id'], 'reiter' => 'stamm'] : ['neu' => 1]))
            . '<div class="pe-felder">' . self::feld('Vorname', 'vorname', $w('vorname'), 'text', ' required maxlength="60"') . self::feld('Nachname', 'nachname', $w('nachname'), 'text', ' required maxlength="60"')
            . self::wahl('Beschäftigt als', 'art', Personal::ARTEN, $m ? $w('art') : 'mfa') . self::feld('Tätigkeit (z. B. MFA, NäPA)', 'beruf', $w('beruf'), 'text', ' maxlength="80"')
            . self::feld('Geburtsdatum', 'geburt', $w('geburt'), 'date') . self::feld('Personalnummer', 'personalnr', $w('personalnr'), 'text', ' maxlength="20"')
            . self::wahl('Konto in Praxisherz ' . self::hilfe('Mit dem Konto verknüpft, sieht die Person unter „Meine Zeit“ ihre eigenen Stunden, Fortbildungen und Fristen und kann stempeln. Dafür braucht sie das Recht „eigenen Bereich sehen und Arbeitszeit stempeln“ (Einrichtung → Benutzer und Gruppen); die Gruppe MFA hat es als Vorgabe.'), 'login', $konten, $w('login')) . '</div>'
            . '<h3>Beschäftigung</h3><div class="pe-felder">' . self::feld('Eintritt', 'eintritt', $w('eintritt'), 'date') . self::feld('Ende der Probezeit', 'probezeit_bis', $w('probezeit_bis'), 'date')
            . self::feld('Befristet bis', 'befristet_bis', $w('befristet_bis'), 'date') . self::feld('Austritt (letzter Arbeitstag)', 'austritt', $w('austritt'), 'date')
            . self::feld('Beginn der Berufsjahre ' . self::hilfe('Für die Stufe im Tarif: der Erste des Monats, in dem die Abschlussprüfung bestanden wurde. Zählen Zeiten nur zur Hälfte (z. B. Elternzeit) oder gar nicht, das Datum entsprechend später setzen.'),
                'berufsjahre_ab', $w('berufsjahre_ab'), 'date') . '</div>'
            . '<h3>Kontakt</h3><div class="pe-felder">' . self::feld('Straße und Hausnummer', 'strasse', $w('strasse'), 'text', ' maxlength="100"') . self::feld('PLZ und Ort', 'ort', $w('ort'), 'text', ' maxlength="100"')
            . self::feld($konto['telefon'] ? 'Handynummer (aus dem Benutzerkonto)' : 'Telefon', 'telefon', $w('telefon'), 'tel', ' maxlength="40"' . ($konto['telefon'] ? ' disabled' : ''))
            . self::feld($konto['email'] ? 'E-Mail (aus dem Benutzerkonto)' : 'E-Mail', 'email', $w('email'), 'email', ' maxlength="254"' . ($konto['email'] ? ' disabled' : ''))
            . self::feld('Im Notfall benachrichtigen (Name, Telefon)', 'notfall', $w('notfall'), 'text', ' maxlength="150"') . '</div>'
            . ($w('login') !== '' ? '<p class="muted small" id="pe-kontakt-hinweis">E-Mail-Adresse und Handynummer pflegt die Person selbst in Praxisherz unter „Mein Konto“; die Akte übernimmt beide von dort. Solange im Konto nichts hinterlegt ist, gilt der Eintrag hier.</p>' : '')
            . '<label class="pe-voll">Notiz<textarea name="notiz" rows="3" maxlength="2000">' . pe_h($w('notiz')) . '</textarea></label>'
            . '<p class="actions"><button class="primary">' . ($m ? 'Speichern' : 'Akte anlegen') . '</button></p></form>';
    }

    /** Qualifikationen für Hausbesuche: nur Zeilen, die zur Beschäftigung passen; bei „Sonstige“ zugeklappt, solange nichts eingetragen ist. */
    private static function qualifikationen(array $m): string {
        $felder = Qualifikationen::felder((string)$m['art']);
        if (!$felder) return '';
        $w = Qualifikationen::lesen((int)$m['id'], (string)$m['art']);
        $hilfe = ['naepa' => 'Das Datum der Genehmigung, nicht das der Fortbildung.', 'palli_kvb' => 'Für 37300 und 37302 braucht es diese Genehmigung. Die Zusatzbezeichnung allein genügt nicht.'];
        $daten = $haken = '';
        foreach ($felder as $f) {
            [$name, $datum] = Qualifikationen::FELDER[$f];
            if ($datum) $daten .= self::feld($name . (isset($hilfe[$f]) ? ' ' . self::hilfe($hilfe[$f]) : ''), $f, (string)$w[$f], 'date', ' max="' . Zeiten::heute() . '"');
            else $haken .= '<label class="check"><input type="checkbox" name="' . $f . '" value="1"' . ($w[$f] ? ' checked' : '') . '> ' . pe_h($name) . '</label>';
        }
        $o = '<p class="pe-hin">Für Hausbesuche und Ziffernvorschläge.' . ($m['art'] !== 'arzt' && self::$r['fortbildungen'] ? ' Auffrischung und Zertifikate stehen unter <a href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'fortbildungen'])) . '">Fortbildungen</a>.' : '') . '</p>'
            . ((string)$m['login'] === '' ? '<p class="pe-hin">' . self::tag('Ohne Konto', 'warn') . ' Die Angaben wirken erst, wenn oben ein „Konto in Praxisherz“ gewählt ist.</p>' : (!$m['aktiv'] ? '<p class="pe-hin">Nach dem Austritt wirken die Angaben nicht mehr.</p>' : ''))
            . self::form('qualifikation-speichern', ['ma' => $m['id'], 'art' => $m['art']], 'pe-form', self::u('/team', ['id' => $m['id'], 'reiter' => 'stamm'])) . $haken . '<div class="pe-felder">' . $daten . '</div><p class="actions"><button class="secondary">Qualifikationen speichern</button></p></form>';
        if ($m['art'] !== 'sonst') return '<div id="qualifikationen"><h3>Qualifikationen</h3>' . $o . '</div>';
        return '<details class="fold" id="qualifikationen"' . (array_filter($w) ? ' open' : '') . '><summary>Qualifikationen (NäPa, VERAH)</summary>' . $o . '</details>';
    }

    /** Mein Bereich: die eigenen Qualifikationen, nur lesend. */
    private static function meineQualifikationen(array $m): string {
        $texte = Qualifikationen::texte((int)$m['id'], (string)$m['art']);
        if (!$texte) return '';
        return '<h3 id="qualifikationen">Meine Qualifikationen</h3><ul class="pe-fristen">' . implode('', array_map(static fn(string $t): string => '<li><span class="pe-was">' . pe_h($t) . '</span></li>', $texte))
            . '</ul><p class="pe-hin">Für Hausbesuche und Ziffernvorschläge. Ändern kann sie die Praxisleitung in der Akte.</p>';
    }

    /** Rechner für den Beginn der Berufsjahre: aus der Stufe oder aus den Abschnitten des Berufswegs. */
    private static function berufsjahre(array $m): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'stamm', 'bj' => 1]) . '#berufsjahre';
        $t = Tarif::fuerPerson((int)$m['id']);
        $stufen = [];
        foreach ($t['stufen'] as $i => $ab) $stufen[$i] = 'Stufe ' . ($i + 1) . ' (' . Tarif::stufeText($t, $i) . ')';
        $liste = Werdegang::liste((int)$m['id']);
        $r = Werdegang::rechnen($liste);
        $o = '<details class="fold" id="berufsjahre"' . (isset($_GET['bj']) || $liste ? ' open' : '') . '><summary>Beginn der Berufsjahre berechnen</summary>'
            . '<h4>Aus der Stufe ' . self::hilfe('Wenn Sie wissen, seit wann jemand in einer Stufe ist (z. B. aus dem letzten Arbeitsvertrag oder der Gehaltsabrechnung): Stufe und Datum eintragen. Praxisherz rechnet die Berufsjahre vor dieser Stufe zurück und trägt den Beginn in die Stammdaten ein.') . '</h4>'
            . self::form('bj-stufe', ['ma' => $m['id']], 'pe-form pe-zeile', $hier) . self::wahl('Stufe', 'stufe', $stufen, '') . self::feld('In dieser Stufe seit', 'seit', '', 'date', ' required')
            . '<button class="secondary">Berechnen und übernehmen</button></form>'
            . '<h4>Aus den Abschnitten ' . self::hilfe('Alle Abschnitte seit der Abschlussprüfung eintragen. Nach dem Tarifvertrag zählen die Berufsjahre ab dem Ersten des Monats, in dem die Prüfung bestanden wurde; Elternzeit zählt zur Hälfte, Teilzeit während der Elternzeit ganz. Wie ein Abschnitt zählt, können Sie je Zeile ändern. „Bis“ leer heißt: läuft noch. Überschneiden sich Abschnitte, gilt der höhere Anteil.') . '</h4>';
        if ($liste) {
            $o .= '<div class="pe-wg-rahmen"><table class="pe-wg"><thead><tr><th>Abschnitt</th><th>Von</th><th>Bis</th><th>Zählt</th><th class="n">Angerechnet</th><th></th></tr></thead><tbody>';
            foreach ($liste as $a) {
                $o .= '<tr><td>' . pe_h(Werdegang::ARTEN[$a['art']][0] ?? $a['art']) . ($a['notiz'] !== '' ? '<br><small>' . pe_h($a['notiz']) . '</small>' : '') . '</td><td>' . Personal::d($a['von']) . '</td><td>' . ($a['bis'] === '' ? 'läuft noch' : Personal::d($a['bis'])) . '</td>'
                    . '<td>' . self::tag(substr(Werdegang::ANTEILE[$a['anteil']] ?? '', strlen('zählt ')), $a['anteil'] === 100 ? 'ok' : ($a['anteil'] === 50 ? 'warn' : '')) . '</td>'
                    . '<td class="n">' . Personal::komma(round(($r['zeilen'][$a['id']] ?? 0) / 30.4375, 1)) . ' Monate</td>'
                    . '<td class="n">' . self::form('abschnitt-loeschen', ['id' => $a['id']], 'inline', $hier) . self::muell('Abschnitt löschen', 'Abschnitt löschen?') . '</form></td></tr>';
            }
            $o .= '</tbody></table></div>';
            if ($r['beginn'] !== '') {
                $o .= '<div class="pe-wg-erg"><p>Angerechnet bis heute: <strong>' . pe_h($r['text']) . '</strong><br>Beginn der Berufsjahre: <strong>' . Personal::d($r['beginn']) . '</strong> – das ist das '
                    . Tarif::berufsjahr($r['beginn'], date('Y-m-d')) . '. Berufsjahr, Stufe ' . (Tarif::stufe($t, Tarif::berufsjahr($r['beginn'], date('Y-m-d'))) + 1) . '.</p>'
                    . ($r['beginn'] === (string)$m['berufsjahre_ab'] ? self::tag('steht so in den Stammdaten', 'ok')
                        : self::form('bj-werdegang', ['ma' => $m['id']], 'inline', $hier) . '<button class="secondary">In die Stammdaten übernehmen</button></form>') . '</div>';
            } else $o .= '<p class="pe-hin">Noch kein Abschnitt, der zählt.</p>';
        } else $o .= '<p class="leerstand">Noch keine Abschnitte eingetragen.</p>';
        $arten = [];
        foreach (Werdegang::ARTEN as $k => [$name]) $arten[$k] = $name;
        $anteile = ['' => 'wie für die Art üblich'];
        foreach (Werdegang::ANTEILE as $k => $name) $anteile[(string)$k] = $name;
        return $o . self::form('abschnitt-neu', ['ma' => $m['id']], 'pe-form pe-zeile', $hier) . self::wahl('Abschnitt', 'art', $arten, 'beruf') . self::feld('Von', 'von', '', 'date', ' required') . self::feld('Bis', 'bis', '', 'date')
            . self::wahl('Zählt', 'anteil', $anteile, '') . self::feld('Bemerkung', 'notiz', '', 'text', ' maxlength="80"') . '<button class="secondary">Abschnitt eintragen</button></form></details>';
    }

    private static function reiterStamm(array $m, array $personen, array $fristen): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'stamm']);
        $o = '<div id="stammdaten">' . self::stammFormular($m, $personen) . '</div>' . self::qualifikationen($m) . self::berufsjahre($m) . self::checklisten($m) . '<h3 id="fristen">Eigene Fristen ' . self::hilfe('Für alles, was Praxisherz nicht selbst ausrechnet, z. B. „Arbeitszeugnis schreiben“ oder „Schlüssel zurück“. Die Frist erscheint unter Team → Fristen. Der Stift ändert Text oder Datum; Punkte der Checklisten stehen oben.') . '</h3>';
        $eigene = array_values(array_filter($fristen, fn($f) => $f['art'] === 'eigene' && $f['mitarbeiter'] === $m['id'] && $f['gruppe'] === ''));
        if ($eigene) {
            $o .= '<ul class="pe-fristen">';
            foreach ($eigene as $f) $o .= self::fristZeile($f, false, $hier);
            $o .= '</ul>';
        }
        // Eine Frist ändern (Stift): Formular mit den gespeicherten Werten
        $fid = (int)($_GET['frist'] ?? 0);
        $alt = $fid > 0 ? Fristen::frist($fid) : null;
        if ($alt && $alt['mitarbeiter'] === (int)$m['id'] && $alt['erledigt'] === 0) {
            $o .= '<div class="pe-nw-neu" id="frist"><h4>Frist „' . pe_h(mb_substr((string)$alt['titel'], 0, 60)) . '“ ändern</h4>' . self::form('frist-aendern', ['id' => $fid, 'ma' => $m['id']], 'pe-form pe-zeile', $hier)
                . self::feld('Was steht an?', 'titel', (string)$alt['titel'], 'text', ' required maxlength="160"') . self::feld('Bis wann?', 'datum', (string)$alt['datum'], 'date', ' required')
                . '<button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button> <a class="button secondary" href="' . pe_h($hier . '#fristen') . '">Abbrechen</a></form></div>';
        }
        $o .= self::form('frist-neu', ['ma' => $m['id']], 'pe-form pe-zeile', $hier) . self::feld('Was steht an?', 'titel', '', 'text', ' required maxlength="120"') . self::feld('Bis wann?', 'datum', '', 'date', ' required')
            . '<button class="secondary">Frist eintragen</button></form>'
            . '<details class="fold pe-gefahr"><summary>Akte löschen</summary><p>Löscht die Akte mit Vertragsständen, Gesprächen, Fortbildungen, Fristen und allen Dokumenten endgültig. Scheidet jemand aus, genügt das Datum unter „Austritt“; '
            . 'gelöscht wird erst, wenn die Aufbewahrungsfristen abgelaufen sind.</p>' . self::form('ma-loeschen', ['id' => $m['id']], 'pe-form', self::u('/team'))
            . '<label class="check"><input type="checkbox" name="sicher" value="1" required> Ja, die Akte von ' . pe_h($m['name']) . ' endgültig löschen</label><p class="actions"><button class="danger" data-loeschen="Akte endgültig löschen?">Akte löschen</button></p></form></details>';
        return $o;
    }

    /**
     * Checklisten Einarbeitung und Austritt in den Stammdaten: Stand je Liste, Punkte abhaken, Liste anlegen (Fristen aus den Punkten der Einstellungen).
     * Austritt erscheint erst, wenn ein Austrittsdatum steht oder die Liste schon angelegt ist.
     */
    private static function checklisten(array $m): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'stamm']) . '#checklisten';
        $o = '';
        foreach (Checklisten::LISTEN as $liste => $name) {
            $st = Checklisten::stand((int)$m['id'], $liste);
            $tag = Checklisten::stichtag($m, $liste);
            if ($st['gesamt'] === 0 && ($tag === '' || ($liste === 'einarbeitung' && !$m['aktiv']))) continue;
            $o .= '<details class="fold pe-checkliste" id="checkliste-' . $liste . '"' . ($st['offen'] > 0 || $st['gesamt'] === 0 ? ' open' : '') . '><summary><strong>' . pe_h($name) . '</strong> '
                . ($st['gesamt'] > 0 ? self::tag($st['erledigt'] . ' von ' . $st['gesamt'] . ' erledigt', $st['offen'] === 0 ? 'ok' : 'warn') : self::tag('noch nicht angelegt', 'opt')) . '</summary>';
            if ($st['gesamt'] > 0) {
                $o .= '<ul class="pe-fristen pe-punkte">';
                foreach ($st['punkte'] as $f) {
                    $tage = (int)round((strtotime($f['datum'] . ' 12:00:00 UTC') - strtotime(self::heute() . ' 12:00:00 UTC')) / 86400);
                    $o .= '<li class="pe-frist' . ($f['erledigt'] > 0 ? ' pe-erledigt' : ($tage < 0 ? ' err' : ($tage <= 7 ? ' warn' : ''))) . '"><span class="pe-wann">' . Personal::d((string)$f['datum']) . '</span><span class="pe-was">' . pe_h((string)$f['titel'])
                        . '<small>' . ($f['erledigt'] > 0 ? 'erledigt am ' . date('d.m.Y', $f['erledigt']) . ' · ' . pe_h((string)$f['erledigt_name']) : ($f['selbst'] ? 'hakt die Person selbst ab' : 'Praxisleitung')) . '</small></span>'
                        . ($f['erledigt'] > 0 ? self::tag('erledigt', 'ok') : self::tag(Fristen::wann($tage), $tage < 0 ? 'err' : ($tage <= 7 ? 'warn' : 'opt'))
                            . self::form('frist-erledigt', ['id' => $f['id']], 'inline', $hier) . '<button class="ib" type="submit" title="Als erledigt abhaken" aria-label="„' . pe_h((string)$f['titel']) . '“ abhaken">' . self::ico('haken') . '</button></form>'
                            . self::sprung(self::u('/team', ['id' => $m['id'], 'reiter' => 'stamm', 'frist' => $f['id']]) . '#frist', 'Punkt ändern', 'bearbeiten', '„' . $f['titel'] . '“ ändern')) . '</li>';
                }
                $o .= '</ul>';
            }
            $o .= '<p class="pe-knoepfe">' . self::form('checkliste-anlegen', ['ma' => $m['id'], 'liste' => $liste], 'inline', $hier)
                . '<button class="secondary mit-icon">' . self::ico('plus') . ($st['gesamt'] === 0 ? ($liste === 'einarbeitung' ? 'Einarbeitungsplan anlegen' : 'Austritts-Checkliste anlegen') : 'Fehlende Punkte nachtragen') . '</button></form>'
                . '<small class="muted">Stichtag ' . ($tag !== '' ? Personal::d($tag) : 'fehlt') . ' (' . ($liste === 'austritt' ? 'Austritt' : 'Eintritt') . ') · Punkte unter Einstellungen → Checklisten</small></p></details>';
        }
        if ($o === '') return '';
        return '<div id="checklisten"><h3>Checklisten ' . self::hilfe('Einarbeitung (Onboarding) und Austritt als Liste mit Fristen: Jeder Punkt bekommt ein Datum aus dem Abstand zum Eintritt bzw. Austritt und erscheint unter Team → Fristen. '
            . 'Die Person sieht ihren Einarbeitungsplan in „Mein Bereich“ und kann dafür freigegebene Punkte selbst abhaken. Welche Punkte dazugehören, legen Sie unter Einstellungen → Checklisten fest.') . '</h3>' . $o . '</div>';
    }

    /** Offene oder abgelehnte Fortbildungsmeldungen als Liste; $entscheiden = Knöpfe Bestätigen/Ablehnen (Recht fortbildungen), sonst Sicht der Person. */
    private static function meldungen(array $liste, string $hier, bool $entscheiden, bool $mitName): string {
        if (!$liste) return '';
        $o = '<ul class="pe-fristen pe-meldungen">';
        foreach ($liste as $g) {
            $doks = Dokumente::fuerMeldungen($g['mitarbeiter'])[$g['id']] ?? [];
            $klein = array_filter([$mitName ? '<a href="' . pe_h(self::u('/team', ['id' => $g['mitarbeiter'], 'reiter' => 'fortbildungen'])) . '">' . pe_h($g['name']) . '</a>' : '', pe_h(Nachweise::BEREICHE[$g['bereich']] ?? ''),
                (float)$g['stunden'] > 0 ? Personal::komma((float)$g['stunden']) . ' Std.' : '', pe_h(implode(' · ', array_filter([(string)$g['anbieter'], (string)$g['notiz']]))), 'gemeldet am ' . date('d.m.Y', (int)$g['zeit'])], fn($t) => $t !== '');
            $o .= '<li class="pe-frist' . ($g['status'] === 'abgelehnt' ? ' err' : '') . '" id="meldung-' . $g['id'] . '"><span class="pe-wann">' . Personal::d((string)$g['datum']) . '</span><span class="pe-was">' . pe_h((string)$g['art_name']) . '<small>' . implode(' · ', $klein) . '</small>'
                . ($doks ? '<small>' . self::nachweisDoks($doks) . '</small>' : '') . ($g['status'] === 'abgelehnt' ? '<small class="pe-antwort">Nicht bestätigt von ' . pe_h((string)$g['entschieden_name']) . ': ' . pe_h((string)$g['antwort']) . '</small>' : '') . '</span>'
                . self::tag($g['status'] === 'abgelehnt' ? 'nicht bestätigt' : 'wartet auf Bestätigung', $g['status'] === 'abgelehnt' ? 'err' : 'warn');
            if ($entscheiden && $g['status'] === 'offen') {
                $o .= '<details class="pe-entscheid"><summary class="button secondary small">Entscheiden</summary>' . self::form('meldung-entscheiden', ['id' => $g['id']], 'pe-form pe-zeile', $hier)
                    . self::feld('Kosten in € (freiwillig)', 'kosten', '', 'text', ' inputmode="decimal" maxlength="10"') . self::feld('Antwort (bei Ablehnung Pflicht)', 'antwort', '', 'text', ' maxlength="300"')
                    . '<button class="primary mit-icon" name="ja" value="1">' . self::ico('haken') . 'Bestätigen</button><button class="secondary" name="ja" value="0">Ablehnen</button></form></details>';
            } elseif (!$entscheiden) {
                $o .= self::form('meldung-zurueck', ['id' => $g['id']], 'inline', $hier)
                    . ($g['status'] === 'offen' ? self::muell('Meldung zurückziehen', 'Meldung zurückziehen?') : self::muell('Antwort gelesen, Zeile entfernen', 'Zeile entfernen?')) . '</form>';
            }
            $o .= '</li>';
        }
        return $o . '</ul>';
    }

    /** Verweis auf die Druckseite „Fortbildungsnachweis <Jahr>“ einer Person. */
    private static function nachweisDruck(int $ma, int $jahr): string {
        return '<a class="button secondary small mit-icon" href="' . pe_h(self::u('/fortbildungen-nachweis', ['ma' => $ma, 'jahr' => $jahr])) . '" target="_blank" rel="noopener">' . self::ico('drucken') . 'Nachweis ' . $jahr . ' drucken</a>'
            . ' <a class="button secondary small" href="' . pe_h(self::u('/fortbildungen-nachweis', ['ma' => $ma, 'jahr' => $jahr - 1])) . '" target="_blank" rel="noopener">' . ($jahr - 1) . '</a>';
    }

    /**
     * Rechenzettel des Urlaubs: Zeilen des Jahresurlaubs eines Vertragsstands, mit $anspruch dazu Eintritt/Austritt im Jahr. $klappe = als Ausklappzeile.
     */
    public static function urlaubZettel(array $m, array $v, int $jahr, bool $anspruch, bool $klappe = false): string {
        $ju = Urlaub::jahresurlaub($m, $v, $jahr);
        $info = $anspruch ? Urlaub::anspruchInfo($m, $jahr) : null;
        $zeilen = array_merge($ju['zeilen'], $info['zeilen'] ?? []);
        $t = '<table class="pe-zettel">';
        foreach ($zeilen as $z) $t .= '<tr' . ($z['k'] !== '' ? ' class="' . $z['k'] . '"' : '') . '><td>' . pe_h($z['t']) . '</td><td>' . pe_h($z['w']) . '</td></tr>';
        $t .= '</table><p class="pe-hin">Gerundet wird nach Einstellungen → Urlaub. Der gesetzliche Mindesturlaub bleibt auch beim Ausscheiden im Jahr erhalten, wenn die Wartezeit erfüllt ist; nur der vertragliche Zusatzurlaub wird dann gezwölftelt. Hilfe zum Rechnen, nicht rechtlich geprüft.</p>';
        $kopf = ($info && $info['zeilen'] ? 'Anspruch ' . $jahr . ': ' . Personal::komma($info['tage'], 2) . ' Tage' : 'Urlaub ' . $jahr . ': ' . Personal::komma($ju['tage'], 2) . ' Tage')
            . ' – ' . Personal::komma($info && $info['zeilen'] ? $info['gesetzlich'] : $ju['gesetzlich'], 2) . ' gesetzlich, ' . Personal::komma($info && $info['zeilen'] ? $info['vertraglich'] : $ju['vertraglich'], 2) . ' vertraglich';
        if ($klappe) return '<details class="pe-zettel-auf"><summary>' . pe_h($kopf) . ' · so wird gerechnet</summary>' . $t . '</details>';
        return '<h4>So wird gerechnet (' . $jahr . ')</h4>' . $t;
    }

    private static function vertragFormular(array $m, ?array $v, array $t, bool $neu): string {
        $w = static fn(string $k, string $vorgabe = ''): string => $v ? (string)$v[$k] : $vorgabe;
        $modus = $v ? (string)$v['modus'] : ($m['art'] === 'azubi' ? 'azubi' : ($m['art'] === 'mfa' || ($m['art'] === 'arzt' && Tarif::vorhanden('aerzte')) ? 'tarif' : 'frei'));
        // Tarif und Gruppe in einer Auswahl: MFA-Tätigkeitsgruppen, dazu die Entgeltgruppen weiterer Tarife, sobald deren Tabelle hinterlegt ist
        $gruppen = [];
        foreach (Tarif::BEREICHE as $b => $bn) {
            if (!Tarif::vorhanden($b)) continue;
            $tb = Tarif::gueltig(self::heute(), $b);
            for ($g = 1; $g <= Tarif::gruppen($tb); $g++) $gruppen[$b . ':' . $g] = ($b === 'mfa' ? 'Tätigkeitsgruppe ' . Tarif::ROEMISCH[$g] : $tb['name'] . ' · ' . Tarif::gruppeText($tb, $g, true));
        }
        $cent = static fn(string $k): string => $v && (int)$v[$k] > 0 ? number_format((int)$v[$k] / 100, 2, ',', '') : '';
        return self::form('vertrag-speichern', ['ma' => $m['id'], 'id' => $neu ? 0 : (int)($v['id'] ?? 0)], 'pe-form', self::u('/team', ['id' => $m['id'], 'reiter' => 'vertrag']))
            . '<div class="pe-felder">' . self::feld('Gültig ab', 'ab', $neu ? '' : $w('ab'), 'date', ' required')
            . self::feld('Wochenstunden', 'stunden', $v ? Personal::komma((float)$v['stunden']) : Personal::komma((float)$t['wochenstunden']), 'text', ' required inputmode="decimal" maxlength="5"')
            . self::feld('Arbeitstage je Woche', 'tage', $w('tage', '5'), 'number', ' min="1" max="7" required')
            . '<fieldset class="pe-wt"><legend>Arbeitstage ' . self::hilfe('An diesen Wochentagen wird gearbeitet. Danach zählen Urlaubstage und das Soll im Stundenkonto (Wochenstunden geteilt durch die Arbeitstage). Die Zahl der Arbeitstage richtet sich nach den Haken.') . '</legend>'
            . implode('', array_map(fn($n, $t) => '<label class="check"><input type="checkbox" name="wt[]" value="' . $n . '"' . (in_array($n, $v ? Urlaub::wochentage($v) : [1, 2, 3, 4, 5], true) ? ' checked' : '') . '> ' . $t . '</label>',
                array_keys(Urlaub::WOCHENTAGE), Urlaub::WOCHENTAGE)) . '</fieldset>'
            . '<fieldset class="pe-wt pe-ts"><legend>Feste Stunden je Tag ' . self::hilfe('Freiwillig: Arbeitet jemand an den Tagen unterschiedlich lang (z. B. Mo 8, Di 6), tragen Sie hier die Stunden je Wochentag ein. Sie müssen zusammen die Wochenstunden ergeben und bestimmen dann die Arbeitstage. Danach rechnen das Stundenkonto und der Dienstplan. Leer = Wochenstunden gleichmäßig auf die Arbeitstage.') . '</legend>'
            . implode('', array_map(fn($n, $t) => '<label>' . $t . '<input type="text" name="ts[' . $n . ']" value="' . (($x = ($v ? Urlaub::tagstunden($v) : [])[$n] ?? 0) > 0 ? pe_h(Personal::komma($x / 60)) : '') . '" maxlength="5" inputmode="decimal" aria-label="Stunden am ' . $t . '"></label>',
                array_keys(Urlaub::WOCHENTAGE), Urlaub::WOCHENTAGE)) . '</fieldset>'
            . '<fieldset class="pe-voll pe-urlaub-block"><legend>Urlaub</legend><div class="pe-urlaub-zwei"><div class="pe-felder">'
            . self::feld('Standardurlaub (Tage im Jahr) ' . self::hilfe('Der Urlaub laut Vertrag, ohne Zuschläge (Tarif: ' . (int)$t['urlaub'] . ' Tage bei 5 Arbeitstagen je Woche). Liegt er unter dem gesetzlichen Mindesturlaub von 4 Wochen (für Jugendliche unter 18 Jahren mehr), rechnet Praxisherz mit dem gesetzlichen.'), 'urlaub', $w('urlaub', (string)(int)$t['urlaub']), 'number', ' min="0" max="60" required')
            . self::feld('Zuschlag wegen Alter ' . self::hilfe('Zusätzliche Tage im Jahr. Leer = automatisch: ab dem Jahr, in dem das eingestellte Alter erreicht wird (Einstellungen → Urlaub; nur mit dem Haken „umrechnen“ und mit Geburtsdatum). Eine Zahl gilt immer, 0 = kein Zuschlag.'), 'urlaub_alter', $v && (int)($v['urlaub_alter'] ?? -1) >= 0 ? (string)(int)$v['urlaub_alter'] : '', 'number', ' min="0" max="10" placeholder="automatisch"')
            . self::feld('Zuschlag wegen Behinderung ' . self::hilfe('Tage im Jahr bei 5 Arbeitstagen je Woche, gesetzlich 5 (ab einem Grad der Behinderung von 50). Bei weniger Arbeitstagen rechnet Praxisherz immer um. 0 = keiner. Der Grund steht nirgends sonst; andere im Team sehen ihn nicht.'), 'urlaub_sb', $w('urlaub_sb', '0'), 'number', ' min="0" max="10"')
            . self::feld('Weitere Urlaubstage ' . self::hilfe('Zum Beispiel für Betriebszugehörigkeit oder eine eigene Vereinbarung. Sie zählen zum vertraglichen Zusatzurlaub.'), 'urlaub_extra', $w('urlaub_extra', '0'), 'number', ' min="0" max="30"')
            . self::feld('Bezeichnung der weiteren Tage', 'urlaub_extra_text', $w('urlaub_extra_text'), 'text', ' maxlength="60" placeholder="z. B. Betriebszugehörigkeit"')
            . self::wahl('Heiligabend (24.12.) ' . self::hilfe('So viel Urlaub kostet ein freier 24. Dezember, und so viel Arbeitszeit ist für den Tag vorgesehen. „Vorgabe nach Tarif“: Bei Gehalt nach TV-Ärzte/VKA ist der ganze Tag frei (§ 7 Abs. 3, soweit der Betrieb es zulässt). Bei allen anderen gilt die Einstellung der Praxis unter Einstellungen → Urlaub (derzeit: ' . ['ganz' => 'ganzer Urlaubstag', 'halb' => 'halber Urlaubstag', 'frei' => 'ganzer Tag frei'][Urlaub::halbtagVorgabe(null, 'h2412')] . '; nach dem Manteltarifvertrag für Medizinische Fachangestellte ist ab 12 Uhr frei). Für diesen Vertrag können Sie hier etwas anderes festlegen. Was gilt, steht nach dem Speichern oben beim Stand.'), 'h2412', self::halbtagWahl(), $w('h2412'))
            . self::wahl('Silvester (31.12.)', 'h3112', self::halbtagWahl(), $w('h3112'))
            . '<label class="check pe-voll"><input type="checkbox" name="urlaub_voll" value="1"' . (!$v || (int)($v['urlaub_voll'] ?? 0) === 1 ? ' checked' : '') . '> Tage gelten für die 5-Tage-Woche – bei weniger Arbeitstagen umrechnen und runden</label></div>'
            . '<div class="pe-zettel-kasten">' . ($v ? self::urlaubZettel($m, $v, (int)substr(self::heute(), 0, 4), !$neu && ($jetzt = Personal::vertrag((int)$m['id'], self::heute())) && (int)$jetzt['id'] === (int)$v['id'])
                : '<h4>So wird gerechnet</h4><p class="pe-hin">Der Rechenweg erscheint hier, sobald der Stand gespeichert ist.</p>') . '</div></div></fieldset>'
            . self::wahl('Gehalt', 'modus', Personal::MODI, $modus, ' data-pe-modus')
            . '<span data-pe-nur="tarif">' . self::wahl('Tarif und Gruppe', 'tg', $gruppen, ($v && isset($gruppen[(string)($v['tarif'] ?? 'mfa') . ':' . (int)$v['gruppe']]) ? (string)($v['tarif'] ?? 'mfa') : ($m['art'] === 'arzt' && isset($gruppen['aerzte:1']) && !$v ? 'aerzte' : 'mfa')) . ':' . $w('gruppe', '1')) . '</span>'
            . '<span data-pe-nur="frei">' . self::feld('Monatsgehalt brutto in € (bei diesen Stunden)', 'gehalt', $cent('gehalt_cent'), 'text', ' inputmode="decimal" maxlength="12"') . '</span>'
            . '<span data-pe-nur="stunde">' . self::feld('Stundenlohn brutto in € ' . self::hilfe('Bezahlt werden die tatsächlich gearbeiteten Stunden aus der Zeiterfassung; sie stehen je Monat im Export fürs Lohnbüro (Team → Zeiten). Die Wochenstunden oben bleiben die vereinbarte Arbeitszeit: Aus ihnen rechnet Praxisherz Urlaub, Soll und einen geschätzten Monatsbetrag.'), 'lohn', $cent('lohn_cent'), 'text', ' inputmode="decimal" maxlength="8"') . '</span>'
            . '<span data-pe-nur="tarif azubi frei stunde">' . self::feld('Zulage im Monat in € ' . self::hilfe('Übertarifliche oder feste Zulage, die jeden Monat gezahlt wird. Sie zählt beim Stundenlohn und bei der Sonderzahlung mit.'), 'zulage', $cent('zulage_cent'), 'text', ' inputmode="decimal" maxlength="12"') . '</span>'
            . '<span data-pe-nur="tarif azubi frei stunde">' . self::wahl('Sonderzahlung (Weihnachtsgeld)', 'sonder', Personal::SONDER, $w('sonder', 'tarif'), ' data-pe-sonder') . '</span>'
            . '<span data-pe-nur="tarif azubi frei stunde"><span data-pe-nur-sonder="betrag">' . self::feld('Sonderzahlung im Jahr in €', 'sonder_betrag', $cent('sonder_cent'), 'text', ' inputmode="decimal" maxlength="12"') . '</span></span>'
            . '<p class="pe-hin pe-voll" data-pe-nur="ohne">Ohne Gehalt: Praxisherz führt für diesen Stand keine Beträge, keinen Rechner und keine Tarifstufe; in „Gehalt und Kosten“ zählt die Person nicht mit. Stunden, Arbeitstage, Urlaub, Zeiterfassung und Dienstplan mit Arbeitsplätzen bleiben wie bei allen anderen.</p>'
            . self::feld('Notiz (z. B. Grund der Änderung)', 'notiz', $neu ? '' : $w('notiz'), 'text', ' maxlength="200"') . '</div>'
            . '<label class="check" data-pe-nur="tarif azubi frei stunde"><input type="checkbox" name="minijob" value="1"' . ($v && (int)$v['minijob'] === 1 ? ' checked' : '') . '> Minijob (andere Arbeitgeberanteile bei den Kosten)</label>'
            . '<p class="actions"><button class="primary">' . ($neu ? 'Stand anlegen' : 'Stand speichern') . '</button></p></form>';
    }

    /** Auswahl für Heiligabend/Silvester im Vertragsstand: zuerst die Vorgabe (richtet sich nach dem Tarif, der im Formular gewählt ist – deshalb ohne festen Wert). */
    private static function halbtagWahl(): array { return ['' => 'Vorgabe nach Tarif'] + Urlaub::HALBTAGE; }

    private static function reiterVertrag(array $m, array $get): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'vertrag']);
        $heute = self::heute();
        $v = Personal::vertrag($m['id'], $heute);
        $t = Tarif::gueltig($heute);
        $alle = Personal::vertraege($m['id']);
        $o = '';
        $kurz = ['ganz' => 'normaler Arbeitstag', 'halb' => 'halber Tag', 'frei' => 'ganzer Tag frei'];
        $halbtage = $v ? '<p class="pe-hin">Heiligabend: ' . $kurz[Urlaub::halbtag($v, 'h2412')] . ' · Silvester: ' . $kurz[Urlaub::halbtag($v, 'h3112')]
            . ((string)$v['h2412'] === '' && (string)$v['h3112'] === '' ? ' (Vorgabe' . ((string)$v['modus'] === 'tarif' && (string)$v['tarif'] === 'aerzte' ? ' nach TV-Ärzte/VKA' : ' der Praxis') . ')' : ' (laut diesem Stand)') . '</p>' : '';
        if ($v && $v['modus'] === 'ohne') {
            $o .= '<div class="pe-werte">' . self::wert('Vergütung', 'ohne Gehalt', 'keine Beträge, kein Rechner')
                . self::wert('Arbeitszeit', Personal::komma((float)$v['stunden']) . ' Std. / Woche', (int)$v['tage'] . ' Tage · ' . Urlaub::jahrText($m, $v) . ' Urlaubstage') . '</div>'
                . self::urlaubZettel($m, $v, (int)substr($heute, 0, 4), true, true) . $halbtage;
        } elseif ($v) {
            $r = Tarif::rechner($m, $v, $heute);
            $g = $r['gehalt'];
            $o .= '<div class="pe-werte">'
                . self::wert($v['modus'] === 'tarif' ? (($g['tarif']['kurz'] ?? 'TG') === 'EG' ? 'Entgeltgruppe · Stufe' : 'Tätigkeitsgruppe · Berufsjahre') : 'Vergütung', $v['modus'] === 'tarif' ? Tarif::gruppeText($g['tarif'], $g['gruppe']) . ' · ' . $g['stufe_text'] : ($v['modus'] === 'azubi' ? $g['stufe_text'] : ($v['modus'] === 'stunde' ? 'Stundenlohn ' . Personal::euro((int)$v['lohn_cent']) : 'frei vereinbart')),
                    in_array($v['modus'], ['frei', 'stunde'], true) ? '' : $g['tarif']['name'] . ' (Fassung ab ' . Personal::d($g['tarif']['ab']) . ')' . ($v['modus'] === 'tarif' ? ' · im ' . $g['berufsjahr'] . '. Berufsjahr' : ''))
                . self::wert('Arbeitszeit', Personal::komma((float)$v['stunden']) . ' Std. / Woche', Personal::komma($g['anteil'] * 100, 1) . ' % von ' . Personal::komma((float)$t['wochenstunden']) . ' Std. · ' . (int)$v['tage'] . ' Tage · ' . Urlaub::jahrText($m, $v) . ' Urlaubstage')
                . self::wert($v['modus'] === 'stunde' ? 'Im Monat etwa (brutto)' : 'Monatsgehalt brutto', Personal::euro($g['monat_cent']), ($v['modus'] === 'frei' ? 'vereinbart ' : ($v['modus'] === 'stunde' ? 'geschätzt aus den vereinbarten Stunden ' : 'Tarif ')) . Personal::euro($g['tarif_cent']) . ((int)$g['zulage_cent'] > 0 ? ' · Zulage ' . Personal::euro($g['zulage_cent']) : '')) . '</div>';
            $mind = Tarif::mindestlohn($heute);
            if ($v['modus'] !== 'azubi' && $mind > 0 && $r['stunde_cent'] < $mind) $o .= '<p class="notice warn">Je Stunde ergeben sich ' . Personal::euro($r['stunde_cent']) . '. Der gesetzliche Mindestlohn liegt bei ' . Personal::euro($mind) . ' (bitte prüfen; für Auszubildende und einige Ausnahmen gilt er nicht).</p>';
            $o .= self::urlaubZettel($m, $v, (int)substr($heute, 0, 4), true, true) . $halbtage;
            if ($v['modus'] === 'tarif') $o .= self::stufenLeiste($g);
            $n = Tarif::naechsteStufe($m, $v, $heute);
            if ($n) $o .= '<p class="pe-hin">' . pe_h($n['titel']) . ' am <strong>' . Personal::d($n['datum']) . '</strong>' . ($n['mehr_cent'] > 0 ? ' (+' . Personal::euro($n['mehr_cent']) . ' im Monat)' : '') . '. Praxisherz erinnert unter „Fristen“ daran.</p>';
            elseif ($v['modus'] === 'tarif') $o .= '<p class="pe-hin">Die höchste Stufe ist erreicht.</p>';
            $s = $r['sonder'];
            $o .= '<h3>Rechner ' . self::hilfe('Stundenlohn: Monatsgehalt geteilt durch die bezahlten Stunden (Tarif: ' . (int)$t['teiler'] . ' Stunden im Monat bei Vollzeit). „Ohne Urlaub“ rechnet nur die Stunden, in denen gearbeitet wird. '
                    . '„Je anwesender Stunde“ zieht zusätzlich ' . $r['feiertage'] . ' Feiertage ab und rechnet die Sonderzahlung ein. „Mit Krankheitstagen“ zieht zusätzlich die im Urlaubsplan eingetragenen Krankheitstage der letzten zwölf Monate ab – ein fiktiver Wert, der zeigt, was eine tatsächlich gearbeitete Stunde kostet.') . '</h3><div class="pe-werte">'
                . self::wert('Stundenlohn (mit Urlaub)', Personal::euro($r['stunde_cent']), 'je bezahlter Stunde')
                . self::wert('Stundenlohn ohne Urlaub', Personal::euro($r['ohne_urlaub_cent']), 'je Arbeitsstunde, ' . Urlaub::jahrText($m, $v) . ' Urlaubstage abgezogen')
                . self::wert('Je anwesender Stunde', Personal::euro($r['anwesend_cent']), 'ohne Urlaub und Feiertage, mit Sonderzahlung')
                . self::wert('Mit Krankheitstagen', Personal::euro($r['krank_cent']), 'je anwesender Stunde, zusätzlich ' . Personal::komma($r['krank_tage'], 1) . ' eingetragene Krankheitstage der letzten 12 Monate abgezogen · Kosten ' . Personal::euro($r['krank_kosten_cent']) . ' je Stunde')
                . self::wert('Sonderzahlung ' . $r['jahr'], Personal::euro($s['cent']), $s['grund'])
                . self::wert('Jahresgehalt brutto', Personal::euro($r['jahr_cent']), '12 Monatsgehälter und Sonderzahlung')
                . self::wert('Kosten für die Praxis', Personal::euro($r['kosten_jahr_cent']) . ' im Jahr', Personal::euro($r['kosten_monat_cent']) . ' im Monat · ' . Personal::euro($r['kosten_stunde_cent']) . ' je anwesender Stunde · mit ' . Personal::komma($r['ag_prozent'], 1) . ' % Arbeitgeberanteilen')
                . '</div><p class="pe-hin">Gerechnet mit dem heutigen Stand. Elternzeit und Rückzahlung der Sonderzahlung berücksichtigt der Rechner nicht; Krankheitstage nur im Wert „Mit Krankheitstagen“.</p>' . self::OHNE_GEWAEHR;
        } else $o .= '<p class="muted leerstand">Noch kein gültiger Vertragsstand. Unten den ersten Stand eintragen.</p>';

        $stand = (int)($get['stand'] ?? 0);
        $o .= '<h3>Vertragsstände ' . self::hilfe('Jede Änderung (mehr oder weniger Stunden, andere Gruppe, neues Gehalt) wird als neuer Stand mit „gültig ab“ eingetragen. Frühere Stände bleiben stehen; ein Stand in der Zukunft gilt ab seinem Datum von selbst.') . '</h3>';
        if ($alle) {
            $o .= '<div class="pe-breit"><table><tr><th>Gültig ab</th><th>Stunden</th><th>Gehalt</th><th>Urlaub</th><th>Notiz</th><th><span class="pe-unsichtbar">Aktionen</span></th></tr>';
            foreach ($alle as $x) {
                $gx = Tarif::gehalt($m, $x, max((string)$x['ab'], $v && $x['id'] === $v['id'] ? $heute : (string)$x['ab']));
                $o .= '<tr' . ($v && $x['id'] === $v['id'] ? ' class="pe-gilt"' : '') . '><td>' . Personal::d((string)$x['ab']) . ($v && $x['id'] === $v['id'] ? ' ' . self::tag('gilt', 'ok') : ((string)$x['ab'] > $heute ? ' ' . self::tag('künftig', 'opt') : '')) . '</td>'
                    . '<td>' . Personal::komma((float)$x['stunden']) . ' Std. · ' . (int)$x['tage'] . ' Tage (' . implode(' ', array_map(fn($n) => Urlaub::WOCHENTAGE[$n] . (($ts = Urlaub::tagstunden($x)) ? ' ' . Personal::komma($ts[$n] / 60) : ''), Urlaub::wochentage($x))) . ')</td><td>' . ($x['modus'] === 'tarif' ? Tarif::gruppeText($gx['tarif'], (int)$x['gruppe']) . ' · ' : ($x['modus'] === 'azubi' ? 'Ausbildung · ' : '')) . ($x['modus'] === 'ohne' ? 'ohne Gehalt' : Personal::euro($gx['monat_cent']))
                    . ((int)$x['minijob'] === 1 ? ' · Minijob' : '') . '</td><td>' . Urlaub::jahrText($m, $x) . ' Tage' . ((int)$x['urlaub_voll'] === 1 && Urlaub::jahrText($m, $x) !== (string)(int)$x['urlaub'] ? ' <small class="muted">(' . (int)$x['urlaub'] . ' bei 5 Tagen)</small>' : '') . '</td><td>' . pe_h((string)$x['notiz']) . '</td><td class="pe-rechts"><span class="pe-knoepfe">'
                    . '<a class="ib" href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'vertrag', 'stand' => (int)$x['id']])) . '#stand" title="Stand ändern" aria-label="Stand ändern">' . self::ico('bearbeiten') . '</a>'
                    . self::form('vertrag-loeschen', ['id' => (int)$x['id']], 'inline', $hier) . self::muell('Stand ab ' . Personal::d((string)$x['ab']) . ' löschen', 'Stand löschen?') . '</form></span></td></tr>';
            }
            $o .= '</table></div>';
        }
        $aendern = null;
        foreach ($alle as $x) if ((int)$x['id'] === $stand) $aendern = $x;
        if ($aendern) $o .= '<h3 id="stand">Stand ab ' . Personal::d((string)$aendern['ab']) . ' ändern</h3>' . self::vertragFormular($m, $aendern, $t, false) . '<p><a href="' . pe_h($hier) . '">Abbrechen</a></p>';
        else $o .= '<details class="fold" id="stand"' . (!$alle || (int)($get['neu'] ?? 0) === 1 ? ' open' : '') . '><summary>' . ($alle ? 'Neuer Stand (Stunden, Gruppe oder Gehalt ändern)' : 'Ersten Stand eintragen') . '</summary>' . self::vertragFormular($m, $alle[0] ?? null, $t, true) . '</details>';
        return $o;
    }

    private static function reiterGespraeche(array $m, array $get): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'gespraeche']);
        $liste = Gespraeche::liste($m['id']);
        $gid = (int)($get['g'] ?? 0);
        $g = null;
        foreach ($liste as $x) if ((int)$x['id'] === $gid) $g = $x;
        $art = (string)($get['vorlage'] ?? '');
        $v = Gespraeche::VORLAGEN[$art] ?? null;
        $o = '';
        if ($g || $v) {
            $w = static fn(string $k, string $vorgabe = ''): string => $g ? (string)$g[$k] : $vorgabe;
            $naechstes = $v && $v['monate'] > 0 ? date('Y-m-d', (int)strtotime(self::heute() . ' +' . $v['monate'] . ' months')) : '';
            $o .= '<h3>' . ($g ? 'Gespräch vom ' . Personal::d((string)$g['datum']) . ' ändern' : 'Neues Gespräch: ' . pe_h(Gespraeche::ARTEN[$art])) . '</h3>'
                . ($g ? '' : '<p class="muted">Die Leitfragen sind ein Vorschlag aus der Vorlage. Ändern oder löschen Sie, was nicht passt. <a href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'gespraeche', 'vorlage' => 'wahl'])) . '">Andere Vorlage wählen</a></p>')
                . self::form('gespraech-speichern', ['ma' => $m['id'], 'id' => $g ? (int)$g['id'] : 0], 'pe-form', $hier)
                . '<div class="pe-felder">' . self::feld('Datum', 'datum', $w('datum', self::heute()), 'date', ' required') . self::wahl('Art', 'art', Gespraeche::ARTEN, $w('art', $art))
                . self::feld('Geführt von', 'mit', $w('mit'), 'text', ' maxlength="100"') . self::feld('Nächstes Gespräch am', 'naechstes', $w('naechstes', $naechstes), 'date') . '</div>'
                . '<label class="pe-voll">Inhalt<textarea name="inhalt" rows="14" maxlength="8000">' . pe_h($g ? (string)$g['inhalt'] : $v['inhalt']) . '</textarea></label>'
                . '<label class="pe-voll">Vereinbarungen und Ziele<textarea name="ziele" rows="6" maxlength="4000">' . pe_h($g ? (string)$g['ziele'] : $v['ziele']) . '</textarea></label>'
                . '<p class="actions"><button class="primary">Gespräch speichern</button> <a class="button secondary" href="' . pe_h($hier) . '">Abbrechen</a></p></form>';
            return $o;
        }
        if ($art !== '') {   // Auswahl der Vorlage
            $o .= '<h3>Neues Gespräch: Vorlage wählen</h3><p class="muted">Jede Vorlage bringt Leitfragen für diese Art von Gespräch mit. Der Text bleibt frei änderbar.</p><div class="pe-vorlagen">';
            foreach (Gespraeche::VORLAGEN as $a => $x) {
                $o .= '<a class="pe-vorlage" href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'gespraeche', 'vorlage' => $a])) . '"><strong>' . pe_h(Gespraeche::ARTEN[$a]) . '</strong><span>' . pe_h($x['kurz']) . '</span></a>';
            }
            return $o . '</div><p class="actions"><a class="button secondary" href="' . pe_h($hier) . '">Abbrechen</a></p>';
        }
        $o .= '<p class="actions"><a class="button primary mit-icon" href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'gespraeche', 'vorlage' => 'wahl'])) . '">' . self::ico('plus') . 'Neues Gespräch</a></p>';
        if (!$liste) return $o . '<p class="muted leerstand">Noch kein Gespräch eingetragen.</p>';
        $doks = Dokumente::fuerGespraeche($m['id']);
        $pdf = (int)($get['pdf'] ?? 0);
        foreach ($liste as $i => $x) {
            $gd = $doks[(int)$x['id']] ?? [];
            $o .= '<details class="fold pe-gespraech"' . ($i === 0 || (int)$x['id'] === $pdf ? ' open' : '') . '><summary><strong>' . Personal::d((string)$x['datum']) . '</strong> ' . pe_h(Gespraeche::ARTEN[$x['art']] ?? 'Gespräch')
                . ($x['mit'] !== '' ? ' <span class="muted">· ' . pe_h((string)$x['mit']) . '</span>' : '') . ($x['naechstes'] !== '' ? ' ' . self::tag('nächstes ' . Personal::d((string)$x['naechstes']), 'opt') : '') . ($gd ? ' ' . self::tag(count($gd) === 1 ? '1 Protokoll' : count($gd) . ' Protokolle', 'ok') : '') . '</summary>'
                . ($x['inhalt'] !== '' ? '<p class="pe-text">' . nl2br(pe_h((string)$x['inhalt'])) . '</p>' : '')
                . ($x['ziele'] !== '' ? '<h4>Vereinbarungen und Ziele</h4><p class="pe-text">' . nl2br(pe_h((string)$x['ziele'])) . '</p>' : '')
                . ($gd ? '<h4>Protokoll</h4><p>' . self::nachweisDoks($gd) . '</p>' : '');
            // Unterschriebenes Protokoll als PDF dazulegen (nur mit dem Recht „gespraeche“ sichtbar, auch unter Dokumente)
            if ((int)$x['id'] === $pdf) {
                $o .= '<div class="pe-nw-neu" id="pdf"><h4>Protokoll zu diesem Gespräch ablegen ' . self::hilfe('Das unterschriebene Protokoll als PDF. Es liegt danach unter „Dokumente“ bei den Gesprächsprotokollen und ist nur mit dem Recht „Gespräche“ zu öffnen – auch nicht mit dem Recht „Akte“.') . '</h4>'
                    . '<div class="pe-ablage" data-hochladen="' . pe_h(pe_basis() . '/hochladen?ma=' . $m['id'] . '&gespraech=' . (int)$x['id']) . '" data-weiter="' . pe_h($hier . '&pdf=' . (int)$x['id']) . '#pdf" data-kategorie="pe-kat-gespraech" tabindex="0" role="button">' . self::ico('pdf')
                    . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB je Datei)</small><input type="file" accept="application/pdf,.pdf" multiple hidden><p class="pe-ablage-stand" role="status" hidden></p></div>'
                    . '<p class="actions"><a class="button secondary" href="' . pe_h($hier) . '">Fertig</a></p></div>';
            }
            $o .= '<p class="pe-knoepfe"><small class="muted">eingetragen von ' . pe_h((string)$x['name']) . ' am ' . date('d.m.Y', (int)$x['zeit']) . '</small><span class="pe-fuell"></span>'
                . '<a class="ib" href="' . pe_h($hier . '&pdf=' . (int)$x['id']) . '#pdf" title="Protokoll als PDF dazulegen" aria-label="Protokoll zum Gespräch vom ' . Personal::d((string)$x['datum']) . ' dazulegen">' . self::ico('pdf') . '</a>'
                . '<a class="ib" href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'gespraeche', 'g' => (int)$x['id']])) . '" title="Gespräch ändern" aria-label="Gespräch ändern">' . self::ico('bearbeiten') . '</a>'
                . self::form('gespraech-loeschen', ['id' => (int)$x['id']], 'inline', $hier) . self::muell('Gespräch löschen', 'Gespräch löschen? Protokolle bleiben unter „Dokumente“.') . '</form></p></details>';
        }
        return $o;
    }

    private static function reiterFortbildungen(array $m): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'fortbildungen']);
        $heute = self::heute();
        $o = '';
        $stand = Nachweise::stand($m['id']);
        if ($stand) {
            $o .= '<ul class="pe-fristen">';
            foreach ($stand as $s) {
                $tage = $s['bis'] !== '' ? (int)round((strtotime($s['bis'] . ' 12:00:00 UTC') - strtotime($heute . ' 12:00:00 UTC')) / 86400) : null;
                $marke = $s['fehlt'] ? self::tag('fehlt', 'warn') : ($tage === null ? self::tag('vorhanden', 'ok') : self::tag($tage < 0 ? 'überfällig' : 'bis ' . Personal::d($s['bis']), $tage < 0 ? 'err' : ($tage <= 90 ? 'warn' : 'ok')));
                $o .= '<li class="pe-frist"><span class="pe-was">' . pe_h($s['name']) . '<small>' . Nachweise::BEREICHE[$s['bereich']] . ($s['datum'] !== '' ? ' · zuletzt ' . Personal::d($s['datum']) : '')
                    . ($s['monate'] > 0 ? ' · alle ' . ($s['monate'] % 12 === 0 ? ($s['monate'] === 12 ? '12 Monate' : intdiv($s['monate'], 12) . ' Jahre') : $s['monate'] . ' Monate') : '') . '</small></span>' . $marke
                    . self::eintragenLink((int)$m['id'], (int)$s['art'], $s['name']) . '</li>';
            }
            $o .= '</ul>';
        }
        $o .= self::stundenZeile((int)$m['id'], $heute) . '<p class="pe-knoepfe">' . self::nachweisDruck((int)$m['id'], (int)substr($heute, 0, 4)) . '</p>';
        // Von der Person selbst gemeldete Fortbildungen: hier bestätigen oder ablehnen
        $meld = Nachweise::meldungen($m['id']);
        if ($meld) $o .= '<h3>Gemeldet, noch nicht bestätigt ' . self::hilfe('Die Person hat die Fortbildung in „Mein Bereich“ gemeldet. Mit „Bestätigen“ wird sie ein normaler Eintrag, die beigelegten PDFs hängen dann daran. Bei „Ablehnen“ sieht die Person Ihre Antwort; ihre PDFs werden gelöscht.') . '</h3>' . self::meldungen($meld, $hier, true, false);
        // Fortbildungen aus dem Urlaubsplan, die vorbei sind, aber noch keinen Eintrag haben: mit einem Klick eintragen (Datum und Stunden vorbelegt)
        $offen = Nachweise::ohneEintrag($m, $heute);
        if ($offen) {
            $o .= '<h3>Aus dem Urlaubsplan ' . self::hilfe('Genehmigte Fortbildungstage der letzten zwölf Monate, zu denen noch kein Eintrag steht. „Eintragen“ belegt Datum und Stunden (Soll der Tage laut Vertrag) vor.') . '</h3><ul class="pe-fristen pe-aus-plan">';
            foreach ($offen as $a) {
                $zeit = $a['von'] === $a['bis'] ? Personal::d($a['von']) : Personal::d($a['von']) . ' – ' . Personal::d($a['bis']);
                $o .= '<li class="pe-frist"><span class="pe-wann">' . pe_h($zeit) . '</span><span class="pe-was">Fortbildung laut Urlaubsplan' . ($a['notiz'] !== '' ? '<small>' . pe_h($a['notiz']) . '</small>' : '') . '</span>' . self::tag('ohne Eintrag', 'warn')
                    . self::sprung($hier . '&datum=' . $a['von'] . '&stunden=' . rawurlencode(Personal::komma($a['stunden'])) . '&notiz=' . rawurlencode($a['notiz'] !== '' ? $a['notiz'] : 'Fortbildung ' . $zeit) . '#eintragen', 'Fortbildung vom ' . $zeit . ' eintragen', 'plus') . '</li>';
            }
            $o .= '</ul>';
        }
        // PDFs zum gerade eingetragenen (oder gewählten) Eintrag ablegen: Zertifikat, Rechnung – auch mehrere
        $neu = (int)($_GET['neu'] ?? 0);
        $eintrag = $neu > 0 ? Nachweise::eintrag($neu) : null;
        if ($eintrag && (int)$eintrag['mitarbeiter'] === (int)$m['id']) {
            $doks = Dokumente::fuerNachweise($m['id'])[$neu] ?? [];
            $o .= '<div class="pe-nw-neu" id="neu"><h3>PDF zu „' . pe_h((string)$eintrag['art_name']) . ' vom ' . Personal::d((string)$eintrag['datum']) . '“ ' . self::hilfe('Zertifikat, Teilnahmebescheinigung oder Rechnung als PDF. Die Dateien liegen danach unter „Dokumente“ und bleiben mit diesem Eintrag verbunden. Mehrere Dateien auf einmal sind möglich.') . '</h3>'
                . ($doks ? '<p>' . self::nachweisDoks($doks) . '</p>' : '')
                . '<div class="pe-form">' . self::wahl('Art des Dokuments', 'kategorie', ['zertifikat' => Dokumente::KATEGORIEN['zertifikat'], 'rechnung' => Dokumente::KATEGORIEN['rechnung'], 'nachweis' => Dokumente::KATEGORIEN['nachweis'], 'sonst' => Dokumente::KATEGORIEN['sonst']], 'zertifikat', ' id="pe-kat-nw"') . '</div>'
                . '<div class="pe-ablage" data-hochladen="' . pe_h(pe_basis() . '/hochladen?ma=' . $m['id'] . '&nachweis=' . $neu) . '" data-weiter="' . pe_h($hier . '&neu=' . $neu) . '#neu" data-kategorie="pe-kat-nw" tabindex="0" role="button">' . self::ico('pdf')
                . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB je Datei)</small><input type="file" accept="application/pdf,.pdf" multiple hidden><p class="pe-ablage-stand" role="status" hidden></p></div>'
                . '<p class="actions"><a class="button secondary" href="' . pe_h($hier) . '">Fertig</a></p></div>';
        }
        $arten = [];
        foreach (Nachweise::arten() as $a) $arten[$a['id']] = $a['name'] . ($a['monate'] > 0 ? ' (alle ' . $a['monate'] . ' Mon.)' : '');
        // Eintrag ändern (Stift in der Tabelle): Formular mit den gespeicherten Werten
        $nw = (int)($_GET['nw'] ?? 0);
        $alt = $nw > 0 ? Nachweise::eintrag($nw) : null;
        if ($alt && (int)$alt['mitarbeiter'] === (int)$m['id']) {
            if (!isset($arten[(int)$alt['art']])) $arten[(int)$alt['art']] = (string)$alt['art_name'];
            $o .= '<div class="pe-nw-neu" id="nw"><h3>„' . pe_h((string)$alt['art_name']) . ' vom ' . Personal::d((string)$alt['datum']) . '“ ändern</h3>'
                . self::nachweisFormular($hier, 'nachweis-aendern', ['id' => $nw], $arten, ['art' => (string)(int)$alt['art'], 'datum' => (string)$alt['datum'], 'bis' => (string)$alt['bis'],
                    'stunden' => (float)$alt['stunden'] > 0 ? Personal::komma((float)$alt['stunden']) : '', 'anbieter' => (string)$alt['anbieter'], 'kosten' => (int)$alt['kosten_cent'] > 0 ? Personal::komma((int)$alt['kosten_cent'] / 100) : '', 'notiz' => (string)$alt['notiz']],
                    '<button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button> <a class="button secondary" href="' . pe_h($hier) . '">Abbrechen</a>') . '</div>';
        }
        // Vorbelegung aus dem Link (Art, Datum, Stunden, Notiz – etwa aus dem Urlaubsplan); nur geprüfte Werte
        $g = $_GET;
        $vor = ['art' => isset($arten[(int)($g['art'] ?? 0)]) ? (string)(int)$g['art'] : '', 'datum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($g['datum'] ?? '')) ? (string)$g['datum'] : $heute, 'bis' => '',
            'stunden' => preg_match('/^\d{1,4}(?:[.,]\d{1,2})?$/D', (string)($g['stunden'] ?? '')) ? (string)$g['stunden'] : '', 'anbieter' => '', 'kosten' => '', 'notiz' => mb_substr(trim((string)($g['notiz'] ?? '')), 0, 300)];
        $o .= '<h3 id="eintragen">Eintragen</h3>' . self::nachweisFormular($hier, 'nachweis-eintragen', ['ma' => $m['id']], $arten, $vor, '<button class="primary">Eintragen</button>')
            . '<h3>Alle Einträge</h3>' . self::nachweisTabelle(Nachweise::liste($m['id']), true, $m['id'])
            . '<p class="pe-hin">Zertifikate und Rechnungen legen Sie als PDF direkt am Eintrag ab (nach dem Eintragen oder über das PDF-Symbol in der Zeile); sie erscheinen auch unter „Dokumente“. Der Stift ändert einen Eintrag. Neue Arten, Intervalle und das Stunden-Soll je Jahr: Einstellungen → Fortbildungen.</p>';
        return $o;
    }

    /** Felder eines Fortbildungseintrags (Eintragen und Ändern gleich), $w = Werte je Feldname. */
    private static function nachweisFormular(string $hier, string $aktion, array $versteckt, array $arten, array $w, string $knoepfe): string {
        return self::form($aktion, $versteckt, 'pe-form', $hier) . '<div class="pe-felder">' . self::wahl('Was', 'art', $arten, $w['art']) . self::feld('Datum (Teilnahme, Nachweis)', 'datum', $w['datum'], 'date', ' required')
            . self::feld('Gültig bis ' . self::hilfe('Leer lassen: Praxisherz rechnet das Datum aus dem Intervall der Art. Für einmalige Nachweise bleibt es leer.'), 'bis', $w['bis'], 'date')
            . self::feld('Stunden', 'stunden', $w['stunden'], 'text', ' inputmode="decimal" maxlength="6"') . self::feld('Anbieter', 'anbieter', $w['anbieter'], 'text', ' maxlength="100"')
            . self::feld('Kosten in €', 'kosten', $w['kosten'], 'text', ' inputmode="decimal" maxlength="10"') . self::feld('Notiz', 'notiz', $w['notiz'], 'text', ' maxlength="300"') . '</div><p class="actions">' . $knoepfe . '</p></form>';
    }

    private static function groesse(int $b): string { return $b >= 1048576 ? Personal::komma($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB'; }

    /** Knopf „Am Pad unterschreiben“ (Erklärung zu Schweigepflicht und Datenschutz über das Modul Signatur); leer ohne Signatur. */
    public static function padKnopf(string $ziel): string {
        if (!Unterschrift::da()) return '';
        return '<div class="pe-padknopf">' . self::form('pad-unterschrift', ['ziel' => $ziel], 'inline')
            . '<button class="secondary mit-icon">' . self::ico('unterschrift') . 'Schweigepflicht und Datenschutz am Pad unterschreiben</button></form>'
            . (Unterschrift::wartet($ziel) ? ' <small class="muted">Unterschrift begonnen – das PDF erscheint hier, sobald es unterschrieben ist.</small>' : '')
            . ' ' . self::hilfe('Öffnet das Modul Signatur mit der Vorlage der Art „Team und Praktikum“ und schickt sie ans Pad dieses Arbeitsplatzes. Das unterschriebene PDF wird hier abgelegt, nie in T2med.') . '</div>';
    }

    private static function reiterDokumente(array $m): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'dokumente']);
        try { Unterschrift::einsammeln(); } catch (\Throwable) { /* Austauschordner nicht lesbar: beim nächsten Mal */ }
        $dok = Dokumente::liste($m['id']);
        $o = self::padKnopf('ma:' . $m['id']);
        if (!$dok) $o .= '<p class="muted leerstand">Noch keine Dokumente. Arbeitsvertrag, Zeugnisse oder Zertifikate als PDF ablegen.</p>';
        $kat = '';
        $bearbeiten = (int)($_GET['dok'] ?? 0);
        if (count($dok) > 3) $o .= '<p class="pe-doksuche"><input type="search" placeholder="Dokument suchen" aria-label="Dokument suchen" data-pe-doksuche></p>';
        $nachweise = [0 => '– kein Bezug –'];
        foreach (Nachweise::liste($m['id']) as $n) $nachweise[(int)$n['id']] = $n['art_name'] . ' vom ' . Personal::d((string)$n['datum']);
        foreach ($dok as $d) {
            if ($d['kategorie'] !== $kat) { $o .= ($kat !== '' ? '</ul>' : '') . '<h3 class="pe-dok-kat">' . pe_h(Dokumente::KATEGORIEN[$d['kategorie']] ?? 'Sonstiges') . '</h3><ul class="pe-doks">'; $kat = (string)$d['kategorie']; }
            if ((int)$d['id'] === $bearbeiten) {
                // Umbenennen, Art ändern, einem Fortbildungseintrag zuordnen: Formular an Stelle der Zeile
                $o .= '<li class="pe-dok-bearbeiten" id="dok' . (int)$d['id'] . '">' . self::form('dokument-aendern', ['id' => (int)$d['id'], 'ma' => $m['id']], 'pe-form', $hier)
                    . self::feld('Titel', 'titel', (string)$d['titel'], 'text', ' maxlength="100" required autofocus')
                    . self::wahl('Art des Dokuments', 'kategorie', Dokumente::KATEGORIEN, (string)$d['kategorie'])
                    . (count($nachweise) > 1 ? self::wahl('Gehört zu Fortbildung ' . self::hilfe('Zertifikat oder Rechnung einem Eintrag unter „Fortbildungen“ zuordnen. Das PDF erscheint dann dort in der Zeile; wer das Recht „Fortbildungen“ hat oder die Person selbst, kann es öffnen.'), 'nachweis', $nachweise, (string)(int)$d['nachweis']) : '')
                    . '<p class="actions"><button class="primary mit-icon">' . self::ico('haken') . 'Speichern</button> <a class="button secondary" href="' . pe_h($hier) . '">Abbrechen</a></p></form></li>';
                continue;
            }
            $bezug = (int)$d['nachweis'] > 0 && $d['nachweis_name'] !== null
                ? ' · <a href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'fortbildungen', 'neu' => (int)$d['nachweis']]) . '#neu') . '">zu ' . pe_h((string)$d['nachweis_name']) . ' vom ' . Personal::d((string)$d['nachweis_datum']) . '</a>' : '';
            $o .= '<li data-titel="' . pe_h(mb_strtolower(trim((string)$d['titel'] . ' ' . ($d['nachweis_name'] ?? '')))) . '">' . self::ico('pdf') . '<span class="pe-was"><strong>' . pe_h((string)$d['titel']) . '</strong><small>PDF, ' . self::groesse((int)$d['groesse']) . ' · ' . date('d.m.Y', (int)$d['zeit']) . ' · ' . pe_h((string)$d['name']) . $bezug . '</small></span>'
                . '<a class="button secondary small" href="' . pe_h(pe_basis() . '/dokument/' . (int)$d['id']) . '" target="_blank" rel="noopener">Öffnen</a>'
                . '<a class="ib" href="' . pe_h($hier . '&dok=' . (int)$d['id'] . '#dok' . (int)$d['id']) . '" title="Umbenennen oder Art ändern" aria-label="Dokument „' . pe_h((string)$d['titel']) . '“ umbenennen oder Art ändern">' . self::ico('bearbeiten') . '</a>'
                . self::form('dokument-loeschen', ['id' => (int)$d['id']], 'inline', $hier) . self::muell('Dokument „' . $d['titel'] . '“ löschen', 'Dokument löschen?') . '</form></li>';
        }
        if ($kat !== '') $o .= '</ul>';
        $o .= '<h3>Ablegen</h3><div class="pe-form">' . self::wahl('Art des Dokuments', 'kategorie', Dokumente::KATEGORIEN, 'vertrag', ' id="pe-kategorie"') . '</div>'
            . '<div class="pe-ablage" data-hochladen="' . pe_h(pe_basis() . '/hochladen?ma=' . $m['id']) . '" data-weiter="' . pe_h($hier) . '" tabindex="0" role="button">' . self::ico('pdf')
            . ' PDF hierher ziehen oder <u>auswählen</u> <small class="muted">(höchstens 7 MB)</small><input type="file" accept="application/pdf,.pdf" hidden><p class="pe-ablage-stand" role="status" hidden></p></div>';
        return $o;
    }

    private static function reiterVerlauf(array $m): string {
        $v = Personal::verlauf($m['id']);
        $k = UrlaubAnsicht::kenntnisListe((int)$m['id']);
        if (!$v) return $k . '<p class="muted leerstand">Noch keine Änderungen.</p>';
        $o = $k . '<p class="pe-hin">Wer hat wann was an dieser Akte geändert. Inhalte wie Gehalt oder Gesprächstexte stehen hier nicht.</p><table><tr><th>Wann</th><th>Wer</th><th>Was</th></tr>';
        foreach ($v as $z) $o .= '<tr><td>' . date('d.m.Y H:i', (int)$z['zeit']) . '</td><td>' . pe_h((string)$z['name']) . '</td><td>' . pe_h((string)$z['text']) . '</td></tr>';
        return $o . '</table>';
    }

    private static function fristenSeite(array $fristen): string {
        $o = '<section class="card"><h2>Was steht an? ' . self::hilfe('Praxisherz rechnet die Fristen aus den Akten: Probezeit, Befristung, nächste Tarifstufe, Auffrischungen, fehlende Pflichtnachweise, Gespräche und Jubiläen. '
            . 'Sie sehen nur Fristen aus Bereichen, für die Sie das Recht haben. Wie weit die Vorschau reicht, steht unter Einstellungen → Erinnerungen.') . '</h2>';
        if (!$fristen) return $o . '<p class="muted leerstand">Nichts steht an.</p></section>';
        // Nach Dringlichkeit in Abschnitten; Späteres ist zugeklappt, solange davor noch etwas steht
        $teile = ['Überfällig' => [], 'In den nächsten 30 Tagen' => [], 'Fehlt noch' => [], 'Später' => []];
        foreach ($fristen as $f) $teile[$f['art'] === 'fehlt' ? 'Fehlt noch' : ['err' => 'Überfällig', 'warn' => 'In den nächsten 30 Tagen'][$f['stufe']] ?? 'Später'][] = $f;
        $davor = count($teile['Überfällig']) + count($teile['In den nächsten 30 Tagen']) + count($teile['Fehlt noch']);
        foreach ($teile as $titel => $liste) {
            if (!$liste) continue;
            $zeilen = '<ul class="pe-fristen">';
            foreach ($liste as $f) $zeilen .= self::fristZeile($f, true, self::u('/team', ['ansicht' => 'fristen']));
            $zeilen .= '</ul>';
            $o .= $titel === 'Später' ? '<details class="how pe-fristteil"' . ($davor === 0 ? ' open' : '') . '><summary>' . $titel . ' (' . count($liste) . ')</summary>' . $zeilen . '</details>' : '<h3 class="pe-fristteil">' . $titel . ' (' . count($liste) . ')</h3>' . $zeilen;
        }
        return $o . '</section>';
    }

    private static function gehaltSeite(array $get = []): string {
        $heute = self::heute();
        $t = Tarif::gueltig($heute);
        $zeilen = '';
        $ohne = 0;
        $sum = ['stunden' => 0.0, 'monat' => 0, 'sonder' => 0, 'kosten_monat' => 0, 'kosten_jahr' => 0, 'n' => 0, 'fobi' => 0];
        $jahr = (int)substr($heute, 0, 4);
        // Filter nach Art der Akte (MFA, Ärztin/Arzt …); Summen oben gelten für die Auswahl
        $alle = Personal::liste(true, $heute);
        $arten = [];
        foreach (Personal::ARTEN as $art => $x) if (($n = count(array_filter($alle, fn($m) => $m['art'] === $art))) > 0) $arten[$art] = $n;
        $wahl = is_string($get['art'] ?? null) && isset($arten[$get['art']]) ? $get['art'] : '';
        $filter = '';
        if (count($arten) > 1) {
            $filter = '<p class="vg-chips pe-dp-filter" aria-label="Nach Art der Beschäftigten filtern"><a class="vg-chip' . ($wahl === '' ? ' on' : '') . '" href="' . pe_h(self::u('/team', ['ansicht' => 'gehalt'])) . '">Alle</a>';
            foreach ($arten as $art => $n) $filter .= '<a class="vg-chip' . ($wahl === $art ? ' on" aria-current="true' : '') . '" href="' . pe_h(self::u('/team', ['ansicht' => 'gehalt', 'art' => $art])) . '">' . pe_h(Personal::ARTEN[$art]) . ' ' . $n . '</a>';
            $filter .= '</p>';
        }
        foreach ($alle as $m) {
            if ($wahl !== '' && $m['art'] !== $wahl) continue;
            $v = Personal::vertrag($m['id'], $heute);
            $link = '<a href="' . pe_h(self::u('/team', ['id' => $m['id'], 'reiter' => 'vertrag'])) . '"><strong>' . pe_h($m['name']) . '</strong></a><br><small>' . pe_h($m['beruf'] !== '' ? $m['beruf'] : Personal::ARTEN[$m['art']]) . '</small>';
            $fobi = Nachweise::kostenJahr((int)$m['id'], $jahr);
            $sum['fobi'] += $fobi;
            $fobiZelle = '<td class="pe-zahl pe-mehrsp">' . ($fobi > 0 ? Personal::euro($fobi) : '–') . '</td>';
            // Zellen einzeln statt über colspan: schmale Fenster blenden einzelne Spalten aus (.pe-mehrsp)
            $leer = static fn(string $text): string => '<td class="muted" colspan="2">' . $text . '</td><td class="pe-mehrsp"></td><td class="pe-mehrsp"></td><td class="pe-mehrsp"></td><td></td><td></td>';
            if (!$v) { $zeilen .= '<tr><td>' . $link . '</td><td></td>' . $leer('kein Vertragsstand') . $fobiZelle . '<td></td></tr>'; continue; }
            // Ohne Gehalt (z. B. Gesellschafterin/Gesellschafter): nur die Stunden zeigen, nicht in die Summen
            if ($v['modus'] === 'ohne') { $ohne++; $zeilen .= '<tr><td>' . $link . '</td><td>ohne Gehalt</td><td class="pe-zahl">' . Personal::komma((float)$v['stunden']) . '</td>' . '<td class="muted" colspan="3">zählt in den Summen nicht mit</td><td class="pe-mehrsp"></td><td class="pe-mehrsp"></td><td class="pe-mehrsp"></td>' . $fobiZelle . '<td></td></tr>'; continue; }
            $r = Tarif::rechner($m, $v, $heute);
            $g = $r['gehalt'];
            $n = Tarif::naechsteStufe($m, $v, $heute);
            $sum['stunden'] += (float)$v['stunden']; $sum['monat'] += $g['monat_cent']; $sum['sonder'] += $r['sonder']['cent']; $sum['kosten_monat'] += $r['kosten_monat_cent']; $sum['kosten_jahr'] += $r['kosten_jahr_cent']; $sum['n']++;
            $zeilen .= '<tr><td>' . $link . '</td><td>' . ($v['modus'] === 'tarif' ? pe_h(Tarif::gruppeText($g['tarif'], $g['gruppe']) . ' · ' . str_replace(' Berufsjahr', '', $g['stufe_text'])) : ($v['modus'] === 'azubi' ? pe_h($g['stufe_text']) : ($v['modus'] === 'stunde' ? 'Stundenlohn ' . Personal::euro((int)$v['lohn_cent']) : 'frei vereinbart'))) . '</td>'
                . '<td class="pe-zahl">' . Personal::komma((float)$v['stunden']) . '</td><td class="pe-zahl">' . Personal::euro($g['monat_cent']) . '</td><td class="pe-zahl pe-mehrsp">' . Personal::euro($r['stunde_cent']) . '</td><td class="pe-zahl pe-mehrsp">' . Personal::euro($r['ohne_urlaub_cent']) . '</td>'
                . '<td class="pe-zahl pe-mehrsp" title="' . pe_h(Personal::komma($r['krank_tage'], 1) . ' Krankheitstage in den letzten 12 Monaten') . '">' . Personal::euro($r['krank_cent']) . '</td>'
                . '<td class="pe-zahl">' . Personal::euro($r['sonder']['cent']) . '</td><td class="pe-zahl">' . Personal::euro($r['kosten_monat_cent']) . '</td>' . $fobiZelle . '<td>' . ($n ? Personal::d($n['datum']) . ($n['mehr_cent'] > 0 ? '<br><small>+' . Personal::euro($n['mehr_cent']) . '</small>' : '') : '–') . '</td></tr>';
        }
        $o = '<div class="pe-werte">' . self::wert('Stellen', Personal::komma($sum['stunden'] / (float)$t['wochenstunden'], 2) . ' Vollzeit', $sum['n'] . ' Personen · ' . Personal::komma($sum['stunden']) . ' Std. / Woche' . ($ohne > 0 ? ' · dazu ' . $ohne . ' ohne Gehalt' : ''))
            . self::wert('Gehälter im Monat', Personal::euro($sum['monat']), 'brutto, ohne Arbeitgeberanteile')
            . self::wert('Sonderzahlung ' . substr($heute, 0, 4), Personal::euro($sum['sonder']), 'fällig am 1. Dezember')
            . self::wert('Kosten für die Praxis', Personal::euro($sum['kosten_jahr']) . ' im Jahr', Personal::euro($sum['kosten_monat']) . ' im Monat, mit Arbeitgeberanteilen pauschal')
            . self::wert('Fortbildungen ' . $jahr, Personal::euro($sum['fobi']), 'Kosten aller Einträge unter „Fortbildungen“ in diesem Jahr') . '</div>'
            . '<section class="card"><h2>Gehalt und Kosten' . ($wahl !== '' ? ' – ' . pe_h(Personal::ARTEN[$wahl]) : '') . '</h2>' . $filter;
        if ($zeilen === '') return $o . self::ohneAkten() . '</section>';
        return $o . '<label class="check pe-mehrwahl"><input type="checkbox"> Alle Spalten zeigen (Stundenwerte, Fortbildung)</label><div class="pe-breit"><table class="pe-gehalt"><tr><th>Name</th><th>Gruppe · Stufe</th><th class="pe-zahl">Std./Wo.</th><th class="pe-zahl">Brutto</th><th class="pe-zahl pe-mehrsp">€/Std.</th><th class="pe-zahl pe-mehrsp">ohne Urlaub</th><th class="pe-zahl pe-mehrsp">mit Krankheit ' . self::hilfe('Fiktiver Stundenlohn je tatsächlich anwesender Stunde: ohne Urlaub, Feiertage und die eingetragenen Krankheitstage der letzten zwölf Monate, mit Sonderzahlung.') . '</th><th class="pe-zahl">Sonderzahlung</th>'
            . '<th class="pe-zahl">Kosten/Monat</th><th class="pe-zahl pe-mehrsp">Fortbildung ' . $jahr . '</th><th>Nächste Stufe</th></tr>' . $zeilen . '</table></div><p class="pe-hin">Stand heute. Arbeitgeberanteile sind pauschal gerechnet (Einstellungen → Rechner).</p>' . self::OHNE_GEWAEHR . '</section>';
    }

    // ---- Team → Fortbildungen: Übersicht Person × Art, Meldungen bestätigen, für mehrere eintragen -----------------------------

    private static function fortbildungenSeite(array $get): string {
        $heute = self::heute();
        $hier = self::u('/team', ['ansicht' => 'fortbildungen']);
        $mx = Nachweise::matrix($heute);
        $o = '<section class="card"><h2>Fortbildungen und Nachweise im Team ' . self::hilfe('Je Person der jüngste Eintrag jeder Art: gültig bis, fällig (gelb: in den nächsten 90 Tagen), überfällig oder fehlt. Gezeigt werden alle Arten, die für alle Pflicht sind oder bei irgendjemandem eingetragen sind. '
            . 'Die Druckansicht ist die Liste für Berufsgenossenschaft und KV.') . '</h2>';
        $meld = Nachweise::meldungen();
        if ($meld) $o .= '<h3>Gemeldet, noch nicht bestätigt</h3>' . self::meldungen($meld, $hier, true, true);
        if (!$mx['personen']) return $o . self::ohneAkten() . '</section>';
        $o .= '<p class="pe-knoepfe"><a class="button secondary mit-icon" href="' . pe_h(self::u('/fortbildungen-druck')) . '" target="_blank" rel="noopener">' . self::ico('drucken') . 'Übersicht drucken</a></p>';
        if (!$mx['arten']) $o .= '<p class="muted leerstand">Noch keine Pflichtarten und keine Einträge.</p>';
        else {
            $o .= '<div class="pe-breit"><table class="pe-matrix"><tr><th>Name</th>';
            foreach ($mx['arten'] as $a) $o .= '<th>' . pe_h($a['name']) . ($a['alle'] ? '<br><small>für alle</small>' : '') . '</th>';
            $o .= '</tr>';
            foreach ($mx['personen'] as $p) {
                $o .= '<tr><td><a href="' . pe_h(self::u('/team', ['id' => $p['m']['id'], 'reiter' => 'fortbildungen'])) . '"><strong>' . pe_h($p['m']['name']) . '</strong></a></td>';
                foreach ($mx['arten'] as $a) {
                    $z = $p['stand'][$a['id']];
                    $marke = self::tag((string)$z['text'], (string)$z['stufe']);
                    // Fehlt oder fällig: ein Klick auf die Marke öffnet „Eintragen“ bei dieser Person, die Art ist gewählt.
                    if (in_array($z['stufe'], ['err', 'warn'], true)) $marke = '<a href="' . pe_h(self::u('/team', ['id' => $p['m']['id'], 'reiter' => 'fortbildungen', 'art' => $a['id']])) . '#eintragen" title="' . pe_h($a['name'] . ' für ' . $p['m']['name'] . ' eintragen') . '">' . $marke . '</a>';
                    $o .= '<td>' . ($z['stufe'] === '' ? '<span class="muted">–</span>' : $marke) . ($z['datum'] !== '' && $z['bis'] !== '' ? '<br><small>zuletzt ' . Personal::d($z['datum']) . '</small>' : '') . '</td>';
                }
                $o .= '</tr>';
            }
            $o .= '</table></div>';
        }
        // Für mehrere eintragen: eine Teilnahme, viele Personen
        $arten = [];
        foreach (Nachweise::arten() as $a) $arten[$a['id']] = $a['name'] . ' (' . Nachweise::BEREICHE[$a['bereich']] . ')';
        $wahl = isset($arten[(int)($get['art'] ?? 0)]) ? (int)$get['art'] : 0;
        if (!$wahl) foreach (Nachweise::arten() as $a) if ($a['bereich'] === 'unterweisung') { $wahl = $a['id']; break; }
        $faellig = $wahl ? Nachweise::faelligFuer($wahl, $heute) : [];
        $o .= '<h3 id="alle">Für mehrere eintragen ' . self::hilfe('Eine Unterweisung oder Fortbildung, an der mehrere teilgenommen haben, einmal eintragen: Art, Datum, Stunden und Häkchen je Person. Jede Person bekommt einen eigenen Eintrag. Vorgewählt sind alle, denen die Art fehlt oder bei denen sie fällig ist.') . '</h3>'
            . self::form('nachweis-alle', [], 'pe-form', $hier) . '<div class="pe-felder">' . self::wahl('Was', 'art', $arten, (string)$wahl, ' data-pe-alle-art') . self::feld('Datum', 'datum', $heute, 'date', ' required') . self::feld('Gültig bis (leer = aus dem Intervall)', 'bis', '', 'date')
            . self::feld('Stunden je Person', 'stunden', '', 'text', ' inputmode="decimal" maxlength="6"') . self::feld('Anbieter / Referent', 'anbieter', '', 'text', ' maxlength="100"') . self::feld('Kosten je Person in €', 'kosten', '', 'text', ' inputmode="decimal" maxlength="10"') . self::feld('Notiz', 'notiz', '', 'text', ' maxlength="300"') . '</div>'
            . '<div class="pe-personenwahl" data-pe-alle><p class="pe-knoepfe"><button type="button" class="secondary small" data-pe-alle-wahl="alle">Alle</button><button type="button" class="secondary small" data-pe-alle-wahl="keine">Keine</button><button type="button" class="secondary small" data-pe-alle-wahl="faellig">Fehlt oder fällig</button></p>';
        foreach ($mx['personen'] as $p) {
            $faelligFuer = [];
            foreach ($p['stand'] as $artId => $z) if (in_array($z['stufe'], ['err', 'warn'], true)) $faelligFuer[] = $artId;
            $o .= '<label class="check pe-person-haken"><input type="checkbox" name="ma[]" value="' . $p['m']['id'] . '" data-faellig="' . pe_h(implode(',', $faelligFuer)) . '"' . (in_array($p['m']['id'], $faellig, true) ? ' checked' : '') . '> ' . self::avatar($p['m']) . ' ' . pe_h($p['m']['name']) . '</label>';
        }
        return $o . '</div><p class="actions"><button class="primary mit-icon">' . self::ico('plus') . 'Für die gewählten Personen eintragen</button></p></form></section>';
    }

    /** Druckseite: Fortbildungen und Nachweise im Team (Berufsgenossenschaft, KV). */
    public static function fortbildungenDruck(string $praxis): string {
        $heute = self::heute();
        $mx = Nachweise::matrix($heute);
        $o = self::druckKopf('Fortbildungen und Nachweise – Stand ' . Personal::d($heute), $praxis, 'Fortbildungen und Nachweise im Team', '<p>Stand ' . Personal::d($heute) . ' · je Person der jüngste Eintrag jeder Art</p>')
            . '<div class="nw-rollen"><table class="nw-tage nw-matrix"><thead><tr><th>Name</th>';
        foreach ($mx['arten'] as $a) $o .= '<th>' . pe_h($a['name']) . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($mx['personen'] as $p) {
            $o .= '<tr><td>' . pe_h($p['m']['name']) . ($p['m']['beruf'] !== '' ? '<br><span class="nw-klein">' . pe_h((string)$p['m']['beruf']) . '</span>' : '') . '</td>';
            foreach ($mx['arten'] as $a) {
                $z = $p['stand'][$a['id']];
                $o .= '<td class="' . ($z['stufe'] === 'err' ? 'rot' : '') . '">' . ($z['stufe'] === '' ? '–' : pe_h($z['text'])) . ($z['datum'] !== '' && $z['bis'] !== '' ? '<br><span class="nw-klein">zuletzt ' . Personal::d($z['datum']) . '</span>' : '') . '</td>';
            }
            $o .= '</tr>';
        }
        return $o . '</tbody></table></div><p class="nw-klein">Erzeugt mit Praxisherz, Modul Personal. Stand aller Einträge am ' . Personal::d($heute) . '.</p></body></html>';
    }

    /** Druckseite: alle Einträge einer Person in einem Kalenderjahr mit Stundensumme (Kammer, NäPA, Arbeitgeber). */
    public static function fortbildungsnachweis(array $m, int $jahr, string $praxis): string {
        $liste = Nachweise::imJahr((int)$m['id'], $jahr);
        $stunden = 0.0;
        $o = self::druckKopf('Fortbildungsnachweis ' . $jahr . ' – ' . $m['name'], $praxis, 'Fortbildungsnachweis ' . $jahr, '<p><strong>' . pe_h($m['name']) . '</strong>' . ($m['beruf'] !== '' ? ' · ' . pe_h((string)$m['beruf']) : '') . ($m['personalnr'] !== '' ? ' · Personalnummer ' . pe_h((string)$m['personalnr']) : '') . '</p>')
            . '<div class="nw-rollen"><table class="nw-tage"><thead><tr><th>Datum</th><th>Fortbildung / Nachweis</th><th>Bereich</th><th>Anbieter</th><th class="z">Stunden</th></tr></thead><tbody>';
        foreach ($liste as $n) {
            if ($n['bereich'] === 'fortbildung') $stunden += (float)$n['stunden'];
            $o .= '<tr><td>' . Personal::d((string)$n['datum']) . '</td><td>' . pe_h((string)$n['art_name']) . ((string)$n['notiz'] !== '' ? '<br><span class="nw-klein">' . pe_h((string)$n['notiz']) . '</span>' : '') . '</td><td>' . Nachweise::BEREICHE[$n['bereich']] . '</td><td>' . pe_h((string)$n['anbieter']) . '</td>'
                . '<td class="z">' . ((float)$n['stunden'] > 0 ? Personal::komma((float)$n['stunden']) : '') . '</td></tr>';
        }
        if (!$liste) $o .= '<tr><td colspan="5">Keine Einträge in diesem Jahr.</td></tr>';
        $soll = Nachweise::soll();
        $o .= '</tbody><tfoot><tr><td colspan="4">Fortbildungsstunden ' . $jahr . ' (Bereich Fortbildung)' . ($soll > 0 ? ', Soll ' . Personal::komma($soll, 1) . ' Std.' : '') . '</td><td class="z">' . Personal::komma($stunden, 1) . '</td></tr></tfoot></table>'
            . '<div class="nw-unterschrift"><p>Datum, Unterschrift ' . pe_h($m['name']) . '</p><p>Datum, Unterschrift Praxisleitung</p></div>'
            . '<p class="nw-klein">Erzeugt mit Praxisherz, Modul Personal. Zertifikate liegen in der Personalakte unter „Dokumente“.</p></body></html>';
        return $o;
    }

    /** Anfang einer Druckseite ohne Rahmen (wie der Arbeitszeitnachweis). */
    public static function druckKopf(string $titel, string $praxis, string $h1, string $unter): string {
        $v = static fn(string $f): string => '?v=' . substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $f), 0, 8);
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . pe_h($titel) . '</title>'
            . '<link rel="stylesheet" href="' . pe_h(pe_basis()) . '/assets/nachweis.css' . $v('nachweis.css') . '"><script src="' . pe_h(pe_basis()) . '/assets/nachweis.js' . $v('nachweis.js') . '" defer></script></head><body>'
            . '<p class="nw-leiste"><button type="button" data-nw-drucken>Drucken oder als PDF speichern</button></p><header><p class="nw-praxis">' . pe_h($praxis) . '</p><h1>' . pe_h($h1) . '</h1>' . $unter . '</header>';
    }

    // ---- Reiter Zeugnis: Arbeitszeugnis aus Klickvorlagen --------------------------------------------------------------------

    private static function reiterZeugnis(array $m, array $get): string {
        $hier = self::u('/team', ['id' => $m['id'], 'reiter' => 'zeugnis']);
        $d = Zeugnis::laden((int)$m['id']);
        $neu = $d === null;
        $d ??= Zeugnis::vorgabe($m, self::heute());
        $o = '<p class="pe-hin">Arbeitszeugnis, Zwischenzeugnis oder Ausbildungszeugnis aus Klickvorlagen: Je Abschnitt wählen Sie „sehr gut“, „gut“ oder „befriedigend“; die übliche Zeugnissprache entsteht daraus. '
            . 'Der Text lässt sich frei ändern. Die Formulierungen sind Vorschläge und nicht rechtlich geprüft; ein Zeugnis muss wohlwollend und wahr sein.</p>'
            . ($neu ? '' : '<p class="pe-hin">Entwurf gespeichert am ' . date('d.m.Y H:i', (int)$d['zeit']) . ' von ' . pe_h((string)$d['name']) . '. '
                . '<a class="button secondary small mit-icon" href="' . pe_h(self::u('/zeugnis', ['ma' => $m['id']])) . '" target="_blank" rel="noopener">' . self::ico('drucken') . 'Druckansicht</a></p>');
        $o .= self::form('zeugnis-speichern', ['ma' => $m['id']], 'pe-form pe-zeugnis', $hier) . '<div class="pe-felder">' . self::wahl('Art', 'art', Zeugnis::ARTEN, $d['art']) . self::wahl('Anrede im Text', 'anrede', Zeugnis::ANREDEN, $d['anrede'])
            . self::feld('Tätigkeit (z. B. Medizinische Fachangestellte)', 'taetigkeit', $d['taetigkeit'], 'text', ' maxlength="100"') . self::feld('Beschäftigt von', 'von', $d['von'], 'date') . self::feld('bis', 'bis', $d['bis'], 'date')
            . self::wahl('Grund des Ausscheidens', 'grund', Zeugnis::GRUENDE, $d['grund']) . '</div>'
            . '<label class="pe-voll">Aufgaben<textarea name="aufgaben" rows="7" maxlength="3000">' . pe_h($d['aufgaben']) . '</textarea></label>';
        foreach (Zeugnis::ABSCHNITTE as $k => $titel) {
            $o .= '<fieldset class="pe-stufen-wahl"><legend>' . pe_h($titel) . '</legend>';
            foreach (Zeugnis::STUFEN as $n => $name) $o .= '<label class="pe-stufe' . ($d['stufen'][$k] === $n ? ' on' : '') . '"><input type="radio" name="stufe_' . $k . '" value="' . $n . '"' . ($d['stufen'][$k] === $n ? ' checked' : '') . '> ' . pe_h($name) . '</label>';
            $o .= '</fieldset>';
        }
        $o .= '<label class="pe-voll">Besondere Stärken (freiwillig, ein Absatz)<textarea name="staerken" rows="3" maxlength="1500" placeholder="Besonders hervorzuheben ist …">' . pe_h($d['staerken']) . '</textarea></label>'
            . '<label class="check"><input type="checkbox" name="fortbildungen" value="1"' . ($d['fortbildungen'] ? ' checked' : '') . '> Fortbildungen aus der Akte im Zeitraum nennen</label>'
            . '<p class="pe-knoepfe"><button type="button" class="secondary mit-icon" data-pe-zeugnis-neu>' . self::ico('bearbeiten') . 'Text aus den Vorlagen erzeugen</button><small class="muted">Füllt das Textfeld unten neu; eigene Änderungen dort gehen dabei verloren.</small></p>'
            . '<label class="pe-voll">Zeugnistext ' . self::hilfe('Leer lassen: Praxisherz baut den Text beim Drucken aus Ihren Angaben. Steht hier Text, wird genau dieser gedruckt. Absätze durch Leerzeilen trennen; Zeilen mit „- “ werden Aufzählungen.') . '<textarea name="text" rows="18" maxlength="' . Zeugnis::MAX_TEXT . '" data-pe-zeugnis-text placeholder="Leer = Text aus den Vorlagen">' . pe_h($d['text']) . '</textarea></label>'
            . '<div class="pe-felder">' . self::feld('Ort', 'ort', $d['ort'], 'text', ' maxlength="80"') . self::feld('Datum', 'datum', $d['datum'], 'date') . self::feld('Unterschrift (Name, Funktion)', 'unterschrift', $d['unterschrift'], 'text', ' maxlength="120" placeholder="Dr. med. Erika Beispiel, Praxisinhaberin"') . '</div>'
            . '<p class="actions"><button class="primary mit-icon">' . self::ico('haken') . 'Entwurf speichern</button> <button class="secondary mit-icon" name="drucken" value="1">' . self::ico('drucken') . 'Speichern und drucken</button></p></form>'
            . ($neu ? '' : '<p class="pe-knoepfe">' . self::form('zeugnis-loeschen', ['ma' => $m['id']], 'inline', $hier) . self::muell('Entwurf löschen', 'Entwurf löschen?') . '</form><small class="muted">Entwurf löschen</small></p>')
            . '<p class="pe-hin">Das gedruckte Zeugnis als PDF unter „Dokumente“ ablegen (Art „Zeugnisse und Abschlüsse“), dann ist es in der Akte abgelegt.</p>';
        return $o;
    }

    // ---- Einstellungen ---------------------------------------------------------------------------------------------------

    public static function einstellungen(string $meldung, array $get): string {
        $o = '<div class="pe">' . self::kopfzeile('/einstellungen') . $meldung . '<div data-einst>';
        $hier = self::u('/einstellungen');
        $betrag = static fn(int $c): string => number_format($c / 100, 2, ',', '.');
        // Links das Thema, rechts seine Teile; jeder Teil hängt weiter an seinem eigenen Recht.
        $zeit = (self::$r['zeiten'] ? ZeitAnsicht::einstellungen($hier, $get) : '') . (self::$r['urlaub'] ? UrlaubAnsicht::stundenkonto() : '');
        if ($zeit !== '') $o .= '<section class="einst-thema" id="g-arbeitszeit" data-titel="Arbeitszeit" data-symbol="uhr">' . $zeit . '</section>';
        if (self::$r['urlaub']) $o .= '<section class="einst-thema" id="g-urlaub" data-titel="Urlaub" data-symbol="reise">' . UrlaubAnsicht::einstellungen() . '</section>';
        $plan = DienstAnsicht::einstellungen(self::$r['urlaub'] ? UrlaubAnsicht::mindestbesetzung() : '');
        if ($plan !== '') $o .= '<section class="einst-thema" id="g-dienstplan" data-titel="Dienstplan" data-symbol="kalender">' . $plan . '</section>';
        if (self::$r['gehalt']) {
            $o .= '<section class="einst-thema" id="g-gehalt" data-titel="Gehalt" data-symbol="euro">' . self::rechnerTeil($hier);
            $alle = Tarif::fassungen();
            $fid = (int)($get['fassung'] ?? 0);
            $f = Tarif::gueltig(self::heute());
            foreach ($alle as $x) if ($x['id'] === $fid) $f = $x;
            $fb = (string)$f['bereich'];
            $gilt = Tarif::gueltig(self::heute());
            $spanne = static fn(array $x): string => 'ab ' . Personal::d($x['ab']) . ($x['bis'] !== '' ? ' bis ' . Personal::d($x['bis']) : '');
            $o .= '<details class="fold" id="tarif" data-symbol="euro" open><summary><strong>Tarif</strong> ' . self::tag('MFA: Fassung ab ' . Personal::d($gilt['ab']), !empty($gilt['abgelaufen']) ? 'warn' : 'ok') . '</summary>'
                . '<p>Je Tarif (MFA, Ärztinnen und Ärzte) gibt es Tabellen mit Gültigkeit von – bis. Die Beträge gelten für Vollzeit; Teilzeit rechnet Praxisherz anteilig. '
                . 'Bitte jede Tabelle mit dem Vertragstext vergleichen. ' . self::hilfe('Nach einer Tariferhöhung: unter „Neue Tabelle aus dem Tarifvertrag übernehmen“ die Tabelle einfügen oder in der Fassung die Beträge ändern und bei „Gültig ab“ das neue Datum eintragen. Es entsteht eine neue Fassung; die alte bleibt für Rückblicke erhalten. '
                    . 'Gleiches Datum ersetzt die Fassung. Ist „Gültig bis“ überschritten und keine neuere Tabelle hinterlegt, rechnet Praxisherz mit der letzten weiter und weist darauf hin.') . '</p>';
            // Übersicht aller Fassungen je Bereich
            $o .= '<div class="pe-breit"><table class="pe-tarif-liste"><tr><th>Für wen</th><th>Name</th><th>Gültig</th><th>Stand</th><th><span class="pe-unsichtbar">Aktionen</span></th></tr>';
            foreach (Tarif::BEREICHE as $b => $bn) {
                $liste = Tarif::fassungen($b);
                if (!$liste) { $o .= '<tr><td>' . pe_h($bn) . '</td><td colspan="4" class="muted">noch keine Tabelle – unten übernehmen</td></tr>'; continue; }
                $jetzt = Tarif::gueltig(self::heute(), $b);
                foreach ($liste as $x) {
                    $ist = $x['id'] === $jetzt['id'];
                    $o .= '<tr' . ($x['id'] === $f['id'] ? ' class="pe-gewaehlt"' : '') . '><td>' . pe_h($bn) . '</td><td>' . pe_h((string)$x['name']) . '</td><td>' . pe_h($spanne($x)) . '</td><td>'
                        . ($ist ? (!empty($jetzt['abgelaufen']) ? self::tag('abgelaufen – gilt weiter, bitte neue Tabelle übernehmen', 'warn') : self::tag('gilt heute', 'ok')) : ($x['ab'] > self::heute() ? self::tag('künftig', 'opt') : self::tag('früher', 'opt'))) . '</td>'
                        . '<td class="pe-rechts"><a class="ib" href="' . pe_h(self::u('/einstellungen', ['fassung' => $x['id']])) . '#tarif-fassung" title="Ansehen und ändern" aria-label="Fassung ' . pe_h($spanne($x)) . ' ansehen und ändern">' . self::ico('bearbeiten') . '</a></td></tr>';
                }
            }
            $o .= '</table></div>';
            // Import: Tabelle aus dem Tarifvertrag einfügen → Vorschau → übernehmen
            $imp = Tarif::importOffen();
            if ($imp) {
                $d = $imp['daten'];
                $o .= '<div class="pe-import" id="tarif-import"><h4>Vorschau: ' . pe_h(Tarif::BEREICHE[$imp['bereich']] . ', gültig ' . $spanne($imp)) . '</h4><p class="notice">Noch nicht gespeichert. Bitte jeden Betrag mit dem Tarifvertrag vergleichen.</p><div class="pe-breit"><table class="pe-tarif"><tr><th>Gruppe</th>';
                $breit = max(array_map('count', $d['tabelle']));
                for ($i = 0; $i < $breit; $i++) $o .= '<th>Stufe ' . ($i + 1) . '</th>';
                $o .= '</tr>';
                foreach ($d['tabelle'] as $g => $zeile) {
                    $tg = Tarif::fuerGruppe($d, (int)$g);
                    $o .= '<tr><th>' . pe_h(Tarif::gruppeText($d, (int)$g, true)) . '</th>';
                    for ($i = 0; $i < $breit; $i++) $o .= '<td>' . (isset($zeile[$i]) ? $betrag((int)$zeile[$i]) . '<br><small>' . pe_h(str_replace(' Berufsjahr', ' Jahr', Tarif::stufeText($tg, $i))) . '</small>' : '–') . '</td>';
                    $o .= '</tr>';
                }
                $o .= '</table></div><p class="pe-hin">Wochenstunden, Sonderzahlung, Urlaub' . ($imp['bereich'] === 'mfa' ? ' und Ausbildungsvergütung' : '') . ' übernimmt Praxisherz aus der bisherigen Fassung; Sie ändern sie danach in der Fassung.</p><div class="pe-zeile">'
                    . self::form('tarif-import-ok', [], 'inline', $hier . '#tarif') . '<button class="button primary mit-icon" type="submit">' . self::ico('ok') . 'Tabelle übernehmen</button></form>'
                    . self::form('tarif-import-weg', [], 'inline', $hier . '#tarif') . '<button class="secondary" type="submit">Verwerfen</button></form></div></div>';
            }
            $o .= '<details class="how pe-import-auf"' . (isset($get['import']) ? ' open' : '') . '><summary>Neue Tabelle aus dem Tarifvertrag übernehmen</summary>'
                . self::form('tarif-import', [], 'pe-form', $hier . '#tarif-import') . '<div class="pe-felder">'
                . self::wahl('Für wen gilt die Tabelle?', 'bereich', Tarif::BEREICHE, $fb) . self::feld('Gültig ab', 'ab', '', 'date', ' required') . self::feld('Gültig bis (freiwillig)', 'bis', '', 'date') . '</div>'
                . '<label class="pe-voll">Tabelle aus dem Tarifvertrag (im PDF markieren, kopieren, hier einfügen)<textarea name="text" rows="8" required maxlength="20000" placeholder="Nur die Zeilen der Gehaltstabelle, zum Beispiel:&#10;2.939,59  2.992,56  3.045,53 …"></textarea></label>'
                . '<p class="muted">Praxisherz liest je Zeile die Beträge (Form 2.939,59). MFA: 6 Tätigkeitsgruppen mit 9 Stufen – als Zeilen je Gruppe oder, wie im Gehaltstarifvertrag, als Zeilen je Berufsjahr-Stufe mit 6 Spalten. '
                . 'TV-Ärzte/VKA: 4 Zeilen (Entgeltgruppen I bis IV) mit 6, 6, 3 und 2 Beträgen. Danach sehen Sie eine Vorschau; gespeichert wird erst mit „Tabelle übernehmen“.</p>'
                . '<p class="actions"><button class="primary">Vorschau zeigen</button></p></form></details>';
            // Eine Fassung ansehen und ändern
            $je = isset($f['stufen_je']);
            $kurz = (string)($f['kurz'] ?? 'TG');
            $o .= '<h4 id="tarif-fassung">' . pe_h(Tarif::BEREICHE[$fb] . ' – Fassung ' . $spanne($f)) . '</h4>'
                . self::form('tarif-speichern', ['bereich' => $fb], 'pe-form', $hier . '#tarif') . '<div class="pe-felder">' . self::feld('Name', 'name', (string)$f['name'], 'text', ' required maxlength="60"') . self::feld('Gültig ab', 'ab', $f['ab'], 'date', ' required')
                . self::feld('Gültig bis (freiwillig)', 'bis', (string)$f['bis'], 'date')
                . self::feld('Wochenstunden Vollzeit', 'wochenstunden', Personal::komma((float)$f['wochenstunden']), 'text', ' required maxlength="5"')
                . self::feld('Stunden je Monat bei Vollzeit ' . self::hilfe('Teiler für den Stundenlohn: Im Tarifvertrag MFA ist eine Stunde 1/167 des Monatsgehalts; bei 40 Wochenstunden sind es rund 174 Stunden im Monat.'), 'teiler', (string)(int)$f['teiler'], 'number', ' required min="80" max="220"')
                . ($je ? '' : self::feld('Stufen: erstes Berufsjahr je Stufe', 'stufen', implode(', ', $f['stufen']), 'text', ' required maxlength="80"')) . '</div>'
                . '<div class="pe-breit"><table class="pe-tarif"><tr><th>Gruppe</th>';
            $breit = max(array_map('count', $f['tabelle']));
            for ($i = 0; $i < $breit; $i++) $o .= '<th>' . ($je ? 'Stufe ' . ($i + 1) : pe_h(str_replace(' Berufsjahr', '', Tarif::stufeText($f, $i)))) . '</th>';
            $o .= '</tr>';
            for ($g = 1; $g <= Tarif::gruppen($f); $g++) {
                $tg = Tarif::fuerGruppe($f, $g);
                $o .= '<tr><th>' . pe_h(Tarif::gruppeText($f, $g)) . ($je ? '<br><small>' . pe_h((string)($f['gruppen_namen'][(string)$g] ?? '')) . '</small>' : '') . '</th>';
                for ($i = 0; $i < $breit; $i++) $o .= isset($tg['stufen'][$i]) ? '<td><input type="text" name="t[' . $g . '][' . $i . ']" value="' . $betrag((int)($f['tabelle'][(string)$g][$i] ?? 0)) . '" inputmode="decimal" maxlength="10" aria-label="' . pe_h($kurz . ' ' . Tarif::ROEMISCH[$g] . ', Stufe ' . ($i + 1)) . '" data-pe-betrag>'
                    . ($je ? '<small>' . pe_h(str_replace(' Berufsjahr', ' Jahr', Tarif::stufeText($tg, $i))) . '</small>' : '') . '</td>' : '<td>–</td>';
                $o .= '</tr>';
            }
            $o .= '</table></div><p class="pe-zeile"><label>Alle Beträge der Tabelle um <input type="text" inputmode="decimal" maxlength="5" data-pe-prozent placeholder="z. B. 1"> % erhöhen</label>'
                . '<button type="button" class="secondary" data-pe-erhoehen>Umrechnen</button> <small class="muted">Danach mit der amtlichen Tabelle vergleichen (Rundung).</small></p>';
            if (!$je) {
                $o .= '<h4>Ausbildungsvergütung im Monat in €</h4><div class="pe-felder">';
                foreach ([0, 1, 2] as $j) $o .= self::feld(($j + 1) . '. Ausbildungsjahr', 'azubi[' . $j . ']', $betrag((int)$f['azubi'][$j]), 'text', ' inputmode="decimal" maxlength="10"');
                $o .= '</div>';
            } else $o .= '<p class="pe-hin">Die Stufen richten sich nach den Jahren der Tätigkeit in der Entgeltgruppe; maßgeblich ist in der Akte der „Beginn der Berufsjahre“ (bei Fachärztinnen und Fachärzten: Beginn der fachärztlichen Tätigkeit).</p>';
            $o .= '<h4>Sonderzahlung und Urlaub</h4><div class="pe-felder">'
                . self::feld('Sonderzahlung im ersten Jahr in % eines Monatsgehalts', 'sonder_erstes', (string)(int)$f['sonder']['erstes'], 'number', ' min="0" max="200" required')
                . self::feld('Sonderzahlung ab dem zweiten Jahr in %', 'sonder_danach', (string)(int)$f['sonder']['danach'], 'number', ' min="0" max="200" required')
                . self::feld('Wartezeit in vollen Monaten am 1. Dezember', 'sonder_monate', (string)(int)$f['sonder']['monate'], 'number', ' min="0" max="12" required')
                . self::feld('Urlaubstage (5-Tage-Woche)', 'urlaub', (string)(int)$f['urlaub'], 'number', ' min="20" max="45" required') . self::feld('Urlaubstage ab 55 Jahren', 'urlaub55', (string)(int)$f['urlaub55'], 'number', ' min="20" max="45" required')
                . '</div><p class="actions"><button class="primary">Tarif speichern</button></p></form>';
            $o .= self::form('tarif-loeschen', ['id' => $f['id']], 'inline', $hier . '#tarif') . '<p class="pe-knoepfe">Fassung ' . pe_h($spanne($f)) . ' löschen ' . self::muell('Fassung löschen', 'Fassung löschen?') . '</p></form>';
            $o .= '</details></section>';
        }
        if (self::$r['fortbildungen']) {
            $o .= '<details class="fold" id="arten" data-symbol="dokument"><summary><strong>Fortbildungen</strong></summary><p>Arten von Fortbildungen und Nachweisen mit ihrem Intervall. „Für alle Pflicht“ heißt: fehlt der Eintrag bei einer Person, erscheint das unter Fristen. '
                . 'Die Intervalle sind Vorschläge; maßgeblich sind Ihre Verträge und die Vorgaben Ihrer KV und Berufsgenossenschaft.</p>';
            $aid = (int)($get['art'] ?? 0);
            $o .= '<div class="pe-breit"><table><tr><th>Name</th><th>Bereich</th><th>Auffrischung</th><th>Für alle</th><th>Ein/Aus</th><th><span class="pe-unsichtbar">Aktionen</span></th></tr>';
            $aendern = null;
            foreach (Nachweise::arten(true) as $a) {
                if ($a['id'] === $aid) $aendern = $a;
                $o .= '<tr' . ((int)$a['aktiv'] === 0 ? ' class="pe-aus"' : '') . '><td><strong>' . pe_h($a['name']) . '</strong>' . ($a['hinweis'] !== '' ? '<br><small>' . pe_h($a['hinweis']) . '</small>' : '') . '</td>'
                    . '<td>' . Nachweise::BEREICHE[$a['bereich']] . '</td><td>' . ($a['monate'] > 0 ? 'alle ' . $a['monate'] . ' Monate' : 'einmalig') . '</td><td>' . ($a['alle'] ? 'ja' : '–') . '</td><td>' . self::schalter('art-aktiv', (int)$a['id'], (int)$a['aktiv'] === 1, (string)$a['name'], $hier . '#arten') . '</td><td class="pe-rechts"><span class="pe-knoepfe">'
                    . '<a class="ib" href="' . pe_h(self::u('/einstellungen', ['art' => $a['id']])) . '#art-form" title="Ändern" aria-label="„' . pe_h($a['name']) . '“ ändern">' . self::ico('bearbeiten') . '</a>'
                    . self::form('art-loeschen', ['id' => $a['id']], 'inline', $hier . '#arten') . self::muell('„' . $a['name'] . '“ löschen', 'Art löschen?') . '</form></span></td></tr>';
            }
            $w = static fn(string $k, string $vorgabe = ''): string => $aendern ? (string)$aendern[$k] : $vorgabe;
            $o .= '</table></div><h4 id="art-form">' . ($aendern ? '„' . pe_h($aendern['name']) . '“ ändern' : 'Neue Art') . '</h4>' . self::form('art-speichern', ['id' => $aendern['id'] ?? 0], 'pe-form', $hier . '#arten') . '<div class="pe-felder">'
                . self::feld('Name', 'name', $w('name'), 'text', ' required maxlength="80"') . self::wahl('Bereich', 'bereich', Nachweise::BEREICHE, $w('bereich', 'fortbildung'))
                . self::feld('Auffrischung alle … Monate (0 = einmalig)', 'monate', $w('monate', '0'), 'number', ' min="0" max="240" required') . self::feld('Hinweis', 'hinweis', $w('hinweis'), 'text', ' maxlength="200"') . '</div>'
                . '<label class="check"><input type="checkbox" name="alle" value="1"' . ($w('alle') === '1' ? ' checked' : '') . '> Für alle Pflicht</label>'
                . '<label class="check"><input type="hidden" name="aktiv" value="0"><input type="checkbox" name="aktiv" value="1"' . ($w('aktiv', '1') === '1' ? ' checked' : '') . '> Eingeschaltet</label>'
                . '<p class="actions"><button class="primary">Speichern</button>' . ($aendern ? ' <a class="button secondary" href="' . pe_h($hier) . '#arten">Abbrechen</a>' : '') . '</p></form>'
                . '<h4 id="fortbildung-soll">Fortbildungsstunden je Jahr ' . self::hilfe('Wie viele Fortbildungsstunden jede Person im Kalenderjahr erreichen soll (nur Einträge aus dem Bereich Fortbildung zählen). Die Akte und „Mein Bereich“ zeigen dann „Ist von Soll“. 0 = kein Soll.') . '</h4>'
                . self::form('fortbildung-soll', [], 'pe-form', $hier . '#arten') . '<div class="pe-felder">' . self::feld('Soll in Stunden (0 = aus)', 'soll', Nachweise::einstellung('fortbildung_soll'), 'text', ' inputmode="decimal" maxlength="7" required') . '</div>'
                . '<p class="actions"><button class="primary">Speichern</button></p></form></details>';
        }
        if (self::$r['akte']) {
            $o .= '<details class="fold" id="checklisten" data-symbol="checkliste"><summary><strong>Checklisten</strong> ' . self::tag(count(Checklisten::punkte('einarbeitung')) . ' + ' . count(Checklisten::punkte('austritt')) . ' Punkte', 'opt') . '</summary>'
                . '<p>Punkte für Einarbeitung (Onboarding) und Austritt. „Tage“ ist der Abstand zum Eintritt bzw. Austritt (negativ = davor). In der Akte legt „Einarbeitungsplan anlegen“ bzw. „Austritts-Checkliste anlegen“ daraus Fristen an; '
                . 'Punkte mit „selbst“ darf die Person in „Mein Bereich“ selbst abhaken. ' . self::hilfe('Die mitgelieferten Punkte sind Vorschläge für eine Arztpraxis. Änderungen hier wirken auf künftig angelegte Listen; schon angelegte Fristen bleiben, wie sie sind („Fehlende Punkte nachtragen“ ergänzt neue Punkte).') . '</p>';
            $cid = (int)($get['punkt'] ?? 0);
            foreach (Checklisten::LISTEN as $liste => $name) {
                $o .= '<h4>' . pe_h($name) . '</h4><div class="pe-breit"><table><tr><th>Tage</th><th>Punkt</th><th>Wer</th><th><span class="pe-unsichtbar">Aktionen</span></th></tr>';
                $aendern = null;
                foreach (Checklisten::punkte($liste) as $p) {
                    if ($p['id'] === $cid) $aendern = $p;
                    $o .= '<tr><td class="pe-zahl">' . ($p['tage'] > 0 ? '+' : '') . $p['tage'] . '</td><td>' . pe_h($p['titel']) . '</td><td>' . ($p['selbst'] ? 'selbst' : 'Leitung') . '</td><td class="pe-rechts"><span class="pe-knoepfe">'
                        . '<a class="ib" href="' . pe_h(self::u('/einstellungen', ['punkt' => $p['id']])) . '#checkpunkt-form" title="Ändern" aria-label="„' . pe_h($p['titel']) . '“ ändern">' . self::ico('bearbeiten') . '</a>'
                        . self::form('checkpunkt-loeschen', ['id' => $p['id']], 'inline', $hier . '#checklisten') . self::muell('Punkt löschen', 'Punkt löschen?') . '</form></span></td></tr>';
                }
                $o .= '</table></div>';
                if ($aendern) {
                    $o .= '<h4 id="checkpunkt-form">Punkt ändern</h4>' . self::form('checkpunkt-speichern', ['id' => $aendern['id'], 'liste' => $liste], 'pe-form pe-zeile', $hier . '#checklisten') . self::feld('Punkt', 'titel', $aendern['titel'], 'text', ' required maxlength="160"')
                        . self::feld('Tage zum Stichtag', 'tage', (string)$aendern['tage'], 'number', ' min="-365" max="365" required') . '<label class="check"><input type="checkbox" name="selbst" value="1"' . ($aendern['selbst'] ? ' checked' : '') . '> Person hakt selbst ab</label>'
                        . '<button class="primary">Speichern</button> <a class="button secondary" href="' . pe_h($hier) . '#checklisten">Abbrechen</a></form>';
                }
            }
            $o .= '<h4' . ($cid > 0 ? '' : ' id="checkpunkt-form"') . '>Neuer Punkt</h4>' . self::form('checkpunkt-speichern', ['id' => 0], 'pe-form pe-zeile', $hier . '#checklisten') . self::wahl('Liste', 'liste', Checklisten::LISTEN, 'einarbeitung') . self::feld('Punkt', 'titel', '', 'text', ' required maxlength="160"')
                . self::feld('Tage zum Stichtag', 'tage', '0', 'number', ' min="-365" max="365" required') . '<label class="check"><input type="checkbox" name="selbst" value="1"> Person hakt selbst ab</label><button class="secondary">Punkt hinzufügen</button></form></details>';
            $m = self::$melden;
            $zustand = !Fristen::mailAdressen() ? self::tag('keine E-Mail', 'opt') : (!self::$mailBereit ? self::tag('E-Mail nicht eingerichtet', 'warn') : ($m && $m['stand'] === 'fehler' ? self::tag('Versand gescheitert', 'err') : self::tag('E-Mail an', 'ok')));
            $o .= '<details class="fold" id="erinnerungen" data-symbol="glocke"><summary><strong>Erinnerungen</strong> ' . $zustand . '</summary>'
                . (!self::$mailBereit && Fristen::mailAdressen() ? '<p class="notice warn">E-Mail ist in der Basis noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail). Bis dahin erscheinen Fristen nur in Praxisherz.</p>' : '')
                . ($m && $m['stand'] === 'fehler' ? '<p class="error" role="alert">Die letzte Erinnerung ging nicht raus: ' . pe_h(mb_substr((string)$m['meldung'], 0, 200)) . '</p>' : '')
                . self::form('erinnerung-speichern', [], 'pe-form', $hier . '#erinnerungen') . '<div class="pe-felder">'
                . self::feld('Vorschau unter „Fristen“ in Tagen', 'vorschau_tage', Fristen::einstellung('vorschau_tage'), 'number', ' min="14" max="730" required')
                . self::feld('Mitarbeitergespräch spätestens alle … Monate (0 = nicht erinnern)', 'gespraech_monate', Fristen::einstellung('gespraech_monate'), 'number', ' min="0" max="60" required')
                . self::feld('E-Mail an (mehrere mit Komma) ' . self::hilfe('Einmal am Tag schickt Praxisherz neue Fristen an diese Adressen: Name, Datum und Art der Frist, nie Gehalt oder Gesprächsinhalte. Jede Frist wird nur einmal gemeldet. Leer = keine E-Mail.'),
                    'mail_an', Fristen::einstellung('mail_an'), 'text', ' maxlength="400"')
                . self::feld('E-Mail so viele Tage vorher', 'mail_tage', Fristen::einstellung('mail_tage'), 'number', ' min="1" max="365" required') . '</div>'
                . '<label class="check"><input type="checkbox" name="geburtstage" value="1"' . (Fristen::einstellung('geburtstage') === '1' ? ' checked' : '') . '> Geburtstage zwei Wochen vorher unter „Fristen“ zeigen</label>'
                . '<p class="actions"><button class="primary">Speichern</button></p></form></details>';
        }
        if (self::$r['verbandbuch']) $o .= '<section class="einst-thema" id="g-verbandbuch" data-titel="Verbandbuch" data-symbol="pflaster">' . VerbandbuchAnsicht::einstellungen($hier, $get) . '</section>';
        if (self::$r['zeiten']) $o .= ZeitAnsicht::aufbewahrung($hier);
        return $o . '</div></div>';
    }

    /** Einstellungen → Gehalt: Werte für den Gehaltsrechner (steht über der langen Tariftabelle). */
    private static function rechnerTeil(string $hier): string {
        return '<details class="fold" id="rechner" data-symbol="tabelle"><summary><strong>Rechner</strong></summary>' . self::OHNE_GEWAEHR . self::form('rechner-speichern', [], 'pe-form', $hier . '#rechner') . '<div class="pe-felder">'
                . self::feld('Feiertage auf Werktagen im Jahr ' . self::hilfe('Für „je anwesender Stunde“. Sind unter Praxis → Öffnungszeiten Feiertage gewählt, zählt der Rechner die Feiertage des Jahres von dort (' . (($n = Urlaub::feiertageWerktags((int)substr(Urlaub::heute(), 0, 4))) === null ? 'noch nicht übernommen' : 'dieses Jahr ' . $n) . '); diese Zahl gilt nur, solange von dort nichts kommt.'), 'feiertage', Tarif::einstellung('feiertage'), 'number', ' min="0" max="20" required')
                . self::feld('Arbeitgeberanteile pauschal in % ' . self::hilfe('Sozialversicherung, Umlagen und Berufsgenossenschaft zusammen, grob 21 bis 24 %. Den genauen Satz nennt Ihr Lohnbüro.'), 'ag_prozent', Tarif::einstellung('ag_prozent'), 'text', ' maxlength="5" required')
                . self::feld('Arbeitgeberanteile beim Minijob in %', 'ag_minijob', Tarif::einstellung('ag_minijob'), 'text', ' maxlength="5" required') . '</div><p class="actions"><button class="primary">Speichern</button></p></form></details>';
    }

    // ---- Hinweise für die Startseite der Basis und Einrichtungs-Überblick ----------------------------------------------------

    public static function hinweise(): array {
        $ich = Personal::zumLogin(self::$login, self::heute());
        $out = array_merge(ZeitAnsicht::hinweise($ich), UrlaubAnsicht::hinweise($ich), AntragAnsicht::hinweise($ich), DienstAnsicht::hinweise($ich), VerbandbuchAnsicht::hinweise());
        if (self::$r['leitung']) {
            $f = array_values(array_filter(Fristen::alle(self::fristRechte(), self::heute()), fn($x) => $x['art'] !== 'fehlt'));
            $rot = count(array_filter($f, fn($x) => $x['stufe'] === 'err'));
            $gelb = count(array_filter($f, fn($x) => $x['stufe'] === 'warn'));
            if ($rot + $gelb > 0) $out[] = ['titel' => $rot > 0 ? ($rot === 1 ? '1 Frist im Team überfällig' : $rot . ' Fristen im Team überfällig') : ($gelb === 1 ? '1 Frist im Team in den nächsten 30 Tagen' : $gelb . ' Fristen im Team in den nächsten 30 Tagen'),
                // Die Startseite ist am Empfang einsehbar: Name und Art der Frist erst im Modul.
                'text' => 'Unter Personal → Team → Fristen ansehen.', 'marke' => $rot > 0 ? 'überfällig' : 'bald', 'stufe' => $rot > 0 ? 'err' : 'warn', 'zahl' => $rot + $gelb, 'link' => self::u('/team', ['ansicht' => 'fristen'])];
            if (self::$r['fortbildungen'] && ($n = count(Nachweise::meldungen())) > 0) {
                $out[] = ['titel' => $n === 1 ? 'Eine gemeldete Fortbildung wartet auf Bestätigung' : $n . ' gemeldete Fortbildungen warten auf Bestätigung', 'text' => 'Unter Team → Fortbildungen bestätigen oder ablehnen.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n, 'link' => self::u('/team', ['ansicht' => 'fortbildungen'])];
            }
            if (self::$r['bewerbungen'] && ($n = Bewerbungen::neue()) > 0) {
                $out[] = ['titel' => $n === 1 ? 'Eine neue Bewerbung' : $n . ' neue Bewerbungen', 'text' => 'Unter Team → Bewerbungen ansehen.', 'marke' => 'neu', 'stufe' => 'warn', 'zahl' => $n,
                    'link' => self::u('/team', ['ansicht' => 'bewerbungen'])];
            }
            if (self::$r['akte']) {
                try { Lehrpraxis::anmeldungenUebernehmen(); Unterschrift::einsammeln(); } catch (\Throwable) { /* Austauschordner nicht lesbar: beim nächsten Mal */ }
                if (($n = Lehrpraxis::anfragen()) > 0) $out[] = ['titel' => $n === 1 ? 'Eine Anfrage für die Lehrpraxis' : $n . ' Anfragen für die Lehrpraxis', 'text' => 'Unter Team → Lehrpraxis prüfen und bestätigen.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n,
                    'link' => self::u('/team', ['ansicht' => 'lehrpraxis'])];
            }
            $m = self::$melden;
            if (self::$r['akte'] && $m && $m['stand'] === 'fehler' && $m['zeit'] > time() - 7 * 86400) {
                $out[] = ['titel' => 'Erinnerung per E-Mail nicht verschickt', 'text' => mb_substr((string)$m['meldung'], 0, 160), 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => self::u('/einstellungen') . '#erinnerungen'];
            }
        }
        // Eigene Fristen, wenn die Liste oben sie nicht schon enthält
        if (!self::aktenRecht() && $ich) {
            $m = $ich;
            $f = array_values(array_filter(Fristen::alle(['fortbildungen' => true, 'gespraeche' => true], self::heute(), 30, $m['id']), fn($x) => $x['art'] !== 'fehlt'));
            if ($f) $out[] = ['titel' => $f[0]['titel'], 'text' => $f[0]['tage'] < 0 ? 'war fällig am ' . Personal::d($f[0]['datum']) : 'am ' . Personal::d($f[0]['datum']), 'marke' => Fristen::wann($f[0]['tage']),
                'stufe' => $f[0]['tage'] < 0 ? 'err' : 'warn', 'zahl' => count($f), 'link' => self::u('/')];
        }
        return $out;
    }

    public static function ueberblick(): array {
        $n = count(Personal::liste(true));
        $wer = array_values(array_filter(Personal::liste(true), static fn(array $m): bool => !Personal::vertrag($m['id'])));
        $ohne = count($wer);
        return [
            ['title' => 'Benötigte Hardware', 'optional' => true, 'state' => 'done', 'hint' => 'Keine. Wer mit Chips stempeln möchte: ein Lesegerät, das sich wie eine Tastatur verhält, an einem Rechner am Eingang (Einstellungen → Zeiterfassung).', 'link' => '/personal/'],
            ['title' => 'Personalakten angelegt', 'optional' => true, 'state' => $n > 0 ? 'done' : 'open', 'hint' => $n > 0 ? $n . ' Akten.' : 'Unter „Team“ die erste Akte anlegen.', 'link' => '/personal/team'],
            ['title' => 'Vertragsstände eingetragen', 'optional' => true, 'state' => $n > 0 && $ohne === 0 ? 'done' : 'open', 'hint' => $ohne > 0 ? ($ohne === 1 ? 'Eine Akte' : $ohne . ' Akten') . ' ohne Vertragsstand.' : 'Stunden und Gehalt je Person im Reiter „Vertrag und Gehalt“.',
                'link' => $ohne === 1 ? '/personal/team?id=' . $wer[0]['id'] . '&reiter=vertrag&neu=1#stand' : ($ohne > 0 ? '/personal/team?ansicht=gehalt' : '/personal/team')],
            ['title' => 'Tarif geprüft', 'optional' => true, 'state' => 'done', 'hint' => 'Die mitgelieferte Tabelle einmal mit dem Tarifvertrag der Ärztekammer vergleichen (Einstellungen → Tarif).', 'link' => '/personal/einstellungen#tarif'],
        ];
    }
}
