<?php
declare(strict_types=1);

namespace PraxisherzDokumente;

/**
 * E-Mails von Patienten als Anliegen an das Modul Telefon geben (Auftrag des Nutzers 19./20.12.2026, Entwurf A): Ein E-Mail-Postfach mit dem
 * Haken „als Anliegen“ legt Nachrichten nicht in den Posteingang, sondern verschlüsselt (öffentlicher Schlüssel des Telefons, Format 2 wie
 * die Online-Anfragen der Homepage) nach dokumente_telefon/anfragen/. Nur reiner Text; Anhänge (PDF, Bilder – als PDF) bleiben hier in
 * <daten>/anliegen/<kennung>/ liegen, bis im Telefon „In den Posteingang“ gewählt wird (Datei uebernehmen/<kennung>.json mit dem dort
 * zugeordneten Patienten). Format in docs/MODUL-SCHNITTSTELLE.md „E-Mail-Anliegen“. Nie Inhalte ins Protokoll.
 */
final class Anliegen {
    public const TEXT_MAX = 6000;
    private const KENNUNG = '/^[0-9]{8}_[0-9]{6}_mails?-[0-9a-f]{12}$/D';   // „mails“ = als Spam bewertet (das Telefon legt sie in den Bereich Spam)

    private static function ax(): string { return Faxen::$austausch; }

    /** Öffentlicher Schlüssel des Moduls Telefon (stellt es im Austauschordner bereit), null = kein Telefon oder noch nicht bereit. */
    private static function schluessel(): ?\OpenSSLAsymmetricKey {
        $pem = @is_file(self::ax() . '/telefon-schluessel.pem') ? (string)@file_get_contents(self::ax() . '/telefon-schluessel.pem') : '';
        if (!str_contains($pem, 'BEGIN PUBLIC KEY')) return null;
        $k = openssl_pkey_get_public($pem);
        return $k === false ? null : $k;
    }

    public static function moeglich(): bool { return self::schluessel() !== null; }

    private static function ordner(string $kennung = ''): string {
        return Speicher::ordner('anliegen') . ($kennung !== '' ? '/' . $kennung : '');
    }

