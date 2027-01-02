<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Einrichtung → Verbindungen → E-Mail und KIM (Wunsch des Nutzers 21.12.2026): jede E-Mail-Adresse steht nur einmal, mit den Schaltern
 * „Senden“ und „Empfangen“ und einer Anmeldung für beides. Die Zugänge hält core/lib/praxisherz/verbindungen.py (Senden: mail,
 * mail_weitere; Empfangen: postfaecher, siehe postfach.py). Abgerufen wird vom Modul mit der Verbindung „postfaecher“ (Dokumente); was mit
 * den Nachrichten geschieht, steht dort. Passwörter erscheinen nie.
 */
final class MailSeite {
    public const WEITERE_MAX = 5;
    public const SICHER = ['tls' => 'SSL/TLS (meist 993 bzw. 995)', 'starttls' => 'STARTTLS', 'ohne' => 'Unverschlüsselt (nur im Praxisnetz)'];
    public const KVDOX_POP3 = 'mail.akquinet.kim.telematik:995';

    /**
     * @param array $st Status aus Connections::status()
     * @param callable $hidden fn(string $aktion, array $extra = []): string – CSRF und Aktion
     * @param callable $testLine fn(array $tests, string $key): string
     */
    public function __construct(private array $st, private $hidden, private $testLine) {}

    private function form(string $aktion, array $extra, string $innen, string $klasse = 'inline'): string {
        return '<form method="post" action="/verwaltung/verbindungen" class="' . $klasse . '">' . ($this->hidden)($aktion, $extra) . $innen . '</form>';
    }

    private static function wahl(string $name, string $label, array $werte, string $gewaehlt): string {
        $o = '';
        foreach ($werte as $w => $t) $o .= '<option value="' . V::h((string)$w) . '"' . ((string)$w === $gewaehlt ? ' selected' : '') . '>' . V::h($t) . '</option>';
        return '<label>' . V::h($label) . '<select name="' . $name . '">' . $o . '</select></label>';
    }

    private static function passwort(string $name, string $label, bool $gesetzt, string $leer = ''): string {
        return V::input($name, $label, 'password', '', 'autocomplete="new-password" maxlength="300" placeholder="' . V::h($gesetzt ? 'gespeichert' : $leer) . '"' . ($gesetzt ? ' title="Leer lassen, um das gespeicherte Passwort zu behalten"' : ''));
    }

    /** Welches Modul ruft Postfächer ab? [Name, Pfad] oder null. */
    private function abrufer(): ?array {
        foreach ($this->st['nutzung'] as $u) if (($u['verbindung'] ?? '') === 'postfaecher') return [(string)$u['name'], '/' . (string)$u['modul'] . '/einstellungen'];
        return null;
    }

    /**
     * Adressen: je Absender der passende Empfang mit derselben Adresse, dahinter Postfächer ohne Versand.
     * @return list<array{konto: string, k: ?array, f: ?array, adresse: string}>
     */
    public static function adressen(array $st): array {
        $faecher = array_values(array_filter($st['postfaecher'] ?? [], fn($f) => ($f['art'] ?? '') === 'email'));
        $aus = [];
        $sender = $st['mail'] ? ['haupt' => $st['mail']] : [];
        foreach ($st['mail_weitere'] ?? [] as $k) $sender[(string)$k['id']] = $k;
        foreach ($sender as $id => $k) {
            $fach = null;
            foreach ($faecher as $i => $f) if (strtolower((string)($f['adresse'] ?? '')) === strtolower((string)$k['absender'])) { $fach = $f; unset($faecher[$i]); break; }
            $aus[] = ['konto' => (string)$id, 'k' => $k, 'f' => $fach, 'adresse' => (string)$k['absender']];
        }
        foreach ($faecher as $f) $aus[] = ['konto' => '', 'k' => null, 'f' => $f, 'adresse' => (string)($f['adresse'] ?? '')];
        return $aus;
    }

    /** Prüfung gescheitert? */
    private function kaputt(string $key): bool {
        $t = $this->st['tests'][$key] ?? null;
        return is_array($t) && !($t['ok'] ?? false);
    }

