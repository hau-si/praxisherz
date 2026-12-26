<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Verwaltung des Lizenzservers (Adminpanel) mit Reitern:
 *   /verwaltung                 Lizenzen: Schlüssel ausstellen, verlängern, sperren, Tarif je Lizenz
 *   /verwaltung/tarife          Tarife (Preise), neue Fassung, Standard, Abos umstellen
 *   /verwaltung/empfehlungen    Praxis wirbt Praxis, Vertriebspartner mit Link und Provision
 *   /verwaltung/zahlungen       bezahlte Rechnungen und Monatssummen
 *   /verwaltung/einstellungen   Bezahlung, Stripe, Zwei-Faktor-Anmeldung, Verbindung zu GitHub
 *   /verwaltung/protokoll       Änderungen und Meldungen des Zahlungsdienstes
 * Anmeldung mit Passwort und – wenn eingerichtet – zweitem Schritt: Code aus einer Authenticator-App, Code per SMS (seven.io) oder einer der
 * Wiederherstellungscodes (für verlorenes Handy). Heikle Einstellungen verlangen das Passwort erneut.
 */
final class Verwaltung {
    private const SEITEN = ['' => 'Lizenzen', '/tarife' => 'Tarife', '/empfehlungen' => 'Empfehlungen und Partner', '/zahlungen' => 'Zahlungen',
        '/zuordnung' => 'Zuordnungsdatei', '/einstellungen' => 'Einstellungen', '/protokoll' => 'Protokoll'];
    private string $seite = '';

