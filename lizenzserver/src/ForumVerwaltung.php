<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

use Praxisherz\Forum\{Boten, Daten, Dateien, Eingang, Konten, Praxenquelle, Text, Texte, Themen, Zugang};

foreach (['Daten', 'Praxen', 'Text', 'Dateien', 'Texte', 'Boten', 'Konten', 'Themen', 'Zugang', 'Eingang'] as $k) require_once __DIR__ . '/../forum/src/' . $k . '.php';

/**
 * Reiter „Forum“ der Verwaltung: ein- und ausschalten, Eintritt als Herausgeber, Personen, Texte, Export und Sicherung.
 * Alles, was Personen oder Beiträge zeigt oder ändert, geht nur mit eingerichtetem zweiten Faktor. Moderiert wird im Forum selbst. Ins Protokoll kommen nur Nummern, nie Namen, Adressen oder Texte.
 */
final class ForumVerwaltung {
    public const AKTIONEN = ['forum-einstellen', 'forum-aus', 'forum-text', 'forum-eintritt', 'forum-sperren', 'forum-entsperren', 'forum-entfernen', 'forum-zuordnen', 'forum-export', 'forum-sicherung', 'forum-daten', 'forum-kennung', 'forum-sperre-weg'];
    /** Das geht auch ohne zweiten Faktor: ausschalten und die Texte vorbereiten */
    private const OHNE_ZWEITEN = ['forum-aus', 'forum-einstellen', 'forum-text'];
    private Daten $d;
    private Texte $texte;
    private Konten $konten;
    private Boten $boten;
    /** Marke für den Eintritt, wenn gerade angefordert */
    private string $marke = '';
    /** Eingaben nach einem Fehler, ohne Passwort */
    private array $alt = [];

    public function __construct(private string $ordner, private array $config) {
        $this->d = new Daten($ordner . '/' . Daten::DATEI, (string)$config['salz']);
        $this->texte = new Texte($this->d);
        $this->konten = new Konten($this->d);
        $this->boten = new Boten($this->d, null, $this->adresse());
    }

    private static function h(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    private function adresse(): string { return (string)($this->config['forum']['adresse'] ?? ''); }

    private function an(): bool { return !empty($this->config['forum']['an']); }

    private function postBereit(): bool { return getenv('LIZENZSERVER_TEST') && getenv('FORUM_POST') || (class_exists(Post::class) && (new Post((array)($this->config['post'] ?? [])))->bereit()); }

    private function zweiter(): bool { return Eingang::bindung($this->config) !== ''; }

    /** Ziel für das Formular des Eintritts (Kopfzeile form-action): nur Protokoll und Name, geprüft beim Speichern */
    public function ursprung(): string { return $this->marke !== '' && preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?#', $this->adresse(), $m) ? $m[0] : ''; }

    /** Was vor dem Einschalten noch fehlt */
    private function fehlt(): array {
        $aus = [];
        if (!$this->zweiter()) $aus[] = 'Die Zwei-Faktor-Anmeldung ist nicht eingerichtet (Einstellungen → Zwei-Faktor-Anmeldung).';
        if (!Praxenquelle::vorhanden()) $aus[] = 'Freischaltungen gibt es in dieser Fassung des Lizenzservers noch nicht.';
        if (!$this->postBereit()) $aus[] = 'E-Mail ist nicht eingerichtet (Einstellungen → E-Mail).';
        if ($this->adresse() === '') $aus[] = 'Die Adresse des Forums fehlt.';
        if (($this->config['forum']['impressum'] ?? '') === '') $aus[] = 'Die Adresse des Impressums fehlt.';
        foreach ($this->texte->offen() as $t) $aus[] = 'Im Text „' . $t . '“ steht noch eine eckige Klammer.';
        return $aus;
    }

    /**
     * @param \Closure $speichern fn(array $werte): array neue Einstellungen
     * @param \Closure $passwort  fn(): void, wirft bei falschem Passwort
     * @param \Closure $log       fn(string $text): void
     */
    public function aktion(string $aktion, int $id, \Closure $speichern, \Closure $passwort, \Closure $log): string {
        $feld = static fn(string $k, int $max = 500): string => mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $max);
        $this->alt = ['aktion' => $aktion];
        foreach (['name', 'text', 'neu', 'adresse', 'impressum', 'an', 'dateien', 'kennung'] as $k) $this->alt[$k] = $feld($k, Texte::MAX + 1);
        if (!in_array($aktion, self::OHNE_ZWEITEN, true) && !$this->zweiter()) throw new Fehler('Bitte zuerst unter Einstellungen die Zwei-Faktor-Anmeldung einrichten. Ohne sie geht das nicht.');
        $meldung = $this->tun($aktion, $id, $feld, $speichern, $passwort, $log);
        $this->alt = [];
        return $meldung;
    }

    /** Eingabe wieder einsetzen, wenn diese Aktion gerade gescheitert ist */
    private function alt(string $aktion, string $k, string $vorgabe): string { return ($this->alt['aktion'] ?? '') === $aktion ? $this->alt[$k] : $vorgabe; }

    /** Datei zum Herunterladen; danach ist Schluss */
    private static function ausgeben(string $inhalt, string $art, string $name): never {
        header('Content-Type: ' . $art);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($inhalt));
        echo $inhalt;
        exit;
    }