    // ---- E-Mail -----------------------------------------------------------------------------------------------------
    /** $offen: Kennung der Adresse, die aufgeklappt sein soll (`?a=`); $gmail: Abschnitt „Gmail-Konto verbinden“. */
    public function mail(string $offen, string $fehler, string $gmail): string {
        $adressen = self::adressen($this->st);
        $o = '<section><h2>E-Mail</h2>' . $fehler . '<p class="muted hilfe-zeile">Jede E-Mail-Adresse der Praxis steht hier einmal: zum Senden, zum Empfangen oder für beides.'
            . V::hilfe('Gesendet werden Anmeldecodes, Links zum Passwort, Rechnungen, Einladungen und Antworten. Empfangene E-Mails holt das Modul Dokumente jede Minute ab. Was damit geschieht (Anliegen, Ordner, Löschen, Spam), stellen Sie dort ein.') . '</p>';
        foreach ($adressen as $a) $o .= $this->zeile($a, $offen, count($adressen) === 1);
        $voll = count($this->st['mail_weitere']) >= self::WEITERE_MAX;
        if (!$voll) $o .= '<details class="fold" id="mail-neu"' . (!$adressen || $offen === 'neu' ? ' open' : '') . '><summary><h3>' . V::icon('plus') . ' E-Mail-Adresse hinzufügen</h3></summary>' . $this->formular(null) . '</details>';
        return $o . $gmail . $this->zuordnung($adressen) . '</section>';
    }

    private function zeile(array $a, string $offen, bool $einzige): string {
        [$konto, $k, $f] = [$a['konto'], $a['k'], $a['f']];
        $gmail = $k && ($k['art'] ?? '') === 'gmail';
        $kid = $konto === 'haupt' ? 'mail' : 'mail:' . $konto;
        $fid = (string)($f['id'] ?? '');
        $kFehler = $k && ($this->kaputt($kid) || ($gmail && empty($k['verbunden'])));
        $fFehler = $f && !empty($f['an']) && $this->kaputt('postfach:' . $fid);
        $marken = ($k ? ' <span class="tag ' . ($kFehler ? 'err">Senden: Fehler' : 'ok">✓ Senden') . '</span>' : '')
            . ($f ? ' <span class="tag ' . (empty($f['an']) ? '">Empfangen aus' : ($fFehler ? 'err">Empfangen: Fehler' : 'ok">✓ Empfangen')) . '</span>' : '')
            . ($gmail ? ' <span class="tag opt">Gmail</span>' : '');
        $titel = $a['adresse'] !== '' ? $a['adresse'] : (string)($f['name'] ?? $f['nutzer'] ?? 'Postfach');
        $auf = $kFehler || $fFehler || $einzige || ($offen !== '' && in_array($offen, [$konto, $fid], true));
        $ids = ['konto' => $konto, 'fach' => $fid];
        return '<details class="fold" id="adr-' . V::h($fid !== '' ? $fid : $konto) . '"' . ($auf ? ' open' : '') . '><summary><h3>' . V::h($titel) . $marken . '</h3></summary>'
            . ($gmail ? (empty($k['verbunden']) ? '<p class="error">Gmail: noch nicht angemeldet (unten „Gmail-Konto zum Senden verbinden“).</p>' : '<div class="status-ok">Mit Google verbunden: ' . V::h((string)$k['absender']) . '</div>') : '')
            . '<div class="verb-block">' . $this->formular($a)
            . '<div class="actions">' . $this->form('mail-pruefen', $ids, '<button>Verbindung prüfen</button>') . ' '
            . ($k ? $this->form('testmail', ['id' => $konto === 'haupt' ? '' : $konto], '<input type="email" name="an" placeholder="empfaenger@example.org" required maxlength="254" aria-label="Empfänger der Testnachricht"> <button>Testnachricht senden</button>', 'inline grp') . ' ' : '')
            . $this->form('mail-adresse-entfernen', $ids, '<button class="danger" data-loeschen="Adresse entfernen?">Entfernen</button>') . '</div></div>'
            . ($k ? $this->pruefzeile('Senden', $kid) : '') . ($f && !empty($f['an']) ? $this->pruefzeile('Empfangen', 'postfach:' . $fid) . $this->zertifikat($f) . $this->weiter($fid) : '')
            . '</details>';
    }