    private static function zeile(mixed $v, int $max): string {
        return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_scalar($v) ? (string)$v : '')), 0, $max);
    }

    /**
     * Eine abgerufene Nachricht übergeben. $n = Ergebnis des Abrufprogramms (von, name, betreff, text, dateien, gesperrt, echt, spam, antwort_id),
     * $quelle = Ordner mit den Dateien des Abrufs. false = nicht übergeben (dann bleibt die Nachricht im Postfach und kommt beim nächsten Abruf wieder).
     */
    public static function uebergeben(array $n, string $quelle, int $zeit, ?array &$info = null): bool {
        $pub = self::schluessel();
        if (!$pub) return false;
        // Stufe 2: Anhänge auf Viren prüfen (nur mit ClamAV auf dem Server) – Befallenes wird gelöscht und nur mit Namen genannt
        $viren = []; $ungeprueft = [];
        if (Virenscan::bereit()) {
            $bleibt = [];
            $pfad = static fn(mixed $d): string => is_array($d) && preg_match('/^[0-9a-f]{16}\.(pdf|jpg|png)$/D', (string)($d['datei'] ?? '')) ? $quelle . '/' . $d['datei'] : '';
            $liste = array_slice((array)($n['dateien'] ?? []), 0, 10);
            $urteile = Virenscan::alle(array_map($pfad, $liste));
            if (in_array('spaeter', $urteile, true)) return false;           // Prüfung gelingt gerade nicht: beim nächsten Abruf noch einmal
            foreach ($liste as $d) {
                $datei = $pfad($d);
                $urteil = $urteile[$datei] ?? '';
                if ($urteil === 'ungeprueft') $ungeprueft[(string)$d['datei']] = true;
                if ($urteil === 'virus') {
                    @unlink($datei);
                    $viren[] = self::zeile($d['name'] ?? '', 80) ?: 'Anhang';
                    continue;
                }
                $bleibt[] = $d;
            }
            $n['dateien'] = $bleibt;
        }
        // Gelerntes aus früheren Entscheidungen im Telefon geht in die Bewertung ein; ein Virus macht die Nachricht immer zu Spam.
        $merkmale = Spamfilter::merkmale($n);
        $n = Spamfilter::anwenden($n, $merkmale);
        if ($viren) $n['spam'] = ['punkte' => (int)$n['spam']['punkte'] + 6, 'spam' => true, 'gruende' => array_slice(['Virus im Anhang', ...$n['spam']['gruende']], 0, 6)];
        $kennung = date('Ymd_His', $zeit) . ((($n['spam']['spam'] ?? false) === true) ? '_mails-' : '_mail-') . bin2hex(random_bytes(6));
        $anhaenge = [];
        $ziel = self::ordner($kennung);
        foreach (array_slice((array)($n['dateien'] ?? []), 0, 10) as $d) {
            $datei = is_array($d) && preg_match('/^[0-9a-f]{16}\.(pdf|jpg|png)$/D', (string)($d['datei'] ?? '')) ? $quelle . '/' . $d['datei'] : '';
            if ($datei === '' || !is_file($datei) || is_link($datei)) continue;
            try {
                $pdf = Verarbeitung::alsPdf((string)file_get_contents($datei, false, null, 0, Dokumente::MAX_PDF + 1));
            } catch (\InvalidArgumentException) {
                continue;                                  // nicht lesbar oder zu groß: steht dann nicht in der Liste
            } finally {
                @unlink($datei);
            }
            if (!is_dir($ziel)) mkdir($ziel, 0700, true);
            $nr = count($anhaenge) + 1;
            $neu = str_ends_with($datei, '.pdf') ? Verarbeitung::sauber($pdf) : ['pdf' => $pdf, 'rechnung' => false];      // Bilder schreibt Praxisherz ohnehin selbst als PDF
            if ($neu !== null && $neu['rechnung']) { file_put_contents("$ziel/$nr.original", $pdf); chmod("$ziel/$nr.original", 0600); }
            $pdf = $neu['pdf'] ?? $pdf;
            file_put_contents("$ziel/$nr.pdf", $pdf);
            chmod("$ziel/$nr.pdf", 0600);
            $anhaenge[] = ['nr' => $nr, 'name' => self::zeile($d['name'] ?? '', 120) ?: "Anhang $nr", 'groesse' => strlen($pdf), 'seiten' => Verarbeitung::seitenZahl("$ziel/$nr.pdf"),
                'sauber' => $neu !== null, 'rechnung' => (bool)($neu['rechnung'] ?? false)]
                + (isset($ungeprueft[basename($datei)]) ? ['ungeprueft' => true] : []);
        }
        $von = strtolower(self::zeile($n['von'] ?? '', 120));
        $anzeige = self::zeile($n['name'] ?? '', 80);
        [$vor, $nach] = ['', ''];
        // Name aus dem Absender, wenn er wie ein Name aussieht („Mustermann, Max“ oder „Max Mustermann“) – nur als Vorschlag
        if ($anzeige !== '' && !str_contains($anzeige, '@') && preg_match('/^[\p{L} .,\'-]{3,80}$/u', $anzeige)) {
            if (str_contains($anzeige, ',')) [$nach, $vor] = array_map('trim', explode(',', $anzeige, 2));
            else { $teile = preg_split('/\s+/u', $anzeige) ?: []; $nach = (string)array_pop($teile); $vor = implode(' ', $teile); }
        }
        $spam = is_array($n['spam'] ?? null) ? $n['spam'] : [];
        $text = mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', '', (string)(is_string($n['text'] ?? null) ? $n['text'] : ''))), 0, self::TEXT_MAX);
        $p = ['quelle' => 'email', 'email' => filter_var($von, FILTER_VALIDATE_EMAIL) ? $von : '', 'vorname' => $vor, 'nachname' => $nach, 'betreff' => self::zeile($n['betreff'] ?? '', 150),
            'anliegen' => $text !== '' ? $text : '(Nachricht ohne Text)', 'anhaenge' => $anhaenge,
            'gesperrt' => array_values(array_map(fn($g) => self::zeile($g, 80), array_slice(array_filter((array)($n['gesperrt'] ?? []), 'is_string'), 0, 10))),
            'viren' => array_slice($viren, 0, 10),
            'echt' => in_array($n['echt'] ?? '', ['ja', 'nein'], true) ? $n['echt'] : '',
            'spam' => ['punkte' => max(0, min(99, (int)($spam['punkte'] ?? 0))), 'spam' => ($spam['spam'] ?? false) === true,
                'gruende' => array_values(array_map(fn($g) => self::zeile($g, 60), array_slice(array_filter((array)($spam['gruende'] ?? []), 'is_string'), 0, 6)))],
            // Adressen, an die der Patient geschrieben hat: das Telefon antwortet von derselben Adresse, wenn sie in der Basis eingerichtet ist
            'an' => array_values(array_slice(array_filter(array_map(fn($a) => is_string($a) ? strtolower(trim($a)) : '', (array)($n['an'] ?? [])), fn($a) => (bool)filter_var($a, FILTER_VALIDATE_EMAIL)), 0, 10)),
            // bezug: Marke der eigenen E-Mail, auf die der Patient antwortet (das Telefon verweist dann auf das frühere Anliegen)
            'bezug' => preg_match('/^[0-9a-f]{16}$/D', (string)($n['bezug'] ?? '')) ? (string)$n['bezug'] : '',
            'antwort_id' => self::zeile($n['antwort_id'] ?? '', 200), 'mail_kennung' => $kennung, '_kienzlefon' => ['erstellt_am' => date('c', $zeit)]];
        if ($anhaenge) file_put_contents("$ziel/index.json", (string)json_encode(['zeit' => $zeit, 'von' => $p['email'], 'betreff' => $p['betreff'], 'anhaenge' => $anhaenge], JSON_UNESCAPED_UNICODE));
        if (!self::ablegen($pub, $kennung, $p, $zeit)) return self::verwerfen($kennung);
        // Für das E-Mail-Archiv (Mailarchiv::aufnehmen): Kennung des Anliegens, Bewertung, umgewandelte Anhänge samt Ordner
        $info = ['kennung' => $kennung, 'spam' => ($spam['spam'] ?? false) === true, 'anhaenge' => $anhaenge, 'ordner' => $ziel, 'von' => $p['email'], 'name' => $anzeige, 'betreff' => $p['betreff'], 'text' => $text, 'an' => $p['an'], 'antwort_id' => $p['antwort_id']];
        Spamfilter::merken($kennung, $merkmale);     // nur Prüfwerte – damit aus der Entscheidung im Telefon gelernt werden kann
        return true;
    }

    /**
     * Eine Antwort aus dem Telefon oder eine Erinnerung aus dem Recall der Basis kam als unzustellbar zurück: zustellfehler/<marke>.json {marke, code, zeit} – nur die Marke der E-Mail und
     * der Statuscode des Mailservers, keine Adresse, kein Text. false = Telefon gerade nicht erreichbar (die Meldung kommt beim nächsten Abruf wieder).
     */
    public static function zustellfehler(array $f, int $zeit): bool {
        $marke = (string)($f['marke'] ?? '');
        if (!preg_match('/^[0-9a-f]{16}$/D', $marke)) return true;      // nichts zuzuordnen: als erledigt merken
        $recall = Erinnern::mailZurueck(\dk_modul(), $marke, $zeit);      // Erinnerungen der Basis tragen dieselbe Art Marke; wem sie gehört, weiß nur der Absender
        if (!self::moeglich()) return $recall;
        $ordner = self::ax() . '/zustellfehler';
        if (!@is_dir($ordner)) { if (!@mkdir($ordner, 0770) && !@is_dir($ordner)) return false; @chmod($ordner, 0770); }
        $code = preg_match('/^5\.\d{1,3}\.\d{1,3}$/D', (string)($f['code'] ?? '')) ? (string)$f['code'] : '';
        $tmp = $ordner . '/.' . $marke . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, (string)json_encode(['marke' => $marke, 'code' => $code, 'zeit' => $zeit > 0 && $zeit <= time() + 300 ? $zeit : time()])) === false) return false;
        @chmod($tmp, 0660);
        return @rename($tmp, "$ordner/$marke.json");
    }

    /** Anliegen verschlüsselt für das Telefon hinlegen: wie die Online-Anfragen (RSA-OAEP + AES-256-GCM, AAD „praxisherz-vorgang-v2“). */
    private static function ablegen(\OpenSSLAsymmetricKey $pub, string $kennung, array $p, int $zeit, string $typ = 'email'): bool {
        $sk = random_bytes(32); $iv = random_bytes(12); $tag = '';
        $ct = openssl_encrypt((string)json_encode(['typ' => $typ, 'received_at' => date('c', $zeit), 'payload' => $p], JSON_UNESCAPED_UNICODE), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
        if ($ct === false || !openssl_public_encrypt($sk, $ek, $pub, OPENSSL_PKCS1_OAEP_PADDING)) return false;
        $inhalt = (string)json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)]);
        return self::hinlegen('anfragen', $kennung . '.json.enc', $inhalt);
    }

    /** Dasselbe für andere Quellen (KimAustausch). false = das Telefon ist gerade nicht erreichbar. */
    public static function anfrage(string $typ, string $kennung, array $p, int $zeit): bool {
        $pub = self::schluessel();
        return $pub !== null && self::ablegen($pub, $kennung, $p, $zeit, $typ);
    }

    /** Datei in einen Unterordner des Austauschs mit dem Telefon legen: erst fertig geschrieben sichtbar und sicher auf der Platte, denn danach wird die Nachricht im Postfach gelöscht. */
    public static function hinlegen(string $unter, string $name, string $inhalt): bool {
        $ordner = self::ax() . '/' . $unter;
        if (!@is_dir($ordner)) { if (!@mkdir($ordner, 0770) && !@is_dir($ordner)) return false; @chmod($ordner, 0770); }
        $tmp = $ordner . '/.' . $name . '.' . bin2hex(random_bytes(4));
        $f = @fopen($tmp, 'wb');
        $ok = $f && @fwrite($f, $inhalt) === strlen($inhalt) && fflush($f) && fsync($f);
        if ($f) fclose($f);
        if (!$ok) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        return @rename($tmp, "$ordner/$name");
    }

    /**
     * Ordner „wieder“ im Austausch: Es gibt ihn, wenn diese Fassung ganze Anliegen aus dem Telefon annimmt (mail-stand „abgegeben“). Das Telefon legt die Datei
     * „bereit“ hinein, wenn es seinerseits welche zurücknimmt. So bietet keine Seite einen Knopf an, den die andere noch nicht versteht.
     */
    public static function wiederAnbieten(): void {
        $o = self::ax() . '/wieder';
        if (@is_dir(self::ax()) && !@is_dir($o) && @mkdir($o, 0770)) @chmod($o, 0770);
    }
    public static function wiederMoeglich(): bool { return @is_file(self::ax() . '/wieder/bereit') && self::moeglich(); }

    /** Das Telefon gab ein Anliegen ab, das es hier nicht gibt: Es soll dort wieder aufgehen, mit einem Satz dazu. */
    public static function zurueckGeben(string $kennung): bool {
        return self::hinlegen('wieder', $kennung . '.json', (string)json_encode(['kennung' => $kennung, 'grund' => 'fehlt']));
    }

    /**
     * Eine E-Mail aus dem Archiv (noch einmal) als Anliegen ins Telefon geben: die Anfrage für den Fall, dass das Telefon sie nicht mehr hat, und
     * wieder/<Kennung>.json, damit es ein erledigtes oder gelöschtes Anliegen wieder öffnet. $dateien: [Nummer => PDF]. Liefert die Kennung.
     */
    public static function wieder(string $kennung, array $p, array $dateien, int $zeit): string {
        $pub = self::schluessel();
        if (!$pub || !self::wiederMoeglich()) throw new \InvalidArgumentException('Das Telefon nimmt gerade keine Anliegen an.');
        if (!preg_match(self::KENNUNG, $kennung)) $kennung = date('Ymd_His', $zeit) . '_mail-' . bin2hex(random_bytes(6));
        if ($dateien && !is_file(self::ordner($kennung) . '/index.json')) {
            if (!is_dir(self::ordner($kennung))) mkdir(self::ordner($kennung), 0700, true);
            foreach ($dateien as $nr => $pfad) Speicher::verweisen($pfad, self::ordner($kennung) . "/$nr.pdf");
            file_put_contents(self::ordner($kennung) . '/index.json', (string)json_encode(['zeit' => $zeit, 'von' => $p['email'], 'betreff' => $p['betreff'], 'anhaenge' => $p['anhaenge']], JSON_UNESCAPED_UNICODE));
        }
        if (!self::ablegen($pub, $kennung, ['mail_kennung' => $kennung, '_kienzlefon' => ['erstellt_am' => date('c', $zeit)]] + $p, $zeit) || !self::hinlegen('wieder', $kennung . '.json', (string)json_encode(['kennung' => $kennung])))
            throw new \RuntimeException('Der Austauschordner mit dem Telefon ist nicht beschreibbar.');
        return $kennung;
    }

    private static function verwerfen(string $kennung): bool {
        foreach (glob(self::ordner($kennung) . '/*') ?: [] as $f) @unlink($f);
        @rmdir(self::ordner($kennung));
        return false;
    }

    /**
     * Wünsche des Telefons „In den Posteingang“ übernehmen: uebernehmen/<kennung>.json {kennung, nr: [1, 2] (leer = alle), patient: {nachname,
     * vorname, geburtsdatum (JJJJ-MM-TT), nummer}, wer}. Die Dokumente kommen mit diesem Patienten in den Posteingang. Liefert die Zahl.
     */
    public static function uebernahmen(): int {
        $n = 0;
        foreach (glob(self::ax() . '/uebernehmen/*.json') ?: [] as $f) {
            $w = is_link($f) || (int)@filesize($f) > 8192 ? null : json_decode((string)@file_get_contents($f), true);
            @unlink($f);
            $kennung = is_array($w) ? (string)($w['kennung'] ?? '') : '';
            if (!preg_match(self::KENNUNG, $kennung) || !is_file(self::ordner($kennung) . '/index.json')) continue;
            $index = json_decode((string)file_get_contents(self::ordner($kennung) . '/index.json'), true);
            $nur = array_map('intval', array_filter((array)($w['nr'] ?? []), 'is_numeric'));
            $pt = is_array($w['patient'] ?? null) ? $w['patient'] : [];
            foreach ((array)($index['anhaenge'] ?? []) as $a) {
                $nr = (int)($a['nr'] ?? 0);
                $datei = self::ordner($kennung) . "/$nr.pdf";
                if ($nr < 1 || ($nur && !in_array($nr, $nur, true)) || !is_file($datei)) continue;
                try {
                    $pdf = (string)file_get_contents($datei);
                    if (!array_key_exists('sauber', $a)) $pdf = Verarbeitung::sauber($pdf)['pdf'] ?? $pdf;      // vor der Bereinigung angekommen
                    $dok = Dokumente::anlegen('email', $pdf, (string)($index['von'] ?? '') ?: 'unbekanntem Absender', (int)($index['zeit'] ?? time()));
                } catch (\InvalidArgumentException) {
                    continue;
                }
                // $dok === 0: genau dieses Dokument liegt schon im Posteingang – dann ist nichts mehr zu tun
                if ($dok > 0) {
                    $nach = self::zeile($pt['nachname'] ?? '', 80);
                    if ($nach !== '') {
                        $geb = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($pt['geburtsdatum'] ?? '')) ? (string)$pt['geburtsdatum'] : '';
                        $nummer = preg_match('/^\d{1,12}$/D', (string)($pt['nummer'] ?? '')) ? (string)$pt['nummer'] : '';
                        Dokumente::setzen($dok, ['p_nachname' => $nach, 'p_vorname' => self::zeile($pt['vorname'] ?? '', 80), 'p_geb' => $geb, 'p_nummer' => $nummer, 'p_stand' => $nummer !== '' ? 'telefonbuch' : 'hand']);
                    }
                    if (($a['ungeprueft'] ?? false) === true) Dokumente::vermerken($dok, '', 'Nicht auf Viren geprüft: Der Virenschutz des Servers antwortete nicht. Bitte nur öffnen, wenn Sie den Absender kennen');
                    Dokumente::vermerken($dok, self::zeile($w['wer'] ?? '', 80), 'Aus einem E-Mail-Anliegen übernommen' . ((string)($index['betreff'] ?? '') !== '' ? ' (Betreff „' . self::zeile($index['betreff'], 150) . '“)' : '')
                        . ', Anhang „' . self::zeile($a['name'] ?? '', 120) . '“');
                    $n++;
                }
                @unlink($datei);
            }
            if (!glob(self::ordner($kennung) . '/*.pdf')) self::verwerfen($kennung);
        }
        return $n;
    }

    /** Wartende Anhänge für den Platzbedarf in den Übersichten: [Zeit, Bytes] je Anliegen. */
    public static function posten(): iterable {
        foreach (glob(self::ordner() . '/*', GLOB_ONLYDIR) ?: [] as $d) if (preg_match(self::KENNUNG, basename($d))) yield [(int)@filemtime($d), array_sum(array_map(static fn(string $f): int => (int)@filesize($f), glob($d . '/*') ?: []))];
    }

    /** Anhänge, die niemand übernommen hat, nach der Löschfrist der Basis löschen (null = nie). */
    public static function aufraeumen(?int $jetzt = null): int {
        if (($grenze = dk_modul()->fristen()->grenze('mailanhaenge', null, $jetzt)) === null) return 0;
        $n = 0;
        foreach (glob(self::ordner() . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            if (!preg_match(self::KENNUNG, basename($d)) || ($zeit = @filemtime($d)) === false || $zeit >= $grenze) continue;
            self::verwerfen(basename($d));
            $n++;
        }
        return $n;
    }
}
