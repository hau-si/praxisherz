<?php
declare(strict_types=1);
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\Fehler;

/** Der Text sieht nach Patientendaten aus: nichts speichern, erst fragen. */
final class Rueckfrage extends \RuntimeException {
    /** @param list<string> $funde im Text @param list<string> $dateien ganze Sätze zu Dateien */
    public function __construct(public readonly array $funde, public readonly string $wert, public readonly array $dateien = []) { parent::__construct('Rückfrage'); }
}

/** Eine Anfrage: Kopfzeilen, Rechte, Aktionen, Seiten, Arbeit nach der Antwort. */
final class Eingang {
    /** Jede Aktion mit dem Recht, das sie braucht. Was hier fehlt, gibt es nicht. */
    public const AKTIONEN = [
        'code' => 'offen', 'anmelden' => 'offen', 'waehlen' => 'offen', 'ablehnen' => 'offen', 'zurueck' => 'offen', 'ab' => 'offen', 'eintritt' => 'marke', 'einsprung' => 'marke',
        'bestaetigen' => 'sitzung', 'abmelden' => 'sitzung', 'konto-weg' => 'sitzung', 'daten' => 'sitzung',
        'aehnlich' => 'mitglied', 'thema' => 'mitglied', 'antwort' => 'mitglied', 'aendern' => 'mitglied', 'loeschen' => 'mitglied', 'loesung' => 'mitglied', 'stimme' => 'mitglied', 'folgen' => 'mitglied',
        'gelesen' => 'mitglied', 'melden' => 'mitglied', 'name' => 'mitglied', 'news' => 'mitglied', 'ueberall-abmelden' => 'mitglied', 'loesen' => 'mitglied',
        'einladen' => 'leitung', 'nochmal' => 'leitung', 'entfernen' => 'leitung', 'behalten' => 'leitung',
        'mod-loeschen' => 'herausgeber', 'mod-thema' => 'herausgeber', 'mod-sperren' => 'herausgeber', 'mod-meldung' => 'herausgeber',
    ];
    /** Hier hat jemand etwas geschrieben, das nie verloren gehen soll */
    public const SCHREIBEN = ['thema', 'antwort', 'aendern', 'melden'];
    /** Seiten ohne Anmeldung */
    private const OFFEN = ['datenschutz', 'kontakt', 'ab'];
    private const MELDUNGEN = ['gesendet' => 'Gesendet.', 'inzwischen' => 'Gesendet. Es gibt neue Antworten, die Sie noch nicht gesehen haben.', 'abgelehnt' => 'Die Einladung ist abgelehnt.', 'geaendert' => 'Geändert.', 'geloescht' => 'Gelöscht.', 'gemeldet' => 'Danke, Ihre Meldung ist beim Herausgeber.', 'gespeichert' => 'Gespeichert.', 'eingeladen' => 'Die Einladung ist unterwegs.',
        'entfernt' => 'Entfernt. Der Zugang ist beendet.', 'gesperrt' => 'Gesperrt. Die Person bekommt den Grund per E-Mail.', 'erledigt' => 'Erledigt.', 'abgemeldet' => 'Sie sind abgemeldet.', 'kontoweg' => 'Ihr Konto ist gelöscht.',
        'gelesen' => 'Alles als gelesen markiert.', 'verknuepfen' => 'Bitte melden Sie sich dieses eine Mal mit Ihrer E-Mail-Adresse an. Auf Wunsch öffnet Praxisherz das Forum danach ohne Code.', 'geloest' => 'Aufgehoben. „Forum öffnen“ in Praxisherz verlangt wieder einen Code.', 'ab' => 'Abbestellt. Sie bekommen dazu keine E-Mails mehr.'];
    private const DATEIEN = ['forum.css' => ['text/css', 'style'], 'forum.js' => ['text/javascript', 'script']];
    /** Ohne fastcgi_finish_request dauert jede Code-Anfrage gleich lang (Sekunden) */
    private const GLEICH_LANG = 4;