    /** Ergebnis der letzten Prüfung; „noch nicht geprüft“ steht schon beim Haken (ungeprueft). */
    private function pruefzeile(string $was, string $key): string {
        return !is_array($this->st['tests'][$key] ?? null) ? '' : '<div class="mail-pruef"><strong>' . $was . '</strong>' . ($this->testLine)($this->st['tests'], $key) . '</div>';
    }

    private function ungeprueft(bool $an, string $key): string {
        return $an && !is_array($this->st['tests'][$key] ?? null) ? ' <small>noch nicht geprüft</small>' : '';
    }

    /** Weg zu dem, was mit Eingegangenem geschieht. */
    private function weiter(string $fid): string {
        $m = $this->abrufer();
        return $m ? '<p><a href="' . V::h($m[1]) . '?post=' . V::h($fid) . '#post">Was mit eingehenden Nachrichten geschieht: ' . V::h($m[0]) . ' → Einstellungen</a></p>'
            : '<p class="error">Zum Abrufen fehlt das Modul Dokumente. ' . V::ziel('modul', 'dokumente') . '</p>';
    }

    /** Nicht öffentlich beglaubigtes Zertifikat: Abdruck vergleichen und bestätigen; ein bestätigtes lässt sich vergessen. */
    private function zertifikat(array $f): string {
        $neu = (string)($this->st['tests']['postfach:' . $f['id']]['zertifikat'] ?? '');
        $lesbar = fn(string $hex) => strtoupper(implode(':', str_split($hex, 2)));
        if (preg_match('/^[0-9a-f]{64}$/D', $neu)) return '<div class="box wide mail-zert"><p><strong>Zertifikat bestätigen.</strong> Der Server zeigt ein Zertifikat, das nicht öffentlich beglaubigt ist'
            . ($f['art'] === 'kim' ? ' (beim KIM-Clientmodul üblich)' : '') . '. Vergleichen Sie den Abdruck mit der Anzeige am Gerät oder den Angaben Ihres IT-Dienstleisters:</p><p><code>' . $lesbar($neu) . '</code></p>'
            . $this->form('postfach-zertifikat', ['id' => (string)$f['id'], 'abdruck' => $neu, 'v' => $f['art'] === 'kim' ? 'kim' : 'mail'], '<button>Diesem Zertifikat vertrauen</button>') . '</div>';
        $alt = (string)($f['abdruck'] ?? '');
        return $alt === '' ? '' : '<details class="fold"><summary><h4>Bestätigtes Zertifikat</h4></summary><p><code>' . V::h($lesbar($alt)) . '</code></p>'
            . $this->form('postfach-zertifikat', ['id' => (string)$f['id'], 'abdruck' => '', 'v' => $f['art'] === 'kim' ? 'kim' : 'mail'], '<button data-frage="Zertifikat vergessen?">Zertifikat vergessen</button>') . '</details>';
    }

