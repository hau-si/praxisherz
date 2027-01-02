<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Seite „Praxis → Verzeichnis“ (Wahl des Nutzers 17.12.2026: Entwurf A = Liste links, Patient rechts mit Kontakt, Wünschen und Einwilligung).
 * Nur Ausgabe; Prüfen und Speichern in Verzeichnis, Routen und Aktionen in Web::patienten(). Reiter: Patienten | Feste Nummern |
 * Liste einlesen | Einstellungen.
 */
final class PatientenSeite {
    public const PFAD = '/verwaltung/patienten';

    /** Übersicht eines Patienten: nur die interne Kennung in der Adresse, nie Name, Geburtsdatum oder Patientennummer. */
    public static function uebersichtAdresse(int $rid): string { return self::PFAD . '?id=' . $rid . '&ansicht=uebersicht'; }

    /** Diesen Text muss ein Admin eintippen, bevor alle Patienten gelöscht werden. */
    public const LOESCHEN_TEXT = 'Alle Patienten löschen';

    /** Wohnform, Stockwerk, HZV-Vertrag und Angaben für Hausbesuche (Web setzt sie mit dem Recht der Person). */
    public ?BesuchsdatenSeite $daten = null;

    private function daten(): BesuchsdatenSeite { return $this->daten ??= new BesuchsdatenSeite(null, false, $this->csrf); }

    public function __construct(private string $csrf, private bool $admin, private bool $fragebogen = false, private bool $geri = false, private ?\Closure $entfernung = null) {}
    /** Abgleich aus der T2med-Sicherung (VerzeichnisAbgleich): '' = aus, 'an' = mit Bestätigung, 'nachts' = von selbst */
    public string $abgleich = '';
    /** Adresse der neuen KIM-Nachricht im Modul Dokumente („…&an=“), '' = Modul fehlt oder die Person darf dort nichts senden */
    public string $kimNachricht = '';

    /** $ueber = überfällige Punkte der Listen „Für den nächsten Kontakt“; ohne solche fehlt der Reiter. */
    public static function werkzeuge(string $ansicht, string $art, int $ueber = 0): string {
        return V::reiter(self::PFAD, 'Patienten', 'person', $ansicht === '' && $art !== 'fest')
            . V::reiter(self::PFAD . '?art=fest', 'Feste Nummern', 'adressbuch', $ansicht === '' && $art === 'fest')
            . ($ueber > 0 || $ansicht === 'ueberfaellig' ? V::reiter(self::PFAD . '?ansicht=ueberfaellig', 'Überfällig', 'liste', $ansicht === 'ueberfaellig', $ueber) : '')
            . V::reiter(self::PFAD . '?ansicht=einlesen', 'Liste einlesen', 'import', $ansicht === 'einlesen' || $ansicht === 'pruefen')
            . V::reiter(self::PFAD . '?ansicht=einstellungen', 'Einstellungen', 'einstellungen', $ansicht === 'einstellungen')
            . '<a class="ib haupt" href="' . self::PFAD . ($art === 'fest' ? '?art=fest&amp;neu=1' : '?neu=1') . '" title="' . ($art === 'fest' ? 'Feste Nummer anlegen' : 'Patient anlegen') . '" aria-label="' . ($art === 'fest' ? 'Feste Nummer anlegen' : 'Patient anlegen') . '">' . V::icon('plus') . '</a>';
    }

    private function form(string $aktion, string $inhalt, string $extra = '', string $klasse = ''): string {
        return '<form method="post" action="' . self::PFAD . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . $extra . '>' . V::csrf($this->csrf)
            . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">' . $inhalt . '</form>';
    }

    private static function datum(string $iso): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    private static function zahl(int $n): string { return number_format($n, 0, ',', '.'); }

    /** Adresse der Liste mit den aktuellen Angaben (Suche, Filter, Art) und Zusätzen. */
    private static function adresse(array $d, array $mehr = []): string {
        $q = array_filter(['art' => $d['art'] === 'fest' ? 'fest' : '', 'q' => $d['q'], 'filter' => $d['filter'], 'gruppe' => $d['gruppe']] + $mehr, fn($v) => $v !== '' && $v !== null && $v !== 0);
        return self::PFAD . ($q ? '?' . V::h(http_build_query($q)) : '');
    }

    /** Herkunft eines Felds als kleiner Text („aus Fragebogen, 12.12.2026“). */
    private static function her(array $e, string $feld): string {
        $h = Verzeichnis::herkunft($e)[$feld] ?? null;
        if (!is_array($h) || count($h) < 2) return $feld === 'email' && ($e['email'] ?? '') !== '' && $e['quelle'] === 't2med' ? '<small class="vz-her">aus der T2med-Liste</small>' : '';
        $wer = match ((string)$h[0]) { 'hand' => 'von Hand', 'muendlich' => 'mündlich', 't2med' => 'aus der T2med-Liste', default => 'aus ' . ucfirst((string)$h[0]) };
        if (($h[2] ?? '') === 'bestaetigt') $wer .= ', vom Team bestätigt';
        $o = '<small class="vz-her">' . V::h($wer . ', ' . date('d.m.Y', (int)$h[1])) . '</small>';
        // Kam nur aus einem Anliegen oder Fragebogen: Bis es jemand bestätigt, gehen dorthin nur neutrale Nachrichten (Verzeichnis::seineNummer, seineAdresse)
        if (in_array($feld, ['handy', 'email'], true) && (string)$e[$feld] !== '' && !Verzeichnis::kontaktGeprueft($e, $feld))
            $o .= '<div class="vz-reihe"><span class="tag warn">Noch nicht bestätigt</span><button type="submit" class="secondary" form="vz-stimmt-' . $feld . '" title="Bitte vorher beim Patienten nachfragen, am besten in der Praxis oder unter einer bekannten Nummer">' . ($feld === 'handy' ? 'Nummer stimmt' : 'Adresse stimmt') . '</button></div>';
        return $o;
    }

    /** Formulare zu „Nummer stimmt“ und „Adresse stimmt“ (die Knöpfe stehen im Formular des Patienten). */
    private function stimmt(array $e): string {
        $o = '';
        foreach (['handy', 'email'] as $f) if ((string)$e[$f] !== '' && !Verzeichnis::kontaktGeprueft($e, $f)) $o .= $this->form('kontakt-stimmt', '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="feld" value="' . $f . '"><input type="hidden" name="wert" value="' . V::h((string)$e[$f]) . '">', ' id="vz-stimmt-' . $f . '" hidden');
        return $o;
    }

    /** Zahl der früher von selbst übernommenen Nummern über der Liste; ausblenden kann es jede Person für sich, die Liste bleibt unter Einstellungen erreichbar. */
    private function selbstHinweis(int $n): string {
        return $n < 1 ? '' : '<section class="card vz-selbst" id="von-selbst"><p><strong>' . self::zahl($n) . ($n === 1 ? ' Handynummer kam' : ' Handynummern kamen') . ' früher von selbst aus Anliegen.</strong> Bitte einmal nachsehen, ob sie wirklich den Patienten gehören.</p><div class="vz-reihe"><a class="button secondary" href="' . self::PFAD . '?ansicht=nummern">Ansehen</a>'
            . $this->form('selbst-aus', '<button class="secondary">Ausblenden</button>', '', 'inline') . '</div></section>';
    }

    /** Liste dieser Nummern (nur zum Nachsehen; bestätigen oder ändern lässt sich jede beim Patienten). */
    public function nummern(array $liste): string {
        $o = '<section class="card"><h2>' . V::icon('sms') . ' Handynummern aus Anliegen</h2><p>Bis Dezember 2026 hat das Telefon die Handynummer aus einem Anliegen von selbst beim Patienten eingetragen, auch anstelle einer früheren. Wer Name und Geburtsdatum kennt, konnte so seine eigene Nummer eintragen lassen. '
            . 'Welche Nummer vorher dort stand, ist nicht mehr bekannt; sie steht meist noch in T2med. Bis jemand eine Nummer beim Patienten bestätigt, geht dorthin nur „Bitte rufen Sie uns an“.</p>';
        if (!$liste) return $o . '<p class="leerstand">Alle Nummern sind bestätigt.</p></section>';
        $o .= '<div class="tabelle-scroll"><table class="vz-tab"><thead><tr><th>Patient</th><th>Handynummer</th><th>Eingetragen</th></tr></thead><tbody>';
        foreach ($liste as $x) $o .= '<tr><td><a href="' . self::PFAD . '?id=' . $x['rid'] . '">' . V::h($x['name']) . '</a>' . ($x['geburt'] !== '' ? ' <small class="muted">geb. ' . self::datum($x['geburt']) . '</small>' : '') . '</td><td>' . V::h($x['handy']) . '</td><td>' . ($x['zeit'] > 0 ? date('d.m.Y', $x['zeit']) : '') . '</td></tr>';
        return $o . '</tbody></table></div></section>';
    }

