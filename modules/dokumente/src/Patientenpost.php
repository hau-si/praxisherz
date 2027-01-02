<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * Dokumente an Patienten per E-Mail (Wunsch des Nutzers 17.12.2026, Entwurf A: ein Ausgang, je Entwurf Fax oder E-Mail).
 * Ein Entwurf im Ausgang (Tabelle `faxe`, Spalte `weg` = mail) geht verschlüsselt als ZIP-Datei (AES-256) oder als PDF mit Passwort über den
 * Nachrichten-Ausgang der Basis an die E-Mail-Adresse des Patienten. Das Passwort ist zufällig und geht danach per SMS an sein Handy
 * (erst wenn die E-Mail verschickt ist) oder es ist sein Geburtsdatum (TTMMJJJJ). Wie in der Kasse beim Rechnungsversand.
 *
 * E-Mail und Handy trägt man am Entwurf ein (zentrale Patientenkontakte der Basis folgen).
 *
 * Nie im Klartext gespeichert: das Passwort (bis zur SMS verschlüsselt mit Zweck `patientenpost`, danach gelöscht). Betreff, Text und
 * Dateiname der E-Mail nennen weder Titel noch Inhalt des Dokuments (Dateinamen in ZIP-Dateien sind nicht verschlüsselt).
 */
final class Patientenpost {
    public const PASSWORT = ['sms' => 'Zufällig, per SMS', 'geb' => 'Geburtsdatum, TTMMJJJJ (schützt nicht vor Personen, die es kennen)'];
    public const FORM = ['zip' => 'ZIP-Datei mit Passwort', 'pdf' => 'Verschlüsseltes PDF'];
    public const ZEICHEN = 'abcdefghjkmnpqrstuvwxyz23456789';   // ohne leicht verwechselbare Zeichen (0/o, 1/l/i)
    public const LAENGE = 12;
    public const DRUCKER = 'vPatient';                          // fester Drucker aus module.toml [[printers]]

    // ---- Angaben am Entwurf ----------------------------------------------------------------------------------------
    /** Angaben zur E-Mail eines Entwurfs (Spalte `mail`, JSON) mit Vorgaben. */
    public static function daten(array $f): array {
        $d = json_decode((string)($f['mail'] ?? ''), true);
        $d = is_array($d) ? $d : [];
        $s = fn(string $k, string $v = '') => is_string($d[$k] ?? null) ? $d[$k] : $v;
        return ['email' => $s('email'), 'handy' => $s('handy'), 'passwort' => isset(self::PASSWORT[$s('passwort')]) ? $s('passwort') : '',
            'form' => isset(self::FORM[$s('form')]) ? $s('form') : '',
            'mail_job' => $s('mail_job'), 'sms_job' => $s('sms_job'), 'an' => $s('an'), 'praxis' => $s('praxis')];
    }

    /** Patient eines Entwurfs (Spalte `patient`, JSON). */
    public static function patient(array $f): array {
        $p = json_decode((string)($f['patient'] ?? ''), true);
        $p = is_array($p) ? $p : [];
        $s = fn(string $k) => is_string($p[$k] ?? null) ? $p[$k] : '';
        return ['nachname' => $s('nachname'), 'vorname' => $s('vorname'), 'geburtsdatum' => $s('geburtsdatum'), 'nummer' => $s('nummer'), 'quelle' => $s('quelle')];
    }

    public static function patientName(array $p): string { return trim($p['vorname'] . ' ' . $p['nachname']); }

    // ---- Patientenverzeichnis der Basis: Kontakt, Wunsch und Einwilligung -------------------------------------------
    /** Tests: Ersatz für das Verzeichnis (Patient → Eintrag oder null). */
    public static ?\Closure $verzeichnis = null;

    /** Eintrag des Patienten im Patientenverzeichnis der Basis (Praxis → Verzeichnis), sonst null. */
    public static function zentral(array $p): ?array {
        if ($p['nachname'] === '') return null;
        try {
            if (self::$verzeichnis) { $z = (self::$verzeichnis)($p); return $z === null ? null : self::handyAusTelefonen($z); }
            $z = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::finden($p['nummer'], $p['vorname'], $p['nachname'], $p['geburtsdatum']) : null;
        } catch (\Throwable) { return null; }
        return $z === null ? null : self::handyAusTelefonen($z);
    }

    /** Gehört Nummer oder Adresse nicht (nur) dem Patienten (Verzeichnis::fremderKontakt der Basis; ältere Basis: unbekannt)? */
    public static function fremd(array $e, string $kontakt): ?array {
        if ($kontakt === '') return null;
        try { $v = \PraxisherzPatienten::verzeichnis(); return $v && method_exists($v, 'fremderKontakt') ? $v::fremderKontakt($e, $kontakt) : null; } catch (\PDOException) { return null; }
    }

    /** Kam Nummer oder Adresse nur aus einem Fragebogen oder Anliegen, und hat sie im Team noch niemand bestätigt (Regel der Basis, PraxisherzPatienten::seine)? */
    public static function ungeprueft(array $e, string $kontakt): bool {
        return $kontakt !== '' && self::$verzeichnis === null && method_exists('PraxisherzPatienten', 'seine') && !\PraxisherzPatienten::seine($e, $kontakt);
    }

    /** Ziele dieser Sendung, die nicht (nur) dem Patienten gehören: Adresse und, wenn das Passwort per SMS geht, die Handynummer (PraxisherzPatienten::fremd der Basis). */
    public static function fremdeZiele(?array $z, string $email, string $handy, string $passwort): array {
        return method_exists('PraxisherzPatienten', 'fremd') ? \PraxisherzPatienten::fremd($z, $email, ...($passwort === 'geb' ? [] : [$handy])) : [];
    }