    /** Formular einer Adresse; null = neue Adresse. */
    private function formular(?array $a): string {
        $k = $a['k'] ?? null;
        $f = $a['f'] ?? null;
        $gmail = $k && ($k['art'] ?? '') === 'gmail';
        $eigen = $gmail || !empty($f['eigen']);
        $sec = (string)($k['sicherheit'] ?? 'starttls');
        $nutzer = $k && !$gmail ? (string)($k['benutzer'] ?? '') : ($f && !$eigen ? (string)$f['nutzer'] : '');
        $pw = ($k && !$gmail && !empty($k['passwort_gesetzt'])) || ($f && !$eigen && !empty($f['passwort_gesetzt']));
        $kid = ($a['konto'] ?? '') === 'haupt' ? 'mail' : 'mail:' . ($a['konto'] ?? '');
        $o = '<div class="form-zwei drei">' . V::input('adresse', 'E-Mail-Adresse', 'email', (string)($a['adresse'] ?? ''), 'required maxlength="254" placeholder="praxis@example.org"' . ($gmail ? ' readonly' : ''))
            . ($gmail ? '' : V::input('benutzer', 'Benutzername (leer = E-Mail-Adresse)', 'text', $nutzer, 'maxlength="254" autocomplete="off" spellcheck="false"')
                . self::passwort('passwort', 'Passwort', $pw)) . '</div>';
        // Senden
        $o .= '<fieldset class="mail-weg"><legend>' . V::checkbox('senden', '1', 'Senden', $a === null || $k !== null) . $this->ungeprueft($k !== null, $kid) . '</legend><div class="mail-felder">'
            . ($gmail ? '<p class="muted">Gesendet wird über die Anmeldung bei Google.</p>' : '<div class="form-zwei drei">'
                . V::input('host', 'SMTP-Server', 'text', (string)($k['host'] ?? ''), 'maxlength="253" spellcheck="false" placeholder="smtp.example.org"')
                . V::input('port', 'Port', 'number', (string)($k['port'] ?? '587'), 'min="1" max="65535"')
                . self::wahl('sicherheit', 'Verschlüsselung', ['starttls' => 'STARTTLS (meist 587)', 'smtps' => 'SSL/TLS (meist 465)'], $sec) . '</div>') . '</div></fieldset>';
        // Empfangen
        $o .= '<fieldset class="mail-weg"><legend>' . V::checkbox('empfangen', '1', 'Empfangen', $f !== null && !empty($f['an']))
            . ($f !== null && !empty($f['an']) ? $this->ungeprueft(true, 'postfach:' . $f['id']) : '<small class="mail-hinweis">Haken setzen, dann erscheinen hier Server, Protokoll und Port</small>') . '</legend><div class="mail-felder">'
            . ($this->abrufer() ? '' : '<p class="muted">Zum Abrufen fehlt das Modul Dokumente. ' . V::ziel('modul', 'dokumente') . '</p>')
            . '<div class="form-zwei drei">' . V::input('e_host', 'Server zum Empfangen', 'text', (string)($f['host'] ?? ($gmail ? 'imap.gmail.com' : '')), 'maxlength="120" spellcheck="false" placeholder="imap.example.org"')
            . self::wahl('e_protokoll', 'Protokoll', ['imap' => 'IMAP (empfohlen)', 'pop3' => 'POP3'], (string)($f['protokoll'] ?? 'imap'))
            . V::input('e_port', 'Port (IMAP 993, POP3 995)', 'number', (string)($f['port'] ?? '993'), 'min="1" max="65535"')
            . self::wahl('e_sicher', 'Verschlüsselung', self::SICHER, (string)($f['sicher'] ?? 'tls'))
            . V::input('e_ordner', 'Ordner (nur IMAP)', 'text', (string)($f['ordner'] ?? 'INBOX'), 'maxlength="80" spellcheck="false"') . '</div>'
            . ($gmail ? '<p class="muted hilfe-zeile">Gmail erlaubt Praxisherz nur das Senden. Zum Empfangen brauchen Sie ein App-Passwort.'
                . V::hilfe('Im Google-Konto unter Sicherheit die Bestätigung in zwei Schritten einschalten, danach nach „App-Passwörter“ suchen und eines für „Praxisherz“ anlegen. Dieses Passwort hier eintragen.') . '</p>'
                . '<div class="form-zwei">' . self::passwort('e_passwort', 'App-Passwort', !empty($f['passwort_gesetzt'])) . '</div>'
                : '<div class="mail-eigen">' . V::checkbox('eigen', '1', 'Zum Empfangen andere Zugangsdaten verwenden', $eigen) . '<div class="mail-felder"><div class="form-zwei">'
                    . V::input('e_nutzer', 'Benutzername zum Empfangen', 'text', $eigen ? (string)($f['nutzer'] ?? '') : '', 'maxlength="254" autocomplete="off" spellcheck="false"')
                    . self::passwort('e_passwort', 'Passwort zum Empfangen', $eigen && !empty($f['passwort_gesetzt'])) . '</div></div></div>')
            . ($f ? '' : V::checkbox('alles', '1', 'Auch Nachrichten holen, die jetzt schon im Postfach liegen', false))
            . '</div></fieldset>';
        return $this->form('mail-adresse', ['konto' => (string)($a['konto'] ?? ''), 'fach' => (string)($f['id'] ?? '')], $o . '<button>Speichern und prüfen</button>', 'box wide mail-form');
    }

