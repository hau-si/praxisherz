<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Rechnungsversand: Versandweg je Patient (Post oder verschlüsselte E-Mail, bei Post mit oder ohne Duplikat) und Sammelversand
 * markierter Rechnungen nach diesen Angaben bzw. der Regel aus den Einstellungen.
 * Der Patient wird nur über einen Prüfwert aus Name und Geburtsdatum wiedererkannt (kein Klartext); E-Mail-Adresse und
 * Handynummer liegen verschlüsselt in der Datenbank.
 */
final class Versand {
    public const STANDARD = ['none' => 'Auslassen (nur Patienten mit gespeichertem Versandweg)', 'post' => 'Per Post'];
    public const MAX = 50;

    public function __construct(private Config $config, private Database $db, private Letterxpress $post, private RechnungMail $mail) {}

    private function geheim(): string { return hex2bin((string)$this->config->get('app', 'encryption_key')); }

    /** Austauschordner mit dem Modul Fragebogen: dort legt der Fragebogen die Versandwahl des Patienten ab (versand/<kennung>.json). */
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_kasse';
    /** Austauschordner mit dem Modul Signatur: dieselbe Frage am Unterschriftenpad (ebenfalls versand/<kennung>.json). */
    public static string $austauschSignatur = '/var/spool/praxisherz/austausch/kasse_signatur';
    private const TITEL = ['dr', 'dr.', 'med', 'med.', 'prof', 'prof.', 'dent', 'dent.', 'herr', 'frau'];

    /**
     * Prüfwert des Patienten: Namensteile ohne Titel in fester Reihenfolge + Geburtsdatum. So passen „Mustermann, Max“ auf der Rechnung
     * und „Max Mustermann“ aus dem Fragebogen zusammen.
     */
    public function schluessel(string $name, string $geburt): string {
        $teile = array_values(array_diff(explode(' ', T2medInvoice::name($name)), self::TITEL, ['']));
        sort($teile, SORT_STRING);
        return hash_hmac('sha256', 'versand2|' . implode(' ', $teile) . '|' . $geburt, $this->geheim());
    }

    /**
     * Kurzer Prüfwert: nur erster und letzter Namensteil (ohne Titel), damit ein zweiter Vorname auf der einen Seite („Max Peter Mustermann“)
     * die Zuordnung nicht verhindert. Eine Wahl wird unter beiden Prüfwerten abgelegt; gelesen wird zuerst der volle.
     */
    private function schluesselKurz(string $name, string $geburt): string {
        $teile = array_values(array_diff(explode(' ', T2medInvoice::name($name)), self::TITEL, ['']));
        if (count($teile) <= 2) return $this->schluessel($name, $geburt);   // schon kurz: derselbe Prüfwert
        $kurz = [$teile[0], $teile[count($teile) - 1]];
        sort($kurz, SORT_STRING);
        return hash_hmac('sha256', 'versand2|' . implode(' ', $kurz) . '|' . $geburt, $this->geheim());
    }

    private function zeile(string $name, string $geburt): ?array {
        foreach (array_unique([$this->schluessel($name, $geburt), $this->schluesselKurz($name, $geburt)]) as $s) {
            $z = $this->db->one('SELECT * FROM patient_versand WHERE schluessel=?', [$s]);
            if ($z !== null) return $z;
        }
        return null;
    }

