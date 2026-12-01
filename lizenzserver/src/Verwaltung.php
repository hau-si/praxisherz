<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/** Verwaltungsseite des Lizenzservers: anmelden, Schlüssel ausstellen (Demo mit Ablaufdatum oder Vollschlüssel), verlängern, sperren, löschen. */
final class Verwaltung {
    public function __construct(private Lizenzen $lizenzen, private Quelle $quelle, private array $config, private string $basisPfad, private string $ip, private ?Einrichtung $einrichtung = null) {}

    private static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    private static function datum(int $t): string { return $t > 0 ? (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y') : '–'; }

    /** Datum aus dem Formular (JJJJ-MM-TT) als Tagesende; leer = 0 (unbefristet). */
    public static function bis(string $eingabe): int {
        if ($eingabe === '') return 0;
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $eingabe, new \DateTimeZone('Europe/Berlin'));
        if (!$d || $d->format('Y-m-d') !== $eingabe) throw new Fehler('Datum ungültig.');
        return $d->setTime(23, 59, 59)->getTimestamp();
    }

    public function ausgeben(string $pfad, string $methode): void {
        session_name('phlizenz');
        session_set_cookie_params(['httponly' => true, 'secure' => !getenv('LIZENZSERVER_TEST'), 'samesite' => 'Strict', 'path' => '/']);
        session_start();
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Frame-Options: DENY');
        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
        $meldung = '';
        $neu = '';
        $fehler = '';
        if ($methode === 'POST') {
            try {
                if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) throw new Fehler('Sitzung abgelaufen. Bitte die Seite neu laden.');
                $aktion = (string)($_POST['aktion'] ?? '');
                if ($aktion === 'anmelden') {
                    if (!$this->lizenzen->erlaubt('login:' . $this->ip, 8, 600)) throw new Fehler('Zu viele Fehlversuche. Bitte in 10 Minuten erneut versuchen.');
                    if (!password_verify((string)($_POST['passwort'] ?? ''), (string)$this->config['passwort_hash'])) {
                        $this->lizenzen->merken('login:' . $this->ip);
                        throw new Fehler('Passwort falsch.');
                    }
                    session_regenerate_id(true);
                    $_SESSION['angemeldet'] = time();
                    $_SESSION['csrf'] = bin2hex(random_bytes(16));
                } elseif (empty($_SESSION['angemeldet'])) {
                    throw new Fehler('Bitte anmelden.');
                } else {
                    $id = (int)($_POST['id'] ?? 0);
                    switch ($aktion) {
                        case 'abmelden': $_SESSION = []; session_regenerate_id(true); $_SESSION['csrf'] = bin2hex(random_bytes(16)); break;
                        case 'ausstellen':
                            $typ = (string)($_POST['typ'] ?? '');
                            $neu = $this->lizenzen->ausstellen((string)($_POST['praxis'] ?? ''), $typ, self::bis((string)($_POST['bis'] ?? '')), (string)($_POST['notiz'] ?? ''));
                            break;
                        case 'sperren': $this->lizenzen->sperren($id, true); $meldung = 'Schlüssel gesperrt.'; break;
                        case 'entsperren': $this->lizenzen->sperren($id, false); $meldung = 'Sperre aufgehoben.'; break;
                        case 'verlaengern': $this->lizenzen->verlaengern($id, self::bis((string)($_POST['bis'] ?? ''))); $meldung = 'Ablaufdatum geändert.'; break;
                        case 'umwandeln': $this->lizenzen->umwandeln($id); $meldung = 'In Vollschlüssel umgewandelt (unbefristet).'; break;
                        case 'server-loesen': $this->lizenzen->serverLoesen($id); $meldung = 'Bindung gelöst. Der nächste Server, der sich meldet, wird neu gebunden.'; break;
                        case 'loeschen': $this->lizenzen->loeschen($id); $meldung = 'Schlüssel gelöscht.'; break;
                        case 'quelle': $meldung = 'GitHub: ' . $this->quelle->pruefen(); break;
                        case 'bezahlung':
                            // Testmodus erlaubt jeder Praxis, ihre Lizenz ohne Geld zu verlängern: nur mit erneuter Eingabe des Passworts.
                            if (!$this->einrichtung) throw new Fehler('Einstellungen lassen sich hier nicht speichern.');
                            if (!$this->lizenzen->erlaubt('login:' . $this->ip, 8, 600)) throw new Fehler('Zu viele Fehlversuche. Bitte in 10 Minuten erneut versuchen.');
                            if (!password_verify((string)($_POST['passwort'] ?? ''), (string)$this->config['passwort_hash'])) {
                                $this->lizenzen->merken('login:' . $this->ip);
                                throw new Fehler('Passwort falsch. Die Bezahlung wurde nicht umgestellt.');
                            }
                            $zahlung = (string)($_POST['zahlung'] ?? '');
                            $this->config = $this->einrichtung->speichern($this->config, '', '', '', '', $zahlung);
                            $meldung = $zahlung === 'test' ? 'Testmodus eingeschaltet: Praxen können ein Abo abschließen, es wird kein Geld abgebucht.' : 'Bezahlung ausgeschaltet.';
                            break;
                        default: throw new Fehler('Unbekannte Aktion.');
                    }
                }
            } catch (Fehler $e) {
                $fehler = $e->getMessage();
            }
        }
        // Sitzung endet nach 30 Minuten ohne Anmeldung.
        if (!empty($_SESSION['angemeldet']) && time() - (int)$_SESSION['angemeldet'] > 1800) $_SESSION = ['csrf' => bin2hex(random_bytes(16))];
        elseif (!empty($_SESSION['angemeldet'])) $_SESSION['angemeldet'] = time();
        header('Content-Type: text/html; charset=utf-8');
        echo $this->seite(empty($_SESSION['angemeldet']) ? $this->anmeldung() : $this->uebersicht($neu), $fehler, $meldung);
    }