    /** @param array $d art, q, filter, gruppe, liste, gruppen, zahlen, stand, eintrag, neu, verlauf */
    public function liste(array $d): string {
        $art = $d['art'] === 'fest' ? 'fest' : 'patient';
        $o = ($d['eintrag'] === null && !$d['neu'] ? $this->selbstHinweis((int)($d['selbst'] ?? 0)) : '');
        // Kopf mit dem Patienten über die ganze Breite, vor Liste und Eintrag (docs/MODUL-GESTALTUNG.md); ohne Eintrag bietet core.js dort den Patienten des Tabs an
        if ($art === 'patient' && $d['eintrag'] !== null) $o .= $this->karte($d['eintrag'], $d);
        elseif ($art === 'patient' && !$d['neu']) $o .= '<div class="pk-platz" data-ph-angebot="' . V::h(Web::moduleCsrf($this->csrf, 'core')) . '">' . self::leereKarte() . '</div>';
        $o .= '<div class="vz' . ($d['eintrag'] !== null || $d['neu'] ? ' vz-auf' : '') . '">';
        $o .= '<section class="card vz-liste"><form method="get" action="' . self::PFAD . '" class="vz-suche">' . ($art === 'fest' ? '<input type="hidden" name="art" value="fest">' : '')
            . ($d['filter'] !== '' ? '<input type="hidden" name="filter" value="' . V::h($d['filter']) . '">' : '')
            . '<input type="search" name="q" maxlength="100" value="' . V::h($d['q']) . '" placeholder="' . ($art === 'fest' ? 'Name, Arzt, Fach, Nummer' : 'Patient suchen') . '" title="' . ($art === 'fest' ? 'Name, Art, Fachrichtung, Arzt, Bereich oder Nummer' : 'Name, Geburtsdatum, Patientennummer oder Telefonnummer') . '" aria-label="' . ($art === 'fest' ? 'Feste Nummer suchen' : 'Patient suchen') . '"></form>';
        if ($art === 'patient') {
            $z = $d['zahlen'];
            $o .= '<div class="vg-chips" role="group" aria-label="Filter"><a class="vg-chip' . ($d['filter'] === '' ? ' on' : '') . '" href="' . self::adresse(['filter' => ''] + $d) . '">Alle ' . self::zahl($z['alle']) . '</a>';
            foreach (Verzeichnis::FILTER as $k => [$titel]) if (!in_array($k, ['heim', 'gestorben', 'weg', 'vertretung'], true) || $z[$k] > 0 || $d['filter'] === $k) $o .= '<a class="vg-chip' . ($d['filter'] === $k ? ' on' : '') . '"' . ($k === 'email' ? ' title="Patienten mit E-Mail-Adresse"' : ($k === 'wunsch' ? ' title="Rechnung oder Dokumente per E-Mail gewünscht"' : '')) . ' href="' . self::adresse(['filter' => $k] + $d) . '">' . V::h($titel) . ' ' . self::zahl($z[$k]) . '</a>';
            $o .= '</div>';
        } elseif (count($d['gruppen']) > 1) {
            $o .= '<div class="vg-chips" role="group" aria-label="Gruppe"><a class="vg-chip' . ($d['gruppe'] === '' ? ' on' : '') . '" href="' . self::PFAD . '?art=fest">Alle</a>';
            foreach ($d['gruppen'] as $g => $n) $o .= '<a class="vg-chip' . ($d['gruppe'] === (string)$g ? ' on' : '') . '" href="' . self::PFAD . '?' . V::h(http_build_query(['art' => 'fest', 'gruppe' => (string)$g])) . '">' . V::h((string)$g) . ' ' . (int)$n . '</a>';
            $o .= '</div>';
        }
        if ($art === 'fest') $o .= '<div class="vz-kimneu">' . self::kimKnopf('Aus dem KIM-Verzeichnis anlegen', ['name' => $d['liste'] ? '' : $d['q']], ' data-kim-oeffnen') . '</div>';
        $o .= '<div class="vz-zeilen">';
        $gewaehlt = (int)($d['eintrag']['rid'] ?? 0);
        $bGewaehlt = (int)($d['bereich'] ?? 0);
        $bereiche = $art === 'fest' ? Verzeichnis::bereicheVon(array_map(fn($z) => (int)$z['rid'], $d['liste'])) : [];
        foreach ($d['liste'] as $z) {
            $an = (int)$z['rid'] === $gewaehlt && !($art === 'fest' && ($bGewaehlt > 0 || !empty($d['bneu'])));
            $marken = '';
            if ($art === 'patient') {
                if ($z['gestorben'] !== '') $marken .= '<span class="tag err">verstorben</span>';
                elseif ($z['weg'] !== '') $marken .= '<span class="tag">nicht mehr da</span>';
                if (Verzeichnis::vertretung($z)) $marken .= '<span class="tag warn">Vertretung</span>';
                if ($z['email'] !== '') $marken .= V::icon('mail');
                if (Verzeichnis::handyVon($z) !== '') $marken .= V::icon('sms');
                if ($z['rechnung'] === 'mail' || $z['dokumente'] === 'mail') $marken .= '<span class="tag ok">E-Mail-Wunsch</span>';
                elseif ((int)$z['hand'] === 1) $marken .= '<span class="tag warn">geändert</span>';
            } elseif ($z['gruppe'] !== '') $marken = '<span class="tag">' . V::h($z['gruppe']) . '</span>';
            $eigen = $art === 'fest' ? array_values(array_filter($bereiche[(int)$z['rid']] ?? [], fn($b) => (int)$b['pos'] === 0))[0] ?? null : null;
            $unter = $art === 'fest' ? ($eigen ? self::wegeKurz($eigen) : implode(' · ', $z['telefone'])) : self::datum((string)$z['geburt']);
            if ($art === 'patient' && $d['filter'] === 'heim' && ($h = Verzeichnis::heimVon($z))) $unter = implode(' · ', array_filter([$unter, $h['text']]));
            $o .= '<a class="vz-zeile' . ($an ? ' an' : '') . '" href="' . ($art === 'fest' ? self::adresse($d, ['id' => (int)$z['rid']]) : V::h(self::uebersichtAdresse((int)$z['rid']))) . '"' . ($an ? ' aria-current="true"' : '') . '>'
                . '<span class="vz-z1"><strong>' . ($art === 'fest' ? self::symbol((string)($z['symbol'] ?? '')) : '') . V::h(Verzeichnis::name($z)) . '</strong>'
                . ($art === 'fest' && ($z['fach'] ?? '') !== '' && $z['symbol'] === 'arztpraxis' ? '<small>' . V::h((string)$z['fach']) . '</small>' : '') . ($art === 'fest' && ($z['kurz'] ?? '') !== '' ? '<small>' . V::h((string)$z['kurz']) . '</small>' : '') . ($art === 'patient' && $z['nummer'] !== '' ? '<small>Nr. ' . V::h($z['nummer']) . '</small>' : '') . '</span>'
                . '<span class="vz-z2"><small>' . V::h($unter) . '</small><span class="vz-marken">' . $marken . '</span></span></a>';
            // Bereiche der Einrichtung (Wahl des Nutzers 19.12.2026: Entwurf C): eingerückt darunter, jeder mit eigenen Nummern
            foreach ($bereiche[(int)$z['rid']] ?? [] as $b) {
                if ((int)$b['pos'] === 0) continue;
                $ban = (int)$z['rid'] === $gewaehlt && (int)$b['bid'] === $bGewaehlt;
                $o .= '<a class="vz-zeile vz-bereich' . ($ban ? ' an' : '') . '" href="' . self::adresse($d, ['id' => (int)$z['rid'], 'b' => (int)$b['bid']]) . '"' . ($ban ? ' aria-current="true"' : '') . '>'
                    . '<span class="vz-z1"><strong>' . self::symbol((string)$b['symbol']) . V::h((string)$b['name']) . '</strong>' . ($b['kurz'] !== '' && $b['kurz'] !== $b['name'] ? '<small>' . V::h((string)$b['kurz']) . '</small>' : '') . '</span>'
                    . '<span class="vz-z2"><small>' . V::h(self::wegeKurz($b)) . '</small></span></a>';
            }
        }
        $anlegen = static fn(string $text): string => ' <a class="ziel" href="' . self::PFAD . ($art === 'fest' ? '?art=fest&amp;neu=1' : '?neu=1') . '">' . $text . '</a>';
        if (!$d['liste']) $o .= '<p class="leerstand">' . ($d['q'] !== '' ? 'Nichts gefunden.' . $anlegen('Neu anlegen') : ($d['filter'] !== '' ? 'Nichts gefunden.'
            : ($art === 'fest' ? 'Noch keine festen Nummern.' . $anlegen('Feste Nummer anlegen') : 'Noch keine Patienten. ' . V::ziel('verzeichnis-einlesen')))) . '</p>';
        elseif ($art === 'patient' && $d['q'] === '' && $d['filter'] === '' && $d['zahlen']['alle'] > count($d['liste'])) $o .= '<p class="muted vz-mehr">Die ersten ' . count($d['liste']) . ' von ' . self::zahl($d['zahlen']['alle']) . '. Bitte suchen.</p>';
        $o .= '</div></section><div class="vz-rechts"><a class="vz-zurueck" href="' . self::adresse($d) . '">' . V::icon('zurueck') . 'Zur Liste</a>';
        if ($art === 'fest' && $d['eintrag'] !== null && ($bGewaehlt > 0 || !empty($d['bneu']))) $o .= $this->bereich($d['eintrag'], $bGewaehlt, $d);
        elseif ($d['eintrag'] !== null || $d['neu']) $o .= $art === 'fest' ? $this->fest($d['eintrag'], $d) : $this->patient($d['eintrag'], $d);
        else $o .= '<section class="card vz-leer"><p class="muted">' . ($d['liste'] ? 'Links einen Eintrag wählen.' : 'Hier erscheint der gewählte Eintrag.') . '</p>'
            . ($art === 'patient' && $d['stand']['zeit'] > 1 ? '<p class="muted">Zuletzt mit T2med abgeglichen am ' . date('d.m.Y, H:i', $d['stand']['zeit']) . ' Uhr.</p>' : '') . '</section>';
        return $o . '</div></div>';
    }

    /**
     * Übersicht eines Patienten (Wahl des Nutzers 22.12.2026: Entwurf A mit den Filterblasen aus B): Patientenkarte, „Noch offen“, „Notiz oder Aufgabe“,
     * „Zuletzt“. Alles von den Modulen holt core.js ([data-ph-uebersicht]) direkt bei ihnen; die Basis sieht und speichert davon nichts.
     */
    public function uebersicht(array $e, ?array $liste = null, string $akte = ''): string {
        $rid = (int)$e['rid'];
        $marke = Web::moduleCsrf($this->csrf, 'core');
        $sicher = ((string)$e['nummer'] !== '' || (string)$e['geburt'] !== '') && ((string)$e['nummer'] !== '' || !Verzeichnis::mehrdeutig(['nummer' => '', 'vorname' => $e['vorname'], 'nachname' => $e['nachname'], 'geburtsdatum' => $e['geburt']]));
        $tab = (string)$e['geburt'] !== '' ? ' data-ph-oeffnet="' . V::h((string)json_encode(['quelle' => (string)$e['nummer'] !== '' ? 'telefonbuch' : 'hand', 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'],
            'geburtsdatum' => (string)$e['geburt'], 'nummer' => (string)$e['nummer'], 'geschlecht' => (string)$e['geschlecht']], JSON_UNESCAPED_UNICODE)) . '"' : '';
        $karte = Symbole::patientKarte(['vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'nummer' => (string)$e['nummer'], 'geburtsdatum' => (string)$e['geburt'], 'modul' => 'core', 'csrf' => $marke,
            'quelle' => 'telefonbuch', 'sicher' => $sicher, 'ohne' => ['offen', 'notiz', 'uebersicht', 'liste'], 'id' => 'pu-karte',
            'info' => implode(' · ', array_filter([$e['geburt'] !== '' ? 'geb. ' . self::datum((string)$e['geburt']) : '', $e['nummer'] !== '' ? 'Nr. ' . $e['nummer'] : 'ohne Patientennummer']))],
            ($this->geri && $sicher && (string)$e['geburt'] !== '' ? '<a class="button secondary pk-knopf" href="/fragebogen/scores?geri=1" title="Geri-Assessment für diesen Patienten">' . V::icon('bewegung') . '<span>Geri-Assessment</span></a>' : '')
            . ($sicher ? '' : '<a class="button secondary pk-knopf" href="' . self::PFAD . '?id=' . $rid . '#vz-haupt" title="Patientendaten ändern (Verzeichnis)">' . V::icon('bearbeiten') . '<span>Ändern</span></a>')      // sonst setzt core.js den Stift
            . '<button type="button" class="pk-knopf pk-weg pk-symbol" data-ph-weg="' . self::PFAD . '" title="Patient entfernen (der Eintrag im Verzeichnis bleibt)" aria-label="Patient entfernen">' . V::icon('loeschen') . '</button>');
        $leer = '<p class="pu-leer muted">' . ($sicher ? 'Wird geladen …' : 'Ohne Patientennummer und eindeutiges Geburtsdatum lässt sich nichts sicher zuordnen. Bitte unter „Ändern“ ergänzen.') . '</p>';
        // Steht etwas auf der Liste, zuerst; sonst nur das Feld zum Eintragen unter dem Offenen
        $da = ($liste['offen'] ?? 0) > 0;
        $naechster = $liste === null ? '' : '<section class="card pu-naechster" aria-labelledby="pu-t4"><h2 id="pu-t4">Für den nächsten Kontakt</h2>' . self::listeFeld($rid, $marke, $liste) . '</section>';
        return '<div class="pu"' . $tab . ' data-ph-uebersicht="' . $rid . '" data-marke="' . V::h($marke) . '"' . ($sicher ? '' : ' data-unsicher') . '>'
            . '<div class="pk-platz">' . $karte . '</div><a class="pu-zurueck" href="' . self::PFAD . '">' . V::icon('zurueck') . 'Zum Verzeichnis</a>' . $this->vertretung($e)
            . '<p class="pu-anruf" role="status" hidden></p><section class="card pu-merkmale" aria-label="Merkmale" aria-live="polite" hidden></section>'
            . '<div class="pu-raster"><div class="pu-links">' . ($da ? $naechster : '') . '<section class="card pu-offen" aria-labelledby="pu-t1"><h2 id="pu-t1">Noch offen <span class="pu-zahl" hidden></span></h2><div class="pu-inhalt" aria-live="polite">' . $leer . '</div></section>' . ($da ? '' : $naechster) . '</div>'
            . '<section class="card pu-notiz" aria-labelledby="pu-t2"><h2 id="pu-t2">Notiz oder Aufgabe</h2><div class="pu-inhalt"></div></section>'
            . '<section class="card pu-zuletzt" aria-labelledby="pu-t3"><h2 id="pu-t3">Zuletzt</h2><div class="pu-inhalt">' . $leer . '</div></section></div>' . $akte . '</div>';
    }