    /** Ohne eigenes Handyfeld im Verzeichnis: erste Handynummer unter den Telefonnummern (aus dem Telefonbuch eingelesen) nehmen. */
    public static function handyAusTelefonen(array $z): array {
        if (trim((string)($z['handy'] ?? '')) !== '') return $z;
        foreach ((array)($z['telefone'] ?? []) as $t) {
            if (($h = \PraxisherzModul::handy((string)$t)) !== '') { $z['handy'] = $h; break; }
        }
        return $z;
    }

    /** Schriftliche Einwilligung (Fragebogen, Unterschrift am Pad) und kein Wunsch „nur in der Praxis“: dann ohne Rückfrage per E-Mail. */
    public static function ohneRueckfrage(?array $z): bool {
        return $z !== null && ($z['einw'] ?? '') === 'ja' && in_array($z['einw_quelle'] ?? '', ['fragebogen', 'signatur'], true) && ($z['dokumente'] ?? '') !== 'nein';
    }

    /** An das Patientenverzeichnis melden (wirft nie); false ohne Verbindung. */
    private static function melden(array $p, array $m): bool {
        if ($p['nachname'] === '' || !class_exists('PraxisherzPatienten')) return false;
        try {
            return \PraxisherzPatienten::melden(['patient' => ['nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburtsdatum' => $p['geburtsdatum']],
                'anlegen' => $p['geburtsdatum'] !== ''] + $m);
        } catch (\Throwable) { return false; }
    }

