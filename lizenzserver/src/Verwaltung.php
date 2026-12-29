<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Verwaltung des Lizenzservers (Adminpanel) mit Reitern:
 *   /verwaltung                 Lizenzen: Schlüssel ausstellen, verlängern, sperren
 *   /verwaltung/freischaltungen Anfragen der Praxen prüfen, freischalten, ablehnen, beenden (FreiAnsicht)
 *   /verwaltung/regelpakete     Regelpakete und Zusatzinhalte hochladen (FreiAnsicht)
 *   /verwaltung/forum           Forum für freigeschaltete Praxen (ForumVerwaltung.php)
 *   /verwaltung/einstellungen   E-Mail, Zwei-Faktor-Anmeldung, Verbindung zu GitHub
 *   /verwaltung/protokoll       Änderungen und Anfragen der Praxen
 * Anmeldung mit Passwort und – wenn eingerichtet – zweitem Schritt: Code aus einer Authenticator-App, Code per SMS (seven.io) oder einer der
 * Wiederherstellungscodes (für verlorenes Handy). Heikle Einstellungen verlangen das Passwort erneut.
 */
final class Verwaltung {
    private const SEITEN = ['' => 'Lizenzen', '/freischaltungen' => 'Freischaltungen', '/zuordnung' => 'Zuordnungsdatei', '/regelpakete' => 'Regelpakete und Zusatzinhalte', '/forum' => 'Forum', '/einstellungen' => 'Einstellungen', '/protokoll' => 'Protokoll'];
    private string $seite = '';
    private ?ForumVerwaltung $forum = null;

    private function forum(): ForumVerwaltung {
        if (!$this->einrichtung) throw new Fehler('Das Forum ist hier nicht verfügbar.');
        return $this->forum ??= new ForumVerwaltung($this->einrichtung->ordner(), $this->config);
    }

    public function __construct(private Lizenzen $lizenzen, private Quelle $quelle, private array $config, private string $basisPfad, private string $ip,
        private ?Einrichtung $einrichtung = null, private ?Protokoll $protokoll = null, private ?\Closure $sms = null, private ?Zuordnung $zuordnung = null,
        private ?Freischaltungen $frei = null, private ?Regelpakete $regel = null) {}

    /** Zeit für den zweiten Schritt der Anmeldung und Gültigkeit eines SMS-Codes (Sekunden). */
    private const SCHRITT2 = 300;

    private function zweiFaktor(): bool { return !empty($this->config['totp']) || !empty($this->config['sms_nummer']); }

    private int $versuch = 0;

    /** Jeder Versuch zählt, bevor er geprüft wird; gelungen() nimmt den richtigen wieder heraus. */
    private function bremse(): void {
        if ($this->versuch > 0) return;
        $this->lizenzen->erlaubt('login:' . $this->ip, 8, 600);      // räumt Altes weg
        $this->versuch = $this->lizenzen->versuch('login:' . $this->ip, 8, 600);
        if ($this->versuch === 0) throw new Fehler('Zu viele Fehlversuche. Bitte in 10 Minuten erneut versuchen.');
    }

    private function gelungen(): void {
        if ($this->versuch > 0) $this->lizenzen->erlassen($this->versuch);
        $this->versuch = 0;
    }

    /** Sechsstelligen Code per SMS schicken; nur nach geprüftem Passwort bzw. in der Sitzung, gebremst je Anschluss und insgesamt. */
    private function smsSenden(string $nummer, string $zweck, string $text): void {
        if (!$this->sms || empty($this->config['sms_schluessel'])) throw new Fehler('SMS ist nicht eingerichtet.');
        if (!$this->lizenzen->erlaubt('sms:' . $this->ip, 3, 600) || !$this->lizenzen->erlaubt('sms', 10, 3600)) {
            throw new Fehler('Es wurden gerade zu viele SMS verschickt. Bitte in 10 Minuten erneut versuchen.');
        }
        $this->lizenzen->merken('sms:' . $this->ip);
        $this->lizenzen->merken('sms');
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        ($this->sms)($this->config)->senden($nummer, sprintf($text, $code));
        $_SESSION['sms'] = ['wert' => hash('sha256', $zweck . '|' . $code), 'bis' => time() + self::SCHRITT2, 'versuche' => 0, 'zweck' => $zweck];
    }

    private function smsAktiv(string $zweck): bool {
        $s = $_SESSION['sms'] ?? null;
        return is_array($s) && $s['zweck'] === $zweck && $s['bis'] >= time();
    }

    /** SMS-Code prüfen: höchstens 5 Versuche, 5 Minuten gültig, danach neu anfordern. */
    private function smsPruefen(string $zweck): void {
        if (!$this->smsAktiv($zweck)) {
            unset($_SESSION['sms']);
            $this->gelungen();
            throw new Fehler('Kein gültiger SMS-Code mehr. Bitte einen neuen anfordern.');
        }
        $this->bremse();
        $eingabe = preg_replace('/\s+/', '', (string)($_POST['code'] ?? '')) ?? '';
        if (!preg_match('/^\d{6}$/D', $eingabe) || !hash_equals($_SESSION['sms']['wert'], hash('sha256', $zweck . '|' . $eingabe))) {
            if (++$_SESSION['sms']['versuche'] >= 5) unset($_SESSION['sms']);
            throw new Fehler('Der Code aus der SMS stimmt nicht.');
        }
        unset($_SESSION['sms']);
        $this->gelungen();
    }

    private function angemeldet(): void {
        session_regenerate_id(true);
        $_SESSION = ['angemeldet' => time(), 'csrf' => bin2hex(random_bytes(16))];
    }

    /** Erster zweiter Faktor eingeschaltet: Wiederherstellungscodes anlegen ($neu = immer einen neuen Satz). */
    private function codesAnlegen(bool $neu): void {
        if (!$neu && !empty($this->config['wiederherstellung'])) return;
        [$codes, $werte] = Wiederherstellung::erzeugen();
        $this->speichern(['wiederherstellung' => $werte]);
        $_SESSION['codes_zeigen'] = $codes;
        $this->log('Neue Wiederherstellungscodes erzeugt.');
    }

    /** Nach dem Ausschalten eines Wegs: ohne zweiten Faktor gibt es auch keine Wiederherstellungscodes mehr. */
    private function nachAus(): void {
        if (!$this->zweiFaktor() && isset($this->config['wiederherstellung'])) $this->speichern(['wiederherstellung' => null]);
    }

