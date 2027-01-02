<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * „Termin geben“ am Anliegen (docs/MODUL-SCHNITTSTELLE.md, „Termin am Anliegen“). Die Zeit gehört dem Modul Kalender, er allein vergibt sie; ausgetauscht wird über den
 * Ordner kalender_telefon. Hin geht nur nach einem Klick eine verschlüsselte Übergabe mit einmaligem Code (120 Sekunden). Zurück kommt je Anliegen eine Standdatei
 * ohne Angaben zum Patienten; nur ihr glaubt dieses Modul, nie dem Browser. Gelesen wird sie bei jedem Blick auf die Liste, also auch, wenn der Browser zuging.
 */
final class Kalendertermin {
    public static string $austausch = '/var/spool/praxisherz/austausch/kalender_telefon';
    private const LEBT = ['gebucht', 'verlegt'];
    private const STAENDE = ['gebucht', 'verlegt', 'abgesagt', 'zurueck'];
    private const SMS = ['wartet', 'gesendet', 'fehler', 'keine'];
    private const TAGE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    private static function da(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** Adresse des Kalenders aus dem Menü der Person, '' = nicht installiert, gesperrt oder kein Zugang. */
    public static function pfad(\PraxisherzModul $k): string {
        foreach ((array)($k->menue()['ids'] ?? []) as $href => $id) if ($id === 'kalender') return (string)$href;
        return '';
    }

    public static function link(string $pfad, array $t): string { return $pfad . '?tag=' . date('Y-m-d', $t['beginn']) . '&id=' . $t['termin'] . '#t' . $t['termin']; }

    /** „Di 12.01., 10:30 Uhr“ (wie im Kalender) */
    public static function wann(int $beginn): string { return self::TAGE[(int)date('w', $beginn)] . date(' d.m., H:i', $beginn) . ' Uhr'; }

    // ---- Stand am Anliegen ------------------------------------------------------------------------------------------

    /** Feld „termin“ aus dem Stand des Anliegens, geprüft; null = keiner. */
    public static function ausStand(mixed $t): ?array {
        if (!is_array($t) || !is_int($t['termin'] ?? null) || !is_int($t['fassung'] ?? null) || !is_int($t['beginn'] ?? null) || !in_array($t['stand'] ?? '', self::STAENDE, true)) return null;
        return ['termin' => $t['termin'], 'fassung' => $t['fassung'], 'beginn' => $t['beginn'], 'stand' => $t['stand'], 'sms' => in_array($t['sms'] ?? '', self::SMS, true) ? $t['sms'] : 'keine', 'wer' => (string)($t['wer'] ?? ''),
            'zeit' => (int)($t['zeit'] ?? 0), 'fuer' => (string)($t['fuer'] ?? ''), 'getan' => is_array($t['getan'] ?? null) ? $t['getan'] : null,
            'still' => ($t['still'] ?? false) === true && !in_array($t['stand'], self::LEBT, true)]
            // im Telefonmenü selbst gebucht (Akut); ungesagt = der Anrufer hat die Zeit nicht mehr gehört. Nur dann im Stand, sonst bliebe kein alter Stand gleich
            + (($t['menue'] ?? false) === true ? ['menue' => true] + (($t['ungesagt'] ?? false) === true ? ['ungesagt' => true] : []) : []);
    }

    /** Der Termin, der gilt, sonst null (abgesagt, zurückgenommen, keiner). */
    public static function gilt(array $stand): ?array { return in_array($stand['termin']['stand'] ?? '', self::LEBT, true) ? $stand['termin'] : null; }

    /** So nennt der Kalender den Patienten in „wer“, wenn er selbst gewählt, verschoben oder abgesagt hat. */
    public const PATIENT = 'Patient';

    /** Hat der Patient von diesem Termin erfahren (SMS verschickt oder unterwegs, oder er hat ihn selbst gewählt)? */
    public static function weiss(array $t): bool { return in_array($t['stand'], self::LEBT, true) && (in_array($t['sms'], ['wartet', 'gesendet'], true) || ($t['wer'] === self::PATIENT && !($t['ungesagt'] ?? false))); }

    /** Steht ein Termin, von dem der Patient noch nichts weiß, oder am Telefon gebucht und noch ohne Namen? Dann verschwindet das Anliegen nicht von selbst. */
    public static function unbekannt(array $stand): bool { return ($t = self::gilt($stand)) !== null && $t['beginn'] > time() && (!self::weiss($t) || (($t['menue'] ?? false) === true && !Akut::zugeordnet($stand))); }

    /** Der Termin gehört zu einem anderen Patienten, als inzwischen am Anliegen steht: wessen („Max Muster, geb. 01.02.1960“), sonst ''. */
    public static function andere(\PraxisherzModul $k, array $t, ?array $patient): string {
        try { $f = json_decode($k->entschluesseln($t['fuer'], 'kalendertermin'), true); } catch (\Throwable) { return ''; }
        if (!is_array($f) || !is_string($f['marke'] ?? null) || ($patient !== null && $f['marke'] === self::werMarke($patient))) return '';
        return (string)($f['wer'] ?? '');
    }

    private static function werMarke(array $p): string {
        $nr = ltrim((string)($p['nummer'] ?? ''), '0');
        return substr(hash('sha256', $nr !== '' ? 'nr|' . $nr : 'name|' . mb_strtolower(($p['vorname'] ?? '') . '|' . ($p['nachname'] ?? '')) . '|' . ($p['geburt'] ?? '')), 0, 32);
    }

    // ---- Kasten „Termin geben“ --------------------------------------------------------------------------------------

    /**
     * Was der Klick auf eine Zeit mit der SMS macht. Die Regeln setzt der Kalender noch einmal selbst durch; hier stehen sie, damit vor dem Klick dasteht, was geschieht.
     * weg: sms = geht hinaus, stimmt = erst mit „Nummer stimmt“, mail = danach per E-Mail, keine = der Patient muss angerufen werden (grund).
     * @return array{weg:string, an:string, grund:string}
     */
    private static function weg(array $v, array $p): array {
        if (($v['daten']['quelle'] ?? '') === 'email') return ['weg' => 'mail', 'an' => '', 'grund' => ''];
        $w = static fn(string $f): string => is_scalar($v['daten'][$f] ?? null) ? Vorgaenge::handynummer(trim((string)$v['daten'][$f])) : '';
        $an = $w('telefon') ?: $w('id');
        $keine = static fn(string $grund): array => ['weg' => 'keine', 'an' => $an, 'grund' => $grund];
        if ($an === '') return $keine('Am Anliegen steht keine Handynummer.');
        if (Sofort::smsNein($p)) return $keine('Der Patient möchte keine SMS.');
        if (Sofort::hinweis($v, $p, $an)['frage'] !== '') return $keine('Die Nummer gehört nicht nur dem Patienten.');
        if (Verzeichnis::seine($p, $an)) return ['weg' => 'sms', 'an' => $an, 'grund' => ''];
        $x = Sofort::kontakt($v, $p, $an);
        if ($x['stimmt'] !== '') return ['weg' => 'stimmt', 'an' => $an, 'grund' => ''];
        return $keine($x['bisher'] !== '' ? 'Beim Patienten steht eine andere Handynummer.' : 'Die Nummer ist beim Patienten nicht hinterlegt.');
    }

    /** Was beim Klick gezeigt wurde: Patient und Weg der SMS. Hat sich etwas geändert, wird nichts vergeben. */
    private static function marke(array $p, array $weg): string { return substr(hash('sha256', self::werMarke($p) . '|' . implode('|', $weg)), 0, 32); }

    /**
     * Alles, was der Kasten braucht, bevor der Browser den Kalender fragt; null = kein Kasten (kein Kalender, nicht offen, Frage beim Arzt, Spam, es gilt schon ein Termin).
     * patient null = noch nicht sicher zugeordnet. @return ?array{patient:?array, marke:string, weg:string, an:string, grund:string}
     */
    public static function kasten(\PraxisherzModul $k, array $v): ?array {
        if (isset($v['fehler']) || ($v['ort'] ?? '') !== 'offen' || Vorgaenge::systemfehler($v) || $v['stand']['status'] === 'ruecksprache' || Vorgaenge::istSpam((string)$v['id'], $v['stand'])
            || self::gilt($v['stand']) !== null || Akut::ohneNamen($v) || self::pfad($k) === '' || !self::da()) return null;
        $p = Sofort::patient($k, $v);
        if ($p === null && ($v['daten']['quelle'] ?? '') === 'kim') return null;      // vom Kollegen: erst wenn jemand den Patienten zugeordnet hat
        if ($p === null || trim((string)($p['nachname'] ?? '')) === '' || (ltrim((string)($p['nummer'] ?? ''), '0') === '' && (string)($p['geburt'] ?? '') === '')) return ['patient' => null, 'marke' => '', 'weg' => '', 'an' => '', 'grund' => ''];
        $weg = self::weg($v, $p);
        return ['patient' => ['nummer' => ltrim((string)($p['nummer'] ?? ''), '0'), 'vorname' => (string)($p['vorname'] ?? ''), 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)($p['geburt'] ?? '')], 'marke' => self::marke($p, $weg)] + $weg;
    }