    /**
     * Fragebogen „Versand und Einwilligung“ anfordern (ein Klick, Wunsch des Nutzers 17.12.2026): Die Basis merkt die Anforderung, das Modul
     * Fragebogen schickt ihn in der nächsten Minute – per E-Mail, sonst per SMS. E-Mail und Handy aus dem Entwurf gehen mit.
     * Danach wartet der Entwurf auf die Antwort und geht nach schriftlicher Zustimmung von selbst hinaus (wartende(), Wunsch des Nutzers 23.12.2026).
     */
    public static function einwilligungAnfordern(int $id, array $e, array $wer, string $praxis = ''): void {
        $f = self::entwurf($id);
        $p = self::patient($f);
        $d = self::daten($f);
        $wahl = array_filter(['passwort' => isset(self::PASSWORT[(string)($e['passwort'] ?? '')]) ? (string)$e['passwort'] : '', 'form' => isset(self::FORM[(string)($e['form'] ?? '')]) ? (string)$e['form'] : ''], 'strlen');
        $email = trim((string)($e['email'] ?? $d['email']));
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254)) $email = '';
        $handy = \PraxisherzModul::handy(trim((string)($e['handy'] ?? $d['handy'])));
        // Eingetippte Angaben behalten, auch wenn danach etwas fehlt
        if (isset($e['email']) || isset($e['handy'])) { self::speichern($id, ['mail' => self::datenSetzen($f, ['email' => $email, 'handy' => $handy])]); $f = self::entwurf($id); }
        if ($p['nachname'] === '' || $p['geburtsdatum'] === '') throw new \InvalidArgumentException('Für den Fragebogen braucht der Patient Name und Geburtsdatum.');
        $z = self::zentral($p);
        if ($email === '' && $handy === '' && (string)($z['email'] ?? '') === '' && (string)($z['handy'] ?? '') === '') throw new \InvalidArgumentException('Für den Fragebogen bitte zuerst E-Mail-Adresse oder Handynummer eintragen.');
        // Der Fragebogen geht von selbst hinaus: nie nur an ein Heim
        $ziele = array_filter([$email !== '' ? $email : (string)($z['email'] ?? ''), $handy !== '' ? $handy : (string)($z['handy'] ?? '')], 'strlen');
        $fremd = array_filter(self::fremdeZiele($z, reset($ziele), (string)next($ziele), 'sms'), static fn(array $f): bool => $f['fest'] || $f['widerrufen']);
        if (count($fremd) === count($ziele)) throw new \InvalidArgumentException(implode(' ', array_column($fremd, 'satz')) . ' Für den Fragebogen bitte seine eigene Adresse oder Handynummer eintragen.');
        if (!self::melden($p, array_filter(['email' => $email, 'handy' => $handy], 'strlen') + ['anfordern' => true, 'wer' => (string)$wer['name']])) {
            throw new \RuntimeException('Das Patientenverzeichnis der Basis ist nicht erreichbar.');
        }
        self::speichern($id, ['mail' => self::datenSetzen($f, ['email' => $email, 'handy' => $handy, 'danach' => $f['weg'] === 'mail' ? ['zeit' => time(), 'wer' => mb_substr((string)$wer['name'], 0, 80), 'praxis' => mb_substr($praxis, 0, 100)] : null, 'danach_fehler' => ''] + $wahl),
            'verlauf' => self::vermerk($f, (string)$wer['name'], self::ANGEFORDERT)]);
    }

    private const ANGEFORDERT = 'Fragebogen zur Einwilligung angefordert';

    /** Zeit der Anforderung, solange danach nichts anderes geschah (sonst 0). */
    private static function angefordert(?array $f): int {
        $v = $f ? Faxen::verlauf($f) : [];
        $l = $v ? $v[count($v) - 1] : [];
        return ($l['t'] ?? '') === self::ANGEFORDERT ? (int)$l['z'] : 0;
    }

    /** Sekunden, die „Rückgängig“ nach dem Anfordern noch dasteht (0 = nicht mehr; die Basis hält die Anforderung länger zurück). */
    public static function anforderungRest(\PraxisherzModul $k, ?array $f, ?int $jetzt = null): int {
        return method_exists($k, 'rueckRest') ? $k->rueckRest(self::angefordert($f), $jetzt) : 0;
    }

    /** Eben angeforderten Fragebogen zurücknehmen: bis kurz nach dem Verschwinden des Knopfs, solange die Basis ihn sicher noch zurückhält. */
    public static function anforderungZurueck(\PraxisherzModul $k, int $id, array $wer, ?int $jetzt = null): void {
        $f = self::entwurf($id);
        $s = method_exists($k, 'rueckSekunden') ? $k->rueckSekunden() : 0;
        if ($s === 0 || ($jetzt ?? time()) > self::angefordert($f) + $s + 3) throw new \InvalidArgumentException('Zu spät: Der Fragebogen ist schon unterwegs.');
        if (!self::melden(self::patient($f), ['anfordern' => false, 'wer' => (string)$wer['name']])) throw new \RuntimeException('Das Patientenverzeichnis der Basis ist nicht erreichbar.');
        self::speichern($id, ['mail' => self::datenSetzen($f, ['danach' => null]), 'verlauf' => self::vermerk($f, (string)$wer['name'], 'Fragebogen zur Einwilligung zurückgenommen')]);
    }

    /** Wartet der Entwurf auf die Einwilligung des Patienten, um dann von selbst hinauszugehen? ['zeit', 'wer', 'praxis'] oder null. */
    public static function wartet(array $f): ?array {
        $d = json_decode((string)($f['mail'] ?? ''), true);
        $w = is_array($d) && is_array($d['danach'] ?? null) ? $d['danach'] : null;
        return $w === null || $f['status'] !== 'entwurf' || $f['weg'] !== 'mail' ? null : ['zeit' => (int)($w['zeit'] ?? 0), 'wer' => (string)($w['wer'] ?? ''), 'praxis' => (string)($w['praxis'] ?? '')];
    }

    /** Warum ein wartender Entwurf nach der Antwort nicht von selbst hinausging ('' = nichts zu melden). */
    public static function warteFehler(array $f): string {
        $d = json_decode((string)($f['mail'] ?? ''), true);
        return $f['status'] === 'entwurf' && $f['weg'] === 'mail' && is_string($d['danach_fehler'] ?? null) ? $d['danach_fehler'] : '';
    }

    /** Doch nicht von selbst senden; der Fragebogen bleibt beim Patienten. */
    public static function nichtVonSelbst(int $id, array $wer): void {
        $f = self::entwurf($id);
        if (self::wartet($f) === null) return;
        self::speichern($id, ['mail' => self::datenSetzen($f, ['danach' => null]), 'verlauf' => self::vermerk($f, (string)$wer['name'], 'Dokument geht nicht mehr von selbst hinaus')]);
    }

    /**
     * Wartende Entwürfe: Hat der Patient schriftlich zugestimmt, geht das Dokument so hinaus, wie er es gewählt hat (Adresse und Passwortweg aus dem
     * Verzeichnis). Hat er abgelehnt oder fehlt etwas, bleibt es Entwurf mit Hinweis – nie auf einem anderen Weg und nie ein zweiter Versuch von selbst.
     */
    private static function wartende(\PraxisherzModul $k): int {
        $n = 0;
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE weg = 'mail' AND status = 'entwurf' AND mail LIKE '%\"danach\":{%'")->fetchAll() as $f) {
            $w = self::wartet($f);
            if ($w === null || ($z = self::zentral(self::patient($f))) === null) continue;
            $einw = (string)($z['einw'] ?? '');
            $nein = ($einw === 'nein' && (int)($z['einw_zeit'] ?? 0) >= $w['zeit'])
                || ($einw === 'ja' && in_array($z['einw_quelle'] ?? '', ['fragebogen', 'signatur'], true) && ($z['dokumente'] ?? '') === 'nein');
            if (!$nein && !self::ohneRueckfrage($z)) continue;      // noch keine Antwort
            $id = (int)$f['id'];
            $fehler = 'Der Patient möchte Dokumente nicht per E-Mail. Bitte in der Praxis geben oder per Post schicken.';
            // Erst das Warten beenden (nur, wenn niemand den Entwurf inzwischen geändert hat), dann senden: so geht nichts zweimal hinaus
            $ohne = ['mail' => self::datenSetzen($f, ['danach' => null, 'danach_fehler' => $nein ? $fehler : ''])] + ($nein ? ['verlauf' => self::vermerk($f, '', $fehler)] : []);
            if (self::speichern($id, $ohne, $f) !== 1) continue;
            if ($nein) { $n++; continue; }
            $d = self::daten($f);
            $wunsch = (string)($z['passwort'] ?? '');
            self::$praxisName = $w['praxis'];
            [$an, $handy, $pw] = [trim((string)($z['email'] ?? '')) ?: $d['email'], trim((string)($z['handy'] ?? '')) ?: $d['handy'], isset(self::PASSWORT[$wunsch]) ? $wunsch : $d['passwort']];
            // Von selbst nie an ein Heim (dann bleibt der Entwurf mit Hinweis stehen); eine mit der Auskunftsperson geteilte Nummer darf
            $gesehen = ($fremd = self::fremdeZiele($z, $an, $handy, $pw)) ? \PraxisherzPatienten::fremdVonSelbst($fremd) : '';
            try {
                self::senden($k, $id, ['email' => $an, 'handy' => $handy, 'passwort' => $pw, 'form' => $d['form'], 'fremd' => $gesehen], ['name' => $w['wer'], 'login' => '']);
            } catch (\InvalidArgumentException | \RuntimeException $e) {
                $f = Faxen::eins($id) ?? $f;
                $fehler = 'Der Patient hat zugestimmt, das Dokument ging aber nicht von selbst hinaus: ' . $e->getMessage();
                self::speichern($id, ['mail' => self::datenSetzen($f, ['danach_fehler' => mb_substr($fehler, 0, 300)]), 'verlauf' => self::vermerk($f, '', $fehler)]);
            } finally { self::$praxisName = ''; }
            $n++;
        }
        return $n;
    }

    /** Name der Praxis im Hintergrunddienst (gemerkt beim Anfordern). */
    private static string $praxisName = '';

    /** Felder speichern; mit $gelesen nur, wenn Status, Stand und E-Mail-Angaben noch so sind wie dort (in einem Schritt geprüft). Liefert die Zahl der geänderten Zeilen. */
    private static function speichern(int $id, array $felder, ?array $gelesen = null): int {
        $felder['geaendert'] = time();
        $s = Speicher::pdo()->prepare('UPDATE faxe SET ' . implode(', ', array_map(fn($f) => "$f = ?", array_keys($felder))) . ' WHERE id = ?'
            . ($gelesen ? ' AND status = ? AND stand = ? AND mail = ?' : ''));
        $s->execute([...array_values($felder), $id, ...($gelesen ? [$gelesen['status'], $gelesen['stand'], $gelesen['mail']] : [])]);
        return $s->rowCount();
    }

    private static function datenSetzen(array $f, array $neu): string {
        $alt = json_decode((string)($f['mail'] ?? ''), true);
        return (string)json_encode(array_merge(is_array($alt) ? $alt : [], $neu), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function vermerk(array $f, string $wer, string $text): string {
        $v = Faxen::verlauf($f);
        $v[] = ['z' => time(), 'w' => mb_substr($wer, 0, 80), 't' => mb_substr($text, 0, 200)];
        return (string)json_encode(array_slice($v, -40), JSON_UNESCAPED_UNICODE);
    }

    private static function entwurf(int $id): array {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Entwurf nicht gefunden.');
        if ($f['status'] !== 'entwurf') throw new \InvalidArgumentException('Dieser Eintrag ist schon unterwegs oder gesendet.');
        return $f;
    }

    /** Weg eines Entwurfs umschalten (fax | mail). */
    public static function wegSetzen(int $id, string $weg, string $wer): void {
        if ($weg === 'kim') { Kim::wegSetzen($id, $wer); return; }
        if (!in_array($weg, ['fax', 'mail'], true)) throw new \InvalidArgumentException('Unbekannter Weg.');
        $f = self::entwurf($id);
        if ($f['weg'] === $weg) return;
        if (Kim::nurText($f)) throw new \InvalidArgumentException('Diese Nachricht hat kein Dokument und geht nur per KIM.');
        if ($f['weg'] === 'kim' && KimAnhang::liste('fax', $id)) throw new \InvalidArgumentException('Weitere PDF-Dateien gehen nur per KIM mit. Bitte zuerst die Anhänge entfernen und „Nur speichern“ drücken.');
        $felder = ['weg' => $weg, 'verlauf' => self::vermerk($f, $wer, $weg === 'mail' ? 'Weg: E-Mail an Patienten' : 'Weg: Fax'), 'sofort' => 0];
        if ($weg === 'mail') { $felder['name'] = self::patientName(self::patient($f)); $felder['nummer'] = ''; }
        else { $felder['name'] = ''; $felder['mail'] = self::datenSetzen($f, ['danach' => null, 'danach_fehler' => '']); }
        self::speichern($id, $felder);
        // Der Patient stand schon am Fax-Entwurf: jetzt auch E-Mail und Handy aus dem Verzeichnis
        if ($weg === 'mail' && ($p = self::patient($f))['nachname'] !== '' && self::daten($f)['email'] === '') self::patientSetzen($id, $p, $wer);
    }

    /** Patient eines Entwurfs (aus dem Verzeichnis gewählt oder von Hand): Empfänger der E-Mail; am Fax bestimmt er, welches Heim vorgewählt ist. */
    public static function patientSetzen(int $id, array $p, string $wer): void {
        $f = self::entwurf($id);
        $zeile = fn(string $k) => trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', mb_substr((string)($p[$k] ?? ''), 0, 80)));
        $nach = $zeile('nachname'); $vor = $zeile('vorname');
        $gebRoh = trim((string)($p['geburtsdatum'] ?? ''));
        $geb = $gebRoh === '' ? '' : Dokumente::datum($gebRoh);
        if ($gebRoh !== '' && $geb === '') throw new \InvalidArgumentException('Geburtsdatum bitte als TT.MM.JJJJ.');
        $nummer = trim((string)($p['nummer'] ?? ''));
        if ($nummer !== '' && !preg_match('/^[0-9]{1,12}$/D', $nummer)) throw new \InvalidArgumentException('Patientennummer nur aus Ziffern.');
        $neu = ['nachname' => $nach, 'vorname' => $vor, 'geburtsdatum' => $geb, 'nummer' => $nummer, 'quelle' => in_array($p['quelle'] ?? '', ['telefonbuch', 'dokument'], true) ? (string)$p['quelle'] : ($nach === '' ? '' : 'hand')];
        // Anderer Patient: Kontaktangaben des vorigen nicht stehen lassen
        $alt = self::patient($f);
        $anders = $alt['nachname'] !== '' && (Telefonbuch::norm($alt['nachname'] . $alt['vorname']) !== Telefonbuch::norm($nach . $vor) || $alt['geburtsdatum'] !== $geb);
        $mail = $anders ? self::datenSetzen($f, ['email' => '', 'handy' => '', 'passwort' => '', 'form' => '', 'danach' => null, 'danach_fehler' => '']) : (string)$f['mail'];
        // Kontakt und Passwortweg aus dem Patientenverzeichnis der Basis vorbelegen (nur leere Felder)
        if ($nach !== '' && ($z = self::zentral($neu)) !== null) {
            $d = self::daten(['mail' => $mail]);
            $mail = self::datenSetzen(['mail' => $mail], array_filter(['email' => $d['email'] === '' ? (string)($z['email'] ?? '') : '', 'handy' => $d['handy'] === '' ? (string)($z['handy'] ?? '') : '',
                'passwort' => $d['passwort'] === '' && isset(self::PASSWORT[(string)($z['passwort'] ?? '')]) ? (string)$z['passwort'] : ''], 'strlen'));
        }
        // Fax: Der Empfänger bleibt, außer es war das Heim des bisherigen Patienten – das gilt nicht für den neuen.
        $empf = $f['weg'] === 'mail' ? ['name' => self::patientName($neu)] : [];
        if ($f['weg'] === 'fax' && $f['nummer'] !== '' && (Faxen::heim($alt)['nummer'] ?? '') === $f['nummer'] && (Faxen::heim($neu)['nummer'] ?? '') !== $f['nummer']) $empf = ['name' => '', 'nummer' => ''];
        self::speichern($id, ['patient' => $neu['nachname'] === '' ? '' : (string)json_encode($neu, JSON_UNESCAPED_UNICODE), 'mail' => $mail,
            'verlauf' => self::vermerk($f, $wer, $nach === '' ? 'Patient entfernt' : 'Patient: ' . self::patientName($neu))] + $empf);
        if ($neu['quelle'] === 'hand') \PraxisherzPatienten::neu($neu, $wer, true);       // mit Patientennummer: gleich ins Verzeichnis
    }

    // ---- Verschlüsseln ----------------------------------------------------------------------------------------------
    public static function passwort(): string {
        $p = '';
        for ($i = 0; $i < self::LAENGE; $i++) $p .= self::ZEICHEN[random_int(0, strlen(self::ZEICHEN) - 1)];
        return $p;
    }

    /** Geburtsdatum (JJJJ-MM-TT) als Passwort TTMMJJJJ. */
    public static function geburtPasswort(string $iso): string {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m)) throw new \InvalidArgumentException('Für das Passwort fehlt das Geburtsdatum des Patienten.');
        return $m[3] . $m[2] . $m[1];
    }

    /** qpdf mit Argumenten über die Standardeingabe (das Passwort erscheint nicht in der Prozessliste). */
    private static function qpdf(string $argumente): int {
        if (!is_executable('/usr/bin/qpdf')) throw new \RuntimeException('qpdf fehlt. Bitte das Modul unter Einrichtung → Module neu installieren.');
        return Verarbeitung::programm(['/usr/bin/qpdf', '@-'], Verarbeitung::ZEIT, $argumente)[0];
    }

    /** PDF mit Passwort verschlüsseln (AES-256). Zwischendateien mit der Endung .pdf im eigenen Datenordner (AppArmor von qpdf). */
    public static function pdfVerschluesseln(string $pdf, string $passwort): string {
        if (!str_starts_with($pdf, '%PDF-')) throw new \InvalidArgumentException('Das Dokument ist kein PDF.');
        if ($passwort === '' || preg_match('/[\x00-\x1f\x7f]/', $passwort)) throw new \InvalidArgumentException('Ungültiges Passwort.');
        $basis = Speicher::ordner('arbeit') . '/pp-' . bin2hex(random_bytes(6));
        $ein = $basis . '.pdf'; $aus = $basis . '-aus.pdf';
        try {
            file_put_contents($ein, $pdf);
            chmod($ein, 0600);
            $c = self::qpdf(implode("\n", ['--warning-exit-0', '--encrypt', '--user-password=' . $passwort, '--owner-password=' . bin2hex(random_bytes(16)), '--bits=256', '--', $ein, $aus]) . "\n");
            $fertig = in_array($c, [0, 3], true) ? (string)@file_get_contents($aus) : '';
            if (!str_starts_with($fertig, '%PDF-') || !str_contains($fertig, '/Encrypt')) throw new \RuntimeException('Das Dokument ließ sich nicht verschlüsseln. Es wurde nichts verschickt.');
            return $fertig;
        } finally {
            @unlink($ein); @unlink($aus);
        }
    }

    /** PDF in eine ZIP-Datei mit Passwort legen (AES-256); das PDF darin ist frei und lässt sich weitergeben. */
    public static function zip(string $pdf, string $dateiname, string $passwort): string {
        if (!str_starts_with($pdf, '%PDF-')) throw new \InvalidArgumentException('Das Dokument ist kein PDF.');
        if ($passwort === '' || preg_match('/[\x00-\x1f\x7f]/', $passwort)) throw new \InvalidArgumentException('Ungültiges Passwort.');
        if (!class_exists(\ZipArchive::class) || !defined('ZipArchive::EM_AES_256')) throw new \RuntimeException('Für ZIP-Dateien mit Passwort fehlt die PHP-Erweiterung zip. Bitte das Modul unter Einrichtung → Module neu installieren.');
        $datei = Speicher::ordner('arbeit') . '/pp-' . bin2hex(random_bytes(6)) . '.zip';
        try {
            $zip = new \ZipArchive();
            if ($zip->open($datei, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Die ZIP-Datei ließ sich nicht anlegen. Es wurde nichts verschickt.');
            $ok = $zip->addFromString($dateiname, $pdf) && $zip->setEncryptionName($dateiname, \ZipArchive::EM_AES_256, $passwort);
            $ok = $zip->close() && $ok;
            $fertig = $ok ? (string)@file_get_contents($datei) : '';
            if (!str_starts_with($fertig, "PK\x03\x04")) throw new \RuntimeException('Die ZIP-Datei ließ sich nicht verschlüsseln. Es wurde nichts verschickt.');
            return $fertig;
        } finally {
            @unlink($datei);
        }
    }

    // ---- Senden ---------------------------------------------------------------------------------------------------
    private static function praxis(\PraxisherzModul $k): string { return trim($k->praxis()['name']) ?: (self::$praxisName ?: 'Ihre Praxis'); }

    /** Betreff und Text der E-Mail (Praxis → Texte und Signatur, „Dokument im Anhang“): ohne Titel, Inhalt oder Namen des Patienten (E-Mail ist nicht Ende-zu-Ende verschlüsselt). */
    public static function mail(\PraxisherzModul $k, string $passwort, string $form): array {
        $t = $k->festerText('dokument_mail', ['praxis' => self::praxis($k),
            'anhang' => $form === 'zip' ? 'Es steckt in einer ZIP-Datei mit Passwort. Nach dem Entpacken können Sie das Dokument (PDF) wie gewohnt öffnen, speichern und weitergeben. Öffnet Ihr Gerät die ZIP-Datei nicht, hilft ein Entpackprogramm, das ZIP-Dateien mit AES-Verschlüsselung unterstützt.'
                : 'Zum Schutz Ihrer Daten ist die PDF-Datei mit einem Passwort verschlüsselt.',
            'passwort' => $passwort === 'geb' ? 'Das Passwort ist Ihr Geburtsdatum mit acht Ziffern ohne Punkte (TTMMJJJJ; Beispiel: 5. März 1970 = 05031970).' : 'Das Passwort erhalten Sie getrennt per SMS auf Ihr Handy.']);
        return ['betreff' => $t['betreff'], 'text' => $t['text'] . "\n\n" . $k->signatur()];
    }

    /** Was dem Senden noch im Weg steht ('' = nichts). */
    public static function hindernis(\PraxisherzModul $k, array $p, string $email, string $handy, string $passwort): string {
        $bereit = $k->nachrichtenBereit();
        if (!$bereit['mail']) return 'E-Mail ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).';
        if ($p['nachname'] === '') return 'Bitte zuerst den Patienten eintragen.';
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) return 'Bitte eine gültige E-Mail-Adresse eingeben.';
        if ($passwort === 'geb') return $p['geburtsdatum'] === '' ? 'Für das Passwort fehlt das Geburtsdatum des Patienten.' : '';
        if (!$bereit['sms']) return 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS). Bitte das Geburtsdatum als Passwort wählen.';
        if (\PraxisherzModul::handy($handy) === '') return 'Für das Passwort per SMS fehlt eine gültige Handynummer.';
        return '';
    }

    /**
     * Entwurf per E-Mail senden. Eingabe: email, handy, passwort (sms|geb), form (zip|pdf). Die E-Mail geht sofort in den
     * Nachrichten-Ausgang; die SMS mit dem Passwort erst, wenn die E-Mail verschickt ist (abgleichen). $warten: Sekunden, die sie dort für
     * „Rückgängig“ liegen bleibt (0 = gleich verschicken), siehe zuruecknehmen().
     */
    public static function senden(\PraxisherzModul $k, int $id, array $e, array $wer, int $warten = 0): void {
        $f = self::entwurf($id);
        if ($f['weg'] !== 'mail') throw new \InvalidArgumentException('Dieser Entwurf geht per Fax.');
        $p = self::patient($f);
        $email = trim((string)($e['email'] ?? ''));
        $handyRoh = trim((string)($e['handy'] ?? ''));
        $handy = \PraxisherzModul::handy($handyRoh);
        $passwort = isset(self::PASSWORT[(string)($e['passwort'] ?? '')]) ? (string)$e['passwort'] : 'sms';
        $form = isset(self::FORM[(string)($e['form'] ?? '')]) ? (string)$e['form'] : 'zip';
        // Eingaben auch bei einem Hindernis behalten, damit nichts neu getippt werden muss
        self::speichern($id, ['mail' => self::datenSetzen($f, ['email' => mb_substr($email, 0, 254), 'handy' => $handy !== '' ? $handy : mb_substr($handyRoh, 0, 40), 'passwort' => $passwort, 'form' => $form])]);
        $grund = self::hindernis($k, $p, $email, $handy, $passwort);
        if ($grund !== '') throw new \InvalidArgumentException($grund);
        // Adresse oder Nummer eines Heims oder einer Auskunftsperson: nur, wenn das vor dem Klick dastand (Feld fremd)
        $z = self::zentral($p);
        $fremd = self::fremdeZiele($z, $email, $handy, $passwort);
        if ($fremd && ($grund = \PraxisherzPatienten::fremdPruefen($fremd, $e['fremd'] ?? '')) !== '') throw new \InvalidArgumentException($grund);
        // Ohne schriftliche Einwilligung (Fragebogen, Unterschrift am Pad) nur nach der Warnung; das gilt dann als mündliche Einwilligung.
        $muendlich = !self::ohneRueckfrage($z);
        if ($muendlich && empty($e['muendlich'])) {
            throw new \InvalidArgumentException(($z['dokumente'] ?? '') === 'nein' ? 'Der Patient möchte Dokumente nur in der Praxis bekommen. Nur senden, wenn er jetzt mündlich zugestimmt hat (Haken setzen).'
                : 'Der Patient hat nicht schriftlich in den Versand per E-Mail eingewilligt. Nur senden, wenn er mündlich zugestimmt hat (Haken setzen) – oder den Fragebogen zur Einwilligung schicken.');
        }
        $pdfPfad = Faxen::pfad($f);
        $pdf = is_file($pdfPfad) ? (string)file_get_contents($pdfPfad) : '';
        if ($pdf === '') throw new \RuntimeException('Das Dokument ist nicht mehr gespeichert.');
        $geheim = $passwort === 'geb' ? self::geburtPasswort($p['geburtsdatum']) : self::passwort();
        $datum = date('d.m.Y');
        $anhang = $form === 'zip'
            ? ['name' => "Dokument $datum.zip", 'typ' => 'application/zip', 'daten' => self::zip($pdf, "Dokument $datum.pdf", $geheim)]
            : ['name' => "Dokument $datum.pdf", 'typ' => 'application/pdf', 'daten' => self::pdfVerschluesseln($pdf, $geheim)];
        if (strlen($anhang['daten']) > \PraxisherzModul::ANHANG_MAX) throw new \InvalidArgumentException('Das Dokument ist für eine E-Mail zu groß (höchstens ' . intdiv(\PraxisherzModul::ANHANG_MAX, 1048576) . ' MB).');
        ['betreff' => $betreff, 'text' => $text] = self::mail($k, $passwort, $form);
        $job = $k->mailSenden($email, $betreff, $text, $anhang, '', [], $warten);
        $f = Faxen::eins($id) ?? $f;
        $text = 'Per E-Mail an ' . $email . ' (' . ($form === 'zip' ? 'ZIP' : 'PDF') . ', Passwort ' . ($passwort === 'geb' ? '= Geburtsdatum' : 'per SMS an ' . $handy) . ')';
        // Kontakt (und bei Bestätigung die mündliche Einwilligung) ins Patientenverzeichnis
        self::melden($p, array_filter(['email' => $email, 'handy' => $handy, 'wer' => (string)$wer['name']], 'strlen')
            + ($muendlich ? ['einwilligung' => 'ja', 'einw_quelle' => 'muendlich', 'dokumente' => 'mail'] : []));
        self::speichern($id, ['status' => 'wartet', 'stand' => 'mail', 'auftrag_zeit' => time(), 'fertig' => 0, 'grund' => '', 'fehlertext' => '', 'von' => mb_substr((string)$wer['name'], 0, 80),
            'geheim' => $passwort === 'sms' ? $k->verschluesseln($geheim, 'patientenpost') : '',
            'mail' => self::datenSetzen($f, ['danach' => null, 'danach_fehler' => '', 'mail_job' => $job, 'sms_job' => '', 'an' => $email, 'praxis' => self::praxis($k),
                'vorher' => $warten > 0 ? ['von' => (string)$f['von'], 'auftrag_zeit' => (int)$f['auftrag_zeit'], 'fertig' => (int)$f['fertig']] : null]), 'verlauf' => self::vermerk($f, (string)$wer['name'], $text)]);
    }

    /** Sekunden, die „Rückgängig“ nach dem Senden noch dasteht (0 = nicht mehr). */
    public static function rueckRest(\PraxisherzModul $k, ?array $f, ?int $jetzt = null): int {
        if (!$f || $f['weg'] !== 'mail' || $f['status'] !== 'wartet' || $f['stand'] !== 'mail' || self::vorher($f) === null) return 0;
        return method_exists($k, 'rueckRest') ? $k->rueckRest((int)$f['auftrag_zeit'], $jetzt) : 0;
    }

    /** Angaben des Entwurfs vor dem Senden; null = ohne Wartezeit verschickt. */
    private static function vorher(array $f): ?array {
        $d = json_decode((string)($f['mail'] ?? ''), true);
        return is_array($d) && is_array($d['vorher'] ?? null) ? $d['vorher'] : null;
    }

    /** Eben abgeschickte E-Mail zurücknehmen: Der Eintrag ist wieder ein Entwurf mit denselben Angaben. Eine dabei bestätigte mündliche Einwilligung gilt weiter. */
    public static function zuruecknehmen(\PraxisherzModul $k, int $id, array $wer): void {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Eintrag nicht gefunden.');
        $v = self::vorher($f);
        if ($f['weg'] !== 'mail' || $f['status'] !== 'wartet' || $f['stand'] !== 'mail' || $v === null || !method_exists($k, 'nachrichtZurueck') || !$k->nachrichtZurueck(self::daten($f)['mail_job'])) {
            throw new \InvalidArgumentException('Zu spät: Die E-Mail ist schon unterwegs.');
        }
        self::speichern($id, ['status' => 'entwurf', 'stand' => '', 'geheim' => '', 'grund' => '', 'fehlertext' => '', 'von' => (string)($v['von'] ?? ''), 'auftrag_zeit' => (int)($v['auftrag_zeit'] ?? 0), 'fertig' => (int)($v['fertig'] ?? 0),
            'mail' => self::datenSetzen($f, ['mail_job' => '', 'sms_job' => '', 'an' => '', 'vorher' => null]), 'verlauf' => self::vermerk($f, (string)$wer['name'], 'Zurückgenommen, nicht verschickt')]);
    }

    /**
     * Stand der E-Mails, die unterwegs sind: E-Mail verschickt ⇒ SMS mit dem Passwort ablegen (danach Passwort löschen); SMS verschickt ⇒ gesendet.
     * Liefert die Zahl der fertigen. Läuft im Dienst und beim Öffnen des Ausgangs.
     */
    public static function abgleichen(\PraxisherzModul $k, ?int $jetzt = null): int {
        // Dienst und Seite gleichzeitig: nur einer verschickt die SMS mit dem Passwort
        $sperre = @fopen(Speicher::$data . '/.postabgleich.lock', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return 0;
        try { return self::abgleichenGesperrt($k, $jetzt ?? time()); } finally { flock($sperre, LOCK_UN); fclose($sperre); }
    }

    private static function abgleichenGesperrt(\PraxisherzModul $k, int $jetzt): int {
        $fertig = self::wartende($k);
        foreach (Speicher::pdo()->query("SELECT * FROM faxe WHERE weg = 'mail' AND status = 'wartet'")->fetchAll() as $f) {
            $id = (int)$f['id'];
            $d = self::daten($f);
            // Nur, solange der Eintrag noch so dasteht wie gelesen: Wurde er inzwischen zurückgenommen („Rückgängig“ in einer anderen Anfrage), bleibt es dabei. Liefert 1 oder 0.
            $fehler = fn(string $text, string $grund): int => self::speichern($id, ['status' => 'fehler', 'grund' => $grund, 'fehlertext' => mb_substr($text, 0, 300), 'fertig' => $jetzt,
                'geheim' => '', 'stand' => '', 'verlauf' => self::vermerk($f, '', $text)], $f);
            if ($f['stand'] === 'mail') {
                $n = $k->nachricht($d['mail_job']);
                if ($n['stand'] === 'wartet') continue;
                if ($n['stand'] !== 'gesendet') { $fertig += $fehler('E-Mail nicht verschickt' . ($n['meldung'] !== '' ? ': ' . $n['meldung'] : '.'), 'MAIL'); continue; }
                if ($f['geheim'] === '') {   // Passwort = Geburtsdatum: fertig
                    self::speichern($id, ['status' => 'gesendet', 'stand' => '', 'fertig' => $jetzt, 'verlauf' => self::vermerk($f, '', 'E-Mail verschickt')]);
                    $fertig++;
                    continue;
                }
                try {
                    $pw = $k->entschluesseln((string)$f['geheim'], 'patientenpost');
                    $sms = $k->smsSenden($d['handy'], ($d['praxis'] !== '' ? $d['praxis'] : self::praxis($k)) . ': Ihr Passwort lautet ' . $pw);
                } catch (\Throwable $e) {
                    $fehler('E-Mail verschickt, aber die SMS mit dem Passwort nicht (' . mb_substr($e->getMessage(), 0, 160) . '). Bitte erneut senden; der Patient bekommt dann eine neue E-Mail mit neuem Passwort.', 'SMS');
                    $fertig++;
                    continue;
                }
                self::speichern($id, ['stand' => 'sms', 'geheim' => '', 'mail' => self::datenSetzen($f, ['sms_job' => $sms]), 'verlauf' => self::vermerk($f, '', 'E-Mail verschickt, Passwort per SMS unterwegs')]);
                continue;
            }
            if ($f['stand'] === 'sms') {
                $n = $k->nachricht($d['sms_job']);
                if ($n['stand'] === 'wartet') continue;
                if ($n['stand'] === 'gesendet') self::speichern($id, ['status' => 'gesendet', 'stand' => '', 'fertig' => $jetzt, 'verlauf' => self::vermerk($f, '', 'SMS mit dem Passwort verschickt')]);
                else $fehler('E-Mail verschickt, aber die SMS mit dem Passwort nicht' . ($n['meldung'] !== '' ? ' (' . $n['meldung'] . ')' : '') . '. Bitte erneut senden; der Patient bekommt dann eine neue E-Mail mit neuem Passwort.', 'SMS');
                $fertig++;
                continue;
            }
            $fehler('Unbekannter Stand.', 'VERLOREN');
        }
        return $fertig;
    }

    /** Gesendete oder fehlgeschlagene E-Mail noch einmal als Entwurf (neues Passwort beim Senden). */
    public static function nochmal(int $id, string $wer): void {
        $f = Faxen::eins($id) ?? throw new \InvalidArgumentException('Eintrag nicht gefunden.');
        if ($f['weg'] !== 'mail' || !in_array($f['status'], ['gesendet', 'fehler'], true) || !is_file(Faxen::pfad($f))) throw new \InvalidArgumentException('Diese E-Mail lässt sich nicht noch einmal senden.');
        self::speichern($id, ['status' => 'entwurf', 'stand' => '', 'geheim' => '', 'grund' => '', 'fehlertext' => '', 'verlauf' => self::vermerk($f, $wer, 'Zurück zu den Entwürfen (noch einmal senden)')]);
    }
}
