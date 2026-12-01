<?php
declare(strict_types=1);
namespace KienzleHomepage;

/**
 * Online-Anfragen von der Homepage (Rezept, Überweisung, Sonstiges): Der Browser des Patienten verschlüsselt das Formular mit dem
 * öffentlichen Schlüssel dieses Moduls (ECDH P-256, HKDF-SHA-256, AES-256-GCM; Web Crypto). WordPress speichert nur Geheimtext.
 * Der Praxisserver holt die Anfragen ab (ausgehende Verbindung, unterschrieben wie die Mitteilungen), entschlüsselt, prüft und legt
 * sie für das Modul Telefon wieder verschlüsselt (dessen öffentlicher RSA-Schlüssel, Format 2) in den Austauschordner; dort erscheinen
 * sie unter „Anliegen“. Nichts davon kommt ins Protokoll.
 */
final class Anfragen {
    public const ARTEN = ['rezept' => 'Rezept', 'ueberweisung' => 'Überweisung', 'sonstiges' => 'Sonstiges Anliegen'];
    /** Arten im Format der Anliegen von Kienzlefon (Modul Telefon). */
    private const TYP = ['rezept' => 'rezeptbestellung', 'ueberweisung' => 'ueb_req', 'sonstiges' => 'sonstiges'];
    public const ABGABE = ['karte' => 'E-Rezept auf die Versichertenkarte', 'abholen' => 'In der Praxis abholen', 'post' => 'Per Post'];
    private const INFO = 'praxisherz-anfrage-v1';
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    public const ROUTE = '/?rest_route=/praxisherz/v1/anfragen';

    /** Austauschordner mit dem Modul Telefon. */
    public static string $austausch = '/var/spool/kienzle/austausch/homepage_telefon';

    // ---- Einstellungen ---------------------------------------------------------------------------------------------------

    /** @return array{aktiv:bool, knopf:bool, arten:list<string>} */
    public static function einstellungen(): array {
        $d = json_decode(Speicher::wert('anfrage'), true);
        $arten = is_array($d['arten'] ?? null) ? array_values(array_intersect(array_keys(self::ARTEN), $d['arten'])) : array_keys(self::ARTEN);
        return ['aktiv' => ($d['aktiv'] ?? false) === true, 'knopf' => ($d['knopf'] ?? true) === true, 'arten' => $arten];
    }

    public static function speichern(\KienzleModul $k, bool $aktiv, bool $knopf, array $arten): void {
        $arten = array_values(array_intersect(array_keys(self::ARTEN), array_map('strval', $arten)));
        if ($aktiv && !$arten) throw new \InvalidArgumentException('Bitte mindestens eine Art wählen (Rezept, Überweisung oder Sonstiges).');
        if ($aktiv) self::schluessel($k);
        Speicher::setzen('anfrage', (string)json_encode(['aktiv' => $aktiv, 'knopf' => $knopf, 'arten' => $arten]));
    }

    /** Für die Übertragung an WordPress: öffentlicher Schlüssel und Einstellungen, oder null (Formular aus). */
    public static function fuerHomepage(\KienzleModul $k): ?array {
        $e = self::einstellungen();
        if (!$e['aktiv']) return null;
        return ['schluessel' => self::schluessel($k)['oeffentlich'], 'arten' => $e['arten'], 'knopf' => $e['knopf']];
    }

    // ---- Schlüssel ---------------------------------------------------------------------------------------------------------

    /**
     * Schlüsselpaar P-256 (einmal erzeugt): öffentlicher Teil als SPKI (Base64) für den Browser, geheimer Teil nur verschlüsselt mit dem
     * Modulschlüssel der Basis. @return array{oeffentlich:string, geheim:string} geheim = verschlüsselter PEM-Text
     */
    public static function schluessel(\KienzleModul $k): array {
        $pub = Speicher::wert('anfrage_oeffentlich');
        $geheim = Speicher::wert('anfrage_geheim');
        if ($pub !== '' && $geheim !== '') return ['oeffentlich' => $pub, 'geheim' => $geheim];
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($key === false || !openssl_pkey_export($key, $pem)) throw new \RuntimeException('Schlüssel für die Online-Anfrage ließ sich nicht erzeugen.');
        $pubPem = (string)(openssl_pkey_get_details($key)['key'] ?? '');
        $der = base64_decode((string)preg_replace('/-----[A-Z ]+-----|\s+/', '', $pubPem), true);
        if ($der === false || strlen($der) !== 91 || !str_starts_with(bin2hex($der), self::SPKI_P256)) throw new \RuntimeException('Schlüssel für die Online-Anfrage ließ sich nicht erzeugen.');
        $geheim = $k->verschluesseln($pem, 'anfrage');
        Speicher::setzen('anfrage_geheim', $geheim);
        Speicher::setzen('anfrage_oeffentlich', base64_encode($der));
        return ['oeffentlich' => base64_encode($der), 'geheim' => $geheim];
    }