    /**
     * „Für den nächsten Kontakt“ auf einer Seite der Basis: core.js zeichnet daraus dieselbe Liste wie an der Patientenkarte (abhaken, hinzufügen, ändern). $stand = PatientenKarte::listeStand();
     * $ohneBesuch: Die Seite ist schon der Hausbesuch.
     */
    public static function listeFeld(int $rid, string $marke, array $stand, bool $ohneBesuch = false): string {
        return '<div data-ph-liste="' . $rid . '" data-marke="' . V::h($marke) . '"' . ($ohneBesuch ? ' data-ohne-besuch' : '') . '><script type="application/json">'
            . json_encode($stand, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . '</script></div>';
    }

    /** Überfällige Punkte aller Listen: am längsten wartende zuerst, je ein Klick „Weiter warten“ oder „Erledigt“. @param array $rueck Kontaktliste::rueckLeiste() */
    public function ueberfaellig(array $punkte, array $rueck, int $wochen): string {
        $o = '';
        if ($rueck) $o .= '<div class="rueck"><span role="status">' . V::h($rueck['text']) . '</span>' . $this->form('liste-zurueck', '<input type="hidden" name="id" value="' . $rueck['id'] . '"><input type="hidden" name="fassung" value="' . $rueck['fassung'] . '">'
            . '<button class="secondary mit-icon">' . V::icon('rueckgaengig') . 'Rückgängig</button>', ' data-nicht-merken data-rueck="' . $rueck['sekunden'] . '"') . '</div>';
        $o .= '<section class="card kl-ueber" id="ueberfaellig"><div class="kartenkopf"><h2>Für den nächsten Kontakt: überfällig</h2>'
            . V::hilfe('Punkte der Listen „Für den nächsten Kontakt“, deren Datum erreicht ist' . ($wochen > 0 ? ' oder die ohne Datum länger als ' . ($wochen === 1 ? 'eine Woche' : $wochen . ' Wochen') . ' warten' : '') . '. Einstellen: Praxis → Verzeichnis → Einstellungen.') . '</div>';
        if (!$punkte) return $o . '<p class="leerstand">' . V::icon('haken') . 'Nichts überfällig.</p></section>';
        $o .= '<ul>';
        foreach (array_slice($punkte, 0, 200) as $p) {
            $id = '<input type="hidden" name="id" value="' . $p['id'] . '">';
            $o .= '<li><span class="kl-t"><strong>' . V::h($p['text']) . '</strong><small><a href="' . V::h(self::uebersichtAdresse($p['rid'])) . '">' . V::h($p['name']) . '</a>' . ($p['geburt'] !== '' ? ', geb. ' . self::datum($p['geburt']) : '')
                . ' · ' . ($p['link'] !== '' ? '<a href="' . V::h($p['link']) . '">' . V::h($p['woher']) . '</a>' : V::h($p['woher'])) . ($p['bis'] !== '' ? ' · ' . V::h($p['bis']) : '') . '</small></span><span class="kl-knoepfe">'
                . $this->form('liste-warten', $id . '<button class="secondary" title="Vier Wochen ab heute">Weiter warten</button>') . $this->form('liste-erledigt', $id . '<button class="primary mit-icon">' . V::icon('haken') . 'Erledigt</button>') . '</span></li>';
        }
        return $o . '</ul>' . (count($punkte) > 200 ? '<p class="muted">Die ersten 200 von ' . count($punkte) . '.</p>' : '') . '</section>';
    }

    /** Liste eines Patienten zum Mitnehmen, mit Kästchen zum Abhaken von Hand. In Titel und Adresse steht kein Name. */
    public static function listeDruck(array $e, array $punkte, string $praxis): string {
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Für den nächsten Kontakt – ' . V::h($praxis !== '' ? $praxis : 'Praxisherz') . '</title><link rel="stylesheet" href="' . V::datei('hausbesuche-druck.css') . '"><script src="' . V::datei('core.js') . '" defer></script></head><body>'
            . '<p class="leiste"><button type="button" data-print>Drucken</button> <a href="' . V::h(self::uebersichtAdresse((int)$e['rid'])) . '">Zurück</a></p>'
            . '<h1>' . V::h(Verzeichnis::name($e)) . '</h1><p>' . ($e['geburt'] !== '' ? 'geb. ' . self::datum((string)$e['geburt']) . ' · ' : '') . 'Für den nächsten Kontakt, Stand ' . Zeiten::lang(Zeiten::heute()) . '</p>'
            . ($punkte ? self::listeKaestchen($punkte) : '<p>Nichts auf der Liste.</p>') . '</body></html>';
    }

    /** Punkte mit Kästchen für Druckseiten. */
    public static function listeKaestchen(array $punkte): string {
        $o = '';
        foreach ($punkte as $p) $o .= '<li>' . V::h($p['text']) . '<small>' . V::h($p['woher'] . ($p['bis'] !== '' ? ' · ' . $p['bis'] : '')) . '</small></li>';
        return $o === '' ? '' : '<ul class="abhaken">' . $o . '</ul>';
    }

    /** @param array{wochen:int, behalten:int} $l */
    private function listeEinstellung(array $l): string {
        return '<section class="card" id="kontaktliste"><h2>' . V::icon('liste') . ' Für den nächsten Kontakt</h2>' . $this->form('liste-einst', '<label class="feld-kurz">Ohne Datum überfällig nach (Wochen) ' . V::hilfe('Punkte auf der Liste eines Patienten, die so lange warten, stehen auf der Startseite und unter „Überfällig“. 0 = nie. Punkte mit Datum erscheinen dort immer an ihrem Tag.')
            . '<input type="number" name="wochen" min="0" max="52" required inputmode="numeric" value="' . $l['wochen'] . '"></label>'
            . '<button class="primary">Speichern</button>') . '<p class="muted">Wann erledigte Punkte gelöscht werden, steht unter Einrichtung → Übersichten.</p></section>';
    }

    private static function nummernFelder(array $nummern): string {
        $o = '<fieldset class="vz-nummern"><legend>Telefonnummern</legend>';
        $zeilen = min(Verzeichnis::MAX_TELEFONE, max(2, count($nummern) + 1));
        for ($i = 0; $i < $zeilen; $i++) {
            $n = $nummern[$i] ?? ['original' => '', 'art' => ''];
            $o .= '<div class="vz-nr"><input type="tel" name="tel[]" maxlength="40" value="' . V::h($n['original']) . '" placeholder="Nummer" aria-label="Telefonnummer ' . ($i + 1) . '">'
                . '<input type="text" name="tel_art[]" maxlength="30" value="' . V::h($n['art']) . '" placeholder="z. B. Privat, Arbeit, Tochter" aria-label="Art der Nummer ' . ($i + 1) . '"></div>';
        }
        return $o . '</fieldset>';
    }

    private function loeschen(array $e, string $art): string {
        return $this->form('loeschen', '<input type="hidden" name="art" value="' . $art . '"><input type="hidden" name="rid" value="' . (int)$e['rid'] . '">'
            . '<button class="ib rot" title="Eintrag löschen" aria-label="Eintrag löschen" data-loeschen="Eintrag löschen?">' . V::icon('loeschen') . '</button>', '', 'inline');
    }

    /** Kleines Symbol eines festen Eintrags oder Bereichs: Bild aus der Symboltabelle oder runde Marke mit dem Zeichen (Stockwerk). */
    public static function symbol(string $s): string {
        if ($s === '' || Verzeichnis::symbol($s) === '') return '';
        return in_array($s, Verzeichnis::ZIFFERN, true) ? '<span class="vz-ziffer" title="Stockwerk ' . V::h($s) . '">' . V::h($s) . '</span>' : '<span class="vz-sym" title="' . V::h(Verzeichnis::SYMBOLE[$s]) . '">' . V::icon($s) . '</span>';
    }

    /** Eine Zeile „030 … · Fax 030 … · E-Mail · KIM“ für die Liste. */
    private static function wegeKurz(array $b): string {
        return implode(' · ', array_filter([(string)$b['telefon'], $b['fax'] !== '' ? 'Fax ' . $b['fax'] : '', $b['email'] !== '' ? 'E-Mail' : '', $b['kim'] !== '' ? 'KIM' : '']));
    }

    /** Art eines festen Eintrags, mit Text. Nur bei der Arztpraxis erscheinen Fachrichtung und Ärzte (core.css); was dort steht, bleibt beim Wechsel der Art erhalten. */
    private static function artWahl(string $an, string $fach, string $aerzte): string {
        $o = '<fieldset class="vz-symwahl vz-artwahl"><legend>Art</legend>';
        foreach (array_slice(Verzeichnis::SYMBOLE, 1, null, true) + ['' => 'Andere'] as $s => $text) $o .= '<label><input type="radio" name="symbol" value="' . V::h($s) . '"' . ($s === $an ? ' checked' : '') . '><span>' . ($s === '' ? '' : V::icon($s)) . V::h($text) . '</span></label>';
        $liste = '';
        foreach (Verzeichnis::FACH as $f) $liste .= '<option value="' . V::h($f) . '">';
        return $o . '</fieldset><div class="vz-arzt"><input type="hidden" name="vorher_fach" value="' . V::h($fach) . '"><input type="hidden" name="vorher_aerzte" value="' . V::h($aerzte) . '">'
            . '<label>Fachrichtung<input type="text" name="fach" maxlength="80" list="vz-fach" value="' . V::h($fach) . '" placeholder="z. B. Kardiologie"></label><datalist id="vz-fach">' . $liste . '</datalist>'
            . '<label>Ärztinnen und Ärzte ' . V::hilfe('Je Zeile ein Name, auf Wunsch mit Fachrichtung nach einem Komma. Die Suche findet die Praxis auch über diese Namen. Hat jemand eine eigene Nummer oder KIM-Adresse, legen Sie dafür mit dem „+“ oben einen Bereich an.')
            . '<textarea name="aerzte" rows="' . max(3, min(10, substr_count($aerzte, "\n") + 2)) . '" maxlength="4000" placeholder="Dr. med. Erika Beispiel, Kardiologie&#10;Dr. med. Max Muster">' . V::h($aerzte) . '</textarea></label></div>';
    }

    /** Auswahl des Symbols eines Bereichs: kleine Knöpfe; $ziffern = auch die Zeichen für Stockwerke. */
    private static function symbolWahl(string $an, bool $ziffern): string {
        $o = '<fieldset class="vz-symwahl"><legend>Symbol</legend>';
        foreach (Verzeichnis::SYMBOLE as $s => $text) {
            $o .= '<label title="' . V::h($text) . '"><input type="radio" name="symbol" value="' . V::h($s) . '"' . ($s === $an ? ' checked' : '') . '><span>' . ($s === '' ? 'Ohne' : V::icon($s)) . '</span></label>';
        }
        if ($ziffern) foreach (Verzeichnis::ZIFFERN as $z) $o .= '<label title="Stockwerk ' . V::h($z) . '"><input type="radio" name="symbol" value="' . V::h($z) . '"' . ($z === $an ? ' checked' : '') . '><span class="z">' . V::h($z) . '</span></label>';
        return $o . '</fieldset>';
    }

    /**
     * Knopf zur Suche im KIM-Verzeichnis (core.js, docs/MODUL-SCHNITTSTELLE.md „KIM-Verzeichnis“); core.js zeigt ihn nur, wenn die Suche eingerichtet ist.
     * @param array<string, string|int> $d data-… @param string $mehr weitere Attribute
     */
    private static function kimKnopf(string $text, array $d, string $mehr = ''): string {
        $o = '<button type="button" class="secondary mit-icon" data-kim-suche' . $mehr;
        foreach ($d as $k => $w) if ((string)$w !== '') $o .= ' data-' . $k . '="' . V::h((string)$w) . '"';
        return $o . ' hidden>' . V::icon('suche') . '<span>' . $text . '</span></button>';
    }

    /** Name und Ort eines Eintrags für die Suche; der Ort kommt aus der letzten Zeile der Anschrift („12345 Musterstadt“). */
    private static function kimOrt(string $anschrift): array {
        return preg_match('/(?:^|\n|,)\s*\d{5}\s+([^\n,]+)\s*$/u', $anschrift, $m) ? ['ort' => trim($m[1])] : [];
    }

    /** „KIM-Nachricht“: öffnet in Dokumente eine neue Nachricht; in der Adresse stehen nur Kennungen. */
    private function kimSchreiben(int $rid, array $weg): string {
        return $this->kimNachricht === '' || empty($weg['bid']) ? ''
            : '<a class="button secondary mit-icon" data-kim-schreiben' . ((string)$weg['kim'] === '' ? ' hidden' : '') . ' href="' . V::h($this->kimNachricht . $rid . '-' . (int)$weg['bid']) . '">' . V::icon('senden') . 'KIM-Nachricht</a>';
    }

    /** Vier Felder Telefon, Fax, E-Mail, KIM (bei der Einrichtung heißt das E-Mail-Feld email_fest, damit es sich nicht mit Patienten mischt). */
    private static function wegeFelder(array $w, bool $bereich, array $suche = []): string {
        $kim = (string)($w['kim'] ?? '');
        return '<div class="vz-zwei">' . V::input('telefon', 'Telefon', 'tel', (string)($w['telefon'] ?? ''), 'maxlength="40" placeholder="030 1234560"')
            . V::input('fax', 'Fax', 'tel', (string)($w['fax'] ?? ''), 'maxlength="40" placeholder="030 1234569"')
            . V::input($bereich ? 'email' : 'email_fest', 'E-Mail', 'email', (string)($w['email'] ?? ''), 'maxlength="120"')
            . '<div class="vz-kim"><input type="hidden" name="vorher_kim" value="' . V::h($kim) . '"><label>KIM-Adresse' . V::hilfe('Adresse im sicheren Netz der Praxen und Kliniken (Kommunikation im Medizinwesen). Steht meist auf dem Briefkopf oder im Verzeichnis Ihres KIM-Anbieters.')
            . '<input type="email" name="kim" maxlength="120" value="' . V::h($kim) . '"></label>'
            . self::kimKnopf($kim === '' ? 'KIM-Adresse suchen' : 'Abgleichen', $suche + ['kim' => $kim], isset($suche['rid']) ? '' : ' data-kim-fuellen') . '</div></div>';
    }

    /** Standardweg für Antworten an einen festen Eintrag (gilt auch für seine Bereiche). */
    private static function antwortweg(string $an): string {
        $felder = ['kim' => ['kim', 'keine KIM-Adresse'], 'fax' => ['fax', 'keine Faxnummer'], 'mail' => ['email_fest', 'keine E-Mail-Adresse'], 'telefon' => ['telefon', 'keine Telefonnummer']];
        return '<div class="vz-antwortweg"><input type="hidden" name="vorher_antwortweg" value="' . V::h($an) . '"><h4>Antworten am liebsten per ' . V::hilfe('Dieser Weg ist beim Antworten in Dokumente und Telefon vorgewählt. „Automatisch“ nimmt KIM, wenn eine Adresse da ist, sonst Fax. Fehlt die Angabe zum gewählten Weg, gilt ebenfalls „Automatisch“.') . '</h4>'
            . self::seg('antwortweg', Verzeichnis::ANTWORTWEG['fest'], $an) . self::wegFehlt($felder) . '</div>';
    }

    /** Zeile unter der Auswahl: Für den gewählten Weg fehlt hier die Angabe (core.js vergleicht mit den Feldern des Formulars). @param array<string, array{string, string}> $felder Weg → [Felder, was fehlt] */
    private static function wegFehlt(array $felder): string {
        return '<small class="vz-weg-fehlt" data-weg-felder="' . V::h((string)json_encode($felder, JSON_UNESCAPED_UNICODE)) . '" role="status" hidden></small>';
    }

    private function fest(?array $e, array $d): string {
        $suche = ($e ? ['rid' => (int)$e['rid'], 'bid' => (int)($e['wege']['bid'] ?? 0), 'name' => (string)$e['nachname']] : []) + self::kimOrt((string)($e['anschrift'] ?? ''));
        $o = '<section class="card"><div class="kartenkopf"><h2>' . ($e ? self::symbol((string)$e['symbol']) : '') . V::h($e ? Verzeichnis::name($e) : 'Neuer Eintrag') . '</h2>'
            . ($e ? $this->kimSchreiben((int)$e['rid'], $e['wege']) . '<a class="ib haupt" href="' . self::adresse($d, ['id' => (int)$e['rid'], 'bneu' => 1]) . '" title="Bereich hinzufügen (z. B. Wohnbereich, Station, Stockwerk)" aria-label="Bereich hinzufügen">' . V::icon('plus') . '</a>' : '') . '</div>';
        $gruppen = '';
        foreach (array_keys($d['gruppen']) as $g) $gruppen .= '<option value="' . V::h((string)$g) . '">';
        $o .= $this->form('speichern', '<input type="hidden" name="art" value="fest"><input type="hidden" name="rid" value="' . (int)($e['rid'] ?? 0) . '"><div class="vz-zwei">'
            . V::input('name', 'Name', 'text', (string)($e['nachname'] ?? ($d['vor']['name'] ?? '')), 'maxlength="80" required placeholder="z. B. Seniorenheim Beispiel"')
            . '<label>Kurzname' . V::hilfe('Kurze Form für die Benennung von Dokumenten, z. B. „SH Beispiel“. Kommt ein Fax von einer Nummer dieses Eintrags, steht der Kurzname im Namen des Dokuments – bei einem Bereich mit dessen Kurznamen dahinter.')
            . '<input type="text" name="kurz" maxlength="40" value="' . V::h((string)($e['kurz'] ?? '')) . '" placeholder="z. B. SH Beispiel"></label>'
            . '<label>Gruppe<input type="text" name="gruppe" maxlength="40" list="vz-gruppen" value="' . V::h((string)($e['gruppe'] ?? '')) . '" placeholder="z. B. Pflegeheim"></label></div><datalist id="vz-gruppen">' . $gruppen . '</datalist>'
            . self::artWahl((string)($e['symbol'] ?? ($d['vor']['symbol'] ?? '')), (string)($e['fach'] ?? ''), (string)($e['aerzte'] ?? ''))
            . self::wegeFelder($e['wege'] ?? ['fax' => preg_match('/^\+?[0-9 ]{5,25}$/D', (string)($d['vor']['fax'] ?? '')) ? (string)$d['vor']['fax'] : ''], false, $suche) . self::antwortweg((string)($e['antwortweg'] ?? '')) . self::anschriftFeld((string)($e['anschrift'] ?? '')) . ($ent = $e && ($e['symbol'] === 'pflegeheim' || Verzeichnis::bewohner((int)$e['rid'])) ? $this->entfernung($e, (string)$e['anschrift']) : '') . V::input('notiz', 'Bemerkung', 'text', (string)($e['notiz'] ?? ''), 'maxlength="200"')
            . '<button class="primary">Speichern</button>', '', 'vz-form') . (str_contains($ent, 'ent-form') ? EntfernungSeite::formular($this->csrf, 'r' . (int)$e['rid']) : '');
        if ($e && !$e['bereiche']) $o .= '<p class="muted small">Mehrere Wohnbereiche, Stationen oder Stockwerke mit eigenen Nummern? Mit dem „+“ oben einen Bereich hinzufügen.</p>';
        return $o . ($e ? '<div class="vz-reihe">' . $this->loeschen($e, 'fest') . '</div>' : '') . '</section>' . ($e ? ($e['symbol'] === 'pflegeheim' || Verzeichnis::bewohner((int)$e['rid']) ? $this->daten()->heim($e) : '') . $this->bewohner($e) : '');
    }

    /** Luftlinie und Wegegeldzone unter der Anschrift (gespeicherter Stand; Heimpatient: Anschrift des Heims). */
    private function entfernung(?array $e, string $anschrift): string { return $e && $this->entfernung ? ($this->entfernung)($anschrift, (string)$e['versicherung']) : ''; }

    private static function anschriftFeld(string $wert, string $klasse = ''): string {
        return '<label' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '>Anschrift<textarea name="anschrift" rows="2" maxlength="' . Verzeichnis::ANSCHRIFT_MAX . '" placeholder="Musterstraße 1&#10;12345 Musterstadt">' . V::h($wert) . '</textarea></label>';
    }

    /** Wohnbereiche zur Auswahl, je Heim eine Gruppe; core.js zeigt nur die des gewählten Heims, der Server prüft es beim Speichern. */
    private static function bereichWahl(array $heime, int $an): string {
        $o = '<select name="heim_bereich" data-vz-hb><option value="0">Nicht angegeben</option>';
        foreach ($heime as $h) {
            if (!$h['bereiche']) continue;
            $o .= '<optgroup label="' . V::h($h['name']) . '" data-heim="' . $h['rid'] . '">';
            foreach ($h['bereiche'] as $b) $o .= '<option value="' . $b['bid'] . '"' . ($b['bid'] === $an ? ' selected' : '') . '>' . V::h($b['name']) . '</option>';
            $o .= '</optgroup>';
        }
        return $o . '</select>';
    }

    /**
     * „Wohnt“ am Patienten (Vorgabe des Nutzers: ein Klick, dann erweiterte Auswahl; „Pflegeheim“ war bis 24.12.2026 der Haken „Heimpatient“). Aufgeklappt wird nur per CSS (:has), gespeichert erst mit
     * „Speichern“; die eigene Anschrift ist im Heim ausgeblendet und bleibt erhalten.
     */
    private function heimTeil(?array $e): string {
        $heime = Verzeichnis::heime();
        $pflege = array_values(array_filter($heime, static fn(array $h): bool => $h['pflegeheim']));
        $an = (int)($e['heim'] ?? 0);
        $wahl = $an > 0 ? $an : (count($pflege) === 1 ? $pflege[0]['rid'] : 0);
        $opt = static function (array $liste) use ($wahl): string {
            return implode('', array_map(static fn(array $h): string => '<option value="' . $h['rid'] . '"' . ($h['rid'] === $wahl ? ' selected' : '') . '>' . V::h($h['name']) . '</option>', $liste));
        };
        $rest = $opt(array_values(array_filter($heime, static fn(array $h): bool => !$h['pflegeheim'])));
        $neu = '<a class="ziel" href="' . self::PFAD . '?art=fest&amp;neu=1&amp;symbol=pflegeheim">Heim anlegen</a>';
        $zimmer = V::input('zimmer', 'Zimmer', 'text', (string)($e['zimmer'] ?? ''), 'maxlength="' . Verzeichnis::ZIMMER_MAX . '" autocomplete="off" placeholder="z. B. 214"');
        return '<div class="vz-heim"><input type="hidden" name="heim_da" value="1"><input type="hidden" name="vorher_heim" value="' . V::h($an . '|' . (int)($e['heim_bereich'] ?? 0) . '|' . (string)($e['zimmer'] ?? '')) . '">' . $this->daten()->vorher($e) . $this->daten()->wohnform($e)
            . '<div class="vz-heimfelder">' . ($heime ? '<div class="vz-drei"><label>Heim<select name="heim" data-vz-hw><option value="0">Bitte wählen</option>' . $opt($pflege)
                . ($rest !== '' ? '<optgroup label="Andere feste Einträge">' . $rest . '</optgroup>' : '') . '</select></label><label>Wohnbereich' . self::bereichWahl($heime, (int)($e['heim_bereich'] ?? 0)) . '</label>' . $this->daten()->heimStock($e) . $zimmer . '</div>' : '')
            . '<p class="small">' . ($pflege ? 'Nicht in der Liste? ' : 'Noch kein Pflegeheim im Verzeichnis. ') . $neu . '</p></div><div class="vz-anschrift">' . self::anschriftFeld((string)($e['anschrift'] ?? '')) . $this->daten()->daheim($e) . '</div>' . BesuchsdatenSeite::stockListe() . '</div>';
    }

    /** Bewohner eines Pflegeheims (oder jedes festen Eintrags, der schon welche hat) und „Bewohner hinzufügen“ über die gemeinsame Suche (core.js). */
    private function bewohner(array $e): string {
        $liste = $this->daten()->ordnen((int)$e['rid'], Verzeichnis::bewohner((int)$e['rid']));
        if (!$liste && $e['symbol'] !== 'pflegeheim') return '';
        $o = '<section class="card" id="bewohner"><h2>' . V::icon('person') . ' Bewohner' . ($liste ? ' <span class="muted">(' . count($liste) . ')</span>' : '') . '</h2>';
        $zeilen = '';
        foreach ($liste as $b) {
            $wo = implode(' · ', array_filter([$b['bereich'], $b['stock'] ?? '', $b['zimmer'] !== '' ? 'Zi. ' . $b['zimmer'] : ''], 'strlen'));
            $zeilen .= '<a class="vz-zeile" href="' . V::h(self::uebersichtAdresse((int)$b['rid'])) . '"><span class="vz-z1"><strong>' . V::h(Verzeichnis::name($b)) . '</strong><small>' . V::h($wo) . '</small></span></a>';
        }
        $o .= $zeilen !== '' ? '<div class="vz-zeilen">' . $zeilen . '</div>' : '<p class="muted">Noch keine Bewohner eingetragen.</p>';
        $heim = ['rid' => (int)$e['rid'], 'name' => 'Wohnbereiche', 'bereiche' => array_map(static fn(array $b): array => ['bid' => (int)$b['bid'], 'name' => (string)$b['name']], $e['bereiche'])];
        return $o . $this->form('bewohner', '<input type="hidden" name="art" value="fest"><input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="patient" value="">'
            . '<label>Bewohner hinzufügen<input type="search" data-vz-bsuche maxlength="100" placeholder="Patient suchen"></label>'
            . '<div data-vz-bdaten hidden><p><strong data-vz-bname></strong></p><div class="vz-zwei">' . ($heim['bereiche'] ? '<label>Wohnbereich' . self::bereichWahl([$heim], 0) . '</label>' : '')
            . V::input('zimmer', 'Zimmer', 'text', '', 'maxlength="' . Verzeichnis::ZIMMER_MAX . '" autocomplete="off" placeholder="z. B. 214"') . '</div><button class="primary">Hinzufügen</button></div>', ' data-vz-bewohner', 'vz-form') . '</section>';
    }

    /** Ein Bereich einer Einrichtung (eigener kleiner Eintrag mit Kurzname, Nummern, Adressen und Bemerkung). */
    private function bereich(array $e, int $bid, array $d): string {
        $b = null;
        foreach ($e['bereiche'] as $x) if ((int)$x['bid'] === $bid) $b = $x;
        $zurueck = self::adresse($d, ['id' => (int)$e['rid']]);
        $o = '<section class="card"><div class="kartenkopf"><h2>' . ($b ? self::symbol((string)$b['symbol']) . V::h((string)$b['name']) : 'Neuer Bereich') . '</h2>'
            . ($b ? $this->kimSchreiben((int)$e['rid'], $b) : '') . '<a class="vz-gehoert" href="' . $zurueck . '">gehört zu: ' . V::h(Verzeichnis::name($e)) . '</a></div>';
        if ($bid > 0 && !$b) return $o . '<p class="muted">Diesen Bereich gibt es nicht mehr.</p></section>';
        $o .= $this->form('bereich-speichern', '<input type="hidden" name="art" value="fest"><input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="bid" value="' . (int)($b['bid'] ?? 0) . '"><div class="vz-zwei">'
            . V::input('name', 'Bereich', 'text', (string)($b['name'] ?? ''), 'maxlength="60" required placeholder="z. B. Wohnbereich 1"')
            . '<label>Kurzname' . V::hilfe('Kurze Form für die Benennung, z. B. „WB 1“. Sie steht hinter dem Kurznamen der Einrichtung: „' . Verzeichnis::benennung($e) . ' WB 1“.')
            . '<input type="text" name="kurz" maxlength="30" value="' . V::h((string)($b['kurz'] ?? '')) . '" placeholder="z. B. WB 1"></label></div>'
            . self::symbolWahl((string)($b['symbol'] ?? ''), true) . $this->daten()->bereich($b)
            . self::wegeFelder($b ?? [], true, ($b ? ['rid' => (int)$e['rid'], 'bid' => (int)$b['bid']] : []) + ['name' => (string)$e['nachname']] + self::kimOrt((string)$e['anschrift'])) . V::input('notiz', 'Bemerkung', 'text', (string)($b['notiz'] ?? ''), 'maxlength="200"')
            . '<button class="primary">' . ($b ? 'Speichern' : 'Hinzufügen') . '</button> <a class="button secondary" href="' . $zurueck . '">Abbrechen</a>', '', 'vz-form');
        if ($b) $o .= '<div class="vz-reihe">' . $this->form('bereich-loeschen', '<input type="hidden" name="art" value="fest"><input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="bid" value="' . (int)$b['bid'] . '">'
            . '<button class="ib rot" title="Bereich löschen" aria-label="Bereich löschen" data-loeschen="Bereich löschen?">' . V::icon('loeschen') . '</button>', '', 'inline') . '</div>';
        return $o . '</section>';
    }

    /** Auswahl als Knopfreihe (Radios). */
    private static function seg(string $name, array $werte, string $an, string $attr = ''): string {
        $o = '<div class="vz-seg" role="radiogroup">';
        foreach ($werte as $w => $text) $o .= '<label><input type="radio" name="' . $name . '" value="' . V::h((string)$w) . '"' . ((string)$w === $an ? ' checked' : '') . $attr . '><span>' . V::h($text) . '</span></label>';
        return $o . '</div>';
    }

    /** Kein Patient geöffnet: leere Karte an derselben Stelle, damit Liste und Eintrag beim Öffnen möglichst wenig rutschen (am Handy unsichtbar, dort steht nur die Liste). */
    private static function leereKarte(): string {
        return '<div class="patient-karte vz-ohne"><div class="pk-marke neutral">' . V::icon('person') . '<span>Patient</span></div><div class="pk-text"><strong>Kein Patient gewählt</strong></div></div>';
    }

    /** Der geöffnete Patient als Kopf der Seite. */
    private function karte(array $e, array $d): string {
        $quelle = $e['quelle'] === 't2med' ? ['buch', 'T2med-Liste'] : ['neutral', 'Von Hand'];
        // Einen Patienten im Verzeichnis öffnen wählt ihn für alle Module dieses Tabs (core.js, data-ph-oeffnet); die Mülltonne nimmt nur die Wahl zurück.
        $tab = (string)$e['geburt'] !== '' ? ' data-ph-oeffnet="' . V::h((string)json_encode(['quelle' => (string)$e['nummer'] !== '' ? 'telefonbuch' : 'hand', 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'],
            'geburtsdatum' => (string)$e['geburt'], 'nummer' => (string)$e['nummer'], 'geschlecht' => (string)$e['geschlecht']], JSON_UNESCAPED_UNICODE)) . '"' : '';
        // „Daten prüfen“, Übersicht und Versicherung kommen aus der gemeinsamen Patientenkarte (core.js); Wünsche und Einwilligungen stehen hier schon darunter.
        $marke = Web::moduleCsrf($this->csrf, 'core');
        $wer = Symbole::karteWer(['vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'nummer' => (string)$e['nummer'], 'geburtsdatum' => (string)$e['geburt'],
            'ohne' => ['offen', 'notiz', 'aendern', 'einwilligung', 'anrufen', 'sms', 'auskunft']], 'core', $marke);
        return '<div class="pk-platz"><div class="patient-karte"' . $tab . $wer . '><div class="pk-marke ' . $quelle[0] . '">' . V::icon($e['quelle'] === 't2med' ? 'adressbuch' : 'person') . '<span>' . $quelle[1] . '</span></div>'
            . '<div class="pk-text"><strong>' . V::h(Verzeichnis::name($e)) . '</strong><span>' . V::h(implode(' · ', array_filter([
                $e['geburt'] !== '' ? 'geb. ' . self::datum((string)$e['geburt']) : '', $e['gestorben'] !== '' ? 'verstorben ' . self::datum((string)$e['gestorben']) : '', $e['nummer'] !== '' ? 'Nr. ' . $e['nummer'] : 'ohne Patientennummer',
                (int)$e['hand'] === 1 ? 'hier geändert' : '']))) . '</span></div>'
            . '<div class="pk-knoepfe">' . ($wer !== '' ? '' : '<a class="button secondary pk-knopf" href="' . V::h(self::uebersichtAdresse((int)$e['rid'])) . '" title="Übersicht des Patienten">' . V::icon('verlauf') . '<span>Übersicht</span></a>') . '<button type="button" class="pk-knopf pk-weg pk-symbol" data-ph-weg="' . self::adresse($d) . '" title="Patient entfernen (der Eintrag im Verzeichnis bleibt)" aria-label="Patient entfernen">' . V::icon('loeschen') . '</button></div></div></div>'
            // Über den Stift einer Patientenleiste hierher gekommen: core.js zeigt den Weg zurück
            . '<a class="pu-zurueck" data-ph-rueck="' . (int)$e['rid'] . '" href="' . self::PFAD . '" hidden>' . V::icon('zurueck') . '<span>Zurück</span></a>';
    }

    private function patient(?array $e, array $d): string {
        $o = '';
        if ($e && $e['gestorben'] !== '') $o .= '<div class="vz-mail err" id="verstorben"><p><strong>Verstorben am ' . self::datum((string)$e['gestorben']) . '.</strong> Es gehen keine Erinnerung, kein Versand und kein Anruf von selbst hinaus. Stimmt das nicht, unten das Sterbedatum leeren.</p></div>';
        if ($e) $o .= $this->fremdes($e) . $this->stimmt($e);
        $t2 = $e && $e['quelle'] === 't2med';
        $nr = (string)($e['nummer'] ?? '');
        $nrFeld = '<label>Patientennummer (T2med)<input type="text" name="nummer" maxlength="12" inputmode="numeric" value="' . V::h($nr) . '"' . ($t2 ? ' readonly data-vz-nr' : '') . '></label>';
        if ($t2) $nrFeld .= '<details class="vz-nr-aendern"><summary>Patientennummer ändern …</summary><p class="warn-text">' . V::icon('warnung')
            . 'Die Nummer kommt aus T2med und entscheidet, zu welchem Patienten in T2med Dokumente, Einträge und „Akte öffnen“ gehören. Ändern Sie sie nur, wenn sie in T2med auch so lautet.</p>'
            . V::checkbox('nummer_aendern', '1', 'Ich habe die Nummer in T2med geprüft – ändern erlauben', false) . '</details>';
        $handyVorschlag = $e && $e['handy'] === '' ? Verzeichnis::handyVon($e) : '';
        $o .= '<section class="card"><h2>' . V::icon('person') . ' ' . ($e ? 'Patient' : 'Neuer Patient') . '</h2>' . $this->form('speichern', '<input type="hidden" name="art" value="patient"><input type="hidden" name="rid" value="' . (int)($e['rid'] ?? 0) . '">'
            . '<div class="vz-zwei">' . V::input('vorname', 'Vorname', 'text', (string)($e['vorname'] ?? ''), 'maxlength="80"') . V::input('nachname', 'Nachname', 'text', (string)($e['nachname'] ?? ''), 'maxlength="80" required')
            . V::input('geburt', 'Geburtsdatum', 'text', self::datum((string)($e['geburt'] ?? '')), 'maxlength="10" placeholder="TT.MM.JJJJ" inputmode="numeric"') . '<div>' . $nrFeld . '</div>'
            . '<div><span class="vz-wt">Geschlecht ' . V::hilfe('Kommt beim Einlesen aus der Spalte „Geschlecht“ der Liste aus T2med. Von Hand gewählt bleibt es auch danach so. Der Fragebogen zeigt damit die passenden Fragen, die Unterschrift die passende Anrede.') . '</span>'
            . self::seg('geschlecht', Verzeichnis::GESCHLECHT, (string)($e['geschlecht'] ?? '')) . ($e ? self::her($e, 'geschlecht') : '') . '</div>'
            . '<div><span class="vz-wt">Versicherung ' . V::hilfe('Damit bekommt der Patient die passenden Fragen im Fragebogen, und bei „Privat“ fragt Praxisherz nach der Abrechnung über die PVS. Bei „Nicht festgelegt“ fragt der Aufnahmebogen den Patienten selbst; seine Antwort steht danach hier.') . '</span>'
            . self::seg('versicherung', Verzeichnis::VERSICHERUNG, (string)($e['versicherung'] ?? '')) . ($e ? self::her($e, 'versicherung') : '') . $this->daten()->teilnahme($e) . $this->daten()->hzv($e) . '</div>'
            . ($e ? $this->sterbedatum($e) . self::weg($e) : '') . '</div>'
            . '<h4>Kontakt</h4><div class="vz-zwei"><div><label>Handy (für SMS)<input type="tel" name="handy" id="vz-handy" maxlength="40" value="' . V::h((string)($e['handy'] ?? '')) . '" placeholder="' . V::h($handyVorschlag !== '' ? $handyVorschlag . ' (aus den Telefonnummern)' : '0170 1234567') . '"></label>' . ($e ? self::her($e, 'handy') : '') . '</div>'
            . '<div><label>E-Mail<input type="email" name="email" maxlength="' . Verzeichnis::EMAIL_MAX . '" value="' . V::h((string)($e['email'] ?? '')) . '" placeholder="name@example.org" autocomplete="off"></label>' . ($e ? self::her($e, 'email') : '') . '</div></div>'
            . self::nummernFelder($e['nummern'] ?? []) . $this->heimTeil($e) . ($ent = $this->entfernung($e, $e ? Verzeichnis::anschriftVon($e) : ''))
            . V::input('notiz', 'Bemerkung', 'text', (string)($e['notiz'] ?? ''), 'maxlength="200"') . $this->daten()->gesundheit($e)
            . '<button class="primary">Speichern</button>', ' id="vz-haupt"', 'vz-form') . (str_contains($ent, 'ent-form') ? EntfernungSeite::formular($this->csrf, 'r' . (int)$e['rid']) : '') . '</section>' . $this->wuensche($e);
        if (!$e) return $o;
        $o .= Auskunft::karte($e, $this->csrf, (bool)($d['pad'] ?? false), (int)($d['auskunft'] ?? 0), $d['auskunft_eingabe'] ?? null);
        $verlauf = '';
        foreach ($d['verlauf'] as $v) $verlauf .= '<li><span class="muted">' . V::h(date('d.m.Y H:i', (int)$v['zeit'])) . '</span> ' . V::h((string)$v['text']) . ((string)$v['wer'] !== '' ? ' <span class="muted">· ' . V::h((string)$v['wer']) . '</span>' : '') . '</li>';
        $o .= '<details class="fold"><summary>Verlauf</summary>' . ($verlauf !== '' ? '<ul class="vz-verlauf">' . $verlauf . '</ul>' : '<p class="muted">Noch keine Änderungen.</p>') . '</details>';
        return $o . '<div class="vz-reihe">' . $this->loeschen($e, 'patient') . '</div>';
    }

    /** Bundesland der Praxis (Öffnungszeiten → Feiertage) für die Auswahl der HZV-Verträge, '' = nicht gewählt */
    public string $land = '';
    /** @var ?\Closure(int): array Angaben zur HZV aus Besuchsdaten */
    public ?\Closure $teilnahme = null;
    /** Vertretungspatient: Knopf mit Rückfrage bzw. Hinweis mit „Zurücknehmen“, darunter „HZV bei anderem Arzt“. Entscheidet Verzeichnis::vertretung(), nie der HZV-Stand; der ist nur vorbelegt. */
    private function vertretung(array $e): string {
        $a = $this->teilnahme ? ($this->teilnahme)((int)$e['rid']) : [];
        [$wert, $ab] = Verzeichnis::vertretungHzv($e);
        $hzv = ['wert' => $wert, 'ab' => $ab, 'q' => Verzeichnis::quartal(), 'vertraege' => Verzeichnis::HZV_VERTRAEGE[$this->land] ?? []] + Verzeichnis::hzvLaut($a, (string)$e['versicherung']);
        if (!$hzv['vertraege'] && $wert === '' && $hzv['erkannt'][0] === '') $hzv = null;      // andere Bundesländer: keine Verträge zum Auswählen
        return Symbole::vertretung(Verzeichnis::vertretung($e), fn(string $wert, string $knopf): string => $this->form('vertretung', '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="an" value="' . $wert . '">' . $knopf), $hzv);
    }

    /** „Nicht mehr bei uns“ von Hand; ein Pin aus T2med steht daneben und verschwindet nur dort */
    private static function weg(array $e): string {
        $w = (string)($e['weg'] ?? ''); $pin = in_array($w, ['pin', 'beide'], true);
        return '<div class="vz-weg"><input type="hidden" name="weg_da" value="1"><div class="hilfe-zeile">' . V::checkbox('weg', '1', 'Nicht mehr bei uns', in_array($w, ['hand', 'beide'], true))
            . V::hilfe("Der Patient kommt dann in keinen Recall, auf keine Anrufliste und in keine Liste mit möglichen Leistungen.\n\nVereinbarte Termine, Rechnungen und Befunde gehen weiter.") . '</div>'
            . '<p class="muted small">' . (Verzeichnis::vertretung($e) ? 'Ist als Vertretungspatient markiert.' : 'Kommt nur zur Vertretung?') . ' <a href="' . V::h(self::uebersichtAdresse((int)$e['rid'])) . '">' . (Verzeichnis::vertretung($e) ? 'In der Übersicht zurücknehmen' : 'In der Übersicht markieren') . '</a></p>'
            . ($pin ? '<p class="muted small">Auch wegen eines Pins in T2med. Verschwindet der Pin dort, endet das hier mit der nächsten Sicherung.</p>' : '') . '</div>';
    }

    /** Sterbedatum: gesetzt sperrt es jeden Weg von selbst (Verzeichnis::fremderKontakt). */
    private function sterbedatum(array $e): string {
        $tag = self::datum((string)$e['gestorben']);
        return '<div>' . V::input('gestorben', 'Sterbedatum', 'text', $tag, 'maxlength="10" placeholder="TT.MM.JJJJ" inputmode="numeric" autocomplete="off"') . '<input type="hidden" name="vorher_gestorben" value="' . V::h($tag) . '">' . self::her($e, 'gestorben') . '</div>';
    }

    /** Hinweis: Beim Patienten steht die Nummer oder Adresse eines Heims oder einer Auskunftsperson. Alle Wege hinaus richten sich danach (Verzeichnis::fremderKontakt). */
    private function fremdes(array $e): string {
        $o = '';
        foreach (Verzeichnis::fremdeKontakte($e) as $f) $o .= '<div class="vz-mail' . ($f['fest'] || $f['widerrufen'] ? ' err' : '') . '"' . ($o === '' ? ' id="fremd"' : '') . '><p><strong>' . V::h($f['satz']) . '</strong> ' . V::h($f['wert'] . ($f['fest'] || $f['widerrufen']
            ? ' ist hier eingetragen. Von selbst geht dorthin nichts, vor jeder Nachricht wird gefragt.' : ' ist hier auch als seine eigene eingetragen.')) . '</p><div class="vz-reihe">'
            . $this->form('fremd-entfernen', '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="wert" value="' . V::h($f['wert']) . '"><button class="secondary" title="Nur beim Patienten entfernen" data-loeschen="Beim Patienten entfernen?">Entfernen</button>', '', 'inline') . '</div></div>';
        return $o;
    }

    /**
     * Karte „Wünsche und Einwilligungen“ (Wahl des Nutzers 23.12.2026): was der Patient möchte und ob er dafür unterschrieben hat, in einer Liste. Die Felder
     * gehören zum Formular des Patienten darüber (form="vz-haupt"); oben steht einmal, wie es um den Versand per E-Mail steht. $e = null: neuer Patient.
     */
    private function wuensche(?array $e): string {
        $attr = ' form="vz-haupt"';
        $feld = static fn(string $f): string => (string)($e[$f] ?? '');
        $zeile = static fn(string $name, string $mitte, string $rechts = '', string $klasse = ''): string => '<div class="vz-einw' . $klasse . '"><h4>' . $name . '</h4><div>' . $mitte . '</div><div class="vz-reihe">' . $rechts . '</div></div>';
        $vorher = '';
        foreach (['rechnung', 'dokumente', 'passwort', 'antwortweg'] as $f) $vorher .= '<input type="hidden" name="vorher_' . $f . '" value="' . V::h($feld($f)) . '"' . $attr . '>';
        // Ohne Festlegung gilt der Standard: Passwort per SMS, wenn eine Handynummer da ist
        $passwort = $feld('passwort') === '' && $e && Verzeichnis::handyVon($e) !== '' ? 'sms' : $feld('passwort');
        $vorgabe = Verzeichnis::antwortVorgabe();
        $o = '<section class="card" id="einwilligungen"><h3>Wünsche und Einwilligungen</h3>' . ($e ? $this->mailStand($e) : '') . $vorher
            . $zeile('Dokumente', self::seg('dokumente', ['' => 'Offen', 'nein' => 'Nur in der Praxis', 'mail' => 'E-Mail'], $feld('dokumente'), $attr))
            . $zeile('Rechnungen', self::seg('rechnung', ['' => 'Offen', 'post' => 'Post', 'postdup' => 'Post + Duplikat', 'mail' => 'E-Mail'], $feld('rechnung'), $attr))
            . $zeile('Antworten ' . V::hilfe('So antwortet die Praxis diesem Patienten am liebsten. Der Weg ist beim Antworten vorgewählt, ein anderer bleibt einen Klick daneben. ' . ($vorgabe !== '' ? 'Die Voreinstellung steht unter Praxis → Verzeichnis → Antworten an Patienten.' : '„Automatisch“ nimmt, was hinterlegt ist.') . ' Eine Einwilligung ersetzt das nicht.'), self::seg('antwortweg', ($vorgabe !== '' ? ['' => 'Voreinstellung (' . Verzeichnis::ANTWORTWEG['patient'][$vorgabe] . ')'] : []) + Verzeichnis::ANTWORTWEG['patient'], $feld('antwortweg'), $attr)
                . self::wegFehlt(['sms' => ['handy tel[]', 'keine Handynummer'], 'mail' => ['email', 'keine E-Mail-Adresse'], 'telefon' => ['handy tel[]', 'keine Telefonnummer']]))
            . $zeile('Passwort der E-Mail', self::seg('passwort', ['sms' => 'Per SMS', 'geb' => 'Geburtsdatum'], $passwort, $attr), $feld('passwort') === '' && $passwort !== '' ? '<small class="muted">Standard</small>' : '', ' vz-passwort');
        $einw = $e ? Verzeichnis::einwilligungen($e) : [];
        foreach (['sms' => 'SMS', 'erinnerung' => 'Erinnerungen'] as $art => $name) {
            $a = $einw[$art] ?? ['stand' => '', 'quelle' => '', 'zeit' => 0, 'schriftlich' => false, 'wer' => ''];
            $rechts = $a['stand'] === '' ? '' : '<span class="tag ' . ($a['stand'] === 'ja' ? 'ok' : 'err') . '"' . ($a['wer'] !== '' ? ' title="vermerkt von ' . V::h($a['wer']) . '"' : '') . '>'
                . V::h(($a['schriftlich'] ? 'Unterschrieben' : (Verzeichnis::EINW_QUELLE[$a['quelle']] ?? '?')) . ', ' . date('d.m.Y', $a['zeit'])) . '</span>';
            $o .= $zeile($name, '<input type="hidden" name="vorher_einw_' . $art . '" value="' . V::h($a['stand']) . '"' . $attr . '>' . self::seg('einw_' . $art, ['' => 'Offen', 'ja' => 'Ja', 'nein' => 'Nein'], $a['stand'], $attr), $rechts);
        }
        if ($e && Verzeichnis::abrechnungGefragt($e)) $o .= $this->pvs($e, $einw['abrechnung'], $zeile);
        if ($e) {
            $g = PatientenKarte::geprueft($e);
            $o .= $zeile('Daten geprüft', $g['nie'] ? '<span class="tag' . ($g['stufe'] !== '' ? ' warn' : '') . '">Noch nie</span>'
                    : '<span class="tag ' . $g['stufe'] . '">' . ($g['stufe'] === 'ok' ? 'Aktuell' : 'Wieder prüfen') . '</span> Zuletzt am ' . date('d.m.Y, H:i', $g['zeit']) . ' (' . V::h(Verzeichnis::EINW_QUELLE[$e['geprueft_quelle']] ?? '?') . ')',
                $this->form('geprueft', '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><button class="secondary" title="Handynummer und E-Mail mit dem Patienten durchgegangen">Heute geprüft</button>', '', 'inline'));
        }
        return $o . '<p class="vz-reihe vz-fuss"><button' . $attr . ' class="' . ($e ? 'secondary' : 'primary') . '">Speichern</button>' . ($e ? self::her($e, 'wunsch') : '') . '</p></section>';
    }

    /** Abrechnung über die PVS (nur Privatversicherte): nie mündlich, nur Unterschrift oder unterschriebenes Papier. */
    private function pvs(array $e, array $a, \Closure $zeile): string {
        $f = '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '"><input type="hidden" name="fuer" value="abrechnung">';
        $quelle = Verzeichnis::EINW_QUELLE[$a['quelle']] ?? '?';
        [$stufe, $marke, $text] = match ($a['stand']) {
            'ja' => ['ok', 'Ja', ($a['quelle'] === 'hand' ? 'Liegt unterschrieben vor' : $quelle) . ', seit ' . date('d.m.Y', $a['zeit']) . (!$a['schriftlich'] && $a['wer'] !== '' ? ', vermerkt von ' . $a['wer'] : '')],
            'nein' => ['err', 'Nein', $quelle . ', seit ' . date('d.m.Y', $a['zeit'])],
            default => ['warn', 'Offen', 'Noch nicht gefragt'],
        };
        $k = '';
        if ($a['stand'] !== 'ja') $k .= $this->form('einwilligung', $f . '<input type="hidden" name="stand" value="ja"><input type="hidden" name="quelle" value="hand"><button class="secondary" data-frage="Unterschrift liegt vor?">Liegt unterschrieben vor</button>', '', 'inline');
        if ($a['stand'] !== 'nein') $k .= $this->form('einwilligung', $f . '<input type="hidden" name="stand" value="nein"><input type="hidden" name="quelle" value="hand"><button class="secondary"' . ($a['stand'] === 'ja' ? ' data-frage="Wirklich widerrufen?">Widerrufen' : '>Abgelehnt') . '</button>', '', 'inline');
        if ($a['stand'] !== '') $k .= $this->form('einwilligung', $f . '<input type="hidden" name="stand" value=""><input type="hidden" name="quelle" value="hand"><button class="secondary" data-frage="Zurücksetzen?">Zurücksetzen</button>', '', 'inline');
        return $zeile(V::h(Verzeichnis::EINW_ARTEN['abrechnung'][1]), '<span class="tag ' . $stufe . '">' . $marke . '</span> ' . V::h($text), $k);
    }

    /** Einmal für Dokumente und Rechnungen: Darf per E-Mail verschickt werden, und was ist der nächste Schritt? */
    private function mailStand(array $e): string {
        $rid = '<input type="hidden" name="rid" value="' . (int)$e['rid'] . '">';
        $stand = (string)$e['einw'];
        $am = date('d.m.Y', (int)$e['einw_zeit']);
        $kann = Verzeichnis::eigenerKontakt($e);
        $kontakt = $kann !== ['email' => '', 'handy' => ''];
        $schriftlich = Verzeichnis::ohneRueckfrage($e);
        $bis = 'Bis zur Unterschrift fragt Praxisherz vor jedem Versand nach.';
        [$klasse, $titel, $text] = match (true) {
            $schriftlich => ['ok', 'E-Mail erlaubt', 'Unterschrieben am ' . $am . ' (' . Verzeichnis::EINW_QUELLE[$e['einw_quelle']] . '). E-Mails gehen ohne Rückfrage.'],
            $stand === 'nein' => ['err', 'E-Mail abgelehnt', (Verzeichnis::EINW_QUELLE[$e['einw_quelle']] ?? '?') . ' am ' . $am . '.'],
            $stand === 'geschickt' => ['warn', 'Unterschrift fehlt', 'Fragebogen am ' . $am . ' geschickt, noch nicht ausgefüllt.'],
            $stand === 'ja' => ['warn', 'Unterschrift fehlt', 'E-Mail nur mündlich erlaubt am ' . $am . ((string)$e['einw_wer'] !== '' ? ', vermerkt von ' . $e['einw_wer'] : '') . '. ' . $bis],
            in_array('mail', [(string)$e['rechnung'], (string)$e['dokumente']], true) => ['warn', 'E-Mail gewählt, Unterschrift fehlt', $bis],
            default => ['warn', 'Noch offen', $kontakt ? 'Der Patient hat dem Versand per E-Mail noch nicht zugestimmt.' : 'Für E-Mail und SMS bitte zuerst E-Mail-Adresse oder Handynummer eintragen.'],
        };
        $k = ''; $mehr = '';
        if ((int)($e['anfrage'] ?? 0) > 0) {
            $rest = Verzeichnis::anfrageRest($e);
            if ($rest > 0) $mehr = $this->form('anfordern-zurueck', $rid . '<span>Fragebogen wird gleich verschickt.</span><button class="secondary mit-icon">' . V::icon('zurueck') . 'Rückgängig</button>', ' data-nicht-merken data-rueck="' . $rest . '"', 'rueck');
            $mehr .= '<p><span class="tag warn">Angefordert</span> Fragebogen zur Einwilligung am ' . date('d.m.Y H:i', (int)$e['anfrage']) . ' angefordert – das Modul Fragebogen schickt ihn in der nächsten Minute.</p>';
        } elseif (!$schriftlich) {
            if ((string)($e['anfrage_stand'] ?? '') !== '') $mehr = '<p class="error">Fragebogen nicht geschickt: ' . V::h(Verzeichnis::ANFRAGE_GRUND[$e['anfrage_stand']] ?? 'unbekannter Grund') . '.</p>';
            if ($this->fragebogen && $kontakt) $k .= $this->form('anfordern', $rid . '<button class="primary mit-icon" title="Geht ' . ($kann['email'] !== '' ? 'per E-Mail' : 'per SMS') . ' an den Patienten; er wählt dort und unterschreibt">' . V::icon('mail') . 'Fragebogen schicken</button>', '', 'inline');
        }
        if (Verzeichnis::allesMuendlichFelder($e)) $k .= '<button class="secondary" form="vz-haupt" name="alles" value="1" title="Setzt alles Offene auf Ja: E-Mail, SMS, Erinnerungen, Rechnungen und Dokumente per E-Mail">Allem mündlich zugestimmt</button>';
        $setzen = fn(string $wert, string $wort, string $frage): string => $this->form('einwilligung', $rid . '<input type="hidden" name="stand" value="' . $wert . '"><input type="hidden" name="quelle" value="hand"><button class="secondary"' . ($frage !== '' ? ' data-frage="' . $frage . '"' : '') . '>' . $wort . '</button>', '', 'inline');
        $k .= match ($stand) { 'ja' => $setzen('nein', 'Widerrufen', 'Wirklich widerrufen?'), 'nein' => $setzen('', 'Zurücksetzen', 'Einwilligung zurücksetzen?'), default => $setzen('nein', 'Abgelehnt', '') };
        return '<div class="vz-mail ' . $klasse . '"><p><strong>' . V::h($titel) . '.</strong> ' . V::h($text) . '</p><div class="vz-reihe">' . $k . '</div></div>' . ($mehr !== '' ? '<div class="vz-mail-mehr">' . $mehr . '</div>' : '');
    }

    /** Liste aus T2med einlesen: Datei wählen (Hochladen in Teilen über core.js, [data-vz-ablage]). */
    public function einlesen(array $st): string {
        $weg = ' <a href="' . VerzeichnisAbgleichSeite::HIER . '">' . ($this->abgleich === '' ? 'Dort einschalten' : 'Dort ansehen') . '</a>';
        return '<section class="card" id="abgleich"><h3>Von selbst abgleichen</h3>' . V::quellen('sicherung') . '<p>' . match ($this->abgleich) {
                'nachts' => '<span class="tag ok">an</span> Das Verzeichnis gleicht sich jede Nacht von selbst ab. Listen müssen Sie nicht mehr einlesen.',
                'an' => '<span class="tag ok">an</span> Der T2med-Server liefert nach jeder Sicherung. Übernommen wird, was ein Admin bestätigt.',
                default => '<span class="tag opt">aus</span> Praxisherz kann das Verzeichnis nachts aus der Datensicherung von T2med abgleichen. Dann brauchen Sie die Listen unten nicht.' } . ($this->admin ? $weg : ' Einstellen kann das ein Admin unter Einrichtung → T2med → Zahlen aus T2med.') . '</p></section>'
            . '<section class="card"><h3>Liste aus T2med einlesen</h3>' . V::quellen('datei')
            . '<ol><li>In T2med die Patientensuche so einstellen, dass sie alle Patienten zeigt, und das Ergebnis als Liste (CSV) ausgeben.</li>'
            . '<li>Die Datei hier auswählen oder auf die Fläche ziehen. Praxisherz zeigt zuerst, was sich ändern würde – eingelesen wird erst nach Ihrer Bestätigung.</li></ol>'
            . $this->ablage('einlesen', 'Auch große Listen (80 000 Patienten und mehr, bis ' . intdiv(Verzeichnis::IMPORT_MAX, 1_000_000) . ' MB).')
            . '<p class="muted">Gebraucht werden die Spalten Patientennummer, Vorname, Nachname, Geburtsdatum, Geschlecht, „E-Mail“ und „Telefon (…)“ – in der Patientensuche von T2med vor dem Ausgeben einblenden. Alles andere in der Datei wird nicht gespeichert; '
            . 'die Datei selbst wird nach dem Einlesen gelöscht. Die Nummern bleiben, wie sie in T2med stehen.'
            . ($st['datei'] > 1 ? ' Zuletzt eingelesen am ' . date('d.m.Y, H:i', $st['datei']) . ' Uhr.' : '') . '</p></section>'
            . '<section class="card" id="privat"><h3>Privatpatienten und HZV-Patienten markieren</h3>' . V::quellen('datei')
            . '<ol><li>In T2med eine Patientensuche anlegen, die nur diese Patienten zeigt, und das Ergebnis als Liste (CSV) ausgeben. Die Spalte „Patientennummer“ genügt, besser auch „Geburtsdatum“.</li>'
            . '<li>Die Datei auf die passende Fläche ziehen oder dort auswählen. Zuerst kommt eine Übersicht, markiert wird erst nach Ihrer Bestätigung.</li></ol><div class="form-zwei">'
            . '<div data-vz-feld><h4>Privat</h4>' . $this->ablage('privat', 'Alle in dieser Liste bekommen „Privat“. Sonst ändert sich nichts.') . '</div>'
            . '<div id="hzv" data-vz-feld><h4>HZV</h4>' . $this->ablage('hzv', 'Alle in dieser Liste bekommen „HZV“. Sonst ändert sich nichts.') . '</div></div></section>';
    }

    /** Fläche zum Hochladen in Teilen (core.js, [data-vz-ablage]); $ziel = Route unter PFAD. */
    private function ablage(string $ziel, string $hinweis): string {
        return '<div class="vz-ablage" data-vz-ablage data-ziel="' . self::PFAD . '/' . $ziel . '" data-weiter="' . self::PFAD . '?ansicht=pruefen" data-csrf="' . V::h($this->csrf) . '" '
            . 'data-max="' . Verzeichnis::IMPORT_MAX . '" data-teil="' . Verzeichnis::TEIL_MAX . '"><p><strong>Datei hierher ziehen</strong> oder</p>'
            . '<p><button type="button" class="primary" data-vz-wahl>Datei auswählen</button><input type="file" data-vz-datei accept=".csv,.txt,text/csv,text/plain" hidden></p>'
            . '<p class="muted">' . V::h($hinweis) . '</p></div>'
            . '<div data-vz-lauf hidden><progress class="progress" data-vz-balken max="100" value="0"></progress><p data-vz-status role="status" aria-live="polite"></p></div>'
            . '<p class="error" data-vz-fehler role="alert" hidden></p>';
    }

    /** Vorschau der Liste der Privatpatienten bzw. HZV-Patienten (Verzeichnis::versListe). */
    public function pruefenVers(array $v): string {
        $zeile = static fn(string $marke, int $n, string $text, string $rechts) => $n === 0 ? '' : '<tr><td><span class="tag ' . $marke . '">' . self::zahl($n) . '</span></td><td>' . $text . '</td><td>' . $rechts . '</td></tr>';
        $wort = '„' . Verzeichnis::VERSICHERUNG[$v['ziel']] . '“';
        $o = '<section class="card"><h3>' . Verzeichnis::VERSLISTE[$v['ziel']] . ' markieren <span class="tag warn">Prüfen</span></h3><p class="muted">' . self::zahl($v['zeilen']) . ' Patienten in der Datei. Noch ist nichts geändert.</p><table class="vz-tab"><tbody>'
            . $zeile('ok', $v['neu'], 'noch ohne Angabe', 'bekommen ' . $wort);
        foreach ($v['geaendert'] as $bisher => $n) $o .= $zeile('warn', $n, 'hier bisher „' . (Verzeichnis::VERSICHERUNG[$bisher] ?? '?') . '“', 'werden auf ' . $wort . ' geändert');
        $o .= $zeile('', $v['schon'], 'schon ' . $wort, 'bleiben so') . $zeile('err', $v['privat'], 'hier „Privat“', 'werden ausgelassen, bitte von Hand prüfen')
            . $zeile('err', $v['andere'], 'hier mit anderem Geburtsdatum', 'werden ausgelassen, bitte von Hand prüfen') . $zeile('err', $v['fehlen'], 'nicht im Verzeichnis', 'werden ausgelassen – zuerst die ganze Liste einlesen (Praxis → Verzeichnis → Liste einlesen)')
            . $zeile('opt', $v['sonst'], 'hier ' . $wort . ', aber nicht in der Datei', 'bleiben ' . $wort) . '</tbody></table>';
        $neben = [];
        if ($v['verstorben'] > 0) $neben[] = self::zahl($v['verstorben']) . ' Verstorbene werden ausgelassen';
        if ($v['ohne_nummer'] > 0) $neben[] = self::zahl($v['ohne_nummer']) . ' Zeilen ohne Patientennummer werden ausgelassen';
        if ($neben) $o .= '<p class="muted">' . V::h(implode('. ', $neben)) . '.</p>';
        $summe = array_sum($v['geaendert']);
        foreach (['geaendert' => ['Bisher anders vermerkt', $summe], 'privat' => ['Hier „Privat“', $v['privat']], 'andere' => ['Anderes Geburtsdatum', $v['andere']], 'fehlen' => ['Nicht im Verzeichnis', $v['fehlen']]] as $art => [$titel, $zahl]) {
            if (!$v['liste'][$art]) continue;
            $o .= '<details class="how"><summary>' . $titel . ' ansehen</summary><ul class="vz-verlauf">';
            foreach ($v['liste'][$art] as $p) $o .= '<li>Nr. ' . V::h((string)$p['nummer']) . (trim($p['nachname'] . $p['vorname']) !== '' ? ' · ' . V::h(Verzeichnis::name($p)) : '') . '</li>';
            $o .= '</ul>' . ($zahl > count($v['liste'][$art]) ? '<p class="muted">Die ersten ' . count($v['liste'][$art]) . '.</p>' : '') . '</details>';
        }
        $n = $v['setzen'];
        return $o . '<form method="post" action="' . self::PFAD . '">' . V::csrf($this->csrf) . '<div class="vz-reihe">'
            . ($n > 0 ? '<button class="primary" type="submit" name="aktion" value="versliste-anwenden" data-wartet>' . ($n === 1 ? '1 Patienten' : self::zahl($n) . ' Patienten') . ' als ' . $wort . ' markieren</button>' : '<p>Es gibt nichts zu ändern.</p>')
            . '<button class="secondary" type="submit" name="aktion" value="import-abbrechen" formnovalidate>' . ($n > 0 ? 'Abbrechen' : 'Schließen') . '</button></div></form></section>';
    }

    /** Vergleich der hochgeladenen Liste mit dem Verzeichnis und die Entscheidung für alle abweichenden Einträge. */
    public function pruefen(array $v): string {
        $regel = Verzeichnis::regeln();
        $wahl = static fn(string $w, string $text) => '<label class="check"><input type="radio" name="wahl" value="' . $w . '" required' . ($regel['abweichend'] === $w ? ' checked' : '') . '> ' . $text . '</label>';
        $o = '<section class="card"><h3>Liste aus T2med einlesen <span class="tag warn">Prüfen</span></h3><p class="muted">' . self::zahl($v['zeilen']) . ' Patienten in der Datei. Noch ist nichts geändert.</p>';
        $zeile = static fn(string $marke, int $n, string $text, string $rechts = '') => '<tr><td><span class="tag ' . $marke . '">' . self::zahl($n) . '</span></td><td>' . $text . '</td><td>' . $rechts . '</td></tr>';
        $t = '<table class="vz-tab"><tbody>' . $zeile('ok', $v['neu'], 'neue Patienten', 'werden ergänzt') . $zeile('', $v['gleich'], 'unverändert') . $zeile('opt', $v['geaendert'], 'in T2med geändert', 'werden übernommen');
        // Nummer neu vergeben: Hier verschwinden Angaben, das soll vorher niemanden überraschen (eine Vorschau von vor dem Update kennt die Zahlen noch nicht)
        [$andere, $davon] = [(int)($v['andere'] ?? 0), (int)($v['andere_eigen'] ?? 0)];
        $weg = 'Alles zur früheren Person wird entfernt ' . V::hilfe('Kontaktdaten, Wünsche, Einwilligungen, Versicherung, Notizzettel, Auskunftspersonen, Heim und vorgemerkte Erinnerungen. So geht keine Post an die falsche Person. '
            . 'Ein neuer Nachname (Heirat) oder ein berichtigtes Geburtsdatum allein löscht nichts.');
        if ($andere > 0) $t .= $zeile('err', $andere, 'andere Person hinter derselben Patientennummer (Name und Geburtsdatum sind anders)', $weg);
        if ($v['abweichend'] > 0) $t .= $zeile('warn', $v['abweichend'], 'hier von Hand geändert und in T2med anders', '<span class="vz-wahl">'
            . $wahl('t2med', 'T2med übernehmen') . $wahl('hand', 'verwerfen (meine Fassung bleibt)')
            . $wahl('beide', 'zusammenführen ' . V::hilfe('Name und Geburtsdatum kommen aus T2med, die Telefonnummern beider Seiten bleiben.')) . '</span>');
        if ($davon > 0) $t .= $zeile('err', $davon, 'davon andere Person hinter derselben Patientennummer (Name und Geburtsdatum sind anders)', $weg . '<br>Nur bei „verwerfen“ bleibt der Eintrag, wie er ist.');
        if ($v['fehlen'] > 0) $t .= $zeile('err', $v['fehlen'], 'stehen im Verzeichnis, fehlen in der Datei', V::checkbox('fehlende', '1', 'aus dem Verzeichnis entfernen', $regel['fehlende'] === 'entfernen'));
        // E-Mail: aus welcher Spalte, wie viele – fehlt die Spalte, sagt die Seite es (vorher kamen dann still keine Adressen an)
        $spalten = (array)($v['email_spalten'] ?? []);
        $t .= $spalten ? $zeile(($v['mit_email'] ?? 0) > 0 ? 'ok' : 'warn', (int)($v['mit_email'] ?? 0), 'mit E-Mail-Adresse (Spalte „' . V::h(implode('“, „', $spalten)) . '“)',
                ($v['kontakt_bleibt'] ?? 0) > 0 ? self::zahl((int)$v['kontakt_bleibt']) . ' in Praxisherz eingetragene Adressen bleiben (Regel unter Einstellungen)' : '')
            : '<tr><td><span class="tag warn">!</span></td><td colspan="2">Die Datei hat keine Spalte mit E-Mail-Adressen. In T2med in der Patientensuche die Spalte „E-Mail“ einblenden und die Liste neu ausgeben, '
                . 'dann kommen auch die Adressen mit. Vorhandene Adressen in Praxisherz bleiben.</td></tr>';
        // Geschlecht: nie ein Konflikt, wird still ergänzt (ohne Vermerk „geändert“)
        $t .= ($v['geschlecht_spalte'] ?? false) ? $zeile(($v['mit_geschlecht'] ?? 0) > 0 ? 'ok' : 'warn', (int)($v['mit_geschlecht'] ?? 0), 'mit Geschlecht', 'wird ohne Rückfrage ergänzt')
            : '<tr><td><span class="tag warn">!</span></td><td colspan="2">Die Datei hat keine Spalte „Geschlecht“ (für Fragebogen und Anrede). Vorhandene Angaben bleiben.</td></tr>';
        $t .= '</tbody></table>';
        $neben = [];
        if ($v['verstorben'] > 0) $neben[] = self::zahl($v['verstorben']) . ' Verstorbene werden ausgelassen';
        if ($v['ohne_nummer'] > 0) $neben[] = self::zahl($v['ohne_nummer']) . ' Zeilen ohne Patientennummer werden ausgelassen';
        if ($v['doppelt'] > 0) $neben[] = self::zahl($v['doppelt']) . ' Patientennummern stehen doppelt in der Datei (die letzte Zeile gilt)';
        if ($v['ohne_telefon'] > 0) $neben[] = self::zahl($v['ohne_telefon']) . ' Patienten haben keine Telefonnummer';
        if ($v['unklar'] > 0) $neben[] = 'Nummern ohne Vorwahl: ' . self::zahl($v['unklar']) . ' – sie lassen sich keinem Anrufer zuordnen (bitte eintragen: Praxis → Verzeichnis → Ortsvorwahl)';
        if ($neben) $t .= '<p class="muted">' . V::h(implode('. ', $neben)) . '.</p>';
        foreach (['andere_liste' => 'Andere Person hinter derselben Nummer ansehen', 'beispiele' => 'Abweichende Einträge ansehen'] as $art => $titel) {
            if (empty($v[$art])) continue;
            $fassung = static fn(array $f) => V::h(trim($f['nachname'] . ', ' . $f['vorname'], ', ')) . ($f['geburt'] !== '' ? ' · * ' . self::datum((string)$f['geburt']) : '') . '<br><span class="muted">'
                . V::h(implode(' · ', [...$f['telefone'], ...(($f['email'] ?? '') !== '' ? [$f['email']] : [])]) ?: 'keine Nummer') . '</span>';
            $t .= '<details class="how"><summary>' . $titel . '</summary><table class="vz-tab"><thead><tr><th>Patient</th><th>Hier</th><th>In der Liste aus T2med</th></tr></thead><tbody>';
            foreach ($v[$art] as $x) $t .= '<tr><td>Nr. ' . V::h($x['nummer']) . '</td><td>' . $fassung($x['hier']) . '</td><td>' . $fassung($x['t2med']) . '</td></tr>';
            $t .= '</tbody></table></details>';
        }
        return $o . '<form method="post" action="' . self::PFAD . '">' . V::csrf($this->csrf) . $t
            . '<div class="vz-reihe"><button class="primary" type="submit" name="aktion" value="import-anwenden" data-wartet>Einlesen</button>'
            . '<button class="secondary" type="submit" name="aktion" value="import-abbrechen" formnovalidate>Abbrechen</button></div></form></section>';
    }

    /** Einstellungen: Ortsvorwahl, alle Patienten löschen (nur Admin). */
    public function einstellungen(array $st, array $nutzer, ?array $liste = null): string {
        $o = '<section class="card" id="ortsvorwahl"><h2>' . V::icon('telefon') . ' Ortsvorwahl</h2>' . $this->form('einstellungen', '<label class="feld-kurz">Ortsvorwahl der Praxis ' . V::hilfe('Für Nummern ohne Vorwahl (z. B. „1234567“ in der Liste aus T2med): Damit erkennt das Telefon auch diese Anrufer.')
            . '<input type="text" name="ortsvorwahl" id="ortsvorwahl-feld" maxlength="6" inputmode="numeric" value="' . V::h(Verzeichnis::einstellungen()['ortsvorwahl']) . '" placeholder="z. B. 030"></label><button class="primary">Speichern</button>') . '</section>';
        $m = Verzeichnis::pruefMonate();
        $jahre = $m > 0 && $m % 12 === 0;
        $einheit = $m === 0 ? 'nie' : ($jahre ? 'jahre' : 'monate');
        $wahl = '';
        foreach (['monate' => 'Monaten', 'jahre' => 'Jahren', 'nie' => 'nie erinnern'] as $w => $text) $wahl .= '<option value="' . $w . '"' . ($w === $einheit ? ' selected' : '') . '>' . $text . '</option>';
        $o .= '<section class="card" id="pruefung"><h2>' . V::icon('checkliste') . ' Daten prüfen</h2>' . $this->form('pruefung', '<div class="vz-pruefung"><span id="pruefung-text">Patientendaten erneut prüfen nach '
            . V::hilfe('Danach wird die Marke in der Patientenkarte gelb. Der Patient bestätigt Handynummer und E-Mail am Tablet oder Unterschriftenpad und beantwortet, was noch offen ist. Höchstens 5 Jahre.') . '</span>'
            . '<input type="number" name="zahl" min="0" max="' . Verzeichnis::PRUEFUNG_MAX . '" step="1" inputmode="numeric" value="' . ($jahre ? intdiv($m, 12) : ($m ?: Verzeichnis::PRUEFUNG_VORGABE)) . '" aria-labelledby="pruefung-text">'
            . '<select name="einheit" aria-label="Einheit">' . $wahl . '</select></div><button class="primary">Speichern</button>') . '</section>';
        $o .= '<section class="card" id="antworten"><h2>' . V::icon('sms') . ' Antworten an Patienten</h2>' . $this->form('antwortvorgabe', '<div class="vz-antwortweg"><h4>Am liebsten per '
            . V::hilfe('Dieser Weg ist beim Antworten vorgewählt, wenn beim Patienten kein eigener steht. Auf eine E-Mail bleibt E-Mail vorgewählt. Fehlt die Nummer, gilt „Automatisch“. Eine Einwilligung ersetzt das nicht.') . '</h4>'
            . self::seg('antwortweg', Verzeichnis::ANTWORTWEG['patient'], Verzeichnis::antwortVorgabe()) . '</div><button class="primary">Speichern</button>') . '</section>';
        if ($liste !== null) $o .= $this->listeEinstellung($liste);
        $o .= '<section class="card"><h2>' . V::icon('team') . ' Wer das Verzeichnis nutzt</h2><p>' . ($nutzer ? 'Lesen dürfen die Module: ' . V::h(implode(', ', $nutzer)) . '. Sie ändern nur Kontaktdaten, Wünsche und Einwilligungen und vermerken das im Verlauf.'
            : 'Noch kein Modul nutzt das Verzeichnis.') . '</p><p class="muted">' . self::zahl($st['patienten']) . ' Patienten, ' . self::zahl($st['fest']) . ' feste Nummern.</p></section>';
        if (($n = count(Verzeichnis::vonSelbst())) > 0) $o .= '<section class="card"><h2>' . V::icon('sms') . ' Handynummern aus Anliegen</h2><p>' . self::zahl($n) . ($n === 1 ? ' Nummer kam' : ' Nummern kamen') . ' früher von selbst ins Verzeichnis. <a href="' . self::PFAD . '?ansicht=nummern">Ansehen</a></p></section>';
        $o .= $this->regelnKarte();
        if ($this->admin && $st['patienten'] > 0) $o .= '<section class="card" id="alle-loeschen"><h2>' . V::icon('loeschen') . ' Alle Patienten löschen</h2><p>Entfernt alle ' . self::zahl($st['patienten'])
            . ' Patienten mit Kontaktdaten, Wünschen und Einwilligungen; feste Nummern bleiben. Das lässt sich nicht rückgängig machen (nur über die Sicherung).</p>'
            . $this->form('alle-loeschen', '<label>Zur Bestätigung „' . self::LOESCHEN_TEXT . '“ eintippen<input type="text" name="bestaetigung" maxlength="40" autocomplete="off" required pattern="\\s*' . self::LOESCHEN_TEXT . '\\s*" '
                . 'title="Genau „' . self::LOESCHEN_TEXT . '“ eintippen" placeholder="' . self::LOESCHEN_TEXT . '"></label><button class="danger">Löschen</button>') . '</section>';
        return $o;
    }

    /** So geht erneutes Einlesen, und die Regeln dafür (ändern nur Admins). */
    private function regelnKarte(): string {
        $r = Verzeichnis::regeln();
        $o = '<section class="card" id="regeln"><h2>' . V::icon('aktualisieren') . ' Erneut einlesen</h2>' . V::quellen(['datei', 'sicherung'], 'Quelle', 'Die Regeln gelten für beide.') . '<details class="how"><summary>So geht es</summary><ul>'
            . '<li>Neue Liste aus T2med einfach wieder unter „Liste einlesen“ hochladen (z. B. einmal im Monat). Erkannt wird jeder Patient an seiner <strong>Patientennummer</strong>.</li>'
            . '<li><strong>Neu</strong> in T2med: wird ergänzt. <strong>Unverändert</strong> seit dem letzten Einlesen: bleibt, wie er ist – auch mit Ihren Änderungen.</li>'
            . '<li><strong>In T2med geändert</strong> und hier nicht von Hand bearbeitet: Name, Geburtsdatum, Telefonnummern und E-Mail kommen aus T2med.</li>'
            . '<li><strong>Geschlecht:</strong> wird immer still ergänzt, nie als Konflikt. Von Hand gewähltes bleibt, ein leeres in T2med löscht nichts.</li>'
            . '<li><strong>Konflikt:</strong> hier von Hand bearbeitet und in T2med anders – es gilt die Regel unten (oder Ihre Wahl beim Einlesen).</li>'
            . '<li>Handynummer für SMS, Wünsche (Rechnung, Dokumente, Passwort), Einwilligungen und Verlauf ändert das Einlesen nie.</li>'
            . '<li>Vor dem Übernehmen zeigt Praxisherz immer, was sich ändern würde; eingelesen wird erst nach Ihrer Bestätigung.</li></ul></details>';
        if (!$this->admin) {
            $o .= '<p class="muted">Regeln: ' . V::h(implode(' · ', array_map(fn($k) => Verzeichnis::REGELN[$k][$r[$k]], array_keys(Verzeichnis::REGELN)))) . ' (ändern können Admins).</p>';
            return $o . '</section>';
        }
        $titel = ['abweichend' => ['Konflikt: hier bearbeitet, in T2med anders', 'Vorauswahl beim Einlesen; „Jedes Mal fragen“ lässt die Wahl offen.'],
            'fehlende' => ['Patient fehlt in der neuen Liste', 'Vorauswahl beim Einlesen. Von Hand angelegte und als Vertretungspatient markierte Patienten bleiben immer.'],
            'kontakt' => ['E-Mail in Praxisherz eingetragen, in T2med eine andere', 'Gilt für Adressen von Hand, aus Fragebogen oder Signatur. Eine leere Adresse in T2med löscht nie eine eingetragene.']];
        $felder = '';
        foreach (Verzeichnis::REGELN as $k => $werte) {
            $felder .= '<fieldset class="vz-regel"><legend>' . V::h($titel[$k][0]) . ' ' . V::hilfe($titel[$k][1]) . '</legend><span class="vz-wahl">';
            foreach ($werte as $w => $text) $felder .= '<label class="check"><input type="radio" name="' . $k . '" value="' . $w . '"' . ($r[$k] === $w ? ' checked' : '') . '> ' . V::h($text) . '</label>';
            $felder .= '</span></fieldset>';
        }
        return $o . '<h3>Regeln</h3>' . $this->form('regeln', $felder . '<button class="primary">Regeln speichern</button>') . '</section>';
    }
}