    /** $passwort: Wunsch des Patienten für das Passwort der E-Mail (sms | birthdate), '' = Einstellung der Kasse; liegt verschlüsselt beim Kontakt. */
    private function speichern(string $name, string $geburt, string $weg, bool $duplikat, string $email, string $handy, string $quelle, string $passwort = ''): void {
        $passwort = $weg === 'mail' && isset(RechnungMail::WEGE[$passwort]) ? $passwort : '';
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $kontakt = $email === '' && $handy === '' ? '' : base64_encode($nonce . sodium_crypto_secretbox((string)json_encode(['email' => $email, 'handy' => $handy] + ($passwort !== '' ? ['passwort' => $passwort] : [])), $nonce, $this->geheim()));
        foreach (array_unique([$this->schluessel($name, $geburt), $this->schluesselKurz($name, $geburt)]) as $s) {
            $this->db->query('INSERT INTO patient_versand(schluessel,weg,duplikat,kontakt,quelle,updated_at) VALUES(?,?,?,?,?,?) ON CONFLICT(schluessel) DO UPDATE SET weg=excluded.weg,duplikat=excluded.duplikat,kontakt=excluded.kontakt,quelle=excluded.quelle,updated_at=excluded.updated_at',
                [$s, $weg, $duplikat ? 1 : 0, $kontakt, $quelle, time()]);
        }
    }