    // ---- Entschlüsseln und prüfen ------------------------------------------------------------------------------------------

    /**
     * Paket aus dem Browser entschlüsseln: {v:1, epk (65 Byte, unkomprimierter Punkt), iv (12 Byte), ct (Geheimtext mit 16 Byte GCM-Etikett)}.
     * @param \OpenSSLAsymmetricKey $geheim geheimer P-256-Schlüssel
     */
    public static function entschluesseln(array $paket, \OpenSSLAsymmetricKey $geheim): array {
        $epk = base64_decode((string)($paket['epk'] ?? ''), true);
        $iv = base64_decode((string)($paket['iv'] ?? ''), true);
        $ct = base64_decode((string)($paket['ct'] ?? ''), true);
        if (($paket['v'] ?? null) !== 1 || $epk === false || strlen($epk) !== 65 || $epk[0] !== "\x04" || $iv === false || strlen($iv) !== 12 || $ct === false || strlen($ct) < 17 || strlen($ct) > 20000) {
            throw new \InvalidArgumentException('Unbekanntes Format.');
        }
        $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::SPKI_P256) . $epk), 64, "\n") . "-----END PUBLIC KEY-----\n");
        $gemeinsam = $peer === false ? false : openssl_pkey_derive($peer, $geheim, 32);
        if ($gemeinsam === false || strlen($gemeinsam) !== 32) throw new \InvalidArgumentException('Schlüssel passt nicht.');
        $schluessel = hash_hkdf('sha256', $gemeinsam, 32, self::INFO, $epk);
        $klar = openssl_decrypt(substr($ct, 0, -16), 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, substr($ct, -16), self::INFO);
        $d = $klar === false ? null : json_decode($klar, true);
        if (!is_array($d)) throw new \InvalidArgumentException('Inhalt beschädigt oder verändert.');
        return $d;
    }

    private static function text(mixed $w, int $max, bool $pflicht = false, bool $zeilen = false): string {
        $w = is_string($w) ? trim($w) : '';
        if (!mb_check_encoding($w, 'UTF-8')) throw new \InvalidArgumentException('Zeichenkodierung');
        $w = (string)preg_replace($zeilen ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', ' ', $w);
        if ($pflicht && $w === '') throw new \InvalidArgumentException('Pflichtfeld fehlt');
        if (mb_strlen($w) > $max) throw new \InvalidArgumentException('zu lang');
        return $w;
    }

    /**
     * Inhalt prüfen und ins Format der Anliegen bringen (wirft bei Unsinn; solche Anfragen werden verworfen). Verlangt Einwilligung,
     * gültige Namen, ein Geburtsdatum in der Vergangenheit, eine Telefonnummer und höchstens zwei Links (Spam).
     */
    public static function pruefen(array $d, int $zeit): array {
        $art = (string)($d['art'] ?? '');
        if (!isset(self::ARTEN[$art])) throw new \InvalidArgumentException('Art');
        if (($d['einwilligung'] ?? false) !== true) throw new \InvalidArgumentException('Einwilligung');
        $name = '/^[\p{L}][\p{L}\p{M} .\'-]{0,59}$/uD';
        $vorname = self::text($d['vorname'] ?? '', 60, true);
        $nachname = self::text($d['nachname'] ?? '', 60, true);
        if (!preg_match($name, $vorname) || !preg_match($name, $nachname)) throw new \InvalidArgumentException('Name');
        $geb = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($d['geburtsdatum'] ?? ''), new \DateTimeZone('Europe/Berlin'));
        if (!$geb || $geb->format('Y-m-d') !== ($d['geburtsdatum'] ?? '') || (int)$geb->format('Y') < 1900 || $geb->getTimestamp() > $zeit) throw new \InvalidArgumentException('Geburtsdatum');
        $telefon = self::text($d['telefon'] ?? '', 30, true);
        if (!preg_match('/^\+?[0-9 ()\/-]{6,30}$/D', $telefon) || strlen((string)preg_replace('/\D/', '', $telefon)) < 6) throw new \InvalidArgumentException('Telefon');
        $p = ['quelle' => 'homepage', 'vorname' => $vorname, 'nachname' => $nachname, 'geburtsdatum' => $geb->format('d.m.Y'), 'telefon' => $telefon];
        if ($art === 'rezept') {
            $zeilen = [];
            foreach (array_slice(is_array($d['medikamente'] ?? null) ? $d['medikamente'] : [], 0, 11) as $m) {
                if (!is_array($m)) continue;
                $mn = self::text($m['name'] ?? '', 80);
                if ($mn === '') continue;
                $zusatz = trim(self::text($m['staerke'] ?? '', 30) . ' ' . self::text($m['menge'] ?? '', 30));
                $zeilen[] = $mn . ($zusatz !== '' ? ' – ' . $zusatz : '');
            }
            if (!$zeilen || count($zeilen) > 10) throw new \InvalidArgumentException('Medikamente');
            $p['medikamente'] = implode("\n", $zeilen);
            $abgabe = (string)($d['abgabe'] ?? '');
            if (!in_array($abgabe, ['karte', 'abholen'], true)) throw new \InvalidArgumentException('Abgabe');
            $p['abgabe'] = self::ABGABE[$abgabe];
        } elseif ($art === 'ueberweisung') {
            $p['fachrichtung'] = self::text($d['fachrichtung'] ?? '', 80, true);
            $p['grund'] = self::text($d['grund'] ?? '', 500, false, true);
            $abgabe = (string)($d['abgabe'] ?? '');
            if (!in_array($abgabe, ['abholen', 'post'], true)) throw new \InvalidArgumentException('Abgabe');
            $p['abgabe'] = self::ABGABE[$abgabe];
        } else {
            $p['anliegen'] = self::text($d['nachricht'] ?? '', 1500, true, true);
        }
        if (preg_match_all('#https?://|www\.#i', implode(' ', $p)) > 2) throw new \InvalidArgumentException('Links');
        $p['_kienzlefon'] = ['erstellt_am' => date('c', $zeit)];
        return ['typ' => self::TYP[$art], 'received_at' => date('c', $zeit), 'payload' => $p];
    }

    // ---- Übergabe an das Modul Telefon ---------------------------------------------------------------------------------------

    public static function telefonSchluessel(): ?\OpenSSLAsymmetricKey {
        $pem = @file_get_contents(self::$austausch . '/telefon-schluessel.pem');
        $k = is_string($pem) && str_contains($pem, 'BEGIN PUBLIC KEY') ? openssl_pkey_get_public($pem) : false;
        return $k === false ? null : $k;
    }

    /** Kennung im Stil der Anliegen (Datum_Uhrzeit_…), aus der Kennung in WordPress abgeleitet: doppeltes Abholen ergibt dieselbe Datei. */
    public static function kennung(string $wpId, int $zeit): string {
        return date('Ymd_His', $zeit) . '_web-' . substr(hash('sha256', $wpId), 0, 12);
    }

    /** Verschlüsselt (RSA-OAEP + AES-256-GCM, Format 2 der Anliegen) in homepage_telefon/anfragen/<kennung>.json.enc ablegen. */
    public static function anTelefon(array $vorgang, string $kennung, \OpenSSLAsymmetricKey $telefon): void {
        $sk = random_bytes(32);
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt((string)json_encode($vorgang, JSON_UNESCAPED_UNICODE), 'aes-256-gcm', $sk, OPENSSL_RAW_DATA, $iv, $tag, 'praxisherz-vorgang-v2');
        if ($ct === false || !openssl_public_encrypt($sk, $ek, $telefon, OPENSSL_PKCS1_OAEP_PADDING)) throw new \RuntimeException('Verschlüsseln für das Telefon fehlgeschlagen.');
        $inhalt = (string)json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek), 'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode($tag)]);
        $ordner = self::$austausch . '/anfragen';
        if (!is_dir($ordner)) {
            if (!@mkdir($ordner, 0770) && !is_dir($ordner)) throw new \RuntimeException('Austauschordner nicht beschreibbar.');
            @chmod($ordner, 0770);   // das Modul Telefon verschiebt die Dateien von dort
        }
        $ziel = $ordner . '/' . $kennung . '.json.enc';
        $tmp = $ordner . '/.' . $kennung . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        chmod($tmp, 0660);
        rename($tmp, $ziel);
    }

    // ---- Abholen -------------------------------------------------------------------------------------------------------------

    /** Letztes Abholen: ['zeit', 'ok', 'meldung', 'neu' (Anzahl übernommen), 'verworfen'] oder null. */
    public static function stand(): ?array {
        $s = json_decode(Speicher::wert('anfrage_stand'), true);
        return is_array($s) && isset($s['zeit'], $s['ok']) ? $s : null;
    }

    private static function festhalten(bool $ok, string $meldung, int $neu = 0, int $verworfen = 0): array {
        $alt = self::stand();
        $s = ['zeit' => time(), 'ok' => $ok, 'meldung' => $meldung, 'neu' => $neu, 'verworfen' => $verworfen, 'zuletzt_neu' => $neu > 0 ? time() : (int)($alt['zuletzt_neu'] ?? 0)];
        Speicher::setzen('anfrage_stand', (string)json_encode($s, JSON_UNESCAPED_UNICODE));
        return $s;
    }

    /**
     * Anfragen bei WordPress abholen (Dienst kienzle-homepage-anfragen, jede Minute): bis zu fünf Runden mit je höchstens 50 Anfragen;
     * jede Runde quittiert die zuvor übernommenen (WordPress löscht sie dann). Unlesbare oder unsinnige Anfragen werden verworfen und
     * ebenfalls quittiert. Ohne Telefon-Modul bleiben sie verschlüsselt in WordPress liegen.
     */
    public static function abholen(\KienzleModul $k): array {
        if (!Homepage::eingerichtet() || Speicher::wert('anfrage_geheim') === '') return ['zeit' => time(), 'ok' => true, 'meldung' => 'aus', 'neu' => 0, 'verworfen' => 0];
        $telefon = self::telefonSchluessel();
        if ($telefon === null) return self::festhalten(false, 'Das Modul Telefon fehlt oder ist noch nicht verbunden; die Anfragen bleiben verschlüsselt auf der Homepage.');
        try {
            $geheim = openssl_pkey_get_private($k->entschluesseln(Speicher::wert('anfrage_geheim'), 'anfrage'));
            if ($geheim === false) throw new \RuntimeException();
        } catch (\Throwable) {
            return self::festhalten(false, 'Der Schlüssel der Online-Anfrage ist nicht lesbar.');
        }
        $quittung = json_decode(Speicher::wert('anfrage_quittung'), true);
        $quittung = is_array($quittung) ? array_values(array_filter($quittung, 'is_string')) : [];
        $neu = $verworfen = 0;
        for ($runde = 0; $runde < 6; $runde++) {
            [$ok, $antwort, $meldung] = Homepage::rest($k, self::ROUTE, ['format' => 1, 'quittung' => $quittung]);
            if (!$ok) return self::festhalten(false, $meldung, $neu, $verworfen);
            $quittung = [];
            Speicher::setzen('anfrage_quittung', '[]');
            $liste = is_array($antwort['anfragen'] ?? null) ? array_slice($antwort['anfragen'], 0, 50) : [];
            if (!$liste || $runde === 5) break;
            foreach ($liste as $a) {
                $wpId = is_array($a) && is_string($a['id'] ?? null) && preg_match('/^[0-9a-f]{16,32}$/D', $a['id']) ? $a['id'] : null;
                if ($wpId === null) continue;
                $zeit = max(0, min(time(), (int)($a['zeit'] ?? time())));
                try {
                    $vorgang = self::pruefen(self::entschluesseln(is_array($a['paket'] ?? null) ? $a['paket'] : [], $geheim), $zeit);
                    self::anTelefon($vorgang, self::kennung($wpId, $zeit), $telefon);
                    $neu++;
                } catch (\InvalidArgumentException) {
                    $verworfen++;        // unlesbar oder unsinnig (Spam): löschen
                } catch (\Throwable) {
                    continue;            // Austauschordner gerade nicht beschreibbar: liegen lassen, später erneut
                }
                $quittung[] = $wpId;
                Speicher::setzen('anfrage_quittung', (string)json_encode($quittung));
            }
        }
        return self::festhalten(true, '', $neu, $verworfen);
    }

    /** Was ansteht, für Seitenleiste und Startseite: nur wenn das Abholen scheitert. */
    public static function hinweise(string $base): array {
        if (!self::einstellungen()['aktiv'] || !Homepage::eingerichtet()) return [];
        $s = self::stand();
        if ($s && !$s['ok'] && time() - (int)$s['zeit'] < 3600) return [['titel' => 'Online-Anfragen: Abholen gestört', 'text' => mb_substr((string)$s['meldung'], 0, 200),
            'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einrichtung#anfrage']];
        return [];
    }
}