    private function csrf(): string { return '<input type="hidden" name="csrf" value="' . self::h($_SESSION['csrf']) . '">'; }

    private function ziel(): string { return self::h($this->basisPfad . '/verwaltung'); }

    private function seite(string $inhalt, string $fehler, string $meldung): string {
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Praxisherz – Lizenzen</title><link rel="stylesheet" href="' . self::h(str_ends_with($this->basisPfad, '.php') ? rtrim(dirname($this->basisPfad), '/') : $this->basisPfad) . '/verwaltung.css"></head><body><main><h1>Praxisherz – Lizenzen</h1>'
            . ($fehler !== '' ? '<p class="fehler" role="alert">' . self::h($fehler) . '</p>' : '') . ($meldung !== '' ? '<p class="ok" role="status">' . self::h($meldung) . '</p>' : '')
            . $inhalt . '<p class="fuss"><small>Lizenzserver ' . self::h(self::version()) . '</small></p></main></body></html>';
    }

    /** Fassung aus lizenzserver/VERSION (zeigt, ob die hochgeladenen Dateien wirklich laufen). */
    public static function version(): string {
        $v = trim((string)@file_get_contents(dirname(__DIR__) . '/VERSION'));
        return preg_match('/^[0-9A-Za-z.+-]{1,40}$/D', $v) ? $v : 'unbekannt';
    }

    private function anmeldung(): string {
        return '<form method="post" action="' . $this->ziel() . '" class="karte schmal">' . $this->csrf() . '<input type="hidden" name="aktion" value="anmelden">'
            . '<label>Passwort <input type="password" name="passwort" autocomplete="current-password" required autofocus></label><button>Anmelden</button></form>';
    }

    private function knopf(int $id, string $aktion, string $text, string $klasse = ''): string {
        return '<form method="post" action="' . $this->ziel() . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="' . $aktion . '"><input type="hidden" name="id" value="' . $id . '">'
            . '<button class="klein ' . $klasse . '">' . self::h($text) . '</button></form>';
    }