    /**
     * @param ?\Closure $stripe fn(array $config): ZahlungStripe – Stripe-Anbindung mit den (ggf. eben geänderten) Einstellungen
     */
    public function __construct(private Lizenzen $lizenzen, private Quelle $quelle, private array $config, private string $basisPfad, private string $ip,
        private ?Einrichtung $einrichtung = null, private ?Abos $abos = null, private ?Protokoll $protokoll = null, private ?AboDienst $aboDienst = null,
        private ?\Closure $stripe = null, private string $basis = '', private ?\Closure $sms = null, private ?Zuordnung $zuordnung = null) {}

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
        $letzter = (int)($this->abos?->tarife->wert('totp:letzter') ?: 0);
        $schritt = Totp::pruefen($geheim, (string)($_POST['code'] ?? ''), time(), $letzter);
        if ($schritt === 0) {
            throw new Fehler('Der Code aus der App stimmt nicht (oder wurde schon verwendet).');
        }
        $this->gelungen();
        $this->abos?->tarife->wertSetzen('totp:letzter', (string)$schritt);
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
        echo $this->rahmen(empty($_SESSION['angemeldet']) ? $this->anmeldung() : $this->inhalt($neu), $fehler, $meldung);
    }

    /** Eine Aktion ausführen; liefert [Meldung, neuer Schlüssel]. */
    private function aktion(string $aktion): array {
        $id = (int)($_POST['id'] ?? 0);
        switch ($aktion) {
            case 'abmelden':
                $_SESSION = [];
                session_regenerate_id(true);
                $_SESSION['csrf'] = bin2hex(random_bytes(16));
                return ['Abgemeldet.', ''];
            case 'zuordnung-hochladen': case 'zuordnung-gelten': case 'zuordnung-zurueck': return [$this->zuordnungAktion($aktion, $id), ''];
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
                // Ein laufendes Abo würde beim Zahlungsdienst weiter abgebucht, ohne dass hier noch eine Lizenz dazu gehört.
                if ($this->abos && $this->lizenzen->eine($id) && in_array($this->abos->von($id)['stand'], ['aktiv', 'pausiert'], true))
                    throw new Fehler('Für diesen Schlüssel läuft ein Abo. Bitte zuerst das Abo beenden (kündigen), dann löschen – oder den Schlüssel nur sperren.');
                $this->lizenzen->loeschen($id);
                $this->abos?->entfernen($id);
                $this->log('Lizenz ' . $id . ' gelöscht.');
                return ['Schlüssel gelöscht.', ''];
            case 'tarif-setzen':
                if (!$this->abos || !$this->aboDienst || !$this->lizenzen->eine($id)) throw new Fehler('Lizenz nicht gefunden.');
                $tarif = $this->abos->tarife->eine((int)($_POST['tarif'] ?? 0)) ?? throw new Fehler('Tarif nicht gefunden.');
                $this->aboDienst->tarifSetzen($id, $tarif['id']);
                $this->log('Lizenz ' . $id . ': Tarif „' . $tarif['name'] . '“ (Nr. ' . $tarif['id'] . ') gesetzt.');
                return ['Tarif gesetzt. Ein laufendes Abo wird ab sofort anteilig nach dem neuen Tarif berechnet.', ''];
            // Tarife
            case 'tarif-neu':
            case 'tarif-fassung':
                $t = $this->abos?->tarife ?? throw new Fehler('Tarife sind hier nicht verfügbar.');
                $werte = [$this->feld('name', 80), Tarife::cent($this->feld('grund', 20)), Tarife::cent($this->feld('stelle', 20)), (int)$this->feld('nachlass', 3)];
                if ($aktion === 'tarif-neu') {
                    $nr = $t->anlegen(...$werte);
                    $this->log('Tarif „' . $werte[0] . '“ (Nr. ' . $nr . ') angelegt: ' . Tarife::text($t->eine($nr)) . '.');
                    return ['Tarif angelegt. Er gilt für Lizenzen, denen Sie ihn zuteilen, oder als Standard für neue Abos.', ''];
                }
                $nr = $t->neueFassung($id, ...$werte);
                $this->log('Tarif Nr. ' . $id . ' durch neue Fassung Nr. ' . $nr . ' abgelöst: ' . Tarife::text($t->eine($nr)) . '.');
                return ['Neue Fassung gespeichert. Bestehende Abos behalten den bisherigen Preis, bis Sie sie umstellen.', ''];
            case 'tarif-standard':
                $this->abos?->tarife->standardSetzen($id);
                $this->log('Tarif Nr. ' . $id . ' ist jetzt Standard für neue Abos.');
                return ['Standardtarif geändert. Er gilt für Abos, die ab jetzt abgeschlossen werden.', ''];
            case 'tarif-umstellen':
                if (!$this->abos || !$this->aboDienst) throw new Fehler('Tarife sind hier nicht verfügbar.');
                $ziel = $this->abos->tarife->neueste($id);
                if ($ziel === $id) throw new Fehler('Zu diesem Tarif gibt es keine neuere Fassung.');
                $n = 0;
                $fehl = [];
                foreach ($this->abos->aufTarif($id) as $lizenz) {
                    try { $this->aboDienst->tarifSetzen($lizenz, $ziel); $n++; } catch (Fehler $e) { $fehl[] = 'Lizenz ' . $lizenz . ': ' . $e->getMessage(); }
                }
                $this->log('Abos von Tarif Nr. ' . $id . ' auf Nr. ' . $ziel . ' umgestellt: ' . $n . ($fehl ? ', Fehler: ' . implode('; ', $fehl) : '') . '.');
                if ($fehl) throw new Fehler($n . ' Abo(s) umgestellt, nicht umgestellt: ' . implode('; ', $fehl));
                return [$n . ' Abo(s) auf die neue Fassung umgestellt.', ''];
            // Empfehlungen und Partner
            case 'partner-neu':
                if (!$this->abos) throw new Fehler('Partner sind hier nicht verfügbar.');
                $nr = $this->abos->partner->anlegen($this->feld('name', 120), $this->feld('code', 16), (int)$this->feld('prozent', 3), $this->feld('notiz'), fn(string $c): bool => $this->abos->zuCode($c) > 0);
                $this->log('Partner „' . $this->feld('name', 120) . '“ (Nr. ' . $nr . ') angelegt.');
                return ['Partner angelegt.', ''];
            case 'partner-aktiv':
                $this->abos?->partner->aktiv($id, ($_POST['aktiv'] ?? '') === '1');
                $this->log('Partner Nr. ' . $id . (($_POST['aktiv'] ?? '') === '1' ? ' wieder aktiv.' : ' ausgesetzt.'));
                return [($_POST['aktiv'] ?? '') === '1' ? 'Partner wieder aktiv.' : 'Partner ausgesetzt: Sein Code gilt für neue Abos nicht mehr.', ''];
            case 'partner-ausgezahlt':
                if (!$this->abos) throw new Fehler('Partner sind hier nicht verfügbar.');
                $monat = $this->feld('monat', 7);
                $zeile = array_values(array_filter($this->abos->partner->abrechnung($id, $this->abos->zahlungen($id, 100000)), fn($z) => $z['monat'] === $monat))[0] ?? null;
                if (!$zeile) throw new Fehler('Für diesen Monat gibt es keine Umsätze.');
                $this->abos->partner->auszahlen($id, $monat, $zeile['provision_cent']);
                $this->log('Partner Nr. ' . $id . ': Provision ' . $monat . ' (' . Preis::euro($zeile['provision_cent']) . ') als ausgezahlt abgehakt.');
                return ['Als ausgezahlt abgehakt.', ''];
            // Einstellungen
            case 'quelle': return ['GitHub: ' . $this->quelle->pruefen(), ''];
            case 'bezahlung':
                // Testmodus erlaubt jeder Praxis, ihre Lizenz ohne Geld zu verlängern: nur mit erneuter Eingabe des Passworts.
                if (!$this->einrichtung) throw new Fehler('Einstellungen lassen sich hier nicht speichern.');
                $this->passwortPruefen('Die Bezahlung wurde nicht umgestellt.');
                $zahlung = (string)($_POST['zahlung'] ?? '');
                if ($zahlung === 'stripe' && empty($this->config['stripe_geheim'])) throw new Fehler('Bitte zuerst den Stripe-Schlüssel eintragen.');
                $this->speichern(['zahlung' => $zahlung]);
                $this->log('Bezahlung umgestellt auf: ' . ($zahlung === '' ? 'aus' : $zahlung) . '.');
                return [match ($zahlung) {
                    'test' => 'Testmodus eingeschaltet: Praxen können ein Abo abschließen, es wird kein Geld abgebucht.',
                    'stripe' => 'Stripe eingeschaltet: Praxen schließen das Abo auf der Bezahlseite von Stripe ab.',
                    default => 'Bezahlung ausgeschaltet.',
                }, ''];
            case 'stripe-schluessel':
                $this->passwortPruefen('Nichts wurde gespeichert.');
                $werte = [];
                $schluessel = $this->feld('schluessel', 300);
                if ($schluessel !== '') {
                    // Vorerst nur Testschlüssel: echte Zahlungen erst, wenn Firma, Konto, AGB und Rechnungsangaben stehen (docs/ABO.md).
                    if (!preg_match('/^(sk|rk)_test_[A-Za-z0-9]{10,250}$/D', $schluessel)) throw new Fehler('Bitte einen Schlüssel aus dem Testmodus von Stripe eintragen (beginnt mit sk_test_ oder rk_test_). Echte Schlüssel sind noch nicht freigegeben.');
                    $werte += ['stripe_geheim' => $schluessel, 'stripe_webhook' => null];
                }
                $steuer = $this->feld('steuer', 3);
                if ($steuer !== '') {
                    if (!preg_match('/^\d{1,2}$/D', $steuer) || (int)$steuer > 30) throw new Fehler('Umsatzsteuer in Prozent (0 bis 30) angeben.');
                    $werte['steuer'] = (int)$steuer;
                }
                if ($werte === []) throw new Fehler('Nichts zu speichern.');
                $this->speichern($werte);
                $this->log('Stripe-Einstellungen geändert' . ($schluessel !== '' ? ' (neuer Schlüssel …' . substr($schluessel, -4) . ')' : '') . (isset($werte['steuer']) ? ', Umsatzsteuer ' . $werte['steuer'] . ' %' : '') . '.');
                return [$schluessel !== '' ? 'Schlüssel gespeichert. Jetzt „Bei Stripe einrichten“ anklicken.' : 'Gespeichert.', ''];
            case 'stripe-einrichten':
                if (!$this->stripe || empty($this->config['stripe_geheim'])) throw new Fehler('Bitte zuerst den Stripe-Schlüssel eintragen.');
                $adresse = rtrim((string)($this->config['adresse'] ?? $this->basis), '/');
                if (!str_starts_with($adresse, 'https://') && !getenv('LIZENZSERVER_TEST')) throw new Fehler('Die Adresse des Lizenzservers fehlt (Einrichtung).');
                $geheim = ($this->stripe)($this->config)->einrichten($adresse . '/zahlung/stripe');
                $this->speichern(['stripe_webhook' => $geheim]);
                return ['Bei Stripe eingerichtet: Produkt, Preise, Kundenportal und Meldungen an ' . $adresse . '/zahlung/stripe.', ''];
            case 'stripe-pruefen':
                if (!$this->stripe || empty($this->config['stripe_geheim'])) throw new Fehler('Bitte zuerst den Stripe-Schlüssel eintragen.');
                $p = ($this->stripe)($this->config)->produkt();
                return ['Stripe antwortet. Produkt ' . $p . ' ist vorhanden.', ''];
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

    private function stripeModus(): string { return str_contains((string)($this->config['stripe_geheim'] ?? ''), '_live_') ? 'live' : 'test'; }

    /** Link ins Dashboard von Stripe (Kunde, Rechnung). */
    private function dashboard(string $art, string $id): string {
        if (!preg_match('/^[a-z]{2,6}_[A-Za-z0-9]{1,200}$/D', $id)) return self::h($id);
        return '<a href="https://dashboard.stripe.com/' . ($this->stripeModus() === 'test' ? 'test/' : '') . $art . '/' . self::h($id) . '" target="_blank" rel="noopener noreferrer">' . self::h($id) . '</a>';
    }

    private function rahmen(string $inhalt, string $fehler, string $meldung): string {
        $css = self::h(str_ends_with($this->basisPfad, '.php') ? rtrim(dirname($this->basisPfad), '/') : $this->basisPfad) . '/verwaltung.css';
        $kopf = '';
        if (!empty($_SESSION['angemeldet'])) {
            $kopf = '<nav class="reiter" aria-label="Bereiche">';
            foreach (self::SEITEN as $s => $name) $kopf .= '<a href="' . $this->adresse($s) . '"' . ($s === $this->seite ? ' aria-current="page"' : '') . '>' . self::h($name) . '</a>';
            $kopf .= '<form method="post" action="' . $this->ziel() . '" class="abmelden">' . $this->csrf() . '<input type="hidden" name="aktion" value="abmelden"><button class="klein">Abmelden</button></form></nav>';
            $zahlung = (string)($this->config['zahlung'] ?? '');
            if ($zahlung === 'test') $kopf .= '<p class="fehler">Testmodus ist eingeschaltet: Jede Praxis kann ein Abo abschließen und ihre Lizenz ohne Geld verlängern. Vor dem Einsatz bei echten Praxen ausschalten.</p>';
            elseif ($zahlung === 'stripe' && $this->stripeModus() === 'test') $kopf .= '<p class="hinweis">Stripe im Testmodus: Bezahlseite, Rechnungen und Meldungen laufen echt, es wird aber kein Geld abgebucht (Testkarten von Stripe).</p>';
            if ($zahlung === 'stripe' && empty($this->config['stripe_webhook'])) $kopf .= '<p class="fehler">Stripe ist eingeschaltet, aber noch nicht eingerichtet. Ohne Meldungen von Stripe verlängern sich die Lizenzen nicht: Einstellungen → „Bei Stripe einrichten“.</p>';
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
        return '<form method="post" action="' . $this->ziel() . '" class="' . $klasse . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="' . $aktion . '">' . $inhalt . '</form>';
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
            '/tarife' => $this->tarifSeite(),
            '/empfehlungen' => $this->empfehlungSeite(),
            '/zahlungen' => $this->zahlungSeite(),
            '/zuordnung' => $this->zuordnungSeite(),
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

    /** Abo-Angaben zu einer Lizenz (nur wenn eines begonnen wurde): Stand, Stellen, Preis, Tarif, Empfehlungscode, Kunde bei Stripe. */
    private function aboZeile(int $id): string {
        $a = $this->lizenzen->abo ? ($this->lizenzen->abo)($id) : null;
        if (!$a || $a['stand'] === '') return '';
        $namen = ['offen' => 'Abo begonnen', 'aktiv' => 'Abo aktiv', 'pausiert' => 'Abo pausiert', 'gekuendigt' => 'Abo gekündigt'];
        $stellen = (array)$a['stellen'];
        $roh = $this->abos?->von($id);
        $tarif = $roh ? $this->abos->tarif($roh) : null;
        return '<br><small>' . self::h($namen[$a['stand']] ?? $a['stand']) . ($stellen ? ' · ' . self::h(Preis::text($stellen)) . ' · ' . self::h(Preis::euro((int)$a['preis_cent'])) . ($a['zahlweise'] === 'jahr' ? ' im Jahr' : ' im Monat') : '')
            . ($tarif && !$tarif['standard'] ? ' · Tarif ' . self::h($tarif['name']) : '')
            . ' · Code ' . self::h((string)$a['code']) . ($a['gutschrift_monate'] > 0 ? ' · ' . (int)$a['gutschrift_monate'] . ' Gratismonat(e) offen' : '')
            . ($roh && $roh['kunde'] !== '' ? ' · Stripe ' . $this->dashboard('customers', $roh['kunde']) : '') . '</small>';
    }

    private function tarifAuswahl(int $lizenz): string {
        if (!$this->abos) return '';
        $aktuell = $this->abos->von($lizenz)['tarif'];
        $optionen = '';
        foreach ($this->abos->tarife->liste() as $t) {
            if ($t['abgeloest'] && $t['id'] !== $aktuell) continue;
            $optionen .= '<option value="' . $t['id'] . '"' . ($t['id'] === $aktuell || ($aktuell === 0 && $t['standard']) ? ' selected' : '') . '>' . self::h($t['name'] . ($t['standard'] && $t['name'] !== 'Standard' ? ' (Standard)' : '')) . '</option>';
        }
        return '<form method="post" action="' . $this->ziel() . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="tarif-setzen"><input type="hidden" name="id" value="' . $lizenz . '">'
            . '<select name="tarif" aria-label="Tarif">' . $optionen . '</select><button class="klein">Tarif setzen</button></form>';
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
                . '<td>' . $stand . '<br><small>bis ' . ((int)$l['gueltig_bis'] ? self::datum((int)$l['gueltig_bis']) : 'unbefristet') . '</small>' . $this->aboZeile($id) . '</td>'
                . '<td><small>' . ($l['server'] !== '' ? 'Server ' . self::h(substr($l['server'], 0, 8)) . '…<br>zuletzt ' . self::datum((int)$l['zuletzt']) . ($l['version'] !== '' ? ', Basis ' . self::h($l['version']) : '') : 'noch nicht benutzt') . '</small></td>'
                . '<td class="knoepfe"><form method="post" action="' . $this->ziel() . '">' . $this->csrf()
                . '<input type="hidden" name="aktion" value="verlaengern"><input type="hidden" name="id" value="' . $id . '">'
                . '<input type="date" name="bis" aria-label="Gültig bis" value="' . ((int)$l['gueltig_bis'] ? (new \DateTimeImmutable('@' . $l['gueltig_bis']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d') : '') . '"><button class="klein">Datum setzen</button></form>'
                . ((int)$l['gesperrt'] ? $this->knopf($id, 'entsperren', 'Entsperren') : $this->knopf($id, 'sperren', 'Sperren', 'warn'))
                . ($l['typ'] === 'demo' ? $this->knopf($id, 'umwandeln', 'Zu Vollschlüssel') : '')
                . ($l['server'] !== '' ? $this->knopf($id, 'server-loesen', 'Server lösen') : '')
                . ((int)$l['gesperrt'] || $abgelaufen ? $this->knopf($id, 'loeschen', 'Löschen', 'warn') : '') . $this->tarifAuswahl($id) . '</td></tr>';
        }
        return $out . '<section class="karte"><h2>Ausgestellte Schlüssel</h2>' . ($zeilen !== '' ? '<div class="breit"><table><thead><tr><th>Praxis</th><th>Art</th><th>Stand</th><th>Server</th><th>Aktionen</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>'
            : '<p>Noch keine Schlüssel.</p>') . '</section>';
    }

    private function tarifFelder(?array $t): string {
        return '<label>Name <input name="name" maxlength="60" required value="' . self::h($t['name'] ?? '') . '" placeholder="z. B. Gründungspreis"></label>'
            . '<label>Grundpreis im Monat (€) <input name="grund" required inputmode="decimal" value="' . self::h($t ? number_format($t['grund_cent'] / 100, 2, ',', '') : '') . '" placeholder="39,00"><small>enthält die erste Arztstelle</small></label>'
            . '<label>Je weitere volle Stelle (€) <input name="stelle" required inputmode="decimal" value="' . self::h($t ? number_format($t['viertel_cent'] * 4 / 100, 2, ',', '') : '') . '" placeholder="19,00"><small>Teilzeit anteilig, Weiterbildung kostenlos</small></label>'
            . '<label>Nachlass Jahresabo (%) <input name="nachlass" type="number" min="0" max="50" required value="' . ($t ? $t['nachlass'] : 15) . '"></label>';
    }

    private function tarifSeite(): string {
        if (!$this->abos) return '<p>Tarife sind hier nicht verfügbar.</p>';
        $tarife = $this->abos->tarife->liste();
        $standard = $this->abos->tarife->standard()['id'];
        $zahl = $this->abos->jeTarif();
        $zahl[$standard] = ($zahl[$standard] ?? 0) + ($zahl[0] ?? 0);
        $modus = $this->stripeModus();
        $zeilen = '';
        foreach ($tarife as $t) {
            $n = $zahl[$t['id']] ?? 0;
            $marke = $t['standard'] ? '<span class="marke gruen">Standard</span>' : ($t['abgeloest'] ? '<span class="marke gelb">abgelöst</span>' : '<span class="marke">zuteilbar</span>');
            $stripe = count((array)($t['stripe'][$modus] ?? [])) === 4 ? 'Preise angelegt' : 'noch keine Preise';
            $aktionen = (!$t['standard'] && !$t['abgeloest'] ? $this->knopf($t['id'], 'tarif-standard', 'Als Standard') : '')
                . ($t['abgeloest'] && $n > 0 ? $this->knopf($t['id'], 'tarif-umstellen', 'Abos auf neue Fassung umstellen', 'warn') : '');
            $fassung = $t['abgeloest'] ? '' : '<details><summary>Neue Fassung</summary><form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf()
                . '<input type="hidden" name="aktion" value="tarif-fassung"><input type="hidden" name="id" value="' . $t['id'] . '">' . $this->tarifFelder($t)
                . '<button>Neue Fassung speichern</button></form><p><small>Der bisherige Preis bleibt für bestehende Abos, bis Sie sie umstellen. Beim Umstellen rechnet Stripe anteilig ab.</small></p></details>';
            $zeilen .= '<tr><td><strong>' . self::h($t['name']) . '</strong> <small>Nr. ' . $t['id'] . ($t['vorgaenger'] ? ', löst Nr. ' . $t['vorgaenger'] . ' ab' : '') . '</small><br>' . $marke . '</td>'
                . '<td>' . self::h(Tarife::text($t)) . '<br><small>Jahr: ' . self::h(Preis::euro(Preis::jahr(['voll' => 1], $t))) . ' mit einer Stelle</small></td>'
                . '<td>' . $n . '</td><td><small>' . $stripe . '</small></td><td class="knoepfe">' . $aktionen . $fassung . '</td></tr>';
        }
        return '<section class="karte"><h2>Tarife</h2><p>Neue Abos bekommen den <strong>Standardtarif</strong>. Andere Tarife teilen Sie einzelnen Lizenzen zu (Reiter „Lizenzen“, z. B. für einen Sonderpreis). '
            . 'Ein gespeicherter Preis ändert sich nie; eine <strong>neue Fassung</strong> gilt für neue Abos, bestehende Abos stellen Sie bewusst um.</p>'
            . '<div class="breit"><table><thead><tr><th>Tarif</th><th>Preise (netto)</th><th>Abos</th><th>Stripe (' . $modus . ')</th><th>Aktionen</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div></section>'
            . '<section class="karte"><h2>Neuer Tarif</h2><form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf() . '<input type="hidden" name="aktion" value="tarif-neu">'
            . $this->tarifFelder(null) . '<button>Tarif anlegen</button></form>'
            . '<p><small>Gutscheine und Aktionscodes legen Sie direkt bei Stripe an (Produktkatalog → Gutscheine); die Bezahlseite nimmt sie an.</small></p></section>';
    }

    private function empfehlungSeite(): string {
        if (!$this->abos) return '<p>Nicht verfügbar.</p>';
        $praxis = fn(int $id): string => self::h($this->abos->praxis($id) ?: 'Lizenz ' . $id);
        $zeilen = '';
        foreach ($this->abos->empfehlungen() as $e) {
            $zeilen .= '<tr><td>' . $praxis($e['lizenz']) . '</td><td>' . $praxis($e['geworben_von']) . '</td><td>' . min($e['monate'], Preis::WERBUNG_MONATE) . ' von ' . Preis::WERBUNG_MONATE . '</td>'
                . '<td>' . ($e['werbung_erledigt'] ? '<span class="marke gruen">beide 1 Monat gratis</span>' : '<span class="marke gelb">wartet</span>') . '</td></tr>';
        }
        $out = '<section class="karte"><h2>Praxis wirbt Praxis</h2><p>Jede Praxis hat einen eigenen Empfehlungscode (steht in Praxisherz unter „Einrichtung → Updates → Lizenz“). '
            . 'Hat die geworbene Praxis ' . Preis::WERBUNG_MONATE . ' Monate bezahlt, bekommen beide einen Monat gutgeschrieben – bei Stripe als Guthaben, das mit der nächsten Rechnung verrechnet wird.</p>'
            . ($zeilen !== '' ? '<div class="breit"><table><thead><tr><th>Geworbene Praxis</th><th>Geworben von</th><th>Bezahlte Monate</th><th>Stand</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>' : '<p><small>Noch keine Empfehlungen.</small></p>')
            . '</section>';
        $adresse = rtrim((string)($this->config['adresse'] ?? $this->basis), '/');
        $anzahl = $this->abos->jePartner();
        $zeilen = '';
        foreach ($this->abos->partner->liste() as $p) {
            $abrechnung = $this->abos->partner->abrechnung($p['id'], $this->abos->zahlungen($p['id'], 100000));
            $offen = array_sum(array_map(fn($z) => $z['ausgezahlt'] ? 0 : $z['provision_cent'], $abrechnung));
            $monate = '';
            $diesen = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m');
            foreach ($abrechnung as $z) {
                $monate .= '<tr><td>' . self::h($z['monat']) . '</td><td>' . Preis::euro($z['umsatz_cent']) . '</td><td>' . Preis::euro($z['provision_cent']) . '</td><td>'
                    . ($z['ausgezahlt'] ? 'ausgezahlt ' . self::datum($z['ausgezahlt']) : ($z['monat'] < $diesen ? $this->knopf($p['id'], 'partner-ausgezahlt', 'Als ausgezahlt abhaken', '', ['monat' => $z['monat']]) : 'Monat läuft')) . '</td></tr>';
            }
            $link = $adresse . '/download?ref=' . $p['code'];
            $zeilen .= '<tr><td><strong>' . self::h($p['name']) . '</strong>' . ($p['notiz'] !== '' ? '<br><small>' . self::h($p['notiz']) . '</small>' : '') . '<br>'
                . ($p['aktiv'] ? '<span class="marke gruen">aktiv</span>' : '<span class="marke gelb">ausgesetzt</span>') . '</td>'
                . '<td><code>' . self::h($p['code']) . '</code><br><small class="link">' . self::h($link) . '</small></td><td>' . $p['prozent'] . ' %</td><td>' . ($anzahl[$p['id']] ?? 0) . '</td><td>' . Preis::euro($offen) . '</td>'
                . '<td class="knoepfe">' . $this->knopf($p['id'], 'partner-aktiv', $p['aktiv'] ? 'Aussetzen' : 'Wieder aktiv', $p['aktiv'] ? 'warn' : '', ['aktiv' => $p['aktiv'] ? '0' : '1'])
                . ($monate !== '' ? '<details><summary>Abrechnung je Monat</summary><table><thead><tr><th>Monat</th><th>Umsatz netto</th><th>Provision</th><th></th></tr></thead><tbody>' . $monate . '</tbody></table></details>' : '') . '</td></tr>';
        }
        return $out . '<section class="karte"><h2>Vertriebspartner</h2><p>Partner bekommen einen Code und einen Link zur Download-Seite, die den Code anzeigt. Gibt eine Praxis den Code beim Abschluss des Abos an, '
            . 'gehört sie zum Partner; die Provision ist ein Anteil der bezahlten Nettobeträge. Ausgezahlt wird von Hand (Gutschrift), hier haken Sie es je Monat ab.</p>'
            . ($zeilen !== '' ? '<div class="breit"><table><thead><tr><th>Partner</th><th>Code und Link</th><th>Provision</th><th>Praxen</th><th>offen</th><th>Aktionen</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>' : '')
            . '<h3>Neuer Partner</h3><form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf() . '<input type="hidden" name="aktion" value="partner-neu">'
            . '<label>Name <input name="name" maxlength="120" required placeholder="Beratung Beispiel GmbH"></label>'
            . '<label>Code <input name="code" maxlength="16" pattern="[A-Za-z0-9]{4,16}" placeholder="leer = automatisch"><small>4–16 Buchstaben und Ziffern</small></label>'
            . '<label>Provision (%) <input name="prozent" type="number" min="0" max="50" value="10" required></label>'
            . '<label>Notiz <input name="notiz" maxlength="500"></label><button>Partner anlegen</button></form></section>';
    }

    private function zahlungSeite(): string {
        if (!$this->abos) return '<p>Nicht verfügbar.</p>';
        $alle = $this->abos->zahlungen(0, 100000);
        $monate = [];
        foreach ($alle as $z) {
            $m = (new \DateTimeImmutable('@' . (int)$z['zeit']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m');
            $monate[$m] = [($monate[$m][0] ?? 0) + (int)$z['netto_cent'], ($monate[$m][1] ?? 0) + 1];
        }
        krsort($monate);
        $summen = '';
        foreach (array_slice($monate, 0, 12, true) as $m => [$cent, $n]) $summen .= '<tr><td>' . self::h($m) . '</td><td>' . $n . '</td><td>' . Preis::euro($cent) . '</td></tr>';
        $partner = array_column($this->abos->partner->liste(), 'name', 'id');
        $arten = ['erste' => 'erste Rechnung', 'folge' => 'Folgerechnung', 'sonstige' => 'Anpassung'];
        $zeilen = '';
        foreach (array_slice($alle, 0, 300) as $z) {
            $zeilen .= '<tr><td>' . self::datum((int)$z['zeit'], true) . '</td><td>' . self::h($this->abos->praxis((int)$z['lizenz']) ?: 'Lizenz ' . $z['lizenz']) . '</td><td>' . Preis::euro((int)$z['netto_cent']) . '</td>'
                . '<td>' . self::h($arten[$z['art']] ?? $z['art']) . '</td><td><small>' . ($z['beleg'] !== '' ? $this->dashboard('invoices', (string)$z['beleg']) : 'Testzahlung') . '</small></td>'
                . '<td>' . self::h((string)($partner[(int)$z['partner']] ?? '')) . '</td></tr>';
        }
        return '<section class="karte"><h2>Monatssummen (netto)</h2>' . ($summen !== '' ? '<table><thead><tr><th>Monat</th><th>Rechnungen</th><th>Summe</th></tr></thead><tbody>' . $summen . '</tbody></table>' : '<p>Noch keine bezahlten Rechnungen.</p>')
            . '<p><small>Für die Buchhaltung zählen die Rechnungen und Auszahlungen bei Stripe; diese Übersicht dient der Kontrolle und der Partner-Provision.</small></p></section>'
            . ($zeilen !== '' ? '<section class="karte"><h2>Bezahlte Rechnungen</h2><div class="breit"><table><thead><tr><th>Zeit</th><th>Praxis</th><th>Netto</th><th>Art</th><th>Beleg</th><th>Partner</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div></section>' : '');
    }

    private function einstellungSeite(): string {
        $zahlung = (string)($this->config['zahlung'] ?? '');
        $hatStripe = !empty($this->config['stripe_geheim']);
        $pw = '<label>Passwort zur Bestätigung <input type="password" name="passwort" autocomplete="current-password" required></label>';
        $out = '<section class="karte" id="bezahlung"><h2>Bezahlung (Abonnement)</h2>'
            . '<p>' . match ($zahlung) {
                'test' => 'Nachgestellte Bezahlseite: Jede Praxis kann ihre Lizenz ohne Geld verlängern.',
                'stripe' => 'Stripe: Praxen schließen das Abo auf der Bezahlseite von Stripe ab.',
                default => 'Aus: Praxen sehen kein Formular „Abo abschließen“; Schlüssel stellen Sie von Hand aus.',
            } . '</p>'
            . '<form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf() . '<input type="hidden" name="aktion" value="bezahlung">'
            . '<label>Bezahlung <select name="zahlung"><option value=""' . ($zahlung === '' ? ' selected' : '') . '>aus</option>'
            . '<option value="test"' . ($zahlung === 'test' ? ' selected' : '') . '>Testmodus – kein echtes Geld, ohne Zahlungsdienst</option>'
            . ($hatStripe ? '<option value="stripe"' . ($zahlung === 'stripe' ? ' selected' : '') . '>Stripe' . ($this->stripeModus() === 'test' ? ' (Testmodus)' : '') . '</option>' : '') . '</select></label>'
            . $pw . '<button>Speichern</button></form></section>';
        $webhook = !empty($this->config['stripe_webhook']);
        $letzte = $this->protokoll ? ($this->protokoll->liste(1, 'stripe')[0] ?? null) : null;
        $out .= '<section class="karte" id="stripe"><h2>Stripe</h2>'
            . '<p>Schlüssel: ' . ($hatStripe ? '<code>' . self::h(substr((string)$this->config['stripe_geheim'], 0, 8)) . '…' . self::h(substr((string)$this->config['stripe_geheim'], -4)) . '</code> (' . $this->stripeModus() . ')' : 'noch keiner')
            . ' · Meldungen von Stripe: ' . ($webhook ? '<span class="marke gruen">eingerichtet</span>' : '<span class="marke gelb">nicht eingerichtet</span>')
            . ' · Umsatzsteuer ' . (int)($this->config['steuer'] ?? 19) . ' %' . ($letzte ? '<br><small>Letzte Meldung: ' . self::datum((int)$letzte['zeit'], true) . ' – ' . self::h((string)$letzte['text']) . '</small>' : '') . '</p>'
            . '<details' . ($hatStripe ? '' : ' open') . '><summary>So kommen Sie zum Schlüssel</summary><ol>'
            . '<li>Bei <strong>stripe.com</strong> anmelden (ein Konto im Testmodus geht ohne Firma).</li>'
            . '<li>Oben rechts <strong>Testmodus</strong> einschalten.</li>'
            . '<li><strong>Entwickler → API-Schlüssel</strong> öffnen, beim <strong>Geheimschlüssel</strong> auf „Testschlüssel anzeigen“ klicken und ihn kopieren (beginnt mit <code>sk_test_</code>).</li>'
            . '<li>Hier eintragen, speichern, danach <strong>Bei Stripe einrichten</strong> anklicken. Das legt Produkt, Preise, Kundenportal und die Meldungen an diesen Lizenzserver an.</li>'
            . '<li>Oben unter „Bezahlung“ auf <strong>Stripe</strong> stellen.</li></ol>'
            . '<p><small>Zum Ausprobieren auf der Bezahlseite die Testkarte 4242 4242 4242 4242 mit beliebigem künftigem Datum und Prüfnummer verwenden. Echte Schlüssel (<code>sk_live_</code>) werden erst angenommen, wenn Firma, Konto, AGB und Rechnungsangaben stehen.</small></p></details>'
            . '<form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf() . '<input type="hidden" name="aktion" value="stripe-schluessel">'
            . '<label>Geheimschlüssel (Testmodus) <input type="password" name="schluessel" autocomplete="off" spellcheck="false" placeholder="' . ($hatStripe ? 'leer = unverändert' : 'sk_test_…') . '"></label>'
            . '<label>Umsatzsteuer (%) <input name="steuer" type="number" min="0" max="30" value="' . (int)($this->config['steuer'] ?? 19) . '"></label>'
            . $pw . '<button>Speichern</button></form>'
            . ($hatStripe ? '<div class="knoepfe">' . $this->knopf(0, 'stripe-einrichten', $webhook ? 'Bei Stripe neu einrichten' : 'Bei Stripe einrichten') . $this->knopf(0, 'stripe-pruefen', 'Verbindung prüfen') . '</div>' : '')
            . '</section>';
        $out .= $this->zweiFaktorBereich($pw);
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
            : '<p><span class="marke gelb">aus</span> Die Verwaltung steuert Lizenzen und Preise und ist aus dem Internet erreichbar. Mit einem zweiten Schritt genügt ein erratenes Passwort nicht. Richten Sie die App, SMS oder beides ein.</p>';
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
        $namen = ['verwaltung' => 'Verwaltung', 'stripe' => 'Stripe', 'praxis' => 'Praxis', 'system' => 'System'];
        $zeilen = '';
        foreach ($this->protokoll->liste(300) as $e) {
            $zeilen .= '<tr><td>' . self::datum((int)$e['zeit'], true) . '</td><td>' . self::h($namen[$e['wer']] ?? $e['wer']) . '</td><td>' . self::h((string)$e['text']) . '</td></tr>';
        }
        return '<section class="karte"><h2>Protokoll</h2>' . ($zeilen !== '' ? '<div class="breit"><table><thead><tr><th>Zeit</th><th>Von</th><th>Was</th></tr></thead><tbody>' . $zeilen . '</tbody></table></div>' : '<p>Noch keine Einträge.</p>')
            . '<p><small>Die neuesten 300 Einträge. Ohne Schlüssel, Passwörter oder Zahlungsdaten.</small></p></section>';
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
        return 'Hochgeladen. Nr. ' . $neu['nummer'] . ' (Fassung ' . Zuordnung::tag($neu['fassung']) . ') gilt ab sofort für alle Praxen mit gültiger Lizenz.'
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
        $out .= '<p><small>Praxen mit gültiger Lizenz laden sie in Praxisherz unter „Einrichtung → T2med → Zahlen aus T2med“. Der Inhalt wird hier nirgends angezeigt.</small></p></section>'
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