    private float $beginn;
    private Daten $d;
    private Praxen $praxen;
    private Zugang $zugang;
    private Boten $boten;
    private Themen $themen;
    private Konten $konten;
    private Texte $texte;
    private ?array $wer = null;
    /** @var list<\Closure> */
    private array $danach = [];
    private bool $gleichLang = false;

    public function __construct(private string $datei, private string $salz, private array $einst, private \Closure $praxenBauen, private ?\Closure $senden, private string $basis, private string $netz, private bool $streng) {
        $this->beginn = microtime(true);
    }

    /** Hängt an Passwort und zweitem Faktor der Verwaltung: Ändert sich eins davon oder fehlt der zweite Faktor, endet die Sitzung des Herausgebers. */
    public static function bindung(array $c): string {
        $zweit = (string)($c['totp'] ?? '') . '|' . (string)($c['sms_nummer'] ?? '');
        return $zweit === '|' || empty($c['passwort_hash']) || empty($c['salz']) ? '' : hash_hmac('sha256', 'forum|bindung|' . $c['passwort_hash'] . '|' . $zweit, (string)$c['salz']);
    }

    /** Antwort kann vor dem E-Mail-Versand hinaus */
    public static function trennt(): bool { return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'); }

    private function aufbauen(): void {
        $this->praxen = ($this->praxenBauen)();
        $this->d = new Daten($this->datei, $this->salz);
        $this->texte = new Texte($this->d);
        $this->boten = new Boten($this->d, $this->senden, rtrim((string)($this->einst['forum']['adresse'] ?? ''), '/'));
        $this->themen = new Themen($this->d, $this->boten);
        $this->konten = new Konten($this->d);
        $this->zugang = new Zugang($this->d, $this->praxen, $this->basis, $this->netz, $this->einst['bindung'], $this->streng);
    }

    private function an(): bool { return !empty($this->einst['forum']['an']) && !empty($this->einst['forum']['adresse']); }

    /** Geplante Aufgabe */
    public function dienst(): void {
        if (!is_file($this->datei)) return;
        $this->aufbauen();
        // Ausgeschaltet: keine E-Mails, aber die Fristen laufen weiter
        $this->an() ? $this->nacharbeit(50, 240) : $this->d->aufraeumen($this->praxen, true);
    }

    private function nacharbeit(int $anzahl, int $sekunden): void {
        foreach ($this->danach as $f) $f();
        $this->danach = [];
        $this->boten->austragen($this->zugang->adresse(...), $anzahl, $sekunden);
        $this->d->aufraeumen($this->praxen);
    }

    public function bedienen(): void {
        ignore_user_abort(true);
        foreach (["Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'", 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff',
            'Referrer-Policy: no-referrer', 'X-Robots-Tag: noindex, nofollow, noarchive', 'Cache-Control: no-store', 'Cross-Origin-Opener-Policy: same-origin', 'Cross-Origin-Resource-Policy: same-origin'] as $h) header($h);
        header_remove('X-Powered-By');
        $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($methode, ['GET', 'HEAD', 'POST'], true)) { http_response_code(405); return; }
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        if ($this->streng && !$https) {
            // Die Regeln von WordPress gelten in diesem Ordner nicht, also hier selbst auf https leiten
            if ($this->an()) header('Location: ' . rtrim($this->einst['forum']['adresse'], '/') . '/', true, 301);
            else http_response_code(400);
            return;
        }
        $datei = self::get('d');
        if (isset(self::DATEIEN[$datei])) { $this->datei($datei); return; }
        // Andere Seiten derselben Adresse (WordPress) sollen das Forum nicht im Hintergrund laden können
        $ziel = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document';
        $hintergrund = $methode === 'POST' && ($_POST['aktion'] ?? '') === 'aehnlich';
        if ($ziel !== ($hintergrund ? 'empty' : 'document') && !($hintergrund && $ziel === 'document')) { http_response_code(403); return; }
        ob_start();
        $fertig = false;
        try {
            if (!$this->an()) {
                http_response_code(503);
                echo Ansicht::schlicht($this->basis, 'Das Forum ist gerade geschlossen.', 'Bitte versuchen Sie es später noch einmal.');
                if (is_file($this->datei)) (new Daten($this->datei, $this->salz))->fristen();
            } else {
                $this->aufbauen();
                $fertig = true;
                $this->wer = $this->zugang->person();
                if ($methode === 'POST') $this->post();
                else $this->seite();
            }
        } catch (\Throwable $e) {
            while (ob_get_level() > 1) ob_end_clean();
            ob_clean();
            $fertig = false;
            error_log('Forum: ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());        // nie der Wortlaut, er könnte Eingaben enthalten
            header_remove('Location');
            http_response_code(503);
            echo Ansicht::schlicht($this->basis, 'Das Forum ist gerade nicht erreichbar.', 'Bitte versuchen Sie es in ein paar Minuten noch einmal.');
        }
        if ($fertig) $this->schluss();
        while (ob_get_level()) ob_end_flush();
    }

    /** Antworten, dann arbeiten: Sonst verriete die Dauer, ob eine Adresse bekannt ist. */
    private function schluss(): void {
        $trennt = self::trennt();
        if ($trennt) {
            while (ob_get_level()) ob_end_flush();
            flush();
            function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
        }
        try {
            $this->nacharbeit($trennt ? 10 : 2, $trennt ? 20 : 3);
        } catch (\Throwable $e) {
            error_log('Forum (Nacharbeit): ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
        }
        $dauer = getenv('LIZENZSERVER_TEST') && getenv('FORUM_WARTEN') !== false ? (float)getenv('FORUM_WARTEN') : self::GLEICH_LANG;
        if (!$trennt && $this->gleichLang) usleep((int)max(0, ($dauer - (microtime(true) - $this->beginn)) * 1e6));
    }

    private function datei(string $name): void {
        [$art, $ziel] = self::DATEIEN[$name];
        if (!in_array($_SERVER['HTTP_SEC_FETCH_DEST'] ?? $ziel, [$ziel, 'document'], true)) { http_response_code(403); return; }
        header("Content-Type: $art; charset=utf-8");
        header('Cache-Control: ' . (self::get('v') !== '' ? 'public, max-age=31536000, immutable' : 'no-cache'));
        readfile(dirname(__DIR__) . '/assets/' . $name);
    }

    public static function get(string $k): string { return is_string($_GET[$k] ?? null) && mb_check_encoding($_GET[$k], 'UTF-8') ? mb_substr($_GET[$k], 0, 200) : ''; }

    private static function feld(string $k): string { return is_string($_POST[$k] ?? null) && mb_check_encoding($_POST[$k], 'UTF-8') ? $_POST[$k] : ''; }

    private function ansicht(string $fehler = '', ?Rueckfrage $frage = null): Ansicht {
        return new Ansicht($this->themen, $this->konten, $this->texte, $this->zugang, $this->boten, $this->d, $this->wer, $this->basis, $this->einst['forum'], $fehler !== '' ? '' : (self::MELDUNGEN[self::get('m')] ?? ''), $fehler, $frage);
    }

    /** @param array<string,mixed> $p */
    private function weiter(array $p, string $meldung = '', string $anker = ''): void {
        if ($meldung !== '') $p['m'] = $meldung;
        http_response_code(303);
        header('Location: ' . $this->basis . '/' . ($p ? '?' . http_build_query($p) : '') . $anker);
    }

    // ---- Seiten

    private function regelnOffen(): bool { return $this->wer !== null && !$this->wer['herausgeber'] && ($this->wer['regeln'] < $this->texte->fassung() || $this->wer['name'] === ''); }

    private function seite(string $fehler = '', ?Rueckfrage $frage = null): void {
        header('Content-Type: text/html; charset=utf-8');
        $s = self::get('s');
        if (self::get('datei') !== '' && $this->wer && !$this->regelnOffen() && $fehler === '' && !$frage && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $this->herunterladen((int)self::get('datei')); return; }
        $a = $this->ansicht($fehler, $frage);
        if (in_array($s, self::OFFEN, true)) { echo $a->offen($s); return; }
        if (!$this->wer) { echo $a->anmeldung($s); return; }
        if ($this->regelnOffen()) { echo $a->bestaetigen(); return; }
        if (self::get('q') !== '' && !$this->d->versuch('suche:' . $this->wer['id'], 60, 60)) { echo $this->ansicht('Bitte einen Moment warten und dann noch einmal suchen.')->mitglied('', true); return; }
        echo $a->mitglied($s);
    }

    /** Datei an einem Beitrag. Ohne Anmeldung erscheint wie überall die Anmeldeseite. */
    private function herunterladen(int $nr): void {
        $x = (new Dateien($this->d))->eins($nr);
        if ($x) { Dateien::ausgeben($x); return; }
        http_response_code(404);
        echo $this->ansicht('Diese Datei gibt es nicht mehr.')->mitglied('');
    }

    // ---- Aktionen

    private function post(): void {
        $aktion = self::feld('aktion');
        $recht = self::AKTIONEN[$aktion] ?? '';
        try {
            // Größer als das Formular sein darf: PHP verwirft dann alles, auch den Text
            if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) throw new Fehler('Die Dateien waren zu groß, es ist nichts angekommen. Gehen Sie im Browser auf „Zurück“, meist steht Ihr Text dort noch. Erlaubt sind 2 MB je Datei und 4,5 MB zusammen.', 413);
            if ($recht === '') throw new Fehler('Diese Aktion gibt es nicht.', 400);
            if ($recht !== 'marke' && !hash_equals($this->zugang->marke(), self::feld('csrf')))
                throw new Fehler($this->wer || in_array($recht, ['offen', 'marke'], true) ? 'Die Seite war zu lange offen. Bitte noch einmal absenden.' : 'Ihre Anmeldung ist abgelaufen. Bitte melden Sie sich neu an.', 403);
            $w = $this->wer;
            if (in_array($recht, ['sitzung', 'mitglied', 'leitung', 'herausgeber'], true) && (!$w || ($recht !== 'sitzung' && $this->regelnOffen()))) {
                throw new Fehler(!$w ? 'Bitte melden Sie sich an.' : (in_array($aktion, self::SCHREIBEN, true) ? 'Noch nicht gesendet. Bitte bestätigen Sie zuerst die Regeln.' : ''), 403);
            }
            if (($recht === 'leitung' && !$w['leitung']) || ($recht === 'herausgeber' && !$w['herausgeber'])) throw new Fehler('Dafür haben Sie kein Recht.', 403);
            $this->tun($aktion, $w ?? []);
        } catch (Rueckfrage | Fehler $f) {
            // Diese eine Aktion darf im Hintergrund laufen (siehe bedienen). Sie antwortet deshalb nie mit einer Seite, sonst könnte ein fremdes Skript auf derselben Adresse mitlesen.
            if ($aktion === 'aehnlich') { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); echo '[]'; return; }
            if ($f instanceof Fehler) {
                http_response_code($f->getCode() >= 400 ? $f->getCode() : 422);
                $this->seite($f->getMessage());
                return;
            }
            http_response_code(422);
            $this->seite('', $f);
        }
    }

