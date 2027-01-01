<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/** Reiter „Freischaltungen“ und „Regelpakete und Zusatzinhalte“ der Verwaltung: Seiten und Aktionen. Anmeldung, Sitzung, CSRF-Marke und Passwort prüft Verwaltung. */
final class FreiAnsicht {
    /** @param \Closure(string $aktion, string $inhalt, string $klasse): string $formular @param \Closure(string): void $log */
    public function __construct(private Freischaltungen $frei, private Regelpakete $regel, private Lizenzen $lizenzen, private Post $post, private bool $zweiFaktor, private string $einstellungen,
        private \Closure $formular, private \Closure $log) {}

    private static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function tag(int $t): string { return (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y'); }
    private function form(string $aktion, string $inhalt, string $klasse = ''): string { return ($this->formular)($aktion, $inhalt, $klasse); }
    private static function nr(array $z): string { return '<input type="hidden" name="id" value="' . (int)$z['nr'] . '"><input type="hidden" name="merkmal" value="' . Freischaltungen::merkmal($z) . '">'; }

    // ---- Aktionen

    /** @param \Closure(string, int): string $feld Eingabe aus dem Formular */
    public function aktion(string $aktion, int $nr, \Closure $feld): string {
        $z = $this->frei->eine($nr) ?? throw new Fehler('Diese Anfrage gibt es nicht mehr.');
        $log = fn(string $t) => ($this->log)('Freischaltung Nr. ' . $nr . ': ' . $t);
        $merken = fn() => $this->frei->merken($nr, $feld('merkmal', 64), $feld('impressum', 1) === '1', $feld('gesellschafter', 1) === '1', $feld('notiz', Freischaltungen::NOTIZ_MAX));
        ignore_user_abort(true);
        switch ($aktion) {
            case 'frei-merken':
                $merken();
                return 'Gemerkt.';
            case 'frei-ja': case 'frei-code':
                if (!$this->zweiFaktor) throw new Fehler('Freischalten geht nur mit eingeschalteter Zwei-Faktor-Anmeldung. Bitte zuerst unter Einstellungen einrichten.');
                if ($z['stand'] !== ($aktion === 'frei-ja' ? 'offen' : 'code')) throw new Fehler('Gerade hat sich etwas geändert. Bitte noch einmal ansehen.');
                $this->frei->codeSchicken($nr, $feld('merkmal', 64), function (array $x, string $code, int $bis) use ($aktion, $merken): void {
                    if ($aktion === 'frei-ja') $merken();       // auch wenn die E-Mail scheitert, bleibt die Notiz
                    $this->post->code($x['email'], $code, $bis);
                });
                $log($aktion === 'frei-ja' ? 'freigeschaltet, Code verschickt.' : 'neuer Code verschickt.');
                return ($aktion === 'frei-ja' ? 'Freigeschaltet. ' : '') . 'Der Code ist unterwegs an ' . $z['email'] . '.' . ($aktion === 'frei-code' ? ' Der alte gilt nicht mehr.' : '');
            case 'frei-nein':
                $grund = trim((string)preg_replace('/\s+/u', ' ', $feld('grund', 500)));
                if ($grund === '') throw new Fehler('Bitte eine kurze Begründung eintragen. Sie geht an die Praxis.');
                $this->frei->ablehnen($nr, $feld('merkmal', 64), fn(array $x) => $this->post->ablehnung($x['email'], $grund));
                $log('abgelehnt.');
                return 'Abgelehnt. Die Praxis bekommt Ihre Begründung per E-Mail. Hier wird sie nicht gespeichert.';
            case 'frei-ende':
                $alt = $this->frei->beenden($nr);
                $log('beendet.');
                if ($alt['stand'] !== 'aktiv') return 'Beendet. Der Code gilt nicht mehr. Eine E-Mail ging nicht heraus.';
                try {
                    $this->post->beendet($alt['email']);
                } catch (Fehler $e) {
                    return 'Beendet. Die E-Mail an die Praxis ging aber nicht heraus: ' . $e->getMessage();
                }
                return 'Beendet. Die Praxis bekommt eine E-Mail. Was sie geladen hat, behält sie.';
            case 'frei-loeschen':
                foreach ($this->frei->loeschen($nr) as $n) ($this->log)('Freischaltung Nr. ' . $n . ': Angaben gelöscht.');
                return 'Angaben gelöscht. Die Praxis bekommt dazu keine E-Mail.';
        }
        throw new Fehler('Unbekannte Aktion.');
    }

    /** Mehrere offene Anfragen löschen, ohne E-Mail */
    public function mehrereLoeschen(mixed $nr): string {
        $nr = is_array($nr) ? array_values(array_filter(array_map(static fn(mixed $x): int => is_string($x) && ctype_digit($x) ? (int)$x : 0, $nr))) : [];
        if (!$nr) throw new Fehler('Bitte zuerst Anfragen ankreuzen.');
        $n = $this->frei->offeneLoeschen($nr);
        ($this->log)('Freischaltung: ' . $n . ' offene Anfrage(n) gelöscht.');
        return $n . ($n === 1 ? ' Anfrage' : ' Anfragen') . ' gelöscht. Es ging keine E-Mail heraus.';
    }

    /** Wie oft die Praxen ihre Angaben neu bestätigen */
    public function abstandSetzen(string $wert): string {
        if (!ctype_digit($wert)) throw new Fehler('Bitte einen Abstand aus der Liste wählen.');
        $this->frei->abstandSetzen((int)$wert);
        ($this->log)('Freischaltungen: erneute Bestätigung ' . Freischaltungen::abstandText((int)$wert) . '.');
        return (int)$wert ? 'Gespeichert. Die Praxen bestätigen ihre Angaben ' . Freischaltungen::abstandText((int)$wert) . '.' : 'Gespeichert. Freischaltungen gelten unbegrenzt.';
    }

    private function abstand(): string {
        $jetzt = $this->frei->abstand(); $o = '';
        foreach (Freischaltungen::ABSTAENDE as $j) $o .= '<option value="' . $j . '"' . ($j === $jetzt ? ' selected' : '') . '>' . ($j ? Freischaltungen::abstandText($j) : 'nie, gilt unbegrenzt') . '</option>';
        return '<section class="karte" id="abstand"><h2>Erneute Bestätigung</h2><p>Eine freigeschaltete Praxis bestätigt ihre Angaben von Zeit zu Zeit mit einem Klick. Bleibt das aus, ruhen nach 60 Tagen neue Fassungen und das Forum.</p>'
            . $this->form('frei-abstand', '<label>Praxen bestätigen ihre Angaben <select name="abstand">' . $o . '</select></label><button>Speichern</button>', 'raster')
            . '<p><small>Gilt sofort für alle, auch für schon freigeschaltete. Ein längerer Abstand gibt ruhende Freischaltungen wieder frei, wenn sie damit nicht mehr fällig sind. Bei „nie“ melden sich die Praxen nur noch, wenn sich etwas ändert.</small></p></section>';
    }

    /** Regelpakete und Zusatzinhalte hochladen oder nicht mehr verteilen (das Passwort ist schon geprüft). */
    public function regelAktion(string $aktion, string $pfad): string {
        if ($aktion === 'regel-weg') {
            $this->regel->entfernen($pfad);
            ($this->log)($pfad . ' wird nicht mehr verteilt.');
            return 'Wird nicht mehr verteilt. Praxen, die es schon geladen haben, behalten es. Einen Fehler darin berichtigen Sie mit einer höheren Fassung.';
        }
        $f = $_FILES['dateien'] ?? null;
        $dateien = [];
        foreach (is_array($f['error'] ?? null) ? $f['error'] : [] as $i => $code) {
            if ($code === UPLOAD_ERR_NO_FILE) continue;
            $name = (string)$f['name'][$i];
            if ($code !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'][$i])) throw new Fehler('„' . mb_substr($name, 0, 80) . '“ ist nicht angekommen. Vielleicht ist die Datei zu groß. Nichts wurde übernommen.');
            // Gleiche Dateinamen aus verschiedenen Ordnern (2027-1.json) sind üblich
            $dateien[$name . (isset($dateien[$name]) ? ' (' . ($i + 1) . '. Datei)' : '')] = (string)file_get_contents((string)$f['tmp_name'][$i], false, null, 0, Regelpakete::SAMMLUNG_MAX + 1);
        }
        $neu = $this->regel->hochladen($dateien);
        foreach ($neu as $k) ($this->log)((preg_match('#^(fragebogen|basis)/#', $k['pfad']) ? 'Zusatzinhalt ' : 'Regelpaket ') . $k['pfad'] . ', Fassung ' . $k['fassung'] . ' hochgeladen.');
        if (!$neu) return 'Nichts Neues: Alles aus dieser Sammeldatei wird schon genau so verteilt.';
        return count($neu) === 1 ? 'Hochgeladen: ' . $neu[0]['pfad'] . ', Fassung ' . $neu[0]['fassung'] . '.' : count($neu) . ' Dateien hochgeladen.';
    }

    // ---- Seiten

    public function seite(): string {
        foreach ($this->frei->aufraeumen() as $t) ($this->log)($t);
        $alle = $this->frei->liste();
        $je = static fn(string ...$s): array => array_values(array_filter($alle, static fn(array $z): bool => in_array($z['stand'], $s, true)));
        $offen = array_reverse($je('offen')); $frei = $je('aktiv', 'code'); $aus = $je('abgelehnt', 'beendet');
        $out = '';
        if (!$this->zweiFaktor) $out .= '<p class="hinweis">Zum Freischalten fehlt noch die Zwei-Faktor-Anmeldung: <a href="' . $this->einstellungen . '#zwei-faktor">Einstellungen</a>.</p>';
        if (!$this->post->bereit()) $out .= '<p class="hinweis">E-Mails sind noch nicht eingerichtet. Ohne sie bekommen Sie keine Nachricht, und keine Praxis bekommt einen Code: <a href="' . $this->einstellungen . '#email">Einstellungen</a>.</p>';
        $out .= '<section class="karte"><h2>Anfragen ' . ($offen ? '<span class="marke gelb">' . count($offen) . ' offen</span>' : '') . '</h2>' . ($offen ? '' : '<p>Gerade gibt es keine offene Anfrage.</p>');
        foreach ($offen as $z) $out .= $this->anfrage($z, $alle);
        if (count($offen) > 1) {
            $l = '';
            foreach ($offen as $z) $l .= '<label class="haken"><input type="checkbox" name="nr[]" value="' . (int)$z['nr'] . '"> Nr. ' . (int)$z['nr'] . ', ' . self::h($z['praxis']) . ', ' . self::tag((int)$z['angefragt']) . '</label>';
            $out .= '<details class="mehrere"><summary>Mehrere Anfragen löschen</summary><p>Zum Beispiel, wenn jemand viele falsche geschickt hat. Es geht keine E-Mail heraus. Das lässt sich nicht zurücknehmen.</p>'
                . $this->form('frei-mehrere', $l . '<button class="warn">Angekreuzte löschen</button>') . '</details>';
        }
        $out .= '</section><section class="karte"><h2>Freigeschaltet</h2>' . ($frei ? '' : '<p>Noch keine Praxis.</p>');
        foreach ($frei as $z) $out .= $this->freigeschaltet($z);
        $out .= '</section>';
        if ($aus) {
            $out .= '<section class="karte"><details><summary>Abgelehnt und beendet (' . count($aus) . ')</summary>';
            foreach ($aus as $z) $out .= '<article class="praxis"><h3>' . self::h($z['praxis']) . ' <span class="marke">' . ($z['stand'] === 'beendet' ? 'beendet' : 'abgelehnt') . '</span></h3>'
                . '<p><small>Nr. ' . (int)$z['nr'] . ', am ' . self::tag((int)$z['geaendert']) . '. Wird am ' . self::tag(Freischaltungen::loeschtAm($z)) . ' gelöscht.</small></p>' . $this->loeschen($z) . '</article>';
            $out .= '</details></section>';
        }
        return $out . $this->abstand() . '<p><small>Von selbst gelöscht werden abgelehnte und beendete nach 90 Tagen, nie benutzte Codes 30 Tage nach ihrem Ablauf und nie bearbeitete Anfragen nach 180 Tagen. Ruht eine Freischaltung ein Jahr, endet sie von selbst.</small></p>';
    }

    private function angaben(array $z): string {
        $netz = $z['internet'] !== '' ? '<a href="' . self::h($z['internet']) . '" target="_blank" rel="noopener noreferrer">' . self::h((string)preg_replace('~^https?://|/$~i', '', $z['internet'])) . '</a>' : 'keine Internetseite angegeben';
        return '<p>' . self::h($z['name']) . ', ' . self::h($z['aufgabe']) . '<br>' . self::h($z['anschrift']) . '<br><a href="mailto:' . self::h($z['email']) . '">' . self::h($z['email']) . '</a> · ' . $netz . '</p>';
    }

    private function haken(array $z): string {
        $k = static fn(string $n, string $t): string => '<label class="haken"><input type="checkbox" name="' . $n . '" value="1"' . ($z[$n] ? ' checked' : '') . '> ' . $t . '</label>';
        return self::nr($z) . $k('impressum', 'Internetseite und Impressum angesehen') . $k('gesellschafter', 'Bei GmbH oder MVZ: Gesellschafter geprüft')
            . '<label>Notiz (nur für Sie) <textarea name="notiz" rows="2" maxlength="' . Freischaltungen::NOTIZ_MAX . '" placeholder="freiwillig">' . "\n" . self::h($z['notiz']) . '</textarea></label>';
    }

    /** Dieselbe Praxis oder E-Mail schon einmal da? Das sieht nur der Herausgeber. */
    private static function gleiche(array $z, array $alle): string {
        $n = static fn(string $s): string => mb_strtolower($s);
        $aus = [];
        foreach ($alle as $x) if ($x['nr'] !== $z['nr']) {
            if ($x['zugang'] === $z['zugang'] && $x['stand'] === 'aktiv') $aus[] = 'Diese Praxis ist schon als Nr. ' . (int)$x['nr'] . ' freigeschaltet und hat neue Angaben geschickt. Bis sie den neuen Code eingibt, gilt die bisherige Freischaltung.';
            elseif ($n($x['email']) === $n($z['email']) || $n($x['praxis']) === $n($z['praxis'])) $aus[] = 'Gleiche E-Mail oder gleicher Praxisname wie Nr. ' . (int)$x['nr'] . '.';
        }
        return $aus ? '<p class="hinweis klein">' . implode('<br>', $aus) . '</p>' : '';
    }

    private function anfrage(array $z, array $alle): string {
        // „Merken“ steht zuerst im Formular, damit die Eingabetaste nie freischaltet; angezeigt wird es hinten
        return '<article class="praxis" id="nr-' . (int)$z['nr'] . '"><h3>' . self::h($z['praxis']) . '</h3>' . $this->angaben($z)
            . '<p><small>Nr. ' . (int)$z['nr'] . ', angefragt am ' . self::tag((int)$z['angefragt']) . '. Hat bestätigt: Die Praxis gehört Ärztinnen und Ärzten, die dort selbst arbeiten, oder einer Kommune, kein Investor ist beteiligt; Änderungen meldet sie, die Dateien gibt sie nicht weiter.'
            . (!$z['gemeldet'] && $this->post->bereit() ? ' Die E-Mail an Sie ging noch nicht heraus.' : '') . '</small></p>' . self::gleiche($z, $alle)
            . $this->form('', $this->haken($z) . '<div class="knoepfe"><button class="klein hinten" name="aktion" value="frei-merken">Merken</button><button name="aktion" value="frei-ja">Freischalten</button></div>')
            . '<details><summary>Ablehnen</summary>' . $this->form('frei-nein', self::nr($z) . '<label>Kurze Begründung, geht an die Praxis <textarea name="grund" rows="2" maxlength="500" required></textarea></label><button class="warn">Ablehnen und E-Mail schicken</button>') . '</details>'
            . $this->loeschen($z) . '</article>';
    }

    private function freigeschaltet(array $z): string {
        $aktiv = $z['stand'] === 'aktiv'; $jetzt = time(); $bis = (int)$z['code_bis'];
        [$farbe, $marke, $text] = match (true) {
            !$aktiv && $bis >= $jetzt && (int)$z['versuche'] >= Freischaltungen::VERSUCHE => ['rot', 'Code gesperrt', 'Er wurde ' . Freischaltungen::VERSUCHE . '-mal falsch eingegeben. Die Praxis braucht einen neuen.'],
            !$aktiv && Freischaltungen::codeGilt($z) => ['gelb', 'Code noch nicht benutzt', 'Code gilt bis ' . self::tag($bis) . '.'],
            !$aktiv => ['rot', 'Code abgelaufen', 'Am ' . self::tag($bis) . '. Die Angaben werden am ' . self::tag(Freischaltungen::loeschtAm($z)) . ' gelöscht.'],
            $this->frei->ruht($z) => ['rot', 'ruht', 'Seit ' . self::tag((int)$z['seit']) . '. Die Praxis hat ihre Angaben nicht bestätigt und bekommt keine neuen Fassungen, bis sie es tut. Sonst endet sie am ' . self::tag($this->frei->endetAm($z)) . '.'],
            $this->frei->faellig($z) <= $jetzt => ['gelb', 'Bestätigung fällig', 'Seit ' . self::tag((int)$z['seit']) . '. Ohne Bestätigung ruht sie nach dem ' . self::tag($this->frei->fristBis($z)) . '.'],
            default => ['gruen', 'aktiv', 'Seit ' . self::tag((int)$z['seit']) . ', bestätigt am ' . self::tag((int)$z['bestaetigt']) . ', ' . ($this->frei->abstand() ? 'wieder fällig am ' . self::tag($this->frei->faellig($z)) : 'keine erneute Bestätigung nötig') . '.'],
        };
        if ($aktiv && (int)$z['frist_ab'] > 0 && (int)$z['post_ab'] > 0) $text .= ' <strong>Die Erinnerung ging nicht heraus.</strong> Morgen folgt der nächste Versuch. Bitte die E-Mail-Adresse prüfen.';
        $lizenz = array_filter($this->lizenzen->liste(), static fn(array $l): bool => $l['server'] === $z['server'] && !$l['gesperrt']);
        $hinweis = $lizenz ? ' Zu diesem Server gehört auch die Lizenz „' . self::h(reset($lizenz)['praxis']) . '“. Solange sie gilt, bekommt die Praxis die Dateien weiter. Sperren Sie dann auch die Lizenz.' : '';
        return '<article class="praxis" id="nr-' . (int)$z['nr'] . '"><h3>' . self::h($z['praxis']) . ' <span class="marke ' . $farbe . '">' . $marke . '</span></h3><p><small>Nr. ' . (int)$z['nr'] . '. ' . $text . '</small></p>'
            . '<details><summary>Angaben und Notiz</summary>' . $this->angaben($z) . $this->form('frei-merken', $this->haken($z) . '<button class="klein">Merken</button>') . '</details>'
            . ($aktiv ? '' : $this->form('frei-code', self::nr($z) . '<button class="klein">Code neu schicken</button>', 'knoepfe'))
            . '<details><summary>Zugang beenden</summary><p>Die Praxis bekommt keine neuen Fassungen mehr. Was sie geladen hat, behält sie.' . ($aktiv ? ' Sie bekommt eine E-Mail.' : '') . $hinweis . '</p>'
            . $this->form('frei-ende', self::nr($z) . '<button class="warn">Zugang beenden</button>') . '</details>' . $this->loeschen($z) . '</article>';
    }

    private function loeschen(array $z): string {
        return '<details><summary>Angaben löschen</summary><p>Zum Beispiel, wenn die Praxis darum bittet. ' . (['aktiv' => 'Damit endet auch der Zugang. Geänderte Angaben und ältere Anfragen dieser Praxis werden mitgelöscht. ', 'code' => 'Der Code gilt dann nicht mehr. '][$z['stand']] ?? '') . 'Das lässt sich nicht zurücknehmen. Eine E-Mail geht nicht heraus.</p>'
            . $this->form('frei-loeschen', self::nr($z) . '<button class="warn">Angaben löschen</button>') . '</details>';
    }

    public function regelSeite(): string {
        $liste = $this->regel->liste();
        $pw = '<label>Ihr Passwort <input type="password" name="passwort" autocomplete="current-password" required></label>';
        $out = '<section class="karte"><h2>Regelpakete und Zusatzinhalte</h2><p>Regelpakete für die Auswertung sowie Scores und Musterbögen für den Fragebogen, für freigeschaltete Praxen und Praxen mit gültiger Lizenz. Sie laden sie in Praxisherz unter „Einrichtung → Verbindungen → Freischaltung und Forum“. '
            . 'Was mit den Modulen kommt, muss hier nicht liegen.</p><p>Alles auf einmal: eine Sammeldatei (bis 8 MB), gebaut mit <code>scripts/zusatz-buendeln</code>. Gibt es mehrere Teile, bitte nacheinander hochladen. Jede Praxis bekommt nur die Pakete ihres Bundeslands. Was darin unverändert ist, bleibt, wie es ist.</p>'
            . $this->form('regel-hochladen', '<label>Eine Sammeldatei oder Regelpakete (.json, je höchstens 512 KB, höchstens 20 auf einmal) <input type="file" name="dateien[]" accept=".json,application/json" multiple required></label>' . $pw . '<button>Hochladen</button>', 'raster')
            . '<p><small>Sie gelten sofort. Bei mehreren Dateien werden alle übernommen oder keine. Ein geändertes Regelpaket braucht eine höhere Fassung. Geprüft wird hier nur der Kopf. Bitte vorher <code>php modules/auswertung/lib/regelstand.php</code> laufen lassen. '
            . 'Besteht eine Datei die Prüfung in der Praxis nicht, gilt dort weiter, was vorher galt.</small></p></section>';
        if (!$liste) return $out . '<section class="karte"><p>Gerade wird nichts verteilt.</p></section>';
        $zeilen = $wahl = '';
        foreach ($liste as $p) {
            $zeilen .= '<tr><td>' . self::h($p['name']) . '<br><small class="link">' . self::h($p['pfad']) . '</small></td><td>' . (int)$p['fassung'] . '</td><td>' . ($p['modul_ab'] === '0.0.0' ? '–' : self::h($p['modul_ab'])) . '</td><td>' . self::tag((int)$p['hochgeladen']) . '</td><td>'
                . number_format((int)$p['groesse'] / 1024, 1, ',', '.') . ' KB</td></tr>';
            $wahl .= '<option>' . self::h($p['pfad']) . '</option>';
        }
        return $out . '<section class="karte"><h2>Wird verteilt</h2><div class="breit"><table><thead><tr><th>Datei</th><th>Fassung</th><th>Modul ab</th><th>Hochgeladen</th><th>Größe</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
            . '<details><summary>Nicht mehr verteilen</summary><p>In den Praxen wird nichts entfernt. Einen Fehler berichtigen Sie besser mit einer höheren Fassung.</p>'
            . $this->form('regel-weg', '<label>Datei <select name="pfad">' . $wahl . '</select></label>' . $pw . '<button class="warn">Nicht mehr verteilen</button>', 'raster') . '</details></section>';
    }
}