    private function tun(string $aktion, int $id, \Closure $feld, \Closure $speichern, \Closure $passwort, \Closure $log): string {
        switch ($aktion) {
            case 'forum-einstellen':
                $passwort();
                $alt = $this->config['forum'] ?? null;
                $werte = ['an' => $feld('an') === '1', 'adresse' => rtrim($feld('adresse', 200), '/'), 'impressum' => $feld('impressum', 200), 'dateien' => Dateien::erlaubt(['dateien' => $feld('dateien', 20)])];
                $this->config['forum'] = $werte;
                if ($werte['an'] && ($f = $this->fehlt())) {
                    $this->config['forum'] = $alt;
                    throw new Fehler('Das Forum lässt sich noch nicht einschalten. ' . implode(' ', $f));
                }
                $this->config = $speichern(['forum' => $werte]);
                $log('Forum: ' . ($werte['an'] ? 'eingeschaltet' : 'ausgeschaltet') . ', Einstellungen gespeichert.');
                return $werte['an'] ? 'Gespeichert. Das Forum ist eingeschaltet.' : 'Gespeichert. Das Forum ist ausgeschaltet.';
            case 'forum-aus':
                $this->config = $speichern(['forum' => ['an' => false] + (array)($this->config['forum'] ?? [])]);
                $log('Forum: ausgeschaltet.');
                return 'Das Forum ist ausgeschaltet. Niemand kommt hinein.';
            case 'forum-text':
                $name = $feld('name', 20);
                $this->texte->setzen($name, $feld('vorgabe') === '1' ? '' : $feld('text', Texte::MAX + 1), $this->an());
                $log('Forum: Text „' . Texte::NAMEN[$name] . '“ geändert.');
                if ($feld('neu') === '1') { $this->texte->neuBestaetigen(); return 'Gespeichert. Alle müssen beim nächsten Besuch neu bestätigen.'; }
                return 'Text gespeichert.';
            case 'forum-eintritt':
                if (!$this->an()) throw new Fehler('Bitte das Forum zuerst einschalten.');
                $this->marke = Zugang::eintrittAnlegen($this->d);
                $log('Forum: als Herausgeber geöffnet.');
                return '';
            case 'forum-sperren':
                $this->konten->sperren($id, Text::zeile($feld('grund', Themen::GRUND_MAX)), $this->boten);
                $log('Forum: Konto ' . $id . ' gesperrt.');
                return 'Gesperrt. Die Person bekommt den Grund per E-Mail.';
            case 'forum-entsperren': $this->konten->entsperren($id); $log('Forum: Konto ' . $id . ' entsperrt.'); return 'Die Person kann sich wieder anmelden.';
            case 'forum-entfernen':
                if (($this->konten->eins($id)['stand'] ?? 'weg') === 'weg') throw new Fehler('Dieses Konto gibt es nicht mehr.');
                if ($feld('beitraege') === '1') $passwort();
                $this->konten->entfernen($id, $feld('beitraege') === '1', $this->boten);
                $this->d->leeren();
                $log('Forum: Konto ' . $id . ' entfernt.');
                return 'Konto entfernt.' . ($feld('beitraege') === '1' ? ' Die Texte sind gelöscht.' : ' Beiträge bleiben ohne Namen stehen.');
            case 'forum-daten':
                $log('Forum: Daten von Konto ' . $id . ' heruntergeladen.');
                self::ausgeben($this->konten->daten($id), 'application/json; charset=utf-8', 'praxisherz-forum-konto-' . $id . '.json');
            case 'forum-kennung':
                $id = $this->konten->zurKennung($feld('kennung', 60));
                if ($feld('was') !== 'texte') {
                    $log('Forum: Daten von Konto ' . $id . ' heruntergeladen.');
                    self::ausgeben($this->konten->daten($id), 'application/json; charset=utf-8', 'praxisherz-forum-konto-' . $id . '.json');
                }
                $passwort();
                $this->konten->texteEntfernen($id);
                $this->d->leeren();
                $log('Forum: Texte von Konto ' . $id . ' gelöscht.');
                return 'Die Texte sind gelöscht.';
            case 'forum-sperre-weg': $this->d->tun('DELETE FROM sperren WHERE id=?', $id); $log('Forum: Sperre ' . $id . ' aufgehoben.'); return 'Die Sperre ist aufgehoben.';
            case 'forum-zuordnen':
                $neu = (int)$feld('neu', 10);
                if (!$this->d->eins('SELECT 1 FROM praxen WHERE nr=? AND weg_seit>0', $id) || !$this->d->eins('SELECT 1 FROM praxen WHERE nr=? AND weg_seit=0', $neu)) throw new Fehler('Das geht nur von einer Praxis ohne Freischaltung zu einer freigeschalteten, in der sich schon jemand angemeldet hat.');
                $this->konten->zuordnen($id, $neu);
                $log('Forum: Praxis ' . $id . ' der Praxis ' . $neu . ' zugeordnet.');
                return 'Zugeordnet.';
            case 'forum-export': case 'forum-sicherung':
                $passwort();
                if ($aktion === 'forum-sicherung') {
                    $log('Forum: Sicherung heruntergeladen.');
                    $this->d->sicherung(static function ($h): void {
                        header('Content-Type: application/vnd.sqlite3');
                        header('Content-Disposition: attachment; filename="praxisherz-forum-' . date('Y-m-d') . '.sqlite"');
                        header('Content-Length: ' . fstat($h)['size']);
                        while (ob_get_level()) ob_end_clean();
                        fpassthru($h);
                    });
                    exit;
                }
                $log('Forum: Export heruntergeladen.');
                self::ausgeben($this->d->export(), 'application/json; charset=utf-8', 'praxisherz-forum-' . date('Y-m-d') . '.json');
        }
        throw new Fehler('Unbekannte Aktion.');
    }