    /** Dateien dieser Anfrage, geprüft. $schon = so viele hängen schon am Beitrag */
    private function dateien(int $schon = 0): array {
        [$da, $fehler] = Dateien::anfrage();
        if ($fehler !== '') throw new Fehler($fehler);
        $geprueft = Dateien::pruefen($da, Dateien::erlaubt($this->einst['forum']), $schon);
        if (Dateien::ungesehen($geprueft) && self::feld('ungesehen') !== '1') throw new Fehler('In Bilder und PDF kann das Forum nicht hineinsehen. Bitte prüfen Sie selbst, dass keine Patientendaten darin stehen, und setzen Sie den Haken.');
        return $geprueft;
    }

    /** Text und Dateien auf mögliche Patientendaten prüfen; bestätigt gilt genau dieser Wortlaut mit genau diesen Dateien. */
    private function pruefen(array $dateien, string ...$texte): void {
        $funde = array_values(array_unique(array_merge(...array_map(Text::funde(...), $texte))));
        $in = Dateien::funde($dateien);
        if (!$funde && !$in) return;
        $wert = substr($this->d->pruefwert('geprueft', $this->wer['id'] . '|' . implode("\n\0", [...array_map(Text::sauber(...), $texte), ...array_map(static fn(array $x): string => $x['name'] . '|' . $x['pruef'], $dateien)])), 0, 32);
        if (!hash_equals($wert, self::feld('geprueft'))) throw new Rueckfrage($funde, $wert, $in);
    }