    /** „Welche Adresse verschickt was“: erst ab zwei Adressen zum Senden. */
    private function zuordnung(array $adressen): string {
        $konten = [];
        foreach ($adressen as $a) if ($a['k']) $konten[$a['konto'] === 'haupt' ? '' : $a['konto']] = $a['adresse'];
        if (count($konten) < 2) return '';
        $wahl = $this->st['mail_wahl'];
        $module = [];
        foreach ($this->st['nutzung'] as $u) if (($u['verbindung'] ?? '') === 'nachrichten') $module[(string)$u['modul']] = (string)$u['name'];
        $o = self::wahl('system', 'Systemmails der Basis', $konten, (string)($wahl['system'] ?? ''));
        foreach ($module as $mid => $name) $o .= self::wahl('modul[' . $mid . ']', $name, $konten, (string)($wahl['module'][$mid] ?? ''));
        return '<h3 id="mail-wahl" class="hilfe-zeile">Welche Adresse verschickt was' . V::hilfe('Systemmails sind Anmeldecodes, Links zum Passwort, Warnungen und Nachrichten der Basis. '
            . 'Bei den Modulen gilt die Adresse für alles, was das Modul von sich aus verschickt, zum Beispiel Einladungen zu Fragebögen. '
            . 'Antworten auf E-Mails von Patienten gehen von der Adresse hinaus, an die der Patient geschrieben hat, wenn sie hier zum Senden eingerichtet ist.') . '</h3>'
            . $this->form('mail-wahl', [], '<div class="form-zwei">' . $o . '</div><button>Speichern</button>', 'box wide');
    }

    // ---- KIM --------------------------------------------------------------------------------------------------------
    public function kim(string $offen): string {
        $alle = array_values(array_filter($this->st['postfaecher'] ?? [], fn($f) => ($f['art'] ?? '') === 'kim'));
        $o = '<section><h2>KIM</h2><p class="muted hilfe-zeile">Arztbriefe und Befunde über KIM empfangen und senden.'
            . V::hilfe('Praxisherz holt die Nachrichten beim KIM-Clientmodul im Praxisnetz ab (z. B. von kv.dox); das Clientmodul entschlüsselt sie über Konnektor und Praxisausweis. '
                . 'Übernommen werden nur Befunde (Arztbriefe und KIM-Mails mit PDF oder Bild). Rückmeldungen zur eAU, Abrechnung, DMP und Labordaten bleiben für T2med liegen.') . '</p>';
        foreach ($alle as $f) {
            $fid = (string)$f['id'];
            $kaputt = !empty($f['an']) && $this->kaputt('postfach:' . $fid);
            $o .= '<details class="fold" id="kim-' . V::h($fid) . '"' . ($kaputt || count($alle) === 1 || $offen === $fid ? ' open' : '') . '><summary><h3>' . V::h((string)$f['adresse'])
                . ' <span class="tag ' . (empty($f['an']) ? '">aus' : ($kaputt ? 'err">Fehler' : 'ok">✓ Empfangen')) . '</span>' . ((int)($f['smtp_port'] ?? 0) > 0 ? ($this->kaputt('kimsenden:' . $fid) ? ' <span class="tag err">Senden: Fehler</span>' : ' <span class="tag ok">✓ Senden</span>') : '') . '</h3></summary>'
                . '<div class="verb-block">' . $this->kimFormular($f) . '<div class="actions">' . $this->form('postfach-pruefen', ['id' => $fid], '<button>Verbindung prüfen</button>') . ' '
                . ((int)($f['smtp_port'] ?? 0) > 0 ? $this->form('kim-testnachricht', ['id' => $fid], '<button title="Schickt eine Testnachricht an ' . V::h((string)$f['adresse']) . '">Testnachricht an mich selbst</button>') . ' ' : '')
                . $this->form('postfach-entfernen', ['id' => $fid], '<button class="danger" data-loeschen="KIM-Konto entfernen?">Entfernen</button>') . '</div></div>'
                . $this->pruefzeile('Empfangen', 'postfach:' . $fid) . ((int)($f['smtp_port'] ?? 0) > 0 ? $this->pruefzeile('Senden', 'kimsenden:' . $fid) : '') . $this->zertifikat($f) . $this->weiter($fid) . '</details>';
        }
        return $o . '<details class="fold" id="kim-neu"' . (!$alle || $offen === 'neu' ? ' open' : '') . '><summary><h3>' . V::icon('plus') . ' KIM-Adresse hinzufügen</h3></summary>' . $this->kimFormular(null) . '</details>'
            . $this->konnektor($offen)
            // „KIM-Filter für T2med“: Das Modul Dokumente kennt Stand und Regeln, core.js setzt seinen Abschnitt hier ein
            . ($alle && ($a = $this->abrufer()) ? '<div id="kim-filter" data-kim-filter="' . V::h($a[1]) . '/kim-filter" aria-live="polite"><p class="muted">KIM-Filter für T2med wird geladen …</p></div>' : '') . '</section>';
    }