    /** Zweiter Schritt der Anmeldung (nach richtigem Passwort, höchstens 5 Minuten). Liefert eine Meldung. */
    private function zweiterSchritt(string $aktion): string {
        if ($aktion === 'zweit-abbrechen') {
            unset($_SESSION['schritt2'], $_SESSION['sms']);
            return '';
        }
        if (empty($_SESSION['schritt2']) || time() - (int)$_SESSION['schritt2'] > self::SCHRITT2) {
            unset($_SESSION['schritt2'], $_SESSION['sms']);
            throw new Fehler('Die Zeit für den zweiten Schritt ist abgelaufen. Bitte erneut mit dem Passwort anmelden.');
        }
        $this->bremse();
        switch ($aktion) {
            case 'zweit-app':
                if (empty($this->config['totp'])) throw new Fehler('Die Authenticator-App ist nicht eingerichtet.');
                $this->codePruefen((string)$this->config['totp']);
                $this->angemeldet();
                return '';
            case 'zweit-sms-senden':
                $this->gelungen();
                if (empty($this->config['sms_nummer'])) throw new Fehler('Für die Anmeldung ist keine Handynummer eingerichtet.');
                $this->smsSenden((string)$this->config['sms_nummer'], 'anmelden', 'Praxisherz-Lizenzserver: Ihr Anmeldecode lautet %s. Er gilt 5 Minuten. Bitte nicht weitergeben.');
                return 'Code per SMS an ' . Sms::maskiert((string)$this->config['sms_nummer']) . ' geschickt.';
            case 'zweit-sms':
                $this->smsPruefen('anmelden');
                $this->angemeldet();
                return '';
            case 'zweit-code':
                $rest = Wiederherstellung::einloesen((array)($this->config['wiederherstellung'] ?? []), (string)($_POST['code'] ?? ''));
                if ($rest === null) {
                    throw new Fehler('Der Wiederherstellungscode stimmt nicht (oder wurde schon verwendet).');
                }
                $this->gelungen();
                $this->speichern(['wiederherstellung' => $rest]);
                $this->log('Anmeldung mit einem Wiederherstellungscode (noch ' . count($rest) . ' übrig).');
                $this->angemeldet();
                return 'Angemeldet mit einem Wiederherstellungscode, noch ' . count($rest) . ' übrig. Richten Sie unter Einstellungen → Zwei-Faktor-Anmeldung die App bzw. die Handynummer neu ein'
                    . ($rest === [] ? ' und erzeugen Sie neue Wiederherstellungscodes.' : '.');
        }
        throw new Fehler('Unbekannte Aktion.');
    }

    private static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    private static function datum(int $t, bool $zeit = false): string {
        return $t > 0 ? (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format($zeit ? 'd.m.Y H:i' : 'd.m.Y') : '–';
    }

    /** Datum aus dem Formular (JJJJ-MM-TT) als Tagesende; leer = 0 (unbefristet). */
    public static function bis(string $eingabe): int {
        if ($eingabe === '') return 0;
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $eingabe, new \DateTimeZone('Europe/Berlin'));
        if (!$d || $d->format('Y-m-d') !== $eingabe) throw new Fehler('Datum ungültig.');
        return $d->setTime(23, 59, 59)->getTimestamp();
    }

    private function log(string $text): void { $this->protokoll?->schreiben('verwaltung', $text); }

    private function feld(string $name, int $max = 500): string { return mb_substr(trim((string)($_POST[$name] ?? '')), 0, $max); }

    /** Passwort erneut prüfen; mit Bremse gegen Durchprobieren. */
    private function passwortPruefen(string $nein): void {
        $this->bremse();
        if (!password_verify((string)($_POST['passwort'] ?? ''), (string)$this->config['passwort_hash'])) {
            throw new Fehler('Passwort falsch. ' . $nein);
        }
        $this->gelungen();
    }

    /** Code aus der Authenticator-App prüfen (jeder Code nur einmal). */
    private function codePruefen(string $geheim): void {
        $this->bremse();
        $letzter = (int)$this->lizenzen->wert('totp:letzter');
        $schritt = Totp::pruefen($geheim, (string)($_POST['code'] ?? ''), time(), $letzter);
        if ($schritt === 0) {
            throw new Fehler('Der Code aus der App stimmt nicht (oder wurde schon verwendet).');
        }
        $this->gelungen();
        $this->lizenzen->wertSetzen('totp:letzter', (string)$schritt);
    }

    private function speichern(array $werte): void {
        if (!$this->einrichtung) throw new Fehler('Einstellungen lassen sich hier nicht speichern.');
        $this->config = $this->einrichtung->setzen($this->config, $werte);
    }

    public function ausgeben(string $pfad, string $methode): void {
        session_name('phlizenz');
        session_set_cookie_params(['httponly' => true, 'secure' => !getenv('LIZENZSERVER_TEST'), 'samesite' => 'Strict', 'path' => '/']);
        session_start();
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Frame-Options: DENY');
        $unter = (string)substr($pfad, strlen('/verwaltung'));
        $this->seite = str_starts_with($pfad, '/verwaltung') && isset(self::SEITEN[$unter]) ? $unter : '';
        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
        $meldung = '';
        $neu = '';
        $fehler = '';
        if ($methode === 'POST') {
            try {
                if ($_POST === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) throw new Fehler('Das war zu viel auf einmal. Bitte weniger oder kleinere Dateien hochladen.');
                if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new Fehler('Sitzung abgelaufen. Bitte die Seite neu laden.');
                $aktion = (string)($_POST['aktion'] ?? '');
                if ($aktion === 'anmelden') {
                    $this->passwortPruefen('');
                    if (!$this->zweiFaktor()) {
                        $this->angemeldet();
                    } elseif (!empty($this->config['totp']) && trim((string)($_POST['code'] ?? '')) !== '') {
                        // Passwort und App-Code in einem Formular (z. B. vom Passwortmanager ausgefüllt)
                        $this->codePruefen((string)$this->config['totp']);
                        $this->angemeldet();
                    } else {
                        session_regenerate_id(true);
                        unset($_SESSION['sms']);
                        $_SESSION['schritt2'] = time();
                    }
                } elseif (str_starts_with($aktion, 'zweit-') && empty($_SESSION['angemeldet'])) {
                    $meldung = $this->zweiterSchritt($aktion);
                } elseif (empty($_SESSION['angemeldet'])) {
                    throw new Fehler('Bitte anmelden.');
                } else {
                    [$meldung, $neu] = $this->aktion($aktion);
                }
            } catch (Fehler $e) {
                $fehler = $e->getMessage();
            }
        }
        // Sitzung endet nach 30 Minuten ohne Anmeldung.
        if (!empty($_SESSION['schritt2']) && time() - (int)$_SESSION['schritt2'] > self::SCHRITT2) unset($_SESSION['schritt2'], $_SESSION['sms']);
        if (!empty($_SESSION['angemeldet']) && time() - (int)$_SESSION['angemeldet'] > 1800) $_SESSION = ['csrf' => bin2hex(random_bytes(16))];
        elseif (!empty($_SESSION['angemeldet'])) $_SESSION['angemeldet'] = time();
        header('Content-Type: text/html; charset=utf-8');
        // Eintritt ins Forum: Das eine Formular darf dorthin
        if ($ziel = (string)$this->forum?->ursprung()) header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self' $ziel; frame-ancestors 'none'; base-uri 'none'");
        echo $this->rahmen(empty($_SESSION['angemeldet']) ? $this->anmeldung() : $this->inhalt($neu), $fehler, $meldung);
    }