    /** Zustand der Liste links behalten */
    private static function liste(): array { return array_filter(['b' => self::get('b'), 'f' => self::get('f'), 'q' => self::get('q'), 'seite' => self::get('seite')], static fn(string $x): bool => $x !== ''); }

    private function tun(string $aktion, array $w): void {
        $ich = (int)($w['id'] ?? 0);
        $nr = max(0, (int)self::feld('id'));
        switch ($aktion) {
            // Anmeldung
            case 'code':
                $this->gleichLang = true;
                $danach = $this->zugang->anfordern(self::feld('email'), $this->boten);
                $this->danach[] = $danach;
                $this->weiter(['s' => 'code'] + (self::get('t') !== '' ? ['t' => (int)self::get('t')] : []));
                return;
            case 'anmelden': case 'waehlen':
                $bleibt = self::feld('bleibt') === '1';
                $t = (int)self::get('t');
                if ($aktion === 'waehlen') $this->zugang->waehlen((int)self::feld('praxis'), $bleibt);
                elseif (!$this->zugang->einloesen(self::feld('code'), $bleibt, self::feld('verknuepfen') === '1')) { $this->weiter(['s' => 'waehlen'] + ($t ? ['t' => $t] : []) + ($bleibt ? ['bleibt' => 1] : [])); return; }
                $this->weiter($t > 0 ? ['t' => $t] : []);
                return;
            case 'ablehnen': $this->zugang->ablehnen((int)self::feld('praxis')); $this->weiter(['s' => 'waehlen'], 'abgelehnt'); return;
            case 'zurueck': $this->zugang->zurueck(); $this->weiter([]); return;
            case 'eintritt': $this->zugang->eintreten(self::feld('marke')); $this->weiter([]); return;
            case 'einsprung': $this->zugang->einspringen(self::feld('marke')) ? $this->weiter([]) : $this->weiter([], 'verknuepfen'); return;
            case 'ab':
                $k = $this->boten->abpruefen(self::feld('k')) ?? throw new Fehler('Dieser Link gilt nicht.');
                $this->boten->abbestellen(...$k);
                $this->weiter(['s' => 'ab'], 'ab');
                return;
            case 'abmelden': $this->zugang->abmelden(); $this->weiter([], 'abgemeldet'); return;
            case 'loesen': $this->zugang->loesen($ich); $this->weiter(['s' => 'konto'], 'geloest'); return;
            case 'ueberall-abmelden': $this->zugang->ueberallAbmelden($ich); $this->weiter([], 'abgemeldet'); return;
            case 'bestaetigen':
                if (self::feld('regeln') !== '1' || self::feld('datenschutz') !== '1') throw new Fehler('Bitte beide Punkte bestätigen.');
                $this->konten->name($ich, self::feld('name'));
                $this->d->tun('UPDATE konten SET regeln=?, regeln_zeit=? WHERE id=?', $this->texte->fassung(), time(), $ich);
                $this->weiter((int)self::get('t') > 0 ? ['t' => (int)self::get('t')] : []);
                return;
            // Konto
            case 'daten':
                if ($w['herausgeber']) throw new Fehler('Der Herausgeber nutzt den Export in der Verwaltung.');
                $json = $this->konten->daten($ich);
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="praxisherz-forum-meine-daten.json"');
                echo $json;
                return;
            case 'konto-weg':
                if ($w['herausgeber']) throw new Fehler('Dieses Konto lässt sich nicht löschen.');
                $wahl = self::feld('beitraege');
                if (!in_array($wahl, ['behalten', 'entfernen'], true)) throw new Fehler('Bitte wählen, was mit Ihren Beiträgen geschehen soll.');
                $this->konten->entfernen($ich, $wahl === 'entfernen');
                $this->d->leeren();
                $this->zugang->abmelden();
                $this->weiter([], 'kontoweg');
                return;
            case 'name': $this->konten->name($ich, self::feld('name')); $this->weiter(['s' => 'konto'], 'gespeichert'); return;
            case 'news': $this->d->tun('UPDATE konten SET news_mail=? WHERE id=?', self::feld('an') === '1', $ich); $this->weiter(['s' => 'konto'], 'gespeichert'); return;
            // Mitarbeitende
            case 'einladen':
            case 'nochmal':
                $k = $aktion === 'einladen' ? $this->konten->einladen((int)$w['praxis'], self::feld('email')) : $this->konten->nochmal((int)$w['praxis'], $nr);
                if ($k) $this->boten->legen('einladung', $k, ['praxis' => $w['praxisname']]);
                $this->weiter(['s' => 'team'], 'eingeladen');
                return;
            case 'entfernen':
                $k = $this->konten->eins($nr);
                if (!$k || $k['praxis'] !== $w['praxis'] || $k['id'] === $ich || $k['stand'] === 'weg') throw new Fehler('Diese Person lässt sich nicht entfernen.', 403);
                if ($k['stand'] === 'gesperrt') throw new Fehler('Diese Person ist vom Herausgeber gesperrt. Bitte wenden Sie sich an ihn (Seite „Kontakt“).', 403);
                $this->konten->entfernen($nr, false, $this->boten);
                $this->weiter(['s' => 'team'], 'entfernt');
                return;
            case 'behalten': $this->d->tun('UPDATE konten SET war_leitung=0 WHERE id=? AND praxis=? AND id<>?', $nr, (int)$w['praxis'], $ich); $this->weiter(['s' => 'team'], 'gespeichert'); return;
            // Schreiben
            case 'aehnlich':
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($this->d->versuch('aehnlich:' . $ich, 120, 60) ? $this->themen->aehnlich(self::feld('titel')) : [], JSON_UNESCAPED_UNICODE);
                return;
            case 'thema':
                if (self::feld('suchen') !== '') {        // ohne Skript: nur passende Themen zeigen
                    if (!$this->d->versuch('aehnlich:' . $ich, 120, 60)) throw new Fehler('Bitte einen Moment warten und dann noch einmal suchen.');
                    $this->seite(Dateien::anfrage()[1]);
                    return;
                }
                Themen::titelPruefen(self::feld('titel'));
                Themen::textPruefen(self::feld('text'));
                $dateien = $this->dateien();
                $this->pruefen($dateien, self::feld('titel'), self::feld('text'));
                $t = $this->themen->anlegen($w, self::feld('bereich'), self::feld('titel'), self::feld('text'), self::feld('folgen') === '1', $dateien);
                $this->weiter(['t' => $t], 'gesendet');
                return;
            case 'antwort':
                Themen::textPruefen(self::feld('text'));
                $dateien = $this->dateien();
                $this->pruefen($dateien, self::feld('text'));
                $neu = $this->themen->ersterNeue($nr, $w);        // beim Schreiben dazugekommen: dorthin statt zum eigenen Beitrag
                $id = $this->themen->antworten($w, $nr, self::feld('text'), self::feld('folgen') === '1', $dateien);
                $this->weiter(['t' => $nr, 'p' => $this->themen->seiteVon($nr, $neu ?: $id)] + self::liste(), $neu ? 'inzwischen' : 'gesendet', '#b' . ($neu ?: $id));
                return;
            case 'aendern':
                $this->themen->eigener($w, $nr);
                $weg = array_values(array_unique(array_map('intval', array_filter(is_array($_POST['weg'] ?? null) ? $_POST['weg'] : [], 'is_string'))));
                $bleibt = array_filter((new Dateien($this->d))->zu([$nr])[$nr] ?? [], static fn(array $x): bool => !in_array((int)$x['id'], $weg, true));
                $dateien = $this->dateien(count($bleibt));
                $this->pruefen($dateien, self::feld('titel'), self::feld('text'));
                $b = $this->themen->aendern($w, $nr, self::feld('titel'), self::feld('text'), (int)self::feld('stand'), $dateien, $weg);
                $this->weiter(['t' => $b['thema'], 'p' => $this->themen->seiteVon((int)$b['thema'], $nr)], 'geaendert', '#b' . $nr);
                return;
            case 'loeschen':
                $b = $this->themen->beitrag($nr);
                $da = $this->themen->loeschen($w, $nr);
                $this->weiter($da ? ['t' => $b['thema']] : [], 'geloescht');
                return;
            case 'loesung': $t = $this->themen->loesung($w, $nr); $this->weiter(['t' => $t, 'p' => $this->themen->seiteVon($t, $nr)] + self::liste(), 'gespeichert', '#b' . $nr); return;
            case 'stimme': $this->themen->stimme($w, $nr, self::feld('an') === '1'); $this->weiter(['t' => $nr] + self::liste(), 'gespeichert'); return;
            case 'folgen': $this->themen->folgen($nr, $ich, self::feld('an') === '1'); $this->weiter((self::get('s') === 'konto' ? ['s' => 'konto'] : ['t' => $nr]) + self::liste(), 'gespeichert'); return;
            case 'gelesen': $this->themen->allesGelesen($ich); $this->weiter(self::liste(), 'gelesen'); return;
            case 'melden':
                $b = $this->themen->beitrag($nr);
                $this->pruefen([], self::feld('text'));
                $this->themen->melden($w, $nr, self::feld('grund'), self::feld('text'));
                $this->weiter(['t' => (int)$b['thema'], 'p' => $this->themen->seiteVon((int)$b['thema'], $nr)], 'gemeldet');
                return;
            // Herausgeber
            case 'mod-loeschen':
                $b = $this->themen->beitrag($nr);
                $this->themen->modLoeschen($w, $nr, self::feld('grund'), self::feld('patient') === '1');
                $this->weiter(['t' => (int)$b['thema'], 'p' => $this->themen->seiteVon((int)$b['thema'], $nr)] + self::liste(), 'geloescht', '#b' . $nr);
                return;
            case 'mod-thema': $this->themen->modThema($w, $nr, self::feld('was') === 'bereich' ? 'bereich:' . self::feld('bereich') : self::feld('was')); $this->weiter(['t' => $nr] + self::liste(), 'gespeichert'); return;
            case 'mod-sperren': $this->konten->sperren($nr, Text::zeile(mb_substr(self::feld('grund'), 0, Themen::GRUND_MAX)), $this->boten); $this->weiter((int)self::get('t') ? ['t' => (int)self::get('t')] + self::liste() : [], 'gesperrt'); return;
            case 'mod-meldung': $this->themen->meldungErledigen($w, $nr, self::feld('ergebnis')); $this->weiter(['s' => 'meldungen'], 'erledigt'); return;
        }
        throw new \LogicException('Aktion ohne Ausführung');
    }
}