    /** Abo-Angaben zu einer Lizenz (nur wenn eines begonnen wurde): Stand, Stellen, Preis, Empfehlungscode. */
    private function aboZeile(int $id): string {
        $a = $this->lizenzen->abo ? ($this->lizenzen->abo)($id) : null;
        if (!$a || $a['stand'] === '') return '';
        $namen = ['offen' => 'Abo begonnen', 'aktiv' => 'Abo aktiv', 'pausiert' => 'Abo pausiert', 'gekuendigt' => 'Abo gekündigt'];
        $stellen = (array)$a['stellen'];
        return '<br><small>' . self::h($namen[$a['stand']] ?? $a['stand']) . ($stellen ? ' · ' . self::h(Preis::text($stellen)) . ' · ' . self::h(Preis::euro((int)$a['preis_cent'])) . ($a['zahlweise'] === 'jahr' ? ' im Jahr' : ' im Monat') : '')
            . ' · Code ' . self::h((string)$a['code']) . ($a['gutschrift_monate'] > 0 ? ' · ' . (int)$a['gutschrift_monate'] . ' Gratismonat(e) offen' : '') . '</small>';
    }

    private function uebersicht(string $neu): string {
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
                . '<td class="knoepfe"><form method="post" action="' . $this->ziel() . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="verlaengern"><input type="hidden" name="id" value="' . $id . '">'
                . '<input type="date" name="bis" aria-label="Gültig bis" value="' . ((int)$l['gueltig_bis'] ? (new \DateTimeImmutable('@' . $l['gueltig_bis']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d') : '') . '"><button class="klein">Datum setzen</button></form>'
                . ((int)$l['gesperrt'] ? $this->knopf($id, 'entsperren', 'Entsperren') : $this->knopf($id, 'sperren', 'Sperren', 'warn'))
                . ($l['typ'] === 'demo' ? $this->knopf($id, 'umwandeln', 'Zu Vollschlüssel') : '')
                . ($l['server'] !== '' ? $this->knopf($id, 'server-loesen', 'Server lösen') : '')
                . ((int)$l['gesperrt'] || $abgelaufen ? $this->knopf($id, 'loeschen', 'Löschen', 'warn') : '') . '</td></tr>';
        }
        $out .= '<section class="karte"><h2>Ausgestellte Schlüssel</h2>' . ($zeilen !== '' ? '<table><thead><tr><th>Praxis</th><th>Art</th><th>Stand</th><th>Server</th><th>Aktionen</th></tr></thead><tbody>' . $zeilen . '</tbody></table>'
            : '<p>Noch keine Schlüssel.</p>') . '</section>';
        $test = ($this->config['zahlung'] ?? '') === 'test';
        $out .= '<section class="karte" id="bezahlung"><h2>Bezahlung (Abonnement)</h2>'
            . ($test ? '<p class="fehler">Testmodus ist eingeschaltet: Jede Praxis kann ein Abo abschließen und ihre Lizenz ohne Geld verlängern. Vor dem Einsatz bei echten Praxen ausschalten.</p>'
                : '<p>Aus: Praxen sehen kein Formular „Abo abschließen“; Schlüssel stellen Sie hier von Hand aus.</p>')
            . '<form method="post" action="' . $this->ziel() . '" class="raster">' . $this->csrf() . '<input type="hidden" name="aktion" value="bezahlung">'
            . '<label>Bezahlung <select name="zahlung"><option value=""' . ($test ? '' : ' selected') . '>aus</option><option value="test"' . ($test ? ' selected' : '') . '>Testmodus – kein echtes Geld</option></select></label>'
            . '<label>Passwort zur Bestätigung <input type="password" name="passwort" autocomplete="current-password" required></label><button>Speichern</button></form>'
            . '<p><small>Ein echter Zahlungsdienst wird später angebunden.</small></p></section>';
        $out .= '<section class="karte"><h2>Verbindung</h2><p>Quelle: ' . self::h((string)$this->config['quelle']) . '</p>'
            . '<p>Öffentlicher Schlüssel dieses Lizenzservers (nicht geheim; gehört nach installer/lizenz/keys im Repository):</p>'
            . '<pre class="schluessel klein">' . self::h(Einrichtung::oeffentlich($this->config)) . '</pre><div class="knoepfe">'
            . '<form method="post" action="' . $this->ziel() . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="quelle"><button class="klein">GitHub-Zugang prüfen</button></form>'
            . '<form method="post" action="' . $this->ziel() . '">' . $this->csrf() . '<input type="hidden" name="aktion" value="abmelden"><button class="klein">Abmelden</button></form></div></section>';
        return $out;
    }
}