    // ---- Übergabe an den Kalender -----------------------------------------------------------------------------------

    /** Kurzer Grund für den Terminplan: was der Patient gesagt oder geschrieben hat, ist es lang, die Zusammenfassung. */
    private static function anlass(array $v): string {
        $t = Vorgaenge::freierText($v);
        $ki = Akte::kiKommentar($v, 'ki');
        if (($t === '' || mb_strlen($t) > 200) && $ki !== null) $t = Ki::ohneMarkdown((string)$ki['text']);
        // Fertige Angaben der Homepage: Mit dem Termin ist das Anliegen erledigt, Überweisung und Rezept dürfen dabei nicht untergehen
        if (($v['daten']['quelle'] ?? '') === 'homepage') foreach (['medikamente' => 'Rezept', 'fachrichtung' => 'Überweisung'] as $f => $was) {
            $w = array_column([$v['daten'], ...array_filter((array)($v['daten']['anliegen_liste'] ?? []), 'is_array')], $f);
            if ($w = array_filter($w, static fn($x): bool => is_string($x) && !in_array(trim($x), ['', 'unbekannt'], true))) $t = $was . ': ' . str_replace("\n", ', ', implode(', ', array_map('trim', $w))) . ($t !== '' ? '. ' . $t : '');
        }
        $t = trim((string)preg_replace('/\s+/u', ' ', $t));
        return mb_strlen($t) > 200 ? mb_substr($t, 0, 198) . ' …' : $t;
    }