    /** Unterpunkt „Konnektor“: Zugang zum KIM-Verzeichnis (LDAP-Proxy) für die Suche nach KIM-Adressen. Ab Werk leer = keine Suche. */
    private function konnektor(string $offen): string {
        $k = $this->st['kim_konnektor'] ?? null;
        $t = $this->st['tests']['kim-konnektor'] ?? null;
        $lesbar = fn(string $hex) => strtoupper(implode(':', str_split($hex, 2)));
        $neu = (string)($t['zertifikat'] ?? '');
        $alt = (string)($k['abdruck'] ?? '');
        $bestaetigen = $k && preg_match('/^[0-9a-f]{64}$/D', $neu) === 1;
        $kaputt = $k && is_array($t) && !($t['ok'] ?? false);
        $client = !empty($k['client_gesetzt']);
        $bis = (int)($k['client_bis'] ?? 0);
        $marke = !$k ? '">nicht eingerichtet' : ($bestaetigen || empty($this->st['kim_suche']) ? 'warn">Zertifikat bestätigen' : ($kaputt ? 'err">Fehler' : 'ok">✓ eingerichtet'));
        $o = '<details class="fold" id="kim-konnektor"' . ($kaputt || $offen === 'konnektor' ? ' open' : '') . '><summary><h3>Konnektor: im KIM-Verzeichnis suchen <span class="tag ' . $marke . '</span></h3></summary>'
            . '<p class="muted hilfe-zeile">Mit diesen Angaben finden Sie KIM-Adressen anderer Praxen und Kliniken, ohne sie abzutippen. Freiwillig.'
            . V::hilfe('Gesucht wird im Verzeichnisdienst der Telematikinfrastruktur, über den Konnektor der Praxis. Hinaus gehen nur Name, Ort, Postleitzahl oder KIM-Adresse der gesuchten Einrichtung, nie Angaben zu Patienten. '
                . 'Praxisherz fragt nur, wenn jemand sucht, und hebt Antworten höchstens 5 Minuten auf.') . '</p>';
        // Zuerst, was noch zu tun ist
        if ($bestaetigen) $o .= '<div class="box wide mail-zert"><p><strong>Zertifikat des Konnektors bestätigen.</strong> Der Konnektor zeigt seinen Fingerprint (SHA-256) in der eigenen Verwaltungsoberfläche. Vergleichen Sie ihn:</p><p><code>'
            . $lesbar($neu) . '</code></p>' . $this->form('kim-konnektor-zertifikat', ['abdruck' => $neu], '<button>Diesem Zertifikat vertrauen</button>') . '</div>';
        if ($bis > 0 && $bis < time() + 30 * 86400) $o .= '<p class="error">Das Client-Zertifikat ' . ($bis < time() ? 'ist seit ' : 'läuft ab am ') . date('d.m.Y', $bis) . ($bis < time() ? ' abgelaufen' : '') . '. Bitte im Konnektor ein neues erzeugen und hier eintragen.</p>';
        $o .= '<div class="verb-block"><form method="post" action="/verwaltung/verbindungen" class="box wide" data-konnektor-form data-nicht-merken>' . ($this->hidden)('kim-konnektor', ['p12' => '']) . '<div class="form-zwei drei">'
            . V::input('host', 'Adresse des Konnektors', 'text', (string)($k['host'] ?? ''), 'required maxlength="120" spellcheck="false" autocomplete="off" placeholder="192.0.2.20"')
            . V::input('port', 'Port', 'number', (string)($k['port'] ?? '636'), 'required min="1" max="65535"')
            . self::wahl('sicher', 'Verschlüsselung', ['tls' => 'Verschlüsselt, TLS (Port 636)', 'ohne' => 'Unverschlüsselt (nur Port 389)'], (string)($k['sicher'] ?? 'tls')) . '</div>'
            . '<details class="fold"' . ($client ? ' open' : '') . '><summary><h4>Client-Zertifikat (nur, wenn der Konnektor eines verlangt)' . ($client ? ' <span class="tag ok">✓ gespeichert' . ($bis > 0 ? ', gültig bis ' . date('d.m.Y', $bis) : '') . '</span>' : '') . '</h4></summary>'
            . '<div class="form-zwei"><label>' . ($client ? 'Neue .p12-Datei aus dem Konnektor' : '.p12-Datei aus dem Konnektor') . '<input type="file" accept=".p12,.pfx,application/x-pkcs12" data-konnektor-p12 data-max="65536"></label>'
            . V::input('kennwort', 'Kennwort der Datei', 'password', '', 'autocomplete="new-password" maxlength="300"') . '</div><p class="muted" data-konnektor-meldung role="status" hidden></p>'
            . ($client ? V::checkbox('client_entfernen', '1', 'Gespeichertes Client-Zertifikat löschen', false) : '') . '</details>'
            . '<details class="fold"><summary><h4>Was am Konnektor einzustellen ist</h4></summary><ul class="muted"><li>Der Konnektor ist online, und der Praxisherz-Server erreicht ihn im Praxisnetz auf Port 636.</li>'
            . '<li>Verlangt der Konnektor von Clientsystemen ein Zertifikat, dort eines erzeugen (RSA-3072 oder ECC mit NIST-Kurve), als .p12 exportieren und hier eintragen. Oder die Pflicht nur für den Verzeichnisdienst (LDAP) abschalten.</li>'
            . '<li>Benutzername und Kennwort gibt es für den Verzeichnisdienst nicht.</li><li>Port 389 geht nur, wenn der Konnektor auch unverschlüsselte Verbindungen erlaubt.</li></ul><p><a href="/hilfe/verbindungen#kim-konnektor">Anleitung Schritt für Schritt</a></p></details>'
            . '<button data-konnektor-senden>Speichern und prüfen</button></form>'
            . ($k ? '<div class="actions">' . $this->form('kim-konnektor-pruefen', [], '<button>Verbindung prüfen</button>') . ' ' . $this->form('kim-konnektor-entfernen', [], '<button class="danger" data-loeschen="Konnektor entfernen?">Entfernen</button>') . '</div>' : '') . '</div>';
        if ($k && is_array($t)) $o .= $this->pruefzeile('KIM-Verzeichnis', 'kim-konnektor');
        if ($alt !== '' && !$bestaetigen) $o .= '<details class="fold"><summary><h4>Bestätigtes Zertifikat</h4></summary><p><code>' . V::h($lesbar($alt)) . '</code></p>'
            . $this->form('kim-konnektor-zertifikat', ['abdruck' => ''], '<button data-frage="Zertifikat vergessen?">Zertifikat vergessen</button>') . '</details>';
        return $o . '</details><script src="' . V::datei('kim-konnektor.js') . '" defer></script>';
    }