    /**
     * Versandwahl der Patienten aus dem Modul Fragebogen übernehmen (Frage „Wie möchten Sie Ihre Rechnungen erhalten?“): je Datei ein Patient,
     * gespeichert als Voreinstellung wie von Hand gemerkt (Quelle „fragebogen“). Jede Datei wird danach gelöscht; Unbrauchbares ebenfalls.
     * Fehlt zur Wahl „E-Mail“ die Adresse, wird der Wunsch trotzdem gemerkt; die Adresse trägt die Praxis in der Kasse nach. Wirft nie.
     */
    public function uebernehmen(): int {
        $n = 0;
        try {
            $dateien = [];
            foreach (['fragebogen' => self::$austausch, 'signatur' => self::$austauschSignatur] as $quelle => $ordner) {
                foreach (is_dir($ordner . '/versand') ? (glob($ordner . '/versand/*.json') ?: []) : [] as $datei) $dateien[$datei] = $quelle;
            }
            foreach (array_slice($dateien, 0, 200, true) as $datei => $quelle) {
                if (!preg_match('/^[a-f0-9]{16}\.json$/D', basename($datei)) || is_link($datei)) continue;
                $roh = (int)@filesize($datei) <= 4096 ? @file_get_contents($datei) : false;
                $behalten = false;   // Misslingt nur das Speichern (z. B. Datenbank gesperrt), bleibt die Datei für den nächsten Versuch liegen
                try {
                    $d = is_string($roh) ? json_decode($roh, true) : null;
                    if (!is_array($d) || ($d['format'] ?? null) !== 1) continue;
                    $name = is_string($d['name'] ?? null) ? trim($d['name']) : '';
                    $geb = is_string($d['geburtsdatum'] ?? null) ? $d['geburtsdatum'] : '';
                    $weg = (string)($d['weg'] ?? '');
                    if ($name === '' || mb_strlen($name) > 80 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) || !in_array($weg, ['post', 'mail'], true)) continue;
                    $email = is_string($d['email'] ?? null) ? trim($d['email']) : '';
                    if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254)) $email = '';
                    $handy = RechnungMail::handy(is_string($d['handy'] ?? null) ? trim($d['handy']) : '');
                    $passwort = is_string($d['passwort'] ?? null) && isset(RechnungMail::WEGE[$d['passwort']]) ? $d['passwort'] : '';
                    $behalten = true;
                    $this->speichern($name, $geb, $weg, $weg === 'post' && ($d['duplikat'] ?? false) === true, $email, $handy, $quelle, $passwort);
                    $behalten = false;
                    $n++;
                } finally {
                    if (!$behalten) @unlink($datei);
                }
            }
        } catch (\Throwable) {
            // Der Austausch darf die Kasse nie aufhalten.
        }
        return $n;
    }

    private function kontaktLesen(string $cipher): array {
        $roh = base64_decode($cipher, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $klar = $roh !== false && strlen($roh) > $n ? sodium_crypto_secretbox_open(substr($roh, $n), substr($roh, 0, $n), $this->geheim()) : false;
        $d = $klar !== false ? json_decode($klar, true) : null;
        return ['email' => is_array($d) && is_string($d['email'] ?? null) ? $d['email'] : '', 'handy' => is_array($d) && is_string($d['handy'] ?? null) ? $d['handy'] : '',
            'passwort' => is_array($d) && is_string($d['passwort'] ?? null) && isset(RechnungMail::WEGE[$d['passwort']]) ? $d['passwort'] : ''];
    }

    private function rechnung(string $id): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        return $this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$id]) ?? throw new Problem('Diese Rechnung gibt es nicht (mehr).', 404);
    }

    /** Tests: Ersatz für das Verzeichnis der Basis (Name, Geburtsdatum → Eintrag oder null). */
    public static ?\Closure $verzeichnis = null;

    /**
     * Eintrag im Verzeichnis der Basis (Praxis → Verzeichnis) zum Patienten dieser Rechnung (Name und Geburtsdatum), sonst null.
     * Nur lesen; Änderungen gehen als Meldung an die Basis (melden()).
     */
    public function zentral(array $row): ?array {
        $name = trim((string)$row['patient_name']);
        $geb = (string)$row['patient_birthdate'];
        if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb)) return null;
        // „Mustermann, Max“ (Rechnung aus T2med) oder „Max Mustermann“: Nachname und Vorname für die Suche im Verzeichnis
        [$nach, $vor] = str_contains($name, ',') ? array_map('trim', explode(',', $name, 2)) : [(string)preg_replace('/^.*\s/u', '', $name), trim((string)preg_replace('/\s*\S+$/u', '', $name))];
        try {
            if (self::$verzeichnis) return (self::$verzeichnis)($vor, $nach, $geb);
            return class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::finden('', $vor, $nach, $geb) : null;
        } catch (\Throwable) { return null; }
    }

    /** Hat der Patient schriftlich (Fragebogen oder Unterschrift am Pad) in den Versand per E-Mail eingewilligt? */
    public static function schriftlich(?array $z): bool {
        return $z !== null && ($z['einw'] ?? '') === 'ja' && in_array($z['einw_quelle'] ?? '', ['fragebogen', 'signatur'], true);
    }

    /**
     * Ziele, die nicht (nur) dem Patienten gehören, sondern einem Heim oder einer Auskunftsperson (PraxisherzPatienten::fremd, die eine Regel der Basis).
     * $rid = Eintrag im Verzeichnis, 0 = nicht dort. Leer = alles wie immer.
     */
    public static function fremd(int $rid, string ...$ziele): array {
        return class_exists('PraxisherzPatienten') && method_exists('PraxisherzPatienten', 'fremd') ? \PraxisherzPatienten::fremd(['rid' => $rid], ...array_filter($ziele, static fn(string $z): bool => $z !== '')) : [];
    }
    /** Vor dem Versand von Hand: Stand auf dem Bildschirm, wem Adresse und Nummer gehören ($gezeigt = Feld „fremd“ der Anfrage)? Sonst geht nichts hinaus. */
    public static function fremdPruefen(array $fremd, mixed $gezeigt): void {
        if ($fremd && ($grund = \PraxisherzPatienten::fremdPruefen($fremd, $gezeigt)) !== '') throw new Problem($grund, 409);
    }

    /** Änderung an das Verzeichnis der Basis melden (Wunsch, Kontakt, mündliche Einwilligung). Wirft nie. */
    private function melden(array $row, array $m): void {
        $name = trim((string)$row['patient_name']);
        $geb = (string)$row['patient_birthdate'];
        if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) || !class_exists('PraxisherzPatienten')) return;
        [$nach, $vor] = str_contains($name, ',') ? array_map('trim', explode(',', $name, 2)) : [(string)preg_replace('/^.*\s/u', '', $name), trim((string)preg_replace('/\s*\S+$/u', '', $name))];
        try { \PraxisherzPatienten::melden(['patient' => ['nummer' => '', 'vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $geb]] + $m); } catch (\Throwable) {}
    }

    /**
     * Versandweg des Patienten dieser Rechnung: zuerst sein Wunsch im Verzeichnis der Basis, sonst der hier gespeicherte, sonst die
     * Vorgabe aus den Einstellungen. E-Mail und Handy fehlen hier, kommen sie aus dem Verzeichnis. schriftlich = Versand per E-Mail ohne
     * Rückfrage (Einwilligung aus Fragebogen oder Signatur; auch ein hier aus Fragebogen oder Signatur übernommener Wunsch „E-Mail“).
     * @return array{weg:string,duplikat:bool,email:string,handy:string,passwort:string,gespeichert:bool,quelle:string,schriftlich:bool,abgelehnt:bool}
     */
    public function wahl(array $row): array {
        $z = $this->zentral($row);
        $g = $this->zeile((string)$row['patient_name'], (string)$row['patient_birthdate']);
        $einw = ['schriftlich' => self::schriftlich($z), 'abgelehnt' => ($z['einw'] ?? '') === 'nein', 'rid' => (int)($z['rid'] ?? 0)];
        if ($z !== null && in_array((string)($z['rechnung'] ?? ''), ['post', 'postdup', 'mail'], true)) {
            $handy = (string)($z['handy'] ?? '');
            if ($handy === '') foreach ((array)($z['telefone'] ?? []) as $t) if (RechnungMail::mobil(RechnungMail::handy((string)$t))) { $handy = RechnungMail::handy((string)$t); break; }
            return ['weg' => $z['rechnung'] === 'mail' ? 'mail' : 'post', 'duplikat' => $z['rechnung'] === 'postdup', 'email' => (string)($z['email'] ?? ''), 'handy' => $handy,
                'passwort' => ['sms' => 'sms', 'geb' => 'birthdate'][(string)($z['passwort'] ?? '')] ?? '', 'gespeichert' => true, 'quelle' => 'verzeichnis'] + $einw;
        }
        $kontakt = ['email' => (string)($z['email'] ?? ''), 'handy' => (string)($z['handy'] ?? '')];
        if ($g !== null) {
            $w = ['weg' => (string)$g['weg'], 'duplikat' => (bool)$g['duplikat'], 'gespeichert' => true, 'quelle' => (string)($g['quelle'] ?? '')] + $this->kontaktLesen((string)$g['kontakt']);
            foreach ($kontakt as $f => $wert) if ($w[$f] === '') $w[$f] = $wert;
            if ($w['weg'] === 'mail' && in_array($w['quelle'], ['fragebogen', 'signatur'], true) && !$einw['abgelehnt']) $einw['schriftlich'] = true;
            return $w + $einw;
        }
        return ['weg' => $this->config->get('versand', 'standard', 'none') === 'post' ? 'post' : '', 'duplikat' => (bool)$this->config->get('versand', 'duplikat', false),
            'passwort' => '', 'gespeichert' => false, 'quelle' => ''] + $kontakt + $einw;
    }

    public function wahlZurRechnung(string $id): array { return $this->wahl($this->rechnung($id)); }

    /** Versandweg dauerhaft für den Patienten dieser Rechnung speichern (weg: '' = keiner, post, mail). */
    public function merken(string $id, array $eingabe): array {
        $row = $this->rechnung($id);
        if ((string)$row['patient_name'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$row['patient_birthdate'])) {
            throw new Problem('Auf dieser Rechnung fehlen Name oder Geburtsdatum; der Versandweg lässt sich dem Patienten nicht zuordnen.', 409);
        }
        $weg = (string)($eingabe['weg'] ?? '');
        if (!in_array($weg, ['', 'post', 'mail'], true)) throw new Problem('Unbekannter Versandweg.', 422);
        $email = trim((string)($eingabe['email'] ?? ''));
        $handyRoh = trim((string)($eingabe['handy'] ?? ''));
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254)) throw new Problem('Bitte eine gültige E-Mail-Adresse eingeben.', 422);
        $handy = RechnungMail::handy($handyRoh);
        if ($handyRoh !== '' && $handy === '') throw new Problem('Bitte die Handynummer mit Vorwahl eingeben, z. B. 0170 1234567.', 422);
        if ($weg === 'mail' && $email === '') throw new Problem('Für den Versand per E-Mail fehlt die E-Mail-Adresse.', 422);
        // Der Wunsch des Patienten für das Passwort (aus Fragebogen oder Unterschriftenpad) bleibt, solange es bei E-Mail bleibt.
        $wunsch = $weg === 'mail' ? $this->wahl($row)['passwort'] : '';
        if ($weg === 'mail' && array_key_exists('passwort', $eingabe)) $wunsch = isset(RechnungMail::WEGE[(string)$eingabe['passwort']]) ? (string)$eingabe['passwort'] : '';   // von Hand gewählt (leer = Einstellung der Kasse)
        if ($weg === 'mail' && $this->mail->wegFuer($wunsch) === 'sms' && $handy === '') throw new Problem('Für das Passwort per SMS fehlt die Handynummer.', 422);
        $this->speichern((string)$row['patient_name'], (string)$row['patient_birthdate'], $weg, !empty($eingabe['duplikat']), $email, $handy, '', $wunsch);
        // Auch ins Verzeichnis der Basis (gilt dann für alle Module); ohne Weg nur der Kontakt.
        $this->melden($row, array_filter(['rechnung' => $weg === 'mail' ? 'mail' : ($weg === 'post' ? (!empty($eingabe['duplikat']) ? 'postdup' : 'post') : ''), 'email' => $email,
            'handy' => $handy, 'passwort' => ['sms' => 'sms', 'birthdate' => 'geb'][$wunsch] ?? '', 'wer' => (string)($eingabe['wer'] ?? '')], 'strlen')
            + (!empty($eingabe['t2mails']) && is_array($eingabe['t2mails']) ? ['t2med' => ['steht' => ['email' => $eingabe['t2mails']]]] : []));      // steht in T2med schon: dort nicht mehr fragen
        return $this->wahl($row);
    }

    /** Gespeicherten Versandweg des Patienten dieser Rechnung löschen (es gilt wieder die Vorgabe). */
    public function vergessen(string $id): array {
        $row = $this->rechnung($id);
        foreach ([$this->schluessel((string)$row['patient_name'], (string)$row['patient_birthdate']), $this->schluesselKurz((string)$row['patient_name'], (string)$row['patient_birthdate'])] as $s) $this->db->query('DELETE FROM patient_versand WHERE schluessel=?', [$s]);
        return $this->wahl($row);
    }

    /**
     * Was beim Sammelversand mit dieser Rechnung geschähe: weg post|mail oder '' mit Grund. An die Adresse oder Nummer eines Heims (oder an jemanden, dem der Patient
     * die Auskunft entzogen hat) geht so nie etwas: fremd = true mit rid im Verzeichnis (0 = nicht dort), einzeln an der Kasse geht es nach einer Rückfrage.
     * @return array{weg:string,duplikat:bool,grund:string,gespeichert:bool}
     */
    public function plan(array $row, ?array $w = null): array {
        $w ??= $this->wahl($row);
        $aus = fn(string $weg, string $grund = ''): array => ['weg' => $weg, 'duplikat' => $weg === 'post' && $w['duplikat'], 'grund' => $grund, 'gespeichert' => $w['gespeichert'],
            'ohne_einwilligung' => $weg === 'mail' && !($w['schriftlich'] ?? false), 'abgelehnt' => $weg === 'mail' && ($w['abgelehnt'] ?? false)];
        $postGrund = match (true) {
            !$this->post->enabled() => 'Versand per Post ist nicht eingeschaltet (Einstellungen → Letterxpress).',
            $row['pdf'] === null => 'Original-PDF liegt nicht mehr vor.',
            Letterxpress::locked($row) => 'Bereits per Post gesendet.',
            default => '',
        };
        if ($w['weg'] === 'mail') {
            $grund = ($row['mail_status'] ?? '') === 'sent' ? 'Bereits per E-Mail gesendet.' : $this->mail->hindernis($row, $w['email'], $w['handy'], $w['passwort']);
            $fremd = [];
            if ($grund === '') {
                $f = self::fremd((int)($w['rid'] ?? 0), $w['email'], $this->mail->wegFuer($w['passwort']) === 'sms' ? $w['handy'] : '');
                $hart = array_filter($f, static fn(array $x): bool => $x['fest'] || $x['widerrufen']);
                if (!$hart) return $aus('mail') + ($f ? ['hinweis' => implode(' ', array_column($f, 'satz'))] : []);
                $grund = implode(' ', array_column($hart, 'satz')) . ' Bitte einzeln verschicken oder im Verzeichnis ändern.';
                $fremd = ['fremd' => true, 'rid' => (int)($w['rid'] ?? 0)];
            }
            // Passwort per SMS, aber keine gültige Handynummer – und der Patient hat dem Geburtsdatum als Passwort nicht zugestimmt: auf Wunsch der Praxis per Post.
            $ohneHandy = $this->config->get('versand', 'ohne_handy', false) && ($row['mail_status'] ?? '') !== 'sent' && $w['passwort'] !== 'birthdate'
                && $this->mail->wegFuer($w['passwort']) === 'sms' && !RechnungMail::mobil($w['handy'])
                && $this->mail->hindernis($row, $w['email'], '+4917000000000', $w['passwort']) === '';   // sonst stünde dem Versand noch etwas anderes im Weg
            if ($ohneHandy && $postGrund === '') return $aus('post');
            $ersatz = $this->config->get('versand', 'ersatz', false) && ($row['mail_status'] ?? '') !== 'sent';
            return $ersatz && $postGrund === '' ? $aus('post') : $aus('', $grund) + $fremd;
        }
        if ($w['weg'] === 'post') return $postGrund === '' ? $aus('post') : $aus('', $postGrund);
        return $aus('', 'Kein Versandweg für diesen Patienten gespeichert.');
    }

    /** Kurzfassung für Listen (ohne Kontaktdaten). $w = schon ermittelte Wahl desselben Patienten. */
    public function planKurz(array $row, ?array $w = null): array {
        $w ??= $this->wahl($row);
        return $this->plan($row, $w) + ['wunsch' => $w['weg']];
    }

    public const OHNE_EINWILLIGUNG = 'keine schriftliche Einwilligung in den Versand per E-Mail (nur nach Bestätigung, z. B. mündlich zugestimmt).';

    /**
     * Eine Rechnung nach Plan versenden. Per E-Mail ohne schriftliche Einwilligung nur mit $muendlich (die Person am Bildschirm hat die Warnung
     * bestätigt); das wird mit ihrem Namen als mündliche Einwilligung ins Verzeichnis gemeldet.
     */
    public function senden(string $id, bool $muendlich = false, string $wer = '', int $seit = 0): array {
        $row = $this->rechnung($id);
        $plan = $this->plan($row);
        if ($plan['weg'] === '') throw new Problem('Rechnung ' . $row['invoice_number'] . ': ' . $plan['grund'], 409);
        if ($plan['weg'] === 'post') return ['weg' => 'post'] + $this->post->send($id, $plan['duplikat'], false, $seit);
        if ($plan['ohne_einwilligung'] && !$muendlich) throw new Problem('Rechnung ' . $row['invoice_number'] . ': ' . self::OHNE_EINWILLIGUNG, 409);
        $w = $this->wahl($row);
        $e = ['weg' => 'mail'] + $this->mail->send($id, $w['email'], $w['handy'], $w['passwort'], false, $seit);
        if ($plan['ohne_einwilligung']) $this->muendlich($row, $wer);
        return $e;
    }

    /** Versand per E-Mail ohne schriftliche Einwilligung bestätigt: als mündliche Einwilligung ins Verzeichnis (mit Person und Zeit). */
    public function muendlich(array $row, string $wer): void {
        $this->melden($row, ['einwilligung' => 'ja', 'einw_quelle' => 'muendlich', 'wer' => $wer !== '' ? $wer : 'Kasse']);
    }

    /** Sekunden zwischen Klick und Anfrage, um die Browser und Server auseinanderliegen dürfen (Wartezeit abgerundet, Weg durchs Netz). */
    public const SPIELRAUM = 3;

    /** Nur Zahlungen, die vor diesem Zeitpunkt begannen, stehen einem Versand im Weg ($seit = Klick bei „Rückgängig“, 0 = jetzt: alle). */
    public static function zahlungVor(int $seit): int { return $seit > 0 ? $seit - self::SPIELRAUM : PHP_INT_MAX; }

    /**
     * Jede Rechnung geht je Klick höchstens einmal hinaus, gleich auf welchem Weg (Rechnungskarte, Sammelversand, Vorgänge; auch von zwei PCs): eine Sperre für
     * alle Wege, und nach dem Warten auf „Rückgängig“ ($seit) wird abgelehnt, was inzwischen schon hinausging oder storniert wurde.
     */
    public function geschuetzt(string $id, int $seit, callable $tun): array {
        return $this->db->locked('versand-' . $id, function () use ($id, $seit, $tun): array {
            $r = $seit > 0 ? $this->db->one('SELECT invoice_number, lxp_sent_at, mail_sent_at FROM invoice_inbox WHERE id=?', [$id]) : null;
            if ($r !== null) {
                $nummer = 'Rechnung ' . $r['invoice_number'] . ' wurde inzwischen ';
                if ($this->db->one('SELECT 1 AS x FROM stornos s JOIN payments p ON p.id=s.payment_id WHERE (p.inbox_id=? OR p.t2med_invoice=?) AND s.created_at >= CAST(? AS INTEGER) LIMIT 1', [$id, $r['invoice_number'], $seit]))
                    throw new Problem($nummer . 'storniert und deshalb nicht verschickt.', 409);
                foreach (['lxp_sent_at' => 'per Post', 'mail_sent_at' => 'per E-Mail'] as $feld => $weg)
                    if ((int)($r[$feld] ?? 0) >= $seit) throw new Problem($nummer . 'schon ' . $weg . ' verschickt und geht deshalb nicht noch einmal hinaus.', 409);
            }
            return $tun();
        });
    }

    /** Sammelversand: jede Rechnung einzeln, Fehler werden gesammelt statt abzubrechen. */
    public function sammel(array $ids, bool $muendlich = false, string $wer = '', int $seit = 0): array {
        $ids = array_values(array_unique(array_filter($ids, 'is_string')));
        if (!$ids) throw new Problem('Keine Rechnung ausgewählt.', 422);
        if (count($ids) > self::MAX) throw new Problem('Bitte höchstens ' . self::MAX . ' Rechnungen auf einmal auswählen.', 422);
        $post = $mail = 0;
        $fehler = [];
        foreach ($ids as $id) {
            try {
                $e = $this->geschuetzt($id, $seit, fn(): array => $this->senden($id, $muendlich, $wer, $seit));
                if (($e['status'] ?? '') === 'unknown') $fehler[] = (string)$e['message'];
                elseif ($e['weg'] === 'post') $post++;
                else $mail++;
            } catch (Problem $p) {
                $nummer = (string)($this->db->one('SELECT invoice_number FROM invoice_inbox WHERE id=?', [$id])['invoice_number'] ?? '');
                $fehler[] = ($nummer !== '' && !str_contains($p->getMessage(), $nummer) ? 'Rechnung ' . $nummer . ': ' : '') . $p->getMessage();
            }
        }
        $teile = [];
        if ($post) $teile[] = $post . ' per Post';
        if ($mail) $teile[] = $mail . ' per E-Mail';
        $text = $teile ? 'Versendet: ' . implode(', ', $teile) . '.' : 'Es wurde nichts versendet.';
        if ($fehler) $text .= ' Nicht versendet: ' . count($fehler) . ' (' . mb_substr(implode(' ', array_unique($fehler)), 0, 500) . ')';
        return ['post' => $post, 'mail' => $mail, 'fehler' => count($fehler), 'message' => $text];
    }
}