    /** Wünscht der Patient eine Krankschreibung? Tage stehen nie dabei; der Kalender schreibt „bitte erfragen“. */
    private static function au(array $v): bool {
        if (Akut::marke($v['daten'] ?? null)['krank'] ?? false) return true;                                  // im Telefonmenü mit der Taste gesagt
        $t = Vorgaenge::freierText($v) . ' ' . (string)(Akte::kiKommentar($v, 'ki')['text'] ?? '');
        return preg_match('/\bAU\b/u', $t) === 1 || preg_match('/\b(krankschreib|krank schreiben|krankgeschrieben|krankmeldung|arbeitsunfähig)/iu', $t) === 1;
    }

    /**
     * Ein Klick auf eine Zeit oder „Andere Zeit“: Angaben verschlüsselt für den Kalender ablegen. Dateiname und Schlüssel stecken nur im Code (Kalender: Anliegen::lesen).
     * $marke = was am Kasten stand. @return array{code:string, kennung:string}
     */
    public static function uebergabe(\PraxisherzModul $k, string $id, string $marke): array {
        self::einsammeln($k);
        $v = Vorgaenge::eins($k, $id);
        if ($v === null || isset($v['fehler'])) throw new \InvalidArgumentException('Das Anliegen gibt es nicht mehr. Es wurde nichts vergeben.');
        if ($v['ort'] !== 'offen') {
            $wer = (string)($v['stand']['erledigt']['name'] ?? '');
            throw new \InvalidArgumentException(($v['ort'] === 'papierkorb' ? 'Das Anliegen liegt inzwischen im Papierkorb.' : ($wer !== '' ? $wer . ' hat das Anliegen inzwischen erledigt.' : 'Das Anliegen ist inzwischen erledigt.')) . ' Es wurde nichts vergeben.');
        }
        if (($t = self::gilt($v['stand'])) !== null) throw new \InvalidArgumentException(($t['wer'] !== '' ? $t['wer'] . ' hat' : 'Es ist') . ' gerade ' . self::wann($t['beginn']) . ' vergeben.');
        if ($v['stand']['status'] === 'ruecksprache') throw new \InvalidArgumentException('Das Anliegen liegt inzwischen beim Arzt. Es wurde nichts vergeben.');
        $x = self::kasten($k, $v) ?? throw new \InvalidArgumentException('Hier lässt sich gerade kein Termin vergeben.');
        if ($x['patient'] === null) throw new \InvalidArgumentException('Erst den Patienten wählen.');
        if (!hash_equals($x['marke'], $marke)) throw new \InvalidArgumentException('Am Anliegen hat sich gerade etwas geändert, es wurde nichts vergeben. Bitte noch einmal ansehen.');
        $p = (array)Sofort::patient($k, $v);
        $w = static fn(string $f): ?string => is_scalar($v['daten'][$f] ?? null) ? Anrufe::nummerNormal(trim((string)$v['daten'][$f])) : null;
        $code = bin2hex(random_bytes(16));
        $kennung = bin2hex(random_bytes(16));
        $geb = (string)($p['geburt'] ?? '');
        $fuer = $k->verschluesseln((string)json_encode(['marke' => self::werMarke($p), 'wer' => trim(($p['vorname'] ?? '') . ' ' . $p['nachname']) . ($geb !== '' ? ', geb. ' . implode('.', array_reverse(explode('-', $geb))) : '')], JSON_UNESCAPED_UNICODE), 'kalendertermin');
        $klar = (string)json_encode(['zeit' => time(), 'login' => $k->benutzer(), 'vorgang' => $id, 'kennung' => $kennung, 'fuer' => $fuer, 'patient' => $x['patient'], 'handy' => $x['an'], 'rueckruf' => $w('telefon') ?? $w('id') ?? '', 'weg' => $x['weg'] === 'stimmt' ? 'sms' : $x['weg'], 'stimmt' => $x['weg'] === 'stimmt',
            'anlass' => self::anlass($v), 'rezept' => in_array('rezeptbestellung', Ansicht::erkannteArten($v), true), 'au' => self::au($v)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $roh = (string)hex2bin($code);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $kiste = sodium_crypto_secretbox($klar, $nonce, sodium_crypto_generichash('praxisherz-termin-v1|schluessel', $roh, SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $o = self::$austausch . '/uebergabe';
        if (!is_dir($o)) { @mkdir($o, 0770); @chmod($o, 0770); }
        try { Anlage::atomar($o . '/' . bin2hex(sodium_crypto_generichash('praxisherz-termin-v1|datei', $roh, 16)) . '.json', (string)json_encode(['v' => 1, 'daten' => base64_encode($nonce . $kiste)]), 0660); }
        catch (\Throwable $e) { error_log('telefon: Übergabe an den Kalender: ' . get_class($e)); throw new \InvalidArgumentException('Die Angaben ließen sich nicht an den Kalender geben. Es wurde nichts vergeben.'); }
        return ['code' => $code, 'kennung' => $kennung];
    }

    // ---- Standdateien des Kalenders ---------------------------------------------------------------------------------

    /** Eine Standdatei lesen und prüfen; null = unbrauchbar. */
    private static function lesen(string $f): ?array {
        if (is_link($f) || (int)@filesize($f) > 20000) return null;
        $d = json_decode((string)@file_get_contents($f), true);
        $id = basename($f, '.json');
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || ($d['vorgang'] ?? '') !== $id || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $id)) return null;
        $t = self::ausStand(array_diff_key($d, ['getan' => 1, 'ungesagt' => 1]));
        return $t === null ? null : ['vorgang' => $id, 'wer' => mb_substr($t['wer'], 0, 120), 'zeit' => min($t['zeit'], time())] + $t;
    }

    /**
     * Neue Stände übernehmen. Gelesen wird nur, was sich seit dem letzten Mal geändert hat; zweimal Gelesenes ändert nichts (es zählt die Fassung). Die Dateien gehören
     * dem Kalender und bleiben liegen. @return int Zahl der Änderungen
     */
    public static function einsammeln(?\PraxisherzModul $k = null): int {
        return self::neue('termine', 'kalendertermine.json', static function (string $f) use (&$k): bool {
            $x = self::lesen($f);
            if ($x === null) return false;
            // Am Telefon gebucht: Der Anruf läuft noch, das Anliegen kommt erst. Bis dahin (höchstens, bis der Termin vorbei ist) nicht als gelesen merken
            if (($x['menue'] ?? false) === true && $x['beginn'] > time() && Vorgaenge::ort($x['vorgang']) === null) throw new Spaeter();
            return Vorgaenge::terminAngekommen($k ??= tf_modul(), $x);
        });
    }

    /** Geänderte Standdateien eines Unterordners der Reihe nach $tun geben (auch für Kalenderlink); $merken = Datei mit dem, was schon gelesen ist. */
    public static function neue(string $ordner, string $merken, \Closure $tun): int {
        if (!self::da()) return 0;
        clearstatcache();
        $jetzt = time();
        $da = [];
        foreach (@glob(self::$austausch . '/' . $ordner . '/*.json') ?: [] as $f) $da[basename($f, '.json')] = (int)@fileinode($f) . ':' . (int)@filemtime($f);
        $merk = Anlage::$data . '/' . $merken;
        $alt = json_decode((string)@file_get_contents($merk), true);
        $alt = is_array($alt) ? $alt : [];
        $neu = array_diff_assoc($da, $alt);
        if (!$neu && count($alt) === count($da)) return 0;
        $n = 0;
        foreach ($neu as $id => $marke) {
            try { if ($tun(self::$austausch . '/' . $ordner . '/' . $id . '.json')) $n++; }
            catch (Spaeter) { unset($da[$id]); }
            catch (\Throwable $e) { error_log('telefon: Stand des Kalenders zum Anliegen: ' . get_class($e)); unset($da[$id]); }      // beim nächsten Blick noch einmal
        }
        // Eben Geschriebenes beim nächsten Mal noch einmal lesen: In derselben Sekunde könnte die Datei ersetzt worden sein, ohne dass man es ihr ansieht
        foreach ($da as $id => $marke) if ((int)substr(strrchr($marke, ':'), 1) >= $jetzt - 1) unset($da[$id]);
        try { Anlage::atomar($merk, (string)json_encode($da), 0600); } catch (\Throwable) {}
        return $n;
    }

    /** Fest eingetragene Zeit für „Per E-Mail mitteilen“: nur, solange der gezeigte Stand noch gilt. @return array{0:string,1:string} Tag, Uhrzeit */
    public static function fuerMail(\PraxisherzModul $k, string $id, mixed $fassung): array {
        self::einsammeln($k);
        $t = self::gilt(Vorgaenge::stand($id));
        if ($t === null || (string)$t['fassung'] !== (is_string($fassung) ? $fassung : '')) throw new \InvalidArgumentException('Der Termin hat sich gerade geändert, es wurde nichts verschickt. Bitte noch einmal ansehen.');
        return [date('Y-m-d', $t['beginn']), date('H:i', $t['beginn'])];
    }
}

/** Das Anliegen zu einer Standdatei gibt es noch nicht: beim nächsten Blick noch einmal, ohne Eintrag im Protokoll. */
final class Spaeter extends \RuntimeException {}