    /** Eine Aktion ausführen; liefert [Meldung, neuer Schlüssel]. */
    private function aktion(string $aktion): array {
        $id = (int)($_POST['id'] ?? 0);
        if (in_array($aktion, ForumVerwaltung::AKTIONEN, true)) {
            return [$this->forum()->aktion($aktion, $id, function (array $w): array { $this->speichern($w); return $this->config; }, fn() => $this->passwortPruefen('Nichts wurde geändert.'), $this->log(...)), ''];
        }
        switch ($aktion) {
            case 'abmelden':
                if (!empty($this->config['forum'])) $this->forum()->abmelden();
                $_SESSION = [];
                session_regenerate_id(true);
                $_SESSION['csrf'] = bin2hex(random_bytes(16));
                return ['Abgemeldet.', ''];
            case 'zuordnung-hochladen': case 'zuordnung-gelten': case 'zuordnung-zurueck': return [$this->zuordnungAktion($aktion, $id), ''];
            case 'frei-merken': case 'frei-ja': case 'frei-nein': case 'frei-code': case 'frei-ende': case 'frei-loeschen': return [$this->freiAnsicht()->aktion($aktion, $id, $this->feld(...)), ''];
            case 'frei-abstand': return [$this->freiAnsicht()->abstandSetzen($this->feld('abstand', 2)), ''];
            case 'frei-mehrere': return [$this->freiAnsicht()->mehrereLoeschen($_POST['nr'] ?? null), ''];
            case 'regel-hochladen': case 'regel-weg':
                $this->passwortPruefen('Nichts geändert.');
                return [$this->freiAnsicht()->regelAktion($aktion, $this->feld('pfad', 200)), ''];
            case 'post-speichern': case 'post-test': return [$this->postAktion($aktion), ''];
            // Lizenzen
            case 'ausstellen':
                $typ = (string)($_POST['typ'] ?? '');
                $neu = $this->lizenzen->ausstellen((string)($_POST['praxis'] ?? ''), $typ, self::bis((string)($_POST['bis'] ?? '')), (string)($_POST['notiz'] ?? ''));
                $this->log('Schlüssel ausgestellt für „' . $this->feld('praxis', 120) . '“ (' . ($typ === 'demo' ? 'Demo' : 'Voll') . ').');
                return ['', $neu];
            case 'sperren': $this->lizenzen->sperren($id, true); $this->log('Lizenz ' . $id . ' gesperrt.'); return ['Schlüssel gesperrt.', ''];
            case 'entsperren': $this->lizenzen->sperren($id, false); $this->log('Lizenz ' . $id . ' entsperrt.'); return ['Sperre aufgehoben.', ''];
            case 'verlaengern':
                $this->lizenzen->verlaengern($id, self::bis((string)($_POST['bis'] ?? '')));
                $this->log('Lizenz ' . $id . ': Ablaufdatum auf ' . ($this->feld('bis', 10) ?: 'unbefristet') . ' gesetzt.');
                return ['Ablaufdatum geändert.', ''];
            case 'umwandeln': $this->lizenzen->umwandeln($id); $this->log('Lizenz ' . $id . ' in Vollschlüssel umgewandelt.'); return ['In Vollschlüssel umgewandelt (unbefristet).', ''];
            case 'server-loesen': $this->lizenzen->serverLoesen($id); $this->log('Lizenz ' . $id . ': Server gelöst.'); return ['Bindung gelöst. Der nächste Server, der sich meldet, wird neu gebunden.', ''];
            case 'loeschen':
                $this->lizenzen->loeschen($id);
                $this->log('Lizenz ' . $id . ' gelöscht.');
                return ['Schlüssel gelöscht.', ''];
            // Einstellungen
            case 'quelle': return ['GitHub: ' . $this->quelle->pruefen(), ''];
            case 'totp-start':
                $_SESSION['totp_neu'] = Totp::geheim();
                return ['', ''];
            case 'totp-abbrechen':
                unset($_SESSION['totp_neu']);
                return ['', ''];
            case 'totp-an':
                $geheim = (string)($_SESSION['totp_neu'] ?? '');
                if ($geheim === '') throw new Fehler('Bitte zuerst „Einrichten“ anklicken.');
                $this->passwortPruefen('Die App wurde nicht eingerichtet.');
                $this->codePruefen($geheim);
                $vorher = !empty($this->config['totp']);
                $this->speichern(['totp' => $geheim]);
                unset($_SESSION['totp_neu']);
                $this->codesAnlegen(false);
                $this->log($vorher ? 'Authenticator-App neu eingerichtet (altes Gerät gilt nicht mehr).' : 'Zwei-Faktor-Anmeldung mit Authenticator-App eingeschaltet.');
                return [$vorher ? 'App neu eingerichtet. Codes des alten Geräts gelten nicht mehr.' : 'Authenticator-App eingerichtet. Ab der nächsten Anmeldung brauchen Sie nach dem Passwort einen zweiten Schritt.', ''];
            case 'totp-aus':
                if (empty($this->config['totp'])) throw new Fehler('Die Authenticator-App ist nicht eingerichtet.');
                $this->passwortPruefen('Die App bleibt eingerichtet.');
                $this->speichern(['totp' => null]);
                $this->nachAus();
                $this->log('Authenticator-App für die Anmeldung entfernt.');
                return ['Authenticator-App entfernt.' . ($this->zweiFaktor() ? '' : ' Die Anmeldung braucht jetzt nur noch das Passwort.'), ''];
            // SMS als zweiter Weg
            case 'sms-zugang':
                $this->passwortPruefen('Nichts wurde gespeichert.');
                $schluessel = $this->feld('schluessel', 120);
                $absender = $this->feld('absender', 11);
                $werte = ['sms_absender' => $absender !== '' ? $absender : null];
                if ($schluessel !== '') $werte['sms_schluessel'] = $schluessel;
                elseif (empty($this->config['sms_schluessel'])) throw new Fehler('Bitte den API-Schlüssel von seven.io eintragen.');
                new Sms((string)($werte['sms_schluessel'] ?? $this->config['sms_schluessel']), $absender);
                $this->speichern($werte);
                $this->log('SMS-Zugang (seven.io) gespeichert.');
                return ['SMS-Zugang gespeichert. Jetzt die Handynummer eintragen und bestätigen.', ''];
            case 'sms-nummer':
                $this->passwortPruefen('Es wurde keine SMS verschickt.');
                $nummer = Sms::nummer($this->feld('nummer', 30));
                $this->smsSenden($nummer, 'nummer:' . $nummer, 'Praxisherz-Lizenzserver: Ihr Bestätigungscode lautet %s. Er gilt 5 Minuten.');
                $_SESSION['sms_neu'] = $nummer;
                return ['Code an ' . Sms::maskiert($nummer) . ' geschickt. Bitte unten eintragen.', ''];
            case 'sms-bestaetigen':
                $nummer = (string)($_SESSION['sms_neu'] ?? '');
                if ($nummer === '') throw new Fehler('Bitte zuerst die Handynummer eintragen.');
                $this->bremse();
                $this->smsPruefen('nummer:' . $nummer);
                $vorher = !empty($this->config['sms_nummer']);
                $this->speichern(['sms_nummer' => $nummer]);
                unset($_SESSION['sms_neu']);
                $this->codesAnlegen(false);
                $this->log($vorher ? 'Handynummer für die Anmeldung geändert.' : 'Zwei-Faktor-Anmeldung per SMS eingeschaltet.');
                return ['Handynummer ' . Sms::maskiert($nummer) . ' bestätigt. Bei der Anmeldung können Sie sich jetzt einen Code per SMS schicken lassen.', ''];
            case 'sms-abbrechen':
                unset($_SESSION['sms_neu'], $_SESSION['sms']);
                return ['', ''];
            case 'sms-aus':
                if (empty($this->config['sms_nummer'])) throw new Fehler('SMS ist für die Anmeldung nicht eingerichtet.');
                $this->passwortPruefen('SMS bleibt eingerichtet.');
                $this->speichern(['sms_nummer' => null]);
                $this->nachAus();
                $this->log('SMS für die Anmeldung ausgeschaltet.');
                return ['SMS für die Anmeldung ausgeschaltet.' . ($this->zweiFaktor() ? '' : ' Die Anmeldung braucht jetzt nur noch das Passwort.'), ''];
            case 'codes-neu':
                if (!$this->zweiFaktor()) throw new Fehler('Wiederherstellungscodes gibt es nur mit eingeschalteter Zwei-Faktor-Anmeldung.');
                $this->passwortPruefen('Die bisherigen Codes gelten weiter.');
                $this->codesAnlegen(true);
                return ['Neue Wiederherstellungscodes erzeugt. Die bisherigen gelten nicht mehr.', ''];
        }
        throw new Fehler('Unbekannte Aktion.');
    }