    public function abmelden(): void { Zugang::herausgeberAbmelden($this->d); }

    /** @param \Closure $form fn(string $aktion, string $inhalt, string $klasse): string Formular mit Marke */
    public function seite(\Closure $form): string {
        if ($this->marke !== '') {
            return '<section class="karte schmal"><h2>Forum als Herausgeber öffnen</h2><p>Der Weg gilt eine Minute und nur einmal.</p><form method="post" action="' . self::h($this->adresse()) . '/"><input type="hidden" name="aktion" value="eintritt"><input type="hidden" name="marke" value="' . $this->marke . '">'
                . '<button autofocus>Weiter zum Forum</button></form></section>';
        }
        // Fristen laufen auch, wenn das Forum aus ist oder niemand es öffnet
        $this->d->fristen();
        if (Praxenquelle::vorhanden()) try {
            $this->d->aufraeumen(Praxenquelle::oeffnen($this->ordner, (string)$this->config['salz']));
        } catch (\Throwable $e) {
            error_log('Forum (Fristen): ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
        }
        $f = (array)($this->config['forum'] ?? []);
        $gescheitert = $this->d->wert('post_fehler');
        $fehlt = $this->fehlt();
        $offen = (new Themen($this->d))->offeneMeldungen();
        $id = static fn(mixed $n): string => '<input type="hidden" name="id" value="' . (int)$n . '">';
        $pw = '<label>Passwort <input type="password" name="passwort" autocomplete="current-password" required></label>';
        $wahl = '';
        foreach (Dateien::ERLAUBT as $w => $t) $wahl .= '<option value="' . $w . '"' . ($w === $this->alt('forum-einstellen', 'dateien', Dateien::erlaubt($f)) ? ' selected' : '') . '>' . $t . '</option>';
        $aus = '<section class="karte"><h2>Forum <span class="marke ' . ($this->an() ? 'gruen">eingeschaltet' : 'gelb">ausgeschaltet') . '</span></h2>'
            . ($fehlt ? '<p>' . ($this->an() ? 'Es fehlt noch:' : 'Vor dem Einschalten fehlt noch:') . '</p><ul><li>' . implode('</li><li>', array_map(self::h(...), $fehlt)) . '</li></ul>' : '')
            . ($gescheitert ? '<p class="fehler">E-Mails gehen seit ' . date('d.m.Y H:i', $this->d->wert('post_seit')) . ' nicht heraus (' . $gescheitert . ($gescheitert === 1 ? ' Versuch' : ' Versuche') . '). Ohne E-Mail kann sich niemand anmelden. Bitte Einstellungen → E-Mail prüfen.</p>' : '')
            . '<p><small>' . $this->d->zahl('SELECT COUNT(*) FROM themen') . ' Themen, ' . $this->d->zahl("SELECT COUNT(*) FROM konten WHERE stand='aktiv' AND herausgeber=0") . ' Personen, ' . $offen . ' offene Meldung' . ($offen === 1 ? '' : 'en') . ', ' . number_format((int)@filesize($this->d->datei) / 1048576, 1, ',', '') . ' MB</small></p>'
            . '<div class="knoepfe">' . ($this->zweiter() ? $form('forum-eintritt', '<button>Forum als Herausgeber öffnen</button>', 'knoepfe') : '') . ($this->an() ? $form('forum-aus', '<button class="klein warn">Sofort ausschalten</button>', 'knoepfe') : '') . '</div>'
            . '<details' . (!$f || ($this->alt['aktion'] ?? '') === 'forum-einstellen' ? ' open' : '') . '><summary>Einstellungen</summary>' . $form('forum-einstellen', '<label>Adresse des Forums <input name="adresse" required value="' . self::h($this->alt('forum-einstellen', 'adresse', (string)($f['adresse'] ?? 'https://praxisherz.de/forum'))) . '"></label>'
                . '<label>Adresse des Impressums <input name="impressum" required value="' . self::h($this->alt('forum-einstellen', 'impressum', (string)($f['impressum'] ?? ''))) . '" placeholder="https://praxisherz.de/impressum"></label>'
                . '<label>Dateien in Beiträgen <select name="dateien">' . $wahl . '</select><small>Vorlagen (JSON) prüft das Forum wie Texte auf mögliche Patientendaten. In Bilder und PDF kann es nicht hineinsehen, dort bestätigt jede Person selbst.</small></label>'
                . '<label><input type="checkbox" name="an" value="1"' . ($this->alt('forum-einstellen', 'an', $this->an() ? '1' : '') === '1' ? ' checked' : '') . '>Forum eingeschaltet</label>' . $pw . '<button>Speichern</button>', 'raster') . '</details></section>';

        return $aus . ($this->zweiter() ? $this->personen($form, $id) : '') . $this->texteKarte($form) . ($this->zweiter() ? $this->sicherungKarte($form, $pw) : '');
    }

    private function personen(\Closure $form, \Closure $id): string {
        $aus = '<section class="karte"><h2>Praxen und Personen</h2>';
        $praxen = $this->d->alle('SELECT * FROM praxen ORDER BY weg_seit>0, name');
        $da = array_filter($praxen, static fn(array $p): bool => !$p['weg_seit']);
        foreach ($praxen as $p) {
            $aus .= '<h3>' . self::h($p['name']) . ' <small>Nr. ' . $p['nr'] . '</small>' . ($p['weg_seit'] ? ' <span class="marke rot">keine Freischaltung seit ' . date('d.m.Y', (int)$p['weg_seit']) . '</span>' : '') . '</h3><ul class="personen">';
            foreach ($this->konten->derPraxis((int)$p['nr']) as $k) {
                $aus .= '<li><strong>' . self::h($k['name'] ?: '(noch kein Name)') . '</strong> <small>' . self::h($k['email']) . ($k['angemeldet'] !== '' ? ' · zuletzt ' . self::h(substr($k['angemeldet'], 5) . '/' . substr($k['angemeldet'], 0, 4)) : '') . '</small>'
                    . ($k['stand'] !== 'aktiv' ? ' <span class="marke ' . ($k['stand'] === 'gesperrt' ? 'rot">gesperrt: ' . self::h($k['grund']) : 'gelb">eingeladen') . '</span>' : '')
                    . ($k['stand'] !== 'gesperrt' && $this->konten->gesperrt($k['email']) !== null ? ' <span class="marke rot">E-Mail-Adresse gesperrt</span>' : '')
                    . '<details><summary>Ändern</summary><div class="knoepfe">' . ($k['stand'] === 'gesperrt' ? $form('forum-entsperren', $id($k['id']) . '<button class="klein">Sperre aufheben</button>', 'knoepfe')
                        : $form('forum-sperren', $id($k['id']) . '<input name="grund" maxlength="300" required placeholder="Grund" aria-label="Grund"><button class="klein warn">Sperren</button>', 'knoepfe'))
                    . $form('forum-entfernen', $id($k['id']) . '<label><input type="checkbox" name="beitraege" value="1">auch alle Texte löschen</label><input type="password" name="passwort" autocomplete="current-password" placeholder="Passwort, nur für Texte" aria-label="Passwort, nur zum Löschen der Texte"><button class="klein warn">Konto entfernen</button>', 'knoepfe')
                    . $form('forum-daten', $id($k['id']) . '<button class="klein">Daten herunterladen</button>', 'knoepfe') . '</div></details></li>';
            }
            $aus .= '</ul>';
            if ($p['weg_seit'] && $da) {
                $wahl = '';
                foreach ($da as $x) $wahl .= '<option value="' . $x['nr'] . '">' . self::h($x['name'] . ' (Nr. ' . $x['nr'] . ')') . '</option>';
                $aus .= '<details><summary>Praxis hat eine neue Freischaltung</summary><p><small>Personen und Beiträge gehen auf die gewählte Praxis über. Bitte nur, wenn es wirklich dieselbe Praxis ist.</small></p>'
                    . $form('forum-zuordnen', $id($p['nr']) . '<select name="neu" aria-label="Neue Nummer">' . $wahl . '</select><button class="klein">Zuordnen</button>', 'knoepfe') . '</details>';
            }
        }
        $aus .= $praxen ? '' : '<p>Noch hat sich niemand angemeldet.</p>';
        foreach ($this->konten->sperrenOhneKonto() as $i => $s) $aus .= ($i ? '' : '<h3>Gesperrte Adressen ohne Konto</h3>') . '<p>seit ' . date('d.m.Y', (int)$s['zeit']) . ', Grund: ' . self::h($s['grund']) . '</p>' . $form('forum-sperre-weg', $id($s['id']) . '<button class="klein">Sperre aufheben</button>', 'knoepfe');
        return $aus . '<details' . (($this->alt['aktion'] ?? '') === 'forum-kennung' ? ' open' : '') . '><summary>Ehemaliges Mitglied: Daten oder Beiträge</summary><p><small>Wer entfernt wurde, hat per E-Mail eine Kennung bekommen. Damit finden Sie die Beiträge.</small></p>'
            . $form('forum-kennung', '<label>Kennung <input name="kennung" required maxlength="60" value="' . self::h($this->alt('forum-kennung', 'kennung', '')) . '"></label><label>Passwort <input type="password" name="passwort" autocomplete="current-password"><small>Nur zum Löschen</small></label>'
                . '<div class="knoepfe"><button name="was" value="daten" class="klein">Daten herunterladen</button><button name="was" value="texte" class="klein warn">Alle Texte löschen</button></div>', 'raster') . '</details></section>';
    }

    private function texteKarte(\Closure $form): string {
        $aus = '<section class="karte"><h2>Texte</h2><p><small>Schlichter Text. Zeilen mit „- “ oder „1. “ werden Listen. Bitte alle eckigen Klammern ausfüllen.</small></p>';
        foreach (Texte::NAMEN as $k => $titel) {
            $luecke = in_array($titel, $this->texte->offen(), true);
            $alt = $this->alt('forum-text', 'name', '') === $k;        // dieser Text ließ sich gerade nicht speichern
            $aus .= '<details' . ($alt ? ' open' : '') . '><summary>' . $titel . ($luecke ? ' <span class="marke gelb">Angaben fehlen</span>' : '') . '</summary>'
                . $form('forum-text', '<input type="hidden" name="name" value="' . $k . '"><label>' . $titel . '<textarea name="text" rows="14" maxlength="' . Texte::MAX . '">' . "\n" . self::h($alt ? $this->alt['text'] : $this->texte->text($k)) . '</textarea></label>'
                    . (in_array($k, ['regeln', 'datenschutz'], true) ? '<label><input type="checkbox" name="neu" value="1"' . ($alt && $this->alt['neu'] === '1' ? ' checked' : '') . '>Alle müssen neu bestätigen</label>' : '') . '<button>Speichern</button>', 'text')
                . ($this->texte->geaendert($k) ? $form('forum-text', '<input type="hidden" name="name" value="' . $k . '"><input type="hidden" name="vorgabe" value="1"><button class="klein">Vorgabe wiederherstellen</button>', 'knoepfe') : '') . '</details>';
        }
        return $aus . '</section>';
    }

    private function sicherungKarte(\Closure $form, string $pw): string {
        return '<section class="karte"><h2>Export und Sicherung</h2><p>Alles liegt in <code>daten/forum.sqlite</code>. Der Backup-Manager des Webspace nimmt die Datei mit. '
            . 'Die Sicherung ist eine vollständige Kopie dieser Datei, der Export eine lesbare Textdatei. Dateien an Beiträgen sind nur in der Sicherung vollständig, im Export stehen Name und Größe. Beide enthalten Namen, E-Mail-Adressen und alle Beiträge. Bitte sicher aufbewahren.</p>'
            . $form('forum-sicherung', $pw . '<button>Sicherung herunterladen</button>', 'raster') . $form('forum-export', $pw . '<button>Export herunterladen</button>', 'raster')
            . '<details><summary>Sicherung zurückspielen</summary><ol><li>Forum hier ausschalten.</li><li>Im Datei-Manager des Webspace <code>daten/forum.sqlite</code> durch die Sicherung ersetzen (gleicher Name).</li><li><code>forum.sqlite-wal</code> und <code>forum.sqlite-shm</code> löschen, falls vorhanden.</li>'
            . '<li>Forum wieder einschalten.</li><li>Konten, die nach der Sicherung gelöscht wurden, noch einmal entfernen. Die Sicherung kennt sie noch.</li></ol></details>'
            . '<p><small>Versand: ' . (Eingang::trennt() ? 'E-Mails gehen nach der Antwort hinaus.' : 'Dieser Webspace kann nicht erst antworten und dann verschicken. Die Anmeldung dauert deshalb ein paar Sekunden.') . '</small></p></section>';
    }
}