    private function kimFormular(?array $f): string {
        $w = fn(string $n, string $vorgabe = ''): string => (string)($f[$n] ?? $vorgabe);
        $text = fn(string $n, string $label, string $platz = '', int $max = 120, string $mehr = 'required'): string => V::input($n, $label, 'text', $w($n), $mehr . ' maxlength="' . $max . '" spellcheck="false" autocomplete="off" placeholder="' . V::h($platz) . '"');
        $o = ($this->abrufer() ? '' : '<p class="muted">Für KIM fehlt das Modul Dokumente. ' . V::ziel('modul', 'dokumente') . '</p>')
            . '<p class="muted">Alle Angaben stehen in T2med in den KIM-Einstellungen; sonst nennt sie Ihr IT-Dienstleister.</p><div class="form-zwei">'
            . $text('adresse', 'KIM-Adresse der Praxis', 'praxis.beispiel@kv.dox.kim.telematik')
            . self::passwort('passwort', 'Passwort des KIM-Kontos', !empty($f['passwort_gesetzt']), 'leer lassen, wenn es keins gibt (z. B. kv.dox)')
            . $text('host', 'Adresse des KIM-Clientmoduls im Praxisnetz', '192.0.2.10')
            . V::input('port', 'POP3-Port des Clientmoduls', 'number', $w('port', '995'), 'required min="1" max="65535"')
            . self::wahl('sicher', 'Verschlüsselung', self::SICHER, $w('sicher', 'tls'))
            . $text('fachdienst', 'Mailserver des KIM-Anbieters mit Port', self::KVDOX_POP3) . '</div>'
            . '<p class="muted">Der Mailserver ist der Server des Anbieters in der TI, nicht das Clientmodul (bei kv.dox: ' . self::KVDOX_POP3 . '). In T2med steht er im POP3-Benutzernamen zwischen dem ersten und dem zweiten „#“.</p>'
            // Zugeklappt nur, wenn alles ausgefüllt ist: Ein leeres Pflichtfeld in einem geschlossenen Abschnitt hielte das Speichern ohne Meldung auf.
            . '<details class="fold kim-kontext"' . ($w('mandant') !== '' && $w('client') !== '' && $w('platz') !== '' ? '' : ' open') . '><summary><h4>Konnektor: Mandant, Client-System, Arbeitsplatz</h4></summary>'
            . '<p class="muted">Genau so eintragen wie im Konnektor (Groß- und Kleinschreibung). Sie können die Angaben verwenden, mit denen T2med KIM abruft.</p><div class="form-zwei">'
            . $text('mandant', 'Mandant', '', 64) . $text('client', 'Client-System', '', 64) . $text('platz', 'Arbeitsplatz', '', 64) . '</div></details>'
            . '<details class="fold" id="kim-senden"' . ((int)$w('smtp_port', '0') > 0 ? ' open' : '') . '><summary><h4>Senden per KIM (freiwillig)</h4></summary><div class="form-zwei">'
            . V::input('smtp_port', 'SMTP-Port des Clientmoduls', 'number', (int)$w('smtp_port', '0') > 0 ? $w('smtp_port') : '', 'min="1" max="65535" placeholder="leer = nicht senden"')
            . $text('smtp_fachdienst', 'Mailserver des Anbieters für den Versand mit Port', 'Server:Port', 120, '') . '</div>'
            . '<p class="muted">Mit beiden Angaben gibt es in Dokumente → Ausgang den Weg „Per KIM“. Nach dem Speichern prüfen Sie das Senden mit „Testnachricht an mich selbst“. Sie erscheint im Telefon bei den Anliegen, ohne Telefon im KIM-Postfach.</p></details>'
            . V::checkbox('an', '1', 'Dieses KIM-Konto jede Minute abrufen', $f === null || !empty($f['an']))
            . (!empty($f['passwort_gesetzt']) ? V::checkbox('ohne_passwort', '1', 'Gespeichertes Passwort löschen (ohne Passwort abrufen)', false) : '')
            . ($f ? '' : V::checkbox('alles', '1', 'Auch Nachrichten holen, die jetzt schon im Postfach liegen', false));
        return $this->form('kim', ['id' => (string)($f['id'] ?? '')], $o . '<button>Speichern und prüfen</button>', 'box wide');
    }
}