    private function csrf(): string { return '<input type="hidden" name="csrf" value="' . self::h($_SESSION['csrf']) . '">'; }

    private function adresse(string $seite): string { return self::h($this->basisPfad . '/verwaltung' . $seite); }

    private function ziel(): string { return $this->adresse($this->seite); }

    private function rahmen(string $inhalt, string $fehler, string $meldung): string {
        $css = self::h(str_ends_with($this->basisPfad, '.php') ? rtrim(dirname($this->basisPfad), '/') : $this->basisPfad) . '/verwaltung.css';
        $kopf = '';
        if (!empty($_SESSION['angemeldet'])) {
            $kopf = '<nav class="reiter" aria-label="Bereiche">';
            foreach (self::SEITEN as $s => $name) $kopf .= '<a href="' . $this->adresse($s) . '"' . ($s === $this->seite ? ' aria-current="page"' : '') . '>' . self::h($name) . ($s === '/freischaltungen' && $this->frei && ($n = $this->frei->offene()) ? ' <span class="marke gelb">' . $n . ' offen</span>' : '') . '</a>';
            $kopf .= '<form method="post" action="' . $this->ziel() . '" class="abmelden">' . $this->csrf() . '<input type="hidden" name="aktion" value="abmelden"><button class="klein">Abmelden</button></form></nav>';
        }
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Praxisherz – Lizenzen</title><link rel="stylesheet" href="' . $css . '"></head><body><main><h1>Praxisherz – Lizenzen</h1>' . $kopf
            . ($fehler !== '' ? '<p class="fehler" role="alert">' . self::h($fehler) . '</p>' : '') . ($meldung !== '' ? '<p class="ok" role="status">' . self::h($meldung) . '</p>' : '')
            . $inhalt . '<p class="fuss"><small>Lizenzserver ' . self::h(self::version()) . '</small></p></main></body></html>';
    }

    /** Fassung aus lizenzserver/VERSION (zeigt, ob die hochgeladenen Dateien wirklich laufen). */
    public static function version(): string {
        $v = trim((string)@file_get_contents(dirname(__DIR__) . '/VERSION'));
        return preg_match('/^[0-9A-Za-z.+-]{1,40}$/D', $v) ? $v : 'unbekannt';
    }

    private function anmeldung(): string {
        if (!empty($_SESSION['schritt2']) && $this->zweiFaktor()) return $this->zweiteSeite();
        return '<form method="post" action="' . $this->ziel() . '" class="karte schmal">' . $this->csrf() . '<input type="hidden" name="aktion" value="anmelden">'
            . '<label>Passwort <input type="password" name="passwort" autocomplete="current-password" required autofocus></label>'
            . '<button>Anmelden</button></form>';
    }

    private function formular(string $aktion, string $inhalt, string $klasse = 'raster'): string {
        return '<form method="post"' . (str_contains($inhalt, 'type="file"') ? ' enctype="multipart/form-data"' : '') . ' action="' . $this->ziel() . '" class="' . $klasse . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="' . $aktion . '">' . $inhalt . '</form>';
    }

    private static function codeFeld(string $titel, bool $fokus = false): string {
        return '<label>' . $titel . ' <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required' . ($fokus ? ' autofocus' : '') . '></label>';
    }

    /** Zweiter Schritt der Anmeldung: App-Code, SMS-Code oder Wiederherstellungscode. */
    private function zweiteSeite(): string {
        $app = !empty($this->config['totp']);
        $nummer = (string)($this->config['sms_nummer'] ?? '');
        $out = '<section class="karte schmal"><h2>Zweiter Schritt</h2>';
        if ($app) $out .= $this->formular('zweit-app', self::codeFeld('Code aus der Authenticator-App', !$this->smsAktiv('anmelden')) . '<button>Anmelden</button>');
        if ($nummer !== '') {
            $an = Sms::maskiert($nummer);
            if ($this->smsAktiv('anmelden')) {
                $out .= $this->formular('zweit-sms', self::codeFeld('Code aus der SMS an ' . self::h($an), true) . '<button>Anmelden</button>')
                    . $this->formular('zweit-sms-senden', '<button class="klein">Neuen Code schicken</button>', 'knoepfe');
            } else {
                $out .= ($app ? '<p>Oder:</p>' : '') . $this->formular('zweit-sms-senden', '<button' . ($app ? ' class="klein"' : '') . '>Code per SMS an ' . self::h($an) . ' schicken</button>', 'knoepfe');
            }
        }
        $out .= '<details><summary>Kein Zugriff auf App oder Handy?</summary>'
            . (!empty($this->config['wiederherstellung'])
                ? $this->formular('zweit-code', '<label>Wiederherstellungscode <input name="code" autocomplete="off" spellcheck="false" pattern="[A-Za-z2-9 -]{8,10}" maxlength="10" placeholder="ABCD-EFGH" required></label><button>Anmelden</button>')
                    . '<p><small>Einer der zehn Codes, die beim Einrichten angezeigt wurden. Jeder Code gilt nur einmal.</small></p>'
                : '<p>Es sind keine Wiederherstellungscodes mehr übrig.</p>')
            . '<p><small>Notweg ohne Codes: per FTP in <code>daten/config.php</code> die Zeilen <code>\'totp\'</code> und <code>\'sms_nummer\'</code> löschen. Danach genügt das Passwort.</small></p></details>'
            . $this->formular('zweit-abbrechen', '<button class="klein">Abbrechen</button>', 'knoepfe') . '</section>';
        return $out;
    }

    private function inhalt(string $neu): string {
        return match ($this->seite) {
            '/freischaltungen' => $this->freiAnsicht()->seite(),
            '/regelpakete' => $this->freiAnsicht()->regelSeite(),
            '/zuordnung' => $this->zuordnungSeite(),
            '/forum' => $this->forum()->seite($this->formular(...)),
            '/einstellungen' => $this->einstellungSeite(),
            '/protokoll' => $this->protokollSeite(),
            default => $this->lizenzSeite($neu),
        };
    }

    /** Kleines Formular mit einem Knopf; $felder: weitere versteckte Felder. */
    private function knopf(int $id, string $aktion, string $text, string $klasse = '', array $felder = []): string {
        $mehr = '';
        foreach ($felder as $k => $v) $mehr .= '<input type="hidden" name="' . self::h($k) . '" value="' . self::h((string)$v) . '">';
        return '<form method="post" action="' . $this->ziel() . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $id . '">'
            . $mehr . '<button class="klein ' . $klasse . '">' . self::h($text) . '</button></form>';
    }

    private function lizenzSeite(string $neu): string {
        $out = '';
        if ($neu !== '') {
            $out .= '<section class="karte neu"><h2>Neuer Schlüssel</h2><p class="schluessel">' . self::h($neu) . '</p>'
                . '<p><strong>Jetzt kopieren und an die Praxis geben.</strong> Der Schlüssel wird hier nicht noch einmal angezeigt. Die Praxis trägt ihn unter „Einrichtung → Lizenz“ ein.</p></section>';
        }
        $in30 = (new \DateTimeImmutable('+30 days', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d');
        $out .= '<section class="karte"><h2>Schlüssel ausstellen</h2><form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf() . '<input type="hidden" name="aktion" value="ausstellen">'
            . '<label>Praxis <input name="praxis" maxlength="120" required placeholder="Praxis Dr. Beispiel"></label>'
            . '<label>Art <select name="typ"><option value="demo">Demo (läuft ab)</option><option value="voll">Vollschlüssel</option></select></label>'
            . '<label>Gültig bis <input type="date" name="bis" value="' . $in30 . '"><small>Demo: Pflicht. Vollschlüssel: leer = unbefristet.</small></label>'
            . '<label>Notiz <input name="notiz" maxlength="500"></label><button>Ausstellen</button></form></section>';
        $zeilen = '';
        foreach ($this->lizenzen->liste() as $l) {
            $id = (int)$l['id'];
            $abgelaufen = (int)$l['gueltig_bis'] !== 0 && time() > (int)$l['gueltig_bis'];
            $stand = (int)$l['gesperrt'] ? '<span class="marke rot">gesperrt</span>' : ($abgelaufen ? '<span class="marke gelb">abgelaufen</span>' : '<span class="marke gruen">gültig</span>');
            $zeilen .= '<tr><td><strong>' . self::h($l['praxis']) . '</strong>' . ($l['notiz'] !== '' ? '<br><small>' . self::h($l['notiz']) . '</small>' : '') . '</td>'
                . '<td>' . ($l['typ'] === 'demo' ? 'Demo' : 'Voll') . '<br><small>…-' . self::h($l['kurz']) . '</small></td>'
                . '<td>' . $stand . '<br><small>bis ' . ((int)$l['gueltig_bis'] ? self::datum((int)$l['gueltig_bis']) : 'unbefristet') . '</small></td>'
                . '<td><small>' . ($l['server'] !== '' ? 'Server ' . self::h(substr($l['server'], 0, 8)) . '…<br>zuletzt ' . self::datum((int)$l['zuletzt']) . ($l['version'] !== '' ? ', Basis ' . self::h($l['version']) : '') : 'noch nicht benutzt') . '</small></td>'
                . '<td class="knoepfe"><form method="post" action="' . $this->ziel() . '">' . $this->csrf()
                . '<input type="hidden" name="aktion" value="verlaengern"><input type="hidden" name="id" value="' . $id . '">'
                . '<input type="date" name="bis" aria-label="Gültig bis" value="' . ((int)$l['gueltig_bis'] ? (new \DateTimeImmutable('@' . $l['gueltig_bis']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d') : '') . '"><button class="klein">Datum setzen</button></form>'
                . ((int)$l['gesperrt'] ? $this->knopf($id, 'entsperren', 'Entsperren') : $this->knopf($id, 'sperren', 'Sperren', 'warn'))
                . ($l['typ'] === 'demo' ? $this->knopf($id, 'umwandeln', 'Zu Vollschlüssel') : '')
                . ($l['server'] !== '' ? $this->knopf($id, 'server-loesen', 'Server lösen') : '')
                . ((int)$l['gesperrt'] || $abgelaufen ? $this->knopf($id, 'loeschen', 'Löschen', 'warn') : '') . '</td></tr>';
        }
        return $out . '<section class="karte"><h2>Ausgestellte Schlüssel</h2>' . ($zeilen !== '' ? '<div class="breit"><table><thead><tr><th>Praxis</th><th>Art</th><th>Stand</th><th>Server</th><th>Aktionen</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
            : '<p>Noch keine Schlüssel.</p>') . '</section>';
    }

    private function einstellungSeite(): string {
        $pw = '<label>Passwort zur Bestätigung <input type="password" name="passwort" autocomplete="current-password" required></label>';
        $out = $this->postKarte($pw) . $this->zweiFaktorBereich($pw);
        return $out . '<section class="karte"><h2>Verbindung</h2><p>Quelle: ' . self::h((string)$this->config['quelle']) . '</p>'
            . '<p>Öffentlicher Schlüssel dieses Lizenzservers (nicht geheim; gehört nach installer/lizenz/keys im Repository):</p>'
            . '<pre class="schluessel klein">' . self::h(Einrichtung::oeffentlich($this->config)) . '</pre><div class="knoepfe">' . $this->knopf(0, 'quelle', 'GitHub-Zugang prüfen') . '</div></section>';
    }

    /** Einstellungen → Zwei-Faktor-Anmeldung: Authenticator-App, SMS, Wiederherstellungscodes. */
    private function zweiFaktorBereich(string $pw): string {
        $app = !empty($this->config['totp']);
        $nummer = (string)($this->config['sms_nummer'] ?? '');
        $codes = count((array)($this->config['wiederherstellung'] ?? []));
        $marke = static fn(bool $an, string $ja = 'eingerichtet', string $nein = 'aus') => '<span class="marke ' . ($an ? 'gruen">' . $ja : 'gelb">' . $nein) . '</span>';
        $out = '<section class="karte" id="zwei-faktor"><h2>Zwei-Faktor-Anmeldung</h2>';
        $out .= $this->zweiFaktor()
            ? '<p>Nach dem Passwort fragt die Anmeldung nach einem zweiten Schritt. Eingerichtet: ' . ($app ? 'Authenticator-App' : '') . ($app && $nummer !== '' ? ' und ' : '') . ($nummer !== '' ? 'SMS an ' . self::h(Sms::maskiert($nummer)) : '')
                . ' · Wiederherstellungscodes: ' . ($codes > 0 ? $codes . ' übrig' : '<span class="marke rot">keine mehr</span>') . '</p>'
            : '<p><span class="marke gelb">aus</span> Die Verwaltung steuert Lizenzen und Freischaltungen und ist aus dem Internet erreichbar. Mit einem zweiten Schritt genügt ein erratenes Passwort nicht. Richten Sie die App, SMS oder beides ein.</p>';
        if (!empty($_SESSION['codes_zeigen'])) {
            $liste = '';
            foreach ((array)$_SESSION['codes_zeigen'] as $c) $liste .= '<li><code>' . self::h((string)$c) . '</code></li>';
            unset($_SESSION['codes_zeigen']);
            $out .= '<div class="karte neu"><h3>Ihre Wiederherstellungscodes</h3><p>Diese Codes werden <strong>nur jetzt</strong> angezeigt. Bitte ausdrucken oder im Passwortmanager speichern,'
                . ' getrennt vom Handy. Jeder Code ersetzt einmal den zweiten Schritt, falls App oder Handy fehlen.</p><ol class="codes">' . $liste . '</ol></div>';
        }
        // Authenticator-App
        $out .= '<h3>Authenticator-App ' . $marke($app) . '</h3>';
        if (!empty($_SESSION['totp_neu'])) {
            $geheim = (string)$_SESSION['totp_neu'];
            $out .= '<p>1. In der Authenticator-App (z. B. Google Authenticator, Microsoft Authenticator) ein Konto hinzufügen und diesen Code scannen:</p>'
                . '<div class="qr">' . Qr::svg(Totp::adresse($geheim, 'Verwaltung'), 'role="img" aria-label="QR-Code für die Authenticator-App"') . '</div>'
                . '<p><small>Ohne Kamera: Schlüssel von Hand eingeben: <code>' . self::h(trim(chunk_split($geheim, 4, ' '))) . '</code></small></p>'
                . '<p>2. Den Code eintragen, den die App jetzt zeigt:</p>'
                . $this->formular('totp-an', self::codeFeld('Code aus der App') . $pw . '<button>' . ($app ? 'Neues Gerät übernehmen' : 'Einschalten') . '</button>')
                . $this->formular('totp-abbrechen', '<button class="klein">Abbrechen</button>', 'knoepfe');
        } elseif ($app) {
            $out .= '<p>Handy gewechselt oder App verloren? „Neues Gerät einrichten“ ersetzt die bisherige App.</p><div class="knoepfe">' . $this->knopf(0, 'totp-start', 'Neues Gerät einrichten') . '</div>'
                . '<details><summary>App entfernen</summary>' . $this->formular('totp-aus', $pw . '<button class="warn">Entfernen</button>') . '</details>';
        } else {
            $out .= '<div class="knoepfe">' . $this->knopf(0, 'totp-start', 'Einrichten') . '</div>';
        }
        // SMS
        $zugang = !empty($this->config['sms_schluessel']);
        $out .= '<h3>Code per SMS ' . $marke($nummer !== '', 'an ' . self::h(Sms::maskiert($nummer))) . '</h3>'
            . '<p>Bei der Anmeldung schickt der Lizenzserver einen sechsstelligen Code an Ihr Handy (über seven.io, je SMS wenige Cent). Geht ohne App, ist aber weniger sicher als die App.</p>'
            . '<details' . ($zugang ? '' : ' open') . '><summary>Zugang zu seven.io' . ($zugang ? ' ändern' : '') . '</summary><ol>'
            . '<li>Bei <strong>seven.io</strong> ein Konto anlegen und Guthaben aufladen (gleicher Anbieter wie die SMS-Verbindung in Praxisherz).</li>'
            . '<li><strong>Entwickler → API-Schlüssel</strong> öffnen und einen Schlüssel kopieren.</li></ol>'
            . $this->formular('sms-zugang', '<label>API-Schlüssel <input type="password" name="schluessel" autocomplete="off" spellcheck="false" placeholder="' . ($zugang ? 'leer = unverändert' : '') . '"></label>'
                . '<label>Absender (optional, bis 11 Zeichen) <input name="absender" maxlength="11" value="' . self::h((string)($this->config['sms_absender'] ?? '')) . '" placeholder="Praxisherz"></label>' . $pw . '<button>Speichern</button>')
            . '</details>';
        if ($zugang) {
            if (!empty($_SESSION['sms_neu']) && $this->smsAktiv('nummer:' . $_SESSION['sms_neu'])) {
                $out .= $this->formular('sms-bestaetigen', self::codeFeld('Code aus der SMS an ' . self::h(Sms::maskiert((string)$_SESSION['sms_neu'])), true) . '<button>Bestätigen</button>')
                    . $this->formular('sms-abbrechen', '<button class="klein">Abbrechen</button>', 'knoepfe');
            } else {
                $out .= '<details' . ($nummer === '' ? ' open' : '') . '><summary>' . ($nummer === '' ? 'Handynummer eintragen' : 'Andere Handynummer') . '</summary>'
                    . $this->formular('sms-nummer', '<label>Handynummer <input name="nummer" type="tel" autocomplete="tel" placeholder="+49 170 1234567" required></label>' . $pw . '<button>Code schicken</button>')
                    . '<p><small>Die Nummer gilt erst, wenn Sie den Code aus der SMS eingetragen haben.</small></p></details>';
            }
            if ($nummer !== '') $out .= '<details><summary>SMS für die Anmeldung ausschalten</summary>' . $this->formular('sms-aus', $pw . '<button class="warn">Ausschalten</button>') . '</details>';
        }
        // Wiederherstellungscodes
        if ($this->zweiFaktor()) {
            $out .= '<h3>Wiederherstellungscodes</h3><p>Zehn Einmal-Codes für den Fall, dass App und Handy fehlen. Nach der Anmeldung mit einem Code richten Sie die App bzw. die Nummer neu ein.</p>'
                . '<details><summary>Neue Codes erzeugen</summary>' . $this->formular('codes-neu', $pw . '<button>Neue Codes erzeugen</button>')
                . '<p><small>Die bisherigen Codes gelten danach nicht mehr.</small></p></details>';
        }
        return $out . '</section>';
    }

    private function protokollSeite(): string {
        if (!$this->protokoll) return '<p>Nicht verfügbar.</p>';
        $namen = ['verwaltung' => 'Verwaltung', 'praxis' => 'Praxis', 'system' => 'System'];
        $zeilen = '';
        foreach ($this->protokoll->liste(300) as $e) {
            $zeilen .= '<tr><td>' . self::datum((int)$e['zeit'], true) . '</td><td>' . self::h($namen[$e['wer']] ?? $e['wer']) . '</td><td>' . self::h((string)$e['text']) . '</td></tr>';
        }
        return '<section class="karte"><h2>Protokoll</h2>' . ($zeilen !== '' ? '<div class="breit"><table><thead><tr><th>Zeit</th><th>Von</th><th>Was</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>' : '<p>Noch keine Einträge.</p>')
            . '<p><small>Die neuesten 300 Einträge. Ohne Schlüssel oder Passwörter.</small></p></section>';
    }

    private function freiAnsicht(): FreiAnsicht {
        if (!$this->frei || !$this->regel) throw new Fehler('Nicht verfügbar.');
        return new FreiAnsicht($this->frei, $this->regel, $this->lizenzen, $this->post(), $this->zweiFaktor(), $this->adresse('/einstellungen'), $this->formular(...), $this->log(...));
    }

    private function post(): Post { return new Post((array)($this->config['post'] ?? [])); }

    /** Einstellungen → E-Mail: Postfach speichern (nur mit Passwort der Verwaltung) oder eine Test-E-Mail an den Herausgeber schicken. */
    private function postAktion(string $aktion): string {
        if ($aktion === 'post-test') {
            if ($this->lizenzen->versuch('post-test', 10, 3600) === 0) throw new Fehler('Zu viele Test-E-Mails. Bitte in einer Stunde erneut versuchen.');
            $this->post()->anHerausgeber('Praxisherz: Test-E-Mail', "Guten Tag,\n\nder Versand über den Lizenzserver klappt.\n");
            return 'Die Test-E-Mail ist unterwegs. Bitte auch im Spam-Ordner nachsehen.';
        }
        $this->passwortPruefen('Nichts wurde gespeichert.');
        $neu = ['herausgeber' => $this->feld('herausgeber', 200), 'absender' => $this->feld('absender', 200), 'antwort' => $this->feld('antwort', 200), 'weg' => $this->feld('weg', 4)];
        if ($neu['weg'] === 'smtp') {
            $alt = (array)($this->config['post'] ?? []);
            $neu += ['host' => strtolower($this->feld('host', 200)), 'port' => (int)$this->feld('port', 3), 'nutzer' => $this->feld('nutzer', 200)];
            $geheim = (string)($_POST['postfach_passwort'] ?? '');
            // Das gespeicherte Passwort geht nie an einen anderen Server oder Benutzer
            if ($geheim === '' && isset($alt['passwort']) && [$alt['host'] ?? '', $alt['nutzer'] ?? ''] !== [$neu['host'], $neu['nutzer']]) throw new Fehler('Neuer Server oder Benutzername: Bitte auch das Passwort des Postfachs eintragen. Nichts wurde gespeichert.');
            $neu['passwort'] = $geheim !== '' ? $geheim : (string)($alt['passwort'] ?? '');
        }
        $this->speichern(['post' => $neu]);
        $this->log('Einstellungen für E-Mails geändert.');
        return 'Gespeichert. Jetzt bitte „Test-E-Mail schicken“ anklicken.';
    }

    private function postKarte(string $pw): string {
        $p = (array)($this->config['post'] ?? []);
        $w = static fn(string $k): string => self::h((string)($p[$k] ?? ''));
        $feld = static fn(string $k, string $titel, string $mehr = '', string $hilfe = ''): string => '<label>' . $titel . ' <input name="' . $k . '" value="' . $w($k) . '" ' . $mehr . '>' . ($hilfe !== '' ? '<small>' . $hilfe . '</small>' : '') . '</label>';
        $weg = (string)($p['weg'] ?? (Post::smtpGeht() ? 'smtp' : 'mail'));
        $wahl = static fn(string $wert, string $text, bool $an): string => '<option value="' . $wert . '"' . ($an ? ' selected' : '') . '>' . $text . '</option>';
        return '<section class="karte" id="email"><h2>E-Mail ' . ($p ? '<span class="marke gruen">eingerichtet</span>' : '<span class="marke gelb">nicht eingerichtet</span>') . '</h2>'
            . '<p>Für Nachrichten über neue Anfragen an Sie und für Codes an die Praxen.' . (Post::smtpGeht() ? ' Am besten legen Sie dafür im Webspace ein eigenes Postfach an, zum Beispiel freischaltung@example.org.' : ' Dieser Webspace kann kein eigenes Postfach (SMTP) benutzen.') . '</p>'
            . $this->formular('post-speichern', $feld('herausgeber', 'Ihre Adresse', 'type="email" maxlength="200" required', 'Hierhin gehen neue Anfragen. Praxen sehen sie nicht.')
                . $feld('absender', 'Absender', 'type="email" maxlength="200" required', 'Die Adresse des Postfachs.') . $feld('antwort', 'Antworten der Praxen an', 'type="email" maxlength="200"', 'Freiwillig. Praxen sehen diese Adresse.')
                . '<label>Versand <select name="weg">' . $wahl('smtp', 'Eigenes Postfach (SMTP)', $weg === 'smtp') . $wahl('mail', 'Über den Webspace', $weg === 'mail') . '</select><small>Beim Weg über den Webspace bleiben die Felder darunter leer. E-Mails landen dann eher im Spam.</small></label>'
                . $feld('host', 'Postausgangsserver', 'maxlength="200" placeholder="smtp.example.org" autocomplete="off" spellcheck="false"')
                . '<label>Port <select name="port">' . $wahl('465', '465 (SSL/TLS)', ($p['port'] ?? 465) === 465) . $wahl('587', '587 (STARTTLS)', ($p['port'] ?? 465) === 587) . '</select></label>'
                . $feld('nutzer', 'Benutzername des Postfachs', 'maxlength="200" autocomplete="off" spellcheck="false"')
                . '<label>Passwort des Postfachs <input type="password" name="postfach_passwort" maxlength="200" autocomplete="off" placeholder="' . (isset($p['passwort']) ? 'gespeichert, leer = unverändert' : '') . '"></label>'
                . str_replace('Passwort zur Bestätigung', 'Ihr Passwort für diese Verwaltung', $pw) . '<button>Speichern</button>')
            . ($p ? $this->formular('post-test', '<button class="klein">Test-E-Mail schicken</button>', 'knoepfe') : '') . '</section>';
    }

    /** Zuordnungsdatei hochladen, wieder gelten lassen oder zurückziehen; immer mit Passwort, weil alle Praxen die Datei bekommen. */
    private function zuordnungAktion(string $aktion, int $nr): string {
        if (!$this->zuordnung) throw new Fehler('Nicht verfügbar.');
        $this->passwortPruefen('Nichts geändert.');
        if ($aktion === 'zuordnung-zurueck') {
            $this->zuordnung->zurueckziehen();
            $this->log('Zuordnungsdatei zurückgezogen.');
            return 'Zurückgezogen. Praxen bekommen jetzt keine Zuordnungsdatei mehr. Schon eingespielte bleiben auf den T2med-Servern.';
        }
        if ($aktion === 'zuordnung-gelten') {
            $this->zuordnung->gelten($nr);
            $this->log('Zuordnungsdatei Nr. ' . $nr . ' gilt wieder.');
            return 'Nr. ' . $nr . ' gilt wieder. Praxen, die schon eine neuere haben, übernehmen sie nur, wenn sie das ausdrücklich bestätigen.';
        }
        $f = $_FILES['datei'] ?? null;
        $code = is_array($f) && is_int($f['error'] ?? null) ? $f['error'] : UPLOAD_ERR_NO_FILE;
        if ($code === UPLOAD_ERR_NO_FILE) throw new Fehler('Bitte eine Datei auswählen.');
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) throw new Fehler('Die Datei ist zu groß. Erlaubt sind 256 KB. Ist es wirklich die Zuordnungsdatei?');
        if ($code !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) throw new Fehler('Die Datei ist nicht angekommen (Fehler ' . $code . '). Bitte noch einmal versuchen.');
        $roh = (string)file_get_contents((string)$f['tmp_name'], false, null, 0, Zuordnung::MAX + 1);
        $je = Zuordnung::jePraxis($roh); $ohne = $je && $this->feld('ohne_praxis', 1) === '1';
        $neu = $this->zuordnung->hochladen($ohne ? Zuordnung::ohneJePraxis($roh) : $roh, $this->feld('notiz', Zuordnung::NOTIZ_MAX));
        $this->log('Zuordnungsdatei Nr. ' . $neu['nummer'] . ' (Fassung ' . Zuordnung::tag($neu['fassung']) . ') hochgeladen.');
        return 'Hochgeladen. Nr. ' . $neu['nummer'] . ' (Fassung ' . Zuordnung::tag($neu['fassung']) . ') gilt ab sofort für alle freigeschalteten Praxen und Praxen mit gültiger Lizenz.'
            . match (true) {
                !$je => '',
                $ohne => ' Weggelassen wurden Angaben, die nur zu einer Praxis passen: ' . implode(', ', $je) . '. Jede Praxis trägt sie in Praxisherz ein. Ihre Datei auf dem PC ist unverändert.',
                default => ' Bitte beachten: In der Datei stehen Angaben, die nur zu einer Praxis passen (' . implode(', ', $je) . '). Alle Praxen bekommen sie mit, und in anderen Praxen stimmen sie meist nicht. Zum Weglassen die Datei noch einmal hochladen und den Haken setzen.',
            };
    }

    private function zuordnungSeite(): string {
        if (!$this->zuordnung) return '<p>Nicht verfügbar.</p>';
        $liste = $this->zuordnung->liste();
        $pw = '<label>Ihr Passwort <input type="password" name="passwort" autocomplete="current-password" required></label>';
        $gilt = array_values(array_filter($liste, static fn(array $z): bool => (int)$z['gilt'] === 1))[0] ?? null;
        $out = '<section class="karte"><h2>Zuordnungsdatei für „Zahlen aus T2med“</h2>';
        $out .= $gilt
            ? '<p><span class="marke gruen">gilt</span> <strong>Nr. ' . (int)$gilt['nummer'] . ', Fassung ' . self::h(Zuordnung::tag($gilt['fassung'])) . '</strong> seit ' . self::datum((int)$gilt['gilt_seit'], true) . '</p>'
                . ($gilt['notiz'] !== '' ? '<p>' . self::h($gilt['notiz']) . '</p>' : '') . '<p><small class="link">Prüfsumme (SHA-256) ' . self::h($gilt['pruef']) . '</small></p>'
            : '<p><span class="marke gelb">keine</span> Gerade gilt keine Datei. Praxen können nichts laden.</p>';
        $out .= '<p><small>Freigeschaltete Praxen und Praxen mit gültiger Lizenz laden sie in Praxisherz unter „Einrichtung → T2med → Zahlen aus T2med“. Der Inhalt wird hier nirgends angezeigt.</small></p></section>'
            . '<section class="karte"><h2>Neue Datei hochladen</h2><form method="post" enctype="multipart/form-data" action="' . $this->ziel() . '" class="raster">' . $this->csrf()
            . '<input type="hidden" name="aktion" value="zuordnung-hochladen"><label>Datei (.json, höchstens 256 KB) <input type="file" name="datei" accept=".json,application/json" required></label>'
            . '<label>Notiz für die Praxen <input name="notiz" maxlength="' . Zuordnung::NOTIZ_MAX . '" placeholder="Zum Beispiel: für T2med ab Version …"></label>'
            . '<label><input type="checkbox" name="ohne_praxis" value="1" checked> Angaben einer einzelnen Praxis weglassen (Ordner der Sicherungen, Leseprogramm, Uhrzeiten)</label>' . $pw . '<button>Hochladen</button></form>'
            . '<p><small>Sie wird vorher geprüft und gilt danach sofort. Die Notiz sehen auch die Praxen. Weggelassene Angaben trägt jede Praxis in Praxisherz ein. Das geht erst mit einem neuen Agent; ältere nehmen eine Datei ohne diese Angaben nicht an.</small></p></section>';
        if ($gilt) $out .= '<section class="karte"><h2>Zurückziehen</h2><p>Dann bekommt keine Praxis mehr eine Datei. Schon eingespielte bleiben auf den T2med-Servern.</p>'
            . $this->formular('zuordnung-zurueck', $pw . '<button class="warn">Zurückziehen</button>') . '</section>';
        if (!$liste) return $out;
        $zeilen = '';
        $wahl = '';
        foreach ($liste as $z) {
            $nr = (int)$z['nummer'];
            $zeilen .= '<tr><td>' . $nr . '</td><td>' . self::h(Zuordnung::tag($z['fassung'])) . '</td><td>' . self::datum((int)$z['hochgeladen'], true) . '</td><td>' . self::h($z['notiz']) . '</td><td>'
                . number_format((int)$z['groesse'] / 1024, 1, ',', '.') . ' KB</td><td><small>' . self::h(substr($z['pruef'], 0, 16)) . '…</small></td><td>' . ((int)$z['gilt'] === 1 ? '<span class="marke gruen">gilt</span>' : '') . '</td></tr>';
            if ((int)$z['gilt'] !== 1) $wahl .= '<option value="' . $nr . '">Nr. ' . $nr . ', Fassung ' . self::h(Zuordnung::tag($z['fassung'])) . '</option>';
        }
        $out .= '<section class="karte"><h2>Alle Dateien</h2><div class="breit"><table><thead><tr><th>Nr.</th><th>Fassung</th><th>Hochgeladen</th><th>Notiz</th><th>Größe</th><th>Prüfsumme</th><th></th></tr></thead><tbody>'
            . $zeilen . '</tbody></table></div>';
        if ($wahl !== '') $out .= '<h3>Eine frühere wieder gelten lassen</h3>' . $this->formular('zuordnung-gelten', '<label>Datei <select name="id">' . $wahl . '</select></label>' . $pw . '<button>Wieder gelten lassen</button>')
            . '<p><small>Praxen, die schon eine neuere haben, müssen den Schritt zurück selbst bestätigen.</small></p>';
        return $out . '</section>';
    }
}
